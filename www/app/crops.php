<?php
declare(strict_types=1);
// 2.6: Zuschnitt je Produkt, Bestellpositionen, Labor-Ordner
//
// Jedes Druckprodukt hat einen Ordner (= Produktname), in den du die zugeschnittenen Dateien aus Capture One
// exportierst. Dateien (digital) kommen ungeschnitten in den Ordner „Datei-Download“ (oder wie bisher direkt in den Kundenordner).

const FILE_FOLDER = 'Datei-Download';
const FILE_FOLDER_OLD = 'Datei'; // bis 2.6.1, wird weiter erkannt
const LAB_FOLDER = 'Labor-Ausgabe'; // Austausch-Ordner für das Labor (bis 2.6: „Labor“)

function is_file_folder(string $d): bool
{
    $d = folder_key($d);
    return $d === folder_key(FILE_FOLDER) || $d === folder_key(FILE_FOLDER_OLD);
}

/**
 * Vergleichsschlüssel für Ordnernamen: Groß/klein, x und ×, doppelte Leerzeichen und zerlegte Umlaute (macOS) gelten als gleich.
 * „Foto 13x18 SW“ und „foto  13×18 sw“ sind derselbe Ordner.
 */
function folder_key(string $d): string
{
    if (class_exists('Normalizer')) {
        $d = (string)Normalizer::normalize($d, Normalizer::FORM_C);
    } else {
        $d = strtr($d, ["a\u{0308}" => 'ä', "o\u{0308}" => 'ö', "u\u{0308}" => 'ü', "A\u{0308}" => 'Ä', "O\u{0308}" => 'Ö', "U\u{0308}" => 'Ü']);
    }
    $d = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $d)));
    $d = str_replace(['×', '✕', '*'], 'x', $d);
    return (string)preg_replace('/(\d)\s*x\s*(\d)/u', '$1x$2', $d); // „20 x 30“ = „20x30“
}

/** Einheitlicher Ordnername: gibt es ein aktuelles Produkt mit gleichem Schlüssel, gilt dessen Ordnername. */
function folder_canonical(string $folder): string
{
    static $cur = null;
    if ($cur === null) {
        $cur = [];
        foreach (rows('SELECT name FROM products') as $p) {
            $cur[folder_key(folder_name((string)$p['name']))] = folder_name((string)$p['name']);
        }
    }
    if (is_file_folder($folder)) {
        return FILE_FOLDER;
    }
    return $cur[folder_key($folder)] ?? $folder;
}

/** Ordnername aus dem Produktnamen: „/“ wird zu „x“ (Abzug 13/18 → Abzug 13x18), andere unzulässige Zeichen zu „-“. */
function folder_name(string $name): string
{
    $n = str_replace(['/', '\\'], 'x', $name);
    $n = preg_replace('/[:*?"<>|\x00-\x1F]+/u', '-', $n);
    $n = trim(preg_replace('/\s+/u', ' ', $n), " .\t");
    return $n === '' ? 'Produkt' : $n;
}

/** Hinweis beim Speichern, wenn der Ordnername vom Produktnamen abweicht und das nicht nur ein Maß ist. */
function folder_name_issue(string $name): ?string
{
    $check = preg_replace('/(\d)\s*\/\s*(\d)/u', '$1x$2', $name); // 13/18 → 13x18 ist gewollt
    if (preg_match('/[\/\\\\:*?"<>|]/u', $check)) {
        return 'Der Ordner für dieses Produkt heißt „' . folder_name($name) . '“ (Zeichen wie / : * ? sind in Ordnernamen nicht erlaubt). Am besten den Namen anpassen.';
    }
    return null;
}

function file_suffix_clean(string $s): string
{
    $s = trim($s);
    if ($s === '') {
        return '';
    }
    $s = preg_replace('/[^A-Za-z0-9_\-]+/', '', $s);
    return $s === '' ? '' : ($s[0] === '_' || $s[0] === '-' ? $s : '_' . $s);
}

/** Druck-Laborcodes eines Produkts (ohne „digital“). */
function print_codes(array $pr): array
{
    return array_values(array_filter(product_codes($pr), fn($c) => $c !== 'digital'));
}

/**
 * Produkt, dessen Ordner für den Abzug gilt. Bei „Abzug + Datei“ ist das das reine Abzug-Produkt mit gleichem
 * Format, Zusatz und SW-Einstellung (damit du jedes Foto je Format nur einmal ausspielst).
 */
function crop_product(array $pr): ?array
{
    $codes = print_codes($pr);
    if (!$codes) {
        return null;
    }
    if (!product_has_file($pr)) {
        return $pr;
    }
    static $all = null;
    $all ??= rows('SELECT * FROM products ORDER BY active DESC, sort, id');
    foreach ($all as $p) {
        if ((int)$p['id'] !== (int)$pr['id'] && !product_has_file($p) && print_codes($p) === $codes
            && (string)($p['file_suffix'] ?? '') === (string)($pr['file_suffix'] ?? '') && (int)($p['preview_bw'] ?? 0) === (int)($pr['preview_bw'] ?? 0)) {
            return $p;
        }
    }
    return $pr;
}

/** Seitenverhältnis als [kurz, lang] (oder null, wenn keines bekannt). Feld „Seitenverhältnis“, sonst aus dem Laborcode (13x18). */
function parse_ratio(string $s): ?array
{
    if (preg_match('/(\d+(?:[.,]\d+)?)\s*(?:cm|mm)?\s*[x×:*]\s*(\d+(?:[.,]\d+)?)/u', $s, $m)) {
        $a = (float)str_replace(',', '.', $m[1]);
        $b = (float)str_replace(',', '.', $m[2]);
        if ($a > 0 && $b > 0) {
            return [min($a, $b), max($a, $b)];
        }
    }
    return null;
}

function product_ratio(array $pr): string
{
    if (trim((string)($pr['ratio'] ?? '')) !== '') {
        return trim((string)$pr['ratio']);
    }
    foreach (print_codes($pr) as $c) {
        if (parse_ratio($c)) {
            return $c;
        }
    }
    return '';
}

/** Fester Stand einer Bestellposition (Paket, Set, Ordner, Zusatz, SW, Seitenverhältnis) – spätere Änderungen an Vorlagen ändern die Bestellung nicht. */
function item_snapshot(?array $pr, ?string $packageName, ?string $setName): array
{
    $cp = $pr ? crop_product($pr) : null;
    return [
        'package_name' => $packageName,
        'set_name' => $setName,
        'crop_folder' => $cp ? folder_name((string)$cp['name']) : null,
        'file_suffix' => $cp ? file_suffix_clean((string)($cp['file_suffix'] ?? '')) : '',
        'preview_bw' => $pr ? (int)($pr['preview_bw'] ?? 0) : 0,
        'ratio' => $cp ? product_ratio($cp) : '',
    ];
}

function set_name(int $setId): string
{
    static $c = [];
    return $c[$setId] ??= (string)(val('SELECT name FROM template_sets WHERE id = ?', [$setId]) ?: '');
}

/** Einmalig nach dem Update: alte Bestellpositionen mit festem Stand ergänzen. */
function order_snapshot_backfill(): int
{
    if (setting('snap_backfill', '0') !== '1') {
        return 0;
    }
    $n = 0;
    $prods = [];
    foreach (rows('SELECT * FROM products') as $p) {
        $prods[(int)$p['id']] = $p;
    }
    $pkgs = [];
    foreach (rows('SELECT id, name FROM packages') as $p) {
        $pkgs[(int)$p['id']] = $p['name'];
    }
    db()->beginTransaction();
    foreach (rows("SELECT i.id, i.product_id, i.package_id, i.kind, i.lab_code, k.set_id FROM order_items i JOIN orders o ON o.id = i.order_id
            JOIN kindergartens k ON k.id = o.kg_id WHERE i.crop_folder IS NULL AND i.set_name IS NULL") as $i) {
        $pr = $i['product_id'] ? ($prods[(int)$i['product_id']] ?? null) : null;
        $snap = item_snapshot($pr, $i['package_id'] ? ($pkgs[(int)$i['package_id']] ?? null) : null, set_name((int)($i['set_id'] ?: default_set_id())));
        q('UPDATE order_items SET package_name = ?, set_name = ?, crop_folder = ?, file_suffix = ?, preview_bw = ?, ratio = ? WHERE id = ?',
            [$snap['package_name'], $snap['set_name'], $snap['crop_folder'], $snap['file_suffix'], $snap['preview_bw'], $snap['ratio'], $i['id']]);
        $n++;
    }
    q("INSERT OR REPLACE INTO settings (k, v) VALUES ('snap_backfill', '0')");
    db()->commit();
    return $n;
}

/** Ordner, Zusatz, SW und Seitenverhältnis für einen Teil (Laborcode) einer Position. */
function part_meta(array $item, string $code): array
{
    if (is_digital_code($code)) {
        return ['folder' => FILE_FOLDER, 'suffix' => '', 'bw' => false, 'ratio' => ''];
    }
    if (!empty($item['crop_folder'])) {
        return ['folder' => (string)$item['crop_folder'], 'suffix' => (string)$item['file_suffix'], 'bw' => (bool)$item['preview_bw'], 'ratio' => (string)$item['ratio']];
    }
    static $prods = null;
    if ($prods === null) {
        $prods = [];
        foreach (rows('SELECT * FROM products') as $p) {
            $prods[(int)$p['id']] = $p;
        }
    }
    $pr = !empty($item['product_id']) ? ($prods[(int)$item['product_id']] ?? null) : null;
    if ($pr && ($cp = crop_product($pr))) {
        return ['folder' => folder_name((string)$cp['name']), 'suffix' => file_suffix_clean((string)$cp['file_suffix']), 'bw' => (bool)$pr['preview_bw'], 'ratio' => product_ratio($cp)];
    }
    // ältere Positionen ohne Produkt: Ordner nach dem Laborcode
    return ['folder' => folder_name($code), 'suffix' => '', 'bw' => false, 'ratio' => parse_ratio($code) ? $code : ''];
}

/** Woher eine Position stammt: „Paket Premium“, „Extra“, „Datei-Upgrade“, „Gruppenbild (Anmeldung)“. */
function item_origin(array $r): string
{
    if (($r['order_no'] ?? '') === 'Anmeldung') {
        return 'Gruppenbild (Anmeldung)';
    }
    $k = $r['kind'] ?? '';
    if ($k === 'digital') {
        return 'Datei-Upgrade';
    }
    if ($k === 'extra') {
        return 'Extra';
    }
    $pk = (string)($r['package_name'] ?? '');
    if ($pk === '' && ($p = strpos((string)$r['product_name'], ': ')) !== false) {
        $pk = substr((string)$r['product_name'], 0, $p);
    }
    return 'Paket' . ($pk !== '' ? ' ' . $pk : '');
}

/** Produktname ohne Paket-Vorsatz („Premium: Foto 13×18“ → „Foto 13×18“). */
function item_product(array $r): string
{
    $n = (string)$r['product_name'];
    if (($r['kind'] ?? '') === 'pkg_photo' && ($p = strpos($n, ': ')) !== false) {
        $n = substr($n, $p + 2);
    }
    return $n;
}

/**
 * Bestellpositionen eines Kunden: je Bestellung, Foto und Ordner (Produkt) eine Zeile mit Stückzahl.
 * Gleiche Basis wie die Stückliste; stornierte Bestellungen zählen nicht.
 */
function positions(int $kgId): array
{
    order_snapshot_backfill();
    $rows = lab_rows($kgId, ['offen', 'bezahlt', 'in_produktion', 'ausgeliefert']);
    $kg = row('SELECT set_id FROM kindergartens WHERE id = ?', [$kgId]);
    $kgSet = set_name(kg_set_id($kg ?? []));
    $crops = [];
    foreach (rows('SELECT photo_id, folder, width, height FROM crop_files WHERE kg_id = ?', [$kgId]) as $c) {
        $crops[(int)$c['photo_id'] . '|' . folder_key($c['folder'])] = $c;
    }
    $finals = [];
    foreach (rows('SELECT id, final_file, group_id, child_id FROM photos WHERE kg_id = ?', [$kgId]) as $p) {
        $finals[(int)$p['id']] = $p;
    }
    $out = [];
    foreach ($rows as $r) {
        $pid = (int)($r['photo_id'] ?? 0);
        $r['folder'] = folder_canonical((string)$r['folder']);
        $isFile = $r['folder'] === FILE_FOLDER;
        $done = $isFile ? !empty($finals[$pid]['final_file']) : isset($crops[$pid . '|' . folder_key($r['folder'])]);
        $out[] = [
            'photo_id' => $pid, 'file' => (string)$r['photo_orig_name'], 'base' => pathinfo((string)$r['photo_orig_name'], PATHINFO_FILENAME),
            'product' => item_product($r), 'folder' => $r['folder'], 'suffix' => $r['suffix'], 'bw' => $r['bw'], 'ratio' => $r['ratio'],
            'format' => $isFile ? FILE_FOLDER : $r['code'], 'n' => (int)$r['n'],
            'origin' => item_origin($r), 'set' => (string)($r['set_name'] ?? '') ?: $kgSet,
            'child' => trim(($r['first_name'] ?? '') . ' ' . ($r['last_name'] ?? '')), 'child_code' => (string)($r['child_code'] ?? ''),
            'group' => (string)($r['group_name'] ?? ''), 'order_no' => (string)$r['order_no'], 'order_id' => (int)($r['order_id'] ?? 0),
            'status' => (string)$r['status'], 'is_group' => !empty($finals[$pid]['group_id']) && empty($finals[$pid]['child_id']),
            'edited' => !empty($finals[$pid]['final_file']), 'done' => $done,
        ];
    }
    return $out;
}

/** Ordner, die für einen Kunden erwartet werden: [Ordner => ['ratio' => …, 'suffix' => …, 'bw' => …, 'photos' => [photo_id => n]]]. */
function crop_plan(array $positions): array
{
    $plan = [];
    foreach ($positions as $p) {
        if (!$p['photo_id'] || $p['folder'] === FILE_FOLDER) {
            continue;
        }
        $f = $p['folder'];
        $plan[$f] ??= ['folder' => $f, 'ratio' => $p['ratio'], 'suffix' => $p['suffix'], 'bw' => $p['bw'], 'format' => $p['format'], 'photos' => []];
        $plan[$f]['photos'][$p['photo_id']] = ($plan[$f]['photos'][$p['photo_id']] ?? 0) + $p['n'];
    }
    uksort($plan, 'folder_cmp');
    return $plan;
}

/** Labor-Format aus dem Laborcode: „13x18“, sonst der Ordnername. */
function lab_format(array $p): string
{
    $f = trim((string)$p['format']);
    // nur echte Maße („13x18“, „20 x 30“) als Format, sonst der Ordner (z. B. „16x Fotosticker“ statt „16x“)
    return folder_name(preg_match('/\d\s*[x×]\s*\d/u', $f) ? $f : $p['folder']);
}

/**
 * Kontrolle der hochgeladenen Zuschnitte: was fehlt, was ist zu viel, passt das Seitenverhältnis, stimmt der Zusatz.
 * Gibt je Ordner ['need' => n, 'have' => n, 'missing' => [Dateinamen], 'ratio_bad' => [...], 'extra' => [...]] und 'unknown' (fremde Ordner).
 */
function crop_check(int $kgId, ?array $positions = null): array
{
    $positions ??= positions($kgId);
    $plan = crop_plan($positions);
    $names = [];
    foreach (rows('SELECT id, orig_name FROM photos WHERE kg_id = ?', [$kgId]) as $p) {
        $names[(int)$p['id']] = pathinfo($p['orig_name'], PATHINFO_FILENAME);
    }
    $have = [];
    foreach (rows('SELECT * FROM crop_files WHERE kg_id = ?', [$kgId]) as $c) {
        $have[folder_key($c['folder'])][(int)$c['photo_id']] = $c;
    }
    $res = ['folders' => [], 'complete' => true, 'unknown' => [], 'issues' => setting_json('crop_issues_' . $kgId)];
    foreach ($plan as $f => $pl) {
        $h = $have[folder_key($f)] ?? [];
        $r = ['folder' => $f, 'need' => count($pl['photos']), 'have' => 0, 'missing' => [], 'ratio_bad' => [], 'extra' => [], 'prints' => array_sum($pl['photos']),
            'ratio' => $pl['ratio'], 'suffix' => $pl['suffix'], 'format' => $pl['format']];
        $want = parse_ratio($pl['ratio']);
        foreach ($pl['photos'] as $pid => $n) {
            if (!isset($h[$pid])) {
                $r['missing'][] = ($names[$pid] ?? '?') . $pl['suffix'];
                continue;
            }
            $r['have']++;
            $c = $h[$pid];
            if ($want && $c['width'] && $c['height']) {
                $got = min($c['width'], $c['height']) / max($c['width'], $c['height']);
                if (abs($got - $want[0] / $want[1]) > 0.012) {
                    $r['ratio_bad'][] = $c['src_name'] . ' (' . ratio_label((int)$c['width'], (int)$c['height']) . ')';
                }
            }
        }
        foreach ($h as $pid => $c) {
            if (!isset($pl['photos'][$pid])) {
                $r['extra'][] = $c['src_name'];
            }
        }
        if ($r['missing'] || $r['ratio_bad']) {
            $res['complete'] = false;
        }
        $res['folders'][$f] = $r;
    }
    foreach ($have as $lf => $list) {
        $known = false;
        foreach ($plan as $f => $_) {
            if (folder_key($f) === $lf) {
                $known = true;
            }
        }
        if (!$known) {
            $res['unknown'][] = (string)reset($list)['folder'];
        }
    }
    return $res;
}

/** Ungefähres Format eines Bildes: „wie 10×15“, „wie 13×18“, sonst Breite:Höhe. */
function ratio_label(int $w, int $h): string
{
    $r = min($w, $h) / max($w, $h);
    foreach (['9×13' => 9 / 13, '10×15' => 10 / 15, '13×18' => 13 / 18, '15×20' => 15 / 20, '20×25' => 20 / 25, '1:1' => 1.0] as $l => $v) {
        if (abs($r - $v) < 0.012) {
            return 'wie ' . $l;
        }
    }
    return $w . '×' . $h . ' px';
}

function setting_json(string $k): array
{
    $v = json_decode(setting($k, '[]'), true);
    return is_array($v) ? $v : [];
}

/** Zugeschnittene Datei übernehmen (aus Syncthing oder Browser-Upload). Gibt '' oder eine Fehlermeldung zurück. */
function crop_store(int $kgId, string $folder, string $srcPath, string $srcName, int $mtime, array $plan, array $byBase): string
{
    $pl = null;
    foreach ($plan as $f => $p) {
        if (folder_key($f) === folder_key($folder)) {
            $pl = $p;
            $folder = $f;
        }
    }
    if (!$pl) {
        return "Ordner „{$folder}“ gehört zu keinem bestellten Produkt";
    }
    $base = pathinfo($srcName, PATHINFO_FILENAME);
    $suffix = (string)$pl['suffix'];
    $plain = $base;
    if ($suffix !== '') {
        if (mb_strtolower(mb_substr($base, -mb_strlen($suffix))) !== mb_strtolower($suffix)) {
            return "{$srcName} in „{$folder}“: Zusatz {$suffix} fehlt im Dateinamen (vergessen umzustellen?)";
        }
        $plain = mb_substr($base, 0, mb_strlen($base) - mb_strlen($suffix));
    } elseif (preg_match('/_SW$/i', $base) && !isset($byBase[mb_strtolower($base)])) {
        return "{$srcName} in „{$folder}“: Datei hat _SW, dieses Produkt aber keinen Zusatz – liegt sie im richtigen Ordner?";
    }
    $cand = $byBase[mb_strtolower($plain)] ?? [];
    $cand = array_values(array_filter($cand, fn($p) => isset($pl['photos'][(int)$p['id']]))) ?: $cand;
    if (!$cand) {
        return "{$srcName} in „{$folder}“: kein Foto mit diesem Namen";
    }
    $info = @getimagesize($srcPath);
    if (!$info || $info[2] !== IMAGETYPE_JPEG) {
        return "{$srcName}: keine JPG-Datei";
    }
    $dir = MEDIA_DIR . '/crops/' . $kgId;
    @mkdir($dir, 0775, true);
    foreach ($cand as $p) {
        $dest = $kgId . '/' . (int)$p['id'] . '_' . substr(md5(folder_key($folder)), 0, 10) . '.jpg';
        if (!@copy($srcPath, MEDIA_DIR . '/crops/' . $dest)) {
            return "{$srcName}: konnte nicht gespeichert werden";
        }
        q('INSERT INTO crop_files (kg_id, photo_id, folder, file, src_name, src_mtime, width, height, updated_at) VALUES (?,?,?,?,?,?,?,?,CURRENT_TIMESTAMP)
            ON CONFLICT(kg_id, photo_id, folder) DO UPDATE SET file = excluded.file, src_name = excluded.src_name, src_mtime = excluded.src_mtime,
            width = excluded.width, height = excluded.height, updated_at = CURRENT_TIMESTAMP',
            [$kgId, (int)$p['id'], $folder, $dest, $srcName, $mtime, (int)$info[0], (int)$info[1]]);
    }
    $GLOBALS['last_quality'] = quality_issues($srcPath, $srcName, 'lab', $folder, (string)($pl['format'] ?? ''));
    quality_note($kgId, 'lab|' . folder_key($folder) . '|' . mb_strtolower($srcName), $GLOBALS['last_quality']);
    return '';
}

/** Fotos eines Kunden nach Dateiname ohne Endung (klein). */
function photos_by_base(int $kgId): array
{
    $byBase = [];
    foreach (rows('SELECT id, orig_name, final_src_mtime FROM photos WHERE kg_id = ?', [$kgId]) as $p) {
        $byBase[mb_strtolower(pathinfo($p['orig_name'], PATHINFO_FILENAME))][] = $p;
    }
    return $byBase;
}

/** Wo der Labor-Ordner eines Kunden liegt: im Austausch-Ordner (Syncthing), sonst im Datenordner (Download als ZIP). */
function lab_root(array $kg): string
{
    $ex = exchange_dir(LAB_FOLDER, $kg);
    if ($ex) {
        return $ex;
    }
    $d = MEDIA_DIR . '/labor/' . kg_folder($kg);
    @mkdir($d, 0775, true);
    return $d;
}

/**
 * Labor-Ordner erstellen (Variante B für Saal Digital): je Labor-Format ein Ordner, eine Datei je Abzug
 * (1234_1von3.jpg …), dazu labor.csv mit Summen. Was in einem früheren Labor-Ordner war, kommt nicht noch einmal:
 * Nachbestellungen landen in „Nachbestellung-1“ usw.
 */
function lab_build(array $kg, bool $force = false): array
{
    $kgId = (int)$kg['id'];
    $pos = positions($kgId);
    $chk = crop_check($kgId, $pos);
    if (!$chk['complete'] && !$force) {
        return ['ok' => false, 'msg' => 'Es fehlen noch Zuschnitte oder ein Seitenverhältnis passt nicht – siehe Kontrolle.'];
    }
    // Stückzahl je Foto + Ordner (Farbe und SW sind verschiedene Ordner)
    $need = [];
    foreach ($pos as $p) {
        if (!$p['photo_id'] || $p['folder'] === FILE_FOLDER) {
            continue;
        }
        $k = $p['photo_id'] . '|' . folder_key($p['folder']);
        $need[$k] ??= array_merge($p, ['n' => 0]);
        $need[$k]['n'] += $p['n'];
    }
    $sent = [];
    foreach (rows('SELECT bi.k, SUM(bi.qty) AS q FROM lab_batch_items bi JOIN lab_batches b ON b.id = bi.batch_id WHERE b.kg_id = ? GROUP BY bi.k', [$kgId]) as $r) {
        [$kp, $kf] = array_pad(explode('|', (string)$r['k'], 2), 2, '');
        $kk = $kp . '|' . folder_key($kf);
        $sent[$kk] = ($sent[$kk] ?? 0) + (int)$r['q'];
    }
    $crops = [];
    foreach (rows('SELECT * FROM crop_files WHERE kg_id = ?', [$kgId]) as $c) {
        $crops[(int)$c['photo_id'] . '|' . folder_key($c['folder'])] = $c;
    }
    $todo = [];
    foreach ($need as $k => $p) {
        $q = $p['n'] - ($sent[$k] ?? 0);
        if ($q > 0 && isset($crops[$p['photo_id'] . '|' . folder_key($p['folder'])])) {
            $todo[$k] = $p + ['q' => $q];
        }
    }
    if (!$todo) {
        return ['ok' => false, 'msg' => 'Nichts Neues für das Labor – alles ist schon in einer Labor-Ausgabe.'];
    }
    $no = 1 + (int)val('SELECT MAX(no) FROM lab_batches WHERE kg_id = ?', [$kgId]);
    $root = lab_root($kg);
    $dir = $root . '/' . ($no === 1 ? 'Abzüge' : 'Nachbestellung-' . ($no - 1)); // bis 2.7: erster Ordner hieß ebenfalls „Labor-Ausgabe“
    if (is_dir($dir)) {
        $dir .= '_' . date('Ymd-His');
    }
    @mkdir($dir, 0775, true);
    $csv = [];
    $sum = [];
    $files = 0;
    uasort($todo, fn($a, $b) => [lab_format($a), $a['base'], $a['suffix']] <=> [lab_format($b), $b['base'], $b['suffix']]);
    foreach ($todo as $p) {
        $fmt = lab_format($p);
        $src = MEDIA_DIR . '/crops/' . $crops[$p['photo_id'] . '|' . folder_key($p['folder'])]['file'];
        @mkdir($dir . '/' . $fmt, 0775, true);
        $w = strlen((string)$p['q']);
        for ($i = 1; $i <= $p['q']; $i++) {
            $name = $p['base'] . $p['suffix'] . '_' . str_pad((string)$i, $w, '0', STR_PAD_LEFT) . 'von' . $p['q'] . '.jpg';
            $dst = $dir . '/' . $fmt . '/' . $name;
            if (!@link($src, $dst) && !@copy($src, $dst)) {
                return ['ok' => false, 'msg' => 'Konnte ' . $fmt . '/' . $name . ' nicht anlegen (Speicherplatz?).'];
            }
            $files++;
        }
        $csv[] = [$fmt, $p['folder'], $p['base'] . $p['suffix'], $p['q']];
        $sum[$fmt] = ($sum[$fmt] ?? 0) + $p['q'];
    }
    $clean = fn($s) => trim(str_replace([';', "\n", "\r", '"'], [',', ' ', ' ', ''], (string)$s));
    $t = "\xEF\xBB\xBFFormat;Produkt;Datei;Stück\n";
    foreach ($csv as $r) {
        $t .= implode(';', array_map($clean, $r)) . "\n";
    }
    ksort($sum, SORT_NATURAL);
    $t .= "\n";
    foreach ($sum as $f => $n) {
        $t .= 'Summe ' . $clean($f) . ";;;$n\n";
    }
    $t .= 'Gesamt;;;' . array_sum($sum) . "\n";
    file_put_contents($dir . '/labor.csv', $t);
    $readme = "Labor-Ausgabe " . $kg['name'] . ($no > 1 ? ' – Nachbestellung ' . ($no - 1) : '') . "\nStand " . date('d.m.Y H:i') . "\n\n";
    foreach ($sum as $f => $n) {
        $readme .= str_pad($f, 24) . $n . ($n === 1 ? " Abzug\n" : " Abzüge\n");
    }
    $readme .= "\nJede Datei ist ein Abzug (1234_2von3.jpg = zweiter von drei). In der Saal-Software das Format wählen,\n" .
        "den Ordner hineinziehen und die Anzahl mit der Summe oben vergleichen.\n";
    if (!$chk['complete']) { // 2.10: fehlende Zuschnitte und abweichendes Seitenverhältnis getrennt melden
        $miss = $bad = [];
        foreach ($chk['folders'] as $f => $r) {
            foreach ($r['missing'] as $m) {
                $miss[] = $f . ': ' . $m;
            }
            foreach ($r['ratio_bad'] as $m) {
                $bad[] = $f . ': ' . $m;
            }
        }
        if ($miss) {
            $readme .= "\nACHTUNG: beim Erstellen fehlten noch Zuschnitte – sie kommen in eine Nachbestellung:\n- " . implode("\n- ", $miss) . "\n";
        }
        if ($bad) {
            $readme .= "\nSEITENVERHÄLTNIS passt nicht zum Format (Abzüge sind trotzdem dabei – vor dem Bestellen prüfen):\n- " . implode("\n- ", $bad) . "\n";
        }
    }
    // Sortierliste: je Format nach Dateiname, welcher Abzug in welches Kuvert gehört
    $since = $no > 1 ? (string)val('SELECT MAX(created_at) FROM lab_batches WHERE kg_id = ?', [$kgId]) : '';
    $created = [];
    foreach (rows('SELECT id, created_at FROM orders WHERE kg_id = ?', [$kgId]) as $o) {
        $created[(int)$o['id']] = (string)$o['created_at'];
    }
    $who = [];
    foreach ($pos as $p) {
        if (!$p['photo_id'] || $p['folder'] === FILE_FOLDER || ($since !== '' && ($created[$p['order_id']] ?? '') <= $since && $p['order_no'] !== 'Anmeldung')) {
            continue;
        }
        $who[$p['photo_id'] . '|' . folder_key($p['folder'])][] = $p;
    }
    $st = "\xEF\xBB\xBFFormat;Datei;Stück;für (Kind · Gruppe · Bestellung · Stück)\n";
    foreach ($todo as $k => $p) {
        $list = [];
        foreach ($who[$k] ?? [] as $w) {
            $list[] = ($w['child'] !== '' ? $w['child'] : 'Gruppenbild (Anmeldung)') . ' · ' . $w['group'] . ' · ' . $w['order_no'] . ' · ' . $w['n'] . '×';
        }
        $st .= implode(';', array_map($clean, [lab_format($p), $p['base'] . $p['suffix'], $p['q'], implode(' | ', $list)])) . "\n";
    }
    file_put_contents($dir . '/sortierliste.csv', $st);
    $ql = quality_list($kgId, 'lab|');
    if ($ql) {
        $readme .= "\nHINWEISE zu Auflösung oder Farbprofil (vor dem Bestellen prüfen):\n- " . implode("\n- ", $ql) . "\n";
    }
    file_put_contents($dir . '/LIESMICH.txt', $readme);
    db()->beginTransaction();
    q('INSERT INTO lab_batches (kg_id, no, dir, files, prints) VALUES (?, ?, ?, ?, ?)', [$kgId, $no, $dir, $files, array_sum($sum)]);
    $bid = (int)db()->lastInsertId();
    foreach ($todo as $k => $p) {
        q('INSERT INTO lab_batch_items (batch_id, k, qty) VALUES (?, ?, ?)', [$bid, $k, $p['q']]);
    }
    db()->commit();
    return ['ok' => true, 'msg' => basename($dir) . ': ' . $files . ' Dateien (' . implode(', ', array_map(fn($f, $n) => "$f: $n", array_keys($sum), $sum)) . ')'
        . ($ql ? ' · ' . n_de(count($ql), 'Hinweis', 'Hinweise') . ' zu Auflösung oder Farbprofil' : ''), 'batch' => $bid];
}

/** Labor-Ordner als ZIP (für den Download ohne Syncthing). */
function lab_zip(array $batch, array $kg): ?string
{
    if (!is_dir($batch['dir']) || !class_exists('ZipArchive')) {
        return null;
    }
    $zipPath = MEDIA_DIR . '/tmp/labor_' . (int)$batch['id'] . '_' . bin2hex(random_bytes(4)) . '.zip';
    @mkdir(dirname($zipPath), 0775, true);
    $z = new ZipArchive();
    if ($z->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        return null;
    }
    $top = kg_folder($kg) . '/' . basename($batch['dir']);
    $len = strlen(rtrim($batch['dir'], '/')) + 1;
    foreach (list_files($batch['dir']) as $f) {
        $z->addFile($f, $top . '/' . substr($f, $len));
        $z->setCompressionName($top . '/' . substr($f, $len), str_ends_with($f, '.jpg') ? ZipArchive::CM_STORE : ZipArchive::CM_DEFLATE);
    }
    $z->close();
    return $zipPath;
}

/** Festen Stand für alle Positionen einer frisch angelegten Bestellung speichern. */
function order_snapshot(int $orderId): void
{
    $o = row('SELECT o.kg_id, k.set_id FROM orders o JOIN kindergartens k ON k.id = o.kg_id WHERE o.id = ?', [$orderId]);
    if (!$o) {
        return;
    }
    $setName = set_name((int)($o['set_id'] ?: default_set_id()));
    foreach (rows('SELECT i.id, i.product_id, i.package_id, p.name AS pkg_name FROM order_items i LEFT JOIN packages p ON p.id = i.package_id WHERE i.order_id = ?', [$orderId]) as $i) {
        $pr = $i['product_id'] ? row('SELECT * FROM products WHERE id = ?', [(int)$i['product_id']]) : null;
        $snap = item_snapshot($pr, $i['pkg_name'], $setName);
        q('UPDATE order_items SET package_name = ?, set_name = ?, crop_folder = ?, file_suffix = ?, preview_bw = ?, ratio = ? WHERE id = ?',
            [$snap['package_name'], $snap['set_name'], $snap['crop_folder'], $snap['file_suffix'], $snap['preview_bw'], $snap['ratio'], $i['id']]);
    }
}

/** Reihenfolge der Ordner wie unter Vorlagen & Produkte (Datei zuletzt, unbekannte Ordner alphabetisch dahinter). */
function folder_order(): array
{
    static $o = null;
    if ($o === null) {
        $o = [];
        $i = 0;
        foreach (rows('SELECT * FROM products ORDER BY sort, id') as $p) {
            $cp = crop_product($p);
            if ($cp) {
                $o[folder_key(folder_name((string)$cp['name']))] ??= $i++;
            }
        }
    }
    return $o;
}

function folder_cmp(string $a, string $b): int
{
    $o = folder_order();
    $ka = [$a === FILE_FOLDER ? 2 : (isset($o[folder_key($a)]) ? 0 : 1), $o[folder_key($a)] ?? 0, folder_key($a)];
    $kb = [$b === FILE_FOLDER ? 2 : (isset($o[folder_key($b)]) ? 0 : 1), $o[folder_key($b)] ?? 0, folder_key($b)];
    return $ka <=> $kb;
}

/** Positionen je Ordner (Produkt) zusammengefasst: [Ordner => ['p' => erste Position, 'photos' => [key => ['p' => …, 'n' => Stück, 'kids' => […]]], 'n' => Stück]] in Produkt-Reihenfolge. */
function positions_by_product(array $rows): array
{
    $by = [];
    foreach ($rows as $p) {
        $by[$p['folder']] ??= ['p' => $p, 'photos' => [], 'n' => 0];
        $k = $p['photo_id'] ?: $p['file'];
        $by[$p['folder']]['photos'][$k] ??= ['p' => $p, 'n' => 0, 'kids' => []];
        $by[$p['folder']]['photos'][$k]['n'] += $p['n'];
        $by[$p['folder']]['photos'][$k]['kids'][$p['is_group'] ? 'Gruppenfoto' : $p['child']] = true;
        $by[$p['folder']]['n'] += $p['n'];
    }
    uksort($by, 'folder_cmp');
    foreach ($by as &$x) {
        uasort($x['photos'], fn($a, $b) => [$a['p']['group'], $a['p']['is_group'] ? 0 : 1, $a['p']['child'], $a['p']['file']] <=> [$b['p']['group'], $b['p']['is_group'] ? 0 : 1, $b['p']['child'], $b['p']['file']]);
    }
    return $by;
}

/** Positionen je Foto (jedes Foto einmal, mit allen Produkten). */
function positions_by_photo(array $rows): array
{
    $by = [];
    foreach ($rows as $p) {
        $k = $p['photo_id'] ?: $p['file'];
        $by[$k] ??= ['p' => $p, 'uses' => [], 'kids' => [], 'orders' => []];
        $u = $p['product'] . ($p['bw'] && !preg_match('/\bSW\b/u', $p['product']) ? ' (SW)' : '');
        $by[$k]['uses'][$p['folder'] . "\0" . $u] = ($by[$k]['uses'][$p['folder'] . "\0" . $u] ?? 0) + $p['n'];
        $by[$k]['kids'][$p['child']] = true;
        $by[$k]['orders'][$p['order_no']] = true;
    }
    foreach ($by as &$x) { // Produkte in der Reihenfolge der Vorlagen
        uksort($x['uses'], fn($a, $b) => folder_cmp(strstr($a, "\0", true), strstr($b, "\0", true)) ?: strcmp($a, $b));
        $x['uses'] = array_combine(array_map(fn($k) => substr(strstr($k, "\0"), 1), array_keys($x['uses'])), $x['uses']);
    }
    unset($x);
    uasort($by, fn($a, $b) => [$a['p']['group'], $a['p']['is_group'] ? 0 : 1, $a['p']['child'], $a['p']['file']] <=> [$b['p']['group'], $b['p']['is_group'] ? 0 : 1, $b['p']['child'], $b['p']['file']]);
    return $by;
}

/** Positionen je Kind (fürs Kuvert), Produkte in Vorlagen-Reihenfolge. */
function positions_by_child(array $rows): array
{
    $by = [];
    foreach ($rows as $p) {
        $k = $p['order_no'] === 'Anmeldung' ? 'Anmeldung|' . $p['group'] : $p['group'] . '|' . $p['child'] . '|' . $p['child_code'];
        $by[$k] ??= ['p' => $p, 'rows' => [], 'orders' => []];
        $by[$k]['rows'][] = $p;
        $by[$k]['orders'][$p['order_no']] = true;
    }
    ksort($by, SORT_NATURAL | SORT_FLAG_CASE);
    foreach ($by as &$x) {
        usort($x['rows'], fn($a, $b) => folder_cmp($a['folder'], $b['folder']) ?: strcmp($a['file'], $b['file']));
    }
    return $by;
}

// ---- 2.8: Auflösung und Farbprofil beim Hochladen prüfen ------------------------------------------

/** Name des eingebetteten ICC-Farbprofils einer JPEG-Datei (z. B. „sRGB IEC61966-2.1“, „Adobe RGB (1998)“) oder null. */
function jpeg_icc_name(string $path): ?string
{
    $fh = @fopen($path, 'rb');
    if (!$fh || fread($fh, 2) !== "\xFF\xD8") {
        return null;
    }
    $icc = [];
    while (!feof($fh)) {
        $m = fread($fh, 2);
        if (strlen($m) < 2 || $m[0] !== "\xFF") {
            break;
        }
        $mk = ord($m[1]);
        if ($mk === 0xDA || $mk === 0xD9) {
            break; // Bilddaten beginnen
        }
        $len = unpack('n', (string)fread($fh, 2))[1] ?? 0;
        if ($len < 2) {
            break;
        }
        $data = (string)fread($fh, $len - 2);
        if ($mk === 0xE2 && str_starts_with($data, "ICC_PROFILE\0")) {
            $icc[ord($data[12])] = substr($data, 14);
        }
    }
    fclose($fh);
    if (!$icc) {
        return null;
    }
    ksort($icc);
    $p = implode('', $icc);
    $n = unpack('N', substr($p, 128, 4))[1] ?? 0;
    for ($i = 0; $i < min($n, 64); $i++) {
        $t = unpack('a4sig/Noff/Nlen', substr($p, 132 + $i * 12, 12));
        if (($t['sig'] ?? '') !== 'desc') {
            continue;
        }
        $d = substr($p, $t['off'], $t['len']);
        if (str_starts_with($d, 'desc')) { // ICC v2: ASCII
            $l = unpack('N', substr($d, 8, 4))[1] ?? 0;
            return trim(substr($d, 12, max(0, $l - 1))) ?: null;
        }
        if (str_starts_with($d, 'mluc')) { // ICC v4: UTF-16BE
            $rec = unpack('Nlen/Noff', substr($d, 20, 8));
            $s = substr($d, $rec['off'], $rec['len']);
            return trim((string)mb_convert_encoding($s, 'UTF-8', 'UTF-16BE')) ?: null;
        }
    }
    return 'unbekanntes Profil';
}

/** srgb, adobergb, none oder other. */
function icc_class(?string $name): string
{
    if ($name === null) {
        return 'none';
    }
    $n = strtolower($name);
    if (str_contains($n, 'srgb') || str_contains($n, 'iec61966')) {
        return 'srgb';
    }
    if (str_contains($n, 'adobe rgb') || str_contains($n, 'adobergb') || str_contains($n, 'compatible with adobe')) {
        return 'adobergb';
    }
    return 'other';
}

const PROFILE_NAMES = ['srgb' => 'sRGB', 'adobergb' => 'Adobe RGB'];

/** Gewünschtes Farbprofil: Datei-Download laut Einstellung, Labor laut Produkt (oder Einstellung). */
function wanted_profile(string $kind, ?string $folder = null): string
{
    if ($kind === 'file') {
        return setting('profile_files', 'srgb');
    }
    if ($folder !== null) {
        foreach (rows("SELECT name, color_profile FROM products WHERE color_profile <> ''") as $p) {
            if (folder_key(folder_name((string)$p['name'])) === folder_key($folder)) {
                return (string)$p['color_profile'];
            }
        }
    }
    return setting('profile_lab', 'adobergb');
}

/**
 * Hinweise zu einer hochgeladenen Datei: Auflösung (Zuschnitt: dpi beim Druckformat, Datei: Pixelgröße) und Farbprofil.
 * $kind = 'lab' (Zuschnitt, $format = Laborcode z. B. „13x18“) oder 'file' (Datei-Download).
 */
function quality_issues(string $path, string $srcName, string $kind, string $folder = '', string $format = ''): array
{
    $out = [];
    $info = @getimagesize($path);
    if (!$info) {
        return $out;
    }
    [$w, $h] = [(int)$info[0], (int)$info[1]];
    if ($kind === 'lab') {
        $size = parse_ratio($format);
        if ($size && $size[1] >= 5) { // Format in cm
            $dpi = (int)round(max($w, $h) / ($size[1] / 2.54));
            $min = max(100, (int)setting('lab_min_dpi', '250'));
            if ($dpi < $min) {
                $out[] = "{$srcName} in „{$folder}“: nur {$dpi} dpi bei " . str_replace('x', '×', $format) . " ({$w} × {$h} px, empfohlen mind. {$min} dpi)";
            }
        }
    } else {
        $min = max(800, (int)setting('file_min_px', '3000'));
        if (max($w, $h) < $min) {
            $out[] = "{$srcName} (Datei-Download): nur {$w} × {$h} px – für Kunden-Dateien mind. {$min} px an der langen Seite (in voller Größe exportiert?)";
        }
    }
    $want = wanted_profile($kind, $folder);
    $icc = jpeg_icc_name($path);
    $cls = icc_class($icc);
    if (isset(PROFILE_NAMES[$want]) && $cls !== $want) {
        $where = $kind === 'file' ? 'Datei-Download' : "„{$folder}“";
        $out[] = "{$srcName} ({$where}): Farbprofil " . ($icc === null ? 'fehlt' : "„{$icc}“") . ', erwartet ' . PROFILE_NAMES[$want];
    }
    return $out;
}

/** Hinweise je Kunde merken (Schlüssel: Ordner|Datei), damit sie beim Stand und in der Labor-Ausgabe erscheinen. */
function quality_note(int $kgId, string $key, array $issues): void
{
    $all = json_decode((string)val('SELECT v FROM settings WHERE k = ?', ['quality_' . $kgId]), true) ?: [];
    if ($issues) {
        $all[$key] = array_values($issues);
    } else {
        unset($all[$key]);
    }
    q('INSERT OR REPLACE INTO settings (k, v) VALUES (?, ?)', ['quality_' . $kgId, json_encode($all, JSON_UNESCAPED_UNICODE)]);
}

function quality_list(int $kgId, string $prefix = ''): array
{
    $out = [];
    foreach ((json_decode((string)val('SELECT v FROM settings WHERE k = ?', ['quality_' . $kgId]), true) ?: []) as $key => $list) {
        if ($prefix !== '' && !str_starts_with((string)$key, $prefix)) {
            continue;
        }
        foreach ((array)$list as $t) {
            $out[] = (string)$t;
        }
    }
    return $out;
}

function profile_post(): string
{
    $v = (string)($_POST['color_profile'] ?? '');
    return isset(PROFILE_NAMES[$v]) ? $v : '';
}

function profile_select(string $cur): string
{
    $o = '<option value="">wie Standard (' . h(PROFILE_NAMES[setting('profile_lab', 'adobergb')] ?? 'Adobe RGB') . ')</option>';
    foreach (PROFILE_NAMES as $k => $l) {
        $o .= '<option value="' . $k . '"' . ($cur === $k ? ' selected' : '') . '>' . h($l) . '</option>';
    }
    return '<select name="color_profile" title="Farbprofil, das die Zuschnitte für dieses Produkt haben sollen">' . $o . '</select>';
}

/**
 * Hinweise zu Auflösung und Farbprofil neu berechnen (z. B. nach geänderten Einstellungen):
 * geht alle gespeicherten Zuschnitte und fertigen Dateien eines Kunden noch einmal durch.
 */
function quality_recheck(int $kgId): void
{
    $all = [];
    $plan = crop_plan(positions($kgId));
    $fmt = [];
    foreach ($plan as $f => $pl) {
        $fmt[folder_key($f)] = [$f, (string)($pl['format'] ?? '')];
    }
    foreach (rows('SELECT folder, file, src_name FROM crop_files WHERE kg_id = ?', [$kgId]) as $cf) {
        $path = MEDIA_DIR . '/crops/' . $cf['file'];
        $k = folder_key((string)$cf['folder']);
        if (!is_file($path) || !isset($fmt[$k])) {
            continue;
        }
        $iss = quality_issues($path, (string)$cf['src_name'], 'lab', $fmt[$k][0], $fmt[$k][1]);
        if ($iss) {
            $all['lab|' . $k . '|' . mb_strtolower((string)$cf['src_name'])] = $iss;
        }
    }
    foreach (rows('SELECT orig_name, final_file FROM photos WHERE kg_id = ? AND final_file IS NOT NULL', [$kgId]) as $p) {
        $path = MEDIA_DIR . '/finals/' . $p['final_file'];
        if (!is_file($path)) {
            continue;
        }
        $name = basename((string)$p['orig_name']);
        $iss = quality_issues($path, $name, 'file');
        if ($iss) {
            $all['file|' . mb_strtolower($name)] = $iss;
        }
    }
    q('INSERT OR REPLACE INTO settings (k, v) VALUES (?, ?)', ['quality_' . $kgId, json_encode($all, JSON_UNESCAPED_UNICODE)]);
}

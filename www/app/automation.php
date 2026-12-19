<?php
declare(strict_types=1);
// Automatik: läuft im Hintergrunddienst (worker.php), einzelne Schritte auch per Knopf im Admin-Bereich.
//
// Ordner (Syncthing):
//   Import/                 vom Mac: Capture-One-Export, je Shooting ein Unterordner (Server liest nur)
//   Austausch/Bearbeitung/<Kunde>/   Liste der bestellten Fotos (Server schreibt)
//   Austausch/Fertig/<Kunde>/        bearbeitete Fotos vom Mac, gleicher Dateiname wie beim Import

const IMPORT_EXT = ['jpg', 'jpeg'];
const STABLE_SECONDS = 90;   // so lange darf sich in einem Ordner nichts mehr ändern, bevor er verarbeitet wird

function tool_path(string $name): ?string
{
    static $cache = [];
    if (!array_key_exists($name, $cache)) {
        $p = trim((string)@shell_exec('command -v ' . escapeshellarg($name) . ' 2>/dev/null'));
        $cache[$name] = $p !== '' ? $p : null;
    }
    return $cache[$name];
}

function exchange_dir(string $sub, ?array $kg = null, bool $create = true): ?string
{
    if (SYNC_EXCHANGE === '' || !is_dir(SYNC_EXCHANGE)) {
        return null;
    }
    $dir = SYNC_EXCHANGE . '/' . $sub . ($kg ? '/' . kg_folder($kg) : '');
    if ($create && !is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    return $dir;
}

function is_temp_name(string $name): bool
{
    return $name === '' || $name[0] === '.' || $name[0] === '~' || str_contains($name, '.syncthing.') || str_ends_with($name, '.tmp');
}

/** Alle Dateien unterhalb $dir (rekursiv), versteckte und Syncthing-Ordner ausgelassen. */
function list_files(string $dir): array
{
    $out = [];
    if (!is_dir($dir)) {
        return $out;
    }
    $it = new RecursiveIteratorIterator(
        new RecursiveCallbackFilterIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
            fn($f) => !is_temp_name($f->getFilename()) && !in_array($f->getFilename(), ['.stfolder', '.stversions'], true)
        ),
        RecursiveIteratorIterator::LEAVES_ONLY
    );
    foreach ($it as $f) {
        if ($f->isFile()) {
            $out[] = $f->getPathname();
        }
    }
    return $out;
}

/** Gibt es im Ordner noch Syncthing-Temporärdateien oder frische Änderungen? */
function folder_busy(string $dir): bool
{
    if (!is_dir($dir)) {
        return false;
    }
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    $limit = time() - STABLE_SECONDS;
    foreach ($it as $f) {
        $n = $f->getFilename();
        if (str_contains($n, '.syncthing.') && str_ends_with($n, '.tmp')) {
            return true;
        }
        if ($f->isFile() && $f->getMTime() > $limit && !str_starts_with($n, '.')) {
            return true;
        }
    }
    return false;
}

// ---- Bilder --------------------------------------------------------------------------

/** Verkleinerte Vorschau (max. $max px, Metadaten entfernt). */
function make_preview(string $src, string $dst, int $max = 2000, int $quality = 88): bool
{
    @mkdir(dirname($dst), 0775, true);
    if ($vips = tool_path('vipsthumbnail')) {
        $cmd = escapeshellarg($vips) . ' ' . escapeshellarg($src) . ' --size ' . $max . 'x' . $max . '\>'
            . ' -o ' . escapeshellarg($dst . '[Q=' . $quality . ',strip,optimize_coding]') . ' 2>&1';
        exec($cmd, $out, $rc);
        if ($rc === 0 && is_file($dst)) {
            return true;
        }
    }
    $img = @imagecreatefromjpeg($src);
    if (!$img) {
        return false;
    }
    $w = imagesx($img);
    $h = imagesy($img);
    $s = min(1, $max / max($w, $h));
    $dstImg = imagecreatetruecolor(max(1, (int)round($w * $s)), max(1, (int)round($h * $s)));
    imagecopyresampled($dstImg, $img, 0, 0, 0, 0, imagesx($dstImg), imagesy($dstImg), $w, $h);
    $ok = imagejpeg($dstImg, $dst, $quality);
    return $ok;
}

const SIBLING_NOTE = 'Geschwisterfoto? Zwei Kinderkarten direkt hintereinander';

/** QR-Codes in einem Foto suchen (zbar). Gibt den Text zurück (mehrere Karten auf einem Bild: eine Zeile je Karte) oder null. */
function qr_decode(string $path): ?string
{
    $zbar = tool_path('zbarimg');
    if (!$zbar) {
        return null;
    }
    $tmp = DATA_DIR . '/tmp/qr_' . getmypid() . '.jpg';
    // Mehrere Größen, die Funde werden zusammengezählt: kleine Stufen helfen bei großen Karten (Druckraster),
    // große bei kleinen Karten – etwa wenn Geschwister zwei Karten nebeneinander halten. 2400 = Originalgröße des Exports.
    $found = [];
    foreach ([900, 1300, 2400, 700, 500] as $size) {
        if (!make_preview($path, $tmp, $size, 92)) {
            break;
        }
        $out = [];
        exec(escapeshellarg($zbar) . ' -q --raw -Sdisable -Sqrcode.enable ' . escapeshellarg($tmp) . ' 2>/dev/null', $out, $rc);
        @unlink($tmp);
        foreach ($out as $l) {
            if (trim($l) !== '') {
                $found[trim($l)] = true;
            }
        }
    }
    if ($found) { // Kartenbild: vergrößert noch einmal suchen, findet kleine zweite Karten (Geschwister)
        $big = DATA_DIR . '/tmp/qrbig_' . getmypid() . '.jpg';
        if (upscale_jpeg($path, $big, 1.5)) {
            $out = [];
            exec(escapeshellarg($zbar) . ' -q --raw -Sdisable -Sqrcode.enable ' . escapeshellarg($big) . ' 2>/dev/null', $out);
            foreach ($out as $l) {
                if (trim($l) !== '') {
                    $found[trim($l)] = true;
                }
            }
        }
        @unlink($big);
    }
    return $found ? implode("\n", array_keys($found)) : null;
}

/** Bild vergrößern (für die QR-Suche), höchstens 4000 px Kantenlänge. */
function upscale_jpeg(string $src, string $dst, float $factor): bool
{
    $info = @getimagesize($src);
    if (!$info) {
        return false;
    }
    $factor = min($factor, 4000 / max(1, $info[0], $info[1]));
    if ($factor <= 1.0) {
        return false;
    }
    if ($vips = tool_path('vips')) {
        exec(escapeshellarg($vips) . ' resize ' . escapeshellarg($src) . ' ' . escapeshellarg($dst . '[Q=92]') . ' ' . $factor . ' 2>&1', $o, $rc);
        if ($rc === 0 && is_file($dst)) {
            return true;
        }
    }
    $img = @imagecreatefromjpeg($src);
    if (!$img) {
        return false;
    }
    $out = imagescale($img, (int)round($info[0] * $factor), (int)round($info[1] * $factor), IMG_BILINEAR_FIXED);
    $ok = $out && imagejpeg($out, $dst, 92);
    return $ok;
}

/** Aufnahmezeit aus EXIF (für die Sortierung). */
function exif_taken(string $path): ?string
{
    if (!function_exists('exif_read_data')) {
        return null;
    }
    $e = @exif_read_data($path, 'EXIF', true);
    $dt = $e['EXIF']['DateTimeOriginal'] ?? ($e['IFD0']['DateTime'] ?? null);
    if (!$dt || !preg_match('/^(\d{4}):(\d{2}):(\d{2}) (\d{2}):(\d{2}):(\d{2})/', $dt, $m)) {
        return null;
    }
    $sub = preg_replace('/\D/', '', (string)($e['EXIF']['SubSecTimeOriginal'] ?? ''));
    return "$m[1]-$m[2]-$m[3] $m[4]:$m[5]:$m[6]." . str_pad(substr($sub, 0, 3), 3, '0');
}

/**
 * QR-Text auswerten: Kind-, Gruppen- oder Pause-Karte.
 * Mehrere Kinderkarten auf einem Bild (Geschwister): 'refs' enthält alle Kinder, die folgenden Fotos gehen an jedes davon.
 */
function parse_card(?string $text): array
{
    if ($text === null || $text === '') {
        return ['kind' => null];
    }
    $lines = array_values(array_filter(array_map('trim', explode("\n", $text)), fn($l) => $l !== ''));
    if (count($lines) > 1) {
        $cards = array_map('parse_card', $lines);
        $kids = array_values(array_filter($cards, fn($c) => $c['kind'] === 'child'));
        // fremde QR-Codes im Hintergrund (z. B. auf einem Plakat) stören nicht
        $other = array_filter($cards, fn($c) => $c['kind'] !== 'child' && !($c['kind'] === 'unknown' && str_starts_with($c['note'] ?? '', 'Fremder')));
        if ($kids && !$other && count(array_unique(array_column($kids, 'kg'))) === 1) {
            $refs = array_values(array_unique(array_column($kids, 'ref')));
            if (count($refs) === 1) {
                return $kids[0];
            }
            return ['kind' => 'child', 'ref' => $refs[0], 'refs' => $refs, 'kg' => $kids[0]['kg'], 'nosolo' => (bool)array_filter(array_column($kids, 'nosolo'))];
        }
        if (!$kids && !$other) {
            return $cards[0];
        }
        if (count($other) === 1 && !$kids) {
            return array_values($other)[0];
        }
        return ['kind' => 'unknown', 'note' => 'Mehrere Karten auf einem Bild, die nicht zusammenpassen – bitte Ziel wählen'];
    }
    $text = $lines[0];
    if (stripos($text, 'PICSELECT:PAUSE') !== false) {
        return ['kind' => 'pause'];
    }
    if (preg_match('/PICSELECT:G:([A-Z2-9]{8})/i', $text, $m)) {
        $g = row('SELECT * FROM groups_ WHERE code = ?', [strtoupper($m[1])]);
        return $g ? ['kind' => 'group', 'ref' => (int)$g['id'], 'kg' => (int)$g['kg_id']] : ['kind' => 'unknown', 'note' => 'Unbekannte Gruppenkarte ' . $m[1]];
    }
    if (preg_match('/(?:[?&]c=|PICSELECT:C:)([A-Z2-9]{8})/i', $text, $m)) {
        $c = row('SELECT c.*, pk.n_photos FROM children c LEFT JOIN packages pk ON pk.id = c.package_id WHERE c.code = ?', [strtoupper($m[1])]);
        return $c ? ['kind' => 'child', 'ref' => (int)$c['id'], 'kg' => (int)$c['kg_id'], 'nosolo' => ($c['n_photos'] !== null && (int)$c['n_photos'] === 0) || (!$c['package_id'] && (int)($c['no_order'] ?? 0))]
            : ['kind' => 'unknown', 'note' => 'Unbekannter Code ' . strtoupper($m[1])];
    }
    return ['kind' => 'unknown', 'note' => 'Fremder QR-Code: ' . mb_substr($text, 0, 40)];
}

// ---- Import am Server ------------------------------------------------------------------

/** Neue, fertig synchronisierte Ordner im Import finden und als Import-Auftrag anlegen. */
function import_scan(): int
{
    if (SYNC_IMPORT === '' || !is_dir(SYNC_IMPORT)) {
        return 0;
    }
    $byFolder = [];
    foreach (list_files(SYNC_IMPORT) as $path) {
        if (!in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), IMPORT_EXT, true)) {
            continue;
        }
        $rel = ltrim(substr($path, strlen(SYNC_IMPORT)), '/');
        $top = strpos($rel, '/') !== false ? strstr($rel, '/', true) : '';
        $byFolder[$top][] = $rel;
    }
    $created = 0;
    $known = db()->prepare('SELECT 1 FROM import_files WHERE rel_path = ? AND size = ? AND mtime = ?');
    foreach ($byFolder as $top => $rels) {
        if (folder_busy($top === '' ? SYNC_IMPORT : SYNC_IMPORT . '/' . $top)) {
            continue;
        }
        $new = [];
        foreach ($rels as $rel) {
            $full = SYNC_IMPORT . '/' . $rel;
            $size = (int)@filesize($full);
            $mtime = (int)@filemtime($full);
            if ($size <= 0) {
                continue;
            }
            $known->execute([$rel, $size, $mtime]);
            if (!$known->fetchColumn()) {
                $new[] = [$rel, $size, $mtime];
            }
        }
        if (!$new) {
            continue;
        }
        db()->beginTransaction();
        q('INSERT INTO import_jobs (folder, status, n_files) VALUES (?, ?, ?)', [$top === '' ? '(Hauptordner)' : $top, 'neu', count($new)]);
        $jid = (int)db()->lastInsertId();
        foreach ($new as [$rel, $size, $mtime]) {
            q('INSERT OR IGNORE INTO import_files (job_id, rel_path, size, mtime) VALUES (?, ?, ?, ?)', [$jid, $rel, $size, $mtime]);
        }
        db()->commit();
        worker_log("Import: Ordner „" . ($top ?: 'Hauptordner') . "“ mit " . count($new) . ' neuen Bildern gefunden (Auftrag ' . $jid . ')');
        $created++;
    }
    return $created;
}

/** Karten erkennen und Bilder zuordnen. */
function import_analyze(int $jobId): void
{
    q("UPDATE import_jobs SET status = 'analyse', updated_at = CURRENT_TIMESTAMP WHERE id = ?", [$jobId]);
    $files = rows('SELECT * FROM import_files WHERE job_id = ?', [$jobId]);
    $t0 = time();
    foreach ($files as &$f) {
        $full = SYNC_IMPORT . '/' . $f['rel_path'];
        if (!is_file($full)) {
            $f['missing'] = true;
            continue;
        }
        $f['taken_at'] = exif_taken($full);
        $f['qr'] = qr_decode($full);
        q('UPDATE import_files SET taken_at = ?, qr = ? WHERE id = ?', [$f['taken_at'], $f['qr'], $f['id']]);
        if (time() - $t0 > 5) { // Lebenszeichen für die Admin-Ansicht
            q('UPDATE import_jobs SET updated_at = CURRENT_TIMESTAMP WHERE id = ?', [$jobId]);
            set_setting('worker_heartbeat', (string)time());
            $t0 = time();
        }
    }
    unset($f);
    $files = array_values(array_filter($files, fn($f) => empty($f['missing'])));
    $byExif = setting('import_sort', 'exif') === 'exif';
    usort($files, function ($a, $b) use ($byExif) {
        if ($byExif && $a['taken_at'] && $b['taken_at'] && $a['taken_at'] !== $b['taken_at']) {
            return strcmp($a['taken_at'], $b['taken_at']);
        }
        return strnatcasecmp($a['rel_path'], $b['rel_path']);
    });

    $current = null;      // 'child:ID' / 'child:ID+ID' (Geschwister) / 'group:ID' / '' (Pause) / null (vor der ersten Karte)
    $currentNote = '';
    $lastCard = null;     // vorige Karte, solange noch kein Foto danach kam
    $nCards = $nAssigned = 0;
    db()->beginTransaction();
    foreach ($files as $seq => $f) {
        $card = parse_card($f['qr']);
        $target = '';
        $note = null;
        if ($card['kind'] !== null) {
            $nCards++;
            $currentNote = '';
            if ($card['kind'] === 'child') {
                $current = 'child:' . implode('+', $card['refs'] ?? [$card['ref']]);
                $currentNote = $card['nosolo'] ? 'Kind nur fürs Gruppenfoto (Gruppenbild oder keine Bestellung), trotzdem einzeln fotografiert' : '';
                // zwei Kinderkarten direkt hintereinander: vielleicht Geschwister – in die Prüfliste, nichts automatisch
                if ($lastCard && $lastCard['kind'] === 'child' && empty($lastCard['refs']) && empty($card['refs']) && $lastCard['ref'] !== $card['ref'] && $lastCard['kg'] === $card['kg']) {
                    $currentNote = SIBLING_NOTE;
                }
            } elseif ($card['kind'] === 'group') {
                $current = 'group:' . $card['ref'];
            } else { // Pause oder unbekannte Karte: folgende Bilder nicht zuordnen
                $current = '';
                if ($card['kind'] === 'unknown') {
                    $note = $card['note'];
                }
            }
        } elseif ($current === null) {
            $note = 'vor der ersten Karte';
        } else {
            $lastCard = null;
            $target = $current;
            if ($target !== '') {
                $nAssigned++;
                $note = $currentNote ?: null;
            }
        }
        if ($card['kind'] !== null) {
            $lastCard = $card;
        }
        q('UPDATE import_files SET seq = ?, card_kind = ?, card_ref = ?, target = ?, note = ? WHERE id = ?',
            [$seq, $card['kind'], $card['ref'] ?? null, $target, $note, $f['id']]);
    }
    // Hinweise zählen; Bilder vor der ersten Karte sind normal (Testbilder) – nur melden, wenn es viele sind
    $nWarn = (int)val("SELECT COUNT(*) FROM import_files WHERE job_id = ? AND note IS NOT NULL AND note <> 'vor der ersten Karte'", [$jobId]);
    if ((int)val("SELECT COUNT(*) FROM import_files WHERE job_id = ? AND note = 'vor der ersten Karte'", [$jobId]) > 5) {
        $nWarn++;
    }
    $auto = setting('import_auto_publish', '1') === '1' && $nWarn === 0 && $nCards > 0;
    q('UPDATE import_jobs SET status = ?, n_files = ?, n_cards = ?, n_assigned = ?, n_warn = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?',
        [$auto ? 'freigegeben' : 'pruefen', count($files), $nCards, $nAssigned, $nWarn, $jobId]);
    db()->commit();
    worker_log("Import $jobId: " . count($files) . " Bilder, $nCards Karten, $nAssigned zugeordnet" . ($nWarn ? ", $nWarn Hinweise – bitte prüfen" : '') . ($auto ? ' – wird automatisch übernommen' : ''));
    if (!$nCards) {
        q('UPDATE import_jobs SET note = ? WHERE id = ?', ['Keine QR-Karte erkannt. Ist der Ordner richtig exportiert?', $jobId]);
    }
}

/** Zugeordnete Bilder eines Auftrags in die Galerien übernehmen. */
function import_publish(int $jobId): int
{
    q("UPDATE import_jobs SET status = 'uebernahme', updated_at = CURRENT_TIMESTAMP WHERE id = ?", [$jobId]);
    $files = rows("SELECT * FROM import_files WHERE job_id = ? AND target LIKE '%:%' AND photo_id IS NULL ORDER BY seq", [$jobId]);
    $n = 0;
    foreach ($files as $f) {
        $orig = basename($f['rel_path']);
        $firstId = null;
        foreach (target_parts((string)$f['target']) as [$type, $tid]) { // Geschwister: dasselbe Foto in jede Galerie
            if ($type === 'child') {
                $ref = row('SELECT kg_id FROM children WHERE id = ?', [$tid]);
                $childId = $tid;
                $groupId = null;
            } else {
                $ref = row('SELECT kg_id FROM groups_ WHERE id = ?', [$tid]);
                $childId = null;
                $groupId = $tid;
            }
            if (!$ref) {
                continue;
            }
            $kgId = (int)$ref['kg_id'];
            $dup = val('SELECT id FROM photos WHERE kg_id = ? AND orig_name = ? AND IFNULL(child_id, 0) = CAST(? AS INTEGER) AND IFNULL(group_id, 0) = CAST(? AS INTEGER)',
                [$kgId, $orig, $childId ?? 0, $groupId ?? 0]);
            if ($dup) {
                $firstId = $firstId ?? (int)$dup;
                continue;
            }
            $file = $kgId . '/' . bin2hex(random_bytes(10)) . '.jpg';
            if (!make_preview(SYNC_IMPORT . '/' . $f['rel_path'], MEDIA_DIR . '/photos/' . $file)) {
                q('UPDATE import_files SET note = ? WHERE id = ?', ['Konnte nicht gelesen werden', $f['id']]);
                continue 2;
            }
            $info = @getimagesize(MEDIA_DIR . '/photos/' . $file) ?: [null, null];
            q('INSERT INTO photos (kg_id, child_id, group_id, orig_name, file, width, height, sort, taken_at, import_job) VALUES (?,?,?,?,?,?,?,?,?,?)',
                [$kgId, $childId, $groupId, $orig, $file, $info[0], $info[1], (int)$f['seq'], $f['taken_at'], $jobId]);
            if ($childId) { // nachfotografiert: „war nicht da“ fällt weg
                q('UPDATE children SET group_absent = 0 WHERE id = ? AND group_absent = 1', [$childId]);
            }
            $firstId = $firstId ?? (int)db()->lastInsertId();
            $n++;
        }
        if ($firstId) {
            q('UPDATE import_files SET photo_id = ? WHERE id = ?', [$firstId, $f['id']]);
        }
        if ($n % 25 === 0) {
            q('UPDATE import_jobs SET updated_at = CURRENT_TIMESTAMP WHERE id = ?', [$jobId]);
            set_setting('worker_heartbeat', (string)time());
        }
    }
    q("UPDATE import_jobs SET status = 'fertig', updated_at = CURRENT_TIMESTAMP WHERE id = ?", [$jobId]);
    worker_log("Import $jobId: $n Fotos in die Galerien übernommen");
    return $n;
}

/** Kunden, die von einem Import-Auftrag betroffen sind. */
function import_job_customers(int $jobId): array
{
    return rows("SELECT DISTINCT k.id, k.name FROM import_files f
        LEFT JOIN children c ON f.target = 'child:' || c.id OR f.target LIKE 'child:' || c.id || '+%'
        LEFT JOIN groups_ g ON f.target = 'group:' || g.id
        JOIN kindergartens k ON k.id = COALESCE(c.kg_id, g.kg_id)
        WHERE f.job_id = ? ORDER BY k.name", [$jobId]);
}

// ---- Mails an Eltern ------------------------------------------------------------------

function child_mail_vars(array $c, array $kg): array
{
    $pkg = !empty($c['package_id']) ? row('SELECT name FROM packages WHERE id = ?', [$c['package_id']]) : null;
    return [
        'eltern' => trim((string)($c['parent_name'] ?? '')) ?: t('liebe Eltern'),
        'kind' => trim($c['first_name'] . ' ' . $c['last_name']) ?: t('deinem Kind'),
        'kunde' => $kg['name'],
        'link' => base_url() . '/?c=' . $c['code'] . (lang() !== 'de' ? '&lang=' . lang() : ''),
        'frist' => $kg['order_deadline'] ? date_de($kg['order_deadline']) : t('bald'),
        'paket' => $pkg ? t($pkg['name']) : t('Paket'),
    ];
}

/** „Fotos sind online“ an Eltern, die sich vor dem Fototag mit E-Mail eingetragen haben. */
function notify_online(): int
{
    if (setting('notify_online', '1') !== '1') {
        return 0;
    }
    $list = rows("SELECT c.*, MIN(p.created_at) AS first_photo FROM children c
        JOIN kindergartens k ON k.id = c.kg_id
        LEFT JOIN packages pk ON pk.id = c.package_id
        JOIN photos p ON p.hidden = 0 AND p.child_id = c.id
        WHERE k.active = 1 AND IFNULL(c.parent_email, '') <> '' AND c.group_absent = 0 AND c.revoked_at IS NULL AND " . card_needed_sql('c') . "
          AND NOT EXISTS (SELECT 1 FROM reminders r WHERE r.child_id = c.id AND r.kind = 'online')
          AND NOT EXISTS (SELECT 1 FROM orders o WHERE o.child_id = c.id AND o.status <> 'storniert')
        GROUP BY c.id HAVING c.claimed_at IS NULL OR c.claimed_at < MIN(p.created_at) OR c.registered_at IS NOT NULL");
    $n = 0;
    foreach ($list as $c) {
        $kg = row('SELECT * FROM kindergartens WHERE id = ?', [$c['kg_id']]);
        if (!$kg || !ordering_open($kg) || !gallery_open($kg)) {
            continue;
        }
        // erst ein paar Minuten nach dem letzten Import senden, damit alle Fotos da sind
        if (strtotime($c['first_photo'] . ' UTC') > time() - 600) {
            continue;
        }
        q('INSERT OR IGNORE INTO reminders (child_id, kind) VALUES (?, ?)', [$c['id'], 'online']);
        $prevLang = lang_set($c['lang'] ?? null);
        $vars = child_mail_vars($c, $kg);
        lang_set($prevLang);
        if (send_template('online', $c['parent_email'], $vars, 'child:' . $c['id'], $c['lang'] ?? null)) {
            $n++;
        }
    }
    if ($n) {
        worker_log("$n Eltern informiert: Fotos sind online");
    }
    return $n;
}

/** Erinnerungen vor dem Bestellschluss an Eltern, die noch nicht bestellt haben. */
function reminders_run(bool $ignoreHour = false): int
{
    $days = array_values(array_filter(array_map('intval', explode(',', setting('reminder_days', '7,1'))), fn($d) => $d > 0));
    if (!$days || (!$ignoreHour && ((int)date('G') < 9 || (int)date('G') >= 20))) {
        return 0;
    }
    $n = 0;
    $today = new DateTimeImmutable('today');
    foreach (rows("SELECT * FROM kindergartens WHERE active = 1 AND order_deadline IS NOT NULL AND order_deadline <> ''") as $kg) {
        if (!ordering_open($kg)) {
            continue;
        }
        $left = (int)$today->diff(new DateTimeImmutable($kg['order_deadline']))->format('%r%a');
        if (!in_array($left, $days, true)) {
            continue;
        }
        $kind = 'r' . $left;
        $list = rows("SELECT c.* FROM children c LEFT JOIN packages pk ON pk.id = c.package_id
            WHERE c.kg_id = ? AND IFNULL(c.parent_email, '') <> '' AND c.group_absent = 0 AND c.revoked_at IS NULL AND " . card_needed_sql('c') . "
              AND NOT EXISTS (SELECT 1 FROM orders o WHERE o.child_id = c.id AND o.status <> 'storniert')
              AND NOT EXISTS (SELECT 1 FROM reminders r WHERE r.child_id = c.id AND r.kind = ?)
              AND EXISTS (SELECT 1 FROM photos p WHERE p.hidden = 0 AND p.child_id = c.id)",
            [$kg['id'], $kind]);
        foreach ($list as $c) {
            $fav = (int)val('SELECT COUNT(*) FROM favorites f JOIN photos p ON p.id = f.photo_id WHERE f.child_id = ? AND p.hidden = 0 AND p.group_id IS NULL', [(int)$c['id']]); // nur Einzelfotos
            $prevLang = lang_set($c['lang'] ?? null);
            $vars = child_mail_vars($c, $kg) + [
                'tage' => $left === 1 ? t('1 Tag') : t('{n} Tage', ['n' => $left]),
                'favoriten' => $fav ? ' ' . ($fav === 1 ? t('Du hast schon ein Lieblingsfoto markiert, aber noch nicht bestellt.') : t('Du hast schon {n} Lieblingsfotos markiert, aber noch nicht bestellt.', ['n' => $fav])) : '',
            ];
            lang_set($prevLang);
            q('INSERT OR IGNORE INTO reminders (child_id, kind) VALUES (?, ?)', [$c['id'], $kind]);
            if (send_template('reminder', $c['parent_email'], $vars, 'child:' . $c['id'], $c['lang'] ?? null)) {
                $n++;
            }
        }
    }
    if ($n) {
        worker_log("$n Erinnerungen vor Bestellschluss verschickt");
    }
    return $n;
}

// ---- Nach dem Bestellschluss --------------------------------------------------------------

/** Liste der bestellten Fotos in den Austausch-Ordner schreiben (für den Mac). */
function export_edit(array $kg, ?string $intoDir = null): array
{
    // 2.11.1: mit $intoDir nur die Listen in diesen Ordner schreiben (Bearbeitungspaket als ZIP, ohne Syncthing)
    $dir = $intoDir ?? exchange_dir('Bearbeitung', $kg);
    $fertig = $intoDir ? null : exchange_dir('Fertig', $kg);
    if (!$dir || (!$intoDir && !$fertig)) {
        return ['ok' => false, 'msg' => 'Austausch-Ordner ist nicht eingerichtet'];
    }
    $list = ordered_photos((int)$kg['id']);
    $clean = fn($s) => trim(str_replace([';', "\n", "\r", '"'], [',', ' ', ' ', ''], (string)$s));
    $csv = "\xEF\xBB\xBFGruppe;Kind;Code;Art;Datei;Verwendung;Bestellungen\n";
    foreach ($list as $r) {
        $csv .= implode(';', array_map($clean, [$r['group'], $r['child'], $r['code'], $r['is_group'] ? 'Gruppenfoto' : 'Portrait',
            $r['file'], implode(' | ', $r['uses']), implode(' ', $r['orders'])])) . "\n";
    }
    file_put_contents($dir . '/bearbeitung.csv', $csv);
    // Stückliste: welches Foto in welchem Produkt wie oft (Pakete sind aufgelöst; Farbe und SW getrennt)
    $pos = positions((int)$kg['id']);
    $parts = [];
    $sum = [];
    foreach ($pos as $r) {
        $k = $r['file'] . '|' . $r['folder'];
        $parts[$k] ??= ['group' => $r['group'], 'file' => $r['file'], 'folder' => $r['folder'], 'code' => $r['format'], 'n' => 0, 'orders' => []];
        $parts[$k]['n'] += $r['n'];
        $parts[$k]['orders'][$r['order_no']] = true;
        $sum[$r['folder']] = ($sum[$r['folder']] ?? 0) + $r['n'];
    }
    uasort($parts, fn($a, $b) => folder_cmp($a['folder'], $b['folder']) ?: strnatcasecmp($a['file'], $b['file']));
    $csv2 = "\xEF\xBB\xBFDatei;Produkt (Ordner);Labor-Format;Stück;Gruppe;Bestellungen\n";
    foreach ($parts as $r) {
        $csv2 .= implode(';', array_map($clean, [$r['file'], $r['folder'], $r['code'], $r['n'], $r['group'], implode(' ', array_keys($r['orders']))])) . "\n";
    }
    uksort($sum, 'folder_cmp');
    $csv2 .= "\nSumme;;;;;\n";
    foreach ($sum as $code => $n) {
        $csv2 .= $clean($code) . ";;;$n;;\n";
    }
    file_put_contents($dir . '/stueckliste.csv', $csv2);
    // Zuschnittliste: je Produkt-Ordner die Dateien, die du zuschneidest und exportierst (jede nur einmal)
    $csv3 = "\xEF\xBB\xBFOrdner (Produkt);Dateiname beim Export;Seitenverhältnis;Stück gesamt;Gruppe\n";
    foreach (crop_plan($pos) as $folder => $pl) {
        foreach ($pl['photos'] as $pid => $n) {
            $ex = array_values(array_filter($pos, fn($r) => $r['photo_id'] === $pid))[0] ?? null;
            $csv3 .= implode(';', array_map($clean, [$folder, ($ex ? $ex['base'] : $pid) . $pl['suffix'] . '.jpg', $pl['ratio'], $n, $ex['group'] ?? ''])) . "\n";
        }
    }
    file_put_contents($dir . '/zuschnitt.csv', $csv3);
    // 2.11: Stichwörter je Datei für Capture One („PS 13x18“, „PS 13x18 SW“, „PS Datei-Download“) – der Mac legt daraus XMP-Dateien an
    $kw = [];
    foreach ($pos as $r) {
        if (!$r['photo_id'] || $r['file'] === '') {
            continue;
        }
        $w = $r['folder'] === FILE_FOLDER ? 'PS ' . FILE_FOLDER : 'PS ' . lab_format($r) . (!empty($r['bw']) && !preg_match('/\bSW\b/u', lab_format($r)) ? ' SW' : '');
        $kw[$r['file']][$w] = true;
    }
    uksort($kw, 'strnatcasecmp');
    $csv4 = "\xEF\xBB\xBFDatei;Stichwörter\n";
    foreach ($kw as $file => $ws) {
        $csv4 .= $clean($file) . ';' . implode(',', array_map($clean, array_keys($ws))) . "\n";
    }
    file_put_contents($dir . '/stichwoerter.csv', $csv4);
    file_put_contents($dir . '/dateinamen.txt', implode("\n", array_values(array_unique(array_column($list, 'file')))) . "\n");
    file_put_contents($dir . '/LIESMICH.txt', "Bestellte Fotos: " . count($list) . " (Stand " . date('d.m.Y H:i') . ")\n\n" .
        "1. Am Mac „PicSelect Bearbeitung holen“ starten: holt die Originale (RAW) dieser Fotos in einen lokalen Ordner.\n" .
        "2. Bearbeiten und als JPG mit unverändertem Dateinamen exportieren nach:\n   Austausch/Fertig/" . kg_folder($kg) . "/" . FILE_FOLDER . "/\n" .
        "   (ohne Zuschnitt – nur für den Download-Link der Eltern)\n" .
        "3. Je Produkt zuschneiden und exportieren nach:\n   Austausch/Fertig/" . kg_folder($kg) . "/<Produktname>/   (siehe zuschnitt.csv)\n" .
        "   SW-Produkte mit Zusatz im Dateinamen, z. B. 1234_SW.jpg.\n" .
        "4. Der Server prüft alles, verschickt die Download-Links und erstellt auf Knopfdruck die Labor-Ausgabe.\n\n" .
        "bearbeitung.csv = alle ausgewählten Fotos (jedes einmal), stueckliste.csv = welches Foto in welchem Produkt wie oft,\n" .
        "zuschnitt.csv = welche Fotos je Produkt zuzuschneiden sind,\n" .
        "stichwoerter.csv = Stichwörter je Foto für Capture One (das Mac-Skript legt daraus XMP-Dateien an; in Capture One „Bild → Metadaten laden“).\n");
    if ($intoDir) {
        return ['ok' => true, 'n' => count($list), 'msg' => count($list) . ' bestellte Fotos'];
    }
    // Zielordner gleich anlegen: „Datei-Download“ (ohne Zuschnitt) und je bestelltem Produkt ein Ordner für die Zuschnitte
    @mkdir($fertig . '/' . FILE_FOLDER, 0775, true);
    foreach (array_keys(crop_plan($pos)) as $folder) {
        @mkdir($fertig . '/' . $folder, 0775, true);
    }
    file_put_contents($fertig . '/LIESMICH.txt', "Fertige Fotos von „{$kg['name']}“ (JPG, Dateiname wie beim Import):\n\n" .
        FILE_FOLDER . "/   fertig bearbeitet für den Datei-Download (ohne Zuschnitt), nur für den Download-Link der Eltern\n" .
        "<Produktname>/    deine Zuschnitte für dieses Produkt (z. B. „Foto 13×18 SW/1234_SW.jpg“)\n\n" .
        "Welche Fotos in welches Produkt gehören: Austausch/Bearbeitung/" . kg_folder($kg) . "/zuschnitt.csv\n");
    q('UPDATE kindergartens SET edit_exported_at = CURRENT_TIMESTAMP WHERE id = ?', [$kg['id']]);
    worker_log("Bearbeitungsliste für „{$kg['name']}“ geschrieben (" . count($list) . ' Fotos)');
    return ['ok' => true, 'n' => count($list), 'msg' => count($list) . ' bestellte Fotos in Austausch/Bearbeitung/' . kg_folder($kg) . ' geschrieben'];
}

/** 2.11.1: Beim Bestellschluss einmal an Eltern ohne Bestellung: „Nachbestellung noch bis …“ (abschaltbar). */
function reorder_mails(array $kg): int
{
    if (setting('reorder_mail', '1') !== '1' || !is_reorder($kg)) {
        return 0;
    }
    $list = rows("SELECT c.* FROM children c LEFT JOIN packages pk ON pk.id = c.package_id
        WHERE c.kg_id = ? AND IFNULL(c.parent_email, '') <> '' AND c.group_absent = 0 AND c.revoked_at IS NULL AND " . card_needed_sql('c') . "
          AND NOT EXISTS (SELECT 1 FROM orders o WHERE o.child_id = c.id AND o.status <> 'storniert')
          AND NOT EXISTS (SELECT 1 FROM reminders r WHERE r.child_id = c.id AND r.kind = 'reorder')
          AND EXISTS (SELECT 1 FROM photos p WHERE p.hidden = 0 AND p.child_id = c.id)", [$kg['id']]);
    $n = 0;
    $fee = max(0, (int)setting('reorder_fee_cents', '0'));
    foreach ($list as $c) {
        q('INSERT OR IGNORE INTO reminders (child_id, kind) VALUES (?, ?)', [$c['id'], 'reorder']);
        $prev = lang_set($c['lang'] ?: 'de');
        $link = base_url() . '/?c=' . $c['code'] . (lang() !== 'de' ? '&lang=' . lang() : '');
        $subj = t('Nachbestellung noch bis {datum}', ['datum' => date_de(order_end_date($kg))]) . ' – ' . trim($c['first_name'] . ' ' . $c['last_name']);
        $plain = t('Hallo {eltern},', ['eltern' => (string)$c['parent_name']]) . "\n\n" .
            t('Der Bestellschluss ist vorbei. Nachbestellung noch bis {datum}.', ['datum' => date_de(order_end_date($kg))]) .
            ($fee > 0 ? ' ' . t('Für eine Nachbestellung kommt ein Aufschlag von {betrag} dazu.', ['betrag' => money($fee)]) : '') . "\n\n" .
            t('Hier geht es zur Galerie:') . "\n" . $link;
        $body = $plain . "\n\n" . setting('studio_name') . "\n" . implode("\n", function_exists('studio_contact_lines') ? studio_contact_lines() : []) . "\n";
        $lang = lang();
        lang_set($prev);
        if (send_parent_mail('reorder', (string)$c['parent_email'], $subj, $body, $plain, $link, 'child:' . $c['id'], $lang)) {
            $n++;
        }
    }
    if ($n) {
        worker_log("$n Eltern auf die Nachbestellung hingewiesen");
    }
    return $n;
}

/** Kunden, deren Bestellschluss vorbei ist, abschließen. */
function close_due(): int
{
    $n = 0;
    foreach (rows("SELECT * FROM kindergartens WHERE closed_at IS NULL AND order_deadline IS NOT NULL AND order_deadline <> ''") as $kg) {
        if (time() <= strtotime($kg['order_deadline'] . ' 23:59:59')) {
            continue;
        }
        q('UPDATE kindergartens SET closed_at = CURRENT_TIMESTAMP WHERE id = ?', [$kg['id']]);
        $msg = "Bestellschluss „{$kg['name']}“ erreicht";
        if (setting('auto_close', '1') === '1') {
            $r = export_edit($kg);
            $msg .= ' – ' . $r['msg'];
        }
        worker_log($msg);
        reorder_mails($kg); // 2.11.1: Eltern ohne Bestellung auf das Nachbestell-Fenster hinweisen
        $orders = (int)val("SELECT COUNT(*) FROM orders WHERE kg_id = ? AND status <> 'storniert'", [$kg['id']]);
        $sum = (int)val("SELECT IFNULL(SUM(total_cents),0) FROM orders WHERE kg_id = ? AND status <> 'storniert'", [$kg['id']]);
        if (setting('admin_email') !== '' && setting('admin_mail_deadline', '1') === '1') {
            send_mail(setting('admin_email'), 'Bestellschluss: ' . $kg['name'],
                "$msg.\n\n$orders Bestellungen, " . money($sum) . " Umsatz.\n\nAdmin: " . base_url() . '/admin.php?a=kg&tab=orders&id=' . $kg['id'] . "\n", 'admin', 'kg:' . $kg['id']);
        }
        $n++;
    }
    // 2.11: Ende des Nachbestell-Fensters – Nachbestellungen gesammelt in die Bearbeitung, eine Mail an dich
    if ((int)setting('reorder_days', '7') > 0) {
        foreach (rows("SELECT * FROM kindergartens WHERE closed_at IS NOT NULL AND order_deadline IS NOT NULL AND order_deadline <> ''") as $kg) {
            if ($kg['order_deadline'] < setting('reorder_from', '') || time() <= reorder_until_ts($kg) || setting('reorder_done_' . $kg['id']) === $kg['order_deadline']) {
                continue;
            }
            set_setting('reorder_done_' . $kg['id'], $kg['order_deadline']); // je Bestellschluss nur einmal
            $late = rows("SELECT * FROM orders WHERE kg_id = ? AND status <> 'storniert' AND created_at > ?", [$kg['id'], gmdate('Y-m-d H:i:s', deadline_ts($kg))]);
            if (!$late) {
                continue;
            }
            $msg = 'Nachbestell-Fenster „' . $kg['name'] . '“ zu Ende: ' . count($late) . ' Nachbestellung' . (count($late) > 1 ? 'en' : '');
            if (setting('auto_close', '1') === '1') {
                $r = export_edit($kg);
                $msg .= ' – ' . $r['msg'];
            }
            worker_log($msg);
            if (setting('admin_email') !== '' && setting('admin_mail_deadline', '1') === '1') {
                send_mail(setting('admin_email'), 'Nachbestellungen: ' . $kg['name'],
                    "$msg.\n\n" . count($late) . ' Bestellungen, ' . money((int)array_sum(array_column($late, 'total_cents'))) . " Umsatz.\n" .
                    "Bitte die neuen Fotos bearbeiten und danach im Admin „Nachbestellung erstellen“ für die Labor-Ausgabe.\n\nAdmin: " . base_url() . '/admin.php?a=kg&tab=orders&id=' . $kg['id'] . "\n", 'admin', 'kg:' . $kg['id']);
            }
            $n++;
        }
    }
    return $n;
}

/** Bestellte Fotos eines Kunden, die als fertige Datei vorliegen bzw. noch fehlen. */
function finals_status(int $kgId): array
{
    // nur Fotos, die als Datei bestellt sind (Datei-Upgrade, Datei, Abzug + Datei) – für den Download-Link
    $ids = array_map('intval', array_column(rows("SELECT DISTINCT i.photo_id FROM order_items i JOIN orders o ON o.id = i.order_id
        WHERE o.kg_id = ? AND o.status <> 'storniert' AND i.photo_id IS NOT NULL AND lower(IFNULL(i.lab_code, '')) LIKE '%digital%'", [$kgId]), 'photo_id'));
    if (!$ids) {
        return ['ordered' => 0, 'done' => 0, 'missing' => []];
    }
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $rows = rows("SELECT id, orig_name, final_file FROM photos WHERE id IN ($ph)", $ids);
    $missing = array_values(array_map(fn($r) => $r['orig_name'], array_filter($rows, fn($r) => empty($r['final_file']))));
    return ['ordered' => count($rows), 'done' => count($rows) - count($missing), 'missing' => $missing];
}

/** Fertig bearbeitete Fotos aus Austausch/Fertig übernehmen. Gibt die betroffenen Kunden zurück. */
function finals_scan(?int $onlyKg = null): array
{
    $root = exchange_dir('Fertig', null, false);
    if (!$root || !is_dir($root)) {
        return [];
    }
    $changed = [];
    foreach (glob($root . '/*_k*', GLOB_ONLYDIR) ?: [] as $dir) {
        if (!preg_match('/_k(\d+)$/', $dir, $m)) {
            continue;
        }
        $kgId = (int)$m[1];
        if ($onlyKg && $kgId !== $onlyKg) {
            continue;
        }
        $kg = row('SELECT * FROM kindergartens WHERE id = ?', [$kgId]);
        if (!$kg) {
            continue;
        }
        $byBase = photos_by_base($kgId);
        $limit = time() - 60;
        $n = 0;
        $nc = 0;
        $unknown = 0;
        $plan = null;
        $productFolders = null;
        $issues = [];
        $haveCrop = [];
        foreach (rows('SELECT photo_id, folder, src_mtime, src_name FROM crop_files WHERE kg_id = ?', [$kgId]) as $c) {
            $haveCrop[folder_key($c['folder']) . '|' . mb_strtolower($c['src_name'])] = (int)$c['src_mtime'];
        }
        $len = strlen(rtrim($dir, '/')) + 1;
        foreach (list_files($dir) as $path) {
            if (!in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), IMPORT_EXT, true)) {
                continue;
            }
            $mt = (int)filemtime($path);
            if ($mt > $limit) {
                continue; // wird gerade noch synchronisiert
            }
            $rel = substr($path, $len);
            $sub = str_contains($rel, '/') ? strstr($rel, '/', true) : '';
            // Unterordner = Produkt (zugeschnittene Abzüge), „Datei-Download“ (bzw. „Datei“) oder direkt im Kundenordner = fertige Datei
            if ($sub !== '' && !is_file_folder($sub)) {
                $plan ??= crop_plan(positions($kgId));
                $productFolders ??= array_map(fn($p) => folder_key(folder_name($p['name'])), rows('SELECT name FROM products'));
                $isPlan = (bool)array_filter(array_keys($plan), fn($f) => folder_key($f) === folder_key($sub));
                if ($isPlan || in_array(folder_key($sub), $productFolders, true)) {
                    $name = basename($path);
                    if (($haveCrop[folder_key($sub) . '|' . mb_strtolower($name)] ?? -1) === $mt) {
                        continue;
                    }
                    $err = crop_store($kgId, $sub, $path, $name, $mt, $plan, $byBase);
                    if ($err !== '') {
                        $issues[] = $err;
                    } else {
                        $nc++;
                    }
                    continue;
                }
                $issues[] = 'Ordner „' . $sub . '“ gehört zu keinem Produkt und ist nicht „' . FILE_FOLDER . '“ – ' . basename($path) . ' nicht übernommen';
                continue;
            }
            $base = mb_strtolower(pathinfo($path, PATHINFO_FILENAME));
            if (!isset($byBase[$base])) {
                $unknown++;
                continue;
            }
            foreach ($byBase[$base] as $p) {
                if ((int)$p['final_src_mtime'] === $mt) {
                    continue;
                }
                $dest = $kgId . '/' . $p['id'] . '.jpg';
                @mkdir(MEDIA_DIR . '/finals/' . $kgId, 0775, true);
                if (@copy($path, MEDIA_DIR . '/finals/' . $dest)) {
                    q('UPDATE photos SET final_file = ?, final_src_mtime = ?, final_at = CURRENT_TIMESTAMP WHERE id = ?', [$dest, $mt, $p['id']]);
                    quality_note($kgId, 'file|' . mb_strtolower(basename($path)), quality_issues($path, basename($path), 'file'));
                    $n++;
                }
            }
        }
        if ($plan !== null || $issues) {
            q('INSERT OR REPLACE INTO settings (k, v) VALUES (?, ?)', ['crop_issues_' . $kgId, json_encode(array_values(array_unique($issues)), JSON_UNESCAPED_UNICODE)]);
        }
        if ($nc) {
            worker_log("Zuschnitte: $nc Dateien für „{$kg['name']}“ übernommen" . ($issues ? ', ' . count($issues) . ' Hinweise' : ''));
        }
        if ($n) {
            worker_log("Fertig: $n bearbeitete Fotos für „{$kg['name']}“ übernommen" . ($unknown ? ", $unknown Dateien ohne passendes Foto" : ''));
            $changed[$kgId] = $kg;
        }
    }
    foreach ($changed as $kg) {
        if (setting('auto_deliver', '1') === '1') {
            deliveries_run($kg);
        }
    }
    return $changed;
}

/** Fotos einer Bestellung, die als Datei bestellt wurden. */
function order_digital_photos(int $orderId): array
{
    $ids = [];
    foreach (rows('SELECT photo_id, lab_code FROM order_items WHERE order_id = ? AND photo_id IS NOT NULL', [$orderId]) as $i) {
        if (product_has_file(['lab_code' => (string)$i['lab_code']])) {
            $ids[(int)$i['photo_id']] = true;
        }
    }
    return array_keys($ids);
}

function delivery_for(int $orderId): ?array
{
    return row('SELECT * FROM deliveries WHERE order_id = ?', [$orderId]);
}

/** Download-Links anlegen (sobald alle bestellten Dateien fertig sind) und per Mail verschicken. */
function deliveries_run(?array $kg = null, bool $send = true): array
{
    $orders = $kg ? rows("SELECT * FROM orders WHERE kg_id = ? AND status <> 'storniert'", [$kg['id']])
        : rows("SELECT o.* FROM orders o JOIN kindergartens k ON k.id = o.kg_id WHERE o.status <> 'storniert' AND k.closed_at IS NOT NULL");
    $created = $sent = $waiting = $unpaid = 0;
    $days = max(1, (int)setting('delivery_days', '60'));
    foreach ($orders as $o) {
        $ids = order_digital_photos((int)$o['id']);
        if (!$ids) {
            continue;
        }
        if (!in_array($o['status'], ['bezahlt', 'in_produktion', 'ausgeliefert'], true)) {
            $unpaid++; // Dateien erst nach der Zahlung
            continue;
        }
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $ready = (int)val("SELECT COUNT(*) FROM photos WHERE id IN ($ph) AND final_file IS NOT NULL", $ids);
        if ($ready < count($ids)) {
            $waiting++;
            continue;
        }
        $d = delivery_for((int)$o['id']);
        if (!$d) {
            q('INSERT INTO deliveries (order_id, token, expires_at) VALUES (?, ?, ?)',
                [$o['id'], bin2hex(random_bytes(16)), date('Y-m-d', strtotime("+$days days"))]);
            $d = delivery_for((int)$o['id']);
            $created++;
        }
        if ($send && !$d['sent_at'] && filter_var((string)$o['email'], FILTER_VALIDATE_EMAIL)) {
            $c = row('SELECT * FROM children WHERE id = ?', [$o['child_id']]) ?: ['first_name' => '', 'last_name' => '', 'code' => '', 'parent_name' => ''];
            $k = $kg ?: row('SELECT * FROM kindergartens WHERE id = ?', [$o['kg_id']]);
            $ol = $o['lang'] ?? null;
            $prevLang = lang_set($ol);
            $vars = ['eltern' => $o['parent_name'], 'kind' => trim($c['first_name'] . ' ' . $c['last_name']) ?: t('deinem Kind'),
                'kunde' => $k['name'] ?? '', 'link' => base_url() . '/?d=' . $d['token'] . ($ol && $ol !== 'de' ? '&lang=' . $ol : ''), 'bis' => date_de($d['expires_at'])];
            lang_set($prevLang);
            if (send_template('delivery', $o['email'], $vars, 'order:' . $o['id'], $ol)) {
                q('UPDATE deliveries SET sent_at = CURRENT_TIMESTAMP WHERE id = ?', [$d['id']]);
                $sent++;
            }
        }
    }
    if ($created || $sent) {
        worker_log("Download-Links: $created neu, $sent per Mail verschickt" . ($waiting ? ", $waiting Bestellungen warten noch auf Dateien" : ''));
    }
    return ['created' => $created, 'sent' => $sent, 'waiting' => $waiting, 'unpaid' => $unpaid];
}

/**
 * DSGVO: nicht bestellte Fotos nach der eingestellten Frist (Monate nach Bestellschluss) löschen.
 * Bestellte Fotos (auch Gruppenfotos aus Paketen und aus der Anmeldung) bleiben erhalten.
 */
function purge_unordered(?int $onlyKg = null, bool $dry = false): array
{
    $months = (int)setting('delete_unordered_months', '6');
    $res = [];
    if ($months <= 0 && $onlyKg === null) {
        return $res;
    }
    $kgs = $onlyKg ? rows('SELECT * FROM kindergartens WHERE id = ?', [$onlyKg])
        : rows("SELECT * FROM kindergartens WHERE purged_at IS NULL AND order_deadline IS NOT NULL AND order_deadline <> '' AND date(order_deadline, ?) < date('now')", ['+' . $months . ' months']);
    foreach ($kgs as $kg) {
        $keep = array_map('intval', array_column(rows("SELECT DISTINCT i.photo_id FROM order_items i JOIN orders o ON o.id = i.order_id
            WHERE o.kg_id = ? AND o.status <> 'storniert' AND i.photo_id IS NOT NULL", [$kg['id']]), 'photo_id'));
        foreach (registration_group_kids((int)$kg['id']) as $c) {
            if ($c['group_id'] && ($ph = main_group_photo((int)$c['group_id']))) {
                $keep[] = (int)$ph['id'];
            }
        }
        $del = array_values(array_filter(rows('SELECT * FROM photos WHERE kg_id = ?', [$kg['id']]), fn($p) => !in_array((int)$p['id'], $keep, true)));
        $res[(int)$kg['id']] = count($del);
        if ($dry) {
            continue;
        }
        foreach ($del as $p) {
            delete_photo_files($p);
            q('DELETE FROM photos WHERE id = ?', [$p['id']]);
        }
        q('UPDATE kindergartens SET purged_at = CURRENT_TIMESTAMP WHERE id = ?', [$kg['id']]);
        worker_log('DSGVO: ' . count($del) . ' nicht bestellte Fotos von „' . $kg['name'] . '“ gelöscht');
        admin_log('Nicht bestellte Fotos gelöscht (Frist)', 'kg:' . $kg['id'], count($del) . ' Fotos');
    }
    return $res;
}

// ---- Hintergrunddienst -----------------------------------------------------------------

/** Ein Durchlauf des Hintergrunddienstes. $force: alle Aufgaben sofort. */
function worker_tick(bool $force = false): void
{
    static $last = [];
    settings_reload();
    set_setting('worker_heartbeat', (string)time());
    $due = function (string $k, int $sec) use (&$last, $force): bool {
        if ($force || time() - ($last[$k] ?? 0) >= $sec) {
            $last[$k] = time();
            return true;
        }
        return false;
    };
    if (!MEDIA_OK) { // Medien-Platte (NAS) fehlt: nichts importieren oder übernehmen, sonst landen Fotos auf der Systemplatte
        if ($due('media_warn', 3600)) {
            worker_log('Medien-Platte nicht eingebunden (' . MEDIA_DIR . ') – Import und fertige Fotos pausieren', 'error');
        }
        if ($due('mails', 600)) {
            close_due();
            reminders_run();
        }
        return;
    }
    import_scan();
    foreach (rows("SELECT id FROM import_jobs WHERE status = 'neu' ORDER BY id") as $j) {
        import_analyze((int)$j['id']);
    }
    foreach (rows("SELECT id FROM import_jobs WHERE status = 'freigegeben' ORDER BY id") as $j) {
        import_publish((int)$j['id']);
    }
    if ($due('finals', 120)) {
        finals_scan();
    }
    if ($due('mails', 600)) {
        close_due();
        foreach (rows("SELECT * FROM kindergartens WHERE published_at IS NOT NULL AND closed_at IS NULL") as $kgA) {
            auto_group_orders($kgA); // Gruppenfoto kam erst nach der Freigabe dazu
        }
        notify_online();
        reminders_run();
        if (setting('auto_deliver', '1') === '1') {
            deliveries_run();
        }
    }
    if ($due('purge', 21600)) {
        purge_unordered();
    }
    if ($due('jobs', 3600)) { // 2.12: geplante Löschungen im Bereich Aufträge
        jobs_tick();
    }
    if ($due('calc', 21600)) { // 2.13: Erfahrungswerte aus Kunden nach Ende der Bestellphase
        calc_tick();
    }
    if (tr_key() !== '' && $due('translate', setting('tr_last_error') !== '' ? 1800 : 60)) { // neue Pakete/Produkte übersetzen
        tr_run(5);
    }
    if ($due('cleanup', 86400)) {
        q("DELETE FROM admin_log WHERE ts < datetime('now', ?)", ['-' . max(30, (int)setting('admin_log_days', '365')) . ' days']);
        q("DELETE FROM worker_log WHERE ts < datetime('now', '-30 days')");
        q("DELETE FROM mail_log WHERE created_at < datetime('now', '-365 days')");
        $nc = cache_cleanup();
        if ($nc) {
            worker_log($nc . ' alte Vorschauen aufgeräumt');
        }
        foreach (glob(DATA_DIR . '/tmp/*') ?: [] as $f) {
            if (filemtime($f) < time() - 86400) {
                @unlink($f);
            }
        }
    }
}

/**
 * 2.8: „Nur Gruppenfoto“ aus der Anmeldung wird automatisch bestellt, sobald die Galerie online ist und es ein Gruppenfoto gibt.
 * Kinder, die du beim Freigeben als „nicht dabei“ abgewählt hast, bekommen keine Bestellung. Preis wie bei der Anmeldung.
 * Gibt die Zahl neuer Bestellungen zurück.
 */
function auto_group_orders(array $kg, bool $mail = true): int
{
    if (empty($kg['published_at'])) {
        return 0;
    }
    $created = [];
    foreach (registration_group_kids((int)$kg['id']) as $c) {
        $ph = $c['group_id'] ? row('SELECT * FROM photos WHERE group_id = ? AND child_id IS NULL AND hidden = 0 ORDER BY sort, id LIMIT 1', [(int)$c['group_id']]) : null;
        if (!$ph) {
            continue; // noch kein Gruppenfoto – beim nächsten Durchlauf
        }
        $pk = row('SELECT * FROM packages WHERE id = ?', [(int)$c['package_id']]);
        $pr = $pk && $pk['group_product_id'] ? (products_all()[(int)$pk['group_product_id']] ?? null) : null;
        if (!$pk || !$pr) {
            continue;
        }
        $price = $c['reg_price_cents'] !== null ? (int)$c['reg_price_cents'] : (int)$pk['price_cents'];
        db()->beginTransaction();
        q('INSERT INTO orders (kg_id, child_id, parent_name, email, phone, note, lang, auto_group) VALUES (?, ?, ?, ?, ?, ?, ?, 1)',
            [$kg['id'], $c['id'], (string)$c['parent_name'], (string)$c['parent_email'], (string)($c['parent_phone'] ?? ''), '', (string)($c['lang'] ?: 'de')]);
        $oid = (int)db()->lastInsertId();
        $ins = 'INSERT INTO order_items (order_id, photo_id, photo_orig_name, product_id, product_name, lab_code, unit_cents, qty, kind, package_id) VALUES (?,?,?,?,?,?,?,?,?,?)';
        q($ins, [$oid, null, null, null, $pk['name'], null, $price, 1, 'package', $pk['id']]);
        q($ins, [$oid, $ph['id'], $ph['orig_name'], $pr['id'], $pk['name'] . ': ' . $pr['name'], $pr['lab_code'], 0, max(1, (int)$pk['group_qty']), 'pkg_photo', $pk['id']]);
        q('UPDATE orders SET order_no = ?, total_cents = ? WHERE id = ?', [date('y') . '-' . str_pad((string)$oid, 4, '0', STR_PAD_LEFT), $price, $oid]);
        db()->commit();
        order_snapshot($oid);
        $created[] = [$oid, (string)($c['lang'] ?: 'de')];
    }
    if ($created) {
        worker_log(count($created) . ' Gruppenfoto-Bestellungen aus der Anmeldung für „' . $kg['name'] . '“ angelegt');
        if ($mail) {
            foreach ($created as [$oid, $l]) {
                $prev = lang_set($l);
                order_mails([$oid], false);
                lang_set($prev);
            }
        }
    }
    return count($created);
}

/** Mail an die Eltern, wenn ihr Kind beim Fototag nicht da war (einmal, wenn in den Einstellungen eingeschaltet). */
function absent_mail(int $childId): bool
{
    if (setting('absent_mail', '1') !== '1') {
        return false;
    }
    $c = row('SELECT * FROM children WHERE id = ?', [$childId]);
    if (!$c || !empty($c['absent_mail_at']) || !filter_var((string)$c['parent_email'], FILTER_VALIDATE_EMAIL)) {
        return false;
    }
    $kg = row('SELECT * FROM kindergartens WHERE id = ?', [$c['kg_id']]);
    $prev = lang_set($c['lang'] ?: 'de');
    $studio = setting('studio_name');
    $subj = t('Fototag') . ' ' . ($kg['name'] ?? '') . ' – ' . trim($c['first_name'] . ' ' . $c['last_name']);
    $plain = t('Hallo {eltern},', ['eltern' => (string)$c['parent_name']]) . "\n\n" .
        t('Dein Kind war am Fototag nicht da, darum gibt es diesmal keine Fotos und es wird nichts verrechnet.') . "\n\n" .
        t('Fragen oder doch etwas anderes gewünscht? Melde dich einfach bei uns.');
    $body = $plain . "\n\n" . $studio . "\n" . implode("\n", function_exists('studio_contact_lines') ? studio_contact_lines() : []) . "\n";
    $lang = lang();
    lang_set($prev);
    $ok = send_parent_mail('absent', (string)$c['parent_email'], $subj, $body, $plain, '', 'child:' . $childId, $lang);
    if ($ok) {
        q('UPDATE children SET absent_mail_at = CURRENT_TIMESTAMP WHERE id = ?', [$childId]);
    }
    return $ok;
}

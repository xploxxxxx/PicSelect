<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';
header('X-Robots-Tag: noindex, nofollow');

$p = $_GET['p'] ?? '';
$post = $_SERVER['REQUEST_METHOD'] === 'POST';
if (isset($_POST['parent_first']) || isset($_POST['parent_last'])) { // Vor- und Nachname der Eltern → parent_name (beide nötig)
    $pf = trim((string)preg_replace('/\s+/u', ' ', (string)($_POST['parent_first'] ?? '')));
    $pl = trim((string)preg_replace('/\s+/u', ' ', (string)($_POST['parent_last'] ?? '')));
    $_POST['parent_name'] = $pf !== '' && $pl !== '' ? $pf . ' ' . $pl : '';
}
$ajax = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch';
foreach (['children', 'pkg', 'add', 'dig', 'loaded', 'cart_hash'] as $k) {
    $_SESSION[$k] = $_SESSION[$k] ?? [];
}
i18n_init();

// ---- Daten der Eltern-Sitzung --------------------------------------------------------

function my_children(): array
{
    $ids = array_map('intval', $_SESSION['children']);
    if (!$ids) {
        return [];
    }
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $out = [];
    foreach (rows("SELECT c.*, g.name AS gname, k.name AS kg_name FROM children c
        LEFT JOIN groups_ g ON g.id = c.group_id JOIN kindergartens k ON k.id = c.kg_id WHERE c.id IN ($ph)", $ids) as $c) {
        $out[(int)$c['id']] = $c;
    }
    // Reihenfolge wie hinzugefügt
    $sorted = [];
    foreach ($ids as $id) {
        if (isset($out[$id])) {
            $sorted[$id] = $out[$id];
            cart_load($out[$id]);
        }
    }
    return $sorted;
}

function kg_of(array $c): array
{
    static $cache = [];
    $id = (int)$c['kg_id'];
    return $cache[$id] ??= row('SELECT * FROM kindergartens WHERE id = ?', [$id]);
}

function child_photos(array $c): array
{
    return rows('SELECT * FROM photos WHERE hidden = 0 AND (child_id = ? OR (group_id IS NOT NULL AND group_id = ?)) ORDER BY group_id IS NOT NULL, sort, id',
        [$c['id'], $c['group_id'] ?? 0]);
}

function portraits_of(array $c): array
{
    return array_map('intval', array_column(array_filter(child_photos($c), fn($ph) => !$ph['group_id']), 'id'));
}

function group_photos_of(array $c): array
{
    return array_map('intval', array_column(array_filter(child_photos($c), fn($ph) => (bool)$ph['group_id']), 'id'));
}

/** Kann dieses Paket für das Kind gefüllt werden (sind passende Fotos online)? */
function pkg_possible(array $pkg, array $c): bool
{
    return (int)$pkg['n_photos'] > 0 ? (bool)portraits_of($c) : (bool)group_photos_of($c) || !(int)$pkg['with_group'];
}

/**
 * Gewähltes, noch nicht bestelltes Paket samt den in dieser Sitzung belegten Plätzen (oder null).
 * Plätze = einzelne Produkte des Pakets (teuerstes zuerst), jeder Platz bekommt ein Foto; dasselbe Foto darf mehrfach vorkommen,
 * es dürfen aber höchstens n_photos verschiedene Fotos sein.
 */
function pkg_state(array $c): ?array
{
    $cid = (int)$c['id'];
    $pkg = pending_package($c);
    if (!$pkg) {
        unset($_SESSION['pkg'][$cid]);
        return null;
    }
    $sel = $_SESSION['pkg'][$cid] ?? [];
    if ((int)($sel['package'] ?? 0) !== (int)$pkg['id']) {
        $sel = ['package' => (int)$pkg['id'], 'fill' => $sel['fill'] ?? [], 'group' => $sel['group'] ?? []];
    }
    $slots = pkg_slots($pkg);
    $portraits = portraits_of($c);
    $groups = group_photos_of($c);
    $n = (int)$pkg['n_photos'];
    $fill = [];
    $distinct = [];
    foreach ($slots as $i => $_) {
        $pid = (int)($sel['fill'][$i] ?? 0);
        if (!in_array($pid, $portraits, true)) {
            $fill[$i] = null;
            continue;
        }
        if (!in_array($pid, $distinct, true)) {
            if (count($distinct) >= $n) {
                $fill[$i] = null;
                continue;
            }
            $distinct[] = $pid;
        }
        $fill[$i] = $pid;
    }
    if ($n === 1 && $distinct) { // nur ein Wunschfoto: alle Plätze mit diesem Foto
        $fill = array_fill(0, count($slots), $distinct[0]);
    }
    $gp = pkg_group_product($pkg);
    $needG = $gp && $groups ? 1 : 0;
    $selG = array_values(array_intersect(array_map('intval', $sel['group'] ?? []), $groups));
    $groupOk = !empty($sel['group_ok']);
    if ($needG && !$selG) {
        $favG = array_values(array_intersect(favorites_of($cid), $groups));
        $selG = [$favG[0] ?? $groups[0]]; // markiertes Gruppenfoto vorgewählt, sonst das erste
        if (count($favG) === 1) {
            $groupOk = true; // genau ein Gruppenfoto markiert: Auswahlschritt entfällt
        }
    }
    $selG = array_slice($selG, 0, $needG);
    $_SESSION['pkg'][$cid] = ['package' => (int)$pkg['id'], 'fill' => $fill, 'group' => $selG] + ($groupOk ? ['group_ok' => true] : []);
    $filled = count(array_filter($fill, fn($v) => $v !== null));
    return [
        'pkg' => $pkg, 'slots' => $slots, 'fill' => $fill, 'photos' => $distinct, 'group' => $selG, 'n' => $n,
        'needG' => $needG, 'group_product' => $gp, 'portraits' => $portraits, 'groups' => $groups,
        'ok' => pkg_possible($pkg, $c),
        'complete' => pkg_possible($pkg, $c) && $filled === count($slots) && count($selG) === $needG,
    ];
}

/** Bereits bestelltes Paket mit den dafür bestellten Fotos (für Nachbestellung und späteres Datei-Upgrade). */
function ordered_pkg(array $c): ?array
{
    $info = ordered_package_info((int)$c['id']);
    if (!$info) {
        return null;
    }
    $pk = $gr = [];
    foreach ($info['photos_all'] as $pid => $isGroup) {
        if ($isGroup) {
            $gr[] = $pid;
        } else {
            $pk[] = $pid;
        }
    }
    return ['pkg' => $info['pkg'], 'photos' => $pk, 'group' => $gr];
}

function group_only(array $c, ?array $st): bool
{
    if ($st) {
        return (int)$st['pkg']['n_photos'] === 0;
    }
    return !portraits_of($c);
}

/** Aktive Produkte mit den Preisen des aktuellen Vorlagen-Sets (siehe price_set()). */
function products_by_id(): array
{
    static $all = [];
    $s = price_set();
    if (!isset($all[$s])) {
        $all[$s] = [];
        foreach (with_set_prices(rows('SELECT * FROM products WHERE active = 1 ORDER BY sort, id'), $s) as $pr) {
            $all[$s][(int)$pr['id']] = $pr;
        }
    }
    return $all[$s];
}

/** Produkt ohne Datei-Anteil („Foto 13×18 + Datei“ → „Foto 13×18“), oder null wenn es nur die Datei ist. */
function print_only_product(int $productId): ?int
{
    $all = products_by_id();
    $pr = $all[$productId] ?? null;
    if (!$pr || !product_has_file($pr)) {
        return $productId;
    }
    $want = array_values(array_filter(product_codes($pr), fn($c) => $c !== 'digital'));
    if (!$want) {
        return null;
    }
    foreach ($all as $id => $p) {
        if (product_codes($p) === $want) {
            return $id;
        }
    }
    return null;
}

/** Paket aus der Anmeldung (Untergrenze) oder null. */
function reg_floor(array $c): ?array
{
    return !empty($c['reg_package_id']) ? row('SELECT * FROM packages WHERE id = ?', [$c['reg_package_id']]) : null;
}

/** Pakete, die die Eltern jetzt wählen dürfen: gleiche Gruppe, Fotos vorhanden, nicht günstiger als das Paket aus der Anmeldung. */
function allowed_packages(array $c): array
{
    if (child_ordered_package((int)$c['id']) !== null) {
        return [];
    }
    $floor = reg_floor($c);
    $nFav = count(array_intersect(favorites_of((int)$c['id']), portraits_of($c)));
    $out = [];
    foreach (packages_for($c['group_id'] ? (int)$c['group_id'] : null) as $pk) {
        if (!pkg_possible($pk, $c)) {
            continue;
        }
        if ($floor && (int)$pk['price_cents'] < (int)$floor['price_cents'] && (int)$pk['id'] !== (int)$floor['id']) {
            continue;
        }
        if ((int)($pk['min_favs'] ?? 0) > $nFav && (int)$pk['id'] !== (int)($floor['id'] ?? 0) && (int)$pk['id'] !== (int)($c['package_id'] ?? 0)) {
            continue; // erst ab einer Mindestzahl Lieblingsfotos sichtbar
        }
        $out[] = $pk;
    }
    if ($floor && !array_filter($out, fn($p) => (int)$p['id'] === (int)$floor['id']) && pkg_possible($floor, $c)) {
        array_unshift($out, $floor); // auch ein inzwischen deaktiviertes Anmelde-Paket bleibt wählbar
    }
    return $out;
}

/** Empfehlung: das kleinste Paket, in das alle Lieblingsfotos passen (sonst das größte). */
function recommend_package(array $c, array $list): ?array
{
    $nFav = count(array_intersect(favorites_of((int)$c['id']), portraits_of($c)));
    $solo = array_values(array_filter($list, fn($p) => (int)$p['n_photos'] > 0));
    if (!$solo || $nFav === 0) {
        return null;
    }
    usort($solo, fn($a, $b) => (int)$a['price_cents'] <=> (int)$b['price_cents']);
    foreach ($solo as $p) {
        if ((int)$p['n_photos'] >= $nFav) {
            return $p;
        }
    }
    return end($solo);
}

/** Fotos für den Schritt „Extras“: Paketfotos, übrige Lieblingsfotos, Gruppenfotos. */
function extra_photo_ids(array $c, ?array $st): array
{
    $pkgPhotos = $st ? $st['photos'] : (($o = ordered_pkg($c)) ? $o['photos'] : []);
    $fav = array_values(array_intersect(favorites_of((int)$c['id']), portraits_of($c)));
    return array_values(array_unique(array_merge($pkgPhotos, $fav, group_photos_of($c))));
}

/** Fotos, die im (noch nicht bestellten) Paket schon eine Datei haben, weil der Platz ein „Abzug + Datei“-Produkt ist. */
function pkg_file_photos(?array $st): array
{
    if (!$st) {
        return [];
    }
    $out = [];
    foreach ($st['slots'] as $i => $prod) {
        if (($st['fill'][$i] ?? null) !== null && product_has_file($prod)) {
            $out[] = (int)$st['fill'][$i];
        }
    }
    if ($st['group_product'] && product_has_file($st['group_product'])) {
        $out = array_merge($out, array_map('intval', $st['group']));
    }
    return array_values(array_unique($out));
}

/** Darf das Gruppenfoto als Datei bestellt werden? Nur wenn das Paket „auch Gruppenfoto als Datei“ hat. */
function group_file_ok(array $c, ?array $st): bool
{
    $pk = $st['pkg'] ?? (($o = ordered_pkg($c)) ? $o['pkg'] : null);
    return $pk !== null && (int)$pk['digital_group'] === 1;
}

/** Datei-Upgrade-Angebot für die Paketfotos (gewähltes oder bereits bestelltes Paket), oder null. */
function dig_quote(array $c, ?array $st): ?array
{
    $owned = array_merge(owned_files((int)$c['id']), pkg_file_photos($st)); // Paket-Dateien nicht noch einmal verrechnen
    if ($st) {
        $q = digital_quote($st['pkg'], $st['photos'], [], $owned, $st['group']);
        $q['pkg_row'] = $st['pkg'];
    } elseif ($o = ordered_pkg($c)) {
        $q = digital_quote($o['pkg'], $o['photos'], [], $owned, $o['group']);
        $q['pkg_row'] = $o['pkg'];
    } else {
        return null;
    }
    return $q['photos'] && $q['cents'] > 0 ? $q : null;
}

/**
 * Alles, was für dieses Kind gerade bestellt würde.
 * Einzelpositionen kommen aus $_SESSION['add'][Kind][Foto][Produkt] = Menge.
 * Dateien werden je Foto nur einmal verrechnet: schon gekaufte und die im Datei-Upgrade sind frei (nur der Abzug zählt),
 * mit Datei-Upgrade kostet jede weitere Datei den günstigeren Upgrade-Preis.
 */
function basket(array $c): array
{
    price_set(kg_set_id((int)$c['kg_id'])); // Preise aus dem Vorlagen-Set dieses Kunden
    $cid = (int)$c['id'];
    $st = pkg_state($c);
    $had = child_ordered_package($cid);
    $pkgOk = $st && $st['complete'];
    $ready = $st ? $pkgOk : ($had !== null || !package_required($c));
    $dq = $ready ? dig_quote($c, $st) : null;
    $dig = $dq && !empty($_SESSION['dig'][$cid]) ? $dq : null;
    $hasFile = array_merge(owned_files($cid), pkg_file_photos($st)); // auch Dateien, die schon im Paket stecken
    if ($dig) {
        $hasFile = array_merge($hasFile, $dig['photos']);
    }
    $pkgRow = $dq['pkg_row'] ?? ($st['pkg'] ?? null);
    $extraFile = $dig && $pkgRow ? digital_extra_cents($pkgRow) : null;
    $prods = products_by_id();
    $allowed = $ready ? extra_photo_ids($c, $st) : [];
    $noGroupFile = $ready && !group_file_ok($c, $st) ? group_photos_of($c) : [];
    $groupIds = $ready ? group_photos_of($c) : [];
    $items = [];
    foreach ($ready ? ($_SESSION['add'][$cid] ?? []) : [] as $pid => $list) {
        $pid = (int)$pid;
        if (!in_array($pid, $allowed, true)) {
            continue;
        }
        foreach ((array)$list as $prodId => $qty) {
            $pr = $prods[(int)$prodId] ?? null;
            $qty = max(0, min(20, (int)$qty));
            if (!$pr || !$qty) {
                continue;
            }
            if (product_has_file($pr) && in_array($pid, $noGroupFile, true)) {
                continue; // Gruppenfoto als Datei nur, wenn das Paket es enthält
            }
            if (!(int)($pr['group_ok'] ?? 1) && in_array($pid, $groupIds, true)) {
                continue; // z. B. Sticker gibt es nicht als Gruppenfoto
            }
            $unit = (int)$pr['price_cents'];
            $note = '';
            $eff = (int)$prodId;
            if (product_has_file($pr)) {
                $qty = 1; // eine Datei je Foto reicht
                $printId = print_only_product($eff);
                $printCents = $printId !== null && $printId !== $eff ? (int)($prods[$printId]['price_cents'] ?? 0) : 0;
                if (in_array($pid, $hasFile, true)) { // Datei ist schon da
                    $unit = $printCents;
                    $note = 'covered';
                } elseif ($extraFile !== null) { // weiteres Foto zum Upgrade-Preis
                    $unit = min($unit, $printCents + $extraFile);
                    $note = 'upgrade';
                    $hasFile[] = $pid;
                } else {
                    $hasFile[] = $pid;
                }
                if ($note === 'covered' && $printCents === 0) {
                    $items[] = ['photo' => $pid, 'product' => $eff, 'qty' => 1, 'unit' => 0, 'note' => 'covered', 'skip' => true];
                    continue;
                }
            }
            $items[] = ['photo' => $pid, 'product' => $eff, 'qty' => $qty, 'unit' => $unit, 'note' => $note, 'skip' => false];
        }
    }
    $total = ($pkgOk ? (int)$st['pkg']['price_cents'] : 0) + ($dig ? (int)$dig['cents'] : 0);
    $lines = ($pkgOk ? 1 : 0) + ($dig ? 1 : 0);
    $hasFiles = (bool)$dig || (bool)pkg_file_photos($st); // auch „Abzug + Datei“ im Paket braucht eine E-Mail für den Link
    foreach ($items as $i) {
        if ($i['skip']) {
            continue;
        }
        $total += $i['unit'] * $i['qty'];
        $lines += $i['qty'];
        $hasFiles = $hasFiles || product_has_file($prods[$i['product']]);
    }
    $fee = $lines > 0 ? reorder_fee_cents(kg_of($c)) : 0; // Aufschlag im Nachbestell-Fenster (je Bestellung einmal)
    $total += $fee;
    return compact('st', 'had', 'pkgOk', 'ready', 'dq', 'dig', 'hasFile', 'items', 'total', 'lines', 'hasFiles', 'allowed', 'noGroupFile', 'groupIds', 'fee');
}

function cart_count(): int
{
    $n = 0;
    foreach (my_children() as $c) {
        $n += basket($c)['lines'];
    }
    return $n;
}

/** Auswahl (Paketfotos, Extras, Datei-Upgrade) beim Kind speichern, damit sie auch nach dem Schließen des Browsers bleibt. */
function cart_save(int $cid): void
{
    $data = ['pkg' => $_SESSION['pkg'][$cid] ?? null, 'add' => $_SESSION['add'][$cid] ?? null, 'dig' => !empty($_SESSION['dig'][$cid])];
    $json = (string)json_encode($data);
    q('UPDATE children SET cart_json = ? WHERE id = ?', [$json, $cid]);
    $_SESSION['cart_hash'][$cid] = md5($json);
}

function cart_load(array $c): void
{
    // Die gespeicherte Auswahl beim Kind ist maßgeblich: hat ein anderes Gerät sie geändert oder bestellt, übernimmt diese Sitzung den neuen Stand
    $cid = (int)$c['id'];
    $raw = (string)($c['cart_json'] ?? '');
    $hash = md5($raw);
    $first = !isset($_SESSION['cart_hash'][$cid]);
    if (!$first && $_SESSION['cart_hash'][$cid] === $hash) {
        return;
    }
    $_SESSION['cart_hash'][$cid] = $hash;
    $_SESSION['loaded'][$cid] = true;
    $d = json_decode($raw, true);
    if ($first) { // erste Anfrage dieser Sitzung: Gespeichertes übernehmen, wo die Sitzung noch nichts hat
        if (is_array($d)) {
            if (!empty($d['pkg']) && empty($_SESSION['pkg'][$cid])) {
                $_SESSION['pkg'][$cid] = $d['pkg'];
            }
            if (!empty($d['add']) && empty($_SESSION['add'][$cid])) {
                $_SESSION['add'][$cid] = $d['add'];
            }
            if (!empty($d['dig'])) {
                $_SESSION['dig'][$cid] = true;
            }
        }
        return;
    }
    // geändert auf einem anderen Gerät (oder dort bestellt): komplett übernehmen
    unset($_SESSION['pkg'][$cid], $_SESSION['add'][$cid], $_SESSION['dig'][$cid]);
    if (is_array($d)) {
        if (!empty($d['pkg'])) {
            $_SESSION['pkg'][$cid] = $d['pkg'];
        }
        if (!empty($d['add'])) {
            $_SESSION['add'][$cid] = $d['add'];
        }
        if (!empty($d['dig'])) {
            $_SESSION['dig'][$cid] = true;
        }
    }
}

/** Code prüfen. Gibt [Art, Kind-ID] zurück: 'ok' (in die Sitzung aufgenommen) oder 'claim' (Karte noch nicht eingetragen). */
function try_code(string $raw): ?array
{
    global $CONFIG;
    $code = norm_code($raw);
    $ip = client_ip();
    q('DELETE FROM code_attempts WHERE ts < ?', [time() - 3600]);
    if ((int)val('SELECT COUNT(*) FROM code_attempts WHERE ip = ?', [$ip]) >= (int)($CONFIG['max_code_attempts'] ?? 20)) {
        flash(t('Zu viele Fehlversuche. Bitte in einer Stunde erneut versuchen.'), 'err');
        return null;
    }
    $c = strlen($code) === 8 ? row('SELECT c.*, k.active, k.gallery_until, k.published_at, k.downloads_released_at, k.order_deadline FROM children c JOIN kindergartens k ON k.id = c.kg_id WHERE c.code = ?', [$code]) : null;
    if (!$c) {
        q('INSERT INTO code_attempts (ip, ts) VALUES (?, ?)', [$ip, time()]);
        flash(t('Diesen Code kennen wir nicht. Bitte genau so eingeben, wie er auf der Karte steht.'), 'err');
        return null;
    }
    if (!gallery_open($c)) {
        // Galerie schon zu, aber Download-Bereich freigegeben: direkt zu den fertigen Dateien
        if (!empty($c['downloads_released_at']) && ($d = child_downloads((int)$c['id']))) {
            redirect('index.php?d=' . $d[0]['token']);
        }
        flash(t('Diese Galerie ist derzeit nicht freigeschaltet.'), 'warn');
        return null;
    }
    if (card_unclaimed($c)) {
        $_SESSION['claim'] = (int)$c['id'];
        return ['claim', (int)$c['id']];
    }
    session_regenerate_id(true);
    if (!in_array((int)$c['id'], $_SESSION['children'], true)) {
        $_SESSION['children'][] = (int)$c['id'];
    }
    return ['ok', (int)$c['id']];
}

/** Download-Links (fertige Dateien) eines Kindes, neueste zuerst. */
function child_downloads(int $childId): array
{
    return rows("SELECT d.token, d.expires_at, o.order_no FROM deliveries d JOIN orders o ON o.id = d.order_id
        WHERE o.child_id = ? AND o.status IN ('bezahlt', 'in_produktion', 'ausgeliefert') AND (d.expires_at IS NULL OR d.expires_at >= date('now')) ORDER BY o.id DESC", [$childId]);
}

function code_redirect(?array $r): void
{
    if (!$r) {
        redirect('index.php' . ($_SESSION['children'] ? '?p=add' : ''));
    }
    redirect($r[0] === 'claim' ? 'index.php?p=claim' : 'index.php?p=gallery&child=' . $r[1]);
}

function pay_text(array $kg): string
{
    return t(kg_card_cfg($kg)['pay'] ?: 'Bezahlung bei Abholung');
}

function thumbs(array $ids): string
{
    $h = '<div class="pkgthumbs">';
    foreach ($ids as $id) {
        $h .= '<img src="img.php?id=' . (int)$id . '&s=t" alt="">';
    }
    return $h . '</div>';
}


function photo_ok_for(int $photoId, array $c): bool
{
    $ph = row('SELECT * FROM photos WHERE id = ? AND hidden = 0', [$photoId]);
    return $ph && ((int)$ph['child_id'] === (int)$c['id'] || ($ph['group_id'] && (int)$ph['group_id'] === (int)$c['group_id']));
}

// ---- Eltern-Ansicht für den Admin (ohne Code) -------------------------------------------
if (!$post && $p === 'preview') {
    $pc = (int)($_GET['child'] ?? 0);
    if (!is_admin() || !row('SELECT 1 FROM children WHERE id = ?', [$pc])) {
        redirect('index.php');
    }
    if (!in_array($pc, $_SESSION['children'], true)) {
        $_SESSION['children'][] = $pc;
    }
    $_SESSION['admin_preview'] = true;
    redirect('index.php?p=gallery&child=' . $pc);
}
/** Admin schaut sich die Eltern-Ansicht an (auch wenn die Galerie noch offline ist). */
function admin_preview(): bool
{
    return !empty($_SESSION['admin_preview']) && is_admin();
}

// ---- Kurzlinks ------------------------------------------------------------------------
if (!$post && isset($_GET['a'])) { // Online-Fragebogen
    redirect('index.php?p=anmeldung&k=' . urlencode(norm_code((string)$_GET['a'])));
}
if (!$post && isset($_GET['c'])) { // QR-Code der Karte
    code_redirect(try_code((string)$_GET['c']));
}
if (!$post && isset($_GET['d'])) { // Download-Link
    $p = 'download';
}

// ---- Aktionen -------------------------------------------------------------------------
if ($post && $p !== 'anmeldung') { // der Fragebogen verarbeitet sein Formular selbst
    check_csrf();
    $kids = my_children();
    $cid = (int)($_POST['child'] ?? 0);
    $c = $kids[$cid] ?? null;
    $back = fn(string $page, string $anchor = '') => redirect('index.php?p=' . $page . '&child=' . $cid . ($anchor ? '#' . $anchor : ''));
    if ($c && !empty($c['revoked_at']) && $p !== 'revoke') { // nach einem Widerruf keine Änderungen und Bestellungen mehr für dieses Kind
        redirect('index.php?p=gallery&child=' . $cid);
    }

    if ($p === 'login') {
        code_redirect(try_code((string)($_POST['code'] ?? '')));
    }

    if ($p === 'revoke') { // 2.10: Widerruf der Einwilligung – Vermerk beim Kind und Mail ans Studio; gelöscht wird erst nach Bestätigung im Admin
        if (!$c) {
            redirect('index.php');
        }
        $note = mb_substr(trim((string)($_POST['note'] ?? '')), 0, 1000);
        if (empty($c['revoked_at'])) {
            q('UPDATE children SET revoked_at = CURRENT_TIMESTAMP, revoked_note = ? WHERE id = ?', [$note, $cid]);
            if (setting('admin_email') !== '') {
                $prevL = lang_set('de');
                $kgR = kg_of($c);
                send_mail(setting('admin_email'), 'Widerruf der Einwilligung: ' . child_name($c),
                    'Die Eltern von ' . child_name($c) . ' (' . ($kgR['name'] ?? '') . ($c['gname'] ? ', Gruppe ' . $c['gname'] : '') . ') haben die Einwilligung widerrufen.' .
                    ($note !== '' ? "\n\nAnmerkung: " . $note : '') . "\n\nBitte im Admin beim Kind prüfen und „Vollständig löschen“ bestätigen:\n" . base_url() . '/admin.php?a=child&id=' . $cid . "\n", 'admin', 'child:' . $cid);
                lang_set($prevL);
            }
        }
        flash(t('Danke, wir haben deinen Widerruf erhalten. Wir löschen die Fotos und Daten deines Kindes und melden uns, falls etwas unklar ist.'));
        redirect('index.php?p=gallery&child=' . $cid);
    }

    if ($p === 'claim') {
        $claimId = (int)($_SESSION['claim'] ?? 0);
        $cc = $claimId ? row('SELECT * FROM children WHERE id = ?', [$claimId]) : null;
        if (!$cc || !card_unclaimed($cc)) {
            redirect('index.php');
        }
        $f = array_map(fn($k) => trim((string)($_POST[$k] ?? '')), ['first_name' => 'first_name', 'last_name' => 'last_name',
            'parent_name' => 'parent_name', 'parent_email' => 'parent_email', 'parent_phone' => 'parent_phone']);
        $_SESSION['claim_form'] = $f;
        if ($f['first_name'] === '' || $f['last_name'] === '' || $f['parent_name'] === '') {
            flash(t('Bitte den Namen deines Kindes und deinen Namen angeben.'), 'err');
            redirect('index.php?p=claim');
        }
        if ($f['parent_email'] !== '' && !filter_var($f['parent_email'], FILTER_VALIDATE_EMAIL)) {
            flash(t('Die E-Mail-Adresse scheint nicht zu stimmen.'), 'err');
            redirect('index.php?p=claim');
        }
        if (!isset($_POST['agree_terms']) || !isset($_POST['agree_own'])) {
            flash(t('Bitte die AGB und die Erklärung bestätigen.'), 'err');
            redirect('index.php?p=claim');
        }
        $now = gmdate('Y-m-d H:i:s');
        q('UPDATE children SET first_name = ?, last_name = ?, parent_name = ?, parent_email = ?, parent_phone = ?, claimed_at = ?, terms_accepted_at = ?, lang = ?, consent_gallery = 1, consent_group = ? WHERE id = ?',
            [$f['first_name'], $f['last_name'], $f['parent_name'], $f['parent_email'], $f['parent_phone'], $now, $now, lang(), 1, $claimId]);
        unset($_SESSION['claim'], $_SESSION['claim_form']);
        session_regenerate_id(true);
        if (!in_array($claimId, $_SESSION['children'], true)) {
            $_SESSION['children'][] = $claimId;
        }
        flash(t('Eingetragen. Die Karte gehört jetzt zu {kind}.', ['kind' => $f['first_name'] . ' ' . $f['last_name']]));
        redirect('index.php?p=gallery&child=' . $claimId);
    }

    if (!$c) {
        if ($ajax) {
            http_response_code(403);
            exit;
        }
        redirect('index.php');
    }
    $kg = kg_of($c);
    price_set(kg_set_id($kg));
    $open = ordering_open($kg);

    if ($p === 'fav') { // Lieblingsfoto an/aus
        $pid = (int)($_POST['photo'] ?? 0);
        $ok = false;
        $on = false;
        $isPortrait = in_array($pid, portraits_of($c), true);
        $gIds = group_photos_of($c);
        $isGroup = in_array($pid, $gIds, true) && count($gIds) > 1; // Herz beim Gruppenfoto nur, wenn es mehrere zur Auswahl gibt
        if ($isPortrait || $isGroup) {
            if (val('SELECT 1 FROM favorites WHERE child_id = ? AND photo_id = ?', [$cid, $pid])) {
                q('DELETE FROM favorites WHERE child_id = ? AND photo_id = ?', [$cid, $pid]);
                unset($_SESSION['over'][$cid][$pid]);
                // 2.10: abgewähltes Lieblingsfoto verschwindet aus dem Paket – nur diese Plätze werden leer
                if (!empty($_SESSION['pkg'][$cid]['fill'])) {
                    foreach ($_SESSION['pkg'][$cid]['fill'] as $i => $f) {
                        if ((int)$f === $pid) {
                            $_SESSION['pkg'][$cid]['fill'][$i] = null;
                        }
                    }
                }
                if (!empty($_SESSION['pkg'][$cid]['group']) && in_array($pid, array_map('intval', $_SESSION['pkg'][$cid]['group']), true)) {
                    $_SESSION['pkg'][$cid]['group'] = [];
                    unset($_SESSION['pkg'][$cid]['group_ok']);
                }
                $_SESSION['newfav'][$cid] = array_values(array_diff($_SESSION['newfav'][$cid] ?? [], [$pid]));
            } else {
                q('INSERT OR IGNORE INTO favorites (child_id, photo_id) VALUES (?, ?)', [$cid, $pid]);
                $on = true;
                if ($isPortrait) { // für den Hinweis „Neues Lieblingsfoto – im Paket verwenden?“
                    $_SESSION['newfav'][$cid][] = $pid;
                }
            }
            if (isset($_SESSION['pkg'][$cid])) {
                cart_save($cid);
            }
            $ok = true;
        }
        if ($ajax) {
            header('Content-Type: application/json');
            echo json_encode(['ok' => $ok, 'on' => $on, 'count' => count(array_intersect(favorites_of($cid), portraits_of($c)))]);
            exit;
        }
        $back($_POST['back'] ?? 'gallery', 'ph' . $pid);
    }

    if ($p === 'pkg_select') { // Paket wählen oder wechseln (bis zur Bestellung, nie unter das Paket aus der Anmeldung)
        $pkg = null;
        foreach (allowed_packages($c) as $ap) {
            if ((int)$ap['id'] === (int)($_POST['package'] ?? 0)) {
                $pkg = $ap;
            }
        }
        if (!$pkg || !$open) {
            flash(t('Dieses Paket kann nicht gewählt werden.'), 'err');
            $back('package');
        }
        $before = pkg_state($c);
        if (!$before || (int)$before['pkg']['id'] !== (int)$pkg['id']) {
            // Paketwechsel: „Paket füllen“ beginnt leer, auch das Gruppenfoto wird neu gewählt.
            // Das Datei-Upgrade hängt am Paket (anderer Preis) und wird abgewählt. Lieblingsfotos und Extras bleiben.
            q('UPDATE children SET package_id = ?, package_chosen_at = CURRENT_TIMESTAMP, no_order = 0 WHERE id = ?', [$pkg['id'], $cid]);
            $c['package_id'] = $pkg['id'];
            $_SESSION['pkg'][$cid] = ['package' => (int)$pkg['id'], 'fill' => [], 'group' => []];
            unset($_SESSION['dig'][$cid]);
            if ($before) {
                flash(t('Du hast jetzt das {paket}.', ['paket' => t($pkg['name'])]));
            }
        }
        cart_save($cid);
        $back($_POST['back'] ?? 'fill');
    }

    if ($p === 'slot_set') { // Wizard: ein Produkt des Pakets mit einem Foto belegen
        $slot = (int)($_POST['slot'] ?? -1);
        $pid = (int)($_POST['photo'] ?? 0);
        $next = $slot;
        if ($open && ($st = pkg_state($c)) && isset($st['slots'][$slot]) && in_array($pid, $st['portraits'], true)) {
            $others = array_values(array_unique(array_filter($st['fill'], fn($v, $i) => $v !== null && $i !== $slot, ARRAY_FILTER_USE_BOTH)));
            if (!in_array($pid, $others, true) && count($others) >= $st['n'] && $st['n'] > 1) {
                flash(t('In dein Paket passen höchstens {n} verschiedene Fotos. Nimm ein Foto, das schon im Paket ist, oder tausche zuerst eines aus.', ['n' => $st['n']]), 'warn');
            } else {
                $_SESSION['pkg'][$cid]['fill'][$slot] = $pid;
                $st = pkg_state($c);
                $next = -1;
                for ($i = 1; $i <= count($st['slots']); $i++) { // nächster leerer Platz
                    $k = ($slot + $i) % count($st['slots']);
                    if ($st['fill'][$k] === null) {
                        $next = $k;
                        break;
                    }
                }
                cart_save($cid);
            }
        }
        redirect('index.php?p=fill&child=' . $cid . ($next >= 0 ? '&slot=' . $next : '&slot=done') . '#wizard');
    }

    if ($p === 'group_set') { // Gruppenfoto fürs Paket wählen
        $pid = (int)($_POST['photo'] ?? 0);
        if ($open && ($st = pkg_state($c)) && in_array($pid, $st['groups'], true)) {
            $_SESSION['pkg'][$cid]['group'] = [$pid];
            cart_save($cid);
        }
        $back($_POST['back'] ?? 'fill', 'wizard');
    }

    if ($p === 'dig_set') { // Datei-Upgrade an/aus
        if ($open && !empty($_POST['on'])) {
            $_SESSION['dig'][$cid] = true;
        } else {
            unset($_SESSION['dig'][$cid]);
        }
        cart_save($cid);
        $back($_POST['back'] ?? 'extras', 'dateien');
    }

    if ($p === 'add_set') { // Extras: Produkt zu einem Foto, Menge ändern oder entfernen
        $pid = (int)($_POST['photo'] ?? 0);
        $prod = (int)($_POST['product'] ?? 0);
        $b = basket($c);
        if ($open && in_array($pid, $b['allowed'], true) && isset(products_by_id()[$prod])
            && !(product_has_file(products_by_id()[$prod]) && in_array($pid, $b['noGroupFile'], true))
            && !(!(int)(products_by_id()[$prod]['group_ok'] ?? 1) && in_array($pid, $b['groupIds'], true))) {
            $cur = (int)($_SESSION['add'][$cid][$pid][$prod] ?? 0);
            $new = isset($_POST['qty']) ? (int)$_POST['qty'] : $cur + (int)($_POST['delta'] ?? 1);
            $new = max(0, min(product_has_file(products_by_id()[$prod]) ? 1 : 20, $new));
            if ($new) {
                $_SESSION['add'][$cid][$pid][$prod] = $new;
            } else {
                unset($_SESSION['add'][$cid][$pid][$prod]);
            }
            cart_save($cid);
        }
        if ($ajax) {
            header('Content-Type: application/json');
            echo json_encode(['ok' => true]);
            exit;
        }
        $back($_POST['back'] ?? 'extras', 'ph' . $pid);
    }

    if ($p === 'next') { // „Weiter“ im Bestell-Assistenten
        $from = $_POST['from'] ?? 'gallery';
        $st = pkg_state($c);
        $ordered = child_ordered_package($cid) !== null;
        if ($from === 'gallery') {
            $allowed = allowed_packages($c);
            if (!$ordered && $st && count($allowed) <= 1) {
                $back('fill'); // nur ein Paket möglich und schon gewählt: Paketwahl überspringen
            }
            $back($ordered || (!$allowed && !$st) ? 'extras' : 'package');
        }
        if ($from === 'package') {
            $back($st ? 'fill' : (package_required($c) ? 'package' : 'extras'));
        }
        if ($from === 'fill') {
            $back($st && $st['complete'] ? 'extras' : 'fill');
        }
        if ($st && !$st['complete']) {
            $back('fill');
        }
        $back('review');
    }

    if ($p === 'save_email') {
        $em = trim((string)($_POST['email'] ?? ''));
        if (filter_var($em, FILTER_VALIDATE_EMAIL)) {
            q('UPDATE children SET parent_email = ?, lang = ? WHERE id = ?', [$em, lang(), $cid]);
            q('INSERT OR IGNORE INTO reminders (child_id, kind) VALUES (?, ?)', [$cid, 'online']); // kennt die Galerie schon
            flash(t('Danke! Du bekommst eine Erinnerung vor dem Bestellschluss.'));
        } else {
            flash(t('Die E-Mail-Adresse scheint nicht zu stimmen.'), 'err');
        }
        $back('gallery');
    }

    if ($p === 'order') {
        $name = trim((string)($_POST['parent_name'] ?? ''));
        $email = trim((string)($_POST['email'] ?? ''));
        $phone = trim((string)($_POST['phone'] ?? ''));
        $note = trim((string)($_POST['note'] ?? ''));
        $backCart = 'index.php?p=review&child=' . $cid;
        $_SESSION['order_form'] = compact('name', 'email', 'phone', 'note');
        $plan = [];
        $needMail = false;
        foreach ($kids as $kid => $kc) {
            if (!empty($kc['revoked_at'])) {
                continue; // Einwilligung widerrufen: nichts bestellen
            }
            $b = basket($kc);
            if ($b['st'] && !$b['pkgOk'] && $b['lines'] > 0) {
                flash(t('Für {kind} fehlen noch Fotos im Paket.', ['kind' => child_name($kc)]), 'err');
                redirect('index.php?p=fill&child=' . $kid);
            }
            if ($b['lines'] > 0) {
                $plan[$kid] = $b;
                $needMail = $needMail || $b['hasFiles'];
            }
        }
        if (!$plan) {
            redirect($backCart);
        }
        // Betrag wie bestätigt? Sonst wurde der Warenkorb inzwischen (z. B. auf einem anderen Gerät) geändert
        if (isset($_POST['confirmed_total']) && (int)$_POST['confirmed_total'] !== (int)array_sum(array_column($plan, 'total'))) {
            flash(t('Der Warenkorb wurde inzwischen geändert (vielleicht auf einem anderen Gerät). Bitte prüfe die Übersicht noch einmal.'), 'warn');
            redirect($backCart);
        }
        if ($name === '' || !isset($_POST['agree'])) {
            flash(t('Bitte Namen angeben und die Bestellung bestätigen.'), 'err');
            redirect($backCart);
        }
        if (($email !== '' || $needMail) && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            flash($needMail && $email === '' ? t('Für deine Dateien brauchen wir deine E-Mail-Adresse.') : t('Die E-Mail-Adresse scheint nicht zu stimmen.'), 'err');
            redirect($backCart);
        }
        $prods = products_by_id();
        $created = [];
        $insItem = 'INSERT INTO order_items (order_id, photo_id, photo_orig_name, product_id, product_name, lab_code, unit_cents, qty, kind, package_id) VALUES (?,?,?,?,?,?,?,?,?,?)';
        $photoRow = fn(int $id) => row('SELECT * FROM photos WHERE id = ?', [$id]);
        db()->beginTransaction();
        foreach ($plan as $pc => $b) {
            $kgc = kg_of($kids[$pc]);
            if (!ordering_open($kgc)) {
                continue;
            }
            q('INSERT INTO orders (kg_id, child_id, parent_name, email, phone, note, lang) VALUES (?, ?, ?, ?, ?, ?, ?)', [$kgc['id'], $pc, $name, $email, $phone, $note, lang()]);
            $oid = (int)db()->lastInsertId();
            $total = 0;
            if ($b['pkgOk']) {
                $st = $b['st'];
                $pkg = $st['pkg'];
                q($insItem, [$oid, null, null, null, $pkg['name'], null, $pkg['price_cents'], 1, 'package', $pkg['id']]);
                $total += (int)$pkg['price_cents'];
                $agg = []; // je Foto und Produkt eine Zeile (dasselbe Foto kann mehrere Plätze belegen)
                foreach ($st['slots'] as $i => $prod) {
                    $k = $st['fill'][$i] . '|' . $prod['id'];
                    $agg[$k] = ($agg[$k] ?? 0) + 1;
                }
                if ($st['group_product']) {
                    foreach ($st['group'] as $gpid) {
                        $k = $gpid . '|' . $st['group_product']['id'];
                        $agg[$k] = ($agg[$k] ?? 0) + max(1, (int)$pkg['group_qty']);
                    }
                }
                foreach ($agg as $k => $qn) {
                    [$phId, $prId] = array_map('intval', explode('|', $k));
                    $ph = $photoRow($phId);
                    $pr = products_all()[$prId] ?? null;
                    if ($ph && $pr) {
                        q($insItem, [$oid, $ph['id'], $ph['orig_name'], $pr['id'], $pkg['name'] . ': ' . $pr['name'], $pr['lab_code'], 0, $qn, 'pkg_photo', $pkg['id']]);
                    }
                }
            }
            if ($b['dig']) {
                $dpkg = $b['dig']['pkg_row'];
                q($insItem, [$oid, null, null, null, 'Datei-Upgrade zu ' . $dpkg['name'], null, (int)$b['dig']['cents'], 1, 'addon', $dpkg['id']]);
                $total += (int)$b['dig']['cents'];
                foreach ($b['dig']['photos'] as $phId) {
                    if ($ph = $photoRow((int)$phId)) {
                        q($insItem, [$oid, $ph['id'], $ph['orig_name'], null, 'Datei (Upgrade)', 'digital', 0, 1, 'digital', $dpkg['id']]);
                    }
                }
            }
            foreach ($b['items'] as $i) {
                if ($i['skip']) {
                    continue; // Datei ist schon gekauft bzw. im Upgrade
                }
                $ph = $photoRow((int)$i['photo']);
                $pr = $prods[$i['product']] ?? null;
                if (!$ph || !$pr) {
                    continue;
                }
                $nm = $pr['name'];
                $code = $pr['lab_code'];
                if ($i['note'] === 'covered') { // Datei schon vorhanden: nur der Abzug
                    $po = print_only_product((int)$pr['id']);
                    $nm = $prods[$po]['name'] ?? $nm;
                    $code = $prods[$po]['lab_code'] ?? $code;
                }
                q($insItem, [$oid, $ph['id'], $ph['orig_name'], $pr['id'], $nm, $code, $i['unit'], $i['qty'], 'extra', null]);
                $total += $i['unit'] * $i['qty'];
            }
            $fee = reorder_fee_cents($kgc);
            if ($fee > 0) {
                q($insItem, [$oid, null, null, null, 'Nachbestell-Aufschlag', null, $fee, 1, 'fee', null]);
                $total += $fee;
            }
            q('UPDATE orders SET order_no = ?, total_cents = ? WHERE id = ?', [date('y') . '-' . str_pad((string)$oid, 4, '0', STR_PAD_LEFT), $total, $oid]);
            order_snapshot($oid);
            // Kontakt beim Kind merken (für Erinnerungen und Download-Links)
            q("UPDATE children SET parent_name = COALESCE(NULLIF(parent_name, ''), ?), parent_email = COALESCE(NULLIF(parent_email, ''), NULLIF(?, '')), lang = ?, cart_json = NULL WHERE id = ?", [$name, $email, lang(), $pc]);
            $created[] = $oid;
        }
        db()->commit();
        if (!$created) {
            flash(t('Die Bestellfrist ist leider abgelaufen.'), 'err');
            redirect($backCart);
        }
        foreach (array_keys($plan) as $pc) {
            unset($_SESSION['pkg'][$pc], $_SESSION['add'][$pc], $_SESSION['dig'][$pc]);
            $_SESSION['cart_hash'][$pc] = md5('');
        }
        unset($_SESSION['order_form']);
        $_SESSION['last_orders'] = $created;
        order_mails($created); // Bestätigung an die Eltern (ihre Sprache) und Kopie an dich (deutsch)
        redirect('index.php?p=done');
    }
    redirect('index.php');
}

if ($p === 'logout') {
    foreach (['children', 'pkg', 'add', 'dig', 'loaded', 'cart_hash'] as $k) {
        $_SESSION[$k] = [];
    }
    if (!empty($_SESSION['admin_preview'])) {
        unset($_SESSION['admin_preview']);
        redirect('admin.php');
    }
    redirect('index.php');
}

// ---- Seiten ---------------------------------------------------------------------------
$kids = my_children();

function page_head(string $title, bool $cart = true): void
{
    global $kids;
    $studio = setting('studio_name', 'Fotostudio');
    ?><!doctype html>
<html lang="<?= h(lang() === 'prs' ? 'fa-AF' : lang()) ?>" dir="<?= lang_dir() ?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<meta name="robots" content="noindex,nofollow">
<title><?= h($title) ?> · <?= h($studio) ?></title>
<link rel="stylesheet" href="assets/style.css?v=19">
<link rel="stylesheet" href="assets/eltern.css?v=12">
<meta name="theme-color" content="#f5f5f7">
<script>/* 2.11.3: Darstellung – automatisch nach Gerät oder von Hand (Hell/Dunkel), vor dem ersten Zeichnen */
(() => {
  let m = 'auto';
  try { m = localStorage.getItem('ps_theme') || 'auto'; } catch (e) {}
  const q = window.matchMedia ? matchMedia('(prefers-color-scheme: dark)') : null;
  const apply = () => {
    const dark = m === 'dark' || (m === 'auto' && q && q.matches);
    const r = document.documentElement;
    r.classList.toggle('dark', dark);
    r.dataset.theme = m;
    const tc = document.querySelector('meta[name="theme-color"]');
    if (tc) tc.content = dark ? '#121214' : '#f5f5f7';
  };
  apply();
  if (q && q.addEventListener) q.addEventListener('change', apply);
  window.psTheme = () => {
    m = {auto: 'light', light: 'dark', dark: 'auto'}[m] || 'auto';
    try { localStorage.setItem('ps_theme', m); } catch (e) {}
    apply();
    const b = document.getElementById('themeBtn');
    if (b) { b.title = b.dataset[m]; b.setAttribute('aria-label', b.dataset[m]); }
  };
})();
</script>
</head><body class="eltern">
<header class="top"><div class="wrap">
  <a class="brand" href="index.php"><?= h($studio) ?></a>
  <nav></nav>
  <?= lang_switcher() ?>
  <?= theme_button() ?>
  <?php if ($kids && $cart): $n = cart_count(); ?>
    <a href="index.php?p=review" class="cartbtn" aria-label="<?= h(t('Warenkorb')) ?>" title="<?= h(t('Warenkorb')) ?>">
      <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 7h12l-1 13H7L6 7z"/><path d="M9 7V6a3 3 0 0 1 6 0v1"/></svg>
      <span id="cartCount" class="cartn<?= $n ? '' : ' zero' ?>"><?= $n ?></span>
    </a>
  <?php endif; ?>
</div></header>
<main><div class="wrap">
<?php if (admin_preview()): ?><div class="flash flash-warn">Admin-Ansicht: Du siehst die Galerie wie die Eltern<?= $kids ? ' (' . h(implode(', ', array_map('child_name', $kids))) . ')' : '' ?>. Bestellungen hier sind echte Bestellungen. <a href="index.php?p=logout">Ansicht beenden</a> · <a href="admin.php">zum Admin</a></div><?php endif; ?>
<?= render_flash() ?>
<?php
}

/** 2.11.3: Knopf für die Darstellung – Automatisch → Hell → Dunkel (wird im Browser gemerkt). */
function theme_button(): string
{
    $lab = ['auto' => t('Darstellung: automatisch'), 'light' => t('Darstellung: hell'), 'dark' => t('Darstellung: dunkel')];
    $svg = fn(string $cls, string $inner) => '<svg class="' . $cls . '" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $inner . '</svg>';
    return '<button type="button" id="themeBtn" class="themebtn" onclick="psTheme()" title="' . h($lab['auto']) . '" aria-label="' . h($lab['auto']) . '"' .
        ' data-auto="' . h($lab['auto']) . '" data-light="' . h($lab['light']) . '" data-dark="' . h($lab['dark']) . '">' .
        $svg('ti-auto', '<circle cx="12" cy="12" r="9"/><path d="M12 3a9 9 0 0 0 0 18z" fill="currentColor"/>') .
        $svg('ti-light', '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/>') .
        $svg('ti-dark', '<path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/>') .
        '</button><script>(()=>{const b=document.getElementById("themeBtn"),m=document.documentElement.dataset.theme||"auto";b.title=b.dataset[m];b.setAttribute("aria-label",b.dataset[m]);})()</script>';
}

/** 2.12.2: Querformate in Kacheln und kleinen Vorschauen ganz zeigen (nicht beschneiden) – markiert jedes Bild im Querformat. */
function landscape_script(): string
{
    return '<script>(()=>{const m=i=>{if(i.tagName==="IMG"&&i.naturalWidth>i.naturalHeight*1.05)i.classList.add("land")};' .
        'document.addEventListener("load",e=>m(e.target),true);document.querySelectorAll("img").forEach(i=>{if(i.complete)m(i)});})()</script>';
}

function page_foot(): void
{
    global $kids;
    $c = setting('contact');
    echo landscape_script() . '</div></main><footer class="foot"><div class="wrap">' . h(setting('studio_name')) . ($c ? ' · ' . h($c) : '') .
        '<br>' . h(t(setting('privacy_text'))) . '<br><a href="index.php?p=datenschutz">' . h(t('Datenschutz')) . '</a> · <a href="index.php?p=impressum">' . h(t('Impressum')) . '</a>' .
        ($kids ? ' · <a href="index.php?p=revoke">' . h(t('Einwilligung widerrufen')) . '</a> · ' . logout_link() : '') . '</div></footer>' . shield_script() . '</body></html>';
}

/** „Abmelden“ mit kurzer Erklärung: am Computer beim Darüberfahren, am Handy über das ⓘ zum Antippen. */
function logout_link(): string
{
    $tip = t('Danach sind die Fotos auf diesem Gerät erst wieder mit dem Code von der Karte sichtbar. Dein Warenkorb und deine Lieblingsfotos bleiben gespeichert.');
    return '<a href="index.php?p=logout" title="' . h($tip) . '">' . h(t('Abmelden')) . '</a>' .
        '<details class="tip"><summary aria-label="' . h(t('Was bedeutet Abmelden?')) . '">ⓘ</summary><span role="note">' . h($tip) . '</span></details>';
}

/**
 * Erschwert das Speichern der Vorschauen: kein Rechtsklick/Ziehen auf Fotos, Tastenkürzel zum Speichern/Drucken gesperrt,
 * bei Bildschirmfoto-Taste oder wenn die Seite in den Hintergrund geht, werden die Fotos unscharf. Ein echter Schutz ist
 * im Browser nicht möglich – dafür sind die Vorschauen klein (2000 px) und mit Wasserzeichen.
 */
function shield_script(): string
{
    return <<<'JS'
<script>
(function(){
  const isImg = e => e.target && e.target.closest && (e.target.tagName === 'IMG' || e.target.closest('.gal, .lightbox, .slots, .pkgthumbs, .orow, .cthumb, .gchoice, .xtab, .sumtab'));
  document.addEventListener('contextmenu', e => { if (isImg(e)) e.preventDefault(); });
  document.addEventListener('dragstart', e => { if (e.target.tagName === 'IMG') e.preventDefault(); });
  let t = null;
  const shield = ms => { document.body.classList.add('shield'); clearTimeout(t); if (ms) t = setTimeout(() => document.body.classList.remove('shield'), ms); };
  const unshield = () => { clearTimeout(t); document.body.classList.remove('shield'); };
  document.addEventListener('keydown', e => {
    const k = (e.key || '').toLowerCase();
    if (k === 'printscreen' || (e.metaKey && e.shiftKey && ['3', '4', '5', 's'].includes(k))) { shield(2500); try { navigator.clipboard.writeText(''); } catch (x) {} }
    if ((e.ctrlKey || e.metaKey) && (k === 's' || k === 'p')) { e.preventDefault(); }
  });
  document.addEventListener('keyup', e => { if ((e.key || '').toLowerCase() === 'printscreen') { shield(2500); try { navigator.clipboard.writeText(''); } catch (x) {} } });
  document.addEventListener('visibilitychange', () => document.hidden ? shield(0) : unshield());
  window.addEventListener('blur', () => shield(0));
  window.addEventListener('focus', unshield);
  window.addEventListener('beforeprint', () => shield(0));
  window.addEventListener('afterprint', unshield);
})();
</script>
JS;
}

function child_tabs(array $kids, int $cid, string $page): void
{
    if (count($kids) < 2) {
        return;
    }
    echo '<div class="childtabs">';
    foreach ($kids as $k) {
        echo '<a href="index.php?p=' . h($page === 'review' ? 'review' : 'gallery') . '&child=' . $k['id'] . '" class="' . ($k['id'] == $cid ? 'on' : '') . '">' . h(child_name($k)) . '</a>';
    }
    echo '</div>';
}

function bar(string $text, string $button): void
{
    echo '<div class="cartbar"><div class="wrap"><span>' . $text . '</span>' . $button . '</div></div>';
}

/**
 * Weiter-Knopf am Seitenende (Paket füllen, Extras): Eltern scrollen so an allen Lieblingsfotos vorbei.
 * Die Leiste unten zeigt dann nur den Stand und einen Pfeil zum Knopf, solange das Seitenende nicht sichtbar ist.
 */
function next_at_end(string $form): string
{
    return '<div class="nextend" id="weiter">' . $form . '</div>' .
        '<script>(function(){const t=document.getElementById("weiter"),a=document.querySelector(".cartbar .tonext");if(!t||!a||!("IntersectionObserver" in window))return;' .
        'new IntersectionObserver(es=>{a.hidden=es[0].isIntersecting;}).observe(t);})();</script>';
}

function to_next_link(): string
{
    return '<a class="btn tonext" href="#weiter">↓ ' . h(t('Weiter')) . '</a>';
}

function next_form(int $cid, string $from, string $label, bool $enabled = true): string
{
    return '<form method="post" action="index.php?p=next" style="margin:0">' . csrf_field() . '<input type="hidden" name="child" value="' . $cid . '">' .
        '<input type="hidden" name="from" value="' . h($from) . '"><button class="btn"' . ($enabled ? '' : ' disabled') . '>' . h($label) . '</button></form>';
}


function lightbox_html(): string
{
    return '<div class="lightbox" id="lb" dir="ltr"><button class="x" aria-label="' . h(t('Schließen')) . '">×</button><button class="prev" aria-label="' . h(t('Zurück')) . '">‹</button><img alt="">' .
        '<button class="next" aria-label="' . h(t('Weiter')) . '">›</button><button class="lbheart" type="button" hidden></button></div>';
}

/**
 * Extras ohne Springen: Auswahl im Hintergrund speichern, dann nur Datei-Upgrade, Tabelle, Leiste und Warenkorb-Zahl austauschen.
 * Die Bildschirmlage bleibt. Klappt etwas nicht, wird das Formular normal abgeschickt (Seite lädt neu).
 */
function extras_script(): string
{
    return <<<'JS'
<script>
(function(){
  const sel = '#dateien form, table.xtab form';
  let busy = false, busyRow = '', queued = null;
  document.addEventListener('submit', async e => {
    const f = e.target;
    if (!f.matches(sel)) return;
    e.preventDefault();
    if (busy) { // während des Nachladens: Auswahl in einer anderen Zeile merken und danach hinzufügen (Doppelklick in derselben Zeile zählt nur einmal)
      const tr = f.closest('tr[id]'), s = f.querySelector('select');
      if (tr && s && s.value && tr.id !== busyRow) queued = {row: tr.id, value: s.value};
      return;
    }
    busy = true;
    busyRow = (f.closest('tr[id]') || {}).id || '';
    const keep = {}; // gewählte, noch nicht hinzugefügte Produkte der anderen Zeilen behalten
    document.querySelectorAll('table.xtab tr[id] form.xadd select').forEach(s => { const tr = s.closest('tr[id]'); if (s.value && tr.id !== busyRow) keep[tr.id] = s.value; });
    f.querySelectorAll('button').forEach(x => x.disabled = true);
    const fd = new FormData(f);
    if (e.submitter && e.submitter.name) fd.append(e.submitter.name, e.submitter.value);
    const y = window.scrollY;
    try {
      const r = await fetch(f.action, {method: 'POST', body: fd, headers: {'X-Requested-With': 'fetch'}, credentials: 'same-origin'});
      if (!r.ok) throw new Error();
      const html = await (await fetch(location.pathname + location.search, {credentials: 'same-origin'})).text();
      const doc = new DOMParser().parseFromString(html, 'text/html');
      for (const s of ['#dateien', 'table.xtab', '.cartbar span', '#cartCount']) {
        const a = document.querySelector(s), b = doc.querySelector(s);
        if (a && b) a.replaceWith(b); else if (a && !b && s === '#dateien') a.remove();
      }
      window.scrollTo(0, y);
      for (const [rid, v] of Object.entries(keep)) {
        const s = document.querySelector('#' + CSS.escape(rid) + ' form.xadd select');
        if (s && [...s.options].some(o => o.value === v)) s.value = v;
      }
      arm();
    } catch (err) {
      f.querySelectorAll('button').forEach(x => x.disabled = false);
      if (e.submitter && e.submitter.name) { // gedrückten Knopf mitschicken
        const h = document.createElement('input'); h.type = 'hidden'; h.name = e.submitter.name; h.value = e.submitter.value; f.appendChild(h);
      }
      f.submit();
      return;
    }
    busy = false; busyRow = '';
    if (queued) {
      const q = queued; queued = null;
      const f2 = document.querySelector('#' + CSS.escape(q.row) + ' form.xadd');
      const s2 = f2 && f2.querySelector('select');
      if (f2 && s2 && [...s2.options].some(o => o.value === q.value)) { s2.value = q.value; f2.requestSubmit(f2.querySelector('button')); }
    }
  });
  // „+ Hinzufügen“ erst, wenn ein Produkt gewählt ist
  function arm() {
    document.querySelectorAll('form.xadd').forEach(f => {
      const s = f.querySelector('select'), b = f.querySelector('button');
      if (!s || !b) return;
      b.disabled = !s.value;
      s.onchange = () => { b.disabled = !s.value; };
    });
  }
  arm();
})();
</script>
JS;
}

/** Lightbox und Herz-Knöpfe (ohne JavaScript funktionieren die Herzen als normale Formulare). */
function gallery_script(int $cid, bool $hearts): string
{
    ob_start(); ?>
<script>
(function(){
  const lb = document.getElementById('lb'); if (!lb) return;
  const img = lb.querySelector('img'), lbHeart = lb.querySelector('.lbheart');
  const items = [...document.querySelectorAll('.ph .img[data-src]')];
  const hearts = <?= $hearts ? 'true' : 'false' ?>;
  const L = <?= json_encode(['on' => '♥ ' . t('Lieblingsfoto'), 'off' => '♡ ' . t('Als Lieblingsfoto markieren'), 'none' => t('Noch kein Lieblingsfoto markiert'),
      'one' => t('1 Lieblingsfoto'), 'many' => t('{n} Lieblingsfotos')], JSON_UNESCAPED_UNICODE) ?>;
  let cur = 0;
  const favBtn = el => el.closest('.ph').querySelector('.heart');
  const showHeart = () => {
    const b = favBtn(items[cur]);
    lbHeart.hidden = !hearts || !b;
    if (b) { const on = b.getAttribute('aria-pressed') === 'true'; lbHeart.setAttribute('aria-pressed', on); lbHeart.textContent = on ? L.on : L.off; }
  };
  const root = document.documentElement;
  const close = () => { lb.classList.remove('on'); root.classList.remove('lbopen'); };
  const show = i => { cur = (i + items.length) % items.length; img.src = items[cur].dataset.src; lb.classList.add('on'); root.classList.add('lbopen'); showHeart(); };
  items.forEach((el, i) => el.addEventListener('click', e => { if (!e.target.closest('form')) show(i); }));
  lb.querySelector('.x').onclick = close;
  const rtl = document.documentElement.dir === 'rtl'; // in RTL liegt „weiter“ links und Wischen nach rechts blättert weiter
  if (rtl) { lb.querySelector('.prev').textContent = '›'; lb.querySelector('.next').textContent = '‹'; lb.classList.add('rtl'); }
  lb.querySelector('.prev').onclick = e => { e.stopPropagation(); show(cur - 1); };
  lb.querySelector('.next').onclick = e => { e.stopPropagation(); show(cur + 1); };
  lb.addEventListener('click', e => { if (e.target === lb) close(); });
  img.addEventListener('contextmenu', e => e.preventDefault());
  // Wischen zwischen den Fotos
  let sx = null, sy = 0;
  lb.addEventListener('touchstart', e => { if (e.touches.length === 1) { sx = e.touches[0].clientX; sy = e.touches[0].clientY; } }, {passive: true});
  lb.addEventListener('touchend', e => {
    if (sx === null) return;
    const dx = e.changedTouches[0].clientX - sx, dy = e.changedTouches[0].clientY - sy; sx = null;
    if (Math.abs(dx) > 40 && Math.abs(dx) > Math.abs(dy) * 1.2) show(cur + ((dx < 0) !== rtl ? 1 : -1));
  });
  document.addEventListener('keydown', e => {
    if (!lb.classList.contains('on')) return;
    if (e.key === 'Escape') close();
    if (e.key === 'ArrowLeft') show(cur + (rtl ? 1 : -1));
    if (e.key === 'ArrowRight') show(cur + (rtl ? -1 : 1));
  });
  const favText = c => c === 0 ? L.none : (c === 1 ? L.one : L.many.replace('{n}', c));
  const setHeart = (b, on) => { b.setAttribute('aria-pressed', on); b.textContent = on ? '♥' : '♡'; b.closest('.ph').classList.toggle('fav', on); };
  async function toggle(form) {
    const b = form.querySelector('.heart'), was = b.getAttribute('aria-pressed') === 'true';
    const n = document.getElementById('favCount');
    setHeart(b, !was); showHeart(); // sofort umschalten, bei Fehler zurück
    if (n) { const c = document.querySelectorAll('.heart[aria-pressed="true"]').length; n.textContent = favText(c); }
    try {
      const r = await fetch(form.action, {method: 'POST', body: new FormData(form), headers: {'X-Requested-With': 'fetch'}});
      const j = await r.json(); if (!j.ok) throw new Error();
      setHeart(b, j.on); if (n) n.textContent = favText(j.count); showHeart();
    } catch (err) { setHeart(b, was); showHeart(); throw err; }
  }
  document.querySelectorAll('form.favform').forEach(f => f.addEventListener('submit', e => { e.preventDefault(); toggle(f).catch(() => f.submit()); }));
  lbHeart.onclick = e => { e.stopPropagation(); const f = favBtn(items[cur]).closest('form'); toggle(f).catch(() => f.submit()); };
})();
</script>
<?php
    return (string)ob_get_clean();
}

// ---- Datenschutzerklärung und Impressum (Text im Admin unter Einstellungen) ----
if ($p === 'datenschutz' || $p === 'impressum') {
    $txt = setting($p === 'datenschutz' ? 'privacy_page' : 'imprint_page');
    if (trim($txt) === '') {
        $txt = $p === 'datenschutz' ? default_privacy_text() : default_imprint_text();
    }
    page_head($p === 'datenschutz' ? t('Datenschutz') : t('Impressum'), false);
    echo '<div class="card legal" style="max-width:820px;margin:20px auto">' . lang_legal_note() . '<div lang="de" dir="ltr">';
    foreach (preg_split('/\R{2,}/', trim($txt)) as $i => $block) {
        $lines = preg_split('/\R/', $block);
        if ($i === 0 && count($lines) === 1) {
            echo '<h1>' . h($lines[0]) . '</h1>';
            continue;
        }
        if (preg_match('/^\d+\.\s/', $lines[0]) && count($lines) > 1) {
            echo '<h2>' . h(array_shift($lines)) . '</h2>';
        }
        $isList = $lines && count(array_filter($lines, fn($l) => str_starts_with(ltrim($l), '- '))) === count($lines);
        echo $isList ? '<ul>' . implode('', array_map(fn($l) => '<li>' . h(substr(ltrim($l), 2)) . '</li>', $lines)) . '</ul>' : '<p>' . nl2br(h(implode("\n", $lines))) . '</p>';
    }
    echo '</div></div>';
    page_foot();
    exit;
}

// ---- Einwilligung widerrufen (2.10) ----
if ($p === 'revoke') {
    page_head(t('Einwilligung widerrufen'), false);
    echo '<div class="card" style="max-width:640px;margin:20px auto"><h1 style="margin-top:0">' . h(t('Einwilligung widerrufen')) . '</h1>' .
        '<p>' . h(t('Hier kannst du deine Einwilligung zum Fotografieren und zur Online-Galerie widerrufen. Wir löschen dann die Fotos und Daten deines Kindes. Bestellungen bleiben wegen der gesetzlichen Aufbewahrungspflicht ohne Verbindung zum Kind erhalten.')) . '</p>';
    $open = array_filter($kids, fn($k) => empty($k['revoked_at']));
    if (!$kids) {
        echo '<p class="muted">' . h(t('Bitte gib zuerst den Code von der Karte ein – oder melde dich einfach bei uns.')) . '</p><div class="actions"><a class="btn" href="index.php">' . h(t('Online-Galerie')) . ' →</a></div>';
    } elseif (!$open) {
        echo '<p><b>' . h(t('Du hast die Einwilligung widerrufen. Wir löschen die Fotos und Daten deines Kindes.')) . '</b></p><div class="actions"><a class="btn ghost" href="index.php?p=gallery">← ' . h(t('Zurück')) . '</a></div>';
    } else {
        echo '<form method="post" action="index.php?p=revoke">' . csrf_field();
        $first = true;
        foreach ($open as $k) {
            echo '<label style="font-weight:400"><input type="radio" name="child" value="' . (int)$k['id'] . '"' . ($first ? ' checked' : '') . ' required> ' . h(child_name($k)) . '</label>';
            $first = false;
        }
        echo '<label for="rvn">' . h(t('Anmerkung (optional)')) . '</label><textarea id="rvn" name="note" maxlength="1000" style="min-height:80px"></textarea>' .
            '<div class="actions"><a class="btn ghost" href="index.php?p=gallery">' . h(t('Abbrechen')) . '</a> <button class="btn danger" onclick="return confirm(this.dataset.q)" data-q="' . h(t('Einwilligung wirklich widerrufen?')) . '">' . h(t('Einwilligung widerrufen')) . '</button></div></form>';
    }
    echo '</div>';
    page_foot();
    exit;
}

// ---- Online-Fragebogen ----
if ($p === 'anmeldung') {
    require APP_DIR . '/anmeldung.php';
    exit;
}

// ---- Download der fertigen Dateien ----
if ($p === 'download') {
    $token = preg_replace('/[^a-f0-9]/', '', (string)($_GET['d'] ?? ''));
    $d = $token ? row("SELECT d.*, o.order_no, o.child_id, o.kg_id FROM deliveries d JOIN orders o ON o.id = d.order_id WHERE d.token = ? AND o.status IN ('bezahlt', 'in_produktion', 'ausgeliefert')", [$token]) : null;
    if ($d && !isset($_GET['lang']) && empty($_SESSION['lang']) && empty($_COOKIE['ps_lang'])) {
        $ol = val('SELECT lang FROM orders WHERE id = ?', [$d['order_id']]);
        if ($ol) {
            lang_set($ol);
        }
    }
    page_head(t('Deine Dateien'), false);
    $contact = function (): string {
        $l = array_filter([setting('studio_phone') !== '' ? '<a href="tel:' . h(preg_replace('/[^0-9+]/', '', setting('studio_phone'))) . '">' . h(setting('studio_phone')) . '</a>' : '',
            setting('studio_email') !== '' ? '<a href="mailto:' . h(setting('studio_email')) . '">' . h(setting('studio_email')) . '</a>' : '']);
        return '<p class="small"><b>' . h(setting('studio_name')) . '</b>' . ($l ? '<br>' . implode(' · ', $l) : '') . (setting('contact') ? '<br>' . h(setting('contact')) : '') . '</p>' .
            '<div class="actions"><a class="btn" href="index.php">' . h(t('Online-Galerie')) . ' →</a></div>';
    };
    if (!$d) {
        echo '<div class="card" style="max-width:640px;margin:30px auto"><h1>' . h(t('Deine Dateien')) . '</h1><p>' . h(t('Dieser Link ist nicht gültig.')) . '</p>' . $contact() . '</div>';
    } elseif ($d['expires_at'] && time() > strtotime($d['expires_at'] . ' 23:59:59')) {
        echo '<div class="card" style="max-width:640px;margin:30px auto"><h1>' . h(t('Deine Dateien')) . '</h1><p>' . h(t('Dieser Link ist abgelaufen. Bitte melde dich bei uns.')) . '</p>' . $contact() . '</div>';
    } else {
        $ids = order_digital_photos((int)$d['order_id']);
        $c = row('SELECT * FROM children WHERE id = ?', [$d['child_id']]);
        echo '<h1>' . h(t('Deine Dateien')) . '</h1><p class="muted">' . ($c ? h(child_name($c)) . ' · ' : '') . h(t('Bestellung {nr}', ['nr' => $d['order_no']])) .
            ($d['expires_at'] ? ' · ' . h(t('Link gültig bis {datum}', ['datum' => date_de($d['expires_at'])])) : '') . '</p>';
        echo '<div class="card"><p style="margin-top:0">' . h(t('Hochauflösende Dateien für den privaten Gebrauch.')) . '</p><div class="actions" style="margin-top:0">' .
            '<a class="btn" href="dl.php?t=' . h($token) . '&zip=1">' . h(t('Alle als ZIP herunterladen')) . '</a></div></div><div class="gal">';
        foreach ($ids as $i => $pid) {
            echo '<div class="ph"><div class="img"><img src="dl.php?t=' . h($token) . '&p=' . $pid . '&s=t" alt="' . h(t('Foto {n}', ['n' => $i + 1])) . '" loading="lazy"></div>' .
                '<div class="pick"><a class="btn ghost" href="dl.php?t=' . h($token) . '&p=' . $pid . '">' . h(t('Herunterladen')) . '</a></div></div>';
        }
        echo '</div>';
    }
    page_foot();
    exit;
}

// ---- Karte eintragen ----
if ($p === 'claim' && !empty($_SESSION['claim'])) {
    $cc = row('SELECT c.*, g.name AS gname, pk.name AS pkg_name, pk.n_photos FROM children c LEFT JOIN groups_ g ON g.id = c.group_id
        LEFT JOIN packages pk ON pk.id = c.package_id WHERE c.id = ?', [(int)$_SESSION['claim']]);
    if (!$cc || !card_unclaimed($cc)) {
        unset($_SESSION['claim']);
        redirect('index.php');
    }
    $kg = kg_of($cc);
    $f = ($_SESSION['claim_form'] ?? []) + ['first_name' => '', 'last_name' => '', 'parent_name' => '', 'parent_email' => '', 'parent_phone' => ''];
    foreach ($kids as $k) { // Geschwisterkind: Elternangaben übernehmen
        if ($f['parent_name'] === '' && !empty($k['parent_name'])) {
            $f = array_merge($f, ['parent_name' => (string)$k['parent_name'], 'parent_email' => (string)$k['parent_email'], 'parent_phone' => (string)$k['parent_phone'], 'last_name' => $f['last_name'] ?: (string)$k['last_name']]);
        }
    }
    page_head(t('Karte eintragen'), false);
    ?>
    <div style="max-width:680px;margin:0 auto">
      <h1><?= h(t('Karte eintragen')) ?></h1>
      <p class="muted"><?= h($kg['name']) ?><?= $cc['gname'] ? ' · ' . h($cc['gname']) : '' ?> · <?= h(t('Karte')) ?> <span class="mono" dir="ltr"><?= fmt_code($cc['code']) ?></span><?= $cc['pkg_name'] ? ' · ' . h(t($cc['pkg_name'])) : '' ?></p>
      <div class="card"><p style="margin:0"><?= h(t('Diese Karte ist noch keinem Kind zugeordnet. Trag dich einmal ein, dann gehört sie zu deinem Kind und du siehst die Fotos.')) ?>
        <?= $cc['n_photos'] !== null && (int)$cc['n_photos'] === 0 ? '<br><span class="small muted">' . h(t('Karte für das Gruppenbild: Dein Kind wurde nicht einzeln fotografiert.')) . '</span>' : '' ?></p></div>
      <form method="post" action="index.php?p=claim">
        <?= csrf_field() ?>
        <div class="card">
          <h2 style="margin-top:0"><?= h(t('Dein Kind')) ?></h2>
          <div class="row">
            <div><label for="fn"><?= h(t('Vorname')) ?></label><input type="text" id="fn" name="first_name" required value="<?= h($f['first_name']) ?>"></div>
            <div><label for="ln"><?= h(t('Nachname')) ?></label><input type="text" id="ln" name="last_name" required value="<?= h($f['last_name']) ?>"></div>
          </div>
        </div>
        <div class="card">
          <h2 style="margin-top:0"><?= h(t('Erziehungsberechtigte Person')) ?></h2>
          <?= parent_name_inputs((string)$f['parent_name']) ?>
          <div class="row" style="align-items:flex-start">
            <div><label for="pe"><?= h(t('E-Mail')) ?></label><input type="email" id="pe" name="parent_email" autocomplete="email" dir="ltr" value="<?= h($f['parent_email']) ?>">
              <p class="small muted" style="margin:.3em 0 0"><?= h(t('An die E-Mail gehen die Bestellbestätigung, eine Erinnerung vor dem Bestellschluss und bestellte Dateien.')) ?></p></div>
            <div><label for="pp"><?= h(t('Telefon (optional)')) ?></label><input type="tel" id="pp" name="parent_phone" autocomplete="tel" dir="ltr" value="<?= h($f['parent_phone']) ?>"></div>
          </div>
        </div>
        <div class="card">
          <h2 style="margin-top:0"><?= h(t('AGB')) ?></h2>
          <?= lang_legal_note() ?>
          <div class="terms" lang="de" dir="ltr"><?= nl2br(h(setting('terms_text'))) ?></div>
          <label style="font-weight:400"><input type="checkbox" name="agree_terms" required> <?= h(t('Ich habe die AGB gelesen und akzeptiere sie.')) ?></label>
          <label style="font-weight:400"><input type="checkbox" name="agree_own" required> <?= h(t('Ich bin erziehungsberechtigt und das ist die Karte meines Kindes.')) ?></label>
          <p class="small muted"><?= h(t('Die Fotos werden nicht für Werbung verwendet und nicht an Dritte weitergegeben, außer an das Fotolabor für die Abzüge.')) ?> <a href="index.php?p=datenschutz" target="_blank"><?= h(t('Datenschutzerklärung')) ?></a></p>
          <div class="actions"><button class="btn"><?= h(t('Eintragen und Fotos ansehen')) ?></button><a class="btn ghost" href="index.php"><?= h(t('Abbrechen')) ?></a></div>
        </div>
      </form>
    </div>
    <?php
    page_foot();
    exit;
}

// ---- Bestell-Assistent: ① Fotos ② Paket ③ Paket füllen ④ Extras ⑤ Übersicht ----
if (in_array($p, ['gallery', 'package', 'fill', 'extras', 'review'], true) && $kids) {
    $cid = (int)($_GET['child'] ?? array_key_first($kids));
    if (!isset($kids[$cid])) {
        $cid = array_key_first($kids);
    }
    $c = $kids[$cid];
    $kg = kg_of($c);
    price_set(kg_set_id($kg));
    if (!gallery_open($kg) && !admin_preview()) {
        page_head(t('Galerie'));
        echo '<div class="card"><p>' . h(t('Diese Galerie ist nicht online.')) . '</p></div>';
        page_foot();
        exit;
    }
    $open = ordering_open($kg) && empty($c['revoked_at']); // nach einem Widerruf wird nichts mehr bestellt
    if ($p !== 'gallery' && !$open) {
        redirect('index.php?p=gallery&child=' . $cid);
    }
    $st = $open ? pkg_state($c) : null;
    $b = $open ? basket($c) : null;
    $ordered = child_ordered_package($cid);
    $photos = child_photos($c);
    $portraits = array_values(array_filter($photos, fn($ph) => !$ph['group_id']));
    $groupPhotos = array_values(array_filter($photos, fn($ph) => (bool)$ph['group_id']));
    $favAll = favorites_of($cid);
    $favs = array_values(array_intersect($favAll, array_map('intval', array_column($portraits, 'id')))); // nur Einzelfotos zählen
    $favG = array_values(array_intersect($favAll, array_map('intval', array_column($groupPhotos, 'id'))));
    $allowedPk = $open ? allowed_packages($c) : [];
    $prods = products_by_id();
    if ($p === 'fill' && !$st) {
        redirect('index.php?p=' . ($ordered !== null ? 'extras' : 'package') . '&child=' . $cid);
    }
    if ($p === 'extras' && $st && !$st['complete']) {
        redirect('index.php?p=fill&child=' . $cid);
    }
    $favLabel = fn(int $n) => $n === 0 ? t('Noch kein Lieblingsfoto markiert') : ($n === 1 ? t('1 Lieblingsfoto') : t('{n} Lieblingsfotos', ['n' => $n]));
    $tile = function (array $ph, string $inner, string $below = '', string $cls = '') {
        return '<div class="ph' . $cls . '" id="ph' . $ph['id'] . '"><div class="img" data-src="img.php?id=' . $ph['id'] . '&s=m"><img src="img.php?id=' . $ph['id'] . '&s=t" alt="" loading="lazy" draggable="false">' . $inner . '</div>' . $below . '</div>';
    };
    $hidden = '<input type="hidden" name="child" value="' . $cid . '">';
    $names = photo_names(array_column($photos, 'id'));
    // Leiste „größeres / kleineres Paket“: an einer Stelle, oben
    $upgradeBar = function (string $back) use ($st, $allowedPk, $cid, $hidden, $favs, $portraits, $prods): string {
        if (!$st || count($allowedPk) < 2) {
            return '';
        }
        $cur = (int)$st['pkg']['price_cents'];
        $up = null;
        $down = null;
        foreach ($allowedPk as $pk) {
            $pc = (int)$pk['price_cents'];
            if ($pc > $cur && (int)$pk['n_photos'] > (int)$st['pkg']['n_photos'] && (!$up || $pc < (int)$up['price_cents'])) {
                $up = $pk;
            }
            if ($pc < $cur && (!$down || $pc > (int)$down['price_cents'])) {
                $down = $pk;
            }
        }
        if (!$up && !$down) {
            return '';
        }
        $btn = fn(array $pk, string $label, bool $ghost, string $cls = '') => '<form method="post" action="index.php?p=pkg_select" style="margin:0">' . csrf_field() . $hidden .
            '<input type="hidden" name="package" value="' . $pk['id'] . '"><input type="hidden" name="back" value="' . h($back) . '"><button class="' . ($cls === 'link' ? 'linkbtn' : 'btn small' . ($ghost ? ' outline' : '')) . '">' . h($label) . '</button></form>';
        $h = '<div class="card upbar" id="upgrade"><div class="upbar-text">';
        if ($up) {
            // übrige Lieblingsfotos = nicht im Paket, abzüglich der noch freien Wunschfoto-Plätze
            $favOut = count(array_diff(array_intersect($favs, array_map('intval', array_column($portraits, 'id'))), $st['photos']));
            $left = max(0, $favOut - max(0, (int)$st['pkg']['n_photos'] - count(array_unique($st['photos']))));
            $print = null; // günstigster einzelner Abzug (Farbe, ohne Datei), damit „mindestens“ stimmt
            foreach ($prods as $pr) {
                $pc = print_codes($pr);
                if ($pc && count($pc) === 1 && parse_ratio($pc[0]) && !product_has_file($pr) && !(int)($pr['preview_bw'] ?? 0) && (int)($pr['active'] ?? 1) && (int)$pr['price_cents'] > 0) {
                    $print = $print === null ? (int)$pr['price_cents'] : min($print, (int)$pr['price_cents']);
                }
            }
            $h .= '<b>' . h((int)$st['pkg']['n_photos'] === 0 ? ((int)$up['n_photos'] === 1 ? t('Mit {paket}: 1 Wunschfoto dazu', ['paket' => t($up['name'])]) : t('Mit {paket}: {n} Wunschfotos dazu', ['paket' => t($up['name']), 'n' => (int)$up['n_photos']]))
                : t('Mit {paket}: {n} statt {m} Wunschfotos', ['paket' => t($up['name']), 'n' => (int)$up['n_photos'], 'm' => (int)$st['pkg']['n_photos']])) . ', + ' . money((int)$up['price_cents'] - (int)$st['pkg']['price_cents']) . '.</b>' .
                ($left > 0 && $print ? ' <span class="muted">' . h($left === 1 ? t('Einzeln würde dein übriges Lieblingsfoto mindestens {betrag} kosten.', ['betrag' => money($print)]) : t('Einzeln würden deine übrigen {n} Lieblingsfotos mindestens {betrag} kosten.', ['n' => $left, 'betrag' => money($left * $print)])) . '</span>' : '');
        } else {
            $h .= h(t('Du hast das {paket} gewählt.', ['paket' => t($st['pkg']['name'])]));
        }
        $h .= '</div><div class="upbar-btns">' . ($up ? $btn($up, t('Auf {paket} wechseln', ['paket' => t($up['name'])]), true) : '') .
            ($down ? $btn($down, t('Doch nur {paket} ({preis})', ['paket' => t($down['name']), 'preis' => money((int)$down['price_cents'])]), true, 'link') : '') . '</div></div>';
        return $h;
    };
    // Schritte: immer 5, erreichbare Schritte sind Links
    $stepNo = ['gallery' => 1, 'package' => 2, 'fill' => 3, 'extras' => 4, 'review' => 5][$p];
    $reach = ['gallery' => true, 'package' => $ordered === null && (bool)$allowedPk, 'fill' => (bool)$st, 'extras' => ($st && $st['complete']) || $ordered !== null || !$st, 'review' => true];
    $steps = function () use ($stepNo, $reach, $cid, $ordered): string {
        // Fortschritt als schmale Leiste: ein Abschnitt je Schritt (erreichbare Schritte sind antippbar), darunter „Schritt 2 von 5 · Paket wählen“
        $labels = ['gallery' => t('Lieblingsfotos'), 'package' => t('Paket wählen'), 'fill' => t('Paket füllen'), 'extras' => t('Extras'), 'review' => t('Übersicht')];
        $h = '<nav class="stepbar" aria-label="' . h(t('Schritt {x} von {y}', ['x' => $stepNo, 'y' => count($labels)])) . '"><ol>';
        $n = 0;
        foreach ($labels as $k => $l) {
            $n++;
            $done = $n < $stepNo || ($ordered !== null && in_array($k, ['package', 'fill'], true));
            $link = $reach[$k] && $n !== $stepNo && !($ordered !== null && in_array($k, ['package', 'fill'], true));
            $cls = $n === $stepNo ? 'cur' : ($done ? 'done' : '');
            $inner = '<span class="sr">' . h($l) . '</span>';
            $h .= '<li class="' . $cls . '"' . ($n === $stepNo ? ' aria-current="step"' : '') . ' title="' . h($l) . '">' . ($link ? '<a href="index.php?p=' . $k . '&child=' . $cid . '">' . $inner . '</a>' : $inner) . '</li>';
        }
        return $h . '</ol><div class="plabel">' . h(t('Schritt {x} von {y}', ['x' => $stepNo, 'y' => count($labels)])) . ' · <b>' . h(array_values($labels)[$stepNo - 1]) . '</b></div></nav>';
    };

    page_head(t('Galerie') . ' ' . child_name($c));
    child_tabs($kids, $cid, $p);

    if ($p === 'gallery') { // ① Lieblingsfotos
        if (empty($_SESSION['admin_preview']) && empty($c['gallery_seen_at'])) {
            q('UPDATE children SET gallery_seen_at = CURRENT_TIMESTAMP WHERE id = ? AND gallery_seen_at IS NULL', [$cid]); // für den Bestellstand im Admin
        }
        if ($open && $photos) {
            echo $steps();
        }
        echo '<h1 class="galh1">' . h(child_name($c)) . '</h1><p class="muted galsub">' . h($kg['name']) . ($c['gname'] ? ' · ' . h($c['gname']) : '') .
            ($open && $kg['order_deadline'] ? " ·\u{00A0}<b>" . str_replace(': ', ":\u{00A0}", h(is_reorder($kg) ? t('Nachbestellung noch bis {datum}', ['datum' => date_de(order_end_date($kg))]) : t('Bestellschluss: {datum}', ['datum' => date_de($kg['order_deadline'])]))) . '</b>' : '') .
            '<br><span class="small">' . h(pay_text($kg)) . " ·\u{00A0}<a href=\"index.php?p=add\">+\u{00A0}" . h(t('Geschwisterkind hinzufügen')) . '</a></span></p>';
        if (!$open) {
            echo '<div class="flash flash-warn">' . h(t('Die Bestellfrist ist abgelaufen. Die Fotos können nur noch angesehen werden.')) . '</div>';
        }
        if ($open && is_reorder($kg)) { // 2.11: kurzes Nachbestell-Fenster nach dem Bestellschluss
            $fee = reorder_fee_cents($kg);
            echo '<div class="flash flash-warn">' . h(t('Der Bestellschluss ist vorbei. Nachbestellung noch bis {datum}.', ['datum' => date_de(order_end_date($kg))])) .
                ($fee > 0 ? ' ' . h(t('Für eine Nachbestellung kommt ein Aufschlag von {betrag} dazu.', ['betrag' => money($fee)])) : '') . '</div>';
        }
        if ($open && $ordered !== null) {
            echo '<div class="flash flash-ok">' . th('Für {kind} ist {paket} bestellt.', ['kind' => h($c['first_name'] ?: t('dieses Kind')), 'paket' => '<b>' . h(t($ordered)) . '</b>']) . ' ' .
                h($kg['order_deadline'] ? t('Bis {datum} kannst du einzelne Fotos nachbestellen.', ['datum' => date_de(order_end_date($kg))]) : t('Bis zum Bestellschluss kannst du einzelne Fotos nachbestellen.')) . '</div>';
        }
        if (!empty($kg['downloads_released_at']) && ($dls = child_downloads($cid))) {
            echo '<div class="card upsell"><div class="step">' . h(t('Deine Dateien')) . '</div><p style="margin:.3em 0">' . h(t('Die bestellten Dateien sind fertig.')) . '</p><div class="actions" style="margin-top:0">';
            foreach ($dls as $dl) {
                echo '<a class="btn" href="index.php?d=' . h($dl['token']) . '">' . h(count($dls) > 1 ? t('Bestellung {nr}', ['nr' => $dl['order_no']]) : t('Zu den Dateien')) . ' →</a>';
            }
            echo '</div></div>';
        }
        if ($open && empty($c['parent_email']) && $photos) {
            echo '<form method="post" action="index.php?p=save_email" class="card emailcard">' . csrf_field() . $hidden .
                '<label for="em" style="margin-top:0">' . h(t('Erinnerung vor dem Bestellschluss per E-Mail?')) . '</label><div class="row"><div><input type="email" id="em" name="email" placeholder="name@beispiel.at" autocomplete="email" dir="ltr" required></div>' .
                '<div class="shrink"><button class="btn ghost">' . h(t('Eintragen')) . '</button></div></div></form>';
        }
        if (!empty($c['revoked_at'])) { // 2.10: Einwilligung widerrufen – keine Fotos mehr zeigen, nichts bestellen
            echo '<div class="card"><p style="margin:0">' . h(t('Du hast die Einwilligung widerrufen. Wir löschen die Fotos und Daten deines Kindes.')) . ' ' . h(t('Fragen oder doch etwas anderes gewünscht? Melde dich einfach bei uns.')) . '</p></div>';
            page_foot();
            exit;
        }
        if (!$photos && (int)($c['group_absent'] ?? 0)) {
            echo '<div class="card"><p style="margin:0">' . h(t('Dein Kind war am Fototag nicht da, darum gibt es diesmal keine Fotos und es wird nichts verrechnet.')) . ' ' . h(t('Fragen oder doch etwas anderes gewünscht? Melde dich einfach bei uns.')) . '</p></div>';
            page_foot();
            exit;
        }
        if (!$photos) {
            echo '<div class="card"><p style="margin:0">' . h(t('Die Fotos sind noch nicht online.')) . ' ' .
                h(!empty($c['parent_email']) ? t('Wir schicken dir eine E-Mail, sobald es so weit ist.') : t('Bitte schau in ein paar Tagen wieder vorbei.')) . '</p></div>';
            page_foot();
            exit;
        }
        $hearts = $open && $portraits;
        if ($portraits) {
            if ($hearts) {
                echo '<h2 class="galh2">' . h(t('Tippe auf ♥ bei allen Fotos, die dir gefallen')) . '</h2><p class="muted small">' . h(count($portraits) === 1 ? t('1 Foto. Zum Vergrößern aufs Foto tippen.') : t('{n} Fotos. Zum Vergrößern aufs Foto tippen.', ['n' => count($portraits)])) . '</p>';
            }
            echo '<div class="gal">';
            foreach ($portraits as $ph) {
                $on = in_array((int)$ph['id'], $favs, true);
                $heart = $hearts ? '<form method="post" action="index.php?p=fav" class="favform">' . csrf_field() . $hidden . '<input type="hidden" name="photo" value="' . $ph['id'] . '">' .
                    '<button class="heart" aria-pressed="' . ($on ? 'true' : 'false') . '" aria-label="' . h(t('Lieblingsfoto')) . '">' . ($on ? '♥' : '♡') . '</button></form>' : '';
                echo $tile($ph, $heart, '', $on && $hearts ? ' fav' : '');
            }
            echo '</div>';
        } elseif ($open) {
            echo '<div class="card"><p style="margin:0">' . h($c['first_name'] ? t('Die Einzelfotos von {kind} sind noch nicht online.', ['kind' => $c['first_name']]) : t('Die Einzelfotos deines Kindes sind noch nicht online.')) . '</p></div>';
        }
        if ($groupPhotos) {
            $gHearts = $open && count($groupPhotos) > 1; // mehrere Gruppenfotos: Lieblingsfoto markieren
            echo '<h2>' . h(t('Gruppenfoto')) . '</h2>' . ($gHearts ? '<p class="muted small">' . h(t('Welches Gruppenfoto gefällt dir am besten? Tippe auf ♥.')) . '</p>' : '') . '<div class="gal groupgal">';
            foreach ($groupPhotos as $ph) {
                $on = in_array((int)$ph['id'], $favG, true);
                $heart = $gHearts ? '<form method="post" action="index.php?p=fav" class="favform">' . csrf_field() . $hidden . '<input type="hidden" name="photo" value="' . $ph['id'] . '">' .
                    '<button class="heart" aria-pressed="' . ($on ? 'true' : 'false') . '" aria-label="' . h(t('Lieblingsfoto')) . '">' . ($on ? '♥' : '♡') . '</button></form>' : '';
                echo $tile($ph, $heart, '', $on && $gHearts ? ' fav' : '');
            }
            echo '</div>';
        }
        echo '<div style="height:70px"></div>';
        if ($open) {
            bar($portraits ? '<b id="favCount">' . h($favLabel(count($favs))) . '</b>' : h(t('Gruppenfoto')), next_form($cid, 'gallery', ($ordered !== null ? t('Nachbestellen') : t('Weiter')) . ' →'));
        }
        echo lightbox_html() . gallery_script($cid, $hearts || ($open && count($groupPhotos) > 1));
        page_foot();
        exit;
    }

    if ($p === 'package') { // ② Paket wählen
        echo $steps();
        $floor = reg_floor($c);
        $rec = recommend_package($c, $allowedPk);
        $ordPkg = child_ordered_package($cid);
        if ($ordPkg !== null) { // schon bestellt: keine widersprüchlichen Hinweise, nur der Stand
            echo '<h1>' . h(t('Dein Paket:')) . ' ' . h(t($ordPkg)) . '</h1>';
            echo '<div class="card"><p style="margin:0">✓ ' . h(t('Für {kind} ist {paket} bestellt.', ['kind' => child_name($c), 'paket' => t($ordPkg)])) . '</p></div>';
            echo '<div style="height:70px"></div>';
            bar(h(t('Dein Paket:')) . ' <b>' . h(t($ordPkg)) . '</b>', next_form($cid, 'package', t('Weiter') . ' →'));
            page_foot();
            exit;
        }
        echo '<h1>' . h(t('Wähle dein Paket')) . '</h1>';
        if ($floor) {
            $bigger = array_filter($allowedPk, fn($x) => (int)$x['id'] !== (int)$floor['id']);
            echo '<p class="muted">' . h($bigger ? t('Bei der Anmeldung gewählt: {paket}. Ein größeres Paket ist jederzeit möglich, ein kleineres nicht.', ['paket' => t($floor['name'])])
                : t('Bei der Anmeldung gewählt: {paket}.', ['paket' => t($floor['name'])])) . '</p>';
        } else {
            echo '<p class="muted">' . h(t('Verbindlich wird deine Wahl erst mit der Bestellung.')) . '</p>';
        }
        if (!$allowedPk) {
            echo '<div class="card"><p style="margin:0">' . h(t('Für dieses Kind gibt es gerade kein Paket.')) . '</p></div>';
        } else {
            echo '<div class="pkgs">';
            foreach ($allowedPk as $pk) {
                $isCur = $st && (int)$st['pkg']['id'] === (int)$pk['id'];
                $isRec = $rec && (int)$rec['id'] === (int)$pk['id'];
                echo '<div class="pkg' . ($isCur ? ' on' : '') . '">' . (!empty($pk['featured']) ? '<div class="favbadge">★ ' . h(t('Beliebteste Wahl')) . '</div>' : '') . ($isRec ? '<div class="step">' . h(t('Empfehlung')) . '</div>' : '') .
                    '<div class="pkg-name">' . h(t($pk['name'])) . '</div><div class="pkg-price">' . money((int)$pk['price_cents']) . '</div>' .
                    ($pk['description'] ? '<p>' . nl2br(h(t($pk['description']))) . '</p>' : '') . '<p class="small muted">' . h(t('Enthält: {inhalt}', ['inhalt' => package_contents($pk)])) . '</p>' .
                    ($isRec && count($favs) ? '<p class="small"><b>' . h(count($favs) === 1 ? t('Du hast 1 Lieblingsfoto markiert.') : t('Du hast {n} Lieblingsfotos markiert.', ['n' => count($favs)])) . '</b></p>' : '') .
                    '<form method="post" action="index.php?p=pkg_select">' . csrf_field() . $hidden . '<input type="hidden" name="package" value="' . $pk['id'] . '"><input type="hidden" name="back" value="fill">' .
                    '<button class="btn' . ($isCur ? ' big' : ' outline') . '" style="width:100%;justify-content:center">' . h($isCur ? t('Mit {paket} weiter', ['paket' => t($pk['name'])]) . ' →' : t('Dieses Paket wählen')) . '</button></form></div>';
            }
            echo '</div>';
        }
        echo '<div style="height:70px"></div>';
        bar($st ? h(t('Dein Paket:')) . ' <b>' . h(t($st['pkg']['name'])) . '</b>' : h(t('Noch kein Paket gewählt')) . (package_required($c) ? '<br><span class="small">' . h(t('Bitte ein Paket auswählen.')) . '</span>' : ''),
            next_form($cid, 'package', ($st ? t('Weiter') : t('Ohne Paket weiter')) . ' →', (bool)$st || !package_required($c)));
        page_foot();
        exit;
    }

    if ($p === 'fill') { // ③ Paket füllen (Wizard)
        echo $steps() . $upgradeBar('fill');
        $nSlots = count($st['slots']);
        $single = $st['n'] === 1;
        $needGroupPick = $st['needG'] && count($st['groups']) > 1;
        // aktueller Schritt im Wizard: erster leerer Platz, dann (bei mehreren) das Gruppenfoto, dann fertig
        $firstEmpty = array_search(null, $st['fill'], true);
        $req = $_GET['slot'] ?? '';
        if ($req === 'group' && $needGroupPick) {
            $cur = 'group';
        } elseif ($req !== '' && ctype_digit((string)$req) && (int)$req < $nSlots) {
            $cur = (int)$req;
        } elseif ($firstEmpty !== false) {
            $cur = (int)$firstEmpty;
        } elseif ($req !== 'done' && $needGroupPick && empty($_SESSION['pkg'][$cid]['group_ok'])) {
            $cur = 'group';
        } else {
            $cur = 'done';
        }
        if ($cur === 'group') {
            $_SESSION['pkg'][$cid]['group_ok'] = true;
        }
        if ($single && is_int($cur)) {
            $cur = 0; // ein Wunschfoto für alle Produkte
        }
        echo '<h1>' . h(t('Fülle dein {paket}', ['paket' => t($st['pkg']['name'])])) . '</h1>';
        // Übersicht der Plätze (antippen = ändern)
        echo '<div class="slots" id="wizard">';
        $shown = $single ? [0] : array_keys($st['slots']);
        foreach ($shown as $i) {
            $prod = $st['slots'][$i];
            $pid = $st['fill'][$i];
            $label = $single ? items_text(pkg_items($st['pkg'])) : t($prod['name']);
            echo '<a class="slot' . ($cur === $i ? ' on' : '') . ($pid ? '' : ' empty') . '" href="index.php?p=fill&child=' . $cid . '&slot=' . $i . '#wizard">' .
                ($pid ? '<img src="img.php?id=' . $pid . '&s=t' . (!$single && (int)($prod['preview_bw'] ?? 0) ? '&bw=1' : '') . '" alt="" draggable="false">' : '<span class="ph0">' . ($i + 1) . '</span>') . '<span>' . h($label) . (!$single && (int)($prod['preview_bw'] ?? 0) ? bw_tag(true) : '') . '</span></a>';
        }
        if ($st['group_product']) {
            $g = $st['group'][0] ?? null;
            $gbw = (int)($st['group_product']['preview_bw'] ?? 0);
            $inner = ($g ? '<img src="img.php?id=' . $g . '&s=t' . ($gbw ? '&bw=1' : '') . '" alt="" draggable="false">' : '<span class="ph0">G</span>') . '<span>' . h(t('Gruppenfoto')) . ($gbw ? bw_tag(true) : '') . '</span>';
            echo $needGroupPick ? '<a class="slot group' . ($cur === 'group' ? ' on' : '') . '" href="index.php?p=fill&child=' . $cid . '&slot=group#wizard">' . $inner . '</a>' : '<div class="slot group">' . $inner . '</div>';
        }
        echo '</div>';
        $newFavCard = function () use ($cid, $favs, $st): string { // 2.10: neue Lieblingsfotos nachträglich – im Paket verwenden?
            $nf = array_values(array_intersect(array_map('intval', $_SESSION['newfav'][$cid] ?? []), $favs));
            $nf = array_values(array_diff($nf, $st ? $st['photos'] : []));
            if (!$nf || !$st || !$st['complete']) {
                return '';
            }
            $th = implode('', array_map(fn($id) => '<img src="img.php?id=' . $id . '&s=t" alt="" draggable="false">', array_slice($nf, 0, 8)));
            return '<div class="card newfav"><b>' . h(count($nf) === 1 ? t('Neues Lieblingsfoto – im Paket verwenden?') : t('Neue Lieblingsfotos – im Paket verwenden?')) . '</b>' .
                '<p class="small muted" style="margin:.3em 0 0">' . h(t('Tippe oben auf einen Platz und wähle das Foto aus. Dein Paket bleibt sonst, wie es ist.')) . '</p><div class="thumbs">' . $th . '</div></div>';
        };
        if ($cur === 'done') {
            echo $newFavCard();
            unset($_SESSION['newfav'][$cid]);
            echo '<div class="card done-card"><h2 style="margin-top:0">✓ ' . h(t('Dein Paket ist fertig.')) . '</h2>' . ($st['slots'] ? '<p class="muted" style="margin:0">' . h(t('Tippe oben auf einen Platz, um ein Foto zu tauschen.')) . '</p>' : '') . '</div>';
        } elseif ($cur === 'group') {
            echo '<div class="wizhead"><span class="step">' . h(t('Gruppenfoto')) . '</span><h2>' . h(t('Welches Gruppenfoto möchtest du?')) . '</h2></div><div class="gal groupgal">';
            foreach ($groupPhotos as $ph) {
                $on = in_array((int)$ph['id'], $st['group'], true);
                echo $tile($ph, $on ? '<span class="pickmark">✓ ' . h(t('Gewählt')) . '</span>' : '', '<form method="post" action="index.php?p=group_set" class="pick">' . csrf_field() . $hidden .
                    '<input type="hidden" name="photo" value="' . $ph['id'] . '"><input type="hidden" name="back" value="fill"><button class="btn' . ($on ? ' ghost' : '') . '">' . h($on ? '✓ ' . t('Gewählt') : t('Dieses nehmen')) . '</button></form>', $on ? ' picked' : '');
            }
            echo '</div>';
        } elseif ($st['portraits']) {
            $here = $st['fill'][$cur];
            $curBw = !$single && (int)($st['slots'][$cur]['preview_bw'] ?? 0) === 1;
            echo '<div class="wizhead"><span class="step">' . h($single ? t('Dein Wunschfoto') : t('Produkt {x} von {y}', ['x' => $cur + 1, 'y' => $nSlots])) . '</span><h2>' .
                h($single ? t('Welches Foto möchtest du? Es kommt auf: {inhalt}', ['inhalt' => items_text(pkg_items($st['pkg']))]) : t('Welches Foto für: {produkt}?', ['produkt' => t($st['slots'][$cur]['name'])])) . '</h2>' .
                ($single ? '' : '<p class="muted small" style="margin:0">' . h(t('Dasselbe Foto darf mehrmals vorkommen, insgesamt bis zu {n} verschiedene Fotos.', ['n' => $st['n']])) . '</p>') .
                ($curBw ? '<p class="small bwnote">' . bw_tag(true) . ' ' . h(t('SW-Vorschau – die Schwarz-Weiß-Ausarbeitung erfolgt im Studio.')) . '</p>' : '') . '</div>';
            $grid = function (array $list, string $cls = '') use ($tile, $st, $cur, $here, $hidden, $curBw) {
                echo '<div class="gal' . $cls . ($curBw ? ' bwprev' : '') . '">';
                foreach ($list as $ph) {
                    $id = (int)$ph['id'];
                    $inPkg = in_array($id, $st['photos'], true);
                    $isHere = $here === $id;
                    $form = '<form method="post" action="index.php?p=slot_set" class="pick">' . csrf_field() . $hidden . '<input type="hidden" name="slot" value="' . $cur . '"><input type="hidden" name="photo" value="' . $id . '">' .
                        ($isHere ? '<span class="chosen">✓ ' . h(t('Gewählt')) . '</span>' : '<button class="btn">' . h($inPkg ? t('Auch hier nehmen') : t('Dieses Foto nehmen')) . '</button>') . '</form>';
                    echo $tile($ph, $inPkg ? '<span class="pickmark">✓ ' . h(t('Im Paket')) . '</span>' : '', $form, $inPkg ? ' picked' : '');
                }
                echo '</div>';
            };
            $favPhotos = array_values(array_filter($portraits, fn($ph) => in_array((int)$ph['id'], $favs, true)));
            $rest = array_values(array_filter($portraits, fn($ph) => !in_array((int)$ph['id'], $favs, true)));
            if ($favPhotos) {
                echo '<h3>' . h(t('Deine Lieblingsfotos')) . '</h3>';
                $grid($favPhotos);
            }
            if ($rest) {
                echo '<h3>' . h($favPhotos ? t('Weitere Fotos') : t('Alle Fotos')) . '</h3>';
                $grid($rest, $favPhotos ? ' dim' : '');
            }
        }
        $filled = $single ? ($st['fill'][0] !== null ? 1 : 0) : count(array_filter($st['fill'], fn($v) => $v !== null));
        bar(($st['complete'] ? '✓ ' : '') . th('{x} von {y} belegt', ['x' => '<b>' . $filled . '</b>', 'y' => '<b>' . ($single ? 1 : $nSlots) . '</b>']), to_next_link());
        // Platz-Reihe: der aktuelle (nächste leere) Platz rückt nach vorne, gefüllte wandern links hinaus
        echo '<script>(function(){const w=document.getElementById("wizard"),s=w&&w.querySelector(".slot.on");if(!s)return;const r=getComputedStyle(w).direction==="rtl";' .
            'const a=s.getBoundingClientRect(),b=w.getBoundingClientRect(),gap=18;w.scrollLeft+=r?(a.right-b.right+gap):(a.left-b.left-gap);})();</script>';
        echo next_at_end(next_form($cid, 'fill', t('Weiter zu den Extras') . ' →', $st['complete']));
        echo '<div style="height:70px"></div>';
        echo lightbox_html() . gallery_script($cid, false);
        page_foot();
        exit;
    }

    if ($p === 'extras') { // ④ Extras: alle Lieblingsfotos, alle Produkte, Datei-Upgrade
        echo $steps() . $upgradeBar('extras');
        echo '<h1>' . h(t('Extras')) . '</h1><p class="muted">' . h(t('Weitere Abzüge, Dateien oder Geschenke für Oma und Opa – zu jedem deiner Lieblingsfotos beliebig viele Produkte.')) . '</p>';
        if ($b['dq']) {
            $dq = $b['dq'];
            $on = (bool)$b['dig'];
            $nd = $dq['pkg'];
            $sf = single_file_cents();
            echo '<div class="card upsell" id="dateien"><div class="row" style="align-items:center"><div style="flex:3;min-width:0"><div class="step">' . h(t('Datei-Upgrade')) . '</div><b>' .
                h(($nd === 1 ? t('1 Foto aus deinem Paket als Datei') : t('{n} Fotos aus deinem Paket als Datei', ['n' => $nd])) . ($dq['grp'] ? ' + ' . t('Gruppenfoto als Datei') : '')) . ' · ' . money((int)$dq['cents']) . '</b>' .
                '<p class="small muted" style="margin:.3em 0 0">' . h(t('Hochauflösend, für den privaten Gebrauch.')) . ($sf && $nd > 1 && $sf * $nd > (int)$dq['cents'] ? ' ' . h(t('Einzeln würden die Dateien {betrag} kosten.', ['betrag' => money($sf * $nd)])) : '') .
                (digital_extra_cents($dq['pkg_row']) !== null ? ' ' . h(t('Mit dem Upgrade kostet jede weitere Datei nur {preis}.', ['preis' => money(digital_extra_cents($dq['pkg_row']))])) : '') . '</p></div>' .
                '<form method="post" action="index.php?p=dig_set" class="shrink">' . csrf_field() . $hidden . '<input type="hidden" name="back" value="extras"><input type="hidden" name="on" value="' . ($on ? '' : '1') . '">' .
                '<button class="btn' . ($on ? ' ghost' : '') . '">' . h($on ? '✓ ' . t('Dabei – entfernen') : t('Dazunehmen')) . '</button></form></div></div>';
        }
        $pkgWhat = [];
        $pkgPhotos = $st ? $st['slots'] : [];
        if ($st) {
            foreach ($st['slots'] as $i => $prod) {
                $pkgWhat[$st['fill'][$i]][$prod['name']] = ($pkgWhat[$st['fill'][$i]][$prod['name']] ?? 0) + 1;
            }
            foreach ($st['group'] as $g) {
                if ($st['group_product']) {
                    $pkgWhat[$g][$st['group_product']['name']] = max(1, (int)$st['pkg']['group_qty']);
                }
            }
        } elseif ($o = ordered_pkg($c)) {
            foreach (array_merge($o['photos'], $o['group']) as $g) {
                $pkgWhat[$g]['bestellt'] = 0;
            }
        }
        $byPhoto = [];
        foreach ($b['items'] as $i) {
            $byPhoto[$i['photo']][] = $i;
        }
        $prodOpts = $prodOptsGroup = $prodOptsGroupNoFile = $prodOptsHasFile = '';
        foreach ($prods as $pr) {
            $o = '<option value="' . $pr['id'] . '">' . h(product_short($pr)) . ' · ' . money((int)$pr['price_cents']) . '</option>';
            $prodOpts .= $o;
            $prodOptsHasFile .= product_has_file($pr) && !print_codes($pr) ? '' : $o; // Datei schon dabei (Upgrade/gekauft): reine Datei nicht noch einmal anbieten
            if ((int)($pr['group_ok'] ?? 1)) { // fürs Gruppenfoto: ohne Sticker usw.
                $prodOptsGroup .= $o;
                $prodOptsGroupNoFile .= product_has_file($pr) ? '' : $o; // ohne „auch Gruppenfoto als Datei“ keine Dateien
            }
        }
        // Farbe/SW je Foto (Paket und Extras, nur Abzüge): großes Bild farbig, schwarz-weiß oder geteilt
        $tone = [];
        if ($st) {
            foreach ($st['slots'] as $i => $prod) {
                if ($st['fill'][$i] !== null && print_codes($prod)) {
                    $tone[$st['fill'][$i]][(int)($prod['preview_bw'] ?? 0) ? 'bw' : 'col'] = true;
                }
            }
            foreach ($st['group'] as $g) {
                if ($st['group_product']) {
                    $tone[$g][(int)($st['group_product']['preview_bw'] ?? 0) ? 'bw' : 'col'] = true;
                }
            }
        }
        foreach ($b['items'] as $i) {
            $pr = $prods[$i['product']] ?? null;
            if ($pr && !$i['skip'] && print_codes($pr)) {
                $tone[$i['photo']][(int)($pr['preview_bw'] ?? 0) ? 'bw' : 'col'] = true;
            }
        }
        $bigImg = function (int $pid) use ($tone): string {
            $t = $tone[$pid] ?? [];
            if (!empty($t['bw']) && !empty($t['col'])) {
                return '<span class="xsplit" title="' . h(t('Farbe') . ' / ' . t('SW')) . '"><img src="img.php?id=' . $pid . '&s=t" alt="" draggable="false"><img class="r" src="img.php?id=' . $pid . '&s=t&bw=1" alt="" draggable="false"></span>';
            }
            return '<img src="img.php?id=' . $pid . '&s=t' . (!empty($t['bw']) ? '&bw=1' : '') . '" alt="" draggable="false">';
        };
        $choose = '<option value="" selected disabled>' . h(t('Produkt wählen …')) . '</option>';
        echo '<div class="card"><table class="xtab">';
        $sum = 0;
        foreach ($b['allowed'] as $pid) {
            $nm = $names[$pid] ?? null;
            if (!$nm) {
                continue;
            }
            $tag = isset($pkgWhat[$pid]) ? (isset($pkgWhat[$pid]['bestellt']) ? t('bestellt') : t('im Paket') . ': ' . implode(', ', array_map(fn($k, $v) => $v . '× ' . t($k), array_keys($pkgWhat[$pid]), $pkgWhat[$pid])))
                : ($nm['group_id'] ? t('Gruppenfoto') : t('Lieblingsfoto'));
            echo '<tr id="ph' . $pid . '"><td class="xth">' . $bigImg($pid) . '</td><td class="xmain"><div class="xname"><span dir="ltr" class="xfile">' . h($nm['orig_name']) . '</span> <span class="' . (isset($pkgWhat[$pid]) ? 'xin' : 'muted') . '">' . h($tag) . '</span></div>';
            foreach ($byPhoto[$pid] ?? [] as $i) {
                $pr = $prods[$i['product']];
                $sum += $i['skip'] ? 0 : $i['unit'] * $i['qty'];
                $isFile = product_has_file($pr);
                $xbw = (int)($pr['preview_bw'] ?? 0) === 1;
                echo '<div class="xline"><span class="xprod">' . ($xbw ? '<img class="xbw" src="img.php?id=' . $pid . '&s=t&bw=1" alt="" draggable="false">' : '') . h(product_short($pr, false)) . (preg_match('/\bSW\b/u', product_short($pr, false)) ? '' : bw_tag($xbw)) .
                    ($i['note'] === 'covered' ? '<span class="xnote">' . h(t('Datei schon dabei')) . '</span>' : ($i['note'] === 'upgrade' ? '<span class="xnote">' . h(t('Upgrade-Preis')) . '</span>' : '')) . '</span>' .
                    '<form method="post" action="index.php?p=add_set" class="qty" dir="ltr">' . csrf_field() . $hidden . '<input type="hidden" name="photo" value="' . $pid . '"><input type="hidden" name="product" value="' . $pr['id'] . '">' .
                    '<button name="delta" value="-1" aria-label="' . h(t('Weniger')) . '">−</button><span>' . (int)$i['qty'] . '</span>' . ($isFile ? '' : '<button name="delta" value="1" aria-label="' . h(t('Mehr')) . '">+</button>') . '</form>' .
                    '<b class="nowrap xprice">' . money($i['skip'] ? 0 : $i['unit'] * $i['qty']) . '</b></div>';
            }
            echo '<form method="post" action="index.php?p=add_set" class="xadd">' . csrf_field() . $hidden . '<input type="hidden" name="photo" value="' . $pid . '">' .
                '<select name="product" required aria-label="' . h(t('Produkt')) . '">' . $choose . (in_array($pid, $b['groupIds'], true) ? (in_array($pid, $b['noGroupFile'], true) ? $prodOptsGroupNoFile : $prodOptsGroup) : (in_array($pid, $b['hasFile'], true) ? $prodOptsHasFile : $prodOpts)) . '</select><button class="btn small outline" name="delta" value="1">+ ' . h(t('Hinzufügen')) . '</button></form></td></tr>';
        }
        echo '</table></div>';
        echo '<p class="small muted xmore">' . h(t('Ein anderes Foto dazunehmen? In der Galerie mit ♥ markieren – es erscheint dann hier.')) . ' <a href="index.php?p=gallery&child=' . $cid . '">' . h(t('Zur Galerie')) . ' →</a></p>';
        bar(($sum || $b['dig'] ? h(t('Extras:')) . ' <b>' . money($sum + ($b['dig'] ? (int)$b['dig']['cents'] : 0)) . '</b>' : h(t('Keine Extras gewählt'))), to_next_link());
        echo next_at_end(next_form($cid, 'extras', t('Weiter zur Übersicht') . ' →'));
        echo '<div style="height:70px"></div>';
        echo lightbox_html() . gallery_script($cid, false) . extras_script();
        page_foot();
        exit;
    }

    // ⑤ Übersicht für alle Kinder dieser Sitzung, dann verbindlich bestellen
    echo $steps();
    echo '<h1>' . h(t('Übersicht')) . '</h1><p class="muted">' . h(t('Bitte prüfe deine Bestellung. Verbindlich wird sie erst mit dem Knopf unten.')) . '</p>';
    $total = 0;
    $any = false;
    $needMail = false;
    $incomplete = [];
    foreach ($kids as $kid => $kc) {
        if (!ordering_open(kg_of($kc)) || !empty($kc['revoked_at'])) {
            continue;
        }
        $kb = basket($kc);
        if ($kb['st'] && !$kb['pkgOk']) {
            $incomplete[$kid] = $kc;
            continue;
        }
        if (!$kb['lines']) {
            continue;
        }
        $any = true;
        $needMail = $needMail || $kb['hasFiles'];
        $total += $kb['total'];
        $s = ['pkg' => null, 'dig' => null, 'items' => [], 'total' => $kb['total'], 'fee' => (int)$kb['fee']];
        if ($kb['pkgOk']) {
            $kst = $kb['st'];
            $rows = [];
            foreach ($kst['slots'] as $i => $prod) {
                $bw = (bool)($prod['preview_bw'] ?? 0);
                $rk = $kst['fill'][$i] . '|' . (int)$prod['id']; // je Foto und Produkt eine eigene Zeile (z. B. Sticker getrennt vom 13×18)
                $rows[$rk]['photo'] = $kst['fill'][$i];
                $rows[$rk]['bw'] = $bw;
                $rows[$rk]['group'] = false;
                $rows[$rk]['what'][$prod['name']] = ($rows[$rk]['what'][$prod['name']] ?? 0) + 1;
            }
            foreach ($kst['group'] as $g) {
                $rows[$g . 'g'] = ['photo' => $g, 'group' => true, 'bw' => (bool)($kst['group_product']['preview_bw'] ?? 0), 'what' => $kst['group_product'] ? [$kst['group_product']['name'] => max(1, (int)$kst['pkg']['group_qty'])] : []];
            }
            $nm = photo_names(array_column($rows, 'photo'));
            foreach ($rows as &$r) {
                $r['file'] = $nm[$r['photo']]['orig_name'] ?? '';
                $r['what'] = array_map(fn($k, $v) => $v . '× ' . t($k), array_keys($r['what']), $r['what']);
            }
            unset($r);
            $s['pkg'] = ['name' => t($kst['pkg']['name']), 'price' => (int)$kst['pkg']['price_cents'], 'rows' => array_values($rows)];
            if ($kst['group_product'] && !$kst['group']) { // Paket mit Gruppenfoto, das Gruppenfoto ist noch nicht hochgeladen
                $s['pkg']['group_pending'] = max(1, (int)$kst['pkg']['group_qty']) . '× ' . t($kst['group_product']['name']);
            }
        }
        if ($kb['dig']) {
            $dnm = photo_names($kb['dig']['photos']);
            $s['dig'] = ['price' => (int)$kb['dig']['cents'], 'n' => (int)$kb['dig']['pkg'], 'g' => (int)$kb['dig']['grp'] > 0,
                'files' => array_values(array_map(fn($p) => pathinfo((string)($dnm[$p]['orig_name'] ?? ''), PATHINFO_FILENAME),
                    array_filter(array_slice($kb['dig']['photos'], 0, (int)$kb['dig']['pkg'] + (int)$kb['dig']['extra']), fn($p) => !empty($dnm[$p]['orig_name']) && empty($dnm[$p]['group_id']))))];
        }
        $s['digOffer'] = !empty($kb['dq']) && $kb['pkgOk']; // Nachbestellung ohne Paket: kein „Datei-Upgrade: nein“
        $nm = photo_names(array_column($kb['items'], 'photo'));
        foreach ($kb['items'] as $i) {
            if ($i['skip']) {
                continue;
            }
            $pr = $prods[$i['product']];
            $s['items'][] = ['photo' => $i['photo'], 'file' => $nm[$i['photo']]['orig_name'] ?? '', 'label' => $i['note'] === 'covered' ? t($prods[print_only_product((int)$pr['id'])]['name'] ?? $pr['name']) : t($pr['name']),
                'qty' => $i['qty'], 'unit' => $i['unit'], 'bw' => (bool)($pr['preview_bw'] ?? 0), 'note' => $i['note'] === 'upgrade' ? t('Upgrade-Preis') : ($i['note'] === 'covered' ? t('Datei schon dabei') : '')];
        }
        echo '<div class="card"><div class="step">' . h(child_name($kc)) . '</div>' . summary_html($s, fn($pid, $bw = false) => 'img.php?id=' . $pid . '&s=t' . ($bw ? '&bw=1' : ''),
            ['pkg' => 'index.php?p=' . ($kb['pkgOk'] ? 'fill' : 'package') . '&child=' . $kid, 'dig' => 'index.php?p=extras&child=' . $kid . '#dateien', 'items' => 'index.php?p=extras&child=' . $kid]) . '</div>';
    }
    foreach ($incomplete as $kid => $kc) {
        echo '<div class="flash flash-warn">' . h(t('Für {kind} sind die Fotos fürs Paket noch nicht gewählt.', ['kind' => child_name($kc)])) . ' <a href="index.php?p=fill&child=' . $kid . '">' . h(t('Zur Auswahl')) . ' →</a></div>';
    }
    if (!$any) {
        $recent = row("SELECT order_no FROM orders WHERE child_id = ? AND status <> 'storniert' AND created_at > datetime('now', '-1 day') ORDER BY id DESC LIMIT 1", [$cid]);
        echo '<div class="card">' . ($recent ? '<p><b>' . h(t('Bereits bestellt: {nr}', ['nr' => $recent['order_no']])) . '</b> ' . h(t('Die Bestellung wurde vielleicht auf einem anderen Gerät abgeschickt.')) . '</p>' : '') .
            '<p>' . h(t('Dein Warenkorb ist leer.')) . '</p><a class="btn ghost" href="index.php?p=gallery&child=' . $cid . '">← ' . h(t('Zur Galerie')) . '</a></div>';
        page_foot();
        exit;
    }
    if (count($kids) > 1) {
        echo '<p class="right" style="font-size:1.15rem"><b>' . h(t('Gesamt (inkl. MwSt.):')) . ' ' . money($total) . '</b></p>';
    }
    $pre = $_SESSION['order_form'] ?? null;
    if (!$pre) {
        $pre = ['name' => '', 'email' => '', 'phone' => '', 'note' => ''];
        foreach ($kids as $kc) {
            if (!empty($kc['parent_name']) || !empty($kc['parent_email'])) {
                $pre = ['name' => (string)$kc['parent_name'], 'email' => (string)$kc['parent_email'], 'phone' => (string)$kc['parent_phone'], 'note' => ''];
                break;
            }
        }
    }
    $kg0 = kg_of($kids[array_key_first($kids)]);
    ?>
    <div class="card" style="max-width:640px">
      <h2 style="margin-top:0"><?= h(t('Bestellung abschicken')) ?></h2>
      <form method="post" action="index.php?p=order" id="orderform">
        <?= csrf_field() ?><input type="hidden" name="child" value="<?= $cid ?>"><input type="hidden" name="confirmed_total" value="<?= (int)$total ?>">
        <?= parent_name_inputs((string)$pre['name'], 'on', t('Dein Name (Elternteil)')) ?>
        <div class="row">
          <div><label for="oe"><?= h($needMail ? t('E-Mail (Pflicht für deine Dateien)') : t('E-Mail (für Bestätigung und Dateien)')) ?></label><input type="email" id="oe" name="email" autocomplete="email" dir="ltr" value="<?= h($pre['email']) ?>"<?= $needMail ? ' required' : '' ?>></div>
          <div><label for="op"><?= h(t('Telefon (optional)')) ?></label><input type="tel" id="op" name="phone" autocomplete="tel" dir="ltr" value="<?= h($pre['phone']) ?>"></div>
        </div>
        <?php if ($needMail): ?><p class="small muted" style="margin:.3em 0 0"><?= h(t('Für deine Dateien brauchen wir deine E-Mail-Adresse.')) ?></p><?php endif; ?>
        <label for="ono"><?= h(t('Anmerkung (optional)')) ?></label><textarea id="ono" name="note" style="min-height:70px"><?= h($pre['note']) ?></textarea>
        <label class="agree"><input type="checkbox" name="agree" required><span><?= th('Ich bestelle verbindlich und bezahle {betrag}.', ['betrag' => '<b>' . money($total) . '</b>']) ?> <?= h(pay_text($kg0)) ?>.</span></label>
        <div class="actions mainact"><button class="btn big" id="orderbtn"><?= h(t('Verbindlich bestellen')) ?></button><a class="btn ghost" href="index.php?p=extras&child=<?= $cid ?>">← <?= h(t('Zurück')) ?></a></div>
      </form>
      <script>(function(){const f=document.getElementById('orderform'),b=document.getElementById('orderbtn');if(!f||!b)return;
        f.addEventListener('submit',e=>{if(b.dataset.sent){e.preventDefault();return;}b.dataset.sent='1';setTimeout(()=>{b.disabled=true;},0);b.classList.add('loading');b.textContent=<?= json_encode(t('Wird gesendet …'), JSON_UNESCAPED_UNICODE) ?>;});
        window.addEventListener('pageshow',()=>{delete b.dataset.sent;b.disabled=false;b.classList.remove('loading');b.textContent=<?= json_encode(t('Verbindlich bestellen'), JSON_UNESCAPED_UNICODE) ?>;});})();</script>
    </div>
    <?php
    page_foot();
    exit;
}

// alte Adressen (Lesezeichen, Mails) auf den neuen Ablauf umleiten
if (in_array($p, ['cart', 'over', 'files'], true) && $kids) {
    redirect('index.php?p=' . ($p === 'cart' ? 'review' : 'extras') . (isset($_GET['child']) ? '&child=' . (int)$_GET['child'] : ''));
}

// ---- Danke ----
if ($p === 'done' && $kids) {
    $ids = array_map('intval', $_SESSION['last_orders'] ?? []);
    page_head(t('Danke'));
    echo '<div class="card" style="max-width:760px;margin:20px auto"><h1>' . h(t('Danke für deine Bestellung!')) . '</h1>';
    $grand = 0;
    $kg0 = null;
    $mail = '';
    $files = false;
    foreach ($ids as $oid) {
        $o = row('SELECT * FROM orders WHERE id = ?', [$oid]);
        if (!$o || !isset($kids[(int)$o['child_id']])) {
            continue;
        }
        $kg0 = $kg0 ?? kg_of($kids[(int)$o['child_id']]);
        $grand += (int)$o['total_cents'];
        $mail = $mail ?: (string)$o['email'];
        $files = $files || (bool)val("SELECT 1 FROM order_items WHERE order_id = ? AND lab_code LIKE '%digital%' LIMIT 1", [$oid]);
        $s = summary_from_order($oid);
        echo '<h2>' . h(t('Bestellung {nr} für {kind}', ['nr' => $s['order_no'], 'kind' => $s['child']])) . '</h2>' . summary_html($s, fn($pid, $bw = false) => 'img.php?id=' . $pid . '&s=t' . ($bw ? '&bw=1' : ''));
    }
    if (count($ids) > 1) {
        echo '<p class="right" style="font-size:1.15rem"><b>' . h(t('Gesamt (inkl. MwSt.):')) . ' ' . money($grand) . '</b></p>';
    }
    echo '<p>' . ($kg0 ? h(pay_text($kg0)) . '.' : '') . '</p>';
    if ($kg0 && $kg0['order_deadline']) {
        echo '<p>' . th('Bis {datum} kannst du mit derselben Karte nachbestellen.', ['datum' => '<b>' . h(date_de(order_end_date($kg0))) . '</b>']) . ' ' . h(t('Deine Lieblingsfotos bleiben markiert.')) . '</p>';
    }
    if ($files) {
        echo '<p class="muted">' . h(t('Deine Dateien bekommst du per E-Mail an {adresse}, sobald sie bearbeitet und bezahlt sind.', ['adresse' => $mail])) . ' ' . h(t('Alternativ findest du sie später über den QR-Code deiner Karte.')) . '</p>';
    }
    if ($mail !== '') {
        echo '<p class="muted small">' . h(t('Eine Bestätigung ist an {adresse} unterwegs.', ['adresse' => $mail])) . '</p>';
    }
    echo '<a class="btn ghost" href="index.php?p=gallery">← ' . h(t('Zurück zur Galerie')) . '</a></div>';
    page_foot();
    exit;
}

// ---- Startseite / Code-Eingabe ----
if ($kids && $p !== 'add') {
    redirect('index.php?p=gallery');
}
page_head(t('Online-Galerie'));
$adding = $p === 'add' && $kids;
?>
<div class="hero">
  <h1><?= h($adding ? t('Weiteres Kind hinzufügen') : t('Online-Galerie')) ?></h1>
  <p class="muted"><?= h($adding ? t('Gib den Code von der Karte des Geschwisterkindes ein.') : t('Scanne den QR-Code auf der Fotokarte oder gib den Code von der Karte ein.')) ?></p>
</div>
<div class="card codebox">
  <form method="post" action="index.php?p=login">
    <?= csrf_field() ?>
    <label for="code"><?= h(t('Code von der Karte')) ?></label>
    <input type="text" id="code" name="code" placeholder="XXXX-XXXX" maxlength="12" autocomplete="off" autocorrect="off" spellcheck="false" enterkeyhint="go" autocapitalize="characters" dir="ltr" required autofocus>
    <div class="actions"><button class="btn" style="width:100%;justify-content:center"><?= h(t('Fotos ansehen')) ?></button></div>
  </form>
  <?php if ($kids): ?><p class="small" style="margin-bottom:0"><a href="index.php?p=gallery">← <?= h(t('Zurück zur Galerie')) ?></a></p><?php endif; ?>
</div>
<?php
page_foot();

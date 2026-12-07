<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';
header('X-Robots-Tag: noindex, nofollow');

$p = $_GET['p'] ?? '';
$post = $_SERVER['REQUEST_METHOD'] === 'POST';
$ajax = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch';
foreach (['children', 'pkg', 'over', 'extra', 'dig'] as $k) {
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
    if ($needG && !$selG) {
        $selG = [$groups[0]]; // gibt es nur ein Gruppenfoto (oder noch keine Wahl), ist das erste vorgewählt
    }
    $selG = array_slice($selG, 0, $needG);
    $_SESSION['pkg'][$cid] = ['package' => (int)$pkg['id'], 'fill' => $fill, 'group' => $selG];
    $filled = count(array_filter($fill, fn($v) => $v !== null));
    if (!$filled && $slots && !$distinct && array_intersect(favorites_of($cid), $portraits)) {
        // neue Sitzung (Auswahl liegt nur in der Sitzung): mit den Lieblingsfotos vorbelegen
        pkg_prefill($c, ['fill' => $fill, 'portraits' => $portraits, 'slots' => $slots, 'n' => $n]);
        if (array_filter($_SESSION['pkg'][$cid]['fill'] ?? [], fn($v) => $v !== null)) {
            return pkg_state($c);
        }
    }
    return [
        'pkg' => $pkg, 'slots' => $slots, 'fill' => $fill, 'photos' => $distinct, 'group' => $selG, 'n' => $n,
        'needG' => $needG, 'group_product' => $gp, 'portraits' => $portraits, 'groups' => $groups,
        'ok' => pkg_possible($pkg, $c),
        'complete' => pkg_possible($pkg, $c) && $filled === count($slots) && count($selG) === $needG,
    ];
}

/** Plätze mit den Lieblingsfotos vorbelegen (die Eltern können danach jeden Platz ändern). */
function pkg_prefill(array $c, array $st, array $prefer = []): void
{
    $cid = (int)$c['id'];
    if (!$prefer && array_filter($st['fill'], fn($v) => $v !== null)) {
        return;
    }
    $fav = array_values(array_intersect(array_values(array_unique(array_merge($prefer, favorites_of($cid)))), $st['portraits']));
    if (!$fav || !$st['slots']) {
        return;
    }
    $use = array_slice($fav, 0, max(1, $st['n']));
    $fill = [];
    foreach ($st['slots'] as $i => $_) {
        $fill[$i] = $use[$i % count($use)];
    }
    $_SESSION['pkg'][$cid]['fill'] = $fill;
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

function products_by_id(): array
{
    static $all = null;
    if ($all === null) {
        $all = [];
        foreach (rows('SELECT * FROM products WHERE active = 1 ORDER BY sort, id') as $pr) {
            $all[(int)$pr['id']] = $pr;
        }
    }
    return $all;
}

/** Lieblingsfotos, die nicht im Paket stecken (Überhang). */
function leftover(array $c, ?array $st): array
{
    $fav = array_values(array_intersect(favorites_of((int)$c['id']), portraits_of($c)));
    if ($st) {
        return array_values(array_diff($fav, $st['photos']));
    }
    $o = ordered_pkg($c); // Nachbestellung: Fotos aus dem bestellten Paket gibt es über „Noch ein Abzug“
    return $o ? array_values(array_diff($fav, $o['photos'])) : $fav;
}

/** Fotos, die einzeln dazugenommen werden (Überhang): [['photo','product','qty'], …] */
function over_items(array $c, ?array $st): array
{
    $cid = (int)$c['id'];
    $prods = products_by_id();
    $left = leftover($c, $st);
    $out = [];
    foreach ($_SESSION['over'][$cid] ?? [] as $pid => $prod) {
        if (in_array((int)$pid, $left, true) && isset($prods[(int)$prod])) {
            $out[] = ['photo' => (int)$pid, 'product' => (int)$prod, 'qty' => 1];
        }
    }
    return $out;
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

/** Fotos, zu denen „Noch ein Abzug“ angeboten wird: Paketfotos, Gruppenfoto, Überhang bzw. bei Nachbestellung das bestellte Paket. */
function chosen_ids(array $c, ?array $st, array $over): array
{
    if ($st) {
        $ids = array_merge($st['photos'], $st['group']);
    } elseif ($o = ordered_pkg($c)) {
        $ids = array_merge($o['photos'], $o['group']);
    } else {
        $ids = [];
    }
    return array_values(array_unique(array_merge($ids, array_column($over, 'photo'))));
}

function extra_items(array $c, array $chosen, array $hasFile): array
{
    $cid = (int)$c['id'];
    $prods = products_by_id();
    $out = [];
    foreach ($_SESSION['extra'][$cid] ?? [] as $pid => $e) {
        $pr = $prods[(int)$e['p']] ?? null;
        if (!in_array((int)$pid, $chosen, true) || !$pr || (int)$e['q'] <= 0) {
            continue;
        }
        $prod = (int)$e['p'];
        if (product_has_file($pr) && in_array((int)$pid, $hasFile, true)) { // Datei gibt es schon: nur den Abzug verrechnen
            $prod = print_only_product($prod);
            if ($prod === null) {
                continue;
            }
        }
        $out[] = ['photo' => (int)$pid, 'product' => $prod, 'qty' => min(20, (int)$e['q'])];
    }
    return $out;
}

/** Datei-Upgrade-Angebot für dieses Kind (gewähltes Paket oder bereits bestelltes), oder null. */
function dig_quote(array $c, ?array $st, array $over): ?array
{
    $owned = owned_files((int)$c['id']);
    $extra = array_column($over, 'photo');
    if ($st) {
        $q = digital_quote($st['pkg'], $st['photos'], $extra, $owned, $st['group']);
        $q['pkg_row'] = $st['pkg'];
    } elseif ($o = ordered_pkg($c)) {
        $q = digital_quote($o['pkg'], $o['photos'], $extra, $owned, $o['group']);
        $q['pkg_row'] = $o['pkg'];
    } else {
        return null;
    }
    return $q['photos'] && $q['cents'] > 0 ? $q : null;
}

/** Alles, was für dieses Kind gerade bestellt würde. */
function basket(array $c): array
{
    $cid = (int)$c['id'];
    $st = pkg_state($c);
    $had = child_ordered_package($cid);
    $pkgOk = $st && $st['complete'];
    // Einzelnes gibt es erst, wenn das Paket steht (oder schon bestellt ist bzw. kein Paket nötig ist)
    $ready = $st ? $pkgOk : ($had !== null || !package_required($c));
    $over = $ready ? over_items($c, $st) : [];
    $dq = $ready ? dig_quote($c, $st, $over) : null;
    $dig = $dq && !empty($_SESSION['dig'][$cid]) ? $dq : null;
    $hasFile = owned_files($cid);
    if ($dig) {
        $hasFile = array_merge($hasFile, $dig['photos']);
    }
    // Überhang mit Datei: ist die Datei im Upgrade, zählt nur noch der Abzug
    $overEff = [];
    foreach ($over as $i) {
        $pr = products_by_id()[$i['product']];
        if (product_has_file($pr) && in_array($i['photo'], $hasFile, true)) {
            $pp = print_only_product($i['product']);
            $overEff[] = $i + ['eff' => $pp, 'covered' => true];
        } else {
            $overEff[] = $i + ['eff' => $i['product'], 'covered' => false];
            if (product_has_file($pr)) {
                $hasFile[] = $i['photo'];
            }
        }
    }
    $chosen = $ready ? chosen_ids($c, $st, $over) : [];
    $extra = $ready ? extra_items($c, $chosen, $hasFile) : [];
    $prods = products_by_id();
    $total = ($pkgOk ? (int)$st['pkg']['price_cents'] : 0) + ($dig ? (int)$dig['cents'] : 0);
    foreach ($overEff as $i) {
        $total += $i['eff'] ? (int)$prods[$i['eff']]['price_cents'] : 0;
    }
    foreach ($extra as $i) {
        $total += (int)$prods[$i['product']]['price_cents'] * $i['qty'];
    }
    $lines = ($pkgOk ? 1 : 0) + ($dig ? 1 : 0) + count(array_filter($overEff, fn($i) => $i['eff'] || $i['covered'])) + array_sum(array_column($extra, 'qty'));
    return compact('st', 'had', 'pkgOk', 'ready', 'over', 'overEff', 'chosen', 'extra', 'dq', 'dig', 'hasFile', 'total', 'lines');
}

function cart_count(): int
{
    $n = 0;
    foreach (my_children() as $c) {
        $n += basket($c)['lines'];
    }
    return $n;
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
    $c = strlen($code) === 8 ? row('SELECT c.*, k.active, k.gallery_until, k.published_at, k.downloads_released_at FROM children c JOIN kindergartens k ON k.id = c.kg_id WHERE c.code = ?', [$code]) : null;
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
        WHERE o.child_id = ? AND o.status <> 'storniert' AND (d.expires_at IS NULL OR d.expires_at >= date('now')) ORDER BY o.id DESC", [$childId]);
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

/** Bezeichnung einer Bestellposition für Eltern (Paket- und Produktnamen aus der Vorlage werden übersetzt). */
function item_label(array $i): string
{
    $n = (string)$i['product_name'];
    if (strpos($n, 'Datei-Upgrade zu ') === 0) {
        return t('Datei-Upgrade zu {paket}', ['paket' => t(substr($n, strlen('Datei-Upgrade zu ')))]);
    }
    return t($n);
}

function thumbs(array $ids): string
{
    $h = '<div class="pkgthumbs">';
    foreach ($ids as $id) {
        $h .= '<img src="img.php?id=' . (int)$id . '&s=t" alt="">';
    }
    return $h . '</div>';
}

function steps_html(int $cur): string
{
    $h = '<ol class="steps">';
    foreach ([t('Lieblingsfotos'), t('Paket füllen'), t('Übrige Fotos'), t('Dateien'), t('Bestellen')] as $i => $t) {
        $n = $i + 1;
        $h .= '<li' . ($n === $cur ? ' aria-current="step"' : '') . ($n < $cur ? ' class="done"' : '') . '><span>' . $n . '</span>' . h($t) . '</li>';
    }
    return $h . '</ol>';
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

    if ($p === 'login') {
        code_redirect(try_code((string)($_POST['code'] ?? '')));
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
        q('UPDATE children SET first_name = ?, last_name = ?, parent_name = ?, parent_email = ?, parent_phone = ?, claimed_at = ?, terms_accepted_at = ?, lang = ? WHERE id = ?',
            [$f['first_name'], $f['last_name'], $f['parent_name'], $f['parent_email'], $f['parent_phone'], $now, $now, lang(), $claimId]);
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
    $open = ordering_open($kg);

    if ($p === 'fav') { // Lieblingsfoto an/aus
        $pid = (int)($_POST['photo'] ?? 0);
        $ok = false;
        $on = false;
        $ph = row('SELECT * FROM photos WHERE id = ? AND hidden = 0 AND child_id = ?', [$pid, $cid]);
        if ($ph) {
            if (val('SELECT 1 FROM favorites WHERE child_id = ? AND photo_id = ?', [$cid, $pid])) {
                q('DELETE FROM favorites WHERE child_id = ? AND photo_id = ?', [$cid, $pid]);
                unset($_SESSION['over'][$cid][$pid]);
            } else {
                q('INSERT OR IGNORE INTO favorites (child_id, photo_id) VALUES (?, ?)', [$cid, $pid]);
                $on = true;
            }
            $ok = true;
        }
        if ($ajax) {
            header('Content-Type: application/json');
            echo json_encode(['ok' => $ok, 'on' => $on, 'count' => count(favorites_of($cid))]);
            exit;
        }
        $back($_POST['back'] ?? 'gallery', 'ph' . $pid);
    }

    if ($p === 'pkg_select') {
        $pkg = row('SELECT * FROM packages WHERE id = ? AND active = 1', [(int)($_POST['package'] ?? 0)]);
        $sameGroup = $pkg && ((int)$pkg['group_id'] === (int)$c['group_id'] || ($pkg['group_id'] === null && !$c['group_id']));
        $dest = 'gallery';
        if ($pkg && $sameGroup && $open && child_ordered_package($cid) === null) {
            $cur = pending_package($c);
            if (!pkg_possible($pkg, $c)) {
                flash(t('Für dieses Paket sind keine Fotos online.'), 'warn');
            } elseif ($cur && (int)$pkg['price_cents'] <= (int)$cur['price_cents']) {
                flash(t('Du hast bereits {paket} gewählt. Ein Wechsel auf ein kleineres Paket ist nicht möglich.', ['paket' => t($cur['name'])]), 'err');
            } else {
                $before = $cur ? pkg_state($c) : null;
                q('UPDATE children SET package_id = ?, package_chosen_at = CURRENT_TIMESTAMP, no_order = 0 WHERE id = ?', [$pkg['id'], $cid]);
                $c['package_id'] = $pkg['id'];
                $_SESSION['pkg'][$cid] = ['package' => (int)$pkg['id'], 'fill' => [], 'group' => $before['group'] ?? []];
                if ($before) {
                    // Upgrade: die bisherigen Paketfotos und übrige Lieblingsfotos kommen ins neue Paket
                    $st = pkg_state($c);
                    pkg_prefill($c, $st, $before['photos']);
                    foreach (pkg_state($c)['photos'] as $pid) {
                        unset($_SESSION['over'][$cid][$pid]);
                    }
                    flash(t('Du hast jetzt das {paket}.', ['paket' => t($pkg['name'])]));
                    $dest = 'fill';
                }
            }
        }
        $back($dest);
    }

    if ($p === 'slot_set') { // ein Produkt des Pakets mit einem Foto belegen
        $slot = (int)($_POST['slot'] ?? -1);
        $pid = (int)($_POST['photo'] ?? 0);
        $next = $slot + 1;
        if ($open && ($st = pkg_state($c)) && isset($st['slots'][$slot]) && in_array($pid, $st['portraits'], true)) {
            $others = array_values(array_unique(array_filter($st['fill'], fn($v, $i) => $v !== null && $i !== $slot, ARRAY_FILTER_USE_BOTH)));
            if (!in_array($pid, $others, true) && count($others) >= $st['n'] && $st['n'] > 1) {
                flash(t('In dein Paket passen höchstens {n} verschiedene Fotos. Nimm ein Foto, das schon im Paket ist, oder tausche zuerst eines aus.', ['n' => $st['n']]), 'warn');
                $next = $slot;
            } else {
                $_SESSION['pkg'][$cid]['fill'][$slot] = $pid;
                unset($_SESSION['over'][$cid][$pid]);
                $st = pkg_state($c);
                for ($i = 1; $i <= count($st['slots']); $i++) { // nächster leerer Platz
                    $k = ($slot + $i) % count($st['slots']);
                    if ($st['fill'][$k] === null) {
                        $next = $k;
                        break;
                    }
                }
            }
        }
        redirect('index.php?p=fill&child=' . $cid . '&slot=' . $next . '#plaetze');
    }

    if ($p === 'group_set') { // Gruppenfoto fürs Paket wählen
        $pid = (int)($_POST['photo'] ?? 0);
        if ($open && ($st = pkg_state($c)) && in_array($pid, $st['groups'], true)) {
            $_SESSION['pkg'][$cid]['group'] = [$pid];
        }
        $back($_POST['back'] ?? 'fill', 'ph' . $pid);
    }

    if ($p === 'dig_set') { // Datei-Upgrade an/aus
        if ($open && !empty($_POST['on'])) {
            $_SESSION['dig'][$cid] = true;
        } else {
            unset($_SESSION['dig'][$cid]);
        }
        $back($_POST['back'] ?? 'files');
    }

    if ($p === 'next') { // „Weiter“ im Bestell-Assistenten
        $from = $_POST['from'] ?? 'gallery';
        $st = pkg_state($c);
        if ($from === 'gallery' && $st && !group_only($c, $st)) {
            pkg_prefill($c, $st);
            $back('fill');
        }
        $st = pkg_state($c);
        if ($st && !$st['complete']) {
            $back(group_only($c, $st) ? 'gallery' : 'fill');
        }
        $b = basket($c);
        if (in_array($from, ['gallery', 'fill'], true) && leftover($c, $st)) {
            $back('over');
        }
        if (in_array($from, ['gallery', 'fill', 'over'], true) && $b['dq']) {
            $back('files');
        }
        $back('cart');
    }

    if ($p === 'over_set') { // Überhang: Foto einzeln dazunehmen oder weglassen
        $pid = (int)($_POST['photo'] ?? 0);
        $prod = (int)($_POST['product'] ?? 0);
        if ($open && in_array($pid, leftover($c, pkg_state($c)), true)) {
            if ($prod && isset(products_by_id()[$prod])) {
                $_SESSION['over'][$cid][$pid] = $prod;
            } else {
                unset($_SESSION['over'][$cid][$pid]);
            }
        }
        $back($_POST['back'] ?? 'over', 'ph' . $pid);
    }

    if ($p === 'extra_set') { // „Noch ein Abzug“: Produkt und Menge
        $pid = (int)($_POST['photo'] ?? 0);
        $b = basket($c);
        if ($open && in_array($pid, $b['chosen'], true)) {
            $e = $_SESSION['extra'][$cid][$pid] ?? ['p' => (int)(overflow_products()[0]['id'] ?? 0), 'q' => 0];
            if (isset($_POST['product']) && isset(products_by_id()[(int)$_POST['product']])) {
                $e['p'] = (int)$_POST['product'];
            }
            $e['q'] = max(0, min(20, (int)$e['q'] + (int)($_POST['delta'] ?? 0)));
            $_SESSION['extra'][$cid][$pid] = $e;
        }
        $back('cart', 'x' . $pid);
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
        $backCart = 'index.php?p=cart&child=' . $cid;
        if ($name === '' || !isset($_POST['agree'])) {
            flash(t('Bitte Namen angeben und die Bestellung bestätigen.'), 'err');
            redirect($backCart);
        }
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            flash(t('Die E-Mail-Adresse scheint nicht zu stimmen.'), 'err');
            redirect($backCart);
        }
        $plan = [];
        foreach ($kids as $kid => $kc) {
            $b = basket($kc);
            if ($b['st'] && !$b['pkgOk'] && ($b['over'] || $b['extra'])) {
                flash(t('Für {kind} fehlen noch Fotos im Paket.', ['kind' => child_name($kc)]), 'err');
                redirect('index.php?p=fill&child=' . $kid);
            }
            if ($b['lines'] > 0) {
                $plan[$kid] = $b;
            }
        }
        if (!$plan) {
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
                // je Foto und Produkt eine Zeile (dasselbe Foto kann mehrere Plätze belegen)
                $agg = [];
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
            $merged = [];
            foreach (array_merge(array_map(fn($i) => ['photo' => $i['photo'], 'product' => $i['eff'], 'qty' => 1], array_filter($b['overEff'], fn($i) => $i['eff'])), $b['extra']) as $i) {
                $k = $i['photo'] . '|' . $i['product'];
                if (!isset($merged[$k])) {
                    $merged[$k] = $i;
                    $merged[$k]['qty'] = 0;
                }
                $merged[$k]['qty'] += $i['qty'];
            }
            foreach ($merged as $i) {
                $ph = $photoRow((int)$i['photo']);
                $pr = $prods[$i['product']] ?? null;
                if (!$ph || !$pr) {
                    continue;
                }
                q($insItem, [$oid, $ph['id'], $ph['orig_name'], $pr['id'], $pr['name'], $pr['lab_code'], $pr['price_cents'], $i['qty'], 'extra', null]);
                $total += (int)$pr['price_cents'] * $i['qty'];
            }
            q('UPDATE orders SET order_no = ?, total_cents = ? WHERE id = ?', [date('y') . '-' . str_pad((string)$oid, 4, '0', STR_PAD_LEFT), $total, $oid]);
            // Kontakt beim Kind merken (für Erinnerungen und Download-Links)
            q("UPDATE children SET parent_name = COALESCE(NULLIF(parent_name, ''), ?), parent_email = COALESCE(NULLIF(parent_email, ''), NULLIF(?, '')), lang = ? WHERE id = ?", [$name, $email, lang(), $pc]);
            $created[] = $oid;
        }
        db()->commit();
        if (!$created) {
            flash(t('Die Bestellfrist ist leider abgelaufen.'), 'err');
            redirect($backCart);
        }
        foreach (array_keys($plan) as $pc) {
            unset($_SESSION['pkg'][$pc], $_SESSION['over'][$pc], $_SESSION['extra'][$pc], $_SESSION['dig'][$pc]);
        }
        $_SESSION['last_orders'] = $created;

        // Bestätigung (Text in der Sprache der Eltern; an dich auf Deutsch)
        $grand = 0;
        $firstKg = null;
        $firstChild = null;
        $orderText = function () use ($created, $kids, &$grand, &$firstKg, &$firstChild): string {
            $text = '';
            $grand = 0;
            foreach ($created as $oid) {
                $o = row('SELECT * FROM orders WHERE id = ?', [$oid]);
                $kc = $kids[(int)$o['child_id']];
                $firstKg = $firstKg ?? kg_of($kc);
                $firstChild = $firstChild ?? $kc;
                $text .= t('Bestellung {nr} für {kind}', ['nr' => $o['order_no'], 'kind' => child_name($kc)]) . "\n";
                $its = rows('SELECT * FROM order_items WHERE order_id = ? ORDER BY id', [$oid]);
                $nDig = count(array_filter($its, fn($i) => $i['kind'] === 'digital'));
                foreach ($its as $i) {
                    if ($i['kind'] === 'pkg_photo' || $i['kind'] === 'digital') {
                        continue;
                    }
                    $text .= '  ' . $i['qty'] . '× ' . item_label($i) . ($i['kind'] === 'addon' && $nDig ? ' (' . ($nDig === 1 ? t('1 Foto') : t('{n} Fotos', ['n' => $nDig])) . ')' : '') .
                        ($i['photo_orig_name'] ? ' (' . $i['photo_orig_name'] . ')' : '') . '  ' . money($i['qty'] * $i['unit_cents']) . "\n";
                }
                $text .= '  ' . t('Summe') . ': ' . money((int)$o['total_cents']) . "\n\n";
                $grand += (int)$o['total_cents'];
            }
            return $text;
        };
        $text = $orderText();
        // Bestellübersicht als PDF: an die Eltern in ihrer Sprache, Kopie an das Studio
        $pdfName = order_receipt_filename($created);
        $pdf = $email !== '' ? order_receipt_pdf($created) : null;
        if ($email !== '') {
            send_template('order', $email, ['eltern' => $name, 'bestellung' => $text, 'summe' => money($grand), 'zahlung' => pay_text($firstKg),
                'frist' => $firstKg['order_deadline'] ? date_de($firstKg['order_deadline']) : t('Bestellschluss'),
                'link' => base_url() . '/?c=' . $firstChild['code'] . '&lang=' . lang()], 'order:' . $created[0], lang(),
                $pdf !== null ? [[$pdfName, $pdf, 'application/pdf']] : []);
        }
        if (setting('admin_email') !== '') {
            $prevLang = lang_set('de');
            $adminText = $orderText();
            lang_set($prevLang);
            $pdfDe = lang() === 'de' && $pdf !== null ? $pdf : order_receipt_pdf($created, 'de');
            send_mail(setting('admin_email'), "Neue Bestellung ($name)", $adminText . "\nGesamt: " . money($grand) . (lang() !== 'de' ? "\nSprache der Eltern: " . LANGS[lang()][1] : '') .
                ($pdf !== null || $email === '' ? '' : "\n\n(Die Eltern haben keine Bestellübersicht als PDF bekommen – PDF-Erzeugung fehlgeschlagen.)") .
                "\n\nAdmin: " . base_url() . '/admin.php?a=order&id=' . $created[0], 'admin', 'order:' . $created[0],
                $pdfDe !== null ? [[$pdfName, $pdfDe, 'application/pdf']] : []);
        }
        redirect('index.php?p=done');
    }
    redirect('index.php');
}

if ($p === 'logout') {
    foreach (['children', 'pkg', 'over', 'extra', 'dig'] as $k) {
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
<html lang="<?= h(lang() === 'prs' ? 'fa-AF' : lang()) ?>" dir="<?= lang_dir() ?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title><?= h($title) ?> · <?= h($studio) ?></title>
<link rel="stylesheet" href="assets/style.css?v=8">
</head><body>
<header class="top"><div class="wrap">
  <a class="brand" href="index.php"><?= h($studio) ?></a>
  <nav></nav>
  <?= lang_switcher() ?>
  <?php if ($kids && $cart): ?>
    <a href="index.php?p=cart" class="btn small"><?= h(t('Warenkorb')) ?> (<span id="cartCount"><?= cart_count() ?></span>)</a>
    <a href="index.php?p=logout" class="small"><?= h(t('Abmelden')) ?></a>
  <?php endif; ?>
</div></header>
<main><div class="wrap">
<?php if (admin_preview()): ?><div class="flash flash-warn">Admin-Ansicht: Du siehst die Galerie wie die Eltern<?= $kids ? ' (' . h(implode(', ', array_map('child_name', $kids))) . ')' : '' ?>. Bestellungen hier sind echte Bestellungen. <a href="index.php?p=logout">Ansicht beenden</a> · <a href="admin.php">zum Admin</a></div><?php endif; ?>
<?= render_flash() ?>
<?php
}

function page_foot(): void
{
    $c = setting('contact');
    echo '</div></main><footer class="foot"><div class="wrap">' . h(setting('studio_name')) . ($c ? ' · ' . h($c) : '') .
        '<br>' . h(t(setting('privacy_text'))) . '</div></footer>' . shield_script() . '</body></html>';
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
  const isImg = e => e.target && e.target.closest && e.target.closest('.gal, .lightbox, .slots, .pkgthumbs, .orow, .cthumb, .gchoice');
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
        echo '<a href="index.php?p=' . h($page === 'cart' ? 'cart' : 'gallery') . '&child=' . $k['id'] . '" class="' . ($k['id'] == $cid ? 'on' : '') . '">' . h(child_name($k)) . '</a>';
    }
    echo '</div>';
}

function bar(string $text, string $button): void
{
    echo '<div class="cartbar"><div class="wrap"><span>' . $text . '</span>' . $button . '</div></div>';
}

function next_form(int $cid, string $from, string $label, bool $enabled = true): string
{
    return '<form method="post" action="index.php?p=next" style="margin:0">' . csrf_field() . '<input type="hidden" name="child" value="' . $cid . '">' .
        '<input type="hidden" name="from" value="' . h($from) . '"><button class="btn"' . ($enabled ? '' : ' disabled') . '>' . h($label) . '</button></form>';
}

/** Bestätigungsschritt für die (verbindliche) Paketwahl. */
function confirm_card(array $c, ?array $st, string $page): string
{
    $id = (int)($_GET['paket'] ?? 0);
    if (!$id || child_ordered_package((int)$c['id']) !== null || !ordering_open(kg_of($c))) {
        return '';
    }
    $cand = row('SELECT * FROM packages WHERE id = ? AND active = 1', [$id]);
    if (!$cand || !((int)$cand['group_id'] === (int)$c['group_id'] || ($cand['group_id'] === null && !$c['group_id']))
        || !pkg_possible($cand, $c) || ($st && (int)$cand['price_cents'] <= (int)$st['pkg']['price_cents'])) {
        return '';
    }
    $diff = $st ? ' <span class="muted" style="font-weight:400">(+ ' . money((int)$cand['price_cents'] - (int)$st['pkg']['price_cents']) . ')</span>' : '';
    return '<div class="card pkgconfirm" id="pakete"><div class="step">' . h($st ? t('Paket wechseln') : t('Bitte bestätigen')) . '</div>' .
        '<h2 style="margin-top:0">' . h(t($cand['name'])) . ' · ' . money((int)$cand['price_cents']) . $diff . '</h2>' .
        '<p>' . h(t('Enthält: {inhalt}', ['inhalt' => package_contents($cand)])) . '</p>' .
        '<p><b>' . h(t('Diese Wahl ist verbindlich.')) . '</b> ' . h($st ? t('Danach kannst du nicht mehr auf ein kleineres Paket wechseln, auch nicht zurück auf {paket}.', ['paket' => t($st['pkg']['name'])])
            : t('Danach kannst du nicht mehr auf ein kleineres Paket wechseln.')) . '</p>' .
        '<form method="post" action="index.php?p=pkg_select" class="actions">' . csrf_field() . '<input type="hidden" name="child" value="' . $c['id'] . '">' .
        '<input type="hidden" name="package" value="' . $cand['id'] . '"><button class="btn">' . h(t('{paket} verbindlich wählen', ['paket' => t($cand['name'])])) . '</button>' .
        '<a class="btn ghost" href="index.php?p=' . h($page) . '&child=' . $c['id'] . '">' . h(t('Abbrechen')) . '</a></form></div>';
}

function lightbox_html(): string
{
    return '<div class="lightbox" id="lb" dir="ltr"><button class="x" aria-label="' . h(t('Schließen')) . '">×</button><button class="prev" aria-label="' . h(t('Zurück')) . '">‹</button><img alt="">' .
        '<button class="next" aria-label="' . h(t('Weiter')) . '">›</button><button class="lbheart" type="button" hidden></button></div>';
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
  const show = i => { cur = (i + items.length) % items.length; img.src = items[cur].dataset.src; lb.classList.add('on'); showHeart(); };
  items.forEach((el, i) => el.addEventListener('click', e => { if (!e.target.closest('form')) show(i); }));
  lb.querySelector('.x').onclick = () => lb.classList.remove('on');
  lb.querySelector('.prev').onclick = e => { e.stopPropagation(); show(cur - 1); };
  lb.querySelector('.next').onclick = e => { e.stopPropagation(); show(cur + 1); };
  lb.addEventListener('click', e => { if (e.target === lb) lb.classList.remove('on'); });
  img.addEventListener('contextmenu', e => e.preventDefault());
  document.addEventListener('keydown', e => {
    if (!lb.classList.contains('on')) return;
    if (e.key === 'Escape') lb.classList.remove('on');
    if (e.key === 'ArrowLeft') show(cur - 1);
    if (e.key === 'ArrowRight') show(cur + 1);
  });
  async function toggle(form) {
    const r = await fetch(form.action, {method: 'POST', body: new FormData(form), headers: {'X-Requested-With': 'fetch'}});
    const j = await r.json(); if (!j.ok) throw new Error();
    const b = form.querySelector('.heart'), ph = form.closest('.ph');
    b.setAttribute('aria-pressed', j.on); b.textContent = j.on ? '♥' : '♡'; ph.classList.toggle('fav', j.on);
    const n = document.getElementById('favCount'); if (n) n.textContent = j.count === 0 ? L.none : (j.count === 1 ? L.one : L.many.replace('{n}', j.count));
    showHeart();
  }
  document.querySelectorAll('form.favform').forEach(f => f.addEventListener('submit', e => { e.preventDefault(); toggle(f).catch(() => f.submit()); }));
  lbHeart.onclick = e => { e.stopPropagation(); const f = favBtn(items[cur]).closest('form'); toggle(f).catch(() => f.submit()); };
})();
</script>
<?php
    return (string)ob_get_clean();
}

// ---- Online-Fragebogen ----
if ($p === 'anmeldung') {
    require APP_DIR . '/anmeldung.php';
    exit;
}

// ---- Download der fertigen Dateien ----
if ($p === 'download') {
    $token = preg_replace('/[^a-f0-9]/', '', (string)($_GET['d'] ?? ''));
    $d = $token ? row('SELECT d.*, o.order_no, o.child_id, o.kg_id FROM deliveries d JOIN orders o ON o.id = d.order_id WHERE d.token = ?', [$token]) : null;
    if ($d && !isset($_GET['lang']) && empty($_SESSION['lang']) && empty($_COOKIE['ps_lang'])) {
        $ol = val('SELECT lang FROM orders WHERE id = ?', [$d['order_id']]);
        if ($ol) {
            lang_set($ol);
        }
    }
    page_head(t('Deine Dateien'), false);
    if (!$d) {
        echo '<div class="card" style="max-width:640px;margin:30px auto"><h1>Download</h1><p>' . h(t('Dieser Link ist nicht gültig.')) . '</p></div>';
    } elseif ($d['expires_at'] && time() > strtotime($d['expires_at'] . ' 23:59:59')) {
        echo '<div class="card" style="max-width:640px;margin:30px auto"><h1>Download</h1><p>' . h(t('Dieser Link ist abgelaufen. Bitte melde dich bei uns.')) . (setting('contact') ? ' ' . h(setting('contact')) : '') . '</p></div>';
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
          <label for="pn"><?= h(t('Dein Name')) ?></label><input type="text" id="pn" name="parent_name" required autocomplete="name" value="<?= h($f['parent_name']) ?>">
          <div class="row">
            <div><label for="pe"><?= h(t('E-Mail')) ?></label><input type="email" id="pe" name="parent_email" autocomplete="email" dir="ltr" value="<?= h($f['parent_email']) ?>"></div>
            <div><label for="pp"><?= h(t('Telefon (optional)')) ?></label><input type="tel" id="pp" name="parent_phone" autocomplete="tel" dir="ltr" value="<?= h($f['parent_phone']) ?>"></div>
          </div>
          <p class="small muted" style="margin-bottom:0"><?= h(t('An die E-Mail gehen die Bestellbestätigung, eine Erinnerung vor dem Bestellschluss und bestellte Dateien.')) ?></p>
        </div>
        <div class="card">
          <h2 style="margin-top:0"><?= h(t('AGB')) ?></h2>
          <?= lang_legal_note() ?>
          <div class="terms" lang="de" dir="ltr"><?= nl2br(h(setting('terms_text'))) ?></div>
          <label style="font-weight:400"><input type="checkbox" name="agree_terms" required> <?= h(t('Ich habe die AGB gelesen und akzeptiere sie.')) ?></label>
          <label style="font-weight:400"><input type="checkbox" name="agree_own" required> <?= h(t('Ich bin erziehungsberechtigt und das ist die Karte meines Kindes.')) ?></label>
          <div class="actions"><button class="btn"><?= h(t('Eintragen und Fotos ansehen')) ?></button><a class="btn ghost" href="index.php"><?= h(t('Abbrechen')) ?></a></div>
        </div>
      </form>
    </div>
    <?php
    page_foot();
    exit;
}

// ---- Galerie, Paket füllen, übrige Fotos, Dateien ----
if (in_array($p, ['gallery', 'fill', 'over', 'files'], true) && $kids) {
    $cid = (int)($_GET['child'] ?? array_key_first($kids));
    if (!isset($kids[$cid])) {
        $cid = array_key_first($kids);
    }
    $c = $kids[$cid];
    $kg = kg_of($c);
    if (!gallery_open($kg) && !admin_preview()) {
        page_head(t('Galerie'));
        echo '<div class="card"><p>' . h(t('Diese Galerie ist nicht online.')) . '</p></div>';
        page_foot();
        exit;
    }
    $open = ordering_open($kg);
    $st = $open ? pkg_state($c) : null;
    $b = $open ? basket($c) : null;
    $ordered = child_ordered_package($cid);
    $photos = child_photos($c);
    $portraits = array_values(array_filter($photos, fn($ph) => !$ph['group_id']));
    $groupPhotos = array_values(array_filter($photos, fn($ph) => (bool)$ph['group_id']));
    $favs = favorites_of($cid);
    $gOnly = group_only($c, $st);
    $packages = packages_for($c['group_id'] ? (int)$c['group_id'] : null);
    $chooser = $open && !$st && $ordered === null && $packages;
    if (($p === 'fill' && (!$st || $gOnly)) || ($p !== 'gallery' && !$open) || ($p === 'files' && !$b['dq'])) {
        $p = $p === 'files' && $open ? 'cart' : 'gallery';
        redirect('index.php?p=' . $p . '&child=' . $cid);
    }
    $confirm = $open ? confirm_card($c, $st, $p) : '';
    $upgrades = [];
    foreach (($st && $open) ? package_upgrades($st['pkg']) : [] as $up) {
        if (pkg_possible($up, $c)) {
            $upgrades[] = $up;
        }
    }
    $wizard = $st && !$gOnly;
    $favLabel = fn(int $n) => $n === 0 ? t('Noch kein Lieblingsfoto markiert') : ($n === 1 ? t('1 Lieblingsfoto') : t('{n} Lieblingsfotos', ['n' => $n]));
    $tile = function (array $ph, string $inner, string $below = '', string $cls = '') {
        return '<div class="ph' . $cls . '" id="ph' . $ph['id'] . '"><div class="img" data-src="img.php?id=' . $ph['id'] . '&s=m"><img src="img.php?id=' . $ph['id'] . '&s=t" alt="" loading="lazy" draggable="false">' . $inner . '</div>' . $below . '</div>';
    };
    $groupForm = function (array $ph, bool $on, string $back) use ($cid) {
        return '<form method="post" action="index.php?p=group_set" class="pick">' . csrf_field() . '<input type="hidden" name="child" value="' . $cid . '">' .
            '<input type="hidden" name="photo" value="' . $ph['id'] . '"><input type="hidden" name="back" value="' . h($back) . '">' .
            '<button class="btn' . ($on ? ' ghost' : '') . '">' . h($on ? '✓ ' . t('Gewählt') : t('Dieses nehmen')) . '</button></form>';
    };
    $mark = fn(bool $on) => $on ? '<span class="pickmark">✓ ' . h(t('Im Paket')) . '</span>' : '';

    page_head(t('Galerie') . ' ' . child_name($c));
    child_tabs($kids, $cid, $p);

    if ($p === 'gallery') {
        echo '<h1>' . h(child_name($c)) . '</h1><p class="muted">' . h($kg['name']) . ($c['gname'] ? ' · ' . h($c['gname']) : '') . '</p>';
        echo '<div class="card infoline"><span>' . ($open && $kg['order_deadline'] ? '<b>' . h(t('Bestellschluss: {datum}', ['datum' => date_de($kg['order_deadline'])])) . '</b> · ' : '') . h(pay_text($kg)) . '</span>' .
            '<a href="index.php?p=add" class="small">+ ' . h(t('Geschwisterkind hinzufügen')) . '</a></div>';
        if (!$open) {
            echo '<div class="flash flash-warn">' . h(t('Die Bestellfrist ist abgelaufen. Die Fotos können nur noch angesehen werden.')) . '</div>';
        }
        if ($open && $ordered !== null && !$st) {
            echo '<div class="flash flash-ok">' . th('Für {kind} ist {paket} bestellt.', ['kind' => h($c['first_name'] ?: t('dieses Kind')), 'paket' => '<b>' . h(t($ordered)) . '</b>']) . ' ' .
                h($kg['order_deadline'] ? t('Bis {datum} kannst du einzelne Fotos nachbestellen.', ['datum' => date_de($kg['order_deadline'])]) : t('Bis zum Bestellschluss kannst du einzelne Fotos nachbestellen.')) . '</div>';
        }
        if (!empty($kg['downloads_released_at']) && ($dls = child_downloads($cid))) {
            echo '<div class="card upsell"><div class="step">' . h(t('Deine Dateien')) . '</div><p style="margin:.3em 0">' . h(t('Die bestellten Dateien sind fertig.')) . '</p><div class="actions" style="margin-top:0">';
            foreach ($dls as $dl) {
                echo '<a class="btn" href="index.php?d=' . h($dl['token']) . '">' . h(count($dls) > 1 ? t('Bestellung {nr}', ['nr' => $dl['order_no']]) : t('Zu den Dateien')) . ' →</a>';
            }
            echo '</div></div>';
        }
        if ($open && empty($c['parent_email']) && $photos) {
            echo '<form method="post" action="index.php?p=save_email" class="card emailcard">' . csrf_field() . '<input type="hidden" name="child" value="' . $cid . '">' .
                '<label for="em" style="margin-top:0">' . h(t('Erinnerung vor dem Bestellschluss per E-Mail?')) . '</label><div class="row"><div><input type="email" id="em" name="email" placeholder="name@beispiel.at" autocomplete="email" dir="ltr" required></div>' .
                '<div class="shrink"><button class="btn ghost">' . h(t('Eintragen')) . '</button></div></div></form>';
        }
        echo $confirm;
        if ($chooser && !$confirm) {
            echo '<div class="card" id="pakete"><h2 style="margin-top:0">' . h(t('Wähle zuerst dein Paket')) . '</h2><p class="muted">' . h(t('Deine Wahl ist verbindlich: Ein späterer Wechsel auf ein kleineres Paket ist nicht möglich.')) . '</p><div class="pkgs">';
            foreach ($packages as $pk) {
                $ok = pkg_possible($pk, $c);
                echo '<div class="pkg"><div class="pkg-name">' . h(t($pk['name'])) . '</div><div class="pkg-price">' . money((int)$pk['price_cents']) . '</div>' .
                    ($pk['description'] ? '<p>' . nl2br(h(t($pk['description']))) . '</p>' : '') . '<p class="small muted">' . h(t('Enthält: {inhalt}', ['inhalt' => package_contents($pk)])) . '</p>' .
                    ($ok ? '<a class="btn" href="index.php?p=gallery&child=' . $cid . '&paket=' . $pk['id'] . '#pakete">' . h(t('Dieses Paket wählen')) . '</a>'
                         : '<button class="btn" disabled>' . h((int)$pk['n_photos'] > 0 ? t('Keine Einzelfotos vorhanden') : t('Gruppenfoto noch nicht online')) . '</button>') . '</div>';
            }
            echo '</div></div>';
        }
        if (!$photos || (!$gOnly && !$portraits && !$chooser)) {
            echo '<div class="card"><p style="margin:0">' . h($photos ? ($c['first_name'] ? t('Die Einzelfotos von {kind} sind noch nicht online.', ['kind' => $c['first_name']]) : t('Die Einzelfotos deines Kindes sind noch nicht online.')) : t('Die Fotos sind noch nicht online.')) . ' ' .
                h(!empty($c['parent_email']) ? t('Wir schicken dir eine E-Mail, sobald es so weit ist.') : t('Bitte schau in ein paar Tagen wieder vorbei.')) . '</p></div>';
            page_foot();
            exit;
        }
        if ($wizard) {
            echo steps_html(1);
        }
        if ($st) {
            echo '<p class="pkgline">' . h(t('Dein Paket:')) . ' <b>' . h(t($st['pkg']['name'])) . '</b> · ' . h(package_contents($st['pkg'])) . '</p>';
        }
        if ($gOnly) {
            // Nur Gruppenbild: Gruppenfoto auswählen (wenn es mehrere gibt)
            $choose = $st && count($groupPhotos) > 1;
            echo '<h2>' . h($choose ? t('Welches Gruppenfoto möchtest du?') : t('Gruppenfoto')) . '</h2><div class="gal">';
            foreach ($groupPhotos as $ph) {
                $on = $st && in_array((int)$ph['id'], $st['group'], true);
                echo $tile($ph, $mark($on), $choose ? $groupForm($ph, $on, 'gallery') : '', $on ? ' picked' : '');
            }
            echo '</div><div style="height:70px"></div>';
            if ($st && $st['complete']) {
                bar(h(t($st['pkg']['name'])) . ' · ' . money((int)$st['pkg']['price_cents']), next_form($cid, 'gallery', t('Weiter') . ' →'));
            } elseif ($ordered !== null && $open) {
                bar(h(t('Nachbestellen')), next_form($cid, 'gallery', t('Abzüge und Dateien') . ' →'));
            }
        } else {
            $hearts = $open && !$chooser;
            if ($hearts) {
                echo '<h2>' . h(t('Tippe auf ♥ bei allen Fotos, die dir gefallen')) . '</h2><p class="muted small">' . h(t('{n} Fotos. Zum Vergrößern aufs Foto tippen.', ['n' => count($portraits)])) . '</p>';
            }
            echo '<div class="gal">';
            foreach ($portraits as $ph) {
                $on = in_array((int)$ph['id'], $favs, true);
                $heart = $hearts ? '<form method="post" action="index.php?p=fav" class="favform">' . csrf_field() . '<input type="hidden" name="child" value="' . $cid . '"><input type="hidden" name="photo" value="' . $ph['id'] . '">' .
                    '<button class="heart" aria-pressed="' . ($on ? 'true' : 'false') . '" aria-label="' . h(t('Lieblingsfoto')) . '">' . ($on ? '♥' : '♡') . '</button></form>' : '';
                echo $tile($ph, $heart, '', $on && $hearts ? ' fav' : '');
            }
            echo '</div>';
            if ($groupPhotos) {
                echo '<h2>' . h(t('Gruppenfoto')) . '</h2><div class="gal">';
                foreach ($groupPhotos as $ph) {
                    echo $tile($ph, '');
                }
                echo '</div>';
            }
            echo '<div style="height:70px"></div>';
            if ($hearts && ($st || $ordered !== null || !package_required($c))) {
                bar('<b id="favCount">' . h($favLabel(count($favs))) . '</b>', next_form($cid, 'gallery', ($st ? t('Weiter') : t('Nachbestellen')) . ' →'));
            }
        }
        echo lightbox_html() . gallery_script($cid, $open && !$chooser && !$gOnly);
        page_foot();
        exit;
    }

    if ($p === 'fill') {
        // Schritt 2: jedes Produkt des Pakets bekommt ein Foto, das teuerste zuerst
        $nSlots = count($st['slots']);
        $sel = isset($_GET['slot']) ? max(0, min($nSlots - 1, (int)$_GET['slot'])) : (int)(array_search(null, $st['fill'], true) ?: 0);
        $single = $st['n'] === 1;
        echo steps_html(2) . $confirm;
        echo '<h1>' . h(t('Fülle dein {paket}', ['paket' => t($st['pkg']['name'])])) . '</h1><p>' .
            h($single ? t('Wähle dein Wunschfoto. Alle Abzüge im Paket bekommen dieses Foto.')
                : t('Wähle für jedes Produkt ein Foto. Dasselbe Foto darf mehrmals vorkommen, insgesamt bis zu {n} verschiedene Fotos.', ['n' => $st['n']])) . '</p>';
        echo '<div class="slots" id="plaetze">';
        foreach ($st['slots'] as $i => $prod) {
            $pid = $st['fill'][$i];
            $cls = ($i === $sel && !$single ? ' on' : '') . ($pid ? '' : ' empty');
            $inner = ($pid ? '<img src="img.php?id=' . $pid . '&s=t" alt="" draggable="false">' : '<span class="ph0">?</span>') . '<span>' . h(t($prod['name'])) . '</span>';
            echo $single ? '<div class="slot' . $cls . '">' . $inner . '</div>'
                : '<a class="slot' . $cls . '" href="index.php?p=fill&child=' . $cid . '&slot=' . $i . '#plaetze"' . ($i === $sel ? ' aria-current="true"' : '') . '>' . $inner . '</a>';
        }
        if ($st['group_product']) {
            $g = $st['group'][0] ?? null;
            echo '<div class="slot group' . ($g ? '' : ' empty') . '">' . ($g ? '<img src="img.php?id=' . $g . '&s=t" alt="" draggable="false">' : '<span class="ph0">?</span>') .
                '<span>' . h(t('Gruppenfoto')) . ' · ' . h(t($st['group_product']['name'])) . '</span></div>';
        }
        echo '</div>';
        $cur = $st['fill'][$sel] ?? null;
        echo '<h2>' . h($single ? t('Welches Foto möchtest du?') : t('Foto für: {produkt}', ['produkt' => t($st['slots'][$sel]['name'])])) . '</h2>';
        $grid = function (array $list, string $cls = '') use ($tile, $st, $sel, $cur, $cid, $mark) {
            echo '<div class="gal' . $cls . '">';
            foreach ($list as $ph) {
                $id = (int)$ph['id'];
                $inPkg = in_array($id, $st['photos'], true);
                $here = $cur === $id;
                $label = $here ? '✓ ' . t('Gewählt') : ($inPkg ? t('Auch hier nehmen') : t('Dieses Foto nehmen'));
                $form = '<form method="post" action="index.php?p=slot_set" class="pick">' . csrf_field() . '<input type="hidden" name="child" value="' . $cid . '">' .
                    '<input type="hidden" name="slot" value="' . $sel . '"><input type="hidden" name="photo" value="' . $id . '"><button class="btn' . ($here ? ' ghost' : '') . '"' . ($here ? ' disabled' : '') . '>' . h($label) . '</button></form>';
                echo $tile($ph, $mark($inPkg), $form, $inPkg ? ' picked' : '');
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
        if ($st['needG'] && count($groupPhotos) > 1) {
            echo '<h2>' . h(t('Gruppenfoto fürs Paket')) . '</h2><div class="gal">';
            foreach ($groupPhotos as $ph) {
                $on = in_array((int)$ph['id'], $st['group'], true);
                echo $tile($ph, $mark($on), $groupForm($ph, $on, 'fill'), $on ? ' picked' : '');
            }
            echo '</div>';
        }
        if ($upgrades && !$confirm) {
            echo '<p class="small muted" style="margin-top:16px">' . h(t('Mehr Fotos im Paket?')) . ' ';
            foreach ($upgrades as $up) {
                echo '<a href="index.php?p=fill&child=' . $cid . '&paket=' . $up['id'] . '#pakete">' . h(t('Auf {paket} wechseln', ['paket' => t($up['name'])])) . ' (+ ' . money((int)$up['price_cents'] - (int)$st['pkg']['price_cents']) . ')</a> ';
            }
            echo '</p>';
        }
        echo '<div style="height:70px"></div>';
        $filled = count(array_filter($st['fill'], fn($v) => $v !== null));
        bar($single ? ($filled ? h(t('Wunschfoto gewählt')) . ' ✓' : h(t('Noch kein Foto gewählt')))
                : th('{x} von {y} belegt', ['x' => '<b>' . $filled . '</b>', 'y' => '<b>' . $nSlots . '</b>']) . ' · ' . h(t('{n} verschiedene Fotos', ['n' => count($st['photos'])])),
            next_form($cid, 'fill', t('Weiter') . ' →', $st['complete']));
        echo lightbox_html() . gallery_script($cid, false);
        page_foot();
        exit;
    }

    if ($p === 'files') {
        // Schritt 4: Datei-Upgrade
        $dq = $b['dq'];
        $on = (bool)$b['dig'];
        $pk = $dq['pkg_row'];
        $sf = single_file_cents();
        $cnt = $dq['pkg'] + $dq['extra'];
        if ($wizard) {
            echo steps_html(4);
        }
        echo '<h1>' . h(t('Deine Fotos auch als Datei?')) . '</h1><p class="muted">' . h(t('Hochauflösend, für den privaten Gebrauch. Du bekommst einen Download-Link, sobald die Fotos fertig bearbeitet sind.')) . '</p>';
        echo '<div class="card upsell"><div class="step">' . h(t('Datei-Upgrade')) . '</div><h2 style="margin:.2em 0">' .
            h($cnt === 1 ? t('1 Foto als Datei') : t('{n} Fotos als Datei', ['n' => $cnt])) . ' · ' . money((int)$dq['cents']) . '</h2>' . thumbs($dq['photos']) . '<ul class="small">';
        if ($dq['pkg']) {
            echo '<li>' . h($dq['pkg'] === 1 ? t('1 Foto aus deinem Paket') : t('{n} Fotos aus deinem Paket', ['n' => $dq['pkg']])) . '</li>';
        }
        if ($dq['extra']) {
            echo '<li>' . h($dq['extra'] === 1 ? t('1 weiteres Foto für {preis}', ['preis' => money(digital_extra_cents($pk))]) : t('{n} weitere Fotos zu je {preis}', ['n' => $dq['extra'], 'preis' => money(digital_extra_cents($pk))])) . '</li>';
        }
        if (count($dq['photos']) > $cnt) {
            echo '<li>' . h(t('Gruppenfoto inklusive')) . '</li>';
        }
        echo '</ul>';
        if ($sf !== null && $sf * $cnt > (int)$dq['cents']) {
            echo '<p class="small">' . h(t('Einzeln würden die Dateien {betrag} kosten.', ['betrag' => money($sf * $cnt)])) . '</p>';
        }
        if (owned_files($cid)) {
            echo '<p class="small muted">' . h(t('Fotos, die du schon als Datei bestellt hast, verrechnen wir nicht noch einmal.')) . '</p>';
        }
        echo '<form method="post" action="index.php?p=dig_set" class="actions">' . csrf_field() . '<input type="hidden" name="child" value="' . $cid . '"><input type="hidden" name="back" value="cart">' .
            '<button class="btn' . ($on ? '' : ' ghost') . '" name="on" value="1" aria-pressed="' . ($on ? 'true' : 'false') . '">' . h(($on ? '✓ ' : '') . t('Ja, als Datei dazu')) . ' · + ' . money((int)$dq['cents']) . '</button>' .
            '<button class="btn ghost" name="on" value="" aria-pressed="' . ($on ? 'false' : 'true') . '">' . h(t('Nein, danke')) . '</button></form></div>';
        page_foot();
        exit;
    }

    // Schritt 3: übrige Lieblingsfotos
    $left = leftover($c, $st);
    $chosenOver = $_SESSION['over'][$cid] ?? [];
    $offers = overflow_products();
    $prods = products_by_id();
    $sum = 0;
    foreach (over_items($c, $st) as $i) {
        $sum += (int)$prods[$i['product']]['price_cents'];
    }
    if ($wizard) {
        echo steps_html(3);
    }
    echo $confirm;
    if (!$left) {
        echo '<div class="card"><p>' . h($st ? t('Alle deine Lieblingsfotos sind im Paket.') : t('Du hast noch keine Lieblingsfotos markiert.')) . '</p><div class="actions">' .
            '<a class="btn ghost" href="index.php?p=gallery&child=' . $cid . '">← ' . h(t('Zur Galerie')) . '</a>' . next_form($cid, 'over', t('Weiter') . ' →') . '</div></div>';
        page_foot();
        exit;
    }
    echo $st ? '<h1>' . h(count($left) === 1 ? t('1 Lieblingsfoto passt nicht mehr ins Paket') : t('{n} Lieblingsfotos passen nicht mehr ins Paket', ['n' => count($left)])) . '</h1><p class="muted">' .
            h(count($left) === 1 ? t('Du kannst es einzeln dazunehmen oder weglassen.') : t('Du kannst sie einzeln dazunehmen oder weglassen.')) . '</p>'
        : '<h1>' . h(t('Lieblingsfotos nachbestellen')) . '</h1><p class="muted">' . h(t('Wähle für jedes Foto, wie du es haben möchtest.')) . '</p>';
    if ($st && !$confirm) {
        foreach ($upgrades as $up) {
            $diff = (int)$up['price_cents'] - (int)$st['pkg']['price_cents'];
            $add = min(count($left), (int)$up['n_photos'] - count($st['photos']));
            $rec = $sum >= $diff;
            echo '<div class="card upcard' . ($rec ? ' rec' : '') . '"><div class="row" style="align-items:center"><div style="flex:3;min-width:0">' . ($rec ? '<div class="step">' . h(t('Empfehlung')) . '</div>' : '') .
                '<h2 style="margin:0">' . h(t('Upgrade auf {paket}', ['paket' => t($up['name'])])) . ' · + ' . money($diff) . '</h2>' .
                '<p>' . h(t('Dann sind {n} Wunschfotos im Paket statt {m}.', ['n' => (int)$up['n_photos'], 'm' => (int)$st['pkg']['n_photos']])) .
                ($add > 0 ? ' ' . h($add === 1 ? t('1 weiteres Lieblingsfoto kommt dazu.') : t('{n} weitere Lieblingsfotos kommen dazu.', ['n' => $add])) : '') . '</p>' .
                '<p class="small muted">' . h(t('Enthält: {inhalt}', ['inhalt' => package_contents($up)])) . '</p>' . ($sum ? '<p class="small"><b>' . h(t('Zum Vergleich:')) . '</b> ' . h(t('Deine Einzelauswahl unten kostet {betrag}.', ['betrag' => money($sum)])) . '</p>' : '') .
                '</div><div class="shrink"><a class="btn" href="index.php?p=over&child=' . $cid . '&paket=' . $up['id'] . '#pakete">' . h(t('Upgrade wählen')) . '</a></div></div></div>';
        }
    }
    echo '<div class="card"><div class="step">' . h(t('Einzeln dazunehmen')) . '</div>';
    foreach ($left as $pid) {
        $cur = (int)($chosenOver[$pid] ?? 0);
        echo '<div class="orow" id="ph' . $pid . '"><img src="img.php?id=' . $pid . '&s=t" alt="" draggable="false"><form method="post" action="index.php?p=over_set" class="ochoices">' . csrf_field() .
            '<input type="hidden" name="child" value="' . $cid . '"><input type="hidden" name="photo" value="' . $pid . '">' .
            '<button name="product" value="0" aria-pressed="' . ($cur ? 'false' : 'true') . '">' . h(t('Weglassen')) . '</button>';
        foreach ($offers as $pr) {
            echo '<button name="product" value="' . $pr['id'] . '" aria-pressed="' . ($cur === (int)$pr['id'] ? 'true' : 'false') . '"><span>' . h(product_short($pr)) . '</span><b>' . money((int)$pr['price_cents']) . '</b></button>';
        }
        echo '</form></div>';
    }
    echo '<p class="small muted" style="margin-bottom:0">' . h(t('Datei: hochauflösend, für den privaten Gebrauch.')) . '</p></div>';
    echo '<div style="height:70px"></div>';
    bar($sum ? h(t('Einzeln dazu:')) . ' <b>' . money($sum) . '</b>' : h(t('Nichts einzeln gewählt')), next_form($cid, 'over', t('Weiter') . ' →'));
    page_foot();
    exit;
}

// ---- Warenkorb ----
if ($p === 'cart' && $kids) {
    $prods = products_by_id();
    $offers = overflow_products();
    $total = 0;
    $any = false;
    $blocked = false;
    $firstSt = null;
    $baskets = [];
    foreach ($kids as $kid => $kc) {
        $baskets[$kid] = basket($kc);
        $total += $baskets[$kid]['total'];
        $any = $any || $baskets[$kid]['lines'] > 0;
        $firstSt = $firstSt ?? $baskets[$kid]['st'];
    }
    page_head(t('Warenkorb'));
    $focus = (int)($_GET['child'] ?? 0);
    if ($firstSt && !group_only($kids[array_key_first($kids)], $firstSt)) {
        echo steps_html(5);
    }
    echo '<h1>' . h(t('Warenkorb')) . '</h1>';
    $shown = 0;
    foreach ($kids as $kid => $kc) {
        $b = $baskets[$kid];
        $kgc = kg_of($kc);
        if (!ordering_open($kgc)) {
            continue;
        }
        if ($b['st'] && !$b['pkgOk']) {
            if ($kid === $focus || count($kids) === 1) {
                echo '<div class="flash flash-warn">' . h(t('Für {kind} sind die Fotos fürs Paket noch nicht gewählt.', ['kind' => child_name($kc)])) . ' <a href="index.php?p=' . (group_only($kc, $b['st']) ? 'gallery' : 'fill') . '&child=' . $kid . '">' . h(t('Zur Auswahl')) . ' →</a></div>';
            }
            continue;
        }
        if (!$b['lines'] && !$b['chosen']) {
            continue;
        }
        $shown++;
        echo '<div class="card"><div class="step">' . h(child_name($kc)) . '</div>';
        $st = $b['st'];
        if ($b['pkgOk']) {
            // welches Foto auf welchem Produkt
            $per = [];
            foreach ($st['slots'] as $i => $prod) {
                $per[$st['fill'][$i]][$prod['name']] = ($per[$st['fill'][$i]][$prod['name']] ?? 0) + 1;
            }
            echo '<div class="cline"><div><h2 style="margin:0">' . h(t($st['pkg']['name'])) . '</h2><p class="small muted" style="margin:.2em 0">' . h(package_contents($st['pkg'])) . '</p><div class="pkgdetail">';
            foreach ($per as $pid => $list) {
                echo '<div class="cthumb"><img src="img.php?id=' . (int)$pid . '&s=t" alt="" draggable="false"><span class="small">' .
                    bidi_ltr(implode(', ', array_map(fn($n, $q) => $q . '× ' . t($n), array_keys($list), $list))) . '</span></div>';
            }
            foreach ($st['group'] as $gid) {
                echo '<div class="cthumb"><img src="img.php?id=' . (int)$gid . '&s=t" alt="" draggable="false"><span class="small">' . h(t('Gruppenfoto')) .
                    ($st['group_product'] ? ' · ' . bidi_ltr(max(1, (int)$st['pkg']['group_qty']) . '× ' . t($st['group_product']['name'])) : '') . '</span></div>';
            }
            echo '</div>';
            if ($st['needG'] && count($st['groups']) > 1) {
                echo '<p class="small" style="margin:.6em 0 .2em"><b>' . h(t('Welches Gruppenfoto möchtest du?')) . '</b></p><div class="gchoice">';
                foreach ($st['groups'] as $gid) {
                    $on = in_array($gid, $st['group'], true);
                    echo '<form method="post" action="index.php?p=group_set">' . csrf_field() . '<input type="hidden" name="child" value="' . $kid . '"><input type="hidden" name="photo" value="' . $gid . '">' .
                        '<input type="hidden" name="back" value="cart"><button aria-pressed="' . ($on ? 'true' : 'false') . '"><img src="img.php?id=' . $gid . '&s=t" alt="" draggable="false">' . ($on ? '<span>✓</span>' : '') . '</button></form>';
                }
                echo '</div>';
            }
            echo '<a class="btn small ghost" style="margin-top:8px" href="index.php?p=' . (group_only($kc, $st) ? 'gallery' : 'fill') . '&child=' . $kid . '">' . h(t('Fotos ändern')) . '</a></div>' .
                '<b class="nowrap">' . money((int)$st['pkg']['price_cents']) . '</b></div>';
        }
        if ($b['dq']) {
            $dq = $b['dq'];
            $nd = $dq['pkg'] + $dq['extra'];
            $on = (bool)$b['dig'];
            echo '<form method="post" action="index.php?p=dig_set" class="upsell-row">' . csrf_field() . '<input type="hidden" name="child" value="' . $kid . '"><input type="hidden" name="back" value="cart">' .
                '<input type="hidden" name="on" value="' . ($on ? '' : '1') . '"><span><b>' . h(t('Datei-Upgrade:')) . '</b> ' . h($nd === 1 ? t('1 Foto als Datei') : t('{n} Fotos als Datei', ['n' => $nd])) .
                ' · <b>' . ($on ? '' : '+ ') . money((int)$dq['cents']) . '</b></span>' .
                '<button class="btn small' . ($on ? ' ghost' : '') . '">' . h($on ? '✓ ' . t('Dabei – entfernen') : t('Dazunehmen')) . '</button></form>';
        }
        if ($b['overEff']) {
            echo '<h3>' . h(t('Einzeln dazu')) . '</h3>';
            foreach ($b['overEff'] as $i) {
                $pr = $i['eff'] ? $prods[$i['eff']] : null;
                $label = $pr ? t($pr['name']) : t('Datei');
                echo '<div class="cline thin"><div class="cthumb"><img src="img.php?id=' . $i['photo'] . '&s=t" alt="" draggable="false"><span>' . h($label) .
                    ($i['covered'] ? ' <span class="small muted">(' . h($pr ? t('Datei im Datei-Upgrade') : t('im Datei-Upgrade')) . ')</span>' : '') . '</span></div><span class="nowrap">' . ($pr ? money((int)$pr['price_cents']) : '') .
                    ' <form method="post" action="index.php?p=over_set" style="display:inline">' . csrf_field() . '<input type="hidden" name="child" value="' . $kid . '"><input type="hidden" name="photo" value="' . $i['photo'] . '">' .
                    '<input type="hidden" name="back" value="cart"><button class="btn small ghost" name="product" value="0">' . h(t('Entfernen')) . '</button></form></span></div>';
            }
        }
        if ($b['chosen']) {
            $em = $_SESSION['extra'][$kid] ?? [];
            echo '<h3>' . h(t('Noch ein Abzug für Oma und Opa?')) . '</h3><p class="small muted" style="margin-top:0">' . h(t('Deine gewählten Fotos noch einmal, mit einem Tipp auf +.')) . '</p><div class="extras">';
            foreach ($b['chosen'] as $pid) {
                $e = $em[$pid] ?? ['p' => (int)($offers[0]['id'] ?? 0), 'q' => 0];
                $pr = $prods[(int)$e['p']] ?? null;
                echo '<form method="post" action="index.php?p=extra_set" class="xt' . ($e['q'] ? ' on' : '') . '" id="x' . $pid . '">' . csrf_field() .
                    '<input type="hidden" name="child" value="' . $kid . '"><input type="hidden" name="photo" value="' . $pid . '"><img src="img.php?id=' . $pid . '&s=t" alt="">' .
                    '<select name="product" aria-label="' . h(t('Format')) . '" onchange="this.form.submit()">';
                foreach ($prods as $op) {
                    echo '<option value="' . $op['id'] . '"' . ((int)$op['id'] === (int)$e['p'] ? ' selected' : '') . '>' . h(product_short($op)) . ' · ' . money((int)$op['price_cents']) . '</option>';
                }
                echo '</select><div class="qty" dir="ltr"><button name="delta" value="-1" aria-label="' . h(t('Weniger')) . '"' . ($e['q'] ? '' : ' disabled') . '>−</button><span>' . (int)$e['q'] . '</span>' .
                    '<button name="delta" value="1" aria-label="' . h(t('Mehr')) . '">+</button></div><div class="small xsum">' . ($e['q'] && $pr ? money((int)$pr['price_cents'] * (int)$e['q']) : '&nbsp;') . '</div></form>';
            }
            echo '</div>';
        }
        echo '</div>';
    }
    if (!$shown) {
        echo '<div class="card"><p>' . h(t('Dein Warenkorb ist leer.')) . '</p><a class="btn ghost" href="index.php?p=gallery">← ' . h(t('Zur Galerie')) . '</a></div>';
        page_foot();
        exit;
    }
    echo '<div class="card"><p class="right" style="font-size:1.15rem;margin:0"><b>' . h(t('Gesamt (inkl. MwSt.):')) . ' ' . money($total) . '</b></p>' .
        '<div class="actions"><a class="btn ghost" href="index.php?p=gallery' . ($focus ? '&child=' . $focus : '') . '">← ' . h(t('Zurück zur Galerie')) . '</a></div></div>';
    if ($any) {
        $pre = ['', '', ''];
        foreach ($kids as $kc) {
            if (!empty($kc['parent_name']) || !empty($kc['parent_email'])) {
                $pre = [(string)$kc['parent_name'], (string)$kc['parent_email'], (string)$kc['parent_phone']];
                break;
            }
        }
        $kg0 = kg_of($kids[array_key_first($kids)]);
        ?>
        <div class="card" style="max-width:640px">
          <h2 style="margin-top:0"><?= h(t('Bestellung abschicken')) ?></h2>
          <form method="post" action="index.php?p=order">
            <?= csrf_field() ?><input type="hidden" name="child" value="<?= (int)array_key_first($kids) ?>">
            <label for="on"><?= h(t('Dein Name (Elternteil)')) ?></label><input type="text" id="on" name="parent_name" required autocomplete="name" value="<?= h($pre[0]) ?>">
            <div class="row">
              <div><label for="oe"><?= h(t('E-Mail (für Bestätigung und Dateien)')) ?></label><input type="email" id="oe" name="email" autocomplete="email" dir="ltr" value="<?= h($pre[1]) ?>"></div>
              <div><label for="op"><?= h(t('Telefon (optional)')) ?></label><input type="tel" id="op" name="phone" autocomplete="tel" dir="ltr" value="<?= h($pre[2]) ?>"></div>
            </div>
            <label for="ono"><?= h(t('Anmerkung (optional)')) ?></label><textarea id="ono" name="note" style="min-height:70px"></textarea>
            <label style="font-weight:400;display:flex;gap:8px;align-items:flex-start"><input type="checkbox" name="agree" required style="margin-top:4px"><span><?= th('Ich bestelle verbindlich und bezahle {betrag}.', ['betrag' => '<b>' . money($total) . '</b>']) ?> <?= h(pay_text($kg0)) ?>.</span></label>
            <div class="actions"><button class="btn"><?= h(t('Verbindlich bestellen')) ?></button></div>
          </form>
        </div>
        <?php
    }
    page_foot();
    exit;
}

// ---- Bestellübersicht als PDF (nur die eigenen, gerade abgeschickten Bestellungen) ----
if ($p === 'receipt' && $kids) {
    $ids = array_values(array_filter(array_map('intval', $_SESSION['last_orders'] ?? []), fn($oid) => isset($kids[(int)val('SELECT child_id FROM orders WHERE id = ?', [$oid])])));
    if (!$ids) {
        redirect('index.php?p=gallery');
    }
    $pdf = order_receipt_pdf($ids);
    if ($pdf === null) { // ohne Chromium: druckbare Seite
        echo order_receipt_html($ids);
        exit;
    }
    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="' . order_receipt_filename($ids) . '"');
    echo $pdf;
    exit;
}

// ---- Danke ----
if ($p === 'done' && $kids) {
    $ids = array_map('intval', $_SESSION['last_orders'] ?? []);
    page_head(t('Danke'));
    echo '<div class="card" style="max-width:640px;margin:20px auto"><h1>' . h(t('Danke für deine Bestellung!')) . '</h1>';
    $grand = 0;
    $kg0 = null;
    foreach ($ids as $oid) {
        $o = row('SELECT * FROM orders WHERE id = ?', [$oid]);
        if (!$o || !isset($kids[(int)$o['child_id']])) {
            continue;
        }
        $kg0 = $kg0 ?? kg_of($kids[(int)$o['child_id']]);
        $grand += (int)$o['total_cents'];
        echo '<h3>' . h(t('Bestellung {nr}', ['nr' => $o['order_no']])) . ' – ' . h(child_name($kids[(int)$o['child_id']])) . '</h3><ul>';
        $items = rows('SELECT * FROM order_items WHERE order_id = ? ORDER BY id', [$oid]);
        $nPkg = count(array_unique(array_column(array_filter($items, fn($i) => $i['kind'] === 'pkg_photo'), 'photo_id')));
        $nDig = count(array_filter($items, fn($i) => $i['kind'] === 'digital'));
        foreach ($items as $i) {
            if ($i['kind'] === 'pkg_photo' || $i['kind'] === 'digital') {
                continue;
            }
            $n = $i['kind'] === 'package' ? $nPkg : ($i['kind'] === 'addon' ? $nDig : 0);
            echo '<li>' . (int)$i['qty'] . '× ' . h(item_label($i)) . ' – ' . money($i['qty'] * $i['unit_cents']) .
                ($n ? ' <span class="muted">(' . h($n === 1 ? t('1 Foto') : t('{n} Fotos', ['n' => $n])) . ')</span>' : '') . '</li>';
        }
        echo '</ul>';
    }
    echo '<p><b>' . h(t('Gesamt:')) . ' ' . money($grand) . '</b>' . ($kg0 ? ' – ' . h(pay_text($kg0)) : '') . '.</p>';
    if ($kg0 && $kg0['order_deadline']) {
        echo '<p>' . th('Bis {datum} kannst du mit derselben Karte nachbestellen.', ['datum' => '<b>' . h(date_de($kg0['order_deadline'])) . '</b>']) . ' ' . h(t('Deine Lieblingsfotos bleiben markiert.')) . '</p>';
    }
    echo '<p class="muted">' . h(t('Bestellte Dateien bekommst du per E-Mail als Download-Link, sobald sie bearbeitet sind.')) . '</p>';
    echo '<div class="actions">' . ($ids ? '<a class="btn" href="index.php?p=receipt" target="_blank">' . h(t('Bestellübersicht als PDF')) . '</a>' : '') .
        '<a class="btn ghost" href="index.php?p=gallery">← ' . h(t('Zurück zur Galerie')) . '</a></div></div>';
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
    <input type="text" id="code" name="code" placeholder="XXXX-XXXX" maxlength="12" autocomplete="off" autocapitalize="characters" dir="ltr" required autofocus>
    <div class="actions"><button class="btn" style="width:100%;justify-content:center"><?= h(t('Fotos ansehen')) ?></button></div>
  </form>
  <?php if ($kids): ?><p class="small" style="margin-bottom:0"><a href="index.php?p=gallery">← <?= h(t('Zurück zur Galerie')) ?></a></p><?php endif; ?>
</div>
<?php
page_foot();

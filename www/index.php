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

/** Wie viele Fotos ein Paket für dieses Kind verlangt (begrenzt auf das, was online ist). */
function pkg_needs(array $pkg, array $c): array
{
    $portraits = $groups = [];
    foreach (child_photos($c) as $ph) {
        if ($ph['group_id']) {
            $groups[] = (int)$ph['id'];
        } else {
            $portraits[] = (int)$ph['id'];
        }
    }
    $n = (int)$pkg['n_photos'];
    $needP = min($n, count($portraits));
    $needG = ((int)$pkg['with_group'] && $groups) ? 1 : 0;
    return [
        'portraits' => $portraits, 'groups' => $groups, 'needP' => $needP, 'needG' => $needG,
        // Ein Paket mit Wunschfotos braucht mindestens ein Einzelfoto (Kinder mit „nur Gruppenbild“ haben keine)
        'ok' => $n > 0 ? $needP > 0 : $needG > 0,
    ];
}

/** Gewähltes, noch nicht bestelltes Paket samt der in dieser Sitzung ausgesuchten Fotos (oder null). */
function pkg_state(array $c): ?array
{
    $cid = (int)$c['id'];
    $pkg = pending_package($c);
    if (!$pkg) {
        unset($_SESSION['pkg'][$cid]);
        return null;
    }
    $sel = $_SESSION['pkg'][$cid] ?? ['photos' => [], 'group' => []];
    $n = pkg_needs($pkg, $c);
    $selP = array_values(array_intersect(array_map('intval', $sel['photos'] ?? []), $n['portraits']));
    $selG = array_values(array_intersect(array_map('intval', $sel['group'] ?? []), $n['groups']));
    if ($n['needG'] && !$selG && $n['groups']) {
        $selG = [$n['groups'][0]]; // erstes Gruppenfoto vorgewählt, lässt sich ändern
    }
    $selP = array_slice($selP, 0, $n['needP']);
    $selG = array_slice($selG, 0, $n['needG']);
    $offer = digital_offer($pkg);
    $digital = $offer !== null && !empty($sel['digital']);
    $_SESSION['pkg'][$cid] = ['package' => (int)$pkg['id'], 'photos' => $selP, 'group' => $selG, 'digital' => $digital];
    return [
        'digital' => $digital, 'digital_cents' => $offer,
        'digital_photos' => array_merge($selP, (int)$pkg['digital_group'] ? $selG : []),
        'pkg' => $pkg, 'photos' => $selP, 'group' => $selG, 'needP' => $n['needP'], 'needG' => $n['needG'], 'ok' => $n['ok'],
        'portraits' => $n['portraits'], 'groups' => $n['groups'],
        'complete' => $n['ok'] && count($selP) === $n['needP'] && count($selG) === $n['needG'],
    ];
}

/** Datei-Upgrade zu einem schon bestellten Paket, wenn es (noch) buchbar ist. */
function later_digital(array $c): ?array
{
    $info = ordered_package_info((int)$c['id']);
    if (!$info || $info['has_digital'] || !$info['photos']) {
        return null;
    }
    $cents = digital_offer($info['pkg']);
    return $cents === null ? null : $info + ['cents' => $cents];
}

/** Gehört nur das Gruppenfoto zum Paket (Kind nicht einzeln fotografiert)? */
function group_only(array $c, ?array $st): bool
{
    if ($st) {
        return (int)$st['pkg']['n_photos'] === 0;
    }
    return !(int)val('SELECT COUNT(*) FROM photos WHERE child_id = ? AND hidden = 0', [$c['id']]);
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

/** Lieblingsfotos, die nicht im Paket stecken. */
function leftover(array $c, ?array $st): array
{
    $portraits = array_map('intval', array_column(rows('SELECT id FROM photos WHERE child_id = ? AND hidden = 0', [$c['id']]), 'id'));
    $fav = array_values(array_intersect(favorites_of((int)$c['id']), $portraits));
    return $st ? array_values(array_diff($fav, $st['photos'])) : $fav;
}

/** Fotos, die einzeln dazugenommen werden (Überhang). */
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

/** Fotos, zu denen „Noch ein Abzug“ angeboten wird: Paketfotos, Überhang, bei Nachbestellung das bestellte Paket. */
function chosen_ids(array $c, ?array $st, array $over): array
{
    $ids = [];
    if ($st) {
        $ids = array_merge($st['photos'], $st['group']);
    } else {
        $ids = array_map('intval', array_column(rows("SELECT DISTINCT i.photo_id FROM order_items i JOIN orders o ON o.id = i.order_id
            WHERE o.child_id = ? AND o.status <> 'storniert' AND i.photo_id IS NOT NULL AND i.kind = 'pkg_photo' ORDER BY i.id", [$c['id']]), 'photo_id'));
    }
    return array_values(array_unique(array_merge($ids, array_column($over, 'photo'))));
}

function extra_items(array $c, array $chosen): array
{
    $cid = (int)$c['id'];
    $prods = products_by_id();
    $out = [];
    foreach ($_SESSION['extra'][$cid] ?? [] as $pid => $e) {
        if (in_array((int)$pid, $chosen, true) && isset($prods[(int)$e['p']]) && (int)$e['q'] > 0) {
            $out[] = ['photo' => (int)$pid, 'product' => (int)$e['p'], 'qty' => min(20, (int)$e['q'])];
        }
    }
    return $out;
}

/** Alles, was für dieses Kind gerade bestellt würde. */
function basket(array $c): array
{
    $st = pkg_state($c);
    $had = child_ordered_package((int)$c['id']);
    $pkgOk = $st && $st['complete'];
    // Einzelnes gibt es erst, wenn das Paket steht (oder schon bestellt ist bzw. kein Paket nötig ist)
    $ready = $st ? $pkgOk : ($had !== null || !package_required($c));
    $over = $ready ? over_items($c, $st) : [];
    $chosen = $ready ? chosen_ids($c, $st, $over) : [];
    $extra = $ready ? extra_items($c, $chosen) : [];
    $dig = $pkgOk && $st['digital'] ? (int)$st['digital_cents'] : 0;
    $ld = (!$st && !empty($_SESSION['dig'][(int)$c['id']])) ? later_digital($c) : null;
    $prods = products_by_id();
    $total = ($pkgOk ? (int)$st['pkg']['price_cents'] + $dig : 0) + ($ld ? (int)$ld['cents'] : 0);
    foreach (array_merge($over, $extra) as $i) {
        $total += (int)$prods[$i['product']]['price_cents'] * $i['qty'];
    }
    $lines = ($pkgOk ? 1 : 0) + ($dig ? 1 : 0) + ($ld ? 1 : 0) + count($over) + array_sum(array_column($extra, 'qty'));
    return compact('st', 'had', 'pkgOk', 'ready', 'over', 'chosen', 'extra', 'dig', 'ld', 'total', 'lines');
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
    $c = strlen($code) === 8 ? row('SELECT c.*, k.active, k.gallery_until FROM children c JOIN kindergartens k ON k.id = c.kg_id WHERE c.code = ?', [$code]) : null;
    if (!$c) {
        q('INSERT INTO code_attempts (ip, ts) VALUES (?, ?)', [$ip, time()]);
        flash(t('Diesen Code kennen wir nicht. Bitte genau so eingeben, wie er auf der Karte steht.'), 'err');
        return null;
    }
    if (!gallery_open($c)) {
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
    foreach ([t('Lieblingsfotos'), t('Paket füllen'), t('Bestellen')] as $i => $t) {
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
            $n = pkg_needs($pkg, $c);
            $cur = pending_package($c);
            if (!$n['ok']) {
                flash(t('Für dieses Paket sind keine Fotos online.'), 'warn');
            } elseif ($cur && (int)$pkg['price_cents'] <= (int)$cur['price_cents']) {
                flash(t('Du hast bereits {paket} gewählt. Ein Wechsel auf ein kleineres Paket ist nicht möglich.', ['paket' => t($cur['name'])]), 'err');
            } else {
                $before = $cur ? pkg_state($c) : null;
                q('UPDATE children SET package_id = ?, package_chosen_at = CURRENT_TIMESTAMP WHERE id = ?', [$pkg['id'], $cid]);
                $c['package_id'] = $pkg['id'];
                if ($before) {
                    // Upgrade: übrige Lieblingsfotos rücken ins Paket nach
                    $sel = $_SESSION['pkg'][$cid] ?? ['photos' => [], 'group' => []];
                    foreach (leftover($c, $before) as $lid) {
                        if (count($sel['photos']) >= $n['needP']) {
                            break;
                        }
                        $sel['photos'][] = $lid;
                        unset($_SESSION['over'][$cid][$lid]);
                    }
                    $_SESSION['pkg'][$cid] = $sel;
                    flash(t('Du hast jetzt das {paket}.', ['paket' => t($pkg['name'])]));
                    $st = pkg_state($c);
                    $dest = !$st['complete'] ? 'fill' : (leftover($c, $st) ? 'over' : 'cart');
                }
            }
        }
        $back($dest);
    }

    if ($p === 'pkg_digital') {
        $on = !empty($_POST['on']);
        if ($open) {
            if ($st = pkg_state($c)) {
                if ($st['digital_cents'] !== null) {
                    $_SESSION['pkg'][$cid]['digital'] = $on;
                }
            } elseif (later_digital($c)) {
                $_SESSION['dig'][$cid] = $on;
            }
        }
        if (!$on) {
            unset($_SESSION['dig'][$cid]);
        }
        $back($_POST['back'] ?? 'cart');
    }

    if ($p === 'pkg_toggle') { // Foto ins Paket / aus dem Paket
        $pid = (int)($_POST['photo'] ?? 0);
        if ($st = pkg_state($c)) {
            $isGroup = in_array($pid, $st['groups'], true);
            $isPortrait = in_array($pid, $st['portraits'], true);
            $key = $isGroup ? 'group' : 'photos';
            $need = $isGroup ? $st['needG'] : $st['needP'];
            $list = $isGroup ? $st['group'] : $st['photos'];
            if (($isGroup || $isPortrait) && $need > 0) {
                if (in_array($pid, $list, true)) {
                    if (!$isGroup) {
                        $list = array_values(array_diff($list, [$pid]));
                    }
                } elseif (count($list) < $need) {
                    $list[] = $pid;
                    unset($_SESSION['over'][$cid][$pid]);
                } elseif ($need === 1) {
                    $list = [$pid];
                    unset($_SESSION['over'][$cid][$pid]);
                } else {
                    flash(t('Dein Paket ist voll ({n} Wunschfotos). Nimm zuerst eines heraus, um ein anderes zu wählen.', ['n' => $need]), 'warn');
                }
                $_SESSION['pkg'][$cid][$key] = $list;
            }
        }
        $back($_POST['back'] ?? 'fill', 'ph' . $pid);
    }

    if ($p === 'next') { // „Weiter“ aus Galerie bzw. Paket füllen
        $from = $_POST['from'] ?? 'gallery';
        $st = pkg_state($c);
        if ($from === 'gallery' && $st && !group_only($c, $st)) {
            $fav = leftover($c, null);
            if (!$st['photos'] && count($fav) <= $st['needP']) {
                $_SESSION['pkg'][$cid]['photos'] = $fav; // passt alles ins Paket: vorgewählt
            }
            $back('fill');
        }
        $st = pkg_state($c);
        if ($st && !$st['complete']) {
            $back($from === 'gallery' && !group_only($c, $st) ? 'fill' : 'gallery');
        }
        $back(leftover($c, $st) ? 'over' : 'cart');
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

    if ($p === 'extra_set') { // „Noch ein Abzug“: Format und Menge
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
        $addDigital = function (int $oid, array $pkg, array $photoIds, int $cents) use ($insItem): int {
            q($insItem, [$oid, null, null, null, 'Datei-Upgrade zu ' . $pkg['name'], null, $cents, 1, 'addon', $pkg['id']]);
            foreach ($photoIds as $phId) {
                if ($ph = row('SELECT * FROM photos WHERE id = ?', [$phId])) {
                    q($insItem, [$oid, $ph['id'], $ph['orig_name'], null, $pkg['name'] . ': digital', 'digital', 0, 1, 'pkg_photo', $pkg['id']]);
                }
            }
            return $cents;
        };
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
                foreach ([[$st['photos'], $pkg['portrait_items']], [$st['group'], $pkg['group_items']]] as [$photoIds, $itemsText]) {
                    $items = parse_pkg_items($itemsText) ?: [[1, '']];
                    foreach ($photoIds as $phId) {
                        if (!$ph = row('SELECT * FROM photos WHERE id = ?', [$phId])) {
                            continue;
                        }
                        foreach ($items as [$iq, $code]) {
                            q($insItem, [$oid, $ph['id'], $ph['orig_name'], null, $pkg['name'] . ($code !== '' ? ': ' . $code : ''), $code, 0, $iq, 'pkg_photo', $pkg['id']]);
                        }
                    }
                }
                if ($b['dig']) {
                    $total += $addDigital($oid, $pkg, $st['digital_photos'], (int)$st['digital_cents']);
                }
            }
            if ($b['ld']) {
                $total += $addDigital($oid, $b['ld']['pkg'], $b['ld']['photos'], (int)$b['ld']['cents']);
            }
            $merged = [];
            foreach (array_merge($b['over'], $b['extra']) as $i) {
                $k = $i['photo'] . '|' . $i['product'];
                if (!isset($merged[$k])) {
                    $merged[$k] = $i;
                    $merged[$k]['qty'] = 0;
                }
                $merged[$k]['qty'] += $i['qty'];
            }
            foreach ($merged as $i) {
                $ph = row('SELECT * FROM photos WHERE id = ?', [$i['photo']]);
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
                foreach (rows('SELECT * FROM order_items WHERE order_id = ? ORDER BY id', [$oid]) as $i) {
                    if ($i['kind'] === 'pkg_photo') {
                        continue;
                    }
                    $text .= '  ' . $i['qty'] . '× ' . item_label($i) . ($i['photo_orig_name'] ? ' (' . $i['photo_orig_name'] . ')' : '') . '  ' . money($i['qty'] * $i['unit_cents']) . "\n";
                }
                $text .= '  ' . t('Summe') . ': ' . money((int)$o['total_cents']) . "\n\n";
                $grand += (int)$o['total_cents'];
            }
            return $text;
        };
        $text = $orderText();
        if ($email !== '') {
            send_template('order', $email, ['eltern' => $name, 'bestellung' => $text, 'summe' => money($grand), 'zahlung' => pay_text($firstKg),
                'frist' => $firstKg['order_deadline'] ? date_de($firstKg['order_deadline']) : t('Bestellschluss'),
                'link' => base_url() . '/?c=' . $firstChild['code'] . '&lang=' . lang()], 'order:' . $created[0], lang());
        }
        if (setting('admin_email') !== '') {
            $prevLang = lang_set('de');
            $adminText = $orderText();
            lang_set($prevLang);
            send_mail(setting('admin_email'), "Neue Bestellung ($name)", $adminText . "\nGesamt: " . money($grand) . (lang() !== 'de' ? "\nSprache der Eltern: " . LANGS[lang()][1] : ''), 'admin', 'order:' . $created[0]);
        }
        redirect('index.php?p=done');
    }
    redirect('index.php');
}

if ($p === 'logout') {
    foreach (['children', 'pkg', 'over', 'extra', 'dig'] as $k) {
        $_SESSION[$k] = [];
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
<link rel="stylesheet" href="assets/style.css?v=7">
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
<?= render_flash() ?>
<?php
}

function page_foot(): void
{
    $c = setting('contact');
    echo '</div></main><footer class="foot"><div class="wrap">' . h(setting('studio_name')) . ($c ? ' · ' . h($c) : '') .
        '<br>' . h(t(setting('privacy_text'))) . '</div></footer></body></html>';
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
        || !pkg_needs($cand, $c)['ok'] || ($st && (int)$cand['price_cents'] <= (int)$st['pkg']['price_cents'])) {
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

// ---- Galerie, Paket füllen, Überhang ----
if (in_array($p, ['gallery', 'fill', 'over'], true) && $kids) {
    $cid = (int)($_GET['child'] ?? array_key_first($kids));
    if (!isset($kids[$cid])) {
        $cid = array_key_first($kids);
    }
    $c = $kids[$cid];
    $kg = kg_of($c);
    if (!gallery_open($kg)) {
        page_head(t('Galerie'));
        echo '<div class="card"><p>' . h(t('Diese Galerie ist nicht mehr online.')) . '</p></div>';
        page_foot();
        exit;
    }
    $open = ordering_open($kg);
    $st = $open ? pkg_state($c) : null;
    $ordered = child_ordered_package($cid);
    $photos = child_photos($c);
    $portraits = array_values(array_filter($photos, fn($ph) => !$ph['group_id']));
    $groupPhotos = array_values(array_filter($photos, fn($ph) => (bool)$ph['group_id']));
    $favs = favorites_of($cid);
    $gOnly = group_only($c, $st);
    $packages = packages_for($c['group_id'] ? (int)$c['group_id'] : null);
    $chooser = $open && !$st && $ordered === null && $packages;
    if (($p === 'fill' && (!$st || $gOnly)) || ($p === 'over' && !$open)) {
        $p = 'gallery';
    }
    $confirm = $open ? confirm_card($c, $st, $p) : '';
    $upgrades = [];
    foreach (($st && $open) ? package_upgrades($st['pkg']) : [] as $up) {
        if (pkg_needs($up, $c)['ok']) {
            $upgrades[] = $up;
        }
    }
    $favLabel = fn(int $n) => $n === 0 ? t('Noch kein Lieblingsfoto markiert') : ($n === 1 ? t('1 Lieblingsfoto') : t('{n} Lieblingsfotos', ['n' => $n]));
    $tile = function (array $ph, string $inner, string $below = '', string $cls = '') {
        return '<div class="ph' . $cls . '" id="ph' . $ph['id'] . '"><div class="img" data-src="img.php?id=' . $ph['id'] . '&s=m"><img src="img.php?id=' . $ph['id'] . '&s=t" alt="" loading="lazy" oncontextmenu="return false">' . $inner . '</div>' . $below . '</div>';
    };
    $pickForm = function (array $ph, bool $picked, string $label, string $back) use ($cid) {
        return '<form method="post" action="index.php?p=pkg_toggle" class="pick">' . csrf_field() . '<input type="hidden" name="child" value="' . $cid . '">' .
            '<input type="hidden" name="photo" value="' . $ph['id'] . '"><input type="hidden" name="back" value="' . h($back) . '">' .
            '<button class="btn' . ($picked ? ' ghost' : '') . '">' . h($label) . '</button></form>';
    };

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
            if ($ld = later_digital($c)) {
                $on = !empty($_SESSION['dig'][$cid]);
                echo '<div class="card upsell"><div class="row" style="align-items:center"><div style="flex:3;min-width:0"><div class="step">' . h(t('Datei-Upgrade')) . '</div><b>' .
                    h(t('{fotos} zusätzlich als Datei', ['fotos' => ucfirst_u(digital_label(count($ld['photos']), (bool)$ld['pkg']['digital_group']))])) . ' · ' . money((int)$ld['cents']) . '</b>' . thumbs($ld['photos']) .
                    '</div><form method="post" action="index.php?p=pkg_digital" class="shrink">' . csrf_field() . '<input type="hidden" name="child" value="' . $cid . '">' .
                    '<input type="hidden" name="back" value="gallery"><input type="hidden" name="on" value="' . ($on ? '' : '1') . '"><button class="btn' . ($on ? ' ghost' : '') . '">' .
                    h($on ? '✓ ' . t('Im Warenkorb – entfernen') : t('Dateien dazubestellen')) . '</button></form></div></div>';
            }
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
                $ok = pkg_needs($pk, $c)['ok'];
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
        if ($st && !$gOnly) {
            echo steps_html(1);
        }
        if ($st) {
            echo '<p class="pkgline">' . h(t('Dein Paket:')) . ' <b>' . h(t($st['pkg']['name'])) . '</b> · ' . h(package_contents($st['pkg'])) . '</p>';
        }
        if ($gOnly) {
            // Nur Gruppenbild: Gruppenfoto auswählen (wenn es mehrere gibt)
            echo '<h2>' . h(count($groupPhotos) > 1 && $st ? t('Welches Gruppenfoto möchtest du?') : t('Gruppenfoto')) . '</h2><div class="gal">';
            foreach ($groupPhotos as $ph) {
                $on = $st && in_array((int)$ph['id'], $st['group'], true);
                echo $tile($ph, $on ? '<span class="pickmark">✓ ' . h(t('Im Paket')) . '</span>' : '', $st && count($groupPhotos) > 1 ? $pickForm($ph, $on, $on ? t('Gewählt') : t('Dieses nehmen'), 'gallery') : '', $on ? ' picked' : '');
            }
            echo '</div><div style="height:70px"></div>';
            if ($st && $st['complete']) {
                bar(h(t($st['pkg']['name'])) . ' · ' . money((int)$st['pkg']['price_cents']), next_form($cid, 'gallery', t('Weiter zur Bestellung') . ' →'));
            } elseif ($ordered !== null && $open) {
                bar(h(t('Nachbestellen')), '<a class="btn" href="index.php?p=cart&child=' . $cid . '">' . h(t('Abzüge und Dateien')) . ' →</a>');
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
        $rest = array_values(array_filter($portraits, fn($ph) => !in_array((int)$ph['id'], $favs, true)));
        $favPhotos = array_values(array_filter($portraits, fn($ph) => in_array((int)$ph['id'], $favs, true)));
        echo steps_html(2) . $confirm;
        $nW = $st['needP'] === 1 ? t('1 Wunschfoto') : t('{n} Wunschfotos', ['n' => $st['needP']]);
        echo '<h1>' . h(t('Fülle dein {paket}', ['paket' => t($st['pkg']['name'])])) . '</h1><p>' .
            ($st['needG'] ? th('Dein Paket enthält {fotos} und das Gruppenfoto.', ['fotos' => '<b>' . h($nW) . '</b>']) : th('Dein Paket enthält {fotos}.', ['fotos' => '<b>' . h($nW) . '</b>'])) . ' ' .
            h($favPhotos ? ($st['needP'] === 1 ? t('Wähle es aus deinen Lieblingsfotos.') : t('Wähle sie aus deinen Lieblingsfotos.'))
                : ($st['needP'] === 1 ? t('Tippe bei einem Foto auf „Ins Paket“.') : t('Tippe bei {n} Fotos auf „Ins Paket“.', ['n' => $st['needP']]))) . '</p>';
        $grid = function (array $list, string $cls = '') use ($tile, $pickForm, $st) {
            echo '<div class="gal' . $cls . '">';
            foreach ($list as $ph) {
                $on = in_array((int)$ph['id'], $st['photos'], true);
                echo $tile($ph, $on ? '<span class="pickmark">✓ ' . h(t('Im Paket')) . '</span>' : '', $pickForm($ph, $on, $on ? t('Aus dem Paket nehmen') : t('Ins Paket'), 'fill'), $on ? ' picked' : '');
            }
            echo '</div>';
        };
        if ($favPhotos) {
            echo '<h2>' . h(t('Deine Lieblingsfotos')) . '</h2>';
            $grid($favPhotos);
        }
        if ($rest) {
            echo '<h2>' . h($favPhotos ? t('Weitere Fotos') : t('Alle Fotos')) . '</h2>';
            $grid($rest, $favPhotos ? ' dim' : '');
        }
        if ($st['needG'] && count($groupPhotos) > 1) {
            echo '<h2>' . h(t('Gruppenfoto fürs Paket')) . '</h2><div class="gal">';
            foreach ($groupPhotos as $ph) {
                $on = in_array((int)$ph['id'], $st['group'], true);
                echo $tile($ph, $on ? '<span class="pickmark">✓ ' . h(t('Im Paket')) . '</span>' : '', $pickForm($ph, $on, $on ? t('Gewählt') : t('Dieses nehmen'), 'fill'), $on ? ' picked' : '');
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
        bar(th('{x} von {y} Wunschfotos', ['x' => '<b>' . count($st['photos']) . '</b>', 'y' => '<b>' . $st['needP'] . '</b>']) . ($st['needG'] ? ' · ' . h(t('Gruppenfoto')) . ' ✓' : ''),
            next_form($cid, 'fill', t('Weiter') . ' →', $st['complete']));
        echo lightbox_html() . gallery_script($cid, false);
        page_foot();
        exit;
    }

    // Überhang
    $left = leftover($c, $st);
    $chosenOver = $_SESSION['over'][$cid] ?? [];
    $offers = overflow_products();
    $prods = products_by_id();
    $sum = 0;
    foreach (over_items($c, $st) as $i) {
        $sum += (int)$prods[$i['product']]['price_cents'];
    }
    if ($st) {
        echo steps_html(2);
    }
    echo $confirm;
    if (!$left) {
        echo '<div class="card"><p>' . h($st ? t('Alle deine Lieblingsfotos sind im Paket.') : t('Du hast noch keine Lieblingsfotos markiert.')) . '</p><div class="actions">' .
            '<a class="btn ghost" href="index.php?p=gallery&child=' . $cid . '">← ' . h(t('Zur Galerie')) . '</a><a class="btn" href="index.php?p=cart&child=' . $cid . '">' . h(t('Zum Warenkorb')) . ' →</a></div></div>';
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
        echo '<div class="orow" id="ph' . $pid . '"><img src="img.php?id=' . $pid . '&s=t" alt=""><form method="post" action="index.php?p=over_set" class="ochoices">' . csrf_field() .
            '<input type="hidden" name="child" value="' . $cid . '"><input type="hidden" name="photo" value="' . $pid . '">' .
            '<button name="product" value="0" aria-pressed="' . ($cur ? 'false' : 'true') . '">' . h(t('Weglassen')) . '</button>';
        foreach ($offers as $pr) {
            echo '<button name="product" value="' . $pr['id'] . '" aria-pressed="' . ($cur === (int)$pr['id'] ? 'true' : 'false') . '"><span>' . h(product_short($pr)) . '</span><b>' . money((int)$pr['price_cents']) . '</b></button>';
        }
        echo '</form></div>';
    }
    echo '<p class="small muted" style="margin-bottom:0">' . h(t('Datei: hochauflösend, für den privaten Gebrauch.')) . ($st && $st['digital_cents'] !== null ? ' ' . h(t('Das Datei-Upgrade im Warenkorb gilt nur für die Fotos im Paket.')) : '') . '</p></div>';
    echo '<div style="height:70px"></div>';
    bar($sum ? h(t('Einzeln dazu:')) . ' <b>' . money($sum) . '</b>' : h(t('Nichts einzeln gewählt')), '<a class="btn" href="index.php?p=cart&child=' . $cid . '">' . h(t('Zum Warenkorb')) . ' →</a>');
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
        echo steps_html(3);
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
        if ($b['pkgOk']) {
            $st = $b['st'];
            echo '<div class="cline"><div><h2 style="margin:0">' . h(t($st['pkg']['name'])) . '</h2><p class="small muted" style="margin:.2em 0">' . h(package_contents($st['pkg'])) . '</p>' .
                thumbs(array_merge($st['photos'], $st['group'])) . '<a class="btn small ghost" style="margin-top:8px" href="index.php?p=' . (group_only($kc, $st) ? 'gallery' : 'fill') . '&child=' . $kid . '">' . h(t('Fotos ändern')) . '</a></div>' .
                '<b class="nowrap">' . money((int)$st['pkg']['price_cents']) . '</b></div>';
            if ($st['digital_cents'] !== null) {
                $nd = count($st['digital_photos']);
                echo '<form method="post" action="index.php?p=pkg_digital" class="upsell-row">' . csrf_field() . '<input type="hidden" name="child" value="' . $kid . '"><input type="hidden" name="back" value="cart">' .
                    '<input type="hidden" name="on" value="' . ($st['digital'] ? '' : '1') . '"><span><b>' . h(t('Datei-Upgrade:')) . '</b> ' . h(t('{fotos} aus dem Paket auch als Datei', ['fotos' => digital_label($nd, (bool)$st['pkg']['digital_group'])])) . ' · <b>+ ' . money((int)$st['digital_cents']) . '</b></span>' .
                    '<button class="btn small' . ($st['digital'] ? ' ghost' : '') . '">' . h($st['digital'] ? '✓ ' . t('Dabei – entfernen') : t('Dazunehmen')) . '</button></form>';
            }
        }
        if ($b['ld']) {
            echo '<div class="cline"><div><h2 style="margin:0">' . h(t('Dateien zu {paket}', ['paket' => t($b['ld']['pkg']['name'])])) . '</h2>' . thumbs($b['ld']['photos']) .
                '<form method="post" action="index.php?p=pkg_digital" style="margin-top:8px">' . csrf_field() . '<input type="hidden" name="child" value="' . $kid . '"><input type="hidden" name="back" value="cart"><input type="hidden" name="on" value=""><button class="btn small ghost">' . h(t('Entfernen')) . '</button></form></div>' .
                '<b class="nowrap">' . money((int)$b['ld']['cents']) . '</b></div>';
        } elseif (!$b['st'] && ($ld = later_digital($kc))) {
            echo '<form method="post" action="index.php?p=pkg_digital" class="upsell-row">' . csrf_field() . '<input type="hidden" name="child" value="' . $kid . '"><input type="hidden" name="back" value="cart"><input type="hidden" name="on" value="1">' .
                '<span><b>' . h(t('Datei-Upgrade:')) . '</b> ' . h(t('{fotos} aus dem bestellten Paket als Datei', ['fotos' => digital_label(count($ld['photos']), (bool)$ld['pkg']['digital_group'])])) . ' · <b>+ ' . money((int)$ld['cents']) . '</b></span><button class="btn small">' . h(t('Dazunehmen')) . '</button></form>';
        }
        if ($b['over']) {
            echo '<h3>' . h(t('Einzeln dazu')) . '</h3>';
            foreach ($b['over'] as $i) {
                $pr = $prods[$i['product']];
                echo '<div class="cline thin"><div class="cthumb"><img src="img.php?id=' . $i['photo'] . '&s=t" alt=""><span>' . h(t($pr['name'])) . '</span></div><span class="nowrap">' . money((int)$pr['price_cents']) .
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
        foreach ($items as $i) {
            if ($i['kind'] === 'pkg_photo') {
                continue;
            }
            echo '<li>' . (int)$i['qty'] . '× ' . h(item_label($i)) . ' – ' . money($i['qty'] * $i['unit_cents']) .
                ($i['kind'] === 'package' && $nPkg ? ' <span class="muted">(' . h($nPkg === 1 ? t('1 Foto gewählt') : t('{n} Fotos gewählt', ['n' => $nPkg])) . ')</span>' : '') . '</li>';
        }
        echo '</ul>';
    }
    echo '<p><b>' . h(t('Gesamt:')) . ' ' . money($grand) . '</b>' . ($kg0 ? ' – ' . h(pay_text($kg0)) : '') . '.</p>';
    if ($kg0 && $kg0['order_deadline']) {
        echo '<p>' . th('Bis {datum} kannst du mit derselben Karte nachbestellen.', ['datum' => '<b>' . h(date_de($kg0['order_deadline'])) . '</b>']) . ' ' . h(t('Deine Lieblingsfotos bleiben markiert.')) . '</p>';
    }
    echo '<p class="muted">' . h(t('Bestellte Dateien bekommst du per E-Mail als Download-Link, sobald sie bearbeitet sind.')) . '</p>';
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
    <input type="text" id="code" name="code" placeholder="XXXX-XXXX" maxlength="12" autocomplete="off" autocapitalize="characters" dir="ltr" required autofocus>
    <div class="actions"><button class="btn" style="width:100%;justify-content:center"><?= h(t('Fotos ansehen')) ?></button></div>
  </form>
  <?php if ($kids): ?><p class="small" style="margin-bottom:0"><a href="index.php?p=gallery">← <?= h(t('Zurück zur Galerie')) ?></a></p><?php endif; ?>
</div>
<?php
page_foot();

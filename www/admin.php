<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/admin_views.php';

$a = $_GET['a'] ?? 'dash';
$post = $_SERVER['REQUEST_METHOD'] === 'POST';

// ---- Ersteinrichtung --------------------------------------------------------
$hasAdmin = (int)val('SELECT COUNT(*) FROM admins') > 0;
if (!$hasAdmin) {
    if ($post) {
        check_csrf();
        $u = trim($_POST['username'] ?? '');
        $p = (string)($_POST['password'] ?? '');
        if ($u === '' || strlen($p) < 8) {
            flash('Benutzername und ein Passwort mit mind. 8 Zeichen angeben.', 'err');
            redirect('admin.php');
        }
        q('INSERT INTO admins (username, pass_hash) VALUES (?, ?)', [$u, password_hash($p, PASSWORD_DEFAULT)]);
        set_setting('studio_name', trim($_POST['studio_name'] ?? '') ?: 'Fotostudio');
        set_setting('base_url', rtrim(trim($_POST['base_url'] ?? ''), '/'));
        session_regenerate_id(true);
        $_SESSION['admin_id'] = (int)db()->lastInsertId();
        flash('Eingerichtet! Lege jetzt deinen ersten Kindergarten an.');
        redirect('admin.php');
    }
    view_setup();
    exit;
}

// ---- PDF: Chromium auf diesem Server holt die Druckansicht mit einem einmaligen Schlüssel ----
const PDF_ROUTES = ['cards', 'print_shoot', 'print_compare', 'reg_poster', 'print_orders', 'print_parts', 'logo', 'child_info', 'positions', 'lab_sort'];
if (!is_admin() && isset($_GET['pdftoken']) && in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) {
    $tf = DATA_DIR . '/pdf-tokens/' . preg_replace('/[^a-f0-9]/', '', (string)$_GET['pdftoken']);
    if (is_file($tf) && filemtime($tf) > time() - 120) {
        $td = json_decode((string)file_get_contents($tf), true);
        @unlink($tf);
        session_regenerate_id(true);
        $_SESSION['admin_id'] = (int)($td['admin'] ?? 0);
        $_SESSION['pdf_only'] = 1;
    }
}
if (!empty($_SESSION['pdf_only']) && ($post || !in_array($a, PDF_ROUTES, true))) {
    $_SESSION = [];
    http_response_code(403);
    exit;
}

// ---- Login -----------------------------------------------------------------
if ($a === 'logout') {
    unset($_SESSION['admin_id']);
    redirect('admin.php');
}
if (!is_admin()) {
    if ($post && $a === 'login') {
        check_csrf();
        $ad = row('SELECT * FROM admins WHERE username = ?', [trim($_POST['username'] ?? '')]);
        usleep(300000);
        if ($ad && password_verify((string)($_POST['password'] ?? ''), $ad['pass_hash'])) {
            session_regenerate_id(true);
            $_SESSION['admin_id'] = (int)$ad['id'];
            admin_log('Anmeldung im Admin');
            redirect('admin.php');
        }
        admin_log('Fehlgeschlagene Anmeldung', '', 'Benutzer: ' . mb_substr(trim($_POST['username'] ?? ''), 0, 40));
        flash('Login fehlgeschlagen.', 'err');
        redirect('admin.php');
    }
    view_login();
    exit;
}

if ($post) {
    check_csrf();
}

// ---- Protokoll: jede Änderung und jeder Export im Admin (DSGVO) ----
const LOG_NAMES = [
    'set_new' => 'Vorlagen-Set angelegt', 'set_save' => 'Vorlagen-Set geändert', 'set_dup' => 'Vorlagen-Set dupliziert', 'set_delete' => 'Vorlagen-Set gelöscht', 'package_dup' => 'Paket dupliziert', 'product_dup' => 'Produkt dupliziert',
    'tr_key_save' => 'API-Schlüssel für Übersetzungen geändert', 'tr_run' => 'Übersetzungen gestartet', 'tr_save' => 'Übersetzung geändert',
    'kg_new' => 'Kunde angelegt', 'kg_save' => 'Kunde geändert', 'kg_delete' => 'Kunde gelöscht', 'group_add' => 'Gruppe angelegt', 'group_rename' => 'Gruppe umbenannt',
    'group_delete' => 'Gruppe gelöscht', 'children_add' => 'Kinder angelegt', 'child_save' => 'Kind geändert', 'child_group' => 'Kind in andere Gruppe verschoben',
    'child_package' => 'Paket eines Kindes geändert', 'child_merge' => 'Karte einem Kind zugeordnet', 'child_delete' => 'Kind gelöscht', 'child_purge' => 'Kind vollständig gelöscht', 'child_revoke_clear' => 'Widerruf-Vermerk aufgehoben',
    'kg_reg_save' => 'Anmeldung geändert', 'expected_save' => 'Kinderzahl gespeichert', 'cards_create' => 'Karten erzeugt', 'card_cfg_save' => 'Kartentext geändert',
    'package_new' => 'Paket angelegt', 'package_save' => 'Paket geändert', 'package_delete' => 'Paket gelöscht', 'package_setting' => 'Paket-Einstellung geändert',
    'upload' => 'Fotos hochgeladen', 'photos_action' => 'Fotos bearbeitet', 'order_note' => 'Bestellnotiz geändert', 'product_save' => 'Produkt gespeichert',
    'product_delete' => 'Produkt gelöscht', 'password' => 'Passwort geändert', 'import_job_save' => 'Import geprüft', 'import_job_delete' => 'Import gelöscht',
    'import_rescan' => 'Import neu eingelesen', 'auto_save' => 'Automatik geändert', 'mail_tpl_save' => 'Mailvorlage geändert', 'mail_test' => 'Testmail', 'kg_run' => 'Schritt ausgelöst',
    'system_update' => 'Update angestoßen', 'dl_resend' => 'Download-Link erneut gesendet', 'child_card' => 'Karte nachträglich erstellt', 'child_absent' => '„War nicht da“ geändert', 'dl_extend' => 'Download-Link verlängert', 'calc_save' => 'Preiskalkulation geändert', 'calc_exp' => 'Erfahrungswerte geändert', 'final_done' => 'Fertige Dateien im Browser hochgeladen',
    'job_new' => 'Auftrag angelegt', 'job_save' => 'Auftrag geändert', 'job_client_save' => 'Auftragskunde geändert', 'job_client_delete' => 'Auftragskunde gelöscht',
    'job_set_save' => 'Set geändert', 'job_set_delete' => 'Set gelöscht', 'job_photo' => 'Auftragsbild geändert', 'job_focus' => 'Titelbild-Ausschnitt geändert', 'job_mail' => 'Mail an Auftragskunde',
    'job_reopen' => 'Auswahl wieder geöffnet', 'job_lock' => 'Auswahl abgeschlossen', 'job_final_delete' => 'Fertige Datei gelöscht', 'job_finals_until' => 'Download-Frist geändert',
    'job_delete_plan' => 'Löschen geplant', 'job_delete_cancel' => 'Löschen abgebrochen', 'job_delete_now' => 'Auftrag sofort gelöscht', 'job_remove' => 'Auftrag entfernt', 'job_mails_save' => 'Mailtexte Aufträge geändert',
    'export_lab' => 'Stückliste exportiert', 'export_edit' => 'Bearbeitungsliste exportiert', 'pdf' => 'PDF erstellt', 'child_info' => 'Auskunft zu einem Kind erstellt',
];
$logSkip = ['order_status', 'order_mail', 'settings_save']; // protokollieren selbst genauer
if (isset(LOG_NAMES[$a]) && !in_array($a, $logSkip, true) && ($post || in_array($a, ['export_lab', 'export_edit', 'pdf', 'child_info'], true))) {
    $det = [];
    foreach (array_merge($_GET, $post ? $_POST : []) as $k => $v) {
        if (in_array($k, ['a', 'csrf', 'password', 'password2', 'old', 'new', 'new2', 'pdftoken', 'api_key'], true) || is_array($v)) {
            continue;
        }
        $det[] = $k . '=' . mb_substr((string)$v, 0, 60);
    }
    $logId = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
    admin_log(LOG_NAMES[$a], $logId ? $a . ':' . $logId : $a, implode(', ', $det));
}

function kg_or_404(int $id): array
{
    $kg = row('SELECT * FROM kindergartens WHERE id = ?', [$id]);
    if (!$kg) {
        http_response_code(404);
        exit('Kindergarten nicht gefunden');
    }
    return $kg;
}

function json_out($data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function find_or_create_group(int $kgId, string $name, ?int $fromGroup = null): ?int
{
    $name = trim($name);
    if ($name === '') {
        return null;
    }
    $g = row('SELECT id FROM groups_ WHERE kg_id = ? AND lower(name) = lower(?)', [$kgId, $name]);
    if ($g) {
        return (int)$g['id'];
    }
    q('INSERT INTO groups_ (kg_id, name, code) VALUES (?, ?, ?)', [$kgId, $name, gen_code()]);
    $gid = (int)db()->lastInsertId();
    copy_packages($gid, $fromGroup);
    return $gid;
}

/**
 * Sprechender Dateiname für ein PDF (2.10.1): was genau drin ist (Gruppe, Kind, Format …) und für welchen Kunden,
 * damit nicht mehr alle Downloads „QR-Karten Kunde.pdf“ heißen.
 */
function pdf_filename(string $of, int $id, array $qs): string
{
    $kgId = $id;
    $parts = [];
    $grp = fn($gid) => (string)val('SELECT name FROM groups_ WHERE id = ?', [(int)$gid]);
    switch ($of) {
        case 'cards':
            if (!empty($qs['special'])) {
                $parts[] = 'Gruppen- und Pause-Karten';
            } elseif (!empty($qs['child'])) {
                $c = row('SELECT * FROM children WHERE id = ?', [(int)$qs['child']]);
                $parts[] = 'QR-Karte ' . ($c ? (card_unclaimed($c) ? fmt_code((string)$c['code']) : child_name($c)) : '');
            } elseif (!empty($qs['batch'])) {
                $b = row('SELECT * FROM card_batches WHERE id = ?', [(int)$qs['batch']]);
                $parts[] = 'QR-Karten Druckbogen ' . (int)$qs['batch'] . ($b && $b['group_id'] ? ' ' . $grp($b['group_id']) : '');
            } elseif (!empty($qs['preview'])) {
                $parts[] = 'Karten-Vorschau ' . $grp($qs['preview']);
            } else {
                $parts[] = !empty($qs['named']) ? 'Namenskarten' : (!empty($qs['shoot']) ? 'QR-Karten Shooting-Liste' : 'QR-Karten');
                $parts[] = !empty($qs['group']) ? 'Gruppe ' . $grp($qs['group']) : 'alle Gruppen';
            }
            if (!empty($qs['size'])) {
                $parts[] = strtoupper(preg_replace('/[^a-z0-9]/i', '', (string)$qs['size']));
            }
            break;
        case 'print_orders':
            $parts[] = ($qs['mode'] ?? 'list') === 'slips' ? 'Kuvert-Zettel' . (($qs['size'] ?? '') === 'a4' ? ' A4' : '') : 'Kassaliste';
            break;
        case 'positions':
            $parts[] = 'Bestellpositionen' . (['foto' => ' je Foto', 'produkt' => ' je Produkt', 'kind' => ' je Kind'][$qs['view'] ?? ''] ?? '');
            break;
        case 'child_info':
            $c = row('SELECT * FROM children WHERE id = ?', [$id]);
            $kgId = (int)($c['kg_id'] ?? 0);
            $parts[] = 'Auskunft ' . ($c ? child_name($c) : '');
            break;
        case 'lab_sort':
            $b = row('SELECT * FROM lab_batches WHERE id = ?', [$id]);
            $kgId = (int)($b['kg_id'] ?? 0);
            $parts[] = 'Sortierliste' . ($b ? ' ' . basename((string)$b['dir']) : '');
            break;
        default:
            $parts[] = ['print_shoot' => 'Shooting-Liste', 'print_compare' => 'Abgleichsliste', 'reg_poster' => 'Elternzettel', 'print_parts' => 'Fotoliste'][$of] ?? 'PicSelect';
            if (!empty($qs['group'])) {
                $parts[] = 'Gruppe ' . $grp($qs['group']);
            }
    }
    $kgName = $kgId ? (string)val('SELECT name FROM kindergartens WHERE id = ?', [$kgId]) : '';
    if ($kgName !== '') {
        $parts[] = $kgName;
    }
    $parts[] = date('Y-m-d');
    $fn = implode(' – ', array_filter(array_map('trim', $parts), fn($p) => $p !== ''));
    return trim((string)preg_replace('/[\/\\:*?"<>|]+/u', '', $fn)) . '.pdf';
}

function kg_tab(int $id, string $tab, string $extra = ''): void
{
    redirect('admin.php?a=kg&id=' . $id . '&tab=' . $tab . $extra);
}

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);

if (($n0 = (int)setting('notice_extra0', '0')) > 0 && $_SERVER['REQUEST_METHOD'] === 'GET') { // einmaliger Hinweis nach dem Update auf 2.10
    flash($n0 . ($n0 === 1 ? ' Paket hatte' : ' Pakete hatten') . ' beim Datei-Upgrade einen Überhang-Preis von 0,00 €. Das gilt jetzt als „leer“: es zählt der normale Preis der Datei. Bitte bei Bedarf unter Gruppen & Pakete bzw. Vorlagen einen Überhang-Preis eintragen.', 'warn');
    q("DELETE FROM settings WHERE k = 'notice_extra0'");
}

// ---- Aufträge (2.12): eigener Bereich, eigene Datei ----
if (str_starts_with($a, 'job')) {
    require __DIR__ . '/app/admin_jobs.php';
    jobs_admin_route($a, $id, $post);
    exit;
}

switch ($a) {

// ---- Kindergärten ------------------------------------------------------------
case 'dash':
    view_dashboard();
    break;

case 'kg_new':
    if ($post) {
        $name = trim($_POST['name'] ?? '');
        if ($name === '') {
            flash('Name fehlt.', 'err');
            redirect('admin.php');
        }
        $kind = in_array($_POST['kind'] ?? '', CUSTOMER_KINDS, true) ? $_POST['kind'] : 'Kindergarten';
        $sd = ($_POST['shoot_date'] ?? '') ?: null;
        $sdt = ($_POST['shoot_date_to'] ?? '') ?: null;
        db()->beginTransaction();
        $setId = (int)($_POST['set_id'] ?? 0);
        $setId = $setId && val('SELECT 1 FROM template_sets WHERE id = ?', [$setId]) ? $setId : set_for_kind($kind);
        q('INSERT INTO kindergartens (name, kind, shoot_date, shoot_date_to, order_deadline, set_id) VALUES (?, ?, ?, ?, ?, ?)',
            [$name, $kind, $sd, $sdt && $sd && $sdt > $sd ? $sdt : null, ($_POST['order_deadline'] ?? '') ?: null, $setId]);
        $nid = (int)db()->lastInsertId();
        // Assistent: Gruppen mit Kinderzahl („Igel: 22“), auf Wunsch gleich Karten ohne Paket
        $made = [];
        $reserve = max(0, min(20, (int)($_POST['reserve'] ?? 2)));
        foreach (preg_split('/\R/', (string)($_POST['groups'] ?? '')) as $line) {
            if (!preg_match('/^\s*(.+?)\s*(?:[:;,\t]|\s-\s|\s)\s*(\d{1,3})\s*$/u', $line, $m) && !preg_match('/^\s*(.+?)\s*$/u', $line, $m)) {
                continue;
            }
            $gname = trim($m[1]);
            if ($gname === '') {
                continue;
            }
            $cnt = isset($m[2]) ? (int)$m[2] : null;
            $gid = find_or_create_group($nid, $gname, null);
            if ($cnt !== null) {
                q('UPDATE groups_ SET expected = ? WHERE id = ?', [$cnt, $gid]);
            }
            $nCards = $cnt !== null && isset($_POST['make_cards']) ? $cnt + $reserve : 0;
            if ($nCards > 0) {
                q('INSERT INTO card_batches (kg_id, group_id, n, summary) VALUES (?, ?, ?, ?)', [$nid, $gid, $nCards, $nCards . '× ohne Paket']);
                $bid = (int)db()->lastInsertId();
                for ($i = 0; $i < $nCards; $i++) {
                    q("INSERT INTO children (kg_id, group_id, code, card_type, batch_id) VALUES (?, ?, ?, 'anon', ?)", [$nid, $gid, gen_code(), $bid]);
                }
            }
            $made[] = $gname . ($cnt !== null ? " ($cnt)" : '');
        }
        db()->commit();
        flash($made ? 'Auftrag angelegt mit ' . count($made) . ' Gruppen: ' . implode(', ', $made) . '. Prüfe jetzt die Pakete der Gruppen.' : 'Auftrag angelegt. Leg jetzt die Gruppen an.');
        kg_tab($nid, 'groups');
    }
    redirect('admin.php');

case 'kg':
    view_kg(kg_or_404($id), $_GET['tab'] ?? 'overview');
    break;

case 'kg_save':
    $old = kg_or_404($id);
    $sdt = ($_POST['shoot_date_to'] ?? '') ?: null;
    if (($sid = (int)($_POST['set_id'] ?? 0)) && val('SELECT 1 FROM template_sets WHERE id = ?', [$sid])) {
        q('UPDATE kindergartens SET set_id = ? WHERE id = ?', [$sid, $id]);
    }
    q('UPDATE kindergartens SET is_test = ? WHERE id = ?', [isset($_POST['is_test']) ? 1 : 0, $id]);
    if (isset($_POST['is_test'])) {
        q('DELETE FROM calc_experience WHERE source_kg = ?', [$id]); // Testkunde: keine Erfahrung
    }
    q('UPDATE kindergartens SET name = ?, kind = ?, shoot_date = ?, shoot_date_to = ?, order_deadline = ?, active = ?, notes = ? WHERE id = ?', [
        trim($_POST['name'] ?? '') ?: 'Ohne Namen',
        in_array($_POST['kind'] ?? '', CUSTOMER_KINDS, true) ? $_POST['kind'] : 'Kindergarten',
        $_POST['shoot_date'] ?: null,
        $sdt && $_POST['shoot_date'] && $sdt > $_POST['shoot_date'] ? $sdt : null,
        $_POST['order_deadline'] ?: null,
        isset($_POST['active']) ? 1 : 0,
        trim($_POST['notes'] ?? ''),
        $id,
    ]);
    if (($old['order_deadline'] ?? '') !== ($_POST['order_deadline'] ?? '')) {
        q('UPDATE kindergartens SET closed_at = NULL WHERE id = ?', [$id]); // neuer Bestellschluss: Abschluss wieder offen
    }
    flash('Gespeichert.');
    redirect('admin.php?a=kg&id=' . $id);

case 'kg_delete':
    kg_or_404($id);
    if (($_POST['confirm'] ?? '') !== 'LÖSCHEN') {
        flash('Zum Löschen bitte LÖSCHEN eintippen.', 'err');
        redirect('admin.php?a=kg&id=' . $id);
    }
    if (!empty(($kgDel = kg_or_404($id))['closed_at'])) {
        calc_experience_record($kgDel); // 2.13: Erfahrung (nur Quoten und Preise) bleibt, auch wenn der Kunde gelöscht wird
    }
    q('UPDATE calc_experience SET source_kg = NULL WHERE source_kg = ?', [$id]);
    foreach (rows('SELECT * FROM photos WHERE kg_id = ?', [$id]) as $p) {
        delete_photo_files($p);
    }
    @rmdir(MEDIA_DIR . '/photos/' . $id);
    q('DELETE FROM kindergartens WHERE id = ?', [$id]);
    foreach (glob(MEDIA_DIR . '/finals/' . $id . '/*') ?: [] as $f) {
        @unlink($f);
    }
    @rmdir(MEDIA_DIR . '/finals/' . $id);
    // Zuschnitte und Labor-Ordner auf dem Server (der Labor-Ordner im Austausch-Ordner bleibt, wie die anderen Austausch-Ordner)
    foreach (glob(MEDIA_DIR . '/crops/' . $id . '/*') ?: [] as $f) {
        @unlink($f);
    }
    @rmdir(MEDIA_DIR . '/crops/' . $id);
    foreach (rows('SELECT dir FROM lab_batches WHERE kg_id = ?', [$id]) as $lb) {
        if (str_starts_with($lb['dir'], MEDIA_DIR . '/labor/')) {
            foreach (array_reverse(list_files($lb['dir'])) as $f) {
                @unlink($f);
            }
            foreach (glob($lb['dir'] . '/*', GLOB_ONLYDIR) ?: [] as $d) {
                @rmdir($d);
            }
            @rmdir($lb['dir']);
        }
    }
    q('DELETE FROM crop_files WHERE kg_id = ?', [$id]);
    q('DELETE FROM lab_batch_items WHERE batch_id IN (SELECT id FROM lab_batches WHERE kg_id = ?)', [$id]);
    q('DELETE FROM lab_batches WHERE kg_id = ?', [$id]);
    q('DELETE FROM settings WHERE k = ?', ['crop_issues_' . $id]);
    flash('Kunde inkl. aller Fotos und Bestellungen gelöscht. Die Ordner im Austausch-Ordner bitte bei Bedarf selbst löschen.');
    redirect('admin.php');

// ---- Gruppen & Kinder ----------------------------------------------------------
case 'group_add':
    kg_or_404($id);
    $name = trim($_POST['name'] ?? '');
    if ($name === '') {
        flash('Bitte einen Namen für die Gruppe eingeben.', 'err');
    } elseif (val('SELECT 1 FROM groups_ WHERE kg_id = ? AND lower(name) = lower(?)', [$id, $name])) {
        flash('Die Gruppe „' . $name . '“ gibt es bei diesem Kunden schon.', 'warn');
    } else {
        $from = (int)($_POST['from_group'] ?? 0) ?: null;
        $gid = find_or_create_group($id, $name, $from);
        flash('Gruppe „' . $name . '“ angelegt, mit ' . (int)val('SELECT COUNT(*) FROM packages WHERE group_id = ?', [$gid]) . ' Paketen.');
    }
    kg_tab($id, 'groups');

case 'group_rename':
    $g = row('SELECT * FROM groups_ WHERE id = ?', [(int)$_POST['group_id']]);
    if ($g && trim($_POST['name'] ?? '') !== '') {
        q('UPDATE groups_ SET name = ? WHERE id = ?', [trim($_POST['name']), $g['id']]);
    }
    kg_tab((int)($g['kg_id'] ?? 0), 'groups');

case 'group_delete':
    $g = row('SELECT * FROM groups_ WHERE id = ?', [(int)$_POST['group_id']]);
    if ($g && val('SELECT 1 FROM children WHERE group_id = ?', [$g['id']])) {
        flash('Die Gruppe hat schon Kinder bzw. Karten und kann nicht gelöscht werden.', 'err');
    } elseif ($g) {
        foreach (rows('SELECT * FROM photos WHERE group_id = ?', [$g['id']]) as $p) {
            delete_photo_files($p);
        }
        q('DELETE FROM groups_ WHERE id = ?', [$g['id']]);
        flash('Gruppe „' . $g['name'] . '“ entfernt.');
    }
    kg_tab((int)($g['kg_id'] ?? 0), 'groups');

case 'children_add':
    kg_or_404($id);
    $n = 0;
    $unknown = [];
    $lines = preg_split('/\r\n|\r|\n/', (string)($_POST['csv'] ?? ''));
    db()->beginTransaction();
    foreach ($lines as $line) {
        if (trim($line) === '') {
            continue;
        }
        $parts = array_map('trim', preg_split('/[;\t,]/', $line));
        if (count($parts) === 1) {
            $parts = [$_POST['default_group'] ?? '', $parts[0], ''];
        } elseif (count($parts) === 2) {
            $parts = [$_POST['default_group'] ?? '', $parts[0], $parts[1]];
        }
        [$grp, $fn, $ln, $pkgName] = [$parts[0], $parts[1] ?? '', $parts[2] ?? '', $parts[3] ?? ''];
        if (mb_strtolower($fn) === 'vorname') {
            continue; // Kopfzeile
        }
        $gid = find_or_create_group($id, $grp);
        $pkgId = match_package($pkgName, $gid); // Paket laut Fragebogen
        if ($pkgName !== '' && !$pkgId) {
            $unknown[$pkgName] = true;
        }
        q('INSERT INTO children (kg_id, group_id, first_name, last_name, code, package_id, package_chosen_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$id, $gid, $fn, $ln, gen_code(), $pkgId, $pkgId ? gmdate('Y-m-d H:i:s') : null]);
        $n++;
    }
    db()->commit();
    flash("$n Kinder angelegt.");
    if (!empty($unknown)) {
        flash('Paket nicht erkannt: ' . implode(', ', array_keys($unknown)) . ' – bitte bei diesen Kindern von Hand setzen.', 'warn');
    }
    redirect('admin.php?a=kg&tab=children&id=' . $id);

case 'child':
    $c = row('SELECT * FROM children WHERE id = ?', [$id]);
    if (!$c) {
        exit('Kind nicht gefunden');
    }
    view_child($c, kg_or_404((int)$c['kg_id']));
    break;

case 'child_save':
    $c = row('SELECT * FROM children WHERE id = ?', [$id]);
    if ($c) {
        q('UPDATE children SET first_name = ?, last_name = ? WHERE id = ?', [
            trim($_POST['first_name'] ?? ''), trim($_POST['last_name'] ?? ''), $id,
        ]);
        flash('Gespeichert.');
    }
    redirect('admin.php?a=child&id=' . $id);

case 'child_group': // Kind in eine andere Gruppe verschieben (z. B. falsch angemeldet)
    $c = row('SELECT * FROM children WHERE id = ?', [$id]);
    $toList = ($_POST['back'] ?? '') === 'list';
    if ($c) {
        $gid = (int)($_POST['group_id'] ?? 0);
        $g = $gid ? row('SELECT * FROM groups_ WHERE id = ? AND kg_id = ?', [$gid, $c['kg_id']]) : null;
        if ($gid && !$g) {
            flash('Diese Gruppe gibt es bei diesem Kunden nicht.', 'err');
        } elseif ((int)$c['group_id'] !== $gid) {
            $msg = 'Verschoben nach ' . ($g ? $g['name'] : '„ohne Gruppe“') . '.';
            $ordered = child_ordered_package($id);
            $newPk = null;
            if ($c['package_id']) {
                $old = row('SELECT * FROM packages WHERE id = ?', [$c['package_id']]);
                $newPk = $old && $g ? val('SELECT id FROM packages WHERE group_id = ? AND lower(name) = lower(?) ORDER BY active DESC, id LIMIT 1', [$gid, $old['name']]) : null;
                if ($newPk) {
                    $msg .= ' Paket „' . $old['name'] . '“ der neuen Gruppe übernommen.';
                } elseif ($ordered === null) {
                    $msg .= ' Die neue Gruppe hat kein Paket „' . ($old['name'] ?? '') . '“ – die Eltern wählen das Paket neu.';
                } else {
                    $newPk = (int)$c['package_id']; // schon bestellt: Bestellung bleibt unverändert
                    $msg .= ' Die Bestellung bleibt unverändert.';
                }
            }
            q('UPDATE children SET group_id = ?, package_id = ?, reg_package_id = ?, package_chosen_at = CASE WHEN ? IS NULL THEN NULL ELSE package_chosen_at END WHERE id = ?',
                [$gid ?: null, $newPk ? (int)$newPk : null, $newPk ? (int)$newPk : null, $newPk, $id]);
            flash(child_name($c) . ': ' . $msg);
        }
    }
    redirect($toList && $c ? 'admin.php?a=kg&tab=children&id=' . $c['kg_id'] : 'admin.php?a=child&id=' . $id);

case 'child_package':
    // Paketwahl korrigieren oder zurücksetzen (z. B. wenn sich Eltern verklickt haben)
    $c = row('SELECT * FROM children WHERE id = ?', [$id]);
    if ($c) {
        $pk = (int)($_POST['package_id'] ?? 0);
        if ($pk && !val('SELECT 1 FROM packages WHERE id = ? AND IFNULL(group_id, 0) = CAST(? AS INTEGER)', [$pk, (int)$c['group_id']])) {
            $pk = 0;
        }
        $none = ($_POST['package_id'] ?? '') === 'none';
        q('UPDATE children SET package_id = ?, reg_package_id = ?, package_chosen_at = ?, no_order = ? WHERE id = ?', [$pk ?: null, $pk ?: null, $pk ? gmdate('Y-m-d H:i:s') : null, $none ? 1 : 0, $id]);
        flash($none ? 'Keine Bestellung eingetragen: Das Kind ist nur beim Gruppenfoto dabei.' : ($pk ? 'Paketwahl geändert.' : 'Paketwahl zurückgesetzt – die Eltern können neu wählen.'));
    }
    redirect('admin.php?a=child&id=' . $id);

case 'child_merge': // Fotos einer (anonymen) Karte einem angemeldeten Kind zuordnen, Karte entfernen
    $c = row('SELECT * FROM children WHERE id = ?', [$id]);
    $t = $c ? row('SELECT * FROM children WHERE id = ? AND kg_id = ?', [(int)($_POST['target'] ?? 0), $c['kg_id']]) : null;
    if (!$c || !$t || !card_unclaimed($c) || val('SELECT 1 FROM orders WHERE child_id = ?', [$id])) {
        flash('Zuordnen nicht möglich.', 'err');
        redirect('admin.php?a=child&id=' . $id);
    }
    db()->beginTransaction();
    q('UPDATE photos SET child_id = ? WHERE child_id = ?', [$t['id'], $id]);
    q('INSERT OR IGNORE INTO favorites (child_id, photo_id) SELECT ?, photo_id FROM favorites WHERE child_id = ?', [$t['id'], $id]);
    if (!$t['package_id'] && $c['package_id']) {
        q('UPDATE children SET package_id = ?, reg_package_id = ?, package_chosen_at = CURRENT_TIMESTAMP WHERE id = ?', [$c['package_id'], $c['reg_package_id'] ?? $c['package_id'], $t['id']]);
    }
    if (!$t['group_id'] && $c['group_id']) {
        q('UPDATE children SET group_id = ? WHERE id = ?', [$c['group_id'], $t['id']]);
    }
    q('DELETE FROM favorites WHERE child_id = ?', [$id]);
    q('DELETE FROM reminders WHERE child_id = ?', [$id]);
    q('DELETE FROM children WHERE id = ?', [$id]);
    db()->commit();
    flash('Fotos zugeordnet zu ' . child_name($t) . '. Die Karte ' . fmt_code($c['code']) . ' ist entfernt.');
    redirect('admin.php?a=child&id=' . $t['id']);

case 'child_info': // Auskunft nach Art. 15 DSGVO
    $c = row('SELECT * FROM children WHERE id = ?', [$id]);
    if (!$c) {
        redirect('admin.php');
    }
    view_child_info($c);
    exit;

case 'child_revoke_clear': // Vermerk „Einwilligung widerrufen“ aufheben (z. B. versehentlich)
    q('UPDATE children SET revoked_at = NULL, revoked_note = NULL WHERE id = ?', [$id]);
    flash('Vermerk „Einwilligung widerrufen“ aufgehoben.');
    redirect('admin.php?a=child&id=' . $id);

case 'child_purge': // vollständig löschen (Art. 17 DSGVO); Bestellungen bleiben wegen der Aufbewahrungspflicht, ohne Verbindung zum Kind
    $c = row('SELECT * FROM children WHERE id = ?', [$id]);
    if (!$c || ($_POST['confirm'] ?? '') !== 'LÖSCHEN') {
        flash('Zum Löschen bitte LÖSCHEN eintippen.', 'err');
        redirect('admin.php?a=child&id=' . $id);
    }
    db()->beginTransaction();
    foreach (rows('SELECT * FROM photos WHERE child_id = ?', [$id]) as $p) {
        delete_photo_files($p);
    }
    q('DELETE FROM photos WHERE child_id = ?', [$id]);
    q('DELETE FROM favorites WHERE child_id = ?', [$id]);
    q('DELETE FROM reminders WHERE child_id = ?', [$id]);
    q("DELETE FROM mail_log WHERE ref = ?", ['child:' . $id]);
    q('UPDATE orders SET child_id = NULL WHERE child_id = ?', [$id]);
    q('DELETE FROM children WHERE id = ?', [$id]);
    db()->commit();
    flash('Alle Daten des Kindes sind gelöscht. Bestellungen bleiben wegen der Aufbewahrungspflicht (7 Jahre) ohne Verbindung zum Kind erhalten.');
    redirect('admin.php?a=kg&tab=children&id=' . $c['kg_id']);

case 'log':
    view_admin_log();
    break;

case 'child_delete':
    $c = row('SELECT * FROM children WHERE id = ?', [$id]);
    if ($c) {
        foreach (rows('SELECT * FROM photos WHERE child_id = ?', [$id]) as $p) {
            delete_photo_files($p);
        }
        q('DELETE FROM children WHERE id = ?', [$id]);
        flash('Kind und zugehörige Fotos gelöscht.');
    }
    redirect('admin.php?a=kg&tab=children&id=' . ($c['kg_id'] ?? 0));

// ---- Online-Fragebogen ---------------------------------------------------------
case 'kg_reg_save':
    $kg = kg_or_404($id);
    kg_reg_code($kg);
    q('UPDATE kindergartens SET reg_open = ?, reg_deadline = ? WHERE id = ?', [isset($_POST['reg_open']) ? 1 : 0, $_POST['reg_deadline'] ?: null, $id]);
    flash(isset($_POST['reg_open']) ? 'Anmeldung ist geöffnet.' : 'Anmeldung ist geschlossen.');
    redirect('admin.php?a=kg&tab=reg&id=' . $id);

case 'reg_poster':
    view_reg_poster(kg_or_404($id));
    break;

case 'print_shoot':
    view_print_shoot(kg_or_404($id));
    break;

case 'print_compare':
    view_print_compare(kg_or_404($id));
    break;

case 'expected_save':
    $kg = kg_or_404($id);
    $num = fn($v) => ($v === '' || $v === null) ? null : max(0, min(9999, (int)$v));
    foreach ((array)($_POST['expected'] ?? []) as $gid => $v) {
        q('UPDATE groups_ SET expected = ? WHERE id = ? AND kg_id = ?', [$num(trim((string)$v)), (int)$gid, $id]);
    }
    if (array_key_exists('kg_expected', $_POST)) {
        q('UPDATE kindergartens SET expected = ? WHERE id = ?', [$num(trim((string)$_POST['kg_expected'])), $id]);
    }
    flash('Anzahl gespeichert.');
    redirect('admin.php?a=kg&id=' . $id . '#stand');

// ---- QR-Karten ---------------------------------------------------------------
case 'child_absent': // Stand „war nicht da“ setzen oder aufheben
    $c = row('SELECT * FROM children WHERE id = ?', [$id]);
    if ($c && $post) {
        $on = !empty($_POST['on']);
        q('UPDATE children SET group_absent = ? WHERE id = ?', [$on ? 1 : 0, $id]);
        if ($on) {
            absent_mail($id);
        }
        flash($on ? 'Als „war nicht da“ vermerkt: keine Bestellung, keine Erinnerung, zählt nicht in der Statistik.' : '„War nicht da“ aufgehoben.');
    }
    redirect('admin.php?a=child&id=' . $id);

case 'child_card': // Karte nachträglich erstellen (Keine Bestellung / nur Gruppenfoto)
    $c = row('SELECT * FROM children WHERE id = ?', [$id]);
    if ($c && $post) {
        q('UPDATE children SET card_forced = 1 WHERE id = ?', [$id]);
        flash('Karte erstellt. Du kannst sie jetzt drucken; die Eltern können damit selbst bestellen.');
    }
    redirect('admin.php?a=child&id=' . $id);

case 'cards':
    view_cards(kg_or_404($id));
    break;

case 'cards_create': // Karten ohne Namen je Paket für eine Gruppe
    $kg = kg_or_404($id);
    $g = row('SELECT * FROM groups_ WHERE id = ? AND kg_id = ?', [(int)($_POST['group_id'] ?? 0), $id]);
    if (!$g) {
        kg_tab($id, 'cards');
    }
    $made = [];
    db()->beginTransaction();
    q('INSERT INTO card_batches (kg_id, group_id) VALUES (?, ?)', [$id, $g['id']]);
    $bid = (int)db()->lastInsertId();
    foreach ((array)($_POST['n'] ?? []) as $pkId => $n) {
        $n = max(0, min(200, (int)$n));
        if ((int)$pkId === 0 && $n) { // Karten ohne Paket: das Paket kommt beim Eintragen bzw. von dir
            for ($i = 0; $i < $n; $i++) {
                q("INSERT INTO children (kg_id, group_id, code, card_type, batch_id) VALUES (?, ?, ?, 'anon', ?)", [$id, $g['id'], gen_code(), $bid]);
            }
            $made[] = $n . '× ohne Paket';
            continue;
        }
        $pk = row('SELECT * FROM packages WHERE id = ? AND group_id = ?', [(int)$pkId, $g['id']]);
        if (!$pk || !$n) {
            continue;
        }
        for ($i = 0; $i < $n; $i++) {
            q("INSERT INTO children (kg_id, group_id, code, card_type, package_id, package_chosen_at, batch_id) VALUES (?, ?, ?, 'anon', ?, CURRENT_TIMESTAMP, ?)",
                [$id, $g['id'], gen_code(), $pk['id'], $bid]);
        }
        $made[] = $n . '× ' . $pk['name'];
    }
    if (!$made) {
        db()->rollBack();
        flash('Bitte bei mindestens einem Paket eine Anzahl eintragen.', 'warn');
        kg_tab($id, 'cards', '&g=' . $g['id']);
    }
    $total = array_sum(array_map('intval', $made));
    q('UPDATE card_batches SET n = ?, summary = ? WHERE id = ?', [$total, implode(', ', $made), $bid]);
    db()->commit();
    flash($total . ' Karten für ' . $g['name'] . ' erzeugt. Jede hat einen eigenen Code.');
    kg_tab($id, 'cards', '&g=' . $g['id'] . '&batch=' . $bid . '#batches');

case 'card_cfg_save':
    $kg = kg_or_404($id);
    $cfg = kg_card_cfg($kg);
    foreach (['studio', 'intro', 'addr', 'pay', 'extra'] as $k) {
        $cfg[$k] = trim((string)($_POST[$k] ?? ''));
    }
    $cfg['show_kg'] = isset($_POST['show_kg']) ? 1 : 0;
    $cfg['name_line'] = isset($_POST['name_line']) ? 1 : 0;
    $cfg['size'] = ($_POST['size'] ?? '') === 'a7' ? 'a7' : 'a6';
    q('UPDATE kindergartens SET card_cfg = ? WHERE id = ?', [json_encode($cfg, JSON_UNESCAPED_UNICODE), $id]);
    if (!empty($_POST['deadline']) && $_POST['deadline'] !== ($kg['order_deadline'] ?? '')) {
        q('UPDATE kindergartens SET order_deadline = ?, closed_at = NULL WHERE id = ?', [$_POST['deadline'], $id]); // neuer Bestellschluss: Abschluss wieder offen
    }
    flash('Kartentext gespeichert.');
    kg_tab($id, 'cards', '&g=' . (int)($_POST['g'] ?? 0) . '#text');

// ---- Pakete je Gruppe ------------------------------------------------------------
case 'package':
    $pk = row('SELECT * FROM packages WHERE id = ?', [$id]);
    if (!$pk) {
        redirect('admin.php');
    }
    view_package($pk);
    break;

case 'package_new':
    $g = row('SELECT * FROM groups_ WHERE id = ?', [(int)($_POST['group_id'] ?? 0)]);
    if (!$g) {
        redirect('admin.php');
    }
    $p1318 = product_for_code('13x18');
    q("INSERT INTO packages (name, description, price_cents, n_photos, items, with_group, group_product_id, group_qty, portrait_items, group_items, sort, digital_price_cents, group_id)
        VALUES ('Neues Paket', '', 3900, 2, ?, 1, ?, 1, '', '', 9, 2900, ?)", [json_encode([['p' => $p1318, 'q' => 2]]), $p1318, $g['id']]);
    redirect('admin.php?a=package&id=' . (int)db()->lastInsertId());

// ---- Import ------------------------------------------------------------------
case 'final_upload': // fertig bearbeitete Datei im Browser hochladen (statt Austausch/Fertig über Syncthing)
    $kg = row('SELECT * FROM kindergartens WHERE id = ?', [$id]);
    if (!$kg || !$post) {
        json_out(['error' => 'Kunde fehlt'], 404);
    }
    $f = $_FILES['file'] ?? null;
    if (!$f || $f['error'] !== UPLOAD_ERR_OK) {
        json_out(['error' => 'Upload-Fehler ' . ($f['error'] ?? '?') . ($f && $f['error'] === UPLOAD_ERR_INI_SIZE ? ' (Datei zu groß, höchstens 64 MB)' : '')], 400);
    }
    $info = @getimagesize($f['tmp_name']);
    if (!$info || $info[2] !== IMAGETYPE_JPEG) {
        json_out(['error' => 'Keine JPEG-Datei'], 400);
    }
    // Liegt die Datei in einem Produkt-Ordner (z. B. „Abzug 13x18 SW/1234_SW.jpg“), ist sie ein Zuschnitt für dieses Produkt
    $upPath = (string)($_POST['path'] ?? '');
    if (class_exists('Normalizer')) {
        $upPath = (string)Normalizer::normalize($upPath, Normalizer::FORM_C); // Safari/macOS liefert Umlaute zerlegt (NFD)
    } else {
        $upPath = strtr($upPath, ["a\u{0308}" => 'ä', "o\u{0308}" => 'ö', "u\u{0308}" => 'ü', "A\u{0308}" => 'Ä', "O\u{0308}" => 'Ö', "U\u{0308}" => 'Ü']);
    }
    $dirs = array_values(array_filter(explode('/', str_replace('\\', '/', $upPath))));
    array_pop($dirs);
    if ($dirs) {
        $plan = crop_plan(positions($id));
        $productFolders = array_map(fn($p) => folder_key(folder_name($p['name'])), rows('SELECT name FROM products'));
        foreach (array_reverse($dirs) as $d) {
            if (is_file_folder($d)) {
                break;
            }
            $isPlan = (bool)array_filter(array_keys($plan), fn($k) => folder_key($k) === folder_key($d));
            if ($isPlan || in_array(folder_key($d), $productFolders, true)) {
                $err = crop_store($id, $d, $f['tmp_name'], basename(str_replace('\\', '/', (string)$f['name'])), time(), $plan, photos_by_base($id));
                json_out($err === '' ? ['ok' => true, 'matched' => 1, 'crop' => folder_canonical($d), 'ordered' => true, 'warn' => $GLOBALS['last_quality'] ?? []] : ['ok' => true, 'matched' => 0, 'crop' => $d, 'issue' => $err, 'folder' => str_starts_with($err, 'Ordner')]);
            }
        }
    }
    // Datei in einem Unterordner, der weder Datei-Download noch ein Produkt ist: melden statt still als Datei übernehmen
    $last = $dirs ? end($dirs) : '';
    if ($last !== '' && count($dirs) > 1 && !is_file_folder($last) && !preg_match('/_k\d+$/', $last)) { // oberster gewählter Ordner = Kundenordner
        json_out(['ok' => true, 'matched' => 0, 'folder' => true, 'issue' => 'Ordner „' . $last . '“ gehört zu keinem Produkt und ist nicht „' . FILE_FOLDER . '“ – Datei nicht übernommen']);
    }
    $base = mb_strtolower(pathinfo(basename(str_replace('\\', '/', (string)$f['name'])), PATHINFO_FILENAME));
    $all = rows('SELECT id, orig_name FROM photos WHERE kg_id = ?', [$id]);
    $find = fn(string $b) => array_values(array_filter($all, fn($p) => mb_strtolower(pathinfo($p['orig_name'], PATHINFO_FILENAME)) === $b));
    $matches = $find($base) ?: $find((string)preg_replace('/ \d+$/', '', $base)); // „Bild 1.jpg“ (Kopie aus dem Finder) notfalls wie „Bild.jpg“
    if (!$matches) {
        json_out(['ok' => true, 'matched' => 0]);
    }
    @mkdir(MEDIA_DIR . '/finals/' . $id, 0775, true);
    $n = 0;
    foreach ($matches as $p) {
        $dest = $id . '/' . $p['id'] . '.jpg';
        if (@copy($f['tmp_name'], MEDIA_DIR . '/finals/' . $dest)) {
            q('UPDATE photos SET final_file = ?, final_src_mtime = ?, final_at = CURRENT_TIMESTAMP WHERE id = ?', [$dest, time(), $p['id']]);
            $n++;
        }
    }
    $ordered = array_map('intval', array_column(ordered_photos($id), 'photo_id'));
    $fname = basename(str_replace('\\', '/', (string)$f['name']));
    $warn = quality_issues($f['tmp_name'], $fname, 'file');
    quality_note($id, 'file|' . mb_strtolower($fname), $warn);
    json_out(['ok' => true, 'matched' => $n, 'ordered' => (bool)array_intersect($ordered, array_column($matches, 'id')), 'warn' => $warn]);

case 'final_done': // nach dem Hochladen: Stand zurückmelden und fertige Download-Links verschicken
    $kg = kg_or_404($id);
    $st = finals_status($id);
    $sent = 0;
    if (setting('auto_deliver', '1') === '1') {
        $r = deliveries_run($kg);
        $sent = is_array($r) ? (int)($r['sent'] ?? 0) : (int)$r;
    }
    $cc = crop_check($id);
    $cs = [];
    foreach ($cc['folders'] as $f => $r) { // 2.10.1: je Zeile ein Stand für die Farbe (ok / fehlt / Seitenverhältnis)
        $cs[] = ['folder' => $f, 'have' => (int)$r['have'], 'need' => (int)$r['need'], 'missing' => array_slice($r['missing'], 0, 12), 'more' => max(0, count($r['missing']) - 12),
            'ratio' => array_slice($r['ratio_bad'], 0, 5), 'state' => $r['missing'] ? 'miss' : ($r['ratio_bad'] ? 'ratio' : 'ok')];
    }
    json_out(['ok' => true, 'done' => $st['done'], 'ordered' => $st['ordered'], 'missing' => array_slice($st['missing'], 0, 20), 'sent' => $sent, 'crops' => $cs]);

case 'upload':
    $kg = row('SELECT * FROM kindergartens WHERE id = ?', [$id]);
    if (!$kg) {
        json_out(['error' => 'Kindergarten fehlt'], 404);
    }
    // Ziel: ein Kind, eine Gruppe oder Geschwister („child:12+15“ – dasselbe Foto in jede Galerie)
    $parts = target_parts((string)($_POST['target'] ?? ''));
    foreach ($parts as [$type, $tid]) {
        if (!val($type === 'child' ? 'SELECT 1 FROM children WHERE id = ? AND kg_id = ?' : 'SELECT 1 FROM groups_ WHERE id = ? AND kg_id = ?', [$tid, $id])) {
            $parts = [];
        }
    }
    if (!$parts) {
        json_out(['error' => 'Ungültiges Ziel'], 400);
    }
    $orig = basename(str_replace('\\', '/', (string)($_POST['orig_name'] ?? 'bild.jpg')));
    $todo = [];
    foreach ($parts as [$type, $tid]) {
        $childId = $type === 'child' ? $tid : null;
        $groupId = $type === 'group' ? $tid : null;
        $dup = val('SELECT id FROM photos WHERE kg_id = ? AND orig_name = ? AND IFNULL(child_id, 0) = CAST(? AS INTEGER) AND IFNULL(group_id, 0) = CAST(? AS INTEGER)',
            [$id, $orig, $childId ?? 0, $groupId ?? 0]);
        if (!$dup) {
            $todo[] = [$childId, $groupId];
        }
    }
    if (!$todo) {
        json_out(['ok' => true, 'skipped' => true]);
    }
    $f = $_FILES['file'] ?? null;
    if (!$f || $f['error'] !== UPLOAD_ERR_OK) {
        json_out(['error' => 'Upload-Fehler ' . ($f['error'] ?? '?')], 400);
    }
    $info = @getimagesize($f['tmp_name']);
    if (!$info || $info[2] !== IMAGETYPE_JPEG) {
        json_out(['error' => 'Keine JPEG-Datei'], 400);
    }
    $dir = MEDIA_DIR . '/photos/' . $id;
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }
    $newIds = [];
    foreach ($todo as [$childId, $groupId]) {
        $file = $id . '/' . bin2hex(random_bytes(10)) . '.jpg';
        if (!@copy($f['tmp_name'], MEDIA_DIR . '/photos/' . $file)) {
            json_out(['error' => 'Speichern fehlgeschlagen'], 500);
        }
        q('INSERT INTO photos (kg_id, child_id, group_id, orig_name, file, width, height, sort) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$id, $childId, $groupId, $orig, $file, $info[0], $info[1], (int)($_POST['seq'] ?? 0)]);
        $newIds[] = (int)db()->lastInsertId();
        if ($childId) {
            q('UPDATE children SET group_absent = 0 WHERE id = ? AND group_absent = 1', [$childId]); // nachfotografiert
        }
    }
    json_out(['ok' => true, 'id' => $newIds[0], 'ids' => $newIds]);

// ---- Fotos verwalten ---------------------------------------------------------
case 'photos_action':
    $ids = array_map('intval', (array)($_POST['photo'] ?? []));
    $back = $_POST['back'] ?? 'admin.php';
    if (!$ids) {
        flash('Keine Fotos ausgewählt.', 'warn');
        redirect($back);
    }
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $sel = rows("SELECT * FROM photos WHERE id IN ($ph)", $ids);
    $do = $_POST['do'] ?? '';
    if ($do === 'delete') {
        foreach ($sel as $p) {
            delete_photo_files($p);
        }
        q("DELETE FROM photos WHERE id IN ($ph)", $ids);
        flash(count($sel) . ' Fotos gelöscht.');
    } elseif ($do === 'hide' || $do === 'show') {
        q("UPDATE photos SET hidden = ? WHERE id IN ($ph)", array_merge([$do === 'hide' ? 1 : 0], $ids));
        flash(count($sel) . ' Fotos ' . ($do === 'hide' ? 'ausgeblendet' : 'eingeblendet') . '.');
    } elseif ($do === 'move') {
        [$type, $tid] = array_pad(explode(':', (string)($_POST['target'] ?? '')), 2, '0');
        $tid = (int)$tid;
        if ($type === 'child') {
            q("UPDATE photos SET child_id = ?, group_id = NULL WHERE id IN ($ph)", array_merge([$tid], $ids));
        } elseif ($type === 'group') {
            q("UPDATE photos SET group_id = ?, child_id = NULL WHERE id IN ($ph)", array_merge([$tid], $ids));
        }
        flash(count($sel) . ' Fotos verschoben.');
    }
    redirect($back);

// ---- Bestellungen ------------------------------------------------------------
case 'handover': // 2.11: Übergabe am Handy mit QR-Scan
    $hc = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string)($_GET['c'] ?? '')));
    view_handover(kg_or_404($id), strlen($hc) === 8 ? $hc : '');
    break;

case 'order':
    $o = row('SELECT * FROM orders WHERE id = ?', [$id]);
    if (!$o) {
        exit('Bestellung nicht gefunden');
    }
    view_order($o);
    break;

case 'order_status':
    $ids = array_map('intval', (array)($_POST['order'] ?? [$id]));
    $st = $_POST['status'] ?? '';
    if (!empty($_GET['paid']) && $id) { // ein Klick „Als bezahlt markieren“
        $ids = [$id];
        $st = 'bezahlt';
    }
    if (isset(ORDER_STATUS[$st]) && $ids) {
        $ph = implode(',', array_fill(0, count($ids), '?'));
        q("UPDATE orders SET status = ?, paid_at = CASE WHEN ? IN ('bezahlt', 'in_produktion', 'ausgeliefert') AND paid_at IS NULL THEN CURRENT_TIMESTAMP ELSE paid_at END WHERE id IN ($ph)",
            array_merge([$st, $st], $ids));
        admin_log('Bestellstatus: ' . ORDER_STATUS[$st], 'order:' . implode(',', $ids));
        $msg = count($ids) . ' Bestellung(en): ' . ORDER_STATUS[$st];
        if (in_array($st, ['bezahlt', 'in_produktion', 'ausgeliefert'], true) && setting('auto_deliver', '1') === '1') {
            // bezahlt: Download-Links für fertige Dateien gleich verschicken
            $kgs = array_unique(array_map(fn($oid) => (int)val('SELECT kg_id FROM orders WHERE id = ?', [$oid]), $ids));
            $sent = 0;
            foreach ($kgs as $kgId) {
                $r = deliveries_run(row('SELECT * FROM kindergartens WHERE id = ?', [$kgId]));
                $sent += $r['sent'];
            }
            if ($sent) {
                $msg .= ' · ' . $sent . ' Download-Link(s) verschickt';
            }
        }
        flash($msg);
    }
    redirect($_POST['back'] ?? 'admin.php');

case 'dl_resend': // Download-Link (erneut) per Mail schicken
    $o = row('SELECT * FROM orders WHERE id = ?', [$id]);
    if ($o) {
        q('UPDATE deliveries SET sent_at = NULL WHERE order_id = ?', [$id]);
        $r = deliveries_run(row('SELECT * FROM kindergartens WHERE id = ?', [$o['kg_id']]));
        $d = delivery_for($id);
        flash($d && $d['sent_at'] ? 'Download-Link an ' . $o['email'] . ' verschickt.' : 'Konnte nicht verschickt werden (bezahlt? alle Dateien fertig? E-Mail gültig?).', $d && $d['sent_at'] ? 'ok' : 'warn');
    }
    redirect($_POST['back'] ?? 'admin.php');

case 'dl_extend': // Gültigkeit des Download-Links um 30 Tage verlängern (ab heute bzw. ab Ablauf, je nachdem, was später ist)
    $d = delivery_for($id);
    if ($d) {
        $base = max(time(), $d['expires_at'] ? strtotime($d['expires_at']) : 0);
        q('UPDATE deliveries SET expires_at = ? WHERE id = ?', [date('Y-m-d', strtotime('+30 days', $base)), $d['id']]);
        flash('Download-Link gültig bis ' . date_de(date('Y-m-d', strtotime('+30 days', $base))) . '.');
    }
    redirect($_POST['back'] ?? 'admin.php');

case 'order_note':
    q('UPDATE orders SET note = ? WHERE id = ?', [trim($_POST['note'] ?? ''), $id]);
    flash('Notiz gespeichert.');
    redirect('admin.php?a=order&id=' . $id);

case 'print_orders':
    view_print_orders(kg_or_404($id), $_GET['mode'] ?? 'list');
    break;

case 'export_lab':
    $kg = kg_or_404($id);
    $statuses = (array)($_GET['st'] ?? ['offen', 'bezahlt', 'in_produktion']);
    $statuses = array_values(array_intersect($statuses, array_keys(ORDER_STATUS)));
    if (!$statuses) {
        $statuses = ['offen', 'bezahlt', 'in_produktion'];
    }
    $ph = implode(',', array_fill(0, count($statuses), '?'));
    $items = lab_rows($id, $statuses);
    $clean = fn($s) => trim(str_replace([';', "\n", "\r", '"'], [',', ' ', ' ', ''], (string)$s));
    $fn = 'stueckliste_' . preg_replace('/[^A-Za-z0-9]+/', '_', $kg['name']) . '_' . date('Y-m-d') . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $fn . '"');
    echo "\xEF\xBB\xBF";
    echo "Bestellnr;Kindergarten;Gruppe;Kind;Code;Produkt;Laborcode;Menge;Datei;Status;Art\n";
    foreach ($items as $r) {
        echo implode(';', array_map($clean, [
            $r['order_no'], $kg['name'], $r['group_name'], trim($r['first_name'] . ' ' . $r['last_name']),
            $r['child_code'] ? fmt_code($r['child_code']) : '', implode(' + ', array_keys($r['names'])), $r['code'],
            $r['n'], $r['photo_orig_name'], $r['status'], implode('+', array_keys($r['kinds'])),
        ])) . "\n";
    }
    exit;

case 'ordered_photos': // seit 2.6 in den Bestellpositionen (Ansicht „je Foto“)
    redirect('admin.php?a=positions&id=' . $id . '&view=foto');

case 'positions': // Bestellpositionen: Foto × Produkt × Stück, mit Filter und drei Ansichten
    $kg = kg_or_404($id);
    if (($_GET['csv'] ?? '') === '1') {
        positions_csv($kg, $_GET);
    }
    view_positions($kg, $_GET);
    break;

case 'lab_sort': // Sortierliste einer Labor-Ausgabe zum Drucken
    $b = row('SELECT * FROM lab_batches WHERE id = ?', [$id]);
    $kg = $b ? kg_or_404((int)$b['kg_id']) : null;
    $f = $b ? $b['dir'] . '/sortierliste.csv' : '';
    if (!$b || !is_file($f)) {
        flash('Für diese Labor-Ausgabe gibt es keine Sortierliste (erst ab Version 2.8 erstellt).', 'warn');
        redirect('admin.php?a=kg&tab=orders&id=' . (int)($b['kg_id'] ?? 0));
    }
    view_lab_sort($kg, $b, $f);
    exit;

case 'edit_zip': // 2.11.1: Bearbeitungspaket als ZIP (ohne Syncthing): Listen, Stichwörter, LIESMICH
    $kg = kg_or_404($id);
    $tmp = MEDIA_DIR . '/tmp/bearb_' . $id . '_' . bin2hex(random_bytes(4));
    @mkdir($tmp, 0775, true);
    $r = export_edit($kg, $tmp);
    if (!$r['ok'] || !class_exists('ZipArchive')) {
        flash('Bearbeitungspaket konnte nicht erstellt werden.', 'err');
        redirect('admin.php?a=kg&tab=orders&id=' . $id . '#ablauf');
    }
    $zipPath = $tmp . '.zip';
    $z = new ZipArchive();
    $z->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    foreach (glob($tmp . '/*') as $f) {
        $z->addFile($f, kg_folder($kg) . '/' . basename($f));
    }
    $z->close();
    array_map('unlink', glob($tmp . '/*'));
    @rmdir($tmp);
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="PicSelect-Bearbeitung_' . preg_replace('/[^A-Za-z0-9_.-]+/', '_', kg_folder($kg)) . '_' . date('Y-m-d_Hi') . '.zip"');
    header('Content-Length: ' . filesize($zipPath));
    readfile($zipPath);
    @unlink($zipPath);
    exit;

case 'lab_zip': // Labor-Ordner als ZIP herunterladen
    $b = row('SELECT * FROM lab_batches WHERE id = ?', [$id]);
    $kg = $b ? kg_or_404((int)$b['kg_id']) : null;
    $zip = $b ? lab_zip($b, $kg) : null;
    if (!$zip) {
        flash('Die Labor-Ausgabe ist nicht mehr vorhanden.', 'err');
        redirect($kg ? 'admin.php?a=kg&tab=orders&id=' . $kg['id'] . '#ablauf' : 'admin.php');
    }
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9_.-]+/', '_', kg_folder($kg) . '_' . basename($b['dir'])) . '.zip"');
    header('Content-Length: ' . filesize($zip));
    readfile($zip);
    @unlink($zip);
    exit;

case 'order_mail': // Bestätigung ansehen (wie die Mail an die Eltern, deutsch) bzw. erneut senden
    $o = row('SELECT * FROM orders WHERE id = ?', [$id]);
    if (!$o) {
        redirect('admin.php');
    }
    if ($post) {
        $prev = lang_set($o['lang'] ?: 'de');
        [$subj, $html, $txt, $imgs] = order_mail_parts([$id]);
        lang_set($prev);
        $ok = $o['email'] && send_mail_html($o['email'], $subj, $txt, $html, $imgs, 'order', 'order:' . $id);
        admin_log('Bestätigung erneut gesendet', 'order:' . $id, $o['email']);
        flash($ok ? 'Bestätigung an ' . $o['email'] . ' gesendet.' : 'Senden nicht möglich (keine E-Mail-Adresse oder Mailversand aus).', $ok ? 'ok' : 'err');
        redirect('admin.php?a=order&id=' . $id);
    }
    lang_set('de');
    [$subj, $html] = order_mail_parts([$id]);
    echo preg_replace('/cid:ph(\d+)/', 'img.php?id=$1&s=a', str_replace('cid:logo', 'admin.php?a=logo', $html));
    exit;

case 'logo':
    if (is_file(DATA_DIR . '/logo.png')) {
        header('Content-Type: image/png');
        readfile(DATA_DIR . '/logo.png');
    }
    exit;

case 'print_parts': // seit 2.6 in den Bestellpositionen (Ansicht „je Produkt“, auch als PDF)
    if (isset($_GET['pdf_render']) || ($_GET['print'] ?? '') === '1') {
        view_print_parts(kg_or_404($id));
        break;
    }
    redirect('admin.php?a=positions&id=' . $id . '&view=produkt');

case 'wm_preview': // Vorschau des Wasserzeichens in den Einstellungen (2.12.2: Porträt oder Gruppenfoto, Werte live aus dem Formular)
    $group = ($_GET['scene'] ?? '') === 'gruppe';
    [$pw, $ph] = $group ? [600, 400] : [400, 600];
    $im = imagecreatetruecolor($pw, $ph);
    for ($y = 0; $y < $ph; $y++) {
        imageline($im, 0, $y, $pw - 1, $y, imagecolorallocate($im, 70 + (int)($y / 7), 110 + (int)($y / 9), 150 + (int)($y / 11)));
    }
    $skin = imagecolorallocate($im, 236, 196, 164);
    $shirt = imagecolorallocate($im, 200, 90, 110);
    if ($group) { // zwei Reihen Kinder
        foreach ([[90, 150], [210, 150], [330, 150], [450, 150], [150, 250], [270, 250], [390, 250], [510, 250]] as $i => [$x, $y]) {
            imagefilledellipse($im, $x, $y + 70, 90, 120, imagecolorallocate($im, 120 + $i * 15, 90, 150 - $i * 8));
            imagefilledellipse($im, $x, $y, 52, 60, $skin);
        }
    } else {
        imagefilledellipse($im, 200, 210, 150, 180, $skin);
        imagefilledellipse($im, 200, 610, 340, 380, $shirt);
    }
    $over = [];
    if (isset($_GET['live'])) {
        $over = ['style' => (string)($_GET['style'] ?? 'schrift'), 'opacity' => (int)($_GET['op'] ?? 37), 'size' => (int)($_GET['size'] ?? 35),
            'pos' => (string)($_GET['pos'] ?? 'unten'), 'hide' => ($_GET['hide'] ?? '0') === '1', 'text' => mb_substr(trim((string)($_GET['text'] ?? '')), 0, 60)];
    }
    $useCode = isset($_GET['live']) ? ($_GET['code'] ?? '0') === '1' : setting('watermark_code', '0') === '1';
    apply_watermark($im, $useCode ? 'ABCD-1234' : '', wm_config($over));
    header('Content-Type: image/jpeg');
    header('Cache-Control: no-store');
    imagejpeg($im, null, 85);
    exit;

case 'wm_logo': // aktuell gespeichertes Logo anzeigen
    $f = DATA_DIR . '/watermark.png';
    if (!is_file($f)) {
        http_response_code(404);
        exit;
    }
    header('Content-Type: image/png');
    header('Cache-Control: no-store');
    readfile($f);
    exit;

case 'pdf': // Druckansicht als PDF (headless Chromium im Container)
    $of = (string)($_GET['of'] ?? '');
    if (!in_array($of, PDF_ROUTES, true)) {
        redirect('admin.php');
    }
    $qs = $_GET;
    unset($qs['a'], $qs['of']);
    $printUrl = 'admin.php?' . http_build_query(['a' => $of] + $qs);
    $chrome = chromium_path();
    if (!$chrome) {
        flash('Für PDFs fehlt Chromium auf dem Server – bitte die Druckansicht verwenden („Drucken“ → „Als PDF sichern“).', 'warn');
        redirect($printUrl);
    }
    @mkdir(DATA_DIR . '/pdf-tokens', 0770, true);
    $tok = bin2hex(random_bytes(16));
    file_put_contents(DATA_DIR . '/pdf-tokens/' . $tok, json_encode(['admin' => (int)$_SESSION['admin_id']]));
    $tmp = sys_get_temp_dir() . '/ps-pdf-' . $tok;
    @mkdir($tmp, 0700, true);
    $url = 'http://127.0.0.1:' . (int)($_SERVER['SERVER_PORT'] ?? 8080) . '/' . $printUrl . '&pdftoken=' . $tok;
    $cmd = chromium_cmd($chrome, $tmp, $url);
    @set_time_limit(120);
    exec($cmd, $out, $rc);
    @unlink(DATA_DIR . '/pdf-tokens/' . $tok);
    if (!is_file($tmp . '/out.pdf') || filesize($tmp . '/out.pdf') < 500) {
        worker_log('PDF fehlgeschlagen (' . $of . '): ' . mb_substr(implode(' ', $out), -300), 'error');
        flash('PDF konnte nicht erstellt werden – bitte die Druckansicht verwenden.', 'err');
        redirect($printUrl);
    }
    $fn = pdf_filename($of, $id, $qs);
    $ascii = trim((string)preg_replace('/[^A-Za-z0-9 ._-]+/', '', strtr($fn, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'Ä' => 'Ae', 'Ö' => 'Oe', 'Ü' => 'Ue', 'ß' => 'ss', '×' => 'x', '–' => '-']))) ?: 'PicSelect.pdf';
    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($fn));
    header('Content-Length: ' . filesize($tmp . '/out.pdf'));
    readfile($tmp . '/out.pdf');
    exec('rm -rf ' . escapeshellarg($tmp));
    exit;

case 'export_edit':
    $kg = kg_or_404($id);
    $clean = fn($s) => trim(str_replace([';', "\n", "\r", '"'], [',', ' ', ' ', ''], (string)$s));
    $fn = 'bearbeitung_' . preg_replace('/[^A-Za-z0-9]+/', '_', $kg['name']) . '_' . date('Y-m-d') . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $fn . '"');
    echo "\xEF\xBB\xBF";
    echo "Gruppe;Kind;Code;Art;Datei;Verwendung;Bestellungen\n";
    foreach (ordered_photos($id) as $r) {
        echo implode(';', array_map($clean, [
            $r['group'], $r['child'], $r['code'], $r['is_group'] ? 'Gruppenfoto' : 'Portrait', $r['file'],
            implode(' | ', $r['uses']), implode(' ', $r['orders']),
        ])) . "\n";
    }
    exit;

// ---- Produkte ----------------------------------------------------------------
case 'products':
    view_products();
    break;

case 'product_save': // Name, Laborcode, Häkchen gelten für alle Sets; der Preis nur für das Set, in dem du gerade bist
    $set = (int)($_GET['set'] ?? 0) ?: default_set_id();
    $name = trim($_POST['name'] ?? '');
    $price = parse_money((string)($_POST['price'] ?? '0'));
    if ($name !== '' && ($iss = folder_name_issue($name))) {
        flash($iss, 'warn');
    }
    if ($name !== '' && print_codes(['lab_code' => (string)($_POST['lab_code'] ?? '')])) { // gleicher Ordnername bei einem anderen Produkt?
        foreach (rows('SELECT id, name, lab_code FROM products WHERE id <> ?', [$id]) as $o) {
            if (folder_key(folder_name($o['name'])) === folder_key(folder_name($name))) {
                flash('Achtung: „' . $o['name'] . '“ hat denselben Export-Ordner „' . folder_name($name) . '“. Bitte die Namen unterscheiden, sonst lassen sich die Zuschnitte nicht zuordnen.', 'warn');
            }
        }
    }
    if ($name !== '' && $id && ($old = (string)val('SELECT name FROM products WHERE id = ?', [$id])) !== '' && folder_key(folder_name($old)) !== folder_key(folder_name($name))) {
        $nOpen = (int)val("SELECT COUNT(DISTINCT o.id) FROM order_items oi JOIN orders o ON o.id = oi.order_id
            WHERE oi.crop_folder = ? AND o.status IN ('offen', 'bezahlt', 'in_produktion')", [folder_name($old)]);
        if ($nOpen) {
            flash('Hinweis: ' . n_de($nOpen, 'offene Bestellung behält', 'offene Bestellungen behalten') . ' den alten Namen. Zuschnitte dafür weiter in den Ordner „' . folder_name($old) . '“ legen, für neue Bestellungen in „' . folder_name($name) . '“.', 'warn');
        }
    }
    if ($name === '') {
        flash('Name fehlt.', 'err');
    } elseif ($id) {
        q('UPDATE products SET name=?, description=?, lab_code=?, active=?, group_ok=?, ratio=?, file_suffix=?, preview_bw=?, color_profile=? WHERE id=?',
            [$name, trim($_POST['description'] ?? ''), trim($_POST['lab_code'] ?? ''), isset($_POST['active']) ? 1 : 0, isset($_POST['group_ok']) ? 1 : 0,
             trim($_POST['ratio'] ?? ''), file_suffix_clean((string)($_POST['file_suffix'] ?? '')), isset($_POST['preview_bw']) ? 1 : 0, profile_post(), $id]);
        q('INSERT INTO product_prices (product_id, set_id, price_cents) VALUES (?, ?, ?) ON CONFLICT(product_id, set_id) DO UPDATE SET price_cents = excluded.price_cents', [$id, $set, $price]);
        flash('Produkt gespeichert.');
    } else {
        q('INSERT INTO products (name, description, lab_code, price_cents, active, sort, group_ok, ratio, file_suffix, preview_bw, color_profile) VALUES (?,?,?,?,?,?,?,?,?,?,?)',
            [$name, trim($_POST['description'] ?? ''), trim($_POST['lab_code'] ?? ''), $price, isset($_POST['active']) ? 1 : 0, 1 + (int)val('SELECT MAX(sort) FROM products'), isset($_POST['group_ok']) ? 1 : 0,
             trim($_POST['ratio'] ?? ''), file_suffix_clean((string)($_POST['file_suffix'] ?? '')), isset($_POST['preview_bw']) ? 1 : 0, profile_post()]);
        flash('Produkt angelegt.');
    }
    redirect('admin.php?a=products&set=' . $set);

case 'product_delete':
    q('DELETE FROM products WHERE id = ?', [$id]);
    q('DELETE FROM product_prices WHERE product_id = ?', [$id]);
    flash('Produkt gelöscht (bestehende Bestellungen bleiben unverändert).');
    redirect('admin.php?a=products&set=' . (int)($_GET['set'] ?? 0));

case 'product_dup': // Kopie direkt darunter, zuerst inaktiv, mit den Preisen aller Sets
    $p = row('SELECT * FROM products WHERE id = ?', [$id]);
    if ($p) {
        q('UPDATE products SET sort = sort + 1 WHERE sort > ?', [(int)$p['sort']]);
        q('INSERT INTO products (name, description, lab_code, price_cents, active, sort, group_ok, ratio, file_suffix, preview_bw) VALUES (?,?,?,?,0,?,?,?,?,?)',
            [$p['name'] . ' (Kopie)', $p['description'], $p['lab_code'], $p['price_cents'], (int)$p['sort'] + 1, $p['group_ok'] ?? 1, $p['ratio'] ?? '', $p['file_suffix'] ?? '', $p['preview_bw'] ?? 0]);
        $nid = (int)db()->lastInsertId();
        q('INSERT INTO product_prices (product_id, set_id, price_cents) SELECT ?, set_id, price_cents FROM product_prices WHERE product_id = ?', [$nid, $id]);
        flash('Kopie angelegt (inaktiv). Anpassen und auf „aktiv“ setzen.');
    }
    redirect('admin.php?a=products&set=' . (int)($_GET['set'] ?? 0));

// ---- Vorlagen-Sets -----------------------------------------------------------
case 'set_new':
    q('INSERT INTO template_sets (name, kinds, sort) VALUES (?, ?, ?)', ['Neues Set', '', 1 + (int)val('SELECT MAX(sort) FROM template_sets')]);
    $nid = (int)db()->lastInsertId();
    q('INSERT INTO product_prices (product_id, set_id, price_cents) SELECT product_id, ?, price_cents FROM product_prices WHERE set_id = ?', [$nid, default_set_id()]);
    flash('Neues Set angelegt – mit den Preisen von „' . val('SELECT name FROM template_sets WHERE id = ?', [default_set_id()]) . '“ und noch ohne Paket-Vorlagen. Namen vergeben und Arten wählen.');
    redirect('admin.php?a=products&set=' . $nid);

case 'set_save':
    $set = (int)($_GET['set'] ?? 0);
    $kinds = array_values(array_intersect(CUSTOMER_KINDS, (array)($_POST['kinds'] ?? [])));
    q('UPDATE template_sets SET name = ?, kinds = ? WHERE id = ?', [trim((string)($_POST['name'] ?? '')) ?: 'Set', implode(',', $kinds), $set]);
    foreach (template_sets() as $other) { // eine Art gehört immer nur zu einem Set
        if ((int)$other['id'] !== $set) {
            $ok = array_values(array_diff(array_filter(array_map('trim', explode(',', (string)$other['kinds']))), $kinds));
            q('UPDATE template_sets SET kinds = ? WHERE id = ?', [implode(',', $ok), $other['id']]);
        }
    }
    flash('Set gespeichert.');
    redirect('admin.php?a=products&set=' . $set);

case 'set_dup':
    $src = row('SELECT * FROM template_sets WHERE id = ?', [(int)($_GET['set'] ?? 0)]);
    if ($src) {
        q('INSERT INTO template_sets (name, kinds, sort) VALUES (?, ?, ?)', [$src['name'] . ' (Kopie)', '', 1 + (int)val('SELECT MAX(sort) FROM template_sets')]);
        $nid = (int)db()->lastInsertId();
        q('INSERT INTO product_prices (product_id, set_id, price_cents) SELECT product_id, ?, price_cents FROM product_prices WHERE set_id = ?', [$nid, $src['id']]);
        $cols = array_merge(PKG_COLUMNS, ['portrait_items', 'group_items']);
        foreach (rows('SELECT * FROM packages WHERE group_id IS NULL AND IFNULL(set_id, CAST(? AS INTEGER)) = CAST(? AS INTEGER) ORDER BY sort, id', [default_set_id(), $src['id']]) as $t) {
            q('INSERT INTO packages (' . implode(',', $cols) . ', set_id) VALUES (' . implode(',', array_fill(0, count($cols) + 1, '?')) . ')',
                array_merge(array_map(fn($c) => $t[$c] ?? null, $cols), [$nid]));
        }
        flash('Set „' . $src['name'] . '“ dupliziert, mit allen Paket-Vorlagen und Preisen.');
        redirect('admin.php?a=products&set=' . $nid);
    }
    redirect('admin.php?a=products');

case 'set_delete':
    $set = (int)($_GET['set'] ?? 0);
    if ((int)val('SELECT COUNT(*) FROM template_sets') > 1 && !val('SELECT 1 FROM kindergartens WHERE set_id = ?', [$set])) {
        q('DELETE FROM packages WHERE group_id IS NULL AND set_id = ?', [$set]);
        q('DELETE FROM product_prices WHERE set_id = ?', [$set]);
        q('DELETE FROM template_sets WHERE id = ?', [$set]);
        flash('Set gelöscht.');
    } else {
        flash('Dieses Set wird noch von Kunden verwendet oder ist das letzte.', 'err');
    }
    redirect('admin.php?a=products');

case 'reorder': // Reihenfolge nach dem Verschieben speichern
    $ids = array_values(array_filter(array_map('intval', (array)($_POST['ids'] ?? []))));
    $table = ['packages' => 'packages', 'products' => 'products', 'sets' => 'template_sets'][$_POST['type'] ?? ''] ?? null;
    if (!$table || !$ids) {
        json_out(['error' => 'Ungültig'], 400);
    }
    db()->beginTransaction();
    foreach ($ids as $i => $rid) {
        q("UPDATE $table SET sort = ? WHERE id = ?", [$i + 1, $rid]);
    }
    db()->commit();
    json_out(['ok' => true]);

case 'package_dup': // Kopie direkt darunter, zuerst inaktiv
    $pk = row('SELECT * FROM packages WHERE id = ?', [$id]);
    if ($pk) {
        $scope = $pk['group_id'] ? ['group_id = ?', [$pk['group_id']]] : ['group_id IS NULL AND IFNULL(set_id, ' . default_set_id() . ') = CAST(? AS INTEGER)', [$pk['set_id'] ?? default_set_id()]];
        q('UPDATE packages SET sort = sort + 1 WHERE ' . $scope[0] . ' AND sort > ?', array_merge($scope[1], [(int)$pk['sort']]));
        $cols = array_merge(PKG_COLUMNS, ['portrait_items', 'group_items', 'group_id', 'set_id']);
        $vals = array_map(fn($c) => $pk[$c] ?? null, $cols);
        $vals[array_search('name', $cols, true)] = $pk['name'] . ' (Kopie)';
        $vals[array_search('active', $cols, true)] = 0;
        $vals[array_search('sort', $cols, true)] = (int)$pk['sort'] + 1;
        q('INSERT INTO packages (' . implode(',', $cols) . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')', $vals);
        $nid = (int)db()->lastInsertId();
        flash('Kopie angelegt (inaktiv). Anpassen und auf „aktiv“ setzen.');
        if ($pk['group_id']) {
            redirect('admin.php?a=package&id=' . $nid);
        }
        redirect('admin.php?a=products&set=' . (int)($pk['set_id'] ?? default_set_id()) . '&open=' . $nid . '#pk' . $nid);
    }
    redirect('admin.php?a=products');

// ---- Pakete ------------------------------------------------------------------
case 'package_save':
    [$f, $err] = package_form_read();
    $old = $id ? row('SELECT * FROM packages WHERE id = ?', [$id]) : null;
    if ($err) {
        flash($err, 'err');
    } elseif ($old) {
        if ((int)$old['n_photos'] !== $f['n_photos'] && val('SELECT 1 FROM children WHERE package_id = ?', [$id])) {
            $f['n_photos'] = (int)$old['n_photos']; // Karten/Kinder hängen daran: Anzahl Wunschfotos bleibt
            flash('Die Anzahl der Wunschfotos bleibt, weil es schon Karten bzw. Kinder mit diesem Paket gibt.', 'warn');
        }
        q('UPDATE packages SET ' . implode(', ', array_map(fn($c) => $c . ' = ?', PKG_COLUMNS)) . ' WHERE id = ?', array_merge(array_values($f), [$id]));
        flash('Paket gespeichert.');
        if ($f['digital_price_cents'] > 0 && $f['digital_extra_cents'] === null) {
            $sf = single_file_cents();
            flash('Hinweis: Kein Überhang-Preis eingetragen – bei weniger Fotos und für jedes weitere Foto gilt der normale Preis der Datei' . ($sf !== null ? ' (' . money($sf) . ')' : '') . '.', 'warn');
        }
    } else {
        $f['sort'] = 1 + (int)val('SELECT MAX(sort) FROM packages WHERE group_id IS NULL');
        q('INSERT INTO packages (' . implode(',', PKG_COLUMNS) . ', portrait_items, group_items, set_id) VALUES (' . implode(',', array_fill(0, count(PKG_COLUMNS), '?')) . ", '', '', ?)",
            array_merge(array_values($f), [(int)($_POST['set_id'] ?? 0) ?: default_set_id()]));
        $old = ['group_id' => null, 'set_id' => (int)($_POST['set_id'] ?? 0) ?: default_set_id()];
        flash('Vorlage angelegt.');
    }
    if ($old && $old['group_id']) {
        $g = row('SELECT * FROM groups_ WHERE id = ?', [$old['group_id']]);
        if ($err) {
            redirect('admin.php?a=package&id=' . $id);
        }
        kg_tab((int)$g['kg_id'], 'groups', '#g' . $g['id']);
    }
    redirect('admin.php?a=products&set=' . (int)($old['set_id'] ?? 0) . ($id ? '&open=' . $id . '#pk' . $id : ''));

case 'package_delete':
    $pk = row('SELECT * FROM packages WHERE id = ?', [$id]);
    if ($pk && val('SELECT 1 FROM children WHERE package_id = ?', [$id])) {
        flash('Das Paket ist schon Kindern bzw. Karten zugeordnet. Setz es auf „inaktiv“, statt es zu löschen.', 'err');
    } elseif ($pk) {
        q('DELETE FROM packages WHERE id = ?', [$id]);
        flash('Paket „' . $pk['name'] . '“ gelöscht (bestehende Bestellungen bleiben unverändert).');
    }
    if ($pk && $pk['group_id']) {
        $g = row('SELECT * FROM groups_ WHERE id = ?', [$pk['group_id']]);
        kg_tab((int)$g['kg_id'], 'groups', '#g' . $g['id']);
    }
    redirect('admin.php?a=products&set=' . (int)($pk['set_id'] ?? 0));

case 'package_setting':
    set_setting('require_package', isset($_POST['require_package']) ? '1' : '0');
    flash('Gespeichert.');
    redirect('admin.php?a=products');

// ---- Einstellungen -----------------------------------------------------------
case 'settings':
    view_settings();
    break;

// ---- Übersetzungen (Claude-Schnittstelle) -----------------------------------
case 'translations':
    $s = isset($_GET['s']) ? base64_decode((string)$_GET['s'], true) : null;
    view_translations($s === false ? null : $s);
    break;

case 'tr_key_save':
    if (isset($_POST['clear'])) {
        set_setting('anthropic_api_key', '');
        flash('API-Schlüssel gelöscht. Bestehende Übersetzungen bleiben.');
        redirect('admin.php?a=settings#uebersetzung');
    }
    $k = trim((string)($_POST['api_key'] ?? ''));
    if ($k !== '') {
        set_setting('anthropic_api_key', $k);
    }
    if (isset(TR_MODELS[$_POST['model'] ?? ''])) {
        set_setting('anthropic_model', $_POST['model']);
    }
    set_setting('tr_last_error', '');
    if (isset($_POST['test']) || $k !== '') {
        try {
            $r = tr_translate_one('Foto 13×18');
            flash('Verbindung klappt. Beispiel: „Foto 13×18“ → ' . ($r['en'] ?? '?') . ' · ' . ($r['tr'] ?? '?') . ' · ' . ($r['ar'] ?? '?') . ' (' . count($r) . ' Sprachen).');
        } catch (Throwable $e) {
            set_setting('tr_last_error', date('d.m.Y H:i') . ': ' . $e->getMessage());
            flash('Test fehlgeschlagen: ' . $e->getMessage(), 'err');
        }
    } else {
        flash('Gespeichert.');
    }
    redirect('admin.php?a=settings#uebersetzung');

case 'tr_run':
    @set_time_limit(600);
    [$n, $err] = tr_run(30);
    flash($err ? "$n Texte übersetzt, dann Fehler: $err" : ($n ? "$n Texte in alle Sprachen übersetzt." : 'Alles ist schon übersetzt.'), $err ? 'err' : 'ok');
    redirect('admin.php?a=translations');

case 'tr_save':
    $src = (string)($_POST['src'] ?? '');
    $back = 'admin.php?a=translations&s=' . rawurlencode(base64_encode($src));
    if ($src === '') {
        redirect('admin.php?a=translations');
    }
    if (isset($_POST['retranslate'])) {
        try {
            $n = tr_store($src, tr_translate_one($src));
            flash("Neu übersetzt ($n Sprachen, geprüfte blieben).");
        } catch (Throwable $e) {
            flash('Fehler: ' . $e->getMessage(), 'err');
        }
        redirect($back);
    }
    foreach ((array)($_POST['t'] ?? []) as $lang => $text) {
        if (!lang_valid((string)$lang) || $lang === 'de') {
            continue;
        }
        $text = trim((string)$text);
        if ($text === '') {
            q('DELETE FROM translations WHERE src = ? AND lang = ?', [$src, $lang]);
            continue;
        }
        q('INSERT INTO translations (src, lang, text, checked, updated_at) VALUES (?, ?, ?, 1, CURRENT_TIMESTAMP)
            ON CONFLICT(src, lang) DO UPDATE SET text = excluded.text, checked = 1, updated_at = CURRENT_TIMESTAMP', [$src, $lang, $text]);
    }
    flash('Gespeichert und als geprüft markiert.');
    redirect($back);

case 'settings_save':
    $oldWm = setting('watermark_text');
    foreach (['studio_name', 'base_url', 'gallery_intro', 'contact', 'privacy_text', 'terms_text', 'consent_text', 'watermark_text',
        'studio_address', 'studio_phone', 'studio_email', 'studio_web', 'studio_taxid', 'privacy_page', 'imprint_page'] as $k) {
        set_setting($k, trim((string)($_POST[$k] ?? '')));
    }
    set_setting('base_url', rtrim(trim((string)($_POST['base_url'] ?? '')), '/'));
    set_setting('gallery_offline_days', (string)max(0, min(365, (int)($_POST['gallery_offline_days'] ?? 14))));
    set_setting('delete_unordered_months', (string)max(0, min(60, (int)($_POST['delete_unordered_months'] ?? 6))));
    set_setting('reorder_days', (string)max(0, min(60, (int)($_POST['reorder_days'] ?? 7))));
    set_setting('reorder_mail', isset($_POST['reorder_mail']) ? '1' : '0');
    set_setting('reorder_fee_cents', (string)max(0, parse_money((string)($_POST['reorder_fee'] ?? '0'))));
    foreach (['profile_files' => 'srgb', 'profile_lab' => 'adobergb'] as $k => $def) {
        $v = (string)($_POST[$k] ?? $def);
        set_setting($k, isset(PROFILE_NAMES[$v]) || $v === 'egal' ? $v : $def);
    }
    set_setting('lab_min_dpi', (string)max(100, min(600, (int)($_POST['lab_min_dpi'] ?? 250))));
    set_setting('absent_mail', isset($_POST['absent_mail']) ? '1' : '0');
    foreach (['admin_mail_deadline', 'admin_mail_order', 'admin_mail_reg'] as $k) {
        set_setting($k, isset($_POST[$k]) ? '1' : '0');
    }
    set_setting('file_min_px', (string)max(800, min(20000, (int)($_POST['file_min_px'] ?? 3000))));
    $wmChanged = $oldWm !== trim((string)($_POST['watermark_text'] ?? ''));
    $style = ($_POST['watermark_style'] ?? '') === 'waben' ? 'b' : 'a'; // gespeichert bleibt a (Schriftzug) bzw. b (Wabenmuster)
    $pos = (string)($_POST['watermark_logo_pos'] ?? 'unten');
    $wmNew = ['watermark_style' => $style,
        'watermark_opacity' => (string)max(10, min(60, (int)($_POST['watermark_opacity'] ?? 37))),
        'watermark_logo_size' => (string)max(20, min(60, (int)($_POST['watermark_logo_size'] ?? 35))),
        'watermark_logo_pos' => in_array($pos, ['unten', 'mitte', 'rechts'], true) ? $pos : 'unten',
        'watermark_logo_hide' => isset($_POST['watermark_logo_hide']) ? '1' : '0',
        'watermark_code' => isset($_POST['watermark_code']) ? '1' : '0'];
    foreach ($wmNew as $k => $v) {
        if (setting($k) !== $v) {
            set_setting($k, $v);
            $wmChanged = true;
        }
    }
    if (!empty($_FILES['logo']['tmp_name']) && $_FILES['logo']['error'] === UPLOAD_ERR_OK) {
        $li = @getimagesize($_FILES['logo']['tmp_name']);
        if ($li && $li[2] === IMAGETYPE_PNG) {
            move_uploaded_file($_FILES['logo']['tmp_name'], DATA_DIR . '/logo.png');
        } else {
            flash('Das Logo muss eine PNG-Datei sein.', 'err');
        }
    } elseif (isset($_POST['remove_logo'])) {
        @unlink(DATA_DIR . '/logo.png');
    }
    admin_log('Einstellungen gespeichert');
    if (!empty($_FILES['watermark']['tmp_name']) && $_FILES['watermark']['error'] === UPLOAD_ERR_OK) {
        $info = @getimagesize($_FILES['watermark']['tmp_name']);
        if ($info && $info[2] === IMAGETYPE_PNG) {
            move_uploaded_file($_FILES['watermark']['tmp_name'], DATA_DIR . '/watermark.png'); // ersetzt das bisherige Logo
            set_setting('watermark_logo_name', mb_substr(basename((string)$_FILES['watermark']['name']), 0, 120));
            set_setting('watermark_logo_at', date('Y-m-d H:i'));
            $wmChanged = true;
        } else {
            flash('Wasserzeichen-Logo muss eine PNG-Datei (mit Transparenz) sein.', 'err');
        }
    } elseif (isset($_POST['delete_watermark'])) { // wirklich löschen (Ausblenden geht über den Schalter)
        @unlink(DATA_DIR . '/watermark.png');
        set_setting('watermark_logo_name', '');
        set_setting('watermark_logo_at', '');
        $wmChanged = true;
    }
    if ($wmChanged) {
        set_setting('wm_version', (string)((int)setting('wm_version', '1') + 1));
        clear_variant_cache();
    }
    flash('Einstellungen gespeichert.');
    redirect('admin.php?a=settings');

case 'password':
    $ad = row('SELECT * FROM admins WHERE id = ?', [$_SESSION['admin_id']]);
    if (!$ad || !password_verify((string)$_POST['old'], $ad['pass_hash'])) {
        flash('Altes Passwort falsch.', 'err');
    } elseif (strlen((string)$_POST['new']) < 8) {
        flash('Neues Passwort: mind. 8 Zeichen.', 'err');
    } else {
        q('UPDATE admins SET pass_hash = ? WHERE id = ?', [password_hash((string)$_POST['new'], PASSWORD_DEFAULT), $ad['id']]);
        flash('Passwort geändert.');
    }
    redirect('admin.php?a=settings');

// ---- Import am Server -------------------------------------------------------------
case 'imports':
    view_imports();
    break;

case 'import_job':
    $job = row('SELECT * FROM import_jobs WHERE id = ?', [$id]);
    if (!$job) {
        redirect('admin.php?a=imports');
    }
    view_import_job($job);
    break;

case 'import_job_save':
    $job = row('SELECT * FROM import_jobs WHERE id = ?', [$id]);
    if (!$job || !in_array($job['status'], ['pruefen', 'fertig'], true)) {
        redirect('admin.php?a=imports');
    }
    // Ziel je Abschnitt (alle Bilder bis zur nächsten Karte)
    $seg = (array)($_POST['seg'] ?? []);
    if (preg_match('/^(\d+)\|(child:\d+\+\d+)$/', (string)($_POST['sib'] ?? ''), $m)) { // „beiden Kindern zuordnen“
        $seg[$m[1]] = $m[2];
    }
    foreach ($seg as $firstSeq => $target) {
        $target = (string)$target;
        if ($target !== '' && !target_parts($target)) {
            continue;
        }
        $lastSeq = (int)($_POST['seg_end'][$firstSeq] ?? $firstSeq);
        q("UPDATE import_files SET target = ? WHERE job_id = ? AND seq BETWEEN ? AND ? AND card_kind IS NULL AND photo_id IS NULL",
            [$target, $id, (int)$firstSeq, $lastSeq]);
        if (str_contains($target, '+')) { // als Geschwister bestätigt
            q("UPDATE import_files SET note = NULL WHERE job_id = ? AND seq BETWEEN ? AND ? AND note = ?", [$id, (int)$firstSeq, $lastSeq, SIBLING_NOTE]);
        }
    }
    if (($_POST['do'] ?? '') === 'publish') {
        q("UPDATE import_jobs SET status = 'freigegeben', n_assigned = (SELECT COUNT(*) FROM import_files WHERE job_id = ? AND target LIKE '%:%'), updated_at = CURRENT_TIMESTAMP WHERE id = ?", [$id, $id]);
        flash('Freigegeben. Der Server übernimmt die Fotos jetzt in die Galerien (dauert je nach Menge ein paar Minuten).');
    } else {
        flash('Zuordnung gespeichert.');
    }
    redirect('admin.php?a=import_job&id=' . $id);

case 'import_job_delete':
    q('DELETE FROM import_jobs WHERE id = ? AND status IN (\'pruefen\', \'fertig\')', [$id]);
    flash('Import-Auftrag entfernt. Bereits übernommene Fotos bleiben in den Galerien; die Dateien im Import-Ordner werden nicht noch einmal eingelesen.');
    redirect('admin.php?a=imports');

case 'import_rescan':
    // Dateien eines Auftrags vergessen, damit der Ordner neu eingelesen wird
    q("DELETE FROM import_jobs WHERE id = ? AND status IN ('pruefen', 'fertig') AND NOT EXISTS (SELECT 1 FROM import_files WHERE job_id = ? AND photo_id IS NOT NULL)", [$id, $id]);
    flash('Der Ordner wird beim nächsten Durchlauf neu eingelesen.');
    redirect('admin.php?a=imports');

// ---- Automatik -------------------------------------------------------------------
case 'auto':
    view_auto();
    break;

case 'system':
    view_system();
    break;

case 'calc':
    view_calc();
    break;

case 'calc_save': // 2.13: Annahmen je Vorlagen-Set
    $setId = (int)($_GET['set'] ?? 0) ?: default_set_id();
    if (isset($_POST['reset']) || isset($_POST['learned'])) {
        set_setting('calc2_' . $setId, '');
        flash(isset($_POST['learned']) ? 'Gelernte Werte übernommen.' : 'Annahmen zurückgesetzt.');
    } else {
        $par = ['part' => max(0, min(100, (float)str_replace(',', '.', (string)($_POST['part'] ?? 80)))),
            'extra' => max(0, min(20, (float)str_replace(',', '.', (string)($_POST['extra'] ?? 0)))), 'share' => [], 'dig' => []];
        foreach (calc_set_packages($setId) as $p) {
            $par['share'][$p['key']] = max(0, min(100, (float)str_replace(',', '.', (string)($_POST['share'][$p['key']] ?? 0))));
            if ($p['dig'] > 0) {
                $par['dig'][$p['key']] = max(0, min(100, (float)str_replace(',', '.', (string)($_POST['dig'][$p['key']] ?? 0))));
            }
        }
        set_setting('calc2_' . $setId, json_encode($par, JSON_UNESCAPED_UNICODE));
        flash('Annahmen gespeichert.');
    }
    redirect('admin.php?a=calc&set=' . $setId);

case 'calc_exp': // Erfahrung ausschließen, wieder einbeziehen oder ganz zurücksetzen
    $setId = (int)($_GET['set'] ?? 0);
    $do = (string)($_POST['do'] ?? '');
    if ($do === 'reset') {
        q('DELETE FROM calc_experience');
        flash('Erfahrung zurückgesetzt. Die Prognose rechnet wieder mit Schätzwerten.');
    } elseif (in_array($do, ['exclude', 'include'], true)) {
        q('UPDATE calc_experience SET excluded = ? WHERE id = ?', [$do === 'exclude' ? 1 : 0, (int)($_POST['exp'] ?? 0)]);
        flash($do === 'exclude' ? 'Eintrag ausgeschlossen.' : 'Eintrag wird wieder einbezogen.');
    }
    redirect('admin.php?a=calc' . ($setId ? '&set=' . $setId : '') . '#erfahrung');

case 'system_update': // Update anstoßen: der Host (picselect-update.path) sieht die Datei und startet das Update
    if (!$post) {
        redirect('admin.php?a=system');
    }
    $mode = (string)($_POST['mode'] ?? 'main');
    $mode = in_array($mode, ['main', 'test', 'restore'], true) ? $mode : 'main';
    if ($mode === 'restore' && (update_channel()['channel'] !== 'test' || update_channel()['backup'] === '')) {
        $mode = 'main';
    }
    $line = ['main' => 'main', 'test' => 'test', 'restore' => 'main restore'][$mode];
    if (@file_put_contents(DATA_DIR . '/update-request', $line . "\n") === false) {
        flash('Update konnte nicht angestoßen werden (Datenordner nicht beschreibbar).', 'err');
    } else {
        @unlink(DATA_DIR . '/update-status');
        $vMain = latest_version() ?? app_version();
        $vTest = latest_version(false, 'test') ?? '?';
        flash(['main' => 'Installation von Version ' . $vMain . ' angestoßen.', 'test' => 'Installation von Version ' . $vTest . ' zum Ausprobieren angestoßen.',
            'restore' => 'Rückkehr zu Version ' . $vMain . ' angestoßen, die Datenbank wird auf den Stand vor dem Umstieg zurückgesetzt.'][$mode] . ' Es startet in wenigen Sekunden.');
    }
    redirect('admin.php?a=system');

case 'auto_save':
    foreach (['import_auto_publish', 'auto_close', 'auto_deliver', 'notify_online', 'mail_enabled'] as $k) {
        set_setting($k, isset($_POST[$k]) ? '1' : '0');
    }
    set_setting('import_sort', ($_POST['import_sort'] ?? '') === 'name' ? 'name' : 'exif');
    set_setting('reminder_days', implode(',', array_filter(array_map('intval', preg_split('/[^\d]+/', (string)($_POST['reminder_days'] ?? ''))))));
    set_setting('delivery_days', (string)max(1, (int)($_POST['delivery_days'] ?? 60)));
    foreach (['admin_email', 'mail_from_name', 'smtp_host', 'smtp_port', 'smtp_secure', 'smtp_user', 'smtp_from'] as $k) {
        set_setting($k, trim((string)($_POST[$k] ?? '')));
    }
    if (trim((string)($_POST['smtp_pass'] ?? '')) !== '') {
        set_setting('smtp_pass', (string)$_POST['smtp_pass']);
    }
    flash('Gespeichert.');
    redirect('admin.php?a=auto');

case 'mail_tpl_save':
    foreach (array_keys(MAIL_TEMPLATES) as $k) {
        $subj = trim((string)($_POST['subj'][$k] ?? ''));
        $body = str_replace("\r\n", "\n", trim((string)($_POST['body'][$k] ?? '')));
        set_setting('mail_subj_' . $k, $subj === MAIL_TEMPLATES[$k][0] ? '' : $subj);
        set_setting('mail_body_' . $k, $body === MAIL_TEMPLATES[$k][1] ? '' : $body);
    }
    flash('Mailtexte gespeichert.');
    redirect('admin.php?a=auto#texte');

case 'mail_test':
    $to = trim((string)($_POST['to'] ?? ''));
    [$ok, $err] = smtp_send($to, 'PicSelect Testmail', "Der Mailversand funktioniert.\n");
    q('INSERT INTO mail_log (to_addr, subject, kind, ok, error) VALUES (?, ?, ?, ?, ?)', [$to, 'PicSelect Testmail', 'test', $ok ? 1 : 0, $err ?: null]);
    flash($ok ? 'Testmail an ' . $to . ' verschickt.' : 'Testmail fehlgeschlagen: ' . $err, $ok ? 'ok' : 'err');
    redirect('admin.php?a=auto');

case 'kg_run': // Schritte nach dem Bestellschluss von Hand auslösen
    $kg = kg_or_404($id);
    $step = $_POST['step'] ?? '';
    @set_time_limit(600);
    if ($step === 'edit') {
        $r = export_edit($kg);
        flash($r['msg'], $r['ok'] ? 'ok' : 'err');
    } elseif ($step === 'finals') {
        finals_scan($id);
        quality_recheck($id);
        $st = finals_status($id);
        flash($st['done'] . ' von ' . $st['ordered'] . ' bestellten Fotos liegen fertig bearbeitet vor.');
    } elseif ($step === 'publish' || $step === 'unpublish') { // Online-Galerie freigeben
        if ($step === 'publish' && isset($_POST['present_list'])) { // „Gruppenbild-Kinder: war dabei?“
            $present = array_map('intval', (array)($_POST['present'] ?? []));
            foreach (array_map('intval', explode(',', (string)$_POST['present_list'])) as $cidP) {
                if ($cidP) {
                    $isAbsent = !in_array($cidP, $present, true);
                    q('UPDATE children SET group_absent = ? WHERE id = ? AND kg_id = ?', [$isAbsent ? 1 : 0, $cidP, $id]);
                    if ($isAbsent) {
                        absent_mail($cidP); // „Dein Kind war am Fototag nicht da …“ (einmal, wenn eingeschaltet)
                    }
                }
            }
        }
        q('UPDATE kindergartens SET published_at = ' . ($step === 'publish' ? 'CURRENT_TIMESTAMP' : 'NULL') . ' WHERE id = ?', [$id]);
        $noGroup = $step === 'publish' ? groups_missing_group_photo($id) : [];
        $nAuto = $step === 'publish' ? auto_group_orders(kg_or_404($id)) : 0;
        flash($step === 'publish' ? 'Galerie ist online. Eltern mit E-Mail-Adresse bekommen beim nächsten Durchlauf die Nachricht „Fotos sind online“.'
            . ($nAuto ? ' ' . n_de($nAuto, 'Gruppenfoto-Bestellung', 'Gruppenfoto-Bestellungen') . ' aus der Anmeldung angelegt.' : '')
            . ($noGroup ? ' Achtung: noch kein Gruppenfoto in ' . implode(', ', $noGroup) . '.' : '') : 'Galerie ist offline.', $noGroup ? 'warn' : 'ok');
        kg_tab($id, $_POST['tab'] ?? '', '');
    } elseif ($step === 'release' || $step === 'unrelease') { // Download-Bereich für Kunden freigeben
        q('UPDATE kindergartens SET downloads_released_at = ' . ($step === 'release' ? 'CURRENT_TIMESTAMP' : 'NULL') . ' WHERE id = ?', [$id]);
        flash($step === 'release' ? 'Download-Bereich freigegeben: Über den QR-Code der Karte kommen Eltern zu ihren fertigen Dateien.' : 'Download-Bereich gesperrt.');
    } elseif ($step === 'deliver') {
        finals_scan($id);
        $r = deliveries_run(kg_or_404($id));
        flash('Download-Links: ' . $r['created'] . ' neu, ' . $r['sent'] . ' per Mail verschickt' . ($r['waiting'] ? ', ' . $r['waiting'] . ' Bestellungen warten noch auf bearbeitete Dateien' : '') . ($r['unpaid'] ? ', ' . $r['unpaid'] . ' warten noch auf die Zahlung' : '') . '.');
    } elseif ($step === 'purge') {
        $r = purge_unordered($id);
        flash(($r[$id] ?? 0) . ' nicht bestellte Fotos gelöscht.');
    } elseif ($step === 'lab' || $step === 'lab_force') {
        finals_scan($id);
        $r = lab_build($kg, $step === 'lab_force');
        flash(($r['ok'] ? 'Labor-Ausgabe erstellt – ' : '') . $r['msg'], $r['ok'] ? 'ok' : 'warn');
    } elseif ($step === 'reopen') {
        q('UPDATE kindergartens SET closed_at = NULL WHERE id = ?', [$id]);
        flash('Abschluss zurückgesetzt.');
    }
    kg_tab($id, 'orders', '#ablauf');

default:
    redirect('admin.php');
}

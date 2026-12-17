<?php
declare(strict_types=1);
// PicSelect 2.12 – Admin für den Bereich „Aufträge“ (Ansichten und Aktionen). Wird nur für job*-Aufrufe geladen.

function job_back(int $id, string $anchor = ''): never
{
    redirect('admin.php?a=job&id=' . $id . ($anchor !== '' ? '#' . $anchor : ''));
}

function job_client_from_post(): ?int
{
    $cid = (int)($_POST['client_id'] ?? 0);
    if ($cid > 0 && val('SELECT 1 FROM job_clients WHERE id = ?', [$cid])) {
        return $cid;
    }
    $name = trim((string)($_POST['client_name'] ?? ''));
    if ($name === '') {
        return null;
    }
    $kind = array_key_exists($_POST['client_kind'] ?? '', JOB_CLIENT_KINDS) ? $_POST['client_kind'] : 'firma';
    $sal = ($_POST['salutation'] ?? '') === 'du' ? 'du' : 'sie';
    q('INSERT INTO job_clients (name, kind, salutation, contact, email, price_cents) VALUES (?, ?, ?, ?, ?, ?)',
        [$name, $kind, $sal, trim((string)($_POST['contact'] ?? '')), trim((string)($_POST['email'] ?? '')), parse_money((string)($_POST['client_price'] ?? '0'))]);
    return (int)db()->lastInsertId();
}

/** Alle Aktionen des Bereichs „Aufträge“. */
function jobs_admin_route(string $a, int $id, bool $post): void
{
    switch ($a) {
        case 'job_new':
            if (!$post) {
                redirect('admin.php?tab=jobs');
            }
            $title = trim((string)($_POST['title'] ?? ''));
            $cid = job_client_from_post();
            if ($title === '' || !$cid) {
                flash('Kunde und Name des Auftrags angeben.', 'err');
                redirect('admin.php?tab=jobs#neu');
            }
            $cl = row('SELECT * FROM job_clients WHERE id = ?', [$cid]);
            $mode = array_key_exists($_POST['price_mode'] ?? '', JOB_PRICE_MODES) ? $_POST['price_mode'] : ((int)$cl['price_cents'] > 0 ? 'stueck' : 'aus');
            $price = trim((string)($_POST['price'] ?? '')) !== '' ? parse_money((string)$_POST['price']) : (int)$cl['price_cents'];
            $size = array_key_exists($_POST['size'] ?? '', JOB_SIZES) ? $_POST['size'] : ($cl['kind'] === 'privat' ? 'gross' : 'kompakt');
            q('INSERT INTO jobs (client_id, title, token, size, price_mode, price_cents, included) VALUES (?, ?, ?, ?, ?, ?, ?)',
                [$cid, $title, bin2hex(random_bytes(12)), $size, $mode, $price, max(0, (int)($_POST['included'] ?? 0))]);
            $jid = (int)db()->lastInsertId();
            flash('Auftrag angelegt. Zieh jetzt den Vorschau-Ordner in den Browser.');
            job_back($jid, 'bilder');

        case 'job':
            view_job(job_or_404($id));
            return;

        case 'job_save':
            $job = job_or_404($id);
            $mode = array_key_exists($_POST['price_mode'] ?? '', JOB_PRICE_MODES) ? $_POST['price_mode'] : $job['price_mode'];
            q('UPDATE jobs SET title = ?, size = ?, price_mode = ?, price_cents = ?, included = ?, watermark = ?, notes = ? WHERE id = ?', [
                trim((string)($_POST['title'] ?? '')) ?: $job['title'],
                array_key_exists($_POST['size'] ?? '', JOB_SIZES) ? $_POST['size'] : $job['size'],
                $mode, parse_money((string)($_POST['price'] ?? '0')), max(0, (int)($_POST['included'] ?? 0)),
                isset($_POST['watermark']) ? 1 : 0, trim((string)($_POST['notes'] ?? '')), $id]);
            flash('Gespeichert.');
            job_back($id);

        case 'job_client_save':
            $cl = row('SELECT * FROM job_clients WHERE id = ?', [$id]);
            if (!$cl || !$post) {
                redirect('admin.php?tab=jobs');
            }
            q('UPDATE job_clients SET name = ?, kind = ?, salutation = ?, contact = ?, email = ?, price_cents = ?, notes = ? WHERE id = ?', [
                trim((string)($_POST['name'] ?? '')) ?: $cl['name'],
                array_key_exists($_POST['kind'] ?? '', JOB_CLIENT_KINDS) ? $_POST['kind'] : $cl['kind'],
                ($_POST['salutation'] ?? '') === 'du' ? 'du' : 'sie',
                trim((string)($_POST['contact'] ?? '')), trim((string)($_POST['email'] ?? '')),
                parse_money((string)($_POST['price'] ?? '0')), trim((string)($_POST['notes'] ?? '')), $id]);
            flash('Kunde gespeichert.');
            $back = (int)($_POST['job'] ?? 0);
            $back ? job_back($back) : redirect('admin.php?tab=jobs');

        case 'job_client_delete':
            if ($post && !val('SELECT 1 FROM jobs WHERE client_id = ?', [$id])) {
                q('DELETE FROM job_clients WHERE id = ?', [$id]);
                flash('Kunde gelöscht.');
            }
            redirect('admin.php?tab=jobs');

        case 'job_upload': // ein Bild aus dem Vorschau-Ordner (im Browser verkleinert), Ordner = Tag/Set
            $job = row('SELECT * FROM jobs WHERE id = ? AND deleted_at IS NULL', [$id]);
            if (!$job || !$post) {
                json_out(['error' => 'Auftrag fehlt'], 404);
            }
            $f = $_FILES['file'] ?? null;
            if (!$f || $f['error'] !== UPLOAD_ERR_OK) {
                json_out(['error' => 'Upload-Fehler ' . ($f['error'] ?? '?')], 400);
            }
            $rel = str_replace('\\', '/', (string)($_POST['rel'] ?? ''));
            $dirs = array_values(array_filter(array_slice(explode('/', $rel), 0, -1), fn($d) => trim($d) !== '' && $d !== '.'));
            $day = trim((string)($_POST['day'] ?? ''));
            $set = trim((string)($_POST['set'] ?? ''));
            if (count($dirs) >= 3) {
                [$day, $set] = array_slice($dirs, -2);
            } elseif (count($dirs) === 2) {
                $set = $dirs[1];
            } elseif (count($dirs) === 1) {
                $set = $dirs[0];
            }
            $sid = job_set_for($id, $day, $set !== '' ? $set : 'Bilder');
            $orig = basename(str_replace('\\', '/', (string)($_POST['orig_name'] ?? $f['name'])));
            $res = job_add_photo($job, $f['tmp_name'], $orig, $sid, (int)($_POST['seq'] ?? 0));
            if (!empty($res['ok']) && ($r = (int)($_POST['rating'] ?? 0)) > 0 && empty($res['rating'])) {
                q('UPDATE job_photos SET rating = ? WHERE id = ?', [min(5, $r), $res['id']]); // Sterne aus dem Original (im Browser gelesen)
                if ($r >= 5) {
                    q('UPDATE job_sets SET cover_photo_id = ? WHERE id = ? AND cover_photo_id IS NULL', [$res['id'], $sid]);
                    q('UPDATE jobs SET cover_photo_id = ? WHERE id = ? AND cover_photo_id IS NULL', [$res['id'], $id]);
                }
            }
            json_out($res, empty($res['ok']) ? 400 : 200);

        case 'job_set_save':
            $s = row('SELECT * FROM job_sets WHERE id = ?', [(int)($_POST['set'] ?? 0)]);
            if ($s && $post) {
                q('UPDATE job_sets SET day = ?, name = ?, sort = ? WHERE id = ?', [trim((string)($_POST['day'] ?? '')),
                    trim((string)($_POST['name'] ?? '')) ?: $s['name'], (int)($_POST['sort'] ?? $s['sort']), $s['id']]);
                flash('Set gespeichert.');
                job_back((int)$s['job_id'], 'bilder');
            }
            redirect('admin.php?tab=jobs');

        case 'job_set_delete':
            $s = row('SELECT * FROM job_sets WHERE id = ?', [(int)($_POST['set'] ?? 0)]);
            if ($s && $post) {
                foreach (rows('SELECT * FROM job_photos WHERE set_id = ?', [$s['id']]) as $p) {
                    job_photo_files_delete($p);
                }
                q('DELETE FROM job_sets WHERE id = ?', [$s['id']]);
                flash('Set „' . $s['name'] . '“ mit allen Bildern gelöscht.');
                job_back((int)$s['job_id'], 'bilder');
            }
            redirect('admin.php?tab=jobs');

        case 'job_photo':
            $p = row('SELECT * FROM job_photos WHERE id = ?', [(int)($_POST['photo'] ?? 0)]);
            if (!$p || !$post) {
                redirect('admin.php?tab=jobs');
            }
            $do = (string)($_POST['do'] ?? '');
            if ($do === 'cover') {
                q('UPDATE jobs SET cover_photo_id = ?, cover_x = 50, cover_y = 50 WHERE id = ?', [$p['id'], $p['job_id']]);
                flash('Titelbild des Auftrags geändert. Wenn nötig, die wichtigste Stelle im Titelbild antippen.');
            } elseif ($do === 'cover_set') {
                q('UPDATE job_sets SET cover_photo_id = ?, cover_x = 50, cover_y = 50 WHERE id = ?', [$p['id'], $p['set_id']]);
                flash('Titelbild des Sets geändert.');
            } elseif ($do === 'delete') {
                job_photo_files_delete($p);
                q('DELETE FROM job_photos WHERE id = ?', [$p['id']]);
                flash('Bild ' . $p['orig_name'] . ' gelöscht.');
            }
            job_back((int)$p['job_id'], 'bilder');

        case 'job_focus': // wichtigste Stelle im Titelbild (für den Zuschnitt)
            $job = job_or_404($id);
            $x = max(0, min(100, (int)($_POST['x'] ?? 50)));
            $y = max(0, min(100, (int)($_POST['y'] ?? 50)));
            $sid = (int)($_POST['set'] ?? 0);
            if ($sid) {
                q('UPDATE job_sets SET cover_x = ?, cover_y = ?, cover_photo_id = COALESCE(cover_photo_id, ?) WHERE id = ? AND job_id = ?', [$x, $y, (int)($_POST['photo'] ?? 0) ?: null, $sid, $id]);
            } else {
                q('UPDATE jobs SET cover_x = ?, cover_y = ?, cover_photo_id = COALESCE(cover_photo_id, ?) WHERE id = ?', [$x, $y, (int)($_POST['photo'] ?? 0) ?: null, $id]);
            }
            flash('Wichtigste Stelle gespeichert.');
            job_back($id, 'titel');

        case 'job_sent': // Link kopiert = verschickt (ohne Mail)
            if ($post) {
                q("UPDATE jobs SET sent_at = COALESCE(sent_at, datetime('now')) WHERE id = ?", [$id]);
            }
            json_out(['ok' => true]);

        case 'job_mail':
            $job = job_or_404($id);
            $kind = (string)($_POST['kind'] ?? '');
            if (!$post || !isset(JOB_MAIL_TEMPLATES[$kind]) || $kind === 'received') {
                job_back($id);
            }
            if (setting('mail_enabled') !== '1') {
                flash('Der Mailversand ist ausgeschaltet (Automatik → E-Mails verschicken).', 'err');
                job_back($id);
            }
            if (!filter_var($job['email'], FILTER_VALIDATE_EMAIL)) {
                flash('Beim Kunden ist keine gültige E-Mail-Adresse eingetragen.', 'err');
                job_back($id);
            }
            if (job_send($job, $kind)) {
                if ($kind === 'link') {
                    q("UPDATE jobs SET sent_at = COALESCE(sent_at, datetime('now')) WHERE id = ?", [$id]);
                }
                if ($kind === 'finals') {
                    q("UPDATE jobs SET finals_notified_at = datetime('now') WHERE id = ?", [$id]);
                }
                flash('Mail „' . JOB_MAIL_TEMPLATES[$kind]['label'] . '“ an ' . $job['email'] . ' geschickt.');
            } else {
                flash('Die Mail konnte nicht verschickt werden (siehe Automatik → Mails).', 'err');
            }
            job_back($id);

        case 'job_reopen': // Auswahl wieder öffnen: was schon abgeschickt ist, bleibt; neue Bilder kommen als nächste Auswahl dazu
            $job = job_or_404($id);
            if ($post && (int)$job['locked']) {
                q('UPDATE jobs SET locked = 0, round = round + 1 WHERE id = ?', [$id]);
                flash('Auswahl wieder geöffnet. Was der Kunde jetzt dazunimmt, ist die ' . ((int)$job['round'] + 1) . '. Auswahl.');
            }
            job_back($id);

        case 'job_lock': // Auswahl von Hand abschließen (z. B. telefonisch bestätigt)
            $job = job_or_404($id);
            if ($post && !(int)$job['locked']) {
                q("UPDATE jobs SET locked = 1, submitted_at = datetime('now') WHERE id = ?", [$id]);
                flash('Auswahl abgeschlossen.');
            }
            job_back($id);

        case 'job_retouch':
            view_job_retouch(job_or_404($id));
            return;

        case 'job_list': // Dateinamen der Auswahl (für Capture One: Filter bzw. später das Skript)
            $job = job_or_404($id);
            $names = array_map(fn($r) => pathinfo($r['orig_name'], PATHINFO_FILENAME), job_selection($id));
            header('Content-Type: text/plain; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . slug($job['client_name'] . ' ' . $job['title']) . '-Auswahl.txt"');
            echo implode("\r\n", $names) . "\r\n";
            exit;

        case 'job_final_upload':
            $job = row('SELECT * FROM jobs WHERE id = ? AND deleted_at IS NULL', [$id]);
            $f = $_FILES['file'] ?? null;
            if (!$job || !$post || !$f || $f['error'] !== UPLOAD_ERR_OK) {
                json_out(['error' => 'Upload-Fehler ' . ($f['error'] ?? '')], 400);
            }
            $orig = basename(str_replace('\\', '/', (string)($_POST['orig_name'] ?? $f['name'])));
            if (str_starts_with($orig, '.') || !preg_match('/\.(jpe?g|tiff?|png|zip|pdf|mp4|mov)$/i', $orig)) {
                json_out(['ok' => true, 'skipped' => true]);
            }
            // große Dateien (TIFF) kommen in Stücken zu 16 MB
            $upid = preg_replace('/[^a-f0-9]/', '', (string)($_POST['upid'] ?? ''));
            $idx = (int)($_POST['idx'] ?? 0);
            $cnt = max(1, (int)($_POST['cnt'] ?? 1));
            $part = job_dir($id, 'f') . '/.part_' . ($upid !== '' ? $upid : bin2hex(random_bytes(6)));
            if ($idx === 0) {
                @unlink($part);
            }
            $in = fopen($f['tmp_name'], 'rb');
            $out = fopen($part, 'ab');
            if (!$in || !$out || stream_copy_to_stream($in, $out) === false) {
                json_out(['error' => 'Speichern fehlgeschlagen'], 500);
            }
            fclose($in);
            fclose($out);
            if ($idx < $cnt - 1) {
                json_out(['ok' => true, 'partial' => true]);
            }
            $old = row('SELECT * FROM job_finals WHERE job_id = ? AND orig_name = ?', [$id, $orig]);
            $file = bin2hex(random_bytes(8)) . '_' . preg_replace('/[^A-Za-z0-9._-]/', '_', $orig);
            if (!@rename($part, job_dir($id, 'f') . '/' . $file)) {
                json_out(['error' => 'Speichern fehlgeschlagen'], 500);
            }
            $f['size'] = (int)filesize(job_dir($id, 'f') . '/' . $file);
            if ($old) {
                @unlink(MEDIA_DIR . '/jobs/' . $id . '/f/' . $old['file']);
                q("UPDATE job_finals SET file = ?, bytes = ?, created_at = datetime('now') WHERE id = ?", [$file, (int)$f['size'], $old['id']]);
            } else {
                q('INSERT INTO job_finals (job_id, orig_name, file, bytes) VALUES (?, ?, ?, ?)', [$id, $orig, $file, (int)$f['size']]);
            }
            $days = max(7, (int)setting('job_finals_days', '365'));
            q("UPDATE jobs SET finals_at = COALESCE(finals_at, datetime('now')), finals_until = COALESCE(finals_until, date('now', ?)) WHERE id = ?", ['+' . $days . ' days', $id]);
            json_out(['ok' => true, 'replaced' => (bool)$old]);

        case 'job_final_delete':
            $fr = row('SELECT * FROM job_finals WHERE id = ?', [(int)($_POST['final'] ?? 0)]);
            if ($fr && $post) {
                @unlink(MEDIA_DIR . '/jobs/' . $fr['job_id'] . '/f/' . $fr['file']);
                q('DELETE FROM job_finals WHERE id = ?', [$fr['id']]);
                if (!val('SELECT 1 FROM job_finals WHERE job_id = ?', [$fr['job_id']])) {
                    q('UPDATE jobs SET finals_at = NULL, finals_until = NULL, finals_notified_at = NULL WHERE id = ?', [$fr['job_id']]);
                }
                flash('Datei gelöscht.');
                job_back((int)$fr['job_id'], 'fertig');
            }
            redirect('admin.php?tab=jobs');

        case 'job_finals_until':
            $job = job_or_404($id);
            $d = (string)($_POST['until'] ?? '');
            if ($post && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) {
                q('UPDATE jobs SET finals_until = ? WHERE id = ?', [$d, $id]);
                flash('Download möglich bis ' . date_de($d) . '.');
            }
            job_back($id, 'fertig');

        case 'job_delete_plan': // Löschung planen: Kunde bekommt einen Hinweis, gelöscht wird nach der Frist
            $job = job_or_404($id);
            if ($post && empty($job['deleted_at'])) {
                $days = max(1, (int)($_POST['days'] ?? setting('job_delete_days', '14')));
                $at = date('Y-m-d', strtotime('+' . $days . ' days'));
                q('UPDATE jobs SET delete_at = ? WHERE id = ?', [$at, $id]);
                $job['delete_at'] = $at;
                $mailed = isset($_POST['notify']) && filter_var($job['email'], FILTER_VALIDATE_EMAIL) && job_send($job, 'delete', ['bis' => date_de($at)]);
                flash('Wird am ' . date_de($at) . ' gelöscht.' . ($mailed ? ' Der Kunde hat einen Hinweis bekommen.' : ' Es ging keine Mail an den Kunden.'));
            }
            job_back($id);

        case 'job_delete_cancel':
            if ($post) {
                q('UPDATE jobs SET delete_at = NULL WHERE id = ?', [$id]);
                flash('Löschen abgebrochen. Der Auftrag bleibt.');
            }
            job_back($id);

        case 'job_delete_now': // sofort, ohne Mail (z. B. Tests)
            $job = job_or_404($id);
            if ($post && trim((string)($_POST['confirm'] ?? '')) === 'LÖSCHEN') {
                job_purge($id);
                flash('Auftrag „' . $job['title'] . '“ gelöscht (Bilder, Auswahl, fertige Dateien).');
                job_back($id);
            }
            flash('Zum sofortigen Löschen bitte LÖSCHEN eintippen.', 'err');
            job_back($id);

        case 'job_remove': // gelöschten Auftrag aus der Liste nehmen
            $job = job_or_404($id);
            if ($post && !empty($job['deleted_at'])) {
                q('DELETE FROM jobs WHERE id = ?', [$id]);
                flash('Auftrag aus der Liste entfernt.');
            }
            redirect('admin.php?tab=jobs');

        case 'job_mails':
            view_job_mails();
            return;

        case 'job_mails_save':
            if ($post) {
                foreach (JOB_MAIL_TEMPLATES as $k => $t) {
                    foreach (['sie', 'du'] as $sal) {
                        if (!isset($_POST['subj'][$k][$sal], $_POST['body'][$k][$sal])) {
                            continue; // nur, was im Formular stand – nichts anderes wird überschrieben
                        }
                        $s = trim((string)$_POST['subj'][$k][$sal]);
                        $b = str_replace("\r\n", "\n", trim((string)$_POST['body'][$k][$sal]));
                        set_setting('job_mail_subj_' . $k . '_' . $sal, $s === $t[$sal][0] ? '' : $s);
                        set_setting('job_mail_body_' . $k . '_' . $sal, $b === $t[$sal][1] ? '' : $b);
                    }
                }
                $d = (int)($_POST['job_delete_days'] ?? 14);
                set_setting('job_delete_days', (string)max(1, min(90, $d)));
                $f = (int)($_POST['job_finals_days'] ?? 365);
                set_setting('job_finals_days', (string)max(7, min(1095, $f)));
                flash('Mailtexte für Aufträge gespeichert.');
            }
            redirect('admin.php?a=job_mails');
    }
    redirect('admin.php?tab=jobs');
}

// ---- Ansichten ---------------------------------------------------------------

function job_img(array $job, int $photoId, string $s = 'a'): string
{
    return 'auftrag.php?k=' . $job['token'] . '&img=' . $photoId . '&s=' . $s;
}

/** Reiter „Aufträge“ auf der Kundenseite. */
function view_jobs(): void
{
    $clients = rows('SELECT * FROM job_clients ORDER BY name COLLATE NOCASE');
    $jobs = rows('SELECT j.*, c.name AS client_name, c.kind AS client_kind, c.salutation, c.contact, c.email FROM jobs j JOIN job_clients c ON c.id = j.client_id ORDER BY j.created_at DESC');
    $byClient = [];
    foreach ($jobs as $j) {
        $byClient[(int)$j['client_id']][] = $j;
    }
    ?>
    <p class="muted">Auswahlgalerien für Firmen, Architektur, Hochzeiten und Privatkunden. Der Kunde markiert, kommentiert und zeichnet – du holst dir die Auswahl und lädst die fertigen Bilder hoch. <a href="admin.php?a=job_mails">Mailtexte für Aufträge</a></p>
    <?php if (!$clients): ?><div class="card"><p class="muted" style="margin:0">Noch keine Aufträge angelegt.</p></div><?php endif; ?>
    <?php foreach ($clients as $cl): $list = $byClient[(int)$cl['id']] ?? []; ?>
    <section class="jb-client">
      <div class="jb-clhead"><h2><?= h($cl['name']) ?></h2>
        <span class="small muted"><?= h(JOB_CLIENT_KINDS[$cl['kind']] ?? $cl['kind']) ?> · <?= $cl['salutation'] === 'du' ? 'Du' : 'Sie' ?><?= (int)$cl['price_cents'] ? ' · ' . money((int)$cl['price_cents']) . ' je Bild' : '' ?><?= $cl['email'] !== '' ? ' · ' . h($cl['email']) : ' · <span class="badge offen">keine E-Mail</span>' ?></span>
        <details class="jb-edit"><summary class="small">Kunde bearbeiten</summary><?php job_client_form($cl); ?></details>
      </div>
      <?php if ($list): ?>
      <div class="tablewrap"><table class="jb-table">
        <tr><th style="width:34%">Auftrag</th><th style="width:22%">Stand</th><th style="width:24%">Auswahl</th><th>Preisanzeige</th></tr>
        <?php foreach ($list as $j): $st = job_stats((int)$j['id']); [$sk, $sl, $sc] = job_status($j, $st); ?>
        <tr><td><a href="admin.php?a=job&id=<?= $j['id'] ?>"><b><?= h($j['title']) ?></b></a><br><span class="small muted">angelegt <?= h(date_de(substr($j['created_at'], 0, 10))) ?></span></td>
          <td><span class="badge <?= $sc ?>"><?= h($sl) ?></span></td>
          <td class="small"><?php
            if ($sk === 'geloescht') { echo '–'; }
            elseif ($st['picked']) { echo $st['picked'] . ' von ' . $st['photos'] . ' Bildern' . ($st['comments'] ? ', ' . n_de($st['comments'], 'Kommentar', 'Kommentare') : '') . ((int)$j['locked'] ? '' : ', läuft'); }
            elseif ($st['photos']) { echo $st['photos'] . ' Bilder, noch keine Auswahl'; }
            else { echo 'noch keine'; }
            if ($st['finals']) { echo '<br>' . n_de($st['finals'], 'fertige Datei', 'fertige Dateien'); }
          ?></td>
          <td class="small"><?= h(JOB_PRICE_MODES[$j['price_mode']] ?? '') ?><?= $j['price_mode'] === 'pauschale' ? ', ' . (int)$j['included'] . ' inklusive' : '' ?></td></tr>
        <?php endforeach; ?>
      </table></div>
      <?php else: ?>
      <div class="small muted">Noch kein Auftrag. <form method="post" action="admin.php?a=job_client_delete&id=<?= $cl['id'] ?>" style="display:inline" onsubmit="return confirm('Kunde löschen?')"><?= csrf_field() ?><button class="btn small ghost danger">Kunde löschen</button></form></div>
      <?php endif; ?>
    </section>
    <?php endforeach; ?>

    <div class="card" style="max-width:820px" id="neu">
      <h2 style="margin-top:0">Neuer Auftrag</h2>
      <form method="post" action="admin.php?a=job_new">
        <?= csrf_field() ?>
        <div class="row">
          <div style="flex:2"><label for="jt">Name des Auftrags</label><input type="text" id="jt" name="title" required placeholder="z. B. Shooting 2026, Hochzeit, Feuerwehrhaus Höhnhart"></div>
          <div><label for="jc">Kunde</label><select id="jc" name="client_id">
            <?php foreach ($clients as $cl): ?><option value="<?= $cl['id'] ?>" data-kind="<?= h($cl['kind']) ?>" data-price="<?= h(number_format((int)$cl['price_cents'] / 100, 2, ',', '')) ?>"><?= h($cl['name']) ?></option><?php endforeach; ?>
            <option value="0" <?= $clients ? '' : 'selected' ?>>+ Neuer Kunde …</option></select></div>
        </div>
        <div id="jnew" class="jb-newclient">
          <div class="row">
            <div style="flex:2"><label>Kunde (Firma oder Name)</label><input type="text" name="client_name" placeholder="z. B. WIEHAG oder Anna &amp; Paul"></div>
            <div><label>Art</label><select name="client_kind"><?php foreach (JOB_CLIENT_KINDS as $k => $l): ?><option value="<?= $k ?>"><?= h($l) ?></option><?php endforeach; ?></select></div>
            <div><label>Anrede</label><select name="salutation"><option value="sie">Sie</option><option value="du">Du</option></select></div>
          </div>
          <div class="row">
            <div><label>Ansprechperson</label><input type="text" name="contact" placeholder="für die Anrede in der Mail"></div>
            <div><label>E-Mail</label><input type="email" name="email"></div>
            <div class="shrink" style="width:140px"><label>Preis je Bild</label><input type="text" name="client_price" placeholder="0,00"></div>
          </div>
        </div>
        <div class="row">
          <div><label>Preisanzeige für den Kunden</label><select name="price_mode"><?php foreach (JOB_PRICE_MODES as $k => $l): ?><option value="<?= $k ?>"><?= h($l) ?></option><?php endforeach; ?></select></div>
          <div><label>Preis je Bild (leer = vom Kunden)</label><input type="text" name="price" placeholder="z. B. 55,00"></div>
          <div><label>Inklusivbilder (Pauschale)</label><input type="number" name="included" min="0" value="0"></div>
          <div><label>Größe der Galerie</label><select name="size"><?php foreach (JOB_SIZES as $k => $l): ?><option value="<?= $k ?>"><?= h($l) ?></option><?php endforeach; ?></select></div>
        </div>
        <div class="actions"><button class="btn">Auftrag anlegen →</button></div>
      </form>
      <script>(()=>{const s=document.getElementById('jc'),n=document.getElementById('jnew');const u=()=>{n.style.display=s.value==='0'?'':'none';};s.addEventListener('change',u);u();})();</script>
    </div>
    <?php
}

function job_client_form(array $cl, int $jobId = 0): void
{
    ?>
    <form method="post" action="admin.php?a=job_client_save&id=<?= $cl['id'] ?>" class="jb-clform">
      <?= csrf_field() ?><input type="hidden" name="job" value="<?= $jobId ?>">
      <div class="row">
        <div style="flex:2"><label>Name</label><input type="text" name="name" value="<?= h($cl['name']) ?>"></div>
        <div><label>Art</label><select name="kind"><?php foreach (JOB_CLIENT_KINDS as $k => $l): ?><option value="<?= $k ?>" <?= $cl['kind'] === $k ? 'selected' : '' ?>><?= h($l) ?></option><?php endforeach; ?></select></div>
        <div><label>Anrede</label><select name="salutation"><option value="sie">Sie</option><option value="du" <?= $cl['salutation'] === 'du' ? 'selected' : '' ?>>Du</option></select></div>
      </div>
      <div class="row">
        <div><label>Ansprechperson</label><input type="text" name="contact" value="<?= h($cl['contact']) ?>"></div>
        <div><label>E-Mail</label><input type="email" name="email" value="<?= h($cl['email']) ?>"></div>
        <div class="shrink" style="width:140px"><label>Preis je Bild</label><input type="text" name="price" value="<?= h(number_format((int)$cl['price_cents'] / 100, 2, ',', '')) ?>"></div>
      </div>
      <label>Notiz (nur für dich)</label><input type="text" name="notes" value="<?= h((string)$cl['notes']) ?>">
      <div class="actions"><button class="btn small">Kunde speichern</button></div>
    </form>
    <?php
}

function view_job(array $job): void
{
    $id = (int)$job['id'];
    $st = job_stats($id);
    [$sk, $sl] = job_status($job, $st);
    $sets = job_sets($id);
    $photos = job_photos($id);
    $bySet = [];
    foreach ($photos as $p) {
        $bySet[(int)$p['set_id']][] = $p;
    }
    $sel = job_selection($id);
    $selBySet = [];
    foreach ($sel as $r) {
        $selBySet[(int)$r['set_id']][] = $r;
    }
    $finals = rows('SELECT * FROM job_finals WHERE job_id = ? ORDER BY orig_name', [$id]);
    $deleted = !empty($job['deleted_at']);
    $link = job_url($job);
    admin_head($job['title'] . ' · ' . $job['client_name'], 'dash');
    $days = array_values(array_unique(array_filter(array_column($sets, 'day'))));
    ?>
    <nav class="crumbs" aria-label="Pfad"><a href="admin.php?tab=jobs">Aufträge</a><span aria-hidden="true">›</span><span><?= h($job['client_name']) ?></span><span aria-hidden="true">›</span><b><?= h($job['title']) ?></b></nav>
    <div class="jb-head">
      <div><div class="muted"><?= h($job['client_name']) ?> · <?= $job['salutation'] === 'du' ? 'Du' : 'Sie' ?></div><h1 style="margin:2px 0 0"><?= h($job['title']) ?></h1></div>
      <?php if (!$deleted): ?>
      <div class="jb-headbtns">
        <button type="button" class="btn ghost" id="copyLink" data-link="<?= h($link) ?>">Kundenlink kopieren</button>
        <a class="btn ghost" href="<?= h($link) ?>" target="_blank" rel="noopener">Als Kunde ansehen ↗</a>
      </div>
      <?php endif; ?>
    </div>

    <?php if ($deleted): ?>
    <div class="card"><p style="margin-top:0"><b>Gelöscht am <?= h(date_de(substr($job['deleted_at'], 0, 10))) ?>.</b> Bilder, Auswahl und fertige Dateien sind weg, der Kundenlink zeigt nichts mehr.</p>
      <form method="post" action="admin.php?a=job_remove&id=<?= $id ?>"><?= csrf_field() ?><button class="btn ghost danger small">Aus der Liste entfernen</button></form></div>
    <?php admin_foot(); return; endif; ?>

    <?php
    $steps = [
        ['Vorschau', $st['photos'] ? job_n($st['photos']) . ($days ? ', ' . n_de(count($days), 'Tag', 'Tage') : '') : 'Ordner hochladen', $st['photos'] > 0],
        ['Link verschickt', $job['sent_at'] ? ((int)$job['opened'] ? ((int)$job['opened'] === 1 ? 'einmal geöffnet' : (int)$job['opened'] . '-mal geöffnet') : 'noch nicht geöffnet') : 'noch nicht', !empty($job['sent_at'])],
        ['Auswahl da', $st['picked'] ? job_n($st['picked']) . ($st['comments'] ? ', ' . n_de($st['comments'], 'Kommentar', 'Kommentare') : '') : 'noch keine', (int)$job['locked'] === 1],
        ['Bearbeiten', $st['finals'] ? n_de($st['finals'], 'Datei', 'Dateien') . ' hochgeladen' : ($st['picked'] ? '0 von ' . $st['picked'] . ' fertig' : '–'), $st['finals'] > 0],
        ['Fertig', $job['finals_notified_at'] ? 'Kunde informiert, bis ' . date_de($job['finals_until']) : ($st['finals'] ? 'Kunde noch nicht informiert' : 'Download für den Kunden'), !empty($job['finals_notified_at'])],
    ];
    $cur = 0;
    foreach ($steps as $i => $s) {
        if ($s[2]) {
            $cur = $i + 1;
        }
    }
    ?>
    <ol class="jb-steps" aria-label="Stand">
      <?php foreach ($steps as $i => $s): ?><li class="<?= $s[2] ? 'done' : ($i === $cur ? 'now' : '') ?>"><b><?= h($s[0]) ?></b><span><?= h($s[1]) ?></span></li><?php endforeach; ?>
    </ol>
    <?php if (!empty($job['delete_at'])): ?><div class="flash flash-warn"><b>Wird am <?= h(date_de($job['delete_at'])) ?> gelöscht.</b> <form method="post" action="admin.php?a=job_delete_cancel&id=<?= $id ?>" style="display:inline"><?= csrf_field() ?><button class="btn small ghost">Löschen abbrechen</button></form></div><?php endif; ?>

    <div class="jb-cols">
      <div class="jb-main">
        <?php if ($sel): ?>
        <section class="card">
          <h2 style="margin-top:0">Auswahl nach Sets <span class="muted small"><?= (int)$job['locked'] ? 'abgeschickt ' . h(date('d.m.Y H:i', strtotime($job['submitted_at'] . ' UTC'))) : 'läuft noch' ?><?= (int)$job['round'] > 1 ? ' · ' . (int)$job['round'] . '. Auswahl' : '' ?></span></h2>
          <?php $lastDay = null; foreach ($sets as $s): $rs = $selBySet[(int)$s['id']] ?? []; if (!$rs) { continue; }
            if ($s['day'] !== $lastDay && $s['day'] !== '') { echo '<h3 class="jb-day">' . h($s['day']) . '</h3>'; } $lastDay = $s['day'];
            $nc = 0; $nd = 0; foreach ($rs as $r) { $nc += count(array_filter($r['points'], fn($p) => trim((string)($p['t'] ?? '')) !== '')); $nd += $r['strokes'] ? 1 : 0; } ?>
          <div class="jb-selrow">
            <div class="jb-selthumbs"><?php foreach (array_slice($rs, 0, 6) as $r): ?><img src="<?= h(job_img($job, (int)$r['id'])) ?>" alt="" loading="lazy"><?php endforeach; ?><?= count($rs) > 6 ? '<span class="small muted">+' . (count($rs) - 6) . '</span>' : '' ?></div>
            <div class="jb-selname"><b><?= h($s['name']) ?></b><span class="small muted"><?= $nc || $nd ? trim(($nc ? n_de($nc, 'Kommentar', 'Kommentare') : '') . ($nd ? ($nc ? ', ' : '') . n_de($nd, 'Zeichnung', 'Zeichnungen') : '')) : 'ohne Kommentar' ?></span></div>
            <div class="jb-selcount"><?= count($rs) ?> von <?= count($bySet[(int)$s['id']] ?? []) ?></div>
          </div>
          <?php endforeach; ?>
        </section>
        <?php endif; ?>

        <section class="card" id="bilder">
          <h2 style="margin-top:0">Vorschau-Bilder <span class="muted small"><?= job_n($st['photos']) ?> in <?= n_de(count($sets), 'Set', 'Sets') ?></span></h2>
          <p class="small muted" style="margin-top:0">Den Vorschau-Ordner aus dem Finder hierher ziehen – wie beim Import im Kindergartenbereich. Unterordner werden zu Sets; ein Ordner „Tag 1“ mit Unterordnern ergibt Tag und Set. Die Bilder werden im Browser auf 2400 px verkleinert, 5 Sterne aus Capture One werden zum Titelbild. Gleicher Dateiname im selben Set ersetzt das Bild (Auswahl und Kommentare bleiben).</p>
          <div class="row">
            <div><label>Ordner</label><input type="file" id="jfiles" webkitdirectory directory multiple></div>
            <div class="shrink"><label>&nbsp;</label><button class="btn ghost" type="button" id="jpick">Einzelne Dateien…</button></div>
            <div><label for="jday">Tag (falls nicht im Ordner)</label><input type="text" id="jday" placeholder="z. B. Tag 1 · 12. Mai" list="jdays"></div>
            <div><label for="jset">Set für lose Dateien</label><input type="text" id="jset" placeholder="z. B. Produktion" list="jsets"></div>
          </div>
          <datalist id="jdays"><?php foreach ($days as $d): ?><option value="<?= h($d) ?>"><?php endforeach; ?></datalist>
          <datalist id="jsets"><?php foreach (array_unique(array_column($sets, 'name')) as $n): ?><option value="<?= h($n) ?>"><?php endforeach; ?></datalist>
          <input type="file" id="jfiles2" multiple accept="image/jpeg" style="display:none">
          <div class="dropzone" id="jdrop"><b>Vorschau-Ordner aus dem Finder hierher ziehen</b><br>oder oben „Ordner“ wählen und im Dialog auf „Hochladen“ klicken</div>
          <div id="jstatus" class="small"></div>
          <div class="progress" id="jprog" style="display:none;margin-top:8px"><div></div></div>

          <?php foreach ($sets as $s): $ps = $bySet[(int)$s['id']] ?? []; [$sc] = job_cover($job, $s); ?>
          <div class="jb-set">
            <form method="post" action="admin.php?a=job_set_save" class="jb-setform"><?= csrf_field() ?><input type="hidden" name="set" value="<?= $s['id'] ?>">
              <input type="number" name="sort" value="<?= (int)$s['sort'] ?>" title="Reihenfolge" aria-label="Reihenfolge" style="width:64px">
              <input type="text" name="day" value="<?= h($s['day']) ?>" placeholder="Tag (optional)" aria-label="Tag" list="jdays">
              <input type="text" name="name" value="<?= h($s['name']) ?>" aria-label="Name des Sets">
              <button class="btn small ghost">Speichern</button>
              <span class="small muted"><?= job_n(count($ps)) ?></span>
            </form>
            <div class="jb-grid">
              <?php foreach ($ps as $p): $isCov = (int)$job['cover_photo_id'] === (int)$p['id']; $isSc = $sc && (int)$sc['id'] === (int)$p['id']; ?>
              <figure class="jb-ph<?= isset($selBySet[(int)$s['id']]) && in_array((int)$p['id'], array_map('intval', array_column($selBySet[(int)$s['id']], 'id')), true) ? ' sel' : '' ?>">
                <img src="<?= h(job_img($job, (int)$p['id'])) ?>" alt="" loading="lazy" style="aspect-ratio:<?= max(1, (int)$p['width']) ?>/<?= max(1, (int)$p['height']) ?>">
                <figcaption><span title="<?= h($p['orig_name']) ?>"><?= h($p['orig_name']) ?></span><?= $p['rating'] ? '<span class="jb-stars">' . str_repeat('★', (int)$p['rating']) . '</span>' : '' ?><?= $isCov ? '<span class="badge bezahlt">Titel Auftrag</span>' : '' ?><?= $isSc ? '<span class="badge">Titel Set</span>' : '' ?></figcaption>
                <form method="post" action="admin.php?a=job_photo" class="jb-phbtns"><?= csrf_field() ?><input type="hidden" name="photo" value="<?= $p['id'] ?>">
                  <?php if (!$isCov): ?><button name="do" value="cover" class="btn small ghost" title="Als Titelbild des Auftrags">Titel</button><?php endif; ?>
                  <?php if (!$isSc): ?><button name="do" value="cover_set" class="btn small ghost" title="Als Titelbild dieses Sets">Set-Titel</button><?php endif; ?>
                  <button name="do" value="delete" class="btn small ghost danger" title="Bild löschen" onclick="return confirm('Bild löschen? Auswahl und Kommentare dazu gehen verloren.')">×</button>
                </form>
              </figure>
              <?php endforeach; ?>
            </div>
            <form method="post" action="admin.php?a=job_set_delete" onsubmit="return confirm('Set „<?= h(addslashes($s['name'])) ?>“ mit allen Bildern löschen?')"><?= csrf_field() ?><input type="hidden" name="set" value="<?= $s['id'] ?>"><button class="btn small ghost danger">Set löschen</button></form>
          </div>
          <?php endforeach; ?>
        </section>

        <section class="card" id="fertig">
          <h2 style="margin-top:0">Fertige Bilder <span class="muted small"><?= n_de(count($finals), 'Datei', 'Dateien') ?><?= $job['finals_until'] ? ' · Download bis ' . h(date_de($job['finals_until'])) : '' ?></span></h2>
          <p class="small muted" style="margin-top:0">Den Ordner mit den fertigen Bildern hierher ziehen (JPG, TIFF, PNG, PDF, ZIP, Video). Die Dateien gehen unverändert in voller Größe hoch. Gleicher Dateiname ersetzt die alte Fassung.</p>
          <div class="row"><div><label>Ordner</label><input type="file" id="ffiles" webkitdirectory directory multiple></div>
            <div class="shrink"><label>&nbsp;</label><button class="btn ghost" type="button" id="fpick">Einzelne Dateien…</button></div></div>
          <input type="file" id="ffiles2" multiple style="display:none">
          <div class="dropzone" id="fdrop"><b>Ordner mit den fertigen Bildern hierher ziehen</b></div>
          <div id="fstatus" class="small"></div>
          <div class="progress" id="fprog" style="display:none;margin-top:8px"><div></div></div>
          <?php if ($finals): ?>
          <div class="tablewrap"><table class="small">
            <tr><th>Datei</th><th class="right">Größe</th><th>hochgeladen</th><th></th></tr>
            <?php foreach ($finals as $f): ?>
            <tr><td><?= h($f['orig_name']) ?></td><td class="right nowrap"><?= number_format($f['bytes'] / 1048576, 1, ',', '.') ?> MB</td><td class="nowrap"><?= h(date('d.m.Y H:i', strtotime($f['created_at'] . ' UTC'))) ?></td>
              <td class="right"><form method="post" action="admin.php?a=job_final_delete" onsubmit="return confirm('Datei löschen?')"><?= csrf_field() ?><input type="hidden" name="final" value="<?= $f['id'] ?>"><button class="btn small ghost danger">×</button></form></td></tr>
            <?php endforeach; ?>
          </table></div>
          <form method="post" action="admin.php?a=job_finals_until&id=<?= $id ?>" class="row" style="margin-top:10px"><?= csrf_field() ?>
            <div class="shrink"><label>Download möglich bis</label><input type="date" name="until" value="<?= h((string)$job['finals_until']) ?>"></div>
            <div class="shrink"><label>&nbsp;</label><button class="btn small ghost">Ändern</button></div></form>
          <?php endif; ?>
        </section>
      </div>

      <aside class="jb-side">
        <section class="card">
          <h2 style="margin-top:0">Als Nächstes</h2>
          <?php
          $mailOk = filter_var($job['email'], FILTER_VALIDATE_EMAIL) && setting('mail_enabled') === '1';
          $mailBtn = function (string $kind, string $label, bool $primary = false) use ($id, $mailOk, $job) {
              if (!$mailOk) {
                  return '';
              }
              return '<form method="post" action="admin.php?a=job_mail&id=' . $id . '" onsubmit="return confirm(' . h(json_encode($label . ' an ' . $job['email'] . '?', JSON_UNESCAPED_UNICODE)) . ')">' . csrf_field() .
                  '<input type="hidden" name="kind" value="' . $kind . '"><button class="btn' . ($primary ? '' : ' ghost') . '">' . h($label) . '</button></form>';
          };
          switch ($sk) {
              case 'vorschau':
                  echo '<p>Vorschau-Ordner hochladen (links). In Capture One: 1 Stern = kommt in die Galerie, 5 Sterne = Titelbild.</p>';
                  break;
              case 'bereit':
                  echo '<p>Die Galerie ist bereit. Link per Mail schicken oder kopieren und selbst weitergeben.</p>' . $mailBtn('link', 'Link per Mail schicken', true);
                  break;
              case 'kunde':
                  echo '<p>Der Kunde wählt aus' . ($st['picked'] ? ' – bisher ' . job_n($st['picked']) : '') . '.</p>' . $mailBtn('reminder', 'Erinnerung schicken') . $mailBtn('link', 'Link nochmal schicken') .
                      '<form method="post" action="admin.php?a=job_lock&id=' . $id . '" onsubmit="return confirm(\'Auswahl jetzt abschließen? Der Kunde kann dann nichts mehr ändern.\')">' . csrf_field() . '<button class="btn ghost">Auswahl selbst abschließen</button></form>';
                  break;
              case 'auswahl':
                  echo '<p>Die Auswahl ist da: ' . job_n($st['picked']) . '. Retuscheliste ansehen, in Capture One bearbeiten, dann die fertigen Bilder unten hochladen.</p>';
                  break;
              case 'fertig':
                  echo '<p>' . n_de($st['finals'], 'fertige Datei', 'fertige Dateien') . ' online.' . ($job['finals_notified_at'] ? ' Der Kunde wurde am ' . h(date('d.m.Y', strtotime($job['finals_notified_at'] . ' UTC'))) . ' informiert.' : ' Jetzt den Kunden informieren.') . '</p>' .
                      $mailBtn('finals', $job['finals_notified_at'] ? 'Nochmal Bescheid geben' : 'Kunde informieren: Bilder fertig', !$job['finals_notified_at']);
                  break;
              default:
                  echo '<p>' . h($sl) . '</p>';
          }
          if (!$mailOk) {
              echo '<p class="small muted">' . (setting('mail_enabled') !== '1' ? 'Mailversand ist aus (Automatik).' : 'Beim Kunden fehlt die E-Mail-Adresse.') . ' Link kopieren und selbst schicken.</p>';
          }
          ?>
          <?php if ($sel): ?>
          <a class="btn ghost" href="admin.php?a=job_retouch&id=<?= $id ?>">Retuscheliste öffnen</a>
          <a class="btn ghost" href="admin.php?a=job_list&id=<?= $id ?>">Dateiliste der Auswahl (.txt)</a>
          <?php endif; ?>
          <?php if ((int)$job['locked']): ?>
          <form method="post" action="admin.php?a=job_reopen&id=<?= $id ?>" onsubmit="return confirm('Auswahl wieder öffnen? Was schon abgeschickt ist, bleibt; neue Bilder kommen als nächste Auswahl dazu.')"><?= csrf_field() ?><button class="btn ghost">Auswahl wieder öffnen</button></form>
          <?php endif; ?>
        </section>

        <section class="card">
          <h2 style="margin-top:0">Preisanzeige &amp; Galerie</h2>
          <form method="post" action="admin.php?a=job_save&id=<?= $id ?>">
            <?= csrf_field() ?>
            <label>Name des Auftrags</label><input type="text" name="title" value="<?= h($job['title']) ?>">
            <label>Preisanzeige für den Kunden</label>
            <div class="jb-seg"><?php foreach (JOB_PRICE_MODES as $k => $l): ?><label><input type="radio" name="price_mode" value="<?= $k ?>" <?= $job['price_mode'] === $k ? 'checked' : '' ?>><span><?= h($l) ?></span></label><?php endforeach; ?></div>
            <div class="row"><div><label>Preis je Bild</label><input type="text" name="price" value="<?= h(number_format((int)$job['price_cents'] / 100, 2, ',', '')) ?>"></div>
              <div><label>Inklusivbilder</label><input type="number" name="included" min="0" value="<?= (int)$job['included'] ?>"></div></div>
            <p class="small muted" style="margin:6px 0 0">Der Kunde sieht: <b><?= h(job_price_text($job, max(1, $st['picked'])) ?: 'keinen Preis') ?></b></p>
            <label>Größe der Galerie</label><select name="size"><?php foreach (JOB_SIZES as $k => $l): ?><option value="<?= $k ?>" <?= $job['size'] === $k ? 'selected' : '' ?>><?= h($l) ?></option><?php endforeach; ?></select>
            <label style="font-weight:400"><input type="checkbox" name="watermark" <?= (int)$job['watermark'] ? 'checked' : '' ?>> Wasserzeichen in der Vorschau (wie in den Einstellungen)</label>
            <label>Notiz (nur für dich)</label><input type="text" name="notes" value="<?= h((string)$job['notes']) ?>">
            <div class="actions"><button class="btn small">Speichern</button></div>
          </form>
        </section>

        <?php [$cp, $cx, $cy] = job_cover($job); if ($cp): ?>
        <section class="card" id="titel">
          <h2 style="margin-top:0">Titelbild</h2>
          <p class="small muted" style="margin-top:0"><?= (int)$job['cover_photo_id'] === (int)$cp['id'] ? ((int)$cp['rating'] >= 5 ? 'Aus Capture One (5 Sterne) bzw. von dir gewählt.' : 'Von dir gewählt.') : 'Automatisch: erstes Querformat.' ?> Ins Bild tippen = wichtigste Stelle für den Zuschnitt. Ändern: bei einem Bild unten auf „Titel“.</p>
          <form method="post" action="admin.php?a=job_focus&id=<?= $id ?>" class="jb-focus" id="focusForm"><?= csrf_field() ?>
            <input type="hidden" name="photo" value="<?= $cp['id'] ?>"><input type="hidden" name="x" value="<?= $cx ?>"><input type="hidden" name="y" value="<?= $cy ?>">
            <div class="jb-focusimg"><img src="<?= h(job_img($job, (int)$cp['id'])) ?>" alt="Titelbild"><i style="left:<?= $cx ?>%;top:<?= $cy ?>%"></i></div>
            <div class="jb-coverprev" style="background-image:url('<?= h(job_img($job, (int)$cp['id'])) ?>');background-position:<?= $cx ?>% <?= $cy ?>%" aria-label="So wirkt der Zuschnitt"></div>
          </form>
        </section>
        <?php endif; ?>

        <section class="card">
          <h2 style="margin-top:0">Kunde</h2>
          <?php job_client_form(row('SELECT * FROM job_clients WHERE id = ?', [$job['client_id']]), $id); ?>
        </section>

        <section class="card dangerzone">
          <h2 style="margin-top:0">Löschen</h2>
          <?php if (empty($job['delete_at'])): ?>
          <form method="post" action="admin.php?a=job_delete_plan&id=<?= $id ?>"><?= csrf_field() ?>
            <p class="small" style="margin-top:0">Der Kunde bekommt einen Hinweis, gelöscht wird nach der Frist. Bis dahin kannst du abbrechen.</p>
            <div class="row"><div class="shrink" style="width:110px"><label>Frist (Tage)</label><input type="number" name="days" min="1" max="90" value="<?= (int)setting('job_delete_days', '14') ?>"></div>
              <div><label style="font-weight:400;margin-top:24px"><input type="checkbox" name="notify" <?= filter_var($job['email'], FILTER_VALIDATE_EMAIL) ? 'checked' : 'disabled' ?>> Kunde per Mail informieren</label></div></div>
            <div class="actions"><button class="btn small ghost danger">Löschen planen</button></div>
          </form>
          <?php endif; ?>
          <details style="margin-top:10px"><summary class="small">Sofort löschen (ohne Mail, z. B. für Tests)</summary>
            <form method="post" action="admin.php?a=job_delete_now&id=<?= $id ?>"><?= csrf_field() ?>
              <label>Zum Bestätigen LÖSCHEN eintippen</label><input type="text" name="confirm" autocomplete="off">
              <div class="actions"><button class="btn small danger">Sofort löschen</button></div></form></details>
        </section>
      </aside>
    </div>
    <script>
    window.JB = {id: <?= $id ?>, csrf: <?= json_encode(csrf_token()) ?>};
    </script>
    <script src="assets/dropdir.js?v=1"></script>
    <script src="assets/jobadmin.js?v=1"></script>
    <?php
    admin_foot();
}

/** Retuscheliste: jedes gewählte Bild mit Punkten, Zeichnung und Kommentaren. Zum Arbeiten am Bildschirm (Drucken geht über den Browser). */
function view_job_retouch(array $job): void
{
    $sel = job_selection((int)$job['id']);
    admin_head('Retuscheliste · ' . $job['title'], 'dash');
    ?>
    <nav class="crumbs" aria-label="Pfad"><a href="admin.php?tab=jobs">Aufträge</a><span aria-hidden="true">›</span><a href="admin.php?a=job&id=<?= $job['id'] ?>"><?= h($job['client_name']) ?> · <?= h($job['title']) ?></a><span aria-hidden="true">›</span><b>Retuscheliste</b></nav>
    <h1>Retuscheliste <span class="muted small"><?= job_n(count($sel)) ?></span></h1>
    <p class="muted"><label style="font-weight:400;display:inline"><input type="checkbox" id="onlyNotes"> nur Bilder mit Kommentar oder Zeichnung</label> · <a href="admin.php?a=job_list&id=<?= $job['id'] ?>">Dateiliste (.txt)</a></p>
    <div class="jb-retouch">
    <?php $lastSet = null; foreach ($sel as $r): $has = $r['strokes'] || array_filter($r['points'], fn($p) => trim((string)($p['t'] ?? '')) !== '');
        $setKey = $r['set_day'] . '|' . $r['set_name'];
        if ($setKey !== $lastSet) { echo '<h2 class="jb-rset">' . h(trim($r['set_day'] . ' · ' . $r['set_name'], ' ·')) . '</h2>'; $lastSet = $setKey; } ?>
      <article class="jb-ritem<?= $has ? ' has' : '' ?>">
        <div class="jb-rimg">
          <img src="<?= h(job_img($job, (int)$r['id'], 't')) ?>" alt="" loading="lazy">
          <svg viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true"><?php foreach ($r['strokes'] as $s): ?><polyline points="<?= h(implode(' ', array_map(fn($q) => (float)$q[0] . ',' . (float)$q[1], (array)$s))) ?>" fill="none" stroke="#ff5a36" stroke-width="4" stroke-linecap="round" stroke-linejoin="round" vector-effect="non-scaling-stroke"/><?php endforeach; ?></svg>
          <?php foreach ($r['points'] as $i => $p): ?><span class="jb-pin" style="left:<?= (float)$p['x'] ?>%;top:<?= (float)$p['y'] ?>%"><?= $i + 1 ?></span><?php endforeach; ?>
        </div>
        <div class="jb-rtext">
          <b class="mono"><?= h($r['orig_name']) ?></b><?= (int)$r['round'] > 1 ? ' <span class="badge">' . (int)$r['round'] . '. Auswahl</span>' : '' ?>
          <?php if ($r['points']): ?><ol><?php foreach ($r['points'] as $p): ?><li><?= trim((string)($p['t'] ?? '')) !== '' ? h($p['t']) : '<span class="muted">(ohne Text)</span>' ?></li><?php endforeach; ?></ol><?php endif; ?>
          <?= $r['strokes'] ? '<p class="small muted">mit Zeichnung</p>' : '' ?>
          <?= !$has ? '<p class="small muted">kein Kommentar</p>' : '' ?>
        </div>
      </article>
    <?php endforeach; ?>
    </div>
    <script>(()=>{const c=document.getElementById('onlyNotes');c.addEventListener('change',()=>document.querySelectorAll('.jb-ritem:not(.has)').forEach(e=>e.hidden=c.checked));})();</script>
    <?php
    admin_foot();
}

/** Eigene Seite für die Mailtexte der Aufträge – getrennt von den Mailtexten der Kindergärten. */
function view_job_mails(): void
{
    admin_head('Mailtexte für Aufträge', 'dash');
    ?>
    <nav class="crumbs" aria-label="Pfad"><a href="admin.php?tab=jobs">Aufträge</a><span aria-hidden="true">›</span><b>Mailtexte</b></nav>
    <h1>Mailtexte für Aufträge</h1>
    <p class="muted">Nur für den Bereich Aufträge – die Mails an Eltern (Kindergärten &amp; Schulen) stehen unter Automatik und bleiben davon unberührt. Je Text eine Fassung mit „Sie“ und eine mit „Du“; welche gilt, steht beim Kunden.
      Platzhalter: <span class="mono">{name}</span> (Ansprechperson, sonst Kunde), <span class="mono">{kunde}</span>, <span class="mono">{auftrag}</span>, <span class="mono">{link}</span>, <span class="mono">{anzahl}</span>, <span class="mono">{bis}</span>, <span class="mono">{studio}</span>. Leer lassen bzw. unverändert = mitgelieferter Text.</p>
    <form method="post" action="admin.php?a=job_mails_save">
      <?= csrf_field() ?>
      <div class="card"><div class="row">
        <div class="shrink" style="width:220px"><label>Frist beim Löschen (Tage)</label><input type="number" name="job_delete_days" min="1" max="90" value="<?= (int)setting('job_delete_days', '14') ?>"></div>
        <div class="shrink" style="width:260px"><label>Fertige Bilder herunterladbar (Tage)</label><input type="number" name="job_finals_days" min="7" max="1095" value="<?= (int)setting('job_finals_days', '365') ?>"></div>
      </div></div>
      <?php foreach (JOB_MAIL_TEMPLATES as $k => $t): ?>
      <div class="card">
        <h2 style="margin-top:0"><?= h($t['label']) ?></h2>
        <div class="grid2">
          <?php foreach (['sie' => 'Sie', 'du' => 'Du'] as $sal => $sl):
            $s = setting('job_mail_subj_' . $k . '_' . $sal) ?: $t[$sal][0];
            $b = setting('job_mail_body_' . $k . '_' . $sal) ?: $t[$sal][1]; ?>
          <div><h3 style="margin-top:0"><?= $sl ?></h3>
            <label>Betreff</label><input type="text" name="subj[<?= $k ?>][<?= $sal ?>]" value="<?= h($s) ?>">
            <label>Text</label><textarea name="body[<?= $k ?>][<?= $sal ?>]" style="min-height:220px"><?= h($b) ?></textarea></div>
          <?php endforeach; ?>
        </div>
      </div>
      <?php endforeach; ?>
      <div class="actions"><button class="btn">Mailtexte speichern</button></div>
    </form>
    <?php
    admin_foot();
}

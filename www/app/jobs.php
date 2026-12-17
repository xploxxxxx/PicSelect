<?php
declare(strict_types=1);
// PicSelect 2.12 – Bereich „Aufträge“: Auswahlgalerie für Firmen, Architektur, Hochzeiten und Privatkunden (Ersatz für picdrop).
// Getrennt vom Kindergartenbereich: eigene Tabellen (job_*), eigene Mailtexte (Einstellungen „job_mail_*“), eigene Kundenseite (auftrag.php).

const JOB_SIZES = ['kompakt' => 'Kompakt (Firmen)', 'gross' => 'Groß (Hochzeiten)'];
const JOB_PRICE_MODES = ['aus' => 'Aus', 'stueck' => 'Stückpreis', 'pauschale' => 'Pauschale'];
const JOB_CLIENT_KINDS = ['firma' => 'Firma', 'privat' => 'Privat'];

/**
 * Mailtexte der Aufträge, je Anrede. Platzhalter: {name} (Ansprechperson oder Kunde), {kunde}, {auftrag}, {link},
 * {anzahl}, {bis}, {studio}. Eigene Fassungen stehen in den Einstellungen unter job_mail_subj_<art>_<anrede> / job_mail_body_<art>_<anrede>.
 */
const JOB_MAIL_TEMPLATES = [
    'link' => [
        'label' => 'Link zur Auswahl', 'head' => 'Ihre Bilder zur Auswahl', 'head_du' => 'Deine Bilder zur Auswahl', 'btn' => 'Zur Auswahl', 'btn_du' => 'Zur Auswahl',
        'sie' => ['Ihre Bilder zur Auswahl: {auftrag}', "Guten Tag {name},\n\ndie Bilder von „{auftrag}“ sind online. Bitte markieren Sie in der Galerie die Bilder, die wir bearbeiten sollen. Wünsche zur Bearbeitung können Sie direkt ins Bild schreiben oder zeichnen.\n\n{link}\n\nWenn alles passt, schicken Sie Ihre Auswahl mit „Auswahl verbindlich abschicken“ ab.\n\nMit freundlichen Grüßen\n{studio}"],
        'du' => ['Deine Bilder zur Auswahl: {auftrag}', "Hallo {name},\n\ndie Bilder von „{auftrag}“ sind online. Markiere in der Galerie einfach die Bilder, die ich bearbeiten soll. Wünsche zur Bearbeitung kannst du direkt ins Bild schreiben oder zeichnen.\n\n{link}\n\nWenn alles passt, schick deine Auswahl mit „Auswahl verbindlich abschicken“ ab.\n\nLiebe Grüße\n{studio}"],
    ],
    'reminder' => [
        'label' => 'Erinnerung', 'head' => 'Ihre Auswahl fehlt noch', 'head_du' => 'Deine Auswahl fehlt noch', 'btn' => 'Zur Auswahl', 'btn_du' => 'Zur Auswahl',
        'sie' => ['Erinnerung: Ihre Bildauswahl für {auftrag}', "Guten Tag {name},\n\nkurze Erinnerung: Für „{auftrag}“ fehlt uns noch Ihre Auswahl. Hier geht es zur Galerie:\n\n{link}\n\nMit freundlichen Grüßen\n{studio}"],
        'du' => ['Erinnerung: Deine Bildauswahl für {auftrag}', "Hallo {name},\n\nkurze Erinnerung: Für „{auftrag}“ fehlt mir noch deine Auswahl. Hier geht es zur Galerie:\n\n{link}\n\nLiebe Grüße\n{studio}"],
    ],
    'received' => [
        'label' => 'Auswahl erhalten (Bestätigung)', 'head' => 'Danke, Ihre Auswahl ist da', 'head_du' => 'Danke, deine Auswahl ist da', 'btn' => 'Auswahl ansehen', 'btn_du' => 'Auswahl ansehen',
        'sie' => ['Ihre Auswahl ist angekommen: {auftrag}', "Guten Tag {name},\n\nvielen Dank! Wir haben Ihre Auswahl für „{auftrag}“ erhalten ({anzahl}) und beginnen mit der Bearbeitung. Sobald alles fertig ist, bekommen Sie eine Mail.\n\n{link}\n\nMit freundlichen Grüßen\n{studio}"],
        'du' => ['Deine Auswahl ist angekommen: {auftrag}', "Hallo {name},\n\nvielen Dank! Ich habe deine Auswahl für „{auftrag}“ bekommen ({anzahl}) und beginne mit der Bearbeitung. Sobald alles fertig ist, bekommst du eine Mail.\n\n{link}\n\nLiebe Grüße\n{studio}"],
    ],
    'finals' => [
        'label' => 'Bilder fertig (Download)', 'head' => 'Ihre Bilder sind fertig', 'head_du' => 'Deine Bilder sind fertig', 'btn' => 'Bilder herunterladen', 'btn_du' => 'Bilder herunterladen',
        'sie' => ['Ihre Bilder sind fertig: {auftrag}', "Guten Tag {name},\n\ndie bearbeiteten Bilder von „{auftrag}“ sind fertig ({anzahl}). Sie können sie unter demselben Link herunterladen:\n\n{link}\n\nDer Download ist bis {bis} möglich.\n\nMit freundlichen Grüßen\n{studio}"],
        'du' => ['Deine Bilder sind fertig: {auftrag}', "Hallo {name},\n\ndie bearbeiteten Bilder von „{auftrag}“ sind fertig ({anzahl}). Du kannst sie unter demselben Link herunterladen:\n\n{link}\n\nDer Download ist bis {bis} möglich.\n\nLiebe Grüße\n{studio}"],
    ],
    'delete' => [
        'label' => 'Hinweis vor dem Löschen', 'head' => 'Ihre Bilder werden bald gelöscht', 'head_du' => 'Deine Bilder werden bald gelöscht', 'btn' => 'Jetzt herunterladen', 'btn_du' => 'Jetzt herunterladen',
        'sie' => ['Hinweis: Die Bilder von {auftrag} werden am {bis} gelöscht', "Guten Tag {name},\n\ndie Galerie „{auftrag}“ wird am {bis} gelöscht. Bitte laden Sie bis dahin alle Bilder herunter, die Sie noch brauchen:\n\n{link}\n\nSollen die Bilder länger bleiben, melden Sie sich bitte kurz.\n\nMit freundlichen Grüßen\n{studio}"],
        'du' => ['Hinweis: Die Bilder von {auftrag} werden am {bis} gelöscht', "Hallo {name},\n\ndie Galerie „{auftrag}“ wird am {bis} gelöscht. Lade bitte bis dahin alle Bilder herunter, die du noch brauchst:\n\n{link}\n\nSollen die Bilder länger bleiben, melde dich bitte kurz.\n\nLiebe Grüße\n{studio}"],
    ],
];

function job_or_404(int $id): array
{
    $j = row('SELECT j.*, c.name AS client_name, c.kind AS client_kind, c.salutation, c.contact, c.email FROM jobs j JOIN job_clients c ON c.id = j.client_id WHERE j.id = ?', [$id]);
    if (!$j) {
        http_response_code(404);
        exit('Auftrag nicht gefunden');
    }
    return $j;
}

function job_by_token(string $token): ?array
{
    $token = preg_replace('/[^a-f0-9]/', '', $token);
    if (strlen($token) < 16) {
        return null;
    }
    return row('SELECT j.*, c.name AS client_name, c.kind AS client_kind, c.salutation, c.contact, c.email FROM jobs j JOIN job_clients c ON c.id = j.client_id WHERE j.token = ? AND j.deleted_at IS NULL', [$token]);
}

/** Sie oder Du – je nach Kunde. */
function jt(array $job, string $sie, string $du): string
{
    return ($job['salutation'] ?? 'sie') === 'du' ? $du : $sie;
}

function job_url(array $job): string
{
    return base_url() . '/auftrag.php?k=' . $job['token'];
}

function job_dir(int $jobId, string $sub = ''): string
{
    $d = MEDIA_DIR . '/jobs/' . $jobId . ($sub !== '' ? '/' . $sub : '');
    if (!is_dir($d)) {
        @mkdir($d, 0775, true);
    }
    return $d;
}

/** Zahlen eines Auftrags: Bilder, Sets, Tage, gewählt, gewählt in dieser Runde, Kommentare, fertige Dateien. */
function job_stats(int $jobId): array
{
    $r = row("SELECT
        (SELECT COUNT(*) FROM job_photos WHERE job_id = :j) AS photos,
        (SELECT COUNT(*) FROM job_sets WHERE job_id = :j) AS sets,
        (SELECT COUNT(DISTINCT day) FROM job_sets WHERE job_id = :j AND day <> '') AS days,
        (SELECT COUNT(*) FROM job_picks WHERE job_id = :j) AS picked,
        (SELECT COUNT(*) FROM job_marks m JOIN job_picks p ON p.photo_id = m.photo_id WHERE m.job_id = :j AND (m.points <> '[]' OR m.strokes <> '[]')) AS marked,
        (SELECT COUNT(*) FROM job_finals WHERE job_id = :j) AS finals", [':j' => $jobId]);
    $r = array_map('intval', $r ?? []);
    $r['comments'] = 0;
    foreach (rows("SELECT m.points FROM job_marks m JOIN job_picks p ON p.photo_id = m.photo_id WHERE m.job_id = ?", [$jobId]) as $m) {
        $r['comments'] += count(array_filter(json_decode($m['points'], true) ?: [], fn($p) => trim((string)($p['t'] ?? '')) !== ''));
    }
    return $r;
}

/** Stand eines Auftrags für Liste und Schritte: [Schlüssel, Text, CSS-Klasse]. */
function job_status(array $job, ?array $st = null): array
{
    $st = $st ?? job_stats((int)$job['id']);
    if (!empty($job['deleted_at'])) {
        return ['geloescht', 'Gelöscht', 'storniert'];
    }
    if (!empty($job['delete_at'])) {
        return ['loeschen', 'Wird am ' . date_de($job['delete_at']) . ' gelöscht', 'storniert'];
    }
    if ($st['finals'] > 0) {
        return ['fertig', 'Fertig', 'bezahlt'];
    }
    if ((int)$job['locked']) {
        return ['auswahl', 'Auswahl da', 'offen'];
    }
    if ($st['photos'] === 0) {
        return ['vorschau', 'Vorschau hochladen', ''];
    }
    if (empty($job['sent_at'])) {
        return ['bereit', 'Link verschicken', ''];
    }
    return ['kunde', 'Beim Kunden', 'in_produktion'];
}

/** Preistext für den Kunden. $long = mit Rechnung („6 × 55 € = 330 €“). Leer, wenn die Preisanzeige aus ist. */
function job_price_text(array $job, int $n, bool $long = true): string
{
    $mode = $job['price_mode'] ?? 'aus';
    $p = (int)$job['price_cents'];
    $tax = ($job['client_kind'] ?? 'firma') === 'privat' ? 'inkl. MwSt.' : 'exkl. MwSt.';
    if ($mode === 'stueck' && $p > 0) {
        return $long ? $n . ' × ' . money($p) . ' = ' . money($n * $p) . ' ' . $tax : money($n * $p) . ' ' . $tax;
    }
    if ($mode === 'pauschale') {
        $inc = (int)$job['included'];
        $more = max(0, $n - $inc);
        if ($more === 0) {
            return $long ? $inc . ' Bilder inklusive' . ($n ? ', ' . $n . ' gewählt' : '') : $inc . ' Bilder inklusive';
        }
        return $long ? $inc . ' inklusive, ' . $more . ' weitere × ' . money($p) . ' = ' . money($more * $p) . ' ' . $tax : $inc . ' inklusive, ' . $more . ' extra: ' . money($more * $p);
    }
    return '';
}

function job_n(int $n): string
{
    return $n === 1 ? '1 Bild' : $n . ' Bilder';
}

/** Sterne aus dem XMP einer JPEG-Datei (Capture One schreibt xmp:Rating, wenn die Metadaten mit ausgegeben werden). */
function job_rating_from_jpeg(string $path): int
{
    $fh = @fopen($path, 'rb');
    if (!$fh) {
        return 0;
    }
    $head = (string)fread($fh, 262144);
    fclose($fh);
    if (preg_match('/xmp:Rating\s*=\s*["\'](-?\d)["\']/', $head, $m) || preg_match('/<xmp:Rating>\s*(-?\d)\s*</', $head, $m)) {
        return max(0, min(5, (int)$m[1]));
    }
    return 0;
}

/** Set suchen oder anlegen (Tag + Name). */
function job_set_for(int $jobId, string $day, string $name): int
{
    $day = trim($day);
    $name = trim($name) !== '' ? trim($name) : 'Bilder';
    $id = val('SELECT id FROM job_sets WHERE job_id = ? AND day = ? AND lower(name) = lower(?)', [$jobId, $day, $name]);
    if ($id) {
        return (int)$id;
    }
    $sort = (int)val('SELECT IFNULL(MAX(sort), 0) + 1 FROM job_sets WHERE job_id = ?', [$jobId]);
    q('INSERT INTO job_sets (job_id, day, name, sort) VALUES (?, ?, ?, ?)', [$jobId, $day, $name, $sort]);
    return (int)db()->lastInsertId();
}

/**
 * Ein hochgeladenes Bild in den Auftrag übernehmen: Vorschau-Original (max. 2400 px) speichern, Sterne lesen.
 * Gleicher Dateiname im selben Set = ersetzt das alte Bild (Auswahl und Kommentare bleiben).
 */
function job_add_photo(array $job, string $tmp, string $origName, int $setId, int $sort): array
{
    $info = @getimagesize($tmp);
    if (!$info || $info[2] !== IMAGETYPE_JPEG) {
        return ['error' => 'Keine JPEG-Datei'];
    }
    $rating = job_rating_from_jpeg($tmp);
    $file = bin2hex(random_bytes(10)) . '.jpg';
    $dst = job_dir((int)$job['id'], 'p') . '/' . $file;
    if (max($info[0], $info[1]) > 2400) {
        if (!make_preview($tmp, $dst, 2400, 90)) {
            return ['error' => 'Bild konnte nicht verkleinert werden'];
        }
    } elseif (!@copy($tmp, $dst)) {
        return ['error' => 'Speichern fehlgeschlagen'];
    }
    $sz = @getimagesize($dst) ?: $info;
    $old = row('SELECT * FROM job_photos WHERE job_id = ? AND set_id = ? AND orig_name = ?', [$job['id'], $setId, $origName]);
    if ($old) {
        job_photo_files_delete($old);
        q('UPDATE job_photos SET file = ?, width = ?, height = ?, rating = ? WHERE id = ?', [$file, $sz[0], $sz[1], $rating, $old['id']]);
        $pid = (int)$old['id'];
    } else {
        q('INSERT INTO job_photos (job_id, set_id, orig_name, file, width, height, rating, sort) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$job['id'], $setId, $origName, $file, $sz[0], $sz[1], $rating, $sort]);
        $pid = (int)db()->lastInsertId();
    }
    // 5 Sterne = Titelbild des Sets (das erste 5-Sterne-Bild eines Auftrags auch für den Auftrag), solange nichts von Hand gewählt ist
    if ($rating >= 5) {
        q('UPDATE job_sets SET cover_photo_id = ? WHERE id = ? AND cover_photo_id IS NULL', [$pid, $setId]);
        q('UPDATE jobs SET cover_photo_id = ? WHERE id = ? AND cover_photo_id IS NULL', [$pid, $job['id']]);
    }
    return ['ok' => true, 'id' => $pid, 'replaced' => (bool)$old, 'rating' => $rating];
}

function job_photo_files_delete(array $p): void
{
    @unlink(MEDIA_DIR . '/jobs/' . $p['job_id'] . '/p/' . $p['file']);
    foreach (glob(MEDIA_DIR . '/jobs/' . $p['job_id'] . '/c/' . (int)$p['id'] . '_*') ?: [] as $f) {
        @unlink($f);
    }
}

/** Bildvariante: t = Galerie (900 px), m = Großansicht (2000 px), a = Admin (480 px). Wasserzeichen, wenn beim Auftrag eingestellt. */
function job_variant(array $p, array $job, string $s): ?string
{
    $src = MEDIA_DIR . '/jobs/' . $p['job_id'] . '/p/' . $p['file'];
    if (!is_file($src)) {
        return null;
    }
    $max = ['t' => 900, 'm' => 2000, 'a' => 480][$s] ?? 900;
    $wm = (int)$job['watermark'] && $s !== 'a';
    $cache = job_dir((int)$p['job_id'], 'c') . '/' . (int)$p['id'] . '_' . $s . ($wm ? '_w' . setting('wm_version', '1') : '') . '_' . substr(md5($p['file']), 0, 6) . '.jpg';
    if (is_file($cache)) {
        return $cache;
    }
    $img = @imagecreatefromjpeg($src);
    if (!$img) {
        return null;
    }
    $w = imagesx($img);
    $h = imagesy($img);
    $sc = min(1, $max / max($w, $h));
    $dst = imagecreatetruecolor(max(1, (int)round($w * $sc)), max(1, (int)round($h * $sc)));
    imagecopyresampled($dst, $img, 0, 0, 0, 0, imagesx($dst), imagesy($dst), $w, $h);
    if ($wm) {
        apply_watermark($dst);
    }
    imagejpeg($dst, $cache, $s === 'a' ? 80 : 86);
    return $cache;
}

/** Titelbild: von Hand gewählt bzw. 5 Sterne, sonst das erste Querformat, sonst das erste Bild. [photo|null, x, y] */
function job_cover(array $job, ?array $set = null): array
{
    $ref = $set ?? $job;
    $where = $set ? 'set_id = ?' : 'job_id = ?';
    $arg = $set ? (int)$set['id'] : (int)$job['id'];
    if (!empty($ref['cover_photo_id'])) {
        $p = row("SELECT * FROM job_photos WHERE id = ? AND $where", [(int)$ref['cover_photo_id'], $arg]);
        if ($p) {
            return [$p, (int)$ref['cover_x'], (int)$ref['cover_y']];
        }
    }
    $p = row("SELECT p.* FROM job_photos p JOIN job_sets s ON s.id = p.set_id WHERE p.$where AND p.width > p.height ORDER BY s.sort, p.sort, p.id LIMIT 1", [$arg])
        ?? row("SELECT p.* FROM job_photos p JOIN job_sets s ON s.id = p.set_id WHERE p.$where ORDER BY s.sort, p.sort, p.id LIMIT 1", [$arg]);
    return [$p, 50, 50];
}

function job_photos(int $jobId): array
{
    return rows('SELECT p.*, s.name AS set_name, s.day AS set_day, s.sort AS set_sort FROM job_photos p JOIN job_sets s ON s.id = p.set_id WHERE p.job_id = ? ORDER BY s.sort, s.id, p.sort, p.orig_name', [$jobId]);
}

function job_sets(int $jobId): array
{
    return rows('SELECT * FROM job_sets WHERE job_id = ? ORDER BY sort, id', [$jobId]);
}

/** Gewählte Bilder mit Kommentaren und Zeichnungen (für Retuscheliste, Dateiliste, Mails). */
function job_selection(int $jobId): array
{
    $out = [];
    foreach (rows('SELECT p.*, s.name AS set_name, s.day AS set_day, k.round, m.points, m.strokes FROM job_picks k JOIN job_photos p ON p.id = k.photo_id
        JOIN job_sets s ON s.id = p.set_id LEFT JOIN job_marks m ON m.photo_id = p.id WHERE k.job_id = ? ORDER BY s.sort, s.id, p.sort, p.orig_name', [$jobId]) as $r) {
        $r['points'] = json_decode((string)($r['points'] ?? '[]'), true) ?: [];
        $r['strokes'] = json_decode((string)($r['strokes'] ?? '[]'), true) ?: [];
        $out[] = $r;
    }
    return $out;
}

/** Mailtext eines Auftrags (eigene Fassung aus den Einstellungen oder die mitgelieferte). [Betreff, Text] */
function job_mail_template(string $kind, string $sal, array $vars): array
{
    $sal = $sal === 'du' ? 'du' : 'sie';
    [$subj, $body] = JOB_MAIL_TEMPLATES[$kind][$sal];
    $s = setting('job_mail_subj_' . $kind . '_' . $sal);
    $b = setting('job_mail_body_' . $kind . '_' . $sal);
    $subj = $s !== '' ? $s : $subj;
    $body = $b !== '' ? $b : $body;
    $vars += ['studio' => setting('studio_name', 'Fotostudio')];
    $repl = [];
    foreach ($vars as $k => $v) {
        $repl['{' . $k . '}'] = (string)$v;
    }
    return [strtr($subj, $repl), strtr($body, $repl)];
}

/** Mail an den Kunden eines Auftrags (HTML im Aussehen der übrigen Mails). */
function job_send(array $job, string $kind, array $extra = []): bool
{
    $to = trim((string)$job['email']);
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return false;
    }
    $sal = $job['salutation'] === 'du' ? 'du' : 'sie';
    $link = job_url($job);
    $vars = $extra + [
        'name' => trim((string)$job['contact']) !== '' ? trim((string)$job['contact']) : $job['client_name'],
        'kunde' => $job['client_name'], 'auftrag' => $job['title'], 'link' => $link,
        'anzahl' => job_n((int)val('SELECT COUNT(*) FROM job_picks WHERE job_id = ?', [$job['id']])),
        'bis' => date_de($job['finals_until'] ?: $job['delete_at']),
    ];
    [$subj, $body] = job_mail_template($kind, $sal, $vars);
    $sig = setting('contact');
    $text = $body . ($sig !== '' ? "\n" . $sig : '') . "\n";
    $t = JOB_MAIL_TEMPLATES[$kind];
    [$html, $inline] = mail_layout($sal === 'du' ? $t['head_du'] : $t['head'], $body, $sal === 'du' ? $t['btn_du'] : $t['btn'], $link);
    return send_mail_html($to, $subj, $text, $html, $inline, 'job_' . $kind, 'job:' . $job['id']);
}

/** Alle Bilder, Auswahl und fertigen Dateien eines Auftrags löschen. Der Auftrag bleibt als „gelöscht“ in der Liste. */
function job_purge(int $jobId): void
{
    $dir = MEDIA_DIR . '/jobs/' . $jobId;
    if (is_dir($dir)) {
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $f) {
            $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
        }
        @rmdir($dir);
    }
    db()->beginTransaction();
    q('DELETE FROM job_picks WHERE job_id = ?', [$jobId]);
    q('DELETE FROM job_marks WHERE job_id = ?', [$jobId]);
    q('DELETE FROM job_finals WHERE job_id = ?', [$jobId]);
    q('DELETE FROM job_photos WHERE job_id = ?', [$jobId]);
    q('DELETE FROM job_sets WHERE job_id = ?', [$jobId]);
    q("UPDATE jobs SET deleted_at = datetime('now'), delete_at = NULL, cover_photo_id = NULL WHERE id = ?", [$jobId]);
    db()->commit();
}

/** Hintergrunddienst: geplante Löschungen ausführen (Frist abgelaufen). */
function jobs_tick(): void
{
    foreach (rows("SELECT id, title FROM jobs WHERE delete_at IS NOT NULL AND deleted_at IS NULL AND delete_at <= date('now')") as $j) {
        job_purge((int)$j['id']);
        worker_log('Auftrag „' . $j['title'] . '“ nach Ablauf der Frist gelöscht');
    }
}

function job_download_open(array $job): bool
{
    return !empty($job['finals_at']) && (empty($job['finals_until']) || time() <= strtotime($job['finals_until'] . ' 23:59:59'));
}

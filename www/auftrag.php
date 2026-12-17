<?php
declare(strict_types=1);
// PicSelect 2.12 – Auswahlgalerie eines Auftrags (Kundenseite). Eigene Seite, getrennt vom Elternbereich (index.php).
require __DIR__ . '/app/bootstrap.php';
header('X-Robots-Tag: noindex, nofollow');

$job = job_by_token((string)($_GET['k'] ?? ''));
$admin = is_admin();

// ---- Bilder ------------------------------------------------------------------
if (isset($_GET['img'])) {
    session_write_close();
    $s = (string)($_GET['s'] ?? 't');
    if (!in_array($s, ['t', 'm', 'a'], true) || ($s === 'a' && !$admin)) {
        $s = 't';
    }
    $p = $job ? row('SELECT * FROM job_photos WHERE id = ? AND job_id = ?', [(int)$_GET['img'], $job['id']]) : null;
    $file = $p ? job_variant($p, $job, $s) : null;
    if (!$file) {
        http_response_code(404);
        exit;
    }
    $etag = '"' . md5($file . filemtime($file)) . '"';
    header('Cache-Control: private, max-age=86400');
    header('ETag: ' . $etag);
    if (($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $etag) {
        http_response_code(304);
        exit;
    }
    header('Content-Type: image/jpeg');
    header('Content-Length: ' . filesize($file));
    readfile($file);
    exit;
}

// ---- fertige Dateien ---------------------------------------------------------------
if (isset($_GET['dl'])) {
    session_write_close();
    if (!$job || !job_download_open($job)) {
        http_response_code(404);
        exit('Der Download ist nicht mehr verfügbar.');
    }
    $finals = rows('SELECT * FROM job_finals WHERE job_id = ? ORDER BY orig_name', [$job['id']]);
    $path = fn(array $f) => MEDIA_DIR . '/jobs/' . $job['id'] . '/f/' . $f['file'];
    if ($_GET['dl'] === 'all') {
        if (!$finals) {
            http_response_code(404);
            exit;
        }
        $zip = job_dir((int)$job['id'], 'c') . '/fertig.zip';
        $newest = max(array_map(fn($f) => (int)@filemtime($path($f)), $finals));
        $sig = md5(implode('|', array_column($finals, 'file')));
        if (!is_file($zip) || filemtime($zip) < $newest || setting('job_zip_' . $job['id']) !== $sig) {
            $z = new ZipArchive();
            $z->open($zip . '.part', ZipArchive::CREATE | ZipArchive::OVERWRITE);
            foreach ($finals as $f) {
                if (is_file($path($f))) {
                    $z->addFile($path($f), $f['orig_name']);
                    $z->setCompressionName($f['orig_name'], ZipArchive::CM_STORE);
                }
            }
            $z->close();
            rename($zip . '.part', $zip);
            set_setting('job_zip_' . $job['id'], $sig);
        }
        $name = slug($job['client_name'] . ' ' . $job['title']) . '.zip';
        header('Content-Type: application/zip');
        header('Content-Length: ' . filesize($zip));
        header('Content-Disposition: attachment; filename="' . $name . '"');
        readfile($zip);
        exit;
    }
    $f = row('SELECT * FROM job_finals WHERE id = ? AND job_id = ?', [(int)$_GET['dl'], $job['id']]);
    if (!$f || !is_file($path($f))) {
        http_response_code(404);
        exit;
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path($f)) ?: 'application/octet-stream';
    header('Content-Type: ' . $mime);
    header('Content-Length: ' . filesize($path($f)));
    header('Content-Disposition: attachment; filename="' . str_replace('"', '', $f['orig_name']) . '"');
    readfile($path($f));
    exit;
}

// ---- Aktionen der Galerie (JSON) ---------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $out = function (array $d, int $code = 200) {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($d, JSON_UNESCAPED_UNICODE);
        exit;
    };
    if (!$job) {
        $out(['error' => 'Link ungültig'], 404);
    }
    if (!hash_equals(csrf_token(), (string)($_SERVER['HTTP_X_CSRF'] ?? ''))) {
        $out(['error' => 'Bitte die Seite neu laden.'], 400);
    }
    if ($admin) {
        $out(['error' => 'Admin-Ansicht: Hier wird nichts gespeichert.'], 403);
    }
    if ((int)$job['locked']) {
        $out(['error' => jt($job, 'Ihre Auswahl ist schon abgeschickt.', 'Deine Auswahl ist schon abgeschickt.'), 'locked' => true], 409);
    }
    $in = json_decode((string)file_get_contents('php://input'), true) ?: [];
    $do = (string)($in['do'] ?? '');
    $jid = (int)$job['id'];
    $pid = (int)($in['photo'] ?? 0);
    $photo = $pid ? row('SELECT id FROM job_photos WHERE id = ? AND job_id = ?', [$pid, $jid]) : null;
    $oldRound = fn() => (int)val('SELECT round FROM job_picks WHERE photo_id = ? AND round < ?', [$pid, (int)$job['round']]);
    if ($do === 'pick' && $photo) {
        if ($oldRound()) {
            $out(['error' => 'Schon abgeschickt'], 409);
        }
        if (!empty($in['on'])) {
            q('INSERT OR IGNORE INTO job_picks (photo_id, job_id, round) VALUES (?, ?, ?)', [$pid, $jid, (int)$job['round']]);
        } else {
            q('DELETE FROM job_picks WHERE photo_id = ?', [$pid]);
        }
        $out(['ok' => true]);
    }
    if ($do === 'mark' && $photo) {
        if ($oldRound()) {
            $out(['error' => 'Schon abgeschickt'], 409);
        }
        $pts = [];
        foreach (array_slice((array)($in['points'] ?? []), 0, 40) as $p) {
            $pts[] = ['x' => round(max(0, min(100, (float)($p['x'] ?? 0))), 1), 'y' => round(max(0, min(100, (float)($p['y'] ?? 0))), 1), 't' => mb_substr(trim((string)($p['t'] ?? '')), 0, 500)];
        }
        $strokes = [];
        foreach (array_slice((array)($in['strokes'] ?? []), 0, 40) as $s) {
            $line = [];
            foreach (array_slice((array)$s, 0, 600) as $q) {
                $line[] = [round(max(0, min(100, (float)($q[0] ?? 0))), 1), round(max(0, min(100, (float)($q[1] ?? 0))), 1)];
            }
            if (count($line) > 1) {
                $strokes[] = $line;
            }
        }
        q("INSERT INTO job_marks (photo_id, job_id, points, strokes, updated_at) VALUES (?, ?, ?, ?, datetime('now'))
           ON CONFLICT(photo_id) DO UPDATE SET points = excluded.points, strokes = excluded.strokes, updated_at = excluded.updated_at",
            [$pid, $jid, json_encode($pts, JSON_UNESCAPED_UNICODE), json_encode($strokes)]);
        $out(['ok' => true]);
    }
    if ($do === 'submit') {
        $n = (int)val('SELECT COUNT(*) FROM job_picks WHERE job_id = ?', [$jid]);
        if (!$n) {
            $out(['error' => jt($job, 'Bitte wählen Sie mindestens ein Bild aus.', 'Bitte wähl mindestens ein Bild aus.')], 400);
        }
        q("UPDATE jobs SET locked = 1, submitted_at = datetime('now') WHERE id = ?", [$jid]);
        $job = job_by_token($job['token']);
        if (filter_var($job['email'], FILTER_VALIDATE_EMAIL)) {
            job_send($job, 'received');
        }
        $adm = setting('admin_email');
        if (filter_var($adm, FILTER_VALIDATE_EMAIL)) {
            $st = job_stats($jid);
            send_mail($adm, 'Auswahl da: ' . $job['client_name'] . ' · ' . $job['title'],
                $job['client_name'] . ' hat die ' . ((int)$job['round'] > 1 ? (int)$job['round'] . '. ' : '') . 'Auswahl für „' . $job['title'] . '“ abgeschickt: ' . job_n($st['picked']) .
                ($st['comments'] ? ', ' . n_de($st['comments'], 'Kommentar', 'Kommentare') : '') . ".\n\n" . base_url() . '/admin.php?a=job&id=' . $jid . "\n", 'job_admin', 'job:' . $jid);
        }
        $out(['ok' => true, 'n' => $n]);
    }
    $out(['error' => 'Unbekannte Aktion'], 400);
}

// ---- Seite ---------------------------------------------------------------------------
$studio = setting('studio_name', 'Fotostudio');

function auftrag_head(string $title, string $studio): void
{
    ?><!doctype html>
<html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<meta name="robots" content="noindex,nofollow">
<title><?= h($title) ?> · <?= h($studio) ?></title>
<link rel="stylesheet" href="assets/auftrag.css?v=2">
<meta name="theme-color" content="#f4f5f4">
<script>(() => {
  let m = 'auto';
  try { m = localStorage.getItem('ps_theme') || 'auto'; } catch (e) {}
  const q = window.matchMedia ? matchMedia('(prefers-color-scheme: dark)') : null;
  const apply = () => {
    const dark = m === 'dark' || (m === 'auto' && q && q.matches);
    document.documentElement.classList.toggle('dark', dark);
    document.documentElement.dataset.theme = m;
    const tc = document.querySelector('meta[name="theme-color"]'); if (tc) tc.content = dark ? '#141716' : '#f4f5f4';
  };
  apply();
  if (q && q.addEventListener) q.addEventListener('change', apply);
  window.psTheme = () => { m = {auto: 'light', light: 'dark', dark: 'auto'}[m] || 'auto'; try { localStorage.setItem('ps_theme', m); } catch (e) {} apply(); };
})();</script>
</head><body class="ag">
<?php
}

if (!$job) {
    http_response_code(404);
    auftrag_head('Galerie', $studio);
    echo '<main class="ag-empty"><h1>Diese Galerie gibt es nicht (mehr).</h1><p>Der Link ist abgelaufen oder falsch. Bitte melden Sie sich bei uns.</p><p class="ag-muted">' . h($studio) . (setting('contact') !== '' ? ' · ' . h(setting('contact')) : '') . '</p></main></body></html>';
    exit;
}

if (!$admin) {
    q("UPDATE jobs SET opened = opened + 1, opened_at = datetime('now') WHERE id = ?", [$job['id']]);
}

$sets = job_sets((int)$job['id']);
$picks = [];
foreach (rows('SELECT photo_id, round FROM job_picks WHERE job_id = ?', [$job['id']]) as $r) {
    $picks[(int)$r['photo_id']] = (int)$r['round'];
}
$marks = [];
foreach (rows('SELECT * FROM job_marks WHERE job_id = ?', [$job['id']]) as $r) {
    $marks[(int)$r['photo_id']] = ['p' => json_decode($r['points'], true) ?: [], 's' => json_decode($r['strokes'], true) ?: []];
}
$photos = [];
foreach (job_photos((int)$job['id']) as $p) {
    $id = (int)$p['id'];
    $photos[] = ['id' => $id, 's' => (int)$p['set_id'], 'n' => pathinfo($p['orig_name'], PATHINFO_FILENAME), 'r' => round(max(1, (int)$p['width']) / max(1, (int)$p['height']), 4),
        'on' => isset($picks[$id]), 'old' => isset($picks[$id]) && $picks[$id] < (int)$job['round'], 'p' => $marks[$id]['p'] ?? [], 'k' => $marks[$id]['s'] ?? []];
}
$setData = [];
foreach ($sets as $s) {
    [$c, $cx, $cy] = job_cover($job, $s);
    $setData[] = ['id' => (int)$s['id'], 'day' => $s['day'], 'name' => $s['name'], 'c' => $c ? (int)$c['id'] : 0, 'x' => $cx, 'y' => $cy];
}
[$cover, $cvx, $cvy] = job_cover($job);
$finals = job_download_open($job) ? rows('SELECT * FROM job_finals WHERE job_id = ? ORDER BY orig_name', [$job['id']]) : [];
$expired = !empty($job['finals_at']) && !job_download_open($job);
$du = $job['salutation'] === 'du';
$T = [
    'pick' => 'auswählen', 'open' => 'groß ansehen', 'sel' => 'ausgewählt', 'of' => 'von',
    'img1' => '1 Bild', 'imgN' => '{n} Bilder', 'toOverview' => jt($job, 'Zur Übersicht', 'Zur Übersicht'),
    'chosen' => 'Ausgewählt ✓', 'choose' => 'Auswählen', 'sent' => 'Schon abgeschickt',
    'hintPoint' => jt($job, 'Tippen Sie ins Bild und schreiben Sie Ihren Wunsch dazu.', 'Tipp ins Bild und schreib deinen Wunsch dazu.'),
    'hintDraw' => jt($job, 'Zeichnen Sie mit Finger, Stift oder Maus ins Bild.', 'Zeichne mit Finger, Stift oder Maus ins Bild.'),
    'placeholder' => jt($job, 'Was sollen wir hier ändern?', 'Was soll ich hier ändern?'),
    'sketch' => 'Skizze', 'comment' => 'Kommentar',
    'submitConfirm' => jt($job, 'Auswahl jetzt verbindlich abschicken? Danach beginnen wir mit der Bearbeitung.', 'Auswahl jetzt verbindlich abschicken? Danach beginne ich mit der Bearbeitung.'),
    'none' => jt($job, 'Sie haben noch kein Bild ausgewählt.', 'Du hast noch kein Bild ausgewählt.'),
    'saveErr' => jt($job, 'Das hat nicht geklappt. Bitte prüfen Sie die Verbindung und versuchen Sie es nochmal.', 'Das hat nicht geklappt. Bitte prüf die Verbindung und versuch es nochmal.'),
    'adminRO' => 'Admin-Ansicht: Auswahl und Kommentare werden hier nicht gespeichert.',
    'earlier' => 'Schon abgeschickt',
];
$cfg = ['mode' => $job['price_mode'], 'price' => (int)$job['price_cents'], 'inc' => (int)$job['included'], 'tax' => $job['client_kind'] === 'privat' ? 'inkl. MwSt.' : 'exkl. MwSt.'];
auftrag_head($job['title'], $studio);
?>
<header class="ag-top"><span class="ag-brand"><?= h($studio) ?></span>
  <button type="button" class="ag-theme" onclick="psTheme()" aria-label="Darstellung umschalten (automatisch, hell, dunkel)" title="Darstellung: automatisch · hell · dunkel">
    <svg class="ti-auto" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 3a9 9 0 0 0 0 18z" fill="currentColor"/></svg>
    <svg class="ti-light" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>
    <svg class="ti-dark" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/></svg>
  </button>
</header>
<main class="ag-main ag-<?= h($job['size']) ?>" id="agMain">
  <div class="ag-hero"<?= $cover ? '' : ' data-empty' ?>>
    <?php if ($cover): ?><img src="auftrag.php?k=<?= h($job['token']) ?>&img=<?= (int)$cover['id'] ?>&s=m" alt="" style="object-position:<?= $cvx ?>% <?= $cvy ?>%"><?php endif; ?>
    <div class="ag-herotext"><div><?= h($job['client_name']) ?></div><h1><?= h($job['title']) ?></h1></div>
  </div>
  <div class="ag-wrap">
    <?php if ($admin): ?><div class="ag-note ag-warn"><?= h($T['adminRO']) ?> <a href="admin.php?a=job&id=<?= $job['id'] ?>">Zurück zum Admin</a></div><?php endif; ?>
    <?php if ($finals): ?>
    <section class="ag-finals">
      <h2><?= jt($job, 'Ihre fertigen Bilder', 'Deine fertigen Bilder') ?></h2>
      <p class="ag-muted"><?= n_de(count($finals), 'Datei', 'Dateien') ?> · Download bis <?= h(date_de($job['finals_until'])) ?></p>
      <a class="ag-btn" href="auftrag.php?k=<?= h($job['token']) ?>&dl=all">Alle herunterladen (ZIP)</a>
      <details><summary>Einzelne Dateien</summary><ul><?php foreach ($finals as $f): ?><li><a href="auftrag.php?k=<?= h($job['token']) ?>&dl=<?= (int)$f['id'] ?>"><?= h($f['orig_name']) ?></a> <span class="ag-muted"><?= number_format($f['bytes'] / 1048576, 1, ',', '.') ?> MB</span></li><?php endforeach; ?></ul></details>
    </section>
    <?php elseif ($expired): ?>
    <div class="ag-note"><?= jt($job, 'Der Download der fertigen Bilder ist abgelaufen. Bitte melden Sie sich, wenn Sie die Bilder noch brauchen.', 'Der Download der fertigen Bilder ist abgelaufen. Melde dich bitte, wenn du die Bilder noch brauchst.') ?></div>
    <?php endif; ?>
    <?php if (!empty($job['delete_at'])): ?><div class="ag-note ag-warn"><?= jt($job, 'Diese Galerie wird am ' . h(date_de($job['delete_at'])) . ' gelöscht. Bitte laden Sie bis dahin alles herunter, was Sie noch brauchen.', 'Diese Galerie wird am ' . h(date_de($job['delete_at'])) . ' gelöscht. Lade bitte bis dahin alles herunter, was du noch brauchst.') ?></div><?php endif; ?>
    <?php if ((int)$job['locked'] && !$finals): ?>
    <div class="ag-note ag-ok"><b><?= jt($job, 'Danke, Ihre Auswahl ist bei uns.', 'Danke, deine Auswahl ist bei mir.') ?></b> <?= jt($job, 'Wir bearbeiten die Bilder. Sobald alles fertig ist, bekommen Sie eine Mail und laden die Bilder hier herunter. Etwas vergessen? Bitte kurz melden, wir öffnen die Auswahl wieder.', 'Ich bearbeite die Bilder. Sobald alles fertig ist, bekommst du eine Mail und lädst die Bilder hier herunter. Etwas vergessen? Melde dich kurz, dann öffne ich die Auswahl wieder.') ?></div>
    <?php elseif (!(int)$job['locked'] && $photos): ?>
    <p class="ag-intro"><?= jt($job, 'Markieren Sie die Bilder, die wir bearbeiten sollen – mit dem Kästchen rechts oben. Im großen Bild können Sie Wünsche hineinschreiben oder -zeichnen.', 'Markier die Bilder, die ich bearbeiten soll – mit dem Kästchen rechts oben. Im großen Bild kannst du Wünsche hineinschreiben oder -zeichnen.') ?><?= (int)$job['round'] > 1 ? ' ' . jt($job, 'Schon abgeschickte Bilder sind fest markiert, neue kommen dazu.', 'Schon abgeschickte Bilder sind fest markiert, neue kommen dazu.') : '' ?></p>
    <?php endif; ?>
    <?php if ($photos): ?>
    <div class="ag-tools">
      <div class="ag-seg" role="group" aria-label="Ansicht" id="agView" hidden><button type="button" data-v="tage" aria-pressed="true">Nach Tagen</button><button type="button" data-v="themen" aria-pressed="false">Nach Themen</button></div>
      <button type="button" class="ag-toggle" id="agOnly" aria-pressed="false">Nur Auswahl</button>
    </div>
    <nav class="ag-sets" id="agSets" aria-label="Sets"></nav>
    <div id="agGallery"></div>
    <?php else: ?>
    <p class="ag-muted"><?= jt($job, 'Die Bilder sind noch nicht online. Sie bekommen eine Mail, sobald es so weit ist.', 'Die Bilder sind noch nicht online. Du bekommst eine Mail, sobald es so weit ist.') ?></p>
    <?php endif; ?>
  </div>
  <footer class="ag-foot"><?= h($studio) ?><?= setting('contact') !== '' ? ' · ' . h(setting('contact')) : '' ?><br><a href="index.php?p=datenschutz">Datenschutz</a> · <a href="index.php?p=impressum">Impressum</a></footer>
</main>
<?php if ($photos): ?>
<div class="ag-bar" id="agBar"<?= (int)$job['locked'] ? ' hidden' : '' ?>><div><b id="agCount"></b><span id="agPrice"></span></div><button type="button" class="ag-btn" id="agToOverview"><?= h($T['toOverview']) ?></button></div>

<div class="ag-lb" id="agLb" hidden role="dialog" aria-modal="true" aria-label="Bild groß">
  <div class="ag-lbhead"><button type="button" class="ag-link" id="lbClose">Zur Galerie</button><div class="ag-lbinfo"><b id="lbName"></b><span id="lbPos"></span></div></div>
  <div class="ag-lbbody">
    <div class="ag-lbstage"><div class="ag-sheet" id="lbSheet"><img id="lbImg" alt="" draggable="false"><svg id="lbSvg" viewBox="0 0 100 100" preserveAspectRatio="none" role="img" aria-label="Zeichenfläche über dem Bild"></svg><div id="lbPins"></div></div></div>
    <div class="ag-lbside">
      <div class="ag-lbtools" id="lbTools"><button type="button" class="ag-toggle" id="toolPoint" aria-pressed="true">Punkt setzen</button><button type="button" class="ag-toggle" id="toolDraw" aria-pressed="false">Zeichnen</button><button type="button" class="ag-toggle" id="toolUndo">Rückgängig</button></div>
      <p class="ag-muted ag-small" id="lbHint"></p>
      <div class="ag-notes" id="lbNotes"></div>
      <div class="ag-lbnav"><button type="button" class="ag-sq" id="lbPrev" aria-label="Voriges Bild"><svg width="18" height="18" viewBox="0 0 18 18" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M11.5 3.5L6 9l5.5 5.5"/></svg></button>
        <button type="button" class="ag-pick" id="lbPick" aria-pressed="false"></button>
        <button type="button" class="ag-sq" id="lbNext" aria-label="Nächstes Bild"><svg width="18" height="18" viewBox="0 0 18 18" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6.5 3.5L12 9l-5.5 5.5"/></svg></button></div>
    </div>
  </div>
</div>

<div class="ag-ov" id="agOv" hidden role="dialog" aria-modal="true" aria-labelledby="ovTitle">
  <div class="ag-ovhead"><button type="button" class="ag-link" id="ovBack">Zurück zur Galerie</button><h1 id="ovTitle"><?= jt($job, 'Ihre Auswahl', 'Deine Auswahl') ?></h1></div>
  <div class="ag-ovlist" id="ovList"></div>
  <div class="ag-ovfoot"><div class="ag-ovsum"><span id="ovCount"></span><span id="ovPrice"></span></div>
    <button type="button" class="ag-btn ag-big" id="ovSubmit">Auswahl verbindlich abschicken</button>
    <p class="ag-muted ag-small"><?= jt($job, 'Danach beginnen wir mit der Bearbeitung. Weitere Bilder können Sie später als zweite Auswahl dazunehmen – kurz melden genügt.', 'Danach beginne ich mit der Bearbeitung. Weitere Bilder kannst du später als zweite Auswahl dazunehmen – kurz melden genügt.') ?></p></div>
</div>

<div class="ag-ov ag-thanks" id="agThanks" hidden role="dialog" aria-modal="true" aria-labelledby="thTitle">
  <div class="ag-thanksin"><h1 id="thTitle"><?= jt($job, 'Danke, Ihre Auswahl ist da.', 'Danke, deine Auswahl ist da.') ?></h1>
    <p id="thText"></p><p><?= jt($job, 'Sobald alles bearbeitet ist, bekommen Sie eine Mail. Die fertigen Bilder laden Sie dann hier unter demselben Link herunter.', 'Sobald alles bearbeitet ist, bekommst du eine Mail. Die fertigen Bilder lädst du dann hier unter demselben Link herunter.') ?></p>
    <button type="button" class="ag-btn" onclick="location.reload()">Zur Galerie</button></div>
</div>
<div class="ag-toast" id="agToast" role="status" aria-live="polite"></div>
<script>
window.AG = <?= json_encode([
    'k' => $job['token'], 'csrf' => csrf_token(), 'locked' => (bool)(int)$job['locked'], 'ro' => $admin || (int)$job['locked'] === 1,
    'size' => $job['size'], 'sets' => $setData, 'photos' => $photos, 'price' => $cfg, 'T' => $T,
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
</script>
<script src="assets/auftrag.js?v=1"></script>
<?php endif; ?>
</body></html>

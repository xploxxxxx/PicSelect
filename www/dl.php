<?php
declare(strict_types=1);
// Download der fertig bearbeiteten Dateien über den Link aus der E-Mail
require __DIR__ . '/app/bootstrap.php';
session_write_close();
header('X-Robots-Tag: noindex, nofollow');

$token = preg_replace('/[^a-f0-9]/', '', (string)($_GET['t'] ?? ''));
$d = $token ? row('SELECT d.*, o.order_no, o.child_id, o.kg_id FROM deliveries d JOIN orders o ON o.id = d.order_id WHERE d.token = ?', [$token]) : null;
if (!$d || ($d['expires_at'] && time() > strtotime($d['expires_at'] . ' 23:59:59'))) {
    if (($_GET['s'] ?? '') === 't') {
        http_response_code(404);
        exit;
    }
    // verständliche Seite im Eltern-Layout statt nackter Fehlermeldung
    header('Location: index.php?p=download&d=' . $token, true, 302);
    exit;
}
$ids = order_digital_photos((int)$d['order_id']);
$ph = $ids ? implode(',', array_fill(0, count($ids), '?')) : '0';
$photos = [];
foreach (rows("SELECT * FROM photos WHERE id IN ($ph) AND final_file IS NOT NULL", $ids) as $p) {
    $photos[(int)$p['id']] = $p;
}
$child = row('SELECT * FROM children WHERE id = ?', [$d['child_id']]);
$kg = row('SELECT * FROM kindergartens WHERE id = ?', [$d['kg_id']]);
$fileName = fn(array $p) => pathinfo($p['orig_name'], PATHINFO_FILENAME) . '.jpg';

if (!empty($_GET['zip'])) {
    if (!$photos) {
        http_response_code(404);
        exit;
    }
    $zipPath = MEDIA_DIR . '/cache/dl_' . $token . '.zip';
    $newest = max(array_map(fn($p) => (int)@filemtime(MEDIA_DIR . '/finals/' . $p['final_file']), $photos));
    if (!is_file($zipPath) || filemtime($zipPath) < $newest) {
        $zip = new ZipArchive();
        $zip->open($zipPath . '.part', ZipArchive::CREATE | ZipArchive::OVERWRITE);
        foreach ($photos as $p) {
            $zip->addFile(MEDIA_DIR . '/finals/' . $p['final_file'], $fileName($p));
            $zip->setCompressionName($fileName($p), ZipArchive::CM_STORE);
        }
        $zip->close();
        rename($zipPath . '.part', $zipPath);
    }
    q('UPDATE deliveries SET downloads = downloads + 1, last_download_at = CURRENT_TIMESTAMP WHERE id = ?', [$d['id']]);
    $name = slug(($kg['name'] ?? 'Fotos') . ' ' . ($child ? trim($child['first_name'] . ' ' . $child['last_name']) : $d['order_no'])) . '.zip';
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="' . $name . '"');
    header('Content-Length: ' . filesize($zipPath));
    readfile($zipPath);
    exit;
}

$pid = (int)($_GET['p'] ?? 0);
if (!isset($photos[$pid])) {
    http_response_code(404);
    exit;
}
$p = $photos[$pid];
$src = MEDIA_DIR . '/finals/' . $p['final_file'];
if (($_GET['s'] ?? '') === 't') { // kleine Vorschau
    $thumb = MEDIA_DIR . '/cache/final_' . $pid . '_t.jpg';
    if (!is_file($thumb) || filemtime($thumb) < filemtime($src)) {
        make_preview($src, $thumb, 600, 82);
    }
    header('Content-Type: image/jpeg');
    header('Cache-Control: private, max-age=3600');
    readfile($thumb);
    exit;
}
q('UPDATE deliveries SET downloads = downloads + 1, last_download_at = CURRENT_TIMESTAMP WHERE id = ?', [$d['id']]);
header('Content-Type: image/jpeg');
header('Content-Disposition: attachment; filename="' . $fileName($p) . '"');
header('Content-Length: ' . filesize($src));
readfile($src);

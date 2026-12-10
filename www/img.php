<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';
session_write_close();

// Vorschau eines Bildes aus dem Import-Ordner (nur Admin, für die Prüfung der Zuordnung)
if (isset($_GET['if'])) {
    $f = is_admin() ? row('SELECT * FROM import_files WHERE id = ?', [(int)$_GET['if']]) : null;
    $src = $f ? SYNC_IMPORT . '/' . $f['rel_path'] : '';
    if (!$f || !is_file($src)) {
        http_response_code(404);
        exit;
    }
    $size = ($_GET['s'] ?? '') === 'm' ? 1400 : 240;
    $cache = MEDIA_DIR . '/cache/if_' . $f['id'] . '_' . $size . '.jpg';
    if (!is_file($cache) && !make_preview($src, $cache, $size, 80)) {
        http_response_code(500);
        exit;
    }
    header('Content-Type: image/jpeg');
    header('Cache-Control: private, max-age=86400');
    readfile($cache);
    exit;
}

$id = (int)($_GET['id'] ?? 0);
$s = $_GET['s'] ?? 't';
if (!in_array($s, ['t', 'm', 'a'], true)) {
    $s = 't';
}
$p = row('SELECT * FROM photos WHERE id = ?', [$id]);
if (!$p) {
    http_response_code(404);
    exit;
}

$allowed = false;
if (is_admin()) {
    $allowed = true;
} elseif ($s !== 'a' && !(int)$p['hidden']) {
    $kids = array_map('intval', $_SESSION['children'] ?? []);
    if ($kids) {
        $ph = implode(',', array_fill(0, count($kids), '?'));
        if ($p['child_id'] && in_array((int)$p['child_id'], $kids, true)) {
            $allowed = true;
        } elseif ($p['group_id']) {
            $allowed = (bool)val("SELECT 1 FROM children WHERE id IN ($ph) AND group_id = ?", array_merge($kids, [(int)$p['group_id']]));
        }
        if ($allowed) {
            $kg = row('SELECT * FROM kindergartens WHERE id = ?', [$p['kg_id']]);
            $allowed = $kg && gallery_open($kg);
        }
    }
}
if (!$allowed) {
    http_response_code(403);
    exit;
}

$file = !empty($_GET['bw']) ? photo_variant_bw($p, $s) : photo_variant($p, $s);
if (!$file) {
    http_response_code(500);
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

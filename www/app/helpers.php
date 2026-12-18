<?php
declare(strict_types=1);

const CODE_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; // ohne 0/O, 1/I

function h($s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function setting(string $k, string $default = ''): string
{
    if (!isset($GLOBALS['KF_SETTINGS'])) {
        $GLOBALS['KF_SETTINGS'] = [];
        foreach (rows('SELECT k, v FROM settings') as $r) {
            $GLOBALS['KF_SETTINGS'][$r['k']] = (string)$r['v'];
        }
    }
    return $GLOBALS['KF_SETTINGS'][$k] ?? $default;
}

function set_setting(string $k, string $v): void
{
    q('INSERT INTO settings (k, v) VALUES (?, ?) ON CONFLICT(k) DO UPDATE SET v = excluded.v', [$k, $v]);
    if (isset($GLOBALS['KF_SETTINGS'])) {
        $GLOBALS['KF_SETTINGS'][$k] = $v;
    }
}

/** Einstellungen neu laden (der Hintergrunddienst läuft dauerhaft). */
function settings_reload(): void
{
    unset($GLOBALS['KF_SETTINGS']);
}

function base_url(): string
{
    global $CONFIG;
    $saved = setting('base_url');
    if ($saved !== '') {
        return rtrim($saved, '/');
    }
    if (!empty($CONFIG['base_url'])) {
        return $CONFIG['base_url'];
    }
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    return ($https ? 'https' : 'http') . '://' . $host . $dir;
}

function money(int $cents): string
{
    return bidi_ltr(number_format($cents / 100, 2, ',', '.') . "\u{00A0}€"); // geschütztes Leerzeichen: „€“ bricht nicht allein um
}

function parse_money(string $s): int
{
    $s = trim(str_replace(['€', ' '], '', $s));
    if (strpos($s, ',') !== false) {
        $s = str_replace('.', '', $s);
        $s = str_replace(',', '.', $s);
    }
    return (int)round(((float)$s) * 100);
}

function gen_code(): string
{
    do {
        $c = '';
        for ($i = 0; $i < 8; $i++) {
            $c .= CODE_ALPHABET[random_int(0, strlen(CODE_ALPHABET) - 1)];
        }
        $exists = val('SELECT 1 FROM children WHERE code = ? UNION SELECT 1 FROM groups_ WHERE code = ?', [$c, $c]);
    } while ($exists);
    return $c;
}

function fmt_code(string $c): string
{
    return substr($c, 0, 4) . '-' . substr($c, 4);
}

function norm_code(string $c): string
{
    return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $c));
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
}

function check_csrf(): void
{
    $t = $_POST['csrf'] ?? ($_SERVER['HTTP_X_CSRF'] ?? '');
    if (!hash_equals(csrf_token(), (string)$t)) {
        http_response_code(400);
        exit('Ungültiges Formular-Token. Bitte Seite neu laden.');
    }
}

function redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}

function flash(?string $msg = null, string $type = 'ok')
{
    if ($msg !== null) {
        $_SESSION['flash'][] = [$type, $msg];
        return null;
    }
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

function render_flash(): string
{
    $out = '';
    foreach (flash() as [$t, $m]) {
        $out .= '<div class="flash flash-' . h($t) . '">' . h($m) . '</div>';
    }
    return $out;
}

function client_ip(): string
{
    return (string)($GLOBALS['KF_CLIENT_IP'] ?? ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'));
}

function is_admin(): bool
{
    return !empty($_SESSION['admin_id']);
}

function child_name(array $c): string
{
    $n = trim(($c['first_name'] ?? '') . ' ' . ($c['last_name'] ?? ''));
    return $n !== '' ? $n : t('Karte') . ' ' . fmt_code($c['code']);
}

function date_de(?string $d): string
{
    if (!$d) {
        return '';
    }
    $t = strtotime($d);
    return $t ? date('d.m.Y', $t) : $d;
}

function ordering_open(array $kg): bool
{
    if (!(int)$kg['active']) {
        return false;
    }
    if (!empty($kg['order_deadline'])) {
        return time() <= reorder_until_ts($kg); // nach dem Bestellschluss noch das kurze Nachbestell-Fenster
    }
    return true;
}

/** Ende des Bestellschlusses (Zeitstempel) oder 0, wenn keiner gesetzt ist. */
function deadline_ts(array $kg): int
{
    return !empty($kg['order_deadline']) ? (int)strtotime($kg['order_deadline'] . ' 23:59:59') : 0;
}

/** Ende des Nachbestell-Fensters: Bestellschluss + reorder_days (0 = kein Fenster). */
function reorder_until_ts(array $kg): int
{
    $d = deadline_ts($kg);
    if ($d && (string)$kg['order_deadline'] < setting('reorder_from', '')) {
        return $d; // Bestellschluss vor dem Update auf 2.11: kein Fenster
    }
    return $d ? $d + max(0, (int)setting('reorder_days', '7')) * 86400 : 0;
}

/** Läuft gerade das Nachbestell-Fenster (Bestellschluss vorbei, Fenster noch offen)? */
function is_reorder(array $kg): bool
{
    $d = deadline_ts($kg);
    return $d && time() > $d && time() <= reorder_until_ts($kg);
}

/** Letzter Tag, an dem noch bestellt werden kann (im Nachbestell-Fenster dessen Ende). */
function order_end_date(array $kg): string
{
    return is_reorder($kg) ? date('Y-m-d', reorder_until_ts($kg)) : (string)($kg['order_deadline'] ?? '');
}

/** Aufschlag für eine Nachbestellung in Cent (0 = keiner). */
function reorder_fee_cents(array $kg): int
{
    return is_reorder($kg) ? max(0, (int)setting('reorder_fee_cents', '0')) : 0;
}

function gallery_open(array $kg): bool
{
    if (!(int)$kg['active'] || (array_key_exists('published_at', $kg) && empty($kg['published_at']))) {
        return false; // erst online, wenn im Admin freigegeben
    }
    $off = (int)setting('gallery_offline_days', '14');
    if ($off > 0 && !empty($kg['order_deadline']) && time() > strtotime($kg['order_deadline'] . ' 23:59:59') + $off * 86400) {
        return false; // DSGVO: Galerie geht automatisch offline (Download-Bereich bleibt erreichbar)
    }
    return true; // ohne Bestellschluss bleibt die Galerie online, bis du sie offline nimmst
}

/**
 * Ziel eines Imports zerlegen: „child:12“, „group:3“ oder für Geschwister „child:12+15“.
 * Gibt [['child', 12], ['child', 15]] zurück, bei ungültigem Ziel [].
 */
function target_parts(string $target): array
{
    if (!preg_match('/^(child|group):(\d+(?:\+\d+)*)$/', $target, $m) || ($m[1] === 'group' && str_contains($m[2], '+'))) {
        return [];
    }
    return array_map(fn($id) => [$m[1], (int)$id], array_values(array_unique(explode('+', $m[2]))));
}

/** Wann die Galerie automatisch offline geht, als Satz für den Admin. */
function gallery_offline_info(array $kg): string
{
    $off = (int)setting('gallery_offline_days', '14');
    if (empty($kg['order_deadline'])) {
        return 'Kein Bestellschluss eingetragen: Galerie bleibt online, bis du sie offline nimmst';
    }
    if ($off <= 0) {
        return 'Keine Frist eingestellt: Galerie bleibt online, bis du sie offline nimmst';
    }
    $day = date('d.m.Y', strtotime($kg['order_deadline'] . " +$off days"));
    $past = time() > strtotime($kg['order_deadline'] . ' 23:59:59') + $off * 86400;
    return 'Galerie ' . ($past ? 'ist offline seit' : 'geht offline am') . ' ' . $day . ' (' . $off . ' Tage nach Bestellschluss)';
}

function photo_path(array $p): string
{
    return MEDIA_DIR . '/photos/' . $p['file'];
}

/**
 * Liefert den Pfad einer (gecachten) Bildvariante.
 * $size: 't' = Vorschau 480px, 'm' = Großansicht 2000px, beide mit Wasserzeichen.
 *        'a' = Admin-Vorschau 480px ohne Wasserzeichen.
 */
/** Schwarz-Weiß-Vorschau (für Produkte mit „Vorschau in Schwarz-Weiß“) – einfache Graustufen, die Ausarbeitung macht das Studio. */
function photo_variant_bw(array $p, string $size): ?string
{
    $src = photo_variant($p, $size);
    if (!$src) {
        return null;
    }
    $dst = substr($src, 0, -4) . '_bw.jpg';
    if (is_file($dst) && filemtime($dst) >= filemtime($src)) {
        return $dst;
    }
    $img = @imagecreatefromjpeg($src);
    if (!$img) {
        return null;
    }
    imagefilter($img, IMG_FILTER_GRAYSCALE);
    imagejpeg($img, $dst, 82);
    return $dst;
}

function photo_variant(array $p, string $size): ?string
{
    // Seit 2.7 bleibt die Vorschau vom Import: fertige Dateien (Datei-Download) sind nur für den Download-Link der Eltern
    $final = '';
    $src = photo_path($p);
    if (!is_file($src) && !empty($p['final_file']) && is_file(MEDIA_DIR . '/finals/' . $p['final_file'])) {
        $src = $final = MEDIA_DIR . '/finals/' . $p['final_file']; // nur falls das Original fehlt
    }
    if (!is_file($src)) {
        return null;
    }
    $max = $size === 'm' ? 2000 : 480;
    $wm = $size !== 'a';
    $ver = setting('wm_version', '1');
    // Kennzeichen der Originaldatei im Namen: eine alte Vorschau passt nie zu einem neuen Foto mit derselben Nummer
    $fp = substr(md5($src . '|' . (int)@filesize($src) . '|' . (int)@filemtime($src)), 0, 8);
    $cache = MEDIA_DIR . '/cache/' . $p['id'] . '_' . $size . ($wm ? '_v' . $ver : '') . '_' . $fp . '.jpg';
    if (is_file($cache)) {
        return $cache;
    }
    $img = @imagecreatefromjpeg($src);
    if (!$img) {
        return null;
    }
    $w = imagesx($img);
    $hgt = imagesy($img);
    $scale = min(1, $max / max($w, $hgt));
    $nw = max(1, (int)round($w * $scale));
    $nh = max(1, (int)round($hgt * $scale));
    $dst = imagecreatetruecolor($nw, $nh);
    imagecopyresampled($dst, $img, 0, 0, 0, 0, $nw, $nh, $w, $hgt);
    if ($wm) {
        $code = '';
        if (setting('watermark_code', '0') === '1' && !empty($p['child_id'])) { // persönliches Wasserzeichen: Kartencode des Kindes
            $code = fmt_code((string)val('SELECT code FROM children WHERE id = ?', [(int)$p['child_id']]));
        }
        apply_watermark($dst, $code);
    }
    imagejpeg($dst, $cache, 82);
    return $cache;
}

/**
 * Einstellungen des Wasserzeichens (2.12.2). Stil „schrift“ (Schriftzug schräg, wiederholt) oder „waben“ (Wabenmuster);
 * die alten Werte a/b/d werden übernommen (d → Wabenmuster). Deckkraft 10–60 %, Logo-Größe 20–60 % der Bildbreite,
 * Logo-Position unten (unteres Drittel) / mitte / rechts (unten rechts), Logo ausblenden.
 */
function wm_config(array $over = []): array
{
    $style = setting('watermark_style', 'a');
    $style = in_array($style, ['b', 'd', 'waben'], true) ? 'waben' : 'schrift';
    $op = setting('watermark_opacity', '');
    if ($op === '') { // bisher leicht/mittel/kräftig
        $op = (string)([1 => 21, 2 => 37, 3 => 54][max(1, min(3, (int)setting('watermark_strength', '2')))]);
    }
    $c = [
        'style' => $style,
        'opacity' => (int)$op,
        'size' => (int)setting('watermark_logo_size', '35'),
        'pos' => setting('watermark_logo_pos', 'unten'),
        'hide' => setting('watermark_logo_hide', '0') === '1',
        'text' => trim(setting('watermark_text', 'MUSTER')),
    ];
    $c = array_merge($c, $over);
    $c['style'] = $c['style'] === 'waben' ? 'waben' : 'schrift';
    $c['opacity'] = max(10, min(60, (int)$c['opacity']));
    $c['size'] = max(20, min(60, (int)$c['size']));
    $c['pos'] = in_array($c['pos'], ['unten', 'mitte', 'rechts'], true) ? $c['pos'] : 'unten';
    return $c;
}

/**
 * Wasserzeichen in eine Vorschau (2.12.2): Schriftzug oder Wabenmuster dezent übers ganze Bild,
 * Logo (und beim Wabenmuster der Text) im unteren Drittel, in der Mitte oder unten rechts, mit derselben Deckkraft.
 * $code = Kartencode für das persönliche Wasserzeichen. $cfg = abweichende Einstellungen (Vorschau im Admin).
 */
function apply_watermark($img, string $code = '', ?array $cfg = null): void
{
    $c = $cfg ?? wm_config();
    $w = imagesx($img);
    $hgt = imagesy($img);
    imagealphablending($img, true);
    $op = $c['opacity'] / 100;
    $alpha = (int)round(127 * (1 - $op)); // GD: 0 = deckend, 127 = durchsichtig
    $font = APP_DIR . '/fonts/DejaVuSans-Bold.ttf';
    $ttf = function_exists('imagettftext') && is_file($font);
    $text = (string)$c['text'];
    $white = imagecolorallocatealpha($img, 255, 255, 255, $alpha);
    $dark = imagecolorallocatealpha($img, 0, 0, 0, min(127, $alpha + 30));
    $short = min($w, $hgt);

    // Stelle für Logo bzw. Text: Mittelpunkt (x, y)
    $anchor = function (int $bw, int $bh) use ($c, $w, $hgt): array {
        if ($c['pos'] === 'mitte') {
            return [(int)($w / 2), (int)($hgt / 2)];
        }
        if ($c['pos'] === 'rechts') {
            $m = (int)(min($w, $hgt) * 0.05);
            return [$w - $m - (int)($bw / 2), $hgt - $m - (int)($bh / 2)];
        }
        return [(int)($w / 2), (int)min($hgt * 0.78, $hgt - $bh / 2 - $hgt * 0.04)];
    };

    if ($c['style'] === 'waben') {
        $r = max(14, (int)($short / 16));
        $line = imagecolorallocatealpha($img, 255, 255, 255, $alpha);
        imagesetthickness($img, max(1, (int)round($r / 16)));
        $hw = sqrt(3) * $r;
        for ($row = -1; $row * 1.5 * $r < $hgt + $r; $row++) {
            for ($col = -1; $col * $hw < $w + $hw; $col++) {
                $cx = $col * $hw + ($row % 2 ? $hw / 2 : 0);
                $cy = $row * 1.5 * $r;
                $pts = [];
                for ($i = 0; $i < 6; $i++) {
                    $a = deg2rad(60 * $i + 30);
                    $pts[] = (int)round($cx + $r * cos($a));
                    $pts[] = (int)round($cy + $r * sin($a));
                }
                imagepolygon($img, $pts, $line);
            }
        }
        imagesetthickness($img, 1);
    } elseif (($text !== '' || $code !== '') && $ttf) {
        // Schriftzug schräg (30°), Abstände aus der echten Textbreite: nichts überlappt
        $str = trim($text . ($code !== '' ? ' · ' . $code : ''), ' ·');
        $size = max(10, (int)($short / 22));
        $bb = imagettfbbox($size, 0, $font, $str);
        $tw = abs($bb[2] - $bb[0]);
        $th = abs($bb[7] - $bb[1]);
        $stepU = $tw + $size * 3;     // Abstand entlang der Schrift
        $stepV = $th * 4.5;           // Abstand zwischen den Zeilen
        $ang = deg2rad(30);
        $du = [cos($ang), -sin($ang)]; // Schreibrichtung (GD dreht gegen den Uhrzeigersinn)
        $dv = [sin($ang), cos($ang)];  // senkrecht dazu
        $diag = (int)hypot($w, $hgt);
        for ($v = -$diag; $v <= $diag; $v += $stepV) {
            $odd = ((int)round($v / $stepV)) % 2 ? $stepU / 2 : 0;
            for ($u = -$diag; $u <= $diag; $u += $stepU) {
                $x = (int)round($w / 2 + ($u + $odd) * $du[0] + $v * $dv[0]);
                $y = (int)round($hgt / 2 + ($u + $odd) * $du[1] + $v * $dv[1]);
                if ($x < -$tw || $x > $w + $tw || $y < -$tw || $y > $hgt + $tw) {
                    continue;
                }
                imagettftext($img, $size, 30, $x + 1, $y + 1, $dark, $font, $str);
                imagettftext($img, $size, 30, $x, $y, $white, $font, $str);
            }
        }
    } elseif ($text !== '' || $code !== '') {
        for ($y = 10; $y < $hgt; $y += 60) {
            for ($x = 10; $x < $w; $x += 160) {
                imagestring($img, 5, $x, $y, trim($text . ' ' . $code), $white);
            }
        }
    }

    // Logo: Größe in % der Bildbreite (höchstens 30 % der Bildhöhe), Deckkraft wie eingestellt
    $logo = DATA_DIR . '/watermark.png';
    $lw = $lh = 0;
    $tmp = null;
    if (empty($c['hide']) && is_file($logo) && ($wm = @imagecreatefrompng($logo))) {
        $ow = imagesx($wm);
        $oh = imagesy($wm);
        $lw = (int)($w * $c['size'] / 100);
        $lh = (int)($oh * $lw / max(1, $ow));
        if ($lh > $hgt * 0.3) {
            $lh = (int)($hgt * 0.3);
            $lw = (int)($ow * $lh / max(1, $oh));
        }
        $tmp = imagecreatetruecolor(max(1, $lw), max(1, $lh));
        imagealphablending($tmp, false);
        imagesavealpha($tmp, true);
        imagecopyresampled($tmp, $wm, 0, 0, 0, 0, $lw, $lh, $ow, $oh);
        for ($yy = 0; $yy < $lh; $yy++) { // Deckkraft: Transparenz jedes Bildpunkts anheben
            for ($xx = 0; $xx < $lw; $xx++) {
                $px = imagecolorat($tmp, $xx, $yy);
                $a = ($px >> 24) & 0x7F;
                if ($a < 127) {
                    imagesetpixel($tmp, $xx, $yy, ($px & 0xFFFFFF) | ((127 - (int)round((127 - $a) * $op)) << 24));
                }
            }
        }
    }

    // Wabenmuster: Text (und Code) beim Logo – darunter bzw. allein an der Logo-Stelle
    $lines = $c['style'] === 'waben' ? array_values(array_filter([$text, $code], fn($t) => $t !== '')) : [];
    $tsize = max(10, (int)($short / 18));
    $blockH = $lh + ($lines ? (int)(count($lines) * $tsize * 1.6) + ($lh ? (int)($tsize * 0.6) : 0) : 0);
    $blockW = max($lw, $lines && $ttf ? max(array_map(fn($t) => abs(imagettfbbox($tsize, 0, $font, $t)[2]), $lines)) : 0);
    if ($blockH === 0) {
        return;
    }
    [$ax, $ay] = $anchor($blockW, $blockH);
    $top = (int)($ay - $blockH / 2);
    if ($tmp) {
        imagealphablending($img, true);
        imagecopy($img, $tmp, (int)($ax - $lw / 2), $top, 0, 0, $lw, $lh);
        $top += $lh + (int)($tsize * 0.6);
    }
    foreach ($lines as $i => $t) {
        $sz = $i === 0 ? $tsize : (int)($tsize * 0.6);
        if (!$ttf) {
            imagestring($img, 5, (int)($ax - strlen($t) * 4.5), $top, $t, $white);
            $top += 20;
            continue;
        }
        $bb = imagettfbbox($sz, 0, $font, $t);
        $x = (int)($ax - ($bb[2] - $bb[0]) / 2);
        $y = $top + $sz;
        imagettftext($img, $sz, 0, $x + 2, $y + 2, $dark, $font, $t);
        imagettftext($img, $sz, 0, $x, $y, $white, $font, $t);
        $top += (int)($tsize * 1.6);
    }
}

/** Verwaiste Vorschauen löschen (Foto gelöscht oder Original ersetzt). Gibt die Zahl gelöschter Dateien zurück. */
function cache_cleanup(): int
{
    $n = 0;
    $ids = array_flip(array_map('intval', array_column(rows('SELECT id FROM photos'), 'id')));
    $keep = [];
    foreach (glob(MEDIA_DIR . '/cache/*.jpg') ?: [] as $f) {
        $b = basename($f);
        if (str_starts_with($b, 'if_')) {
            if (filemtime($f) < time() - 30 * 86400) { @unlink($f); $n++; }
            continue;
        }
        $id = (int)strtok($b, '_');
        if (!isset($ids[$id])) { @unlink($f); $n++; continue; }
        $keep[$id][] = $f;
    }
    // je Foto nur die Vorschauen mit dem aktuellen Kennzeichen behalten
    foreach ($keep as $id => $files) {
        $p = row('SELECT * FROM photos WHERE id = ?', [$id]);
        $src = $p ? photo_path($p) : '';
        if (!$p || !is_file($src)) { continue; }
        $fp = substr(md5($src . '|' . (int)@filesize($src) . '|' . (int)@filemtime($src)), 0, 8);
        foreach ($files as $f) {
            if (!str_contains(basename($f), '_' . $fp)) { @unlink($f); $n++; }
        }
    }
    return $n;
}

function clear_variant_cache(): void
{
    foreach (glob(MEDIA_DIR . '/cache/*.jpg') ?: [] as $f) {
        @unlink($f);
    }
}

// ---- Pakete ---------------------------------------------------------------------

/** "1x 20x30, 2x 13x18" → [[1, '20x30'], [2, '13x18']] */
function parse_pkg_items(?string $s): array
{
    $out = [];
    foreach (preg_split('/[,;\n]+/', (string)$s) as $part) {
        $part = trim($part);
        if ($part === '') {
            continue;
        }
        // "2x 13x18" = 2 Stück 13x18; ein bloßes Format wie "20x30" ist keine Mengenangabe
        if (preg_match('/^(\d+)\s*[x×*]\s*(.+)$/iu', $part, $m) && !preg_match('/^\d+([.,]\d+)?\s*(cm|mm)?$/iu', trim($m[2]))) {
            $out[] = [max(1, (int)$m[1]), trim($m[2])];
        } else {
            $out[] = [1, $part];
        }
    }
    return $out;
}

function fmt_pkg_items(?string $s): string
{
    $out = implode(', ', array_map(fn($i) => $i[0] . '× ' . str_replace('x', '×', $i[1]), parse_pkg_items($s)));
    return $out === '' ? '' : bidi_formats($out);
}

/** Aktive Pakete einer Gruppe; ohne Gruppe die Vorlagen. $forReg: nur Pakete für die Anmeldung (ohne Mindestzahl Lieblingsfotos). */
function packages_for(?int $groupId, bool $forReg = false): array
{
    $reg = $forReg ? ' AND IFNULL(min_favs, 0) = 0' : '';
    if ($groupId) {
        return rows('SELECT * FROM packages WHERE active = 1 AND group_id = ?' . $reg . ' ORDER BY sort, price_cents, id', [$groupId]);
    }
    return rows('SELECT * FROM packages WHERE active = 1 AND group_id IS NULL AND IFNULL(set_id, CAST(? AS INTEGER)) = CAST(? AS INTEGER)' . $reg . ' ORDER BY sort, price_cents, id', [default_set_id(), price_set()]);
}


function package_required(?array $child = null): bool
{
    if (setting('require_package', '1') !== '1') {
        return false;
    }
    if ($child !== null) {
        return (bool)packages_for(isset($child['group_id']) ? (int)$child['group_id'] : null);
    }
    return (int)val('SELECT COUNT(*) FROM packages WHERE active = 1') > 0;
}

/** Name des bereits bestellten Pakets dieses Kindes (nicht stornierte Bestellungen) oder null. */
function child_ordered_package(int $childId): ?string
{
    $n = val("SELECT i.product_name FROM order_items i JOIN orders o ON o.id = i.order_id
        WHERE o.child_id = ? AND o.status <> 'storniert' AND i.kind = 'package' ORDER BY o.id LIMIT 1", [$childId]);
    return $n === false ? null : (string)$n;
}

/**
 * Verbindlich gewähltes, aber noch nicht bestelltes Paket eines Kindes (oder null).
 * Gilt auch, wenn das Paket inzwischen deaktiviert wurde – die Wahl bleibt bestehen.
 */
function pending_package(array $c): ?array
{
    if (empty($c['package_id']) || child_ordered_package((int)$c['id']) !== null) {
        return null;
    }
    return row('SELECT * FROM packages WHERE id = ?', [$c['package_id']]);
}

function is_digital_code(string $code): bool
{
    return mb_strtolower(trim($code)) === 'digital';
}


/** Wortlaut, welche Fotos das Datei-Upgrade umfasst. */
function digital_label(int $n, bool $withGroup): string
{
    if ($withGroup) {
        return $n === 1 ? t('dein Paket-Foto') : t('alle {n} Fotos deines Pakets', ['n' => $n]);
    }
    return $n === 1 ? t('dein Wunschfoto') : t('deine {n} Wunschfotos', ['n' => $n]);
}

/** Das bereits bestellte Paket eines Kindes mit den dafür gewählten Fotos (für das nachträgliche Datei-Upgrade). */
function ordered_package_info(int $childId): ?array
{
    $o = row("SELECT o.id AS order_id, i.package_id FROM order_items i JOIN orders o ON o.id = i.order_id
        WHERE o.child_id = ? AND o.status <> 'storniert' AND i.kind = 'package' ORDER BY o.id LIMIT 1", [$childId]);
    $pkg = $o ? row('SELECT * FROM packages WHERE id = ?', [$o['package_id']]) : null;
    if (!$pkg) {
        return null;
    }
    $photos = [];
    $all = [];
    foreach (rows("SELECT DISTINCT i.photo_id, p.group_id FROM order_items i JOIN photos p ON p.id = i.photo_id
        WHERE i.order_id = ? AND i.kind = 'pkg_photo' ORDER BY i.id", [$o['order_id']]) as $r) {
        $all[(int)$r['photo_id']] = (bool)$r['group_id'];
        if (!$r['group_id'] || (int)$pkg['digital_group']) {
            $photos[] = (int)$r['photo_id'];
        }
    }
    $has = (bool)val("SELECT 1 FROM order_items i JOIN orders o ON o.id = i.order_id WHERE o.child_id = ? AND o.status <> 'storniert'
        AND (i.kind = 'addon' OR (i.kind = 'pkg_photo' AND lower(i.lab_code) = 'digital')) LIMIT 1", [$childId]);
    return ['pkg' => $pkg, 'photos' => $photos, 'photos_all' => $all, 'has_digital' => $has];
}

/**
 * Labor-Positionen eines Kindergartens: je Bestellung, Format und Datei eine Zeile.
 * Pakete und Kombi-Produkte ("13x18, digital") sind in einzelne Formate aufgelöst, gleiche Positionen zusammengezählt.
 */
function lab_rows(int $kgId, array $statuses): array
{
    $ph = implode(',', array_fill(0, count($statuses), '?'));
    $items = rows("SELECT o.id AS order_id, o.order_no, o.status, i.photo_id, c.first_name, c.last_name, c.code AS child_code, g.name AS group_name,
            i.product_name, i.product_id, i.lab_code, i.qty, i.photo_orig_name, i.kind, i.package_id, i.package_name, i.set_name,
            i.crop_folder, i.file_suffix, i.preview_bw, i.ratio
        FROM order_items i JOIN orders o ON o.id = i.order_id
        LEFT JOIN children c ON c.id = o.child_id LEFT JOIN groups_ g ON g.id = c.group_id
        WHERE o.kg_id = ? AND o.status IN ($ph) AND i.kind <> 'package' AND i.photo_orig_name IS NOT NULL
        ORDER BY g.name, c.last_name, c.first_name, o.order_no, i.id", array_merge([$kgId], $statuses));
    $out = [];
    foreach ($items as $r) {
        // Laborcodes des Produkts („13x18, digital“ → 13x18 und digital). Nur alte Paket-Zeilen ohne Produkt haben Mengen im Code („2x 13x18“).
        $parts = $r['product_id'] ? array_map(fn($c) => [1, $c], array_values(array_filter(array_map('trim', explode(',', (string)$r['lab_code']))))) : parse_pkg_items($r['lab_code']);
        $parts = $parts ?: [[1, $r['product_name']]];
        foreach ($parts as [$q, $code]) {
            $meta = part_meta($r, $code);
            // Farbe und SW (bzw. verschiedene Produkte im gleichen Format) bleiben getrennt: Schlüssel mit Ordner
            $key = $r['order_id'] . '|' . mb_strtolower($code) . '|' . mb_strtolower($meta['folder']) . '|' . ($r['photo_id'] ?: $r['photo_orig_name']);
            if (!isset($out[$key])) {
                $out[$key] = $r + $meta + ['code' => $code, 'n' => 0, 'names' => [], 'kinds' => []];
            }
            $out[$key]['n'] += (int)$r['qty'] * $q;
            $out[$key]['names'][$r['product_name']] = true;
            $out[$key]['kinds'][$r['kind'] === 'extra' ? 'Einzeln' : 'Paket'] = true;
        }
    }
    $grpMeta = function (?int $productId, string $code): array {
        return part_meta(['product_id' => $productId], $code);
    };
    // Paketbestellungen ohne Gruppenfoto-Zeile (bestellt, bevor das Gruppenfoto hochgeladen war): Gruppenfoto der Gruppe ergänzen
    $miss = rows("SELECT o.id AS order_id, o.order_no, o.status, c.first_name, c.last_name, c.code AS child_code, c.group_id, g.name AS group_name,
            pk.name AS pkg_name, pk.group_qty, pk.group_product_id, pr.lab_code AS group_code, pr.name AS group_product
        FROM orders o JOIN order_items i ON i.order_id = o.id AND i.kind = 'package' JOIN packages pk ON pk.id = i.package_id AND pk.with_group = 1
        LEFT JOIN products pr ON pr.id = pk.group_product_id
        LEFT JOIN children c ON c.id = o.child_id LEFT JOIN groups_ g ON g.id = c.group_id
        WHERE o.kg_id = ? AND o.status IN ($ph)
          AND NOT EXISTS (SELECT 1 FROM order_items j JOIN photos p ON p.id = j.photo_id WHERE j.order_id = o.id AND j.kind = 'pkg_photo' AND p.group_id IS NOT NULL AND p.child_id IS NULL)
        ORDER BY g.name, c.last_name, c.first_name", array_merge([$kgId], $statuses));
    foreach ($miss as $r) {
        $gp = $r['group_id'] ? main_group_photo((int)$r['group_id']) : null;
        $code = (string)($r['group_code'] ?: '13x18');
        $out[$r['order_id'] . '|grp|' . mb_strtolower($code)] = $r + $grpMeta($r['group_product_id'] ? (int)$r['group_product_id'] : null, $code) + ['photo_id' => $gp['id'] ?? null, 'photo_orig_name' => $gp['orig_name'] ?? ('Gruppenfoto ' . $r['group_name'] . ' (fehlt noch)'),
            'product_name' => $r['pkg_name'] . ': ' . ($r['group_product'] ?: 'Gruppenfoto'), 'product_id' => $r['group_product_id'], 'lab_code' => $code, 'qty' => max(1, (int)$r['group_qty']), 'kind' => 'pkg_photo',
            'package_name' => $r['pkg_name'], 'code' => $code, 'n' => max(1, (int)$r['group_qty']), 'names' => [$r['pkg_name'] . ': Gruppenfoto' => true], 'kinds' => ['Paket' => true]];
    }
    // Gruppenbild-Kinder aus der Anmeldung (ohne Online-Bestellung) zählen bei den Gruppenfoto-Stückzahlen mit
    if (in_array('offen', $statuses, true)) {
        foreach (registration_group_kids($kgId) as $c) {
            $ph = $c['group_id'] ? main_group_photo((int)$c['group_id']) : null;
            $code = (string)($c['group_code'] ?: '13x18');
            $meta = $grpMeta($c['group_product_id'] ? (int)$c['group_product_id'] : null, $code);
            $key = 'anm|' . mb_strtolower($code) . '|' . ($ph['id'] ?? 'g' . $c['group_id']);
            if (!isset($out[$key])) {
                $out[$key] = $meta + ['order_id' => 0, 'order_no' => 'Anmeldung', 'status' => 'offen', 'photo_id' => $ph['id'] ?? null, 'first_name' => 'Gruppenbild-Kinder', 'last_name' => '(Anmeldung)',
                    'child_code' => '', 'group_name' => $c['gname'], 'product_name' => $c['pkg_name'] . ': ' . ($c['group_product'] ?: 'Gruppenfoto'), 'product_id' => $c['group_product_id'], 'lab_code' => $code, 'qty' => 0, 'photo_orig_name' => $ph['orig_name'] ?? ('Gruppenfoto ' . $c['gname']),
                    'kind' => 'pkg_photo', 'package_name' => $c['pkg_name'], 'code' => $code, 'n' => 0, 'names' => [$c['pkg_name'] => true], 'kinds' => ['Gruppenbild (Anmeldung)' => true]];
            }
            $out[$key]['n'] += max(1, (int)$c['group_qty']);
        }
    }
    return array_values($out);
}

/** Paket anhand des Namens finden, z. B. aus der Paket-Spalte einer Liste ("Premium" → Premium-Paket). */
function match_package(string $name, ?int $groupId = null): ?int
{
    $name = mb_strtolower(trim($name));
    if ($name === '') {
        return null;
    }
    $hits = [];
    $list = $groupId ? rows('SELECT id, name FROM packages WHERE group_id = ? ORDER BY sort, id', [$groupId])
        : rows('SELECT id, name FROM packages WHERE group_id IS NULL ORDER BY sort, id');
    foreach ($list as $pk) {
        $pn = mb_strtolower($pk['name']);
        if ($pn === $name) {
            return (int)$pk['id'];
        }
        if (mb_strpos($pn, $name) !== false || mb_strpos($name, $pn) !== false) {
            $hits[] = (int)$pk['id'];
        }
    }
    return count($hits) === 1 ? $hits[0] : null;
}

/** Anmelde-Code eines Kindergartens (für den Online-Fragebogen); wird bei Bedarf erzeugt. */
function kg_reg_code(array $kg): string
{
    if (!empty($kg['reg_code'])) {
        return $kg['reg_code'];
    }
    do {
        $c = '';
        for ($i = 0; $i < 10; $i++) {
            $c .= CODE_ALPHABET[random_int(0, strlen(CODE_ALPHABET) - 1)];
        }
    } while (val('SELECT 1 FROM kindergartens WHERE reg_code = ?', [$c]));
    q('UPDATE kindergartens SET reg_code = ? WHERE id = ?', [$c, $kg['id']]);
    return $c;
}

function registration_open(array $kg): bool
{
    if (!(int)$kg['reg_open']) {
        return false;
    }
    return empty($kg['reg_deadline']) || time() <= strtotime($kg['reg_deadline'] . ' 23:59:59');
}

/** Größere Pakete, auf die noch gewechselt werden darf (nur teurer als das gewählte). */
function package_upgrades(array $current): array
{
    if (!empty($current['group_id'])) {
        return rows('SELECT * FROM packages WHERE active = 1 AND group_id = ? AND price_cents > ? ORDER BY price_cents, sort, id',
            [$current['group_id'], $current['price_cents']]);
    }
    return rows('SELECT * FROM packages WHERE active = 1 AND group_id IS NULL AND price_cents > ? ORDER BY price_cents, sort, id', [$current['price_cents']]);
}


const ORDER_STATUS = [
    'offen' => 'Offen (nicht bezahlt)',
    'bezahlt' => 'Bezahlt',
    'in_produktion' => 'Beim Labor',
    'ausgeliefert' => 'Ausgeliefert',
    'storniert' => 'Storniert',
];

/**
 * Alle bestellten Fotos eines Kindergartens, jedes Foto nur einmal (für die Bildbearbeitung).
 * Stornierte Bestellungen zählen nicht.
 */
function ordered_photos(int $kgId): array
{
    $rows = rows("SELECT i.photo_id, i.photo_orig_name, i.product_name, i.qty, i.kind, o.order_no,
            p.child_id AS p_child, p.group_id AS p_group,
            pc.first_name, pc.last_name, pc.code, pg.name AS child_group, gg.name AS photo_group,
            oc.first_name AS o_first, oc.last_name AS o_last, oc.code AS o_code, og.name AS o_group
        FROM order_items i JOIN orders o ON o.id = i.order_id
        LEFT JOIN photos p ON p.id = i.photo_id
        LEFT JOIN children pc ON pc.id = p.child_id LEFT JOIN groups_ pg ON pg.id = pc.group_id
        LEFT JOIN groups_ gg ON gg.id = p.group_id
        LEFT JOIN children oc ON oc.id = o.child_id LEFT JOIN groups_ og ON og.id = oc.group_id
        WHERE o.kg_id = ? AND o.status <> 'storniert' AND i.kind <> 'package' AND i.photo_orig_name IS NOT NULL
        ORDER BY i.id", [$kgId]);
    $out = [];
    foreach ($rows as $r) {
        $isGroup = !empty($r['p_group']);
        $key = $r['photo_id'] ? 'id' . $r['photo_id'] : 'f' . $r['photo_orig_name'];
        if (!isset($out[$key])) {
            if ($isGroup) {
                $group = (string)$r['photo_group'];
                $child = 'Gruppenfoto';
                $code = '';
            } elseif ($r['p_child']) {
                $group = (string)$r['child_group'];
                $child = child_name($r);
                $code = fmt_code($r['code']);
            } else { // Foto inzwischen gelöscht → Besteller verwenden
                $group = (string)$r['o_group'];
                $child = trim($r['o_first'] . ' ' . $r['o_last']);
                $code = $r['o_code'] ? fmt_code($r['o_code']) : '';
            }
            $out[$key] = ['photo_id' => $r['photo_id'], 'file' => $r['photo_orig_name'], 'is_group' => $isGroup,
                'group' => $group, 'child' => $child, 'code' => $code, 'use' => [], 'orders' => []];
        }
        $out[$key]['use'][$r['product_name']] = ($out[$key]['use'][$r['product_name']] ?? 0) + (int)$r['qty'];
        $out[$key]['orders'][$r['order_no']] = true;
    }
    // Gruppenbild-Kinder aus der Anmeldung: ihr Gruppenfoto muss ebenfalls bearbeitet werden
    foreach (registration_group_kids($kgId) as $c) {
        $ph = $c['group_id'] ? main_group_photo((int)$c['group_id']) : null;
        if (!$ph) {
            continue;
        }
        $key = 'id' . $ph['id'];
        if (!isset($out[$key])) {
            $out[$key] = ['photo_id' => $ph['id'], 'file' => $ph['orig_name'], 'is_group' => true, 'group' => (string)$c['gname'], 'child' => 'Gruppenfoto', 'code' => '', 'use' => [], 'orders' => []];
        }
        $nm = 'Gruppenbild (Anmeldung): ' . ($c['group_product'] ?: 'Gruppenfoto');
        $out[$key]['use'][$nm] = ($out[$key]['use'][$nm] ?? 0) + max(1, (int)$c['group_qty']);
        $out[$key]['orders']['Anmeldung'] = true;
    }
    foreach ($out as &$o) {
        $o['uses'] = [];
        foreach ($o['use'] as $name => $n) {
            $o['uses'][] = $n . '× ' . $name;
        }
        $o['orders'] = array_keys($o['orders']);
    }
    unset($o);
    usort($out, fn($a, $b) => [$a['group'], !$a['is_group'], $a['child'], $a['file']] <=> [$b['group'], !$b['is_group'], $b['child'], $b['file']]);
    return $out;
}

// ---- Kunden, Karten, Lieblingsfotos ------------------------------------------------

const CUSTOMER_KINDS = ['Kindergarten', 'Schule', 'Krabbelstube', 'Verein', 'Sonstiges'];

/** Kartentext eines Kunden (mit Standardwerten). */
function kg_card_cfg(array $kg): array
{
    $place = ['Schule' => 'in der Schule', 'Verein' => '', 'Sonstiges' => ''][$kg['kind'] ?? ''] ?? 'im Kindergarten';
    $def = [
        'studio' => setting('studio_name', 'Fotostudio'),
        'show_kg' => 1,
        'intro' => 'Fotos ansehen und bestellen: QR-Code scannen oder die Seite öffnen und den Code eingeben.',
        'addr' => preg_replace('#^https?://#', '', base_url()),
        'pay' => 'Bezahlung bar bei Abholung' . ($place ? ' ' . $place : ''),
        'extra' => '',
        'name_line' => 1,
        'size' => 'a6',
    ];
    $cfg = json_decode((string)($kg['card_cfg'] ?? ''), true);
    return is_array($cfg) ? array_merge($def, array_intersect_key($cfg, $def)) : $def;
}

/** Ordnername eines Kunden im Austausch-Ordner, z. B. "Kindergarten-Sonnenschein-2026_k3". */
function kg_folder(array $kg): string
{
    return slug($kg['name']) . '_k' . (int)$kg['id'];
}

function slug(string $s, int $max = 60): string
{
    $s = strtr($s, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'Ä' => 'Ae', 'Ö' => 'Oe', 'Ü' => 'Ue', 'ß' => 'ss']);
    $s = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s) ?: $s;
    $s = trim(preg_replace('/[^A-Za-z0-9]+/', '-', $s), '-');
    return substr($s !== '' ? $s : 'ohne-Namen', 0, $max);
}

/** Karte ohne Namen, die noch niemand eingetragen hat? */
function card_unclaimed(array $c): bool
{
    return ($c['card_type'] ?? 'named') === 'anon' && empty($c['claimed_at']) && trim(($c['first_name'] ?? '') . ($c['last_name'] ?? '')) === '';
}

/** Status einer Karte für die Übersicht. */
function card_status(array $c): string
{
    if ((int)val("SELECT COUNT(*) FROM orders WHERE child_id = ? AND status <> 'storniert'", [$c['id']])) {
        return 'bestellt';
    }
    if (!card_unclaimed($c)) {
        return 'eingetragen';
    }
    if ((int)val('SELECT COUNT(*) FROM photos WHERE child_id = ?', [$c['id']])) {
        return 'fotografiert';
    }
    return 'frei';
}

function favorites_of(int $childId): array
{
    return array_map('intval', array_column(rows('SELECT f.photo_id FROM favorites f JOIN photos p ON p.id = f.photo_id
        WHERE f.child_id = ? AND p.hidden = 0 ORDER BY p.sort, p.id', [$childId]), 'photo_id'));
}

/** Produkte, die beim Überhang angeboten werden (laut Einstellung, z. B. Abzug 13×18, Datei, Abzug + Datei). */
function overflow_products(): array
{
    $codes = array_filter(array_map(fn($c) => mb_strtolower(trim($c)), explode('|', setting('overflow_codes', '13x18|digital|13x18, digital'))));
    $out = [];
    foreach (rows('SELECT * FROM products WHERE active = 1 ORDER BY sort, id') as $pr) {
        $code = mb_strtolower(preg_replace('/\s+/', ' ', trim((string)$pr['lab_code'])));
        $pos = array_search($code, array_map(fn($c) => preg_replace('/\s+/', ' ', $c), $codes), true);
        if ($pos !== false) {
            $out[$pos] = $pr;
        }
    }
    ksort($out);
    return array_values($out) ?: rows('SELECT * FROM products WHERE active = 1 ORDER BY sort, id LIMIT 3');
}

/** Name eines Produkts in den Extras – seit 2.7 überall derselbe Name wie in Übersicht, Mail und Admin (übersetzt). */
function product_short(array $pr, bool $withBw = true): string
{
    $n = t((string)$pr['name']);
    if ($withBw && (int)($pr['preview_bw'] ?? 0) === 1 && !preg_match('/\bSW\b/u', (string)$pr['name'])) {
        $n .= ' ' . t('SW');
    }
    return $n;
}

function worker_log(string $msg, string $level = 'info'): void
{
    q('INSERT INTO worker_log (level, msg) VALUES (?, ?)', [$level, mb_substr($msg, 0, 2000)]);
    if (IS_CLI) {
        fwrite(STDERR, date('H:i:s') . " [$level] $msg\n");
    }
}

// ---- Anmeldestand (Abgleich mit dem Kindergarten) -------------------------------------

/** Ein Kind zählt als angemeldet, sobald es einen Namen hat (Fragebogen, eingetragene Karte oder von dir angelegt). */
const SQL_REGISTERED = "(c.card_type <> 'anon' OR c.claimed_at IS NOT NULL)";

/**
 * Stand je Gruppe und gesamt: n = angemeldet, expected = Soll laut Kindergarten (null = nicht angegeben).
 * Das Gesamt-Soll ist die Summe der Gruppen; ohne Angaben in den Gruppen gilt die Angabe beim Kunden.
 */
function reg_progress(array $kg): array
{
    $groups = [];
    foreach (rows('SELECT g.id, g.name, g.expected, (SELECT COUNT(*) FROM children c WHERE c.group_id = g.id AND ' . SQL_REGISTERED . ') AS n
        FROM groups_ g WHERE g.kg_id = ? ORDER BY g.name', [$kg['id']]) as $g) {
        $groups[(int)$g['id']] = ['name' => $g['name'], 'n' => (int)$g['n'], 'expected' => $g['expected'] === null ? null : (int)$g['expected']];
    }
    $n = (int)val('SELECT COUNT(*) FROM children c WHERE c.kg_id = ? AND ' . SQL_REGISTERED, [$kg['id']]);
    $exp = array_filter(array_column($groups, 'expected'), fn($e) => $e !== null);
    $expected = $exp ? array_sum($exp) : (($kg['expected'] ?? null) === null ? null : (int)$kg['expected']);
    $noGroup = (int)val('SELECT COUNT(*) FROM children c WHERE c.kg_id = ? AND c.group_id IS NULL AND ' . SQL_REGISTERED, [$kg['id']]);
    if ($exp) { // gesamt passend zu den Gruppen: ein Kind zu viel in einer Gruppe gleicht kein fehlendes in einer anderen aus
        $n = 0;
        foreach ($groups as $g) {
            $n += $g['expected'] === null ? $g['n'] : min($g['n'], $g['expected']);
        }
    }
    return ['groups' => $groups, 'n' => $n, 'expected' => $expected, 'no_group' => $noGroup];
}

/** Fortschrittsbalken „18 / 22 angemeldet“ – grün, wenn alle da sind. */
function progress_html(int $n, ?int $expected, string $label = 'angemeldet'): string
{
    if ($expected === null || $expected <= 0) {
        return '<span class="prog none" title="Anzahl laut Kindergarten noch nicht eingetragen"><span class="pbar"><i style="width:0"></i></span><span><b>' . $n . '</b> ' . h($label) . ' · Soll offen</span></span>';
    }
    $pct = min(100, (int)round($n / $expected * 100));
    $cls = $n >= $expected ? 'ok' : ($pct >= 75 ? 'part' : 'low');
    $miss = $expected - $n;
    $txt = '<b>' . $n . ' / ' . $expected . '</b> ' . h($label) . ($miss > 0 ? ' · <b>' . $miss . '</b> ' . ($miss === 1 ? 'fehlt' : 'fehlen') : ($miss < 0 ? ' · ' . (-$miss) . ' mehr als erwartet' : ' · vollständig'));
    return '<span class="prog ' . $cls . '"><span class="pbar"><i style="width:' . $pct . '%"></i></span><span>' . $txt . '</span></span>';
}

/** Paketname für Listen: ohne Paket, aber „Keine Bestellung“ gewählt → dieser Text (Kind nur beim Gruppenfoto). */
const SQL_PKG_NAME = "COALESCE(pk.name, CASE WHEN c.no_order = 1 THEN 'Keine Bestellung' END)";


/** Überschrift für Eltern: „Fototag am 12.03.2027“ oder „Fototag vom 12.03. bis 14.03.2027“ (übersetzt). */
function shoot_label(array $kg): string
{
    $a = (string)($kg['shoot_date'] ?? '');
    $b = (string)($kg['shoot_date_to'] ?? '');
    if ($a === '') {
        return t('Fototag');
    }
    if ($b === '' || $b <= $a) {
        return t('Fototag am {datum}', ['datum' => date_de($a)]);
    }
    $von = substr($a, 0, 4) === substr($b, 0, 4) ? date('d.m.', strtotime($a)) : date_de($a);
    return t('Fototag vom {von} bis {bis}', ['von' => $von, 'bis' => date_de($b)]);
}

/** Fototag als Text: „12.03.2027“ oder „12.03.–14.03.2027“ (das Ende ist optional). */
function shoot_dates(array $kg): string
{
    $a = (string)($kg['shoot_date'] ?? '');
    $b = (string)($kg['shoot_date_to'] ?? '');
    if ($a === '') {
        return '';
    }
    if ($b === '' || $b <= $a) {
        return date_de($a);
    }
    return (substr($a, 0, 4) === substr($b, 0, 4) ? date('d.m.', strtotime($a)) : date_de($a)) . '–' . date_de($b);
}

/** Wo steht der Auftrag? Schritte mit Zustand done/now/todo für die Ablauf-Leiste im Admin. */
function kg_process(array $kg): array
{
    // 2.9: eine Leiste für Reiter und Ablauf – jeder Schritt ist ein Reiter und zeigt seinen echten Stand
    $id = (int)$kg['id'];
    $n = row("SELECT
        (SELECT COUNT(*) FROM groups_ WHERE kg_id = :k) AS groups,
        (SELECT COUNT(*) FROM packages p JOIN groups_ g ON g.id = p.group_id WHERE g.kg_id = :k AND p.active = 1) AS packages,
        (SELECT COUNT(*) FROM children c WHERE c.kg_id = :k AND " . card_needed_sql('c') . ") AS cards,
        (SELECT COUNT(*) FROM photos WHERE kg_id = :k) AS photos,
        (SELECT COUNT(*) FROM orders WHERE kg_id = :k AND status <> 'storniert') AS orders", ['k' => $id]);
    $rp = reg_progress($kg);
    $fs = function_exists('finals_status') ? finals_status($id) : ['ordered' => 0, 'missing' => [], 'done' => 0];
    $closed = !empty($kg['closed_at']) || (!empty($kg['order_deadline']) && time() > strtotime($kg['order_deadline'] . ' 23:59:59'));
    $cc = $n['orders'] && function_exists('crop_check') ? crop_check($id) : ['folders' => []];
    $edTotal = (int)$fs['ordered'] + (int)array_sum(array_column($cc['folders'], 'need'));
    $edDone = (int)($fs['done'] ?? 0) + (int)array_sum(array_column($cc['folders'], 'have'));
    $dl = function_exists('download_access_rows') ? download_access_rows($id) : [];
    $dlSent = count(array_filter($dl, fn($r) => !empty($r['sent_at'])));
    $op = $n['orders'] ? order_progress($id) : null;
    $regInfo = $rp['expected'] ? $rp['n'] . ' / ' . $rp['expected'] . ' angemeldet' : $rp['n'] . ' angemeldet';
    $steps = [
        ['Übersicht', 'overview', null, $op ? $op['pct'] . ' % bestellt' : ($kg['order_deadline'] ? 'bis ' . date_de($kg['order_deadline']) : 'Stammdaten')],
        ['Gruppen & Pakete', 'groups', $n['groups'] > 0 && $n['packages'] > 0, $n['groups'] ? n_de((int)$n['groups'], 'Gruppe', 'Gruppen') : 'noch keine'],
        ['Anmeldung', 'reg', $rp['n'] > 0 && (!$rp['expected'] || $rp['n'] >= $rp['expected']), $regInfo],
        ['QR-Karten', 'cards', $n['cards'] > 0, n_de((int)$n['cards'], 'Karte', 'Karten')],
        ['Fototag & Fotos', 'import', $n['photos'] > 0 && !empty($kg['published_at']), $n['photos'] ? $n['photos'] . ' Fotos · ' . (!empty($kg['published_at']) ? 'online' : 'offline') : (shoot_dates($kg) ?: 'Datum offen')],
        ['Bestellungen', 'orders', $closed && $n['orders'] > 0, $n['orders'] . ' bestellt · ' . ($closed ? 'Bestellschluss vorbei' : 'läuft bis ' . (date_de($kg['order_deadline']) ?: 'offen'))],
        ['Bearbeiten & Labor', 'orders#ablauf', $edTotal > 0 && $edDone >= $edTotal, $edTotal ? $edDone . ' von ' . $edTotal . ' Dateien fertig' . (!$closed && $edDone >= $edTotal ? ' (Stand jetzt)' : '') : '–'],
        ['Dateien', 'orders#zugaenge', $dl && $dlSent >= count($dl), $dl ? $dlSent . ' von ' . count($dl) . ' Links verschickt' : 'keine Dateien bestellt'],
    ];
    $out = [];
    $firstOpen = null;
    foreach ($steps as $i => [$label, $tab, $done, $info]) {
        if ($done === false && $firstOpen === null) {
            $firstOpen = $i;
        }
    }
    foreach ($steps as $i => [$label, $tab, $done, $info]) {
        $state = $done === null ? 'home' : ($done ? ($firstOpen !== null && $i > $firstOpen ? 'early' : 'done') : ($i === $firstOpen ? 'now' : 'todo'));
        $out[] = ['label' => $label, 'tab' => $tab, 'state' => $state, 'info' => $info];
    }
    return $out;
}

// ---- Version und Update ------------------------------------------------------------------

function app_version(): string
{
    foreach ([dirname(APP_DIR) . '/VERSION', dirname(APP_DIR, 2) . '/VERSION'] as $f) {
        if (is_file($f)) {
            return trim((string)file_get_contents($f));
        }
    }
    return '0';
}

/** Neueste Version auf GitHub je Branch (main = Hauptversion, test = Version zum Ausprobieren), höchstens alle 6 Stunden abgefragt. */
function latest_version(bool $refresh = false, string $branch = 'main'): ?string
{
    global $CONFIG;
    $repo = (string)($CONFIG['update_repo'] ?? '');
    if ($repo === '' || !preg_match('#^[\w.-]+/[\w.-]+$#', $repo) || !in_array($branch, ['main', 'test'], true)) {
        return null;
    }
    $sk = $branch === 'main' ? 'update_latest' : 'update_latest_test';
    $ck = $branch === 'main' ? 'update_checked' : 'update_checked_test';
    if ($refresh || time() - (int)setting($ck, '0') > 6 * 3600) {
        $ctx = stream_context_create(['http' => ['timeout' => 4, 'header' => "User-Agent: PicSelect\r\n", 'ignore_errors' => true]]);
        $v = @file_get_contents('https://raw.githubusercontent.com/' . $repo . '/' . $branch . '/VERSION?t=' . time(), false, $ctx);
        set_setting($ck, (string)time());
        $ok = $v !== false && preg_match('/^\d+(\.\d+){0,3}(-[\w.]+)?$/', trim($v));
        if ($ok || $branch === 'test') { // gibt es den Test-Branch nicht (mehr), wird die Angabe gelöscht
            set_setting($sk, $ok ? trim($v) : '');
        }
    }
    $v = setting($sk, '');
    return $v !== '' ? $v : null;
}

function update_available(): bool
{
    $l = setting('update_latest', '');
    return $l !== '' && version_compare($l, app_version(), '>');
}

/** „Was ist neu“ einer Version aus CHANGELOG.md: lokal (installierte Version) oder von GitHub (Branch main/test), zwischengespeichert. */
function version_notes(string $version, ?string $branch = null): array
{
    global $CONFIG;
    $text = '';
    if ($branch === null) {
        foreach ([dirname(APP_DIR) . '/CHANGELOG.md', dirname(APP_DIR, 2) . '/CHANGELOG.md'] as $f) {
            if (is_file($f)) {
                $text = (string)file_get_contents($f);
                break;
            }
        }
    } else {
        $repo = (string)($CONFIG['update_repo'] ?? '');
        $key = 'changelog_' . $branch;
        $cached = json_decode(setting($key, ''), true);
        if (!is_array($cached) || ($cached['v'] ?? '') !== $version) {
            $ctx = stream_context_create(['http' => ['timeout' => 4, 'header' => "User-Agent: PicSelect\r\n"]]);
            $t = preg_match('#^[\w.-]+/[\w.-]+$#', $repo) && in_array($branch, ['main', 'test'], true)
                ? @file_get_contents('https://raw.githubusercontent.com/' . $repo . '/' . $branch . '/CHANGELOG.md?t=' . time(), false, $ctx) : false;
            $cached = ['v' => $version, 't' => $t === false ? '' : mb_substr($t, 0, 20000)];
            set_setting($key, json_encode($cached, JSON_UNESCAPED_UNICODE));
        }
        $text = (string)$cached['t'];
    }
    if (!preg_match('/^##\s+' . preg_quote($version, '/') . '\s*$(.*?)(?=^##\s|\z)/ms', $text, $m)) {
        return [];
    }
    return array_values(array_filter(array_map(fn($l) => trim(preg_replace('/^\s*[-*]\s*/', '', $l)), preg_split('/\R/', $m[1])), fn($l) => $l !== ''));
}

/** Welche Version läuft: Hauptversion oder eine Version zum Ausprobieren, mit dem Stand davor (schreibt der Update-Dienst). */
function update_channel(): array
{
    $f = DATA_DIR . '/update-channel';
    $c = is_file($f) ? (parse_ini_string((string)file_get_contents($f), false, INI_SCANNER_RAW) ?: []) : [];
    return [
        'channel' => ($c['channel'] ?? 'main') === 'test' ? 'test' : 'main',
        'since' => (int)($c['since'] ?? 0),
        'main_version' => (string)($c['main_version'] ?? ''),
        'backup' => (string)($c['backup'] ?? ''),
        'schema' => (int)($c['schema'] ?? 0),
    ];
}

/** Stand eines über den Admin ausgelösten Updates: [Zustand, Zeitpunkt] oder null. */
function update_status(): ?array
{
    if (is_file(DATA_DIR . '/update-request')) {
        return ['wartet', (int)filemtime(DATA_DIR . '/update-request')];
    }
    $s = is_file(DATA_DIR . '/update-status') ? trim((string)file_get_contents(DATA_DIR . '/update-status')) : '';
    return preg_match('/^(laeuft|fertig|fehler) (\d+)$/', $s, $m) ? [$m[1], (int)$m[2]] : null;
}

/** Admin-Aktion protokollieren (DSGVO: wer hat wann was geändert, gelöscht oder exportiert). */
function admin_log(string $action, string $ref = '', string $details = ''): void
{
    try {
        $aid = (int)($_SESSION['admin_id'] ?? 0);
        $name = $aid ? (string)val('SELECT username FROM admins WHERE id = ?', [$aid]) : '';
        q('INSERT INTO admin_log (admin_id, admin_name, ip, action, ref, details) VALUES (?, ?, ?, ?, ?, ?)',
            [$aid ?: null, $name, client_ip(), $action, $ref, mb_substr($details, 0, 1000)]);
    } catch (Throwable $e) {
        // Protokoll darf die eigentliche Aktion nie verhindern
    }
}

/**
 * Kinder mit dem Gruppenbild-Paket aus der Anmeldung, die nicht online bestellt haben.
 * Sie werden bei der Übergabe bezahlt und zählen bei den Gruppenfoto-Stückzahlen mit.
 */
function registration_group_kids(int $kgId): array
{
    return rows("SELECT c.*, g.name AS gname, pk.name AS pkg_name, pk.price_cents, pk.group_product_id, pk.group_qty, pr.lab_code AS group_code, pr.name AS group_product
        FROM children c JOIN packages pk ON pk.id = c.package_id LEFT JOIN groups_ g ON g.id = c.group_id LEFT JOIN products pr ON pr.id = pk.group_product_id
        WHERE c.kg_id = ? AND pk.n_photos = 0 AND pk.with_group = 1 AND c.group_absent = 0 AND c.revoked_at IS NULL
          AND NOT EXISTS (SELECT 1 FROM orders o JOIN order_items i ON i.order_id = o.id WHERE o.child_id = c.id AND o.status <> 'storniert' AND i.kind = 'package')
        ORDER BY g.name, c.last_name COLLATE NOCASE, c.first_name COLLATE NOCASE", [$kgId]);
}

/** Gruppen eines Kunden, deren Pakete ein Gruppenfoto enthalten, für die aber noch kein Gruppenfoto da ist. */
function groups_missing_group_photo(int $kgId): array
{
    return array_column(rows("SELECT g.name FROM groups_ g
        WHERE g.kg_id = ? AND EXISTS (SELECT 1 FROM packages pk WHERE pk.group_id = g.id AND pk.active = 1 AND pk.with_group = 1)
          AND NOT EXISTS (SELECT 1 FROM photos p WHERE p.group_id = g.id AND p.child_id IS NULL AND p.hidden = 0)
        ORDER BY g.name COLLATE NOCASE", [$kgId]), 'name');
}

/** Erstes (Haupt-)Gruppenfoto einer Gruppe. */
function main_group_photo(int $groupId): ?array
{
    return row('SELECT * FROM photos WHERE group_id = ? AND hidden = 0 ORDER BY sort, id LIMIT 1', [$groupId]);
}

/** Vorlage der Datenschutzerklärung (wenn im Admin noch kein eigener Text eingetragen ist). */
function default_privacy_text(): string
{
    $studio = setting('studio_name', 'Fotostudio');
    $contact = implode("\n", array_filter([$studio, trim(setting('studio_address')), setting('studio_phone'), setting('studio_email'), setting('studio_web')]));
    $off = (int)setting('gallery_offline_days', '14');
    $del = (int)setting('delete_unordered_months', '6');
    return <<<TXT
Datenschutzerklärung

1. Verantwortlich
{$contact}

2. Welche Daten wir verarbeiten
- Name des Kindes, Gruppe und Kindergarten bzw. Schule
- Name, E-Mail-Adresse und Telefonnummer der Eltern (Telefon freiwillig)
- die Fotos Ihres Kindes und das Gruppenfoto
- Ihre Auswahl und Bestellungen
- technisch notwendige Daten beim Besuch der Galerie (Sitzung, gewählte Sprache, IP-Adresse zum Schutz vor Missbrauch)

3. Wofür und auf welcher Grundlage
- Fotografieren und Bereitstellen der Fotos in der Online-Galerie: Ihre Einwilligung bei der Anmeldung (Art. 6 Abs. 1 lit. a DSGVO). Wählen Sie keine Bestellung, fragen wir das Gruppenfoto eigens ab.
- Abwicklung Ihrer Bestellung, Lieferung und Download-Links: Vertrag (Art. 6 Abs. 1 lit. b DSGVO).
- Aufbewahrung von Bestell- und Rechnungsdaten: gesetzliche Pflicht (Art. 6 Abs. 1 lit. c DSGVO, § 132 BAO).
Die Fotos werden nicht für Werbung verwendet und nicht an Dritte weitergegeben.

4. Empfänger
- Fotolabor (nur die bestellten Fotos, für die Abzüge)
- E-Mail-Dienstleister (für Bestätigungen und Download-Links)
Mit diesen Dienstleistern bestehen Verträge über die Auftragsverarbeitung (Art. 28 DSGVO). Die Online-Galerie läuft auf einem eigenen Server in Österreich.

5. Wie lange wir die Daten speichern
- Die Online-Galerie geht {$off} Tage nach Bestellschluss offline.
- Nicht bestellte Fotos werden {$del} Monate nach Bestellschluss gelöscht.
- Bestellte Dateien stehen über den Download-Link zur Verfügung, solange der Link gültig ist.
- Bestell- und Rechnungsdaten werden 7 Jahre aufbewahrt (gesetzliche Pflicht).

6. Cookies
Die Galerie verwendet nur technisch notwendige Cookies (Sitzung und Sprache). Es gibt keine Statistik-, Werbe- oder Fremddienste.

7. Ihre Rechte
Sie haben das Recht auf Auskunft, Berichtigung, Löschung, Einschränkung der Verarbeitung, Datenübertragbarkeit und Widerspruch. Eine Einwilligung können Sie jederzeit für die Zukunft widerrufen. Bitte wenden Sie sich dazu an die oben genannten Kontaktdaten.
Sie können sich außerdem bei der Österreichischen Datenschutzbehörde beschweren (www.dsb.gv.at).
TXT;
}

function default_imprint_text(): string
{
    $lines = array_filter([setting('studio_name', 'Fotostudio'), trim(setting('studio_address')), setting('studio_phone') ? 'Telefon: ' . setting('studio_phone') : '',
        setting('studio_email') ? 'E-Mail: ' . setting('studio_email') : '', setting('studio_web'), setting('studio_taxid') ? 'UID: ' . setting('studio_taxid') : '']);
    return "Impressum\n\nInformationen nach § 5 E-Commerce-Gesetz und Offenlegung nach § 25 Mediengesetz\n\n" . implode("\n", $lines) .
        "\n\nUnternehmensgegenstand: Fotografie\nMitglied der Wirtschaftskammer Österreich, Landesinnung Berufsfotografie\nGewerbeordnung: www.ris.bka.gv.at\n";
}

/** Foto-Dateien löschen (Original bzw. Vorschau, fertige Datei, Zwischenspeicher). */
function delete_photo_files(array $p): void
{
    @unlink(photo_path($p));
    if (!empty($p['final_file'])) {
        @unlink(MEDIA_DIR . '/finals/' . $p['final_file']);
    }
    foreach (glob(MEDIA_DIR . '/cache/' . $p['id'] . '_*.jpg') ?: [] as $f) {
        @unlink($f);
    }
    foreach (glob(MEDIA_DIR . '/crops/' . (int)$p['kg_id'] . '/' . (int)$p['id'] . '_*.jpg') ?: [] as $f) {
        @unlink($f);
    }
}

/** Zahl mit Einzahl/Mehrzahl (Admin, deutsch): n_de(1, 'Karte', 'Karten') = "1 Karte". */
function n_de(int $n, string $one, string $many): string
{
    return $n . ' ' . ($n === 1 ? $one : $many);
}

/**
 * SQL-Bedingung: braucht dieses Kind eine QR-Karte? Nicht bei „Keine Bestellung“ und nicht bei „nur Gruppenfoto“
 * (Paket ohne Wunschfotos) – außer du hast beim Kind „Karte erstellen“ gewählt.
 */
function card_needed_sql(string $a = 'c'): string
{
    return "({$a}.card_forced = 1 OR (COALESCE({$a}.no_order, 0) = 0 AND NOT EXISTS (SELECT 1 FROM packages pq WHERE pq.id = {$a}.package_id AND pq.n_photos = 0)))";
}

function card_needed(array $c): bool
{
    if (!empty($c['card_forced'])) {
        return true;
    }
    if (!empty($c['no_order'])) {
        return false;
    }
    return !$c['package_id'] || (int)val('SELECT n_photos FROM packages WHERE id = ?', [(int)$c['package_id']]) !== 0;
}

/**
 * 2.8: Bestellstand eines Kunden. Basis sind Kinder, die eine QR-Karte brauchen (also nicht „Keine Bestellung“ und nicht
 * „nur Gruppenfoto“) und eingetragen sind. Automatische Gruppenfoto-Bestellungen zählen beim Umsatz mit, nicht im Balken.
 */
function order_progress(int $kgId): array
{
    $kids = rows("SELECT c.*, g.name AS gname, " . SQL_PKG_NAME . " AS pkg_name,
            (SELECT COUNT(*) FROM favorites f WHERE f.child_id = c.id) AS n_fav,
            (SELECT COUNT(*) FROM photos p WHERE p.child_id = c.id AND p.hidden = 0) AS n_photos,
            (SELECT MAX(sent_at) FROM reminders r WHERE r.child_id = c.id) AS reminded_at,
            (SELECT COUNT(*) FROM orders o WHERE o.child_id = c.id AND o.status <> 'storniert') AS n_orders,
            (SELECT IFNULL(SUM(total_cents), 0) FROM orders o WHERE o.child_id = c.id AND o.status <> 'storniert') AS cents
        FROM children c LEFT JOIN groups_ g ON g.id = c.group_id LEFT JOIN packages pk ON pk.id = c.package_id
        WHERE c.kg_id = ? AND (c.card_type <> 'anon' OR c.claimed_at IS NOT NULL) AND c.group_absent = 0 AND c.revoked_at IS NULL AND " . card_needed_sql('c') . "
        ORDER BY g.name COLLATE NOCASE, c.last_name COLLATE NOCASE, c.first_name COLLATE NOCASE", [$kgId]);
    $res = ['base' => count($kids), 'ordered' => 0, 'groups' => [], 'pending' => [], 'done' => []];
    foreach (rows('SELECT name FROM groups_ WHERE kg_id = ? ORDER BY name COLLATE NOCASE', [$kgId]) as $g) {
        $res['groups'][$g['name']] = ['base' => 0, 'ordered' => 0];
    }
    foreach ($kids as $c) {
        $gn = $c['gname'] ?: 'ohne Gruppe';
        $res['groups'][$gn] ??= ['base' => 0, 'ordered' => 0];
        $res['groups'][$gn]['base']++;
        if ((int)$c['n_orders'] > 0) {
            $res['ordered']++;
            $res['groups'][$gn]['ordered']++;
            $res['done'][] = $c;
            continue;
        }
        $cart = json_decode((string)$c['cart_json'], true);
        $hasCart = is_array($cart) && (!empty($cart['add']) || array_filter((array)($cart['pkg']['fill'] ?? []), fn($v) => $v !== null) || !empty($cart['dig']));
        if (!(int)$c['n_photos']) {
            $c['state'] = 'noch keine Fotos';
        } elseif ($hasCart) {
            $c['state'] = 'Warenkorb gefüllt, nicht bestellt';
        } elseif ((int)$c['n_fav']) {
            $c['state'] = n_de((int)$c['n_fav'], 'Lieblingsfoto', 'Lieblingsfotos') . ' markiert';
        } elseif ($c['gallery_seen_at']) {
            $c['state'] = 'Galerie angesehen';
        } else {
            $c['state'] = 'Galerie noch nicht geöffnet';
        }
        $res['pending'][] = $c;
    }
    usort($res['done'], fn($a, $b) => (int)$b['cents'] <=> (int)$a['cents']);
    $o = row("SELECT COUNT(*) AS n, IFNULL(SUM(total_cents), 0) AS cents, IFNULL(SUM(CASE WHEN status = 'offen' THEN total_cents END), 0) AS open,
            IFNULL(SUM(CASE WHEN status <> 'offen' THEN total_cents END), 0) AS paid, COUNT(DISTINCT child_id) AS kids,
            SUM(auto_group) AS auto, IFNULL(SUM(CASE WHEN auto_group = 0 THEN total_cents END), 0) AS cents_own, SUM(CASE WHEN auto_group = 0 THEN 1 ELSE 0 END) AS n_own
        FROM orders WHERE kg_id = ? AND status <> 'storniert'", [$kgId]);
    $res += ['orders' => (int)$o['n'], 'revenue' => (int)$o['cents'], 'open' => (int)$o['open'], 'paid' => (int)$o['paid'], 'auto' => (int)$o['auto'],
        'avg_order' => (int)$o['n_own'] ? (int)round($o['cents_own'] / $o['n_own']) : 0,
        'avg_kid' => $res['ordered'] ? (int)round(array_sum(array_column($res['done'], 'cents')) / $res['ordered']) : 0];
    $res['pct'] = $res['base'] ? (int)round($res['ordered'] / $res['base'] * 100) : 0;
    return $res;
}

function pct_bar(int $n, int $of, string $label = ''): string
{
    $p = $of ? (int)round($n / $of * 100) : 0;
    return '<div class="obar" title="' . $n . ' von ' . $of . '"><div class="obar-in" style="width:' . min(100, $p) . '%"></div></div><span class="small">' . ($label !== '' ? h($label) . ' ' : '') . '<b>' . $p . ' %</b> · ' . $n . ' von ' . $of . '</span>';
}

/** 2.10.1: Vor- und Nachname der erziehungsberechtigten Person getrennt abfragen (gespeichert bleibt „Vorname Nachname“ in parent_name). */
function parent_name_inputs(string $full, string $id = 'pn', string $label = ''): string
{
    $full = trim($full);
    $pos = mb_strrpos($full, ' ');
    [$first, $last] = $pos === false ? [$full, ''] : [mb_substr($full, 0, $pos), mb_substr($full, $pos + 1)];
    return ($label !== '' ? '<div class="small muted" style="margin-top:10px;font-weight:600">' . h($label) . '</div>' : '') .
        '<div class="row"><div><label for="' . $id . 'f">' . h(t('Vorname')) . '</label><input type="text" id="' . $id . 'f" name="parent_first" required maxlength="39" autocomplete="given-name" value="' . h($first) . '"></div>' .
        '<div><label for="' . $id . 'l">' . h(t('Nachname')) . '</label><input type="text" id="' . $id . 'l" name="parent_last" required maxlength="40" autocomplete="family-name" value="' . h($last) . '"></div></div>';
}


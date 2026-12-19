<?php
declare(strict_types=1);

define('APP_DIR', __DIR__);
define('ROOT_DIR', dirname(__DIR__));
define('IS_CLI', PHP_SAPI === 'cli');
$CONFIG = require ROOT_DIR . '/config.php';
define('DATA_DIR', rtrim($CONFIG['data_dir'], '/'));
define('MEDIA_DIR', rtrim((string)($CONFIG['media_dir'] ?: $CONFIG['data_dir']), '/'));
// Fehlt die Medien-Platte (NAS nicht erreichbar), wird nichts auf die Systemplatte geschrieben
define('MEDIA_OK', empty($CONFIG['media_required']) || is_file(MEDIA_DIR . '/.picselect-media'));
define('SYNC_IMPORT', rtrim((string)$CONFIG['sync_import'], '/'));
define('SYNC_EXCHANGE', rtrim((string)$CONFIG['sync_exchange'], '/'));

if (!empty($CONFIG['debug'])) {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
}
date_default_timezone_set('Europe/Vienna');
mb_internal_encoding('UTF-8');

foreach (array_merge([DATA_DIR, DATA_DIR . '/tmp'], MEDIA_OK ? [MEDIA_DIR . '/photos', MEDIA_DIR . '/cache', MEDIA_DIR . '/finals'] : []) as $d) {
    if (!is_dir($d)) {
        @mkdir($d, 0775, true);
    }
}
if (!file_exists(DATA_DIR . '/.htaccess')) {
    @file_put_contents(DATA_DIR . '/.htaccess', "Require all denied\n");
}

/** Liegt $ip in einer der Angaben (einzelne IP oder CIDR)? */
function ip_in_list(string $ip, array $list): bool
{
    foreach ($list as $entry) {
        if (strpos($entry, '/') === false) {
            if ($ip === $entry) {
                return true;
            }
            continue;
        }
        [$net, $bits] = explode('/', $entry, 2);
        $ipBin = @inet_pton($ip);
        $netBin = @inet_pton($net);
        if ($ipBin === false || $netBin === false || strlen($ipBin) !== strlen($netBin)) {
            continue;
        }
        $bits = (int)$bits;
        $bytes = intdiv($bits, 8);
        $rest = $bits % 8;
        if (substr($ipBin, 0, $bytes) !== substr($netBin, 0, $bytes)) {
            continue;
        }
        if ($rest === 0 || (ord($ipBin[$bytes]) >> (8 - $rest)) === (ord($netBin[$bytes]) >> (8 - $rest))) {
            return true;
        }
    }
    return false;
}

// Hinter dem Reverse Proxy: echte Besucher-IP und HTTPS übernehmen – nur wenn die Anfrage vom Proxy kommt
$GLOBALS['KF_CLIENT_IP'] = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
if (!IS_CLI && ip_in_list($GLOBALS['KF_CLIENT_IP'], $CONFIG['trusted_proxies'])) {
    if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $chain = array_map('trim', explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']));
        $GLOBALS['KF_CLIENT_IP'] = end($chain) ?: $GLOBALS['KF_CLIENT_IP'];
        // von rechts den ersten Eintrag nehmen, der nicht selbst ein Proxy ist
        foreach (array_reverse($chain) as $hop) {
            if ($hop !== '' && !ip_in_list($hop, $CONFIG['trusted_proxies'])) {
                $GLOBALS['KF_CLIENT_IP'] = $hop;
                break;
            }
        }
    }
    if (strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') {
        $_SERVER['HTTPS'] = 'on';
    }
    if (!empty($_SERVER['HTTP_X_FORWARDED_HOST'])) {
        $_SERVER['HTTP_HOST'] = trim(explode(',', $_SERVER['HTTP_X_FORWARDED_HOST'])[0]);
    }
}

if (!IS_CLI) {
    @mkdir(DATA_DIR . '/sessions', 0770, true);
    session_save_path(DATA_DIR . '/sessions');
    ini_set('session.gc_maxlifetime', (string)(3 * 86400));
    session_name('picselect');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
    ]);
    session_start();
}

require APP_DIR . '/db.php';
require APP_DIR . '/i18n.php';
require APP_DIR . '/helpers.php';
require APP_DIR . '/packages.php';
require APP_DIR . '/mail.php';
require APP_DIR . '/automation.php';
require APP_DIR . '/receipt.php';
require APP_DIR . '/ordermail.php';
require APP_DIR . '/translate.php';
require APP_DIR . '/crops.php';
require APP_DIR . '/jobs.php';
require APP_DIR . '/calc.php';

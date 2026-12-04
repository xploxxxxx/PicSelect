<?php
// Prüft, ob alle Texte des Elternbereichs in jeder Sprache übersetzt sind.
// Aufruf in der VM:  docker compose exec web php app/i18n_check.php
declare(strict_types=1);
define('ROOT_DIR', dirname(__DIR__));
function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }
const IS_CLI = true;
require __DIR__ . '/i18n.php';
$keys = i18n_sources();
$ok = true;
foreach (array_keys(LANGS) as $l) {
    if ($l === 'de') {
        continue;
    }
    $t = lang_table($l);
    $missing = array_values(array_filter($keys, fn($k) => !isset($t[$k]) || $t[$k] === ''));
    $mails = count($t['@mail'] ?? []);
    if ($missing || $mails < 5) {
        $ok = false;
        echo str_pad(LANGS[$l][1], 22) . count($missing) . " Texte fehlen" . ($mails < 5 ? ", Mailvorlagen unvollständig" : '') . "\n";
        foreach (array_slice($missing, 0, 10) as $k) {
            echo "    – $k\n";
        }
    }
}
echo $ok ? count($keys) . " Texte, alle " . (count(LANGS) - 1) . " Übersetzungen vollständig.\n" : '';
exit($ok ? 0 : 1);

<?php
declare(strict_types=1);
// Mehrsprachigkeit für den Elternbereich (Anmeldung, Galerie, Bestellung, Download, Mails an Eltern).
// Schlüssel ist immer der deutsche Text. Übersetzungen liegen in www/lang/<code>.php.
// Fehlt eine Übersetzung, erscheint der deutsche Text. Der Admin-Bereich bleibt deutsch.

/** Code => [Name in der Sprache, deutscher Name, Schreibrichtung] – Reihenfolge = Reihenfolge in der Auswahl */
const LANGS = [
    'de'  => ['Deutsch', 'Deutsch', 'ltr'],
    'en'  => ['English', 'Englisch', 'ltr'],
    'tr'  => ['Türkçe', 'Türkisch', 'ltr'],
    'bs'  => ['Bosanski', 'Bosnisch', 'ltr'],
    'hr'  => ['Hrvatski', 'Kroatisch', 'ltr'],
    'sr'  => ['Srpski', 'Serbisch', 'ltr'],
    'ro'  => ['Română', 'Rumänisch', 'ltr'],
    'hu'  => ['Magyar', 'Ungarisch', 'ltr'],
    'pl'  => ['Polski', 'Polnisch', 'ltr'],
    'sk'  => ['Slovenčina', 'Slowakisch', 'ltr'],
    'cs'  => ['Čeština', 'Tschechisch', 'ltr'],
    'sl'  => ['Slovenščina', 'Slowenisch', 'ltr'],
    'bg'  => ['Български', 'Bulgarisch', 'ltr'],
    'sq'  => ['Shqip', 'Albanisch', 'ltr'],
    'mk'  => ['Македонски', 'Mazedonisch', 'ltr'],
    'uk'  => ['Українська', 'Ukrainisch', 'ltr'],
    'ru'  => ['Русский', 'Russisch', 'ltr'],
    'ar'  => ['العربية', 'Arabisch', 'rtl'],
    'fa'  => ['فارسی', 'Persisch (Farsi)', 'rtl'],
    'prs' => ['دری', 'Dari', 'rtl'],
    'ps'  => ['پښتو', 'Paschtu', 'rtl'],
    'ku'  => ['Kurdî (Kurmancî)', 'Kurdisch (Kurmanci)', 'ltr'],
    'ce'  => ['Нохчийн', 'Tschetschenisch', 'ltr'],
    'so'  => ['Soomaali', 'Somali', 'ltr'],
    'it'  => ['Italiano', 'Italienisch', 'ltr'],
    'es'  => ['Español', 'Spanisch', 'ltr'],
    'fr'  => ['Français', 'Französisch', 'ltr'],
    'pt'  => ['Português', 'Portugiesisch', 'ltr'],
    'el'  => ['Ελληνικά', 'Griechisch', 'ltr'],
];

$GLOBALS['KF_LANG'] = 'de';

function lang(): string
{
    return $GLOBALS['KF_LANG'] ?? 'de';
}

function lang_valid(?string $l): ?string
{
    $l = strtolower(trim((string)$l));
    return isset(LANGS[$l]) ? $l : null;
}

/** Sprache umschalten (auch vorübergehend, z. B. für eine Mail). Gibt die bisherige zurück. */
function lang_set(?string $l): string
{
    $prev = lang();
    $GLOBALS['KF_LANG'] = lang_valid($l) ?? 'de';
    return $prev;
}

function lang_dir(?string $l = null): string
{
    return LANGS[$l ?? lang()][2] ?? 'ltr';
}

/** Übersetzungstabelle einer Sprache (einmal geladen). */
function lang_table(string $l): array
{
    static $cache = [];
    if ($l === 'de') {
        return [];
    }
    if (!isset($cache[$l])) {
        $f = dirname(__DIR__) . '/lang/' . $l . '.php';
        $cache[$l] = is_file($f) ? (array)(include $f) : [];
    }
    return $cache[$l];
}

/** Text übersetzen. {name}-Platzhalter werden durch $vars ersetzt. Ergebnis ist reiner Text (noch mit h() ausgeben). */
function t(string $de, array $vars = []): string
{
    $tab = lang_table(lang());
    $s = isset($tab[$de]) && is_string($tab[$de]) && $tab[$de] !== '' ? $tab[$de] : (function_exists('tr_table') ? (tr_table(lang())[$de] ?? $de) : $de);
    if ($vars) {
        $r = [];
        foreach ($vars as $k => $v) {
            $r['{' . $k . '}'] = (string)$v;
        }
        $s = strtr($s, $r);
    }
    return bidi_formats($s);
}

/** Von rechts nach links (Arabisch …): Formate wie 13×18 als Einheit von links nach rechts, sonst erscheint „18×13“. */
function bidi_formats(string $s): string
{
    if (lang_dir() !== 'rtl' || !preg_match('/\d\s*[x×]/u', $s)) {
        return $s;
    }
    // nur außerhalb schon isolierter Stellen; Formate (13×18) und Mengen (2×) je für sich als LTR-Insel
    $parts = preg_split('/(\x{2066}[^\x{2066}\x{2069}]*\x{2069})/u', $s, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$s];
    foreach ($parts as $i => $p) {
        if ($p === '' || str_starts_with($p, "\u{2066}")) {
            continue;
        }
        $p = (string)preg_replace('/(?<![\d.,])(\d+(?:[.,]\d+)?[x×]\d+(?:[.,]\d+)?)(?![\d])/u', "\u{2066}$1\u{2069}", $p);
        $p = (string)preg_replace('/(?<![\d.,\x{2066}])(\d+×)(?![\d\x{2069}])/u', "\u{2066}$1\u{2069}", $p);
        $parts[$i] = $p;
    }
    return implode('', $parts);
}

/** Wie t(), aber als HTML: der Text wird maskiert, die Werte in $vars werden unverändert (als HTML) eingesetzt. */
function th(string $de, array $vars = []): string
{
    $tab = lang_table(lang());
    $s = h(isset($tab[$de]) && is_string($tab[$de]) && $tab[$de] !== '' ? $tab[$de] : (function_exists('tr_table') ? (tr_table(lang())[$de] ?? $de) : $de));
    if ($vars) {
        $r = [];
        foreach ($vars as $k => $v) {
            $r['{' . $k . '}'] = (string)$v;
        }
        $s = strtr($s, $r);
    }
    return bidi_formats($s);
}

/** Übersetzte Mailvorlage [Betreff, Text] oder null (dann gilt die deutsche aus dem Admin). */
function lang_mail(string $kind, ?string $l = null): ?array
{
    $m = lang_table($l ?? lang())['@mail'][$kind] ?? null;
    return is_array($m) && count($m) === 2 ? array_values($m) : null;
}

/** Sprache für die Elternseiten bestimmen: ?lang= → Sitzung → Cookie → Browser → Deutsch. */
function i18n_init(): void
{
    $l = lang_valid($_GET['lang'] ?? null);
    if ($l) {
        $_SESSION['lang'] = $l;
        if (!headers_sent()) {
            setcookie('ps_lang', $l, ['expires' => time() + 365 * 86400, 'path' => '/', 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS'])]);
        }
    }
    $l = $l ?? lang_valid($_SESSION['lang'] ?? null) ?? lang_valid($_COOKIE['ps_lang'] ?? null) ?? lang_from_browser();
    lang_set($l);
    if (lang_dir() === 'rtl' && !IS_CLI) {
        // Pfeile („Weiter →“, „← Zurück“) zeigen in Rechts-nach-links-Schrift in die andere Richtung
        ob_start(fn(string $buf) => strtr($buf, ['←' => '→', '→' => '←']));
    }
}

function lang_from_browser(): string
{
    foreach (explode(',', (string)($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '')) as $part) {
        $tag = strtolower(trim(explode(';', $part)[0]));
        if ($tag === '') {
            continue;
        }
        if ($tag === 'fa-af') {
            return 'prs';
        }
        $map = ['nb' => null, 'sh' => 'sr', 'kmr' => 'ku', 'cnr' => 'sr'];
        $base = explode('-', $tag)[0];
        $base = array_key_exists($base, $map) ? $map[$base] : $base;
        if ($base && isset(LANGS[$base])) {
            return $base;
        }
    }
    return 'de';
}

/** Aktuelle Adresse mit anderer Sprache (für den Umschalter). */
function lang_url(string $l): string
{
    $q = $_GET;
    $q['lang'] = $l;
    unset($q['c'], $q['a']); // Kurzlinks wurden schon ausgewertet
    $path = strtok((string)($_SERVER['REQUEST_URI'] ?? 'index.php'), '?') ?: 'index.php';
    return $path . '?' . http_build_query($q);
}

/** Sprachauswahl (funktioniert auch ohne JavaScript über den Knopf). */
function lang_switcher(): string
{
    $out = '<form method="get" class="langsw" action="' . h(strtok((string)($_SERVER['REQUEST_URI'] ?? 'index.php'), '?') ?: 'index.php') . '">';
    foreach ($_GET as $k => $v) {
        if (!in_array($k, ['lang', 'c', 'a'], true) && is_string($v)) {
            $out .= '<input type="hidden" name="' . h($k) . '" value="' . h($v) . '">';
        }
    }
    $out .= '<label class="langlbl"><span aria-hidden="true" class="langglobe"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M2 12h20"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></svg></span><span class="sr">' . h(t('Sprache')) . '</span><select name="lang" onchange="this.form.submit()" aria-label="' . h(t('Sprache')) . ' / Language">';
    foreach (LANGS as $code => [$name]) {
        $out .= '<option value="' . $code . '"' . ($code === lang() ? ' selected' : '') . ' lang="' . $code . '" dir="' . LANGS[$code][2] . '">' . h($name) . '</option>';
    }
    return $out . '</select></label><noscript><button class="btn small ghost">OK</button></noscript></form>';
}

/** Hinweis, dass AGB, Einwilligung usw. nur auf Deutsch rechtsverbindlich sind (nur bei anderer Sprache). */
function lang_legal_note(): string
{
    return lang() === 'de' ? '' : '<p class="small muted langnote">' . h(t('Hinweis: Dieser Text ist nur auf Deutsch verfügbar und in der deutschen Fassung verbindlich.')) . '</p>';
}

/** Standardtexte aus der Datenbank (Paket-, Produktnamen, Hinweise), die über t() übersetzt werden, solange du sie nicht änderst. */
const I18N_EXTRA = [
    // Überschriften und Knöpfe der Eltern-Mails (MAIL_LOOK in mail.php)
    'Die Fotos sind online', 'Bald ist Bestellschluss', 'Deine Dateien sind fertig', 'Dateien herunterladen', 'Danke für die Anmeldung!', 'Abmeldung erhalten', 'Am Fototag nicht da', 'Nachbestellung noch möglich',
    'Bezahlung bei Abholung', 'Bezahlung bar bei Abholung', 'Bezahlung bar bei Abholung im Kindergarten', 'Bezahlung bar bei Abholung in der Schule',
    'Gruppenbild', 'Nur das Gruppenfoto als Abzug.',
    'Standard-Paket', '1 Wunschfoto in mehreren Größen und das Gruppenfoto.',
    'Premium-Paket', '3 Wunschfotos in mehreren Größen und das Gruppenfoto.', '3 Wunschfotos in mehreren Größen, dazu die digitalen Dateien und das Gruppenfoto.',
    'Foto 10×15', 'Foto 13×18', 'Foto 20×30', 'Digitale Datei', 'Datei (ohne Abzug)', 'Foto 13×18 + Datei',
    'Die Fotos sind nur mit dem persönlichen Zugangscode sichtbar. Bitte gib den Code nicht weiter.',
    'Ich bin erziehungsberechtigt und willige ein, dass mein Kind im Kindergarten fotografiert wird und die Fotos in einer passwortgeschützten Online-Galerie zur Bestellung bereitgestellt werden.',
];

/** Alle Texte, die t()/th() im Code verwenden – für die Prüfung der Übersetzungen. */
function i18n_sources(): array
{
    $keys = array_fill_keys(I18N_EXTRA, true);
    $files = array_merge([dirname(__DIR__) . '/index.php', dirname(__DIR__) . '/dl.php'], glob(__DIR__ . '/*.php'));
    foreach ($files as $f) {
        $src = (string)file_get_contents($f);
        if (preg_match_all("/\\bt[h]?\\(\\s*'((?:[^'\\\\]|\\\\.)*)'/u", $src, $m)) {
            foreach ($m[1] as $k) {
                $keys[stripslashes($k)] = true;
            }
        }
    }
    return array_keys($keys);
}

/** Zahlen, Beträge und Formate in Rechts-nach-links-Sprachen als links-nach-rechts-Block isolieren. */
function bidi_ltr(string $s): string
{
    return lang_dir() === 'rtl' ? "\u{2066}" . $s . "\u{2069}" : $s;
}

function ucfirst_u(string $s): string
{
    return mb_strtoupper(mb_substr($s, 0, 1)) . mb_substr($s, 1);
}

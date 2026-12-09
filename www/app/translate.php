<?php
declare(strict_types=1);
// Übersetzungen für Texte, die im Admin entstehen (Pakete, Produkte, Einwilligung, Zahlungshinweis …).
// Die festen Texte des Elternbereichs stehen in www/lang/*.php. Für alles, was du selbst anlegst, übersetzt die
// Claude-Schnittstelle (API) im Hintergrund in alle Sprachen. Ergebnisse liegen in der Tabelle `translations`
// und lassen sich im Admin unter „Übersetzungen“ prüfen und ändern. Ohne Schlüssel bleibt alles wie bisher deutsch.

const TR_MODELS = [
    'claude-sonnet-5-5' => 'Claude Sonnet 5.5 (empfohlen, sehr gut auch bei seltenen Sprachen)',
    'claude-haiku-5-5' => 'Claude Haiku 5.5 (günstiger, schneller)',
    'claude-opus-5-5' => 'Claude Opus 5.5 (beste Qualität, teurer)',
];
const TR_API_VERSION = '2026-10-21';
define('TR_ENDPOINT', getenv('KF_ANTHROPIC_URL') ?: 'https://api.anthropic.com/v1/messages'); // zum Testen umstellbar

/** Übersetzungen einer Sprache aus der Datenbank (Quelltext => Übersetzung). */
function tr_table(string $lang): array
{
    static $cache = [];
    if ($lang === 'de' || !function_exists('db')) {
        return [];
    }
    if (!isset($cache[$lang])) {
        $cache[$lang] = [];
        try {
            foreach (rows("SELECT src, text FROM translations WHERE lang = ? AND text <> ''", [$lang]) as $r) {
                $cache[$lang][$r['src']] = $r['text'];
            }
        } catch (Throwable $e) {
            // Tabelle fehlt noch (vor dem Datenbank-Umbau): einfach deutsch
        }
    }
    return $cache[$lang];
}

/** Alle Texte aus dem Admin, die Eltern zu sehen bekommen: Quelltext => wo er vorkommt. */
function tr_sources(): array
{
    $out = [];
    $add = function (?string $s, string $where) use (&$out): void {
        $s = trim((string)$s);
        if ($s !== '' && preg_match('/\p{L}/u', $s)) {
            $out[$s] = $out[$s] ?? $where;
        }
    };
    foreach (rows('SELECT p.name, p.description, g.name AS gname, k.name AS kname FROM packages p
        LEFT JOIN groups_ g ON g.id = p.group_id LEFT JOIN kindergartens k ON k.id = g.kg_id WHERE p.active = 1') as $p) {
        $where = 'Paket' . ($p['kname'] ? ' (' . $p['kname'] . ' · ' . $p['gname'] . ')' : ' (Vorlage)');
        $add($p['name'], $where);
        $add($p['description'], $where . ', Beschreibung');
    }
    foreach (rows('SELECT name, description FROM products') as $p) {
        $add($p['name'], 'Produkt');
        $add($p['description'], 'Produkt, Beschreibung');
    }
    $add(setting('consent_text'), 'Einwilligung im Fragebogen');
    $add(setting('privacy_text'), 'Hinweis in der Fußzeile');
    foreach (rows('SELECT name, card_cfg, kind FROM kindergartens WHERE active = 1') as $k) {
        $add(kg_card_cfg($k)['pay'] ?? '', 'Zahlungshinweis (' . $k['name'] . ')');
    }
    // Was schon fest übersetzt mitkommt (lang/*.php), braucht keine eigene Übersetzung
    $fixed = lang_table('en');
    return array_filter($out, fn($s) => !isset($fixed[$s]), ARRAY_FILTER_USE_KEY);
}

/** Wie viele Sprachen je Quelltext übersetzt sind. */
function tr_status(): array
{
    $n = [];
    foreach (rows("SELECT src, COUNT(*) AS n, SUM(checked) AS ok FROM translations WHERE text <> '' GROUP BY src") as $r) {
        $n[$r['src']] = ['n' => (int)$r['n'], 'ok' => (int)$r['ok']];
    }
    return $n;
}

function tr_key(): string
{
    return trim(setting('anthropic_api_key'));
}

/**
 * Einen Text über die Claude-Schnittstelle in alle Sprachen übersetzen.
 * Gibt [Sprache => Übersetzung] zurück oder wirft eine Exception mit verständlicher Meldung.
 */
function tr_translate_one(string $src): array
{
    $key = tr_key();
    if ($key === '') {
        throw new RuntimeException('Kein API-Schlüssel eingetragen (Einstellungen → Übersetzungen).');
    }
    $langs = [];
    foreach (LANGS as $code => [$native, $de]) {
        if ($code !== 'de') {
            $langs[$code] = $de;
        }
    }
    $system = 'Du übersetzt kurze Texte für ein Online-Bestellsystem für Kindergarten- und Schulfotos in Österreich. '
        . 'Die Leser sind Eltern. Sprich sie mit „du“ an bzw. in der vertrauten Form der Zielsprache, wo das üblich ist. '
        . 'Übersetze natürlich und knapp, nicht wörtlich. Formate wie 13×18, 10×15, Zahlen, Preise, Eigennamen und Markennamen bleiben unverändert. '
        . 'Paketnamen wie „Premium-Paket“ als natürlichen Produktnamen der Zielsprache. Platzhalter in geschweiften Klammern wie {datum} bleiben genau so stehen. '
        . 'Kurdisch = Kurmandschi in lateinischer Schrift, Dari = afghanisches Persisch, Serbisch in lateinischer Schrift. '
        . 'Antworte ausschließlich mit einem JSON-Objekt: Schlüssel ist der Sprachcode, Wert die Übersetzung. Keine Erklärungen.';
    $user = "Sprachen (Code: Sprache):\n" . implode("\n", array_map(fn($c, $n) => "$c: $n", array_keys($langs), $langs))
        . "\n\nText auf Deutsch:\n" . $src;
    $body = json_encode([
        'model' => setting('anthropic_model', 'claude-sonnet-5-5') ?: 'claude-sonnet-5-5',
        'max_tokens' => 4000,
        'system' => $system,
        'messages' => [['role' => 'user', 'content' => $user]],
    ], JSON_UNESCAPED_UNICODE);
    $ctx = stream_context_create(['http' => [
        'method' => 'POST',
        'header' => "content-type: application/json\r\nx-api-key: $key\r\nanthropic-version: " . TR_API_VERSION . "\r\n",
        'content' => $body,
        'timeout' => 90,
        'ignore_errors' => true,
    ]]);
    $resp = @file_get_contents(TR_ENDPOINT, false, $ctx);
    $status = 0;
    $headers = function_exists('http_get_last_response_headers') ? (http_get_last_response_headers() ?? []) : ($http_response_header ?? []);
    if ($headers && preg_match('#^HTTP/\S+\s+(\d{3})#', (string)$headers[0], $m)) {
        $status = (int)$m[1];
    }
    if ($resp === false) {
        throw new RuntimeException('Die Claude-Schnittstelle ist nicht erreichbar (Internetverbindung des Servers prüfen).');
    }
    $j = json_decode($resp, true);
    if ($status >= 400 || !is_array($j) || isset($j['error'])) {
        $msg = (string)($j['error']['message'] ?? ('HTTP ' . $status));
        if ($status === 401) {
            $msg = 'Der API-Schlüssel ist ungültig.';
        } elseif ($status === 400 && stripos($msg, 'credit') !== false) {
            $msg = 'Kein Guthaben mehr in der Claude Console (API-Guthaben aufgebraucht).';
        } elseif ($status === 429) {
            $msg = 'Zu viele Anfragen – es wird später noch einmal versucht.';
        }
        throw new RuntimeException($msg);
    }
    $text = '';
    foreach ((array)($j['content'] ?? []) as $c) {
        if (($c['type'] ?? '') === 'text') {
            $text .= $c['text'];
        }
    }
    if (!preg_match('/\{.*\}/s', $text, $m) || !is_array($out = json_decode($m[0], true))) {
        throw new RuntimeException('Die Antwort der Schnittstelle war nicht lesbar.');
    }
    $res = [];
    foreach ($langs as $code => $_) {
        $v = trim((string)($out[$code] ?? ''));
        if ($v !== '') {
            $res[$code] = $v;
        }
    }
    return $res;
}

/** Übersetzungen speichern. Von dir geänderte oder geprüfte Sprachen werden nie überschrieben. */
function tr_store(string $src, array $res, bool $force = false): int
{
    $n = 0;
    foreach ($res as $lang => $text) {
        $row = row('SELECT checked FROM translations WHERE src = ? AND lang = ?', [$src, $lang]);
        if ($row && (int)$row['checked'] && !$force) {
            continue;
        }
        q('INSERT INTO translations (src, lang, text, checked, updated_at) VALUES (?, ?, ?, 0, CURRENT_TIMESTAMP)
            ON CONFLICT(src, lang) DO UPDATE SET text = excluded.text, checked = 0, updated_at = CURRENT_TIMESTAMP', [$src, $lang, $text]);
        $n++;
    }
    return $n;
}

/**
 * Fehlende Übersetzungen nachholen (Hintergrunddienst und Knopf „Jetzt übersetzen“).
 * $max begrenzt die Zahl der Texte je Durchlauf. Gibt [übersetzt, Fehlermeldung|null] zurück.
 */
function tr_run(int $max = 5): array
{
    if (tr_key() === '') {
        return [0, null];
    }
    $need = count(LANGS) - 1;
    $status = tr_status();
    $done = 0;
    foreach (array_keys(tr_sources()) as $src) {
        if (($status[$src]['n'] ?? 0) >= $need) {
            continue;
        }
        if ($done >= $max) {
            break;
        }
        try {
            tr_store($src, tr_translate_one($src));
            $done++;
        } catch (Throwable $e) {
            set_setting('tr_last_error', date('d.m.Y H:i') . ': ' . $e->getMessage());
            if (function_exists('worker_log')) {
                worker_log('Übersetzung: ' . $e->getMessage(), 'error');
            }
            return [$done, $e->getMessage()];
        }
    }
    if ($done) {
        set_setting('tr_last_error', '');
        if (function_exists('worker_log')) {
            worker_log("Übersetzung: $done Texte in alle Sprachen übersetzt");
        }
    }
    return [$done, null];
}

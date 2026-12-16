<?php
declare(strict_types=1);
// Mailversand über SMTP (ohne Zusatzbibliotheken) und Textvorlagen

const MAIL_TEMPLATES = [
    'online' => [
        'Die Fotos von {kind} sind online',
        "Hallo {eltern},\n\ndie Fotos vom Fototag sind online. Mit diesem Link kommst du direkt in die Galerie:\n{link}\n\nMarkiere deine Lieblingsfotos mit dem Herz und wähle daraus die Fotos für dein {paket}. Bestellschluss ist am {frist}.\n\nLiebe Grüße\n{studio}",
    ],
    'reminder' => [
        'Noch {tage} bis zum Bestellschluss',
        "Hallo {eltern},\n\nam {frist} ist Bestellschluss für die Fotos von {kind}.{favoriten}\n\nHier geht es zur Galerie:\n{link}\n\nLiebe Grüße\n{studio}",
    ],
    'order' => [
        'Deine Fotobestellung bei {studio}',
        "Hallo {eltern},\n\nvielen Dank für deine Bestellung!\n\n{bestellung}\nGesamtbetrag: {summe}\n{zahlung}.\n\nBis {frist} kannst du mit derselben Karte nachbestellen:\n{link}\n\nLiebe Grüße\n{studio}",
    ],
    'delivery' => [
        'Deine Dateien von {kind} sind fertig',
        "Hallo {eltern},\n\ndie bestellten Dateien von {kind} sind fertig bearbeitet. Hier kannst du sie herunterladen:\n{link}\n\nDer Link gilt bis {bis}.\n\nLiebe Grüße\n{studio}",
    ],
    'registration' => [
        'Anmeldung zum Fototag – {studio}',
        "Hallo {eltern},\n\ndanke für die Anmeldung!\n\n{details}\n\nAm Fototag bekommt dein Kind eine Karte mit dem Zugangscode zur Online-Galerie. Sobald die Fotos online sind, bekommst du eine E-Mail.\n\nLiebe Grüße\n{studio}",
    ],
    'deregistration' => [
        'Abmeldung: {kind}',
        "Hallo {eltern},\n\nwir haben es vermerkt: {kind} wird am Fototag nicht fotografiert, auch nicht beim Gruppenfoto.\n\n{details}\n\nLiebe Grüße\n{studio}",
    ],
];

const MAIL_TEMPLATE_LABELS = [
    'online' => 'Fotos sind online',
    'reminder' => 'Erinnerung vor Bestellschluss',
    'order' => 'Bestellbestätigung',
    'delivery' => 'Dateien fertig (Download-Link)',
    'registration' => 'Bestätigung Online-Fragebogen',
    'deregistration' => 'Bestätigung Abmeldung (keine Bestellung, nicht aufs Gruppenfoto)',
];

/** Betreff und Text einer Vorlage mit eingesetzten Werten. Für andere Sprachen gilt die mitgelieferte Übersetzung. */
function mail_template(string $kind, array $vars, ?string $lang = null): array
{
    [$subj, $body] = MAIL_TEMPLATES[$kind];
    $subj = setting('mail_subj_' . $kind) !== '' ? setting('mail_subj_' . $kind) : $subj;
    $body = setting('mail_body_' . $kind) !== '' ? setting('mail_body_' . $kind) : $body;
    $lang = lang_valid($lang) ?? 'de';
    if ($lang !== 'de' && ($tr = lang_mail($kind, $lang))) {
        [$subj, $body] = $tr;
    }
    $vars += ['studio' => setting('studio_name', 'Fotostudio')];
    $repl = [];
    foreach ($vars as $k => $v) {
        $repl['{' . $k . '}'] = (string)$v;
    }
    $sig = setting('contact');
    return [strtr($subj, $repl), strtr($body, $repl) . ($sig !== '' ? "\n" . $sig : '') . "\n"];
}

function smtp_config(): array
{
    global $CONFIG;
    $env = $CONFIG['smtp'] ?? [];
    if (!empty($env['host'])) {
        return $env + ['from_name' => setting('mail_from_name') ?: setting('studio_name')];
    }
    return [
        'host' => setting('smtp_host'), 'port' => (int)setting('smtp_port', '587'), 'secure' => setting('smtp_secure', 'tls'),
        'user' => setting('smtp_user'), 'pass' => setting('smtp_pass'),
        'from' => setting('smtp_from') ?: setting('admin_email'),
        'from_name' => setting('mail_from_name') ?: setting('studio_name'),
        'from_env' => false,
    ];
}

function smtp_from_env(): bool
{
    global $CONFIG;
    return !empty($CONFIG['smtp']['host']);
}

/**
 * Mail über SMTP senden. Gibt [true, ''] oder [false, Fehlermeldung] zurück.
 */
/** $attach: Liste von [Dateiname, Inhalt, MIME-Typ]; $html: HTML-Fassung, $inline: [cid => [Name, Inhalt, MIME?]] für Bilder im HTML. */
function smtp_send(string $to, string $subject, string $body, ?string $replyTo = null, array $attach = [], ?string $html = null, array $inline = []): array
{
    $c = smtp_config();
    if (empty($c['host'])) {
        return [false, 'Kein SMTP-Server eingestellt'];
    }
    if (empty($c['from']) || !filter_var($c['from'], FILTER_VALIDATE_EMAIL)) {
        return [false, 'Absenderadresse fehlt'];
    }
    $secure = strtolower((string)$c['secure']);
    $port = (int)($c['port'] ?: ($secure === 'ssl' ? 465 : 587));
    $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'SNI_enabled' => true]]);
    $fp = @stream_socket_client(($secure === 'ssl' ? 'ssl://' : 'tcp://') . $c['host'] . ':' . $port, $errno, $errstr, 20, STREAM_CLIENT_CONNECT, $ctx);
    if (!$fp) {
        return [false, "Verbindung zu {$c['host']}:$port fehlgeschlagen: $errstr"];
    }
    stream_set_timeout($fp, 30);
    $read = function () use ($fp): array {
        $data = '';
        while (($line = fgets($fp, 2048)) !== false) {
            $data .= $line;
            if (strlen($line) < 4 || $line[3] !== '-') {
                break;
            }
        }
        return [(int)substr($data, 0, 3), trim($data)];
    };
    $cmd = function (string $line, array $ok) use ($fp, $read): array {
        fwrite($fp, $line . "\r\n");
        [$code, $msg] = $read();
        if (!in_array($code, $ok, true)) {
            throw new RuntimeException((str_starts_with($line, 'AUTH') || strlen($line) > 60 ? strtok($line, ' ') : $line) . ' → ' . $msg);
        }
        return [$code, $msg];
    };
    try {
        [$code, $msg] = $read();
        if ($code !== 220) {
            throw new RuntimeException('Begrüßung: ' . $msg);
        }
        $host = gethostname() ?: 'localhost';
        $cmd('EHLO ' . $host, [250]);
        if ($secure === 'tls') {
            $cmd('STARTTLS', [220]);
            if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) {
                throw new RuntimeException('TLS-Verschlüsselung fehlgeschlagen');
            }
            $cmd('EHLO ' . $host, [250]);
        }
        if (!empty($c['user'])) {
            $cmd('AUTH LOGIN', [334]);
            $cmd(base64_encode((string)$c['user']), [334]);
            $cmd(base64_encode((string)$c['pass']), [235]);
        }
        $cmd('MAIL FROM:<' . $c['from'] . '>', [250]);
        $cmd('RCPT TO:<' . $to . '>', [250, 251]);
        $cmd('DATA', [354]);
        $enc = fn(string $s) => preg_match('/[^\x20-\x7e]/', $s) ? mb_encode_mimeheader($s, 'UTF-8', 'B', "\r\n") : $s;
        $domain = substr(strrchr($c['from'], '@'), 1);
        $headers = [
            'Date: ' . date('r'),
            'From: ' . ($c['from_name'] ? $enc(str_replace(['"', "\r", "\n"], '', (string)$c['from_name'])) . ' ' : '') . '<' . $c['from'] . '>',
            'To: <' . $to . '>',
            'Subject: ' . $enc($subject),
            'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . $domain . '>',
            'MIME-Version: 1.0',
        ];
        if ($replyTo && filter_var($replyTo, FILTER_VALIDATE_EMAIL)) {
            $headers[] = 'Reply-To: <' . $replyTo . '>';
        }
        $qp = fn(string $t) => quoted_printable_encode(str_replace("\n", "\r\n", str_replace(["\r\n", "\r"], "\n", $t)));
        $bnd = fn() => 'ps-' . bin2hex(random_bytes(12));
        $part = function (string $type, string $data) use ($qp): string {
            return "Content-Type: $type; charset=UTF-8\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\n" . $qp($data) . "\r\n";
        };
        $bin = function (string $mime, string $name, string $data, string $disp, ?string $cid = null): string {
            $ascii = preg_replace('/[^A-Za-z0-9._ -]/', '_', str_replace(['"', "\r", "\n"], '', $name));
            return "Content-Type: $mime; name=\"$ascii\"\r\nContent-Transfer-Encoding: base64\r\n" . ($cid ? "Content-ID: <$cid>\r\n" : '') .
                "Content-Disposition: $disp; filename=\"$ascii\"\r\n\r\n" . chunk_split(base64_encode($data), 76, "\r\n");
        };
        // Inhalt: Text, oder Text + HTML (mit eingebetteten Bildern)
        if ($html === null) {
            $contentType = 'text/plain; charset=UTF-8';
            $content = null;
        } else {
            $alt = $bnd();
            $content = "--$alt\r\n" . $part('text/plain', $body);
            if ($inline) {
                $rel = $bnd();
                $relBody = "--$rel\r\n" . $part('text/html', $html);
                foreach ($inline as $cid => $img) {
                    $relBody .= "--$rel\r\n" . $bin($img[2] ?? 'image/jpeg', (string)$img[0], (string)$img[1], 'inline', (string)$cid);
                }
                $relBody .= "--$rel--\r\n";
                $content .= "--$alt\r\nContent-Type: multipart/related; boundary=\"$rel\"\r\n\r\n" . $relBody;
            } else {
                $content .= "--$alt\r\n" . $part('text/html', $html);
            }
            $content .= "--$alt--";
            $contentType = 'multipart/alternative; boundary="' . $alt . '"';
        }
        if (!$attach) {
            if ($content === null) {
                $headers[] = 'Content-Type: text/plain; charset=UTF-8';
                $headers[] = 'Content-Transfer-Encoding: quoted-printable';
                $msgBody = $qp($body);
            } else {
                $headers[] = 'Content-Type: ' . $contentType;
                $msgBody = $content;
            }
        } else { // mit Anhang: multipart/mixed
            $b = $bnd();
            $headers[] = 'Content-Type: multipart/mixed; boundary="' . $b . '"';
            $msgBody = "--$b\r\n" . ($content === null ? $part('text/plain', $body) : "Content-Type: $contentType\r\n\r\n" . $content . "\r\n");
            foreach ($attach as [$name, $data, $mime]) {
                $msgBody .= "--$b\r\n" . $bin($mime, (string)$name, (string)$data, 'attachment');
            }
            $msgBody .= "--$b--";
        }
        $msgBody = preg_replace('/^\./m', '..', $msgBody);
        fwrite($fp, implode("\r\n", $headers) . "\r\n\r\n" . $msgBody . "\r\n.\r\n");
        [$code, $msg] = $read();
        if ($code !== 250) {
            throw new RuntimeException('Nachricht abgelehnt: ' . $msg);
        }
        fwrite($fp, "QUIT\r\n");
        fclose($fp);
        return [true, ''];
    } catch (Throwable $e) {
        @fwrite($fp, "QUIT\r\n");
        @fclose($fp);
        return [false, $e->getMessage()];
    }
}

/** Mail senden und protokollieren. $kind z. B. 'order', $ref z. B. 'child:12'. */
function send_mail(string $to, string $subject, string $body, string $kind = 'info', string $ref = '', array $attach = []): bool
{
    if (setting('mail_enabled') !== '1' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return false;
    }
    [$ok, $err] = smtp_send($to, $subject, $body, setting('admin_email') ?: null, $attach);
    q('INSERT INTO mail_log (to_addr, subject, kind, ref, ok, error) VALUES (?, ?, ?, ?, ?, ?)', [$to, $subject, $kind, $ref, $ok ? 1 : 0, $err ?: null]);
    return $ok;
}

/** HTML-Mail (mit Textfassung und eingebetteten Bildern) senden und protokollieren. */
function send_mail_html(string $to, string $subject, string $text, string $html, array $inline = [], string $kind = 'info', string $ref = ''): bool
{
    if (setting('mail_enabled') !== '1' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return false;
    }
    [$ok, $err] = smtp_send($to, $subject, $text, setting('admin_email') ?: null, [], $html, $inline);
    q('INSERT INTO mail_log (to_addr, subject, kind, ref, ok, error) VALUES (?, ?, ?, ?, ?, ?)', [$to, $subject, $kind, $ref, $ok ? 1 : 0, $err ?: null]);
    return $ok;
}

/** Überschrift und Knopf der Eltern-Mails im gleichen Aussehen wie die Bestellbestätigung (2.10). */
const MAIL_LOOK = [
    'online' => ['Die Fotos sind online', 'Zur Galerie'],
    'reminder' => ['Bald ist Bestellschluss', 'Zur Galerie'],
    'delivery' => ['Deine Dateien sind fertig', 'Dateien herunterladen'],
    'registration' => ['Danke für die Anmeldung!', ''],
    'deregistration' => ['Abmeldung erhalten', ''],
    'absent' => ['Am Fototag nicht da', ''],
    'reorder' => ['Nachbestellung noch möglich', 'Zur Galerie'],
];

/** Fußzeile aller HTML-Mails: Studio, Kontakt (Telefon/Mail als Link), Datenschutz und Impressum. */
function mail_footer_html(): string
{
    $lines = function_exists('studio_contact_lines') ? studio_contact_lines() : [];
    return '<div style="font-size:12px;color:#6b6f76;padding:14px 6px;line-height:1.6"><b>' . h(setting('studio_name', 'Fotostudio')) . '</b><br>' . implode(' · ', array_map(function ($l) {
        if (filter_var($l, FILTER_VALIDATE_EMAIL)) {
            return '<a href="mailto:' . h($l) . '" style="color:#6b6f76">' . h($l) . '</a>';
        }
        if (preg_match('/^\+?[\d\s\/()-]{6,}$/', $l)) {
            return '<a href="tel:' . h(preg_replace('/[^0-9+]/', '', $l)) . '" style="color:#6b6f76">' . h($l) . '</a>';
        }
        return h($l);
    }, $lines)) .
        (setting('contact') !== '' ? '<br>' . h(setting('contact')) : '') . '<br><a href="' . h(base_url() . '/index.php?p=datenschutz') . '" style="color:#6b6f76">' . h(t('Datenschutz')) . '</a> · <a href="' . h(base_url() . '/index.php?p=impressum') . '" style="color:#6b6f76">' . h(t('Impressum')) . '</a></div>';
}

/** Logo als eingebettetes Bild (oder Studioname) für den Kopf der HTML-Mails. Fügt das Bild zu $inline hinzu. */
function mail_logo_html(array &$inline): string
{
    $studio = setting('studio_name', 'Fotostudio');
    if (defined('DATA_DIR') && is_file(DATA_DIR . '/logo.png')) {
        $inline['logo'] = ['logo.png', (string)file_get_contents(DATA_DIR . '/logo.png'), 'image/png'];
        return '<img src="cid:logo" alt="' . h($studio) . '" style="max-height:56px;max-width:220px;display:block">';
    }
    return '<div style="font-size:20px;font-weight:700">' . h($studio) . '</div>';
}

/**
 * Text einer Eltern-Mail in das gemeinsame Aussehen setzen: Logo, Überschrift, Absätze, Knopf, Fußzeile.
 * $url: Hauptlink – er wird als Knopf gezeigt und aus dem Text genommen. Gibt [html, inline] zurück.
 */
function mail_layout(string $headline, string $text, string $button = '', string $url = ''): array
{
    $inline = [];
    if ($url !== '') {
        $text = implode("\n", array_filter(explode("\n", $text), fn($l) => trim($l) !== $url));
    }
    $paras = preg_split('/\n\s*\n/', trim($text)) ?: [];
    $body = '';
    foreach ($paras as $p) {
        $p = h(trim($p));
        $p = preg_replace('~(https?://[^\s<]+)~', '<a href="$1" style="color:#2f6f5e">$1</a>', $p);
        $body .= '<p style="margin:0 0 12px;line-height:1.5">' . nl2br($p) . '</p>';
    }
    $btn = $button !== '' && $url !== '' ? '<p style="margin:18px 0 6px"><a href="' . h($url) . '" style="display:inline-block;background:#2f6f5e;color:#fff;text-decoration:none;padding:12px 20px;border-radius:4px;font-weight:700;line-height:20px">' . h($button) . '</a></p>' : '';
    $html = '<!doctype html><html lang="' . h(lang()) . '" dir="' . lang_dir() . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"></head>' .
        '<body style="margin:0;background:#f5f5f7;font-family:-apple-system,BlinkMacSystemFont,Segoe UI,Roboto,Helvetica,Arial,sans-serif;color:#1f2328">' .
        '<div style="max-width:640px;margin:0 auto;padding:20px 12px"><div style="background:#fff;border:1px solid #e5e5ea;border-radius:4px;padding:22px">' .
        '<div style="border-bottom:2px solid #2f6f5e;padding-bottom:12px;margin-bottom:16px">' . mail_logo_html($inline) . '</div>' .
        '<h1 style="font-size:22px;margin:0 0 12px">' . h($headline) . '</h1>' . $body . $btn . '</div>' . mail_footer_html() . '</div></body></html>';
    return [$html, $inline];
}

/** Eltern-Mail im gemeinsamen Aussehen senden ($text = Textfassung, $plainBody = Text ohne Kontakt-Anhang für die HTML-Fassung). */
function send_parent_mail(string $kind, string $to, string $subj, string $text, string $plainBody, string $url = '', string $ref = '', ?string $lang = null): bool
{
    $prev = lang_set($lang ?? lang());
    [$head, $btn] = MAIL_LOOK[$kind] ?? [$subj, ''];
    [$html, $inline] = mail_layout(t($head), $plainBody, $btn !== '' ? t($btn) : '', $url);
    lang_set($prev);
    return send_mail_html($to, $subj, $text, $html, $inline, $kind, $ref);
}

/** Vorlage einsetzen und senden ($lang = Sprache der Eltern). Eltern-Mails gehen als HTML im Aussehen der Bestellbestätigung. */
function send_template(string $kind, string $to, array $vars, string $ref = '', ?string $lang = null, array $attach = []): bool
{
    [$subj, $body] = mail_template($kind, $vars, $lang);
    $plain = $body;
    $sig = setting('contact');
    if ($sig !== '' && str_ends_with(rtrim($plain), $sig)) { // Kontakt steht in der HTML-Fassung in der Fußzeile
        $plain = substr(rtrim($plain), 0, -strlen($sig));
    }
    $lines = function_exists('studio_contact_lines') ? studio_contact_lines() : [];
    if ($lines && in_array($kind, ['delivery', 'registration', 'deregistration', 'reminder'], true)) { // Kontakt am Ende, falls die Vorlage ihn nicht schon enthält
        $missing = array_filter($lines, fn($l) => !str_contains($body, $l));
        if ($missing && count($missing) === count($lines)) {
            $body = rtrim($body) . "\n\n-- \n" . setting('studio_name') . "\n" . implode("\n", $lines) . "\n";
        }
    }
    if (!$attach && isset(MAIL_LOOK[$kind])) {
        return send_parent_mail($kind, $to, $subj, $body, $plain, (string)($vars['link'] ?? ''), $ref, $lang);
    }
    return send_mail($to, $subj, $body, $kind, $ref, $attach);
}

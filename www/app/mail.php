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

/** Vorlage einsetzen und senden ($lang = Sprache der Eltern). */
function send_template(string $kind, string $to, array $vars, string $ref = '', ?string $lang = null, array $attach = []): bool
{
    [$subj, $body] = mail_template($kind, $vars, $lang);
    $lines = function_exists('studio_contact_lines') ? studio_contact_lines() : [];
    if ($lines && in_array($kind, ['delivery', 'registration', 'deregistration', 'reminder'], true)) { // Kontakt am Ende, falls die Vorlage ihn nicht schon enthält
        $missing = array_filter($lines, fn($l) => !str_contains($body, $l));
        if ($missing && count($missing) === count($lines)) {
            $body = rtrim($body) . "\n\n-- \n" . setting('studio_name') . "\n" . implode("\n", $lines) . "\n";
        }
    }
    return send_mail($to, $subj, $body, $kind, $ref, $attach);
}

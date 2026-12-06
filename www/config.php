<?php
// PicSelect – Konfiguration
// Auf dem Server kommt alles aus den Umgebungsvariablen (Datei .env neben docker-compose.yml).
// Alle anderen Einstellungen (Studio-Name, Texte, Preise, Mail …) machst du im Admin-Bereich.
$env = static fn(string $k, string $d = ''): string => (string)(getenv($k) !== false ? getenv($k) : $d);

return [
    // Datenbank, Vorschaubilder, fertige Dateien
    'data_dir' => $env('KF_DATA_DIR', __DIR__ . '/data'),
    // Fotos, fertige Dateien und Vorschauen (auf dem Server: Medien-Platte vom NAS). Leer = wie data_dir.
    'media_dir' => $env('KF_MEDIA_DIR'),
    'media_required' => $env('KF_MEDIA_REQUIRED') === '1',
    'update_repo' => $env('KF_UPDATE_REPO', 'xploxxxxx/PicSelect'),

    // Syncthing-Ordner: Import (vom Mac, nur lesen) und Austausch (Bearbeitung, Fertig, Labor)
    'sync_import' => $env('KF_SYNC_IMPORT'),
    'sync_exchange' => $env('KF_SYNC_EXCHANGE'),

    // Öffentliche Adresse der Galerie, z. B. https://galerie.lotharprokop.com (steht in den QR-Codes)
    'base_url' => rtrim($env('KF_BASE_URL'), '/'),

    // IP-Adressen des Reverse Proxys (Komma getrennt, auch CIDR wie 10.0.0.0/24).
    // Nur von dort werden X-Forwarded-For/-Proto übernommen.
    'trusted_proxies' => array_values(array_filter(array_map('trim', explode(',', $env('KF_TRUSTED_PROXIES', '127.0.0.1'))))),

    // Fehler anzeigen (nur zum Testen)
    'debug' => $env('KF_DEBUG') === '1',

    // Max. Fehlversuche bei der Code-Eingabe pro IP und Stunde
    'max_code_attempts' => (int)$env('KF_MAX_CODE_ATTEMPTS', '20'),

    // Mailversand (SMTP). Leer = Einstellungen aus dem Admin-Bereich verwenden.
    'smtp' => [
        'host' => $env('KF_SMTP_HOST'),
        'port' => (int)$env('KF_SMTP_PORT', '587'),
        'secure' => $env('KF_SMTP_SECURE', 'tls'),   // tls (STARTTLS), ssl oder none
        'user' => $env('KF_SMTP_USER'),
        'pass' => $env('KF_SMTP_PASS'),
        'from' => $env('KF_MAIL_FROM'),
    ],
];

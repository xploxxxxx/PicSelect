<?php
declare(strict_types=1);
// PicSelect – Hintergrunddienst
//   php app/worker.php            läuft dauerhaft (im Container „worker“)
//   php app/worker.php once       ein Durchlauf mit allen Aufgaben
//   php app/worker.php mail ADR   Testmail senden
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}
require __DIR__ . '/bootstrap.php';

$cmd = $argv[1] ?? 'run';
if ($cmd === 'once') {
    worker_tick(true);
    exit(0);
}
if ($cmd === 'mail') {
    [$ok, $err] = smtp_send((string)($argv[2] ?? ''), 'PicSelect Testmail', "Der Mailversand funktioniert.\n");
    echo $ok ? "OK\n" : "Fehler: $err\n";
    exit($ok ? 0 : 1);
}

$stop = false;
if (function_exists('pcntl_async_signals')) {
    pcntl_async_signals(true);
    pcntl_signal(SIGTERM, function () use (&$stop) { $stop = true; });
    pcntl_signal(SIGINT, function () use (&$stop) { $stop = true; });
}
worker_log('Hintergrunddienst gestartet');
$errors = 0;
while (!$stop) {
    try {
        worker_tick();
        $errors = 0;
    } catch (Throwable $e) {
        $errors++;
        try {
            if (db()->inTransaction()) {
                db()->rollBack();
            }
            worker_log('Fehler: ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')', 'error');
        } catch (Throwable $e2) {
            fwrite(STDERR, 'Fehler: ' . $e->getMessage() . "\n");
        }
    }
    for ($i = 0; $i < ($errors ? 60 : 15) && !$stop; $i++) {
        sleep(1);
    }
}
worker_log('Hintergrunddienst beendet');

<?php
declare(strict_types=1);
// PDF-Erzeugung mit headless Chromium (Druckansichten im Admin).

function chromium_path(): ?string
{
    $env = getenv('KF_CHROMIUM');
    if ($env && is_file($env)) {
        return $env;
    }
    return tool_path('chromium') ?? tool_path('chromium-browser') ?? tool_path('google-chrome');
}

/** Gemeinsame Aufrufparameter für Chromium (ohne Netz-Dienste, ohne Proxy). */
function chromium_cmd(string $chrome, string $tmp, string $url): string
{
    return 'HOME=' . escapeshellarg($tmp) . ' timeout 90 ' . escapeshellarg($chrome) . ' --headless=new --no-sandbox --disable-gpu --disable-dev-shm-usage --no-first-run --no-default-browser-check --no-pdf-header-footer' .
        ' --no-proxy-server --disable-background-networking --disable-component-update --disable-sync --disable-extensions --disable-features=Translate,MediaRouter,OptimizationHints' .
        ' --run-all-compositor-stages-before-draw --virtual-time-budget=10000 --user-data-dir=' . escapeshellarg($tmp . '/profil') .
        ' --print-to-pdf=' . escapeshellarg($tmp . '/out.pdf') . ' ' . escapeshellarg($url) . ' 2>&1';
}

/** Eine vollständige HTML-Seite (ohne externe Bilder) in ein PDF umwandeln. Gibt die PDF-Daten oder null zurück. */
function html_to_pdf(string $html): ?string
{
    $chrome = chromium_path();
    if (!$chrome) {
        return null;
    }
    $tmp = sys_get_temp_dir() . '/ps-pdf-' . bin2hex(random_bytes(8));
    @mkdir($tmp, 0700, true);
    file_put_contents($tmp . '/seite.html', $html);
    @set_time_limit(120);
    exec(chromium_cmd($chrome, $tmp, 'file://' . $tmp . '/seite.html'), $out);
    $pdf = is_file($tmp . '/out.pdf') ? (string)file_get_contents($tmp . '/out.pdf') : '';
    exec('rm -rf ' . escapeshellarg($tmp));
    if (strncmp($pdf, '%PDF', 4) !== 0) {
        worker_log('PDF der Bestellübersicht fehlgeschlagen: ' . mb_substr(implode(' ', $out), -300), 'error');
        return null;
    }
    return $pdf;
}

<?php
declare(strict_types=1);
// Bestellübersicht als PDF (für Eltern und als Kopie an das Studio) und allgemeine PDF-Erzeugung mit headless Chromium.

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

/** Bezeichnung einer Bestellposition (Paket- und Produktnamen der Vorlage werden übersetzt). */
function receipt_label(array $i): string
{
    $n = (string)$i['product_name'];
    if (strpos($n, 'Datei-Upgrade zu ') === 0) {
        return t('Datei-Upgrade zu {paket}', ['paket' => t(substr($n, strlen('Datei-Upgrade zu ')))]);
    }
    if ($i['kind'] === 'pkg_photo' && ($p = strpos($n, ': ')) !== false) {
        $n = substr($n, $p + 2);
    }
    return t($n);
}

/** HTML der Bestellübersicht in der aktuellen Sprache. */
function order_receipt_html(array $orderIds): string
{
    $orders = [];
    foreach ($orderIds as $oid) {
        if ($o = row('SELECT o.*, c.first_name, c.last_name, c.code, g.name AS gname, k.name AS kg_name, k.order_deadline, k.card_cfg
            FROM orders o LEFT JOIN children c ON c.id = o.child_id LEFT JOIN groups_ g ON g.id = c.group_id JOIN kindergartens k ON k.id = o.kg_id WHERE o.id = ?', [(int)$oid])) {
            $orders[] = $o;
        }
    }
    if (!$orders) {
        return '';
    }
    $o0 = $orders[0];
    $kg0 = row('SELECT * FROM kindergartens WHERE id = ?', [$o0['kg_id']]);
    $studio = setting('studio_name', 'Fotostudio');
    $contact = array_filter([setting('studio_phone'), setting('studio_email'), setting('studio_web')]);
    $grand = 0;
    $dir = lang_dir();
    ob_start(); ?><!doctype html>
<html lang="<?= h(lang()) ?>" dir="<?= $dir ?>"><head><meta charset="utf-8"><title><?= h(t('Bestellübersicht')) ?></title>
<style>
  @page{size:A4;margin:16mm 16mm 18mm}
  body{font-family:"DejaVu Sans","Liberation Sans",Helvetica,Arial,sans-serif;font-size:10pt;color:#111;margin:0}
  .head{display:flex;justify-content:space-between;gap:10mm;border-bottom:.4mm solid #111;padding-bottom:4mm;margin-bottom:6mm}
  .studio{font-size:15pt;font-weight:700;letter-spacing:.02em}
  .addr{font-size:9pt;color:#333;line-height:1.45;white-space:pre-line}
  .contact{font-size:9pt;color:#333;text-align:end;line-height:1.45}
  h1{font-size:16pt;margin:0 0 1mm} .muted{color:#555} .small{font-size:8.5pt}
  .who{margin:3mm 0 6mm;line-height:1.5}
  h2{font-size:11.5pt;margin:7mm 0 1mm}
  table{width:100%;border-collapse:collapse;margin-top:2mm}
  th,td{text-align:start;padding:1.6mm 2mm;border-bottom:.2mm solid #ccc;vertical-align:top}
  th{font-size:8.5pt;color:#555;font-weight:600;border-bottom:.3mm solid #888}
  td.n,th.n{text-align:end;white-space:nowrap} td.q{width:12mm;white-space:nowrap}
  .sub td{border-bottom:none;padding-top:0;color:#444;font-size:8.5pt}
  tr.sum td{font-weight:700;border-bottom:none}
  .grand{margin-top:6mm;font-size:12.5pt;font-weight:700;text-align:end}
  .foot{margin-top:8mm;font-size:9pt;color:#333;line-height:1.5}
  .ltr{direction:ltr;unicode-bidi:isolate}
</style></head><body>
<div class="head">
  <div><div class="studio"><?= h($studio) ?></div><?php if (setting('studio_address') !== ''): ?><div class="addr"><?= h(setting('studio_address')) ?></div><?php endif; ?></div>
  <div class="contact"><?php foreach ($contact as $cl): ?><div class="ltr"><?= h($cl) ?></div><?php endforeach; ?><?= setting('studio_taxid') !== '' ? '<div class="ltr">' . h(setting('studio_taxid')) . '</div>' : '' ?></div>
</div>
<h1><?= h(t('Bestellübersicht')) ?></h1>
<div class="muted"><?= h(t('Bestellt am {datum}', ['datum' => date('d.m.Y H:i', strtotime($o0['created_at'] . ' UTC'))])) ?></div>
<div class="who"><b><?= h(t('Bestellt von')) ?>:</b> <?= h($o0['parent_name']) ?><?= $o0['email'] ? ' · <span class="ltr">' . h($o0['email']) . '</span>' : '' ?><?= $o0['phone'] ? ' · <span class="ltr">' . h($o0['phone']) . '</span>' : '' ?></div>
<?php foreach ($orders as $o):
    $items = rows('SELECT i.*, p.orig_name, p.group_id AS photo_group FROM order_items i LEFT JOIN photos p ON p.id = i.photo_id WHERE i.order_id = ? ORDER BY i.id', [$o['id']]);
    $pkgPhotos = [];
    $nDig = 0;
    foreach ($items as $i) {
        if ($i['kind'] === 'pkg_photo') {
            $pkgPhotos[(string)($i['photo_orig_name'] ?? $i['orig_name']) . ($i['photo_group'] ? ' (' . t('Gruppenfoto') . ')' : '')][] = $i['qty'] . '× ' . receipt_label($i);
        } elseif ($i['kind'] === 'digital') {
            $nDig++;
        }
    }
    $grand += (int)$o['total_cents'];
    $child = trim($o['first_name'] . ' ' . $o['last_name']) ?: t('Karte') . ' ' . fmt_code((string)$o['code']); ?>
<h2><?= h(t('Bestellung {nr} für {kind}', ['nr' => $o['order_no'], 'kind' => $child])) ?></h2>
<div class="small muted"><?= h($o['kg_name']) ?><?= $o['gname'] ? ' · ' . h($o['gname']) : '' ?></div>
<table>
  <tr><th><?= h(t('Anzahl')) ?></th><th><?= h(t('Artikel')) ?></th><th class="n"><?= h(t('Betrag')) ?></th></tr>
  <?php foreach ($items as $i):
      if (in_array($i['kind'], ['pkg_photo', 'digital'], true)) {
          continue;
      } ?>
  <tr><td class="q"><?= (int)$i['qty'] ?>×</td><td><?= h(receipt_label($i)) ?><?= $i['kind'] === 'addon' && $nDig ? ' (' . h($nDig === 1 ? t('1 Foto') : t('{n} Fotos', ['n' => $nDig])) . ')' : '' ?><?= $i['kind'] === 'extra' && $i['photo_orig_name'] ? ' <span class="muted ltr">(' . h($i['photo_orig_name']) . ')</span>' : '' ?></td><td class="n"><?= money((int)$i['qty'] * (int)$i['unit_cents']) ?></td></tr>
  <?php if ($i['kind'] === 'package' && $pkgPhotos): ?>
  <tr class="sub"><td></td><td colspan="2"><b><?= h(t('Gewählte Fotos')) ?>:</b><br><?php foreach ($pkgPhotos as $fn => $list): ?><span class="ltr"><?= h($fn) ?></span>: <?= h(implode(', ', $list)) ?><br><?php endforeach; ?></td></tr>
  <?php endif; endforeach; ?>
  <tr class="sum"><td></td><td><?= h(t('Summe')) ?></td><td class="n"><?= money((int)$o['total_cents']) ?></td></tr>
</table>
<?php if (trim((string)$o['note']) !== ''): ?><p class="small"><b><?= h(t('Anmerkung')) ?>:</b> <?= h($o['note']) ?></p><?php endif; ?>
<?php endforeach; ?>
<div class="grand"><?= h(t('Gesamt (inkl. MwSt.):')) ?> <?= money($grand) ?></div>
<div class="foot">
  <p><?= h(t(kg_card_cfg($kg0)['pay'] ?: 'Bezahlung bei Abholung')) ?>.
  <?= $kg0['order_deadline'] ? h(t('Bis {datum} kannst du mit derselben Karte nachbestellen.', ['datum' => date_de($kg0['order_deadline'])])) : '' ?></p>
  <p><?= h(t('Bestellte Dateien bekommst du per E-Mail als Download-Link, sobald sie bearbeitet sind.')) ?></p>
  <?php if (setting('contact') !== ''): ?><p class="muted"><?= h(setting('contact')) ?></p><?php endif; ?>
</div>
</body></html>
<?php
    return (string)ob_get_clean();
}

/** Bestellübersicht als PDF in einer bestimmten Sprache (null = aktuelle). */
function order_receipt_pdf(array $orderIds, ?string $lang = null): ?string
{
    $prev = $lang ? lang_set($lang) : null;
    $html = order_receipt_html($orderIds);
    if ($lang) {
        lang_set($prev);
    }
    return $html !== '' ? html_to_pdf($html) : null;
}

function order_receipt_filename(array $orderIds): string
{
    $nr = (string)val('SELECT order_no FROM orders WHERE id = ?', [(int)($orderIds[0] ?? 0)]);
    return 'Bestellung-' . ($nr !== '' ? $nr : 'Uebersicht') . '.pdf';
}

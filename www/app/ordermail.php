<?php
declare(strict_types=1);
// Bestellübersicht: gleiche Darstellung in der Zusammenfassung vor dem Bestellen, auf der Danke-Seite und in der Bestätigungs-Mail.

/** Bezeichnung einer Bestellposition (Paket- und Produktnamen der Vorlage werden übersetzt). */
function item_label(array $i): string
{
    $n = (string)$i['product_name'];
    if (strpos($n, 'Datei-Upgrade zu ') === 0) {
        return t('Datei-Upgrade zu {paket}', ['paket' => t(substr($n, strlen('Datei-Upgrade zu ')))]);
    }
    if (($i['kind'] ?? '') === 'pkg_photo' && ($p = strpos($n, ': ')) !== false) {
        $n = substr($n, $p + 2);
    }
    return t($n);
}

/** SW-Produkt? (fester Stand der Position, sonst das Produkt) */
function item_bw(array $i): int
{
    if (isset($i['preview_bw']) && $i['preview_bw'] !== null) {
        return (int)$i['preview_bw'];
    }
    return !empty($i['product_id']) ? (int)(val('SELECT preview_bw FROM products WHERE id = ?', [(int)$i['product_id']]) ?: 0) : 0;
}

function bw_tag(bool $bw, bool $mail = false): string
{
    if (!$bw) {
        return '';
    }
    return $mail ? ' <span style="display:inline-block;font-size:11px;font-weight:700;padding:1px 6px;border-radius:4px;background:#1f2328;color:#fff">' . h(t('SW')) . '</span>'
        : ' <span class="swtag">' . h(t('SW')) . '</span>';
}

function summary_has_bw(array $s): bool
{
    foreach (array_merge($s['pkg']['rows'] ?? [], $s['items'] ?? []) as $r) {
        if (!empty($r['bw'])) {
            return true;
        }
    }
    return false;
}

/** „Ja: 3 Fotos aus dem Paket als Datei + Gruppenfoto als Datei“ */
function dig_text(array $dig): string
{
    $txt = (int)$dig['n'] === 1 ? t('Ja: 1 Foto aus dem Paket als Datei') : t('Ja: {n} Fotos aus dem Paket als Datei', ['n' => (int)$dig['n']]);
    if (!empty($dig['files'])) { // 2.10: welche Fotos es sind, als Dateinamen in Klammern
        $txt .= ' (' . implode(', ', $dig['files']) . ')';
    }
    return $txt . (!empty($dig['g']) ? ' + ' . t('Gruppenfoto als Datei') : '');
}

function photo_names(array $ids): array
{
    $ids = array_values(array_unique(array_map('intval', $ids)));
    if (!$ids) {
        return [];
    }
    $out = [];
    foreach (rows('SELECT id, orig_name, group_id FROM photos WHERE id IN (' . implode(',', $ids) . ')') as $r) {
        $out[(int)$r['id']] = $r;
    }
    return $out;
}

/** Übersicht aus einer gespeicherten Bestellung. */
function summary_from_order(int $oid): ?array
{
    $o = row('SELECT o.*, c.first_name, c.last_name, c.code, g.name AS gname, k.name AS kg_name FROM orders o LEFT JOIN children c ON c.id = o.child_id
        LEFT JOIN groups_ g ON g.id = c.group_id JOIN kindergartens k ON k.id = o.kg_id WHERE o.id = ?', [$oid]);
    if (!$o) {
        return null;
    }
    $items = rows('SELECT * FROM order_items WHERE order_id = ? ORDER BY id', [$oid]);
    $names = photo_names(array_filter(array_column($items, 'photo_id')));
    $s = ['child' => trim($o['first_name'] . ' ' . $o['last_name']) ?: t('Karte') . ' ' . fmt_code((string)$o['code']),
        'place' => $o['kg_name'] . ($o['gname'] ? ' · ' . $o['gname'] : ''), 'order_no' => $o['order_no'], 'created' => $o['created_at'],
        'pkg' => null, 'dig' => null, 'digOffer' => false, 'items' => [], 'total' => (int)$o['total_cents'], 'note' => (string)$o['note']];
    $pkgRows = [];
    $digPhotos = [];
    foreach ($items as $i) {
        $pid = (int)$i['photo_id'];
        if ($i['kind'] === 'package') {
            $s['pkg'] = ['name' => t($i['product_name']), 'price' => (int)$i['unit_cents'], 'rows' => [], 'package_id' => (int)$i['package_id']];
        } elseif ($i['kind'] === 'pkg_photo') {
            $isGroup = !empty($names[$pid]['group_id']);
            $bw = (bool)item_bw($i);
            $rk = $pid . '|' . ($i['product_id'] ?: item_label($i)); // je Foto und Produkt eine eigene Zeile
            $pkgRows[$rk]['photo'] = $pid;
            $pkgRows[$rk]['bw'] = $bw;
            $pkgRows[$rk]['file'] = $i['photo_orig_name'];
            $pkgRows[$rk]['group'] = $isGroup;
            $pkgRows[$rk]['what'][] = $i['qty'] . '× ' . item_label($i);
        } elseif ($i['kind'] === 'addon') {
            $s['dig'] = ['price' => (int)$i['unit_cents'], 'n' => 0];
        } elseif ($i['kind'] === 'digital') {
            $digPhotos[] = $pid;
        } elseif ($i['kind'] === 'fee') {
            $s['fee'] = (int)$i['unit_cents'] * (int)$i['qty'];
        } elseif ($i['kind'] === 'extra') {
            $s['items'][] = ['photo' => $pid, 'file' => $i['photo_orig_name'], 'label' => item_label($i), 'qty' => (int)$i['qty'], 'unit' => (int)$i['unit_cents'], 'note' => '', 'bw' => (bool)item_bw($i)];
        }
    }
    if ($s['pkg']) {
        uasort($pkgRows, fn($a, $b) => (int)$a['group'] <=> (int)$b['group']);
        $s['pkg']['rows'] = array_values($pkgRows);
        // Paket mit Gruppenfoto, aber beim Bestellen gab es noch keines: „folgt“ anzeigen
        $pk = $s['pkg']['package_id'] ? row('SELECT * FROM packages WHERE id = ?', [$s['pkg']['package_id']]) : null;
        $gp = $pk ? pkg_group_product($pk) : null;
        if ($gp && !array_filter($pkgRows, fn($r) => $r['group'])) {
            $s['pkg']['group_pending'] = max(1, (int)$pk['group_qty']) . '× ' . t($gp['name']);
        }
    }
    if ($s['dig']) {
        $s['dig']['n'] = count(array_filter($digPhotos, fn($p) => empty($names[$p]['group_id'])));
        $s['dig']['g'] = (bool)array_filter($digPhotos, fn($p) => !empty($names[$p]['group_id']));
        $s['dig']['files'] = array_values(array_unique(array_map(fn($p) => pathinfo((string)($names[$p]['orig_name'] ?? ''), PATHINFO_FILENAME),
            array_filter($digPhotos, fn($p) => empty($names[$p]['group_id']) && !empty($names[$p]['orig_name'])))));
    }
    return $s;
}

/**
 * Tabelle der Übersicht. $img: fn(int $photoId): string (Bildquelle), $edit: Links zum Ändern (nur vor dem Bestellen).
 * $mail: schmale Fassung mit drei Spalten (Bild · Text mit Dateiname und Menge · Preis), auch am Handy gut lesbar.
 */
function summary_html(array $s, callable $img, array $edit = [], bool $mail = false): string
{
    if ($mail) {
        return summary_mail_html($s, $img);
    }
    // 2.11: Dateiname klein unter der Zeile statt in einer eigenen Spalte
    $th = fn(?int $pid, string $file, bool $bw = false) => '<td class="sth">' . ($pid ? '<img src="' . h($img($pid, $bw)) . '" alt="" width="56" height="70" style="width:56px;height:70px;object-fit:cover;border-radius:4px;display:block" draggable="false">' : '') . '</td>';
    $sub = fn(string $file) => $file !== '' ? '<span class="sfile-sub" dir="ltr">' . h(pathinfo($file, PATHINFO_FILENAME)) . '</span>' : '';
    $sec = fn(string $title, string $editKey, string $right = '') => '<tr class="ssec"><th colspan="4">' . h($title) . ($editKey !== '' && isset($edit[$editKey]) ? ' <a href="' . h($edit[$editKey]) . '" class="sedit">' . h(t('ändern')) . '</a>' : '') . '</th><th class="sn">' . $right . '</th></tr>';
    $h = '<table class="sumtab" role="table"><tbody>';
    // Paket
    if ($s['pkg']) {
        $h .= $sec(t('Paket') . ': ' . $s['pkg']['name'], 'pkg', money($s['pkg']['price']));
        foreach ($s['pkg']['rows'] as $r) {
            $h .= '<tr>' . $th((int)$r['photo'], (string)$r['file'], !empty($r['bw'])) . '<td colspan="3">' . ($r['group'] ? '<b>' . h(t('Gruppenfoto')) . '</b> · ' : '') . h(implode(', ', $r['what'])) . bw_tag(!empty($r['bw']) && !preg_match('/\bSW\b/u', implode(' ', $r['what']))) . $sub((string)$r['file']) . '</td><td class="sn"></td></tr>';
        }
        if (!empty($s['pkg']['group_pending'])) {
            $h .= '<tr>' . $th(null, '') . '<td colspan="3"><b>' . h(t('Gruppenfoto')) . '</b> · ' . h($s['pkg']['group_pending']) . ' · <span class="smuted">' . h(t('folgt')) . '</span></td><td class="sn"></td></tr>';
        }
    }
    // Datei-Upgrade: nur, wenn gewählt oder (vor dem Bestellen) angeboten
    if ($s['dig'] || !empty($s['digOffer'])) {
        $h .= $sec(t('Datei-Upgrade'), 'dig', $s['dig'] ? money($s['dig']['price']) : '');
        $h .= '<tr><td colspan="5" class="snone">' . h($s['dig'] ? dig_text($s['dig']) : t('nein')) . '</td></tr>';
    }
    // Einzeln
    $h .= $sec(t('Einzeln dazu'), 'items');
    if ($s['items']) {
        foreach ($s['items'] as $i) {
            $h .= '<tr>' . $th((int)$i['photo'], (string)$i['file'], !empty($i['bw'])) . '<td colspan="2">' . h($i['label']) . bw_tag(!empty($i['bw']) && !preg_match('/\bSW\b/u', (string)$i['label'])) . ($i['note'] !== '' ? ' <span class="smuted">(' . h($i['note']) . ')</span>' : '') . $sub((string)$i['file']) . '</td>' .
                '<td class="sq">' . (int)$i['qty'] . '×</td><td class="sn">' . money($i['unit'] * $i['qty']) . '</td></tr>';
        }
    } else {
        $h .= '<tr><td colspan="5" class="snone">' . h(t('keine')) . '</td></tr>';
    }
    if (!empty($s['fee'])) {
        $h .= '<tr><td colspan="4">' . h(t('Nachbestell-Aufschlag')) . '</td><td class="sn">' . money((int)$s['fee']) . '</td></tr>';
    }
    $h .= '<tr class="stotal"><td colspan="4">' . h(t('Gesamt (inkl. MwSt.):')) . '</td><td class="sn">' . money($s['total']) . '</td></tr>';
    return $h . '</tbody></table>' . (summary_has_bw($s) ? '<p class="bwnote">' . h(t('SW-Vorschau – die Schwarz-Weiß-Ausarbeitung erfolgt im Studio.')) . '</p>' : '');
}

/** Übersicht für die Mail: drei Spalten, alles mit festen Stilen im Tag (Mailprogramme ignorieren vieles). */
function summary_mail_html(array $s, callable $img): string
{
    $td = 'padding:8px 6px;border-bottom:1px solid #e5e5ea;vertical-align:middle;';
    $pic = fn(?int $pid, bool $bw = false) => '<td style="' . $td . 'width:52px">' . ($pid ? '<img src="' . h($img($pid, $bw)) . '" alt="" width="48" height="60" style="width:48px;height:60px;object-fit:cover;border-radius:4px;display:block">' : '') . '</td>';
    $small = fn(string $t) => '<div style="font-size:12px;color:#6e6e73;margin-top:2px">' . $t . '</div>';
    $sec = fn(string $title, string $right = '') => '<tr><td colspan="2" style="padding:14px 6px 6px;font-size:12px;font-weight:700;letter-spacing:.05em;text-transform:uppercase;color:#6e6e73;border-bottom:1px solid #e5e5ea">' . h($title) . '</td>' .
        '<td style="padding:14px 6px 6px;text-align:right;font-weight:700;white-space:nowrap;border-bottom:1px solid #e5e5ea">' . $right . '</td></tr>';
    $plain = fn(string $t) => '<tr><td colspan="3" style="' . $td . 'color:#6e6e73">' . h($t) . '</td></tr>';
    $h = '<table class="sumtab" role="presentation" cellpadding="0" cellspacing="0" width="100%" style="width:100%;border-collapse:collapse;font-size:14px;line-height:1.35">';
    if ($s['pkg']) {
        $h .= $sec(t('Paket') . ': ' . $s['pkg']['name'], money($s['pkg']['price']));
        foreach ($s['pkg']['rows'] as $r) {
            $h .= '<tr>' . $pic((int)$r['photo'], !empty($r['bw'])) . '<td colspan="2" style="' . $td . '">' . ($r['group'] ? '<b>' . h(t('Gruppenfoto')) . '</b> · ' : '') . h(implode(', ', $r['what'])) . bw_tag(!empty($r['bw']) && !preg_match('/\bSW\b/u', implode(' ', $r['what'])), true) .
                $small('<span dir="ltr">' . h((string)$r['file']) . '</span>') . '</td></tr>';
        }
        if (!empty($s['pkg']['group_pending'])) {
            $h .= '<tr>' . $pic(null) . '<td colspan="2" style="' . $td . '"><b>' . h(t('Gruppenfoto')) . '</b> · ' . h($s['pkg']['group_pending']) . $small(h(t('folgt'))) . '</td></tr>';
        }
    }
    if ($s['dig']) {
        $h .= $sec(t('Datei-Upgrade'), money($s['dig']['price'])) . $plain(dig_text($s['dig']));
    }
    if ($s['items']) {
        $h .= $sec($s['pkg'] ? t('Einzeln dazu') : t('Einzeln'));
        foreach ($s['items'] as $i) {
            $h .= '<tr>' . $pic((int)$i['photo'], !empty($i['bw'])) . '<td style="' . $td . '">' . h($i['label']) . bw_tag(!empty($i['bw']) && !preg_match('/\bSW\b/u', (string)$i['label']), true) . ($i['note'] !== '' ? ' <span style="font-size:12px;color:#6e6e73">(' . h($i['note']) . ')</span>' : '') .
                $small('<span dir="ltr">' . h((string)$i['file']) . '</span> · ' . (int)$i['qty'] . '×') . '</td>' .
                '<td style="' . $td . 'text-align:right;white-space:nowrap;font-weight:600">' . money($i['unit'] * $i['qty']) . '</td></tr>';
        }
    }
    if (!empty($s['fee'])) {
        $h .= '<tr><td colspan="2" style="' . $td . '">' . h(t('Nachbestell-Aufschlag')) . '</td><td style="' . $td . 'text-align:right;white-space:nowrap;font-weight:600">' . money((int)$s['fee']) . '</td></tr>';
    }
    $h .= '<tr><td colspan="2" style="padding:14px 6px 4px;font-weight:800;font-size:16px">' . h(t('Gesamt (inkl. MwSt.):')) . '</td>' .
        '<td style="padding:14px 6px 4px;font-weight:800;font-size:16px;text-align:right;white-space:nowrap">' . money($s['total']) . '</td></tr>';
    return $h . '</table>' . (summary_has_bw($s) ? '<p style="font-size:12px;color:#6e6e73;margin:6px 6px 0">' . h(t('SW-Vorschau – die Schwarz-Weiß-Ausarbeitung erfolgt im Studio.')) . '</p>' : '');
}

/** CSS für die Übersicht (Seite und Mail, möglichst einfach gehalten). */
function summary_css(): string
{
    return '.sfile-sub{display:block;font-size:12px;color:#6e6e73;font-weight:400;margin-top:2px}.sumtab{width:100%;border-collapse:collapse;font-size:14px}.sumtab td,.sumtab th{padding:6px 8px;border-bottom:1px solid #e4e0d8;text-align:start;vertical-align:middle}' .
        '.sumtab .ssec th{background:#f1efe9;font-weight:700;padding-top:9px;padding-bottom:9px}.sumtab .sn{text-align:end;white-space:nowrap}.sumtab .sq{white-space:nowrap;width:40px}' .
        '.sumtab .sth{width:60px}.sumtab .sfile{width:150px;font-size:12px;color:#555;word-break:break-all}.sumtab .snone{color:#6b6f76}.sumtab .smuted{color:#6b6f76;font-size:12px}' .
        '.sumtab .stotal td{font-weight:800;font-size:16px;border-bottom:0;padding-top:12px}.sumtab .sedit{font-weight:400;font-size:13px;margin-inline-start:8px}' .
        '.swtag{display:inline-block;font-size:11px;font-weight:700;padding:1px 6px;border-radius:4px;background:#1f2328;color:#fff;vertical-align:1px}.bwnote{font-size:12px;color:#6b6f76;margin:6px 0 0}';
}

/** Kopfbereich mit Logo bzw. Studio-Name und Kontaktdaten. */
function studio_contact_lines(): array
{
    return array_values(array_filter([setting('studio_address') !== '' ? preg_replace('/\s*\R\s*/', ', ', trim(setting('studio_address'))) : '', setting('studio_phone'), setting('studio_email'), setting('studio_web'), setting('studio_taxid')]));
}

/** HTML-Mail der Bestellbestätigung. Gibt [Betreff, HTML, Text, Bilder] zurück; Bilder als [cid => [Name, JPEG]]. */
function order_mail_parts(array $orderIds, bool $forAdmin = false): array
{
    $studio = setting('studio_name', 'Fotostudio');
    $sums = array_values(array_filter(array_map('summary_from_order', $orderIds)));
    $o0 = row('SELECT o.*, c.code, k.order_deadline, k.id AS kgid FROM orders o LEFT JOIN children c ON c.id = o.child_id JOIN kindergartens k ON k.id = o.kg_id WHERE o.id = ?', [(int)$orderIds[0]]);
    $kg = row('SELECT * FROM kindergartens WHERE id = ?', [$o0['kgid']]);
    $images = [];
    $img = function (int $pid, bool $bw = false) use (&$images): string {
        $cid = ($bw ? 'phb' : 'ph') . $pid; // SW-Produkte: echte Graustufen-Vorschau (CSS-Filter kennen viele Mailprogramme nicht)
        if (!isset($images[$cid])) {
            $p = row('SELECT * FROM photos WHERE id = ?', [$pid]);
            $f = $p ? ($bw ? photo_variant_bw($p, 't') : photo_variant($p, 't')) : null;
            $images[$cid] = $f ? ['foto-' . $pid . ($bw ? '-sw' : '') . '.jpg', thumb_small($f)] : null;
        }
        return $images[$cid] ? 'cid:' . $cid : '';
    };
    $logo = '';
    if (is_file(DATA_DIR . '/logo.png')) {
        $images['logo'] = ['logo.png', (string)file_get_contents(DATA_DIR . '/logo.png'), 'image/png'];
        $logo = '<img src="cid:logo" alt="' . h($studio) . '" style="max-height:56px;max-width:220px;display:block">';
    }
    $grand = array_sum(array_column($sums, 'total'));
    $nos = implode(', ', array_column($sums, 'order_no'));
    $hasFiles = (bool)val("SELECT 1 FROM order_items WHERE order_id IN (" . implode(',', array_map('intval', $orderIds)) . ") AND lab_code LIKE '%digital%' LIMIT 1");
    $pay = t(kg_card_cfg($kg)['pay'] ?: 'Bezahlung bei Abholung');
    $auto = !empty($o0['auto_group']);
    $subject = $forAdmin ? 'Neue Bestellung ' . $nos . ' (' . $o0['parent_name'] . ')' : ($auto ? t('Das Gruppenfoto ist bestellt') . ' – ' . $studio : t('Deine Fotobestellung bei {studio}', ['studio' => $studio]) . ' – ' . $nos);
    $dir = lang_dir();
    $h = '<!doctype html><html lang="' . h(lang()) . '" dir="' . $dir . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><style>' . summary_css() . '</style></head>' .
        '<body style="margin:0;background:#f5f5f7;font-family:-apple-system,BlinkMacSystemFont,Segoe UI,Roboto,Helvetica,Arial,sans-serif;color:#1f2328">' .
        '<div style="max-width:640px;margin:0 auto;padding:20px 12px"><div style="background:#fff;border:1px solid #e5e5ea;border-radius:4px;padding:22px">' .
        '<div style="border-bottom:2px solid #2f6f5e;padding-bottom:12px;margin-bottom:16px">' . ($logo ?: '<div style="font-size:20px;font-weight:700">' . h($studio) . '</div>') . '</div>';
    if ($forAdmin) {
        $h .= '<p style="margin-top:0"><b>' . h($o0['parent_name']) . '</b>' . ($o0['email'] ? ' · ' . h($o0['email']) : '') . ($o0['phone'] ? ' · ' . h($o0['phone']) : '') .
            ($o0['lang'] && $o0['lang'] !== 'de' && isset(LANGS[$o0['lang']]) ? '<br>Sprache der Eltern: ' . h(LANGS[$o0['lang']][1]) : '') . '</p>';
    } elseif ($auto) {
        $h .= '<h1 style="font-size:22px;margin:0 0 6px">' . h(t('Das Gruppenfoto ist bestellt')) . '</h1><p style="margin:0 0 14px">' . h(t('Hallo {eltern},', ['eltern' => $o0['parent_name']])) . ' ' .
            h(t('bei der Anmeldung hast du das Gruppenfoto gewählt. Damit ist es verbindlich bestellt:')) . '</p>';
    } else {
        $h .= '<h1 style="font-size:22px;margin:0 0 6px">' . h(t('Danke für deine Bestellung!')) . '</h1><p style="margin:0 0 14px">' . h(t('Hallo {eltern},', ['eltern' => $o0['parent_name']])) . ' ' .
            h(t('wir haben deine Bestellung erhalten.')) . '</p>';
    }
    foreach ($sums as $s) {
        $h .= '<h2 style="font-size:16px;margin:18px 0 4px">' . h(t('Bestellung {nr} für {kind}', ['nr' => $s['order_no'], 'kind' => $s['child']])) . '</h2>' .
            '<div style="font-size:13px;color:#6b6f76;margin-bottom:6px">' . h($s['place']) . '</div>' . summary_html($s, $img, [], true);
        if ($s['note'] !== '') {
            $h .= '<p style="font-size:13px"><b>' . h(t('Anmerkung')) . ':</b> ' . h($s['note']) . '</p>';
        }
    }
    if (count($sums) > 1) {
        $h .= '<p style="font-size:17px;font-weight:800;text-align:end;margin:14px 0 0">' . h(t('Gesamt (inkl. MwSt.):')) . ' ' . money($grand) . '</p>';
    }
    $h .= '<p style="margin-top:18px">' . h($pay) . '.' . ($kg['order_deadline'] && !$auto ? ' ' . h(t('Bis {datum} kannst du mit derselben Karte nachbestellen.', ['datum' => date_de($kg['order_deadline'])])) : '') . '</p>';
    if ($hasFiles) {
        $h .= '<p>' . h(t('Deine Dateien bekommst du per E-Mail an {adresse}, sobald sie bearbeitet und bezahlt sind.', ['adresse' => $o0['email']])) . ' ' .
            h(t('Alternativ findest du sie später über den QR-Code deiner Karte.')) . '</p>';
    }
    if ($forAdmin) {
        $h .= '<p><a href="' . h(base_url() . '/admin.php?a=order&id=' . (int)$orderIds[0]) . '">Bestellung im Admin öffnen</a></p>';
    } elseif ($auto) {
        $h .= '<p style="font-size:13px;color:#6b6f76">' . h(t('Fragen oder doch etwas anderes gewünscht? Melde dich einfach bei uns.')) . '</p>';
    } else {
        $h .= '<p><a href="' . h(base_url() . '/?c=' . $o0['code'] . '&lang=' . lang()) . '" style="display:inline-block;background:#2f6f5e;color:#fff;text-decoration:none;padding:12px 20px;border-radius:4px;font-weight:700;line-height:20px">' . h(t('Zur Galerie')) . '</a></p>';
    }
    $h .= '</div>' . mail_footer_html() . '</div></body></html>';
    // Textfassung für Mail-Programme ohne HTML
    $txt = ($forAdmin ? '' : ($auto ? t('Das Gruppenfoto ist bestellt') : t('Danke für deine Bestellung!')) . "\n\n");
    foreach ($sums as $s) {
        $txt .= t('Bestellung {nr} für {kind}', ['nr' => $s['order_no'], 'kind' => $s['child']]) . "\n";
        if ($s['pkg']) {
            $txt .= '  ' . $s['pkg']['name'] . '  ' . money($s['pkg']['price']) . "\n";
            foreach ($s['pkg']['rows'] as $r) {
                $txt .= '    ' . $r['file'] . ': ' . ($r['group'] ? t('Gruppenfoto') . ', ' : '') . implode(', ', $r['what']) . "\n";
            }
            if (!empty($s['pkg']['group_pending'])) {
                $txt .= '    ' . t('Gruppenfoto') . ': ' . $s['pkg']['group_pending'] . ' (' . t('folgt') . ")\n";
            }
        }
        if ($s['dig']) {
            $txt .= '  ' . t('Datei-Upgrade') . ' – ' . dig_text($s['dig']) . '  ' . money($s['dig']['price']) . "\n";
        }
        foreach ($s['items'] as $i) {
            $txt .= '  ' . $i['qty'] . '× ' . $i['label'] . ' (' . $i['file'] . ')  ' . money($i['unit'] * $i['qty']) . "\n";
        }
        $txt .= '  ' . t('Gesamt (inkl. MwSt.):') . ' ' . money($s['total']) . "\n\n";
    }
    $txt .= $pay . ".\n\n" . $studio . "\n" . implode("\n", studio_contact_lines()) . "\n";
    $imgs = [];
    foreach ($images as $cid => $v) {
        if ($v) {
            $imgs[$cid] = $v;
        }
    }
    return [$subject, $h, $txt, $imgs];
}

/** Kleines Vorschaubild für die Mail (160 px, mit Wasserzeichen aus der Vorschau). */
function thumb_small(string $file): string
{
    $im = @imagecreatefromjpeg($file);
    if (!$im) {
        return (string)file_get_contents($file);
    }
    $w = imagesx($im);
    $hh = imagesy($im);
    if ($w > $hh * 1.05) { // 2.12.2: Querformat ganz zeigen – in eine 4:5-Fläche setzen, damit die Mail nichts beschneidet oder verzerrt
        $d = imagecreatetruecolor(128, 160);
        imagefill($d, 0, 0, imagecolorallocate($d, 236, 236, 238));
        $nh = (int)round($hh * 128 / $w);
        imagecopyresampled($d, $im, 0, (int)((160 - $nh) / 2), 0, 0, 128, $nh, $w, $hh);
    } else {
        $s = min(1, 160 / max($w, $hh));
        $d = imagecreatetruecolor(max(1, (int)round($w * $s)), max(1, (int)round($hh * $s)));
        imagecopyresampled($d, $im, 0, 0, 0, 0, imagesx($d), imagesy($d), $w, $hh);
    }
    ob_start();
    imagejpeg($d, null, 78);
    return (string)ob_get_clean();
}

/** Bestätigung an die Eltern (in ihrer Sprache) und Kopie an das Studio (deutsch). */
function order_mails(array $orderIds, bool $adminCopy = true): void
{
    if (!$orderIds) {
        return;
    }
    $o0 = row('SELECT * FROM orders WHERE id = ?', [(int)$orderIds[0]]);
    if ($o0 && $o0['email'] !== '' && filter_var($o0['email'], FILTER_VALIDATE_EMAIL)) {
        [$subj, $html, $txt, $imgs] = order_mail_parts($orderIds);
        send_mail_html($o0['email'], $subj, $txt, $html, $imgs, 'order', 'order:' . $orderIds[0]);
    }
    if ($adminCopy && setting('admin_email') !== '' && setting('admin_mail_order', '1') === '1') {
        $prev = lang_set('de');
        [$subj, $html, $txt, $imgs] = order_mail_parts($orderIds, true);
        lang_set($prev);
        send_mail_html(setting('admin_email'), $subj, $txt, $html, $imgs, 'admin', 'order:' . $orderIds[0]);
    }
}

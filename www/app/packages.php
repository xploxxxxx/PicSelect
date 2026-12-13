<?php
declare(strict_types=1);
// Pakete aus einzelnen Produkten
//
// Ein Paket besteht aus Produkten mit Stückzahl (z. B. 4× Foto 13×18 + 1× Fotosticker). Jedes Stück ist ein „Platz“,
// den die Eltern mit einem ihrer Lieblingsfotos füllen; dasselbe Foto darf mehrfach vorkommen. „Wunschfotos“ ist die
// Höchstzahl verschiedener Fotos. Dazu kommt optional das Gruppenfoto als eigenes Produkt.
// Datei-Upgrade: Preis für die Paketfotos als Datei; für jedes weitere bestellte Foto (Überhang) kommt ein Aufpreis dazu.
// Dateien werden nie doppelt verrechnet: was ein Kind schon als Datei hat, zählt nicht mehr.

// ---- Vorlagen-Sets: eigene Paket-Vorlagen und eigene Produktpreise (z. B. Kindergarten, Schule) ----

function template_sets(): array
{
    return rows('SELECT * FROM template_sets ORDER BY sort, id');
}

function default_set_id(): int
{
    static $d = null;
    return $d ??= (int)(val('SELECT id FROM template_sets ORDER BY sort, id LIMIT 1') ?: 1);
}

/** Set für eine Art von Kunden (Kindergarten, Schule …): das erste Set, das diese Art als Standard hat. */
function set_for_kind(string $kind): int
{
    foreach (template_sets() as $s) {
        if (in_array($kind, array_map('trim', explode(',', (string)$s['kinds'])), true)) {
            return (int)$s['id'];
        }
    }
    return default_set_id();
}

/** Set eines Kunden (Kindergarten-Zeile oder ID). */
function kg_set_id($kg): int
{
    if (!is_array($kg)) {
        $kg = row('SELECT set_id FROM kindergartens WHERE id = ?', [(int)$kg]) ?? [];
    }
    $s = (int)($kg['set_id'] ?? 0);
    return $s ?: default_set_id();
}

/** Welche Preisliste gerade gilt (für Galerie und Warenkorb: die des Kunden). Mit Wert: umstellen. */
function price_set(?int $set = null): int
{
    static $cur = null;
    if ($set !== null) {
        $cur = $set;
    }
    return $cur ?? default_set_id();
}

/** Preise eines Sets: Produkt-ID => Cent (fehlt ein Eintrag, gilt der Grundpreis des Produkts). */
function set_prices(int $set): array
{
    static $c = [];
    if (!isset($c[$set])) {
        $c[$set] = [];
        foreach (rows('SELECT product_id, price_cents FROM product_prices WHERE set_id = ?', [$set]) as $r) {
            $c[$set][(int)$r['product_id']] = (int)$r['price_cents'];
        }
    }
    return $c[$set];
}

/** Produktzeilen mit dem Preis des Sets; der Grundpreis bleibt als base_price_cents erhalten. */
function with_set_prices(array $products, ?int $set = null): array
{
    $pr = set_prices($set ?? price_set());
    foreach ($products as $k => $p) {
        $products[$k]['base_price_cents'] = $p['price_cents'];
        if (isset($pr[(int)$p['id']])) {
            $products[$k]['price_cents'] = $pr[(int)$p['id']];
        }
    }
    return $products;
}

/** Alle Produkte nach ID (auch inaktive – ein Paket darf ein Produkt enthalten, das es einzeln nicht gibt), mit den Preisen des aktuellen Sets. */
function products_all(): array
{
    static $all = [];
    $s = price_set();
    if (!isset($all[$s])) {
        $all[$s] = [];
        foreach (with_set_prices(rows('SELECT * FROM products ORDER BY sort, id'), $s) as $pr) {
            $all[$s][(int)$pr['id']] = $pr;
        }
    }
    return $all[$s];
}

/** Laborcodes eines Produkts, z. B. "13x18, digital" → ['13x18', 'digital']. Mengen im Code werden nicht ausgewertet. */
function product_codes(array $pr): array
{
    return array_values(array_filter(array_map(fn($c) => mb_strtolower(preg_replace('/\s+/', ' ', trim($c))), explode(',', (string)$pr['lab_code']))));
}

function product_has_file(array $pr): bool
{
    return in_array('digital', product_codes($pr), true);
}

function product_has_print(array $pr): bool
{
    return (bool)array_filter(product_codes($pr), fn($c) => $c !== 'digital');
}

/** Produkte im Paket: [['product' => Zeile, 'qty' => n], …] */
function pkg_items(array $pkg): array
{
    $all = products_all();
    $out = [];
    foreach ((array)json_decode((string)($pkg['items'] ?? ''), true) as $it) {
        $p = $all[(int)($it['p'] ?? 0)] ?? null;
        $q = max(0, (int)($it['q'] ?? 0));
        if ($p && $q) {
            $out[] = ['product' => $p, 'qty' => $q];
        }
    }
    return $out;
}

/** Plätze für Wunschfotos, das teuerste Produkt zuerst: Liste von Produktzeilen. */
function pkg_slots(array $pkg): array
{
    $slots = [];
    $items = pkg_items($pkg);
    usort($items, fn($a, $b) => (int)$b['product']['price_cents'] <=> (int)$a['product']['price_cents']);
    foreach ($items as $it) {
        for ($i = 0; $i < $it['qty']; $i++) {
            $slots[] = $it['product'];
        }
    }
    return (int)$pkg['n_photos'] > 0 ? $slots : [];
}

function pkg_group_product(array $pkg): ?array
{
    if (!(int)$pkg['with_group']) {
        return null;
    }
    return products_all()[(int)($pkg['group_product_id'] ?? 0)] ?? null;
}

/** „2× Foto 13×18, 1× 16x Fotosticker“ */
function items_text(array $items): string
{
    return implode(', ', array_map(fn($it) => $it['qty'] . '× ' . t($it['product']['name']), $items));
}

/** Was im Paket steckt, als Satz für Eltern. */
function package_contents(array $pkg): string
{
    $parts = [];
    $n = (int)$pkg['n_photos'];
    if ($n > 0) {
        $items = items_text(pkg_items($pkg));
        $parts[] = ($n === 1 ? t('1 Wunschfoto') : t('bis zu {n} Wunschfotos', ['n' => $n])) . ($items !== '' ? ': ' . bidi_formats($items) : '');
    }
    if ($gp = pkg_group_product($pkg)) {
        $parts[] = t('Gruppenfoto') . ' (' . bidi_formats(max(1, (int)$pkg['group_qty']) . '× ' . t($gp['name'])) . ')';
    } elseif ((int)$pkg['with_group']) {
        $parts[] = t('Gruppenfoto');
    }
    return implode(' + ', $parts);
}

/** Preis einer einzelnen Datei (Produkt mit Laborcode „digital“) in Cent, oder null. */
function single_file_cents(): ?int
{
    foreach (products_all() as $p) {
        if ((int)$p['active'] && product_codes($p) === ['digital']) {
            return (int)$p['price_cents'];
        }
    }
    return null;
}

/** Überhang-Preis je weiterer Datei mit Datei-Upgrade (je Paket), oder null: dann kostet jede weitere Datei den normalen Preis. */
function digital_extra_cents(array $pkg): ?int
{
    $v = $pkg['digital_extra_cents'] ?? null;
    return $v === null || $v === '' || (int)$v <= 0 ? null : (int)$v; // 2.10: 0 = nicht eingetragen (normaler Dateipreis)
}

/** Hat das Paket überhaupt ein Datei-Upgrade? (kein Preis = keines) */
function digital_offer(array $pkg): ?int
{
    return (int)($pkg['digital_price_cents'] ?? 0) > 0 ? (int)$pkg['digital_price_cents'] : null;
}

/** Fotos, die ein Kind schon als Datei hat (aus früheren, nicht stornierten Bestellungen). */
function owned_files(int $childId, ?int $exceptOrder = null): array
{
    $ids = [];
    foreach (rows("SELECT DISTINCT i.photo_id, i.lab_code FROM order_items i JOIN orders o ON o.id = i.order_id
        WHERE o.child_id = ? AND o.status <> 'storniert' AND i.photo_id IS NOT NULL" . ($exceptOrder ? ' AND o.id <> ' . (int)$exceptOrder : ''), [$childId]) as $r) {
        if (in_array('digital', array_map(fn($c) => mb_strtolower(trim($c)), explode(',', (string)$r['lab_code'])), true)) {
            $ids[(int)$r['photo_id']] = true;
        }
    }
    return array_keys($ids);
}

/**
 * Preis des Datei-Upgrades.
 * $pkgPhotos: verschiedene Fotos im Paket, $extraPhotos: weitere bestellte Fotos (Überhang), $owned: schon gekaufte Dateien.
 * Regeln (für alle Pakete gleich): volles Paket = Upgrade-Preis; weniger Fotos = je Foto der Überhang-Preis, höchstens der
 * Upgrade-Preis; jedes weitere Foto den Überhang-Preis. Überhang leer oder 0 = normaler Preis der Datei (gibt es keine
 * Datei als Produkt: anteilig). $owned enthält auch Fotos, die schon im Paket eine Datei haben („Abzug + Datei“). Schon gekaufte Dateien zählen nicht. Nie mehr als alle Dateien einzeln gekauft.
 * Gibt ['cents' => …, 'photos' => [IDs], 'pkg' => Anzahl, 'extra' => Anzahl] zurück.
 */
function digital_quote(array $pkg, array $pkgPhotos, array $extraPhotos, array $owned, array $groupPhotos = []): array
{
    $offer = digital_offer($pkg);
    $res = ['cents' => 0, 'photos' => [], 'pkg' => 0, 'extra' => 0, 'grp' => 0];
    if ($offer === null) {
        return $res;
    }
    $owned = array_map('intval', $owned);
    $pk = array_values(array_diff(array_unique(array_map('intval', $pkgPhotos)), $owned));
    $ex = array_values(array_diff(array_unique(array_map('intval', $extraPhotos)), $owned, $pk));
    $n = max(1, (int)$pkg['n_photos']);
    // weniger Fotos als im Paket → je Foto der Überhang-Preis (leer/0 = normaler Dateipreis), aber nie mehr als das ganze Upgrade
    $over = digital_extra_cents($pkg) ?? single_file_cents();
    $cents = count($pk) >= $n ? $offer : ($over !== null ? min($offer, count($pk) * $over) : (int)round($offer * count($pk) / $n));
    $cents += count($ex) * (digital_extra_cents($pkg) ?? (single_file_cents() ?? 0));
    $gr = (int)$pkg['digital_group'] ? array_values(array_diff(array_map('intval', $groupPhotos), $owned)) : [];
    $single = single_file_cents();
    if ($single !== null) {
        $cents = min($cents, (count($pk) + count($ex)) * $single);
    }
    $res['photos'] = array_merge($pk, $ex, $gr);
    $res['cents'] = $res['photos'] ? $cents : 0;
    $res['pkg'] = count($pk);
    $res['extra'] = count($ex);
    $res['grp'] = count($gr);
    return $res;
}

/** Normierter Code zum Vergleichen alter Paket-Inhalte mit Produkten („2x 13x18“, „16 Fotosticker“ …). */
function code_key(string $code): string
{
    return preg_replace('/[\s×x*]/u', '', mb_strtolower($code));
}

/** Produkt zu einem alten Inhalts-Code finden oder (inaktiv, Preis 0) anlegen. */
function product_for_code(string $code): int
{
    foreach (rows('SELECT id, lab_code, name FROM products') as $p) {
        if (code_key((string)$p['lab_code']) === code_key($code) || code_key((string)$p['name']) === code_key($code)) {
            return (int)$p['id'];
        }
    }
    q('INSERT INTO products (name, description, lab_code, price_cents, sort, active) VALUES (?, ?, ?, 0, 50, 0)', ['Abzug ' . str_replace('x', '×', $code), '', $code]);
    return (int)db()->lastInsertId();
}

/** Formularfelder für ein Paket (Vorlage oder Paket einer Gruppe). */
function package_form_fields(?array $pk, bool $locked = false): string
{
    // Preise im Auswahlfeld: aus dem Set des Pakets (Vorlage) bzw. des Kunden (Paket einer Gruppe)
    $set = $pk && !empty($pk['group_id']) ? kg_set_id((int)val('SELECT kg_id FROM groups_ WHERE id = ?', [$pk['group_id']])) : ((int)($pk['set_id'] ?? 0) ?: price_set());
    $products = with_set_prices(rows('SELECT * FROM products ORDER BY active DESC, sort, id'), $set);
    $items = $pk ? pkg_items($pk) : [];
    while (count($items) < 4) {
        $items[] = ['product' => null, 'qty' => 0];
    }
    $opt = function (?int $sel, bool $forGroup = false) use ($products): string {
        $o = '<option value="">—</option>';
        foreach ($products as $p) {
            if ($forGroup && !(int)($p['group_ok'] ?? 1) && $sel !== (int)$p['id']) {
                continue; // z. B. Sticker gibt es nicht als Gruppenfoto
            }
            $o .= '<option value="' . $p['id'] . '"' . ($sel === (int)$p['id'] ? ' selected' : '') . '>' . h($p['name']) . ' · ' . money((int)$p['price_cents']) . ((int)$p['active'] ? '' : ' (nur im Paket)') . '</option>';
        }
        return $o;
    };
    $m = fn($c) => $c === null || $c === '' ? '' : number_format((int)$c / 100, 2, ',', '');
    ob_start(); ?>
        <div class="row">
          <div style="flex:2"><label>Name</label><input type="text" name="name" value="<?= h($pk['name'] ?? '') ?>" placeholder="z. B. Premium-Paket"></div>
          <div style="flex:3"><label>Beschreibung für Eltern</label><input type="text" name="description" value="<?= h($pk['description'] ?? '') ?>"></div>
          <div class="shrink" style="width:110px"><label>Preis €</label><input type="text" name="price" value="<?= $pk ? $m($pk['price_cents']) : '' ?>"></div>
        </div>
        <div class="row">
          <div class="shrink" style="width:150px"><label>Wunschfotos (höchstens verschiedene)</label><input type="number" name="n_photos" min="0" max="20" value="<?= (int)($pk['n_photos'] ?? 1) ?>" <?= $locked ? 'readonly title="Es gibt schon Karten bzw. Kinder mit diesem Paket"' : '' ?>></div>
          <div style="flex:4">
            <label>Produkte für die Wunschfotos (Stück)</label>
            <div class="pkgitems">
              <?php foreach ($items as $it): ?>
              <div class="row" style="gap:6px;margin:0 0 4px"><div class="shrink" style="width:70px"><input type="number" name="items_q[]" min="0" max="50" value="<?= (int)$it['qty'] ?: '' ?>" placeholder="Stk."></div>
                <div><select name="items_p[]"><?= $opt($it['product'] ? (int)$it['product']['id'] : null) ?></select></div></div>
              <?php endforeach; ?>
            </div>
          </div>
        </div>
        <div class="row">
          <div class="shrink"><label style="font-weight:400"><input type="checkbox" name="with_group" <?= !$pk || $pk['with_group'] ? 'checked' : '' ?>> mit Gruppenfoto</label></div>
          <div class="shrink" style="width:70px"><label>Stk.</label><input type="number" name="group_qty" min="1" max="20" value="<?= max(1, (int)($pk['group_qty'] ?? 1)) ?>"></div>
          <div style="flex:3"><label>Gruppenfoto als</label><select name="group_product"><?= $opt(isset($pk['group_product_id']) ? (int)$pk['group_product_id'] : null, true) ?></select></div>
        </div>
        <div class="row">
          <div class="shrink" style="width:170px"><label>Datei-Upgrade Paketfotos €</label><input type="text" name="digital_price" value="<?= $pk && (int)$pk['digital_price_cents'] ? $m($pk['digital_price_cents']) : '' ?>" placeholder="leer = keines"></div>
          <div class="shrink" style="width:190px"><label>je weiteres Foto (Überhang) €</label><input type="text" name="digital_extra" value="<?= $pk ? h($m($pk['digital_extra_cents'] ?? null)) : '' ?>" placeholder="leer = <?= single_file_cents() !== null ? h($m(single_file_cents())) . ' (Datei)' : 'Einzelpreis' ?>"></div>
          <div class="shrink"><label style="font-weight:400"><input type="checkbox" name="digital_group" <?= $pk && $pk['digital_group'] ? 'checked' : '' ?>> auch Gruppenfoto als Datei</label></div>
          <div class="shrink" style="width:150px"><label>Erst ab … Lieblingsfotos</label><input type="number" name="min_favs" min="0" max="99" value="<?= (int)($pk['min_favs'] ?? 0) ?: '' ?>" placeholder="immer zeigen"></div>
          <input type="hidden" name="sort" value="<?= (int)($pk['sort'] ?? 999) ?>">
          <div class="shrink"><label style="font-weight:400"><input type="checkbox" name="active" <?= !$pk || $pk['active'] ? 'checked' : '' ?>> aktiv</label></div>
          <div class="shrink"><label style="font-weight:400"><input type="checkbox" name="featured" <?= !empty($pk['featured']) ? 'checked' : '' ?>> Abzeichen „Beliebteste Wahl“</label></div>
        </div>
        <p class="small muted" style="margin:4px 0 0">Jedes Stück ist ein Platz, den die Eltern mit einem Lieblingsfoto füllen – das teuerste Produkt zuerst, dasselbe Foto darf mehrfach vorkommen.
          „Erst ab … Lieblingsfotos“: Eltern sehen das Paket erst, wenn sie so viele Lieblingsfotos markiert haben; in der Anmeldung kommt es nicht vor.
          Datei-Upgrade: alle Paketfotos zum Upgrade-Preis; bei weniger verschiedenen Fotos kostet jedes Foto den Überhang-Preis, zusammen aber nie mehr als das ganze Upgrade. Jedes weitere bestellte Foto kostet den Überhang-Preis (leer = normaler Preis der Datei). Schon gekaufte Dateien werden nicht noch einmal verrechnet, und das Upgrade kostet nie mehr als alle Dateien einzeln.<?= $pk ? '<br><b>Eltern sehen:</b> ' . h(package_contents($pk)) : '' ?></p>
    <?php
    return (string)ob_get_clean();
}

/** Formular eines Pakets auswerten. Gibt [Felder, Fehler] zurück. */
function package_form_read(): array
{
    $items = [];
    foreach ((array)($_POST['items_p'] ?? []) as $i => $pid) {
        $q = max(0, min(50, (int)($_POST['items_q'][$i] ?? 0)));
        if ((int)$pid && $q && isset(products_all()[(int)$pid])) {
            $items[] = ['p' => (int)$pid, 'q' => $q];
        }
    }
    $extra = trim((string)($_POST['digital_extra'] ?? ''));
    $f = [
        'name' => trim((string)($_POST['name'] ?? '')),
        'description' => trim((string)($_POST['description'] ?? '')),
        'price_cents' => parse_money((string)($_POST['price'] ?? '0')),
        'n_photos' => max(0, min(20, (int)($_POST['n_photos'] ?? 0))),
        'items' => json_encode($items),
        'with_group' => isset($_POST['with_group']) ? 1 : 0,
        'group_product_id' => (int)($_POST['group_product'] ?? 0) ?: null,
        'group_qty' => max(1, min(20, (int)($_POST['group_qty'] ?? 1))),
        'digital_price_cents' => max(0, parse_money((string)($_POST['digital_price'] ?? '0'))),
        'digital_extra_cents' => $extra === '' || parse_money($extra) <= 0 ? null : parse_money($extra),
        'digital_group' => isset($_POST['digital_group']) ? 1 : 0,
        'min_favs' => max(0, min(99, (int)($_POST['min_favs'] ?? 0))),
        'sort' => (int)($_POST['sort'] ?? 0),
        'active' => isset($_POST['active']) ? 1 : 0,
        'featured' => isset($_POST['featured']) ? 1 : 0,
    ];
    $err = '';
    if ($f['name'] === '') {
        $err = 'Name fehlt.';
    } elseif ($f['n_photos'] > 0 && !$items) {
        $err = 'Ein Paket mit Wunschfotos braucht mindestens ein Produkt.';
    } elseif ($f['n_photos'] === 0 && !$f['with_group']) {
        $err = 'Ein Paket braucht Wunschfotos oder das Gruppenfoto.';
    } elseif ($f['with_group'] && !$f['group_product_id']) {
        $err = 'Bitte wählen, als welches Produkt das Gruppenfoto ins Paket kommt.';
    } elseif ($f['with_group'] && !(int)(products_all()[$f['group_product_id']]['group_ok'] ?? 1)) {
        $err = 'Dieses Produkt gibt es nicht fürs Gruppenfoto (Häkchen „auch fürs Gruppenfoto“ beim Produkt).';
    }
    $slots = array_sum(array_column($items, 'q'));
    if (!$err && $f['n_photos'] > $slots && $slots > 0) {
        $f['n_photos'] = $slots; // mehr verschiedene Fotos als Plätze geht nicht
    }
    return [$f, $err];
}

const PKG_COLUMNS = ['name', 'description', 'price_cents', 'n_photos', 'items', 'with_group', 'group_product_id', 'group_qty',
    'digital_price_cents', 'digital_extra_cents', 'digital_group', 'min_favs', 'sort', 'active', 'featured'];

/** Pakete einer Gruppe aus einer Vorlage (null = Paket-Vorlagen) oder einer anderen Gruppe kopieren. */
function copy_packages(int $toGroup, ?int $fromGroup = null): int
{
    // ohne Quell-Gruppe: die Vorlagen aus dem Set des Kunden
    $set = kg_set_id((int)val('SELECT kg_id FROM groups_ WHERE id = ?', [$toGroup]));
    $src = $fromGroup
        ? rows('SELECT * FROM packages WHERE group_id = ? ORDER BY sort, id', [$fromGroup])
        : rows('SELECT * FROM packages WHERE group_id IS NULL AND IFNULL(set_id, CAST(? AS INTEGER)) = CAST(? AS INTEGER) ORDER BY sort, id', [default_set_id(), $set]);
    $cols = array_merge(PKG_COLUMNS, ['portrait_items', 'group_items']);
    foreach ($src as $t) {
        q('INSERT INTO packages (' . implode(',', $cols) . ', group_id) VALUES (' . implode(',', array_fill(0, count($cols) + 1, '?')) . ')',
            array_merge(array_map(fn($c) => $t[$c] ?? null, $cols), [$toGroup]));
    }
    return count($src);
}

<?php
declare(strict_types=1);
// PicSelect 2.13 – Preiskalkulation: Prognose je Paket, Erfahrungswerte (lernt aus abgeschlossenen Kunden) und „Preise durchspielen“.
// Datenschutz: Aus den Bestellungen werden nur Anzahlen gezählt. Gespeichert werden als Erfahrung nur Quoten (in %), Stückzahlen je Besteller
// und die damals gültigen Preise – keine Umsätze, keine Namen, kein Kundenname.

/** Pakete eines Vorlagen-Sets (aktive Vorlagen, in der Reihenfolge der Vorlage). */
function calc_set_packages(int $setId): array
{
    $out = [];
    foreach (rows('SELECT * FROM packages WHERE group_id IS NULL AND active = 1 AND set_id = ? ORDER BY sort, price_cents, id', [$setId]) as $pk) {
        $out[] = ['key' => calc_key($pk['name']), 'name' => $pk['name'], 'n' => (int)$pk['n_photos'], 'price' => (int)$pk['price_cents'] / 100,
            'dig' => (int)($pk['digital_price_cents'] ?? 0) / 100];
    }
    return $out;
}

function calc_key(string $name): string
{
    return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $name)));
}

/**
 * Zahlen eines Kunden (nur gezählt, nichts gespeichert): Kinder, bestellfähige Kinder, Besteller, je Paket Anzahl und Preis,
 * Datei-Upgrades je Paket, Einzelkäufe (Stück) je Besteller, „Keine Bestellung“, Bestellverlauf (Tag, Paket ja/nein).
 */
function calc_kg_stats(array $kg): array
{
    $id = (int)$kg['id'];
    $registered = (int)val('SELECT COUNT(*) FROM children c WHERE c.kg_id = ? AND ' . SQL_REGISTERED, [$id]);
    $expected = (int)($kg['expected'] ?? 0) ?: (int)val('SELECT IFNULL(SUM(expected), 0) FROM groups_ WHERE kg_id = ?', [$id]);
    $kids = max($expected, $registered);
    $noOrder = (int)val('SELECT COUNT(*) FROM children WHERE kg_id = ? AND COALESCE(no_order, 0) = 1', [$id]);
    $absent = (int)val('SELECT COUNT(*) FROM children WHERE kg_id = ? AND group_absent = 1', [$id]);
    $revoked = (int)val('SELECT COUNT(*) FROM children WHERE kg_id = ? AND revoked_at IS NOT NULL', [$id]);
    $base = max(0, $kids - $noOrder - $absent - $revoked); // bestellfähig, wie beim Bestellstand
    $pk = [];
    $buyers = 0;
    $extraQty = 0;
    $events = [];
    foreach (rows("SELECT o.id, o.created_at, o.total_cents,
            (SELECT i.package_id FROM order_items i WHERE i.order_id = o.id AND i.kind = 'package' LIMIT 1) AS pid,
            (SELECT i.unit_cents FROM order_items i WHERE i.order_id = o.id AND i.kind = 'package' LIMIT 1) AS pcents,
            (SELECT i.product_name FROM order_items i WHERE i.order_id = o.id AND i.kind = 'package' LIMIT 1) AS pname,
            (SELECT SUM(i.unit_cents) FROM order_items i WHERE i.order_id = o.id AND i.kind = 'addon') AS dig,
            (SELECT IFNULL(SUM(i.qty), 0) FROM order_items i WHERE i.order_id = o.id AND i.kind = 'extra') AS xq
        FROM orders o WHERE o.kg_id = ? AND o.status <> 'storniert' ORDER BY o.created_at", [$id]) as $o) {
        $extraQty += (int)$o['xq'];
        $events[] = [substr((string)$o['created_at'], 0, 10), $o['pid'] !== null ? 1 : 0, $o['dig'] ? 1 : 0, (int)$o['xq'], (int)$o['total_cents'] / 100]; // nur zum Anzeigen, nie gespeichert
        if ($o['pid'] === null) {
            continue; // Nachbestellung ohne Paket: zählt nur bei den Einzelkäufen
        }
        $buyers++;
        $p = row('SELECT name, n_photos FROM packages WHERE id = ?', [(int)$o['pid']]);
        $name = $p['name'] ?? (string)$o['pname'];
        $k = calc_key($name);
        $pk[$k] ??= ['name' => $name, 'n' => (int)($p['n_photos'] ?? 0), 'cnt' => 0, 'price' => 0, 'dig_cnt' => 0, 'dig_price' => 0];
        $pk[$k]['cnt']++;
        $pk[$k]['price'] += (int)$o['pcents'] / 100;
        if ($o['dig']) {
            $pk[$k]['dig_cnt']++;
            $pk[$k]['dig_price'] += (int)$o['dig'] / 100;
        }
    }
    foreach ($pk as &$x) { // Ø Preis statt Summe
        $x['price'] = $x['cnt'] ? round($x['price'] / $x['cnt'], 2) : 0;
        $x['dig_price'] = $x['dig_cnt'] ? round($x['dig_price'] / $x['dig_cnt'], 2) : 0;
    }
    unset($x);
    return ['id' => $id, 'name' => $kg['name'], 'kind' => $kg['kind'], 'year' => (int)substr((string)($kg['shoot_date'] ?: $kg['created_at']), 0, 4),
        'set_id' => kg_set_id($kg), 'kids' => $kids, 'base' => $base, 'no_order' => $noOrder, 'buyers' => $buyers, 'pk' => $pk,
        'extra_qty' => $buyers ? round($extraQty / $buyers, 2) : 0, 'closed' => !empty($kg['closed_at']), 'test' => (int)($kg['is_test'] ?? 0) === 1,
        'start' => $kg['published_at'] ?: ($events[0][0] ?? null), 'end' => $kg['order_deadline'], 'events' => $events];
}

/** Erfahrung eines Kunden festhalten bzw. aktualisieren (nur Quoten und damalige Preise). Testkunden und Kunden ohne Besteller nie. */
function calc_experience_record(array $kg): bool
{
    if ((int)($kg['is_test'] ?? 0) === 1) {
        return false;
    }
    $s = calc_kg_stats($kg);
    if ($s['buyers'] < 1 || $s['base'] < 1) {
        return false;
    }
    $pk = [];
    foreach ($s['pk'] as $k => $x) {
        $pk[$k] = ['name' => $x['name'], 'n' => $x['n'], 'share' => round($x['cnt'] / $s['buyers'] * 100, 1), 'price' => $x['price'],
            'dig_share' => $x['cnt'] ? round($x['dig_cnt'] / $x['cnt'] * 100, 1) : 0, 'dig_price' => $x['dig_price']];
    }
    $data = ['part' => round(min(100, $s['buyers'] / $s['base'] * 100), 1), 'no_order' => $s['kids'] ? round($s['no_order'] / $s['kids'] * 100, 1) : 0,
        'extra_qty' => $s['extra_qty'], 'base' => $s['base'], 'pk' => $pk];
    $setName = (string)val('SELECT name FROM template_sets WHERE id = ?', [$s['set_id']]);
    $ex = val('SELECT id FROM calc_experience WHERE source_kg = ?', [$s['id']]);
    if ($ex) {
        q("UPDATE calc_experience SET kind = ?, year = ?, kids = ?, set_name = ?, data = ?, updated_at = datetime('now') WHERE id = ?",
            [$s['kind'], $s['year'], $s['kids'], $setName, json_encode($data, JSON_UNESCAPED_UNICODE), $ex]);
    } else {
        q('INSERT INTO calc_experience (source_kg, kind, year, kids, set_name, data) VALUES (?, ?, ?, ?, ?, ?)',
            [$s['id'], $s['kind'], $s['year'], $s['kids'], $setName, json_encode($data, JSON_UNESCAPED_UNICODE)]);
    }
    return true;
}

/** Hintergrunddienst: Kunden nach Ende der Bestellphase (inkl. Nachbestell-Fenster) als Erfahrung übernehmen. */
function calc_tick(): void
{
    foreach (rows("SELECT * FROM kindergartens WHERE closed_at IS NOT NULL AND is_test = 0") as $kg) {
        if (!empty($kg['order_deadline']) && time() <= reorder_until_ts($kg)) {
            continue;
        }
        calc_experience_record($kg);
    }
}

function calc_experiences(bool $withExcluded = true): array
{
    $out = [];
    foreach (rows('SELECT * FROM calc_experience' . ($withExcluded ? '' : ' WHERE excluded = 0') . ' ORDER BY year, id') as $r) {
        $r['data'] = json_decode($r['data'], true) ?: [];
        $out[] = $r;
    }
    return $out;
}

/** Zu einem Paket des Sets das passende Paket einer Erfahrung: gleicher Name, sonst gleiche Zahl an Wunschfotos. */
function calc_match(array $expPk, array $pkg): ?array
{
    if (isset($expPk[$pkg['key']])) {
        return $expPk[$pkg['key']];
    }
    foreach ($expPk as $x) {
        if ((int)$x['n'] === (int)$pkg['n']) {
            return $x;
        }
    }
    return null;
}

/**
 * Gelernte Werte für die Pakete eines Sets, gewichtet nach bestellfähigen Kindern. null, wenn es noch keine Erfahrung gibt.
 * Dazu die Preisempfindlichkeit (alpha), wenn die Preise zwischen den Erfahrungen genug unterschiedlich waren.
 */
function calc_learned(array $pkgs): ?array
{
    $ex = calc_experiences(false);
    if (!$ex) {
        return null;
    }
    $w = 0;
    $part = $noOrder = $extra = 0;
    $share = $shareW = $dig = $digW = [];
    foreach ($ex as $e) {
        $d = $e['data'];
        $wt = max(1, (int)($d['base'] ?? $e['kids']));
        $w += $wt;
        $part += $wt * (float)($d['part'] ?? 0);
        $noOrder += $wt * (float)($d['no_order'] ?? 0);
        $extra += $wt * (float)($d['extra_qty'] ?? 0);
        foreach ($pkgs as $p) {
            $m = calc_match($d['pk'] ?? [], $p);
            $share[$p['key']] = ($share[$p['key']] ?? 0) + $wt * (float)($m['share'] ?? 0);
            $shareW[$p['key']] = ($shareW[$p['key']] ?? 0) + $wt;
            if ($m && $p['dig'] > 0 && (float)$m['share'] > 0) {
                $dig[$p['key']] = ($dig[$p['key']] ?? 0) + $wt * (float)$m['dig_share'];
                $digW[$p['key']] = ($digW[$p['key']] ?? 0) + $wt;
            }
        }
    }
    $res = ['n' => count($ex), 'part' => round($part / $w, 1), 'no_order' => round($noOrder / $w, 1), 'extra' => round($extra / $w, 2), 'share' => [], 'dig' => []];
    foreach ($pkgs as $p) {
        $res['share'][$p['key']] = round(($share[$p['key']] ?? 0) / max(1, $shareW[$p['key']] ?? 1), 1);
        if (isset($digW[$p['key']])) {
            $res['dig'][$p['key']] = round($dig[$p['key']] / $digW[$p['key']], 1);
        }
    }
    $res['alpha'] = calc_alpha($ex);
    return $res;
}

/**
 * Preisempfindlichkeit aus den Erfahrungen (Logit): je Paket log(Anteil an allen Kindern / Anteil ohne Bestellung) gegen den Preis,
 * je Paket um den Mittelwert bereinigt, gemeinsame Steigung. Erst ab 3 Erfahrungen und mindestens 3 € Preisunterschied.
 */
function calc_alpha(array $ex): ?array
{
    if (count($ex) < 3) {
        return null;
    }
    $by = [];
    foreach ($ex as $e) {
        $d = $e['data'];
        $q = max(0.01, min(0.99, (float)($d['part'] ?? 0) / 100));
        foreach ($d['pk'] ?? [] as $k => $x) {
            $s = $q * (float)$x['share'] / 100;
            if ($s <= 0.002 || (float)$x['price'] <= 0) {
                continue;
            }
            $by[$k][] = [(float)$x['price'], log($s / (1 - $q))];
        }
    }
    $sxy = $sxx = 0;
    $n = 0;
    $spread = 0;
    foreach ($by as $pts) {
        if (count($pts) < 2) {
            continue;
        }
        $mx = array_sum(array_column($pts, 0)) / count($pts);
        $my = array_sum(array_column($pts, 1)) / count($pts);
        $prices = array_column($pts, 0);
        $spread = max($spread, max($prices) - min($prices));
        foreach ($pts as [$x, $y]) {
            $sxy += ($x - $mx) * ($y - $my);
            $sxx += ($x - $mx) ** 2;
            $n++;
        }
    }
    if ($n < 3 || $sxx <= 0 || $spread < 3) {
        return null;
    }
    $alpha = -$sxy / $sxx;
    return ['alpha' => round(max(0.005, min(0.3, $alpha)), 4), 'n' => $n, 'spread' => round($spread)];
}

/** Ø Preis eines Einzelkaufs: aus den vorhandenen Bestellungen (ohne Testkunden), sonst Mittel der aktiven Produkte des Sets. */
function calc_extra_price(int $setId): float
{
    $v = val("SELECT AVG(i.unit_cents) FROM order_items i JOIN orders o ON o.id = i.order_id JOIN kindergartens k ON k.id = o.kg_id
        WHERE i.kind = 'extra' AND o.status <> 'storniert' AND k.is_test = 0 AND i.unit_cents > 0");
    if ($v) {
        return round((float)$v / 100, 2);
    }
    $pr = with_set_prices(rows('SELECT * FROM products WHERE active = 1'), $setId);
    $c = array_filter(array_map(fn($p) => (int)$p['price_cents'], $pr));
    return $c ? round(array_sum($c) / count($c) / 100, 2) : 10.0;
}

/** Annahmen je Set: gespeichert, sonst gelernt, sonst Schätzwerte. */
function calc_assumptions(int $setId, array $pkgs, ?array $learned): array
{
    $saved = json_decode(setting('calc2_' . $setId, ''), true);
    $def = ['part' => 80, 'extra' => 0.5, 'share' => [], 'dig' => []];
    // Schätzwerte: Gruppenbild 15 %, der Rest nach Preis abnehmend
    $rest = array_values(array_filter($pkgs, fn($p) => $p['n'] > 0));
    $grp = array_values(array_filter($pkgs, fn($p) => $p['n'] === 0));
    $wsum = array_sum(array_map(fn($p) => 1 / max(1, $p['price']), $rest)) ?: 1;
    foreach ($grp as $p) {
        $def['share'][$p['key']] = round(15 / count($grp), 1);
    }
    foreach ($rest as $p) {
        $def['share'][$p['key']] = round((100 - ($grp ? 15 : 0)) * (1 / max(1, $p['price'])) / $wsum, 1);
        if ($p['dig'] > 0) {
            $def['dig'][$p['key']] = 20;
        }
    }
    $base = $learned ? ['part' => $learned['part'], 'extra' => $learned['extra'], 'share' => $learned['share'] + $def['share'], 'dig' => $learned['dig'] + $def['dig']] : $def;
    if (is_array($saved)) {
        $base['part'] = (float)($saved['part'] ?? $base['part']);
        $base['extra'] = (float)($saved['extra'] ?? $base['extra']);
        foreach ($pkgs as $p) {
            if (isset($saved['share'][$p['key']])) {
                $base['share'][$p['key']] = (float)$saved['share'][$p['key']];
            }
            if (isset($saved['dig'][$p['key']])) {
                $base['dig'][$p['key']] = (float)$saved['dig'][$p['key']];
            }
        }
    }
    $base['saved'] = is_array($saved);
    return $base;
}

/** Seite „Preiskalkulation“. */
function view_calc(): void
{
    $sets = template_sets();
    $setId = (int)($_GET['set'] ?? 0);
    if (!$setId || !in_array($setId, array_map('intval', array_column($sets, 'id')), true)) {
        $setId = default_set_id();
    }
    $pkgs = calc_set_packages($setId);
    $learned = calc_learned($pkgs);
    $as = calc_assumptions($setId, $pkgs, $learned);
    $extraPrice = calc_extra_price($setId);
    // laufende und abgeschlossene Kunden (ohne Testkunden) für den Vergleich – jeder mit den Paketen seines eigenen Sets
    $act = [];
    $setPk = [];
    foreach (rows('SELECT * FROM kindergartens WHERE is_test = 0 ORDER BY COALESCE(shoot_date, created_at)') as $kg) {
        $s = calc_kg_stats($kg);
        if (!$s['buyers'] && !$s['kids']) {
            continue;
        }
        $setPk[$s['set_id']] ??= calc_set_packages($s['set_id']);
        $s['pkgs'] = $setPk[$s['set_id']];
        $act[] = $s;
    }
    $tests = (int)val('SELECT COUNT(*) FROM kindergartens WHERE is_test = 1');
    $exps = calc_experiences();
    $sel = (int)($_GET['kg'] ?? 0) ?: ($act ? (int)end($act)['id'] : 0);
    admin_head('Preiskalkulation', 'calc');
    ?>
    <h1>Preiskalkulation</h1>
    <p class="muted">Prognose je Paket aus deinen Annahmen und den Preisen des Vorlagen-Sets, verglichen mit den echten Bestellungen. PicSelect lernt aus jedem abgeschlossenen Kunden dazu (nur Quoten und Preise, keine Umsätze, keine Namen). Testkunden zählen nicht<?= $tests ? ' (' . n_de($tests, 'Testkunde', 'Testkunden') . ' ausgenommen)' : '' ?>.</p>
    <form method="get" class="row" style="max-width:520px;margin-bottom:12px"><input type="hidden" name="a" value="calc">
      <div><label for="cset">Rechnen mit Vorlagen-Set</label><select id="cset" name="set" onchange="this.form.submit()"><?php foreach ($sets as $ts): ?><option value="<?= $ts['id'] ?>" <?= (int)$ts['id'] === $setId ? 'selected' : '' ?>><?= h($ts['name']) ?></option><?php endforeach; ?></select></div>
    </form>
    <?php if (!$pkgs): ?><div class="card"><p class="muted" style="margin:0">In diesem Set gibt es keine aktiven Pakete.</p></div><?php admin_foot(); return; endif; ?>
    <div class="grid2">
      <div class="card">
        <h2 style="margin-top:0">Annahmen <span class="small muted"><?= $learned ? 'gelernt aus ' . n_de($learned['n'], 'Kunde', 'Kunden') : 'noch keine Erfahrung – Schätzwerte' ?><?= $as['saved'] ? ' · von dir angepasst' : '' ?></span></h2>
        <form method="post" action="admin.php?a=calc_save&set=<?= $setId ?>">
          <?= csrf_field() ?>
          <div class="tablewrap"><table class="calctab">
            <tr><th>Kennzahl</th><th class="right">Preis</th><th class="right">Annahme</th><th class="right">gelernt</th></tr>
            <tr><td>Bestellquote <span class="small muted">% der bestellfähigen Kinder</span></td><td></td>
              <td class="right"><input type="number" step="1" min="0" max="100" name="part" value="<?= h((string)$as['part']) ?>" data-calc="part"></td><td class="right small muted"><?= $learned ? h((string)$learned['part']) . ' %' : '–' ?></td></tr>
            <?php foreach ($pkgs as $p): ?>
            <tr><td><b><?= h($p['name']) ?></b> <span class="small muted">Anteil der Besteller</span></td><td class="right nowrap"><?= money((int)round($p['price'] * 100)) ?></td>
              <td class="right"><input type="number" step="1" min="0" max="100" name="share[<?= h($p['key']) ?>]" value="<?= h((string)($as['share'][$p['key']] ?? 0)) ?>" data-share="<?= h($p['key']) ?>"></td>
              <td class="right small muted"><?= $learned ? h((string)($learned['share'][$p['key']] ?? 0)) . ' %' : '–' ?></td></tr>
            <?php if ($p['dig'] > 0): ?>
            <tr class="sub"><td>&nbsp;&nbsp;Datei-Upgrade zu <?= h($p['name']) ?> <span class="small muted">%</span></td><td class="right nowrap"><?= money((int)round($p['dig'] * 100)) ?></td>
              <td class="right"><input type="number" step="1" min="0" max="100" name="dig[<?= h($p['key']) ?>]" value="<?= h((string)($as['dig'][$p['key']] ?? 0)) ?>" data-dig="<?= h($p['key']) ?>"></td>
              <td class="right small muted"><?= $learned && isset($learned['dig'][$p['key']]) ? h((string)$learned['dig'][$p['key']]) . ' %' : '–' ?></td></tr>
            <?php endif; endforeach; ?>
            <tr><td>Einzelkäufe je Besteller <span class="small muted">Stück (Ø <?= money((int)round($extraPrice * 100)) ?>)</span></td><td></td>
              <td class="right"><input type="number" step="0.1" min="0" max="20" name="extra" value="<?= h((string)$as['extra']) ?>" data-calc="extra"></td><td class="right small muted"><?= $learned ? h((string)$learned['extra']) : '–' ?></td></tr>
          </table></div>
          <p class="small muted">Die Anteile der Pakete werden auf 100 % gerechnet. Preise aus dem Set „<?= h((string)val('SELECT name FROM template_sets WHERE id = ?', [$setId])) ?>“.<?= $learned ? ' „Keine Bestellung“ in der Anmeldung: im Schnitt ' . h((string)$learned['no_order']) . ' % der Kinder.' : '' ?></p>
          <div class="actions"><button class="btn">Annahmen speichern</button>
            <?php if ($learned): ?><button class="btn ghost" name="learned" value="1">Gelernte Werte übernehmen</button><?php endif; ?>
            <button class="btn ghost" name="reset" value="1">Zurück auf <?= $learned ? 'gelernte Werte' : 'Schätzwerte' ?></button></div>
        </form>
      </div>
      <div class="card">
        <h2 style="margin-top:0">Prognose je Kind</h2>
        <div id="perKid"></div>
        <label for="nk">Rechnen für</label>
        <div class="row"><div><input type="number" id="nk" min="1" max="2000" value="80"></div><div class="shrink" style="align-self:center">bestellfähige Kinder</div></div>
        <div id="perKg" style="margin-top:10px"></div>
      </div>
    </div>

    <?php if ($act): ?>
    <div class="card">
      <div class="grphead"><h2 style="margin:0">Verlauf der Bestellphase</h2>
        <select id="kgSel" aria-label="Kunde"><?php foreach ($act as $a): ?><option value="<?= $a['id'] ?>" <?= $a['id'] === $sel ? 'selected' : '' ?>><?= h($a['name']) ?></option><?php endforeach; ?></select>
        <select id="metSel" aria-label="Kennzahl"><option value="rev">Umsatz</option><option value="orders">Bestellungen</option><option value="dig">Datei-Upgrades</option></select></div>
      <div id="chartTime" class="chart"></div>
      <p class="small muted">Linie: echt (kumuliert je Tag). Gestrichelt: Prognose mit den Paketen und Preisen des Sets dieses Kunden, verteilt über die Bestellphase.</p>
    </div>
    <div class="grid2">
      <div class="card"><h2 style="margin-top:0">Kennzahlen: Prognose und echt</h2><div id="chartMetrics" class="chart"></div></div>
      <div class="card"><h2 style="margin-top:0">Über alle Kunden</h2><div id="chartKgs" class="chart"></div><p class="small muted">Abweichung des Umsatzes von der Prognose in %. Laufende Kunden sind heller.</p></div>
    </div>
    <?php else: ?><div class="card"><p class="muted" style="margin:0">Noch keine Kunden mit Bestellungen – der Vergleich erscheint mit den ersten Bestellungen.</p></div><?php endif; ?>

    <div class="card" id="sim">
      <h2 style="margin-top:0">Preise durchspielen</h2>
      <p class="small muted" style="margin-top:0">Erfundene Stellvertreter-Haushalte (ohne Namen, nichts davon wird gespeichert) reagieren auf deine Preise: Wird ein Paket teurer, wechseln manche auf ein anderes und manche bestellen nicht. Ausgangspunkt sind die Annahmen oben bei den Preisen des Sets. <span id="simAlpha"></span></p>
      <div id="simApp"><p class="muted">Wird berechnet …</p></div>
    </div>

    <div class="card" id="erfahrung">
      <h2 style="margin-top:0">Erfahrung <span class="small muted"><?= n_de(count($exps), 'Eintrag', 'Einträge') ?></span></h2>
      <p class="small muted" style="margin-top:0">Nach dem Ende der Bestellphase (samt Nachbestell-Fenster) merkt sich PicSelect von jedem Kunden nur die Quoten und die damaligen Preise – auch wenn der Kunde später gelöscht wird. Kein Kundenname, keine Umsätze. Einen Ausreißer kannst du ausschließen.</p>
      <?php if ($exps): ?>
      <div class="tablewrap"><table class="small">
        <tr><th>Art · Jahr</th><th class="right">Kinder</th><th class="right">Bestellquote</th><th>Pakete (Anteil · Preis damals)</th><th class="right">Einzelkäufe</th><th></th></tr>
        <?php foreach ($exps as $e): $d = $e['data']; ?>
        <tr<?= (int)$e['excluded'] ? ' style="opacity:.5"' : '' ?>><td class="nowrap"><?= h($e['kind'] ?: 'Kunde') ?> · <?= (int)$e['year'] ?><br><span class="muted"><?= h($e['set_name']) ?></span></td>
          <td class="right"><?= (int)$e['kids'] ?></td><td class="right"><?= h((string)($d['part'] ?? 0)) ?> %</td>
          <td><?= h(implode(' · ', array_map(fn($x) => $x['name'] . ' ' . $x['share'] . ' % · ' . number_format((float)$x['price'], 0, ',', '.') . ' €' . ((float)$x['dig_share'] > 0 ? ' (Datei ' . $x['dig_share'] . ' %)' : ''), $d['pk'] ?? []))) ?></td>
          <td class="right"><?= h((string)($d['extra_qty'] ?? 0)) ?></td>
          <td class="right"><form method="post" action="admin.php?a=calc_exp&set=<?= $setId ?>"><?= csrf_field() ?><input type="hidden" name="exp" value="<?= $e['id'] ?>"><button class="btn small ghost" name="do" value="<?= (int)$e['excluded'] ? 'include' : 'exclude' ?>"><?= (int)$e['excluded'] ? 'wieder einbeziehen' : 'ausschließen' ?></button></form></td></tr>
        <?php endforeach; ?>
      </table></div>
      <form method="post" action="admin.php?a=calc_exp&set=<?= $setId ?>" onsubmit="return confirm('Alle Erfahrungswerte löschen? Die Prognose rechnet danach wieder mit Schätzwerten. Das lässt sich nicht rückgängig machen.')" style="margin-top:10px"><?= csrf_field() ?><button class="btn small ghost danger" name="do" value="reset">Erfahrung zurücksetzen</button></form>
      <?php else: ?><p class="muted" style="margin:0">Noch keine Erfahrung. Der erste Eintrag entsteht, wenn bei einem Kunden (kein Testkunde) die Bestellphase vorbei ist.</p><?php endif; ?>
    </div>
    <script>
    window.CALC = <?= json_encode([
        'pkgs' => $pkgs, 'extraPrice' => $extraPrice, 'as' => $as, 'learned' => $learned, 'act' => $act, 'sel' => $sel,
    ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
    </script>
    <script src="assets/calc.js?v=1"></script>
    <script src="assets/calcsim.js?v=1"></script>
    <?php
    admin_foot();
}

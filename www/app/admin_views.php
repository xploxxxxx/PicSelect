<?php
declare(strict_types=1);

function admin_head(string $title, string $nav = ''): void
{
    $studio = setting('studio_name', 'PicSelect');
    ?><!doctype html>
<html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title><?= h($title) ?> · Admin</title>
<link rel="stylesheet" href="assets/style.css?v=20">
</head><body>
<header class="top"><div class="wrap">
  <a class="brand" href="admin.php" title="<?= h($studio) ?> · Admin"><span class="bfull"><?= h($studio) ?> · </span>Admin</a>
  <?php if (is_admin()): ?>
  <nav>
    <a href="admin.php" class="<?= $nav === 'dash' ? 'on' : '' ?>">Kunden</a>
    <a href="admin.php?a=imports" class="<?= $nav === 'imports' ? 'on' : '' ?>">Import<?php $nImp = (int)val("SELECT COUNT(*) FROM import_jobs WHERE status = 'pruefen'"); echo $nImp ? ' <span class="badge offen">' . $nImp . '</span>' : ''; ?></a>
    <a href="admin.php?a=auto" class="<?= $nav === 'auto' ? 'on' : '' ?>">Automatik<?= worker_alive() ? '' : ' <span class="badge storniert" title="Hintergrunddienst läuft nicht">!</span>' ?></a>
    <a href="admin.php?a=products" class="<?= $nav === 'products' ? 'on' : '' ?>">Vorlagen &amp; Produkte</a>
    <a href="admin.php?a=calc" class="<?= $nav === 'calc' ? 'on' : '' ?>">Preiskalkulation</a>
    <a href="admin.php?a=settings" class="<?= $nav === 'settings' ? 'on' : '' ?>">Einstellungen</a>
    <a href="admin.php?a=system" class="<?= $nav === 'system' ? 'on' : '' ?>">System<?= update_channel()['channel'] === 'test' ? ' <span class="badge offen" title="Version zum Ausprobieren">' . h(app_version()) . '</span>' : (update_available() ? ' <span class="badge offen" title="Neue Version verfügbar">neu</span>' : '') ?></a>
    <a href="index.php" target="_blank">Eltern-Ansicht ↗</a>
  </nav>
  <a href="admin.php?a=logout" class="small">Abmelden</a>
  <?php endif; ?>
</div></header>
<main><div class="wrap">
<?php if (is_admin() && !MEDIA_OK): ?><div class="flash flash-err"><b>Medien-Platte (NAS) nicht erreichbar.</b> Fotos werden nicht angezeigt, Import und fertige Fotos pausieren. Bitte im Proxmox die Platte bzw. den NAS-Speicher prüfen. <a href="admin.php?a=system">Details</a></div><?php endif; ?>
<?= render_flash() ?>
<?php
}

function admin_foot(): void
{
    // 2.11.1: nach dem Speichern an derselben Stelle bleiben; Meldung dann unten kurz einblenden
    echo <<<'JS'
<script>
(() => {
  const K = 'ps_scroll', here = () => location.pathname + location.search;
  const key = u => { const p = new URLSearchParams(u.split('?')[1] || ''); return (p.get('a') || '') + '|' + (p.get('id') || '') + '|' + (p.get('tab') || ''); };
  document.addEventListener('submit', e => {
    const f = e.target;
    if (e.defaultPrevented || f.target === '_blank' || f.hasAttribute('data-noscroll')) return;
    try { sessionStorage.setItem(K, JSON.stringify({u: here(), y: window.scrollY, t: Date.now()})); } catch (_) {}
  });
  let st = null;
  try { st = JSON.parse(sessionStorage.getItem(K) || 'null'); sessionStorage.removeItem(K); } catch (_) {}
  if (!st || Date.now() - st.t > 60000 || !st.y || (st.u !== here() && key(st.u) !== key(here())) || location.hash) return;
  const go = () => window.scrollTo(0, Math.min(st.y, document.documentElement.scrollHeight - innerHeight));
  if ('scrollRestoration' in history) history.scrollRestoration = 'manual';
  go(); window.addEventListener('load', go, {once: true});
  const fl = [...document.querySelectorAll('main .flash')].filter(el => el.getBoundingClientRect().bottom < 0 || st.y > 200);
  if (!fl.length) return;
  const box = document.createElement('div'); box.className = 'toastbox'; document.body.appendChild(box);
  fl.forEach(el => {
    const c = el.cloneNode(true); c.classList.add('toast'); c.title = 'Klicken zum Schließen';
    c.addEventListener('click', () => c.remove());
    box.appendChild(c);
    setTimeout(() => c.classList.add('out'), el.classList.contains('flash-err') ? 9000 : 4500);
    setTimeout(() => c.remove(), el.classList.contains('flash-err') ? 9400 : 4900);
  });
})();
</script>
JS;
    echo '</div></main></body></html>';
}

function view_setup(): void
{
    $guess = base_url();
    admin_head('Einrichtung');
    ?>
    <div class="card" style="max-width:560px;margin:30px auto">
      <h1>Willkommen bei PicSelect</h1>
      <p class="muted">Einmalige Einrichtung: Lege deinen Admin-Zugang an.</p>
      <form method="post">
        <?= csrf_field() ?>
        <label>Studio-Name (erscheint in der Galerie und auf den Karten)</label>
        <input type="text" name="studio_name" required>
        <label>Adresse der Galerie (wird in die QR-Codes gedruckt)</label>
        <input type="text" name="base_url" value="<?= h($guess) ?>">
        <p class="small muted">Z. B. https://galerie.lotharprokop.com – muss stimmen, bevor du Karten druckst.</p>
        <label>Admin-Benutzername</label>
        <input type="text" name="username" required autocomplete="username">
        <label>Passwort (mind. 8 Zeichen)</label>
        <input type="password" name="password" required minlength="8" autocomplete="new-password">
        <div class="actions"><button class="btn">Einrichten</button></div>
      </form>
    </div>
    <?php
    admin_foot();
}

function view_login(): void
{
    admin_head('Login');
    ?>
    <div class="card" style="max-width:420px;margin:40px auto">
      <h1>Anmelden</h1>
      <form method="post" action="admin.php?a=login">
        <?= csrf_field() ?>
        <label>Benutzername</label><input type="text" name="username" autocomplete="username" required autofocus>
        <label>Passwort</label><input type="password" name="password" autocomplete="current-password" required>
        <div class="actions"><button class="btn">Anmelden</button></div>
      </form>
    </div>
    <?php
    admin_foot();
}

function worker_alive(): bool
{
    return time() - (int)setting('worker_heartbeat', '0') < 180;
}

function view_dashboard(): void
{
    $kgs = rows("SELECT k.*,
        (SELECT COUNT(*) FROM groups_ g WHERE g.kg_id = k.id) AS n_groups,
        (SELECT COUNT(*) FROM children c WHERE c.kg_id = k.id AND " . card_needed_sql('c') . ") AS n_children,
        (SELECT COUNT(*) FROM orders o WHERE o.kg_id = k.id AND o.status <> 'storniert') AS n_orders,
        (SELECT IFNULL(SUM(total_cents),0) FROM orders o WHERE o.kg_id = k.id AND o.status <> 'storniert') AS revenue,
        (SELECT IFNULL(SUM(total_cents),0) FROM orders o WHERE o.kg_id = k.id AND o.status = 'offen') AS open_cents
        FROM kindergartens k ORDER BY COALESCE(k.shoot_date, k.created_at) DESC");
    admin_head('Kunden', 'dash');
    $jobsTab = ($_GET['tab'] ?? '') === 'jobs';
    ?>
    <h1>Kunden</h1>
    <?php $hs = system_health(); ?>
    <div class="health" aria-label="Systemzustand"><?php foreach ($hs as $x): ?><span class="hl hl-<?= $x['state'] ?>" title="<?= h($x['text']) ?>"><i></i><b><?= h($x['label']) ?></b> <?= h($x['short']) ?></span><?php endforeach; ?>
      <a class="small" href="admin.php?a=system">System →</a></div>
    <nav class="tabs custtabs" aria-label="Bereich"><a href="admin.php" class="<?= $jobsTab ? '' : 'on' ?>"<?= $jobsTab ? '' : ' aria-current="page"' ?>>Kindergärten &amp; Schulen</a><a href="admin.php?tab=jobs" class="<?= $jobsTab ? 'on' : '' ?>"<?= $jobsTab ? ' aria-current="page"' : '' ?>>Aufträge<?php $nSel = (int)val("SELECT COUNT(*) FROM jobs j WHERE j.locked = 1 AND j.deleted_at IS NULL AND NOT EXISTS (SELECT 1 FROM job_finals f WHERE f.job_id = j.id)"); echo $nSel ? ' <span class="badge offen" title="Auswahl da, noch nicht fertig">' . $nSel . '</span>' : ''; ?></a></nav>
    <?php if ($jobsTab) { require_once APP_DIR . '/admin_jobs.php'; view_jobs(); admin_foot(); return; } ?>
    <p class="muted">Ein Kunde ist ein Auftrag: ein Kindergarten, eine Schule, ein Verein. Darunter liegen seine Gruppen, in jeder Gruppe die Pakete und die QR-Karten.</p>
    <?php if (!worker_alive()): ?><div class="flash flash-warn">Der Hintergrunddienst meldet sich nicht. Import, Erinnerungen und Download-Links laufen erst, wenn er läuft. <a href="admin.php?a=auto">Details</a></div><?php endif; ?>
    <?php if ($kgs): ?>
    <div class="custgrid">
      <?php foreach ($kgs as $k): ?>
      <a class="cust" href="admin.php?a=kg&id=<?= $k['id'] ?>">
        <span><span class="badge"><?= h($k['kind']) ?></span> <?= (int)$k['active'] ? '' : '<span class="badge">inaktiv</span>' ?><?= $k['closed_at'] ? ' <span class="badge">abgeschlossen</span>' : '' ?></span>
        <b class="custname"><?= h($k['name']) ?></b>
        <span class="small muted"><?= empty($k['published_at']) ? '<span class="badge">offline</span> ' : '<span class="badge bezahlt">online</span> ' ?>Fototag <?= h(shoot_dates($k) ?: 'offen') ?> · Bestellschluss <?= h(date_de($k['order_deadline']) ?: 'offen') ?></span>
        <?php $rp = reg_progress($k); ?><?= progress_html($rp['n'], $rp['expected']) ?>
        <?php if ((int)$k['n_orders'] || !empty($k['published_at'])): $op = order_progress((int)$k['id']); ?><span class="kgbar"><?= pct_bar($op['ordered'], $op['base'], 'bestellt') ?><?= $op['avg_order'] ? ' <span class="small muted">· Ø ' . money($op['avg_order']) . '</span>' : '' ?></span><?php endif; ?>
        <span class="custnums"><span><b><?= (int)$k['n_groups'] ?></b> <?= (int)$k['n_groups'] === 1 ? 'Gruppe' : 'Gruppen' ?></span><span><?= n_de((int)$k['n_children'], 'Karte', 'Karten') ?></span>
          <span><b><?= (int)$k['n_orders'] ?></b> <?= (int)$k['n_orders'] === 1 ? 'Bestellung' : 'Bestellungen' ?></span><span><b><?= money((int)$k['revenue']) ?></b></span>
          <?= (int)$k['open_cents'] ? '<span>davon offen <b>' . money((int)$k['open_cents']) . '</b></span>' : '' ?></span>
      </a>
      <?php endforeach; ?>
    </div>
    <?php else: ?><div class="card"><p class="muted" style="margin:0">Noch keine Kunden angelegt.</p></div><?php endif; ?>
    <div class="card wizard" style="max-width:820px" id="neu">
      <h2 style="margin-top:0">Neuer Auftrag</h2>
      <ol class="process mini"><li class="now"><span class="dot">1</span><b>Kunde &amp; Termine</b></li><li class="now"><span class="dot">2</span><b>Gruppen &amp; Kinder</b></li><li class="todo"><span class="dot">3</span><b>Pakete prüfen</b></li><li class="todo"><span class="dot">4</span><b>Karten drucken</b></li></ol>
      <form method="post" action="admin.php?a=kg_new">
        <?= csrf_field() ?>
        <div class="step">1 · Kunde und Termine</div>
        <div class="row">
          <div style="flex:2"><label for="nk">Name</label><input type="text" id="nk" name="name" required placeholder="z. B. Kindergarten Riedberg 2027"></div>
          <div><label for="nkk">Art</label><select id="nkk" name="kind"><?php foreach (CUSTOMER_KINDS as $kk): ?><option data-set="<?= set_for_kind($kk) ?>"><?= h($kk) ?></option><?php endforeach; ?></select></div>
          <div><label for="nkset">Vorlagen-Set</label><select id="nkset" name="set_id"><?php foreach (template_sets() as $ts): ?><option value="<?= $ts['id'] ?>" <?= (int)$ts['id'] === set_for_kind(CUSTOMER_KINDS[0]) ? 'selected' : '' ?>><?= h($ts['name']) ?></option><?php endforeach; ?></select></div>
        </div>
        <script>(function(){const k=document.getElementById('nkk'),s=document.getElementById('nkset');k.addEventListener('change',()=>{s.value=k.selectedOptions[0].dataset.set;});})();</script>
        <div class="row">
          <div><label for="nks">Fototag von</label><input type="date" id="nks" name="shoot_date"></div>
          <div><label for="nkt">bis (optional)</label><input type="date" id="nkt" name="shoot_date_to"></div>
          <div><label for="nkd">Bestellschluss</label><input type="date" id="nkd" name="order_deadline"></div>
        </div>
        <div class="step" style="margin-top:16px">2 · Gruppen und Anzahl der Kinder</div>
        <label for="nkg">Je Zeile eine Gruppe mit der Anzahl der Kinder laut Kindergarten</label>
        <textarea id="nkg" name="groups" style="min-height:96px" placeholder="Igelgruppe: 22&#10;Bärengruppe: 19&#10;Mäusegruppe: 24"></textarea>
        <label style="font-weight:400"><input type="checkbox" name="make_cards"> Gleich QR-Karten erzeugen: je Kind eine Karte ohne Paket, dazu <input type="number" name="reserve" value="2" min="0" max="20" style="width:60px;display:inline-block"> Reserve je Gruppe</label>
        <p class="small muted">Die Pakete und Preise kommen aus dem gewählten <a href="admin.php?a=products">Vorlagen-Set</a>. Das Paket einer Karte steht fest, sobald sich die Eltern eintragen (Fragebogen oder Karte) oder du es beim Kind zuweist.</p>
        <div class="actions"><button class="btn">Auftrag anlegen →</button></div>
      </form>
    </div>
    <?php
    admin_foot();
}

function kg_tabs(array $kg, string $tab): void
{
    echo '<nav class="crumbs" aria-label="Pfad"><a href="admin.php">Kunden</a><span aria-hidden="true">›</span><b>' . h($kg['name']) . '</b><span class="badge">' . h($kg['kind']) . '</span></nav>';
    // eine Leiste: Schritt = Reiter, mit Stand darunter; Unterseiten (Kinder & Karten, Fotos) gehören zu ihrem Schritt
    $belongs = ['children' => 'reg', 'photos' => 'import'];
    $active = $belongs[$tab] ?? $tab;
    echo '<ol class="process tabsteps" aria-label="Ablauf">';
    $no = 0;
    foreach (kg_process($kg) as $s) {
        $base = strtok($s['tab'], '#');
        $isCur = $base === $active && !str_contains($s['tab'], '#');
        $dot = $s['state'] === 'home' ? '⌂' : (in_array($s['state'], ['done', 'early'], true) ? '✓' : (string)$no);
        echo '<li class="' . $s['state'] . ($isCur ? ' cur' : '') . '"' . ($isCur ? ' aria-current="page"' : '') . '><a href="admin.php?a=kg&id=' . $kg['id'] . '&tab=' . str_replace('#', '#', $s['tab']) . '"' .
            ($s['state'] === 'early' ? ' title="schon erledigt, obwohl ein früherer Schritt noch offen ist"' : '') . '><span class="dot">' . $dot . '</span><b>' . h($s['label']) . '</b><small>' . h($s['info']) . '</small></a></li>';
        $no++;
    }
    echo '</ol>';
    $subs = ['reg' => ['reg' => 'Anmeldungen', 'children' => 'Kinder & Karten'], 'import' => ['import' => 'Import', 'photos' => 'Fotos']];
    if (isset($subs[$active])) {
        echo '<div class="subtabs">';
        foreach ($subs[$active] as $k => $l) {
            echo '<a href="admin.php?a=kg&id=' . $kg['id'] . '&tab=' . $k . '" class="' . ($tab === $k ? 'on' : '') . '">' . h($l) . '</a>';
        }
        echo '</div>';
    }
    $noGroup = groups_missing_group_photo((int)$kg['id']);
    $pubConfirm = $noGroup ? ' onsubmit="return confirm(' . h(json_encode('Achtung: In ' . (count($noGroup) === 1 ? 'der Gruppe ' : 'den Gruppen ') . implode(', ', $noGroup) . ' gibt es noch kein Gruppenfoto.' . "\n\n" . 'Bestellungen vor dem Hochladen bekommen das Gruppenfoto erst nachträglich in die Stückliste. Trotzdem freigeben?', JSON_UNESCAPED_UNICODE)) . ')"' : '';
    if (empty($kg['published_at']) && (int)val('SELECT COUNT(*) FROM photos WHERE kg_id = ?', [$kg['id']])) {
        // eine Freigabe mit der Liste „war dabei?“ – gilt für Gruppenbild-Kinder und Kinder ohne Einzelfotos
        $cand = absent_candidates((int)$kg['id']);
        $list = '';
        if ($cand) {
            $list = '<div class="absentlist"><b>War dabei?</b> <span class="small">Angehakt = war beim Fototag. Gruppenbild-Kinder bekommen das Gruppenfoto automatisch bestellt. Wer nicht da war, bekommt keine Bestellung, keine Erinnerung'
                . (setting('absent_mail', '1') === '1' ? ' und eine kurze Mail' : '') . ' und zählt in keiner Statistik.</span><input type="hidden" name="present_list" value="' . h(implode(',', array_column($cand, 'id'))) . '"><div class="absentgrid">';
            foreach ($cand as $c) {
                $list .= '<label><input type="checkbox" name="present[]" value="' . (int)$c['id'] . '"' . ($c['default_present'] ? ' checked' : '') . '> ' . h(child_name($c)) .
                    ' <span class="muted small">(' . h((string)$c['gname']) . ' · ' . h($c['why']) . ')</span></label>';
            }
            $list .= '</div></div>';
        }
        echo '<form id="publishbar" class="flash flash-warn publishbar" method="post" action="admin.php?a=kg_run&id=' . $kg['id'] . '"' . $pubConfirm . '>' . csrf_field() .
            '<input type="hidden" name="step" value="publish"><input type="hidden" name="tab" value="' . h($tab) . '"><span>Die Fotos sind importiert, die Galerie ist aber noch <b>offline</b>. Eltern sehen erst etwas, wenn du sie freigibst.' .
            ($noGroup ? '<br><b>Noch kein Gruppenfoto:</b> ' . h(implode(', ', $noGroup)) . '. Am besten zuerst importieren.' : '') . '</span>' . $list .
            '<button class="btn small">Galerie jetzt freigeben</button></form>';
    }
}

function target_options(int $kgId, string $selected = ''): string
{
    $out = '';
    $groups = rows('SELECT * FROM groups_ WHERE kg_id = ? ORDER BY name', [$kgId]);
    if ($groups) {
        $out .= '<optgroup label="Gruppenfotos">';
        foreach ($groups as $g) {
            $v = 'group:' . $g['id'];
            $out .= '<option value="' . $v . '"' . ($selected === $v ? ' selected' : '') . '>Gruppe ' . h($g['name']) . '</option>';
        }
        $out .= '</optgroup>';
    }
    $out .= '<optgroup label="Kinder">';
    foreach (rows('SELECT c.*, g.name AS gname FROM children c LEFT JOIN groups_ g ON g.id = c.group_id WHERE c.kg_id = ? ORDER BY g.name, c.last_name, c.first_name, c.id', [$kgId]) as $c) {
        $v = 'child:' . $c['id'];
        $out .= '<option value="' . $v . '"' . ($selected === $v ? ' selected' : '') . '>' . h(child_name($c)) . ($c['gname'] ? ' (' . h($c['gname']) . ')' : '') . ' · ' . fmt_code($c['code']) . '</option>';
    }
    return $out . '</optgroup>';
}

function view_kg(array $kg, string $tab): void
{
    $id = (int)$kg['id'];
    admin_head($kg['name'], 'dash');
    kg_tabs($kg, $tab);

    if ($tab === 'overview') {
        $st = row("SELECT
            (SELECT COUNT(*) FROM children c WHERE c.kg_id = :k AND " . card_needed_sql('c') . ") AS children,
            (SELECT COUNT(*) FROM groups_ WHERE kg_id = :k) AS n_groups,
            (SELECT COUNT(*) FROM children WHERE kg_id = :k AND (card_type <> 'anon' OR claimed_at IS NOT NULL)) AS claimed,
            (SELECT COUNT(*) FROM children c WHERE kg_id = :k AND EXISTS (SELECT 1 FROM photos p WHERE p.child_id = c.id)) AS with_photos,
            (SELECT COUNT(*) FROM photos WHERE kg_id = :k) AS photos,
            (SELECT COUNT(*) FROM orders WHERE kg_id = :k AND status <> 'storniert') AS orders,
            (SELECT COUNT(DISTINCT child_id) FROM orders WHERE kg_id = :k AND status <> 'storniert' AND child_id IS NOT NULL) AS kids_ordered,
            (SELECT IFNULL(SUM(total_cents),0) FROM orders WHERE kg_id = :k AND status <> 'storniert') AS revenue,
            (SELECT IFNULL(SUM(total_cents),0) FROM orders WHERE kg_id = :k AND status = 'offen') AS open_cents", ['k' => $id]);
        $opq = order_progress($id);
        $quote = $opq['pct']; // Kinder mit Karte, die bestellt haben (ohne Keine Bestellung / nur Gruppenfoto)
        ?>
        <div class="stats" style="margin-bottom:18px">
          <div class="stat"><span class="muted small">Gruppen</span><b><?= (int)$st['n_groups'] ?></b></div>
          <div class="stat"><span class="muted small">Karten</span><b><?= (int)$st['children'] ?></b><span class="small muted"><?= (int)$st['claimed'] ?> mit Namen</span></div>
          <div class="stat"><span class="muted small">mit Fotos</span><b><?= (int)$st['with_photos'] ?></b></div>
          <div class="stat"><span class="muted small">Fotos</span><b><?= (int)$st['photos'] ?></b></div>
          <div class="stat"><span class="muted small">Bestellungen</span><b><?= (int)$st['orders'] ?></b><span class="small muted"><?= n_de($opq['ordered'], 'Kind', 'Kinder') ?> · <?= $quote ?> % der Karten</span></div>
          <div class="stat"><span class="muted small">Umsatz</span><b><?= money((int)$st['revenue']) ?></b></div>
          <div class="stat<?= (int)$st['open_cents'] > 0 ? ' warnstat' : '' ?>"><span class="muted small">noch nicht bezahlt</span><b><?= money((int)$st['open_cents']) ?></b></div>
        </div>
        <?php $op = order_progress($id); if ($op['base'] || $op['orders']): ?>
        <div class="card" id="bestellstand">
          <div class="grphead" style="margin-bottom:6px"><h2 style="margin:0">Bestellstand</h2>
            <div style="flex:1;min-width:220px"><?= pct_bar($op['ordered'], $op['base'], 'bestellt') ?></div></div>
          <div class="stats" style="margin:8px 0 10px">
            <div class="stat"><span class="muted small">Umsatz</span><b><?= money($op['revenue']) ?></b><span class="small muted"><?= n_de($op['orders'], 'Bestellung', 'Bestellungen') ?><?= $op['auto'] ? ' · davon ' . $op['auto'] . ' Gruppenfoto automatisch' : '' ?></span></div>
            <div class="stat"><span class="muted small">Ø je Bestellung</span><b><?= money($op['avg_order']) ?></b><span class="small muted">ohne automatische Gruppenfotos</span></div>
            <div class="stat"><span class="muted small">Ø je Kind</span><b><?= money($op['avg_kid']) ?></b><span class="small muted">mit Nachbestellungen</span></div>
            <div class="stat"><span class="muted small">bezahlt</span><b><?= money($op['paid']) ?></b></div>
            <div class="stat<?= $op['open'] > 0 ? ' warnstat' : '' ?>"><span class="muted small">offen</span><b><?= money($op['open']) ?></b></div>
          </div>
          <?php if (count($op['groups']) > 1): ?><div class="pgroups"><?php foreach ($op['groups'] as $gn => $g): if (!$g['base']) { continue; } ?><div><b class="small"><?= h($gn) ?></b><?= pct_bar($g['ordered'], $g['base']) ?></div><?php endforeach; ?></div><?php endif; ?>
          <div class="grid2" style="margin-top:10px">
            <div><h3 style="margin:0 0 4px">Noch nicht bestellt (<?= count($op['pending']) ?>)</h3>
              <?php if ($op['pending']): ?><div class="tablewrap"><table class="small"><tr><th>Kind</th><th>Gruppe</th><th>Stand</th></tr>
              <?php foreach ($op['pending'] as $c): ?><tr><td><a href="admin.php?a=child&id=<?= (int)$c['id'] ?>"><?= h(child_name($c)) ?></a></td><td><?= h((string)$c['gname']) ?></td>
                <td><?= h($c['state']) ?><?= $c['reminded_at'] ? '<br><span class="muted">Erinnerung ' . h(date('d.m.', strtotime($c['reminded_at'] . ' UTC'))) . '</span>' : '' ?></td></tr><?php endforeach; ?></table></div>
              <?php else: ?><p class="small muted">Alle haben bestellt.</p><?php endif; ?></div>
            <div><h3 style="margin:0 0 4px">Hat bestellt (<?= count($op['done']) ?>)</h3>
              <?php if ($op['done']): ?><div class="tablewrap"><table class="small"><tr><th>Kind</th><th>Gruppe</th><th class="right">Betrag</th></tr>
              <?php foreach ($op['done'] as $c): ?><tr><td><a href="admin.php?a=child&id=<?= (int)$c['id'] ?>"><?= h(child_name($c)) ?></a></td><td><?= h((string)$c['gname']) ?></td><td class="right nowrap"><?= money((int)$c['cents']) ?><?= (int)$c['n_orders'] > 1 ? ' <span class="muted">(' . (int)$c['n_orders'] . ')</span>' : '' ?></td></tr><?php endforeach; ?></table></div>
              <?php else: ?><p class="small muted">Noch keine Bestellung.</p><?php endif; ?></div>
          </div>
          <p class="small muted" style="margin-bottom:0">Gezählt werden Kinder mit QR-Karte. „Keine Bestellung“ und „nur Gruppenfoto“ (wird automatisch bestellt) zählen nicht mit.</p>
        </div>
        <?php endif; ?>
        <?php $rp = reg_progress($kg); ?>
        <div class="card" id="stand">
          <div class="grphead" style="margin-bottom:6px">
            <h2 style="margin:0">Anmeldestand</h2>
            <?= progress_html($rp['n'], $rp['expected']) ?>
            <span class="grpbtns"><a class="btn small ghost" target="_blank" href="admin.php?a=print_compare&id=<?= $id ?>">Abgleichsliste drucken</a> <a class="btn small ghost" href="<?= h(pdf_href('admin.php?a=print_compare&id=' . $id)) ?>">PDF</a></span>
          </div>
          <p class="small muted" style="margin-top:0">Trag die Anzahl der Kinder laut Kindergarten ein. Dann siehst du sofort, ob alle angemeldet sind. Angemeldet zählt jedes Kind mit Namen: über den Fragebogen, eine eingetragene Karte oder von dir angelegt.</p>
          <form method="post" action="admin.php?a=expected_save&id=<?= $id ?>">
            <?= csrf_field() ?>
            <?php if ($rp['groups']): ?>
            <div class="tablewrap"><table class="regtable">
              <tr><th>Gruppe</th><th>Kinder laut Kindergarten</th><th>Stand</th></tr>
              <?php foreach ($rp['groups'] as $gid => $g): ?>
              <tr><td><b><?= h($g['name']) ?></b></td>
                <td><input type="number" min="0" max="999" name="expected[<?= $gid ?>]" value="<?= $g['expected'] ?? '' ?>" aria-label="Anzahl Kinder <?= h($g['name']) ?>"></td>
                <td><?= progress_html($g['n'], $g['expected']) ?></td></tr>
              <?php endforeach; ?>
              <?php if ($rp['no_group']): ?><tr><td class="muted">ohne Gruppe</td><td></td><td class="small"><?= $rp['no_group'] ?> angemeldet</td></tr><?php endif; ?>
            </table></div>
            <?php else: ?>
            <div class="row"><div><label for="kexp">Kinder laut Kindergarten</label><input type="number" min="0" max="9999" id="kexp" name="kg_expected" value="<?= h((string)($kg['expected'] ?? '')) ?>"></div><div></div></div>
            <?php endif; ?>
            <div class="actions"><button class="btn small">Anzahl speichern</button></div>
          </form>
        </div>
        <div class="grid2">
        <div class="card">
          <h2 style="margin-top:0">Einstellungen</h2>
          <form method="post" action="admin.php?a=kg_save&id=<?= $id ?>">
            <?= csrf_field() ?>
            <div class="row">
              <div style="flex:2"><label>Name</label><input type="text" name="name" value="<?= h($kg['name']) ?>"></div>
              <div><label>Art</label><select name="kind"><?php foreach (CUSTOMER_KINDS as $kk): ?><option <?= $kk === $kg['kind'] ? 'selected' : '' ?>><?= h($kk) ?></option><?php endforeach; ?></select></div>
              <div><label title="Preise der Produkte und Vorlagen für neue Gruppen">Vorlagen-Set</label><select name="set_id"><?php foreach (template_sets() as $ts): ?><option value="<?= $ts['id'] ?>" <?= (int)$ts['id'] === kg_set_id($kg) ? 'selected' : '' ?>><?= h($ts['name']) ?></option><?php endforeach; ?></select></div>
            </div>
            <div class="row">
              <div><label>Fototag von</label><input type="date" name="shoot_date" value="<?= h($kg['shoot_date']) ?>"></div>
              <div><label>bis (optional)</label><input type="date" name="shoot_date_to" value="<?= h($kg['shoot_date_to'] ?? '') ?>"></div>
              <div><label>Bestellschluss</label><input type="date" name="order_deadline" value="<?= h($kg['order_deadline']) ?>"></div>
            </div>
            <p class="small muted" style="margin:.2em 0 .6em"><?= h(gallery_offline_info($kg)) ?>. Die Frist stellst du unter <a href="admin.php?a=settings">Einstellungen</a> ein.</p>
            <label style="font-weight:400"><input type="checkbox" name="active" <?= (int)$kg['active'] ? 'checked' : '' ?>> Kunde aktiv (Karten und Fragebogen funktionieren)</label>
            <p class="small" style="margin:.4em 0">Online-Galerie: <?= !empty($kg['published_at']) ? '<span class="badge bezahlt">online seit ' . h(date('d.m.Y', strtotime($kg['published_at'] . ' UTC'))) . '</span> <button class="btn small ghost" form="unpub">offline nehmen</button>' : '<span class="badge">offline</span> ' . ((int)val('SELECT COUNT(*) FROM photos WHERE kg_id = ?', [$id]) ? '<a class="btn small" href="#publishbar">zur Freigabe ↑</a>' : '<button class="btn small" form="pub">jetzt freigeben</button>') ?></p>
            <label>Interne Notizen (Ansprechperson, Ausgabetermin …)</label><textarea name="notes"><?= h($kg['notes']) ?></textarea>
            <div class="actions"><button class="btn">Speichern</button></div>
          </form>
          <?php $noGroup2 = groups_missing_group_photo((int)$id); ?>
          <form method="post" action="admin.php?a=kg_run&id=<?= $id ?>" id="pub"<?= $noGroup2 ? ' onsubmit="return confirm(' . h(json_encode('Achtung: In ' . implode(', ', $noGroup2) . ' gibt es noch kein Gruppenfoto. Trotzdem freigeben?', JSON_UNESCAPED_UNICODE)) . ')"' : '' ?>><?= csrf_field() ?><input type="hidden" name="step" value="publish"></form>
          <form method="post" action="admin.php?a=kg_run&id=<?= $id ?>" id="unpub"><?= csrf_field() ?><input type="hidden" name="step" value="unpublish"></form>
        </div>
        <div class="card">
          <h2 style="margin-top:0">Ablauf</h2>
          <ol class="list-steps">
            <li><a href="admin.php?a=kg&tab=groups&id=<?= $id ?>">Gruppen anlegen</a> und in jeder Gruppe die Pakete festlegen</li>
            <li>Fragebogen auf Papier oder <a href="admin.php?a=kg&tab=reg&id=<?= $id ?>">online</a>: Eltern wählen das Paket und stimmen den AGB und dem Fotografieren zu</li>
            <li><a href="admin.php?a=kg&tab=cards&id=<?= $id ?>">QR-Karten je Gruppe und Paket erzeugen</a> und drucken, dazu Gruppenkarten, Pause-Karte und Shooting-Liste</li>
            <li>Am Fototag die passende Karte ausgeben: <b>erst die Karte fotografieren, dann das Kind</b>. Vor dem Gruppenfoto die Gruppenkarte. Kinder mit „nur Gruppenfoto“ oder „Keine Bestellung“ brauchen keine Karte – das Gruppenfoto wird bei der Freigabe automatisch bestellt.</li>
            <li>In Capture One mit der Vorgabe „PicSelect Import“ (längste Seite 2000 px) in den Import-Ordner exportieren. Der Server ordnet automatisch zu (<a href="admin.php?a=kg&tab=import&id=<?= $id ?>">Import</a>).</li>
            <li>Fotos prüfen, dann die <b>Galerie freigeben</b> – erst dann sehen die Eltern die Fotos und bekommen die Nachricht.</li>
            <li>Eltern scannen die Karte, tragen sich ein, markieren Lieblingsfotos und bestellen. Erinnerungen gehen automatisch raus.</li>
            <li>Nach Bestellschluss: Bearbeitungsliste kommt in den Austausch-Ordner, fertige Fotos nach „Fertig“ legen. Download-Links gehen automatisch raus (<a href="admin.php?a=kg&tab=orders&id=<?= $id ?>#ablauf">Stand</a>).</li>
          </ol>
          <p class="small muted">Ordner im Austausch: <span class="mono"><?= h(kg_folder($kg)) ?></span></p>
        </div>
        </div>
        <div class="dangerzone">
          <h3>Gefahrenbereich: Kunden löschen</h3>
          <?php $notDl = array_values(array_filter(download_access_rows((int)$id), fn($r) => (int)($r['downloads'] ?? 0) === 0));
            $unpaid = rows("SELECT o.id, o.order_no, o.total_cents, c.first_name, c.last_name FROM orders o LEFT JOIN children c ON c.id = o.child_id WHERE o.kg_id = ? AND o.status = 'offen' ORDER BY o.id", [$id]);
            if ($notDl || $unpaid): ?>
          <div class="flash flash-warn">
            <?php if ($notDl): ?><b>⚠️ <?php $nAll = count(download_access_rows((int)$id)); ?><?= count($notDl) ?> von <?= $nAll ?> <?= $nAll === 1 ? 'Bestellung' : 'Bestellungen' ?> mit Dateien <?= count($notDl) === 1 ? 'wurde' : 'wurden' ?> noch nie heruntergeladen:</b>
            <ul style="margin:4px 0 8px 1.2em;padding:0"><?php foreach ($notDl as $r): ?><li><?= h(child_name($r)) ?> (<?= h((string)$r['order_no']) ?>, <?= $r['expires_at'] ? (strtotime($r['expires_at'] . ' 23:59:59') < time() ? 'Link abgelaufen' : 'Link gültig bis ' . h(date_de($r['expires_at']))) : 'noch kein Link' ?>)</li><?php endforeach; ?></ul>
            <a href="admin.php?a=kg&tab=orders&id=<?= $id ?>#zugaenge">Zu den Download-Zugängen</a> (erneut senden, verlängern)<?php endif; ?>
            <?php if ($unpaid): ?><?= $notDl ? '<br><br>' : '' ?><b>⚠️ <?= n_de(count($unpaid), 'offene, unbezahlte Bestellung', 'offene, unbezahlte Bestellungen') ?> (<?= money(array_sum(array_column($unpaid, 'total_cents'))) ?>):</b>
            <ul style="margin:4px 0 0 1.2em;padding:0"><?php foreach ($unpaid as $u): ?><li><a href="admin.php?a=order&id=<?= (int)$u['id'] ?>"><?= h((string)$u['order_no']) ?></a> · <?= h(child_name($u)) ?> · <?= money((int)$u['total_cents']) ?></li><?php endforeach; ?></ul><?php endif; ?>
          </div>
          <?php endif; ?>
          <p class="small">Löscht alle Karten, Fotos und Bestellungen dieses Kunden endgültig (DSGVO: nach Abschluss empfohlen). Das lässt sich nicht rückgängig machen.</p>
          <form method="post" action="admin.php?a=kg_delete&id=<?= $id ?>" class="row">
            <?= csrf_field() ?>
            <div><input type="text" name="confirm" placeholder="LÖSCHEN eintippen"></div>
            <div class="shrink"><button class="btn danger">Alles löschen</button></div>
          </form>
        </div>
        <?php
    } elseif ($tab === 'groups') {
        $groups = rows('SELECT g.*, (SELECT COUNT(*) FROM children c WHERE c.group_id = g.id AND ' . card_needed_sql('c') . ') AS n, (SELECT COUNT(*) FROM children c2 WHERE c2.group_id = g.id) AS n_all,
            (SELECT COUNT(*) FROM photos p WHERE p.group_id = g.id) AS np FROM groups_ g WHERE kg_id = ? ORDER BY name', [$id]);
        $allGroups = rows('SELECT g.id, g.name, k.name AS kname FROM groups_ g JOIN kindergartens k ON k.id = g.kg_id
            WHERE EXISTS (SELECT 1 FROM packages p WHERE p.group_id = g.id) ORDER BY k.created_at DESC, g.name');
        $tplNames = implode(', ', array_column(packages_for(null), 'name'));
        ?>
        <div class="card">
          <h2 style="margin-top:0">Neue Gruppe</h2>
          <form method="post" action="admin.php?a=group_add&id=<?= $id ?>">
            <?= csrf_field() ?>
            <div class="row">
              <div style="flex:2"><label for="gn">Name</label><input type="text" id="gn" name="name" required placeholder="<?= $kg['kind'] === 'Schule' ? 'z. B. Klasse 2b' : 'z. B. Igelgruppe' ?>"></div>
              <div style="flex:2"><label for="gf">Pakete übernehmen von</label><select id="gf" name="from_group">
                <option value="">Vorlage<?= $tplNames ? ': ' . h($tplNames) : '' ?></option>
                <?php foreach ($allGroups as $ag): ?><option value="<?= $ag['id'] ?>"><?= h($ag['name']) ?> (<?= h($ag['kname']) ?>)</option><?php endforeach; ?>
              </select></div>
              <div class="shrink"><button class="btn">Gruppe anlegen</button></div>
            </div>
          </form>
          <p class="small muted" style="margin-bottom:0">Die Pakete werden in die neue Gruppe kopiert und lassen sich dort einzeln anpassen. Die Vorlage änderst du unter <a href="admin.php?a=products">Vorlagen &amp; Produkte</a>.</p>
        </div>
        <?php if (!$groups): ?><div class="card"><p class="muted" style="margin:0">Dieser Kunde hat noch keine Gruppe. Leg oben die erste an.</p></div><?php endif; ?>
        <?php foreach ($groups as $g):
            $pks = rows('SELECT p.*, (SELECT COUNT(*) FROM children c WHERE c.package_id = p.id AND ' . card_needed_sql('c') . ') AS n_cards FROM packages p WHERE group_id = ? ORDER BY sort, price_cents, id', [$g['id']]);
            $stc = ['frei' => 0, 'fotografiert' => 0, 'eingetragen' => 0, 'bestellt' => 0];
            foreach (rows('SELECT * FROM children WHERE group_id = ?', [$g['id']]) as $cc) {
                $stc[card_status($cc)]++;
            } ?>
        <div class="card" id="g<?= $g['id'] ?>">
          <div class="grphead">
            <form method="post" action="admin.php?a=group_rename" class="row" style="gap:6px;flex:0 1 320px">
              <?= csrf_field() ?><input type="hidden" name="group_id" value="<?= $g['id'] ?>">
              <div><input type="text" name="name" value="<?= h($g['name']) ?>" aria-label="Name der Gruppe" class="grpname"></div>
              <div class="shrink"><button class="btn small ghost" title="Umbenennen">✓</button></div>
            </form>
            <?= progress_html((int)val('SELECT COUNT(*) FROM children c WHERE c.group_id = ? AND ' . SQL_REGISTERED, [$g['id']]), $g['expected'] === null ? null : (int)$g['expected']) ?>
            <span class="small muted"><?= (int)$g['n'] ? n_de((int)$g['n'], 'Karte', 'Karten') . ' · ' . ($stc['eingetragen'] + $stc['bestellt']) . ' eingetragen · ' . $stc['bestellt'] . ' bestellt' : 'noch keine Karten' ?> · <?= n_de((int)$g['np'], 'Gruppenfoto', 'Gruppenfotos') ?></span>
            <span class="grpbtns">
              <a class="btn small" href="admin.php?a=kg&id=<?= $id ?>&tab=cards&g=<?= $g['id'] ?>">QR-Karten dieser Gruppe →</a>
              <?php if (!(int)$g['n_all']): ?><form method="post" action="admin.php?a=group_delete" onsubmit="return confirm('Gruppe samt Paketen entfernen?')"><?= csrf_field() ?><input type="hidden" name="group_id" value="<?= $g['id'] ?>"><button class="btn small ghost danger">Gruppe entfernen</button></form><?php endif; ?>
            </span>
          </div>
          <?php if ($pks): ?>
          <div class="tablewrap"><table>
            <thead><tr><th>Paket</th><th class="right">Wunschfotos</th><th>Inhalt</th><th class="right">Preis</th><th class="right">Datei-Upgrade</th><th class="right">Karten</th><th></th></tr></thead>
            <tbody data-sort="packages">
            <?php foreach ($pks as $pk): ?>
            <tr data-id="<?= $pk['id'] ?>" class="sortitem<?= (int)$pk['active'] ? '' : ' muted' ?>">
              <td class="nowrap"><span class="dragh" title="Ziehen zum Verschieben" aria-hidden="true">⋮⋮</span> <b><?= h($pk['name']) ?></b><?= (int)$pk['active'] ? '' : ' <span class="badge">inaktiv</span>' ?></td>
              <td class="right"><?= (int)$pk['n_photos'] ?></td>
              <td class="small"><?= h(package_contents($pk)) ?></td>
              <td class="right nowrap"><?= money((int)$pk['price_cents']) ?></td>
              <td class="right nowrap"><?= digital_offer($pk) !== null ? money((int)$pk['digital_price_cents']) : '<span class="muted">–</span>' ?></td>
              <td class="right"><?= (int)$pk['n_cards'] ?: '<span class="muted">0</span>' ?></td>
              <td class="right nowrap"><span class="sortbtns"><button type="button" class="btn small ghost mv" data-dir="-1" aria-label="nach oben">↑</button><button type="button" class="btn small ghost mv" data-dir="1" aria-label="nach unten">↓</button></span>
                <a class="btn small ghost" href="admin.php?a=package&id=<?= $pk['id'] ?>">Bearbeiten</a>
                <form method="post" action="admin.php?a=package_dup&id=<?= $pk['id'] ?>" style="display:inline"><?= csrf_field() ?><button class="btn small ghost">Duplizieren</button></form></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
          </table></div>
          <?php else: ?><p class="muted">Diese Gruppe hat noch kein Paket.</p><?php endif; ?>
          <form method="post" action="admin.php?a=package_new" style="margin-top:10px"><?= csrf_field() ?><input type="hidden" name="group_id" value="<?= $g['id'] ?>"><button class="btn small ghost">+ Paket hinzufügen</button></form>
        </div>
        <?php endforeach; ?>
        <?= $groups ? sortable_script() : '' ?>
        <?php if ($groups): ?><p class="small muted">0 Wunschfotos heißt: nur das Gruppenfoto, das Kind wird nicht einzeln fotografiert. Die Zahl der Wunschfotos lässt sich nur ändern, solange es für das Paket keine Karten gibt.</p><?php endif; ?>
        <?php
    } elseif ($tab === 'reg') {
        $code = kg_reg_code($kg);
        $link = base_url() . '/?a=' . $code;
        $isOpen = registration_open($kg);
        $regs = rows('SELECT c.*, g.name AS gname, ' . SQL_PKG_NAME . ' AS pkg_name, pn.name AS pkg_now FROM children c LEFT JOIN groups_ g ON g.id = c.group_id
            LEFT JOIN packages pk ON pk.id = c.reg_package_id LEFT JOIN packages pn ON pn.id = c.package_id
            WHERE c.kg_id = ? AND c.registered_at IS NOT NULL ORDER BY c.registered_at DESC', [$id]);
        $byPkg = rows('SELECT COALESCE(pk.name, CASE WHEN c.no_order = 1 THEN \'Keine Bestellung\' ELSE \'ohne Paket\' END) AS name, COUNT(*) AS n, SUM(CASE WHEN pk.n_photos > 0 OR (pk.id IS NULL AND c.no_order = 0) THEN 1 ELSE 0 END) AS solo
            FROM children c LEFT JOIN packages pk ON pk.id = c.package_id WHERE c.kg_id = ? GROUP BY 1 ORDER BY MIN(pk.sort), MIN(pk.id)', [$id]);
        $nGroups = (int)val('SELECT COUNT(*) FROM groups_ WHERE kg_id = ?', [$id]);
        ?>
        <div class="grid2">
          <div class="card">
            <h2 style="margin-top:0">Online-Fragebogen <?= $isOpen ? '<span class="badge bezahlt">geöffnet</span>' : '<span class="badge">geschlossen</span>' ?></h2>
            <p>Eltern melden ihr Kind vor dem Fototag selbst an: Name, Gruppe, Paket, AGB und Einwilligung. Daraus entstehen Kinderliste, Paket und QR-Karten automatisch.</p>
            <?php if (!$nGroups): ?><div class="flash flash-warn">Lege zuerst die <a href="admin.php?a=kg&tab=children&id=<?= $id ?>">Gruppen</a> an – dann können Eltern die Gruppe auswählen.</div><?php endif; ?>
            <form method="post" action="admin.php?a=kg_reg_save&id=<?= $id ?>">
              <?= csrf_field() ?>
              <label style="font-weight:400"><input type="checkbox" name="reg_open" <?= (int)$kg['reg_open'] ? 'checked' : '' ?>> Anmeldung geöffnet</label>
              <label>Anmeldeschluss (leer = bis du schließt)</label><input type="date" name="reg_deadline" value="<?= h($kg['reg_deadline']) ?>">
              <div class="actions"><button class="btn">Speichern</button></div>
            </form>
            <p class="small muted" style="margin-top:12px">AGB und Einwilligungstext änderst du unter <a href="admin.php?a=settings">Einstellungen</a>, die Pakete unter <a href="admin.php?a=products">Pakete &amp; Preise</a>.</p>
          </div>
          <div class="card">
            <h2 style="margin-top:0">Link für die Eltern</h2>
            <div class="linkbox"><a href="<?= h($link) ?>" target="_blank"><?= h($link) ?></a></div>
            <div style="display:flex;gap:16px;align-items:center;margin-top:12px;flex-wrap:wrap">
              <div id="regqr" style="width:130px;background:#fff;padding:6px;border-radius:4px"></div>
              <div style="flex:1;min-width:180px">
                <p class="small muted" style="margin-top:0">Jedes Kind bekommt einen Elternzettel mit nach Hause. Die Eltern scannen den QR-Code und melden ihr Kind selbst an, auch in ihrer Sprache. Den Link kann der Kindergarten zusätzlich per Mail oder Eltern-App verschicken.</p>
                <a class="btn ghost" target="_blank" href="admin.php?a=reg_poster&id=<?= $id ?>&slips=1">Elternzettel zum Mitgeben (A5)</a><?= pdf_btn('admin.php?a=reg_poster&id=' . $id . '&slips=1') ?>
                <a class="btn ghost" target="_blank" href="admin.php?a=reg_poster&id=<?= $id ?>">Aushang A4</a>
              </div>
            </div>
            <script src="assets/qrcode.js"></script>
            <script>(function(){ var q = qrcode(0, 'M'); q.addData(<?= json_encode($link) ?>); q.make(); document.getElementById('regqr').innerHTML = q.createSvgTag({cellSize: 4, margin: 0, scalable: true}); })();</script>
          </div>
        </div>
        <div class="card">
          <h2 style="margin-top:0">Stand</h2>
          <?php $rp = reg_progress($kg); ?>
          <p><?= progress_html($rp['n'], $rp['expected']) ?> <a class="small" href="admin.php?a=kg&id=<?= $id ?>#stand">Anzahl eintragen</a> · <a class="small" target="_blank" href="admin.php?a=print_compare&id=<?= $id ?>">Abgleichsliste drucken</a></p>
          <div class="stats">
            <?php foreach ($byPkg as $b): ?><div class="stat"><span class="muted small"><?= h($b['name']) ?></span><b><?= (int)$b['n'] ?></b></div><?php endforeach; ?>
            <div class="stat"><span class="muted small">einzeln zu fotografieren</span><b><?= (int)array_sum(array_column($byPkg, 'solo')) ?></b></div>
          </div>
          <p class="small muted">Zählt alle Kinder dieses Kindergartens, auch die von dir eingetragenen.</p>
        </div>
        <div class="card">
          <h2 style="margin-top:0">Online-Anmeldungen (<?= count($regs) ?>)</h2>
          <?php if (!$regs): ?><p class="muted">Noch keine Anmeldungen.</p><?php else: ?>
          <div class="tablewrap"><table>
            <tr><th>Kind</th><th>Gruppe</th><th>Paket</th><th>Elternteil</th><th>Kontakt</th><th>Angemeldet</th></tr>
            <?php foreach ($regs as $r): ?>
            <tr>
              <td><a href="admin.php?a=child&id=<?= $r['id'] ?>"><?= h(child_name($r)) ?></a></td>
              <td><?= h($r['gname']) ?></td>
              <td><?= ($r['pkg_name'] !== null ? h($r['pkg_name']) : '<span class="muted">ohne Paket</span>') ?><?= $r['pkg_now'] !== null && $r['pkg_now'] !== $r['pkg_name'] ? '<br><span class="small muted">jetzt: ' . h($r['pkg_now']) . '</span>' : '' ?></td>
              <td><?= h($r['parent_name']) ?><?= !empty($r['lang']) && $r['lang'] !== 'de' && isset(LANGS[$r['lang']]) ? ' <span class="badge" title="Sprache der Eltern">' . h(LANGS[$r['lang']][1]) . '</span>' : '' ?></td>
              <td class="small"><?= h($r['parent_email']) ?><?= $r['parent_email'] && $r['parent_phone'] ? '<br>' : '' ?><?= h($r['parent_phone']) ?></td>
              <td class="small nowrap"><?= h(date('d.m. H:i', strtotime($r['registered_at'] . ' UTC'))) ?></td>
            </tr>
            <?php endforeach; ?>
          </table></div>
          <?php endif; ?>
        </div>
        <?php
    } elseif ($tab === 'children') {
        $groups = rows('SELECT g.*, (SELECT COUNT(*) FROM children c WHERE c.group_id = g.id AND ' . card_needed_sql('c') . ') AS n,
            (SELECT COUNT(*) FROM photos p WHERE p.group_id = g.id) AS np FROM groups_ g WHERE kg_id = ? ORDER BY name', [$id]);
        $children = rows('SELECT c.*, g.name AS gname, ' . SQL_PKG_NAME . ' AS pkg_name,
            (SELECT COUNT(*) FROM orders o JOIN order_items i ON i.order_id = o.id WHERE o.child_id = c.id AND o.status <> \'storniert\' AND i.kind = \'package\') AS pkg_ordered,
            (SELECT COUNT(*) FROM photos p WHERE p.child_id = c.id) AS np,
            (SELECT COUNT(*) FROM orders o WHERE o.child_id = c.id AND o.status <> \'storniert\') AS no
            FROM children c LEFT JOIN groups_ g ON g.id = c.group_id LEFT JOIN packages pk ON pk.id = c.package_id WHERE c.kg_id = ? ORDER BY g.name, c.last_name, c.first_name, c.id', [$id]);
        ?>
        <div class="grid2">
          <div class="card">
            <h2 style="margin-top:0">Kinder aus Liste anlegen</h2>
            <form method="post" action="admin.php?a=children_add&id=<?= $id ?>">
              <?= csrf_field() ?>
              <p class="small muted">Für Karten mit Namen (Papier-Fragebögen). Eine Zeile pro Kind: <span class="mono">Gruppe;Vorname;Nachname;Paket</span> – direkt aus Excel kopieren geht auch (Tabulator). Neue Gruppen werden mit den Vorlage-Paketen angelegt. Beim Paket reicht ein eindeutiger Teil des Namens („Premium“); ohne Paket wählen die Eltern später in der Galerie.</p>
              <textarea name="csv" placeholder="Bärengruppe;Anna;Huber;Premium&#10;Bärengruppe;Max;Mayr;Standard&#10;Mäusegruppe;Lena;Berger;Gruppenbild"></textarea>
              <div class="actions"><button class="btn">Kinder anlegen</button></div>
            </form>
          </div>
          <div class="card">
            <h2 style="margin-top:0">Gruppen</h2>
            <?php if ($groups): ?><table>
              <tr><th>Gruppe</th><th class="right">Karten</th><th class="right">Gruppenfotos</th></tr>
              <?php foreach ($groups as $g): ?><tr><td><?= h($g['name']) ?></td><td class="right"><?= (int)$g['n'] ?></td><td class="right"><?= (int)$g['np'] ?></td></tr><?php endforeach; ?>
            </table><?php else: ?><p class="muted">Noch keine Gruppe.</p><?php endif; ?>
            <p class="small muted">Gruppen und Pakete verwaltest du unter <a href="admin.php?a=kg&tab=groups&id=<?= $id ?>">Gruppen &amp; Pakete</a>, Karten ohne Namen unter <a href="admin.php?a=kg&tab=cards&id=<?= $id ?>">QR-Karten</a>.</p>
          </div>
        </div>
        <div class="card">
          <h2 style="margin-top:0">Kinder und Karten (<?= count($children) ?>)</h2>
          <?php $kgGroups = rows('SELECT id, name FROM groups_ WHERE kg_id = ? ORDER BY name', [$id]); ?>
          <p class="small muted" style="margin-top:0">Falsch angemeldet? Gruppe direkt in der Liste ändern. Das Paket wird auf das gleichnamige Paket der neuen Gruppe umgestellt.</p>
          <div class="tablewrap"><table>
            <tr><th>Kind</th><th>Gruppe</th><th>Code</th><th>Paket</th><th class="right">Fotos</th><th class="right">Bestellungen</th></tr>
            <?php foreach ($children as $c): ?>
            <tr>
              <td><a href="admin.php?a=child&id=<?= $c['id'] ?>"><?= card_unclaimed($c) ? '<span class="muted">noch nicht eingetragen</span>' : h(child_name($c)) ?></a><?= $c['registered_at'] ? ' <span class="badge" title="über den Online-Fragebogen angemeldet">Fragebogen</span>' : ($c['card_type'] === 'named' ? ' <span class="badge" title="Karte mit Namen">mit Namen</span>' : '') ?><?= !empty($c['revoked_at']) ? ' <span class="badge offen" title="Einwilligung von den Eltern widerrufen">widerrufen</span>' : '' ?></td>
              <td><form method="post" action="admin.php?a=child_group&id=<?= $c['id'] ?>" style="margin:0"><?= csrf_field() ?><input type="hidden" name="back" value="list">
                <select name="group_id" onchange="this.form.submit()" aria-label="Gruppe" style="min-width:110px"><option value="">–</option><?php foreach ($kgGroups as $g): ?><option value="<?= $g['id'] ?>" <?= (int)$c['group_id'] === (int)$g['id'] ? 'selected' : '' ?>><?= h($g['name']) ?></option><?php endforeach; ?></select></form></td>
              <td class="mono"><?= fmt_code($c['code']) ?> <a href="index.php?p=preview&child=<?= $c['id'] ?>" target="_blank" title="Eltern-Ansicht ohne Code" style="text-decoration:none">↗</a></td>
              <td><?= $c['pkg_name'] ? h($c['pkg_name']) . ((int)$c['pkg_ordered'] ? ' <span class="badge bezahlt">bestellt</span>' : ' <span class="badge offen">gewählt</span>') : '<span class="muted">–</span>' ?></td>
              <td class="right"><?= (int)$c['np'] ?: '<span class="muted">0</span>' ?></td>
              <td class="right"><?= (int)$c['no'] ?: '' ?></td>
            </tr>
            <?php endforeach; ?>
          </table></div>
        </div>
        <?php
    } elseif ($tab === 'cards') {
        $groups = rows('SELECT * FROM groups_ WHERE kg_id = ? ORDER BY name', [$id]);
        $cfg = kg_card_cfg($kg);
        if (!$groups) {
            echo '<div class="card"><h2 style="margin-top:0">Noch keine Gruppe</h2><p>Karten werden je Gruppe erzeugt. Leg zuerst eine Gruppe mit ihren Paketen an.</p><a class="btn" href="admin.php?a=kg&tab=groups&id=' . $id . '">Zu Gruppen &amp; Pakete</a></div>';
        } else {
            $sel = (int)($_GET['g'] ?? 0);
            if (!in_array($sel, array_map('intval', array_column($groups, 'id')), true)) {
                $sel = (int)$groups[0]['id'];
            }
            $G = null;
            foreach ($groups as $g) {
                if ((int)$g['id'] === $sel) {
                    $G = $g;
                }
            }
            $anonCount = fn(int $gid, ?int $pk = null) => (int)val("SELECT COUNT(*) FROM children WHERE group_id = ? AND card_type = 'anon'" . ($pk ? ' AND package_id = ' . $pk : ''), [$gid]);
            $pks = packages_for($sel);
            $named = (int)val("SELECT COUNT(*) FROM children c WHERE c.group_id = ? AND c.card_type = 'named' AND " . card_needed_sql('c'), [$sel]);
            ?>
            <div class="card">
              <div class="step">Schritt 1 · Gruppe wählen</div>
              <div class="gchips">
                <?php foreach ($groups as $g): $n = $anonCount((int)$g['id']); ?>
                <a href="admin.php?a=kg&id=<?= $id ?>&tab=cards&g=<?= $g['id'] ?>" aria-current="<?= (int)$g['id'] === $sel ? 'true' : 'false' ?>"><b><?= h($g['name']) ?></b><span><?= $n ? n_de((int)$n, 'Karte', 'Karten') . ' erstellt' : 'noch keine Karten' ?></span></a>
                <?php endforeach; ?>
              </div>
            </div>
            <div class="card">
              <div class="step">Schritt 2 · Karten erzeugen</div>
              <h2 style="margin-top:0"><?= h($kg['name']) ?> <span class="muted">›</span> <?= h($G['name']) ?></h2>
              <?php if (!$pks): ?><p class="muted">Diese Gruppe hat noch kein aktives Paket. <a href="admin.php?a=kg&tab=groups&id=<?= $id ?>#g<?= $sel ?>">Pakete festlegen</a></p>
              <?php else: ?>
              <form method="post" action="admin.php?a=cards_create&id=<?= $id ?>">
                <?= csrf_field() ?><input type="hidden" name="group_id" value="<?= $sel ?>">
                <div class="tablewrap"><table>
                  <tr><th>Paket</th><th class="right">Preis</th><th class="right">schon erstellt</th><th>davon</th><th class="right">neu erzeugen</th></tr>
                  <?php $free = (int)val("SELECT COUNT(*) FROM children WHERE group_id = ? AND card_type = 'anon' AND package_id IS NULL AND no_order = 0", [$sel]);
                      $exp = $G['expected'] === null ? null : (int)$G['expected'];
                      $regd = (int)val('SELECT COUNT(*) FROM children c WHERE c.group_id = ? AND ' . SQL_REGISTERED, [$sel]);
                      $sugg = $exp !== null ? max(0, $exp - $regd - $free) : 0; ?>
                  <tr>
                    <td><b>Ohne Paket</b><br><span class="small muted">je Kind eine Karte – das Paket wählen die Eltern beim Eintragen, oder du weist es beim Kind zu<?= $exp !== null ? ' · ' . $exp . ' Kinder laut Kindergarten, ' . $regd . ' schon angemeldet' : '' ?></span></td>
                    <td class="right muted">–</td><td class="right"><b><?= $free ?></b></td><td></td>
                    <td class="right"><input type="number" name="n[0]" min="0" max="200" value="<?= $sugg ?>" class="geninput" aria-label="Anzahl Karten ohne Paket"></td>
                  </tr>
                  <?php foreach ($pks as $pk):
                      $list = rows("SELECT * FROM children WHERE group_id = ? AND card_type = 'anon' AND package_id = ?", [$sel, $pk['id']]);
                      $stc = [];
                      foreach ($list as $cc) {
                          $stc[card_status($cc)] = ($stc[card_status($cc)] ?? 0) + 1;
                      } ?>
                  <tr>
                    <td><b><?= h($pk['name']) ?></b><?= (int)$pk['n_photos'] === 0 ? '<br><span class="small muted">wird nur ausgeteilt, nicht fotografiert</span>' : '' ?></td>
                    <td class="right nowrap"><?= money((int)$pk['price_cents']) ?></td>
                    <td class="right"><b><?= count($list) ?></b></td>
                    <td><?php foreach (['frei', 'fotografiert', 'eingetragen', 'bestellt'] as $sk): if (!empty($stc[$sk])): ?><span class="badge st-<?= $sk ?>"><?= $stc[$sk] ?> <?= $sk ?></span> <?php endif; endforeach; ?><?= $list ? '' : '<span class="muted">–</span>' ?></td>
                    <td class="right"><input type="number" name="n[<?= $pk['id'] ?>]" min="0" max="200" value="<?= $list || $G['expected'] !== null ? 0 : ((int)$pk['n_photos'] === 0 ? 3 : ((int)$pk['n_photos'] === 1 ? 12 : 8)) ?>" class="geninput" aria-label="Anzahl <?= h($pk['name']) ?>"></td>
                  </tr>
                  <?php endforeach; ?>
                </table></div>
                <p class="small muted">Jede Karte bekommt einen eigenen Code. Paket und Gruppe stecken im Code, der Name kommt erst dazu, wenn sich die Eltern eintragen. Ein paar Karten Reserve einplanen: nicht verwendete verfallen einfach.<?= $named ? ' In dieser Gruppe gibt es außerdem ' . $named . ($named === 1 ? ' Karte' : ' Karten') . ' mit Namen.' : '' ?></p>
                <div class="actions"><button class="btn">Karten erzeugen</button>
                  <a class="btn ghost" target="_blank" href="admin.php?a=cards&id=<?= $id ?>&preview=<?= $sel ?>">Vorschau</a></div>
              </form>
              <?php endif; ?>
            </div>
            <?php $batches = rows('SELECT b.*, g.name AS gname FROM card_batches b LEFT JOIN groups_ g ON g.id = b.group_id WHERE b.kg_id = ? ORDER BY b.id DESC', [$id]); ?>
            <div class="card" id="batches">
              <h2 style="margin-top:0">Bisher erzeugt</h2>
              <?php if (!$batches): ?><p class="muted" style="margin:0">Für diesen Kunden wurden noch keine Karten erzeugt.</p><?php else: ?>
              <div class="tablewrap"><table>
                <tr><th>Wann</th><th>Gruppe</th><th>Karten</th><th class="right">Anzahl</th><th></th></tr>
                <?php foreach ($batches as $b): ?>
                <tr<?= (int)($_GET['batch'] ?? 0) === (int)$b['id'] ? ' class="cur"' : '' ?>>
                  <td class="nowrap small"><?= h(date('d.m.Y H:i', strtotime($b['created_at'] . ' UTC'))) ?></td>
                  <td><?= h($b['gname'] ?? '–') ?></td><td class="small"><?= h($b['summary']) ?></td><td class="right"><?= (int)$b['n'] ?></td>
                  <td class="right"><a class="btn small<?= (int)($_GET['batch'] ?? 0) === (int)$b['id'] ? '' : ' ghost' ?>" target="_blank" href="admin.php?a=cards&id=<?= $id ?>&batch=<?= $b['id'] ?>">Druckbogen</a> <a class="btn small ghost" href="<?= h(pdf_href('admin.php?a=cards&id=' . $id . '&batch=' . $b['id'])) ?>">PDF</a></td>
                </tr>
                <?php endforeach; ?>
              </table></div>
              <?php endif; ?>
            </div>
            <div class="grid2">
              <div class="card" id="text">
                <h2 style="margin-top:0">Text auf der Karte</h2>
                <form method="post" action="admin.php?a=card_cfg_save&id=<?= $id ?>">
                  <?= csrf_field() ?><input type="hidden" name="g" value="<?= $sel ?>">
                  <label>Kopfzeile</label><input type="text" name="studio" value="<?= h($cfg['studio']) ?>">
                  <label>Hinweistext</label><input type="text" name="intro" value="<?= h($cfg['intro']) ?>">
                  <div class="row">
                    <div><label>Adresse der Seite</label><input type="text" name="addr" value="<?= h($cfg['addr']) ?>"></div>
                    <div><label>Bestellschluss</label><input type="date" name="deadline" value="<?= h($kg['order_deadline']) ?>"></div>
                  </div>
                  <label>Zahlungshinweis</label><input type="text" name="pay" value="<?= h($cfg['pay']) ?>">
                  <label>Zusatzzeile (frei)</label><input type="text" name="extra" value="<?= h($cfg['extra']) ?>" placeholder="z. B. Abholung ab 1.12.">
                  <label>Format</label><select name="size"><option value="a6" <?= $cfg['size'] === 'a6' ? 'selected' : '' ?>>A6 – 4 Karten pro A4</option><option value="a7" <?= $cfg['size'] === 'a7' ? 'selected' : '' ?>>A7 – 8 Karten pro A4</option></select>
                  <label style="font-weight:400"><input type="checkbox" name="show_kg" <?= $cfg['show_kg'] ? 'checked' : '' ?>> Name des Kunden zeigen</label>
                  <label style="font-weight:400"><input type="checkbox" name="name_line" <?= $cfg['name_line'] ? 'checked' : '' ?>> Zeile „Name:“ zum Beschriften am Fototag</label>
                  <p class="small muted">Gilt für alle Karten dieses Kunden. Ein leeres Feld lässt die Zeile weg. Der Zahlungshinweis steht auch in der Galerie und im Warenkorb.</p>
                  <div class="actions"><button class="btn">Speichern</button><a class="btn ghost" target="_blank" href="admin.php?a=cards&id=<?= $id ?>&preview=<?= $sel ?>">Vorschau</a></div>
                </form>
              </div>
              <div class="card">
                <h2 style="margin-top:0">Weitere Karten und Listen</h2>
                <p><b>Karten mit Namen</b> (aus Namensliste oder Online-Fragebogen): Die Eltern müssen sich nicht mehr eintragen.</p>
                <div class="actions" style="margin-top:0">
                  <a class="btn ghost" target="_blank" href="admin.php?a=cards&id=<?= $id ?>&named=1&group=<?= $sel ?>">Namenskarten <?= h($G['name']) ?></a>
                  <a class="btn ghost" target="_blank" href="admin.php?a=cards&id=<?= $id ?>&named=1">Alle Namenskarten</a>
                </div>
                <p style="margin-top:14px"><b>Sonderkarten:</b> Gruppenkarte vor dem Gruppenfoto fotografieren; nach der Pause-Karte werden Bilder nicht zugeordnet.</p>
                <div class="actions" style="margin-top:0">
                  <a class="btn ghost" target="_blank" href="admin.php?a=cards&id=<?= $id ?>&special=1">Gruppen- und Pause-Karten</a><?= pdf_btn('admin.php?a=cards&id=' . $id . '&special=1') ?>
                  <a class="btn ghost" target="_blank" href="admin.php?a=print_shoot&id=<?= $id ?>">Shooting-Liste mit QR-Karten je Kind</a><?= pdf_btn('admin.php?a=print_shoot&id=' . $id) ?>
                </div>
                <p class="small muted">QR-Adresse: <span class="mono"><?= h(base_url()) ?>/?c=…</span> – falls falsch, unter <a href="admin.php?a=settings">Einstellungen</a> korrigieren, <b>bevor</b> du druckst.</p>
              </div>
            </div>
            <?php
            $list = rows("SELECT * FROM children WHERE group_id = ? AND card_type = 'anon' ORDER BY id DESC LIMIT 30", [$sel]);
            if ($list): ?>
            <div class="card">
              <h2 style="margin-top:0">Karten · <?= h($G['name']) ?> <span class="muted small">(neueste <?= count($list) ?>)</span></h2>
              <div class="tablewrap"><table>
                <tr><th>Code</th><th>Paket</th><th>Status</th><th>Kind</th></tr>
                <?php foreach ($list as $cc): $cs = card_status($cc); $pkn = val('SELECT name FROM packages WHERE id = ?', [$cc['package_id']]); ?>
                <tr><td class="mono nowrap"><a href="admin.php?a=child&id=<?= $cc['id'] ?>"><?= fmt_code($cc['code']) ?></a></td><td><?= h((string)$pkn) ?></td>
                  <td><span class="badge st-<?= $cs ?>"><?= $cs ?></span></td><td><?= card_unclaimed($cc) ? '<span class="muted">–</span>' : h(child_name($cc)) ?></td></tr>
                <?php endforeach; ?>
              </table></div>
            </div>
            <?php endif;
        }
    } elseif ($tab === 'import') {
        $children = rows('SELECT c.id, c.code, c.first_name, c.last_name, c.package_id, c.no_order, g.name AS gname, pk.n_photos AS pkg_photos FROM children c LEFT JOIN groups_ g ON g.id = c.group_id LEFT JOIN packages pk ON pk.id = c.package_id WHERE c.kg_id = ?', [$id]);
        $groups = rows('SELECT id, code, name FROM groups_ WHERE kg_id = ?', [$id]);
        $map = ['children' => [], 'groups' => []];
        foreach ($children as $c) {
            $map['children'][$c['code']] = ['id' => (int)$c['id'], 'name' => child_name($c), 'group' => $c['gname'],
                'nosolo' => ($c['pkg_photos'] !== null && (int)$c['pkg_photos'] === 0) || (!$c['package_id'] && (int)$c['no_order'])]; // nur Gruppenfoto bzw. keine Bestellung → keine Einzelfotos erwartet
        }
        foreach ($groups as $g) {
            $map['groups'][$g['code']] = ['id' => (int)$g['id'], 'name' => $g['name']];
        }
        $foreign = [];
        foreach (rows('SELECT c.code, k.name FROM children c JOIN kindergartens k ON k.id = c.kg_id WHERE c.kg_id <> ?', [$id]) as $r) {
            $foreign[$r['code']] = $r['name'];
        }
        ?>
        <?php
        $jobs = rows("SELECT DISTINCT j.* FROM import_jobs j JOIN import_files f ON f.job_id = j.id
            LEFT JOIN children c ON f.target = 'child:' || c.id OR f.target LIKE 'child:' || c.id || '+%' LEFT JOIN groups_ g ON f.target = 'group:' || g.id
            WHERE c.kg_id = ? OR g.kg_id = ? ORDER BY j.id DESC LIMIT 20", [$id, $id]);
        $pending = rows("SELECT * FROM import_jobs WHERE status IN ('neu', 'analyse', 'pruefen', 'freigegeben', 'uebernahme') ORDER BY id DESC");
        ?>
        <div class="card">
          <h2 style="margin-top:0">Import am Server</h2>
          <p>Exportiere aus Capture One mit der Vorgabe „PicSelect Import“ in den Syncthing-Ordner <b>PicSelect Import</b>, je Fototag ein Unterordner. Sobald der Ordner fertig übertragen ist, sucht der Server die QR-Karten und ordnet die Fotos zu. Eindeutige Importe gehen automatisch online, bei Unklarheiten bekommst du unter <a href="admin.php?a=imports">Import</a> eine Prüfliste.</p>
          <?php if (SYNC_IMPORT === '' || !is_dir(SYNC_IMPORT)): ?><div class="flash flash-warn">Der Import-Ordner ist auf diesem Server nicht eingerichtet. Nutze den Import im Browser unten.</div><?php endif; ?>
          <?php if ($pending): ?><p><b>Laufend oder zu prüfen:</b> <?php foreach ($pending as $j): ?><a class="badge <?= $j['status'] === 'pruefen' ? 'offen' : '' ?>" href="admin.php?a=import_job&id=<?= $j['id'] ?>"><?= h($j['folder']) ?> · <?= h(IMPORT_STATUS[$j['status']] ?? $j['status']) ?></a> <?php endforeach; ?></p><?php endif; ?>
          <?php if ($jobs): ?>
          <div class="tablewrap"><table>
            <tr><th>Ordner</th><th>Status</th><th class="right">Bilder</th><th class="right">Karten</th><th class="right">zugeordnet</th><th>Stand</th></tr>
            <?php foreach ($jobs as $j): ?>
            <tr><td><a href="admin.php?a=import_job&id=<?= $j['id'] ?>"><?= h($j['folder']) ?></a></td><td><?= import_status_badge($j) ?></td>
              <td class="right"><?= (int)$j['n_files'] ?></td><td class="right"><?= (int)$j['n_cards'] ?></td><td class="right"><?= (int)$j['n_assigned'] ?></td>
              <td class="small nowrap"><?= h(date('d.m. H:i', strtotime($j['updated_at'] . ' UTC'))) ?></td></tr>
            <?php endforeach; ?>
          </table></div>
          <?php elseif (!$pending): ?><p class="muted" style="margin:0">Für diesen Kunden wurde noch nichts importiert.</p><?php endif; ?>
        </div>
        <details class="card">
          <summary><b>Import im Browser</b> (ohne Syncthing, z. B. unterwegs)</summary>
          <p>Wähle den Ordner mit den exportierten JPGs. Die Bilder werden <b>in deinem Browser</b> nach QR-Karten durchsucht, verkleinert (2000 px) und erst nach deiner Kontrolle hochgeladen.</p>
          <div class="row">
            <div><label>Ordner</label><input type="file" id="files" webkitdirectory directory multiple></div>
            <div class="shrink"><label>Sortierung</label><select id="sort"><option value="name">Dateiname</option><option value="date">Änderungsdatum</option></select></div>
            <div class="shrink"><label>&nbsp;</label><button class="btn ghost" type="button" id="pickFiles">Einzelne Dateien…</button></div>
          </div>
          <input type="file" id="files2" multiple accept="image/jpeg" style="display:none">
          <div class="dropzone" id="impDrop"><b>Ordner aus dem Finder hierher ziehen</b><br>oder oben „Ordner“ wählen und im Dialog auf „Hochladen“ klicken</div>
          <p class="small muted">Tipp: Chrome oder Safari aktuell verwenden. Bei 500 Bildern dauert die Erkennung ein paar Minuten.</p>
          <div id="status" style="margin-top:12px"></div>
          <div class="progress" id="prog" style="display:none;margin-top:8px"><div></div></div>
        </details>
        <div id="segments"></div>
        <div class="card" id="uploadBox" style="display:none">
          <div id="summary"></div>
          <div class="actions"><button class="btn" id="uploadBtn">Zugeordnete Fotos hochladen</button></div>
        </div>
        <script>
        window.KF = {
          kgId: <?= $id ?>, csrf: <?= json_encode(csrf_token()) ?>,
          map: <?= json_encode($map, JSON_UNESCAPED_UNICODE) ?>,
          foreign: <?= json_encode($foreign, JSON_UNESCAPED_UNICODE) ?>,
          targets: <?= json_encode(target_options($id)) ?>
        };
        </script>
        <script src="assets/jsQR.js"></script>
        <script src="assets/dropdir.js?v=1"></script>
        <script src="assets/import.js?v=8"></script>
        <?php
    } elseif ($tab === 'photos') {
        $groups = rows('SELECT * FROM groups_ WHERE kg_id = ? ORDER BY name', [$id]);
        $children = rows('SELECT c.*, g.name AS gname FROM children c LEFT JOIN groups_ g ON g.id = c.group_id WHERE c.kg_id = ? ORDER BY g.name, c.last_name, c.first_name, c.id', [$id]);
        $back = 'admin.php?a=kg&tab=photos&id=' . $id;
        echo '<p class="muted">Klick auf ein Kind, um Fotos zu verschieben, auszublenden oder zu löschen.</p>';
        foreach ($groups as $g) {
            $ps = rows('SELECT * FROM photos WHERE group_id = ? ORDER BY sort, id', [$g['id']]);
            echo '<div class="card"><h3 style="margin-top:0">Gruppenfotos ' . h($g['name']) . ' <span class="muted small">(' . count($ps) . ')</span></h3>';
            photo_grid($ps, $id, $back);
            echo '</div>';
        }
        echo '<div class="card"><table><tr><th>Kind</th><th>Gruppe</th><th>Fotos</th></tr>';
        foreach ($children as $c) {
            $ps = rows('SELECT * FROM photos WHERE child_id = ? ORDER BY sort, id LIMIT 8', [$c['id']]);
            $n = (int)val('SELECT COUNT(*) FROM photos WHERE child_id = ?', [$c['id']]);
            echo '<tr><td class="nowrap"><a href="admin.php?a=child&id=' . $c['id'] . '">' . h(child_name($c)) . '</a><br><span class="small muted">' . $n . ' Fotos</span></td><td>' . h($c['gname']) . '</td><td><div style="display:flex;gap:4px;flex-wrap:wrap">';
            foreach ($ps as $p) {
                echo '<img src="img.php?id=' . $p['id'] . '&s=a" style="height:70px;border-radius:4px' . ($p['hidden'] ? ';opacity:.35' : '') . '" loading="lazy">';
            }
            if (!$n) {
                echo '<span class="badge offen">keine Fotos</span>';
            }
            echo '</div></td></tr>';
        }
        echo '</table></div>';
    } elseif ($tab === 'orders') {
        $filter = $_GET['st'] ?? '';
        $params = [$id];
        $where = 'o.kg_id = ?';
        if (isset(ORDER_STATUS[$filter])) {
            $where .= ' AND o.status = ?';
            $params[] = $filter;
        }
        $orders = rows("SELECT o.*, c.first_name, c.last_name, c.code, g.name AS gname,
            (SELECT SUM(qty) FROM order_items i WHERE i.order_id = o.id AND i.kind = 'extra') AS n_items,
            (SELECT group_concat(i.product_name, ', ') FROM order_items i WHERE i.order_id = o.id AND i.kind = 'package') AS pkg_name
            FROM orders o LEFT JOIN children c ON c.id = o.child_id LEFT JOIN groups_ g ON g.id = c.group_id
            WHERE $where ORDER BY o.created_at DESC", $params);
        $sum = rows("SELECT i.product_name, SUM(i.qty) AS n, SUM(i.qty * i.unit_cents) AS cents FROM order_items i JOIN orders o ON o.id = i.order_id
            WHERE o.kg_id = ? AND o.status <> 'storniert' AND i.kind NOT IN ('pkg_photo', 'digital') GROUP BY i.kind, i.product_name ORDER BY i.kind DESC, n DESC", [$id]);
        $lab = [];
        foreach (lab_rows($id, ['offen', 'bezahlt', 'in_produktion', 'ausgeliefert']) as $lr) {
            $lab[$lr['code']] = ($lab[$lr['code']] ?? 0) + $lr['n'];
        }
        ksort($lab);
        $nEdit = count(ordered_photos($id));
        $back = 'admin.php?a=kg&tab=orders&id=' . $id . ($filter ? '&st=' . urlencode($filter) : '');
        ob_start(); // Bestellliste soll oben stehen (häufigste Aufgabe: bezahlt markieren) – Rest wird darunter ausgegeben
        ?>
        <div class="grid2">
          <div class="card">
            <h2 style="margin-top:0">Drucken &amp; Exportieren</h2>
            <div class="actions" style="margin-top:0">
              <a class="btn" href="admin.php?a=positions&id=<?= $id ?>">Bestellpositionen</a>
              <a class="btn ghost" href="admin.php?a=positions&id=<?= $id ?>&view=foto">Je Foto: Bearbeiten (<?= $nEdit ?>)</a>
              <a class="btn ghost" href="admin.php?a=positions&id=<?= $id ?>&view=produkt">Je Produkt: Zuschnitt</a>
              <a class="btn ghost" href="admin.php?a=export_lab&id=<?= $id ?>">Stückliste (CSV)</a>
              <a class="btn ghost" target="_blank" href="admin.php?a=print_orders&id=<?= $id ?>&mode=list">Kassaliste je Gruppe</a>
              <a class="btn ghost" target="_blank" href="admin.php?a=print_orders&id=<?= $id ?>&mode=slips">Kuvert-Zettel</a>
              <a class="btn ghost" href="admin.php?a=handover&id=<?= $id ?>">Übergabe (Handy, QR scannen)</a>
            </div>
            <p class="small muted">Beim Bestellschluss liegen diese Listen auch im Austausch-Ordner (Bearbeitung/<?= h(kg_folder($kg)) ?>): <span class="mono">bearbeitung.csv</span> = alle ausgewählten Fotos, <span class="mono">stueckliste.csv</span> = welches Foto in welchem Format wie oft, <span class="mono">zuschnitt.csv</span> = welche Fotos je Produkt zuzuschneiden sind. Paket-Inhalte sind aufgelöst.</p>
          </div>
          <div class="card">
            <h2 style="margin-top:0">Pakete &amp; Einzelabzüge</h2>
            <?php if ($sum): ?><table><?php foreach ($sum as $s): ?><tr><td><?= h($s['product_name']) ?></td><td class="right"><?= (int)$s['n'] ?>×</td><td class="right"><?= money((int)$s['cents']) ?></td></tr><?php endforeach; ?></table>
            <h3>Stückzahlen</h3>
            <p class="small"><?php foreach ($lab as $lc => $ln): ?><span class="badge" style="margin:0 4px 4px 0"><?= (int)$ln ?>× <?= h($lc) ?></span><?php endforeach; ?></p>
            <?php else: ?><p class="muted">Noch keine Bestellungen.</p><?php endif; ?>
          </div>
        </div>
        <?php
        $fs = finals_status($id);
        $nDeliv = 0;
        $nDelivSent = 0;
        $nDigital = 0;
        $nUnpaid = 0;
        foreach (rows("SELECT o.id, o.status, d.sent_at, d.id AS did FROM orders o LEFT JOIN deliveries d ON d.order_id = o.id WHERE o.kg_id = ? AND o.status <> 'storniert'", [$id]) as $od) {
            if (order_digital_photos((int)$od['id'])) {
                $nDigital++;
                $nUnpaid += $od['status'] === 'offen' ? 1 : 0;
                $nDeliv += $od['did'] ? 1 : 0;
                $nDelivSent += $od['sent_at'] ? 1 : 0;
            }
        }
        $hasEx = exchange_dir('Fertig', null, false) !== null;
        $runBtn = fn(string $step, string $label, bool $primary = false) => '<form method="post" action="admin.php?a=kg_run&id=' . $id . '" style="display:inline">' . csrf_field() .
            '<input type="hidden" name="step" value="' . $step . '"><button class="btn small' . ($primary ? '' : ' ghost') . '">' . h($label) . '</button></form>';
        ?>
        <div class="card" id="ablauf">
          <h2 style="margin-top:0">Nach dem Bestellschluss</h2>
          <?php if (!$hasEx): ?><div class="flash flash-warn">Der Austausch-Ordner (Syncthing) ist nicht eingerichtet. Geht auch ohne: Bearbeitungspaket als ZIP herunterladen (Schritt 2), bearbeitete Bilder im Browser hochladen, Labor-Ausgabe als ZIP.</div><?php endif; ?>
          <div class="tablewrap"><table class="flow">
            <tr><td>1</td><td><b>Bestellschluss</b><br><span class="small muted"><?= $kg['order_deadline'] ? date_de($kg['order_deadline']) : 'nicht gesetzt' ?></span></td>
              <td><?= is_reorder($kg) ? '<span class="badge">Nachbestellung bis ' . h(date_de(order_end_date($kg))) . '</span>' : '' ?><?= $kg['closed_at'] ? '<span class="badge bezahlt">erreicht</span>' : (ordering_open($kg) ? '<span class="badge">läuft</span>' : '<span class="badge offen">vorbei</span>') ?></td><td class="right"><?= $kg['closed_at'] ? $runBtn('reopen', 'Zurücksetzen') : '' ?></td></tr>
            <tr><td>2</td><td><b>Bearbeitungsliste</b> in Austausch/Bearbeitung/<span class="mono small"><?= h(kg_folder($kg)) ?></span><br><span class="small muted"><?= n_de(count(array_unique(array_filter(array_column(positions($id), 'photo_id')))), 'bestelltes Foto', 'bestellte Fotos') ?> zu bearbeiten · am Mac „PicSelect Bearbeitung holen“ starten</span></td>
              <td><?= $kg['edit_exported_at'] ? '<span class="badge bezahlt">' . h(date('d.m. H:i', strtotime($kg['edit_exported_at'] . ' UTC'))) . '</span>' : '<span class="badge">offen</span>' ?></td><td class="right"><?= $hasEx ? $runBtn('edit', $kg['edit_exported_at'] ? 'Neu schreiben' : 'Jetzt schreiben', !$kg['edit_exported_at']) : '' ?> <a class="btn small ghost" href="admin.php?a=edit_zip&id=<?= $id ?>" title="Listen und Stichwörter für „PicSelect Bearbeitung holen“, ohne Syncthing">Bearbeitungspaket (ZIP)</a></td></tr>
            <?php $cc = crop_check($id); $cNeed = array_sum(array_column($cc['folders'], 'need')); $cHave = array_sum(array_column($cc['folders'], 'have'));
              $batches = rows('SELECT * FROM lab_batches WHERE kg_id = ? ORDER BY id', [$id]); $allUp = (!$fs['ordered'] || !$fs['missing']) && (!$cNeed || $cc['complete']); ?>
            <tr><td>3</td><td><b>Bearbeitete Bilder hochladen</b> – ein Upload für alles<br><span class="small muted">Den ganzen Kundenordner aus Capture One wählen (oder nach Austausch/Fertig/<span class="mono"><?= h(kg_folder($kg)) ?></span>/ legen). PicSelect sortiert selbst: Ordner <b><?= h(FILE_FOLDER) ?></b> → Download-Link der Eltern, Ordner mit Produktnamen → Labor-Ausgabe. <a href="admin.php?a=positions&id=<?= $id ?>&view=produkt">Zuschnittliste</a></span>
              <div class="cropstat small"><div class="<?= !$fs['ordered'] ? '' : ($fs['missing'] ? 'cs-miss' : 'cs-ok') ?>"><?= $fs['ordered'] ? ($fs['missing'] ? '⚠️ ' : '✓ ') : '' ?><b><?= h(FILE_FOLDER) ?>:</b> <?= $fs['ordered'] ? $fs['done'] . ' von ' . $fs['ordered'] . ($fs['missing'] ? ' – fehlt <b>' . h(implode(', ', array_slice($fs['missing'], 0, 10))) . '</b>' . (count($fs['missing']) > 10 ? ' …' : '') : '') : 'keine Dateien bestellt' ?></div>
              <?php foreach ($cc['folders'] as $cf): ?><div class="<?= $cf['missing'] ? 'cs-miss' : ($cf['ratio_bad'] ? 'cs-ratio' : 'cs-ok') ?>"><?= $cf['missing'] || $cf['ratio_bad'] ? '⚠️ ' : '✓ ' ?><b><?= h($cf['folder']) ?>:</b> <?= $cf['have'] ?> von <?= $cf['need'] ?><?= $cf['missing'] ? ' – fehlt <b>' . h(implode(', ', array_slice($cf['missing'], 0, 10))) . '</b>' . (count($cf['missing']) > 10 ? ' …' : '') : '' ?><?= $cf['ratio_bad'] ? ' – Seitenverhältnis passt nicht: ' . h(implode(', ', array_slice($cf['ratio_bad'], 0, 6))) : '' ?><?= $cf['extra'] ? ' – nicht bestellt: ' . h(implode(', ', array_slice($cf['extra'], 0, 5))) : '' ?></div><?php endforeach; ?></div>
              <?php foreach ($cc['issues'] as $is): ?><br><span class="small" style="color:#a33">⚠️ <?= h($is) ?></span><?php endforeach; ?>
              <?php foreach ($cc['unknown'] as $uf): ?><br><span class="small" style="color:#a33">⚠️ Ordner „<?= h($uf) ?>“ gehört zu keinem bestellten Produkt</span><?php endforeach; ?>
              <?php $ql = quality_list($id); if ($ql): ?><details class="small" style="margin-top:4px"<?= count($ql) <= 4 ? ' open' : '' ?>><summary style="color:#b4541a"><b><?= n_de(count($ql), 'Hinweis', 'Hinweise') ?> zu Auflösung oder Farbprofil</b></summary><?php foreach ($ql as $qi): ?><div style="color:#b4541a">⚠️ <?= h($qi) ?></div><?php endforeach; ?></details><?php endif; ?></td>
              <td><span class="badge <?= $allUp && ($fs['ordered'] || $cNeed) ? 'bezahlt' : ($fs['done'] || $cHave ? 'offen' : '') ?>"><?= $fs['done'] + $cHave ?> von <?= $fs['ordered'] + $cNeed ?></span></td>
              <td class="right"><a class="btn small" href="#finDrop" onclick="document.getElementById('fertigupload').open=true">Im Browser hochladen</a> <?= $runBtn('finals', 'Jetzt prüfen') ?></td></tr>
            <tr><td>4</td><td><b>Labor-Ausgabe</b> für Saal Digital<br><span class="small muted">je Labor-Format ein Ordner, eine Datei je Abzug (1234_1von3.jpg …) plus labor.csv · <?= $hasEx ? 'erscheint in Austausch/' . h(LAB_FOLDER) . '/' . h(kg_folder($kg)) : 'liegt auf dem Server, Download als ZIP' ?></span>
              <?php if ($ql): ?><br><span class="small" style="color:#b4541a">⚠️ <?= n_de(count($ql), 'Hinweis', 'Hinweise') ?> zu Auflösung oder Farbprofil (siehe Schritt 3) – vor dem Bestellen beim Labor prüfen</span><?php endif; ?>
              <?php foreach ($batches as $b): ?><br><span class="small"><b><?= h(basename($b['dir'])) ?></b> · <?= h(date('d.m.Y H:i', strtotime($b['created_at'] . ' UTC'))) ?> · <?= (int)$b['prints'] ?> <?= (int)$b['prints'] === 1 ? 'Abzug' : 'Abzüge' ?> · <a href="admin.php?a=lab_zip&id=<?= (int)$b['id'] ?>">als ZIP herunterladen</a><?= is_file($b['dir'] . '/sortierliste.csv') ? ' · <a href="admin.php?a=lab_sort&id=' . (int)$b['id'] . '" target="_blank">Sortierliste</a>' : '' ?></span><?php endforeach; ?></td>
              <td><?= $batches ? '<span class="badge bezahlt">' . count($batches) . ' erstellt</span>' : '<span class="badge">offen</span>' ?></td>
              <td class="right"><?= $cNeed ? ($cc['complete'] ? $runBtn('lab', $batches ? 'Nachbestellung erstellen' : 'Labor-Ausgabe erstellen', true) : $runBtn('lab_force', 'Trotzdem erstellen')) : '' ?></td></tr>
            <tr><td>5</td><td><b>Download-Links</b> für bestellte Dateien<br><span class="small muted"><?= n_de((int)$nDigital, 'Bestellung', 'Bestellungen') ?> mit Dateien<?= setting('auto_deliver', '1') === '1' ? ' · gehen per Mail raus, sobald die Bestellung bezahlt ist und alle Dateien fertig sind' : '' ?><?= $nUnpaid ? ' · <b>' . n_de((int)$nUnpaid, 'wartet', 'warten') . ' auf die Zahlung</b>' : '' ?></span></td>
              <td><span class="badge <?= $nDigital && $nDelivSent === $nDigital ? 'bezahlt' : ($nDeliv ? 'offen' : '') ?>"><?= $nDelivSent ?> von <?= $nDigital ?> verschickt</span></td><td class="right"><?= $runBtn('deliver', 'Jetzt senden') ?></td></tr>
            <tr><td>6</td><td><b>Download-Bereich</b> für Kunden<br><span class="small muted">nach deiner Freigabe kommen Eltern über den QR-Code der Karte zu ihren fertigen Dateien (auch wenn die Galerie schon zu ist)</span></td>
              <td><?= $kg['downloads_released_at'] ? '<span class="badge bezahlt">frei seit ' . h(date('d.m.', strtotime($kg['downloads_released_at'] . ' UTC'))) . '</span>' : '<span class="badge">gesperrt</span>' ?></td><td class="right"><?= $kg['downloads_released_at'] ? $runBtn('unrelease', 'Sperren') : $runBtn('release', 'Freigeben', $nDeliv > 0) ?></td></tr>
            <?php $offD = (int)setting('gallery_offline_days', '14'); $delM = (int)setting('delete_unordered_months', '6'); ?>
            <tr><td>7</td><td><b>Galerie offline</b><br><span class="small muted"><?= h(gallery_offline_info($kg)) ?></span></td>
              <td><?= gallery_open($kg) ? '<span class="badge">online</span>' : '<span class="badge bezahlt">offline</span>' ?></td><td></td></tr>
            <tr><td>8</td><td><b>Nicht bestellte Fotos löschen</b><br><span class="small muted"><?= $delM && $kg['order_deadline'] ? 'automatisch ab ' . date('d.m.Y', strtotime($kg['order_deadline'] . " +$delM months")) . ' (' . $delM . ' Monate nach Bestellschluss)' : 'keine Frist eingestellt' ?> · bestellte Fotos bleiben</span></td>
              <td><?= $kg['purged_at'] ? '<span class="badge bezahlt">gelöscht ' . h(date('d.m.Y', strtotime($kg['purged_at'] . ' UTC'))) . '</span>' : '<span class="badge">' . (int)(purge_unordered((int)$kg['id'], true)[(int)$kg['id']] ?? 0) . ' Fotos</span>' ?></td>
              <td class="right"><?= !$kg['purged_at'] && $kg['closed_at'] ? '<form method="post" action="admin.php?a=kg_run&id=' . $id . '" style="display:inline" onsubmit="return confirm(\'Alle nicht bestellten Fotos dieses Kunden jetzt endgültig löschen?\')">' . csrf_field() . '<input type="hidden" name="step" value="purge"><button class="btn small ghost danger">Jetzt löschen</button></form>' : '' ?></td></tr>
          </table></div>
          <p class="small muted" style="margin-bottom:0">Bestellungen ohne E-Mail-Adresse: Der Download-Link steht mit QR-Code auf dem Kuvert-Zettel.</p>
        </div>
        <?= view_download_access($kg) ?>
        <details class="card" id="fertigupload">
          <summary><b>Bearbeitete Bilder im Browser hochladen</b> <span class="small muted">(statt Austausch/Fertig über Syncthing)</span></summary>
          <p>Wähle am besten den ganzen Kundenordner aus Capture One. Dateien direkt darin oder im Ordner <b>Datei-Download</b> sind die fertigen Fotos ohne Zuschnitt für den Download-Link der Eltern (die Galerie behält die Vorschau vom Import). Dateien in einem Ordner mit dem <b>Produktnamen</b> (z. B. <span class="mono">Foto 13×18 SW/1234_SW.jpg</span>) sind deine Zuschnitte für das Labor. Zugeordnet wird über den Dateinamen (gleicher Name wie beim Import), hochgeladen in voller Größe.</p>
          <div class="dropzone" id="finDrop"><b>Kundenordner aus dem Finder hierher ziehen</b><br>mit allen Unterordnern (Datei-Download, Produktordner) – PicSelect sortiert selbst</div>
          <div class="row">
            <div><label>oder Ordner wählen</label><input type="file" id="finDir" webkitdirectory directory multiple></div>
            <div><label>oder einzelne Dateien</label><input type="file" id="finFiles" multiple accept="image/jpeg"></div>
          </div>
          <p class="small muted">Safari: Beim Ordner-Wählen den Kundenordner nur anklicken (nicht öffnen) und auf „Hochladen“ klicken.</p>
          <div id="finStatus" class="small" style="margin-top:10px"></div>
          <div class="progress" id="finProg" style="display:none;margin-top:8px"><div></div></div>
          <ul id="finList" class="small" style="max-height:220px;overflow:auto;margin:8px 0 0;padding-left:1.2em"></ul>
        </details>
        <script src="assets/dropdir.js?v=1"></script>
        <script>
        (function(){
          const kg = <?= (int)$id ?>, csrf = <?= json_encode(csrf_token()) ?>;
          const st = document.getElementById('finStatus'), pr = document.getElementById('finProg'), list = document.getElementById('finList');
          const esc = s => String(s).replace(/[&<>"]/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]));
          let busy = false, failed = [];
          const norm = list => [...list].map(x => x.f ? x : {f: x, path: x.webkitRelativePath || x.name})
            .filter(x => /\.jpe?g$/i.test(x.f.name) && !x.f.name.startsWith('.') && !/(^|\/)\./.test(x.path));
          async function send(x) {
            for (let t = 0; t < 3; t++) {
              try {
                const fd = new FormData(); fd.append('csrf', csrf); fd.append('file', x.f, x.f.name); fd.append('path', x.path);
                const r = await fetch('admin.php?a=final_upload&id=' + kg, {method: 'POST', body: fd, credentials: 'same-origin'});
                const j = await r.json().catch(() => ({error: 'HTTP ' + r.status}));
                if (r.ok && !j.error) return j;
                if (r.status && r.status < 500 && r.status !== 429) return j.error ? j : {error: 'HTTP ' + r.status};
              } catch (e) { if (t === 2) return {error: e.message}; }
              await new Promise(res => setTimeout(res, 1500 * (t + 1)));
            }
            return {error: 'mehrmals fehlgeschlagen'};
          }
          async function go(list) {
            const files = norm(list);
            if (busy) return;
            if (!files.length) { st.innerHTML = '<div class="flash flash-warn">Keine JPG-Dateien gefunden.</div>'; return; }
            busy = true; document.getElementById('finList').innerHTML = ''; pr.style.display = ''; failed = [];
            let ok = 0, none = 0, err = 0, notOrdered = 0, done = 0, next = 0, warnN = 0, folderN = 0;
            const worker = async () => {
              while (next < files.length) {
                const x = files[next++];
                const j = await send(x); let msg;
                if (j.error) { err++; failed.push(x); msg = '❌ ' + j.error; }
                else if (j.issue) { if (j.folder) folderN++; else none++; msg = '⚠️ ' + j.issue; }
                else if (!j.matched) { none++; msg = '⚠️ kein Foto mit diesem Namen'; }
                else if (j.crop) { ok++; msg = '✓ Zuschnitt für „' + j.crop + '“'; }
                else { ok++; if (!j.ordered) notOrdered++; msg = '✓ übernommen' + (j.ordered ? '' : ' (nicht bestellt)'); }
                done++;
                st.textContent = 'Hochgeladen ' + done + ' von ' + files.length + (err ? ' · ' + err + ' Fehler' : '');
                pr.firstElementChild.style.width = Math.round(done / files.length * 100) + '%';
                if (j.warn && j.warn.length) { warnN++; msg += ' <span style="color:#b4541a">⚠️ ' + esc(j.warn.map(w => w.replace(/^[^:]*: /, '')).join(' · ')) + '</span>'; }
                document.getElementById('finList').insertAdjacentHTML('beforeend', '<li>' + esc(x.path) + ' – ' + msg + '</li>');
              }
            };
            await Promise.all([worker(), worker(), worker()]);
            const fd = new FormData(); fd.append('csrf', csrf);
            const d = await fetch('admin.php?a=final_done&id=' + kg, {method: 'POST', body: fd, credentials: 'same-origin'}).then(r => r.json()).catch(() => ({}));
            st.innerHTML = '<div class="flash ' + (err || none || folderN ? 'flash-warn' : 'flash-ok') + '"><b>Fertig.</b> ' + ok + ' von ' + files.length + ' übernommen' + (notOrdered ? ' (davon ' + notOrdered + ' nicht bestellt)' : '') +
              (none ? ', <b>' + none + ' ohne passendes Foto</b>' : '') + (folderN ? ', <b>' + folderN + ' in unbekanntem oder nicht bestelltem Ordner</b>' : '') + (warnN ? ', <b>' + warnN + ' mit Hinweis zu Auflösung oder Farbprofil</b>' : '') + (err ? ', <b>' + err + ' Fehler</b> <button type="button" class="btn small" id="finRetry">Fehlgeschlagene nochmal</button>' : '') +
              (d.ordered !== undefined ? '. Bestellte Fotos fertig: <b>' + d.done + ' von ' + d.ordered + '</b>' + (d.missing && d.missing.length ? ' · fehlt: ' + esc(d.missing.join(', ')) : '') : '') +
              (d.sent ? '. ' + d.sent + (d.sent === 1 ? ' Download-Link' : ' Download-Links') + ' verschickt' : '') + (d.crops && d.crops.length ? '<div class="cropstat">' + d.crops.map(c => typeof c === 'string' ? '<div>' + esc(c) + '</div>' :
                '<div class="cs-' + c.state + '">' + (c.state === 'ok' ? '✓ ' : '⚠️ ') + '<b>' + esc(c.folder) + '</b>: ' + c.have + ' von ' + c.need +
                (c.missing.length ? ' – fehlt <b>' + c.missing.map(esc).join(', ') + '</b>' + (c.more ? ' und ' + c.more + ' weitere' : '') : '') +
                (c.ratio.length ? ' – Seitenverhältnis passt nicht: ' + c.ratio.map(esc).join(', ') : '') + '</div>').join('') + '</div>' : '') + '<br><a href="admin.php?a=kg&tab=orders&id=' + kg + '#ablauf">Seite neu laden</a></div>';
            busy = false;
            const rb = document.getElementById('finRetry'); if (rb) rb.onclick = () => go(failed.slice());
          }
          document.getElementById('finDir').addEventListener('change', e => go(e.target.files));
          document.getElementById('finFiles').addEventListener('change', e => go(e.target.files));
          window.dropZone(document.getElementById('finDrop'), list => go(list));
        })();
        </script>
        <?php $lower = ob_get_clean(); ob_start(); ?>
        <div class="card">
          <div class="row" style="justify-content:space-between;align-items:center">
            <h2 style="margin:0;flex:0 0 auto">Bestellungen (<?= count($orders) ?>)</h2>
            <div class="shrink small">Filter:
              <a href="admin.php?a=kg&tab=orders&id=<?= $id ?>">alle</a>
              <?php foreach (ORDER_STATUS as $k => $l): ?> · <a href="admin.php?a=kg&tab=orders&id=<?= $id ?>&st=<?= $k ?>"><?= h($l) ?></a><?php endforeach; ?>
            </div>
          </div>
          <form method="post" action="admin.php?a=order_status">
            <?= csrf_field() ?><input type="hidden" name="back" value="<?= h($back) ?>">
            <div class="tablewrap"><table>
              <tr><th><input type="checkbox" onclick="document.querySelectorAll('.osel').forEach(c=>c.checked=this.checked)"></th><th>Nr.</th><th>Datum</th><th>Kind</th><th>Gruppe</th><th>Eltern</th><th>Paket</th><th class="right">Einzel</th><th class="right">Betrag</th><th>Status</th></tr>
              <?php foreach ($orders as $o): ?>
              <tr>
                <td><input type="checkbox" class="osel" name="order[]" value="<?= $o['id'] ?>"></td>
                <td><a href="admin.php?a=order&id=<?= $o['id'] ?>" class="mono"><?= h($o['order_no']) ?></a></td>
                <td class="nowrap small"><?= h(date('d.m. H:i', strtotime($o['created_at'] . ' UTC'))) ?></td>
                <td><?= $o['code'] ? h(child_name($o)) : '–' ?></td>
                <td><?= h($o['gname']) ?></td>
                <td><?= h($o['parent_name']) ?></td>
                <td><?= $o['pkg_name'] ? h($o['pkg_name']) : '<span class="muted">Nachbestellung</span>' ?></td>
                <td class="right"><?= (int)$o['n_items'] ?: '' ?></td>
                <td class="right nowrap"><?= money((int)$o['total_cents']) ?></td>
                <td class="nowrap"><span class="badge <?= h($o['status']) ?>"><?= h(ORDER_STATUS[$o['status']] ?? $o['status']) ?></span>
                  <?php if ($o['status'] === 'offen'): ?> <button class="btn small ghost" formaction="admin.php?a=order_status&paid=1&id=<?= (int)$o['id'] ?>" title="Als bezahlt markieren">✓ bezahlt</button><?php endif; ?></td>
              </tr>
              <?php endforeach; ?>
            </table></div>
            <?php if ($orders): ?>
            <div class="row" style="margin-top:12px;max-width:520px">
              <div><select name="status"><?php foreach (ORDER_STATUS as $k => $l): ?><option value="<?= $k ?>"><?= h($l) ?></option><?php endforeach; ?></select></div>
              <div class="shrink"><button class="btn">Markierte setzen</button></div>
            </div>
            <?php endif; ?>
          </form>
        </div>
        <?php
        echo ob_get_clean() . $lower;
    }
    admin_foot();
}

function photo_grid(array $photos, int $kgId, string $back, bool $actions = false): void
{
    if (!$photos) {
        echo '<p class="muted small">Keine Fotos.</p>';
        return;
    }
    if ($actions) {
        echo '<form method="post" action="admin.php?a=photos_action">' . csrf_field() . '<input type="hidden" name="back" value="' . h($back) . '">';
    }
    echo '<div class="thumbs">';
    foreach ($photos as $p) {
        echo '<label class="thumb' . ($p['hidden'] ? ' hidden-photo' : '') . '">';
        if ($actions) {
            echo '<input type="checkbox" name="photo[]" value="' . $p['id'] . '">';
        }
        echo '<img src="img.php?id=' . $p['id'] . '&s=a" loading="lazy" alt=""><span class="cap">' . h($p['orig_name']) . ($p['hidden'] ? ' · ausgeblendet' : '') . '</span></label>';
    }
    echo '</div>';
    if ($actions) {
        ?>
        <div class="row" style="margin-top:14px">
          <div class="shrink"><select name="do" onchange="this.form.target_sel.style.display=this.value==='move'?'':'none'">
            <option value="move">Verschieben nach …</option><option value="hide">Ausblenden</option><option value="show">Einblenden</option><option value="delete">Löschen</option>
          </select></div>
          <div><select name="target" id="target_sel"><?= target_options($kgId) ?></select></div>
          <div class="shrink"><button class="btn" onclick="return this.form.do.value!=='delete'||confirm('Markierte Fotos endgültig löschen?')">Ausführen</button></div>
        </div></form>
        <?php
    }
}

function view_child(array $c, array $kg): void
{
    $photos = rows('SELECT * FROM photos WHERE child_id = ? ORDER BY sort, id', [$c['id']]);
    $groups = rows('SELECT * FROM groups_ WHERE kg_id = ? ORDER BY name', [$kg['id']]);
    $orders = rows('SELECT * FROM orders WHERE child_id = ? ORDER BY created_at DESC', [$c['id']]);
    $link = base_url() . '/?c=' . $c['code'];
    admin_head(child_name($c), 'dash');
    ?>
    <nav class="crumbs"><a href="admin.php">Kunden</a><span aria-hidden="true">›</span><a href="admin.php?a=kg&tab=children&id=<?= $kg['id'] ?>"><?= h($kg['name']) ?></a><span aria-hidden="true">›</span><b><?= h(card_unclaimed($c) ? 'Karte ' . fmt_code($c['code']) : child_name($c)) ?></b></nav>
    <?php if (card_unclaimed($c)): ?><div class="flash flash-ok">Karte ohne Namen, noch nicht eingetragen (Status: <?= h(card_status($c)) ?>). Sobald die Eltern den QR-Code scannen, tragen sie sich hier ein.</div><?php endif; ?>
    <div class="grid2">
      <div class="card">
        <form method="post" action="admin.php?a=child_save&id=<?= $c['id'] ?>">
          <?= csrf_field() ?>
          <div class="row">
            <div><label>Vorname</label><input type="text" name="first_name" value="<?= h($c['first_name']) ?>"></div>
            <div><label>Nachname</label><input type="text" name="last_name" value="<?= h($c['last_name']) ?>"></div>
          </div>
          <div class="actions"><button class="btn">Name speichern</button></div>
        </form>
        <form method="post" action="admin.php?a=child_group&id=<?= $c['id'] ?>" class="row" style="margin-top:10px">
          <?= csrf_field() ?>
          <div><label>Gruppe</label><select name="group_id"><option value="">–</option><?php foreach ($groups as $g): ?><option value="<?= $g['id'] ?>" <?= (int)$c['group_id'] === (int)$g['id'] ? 'selected' : '' ?>><?= h($g['name']) ?></option><?php endforeach; ?></select></div>
          <div class="shrink" style="align-self:flex-end"><button class="btn ghost">In diese Gruppe verschieben</button></div>
        </form>
        <p class="small muted" style="margin-bottom:0">Beim Verschieben bekommt das Kind das gleichnamige Paket der neuen Gruppe. Einzelfotos bleiben beim Kind, das Gruppenfoto kommt aus der neuen Gruppe.</p>
      </div>
      <div class="card">
        <?php if (!empty($c['revoked_at'])): ?>
        <div class="flash flash-err" style="margin-top:0"><b>Einwilligung widerrufen</b> am <?= h(date('d.m.Y H:i', strtotime($c['revoked_at'] . ' UTC'))) ?> (von den Eltern über die Galerie).<?= trim((string)$c['revoked_note']) !== '' ? '<br>Anmerkung: „' . h($c['revoked_note']) . '“' : '' ?>
          <br>Keine Bestellung, keine Erinnerung, nicht fotografieren. Zum Löschen unten „Vollständig löschen“ bestätigen.
          <form method="post" action="admin.php?a=child_revoke_clear&id=<?= $c['id'] ?>" style="margin-top:6px" onsubmit="return confirm('Vermerk „Einwilligung widerrufen“ aufheben?')"><?= csrf_field() ?><button class="btn small ghost">Vermerk aufheben</button></form></div>
        <?php endif; ?>
        <?php if ((int)($c['group_absent'] ?? 0)): ?>
        <div class="flash flash-warn" style="margin-top:0"><b>War am Fototag nicht da.</b> Keine Bestellung, keine Erinnerung, zählt in keiner Statistik.<?= !empty($c['absent_mail_at']) ? ' Mail an die Eltern am ' . h(date('d.m.Y', strtotime($c['absent_mail_at'] . ' UTC'))) . '.' : '' ?>
          <form method="post" action="admin.php?a=child_absent&id=<?= $c['id'] ?>" style="margin-top:6px"><?= csrf_field() ?><button class="btn small ghost">„War nicht da“ aufheben</button></form></div>
        <?php else: ?>
        <form method="post" action="admin.php?a=child_absent&id=<?= $c['id'] ?>" style="margin:0 0 8px" onsubmit="return confirm('Als „war nicht da“ vermerken? Keine Bestellung, keine Erinnerung, zählt nicht in der Statistik<?= setting('absent_mail', '1') === '1' ? ', die Eltern bekommen eine kurze Mail' : '' ?>.')"><?= csrf_field() ?><input type="hidden" name="on" value="1"><button class="btn small ghost">War nicht da</button></form>
        <?php endif; ?>
        <?php if (!card_needed($c)): ?>
        <div class="flash flash-warn" style="margin-top:0"><b>Keine QR-Karte.</b> <?= (int)$c['no_order'] ? 'Keine Bestellung' : 'Nur Gruppenfoto – wird beim Freigeben der Galerie automatisch bestellt' ?>, darum wird keine Karte gedruckt und das Kind zählt nicht bei den offenen Bestellungen.
          <form method="post" action="admin.php?a=child_card&id=<?= $c['id'] ?>" style="margin-top:6px"><?= csrf_field() ?><button class="btn small">Karte erstellen</button> <span class="small">falls die Eltern doch selbst bestellen wollen</span></form></div>
        <?php elseif ((int)($c['card_forced'] ?? 0)): ?>
        <p class="small"><span class="badge">Karte nachträglich erstellt</span> <a target="_blank" href="admin.php?a=cards&id=<?= $kg['id'] ?>&child=<?= $c['id'] ?>&size=a6">Karte drucken</a></p>
        <?php endif; ?>
        <p>Zugangscode: <b class="mono" style="font-size:1.2rem"><?= fmt_code($c['code']) ?></b></p>
        <p class="small">Eltern-Link: <a href="<?= h($link) ?>" target="_blank" class="mono"><?= h($link) ?></a></p>
        <p><a class="btn small" target="_blank" href="index.php?p=preview&child=<?= $c['id'] ?>">Eltern-Ansicht öffnen ↗</a> <span class="small muted">ohne Code, auch wenn die Galerie noch offline ist</span></p>
        <?php if ($c['claimed_at'] && !$c['registered_at']): ?>
        <h3>Eingetragen über die Karte</h3>
        <p class="small" style="margin-top:0">Am <?= h(date('d.m.Y H:i', strtotime($c['claimed_at'] . ' UTC'))) ?> von <b><?= h($c['parent_name']) ?></b><?= !empty($c['lang']) && isset(LANGS[$c['lang']]) ? ' (Sprache: ' . h(LANGS[$c['lang']][1]) . ')' : '' ?><?= $c['parent_email'] ? ' · ' . h($c['parent_email']) : '' ?><?= $c['parent_phone'] ? ' · ' . h($c['parent_phone']) : '' ?>. AGB akzeptiert.</p>
        <?php elseif (!$c['registered_at'] && $c['parent_email']): ?>
        <p class="small">E-Mail der Eltern: <?= h($c['parent_email']) ?></p>
        <?php endif; ?>
        <?php if ($c['registered_at']): ?>
        <h3>Anmeldung</h3>
        <p class="small" style="margin-top:0">Online angemeldet am <?= h(date('d.m.Y H:i', strtotime($c['registered_at'] . ' UTC'))) ?> von <b><?= h($c['parent_name']) ?></b><?= $c['parent_email'] ? ' · ' . h($c['parent_email']) : '' ?><?= $c['parent_phone'] ? ' · ' . h($c['parent_phone']) : '' ?>. AGB und Einwilligung akzeptiert.</p>
        <?php endif; ?>
        <h3>Paketwahl</h3>
        <?php $orderedPkg = child_ordered_package((int)$c['id']); ?>
        <p class="small muted" style="margin-top:0"><?php if ($orderedPkg !== null): ?>Bestellt: <b><?= h($orderedPkg) ?></b>.
          <?php elseif ($c['package_id'] && !empty($c['reg_package_id'])): ?>Bei der Anmeldung verbindlich gewählt<?= $c['package_chosen_at'] ? ' am ' . h(date('d.m.Y H:i', strtotime($c['package_chosen_at'] . ' UTC'))) : '' ?>, noch nicht bestellt. Eltern können nur noch auf ein größeres Paket wechseln.
          <?php elseif ($c['package_id']): ?>In der Galerie gewählt, noch nicht bestellt. Verbindlich wird die Wahl erst mit der Bestellung – bis dahin können die Eltern frei wechseln.
          <?php elseif ((int)($c['no_order'] ?? 0)): ?>Keine Bestellung: Das Kind ist nur beim Gruppenfoto dabei. Die Eltern können später noch ein Paket wählen.
          <?php else: ?>Noch kein Paket gewählt.<?php endif; ?></p>
        <?php if ($orderedPkg === null): ?>
        <form method="post" action="admin.php?a=child_package&id=<?= $c['id'] ?>" class="row">
          <?= csrf_field() ?>
          <div><select name="package_id"><option value="">— keine Wahl (zurücksetzen) —</option><option value="none" <?= !$c['package_id'] && (int)($c['no_order'] ?? 0) ? 'selected' : '' ?>>Keine Bestellung (nur Gruppenfoto)</option>
            <?php foreach (rows('SELECT * FROM packages WHERE IFNULL(group_id, 0) = CAST(? AS INTEGER) ORDER BY sort, id', [(int)$c['group_id']]) as $pk): ?><option value="<?= $pk['id'] ?>" <?= (int)$c['package_id'] === (int)$pk['id'] ? 'selected' : '' ?>><?= h($pk['name']) ?> · <?= money((int)$pk['price_cents']) ?></option><?php endforeach; ?></select></div>
          <div class="shrink"><button class="btn small ghost">Paketwahl ändern</button></div>
        </form>
        <?php endif; ?>
        <?php if (card_unclaimed($c) && !$orders):
            $targets = rows("SELECT c.*, g.name AS gname FROM children c LEFT JOIN groups_ g ON g.id = c.group_id WHERE c.kg_id = ? AND c.id <> ? AND " . SQL_REGISTERED . "
                AND NOT EXISTS (SELECT 1 FROM photos p WHERE p.child_id = c.id) ORDER BY (c.group_id = ?) DESC, c.last_name, c.first_name", [$kg['id'], $c['id'], (int)$c['group_id']]);
            if ($targets): ?>
          <h3>Karte einem angemeldeten Kind zuordnen</h3>
          <p class="small muted" style="margin-top:0">Wurde ein angemeldetes Kind mit dieser Karte fotografiert? Dann wandern die Fotos zum Kind und diese Karte wird entfernt. Das Paket aus der Anmeldung bleibt.</p>
          <form method="post" action="admin.php?a=child_merge&id=<?= $c['id'] ?>" class="row" onsubmit="return confirm('Fotos dieser Karte dem gewählten Kind zuordnen und die Karte entfernen?')">
            <?= csrf_field() ?>
            <div><select name="target" required><option value="">— Kind wählen —</option><?php foreach ($targets as $t): ?><option value="<?= $t['id'] ?>"><?= h(child_name($t)) ?><?= $t['gname'] ? ' (' . h($t['gname']) . ')' : '' ?></option><?php endforeach; ?></select></div>
            <div class="shrink"><button class="btn small ghost">Zuordnen</button></div>
          </form>
        <?php endif; endif; ?>
        <?php if ($orders): ?>
          <h3>Bestellungen</h3>
          <ul><?php foreach ($orders as $o): ?><li><a href="admin.php?a=order&id=<?= $o['id'] ?>"><?= h($o['order_no']) ?></a> · <?= money((int)$o['total_cents']) ?> · <span class="badge <?= h($o['status']) ?>"><?= h(ORDER_STATUS[$o['status']] ?? '') ?></span></li><?php endforeach; ?></ul>
        <?php endif; ?>
        <h3>Datenschutz</h3>
        <p class="small" style="margin-top:0">Einwilligungen: Galerie <b><?= $c['consent_gallery'] === null ? '–' : ((int)$c['consent_gallery'] ? 'ja' : 'nein') ?></b> · Gruppenfoto <b><?= $c['consent_group'] === null ? '–' : ((int)$c['consent_group'] ? 'ja' : 'nein') ?></b></p>
        <div class="actions" style="margin-top:0"><a class="btn small ghost" target="_blank" href="admin.php?a=child_info&id=<?= $c['id'] ?>">Auskunft (alle Daten)</a><?= str_replace('class="btn ghost"', 'class="btn small ghost"', pdf_btn('admin.php?a=child_info&id=' . $c['id'], 'als PDF')) ?></div>
        <form method="post" action="admin.php?a=child_purge&id=<?= $c['id'] ?>" class="row" style="margin-top:10px">
          <?= csrf_field() ?><div><input type="text" name="confirm" placeholder="LÖSCHEN eintippen"></div><div class="shrink"><button class="btn small ghost danger">Vollständig löschen</button></div>
        </form>
        <p class="small muted">Löscht Kind, Fotos, Lieblingsfotos, Erinnerungen und Mail-Protokoll. Bestellungen bleiben für die Buchhaltung (7 Jahre) ohne Verbindung zum Kind erhalten.</p>
      </div>
    </div>
    <div class="card">
      <h2 style="margin-top:0">Fotos (<?= count($photos) ?>)</h2>
      <?php photo_grid($photos, (int)$kg['id'], 'admin.php?a=child&id=' . $c['id'], true); ?>
    </div>
    <?php
    admin_foot();
}

function view_cards(array $kg): void
{
    $cfg = kg_card_cfg($kg);
    $where = 'c.kg_id = ?';
    $params = [$kg['id']];
    $title = 'QR-Karten';
    $sample = false;
    if (!empty($_GET['batch'])) {
        $where .= ' AND c.batch_id = ?';
        $params[] = (int)$_GET['batch'];
        $title = 'Druckbogen';
    } elseif (!empty($_GET['preview'])) {
        $sample = true;
    } elseif (!empty($_GET['child'])) {
        $where .= ' AND c.id = ?';
        $params[] = (int)$_GET['child'];
        $title = 'QR-Karte';
    } else {
        if (!empty($_GET['named'])) {
            $where .= " AND c.card_type = 'named'";
            $title = 'Namenskarten';
        }
        if (!empty($_GET['shoot'])) {
            $where .= ' AND ' . SQL_REGISTERED;
            $title = 'QR-Karten Shooting-Liste';
        }
        if (!empty($_GET['group'])) {
            $where .= ' AND c.group_id = ?';
            $params[] = (int)$_GET['group'];
        }
        $where .= ' AND ' . card_needed_sql('c'); // keine Karte bei „Keine Bestellung“ und „nur Gruppenfoto“ (außer „Karte erstellen“)
    }
    $cards = [];
    $base = base_url();
    $mk = function (array $c) use ($base) {
        $anon = card_unclaimed($c);
        return ['type' => 'child', 'qr' => $base . '/?c=' . $c['code'], 'code' => fmt_code($c['code']), 'anon' => $anon,
            'name' => $anon ? '' : trim($c['first_name'] . ' ' . $c['last_name']), 'group' => $c['gname'] ?? '',
            'pkg' => (string)($c['pkg_name'] ?? ''), 'solo' => ($c['pkg_name'] ?? null) === null || (int)$c['n_photos'] > 0,
            'nogroup' => isset($c['consent_group']) && $c['consent_group'] !== null && (int)$c['consent_group'] === 0];
    };
    if ($sample) {
        $g = row('SELECT * FROM groups_ WHERE id = ? AND kg_id = ?', [(int)$_GET['preview'], $kg['id']]);
        foreach ($g ? packages_for((int)$g['id']) : [] as $pk) {
            $c = row("SELECT c.*, g.name AS gname, pk.name AS pkg_name, pk.n_photos FROM children c LEFT JOIN groups_ g ON g.id = c.group_id
                LEFT JOIN packages pk ON pk.id = c.package_id WHERE c.package_id = ? AND c.card_type = 'anon' ORDER BY c.claimed_at IS NOT NULL, c.id LIMIT 1", [$pk['id']]);
            $cards[] = $c ? $mk($c) : ['type' => 'child', 'qr' => $base . '/?c=MUSTERXX', 'code' => 'XXXX-XXXX', 'anon' => true, 'name' => '',
                'group' => $g['name'], 'pkg' => $pk['name'], 'solo' => (int)$pk['n_photos'] > 0];
        }
        $title = 'Vorschau';
    } elseif (empty($_GET['special']) || !empty($_GET['batch']) || !empty($_GET['named'])) {
        foreach (rows("SELECT c.*, g.name AS gname, " . SQL_PKG_NAME . " AS pkg_name, pk.n_photos FROM children c LEFT JOIN groups_ g ON g.id = c.group_id
            LEFT JOIN packages pk ON pk.id = c.package_id WHERE $where ORDER BY g.name, c.card_type DESC, pk.sort, c.last_name, c.first_name, c.id", $params) as $c) {
            $cards[] = $mk($c);
        }
    }
    if (!empty($_GET['special'])) {
        $title = 'Sonderkarten';
        foreach (rows('SELECT * FROM groups_ WHERE kg_id = ? ORDER BY name', [$kg['id']]) as $g) {
            $cards[] = ['type' => 'group', 'qr' => 'PICSELECT:G:' . $g['code'], 'name' => $g['name']];
        }
        $cards[] = ['type' => 'pause', 'qr' => 'PICSELECT:PAUSE'];
    }
    $size = in_array($_GET['size'] ?? '', ['a4', 'a6', 'a7'], true) ? $_GET['size'] : ($cfg['size'] === 'a7' ? 'a7' : 'a6');
    $a7 = $size === 'a7';
    $per = ['a4' => 1, 'a6' => 4, 'a7' => 8][$size];
    ?><!doctype html>
<html lang="de"><head><meta charset="utf-8"><title><?= h($title) ?> <?= h($kg['name']) ?></title>
<style>
  @page{size:A4;margin:0}
  *{box-sizing:border-box}
  body{margin:0;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Helvetica,Arial,sans-serif;color:#111;background:#888}
  .page{width:210mm;height:297mm;display:grid;background:#fff;margin:10mm auto;page-break-after:always}
  .a6 .page{grid-template-columns:1fr 1fr;grid-template-rows:1fr 1fr}
  .a7 .page{grid-template-columns:1fr 1fr;grid-template-rows:repeat(4,1fr)}
  .c{border:.2mm dashed #bbb;padding:7mm 8mm;display:flex;flex-direction:column;align-items:center;text-align:center;overflow:hidden}
  .studio{font-size:9pt;color:#666;letter-spacing:.06em;text-transform:uppercase}
  .kg{font-size:10pt;margin-top:1mm}
  .qr{width:58mm;height:58mm;margin:4mm 0 3mm}
  .qr svg{width:100%;height:100%;display:block}
  .name{font-size:16pt;font-weight:700;width:100%}
  .group{font-size:10.5pt;color:#333;margin-top:1mm}
  .pk{margin-top:2mm;font-size:9pt;font-weight:700;letter-spacing:.04em;text-transform:uppercase;border:.4mm solid #111;border-radius:1.5mm;padding:.8mm 3mm}
  .pk.nosolo{background:#111;color:#fff}
  .line{width:85%;border-bottom:.3mm solid #444;text-align:left;font-size:8pt;color:#555;padding:5mm 0 1mm;margin-bottom:1mm}
  .info{font-size:8.5pt;color:#333;margin-top:auto;line-height:1.35}
  .addr{font-weight:700;font-size:9.5pt}
  .code{font-family:ui-monospace,Menlo,monospace;font-weight:700;font-size:12pt;letter-spacing:.08em;margin:1mm 0}
  .big{font-size:24pt;font-weight:800;margin-top:6mm}
  .pause .big{color:#b42318}
  /* A7 quer: QR links, Text rechts */
  .a7 .c{flex-direction:row;align-items:center;text-align:left;padding:4mm 5mm;gap:4mm}
  .a7 .c .qr{width:38mm;height:38mm;margin:0;flex:0 0 38mm}
  .a7 .c .txt{display:flex;flex-direction:column;align-items:flex-start;min-width:0;flex:1;height:100%;justify-content:center}
  .a7 .studio{font-size:7pt}.a7 .kg{font-size:7.5pt}.a7 .name{font-size:11pt}.a7 .group{font-size:8pt}
  .a7 .pk{font-size:7pt;padding:.5mm 2mm;margin-top:1mm}.a7 .line{width:100%;padding-top:3mm;font-size:7pt}
  .a7 .info{font-size:7pt;margin-top:1.5mm}.a7 .addr{font-size:7.5pt}.a7 .code{font-size:9.5pt}
  .a7 .big{font-size:14pt;margin:0}
  /* A4: eine Karte pro Seite, großer QR-Code */
  .a4 .page{grid-template-columns:1fr;grid-template-rows:1fr}
  .a4 .c{border:0;padding:22mm 20mm 18mm}
  .a4 .studio{font-size:14pt}.a4 .kg{font-size:16pt;margin-top:2mm}
  .a4 .qr{width:125mm;height:125mm;margin:10mm 0 8mm}
  .a4 .name{font-size:34pt}.a4 .group{font-size:20pt;margin-top:2mm}
  .a4 .pk{font-size:14pt;padding:1.5mm 6mm;margin-top:5mm;border-width:.6mm}
  .a4 .line{font-size:12pt;padding-top:14mm}
  .a4 .info{font-size:12.5pt}.a4 .addr{font-size:14pt}.a4 .code{font-size:22pt;margin:3mm 0}
  .a4 .big{font-size:48pt;margin-top:12mm}
  .bar{position:fixed;top:0;left:0;right:0;background:#222;color:#fff;padding:10px;text-align:center;font-size:14px;z-index:2}
  .bar button{font-size:14px;padding:6px 14px;margin-left:10px}
  @media print{body{background:#fff}.page{margin:0}.bar{display:none}}
</style></head><body class="<?= $size ?>">
<div class="bar"><?= count($cards) ?> <?= count($cards) === 1 ? 'Karte' : 'Karten' ?> · <?= ['a4' => 'A4, eine', 'a6' => 'A6, 4', 'a7' => 'A7, 8'][$size] ?> pro Seite · A4 hochformat, Skalierung 100 %, ohne Ränder drucken
  <?php foreach (['a7' => 'A7', 'a6' => 'A6', 'a4' => 'A4'] as $sz => $lbl): if ($sz !== $size): ?><a style="color:#fff;margin-left:10px" href="<?= h('admin.php?' . http_build_query(array_merge($_GET, ['size' => $sz]))) ?>"><?= $lbl ?></a><?php endif; endforeach; ?>
  <button onclick="print()">Drucken</button><?= pdf_here() ?></div>
<div id="out"></div>
<script src="assets/qrcode.js"></script>
<script>
const cards = <?= json_encode($cards, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
const cfg = <?= json_encode($cfg, JSON_UNESCAPED_UNICODE) ?>, kg = <?= json_encode($kg['name']) ?>;
const deadline = <?= json_encode(date_de($kg['order_deadline'])) ?>, a7 = <?= $a7 ? 'true' : 'false' ?>, per = <?= $per ?>;
const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]));
function qr(text){ const q = qrcode(0, 'M'); q.addData(text); q.make(); return q.createSvgTag({cellSize:4, margin:2, scalable:true}); }
const head = () => (cfg.studio ? `<div class="studio">${esc(cfg.studio)}</div>` : '') + (cfg.show_kg ? `<div class="kg">${esc(kg)}</div>` : '');
const wrap = (q, t, cls = '') => a7 ? `<div class="c ${cls}"><div class="qr">${q}</div><div class="txt">${t}</div></div>` : `<div class="c ${cls}">${t.replace('%QR%', `<div class="qr">${q}</div>`)}</div>`;
let html = '';
cards.forEach((c, i) => {
  if (i % per === 0) html += (i ? '</div>' : '') + '<div class="page">';
  if (c.type === 'child') {
    const pk = c.pkg ? `<div class="pk${c.solo ? '' : ' nosolo'}">${esc(c.pkg)}${c.solo || c.anon ? '' : ' · kein Einzelfoto'}</div>` : '';
    const who = c.anon ? pk + `<div class="group">${esc(c.group)}</div>` + (cfg.name_line ? '<div class="line">Name:</div>' : '')
                       : `<div class="name">${esc(c.name)}</div><div class="group">${esc(c.group)}</div>` + pk + (c.nogroup ? '<div class="pk nosolo">nicht aufs Gruppenfoto</div>' : '');
    const info = `<div class="info">${cfg.intro ? esc(cfg.intro) + '<br>' : ''}${cfg.addr ? `<span class="addr">${esc(cfg.addr)}</span>` : ''}
      <div class="code">${esc(c.code)}</div>${deadline ? 'Bestellschluss: ' + esc(deadline) : ''}${deadline && cfg.pay ? '<br>' : ''}${esc(cfg.pay)}${cfg.extra ? '<br>' + esc(cfg.extra) : ''}</div>`;
    html += wrap(qr(c.qr), head() + (a7 ? '' : '%QR%') + who + info);
  } else if (c.type === 'group') {
    html += wrap(qr(c.qr), head() + '<div class="big">GRUPPENFOTO</div>' + (a7 ? '' : '%QR%') + `<div class="name">${esc(c.name)}</div><div class="info">Vor dem Gruppenfoto fotografieren.</div>`);
  } else {
    html += wrap(qr(c.qr), head() + '<div class="big">PAUSE</div>' + (a7 ? '' : '%QR%') + '<div class="info">Bilder danach werden keinem Kind zugeordnet, bis die nächste Karte fotografiert wird.</div>', 'pause');
  }
});
if (cards.length) {
  const rest = (per - cards.length % per) % per;
  for (let i = 0; i < rest; i++) html += '<div class="c"></div>';
  html += '</div>';
}
document.getElementById('out').innerHTML = html || '<p style="color:#fff;text-align:center;margin-top:80px">Keine Karten vorhanden.</p>';
</script>
</body></html>
<?php
}

function view_order(array $o): void
{
    $items = rows('SELECT * FROM order_items WHERE order_id = ? ORDER BY id', [$o['id']]);
    $c = $o['child_id'] ? row('SELECT c.*, g.name AS gname FROM children c LEFT JOIN groups_ g ON g.id = c.group_id WHERE c.id = ?', [$o['child_id']]) : null;
    $kg = row('SELECT * FROM kindergartens WHERE id = ?', [$o['kg_id']]);
    admin_head('Bestellung ' . $o['order_no'], 'dash');
    ?>
    <p class="small"><a href="admin.php?a=kg&tab=orders&id=<?= $kg['id'] ?>">← Bestellungen <?= h($kg['name']) ?></a></p>
    <h1>Bestellung <?= h($o['order_no']) ?> <span class="badge <?= h($o['status']) ?>"><?= h(ORDER_STATUS[$o['status']] ?? '') ?></span></h1>
    <div class="grid2">
      <div class="card">
        <p><b>Kind:</b> <?= $c ? '<a href="admin.php?a=child&id=' . $c['id'] . '">' . h(child_name($c)) . '</a> (' . h($c['gname']) . ')' : '–' ?><br>
        <b>Eltern:</b> <?= h($o['parent_name']) ?><br>
        <?php if ($o['email']): ?><b>E-Mail:</b> <a href="mailto:<?= h($o['email']) ?>"><?= h($o['email']) ?></a><br><?php endif; ?>
        <?php if ($o['phone']): ?><b>Telefon:</b> <?= h($o['phone']) ?><br><?php endif; ?>
        <b>Bestellt:</b> <?= h(date('d.m.Y H:i', strtotime($o['created_at'] . ' UTC'))) ?><br>
        <?php if ($o['paid_at']): ?><b>Bezahlt:</b> <?= h(date('d.m.Y H:i', strtotime($o['paid_at'] . ' UTC'))) ?><br><?php endif; ?>
        <b>Summe:</b> <?= money((int)$o['total_cents']) ?></p>
        <div class="actions" style="margin-top:0"><a class="btn small ghost" target="_blank" href="admin.php?a=order_mail&id=<?= $o['id'] ?>">Bestätigung ansehen</a>
          <?php if ($o['email']): ?><form method="post" action="admin.php?a=order_mail&id=<?= $o['id'] ?>" style="margin:0"><?= csrf_field() ?><button class="btn small ghost">Bestätigung erneut senden</button></form><?php endif; ?></div>
        <?php if ($o['status'] === 'offen'): ?><form method="post" action="admin.php?a=order_status&paid=1&id=<?= $o['id'] ?>" style="margin:10px 0 0"><?= csrf_field() ?><input type="hidden" name="back" value="admin.php?a=order&id=<?= $o['id'] ?>"><button class="btn">✓ Als bezahlt markieren</button></form><?php endif; ?>
        <form method="post" action="admin.php?a=order_status&id=<?= $o['id'] ?>" class="row">
          <?= csrf_field() ?><input type="hidden" name="back" value="admin.php?a=order&id=<?= $o['id'] ?>">
          <div><select name="status"><?php foreach (ORDER_STATUS as $k => $l): ?><option value="<?= $k ?>" <?= $o['status'] === $k ? 'selected' : '' ?>><?= h($l) ?></option><?php endforeach; ?></select></div>
          <div class="shrink"><button class="btn">Status setzen</button></div>
        </form>
      </div>
      <div class="card">
        <form method="post" action="admin.php?a=order_note&id=<?= $o['id'] ?>">
          <?= csrf_field() ?>
          <label style="margin-top:0">Notiz / Anmerkung der Eltern</label>
          <textarea name="note"><?= h($o['note']) ?></textarea>
          <div class="actions"><button class="btn ghost">Notiz speichern</button></div>
        </form>
      </div>
    </div>
    <?php $dla = download_access_rows((int)$kg['id'], (int)$o['id']); if ($dla): ?>
    <div class="card"><h2 style="margin-top:0">Download-Zugang</h2><?= download_access_table($dla, 'admin.php?a=order&id=' . (int)$o['id'], false) ?></div>
    <?php endif; ?>
    <div class="card">
      <table>
        <tr><th>Foto</th><th>Datei</th><th>Produkt</th><th class="right">Menge</th><th class="right">Preis</th><th class="right">Summe</th></tr>
        <?php foreach ($items as $i): ?>
        <tr>
          <td><?php if ($i['photo_id']): ?><img src="img.php?id=<?= $i['photo_id'] ?>&s=a<?= item_bw($i) ? '&bw=1' : '' ?>" style="height:50px;border-radius:4px" loading="lazy"><?php endif; ?></td>
          <td class="mono small"><?= h($i['photo_orig_name']) ?></td>
          <td><?= $i['kind'] === 'package' ? '<b>' . h($i['product_name']) . '</b> <span class="badge bezahlt">Paket</span>' : h($i['product_name']) . (item_bw($i) && !preg_match('/\bSW\b/u', (string)$i['product_name']) ? ' <span class="badge">SW</span>' : '') . (!empty($i['crop_folder']) ? '<br><span class="small muted">Ordner: ' . h($i['crop_folder']) . h($i['file_suffix'] ? ' · ' . $i['file_suffix'] : '') . '</span>' : '') ?></td>
          <td class="right"><?= (int)$i['qty'] ?></td>
          <td class="right"><?= $i['kind'] === 'pkg_photo' ? '<span class="muted small">im Paket</span>' : money((int)$i['unit_cents']) ?></td>
          <td class="right"><?= $i['kind'] === 'pkg_photo' ? '' : money((int)$i['unit_cents'] * (int)$i['qty']) ?></td>
        </tr>
        <?php endforeach; ?>
        <tr><td colspan="5" class="right"><b>Gesamt</b></td><td class="right"><b><?= money((int)$o['total_cents']) ?></b></td></tr>
      </table>
    </div>
    <?php
    admin_foot();
}

function view_print_orders(array $kg, string $mode): void
{
    $orders = rows("SELECT o.*, c.first_name, c.last_name, c.code, g.name AS gname
        FROM orders o LEFT JOIN children c ON c.id = o.child_id LEFT JOIN groups_ g ON g.id = c.group_id
        WHERE o.kg_id = ? AND o.status <> 'storniert'
        ORDER BY g.name, c.last_name, c.first_name, o.order_no", [$kg['id']]);
    $items = [];
    foreach (rows("SELECT i.* FROM order_items i JOIN orders o ON o.id = i.order_id WHERE o.kg_id = ? ORDER BY i.id", [$kg['id']]) as $i) {
        $items[$i['order_id']][] = $i;
    }
    $summary = function (int $oid) use ($items): string {
        $agg = [];
        foreach ($items[$oid] ?? [] as $i) {
            if ($i['kind'] === 'pkg_photo' || $i['kind'] === 'digital') {
                continue;
            }
            $agg[$i['product_name']] = ($agg[$i['product_name']] ?? 0) + (int)$i['qty'];
        }
        $out = [];
        foreach ($agg as $p => $n) {
            $out[] = $n . '× ' . $p;
        }
        return implode(', ', $out);
    };
    $studio = setting('studio_name');
    ?><!doctype html>
<html lang="de"><head><meta charset="utf-8"><title><?= $mode === 'slips' ? 'Kuvert-Zettel' : 'Kassaliste' ?> <?= h($kg['name']) ?></title>
<style>
  @page{size:A4;margin:12mm}
  body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Helvetica,Arial,sans-serif;font-size:10.5pt;color:#111;margin:14mm}
  @media print{body{margin:0}} .r{white-space:nowrap}
  h1{font-size:15pt;margin:0 0 2mm} h2{font-size:12.5pt;margin:8mm 0 2mm;page-break-after:avoid}
  table{width:100%;border-collapse:collapse} th,td{border:.25mm solid #999;padding:1.6mm 2mm;text-align:left;vertical-align:top}
  th{background:#eee;font-size:9pt} .r{text-align:right} .box{width:14mm} .sig{width:38mm}
  .grp{page-break-inside:auto} tr{page-break-inside:avoid}
  .slips{display:grid;grid-template-columns:1fr 1fr;gap:6mm}
  .slip{border:.3mm dashed #777;padding:5mm;page-break-inside:avoid;min-height:60mm}
  .slip .n{font-size:14pt;font-weight:700} .slip .amt{font-size:16pt;font-weight:800;margin-top:3mm}
  .slip table td,.slip table th{border:0;border-bottom:.2mm solid #ccc;padding:1mm 0}
  .muted{color:#666} .bar{margin-bottom:6mm} @media print{.bar{display:none}}
  .dl{display:flex;gap:3mm;align-items:center;margin-top:3mm;font-size:8.5pt;border-top:.2mm solid #ccc;padding-top:2mm} .dlqr{width:20mm;flex:0 0 20mm} .dlqr svg{width:100%;height:auto;display:block}
  .mono{font-family:ui-monospace,Menlo,monospace}
</style></head><body>
<div class="bar"><button onclick="print()">Drucken</button><?= pdf_here() ?></div>
<script src="assets/qrcode.js"></script>
<script>document.addEventListener('DOMContentLoaded', () => document.querySelectorAll('[data-qr]').forEach(el => { const q = qrcode(0, 'M'); q.addData(el.dataset.qr); q.make(); el.innerHTML = q.createSvgTag({cellSize: 3, margin: 0, scalable: true}); }));</script>
<h1><?= h($studio) ?> – <?= h($kg['name']) ?></h1>
<div class="muted"><?= $mode === 'slips' ? 'Kuvert-Zettel' : 'Kassaliste für Barzahlung bei der Ausgabe' ?> · Stand <?= date('d.m.Y H:i') ?> · <?= count($orders) ?> Bestellungen</div>
<?php if ($mode === 'slips'):
    // Ein Zettel pro Kind (alle Bestellungen des Kindes zusammen, z. B. mit Nachbestellung), jeder auf einer eigenen A5-Seite (C5-Kuvert)
    $byKid = [];
    foreach ($orders as $o) {
        $byKid[$o['child_id'] ? 'c' . $o['child_id'] : 'o' . $o['id']][] = $o;
    }
    $a4 = ($_GET['paper'] ?? '') === 'a4'; ?>
  <style>
    @page{size:<?= $a4 ? 'A4' : 'A5' ?>;margin:0}
    body{margin:0} .bar{margin:6mm} .head{margin:6mm}
    .slips{display:block}
    .slip{box-sizing:border-box;width:148mm;height:<?= $a4 ? '148mm' : '209mm' ?>;padding:10mm 11mm;border:0;overflow:hidden;page-break-inside:avoid;break-inside:avoid;position:relative}
    <?= $a4 ? '.slip{width:210mm;height:148mm;padding:10mm 14mm}.slip:nth-child(odd){border-bottom:.3mm dashed #999}.slip:nth-child(even){page-break-after:always;break-after:page}' : '.slip{page-break-after:always;break-after:page}' ?>
    .slip:last-child{page-break-after:auto;break-after:auto}
    .slip .n{font-size:17pt} .slip .amt{font-size:17pt}
    .hoqr{position:absolute;top:10mm;right:11mm;width:19mm;text-align:center;font-size:6.5pt;color:#666} .hoqr svg{width:19mm;height:19mm;display:block}
    .swb{display:inline-block;font-size:7.5pt;font-weight:700;padding:0 1.5mm;border:.25mm solid #111;border-radius:2mm;margin-left:1mm}
    @media screen{.slip{border:.3mm dashed #aaa;margin:6mm;background:#fff}}
    body > h1, body > .muted{margin:6mm} @media print{body > h1, body > .muted{display:none}}
  </style>
  <div class="bar small">Papier: <a href="<?= h('admin.php?' . http_build_query(['paper' => 'a5'] + $_GET)) ?>"><?= $a4 ? '' : '<b>' ?>A5 (ein Zettel je Blatt, für C5-Kuverts)<?= $a4 ? '' : '</b>' ?></a> · <a href="<?= h('admin.php?' . http_build_query(['paper' => 'a4'] + $_GET)) ?>"><?= $a4 ? '<b>' : '' ?>A4 (zwei Zettel je Blatt, in der Mitte schneiden)<?= $a4 ? '</b>' : '' ?></a> · im Druckdialog dasselbe Papierformat wählen</div>
  <div class="slips">
  <?php foreach ($byKid as $list): $o0 = $list[0]; $open = array_sum(array_map(fn($o) => $o['status'] === 'offen' ? (int)$o['total_cents'] : 0, $list)); $all = array_sum(array_map(fn($o) => (int)$o['total_cents'], $list)); ?>
    <div class="slip">
      <?php if (!empty($o0['code'])): ?><div class="hoqr"><div data-qr="<?= h(base_url() . '/?c=' . $o0['code']) ?>"></div>Übergabe</div><?php endif; ?>
      <div class="muted" style="padding-right:22mm"><?= h($studio) ?> · <?= h($kg['name']) ?> · Gruppe <?= h($o0['gname'] ?: '–') ?></div>
      <div class="n"><?= h($o0['code'] ? child_name($o0) : '–') ?></div>
      <div class="muted"><?= count($list) > 1 ? 'Bestellungen ' : 'Bestellung ' ?><?= h(implode(', ', array_column($list, 'order_no'))) ?> · <?= h($o0['parent_name']) ?></div>
      <table style="margin-top:3mm">
        <?php foreach ($list as $o): foreach ($items[$o['id']] ?? [] as $i): if ($i['kind'] === 'digital') { continue; } $swb = item_bw($i) && !preg_match('/\bSW\b/u', (string)$i['product_name']) ? '<span class="swb">SW</span>' : ''; ?>
        <?php if ($i['kind'] === 'package'): ?>
        <tr><td colspan="2"><b><?= h($i['product_name']) ?></b><?= count($list) > 1 ? ' <span class="muted">(' . h($o['order_no']) . ')</span>' : '' ?></td><td class="r"><?= money((int)$i['unit_cents']) ?></td></tr>
        <?php elseif ($i['kind'] === 'pkg_photo'): ?>
        <tr><td style="padding-left:4mm"><?= (int)$i['qty'] ?>× <?= h(item_label($i)) ?><?= $swb ?></td><td class="muted"><?= h($i['photo_orig_name']) ?></td><td class="r muted">im Paket</td></tr>
        <?php else: ?>
        <tr><td><?= (int)$i['qty'] ?>× <?= h($i['product_name']) ?><?= $swb ?></td><td class="muted"><?= h($i['photo_orig_name']) ?></td><td class="r"><?= money((int)$i['qty'] * (int)$i['unit_cents']) ?></td></tr>
        <?php endif; ?>
        <?php endforeach; endforeach; ?>
      </table>
      <div class="amt"><?= $open > 0 ? 'Zu bezahlen: ' . money($open) . ($open < $all ? ' <span class="muted" style="font-size:10pt;font-weight:400">(gesamt ' . money($all) . ', Rest bezahlt)</span>' : '') : 'Bereits bezahlt (' . money($all) . ')' ?></div>
      <div style="margin-top:3mm">☐ bezahlt &nbsp; ☐ übergeben</div>
      <?php foreach ($list as $o): if ($dl = delivery_for((int)$o['id'])): $dlink = base_url() . '/?d=' . $dl['token']; ?>
      <div class="dl"><div class="dlqr" data-qr="<?= h($dlink) ?>"></div><div>Deine Dateien zum Herunterladen<?= count($list) > 1 ? ' (' . h($o['order_no']) . ')' : '' ?><?= $dl['expires_at'] ? ' (bis ' . h(date_de($dl['expires_at'])) . ')' : '' ?>:<br><span class="mono" style="font-size:7.5pt;word-break:break-all"><?= h($dlink) ?></span></div></div>
      <?php endif; endforeach; ?>
    </div>
  <?php endforeach; ?>
  </div>
<?php else:
    $byGroup = [];
    foreach ($orders as $o) {
        $byGroup[$o['gname'] ?: 'Ohne Gruppe'][] = $o;
    }
    $regKids = [];
    foreach (registration_group_kids((int)$kg['id']) as $rk) {
        $regKids[$rk['gname'] ?: 'Ohne Gruppe'][] = $rk;
        $byGroup[$rk['gname'] ?: 'Ohne Gruppe'] = $byGroup[$rk['gname'] ?: 'Ohne Gruppe'] ?? [];
    }
    ksort($byGroup, SORT_NATURAL | SORT_FLAG_CASE);
    $grand = 0;
    foreach ($byGroup as $gname => $list):
        $gsum = array_sum(array_map(fn($o) => $o['status'] === 'offen' ? (int)$o['total_cents'] : 0, $list)) + array_sum(array_map(fn($r) => (int)$r['price_cents'], $regKids[$gname] ?? []));
        $grand += $gsum; ?>
  <div class="grp">
    <h2>Gruppe <?= h($gname) ?></h2>
    <table>
      <tr><th>Kind</th><th>Bestellung</th><th>Inhalt</th><th class="r">Betrag</th><th class="box">bezahlt</th><th class="sig">Unterschrift</th></tr>
      <?php foreach ($list as $o): ?>
      <tr>
        <td><b><?= h($o['code'] ? child_name($o) : '–') ?></b><br><span class="muted"><?= h($o['parent_name']) ?></span></td>
        <td><?= h($o['order_no']) ?></td>
        <td><?= h($summary((int)$o['id'])) ?></td>
        <td class="r"><b><?= money((int)$o['total_cents']) ?></b></td>
        <td><?= $o['status'] === 'offen' ? '☐' : '✔' ?></td>
        <td></td>
      </tr>
      <?php endforeach; ?>
      <?php if (!empty($regKids[$gname])): ?>
      <tr><th colspan="6">Gruppenbild (aus der Anmeldung) – keine Online-Bestellung, bei der Übergabe kassieren</th></tr>
      <?php foreach ($regKids[$gname] as $rk): ?>
      <tr><td><b><?= h(child_name($rk)) ?></b><br><span class="muted"><?= h($rk['parent_name']) ?></span></td><td>Anmeldung</td>
        <td><?= h($rk['pkg_name']) ?> (<?= max(1, (int)$rk['group_qty']) ?>× <?= h($rk['group_product'] ?: 'Gruppenfoto') ?>)</td><td class="r"><b><?= money((int)$rk['price_cents']) ?></b></td><td>☐</td><td></td></tr>
      <?php endforeach; endif; ?>
      <tr><td colspan="3" class="r">Noch zu kassieren in dieser Gruppe</td><td class="r"><b><?= money($gsum) ?></b></td><td colspan="2"></td></tr>
    </table>
  </div>
  <?php endforeach; ?>
  <h2>Gesamt noch zu kassieren: <?= money($grand) ?></h2>
<?php endif; ?>
</body></html>
<?php
}

function view_products(): void
{
    $sets = template_sets();
    $setId = (int)($_GET['set'] ?? 0);
    $cur = null;
    foreach ($sets as $st) {
        if ((int)$st['id'] === $setId) {
            $cur = $st;
        }
    }
    $cur = $cur ?? $sets[0];
    $setId = (int)$cur['id'];
    price_set($setId);
    $products = with_set_prices(rows('SELECT * FROM products ORDER BY sort, id'), $setId);
    $own = set_prices($setId);
    $tpls = rows('SELECT * FROM packages WHERE group_id IS NULL AND IFNULL(set_id, CAST(? AS INTEGER)) = CAST(? AS INTEGER) ORDER BY sort, id', [default_set_id(), $setId]);
    $nKg = (int)val('SELECT COUNT(*) FROM kindergartens WHERE IFNULL(set_id, CAST(? AS INTEGER)) = CAST(? AS INTEGER)', [default_set_id(), $setId]);
    $kinds = array_map('trim', explode(',', (string)$cur['kinds']));
    admin_head('Vorlagen & Produkte', 'products');
    ?>
    <h1>Vorlagen &amp; Produkte</h1>
    <p class="muted">Ein <b>Vorlagen-Set</b> enthält Paket-Vorlagen und eine eigene Preisliste für die Produkte, z. B. „Kindergarten“ und „Schule“. Ein neuer Kunde bekommt das Set seiner Art; seine Gruppen erhalten Kopien der Paket-Vorlagen, die du danach je Gruppe anpassen kannst. Reihenfolge: am Griff ⋮⋮ ziehen oder mit ↑ ↓.</p>
    <div class="tabs settabs" data-sort="sets">
      <?php foreach ($sets as $st): ?><a href="admin.php?a=products&set=<?= $st['id'] ?>" class="<?= (int)$st['id'] === $setId ? 'on' : '' ?>" data-id="<?= $st['id'] ?>"><?= h($st['name']) ?></a><?php endforeach; ?>
      <form method="post" action="admin.php?a=set_new" style="display:inline"><?= csrf_field() ?><button class="btn small ghost" style="margin:6px 0 0 8px">+ Neues Set</button></form>
    </div>

    <div class="card">
      <form method="post" action="admin.php?a=set_save&set=<?= $setId ?>" class="row" style="align-items:flex-end">
        <?= csrf_field() ?>
        <div style="flex:2;min-width:200px"><label>Name des Sets</label><input type="text" name="name" value="<?= h($cur['name']) ?>" required></div>
        <div style="flex:4"><label>Standard für neue Kunden der Art</label>
          <div class="row" style="gap:6px 14px">
            <?php foreach (CUSTOMER_KINDS as $k): ?><label style="font-weight:400;margin:0;flex:0 0 auto;min-width:0"><input type="checkbox" name="kinds[]" value="<?= h($k) ?>" <?= in_array($k, $kinds, true) ? 'checked' : '' ?>> <?= h($k) ?></label><?php endforeach; ?>
          </div></div>
        <div class="shrink"><button class="btn">Speichern</button></div>
      </form>
      <div class="actions" style="margin-top:8px">
        <form method="post" action="admin.php?a=set_dup&set=<?= $setId ?>"><?= csrf_field() ?><button class="btn small ghost">Ganzes Set duplizieren</button></form>
        <?php if (count($sets) > 1 && !$nKg): ?><form method="post" action="admin.php?a=set_delete&set=<?= $setId ?>" onsubmit="return confirm('Set „<?= h($cur['name']) ?>“ samt Paket-Vorlagen und Preisliste löschen?')"><?= csrf_field() ?><button class="btn small ghost danger">Set löschen</button></form>
        <?php elseif ($nKg): ?><span class="small muted" style="align-self:center"><?= $nKg ?> Kunden verwenden dieses Set</span><?php endif; ?>
      </div>
    </div>

    <h2>Paket-Vorlagen im Set „<?= h($cur['name']) ?>“</h2>
    <p class="muted small">Eltern markieren zuerst ihre Lieblingsfotos und wählen dann das Paket. <b>Das Paket aus der Anmeldung ist die Untergrenze:</b> Größere Pakete werden angeboten, kleinere nicht. Nach der Bestellung geht es nur noch nach oben. Nach unten korrigieren kannst nur du, beim jeweiligen Kind. Ein Paket besteht aus Produkten mit Stückzahl. Preise sind Endpreise inkl. MwSt. Änderungen hier wirken nur auf neue Gruppen.</p>
    <div class="sortlist" data-sort="packages">
    <?php foreach ($tpls as $pk): ?>
      <details class="card sortitem" data-id="<?= $pk['id'] ?>" id="pk<?= $pk['id'] ?>"<?= (int)($_GET['open'] ?? 0) === (int)$pk['id'] ? ' open' : '' ?>>
        <summary class="sortrow">
          <span class="dragh" title="Ziehen zum Verschieben" aria-hidden="true">⋮⋮</span>
          <span class="sortmain"><b><?= h($pk['name']) ?></b><?= (int)$pk['active'] ? '' : ' <span class="badge">inaktiv</span>' ?> <span class="small muted">· <?= h(package_contents($pk)) ?></span></span>
          <b class="nowrap"><?= money((int)$pk['price_cents']) ?></b>
          <span class="sortbtns"><button type="button" class="btn small ghost mv" data-dir="-1" aria-label="nach oben">↑</button><button type="button" class="btn small ghost mv" data-dir="1" aria-label="nach unten">↓</button></span>
        </summary>
        <form method="post" action="admin.php?a=package_save&id=<?= $pk['id'] ?>" style="margin-top:12px">
          <?= csrf_field() ?>
          <?= package_form_fields($pk) ?>
          <div class="actions"><button class="btn">Speichern</button></div>
        </form>
        <div class="actions">
          <form method="post" action="admin.php?a=package_dup&id=<?= $pk['id'] ?>"><?= csrf_field() ?><button class="btn small ghost">Duplizieren</button></form>
          <form method="post" action="admin.php?a=package_delete&id=<?= $pk['id'] ?>" onsubmit="return confirm('Paket löschen?')"><?= csrf_field() ?><button class="btn small ghost danger">Löschen</button></form>
        </div>
      </details>
    <?php endforeach; ?>
    </div>
    <details class="card"<?= $tpls ? '' : ' open' ?>>
      <summary><b>+ Neue Vorlage</b></summary>
      <form method="post" action="admin.php?a=package_save" style="margin-top:12px">
        <?= csrf_field() ?><input type="hidden" name="set_id" value="<?= $setId ?>">
        <?= package_form_fields(null) ?>
        <div class="actions"><button class="btn">Anlegen</button></div>
      </form>
    </details>

    <div class="card">
      <form method="post" action="admin.php?a=package_setting" class="row" style="align-items:center">
        <?= csrf_field() ?>
        <label style="font-weight:400;margin:0;flex:3"><input type="checkbox" name="require_package" <?= setting('require_package', '1') === '1' ? 'checked' : '' ?>> <b>Paket ist bei der ersten Bestellung Pflicht.</b> Einzelabzüge gibt es nur zusätzlich; bei späteren Bestellungen desselben Kindes ist kein Paket mehr nötig. (Gilt für alle Sets.)</label>
        <div class="shrink"><button class="btn ghost">Speichern</button></div>
      </form>
    </div>

    <h2 style="margin-top:1.4em">Produkte und Preise im Set „<?= h($cur['name']) ?>“</h2>
    <p class="muted small">Name, Laborcode und Häkchen gelten für alle Sets, <b>der Preis nur für dieses Set</b>. Die Produkte gibt es für Extras, „Noch ein Abzug“ und Nachbestellungen. Der Laborcode ist das Labor-Format (Ordner in der Labor-Ausgabe): für eine Datei <span class="mono">digital</span>, für „Abzug + Datei“ beides mit Komma: <span class="mono">13x18, digital</span>. Deine Zuschnitte exportierst du in einen Ordner mit dem <b>Produktnamen</b> („/“ wird zu „x“); bei „Abzug + Datei“ gilt der Ordner des reinen Abzugs.</p>
    <div class="sortlist" data-sort="products">
    <?php foreach ($products as $p): ?>
    <div class="card sortitem prodrow" data-id="<?= $p['id'] ?>">
      <form method="post" action="admin.php?a=product_save&id=<?= $p['id'] ?>&set=<?= $setId ?>">
        <?= csrf_field() ?>
        <div class="row">
          <div class="shrink sortgrip"><span class="dragh" title="Ziehen zum Verschieben" aria-hidden="true">⋮⋮</span></div>
          <div style="flex:2"><label>Name</label><input type="text" name="name" value="<?= h($p['name']) ?>"></div>
          <div style="flex:2"><label>Beschreibung</label><input type="text" name="description" value="<?= h($p['description']) ?>"></div>
          <div><label title="Labor-Format, z. B. 13x18 – Farbe und SW mit gleichem Laborcode kommen in der Labor-Ausgabe zusammen">Laborcode</label><input type="text" name="lab_code" value="<?= h($p['lab_code']) ?>"></div>
          <div class="shrink" style="width:120px"><label>Preis € <?= isset($own[(int)$p['id']]) ? '' : '<span class="small muted" title="Kein eigener Preis in diesem Set: Grundpreis">(Grund)</span>' ?></label><input type="text" name="price" value="<?= number_format((int)$p['price_cents'] / 100, 2, ',', '') ?>"></div>
          <div class="shrink"><label style="font-weight:400"><input type="checkbox" name="active" <?= $p['active'] ? 'checked' : '' ?>> aktiv</label></div>
          <div class="shrink"><label style="font-weight:400" title="Ohne Häkchen gibt es dieses Produkt nicht fürs Gruppenfoto (z. B. Sticker)"><input type="checkbox" name="group_ok" <?= (int)($p['group_ok'] ?? 1) ? 'checked' : '' ?>> auch fürs Gruppenfoto</label></div>
          <div class="shrink"><button class="btn">Speichern</button></div>
        </div>
        <?php $cp = crop_product($p); ?>
        <div class="row small" style="align-items:end;margin-top:2px">
          <div class="shrink" style="min-width:220px"><label>Ordner beim Export</label><div class="mono" style="padding:6px 0"><?= $cp ? '📁 ' . h(folder_name($cp['name'])) . ((int)$cp['id'] !== (int)$p['id'] ? ' <span class="muted">(wie „' . h($cp['name']) . '“)</span>' : '') : '' ?><?= product_has_file($p) ? ($cp ? ' + ' : '') . '📁 ' . FILE_FOLDER : '' ?></div></div>
          <?php if (print_codes($p)): ?>
          <div class="shrink" style="width:150px"><label title="Für die Kontrolle der Zuschnitte. Leer: aus dem Laborcode (z. B. 13x18).">Seitenverhältnis</label><input type="text" name="ratio" value="<?= h($p['ratio'] ?? '') ?>" placeholder="<?= h(product_ratio($p) ?: 'z. B. 13x18') ?>"></div>
          <div class="shrink" style="width:110px"><label title="Wird beim Export in Capture One an den Dateinamen gehängt, z. B. _SW → 1234_SW.jpg">Dateizusatz</label><input type="text" name="file_suffix" value="<?= h($p['file_suffix'] ?? '') ?>" placeholder="z. B. _SW"></div>
          <div class="shrink"><label style="font-weight:400" title="Eltern sehen das Foto bei diesem Produkt schwarz-weiß (Warenkorb, Übersicht, Mail)"><input type="checkbox" name="preview_bw" <?= (int)($p['preview_bw'] ?? 0) ? 'checked' : '' ?>> Vorschau in Schwarz-Weiß</label></div>
          <div class="shrink"><label>Farbprofil</label><?= profile_select((string)($p['color_profile'] ?? '')) ?></div>
          <?php endif; ?>
        </div>
      </form>
      <div class="actions" style="margin-top:6px">
        <span class="sortbtns"><button type="button" class="btn small ghost mv" data-dir="-1" aria-label="nach oben">↑</button><button type="button" class="btn small ghost mv" data-dir="1" aria-label="nach unten">↓</button></span>
        <form method="post" action="admin.php?a=product_dup&id=<?= $p['id'] ?>&set=<?= $setId ?>"><?= csrf_field() ?><button class="btn small ghost">Duplizieren</button></form>
        <form method="post" action="admin.php?a=product_delete&id=<?= $p['id'] ?>&set=<?= $setId ?>" onsubmit="return confirm('Produkt in allen Sets löschen?')"><?= csrf_field() ?><button class="btn small ghost danger">Löschen</button></form>
      </div>
    </div>
    <?php endforeach; ?>
    </div>
    <details class="card">
      <summary><b>+ Neues Produkt</b></summary>
      <form method="post" action="admin.php?a=product_save&set=<?= $setId ?>" style="margin-top:12px">
        <?= csrf_field() ?>
        <div class="row">
          <div style="flex:2"><label>Name</label><input type="text" name="name" placeholder="z. B. Foto 13×18"></div>
          <div style="flex:2"><label>Beschreibung</label><input type="text" name="description"></div>
          <div><label>Laborcode</label><input type="text" name="lab_code" placeholder="13x18 oder 13x18, digital"></div>
          <div class="shrink" style="width:120px"><label>Preis €</label><input type="text" name="price"></div>
          <div class="shrink"><label style="font-weight:400"><input type="checkbox" name="active" checked> aktiv</label></div>
          <div class="shrink"><label style="font-weight:400"><input type="checkbox" name="group_ok" checked> auch fürs Gruppenfoto</label></div>
          <div class="shrink"><button class="btn">Anlegen</button></div>
        </div>
        <div class="row small" style="align-items:end">
          <div class="shrink" style="width:150px"><label>Seitenverhältnis</label><input type="text" name="ratio" placeholder="leer = aus Laborcode"></div>
          <div class="shrink" style="width:110px"><label>Dateizusatz</label><input type="text" name="file_suffix" placeholder="z. B. _SW"></div>
          <div class="shrink"><label style="font-weight:400"><input type="checkbox" name="preview_bw"> Vorschau in Schwarz-Weiß</label></div>
          <div class="shrink"><label>Farbprofil</label><?= profile_select('') ?></div>
        </div>
        <p class="small muted" style="margin-bottom:0">Der Preis gilt für alle Sets, bis du ihn in einem Set änderst.</p>
      </form>
    </details>
    <?= sortable_script() ?>
    <?php
    admin_foot();
}

/** Verschieben per Griff (Maus und Finger) oder mit ↑ ↓; speichert die neue Reihenfolge sofort. */
function sortable_script(): string
{
    return '<script>window.PS_CSRF=' . json_encode(csrf_token()) . ';</script><script src="assets/sortable.js?v=2"></script>';
}

function view_translations(?string $editSrc = null): void
{
    admin_head('Übersetzungen', 'settings');
    $src = tr_sources();
    $st = tr_status();
    $need = count(LANGS) - 1;
    $missing = count(array_filter(array_keys($src), fn($s) => ($st[$s]['n'] ?? 0) < $need));
    ?>
    <nav class="crumbs"><a href="admin.php?a=settings">Einstellungen</a><span aria-hidden="true">›</span><b>Übersetzungen</b></nav>
    <h1>Übersetzungen</h1>
    <p class="muted">Texte aus dem Admin, die Eltern sehen. Die festen Texte des Elternbereichs sind schon übersetzt und stehen hier nicht.
      <?= tr_key() === '' ? '<b>Noch kein API-Schlüssel eingetragen</b> – <a href="admin.php?a=settings#uebersetzung">Einstellungen</a>.' : 'Neue Texte übersetzt der Hintergrunddienst innerhalb von etwa einer Minute.' ?></p>
    <?php if (setting('tr_last_error') !== ''): ?><div class="flash flash-err">Letzter Fehler: <?= h(setting('tr_last_error')) ?></div><?php endif; ?>
    <?php if ($editSrc !== null):
        $rowsT = [];
        foreach (rows('SELECT * FROM translations WHERE src = ?', [$editSrc]) as $r) {
            $rowsT[$r['lang']] = $r;
        } ?>
    <div class="card">
      <div class="step"><?= h($src[$editSrc] ?? 'nicht mehr verwendet') ?></div>
      <h2 style="margin-top:4px"><?= h($editSrc) ?></h2>
      <form method="post" action="admin.php?a=tr_save">
        <?= csrf_field() ?><input type="hidden" name="src" value="<?= h($editSrc) ?>">
        <div class="tablewrap"><table>
          <?php foreach (LANGS as $code => [$native, $de, $dir]): if ($code === 'de') continue; $r = $rowsT[$code] ?? null; ?>
          <tr><td class="nowrap small" style="width:170px"><b><?= h($de) ?></b><br><span class="muted"><?= h($native) ?></span></td>
            <td><input type="text" name="t[<?= $code ?>]" value="<?= h($r['text'] ?? '') ?>" dir="<?= $dir ?>" lang="<?= $code ?>" placeholder="– fehlt, Eltern sehen Deutsch –"></td>
            <td class="nowrap small"><?= $r ? ((int)$r['checked'] ? '<span class="badge bezahlt">geprüft</span>' : '<span class="badge">automatisch</span>') : '' ?></td></tr>
          <?php endforeach; ?>
        </table></div>
        <div class="actions">
          <button class="btn">Speichern (alle als geprüft markieren)</button>
          <?php if (tr_key() !== ''): ?><button class="btn ghost" name="retranslate" value="1" onclick="return confirm('Neu übersetzen? Als geprüft markierte Sprachen bleiben.')">Neu übersetzen</button><?php endif; ?>
          <a class="btn ghost" href="admin.php?a=translations">Zurück</a>
        </div>
      </form>
    </div>
    <?php else: ?>
    <div class="card">
      <div class="row" style="align-items:center"><div><b><?= count($src) ?></b> Texte · <b><?= $missing ?></b> noch nicht vollständig übersetzt</div>
        <?php if (tr_key() !== '' && $missing): ?><div class="shrink"><form method="post" action="admin.php?a=tr_run"><?= csrf_field() ?><button class="btn">Jetzt übersetzen</button></form></div><?php endif; ?></div>
      <div class="tablewrap"><table>
        <tr><th>Text</th><th>Wo</th><th>Sprachen</th><th></th></tr>
        <?php foreach ($src as $s => $where): $n = $st[$s]['n'] ?? 0; $ok = $st[$s]['ok'] ?? 0; ?>
        <tr><td><?= h(mb_strimwidth($s, 0, 90, '…')) ?></td><td class="small muted"><?= h($where) ?></td>
          <td class="nowrap"><span class="badge <?= $n >= $need ? 'bezahlt' : ($n ? 'offen' : '') ?>"><?= $n ?> / <?= $need ?></span><?= $ok ? ' <span class="small muted">' . $ok . ' geprüft</span>' : '' ?></td>
          <td class="right"><a class="btn small ghost" href="admin.php?a=translations&s=<?= h(rawurlencode(base64_encode($s))) ?>">Ansehen</a></td></tr>
        <?php endforeach; ?>
        <?php if (!$src): ?><tr><td colspan="4" class="muted">Keine eigenen Texte – alle Pakete und Produkte sind fest übersetzt.</td></tr><?php endif; ?>
      </table></div>
    </div>
    <?php endif;
    admin_foot();
}

function view_settings(): void
{
    admin_head('Einstellungen', 'settings');
    $key = tr_key();
    ?>
    <h1>Einstellungen</h1>
    <div class="card" id="uebersetzung">
      <h2 style="margin-top:0">Übersetzungen (Claude-Schnittstelle)</h2>
      <p class="small muted" style="margin-top:0">Pakete, Produkte, Einwilligung und Zahlungshinweis, die du hier anlegst, werden im Hintergrund in alle <?= count(LANGS) - 1 ?> Sprachen übersetzt.
        Dafür brauchst du einen API-Schlüssel aus der <b>Claude Console</b> (console.anthropic.com → API Keys). Bei Max-, Ultra- und Team-Abos ist monatliches API-Guthaben dabei (auf claude.ai unter Einstellungen → Abrechnung freischalten).
        Übertragen werden nur diese Texte, keine Namen von Kindern oder Eltern. Ohne Schlüssel sehen Eltern diese Texte auf Deutsch.</p>
      <form method="post" action="admin.php?a=tr_key_save" class="row" autocomplete="off">
        <?= csrf_field() ?>
        <div style="flex:3"><label>API-Schlüssel</label><input type="password" name="api_key" value="" placeholder="<?= $key !== '' ? h('gespeichert: ' . substr($key, 0, 10) . '…' . substr($key, -4) . ' – leer lassen, um ihn zu behalten') : 'sk-ant-…' ?>" autocomplete="new-password"></div>
        <div style="flex:2"><label>Modell</label><select name="model"><?php foreach (TR_MODELS as $m => $l): ?><option value="<?= h($m) ?>" <?= setting('anthropic_model', 'claude-sonnet-5-5') === $m ? 'selected' : '' ?>><?= h($l) ?></option><?php endforeach; ?></select></div>
        <div class="shrink"><button class="btn">Speichern</button></div>
        <?php if ($key !== ''): ?><div class="shrink"><button class="btn ghost" name="test" value="1">Speichern und testen</button></div>
        <div class="shrink"><button class="btn ghost danger" name="clear" value="1" onclick="return confirm('API-Schlüssel löschen? Bestehende Übersetzungen bleiben.')">Schlüssel löschen</button></div><?php endif; ?>
      </form>
      <p class="small" style="margin-bottom:0">Status: <?= $key === '' ? '<span class="badge">kein Schlüssel</span>' : (setting('tr_last_error') !== '' ? '<span class="badge storniert">Fehler</span> ' . h(setting('tr_last_error')) : '<span class="badge bezahlt">bereit</span>') ?>
        · <a href="admin.php?a=translations">Übersetzungen ansehen und prüfen →</a></p>
    </div>
    <div class="grid2">
    <div class="card">
      <form method="post" action="admin.php?a=settings_save" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <label style="margin-top:0">Studio-Name</label><input type="text" name="studio_name" value="<?= h(setting('studio_name')) ?>">
        <label>Adresse der Galerie (für QR-Codes)</label><input type="text" name="base_url" value="<?= h(setting('base_url')) ?>" placeholder="<?= h(base_url()) ?>">
        <label>Begrüßungstext in der Galerie</label><textarea name="gallery_intro"><?= h(setting('gallery_intro')) ?></textarea>
        <label>Kontakt (Fußzeile der Galerie)</label><input type="text" name="contact" value="<?= h(setting('contact')) ?>" placeholder="Tel. / E-Mail / Impressum-Link">
        <h3>Kontaktdaten und Logo für die Bestätigungs-Mail</h3>
        <label>Anschrift</label><textarea name="studio_address" style="min-height:64px" placeholder="Straße Nr.&#10;PLZ Ort"><?= h(setting('studio_address')) ?></textarea>
        <div class="row">
          <div><label>Telefon</label><input type="text" name="studio_phone" value="<?= h(setting('studio_phone')) ?>"></div>
          <div><label>E-Mail</label><input type="email" name="studio_email" value="<?= h(setting('studio_email')) ?>"></div>
        </div>
        <div class="row">
          <div><label>Webseite</label><input type="text" name="studio_web" value="<?= h(setting('studio_web')) ?>"></div>
          <div><label>UID / Steuernummer (optional)</label><input type="text" name="studio_taxid" value="<?= h(setting('studio_taxid')) ?>"></div>
        </div>
        <label>Logo für die Bestätigungs-Mail (PNG, wird oben angezeigt)</label><input type="file" name="logo" accept="image/png">
        <?php if (is_file(DATA_DIR . '/logo.png')): ?><p class="small"><img src="admin.php?a=logo" alt="" style="max-height:40px;vertical-align:middle"> <label style="display:inline;font-weight:400"><input type="checkbox" name="remove_logo"> Logo entfernen</label></p><?php endif; ?>
        <p class="small muted">Erscheinen in der Bestätigungs-Mail an die Eltern (eine Kopie geht an die Admin-E-Mail) und in deren Fußzeile.</p>
        <label>Datenschutz-Hinweis (Fußzeile)</label><textarea name="privacy_text"><?= h(setting('privacy_text')) ?></textarea>
        <h3>Datenschutzerklärung und Impressum</h3>
        <p class="small muted" style="margin-top:0">Eigene Seiten, verlinkt in jeder Fußzeile, im Fragebogen und in den Mails. Leer = mitgelieferte Vorlage mit deinen Kontaktdaten und Fristen (<a href="index.php?p=datenschutz" target="_blank">ansehen</a>). Leerzeile = neuer Absatz, Zeilen mit „- “ = Aufzählung, „1. Titel“ = Überschrift. Bitte von WKO oder Anwalt prüfen lassen.</p>
        <label>Datenschutzerklärung</label><textarea name="privacy_page" style="min-height:160px" placeholder="leer = Vorlage verwenden"><?= h(setting('privacy_page')) ?></textarea>
        <?php if (trim(setting('privacy_page')) === ''): ?><details class="small"><summary>Vorlage zum Bearbeiten übernehmen</summary><textarea readonly style="min-height:120px" onclick="this.select()"><?= h(default_privacy_text()) ?></textarea></details><?php endif; ?>
        <label>Impressum</label><textarea name="imprint_page" style="min-height:110px" placeholder="leer = Vorlage verwenden"><?= h(setting('imprint_page')) ?></textarea>
        <h3>Fristen (DSGVO)</h3>
        <div class="row">
          <div><label>Galerie offline nach Bestellschluss (Tage)</label><input type="number" min="0" max="365" name="gallery_offline_days" value="<?= h(setting('gallery_offline_days', '14')) ?>"></div>
          <div><label>Nicht bestellte Fotos löschen nach (Monaten)</label><input type="number" min="0" max="60" name="delete_unordered_months" value="<?= h(setting('delete_unordered_months', '6')) ?>"></div>
        </div>
        <p class="small muted" style="margin-top:4px">0 = abgeschaltet. Bestellte Fotos und fertige Dateien bleiben erhalten; der Download-Bereich über den QR-Code funktioniert auch nach dem Offline-Gehen.</p>
        <h3>Nachbestellung nach dem Bestellschluss</h3>
        <div class="row">
          <div><label>Nachbestell-Fenster (Tage nach Bestellschluss)</label><input type="number" min="0" max="60" name="reorder_days" value="<?= h(setting('reorder_days', '7')) ?>"></div>
          <div><label>Aufschlag je Nachbestellung (€)</label><input type="text" inputmode="decimal" name="reorder_fee" value="<?= h(number_format((int)setting('reorder_fee_cents', '0') / 100, 2, ',', '')) ?>"></div>
        </div>
        <label style="font-weight:400"><input type="checkbox" name="reorder_mail" value="1"<?= setting('reorder_mail', '1') === '1' ? ' checked' : '' ?>> Beim Bestellschluss Mail an Eltern ohne Bestellung: „Nachbestellung noch bis …“</label>
        <p class="small muted" style="margin-top:4px">0 Tage = kein Fenster. In der Galerie steht „Nachbestellung noch bis …“. Am Ende des Fensters schreibt der Server die Nachbestellungen gesammelt in die Bearbeitung und schickt dir eine Mail; danach „Nachbestellung erstellen“ für eine gemeinsame Labor-Ausgabe. Das Fenster sollte kürzer sein als „Galerie offline nach“.</p>
        <h3>Online-Fragebogen</h3>
        <label>AGB (werden im Fragebogen angezeigt und müssen akzeptiert werden)</label><textarea name="terms_text" style="min-height:160px"><?= h(setting('terms_text')) ?></textarea>
        <label>Einwilligung zum Fotografieren (Text neben dem Häkchen)</label><textarea name="consent_text" style="min-height:80px"><?= h(setting('consent_text')) ?></textarea>
        <h3>Kind war nicht da</h3>
        <label style="font-weight:400"><input type="checkbox" name="absent_mail" <?= setting('absent_mail', '1') === '1' ? 'checked' : '' ?>> Mail an die Eltern: „Dein Kind war am Fototag nicht da, darum gibt es diesmal keine Fotos und es wird nichts verrechnet.“</label>
        <p class="small muted" style="margin-top:2px">Geht einmal raus, wenn du ein Kind beim Freigeben oder beim Kind als „war nicht da“ vermerkst (nur mit E-Mail-Adresse).</p>
        <h3>Mails an mich</h3>
        <label style="font-weight:400"><input type="checkbox" name="admin_mail_deadline" <?= setting('admin_mail_deadline', '1') === '1' ? 'checked' : '' ?>> Bestellschluss (einmal je Kunde: Listen liegen bereit)</label>
        <label style="font-weight:400"><input type="checkbox" name="admin_mail_order" <?= setting('admin_mail_order', '1') === '1' ? 'checked' : '' ?>> Kopie jeder Bestellung</label>
        <label style="font-weight:400"><input type="checkbox" name="admin_mail_reg" <?= setting('admin_mail_reg', '0') === '1' ? 'checked' : '' ?>> Neue Anmeldung / Abmeldung aus dem Online-Fragebogen</label>
        <p class="small muted" style="margin-top:2px">Gehen an die Admin-Adresse aus den Einstellungen. Den Stand siehst du auch ohne Mail im Admin (Anmeldestand, Bestellstand).</p>
        <h3>Bearbeitete Bilder prüfen</h3>
        <p class="small muted" style="margin-top:0">Beim Hochladen prüft PicSelect Auflösung und eingebettetes Farbprofil und zeigt Hinweise unter Bestellungen → Schritt 3. Je Produkt kannst du unter Vorlagen &amp; Produkte ein anderes Farbprofil wählen.</p>
        <div class="row">
          <div><label>Farbprofil Dateien für Kunden</label><select name="profile_files"><?php foreach (PROFILE_NAMES + ['egal' => 'nicht prüfen'] as $pk => $pl): ?><option value="<?= $pk ?>"<?= setting('profile_files', 'srgb') === $pk ? ' selected' : '' ?>><?= h($pl) ?></option><?php endforeach; ?></select></div>
          <div><label>Farbprofil Abzüge fürs Labor</label><select name="profile_lab"><?php foreach (PROFILE_NAMES + ['egal' => 'nicht prüfen'] as $pk => $pl): ?><option value="<?= $pk ?>"<?= setting('profile_lab', 'adobergb') === $pk ? ' selected' : '' ?>><?= h($pl) ?></option><?php endforeach; ?></select></div>
        </div>
        <div class="row">
          <div><label>Abzüge: mindestens dpi beim Druckformat</label><input type="number" min="100" max="600" name="lab_min_dpi" value="<?= h(setting('lab_min_dpi', '250')) ?>"></div>
          <div><label>Dateien: mindestens Pixel an der langen Seite</label><input type="number" min="800" max="20000" name="file_min_px" value="<?= h(setting('file_min_px', '3000')) ?>"></div>
        </div>
        <h3>Wasserzeichen</h3>
        <?php $wc = wm_config(); $hasLogo = is_file(DATA_DIR . '/watermark.png'); ?>
        <div class="wmset" id="wmset">
          <div class="row" style="align-items:flex-end">
            <div><label for="wmstyle">Stil</label><select id="wmstyle" name="watermark_style">
              <option value="schrift"<?= $wc['style'] === 'schrift' ? ' selected' : '' ?>>Schriftzug – schräg über das ganze Bild</option>
              <option value="waben"<?= $wc['style'] === 'waben' ? ' selected' : '' ?>>Wabenmuster – Text beim Logo</option></select></div>
            <div><label for="wmtext">Text (leer = kein Text)</label><input type="text" id="wmtext" name="watermark_text" value="<?= h(setting('watermark_text')) ?>"></div>
          </div>
          <label for="wmop">Deckkraft <output id="wmopv"><?= $wc['opacity'] ?> %</output></label>
          <input type="range" id="wmop" name="watermark_opacity" min="10" max="60" step="1" value="<?= $wc['opacity'] ?>">
          <p class="small muted" style="margin:2px 0 0">Gilt für Schriftzug bzw. Waben und das Logo.</p>

          <h4 style="margin:16px 0 6px">Logo</h4>
          <?php if ($hasLogo): ?>
          <div class="wmlogo"><img src="admin.php?a=wm_logo&v=<?= h(setting('wm_version', '1')) ?>" alt="Aktuelles Logo">
            <span class="small">Aktuelles Logo<?= setting('watermark_logo_name') !== '' ? ': <b>' . h(setting('watermark_logo_name')) . '</b>' : '' ?><?= setting('watermark_logo_at') !== '' ? '<br><span class="muted">hochgeladen ' . h(date('d.m.Y H:i', strtotime(setting('watermark_logo_at')))) . '</span>' : '' ?></span></div>
          <?php else: ?><p class="small muted" style="margin:0 0 6px">Noch kein Logo gespeichert.</p><?php endif; ?>
          <label for="wmfile"><?= $hasLogo ? 'Neues Logo wählen (ersetzt das aktuelle)' : 'Logo wählen' ?> – PNG mit Transparenz</label>
          <input type="file" id="wmfile" name="watermark" accept="image/png">
          <?php if ($hasLogo): ?>
          <label style="font-weight:400"><input type="checkbox" id="wmhide" name="watermark_logo_hide" <?= $wc['hide'] ? 'checked' : '' ?>> Logo ausblenden (bleibt gespeichert, kommt nur nicht ins Wasserzeichen)</label>
          <div class="row" style="align-items:flex-end">
            <div><label for="wmsize">Logo-Größe <output id="wmsizev"><?= $wc['size'] ?> %</output> der Bildbreite</label><input type="range" id="wmsize" name="watermark_logo_size" min="20" max="60" step="1" value="<?= $wc['size'] ?>"></div>
            <div><label for="wmpos">Position</label><select id="wmpos" name="watermark_logo_pos">
              <?php foreach (['unten' => 'unteres Drittel', 'mitte' => 'Mitte', 'rechts' => 'unten rechts'] as $k => $l): ?><option value="<?= $k ?>"<?= $wc['pos'] === $k ? ' selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
          </div>
          <label style="font-weight:400"><input type="checkbox" name="delete_watermark" id="wmdel"> Logo löschen (Datei wird entfernt)</label>
          <?php else: ?>
          <input type="hidden" name="watermark_logo_size" value="<?= $wc['size'] ?>"><input type="hidden" name="watermark_logo_pos" value="<?= h($wc['pos']) ?>">
          <?php endif; ?>
          <label style="font-weight:400;margin-top:12px"><input type="checkbox" id="wmcode" name="watermark_code" <?= setting('watermark_code', '0') === '1' ? 'checked' : '' ?>> Persönliches Wasserzeichen: Kartencode des Kindes mit einblenden (so erkennst du, aus welcher Galerie ein Bildschirmfoto stammt)</label>
          <p class="small muted" style="margin-bottom:4px">Vorschau – ändert sich sofort beim Schieben, gespeichert wird erst mit „Speichern“:</p>
          <div class="wmprev"><img id="wmp1" src="admin.php?a=wm_preview&scene=portrait&v=<?= h(setting('wm_version', '1')) ?>" alt="Vorschau Porträt"><img id="wmp2" src="admin.php?a=wm_preview&scene=gruppe&v=<?= h(setting('wm_version', '1')) ?>" alt="Vorschau Gruppenfoto"></div>
        </div>
        <script>(() => {
          const $ = id => document.getElementById(id);
          const op = $('wmop'), size = $('wmsize'), t = {};
          let tm = null;
          const upd = () => {
            $('wmopv').textContent = op.value + ' %';
            if (size) $('wmsizev').textContent = size.value + ' %';
            clearTimeout(tm);
            tm = setTimeout(() => {
              const q = new URLSearchParams({live: 1, style: $('wmstyle').value, op: op.value, size: size ? size.value : 35, pos: $('wmpos') ? $('wmpos').value : 'unten',
                hide: ($('wmhide') && $('wmhide').checked) || ($('wmdel') && $('wmdel').checked) ? 1 : 0, text: $('wmtext').value, code: $('wmcode').checked ? 1 : 0, r: Date.now()});
              $('wmp1').src = 'admin.php?a=wm_preview&scene=portrait&' + q;
              $('wmp2').src = 'admin.php?a=wm_preview&scene=gruppe&' + q;
            }, 150);
          };
          $('wmset').addEventListener('input', upd);
          $('wmset').addEventListener('change', upd);
          if ($('wmdel')) $('wmdel').addEventListener('change', e => { if (e.target.checked && !confirm('Logo beim Speichern wirklich löschen? Zum vorübergehenden Weglassen gibt es „Logo ausblenden“.')) e.target.checked = false; });
        })();</script>
        <p class="small muted">Ein Bildschirmfoto lässt sich im Browser nicht verhindern. Das Wasserzeichen sorgt dafür, dass es nicht brauchbar ist.</p>
        <p class="small muted">E-Mail-Versand, Erinnerungen und Mailtexte stellst du unter <a href="admin.php?a=auto">Automatik</a> ein.</p>
        <div class="actions"><button class="btn">Speichern</button></div>
      </form>
    </div>
    <div class="card">
      <h2 style="margin-top:0">Passwort ändern</h2>
      <form method="post" action="admin.php?a=password">
        <?= csrf_field() ?>
        <label>Altes Passwort</label><input type="password" name="old" autocomplete="current-password">
        <label>Neues Passwort</label><input type="password" name="new" minlength="8" autocomplete="new-password">
        <div class="actions"><button class="btn ghost">Ändern</button></div>
      </form>
      <h2>System</h2>
      <p class="small muted">PHP <?= PHP_VERSION ?> · GD <?= function_exists('imagettftext') ? 'mit FreeType' : 'ohne FreeType' ?> · vips <?= tool_path('vipsthumbnail') ? 'ja' : '<b>fehlt</b>' ?> · zbar <?= tool_path('zbarimg') ? 'ja' : '<b>fehlt</b>' ?> · Upload-Limit <?= h(ini_get('upload_max_filesize')) ?> · Datenordner <?= is_writable(DATA_DIR) ? 'beschreibbar' : '<b style="color:#b42318">nicht beschreibbar</b>' ?></p>
    </div>
    </div>
    <?php
    admin_foot();
}

function view_ordered_photos(array $kg): void
{
    $list = ordered_photos((int)$kg['id']);
    $names = array_values(array_unique(array_column($list, 'file')));
    admin_head('Bestellte Fotos', 'dash');
    ?>
    <p class="small"><a href="admin.php?a=kg&tab=orders&id=<?= $kg['id'] ?>">← Bestellungen <?= h($kg['name']) ?></a></p>
    <h1>Bestellte Fotos zum Bearbeiten</h1>
    <p class="muted"><?= count($list) ?> Fotos – jedes bestellte Foto genau einmal, egal wie oft und in welchen Formaten es bestellt wurde. Stornierte Bestellungen zählen nicht.</p>
    <?php if (!$list): ?><div class="card"><p>Noch keine Bestellungen.</p></div><?php else: ?>
    <div class="grid2">
      <div class="card">
        <h2 style="margin-top:0">In einen Ordner kopieren</h2>
        <p>Liste herunterladen und am Mac <span class="mono">tools/bearbeitung-export.command</span> doppelklicken. Das Skript kopiert die bestellten Dateien (auch RAW, gleicher Dateiname) nach <span class="mono">Gruppe/Kind/</span> sortiert in einen Ordner.</p>
        <div class="actions"><a class="btn" href="admin.php?a=export_edit&id=<?= $kg['id'] ?>">Bearbeitungsliste (CSV)</a></div>
      </div>
      <div class="card">
        <h2 style="margin-top:0">Dateinamen</h2>
        <p class="small muted">Zum Kopieren, z. B. für die Suche in Capture One.</p>
        <textarea readonly style="min-height:120px;font-family:ui-monospace,Menlo,monospace;font-size:.85rem" onclick="this.select()"><?= h(implode("\n", $names)) ?></textarea>
      </div>
    </div>
    <div class="card"><div class="tablewrap"><table>
      <tr><th>Foto</th><th>Datei</th><th>Gruppe</th><th>Kind</th><th>Bestellt als</th><th>Bestellung</th></tr>
      <?php foreach ($list as $r): ?>
      <tr>
        <td><?php if ($r['photo_id']): ?><img src="img.php?id=<?= (int)$r['photo_id'] ?>&s=a" style="height:80px;border-radius:4px" loading="lazy" alt=""><?php endif; ?></td>
        <td class="mono small"><?= h($r['file']) ?></td>
        <td><?= h($r['group']) ?></td>
        <td><?= $r['is_group'] ? '<span class="badge">Gruppenfoto</span>' : h($r['child']) ?></td>
        <td class="small"><?= implode('<br>', array_map('h', $r['uses'])) ?></td>
        <td class="small mono"><?= h(implode(', ', $r['orders'])) ?></td>
      </tr>
      <?php endforeach; ?>
    </table></div></div>
    <?php endif;
    admin_foot();
}

/** Elternzettel zum Mitgeben: zwei A5-Zettel pro A4-Blatt (in der Mitte schneiden). */
function view_reg_slips(array $kg, string $link, array $packages): void
{
    $studio = setting('studio_name');
    $n = max(2, min(400, (int)($_GET['n'] ?? 0) ?: (int)(reg_progress($kg)['expected'] ?? 0) ?: 2));
    $n += $n % 2;
    $langs = implode(' · ', array_map(fn($l) => LANGS[$l][0], array_keys(array_slice(LANGS, 1, null, true))));
    ?><!doctype html>
<html lang="de"><head><meta charset="utf-8"><title>Elternzettel <?= h($kg['name']) ?></title>
<style>
  @page{size:A4;margin:0}
  *{box-sizing:border-box}
  body{margin:0;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Helvetica,Arial,sans-serif;color:#111;background:#888}
  .page{width:210mm;height:297mm;background:#fff;margin:10mm auto;page-break-after:always;display:grid;grid-template-rows:1fr 1fr}
  .slip{padding:11mm 13mm 9mm;display:flex;flex-direction:column;border-bottom:.2mm dashed #bbb;overflow:hidden}
  .slip:last-child{border-bottom:0}
  .studio{font-size:9pt;letter-spacing:.08em;text-transform:uppercase;color:#555}
  h1{font-size:20pt;margin:1.5mm 0 0;line-height:1.1} .sub{font-size:11.5pt;color:#333;margin-top:1mm}
  .main{display:flex;gap:8mm;align-items:center;margin:5mm 0 4mm}
  .qr{width:46mm;flex:0 0 46mm} .qr svg{width:100%;height:auto;display:block}
  .main h2{font-size:14pt;margin:0 0 2mm} .main ol{margin:0;padding-left:5mm;font-size:10.5pt;line-height:1.45}
  .link{font-family:ui-monospace,Menlo,monospace;font-size:9pt;word-break:break-all;margin-top:2mm;color:#333}
  .dl{font-weight:700;font-size:11pt;margin-top:2mm}
  table{width:100%;border-collapse:collapse;font-size:9.5pt} td{border-top:.25mm solid #aaa;padding:1.3mm 1mm;vertical-align:top} td.p{text-align:right;font-weight:700;white-space:nowrap}
  .langs{margin-top:auto;font-size:8.5pt;color:#333;border-top:.3mm solid #111;padding-top:2mm;line-height:1.5}
  .langs b{font-size:9pt}
  .muted{color:#555}
  .bar{position:fixed;top:0;left:0;right:0;background:#222;color:#fff;padding:10px;text-align:center;font-size:14px;z-index:2}
  .bar input{width:70px;margin:0 6px} .bar button{font-size:14px;padding:5px 12px;margin-left:8px}
  @media print{body{background:#fff}.page{margin:0}.bar{display:none}}
</style></head><body>
<form class="bar" method="get"><input type="hidden" name="a" value="reg_poster"><input type="hidden" name="id" value="<?= (int)$kg['id'] ?>"><input type="hidden" name="slips" value="1">
  Anzahl Zettel <input type="number" name="n" min="2" max="400" value="<?= $n ?>"><button>Übernehmen</button> · 2 Zettel (A5) pro A4-Blatt, in der Mitte schneiden <button type="button" onclick="print()">Drucken</button><?= pdf_here() ?></form>
<?php
    $slip = '<div class="slip"><div class="studio">' . h($studio) . '</div><h1>' . h(shoot_label($kg)) . '</h1>' .
        '<div class="sub">' . h($kg['name']) . '</div><div class="main"><div class="qr">%QR%</div><div><h2>Bitte melde dein Kind online an</h2><ol>' .
        '<li>QR-Code mit dem Handy scannen</li><li>Kind eintragen und Paket wählen</li><li>Am Fototag bekommt dein Kind die Karte zur Online-Galerie</li></ol>' .
        ($kg['reg_deadline'] ? '<div class="dl">Anmeldung bis ' . h(date_de($kg['reg_deadline'])) . '</div>' : '') . '<div class="link">' . h($link) . '</div></div></div>';
    if ($packages) {
        $slip .= '<table>';
        foreach ($packages as $pk) {
            $slip .= '<tr><td><b>' . h($pk['name']) . '</b> <span class="muted">' . h(package_contents($pk)) . ((int)$pk['n_photos'] === 0 ? ', kein Einzelfoto' : '') . '</span></td><td class="p">' . money((int)$pk['price_cents']) . '</td></tr>';
        }
        $slip .= '</table>';
    }
    $slip .= '<div class="langs"><b>🌐 Die Anmeldung gibt es auch in deiner Sprache</b> · Also in your language · ' . h($langs) . '</div></div>';
    echo '<div id="out">';
    for ($i = 0; $i < $n; $i += 2) {
        echo '<div class="page">' . $slip . $slip . '</div>';
    }
    echo '</div>';
    ?>
<script src="assets/qrcode.js"></script>
<script>(function(){ var q = qrcode(0, 'M'); q.addData(<?= json_encode($link) ?>); q.make(); var svg = q.createSvgTag({cellSize: 4, margin: 0, scalable: true});
  document.querySelectorAll('.qr').forEach(function(el){ el.innerHTML = svg; }); })();</script>
</body></html>
<?php
}

function view_reg_poster(array $kg): void
{
    $link = base_url() . '/?a=' . kg_reg_code($kg);
    // Pakete aller Gruppen, gleiche Pakete (Name + Preis) nur einmal
    $packages = [];
    foreach (rows('SELECT id, name FROM groups_ WHERE kg_id = ? ORDER BY name', [$kg['id']]) ?: [['id' => null, 'name' => '']] as $g) {
        foreach (packages_for($g['id'] ? (int)$g['id'] : null, true) as $pk) {
            $key = $pk['name'] . '|' . $pk['price_cents'];
            $packages[$key] = $packages[$key] ?? $pk + ['groups' => []];
            $packages[$key]['groups'][] = $g['name'];
        }
    }
    // Gleicher Paketname mit verschiedenen Preisen: Gruppen dazuschreiben
    $byName = array_count_values(array_column($packages, 'name'));
    foreach ($packages as &$pk) {
        if ($byName[$pk['name']] > 1) {
            $pk['name'] .= ' (' . implode(', ', array_filter($pk['groups'])) . ')';
        }
    }
    unset($pk);
    $packages = array_values($packages);
    if (!empty($_GET['slips'])) {
        view_reg_slips($kg, $link, $packages);
        return;
    }
    $studio = setting('studio_name');
    ?><!doctype html>
<html lang="de"><head><meta charset="utf-8"><title>Aushang <?= h($kg['name']) ?></title>
<style>
  @page{size:A4;margin:16mm}
  body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Helvetica,Arial,sans-serif;color:#111;margin:0 auto;max-width:178mm;padding:10mm 0}
  .studio{font-size:11pt;letter-spacing:.08em;text-transform:uppercase;color:#555}
  h1{font-size:30pt;margin:3mm 0 1mm;line-height:1.1} .sub{font-size:14pt;color:#333}
  .main{display:flex;gap:10mm;align-items:center;margin:9mm 0;border:.5mm solid #111;border-radius:3mm;padding:7mm}
  .qr{width:62mm;flex:0 0 62mm} .qr svg{width:100%;height:auto;display:block}
  .main h2{font-size:17pt;margin:0 0 2mm} .main p{font-size:11.5pt;margin:1.5mm 0}
  .link{font-family:ui-monospace,Menlo,monospace;font-size:10pt;word-break:break-all}
  table{width:100%;border-collapse:collapse;font-size:11pt} td{border-top:.25mm solid #999;padding:2.5mm 1mm;vertical-align:top}
  td.p{text-align:right;font-weight:700;white-space:nowrap} .muted{color:#555;font-size:10pt}
  .bar{margin-bottom:6mm} @media print{.bar{display:none}body{padding:0}}
</style></head><body>
<div class="bar"><button onclick="print()">Drucken</button><?= pdf_here() ?></div>
<div class="studio"><?= h($studio) ?></div>
<h1><?= h(shoot_label($kg)) ?></h1>
<div class="sub"><?= h($kg['name']) ?></div>
<div class="main">
  <div class="qr" id="qr"></div>
  <div>
    <h2>Bitte jetzt online anmelden</h2>
    <p>QR-Code scannen, Kind eintragen und Paket wählen.<?= $kg['reg_deadline'] ? ' <b>Anmeldung bis ' . h(date_de($kg['reg_deadline'])) . '.</b>' : '' ?></p>
    <p class="muted">Oder im Browser öffnen:</p>
    <p class="link"><?= h($link) ?></p>
  </div>
</div>
<?php if ($packages): ?>
<table>
  <?php foreach ($packages as $pk): ?>
  <tr><td><b><?= h($pk['name']) ?></b><br><span class="muted"><?= h($pk['description']) ?><?= $pk['description'] ? ' ' : '' ?>Enthält: <?= h(package_contents($pk)) ?><?= (int)$pk['n_photos'] === 0 ? ' Kein Einzelfoto.' : '' ?></span></td>
    <td class="p"><?= money((int)$pk['price_cents']) ?></td></tr>
  <?php endforeach; ?>
</table>
<?php endif; ?>
<p style="margin-top:5mm;font-size:10pt;border-top:.3mm solid #111;padding-top:2mm"><b>🌐 Die Anmeldung gibt es auch in deiner Sprache</b> · Also in your language · <?= h(implode(' · ', array_map(fn($l) => $l[0], array_slice(LANGS, 1)))) ?></p>
<p class="muted" style="margin-top:4mm">Die Paketwahl ist verbindlich. Am Fototag bekommt jedes Kind eine Karte mit dem Zugangscode zur Online-Galerie. <?= h(kg_card_cfg($kg)['pay']) ?>.<?= setting('contact') ? ' Fragen: ' . h(setting('contact')) : '' ?></p>
<script src="assets/qrcode.js"></script>
<script>(function(){ var q = qrcode(0, 'M'); q.addData(<?= json_encode($link) ?>); q.make(); document.getElementById('qr').innerHTML = q.createSvgTag({cellSize: 4, margin: 0, scalable: true}); })();</script>
</body></html>
<?php
}

function view_print_compare(array $kg): void
{
    $rp = reg_progress($kg);
    $children = rows("SELECT c.*, " . SQL_PKG_NAME . " AS pkg_name FROM children c LEFT JOIN packages pk ON pk.id = c.package_id
        WHERE c.kg_id = ? AND " . SQL_REGISTERED . " ORDER BY c.last_name COLLATE NOCASE, c.first_name COLLATE NOCASE, c.id", [$kg['id']]);
    $sections = [];
    foreach ($rp['groups'] as $gid => $g) {
        $sections[$gid] = $g + ['list' => []];
    }
    foreach ($children as $c) {
        $gid = (int)$c['group_id'];
        if (!isset($sections[$gid])) {
            $sections[$gid] = ['name' => 'Ohne Gruppe', 'n' => 0, 'expected' => null, 'list' => []];
        }
        $sections[$gid]['list'][] = $c;
        if ($gid === 0) {
            $sections[0]['n']++;
        }
    }
    if (!$rp['groups'] && isset($sections[0])) {
        $sections[0]['name'] = 'Alle Kinder';
        $sections[0]['expected'] = $rp['expected'];
    }
    $via = fn(array $c) => $c['registered_at'] ? 'Fragebogen' : ($c['claimed_at'] ? 'Karte' : 'Studio');
    ?><!doctype html>
<html lang="de"><head><meta charset="utf-8"><title>Abgleichsliste <?= h($kg['name']) ?></title>
<style>
  @page{size:A4;margin:13mm}
  body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Helvetica,Arial,sans-serif;font-size:10.5pt;color:#111;margin:0 auto;max-width:184mm;padding:8mm 0}
  .studio{font-size:9pt;letter-spacing:.08em;text-transform:uppercase;color:#555}
  h1{font-size:16pt;margin:1mm 0} h2{font-size:13pt;margin:0 0 1mm}
  .sum{font-size:11pt;margin:2mm 0 4mm} .muted{color:#555} .small{font-size:9pt}
  section{margin-top:8mm} @media print{.sep section{page-break-before:always;margin-top:0} .sep section:first-of-type{page-break-before:auto}}
  .state{font-size:11pt;margin-bottom:3mm} .state b.ok{color:#1d6b47} .state b.miss{color:#b42318}
  table{width:100%;border-collapse:collapse} th,td{border:.25mm solid #999;padding:1.8mm 2mm;text-align:left} th{background:#eee;font-size:9pt}
  tr{page-break-inside:avoid} td.nr{width:9mm;color:#666;text-align:right} td.box,th.box{width:14mm;text-align:center}
  tr.blank td{height:7mm}
  .bar{margin-bottom:6mm;display:flex;gap:16px;align-items:center;font-size:13px} @media print{.bar{display:none}body{padding:0}}
</style></head><body class="sep">
<div class="bar"><button onclick="print()">Drucken</button><?= pdf_here() ?>
  <label><input type="checkbox" checked onchange="document.body.classList.toggle('sep', this.checked)"> jede Gruppe auf eigener Seite (zum Austeilen an die Gruppen)</label></div>
<div class="studio"><?= h(setting('studio_name')) ?></div>
<h1>Abgleichsliste <?= h($kg['name']) ?></h1>
<div class="sum"><?= $kg['shoot_date'] ? 'Fototag ' . h(shoot_dates($kg)) . ' · ' : '' ?>
  <?= $rp['expected'] !== null ? '<b>' . $rp['n'] . ' von ' . $rp['expected'] . '</b> Kindern angemeldet' . ($rp['expected'] > $rp['n'] ? ', <b>' . ($rp['expected'] - $rp['n']) . ($rp['expected'] - $rp['n'] === 1 ? ' fehlt' : ' fehlen') . '</b>' : '') : '<b>' . $rp['n'] . '</b> Kinder angemeldet' ?>
  · Stand <?= date('d.m.Y H:i') ?></div>
<p class="small muted">Bitte mit der Gruppenliste vergleichen: Stimmt ein Kind, abhaken. Fehlt ein Kind, unten eintragen – die Eltern bekommen dann noch einmal den Elternzettel.</p>
<?php foreach ($sections as $sec):
    $n = count($sec['list']);
    $exp = $sec['expected'];
    $miss = $exp !== null ? max(0, $exp - $n) : 0;
    $blank = $exp !== null ? $miss : 4; ?>
<section>
  <div class="studio"><?= h($kg['name']) ?></div>
  <h2><?= h($sec['name'] === 'Alle Kinder' || $sec['name'] === 'Ohne Gruppe' ? $sec['name'] : 'Gruppe ' . $sec['name']) ?></h2>
  <div class="state"><?php if ($exp !== null): ?><b class="<?= $miss ? 'miss' : 'ok' ?>"><?= $n ?> von <?= $exp ?> angemeldet</b><?= $miss ? ' · ' . $miss . ($miss === 1 ? ' fehlt' : ' fehlen') : ' · vollständig' ?><?php else: ?><b><?= $n ?> angemeldet</b> · Anzahl laut Kindergarten: ______<?php endif; ?></div>
  <table>
    <tr><th></th><th>Nachname</th><th>Vorname</th><th>Paket</th><th>über</th><th class="box">stimmt</th></tr>
    <?php foreach ($sec['list'] as $i => $c): ?>
    <tr><td class="nr"><?= $i + 1 ?></td><td><b><?= h($c['last_name']) ?></b></td><td><?= h($c['first_name']) ?></td><td><?= h($c['pkg_name'] ?? '–') ?></td><td class="small"><?= $via($c) ?></td><td class="box">☐</td></tr>
    <?php endforeach; ?>
    <?php if ($blank): ?><tr><th colspan="6">Noch nicht angemeldet<?= $exp !== null ? ' (' . $miss . ')' : '' ?> – bitte Namen eintragen</th></tr>
    <?php for ($i = 0; $i < $blank; $i++): ?><tr class="blank"><td class="nr"><?= $n + $i + 1 ?></td><td></td><td></td><td></td><td></td><td class="box"></td></tr><?php endfor; ?>
    <?php endif; ?>
  </table>
</section>
<?php endforeach; ?>
<p class="small muted" style="margin-top:8mm">Enthält personenbezogene Daten. Nach dem Abgleich bitte vernichten.</p>
</body></html>
<?php
}

function view_print_shoot(array $kg): void
{
    $children = rows("SELECT c.*, g.name AS gname, " . SQL_PKG_NAME . " AS pkg_name, pk.n_photos FROM children c LEFT JOIN groups_ g ON g.id = c.group_id
        LEFT JOIN packages pk ON pk.id = c.package_id WHERE c.kg_id = ? AND (c.card_type = 'named' OR c.claimed_at IS NOT NULL) ORDER BY g.name, c.last_name, c.first_name, c.id", [$kg['id']]);
    $byGroup = [];
    foreach (rows('SELECT name FROM groups_ WHERE kg_id = ? ORDER BY name', [$kg['id']]) as $g) {
        $byGroup[$g['name']] = [];
    }
    foreach ($children as $c) {
        $byGroup[$c['gname'] ?: 'Ohne Gruppe'][] = $c;
    }
    $anonBy = [];
    foreach (rows("SELECT g.name AS gname, pk.name AS pkg_name, pk.n_photos, COUNT(*) AS n FROM children c LEFT JOIN groups_ g ON g.id = c.group_id
        LEFT JOIN packages pk ON pk.id = c.package_id WHERE c.kg_id = ? AND c.card_type = 'anon' AND c.claimed_at IS NULL GROUP BY c.group_id, c.package_id ORDER BY pk.sort", [$kg['id']]) as $r) {
        $anonBy[$r['gname'] ?: 'Ohne Gruppe'][] = $r;
    }
    ?><!doctype html>
<html lang="de"><head><meta charset="utf-8"><title>Shooting-Liste <?= h($kg['name']) ?></title>
<style>
  @page{size:A4;margin:12mm}
  body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Helvetica,Arial,sans-serif;font-size:10.5pt;color:#111;margin:14mm}
  @media print{body{margin:0}} .r{white-space:nowrap}
  h1{font-size:15pt;margin:0 0 2mm} h2{font-size:12.5pt;margin:8mm 0 2mm;page-break-after:avoid}
  table{width:100%;border-collapse:collapse} th,td{border:.25mm solid #999;padding:1.8mm 2mm;text-align:left} th{background:#eee;font-size:9pt}
  tr{page-break-inside:avoid} .box{width:22mm;text-align:center} .no{color:#777} .muted{color:#666}
  .bar{margin-bottom:6mm;display:flex;gap:10px;align-items:center;flex-wrap:wrap;font-size:13px;background:#f3f3f3;padding:8px 10px;border-radius:4px}
  .cl a{display:inline-block;padding:1px 6px;border:1px solid #999;border-radius:4px;color:#111;text-decoration:none;font-size:9pt;margin:0 2px}
  .cl a:hover{background:#eee}
  @media print{.bar,.cl{display:none}}
</style></head><body>
<?php $cardUrl = fn(array $extra) => h('admin.php?' . http_build_query(array_merge(['a' => 'cards', 'id' => $kg['id'], 'shoot' => 1], $extra))); ?>
<div class="bar"><button onclick="print()">Liste drucken</button><?= pdf_here() ?>
  <b>QR-Karten aller Kinder dieser Liste:</b> <span class="cl"><a target="_blank" href="<?= $cardUrl(['size' => 'a7']) ?>">A7</a><a target="_blank" href="<?= $cardUrl(['size' => 'a6']) ?>">A6</a><a target="_blank" href="<?= $cardUrl(['size' => 'a4']) ?>">A4 (eine pro Seite)</a></span></div>
<h1><?= h(setting('studio_name')) ?> – Shooting-Liste <?= h($kg['name']) ?></h1>
<div class="muted"><?= $kg['shoot_date'] ? 'Fototag ' . h(shoot_dates($kg)) . ' · ' : '' ?><?= count($children) ?> Kinder · Stand <?= date('d.m.Y H:i') ?></div>
<?php foreach ($byGroup as $gname => $list):
    $solo = count(array_filter($list, fn($c) => $c['pkg_name'] === null || (int)$c['n_photos'] > 0 || !empty($c['card_forced']))); ?>
<?php $gid = (int)($list[0]['group_id'] ?? val('SELECT id FROM groups_ WHERE kg_id = ? AND name = ?', [$kg['id'], $gname]));
    $gexp = $gid ? val('SELECT expected FROM groups_ WHERE id = ?', [$gid]) : null; ?>
<h2>Gruppe <?= h($gname) ?><?= $list ? ' <span class="muted" style="font-weight:400">· ' . $solo . ' von ' . count($list) . ' einzeln' . ($gexp !== null && $gexp !== false ? ' · ' . count($list) . ' von ' . (int)$gexp . ' angemeldet' : '') . '</span>' : '' ?>
  <?php if ($list && $gid): ?><span class="cl" style="font-weight:400"> Karten: <a target="_blank" href="<?= $cardUrl(['group' => $gid, 'size' => 'a7']) ?>">A7</a><a target="_blank" href="<?= $cardUrl(['group' => $gid, 'size' => 'a6']) ?>">A6</a><a target="_blank" href="<?= $cardUrl(['group' => $gid, 'size' => 'a4']) ?>">A4</a></span><?php endif; ?></h2>
<?php if (!empty($anonBy[$gname])): ?>
<p><b>Karten ohne Namen</b> (Karte laut Fragebogen ausgeben, erst die Karte fotografieren, dann das Kind):
<?php foreach ($anonBy[$gname] as $r): ?> <?= (int)$r['n'] ?>× <?= h($r['pkg_name']) ?><?= (int)$r['n_photos'] === 0 ? ' (nur austeilen)' : '' ?> ·<?php endforeach; ?></p>
<?php endif; ?>
<?php if ($list): ?>
<table>
  <tr><th>Kind</th><th>Paket</th><th>Einzelfoto</th><th class="box">fotografiert</th><th>Notiz</th><th class="cl">QR-Karte</th></tr>
  <?php foreach ($list as $c):
      $isSolo = $c['pkg_name'] === null || (int)$c['n_photos'] > 0 || !empty($c['card_forced']); ?>
  <tr<?= $isSolo ? '' : ' class="no"' ?>>
    <td><b><?= h(child_name($c)) ?></b></td>
    <td><?= $c['pkg_name'] !== null ? h($c['pkg_name']) : '<span class="muted">noch nicht gewählt</span>' ?></td>
    <?php $noGrp = $c['consent_group'] !== null && (int)$c['consent_group'] === 0; ?>
    <td><?= !empty($c['revoked_at']) ? '<b style="color:#b42318">nicht fotografieren – Einwilligung widerrufen</b>' : (!$isSolo && $noGrp ? '<b style="color:#b42318">gar nicht fotografieren</b>' : ($isSolo ? ((int)$c['n_photos'] > 0 ? 'ja · ' . (int)$c['n_photos'] . ' im Paket' : (!empty($c['card_forced']) && $c['pkg_name'] !== null ? 'ja · Karte von Hand erstellt, Eltern können ein Paket wählen' : 'ja')) : ((int)$c['no_order'] ? 'nein, nur aufs Gruppenfoto · nichts bestellt' : 'nein, nur Gruppenfoto (wird automatisch bestellt)') . (card_needed($c) ? '' : ' · keine Karte')) . ($noGrp ? '<br><b style="color:#b42318">nicht aufs Gruppenfoto!</b>' : '')) ?></td>
    <td class="box"><?= $isSolo ? '☐' : '–' ?></td>
    <td></td>
    <td class="cl nowrap"><?php if (card_needed($c)): ?><a target="_blank" href="<?= $cardUrl(['child' => $c['id'], 'shoot' => null, 'size' => 'a6']) ?>">A6</a><a target="_blank" href="<?= $cardUrl(['child' => $c['id'], 'shoot' => null, 'size' => 'a4']) ?>">A4</a><?php else: ?><span class="muted">–</span><?php endif; ?></td>
  </tr>
  <?php endforeach; ?>
</table>
<?php endif; ?>
<?php endforeach; ?>
</body></html>
<?php
}


// ---- Paket einer Gruppe bearbeiten ------------------------------------------------------

function view_package(array $pk): void
{
    $g = $pk['group_id'] ? row('SELECT g.*, k.name AS kname, k.id AS kid FROM groups_ g JOIN kindergartens k ON k.id = g.kg_id WHERE g.id = ?', [$pk['group_id']]) : null;
    $nCards = (int)val('SELECT COUNT(*) FROM children WHERE package_id = ?', [$pk['id']]);
    admin_head($pk['name'], $g ? 'dash' : 'products');
    if ($g) {
        echo '<nav class="crumbs"><a href="admin.php">Kunden</a><span aria-hidden="true">›</span><a href="admin.php?a=kg&tab=groups&id=' . $g['kid'] . '#g' . $g['id'] . '">' . h($g['kname']) . '</a><span aria-hidden="true">›</span><span>' . h($g['name']) . '</span><span aria-hidden="true">›</span><b>' . h($pk['name']) . '</b></nav>';
    } else {
        echo '<p class="small"><a href="admin.php?a=products">← Vorlagen</a></p><h1>' . h($pk['name']) . '</h1>';
    }
    ?>
    <div class="card">
      <form method="post" action="admin.php?a=package_save&id=<?= $pk['id'] ?>">
        <?= csrf_field() ?>
        <?= package_form_fields($pk, $nCards > 0) ?>
        <div class="actions"><button class="btn">Speichern</button><?php if ($g): ?><a class="btn ghost" href="admin.php?a=kg&tab=groups&id=<?= $g['kid'] ?>#g<?= $g['id'] ?>">Zurück</a><?php endif; ?></div>
      </form>
      <form method="post" action="admin.php?a=package_dup&id=<?= $pk['id'] ?>" style="margin-top:10px"><?= csrf_field() ?><button class="btn small ghost">Duplizieren</button></form>
      <?php if (!$nCards): ?>
      <form method="post" action="admin.php?a=package_delete&id=<?= $pk['id'] ?>" onsubmit="return confirm('Paket löschen?')" style="margin-top:10px">
        <?= csrf_field() ?><button class="btn small ghost danger">Paket löschen</button>
      </form>
      <?php endif; ?>
    </div>
    <?php
    admin_foot();
}

// ---- Import am Server ----------------------------------------------------------------

const IMPORT_STATUS = [
    'neu' => 'wartet', 'analyse' => 'Karten werden gesucht', 'pruefen' => 'bitte prüfen',
    'freigegeben' => 'wird übernommen', 'uebernahme' => 'wird übernommen', 'fertig' => 'online',
];

function import_status_badge(array $j): string
{
    $cls = ['pruefen' => 'offen', 'fertig' => 'bezahlt'][$j['status']] ?? 'in_produktion';
    return '<span class="badge ' . $cls . '">' . h(IMPORT_STATUS[$j['status']] ?? $j['status']) . '</span>';
}

function view_imports(): void
{
    $jobs = rows('SELECT * FROM import_jobs ORDER BY id DESC LIMIT 50');
    admin_head('Import', 'imports');
    $busy = (bool)array_filter($jobs, fn($j) => in_array($j['status'], ['neu', 'analyse', 'freigegeben', 'uebernahme'], true));
    ?>
    <h1>Import</h1>
    <div class="card">
      <p style="margin-top:0">Exportiere aus Capture One mit der Vorgabe <b>PicSelect Import</b> in den Syncthing-Ordner <b>PicSelect Import</b>, je Fototag ein Unterordner. Sobald ein Ordner fertig übertragen ist (90 Sekunden ohne Änderung), sucht der Server die QR-Karten und ordnet die Fotos zu. Kunde und Gruppe erkennt er an den Karten, der Ordnername ist egal.</p>
      <p class="small muted" style="margin-bottom:0">Import-Ordner am Server: <span class="mono"><?= h(SYNC_IMPORT ?: 'nicht eingerichtet') ?></span><?= SYNC_IMPORT && !is_dir(SYNC_IMPORT) ? ' <b>(fehlt)</b>' : '' ?> · Hintergrunddienst: <?= worker_alive() ? '<span class="badge bezahlt">läuft</span>' : '<span class="badge storniert">meldet sich nicht</span>' ?></p>
    </div>
    <div class="card">
      <?php if (!$jobs): ?><p class="muted" style="margin:0">Noch keine Importe.</p><?php else: ?>
      <div class="tablewrap"><table>
        <tr><th>Ordner</th><th>Kunden</th><th>Status</th><th class="right">Bilder</th><th class="right">Karten</th><th class="right">zugeordnet</th><th class="right">Hinweise</th><th>Stand</th></tr>
        <?php foreach ($jobs as $j): ?>
        <tr>
          <td><a href="admin.php?a=import_job&id=<?= $j['id'] ?>"><b><?= h($j['folder']) ?></b></a></td>
          <td class="small"><?= h(implode(', ', array_column(import_job_customers((int)$j['id']), 'name'))) ?></td>
          <td><?= import_status_badge($j) ?></td>
          <td class="right"><?= (int)$j['n_files'] ?></td><td class="right"><?= (int)$j['n_cards'] ?></td><td class="right"><?= (int)$j['n_assigned'] ?></td>
          <td class="right"><?= (int)$j['n_warn'] ?: '' ?></td>
          <td class="small nowrap"><?= h(date('d.m. H:i', strtotime($j['updated_at'] . ' UTC'))) ?></td>
        </tr>
        <?php endforeach; ?>
      </table></div>
      <?php endif; ?>
    </div>
    <?php if ($busy): ?><script>setTimeout(() => location.reload(), 8000);</script><?php endif;
    admin_foot();
}

function view_import_job(array $job): void
{
    $files = rows('SELECT * FROM import_files WHERE job_id = ? ORDER BY seq, id', [$job['id']]);
    // Abschnitte: eine Karte und alle Bilder bis zur nächsten Karte
    $segs = [];
    $cur = null;
    foreach ($files as $f) {
        if ($f['card_kind'] !== null || $cur === null) {
            if ($cur) {
                $segs[] = $cur;
            }
            $cur = ['card' => $f['card_kind'] !== null ? $f : null, 'files' => []];
            if ($f['card_kind'] !== null) {
                continue;
            }
        }
        $cur['files'][] = $f;
    }
    if ($cur) {
        $segs[] = $cur;
    }
    // Geschwister-Verdacht: Kinderkarte direkt nach einer anderen Kinderkarte → Knopf „beiden Kindern zuordnen“
    foreach ($segs as $k => $sg) {
        $prev = $segs[$k - 1] ?? null;
        if ($k > 0 && $sg['card'] && $sg['card']['card_kind'] === 'child' && $prev['card'] && $prev['card']['card_kind'] === 'child' && !$prev['files']
            && (int)$prev['card']['card_ref'] !== (int)$sg['card']['card_ref'] && !str_contains((string)($sg['files'][0]['target'] ?? ''), '+')) {
            $segs[$k]['sib'] = 'child:' . (int)$prev['card']['card_ref'] . '+' . (int)$sg['card']['card_ref'];
        }
    }
    $editable = in_array($job['status'], ['pruefen', 'fertig'], true);
    $kgIds = array_column(import_job_customers((int)$job['id']), 'id');
    $label = function (?string $t) use (&$label): string {
        if (!$t || !str_contains($t, ':')) {
            return 'nicht zuordnen';
        }
        $parts = target_parts($t);
        if (count($parts) > 1) { // Geschwister
            return 'Geschwister: ' . implode(' + ', array_map(fn($p) => $label($p[0] . ':' . $p[1]), $parts));
        }
        [$type, $id] = explode(':', $t);
        if ($type === 'group') {
            $g = row('SELECT g.name, k.name AS kname FROM groups_ g JOIN kindergartens k ON k.id = g.kg_id WHERE g.id = ?', [(int)$id]);
            return $g ? 'Gruppenfoto ' . $g['name'] . ' (' . $g['kname'] . ')' : '?';
        }
        $c = row('SELECT c.*, g.name AS gname, ' . SQL_PKG_NAME . ' AS pkg_name FROM children c LEFT JOIN groups_ g ON g.id = c.group_id LEFT JOIN packages pk ON pk.id = c.package_id WHERE c.id = ?', [(int)$id]);
        return $c ? child_name($c) . ' · ' . ($c['gname'] ?? '') . ($c['pkg_name'] ? ' · ' . $c['pkg_name'] : '') : '?';
    };
    admin_head('Import ' . $job['folder'], 'imports');
    ?>
    <nav class="crumbs"><a href="admin.php?a=imports">Import</a><span aria-hidden="true">›</span><b><?= h($job['folder']) ?></b> <?= import_status_badge($job) ?></nav>
    <div class="stats" style="margin-bottom:16px">
      <div class="stat"><span class="small muted">Bilder</span><b><?= (int)$job['n_files'] ?></b></div>
      <div class="stat"><span class="small muted">Karten erkannt</span><b><?= (int)$job['n_cards'] ?></b></div>
      <div class="stat"><span class="small muted">zugeordnet</span><b><?= (int)$job['n_assigned'] ?></b></div>
      <div class="stat"><span class="small muted">Hinweise</span><b><?= (int)$job['n_warn'] ?></b></div>
    </div>
    <?php if ($job['note']): ?><div class="flash flash-warn"><?= h($job['note']) ?></div><?php endif; ?>
    <?php if (in_array($job['status'], ['neu', 'analyse', 'freigegeben', 'uebernahme'], true)): ?>
      <div class="flash flash-ok">Der Server arbeitet gerade daran (<?= h(IMPORT_STATUS[$job['status']]) ?>). Die Seite lädt sich selbst neu.</div>
      <script>setTimeout(() => location.reload(), 6000);</script>
    <?php endif; ?>
    <?php if ($segs && $job['status'] !== 'neu' && $job['status'] !== 'analyse'): ?>
    <form method="post" action="admin.php?a=import_job_save&id=<?= $job['id'] ?>">
      <?= csrf_field() ?>
      <div class="card">
        <h2 style="margin-top:0">Zuordnung</h2>
        <p class="small muted">Jede Zeile ist eine Karte mit den Bildern bis zur nächsten Karte. Unklare Stellen sind markiert. Ändere bei Bedarf das Ziel und gib dann frei.</p>
        <?php foreach ($segs as $sg):
            $first = $sg['files'][0] ?? null;
            $last = $sg['files'] ? end($sg['files']) : null;
            $target = $first['target'] ?? '';
            $cardOnly = !$first && $sg['card'] && $sg['card']['card_kind'] === 'child' ? 'child:' . (int)$sg['card']['card_ref'] : ''; // Karte ohne Fotos danach
            $notes = array_unique(array_filter(array_merge([$sg['card']['note'] ?? null], array_column($sg['files'], 'note'))));
            $done = $sg['files'] && !array_filter($sg['files'], fn($f) => !$f['photo_id']);
            $warn = $notes && !($notes === ['vor der ersten Karte'] && count($sg['files']) <= 5); ?>
        <div class="seg<?= $warn ? ' warn' : '' ?>">
          <?php if ($sg['card']): ?><img class="card-img" src="img.php?if=<?= $sg['card']['id'] ?>" alt="Karte" loading="lazy"><?php else: ?><div class="card-img"></div><?php endif; ?>
          <div style="min-width:0">
            <b><?= $sg['card'] ? h(['child' => 'Kinderkarte', 'group' => 'Gruppenkarte', 'pause' => 'Pause-Karte', 'unknown' => 'Unbekannte Karte'][$sg['card']['card_kind']] ?? '') : 'Vor der ersten Karte' ?></b>
            <span class="small muted">· <?= count($sg['files']) ?> Bilder · <?= h($cardOnly ? $label($cardOnly) . ' · keine Fotos danach' : $label($target)) ?><?= $done ? ' · <span class="badge bezahlt">online</span>' : '' ?></span>
            <?php foreach ($notes as $n): ?><div class="small" style="color:var(--warn)"><?= h($n) ?></div><?php endforeach; ?>
            <div class="strip"><?php foreach (array_slice($sg['files'], 0, 12) as $f): ?><img src="img.php?if=<?= $f['id'] ?>" alt="" loading="lazy" title="<?= h(basename($f['rel_path'])) ?>"><?php endforeach; ?><?= count($sg['files']) > 12 ? '<span class="small muted">+' . (count($sg['files']) - 12) . '</span>' : '' ?></div>
          </div>
          <div>
            <?php if ($editable && $first && !$done): ?>
            <input type="hidden" name="seg_end[<?= (int)$first['seq'] ?>]" value="<?= (int)$last['seq'] ?>">
            <select name="seg[<?= (int)$first['seq'] ?>]" aria-label="Ziel">
              <option value="">— nicht zuordnen —</option>
              <?php foreach (array_unique(array_filter([str_contains($target, '+') ? $target : '', $sg['sib'] ?? ''])) as $sv): ?><option value="<?= h($sv) ?>" <?= $target === $sv ? 'selected' : '' ?>><?= h($label($sv)) ?></option><?php endforeach; ?>
              <?php foreach ($kgIds ?: array_column(rows('SELECT id FROM kindergartens WHERE active = 1'), 'id') as $kid):
                  $kgName = (string)val('SELECT name FROM kindergartens WHERE id = ?', [$kid]); ?>
              <optgroup label="<?= h($kgName) ?>">
                <?php foreach (rows('SELECT * FROM groups_ WHERE kg_id = ? ORDER BY name', [$kid]) as $g): ?><option value="group:<?= $g['id'] ?>" <?= $target === 'group:' . $g['id'] ? 'selected' : '' ?>>Gruppenfoto <?= h($g['name']) ?></option><?php endforeach; ?>
                <?php foreach (rows("SELECT c.*, g.name AS gname FROM children c LEFT JOIN groups_ g ON g.id = c.group_id WHERE c.kg_id = ? ORDER BY g.name, c.card_type DESC, c.last_name, c.id", [$kid]) as $c): ?>
                <option value="child:<?= $c['id'] ?>" <?= $target === 'child:' . $c['id'] ? 'selected' : '' ?>><?= h(child_name($c)) ?> (<?= h($c['gname'] ?? '') ?>)</option>
                <?php endforeach; ?>
              </optgroup>
              <?php endforeach; ?>
            </select>
            <?php if (!empty($sg['sib'])): ?>
            <button class="btn small" name="sib" value="<?= (int)$first['seq'] ?>|<?= h($sg['sib']) ?>" style="margin-top:6px">Beiden Kindern zuordnen</button>
            <?php endif; ?>
            <?php endif; ?>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
      <?php if ($editable): ?>
      <div class="card">
        <div class="actions" style="margin-top:0">
          <button class="btn" name="do" value="publish">Freigeben und online stellen</button>
          <button class="btn ghost" name="do" value="save">Nur speichern</button>
        </div>
      </div>
      <?php endif; ?>
    </form>
    <?php endif; ?>
    <?php if ($editable): ?>
    <div class="card">
      <form method="post" action="admin.php?a=import_job_delete&id=<?= $job['id'] ?>" onsubmit="return confirm('Import-Auftrag entfernen?')" style="display:inline"><?= csrf_field() ?><button class="btn small ghost danger">Auftrag entfernen</button></form>
      <?php if (!(int)val('SELECT COUNT(*) FROM import_files WHERE job_id = ? AND photo_id IS NOT NULL', [$job['id']])): ?>
      <form method="post" action="admin.php?a=import_rescan&id=<?= $job['id'] ?>" style="display:inline"><?= csrf_field() ?><button class="btn small ghost">Ordner neu einlesen</button></form>
      <?php endif; ?>
      <p class="small muted" style="margin-bottom:0">„Neu einlesen“ hilft, wenn du Karten nachfotografiert oder Dateien ergänzt hast.</p>
    </div>
    <?php endif;
    admin_foot();
}

// ---- Automatik -----------------------------------------------------------------------

function view_auto(): void
{
    $hb = (int)setting('worker_heartbeat', '0');
    $smtp = smtp_config();
    $env = smtp_from_env();
    $logs = rows('SELECT * FROM worker_log ORDER BY id DESC LIMIT 30');
    $mails = rows('SELECT * FROM mail_log ORDER BY id DESC LIMIT 30');
    $chk = fn(string $k) => setting($k, '1') === '1' ? 'checked' : '';
    admin_head('Automatik', 'auto');
    ?>
    <h1>Automatik</h1>
    <div class="stats" style="margin-bottom:16px">
      <div class="stat"><span class="small muted">Hintergrunddienst</span><b><?= worker_alive() ? 'läuft' : 'aus' ?></b><span class="small muted"><?= $hb ? 'zuletzt ' . date('d.m. H:i:s', $hb) : 'noch nie gestartet' ?></span></div>
      <div class="stat"><span class="small muted">Import-Ordner</span><b><?= SYNC_IMPORT && is_dir(SYNC_IMPORT) ? 'bereit' : 'fehlt' ?></b><span class="small muted mono"><?= h(SYNC_IMPORT ?: '–') ?></span></div>
      <div class="stat"><span class="small muted">Austausch-Ordner</span><b><?= SYNC_EXCHANGE && is_dir(SYNC_EXCHANGE) ? 'bereit' : 'fehlt' ?></b><span class="small muted mono"><?= h(SYNC_EXCHANGE ?: '–') ?></span></div>
      <div class="stat"><span class="small muted">E-Mail</span><b><?= setting('mail_enabled') === '1' && $smtp['host'] ? 'an' : 'aus' ?></b><span class="small muted"><?= h($smtp['host'] ?: 'kein SMTP-Server') ?></span></div>
    </div>
    <form method="post" action="admin.php?a=auto_save">
      <?= csrf_field() ?>
      <div class="grid2">
        <div class="card">
          <h2 style="margin-top:0">Abläufe</h2>
          <label style="font-weight:400"><input type="checkbox" name="import_auto_publish" <?= $chk('import_auto_publish') ?>> Import ohne Hinweise automatisch übernehmen (online geht die Galerie erst, wenn du sie freigibst)</label>
          <label>Reihenfolge beim Import</label>
          <select name="import_sort"><option value="exif" <?= setting('import_sort', 'exif') === 'exif' ? 'selected' : '' ?>>Aufnahmezeit (EXIF), sonst Dateiname</option><option value="name" <?= setting('import_sort') === 'name' ? 'selected' : '' ?>>Dateiname</option></select>
          <label style="font-weight:400"><input type="checkbox" name="notify_online" <?= $chk('notify_online') ?>> Eltern mit E-Mail (Fragebogen) informieren, sobald die Fotos online sind</label>
          <label>Erinnerung an Eltern ohne Bestellung, Tage vor Bestellschluss</label>
          <input type="text" name="reminder_days" value="<?= h(setting('reminder_days', '7,1')) ?>" placeholder="7,1">
          <label style="font-weight:400"><input type="checkbox" name="auto_close" <?= $chk('auto_close') ?>> Nach Bestellschluss die Bearbeitungsliste in den Austausch-Ordner schreiben</label>
          <label style="font-weight:400"><input type="checkbox" name="auto_deliver" <?= $chk('auto_deliver') ?>> Download-Links verschicken, sobald die Dateien einer Bestellung fertig sind</label>
          <label>Download-Links gelten (Tage)</label><input type="number" name="delivery_days" min="1" value="<?= h(setting('delivery_days', '60')) ?>" style="max-width:120px">
        </div>
        <div class="card">
          <h2 style="margin-top:0">E-Mail</h2>
          <label style="font-weight:400"><input type="checkbox" name="mail_enabled" <?= setting('mail_enabled') === '1' ? 'checked' : '' ?>> E-Mails verschicken</label>
          <label>Benachrichtigungen an dich (neue Bestellungen, Bestellschluss)</label><input type="email" name="admin_email" value="<?= h(setting('admin_email')) ?>">
          <label>Absendername</label><input type="text" name="mail_from_name" value="<?= h(setting('mail_from_name')) ?>" placeholder="<?= h(setting('studio_name')) ?>">
          <?php if ($env): ?>
          <p class="small muted">SMTP kommt aus der Server-Konfiguration (.env): <span class="mono"><?= h($smtp['host'] . ':' . $smtp['port'] . ' · ' . $smtp['from']) ?></span></p>
          <?php else: ?>
          <div class="row">
            <div style="flex:3"><label>SMTP-Server</label><input type="text" name="smtp_host" value="<?= h(setting('smtp_host')) ?>" placeholder="z. B. mail.deinprovider.at"></div>
            <div><label>Port</label><input type="number" name="smtp_port" value="<?= h(setting('smtp_port', '587')) ?>"></div>
            <div><label>Verschlüsselung</label><select name="smtp_secure"><?php foreach (['tls' => 'STARTTLS', 'ssl' => 'SSL/TLS', 'none' => 'keine'] as $k => $l): ?><option value="<?= $k ?>" <?= setting('smtp_secure', 'tls') === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
          </div>
          <div class="row">
            <div><label>Benutzer</label><input type="text" name="smtp_user" value="<?= h(setting('smtp_user')) ?>" autocomplete="off"></div>
            <div><label>Passwort</label><input type="password" name="smtp_pass" value="" placeholder="<?= setting('smtp_pass') !== '' ? '(gespeichert)' : '' ?>" autocomplete="new-password"></div>
          </div>
          <label>Absenderadresse</label><input type="email" name="smtp_from" value="<?= h(setting('smtp_from')) ?>" placeholder="galerie@lotharprokop.com">
          <?php endif; ?>
        </div>
      </div>
      <div class="actions" style="margin:0 0 18px"><button class="btn">Speichern</button></div>
    </form>
    <div class="card">
      <form method="post" action="admin.php?a=mail_test" class="row">
        <?= csrf_field() ?>
        <div><label style="margin-top:0">Testmail senden an</label><input type="email" name="to" value="<?= h(setting('admin_email')) ?>" required></div>
        <div class="shrink"><button class="btn ghost">Senden</button></div>
      </form>
    </div>
    <details class="card" id="texte">
      <summary><b>Mailtexte</b></summary>
      <p class="small muted">Platzhalter: {eltern} {kind} {kunde} {link} {frist} {paket} {studio} – je nach Mail auch {tage} {favoriten} {bestellung} {summe} {zahlung} {bis} {details}. Leer lassen = Standardtext. Die Texte hier gelten für deutschsprachige Eltern. Eltern, die eine andere Sprache gewählt haben, bekommen die mitgelieferte Übersetzung des Standardtexts.</p>
      <form method="post" action="admin.php?a=mail_tpl_save">
        <?= csrf_field() ?>
        <?php foreach (MAIL_TEMPLATES as $k => [$subj, $body]): ?>
        <h3><?= h(MAIL_TEMPLATE_LABELS[$k]) ?></h3>
        <label>Betreff</label><input type="text" name="subj[<?= $k ?>]" value="<?= h(setting('mail_subj_' . $k) ?: $subj) ?>">
        <label>Text</label><textarea name="body[<?= $k ?>]" style="min-height:150px"><?= h(setting('mail_body_' . $k) ?: $body) ?></textarea>
        <?php endforeach; ?>
        <div class="actions"><button class="btn">Mailtexte speichern</button></div>
      </form>
    </details>
    <div class="grid2">
      <div class="card">
        <h2 style="margin-top:0">Protokoll</h2>
        <?php if (!$logs): ?><p class="muted">Noch keine Einträge.</p><?php else: ?>
        <div class="tablewrap" style="max-height:420px;overflow:auto"><table>
          <?php foreach ($logs as $l): ?><tr><td class="small nowrap muted"><?= h(date('d.m. H:i', strtotime($l['ts'] . ' UTC'))) ?></td><td class="small<?= $l['level'] === 'error' ? '" style="color:var(--bad)' : '' ?>"><?= h($l['msg']) ?></td></tr><?php endforeach; ?>
        </table></div>
        <?php endif; ?>
      </div>
      <div class="card">
        <h2 style="margin-top:0">Verschickte Mails</h2>
        <?php if (!$mails): ?><p class="muted">Noch keine Mails.</p><?php else: ?>
        <div class="tablewrap" style="max-height:420px;overflow:auto"><table>
          <?php foreach ($mails as $m): ?><tr><td class="small nowrap muted"><?= h(date('d.m. H:i', strtotime($m['created_at'] . ' UTC'))) ?></td>
            <td class="small"><?= h($m['subject']) ?><br><span class="muted"><?= h($m['to_addr']) ?></span><?= $m['ok'] ? '' : '<br><span style="color:var(--bad)">' . h($m['error']) . '</span>' ?></td></tr><?php endforeach; ?>
        </table></div>
        <?php endif; ?>
      </div>
    </div>
    <?php
    admin_foot();
}

/** Druckliste nach dem Bestellschluss: alle ausgewählten Fotos und die Stückliste (welches Foto in welchem Format wie oft). */
function view_print_parts(array $kg): void
{
    $photos = ordered_photos((int)$kg['id']);
    $parts = [];
    $sum = [];
    foreach (lab_rows((int)$kg['id'], ['offen', 'bezahlt', 'in_produktion', 'ausgeliefert']) as $r) {
        $code = is_digital_code($r['code']) ? 'Datei' : str_replace('x', '×', $r['code']);
        $k = $r['photo_orig_name'];
        $parts[$k]['photo_id'] = $r['photo_id'];
        $parts[$k]['group'] = $r['group_name'];
        $parts[$k]['codes'][$code] = ($parts[$k]['codes'][$code] ?? 0) + (int)$r['n'];
        $parts[$k]['orders'][$r['order_no']] = true;
        $sum[$code] = ($sum[$code] ?? 0) + (int)$r['n'];
    }
    ksort($parts, SORT_NATURAL | SORT_FLAG_CASE);
    ksort($sum);
    ?><!doctype html>
<html lang="de"><head><meta charset="utf-8"><title>Fotoliste <?= h($kg['name']) ?></title>
<style>
  @page{size:A4;margin:12mm}
  body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Helvetica,Arial,sans-serif;font-size:10pt;color:#111;margin:0 auto;max-width:186mm;padding:8mm 0}
  .studio{font-size:9pt;letter-spacing:.08em;text-transform:uppercase;color:#555}
  h1{font-size:16pt;margin:1mm 0} h2{font-size:13pt;margin:8mm 0 2mm} .muted{color:#555} .small{font-size:8.5pt}
  table{width:100%;border-collapse:collapse} th,td{border:.25mm solid #999;padding:1.4mm 2mm;text-align:left;vertical-align:middle} th{background:#eee;font-size:8.5pt}
  tr{page-break-inside:avoid} td.n{text-align:right;white-space:nowrap} img{height:16mm;border-radius:1mm;display:block}
  .sum span{display:inline-block;border:.25mm solid #999;border-radius:2mm;padding:1mm 3mm;margin:0 2mm 2mm 0;font-size:11pt}
  .sec2{page-break-before:always}
  .bar{margin-bottom:6mm;font-size:13px} @media print{.bar{display:none}body{padding:0}}
</style></head><body>
<div class="bar"><button onclick="print()">Drucken</button><?= pdf_here() ?></div>
<div class="studio"><?= h(setting('studio_name')) ?></div>
<h1>Fotoliste <?= h($kg['name']) ?></h1>
<p class="muted">Stand <?= date('d.m.Y H:i') ?> · <?= count($photos) ?> ausgewählte Fotos · stornierte Bestellungen zählen nicht</p>
<h2>Stückzahlen gesamt</h2>
<p class="sum"><?php foreach ($sum as $code => $n): ?><span><b><?= (int)$n ?>×</b> <?= h($code) ?></span><?php endforeach; ?></p>
<h2>1. Alle ausgewählten Fotos</h2>
<table><tr><th></th><th>Datei</th><th>Gruppe</th><th>Kind</th><th>Bestellungen</th></tr>
<?php foreach ($photos as $i => $r): ?>
  <tr><td class="n"><?= $i + 1 ?></td><td><b><?= h($r['file']) ?></b></td><td><?= h($r['group']) ?></td><td><?= $r['is_group'] ? 'Gruppenfoto' : h($r['child']) ?></td><td class="small"><?= h(implode(', ', $r['orders'])) ?></td></tr>
<?php endforeach; ?>
</table>
<div class="sec2">
<h2>2. Stückliste: welches Foto in welchem Format</h2>
<table><tr><th></th><th>Datei</th><th>Gruppe</th><th>Format / Produkt</th><th class="n">Stück</th></tr>
<?php foreach ($parts as $file => $r): $first = true; foreach ($r['codes'] as $code => $n): ?>
  <tr><?php if ($first): ?><td rowspan="<?= count($r['codes']) ?>"><?php if ($r['photo_id']): ?><img src="img.php?id=<?= (int)$r['photo_id'] ?>&s=a" alt=""><?php endif; ?></td><td rowspan="<?= count($r['codes']) ?>"><b><?= h($file) ?></b><br><span class="small muted"><?= h(implode(', ', array_keys($r['orders']))) ?></span></td><td rowspan="<?= count($r['codes']) ?>"><?= h($r['group']) ?></td><?php endif; ?>
    <td><?= h($code) ?></td><td class="n"><b><?= (int)$n ?></b></td></tr>
<?php $first = false; endforeach; endforeach; ?>
</table>
</div>
</body></html>
<?php
}

/** Link auf die PDF-Fassung einer Druckansicht („admin.php?a=cards&id=1“ → „admin.php?a=pdf&of=cards&id=1“). */
function pdf_href(string $href): string
{
    return preg_replace('/^admin\.php\?a=([a-z_]+)/', 'admin.php?a=pdf&of=$1', $href);
}

function pdf_btn(string $href, string $label = 'PDF'): string
{
    return '<a class="btn ghost" href="' . h(pdf_href($href)) . '">' . h($label) . '</a>';
}

function view_system(): void
{
    $cur = app_version();
    $latest = latest_version(isset($_GET['check']));
    $latestTest = latest_version(isset($_GET['check']), 'test');
    $ch = update_channel();
    $onTest = $ch['channel'] === 'test';
    $us = update_status();
    $log = is_file(DATA_DIR . '/update.log') ? (string)file_get_contents(DATA_DIR . '/update.log') : '';
    $log = preg_replace('/\e\[[0-9;]*m|\[[0-9;]*m(?=\S)/', '', $log); // Farbcodes aus älteren Protokollen
    $free = fn(string $d) => is_dir($d) ? round((float)@disk_free_space($d) / 1e9, 1) . ' GB frei von ' . round((float)@disk_total_space($d) / 1e9, 1) . ' GB' : 'nicht vorhanden';
    $bk = glob(MEDIA_DIR . '/backup/picselect-*.sqlite.gz') ?: [];
    sort($bk);
    $lastBk = $bk ? end($bk) : null;
    $running = $us && in_array($us[0], ['wartet', 'laeuft'], true) && time() - $us[1] < 1800;
    $since = $onTest && $ch['since'] ? gmdate('Y-m-d H:i:s', $ch['since']) : null;
    $newOrders = $since ? (int)val('SELECT COUNT(*) FROM orders WHERE created_at >= ?', [$since]) : 0;
    $newRegs = $since ? (int)val('SELECT COUNT(*) FROM children WHERE registered_at >= ? OR claimed_at >= ?', [$since, $since]) : 0;
    $schemaNow = (int)db()->query('PRAGMA user_version')->fetchColumn();
    $promoted = $onTest && $latest !== null && $latest === $cur; // ausprobierte Version wurde am Mac zur Hauptversion freigegeben
    $btn = function (string $mode, string $label, string $confirm, bool $primary = true, string $extra = ''): string {
        return '<form method="post" action="admin.php?a=system_update" style="margin:0" onsubmit="return confirm(' . h(json_encode($confirm, JSON_UNESCAPED_UNICODE)) . ')">' . csrf_field()
            . '<input type="hidden" name="mode" value="' . h($mode) . '"><button class="btn' . ($primary ? '' : ' ghost') . '"' . $extra . '>' . $label . '</button></form>';
    };
    admin_head('System', 'system');
    ?>
    <h1>System</h1>
    <div class="grid2">
      <div class="card">
        <h2 style="margin-top:0">Update</h2>
        <?php
        $vPrev = $ch['main_version'] ?: '?';
        $notes = function (array $n, string $title): string {
            return $n ? '<div class="small" style="margin:.4em 0 .8em"><b>' . h($title) . '</b><ul style="margin:.3em 0 0;padding-left:1.2em">' . implode('', array_map(fn($l) => '<li>' . h($l) . '</li>', $n)) . '</ul></div>' : '';
        };
        ?>
        <?php if ($onTest): ?>
        <div class="flash flash-warn">Zum Ausprobieren läuft <b>Version <?= h($cur) ?></b><?= $ch['since'] ? ' seit ' . date('d.m.Y H:i', $ch['since']) : '' ?>. Davor lief <b>Version <?= h($vPrev) ?></b> als Hauptversion.</div>
        <?= $notes(version_notes($cur), 'Neu in Version ' . $cur . ':') ?>
        <?php endif; ?>
        <table>
          <tr><td>Installiert</td><td><b class="mono">Version <?= h($cur) ?></b> <span class="badge<?= $onTest ? ' offen' : ' bezahlt' ?>"><?= $onTest ? 'zum Ausprobieren' : 'Hauptversion' ?></span></td></tr>
          <tr><td>Hauptversion auf GitHub</td><td><b class="mono"><?= $latest ? 'Version ' . h($latest) : 'unbekannt' ?></b></td></tr>
          <tr><td>Zum Ausprobieren auf GitHub</td><td><b class="mono"><?= $latestTest ? 'Version ' . h($latestTest) : 'keine' ?></b></td></tr>
        </table>
        <p class="small"><a href="admin.php?a=system&check=1">jetzt prüfen</a></p>
        <?php if ($us): ?><p>Letztes Update: <span class="badge <?= ['fertig' => 'bezahlt', 'fehler' => 'storniert'][$us[0]] ?? 'offen' ?>"><?= h(['wartet' => 'wartet auf Start', 'laeuft' => 'läuft', 'fertig' => 'fertig', 'fehler' => 'Fehler'][$us[0]]) ?></span> <span class="small muted"><?= date('d.m.Y H:i', $us[1]) ?></span></p><?php endif; ?>
        <?php if ($running): ?>
          <div class="flash flash-ok">Das Update läuft. Die Seite ist dabei kurz nicht erreichbar (1–3 Minuten) und lädt sich danach selbst neu.</div>
          <script>setTimeout(function(){ location.reload(); }, 15000);</script>
        <?php elseif (!$onTest): ?>
          <?php if ($latest && version_compare($latest, $cur, '>')): ?><?= $notes(version_notes($latest, 'main'), 'Neu in Version ' . $latest . ':') ?><?php endif; ?>
          <div class="actions">
            <?= $btn('main', $latest && version_compare($latest, $cur, '>') ? 'Auf Version ' . h($latest) . ' aktualisieren' : 'Version ' . h($cur) . ' neu installieren', 'Jetzt Version ' . ($latest ?? $cur) . ' als Hauptversion installieren? Vorher wird die Datenbank gesichert.', (bool)($latest && version_compare($latest, $cur, '>'))) ?>
          </div>
          <?php if ($latestTest && $latestTest !== $cur): ?>
          <h3>Version <?= h($latestTest) ?> ausprobieren</h3>
          <?= $notes(version_notes($latestTest, 'test'), 'Neu in Version ' . $latestTest . ':') ?>
          <div class="actions"><?= $btn('test', 'Version ' . h($latestTest) . ' ausprobieren', "Version $latestTest zum Ausprobieren installieren?\n\nDie Datenbank wird vorher extra gesichert. Gefällt dir Version $latestTest nicht, kommst du mit einem Klick zu Version $cur zurück. Eltern sehen in dieser Zeit Version $latestTest.", false) ?></div>
          <?php endif; ?>
        <?php else: ?>
          <?php if ($promoted): ?>
          <div class="flash flash-ok"><b>Version <?= h($cur) ?></b> ist auf GitHub jetzt die Hauptversion. Stell hier um – die Daten bleiben, wie sie sind.</div>
          <div class="actions"><?= $btn('main', 'Version ' . h($cur) . ' als Hauptversion übernehmen', 'Version ' . $cur . ' als Hauptversion übernehmen? Die Daten bleiben unverändert.') ?></div>
          <?php else: ?>
          <h3>Gefällt dir Version <?= h($cur) ?>?</h3>
          <p class="small" style="margin-top:0"><b>Ja:</b> am Mac im Ordner PicSelect-Upload <b>„2 Ausprobierte Version freigeben“</b> starten. Danach erscheint hier „Version <?= h($cur) ?> als Hauptversion übernehmen“.</p>
          <?php if ($latestTest && $latestTest !== $cur): ?>
          <?= $notes(version_notes($latestTest, 'test'), 'Neu in Version ' . $latestTest . ':') ?>
          <div class="actions"><?= $btn('test', 'Version ' . h($latestTest) . ' ausprobieren', "Version $latestTest zum Ausprobieren installieren? Der Stand von Version $vPrev bleibt für die Rückkehr gemerkt.", false) ?></div>
          <?php endif; ?>
          <p class="small"><b>Nein:</b> zurück zu <b class="mono">Version <?= h($latest ?? $vPrev) ?></b>.</p>
          <?php
          // 2.12: Wurde die Datenbank nur ERWEITERT (neue Tabellen), läuft die alte Version damit unverändert – dann ist „Daten behalten“ der richtige Weg.
          $schemaChanged = $schemaNow > (int)$ch['schema'];
          $additive = $schemaChanged && count(array_diff(range((int)$ch['schema'] + 1, $schemaNow), SCHEMA_ADDITIVE)) === 0;
          $keepFirst = !$schemaChanged || $additive;
          $realData = $newOrders + $newRegs > 0;
          $lose = "Seitdem: $newOrders Bestellungen, $newRegs Anmeldungen. Diese gehen dabei verloren (der Stand wird aber als Sicherung aufgehoben).";
          $restoreConfirm = ($realData ? "ACHTUNG: Seit dem Umstieg sind echte Daten dazugekommen – $newOrders Bestellungen und $newRegs Anmeldungen. Sie wären danach aus dem laufenden System weg.\n\n" . ($keepFirst ? "Empfohlen ist „Daten behalten“.\n\n" : '') : '')
              . "Zurück zu Version " . ($latest ?? $vPrev) . " und die Datenbank auf den Stand vom " . ($ch['since'] ? date('d.m.Y H:i', $ch['since']) : '?') . " zurücksetzen?\n\n" . $lose;
          ?>
          <div class="actions">
            <?= $btn('main', 'Zurück zu Version ' . h($latest ?? $vPrev) . ', Daten behalten', "Zurück zu Version " . ($latest ?? $vPrev) . ", alle Daten seit dem Umstieg bleiben?" . ($schemaChanged && !$additive ? "\n\nAchtung: Version $cur hat die Datenbank umgebaut. Version " . ($latest ?? $vPrev) . " kommt damit meist zurecht, sicherer ist aber „Datenbank zurücksetzen“." : ''), $keepFirst) ?>
            <?php if ($ch['backup'] !== ''): ?>
            <?= $btn('restore', 'Zurück zu Version ' . h($latest ?? $vPrev) . ', Datenbank zurücksetzen', $restoreConfirm, !$keepFirst && !$realData) ?>
            <?php endif; ?>
          </div>
          <?php if ($realData): ?><div class="flash flash-warn small" style="margin-top:8px"><b>Echte Daten seit dem Umstieg:</b> <?= $newOrders ?> Bestellungen, <?= $newRegs ?> Anmeldungen. „Datenbank zurücksetzen“ würde sie aus dem laufenden System nehmen<?= $keepFirst ? ' – nimm „Daten behalten“' : '' ?>.</div><?php endif; ?>
          <p class="small muted">Seit dem Umstieg auf Version <?= h($cur) ?>: <b><?= $newOrders ?></b> Bestellungen und <b><?= $newRegs ?></b> Anmeldungen.<?= !$schemaChanged ? ' Die Datenbank wurde nicht umgebaut, „Daten behalten“ ist gefahrlos.' : ($additive ? ' Version ' . h($cur) . ' hat nur neue Tabellen dazugelegt (Stand ' . (int)$ch['schema'] . ' → ' . $schemaNow . '), die alte Version läuft damit unverändert – „Daten behalten“ ist gefahrlos.' : ' Version ' . h($cur) . ' hat die Datenbank umgebaut (Stand ' . (int)$ch['schema'] . ' → ' . $schemaNow . '), deshalb ist Zurücksetzen empfohlen.') ?></p>
          <?php endif; ?>
        <?php endif; ?>
        <p class="small muted">Ein Update holt das Programm von GitHub, sichert vorher die Datenbank und baut die Container neu. Fotos und Einstellungen bleiben erhalten.</p>
      </div>
      <div class="card">
        <h2 style="margin-top:0">Speicher</h2>
        <table>
          <tr><td>Medien-Platte (NAS)</td><td><?= MEDIA_OK ? '<span class="badge bezahlt">eingebunden</span>' : '<span class="badge storniert">fehlt</span>' ?><br><span class="small muted mono"><?= h(MEDIA_DIR) ?> · <?= h($free(MEDIA_DIR)) ?></span></td></tr>
          <tr><td>Datenbank (lokal)</td><td><span class="small muted mono"><?= h(DATA_DIR) ?> · <?= h($free(DATA_DIR)) ?></span></td></tr>
          <tr><td>Letzte Sicherung</td><td><?= $lastBk ? h(date('d.m.Y H:i', (int)filemtime($lastBk))) . ' <span class="small muted">(' . count($bk) . ' Sicherungen auf dem NAS)</span>' : '<span class="badge">keine gefunden</span>' ?></td></tr>
        </table>
        <p class="small muted">Fotos, fertige Dateien und Vorschauen liegen auf der Medien-Platte, die Datenbank auf der Systemplatte der VM. Sie wird stündlich auf die Medien-Platte gesichert (48 Stunden stündlich, danach eine pro Tag).</p>
      </div>
    </div>
    <div class="card"><h2 style="margin-top:0">Protokoll der Admin-Aktionen</h2>
      <table><?php foreach (rows('SELECT * FROM admin_log ORDER BY id DESC LIMIT 8') as $l): ?><tr><td class="small nowrap"><?= h(date('d.m. H:i', strtotime($l['ts'] . ' UTC'))) ?></td><td class="small"><?= h($l['admin_name']) ?></td><td class="small"><?= h($l['action']) ?></td><td class="small muted"><?= h((string)$l['ref']) ?></td></tr><?php endforeach; ?></table>
      <div class="actions"><a class="btn small ghost" href="admin.php?a=log">Ganzes Protokoll</a></div></div>
    <?php if ($log !== ''): ?>
    <div class="card"><h2 style="margin-top:0">Protokoll des letzten Updates</h2><pre class="log"><?= h(mb_substr($log, -12000)) ?></pre></div>
    <?php endif; ?>
    <?php
    admin_foot();
}

// ---- Preiskalkulation: Prognose gegen echte Bestellungen -----------------------------------

const CALC_DEFAULTS = ['part' => 80, 'sG' => 15, 'sS' => 50, 'sP' => 35, 'digS' => 15, 'digP' => 30, 'extra' => 6.0];
const CALC_LABELS = [
    'part' => ['Bestellquote', '% der Kinder'], 'sG' => ['Anteil Gruppenbild', '% der Besteller'], 'sS' => ['Anteil Standard', '% der Besteller'],
    'sP' => ['Anteil Premium', '% der Besteller'], 'digS' => ['Datei-Upgrade bei Standard', '%'], 'digP' => ['Datei-Upgrade bei Premium', '%'],
    'extra' => ['Einzelkäufe je Besteller', '€ (Überhang, Nachbestellung, „Noch ein Abzug“)'],
];

function calc_params(): array
{
    $p = json_decode(setting('calc_params', ''), true);
    return array_merge(CALC_DEFAULTS, is_array($p) ? array_intersect_key($p, CALC_DEFAULTS) : []);
}

/** Preise der Vorlage: Gruppenbild (0 Wunschfotos), Standard (1), Premium (mehr) – jeweils das erste aktive Paket. */
function calc_prices(): array
{
    $pr = ['G' => 0, 'S' => 0, 'P' => 0, 'dS' => 0, 'dP' => 0];
    foreach (rows('SELECT * FROM packages WHERE group_id IS NULL AND active = 1 ORDER BY sort, price_cents, id') as $pk) {
        $k = (int)$pk['n_photos'] === 0 ? 'G' : ((int)$pk['n_photos'] === 1 ? 'S' : 'P');
        if (!$pr[$k]) {
            $pr[$k] = (int)$pk['price_cents'] / 100;
            if ($k !== 'G') {
                $pr['d' . $k] = (int)($pk['digital_price_cents'] ?? 0) / 100;
            }
        }
    }
    return $pr;
}

/** Echte Zahlen je Kunde (für Prognose-Vergleich und Kalibrierung). */
function calc_actuals(): array
{
    $out = [];
    foreach (rows('SELECT * FROM kindergartens ORDER BY COALESCE(shoot_date, created_at)') as $kg) {
        $id = (int)$kg['id'];
        $kids = (int)($kg['expected'] ?: val('SELECT SUM(expected) FROM groups_ WHERE kg_id = ?', [$id]))
            ?: (int)val('SELECT COUNT(*) FROM children c WHERE c.kg_id = ? AND (EXISTS (SELECT 1 FROM photos p WHERE p.child_id = c.id) OR ' . SQL_REGISTERED . ')', [$id]);
        $orders = rows("SELECT o.id, o.created_at, o.total_cents,
                (SELECT pk.n_photos FROM order_items i JOIN packages pk ON pk.id = i.package_id WHERE i.order_id = o.id AND i.kind = 'package' LIMIT 1) AS np,
                (SELECT SUM(unit_cents * qty) FROM order_items i WHERE i.order_id = o.id AND i.kind = 'package') AS pkg_c,
                (SELECT SUM(unit_cents * qty) FROM order_items i WHERE i.order_id = o.id AND i.kind = 'addon') AS dig_c
            FROM orders o WHERE o.kg_id = ? AND o.status <> 'storniert' ORDER BY o.created_at", [$id]);
        if (!$kids && !$orders) {
            continue;
        }
        $a = ['id' => $id, 'name' => $kg['name'], 'kids' => $kids, 'closed' => !empty($kg['closed_at']), 'start' => $kg['published_at'] ?: ($orders[0]['created_at'] ?? null),
            'end' => $kg['order_deadline'], 'orders' => 0, 'G' => 0, 'S' => 0, 'P' => 0, 'digS' => 0, 'digP' => 0, 'rev' => 0, 'pkgRev' => 0, 'digRev' => 0, 'events' => []];
        foreach ($orders as $o) {
            $a['rev'] += (int)$o['total_cents'] / 100;
            $a['pkgRev'] += (int)$o['pkg_c'] / 100;
            $a['digRev'] += (int)$o['dig_c'] / 100;
            $kind = $o['np'] === null ? null : ((int)$o['np'] === 0 ? 'G' : ((int)$o['np'] === 1 ? 'S' : 'P'));
            if ($kind) {
                $a['orders']++;
                $a[$kind]++;
                if ((int)$o['dig_c'] && $kind !== 'G') {
                    $a['dig' . $kind]++;
                }
            }
            $a['events'][] = [substr((string)$o['created_at'], 0, 10), (int)$o['total_cents'] / 100, $kind ? 1 : 0, (int)$o['dig_c'] ? 1 : 0];
        }
        $out[] = $a;
    }
    return $out;
}

/** Kennzahlen aus abgeschlossenen Kunden (für „Prognose anpassen“). */
function calc_calibrated(array $actuals): ?array
{
    $c = array_filter($actuals, fn($a) => $a['closed'] && $a['orders'] > 0 && $a['kids'] > 0);
    if (!$c) {
        return null;
    }
    $sum = fn(string $k) => array_sum(array_column($c, $k));
    $o = max(1, $sum('orders'));
    return [
        'part' => round(min(100, $o / max(1, $sum('kids')) * 100)), 'sG' => round($sum('G') / $o * 100), 'sS' => round($sum('S') / $o * 100), 'sP' => round($sum('P') / $o * 100),
        'digS' => $sum('S') ? round($sum('digS') / $sum('S') * 100) : CALC_DEFAULTS['digS'], 'digP' => $sum('P') ? round($sum('digP') / $sum('P') * 100) : CALC_DEFAULTS['digP'],
        'extra' => round(max(0, $sum('rev') - $sum('pkgRev') - $sum('digRev')) / $o, 2), 'n' => count($c),
    ];
}

function view_calc(): void
{
    $par = calc_params();
    $pr = calc_prices();
    $act = calc_actuals();
    $cal = calc_calibrated($act);
    $sel = (int)($_GET['kg'] ?? 0);
    if (!$sel && $act) {
        $sel = (int)end($act)['id'];
    }
    admin_head('Preiskalkulation', 'calc');
    ?>
    <h1>Preiskalkulation</h1>
    <p class="muted">Prognose aus deinen Annahmen und den aktuellen Paketpreisen der Vorlage, verglichen mit den echten Bestellungen. So siehst du, wo Annahme und Wirklichkeit auseinanderlaufen – je Kennzahl, im Verlauf der Bestellphase und über alle Kunden.</p>
    <div class="grid2">
      <div class="card">
        <h2 style="margin-top:0">Annahmen</h2>
        <form method="post" action="admin.php?a=calc_save">
          <?= csrf_field() ?>
          <div class="tablewrap"><table>
            <?php foreach (CALC_LABELS as $k => [$l, $u]): ?>
            <tr><td><label for="c_<?= $k ?>" style="margin:0"><?= h($l) ?></label><span class="small muted"><?= h($u) ?></span></td>
              <td class="right" style="width:110px"><input type="number" step="<?= $k === 'extra' ? '0.5' : '1' ?>" min="0" max="<?= $k === 'extra' ? 500 : 100 ?>" id="c_<?= $k ?>" name="<?= $k ?>" value="<?= h((string)$par[$k]) ?>" data-calc></td>
              <td class="small muted nowrap"><?= $cal ? 'echt: ' . h((string)$cal[$k]) : '' ?></td></tr>
            <?php endforeach; ?>
          </table></div>
          <p class="small muted">Die Anteile Gruppenbild + Standard + Premium werden auf 100 % gerechnet. Preise aus der Vorlage: Gruppenbild <?= money((int)round($pr['G'] * 100)) ?>, Standard <?= money((int)round($pr['S'] * 100)) ?> (+ <?= money((int)round($pr['dS'] * 100)) ?> Datei), Premium <?= money((int)round($pr['P'] * 100)) ?> (+ <?= money((int)round($pr['dP'] * 100)) ?> Datei).</p>
          <div class="actions"><button class="btn">Annahmen speichern</button>
            <?php if ($cal): ?><button class="btn ghost" name="calibrate" value="1">Aus <?= $cal['n'] ?> abgeschlossenen <?= $cal['n'] === 1 ? 'Kunden' : 'Kunden' ?> übernehmen</button><?php endif; ?>
            <button class="btn ghost" name="reset" value="1">Standardwerte</button></div>
        </form>
      </div>
      <div class="card">
        <h2 style="margin-top:0">Prognose je Kind</h2>
        <div id="perKid"></div>
        <label for="nk">Rechnen für</label>
        <div class="row"><div><input type="number" id="nk" min="1" max="2000" value="80"></div><div class="shrink" style="align-self:center">Kinder</div></div>
        <div id="perKg" style="margin-top:10px"></div>
      </div>
    </div>
    <?php if (!$act): ?><div class="card"><p class="muted" style="margin:0">Noch keine Kunden mit Bestellungen – die Grafiken erscheinen mit den ersten Bestellungen.</p></div><?php else: ?>
    <div class="card">
      <div class="grphead"><h2 style="margin:0">Verlauf der Bestellphase</h2>
        <select id="kgSel" aria-label="Kunde"><?php foreach ($act as $a): ?><option value="<?= $a['id'] ?>" <?= $a['id'] === $sel ? 'selected' : '' ?>><?= h($a['name']) ?></option><?php endforeach; ?></select>
        <select id="metSel" aria-label="Kennzahl"><option value="rev">Umsatz</option><option value="orders">Bestellungen</option><option value="dig">Datei-Upgrades</option></select></div>
      <div id="chartTime" class="chart"></div>
      <p class="small muted">Linie: echt (kumuliert je Tag). Gestrichelt: Prognose, verteilt über die Bestellphase nach dem Verlauf der abgeschlossenen Kunden (ohne diese ein üblicher Verlauf: viele Bestellungen in den ersten Tagen und kurz vor Bestellschluss).</p>
    </div>
    <div class="grid2">
      <div class="card"><h2 style="margin-top:0">Kennzahlen: Prognose und echt</h2><div id="chartMetrics" class="chart"></div></div>
      <div class="card"><h2 style="margin-top:0">Über alle Kunden</h2><div id="chartKgs" class="chart"></div><p class="small muted">Abweichung des Umsatzes von der Prognose in %. Laufende Kunden sind heller.</p></div>
    </div>
    <?php endif; ?>
    <script>
    (function(){
      const PR = <?= json_encode($pr) ?>, ACT = <?= json_encode($act, JSON_UNESCAPED_UNICODE) ?>;
      const $ = id => document.getElementById(id), eur = v => v.toLocaleString('de-AT', {style: 'currency', currency: 'EUR', maximumFractionDigits: v >= 1000 ? 0 : 2});
      const par = () => { const o = {}; document.querySelectorAll('[data-calc]').forEach(i => o[i.name] = parseFloat(i.value) || 0); const s = o.sG + o.sS + o.sP || 1; o.sG /= s; o.sS /= s; o.sP /= s; return o; };
      // Erwartung je Kind
      function perKid(p){ const q = p.part / 100;
        const r = {orders: q, G: q * p.sG, S: q * p.sS, P: q * p.sP, dig: q * (p.sS * p.digS + p.sP * p.digP) / 100};
        r.rev = q * (p.sG * PR.G + p.sS * (PR.S + p.digS / 100 * PR.dS) + p.sP * (PR.P + p.digP / 100 * PR.dP) + p.extra);
        r.avg = q ? r.rev / q : 0; return r; }
      // Anteil der Bestellungen bis zum Zeitpunkt x (0…1) der Bestellphase
      const closed = ACT.filter(a => a.closed && a.start && a.end && a.events.length >= 5);
      function shareAt(x){ if (closed.length) { let s = 0; closed.forEach(a => { const t0 = Date.parse(a.start.slice(0, 10)), t1 = Date.parse(a.end) + 864e5, n = a.events.length;
          s += a.events.filter(e => (Date.parse(e[0]) - t0) / (t1 - t0) <= x).length / n; }); return s / closed.length; }
        return 0.55 * (1 - Math.exp(-6 * x)) / (1 - Math.exp(-6)) + 0.45 * Math.pow(x, 5); }
      const NS = 'http://www.w3.org/2000/svg';
      const el = (n, a, p) => { const e = document.createElementNS(NS, n); for (const k in a) e.setAttribute(k, a[k]); if (p) p.appendChild(e); return e; };
      function svg(box, w, h){ box.innerHTML = ''; return el('svg', {viewBox: `0 0 ${w} ${h}`, width: '100%', role: 'img'}, box); }
      function text(s, x, y, t, a){ const e = el('text', Object.assign({x, y, 'font-size': 11, fill: 'var(--muted)'}, a || {}), s); e.textContent = t; return e; }
      function drawTime(){ const a = ACT.find(k => String(k.id) === $('kgSel').value); if (!a) return;
        const m = $('metSel').value, f = perKid(par()), tot = (m === 'rev' ? f.rev : m === 'orders' ? f.orders : f.dig) * (a.kids || 0);
        const t0 = Date.parse((a.start || (a.events[0] || ['2000-01-01'])[0]).slice(0, 10)), t1 = a.end ? Date.parse(a.end) + 864e5 : Math.max(Date.now(), t0 + 14 * 864e5);
        const days = Math.max(1, Math.round((t1 - t0) / 864e5)), W = 640, H = 260, L = 56, B = 28, T = 12, R = 12;
        const real = [], fc = []; let cum = 0, ei = 0; const ev = a.events.slice().sort((x, y) => x[0] < y[0] ? -1 : 1), today = Date.now();
        for (let d = 0; d <= days; d++) { const t = t0 + d * 864e5; while (ei < ev.length && Date.parse(ev[ei][0]) <= t) { cum += m === 'rev' ? ev[ei][1] : m === 'orders' ? ev[ei][2] : ev[ei][3]; ei++; }
          if (t <= today + 864e5) real.push([d, cum]); fc.push([d, tot * shareAt(d / days)]); }
        const max = Math.max(1, tot, cum) * 1.08, X = d => L + (W - L - R) * d / days, Y = v => T + (H - T - B) * (1 - v / max);
        const s = svg($('chartTime'), W, H);
        for (let i = 0; i <= 4; i++) { const v = max * i / 4; el('line', {x1: L, x2: W - R, y1: Y(v), y2: Y(v), stroke: 'var(--line)'}, s); text(s, L - 6, Y(v) + 4, m === 'rev' ? eur(v) : Math.round(v), {'text-anchor': 'end'}); }
        [0, Math.round(days / 2), days].forEach(d => text(s, X(d), H - 8, new Date(t0 + d * 864e5).toLocaleDateString('de-AT', {day: '2-digit', month: '2-digit'}), {'text-anchor': 'middle'}));
        el('polyline', {points: fc.map(p => X(p[0]) + ',' + Y(p[1])).join(' '), fill: 'none', stroke: 'var(--muted)', 'stroke-width': 2, 'stroke-dasharray': '5 4'}, s);
        if (real.length) el('polyline', {points: real.map(p => X(p[0]) + ',' + Y(p[1])).join(' '), fill: 'none', stroke: 'var(--accent)', 'stroke-width': 2.5}, s);
        const last = real[real.length - 1], fNow = last ? fc[last[0]][1] : 0;
        if (last) { el('circle', {cx: X(last[0]), cy: Y(last[1]), r: 4, fill: 'var(--accent)'}, s);
          const dv = fNow ? Math.round((last[1] / fNow - 1) * 100) : 0; text(s, Math.min(X(last[0]) + 8, W - 150), Y(last[1]) - 8, 'echt ' + (m === 'rev' ? eur(last[1]) : Math.round(last[1])) + (fNow ? ' (' + (dv >= 0 ? '+' : '') + dv + ' %)' : ''), {fill: 'var(--ink)', 'font-weight': 700}); }
        text(s, W - R, Y(tot) - 6, 'Prognose ' + (m === 'rev' ? eur(tot) : Math.round(tot)), {'text-anchor': 'end'});
        drawMetrics(a, f); }
      function drawMetrics(a, f){ const o = Math.max(1, a.orders), rows = [
          ['Bestellquote', f.orders * 100, a.kids ? a.orders / a.kids * 100 : 0, '%'], ['Gruppenbild', f.G / (f.orders || 1) * 100, a.G / o * 100, '%'],
          ['Standard', f.S / (f.orders || 1) * 100, a.S / o * 100, '%'], ['Premium', f.P / (f.orders || 1) * 100, a.P / o * 100, '%'],
          ['Datei-Upgrade', f.dig / (f.orders || 1) * 100, (a.digS + a.digP) / o * 100, '%'], ['Ø Bestellwert', f.avg, a.orders ? a.rev / a.orders : 0, '€']];
        const W = 420, rh = 34, H = rows.length * rh + 22, L = 110, R = 64, s = svg($('chartMetrics'), W, H);
        rows.forEach((r, i) => { const max = Math.max(r[1], r[2], r[3] === '%' ? 100 : 1), y = 18 + i * rh, X = v => (W - L - R) * v / max;
          text(s, 0, y + 12, r[0], {fill: 'var(--ink)'});
          el('rect', {x: L, y: y, width: Math.max(1, X(r[1])), height: 10, fill: 'var(--line)'}, s);
          el('rect', {x: L, y: y + 12, width: Math.max(1, X(r[2])), height: 10, fill: 'var(--accent)'}, s);
          const fmt = v => r[3] === '€' ? eur(v) : Math.round(v) + ' %'; text(s, W - R + 6, y + 9, fmt(r[1])); text(s, W - R + 6, y + 21, fmt(r[2]), {fill: 'var(--ink)', 'font-weight': 700}); });
        text(s, L, 10, '▬ Prognose', {}); text(s, L + 80, 10, '▬ echt', {fill: 'var(--accent)'}); }
      function drawKgs(){ const box = $('chartKgs'); if (!box) return; const f = perKid(par()), list = ACT.filter(a => a.kids && a.orders);
        const W = 420, rh = 26, H = Math.max(60, list.length * rh + 20), L = 130, mid = L + (W - L - 10) / 2, s = svg(box, W, H);
        el('line', {x1: mid, x2: mid, y1: 4, y2: H - 4, stroke: 'var(--muted)'}, s);
        list.forEach((a, i) => { const fc = f.rev * a.kids, dv = fc ? (a.rev / fc - 1) * 100 : 0, w = Math.min(1, Math.abs(dv) / 60) * (W - L - 10) / 2, y = 10 + i * rh;
          text(s, 0, y + 12, a.name.length > 20 ? a.name.slice(0, 19) + '…' : a.name, {fill: 'var(--ink)'});
          el('rect', {x: dv >= 0 ? mid : mid - w, y, width: Math.max(1, w), height: 16, fill: dv >= 0 ? 'var(--ok)' : 'var(--bad)', opacity: a.closed ? 1 : 0.45}, s);
          text(s, dv >= 0 ? mid + w + 4 : mid - w - 4, y + 12, (dv >= 0 ? '+' : '') + Math.round(dv) + ' %', {'text-anchor': dv >= 0 ? 'start' : 'end', fill: 'var(--ink)'}); }); }
      function upd(){ const f = perKid(par()), n = parseInt($('nk').value) || 0;
        $('perKid').innerHTML = '<p style="margin-top:0">Umsatz je Kind: <b>' + eur(f.rev) + '</b> · je Besteller: <b>' + eur(f.avg) + '</b></p>';
        $('perKg').innerHTML = '<table><tr><td>Bestellungen</td><td class="right"><b>' + Math.round(f.orders * n) + '</b></td></tr><tr><td>Gruppenbild / Standard / Premium</td><td class="right">' +
          Math.round(f.G * n) + ' / ' + Math.round(f.S * n) + ' / ' + Math.round(f.P * n) + '</td></tr><tr><td>Datei-Upgrades</td><td class="right">' + Math.round(f.dig * n) + '</td></tr><tr><td>Umsatz</td><td class="right"><b>' + eur(f.rev * n) + '</b></td></tr></table>';
        if ($('kgSel')) { drawTime(); drawKgs(); } }
      document.querySelectorAll('[data-calc], #nk').forEach(i => i.addEventListener('input', upd));
      ['kgSel', 'metSel'].forEach(id => $(id) && $(id).addEventListener('change', drawTime));
      upd();
    })();
    </script>
    <?php
    admin_foot();
}

/** „Als PDF“-Link für die gerade angezeigte Druckansicht (in der Druckleiste; im PDF selbst unsichtbar). */
function pdf_here(): string
{
    $q = $_GET;
    $a = (string)($q['a'] ?? '');
    unset($q['a'], $q['pdftoken']);
    if ($a === '' || !empty($_SESSION['pdf_only'])) {
        return '';
    }
    return ' <a href="admin.php?' . h(http_build_query(['a' => 'pdf', 'of' => $a] + $q)) . '" style="margin-left:6px;padding:3px 10px;border:1px solid #888;border-radius:4px;color:#111;text-decoration:none;background:#fff;font:13px -apple-system,sans-serif">Als PDF</a>';
}

function view_admin_log(): void
{
    $qtxt = trim((string)($_GET['q'] ?? ''));
    $params = [];
    $where = '1';
    if ($qtxt !== '') {
        $where = '(action LIKE ? OR ref LIKE ? OR details LIKE ? OR admin_name LIKE ?)';
        $params = array_fill(0, 4, '%' . $qtxt . '%');
    }
    $list = rows("SELECT * FROM admin_log WHERE $where ORDER BY id DESC LIMIT 500", $params);
    admin_head('Protokoll', 'system');
    ?>
    <p class="small"><a href="admin.php?a=system">← System</a></p>
    <h1>Protokoll der Admin-Aktionen</h1>
    <p class="muted">Wer hat wann was geändert, gelöscht oder exportiert (DSGVO, Art. 5 und 32). Einträge werden nach <?= (int)setting('admin_log_days', '365') ?> Tagen automatisch gelöscht.</p>
    <form method="get" class="row" style="max-width:520px"><input type="hidden" name="a" value="log"><div><input type="search" name="q" value="<?= h($qtxt) ?>" placeholder="Suchen: Aktion, Kind, Bestellung …"></div><div class="shrink"><button class="btn ghost">Suchen</button></div></form>
    <div class="card"><div class="tablewrap"><table>
      <tr><th>Zeit</th><th>Wer</th><th>Aktion</th><th>Bezug</th><th>Details</th><th>IP</th></tr>
      <?php foreach ($list as $l): ?>
      <tr><td class="nowrap small"><?= h(date('d.m.Y H:i:s', strtotime($l['ts'] . ' UTC'))) ?></td><td><?= h($l['admin_name'] ?: '–') ?></td><td><?= h($l['action']) ?></td>
        <td class="small mono"><?= h((string)$l['ref']) ?></td><td class="small"><?= h((string)$l['details']) ?></td><td class="small mono"><?= h((string)$l['ip']) ?></td></tr>
      <?php endforeach; ?>
      <?php if (!$list): ?><tr><td colspan="6" class="muted">Keine Einträge.</td></tr><?php endif; ?>
    </table></div></div>
    <?php
    admin_foot();
}

/** Auskunft nach Art. 15 DSGVO: alle gespeicherten Daten zu einem Kind (druckbar, als PDF). */
function view_child_info(array $c): void
{
    $kg = row('SELECT * FROM kindergartens WHERE id = ?', [$c['kg_id']]);
    $g = $c['group_id'] ? row('SELECT * FROM groups_ WHERE id = ?', [$c['group_id']]) : null;
    $pk = $c['package_id'] ? row('SELECT * FROM packages WHERE id = ?', [$c['package_id']]) : null;
    $photos = rows('SELECT * FROM photos WHERE child_id = ? ORDER BY sort, id', [$c['id']]);
    $favs = favorites_of((int)$c['id']);
    $orders = rows('SELECT * FROM orders WHERE child_id = ? ORDER BY id', [$c['id']]);
    $oids = array_map('intval', array_column($orders, 'id'));
    $mails = rows("SELECT * FROM mail_log WHERE ref = ?" . ($oids ? " OR ref IN ('order:" . implode("','order:", $oids) . "')" : '') . ' ORDER BY id', ['child:' . $c['id']]);
    $yn = fn($v) => $v === null ? 'nicht erfasst' : ((int)$v ? 'ja' : 'nein');
    $dt = fn($v) => $v ? date('d.m.Y H:i', strtotime($v . ' UTC')) : '–';
    ?><!doctype html>
<html lang="de"><head><meta charset="utf-8"><title>Auskunft <?= h(child_name($c)) ?></title>
<style>
  @page{size:A4;margin:16mm}
  body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Helvetica,Arial,sans-serif;font-size:10pt;color:#111;margin:0 auto;max-width:180mm;padding:8mm 0}
  h1{font-size:16pt;margin:0 0 1mm} h2{font-size:12pt;margin:7mm 0 2mm;border-bottom:.3mm solid #999;padding-bottom:1mm}
  table{width:100%;border-collapse:collapse} td,th{text-align:left;padding:1.2mm 2mm;border-bottom:.2mm solid #ddd;vertical-align:top} th{width:52mm;color:#444;font-weight:600}
  .muted{color:#555} .small{font-size:8.5pt} .bar{margin-bottom:6mm} @media print{.bar{display:none}body{padding:0}}
</style></head><body>
<div class="bar"><button onclick="print()">Drucken</button><?= pdf_here() ?></div>
<div class="muted"><?= h(setting('studio_name')) ?></div>
<h1>Auskunft über gespeicherte Daten</h1>
<p class="muted">nach Art. 15 DSGVO · erstellt am <?= date('d.m.Y H:i') ?></p>
<h2>Kind und Eltern</h2>
<table>
  <tr><th>Kind</th><td><?= h(trim($c['first_name'] . ' ' . $c['last_name']) ?: '–') ?></td></tr>
  <tr><th>Kindergarten / Schule</th><td><?= h($kg['name']) ?><?= $g ? ' · Gruppe ' . h($g['name']) : '' ?></td></tr>
  <tr><th>Zugangscode</th><td><?= fmt_code($c['code']) ?></td></tr>
  <tr><th>Erziehungsberechtigte Person</th><td><?= h((string)$c['parent_name'] ?: '–') ?></td></tr>
  <tr><th>E-Mail</th><td><?= h((string)$c['parent_email'] ?: '–') ?></td></tr>
  <tr><th>Telefon</th><td><?= h((string)$c['parent_phone'] ?: '–') ?></td></tr>
  <tr><th>Sprache</th><td><?= h(LANGS[$c['lang'] ?? 'de'][1] ?? (string)$c['lang']) ?></td></tr>
  <tr><th>Paket</th><td><?= $pk ? h($pk['name']) : ((int)$c['no_order'] ? 'Keine Bestellung' : '–') ?></td></tr>
</table>
<h2>Einwilligungen</h2>
<table>
  <tr><th>Angemeldet (Fragebogen)</th><td><?= $dt($c['registered_at']) ?></td></tr>
  <tr><th>Karte eingetragen</th><td><?= $dt($c['claimed_at']) ?></td></tr>
  <tr><th>AGB akzeptiert</th><td><?= $dt($c['terms_accepted_at']) ?></td></tr>
  <tr><th>Fotografieren und Online-Galerie</th><td><?= $yn($c['consent_gallery']) ?></td></tr>
  <tr><th>Gruppenfoto</th><td><?= $yn($c['consent_group']) ?></td></tr>
  <tr><th>Verwendung für Werbung</th><td>nein – Fotos werden nicht für Werbung verwendet</td></tr>
</table>
<h2>Fotos (<?= count($photos) ?>)</h2>
<p class="small"><?= $photos ? h(implode(', ', array_map(fn($p) => $p['orig_name'] . (in_array((int)$p['id'], $favs, true) ? ' ♥' : '') . ($p['final_file'] ? ' (bearbeitet)' : ''), $photos))) : 'keine' ?></p>
<p class="small muted">♥ = als Lieblingsfoto markiert. Dazu kommen die Gruppenfotos der Gruppe.</p>
<h2>Bestellungen (<?= count($orders) ?>)</h2>
<?php foreach ($orders as $o): ?>
<p><b><?= h($o['order_no']) ?></b> vom <?= $dt($o['created_at']) ?> · <?= money((int)$o['total_cents']) ?> · <?= h(ORDER_STATUS[$o['status']] ?? $o['status']) ?><br>
<span class="small">Besteller: <?= h($o['parent_name']) ?> <?= h((string)$o['email']) ?> <?= h((string)$o['phone']) ?><?= $o['note'] ? ' · Anmerkung: ' . h($o['note']) : '' ?></span><br>
<span class="small muted"><?= h(implode(', ', array_map(fn($i) => $i['qty'] . '× ' . $i['product_name'] . ($i['photo_orig_name'] ? ' (' . $i['photo_orig_name'] . ')' : ''), rows("SELECT * FROM order_items WHERE order_id = ? AND kind <> 'digital' ORDER BY id", [$o['id']])))) ?></span></p>
<?php endforeach; ?>
<?php if (!$orders): ?><p class="muted">keine</p><?php endif; ?>
<h2>Versendete E-Mails (<?= count($mails) ?>)</h2>
<table><?php foreach ($mails as $m): ?><tr><td class="small" style="width:32mm"><?= $dt($m['created_at']) ?></td><td class="small"><?= h($m['subject']) ?> → <?= h($m['to_addr']) ?></td></tr><?php endforeach; ?></table>
<?php if (!$mails): ?><p class="muted">keine</p><?php endif; ?>
<h2>Speicherdauer</h2>
<p class="small">Online-Galerie: offline <?= (int)setting('gallery_offline_days', '14') ?> Tage nach Bestellschluss<?= $kg['order_deadline'] ? ' (' . date_de($kg['order_deadline']) . ')' : '' ?>. Nicht bestellte Fotos: gelöscht <?= (int)setting('delete_unordered_months', '6') ?> Monate nach Bestellschluss. Bestell- und Rechnungsdaten: 7 Jahre (§ 132 BAO).</p>
</body></html>
<?php
}

// ---- 2.6: Bestellpositionen ---------------------------------------------------------------

/** Positionen nach den Filtern der Seite (Gruppe, Produkt, Herkunft, Set, Status, erledigt, Suche). */
function positions_filtered(array $kg, array $f): array
{
    $all = positions((int)$kg['id']);
    $q = mb_strtolower(trim((string)($f['q'] ?? '')));
    return array_values(array_filter($all, function ($p) use ($f, $q) {
        if (($f['group'] ?? '') !== '' && $p['group'] !== $f['group']) {
            return false;
        }
        if (($f['product'] ?? '') !== '' && $p['folder'] !== $f['product']) {
            return false;
        }
        $o = $f['origin'] ?? '';
        if ($o !== '' && !str_starts_with(mb_strtolower($p['origin']), $o)) {
            return false;
        }
        if (($f['set'] ?? '') !== '' && $p['set'] !== $f['set']) {
            return false;
        }
        if (($f['status'] ?? '') !== '' && $p['status'] !== $f['status']) {
            return false;
        }
        $d = $f['done'] ?? '';
        if ($d === 'ja' && !$p['done'] || $d === 'nein' && $p['done']) {
            return false;
        }
        if ($q !== '' && !str_contains(mb_strtolower($p['file'] . ' ' . $p['child'] . ' ' . $p['order_no'] . ' ' . $p['child_code'] . ' ' . $p['product']), $q)) {
            return false;
        }
        return true;
    }));
}

function positions_csv(array $kg, array $f): never
{
    $rows = positions_filtered($kg, $f);
    $view = in_array($f['view'] ?? '', ['liste', 'foto', 'produkt', 'kind'], true) ? $f['view'] : 'liste';
    $clean = fn($s) => trim(str_replace([';', "\n", "\r", '"'], [',', ' ', ' ', ''], (string)$s));
    $line = fn(array $cells) => implode(';', array_map($clean, $cells)) . "\n";
    $names = ['liste' => 'bestellpositionen', 'foto' => 'bearbeiten_je_foto', 'produkt' => 'zuschnitt_je_produkt', 'kind' => 'je_kind'];
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $names[$view] . '_' . preg_replace('/[^A-Za-z0-9]+/', '_', $kg['name']) . '_' . date('Y-m-d') . '.csv"');
    echo "\xEF\xBB\xBF";
    if ($view === 'produkt') { // je Produkt ein Block, Reihenfolge wie unter Vorlagen & Produkte
        $total = 0;
        foreach (positions_by_product($rows) as $folder => $x) {
            $p0 = $x['p'];
            $isFile = $folder === FILE_FOLDER;
            echo $line([$folder, $isFile ? 'fertig bearbeitet für den Datei-Download (ohne Zuschnitt)' : 'Labor-Format ' . $p0['format'] . ($p0['ratio'] !== '' ? ', Seitenverhältnis ' . $p0['ratio'] : '') . ($p0['suffix'] !== '' ? ', Zusatz ' . $p0['suffix'] : ''), '', '', '']);
            echo $line(['Dateiname beim Export', 'Stück', 'Gruppe', 'Kind', 'da']);
            foreach ($x['photos'] as $y) {
                $p = $y['p'];
                echo $line([$p['base'] . $p['suffix'] . '.jpg', $y['n'], $p['group'], implode(', ', array_keys($y['kids'])), $p['done'] ? 'ja' : 'nein']);
            }
            echo $line(['Summe ' . $folder, $x['n'], count($x['photos']) === 1 ? '1 Datei' : count($x['photos']) . ' Dateien', '', '']) . "\n";
            $total += $isFile ? 0 : $x['n'];
        }
        echo $line(['Abzüge gesamt', $total, '', '', '']);
    } elseif ($view === 'foto') { // je Produkt eine Überschrift, darunter die Fotos dieses Produkts, dann das nächste Produkt
        foreach (positions_by_product($rows) as $folder => $x) {
            echo $line([$folder, '', '', '', '', '']);
            echo $line(['Datei', 'Stück', 'Gruppe', 'Kind', 'Bestellungen', 'bearbeitet']);
            foreach ($x['photos'] as $y) {
                $p = $y['p'];
                $orders = array_values(array_unique(array_map(fn($r) => $r['order_no'], array_filter($rows, fn($r) => $r['folder'] === $folder && ($r['photo_id'] ?: $r['file']) === ($p['photo_id'] ?: $p['file'])))));
                echo $line([$p['file'], $y['n'], $p['group'], implode(', ', array_keys($y['kids'])), implode(' ', $orders), $p['edited'] ? 'ja' : 'nein']);
            }
            echo $line(['Summe ' . $folder, $x['n'], count($x['photos']) === 1 ? '1 Foto' : count($x['photos']) . ' Fotos', '', '', '']) . "\n";
        }
    } elseif ($view === 'kind') {
        foreach (positions_by_child($rows) as $x) {
            $p0 = $x['p'];
            echo $line([$p0['child'], $p0['group'], implode(' ', array_keys($x['orders'])), '', '']);
            foreach ($x['rows'] as $p) {
                echo $line(['', $p['n'] . '×', $p['product'] . ($p['bw'] && !preg_match('/\bSW\b/u', $p['product']) ? ' (SW)' : ''), $p['file'], $p['origin']]);
            }
            echo "\n";
        }
    } else {
        echo $line(['Datei', 'Ordner (Produkt)', 'Labor-Format', 'Zusatz', 'SW', 'Stück', 'Herkunft', 'Set', 'Kind', 'Gruppe', 'Bestellung', 'Status', 'bearbeitet', 'Zuschnitt da']);
        usort($rows, fn($a, $b) => folder_cmp($a['folder'], $b['folder']) ?: [$a['group'], $a['child'], $a['file']] <=> [$b['group'], $b['child'], $b['file']]);
        foreach ($rows as $p) {
            echo $line([$p['file'], $p['folder'], $p['format'], $p['suffix'], $p['bw'] ? 'SW' : '', $p['n'], $p['origin'], $p['set'], $p['child'], $p['group'],
                $p['order_no'], ORDER_STATUS[$p['status']] ?? $p['status'], $p['edited'] ? 'ja' : 'nein', $p['folder'] === FILE_FOLDER ? '' : ($p['done'] ? 'ja' : 'nein')]);
        }
    }
    exit;
}

function view_positions(array $kg, array $f): void
{
    $id = (int)$kg['id'];
    $view = in_array($f['view'] ?? '', ['liste', 'foto', 'produkt', 'kind'], true) ? $f['view'] : 'liste';
    $all = positions($id);
    $rows = positions_filtered($kg, $f);
    $opts = fn(string $k) => array_values(array_unique(array_filter(array_column($all, $k))));
    $groups = $opts('group');
    natcasesort($groups);
    $folders = $opts('folder');
    natcasesort($folders);
    $sets = $opts('set');
    $keep = array_filter(['group' => $f['group'] ?? '', 'product' => $f['product'] ?? '', 'origin' => $f['origin'] ?? '', 'set' => $f['set'] ?? '', 'status' => $f['status'] ?? '', 'done' => $f['done'] ?? '', 'q' => $f['q'] ?? '']);
    $url = fn(array $extra) => 'admin.php?' . http_build_query(['a' => 'positions', 'id' => $id] + array_merge($keep, ['view' => $view], $extra));
    $thumb = fn(array $p, int $hgt = 64) => $p['photo_id'] ? '<img src="img.php?id=' . $p['photo_id'] . '&s=a' . ($p['bw'] ? '&bw=1' : '') . '" style="height:' . $hgt . 'px;border-radius:4px;display:block" loading="lazy" alt="">' : '';
    $sel = fn(string $name, array $list, string $label, array $labels = []) => '<div><label>' . h($label) . '</label><select name="' . $name . '" onchange="this.form.submit()"><option value="">alle</option>' .
        implode('', array_map(fn($v) => '<option value="' . h((string)$v) . '"' . (($f[$name] ?? '') === (string)$v ? ' selected' : '') . '>' . h($labels[$v] ?? (string)$v) . '</option>', $list)) . '</select></div>';
    $sw = fn(array $p) => $p['bw'] && !preg_match('/\bSW\b/u', $p['product'] . ' ' . $p['folder']) ? ' <span class="badge">SW</span>' : '';
    $tick = fn(bool $b, string $yes = '✓', string $no = '–') => $b ? '<span class="badge bezahlt">' . $yes . '</span>' : '<span class="badge offen">' . $no . '</span>';
    admin_head('Bestellpositionen ' . $kg['name'], 'dash');
    ?>
    <p class="small noprint"><a href="admin.php?a=kg&tab=orders&id=<?= $id ?>">← Bestellungen <?= h($kg['name']) ?></a></p>
    <h1>Bestellpositionen <?= h($kg['name']) ?></h1>
    <p class="muted">Jede Zeile: ein Foto in einem Produkt mit Stückzahl. Pakete sind aufgelöst, stornierte Bestellungen zählen nicht. Paket, Set und Ordner stehen so, wie bestellt wurde.</p>
    <form method="get" class="card noprint" style="padding-bottom:10px">
      <input type="hidden" name="a" value="positions"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="view" value="<?= h($view) ?>">
      <div class="row" style="align-items:end;flex-wrap:wrap">
        <?= $sel('group', $groups, 'Gruppe') ?>
        <?= $sel('product', $folders, 'Produkt') ?>
        <?= $sel('origin', ['paket', 'extra', 'datei', 'gruppenbild'], 'Herkunft', ['paket' => 'Paket', 'extra' => 'Extra', 'datei' => 'Datei-Upgrade', 'gruppenbild' => 'Gruppenbild (Anmeldung)']) ?>
        <?= count($sets) > 1 ? $sel('set', $sets, 'Set') : '' ?>
        <?= $sel('status', array_keys(ORDER_STATUS), 'Status', ORDER_STATUS) ?>
        <?= $sel('done', ['ja', 'nein'], 'Zuschnitt/Datei da', ['ja' => 'ja', 'nein' => 'noch nicht']) ?>
        <div><label>Suche</label><input type="text" name="q" value="<?= h($f['q'] ?? '') ?>" placeholder="Datei, Kind, Bestellnr."></div>
        <div><button class="btn small">Filtern</button> <?php if ($keep): ?><a class="small" href="admin.php?a=positions&id=<?= $id ?>&view=<?= $view ?>">zurücksetzen</a><?php endif; ?></div>
      </div>
    </form>
    <div class="row noprint" style="justify-content:space-between;align-items:center;margin:6px 0 12px">
      <div class="tabs" style="margin:0">
        <?php foreach (['liste' => 'Liste', 'foto' => 'Je Foto (Bearbeiten)', 'produkt' => 'Je Produkt (Zuschnitt)', 'kind' => 'Je Kind (Kuvert)'] as $k => $l): ?>
          <a class="<?= $view === $k ? 'on' : '' ?>" href="<?= h($url(['view' => $k])) ?>"><?= h($l) ?></a>
        <?php endforeach; ?>
      </div>
      <div class="shrink"><a class="btn small ghost" href="<?= h($url(['csv' => '1'])) ?>" title="CSV genau dieser Ansicht mit den gesetzten Filtern">CSV dieser Ansicht</a> <a class="btn small ghost" href="<?= h(pdf_href($url([]))) ?>">PDF</a> <button class="btn small ghost" onclick="print()">Drucken</button></div>
    </div>
    <?php if (!$rows): ?><div class="card"><p class="muted"><?= $all ? 'Keine Position passt zu den Filtern.' : 'Noch keine Bestellungen.' ?></p></div><?php
    elseif ($view === 'liste'): ?>
      <div class="card"><div class="tablewrap"><table class="small">
        <tr><th>Foto</th><th>Datei</th><th>Produkt</th><th class="right">Stk.</th><th>Herkunft</th><?= count($sets) > 1 ? '<th>Set</th>' : '' ?><th>Kind</th><th>Gruppe</th><th>Best.-Nr.</th><th>Status</th><th>da?</th></tr>
        <?php foreach ($rows as $p): ?>
        <tr><td><?= $thumb($p, 56) ?></td><td class="mono"><?= h($p['base'] . $p['suffix']) ?></td><td><?= h($p['product']) ?><?= $sw($p) ?><br><span class="muted">Ordner: <?= h($p['folder']) ?></span></td>
          <td class="right"><b><?= (int)$p['n'] ?></b></td><td><?= h($p['origin']) ?></td><?= count($sets) > 1 ? '<td>' . h($p['set']) . '</td>' : '' ?>
          <td><?= $p['is_group'] ? '<span class="badge">Gruppenfoto</span> ' : '' ?><?= h($p['child']) ?></td><td><?= h($p['group']) ?></td>
          <td class="mono nowrap"><?= $p['order_id'] ? '<a href="admin.php?a=order&id=' . $p['order_id'] . '">' . h($p['order_no']) . '</a>' : h($p['order_no']) ?></td>
          <td><span class="badge <?= h($p['status']) ?>"><?= h(ORDER_STATUS[$p['status']] ?? $p['status']) ?></span></td><td><?= $tick($p['done']) ?></td></tr>
        <?php endforeach; ?>
      </table></div></div>
    <?php elseif ($view === 'foto'):
        $by = positions_by_photo($rows);
        $edited = count(array_filter($by, fn($x) => $x['p']['edited'])); ?>
      <div class="card noprint"><p style="margin:0"><b><?= count($by) ?> Fotos</b> zu bearbeiten – jedes nur einmal, egal wie oft und in welchen Produkten bestellt. <?= $edited ?> davon liegen schon fertig vor (Ordner „Datei-Download“ bzw. Kundenordner).
        <a href="admin.php?a=export_edit&id=<?= $id ?>">Bearbeitungsliste (CSV)</a> für „PicSelect Bearbeitung holen“.</p>
        <details style="margin-top:8px"><summary class="small">Dateinamen zum Kopieren (z. B. für die Suche in Capture One)</summary>
        <textarea readonly style="min-height:110px;font-family:ui-monospace,Menlo,monospace;font-size:.85rem" onclick="this.select()"><?= h(implode("\n", array_unique(array_map(fn($x) => $x['p']['file'], $by)))) ?></textarea></details></div>
      <div class="card"><div class="tablewrap"><table class="small">
        <tr><th>Foto</th><th>Datei</th><th>Gruppe</th><th>Kind</th><th>Wird zu</th><th>Bestellungen</th><th>fertig?</th></tr>
        <?php foreach ($by as $x): $p = $x['p']; ?>
        <tr><td><?= $thumb(['bw' => false] + $p, 72) ?></td><td class="mono"><?= h($p['file']) ?></td><td><?= h($p['group']) ?></td>
          <td><?= $p['is_group'] ? '<span class="badge">Gruppenfoto</span>' : h(implode(', ', array_keys($x['kids']))) ?></td>
          <td><?= implode('<br>', array_map(fn($u, $n) => '<b>' . $n . '×</b> ' . h($u), array_keys($x['uses']), $x['uses'])) ?></td>
          <td class="mono"><?= h(implode(', ', array_keys($x['orders']))) ?></td><td><?= $tick($p['edited'], 'bearbeitet', 'offen') ?></td></tr>
        <?php endforeach; ?>
      </table></div></div>
    <?php elseif ($view === 'produkt'):
        $by = positions_by_product($rows); ?>
      <p class="muted noprint">Zuschnittliste: Je Produkt die Fotos, die du in Capture One zuschneidest und in den Ordner mit dem Produktnamen exportierst – jede Datei nur einmal, die Stückzahl kommt aus den Bestellungen.</p>
      <?php foreach ($by as $folder => $x): $p0 = $x['p']; $isFile = $folder === FILE_FOLDER; $done = count(array_filter($x['photos'], fn($y) => $y['p']['done'])); ?>
      <div class="card" style="break-inside:avoid">
        <h2 style="margin-top:0">📁 <?= h($folder) ?><?= $sw($p0) ?> <span class="muted small" style="font-weight:400">· <?= count($x['photos']) === 1 ? '1 Datei' : count($x['photos']) . ' Dateien' ?> · <?= $isFile ? 'ohne Zuschnitt, für den Download-Link der Eltern' : n_de((int)$x['n'], 'Abzug', 'Abzüge') ?></span></h2>
        <p class="small muted"><?= $isFile ? 'Export ohne Zuschnitt, Dateiname unverändert.' : 'Labor-Format ' . h($p0['format']) . ($p0['ratio'] !== '' ? ' · Seitenverhältnis ' . h($p0['ratio']) : ' · kein Seitenverhältnis hinterlegt') .
            ($p0['suffix'] !== '' ? ' · Dateiname mit <b class="mono">' . h($p0['suffix']) . '</b> (Capture One: <span class="mono">[Image Name]' . h($p0['suffix']) . '</span>)' : '') ?> · <?= $done ?> von <?= count($x['photos']) ?> da</p>
        <div class="tablewrap"><table class="small">
          <tr><th>Foto</th><th>Dateiname beim Export</th><th class="right">Stk.</th><th>Gruppe / Kind</th><th>da?</th></tr>
          <?php foreach ($x['photos'] as $y): $p = $y['p']; ?>
          <tr><td><?= $thumb($p, 56) ?></td><td class="mono"><?= h($p['base'] . $p['suffix']) ?>.jpg</td><td class="right"><b><?= (int)$y['n'] ?></b></td>
            <td><?= h($p['group']) ?> · <?= $p['is_group'] ? 'Gruppenfoto' : h($p['child']) ?></td><td><?= $tick($p['done']) ?></td></tr>
          <?php endforeach; ?>
        </table></div>
        <details class="noprint"><summary class="small">Dateinamen zum Kopieren</summary><textarea readonly style="min-height:90px;font-family:ui-monospace,Menlo,monospace;font-size:.85rem" onclick="this.select()"><?= h(implode("\n", array_map(fn($y) => $y['p']['file'], $x['photos']))) ?></textarea></details>
      </div>
      <?php endforeach; ?>
    <?php else: // je Kind
        $by = positions_by_child($rows); ?>
      <?php foreach ($by as $x): $p0 = $x['p']; ?>
      <div class="card" style="break-inside:avoid">
        <h2 style="margin:0 0 4px"><?= h($p0['child']) ?> <span class="muted small" style="font-weight:400">· <?= h($p0['group']) ?> · <?= h(implode(', ', array_keys($x['orders']))) ?></span></h2>
        <div class="tablewrap"><table class="small">
          <?php foreach ($x['rows'] as $p): ?>
          <tr><td style="width:60px"><?= $thumb($p, 48) ?></td><td class="right" style="width:40px"><b><?= (int)$p['n'] ?>×</b></td><td><?= h($p['product']) ?><?= $sw($p) ?></td><td class="mono"><?= h($p['file']) ?></td><td><?= h($p['origin']) ?></td></tr>
          <?php endforeach; ?>
        </table></div>
      </div>
      <?php endforeach; ?>
    <?php endif;
    admin_foot();
}

// ---- 2.7: Download-Zugänge ----------------------------------------------------------------

/** Je Bestellung mit Dateien: Stand des Download-Links. */
function download_access_rows(int $kgId, ?int $orderId = null): array
{
    $out = [];
    $sql = "SELECT o.*, c.first_name, c.last_name, c.code, g.name AS gname, d.id AS did, d.token, d.sent_at, d.expires_at, d.downloads, d.last_download_at
        FROM orders o LEFT JOIN children c ON c.id = o.child_id LEFT JOIN groups_ g ON g.id = c.group_id LEFT JOIN deliveries d ON d.order_id = o.id
        WHERE o.kg_id = ? AND o.status <> 'storniert'" . ($orderId ? ' AND o.id = ' . (int)$orderId : '') . " ORDER BY g.name, c.last_name, c.first_name, o.order_no";
    foreach (rows($sql, [$kgId]) as $o) {
        $ids = order_digital_photos((int)$o['id']);
        if (!$ids) {
            continue;
        }
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $ready = (int)val("SELECT COUNT(*) FROM photos WHERE id IN ($ph) AND final_file IS NOT NULL", $ids);
        $expired = $o['expires_at'] && time() > strtotime($o['expires_at'] . ' 23:59:59');
        if ($o['status'] === 'offen') {
            $state = ['zahlung', 'wartet auf Zahlung', 'offen'];
        } elseif ($ready < count($ids)) {
            $state = ['dateien', 'wartet auf Dateien', 'offen'];
        } elseif (!$o['did']) {
            $state = ['dateien', 'Link wird beim nächsten Durchlauf erstellt', ''];
        } elseif ($expired) {
            $state = ['abgelaufen', 'abgelaufen', 'storniert'];
        } elseif ($o['sent_at']) {
            $state = ['verschickt', 'verschickt ' . date('d.m.', strtotime($o['sent_at'] . ' UTC')), 'bezahlt'];
        } elseif (!filter_var((string)$o['email'], FILTER_VALIDATE_EMAIL)) {
            $state = ['ohnemail', 'keine E-Mail – Link am Kuvert-Zettel', 'in_produktion'];
        } else {
            $state = ['dateien', 'Link erstellt, noch nicht verschickt', 'offen'];
        }
        $out[] = $o + ['n_files' => count($ids), 'ready' => $ready, 'state' => $state, 'link' => $o['token'] ? base_url() . '/?d=' . $o['token'] : ''];
    }
    return $out;
}

function download_access_table(array $list, string $back, bool $showChild = true): string
{
    if (!$list) {
        return '<p class="muted small" style="margin:0">Keine Bestellungen mit Dateien.</p>';
    }
    $h = '<div class="tablewrap"><table class="small"><tr>' . ($showChild ? '<th>Kind</th>' : '') . '<th>Bestellung</th><th>E-Mail</th><th>Dateien</th><th>Stand</th><th>gültig bis</th><th>heruntergeladen</th><th></th></tr>';
    foreach ($list as $r) {
        $h .= '<tr>' . ($showChild ? '<td>' . h($r['code'] ? child_name($r) : '–') . '<br><span class="muted">' . h((string)$r['gname']) . '</span></td>' : '') .
            '<td class="mono"><a href="admin.php?a=order&id=' . (int)$r['id'] . '">' . h($r['order_no']) . '</a></td>' .
            '<td>' . ($r['email'] ? h($r['email']) : '<span class="muted">–</span>') . '</td>' .
            '<td>' . (int)$r['ready'] . ' von ' . (int)$r['n_files'] . ' fertig</td>' .
            '<td><span class="badge ' . h($r['state'][2]) . '">' . h($r['state'][1]) . '</span></td>' .
            '<td class="nowrap">' . ($r['expires_at'] ? h(date_de($r['expires_at'])) : '–') . '</td>' .
            '<td class="nowrap">' . ($r['last_download_at'] ? h(date('d.m. H:i', strtotime($r['last_download_at'] . ' UTC'))) . ' (' . (int)$r['downloads'] . '×)' : ((int)$r['downloads'] ? (int)$r['downloads'] . '×' : '<span class="muted">noch nie</span>')) . '</td>' .
            '<td class="nowrap">';
        if ($r['link']) {
            $h .= '<button type="button" class="btn small ghost" onclick="navigator.clipboard.writeText(' . h(json_encode($r['link'])) . ').then(()=>{this.textContent=\'✓ kopiert\'})">Link kopieren</button> ';
            if ($r['email'] && $r['state'][0] !== 'zahlung') {
                $h .= '<form method="post" action="admin.php?a=dl_resend&id=' . (int)$r['id'] . '" style="display:inline">' . csrf_field() . '<input type="hidden" name="back" value="' . h($back) . '"><button class="btn small ghost">' . ($r['sent_at'] ? 'erneut senden' : 'jetzt senden') . '</button></form> ';
            }
            $h .= '<form method="post" action="admin.php?a=dl_extend&id=' . (int)$r['id'] . '" style="display:inline">' . csrf_field() . '<input type="hidden" name="back" value="' . h($back) . '"><button class="btn small ghost" title="Gültigkeit um 30 Tage ab heute bzw. ab Ablauf verlängern">+30 Tage</button></form>';
        }
        $h .= '</td></tr>';
    }
    return $h . '</table></div>';
}

function view_download_access(array $kg): string
{
    $id = (int)$kg['id'];
    $f = (string)($_GET['dlf'] ?? '');
    $all = download_access_rows($id);
    $list = $f !== '' ? array_values(array_filter($all, fn($r) => $r['state'][0] === $f)) : $all;
    $cnt = fn(string $k) => count(array_filter($all, fn($r) => $r['state'][0] === $k));
    $link = fn(string $k, string $l) => '<a href="admin.php?a=kg&tab=orders&id=' . $id . ($k !== '' ? '&dlf=' . $k : '') . '#zugaenge"' . ($f === $k ? ' style="font-weight:700"' : '') . '>' . h($l) . '</a>';
    return '<div class="card" id="zugaenge"><div class="row" style="justify-content:space-between;align-items:center"><h2 style="margin:0;flex:0 0 auto">Download-Zugänge (' . count($all) . ')</h2>' .
        '<div class="shrink small">' . $link('', 'alle') . ' · ' . $link('verschickt', 'verschickt (' . $cnt('verschickt') . ')') . ' · ' . $link('zahlung', 'wartet auf Zahlung (' . $cnt('zahlung') . ')') .
        ' · ' . $link('dateien', 'wartet auf Dateien (' . $cnt('dateien') . ')') . ' · ' . $link('ohnemail', 'ohne E-Mail (' . $cnt('ohnemail') . ')') . ' · ' . $link('abgelaufen', 'abgelaufen (' . $cnt('abgelaufen') . ')') . '</div></div>' .
        ($f !== '' && !$list && $all ? '<p class="muted small" style="margin:0">Keine Einträge für diesen Filter. ' . $link('', 'Alle anzeigen') . '</p>'
            : download_access_table($list, 'admin.php?a=kg&tab=orders&id=' . $id . ($f !== '' ? '&dlf=' . $f : '') . '#zugaenge')) . '</div>';
}

/** Sortierliste einer Labor-Ausgabe: je Format nach Dateiname, welcher Abzug in welches Kuvert gehört. */
function view_lab_sort(array $kg, array $b, string $file): void
{
    $rows = array_map(fn($l) => str_getcsv($l, ';', '"', ''), array_slice(preg_split('/\R/', trim(preg_replace('/^\xEF\xBB\xBF/', '', (string)file_get_contents($file)))), 1));
    $by = [];
    foreach ($rows as $r) {
        if (count($r) >= 3) {
            $by[$r[0]][] = $r;
        }
    }
    uksort($by, 'strnatcasecmp');
    ?><!doctype html>
<html lang="de"><head><meta charset="utf-8"><title>Sortierliste <?= h($kg['name']) ?></title>
<style>
  @page{size:A4;margin:12mm}
  body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Helvetica,Arial,sans-serif;font-size:10pt;color:#111;margin:14mm}
  @media print{body{margin:0}.bar{display:none}}
  h1{font-size:15pt;margin:0 0 2mm} h2{font-size:12pt;margin:7mm 0 2mm;page-break-after:avoid}
  table{width:100%;border-collapse:collapse} th,td{border:.25mm solid #999;padding:1.4mm 2mm;text-align:left;vertical-align:top}
  th{background:#eee;font-size:9pt} td.n{text-align:right;white-space:nowrap;width:12mm} td.f{white-space:nowrap;width:52mm} .box{width:8mm}
  tr{page-break-inside:avoid} .muted{color:#666} .bar{margin-bottom:6mm}
</style></head><body>
<div class="bar"><button onclick="print()">Drucken</button> <a href="admin.php?a=pdf&of=lab_sort&id=<?= (int)$b['id'] ?>">Als PDF</a></div>
<h1>Sortierliste · <?= h($kg['name']) ?></h1>
<p class="muted"><?= h(basename($b['dir'])) ?> · <?= n_de((int)$b['prints'], 'Abzug', 'Abzüge') ?> · je Format nach Dateiname, so wie die Abzüge vom Labor kommen</p>
<?php foreach ($by as $fmt => $list): ?>
<h2><?= h(preg_replace('/(\d)\s*x\s*(\d)/u', '$1×$2', $fmt)) ?> · <?= n_de(array_sum(array_map(fn($r) => (int)$r[2], $list)), 'Abzug', 'Abzüge') ?></h2>
<table><tr><th class="box"></th><th>Datei</th><th>Stück</th><th>für</th></tr>
<?php foreach ($list as $r): ?><tr><td class="box"></td><td class="f"><?= h($r[1]) ?></td><td class="n"><?= (int)$r[2] ?></td><td><?= nl2br(h(str_replace(' | ', "\n", (string)($r[3] ?? '')))) ?></td></tr><?php endforeach; ?>
</table>
<?php endforeach; ?>
</body></html>
<?php
}

/**
 * Kinder für die Liste „war dabei?“ vor dem Freigeben: Gruppenbild-Kinder ohne Bestellung (vorab angehakt)
 * und Kinder mit Karte, die keine Einzelfotos haben (vorab nicht angehakt = vermutlich nicht da).
 */
function absent_candidates(int $kgId): array
{
    $out = [];
    foreach (rows("SELECT c.*, g.name AS gname, pk.n_photos, pk.with_group,
            (SELECT COUNT(*) FROM photos p WHERE p.child_id = c.id AND p.hidden = 0) AS own
        FROM children c LEFT JOIN groups_ g ON g.id = c.group_id LEFT JOIN packages pk ON pk.id = c.package_id
        WHERE c.kg_id = ? AND (c.card_type <> 'anon' OR c.claimed_at IS NOT NULL)
          AND NOT EXISTS (SELECT 1 FROM orders o WHERE o.child_id = c.id AND o.status <> 'storniert')
        ORDER BY g.name COLLATE NOCASE, c.last_name COLLATE NOCASE, c.first_name COLLATE NOCASE", [$kgId]) as $c) {
        if ($c['package_id'] && (int)$c['n_photos'] === 0 && (int)$c['with_group'] && !(int)$c['card_forced']) {
            $out[] = $c + ['why' => 'nur Gruppenfoto', 'default_present' => !(int)$c['group_absent']];
        } elseif (card_needed($c) && !(int)$c['own']) {
            $out[] = $c + ['why' => 'keine Einzelfotos', 'default_present' => false];
        }
    }
    return $out;
}

/**
 * Systemzustand für die Ampel auf der Startseite (2.11): Datensicherung, Speicher, Hintergrunddienst, Austausch-Ordner, Mailversand.
 * state: ok (grün) / warn (gelb) / bad (rot).
 */
function system_health(): array
{
    $out = [];
    $bk = glob(MEDIA_DIR . '/backup/picselect-*.sqlite.gz') ?: [];
    $last = $bk ? max(array_map('filemtime', $bk)) : 0;
    $age = $last ? (time() - $last) / 86400 : null;
    $out[] = ['label' => 'Sicherung', 'state' => $age === null ? 'bad' : ($age <= 2 ? 'ok' : ($age <= 7 ? 'warn' : 'bad')),
        'short' => $last ? date('d.m. H:i', $last) : 'keine', 'text' => $last ? 'Letzte Datensicherung am ' . date('d.m.Y H:i', $last) : 'Keine Datensicherung gefunden'];
    $free = (float)@disk_free_space(MEDIA_DIR) / 1e9;
    $out[] = ['label' => 'Speicher', 'state' => $free < 5 ? 'bad' : ($free < 20 ? 'warn' : 'ok'), 'short' => round($free) . ' GB frei', 'text' => round($free, 1) . ' GB frei für Fotos und Vorschauen'];
    $hb = (int)setting('worker_heartbeat', '0');
    $min = $hb ? (time() - $hb) / 60 : null;
    $out[] = ['label' => 'Hintergrunddienst', 'state' => $min === null ? 'bad' : ($min <= 10 ? 'ok' : ($min <= 60 ? 'warn' : 'bad')),
        'short' => $min === null ? 'nie gelaufen' : ($min < 2 ? 'läuft' : 'vor ' . (int)$min . ' Min.'), 'text' => 'Import, Mails, Erinnerungen und Fristen laufen über den Hintergrunddienst'];
    $ex = defined('SYNC_EXCHANGE') && SYNC_EXCHANGE !== '' && is_dir(SYNC_EXCHANGE);
    $out[] = ['label' => 'Austausch-Ordner', 'state' => $ex ? (is_writable(SYNC_EXCHANGE) ? 'ok' : 'bad') : 'warn',
        'short' => $ex ? (is_writable(SYNC_EXCHANGE) ? 'ok' : 'nicht beschreibbar') : 'nicht eingerichtet', 'text' => 'Syncthing-Ordner für Bearbeitung, Fertig und Labor-Ausgabe'];
    if (setting('mail_enabled') !== '1') {
        $out[] = ['label' => 'Mail', 'state' => 'warn', 'short' => 'aus', 'text' => 'Mailversand ist ausgeschaltet'];
    } else {
        $m = rows("SELECT ok FROM mail_log WHERE created_at >= datetime('now', '-7 days') ORDER BY id DESC LIMIT 30");
        $bad = count(array_filter($m, fn($r) => !(int)$r['ok']));
        $out[] = ['label' => 'Mail', 'state' => !$m ? 'ok' : ($bad === 0 ? 'ok' : ($bad < count($m) ? 'warn' : 'bad')),
            'short' => !$m ? 'ok' : ($bad ? $bad . ' fehlgeschlagen' : 'ok'), 'text' => $m ? count($m) . ' Mails in 7 Tagen, davon ' . $bad . ' fehlgeschlagen' : 'In den letzten 7 Tagen keine Mails verschickt'];
    }
    return $out;
}


/** 2.11: Übergabe am Handy – Karte oder Kuvert-Zettel scannen, Betrag sehen, „Bezahlt“ tippen. */
function view_handover(array $kg, string $code): void
{
    $id = (int)$kg['id'];
    $paidSt = ['bezahlt', 'in_produktion', 'ausgeliefert'];
    $all = rows("SELECT id, status, total_cents FROM orders WHERE kg_id = ? AND status <> 'storniert'", [$id]);
    $nDone = count(array_filter($all, fn($o) => $o['status'] === 'ausgeliefert')); // 2.11.1: bezahlt = übergeben
    $sumPaid = array_sum(array_map(fn($o) => in_array($o['status'], $paidSt, true) ? (int)$o['total_cents'] : 0, $all));
    $sumOpen = array_sum(array_map(fn($o) => $o['status'] === 'offen' ? (int)$o['total_cents'] : 0, $all));
    $self = 'admin.php?a=handover&id=' . $id;
    admin_head('Übergabe ' . $kg['name'], 'dash');
    ?>
    <p class="small"><a href="admin.php?a=kg&tab=orders&id=<?= $id ?>">← <?= h($kg['name']) ?></a></p>
    <h1 style="margin-bottom:4px">Übergabe</h1>
    <div class="hocount"><div><span>übergeben</span><b><?= $nDone ?> von <?= count($all) ?></b></div><div><span>kassiert</span><b><?= money($sumPaid) ?></b></div><div><span>offen</span><b><?= money($sumOpen) ?></b></div></div>
    <?php
    if ($code !== '') {
        $c = row('SELECT c.*, g.name AS gname FROM children c LEFT JOIN groups_ g ON g.id = c.group_id WHERE c.code = ?', [$code]);
        echo '<div class="card hores">';
        if (!$c) {
            echo '<p class="flash flash-err" style="margin:0">Code ' . h(fmt_code($code)) . ' nicht gefunden.</p>';
        } elseif ((int)$c['kg_id'] !== $id) {
            $other = row('SELECT id, name FROM kindergartens WHERE id = ?', [$c['kg_id']]);
            echo '<p class="flash flash-warn" style="margin:0">' . h(child_name($c)) . ' gehört zu <a href="admin.php?a=handover&id=' . (int)$other['id'] . '&c=' . h($code) . '">' . h($other['name'] ?? '?') . '</a>.</p>';
        } else {
            $orders = rows("SELECT * FROM orders WHERE child_id = ? AND status <> 'storniert' ORDER BY id", [$c['id']]);
            echo '<div class="honame">' . h(child_name($c)) . '</div><div class="muted small">Gruppe ' . h($c['gname'] ?: '–') . ' · ' . h(fmt_code($c['code'])) . '</div>';
            if (!$orders) {
                echo '<p class="flash flash-warn" style="margin:10px 0 0">Keine Bestellung für dieses Kind.</p>';
            } else {
                $open = array_values(array_filter($orders, fn($o) => $o['status'] !== 'ausgeliefert')); // noch nicht übergeben
                $openSum = array_sum(array_map(fn($o) => $o['status'] === 'offen' ? (int)$o['total_cents'] : 0, $open));
                echo '<table class="hotab">';
                foreach ($orders as $o) {
                    $badge = $o['status'] === 'ausgeliefert' ? '<span class="badge bezahlt">übergeben</span>'
                        : (in_array($o['status'], $paidSt, true) ? '<span class="badge">bezahlt, noch nicht übergeben</span>' : '<span class="badge offen">offen</span>');
                    echo '<tr><td><a href="admin.php?a=order&id=' . (int)$o['id'] . '">' . h($o['order_no']) . '</a><br><span class="small muted">' . h($o['parent_name']) . '</span></td><td class="right"><b>' . money((int)$o['total_cents']) . '</b><br>' . $badge . '</td></tr>';
                }
                echo '</table>';
                if ($open) {
                    echo '<form method="post" action="admin.php?a=order_status">' . csrf_field() . '<input type="hidden" name="status" value="ausgeliefert"><input type="hidden" name="back" value="' . h($self . '&c=' . $code) . '">';
                    foreach ($open as $o) {
                        echo '<input type="hidden" name="order[]" value="' . (int)$o['id'] . '">';
                    }
                    echo '<button class="btn hopay">' . ($openSum > 0 ? 'Bezahlt · ' . money($openSum) : 'Übergeben') . '</button></form>';
                    echo '<p class="small muted" style="margin:6px 0 0">Bestellte Dateien gehen danach gleich per Download-Link raus, sobald sie fertig sind.</p>';
                } else {
                    echo '<p class="hook">✓ Bezahlt und übergeben</p>';
                }
            }
        }
        echo '</div>';
    }
    ?>
    <div class="card">
      <div class="hocam"><video id="hoVid" playsinline muted></video><div class="hoframe"></div></div>
      <p id="hoMsg" class="small muted" style="margin:8px 0 0">Kamera startet … QR-Code der Karte oder des Kuvert-Zettels ins Bild halten.</p>
      <form method="get" action="admin.php" class="hosearch">
        <input type="hidden" name="a" value="handover"><input type="hidden" name="id" value="<?= $id ?>">
        <input type="text" name="c" placeholder="Code eintippen, z. B. ABCD-1234" autocapitalize="characters" autocomplete="off">
        <button class="btn ghost">Suchen</button>
      </form>
    </div>
    <style>
      .hocount{display:grid;grid-template-columns:repeat(3,1fr);gap:8px;margin:0 0 12px}
      .hocount>div{background:var(--card);border:1px solid var(--line);border-radius:4px;padding:8px 10px;min-width:0}
      .hocount span{display:block;font-size:.75rem;color:var(--muted)}
      .hocount b{display:block;font-size:1.05rem;white-space:nowrap}
      .hosearch{display:flex;flex-direction:column;gap:8px;margin-top:10px}
      .hosearch .btn{width:100%;min-height:44px;justify-content:center}
      .hores .honame{font-size:1.4rem;font-weight:800}
      .hotab{width:100%;margin-top:10px} .hotab td{padding:8px 4px;vertical-align:top}
      .hopay{width:100%;font-size:1.2rem;padding:16px;margin-top:12px}
      .hook{font-size:1.2rem;font-weight:800;color:#2f6f5e;margin:12px 0 0}
      .hocam{position:relative;background:#111;border-radius:4px;overflow:hidden;aspect-ratio:1/1;max-width:420px;margin:0 auto}
      .hocam video{width:100%;height:100%;object-fit:cover;display:block}
      .hoframe{position:absolute;inset:18%;border:2px solid rgba(255,255,255,.8);border-radius:4px}
    </style>
    <script src="assets/jsQR.js"></script>
    <script>
    (() => {
      const v = document.getElementById('hoVid'), msg = document.getElementById('hoMsg');
      const cv = document.createElement('canvas'), cx = cv.getContext('2d', {willReadFrequently: true});
      const self = <?= json_encode($self) ?>, last = <?= json_encode($code) ?>;
      let done = false;
      const codeOf = t => {
        const m = /[?&]c=([A-Za-z0-9]{8})\b/.exec(t) || /^\s*([A-Za-z0-9]{4})-?([A-Za-z0-9]{4})\s*$/.exec(t);
        return m ? (m[2] ? m[1] + m[2] : m[1]).toUpperCase() : '';
      };
      const tick = () => {
        if (done) return;
        if (v.readyState >= 2 && v.videoWidth) {
          const w = 480, hgt = Math.round(v.videoHeight * w / v.videoWidth);
          cv.width = w; cv.height = hgt;
          cx.drawImage(v, 0, 0, w, hgt);
          const r = jsQR(cx.getImageData(0, 0, w, hgt).data, w, hgt, {inversionAttempts: 'dontInvert'});
          if (r && r.data) {
            const c = codeOf(r.data);
            if (c && c !== last) {
              done = true;
              if (navigator.vibrate) navigator.vibrate(60);
              location.href = self + '&c=' + c;
              return;
            }
            if (!c) msg.textContent = 'Das ist kein PicSelect-Code.';
          }
        }
        requestAnimationFrame(tick);
      };
      if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
        msg.textContent = 'Kamera nicht verfügbar (nur über https). Code unten eintippen.';
        return;
      }
      navigator.mediaDevices.getUserMedia({video: {facingMode: 'environment'}, audio: false}).then(s => {
        v.srcObject = s; v.play(); msg.textContent = 'QR-Code der Karte oder des Kuvert-Zettels ins Bild halten.'; tick();
      }).catch(() => { msg.textContent = 'Kein Zugriff auf die Kamera. Code unten eintippen.'; });
    })();
    </script>
    <?php
    admin_foot();
}

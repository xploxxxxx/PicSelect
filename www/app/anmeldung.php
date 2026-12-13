<?php
// Online-Fragebogen vor dem Shooting: Eltern melden ihr Kind an, akzeptieren die AGB und wählen das Paket.
// Wird von index.php eingebunden (p=anmeldung&k=<Anmelde-Code des Kindergartens>).
declare(strict_types=1);

$regCode = norm_code((string)($_GET['k'] ?? ''));
$kg = $regCode !== '' ? row('SELECT * FROM kindergartens WHERE reg_code = ?', [$regCode]) : null;
if (!$kg) {
    page_head(t('Anmeldung'));
    echo '<div class="card" style="max-width:640px;margin:30px auto"><h1>' . h(t('Anmeldung')) . '</h1><p>' . h(t('Dieser Anmeldelink ist nicht gültig. Bitte den Link oder QR-Code vom Elternzettel verwenden.')) . '</p></div>';
    page_foot();
    exit;
}
$self = 'index.php?p=anmeldung&k=' . urlencode($regCode);
price_set(kg_set_id($kg));
$isOpen = registration_open($kg);
$groups = rows('SELECT * FROM groups_ WHERE kg_id = ? ORDER BY name', [$kg['id']]);
// Pakete je Gruppe (ohne Gruppen: die Vorlagen)
$pkgByGroup = [];
foreach ($groups as $g) {
    $pkgByGroup[(int)$g['id']] = packages_for((int)$g['id'], true);
}
if (!$groups) {
    $pkgByGroup[0] = packages_for(null, true);
}
$packages = array_merge(...array_values($pkgByGroup ?: [[]]));
$contact = setting('contact');

$f = ['first_name' => '', 'last_name' => '', 'group_id' => '', 'package_id' => '', 'parent_name' => '', 'parent_email' => '', 'parent_phone' => ''];
$errors = [];
if (!$post && !empty($_SESSION['reg_parent'])) { // „Weiteres Kind anmelden“: Elterndaten übernehmen
    $f = array_merge($f, array_intersect_key($_SESSION['reg_parent'], array_flip(['parent_name', 'parent_email', 'parent_phone'])));
}

if ($post) {
    check_csrf();
}
if ($post && $isOpen) {
    $maxLen = ['first_name' => 40, 'last_name' => 40, 'parent_name' => 80, 'parent_email' => 120, 'parent_phone' => 30];
    foreach ($f as $k => $_) {
        $f[$k] = trim((string)($_POST[$k] ?? ''));
        if (isset($maxLen[$k])) {
            $f[$k] = trim((string)preg_replace('/\s+/u', ' ', $f[$k]));
            if (mb_strlen($f[$k]) > $maxLen[$k]) { // nicht still abschneiden, sondern Bescheid geben
                $errors[] = t('Ein Eintrag ist zu lang (höchstens {n} Zeichen). Bitte kürzen.', ['n' => $maxLen[$k]]);
                $f[$k] = mb_substr($f[$k], 0, $maxLen[$k]);
            }
        }
    }
    if (trim((string)($_POST['website'] ?? '')) !== '') { // Honeypot gegen Bots
        redirect($self);
    }
    if ($f['first_name'] === '' || $f['last_name'] === '') {
        $errors[] = t('Bitte Vor- und Nachname des Kindes angeben.');
    }
    $gid = null;
    if ($groups) {
        $gid = (int)$f['group_id'];
        if (!in_array($gid, array_map('intval', array_column($groups, 'id')), true)) {
            $errors[] = t('Bitte die Gruppe auswählen.');
            $gid = null;
        }
    }
    $pkg = null;
    $noOrder = $f['package_id'] === 'none';
    $groupPkgs = $pkgByGroup[(int)$gid] ?? [];
    if ($groupPkgs && !$noOrder) {
        foreach ($groupPkgs as $pk) {
            if ((int)$pk['id'] === (int)$f['package_id']) {
                $pkg = $pk;
            }
        }
        if (!$pkg) {
            $errors[] = t('Bitte ein Paket auswählen.');
        }
    }
    $groupAns = (string)($_POST['group_ok'] ?? '');
    if ($noOrder && !in_array($groupAns, ['1', '0'], true)) {
        $errors[] = t('Bitte wähle aus, ob dein Kind beim Gruppenfoto dabei sein darf.');
    }
    if ($f['parent_name'] === '') {
        $errors[] = t('Bitte deinen Namen angeben.');
    }
    if ($f['parent_email'] !== '' && !filter_var($f['parent_email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = t('Die E-Mail-Adresse scheint nicht zu stimmen.');
    }
    // Keine Bestellung und nicht aufs Gruppenfoto: das Kind wird gar nicht fotografiert, nur die AGB sind nötig
    $noPhoto = $noOrder && $groupAns === '0';
    if (!isset($_POST['agree_terms']) || (!$noPhoto && !isset($_POST['agree_consent']))) {
        $errors[] = $noPhoto ? t('Bitte bestätige die AGB.') : t('Bitte AGB und Einwilligung bestätigen.');
    }
    if (!$errors) {
        $dup = val('SELECT 1 FROM children WHERE kg_id = ? AND lower(first_name) = lower(?) AND lower(last_name) = lower(?)',
            [$kg['id'], $f['first_name'], $f['last_name']]);
        if ($dup) {
            $errors[] = t('{kind} ist bereits angemeldet. Für Änderungen melde dich bitte direkt bei uns.', ['kind' => $f['first_name'] . ' ' . $f['last_name']]) . ($contact ? ' ' . $contact : '');
        }
    }
    $ipKey = 'reg:' . client_ip();
    q('DELETE FROM code_attempts WHERE ts < ?', [time() - 3600]);
    if (!$errors && (int)val('SELECT COUNT(*) FROM code_attempts WHERE ip = ?', [$ipKey]) >= 30) {
        $errors[] = t('Zu viele Anmeldungen in kurzer Zeit. Bitte später noch einmal versuchen.');
    }
    if (!$errors) {
        $now = gmdate('Y-m-d H:i:s');
        $groupOk = $noOrder ? (int)$groupAns : 1; // mit Paket ist das Kind ohnehin beim Gruppenfoto
        q('INSERT INTO children (kg_id, group_id, first_name, last_name, code, package_id, package_chosen_at, parent_name, parent_email, parent_phone, registered_at, terms_accepted_at, lang, no_order, consent_gallery, consent_group)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$kg['id'], $gid, $f['first_name'], $f['last_name'], gen_code(), $pkg ? $pkg['id'] : null, $pkg ? $now : null,
             $f['parent_name'], $f['parent_email'], $f['parent_phone'], $now, $now, lang(), $noOrder ? 1 : 0, $noPhoto ? 0 : 1, $groupOk]);
        $newId = (int)db()->lastInsertId();
        if ($pkg && (int)$pkg['n_photos'] === 0) { // nur Gruppenfoto: Preis von heute gilt für die automatische Bestellung
            q('UPDATE children SET reg_price_cents = ? WHERE id = ?', [(int)$pkg['price_cents'], $newId]);
        }
        q('INSERT INTO code_attempts (ip, ts) VALUES (?, ?)', [$ipKey, time()]);
        $_SESSION['reg_done'][] = $newId;
        $_SESSION['reg_parent'] = ['parent_name' => $f['parent_name'], 'parent_email' => $f['parent_email'], 'parent_phone' => $f['parent_phone']];
        $studio = setting('studio_name');
        $summary = fn() => t('Kind') . ': ' . $f['first_name'] . ' ' . $f['last_name'] . "\n" . t('Kindergarten') . ': ' . $kg['name'] .
            ($pkg ? "\n" . t('Paket') . ': ' . t($pkg['name']) . ' (' . money((int)$pkg['price_cents']) . ')' : ($noOrder ? "\n" . t('Paket') . ': ' . t('Keine Bestellung') : '')) .
            "\n" . t('Gruppenfoto') . ': ' . ($groupOk ? t('ja, mein Kind darf aufs Gruppenfoto') : t('nein, nicht aufs Gruppenfoto'));
        if ($f['parent_email'] !== '') {
            send_template($noPhoto ? 'deregistration' : 'registration', $f['parent_email'],
                ['eltern' => $f['parent_name'], 'kind' => $f['first_name'] . ' ' . $f['last_name'], 'details' => $summary()], 'child:' . $newId, lang());
        }
        if (setting('admin_email') !== '' && setting('admin_mail_reg', '0') === '1') {
            $prevLang = lang_set('de');
            $adminSummary = str_replace(['ja, mein Kind darf aufs Gruppenfoto', 'nein, nicht aufs Gruppenfoto'], ['ja (Einwilligung der Eltern)', 'nein (keine Einwilligung)'], $summary());
            lang_set($prevLang);
            send_mail(setting('admin_email'), ($noPhoto ? 'Abmeldung: ' : 'Neue Anmeldung: ') . $f['first_name'] . ' ' . $f['last_name'],
                $adminSummary . "\nElternteil: " . $f['parent_name'] . ' ' . $f['parent_email'] . ' ' . $f['parent_phone'] . (lang() !== 'de' ? "\nSprache: " . LANGS[lang()][1] : ''), 'admin', 'child:' . $newId);
        }
        redirect($self . '&ok=1');
    }
}

page_head(t('Anmeldung zum Fototag'));

// ---- Bestätigung ---------------------------------------------------------------
$done = array_map('intval', $_SESSION['reg_done'] ?? []);
if (isset($_GET['ok']) && $done) {
    $ph = implode(',', array_fill(0, count($done), '?'));
    $list = rows("SELECT c.*, g.name AS gname, " . SQL_PKG_NAME . " AS pkg_name, pk.price_cents, pk.n_photos FROM children c
        LEFT JOIN groups_ g ON g.id = c.group_id LEFT JOIN packages pk ON pk.id = c.package_id
        WHERE c.kg_id = ? AND c.id IN ($ph) ORDER BY c.id", array_merge([$kg['id']], $done));
    ?>
    <div class="card" style="max-width:640px;margin:20px auto">
      <?php $allOff = !array_filter($list, fn($c) => !((int)$c['no_order'] && !(int)$c['consent_group'])); ?>
      <h1><?= h($allOff ? t('Danke, wir haben es vermerkt: Dein Kind wird nicht fotografiert.') : t('Danke, die Anmeldung ist bei uns!')) ?></h1>
      <table class="regdone">
        <tr><th><?= h(t('Kind')) ?></th><th><?= h(t('Gruppe')) ?></th><th><?= h(t('Paket')) ?></th></tr>
        <?php foreach ($list as $c): ?>
        <tr><td><b><?= h(child_name($c)) ?></b></td><td><?= h($c['gname']) ?></td>
          <td><?= $c['pkg_name'] ? h(t($c['pkg_name'])) . ($c['price_cents'] !== null ? ' · ' . money((int)$c['price_cents']) : '') : '–' ?>
            <?php if ((int)$c['no_order']): ?><br><span class="small"><?= h(t('Gruppenfoto')) ?>: <?= h((int)$c['consent_group'] ? t('ja, mein Kind darf aufs Gruppenfoto') : t('nein, nicht aufs Gruppenfoto')) ?></span><?php endif; ?></td></tr>
        <?php endforeach; ?>
      </table>
      <?php $allNo = !array_filter($list, fn($c) => !(int)$c['no_order']); ?>
      <?php if ($allOff): ?>
      <p style="margin-top:14px"><?= h(t('Bestellen musst du nichts.')) ?></p>
      <?php elseif ($allNo): ?>
      <p style="margin-top:14px"><?= h(t('Dein Kind wird nicht einzeln fotografiert. Bestellen musst du nichts.')) ?></p>
      <?php else: ?>
      <p style="margin-top:14px"><?= h(t('Am Fototag bekommt dein Kind eine Karte mit dem Zugangscode. Damit siehst du die Fotos online und wählst die Bilder für dein Paket.')) ?> <?= h(t(kg_card_cfg($kg)['pay'])) ?>.</p>
      <?php endif; ?>
      <?php $pm = (string)($_SESSION['reg_parent']['parent_email'] ?? ''); if ($pm !== ''): ?><p class="small muted"><?= h(t('Eine Bestätigung ist an {adresse} unterwegs.', ['adresse' => $pm])) ?></p><?php endif; ?>
      <?php if ($isOpen): ?><a class="btn ghost" href="<?= h($self) ?>"><?= h(t('Weiteres Kind anmelden')) ?></a><?php endif; ?>
    </div>
    <?php
    page_foot();
    exit;
}

// ---- Geschlossen -----------------------------------------------------------------
if (!$isOpen) {
    echo '<div class="card" style="max-width:640px;margin:30px auto"><h1>' . h(t('Anmeldung zum Fototag')) . '</h1><p class="muted">' . h($kg['name']) . '</p>' .
        '<p>' . h(t('Die Anmeldung ist derzeit geschlossen.')) . ($contact ? ' ' . h(t('Bei Fragen:')) . ' ' . h($contact) : '') . '</p></div>';
    page_foot();
    exit;
}

// ---- Formular --------------------------------------------------------------------
?>
<div style="max-width:760px;margin:0 auto">
  <h1><?= h(t('Anmeldung zum Fototag')) ?></h1>
  <p class="muted"><?= h($kg['name']) ?><?= $kg['shoot_date'] ? ' · ' . h(t('Fototag am {datum}', ['datum' => date_de($kg['shoot_date'])])) : '' ?><?= $kg['reg_deadline'] ? ' · ' . h(t('Anmeldung bis {datum}', ['datum' => date_de($kg['reg_deadline'])])) : '' ?></p>
  <?php foreach ($errors as $e): ?><div class="flash flash-err"><?= h($e) ?></div><?php endforeach; ?>
  <form method="post" action="<?= h($self) ?>">
    <?= csrf_field() ?>
    <input type="text" name="website" value="" tabindex="-1" autocomplete="off" style="position:absolute;width:1px;height:1px;opacity:0;overflow:hidden;clip:rect(0 0 0 0);pointer-events:none" aria-hidden="true">
    <div class="card">
      <h2 style="margin-top:0"><?= h(t('Dein Kind')) ?></h2>
      <div class="row">
        <div><label for="fn"><?= h(t('Vorname')) ?></label><input type="text" id="fn" name="first_name" required maxlength="40" autocomplete="off" value="<?= h($f['first_name']) ?>"></div>
        <div><label for="ln"><?= h(t('Nachname')) ?></label><input type="text" id="ln" name="last_name" required maxlength="40" autocomplete="off" value="<?= h($f['last_name']) ?>"></div>
      </div>
      <p class="small muted" style="margin-top:4px"><?= h(t('Bitte den Namen in lateinischer Schrift eintragen, so wie er im Kindergarten bekannt ist.')) ?></p>
      <?php if ($groups): ?>
      <label for="grp"><?= h(t('Gruppe')) ?></label>
      <select id="grp" name="group_id" required>
        <option value=""><?= h(t('Bitte wählen …')) ?></option>
        <?php foreach ($groups as $g): ?><option value="<?= $g['id'] ?>" <?= (string)$g['id'] === $f['group_id'] ? 'selected' : '' ?>><?= h($g['name']) ?></option><?php endforeach; ?>
      </select>
      <?php endif; ?>
    </div>

    <?php if ($packages): ?>
    <div class="card">
      <h2 style="margin-top:0"><?= h(t('Paket')) ?></h2>
      <p class="muted"><?= h(t('Die Wahl ist verbindlich. Sie bestimmt, ob und wie dein Kind fotografiert wird. Ein späterer Wechsel auf ein kleineres Paket ist nicht möglich.')) ?></p>
      <?php foreach ($pkgByGroup as $gidK => $list):
          $gname = '';
          foreach ($groups as $g) {
              if ((int)$g['id'] === $gidK) {
                  $gname = $g['name'];
              }
          } ?>
      <div class="pkgset" data-group="<?= $gidK ?>">
        <?php if (count($pkgByGroup) > 1): ?><h3 class="pkgset-title"><?= h($gname) ?></h3><?php endif; ?>
        <div class="pkgs">
        <?php foreach ($list as $pk): ?>
        <label class="pkg pkg-radio">
          <?php if (!empty($pk['featured'])): ?><span class="favbadge">★ <?= h(t('Beliebteste Wahl')) ?></span><?php endif; ?>
          <span style="display:flex;gap:8px;align-items:center"><input type="radio" name="package_id" value="<?= $pk['id'] ?>" required <?= (string)$pk['id'] === $f['package_id'] ? 'checked' : '' ?>>
            <span class="pkg-name"><?= h(t($pk['name'])) ?></span></span>
          <span class="pkg-price"><?= money((int)$pk['price_cents']) ?></span>
          <?php if ($pk['description']): ?><span><?= nl2br(h(t($pk['description']))) ?></span><?php endif; ?>
          <span class="small muted"><?= h(t('Enthält: {inhalt}', ['inhalt' => package_contents($pk)])) ?><?= digital_offer($pk) !== null ? '. ' . h(t('Später optional: die Wunschfotos auch als Datei + {betrag}', ['betrag' => money(digital_offer($pk))])) : '' ?></span>
          <?php if ((int)$pk['n_photos'] === 0): ?><span class="small" style="color:var(--warn)"><?= h(t('Dein Kind wird nicht einzeln fotografiert, es ist nur am Gruppenfoto.')) ?> <b><?= h(t('Das Gruppenfoto wird damit verbindlich bestellt ({preis}).', ['preis' => money((int)$pk['price_cents'])])) ?></b></span><?php endif; ?>
        </label>
        <?php endforeach; ?>
        <label class="pkg pkg-radio pkg-none">
          <span style="display:flex;gap:8px;align-items:center"><input type="radio" name="package_id" value="none" required <?= $f['package_id'] === 'none' ? 'checked' : '' ?>>
            <span class="pkg-name"><?= h(t('Keine Bestellung')) ?></span></span>
          <span class="small muted"><?= h(t('Mein Kind wird nicht einzeln fotografiert. Ob es beim Gruppenfoto dabei sein darf, bestätigst du unten.')) ?></span>
        </label>
        </div>
      </div>
      <?php endforeach; ?>
      <p class="small muted pkg-hint" hidden><?= h(t('Bitte zuerst die Gruppe wählen.')) ?></p>
      <fieldset class="groupq" hidden style="border:2px solid var(--accent);border-radius:10px;padding:12px 14px;margin:14px 0 0">
        <legend style="font-weight:700;padding:0 6px"><?= h(t('Darf dein Kind beim Gruppenfoto dabei sein?')) ?></legend>
        <label style="font-weight:400"><input type="radio" name="group_ok" value="1" <?= ($_POST['group_ok'] ?? '') === '1' ? 'checked' : '' ?>> <?= h(t('Ja, ich erlaube, dass mein Kind beim Gruppenfoto fotografiert wird. Das Gruppenfoto sehen alle Eltern der Gruppe.')) ?></label>
        <label style="font-weight:400"><input type="radio" name="group_ok" value="0" <?= ($_POST['group_ok'] ?? '') === '0' ? 'checked' : '' ?>> <?= h(t('nein, nicht aufs Gruppenfoto')) ?></label>
      </fieldset>
    </div>
    <script>
    (function(){
      const sel = document.getElementById('grp'); if (!sel) return;
      const sets = [...document.querySelectorAll('.pkgset')], hint = document.querySelector('.pkg-hint');
      const upd = () => { let any = false;
        sets.forEach(s => { const on = s.dataset.group === sel.value; s.hidden = !on; any = any || on;
          s.querySelectorAll('input').forEach(i => { i.disabled = !on; if (!on) i.checked = false; }); });
        hint.hidden = any; document.querySelectorAll('.pkgset-title').forEach(t => t.hidden = true); };
      sel.addEventListener('change', upd); upd();
    })();
    (function(){ // Gruppenfoto-Frage nur bei „Keine Bestellung“, dann Pflicht
      const q = document.querySelector('.groupq'); if (!q) return;
      const upd = () => { const none = !!document.querySelector('input[name=package_id][value=none]:checked');
        q.hidden = !none; q.querySelectorAll('input').forEach(i => { i.required = none; });
        // „Keine Bestellung“ und „nein“ zum Gruppenfoto: Kind wird nicht fotografiert, nur die AGB ankreuzen
        const noPhoto = none && !!document.querySelector('input[name=group_ok][value="0"]:checked');
        const cl = document.querySelector('.consentline'); if (cl) { cl.hidden = noPhoto; cl.querySelector('input').required = !noPhoto; }
        const rb = document.getElementById('regbtn'); if (rb) { rb.dataset.on = rb.dataset.on || rb.textContent; rb.textContent = noPhoto ? rb.dataset.off : rb.dataset.on; } };
      document.addEventListener('change', e => { if (e.target.name === 'package_id' || e.target.name === 'group_ok' || e.target.id === 'grp') upd(); }); upd();
    })();
    </script>
    <?php endif; ?>

    <div class="card">
      <h2 style="margin-top:0"><?= h(t('Erziehungsberechtigte Person')) ?></h2>
      <label for="pn"><?= h(t('Dein Name')) ?></label><input type="text" id="pn" name="parent_name" required maxlength="80" autocomplete="name" value="<?= h($f['parent_name']) ?>">
      <div class="row">
        <div><label for="pe"><?= h(t('E-Mail (empfohlen: Bestätigung und Nachricht, wenn die Fotos online sind)')) ?></label><input type="email" id="pe" name="parent_email" maxlength="120" autocomplete="email" dir="ltr" value="<?= h($f['parent_email']) ?>"></div>
        <div><label for="pp"><?= h(t('Telefon (optional)')) ?></label><input type="tel" id="pp" name="parent_phone" maxlength="30" autocomplete="tel" dir="ltr" value="<?= h($f['parent_phone']) ?>"></div>
      </div>
    </div>

    <div class="card">
      <h2 style="margin-top:0"><?= h(t('AGB und Einwilligung')) ?></h2>
      <?= lang_legal_note() ?>
      <div class="terms" lang="de" dir="ltr"><?= nl2br(h(setting('terms_text'))) ?></div>
      <label class="agree"><input type="checkbox" name="agree_terms" required <?= isset($_POST['agree_terms']) ? 'checked' : '' ?>><span><?= h(t('Ich habe die AGB gelesen und akzeptiere sie.')) ?></span></label>
      <label class="agree consentline"><input type="checkbox" name="agree_consent" required <?= isset($_POST['agree_consent']) ? 'checked' : '' ?>><span><?= h(t(setting('consent_text'))) ?></span></label>
      <p class="small muted"><?= h(t('Die Fotos werden nicht für Werbung verwendet und nicht an Dritte weitergegeben, außer an das Fotolabor für die Abzüge.')) ?>
        <a href="index.php?p=datenschutz" target="_blank"><?= h(t('Datenschutzerklärung')) ?></a></p>
      <div class="actions"><button class="btn" id="regbtn" data-off="<?= h(t('Abmeldung senden')) ?>"><?= h(t('Verbindlich anmelden')) ?></button></div>
    </div>
  </form>
</div>
<?php
page_foot();

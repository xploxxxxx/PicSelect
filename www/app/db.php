<?php
declare(strict_types=1);

function db(): PDO
{
    static $pdo = null;
    if ($pdo) {
        return $pdo;
    }
    $pdo = new PDO('sqlite:' . DATA_DIR . '/picselect.sqlite');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->exec('PRAGMA journal_mode = WAL');
    $pdo->exec('PRAGMA busy_timeout = 5000');
    migrate($pdo);
    return $pdo;
}

function migrate(PDO $pdo): void
{
    $v = (int)$pdo->query('PRAGMA user_version')->fetchColumn();
    if ($v < 1) {
        $pdo->exec(<<<SQL
CREATE TABLE settings (k TEXT PRIMARY KEY, v TEXT);
CREATE TABLE admins (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  username TEXT UNIQUE NOT NULL,
  pass_hash TEXT NOT NULL
);
CREATE TABLE kindergartens (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  name TEXT NOT NULL,
  shoot_date TEXT,
  order_deadline TEXT,
  gallery_until TEXT,
  active INTEGER NOT NULL DEFAULT 1,
  notes TEXT,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE groups_ (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  kg_id INTEGER NOT NULL REFERENCES kindergartens(id) ON DELETE CASCADE,
  name TEXT NOT NULL,
  code TEXT UNIQUE NOT NULL
);
CREATE TABLE children (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  kg_id INTEGER NOT NULL REFERENCES kindergartens(id) ON DELETE CASCADE,
  group_id INTEGER REFERENCES groups_(id) ON DELETE SET NULL,
  first_name TEXT NOT NULL DEFAULT '',
  last_name TEXT NOT NULL DEFAULT '',
  code TEXT UNIQUE NOT NULL,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE photos (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  kg_id INTEGER NOT NULL REFERENCES kindergartens(id) ON DELETE CASCADE,
  child_id INTEGER REFERENCES children(id) ON DELETE CASCADE,
  group_id INTEGER REFERENCES groups_(id) ON DELETE CASCADE,
  orig_name TEXT NOT NULL,
  file TEXT NOT NULL,
  width INTEGER, height INTEGER,
  sort INTEGER NOT NULL DEFAULT 0,
  hidden INTEGER NOT NULL DEFAULT 0,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX photos_child ON photos(child_id);
CREATE INDEX photos_group ON photos(group_id);
CREATE TABLE products (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  name TEXT NOT NULL,
  description TEXT,
  lab_code TEXT,
  price_cents INTEGER NOT NULL,
  active INTEGER NOT NULL DEFAULT 1,
  sort INTEGER NOT NULL DEFAULT 0
);
CREATE TABLE orders (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  order_no TEXT UNIQUE,
  kg_id INTEGER NOT NULL REFERENCES kindergartens(id) ON DELETE CASCADE,
  child_id INTEGER REFERENCES children(id) ON DELETE SET NULL,
  parent_name TEXT NOT NULL,
  email TEXT, phone TEXT, note TEXT,
  total_cents INTEGER NOT NULL DEFAULT 0,
  status TEXT NOT NULL DEFAULT 'offen',
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  paid_at TEXT
);
CREATE TABLE order_items (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  order_id INTEGER NOT NULL REFERENCES orders(id) ON DELETE CASCADE,
  photo_id INTEGER REFERENCES photos(id) ON DELETE SET NULL,
  photo_orig_name TEXT,
  product_id INTEGER REFERENCES products(id) ON DELETE SET NULL,
  product_name TEXT NOT NULL,
  lab_code TEXT,
  unit_cents INTEGER NOT NULL,
  qty INTEGER NOT NULL
);
CREATE TABLE code_attempts (ip TEXT NOT NULL, ts INTEGER NOT NULL);

INSERT INTO products (name, description, lab_code, price_cents, sort) VALUES
 ('Foto 10×15', 'Abzug matt', '10x15', 500, 1),
 ('Foto 13×18', 'Abzug matt', '13x18', 800, 2),
 ('Foto 20×30', 'Abzug matt', '20x30', 1500, 3),
 ('Digitale Datei', 'Hochauflösend, per Mail/Download', 'digital', 1200, 4);
INSERT INTO settings (k, v) VALUES
 ('studio_name', 'Fotostudio'),
 ('gallery_intro', 'Willkommen in der Online-Galerie! Wähle deine Lieblingsfotos und das gewünschte Format. Bezahlt wird bar im Kindergarten bei der Ausgabe.'),
 ('contact', ''),
 ('privacy_text', 'Die Fotos sind nur mit dem persönlichen Zugangscode sichtbar. Bitte gib den Code nicht weiter.'),
 ('watermark_text', 'MUSTER'),
 ('mail_enabled', '0'),
 ('admin_email', '');
PRAGMA user_version = 1;
SQL);
    }
    if ($v < 2) {
        // Pakete: Eltern wählen bei der Erstbestellung ein Paket und dafür ihre Wunschfotos
        $pdo->exec(<<<SQL
CREATE TABLE packages (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  name TEXT NOT NULL,
  description TEXT,
  price_cents INTEGER NOT NULL,
  n_photos INTEGER NOT NULL DEFAULT 1,
  with_group INTEGER NOT NULL DEFAULT 1,
  portrait_items TEXT,
  group_items TEXT,
  active INTEGER NOT NULL DEFAULT 1,
  sort INTEGER NOT NULL DEFAULT 0
);
ALTER TABLE order_items ADD COLUMN kind TEXT NOT NULL DEFAULT 'extra';
ALTER TABLE order_items ADD COLUMN package_id INTEGER;
INSERT INTO packages (name, description, price_cents, n_photos, with_group, portrait_items, group_items, sort) VALUES
 ('Gruppenbild', 'Nur das Gruppenfoto als Abzug.', 1200, 0, 1, '', '1x 20x30', 1),
 ('Standard-Paket', '1 Wunschfoto in mehreren Größen und das Gruppenfoto.', 2900, 1, 1, '1x 20x30, 2x 13x18, 4x 10x15', '1x 20x30', 2),
 ('Premium-Paket', '3 Wunschfotos in mehreren Größen, dazu die digitalen Dateien und das Gruppenfoto.', 4900, 3, 1, '1x 20x30, 2x 13x18, 1x digital', '1x 20x30', 3);
INSERT OR IGNORE INTO settings (k, v) VALUES ('require_package', '1');
PRAGMA user_version = 2;
SQL);
    }
    if ($v < 3) {
        // Paketwahl wird je Kind dauerhaft gespeichert und ist verbindlich (kein Wechsel auf ein kleineres Paket)
        $pdo->exec(<<<SQL
ALTER TABLE children ADD COLUMN package_id INTEGER;
ALTER TABLE children ADD COLUMN package_chosen_at TEXT;
UPDATE children SET package_id = (
    SELECT i.package_id FROM order_items i JOIN orders o ON o.id = i.order_id
    WHERE o.child_id = children.id AND o.status <> 'storniert' AND i.kind = 'package' ORDER BY o.id LIMIT 1);
PRAGMA user_version = 3;
SQL);
    }
    if ($v < 4) {
        // Online-Fragebogen vor dem Shooting: Anmeldung je Kindergarten, Elternkontakt und AGB-Zustimmung je Kind
        $pdo->exec(<<<SQL
ALTER TABLE kindergartens ADD COLUMN reg_code TEXT;
ALTER TABLE kindergartens ADD COLUMN reg_open INTEGER NOT NULL DEFAULT 0;
ALTER TABLE kindergartens ADD COLUMN reg_deadline TEXT;
ALTER TABLE children ADD COLUMN parent_name TEXT;
ALTER TABLE children ADD COLUMN parent_email TEXT;
ALTER TABLE children ADD COLUMN parent_phone TEXT;
ALTER TABLE children ADD COLUMN registered_at TEXT;
ALTER TABLE children ADD COLUMN terms_accepted_at TEXT;
INSERT OR IGNORE INTO settings (k, v) VALUES
 ('terms_text', 'Hier stehen deine AGB (unter Einstellungen anpassen): Preise, Zahlungsweise, Lieferung, Rückgabe.'),
 ('consent_text', 'Ich bin erziehungsberechtigt und willige ein, dass mein Kind im Kindergarten fotografiert wird und die Fotos in einer passwortgeschützten Online-Galerie nur für mich zur Auswahl und Bestellung bereitgestellt werden. Die Einwilligung kann ich jederzeit widerrufen.');
PRAGMA user_version = 4;
SQL);
    }
    if ($v < 5) {
        // Datei-Upgrade je Paket: alle fürs Paket gewählten Fotos zusätzlich als Datei
        $pdo->exec(<<<SQL
ALTER TABLE packages ADD COLUMN digital_price_cents INTEGER NOT NULL DEFAULT 0;
ALTER TABLE packages ADD COLUMN digital_group INTEGER NOT NULL DEFAULT 0;
PRAGMA user_version = 5;
SQL);
        if ((int)$pdo->query('SELECT COUNT(*) FROM admins')->fetchColumn() === 0) {
            // Neuinstallation: Beispielwerte so setzen, dass Dateien nicht billiger sind als Abzüge
            $pdo->exec(<<<SQL
UPDATE packages SET digital_price_cents = 1900 WHERE name = 'Standard-Paket';
UPDATE packages SET digital_price_cents = 3900, portrait_items = '1x 20x30, 2x 13x18',
    description = '3 Wunschfotos in mehreren Größen und das Gruppenfoto.' WHERE name = 'Premium-Paket';
UPDATE products SET name = 'Datei (ohne Abzug)', description = 'Hochauflösend, für den privaten Gebrauch', price_cents = 2500 WHERE lab_code = 'digital';
INSERT INTO products (name, description, lab_code, price_cents, sort) VALUES
 ('Foto 13×18 + Datei', 'Abzug matt und die Datei dazu', '13x18, digital', 2900, 5);
SQL);
        }
    }
    if ($v < 6) {
        // Server-Version: Kunden mit Art, Pakete je Gruppe, Karten ohne Namen, Lieblingsfotos,
        // Import am Server, Mail-Protokoll, Erinnerungen, Bearbeitung/Fertig/Labor, Download-Links
        $pdo->beginTransaction();
        $pdo->exec(<<<SQL
ALTER TABLE kindergartens ADD COLUMN kind TEXT NOT NULL DEFAULT 'Kindergarten';
ALTER TABLE kindergartens ADD COLUMN card_cfg TEXT;
ALTER TABLE kindergartens ADD COLUMN closed_at TEXT;
ALTER TABLE kindergartens ADD COLUMN edit_exported_at TEXT;
ALTER TABLE kindergartens ADD COLUMN lab_built_at TEXT;
ALTER TABLE packages ADD COLUMN group_id INTEGER REFERENCES groups_(id) ON DELETE CASCADE;
ALTER TABLE children ADD COLUMN card_type TEXT NOT NULL DEFAULT 'named';
ALTER TABLE children ADD COLUMN batch_id INTEGER;
ALTER TABLE children ADD COLUMN claimed_at TEXT;
ALTER TABLE photos ADD COLUMN taken_at TEXT;
ALTER TABLE photos ADD COLUMN import_job INTEGER;
ALTER TABLE photos ADD COLUMN final_file TEXT;
ALTER TABLE photos ADD COLUMN final_src_mtime INTEGER;
ALTER TABLE photos ADD COLUMN final_at TEXT;
CREATE TABLE card_batches (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  kg_id INTEGER NOT NULL REFERENCES kindergartens(id) ON DELETE CASCADE,
  group_id INTEGER REFERENCES groups_(id) ON DELETE SET NULL,
  n INTEGER NOT NULL DEFAULT 0,
  summary TEXT,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE favorites (
  child_id INTEGER NOT NULL REFERENCES children(id) ON DELETE CASCADE,
  photo_id INTEGER NOT NULL REFERENCES photos(id) ON DELETE CASCADE,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (child_id, photo_id)
);
CREATE TABLE import_jobs (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  folder TEXT NOT NULL,
  status TEXT NOT NULL DEFAULT 'neu',
  n_files INTEGER NOT NULL DEFAULT 0,
  n_cards INTEGER NOT NULL DEFAULT 0,
  n_assigned INTEGER NOT NULL DEFAULT 0,
  n_warn INTEGER NOT NULL DEFAULT 0,
  note TEXT,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE import_files (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  job_id INTEGER NOT NULL REFERENCES import_jobs(id) ON DELETE CASCADE,
  rel_path TEXT NOT NULL,
  size INTEGER NOT NULL,
  mtime INTEGER NOT NULL,
  seq INTEGER NOT NULL DEFAULT 0,
  taken_at TEXT,
  qr TEXT,
  card_kind TEXT,
  card_ref INTEGER,
  target TEXT,
  note TEXT,
  photo_id INTEGER,
  UNIQUE (rel_path, size, mtime)
);
CREATE INDEX import_files_job ON import_files(job_id, seq);
CREATE TABLE mail_log (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  to_addr TEXT, subject TEXT, kind TEXT, ref TEXT,
  ok INTEGER NOT NULL DEFAULT 0, error TEXT
);
CREATE TABLE reminders (
  child_id INTEGER NOT NULL REFERENCES children(id) ON DELETE CASCADE,
  kind TEXT NOT NULL,
  sent_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (child_id, kind)
);
CREATE TABLE deliveries (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  order_id INTEGER NOT NULL UNIQUE REFERENCES orders(id) ON DELETE CASCADE,
  token TEXT NOT NULL UNIQUE,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  sent_at TEXT,
  expires_at TEXT,
  downloads INTEGER NOT NULL DEFAULT 0
);
CREATE TABLE worker_log (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  ts TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  level TEXT NOT NULL DEFAULT 'info',
  msg TEXT NOT NULL
);
UPDATE children SET card_type = 'anon' WHERE first_name = '' AND last_name = '';
UPDATE children SET claimed_at = registered_at WHERE registered_at IS NOT NULL;
INSERT OR IGNORE INTO settings (k, v) VALUES
 ('import_auto_publish', '1'),
 ('import_sort', 'exif'),
 ('reminder_days', '7,1'),
 ('auto_close', '1'),
 ('auto_lab', '1'),
 ('auto_deliver', '1'),
 ('delivery_days', '60'),
 ('notify_online', '1'),
 ('overflow_codes', '13x18|digital|13x18, digital'),
 ('mail_from_name', ''),
 ('smtp_host', ''), ('smtp_port', '587'), ('smtp_secure', 'tls'), ('smtp_user', ''), ('smtp_pass', ''), ('smtp_from', '');
SQL);
        // Pakete je Gruppe: die bisherigen Pakete werden zur Vorlage und in jede Gruppe kopiert
        $tpl = $pdo->query('SELECT * FROM packages WHERE group_id IS NULL ORDER BY sort, id')->fetchAll();
        $ins = $pdo->prepare('INSERT INTO packages (name, description, price_cents, n_photos, with_group, portrait_items, group_items, active, sort, digital_price_cents, digital_group, group_id)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?)');
        $remap = $pdo->prepare('UPDATE children SET package_id = ? WHERE group_id = ? AND package_id = ?');
        foreach ($pdo->query('SELECT id FROM groups_')->fetchAll() as $g) {
            foreach ($tpl as $t) {
                $ins->execute([$t['name'], $t['description'], $t['price_cents'], $t['n_photos'], $t['with_group'], $t['portrait_items'],
                    $t['group_items'], $t['active'], $t['sort'], $t['digital_price_cents'], $t['digital_group'], $g['id']]);
                $remap->execute([(int)$pdo->lastInsertId(), $g['id'], $t['id']]);
            }
        }
        $pdo->exec('PRAGMA user_version = 6');
        $pdo->commit();
    }
    if ($v < 7) {
        // Soll-Anzahl Kinder (Abgleich mit dem Kindergarten) und Sprache der Eltern
        $pdo->beginTransaction();
        $pdo->exec(<<<'SQL'
ALTER TABLE groups_ ADD COLUMN expected INTEGER;
ALTER TABLE kindergartens ADD COLUMN expected INTEGER;
ALTER TABLE children ADD COLUMN lang TEXT;
ALTER TABLE orders ADD COLUMN lang TEXT;
SQL);
        $pdo->exec('PRAGMA user_version = 7');
        $pdo->commit();
    }
    if ($v < 8) {
        // „Keine Bestellung“ im Fragebogen: Kind nur beim Gruppenfoto, kein Paket
        $pdo->exec('ALTER TABLE children ADD COLUMN no_order INTEGER NOT NULL DEFAULT 0');
        $pdo->exec('PRAGMA user_version = 8');
    }
    if ($v < 9) {
        // Pakete aus Produkten, Fototag als Zeitraum, manuelle Freigabe von Galerie und Downloads
        $pdo->beginTransaction();
        $pdo->exec(<<<'SQL'
ALTER TABLE packages ADD COLUMN items TEXT;
ALTER TABLE packages ADD COLUMN group_product_id INTEGER;
ALTER TABLE packages ADD COLUMN group_qty INTEGER NOT NULL DEFAULT 1;
ALTER TABLE packages ADD COLUMN digital_extra_cents INTEGER;
ALTER TABLE kindergartens ADD COLUMN shoot_date_to TEXT;
ALTER TABLE kindergartens ADD COLUMN published_at TEXT;
ALTER TABLE kindergartens ADD COLUMN downloads_released_at TEXT;
INSERT OR IGNORE INTO settings (k, v) VALUES ('digital_extra_cents', '900');
UPDATE kindergartens SET published_at = CURRENT_TIMESTAMP WHERE active = 1 AND EXISTS (SELECT 1 FROM photos p WHERE p.kg_id = kindergartens.id);
UPDATE kindergartens SET downloads_released_at = CURRENT_TIMESTAMP WHERE EXISTS (SELECT 1 FROM deliveries d JOIN orders o ON o.id = d.order_id WHERE o.kg_id = kindergartens.id);
SQL);
        // Fotosticker als Produkt (für die Pakete), falls es ihn noch nicht gibt
        if (!$pdo->query("SELECT 1 FROM products WHERE lower(name) LIKE '%sticker%' OR lower(lab_code) LIKE '%sticker%'")->fetchColumn()) {
            $pdo->exec("INSERT INTO products (name, description, lab_code, price_cents, sort, active) VALUES ('16x Fotosticker', '16 Sticker von einem Foto', '16x Fotosticker', 1200, 5, 1)");
        }
        // bisherige Inhalte („2x 13x18, 1x 20x30“) in Produkte umwandeln
        foreach ($pdo->query('SELECT * FROM packages')->fetchAll() as $pk) {
            $items = [];
            foreach (parse_pkg_items($pk['portrait_items']) as [$qn, $code]) {
                $items[] = ['p' => product_for_code($code), 'q' => $qn];
            }
            $grp = parse_pkg_items($pk['group_items']);
            $gp = $grp ? product_for_code($grp[0][1]) : ((int)$pk['with_group'] ? product_for_code('13x18') : null);
            $st = $pdo->prepare('UPDATE packages SET items = ?, group_product_id = ?, group_qty = ? WHERE id = ?');
            $st->execute([json_encode($items), $gp, $grp ? $grp[0][0] : 1, $pk['id']]);
        }
        // Paket-Vorlagen wie besprochen; „Keine Bestellung“ gibt es jetzt im Fragebogen statt als Paket
        $p1318 = product_for_code('13x18');
        $stk = (int)$pdo->query("SELECT id FROM products WHERE lower(name) LIKE '%sticker%' OR lower(lab_code) LIKE '%sticker%' ORDER BY active DESC, id LIMIT 1")->fetchColumn();
        $tpl = [
            'Gruppenbild' => ['Nur das Gruppenfoto als Abzug.', 1600, 0, [], 0, 1],
            'Standard-Paket' => ['1 Wunschfoto: 2 Abzüge 13×18 und Fotosticker, dazu das Gruppenfoto.', 3400, 1, [['p' => $p1318, 'q' => 2], ['p' => $stk, 'q' => 1]], 1200, 2],
            'Premium-Paket' => ['Bis zu 5 Wunschfotos: 4 Abzüge 13×18 und Fotosticker, dazu das Gruppenfoto.', 5500, 5, [['p' => $p1318, 'q' => 4], ['p' => $stk, 'q' => 1]], 3900, 3],
        ];
        foreach ($tpl as $name => [$desc, $price, $n, $items, $dig, $sort]) {
            $id = $pdo->query('SELECT id FROM packages WHERE group_id IS NULL AND name = ' . $pdo->quote($name))->fetchColumn();
            $vals = [$desc, $price, $n, json_encode($items), 1, $p1318, 1, $dig, 0, $sort, 1];
            if ($id) {
                $pdo->prepare('UPDATE packages SET description=?, price_cents=?, n_photos=?, items=?, with_group=?, group_product_id=?, group_qty=?, digital_price_cents=?, digital_group=?, sort=?, active=? WHERE id = ?')
                    ->execute(array_merge($vals, [$id]));
            } else {
                $pdo->prepare('INSERT INTO packages (description, price_cents, n_photos, items, with_group, group_product_id, group_qty, digital_price_cents, digital_group, sort, active, name, portrait_items, group_items) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,\'\',\'\')')
                    ->execute(array_merge($vals, [$name]));
            }
        }
        $pdo->exec("UPDATE packages SET active = 0 WHERE name = 'Keine Bestellung'");
        $pdo->exec('PRAGMA user_version = 9');
        $pdo->commit();
    }
    if ($v < 10) {
        // 2.2: Paket aus der Anmeldung als Untergrenze, getrennte Zustimmungen, Admin-Protokoll, Fristen, Datenschutz-Seiten
        $pdo->beginTransaction();
        $pdo->exec(<<<'SQL'
ALTER TABLE children ADD COLUMN reg_package_id INTEGER;
ALTER TABLE children ADD COLUMN consent_gallery INTEGER;
ALTER TABLE children ADD COLUMN consent_group INTEGER;
ALTER TABLE children ADD COLUMN cart_json TEXT;
UPDATE children SET reg_package_id = package_id WHERE package_id IS NOT NULL;
UPDATE children SET consent_gallery = 1, consent_group = 1 WHERE registered_at IS NOT NULL OR claimed_at IS NOT NULL;
ALTER TABLE kindergartens ADD COLUMN offline_at TEXT;
ALTER TABLE kindergartens ADD COLUMN purged_at TEXT;
CREATE TABLE IF NOT EXISTS admin_log (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  ts TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  admin_id INTEGER,
  admin_name TEXT,
  ip TEXT,
  action TEXT NOT NULL,
  ref TEXT,
  details TEXT
);
CREATE INDEX IF NOT EXISTS admin_log_ts ON admin_log(ts);
CREATE TRIGGER IF NOT EXISTS children_reg_package AFTER INSERT ON children
  WHEN NEW.reg_package_id IS NULL AND NEW.package_id IS NOT NULL
  BEGIN UPDATE children SET reg_package_id = NEW.package_id WHERE id = NEW.id; END;
INSERT OR IGNORE INTO settings (k, v) VALUES ('gallery_offline_days', '14');
INSERT OR IGNORE INTO settings (k, v) VALUES ('delete_unordered_months', '6');
INSERT OR IGNORE INTO settings (k, v) VALUES ('admin_log_days', '365');
INSERT OR IGNORE INTO settings (k, v) VALUES ('privacy_page', '');
UPDATE settings SET v = 'Ich bin erziehungsberechtigt und willige ein, dass mein Kind im Kindergarten fotografiert wird und die Fotos in einer passwortgeschützten Online-Galerie nur für mich zur Auswahl und Bestellung bereitgestellt werden. Die Einwilligung kann ich jederzeit widerrufen.'
  WHERE k = 'consent_text' AND v LIKE 'Ich bin erziehungsberechtigt und willige ein, dass mein Kind im Kindergarten fotografiert wird und die Fotos in einer passwortgeschützten Online-Galerie zur Bestellung bereitgestellt werden.%';
INSERT OR IGNORE INTO settings (k, v) VALUES ('imprint_page', '');
SQL);
        $pdo->exec('PRAGMA user_version = 10');
        $pdo->commit();
    }
    if ($v < 11) {
        // 2.2.4: Pakete erst ab einer Mindestzahl Lieblingsfotos
        $pdo->beginTransaction();
        $pdo->exec('ALTER TABLE packages ADD COLUMN min_favs INTEGER NOT NULL DEFAULT 0');
        $pdo->exec('PRAGMA user_version = 11');
        $pdo->commit();
    }
    if ($v < 12) {
        // 2.3: Überhang-Preis nur noch je Paket (bisheriger Standard wird fest eingetragen);
        // Produkte bekommen „auch fürs Gruppenfoto“ – Sticker gibt es nicht als Gruppenfoto
        $pdo->beginTransaction();
        $pdo->exec(<<<'SQL'
UPDATE packages SET digital_extra_cents = COALESCE((SELECT CAST(v AS INTEGER) FROM settings WHERE k = 'digital_extra_cents' AND v <> ''), 900)
  WHERE digital_extra_cents IS NULL;
ALTER TABLE products ADD COLUMN group_ok INTEGER NOT NULL DEFAULT 1;
UPDATE products SET group_ok = 0 WHERE lower(name) LIKE '%sticker%' OR lower(lab_code) LIKE '%sticker%';
SQL);
        $pdo->exec('PRAGMA user_version = 12');
        $pdo->commit();
    }
    if ($v < 13) {
        // 2.4: Übersetzungen für Texte aus dem Admin (Pakete, Produkte …), erstellt über die Claude-Schnittstelle
        $pdo->beginTransaction();
        $pdo->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS translations (
  src TEXT NOT NULL,
  lang TEXT NOT NULL,
  text TEXT NOT NULL DEFAULT '',
  checked INTEGER NOT NULL DEFAULT 0,
  updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (src, lang)
);
SQL);
        $pdo->exec('PRAGMA user_version = 13');
        $pdo->commit();
    }
    if ($v < 14) {
        // 2.5: Vorlagen-Sets (z. B. Kindergarten, Schule) mit eigenen Paket-Vorlagen und eigenen Produktpreisen
        $pdo->beginTransaction();
        $pdo->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS template_sets (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  name TEXT NOT NULL,
  kinds TEXT NOT NULL DEFAULT '',
  sort INTEGER NOT NULL DEFAULT 0
);
INSERT INTO template_sets (id, name, kinds, sort) VALUES (1, 'Standard', 'Kindergarten,Schule,Krabbelstube,Verein,Sonstiges', 0);
CREATE TABLE IF NOT EXISTS product_prices (
  product_id INTEGER NOT NULL,
  set_id INTEGER NOT NULL,
  price_cents INTEGER NOT NULL,
  PRIMARY KEY (product_id, set_id)
);
INSERT INTO product_prices (product_id, set_id, price_cents) SELECT id, 1, price_cents FROM products;
ALTER TABLE packages ADD COLUMN set_id INTEGER;
UPDATE packages SET set_id = 1 WHERE group_id IS NULL;
ALTER TABLE kindergartens ADD COLUMN set_id INTEGER;
UPDATE kindergartens SET set_id = 1;
SQL);
        $pdo->exec('PRAGMA user_version = 14');
        $pdo->commit();
    }
    if ($v < 15) {
        // 2.6: Zuschnitt je Produkt (Ordner = Produktname, Dateizusatz wie _SW, Seitenverhältnis, SW-Vorschau),
        // Bestellpositionen mit festem Stand (Paket, Set, Ordner), zugeschnittene Dateien und Labor-Ordner
        $pdo->beginTransaction();
        $pdo->exec(<<<'SQL'
ALTER TABLE products ADD COLUMN file_suffix TEXT NOT NULL DEFAULT '';
ALTER TABLE products ADD COLUMN ratio TEXT NOT NULL DEFAULT '';
ALTER TABLE products ADD COLUMN preview_bw INTEGER NOT NULL DEFAULT 0;
ALTER TABLE order_items ADD COLUMN package_name TEXT;
ALTER TABLE order_items ADD COLUMN set_name TEXT;
ALTER TABLE order_items ADD COLUMN crop_folder TEXT;
ALTER TABLE order_items ADD COLUMN file_suffix TEXT;
ALTER TABLE order_items ADD COLUMN preview_bw INTEGER;
ALTER TABLE order_items ADD COLUMN ratio TEXT;
CREATE TABLE IF NOT EXISTS crop_files (
  kg_id INTEGER NOT NULL,
  photo_id INTEGER NOT NULL,
  folder TEXT NOT NULL,
  file TEXT NOT NULL,
  src_name TEXT NOT NULL DEFAULT '',
  src_mtime INTEGER NOT NULL DEFAULT 0,
  width INTEGER, height INTEGER,
  updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (kg_id, photo_id, folder)
);
CREATE TABLE IF NOT EXISTS lab_batches (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  kg_id INTEGER NOT NULL,
  no INTEGER NOT NULL,
  dir TEXT NOT NULL,
  files INTEGER NOT NULL DEFAULT 0,
  prints INTEGER NOT NULL DEFAULT 0,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE IF NOT EXISTS lab_batch_items (
  batch_id INTEGER NOT NULL,
  k TEXT NOT NULL,
  qty INTEGER NOT NULL,
  PRIMARY KEY (batch_id, k)
);
INSERT OR REPLACE INTO settings (k, v) VALUES ('snap_backfill', '1');
SQL);
        $pdo->exec('PRAGMA user_version = 15');
        $pdo->commit();
    }
    if ($v < 16) {
        // 2.7: Download-Zugänge (zuletzt heruntergeladen)
        $pdo->beginTransaction();
        $pdo->exec('ALTER TABLE deliveries ADD COLUMN last_download_at TEXT');
        $pdo->exec('PRAGMA user_version = 16');
        $pdo->commit();
    }
    if ($v < 17) {
        // 2.8: Farbprofil je Produkt, Karte nur bei Bedarf, Gruppenfoto automatisch bestellt (Preis aus der Anmeldung, war dabei?)
        $pdo->beginTransaction();
        $pdo->exec("ALTER TABLE products ADD COLUMN color_profile TEXT NOT NULL DEFAULT ''");
        $pdo->exec('ALTER TABLE children ADD COLUMN card_forced INTEGER NOT NULL DEFAULT 0');
        $pdo->exec('ALTER TABLE children ADD COLUMN reg_price_cents INTEGER');
        $pdo->exec('ALTER TABLE children ADD COLUMN group_absent INTEGER NOT NULL DEFAULT 0');
        $pdo->exec('ALTER TABLE orders ADD COLUMN auto_group INTEGER NOT NULL DEFAULT 0');
        $pdo->exec('ALTER TABLE children ADD COLUMN gallery_seen_at TEXT');
        $pdo->exec('PRAGMA user_version = 17');
        $pdo->commit();
    }
    if ($v < 18) {
        // 2.9: „war nicht da“ (Spalte group_absent gilt für alle Kinder) – Mail an die Eltern nur einmal
        $pdo->beginTransaction();
        $pdo->exec('ALTER TABLE children ADD COLUMN absent_mail_at TEXT');
        $pdo->exec('PRAGMA user_version = 18');
        $pdo->commit();
    }
    if ($v < 19) {
        // 2.10: Abzeichen „Beliebteste Wahl“ je Paket; Überhang 0 gilt als leer (normaler Dateipreis); Widerruf der Einwilligung
        $pdo->beginTransaction();
        $pdo->exec('ALTER TABLE packages ADD COLUMN featured INTEGER NOT NULL DEFAULT 0');
        $n = $pdo->exec('UPDATE packages SET digital_extra_cents = NULL WHERE digital_extra_cents = 0');
        if ($n) {
            $pdo->exec("INSERT OR REPLACE INTO settings (k, v) VALUES ('notice_extra0', '" . (int)$n . "')");
        }
        $pdo->exec('ALTER TABLE children ADD COLUMN revoked_at TEXT');
        $pdo->exec('ALTER TABLE children ADD COLUMN revoked_note TEXT');
        $pdo->exec("INSERT OR IGNORE INTO settings (k, v) VALUES ('admin_mail_reg', '0')");
        $pdo->exec("INSERT OR IGNORE INTO settings (k, v) VALUES ('admin_mail_order', '1')");
        $pdo->exec("INSERT OR IGNORE INTO settings (k, v) VALUES ('admin_mail_deadline', '1')");
        $pdo->exec('PRAGMA user_version = 19');
        $pdo->commit();
    }
    if ($v < 20) {
        // 2.11: Nachbestell-Fenster gilt erst für Bestellschlüsse ab heute (schon geschlossene Kunden gehen nicht wieder auf)
        $pdo->beginTransaction();
        $pdo->exec("INSERT OR IGNORE INTO settings (k, v) VALUES ('reorder_from', '" . date('Y-m-d') . "')");
        $pdo->exec("INSERT OR IGNORE INTO settings (k, v) VALUES ('reorder_days', '7')");
        $pdo->exec("INSERT OR IGNORE INTO settings (k, v) VALUES ('reorder_fee_cents', '0')");
        $pdo->exec('PRAGMA user_version = 20');
        $pdo->commit();
    }
    if ($v < 21) {
        // 2.12: Bereich „Aufträge“ (Auswahlgalerie für Firmen, Architektur, Hochzeiten, Privat).
        // Nur NEUE Tabellen – am Kindergartenbereich ändert sich nichts. Steht in SCHEMA_ADDITIVE.
        $pdo->beginTransaction();
        $pdo->exec(<<<SQL
CREATE TABLE IF NOT EXISTS job_clients (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  name TEXT NOT NULL,
  kind TEXT NOT NULL DEFAULT 'firma',
  salutation TEXT NOT NULL DEFAULT 'sie',
  contact TEXT NOT NULL DEFAULT '',
  email TEXT NOT NULL DEFAULT '',
  price_cents INTEGER NOT NULL DEFAULT 0,
  notes TEXT,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE IF NOT EXISTS jobs (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  client_id INTEGER NOT NULL REFERENCES job_clients(id) ON DELETE CASCADE,
  title TEXT NOT NULL,
  token TEXT UNIQUE NOT NULL,
  size TEXT NOT NULL DEFAULT 'kompakt',
  price_mode TEXT NOT NULL DEFAULT 'aus',
  price_cents INTEGER NOT NULL DEFAULT 0,
  included INTEGER NOT NULL DEFAULT 0,
  watermark INTEGER NOT NULL DEFAULT 0,
  round INTEGER NOT NULL DEFAULT 1,
  locked INTEGER NOT NULL DEFAULT 0,
  submitted_at TEXT,
  sent_at TEXT,
  opened INTEGER NOT NULL DEFAULT 0,
  opened_at TEXT,
  cover_photo_id INTEGER,
  cover_x INTEGER NOT NULL DEFAULT 50,
  cover_y INTEGER NOT NULL DEFAULT 50,
  finals_at TEXT,
  finals_until TEXT,
  finals_notified_at TEXT,
  delete_at TEXT,
  deleted_at TEXT,
  notes TEXT,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE IF NOT EXISTS job_sets (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  job_id INTEGER NOT NULL REFERENCES jobs(id) ON DELETE CASCADE,
  day TEXT NOT NULL DEFAULT '',
  name TEXT NOT NULL,
  sort INTEGER NOT NULL DEFAULT 0,
  cover_photo_id INTEGER,
  cover_x INTEGER NOT NULL DEFAULT 50,
  cover_y INTEGER NOT NULL DEFAULT 50
);
CREATE TABLE IF NOT EXISTS job_photos (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  job_id INTEGER NOT NULL REFERENCES jobs(id) ON DELETE CASCADE,
  set_id INTEGER NOT NULL REFERENCES job_sets(id) ON DELETE CASCADE,
  orig_name TEXT NOT NULL,
  file TEXT NOT NULL,
  width INTEGER NOT NULL DEFAULT 0,
  height INTEGER NOT NULL DEFAULT 0,
  rating INTEGER NOT NULL DEFAULT 0,
  sort INTEGER NOT NULL DEFAULT 0,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS job_photos_job ON job_photos(job_id, set_id, sort);
CREATE TABLE IF NOT EXISTS job_picks (
  photo_id INTEGER PRIMARY KEY REFERENCES job_photos(id) ON DELETE CASCADE,
  job_id INTEGER NOT NULL REFERENCES jobs(id) ON DELETE CASCADE,
  round INTEGER NOT NULL DEFAULT 1,
  picked_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE IF NOT EXISTS job_marks (
  photo_id INTEGER PRIMARY KEY REFERENCES job_photos(id) ON DELETE CASCADE,
  job_id INTEGER NOT NULL REFERENCES jobs(id) ON DELETE CASCADE,
  points TEXT NOT NULL DEFAULT '[]',
  strokes TEXT NOT NULL DEFAULT '[]',
  updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE IF NOT EXISTS job_finals (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  job_id INTEGER NOT NULL REFERENCES jobs(id) ON DELETE CASCADE,
  orig_name TEXT NOT NULL,
  file TEXT NOT NULL,
  bytes INTEGER NOT NULL DEFAULT 0,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
SQL);
        $pdo->exec("INSERT OR IGNORE INTO settings (k, v) VALUES ('job_delete_days', '14')");
        $pdo->exec("INSERT OR IGNORE INTO settings (k, v) VALUES ('job_finals_days', '365')");
        $pdo->exec('PRAGMA user_version = 21');
        $pdo->commit();
    }
    if ($v < 22) {
        // 2.13: Preiskalkulation – Testkunden kennzeichnen, Erfahrungswerte (nur Quoten und damalige Preise, keine Umsätze, keine Namen)
        $pdo->beginTransaction();
        $pdo->exec('ALTER TABLE kindergartens ADD COLUMN is_test INTEGER NOT NULL DEFAULT 0');
        $pdo->exec(<<<SQL
CREATE TABLE IF NOT EXISTS calc_experience (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  source_kg INTEGER,
  kind TEXT NOT NULL DEFAULT '',
  year INTEGER,
  kids INTEGER NOT NULL DEFAULT 0,
  set_name TEXT NOT NULL DEFAULT '',
  data TEXT NOT NULL DEFAULT '{}',
  excluded INTEGER NOT NULL DEFAULT 0,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
SQL);
        $pdo->exec("UPDATE kindergartens SET is_test = 1 WHERE upper(name) LIKE '%TEST%'");
        $pdo->exec('PRAGMA user_version = 22');
        $pdo->commit();
    }
}

/** Datenbank-Stände, die nur Tabellen/Spalten/Einstellungen HINZUFÜGEN (2.12). Eine ältere Version läuft damit unverändert weiter. */
const SCHEMA_ADDITIVE = [21, 22];

function q(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}

function row(string $sql, array $params = []): ?array
{
    $r = q($sql, $params)->fetch();
    return $r === false ? null : $r;
}

function rows(string $sql, array $params = []): array
{
    return q($sql, $params)->fetchAll();
}

function val(string $sql, array $params = [])
{
    return q($sql, $params)->fetchColumn();
}

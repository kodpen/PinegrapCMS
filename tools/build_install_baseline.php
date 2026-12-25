<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Builds the install baseline, pinegrap/includes/install/baseline.sql: the
 * state a new site starts from, without a starter site's content, sample
 * rows, words or region (docs/memory/platform/install-baseline-build.md).
 *
 * On an empty database it installs english_default with the installer's own
 * code (php pinegrap/install/index.php install), which runs every version;
 * takes the starter's pages, page styles and what is left of them away with
 * the design template's two removal functions; empties the census's sample,
 * classic and region tables and what the installer writes itself; blanks the
 * language-bound and region-bound values the installer writes in the chosen
 * language; and writes the structure of every table and the rows left, with
 * the last released version as the database's version, so a new site reruns
 * the open version's steps. No starter file is copied.
 *
 * Only on a throwaway sandbox (tools/setup_sandbox.sh): it replaces
 * pinegrap/data/config.php while it runs (and puts it back), and the
 * installation copies the starter's files into pinegrap/data/.
 *
 * Usage:
 *   PG_INSTALL_DB_HOST=localhost PG_INSTALL_DB_NAME=<empty database> \
 *   PG_INSTALL_DB_USER=<user> PG_INSTALL_DB_PASSWORD=<password> \
 *   php tools/build_install_baseline.php [--version=<released version>] [--out=<file>]
 *
 *   --version     the version the baseline records (default: the row of
 *                 versions.php before the newest, the last released one)
 *   --out         where to write it (default pinegrap/includes/install/baseline.sql)
 *   --dump        write the named database as it is, without installing or
 *                 cleaning (the sandbox test: a database loaded from the
 *                 baseline dumps back to the same file)
 *   --schema      with --dump: the structure only, no rows (the sandbox test:
 *                 the baseline's structure against an english_default
 *                 installation's)
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
    exit;
}

mysqli_report(MYSQLI_REPORT_OFF);

$repository = dirname(__DIR__);
$web_root = $repository . '/pinegrap';

// -- the clean stage ---------------------------------------------------------
// Run as a second process once the installation is in: it needs init.php,
// which reads the data/config.php the installation wrote.

if (in_array('--stage=clean', $argv, true)) {
    chdir($web_root);
    // Started like job.php, without HTTP_HOST: init.php takes the run for a
    // scheduled one and redirects nowhere.
    unset($_SERVER['HTTP_HOST']);
    require './init.php';
    define('PG_INSTALL_DESIGN_TEMPLATE', true);
    require_once PG_FUNCTIONS_DIR . '/includes/install_starter_removal.php';
    require_once PG_FUNCTIONS_DIR . '/includes/fn/install_baseline.php';
    baseline_clean();
    exit(0);
}

// The column values that count as blank: the column's default, else NULL
// where it takes one, else nothing ('' or 0).
function baseline_blank_sets($table, array $columns)
{
    $sets = array();
    $rows = db_items(
        "SELECT COLUMN_NAME AS c, COLUMN_DEFAULT AS d, IS_NULLABLE AS n, DATA_TYPE AS t
         FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '" . e($table) . "'");
    $known = array();
    foreach ((array) $rows as $row) {
        $known[$row['c']] = $row;
    }
    foreach ($columns as $column) {
        if (!isset($known[$column])) {
            continue;
        }
        $row = $known[$column];
        if (($row['d'] !== null) && (strtoupper((string) $row['d']) !== 'NULL')) {
            $value = 'DEFAULT';
        } elseif ($row['n'] === 'YES') {
            $value = 'NULL';
        } elseif (preg_match('/int|decimal|float|double/', (string) $row['t']) === 1) {
            $value = '0';
        } else {
            $value = "''";
        }
        $sets[] = '`' . $column . '` = ' . $value;
    }
    return $sets;
}

function baseline_blank($table, array $columns, $where = '')
{
    $sets = baseline_blank_sets($table, $columns);
    if ($sets && pg_idt_has($table, $columns[0])) {
        db('UPDATE `' . $table . '` SET ' . implode(', ', $sets) . (($where !== '') ? ' WHERE ' . $where : ''));
    }
}

function baseline_clean()
{
    // The starter's pages and page styles, then what is left with nothing:
    // the design template's own removal, with no design in their place.
    $starter = pg_idt_starter_rows();
    $page_ids = array_map('intval', (array) db_values("SELECT page_id FROM page"));
    $style_ids = array_map('intval', (array) db_values("SELECT style_id FROM style"));
    pg_idt_remove_starter($page_ids, $style_ids, 0, 0);
    pg_idt_remove_starter_leftovers($starter);

    // The rows the baseline keeps out of what the census lists as sample,
    // classic or region data: the few a site runs on stay.
    $config = db_item("SELECT registration_contact_group_id, membership_contact_group_id, affiliate_contact_group_id, ecommerce_private_folder_id FROM config");
    $groups = implode(',', array_map('intval', array($config['registration_contact_group_id'], $config['membership_contact_group_id'], $config['affiliate_contact_group_id'])));
    db("DELETE FROM contact_groups WHERE id NOT IN ($groups)");
    db("DELETE FROM folder WHERE folder_parent != 0 AND folder_id != '" . (int) $config['ecommerce_private_folder_id'] . "'");
    db("DELETE FROM product_groups WHERE parent_id != 0");
    foreach (pg_install_baseline_empty_tables() as $table) {
        if (pg_idt_has($table, pg_baseline_first_column($table))) {
            db("DELETE FROM `$table`");
        }
    }
    // The installer writes these itself; session_install_since is an update's alone.
    db("DELETE FROM config_text WHERE name IN ('new_installation', 'zones_whole_country_told', 'ecommerce_kvkk_enabled', 'session_install_since', 'cookie_consent_players')");
    // The highest account number is the starter's; a new site counts its own.
    db("DELETE FROM config_text WHERE name = 'user_number_highest'");

    // Words: written in the chosen language by the installer.
    baseline_blank('config', array(
        'title', 'meta_description', 'meta_keywords', 'organization_name', 'member_id_label', 'opt_in_label',
        'ecommerce_tax_exempt_label', 'ecommerce_product_restriction_message', 'ecommerce_no_shipping_methods_message',
        'membership_expiration_warning_email_subject', 'ecommerce_custom_product_field_1_label',
    ));
    baseline_blank('arrival_dates', array('name', 'description'));
    baseline_blank('referral_sources', array('name', 'code'));
    baseline_blank('contact_groups', array('name', 'description'));
    baseline_blank('folder', array('folder_name'));
    baseline_blank('product_groups', array('name', 'short_description', 'full_description'));
    baseline_blank('countries', array('name'));

    // Region: written from the region file of the chosen language.
    baseline_blank('config', array(
        'timezone', 'date_format', 'time_format', 'organization_address_1', 'organization_city',
        'organization_state', 'organization_zip_code', 'organization_country', 'ecommerce_tax_exempt',
    ));
    baseline_blank('countries', array('default_selected', 'transit_adjustment_days'));

    // An order goes to one recipient, the column's default; the starter was
    // left on several.
    baseline_blank('config', array('ecommerce_recipient_mode'));

    // What the installation wrote of its own run: the address, the
    // administrator's e-mail, the clocks and cursors, the robots rule that
    // keeps a new site closed to search engines.
    $run = array(
        'url_scheme', 'hostname', 'path', 'software_language', 'email_address', 'ecommerce_email_address',
        'affiliate_email_address', 'unpublish_event_timestamp', 'last_modified_user_id', 'last_modified_timestamp',
        'last_sitemap_check_hash', 'visitor_rollup_max_id', 'visitor_rollup_cursor', 'sfv_rollup_cutover',
        'sfv_rollup_cursor', 'license_check_timestamp', 'last_software_auto_backup',
        'additional_robots_content',
    );
    foreach ((array) db_values("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'config' AND COLUMN_NAME LIKE '%\\_timestamp'") as $column) {
        $run[] = (string) $column;
    }
    baseline_blank('config', array_values(array_unique($run)));
    // The sample offer it pointed at is gone.
    db("UPDATE config SET affiliate_group_offer_id = 0");
}

function pg_baseline_first_column($table)
{
    $column = db_value("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '" . e($table) . "' ORDER BY ORDINAL_POSITION LIMIT 1");
    return (string) $column;
}

// -- the build ---------------------------------------------------------------

function baseline_fail($message)
{
    fwrite(STDERR, 'error: ' . $message . "\n");
    exit(1);
}

function baseline_option($argv, $name, $fallback)
{
    foreach ($argv as $argument) {
        if (strpos($argument, '--' . $name . '=') === 0) {
            return substr($argument, strlen($name) + 3);
        }
    }
    return $fallback;
}

// A value as the dump writes it: the escapes of mysqli_real_escape_string(),
// made here so the file does not depend on the connection.
function baseline_quote($value)
{
    if ($value === null) {
        return 'NULL';
    }
    return "'" . strtr((string) $value, array(
        '\\' => '\\\\', "'" => "\\'", "\0" => '\\0', "\n" => '\\n', "\r" => '\\r', "\x1a" => '\\Z',
    )) . "'";
}

function baseline_query(mysqli $connection, $sql)
{
    $result = mysqli_query($connection, $sql);
    if ($result === false) {
        baseline_fail(mysqli_error($connection) . ' in: ' . $sql);
    }
    return $result;
}

// Every table of the database, by name: its structure and, unless $schema,
// its rows in key order. The AUTO_INCREMENT counter is left out: a table's
// next id is its highest row's, as on any fresh table.
function baseline_dump(mysqli $connection, $version, $schema)
{
    $lines = array(
        '-- Pinegrap install baseline',
        '-- version: ' . $version,
        '-- Built by tools/build_install_baseline.php from english_default; never edited by hand.',
        '',
    );
    $tables = array();
    $result = baseline_query($connection, "SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'");
    while ($row = mysqli_fetch_row($result)) {
        $tables[] = $row[0];
    }
    sort($tables, SORT_STRING);
    foreach ($tables as $table) {
        $create = mysqli_fetch_row(baseline_query($connection, 'SHOW CREATE TABLE `' . $table . '`'));
        $create = preg_replace('/ AUTO_INCREMENT=\d+/', '', $create[1]);
        $lines[] = $create . ';';
        if ($schema) {
            continue;
        }
        $keys = array();
        $result = baseline_query($connection, 'SHOW KEYS FROM `' . $table . "` WHERE Key_name = 'PRIMARY'");
        while ($key = mysqli_fetch_assoc($result)) {
            $keys[(int) $key['Seq_in_index']] = '`' . $key['Column_name'] . '`';
        }
        ksort($keys);
        $columns = array();
        $result = baseline_query($connection, 'SHOW COLUMNS FROM `' . $table . '`');
        while ($column = mysqli_fetch_assoc($result)) {
            $columns[] = '`' . $column['Field'] . '`';
        }
        // In key order; a table without a primary key in the order of its
        // written rows.
        $result = baseline_query($connection, 'SELECT * FROM `' . $table . '`' . ($keys ? ' ORDER BY ' . implode(', ', $keys) : ''));
        $rows = array();
        while ($row = mysqli_fetch_row($result)) {
            $rows[] = '(' . implode(',', array_map('baseline_quote', $row)) . ')';
        }
        if (!$keys) {
            sort($rows, SORT_STRING);
        }
        if ($rows) {
            $lines[] = 'INSERT INTO `' . $table . '` (' . implode(',', $columns) . ") VALUES\n" . implode(",\n", $rows) . ';';
        }
    }
    return implode("\n", $lines) . "\n";
}

define('INSTALL_OR_UPDATE', true);
$versions = include $web_root . '/includes/migrations/versions.php';
$version = baseline_option($argv, 'version', (string) $versions[count($versions) - 2]);
$out = baseline_option($argv, 'out', $web_root . '/includes/install/baseline.sql');

foreach (array('PG_INSTALL_DB_HOST', 'PG_INSTALL_DB_NAME', 'PG_INSTALL_DB_USER') as $name) {
    if ((string) getenv($name) === '') {
        baseline_fail($name . ' is not set.');
    }
}
$connection = mysqli_connect(getenv('PG_INSTALL_DB_HOST'), getenv('PG_INSTALL_DB_USER'), (string) getenv('PG_INSTALL_DB_PASSWORD'), getenv('PG_INSTALL_DB_NAME'));
if (!$connection) {
    baseline_fail('no connection: ' . mysqli_connect_error());
}
mysqli_set_charset($connection, 'utf8mb4');

if (in_array('--dump', $argv, true)) {
    $result = mysqli_query($connection, 'SELECT version FROM config');
    $row = $result ? mysqli_fetch_row($result) : null;
    file_put_contents($out, baseline_dump($connection, $row ? (string) $row[0] : '', in_array('--schema', $argv, true)));
    print 'ok: dumped ' . getenv('PG_INSTALL_DB_NAME') . ' to ' . $out . "\n";
    exit(0);
}

if (!in_array($version, $versions, true)) {
    baseline_fail('version ' . $version . ' is not in versions.php.');
}
$result = mysqli_query($connection, 'SHOW TABLES');
if (mysqli_num_rows($result) > 0) {
    baseline_fail('database ' . getenv('PG_INSTALL_DB_NAME') . ' is not empty.');
}

// The installer takes the database of a data/config.php that names one, so
// it runs with an empty one; the sandbox's own goes back at the end.
$config_file = $web_root . '/data/config.php';
$config_saved = is_file($config_file) ? file_get_contents($config_file) : null;
file_put_contents($config_file, '<?php ?>');
$env = 'PG_INSTALL_STARTER=english_default PG_INSTALL_LANGUAGE=en PG_INSTALL_ADMIN_EMAIL=baseline@example.invalid'
    . ' PG_INSTALL_ADMIN_PASSWORD=' . escapeshellarg('Baseline-10-' . bin2hex(random_bytes(12)));
$php = escapeshellarg(PHP_BINARY);
$status_install = 1;
$status_clean = 1;
passthru($env . ' ' . $php . ' ' . escapeshellarg($web_root . '/install/index.php') . ' install', $status_install);
if ($status_install === 0) {
    passthru($php . ' ' . escapeshellarg(__FILE__) . ' --stage=clean', $status_clean);
}
if ($config_saved === null) {
    @unlink($config_file);
} else {
    file_put_contents($config_file, $config_saved);
}
if ($status_install !== 0) {
    baseline_fail('the installation failed.');
}
if ($status_clean !== 0) {
    baseline_fail('taking the starter away failed.');
}

mysqli_query($connection, "UPDATE config SET version = '" . mysqli_real_escape_string($connection, $version) . "'");
if (!is_dir(dirname($out))) {
    mkdir(dirname($out), 0755, true);
}
$sql = baseline_dump($connection, $version, false);
file_put_contents($out, $sql);

require_once $web_root . '/functions.php';
require_once PG_FUNCTIONS_DIR . '/includes/fn/install_baseline.php';
$problems = pg_install_baseline_problems($sql, $versions);
foreach ($problems as $problem) {
    fwrite(STDERR, 'problem: ' . $problem . "\n");
}
print ($problems ? 'error' : 'ok') . ': ' . $out . ' (' . strlen($sql) . ' bytes, version ' . $version . ")\n";
exit($problems ? 1 : 0);

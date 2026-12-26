<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Counts the contacts of the site given as JSON in the first argument, all
 * groups at once (pg_contact_group_counts(), pg_email_campaign_group_counts())
 * and one group at a time (get_number_of_contacts(), the recipient query of a
 * campaign), on an in-memory SQLite copy of the tables they read, in a PHP of
 * its own so its stubs meet no other test's functions. Prints one JSON object
 * for tests/contact_group_counts_test.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
    exit;
}

error_reporting(E_ALL);
set_error_handler(function ($severity, $message, $file, $line) {
    if (!(error_reporting() & $severity)) {
        return false;
    }
    throw new ErrorException($message, 0, $severity, $file, $line);
});

$site = json_decode((string) $argv[1], true);

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$queries = 0;

$tables = array(
    'contacts' => 'id INTEGER PRIMARY KEY, email_address TEXT, opt_in INTEGER',
    'contact_groups' => 'id INTEGER PRIMARY KEY, name TEXT, email_subscription INTEGER, kind TEXT',
    'contacts_contact_groups_xref' => 'contact_id INTEGER, contact_group_id INTEGER, source TEXT',
    'opt_in' => 'contact_id INTEGER, contact_group_id INTEGER, opt_in INTEGER',
);

foreach ($tables as $name => $columns) {
    $pdo->exec('CREATE TABLE ' . $name . ' (' . $columns . ')');

    foreach ($site[$name] as $row) {
        $pdo->prepare('INSERT INTO ' . $name . ' VALUES (' . implode(', ', array_fill(0, count($row), '?')) . ')')->execute($row);
    }
}

// SQLite compares text byte by byte already, and reads the type BINARY as a
// number.
function db_q($sql, array $params = array())
{
    global $pdo, $queries;

    $queries++;
    $query = $pdo->prepare(preg_replace('/CAST\((LOWER\(RTRIM\([\w.]+\)\)) AS BINARY\)/', '$1', $sql));
    $query->execute($params);

    return $query;
}
function db_items($sql) { return db_q($sql)->fetchAll(PDO::FETCH_ASSOC); }
function lang($text) { return $text; }
function output_error($message) { exit($message); }
function pg_audience_hand_sql() { return "(kind <> 'dynamic')"; }
function pg_email_address_exact_sql($column) { return 'CAST(LOWER(RTRIM(' . $column . ')) AS BINARY)'; }
function validate_contact_group_access($user, $id) { return ($user['role'] < 3) || in_array((int) $id, $user['groups'], true); }

require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_list.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_campaign_recipients.php');

// The function for one group, reading its row from SQLite.
preg_match('/^function get_number_of_contacts\(.*?^\}/ms', file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/forms.php'), $match);
eval(str_replace('mysqli_fetch_row($result)', '$result->fetch(PDO::FETCH_NUM)', $match[0]));

$user = $site['user'];
$answer = array('contacts' => array(), 'contacts_single' => array(), 'campaign' => array(), 'campaign_single' => array());

// What the Contacts screen draws: its dialog and its group picker.
$ids = array_column(pg_contact_list_groups($user), 'id');
$queries = 0;
$counts = pg_contact_group_counts($ids);
$answer['dialog'] = array_column(pg_contact_list_organize_groups($user, $counts), 'contacts', 'id');
$answer['contacts_queries'] = $queries;
$answer['contacts'] = $counts;

$queries = 0;
$answer['whole_site'] = pg_contact_group_counts($ids, true);
$answer['whole_site_queries'] = $queries;

$queries = 0;
$answer['campaign'] = pg_email_campaign_group_counts($ids);
$answer['campaign_queries'] = $queries;

$queries = 0;
$answer['nothing'] = array(pg_contact_group_counts(array()), pg_email_campaign_group_counts(array()));
$answer['nothing_queries'] = $queries;

$subscription = array_column($site['contact_groups'], 2, 0);

foreach ($ids as $id) {
    $answer['contacts_single'][$id] = (int) get_number_of_contacts($id);

    // The addresses a campaign of each purpose would take.
    foreach (array('total' => 'transactional', 'opted_in' => 'commercial') as $count => $purpose) {
        $rows = db_q(pg_email_campaign_recipient_query($purpose, $subscription[$id] == 1), array($id))->fetchAll(PDO::FETCH_ASSOC);
        $addresses = array_map(function ($row) { return strtolower(rtrim($row['email_address'])); }, $rows);
        $answer['campaign_single'][$id][$count] = count(array_unique($addresses));
    }
}

// By group id, whatever the order of the names.
foreach (array('contacts', 'contacts_single', 'dialog', 'campaign', 'campaign_single') as $part) {
    ksort($answer[$part]);
}

echo json_encode($answer);

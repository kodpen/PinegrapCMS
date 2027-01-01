<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs what reads a contact card by a record's contact number, and sends
 * nothing, over an in-memory SQLite site where contact number 7 was given
 * again at 500, and prints as JSON what each took from the card: for a record
 * of the earlier holder, one of today's holder and one of a number given
 * once. A process of its own, because the test runner has the real db()
 * family.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
	exit(json_encode(array('skipped' => true)));
}

// A notice of a newer PHP must not stand before the JSON.
error_reporting(E_ALL & ~E_DEPRECATED);
define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('PG_VAT_ID_ERASED', '*erased*');

class db { public static $con; }

$sqlite = class_exists('Pdo\\Sqlite') ? 'Pdo\\Sqlite' : 'PDO';
$pdo = new $sqlite('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->{($sqlite === 'PDO') ? 'sqliteCreateFunction' : 'createFunction'}('IF', function ($test, $yes, $no) { return $test ? $yes : $no; }, 3);
$kept = '';

function db($sql) { return $GLOBALS['pdo']->query($sql); }
// SQLite writes an UPDATE of two tables another way.
function db_q($sql, $params = array())
{
	$sql = preg_replace('/^UPDATE orders\s+INNER JOIN contacts ON (.+?)\s+SET (.+?)\s+WHERE /s', 'UPDATE orders SET $2 FROM contacts WHERE ($1) AND ', $sql, 1, $joined);
	$query = $GLOBALS['pdo']->prepare($joined ? preg_replace('/orders\.(\w+) = contacts\.(tax_\w+)/', '$1 = contacts.$2', $sql) : $sql);
	$query->execute(array_values($params));
	$GLOBALS['changed'] = $query->rowCount();

	return $query;
}
function db_items($sql) { return db($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $row = db($sql)->fetch(PDO::FETCH_ASSOC); return $row ? $row : null; }
function db_values($sql) { return db($sql)->fetchAll(PDO::FETCH_COLUMN); }
function db_value($sql) { $value = db($sql)->fetchColumn(); return ($value === false) ? null : $value; }
function e($text) { return str_replace("'", "''", (string) $text); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function pg_config_text($name) { return $GLOBALS['kept']; }
function pg_config_text_save($name, $value) { $GLOBALS['kept'] = $value; return true; }
function pg_audit_ready() { return true; }
function pg_schema_has($table, $column = null) { return true; }
function pg_privacy_normalize_email($email) { return strtolower(trim((string) $email)); }

// Flows: a booking is found by its person, not by a number.
function ws_events_record_of($event, $payload) { return array(explode('.', $event)[0], (int) ($payload['id'] ?? 0)); }
function ws_flow_leave_booking_contacts($ids) { return array_fill_keys($ids, 70); }

// The shipping desk's list.
function pg_pick_payment_ready_sql() { return '1'; }
function pg_order_to_ship_sql() { return "orders.status = 'complete'"; }
function pg_order_proof_waits_sql() { return '(0)'; }

// A paid form that gives a membership.
function pg_form_payment_ready() { return true; }
function pg_form_gives_kept($form_id) { return array('member_days' => 30); }
function pg_form_payment_ended_sql($alias) { return '0'; }
function pg_form_payment_state($row) { return 'paid'; }

// The receipt of an order that sold a membership: 40 is the account's order.
define('URL_SCHEME', 'https://');
define('HOSTNAME_SETTING', 'shop.example.test');
function pg_order_receipt_note_lines($order_id) { return array(array('order_item_id' => 5, 'membership_renewal' => 365, 'quantity' => 1)); }
function pg_order_receipt_return_shipping($order_id) { return ''; }
function pg_withdrawal_receipt_url($order_id) { return ''; }
function pg_booking_deposit_of_order($order_id) { return null; }
function pg_bundle_order_contents($order_id) { return array(); }
function pg_order_receipt_no_renewal($order_id, $lines, $placed) { return false; }
function pg_subscription_checkout_priced_lines($lines) { return false; }
function pg_order_paid_access_waiting_lines($order_id) { return array(); }
function pg_account_opening_same_receipt($order_id) { return false; }
function pg_order_new_account_entry() { return array(); }
function pg_order_access_waiting($order_id) { return array('membership' => false); }
function pg_order_receipt_member_path() { return '/members'; }
function pg_order_line_name_sql() { return "'Membership'"; }
function pg_tr_data_text($text) { return $text; }

// The names a record is told with, and the left carts of the shop.
define('PG_CART_RECOVERY_WEAK_CHUNK', 500);
function row_of($query) { return $query->fetch(PDO::FETCH_ASSOC); }
function pg_sw_submitter_name_sql($alias) { return '(' . $alias . ".first_name || ' ' || " . $alias . '.last_name)'; }
function pg_list_like_pattern($text) { return '%' . $text . '%'; }
function pg_sw_list_search_code($text) { return ''; }
function pg_sw_list_search_number($text) { return ''; }
function pg_blogposting_author_setting_ready() { return false; }
function pg_blogposting_author_choice($stored) { return array('source' => 'contact', 'field_id' => 0); }
function pg_blogposting_author_name_for($stored, $contact, $field) { return $contact; }
function pg_contact_display_name($first, $last, $nickname) { return trim($first . ' ' . $last); }
function pg_contact_heading_name($row) { return trim($row['first_name'] . ' ' . $row['last_name']); }
function api_has_scope($scopes, $scope) { return in_array($scope, $scopes, true); }
function ws_viewer_contacts_open($viewer, $ids) { return $ids; }
function ws_flow_run_contact_readable($viewer, $open, $id) { return true; }
function ws_personal_plan($user_id, $id) { return db_item('SELECT * FROM ws_personal_plans WHERE id = ' . (int) $id); }
function ws_personal_plan_can_edit($user_id, $plan) { return true; }
function ws_personal_plan_skips($ids) { return array(); }
function ws_personal_plan_time_on($plan, $day, $skips) { return array('k' => 1, 'day' => $day); }
function ws_personal_plan_from_time($plan, $time) { return $plan; }
function ws_personal_plan_away_time($plan, $time, $made) { }
function ws_personal_plan_series_cut($plan, $time, $made) { }
function ws_personal_plan_for_reader($user_id, $plan, $viewer) { return $plan; }
function ws_personal_plan_save($viewer, $data, $plan_id, $from)
{
	$GLOBALS['pdo']->exec('INSERT INTO ws_personal_plans (user_id, created_at) VALUES (1, 900)');

	return array('plan' => array('id' => (int) $GLOBALS['pdo']->lastInsertId(), 'start' => '', 'end' => ''));
}
function pg_order_item_active_sql($alias = '') { return ''; }
function pg_order_paid_access_open_sql() { return ''; }
function pg_order_folder_access_held($lines, $returned) { return $lines; }
function pg_credit_points_order_refunded($order_id) { return array('returned' => array()); }
function pg_stock_web_sql($alias, $audience) { return '1'; }
function pg_cart_recovery_weak_step($order) { return 'cart'; }

/**
 * The named functions of a product file, as they are.
 *
 * @param string   $file
 * @param string[] $functions
 */
function _take($file, array $functions)
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));

	foreach ($functions as $function) {
		$start = strpos($source, "\nfunction " . $function . '(');
		// The modules a function reads for itself are the stand-ins above.
		eval(str_replace(array('mysqli_affected_rows(db::$con)', 'mysqli_fetch_assoc('), array('$GLOBALS[\'changed\']', 'row_of('),
			preg_replace('/^\s*require_once.*$/m', '', substr($source, $start, strpos($source, "\n}", $start) + 2 - $start))));
	}
}

require(PG_FUNCTIONS_DIR . '/includes/fn/contact_number_since.php');
_take('includes/fn/order_billing.php', array('pg_order_billing_name_key', 'pg_order_billing_from_contact'));
_take('includes/fn/order_tax_number.php', array('pg_order_tax_ready', 'pg_order_tax_same', 'pg_order_tax_pair', 'pg_order_tax_own', 'pg_order_tax_names_other', 'pg_order_tax_of', 'pg_order_tax_card', 'pg_order_tax_row', 'pg_order_tax', 'pg_order_tax_fill_range'));
_take('includes/workspace/flow_leave.php', array('ws_flow_leave_contact_of', 'ws_flow_leave_contacts_of'));
_take('includes/fn/subscription_vat_other.php', array('pg_subscription_vat_cards_sql'));
_take('includes/fn/subscription_vat.php', array('pg_subscription_vat_rows_sql', 'pg_subscription_vat_card_number'));
_take('includes/fn/form_account_mails.php', array('pg_form_account_gift_missing'));
_take('includes/fn/order_receipt_notes.php', array('pg_order_receipt_notes', 'pg_order_receipt_before_lines', 'pg_order_receipt_member_after', 'pg_order_receipt_member_lines', 'pg_order_receipt_member_number_shown'));
_take('includes/fn/auth.php', array('pg_order_receipt_audience'));
_take('includes/fn/forms.php', array('pg_membership_ended'));
_take('includes/fn/forms.php', array('pg_date_input_iso'));
_take('includes/fn/order_paid_mail.php', array('pg_order_paid_mail_memberships', 'pg_order_paid_mail_member_note'));
_take('includes/fn/order_access_account.php', array('pg_order_access_membership_units', 'pg_order_access_membership_missing', 'pg_order_access_membership_waits'));
_take('includes/fn/seo.php', array('pg_submitted_form_author_name'));
_take('includes/fn/widgets_list_search.php', array('pg_sw_list_search_record_sql'));
_take('includes/fn/cart_recovery_weak.php', array('pg_cart_recovery_weak_orders'));
_take('includes/erp/api_resources.php', array('erp_api_account_contact_email_sql'));
_take('includes/workspace/api_day.php', array('ws_api_plan_item_contact'));
_take('includes/workspace/schedule.php', array('ws_event_contact_of', 'ws_event_contact_pick'));
_take('includes/workspace/personal_plan_contact.php', array('ws_personal_plan_contact_save', 'ws_personal_plan_contact'));
_take('includes/workspace/personal_plan_repeat.php', array('ws_personal_plan_save_time'));
_take('includes/workspace/flow_counts.php', array('ws_flow_runs_about'));
_take('includes/fn/membership_activation.php', array('pg_membership_activation_bell_display'));
_take('includes/fn/order_completion.php', array('pg_order_rights_user_id', 'pg_order_rights_contact_id', 'pg_order_membership_lifetime', 'pg_order_membership_counted_end', 'pg_order_extended_until', 'pg_order_membership_renewal_until'));

foreach (array(
	'audit_log (id INTEGER PRIMARY KEY, created_at INT, entity_type, entity_id INT, action, label, before_json, after_json)',
	'contacts (id INT, email_address, first_name, last_name, nickname, member_id, tax_number, tax_office, expiration_date DEFAULT \'2099-06-01\', company, business_country, opt_in INT DEFAULT 1, erp_account_id INT DEFAULT 0)',
	"orders (id INT, contact_id INT, order_date INT, order_number DEFAULT '', last_modified_timestamp INT DEFAULT 1, user_id INT DEFAULT 0, status DEFAULT 'complete',
		billing_first_name, billing_last_name, billing_company, billing_address_1, billing_address_2, billing_city, billing_state, billing_zip_code, billing_country,
		billing_phone_number, billing_email_address DEFAULT '', tax_number DEFAULT '', tax_office DEFAULT '', tax_exempt INT DEFAULT 1, vat_id DEFAULT 'DE1',
		vat_checked_at INT DEFAULT 0, vat_request_id DEFAULT '', type DEFAULT '', reference_code DEFAULT 'R1', checkout_page_id INT)",
	'forms (id INT, contact_id INT, submitted_timestamp INT, user_id INT, order_id INT, paid_at INT, page_id INT DEFAULT 1)',
	'bookings (id INT, order_id INT, created_at INT)',
	'user (user_id INT, user_role INT, user_contact INT, user_email)',
	'subscriptions (id INT, order_id INT, product_id INT, user_id INT, status, next_charge_at INT)',
	'subscription_events (id INT, subscription_id INT, kind, detail)',
	'products (id INT, selection_type, membership_renewal INT DEFAULT 365, inventory INT DEFAULT 0, backorder INT DEFAULT 0)',
	'order_items (id INT, product_id INT, order_id INT DEFAULT 0, quantity INT DEFAULT 1)',
	'ship_tos (order_id INT, address_1)',
	'erp_accounts (id INT, contact_id INT, created_at INT)',
) as $table) {
	$pdo->exec('CREATE TABLE ' . $table);
}

$pdo->exec("INSERT INTO audit_log VALUES (1, 500, 'contact', 7, 'delete', 'cem@example.test', '{}', NULL)");
$pdo->exec("INSERT INTO contacts (id, email_address, first_name, last_name, nickname, member_id, tax_number, tax_office) VALUES (7, 'ada@example.test', 'Ada', 'Holder', 'member7', 'M7', '7777777777', 'Office 7'), (10, 'ten@example.test', 'Ten', 'Once', 'member10', 'M10', '1010101010', 'Office 10')");
// 1: the earlier holder's, 2: today's, 3: of a number given once, as old.
$pdo->exec("INSERT INTO orders (id, contact_id, order_date, order_number) VALUES (1, 7, 100, '1001'), (2, 7, 900, '1002'), (3, 10, 100, '1003')");
$pdo->exec("INSERT INTO forms (id, contact_id, submitted_timestamp, user_id, order_id, paid_at) VALUES (1, 7, 100, 0, 0, 1), (2, 7, 900, 0, 0, 1), (3, 10, 100, 0, 0, 1)");
$pdo->exec("INSERT INTO products (id, selection_type) VALUES (1, 'quantity')");
$pdo->exec("INSERT INTO subscriptions VALUES (1, 1, 1, 0, 'active', 5), (2, 2, 1, 0, 'active', 6), (3, 3, 1, 0, 'active', 7)");

$out = array();

foreach (array('order', 'form', 'booking') as $type) {
	$out['leave_' . $type] = array_map(function ($id) use ($type) { return ws_flow_leave_contact_of($type, $id); }, array(1, 2, 3, 99));
	$of = ws_flow_leave_contacts_of(array_map(function ($id) use ($type) { return array('event' => $type . '.created', 'payload' => json_encode(array('id' => $id))); }, array(1, 2, 3, 99)));
	$out['leave_many_' . $type] = array_map(function ($id) use ($of, $type) { return $of($type, $id); }, array(1, 2, 3, 99));
}

$tax = function ($found) { return implode('/', $found); };
$out['tax_by_id'] = array_map(function ($id) use ($tax) { return $tax(pg_order_tax($id)); }, array(1, 2, 3));
$out['tax_by_row'] = array_map(function ($id) use ($tax) { return $tax(pg_order_tax(db_item('SELECT * FROM orders WHERE id = ' . $id))); }, array(1, 2, 3));
$out['tax_named'] = array_map(function ($id) use ($tax) { return $tax(pg_order_tax($id, ($id === 3) ? 10 : 7)); }, array(1, 2, 3));
$out['tax_no_order'] = $tax(pg_order_tax(0, 7));

$out['vat'] = array();
$query = db_q(pg_subscription_vat_rows_sql(), array(9));

while ($row = $query->fetch(PDO::FETCH_ASSOC)) {
	$out['vat'][$row['id']] = pg_subscription_vat_card_number($row);
}

$out['gift_missing_before'] = array_map('pg_form_account_gift_missing', array(1, 2, 3));

// The list of the shipping desk, as its file reads it.
$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/shipworks.php'));
$start = strpos($source, '$orders = db_items(');
$start_timestamp = 0;
eval(substr($source, $start, strpos($source, 'ASC");', $start) + 6 - $start));
$out['shipworks'] = array_column($orders, 'member_id', 'id');

// The names and the membership of a card. The person of 41 has none; account
// 4 is as old as 1, and the card of today's holder names it.
$pdo->exec("INSERT INTO contacts (id, first_name) VALUES (8, 'Eve')");
$pdo->exec("INSERT INTO user VALUES (41, 3, 8, 'eve@example.test')");
$pdo->exec("INSERT INTO order_items (id, product_id, order_id) VALUES (11, 1, 1), (12, 1, 2), (13, 1, 3)");
$pdo->exec("INSERT INTO erp_accounts VALUES (1, 7, 100), (2, 7, 900), (3, 10, 100), (4, 7, 100)");
$pdo->exec("UPDATE contacts SET erp_account_id = 4 WHERE id = 7");
$pdo->exec("UPDATE contacts SET erp_account_id = 3 WHERE id = 10");
$out['author'] = array_map('pg_submitted_form_author_name', array(1, 2, 3));
$out['search'] = array_map('intval', db_values('SELECT forms.id FROM forms WHERE ' . implode(' OR ', pg_sw_list_search_record_sql(array('submitter_name'), 'o')) . ' ORDER BY forms.id'));
$out['waits'] = array_map(function ($id) { return pg_order_access_membership_waits($id, ($id === 3) ? 10 : 7, 41); }, array(1, 2, 3));
$out['carts'] = array_map(function ($cart) { return array($cart['address'], $cart['opt_in']); }, pg_cart_recovery_weak_orders(array(1, 2, 3)));
$out['account'] = array_column(db_items('SELECT a.id, ' . erp_api_account_contact_email_sql(array('customers:read'), array('role' => 1)) . ' AS email FROM erp_accounts a ORDER BY a.id'), 'email', 'id');

foreach (array('plan_1' => array(7, 100), 'plan_2' => array(7, 900), 'plan_3' => array(10, 100), 'picked' => array(7, null)) as $door => $item) {
	$item = array('kind' => 'visit', 'contact_id' => $item[0]) + (($item[1] === null) ? array() : array('created_at' => $item[1]));
	$out['drawer'][$door] = ws_event_contact_of(array(), $item)['label'] ?? null;

	if (isset($item['created_at'])) {
		$out['api'][$door] = ws_api_plan_item_contact($item, array(7 => 'Ada Holder', 10 => 'Ten Once'))['label'] ?? null;
	}
}

// What a save of the form stores: a customer left as it was, unseen or not,
// one chosen there, one taken away. A plan of the earlier holder.
$made = array('contact_id' => 7, 'created_at' => 100);
$out['saved'] = array_map(function ($data) use ($made) { return ws_event_contact_pick('visit', $data, $made, array(7, 10))['contact_id']; },
	array('untouched' => array('title' => 'Moved'), 'same' => array('contact_id' => 7), 'chosen' => array('contact_id' => 10), 'cleared' => array('contact_id' => 0)));

$pdo->exec('CREATE TABLE ws_personal_plans (id INTEGER PRIMARY KEY, user_id INT, contact_id INT DEFAULT 0, created_at INT, updated_at INT)');
$pdo->exec('INSERT INTO ws_personal_plans VALUES (1, 1, 7, 100, 100), (2, 1, 7, 900, 900), (3, 1, 10, 100, 100)');

foreach (array(1, 2, 3) as $id) {
	$out['plan_named'][$id] = ws_personal_plan_contact(array('id' => 1), $id)['label'] ?? null;
	$made = ws_personal_plan_save_time(array('id' => 1), ws_personal_plan(1, $id), array('mode' => 'following', 'time_day' => '2026-12-31'))['plan'];
	$out['plan_time'][$id] = array((int) $made['contact_id'], ws_personal_plan_contact(array('id' => 1), $made['id'])['label'] ?? null);
}

$out['plan_chosen'] = array(ws_personal_plan_contact_save(array('id' => 1), 1, 10)['contact']['label'] ?? null, ws_personal_plan_contact(array('id' => 1), 1)['label'] ?? null);

// The runs of a flow and the bell's rows, each with a day of its own.
$out['runs'] = ws_flow_runs_about(array('id' => 1), array(
	array('id' => 1, 'subject_type' => 'contact', 'subject_id' => 7, 'started_at' => 100),
	array('id' => 2, 'subject_type' => 'contact', 'subject_id' => 7, 'started_at' => 900),
	array('id' => 3, 'subject_type' => 'contact', 'subject_id' => 10, 'started_at' => 100),
));

foreach (array(1 => array(7, 100), 2 => array(7, 900), 3 => array(10, 100)) as $id => $row) {
	$words = pg_membership_activation_bell_display(array('action' => 'membership_waits', 'reference_id' => $row[0], 'timestamp' => $row[1]));
	$out['bell'][$id] = array(strpos($words['description'], ' · ') !== false, $words['url']);
}

// The member number in the mail of a recorded payment, on the page and in the
// e-mail of an order being placed. 4 is as old as 1, of an account of today's
// holder; the page writes a guest the number the order itself gave.
$pdo->exec("INSERT INTO user VALUES (40, 3, 7, 'ada@example.test')");
$pdo->exec("INSERT INTO orders (id, contact_id, order_date, user_id, billing_email_address) VALUES (4, 7, 100, 40, 'ada@example.test')");
$pdo->exec("INSERT INTO order_items (id, product_id) VALUES (5, 1)");
$note = function ($notes) { return $notes ? $notes['number'] . '|' . $notes['where'] : ''; };
$out['paid_mail'] = array_map(function ($id) use ($note) {
	$rows = pg_order_paid_mail_memberships(db_item('SELECT * FROM orders WHERE id = ' . $id), 'ada@example.test');
	return $note($rows ? $rows[0]['note'] : null);
}, array(1, 2, 3, 4));

foreach (array('page' => 'screen', 'placed' => 'customer') as $door => $audience) {
	pg_order_receipt_audience($audience);
	$pdo->exec("UPDATE contacts SET member_id = '" . (($door === 'page') ? 'R1' : '') . "'");
	$out['receipt_' . $door] = array_map(function ($id) use ($note) { return $note(pg_order_receipt_notes($id)['members'][5] ?? null); }, array(1, 2, 3, 4));
}

pg_order_receipt_audience('screen');
$pdo->exec('DELETE FROM orders WHERE id = 4');

// The orders placed before the columns, last: it writes on them.
$out['filled'] = pg_order_tax_fill_range(0, 100);
$out['filled_with'] = array_column(db_items('SELECT id, tax_number FROM orders ORDER BY id'), 'tax_number', 'id');

echo json_encode($out);

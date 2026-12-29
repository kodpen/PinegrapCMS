<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the site forms a visitor sends: a country and a state held against
 * the lists the form offers (includes/fn/address_places.php), a list sent for
 * one value of a privacy request or a profile, the product row the quick add of
 * an order form reads, and the widths of the booking link's boxes.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/php_run.php');

function _site_forms_sent_source($file)
{
	return str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));
}

/**
 * What pg_address_liveform_places() makes of an address over a small list of
 * countries: the fields it marks and the state it leaves.
 *
 * @return array|null null when this PHP has no SQLite
 */
function _site_forms_sent_places_run()
{
	static $answer = false;

	if ($answer !== false) {
		return $answer;
	}

	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return $answer = null;
	}

	return $answer = pg_test_php_run('
set_error_handler(function ($level, $message, $file, $line) {
	throw new ErrorException($message, 0, $level, $file, $line);
});
define("PG_FUNCTIONS_DIR", $pg_dir);
require_once($pg_dir . "/../tests/helpers/sqlite.php");
$db = pg_test_sqlite();
$db->exec("CREATE TABLE countries (id INT, code TEXT)");
$db->exec("CREATE TABLE states (id INT, country_id INT, code TEXT, name TEXT)");
$db->exec("INSERT INTO countries VALUES (1, \'US\'), (2, \'FR\')");
$db->exec("INSERT INTO states VALUES (1, 1, \'CA\', \'California\'), (2, 1, \'WY\', \'Wyoming\')");
function e($text) { return str_replace("\'", "\'\'", $text); }
function lang($text) { return is_array($text) ? $text["string"] : $text; }
function db_value($sql) { global $db; $value = $db->query($sql)->fetchColumn(); return ($value === false) ? null : $value; }
function db_items($sql) { global $db; return $db->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
require_once($pg_dir . "/includes/fn/country_states.php");
require_once($pg_dir . "/includes/fn/address_places.php");
class places_form {
	public $values = array();
	public $errors = array();
	function get_field_value($name) { return isset($this->values[$name]) ? $this->values[$name] : ""; }
	function assign_field_value($name, $value) { $this->values[$name] = $value; }
	function check_field_error($name) { return isset($this->errors[$name]); }
	function mark_error($name, $message) { $this->errors[$name] = $message; }
}
$ask = function ($country, $state, $marked = array()) {
	$form = new places_form;
	$form->values = array("billing_country" => $country, "billing_state" => $state);
	$form->errors = $marked;
	pg_address_liveform_places($form, "billing_");
	return array(array_keys($form->errors), $form->values["billing_state"]);
};
$types = array();
foreach (array("castle", "residential", "") as $type) {
	$form = new places_form;
	$form->values = array("billing_address_type" => $type);
	pg_address_liveform_places($form, "billing_");
	$types[] = array_keys($form->errors);
}
$kept = new places_form;
$kept->values = array("country" => "XX", "state" => "");
$kept->errors = array("country" => "said before");
pg_address_liveform_places($kept);
echo json_encode(array(
	"offered" => $ask("US", "CA"),
	"by_name" => $ask("US", "california"),
	"state_of_none" => $ask("US", "Bavaria"),
	"free_state" => $ask("FR", "Bretagne"),
	"country_of_none" => $ask("NOT-OFFERED", "CA"),
	"quote" => $ask("O\'X", ""),
	"empty" => $ask("", "CA"),
	"no_state" => $ask("US", ""),
	"lists" => $ask(array("US"), array("CA")),
	"state_list" => $ask("US", array("CA")),
	"kept" => $kept->errors,
	"types" => $types,
));');
}

function test_site_forms_sent_a_place_not_offered_is_marked()
{
	$run = _site_forms_sent_places_run();

	if ($run === null) {
		return;
	}

	pg_assert_same('', isset($run['error']) ? $run['error'] : '');
	pg_assert_same(array(array(), 'CA'), $run['offered']);
	pg_assert_same(array(array('billing_state'), 'Bavaria'), $run['state_of_none'], 'the state is marked and kept as typed');
	pg_assert_same(array(array('billing_country'), 'CA'), $run['country_of_none'], 'the country is marked, not its state');
	pg_assert_same(array(array('billing_country'), ''), $run['quote']);
}

function test_site_forms_sent_a_place_that_may_stay()
{
	$run = _site_forms_sent_places_run();

	if ($run === null) {
		return;
	}

	pg_assert_same(array(array(), 'CA'), $run['by_name'], 'a state typed by its name is taken by its code');
	pg_assert_same(array(array(), 'Bretagne'), $run['free_state'], 'a country with no states takes any text');
	pg_assert_same(array(array(), 'CA'), $run['empty'], 'an empty country is left to the required check');
	pg_assert_same(array(array(), ''), $run['no_state'], 'so is an empty state');
	pg_assert_same(array(array(), array('CA')), $run['lists'], 'a list is left to the screen');
	pg_assert_same(array(array(), array('CA')), $run['state_list']);
	pg_assert_same(array('country' => 'said before'), $run['kept'], 'an error said before stays');
}

// Every site form that saves an address asks for the places, and before it
// writes the address.
function test_site_forms_sent_every_address_form_asks_for_places()
{
	$forms = array(
		'billing_information.php' => array("pg_address_liveform_places(\$liveform, 'billing_');", 'UPDATE orders'),
		'shipping_address_and_arrival.php' => array('pg_address_liveform_places($liveform);', 'shipping_same_as_billing'),
		'express_order.php' => array("pg_address_liveform_places(\$liveform, 'billing_');", 'fn/order_billing.php'),
		'my_account_profile.php' => array("pg_address_liveform_places(\$liveform, 'business_');", 'pg_member_profile_save('),
		'update_address_book.php' => array('pg_address_liveform_places($liveform);', 'pg_address_book_save('),
		'affiliate_sign_up_form.php' => array('pg_address_liveform_places($liveform);', 'INSERT INTO contacts'),
	);

	foreach ($forms as $file => $parts) {
		$source = _site_forms_sent_source($file);
		$asked = strpos($source, $parts[0]);

		pg_assert_true($asked !== false, $file . ' asks');
		pg_assert_true(($asked !== false) && (strpos($source, $parts[1], $asked) !== false), $file . ' asks before it writes');
	}

	pg_assert_contains('pg_address_liveform_places($liveform, $prefix);', _site_forms_sent_source('express_order.php'), 'the recipients of the express order');
	pg_assert_contains("pg_address_liveform_places(\$liveform, 'billing_');", _site_forms_sent_source('submit_order.php'), 'asked again after the required fields');
}

// An address type the form does not offer was cut to an empty one by the
// database, and the visitor read that the address was saved.
function test_site_forms_sent_an_address_type_not_offered_is_marked()
{
	$run = _site_forms_sent_places_run();

	if ($run === null) {
		return;
	}

	pg_assert_same(array(array('billing_address_type'), array(), array()), $run['types'], 'only the type on no list');
}

// The arrival step saves its row on a refused submit too: a date not chosen
// and a type not offered are no values for their columns.
function test_site_forms_sent_the_arrival_step_writes_no_value_its_columns_refuse()
{
	$source = _site_forms_sent_source('shipping_address_and_arrival.php');

	pg_assert_contains("\$arrival_date !== '') ? (string) \$arrival_date : '0000-00-00'", $source);
	pg_assert_contains("\$liveform->check_field_error('address_type') ? '' :", $source);
}

// A field sent as a list was stored as the word "Array" (privacy requests) or
// emptied the stored value (the profile), and both said it went through.
function test_site_forms_sent_lists_are_refused_before_a_field_is_read()
{
	foreach (array('privacy_request.php' => '$pr_form', 'my_account_profile.php' => '$liveform') as $file => $form) {
		$source = _site_forms_sent_source($file);
		$taken = strpos($source, 'pg_request_take_fields(' . $form . ');');

		pg_assert_true($taken !== false, $file . ' takes the fields');
		pg_assert_same(false, strpos($source, $form . '->add_fields_to_session();'), $file . ' takes them once');
		pg_assert_true(($taken !== false) && ($taken > strpos($source, 'validate_token_field();')), $file . ' after the token');
	}

	pg_assert_same(0, preg_match('/\(string\) \$_POST\[.passwordless.\]/', _site_forms_sent_source('passkey.php')), 'a list is no passwordless sign-in');
	pg_assert_same(0, preg_match('/\? \(string\) \$_POST\[.action.\]/', _site_forms_sent_source('order_return.php')), 'nor a move on a return');
}

// The quick add of an order form asks the piece limit with the product's id,
// so its row, found or not, holds every value the branch reads.
function test_site_forms_sent_the_quick_add_row_holds_what_is_read()
{
	$source = _site_forms_sent_source('order_form.php');
	$branch = substr($source, (int) strpos($source, "case 'drop-down selection':"));
	$query = substr($branch, 0, (int) strpos($branch, 'FROM products'));
	$row = substr($branch, (int) strpos($branch, '?: array('), 400);

	preg_match_all('/\$product\[\'(\w+)\'\]/', $branch, $read);
	pg_assert_true(in_array('id', $read[1], true), 'the id is read');

	foreach (array_unique($read[1]) as $column) {
		pg_assert_true(preg_match('/(products\.|AS )' . $column . '\b/', $query) === 1, $column . ' is selected');
		pg_assert_contains("'" . $column . "' =>", $row, $column . ' stands in the row of a product not found');
	}
}

// The three boxes stop at their columns' widths: a longer name was cut
// without a word.
function test_site_forms_sent_the_booking_link_boxes_have_their_widths()
{
	$dump = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/install/baseline.sql');
	pg_assert_same(1, preg_match('/CREATE TABLE `bookings` \((.*?)\n\)/s', $dump, $table));
	pg_assert_same(1, preg_match('/\$bw_widths = array\((.*?)\);/', _site_forms_sent_source('book_with.php'), $widths), 'the widths are set');
	pg_assert_contains("maxlength=\"' . \$bw_widths[\$name]", _site_forms_sent_source('book_with.php'));

	foreach (array('name', 'email', 'phone') as $name) {
		pg_assert_same(1, preg_match('/`' . $name . '` varchar\((\d+)\)/', $table[1], $column), $name);
		pg_assert_contains("'" . $name . "' => " . $column[1], isset($widths[1]) ? $widths[1] : '', $name);
	}
}

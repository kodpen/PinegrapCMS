<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the ship date adjustment form shared by the create and the
 * edit screens (includes/forms/ship_date_adjustment_form.php): the pick
 * list options, the signed adjustment and its form fields, and that both
 * screens use the shared form.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/forms/ship_date_adjustment_form.php');

function test_ship_date_adjustment_form_adjustment_round_trip()
{
	pg_assert_same(-3, pg_ship_date_adjustment_form_adjustment(3, 'earlier'), 'earlier is saved negative');
	pg_assert_same('3', pg_ship_date_adjustment_form_adjustment('3', 'later'), 'later is saved as posted');

	pg_assert_same(array('adjustment_days' => 2, 'adjustment_type' => 'earlier'), pg_ship_date_adjustment_form_fields(-2), 'a negative adjustment is earlier');
	pg_assert_same(array('adjustment_days' => 5, 'adjustment_type' => 'later'), pg_ship_date_adjustment_form_fields(5), 'a positive adjustment is later');
}

function test_ship_date_adjustment_form_options()
{
	$methods = array(
		array('id' => '4', 'name' => 'Ground & Co', 'code' => 'GR'),
		array('id' => '7', 'name' => 'Air', 'code' => ''),
	);

	pg_assert_same(
		'<option value=""></option><option value="4">Ground &amp; Co (GR)</option><option value="7" selected>Air</option>',
		pg_ship_date_adjustment_form_shipping_method_options($methods, '7'),
		'methods are escaped, the code follows the name, the chosen one is selected'
	);

	pg_assert_contains('<option value="later" selected>', pg_ship_date_adjustment_form_adjustment_type_options(''), 'later is chosen when nothing is');
	pg_assert_contains('<option value="earlier" selected>', pg_ship_date_adjustment_form_adjustment_type_options('earlier'), 'earlier stays chosen');
}

function test_ship_date_adjustment_form_screens_use_shared_form()
{
	foreach (array('add_ship_date_adjustment.php', 'edit_ship_date_adjustment.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);

		pg_assert_contains('includes/forms/ship_date_adjustment_form.php', $source, $file . ' loads the form');
		pg_assert_contains('pg_ship_date_adjustment_form_card($liveform', $source, $file . ' prints the shared card');
		pg_assert_contains('pg_ship_date_adjustment_form_check($liveform, ', $source, $file . ' checks the adjustment the shared way');
		pg_assert_contains('validate_token_field()', $source, $file . ' checks the token');
		pg_assert_contains('validate_ecommerce_access($user)', $source, $file . ' keeps the commerce gate');
		pg_assert_false(strpos($source, 'zip_code_prefix" id="zip_code_prefix"') !== false, $file . ' keeps no copy of the card');
	}
}

function test_ship_date_adjustment_form_days_and_type()
{
	pg_assert_true(pg_ship_date_adjustment_form_days_valid('2'), 'a whole number');
	pg_assert_true(pg_ship_date_adjustment_form_days_valid('100'), 'three digits');
	pg_assert_false(pg_ship_date_adjustment_form_days_valid('1.5'), 'a decimal was rounded to 2 days');
	pg_assert_false(pg_ship_date_adjustment_form_days_valid('1e2'), 'an exponent was saved as 100 days');
	pg_assert_false(pg_ship_date_adjustment_form_days_valid('0'), 'zero');
	pg_assert_false(pg_ship_date_adjustment_form_days_valid('-3'), 'negative');
	pg_assert_false(pg_ship_date_adjustment_form_days_valid(''), 'blank');
	pg_assert_false(pg_ship_date_adjustment_form_days_valid(array('2')), 'a list');

	pg_assert_true(pg_ship_date_adjustment_form_type_valid('earlier'), 'earlier');
	pg_assert_true(pg_ship_date_adjustment_form_type_valid('later'), 'later');
	pg_assert_false(pg_ship_date_adjustment_form_type_valid('sideways'), 'any other direction was saved as later');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/forms/ship_date_adjustment_form.php');
	pg_assert_contains('SELECT COUNT(*) FROM shipping_methods WHERE id = ?', $source, 'the method has to exist');
}

function test_ship_date_adjustment_form_wide_layout()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/forms/ship_date_adjustment_form.php');

	pg_assert_contains('col-12 lg:col-8 2xl:col-9 order-1', $source, 'the form column');
	pg_assert_contains('col-12 lg:col-4 2xl:col-3 order-2', $source, 'the status column');
	pg_assert_contains('<div class="position-sticky" style="top:3.3rem;">', $source, 'the status box sticks below the top bar');
	pg_assert_contains('col-12 order-3 position-sticky', $source, 'the sticky save bar');

	foreach (array('add_ship_date_adjustment.php', 'edit_ship_date_adjustment.php') as $file) {
		$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_contains('pg_ship_date_adjustment_form_layout(', $screen, $file . ' prints the shared layout');
	}
}

// A field posted as a list counts as not given and is refused as required:
// mb_strlen() of a listed zip code prefix stopped the create and the edit
// screen with a TypeError (HTTP 500).
function test_ship_date_adjustment_form_list_fields_count_as_not_given()
{
	$saved = isset($_SESSION) ? $_SESSION : null;
	$_SESSION = array();

	$form = new liveform('ship_date_adjustment_form_test');
	$form->assign_field_value('zip_code_prefix', array('123'));
	$form->assign_field_value('shipping_method_id', array('1'));
	$form->assign_field_value('adjustment_days', array('3'));
	$form->assign_field_value('adjustment_type', array('later'));

	pg_ship_date_adjustment_form_check($form, null);

	foreach (array('zip_code_prefix', 'shipping_method_id', 'adjustment_days', 'adjustment_type') as $field) {
		pg_assert_true($form->check_field_error($field), $field . ' is refused as required');
		pg_assert_same('', $form->get_field_value($field), $field . ' keeps no list');
	}

	if ($saved === null) {
		unset($_SESSION);
	} else {
		$_SESSION = $saved;
	}
}

// The values the "one adjustment per prefix and method" check binds, from a
// run with the database stubbed. A shipping method posted as "4.9" was
// compared as 4.9 with the integer column, so no row matched, while the
// save writes (int) 4: two adjustments for one pair, and checkout applies
// one of them at random.
function ship_date_adjustment_form_test_taken_values($prefix, $method, $id)
{
	$file = @tempnam(sys_get_temp_dir(), 'pgsdat');

	if ($file === false) {
		pg_assert_true(false, 'a temporary file for the stubbed run');
		return null;
	}

	$script = '<?php' . "\n"
		. 'define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . ');' . "\n"
		. '$args = ' . var_export(array($prefix, $method, $id), true) . ';' . "\n"
		. <<<'PHP'
function db_q($sql, array $params = array()) { echo json_encode($params); exit; }
require_once(PG_FUNCTIONS_DIR . '/includes/forms/ship_date_adjustment_form.php');
pg_ship_date_adjustment_form_taken($args[0], $args[1], $args[2]);
PHP;

	file_put_contents($file, $script);
	$out = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1', $out);
	@unlink($file);

	$decoded = json_decode(implode("\n", $out), true);
	pg_assert_true(is_array($decoded), 'the stubbed run answered: ' . implode("\n", $out));

	return $decoded;
}

function test_ship_date_adjustment_form_taken_compares_the_saved_method()
{
	pg_assert_same(array('852', 4), ship_date_adjustment_form_test_taken_values('852', '4.9', null), 'the method as the save writes it');
	pg_assert_same(array('852', 4, 7), ship_date_adjustment_form_test_taken_values('852', '4', '7'), 'the edited row left out by its id');
}

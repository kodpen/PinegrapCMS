<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the contact group the checkout puts buyers into
 * (includes/fn/audience_doors.php): it is found by its stored id, so a
 * renamed group is still the one.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/checkout_source.php');

function test_orders_contact_group_is_found_by_its_stored_id()
{
	pg_assert_same(7, pg_audience_orders_group_choice(7, true, 0), 'renamed: no group is named Orders any more');
	pg_assert_same(7, pg_audience_orders_group_choice(7, true, 3), 'another group took the name');
}

function test_orders_contact_group_without_a_stored_id_goes_by_the_name()
{
	pg_assert_same(3, pg_audience_orders_group_choice(0, false, 3), 'the group named Orders');
	pg_assert_same(0, pg_audience_orders_group_choice(0, false, 0), 'none: one is made');
}

function test_orders_contact_group_deleted_is_replaced_by_a_new_one()
{
	pg_assert_same(0, pg_audience_orders_group_choice(7, false, 0), 'deleted');
	pg_assert_same(0, pg_audience_orders_group_choice(7, false, 3), 'a second group of the name is not taken over');
}

// Runs pg_audience_orders_group_id() in a PHP process of its own on a site
// whose language is Turkish, with $groups (id => name) in the table and no
// stored id. Answers the id, the names inserted and the id stored.
function _orders_contact_group_run($groups)
{
	$file = tempnam(sys_get_temp_dir(), 'pgocg');
	$script = '<?php' . "\n"
		. 'define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . ');' . "\n"
		. '$GLOBALS["groups"] = ' . var_export($groups, true) . ';' . "\n"
		. <<<'PHP'
class db { public static $con = null; }
$GLOBALS['held'] = 'en';
$GLOBALS['made'] = array();
$GLOBALS['saved'] = '';
function lang($text) { return (($GLOBALS['held'] === 'tr') && ($text === 'Orders')) ? 'Siparişler' : $text; }
function pg_site_lang($build) { $GLOBALS['held'] = 'tr'; $text = $build(); $GLOBALS['held'] = 'en'; return $text; }
function pg_config_text($name) { return ''; }
function pg_config_text_save($name, $value) { $GLOBALS['saved'] = $value; }
function output_error($text) { exit($text); }
function db_q($sql, $params = array()) {
	if (strpos($sql, 'INSERT') === 0) { $GLOBALS['made'][] = $params; return true; }
	return array($sql, $params);
}
function pg_test_row($result) {
	$found = array();
	foreach ($GLOBALS['groups'] as $id => $name) {
		if (in_array($name, $result[1], true)) { $found[] = array('id' => $id, 'own' => ($name === 'Orders') ? 0 : 1); }
	}
	usort($found, function ($a, $b) { return array($a['own'], $a['id']) <=> array($b['own'], $b['id']); });
	return $found ? $found[0] : null;
}
$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/audience_doors.php');
$source = str_replace(array('mysqli_fetch_assoc(', 'mysqli_insert_id(db::$con)'), array('pg_test_row(', '99'), $source);
eval('?>' . $source);
echo json_encode(array('id' => pg_audience_orders_group_id(), 'made' => $GLOBALS['made'], 'saved' => $GLOBALS['saved']));
PHP;

	file_put_contents($file, $script);
	$out = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1', $out);
	@unlink($file);
	$answer = json_decode(implode("\n", $out), true);
	pg_assert_true(is_array($answer), 'the run answered: ' . implode("\n", $out));

	return $answer;
}

function test_orders_contact_group_is_made_in_the_sites_language()
{
	pg_assert_same(array('id' => 99, 'made' => array(array('Siparişler')), 'saved' => '99'), _orders_contact_group_run(array(1 => 'Bülten')));
}

function test_orders_contact_group_is_found_by_either_name()
{
	pg_assert_same(array('id' => 4, 'made' => array(), 'saved' => '4'), _orders_contact_group_run(array(4 => 'Siparişler')), 'the translated name: no second group');
	pg_assert_same(array('id' => 4, 'made' => array(), 'saved' => '4'), _orders_contact_group_run(array(4 => 'Orders')), 'the English name');
	pg_assert_same(array('id' => 4, 'made' => array(), 'saved' => '4'), _orders_contact_group_run(array(2 => 'Siparişler', 4 => 'Orders')), 'both: the one the checkout has filled so far');
}

// The three checkout files ask the one function and look nothing up themselves.
function test_orders_contact_group_has_one_door()
{
	foreach (array('express_order.php', 'billing_information.php', 'submit_order.php') as $file) {
		$source = pg_test_checkout_source($file);
		pg_assert_same(1, substr_count($source, 'pg_audience_door_join($contact_id, pg_audience_orders_group_id());'), $file);
		pg_assert_false(strpos($source, 'contact_groups') !== false, $file . ' reads no contact group itself');
	}
}

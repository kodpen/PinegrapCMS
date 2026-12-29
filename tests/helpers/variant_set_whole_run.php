<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs pg_variant_whole_make() over a connection that, like MySQL's, forgets
 * the id of an insert as soon as another statement runs. Prints the plan it
 * answers as JSON after @@RESULT@@.
 *
 * Not a test file: tests/variant_set_whole_test.php runs it as a process of
 * its own. The two modules are read into a namespace where the stand-ins
 * below take the place of the database helpers.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace PgVariantWhole;

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
ini_set('display_errors', '1');

define('PG_FUNCTIONS_DIR', dirname(__DIR__, 2) . '/pinegrap');

class db
{
	public static $con = null;
	public static $made = 40;
	public static $last = 0;
	public static $written = array();
}

function db($sql) { db::$last = (stripos(ltrim($sql), 'INSERT') === 0) ? ++db::$made : 0; }
function db_value($sql) { db::$last = 0; return 3; }
function mysqli_insert_id($con) { return db::$last; }
function e($text) { return $text; }
function pg_audit_attribute($id) { db::$last = 0; return array(); }
function pg_audit_attribute_record($action, $id, $before = array()) { db::$last = 0; return true; }

// Read from the database the first time in a request.
function pg_product_attribute_setting($id) { db::$last = 0; return array('kind' => 'text'); }
function pg_product_attribute_option_fields_write($id, $option, $kind) { db::$written[] = $id; }

foreach (array('product_attribute_write', 'variant_set_whole') as $module) {
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php'));
	eval('namespace PgVariantWhole; ' . preg_replace('/^<\?php/', '', $source));
}

$plan = pg_variant_whole_make(array(
	'axes'        => array(array('id' => 7, 'new' => false, 'title' => 'Colour', 'made' => array(-1, -2), 'options' => array(-1 => 'Navy', -2 => 'Grey'))),
	'variants'    => array(array('name' => 'NAV', 'options' => array(array('attribute_id' => 7, 'option_id' => -1))), array('name' => 'GRE', 'options' => array(array('attribute_id' => 7, 'option_id' => -2)))),
	'price_rules' => array(),
	'parent_name' => '',
	'parent_id'   => 57,
), 1, true);

echo '@@RESULT@@' . json_encode(array('plan' => $plan, 'written' => db::$written));

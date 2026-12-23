<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the number a scheduled rule's count is compared with
 * (includes/workspace/scheduled.php): typed the site's way it is read the
 * site's way, and a number already read keeps its value, through the
 * condition box of the flows (flow_conditions.php) too.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

/**
 * The counts and sums a site in $language keeps for the values given, checked
 * in a PHP process of its own: the separators of the site's language are read
 * once in a process.
 *
 * @param string $language en, tr
 * @param array  $values   name => what the rule sends as its number
 * @return array|null name => count, money and flow (a condition box's count),
 *                    each the kept number or the refusal; null where PHP
 *                    cannot be started
 */
function workspace_scheduled_typed_count_kept($language, $values)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgtypedcount');

	if ($file === false) {
		return null;
	}

	$script = <<<'PHP'
<?php
define('SOFTWARE_LANGUAGE', SITE_LANGUAGE);
require BASE . '/functions.php';

if (!class_exists('db')) {
	class db
	{
		public static $con;
	}
}

define('ECOMMERCE', true);

foreach (array('templates', 'flows', 'flow_runs', 'steps', 'flow_conditions', 'flow_values', 'scheduled', 'calc') as $name) {
	require_once BASE . '/includes/workspace/' . $name . '.php';
}

$viewer = array('id' => 5, 'role' => 0, 'member' => true, 'ecommerce' => true);
$kept = array();

foreach (VALUES as $name => $value) {
	$rule = array('type' => 'metric', 'metric' => 'orders_today', 'op' => 'gt', 'value' => $value);

	foreach (array(
		'count' => ws_scheduled_rule_input($viewer, $rule),
		'money' => ws_scheduled_rule_input($viewer, array('metric' => 'sales_today') + $rule),
		'flow'  => ws_flow_condition_check($viewer, array('rule' => $rule)),
	) as $kind => $checked) {
		$kept[$name][$kind] = $checked['ok'] ? $checked['rule']['value'] : $checked['error'];
	}
}

echo json_encode(array('kept' => $kept, 'none' => lang('Give the number the count is compared with.')));
PHP;

	file_put_contents($file, strtr($script, array(
		'SITE_LANGUAGE' => var_export($language, true),
		'BASE'          => var_export(PG_FUNCTIONS_DIR, true),
		'VALUES'        => var_export($values, true),
	)));

	$out = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -d error_reporting=-1 ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	$result = json_decode(implode("\n", $out), true);

	if (($code !== 0) || !is_array($result) || !isset($result['kept'])) {
		throw new RuntimeException('The run of the rule did not answer in JSON: ' . implode("\n", $out));
	}

	foreach ($result['kept'] as $name => $kinds) {
		foreach ($kinds as $kind => $value) {
			$result['kept'][$name][$kind] = ($value === $result['none']) ? null : $value;
		}
	}

	return $result['kept'];
}

// In Turkish a dot groups thousands and a comma marks decimals.
function test_workspace_scheduled_typed_count_turkish()
{
	$kept = workspace_scheduled_typed_count_kept('tr', array(
		'thousand' => '1.500', 'both' => '1.500,50', 'half' => '2,5', 'million' => '1.234.567', 'foreign' => '1,500.50',
		'machine' => '1500.50', 'float' => 1.234, 'whole' => 1500, 'three' => '1,234', 'groups' => '1.2.3', 'text' => 'abc', 'empty' => '',
	));

	if ($kept === null) {
		return;
	}

	pg_assert_same(array('count' => 1500, 'money' => 150000, 'flow' => 1500), $kept['thousand'], '1.500 is fifteen hundred');
	pg_assert_same(array('count' => 1501, 'money' => 150050, 'flow' => 1501), $kept['both']);
	pg_assert_same(array('count' => 3, 'money' => 250, 'flow' => 3), $kept['half']);
	pg_assert_same(1234567, $kept['million']['count']);
	pg_assert_same(150050, $kept['foreign']['money'], 'the last of two marks is the decimal one');
	pg_assert_same(150050, $kept['machine']['money'], 'a sum as the server gives it');
	pg_assert_same(array(1, 123), array($kept['float']['count'], $kept['float']['money']), 'a number already read keeps its value');
	pg_assert_same(150000, $kept['whole']['money']);
	pg_assert_same(array('count' => 1, 'money' => 123, 'flow' => 1), $kept['three'], 'a box read once stays 1,234 and never 1234');

	foreach (array('groups', 'text', 'empty') as $name) {
		pg_assert_same(array(null, null), array($kept[$name]['count'], $kept[$name]['money']), $name . ' is no number');
	}
}

// In English it is the other way round.
function test_workspace_scheduled_typed_count_english()
{
	$kept = workspace_scheduled_typed_count_kept('en', array(
		'comma' => '1,500', 'dot' => '1.500', 'both' => '1,500.50', 'half' => '2,5', 'space' => '1 500', 'exponent' => '1e3', 'minus' => '-5', 'list' => array('5'),
	));

	if ($kept === null) {
		return;
	}

	pg_assert_same(array('count' => 1500, 'money' => 150000, 'flow' => 1500), $kept['comma']);
	pg_assert_same(array('count' => 2, 'money' => 150, 'flow' => 2), $kept['dot']);
	pg_assert_same(150050, $kept['both']['money']);
	pg_assert_same(250, $kept['half']['money'], 'one figure after a comma can only be a decimal');
	pg_assert_same(1500, $kept['space']['count']);
	pg_assert_same(1000, $kept['exponent']['count']);
	pg_assert_same(-5, $kept['minus']['count']);
	pg_assert_same(null, $kept['list']['count'], 'a list is no number');
}

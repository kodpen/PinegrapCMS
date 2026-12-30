<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the 2026.11.0 steps that add the columns their readers wait for
 * (11.0.357 to 11.0.365, and those of the waiting jobs): each adds its columns and nothing else, a second
 * run changes nothing, and a new installation's baseline holds the same columns
 * in the same order. For the step that makes the action of the
 * campaign profiles and campaigns plain text (11.0.366): the values stay, and
 * no earlier step makes it a list again. And for the step of the channels whose owner is gone (11.0.332): it does not load the
 * Workspace while there is no channel. The steps run in a child process on
 * the real runner, against a database layer answered from an array.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

// Step => its table's columns, each with the type baseline.sql writes.
function approved_columns_test_steps()
{
	$copy = array(
		'account_title' => "varchar(255) NOT NULL DEFAULT ''",
		'account_tax_number' => "varchar(32) NOT NULL DEFAULT ''",
	);

	$on_behalf = array('on_behalf' => 'tinyint(1) NOT NULL DEFAULT 0');

	return array(
		'upgrade_2026_11_0_order_item_access' => array('order_items' => array('access_from' => 'date DEFAULT NULL')),
		'upgrade_2026_11_0_currency_keep_rate' => array('currencies' => array('keep_rate' => 'tinyint(3) unsigned NOT NULL DEFAULT 0')),
		'upgrade_2026_11_0_product_preorder_limit' => array('products' => array('preorder_limit' => 'int(10) unsigned DEFAULT NULL')),
		'upgrade_2026_11_0_erp_account_language' => array('erp_accounts' => array('language' => "varchar(16) NOT NULL DEFAULT ''")),
		'upgrade_2026_11_0_erp_payment_account_copy' => array('erp_cash_transactions' => $copy, 'erp_cheques' => $copy),
		'upgrade_2026_11_0_erp_waybill_account_copy' => array('erp_waybills' => $copy + array(
			'account_tax_office' => "varchar(100) NOT NULL DEFAULT ''",
			'account_address' => "varchar(255) NOT NULL DEFAULT ''",
			'account_district' => "varchar(100) NOT NULL DEFAULT ''",
			'account_city' => "varchar(100) NOT NULL DEFAULT ''",
			'account_state' => "varchar(100) NOT NULL DEFAULT ''",
			'account_country_code' => "char(2) NOT NULL DEFAULT ''",
			'account_postcode' => "varchar(20) NOT NULL DEFAULT ''",
		)),
		'upgrade_2026_11_0_product_created' => array('products' => array('created_timestamp' => 'int(10) unsigned NOT NULL DEFAULT 0')),
		'upgrade_2026_11_0_product_access_when_paid' => array('products' => array('access_when_paid' => 'tinyint(3) unsigned NOT NULL DEFAULT 0')),
		'upgrade_2026_11_0_form_gives_waiting' => array('forms' => array('gives_waiting' => 'text DEFAULT NULL')),
		'upgrade_2026_11_0_order_prices_with_tax' => array('orders' => array('prices_include_tax' => 'tinyint(3) unsigned NOT NULL DEFAULT 0')),
		'upgrade_2026_11_0_held_deposit' => array('erp_account_transactions' => array('held_deposit' => 'tinyint(3) unsigned NOT NULL DEFAULT 0')),
		'upgrade_2026_11_0_erp_receipt_numbers' => array('erp_cash_transactions' => array(
			'series' => "varchar(10) NOT NULL DEFAULT ''",
			'issue_year' => 'smallint(5) unsigned NOT NULL DEFAULT 0',
			'full_number' => "varchar(32) NOT NULL DEFAULT ''",
		)),
		'upgrade_2026_11_0_erp_fine_prices' => array(
			'erp_invoice_items' => array('unit_price_fine' => 'bigint(20) NOT NULL DEFAULT 0'),
			'erp_account_prices' => array('price_fine' => 'bigint(20) NOT NULL DEFAULT 0'),
			'erp_product_costs' => array('avg_cost_fine' => 'bigint(20) NOT NULL DEFAULT 0', 'last_cost_fine' => 'bigint(20) NOT NULL DEFAULT 0'),
			'erp_stock_moves' => array('unit_cost_fine' => 'bigint(20) NOT NULL DEFAULT 0'),
		),
		'upgrade_2026_11_0_on_behalf' => array('erp_invoice_items' => $on_behalf, 'products' => $on_behalf, 'erp_expenses' => $on_behalf, 'erp_expense_categories' => $on_behalf),
		'upgrade_2026_11_0_product_quantity_scope' => array('products' => array(
			'maximum_quantity_scope' => 'tinyint(3) unsigned NOT NULL DEFAULT 0',
			'maximum_quantity_days' => 'smallint(5) unsigned NOT NULL DEFAULT 0',
		)),
		'upgrade_2026_11_0_order_key_code' => array('orders' => array('key_code' => "varchar(50) NOT NULL DEFAULT ''")),
		'upgrade_2026_11_0_order_own_tax_number' => array('orders' => array('tax_number' => "varchar(32) NOT NULL DEFAULT ''", 'tax_office' => "varchar(100) NOT NULL DEFAULT ''")),
		'upgrade_2026_11_0_order_return_period' => array('orders' => array('return_period_days' => 'smallint(5) unsigned DEFAULT NULL')),
		'upgrade_2026_11_0_ws_agent_hourly_max' => array('ws_agents' => array('hourly_max' => 'smallint(5) unsigned NOT NULL DEFAULT 30')),
		'upgrade_2026_11_0_order_line_tax_reason' => array('order_items' => array('tax_reason' => "varchar(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT ''")),
		'upgrade_2026_11_0_component_unit_price' => array('order_item_components' => array('unit_price' => 'bigint(20) NOT NULL DEFAULT 0')),
		'upgrade_2026_11_0_attribute_option_meaning' => array('product_attribute_options' => array('meaning_value' => "varchar(24) CHARACTER SET ascii COLLATE ascii_general_ci NOT NULL DEFAULT ''")),
		'upgrade_2026_11_0_booking_service_place' => array('booking_services' => array('place' => "varchar(255) NOT NULL DEFAULT ''")),
		'upgrade_2026_11_0_product_content' => array('products' => array('content_amount' => 'decimal(12,4) DEFAULT NULL', 'content_unit' => "varchar(16) NOT NULL DEFAULT ''")),
		'upgrade_2026_11_0_subscription_line' => array('subscriptions' => array('quantity' => 'int(10) unsigned DEFAULT NULL', 'line_answers' => 'mediumtext DEFAULT NULL')),
	);
}

// The columns of a table in baseline.sql: name => definition, in order.
function approved_columns_test_baseline($table)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/install/baseline.sql');

	if (!preg_match('/^CREATE TABLE `' . $table . '` \((.*?)^\) ENGINE/ms', $source, $match)) {
		return array();
	}

	preg_match_all('/^  `(\w+)` (.+?),?$/m', $match[1], $rows, PREG_SET_ORDER);

	$columns = array();

	foreach ($rows as $row) {
		$columns[$row[1]] = $row[2];
	}

	return $columns;
}

// Runs a step twice on the given tables (table => column or index names).
// With $spent the pass has used its budget before the step starts. Answers the
// statements of each run, whether it paused and the tables left.
function approved_columns_test_run($step, array $tables, $spent = false)
{
	$file = tempnam(sys_get_temp_dir(), 'pgcolumns');

	$script = <<<'PHP'
define('INSTALL_OR_UPDATE', true);

function e($value) { return addslashes((string) $value); }

function lang($text)
{
	return is_array($text) ? str_replace('{var:1}', (string) (is_array($text['vars']) ? $text['vars'][0] : $text['vars']), $text['string']) : $text;
}

function db_value($sql)
{
	if ($sql === 'SELECT 1 FROM ws_channel_members LIMIT 1') {
		return null;
	}
	if ($sql === 'SELECT ROW_COUNT()') {
		return 0;
	}
	if (preg_match("/TABLE_NAME = '(\w+)'/", $sql, $m)) {
		return isset($GLOBALS['fake_tables'][$m[1]]) ? 1 : 0;
	}
	throw new Exception('unexpected db_value: ' . $sql);
}

function db_item($sql)
{
	if (!preg_match("/^SHOW (?:FULL )?(COLUMNS|INDEX) FROM `(\w+)` WHERE (?:Field|Key_name) = '(\w+)'$/", $sql, $m)) {
		throw new Exception('unexpected db_item: ' . $sql);
	}
	if (isset($GLOBALS['fake_tables'][$m[2]][$m[3]])) {
		return $GLOBALS['fake_tables'][$m[2]][$m[3]];
	}
	return in_array($m[3], $GLOBALS['fake_tables'][$m[2]], true) ? array('Name' => $m[3]) : array();
}

function db($sql)
{
	$GLOBALS['fake_writes'][] = $sql;
	if (preg_match('/^ALTER TABLE `(\w+)` ADD (?:INDEX |UNIQUE KEY )?`?(\w+)`? /', $sql, $m)) {
		$GLOBALS['fake_tables'][$m[1]][] = $m[2];
		preg_match_all('/, ADD `(\w+)`/', $sql, $more);
		$GLOBALS['fake_tables'][$m[1]] = array_merge($GLOBALS['fake_tables'][$m[1]], $more[1]);
		return true;
	}
	if (preg_match('/^ALTER TABLE `(\w+)` DROP INDEX `(\w+)`$/', $sql, $m)) {
		$GLOBALS['fake_tables'][$m[1]] = array_values(array_diff($GLOBALS['fake_tables'][$m[1]], array($m[2])));
		return true;
	}
	if (preg_match('/^CREATE TABLE (\w+) \(/', $sql, $m)) {
		$GLOBALS['fake_tables'][$m[1]] = array('id');
		return true;
	}
	if (preg_match('/^ALTER TABLE `(\w+)` MODIFY `(\w+)` (\w+\([^)]*\))/', $sql, $m)) {
		$GLOBALS['fake_tables'][$m[1]][$m[2]]['Type'] = strtolower($m[3]);
		return true;
	}
	if (preg_match('/^UPDATE order_items\s.*preorder_date IS NOT NULL.*access_from IS NULL/s', $sql)) {
		return true;
	}
	// The fills of the packs, tried on a database: nothing earlier to complete.
	if (preg_match('/^UPDATE (?:order_packs|shipment_labels)\s/', $sql)) {
		array_pop($GLOBALS['fake_writes']);
		return true;
	}
	throw new Exception('unexpected db: ' . $sql);
}

require $pg_dir . '/includes/migrations/runner.php';
require $pg_dir . '/includes/migrations/2026.11.0.php';

if ($spent) {
	$install_runner['pass_executed'] = 0;
	$install_runner['executed'] = 1;
	$install_runner['pass_started'] = microtime(true) - 1000;
}

$answer = array('writes' => array(), 'paused' => array());
// The peak so far, not the use: reading the migration file is not the step's
$before = memory_get_peak_usage();
foreach (array(1, 2) as $run) {
	$GLOBALS['fake_writes'] = array();
	$paused = false;
	try {
		$step();
	} catch (InstallPauseException $e) {
		$paused = true;
	}
	$answer['writes'][] = $GLOBALS['fake_writes'];
	$answer['paused'][] = $paused;
}
$answer['tables'] = $GLOBALS['fake_tables'];
$answer['loaded'] = function_exists('ws_ready');
$answer['peak'] = memory_get_peak_usage() - $before;

echo "\n" . json_encode($answer);
PHP;

	file_put_contents($file, "<?php\n\$pg_dir = " . var_export(PG_FUNCTIONS_DIR, true) . ";\n\$step = " . var_export($step, true)
		. ";\n\$spent = " . var_export($spent, true) . ";\n\$GLOBALS['fake_tables'] = " . var_export($tables, true)
		. ";\n" . $script);

	$output = array();
	exec(escapeshellarg(PHP_BINARY) . ' -d opcache.enable_cli=0 -d memory_limit=128M ' . escapeshellarg($file) . ' 2>&1', $output);
	unlink($file);

	$answer = json_decode((string) end($output), true);

	return is_array($answer) ? $answer : array('writes' => array($output, array()), 'paused' => array(null, null), 'tables' => array(), 'loaded' => null, 'peak' => null);
}

// A definition as one server or the other writes it.
function approved_columns_test_plain($definition)
{
	return str_replace(array('bigint(20)', 'smallint(5)', 'int(10)', 'tinyint(3)', ' null default null', ' default null', ' after base'), array('bigint', 'smallint', 'int', 'tinyint', '', '', ''), strtolower($definition));
}

function test_approved_columns_steps_have_a_label_of_their_own()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');

	preg_match('/function upgrade_to_2026_11_0\(\) \{(.*?)\n\}\n/s', $source, $entry);

	$steps = array_keys(approved_columns_test_steps());
	$steps[] = 'upgrade_2026_11_0_order_contact_index';
	$steps[] = 'upgrade_2026_11_0_campaign_action_text';
	$steps[] = 'upgrade_2026_11_0_campaign_base_text';
	$steps[] = 'upgrade_2026_11_0_order_item_proofs';
	$steps[] = 'upgrade_2026_11_0_settlement_change_day';
	$steps[] = 'upgrade_2026_11_0_till_bank_codes';
	$steps[] = 'upgrade_2026_11_0_event_ticket_kinds';
	$steps[] = 'upgrade_2026_11_0_order_withdrawals';
	$steps[] = 'upgrade_2026_11_0_email_confirmations';
	$steps[] = 'upgrade_2026_11_0_order_exchanges';
	$steps[] = 'upgrade_2026_11_0_forms_made_by_order';
	$steps[] = 'upgrade_2026_11_0_invoice_tax_parts';
	$steps[] = 'upgrade_2026_11_0_refund_attempts';
	$steps[] = 'upgrade_2026_11_0_return_item_parts';
	$steps[] = 'upgrade_2026_11_0_ws_time_rates';
	$steps[] = 'upgrade_2026_11_0_product_pictures';

	foreach ($steps as $step) {
		pg_assert_same(1, preg_match('#\t' . $step . '\(\);\s+// (11\.0\.\d+)\n#', $entry[1], $label), $step . ' is called with its number');
		pg_assert_same(1, substr_count($entry[1], '// ' . (isset($label[1]) ? $label[1] : '-') . "\n"), $step . ': no other step has its number');
	}
}

function test_approved_columns_steps_add_their_columns_and_run_twice()
{
	foreach (approved_columns_test_steps() as $step => $tables) {
		$answer = approved_columns_test_run($step, array_map(function () { return array('id'); }, $tables));
		$expected = array();

		foreach ($tables as $table => $columns) {
			foreach ($columns as $column => $definition) {
				$expected[] = approved_columns_test_plain('ALTER TABLE `' . $table . '` ADD `' . $column . '` ' . $definition);
			}
		}

		if ($step === 'upgrade_2026_11_0_order_item_access') {
			$fill = (string) array_pop($answer['writes'][0]);
			pg_assert_contains('UPDATE order_items', $fill, 'the lines already sold on pre-order get their day after the column');
			pg_assert_contains('(order_items.preorder_date IS NOT NULL) AND (order_items.access_from IS NULL)', $fill, 'no other line is written');
		}

		pg_assert_same($expected, array_map('approved_columns_test_plain', $answer['writes'][0]), $step . ' adds its columns and nothing else');
		pg_assert_same(array(), $answer['writes'][1], $step . ': the second run changes nothing');
	}
}

function test_approved_columns_are_in_the_baseline()
{
	$ends = array();

	foreach (approved_columns_test_steps() as $tables) {
		foreach ($tables as $table => $columns) {
			$ends[$table] = (isset($ends[$table]) ? $ends[$table] : array()) + $columns;
		}
	}

	foreach ($ends as $table => $columns) {
		pg_assert_same($columns, array_intersect_key(approved_columns_test_baseline($table), $columns), $table);
	}
}

// The copies hold what erp_invoices holds.
function test_approved_columns_account_copies_match_the_invoice()
{
	$invoice = approved_columns_test_baseline('erp_invoices');

	foreach (array('erp_cash_transactions', 'erp_cheques', 'erp_waybills') as $table) {
		$copy = array_filter(approved_columns_test_baseline($table), function ($column) {
			return strpos($column, 'account_') === 0 && !in_array($column, array('account_id', 'account_txn_id'), true);
		}, ARRAY_FILTER_USE_KEY);

		pg_assert_same(($table === 'erp_waybills') ? 9 : 2, count($copy), $table);

		foreach ($copy as $column => $definition) {
			pg_assert_same($invoice[$column], $definition, $table . '.' . $column);
		}
	}
}

// The table of proofs is there already: the marks are all that is
// missing. Without the table it is made first, as baseline.sql has it.
function test_approved_columns_order_item_proofs()
{
	$step = 'upgrade_2026_11_0_order_item_proofs';
	$answer = approved_columns_test_run($step, array('products' => array('id'), 'order_items' => array('id'), 'order_item_proofs' => array('id')));

	pg_assert_same(array_map('approved_columns_test_plain', array(
		'ALTER TABLE `products` ADD `proof_required` tinyint(3) unsigned NOT NULL DEFAULT 0',
		'ALTER TABLE `order_items` ADD `proof_required` tinyint(3) unsigned NOT NULL DEFAULT 0',
	)), array_map('approved_columns_test_plain', $answer['writes'][0]));
	pg_assert_same(array(), $answer['writes'][1], 'the second run changes nothing');

	$answer = approved_columns_test_run($step, array('products' => array('id'), 'order_items' => array('id')));

	pg_assert_contains('CREATE TABLE order_item_proofs (', (string) $answer['writes'][0][0]);

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');
	preg_match('/CREATE TABLE order_item_proofs \((.*?)PRIMARY KEY/s', $source, $create);
	preg_match_all('/^\s*([a-z_]+) +(?:INT|TEXT|VARCHAR)/m', $create[1], $columns);
	pg_assert_same(array_keys(approved_columns_test_baseline('order_item_proofs')), $columns[1], 'the columns of a new installation, in their order');
	foreach (array('products', 'order_items') as $table) {
		pg_assert_same('tinyint(3) unsigned NOT NULL DEFAULT 0', approved_columns_test_baseline($table)['proof_required'] ?? '', $table);
	}
}

function test_approved_columns_order_contact_index()
{
	$answer = approved_columns_test_run('upgrade_2026_11_0_order_contact_index', array('orders' => array('PRIMARY')));

	pg_assert_same(array('ALTER TABLE `orders` ADD INDEX idx_contact (contact_id)'), $answer['writes'][0]);
	pg_assert_same(array(), $answer['writes'][1], 'the second run changes nothing');

	$answer = approved_columns_test_run('upgrade_2026_11_0_order_contact_index', array('orders' => array('PRIMARY')), true);
	pg_assert_same(array(array(), true), array($answer['writes'][0], $answer['paused'][0]), 'a spent pass leaves the index to the next one');

	$answer = approved_columns_test_run('upgrade_2026_11_0_order_contact_index', array('orders' => array('PRIMARY', 'idx_contact')), true);
	pg_assert_same(false, $answer['paused'][0], 'an index that is there is not waited for');
}

// The action columns as the steps before 11.0.366 leave them, or as text.
function approved_columns_test_actions($type = '')
{
	$row = array('Field' => 'action', 'Collation' => 'utf8mb4_unicode_ci', 'Null' => 'NO');

	return array(
		'email_campaign_profiles' => array('action' => $row + array('Type' => ($type !== '') ? $type : "enum('calendar_event_reserved','order_shipped')", 'Default' => 'calendar_event_reserved')),
		'email_campaigns' => array('action' => $row + array('Type' => ($type !== '') ? $type : "enum('','calendar_event_reserved','order_shipped')", 'Default' => '')),
	);
}

function test_approved_columns_campaign_action_becomes_text()
{
	$step = 'upgrade_2026_11_0_campaign_action_text';
	$answer = approved_columns_test_run($step, approved_columns_test_actions());

	pg_assert_same(array(
		"ALTER TABLE `email_campaign_profiles` MODIFY `action` VARCHAR(40) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'calendar_event_reserved'",
		"ALTER TABLE `email_campaigns` MODIFY `action` VARCHAR(40) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT ''",
	), $answer['writes'][0], 'both columns, with their default and collation, and no row is written');
	pg_assert_same(array(), $answer['writes'][1], 'the second run changes nothing');

	$answer = approved_columns_test_run($step, approved_columns_test_actions(), true);
	pg_assert_same(array(array(), true), array($answer['writes'][0], $answer['paused'][0]), 'a spent pass leaves the change to the next one');

	$answer = approved_columns_test_run($step, approved_columns_test_actions('varchar(40)'), true);
	pg_assert_same(array(array(), false), array($answer['writes'][0], $answer['paused'][0]), 'a text column is not waited for');

	$profiles = approved_columns_test_baseline('email_campaign_profiles');
	$campaigns = approved_columns_test_baseline('email_campaigns');
	pg_assert_same("varchar(40) NOT NULL DEFAULT 'calendar_event_reserved'", $profiles['action'], 'baseline, profiles');
	pg_assert_same("varchar(40) NOT NULL DEFAULT ''", $campaigns['action'], 'baseline, campaigns');
}

function test_approved_columns_campaign_base_becomes_text()
{
	$step = 'upgrade_2026_11_0_campaign_base_text';
	$column = function ($type) {
		return array('email_campaign_profiles' => array('schedule_base' => array('Field' => 'schedule_base', 'Collation' => 'utf8mb4_unicode_ci', 'Null' => 'NO', 'Type' => $type, 'Default' => 'action')));
	};
	$list = $column("enum('action','calendar_event_start_time')");
	$answer = approved_columns_test_run($step, $list);

	pg_assert_same(array("ALTER TABLE `email_campaign_profiles` MODIFY `schedule_base` VARCHAR(40) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'action'"), $answer['writes'][0], 'its default and collation kept, no row written');
	pg_assert_same(array(), $answer['writes'][1], 'the second run changes nothing');

	$answer = approved_columns_test_run($step, $list, true);
	pg_assert_same(array(array(), true), array($answer['writes'][0], $answer['paused'][0]), 'a spent pass leaves the change to the next one');

	$answer = approved_columns_test_run($step, $column('varchar(40)'), true);
	pg_assert_same(array(array(), false), array($answer['writes'][0], $answer['paused'][0]), 'a text column is not waited for');

	pg_assert_same("varchar(40) NOT NULL DEFAULT 'action'", approved_columns_test_baseline('email_campaign_profiles')['schedule_base'], 'baseline');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');
	pg_assert_same(1, substr_count($source, "'schedule_base', \"VARCHAR"), 'one step changes the column');
	pg_assert_false(strpos($source, "'schedule_base', \"ENUM") !== false, 'no step makes it a list again');

	foreach (array_keys(pg_email_campaign_profile_schedule_bases()) as $base) {
		pg_assert_true(strlen($base) <= 40, $base . ' fits the column');
	}
}

// The whole list of steps runs again on an open version. A step that adds a
// value to the list would read no values from the text column and make a list
// of its own value alone: every other stored action would become ''.
function test_approved_columns_no_step_makes_the_campaign_action_a_list_again()
{
	foreach (array('delivered_campaigns', 'subscription_campaigns', 'subscription_price_notice', 'booking_campaigns', 'contact_group_joined_campaigns', 'credit_campaigns') as $step) {
		$answer = approved_columns_test_run('upgrade_2026_11_0_' . $step, approved_columns_test_actions('varchar(40)'));
		pg_assert_same(array(array(), array()), $answer['writes'], $step . ' leaves the text column alone');
	}

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');
	preg_match_all('/^function (upgrade_2026_11_0_\w+)\(.*?^\}$/ms', $source, $functions, PREG_SET_ORDER);
	$widening = array();

	foreach ($functions as $function) {
		if (preg_match("/install_modify_column\((?:'email_campaign(?:s|_profiles)'|\\\$table), 'action'/", $function[0]) !== 1) {
			continue;
		}

		$widening[] = $function[1];
		pg_assert_contains('upgrade_2026_11_0_action_is_enum($action)', $function[0], $function[1] . ' asks first whether the column is a list');
	}

	pg_assert_true(in_array('upgrade_2026_11_0_credit_campaigns', $widening, true) && in_array('upgrade_2026_11_0_campaign_action_text', $widening, true), 'the steps that change the column are found');
}

// The columns store what they are given, so every write path checks the list.
function test_approved_columns_campaign_actions_are_one_list()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/forms/email_campaign_profile_form.php');

	$actions = pg_email_campaign_profile_actions();

	pg_assert_same($actions, array_values(array_unique($actions)), 'each action once');

	$held = array(
		'calendar_event_reserved', 'custom_form_submitted', 'email_campaign_sent', 'order_abandoned', 'order_completed', 'order_shipped', 'product_ordered',
		'order_delivered', 'order_review_request', 'subscription_renewed', 'subscription_failed', 'subscription_cancelled', 'subscription_price_changed',
		'booking_confirmed', 'booking_reminder', 'booking_rescheduled', 'booking_cancelled', 'contact_group_joined', 'credit_issued', 'credit_expiring',
	);
	pg_assert_same(array(), array_values(array_diff($held, $actions)), 'every action the ENUM of the profiles held is still one');

	foreach ($actions as $action) {
		pg_assert_true(strlen($action) <= 40, $action . ' fits the column');
	}

	foreach (array('email_campaign_sent' => 'email_campaign_sent', 'no_such_action' => '', 'gift_card_ordered' => '', '0' => '') as $sent => $kept) {
		$form = new approved_columns_test_form(array('action' => (string) $sent, 'format' => 'plain_text'));

		pg_email_campaign_profile_form_validate($form, 0, (string) $sent, true);
		pg_assert_same($kept, $form->values['action'], 'the form, ' . $sent);
		pg_assert_same($kept === '', in_array('action', $form->missing, true), 'an unknown action is answered as a missing one: ' . $sent);
	}

	$problem = pg_email_campaign_profile_values_problem(array('name' => 'A', 'enabled' => '1', 'action' => 'no_such_action'), true);
	pg_assert_same(lang(array('string' => 'The "{var:1}" column has an invalid value.', 'vars' => 'action')), $problem, 'the import and the API');
}

// A posted form: every field counts as checked, so only the required ones
// that are empty are recorded and no record is looked up.
class approved_columns_test_form
{
	public $values;
	public $missing = array();

	public function __construct(array $values) { $this->values = $values; }
	public function get($field) { return isset($this->values[$field]) ? $this->values[$field] : ''; }
	public function get_field_value($field) { return $this->get($field); }
	public function set($field, $value) { $this->values[$field] = $value; }
	public function check_field_error($field) { return true; }
	public function mark_error($field, $text = '') { $this->missing[] = $field; }

	public function validate_required_field($field, $text = '')
	{
		if ((string) $this->get($field) === '') {
			$this->missing[] = $field;
		}
	}
}

// Without a channel the step has nothing to pass on, so it answers before it
// loads the Workspace: all of its files at once do not fit the 128 MB of a
// server without OPcache beside an installation.
function test_approved_columns_no_channel_does_not_load_the_workspace()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');
	$start = strpos($source, 'function upgrade_2026_11_0_ws_channel_owner_gone()');
	$body = substr($source, $start, strpos($source, "\n}\n", $start) - $start);
	$asked = strpos($body, 'FROM ws_channel_members');
	$loaded = strpos($body, 'require_once');

	$answer = approved_columns_test_run('upgrade_2026_11_0_ws_channel_owner_gone', array('ws_channel_members' => array('id'), 'ws_profiles' => array('id')));

	pg_assert_same(array(false, array(array(), array())), array($answer['loaded'], $answer['writes']), 'nothing is loaded and nothing is written');
	pg_assert_true(is_int($answer['peak']) && ($answer['peak'] < 2097152), 'the step needs under 2 MB: ' . var_export($answer['peak'], true));

	pg_assert_true(($asked !== false) && ($loaded !== false) && ($asked < $loaded), 'the members are asked for before the Workspace is loaded');
}

// The two tables of a statement of withdrawal, then the column of a return
// and the mark of a product.
function test_approved_columns_order_withdrawals()
{
	$step = 'upgrade_2026_11_0_order_withdrawals';
	$answer = approved_columns_test_run($step, array('products' => array('id'), 'order_returns' => array('id'), 'order_withdrawals' => array('id'), 'order_withdrawal_items' => array('id')));

	pg_assert_same(array_map('approved_columns_test_plain', array(
		'ALTER TABLE `order_returns` ADD `withdrawal_id` int(10) unsigned NOT NULL DEFAULT 0',
		"ALTER TABLE `products` ADD `withdrawal_exempt` varchar(16) NOT NULL DEFAULT ''",
	)), array_map('approved_columns_test_plain', $answer['writes'][0]));
	pg_assert_same(array(), $answer['writes'][1], 'the second run changes nothing');
	pg_assert_same('int(10) unsigned NOT NULL DEFAULT 0', approved_columns_test_baseline('order_returns')['withdrawal_id'] ?? '');
	pg_assert_same("varchar(16) NOT NULL DEFAULT ''", approved_columns_test_baseline('products')['withdrawal_exempt'] ?? '');

	$there = array('products' => array('id'), 'order_returns' => array('id'));
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');

	foreach (array('order_withdrawals', 'order_withdrawal_items') as $table) {
		$answer = approved_columns_test_run($step, $there);
		$there[$table] = array('id');
		pg_assert_contains('CREATE TABLE ' . $table . ' (', (string) $answer['writes'][0][0]);
		preg_match('/CREATE TABLE ' . $table . ' \((.*?)PRIMARY KEY/s', $source, $create);
		preg_match_all('/^\s*([a-z_]+) +(?:INT|TINYINT|TEXT|VARCHAR)/m', $create[1], $columns);
		pg_assert_same(array_keys(approved_columns_test_baseline($table)), $columns[1], $table . ': the columns of a new installation, in their order');
	}
}

// The variant a return wishes for, the order that follows another.
function test_approved_columns_order_exchanges()
{
	$step = 'upgrade_2026_11_0_order_exchanges';
	$tables = array('order_return_items' => array('id'), 'order_returns' => array('id'), 'orders' => array('id', 'PRIMARY'));
	$answer = approved_columns_test_run($step, $tables);

	pg_assert_same(array(
		'ALTER TABLE `order_return_items` ADD `exchange_product_id` INT UNSIGNED NOT NULL DEFAULT 0',
		'ALTER TABLE `order_returns` ADD `exchange_order_id` INT UNSIGNED NOT NULL DEFAULT 0',
		'ALTER TABLE `orders` ADD `follows_order_id` INT UNSIGNED NOT NULL DEFAULT 0',
		"ALTER TABLE `orders` ADD `follows_kind` VARCHAR(16) NOT NULL DEFAULT ''",
		'ALTER TABLE `orders` ADD INDEX idx_follows_order (follows_order_id)',
	), $answer['writes'][0]);
	pg_assert_same(array(), $answer['writes'][1], 'the second run changes nothing');

	$answer = approved_columns_test_run($step, $tables, true);
	pg_assert_same(true, $answer['paused'][0], 'a spent pass leaves the orders table to the next one');
	pg_assert_same(array(), preg_grep('/`orders`/', $answer['writes'][0]));
}

// The staff's note and what a return paid: one ALTER, one copy of the orders.
function test_approved_columns_order_staff_note()
{
	$step = 'upgrade_2026_11_0_order_staff_note';
	$answer = approved_columns_test_run($step, array('orders' => array('id')));

	pg_assert_same(array('ALTER TABLE `orders` ADD `staff_note` TEXT NULL, ADD `return_paid` BIGINT UNSIGNED NOT NULL DEFAULT 0'), $answer['writes'][0]);
	pg_assert_same(array(), $answer['writes'][1], 'the second run changes nothing');
	pg_assert_same('text DEFAULT NULL', approved_columns_test_baseline('orders')['staff_note'] ?? '');
	pg_assert_same('bigint(20) unsigned NOT NULL DEFAULT 0', approved_columns_test_baseline('orders')['return_paid'] ?? '');

	$answer = approved_columns_test_run($step, array('orders' => array('id', 'staff_note')));
	pg_assert_same(array('ALTER TABLE `orders` ADD `return_paid` BIGINT UNSIGNED NOT NULL DEFAULT 0'), $answer['writes'][0], 'a run cut off between the two is finished');

	$answer = approved_columns_test_run($step, array('orders' => array('id')), true);
	pg_assert_same(true, $answer['paused'][0], 'a spent pass leaves the orders table to the next one');
	pg_assert_same(array(), $answer['writes'][0]);
}

// A step's statements on tables that lack its columns, in order, then none.
function test_approved_columns_steps_with_a_key_or_a_place()
{
	$cases = array(
		'settlement_change_day' => array(array('erp_settlements' => array('id', 'uniq_pair')), array(
			"ALTER TABLE `erp_settlements` ADD `changed_on` DATE NOT NULL DEFAULT '0000-00-00' AFTER doc_date",
			'ALTER TABLE `erp_settlements` ADD `opening_txn_id` BIGINT(20) UNSIGNED NOT NULL DEFAULT 0 AFTER invoice_id',
			'ALTER TABLE `erp_settlements` ADD UNIQUE KEY uniq_target_day (invoice_id, opening_txn_id, account_txn_id, changed_on)',
			'ALTER TABLE `erp_settlements` ADD INDEX idx_opening (opening_txn_id)',
			'ALTER TABLE `erp_settlements` DROP INDEX `uniq_pair`',
		)),
		'order_pack_parcels' => array(array('order_packs' => array('id', 'ship_to_id', 'wave_id', 'uniq_ship_to'), 'shipment_labels' => array('id')), array(
			'ALTER TABLE `order_packs` ADD `parcel_no` SMALLINT UNSIGNED NOT NULL DEFAULT 1 AFTER ship_to_id',
			'ALTER TABLE `order_packs` ADD `location_id` INT UNSIGNED NOT NULL DEFAULT 0 AFTER wave_id',
			'ALTER TABLE `order_packs` ADD UNIQUE KEY uniq_ship_to_parcel (ship_to_id, parcel_no)',
			'ALTER TABLE `order_packs` DROP INDEX `uniq_ship_to`',
			'ALTER TABLE `shipment_labels` ADD `pack_id` INT UNSIGNED NOT NULL DEFAULT 0',
			'ALTER TABLE `shipment_labels` ADD INDEX idx_shipment_label_pack (pack_id)',
		)),
		'till_bank_codes' => array(array('erp_cash_accounts' => array('id')), array(
			"ALTER TABLE `erp_cash_accounts` ADD `swift_code` VARCHAR(11) NOT NULL DEFAULT '' AFTER bank_name",
			"ALTER TABLE `erp_cash_accounts` ADD `routing_code` VARCHAR(34) NOT NULL DEFAULT '' AFTER swift_code",
		)),
		'forms_made_by_order' => array(array('forms' => array('id')), array(
			'ALTER TABLE `forms` ADD `made_by_order_item_id` INT UNSIGNED NOT NULL DEFAULT 0',
			'ALTER TABLE `forms` ADD INDEX idx_made_by_order_item (made_by_order_item_id)',
		)),
	);

	foreach ($cases as $step => $case) {
		$answer = approved_columns_test_run('upgrade_2026_11_0_' . $step, $case[0]);
		pg_assert_same(array($case[1], array()), $answer['writes'], $step);
	}

	$cut = approved_columns_test_run('upgrade_2026_11_0_settlement_change_day', array('erp_settlements' => array('id', 'changed_on', 'opening_txn_id', 'uniq_target_day', 'idx_opening', 'uniq_pair')));
	pg_assert_same(array(array('ALTER TABLE `erp_settlements` DROP INDEX `uniq_pair`'), array()), $cut['writes'], 'a run cut off between the two keys is finished');

	$ran = approved_columns_test_run('upgrade_2026_11_0_erp_opening_lines', array('erp_account_transactions' => array('id'), 'erp_settlements' => array('id', 'changed_on', 'uniq_pair_day')));
	pg_assert_same(array(
		"ALTER TABLE `erp_account_transactions` ADD `opening_number` VARCHAR(32) NOT NULL DEFAULT '', ADD `opening_date` DATE NOT NULL DEFAULT '0000-00-00', ADD `opening_due_date` DATE NOT NULL DEFAULT '0000-00-00'",
		'ALTER TABLE `erp_settlements` ADD `opening_txn_id` BIGINT(20) UNSIGNED NOT NULL DEFAULT 0 AFTER invoice_id',
		'ALTER TABLE `erp_settlements` ADD UNIQUE KEY uniq_target_day (invoice_id, opening_txn_id, account_txn_id, changed_on)',
		'ALTER TABLE `erp_settlements` ADD INDEX idx_opening (opening_txn_id)',
		'ALTER TABLE `erp_settlements` DROP INDEX `uniq_pair_day`',
	), $ran['writes'][0], 'a database that ran the earlier key gets the line, and its old key goes last');
	pg_assert_same(array(), $ran['writes'][1], 'the second run changes nothing');
}

// A new table has the same columns and keys, in the same order, in the step and in baseline.sql,
// and a reinstallation takes it away.
function test_approved_columns_new_tables_are_the_baselines()
{
	$steps = array(
		'event_ticket_kinds' => 'calendar_event_products',
		'email_confirmations' => 'email_confirmations',
		'invoice_tax_parts' => 'erp_invoice_tax_parts',
		'refund_attempts' => 'order_refund_attempts',
		'return_item_parts' => 'order_return_item_parts',
		'ws_time_rates' => 'ws_time_rates',
	);
	$baseline = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/install/baseline.sql');
	$installer = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/install/index.php');

	foreach ($steps as $step => $table) {
		$answer = approved_columns_test_run('upgrade_2026_11_0_' . $step, array('calendar_events' => array('id')));
		pg_assert_same(1, preg_match('/^CREATE TABLE ' . $table . ' \((.*)\) ENGINE/s', (string) $answer['writes'][0][0], $create), $table);
		pg_assert_same(array(), $answer['writes'][1], $step . ': the second run changes nothing');
		pg_assert_same(1, preg_match('/^CREATE TABLE `' . $table . '` \((.*?)^\) ENGINE/ms', $baseline, $match), $table . ' in the baseline');

		$names = array();

		foreach (array($create[1], $match[1]) as $k => $body) {
			preg_match_all('/^\s*(?:(?:UNIQUE )?KEY )?`?([a-z_]+)`? /m', str_replace('PRIMARY KEY', '', $body), $found);
			$names[$k] = $found[1];
		}

		pg_assert_same($names[0], $names[1], $table . ': columns and keys in their order');
		pg_assert_contains("'" . $table . "',", $installer, $table);
	}

	pg_assert_same('bigint(20) NOT NULL', approved_columns_test_baseline('ws_time_rates')['rate'] ?? '', 'a rate of 0 is written, never assumed');
}

// The pictures of a product: the ids follow the order the rows are read in,
// which a copy keeps and a rebuild by several threads does not, and
// sort_order, by which the readers know the step has run, comes after the
// other columns. A run cut off anywhere goes on where it stopped.
function test_approved_columns_step_of_the_product_pictures()
{
	$step = 'upgrade_2026_11_0_product_pictures';
	$start = array('products_images_xref' => array('product', 'file_name'), 'products' => array('id'));
	$all = array(
		'ALTER TABLE `products_images_xref` ADD `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY FIRST, ALGORITHM=COPY',
		"ALTER TABLE `products_images_xref` ADD `alt` VARCHAR(255) NOT NULL DEFAULT ''",
		"ALTER TABLE `products` ADD `image_alt` VARCHAR(255) NOT NULL DEFAULT ''",
		'ALTER TABLE `products_images_xref` ADD `sort_order` SMALLINT UNSIGNED NOT NULL DEFAULT 0 AFTER file_name',
		'ALTER TABLE `products_images_xref` ADD INDEX idx_product_sort (product, sort_order)',
	);

	pg_assert_same(array($all, array()), approved_columns_test_run($step, $start)['writes'], 'its five statements, then none');

	$half = array('products_images_xref' => array('id', 'product', 'file_name', 'alt'), 'products' => array('id'));
	pg_assert_same(array(array_slice($all, 2), array()), approved_columns_test_run($step, $half)['writes'], 'cut off after the second');

	$spent = approved_columns_test_run($step, $start, true);
	pg_assert_same(true, $spent['paused'][0], 'a pass with its time used leaves the products table to the next');
	pg_assert_false(in_array('sort_order', $spent['tables']['products_images_xref'], true) && !in_array('image_alt', $spent['tables']['products'], true), 'the readers are not told before all is there');

	$columns = approved_columns_test_baseline('products_images_xref');
	pg_assert_same(array('id', 'product', 'file_name', 'sort_order', 'alt'), array_keys($columns), 'a new installation has them in the same places');
	pg_assert_same('smallint(5) unsigned NOT NULL DEFAULT 0', $columns['sort_order']);
	pg_assert_same("varchar(255) NOT NULL DEFAULT ''", $columns['alt']);
	pg_assert_same("varchar(255) NOT NULL DEFAULT ''", approved_columns_test_baseline('products')['image_alt'] ?? null);
}

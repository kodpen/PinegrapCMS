<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the door of the move to another base currency
 * (includes/fn/base_move_door.php): what counts as a change of the base, when
 * it is asked about, what refuses a move, and that no way to save a currency
 * passes the question by.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/base_move_door.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_product_changes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/base_move_form.php');

function base_move_door_test_rows()
{
	return array(
		array('id' => '1', 'code' => 'USD', 'base' => '1', 'exchange_rate' => '1.00000000'),
		array('id' => '2', 'code' => 'EUR', 'base' => '0', 'exchange_rate' => '0.80000000'),
		array('id' => '3', 'code' => 'GBP', 'base' => '0', 'exchange_rate' => '0.00000000'),
	);
}

function base_move_door_test_source($file)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
}

function test_base_move_door_what_is_a_change()
{
	$rows = base_move_door_test_rows();
	$move = array('old' => 'USD', 'new' => 'EUR', 'rate' => '0.80000000', 'stored' => true);

	pg_assert_same($move, pg_base_move_change_of($rows, 2, array('code' => 'EUR', 'base' => 1)), 'another currency made the base');
	pg_assert_same(null, pg_base_move_change_of($rows, 2, array('code' => 'EUR', 'base' => 0)), 'the base stays');
	pg_assert_same(null, pg_base_move_change_of($rows, 2, array('code' => 'EUR', 'base' => 1), array('base')), 'a kept base is not written');
	pg_assert_same(null, pg_base_move_change_of($rows, 1, array('code' => 'usd', 'base' => 1)), 'the base saved again');
	pg_assert_same(null, pg_base_move_change_of(array(), 0, array('code' => 'EUR', 'base' => 1)), 'the first base of a store');

	// No rate belongs to the new code in any of these.
	foreach (array(
		'a currency created as the base'       => array(0, 'CHF', 1),
		'the base given another code'          => array(1, 'CHF', 1),
		'another code and the base in one save' => array(2, 'CHF', 1),
	) as $what => $case) {
		$change = pg_base_move_change_of($rows, $case[0], array('code' => $case[1], 'base' => $case[2]));
		pg_assert_same(array('old' => 'USD', 'new' => 'CHF', 'rate' => '', 'stored' => false), $change, $what);
	}
}

function test_base_move_door_answers()
{
	pg_assert_same('question', pg_base_move_answer_state(true, true, ''), 'asked, not answered');
	pg_assert_same('question', pg_base_move_answer_state(true, true, 'yes'), 'an answer that is none');
	pg_assert_same('move', pg_base_move_answer_state(true, true, 'move'));
	pg_assert_same('save', pg_base_move_answer_state(true, true, 'correction'));
	pg_assert_same('save', pg_base_move_answer_state(true, false, ''), 'a shop without records is not asked');
	pg_assert_same('move', pg_base_move_answer_state(true, false, 'move'), 'a caller that asks for the move gets it');
	pg_assert_same('save', pg_base_move_answer_state(false, true, 'move'), 'the base does not change');
}

function test_base_move_door_refusals()
{
	$change = pg_base_move_change_of(base_move_door_test_rows(), 2, array('code' => 'EUR', 'base' => 1));

	pg_assert_same('', pg_base_move_refused_reason($change, array(), true));
	pg_assert_contains('CHF', pg_base_move_refused_reason(array('new' => 'CHF', 'rate' => '', 'stored' => false) + $change, array(), true), 'not among the currencies');

	foreach (array('', '0.00000000', '0.000000001') as $rate) {
		pg_assert_contains('EUR', pg_base_move_refused_reason(array('rate' => $rate) + $change, array(), true), 'rate ' . $rate);
	}

	pg_assert_contains('config_text', pg_base_move_refused_reason($change, array('config_text'), true), 'names the table');
	pg_assert_true(pg_base_move_refused_reason($change, array(), false) !== '', 'a database that waits for its upgrade');
}

function test_base_move_door_engines()
{
	$innodb = array('engine' => 'innodb');

	pg_assert_same(array(), pg_base_move_engines_wrong(array('config_text' => $innodb, 'currencies' => $innodb)));
	pg_assert_same(array('config_text'), pg_base_move_engines_wrong(array('config_text' => array('engine' => 'myisam'), 'currencies' => $innodb)));
	pg_assert_same(array('config_text', 'currencies'), pg_base_move_engines_wrong(array()), 'not read counts as wrong');
}

// While a move is open neither of its currencies gets another code, and the
// old one keeps its rate.
function test_base_move_door_currencies_kept()
{
	$move = pg_base_move_record('USD', 'EUR', '0.80000000', 1000, array());
	$old = array('code' => 'USD', 'exchange_rate' => '1.25000000');
	$new = array('code' => 'EUR', 'exchange_rate' => '1.00000000');

	pg_assert_same(false, pg_base_move_touches($move, $old, array('code' => 'USD', 'exchange_rate' => '1.25'), array()), 'a new name');
	pg_assert_same(true, pg_base_move_touches($move, $old, array('code' => 'USD', 'exchange_rate' => '1.3'), array()), 'another rate');
	pg_assert_same(false, pg_base_move_touches($move, $old, array('code' => 'USD', 'exchange_rate' => '1.3'), array('exchange_rate')), 'a kept rate is not written');
	pg_assert_same(true, pg_base_move_touches($move, $old, array('code' => 'USX', 'exchange_rate' => '1.25'), array()));
	pg_assert_same(true, pg_base_move_touches($move, $new, array('code' => 'EUX', 'exchange_rate' => '1'), array()));
	pg_assert_same(false, pg_base_move_touches($move, $new + array('x' => 1), array('code' => 'EUR', 'exchange_rate' => '1'), array()));
	pg_assert_same(true, pg_base_move_touches($move, $old, null, array()), 'deleted');
	pg_assert_same(false, pg_base_move_touches($move, array('code' => 'GBP', 'exchange_rate' => '1'), null, array()), 'a third currency');
	pg_assert_same(false, pg_base_move_touches(array('finished' => 5) + $move, $old, null, array()), 'the move is over');
}

function test_base_move_door_example()
{
	$change = array('old' => 'USD', 'new' => 'EUR', 'rate' => '0.80000000', 'stored' => true);

	pg_assert_same(array(pg_format_number(24, 2) . ' USD', pg_format_number(19.2, 2) . ' EUR'), pg_base_move_example($change, 2400));
	pg_assert_same(pg_format_number(3600, 0) . ' JPY', pg_base_move_example(array('new' => 'JPY', 'rate' => '150.00000000') + $change, 2400)[1], 'no decimals');
}

function test_base_move_door_job_runs()
{
	pg_assert_same(true, pg_base_move_job_runs(array('job' => 1000), 1000 + 600));
	pg_assert_same(false, pg_base_move_job_runs(array('job' => 1000), 1001 + PG_BASE_MOVE_JOB_QUIET), 'silent for too long');
	pg_assert_same(false, pg_base_move_job_runs(array(), 1000), 'never ran');
	pg_assert_same(false, pg_base_move_job_runs(null, 1000));
}

// The parts as the card shows them.
function test_base_move_door_part_states()
{
	$move = array('done' => array('balances' => array(), 'catalogue' => array())) + pg_base_move_record('USD', 'EUR', '0.8', 1000, array());

	pg_assert_same(array('balances' => 'done', 'catalogue' => 'done', 'settings' => 'now', 'orders' => 'waits', 'erp' => 'waits', 'sums' => 'waits'), pg_base_move_part_states($move));
	pg_assert_same(array(), array_diff(pg_base_move_parts(), array_keys(pg_base_move_part_names())), 'every part has a name');
}

// The question's screen says before the answer what cannot be known after it.
function test_base_move_door_question_screen()
{
	$outlook = array('converts' => array('catalogue' => array('Products' => 27), 'sums' => array('Visits' => null)), 'leaves' => array('Past orders stay.'),
		'by_hand' => array(array('name' => 'Flows', 'text' => 'Look.', 'count' => 3, 'url' => 'workspace_flows.php')));
	$ask = array('change' => array('old' => 'USD', 'new' => 'EUR', 'rate' => '0.80000000', 'stored' => true), 'refused' => '', 'example' => array('24.00 USD', '19.20 EUR'),
		'outlook' => $outlook, 'job' => true, 'stopped' => '', 'rate_day' => 0);
	$html = pg_base_move_question($ask, 'edit_currency.php', array('id' => 2, 'name' => 'A "name"', 'base' => 1));

	foreach (array('name="base_change" value="move"', 'name="base_change" value="correction"', 'name="base_change_sure"', 'name="base_change_rate" value="0.80000000"',
		'24.00 USD', '19.20 EUR', 'Products', '27', 'Visits', 'Past orders stay.', 'Flows', 'backups.php', 'name="name" value="A &quot;name&quot;"', 'name="token"') as $part) {
		pg_assert_contains($part, $html, $part);
	}

	pg_assert_false((bool) preg_match('/name="base_change"[^>]* checked/', $html), 'no answer is chosen for the person');

	$refused = pg_base_move_question(array('refused' => 'No rate.') + $ask, 'edit_currency.php', array());
	pg_assert_contains('No rate.', $refused);
	pg_assert_true((bool) preg_match('/value="move"[^>]* disabled/', $refused));
}

function test_base_move_door_posted_answer()
{
	pg_assert_same('', pg_base_move_posted_answer(array())['answer']);
	pg_assert_same('correction', pg_base_move_posted_answer(array('base_change' => 'correction'))['answer']);
	pg_assert_same('move', pg_base_move_posted_answer(array('base_change' => 'move', 'base_change_sure' => '1'))['answer']);

	$unsure = pg_base_move_posted_answer(array('base_change' => 'move'));
	pg_assert_same('', $unsure['answer'], 'the move without its confirmation is no answer');
	pg_assert_true($unsure['error'] !== '');
	pg_assert_same('', pg_base_move_posted_answer(array('base_change' => array('move')))['answer']);
}

// Every way to save a currency goes through the door, and the write path
// itself lets no unanswered change through.
function test_base_move_door_is_the_only_way()
{
	foreach (array('add_currency.php', 'edit_currency.php', 'includes/fn/currency_list_edit.php', 'includes/api/resources/store_currencies.php', 'includes/workspace/ai_store_setting_kinds.php') as $file) {
		$source = base_move_door_test_source($file);
		pg_assert_contains('pg_base_move_save(', $source, $file);
		pg_assert_false(strpos($source, 'pg_store_currency_save('), $file . ' does not write past the door');
	}

	$callers = array();

	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR . '/includes', FilesystemIterator::SKIP_DOTS)) as $file) {
		if ((substr($file->getFilename(), -4) === '.php') && (strpos((string) file_get_contents($file->getPathname()), 'pg_base_move_start(') !== false)) {
			$callers[] = $file->getFilename();
		}
	}

	sort($callers);
	pg_assert_same(array('base_move.php', 'base_move_door.php'), $callers, 'only the door starts a move');

	$save = pg_test_function_source('pg_store_currency_save');
	pg_assert_true(strpos($save, 'pg_base_move_unanswered(') < strpos($save, 'START TRANSACTION'), 'asked before anything is written');
	pg_assert_contains('ROLLBACK', $save);

	// The assistant's card starts no move.
	$card = base_move_door_test_source('includes/workspace/ai_store_setting_kinds.php');
	pg_assert_false(strpos($card, "'move'"));
	pg_assert_contains('pg_base_move_delete_refusal(', pg_test_function_source('pg_store_currency_delete'));
	pg_assert_contains('pg_base_move_orphan_drop()', pg_test_function_source('pg_base_move_sale_held'));
	pg_assert_contains('pg_base_move_orphan_drop()', pg_test_function_source('pg_base_move_run'));
}

function test_base_move_door_screens_check_first()
{
	foreach (array('edit_currency.php', 'add_currency.php') as $file) {
		$source = base_move_door_test_source($file);
		$save = strpos($source, 'pg_base_move_save(');
		pg_assert_true(strpos($source, 'validate_ecommerce_access(') < $save, $file);
		pg_assert_true(strpos($source, 'validate_token_field()') < $save, $file);
	}

	$edit = base_move_door_test_source('edit_currency.php');
	pg_assert_true(strpos($edit, 'validate_token_field()') < strpos($edit, 'pg_base_move_go_on('));
}

// A cart priced before the shop's prices were converted is not told that a
// price "changed" from the old figure to the converted one.
function test_base_move_door_cart_priced_as()
{
	$move = pg_base_move_record('USD', 'EUR', '0.80000000', 1000, array());
	$priced = array('done' => array('balances' => array(), 'catalogue' => array(), 'settings' => array())) + $move;
	$keys = array(
		'before the move' => pg_cart_priced_key(null, 'USD', 5, null),
		'its prices not converted' => pg_cart_priced_key(null, 'EUR', 5, $move),
		'converted' => pg_cart_priced_key(null, 'EUR', 5, $priced),
	);

	pg_assert_same(3, count(array_unique($keys)));
	pg_assert_same($keys['converted'], pg_cart_priced_key(null, 'EUR', 5, array('finished' => 2000) + $priced), 'the rest of the move changes no price');
	pg_assert_true($keys['converted'] !== pg_cart_priced_key(array('market_id' => 2, 'code' => 'TRY'), 'EUR', 5, $priced));
}

function test_base_move_door_names_the_place_of_the_database_engine()
{
	$source = base_move_door_test_source('includes/fn/base_move_door.php');

	pg_assert_contains('Site Settings › System tools › Database Engine', $source, 'the refusal leads to where the screen is listed');
	pg_assert_contains("\$tools[] = array('label' => lang('Database Engine')", base_move_door_test_source('includes/settings/registry.php'), 'which is the System tools list');
}

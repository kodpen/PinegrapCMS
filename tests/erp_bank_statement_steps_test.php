<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Source pins for the bank statement steps: a refused column choice keeps
 * the columns chosen and marks the missing select, a refused upload keeps the
 * bank account, and Take in, Take the lines in and Record the suggested
 * lines are sent once.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function erp_bank_statement_steps_source($path)
{
	return (string) file_get_contents(dirname(__DIR__) . '/pinegrap/' . $path);
}

function erp_bank_statement_steps_send_once($source, $what)
{
	pg_assert_contains('window.addEventListener("submit", function (event) {', $source, $what . ': window submit listener');
	pg_assert_contains('if (sent.indexOf(form) !== -1) { event.preventDefault(); return; }', $source, $what . ': a later submit is cancelled');
	pg_assert_contains('if (event.defaultPrevented) { return; }', $source, $what . ': a cancelled submit does not count');
	pg_assert_contains('form.setAttribute("aria-busy", "true");', $source, $what . ': busy form');
	pg_assert_contains('window.addEventListener("pageshow", function (event) {', $source, $what . ': reset on a page brought back');
	pg_assert_contains('if (!event.persisted) { return; }', $source, $what . ': only a persisted page');
	pg_assert_contains("escape_javascript(lang('Working on it. Wait for the answer before leaving this page.'))", $source, $what . ': status sentence');
}

function test_erp_bank_statement_steps_columns_kept()
{
	$source = erp_bank_statement_steps_source('erp_bank_statement.php');
	$map = substr($source, strpos($source, "if (\$action === 'map') {"), 2400);

	// The rule is checked on the screen before the build, and the posted
	// columns go to the session with the missing select marked.
	pg_assert_contains('$liveform->add_fields_to_session();', $map, 'posted columns kept');
	pg_assert_contains("\$liveform->mark_error('col_date', \$message);", $map, 'date select marked');
	pg_assert_contains("\$liveform->mark_error('col_amount', \$message);", $map, 'amount select marked');
	pg_assert_true(strpos($map, '$liveform->add_fields_to_session();') < strpos($map, 'erp_bank_statement_build('), 'refused before the build');

	pg_assert_contains("\$posted = \$liveform->field_in_session('col_date');", $source, 'posted values preferred');
	pg_assert_contains("(\$liveform->check_field_error(\$name) ? ' is-invalid' : '')", $source, 'missing select marked invalid');
	pg_assert_contains("\$chosen('date_order', 'date_order')", $source, 'date order kept');
	pg_assert_contains("\$posted ? !empty(\$liveform->get_field_value('header')) : !empty(\$mapping['header'])", $source, 'header box kept');
}

function test_erp_bank_statement_steps_till_kept()
{
	$source = erp_bank_statement_steps_source('erp_bank_statements.php');
	$post = substr($source, strpos($source, 'if ($_POST) {'), 800);

	pg_assert_contains('$liveform->add_fields_to_session();', $post, 'posted till kept before any refusal');
	pg_assert_true(strpos($post, '$liveform->add_fields_to_session();') < strpos($post, 'go($self);'), 'kept before the first refusal');
	pg_assert_contains("((string) \$till['id'] === (string) \$liveform->get_field_value('cash_account_id')) ? ' selected' : ''", $source, 'till selected again');
}

function test_erp_bank_statement_steps_send_once()
{
	$list = erp_bank_statement_steps_source('erp_bank_statements.php');
	erp_bank_statement_steps_send_once($list, 'Take in');
	pg_assert_contains('enctype="multipart/form-data" class="card pg-card mb-7" data-erp-send-once>', $list, 'Take in form sends once');
	pg_assert_contains('data-erp-send-once-status', $list, 'Take in status line');

	$one = erp_bank_statement_steps_source('erp_bank_statement.php');
	erp_bank_statement_steps_send_once($one, 'Take the lines in');
	pg_assert_contains('<form method="post" action="erp_bank_statement.php" class="card my-7" data-erp-send-once>', $one, 'Take the lines in form sends once');
	pg_assert_contains("'btn-solid theme-success', ' data-erp-send-once')", $one, 'Record the suggested lines sends once');
	pg_assert_contains('<span class="pg-text-2" role="status" aria-live="polite" data-erp-send-once-status></span></div>', $one, 'Take the lines in status line');
	pg_assert_contains("((\$attributes !== '') ? '<span class=\"pg-text-2\" role=\"status\" aria-live=\"polite\" data-erp-send-once-status></span>' : '')", $one, 'Record the suggested lines status line');
	// Split again and the per-line forms keep the window guard only.
	pg_assert_contains("lang('Split again'), 'btn-outline theme-secondary')", $one, 'Split again unchanged');
}

function test_erp_bank_statement_steps_locked_line()
{
	$source = erp_bank_statement_steps_source('erp_bank_statement.php');
	$rows = substr($source, strpos($source, "if ((string) \$line['status'] === 'new' && !\$readonly) {"), 2200);

	// A line dated inside the locked books shows why in place of the Record
	// steps, keeps Set aside and is not counted as a suggestion.
	pg_assert_contains("\$line_locked = erp_lock_refusal((string) \$line['doc_date']);", $rows, 'lock asked per line');
	pg_assert_contains("if (\$line_locked !== '') {", $rows, 'locked line branch');
	pg_assert_true(strpos($rows, "if (\$line_locked !== '') {") < strpos($rows, '$suggested++;'), 'locked line not counted');
	pg_assert_contains("'The books are locked up to {var:1}, so this line cannot be recorded. Set it aside, or ask whoever keeps the books to move the lock.'", $source, 'bank line lock sentence');

	// Record the suggested lines takes the screen's one-pass suggestions,
	// which leave locked lines out (test_erp_bank_statement_suggestions_one_line_per_invoice),
	// so they are skipped instead of counted failed.
	$bulk = substr($source, strpos($source, "if (\$action === 'record_suggested') {"), 1200);
	pg_assert_contains('$suggestions = erp_bank_statement_suggestions($lines);', $bulk, 'bulk step works the suggestions out once');
	pg_assert_true(strpos($bulk, 'erp_bank_statement_suggestions(') < strpos($bulk, 'erp_bank_line_record('), 'worked out before recording');
	pg_assert_contains("\$suggestion = \$suggestions[(int) \$line['id']] ?? array('account_id' => 0);", $rows, 'the rows show the same suggestions');
}

function test_erp_bank_statement_steps_line_without_a_rate()
{
	$source = erp_bank_statement_steps_source('erp_bank_statement.php');

	// The refusal says "enter the rate": the box stands in each form that
	// records a line, and what was typed reaches the posting.
	pg_assert_contains("erp_bank_line_needs_rate((string) \$statement['till_currency'], (string) \$line['doc_date'])", $source, 'only where no rate is recorded');
	pg_assert_same(3, preg_match_all('/ \. \$rate_box,/', $source), 'the suggested account, a chosen account, an expense');
	pg_assert_contains("'exchange_rate' => trim((string) (\$_POST['exchange_rate'] ?? '')),", $source, 'what was typed');

	$import = erp_bank_statement_steps_source('includes/erp/bank_import.php');
	$post = substr($import, strpos($import, 'function erp_bank_line_post('), 1800);
	pg_assert_true(strpos($post, 'erp_fx_rate_typed_ok($typed)') < strpos($post, 'erp_fx_rate_in($typed)'), 'checked before it is read');
}

<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The note the staff keep on an order (includes/fn/order_staff_note.php):
 * what a save comes to, its card on View Order, the staff's reads that carry
 * it, and that nothing a buyer reads does.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_staff_note.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/orders.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/storefront_account.php');

function test_order_staff_note_is_plain_text_cut_by_letters()
{
	pg_assert_same(str_repeat('ğ', 2000), pg_order_staff_note_text(str_repeat('ğ', 2100)));
	pg_assert_same("Called twice\nNo answer", pg_order_staff_note_text(" Called <b>twice</b>\r\nNo answer "));
	pg_assert_same('', pg_order_staff_note_text(array('x')));
	pg_assert_same(1000, mb_strlen(pg_order_note_text(str_repeat('a', 2100)), 'UTF-8'), 'the buyer\'s note keeps its own limit');
}

function test_order_staff_note_later_save_never_writes_over_unread_words()
{
	pg_assert_same('save', pg_order_staff_note_outcome('', 'First', ''));
	pg_assert_same('save', pg_order_staff_note_outcome("a\nb", 'c', "a\r\nb"), 'a browser sends its line breaks as CRLF');
	pg_assert_same('conflict', pg_order_staff_note_outcome('Theirs', 'Mine', ''));
	pg_assert_same('conflict', pg_order_staff_note_outcome('Theirs', '', 'Older'), 'removing it is a save too');
	pg_assert_same('same', pg_order_staff_note_outcome('Same', 'Same', 'Older'), 'both wrote the same words');
	pg_assert_same('save', pg_order_staff_note_outcome('Theirs', 'Mine'), 'nobody read one');

	$save = pg_test_function_source('pg_order_staff_note_save');
	pg_assert_contains("BINARY COALESCE(staff_note, '') = BINARY ?", $save, 'the write lands only on the note that was read');
	pg_assert_contains("pg_audit_record('update', 'orders'", $save);
	pg_assert_contains('pg_order_touch_sql()', $save);
}

function test_order_staff_note_card_empty_is_one_quiet_line()
{
	$card = pg_order_staff_note_card(5, '');

	pg_assert_contains('Add a note', $card);
	pg_assert_true(strpos($card, 'pg-kind-card') === false, 'no empty box');
	pg_assert_true(strpos($card, '<details class="pg-staff-note-edit">') !== false, 'folded');
	pg_assert_contains('pg-print-none', $card);
}

function test_order_staff_note_card_escapes_and_names_who_changed_it()
{
	$card = pg_order_staff_note_card(5, "<b>x</b>\ny", array('username' => 'a<i>b', 'at' => time() - 60));

	pg_assert_contains('&lt;b&gt;x&lt;/b&gt;<br', $card);
	pg_assert_contains('a&lt;i&gt;b', $card);
	pg_assert_true(strpos($card, '<b>x') === false);
	pg_assert_contains('pg-print-none', $card, 'on no paper');
	pg_assert_contains('form="staff_note_form"', $card);

	$refused = pg_order_staff_note_card(5, 'Theirs', null, array('typed' => 'Mine</textarea>', 'error' => 'E&'));
	pg_assert_contains('<details class="pg-staff-note-edit" open>', $refused);
	pg_assert_contains('Mine&lt;/textarea&gt;</textarea>', $refused, 'the typed words stay');
	pg_assert_contains('value="Theirs"', $refused, 'the next save is on the note shown now');
}

function test_order_staff_note_endpoint_asks_for_the_right_and_the_token()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_order_staff_note.php');
	$save = strpos($source, 'pg_order_staff_note_save(');

	foreach (array('validate_ecommerce_access($user)', 'validate_token_field()', "\$_SERVER['REQUEST_METHOD'] !== 'POST'") as $gate) {
		$at = strpos($source, $gate);
		pg_assert_true(($at !== false) && ($at < $save), $gate . ' stands before the write');
	}
}

function test_order_staff_note_reads_of_the_staff_carry_it()
{
	pg_assert_true(in_array('staff_note', api_order_state_columns(), true), 'the API reads it where the site has it');
	pg_assert_same('string?', api_order_schema()['staff_note']);
	pg_assert_contains('pg_order_staff_note_text(', pg_test_function_source('api_orders_update'));

	require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
	$limits = array();

	foreach (api_schema() as $route) {
		foreach ($route['params'] ?? array() as $param) {
			if ($param['name'] === 'staff_note') {
				$limits[$route['id']] = $param['max_length'];
			}
		}
	}

	pg_assert_same(array('orders.update' => PG_ORDER_STAFF_NOTE_MAX), $limits);

	$look = array('currency' => false, 'billing' => array(), 'staff_note' => true);
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_export.php');
	$headings = pg_order_export_order_headings($look);
	pg_assert_same('staff_note', end($headings), 'the last column');
	pg_assert_true(!in_array('staff_note', pg_order_export_order_headings(array('staff_note' => false) + $look), true));
}

function test_order_staff_note_is_in_no_storefront_answer()
{
	$presented = array('staff_note' => 'STAFF-WORDS', 'return_paid' => 'STAFF-WORDS', 'id' => 1, 'order_number' => '7', 'status' => 'complete', 'placed_at' => '', 'placed_at_unix' => 0, 'currency' => 'USD', 'totals' => array('total' => 5));
	$answer = api_storefront_order_list_present($presented, array('text' => '', 'stage' => ''));

	pg_assert_true(strpos(json_encode($answer), 'STAFF-WORDS') === false, 'the list');

	$one = pg_test_function_source('api_storefront_order_present') . pg_test_function_source('api_storefront_customer_order');
	pg_assert_true(strpos($one, 'staff_note') === false, 'one order');
	pg_assert_true(preg_match('/\$out\s*\+?=\s*(array_merge\()?\$order\b/', $one) === 0, 'its keys are named one by one');
}

// Whoever reads whole rows of orders can only show the note by naming it, so
// the files that name it are the ones of the staff.
function test_order_staff_note_is_named_only_by_what_the_staff_read()
{
	$staff = array(
		'edit_order_staff_note.php', 'get_help_url.php', 'view_order.php',
		'includes/api/resources/orders.php', 'includes/api/schema.php',
		'includes/fn/order_export.php', 'includes/fn/order_staff_note.php', 'includes/fn/output.php', 'includes/fn/privacy.php', 'includes/fn/privacy_ws_records.php',
		// Writes why the goods are exchanged on the order it makes.
		'includes/fn/return_exchange_press.php',
		'includes/migrations/2026.11.0.php',
		'includes/workspace/change_fields.php', 'includes/workspace/change_names.php', 'includes/fn/order_send_again_make.php', 'includes/workspace/changes.php', 'includes/workspace/claude.php', 'includes/workspace/quick_edit.php', 'includes/workspace/scheduled.php',
		// order_withdrawals.staff_note, the answer to a buyer's statement.
		'includes/api/resources/withdrawals.php', 'includes/fn/withdrawal_staff.php', 'includes/fn/withdrawal_told.php', 'includes/fn/withdrawals.php', 'view_withdrawal.php',
	);
	$found = array();
	$files = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
		new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS),
		function ($file) {
			// A template's own form fields may have the name.
			return !$file->isDir() || !in_array($file->getFilename(), array('assets', 'data', 'design_templates', 'node_modules', 'vendor'), true);
		}
	));

	foreach ($files as $file) {
		if (($file->getExtension() === 'php') && (strpos((string) file_get_contents($file->getPathname()), 'staff_note') !== false)) {
			$found[] = str_replace('\\', '/', substr($file->getPathname(), strlen(PG_FUNCTIONS_DIR) + 1));
		}
	}

	sort($found);
	sort($staff);
	pg_assert_same($staff, $found, 'a new reader of the note is one of the staff\'s, and is named here');
}

// The readers of a whole row that hand its columns on without naming them.
function test_order_staff_note_no_buyers_reader_walks_the_whole_row()
{
	$walks = '/foreach\s*\(\s*\$(order|order_row|row|payment_order|payment_row|paid_row|cancelled_order|cancelled_order_row)\s+as\b'
		. '|(json_encode|serialize|print_r|var_export|extract|array_keys)\(\s*\$(order|order_row|row|payment_order|payment_row|paid_row)\s*[,)]/';
	$readers = 0;

	$files = array_merge(glob(PG_FUNCTIONS_DIR . '/*.php'), glob(PG_FUNCTIONS_DIR . '/includes/{fn,erp,payments,templates}/*.php', GLOB_BRACE), glob(PG_FUNCTIONS_DIR . '/includes/api/{resources,outbound}/*.php', GLOB_BRACE));

	foreach ($files as $path) {
		$source = (string) file_get_contents($path);

		if (!preg_match('/SELECT\s+(orders\.|o\.)?\*[^;]{0,400}?FROM\s+orders\b/s', $source)) {
			continue;
		}

		$readers++;

		// A person's own export is asked for by the staff and holds every
		// free text kept about them.
		if (basename($path) !== 'privacy_export.php') {
			pg_assert_same(0, preg_match($walks, $source), basename($path) . ' names the columns it uses');
		}
	}

	pg_assert_true($readers > 40, $readers . ' readers were looked at');
}

// A new order starts without one: every INSERT names its columns, none this.
function test_order_staff_note_is_not_copied_to_another_order()
{
	foreach (array('order_history_reorder.php', 'includes/fn/ecommerce.php', 'includes/fn/form_payments.php', 'includes/fn/local_order.php', 'includes/fn/subscription_renewal.php', 'includes/api/outbound/orders.php') as $path) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $path);

		pg_assert_contains('INSERT INTO orders', $source, $path);
		pg_assert_same(0, preg_match('/INSERT INTO orders\b[^;]{0,60}SELECT\s+(orders\.)?\*/s', $source), $path);
		pg_assert_true(strpos($source, 'staff_note') === false, $path);
	}
}

// A run's messages may reach the buyer, and a customer may read along in a
// channel: no flow reads the note, and such a channel does not hear of it.
function test_order_staff_note_is_in_no_flow_and_unnamed_before_a_customer()
{
	pg_assert_contains("!in_array(\$field[3] ?? '', array('staff_note'), true)", pg_test_function_source('ws_scheduled_record_types'));

	pg_assert_contains("array('staff_note' => true)", pg_test_function_source('ws_scheduled_change_fields'), 'nor writes over it');
	pg_assert_contains('ws_scheduled_change_fields($allowed)', pg_test_function_source('ws_scheduled_action_input'), 'as the step\'s input asks');

	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_names.php');

	pg_assert_same('', ws_change_decision_says('order', 'staff_note', 'update', false), 'a reader outside the team');
	pg_assert_same('label', ws_change_decision_says('order', 'notes', 'update', false));
	pg_assert_same('value', ws_change_decision_says('order', 'staff_note', 'update', true), 'the staff alone');
}

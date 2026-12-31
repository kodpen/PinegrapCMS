<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a make entered or undone on an assistant's proposal
 * (includes/workspace/change_erp_make.php): what it reads, what its card
 * shows, that a person is always asked, and that its rules are the ERP's.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once dirname(__DIR__) . '/pinegrap/includes/erp/bootstrap.php';
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function workspace_change_erp_make_kind()
{
	static $kinds = null;

	if ($kinds === null) {
		$kinds = (array) json_decode((string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/change_kinds_all.php') . ' 2>&1'), true);
	}

	return (array) ($kinds['erp_make'] ?? array());
}

// The process that prints the kinds has not loaded the ERP, as a Workspace
// request has not: a kind that waited for its functions left every card out.
function test_workspace_change_erp_make_is_a_kind_before_the_erp_is_loaded()
{
	$kind = workspace_change_erp_make_kind();

	pg_assert_same(array('create', 'update'), $kind['actions'] ?? null);
	pg_assert_contains('$most = ' . ERP_MAKE_MAX_LINES . ';', pg_test_function_source('ws_erp_make_kinds'), 'the most lines a make carries');
}

// An undo is asked on a record without a tag: its card, its decision and the
// API's record name say which make it is.
function test_workspace_change_erp_make_has_a_name()
{
	$called = lang(array('string' => 'Make {var:1}', 'vars' => 12));

	pg_assert_same($called, ws_change_record_name('erp_make', array('id' => 12), array('names' => array())));
	pg_assert_same(lang('Undone'), ws_erp_make_show('status', 'cancelled'), 'the word of the make\'s own screen');
	pg_assert_same('', ws_change_record_name('erp_make', array(), array('names' => array())), 'one not entered yet has none');
	pg_assert_contains("ws_change_allowed(\$viewer, 'erp_make', \$id) ? ws_change_record_name('erp_make'", pg_test_function_source('ws_change_reader_name'));
}

// The press writes its decision before anything has loaded the file of the
// stored words: the undo was saved and its card left without an answer.
function test_workspace_change_erp_make_status_loads_its_words()
{
	$root = dirname(__DIR__) . '/pinegrap';
	$script = 'define(\'PG_FUNCTIONS_DIR\', ' . var_export($root, true) . '); define(\'PG_WORKSPACE_ENTRY\', true);'
		. ' function lang($text) { return is_array($text) ? $text[\'string\'] : $text; }'
		. ' require ' . var_export($root . '/includes/workspace/change_erp_make.php', true) . ';'
		. ' echo ws_erp_make_show(\'status\', \'cancelled\');';

	pg_assert_same('Undone', trim((string) shell_exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($script) . ' 2>&1')));
}

function test_workspace_change_erp_make_reads_a_line()
{
	$one = function ($line) {
		return array_values(ws_erp_make_lines(array($line))[0]);
	};

	pg_assert_same(array(88, '3'), $one('88 x 3'));
	pg_assert_same(array(88, '1.5'), $one('#88 × 1,5'), 'a part of a unit, with a comma too');
	pg_assert_same(array(88, '1'), $one('88'), 'one when no quantity is said');
	pg_assert_same(array(0, '?'), $one('3 kg flour'), 'no product: refused, not guessed');
	pg_assert_same(array(0, '?'), $one('88 x -3'));
	pg_assert_same(array(), ws_erp_make_lines(array()));
}

// Two equal lines were merged into one: 48 boxes were used and 24 left the stock.
function test_workspace_change_erp_make_keeps_a_line_named_twice_to_refuse_it()
{
	$field = array('lines', array(200, 40), 'What went in', '', 'each');

	pg_assert_same(array('79 x 24', '79 x 24'), ws_change_value($field, array('79 x 24', '79 x 24')), 'erp_make_check() refuses the second one');
	pg_assert_same(array('79 x 24', '80 x 1'), ws_change_value($field, "79 x 24, 80 x 1\n"));
	pg_assert_same(array('a'), ws_change_value(array('lines', array(5, 10), 'Choices', ''), array('a', 'a')), 'a list of choices holds each once');

	foreach (array('What went in', 'What came out') as $side) {
		pg_assert_contains("lang('" . $side . "'), '', 'each')", pg_test_function_source('ws_erp_make_kinds'));
	}
}

// "76 x 1,5" in one text was read as one of 76 and one of product 5.
function test_workspace_change_erp_make_reads_a_decimal_comma_in_one_text()
{
	$field = array('lines', array(200, 40), 'What went in', '', 'each');
	$read = function ($text) use ($field) {
		return array_map('array_values', ws_erp_make_lines(ws_change_value($field, $text)));
	};

	pg_assert_same(array(array(76, '1.5')), $read('76 x 1,5'));
	pg_assert_same(array(array(76, '1.5'), array(79, '2')), $read('76 x 1,5, 79 x 2'));
	pg_assert_same(array(array(76, '3'), array(79, '2')), $read("76 x 3,\n79 x 2"));
	pg_assert_same(array(array(0, '?')), $read('76 x 3,79 x 2'), 'refused, not guessed');
}

function test_workspace_change_erp_make_input_is_the_erps()
{
	pg_assert_same(array(
		'make_date' => '2026-11-17', 'share_by' => 'weight', 'note' => 'Batch 7',
		'out' => array(array('product_id' => 88, 'quantity' => '3')),
		'in' => array(array('product_id' => 91, 'quantity' => '10')),
	), ws_erp_make_input(array('used' => array('88 x 3'), 'made' => array('91 x 10'), 'make_date' => '2026-11-17', 'share_by' => 'weight', 'note' => 'Batch 7')));
}

function test_workspace_change_erp_make_a_saved_one_is_only_undone()
{
	$make = array('id' => 12, 'status' => 'done', 'make_date' => '2026-11-17');

	pg_assert_contains('note', ws_erp_make_refusal('update', $make, array('note' => 'x')), 'nothing else of it is changed');
	pg_assert_contains('status', ws_erp_make_refusal('create', null, array('status' => 'cancelled')));
	pg_assert_same(lang('A saved make is not changed: undo it, then enter it again.'), ws_erp_make_refusal('update', $make, array('cancel_reason' => 'x')));
	pg_assert_same(lang('That make has already been undone.'), ws_erp_make_refusal('update', array('status' => 'cancelled') + $make, array('status' => 'cancelled', 'cancel_reason' => 'x')));
	// A status the record already holds is dropped from the change before it comes here.
	pg_assert_same(lang('That make has already been undone.'), ws_erp_make_refusal('update', array('status' => 'cancelled') + $make, array('cancel_reason' => 'x')));
	pg_assert_same(lang('The make could not be found.'), ws_erp_make_refusal('update', null, array('status' => 'cancelled', 'cancel_reason' => 'x')));
	pg_assert_same(lang('Invalid request.'), ws_erp_make_refusal('delete', $make, array()));
}

function test_workspace_change_erp_make_card_names_the_products()
{
	$text = ws_erp_make_lines_text(ws_erp_make_lines(array('88 x 1.5', '91 x 10')), array(88 => array('name' => 'Green coffee')));

	pg_assert_contains('Green coffee (#88) × ' . erp_quantity_text(1.5), $text);
	pg_assert_contains(lang('Deleted product') . ' (#91) × 10', $text);
	pg_assert_same(null, ws_erp_make_show('note', 'x'), 'the other fields show themselves');
}

function test_workspace_change_erp_make_always_asks()
{
	$kind = workspace_change_erp_make_kind();

	pg_assert_same(array('create', 'update'), $kind['actions'] ?? null, 'offered on a site with the ERP');
	pg_assert_true(in_array('erp_make', ws_change_tier3_types(), true));
	pg_assert_same('asks', ws_talk_leave_kinds()['erp_make'] ?? '');
	pg_assert_true(ws_change_no_way_back(array('record_type' => 'erp_make', 'action' => 'update', 'fields' => json_encode(array(array('name' => 'status', 'from' => 'done', 'to' => 'cancelled')))), array('erp_make' => $kind)), 'an undo is not taken back');
	pg_assert_true(in_array('erp_make', ws_change_erp_types(), true), 'the read-only right of the ERP is refused it');
}

// The form of a new make names them before the press; the card said nothing.
function test_workspace_change_erp_make_card_names_the_products_without_a_cost()
{
	$sentence = lang('What went in leaves the stock and what came out enters it with its cost. A saved make is not changed: undo it, then enter it again.');

	pg_assert_same($sentence, ws_erp_make_create_warning(array()));

	$text = ws_erp_make_create_warning(array('Paper', 'Ribbon'));
	pg_assert_contains(lang(array('string' => 'No cost is known for {var:1}: it counts as 0 here.', 'vars' => 'Paper, Ribbon')), $text);
	pg_assert_contains($sentence, $text);
	pg_assert_contains('ws_erp_make_create_warning(', pg_test_function_source('ws_erp_make_warning'));
}

// Its screen names the pieces the stock no longer held; the press on a card
// said nothing, and the make entered again put them in twice.
function test_workspace_change_erp_make_tells_what_the_stock_gave()
{
	$short = array(82 => array('name' => 'Soap & co', 'asked' => 24, 'taken' => 4));
	$said = ws_erp_make_plain(erp_stock_shortage_texts($short, '', 'erp_stock_counts.php', 'make_undone'));

	pg_assert_same(2, count($said));
	pg_assert_contains('Soap & co', $said[0], 'plain text');
	pg_assert_contains(lang('Stock counts'), $said[1]);
	pg_assert_false(strpos(implode('', $said), '<'), 'no markup');

	$source = pg_test_function_source('ws_change_write_erp_make');
	pg_assert_contains('$short = ws_erp_make_plain(erp_stock_shortage_texts(', $source);
	pg_assert_contains("array('erp_make' => \$id, 'product' => 0)", $source, 'the pieces by the rights of the make and the products');
	pg_assert_contains("array(array('order' => 0, 'product' => 0), erp_stock_waiting_notices())", $source, 'the orders that waited by theirs');
}

// Each write is the ERP's own function, and no table is written here.
function test_workspace_change_erp_make_writes_through_the_erp()
{
	$source = pg_test_function_source('ws_change_write_erp_make');

	pg_assert_contains('erp_make_save(', $source);
	pg_assert_contains('erp_make_undo(', $source);
	pg_assert_false((bool) preg_match('/\bdb\w*\(/', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/change_erp_make.php')), 'no query of its own');
}

<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for which records an assistant's bulk change reaches and for a field
 * emptied on many (includes/workspace/bulk_reach.php): the ids of a cut search
 * are never taken for all that match, and an empty value that was asked for is
 * written. The records are rows in memory (helpers/bulk_reach_run.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function pg_test_bulk_reach_ran()
{
	static $out = null;

	if ($out === null) {
		$said = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/bulk_reach_run.php') . ' 2>&1');
		$out = json_decode($said, true);
		pg_assert_true(is_array($out), 'the helper answers: ' . substr($said, 0, 400));
	}

	return (array) $out;
}

function test_bulk_reach_cut_page()
{
	$pages = pg_test_bulk_reach_ran()['pages'];

	// The ids given back => what the refusal says.
	foreach (array(
		'search'  => array('30 records match', 'scope search with search "example.com" reaches them all'),
		'counted' => array('30 records match', 'scope search with search "example.com"'),
		'no word' => array('30 records match', 'scope all reaches every one'),
		'phone'   => array('more may match', 'no scope holds that condition'),
		'filter'  => array('112 records match', 'no scope holds that condition'),
		'task'    => array('more may match', 'filter in place of ids'),
	) as $case => $parts) {
		foreach (array_merge($parts, array('These 10 ids', 'says first, before what is proposed', 'only_these true')) as $part) {
			pg_assert_contains($part, $pages[$case]['error'], $case);
		}
	}

	pg_assert_same(array('error' => '', 'of' => 30), $pages['only these'], 'the person meant these ten: proposed, with how many match');

	foreach (array('nine', 'other kind', 'by search', 'whole', 'just ten', 'nothing') as $case) {
		pg_assert_same(array('error' => '', 'of' => 0), $pages[$case], $case . ': nothing the site knows of, nothing refused');
	}
}

function test_bulk_reach_card_names_how_many_match()
{
	$ran = pg_test_bulk_reach_ran();

	pg_assert_contains('only 10 of the 30 that match', $ran['card']);
	pg_assert_contains('the records listed', $ran['app'], 'an application\'s own figure is not taken');
	pg_assert_contains('whose name, company or e-mail address holds', $ran['contacts']['summary']);
	pg_assert_same('contact: first_name, company, email; product: name; offer: code', $ran['looks in'], 'where scope search looks, by kind');
}

function test_bulk_reach_empties_a_field()
{
	$ran = pg_test_bulk_reach_ran();
	$contacts = $ran['contacts'];

	pg_assert_same(array(30, 0, 0, 0, '(empty)', ''), array($contacts['done'], $contacts['skipped'], $contacts['failed'], $contacts['left'], $contacts['to'], $contacts['outcome']), 'every slice writes what the card showed');
	pg_assert_same(array('applied', 0, 30, 'nothing was changed'), array($ran['again']['status'], $ran['again']['done'], $ran['again']['skipped'], $ran['again']['outcome']), 'a second time there is nothing to change');
	pg_assert_same('|Bolt|Acme', $ran['values']['brands'], 'one emptied, one written, one left alone');
	pg_assert_same(array(0, 3, 3), array($ran['generate']['done'], $ran['generate']['skipped'], $ran['generate']['left']), 'a text the model left empty is not written');

	// Said before it is applied, counted off the records.
	pg_assert_contains('empties 30 filled fields,', $contacts['empties']);
	pg_assert_same(array('', ''), array($ran['again']['empties'], $ran['generate']['empties']));
	pg_assert_contains('empties 1 filled field', $ran['values']['empties']);

	foreach (array('product.keywords', 'offer.description', 'offer.end_date') as $field) {
		pg_assert_same(3, $ran['empty'][$field]['done'] ?? null, $field);
		pg_assert_contains('empties 3 filled fields, and that cannot be undone', $ran['empty'][$field]['empties'] ?? '', $field);
	}
}

function test_bulk_reach_refuses_to_empty()
{
	$ran = pg_test_bulk_reach_ran();

	foreach (array('product.name' => 'name is required', 'product.price' => 'price does not have', 'offer.code' => 'code is required', 'offer.start_date' => 'needs a start date') as $field => $why) {
		pg_assert_contains($why, $ran['empty'][$field]['refused'] ?? '', $field . ' is refused at the proposal');
	}

	pg_assert_contains('is required', $ran['values required']['refused'] ?? '');
	pg_assert_contains('A contact needs', $ran['bare']['refused'] ?? '', 'contacts with nothing but their address');
	pg_assert_same(array(28, 2, '2 could not be changed'), array($ran['identity']['done'], $ran['identity']['failed'], $ran['identity']['outcome']), 'the ones with a name lose it, the two others keep it');

	// A value left out is a slip, for records and for tasks.
	pg_assert_contains('an empty text empties the field', $ran['no value']['refused'] ?? '');
	pg_assert_contains('an empty text empties the field', $ran['task'][0]['error']);
	pg_assert_same(array(array('id' => 4, 'fields' => array('due_date' => ''))), $ran['task'][1]['rows']);
}

function test_bulk_reach_named_records_are_never_all()
{
	$ran = pg_test_bulk_reach_ran();

	foreach ($ran['scope'] as $name => $answers) {
		foreach ($answers as $at => $answer) {
			pg_assert_contains('names some records', (string) $answer, $name . ' (' . $at . '): refused, never every product');
		}
	}

	pg_assert_contains('scope is one of all, group, search, ids', (string) $ran['scope kept'][0], 'a scope there is not');
	pg_assert_same(array(1, 3, 3, 1), array_slice($ran['scope kept'], 1), 'a scope with its records, all with nothing named, none said, and values by id');
}

function test_bulk_reach_outcome_of_new_records()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bulk_reach.php');

	pg_assert_same('', ws_bulk_outcome(array('done' => 3, 'failed' => 0), true));
	pg_assert_same('nothing was made', ws_bulk_outcome(array('done' => 0, 'failed' => 0), true));
	pg_assert_same('2 could not be made', ws_bulk_outcome(array('done' => 1, 'failed' => 2), true));
}

function test_bulk_reach_is_asked_where_the_assistant_works()
{
	$ai = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');

	pg_assert_contains("ws_bulk_page_seen(\$state, (array) \$call['args'], \$result);", $ai, 'a search is kept as the model is told it');
	pg_assert_contains("(\$key === 'value') && in_array(\$args['operation'] ?? '', array('', 'set'), true)", $ai, 'an empty value reaches the check');
	pg_assert_contains("'only_these'", $ai);
	pg_assert_contains('change.bulk.progress.outcome', (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace.js'));
}

// The tasks of a department are counted, not the tasks looked through.
function test_bulk_reach_filter_by_department()
{
	$ran = pg_test_bulk_reach_ran();

	pg_assert_same(array('error' => '', 'ids' => range(611, 620)), $ran['department'], 'found behind another department\'s many tasks');
	pg_assert_same('No record matches. Say so in the answer instead of proposing it.', $ran['no department']['error']);
	pg_assert_true($ran['whole department'] > 200, 'more than one card takes is still seen as more');
}

// What came to match after the card was made.
function test_bulk_reach_more_match_at_apply()
{
	$late = pg_test_bulk_reach_ran()['late'];

	pg_assert_same(array('matched' => 30, 'ok' => true, 'error' => ''), $late['update'], 'an update takes what it reaches now');
	pg_assert_false($late['update over']['ok'], 'over the limit is refused, not cut to the first thousand');
	pg_assert_contains('This reaches 1030 records', $late['update over']['error']);
	pg_assert_false($late['delete']['ok'], 'nobody agreed to delete the new ones');
	pg_assert_contains('32 records match now; the card said ' . $late['delete']['matched'], $late['delete']['error']);
	pg_assert_true($late['delete less']['ok'], 'fewer than were agreed to');
}

// What a person wrote after the proposal is not written over by a value the
// assistant gave for that record.
function test_bulk_values_leave_what_changed_since()
{
	$ran = pg_test_bulk_reach_ran()['between'];

	pg_assert_same('X|Y|Z', $ran['untouched']['brands'], 'another field changed: written');
	pg_assert_same('X|Mine|Z', $ran['written']['brands'], 'what was written since stands');
	pg_assert_same(array(2, 1, 0, 3), array($ran['written']['done'], $ran['written']['skipped'], $ran['written']['failed'], $ran['written']['total']));
	pg_assert_contains('#2', implode(' ', $ran['written']['errors']), 'the record is named');
	pg_assert_same(array(2, 1, array()), array($ran['same']['done'], $ran['same']['skipped'], $ran['same']['errors']), 'it holds the value already: nothing to say');
}

// A record the card named that is gone by Apply is counted and said.
function test_bulk_named_records_gone_are_counted()
{
	$ran = pg_test_bulk_reach_ran()['between'];

	foreach (array('gone' => array(2, 1), 'ids gone' => array(1, 2), 'filled' => array(2, 1)) as $case => $counts) {
		pg_assert_same(array_merge($counts, array(0, 3)), array($ran[$case]['done'], $ran[$case]['skipped'], $ran[$case]['failed'], $ran[$case]['total']), $case);
		pg_assert_contains((string) $counts[1], implode(' ', $ran[$case]['errors']), $case . ': said');
	}

	pg_assert_same(array(true, 0, 2, 2), array($ran['all gone']['ok'], $ran['all gone']['done'], $ran['all gone']['skipped'], $ran['all gone']['total']), 'none is left');
	pg_assert_same(array(2, 0, 2, array()), array($ran['every one']['done'], $ran['every one']['skipped'], $ran['every one']['total'], $ran['every one']['errors']), 'a card for every record names none');
}

// A step runs in a request of its own, with nothing of Apply's loaded.
function test_bulk_step_loads_what_it_calls()
{
	$step = (string) preg_replace('/^.*?(function ws_bulk_step\(.*?^\}).*$/ms', '$1', str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/bulk.php')));
	pg_assert_true(strpos($step, '/bulk_reach.php') < strpos($step, 'ws_bulk_was_mark('), 'loaded before it is called');
	pg_assert_contains('/bulk_reach.php', $step);
}

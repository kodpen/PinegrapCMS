<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for data_rows.php's read side (includes/fn/data_site.php): the
 * token start hands out and what it is bound to, who is refused and how,
 * the columns a site page reads, the query a list or mine asks for, the
 * rows each gives, the limits, and the order of the endpoint's checks.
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

const DATA_ROWS_TEST_KEY = 'a-site-key-of-the-test';
const DATA_ROWS_TEST_NOW = 1800000000;

function data_rows_test_binding()
{
	return pg_data_rows_binding_for(0, '', str_repeat('ab', 32));
}

function data_rows_test_table($levels = array())
{
	return array_merge(array(
		'id' => '4',
		'site_view' => '0',
		'site_add' => '0',
		'site_update' => '0',
		'site_delete' => '0',
		'site_rules' => null,
	), $levels);
}

function data_rows_test_columns()
{
	return array(
		'1' => array('id' => 1, 'name' => 'Name', 'type' => 'text', 'options' => array()),
		'2' => array('id' => 2, 'name' => 'Score', 'type' => 'number', 'options' => array()),
		'3' => array('id' => 3, 'name' => 'E-mail', 'type' => 'text', 'options' => array()),
		'4' => array('id' => 4, 'name' => 'Owner', 'type' => 'person', 'options' => array()),
	);
}

function data_rows_test_rows($count = 3)
{
	$rows = array();

	for ($i = 1; $i <= $count; $i++) {
		$rows[] = array(
			'id' => 100 + $i,
			'revision' => $i,
			'created_by' => ($i % 2) ? 7 : 0,
			'cells' => array('1' => 'Player ' . $i, '2' => $i * 10, '3' => 'p' . $i . '@example.com', '4' => 9),
		);
	}

	return $rows;
}

function data_rows_test_asked($request = array(), $open = null)
{
	$open = ($open === null) ? pg_data_rows_open_columns(data_rows_test_columns(), array('columns' => array(1, 2))) : $open;

	return pg_data_rows_query($request, $open);
}

function test_data_rows_a_token_holds_for_its_table_account_and_binding()
{
	$token = pg_data_rows_token_make(4, 7, DATA_ROWS_TEST_NOW, data_rows_test_binding(), DATA_ROWS_TEST_KEY);

	pg_assert_true((bool) preg_match('/^4\.7\.1800000000\.[0-9a-f]{64}$/', $token), 'table.user.issued.signature');
	pg_assert_same(DATA_ROWS_TEST_NOW, pg_data_rows_token_issued($token, 4, 7, data_rows_test_binding(), DATA_ROWS_TEST_KEY, DATA_ROWS_TEST_NOW + 60));
	pg_assert_same(DATA_ROWS_TEST_NOW, pg_data_rows_token_issued($token, '4', '7', data_rows_test_binding(), DATA_ROWS_TEST_KEY, DATA_ROWS_TEST_NOW), 'ids as read from the database');

	$expected = hash_hmac('sha256', 'data:4.7.1800000000:' . data_rows_test_binding(), DATA_ROWS_TEST_KEY);
	pg_assert_same('4.7.1800000000.' . $expected, $token, 'the plan\'s signature');
}

function test_data_rows_a_token_of_another_table_account_session_or_site_is_refused()
{
	$token = pg_data_rows_token_make(4, 7, DATA_ROWS_TEST_NOW, data_rows_test_binding(), DATA_ROWS_TEST_KEY);
	$now = DATA_ROWS_TEST_NOW + 10;

	pg_assert_same(0, pg_data_rows_token_issued($token, 5, 7, data_rows_test_binding(), DATA_ROWS_TEST_KEY, $now), 'another table');
	pg_assert_same(0, pg_data_rows_token_issued($token, 4, 8, data_rows_test_binding(), DATA_ROWS_TEST_KEY, $now), 'another account');
	pg_assert_same(0, pg_data_rows_token_issued($token, 4, 0, data_rows_test_binding(), DATA_ROWS_TEST_KEY, $now), 'signed out since');
	pg_assert_same(0, pg_data_rows_token_issued($token, 4, 7, pg_data_rows_binding_for(0, '', str_repeat('cd', 32)), DATA_ROWS_TEST_KEY, $now), 'another browser');
	pg_assert_same(0, pg_data_rows_token_issued($token, 4, 7, pg_data_rows_binding_for(7, 'session-a', ''), DATA_ROWS_TEST_KEY, $now), 'a member session');
	pg_assert_same(0, pg_data_rows_token_issued($token, 4, 7, data_rows_test_binding(), 'another-site-key', $now), 'another site');
	pg_assert_same(0, pg_data_rows_token_issued($token, 4, 7, '', DATA_ROWS_TEST_KEY, $now), 'no binding');
	pg_assert_same(0, pg_data_rows_token_issued($token, 4, 7, data_rows_test_binding(), '', $now), 'no key');

	$member = pg_data_rows_token_make(4, 7, DATA_ROWS_TEST_NOW, pg_data_rows_binding_for(7, 'session-a', ''), DATA_ROWS_TEST_KEY);
	pg_assert_same(DATA_ROWS_TEST_NOW, pg_data_rows_token_issued($member, 4, 7, pg_data_rows_binding_for(7, 'session-a', ''), DATA_ROWS_TEST_KEY, $now), 'its session');
	pg_assert_same(0, pg_data_rows_token_issued($member, 4, 7, pg_data_rows_binding_for(7, 'session-b', ''), DATA_ROWS_TEST_KEY, $now), 'another session');
}

function test_data_rows_a_changed_or_malformed_token_is_refused()
{
	$token = pg_data_rows_token_make(4, 7, DATA_ROWS_TEST_NOW, data_rows_test_binding(), DATA_ROWS_TEST_KEY);
	$parts = explode('.', $token);
	$now = DATA_ROWS_TEST_NOW + 10;

	$moved = implode('.', array('5', $parts[1], $parts[2], $parts[3]));
	pg_assert_same(0, pg_data_rows_token_issued($moved, 5, 7, data_rows_test_binding(), DATA_ROWS_TEST_KEY, $now), 'its table changed');

	$later = implode('.', array($parts[0], $parts[1], (string) ($now - 5), $parts[3]));
	pg_assert_same(0, pg_data_rows_token_issued($later, 4, 7, data_rows_test_binding(), DATA_ROWS_TEST_KEY, $now), 'its time changed');

	$flipped = substr($token, 0, -1) . ((substr($token, -1) === '0') ? '1' : '0');
	pg_assert_same(0, pg_data_rows_token_issued($flipped, 4, 7, data_rows_test_binding(), DATA_ROWS_TEST_KEY, $now), 'its signature changed');

	foreach (array(null, 7, array($token), '', ' ' . $token, $token . "\n", strtoupper($token), '04.7.1800000000.' . $parts[3], '4.07.1800000000.' . $parts[3]) as $bad) {
		pg_assert_same(0, pg_data_rows_token_issued($bad, 4, 7, data_rows_test_binding(), DATA_ROWS_TEST_KEY, $now), 'malformed: ' . var_export($bad, true));
	}
}

function test_data_rows_a_token_is_good_for_two_hours()
{
	$token = pg_data_rows_token_make(4, 0, DATA_ROWS_TEST_NOW, data_rows_test_binding(), DATA_ROWS_TEST_KEY);

	pg_assert_same(7200, PG_DATA_ROWS_TOKEN_TTL);
	pg_assert_same(DATA_ROWS_TEST_NOW, pg_data_rows_token_issued($token, 4, 0, data_rows_test_binding(), DATA_ROWS_TEST_KEY, DATA_ROWS_TEST_NOW + 7199), 'a second before');
	pg_assert_same(0, pg_data_rows_token_issued($token, 4, 0, data_rows_test_binding(), DATA_ROWS_TEST_KEY, DATA_ROWS_TEST_NOW + 7200), 'two hours on');
	pg_assert_same(0, pg_data_rows_token_issued($token, 4, 0, data_rows_test_binding(), DATA_ROWS_TEST_KEY, DATA_ROWS_TEST_NOW - 1), 'issued in the future');
}

function test_data_rows_no_token_without_a_binding_or_a_key()
{
	pg_assert_same('', pg_data_rows_token_make(4, 0, DATA_ROWS_TEST_NOW, '', DATA_ROWS_TEST_KEY));
	pg_assert_same('', pg_data_rows_token_make(4, 0, DATA_ROWS_TEST_NOW, data_rows_test_binding(), ''));
	pg_assert_same('', pg_data_rows_token_make(0, 0, DATA_ROWS_TEST_NOW, data_rows_test_binding(), DATA_ROWS_TEST_KEY));
	pg_assert_same('', pg_data_rows_token_make('4.5', 0, DATA_ROWS_TEST_NOW, data_rows_test_binding(), DATA_ROWS_TEST_KEY));
}

function test_data_rows_the_binding_is_the_session_or_the_visitor_cookie()
{
	pg_assert_same('member:abc', pg_data_rows_binding_for(7, 'abc', str_repeat('ab', 32)), 'a member: the session, never the cookie');
	pg_assert_same('', pg_data_rows_binding_for(7, '', str_repeat('ab', 32)), 'a member without a session');
	pg_assert_same('visitor:' . str_repeat('ab', 32), pg_data_rows_binding_for(0, 'abc', str_repeat('ab', 32)), 'signed out: the cookie');
	pg_assert_same('', pg_data_rows_binding_for(0, 'abc', ''), 'signed out without a cookie');

	foreach (array(str_repeat('AB', 32), str_repeat('ab', 31), str_repeat('zz', 32), array('x'), 5) as $bad) {
		pg_assert_false(pg_data_rows_cookie_valid($bad), 'cookie ' . var_export($bad, true));
		pg_assert_same('', pg_data_rows_binding_for(0, '', $bad));
	}
}

function test_data_rows_refusals_say_sign_in_only_where_signing_in_helps()
{
	$closed = data_rows_test_table();
	pg_assert_same('closed', pg_data_rows_refusal($closed, array('view'), 0, array()));
	pg_assert_same('closed', pg_data_rows_refusal($closed, array('view'), 7, array()));

	$members = data_rows_test_table(array('site_view' => '2'));
	pg_assert_same('sign_in', pg_data_rows_refusal($members, array('view'), 0, array()));
	pg_assert_same('', pg_data_rows_refusal($members, array('view'), 7, array()));

	$named = data_rows_test_table(array('site_view' => '1'));
	pg_assert_same('sign_in', pg_data_rows_refusal($named, array('view'), 0, array('view' => array(7))));
	pg_assert_same('closed', pg_data_rows_refusal($named, array('view'), 8, array('view' => array(7))), 'a member not named');
	pg_assert_same('', pg_data_rows_refusal($named, array('view'), 7, array('view' => array(7))));
	pg_assert_same('closed', pg_data_rows_refusal($named, array('view'), 7, array('add' => array(7))), 'named for another action');

	$adds = data_rows_test_table(array('site_add' => '3'));
	pg_assert_same('closed', pg_data_rows_refusal($adds, array('view'), 0, array()), 'adding is no viewing');
	pg_assert_same('', pg_data_rows_refusal($adds, array('view', 'add', 'update', 'delete'), 0, array()), 'start: any action');

	$everyone_update = data_rows_test_table(array('site_update' => '3'));
	pg_assert_same('closed', pg_data_rows_refusal($everyone_update, array('update'), 0, array()), 'everyone on update reads as nobody');
}

function test_data_rows_only_the_rules_plain_columns_are_open()
{
	$open = pg_data_rows_open_columns(data_rows_test_columns(), pg_data_site_rules_read('{"columns":[2,1,4,99]}'));

	pg_assert_same(array(1, 2), array_keys($open), 'in the table\'s order; a person and a missing column stay closed');
	pg_assert_same(array(), pg_data_rows_open_columns(data_rows_test_columns(), pg_data_site_rules_read(null)), 'no rules, nothing open');
	pg_assert_same(array(array('id' => 1, 'name' => 'Name', 'type' => 'text'), array('id' => 2, 'name' => 'Score', 'type' => 'number')),
		pg_data_rows_columns_out($open));
}

function test_data_rows_a_list_gives_only_the_open_cells()
{
	$open = pg_data_rows_open_columns(data_rows_test_columns(), array('columns' => array(1, 2)));
	$page = pg_data_rows_page(data_rows_test_rows(), $open, data_rows_test_asked(), false);
	$json = json_encode($page);

	pg_assert_same(3, count($page['rows']));
	pg_assert_same(array('1' => 'Player 1', '2' => 10), (array) $page['rows'][0]);
	pg_assert_same(null, $page['next']);
	pg_assert_false(strpos($json, 'example.com') !== false, 'a closed text column is not sent');
	pg_assert_false(strpos($json, '"101"') !== false || strpos($json, ':101') !== false, 'a list sends no row id');
	pg_assert_same('{"rows":[{"1":"Player 1","2":10}],"next":null}', json_encode(pg_data_rows_page(data_rows_test_rows(1), $open, data_rows_test_asked(), false)), 'cells as an object');
}

function test_data_rows_a_list_is_paged_by_100()
{
	$open = pg_data_rows_open_columns(data_rows_test_columns(), array('columns' => array(1, 2)));
	$first = pg_data_rows_page(data_rows_test_rows(250), $open, data_rows_test_asked(), false);
	$last = pg_data_rows_page(data_rows_test_rows(250), $open, data_rows_test_asked(array('from' => 200)), false);

	pg_assert_same(100, PG_DATA_ROWS_PAGE);
	pg_assert_same(100, count($first['rows']));
	pg_assert_same(100, $first['next']);
	pg_assert_same(50, count($last['rows']));
	pg_assert_same(null, $last['next']);
}

function test_data_rows_conditions_and_a_sort_on_open_columns()
{
	$open = pg_data_rows_open_columns(data_rows_test_columns(), array('columns' => array(1, 2)));
	$asked = data_rows_test_asked(array('where' => array(array('column' => 2, 'op' => 'gte', 'value' => '20')), 'sort' => 2, 'dir' => 'desc'));

	pg_assert_false(isset($asked['error']), 'accepted');

	$page = pg_data_rows_page(data_rows_test_rows(), $open, $asked, false);
	// Read through JSON, as the page gets it: before PHP 7.2 a numeric
	// property of a cast object cannot be read back.
	pg_assert_same(array(30, 20), array_column(json_decode(json_encode($page['rows']), true), '2'));
}

function test_data_rows_a_condition_or_sort_on_a_closed_column_is_refused_naming_it()
{
	$on_closed = data_rows_test_asked(array('where' => array(array('column' => 3, 'op' => 'contains', 'value' => '@'))));
	pg_assert_same('invalid', $on_closed['error'] ?? '', 'a closed text column cannot be searched');
	pg_assert_same(3, $on_closed['column'] ?? 0);

	$on_missing = data_rows_test_asked(array('where' => array(array('column' => 99, 'op' => 'empty'))));
	pg_assert_same(99, $on_missing['column'] ?? 0, 'a column the table lacks reads as a closed one');

	$sorted = data_rows_test_asked(array('sort' => 3));
	pg_assert_same('invalid', $sorted['error'] ?? '', 'sorting by a closed column would order rows by its values');
	pg_assert_same(3, $sorted['column'] ?? 0);
}

function test_data_rows_a_query_that_cannot_be_read_is_refused()
{
	$cases = array(
		'where not a list' => array('where' => 'x'),
		'too many conditions' => array('where' => array_fill(0, 11, array('column' => 1, 'op' => 'empty'))),
		'no comparison' => array('where' => array(array('column' => 1, 'op' => 'nope', 'value' => 'a'))),
		'a number that is none' => array('where' => array(array('column' => 2, 'op' => 'gt', 'value' => 'a lot'))),
		'join not text' => array('join' => array('any')),
		'from below zero' => array('from' => -1),
		'from as a fraction' => array('from' => '1.5'),
		'from past the ceiling' => array('from' => 5001),
		'sort as a fraction' => array('sort' => '1.0'),
	);

	foreach ($cases as $what => $request) {
		$asked = data_rows_test_asked($request);
		pg_assert_same('invalid', $asked['error'] ?? '', $what);
	}
}

function test_data_rows_mine_gives_the_members_own_rows_with_id_and_revision()
{
	$open = pg_data_rows_open_columns(data_rows_test_columns(), array('columns' => array(1)));
	$own = pg_data_rows_own(data_rows_test_rows(4), 7);
	$page = pg_data_rows_page($own, $open, data_rows_test_asked(array(), $open), true);

	pg_assert_same(array(101, 103), array_map(function ($row) {
		return $row['id'];
	}, $page['rows']));
	pg_assert_same(3, $page['rows'][1]['revision']);
	pg_assert_same(array('1' => 'Player 1'), (array) $page['rows'][0]['cells']);
	pg_assert_same(array(), pg_data_rows_own(data_rows_test_rows(4), 0), 'a visitor not signed in owns no row');
	pg_assert_same(array(), pg_data_rows_own(data_rows_test_rows(4), '7abc'), 'no account');
}

function test_data_rows_limits_by_address()
{
	pg_assert_same(array('start' => array(30, 300), 'read' => array(120, 300), 'write' => array(20, 600)), pg_data_rows_limits());
	pg_assert_same('start', pg_data_rows_kind('start'));
	pg_assert_same('read', pg_data_rows_kind('list'));
	pg_assert_same('read', pg_data_rows_kind('mine'));
	pg_assert_same('write', pg_data_rows_kind('add'));
	pg_assert_same('', pg_data_rows_kind(array('start')));
}

function data_rows_test_endpoint()
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/data_rows.php');
}

function test_data_rows_the_endpoint_refuses_a_cross_site_request_before_reading_the_body()
{
	$source = data_rows_test_endpoint();
	$cross = strpos($source, 'pg_request_cross_site($_SERVER)');
	$body = strpos($source, "php://input");

	pg_assert_true(($cross !== false) && ($body !== false) && ($cross < $body), 'the cross-site check comes first');
	pg_assert_true(strpos($source, "'POST'") !== false && strpos($source, "'POST'") < $body, 'POST only, before the body');
	pg_assert_true(strpos($source, 'PG_DATA_ROWS_BODY_MAX') !== false, 'the body is cut at its limit');
	pg_assert_same(65536, PG_DATA_ROWS_BODY_MAX);
}

function test_data_rows_the_endpoint_limits_before_it_answers()
{
	$source = data_rows_test_endpoint();
	$throttle = strpos($source, 'pg_data_rows_throttled(');
	$answer = strpos($source, 'pg_data_rows_answer(');

	pg_assert_true(($throttle !== false) && ($answer !== false) && ($throttle < $answer), 'counted before any table is read');
	pg_assert_true(strpos($source, "header('Retry-After: '") !== false, '429 with Retry-After');
	pg_assert_true(strpos($source, "Cache-Control: private, no-store") !== false);
	pg_assert_true(strpos($source, "X-Robots-Tag: noindex") !== false);
}

function test_data_rows_the_visitor_cookie_is_listed_as_necessary()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/consent.php');

	pg_assert_true(strpos($source, 'PG_DATA_ROWS_COOKIE') !== false, 'in pg_consent_catalogue()');
	pg_assert_same('pg_data', PG_DATA_ROWS_COOKIE);
}

function test_data_rows_refusals_carry_their_status_and_column()
{
	pg_assert_same(403, pg_data_rows_refused('closed')['status']);
	pg_assert_same(401, pg_data_rows_refused('sign_in')['status']);
	pg_assert_same(403, pg_data_rows_refused('token')['status']);

	$invalid = pg_data_rows_refused('invalid', 'Bad.', 3);
	pg_assert_same(422, $invalid['status']);
	pg_assert_same(array('ok' => false, 'error' => 'invalid', 'message' => 'Bad.', 'column' => 3), $invalid['body']);
	pg_assert_false(isset(pg_data_rows_refused('closed')['body']['column']));
}

// A signed-out visitor refused a write is asked to sign in to write, not to
// see a table the page already shows them.
function test_data_rows_sign_in_names_what_it_is_for()
{
	pg_assert_same(lang('Sign in to add or change rows in this table.'), pg_data_rows_sign_in_message('update'));
	pg_assert_same(lang('Sign in to add or change rows in this table.'), pg_data_rows_sign_in_message('delete'));
	pg_assert_same(lang('Sign in to add or change rows in this table.'), pg_data_rows_sign_in_message('add'));
	pg_assert_same(lang('Sign in to see this table.'), pg_data_rows_sign_in_message('list'));
	pg_assert_same(lang('Sign in to see this table.'), pg_data_rows_sign_in_message('start'));
}

function test_data_rows_list_answers_no_rows_while_no_column_is_open()
{
	$page = pg_data_rows_page(data_rows_test_rows(3), array(), data_rows_test_asked(), false);

	pg_assert_same('{"rows":[],"next":null}', json_encode($page), 'no open column: the row count stays closed');

	$mine = pg_data_rows_page(data_rows_test_rows(3), array(), data_rows_test_asked(), true);
	pg_assert_same(3, count($mine['rows']), 'mine keeps the person\'s own rows: update and delete rely on them');
}

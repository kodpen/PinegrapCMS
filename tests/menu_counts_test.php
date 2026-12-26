<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the main menu's counts kept for the whole site
 * (includes/fn/menu_counts.php): when a count is due, who works it out, what
 * the others draw, a count that fails and a site where nothing can be kept.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/menu_counts.php');

/**
 * A store in memory: $site holds text, now, lock (what taking it answers),
 * writes (whether a write is taken) and log (what was asked, in order).
 */
function _menu_counts_store(ArrayObject $site)
{
	return array(
		'read' => function ($name) use ($site) {
			$site['log'] .= 'r';
			return $site['readable'] ? array($site['text'], $site['now']) : null;
		},
		'lock' => function ($name) use ($site) {
			$site['log'] .= 'l';
			if ($site['before_lock']) {
				$site['text'] = $site['before_lock'];
			}
			return $site['lock'];
		},
		'write' => function ($name, $text) use ($site) {
			$site['log'] .= 'w';
			if ($site['writes']) {
				$site['text'] = $text;
			}
			return $site['writes'];
		},
		'release' => function ($name) use ($site) {
			$site['log'] .= 'u';
		},
	);
}

function _menu_counts_site(array $with = array())
{
	return new ArrayObject($with + array('text' => null, 'now' => 1000000, 'lock' => 1, 'writes' => true, 'readable' => true, 'before_lock' => '', 'log' => ''));
}

function _menu_counts_text($count, $at, $tried = 0)
{
	return pg_menu_count_text(array('count' => $count, 'oldest' => 77, 'older' => 2, 'at' => $at, 'tried' => $tried));
}

// Counts 5, the oldest at 88 and 4 older ones, and writes a "c" into the log.
function _menu_counts_five(ArrayObject $site)
{
	return function () use ($site) {
		$site['log'] .= 'c';
		return array('count' => 5, 'oldest' => 88, 'older' => 4);
	};
}

// A minute from the count or from the last beginning; a moment ahead of now,
// left by a clock set back, is no reason to wait for it.
function test_menu_counts_due()
{
	foreach (array(
		array(0, 0, true), array(1000000, 0, false), array(999941, 0, false), array(999940, 0, true),
		array(1000001, 0, true), array(0, 999990, false), array(900000, 999940, true), array(2000000, 2000000, true),
	) as $case) {
		pg_assert_same($case[2], pg_menu_count_due(array('at' => $case[0], 'tried' => $case[1]), 1000000), $case[0] . ' and ' . $case[1]);
	}
}

// What cannot be read is as nothing kept.
function test_menu_counts_parse_other_forms()
{
	$none = array('count' => null, 'oldest' => 0, 'older' => 0, 'at' => 0, 'tried' => 0);

	foreach (array(null, '', 'x', '7', '[]', '{"count":4,"at":9}', '{"form":2,"count":4,"at":9}', array('count' => 4, 'at' => 9)) as $text) {
		pg_assert_same($none, pg_menu_count_parse($text), json_encode($text));
	}

	pg_assert_same(array('count' => 4, 'oldest' => 77, 'older' => 2, 'at' => 9, 'tried' => 8), pg_menu_count_parse(_menu_counts_text(4, 9, 8)), 'its own form');
	pg_assert_same(array('count' => 4, 'oldest' => 77, 'older' => 0), pg_menu_count_answer(pg_menu_count_parse('{"form":1,"count":4,"oldest":77,"at":9,"tried":8}')), 'a count that has no older ones');
}

// Inside the minute one read and nothing else: no lock, no write.
function test_menu_counts_fresh_is_one_read()
{
	$site = _menu_counts_site(array('text' => _menu_counts_text(3, 999950)));
	pg_assert_same(array('count' => 3, 'oldest' => 77, 'older' => 2), pg_menu_count_kept('to_ship', _menu_counts_five($site), _menu_counts_store($site)), 'the kept number and its date');
	pg_assert_same('r', $site['log'], 'one read');
}

// Due: the request that takes the lock writes its mark, counts, keeps, and
// gives the lock back; the next request reads.
function test_menu_counts_due_is_counted_once()
{
	$site = _menu_counts_site(array('text' => _menu_counts_text(3, 900000)));
	$store = _menu_counts_store($site);
	pg_assert_same(array('count' => 5, 'oldest' => 88, 'older' => 4), pg_menu_count_kept('to_ship', _menu_counts_five($site), $store), 'the new number');
	pg_assert_same('rlrwcwu', $site['log'], 'the order of the work');
	pg_assert_same(5, pg_menu_count_kept('to_ship', _menu_counts_five($site), $store)['count'], 'the next request');
	pg_assert_same('rlrwcwur', $site['log'], 'only reads');
}

// While another request counts: the last number, or none, and no waiting.
function test_menu_counts_another_request_counts()
{
	foreach (array(array(_menu_counts_text(3, 900000), array('count' => 3, 'oldest' => 77, 'older' => 2)), array(null, array('count' => 0, 'oldest' => 0, 'older' => 0))) as $case) {
		$site = _menu_counts_site(array('text' => $case[0], 'lock' => 0));
		pg_assert_same($case[1], pg_menu_count_kept('to_ship', _menu_counts_five($site), _menu_counts_store($site)), 'what is drawn');
		pg_assert_same('rl', $site['log'], 'neither counted nor released');
	}
}

// Another request finished between the read and the lock.
function test_menu_counts_finished_before_the_lock()
{
	$site = _menu_counts_site(array('before_lock' => _menu_counts_text(9, 1000000)));
	pg_assert_same(9, pg_menu_count_kept('to_ship', _menu_counts_five($site), _menu_counts_store($site))['count'], 'its number');
	pg_assert_same('rlru', $site['log'], 'not counted again');
}

// A failed count leaves the last number and rests a minute.
function test_menu_counts_failure_keeps_the_last()
{
	$site = _menu_counts_site(array('text' => _menu_counts_text(3, 900000)));
	$store = _menu_counts_store($site);
	$fail = function () use ($site) {
		$site['log'] .= 'c';
		return null;
	};
	pg_assert_same(array('count' => 3, 'oldest' => 77, 'older' => 2), pg_menu_count_kept('to_ship', $fail, $store), 'the last number');
	pg_assert_same('rlrwcu', $site['log'], 'counted once and released');
	pg_menu_count_kept('to_ship', $fail, $store);
	pg_assert_same('rlrwcur', $site['log'], 'the next page only reads');
	$site['now'] += 60;
	pg_assert_same(5, pg_menu_count_kept('to_ship', _menu_counts_five($site), $store)['count'], 'a minute later it is counted');
}

// A count that throws gives the lock back and leaves its mark.
function test_menu_counts_throwing_count_releases()
{
	$site = _menu_counts_site();
	$thrown = false;

	try {
		pg_menu_count_kept('to_ship', function () {
			throw new RuntimeException('x');
		}, _menu_counts_store($site));
	} catch (RuntimeException $e) {
		$thrown = true;
	}

	pg_assert_true($thrown, 'passed on');
	pg_assert_same('rlrwu', $site['log'], 'released');
	pg_assert_same(1000000, pg_menu_count_parse($site['text'])['tried'], 'the mark');
}

// GET_LOCK refused: counted without it, and nothing to give back.
function test_menu_counts_lock_refused()
{
	$site = _menu_counts_site(array('lock' => null));
	pg_assert_same(5, pg_menu_count_kept('to_ship', _menu_counts_five($site), _menu_counts_store($site))['count'], 'counted');
	pg_assert_same('rlrwcw', $site['log'], 'kept, not released');
}

// Nothing can be kept for the site: the session keeps it, as before.
function test_menu_counts_session_when_nothing_is_kept()
{
	$before = $_SESSION ?? null;

	foreach (array(array('readable' => false), array('writes' => false)) as $with) {
		// A session from before the counts were kept for the site.
		$_SESSION = array('software' => array('menu_counts' => array('to_ship' => array('count' => 2, 'at' => 5))));
		$site = _menu_counts_site($with);
		$store = _menu_counts_store($site);
		pg_assert_same(array('count' => 5, 'oldest' => 88, 'older' => 4), pg_menu_count_kept('to_ship', _menu_counts_five($site), $store), 'counted');
		pg_menu_count_kept('to_ship', _menu_counts_five($site), $store);
		pg_assert_same(1, substr_count($site['log'], 'c'), 'once a minute, not on every page');
	}

	$_SESSION = array();
	$calls = 0;
	$fail = function () use (&$calls) {
		$calls++;
		return null;
	};
	pg_assert_same(array('count' => 0, 'oldest' => 0, 'older' => 0), pg_menu_count_in_session('to_ship', $fail, 1000), 'no number');
	pg_menu_count_in_session('to_ship', $fail, 1059);
	pg_assert_same(1, $calls, 'a failure rests a minute here too');
	pg_menu_count_in_session('to_ship', $fail, 1060);
	pg_assert_same(2, $calls, 'and is tried again');

	if ($before === null) {
		unset($_SESSION);
	} else {
		$_SESSION = $before;
	}
}

// A page leaves a due count to a request of its own: one read, no lock, no
// count, the last number or none.
function test_menu_counts_a_page_counts_nothing()
{
	$before = $_SESSION ?? null;
	$_SESSION = array();

	foreach (array(array(_menu_counts_text(3, 900000), 3, 77, 2), array(null, 0, 0, 0)) as $case) {
		$site = _menu_counts_site(array('text' => $case[0]));
		pg_assert_same(array('count' => $case[1], 'oldest' => $case[2], 'older' => $case[3], 'late' => true), pg_menu_count_kept('to_ship', _menu_counts_five($site), _menu_counts_store($site), true), 'due');
		pg_assert_same('r', $site['log'], 'one read and nothing else');
	}

	$site = _menu_counts_site(array('text' => _menu_counts_text(3, 999950)));
	pg_assert_same(array('count' => 3, 'oldest' => 77, 'older' => 2), pg_menu_count_kept('to_ship', _menu_counts_five($site), _menu_counts_store($site), true), 'inside the minute nothing is late');

	// A count that is running or has failed is not asked for again.
	$site = _menu_counts_site(array('text' => _menu_counts_text(3, 900000, 999990)));
	pg_assert_false(isset(pg_menu_count_kept('to_ship', _menu_counts_five($site), _menu_counts_store($site), true)['late']), 'begun already');

	// A site that cannot write: the request counts into the session, and the
	// next page draws that instead of asking again.
	$site = _menu_counts_site(array('writes' => false));
	pg_menu_count_kept('to_ship', _menu_counts_five($site), _menu_counts_store($site));
	pg_assert_same(array('count' => 5, 'oldest' => 88, 'older' => 4), pg_menu_count_kept('to_ship', _menu_counts_five($site), _menu_counts_store($site), true), 'the session has it');

	if ($before === null) {
		unset($_SESSION);
	} else {
		$_SESSION = $before;
	}
}

// The page asks without waiting, the request of its own counts, for a person
// with the shop's right and after the session is let go of.
function test_menu_counts_to_ship_comes_after_the_page()
{
	pg_assert_contains('}, null, !$now);', pg_test_function_source('pg_order_to_ship_menu_count'), 'left to the request');
	pg_assert_contains('pg_order_to_ship_menu_count();', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/shop_owed.php'), 'the shop switched off');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/panel/commerce.php');
	$source = substr($source, (int) strpos($source, 'function pg_panel_menu_to_ship_count('));
	$places = array();

	foreach (array('validate_token();', '!USER_MANAGE_ECOMMERCE', 'pg_session_release();', 'pg_order_to_ship_menu_count(true)', 'pg_session_settle($held)') as $step) {
		$places[] = strpos($source, $step);
	}

	pg_assert_false(in_array(false, $places, true), 'every step');
	$sorted = $places;
	sort($sorted);
	pg_assert_same($sorted, $places, 'in this order');
}

// With no script, or a request that never comes through, every page goes on
// drawing the last number, however old, and stays marked so the next one asks.
function test_menu_counts_the_last_number_stays()
{
	$site = _menu_counts_site(array('text' => _menu_counts_text(3, 900000)));
	$store = _menu_counts_store($site);

	foreach (array(0, 60, 864000) as $later) {
		$site['now'] += $later;
		pg_assert_same(array('count' => 3, 'oldest' => 77, 'older' => 2, 'late' => true), pg_menu_count_kept('to_ship', _menu_counts_five($site), $store, true), $later . ' s later');
	}

	pg_assert_same('rrr', $site['log'], 'nothing is counted or written by a page');
}

// The browser's part: only a good answer touches the menu.
function test_menu_counts_a_failed_request_leaves_the_menu()
{
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return;
	}

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');
	$start = (int) strpos($source, '    function askMenuToShip(menu) {');
	$ask = substr($source, $start, (int) strpos($source, '    function initMenuPanels() {', $start) - $start);
	$file = tempnam(sys_get_temp_dir(), 'pg_menu');
	file_put_contents($file, <<<'JS'
var log = [], allowed = true, answer, marked = true;
var badge = { remove: function () { log.push('badge removed'); } };
var row = {
    querySelector: function (s) { return s === '.pg-menu-badge' ? badge : { insertAdjacentHTML: function (w, html) { log.push('badge ' + html); } }; },
    getAttribute: function (n) { return n === 'data-pg-menu-to-ship' ? 'row' : ''; }
};
var menu = { querySelector: function () { return marked ? row : null; } };
var document = { getElementById: function () { return null; }, querySelectorAll: function () { return [{ remove: function () { log.push('line removed'); } }]; } };
function pg_background_calls_allowed() { return allowed; }
function pgBindTitlePopovers() {}
function markMenuCurrent() {}
function pg_token_ajax(body) { log.push('asked ' + body.action); return { done: function (f) { if (answer !== undefined) { f(answer); } } }; }
JS
		. "\n" . $ask . "\n" . <<<'JS'
var results = [];
function run(mark, may, given) { marked = mark; allowed = may; answer = given; log = []; askMenuToShip(menu); results.push(log.join(', ')); }
run(false, true, undefined);
run(true, false, undefined);
run(true, true, undefined);
run(true, true, null);
run(true, true, { status: 'error', message: 'x' });
run(true, true, { status: 'success', badge: '<b>7</b>', entry: '', older: null });
console.log(JSON.stringify(results));
JS
	);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);

	$asked = 'asked menu_to_ship_count';
	pg_assert_same(array('', '', $asked, $asked, $asked, $asked . ', badge removed, badge <b>7</b>, line removed'), json_decode(implode("\n", $out), true), implode("\n", $out));
}

// The request that is given the number another one kept a moment ago: nothing
// is counted, so nothing the count loads is there.
function test_menu_counts_to_ship_request_with_a_kept_number()
{
	foreach (array('1' => 3, '0' => null) as $shipping => $older) {
		$lines = array();
		exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=1 -d error_reporting=-1 ' . escapeshellarg(__DIR__ . '/helpers/menu_to_ship_kept_run.php') . ' ' . $shipping . ' 2>&1', $lines);
		$said = explode('@@RESULT@@', implode("\n", $lines));
		pg_assert_same('', trim($said[0]), 'no error and no notice, shipping ' . $shipping);
		$run = json_decode($said[1] ?? '', true);

		pg_assert_same(false, $run['loaded_before'] ?? null, 'the window\'s file is not loaded by itself');
		pg_assert_same('success', $run['answer']['status'] ?? null, 'answered');
		pg_assert_contains('7', $run['answer']['badge'] ?? '', 'the kept number');
		pg_assert_same($older, $run['answer']['older']['count'] ?? null, 'the older line');
	}
}

// What the page draws and what the request answers are the same markup.
function test_menu_counts_to_ship_markup()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/menu_to_ship.php');
	$some = array('count' => 7, 'oldest' => 1700000000);
	$none = array('count' => 0, 'oldest' => 0, 'late' => true);

	pg_assert_same('', pg_menu_to_ship_mark($some, true), 'not late');
	pg_assert_same(' data-pg-menu-to-ship="entry"', pg_menu_to_ship_mark($none, true), 'late');
	pg_assert_same(' data-pg-menu-to-ship="row"', pg_menu_to_ship_mark($none, false), 'late, no entry in the panel');

	$answer = pg_menu_to_ship_answer($some);
	pg_assert_contains('>7</span>', $answer['badge'], 'the pill');
	pg_assert_same(pg_menu_to_ship_entry($some, ''), $answer['entry'], 'the entry');
	pg_assert_contains($answer['badge'], $answer['entry'], 'with the same pill');
	pg_assert_same(array('text' => 'x'), pg_menu_to_ship_answer($some, array('text' => 'x'))['older'], 'the dashboard\'s line');
	pg_assert_contains(" target='_parent'", pg_menu_to_ship_entry($some, " target='_parent'"), 'the toolbar\'s target');
	pg_assert_same(array('status' => 'success', 'badge' => '', 'entry' => '', 'older' => null), pg_menu_to_ship_answer($none), 'nothing to ship');
}

// Both rows ask it, and the lock's name is the database's own.
function test_menu_counts_are_wired()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_list.php');
	pg_assert_contains("pg_menu_count_kept('to_ship'", pg_test_function_source('pg_order_to_ship_menu_count'), 'Orders');
	pg_assert_contains("pg_menu_count_kept('out_of_stock'", pg_test_function_source('pg_product_out_of_stock_menu_count'), 'Products');

	$store = pg_test_function_source('pg_menu_count_store');
	pg_assert_contains('MD5(DATABASE())', $store, 'two sites on one server');
	pg_assert_contains(", 0)'", $store, 'nobody waits');

	foreach (array('to_ship', 'out_of_stock') as $name) {
		pg_assert_true(pg_config_text_name_valid('menu_count_' . $name), $name);
		pg_assert_true(strlen('pg_menu_' . $name . '_') + 32 <= 64, 'a lock name of 64 characters at most');
	}
}

<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for "Seen" on the Site keeper's urgent mails
 * (includes/workspace/site_keeper_seen.php): the order they go in, the next
 * address when nobody looked, every administrator at last, who can mark one
 * seen, and the deputy while somebody is away.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/php_run.php');

function site_keeper_seen_test_run($script)
{
	$ran = pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir);' . "\n" . <<<'PHP'
date_default_timezone_set('Europe/Berlin');
$now = mktime(12, 0, 0, 3, 10, 2026); $config = array(); $mails = array(); $refuses = array();
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function &pg_config_texts_kept() { static $kept = array(); return $kept; }
function pg_config_text($name) { return $GLOBALS['config'][$name] ?? ''; }
function pg_config_text_claim($name, $was, $value) { if (pg_config_text($name) !== $was) { return false; } $GLOBALS['config'][$name] = $value; return true; }
function ws_site_keeper() { return $GLOBALS['keeper']; }
function ws_site_keeper_may($viewer) { return is_array($viewer) && ($viewer['role'] === 0); }
function ws_keeper_report_to($keeper) { return $keeper['to']; }
function ws_keeper_matter_mail($lines, $duty, $trial, $seen = '', $keeper = null) { return array($lines['pages'] ?? $lines[0], $seen); }
function ws_keeper_report_deliver($to, $build) { if (array_intersect($to, $GLOBALS['refuses'])) { return array('sent' => false, 'why' => 'failed'); } $GLOBALS['mails'][] = array(implode(',', $to), $build[0], $build[1]); return array('sent' => true, 'why' => ''); }
function ws_keeper_report_send($keeper, $build, $only) { return ws_keeper_report_deliver(array($only), $build); }
eval(str_replace(array('<?php', 'function ws_keeper_seen_administrators()', "require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_pages_changed.php');"), array('', 'function not_asked()', ''), (string) file_get_contents($pg_dir . '/includes/workspace/site_keeper_seen.php')));
function ws_keeper_seen_administrators() { return array('b@shop', 'root@shop'); }
$keeper = array('id' => 3, 'to' => array('a@shop', 'b@shop', 'c@shop')); $admin = array('id' => 1, 'role' => 0); $manager = array('id' => 2, 'role' => 1);
$send = function ($what = 'x') { return ws_keeper_seen_send($GLOBALS['keeper'], array($what), '', false, $GLOBALS['now'])['sent']; };
$look = function ($minutes) { $GLOBALS['now'] += $minutes * 60; return ws_keeper_seen_look($GLOBALS['keeper'], $GLOBALS['now']); };
$to = function () { $list = array_column($GLOBALS['mails'], 0); $GLOBALS['mails'] = array(); return $list; };
$left = function () { return count(ws_keeper_seen_read(pg_config_text(WS_KEEPER_SEEN_ROW), 3)['mails']); };
$out = array();
PHP
		. "\n" . $script . "\n" . 'echo json_encode($out);');

	pg_assert_false(is_array($ran) && isset($ran['error']), substr((string) ($ran['error'] ?? ''), 0, 900));

	return $ran;
}

function test_site_keeper_seen_goes_on_until_somebody_looks()
{
	$out = site_keeper_seen_test_run(<<<'PHP'
$send(); $out['first'] = $to();
$out['early'] = array($look(119), $to());
$out['next'] = array($look(1), $look(0), $to(), $look(120), $to());
$out['everybody'] = array($look(120), $mails[0][2], $to(), $left(), $look(500));
$send(); $mark = $mails[0][2]; $to();
$out['who'] = array(ws_keeper_seen_mark($manager, $mark), ws_keeper_seen_mark(null, $mark), ws_keeper_seen_mark($admin, 'x'), ws_keeper_seen_mark($admin, str_repeat('0', 24)), $left());
$out['seen'] = array(ws_keeper_seen_mark($admin, $mark), ws_keeper_seen_mark($admin, $mark), $look(500), $to());
PHP
	);

	pg_assert_same(array('a@shop'), $out['first']);
	pg_assert_same(array(0, array()), $out['early']);
	pg_assert_same(array(1, 0, array('b@shop'), 1, array('c@shop')), $out['next']);
	pg_assert_same(array(1, '', array('root@shop'), 0, 0), $out['everybody'], 'the administrators not told yet, once, and then it is over');
	pg_assert_same(array(false, false, false, false, 1), $out['who']);
	pg_assert_same(array(true, false, 0, array()), $out['seen']);
}

function test_site_keeper_seen_passes_a_refused_address_over()
{
	$out = site_keeper_seen_test_run(<<<'PHP'
$refuses = array('a@shop'); $out['sent'] = array($send(), $to());
$refuses = array('c@shop', 'root@shop'); $out['later'] = array($look(120), $left(), $look(14), $to()); $refuses = array(); $out['again'] = array($look(1), $to());
$look(120); $to(); $refuses = array('b@shop'); $send(); $to(); $out['over'] = array($look(120), $to());
$refuses = array('a@shop', 'b@shop', 'c@shop'); $out['none'] = array($send(), $left());
PHP
	);

	pg_assert_same(array(true, array('b@shop')), $out['sent']);
	pg_assert_same(array(0, 1, 0, array()), $out['later']);
	pg_assert_same(array(1, array('c@shop')), $out['again'], 'a quarter of an hour on');
	pg_assert_same(array(1, array('c@shop')), $out['over'], 'one that is refused later does not hold it up');
	pg_assert_same(array(false, 1), $out['none'], 'a mail nobody took does not wait to be seen');
}

// Pages the keeper changed by itself go on to the next address as they stand
// then: one taken back drops out, and with the last of them the mail.
function test_site_keeper_seen_passes_changed_pages_on()
{
	$out = site_keeper_seen_test_run(<<<'PHP'
$standing = array(12, 14); $asked = array();
preg_match('/^function ws_keeper_pages_standing\(.*?^}/ms', file_get_contents($pg_dir . '/includes/workspace/site_keeper_pages_changed.php'), $found); eval($found[0]);
function ws_keeper_pages_changed($run) { $GLOBALS['asked'][] = $run; return array_map(function ($page) { return array('page_id' => $page); }, $GLOBALS['standing']); }
$matter = array(0 => 'pages', 'saw' => array(), 'made' => array(), 'pages' => array(12, 14), 'from' => array('duty' => 'blog', 'run' => 41));
$told = function () { $list = array(); foreach ($GLOBALS['mails'] as $mail) { $list[] = array($mail[0], $mail[1]); } $GLOBALS['mails'] = array(); return $list; };
$tell = function ($matter) { return ws_keeper_seen_send($GLOBALS['keeper'], $matter, '', false, $GLOBALS['now'])['sent']; };
$tell($matter); $out['first'] = $told(); $look(120); $out['second'] = $told();
$standing = array(14); $look(120); $out['one back'] = $told();
$standing = array(); $out['all back'] = array($look(120), $told(), $left(), $asked);
$tell(array('made' => array(1)) + $matter); $told(); $look(120); $out['an article besides'] = $told();
PHP
	);

	pg_assert_same(array(array('a@shop', array(12, 14))), $out['first']);
	pg_assert_same(array(array('b@shop', array(12, 14))), $out['second'], 'the same pages');
	pg_assert_same(array(array('c@shop', array(14))), $out['one back']);
	pg_assert_same(array(0, array(), 0, array(41, 41, 41)), $out['all back']);
	pg_assert_same(array(array('b@shop', array())), $out['an article besides']);
}

// The last address refused for good: the administrators still hear of it.
function test_site_keeper_seen_reaches_the_administrators_past_a_refused_address()
{
	$out = site_keeper_seen_test_run(<<<'PHP'
$keeper['to'] = array('a@shop', 'c@shop'); $refuses = array('c@shop');
$send(); $to(); $out['past'] = array($look(120), $to(), $left());
PHP
	);

	pg_assert_same(array(1, array('b@shop,root@shop'), 0), $out['past']);
}

function test_site_keeper_seen_puts_a_deputy_first()
{
	$out = site_keeper_seen_test_run(<<<'PHP'
$save = function ($wait, $until = '', $deputy = '', $viewer = null) { $done = ws_keeper_seen_save($viewer ?: $GLOBALS['admin'], $wait, $until, $deputy, $GLOBALS['now']); return $done['ok'] ? 'ok' : ($done['field'] ?: 'may not'); };
$out['refused'] = array($save(120, '', '', $manager), $save(14), $save('x'), $save(120, '2026-03-09', 'b@shop'), $save(120, '2026-02-30', 'b@shop'), $save(120, '2026-03-12', 'z@shop'), $save(120, array(1)));
$out['ok'] = $save(60, '2026-03-12', 'c@shop');
$out['only the minutes'] = array($save(60, null), ws_keeper_seen_read(pg_config_text(WS_KEEPER_SEEN_ROW), 3)['away']['deputy']);
$send(); $look(60); $out['away'] = $to();
$now = mktime(23, 59, 0, 3, 12, 2026); $send(); $out['the last day'] = $to(); $now += 60; $send(); $out['back'] = $to();
$out['kept'] = array($save(30), $left() > 0, ws_keeper_seen_read(pg_config_text(WS_KEEPER_SEEN_ROW), 3)['away']['until']);
$keeper['to'] = array('a@shop'); $out['no longer an address'] = ws_keeper_seen_order($keeper['to'], array('until' => $now + 9, 'deputy' => 'c@shop'), $now);
$out['another keeper'] = count(ws_keeper_seen_read(pg_config_text(WS_KEEPER_SEEN_ROW), 4)['mails']);
PHP
	);

	pg_assert_same(array('may not', 'wait', 'wait', 'until', 'until', 'deputy', 'until'), $out['refused']);
	pg_assert_same('ok', $out['ok']);
	pg_assert_same(array('ok', 'c@shop'), $out['only the minutes'], 'no day sent, as with one address left: who is away stays');
	pg_assert_same(array(array('c@shop', 'a@shop'), array('c@shop'), array('a@shop')), array($out['away'], $out['the last day'], $out['back']));
	pg_assert_same(array('ok', true, 0), $out['kept'], 'the mails that wait stay');
	pg_assert_same(array(array('a@shop'), 0), array($out['no longer an address'], $out['another keeper']));
}

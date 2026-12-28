<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * "Notebook" on the Site keeper's screen (includes/workspace/
 * site_keeper_notes.php): that a line is drawn as text with what it is, that
 * words from outside are marked, that a paused kind of change is named, and
 * that only a removed line can be put back.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_notes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_upkeep.php');
require_once(__DIR__ . '/helpers/php_run.php');

function site_keeper_notes_test_line($more = array())
{
	return $more + array('id' => 5, 'page' => 'a1', 'about' => '<i>stock</i>', 'text' => '<b>Shelf 4</b> is empty', 'kind' => 'seen', 'record' => '', 'outside' => false, 'back' => false, 'job' => 9, 'at' => 86400 * 20000, 'removed' => 0, 'why' => '');
}

function test_site_keeper_notes_line_is_drawn_as_text()
{
	$html = ws_keeper_notes_line_html(site_keeper_notes_test_line(array('record' => 'product:12')));

	pg_assert_contains('&lt;b&gt;Shelf 4&lt;/b&gt; is empty', $html);
	pg_assert_contains('&lt;i&gt;stock&lt;/i&gt;', $html);
	pg_assert_contains(h(ws_change_types()['product']['label']) . ' #12', $html);
	pg_assert_same(array(false, false), array(strpos($html, '<b>'), strpos($html, 'bi-chat-left-quote')));
	pg_assert_same(array(1, 0), array(substr_count($html, 'ws_site_keeper_note_delete'), substr_count($html, 'ws_site_keeper_note_back')));
	pg_assert_contains(h(lang('Written after reading words from outside your team')), ws_keeper_notes_line_html(site_keeper_notes_test_line(array('outside' => true))));

	$removed = ws_keeper_notes_line_html(site_keeper_notes_test_line(array('removed' => 90, 'why' => 'closed')), 'Orders');
	pg_assert_same(1, substr_count($removed, 'ws_site_keeper_note_back'));
	pg_assert_contains(h(lang('What it waited for is closed')), $removed);
	pg_assert_contains('Orders', $removed);
}

function test_site_keeper_notes_have_words_for_every_kind_and_reason()
{
	pg_assert_same(array(), array_diff(array_merge(ws_keeper_line_kinds(), array('lesson')), array_keys(ws_keeper_notes_kinds())));

	foreach (array_merge(array_keys(ws_keeper_upkeep_of(array(), array())), array('duty')) as $why) {
		pg_assert_true(ws_keeper_notes_why($why) !== '', $why);
	}

	pg_assert_same('', ws_keeper_notes_why('another'));
}

function test_site_keeper_notes_name_what_is_paused_and_full()
{
	$lesson = array('kind' => 'lesson', 'about' => 'page.update', 'text' => 'Undone');
	$page = function ($lines, $percent = 12) {
		return ws_keeper_notes_html(array('pages' => array(array('key' => 'a1', 'name' => '<i>Watch</i>', 'percent' => $percent, 'lines' => $lines)), 'removed' => array(), 'said' => ''));
	};

	$once = $page(array(site_keeper_notes_test_line($lesson), site_keeper_notes_test_line(array('id' => 6) + $lesson)));
	pg_assert_same(false, strpos($once, 'theme-warning'), 'two of one run are one');
	pg_assert_contains('&lt;i&gt;Watch&lt;/i&gt;', $once);

	$twice = $page(array(site_keeper_notes_test_line($lesson), site_keeper_notes_test_line(array('id' => 6, 'job' => 10) + $lesson)));
	pg_assert_same(1, substr_count($twice, 'theme-warning'));
	pg_assert_contains(h(ws_keeper_lesson_label('page.update')), $twice);
	pg_assert_true(strpos($twice, 'data-key="6"') < strpos($twice, 'data-key="5"'), 'the newest first');

	pg_assert_contains(h(lang('Nothing is written here yet.')), $page(array()));
	pg_assert_contains(h(lang('This page is full, so no new line can be written on it.')), $page(array(), 130));
	pg_assert_same(false, strpos($page(array()), 'ws-keeper-notes-removed'));
}

function test_site_keeper_notes_acts_draw_the_notebook_again()
{
	$ran = pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir); $calls = array(); $ok = true;' . "\n" . <<<'PHP'
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function h($text) { return $text; }
function ws_action_ok($data) { return $data; }
function ws_action_error($message) { return $message; }
function ws_keeper_notebook($viewer, $now) { $GLOBALS['calls'][] = 'read'; return array('pages' => array(), 'removed' => array(), 'said' => ''); }
function ws_keeper_notebook_delete($viewer, $id) { $GLOBALS['calls'][] = array('delete', $id); return array('ok' => $GLOBALS['ok'], 'error' => 'no'); }
function ws_keeper_notebook_put_back($viewer, $id, $now) { $GLOBALS['calls'][] = array('back', $id); return array('ok' => $GLOBALS['ok'], 'error' => 'no'); }
PHP
	. "\n" . preg_replace('/^<\?php|^\s*require_once\([^;]*\);$/m', '', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_notes.php')) . "\n" . <<<'PHP'
$out = array(ws_keeper_notes_action('ws_site_keeper_note_delete', array(), 5, 1), ws_keeper_notes_action('ws_site_keeper_note_back', array(), 6, 1));
$ok = false; $out[] = ws_keeper_notes_action('ws_site_keeper_note_delete', array(), 7, 1);
echo json_encode(array(array_column(array_slice($out, 0, 2), 'said'), $out[0]['part'], strpos($out[0]['html'], '<section') === 0, $out[2], $calls));
PHP
	);

	if ($ran === null) {
		return;
	}

	pg_assert_same(array(array('The line is deleted.', 'The line is back in the notebook.'), 'notebook', true, 'no', array(array('delete', 5), 'read', array('back', 6), 'read', array('delete', 7))), $ran);
}

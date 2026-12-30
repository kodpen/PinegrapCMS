<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Site Settings > Assistants and agents in five groups: which row stands in
 * which group, one row open over all the groups on the server and in the
 * browser, and the card ids, search index and old anchors that keep working.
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
require_once(PG_FUNCTIONS_DIR . '/includes/settings/registry.php');
require_once(PG_FUNCTIONS_DIR . '/includes/settings/fold.php');
require_once(PG_FUNCTIONS_DIR . '/includes/settings/search.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistants_fold.php');

/**
 * The parts as the pane hands them over, a labelled field in each card.
 *
 * @param string[] $but       row keys that are not there for the reader
 * @param string[] $attention row keys that need attention
 */
function settings_assistants_groups_test_parts($but = array(), $attention = array())
{
	$parts = array();

	// Handed over in another order than the drawn one.
	foreach (array_reverse(ws_assistants_fold_order()) as $key) {
		if (!in_array($key, $but, true)) {
			$parts[$key] = array('line' => 'Line', 'pill' => null, 'attention' => in_array($key, $attention, true),
				'html' => '<div id="pgset-' . $key . '" class="pg-set-card"><label for="f-' . $key . '">Field of ' . $key . '</label><input id="f-' . $key . '"></div>');
		}
	}

	return $parts;
}

function settings_assistants_groups_test_draw($but = array(), $attention = array())
{
	return pg_settings_fold_groups(ws_assistants_fold_filled(settings_assistants_groups_test_parts($but, $attention)));
}

function test_settings_assistants_groups_five_labels_and_their_rows()
{
	$html = settings_assistants_groups_test_draw();

	preg_match_all('/<div class="pg-group-label" id="([^"]+)">([^<]+)<\/div>/', $html, $labels);
	pg_assert_same(array(lang('Who works'), lang('What they are allowed to do'), lang('Runs by itself'), lang('Tools and output'), lang('Usage')), $labels[2], 'five labels in order');

	foreach ($labels[1] as $id) {
		pg_assert_contains('role="group" aria-labelledby="' . $id . '"', $html, $id . ' names its group');
	}

	$rows = array();

	foreach (array_slice(explode('<div class="pg-set-fold-group"', $html), 1) as $group) {
		preg_match_all('/ id="pg-fold-(ws-[a-z-]+)-head"/', $group, $m);
		$rows[] = $m[1];
	}

	pg_assert_same(array(
		array('ws-agents'),
		array('ws-permissions', 'ws-standing', 'ws-content-rules'),
		array('ws-keeper', 'ws-digest', 'ws-assist'),
		array('ws-mcp', 'ws-voice', 'ws-canvas-templates'),
		array('ws-use'),
	), $rows, 'each row in its group');
}

function test_settings_assistants_groups_leave_out_what_is_not_there()
{
	$html = settings_assistants_groups_test_draw(array('ws-keeper', 'ws-use'));

	pg_assert_same(false, strpos($html, 'pg-fold-ws-keeper'), 'no keeper where it is not offered');
	pg_assert_contains('>' . lang('Runs by itself') . '<', $html, 'its group keeps the other rows');
	pg_assert_same(4, substr_count($html, 'class="pg-group-label"'), 'a group with no row draws no label');
	pg_assert_same('', pg_settings_fold_groups(array()), 'no groups, nothing drawn');
	pg_assert_same('', pg_settings_fold_groups(array(array('key' => 'a', 'label' => 'A', 'rows' => array()))), 'nor an empty frame');
}

function test_settings_assistants_groups_one_row_open()
{
	$open = function ($html) {
		preg_match_all('/id="pg-fold-(ws-[a-z-]+)-head"[^>]*aria-expanded="true"|aria-expanded="true"[^>]*aria-controls="pg-fold-(ws-[a-z-]+)-body"/', $html, $m);

		return array_values(array_filter(array_merge($m[1], $m[2])));
	};

	pg_assert_same(array('ws-agents'), $open(settings_assistants_groups_test_draw()), 'the first row of the first group, none in the others');
	pg_assert_same(array('ws-digest'), $open(settings_assistants_groups_test_draw(array(), array('ws-mcp', 'ws-digest'))), 'the first that needs attention over all the groups');
}

function test_settings_assistants_groups_browser_folds_the_other_groups()
{
	$js = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');

	if (!preg_match('/^    function setOpen\(item, on\) \{.*?^    \}$/ms', $js, $set) || !preg_match('/^    window\.pgSettingsFoldOpen = function \(item\) \{.*?^    \};$/ms', $js, $fold)) {
		pg_assert_true(false, 'pgSettingsFoldOpen() is in backend.src.js');
		return;
	}

	$out = array();
	$code = 1;

	if (function_exists('exec')) {
		@exec('node --version 2>&1', $out, $code);
	}

	$file = ($code === 0) ? @tempnam(sys_get_temp_dir(), 'pggrp') : false;

	if ($file === false) {
		return;
	}

	file_put_contents($file, 'var window = {};' . $set[0] . "\n" . $fold[0] . '
function el(name, kids) {
    var own = [name];
    var e = { children: kids || [], parentNode: null, querySelector: function () { return null; },
        classList: { contains: function (c) { return own.indexOf(c) !== -1; }, toggle: function (c, on) { own = own.filter(function (x) { return x !== c; }); if (on) { own.push(c); } } } };
    e.children.forEach(function (k) { k.parentNode = e; });
    return e;
}
function row() { return el("pg-set-fold-item"); }
var a = row(), b = row(), c = row(), d = row(), e = row();
var one = el("pg-set-fold", [a, b]), two = el("pg-set-fold", [c]);
var groups = el("pg-set-fold-groups", [el("pg-set-fold-group", [one]), el("pg-set-fold-group", [two])]);
groups.querySelectorAll = function () { return [one, two]; };
el("pane", [el("pg-set-fold", [d, e])]);
function open() { return [a, b, c, d, e].map(function (x) { return x.classList.contains("is-open") ? 1 : 0; }).join(""); }
var seen = [];
[a, d, c, b, e].forEach(function (x) { window.pgSettingsFoldOpen(x); seen.push(open()); });
console.log(JSON.stringify(seen));');
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	pg_assert_same(0, $code, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));
	pg_assert_same(array('10000', '10010', '00110', '01010', '01001'), json_decode(implode("\n", $out), true), 'one row open over the groups; a list on its own is left alone');
}

function test_settings_assistants_groups_search_and_anchors()
{
	// Read from the source, as pg_settings_categories() asks the database.
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/settings/registry.php');
	$from = (int) strpos($source, "        'workspace_assistants' => array(");
	$entry = substr($source, $from, (int) strpos($source, "        'workspace_channels' => array(", $from) - $from);
	preg_match_all("/^ {16}'(pgset-ws-[a-z-]+)' +=> lang\(/m", $entry, $sections);
	preg_match_all("/^ {16}'(pgset-ws-[a-z-]+)' +=> pg_settings_keywords\(/m", $entry, $keywords);
	$ids = array();

	foreach (ws_assistants_fold_order() as $key) {
		$ids[] = 'pgset-' . $key;
	}

	pg_assert_same($ids, $sections[1], 'the pane\'s sections are its rows, in their order');
	pg_assert_same($ids, $keywords[1], 'each with its search words, the Site keeper too');
	pg_assert_same(1, substr_count($entry, "'description' => lang('Who works on the site, what they may do and what runs by itself.')"), 'one purpose line');

	// A group's name is never taken for a label of the card before it.
	$labels = pg_settings_card_labels(settings_assistants_groups_test_draw(), $ids);

	foreach ($ids as $id) {
		pg_assert_same(array('Field of ' . substr($id, 6)), $labels[$id], $id . ' has its own label alone');
	}

	$found = 0;

	foreach (pg_settings_legacy_anchors() as $old => $place) {
		$place = array_values((array) $place);

		if (in_array('workspace_assistants', $place, true)) {
			$found++;
			$at = end($place);
			pg_assert_true(($at === 'workspace_assistants') || in_array($at, $ids, true) || in_array($at, array('pgset-ws-claude', 'pgset-ws-ai'), true), $old . ' opens a card of the pane or a drawer that kept its card\'s id');
		}
	}

	pg_assert_true($found >= 6, 'the pane\'s old anchors are read');
}

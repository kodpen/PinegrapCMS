<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Site access tab's summary card and ready set-ups
 * (includes/fn/data_site_tab.php, assets/js/pg_data_site_tab.js): the
 * sentence over every mix of levels, the set-up read from the levels, the
 * missing lines, and the page's PHP and the tab's script answering the same.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function data_site_summary_test_of($view, $add, $update, $delete, $named = array(), $sees = 1, $fills = 1)
{
	return pg_data_site_summary(array('view' => $view, 'add' => $add, 'update' => $update, 'delete' => $delete), $named, $sees, $fills, pg_data_site_summary_words());
}

// Every mix of levels the four scales can hold: view and add 0-3, update
// and delete 0-2.
function data_site_summary_test_mixes()
{
	$mixes = array();

	foreach (array(0, 1, 2, 3) as $view) {
		foreach (array(0, 1, 2, 3) as $add) {
			foreach (array(0, 1, 2) as $update) {
				foreach (array(0, 1, 2) as $delete) {
					$mixes[] = array('view' => $view, 'add' => $add, 'update' => $update, 'delete' => $delete);
				}
			}
		}
	}

	return $mixes;
}

function test_data_site_summary_sentences_of_the_drawing()
{
	$closed = data_site_summary_test_of(0, 0, 0, 0, array(), 0, 0);
	pg_assert_same('No page can use this table.', $closed['sentence'], 'all closed');
	pg_assert_same(array('closed', 'bi-lock', 'pg-tone-gray', 'Closed', array()), array($closed['state'], $closed['icon'], $closed['tone'], $closed['pill'], $closed['missing']), 'grey lock, pill Closed, nothing missing');

	$board = data_site_summary_test_of(3, 2, 2, 2);
	pg_assert_same('Everyone can see. Members can add rows, update and delete their own rows.', $board['sentence'], 'Notice board: a run of one audience is one sentence');
	pg_assert_same(array('open', 'bi-globe2', 'pg-tone-teal', 'Open'), array($board['state'], $board['icon'], $board['tone'], $board['pill']), 'teal globe, pill Open');

	pg_assert_same('Everyone can add rows. Seeing, updating and deleting are closed.', data_site_summary_test_of(0, 3, 0, 0)['sentence'], 'Sign-ups: the closed ones last, in one sentence');
	pg_assert_same('Members can see, add rows, update and delete their own rows.', data_site_summary_test_of(2, 2, 2, 2)['sentence'], 'Members\' area');
	pg_assert_same('Everyone can see. Adding, updating and deleting are closed.', data_site_summary_test_of(3, 0, 0, 0)['sentence'], 'List');

	$custom = data_site_summary_test_of(3, 1, 1, 0, array('add' => array(4, 7)), 1, 0);
	pg_assert_same('Everyone can see. 2 people can add rows. Updating and deleting are closed.', $custom['sentence'], 'named people with nobody named count as closed');
	pg_assert_same(array('missing', 'bi-globe2', 'pg-tone-amber', '2 missing'), array($custom['state'], $custom['icon'], $custom['tone'], $custom['pill']), 'amber, the pill counts what is missing');
	pg_assert_same(
		array(array('key' => 'people:update', 'text' => 'Update: no one is named'), array('key' => 'fills', 'text' => 'Add and Update are open, no column to fill in is chosen')),
		$custom['missing'],
		'the missing lines, people first'
	);
}

function test_data_site_summary_runs_join_only_one_audience_side_by_side()
{
	pg_assert_same('1 person can see and add rows. Updating and deleting are closed.', data_site_summary_test_of(1, 1, 0, 0, array('view' => array(5), 'add' => array(5)))['sentence'], 'the same person on two permissions');
	pg_assert_same('1 person can see. 1 person can add rows. Updating and deleting are closed.', data_site_summary_test_of(1, 1, 0, 0, array('view' => array(5), 'add' => array(6)))['sentence'], 'other people: two sentences');
	pg_assert_same('2 people can update and delete every row. Seeing and adding are closed.', data_site_summary_test_of(0, 0, 1, 1, array('update' => array(3, 4), 'delete' => array(4, 3)))['sentence'], 'named people change every row; order of the names does not matter');
	pg_assert_same('Members can see. Members can update their own rows. Adding and deleting are closed.', data_site_summary_test_of(2, 0, 2, 0)['sentence'], 'a closed one between breaks the run');
	pg_assert_same('Everyone can see and add rows. Members can update their own rows. Deleting is closed.', data_site_summary_test_of(3, 3, 2, 0)['sentence'], 'one closed: is');
}

function test_data_site_summary_every_mix_reads_whole()
{
	foreach (data_site_summary_test_mixes() as $levels) {
		$named = array();

		foreach ($levels as $action => $level) {
			if ($level === 1) {
				$named[$action] = array(9);
			}
		}

		$summary = pg_data_site_summary($levels, $named, 1, 1, pg_data_site_summary_words());
		$label = implode('', $levels);
		pg_assert_true(strpos($summary['sentence'], '{var:') === false, $label . ': no placeholder left');
		pg_assert_true((bool) preg_match('/^[A-Z0-9][^.]*\.( [A-Z0-9][^.]*\.)*$/', $summary['sentence']), $label . ': whole sentences: ' . $summary['sentence']);
		pg_assert_same(array_sum($levels) ? 'open' : 'closed', $summary['state'], $label . ': open while any level is');
		pg_assert_same(array(), $summary['missing'], $label . ': someone named and a column ticked: nothing missing');

		$empty = pg_data_site_summary($levels, array(), 0, 0, pg_data_site_summary_words());
		$want = array();

		foreach ($levels as $action => $level) {
			if ($level === 1) {
				$want[] = 'people:' . $action;
			}
		}

		if ($levels['view']) {
			$want[] = 'sees';
		}

		if ($levels['add'] || $levels['update']) {
			$want[] = 'fills';
		}

		pg_assert_same($want, array_column($empty['missing'], 'key'), $label . ': what is missing with nobody named and nothing ticked');
	}
}

function test_data_site_summary_preset_read_from_the_levels()
{
	$presets = pg_data_site_preset_levels();
	pg_assert_same(array('closed', 'list', 'signups', 'members', 'board', 'custom'), array_keys($presets), 'six cards in the drawing\'s order');

	$found = array();

	foreach (data_site_summary_test_mixes() as $levels) {
		$key = pg_data_site_preset_of($levels, $presets);

		if ($key !== 'custom') {
			pg_assert_same($presets[$key], $levels, $key . ': its own levels');
			$found[] = $key;
		}
	}

	pg_assert_same(array('closed', 'signups', 'members', 'list', 'board'), $found, 'each card fits exactly one mix; every other mix is Custom');
	pg_assert_same('custom', pg_data_site_preset_of(array('view' => '3', 'add' => '0', 'update' => '0', 'delete' => '1'), $presets), 'one level off: Custom');
	pg_assert_same('list', pg_data_site_preset_of(array('view' => '3', 'add' => '0', 'update' => '0', 'delete' => '0'), $presets), 'posted strings read as levels');
}

// Runs the tab's script in Node over the cases; null when Node cannot run.
function data_site_summary_test_node($cases)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$script = "var window = {};\nvar document = { addEventListener: function () {}, readyState: 'loading' };\n"
		. file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_data_site_tab.js') . "\n"
		. 'var T = window.PGDataSiteTab;' . "\n"
		. 'var data = ' . json_encode($cases, JSON_UNESCAPED_UNICODE) . ";\n"
		. 'process.stdout.write(JSON.stringify(data.cases.map(function (one) {' . "\n"
		. '    return { summary: T.summary(one.levels, one.named, one.sees, one.fills, data.words, one.stale), preset: T.presetOf(one.levels, data.presets) };' . "\n"
		. '})));' . "\n";
	$file = tempnam(sys_get_temp_dir(), 'pgds');
	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : array('error' => implode("\n", $out));
}

function test_data_site_summary_counts_a_fixed_value_its_column_cannot_hold()
{
	$levels = array('view' => 0, 'add' => 0, 'update' => 0, 'delete' => 0);
	$sum = pg_data_site_summary($levels, array(), 0, 0, pg_data_site_summary_words(), array('Company'));

	pg_assert_same('missing', $sum['state'], 'missing even while every level is closed: the stored rule is still there');
	pg_assert_same(array('fixed'), array_column($sum['missing'], 'key'));
	pg_assert_contains('Company', $sum['missing'][0]['text'], 'the line names its column');
	pg_assert_same('closed', pg_data_site_summary($levels, array(), 0, 0, pg_data_site_summary_words())['state'], 'nothing dropped: closed');
}

function test_data_site_summary_php_and_script_answer_the_same()
{
	$words = pg_data_site_summary_words();
	$presets = pg_data_site_preset_levels();
	$cases = array();
	$people = array(array(), array(5), array(5, 6), array(6, 5));

	foreach (data_site_summary_test_mixes() as $index => $levels) {
		foreach (array(array(0, 0), array(1, 0), array(0, 2), array(3, 1)) as $round => $ticks) {
			$named = array();

			foreach (array_keys($levels) as $offset => $action) {
				$named[$action] = $people[($index + $round + $offset) % 4];
			}

			$cases[] = array('levels' => $levels, 'named' => $named, 'sees' => $ticks[0], 'fills' => $ticks[1], 'stale' => array(array(), array('Company'), array('Company', 'Şirket'))[($index + $round) % 3]);
		}
	}

	$answers = data_site_summary_test_node(array('cases' => $cases, 'words' => $words, 'presets' => $presets));

	if ($answers === null) {
		pg_assert_true(true, 'Node cannot run here: the twin is checked in CI');
		return;
	}

	pg_assert_false(isset($answers['error']), 'the script runs: ' . ($answers['error'] ?? ''));
	pg_assert_same(count($cases), count((array) $answers), 'an answer a case');

	foreach ($cases as $index => $case) {
		$label = implode('', $case['levels']) . ' #' . $index;
		$php = pg_data_site_summary($case['levels'], $case['named'], $case['sees'], $case['fills'], $words, $case['stale']);
		pg_assert_same($php, $answers[$index]['summary'], $label . ': the same summary');
		pg_assert_same(pg_data_site_preset_of($case['levels'], $presets), $answers[$index]['preset'], $label . ': the same set-up');
	}

	// A word with letters outside ASCII is capitalised the same way.
	$tr = array_merge($words, array('closed_view' => 'görüntüleme', 'closed_add' => 'ekleme', 'and' => '{var:1} ve {var:2}'));
	$answers = data_site_summary_test_node(array('cases' => array(array('levels' => array('view' => 0, 'add' => 0, 'update' => 2, 'delete' => 2), 'named' => array(), 'sees' => 0, 'fills' => 0, 'stale' => array())), 'words' => $tr, 'presets' => $presets));
	pg_assert_same(pg_data_site_summary(array('view' => 0, 'add' => 0, 'update' => 2, 'delete' => 2), array(), 0, 0, $tr)['sentence'], $answers[0]['summary']['sentence'], 'Görüntüleme ve ekleme: the same first letter');
}

function test_data_site_summary_card_stands_before_the_form_and_posts_nothing()
{
	$table = array('id' => '4', 'revision' => '2', 'site_view' => '3', 'site_add' => '2', 'site_update' => '2', 'site_delete' => '1', 'site_rules' => null);
	$columns = array(11 => array('name' => 'Title', 'type' => 'text'), 12 => array('name' => 'Owner', 'type' => 'person'));
	$html = pg_data_site_access_pane($table, $columns, array('view' => array(), 'add' => array(), 'update' => array(), 'delete' => array()), 'workspace_wtables.php?id=4', 'user_search_action.php');
	$form = strpos($html, '<form');

	pg_assert_true($form !== false, 'the form is drawn');
	pg_assert_true(strpos($html, 'data-ws-site-summary') < $form, 'the summary card stands before the form');
	pg_assert_true(strpos($html, 'name="ws_site_preset"') < $form, 'the set-ups too: their radios are not posted');
	pg_assert_true(strpos(substr($html, $form), 'ws_site_preset') === false, 'nothing of them inside the form');
	pg_assert_true(strpos($html, 'data-ws-site-state') === false, 'the old state line is gone');
	pg_assert_same(6, substr_count($html, 'name="ws_site_preset"'), 'six cards');
	pg_assert_same(1, substr_count($html, 'name="ws_site_preset" value="custom" id="ws_wt_site_preset_custom" aria-describedby="ws_wt_site_preset_custom_help" checked'), 'levels that fit no card choose Custom');
	pg_assert_contains('pg-icon-tile pg-icon-tile-lg pg-tone-amber', $html, 'amber while something is missing');
	pg_assert_contains('href="#ws_wt_site_delete_people" data-ws-site-goto="people:delete"', $html, 'the missing line leads to the picker');
	pg_assert_contains('href="#ws_wt_site_columns_11" data-ws-site-goto="sees"', $html, 'and to the first box of its list');
	pg_assert_contains('>3 missing</span>', $html, 'the pill counts them');
	pg_assert_contains(h(json_encode(pg_data_site_preset_levels())), $html, 'the script reads the set-ups\' levels from the page');
}

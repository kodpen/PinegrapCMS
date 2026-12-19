<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Site access tab's column list, its Advanced rows'
 * sub-lines, "To use on the site" and the foot (includes/fn/data_site_tab.php,
 * assets/js/pg_data_site_tab.js): the fields keep their names, a fixed
 * column wears its pin, the dim and missing states over every mix of
 * levels, the sub-lines' words, and the page's PHP and the tab's script
 * answering the same.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function data_site_cols_test_levels($view, $add, $update, $delete)
{
	return array('view' => $view, 'add' => $add, 'update' => $update, 'delete' => $delete);
}

function data_site_cols_test_columns()
{
	return array(
		31 => array('name' => 'Title', 'type' => 'text'),
		33 => array('name' => 'Price', 'type' => 'money'),
		34 => array('name' => 'Published', 'type' => 'date'),
		36 => array('name' => 'Commission', 'type' => 'formula'),
		37 => array('name' => 'Owner', 'type' => 'person'),
	);
}

function data_site_cols_test_list($levels, $rules)
{
	$rules = array_merge(pg_data_site_rules_read(null), $rules);

	return pg_data_site_columns_list(data_site_cols_test_columns(), $rules, $levels, array('text' => 'Text', 'money' => 'Money', 'date' => 'Date', 'formula' => 'Formula', 'person' => 'Person'));
}

// The row of one column in the list's markup.
function data_site_cols_test_row($html, $name)
{
	$start = strpos($html, '>' . $name . '</span>');
	pg_assert_true($start !== false, 'the list has the row of ' . $name);
	$start = strrpos(substr($html, 0, $start), '<div class="pg-cols-row');
	$end = strpos($html, '<div class="pg-cols-row', $start + 10);
	$end = ($end === false) ? strpos($html, '</div>', strpos($html, '</span></div>', $start)) : $end;

	return substr($html, $start, $end - $start);
}

function test_data_site_cols_state_of_the_drawing()
{
	$closed = pg_data_site_cols_state(data_site_cols_test_levels(0, 0, 0, 0), 0, 0);
	pg_assert_same(array(true, true, false, false, array('note_closed')), array($closed['sees_dim'], $closed['fills_dim'], $closed['sees_missing'], $closed['fills_missing'], $closed['notes']), 'closed: both dim, one note');

	$board = pg_data_site_cols_state(data_site_cols_test_levels(3, 2, 2, 2), 5, 3);
	pg_assert_same(array(false, false, false, false, array()), array($board['sees_dim'], $board['fills_dim'], $board['sees_missing'], $board['fills_missing'], $board['notes']), 'Notice board with ticks: nothing under the list');

	$custom = pg_data_site_cols_state(data_site_cols_test_levels(3, 1, 1, 0), 4, 0);
	pg_assert_same(array(false, true, array('fills_missing_both')), array($custom['sees_dim'], $custom['fills_missing'], $custom['notes']), 'Add and Update open, nothing to fill in: amber head and the cure');

	$signups = pg_data_site_cols_state(data_site_cols_test_levels(0, 3, 0, 0), 0, 3);
	pg_assert_same(array(true, false, false, array('note_view_closed')), array($signups['sees_dim'], $signups['fills_dim'], $signups['sees_missing'], $signups['notes']), 'Sign-ups: "Sees" dim with its note, not missing');

	$list = pg_data_site_cols_state(data_site_cols_test_levels(3, 0, 0, 0), 0, 0);
	pg_assert_same(array('sees_missing', 'note_write_closed'), $list['notes'], 'List with nothing ticked: the cure first, then the closed note');

	pg_assert_same(array('fills_missing_add', 'note_view_closed'), pg_data_site_cols_state(data_site_cols_test_levels(0, 2, 0, 0), 0, 0)['notes'], 'Add alone');
	pg_assert_same(array('fills_missing_update', 'note_view_closed'), pg_data_site_cols_state(data_site_cols_test_levels(0, 0, 1, 0), 0, 0)['notes'], 'Update alone');
	pg_assert_same(array('note_view_closed', 'note_write_closed'), pg_data_site_cols_state(data_site_cols_test_levels(0, 0, 0, 2), 0, 0)['notes'], 'Delete alone opens neither box column');
}

function test_data_site_advanced_lines_say_what_is_set()
{
	$words = pg_data_site_more_words();
	$none = pg_data_site_advanced_lines(array(), array(), array('rows_per_member' => null, 'adds_per_day' => 0, 'rows' => null), $words);
	pg_assert_same(array('fixed' => 'Nothing set', 'checks' => 'Nothing set', 'limits' => 'No limits set'), $none, 'nothing set');

	$set = pg_data_site_advanced_lines(array('Published'), array('Price', 'Title'), array('rows_per_member' => 5, 'adds_per_day' => 50, 'rows' => null), $words);
	pg_assert_same('1 column: Published', $set['fixed'], 'one column named');
	pg_assert_same('2 columns: Price, Title', $set['checks'], 'two columns named');
	pg_assert_same('5 rows a member, 50 rows a day', $set['limits'], 'the limits set, in order');

	$tr = array_merge($words, array('per_day' => 'günde {var:1} satır', 'rows' => 'tabloda en çok {var:1}', 'thousands' => '.'));
	pg_assert_same('Günde 50 satır, tabloda en çok 2.000', pg_data_site_advanced_lines(array(), array(), array('adds_per_day' => 50, 'rows' => 2000), $tr)['limits'], 'the drawing\'s Turkish: first letter capital, thousands grouped');
	pg_assert_same('12,345,678', pg_data_site_group_digits(12345678, ','), 'every three digits');
	pg_assert_same('999', pg_data_site_group_digits(999, ','), 'short numbers alone');

	pg_assert_false(pg_data_site_check_set(array('min' => '', 'one_of' => array(' ', ''))), 'an empty check sets nothing');
	pg_assert_true(pg_data_site_check_set(array('max_length' => '20')), 'a length sets it');
	pg_assert_true(pg_data_site_check_set(array('one_of' => array('a'))), 'a list of values sets it');
}

function test_data_site_column_list_keeps_the_fields()
{
	$html = data_site_cols_test_list(data_site_cols_test_levels(3, 2, 2, 2), array('columns' => array(31, 33, 34, 36), 'write' => array(31, 33), 'fixed' => array(34 => 'now')));

	pg_assert_contains('class="pg-card-inner pg-cols" data-ws-site-columns', $html, 'one list');
	pg_assert_same(4, substr_count($html, 'name="site_columns[]"'), 'a "Sees" box a readable column, the formula too');
	pg_assert_same(3, substr_count($html, 'name="site_write[]"'), 'a "Fills in" box a writable column');
	pg_assert_contains('name="site_columns[]" value="31" id="ws_wt_site_columns_31" aria-label="Title: a visitor sees" checked', $html, 'the ids the missing lines lead to stay');
	pg_assert_contains('name="site_write[]" value="33" id="ws_wt_site_write_33" aria-label="Price: a visitor fills in" checked', $html, 'a written column ticked');

	$fixed = data_site_cols_test_row($html, 'Published');
	pg_assert_contains('name="site_write[]" value="34" id="ws_wt_site_write_34" aria-label="Published: a visitor fills in" hidden>', $fixed, 'a fixed column\'s box is hidden and clear, so it is not posted');
	pg_assert_contains('class="pg-icon-button pg-icon-button-sm pg-cols-fixed" data-ws-site-fixed-pin="34" title="Fixed value: the moment it is added"', $fixed, 'its pin says the value');
	pg_assert_contains('bi-pin-angle-fill', $fixed, 'the pin');

	$formula = data_site_cols_test_row($html, 'Commission');
	pg_assert_contains('<span class="pg-cols-none" title="A formula is worked out, not filled in">–</span>', $formula, 'a formula: a dash');
	pg_assert_false(strpos($formula, 'site_write[]') !== false, 'and no box to fill in');

	$locked = data_site_cols_test_row($html, 'Owner');
	pg_assert_contains('pg-cols-row is-locked', $locked, 'a kind closed to the site stays, dim');
	pg_assert_contains('bi-lock', $locked, 'with the lock');
	pg_assert_contains('Closed to the site', $locked, 'and its words');
	pg_assert_false(strpos($locked, 'type="checkbox"') !== false, 'and no box');

	pg_assert_same(2, substr_count($html, 'data-ws-site-all='), 'the two heads are buttons');
	pg_assert_false(strpos($html, 'is-dim') !== false, 'nothing dim while every permission is open');
	pg_assert_false(strpos($html, 'stay closed to the site') !== false, 'the footnote is gone');
}

function test_data_site_column_list_dim_and_missing()
{
	$closed = data_site_cols_test_list(data_site_cols_test_levels(0, 0, 0, 0), array());
	pg_assert_contains('class="pg-cols-all is-dim" data-ws-site-all="sees"', $closed, 'closed: "Sees" head dim');
	pg_assert_contains('class="pg-cols-all is-dim" data-ws-site-all="fills"', $closed, 'and "Fills in"');
	pg_assert_same(8, substr_count($closed, 'pg-cols-cell is-dim'), 'every box cell dim (the formula\'s dash too), still a box to tick');
	pg_assert_contains('Columns are chosen once a permission opens; a ready set-up fills an empty list itself.', $closed, 'the note of a closed table');

	$custom = data_site_cols_test_list(data_site_cols_test_levels(3, 1, 1, 0), array('columns' => array(31)));
	pg_assert_contains('class="pg-cols-all is-missing" data-ws-site-all="fills"', $custom, 'an open permission with nothing ticked: its head amber');
	pg_assert_contains('<p class="pg-text-meta mt-2 mb-0 pg-site-missing"><i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>' . h('"Add" and "Update" are open but no column is filled in.') . ' <a href="#" data-ws-site-cure="fills">Tick every column the site may write</a></p>', $custom, 'the warning and its cure in one press');

	$signups = data_site_cols_test_list(data_site_cols_test_levels(0, 3, 0, 0), array('write' => array(31)));
	pg_assert_contains('class="pg-cols-all is-dim" data-ws-site-all="sees"', $signups, '"Sees" dim while View is closed');
	pg_assert_contains(h('"View" is closed: no column is shown, ticked or not.'), $signups, 'with its note');
}

function test_data_site_tab_use_card_and_foot()
{
	$table = array('id' => '4', 'revision' => '2', 'site_view' => '0', 'site_add' => '0', 'site_update' => '0', 'site_delete' => '0', 'site_rules' => null);
	$named = array('view' => array(), 'add' => array(), 'update' => array(), 'delete' => array());
	$closed = pg_data_site_access_pane($table, data_site_cols_test_columns(), $named, 'workspace_wtables.php?id=4', '');
	pg_assert_contains('<div data-ws-site-use hidden>', $closed, '"To use on the site" hides while the table is closed');
	pg_assert_contains('>Nothing set</span>', $closed, 'an Advanced row says nothing is set');
	pg_assert_contains('>No limits set</span>', $closed, 'and no limits');

	$table['site_view'] = '3';
	$table['site_rules'] = pg_data_site_rules_text(array_merge(pg_data_site_rules_read(null), array('columns' => array(31), 'limits' => array('rows_per_member' => 5, 'adds_per_day' => 50, 'rows' => null))));
	$open = pg_data_site_access_pane($table, data_site_cols_test_columns(), $named, 'workspace_wtables.php?id=4', '');
	pg_assert_contains('<div data-ws-site-use>', $open, 'and shows while it is open');
	pg_assert_contains('To show it, add the <strong>Data</strong> system widget to a page.', $open, 'the Data system widget shows it');
	pg_assert_contains('is written by a developer (<code>pg_data.js</code>).', $open, 'a page that writes is a developer\'s');
	pg_assert_contains('>5 rows a member, 50 rows a day</span>', $open, 'the Limits row\'s sub-line');
	pg_assert_true(strpos($open, 'data-ws-site-use') > strpos($open, 'data-pg-fold="ws-wt-site-limits"'), 'after Advanced');
	pg_assert_true(strpos($open, 'data-ws-site-use') < strpos($open, '</form>'), 'inside the tab');

	$foot = pg_data_site_foot_html();
	pg_assert_contains('<span class="pg-site-unsaved flex-grow-1" role="status" data-ws-site-unsaved></span>', $foot, 'the unsaved place, empty till something changes');
	pg_assert_contains('<button type="submit" form="ws_wt_site_form" class="pg-button pg-button-fill" data-ws-site-save>Save</button>', $foot, 'Save posts the tab');
	pg_assert_contains('data-ws-share-foot data-ws-site-foot hidden', $foot, 'the foot shows with the tab');
}

function test_data_site_tab_script_wires_the_foot()
{
	$script = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_data_site_tab.js');

	pg_assert_contains("save.disabled = !now;", $script, 'Save is shut till something changed');
	pg_assert_contains("window.pgUI.drawer.on(drawer, 'hide', function (event) {", $script, 'a close is caught');
	pg_assert_contains('event.preventDefault();', $script, 'and held while the form changed');
	pg_assert_contains("words.close_title", $script, 'asked in the Workspace\'s words');
	pg_assert_contains('form.reset();', $script, 'a discard puts the form back');
	// The panel's combobox draws its chips once: a person named since the
	// page came stayed shown after a discard until it was drawn again.
	pg_assert_contains('window.pgCombobox.refresh(people);', $script, 'a discard redraws the people pickers');
	pg_assert_false(strpos($script, "trigger('change.select2')") !== false, 'not with select2\'s event, which the panel\'s combobox does not hear');
	pg_assert_same('Close without saving?', pg_data_site_more_words()['close_title'], 'the question');
	pg_assert_same('Discard the changes', pg_data_site_more_words()['close_discard'], 'its button');
}

// Runs the tab's script in Node over the cases; null when Node cannot run.
function data_site_cols_test_node($data)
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
		. 'var data = ' . json_encode($data, JSON_UNESCAPED_UNICODE) . ";\n"
		. 'process.stdout.write(JSON.stringify({' . "\n"
		. '    cols: data.cols.map(function (one) { return T.colsState(one.levels, one.sees, one.fills); }),' . "\n"
		. '    lines: data.lines.map(function (one) { return T.advancedLines(one.fixed, one.checks, one.limits, one.words); })' . "\n"
		. '}));' . "\n";
	$file = tempnam(sys_get_temp_dir(), 'pgdc');
	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : array('error' => implode("\n", $out));
}

function test_data_site_cols_php_and_script_answer_the_same()
{
	$cols = array();

	foreach (array(0, 1, 2, 3) as $view) {
		foreach (array(0, 1, 2, 3) as $add) {
			foreach (array(0, 1, 2) as $update) {
				foreach (array(0, 1, 2) as $delete) {
					foreach (array(array(0, 0), array(2, 0), array(0, 1), array(3, 4)) as $ticks) {
						$cols[] = array('levels' => data_site_cols_test_levels($view, $add, $update, $delete), 'sees' => $ticks[0], 'fills' => $ticks[1]);
					}
				}
			}
		}
	}

	$words = pg_data_site_more_words();
	$tr = array_merge($words, array('per_member' => 'üye başına {var:1} satır', 'per_day' => 'günde {var:1} satır', 'rows' => 'tabloda en çok {var:1}', 'thousands' => '.', 'column' => '{var:1} sütun: {var:2}', 'columns' => '{var:1} sütun: {var:2}'));
	$lines = array();

	foreach (array($words, $tr) as $set) {
		foreach (array(array(), array('Published'), array('Price', 'Title', 'Öğe')) as $names) {
			foreach (array(array(), array('rows_per_member' => 5), array('adds_per_day' => '50', 'rows' => 2000), array('rows_per_member' => '', 'adds_per_day' => 0, 'rows' => 1234567)) as $limits) {
				$lines[] = array('fixed' => $names, 'checks' => array_reverse($names), 'limits' => $limits, 'words' => $set);
			}
		}
	}

	$answers = data_site_cols_test_node(array('cols' => $cols, 'lines' => $lines));

	if ($answers === null) {
		pg_assert_true(true, 'Node cannot run here: the twin is checked in CI');
		return;
	}

	pg_assert_false(isset($answers['error']), 'the script runs: ' . ($answers['error'] ?? ''));

	foreach ($cols as $index => $case) {
		pg_assert_same(pg_data_site_cols_state($case['levels'], $case['sees'], $case['fills']), $answers['cols'][$index], implode('', $case['levels']) . ' ' . $case['sees'] . '/' . $case['fills'] . ': the same column state');
	}

	foreach ($lines as $index => $case) {
		pg_assert_same(pg_data_site_advanced_lines($case['fixed'], $case['checks'], $case['limits'], $case['words']), $answers['lines'][$index], 'sub-lines #' . $index . ': the same');
	}
}

function test_data_site_rules_drawn_keep_only_what_the_tab_shows()
{
	$columns = array(
		31 => array('name' => 'Title', 'type' => 'text'),
		32 => array('name' => 'Count', 'type' => 'number'),
		34 => array('name' => 'Published', 'type' => 'date'),
		36 => array('name' => 'Commission', 'type' => 'formula'),
		37 => array('name' => 'Owner', 'type' => 'person'),
	);
	$stored = array_merge(pg_data_site_rules_read(null), array(
		'columns' => array(31, 36, 37, 99),
		'write'   => array(31, 32, 99),
		'fixed'   => array(34 => 'elapsed', 37 => 5, 99 => 'x', 32 => 'now'),
		'checks'  => array(31 => array('min' => 1, 'max_length' => 20), 32 => array('pattern' => 'a'), 99 => array('max' => 3)),
		'limits'  => array('rows' => 10),
		'captcha' => true,
	));
	$drawn = pg_data_site_rules_drawn($stored, $columns);

	pg_assert_same(array(31, 36), $drawn['columns'], 'a deleted column and a closed kind are not counted as seen');
	pg_assert_same(array(31, 32), $drawn['write'], 'nor written');
	pg_assert_same(array(), $drawn['fixed'], 'a fixed mode its kind no longer offers, a closed kind and a deleted column draw no pin');
	pg_assert_same(array(31 => array('max_length' => 20)), $drawn['checks'], 'only the fields its kind shows');
	pg_assert_same(array('rows' => 10), $drawn['limits'], 'the limits stay');
	pg_assert_true($drawn['captcha'], 'the captcha stays');

	$fixed = pg_data_site_rules_drawn(array_merge($stored, array('fixed' => array(34 => 'now', 32 => 'elapsed', 31 => 'web'), 'write' => array(31))), $columns);
	pg_assert_same(array(34 => 'now', 32 => 'elapsed', 31 => 'web'), $fixed['fixed'], 'a fitting fixed value is kept');
	pg_assert_same(array(), $fixed['write'], 'a fixed column is not counted as written');
}

function test_data_site_tab_names_a_fixed_value_its_column_can_no_longer_hold()
{
	$columns = array(
		31 => array('name' => 'Title', 'type' => 'text'),
		32 => array('name' => 'Company', 'type' => 'number'),
	);
	$stored = array_merge(pg_data_site_rules_read(null), array('write' => array(31), 'fixed' => array(32 => 'abc', 31 => 'now')));

	pg_assert_same(array(), pg_data_site_rules_drawn($stored, $columns)['fixed'], 'a word on a number column and the moment on text draw no pin');

	$table = array('id' => '4', 'revision' => '2', 'site_view' => '0', 'site_add' => '2', 'site_update' => '0', 'site_delete' => '0',
		'site_rules' => json_encode(array('write' => array(31), 'fixed' => array(32 => 'abc'))));
	$html = pg_data_site_access_pane($table, $columns, array('view' => array(), 'add' => array(), 'update' => array(), 'delete' => array()), 'workspace_wtables.php?id=4', '');

	pg_assert_contains('data-ws-site-goto="fixed"', $html, 'the dropped value is a missing line');
	pg_assert_contains('Company', $html, 'naming its column');
	pg_assert_contains('data-ws-site-stale="' . h(json_encode(array('Company'), JSON_UNESCAPED_UNICODE)) . '"', $html, 'the script counts it too');
}

function test_data_site_tab_counts_no_deleted_column()
{
	$table = array('id' => '4', 'revision' => '2', 'site_view' => '3', 'site_add' => '0', 'site_update' => '0', 'site_delete' => '0',
		'site_rules' => json_encode(array('columns' => array(12), 'fixed' => array(11 => 'now'))));
	$columns = array(11 => array('name' => 'Title', 'type' => 'text'));
	$html = pg_data_site_access_pane($table, $columns, array('view' => array(), 'add' => array(), 'update' => array(), 'delete' => array()), 'workspace_wtables.php?id=4', '');

	pg_assert_contains('data-ws-site-goto="sees"', $html, 'a column deleted after it was chosen leaves View missing its columns');
	pg_assert_contains('pg-icon-tile pg-icon-tile-lg pg-tone-amber', $html, 'the card is amber, as the script draws it');
	pg_assert_true(strpos($html, 'data-ws-site-fixed-pin="11" title=""') !== false, 'no pin for a mode the text column does not offer');
	pg_assert_true(strpos($html, 'name="site_write[]" value="11"') !== false && strpos($html, 'value="11" id="ws_wt_site_write_11" aria-label="Title: a visitor fills in" hidden') === false, 'its box shows');
}

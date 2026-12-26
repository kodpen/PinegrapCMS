<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for includes/fn/designer_block_rule_fixes.php: a saved design that
 * still holds the old text of a corrected palette block rule gets the
 * block's rule of today, and everything else in it stays as it is. The walk
 * over the tables runs in a child process against a fake database.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Missing until the module exists: every test then fails by its name.
if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/designer_block_rule_fixes.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/designer_block_rule_fixes.php');
}

function designer_block_rule_fixes_test_old_museum()
{
	return '.pg-museum-no { display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0; width: 2.25rem; height: 2.25rem; border-radius: 50%; background: var(--bs-primary); color: var(--bs-body-bg); font-weight: 700; font-variant-numeric: tabular-nums; }';
}

function designer_block_rule_fixes_test_today($name)
{
	$source = _pg_designer_block_css_source();

	return $source['rules'][$name];
}

// A design's asset list as the editor stores it: a stylesheet of its own and
// the User Styles entry with $css.
function designer_block_rule_fixes_test_assets($css)
{
	return json_encode(array(
		array('id' => 'a1', 'name' => 'own.css', 'type' => 'css', 'content' => $css, 'enabled' => true, 'opts' => new stdClass()),
		array('id' => 'a2', 'name' => 'Biçem', 'type' => 'css', 'content' => $css, 'enabled' => true, 'meta' => 'user-styles'),
	), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

function test_designer_block_rule_fixes_old_rule_becomes_todays()
{
	$old = designer_block_rule_fixes_test_old_museum();
	$new = designer_block_rule_fixes_test_today('pg-museum-no');

	pg_assert_contains('color: var(--pg-on-primary, var(--bs-white));', $new, 'the rule of today reads the palette\'s text colour');

	$css = "/* Pinegrap block styles */\n.pg-ratio-1x1 { aspect-ratio: 1; }\n%s\n.own { color: red; }\n";

	pg_assert_same(sprintf($css, $new), pg_designer_block_rule_fixes_css(sprintf($css, $old)), 'between other rules');
	pg_assert_same($new, pg_designer_block_rule_fixes_css($old), 'alone, without a line end');
	pg_assert_same($new . "\r\n.own { color: red; }\r\n", pg_designer_block_rule_fixes_css($old . "\r\n.own { color: red; }\r\n"), 'the line ends stay');
	pg_assert_same($new . "\n" . $new . "\n", pg_designer_block_rule_fixes_css($old . "\n" . $old . "\n"), 'each copy');
}

function test_designer_block_rule_fixes_every_row()
{
	$rows = pg_designer_block_rule_fixes();
	$selectors = array();

	foreach ($rows as $row) {
		$name = substr($row['selector'], 1);
		$selectors[] = $row['selector'];
		$today = designer_block_rule_fixes_test_today($name);

		foreach ($row['old'] as $old) {
			pg_assert_same(0, strpos($old, $row['selector'] . ' '), $name . ': the old text is that rule');
			pg_assert_same(substr_count($today, "\n"), substr_count($old, "\n"), $name . ': on as many lines as the writers write the rule');
			// A rule that gave a part of itself to another one comes with it.
			$with = isset($row['with']) ? designer_block_rule_fixes_test_today(substr($row['with'], 1)) . "\n" : '';
			pg_assert_same($with . $today, pg_designer_block_rule_fixes_css($with . $old), $name . ': becomes the rule of today');

			$edited = $with . str_replace(' }', ' --own: 1; }', $old);
			pg_assert_same($edited, pg_designer_block_rule_fixes_css($edited), $name . ': changed by hand it stays');
			pg_assert_same($today, pg_designer_block_rule_fixes_css($today), $name . ': the rule of today stays');
		}
	}

	pg_assert_same(array('.pg-museum-no', '.pg-restaurant-plate'), array_slice($selectors, 0, 2), 'the museum number and the restaurant plate are listed');

	foreach (array('campsite-marker', 'cn-stages', 'clinic-rota', 'filmstudio-scope', 'bakery-cake', 'campsite-area', 'campsite-plot', 'appstudio-switch', 'theatre-stage', 'courses-play', 'map-list', 'progress-8', 'scroll-progress') as $name) {
		pg_assert_true(in_array('.pg-' . $name, $selectors, true), $name . ' is listed');
	}

	pg_assert_same(count($selectors), count(array_unique($selectors)), 'one row a rule');
}

// The dashed border of a campsite area moved from the plot's rule to the
// area's own: the plot's gives it up only where the area's has it.
function test_designer_block_rule_fixes_campsite_border_moves_with_its_rule()
{
	$old = array();

	foreach (pg_designer_block_rule_fixes() as $row) {
		$old[$row['selector']] = $row['old'][0];
	}

	pg_assert_true(isset($old['.pg-campsite-plot'], $old['.pg-campsite-area']), 'both rules are listed');

	$plot = $old['.pg-campsite-plot'];
	$area = $old['.pg-campsite-area'];
	$new_plot = designer_block_rule_fixes_test_today('pg-campsite-plot');
	$new_area = designer_block_rule_fixes_test_today('pg-campsite-area');

	pg_assert_contains('1px dashed', $plot, 'the border was in the plot\'s rule');
	pg_assert_contains('1px dashed', $new_area, 'and is in the area\'s');
	pg_assert_same($new_plot . "\n" . $new_area . "\n", pg_designer_block_rule_fixes_css($plot . "\n" . $area . "\n"), 'both, the plot first');
	pg_assert_same($new_area . "\n" . $new_plot . "\n", pg_designer_block_rule_fixes_css($area . "\n" . $plot . "\n"), 'both, the area first');

	$own_area = str_replace(' }', ' --own: 1; }', $area);
	pg_assert_same($plot . "\n" . $own_area, pg_designer_block_rule_fixes_css($plot . "\n" . $own_area), 'an area changed by hand keeps its border');
	pg_assert_same($plot, pg_designer_block_rule_fixes_css($plot), 'and so does one without a rule');

	$own_plot = str_replace(' }', ' --own: 1; }', $plot);
	pg_assert_same($own_plot . "\n" . $new_area, pg_designer_block_rule_fixes_css($own_plot . "\n" . $area), 'a plot changed by hand stays, the area\'s rule is put right');
}

// A saved Construction design lightens the primary colour under its stages in
// the dark theme: white on that is 2.42:1, so its dark tick stays.
function test_designer_block_rule_fixes_stages_on_a_lightened_primary_stay()
{
	$rows = array();

	foreach (pg_designer_block_rule_fixes() as $row) {
		$rows[$row['selector']] = $row['old'];
	}

	$template = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-construction.php');
	pg_assert_same(1, preg_match("/'(\\[data-bs-theme=dark\\] \\.pcn-mark\\{[^']*)'/", $template, $m), 'the template lightens the primary');
	$mark = $m[1] . "\n";
	$marker = $rows['.pg-campsite-marker'][0] . "\n";

	foreach ($rows['.pg-cn-stages'] as $old) {
		$css = $mark . $old . "\n";
		pg_assert_same($css, pg_designer_block_rule_fixes_css($css), 'the stages keep their text');
		pg_assert_same($css . designer_block_rule_fixes_test_today('pg-campsite-marker') . "\n", pg_designer_block_rule_fixes_css($css . $marker), 'another block beside them is put right');
	}

	pg_assert_contains('[data-bs-theme=dark] .pcn-mark .pg-cn-done .pg-cn-dot{color:var(--pg-on-primary,var(--bs-body-bg))}', $template, 'a new design of the template has the dark tick from its own rule');
}

function test_designer_block_rule_fixes_changed_rule_stays()
{
	$old = designer_block_rule_fixes_test_old_museum();

	$kept = array(
		'another colour' => str_replace('var(--bs-body-bg)', 'gold', $old),
		'a space more' => str_replace('700;', '700; ', $old),
		'broken into lines' => str_replace('; ', ";\n\t", $old),
		'indented' => '  ' . $old,
		'a declaration after it on the line' => $old . ' .pg-museum-no { color: gold; }',
		'a selector before it on the line' => '.dark ' . $old,
		'a selector on the line above' => ".dark,\n" . $old,
		'wrapped in a media query' => "@media print {\n" . $old . "\n}",
	);

	foreach ($kept as $label => $css) {
		pg_assert_same($css, pg_designer_block_rule_fixes_css($css), $label);
	}
}

function test_designer_block_rule_fixes_text_that_is_no_rule_stays()
{
	$old = designer_block_rule_fixes_test_old_museum();

	$kept = array(
		'empty' => '',
		'a comment' => "/* kept for later\n" . $old . "\n*/\n.own { color: red; }",
		'an unclosed comment' => "/*\n" . $old,
		'a string' => ".own::before { content: \"\\\n" . $old . "\"; }",
		'prose' => 'pg-museum-no { color: var(--bs-body-bg)',
	);

	foreach ($kept as $label => $css) {
		pg_assert_same($css, pg_designer_block_rule_fixes_css($css), $label);
	}

	foreach (array('', 'not json', $old, '{}', '[]', '"user-styles"', '[{"meta":"user-styles"}]', '[{"meta":"user-styles","content":5}]', null) as $json) {
		pg_assert_same(null, pg_designer_block_rule_fixes_assets_json($json), 'no list: ' . var_export($json, true));
		pg_assert_same(null, pg_designer_block_rule_fixes_template_json($json), 'no template: ' . var_export($json, true));
	}
}

function test_designer_block_rule_fixes_only_user_styles()
{
	$old = designer_block_rule_fixes_test_old_museum() . "\n";
	$new = designer_block_rule_fixes_test_today('pg-museum-no') . "\n";

	$before = designer_block_rule_fixes_test_assets($old);
	$after = json_decode($before);
	$after[1]->content = $new;
	$after = json_encode($after, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

	pg_assert_same($after, pg_designer_block_rule_fixes_assets_json($before), 'the User Styles entry only, the rest byte for byte');
	pg_assert_same(null, pg_designer_block_rule_fixes_assets_json($after), 'nothing left for a second run');

	$template = json_encode(array('name' => 'Müze', 'pages' => array(), 'assets' => array('css' => $before, 'js' => '')), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	$fixed = pg_designer_block_rule_fixes_template_json($template);

	pg_assert_same(json_encode(array('name' => 'Müze', 'pages' => array(), 'assets' => array('css' => $after, 'js' => '')), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $fixed, 'a design template\'s list');
	pg_assert_same(null, pg_designer_block_rule_fixes_template_json($fixed), 'nothing left in the template');
}

// Runs the walk in PHP processes of their own over fake tables, one process
// per entry of $budgets: how many rows a pass reads before its time is up
// (0: no limit). Each process is a pass that runs the walk $steps times, as
// the version's steps do. $texts is what config_text holds at the start.
// Returns the tables, texts, updates, the rows each pass read and what each
// run said, or null when PHP cannot be started again.
function designer_block_rule_fixes_test_run($tables, $budgets, $steps = 1, $texts = array())
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$script = @tempnam(sys_get_temp_dir(), 'pgrules');
	$state = @tempnam(sys_get_temp_dir(), 'pgrulesdb');

	file_put_contents($state, json_encode(array('tables' => $tables, 'texts' => $texts, 'updates' => array(), 'said' => array(), 'bumps' => array(), 'read' => array())));

	$body = <<<'PHP'
$GLOBALS['fake'] = json_decode(file_get_contents($state), true);
$GLOBALS['reads'] = 0;

function e($value) { return base64_encode((string) $value); }

function db_item($sql)
{
	if (!preg_match("/SELECT `(\w+)` AS id, `(\w+)` AS value FROM `(\w+)`\s+WHERE \(`\\1` > '(\d+)'\) AND \(`\\2` LIKE '%user-styles%'\)\s+ORDER BY `\\1`\s+LIMIT 1/", $sql, $m)) {
		throw new Exception('unexpected query: ' . $sql);
	}
	$rows = $GLOBALS['fake']['tables'][$m[3] . '.' . $m[2]];
	ksort($rows);
	foreach ($rows as $id => $value) {
		if (($id > (int) $m[4]) && (strpos($value, 'user-styles') !== false)) {
			$GLOBALS['reads']++;
			return array('id' => (string) $id, 'value' => $value);
		}
	}
	return null;
}

function db($sql)
{
	if (!preg_match("/^UPDATE `(\w+)` SET `(\w+)` = '([^']*)' WHERE `\w+` = '(\d+)'$/", $sql, $m)) {
		throw new Exception('unexpected statement: ' . $sql);
	}
	$GLOBALS['fake']['tables'][$m[1] . '.' . $m[2]][$m[4]] = base64_decode($m[3]);
	$GLOBALS['fake']['updates'][] = $m[1] . ' ' . $m[4];
	return true;
}

function install_place($name) { return isset($GLOBALS['fake']['texts'][$name]) ? $GLOBALS['fake']['texts'][$name] : ''; }
function install_place_keep($name, $value) { $GLOBALS['fake']['texts'][$name] = $value; }

class FakePause extends Exception {}

function install_table_exists($table) { return $table !== 'page'; }
function install_column_exists($table, $column) { return true; }
function install_pass_seconds() { return 0; }
function install_slice_spent($since) { return $GLOBALS['budget'] && ($GLOBALS['reads'] >= $GLOBALS['budget']); }
function install_pause($note) { throw new FakePause($note); }
function install_ran($text) { $GLOBALS['fake']['said'][] = 'ran: ' . $text; }
function install_skipped($text) { $GLOBALS['fake']['said'][] = 'skipped: ' . $text; }
function pg_page_cache_bump() { $GLOBALS['fake']['bumps'][] = count($GLOBALS['fake']['updates']); return true; }

require $pg_dir . '/includes/fn/designer.php';
require $pg_dir . '/includes/fn/output.php';
require $pg_dir . '/includes/fn/designer_theme_vars.php';
require $pg_dir . '/includes/fn/designer_block_rule_fixes.php';

try {
	for ($step = 0; $step < $GLOBALS['steps']; $step++) {
		pg_designer_block_rule_fixes_run();
	}
} catch (FakePause $pause) {
	$GLOBALS['fake']['said'][] = 'paused';
}

$GLOBALS['fake']['read'][] = $GLOBALS['reads'];
file_put_contents($state, json_encode($GLOBALS['fake']));
PHP;

	$failed = '';

	foreach ($budgets as $budget) {
		file_put_contents($script, "<?php\ndefine('PG_FUNCTIONS_DIR', " . var_export(PG_FUNCTIONS_DIR, true) . ");\n"
			. "\$pg_dir = PG_FUNCTIONS_DIR;\n\$state = " . var_export($state, true) . ";\n\$GLOBALS['budget'] = " . (int) $budget . ";\n\$GLOBALS['steps'] = " . (int) $steps . ";\n" . $body);

		$out = array();
		$status = 0;
		exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script) . ' 2>&1', $out, $status);

		if (($status !== 0) || (count($out) > 0)) {
			$failed .= implode("\n", $out) . ' (status ' . $status . ')';
			break;
		}
	}

	$result = json_decode((string) file_get_contents($state), true);
	$result['failed'] = $failed;

	@unlink($script);
	@unlink($state);

	return $result;
}

function designer_block_rule_fixes_test_tables()
{
	$old = designer_block_rule_fixes_test_old_museum() . "\n";
	$assets = designer_block_rule_fixes_test_assets($old);

	return array(
		'style.style_custom_css' => array(
			3 => $assets,
			4 => designer_block_rule_fixes_test_assets(str_replace('700', '600', $old)),
			9 => $assets,
		),
		'page.page_custom_css' => array(1 => $assets),
		'design_template.template_json' => array(2 => json_encode(array('assets' => array('css' => $assets)), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)),
	);
}

function test_designer_block_rule_fixes_walk_and_second_run()
{
	$tables = designer_block_rule_fixes_test_tables();
	$result = designer_block_rule_fixes_test_run($tables, array(0, 0));

	if ($result === null) {
		return;
	}

	pg_assert_same('', $result['failed'], 'the walk ran without a message');
	pg_assert_same(array('style 3', 'style 9', 'design_template 2'), $result['updates'], 'each row with the old rule once; a table that is missing is passed over; the second run writes nothing');
	pg_assert_same($tables['style.style_custom_css'][4], $result['tables']['style.style_custom_css'][4], 'a changed rule stays');
	pg_assert_same(2, count($result['said']), 'one note a run');
	pg_assert_contains('(designs: 2, pages: 0, design templates: 1)', $result['said'][0], 'the counts');
	pg_assert_same(0, strpos($result['said'][1], 'skipped: '), 'the second run says there is nothing to do');
	pg_assert_same(array(4, 0), $result['read'], 'and reads no design');
}

function test_designer_block_rule_fixes_walk_goes_on_after_a_pause()
{
	$result = designer_block_rule_fixes_test_run(designer_block_rule_fixes_test_tables(), array(1, 1, 0));

	if ($result === null) {
		return;
	}

	pg_assert_same('', $result['failed'], 'the walk ran without a message');
	pg_assert_same(array('style 3', 'style 9', 'design_template 2'), $result['updates'], 'every row once over three passes');
	pg_assert_same(array('paused', 'paused'), array_slice($result['said'], 0, 2), 'two passes ran out of time');
	pg_assert_contains('(designs: 2, pages: 0, design templates: 1)', $result['said'][2], 'the last pass counts the rows of all three');
}

// Three steps of the version call the walk, and every pass runs the version
// from its first step: the designs are walked once for all of them.
function test_designer_block_rule_fixes_three_steps_walk_once()
{
	$result = designer_block_rule_fixes_test_run(designer_block_rule_fixes_test_tables(), array(3, 3, 3), 3);

	if ($result === null) {
		return;
	}

	pg_assert_same('', $result['failed'], 'the walk ran without a message');
	pg_assert_same(array(3, 1, 0), $result['read'], 'the four designs over two passes, none in the third');
	pg_assert_same('paused', $result['said'][0], 'the first pass runs out of time');
	pg_assert_same(0, count(array_keys(array_slice($result['said'], 1), 'paused', true)), 'and no other does');
}

// The dump of the site as it was comes back between two passes, with its
// config_text: every design of it is corrected.
function test_designer_block_rule_fixes_restored_database_starts_anew()
{
	$tables = designer_block_rule_fixes_test_tables();
	$paused = designer_block_rule_fixes_test_run($tables, array(3), 3);

	if ($paused === null) {
		return;
	}

	pg_assert_same(array('paused'), $paused['said'], 'the run pauses in the middle');

	$again = designer_block_rule_fixes_test_run($tables, array(0), 3);
	pg_assert_same(array('style 3', 'style 9', 'design_template 2'), $again['updates'], 'every design of the restored database');

	// A dump taken at the pause brings the place back with its designs.
	$middle = designer_block_rule_fixes_test_run($paused['tables'], array(0), 3, $paused['texts']);
	pg_assert_same(array('design_template 2'), $middle['updates'], 'the rest, from the place in the dump');
	pg_assert_same($again['tables'], $middle['tables'], 'the same designs in the end');
}

// Only the same list is done: another rule in it is walked for.
function test_designer_block_rule_fixes_another_list_is_walked()
{
	$tables = designer_block_rule_fixes_test_tables();
	$result = designer_block_rule_fixes_test_run($tables, array(0), 1, array('block_rule_fixes' => json_encode(array('list' => 'another', 'done' => 1))));

	if ($result === null) {
		return;
	}

	pg_assert_same(array(4), $result['read'], 'every design is read');
}

function test_designer_block_rule_fixes_walk_makes_stored_pages_old()
{
	$tables = designer_block_rule_fixes_test_tables();
	$result = designer_block_rule_fixes_test_run($tables, array(0));

	if ($result === null) {
		return;
	}

	pg_assert_same('', $result['failed'], 'the walk ran without a message');
	// The number is how many designs were written by then: a pass that is cut
	// short later has done it, and the run after it may find nothing to change.
	pg_assert_same(array(1, 3), $result['bumps'], 'raised at the first change of each table');

	$again = designer_block_rule_fixes_test_run($result['tables'], array(0));
	pg_assert_same(array(), $again['bumps'], 'a run that changes nothing leaves the stored pages');

	$paused = designer_block_rule_fixes_test_run($tables, array(1, 1, 0));
	pg_assert_same(array(1, 3), $paused['bumps'], 'the same over three passes');
}

function test_designer_block_rule_fixes_step_calls_the_runner()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');

	preg_match('/function upgrade_to_2026_11_0\(\) \{(.*?)\n\}\n/s', $source, $entry);
	preg_match_all('#\t(\w+)\(\);\s*// (11\.0\.\d+)\n#', isset($entry[1]) ? $entry[1] : '', $calls);

	// A row added after a step was published reaches the sites that ran it
	// only through the next step.
	$steps = array('upgrade_2026_11_0_block_rule_fixes', 'upgrade_2026_11_0_block_rule_fixes_earlier', 'upgrade_2026_11_0_block_rule_fixes_on_primary');

	foreach ($steps as $step) {
		pg_assert_same(1, count(array_keys($calls[1], $step, true)), $step . ' is called once');
		pg_assert_true(preg_match('/\nfunction ' . $step . '\(\) \{\s+require_once\([^;]+designer_block_rule_fixes\.php\'\);\s+pg_designer_block_rule_fixes_run\(\);\s+\}\n/', $source) === 1, $step . ' loads the module and runs it, nothing else');
	}

	pg_assert_same(count($calls[2]), count(array_unique($calls[2])), 'every label of the call list is used once');
}

// A rule written on two lines is found as a whole; with one of its lines
// changed by hand it stays.
function test_designer_block_rule_fixes_rule_on_two_lines()
{
	$old = ".pg-scroll-progress { --bs-progress-height: .25rem; z-index: 1035; }\n.pg-scroll-progress .progress-bar { transition: none; }";
	$new = designer_block_rule_fixes_test_today('pg-scroll-progress');
	$css = ".own { color: red; }\n%s\n.pg-ratio-1x1 { aspect-ratio: 1; }\n";

	pg_assert_contains('min-height: var(--bs-progress-height)', $new, 'the fill keeps the track open');
	pg_assert_same(sprintf($css, $new), pg_designer_block_rule_fixes_css(sprintf($css, $old)), 'both lines are put right');

	$edited = sprintf($css, str_replace('transition: none', 'transition: width 1s', $old));
	pg_assert_same($edited, pg_designer_block_rule_fixes_css($edited), 'changed by hand it stays');
}

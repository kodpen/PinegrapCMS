<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the run of the bulk move to the visual designer
 * (includes/fn/legacy_to_designer_run.php): the cursor, its steps and
 * progress, report lines, body classes, placed component ids, and the
 * wiring of the screen and the general job.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/legacy_to_designer_run.php');

function test_ltdr_state_new_keeps_order_once()
{
	$s = pg_ltd_state_new(array(5, '3', 5, 0, -2, 9), array('id' => 7, 'username' => 'ayse'), 1762200000);
	pg_assert_same(array(5, 3, 9), $s['styles']);
	pg_assert_same(7, $s['user_id']);
	pg_assert_same('regions', $s['step']);
	pg_assert_same(0, $s['index']);
	pg_assert_same(1, preg_match('/^\d{8}-\d{6}-[0-9a-f]{6}$/', $s['id']), $s['id']);
	pg_assert_same(array(), pg_ltd_state_new(array(), array(), 1)['styles']);
}

function test_ltdr_state_advance_through_the_steps()
{
	$s = pg_ltd_state_new(array(1, 2), array(), 1);
	$seen = array();
	while (!pg_ltd_state_done($s)) {
		$p = pg_ltd_state_progress($s);
		$seen[] = $p['style'] . ':' . $p['step'];
		$s = pg_ltd_state_advance($s);
	}
	pg_assert_same(array('1:regions', '1:design', '1:page_regions', '1:frame', '1:page_parts', '1:types', '2:regions', '2:design', '2:page_regions', '2:frame', '2:page_parts', '2:types'), $seen);
	pg_assert_same(array('done' => 2, 'total' => 2, 'step' => 'regions', 'style' => 0), pg_ltd_state_progress($s));
}

function test_ltdr_state_advance_skips_a_style()
{
	$s = pg_ltd_state_new(array(1, 2), array(), 1);
	$s = pg_ltd_state_advance($s);
	$s = pg_ltd_state_advance($s, true);
	pg_assert_same(array('done' => 1, 'total' => 2, 'step' => 'regions', 'style' => 2), pg_ltd_state_progress($s));
}

function test_ltdr_state_line_counts_and_caps()
{
	$s = pg_ltd_state_new(array(4), array(), 1);
	$s = pg_ltd_state_line($s, 'made', 'a', 'pages');
	$s = pg_ltd_state_line($s, 'skipped', 'b');
	$s = pg_ltd_state_line($s, 'failed', 'c');
	pg_assert_same(1, $s['counts']['pages']);
	pg_assert_same(1, $s['counts']['skipped']);
	pg_assert_same(1, $s['counts']['failed']);
	pg_assert_same(array('style' => 4, 'kind' => 'made', 'text' => 'a'), $s['lines'][0]);
	$s['lines'] = array_fill(0, PG_LTD_REPORT_LINES, array());
	$s = pg_ltd_state_line($s, 'made', 'd');
	pg_assert_same(PG_LTD_REPORT_LINES, count($s['lines']));
	pg_assert_same(1, $s['more']);
}

function test_ltdr_fold_body_classes()
{
	$t = pg_ltd_fold_body_classes(array('type' => 'root', 'props' => array('cssClass' => 'home  wide')), ' wide dark ');
	pg_assert_same('wide dark home', $t['props']['cssClass']);
	$t = pg_ltd_fold_body_classes(array('type' => 'root'), 'x');
	pg_assert_same('x', $t['props']['cssClass']);
	$same = array('type' => 'root', 'props' => array());
	pg_assert_same($same, pg_ltd_fold_body_classes($same, ''));
}

function test_ltdr_shared_ids_direct_only()
{
	$tree = array('type' => 'root', 'children' => array(
		array('type' => 'shared_ref', 'props' => array('sharedId' => 4), 'children' => array(
			array('type' => 'shared_ref', 'props' => array('sharedId' => 8), 'children' => array()))),
		array('type' => 'semantic', 'children' => array(array('type' => 'shared_ref', 'props' => array('sharedId' => '4')))),
		array('type' => 'shared_ref', 'props' => array('sharedId' => 0)),
	));
	pg_assert_same(array(4), pg_ltd_shared_ids($tree));
}

function test_ltdr_wiring()
{
	$job = (string)pg_test_read_source(PG_FUNCTIONS_DIR . '/job.php');
	pg_assert_same(true, strpos($job, "'/data/temp/legacy_to_designer.json'") !== false, 'the job checks the cursor file before loading the run');
	pg_assert_same(true, strpos($job, 'pg_ltd_job_tick(pg_cron_time_left(20))') !== false);
	pg_assert_same(PG_FUNCTIONS_DIR . '/data/temp/legacy_to_designer.json', pg_ltd_state_path());
	$screen = (string)pg_test_read_source(PG_FUNCTIONS_DIR . '/legacy_to_designer.php');
	pg_assert_same(true, strpos($screen, 'session_write_close()') < strpos($screen, 'pg_ltd_run(8)'), 'the session is closed before a step');
	pg_assert_same(true, strpos($screen, 'hash_equals(') < strpos($screen, 'pg_ltd_run(8)'), 'the token is checked before a step');
	$run = (string)pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/legacy_to_designer_run.php');
	pg_assert_same(true, strpos($run, "GET_LOCK(CONCAT('pg_ltd_', MD5(DATABASE())), 0)") !== false);
}

function test_ltdr_set_steps()
{
	pg_assert_same(array('regions', 'design', 'page_regions', 'frame', 'page_parts', 'types'), pg_ltd_steps());
	pg_assert_same(array('set_design', 'regions', 'set_pages', 'frame', 'page_parts', 'types'), pg_ltd_steps(true));
}

function test_ltdr_state_new_with_sets()
{
	$set = array('key' => 'abcdef0123456789', 'name' => 'Home set', 'theme_id' => 4, 'collection' => 'b',
	             'settings' => array('layout_type' => 'system'), 'styles' => array(5, '6', 5), 'pages' => 9);
	$s = pg_ltd_state_new(array(6, 9, 0), array('id' => 1), 1762200000, array($set, array('styles' => array())));
	pg_assert_same(array(5, 6, 9), $s['styles'], 'the set first, a style chosen alone inside it once');
	pg_assert_same(1, count($s['sets']), 'a set with no style is dropped');
	pg_assert_same(array('key' => 'abcdef0123456789', 'name' => 'Home set', 'theme_id' => 4, 'collection' => 'b',
	                     'settings' => array('layout_type' => 'system'), 'styles' => array(5, 6), 'design' => 0), $s['sets'][0]);
	pg_assert_same('set_design', $s['step']);
	pg_assert_same(0, pg_ltd_state_set($s));
	$s['index'] = 2;
	pg_assert_same(-1, pg_ltd_state_set($s));
	$old = pg_ltd_state_new(array(3), array(), 1);
	unset($old['sets']);
	pg_assert_same(-1, pg_ltd_state_set($old), 'a cursor written before sets');
}

function test_ltdr_state_advance_through_a_set()
{
	$s = pg_ltd_state_new(array(9), array(), 1, array(array('name' => 'S', 'styles' => array(5, 6))));
	$seen = array();
	while (!pg_ltd_state_done($s)) {
		$p = pg_ltd_state_progress($s);
		$seen[] = $p['style'] . ':' . $p['step'];
		$s = pg_ltd_state_next($s);
	}
	pg_assert_same(array('5:set_design', '5:regions', '5:set_pages', '5:frame', '5:page_parts', '5:types', '6:set_design', '6:regions', '6:set_pages', '6:frame', '6:page_parts', '6:types',
	                     '9:regions', '9:design', '9:page_regions', '9:frame', '9:page_parts', '9:types'), $seen);
}

function test_ltdr_old_cursor_at_frame_goes_on_to_page_parts()
{
	$s = pg_ltd_state_new(array(3, 4), array(), 1);
	$s['step'] = 'frame';
	$s = pg_ltd_state_next($s);
	pg_assert_same(array(0, 'page_parts'), array($s['index'], $s['step']));
	$s = pg_ltd_state_next($s);
	pg_assert_same(array(0, 'types'), array($s['index'], $s['step']));
	$s = pg_ltd_state_next($s);
	pg_assert_same(array(1, 'regions'), array($s['index'], $s['step']));
}

function test_ltdr_component_region_by_category()
{
	pg_assert_same(array('type' => 'common', 'id' => 12), pg_ltd_component_region('common_region:12'));
	pg_assert_same(array('type' => 'designer', 'id' => 3), pg_ltd_component_region('cregion:3'));
	pg_assert_same(null, pg_ltd_component_region('classic_style:4:top:1'), 'a frame part is not entered');
	pg_assert_same(null, pg_ltd_component_region(''));
	pg_assert_same(null, pg_ltd_component_region('cregion:0'));
	pg_assert_same(null, pg_ltd_component_region('cregion:3x'));
}

function test_ltdr_page_parts_wiring()
{
	$run = (string)pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/legacy_to_designer_run.php');
	$step = substr($run, strpos($run, 'function pg_ltd_run_page_parts('));
	$step = substr($step, 0, strpos($step, "\n}\n"));
	pg_assert_same(true, strpos($step, "pg_collab_may_edit_page('', (int)\$page['page_id'])") !== false, 'a held page keeps its nodes');
	pg_assert_same(true, strpos($step, 'pg_ltd_save_page(') !== false, 'saved as the editor saves');
	pg_assert_same(true, strpos($step, "\$state['origins']") !== false, 'in a set, the style\'s own pages');
	$walk = substr($run, strpos($run, 'function pg_ltd_run_component_parts('));
	$walk = substr($walk, 0, strpos($walk, "\n}\n"));
	pg_assert_same(true, strpos($walk, "created_at >= '\$since'") !== false, 'only components the run made');
	pg_assert_same(true, strpos($walk, 'pg_ltd_component_reaches(') !== false, 'no loop is stored');
	pg_assert_same(true, strpos($walk, 'PG_LTD_PART_LEVELS') !== false);
	$row = substr($run, strpos($run, 'function pg_ltd_widget_row('));
	pg_assert_same(true, strpos(substr($row, 0, 900), 'pg_ltd_widget_row_where(') !== false, 'a resumed step takes the widget made before');
	pg_assert_same(true, strpos(pg_ltd_widget_row_where('{}', 'a-menu-widget', 7), "created_at >= '7'") !== false, 'one this run made');
}

function test_ltdr_state_next_skips()
{
	$s = pg_ltd_state_new(array(9), array(), 1, array(array('name' => 'S', 'styles' => array(5, 6, 7))));
	$s['step'] = 'set_pages';
	$s['skip'] = 'style';
	$s = pg_ltd_state_next($s);
	pg_assert_same(array('done' => 1, 'total' => 4, 'step' => 'set_design', 'style' => 6), pg_ltd_state_progress($s));
	pg_assert_same(false, isset($s['skip']), 'the mark is used once');
	$s['skip'] = 'set';
	$s = pg_ltd_state_next($s);
	pg_assert_same(array('done' => 3, 'total' => 4, 'step' => 'regions', 'style' => 9), pg_ltd_state_progress($s), 'past the rest of the set');
	$s = pg_ltd_state_next($s);
	pg_assert_same('design', $s['step']);
	$s['skip'] = 'set';
	$s = pg_ltd_state_next($s);
	pg_assert_same(true, pg_ltd_state_done($s), 'a style alone is skipped by itself');
}

function test_ltdr_set_design_row()
{
	$set = array('name' => 'Home set', 'theme_id' => 4, 'collection' => '', 'settings' => array('social_networking_position' => 'bottom_left', 'layout_type' => 'custom'));
	$assets = array(
		'css' => array(array('id' => 'a', 'type' => 'external-css', 'content' => '/x.css'),
		               array('id' => 'b', 'type' => 'css', 'content' => 'p{}', 'pages' => array(3), 'styles' => array('Home'))),
		'js'  => array(),
	);
	$row = pg_ltd_set_design_row($set, $assets, array(array('family' => 'Inter')), 7);
	pg_assert_same(0, $row['style_id']);
	pg_assert_same(7, $row['user_id']);
	pg_assert_same('Home set', $row['name']);
	pg_assert_same('legacy', $row['framework']);
	pg_assert_same(4, $row['theme_id']);
	pg_assert_same('a', $row['collection'], 'no collection reads as the default one');
	pg_assert_same('bottom_left', $row['social_networking_position']);
	pg_assert_same('[{"id":"a","type":"external-css","content":"/x.css"},{"id":"b","type":"css","content":"p{}","pages":[3]}]', $row['style_custom_css'], 'the style names of the dry run are not stored');
	pg_assert_same('[]', $row['style_custom_js']);
	pg_assert_same('[{"family":"Inter"}]', $row['style_custom_fonts']);
	pg_assert_same(false, array_key_exists('style_tree_json', $row), 'the pages carry the trees');
}

function test_ltdr_set_wiring()
{
	$screen = (string)pg_test_read_source(PG_FUNCTIONS_DIR . '/legacy_to_designer.php');
	pg_assert_same(true, strpos($screen, 'pg_ltd_run_start(array_keys($chosen), $user, array_keys($chosen_sets), $starters)') !== false, 'Convert passes the chosen sets');
	pg_assert_same(true, strpos($screen, '<input type="hidden" name="sets[]" value="') !== false, 'the Convert form carries the sets the dry run did not skip');
	pg_assert_same(false, strpos($screen, 'A set is shown as a dry run only'), 'no dry-run-only note');
	$run = (string)pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/legacy_to_designer_run.php');
	pg_assert_same(1, preg_match("/case 'set_design':.*case 'set_pages':/s", $run), 'the run step knows the set steps');
	pg_assert_same(true, strpos($run, 'pg_classic_style_convert_folder_pages($style_id, $user, $classes, $design_id)') !== false, 'folder pages go to the design');
	pg_assert_same(true, strpos($run, 'pg_ltd_save_page($design_id, $page, $user)') !== false, 'the pages are saved to the design');
	pg_assert_same(false, strpos($run, 'pg_classic_style_mark_design($style_id', strpos($run, 'function pg_ltd_run_set_pages')), 'a style of a set stays classic');
	$cs = (string)pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/classic_style_design.php');
	pg_assert_same(1, preg_match('/function pg_classic_style_convert_folder_pages\(\$style_id, \$user, \$body_classes = \'\', \$to_style = 0\)/', $cs));
}

function test_ltdr_dry_run_in_toolbar()
{
	$screen = (string)pg_test_read_source(PG_FUNCTIONS_DIR . '/legacy_to_designer.php');
	$bar = strpos($screen, 'pg_screen_toolbar(');
	pg_assert_same(true, $bar !== false);
	$button = strpos($screen, '<button type="submit" form="ltd_dry_run"');
	pg_assert_same(true, $button !== false, 'Dry run submits the form from outside it');
	pg_assert_same(true, strpos($screen, "'primary' => \$toolbar_primary") > $bar, 'Dry run is the primary slot of the toolbar');
	pg_assert_same(1, preg_match('/<form id="ltd_dry_run"[^>]* hidden>/', $screen), 'the token form is hidden, not a second bar');
	pg_assert_same(1, preg_match('/if \(\$report && !\$busy\) \{\s*\$toolbar_primary/', $screen), 'no Dry run while a move runs');
}

function test_ltdr_types_step_reads_what_a_layout_file_drops()
{
	require_once(__DIR__ . '/helpers/source_reader.php');
	// Without 'dropped' a page drawn by its own layout file is never 'convert'.
	pg_assert_same('file', pg_ltd_type_target('Shop', array('kind' => 'catalog_region', 'modified' => true), false)['state']);
	pg_assert_same(true, strpos(pg_test_function_source('pg_ltd_run_types'), 'pg_ltd_type_targets(') !== false, 'the run reads its targets where the dry run does');
	$step = pg_test_function_source('pg_ltd_type_targets');
	$read = strpos($step, 'pg_ltd_type_file_dropped(');
	pg_assert_same(true, $read !== false, 'the run reads what the layout file drops, as the dry run does');
	pg_assert_same(true, $read < strpos($step, 'pg_ltd_type_target('), 'before the target is decided');
}

function test_ltdr_set_pages_keeps_origins_before_moving()
{
	require_once(__DIR__ . '/helpers/source_reader.php');
	$step = pg_test_function_source('pg_ltd_run_set_pages');
	$write = strpos($step, 'pg_ltd_state_write($state)');
	pg_assert_same(true, $write !== false, 'the cursor is written inside the step');
	pg_assert_same(true, $write < strpos($step, 'pg_ltd_save_page('), 'a page\'s origin is kept before it moves');
	$folder = strpos($step, 'pg_classic_style_convert_folder_pages(');
	$last = strrpos(substr($step, 0, $folder), 'pg_ltd_state_write($state)');
	pg_assert_same(true, $last !== false && $last > strpos($step, 'pg_classic_style_folder_pages('), 'and the folder pages\' before they move');
	$s = pg_ltd_state_origin(pg_ltd_state_new(array(), array(), 1), 8, 3, true);
	pg_assert_same(array('8' => array(3, 1)), $s['origins']);
}

function test_ltdr_type_kept_reason()
{
	$file = array('kind' => 'catalog_region', 'state' => 'convert', 'file' => true);
	$starters = array('catalog_region' => array('type' => 'root', 'children' => array()));
	pg_assert_same(true, strpos(pg_ltd_type_kept_reason($file, array(), 'Shop'), 'did not come with Convert') !== false, 'a layout file page with no starter: the starter is named');
	pg_assert_same(true, strpos(pg_ltd_type_kept_reason($file, $starters, 'Shop'), 'pieces that have no design element') !== false, 'with its starter: the file dropped a piece');
	pg_assert_same(true, strpos(pg_ltd_type_kept_reason(array('kind' => 'catalog_region', 'state' => 'convert'), $starters, 'Shop'), 'did not come with Convert') !== false);
	pg_assert_same(true, strpos(pg_ltd_type_kept_reason($file, array(), 'Shop'), '"Shop"') === 0);
}

function test_ltdr_a_step_that_never_finishes_is_given_up()
{
	$s = pg_ltd_state_new(array(4, 8), array(), 1);
	$s = pg_ltd_state_advance($s);
	pg_assert_same(null, pg_ltd_state_give_up($s), 'a step not started yet runs');
	for ($i = 1; $i < PG_LTD_STEP_TRIES; $i++) {
		$s = pg_ltd_state_attempt($s);
		pg_assert_same(null, pg_ltd_state_give_up($s), 'a request that ended inside the step runs it again: ' . $i);
	}
	pg_assert_same(PG_LTD_STEP_TRIES - 1, $s['attempt']['n']);
	$s = pg_ltd_state_attempt($s);
	$after = pg_ltd_state_give_up($s);
	pg_assert_same(true, is_array($after), 'the last start that ended inside the step gives it up');
	pg_assert_same(array('done' => 1, 'total' => 2, 'step' => 'regions', 'style' => 8), pg_ltd_state_progress($after), 'the style is skipped');
	pg_assert_same(1, $after['counts']['failed']);
	pg_assert_same(4, $after['lines'][0]['style'], 'the line names the style given up');
	pg_assert_same(false, isset($after['attempt']), 'the next style starts its count afresh');
}

function test_ltdr_attempts_count_one_step_only()
{
	$s = pg_ltd_state_new(array(4), array(), 1);
	$s = pg_ltd_state_attempt(pg_ltd_state_attempt($s));
	pg_assert_same(2, $s['attempt']['n']);
	$s = pg_ltd_state_advance($s);
	$s = pg_ltd_state_attempt($s);
	pg_assert_same(array('at' => '0:design', 'n' => 1), $s['attempt'], 'a new step counts from one');
}

function test_ltdr_a_set_design_that_never_finishes_skips_the_set()
{
	$s = pg_ltd_state_new(array(9), array(), 1, array(array('name' => 'S', 'styles' => array(5, 6))));
	for ($i = 0; $i < PG_LTD_STEP_TRIES; $i++) $s = pg_ltd_state_attempt($s);
	$after = pg_ltd_state_give_up($s);
	pg_assert_same(array('done' => 2, 'total' => 3, 'step' => 'regions', 'style' => 9), pg_ltd_state_progress($after));
}

function test_ltdr_run_counts_starts_and_survives_a_throw()
{
	$code = (string)pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/legacy_to_designer_run.php');
	$body = substr($code, strpos($code, 'function pg_ltd_run($budget)'));
	$body = substr($body, 0, strpos($body, 'function pg_ltd_job_tick('));
	pg_assert_same(true, strpos($body, 'pg_ltd_state_give_up($state)') !== false, 'a step started too often is given up');
	pg_assert_same(true, strpos($body, '$state = pg_ltd_state_attempt($state);') < strpos($body, 'pg_ltd_run_step($state, $user)'), 'the start is counted before the step');
	pg_assert_same(true, strpos($body, 'catch (Throwable $') !== false, 'a throw releases the lock');
}

function test_ltdr_body_classes_missing()
{
	pg_assert_same(false, pg_ltd_body_classes_missing(array('type' => 'root'), ''));
	pg_assert_same(true, pg_ltd_body_classes_missing(array('type' => 'root'), 'dark'));
	pg_assert_same(true, pg_ltd_body_classes_missing(array('type' => 'root', 'props' => array('cssClass' => 'wide')), 'dark wide'));
	pg_assert_same(false, pg_ltd_body_classes_missing(array('type' => 'root', 'props' => array('cssClass' => 'wide  dark x')), ' dark  wide '), 'order and spaces do not count');
	pg_assert_same(true, pg_ltd_body_classes_missing(array('type' => 'root', 'props' => 'bad'), 'dark'));
	pg_assert_same(false, pg_ltd_body_classes_missing(null, 'dark'));
}

function test_ltdr_design_step_puts_body_classes_on_pages_that_had_a_tree()
{
	$code = (string)pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/legacy_to_designer_run.php');
	$body = substr($code, strpos($code, 'function pg_ltd_run_design('));
	$body = substr($body, 0, strpos($body, 'function pg_ltd_run_page_regions('));
	pg_assert_same(true, strpos($body, 'pg_ltd_body_classes_missing(') !== false, 'a page with its own tree gets the classes before the column is cleared');
	pg_assert_same(true, strpos($body, 'if ($classes !== \'\' && !$classes_left)') !== false, 'a page that could not take them keeps them on the design');
}

// The regions step in a fresh PHP that loaded only functions.php and the
// run's file, as the general job does: the common region converter must be
// there when the step reaches it, not only when an earlier step loaded it.
function test_ltdr_regions_step_loads_its_converter()
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		pg_assert_same(true, true, 'PHP cannot be started again here');
		return;
	}
	$file = @tempnam(sys_get_temp_dir(), 'pgltdr');
	pg_assert_same(true, $file !== false, 'a temporary file');
	if ($file === false) return;

	$script = <<<'PHP'
require $pg_dir . '/functions.php';
require_once PG_FUNCTIONS_DIR . '/includes/fn/legacy_to_designer_run.php';
$before = function_exists('pg_common_region_component');
$state = pg_ltd_state_new(array(1), array('id' => 1, 'username' => 'a'), 1);
$state = pg_ltd_run_regions($state, array('style_code' => '<html><body><p>x</p></body></html>'), array('id' => 1, 'role' => 0));
echo json_encode(array('before' => $before, 'after' => function_exists('pg_common_region_component'), 'step' => $state['step']));
PHP;
	file_put_contents($file, '<?php' . "\n" . '$pg_dir = ' . var_export(PG_FUNCTIONS_DIR, true) . ";\n" . $script . "\n");

	$lines = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -d error_reporting=-1 ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	@unlink($file);

	$out = json_decode(implode("\n", $lines), true);
	pg_assert_same(0, $code, implode("\n", $lines));
	pg_assert_same(array('before' => false, 'after' => true, 'step' => 'regions'), $out, 'the converter is loaded by the step itself');
}

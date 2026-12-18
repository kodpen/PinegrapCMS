<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for Find & Replace over a visual design's own tree
 * (style.style_tree_json, includes/fn/tree_search.php): the scope lists a
 * design some of whose pages have no tree of their own, and a replace writes
 * the design as the designer's save does (tree, style_code drawn again) and
 * draws again, with a revision, each page drawn from it, never a page that
 * holds its own tree.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/tree_search.php');

// The scope's rows: visual designs with a tree that a page, outside the
// Recycle Bin, draws because it has no tree of its own.
function test_tree_search_design_where()
{
	$where = pg_tree_search_design_where(' AND (page.page_folder NOT IN (5))');

	pg_assert_contains("style.style_layout = 'visual_designer'", $where, 'visual designs only');
	pg_assert_contains("style.style_tree_json <> ''", $where, 'a design with a tree');
	pg_assert_contains('EXISTS (SELECT 1 FROM page WHERE page.page_style = style.style_id', $where, 'one of its pages');
	pg_assert_contains("(page.page_tree_json IS NULL OR page.page_tree_json = '')", $where, 'a page without its own tree');
	pg_assert_contains('AND (page.page_folder NOT IN (5))', $where, 'the Recycle Bin left out');
}

// The pages a design's tree is drawn on: those without a tree of their own.
function test_tree_search_design_pages()
{
	$pages = pg_tree_search_design_pages(array(
		array('page_id' => 7, 'page_name' => 'home', 'page_tree_json' => ''),
		array('page_id' => 8, 'page_name' => 'about', 'page_tree_json' => null),
		array('page_id' => 9, 'page_name' => 'contact', 'page_tree_json' => '{"type":"root"}'),
		array('page_id' => 10, 'page_name' => 'blank', 'page_tree_json' => '  '),
	));

	pg_assert_same(array(7, 8, 10), array_map(function ($page) { return (int) $page['page_id']; }, $pages));
}

// The screen lists the design scope and writes it with the design's writer.
function test_tree_search_design_scope_in_screen()
{
	$far = file_get_contents(dirname(__DIR__) . '/pinegrap/find_and_replace.php');

	pg_assert_true(strpos($far, "\$all_table_defs['style_tree']") !== false, 'Find & Replace lists visual designs');
	pg_assert_true(strpos($far, "'tree'         => 'style'") !== false, 'read as a tree');
	pg_assert_true(strpos($far, 'pg_tree_search_design_where(') !== false, 'designs drawn on a page');
	pg_assert_true(strpos($far, 'pg_tree_search_save_design(') !== false, 'written as a design');
}

// Runs pg_tree_search_save_design() in a PHP process of its own on a fake
// database: design 4 with pages 7 and 8 drawn from its tree and page 9 with
// its own. $held names a page open in the designer. Answers what was saved.
function tree_search_design_run($held = 0)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgtsdesign');

	if ($file === false) {
		return null;
	}

	$script = '<?php' . "\n"
		. 'define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . ');' . "\n"
		. '$GLOBALS["held"] = ' . (int) $held . ';' . "\n"
		. <<<'PHP'
$GLOBALS['written'] = array();
$GLOBALS['saved'] = null;
$GLOBALS['seeded'] = array();
$GLOBALS['revisions'] = array();
$GLOBALS['owner'] = array();
$GLOBALS['audit'] = array();

function db_item($sql)
{
	if (strpos($sql, 'FROM style') !== false) {
		return array('style_id' => 4, 'style_name' => 'Main', 'style_tree_json' => '{"type":"root"}',
			'theme_id' => 2, 'additional_body_classes' => 'dark', 'collection' => 'b', 'style_head' => '<meta x>',
			'style_empty_cell_width_percentage' => '10');
	}
	return null;
}

function db_items($sql)
{
	if (strpos($sql, 'FROM page') !== false) {
		return array(
			array('page_id' => 7, 'page_name' => 'home', 'page_tree_json' => ''),
			array('page_id' => 8, 'page_name' => 'about', 'page_tree_json' => null),
			array('page_id' => 9, 'page_name' => 'contact', 'page_tree_json' => '{"type":"root","children":[]}'),
		);
	}
	return array();
}

function db_q($sql, $params = array())
{
	$GLOBALS['written'][] = array(preg_replace('/\s+/', ' ', trim($sql)), $params);
	return true;
}

function pg_designer_tree_encode($tree) { return json_encode($tree); }
function generate_style_code_from_tree($tree, $name, $classes) { return '<main data-page="' . $name . '" class="' . $classes . '">' . $tree['children'][0]['props']['text'] . '</main>'; }
function save_system_style($data) { $GLOBALS['saved'] = $data; return (int) $data['style_id']; }
function pg_collab_may_edit_page($session_key, $page_id) { return (int) $page_id !== (int) $GLOBALS['held']; }
function pg_page_revision_seed($page_id) { $GLOBALS['seeded'][] = (int) $page_id; return 1; }
function pg_page_revision_record($page_id, $style_id, $tree_json, $code, $user_id, $source) { $GLOBALS['revisions'][] = array($page_id, $style_id, $tree_json, $code, $user_id, $source); return 2; }
function pg_tr_owner_saved($kind, $id) { $GLOBALS['owner'][] = $kind . ':' . $id; }
function pg_audit_fetch($table, $id) { return array('before' => $table . ':' . $id); }
function pg_audit_record($action, $table, $id, $before) { $GLOBALS['audit'][] = array($action, $table, $id); }

require_once(PG_FUNCTIONS_DIR . '/includes/fn/tree_search.php');

$tree = array('type' => 'root', 'props' => array(), 'children' => array(
	array('type' => 'content', 'props' => array('contentType' => 'heading', 'text' => 'Visiting hours'), 'children' => array()),
));

$result = pg_tree_search_save_design(4, $tree, 3);

echo json_encode(array(
	'result' => $result,
	'saved' => $GLOBALS['saved'],
	'written' => $GLOBALS['written'],
	'seeded' => $GLOBALS['seeded'],
	'revisions' => $GLOBALS['revisions'],
	'owner' => $GLOBALS['owner'],
	'audit' => $GLOBALS['audit'],
));
PHP;

	file_put_contents($file, $script);
	$out = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1', $out);
	@unlink($file);

	$decoded = json_decode(implode("\n", $out), true);
	pg_assert_true(is_array($decoded), 'the fake run answered: ' . implode("\n", $out));

	return is_array($decoded) ? $decoded : null;
}

// The design is written through the designer's own save with its stored
// settings, and its tree is the replaced one.
function test_tree_search_save_design_writes_the_design()
{
	$run = tree_search_design_run();

	if ($run === null) {
		return;
	}

	pg_assert_true($run['result'], 'saved');
	pg_assert_same(4, $run['saved']['style_id']);
	pg_assert_same(3, $run['saved']['user_id'], 'the user who replaced');
	pg_assert_same('Main', $run['saved']['name']);
	pg_assert_same('dark', $run['saved']['additional_body_classes'], 'settings kept');
	pg_assert_same('b', $run['saved']['collection']);
	pg_assert_same(2, (int) $run['saved']['theme_id']);
	pg_assert_same('<meta x>', $run['saved']['style_head']);
	pg_assert_same('10', $run['saved']['style_empty_cell_width_percentage']);
	pg_assert_contains('Visiting hours', $run['saved']['style_tree_json'], 'the replaced tree');
	pg_assert_false(array_key_exists('style_custom_css', $run['saved']), 'assets left alone');
	pg_assert_same(array(array('update', 'style', 4)), $run['audit'], 'one trail line as a designer save');
}

// Each page drawn from the design gets its body drawn again and a revision;
// the page with its own tree is not written (Designer Pages owns it).
function test_tree_search_save_design_draws_its_pages()
{
	$run = tree_search_design_run();

	if ($run === null) {
		return;
	}

	pg_assert_same(array(7, 8), $run['seeded'], 'the state before is kept first');

	$pages = array();
	foreach ($run['written'] as $write) {
		if (strpos($write[0], 'UPDATE page SET page_tree_code') === 0) {
			$pages[(int) end($write[1])] = $write[1][0];
		}
	}
	pg_assert_same(array(7, 8), array_keys($pages), 'the page with its own tree is not touched');
	pg_assert_same('<main data-page="home" class="dark">Visiting hours</main>', $pages[7], 'drawn with its own name');

	pg_assert_same(2, count($run['revisions']));
	pg_assert_same(7, (int) $run['revisions'][0][0]);
	pg_assert_same(4, (int) $run['revisions'][0][1], 'the design');
	pg_assert_contains('Visiting hours', $run['revisions'][0][2], 'the replaced tree');
	pg_assert_same('publish', $run['revisions'][1][5]);
	pg_assert_same(array('page:7', 'page:8'), $run['owner'], 'translations see the change');
}

// A page drawn from the design open in the designer: its next save would
// write the old words as its own tree, so nothing is written.
function test_tree_search_save_design_held_page()
{
	$run = tree_search_design_run(8);

	if ($run === null) {
		return;
	}

	pg_assert_false($run['result'], 'refused');
	pg_assert_same(null, $run['saved'], 'the design is not written');
	pg_assert_same(array(), $run['written'], 'no page is written');
	pg_assert_same(array(), $run['revisions']);
}

<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Migration screen's design carry (includes/fn/site_migration.php):
 * the skipped folder subtrees, the managed file names of a design, the
 * check of a received design and which classic rows a design run leaves out.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_site_migration_folder_subtrees()
{
	$rows = array(
		array('folder_id' => 1, 'folder_parent' => 0),
		array('folder_id' => 2, 'folder_parent' => 1),
		array('folder_id' => 3, 'folder_parent' => 2),
		array('folder_id' => 4, 'folder_parent' => 1),
		array('folder_id' => 5, 'folder_parent' => 4),
		array('folder_id' => 6, 'folder_parent' => 1),
	);

	pg_assert_same(array(2 => true, 3 => true), pg_migration_folder_subtrees($rows, array(2)), 'a root and the folder below it');
	pg_assert_same(array(2 => true, 3 => true, 4 => true, 5 => true), pg_migration_folder_subtrees($rows, array(2, 4, 0)), 'two roots; 0 (no such folder) is ignored');
	pg_assert_same(array(), pg_migration_folder_subtrees($rows, array(0, -1)), 'nothing to skip');
	pg_assert_same(array(2 => true, 3 => true), pg_migration_folder_subtrees($rows, array(3, 2)), 'a root inside another root is not listed twice');

	// A broken parent chain (a folder its own grandchild) ends.
	$loop = array(array('folder_id' => 7, 'folder_parent' => 8), array('folder_id' => 8, 'folder_parent' => 7));
	pg_assert_same(array(7 => true, 8 => true), pg_migration_folder_subtrees($loop, array(7)));
}

function test_site_migration_design_file_names()
{
	$css = json_encode(array(
		array('type' => 'external-css', '_file' => true, 'name' => 'site.css', 'content' => '/site.css'),
		array('type' => 'css', 'name' => 'inline.css', 'content' => 'body{}'),
		array('type' => 'external-css', 'content' => 'https://cdn.example.com/x.css'),
		array('type' => 'external-css', '_file' => true, 'name' => '../config.php'),
		array('type' => 'external-css', '_file' => true, 'name' => '.htaccess.css'),
	));
	$js = json_encode(array(
		array('type' => 'external-js', '_file' => true, 'name' => 'app.js'),
		array('type' => 'external-js', '_file' => true, 'name' => 'site.css'),
		array('type' => 'external-js', '_file' => true, 'name' => 'data.JSON'),
	));

	pg_assert_same(array('site.css', 'app.js', 'data.JSON'), pg_migration_design_file_names($css, $js), 'managed entries only, each once, no path or hidden name');
	pg_assert_same(array(), pg_migration_design_file_names('', 'not json'));
}

function test_site_migration_design_entry()
{
	$tree = array('type' => 'root', 'children' => array());
	$good = array(
		'name' => ' Shop ',
		'template' => array(
			'name' => 'Old',
			'pages' => array(array('key' => 'home', 'tree' => $tree)),
			'widgets' => array('cart' => array('tree' => $tree, 'config' => array())),
		),
		'files' => array(
			array('name' => 'site.css', 'content' => 'a{}'),
			array('name' => 'evil.php', 'content' => '<?php'),
			array('name' => 'sub/site.css', 'content' => 'a{}'),
			array('name' => 'n.js', 'content' => array()),
		),
	);
	$entry = pg_migration_design_entry($good);
	pg_assert_same('Shop', $entry['name']);
	pg_assert_same('Shop', $entry['template']['name'], 'the design keeps its own name');
	pg_assert_same(array(array('name' => 'site.css', 'content' => 'a{}')), $entry['files'], 'only managed design files');

	pg_assert_same(null, pg_migration_design_entry(array('name' => 'x')), 'no template');
	pg_assert_same(null, pg_migration_design_entry(array('template' => array('pages' => array()))), 'no pages');
	pg_assert_same(null, pg_migration_design_entry(array('template' => array('pages' => array(array('key' => 'a', 'tree' => 'x'))))), 'a page without a tree');
	$starter = $good;
	$starter['template']['widgets']['cart']['tree'] = 'starter';
	pg_assert_same(null, pg_migration_design_entry($starter), 'a widget left to the editor cannot be installed on the server');
	$noname = $good;
	unset($noname['name']);
	pg_assert_same('Old', pg_migration_design_entry($noname)['name'], 'the template name when the entry has none');
}

// The target writes each received managed file into the files directory
// under its own name (pg_migration_write_design_files()), so a name the
// upload rule refuses ("shell.php.js", which some servers run as PHP) is
// dropped with the entry check, as it is from the asset lists.
function test_site_migration_design_entry_refused_file_names()
{
	$tree = array('type' => 'root', 'children' => array());
	$entry = pg_migration_design_entry(array(
		'template' => array('pages' => array(array('key' => 'home', 'tree' => $tree))),
		'files' => array(
			array('name' => 'shell.php.js', 'content' => '<?php echo 1;'),
			array('name' => 'x.phtml.css', 'content' => 'a{}'),
			array('name' => 'site.css', 'content' => 'a{}'),
		),
	));
	pg_assert_same(array(array('name' => 'site.css', 'content' => 'a{}')), $entry['files'], 'a refused extension inside the name is dropped');
}

// The install writes every css/js/json asset of the template's lists to
// FILE_DIRECTORY_PATH under its own name (pg_designer_sync_asset_files()), so
// a name the source site sends with a folder in it, a leading dot or a
// refused extension inside it is dropped from the lists before anything is
// stored.
function test_site_migration_design_entry_asset_names()
{
	$tree = array('type' => 'root', 'children' => array());
	$css = array(
		array('id' => 'a', 'type' => 'css', 'name' => 'User Styles', 'content' => 'a{}'),
		array('id' => 'b', 'type' => 'css', 'name' => 'site.css', 'content' => 'b{}'),
		array('id' => 'c', 'type' => 'css', 'name' => '../../index.css', 'content' => 'c{}'),
		array('id' => 'd', 'type' => 'css', 'name' => 'sub\\x.css', 'content' => 'd{}'),
		array('id' => 'e', 'type' => 'external-css', 'name' => '../cdn.css', 'content' => 'https://cdn.example.com/x.css'),
	);
	$js = array(
		array('id' => 'f', 'type' => 'js', 'name' => 'app.js', 'content' => 'f()'),
		array('id' => 'g', 'type' => 'js', 'name' => '../../../pinegrap/assets/js/backend.min.js', 'content' => 'g()'),
		array('id' => 'h', 'type' => 'js', 'name' => 'shell.php.js', 'content' => 'h()'),
		array('id' => 'i', 'type' => 'json', 'name' => '.hidden.json', 'content' => '{}'),
		array('id' => 'j', 'type' => 'json', 'name' => 'data.JSON', 'content' => '{}'),
	);
	$entry = pg_migration_design_entry(array('template' => array(
		'name' => 'Shop',
		'pages' => array(array('key' => 'home', 'tree' => $tree)),
		'assets' => array('css' => json_encode($css), 'js' => json_encode($js), 'head' => '<meta>'),
	)));
	$ids = function ($json) {
		return array_map(function ($a) { return $a['id']; }, json_decode($json, true));
	};

	pg_assert_same(array('a', 'b', 'e'), $ids($entry['template']['assets']['css']), 'a css asset named with a path is dropped; an inline one without a file name and an external one stay');
	pg_assert_same(array('f', 'j'), $ids($entry['template']['assets']['js']), 'a path, a refused extension and a hidden name are dropped');
	pg_assert_same('<meta>', $entry['template']['assets']['head'], 'the other assets are left as they are');

	// A list that is not JSON is not a list the install writes from.
	$odd = pg_migration_design_entry(array('template' => array(
		'pages' => array(array('key' => 'home', 'tree' => $tree)),
		'assets' => array('css' => 'not json', 'js' => array('x')),
	)));
	pg_assert_same('', $odd['template']['assets']['css']);
	pg_assert_same('', $odd['template']['assets']['js']);
}

// Installing a design writes each inline css/js/json asset to the files
// directory under its own name (pg_designer_sync_asset_files()): an asset
// named like a file this site already has ("custom.css" of another design)
// overwrote it. A taken name is renamed in the list first; the page prints
// an inline asset from the list, so only the file's name changes.
function test_site_migration_design_asset_free_names()
{
	$css = json_encode(array(
		array('id' => 'a', 'type' => 'css', 'name' => 'custom.css', 'content' => 'a{}'),
		array('id' => 'b', 'type' => 'css', 'name' => 'User Styles', 'content' => 'b{}'),
		array('id' => 'c', 'type' => 'external-css', '_file' => true, 'name' => 'site.css', 'content' => '/site.css'),
		array('id' => 'd', 'type' => 'css', 'name' => 'free.css', 'content' => 'd{}'),
	));
	$taken = array('custom.css' => true, 'custom-2.css' => true, 'site.css' => true);
	$is_taken = function ($name) use ($taken) {
		return isset($taken[strtolower($name)]);
	};
	$out = json_decode(pg_migration_design_asset_free_names($css, $is_taken), true);
	pg_assert_same('custom-3.css', $out[0]['name'], 'a taken inline asset gets the next free name');
	pg_assert_same('User Styles', $out[1]['name'], 'an entry without a file name is not a file');
	pg_assert_same('site.css', $out[2]['name'], 'a managed file is written by its own rule');
	pg_assert_same('free.css', $out[3]['name']);

	// Two assets of one design with one name do not share a file either.
	$twice = json_encode(array(
		array('type' => 'js', 'name' => 'app.js', 'content' => 'a()'),
		array('type' => 'js', 'name' => 'APP.js', 'content' => 'b()'),
	));
	$none = function ($name) { return false; };
	$out = json_decode(pg_migration_design_asset_free_names($twice, $none), true);
	pg_assert_same(array('app.js', 'APP-2.js'), array($out[0]['name'], $out[1]['name']));

	pg_assert_same('', pg_migration_design_asset_free_names('', $none), 'no list');
	pg_assert_same($css, pg_migration_design_asset_free_names($css, $none), 'nothing taken: the list is kept byte for byte');
}

// A design whose install fails takes back what it wrote; its managed files
// were written before the install and stayed in the file manager. They are
// written once the install has worked.
function test_site_migration_design_files_written_after_install()
{
	$mig = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/site_migration.php');
	$start = strpos($mig, 'function pg_migration_import_design(');
	pg_assert_true($start !== false);
	$body = substr($mig, $start);
	$install = strpos($body, 'pg_design_template_install(');
	$failed = strpos($body, "if (empty(\$installed['ok']))");
	$write = strpos($body, 'pg_migration_write_design_files(');
	pg_assert_true($install !== false && $failed !== false && $write !== false);
	pg_assert_true($write > $failed, 'the files are written after a successful install');
}

// The classic copy writes each page's page type properties as the source
// sent them: every key became a column of the INSERT (a newer source's
// extra column stopped the run with "Query failed." after the pages were
// written; a key is never escaped), and the ids in them named the source's
// rows. Only this site's columns go in; a page id is the copied page's or 0,
// any other id 0.
function test_site_migration_page_type_properties()
{
	$props = array(
		'id' => '7',
		'page_id' => '15',
		'next_page_id' => '16',
		'form_item_view_page_id' => '99',
		'contact_group_id' => '3',
		'order_by_1_form_field_id' => '12',
		'collection' => 'b',
		'label' => 'Send',
		'new_column' => 'x',
		'label = 1, page_id' => '1',
		'list' => array('a'),
	);
	$columns = array('id', 'page_id', 'next_page_id', 'form_item_view_page_id', 'contact_group_id', 'order_by_1_form_field_id', 'collection', 'label', 'list');
	$out = pg_migration_page_type_properties($props, $columns, 40, array('15' => 40, '16' => 41));
	pg_assert_same(array(
		'page_id' => 40,
		'next_page_id' => 41,
		'form_item_view_page_id' => 0,
		'contact_group_id' => 0,
		'order_by_1_form_field_id' => 0,
		'collection' => 'b',
		'label' => 'Send',
	), $out);
	pg_assert_same(array('page_id' => 40), pg_migration_page_type_properties('x', $columns, 40, array()), 'no properties');
}

function test_site_migration_rows_carried_by_design()
{
	pg_assert_true(pg_migration_page_carried_by_design(array('visual_design' => 1)), 'a design page never comes as an empty classic page');
	pg_assert_false(pg_migration_page_carried_by_design(array('name' => 'x')), 'an older source marks nothing');

	pg_assert_true(pg_migration_style_carried_by_design(array('layout' => 'visual_designer')));
	pg_assert_false(pg_migration_style_carried_by_design(array('layout' => 'one_column')));
}

function test_site_migration_design_only_folders()
{
	$folders = array(
		array('id' => 10, 'parent_folder_id' => 0),   // design pages only
		array('id' => 11, 'parent_folder_id' => 10),  // empty, below a design folder
		array('id' => 20, 'parent_folder_id' => 0),   // mixed
		array('id' => 21, 'parent_folder_id' => 20),  // design pages only, below a mixed one
		array('id' => 30, 'parent_folder_id' => 0),   // empty
		array('id' => 40, 'parent_folder_id' => 0),   // a classic page deeper down
		array('id' => 41, 'parent_folder_id' => 40),
	);
	$pages = array(
		array('folder_id' => 10, 'visual_design' => 1),
		array('folder_id' => 20, 'visual_design' => 0),
		array('folder_id' => 21, 'visual_design' => 1),
		array('folder_id' => 40, 'visual_design' => 1),
		array('folder_id' => 41),
	);
	$skip = pg_migration_design_only_folder_ids($folders, $pages);
	ksort($skip);
	pg_assert_same(array(10, 11, 21), array_keys($skip));
	pg_assert_same(array(), pg_migration_design_only_folder_ids(array(), $pages), 'no folders');
	pg_assert_same(array(), pg_migration_design_only_folder_ids($folders, array()), 'no pages: every folder stays');
}

function test_site_migration_uses_the_template_export_both_ways()
{
	$mig = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/site_migration.php');
	pg_assert_contains("pg_design_template_build((int)\$s['style_id']", $mig, 'the source builds a design with the template export');
	pg_assert_contains("'explicit_trees' => true", $mig, 'a widget placeholder stays a tree, so the server can install it');
	pg_assert_contains('pg_design_template_install(', $mig, 'the target installs it the way a template is installed');

	$dtc = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/design_templates_custom.php');
	pg_assert_contains('$built = pg_design_template_build($style_id, $meta);', $dtc, 'turning a design into a template uses the same builder');

	$dsg = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/designer.php');
	pg_assert_contains('pg_design_template_custom_get($id)', $dsg, 'a template written in this request is found past the cached list');

	$actions = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/panel/actions.php');
	pg_assert_contains("'get_designs' => array('file' => 'designer.php', 'handler' => 'pg_panel_get_designs', 'exempt' => false, 'token' => false, 'write' => false)", $actions, 'designers and administrators only, read-only');

	$content = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/panel/content.php');
	pg_assert_same(2, substr_count($content, "pg_migration_skipped_folders_sql("), 'get_folders and get_pages leave the bin, drafts and Workspace out');
}

// A managed JSON file of a design is kept in the asset list with its content
// (the page prints it inline), so the install writes it into the files
// directory itself (pg_designer_sync_asset_files()). On a target with a file
// of that name the install overwrote it; on a fresh target the Migration then
// found the name taken and named the file as "not copied", its row outside
// the top folder and not a design file. Its name is made free first, like an
// inline asset's, and the install's file is the one the Migration keeps.
function test_site_migration_design_managed_json_free_names()
{
	$js = json_encode(array(
		array('id' => 'a', 'type' => 'json', '_file' => true, 'name' => 'data.json', 'content' => '{"a":1}'),
		array('id' => 'b', 'type' => 'external-js', '_file' => true, 'name' => 'app.js', 'content' => '/app.js'),
		array('id' => 'c', 'type' => 'json', '_file' => true, 'name' => 'free.json', 'content' => '{}'),
	));
	$taken = array('data.json' => true, 'app.js' => true);
	$is_taken = function ($name) use ($taken) {
		return isset($taken[strtolower($name)]);
	};
	$out = json_decode(pg_migration_design_asset_free_names($js, $is_taken), true);
	pg_assert_same('data-2.json', $out[0]['name'], 'a managed JSON file the install writes never takes a used name');
	pg_assert_same('app.js', $out[1]['name'], 'a managed CSS or JS file is written by the Migration and keeps its name');
	pg_assert_same('free.json', $out[2]['name']);

	pg_assert_same(array('data-2.json', 'free.json'), pg_migration_design_managed_json_names('', json_encode($out)), 'the managed JSON files the install writes');
	pg_assert_same(array(), pg_migration_design_managed_json_names('x', ''), 'no list');
}

// The install writes the managed JSON files: the Migration does not write
// them again, and records the install's file as a design file instead.
function test_site_migration_managed_json_left_to_the_install()
{
	$mig = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/site_migration.php');
	$start = strpos($mig, 'function pg_migration_import_design(');
	$body = substr($mig, $start);
	pg_assert_contains('pg_migration_design_managed_json_names(', $body, 'the managed JSON files are left out of the files the Migration writes');
	pg_assert_contains('pg_migration_mark_design_files(', $body, 'and recorded as design files once the install wrote them');
	$from = strpos($mig, 'function pg_migration_write_design_files(');
	$write = substr($mig, $from, strpos($mig, 'function pg_migration_mark_design_files(') - $from);
	pg_assert_contains('file_exists(FILE_DIRECTORY_PATH', $write, 'a file on disk without a row is not overwritten');
}

// A carried design never keeps a source page or folder number that is not
// one of its own placeholders: a page the classic copy carried in the same
// run gets this site's number, any other is dropped (0) and the dropped
// links are counted.
function test_site_migration_design_source_ids()
{
	$link = function ($page_id) {
		return array('type' => 'link', 'props' => array(
			'href' => '/about',
			'_bindings' => array('href' => 'page_link'),
			'_bindParams' => array('href' => array('page_id' => $page_id, 'params' => array())),
		));
	};
	$tpl = array(
		'pages' => array(
			array('key' => 'home', 'tree' => array('type' => 'body', 'props' => array(), 'children' => array(
				$link(12),
				$link('40'),
				$link('{{tab:contact}}'),
				$link(0),
				array('type' => 'input', 'props' => array('_cf' => array('ref' => 12, 'upload_folder_id' => 7))),
				array('type' => 'input', 'props' => array('_cf' => array('ref' => '{{tab:contact}}', 'upload_folder_id' => '{{folder:blog}}'))),
			)),
				'form' => array('notify_page_id' => 40, 'confirm_page_id' => 12, 'confirmation_page_id' => '{{tab:thanks}}'),
				'comments' => array('email_page' => 12)),
		),
		'widgets' => array(
			'list' => array('config' => array('regionType' => 'form_list_view', 'form_id' => 12, 'detail_page_id' => 99, 'folder_id' => 8), 'tree' => array('type' => 'div', 'props' => array(), 'children' => array($link(99)))),
			'menu' => array('config' => array(), 'tree' => 'starter'),
		),
		'shared' => array(
			'footer' => array('name' => 'Footer', 'tree' => array('type' => 'shared_ref', 'props' => array('templateShared' => 'x', '_place' => array('l' => $link(12)['props'])), 'children' => array())),
		),
	);
	$out = pg_migration_design_source_ids($tpl, array(12 => 512), array(7 => 707));
	$kids = $out['template']['pages'][0]['tree']['children'];
	pg_assert_same(512, $kids[0]['props']['_bindParams']['href']['page_id'], 'a page carried by the classic copy gets this site\'s number');
	pg_assert_same(0, $kids[1]['props']['_bindParams']['href']['page_id'], 'a page not carried is dropped');
	pg_assert_same('/about', $kids[1]['props']['href'], 'the link keeps its fallback address');
	pg_assert_same('{{tab:contact}}', $kids[2]['props']['_bindParams']['href']['page_id'], 'a placeholder is left untouched');
	pg_assert_same(0, $kids[3]['props']['_bindParams']['href']['page_id'], 'no page stays no page');
	pg_assert_same(512, $kids[4]['props']['_cf']['ref'], 'a reference field\'s form');
	pg_assert_same(707, $kids[4]['props']['_cf']['upload_folder_id'], 'an upload folder carried by the classic copy');
	pg_assert_same('{{tab:contact}}', $kids[5]['props']['_cf']['ref']);
	pg_assert_same('{{folder:blog}}', $kids[5]['props']['_cf']['upload_folder_id']);
	$page = $out['template']['pages'][0];
	pg_assert_same(array('notify_page_id' => 0, 'confirm_page_id' => 512, 'confirmation_page_id' => '{{tab:thanks}}'), $page['form'], 'a form\'s pages');
	pg_assert_same(512, $page['comments']['email_page'], 'the comments e-mail page');
	$w = $out['template']['widgets'];
	pg_assert_same(array('regionType' => 'form_list_view', 'form_id' => 512, 'detail_page_id' => 0, 'folder_id' => 0), $w['list']['config'], 'a widget\'s settings');
	pg_assert_same(0, $w['list']['tree']['children'][0]['props']['_bindParams']['href']['page_id'], 'a link inside a widget');
	pg_assert_same('starter', $w['menu']['tree']);
	pg_assert_same(512, $out['template']['shared']['footer']['tree']['props']['_place']['l']['_bindParams']['href']['page_id'], 'a component\'s per-place link');
	pg_assert_same(2, $out['links_dropped'], 'the dropped links are counted');

	$same = pg_migration_design_source_ids($tpl, array(), array());
	pg_assert_same(4, $same['links_dropped'], 'with no classic copy every outside link is dropped');
}

// A number of a record the classic copy does not carry (a contact group, a
// product group, a calendar, a form's fee product) never stays: it is dropped
// so the setting reads as not set, and counted; a placeholder stays.
function test_site_migration_design_unmapped_records()
{
	$tpl = array(
		'pages' => array(
			array('key' => 'join', 'tree' => array('type' => 'body', 'props' => array(), 'children' => array(
				array('type' => 'shared_ref', 'props' => array('templateWidget' => 'shop', 'placement' => array('product_group_id' => 31, 'calendar_ids' => array(5, '{{calendar:main}}', 6), 'max_results' => 4)), 'children' => array()),
			)),
				'form' => array('contact_group_id' => 9, 'payment' => array('product_id' => 77, 'amount_source' => 'product'))),
			array('key' => 'news', 'tree' => array('type' => 'body', 'props' => array(), 'children' => array()),
				'form' => array('contact_group_id' => '{{contact_group:newsletter}}', 'payment' => array('product_id' => '{{product:fee}}'))),
		),
		'widgets' => array(
			'signup' => array('config' => array('regionType' => 'registration', 'contact_group_id' => '14', 'max_results' => 3), 'tree' => 'starter'),
			'shop' => array('config' => array('regionType' => 'catalog_listing', 'product_group_id' => 31, 'quick_add_product_group_id' => 32, 'catalog_listing_root_group_id' => 30, 'filter_form_id' => 12), 'tree' => 'starter'),
			'cal' => array('config' => array('regionType' => 'calendar_view', 'calendar_ids' => array(5, 6)), 'tree' => 'starter'),
			'keep' => array('config' => array('regionType' => 'registration', 'contact_group_id' => '{{contact_group:members}}', 'product_group_id' => 0), 'tree' => 'starter'),
		),
	);
	$out = pg_migration_design_source_ids($tpl, array(12 => 512), array());
	$pages = $out['template']['pages'];
	$w = $out['template']['widgets'];
	pg_assert_same(0, $pages[0]['form']['contact_group_id'], 'a form\'s contact group is dropped');
	pg_assert_same(0, $pages[0]['form']['payment']['product_id'], 'a form\'s fee product is dropped');
	pg_assert_same('{{contact_group:newsletter}}', $pages[1]['form']['contact_group_id'], 'a contact group placeholder stays');
	pg_assert_same('{{product:fee}}', $pages[1]['form']['payment']['product_id'], 'a fee product placeholder stays');
	pg_assert_same(0, $w['signup']['config']['contact_group_id'], 'a widget\'s contact group is dropped');
	pg_assert_same(3, $w['signup']['config']['max_results'], 'a count is not a number of a record');
	pg_assert_same(array('regionType' => 'catalog_listing', 'product_group_id' => 0, 'quick_add_product_group_id' => 0, 'filter_form_id' => 512, 'not_set' => array('product_group_id')), $w['shop']['config'], 'product groups are dropped and the catalog marked not set; the breadcrumb root goes back to the catalog page\'s own; the filter form is a page');
	pg_assert_same(array(), $w['cal']['config']['calendar_ids'], 'a list of calendars loses its numbers');
	pg_assert_same(array('calendar_ids'), $w['cal']['config']['not_set'], 'an emptied list of calendars is marked not set, never every calendar');
	pg_assert_same(array('regionType' => 'registration', 'contact_group_id' => '{{contact_group:members}}', 'product_group_id' => 0), $w['keep']['config'], 'placeholders and 0 stay, a site\'s own 0 is not marked');
	$pl = $pages[0]['tree']['children'][0]['props']['placement'];
	pg_assert_same(array('product_group_id' => 0, 'calendar_ids' => array('{{calendar:main}}'), 'max_results' => 4, 'not_set' => array('product_group_id')), $pl, 'a placement narrows to no source record and never falls back to the widget\'s wider own');
	pg_assert_same(2, $out['groups_dropped'], 'the dropped contact groups are counted');
	pg_assert_same(9, $out['records_dropped'], 'the other dropped records are counted');
	pg_assert_same(0, $out['links_dropped'], 'no link was dropped');
}

// The places a dropped number sat in are named, one entry a place, so the
// notice can say which page and widget to fix.
function test_site_migration_design_dropped_places()
{
	$tpl = array(
		'pages' => array(
			array('key' => 'join', 'name' => 'join-us', 'tree' => array('type' => 'body', 'props' => array(), 'children' => array(
				array('type' => 'link', 'props' => array('_bindParams' => array('href' => array('page_id' => 44)))),
				array('type' => 'link', 'props' => array('_bindParams' => array('href' => array('page_id' => 45)))),
			)),
				'form' => array('contact_group_id' => 9)),
			array('key' => 'events', 'name' => 'events', 'tree' => array('type' => 'body', 'props' => array(), 'children' => array())),
		),
		'widgets' => array(
			'cal' => array('page' => 'events', 'config' => array('regionType' => 'calendar_view', 'calendar_ids' => array(5)), 'tree' => 'starter'),
			'loose' => array('page' => '', 'config' => array('regionType' => 'catalog_listing', 'product_group_id' => 3), 'tree' => 'starter'),
		),
	);
	$out = pg_migration_design_source_ids($tpl, array(), array());
	pg_assert_same(array(array('kind' => 'page', 'page' => 'join-us')), $out['places']['links'], 'one page with two dropped links is one place');
	pg_assert_same(array(array('kind' => 'page', 'page' => 'join-us')), $out['places']['groups'], 'a page form\'s contact group');
	pg_assert_same(array(
		array('kind' => 'widget', 'type' => 'calendar_view', 'page' => 'events'),
		array('kind' => 'widget', 'type' => 'catalog_listing', 'page' => ''),
	), $out['places']['records'], 'a widget by its type and the page it sits on');
}

// The notice names the places to fix after the counts; a widget not shown
// until a record is chosen again is said so.
function test_site_migration_design_notice_places()
{
	$r = array('style_name' => 'Shop', 'pages' => 2, 'files' => array('kept' => array()), 'warnings' => array(),
		'links_dropped' => 2, 'groups_dropped' => 0, 'records_dropped' => 1,
		'places' => array(
			'links'   => array(array('kind' => 'page', 'page' => 'join-us')),
			'groups'  => array(),
			'records' => array(array('kind' => 'widget', 'type' => 'calendar_view', 'page' => 'events')),
		));
	$line = pg_migration_design_notice('Shop', $r);
	pg_assert_true(strpos($line, 'the page "join-us"') !== false, 'the page of the links: ' . $line);
	pg_assert_true(strpos($line, 'the Calendar View widget on the page "events"') !== false, 'the widget by its label and page: ' . $line);
	pg_assert_true(strpos($line, 'shows nothing') !== false, 'a widget left not set shows nothing until chosen again: ' . $line);
	$many = array();
	for ($i = 1; $i <= 12; $i++) $many[] = array('kind' => 'page', 'page' => 'p' . $i);
	$r['places']['links'] = $many;
	$line = pg_migration_design_notice('Shop', $r);
	pg_assert_true(strpos($line, '"p10"') !== false && strpos($line, '"p11"') === false, 'ten places at most: ' . $line);
	pg_assert_true(strpos($line, 'and 2 more') !== false, 'the rest counted: ' . $line);
}

// A widget or placement a carried design left "not set" draws nothing while
// the setting is still empty; a site's own empty setting keeps its meaning.
function test_site_migration_not_set_shows_nothing()
{
	pg_assert_true(pg_sw_not_set_holds(array('calendar_ids' => array(), 'not_set' => array('calendar_ids'))), 'an emptied calendar list');
	pg_assert_true(pg_sw_not_set_holds(array('product_group_id' => 0, 'not_set' => array('product_group_id'))), 'a dropped product group');
	pg_assert_true(pg_sw_not_set_holds(array('not_set' => array('product_group_id'))), 'a missing value is not set too');
	pg_assert_true(!pg_sw_not_set_holds(array('calendar_ids' => array(4), 'not_set' => array('calendar_ids'))), 'a calendar chosen again');
	pg_assert_true(!pg_sw_not_set_holds(array('product_group_id' => '7', 'not_set' => array('product_group_id'))), 'a group chosen again');
	pg_assert_true(!pg_sw_not_set_holds(array('calendar_ids' => array())), 'a site\'s own empty list is every calendar');
	pg_assert_true(!pg_sw_not_set_holds(array('product_group_id' => 0, 'not_set' => 'product_group_id')), 'only a list is read');
	pg_assert_same(array('not_set' => array('product_group_id')), pg_sw_placement_clean(array('product_group_id' => 0, 'not_set' => array('product_group_id', 'menu_name', 'x'))), 'a placement keeps the mark of its own keys');
	pg_assert_same(array('product_group_id' => 7), pg_sw_placement_clean(array('product_group_id' => 7, 'not_set' => array('product_group_id'))), 'a value chosen again drops the mark');
	$designer = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/designer.php');
	pg_assert_contains('pg_sw_not_set_holds($cfg) || pg_sw_not_set_holds($placement)', $designer, 'the render door asks before any widget is drawn');
	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_contains('_swNotSetWritten(', $js, 'the editor drops the mark of a setting the person writes');
}

// A design's notice line names one page, link or setting in the singular
// and more in the plural; a count of 0 adds no sentence.
function test_site_migration_design_notice_plural()
{
	$r = array('style_name' => 'Shop', 'pages' => 1, 'files' => array('kept' => array()), 'warnings' => array(),
		'links_dropped' => 1, 'groups_dropped' => 1, 'records_dropped' => 0);
	$one = pg_migration_design_notice('Shop', $r);
	pg_assert_true(strpos($one, 'with 1 page.') !== false, 'one page: ' . $one);
	pg_assert_true(strpos($one, '1 link pointed') !== false, 'one link: ' . $one);
	pg_assert_true(strpos($one, '1 setting named a contact group') !== false, 'one contact group: ' . $one);
	pg_assert_true(strpos($one, 'calendar') === false, 'no other record dropped, no sentence');
	$r = array_merge($r, array('pages' => 3, 'links_dropped' => 2, 'groups_dropped' => 4, 'records_dropped' => 5));
	$many = pg_migration_design_notice('Shop', $r);
	pg_assert_true(strpos($many, 'with 3 pages.') !== false, 'pages: ' . $many);
	pg_assert_true(strpos($many, '2 links pointed') !== false, 'links: ' . $many);
	pg_assert_true(strpos($many, '4 settings named a contact group') !== false, 'contact groups: ' . $many);
	pg_assert_true(strpos($many, '5 settings named a product group') !== false, 'other records: ' . $many);
}

// The Migration's install call gives the classic copy's maps; the classic
// copy runs before the designs, so the maps are complete by then.
function test_site_migration_design_install_gets_the_maps()
{
	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/migration.php');
	$copy = strpos($screen, '$page_ids[$page[\'id\']] = $new_page_id;');
	$install = strpos($screen, 'pg_migration_import_design($entry, $user, ');
	pg_assert_true($copy !== false && $install !== false && $copy < $install, 'the classic page map is filled before the designs are installed');
}

// What the fake site of the write test holds and what was written.
class PgTestMigrationFiles
{
	public static $taken = array();
	public static $full = array();
	public static $written = array();
	public static $rows = array();
}

function site_migration_test_write($names)
{
	static $loaded = false;
	if (!$loaded) {
		$loaded = true;
		eval('namespace PgTestMigrationFilesRun;'
			. 'const FILE_DIRECTORY_PATH = "/no-such-folder-of-a-test";'
			. 'function defined($name) { return true; }'
			. 'function e($text) { return addslashes((string) $text); }'
			. 'function prepare_file_name($name) { return $name; }'
			. 'function pg_file_withheld($name) { return false; }'
			. 'function get_unique_name($p) { return in_array($p["name"], \PgTestMigrationFiles::$taken, true) ? "other-" . $p["name"] : $p["name"]; }'
			. 'function pg_migration_design_files_folder() { return 1; }'
			. 'function pg_file_write_whole($path, $content) {'
			. ' $name = basename($path);'
			. ' if (in_array($name, \PgTestMigrationFiles::$full, true)) return false;'
			. ' \PgTestMigrationFiles::$written[] = $name; return true; }'
			. 'function db($sql) { \PgTestMigrationFiles::$rows[] = $sql; }'
			. pg_test_function_source('pg_migration_write_design_files'));
	}
	PgTestMigrationFiles::$written = array();
	PgTestMigrationFiles::$rows = array();
	return \PgTestMigrationFilesRun\pg_migration_write_design_files(array_map(function ($name) {
		return array('name' => $name, 'content' => 'x');
	}, $names), 1);
}

// A file whose write failed is not one whose name is taken, and the notice
// says each in its own sentence.
function test_site_migration_unwritten_design_files()
{
	$notice = function ($files) {
		return pg_migration_design_notice('Shop', array('style_name' => 'Shop', 'pages' => 1, 'files' => $files, 'warnings' => array()));
	};
	$taken = 'were not copied because this site already uses their names: ';
	$failed = 'These design files could not be written: ';

	PgTestMigrationFiles::$taken = array('taken.css');
	PgTestMigrationFiles::$full = array('big.js');

	$out = site_migration_test_write(array('big.js'));
	pg_assert_same(array('written' => array(), 'kept' => array(), 'unwritten' => array('big.js')), $out, 'a write that fails');
	pg_assert_same(array(), PgTestMigrationFiles::$rows, 'and leaves no row');
	pg_assert_contains($failed . 'big.js.', $notice($out));
	pg_assert_same(false, strpos($notice($out), $taken), 'no word of a taken name');

	$out = site_migration_test_write(array('taken.css'));
	pg_assert_same(array('written' => array(), 'kept' => array('taken.css'), 'unwritten' => array()), $out, 'a name that is taken');
	pg_assert_contains($taken . 'taken.css.', $notice($out));
	pg_assert_same(false, strpos($notice($out), $failed), 'no word of a failed write');

	$out = site_migration_test_write(array('taken.css', 'big.js', 'free.css'));
	pg_assert_same(array('written' => array('free.css'), 'kept' => array('taken.css'), 'unwritten' => array('big.js')), $out, 'both at once');
	pg_assert_contains($taken . 'taken.css.', $notice($out));
	pg_assert_contains($failed . 'big.js.', $notice($out));

	// With room again the missing file is written; the taken name stays.
	PgTestMigrationFiles::$full = array();
	$out = site_migration_test_write(array('taken.css', 'big.js'));
	pg_assert_same(array('written' => array('big.js'), 'kept' => array('taken.css'), 'unwritten' => array()), $out, 'a second run');
	pg_assert_same(1, count(PgTestMigrationFiles::$rows), 'with its row');
}

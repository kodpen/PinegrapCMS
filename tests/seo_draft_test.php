<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the visual editor's SEO check on the draft
 * (includes/fn/seo_draft.php): the draft row get_page_content() draws in a
 * background render, which stored findings the check carries over in each
 * mode, and the permission gate the draft shares with the save.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/seo_draft.php');
require_once(PG_FUNCTIONS_DIR . '/includes/designer_access.php');
require_once(PG_FUNCTIONS_DIR . '/seo_structure.php');

function test_seo_draft_apply_replaces_the_drafted_fields_of_its_page()
{
	$row = array('page_id' => '7', 'page_name' => 'hakkinda', 'page_title' => 'Eski', 'page_meta_description' => 'Eski açıklama',
		'page_tree_code' => '<p>eski</p>', 'page_folder' => '3', 'noindex' => '0');
	$draft = array('page_id' => 7, 'page_title' => 'Yeni', 'page_meta_description' => 'Yeni açıklama',
		'page_tree_code' => '<main><h1>Yeni</h1></main>', 'noindex' => 1, 'page_folder' => 99, 'page_name' => 'baska');

	$out = pg_seo_draft_apply($row, $draft);

	pg_assert_same('Yeni', $out['page_title']);
	pg_assert_same('Yeni açıklama', $out['page_meta_description']);
	pg_assert_same('<main><h1>Yeni</h1></main>', $out['page_tree_code']);
	pg_assert_same('1', $out['noindex']);
	pg_assert_same('3', $out['page_folder'], 'the folder is not a draft field');
	pg_assert_same('hakkinda', $out['page_name'], 'the address is not a draft field');
}

function test_seo_draft_apply_leaves_other_pages_and_missing_rows_alone()
{
	$row = array('page_id' => '8', 'page_title' => 'Başka');

	pg_assert_same($row, pg_seo_draft_apply($row, array('page_id' => 7, 'page_title' => 'Yeni')));
	pg_assert_same($row, pg_seo_draft_apply($row, array()));
	pg_assert_same(null, pg_seo_draft_apply(null, array('page_id' => 7, 'page_title' => 'Yeni')));
}

function test_seo_draft_apply_keeps_a_column_the_database_lacks()
{
	$row = array('page_id' => '7', 'page_title' => 'Eski');

	$out = pg_seo_draft_apply($row, array('page_id' => 7, 'page_tree_code' => '<p>x</p>', 'noindex' => 1));

	pg_assert_true(!array_key_exists('noindex', $out), 'an un-migrated row gets no noindex');
	pg_assert_same('<p>x</p>', $out['page_tree_code'], 'the tree code is the draft body');
}

function test_seo_draft_override_is_read_back_and_cleared()
{
	pg_seo_draft_override(array('page_id' => 7, 'page_title' => 'Yeni'));
	pg_assert_same(7, pg_seo_draft_override()['page_id']);
	pg_seo_draft_override(array());
	pg_assert_same(array(), pg_seo_draft_override());
}

function test_seo_check_carries_stored_document_findings_only_for_a_fragment()
{
	$stored = array(
		array('code' => 'title_tag_missing', 'severity' => 'error', 'occurrences' => 1, 'detail' => ''),
		array('code' => 'h1_multiple', 'severity' => 'warning', 'occurrences' => 2, 'detail' => ''),
		array('code' => 'img_no_alt', 'severity' => 'error', 'occurrences' => 3, 'detail' => 'a.jpg'),
		array('code' => 'a11y_img_alt', 'severity' => 'error', 'occurrences' => 3, 'detail' => ''),
	);
	$raw = array('h1_multiple' => array('severity' => 'warning', 'occurrences' => 1, 'detail' => ''));

	$fragment = pg_seo_check_carried($raw, $stored, false);
	pg_assert_same(array('title_tag_missing'), array_keys($fragment), 'document-only codes the fragment did not find');
	pg_assert_same('error', $fragment['title_tag_missing']['severity']);

	pg_assert_same(array(), pg_seo_check_carried($raw, $stored, true), 'a rendered draft answers the document checks itself');
}

function test_seo_check_draft_context_reads_the_editor_fields()
{
	$context = pg_seo_check_draft_context(array('page_title' => 'Yeni', 'sitemap' => '1', 'folder_public' => true, 'folder_archived' => false), 'catalog');

	pg_assert_same(pg_seo_document_context('Yeni', true, 'catalog'), $context, 'the structure pass builds the same context');
	pg_assert_true($context['in_sitemap']);
	pg_assert_true($context['expect_jsonld'], 'a catalog page carries JSON-LD');

	$context = pg_seo_check_draft_context(array('page_title' => '', 'sitemap' => '1', 'folder_public' => false, 'folder_archived' => false), 'standard');
	pg_assert_true(!$context['in_sitemap'], 'a private page is not in the site map');
	pg_assert_true(!$context['expect_jsonld']);
	pg_assert_true(!pg_seo_check_draft_context(array('sitemap' => '1', 'folder_public' => true, 'folder_archived' => '1'), 'standard')['in_sitemap'], 'nor an archived one');
}

function test_designer_gate_refuses_a_new_page_from_a_content_level_user()
{
	$tree = array('type' => 'root', 'props' => array(), 'children' => array());

	$gate = pg_designer_gate_tree($tree, 0, array('role' => 3));
	pg_assert_true(!$gate['ok']);
	pg_assert_same(lang('You do not have access to add pages.'), $gate['error']);

	$gate = pg_designer_gate_tree($tree, 0, array('role' => 1));
	pg_assert_true($gate['ok'], 'a designer draws any tree');
	pg_assert_same($tree, $gate['tree']);
}

function test_preview_override_rows_are_shared_by_preview_and_draft()
{
	$rows = pg_designer_preview_override_rows(array(
		array('id' => 5, 'tree_json' => '{"type":"root"}', 'system_region_config' => '{"regionType":"form_item_view","custom_form_page_id":"tab:k1"}'),
		array('id' => 0, 'tree_json' => 'x'),
		'not a widget',
		array('id' => 6),
	));

	pg_assert_same(array(5, 6), array_keys($rows));
	pg_assert_same('{"type":"root"}', $rows[5]['tree_json']);
	pg_assert_same(0, $rows[5]['cfg']['custom_form_page_id'], 'a tab page reads as nothing chosen');
	pg_assert_same(array('tree_json' => '', 'cfg' => null, 'case' => '', 'record' => 0), $rows[6]);
}

// The draft render reads the renderable page types, which take the sitemap's
// types from seo.php: a request that had not loaded it (Compare's
// compare_render) found a standard page "not renderable" and drew nothing.
function test_seo_draft_render_loads_the_page_types_it_reads()
{
	$src = (string)file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/seo_draft.php');
	$start = strpos($src, 'function pg_seo_check_draft_render(');
	pg_assert_true($start !== false, 'the draft render is found');
	$body = substr($src, $start, 4000);
	$seo = strpos($body, "'/seo.php'");
	$structure = strpos($body, "'/seo_structure.php'");
	pg_assert_true($seo !== false, 'the draft render loads seo.php');
	pg_assert_true($structure !== false && $seo < $structure, 'seo.php is loaded with the structure half');
}

// A record's head title follows the record's unsaved title: the stored title
// in the Preview's head is replaced, the page's own words around it stay.
function test_seo_record_draft_title()
{
	pg_assert_same('New post | Blog', pg_seo_record_draft_title('Old post | Blog', 'Old post', 'New post'));
	pg_assert_same('Old post | Blog', pg_seo_record_draft_title('Old post | Blog', 'Old post', 'Old post'), 'no change');
	pg_assert_same('Blog', pg_seo_record_draft_title('Blog', 'Old post', 'New post'), 'a head without the record title stays');
	pg_assert_same('New post', pg_seo_record_draft_title('', 'Old post', 'New post'), 'an empty head takes the record title');
	pg_assert_same('Old post', pg_seo_record_draft_title(' ', 'Old post', 'Old post'), 'unchanged too');
	pg_assert_same('Blog', pg_seo_record_draft_title('Blog', '', 'New post'), 'nothing to replace');
	pg_assert_same('B &amp; C', pg_seo_record_draft_title('A &amp; C', 'A', 'B'), 'only the first place');
}

// The warnings: the meta checks that did not pass and every structure
// finding, in the page check's words, errors first, each naming the field
// role that fixes it.
function test_seo_record_warnings()
{
	$checks = array(
		array('c' => 'title_present', 'w' => 20, 'e' => 20, 's' => 'ok'),
		array('c' => 'title_length', 'w' => 10, 'e' => 3, 's' => 'warn', 'd' => array('len' => 12)),
		array('c' => 'desc_present', 'w' => 20, 'e' => 0, 's' => 'fail'),
		array('c' => 'slug', 'w' => 5, 'e' => 0, 's' => 'fail'),
	);
	$findings = array(
		'img_no_lazy' => array('severity' => 'notice', 'occurrences' => 2, 'detail' => ''),
		'img_no_alt' => array('severity' => 'error', 'occurrences' => 1, 'detail' => ''),
		'h1_equals_title' => array('severity' => 'warning', 'occurrences' => 1, 'detail' => ''),
	);

	$rows = pg_seo_record_warnings($checks, $findings);
	$codes = array_map(function ($r) { return $r['code']; }, $rows);

	pg_assert_same(array('desc_present', 'slug', 'img_no_alt', 'title_length', 'h1_equals_title', 'img_no_lazy'), $codes);
	pg_assert_same('error', $rows[0]['severity'], 'a failed check is an error');
	pg_assert_same('warning', $rows[3]['severity'], 'a check to improve is a warning');
	pg_assert_same('description', $rows[0]['role']);
	pg_assert_same('address', $rows[1]['role']);
	pg_assert_same('', $rows[2]['role'], 'no field fixes a picture finding here');
	pg_assert_same('title', $rows[3]['role']);
	pg_assert_same('title', $rows[4]['role']);
	pg_assert_same(pg_seo_check_label($checks[2]), $rows[0]['label'], 'the page check words a check');
	pg_assert_same(pg_seo_issue_label('img_no_lazy', 2, ''), $rows[5]['label'], 'the page check words a finding');
	pg_assert_same(array(), pg_seo_record_warnings(array($checks[0]), array()), 'all passed: none');
}

// The editor's tree of a placed component stands in its place in the drawn
// tree, nested ones too, with the place's own values; a loop ends.
function test_seo_draft_places_component_drafts()
{
	$text = function ($id, $words) { return array('_id' => $id, 'type' => 'content', 'props' => array('contentType' => 'paragraph', 'text' => $words), 'children' => array()); };
	$ref = function ($sid, $props = array()) { return array('_id' => 'ref' . $sid, 'type' => 'shared_ref', 'props' => array('sharedId' => $sid) + $props, 'children' => array()); };
	$root = function ($kids) { return array('_id' => 'r', 'type' => 'root', 'props' => array(), 'children' => $kids); };
	$ids = function ($tree) { return array_column($tree['children'], '_id'); };

	$page = $root(array($ref(1), $text('p', 'Page'), $ref(2), $ref(9)));
	$drafts = array(1 => $root(array($text('h', 'Header'), $ref(2))), 2 => $root(array($text('b', 'Badge'))));

	pg_assert_same(array('h', 'b', 'p', 'b', 'ref9'), $ids(pg_seo_draft_place_components($page, $drafts)), 'in place, in order');
	pg_assert_same($page, pg_seo_draft_place_components($page, array()), 'nothing sent');
	pg_assert_same(array('x', 'ref1'), $ids(pg_seo_draft_place_components($root(array($ref(1))), array(1 => $root(array($text('x', 'X'), $ref(1)))))), 'a loop ends');

	$open = $text('o', 'Own');
	$open['props']['_open'] = array(array('id' => 'of_abc123', 'kind' => 'text', 'label' => 'Words'));
	$placed = pg_seo_draft_place_components($root(array($ref(1, array('_place' => array('of_abc123' => 'Here'))))), array(1 => $root(array($open))));
	pg_assert_same('Here', $placed['children'][0]['props']['text'], 'the place\'s own words');
}

// Whose component trees the draft takes: a designer's as sent, a content
// editor's only for one opened to them and merged; never a system widget's.
// Run apart, with the database and the access rules answered by the test.
function test_seo_draft_components_by_the_callers_level()
{
	$code = 'define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . ');'
		. 'function db_items($sql) { $GLOBALS["sql"] = $sql; return array(array("id" => "1", "tree_json" => "{\"was\":1}"), array("id" => "2", "tree_json" => "{\"was\":2}")); }'
		. 'function pg_designer_is_full($user) { return $user["role"] < 2; }'
		. 'function pg_shared_component_content_editable_ids($user, $ids) { return array(2 => true); }'
		. 'function pg_designer_merge_restricted_tree($stored, $sent) { return array("merged" => array($stored, $sent)); }'
		. 'require PG_FUNCTIONS_DIR . "/includes/fn/seo_draft.php";'
		. '$w = array(array("id" => 1, "tree_json" => "{\"now\":1}"), array("id" => "2", "tree_json" => "{\"now\":2}", "system_region_config" => ""), array("id" => 3, "tree_json" => "{}", "system_region_config" => "{\"regionType\":\"cart\"}"), array("id" => 4, "tree_json" => "broken"), "x");'
		. 'echo json_encode(array(pg_seo_draft_components($w, array("role" => 1)), pg_seo_draft_components($w, array("role" => 3)), strpos($sql, "IN (1,2)") !== false, pg_seo_draft_components(array(), array("role" => 1))));';
	$file = tempnam(sys_get_temp_dir(), 'pgseodraft');
	file_put_contents($file, '<?php ' . $code);
	$out = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1', $out);
	unlink($file);
	$res = json_decode(implode("\n", $out), true);

	pg_assert_same(array(1 => array('now' => 1), 2 => array('now' => 2)), $res[0], 'a designer\'s trees as sent: ' . implode("\n", $out));
	pg_assert_same(array(2 => array('merged' => array(array('was' => 2), array('now' => 2)))), $res[1], 'a content editor\'s opened component, merged');
	pg_assert_same(true, $res[2], 'the widget and the unreadable row are not asked for');
	pg_assert_same(array(), $res[3], 'nothing sent');
}

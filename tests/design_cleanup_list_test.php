<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the lists of the "Clean up" window
 * (includes/fn/design_cleanup_list.php): the references a text makes, the
 * design's own stylesheets, and the four lists with what they leave out.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/design_cleanup_list.php');

function test_design_cleanup_list_refs_read_file_names_and_variables()
{
	$refs = array('files' => array(), 'vars' => array());
	pg_cleanup_refs_add($refs, '<img src="/files/Winter-Hero.JPG"> url(pattern%2Ddots.png) style="color: var(--pg-var-c-accent-old)"');
	pg_assert_true(isset($refs['files']['winter-hero.jpg']), 'a name without its folder, lower case');
	pg_assert_true(isset($refs['files']['pattern-dots.png']), 'a URL-encoded name decoded');
	pg_assert_true(isset($refs['vars']['--pg-var-c-accent-old']), 'a variable token');
}

function test_design_cleanup_list_own_sheets_leave_out_links_and_framework_rows()
{
	$json = json_encode(array(
		array('name' => 'theme.css', 'type' => 'css', 'content' => '.a{}'),
		array('name' => 'lib.css', 'type' => 'external-css', 'content' => 'https://cdn.example/lib.css'),
		array('name' => 'Bootstrap', 'type' => 'css', 'meta' => 'bootstrap-css', 'content' => '.btn{}'),
		array('name' => 'x', 'type' => 'css', 'meta' => 'user-styles', 'content' => '.b{}'),
		array('name' => 'empty.css', 'type' => 'css', 'content' => '  '),
	));
	$sheets = pg_cleanup_own_sheets($json);
	pg_assert_same(2, count($sheets), 'the inline sheet and the Styles');
	pg_assert_same('theme.css', $sheets[0]['name']);
	pg_assert_same('.b{}', $sheets[1]['css']);
}

function test_design_cleanup_list_rules_largest_first_with_text_and_notes()
{
	$state = pg_cleanup_state(array('known' => pg_cleanup_framework_classes('.btn{}.row>.col-6{}')));
	pg_cleanup_add_classes($state, 'used');
	$sheets = array(
		array('name' => 'theme.css', 'css' => ".gone{a:b}\n.used{}\n.btn{}\n.long-one{color:red;background:blue}"),
		array('name' => 'bad.css', 'css' => '.x{'),
	);
	$list = pg_cleanup_rule_list($sheets, $state);
	pg_assert_same(array('.long-one', '.gone'), array_map(function ($r) {
		return $r['selector'];
	}, $list['rows']), 'unused rules, the largest first; a framework class is known');
	pg_assert_same('.gone{a:b}', $list['rows'][1]['text']);
	pg_assert_same('theme.css', $list['rows'][0]['sheet']);
	pg_assert_same($list['rows'][0]['bytes'] + $list['rows'][1]['bytes'], $list['bytes']);
	pg_assert_same(array(array('sheet' => 'bad.css', 'reason' => 'unreadable', 'at' => '')), $list['notes']);

	pg_cleanup_block($state, 'bound_class', 'Shop');
	$list = pg_cleanup_rule_list(array($sheets[0]), $state);
	pg_assert_same(array(), $list['rows'], 'nothing listed while the state cannot tell');
	pg_assert_same('Shop', $list['notes'][0]['at']);
}

function test_design_cleanup_list_files_skip_referenced_odd_and_kept_names()
{
	$refs = array('files' => array('used.jpg' => true), 'vars' => array());
	$files = array(
		array('id' => 1, 'name' => 'used.jpg', 'size' => 10, 'timestamp' => 1),
		array('id' => 2, 'name' => 'small.pdf', 'size' => 20, 'timestamp' => 2),
		array('id' => 3, 'name' => 'big.png', 'size' => 30, 'timestamp' => 3),
		array('id' => 4, 'name' => 'with space.png', 'size' => 40, 'timestamp' => 4),
		array('id' => 5, 'name' => 'design-variables-7.css', 'size' => 50, 'timestamp' => 5),
	);
	$list = pg_cleanup_file_list($files, $refs, array('design-variables-7.css'));
	pg_assert_same(array(3, 2), array_map(function ($r) {
		return $r['id'];
	}, $list['rows']), 'unreferenced, plain names, the largest first');
	pg_assert_true($list['rows'][0]['image'], 'a picture');
	pg_assert_false($list['rows'][1]['image'], 'a PDF is no picture');
	pg_assert_same(50, $list['bytes']);
}

function test_design_cleanup_list_files_never_list_another_designs_variables_file()
{
	// Every design keeps its variables in design-variables-<id>.css, found
	// by its name only: no text names it, and its Remove would take that
	// design's variables away.
	$refs = array('files' => array(), 'vars' => array());
	$files = array(
		array('id' => 1, 'name' => 'design-variables-7.css', 'size' => 50, 'timestamp' => 1),
		array('id' => 2, 'name' => 'design-variables-9.css', 'size' => 60, 'timestamp' => 2),
		array('id' => 3, 'name' => 'design-variables-x.css', 'size' => 70, 'timestamp' => 3),
	);
	$list = pg_cleanup_file_list($files, $refs, array('design-variables-7.css'));
	pg_assert_same(array(3), array_map(function ($r) {
		return $r['id'];
	}, $list['rows']), 'only a file that is no design\'s variables file');
}

function test_design_cleanup_list_components_placed_nowhere_by_name()
{
	$components = array(
		array('id' => 1, 'name' => 'Zebra', 'tree_json' => '{"type":"semantic"}'),
		array('id' => 2, 'name' => 'Placed', 'tree_json' => '{}'),
		array('id' => 3, 'name' => 'Inside another', 'tree_json' => '{}'),
		array('id' => 4, 'name' => 'apple', 'tree_json' => 'not json'),
		array('id' => 5, 'name' => 'Unknown usage', 'tree_json' => '{}'),
	);
	$usage = array(1 => array(), 2 => array(array('page_id' => 9)), 3 => array(), 4 => array());
	$list = pg_cleanup_component_list($components, $usage, array(3 => true));
	pg_assert_same(array('apple', 'Zebra'), array_map(function ($r) {
		return $r['name'];
	}, $list['rows']));
	pg_assert_same(null, $list['rows'][0]['tree'], 'a tree that does not read has no Show drawing');
	pg_assert_same('semantic', $list['rows'][1]['tree']['type']);
}

function test_design_cleanup_list_variables_only_unread_own_ones()
{
	$custom = array(
		array('key' => 'space-xxl', 'name' => 'Space XXL', 'kind' => 'size', 'value' => '96px'),
		array('key' => 'accent-old', 'name' => 'Accent old', 'kind' => 'color', 'light' => '#c9773c', 'dark' => '#000'),
		array('key' => 'brand-2', 'name' => 'Brand 2', 'kind' => 'color', 'light' => '#111111', 'dark' => '#222222'),
	);
	$refs = array('files' => array(), 'vars' => array('--pg-var-c-brand-2' => true));
	$list = pg_cleanup_variable_list($custom, $refs);
	pg_assert_same(array('Accent old', 'Space XXL'), array_map(function ($r) {
		return $r['name'];
	}, $list['rows']));
	pg_assert_same('#c9773c', $list['rows'][0]['value']);
	pg_assert_same('--pg-var-c-space-xxl', $list['rows'][1]['token']);
}

function _dc_list_js($expr)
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
	$file = @tempnam(sys_get_temp_dir(), 'pgcu');
	if ($file === false) {
		return null;
	}
	file_put_contents($file, file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_design_cleanup.js')
		. "\nconsole.log(JSON.stringify(" . $expr . '));');
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);
	pg_assert_same(0, $code, implode("\n", $out));
	return json_decode(implode("\n", $out), true);
}

function test_design_cleanup_window_lists_order_keys_and_first_open()
{
	$answer = '{ status: "success", files: { rows: [{ id: 7, bytes: 10 }], bytes: 10 }, variables: { rows: [{ key: "x" }] }, rules: { rows: [], notes: [{ sheet: "a.css" }] } }';
	$got = _dc_list_js('(function () { var l = PgDesignCleanup.lists(' . $answer . '); return {'
		. ' kinds: l.map(function (x) { return x.kind; }), keys: [l[1].rows[0].key, l[3].rows[0].key], bytes: [l[0].bytes, l[2].bytes],'
		. ' notes: l[0].notes.length, open: PgDesignCleanup.firstOpen(l, ""), fromCheck: PgDesignCleanup.firstOpen(l, "publishcheck") }; })()');
	if ($got === null) {
		return;
	}
	pg_assert_same(array('rules', 'files', 'components', 'variables'), $got['kinds'], 'always in this order');
	pg_assert_same(array('files:7', 'variables:x'), $got['keys']);
	pg_assert_same(array(0, null), $got['bytes'], 'only rules and files have a size');
	pg_assert_same(1, $got['notes']);
	pg_assert_same(array('files' => true), $got['open'], 'the first list with rows opens');
	pg_assert_same(array('rules' => true), $got['fromCheck'], 'from the Publish check the rules open');
}

function test_design_cleanup_list_rule_text_cut_on_a_character_boundary()
{
	$state = pg_cleanup_state(array('known' => array()));
	// ".long{content:'" is 15 bytes, so the two-byte "ş" at 15+2k straddles byte 4000.
	$css = ".long{content:'" . str_repeat('ş', 2100) . "'}";
	$list = pg_cleanup_rule_list(array(array('name' => 'theme.css', 'css' => $css)), $state);
	$text = $list['rows'][0]['text'];
	pg_assert_true(mb_check_encoding($text, 'UTF-8'), 'the cut text is valid UTF-8');
	pg_assert_same("\n…", substr($text, -4), 'the cut is marked');
	pg_assert_same(3999, strlen($text) - 4, 'cut before the letter that crosses 4,000 bytes');
}

function test_design_cleanup_window_ticks_sizes_and_views()
{
	$got = _dc_list_js('(function () { var C = PgDesignCleanup;'
		. ' var l = C.lists({ status: "success", rules: { rows: [{ bytes: 412 }, { bytes: 1126 }] }, components: { rows: [{ id: 3 }] } });'
		. ' var some = { "rules:0": true }; var both = { "rules:0": true, "rules:1": true, "components:3": true };'
		. ' return { none: C.tickState(l[0], {}), some: C.tickState(l[0], some), all: C.tickState(l[0], both), ticked: C.ticked(l, both),'
		. ' sizes: [C.size(412), C.size(1126), C.size(1887437), C.size(25600)],'
		. ' views: [C.view(true, true, null), C.view(false, true, null), C.view(false, false, { status: "error" }), C.view(false, false, { status: "success" }), C.view(false, false, { status: "success", rules: { rows: [], notes: [{}] } })] }; })()');
	if ($got === null) {
		return;
	}
	pg_assert_same(array('none', 'some', 'all'), array($got['none'], $got['some'], $got['all']));
	pg_assert_same(array('count' => 3, 'bytes' => 1538, 'kinds' => array('rules' => 2, 'components' => 1)), $got['ticked']);
	pg_assert_same(array('412 B', '1.1 KB', '1.8 MB', '25 KB'), $got['sizes']);
	pg_assert_same(array('save', 'busy', 'failed', 'empty', 'lists'), $got['views'], 'unsaved changes come before everything');
}

function test_design_cleanup_list_refs_read_inside_the_site_text_files()
{
	$dir = sys_get_temp_dir() . '/pgcu_files_' . getmypid();
	@mkdir($dir);
	file_put_contents($dir . '/theme.css', "@font-face { src: url('brand-font.woff2'); }\n.hero { background: url(\"hero-bg.jpg\"); }");
	file_put_contents($dir . '/site.js', "img.src = '/slide-2.webp';");
	file_put_contents($dir . '/photo.jpg', 'not-a-text.png');
	$refs = array('files' => array(), 'vars' => array());
	pg_cleanup_refs_add_files($refs, array('theme.css', 'site.js', 'photo.jpg', 'gone.css', '../outside.css'), $dir);
	pg_assert_true(isset($refs['files']['hero-bg.jpg']), 'a picture a design stylesheet loads');
	pg_assert_true(isset($refs['files']['brand-font.woff2']), 'a font a design stylesheet loads');
	pg_assert_true(isset($refs['files']['slide-2.webp']), 'a picture a script loads');
	pg_assert_true(!isset($refs['files']['not-a-text.png']), 'a picture is not read as text');
	$list = pg_cleanup_file_list(array(array('id' => 1, 'name' => 'hero-bg.jpg', 'size' => 10, 'timestamp' => 1)), $refs);
	pg_assert_same(array(), $list['rows'], 'so the picture is not listed');
	@unlink($dir . '/theme.css');
	@unlink($dir . '/site.js');
	@unlink($dir . '/photo.jpg');
	@rmdir($dir);
}

function test_design_cleanup_list_refs_skip_the_variables_files()
{
	// A variables file declares every own variable of its design: read as
	// a reference, no own variable would ever be listed as unused.
	$dir = sys_get_temp_dir() . '/pgcu_vars_' . getmypid();
	@mkdir($dir);
	file_put_contents($dir . '/design-variables-7.css', "/*! pg-theme {\"kind\":\"variables\"} */\n:root {\n    --pg-var-c-sand: #c2b280;\n}\n");
	file_put_contents($dir . '/theme.css', ".hero { color: var(--pg-var-c-ink); }");
	$refs = array('files' => array(), 'vars' => array());
	pg_cleanup_refs_add_files($refs, array('design-variables-7.css', 'theme.css'), $dir);
	pg_assert_false(isset($refs['vars']['--pg-var-c-sand']), 'the declaration is no use');
	pg_assert_true(isset($refs['vars']['--pg-var-c-ink']), 'a stylesheet that reads one still counts');
	$list = pg_cleanup_variable_list(array(array('key' => 'sand', 'name' => 'Sand', 'kind' => 'color', 'light' => '#c2b280', 'dark' => '#c2b280')), $refs);
	pg_assert_same(1, count($list['rows']), 'so an unread own variable is listed');
	@unlink($dir . '/design-variables-7.css');
	@unlink($dir . '/theme.css');
	@rmdir($dir);
}

function test_design_cleanup_list_page_row_reads_meta_tags_and_structured_data()
{
	$state = pg_cleanup_state();
	$refs = array('files' => array(), 'vars' => array());
	pg_cleanup_add_page_row($state, $refs, array(
		'page_name'      => 'Home',
		'page_tree_json' => '{"type":"semantic","props":{"cssClass":"intro"}}',
		'page_tree_code' => '<div class="intro-code"></div>',
		'page_meta_tags' => '[{"property":"og:image","content":"https:\/\/example.com\/share-card.png"}]',
		'custom_jsonld'  => '{"@type":"Organization","logo":"https://example.com/brand-logo.svg"}',
	));
	pg_assert_true(pg_cleanup_class_used($state, 'intro'), 'the tree');
	pg_assert_true(pg_cleanup_class_used($state, 'intro-code'), 'the page code');
	pg_assert_true(isset($refs['files']['share-card.png']), 'a share picture of the page meta tags');
	pg_assert_true(isset($refs['files']['brand-logo.svg']), 'a logo of the page structured data');
}

// An ad's caption is rich text as its content is, and may hold a picture:
// the Files list must read it, or "Remove" deletes a picture an ad shows.
function test_design_cleanup_list_reads_the_ad_caption()
{
	$ads = null;
	foreach (pg_cleanup_text_sources() as $src) {
		if ($src[0] === 'ads') {
			$ads = $src;
		}
	}
	pg_assert_true(is_array($ads), 'ads are read');
	pg_assert_same(array('content', 'caption'), $ads[2], 'content and caption');
}

function test_design_cleanup_list_files_leave_out_classic_themes()
{
	$files = array(
		array('id' => 1, 'name' => 'site-theme.css', 'size' => 9000, 'timestamp' => 1, 'theme' => 1),
		array('id' => 2, 'name' => 'old-hero.jpg', 'size' => 100, 'timestamp' => 1, 'theme' => 0),
	);
	$list = pg_cleanup_file_list($files, array('files' => array(), 'vars' => array()));
	pg_assert_same(array(2), array_map(function ($r) {
		return $r['id'];
	}, $list['rows']), 'a classic theme is found by its switch, never by a name');
	pg_assert_same(100, $list['bytes']);
}

function test_design_cleanup_list_style_row_reads_its_body_classes()
{
	$state = pg_cleanup_state();
	$refs = array('files' => array(), 'vars' => array());
	pg_cleanup_add_style_row($state, $refs, array('row_id' => 3, 'style_name' => 'Main', 'style_code' => '', 'style_head' => '',
		'style_tree_json' => '', 'style_custom_css' => '', 'style_custom_js' => '', 'additional_body_classes' => 'dark-site  wide'), 0);
	pg_assert_true(pg_cleanup_class_used($state, 'dark-site'), 'the additional body classes are used');
	pg_assert_true(pg_cleanup_class_used($state, 'wide'));
}

function test_design_cleanup_list_page_row_reads_its_own_assets()
{
	$state = pg_cleanup_state();
	$refs = array('files' => array(), 'vars' => array());
	pg_cleanup_add_page_row($state, $refs, array('page_name' => 'Old', 'page_tree_json' => '', 'page_tree_code' => '',
		'page_custom_css' => '[{"type":"css","content":".x{background:url(/paper.png);color:var(--pg-var-c-ink)}"}]',
		'page_custom_js' => '[{"type":"js","content":"el.classList.add(\'js-ready\')"}]'));
	pg_assert_true(isset($refs['files']['paper.png']), 'a picture in the page\'s own stylesheet');
	pg_assert_true(isset($refs['vars']['--pg-var-c-ink']), 'a variable in the page\'s own stylesheet');
	pg_assert_true(pg_cleanup_class_used($state, 'js-ready'), 'a class the page\'s own script sets');
}

function test_design_cleanup_list_text_sources_read_classic_layouts_and_mail_bodies()
{
	$seen = array();
	foreach (pg_cleanup_text_sources() as $src) {
		foreach ($src[2] as $col) {
			$seen[$src[0] . '.' . $col] = $src[3];
		}
	}
	foreach (array('form_list_view_pages.layout', 'form_list_view_pages.search_advanced_layout', 'form_item_view_pages.layout',
		'email_campaign_profiles.body', 'custom_form_pages.submitter_email_body', 'custom_form_pages.administrator_email_body') as $col) {
		pg_assert_same('markup', isset($seen[$col]) ? $seen[$col] : '', $col . ' is read as markup');
	}
}

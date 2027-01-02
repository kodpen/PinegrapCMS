<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the server's check after an Assistant proposal
 * (includes/fn/designer_ai_check.php): what a tree holds, the verdicts on
 * links, files, bound data and components, only the problems a change
 * brings, the card's line and what the assistant reads.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');

// A page with links of every kind, two pictures, a link kept by page id, a
// placed shared component and a toggle.
function _designer_ai_check_tree()
{
	return array(
		'type'     => 'root',
		'_id'      => 'sd_1',
		'props'    => array(),
		'children' => array(
			array('type' => 'semantic', '_id' => 'sd_2', 'props' => array('tag' => 'section', 'id' => 'prices'), 'children' => array(
				array('type' => 'content', '_id' => 'sd_3', 'props' => array('contentType' => 'link', 'href' => '/about', 'text' => 'About'), 'children' => array()),
				array('type' => 'content', '_id' => 'sd_4', 'props' => array('contentType' => 'paragraph', 'text' => 'See <a href="/missing">this</a> and <a href="#prices">prices</a>.'), 'children' => array()),
				array('type' => 'content', '_id' => 'sd_5', 'props' => array('contentType' => 'image', 'src' => '/team.jpg'), 'children' => array()),
				array('type' => 'semantic', '_id' => 'sd_6', 'props' => array('tag' => 'a', 'href' => '#', '_attrs' => array(array('name' => 'data-bs-toggle', 'value' => 'collapse'))), 'children' => array()),
				array('type' => 'semantic', '_id' => 'sd_7', 'props' => array('tag' => 'a', 'href' => '/old', '_bindings' => array('href' => '__page_link'), '_bindParams' => array('href' => array('page_id' => 7, 'params' => array()))), 'children' => array()),
				array('type' => 'shared_ref', '_id' => 'sd_8', 'props' => array('sharedId' => 3, 'sharedName' => 'Footer', '_place' => array('of_gone1234' => 'x')), 'children' => array()),
			)),
		),
	);
}

// What the site has: the pages about and contact, the file team.jpg,
// page 7 and the shared component 3 with one open text field.
function _designer_ai_check_known($components = null)
{
	return array(
		'maps' => array(
			'pages' => array('about' => array('id' => 2, 'type' => 'standard', 'layout_type' => 'custom', 'folder' => 1), 'contact' => array('id' => 4, 'type' => 'standard', 'layout_type' => 'custom', 'folder' => 1)),
			'files' => array('team.jpg' => 9),
			'short_links' => array(), 'products' => array(), 'product_groups' => array(), 'home_page_id' => 1,
		),
		'env' => array('host' => 'example.com', 'path' => '/', 'software_directory' => 'pinegrap'),
		'languages' => array(),
		'pages' => array(7 => true),
		'components' => ($components !== null) ? $components : array(3 => array('type' => 'semantic', 'props' => array('tag' => 'p', 'text' => 'Hi', '_open' => array(array('id' => 'of_text0001', 'kind' => 'text', 'label' => 'Text'))), 'children' => array())),
	);
}

function _designer_ai_check_codes($findings)
{
	return array_map(function ($p) { return $p['kind'] . ':' . $p['code'] . ':' . $p['value']; }, $findings['problems']);
}

function test_designer_ai_check_collects_what_a_page_holds()
{
	$found = pg_design_ai_check_collect(_designer_ai_check_tree());

	pg_assert_same(array('/about', '/missing', '#prices'), array_column($found['links'], 'href'), 'the toggle and the bound link are no address');
	pg_assert_same(array('/team.jpg'), array_column($found['files'], 'src'), 'the picture');
	pg_assert_same(7, $found['data'][0]['page_id'], 'the link kept by page id');
	pg_assert_same(3, $found['components'][0]['id'], 'the placed component');
	pg_assert_same(array('prices'), $found['anchors'], 'the element ids');
}

function test_designer_ai_check_findings_name_what_leads_nowhere()
{
	$findings = pg_design_ai_check_findings(pg_design_ai_check_collect(_designer_ai_check_tree()), _designer_ai_check_known());

	pg_assert_same(array('links:no_page:/missing', 'components:place_left:Footer'), _designer_ai_check_codes($findings), 'one broken link, a place left over');
	pg_assert_same(array('links' => 3, 'files' => 1, 'data' => 1, 'components' => 1), $findings['counts'], 'what was read');

	$gone = _designer_ai_check_known(array());
	$gone['pages'] = array();
	$gone['maps']['files'] = array();
	$findings = pg_design_ai_check_findings(pg_design_ai_check_collect(_designer_ai_check_tree()), $gone);

	pg_assert_same(array('links:no_page:/missing', 'files:missing_file:/team.jpg', 'data:page_gone:7', 'components:component_gone:Footer'), _designer_ai_check_codes($findings), 'file, page and component gone');
}

function test_designer_ai_check_findings_empty_links_anchors_and_sample_text()
{
	$tree = array('type' => 'root', '_id' => 'sd_1', 'props' => array(), 'children' => array(
		array('type' => 'content', '_id' => 'sd_2', 'props' => array('contentType' => 'link', 'href' => '', 'text' => 'Go'), 'children' => array()),
		array('type' => 'semantic', '_id' => 'sd_3', 'props' => array('tag' => 'a', 'href' => '#nowhere', 'text' => 'Down'), 'children' => array()),
		array('type' => 'semantic', '_id' => 'sd_4', 'props' => array('tag' => 'a', 'href' => '#top', 'text' => 'Up'), 'children' => array()),
		array('type' => 'semantic', '_id' => 'sd_5', 'props' => array('tag' => 'img', 'src' => ''), 'children' => array()),
		array('type' => 'content', '_id' => 'sd_6', 'props' => array('contentType' => 'paragraph', 'text' => 'Lorem ipsum dolor sit amet, consectetur.'), 'children' => array()),
		array('type' => 'semantic', '_id' => 'sd_7', 'props' => array('tag' => 'a', 'href' => 'mailto:a@example.com', 'text' => 'Mail'), 'children' => array()),
		array('type' => 'semantic', '_id' => 'sd_8', 'props' => array('tag' => 'a', 'href' => 'https://other.org/x', 'text' => 'Out'), 'children' => array()),
	));

	$findings = pg_design_ai_check_findings(pg_design_ai_check_collect($tree), _designer_ai_check_known());

	pg_assert_same(array('links:no_target:', 'links:no_anchor:#nowhere', 'files:no_file:', 'components:sample_text:Lorem ipsum dolor sit amet, consectetur.'), _designer_ai_check_codes($findings), 'empty, anchor, picture, sample');
}

// {path} and {software_directory} are filled as the page fills them, for the
// names asked from the database and for the verdicts alike.
function test_designer_ai_check_fills_the_address_placeholders()
{
	$picture = function ($id, $src) {
		return array('type' => 'content', '_id' => $id, 'props' => array('contentType' => 'image', 'src' => $src), 'children' => array());
	};
	$link = function ($id, $href) {
		return array('type' => 'content', '_id' => $id, 'props' => array('contentType' => 'link', 'href' => $href), 'children' => array());
	};
	$found = pg_design_ai_check_collect(array('type' => 'root', '_id' => 'sd_1', 'props' => array(), 'children' => array(
		$picture('sd_2', '{path}team.jpg'),
		$picture('sd_3', '{path}gone.jpg'),
		$picture('sd_4', '{PATH}{software_directory}/assets/images/a.svg'),
		$link('sd_5', '{path}about'),
		$link('sd_6', '{path}nowhere'),
		$link('sd_7', '{path}'),
	)));

	foreach (array('/', '/shop/') as $path) {
		$known = _designer_ai_check_known();
		$known['env']['path'] = $path;

		pg_assert_same(array('about', 'nowhere', 'team.jpg', 'gone.jpg'), pg_design_ai_check_items($found, $known['env']), 'the names asked, at ' . $path);
		pg_assert_same(array('links:no_page:{path}nowhere', 'files:missing_file:{path}gone.jpg'), _designer_ai_check_codes(pg_design_ai_check_findings($found, $known)), 'only what is not there, named as written, at ' . $path);
	}
}

function test_designer_ai_check_css_urls_and_text_links()
{
	pg_assert_same(array('/bg.jpg', 'https://cdn.example.com/a.png'), pg_design_ai_check_css_urls('.a{background:url("/bg.jpg")} .b{background:url(https://cdn.example.com/a.png)} .c{background:url(data:image/png;base64,AAA)}'), 'data: left out');
	pg_assert_same(array('/a', '', '/b c'), pg_design_ai_check_text_links('<a href="/a">a</a> <a>none</a> <a href=\'/b c\'>b</a> <a data-bs-toggle="tab" href="#t">t</a>'), 'toggles left out');
}

function test_designer_ai_check_holds_only_what_the_change_brings()
{
	$before = array(
		array('kind' => 'links', 'code' => 'no_page', 'value' => '/old', 'node' => 'sd_3'),
		array('kind' => 'links', 'code' => 'no_target', 'value' => '', 'node' => 'sd_4'),
	);
	$after = array(
		array('kind' => 'links', 'code' => 'no_page', 'value' => '/old', 'node' => 'sd_9'),
		array('kind' => 'links', 'code' => 'no_target', 'value' => '', 'node' => 'sd_4'),
		array('kind' => 'links', 'code' => 'no_target', 'value' => '', 'node' => 'sd_5'),
		array('kind' => 'files', 'code' => 'no_file', 'value' => '', 'node' => 'sd_6'),
	);

	pg_assert_same(array('sd_5', 'sd_6'), array_column(pg_design_ai_check_new($before, $after), 'node'), 'a moved problem is old, a second one new');

	$result = pg_design_ai_check_result(array('counts' => array(), 'problems' => $before), array('counts' => array('links' => 3), 'problems' => $after));
	pg_assert_same(2, count($result['problems']), 'two kept');
	pg_assert_same(0, $result['more'], 'none more');
}

function test_designer_ai_check_present_and_brief()
{
	pg_assert_same(null, pg_design_ai_check_present(null), 'an old proposal has no line');

	$ok = pg_design_ai_check_present(array('counts' => array('links' => 3, 'files' => 1), 'problems' => array(), 'more' => 0));
	pg_assert_same('ok', $ok['tone'], 'green');
	pg_assert_true(strpos($ok['line'], '3') !== false, 'counts named: ' . $ok['line']);

	$check = array('counts' => array('links' => 3), 'problems' => array(array('kind' => 'links', 'code' => 'no_page', 'value' => '/missing', 'node' => 'sd_4')), 'more' => 0);
	$warn = pg_design_ai_check_present($check);
	pg_assert_same('warn', $warn['tone'], 'amber');
	pg_assert_same(1, count($warn['problems']), 'one problem under it');
	pg_assert_true(strpos($warn['problems'][0], '/missing') !== false, 'the address named');

	pg_assert_same('the link "/missing" leads to no page of the site (element sd_4)', pg_design_ai_check_brief($check), 'the assistant reads it');
	pg_assert_same('', pg_design_ai_check_brief(array('problems' => array(), 'more' => 0)), 'nothing to read');
}

function test_designer_ai_check_cut_words()
{
	pg_assert_same('short', pg_design_ai_cut_words('  short ', 10), 'kept');
	pg_assert_same('Lorem ipsum…', pg_design_ai_cut_words('Lorem ipsum dolor sit amet', 14), 'cut on a word');
}

// A page in the Recycle Bin or an archived folder answers 410 and a file in
// the Recycle Bin asks a visitor to sign in: a link or a picture there, and
// a link kept by the id of such a page, lead nowhere.
function test_designer_ai_check_findings_hold_the_recycle_bin_gone()
{
	$known = _designer_ai_check_known();
	$known['maps']['gone_pages'] = array(2 => true, 7 => true);
	$known['maps']['gone_files'] = array(9 => true);
	$findings = pg_design_ai_check_findings(pg_design_ai_check_collect(_designer_ai_check_tree()), $known);

	pg_assert_same(array('links:no_page:/about', 'links:no_page:/missing', 'files:missing_file:/team.jpg', 'data:page_gone:7', 'components:place_left:Footer'), _designer_ai_check_codes($findings), 'binned page, file and bound page');
}

// A link to a submitted form's record under a form list view page
// (/blog/first-post) reaches the page, as get_page.php answers it; a name
// no record has leads nowhere.
function test_designer_ai_check_findings_reach_a_form_record()
{
	$tree = array('type' => 'root', '_id' => 'sd_1', 'props' => array(), 'children' => array(
		array('type' => 'content', '_id' => 'sd_2', 'props' => array('contentType' => 'link', 'href' => '/blog/first-post', 'text' => 'Post'), 'children' => array()),
		array('type' => 'content', '_id' => 'sd_3', 'props' => array('contentType' => 'link', 'href' => '/blog/no-post', 'text' => 'Gone'), 'children' => array()),
	));
	$known = _designer_ai_check_known();
	$known['maps']['pages']['blog'] = array('id' => 5, 'type' => 'form list view', 'layout_type' => 'custom', 'folder' => 1);
	$known['maps']['form_names'] = array('first-post' => true);

	pg_assert_same(array('links:no_page:/blog/no-post'), _designer_ai_check_codes(pg_design_ai_check_findings(pg_design_ai_check_collect($tree), $known)), 'the record is reached');
}

// A name nothing answers is redirected at the 404 by a short link pattern
// (old-blog/*) the router tries: such a link reaches the short link.
function test_designer_ai_check_patterns_redirect_a_link()
{
	$rows = array(
		array('name' => 'old-blog/*', 'is_pattern' => 1, 'destination_type' => 'url', 'recycled' => 0),
		array('name' => 'gone/*', 'is_pattern' => 1, 'destination_type' => 'url', 'recycled' => 1),
		array('name' => 'guest/*', 'is_pattern' => 1, 'destination_type' => 'workspace_guest', 'recycled' => 0),
		array('name' => 'plain', 'is_pattern' => 0, 'destination_type' => 'url', 'recycled' => 0),
	);
	pg_assert_same(array('old-blog/*'), pg_design_ai_check_patterns($rows, 1000), 'only the patterns the router tries');

	$tree = array('type' => 'root', '_id' => 'sd_1', 'props' => array(), 'children' => array(
		array('type' => 'content', '_id' => 'sd_2', 'props' => array('contentType' => 'link', 'href' => '/old-blog/2019/hello', 'text' => 'Old'), 'children' => array()),
		array('type' => 'content', '_id' => 'sd_3', 'props' => array('contentType' => 'link', 'href' => '/gone/x', 'text' => 'Gone'), 'children' => array()),
	));
	$known = _designer_ai_check_known();
	$known['maps']['short_link_patterns'] = pg_design_ai_check_patterns($rows, 1000);

	pg_assert_same(array('links:no_page:/gone/x'), _designer_ai_check_codes(pg_design_ai_check_findings(pg_design_ai_check_collect($tree), $known)), 'the pattern redirects');
}

// An element id written in a text's markup, or one inside a placed shared
// component, is on the drawn page: a #name link to it reaches it.
function test_designer_ai_check_anchors_in_text_and_components()
{
	$tree = array('type' => 'root', '_id' => 'sd_1', 'props' => array(), 'children' => array(
		array('type' => 'content', '_id' => 'sd_2', 'props' => array('contentType' => 'paragraph', 'text' => '<h2 id="faq">FAQ</h2><span data-id="nope">x</span>'), 'children' => array()),
		array('type' => 'semantic', '_id' => 'sd_3', 'props' => array('tag' => 'a', 'href' => '#faq', 'text' => 'FAQ'), 'children' => array()),
		array('type' => 'semantic', '_id' => 'sd_4', 'props' => array('tag' => 'a', 'href' => '#contact', 'text' => 'Contact'), 'children' => array()),
		array('type' => 'semantic', '_id' => 'sd_5', 'props' => array('tag' => 'a', 'href' => '#nope', 'text' => 'No'), 'children' => array()),
		array('type' => 'shared_ref', '_id' => 'sd_6', 'props' => array('sharedId' => 3, 'sharedName' => 'Footer'), 'children' => array()),
	));
	$known = _designer_ai_check_known(array(3 => array('type' => 'semantic', 'props' => array('tag' => 'footer', 'id' => 'contact'), 'children' => array())));

	pg_assert_same(array('links:no_anchor:#nope'), _designer_ai_check_codes(pg_design_ai_check_findings(pg_design_ai_check_collect($tree), $known)), 'text and component ids reached');
}

// A tree a model wrote by hand may hold a list where a word belongs: the
// check reads it without a PHP warning, as no value.
function test_designer_ai_check_reads_odd_trees_without_warnings()
{
	$tree = array('type' => 'root', '_id' => array('y'), 'props' => array(), 'children' => array(
		array('type' => 'semantic', '_id' => 'sd_2', 'props' => array('tag' => array('a'), 'href' => array('/x'), 'text' => array('t')), 'children' => 'none'),
		array('type' => 'content', '_id' => 'sd_3', 'props' => array('contentType' => 'image', 'src' => array('/a.png'), 'alt' => array('x')), 'children' => array()),
		array('type' => 'shared_ref', '_id' => 'sd_4', 'props' => array('sharedId' => array(3), 'sharedName' => array('Footer')), 'children' => array()),
		array('type' => 'content', '_id' => 'sd_5', 'props' => array('contentType' => 'link', 'href' => '/about', '_bindings' => array('href' => '__page_link'), '_bindParams' => 'page'), 'children' => array()),
		array('type' => array('region'), '_id' => 'sd_6', 'props' => array(), 'children' => array()),
		array('type' => 'content', '_id' => 'sd_7', 'props' => array('contentType' => array('heading'), 'text' => 'x'), 'children' => array()),
		'not a node',
	));
	$warnings = array();
	set_error_handler(function ($no, $str, $f = "", $l = 0) use (&$warnings) { $warnings[] = $str . " " . basename($f) . ":" . $l; return true; });
	$found = pg_design_ai_check_collect($tree);
	$findings = pg_design_ai_check_findings($found, _designer_ai_check_known());
	restore_error_handler();

	pg_assert_same(array(), $warnings, 'no warning');
	pg_assert_same(0, $found['components'][0]['id'], 'a list is no component id');
	pg_assert_same('', $found['components'][0]['name'], 'a list is no name');
	pg_assert_true(is_array($findings['problems']), 'read');
}

// In a text, <a id="top"> or <a name="top"> with no href is where a link
// lands, not a link; data-href is no address.
function test_designer_ai_check_text_links_leave_anchor_targets_out()
{
	pg_assert_same(array('/y', ''), pg_design_ai_check_text_links('<a id="top"></a><a name=old></a><a data-href="/x" href="/y">y</a><a class="c">none</a>'), 'targets left out, the real href read');

	$tree = array('type' => 'root', '_id' => 'sd_1', 'props' => array(), 'children' => array(
		array('type' => 'content', '_id' => 'sd_2', 'props' => array('contentType' => 'paragraph', 'text' => '<a name="old"></a>Text <a href="#old">up</a>'), 'children' => array()),
	));
	pg_assert_same(array(), _designer_ai_check_codes(pg_design_ai_check_findings(pg_design_ai_check_collect($tree), _designer_ai_check_known())), 'an old named anchor is reached');
}

// Tabs of every kind as pg_design_ai_apply_ops() makes them of the HTML the
// assistant writes, with one pane on the page.
function _designer_ai_check_tabs($html)
{
	$tree = array('type' => 'root', '_id' => 'sd_1', 'props' => array(), 'children' => array());
	$result = pg_design_ai_apply_ops($tree, array(array('op' => 'insert', 'parent' => 'sd_1', 'html' => $html)));
	pg_assert_true($result['ok'], $result['error']);

	return $result['tree'];
}

function _designer_ai_check_tab_codes($tree, $known = array())
{
	return _designer_ai_check_codes(pg_design_ai_check_findings(pg_design_ai_check_collect($tree), $known + _designer_ai_check_known()));
}

function test_designer_ai_check_tabs_without_a_pane()
{
	$tree = _designer_ai_check_tabs('<ul class="nav nav-tabs" role="tablist">'
		. '<li class="nav-item"><button class="nav-link active" type="button" role="tab" data-bs-toggle="tab" data-bs-target="#new">New</button></li>'
		. '<li class="nav-item"><button class="nav-link" type="button" role="tab" data-bs-toggle="tab" data-bs-target="#gone">Gone <b>pane</b></button></li>'
		. '<li class="nav-item"><button class="nav-link" type="button" role="tab" data-bs-toggle="tab" aria-controls="new">No target</button></li>'
		. '<li class="nav-item"><button class="nav-link" type="button">Button alone</button></li>'
		. '<li class="nav-item"><a class="nav-link" href="#" role="tab">Link alone</a></li>'
		. '<li class="nav-item"><a class="nav-link" href="#new" data-bs-toggle="tab">Link</a></li>'
		. '<li class="nav-item"><button class="nav-link" type="button" role="tab" aria-controls="new">Named pane</button></li>'
		. '<li class="nav-item"><button class="nav-link" type="button" disabled>Off</button></li>'
		. '</ul><div class="tab-content"><div class="tab-pane active" id="new">New</div></div>');

	pg_assert_same(array('components:tab_no_pane:Gone pane', 'components:tab_no_pane:No target', 'components:tab_no_pane:Button alone', 'components:tab_no_pane:Link alone'),
		_designer_ai_check_tab_codes($tree), 'a dead tab is told once, not as a link too');

	// A script of the page may work the tabs Bootstrap does not.
	pg_assert_same(array('components:tab_no_pane:Gone pane', 'components:tab_no_pane:No target'), _designer_ai_check_tab_codes($tree, array('scripted' => true)));
	$tree['children'][] = array('type' => 'content', '_id' => 'sd_90', 'props' => array('contentType' => 'custom_html', 'html' => '<script>tabs()</script>'), 'children' => array());
	pg_assert_same(2, count(_designer_ai_check_tab_codes($tree)));
}

function test_designer_ai_check_menu_and_other_toggles_are_no_tabs()
{
	pg_assert_same(array(), _designer_ai_check_tab_codes(_designer_ai_check_tabs('<ul class="nav nav-pills"><li><a class="nav-link active" href="/about">About</a></li><li><a class="nav-link" href="/contact">Contact</a></li>'
		. '<li><a class="nav-link" href="#prices">Prices</a></li></ul><ul class="nav nav-tabs"><li><a class="nav-link" href="/about">About</a></li>'
		. '<li><button type="button" data-bs-toggle="dropdown">More</button></li></ul><h2 id="prices">Prices</h2>')));
}

function test_designer_ai_check_tab_shows_a_placed_components_pane()
{
	$tree = _designer_ai_check_tabs('<button type="button" role="tab" data-bs-toggle="tab" data-bs-target="#inside">Team</button>');
	$known = _designer_ai_check_known(array(3 => array('type' => 'semantic', 'props' => array('tag' => 'div', 'id' => 'inside'), 'children' => array())));

	pg_assert_same(array('components:tab_no_pane:Team'), _designer_ai_check_codes(pg_design_ai_check_findings(pg_design_ai_check_collect($tree), $known)));
	$tree['children'][] = array('type' => 'shared_ref', '_id' => 'sd_91', 'props' => array('sharedId' => 3, 'sharedName' => 'Team'), 'children' => array());
	pg_assert_same(array(), _designer_ai_check_codes(pg_design_ai_check_findings(pg_design_ai_check_collect($tree), $known)));
}

function test_designer_ai_check_tab_words()
{
	$one = array('kind' => 'components', 'code' => 'tab_no_pane', 'value' => 'Team', 'node' => 'sd_4');

	pg_assert_same('The tab “Team” shows nothing', pg_design_ai_check_problem_text($one));
	pg_assert_contains('the tab "Team" has no pane on the page', pg_design_ai_check_brief(array('problems' => array($one))));
}

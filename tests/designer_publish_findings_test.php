<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Publish check's finding shape (assets/js/
 * pg_publish_findings.js): the designer audit's issues, the SEO check's
 * answer, the rendered draft's accessibility rows and the canvas link
 * marks read into one list, the same concept found twice kept once, the
 * blocking table, a check that failed to run, and a page's summary. The
 * script runs under Node; on a machine without Node the runs are skipped.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The decoded JSON `$expr` prints after the findings script is loaded; null
// without Node.
function designer_publish_findings_test_eval($expr)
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

	$file = @tempnam(sys_get_temp_dir(), 'pgsdfind');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_publish_findings.js')
		. "\nconsole.log(JSON.stringify(" . $expr . '));');
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	pg_assert_same(0, $code, implode("\n", $out));

	return json_decode(implode("\n", $out), true);
}

// An audit issue keeps its rule, label and node id; its group comes from the
// rule; a page-level one has no node.
function test_designer_publish_findings_from_audit()
{
	$got = designer_publish_findings_test_eval('PgPublishFindings.fromAudit(['
		. '{ rule: "img_alt", label: "img alt is missing", node: { _id: "n1" }, nodeLabel: "Image", seo: "" },'
		. '{ rule: "h1_missing", label: "The page has no H1", node: null, nodeLabel: "Page", seo: "h1_missing" },'
		. '{ rule: "link_blank_noopener", label: "noopener", node: { _id: "n2" }, nodeLabel: "Link", seo: "link_blank_no_noopener" },'
		. '{ rule: "form_no_action", label: "The form is sent nowhere", node: { _id: "n3" }, nodeLabel: "Form" },'
		. 'null'
		. '])');

	if ($got === null) {
		return;
	}

	pg_assert_same(4, count($got), 'a missing issue is skipped');
	pg_assert_same(array(
		'id' => 'audit:img_alt:n1:0', 'source' => 'audit', 'code' => 'img_alt', 'group' => 'a11y', 'level' => 'look',
		'text' => 'img alt is missing', 'node' => 'n1', 'shared' => 0, 'where' => 'Image', 'count' => 1, 'detail' => '', 'seo' => '', 'concept' => '',
	), $got[0]);
	pg_assert_same(array('seo', ''), array($got[1]['group'], $got[1]['node']), 'a page-level issue');
	pg_assert_same('h1_missing', $got[1]['seo']);
	pg_assert_same('links', $got[2]['group']);
	pg_assert_same(array('links', 'block'), array($got[3]['group'], $got[3]['level']), 'a form sent nowhere blocks');
}

// The SEO check's failed meta checks and its findings; a passing or warned
// meta check is no finding; a page without a title blocks.
function test_designer_publish_findings_from_seo()
{
	$got = designer_publish_findings_test_eval('PgPublishFindings.fromSeo({ status: "success",'
		. 'checks: [{ code: "title_present", status: "fail", label: "No title" },'
		. '{ code: "keywords", status: "warn", label: "Few keywords" },'
		. '{ code: "desc_present", status: "ok", label: "Description" },'
		. '{ code: "desc_unique", status: "fail", label: "Same description" }],'
		. 'findings: [{ code: "img_no_alt", severity: "error", occurrences: 3, detail: "a.jpg", label: "3 images" },'
		. '{ code: "title_tag_missing", severity: "error", occurrences: 1, detail: "", label: "No title tag", stored: true }]'
		. '})');

	if ($got === null) {
		return;
	}

	pg_assert_same(array('title_present', 'desc_unique', 'img_no_alt', 'title_tag_missing'), array_column($got, 'code'));
	pg_assert_same(array('block', 'look', 'look', 'block'), array_column($got, 'level'));
	pg_assert_same(array('seo', 'seo', 'seo', 'seo'), array_column($got, 'group'));
	pg_assert_same(3, $got[2]['count']);
	pg_assert_same('a.jpg', $got[2]['detail']);
	pg_assert_same('seo:img_no_alt::0', $got[2]['id']);
}

// The accessibility rows: one finding per row on its first node; a row
// without nodes belongs to the page; no rendered draft (null) gives none.
function test_designer_publish_findings_from_a11y()
{
	$got = designer_publish_findings_test_eval('[PgPublishFindings.fromA11y(['
		. '{ concept: "contrast", code: "a11y_contrast", label: "Low contrast", severity: "warning", occurrences: 2, detail: "#777", nodes: ["n7", "n8"] },'
		. '{ concept: "page_title", code: "a11y_page_title", label: "No title", severity: "error", occurrences: 1, detail: "", nodes: [] }'
		. ']), PgPublishFindings.fromA11y(null)]');

	if ($got === null) {
		return;
	}

	pg_assert_same(2, count($got[0]));
	pg_assert_same(array('a11y', 'look', 'n7', 2, 'contrast'), array($got[0][0]['group'], $got[0][0]['level'], $got[0][0]['node'], $got[0][0]['count'], $got[0][0]['concept']));
	pg_assert_same(array('', 'block'), array($got[0][1]['node'], $got[0][1]['level']), 'no title blocks from the accessibility side too');
	pg_assert_same(array(), $got[1]);
}

// The canvas link marks: a broken link blocks, a link without a target is
// to look at; a link in a shared component keeps its id; a page no link
// leads to is one page-level finding.
function test_designer_publish_findings_from_links()
{
	$got = designer_publish_findings_test_eval('PgPublishFindings.fromLinks(['
		. '{ nodeId: "b1", sharedId: 0, source: "href", index: 0, mark: "broken", label: "Old offer", href: "/old-offer", why: "page" },'
		. '{ nodeId: "b2", sharedId: 4, source: "text", index: 2, mark: "empty", label: "More", href: "#", why: "" },'
		. '{ nodeId: "b3", sharedId: 0, source: "href", index: 0, mark: "broken", label: "Team", href: "/team", why: "kept" }'
		. '], { unreached: true }, { link_broken: "This link leads to a page that is gone" })');

	if ($got === null) {
		return;
	}

	pg_assert_same(array('link_broken', 'link_empty', 'link_broken', 'page_unreached'), array_column($got, 'code'));
	pg_assert_same(array('block', 'look', 'block', 'look'), array_column($got, 'level'));
	pg_assert_same('This link leads to a page that is gone', $got[0]['text'], 'the sheet hands the sentence');
	pg_assert_same('The link has no target', $got[1]['text'], 'the English fallback');
	pg_assert_same(array('b2', 4, 'More', 'links:link_empty:b2:2'), array($got[1]['node'], $got[1]['shared'], $got[1]['where'], $got[1]['id']));
	pg_assert_same('/team', $got[2]['detail']);
	pg_assert_same('', $got[3]['node']);
}

// A component field closed after a place changed it leaves a value behind:
// it blocks.
function test_designer_publish_findings_from_leftovers()
{
	$got = designer_publish_findings_test_eval('PgPublishFindings.fromLeftovers([{ node: "p1", shared: 9, field: "f2", label: "Card › Title" }])');

	if ($got === null) {
		return;
	}

	pg_assert_same(array('component', 'field_leftover', 'content', 'block', 'p1', 9, 'f2'), array($got[0]['source'], $got[0]['code'], $got[0]['group'], $got[0]['level'], $got[0]['node'], $got[0]['shared'], $got[0]['detail']));
}

// The blocking table is short and fixed.
function test_designer_publish_findings_blocking_table()
{
	$got = designer_publish_findings_test_eval('PgPublishFindings.blocking()');

	if ($got === null) {
		return;
	}

	pg_assert_same(array(
		'links:link_broken', 'audit:form_no_action', 'seo:title_present', 'seo:title_tag_missing',
		'a11y:a11y_page_title', 'component:field_leftover',
	), $got);
}

// read(): every source in one list; a concept the canvas found on its node
// is not listed again from the SEO check or the draft; the SEO and the
// accessibility side of one concept are kept once and a blocking one stays
// blocking; a check that failed to run says so in its group and blocks
// nothing; blocking first, then the groups' order.
function test_designer_publish_findings_read()
{
	$got = designer_publish_findings_test_eval('PgPublishFindings.read({'
		. 'audit: [{ rule: "img_alt", label: "img alt is missing", node: { _id: "n1" }, nodeLabel: "Image", seo: "" }],'
		. 'seo: { status: "success", checks: [], findings: ['
		. '  { code: "img_no_alt", severity: "error", occurrences: 1, detail: "", label: "1 image" },'
		. '  { code: "title_tag_missing", severity: "error", occurrences: 1, detail: "", label: "No title tag" },'
		. '  { code: "canonical_missing", severity: "warning", occurrences: 1, detail: "", label: "No canonical" }],'
		. '  a11y: [{ concept: "img_alt", code: "a11y_img_alt", label: "Alt", severity: "error", occurrences: 1, detail: "", nodes: ["n1"] },'
		. '    { concept: "page_title", code: "a11y_page_title", label: "No title", severity: "error", occurrences: 1, detail: "", nodes: [] }],'
		. '  concepts: [{ concept: "img_alt", seo: "img_no_alt", a11y: "a11y_img_alt", editor: ["img_alt"] },'
		. '    { concept: "page_title", seo: "title_tag_missing", a11y: "a11y_page_title", editor: [] }] },'
		. 'links: false'
		. '})');

	if ($got === null) {
		return;
	}

	pg_assert_same(array('a11y_page_title', 'link_failed', 'img_alt', 'canonical_missing'), array_column($got, 'code'));
	pg_assert_same(array('block', 'failed', 'look', 'look'), array_column($got, 'level'));
	pg_assert_same(array('a11y', 'links', 'a11y', 'seo'), array_column($got, 'group'));
}

// The SEO check that answered with an error, or no answer: one failed
// finding in Search engines and one in Accessibility, nothing blocks.
function test_designer_publish_findings_read_failed_checks()
{
	$got = designer_publish_findings_test_eval('[PgPublishFindings.read({ seo: { status: "error", message: "Not available" } }),'
		. 'PgPublishFindings.read({ seo: null, audit: null, links: null })]');

	if ($got === null) {
		return;
	}

	pg_assert_same(array('a11y:a11y_failed', 'seo:seo_failed'), array_map(function ($f) { return $f['group'] . ':' . $f['code']; }, $got[0]));
	pg_assert_same('Not available', $got[0][1]['detail']);
	pg_assert_same(array(), $got[1], 'a check not asked for is no finding');
}

// A page not saved yet has no SEO answer, but its title is known: an empty
// one is the finding the saved page gets, with the same id and text. A
// filled title, or one not handed in, gives none; an answer that failed
// stays a failed check and is judged by nothing else.
function test_designer_publish_findings_empty_title_before_the_first_save()
{
	$got = designer_publish_findings_test_eval('(function () {'
		. 'var t = { title_present: "The browser title is empty." };'
		. 'var saved = { status: "success", checks: [{ code: "title_present", status: "fail", label: "The page has no title" }], findings: [], a11y: null, concepts: [] };'
		. 'return [PgPublishFindings.read({ seo: null, page: { title: "" } }, t),'
		. ' PgPublishFindings.read({ seo: saved, page: { title: "" } }, t),'
		. ' PgPublishFindings.read({ seo: null, page: { title: " \t " } }, t),'
		. ' PgPublishFindings.read({ page: { title: undefined } }, t),'
		. ' PgPublishFindings.read({ seo: null, page: { title: "Home of ACME" } }, t),'
		. ' PgPublishFindings.read({ seo: null }, t),'
		. ' PgPublishFindings.read({ seo: false, page: { title: "" } }, t).map(function (f) { return f.code; }),'
		. ' PgPublishFindings.read({ seo: null, page: { title: "" } })[0].text]; })()');

	if ($got === null) {
		return;
	}

	pg_assert_same(1, count($got[0]), 'the first publish');
	pg_assert_same('seo:title_present::0', $got[0][0]['id']);
	pg_assert_same('block', $got[0][0]['level']);
	pg_assert_same('seo', $got[0][0]['group']);
	pg_assert_same('The browser title is empty.', $got[0][0]['text']);
	pg_assert_same($got[0], $got[1], 'the second publish gives the same finding');
	pg_assert_same($got[0], $got[2], 'blanks are no title');
	pg_assert_same($got[0], $got[3], 'a title never written');
	pg_assert_same(array(), $got[4], 'a filled title');
	pg_assert_same(array(), $got[5], 'no page handed in');
	pg_assert_same(array('a11y_failed', 'seo_failed'), $got[6], 'a failed check stays failed');
	pg_assert_same('The browser title is empty', $got[7], 'the fallback names the browser title');
}

// The empty title field, the missing <title> tag and the accessibility row
// of the same are one finding, and always the title field's, so its id does
// not change with what the server says.
function test_designer_publish_findings_empty_title_is_listed_once()
{
	$got = designer_publish_findings_test_eval('PgPublishFindings.read({ seo: { status: "success",'
		. 'checks: [{ code: "title_present", status: "fail", label: "The page has no title" }],'
		. 'findings: [{ code: "title_tag_missing", occurrences: 1, label: "No title tag" }],'
		. 'a11y: [{ concept: "page_title", code: "a11y_page_title", label: "No title", occurrences: 1, nodes: [] }],'
		. 'concepts: [{ concept: "page_title", seo: "title_tag_missing", a11y: "a11y_page_title", editor: [] }] } })');

	if ($got === null) {
		return;
	}

	pg_assert_same(array('seo:title_present::0'), array_column($got, 'id'));
	pg_assert_same('block', $got[0]['level']);
	pg_assert_same('page_title', $got[0]['concept']);
}

// Where "Show me" leads for a finding of the page: the Page Settings pane
// and the field that put it right, from one table; every pane and field it
// names is on the designer's screen; another code opens the page's pane.
function test_designer_publish_findings_settings_place()
{
	$got = designer_publish_findings_test_eval('[PgPublishFindings.settings(), PgPublishFindings.settingsPlace("a11y_landmark"), PgPublishFindings.settingsPlace("toString"), PgPublishFindings.settingsPlace("title_present")]');

	if ($got === null) {
		return;
	}

	$place = function ($code) use ($got) {
		return isset($got[0][$code]) ? $got[0][$code]['pane'] . ':' . $got[0][$code]['field'] : '';
	};

	foreach (array('title_present', 'title_length', 'title_unique', 'title_distinct', 'title_tag_missing', 'a11y_page_title', 'h1_equals_title') as $code) {
		pg_assert_same('seo:pg_page_title', $place($code), $code);
	}

	foreach (array('desc_present', 'desc_length', 'desc_unique', 'meta_description_tag_missing') as $code) {
		pg_assert_same('seo:pg_page_meta_description', $place($code), $code);
	}

	pg_assert_same('seo:pg_page_noindex', $place('indexable'));
	pg_assert_same('seo:pg_page_noindex', $place('noindex_but_in_sitemap'));
	pg_assert_same('seo:pg_page_canonical_url', $place('canonical_missing'));
	pg_assert_same('seo:pg_page_custom_jsonld', $place('jsonld_invalid'));
	pg_assert_same('page:pg_search_keywords', $place('keywords'));
	pg_assert_same('page:sd-page-name', $place('slug'));
	pg_assert_same(array('pane' => 'page', 'field' => ''), $got[1]);
	pg_assert_same(array('pane' => 'page', 'field' => ''), $got[2]);
	pg_assert_same(array('pane' => 'seo', 'field' => 'pg_page_title'), $got[3]);

	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/designer_screen.php');

	foreach ($got[0] as $code => $to) {
		pg_assert_contains("\$rail('" . $to['pane'] . "', ", $screen, $code);
		pg_assert_contains('id="' . $to['field'] . '"', $screen, $code);
	}
}

// summary(): "Ready", "n to look at" or "n blocking", with a count per
// group; a failed check is counted on its own (`unread`, or `unrendered`
// for the weight of a draft that did not render) and is never "Ready".
function test_designer_publish_findings_summary()
{
	$got = designer_publish_findings_test_eval('(function () {'
		. 'var f = PgPublishFindings.read({ audit: ['
		. '  { rule: "img_alt", label: "a", node: { _id: "n1" } },'
		. '  { rule: "form_no_action", label: "b", node: { _id: "n2" } }], links: false });'
		. 'return [PgPublishFindings.summary([]), PgPublishFindings.summary(f), PgPublishFindings.summary(f.slice(2)),'
		. ' PgPublishFindings.summary(PgPublishFindings.read({ audit: [], seo: false, links: [] })),'
		. ' PgPublishFindings.summary(PgPublishFindings.read({ audit: [], links: [], weight: false }))];'
		. '})()');

	if ($got === null) {
		return;
	}

	pg_assert_same(array('state' => 'ready', 'block' => 0, 'look' => 0, 'failed' => 0, 'unread' => 0, 'unrendered' => 0,
		'groups' => array('links' => 0, 'a11y' => 0, 'seo' => 0, 'weight' => 0, 'content' => 0)), $got[0]);
	pg_assert_same(array('state' => 'block', 'block' => 1, 'look' => 1, 'failed' => 1, 'unread' => 1, 'unrendered' => 0,
		'groups' => array('links' => 2, 'a11y' => 1, 'seo' => 0, 'weight' => 0, 'content' => 0)), $got[1]);
	pg_assert_same('look', $got[2]['state']);
	pg_assert_same(array('unread', 2, 0), array($got[3]['state'], $got[3]['unread'], $got[3]['unrendered']), 'no answer is not "Ready"');
	pg_assert_same(array('unread', 0, 1), array($got[4]['state'], $got[4]['unread'], $got[4]['unrendered']), 'nor is a draft that did not render');
}

// The weight answer of seo_check is read as findings in the Weight group; a
// measure that failed is one finding that blocks nothing; none asked, none.
function test_designer_publish_findings_read_weight()
{
	$got = designer_publish_findings_test_eval('[PgPublishFindings.read({ weight: [{ id: "weight:img_no_size:n2:0", source: "weight", code: "img_no_size", group: "weight", level: "look", text: "No size", node: "n2" }] }),'
		. ' PgPublishFindings.read({ weight: false }, { weight_failed: "Not measured" }),'
		. ' PgPublishFindings.read({ weight: null })]');

	if ($got === null) {
		return;
	}

	pg_assert_same(1, count($got[0]));
	pg_assert_same('weight', $got[0][0]['group']);
	pg_assert_same('n2', $got[0][0]['node']);
	pg_assert_same('failed', $got[1][0]['level']);
	pg_assert_same('weight', $got[1][0]['group']);
	pg_assert_same('Not measured', $got[1][0]['text']);
	pg_assert_same(array(), $got[2]);
}

// One button per finding: "Fix" where one press can put it right without a
// choice (an empty heading, a picture without width and height whose size
// is known, a left-over component value), "Show me" otherwise; a failed
// check has none. Only a finding to look at may be ignored.
function test_designer_publish_findings_action_and_ignore()
{
	$got = designer_publish_findings_test_eval('[["audit","heading_empty","look"],["weight","img_no_size","look"],["component","field_leftover","block"],'
		. '["weight","img_oversized","look"],["seo","title_present","block"],["seo","seo_failed","failed"]].map(function (a) {'
		. ' var f = { source: a[0], code: a[1], level: a[2], node: "n" };'
		. ' return [PgPublishFindings.action(f, { n: [10, 20] }), PgPublishFindings.canIgnore(f)]; })'
		. '.concat([[PgPublishFindings.action({ source: "weight", code: "img_no_size", level: "look", node: "x" }, {}), true]])');

	if ($got === null) {
		return;
	}

	pg_assert_same(array(
		array('fix', true), array('fix', true), array('fix', false),
		array('show', true), array('show', false), array('', false),
		array('show', true),
	), $got);
}

// The ignored findings live on the page tree's root (props._pcIgnored: id =>
// reason, at most 500 characters), so the page's draft keeps them; an empty
// reason ignores nothing, and stopping takes the entry away.
function test_designer_publish_findings_ignored_on_the_tree()
{
	$got = designer_publish_findings_test_eval('(function () {'
		. ' var t = { _id: "root", type: "root", props: {}, children: [] };'
		. ' var a = PgPublishFindings.ignore(t, "audit:img_alt:n1:0", "  Decorative  ");'
		. ' var b = PgPublishFindings.ignore(t, "seo:x::0", "   ");'
		. ' var long = PgPublishFindings.ignore(t, "seo:y::0", new Array(700).join("a"));'
		. ' var map1 = PgPublishFindings.ignored(t);'
		. ' PgPublishFindings.ignore(t, "seo:y::0", "");'
		. ' var map2 = PgPublishFindings.ignored(t);'
		. ' return [a, b, long, Object.keys(map1), map1["audit:img_alt:n1:0"], map1["seo:y::0"].length, map2, PgPublishFindings.ignored(null)];'
		. '})()');

	if ($got === null) {
		return;
	}

	pg_assert_same(true, $got[0]);
	pg_assert_same(false, $got[1], 'an empty reason ignores nothing');
	pg_assert_same(true, $got[2]);
	pg_assert_same(array('audit:img_alt:n1:0', 'seo:y::0'), $got[3]);
	pg_assert_same('Decorative', $got[4]);
	pg_assert_same(500, $got[5], 'the reason is cut at 500 characters');
	pg_assert_same(array('audit:img_alt:n1:0' => 'Decorative'), $got[6], 'stopped: the entry is gone');
	pg_assert_same(array(), $got[7]);
}

// A page's findings split: the ones counted, the ignored ones with their
// reason (never a blocking one), the fixed ones; the summary counts only the
// first.
function test_designer_publish_findings_split_ignored_and_fixed()
{
	$got = designer_publish_findings_test_eval('(function () {'
		. ' var found = [{ id: "a", level: "block", group: "seo" }, { id: "b", level: "look", group: "a11y" },'
		. '  { id: "c", level: "look", group: "a11y" }, { id: "d", level: "look", group: "content" }];'
		. ' var s = PgPublishFindings.split(found, { a: "no", b: "Decorative" }, { d: true });'
		. ' return [s.shown.map(function (f) { return f.id; }), s.ignored.map(function (f) { return [f.id, f.reason]; }),'
		. '  s.fixed.map(function (f) { return f.id; }), PgPublishFindings.summary(s.shown).state, PgPublishFindings.summary(s.shown).look];'
		. '})()');

	if ($got === null) {
		return;
	}

	pg_assert_same(array('a', 'c'), $got[0], 'a blocking finding is never ignored');
	pg_assert_same(array(array('b', 'Decorative')), $got[1]);
	pg_assert_same(array('d'), $got[2]);
	pg_assert_same('block', $got[3]);
	pg_assert_same(1, $got[4]);
}

// The headings a missing H1 offers: in the page's order, at most three,
// a heading item or a semantic h1-h6, the words read from its text or its
// children, cut at 60 characters; an empty heading and one inside a shared
// component are left out.
function test_designer_publish_findings_headings_offered()
{
	$long = str_repeat('Long words ', 10);
	$got = designer_publish_findings_test_eval('(function () {'
		. ' var t = { _id: "r", type: "root", props: {}, children: ['
		. '  { _id: "s1", type: "shared_ref", props: { sharedId: 4 }, children: [{ _id: "x", type: "content", props: { contentType: "heading", tag: "h2", text: "In a component" }, children: [] }] },'
		. '  { _id: "e", type: "content", props: { contentType: "heading", tag: "h2", text: "  " }, children: [] },'
		. '  { _id: "p", type: "content", props: { contentType: "heading", tag: "span", text: "Badge" }, children: [] },'
		. '  { _id: "a", type: "content", props: { contentType: "heading", tag: "h3", text: "Summer <b>sale</b> &amp; more" }, children: [] },'
		. '  { _id: "sec", type: "semantic", props: { tag: "section" }, children: ['
		. '   { _id: "b", type: "semantic", props: { tag: "H4" }, children: [{ _id: "bt", type: "content", props: { contentType: "text", text: "How it works" }, children: [] }] },'
		. '   { _id: "c", type: "content", props: { contentType: "heading", tag: "h4", text: ' . json_encode($long) . ' }, children: [] },'
		. '   { _id: "d", type: "content", props: { contentType: "heading", tag: "h5", text: "Fourth" }, children: [] } ] } ] };'
		. ' return [PgPublishFindings.headings(t), PgPublishFindings.headings(t, 5).length, PgPublishFindings.headings({ type: "root", children: [] }),'
		. '  PgPublishFindings.headingLevel(t.children[3]), PgPublishFindings.headingLevel(t.children[2])];'
		. '})()');

	if ($got === null) {
		return;
	}

	pg_assert_same(array('node' => 'a', 'text' => 'Summer sale & more', 'level' => 3), $got[0][0]);
	pg_assert_same(array('node' => 'b', 'text' => 'How it works', 'level' => 4), $got[0][1]);
	pg_assert_same('c', $got[0][2]['node']);
	pg_assert_same(trim(substr($long, 0, 60)) . '…', $got[0][2]['text'], 'cut at 60 characters');
	pg_assert_same(3, count($got[0]), 'at most three');
	pg_assert_same(4, $got[1], 'the empty heading, the span and the component are left out');
	pg_assert_same(array(), $got[2]);
	pg_assert_same(3, $got[3]);
	pg_assert_same(0, $got[4]);
}

// "Show me" walks through the counted findings that name an element; the
// pressed finding of the page itself keeps its place; a step stops at the
// ends; a finding put right since gives its place to the next one.
function test_designer_publish_findings_show_me_walk()
{
	$got = designer_publish_findings_test_eval('(function () {'
		. ' var F = PgPublishFindings;'
		. ' var shown = [{ id: "a", node: "n1", level: "look" }, { id: "t", node: "", level: "block" }, { id: "x", node: "n9", level: "failed" },'
		. '  { id: "b", node: "n2", level: "look" }, { id: "c", node: "n3", level: "block" }];'
		. ' var w = F.walkList(shown); var wt = F.walkList(shown, "t");'
		. ' var at = function (r) { return r ? [r.index, r.total, r.finding.id] : null; };'
		. ' var left = F.walkList([shown[0], shown[4]]);'
		. ' return [w.map(function (f) { return f.id; }), wt.map(function (f) { return f.id; }),'
		. '  at(F.walkAt(w, "a", 0)), at(F.walkAt(w, "a", 1)), at(F.walkAt(w, "a", -1)), at(F.walkAt(w, "c", 1)),'
		. '  at(F.walkAt(left, "b", 1, 1)), at(F.walkAt(left, "b", -1, 1)), at(F.walkAt(left, "c", 1, 9)),'
		. '  F.walkAt([], "a", 1), at(F.walkAt(wt, "t", 1)), F.walkList(null).length];'
		. '})()');

	if ($got === null) {
		return;
	}

	pg_assert_same(array('a', 'b', 'c'), $got[0], 'findings that name an element; a failed check is not walked');
	pg_assert_same(array('a', 't', 'b', 'c'), $got[1], 'the pressed finding of the page keeps its place');
	pg_assert_same(array(0, 3, 'a'), $got[2]);
	pg_assert_same(array(1, 3, 'b'), $got[3], 'next');
	pg_assert_same(array(0, 3, 'a'), $got[4], 'previous stops at the first');
	pg_assert_same(array(2, 3, 'c'), $got[5], 'next stops at the last');
	pg_assert_same(array(1, 2, 'c'), $got[6], 'b put right: next lands on the one after it');
	pg_assert_same(array(0, 2, 'a'), $got[7], 'b put right: previous lands on the one before it');
	pg_assert_same(array(1, 2, 'c'), $got[8], 'an old index past the end is kept at the last');
	pg_assert_same(null, $got[9], 'nothing left');
	pg_assert_same(array(2, 4, 'b'), $got[10]);
	pg_assert_same(0, $got[11]);
}

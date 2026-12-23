<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for going back in the Page Design Studio's History panel: what the
 * question before a local snapshot or a published revision is loaded says
 * (the shared components that go back on every page, what was deleted since,
 * what stays), and a snapshot the browser could not keep.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs functions of the designer's source under Node, $before them and
// $after (which logs JSON) behind; null where Node is not there.
function _designer_older_version_run(array $names, $before, $after)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$script = 'function _sdT(s, v) { return s.replace("{var}", v); }' . "\n" . $before . "\n";

	foreach ($names as $name) {
		$from = strpos($source, '    function ' . $name . '(');
		$to = ($from === false) ? false : strpos($source, "\n    }\n", $from);

		if ($to === false) {
			pg_assert_true(false, 'the designer has ' . $name . '()');

			return null;
		}

		$script .= substr($source, $from, $to + 7 - $from);
	}

	$file = tempnam(sys_get_temp_dir(), 'pgolder');
	file_put_contents($file, $script . $after);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same(0, $code, implode("\n", $out));

	return json_decode(implode("\n", $out), true);
}

// Loading a snapshot puts its copy of every shared component back, so the
// next save wrote a header a colleague had changed since over theirs on every
// page. The question names the ones that go back, and only those.
function test_designer_older_version_snapshot_names_the_components()
{
	$r = _designer_older_version_run(
		array('_sdTreeSharedNames', '_sdSnapshotShared', '_sdSnapshotQuestion'),
		'function _sdSharedTreeJSON(t) { return JSON.stringify(t); }'
		. 'var _sharedCache = { 7: { name: "Header", tree: { a: 2 } }, 8: { name: "Footer", tree: { a: 1 } } };',
		'var snap = { styleName: "Shop", shared: { 7: "{\"a\":1}", 8: "{\"a\":1}", 9: "{\"a\":1}", 10: "broken" },'
		. ' tree: { type: "root", children: [ { type: "shared_ref", props: { sharedId: 9, sharedName: "Banner" }, children: [] }, { type: "shared_ref", props: { sharedId: 7, sharedName: "Header" } } ] } };'
		. 'var s = _sdSnapshotShared(snap);'
		. 'console.log(JSON.stringify({ back: s.back, gone: s.gone, keep: Object.keys(s.shared),'
		. ' other: _sdSnapshotQuestion(snap, s, "Blog"), same: _sdSnapshotQuestion({ styleName: "Shop" }, { back: [], gone: [], shared: {} }, "Shop") }));');

	if ($r === null) {
		return;
	}

	pg_assert_same(array('Header'), $r['back'], 'only the component that differs');
	pg_assert_same(array('Banner'), $r['gone'], 'deleted since');
	pg_assert_same(array('7', '8'), $r['keep'], 'a deleted component is not written back');
	pg_assert_contains('on every page that shows them: Header.', $r['other']);
	pg_assert_contains('do not come back: Banner.', $r['other']);
	pg_assert_contains('"Shop"', $r['other'], 'a snapshot of another design says so');
	pg_assert_same('This will replace your current work. Are you sure?', $r['same'], 'nothing more to say');
}

// The question before a revision is loaded: what stays as it is now, and
// what the revision needs that is no longer there.
function test_designer_older_version_revision_question()
{
	$r = _designer_older_version_run(array('_sdRevisionQuestion'), '',
		'console.log(JSON.stringify({ plain: _sdRevisionQuestion({}), gone: _sdRevisionQuestion({ gone: ["Banner", "photo.jpg"] }) }));');

	if ($r === null) {
		return;
	}

	pg_assert_contains('title, description, address', $r['plain']);
	pg_assert_true(strpos($r['plain'], 'Deleted since') === false);
	pg_assert_contains('do not come back: Banner, photo.jpg.', $r['gone']);
}

// A snapshot the browser had no room for was not kept, and nothing said so.
function test_designer_older_version_snapshot_not_kept_is_said()
{
	$r = _designer_older_version_run(array('_sdSnapshotTake'),
		'var said = [], keeps = true; function esc(s) { return s; } function sdToast(t, k) { said.push(k); }'
		. 'function saveSnapshot() { return keeps; }',
		'var a = _sdSnapshotTake("x"); keeps = false; var b = _sdSnapshotTake("x");'
		. 'console.log(JSON.stringify({ a: a, b: b, said: said }));');

	if ($r === null) {
		return;
	}

	pg_assert_same(array('a' => true, 'b' => false, 'said' => array('error')), $r);

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_same(2, preg_match_all('~_sdSnapshotTake\(n(?:ame)?\.trim~', $source), 'the panel\'s button and the command palette');
}

// What a revision's tree names: its shared components by id, and the site's
// own pictures and videos, each once; an address elsewhere is none of them.
function test_designer_older_version_revision_uses()
{
	$tree = array('type' => 'root', 'children' => array(
		array('type' => 'shared_ref', 'props' => array('sharedId' => 7, 'sharedName' => 'Header'), 'children' => array()),
		array('type' => 'semantic', 'props' => array('tag' => 'section'), 'children' => array(
			array('type' => 'content', 'props' => array('contentType' => 'image', 'src' => '/shop/a%20b.jpg?v=1'), 'children' => array()),
			array('type' => 'content', 'props' => array('contentType' => 'image', 'src' => '/shop/a%20b.jpg'), 'children' => array()),
			array('type' => 'content', 'props' => array('contentType' => 'image', 'src' => 'https://elsewhere.test/c.jpg'), 'children' => array()),
			array('type' => 'content', 'props' => array('contentType' => 'image', 'src' => ''), 'children' => array()),
		)),
		array('type' => 'shared_ref', 'props' => array('sharedId' => '9'), 'children' => array()),
	));

	pg_assert_same(array('components' => array(7 => 'Header', 9 => '#9'), 'files' => array('a b.jpg')), pg_page_revision_uses($tree, '/shop/', array()));
	pg_assert_same(array('components' => array(), 'files' => array()), pg_page_revision_uses(null, '/', array()));
}

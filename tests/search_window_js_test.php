<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The panel's search window (assets/js/pg_search_window.js): where the found
 * words are marked, whichever way their letters are written, and its keys
 * and states: the active line, Enter while an answer is on its way, a late
 * answer, the waiting sign, a failure's words, the filters, the line that
 * reads more of a group. The panel's search box (tests/panel_search_box_test.php)
 * and the Workspace's stand on it. Runs in Node over a small stand-in for the
 * page; skipped where Node cannot run.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/search_window_run.php');

// Runs $body over the window alone (search_window_run()).
function search_window_js_test_run($body)
{
	return search_window_run($body);
}

// The marked pieces are cut out of the text as it is written, so a fold
// that is shorter than the text still marks the right letters.
function test_search_window_marks_the_words_as_written()
{
	$cases = array(
		array('İstanbul Şubesi', 'istanbul', array('İstanbul')),
		array('Işık IŞIK ışık', 'isik', array('Işık', 'IŞIK', 'ışık')),
		array('Can Yıldız', 'YILDIZ', array('Yıldız')),
		array('İİİ izmir', 'İZMİR', array('izmir')),
		array('Kraft ambalaj', 'AMBALAJ', array('ambalaj')),
		array('Çağla', 'cagla', array('Çağla')),
		array("I\u{307}stanbul", 'istanbul', array("I\u{307}stanbul")),
		array("a i\u{307}zmir b", 'İzmir', array("i\u{307}zmir")),
		array("S\u{327}u\u{308}kru\u{308} Bey", 'şükrü', array("S\u{327}u\u{308}kru\u{308}")),
		array('Şükrü Bey', "s\u{327}u\u{308}kru\u{308}", array('Şükrü')),
		array('😀 İade 😀', 'iade', array('İade')),
		array('Ankara', 'izmir', array()),
		array('Ankara', '  ', array()),
		array('', 'a', array()),
	);

	$got = search_window_js_test_run('return ' . json_encode($cases) . '.map(function (c) {
		return W.pure.marks(c[0], c[1]).map(function (place) { return c[0].slice(place[0], place[1]); });
	});');

	if ($got === null) {
		return;
	}

	foreach ($cases as $i => $case) {
		pg_assert_same($case[2], $got[$i], json_encode($case[0]) . ' by ' . json_encode($case[1]));
	}
}

// Arrows go round, Enter runs the active line's choice once the window has
// closed, and a choice that returns nothing keeps it open.
function test_search_window_keys()
{
	$got = search_window_js_test_run('
		var page = opened({ choose: function (item, how) {
			page.log.push(item.title + (how.shift ? " shift" : ""));
			return (item.title === "stay") ? null : function () { page.log.push("after, open " + page.box.isOpen()); };
		} });
		var out = {};
		page.type("ab");
		await page.answer({ query: "ab", groups: [{ title: "G", items: [{ title: "one" }, { title: "two" }, { title: "stay" }] }, { title: "Empty", items: [] }] });
		out.first = page.active();
		page.key("ArrowUp"); out.up = page.active();
		page.key("Enter"); out.kept = page.box.isOpen();
		page.key("ArrowDown"); page.key("ArrowDown"); out.down = page.active();
		out.described = page.input.getAttribute("aria-activedescendant");
		page.key("Enter", { shiftKey: true });
		out.open = page.box.isOpen();
		out.log = page.log;
		out.groups = page.all("pg-search-window-group").length;
		out.live = page.live();
		return out;');

	if ($got === null) {
		return;
	}

	pg_assert_same('one', $got['first'], 'the first line is active');
	pg_assert_same('stay', $got['up'], 'up from the first is the last');
	pg_assert_true($got['kept'], 'nothing returned keeps the window open');
	pg_assert_same('two', $got['down']);
	pg_assert_same('box-opt-1', $got['described'], 'the field names the active line');
	pg_assert_false($got['open'], 'a choice closes it');
	pg_assert_same(array('stay', 'two shift', 'after, open false'), $got['log'], 'the choice runs after the window has closed');
	pg_assert_same(1, $got['groups'], 'a group with no line is not drawn');
	pg_assert_same('count 3', $got['live']);
}

// The dialog's 'shown' comes once its animation has ended; the letters typed
// before it stay, and only the first of them replaces the last search.
function test_search_window_keeps_the_first_letters_typed()
{
	$answer = search_window_run(<<<'JS'
    const page = opened({});
    const field = page.input;
    const node = document.body.children[0];
    const round = (opening, hidden) => {
        node.fire('hidden');
        document.activeElement = null;
        document.hidden = hidden;
        window.pgUI.dialog.show = () => {};
        page.box.open(opening);
        letters('Al');
        document.hidden = false;
        node.fire('shown');
        letters('l');

        return field.value;
    };
    const answers = {};

    field.value = '';
    answers.first = round();
    answers.second = round();
    answers.handed = round({ query: 'tax ' });
    answers.late = round(undefined, true);
    page.box.open();
    letters('!');
    answers.again = field.value;

    return answers;
JS
	);

	if ($answer === null) {
		pg_skip('Node is not available.');
		return;
	}

	pg_assert_same('All', $answer['first'], 'an empty field keeps every letter');
	pg_assert_same('All', $answer['second'], 'the words of the last time are replaced once');
	pg_assert_same('tax All', $answer['handed'], 'words handed in are added to');
	pg_assert_same('l', $answer['late'], 'a field that took no focus at the opening takes it when shown, selected');
	pg_assert_same('l!', $answer['again'], 'asked for while open, the caret stays');
}

// The field takes the focus in a dialog Bootstrap still keeps hidden.
function test_search_window_field_is_visible_from_the_start()
{
	$css = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/css/backend.src.css');

	pg_assert_same(1, preg_match('/^\.pg-search-window\[open\] \.pg-search-window-input \{\s*visibility: visible;\s*\}/m', $css), 'the rule stands');
}

// Enter opens no line of the words before while the answer to the new ones
// is on its way, and an answer that comes late is dropped.
function test_search_window_waits_for_the_last_answer()
{
	$got = search_window_js_test_run('
		var page = opened({ choose: function (item) { page.log.push(item.title); return null; } });
		var out = {};
		page.type("ab");
		await page.answer({ query: "ab", groups: [{ title: "G", items: [{ title: "old" }] }] });
		page.input.value = "abc"; page.input.fire("input");
		page.key("Enter");
		out.askedAtOnce = page.asked.slice();
		page.key("Enter");
		out.waiting = page.log.slice();
		page.input.value = "abcd"; page.input.fire("input"); page.key("Enter");
		await page.answer({ query: "abc", groups: [{ title: "G", items: [{ title: "late" }] }] }, 1);
		out.late = page.active();
		await page.answer({ query: "abcd", groups: [{ title: "G", items: [{ title: "new" }] }] }, 2);
		page.key("Enter");
		out.log = page.log;
		return out;');

	if ($got === null) {
		return;
	}

	pg_assert_same(array('ab', 'abc'), $got['askedAtOnce'], 'Enter before the pause ends asks at once');
	pg_assert_same(array(), $got['waiting'], 'no line of the words before is opened');
	pg_assert_same('old', $got['late'], 'a late answer is dropped');
	pg_assert_same(array('new'), $got['log'], 'then Enter opens the new one');
}

// A slow answer shows the sign and leaves the lines there are; with none the
// list says that it searches. A quick one shows no sign.
function test_search_window_waiting_sign()
{
	$got = search_window_js_test_run('
		var page = opened({});
		var out = {};
		var look = function () { return [page.all("spinner-border").length, page.list.getAttribute("aria-busy"), page.list.textContent, page.live()]; };
		page.type("ab"); out.quick = look();
		await page.pause(260); out.empty = look();
		await page.answer({ query: "ab", groups: [{ title: "G", count: false, items: [{ title: "one" }] }] }); out.answered = look();
		page.type("abc"); await page.pause(260); out.lines = look();
		page.type("");
		out.wiped = look();
		return out;');

	if ($got === null) {
		return;
	}

	pg_assert_same(array(0, null, 'nothing', ''), $got['quick'], 'no sign at once');
	pg_assert_same(array(1, 'true', 'waiting', 'waiting'), $got['empty'], 'an empty list says it');
	pg_assert_same(array(0, null, 'Gone', 'count 1'), $got['answered'], 'the sign goes with the answer');
	pg_assert_same(array(1, 'true', 'Gone', 'waiting'), $got['lines'], 'the lines stay under the sign');
	pg_assert_same(array(0, null, 'nothing', ''), $got['wiped'], 'and it goes when the field is emptied');
}

// The server's reason is shown; the browser's own words for a request that
// never arrived are not.
function test_search_window_failure_words()
{
	$got = search_window_js_test_run('
		var page = opened({});
		var out = [];
		var errors = [new Error("Your session has expired."), new TypeError("Failed to fetch"), null, { status: "error", message: "No." }];
		for (var i = 0; i < errors.length; i++) {
			page.type("ab" + i);
			await page.answer(errors[i], i, true);
			out.push([page.list.textContent, page.list.children[0].getAttribute("role")]);
		}
		page.type("found");
		await page.answer({ groups: [{ title: "G", items: [{ title: "one" }] }] });
		page.type("lost");
		await page.answer(null, undefined, true);
		out.push([page.live(), null]);
		return out;');

	if ($got === null) {
		return;
	}

	pg_assert_same(array(array('Your session has expired.', 'alert'), array('failed', 'alert'), array('failed', 'alert'), array('No.', 'alert'), array('', null)), $got, 'the last entry: the count said before is gone');
}

// The filters are drawn again after a pick, which searches at once; refused
// words ask nothing; the empty field's lines are not active, and up from
// them starts at the last.
function test_search_window_filters_and_the_empty_field()
{
	$got = search_window_js_test_run('
		var value = "a";
		var page = opened({
			refuse: function (typed) { return (typed.length < 2) ? "short" : ""; },
			filters: function () { return [{ look: "chips", value: value, pick: function (key) { value = key; }, options: [{ key: "a", label: "A" }, { key: "b", label: "B", off: value === "b" }] }]; },
			before: function () { return { groups: [{ title: "Last", count: false, action: { label: "Forget", run: function () { page.log.push("forget"); } }, items: [{ title: "x" }, { title: "y" }] }] }; }
		});
		var out = {};
		out.resting = page.active();
		page.key("ArrowUp"); out.up = page.active();
		page.all("pg-search-window-action")[0].fire("click");
		page.type("z"); out.short = [page.list.textContent, page.asked.length];
		page.type("zz");
		page.all("pg-search-window-kind")[1].fire("click");
		out.asked = page.asked;
		out.pressed = page.all("pg-search-window-kind").map(function (chip) { return chip.getAttribute("aria-pressed") + " " + chip.disabled; });
		out.log = page.log;
		out.query = page.box.query();
		return out;');

	if ($got === null) {
		return;
	}

	pg_assert_same(null, $got['resting'], 'no active line before typing');
	pg_assert_same('y', $got['up'], 'up starts from the last line');
	pg_assert_same(array('short', 0), $got['short'], 'refused words are not asked');
	pg_assert_same(array('zz', 'zz'), $got['asked'], 'a pick searches again');
	pg_assert_same(array('false false', 'true true'), $got['pressed'], 'and is drawn');
	pg_assert_same(array('forget'), $got['log']);
	pg_assert_same('zz', $got['query']);
}

// A group's last line reads further ones: Enter on it keeps the window open,
// the new lines stand under the old ones with the first of them active, and
// the line goes with the last page. A page that fails says why above it and
// can be asked again; words typed meanwhile drop its answer.
function test_search_window_reads_more_of_a_group()
{
	$got = search_window_js_test_run('
		var pages = [];
		var more = function () { return { label: "More", load: function () { return new Promise(function (resolve, reject) { pages.push({ resolve: resolve, reject: reject }); }); } }; };
		var page = opened({ choose: function (item) { page.log.push(item.title); return null; } });
		var titles = function () { return page.list.children.map(function (node) { return node.textContent; }); };
		var out = {};
		var first = { query: "ab", groups: [{ title: "G", count: false, items: [{ title: "one" }, { title: "two" }], more: more() }, { title: "H", count: false, items: [{ title: "last" }] }] };
		page.type("ab");
		await page.answer(first);
		out.drawn = titles(); out.live = page.live();
		page.key("ArrowDown"); page.key("ArrowDown"); out.onMore = page.active();
		page.key("Enter"); page.key("Enter");
		out.askedOnce = pages.length;
		pages[0].reject({ status: "error", message: "No." }); await page.pause(0);
		out.failed = titles(); out.failedActive = page.active(); out.role = page.all("fg-danger")[0].getAttribute("role");
		page.key("Enter");
		pages[1].resolve({ items: [{ title: "three" }], more: null }); await page.pause(0);
		out.read = titles(); out.readActive = page.active(); out.readLive = page.live();
		out.ids = page.all("pg-search-window-item").map(function (node) { return node.id; });
		page.key("Enter");
		page.type("abc");
		await page.answer({ query: "abc", groups: [{ title: "G", count: false, items: [{ title: "new" }], more: more() }] });
		page.key("ArrowDown"); page.key("Enter");
		page.type("abcd");
		pages[2].resolve({ items: [{ title: "late" }] }); await page.pause(0);
		out.dropped = titles();
		out.log = page.log; out.open = page.box.isOpen();
		return out;');

	if ($got === null) {
		return;
	}

	pg_assert_same(array('G', 'one', 'two', 'More', 'H', 'last'), $got['drawn'], 'the line stands under its group');
	pg_assert_same('count 3', $got['live'], 'and is not counted');
	pg_assert_same('More', $got['onMore'], 'the arrows reach it');
	pg_assert_same(1, $got['askedOnce'], 'a second Enter waits for the first');
	pg_assert_same(array('G', 'one', 'two', 'No.', 'More', 'H', 'last'), $got['failed'], 'the reason stands above it');
	pg_assert_same('More', $got['failedActive'], 'Enter asks again');
	pg_assert_same('alert', $got['role']);
	pg_assert_same(array('G', 'one', 'two', 'three', 'H', 'last'), $got['read'], 'the last page takes the line away');
	pg_assert_same('three', $got['readActive'], 'the first new line is active');
	pg_assert_same('count 4', $got['readLive']);
	pg_assert_same(array('box-opt-0', 'box-opt-1', 'box-opt-2', 'box-opt-3'), $got['ids'], 'each line has an id of its own');
	pg_assert_same(array('G', 'new', 'More'), $got['dropped'], 'a page of the words before is dropped');
	pg_assert_same(array('three'), $got['log'], 'the line itself is no choice');
	pg_assert_true($got['open']);
}

// Groups that come after the answer (data.later) still join it when "Show
// more" was pressed before they came, and are dropped once the words change.
function test_search_window_late_group_joins_after_more()
{
	$got = search_window_js_test_run('
		var page = opened({});
		var titles = function () { return page.list.children.map(function (node) { return node.textContent; }); };
		var late = function () { var one = {}; one.promise = new Promise(function (resolve) { one.come = resolve; }); return one; };
		var screens = [{ title: "S", count: false, items: [{ title: "screen" }] }];
		var answer = function (later, more) { return { query: "ab", later: later.promise, groups: [{ title: "G", count: false, items: [{ title: "one" }], more: { label: "More", load: function () { return more.promise; } } }] }; };
		var out = {};
		var before = late(), beforeMore = late();
		page.type("ab");
		await page.answer(answer(before, beforeMore));
		page.key("ArrowDown"); page.key("Enter");
		before.come(screens); await page.pause(0);
		out.joined = titles();
		beforeMore.come({ items: [{ title: "two" }], more: null }); await page.pause(0);
		out.read = titles();
		var old = late();
		page.type("abc");
		await page.answer(answer(old, late()));
		page.type("abcd");
		await page.answer({ query: "abcd", groups: [{ title: "G", count: false, items: [{ title: "new" }] }] });
		old.come(screens); await page.pause(0);
		out.dropped = titles();
		return out;');

	if ($got === null) {
		return;
	}

	pg_assert_same(array('G', 'one', 'More', 'S', 'screen'), $got['joined'], 'joins while more is read');
	pg_assert_same(array('G', 'one', 'two', 'S', 'screen'), $got['read'], 'and stays when more has come');
	pg_assert_same(array('G', 'new'), $got['dropped'], 'the groups of the words before are dropped');
}

// The window is a panel part: no word, action or address of the Workspace
// stands in it, and both search boxes are drawn with it. It is on every panel
// screen, the Workspace's too, so it sits in the panel's bundle alone.
function test_search_window_knows_no_workspace()
{
	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_search_window.js');
	$code = (string) preg_replace('#/\*.*?\*/#s', '', $js);

	pg_assert_false(strpos($code, 'PGWs'), 'nothing borrowed from workspace.js');
	pg_assert_same(0, preg_match('/[\'"\s]ws[-_]/', $code), 'no Workspace class, id or action');

	$bundles = pg_js_bundles();
	pg_assert_same(array('assets/js/workspace_palette.js'), $bundles['assets/js/workspace_palette.min.js'], 'the Workspace adds its box alone');

	$panel = array_flip($bundles['assets/js/backend.min.js']);
	pg_assert_true($panel['assets/js/backend.src.js'] < $panel['assets/js/pg_search_window.js'], 'the window calls the panel script');
	pg_assert_true($panel['assets/js/pg_search_window.js'] < $panel['assets/js/pg_panel_search.js'], 'the window runs before the box');

	foreach (array('workspace_palette.js', 'pg_panel_search.js') as $box) {
		pg_assert_contains('window.pgSearchWindow({', (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/' . $box), $box . ' is made with it');
	}
}

// The window's colour is the Workspace's where that is set and the panel's
// elsewhere: a rule that read --ws-accent alone drew the active line with no
// colour on a panel screen.
function test_search_window_accent_everywhere()
{
	$css = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/css/backend.src.css');

	pg_assert_contains('--pg-search-window-accent: var(--ws-accent, var(--pg-primary-ink));', $css);
	pg_assert_contains('--pg-search-window-accent-rgb: var(--ws-accent-rgb, var(--pg-primary-ink-rgb));', $css);

	preg_match_all('/^\.pg-search-window[^{]*\{[^}]*\}/m', $css, $rules);
	pg_assert_true(count($rules[0]) > 20, 'the rules are found');

	foreach ($rules[0] as $rule) {
		$rest = preg_replace('/--pg-search-window-accent(-rgb)?: [^;]*;/', '', $rule);
		pg_assert_false(strpos($rest, '--ws-') !== false, 'no Workspace colour read directly: ' . strtok($rule, '{'));
	}
}

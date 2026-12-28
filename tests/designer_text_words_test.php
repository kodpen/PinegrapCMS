<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a markup text opened as words (_sdWordsOpen()): what the Text
 * field of Options shows somebody who edits content only, and what an edit
 * there stores. What is typed stays text, a field opened and closed stores
 * nothing, and the markup, the untouched words and their codes stay as they
 * were. The functions are cut out of assets/js/style_designer.src.js and run
 * under Node; on a machine without Node they are skipped.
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

function designer_text_words_fn($source, $name)
{
	$from = strpos($source, "\n    function " . $name . '(');
	pg_assert_true($from !== false, 'the designer has ' . $name . '()');
	$to = strpos($source, "\n    }\n", (int) $from);

	return substr($source, (int) $from, $to - $from + 7);
}

// Runs `$script` after the named functions; its `out` comes back decoded,
// null without Node. type(w, "a", "b") writes values one after the other,
// "|" marking the caret, and answers the last stored text.
function designer_text_words_run($script, $names = array('_sdWordsOpen'))
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$js = 'var NAMED = { amp: "&", lt: "<", gt: ">", quot: "\"", nbsp: "\u00a0", copy: "\u00a9", rsquo: "\u2019", middot: "\u00b7" };'
		// The browser's reading of codes: with or without the semicolon for
		// the old names, the rest left as it is.
		. 'function _sdDecodeEntities(s) { return String(s).replace(/&(?:#(\d+)|#x([\da-f]+)|([a-z]+));?/gi, function (m, d, x, n) {'
		. ' if (d || x) return String.fromCodePoint(d ? parseInt(d, 10) : parseInt(x, 16));'
		. ' return Object.prototype.hasOwnProperty.call(NAMED, n) ? NAMED[n] : m; }); }'
		. 'var _SD_RICH_TEXT_CONTENT = { heading: 1, link: 1, paragraph: 1, span: 1, text: 1 }, out = null;'
		. 'function type(w) { var got = null; Array.prototype.slice.call(arguments, 1).forEach(function (v) {'
		. ' var at = v.indexOf("|"); got = w.set(v.replace("|", ""), at === -1 ? undefined : at); }); return got; }'
		. 'function edit(text) { var w = _sdWordsOpen(text); return type.apply(null, [w].concat(Array.prototype.slice.call(arguments, 1))); }';

	foreach ($names as $name) {
		$js .= designer_text_words_fn($source, $name);
	}

	$file = tempnam(sys_get_temp_dir(), 'pgwords');
	file_put_contents($file, $js . "\n" . $script . "\nconsole.log(JSON.stringify(out));");
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same(0, $code, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	return json_decode(implode("\n", $out), true);
}

// Each case: what is asked => array(the JavaScript, the expected value).
function designer_text_words_cases($cases)
{
	$res = designer_text_words_run('out = [' . implode(",\n", array_column($cases, 0)) . '];');

	if ($res === null) {
		return;
	}

	$i = 0;

	foreach ($cases as $what => $case) {
		pg_assert_same($case[1], $res[$i++], $what);
	}
}

function test_designer_text_words_are_shown_without_codes()
{
	$show = function ($text) {
		return '_sdWordsOpen(' . json_encode($text) . ').shown()';
	};

	designer_text_words_cases(array(
		'an ampersand' => array($show('Q&amp;A'), 'Q&A'),
		'a tag written as text' => array($show('&lt;b&gt;'), '<b>'),
		'a code written as text stays one' => array($show('&amp;lt;'), '&lt;'),
		'a bare ampersand' => array($show('AT&T & co'), 'AT&T & co'),
		'an old code without its semicolon' => array($show('&copy 2026'), '© 2026'),
		'a no-break space reads as a space' => array($show('a&nbsp;b'), 'a b'),
		'markup is not shown' => array($show('Hello <b class="x>y">bold</b> <a href="/p?a=1&amp;b=2">link</a>'), 'Hello bold link'),
		'a line break is one' => array($show("One<br>\n  Two<br/>Three"), "One\nTwo\nThree"),
		'paragraphs stand on lines of their own' => array($show("<p>One</p>\n<p>Two</p>"), "One\nTwo"),
		'a list too' => array($show('Intro<ul><li>One</li><li>Two</li></ul>'), "Intro\nOne\nTwo"),
		'the space of the source' => array($show("\n    Hello\n    world\n"), 'Hello world'),
		'nothing hidden is shown' => array($show('A<!-- note --><script>x("<b>")</script><svg><title>t</title></svg>B'), 'AB'),
		'less than' => array($show('1 < 2'), '1 < 2'),
		'no text' => array($show(''), ''),
	));
}

function test_designer_text_words_typed_stay_text()
{
	designer_text_words_cases(array(
		'a tag typed at once' => array('edit("Hi", "Hi <b>x</b>|")', 'Hi &lt;b&gt;x&lt;/b&gt;'),
		'a tag typed letter by letter' => array('edit("", "<|", "<b|", "<b>|")', '&lt;b&gt;'),
		'a script pasted over everything' => array('edit("<b>Hi</b>", "<script>alert(1)</script>|")', '<b>&lt;script&gt;alert(1)&lt;/script&gt;</b>'),
		'a code typed is text' => array('edit("Hi", "Hi &lt;|")', 'Hi &amp;lt;'),
		'new words make no code with a bare ampersand' => array('edit("Q&A", "Q&lt;A|")', 'Q&amp;lt;A'),
		'nor behind letters that already stood there' => array('edit("a &l", "a &lt;b>|")', 'a &amp;lt;b&gt;'),
		'nor a tag with a bare less than' => array('edit("a < b", "a <| b", "a <b|")', 'a &lt;b'),
		'nor by taking out what stood between' => array('edit("a < b> c", "a <|b> c")', 'a &lt;b> c'),
		'an old code is closed before letters' => array('edit("&copy", "©x|")', '©x'),
		'a comment the renderer reads' => array('edit("", "<!--pg-shared-ref:1-->|")', '&lt;!--pg-shared-ref:1--&gt;'),
		'an attribute\'s end' => array('edit("<a href=\"/p\">x</a>", "\"onclick=\"y|")', '<a href="/p">"onclick="y</a>'),
		'Enter is a line break' => array('edit("One", "One\n|", "One\nTwo|")', 'One<br>Two'),
	));
}

function test_designer_text_words_unchanged_store_nothing_new()
{
	$texts = array('Q&amp;A', 'AT&T', '&copy 2026', '1 < 2', "\n  Hello <b>bold</b><br>\n next&nbsp;x &middot; y ", '<p>a</p><p>b</p>',
		'<i class="bi bi-star"></i> Star', '<b></b>', 'a<br>', '');
	$res = designer_text_words_run('out = ' . json_encode($texts) . '.map(function (t) {'
		. ' var w = _sdWordsOpen(t), s = w.shown();'
		. ' return [w.stored(), w.set(s, s.length), type(w, s + "x|"), w.set(s, s.length), type(w, "|"), w.set(s, 0)]; });');

	if ($res === null) {
		return;
	}

	foreach ($texts as $i => $text) {
		pg_assert_same($text, $res[$i][0], 'opened: ' . $text);
		pg_assert_same($text, $res[$i][1], 'closed as it was: ' . $text);
		pg_assert_true($text !== $res[$i][2], 'a letter is stored: ' . $text);
		pg_assert_same($text, $res[$i][3], 'the letter taken back gives the same bytes: ' . $text);
		pg_assert_same($text, $res[$i][5], 'emptied and written again gives the same bytes: ' . $text);
	}
}

function test_designer_text_words_keep_the_markup_around_an_edit()
{
	$t = '"Hello <b>bold</b> and <a href=\"/p\">link</a>&nbsp;&middot; end"';

	designer_text_words_cases(array(
		'a word before' => array('edit(' . $t . ', "Hi| bold and link · end")', 'Hi <b>bold</b> and <a href="/p">link</a>&nbsp;&middot; end'),
		'two places one after the other' => array('edit(' . $t . ', "Hi| bold and link · end", "Hi bold and link · fin|")', 'Hi <b>bold</b> and <a href="/p">link</a>&nbsp;&middot; fin'),
		'inside the bold word' => array('edit(' . $t . ', "Hello bolder| and link · end")', 'Hello <b>bolder</b> and <a href="/p">link</a>&nbsp;&middot; end'),
		'the link\'s word written anew stays the link' => array('edit(' . $t . ', "Hello bold and | · end", "Hello bold and here| · end")', 'Hello <b>bold</b> and <a href="/p">here</a>&nbsp;&middot; end'),
		'the link\'s word replaced at once' => array('edit(' . $t . ', "Hello bold and here| · end")', 'Hello <b>bold</b> and <a href="/p">here</a>&nbsp;&middot; end'),
		'the link\'s word taken out takes the empty link' => array('edit(' . $t . ', "Hello bold and | · end")', 'Hello <b>bold</b> and &nbsp;&middot; end'),
		'words after a link at the end are outside it' => array('edit("See <a href=\"/p\">this</a>", "See this now|")', 'See <a href="/p">this</a> now'),
		'words before a link at the start too' => array('edit("<a href=\"/p\">this</a>", "See |this")', 'See <a href="/p">this</a>'),
		'the same letter beside itself goes where the caret is' => array('edit("al<b>l</b>", "all|l")', 'all<b>l</b>'),
		'an icon stays when the words go' => array('edit("<i class=\"bi bi-star\"></i> Star", "|")', '<i class="bi bi-star"></i>'),
		'a line break is taken out' => array('edit("One<br>Two", "One|Two")', 'OneTwo'),
		'words at a line\'s start' => array('edit("One<br><b>Two</b>", "One\nx|Two")', 'One<br><b>xTwo</b>'),
		'joining two paragraphs loses neither' => array('edit("<p>One</p><p>Two</p>", "One|Two", "One.|Two")', '<p>One.</p><p>Two</p>'),
		'words at a paragraph\'s end' => array('edit("<p>One</p><p>Two</p>", "One!|\nTwo")', '<p>One!</p><p>Two</p>'),
		'half of a character written as one code' => array('edit("a&#128512;b", "a\ud83d\ude01|b")', "a\u{1F601}b"),
		'double spaces do not grow' => array('edit("a", "a |", "a  |", "a  b|", "a  bc|")', 'a  bc'),
		'without a caret the common ends stay' => array('edit("Hello <b>bold</b> end", "Hello bald end")', 'Hello <b>bald</b> end'),
	));
}

// Random edits: the field and the stored text always read the same, no tag
// is added, and nothing typed is read as one.
function test_designer_text_words_random_edits_stay_in_step()
{
	$res = designer_text_words_run('var seed = 7; function r(n) { seed = (seed * 16807) % 2147483647; return seed % n; }'
		. 'var T = ["Hello <b>bold</b> and <a href=\"/p\">a <i>link</i></a> end", "Q&amp;A &lt;b&gt; AT&T", "One<br>Two<br><em>Three</em>", "x < y & z"];'
		. 'var P = ["<", ">", "&", "lt;", "b", " ", "</b>", "<script>", "amp;", "é", "\"", "#60;"]; var bad = [];'
		. 'for (var i = 0; i < 1500; i++) { var t = T[r(T.length)], w = _sdWordsOpen(t), v = w.shown(), log = [];'
		. ' for (var k = 0; k < 8; k++) { var a = r(v.length + 1), b = Math.min(v.length, a + (r(2) ? r(6) : 0)), p = r(4) ? P[r(P.length)] : "";'
		. '  v = v.slice(0, a) + p + v.slice(b); var s = w.set(v, a + p.length); log.push(v);'
		. '  var tags = (s.match(/<\/?[a-z][^>]*>/gi) || []), own = (t.match(/<\/?[a-z][^>]*>/gi) || []);'
		. '  if (w.shown() !== v || tags.some(function (x) { return own.indexOf(x) === -1; })'
		. '   || _sdWordsOpen(s).shown().replace(/\s+/g, " ") !== v.replace(/\s+/g, " ")) { bad.push([t, log, s]); break; } } }'
		. 'out = bad.slice(0, 3);');

	if ($res === null) {
		return;
	}

	pg_assert_same(array(), $res, 'every edit reads back as it was written');
}

function test_designer_text_words_only_for_a_markup_text()
{
	$res = designer_text_words_run('var c = function (ct, t) { return { type: "content", props: { contentType: ct, text: t } }; };'
		. 'var s = { type: "semantic", props: { tag: "li", text: "Q&amp;A &lt;" } };'
		. 'var btn = { type: "component", props: { componentType: "btn", text: "A & B" } };'
		. 'out = { is: [c("heading"), c("link"), c("image"), s, btn, null].map(_sdTextIsMarkup),'
		. ' words: [_sdTextWords(c("heading", "<b>Q&amp;A</b>  &lt;b&gt;")), _sdTextWords(s), _sdTextWords(btn), _sdTextWords({})] };',
		array('_sdTextIsMarkup', '_sdTextWords'));

	if ($res === null) {
		return;
	}

	pg_assert_same(array(true, true, false, false, false, false), $res['is'], 'a heading and a link hold markup; a list item and a button plain words');
	pg_assert_same(array('Q&A <b>', 'Q&amp;A &lt;', 'A & B', ''), $res['words'], 'a row\'s hint and the search read a markup text without codes, a plain one as it is');
}

// The panel: the field of a content editor is marked as words, its writer
// goes through _sdWordsOpen() before anything is kept for undo.
function test_designer_text_words_field_is_wired()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');

	pg_assert_true(strpos($source, "(_sdTextIsMarkup(selectedNode) ? ' data-sd-words' : '')") !== false, 'the field of a markup text holds words');
	$bind = designer_text_words_fn($source, 'bindPropEvents');
	$write = strpos($bind, 'words.set(this.value, this.selectionEnd)');
	pg_assert_true($write !== false, 'its writer');
	pg_assert_true($write < strpos($bind, "saveState(_sdEditRun('prop:' + prop))"), 'no undo step for a field that changed nothing');
	pg_assert_true(strpos($bind, 'selectedNode.props[prop] = wordsText;') !== false, 'the markup is stored, not the words');
}

// One icon for an element everywhere: a heading's own level.
function test_designer_element_icon_is_one()
{
	$res = designer_text_words_run('var COMPONENTS = { btn: { icon: "bi-hand" } }, CONTENT = { heading: { icon: "bi-type-h1" }, image: { icon: "bi-image" } };'
		. 'var _sharedCache = { 1: { system_region_config: { a: 1 } }, 2: {} };'
		. 'var n = function (type, props) { return { type: type, props: props }; }, h = function (tag) { return n("content", { contentType: "heading", tag: tag }); };'
		. 'var all = [h("h1"), h("h2"), h("h3"), h("h4"), h("h5"), h("H6"), h(undefined), h("p"), h("small"), n("semantic", { tag: "h5" }), n("semantic", { tag: "ul" }),'
		. ' n("semantic", { tag: "figure" }), n("component", { componentType: "btn" }), n("content", { contentType: "image" }), n("shared_ref", { sharedId: "1" }), n("shared_ref", { sharedId: 2 }), n("row", {}), n("root", {})];'
		. 'out = { icons: all.map(_sdIdIcon), rows: all.map(_sdTreeIconHtml) };', array('_sdIdIcon', '_sdTreeIconHtml'));

	if ($res === null) {
		return;
	}

	pg_assert_same(array('bi-type-h1', 'bi-type-h2', 'bi-type-h3', 'bi-type-h4', 'bi-type-h5', 'bi-type-h6', 'bi-type-h2', 'bi-paragraph', 'bi-fonts',
		'bi-type-h5', 'bi-list-ul', 'bi-code-slash', 'bi-hand', 'bi-image', 'bi-cpu', 'bi-puzzle-fill', 'bi-layout-split', 'bi-filetype-html'), $res['icons'], 'each element\'s icon');

	foreach ($res['rows'] as $i => $row) {
		pg_assert_true(strpos($row, 'class="bi ' . $res['icons'][$i] . '"') !== false, 'the Overview\'s row shows the same: ' . $row);
	}
}

// The Translate section for a content editor (_sdTrWords()): the source and
// the translation as words; what goes to the server is markup for an inline
// text and escaped words for a plain one.
function test_designer_translate_section_reads_and_writes_words()
{
	$res = designer_text_words_run('function box(format, source, text, typed, locked) { var w = _sdTrWords({ format: format, source: source, locked: !!locked }, text);'
		. ' typed.forEach(function (v) { var at = v.indexOf("|"); w.set(v.replace("|", ""), at === -1 ? v.length : at); });'
		. ' return [w.source, w.shown, w.over, typed.length ? w.text() : null]; }'
		. 'var F = "Questions & <b>answers</b>";'
		. 'out = [box("inline", F, "", []), box("inline", F, "", ["Fragen & |answers", "Fragen & Antworten|"]), box("inline", F, "Fragen &amp; <b>Antworten</b>", ["Alle Fragen &| Antworten"]),'
		. ' box("inline", "Q&A &lt;b&gt;", "", ["F&A <b>|"]), box("inline", F, "Fragen <b>x</b>", ["|"]), box("inline", F, "", [], true),'
		. ' box("text", "Go & <see>", "", ["Los & <sieh> &lt;|"]), box("text", "Go", "Los & <x>", []), box("text", "Go", "Los", ["  "])];',
		array('_sdWordsOpen', '_sdTrWords'));

	if ($res === null) {
		return;
	}

	pg_assert_same(array('Questions & answers', 'Questions & answers', true, null), $res[0], 'a formatted text without a translation starts with its own words');
	pg_assert_same('Fragen &amp; <b>Antworten</b>', $res[1][3], 'written over part by part, the bold word stays');
	pg_assert_same(array('Questions & answers', 'Fragen & Antworten', false, 'Alle Fragen &amp; <b>Antworten</b>'), $res[2], 'a kept translation is read without codes and keeps its formatting');
	pg_assert_same(array('Q&A <b>', '', false, 'F&amp;A &lt;b&gt;'), $res[3], 'a text without formatting starts empty, a tag typed is text');
	pg_assert_same('', $res[4][3], 'an emptied box takes the translation away');
	pg_assert_same('', $res[5][1], 'a locked text shows no words that are not its translation');
	pg_assert_same(array('Go & <see>', '', false, 'Los &amp; &lt;sieh&gt; &amp;lt;'), $res[6], 'a plain text is sent escaped');
	pg_assert_same('Los & <x>', $res[7][1], 'and read as it is kept');
	pg_assert_same('', $res[8][3], 'spaces alone are no translation');

	// What the endpoint makes of them.
	require_once(PG_FUNCTIONS_DIR . '/includes/translate/store.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/translate/engines.php');

	pg_assert_same(false, pg_tr_text_loses_words($res[6][3], 'text'), 'a sign typed in a plain text is not refused as a tag');
	pg_assert_same('Los & <sieh> &lt;', pg_tr_sanitize_incoming($res[6][3], 'text'), 'the plain text is kept as typed');
	pg_assert_same('Fragen & <b>Antworten</b>', pg_tr_sanitize_incoming($res[1][3], 'inline'), 'the inline text keeps its tag');
	pg_assert_same('F&A &lt;b&gt;', pg_tr_sanitize_incoming($res[3][3], 'inline'), 'and a typed one stays words');
	$check = pg_tr_result_check('Questions & <b>answers</b>', pg_tr_sanitize_incoming($res[1][3], 'inline'), 'inline');
	pg_assert_true($check['ok'], 'the endpoint takes it');
}

<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for lists and quotes in Workspace texts (includes/workspace/render.php):
 * which lines are items ("- ", "* ", "1. ") or quoted ("> "), which runs of
 * them are drawn as a list (ws_text_blocks()) and which stay text as before,
 * how a message draws them (ws_render_body()), how the plain text an
 * assistant, a banner or an e-mail reads keeps them (ws_plain_text(),
 * ws_plain_line()), how a sum in an item is worked out (ws_calc_plain()),
 * and how a guest outside the team reads them (ws_guest_render(), the
 * approval mail); a ==highlight== drawn, read as words and left as text
 * where an old text holds equals signs.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Function definitions only: nothing in these files runs a query when loaded.
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/refs.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/render.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/calc.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/guests.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/approvals.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/approval_guests.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/file_edits.php');

// A text drawn with no tags resolved (none of these texts has one).
function workspace_render_test_html($body)
{
	return ws_render_body($body, array());
}

function workspace_render_test_plain($body)
{
	return ws_plain_text(array('id' => 1, 'role' => 0), $body, array());
}

function test_workspace_render_list_line_kinds()
{
	pg_assert_same(array('kind' => 'bullet', 'number' => 0, 'indent' => 0, 'text' => 'milk'), ws_list_line('- milk'));
	pg_assert_same(array('kind' => 'bullet', 'number' => 0, 'indent' => 0, 'text' => 'bread'), ws_list_line('* bread'));
	pg_assert_same(array('kind' => 'bullet', 'number' => 0, 'indent' => 2, 'text' => 'sub'), ws_list_line('  - sub'));
	pg_assert_same(array('kind' => 'number', 'number' => 1, 'indent' => 0, 'text' => 'first'), ws_list_line('1. first'));
	pg_assert_same(array('kind' => 'number', 'number' => 12, 'indent' => 0, 'text' => 'twelfth'), ws_list_line('12. twelfth'));
	pg_assert_same(array('kind' => 'quote', 'number' => 0, 'indent' => 0, 'text' => 'said'), ws_list_line('> said'));
	pg_assert_same(array('kind' => 'quote', 'number' => 0, 'indent' => 0, 'text' => ''), ws_list_line('>'), 'an empty line of a quote');

	foreach (array('-', '- ', '-milk', '**bold**', '- [ ] task', '- [x] done', '* * *', '- - -', '2026. yılında', '1.5 kg', '>quoted', '->', 'text - dash', '', '01. Intro') as $line) {
		pg_assert_same(null, ws_list_line($line), 'not an item: "' . $line . '"');
	}
}

// Every text here was written before lists were drawn: it looks as it did.
function test_workspace_render_old_shapes_stay_text()
{
	$bodies = array(
		'sub-bullets'                   => "- fruit\n  - apple\n  - pear\n- bread",
		'a paragraph between bullets'   => "- milk\nfrom the corner shop\n- bread",
		'a numbered list broken by text' => "1. Open the box\nCarefully.\n2. Take it out",
		'a Turkish ordinal'             => '1. Lig maçı yarın',
		'one numbered line'             => '1. only one',
		'numbers that skip'             => "1. first\n3. third",
		'numbers that start late'       => "2. second\n3. third",
		'numbers with gaps between'     => "1. first\n\n2. second",
		'text after the items'          => "- milk\n- eggs\nThanks",
		'an indented line after items'  => "- milk\n- eggs\n  (two dozen)",
		'items of two kinds'            => "- milk\n1. eggs",
		'bare quote marks'              => ">\n>",
		'an arrow'                      => '-> next step',
		'a comparison'                  => 'a > b',
	);

	foreach ($bodies as $label => $body) {
		pg_assert_same(ws_render_text($body, array()), workspace_render_test_html($body), $label);
	}
}

function test_workspace_render_draws_lists_and_quotes()
{
	pg_assert_same('<div class="ws-text">Shopping:</div>' . "\n" . '<ul class="ws-list"><li>milk</li>' . "\n" . '<li><strong>bread</strong></li></ul>',
		workspace_render_test_html("Shopping:\n- milk\n* **bread**"));

	pg_assert_same('<ol class="ws-list"><li>one</li>' . "\n" . '<li>two</li>' . "\n" . '<li>three</li></ol>',
		workspace_render_test_html("1. one\n2. two\n3. three"));

	pg_assert_same('<blockquote class="ws-quote">first<br>' . "\n" . '<br>' . "\n" . 'second</blockquote>' . "\n" . '<div class="ws-text">Agreed.</div>',
		workspace_render_test_html("> first\n>\n> second\n\nAgreed."));

	pg_assert_same('<ul class="ws-list"><li>&lt;b&gt;x&lt;/b&gt;</li></ul>', workspace_render_test_html('- <b>x</b>'), 'the words are escaped first');
	pg_assert_same('<ul class="ws-list"><li>a</li>' . "\n" . '<li>b</li></ul>', workspace_render_test_html("  - a\n  - b"), 'items indented alike');
}

function test_workspace_render_lists_beside_other_blocks()
{
	$html = workspace_render_test_html("- a\n- b\n- [ ] task\n\n```\n- code\n```");

	pg_assert_true(strpos($html, '<ul class="ws-list"><li>a</li>' . "\n" . '<li>b</li></ul>') === 0, 'the list before the checklist');
	pg_assert_true(strpos($html, '<ul class="ws-checklist">') !== false, 'the checklist is its own');
	pg_assert_true(strpos($html, '<pre><code>- code</code></pre>') !== false, 'a line of code is no item');
}

function test_workspace_render_plain_text_without_lists_is_one_line()
{
	pg_assert_same('Hello there. Bold - really', workspace_render_test_plain("Hello\n\nthere. **Bold** - really"));
	pg_assert_same('- milk from the shop - bread', workspace_render_test_plain("- milk\nfrom the shop\n- bread"), 'an old shape folds as before');
	pg_assert_same('- x - y', workspace_render_test_plain("**- x**\n**- y**"), 'marks taken off make no list');
	pg_assert_same('- a - b', workspace_render_test_plain("```\n- a\n- b\n```"), 'the lines of code are no items');
}

function test_workspace_render_plain_text_keeps_items_and_numbers()
{
	pg_assert_same("Shopping:\n- milk\n- bread", workspace_render_test_plain("Shopping:\n- milk\n* **bread**"));
	pg_assert_same("1. one\n2. two", workspace_render_test_plain("1. one\n2. two"));
	pg_assert_same("> first\n> second\nAgreed.", workspace_render_test_plain("> first\n>\n> second\n\nAgreed."));
	pg_assert_same('1. Lig maçı yarın', workspace_render_test_plain('1. Lig maçı yarın'), 'the number as written');
}

function test_workspace_render_plain_line_folds_lists_for_stored_bodies()
{
	pg_assert_same('Which day? - Monday - Friday', ws_plain_line(array(), "Which day?\n- Monday\n- Friday", array()));
}

function test_workspace_render_calc_plain_works_out_an_items_words()
{
	pg_assert_same("- 10 - 4 = 6", ws_calc_plain("- 10 - 4 ="), 'the bullet is no minus sign');
	pg_assert_same("1. 2 + 3 = 5\n2. 1 + 1 = 2", ws_calc_plain("1. 2 + 3 =\n2. 1 + 1 ="));
	pg_assert_same('-10 - 4 = -14', ws_calc_plain('-10 - 4 ='), 'a minus sign that is no bullet');
}

function test_workspace_render_guest_page_and_approval_mail()
{
	pg_assert_same('Steps:' . "\n" . '<ol class="ws-list"><li>Sign</li>' . "\n" . '<li>Send</li></ol>', ws_guest_render("Steps:\n1. Sign\n2. Send"));
	pg_assert_same("- a<br>\nb<br>\n- c", ws_guest_render("- a\nb\n- c"), 'an old shape stays text');

	pg_assert_same("Please check:\n- price\n- date\nThanks", ws_approval_guest_details_text("**Approve the offer**\nPlease check:\n- price\n- date\n\nThanks"));
	pg_assert_same("1. Sign\n2. Send", ws_approval_guest_details_text("1. Sign\n2. Send"));
	pg_assert_same("One\nTwo", ws_approval_guest_details_text("One\nTwo"), 'a line break is one line break');
}

function test_workspace_render_draws_a_highlight()
{
	pg_assert_same('a <mark>key point</mark> here', workspace_render_test_html('a ==key point== here'));
	pg_assert_same('<mark><strong>both</strong></mark>', workspace_render_test_html('==**both**=='), 'a mark inside a highlight');
	pg_assert_same('<code>==x==</code>', workspace_render_test_html('`==x==`'), 'code stays as written');
	pg_assert_same('<a href="https://a.test/?q==x==" target="_blank" rel="noopener noreferrer">https://a.test/?q==x==</a>', workspace_render_test_html('https://a.test/?q==x=='), 'an address is set aside');
	pg_assert_same('<a href="https://a.test" target="_blank" rel="noopener noreferrer"><mark>see</mark></a>', workspace_render_test_html('[==see==](https://a.test)'), 'a link\'s words');
	pg_assert_same('<ul class="ws-list"><li><mark>milk</mark></li>' . "\n" . '<li>bread</li></ul>', workspace_render_test_html("- ==milk==\n- bread"), 'in a list item');

	// Pinned: no word boundary is asked, as in the notes import, so two
	// unspaced comparisons in one line read as one highlight.
	pg_assert_same('a<mark>b and c</mark>d', workspace_render_test_html('a==b and c==d'));
}

// Texts stored before highlights were drawn: these shapes look as they did.
function test_workspace_render_old_equals_signs_stay_text()
{
	foreach (array('a == b', 'x === y', '== Title ==', '=====', '== x', 'x ==', '==  ==', "==a\nb==", 'a ==b == c', '== a==', '===x===') as $body) {
		pg_assert_same(ws_render_text($body, array()), workspace_render_test_html($body), 'stays text: "' . $body . '"');
		pg_assert_same(false, strpos(workspace_render_test_html($body), '<mark>'), 'no highlight: "' . $body . '"');
	}
}

function test_workspace_render_plain_text_drops_paired_highlights_only()
{
	pg_assert_same('a key point here', workspace_render_test_plain('a ==key point== here'));
	pg_assert_same('a == b and x === y', workspace_render_test_plain('a == b and x === y'), 'a lone == stays');
	pg_assert_same("- milk\n- bread", workspace_render_test_plain("- ==milk==\n- bread"), 'an item keeps its words');
	pg_assert_same('Sum ==', ws_plain_line(array('id' => 1, 'role' => 0), 'Sum ==', array()), 'one line too');
}

function test_workspace_render_guest_page_draws_a_highlight()
{
	pg_assert_same('a <mark>key</mark> point', ws_guest_render('a ==key== point'));
	pg_assert_same('a == b', ws_guest_render('a == b'), 'a comparison stays text');
	pg_assert_same('<a href="https://a.test/?q==x==" target="_blank" rel="nofollow noopener noreferrer">https://a.test/?q==x==</a>', ws_guest_render('https://a.test/?q==x=='), 'an address is set aside');
}

// Headings and rules are drawn in notes only (ws_render_body()'s $note).
function workspace_render_test_note($body)
{
	return ws_render_body($body, array(), null, false, null, null, true);
}

function test_workspace_render_heading_and_rule_lines()
{
	pg_assert_same(array('level' => 1, 'text' => 'Plan'), ws_heading_line('# Plan'));
	pg_assert_same(array('level' => 2, 'text' => 'Plan **A**'), ws_heading_line('## Plan **A**  '));
	pg_assert_same(array('level' => 3, 'text' => 'Three'), ws_heading_line("###\tThree"));

	foreach (array('#tag', '#', '# ', '#### Four', ' # indented', '\\# escaped', '#order:5', '<#order:5>', '') as $line) {
		pg_assert_same(null, ws_heading_line($line), 'no heading: "' . $line . '"');
	}

	foreach (array('---', '-----', '  ---  ') as $line) {
		pg_assert_same(true, ws_rule_line($line), 'a rule: "' . $line . '"');
	}

	foreach (array('--', '- - -', '***', '___', '--- x', '|---|---|', '') as $line) {
		pg_assert_same(false, ws_rule_line($line), 'no rule: "' . $line . '"');
	}
}

function test_workspace_render_note_draws_headings_and_rules()
{
	pg_assert_same('<h2 class="ws-heading h4">Plan</h2>', workspace_render_test_note('# Plan'));
	pg_assert_same(
		'<h2 class="ws-heading h4">One</h2><h3 class="ws-heading h5">Two <strong>b</strong></h3><h4 class="ws-heading h6">Three &lt;i&gt;</h4>'
			. '<div class="ws-text">#### Four<br>' . "\n" . '#tag</div><hr class="ws-rule"><div class="ws-text">after</div>',
		workspace_render_test_note("# One\n## Two **b**\n### Three <i>\n#### Four\n#tag\n---\nafter")
	);
	pg_assert_same(
		'<div class="ws-text">Shopping:</div><h3 class="ws-heading h5">List</h3><ul class="ws-list"><li>milk</li>' . "\n" . '<li>bread</li></ul>',
		workspace_render_test_note("Shopping:\n## List\n- milk\n- bread"),
		'a heading ends the paragraph before a list'
	);
	$code = workspace_render_test_note("```\n# comment\n---\n```");
	pg_assert_same(true, strpos($code, "<code># comment\n---</code>") !== false, 'lines of code are no headings');
	pg_assert_same(false, strpos($code, '<h2') || strpos($code, '<hr'), 'nothing drawn of them');
}

function test_workspace_render_message_keeps_headings_raw()
{
	foreach (array('# Plan', "## Two\n---\nx", '### x **b**') as $body) {
		pg_assert_same(ws_render_text($body, array()), workspace_render_test_html($body), 'stays text in a message: "' . $body . '"');
	}
}

function test_workspace_render_plain_text_of_headings()
{
	$viewer = array('id' => 1, 'role' => 0);

	pg_assert_same("Plan\nfirst line second line\nTwo\n- milk", ws_plain_text($viewer, "# Plan\nfirst line\nsecond line\n---\n## Two\n- milk", array(), true), 'a note: a heading its own line, a rule none');
	pg_assert_same('# Plan x', ws_plain_text($viewer, "# Plan\n---\nx", array()), 'a message as before: # kept, a line of dashes dropped');
	pg_assert_same('Plan', ws_plain_line($viewer, '# Plan', array(), true), 'one line too');
}

function test_workspace_render_guest_page_keeps_heading_signs()
{
	pg_assert_same('# Plan<br>' . "\n" . '---', ws_guest_render("# Plan\n---"), 'a guest reads messages, where # is text');
}

// An address in quotes, angle brackets, a JSON value or with a Turkish
// suffix after an apostrophe links the address alone; the closing sign and
// the suffix stay text outside the link, escaped as before.
function workspace_render_test_link($url, $guest = false)
{
	return '<a href="' . $url . '" target="_blank" rel="' . ($guest ? 'nofollow ' : '') . 'noopener noreferrer">' . $url . '</a>';
}

function test_workspace_render_address_ends_at_quotes_and_brackets()
{
	$a = workspace_render_test_link('https://a.test/x');
	pg_assert_same('Bak: &quot;' . $a . '&quot;', workspace_render_test_html('Bak: "https://a.test/x"'), 'double quotes');
	pg_assert_same('&#039;' . $a . '&#039;', workspace_render_test_html("'https://a.test/x'"), 'single quotes');
	pg_assert_same('&lt;' . $a . '&gt;', workspace_render_test_html('<https://a.test/x>'), 'angle brackets');
	pg_assert_same('{&quot;docs&quot;:&quot;' . $a . '&quot;}}', workspace_render_test_html('{"docs":"https://a.test/x"}}'), 'a JSON value');
	pg_assert_same('&quot;' . $a . '&quot;.', workspace_render_test_html('"https://a.test/x".'), 'a dot after the quote');
}

function test_workspace_render_address_leaves_an_apostrophe_suffix_out()
{
	pg_assert_same('Siparişi ' . workspace_render_test_link('https://a.test/siparis/12') . '&#039;de görebilirsiniz.', workspace_render_test_html("Siparişi https://a.test/siparis/12'de görebilirsiniz."), "'de");
	pg_assert_same('Ayrıntılar ' . workspace_render_test_link('https://kodpen.com') . '&#039;da.', workspace_render_test_html("Ayrıntılar https://kodpen.com'da."), "'da");
	pg_assert_same(workspace_render_test_link('https://a.test') . '&#039;a, ' . workspace_render_test_link('https://b.test') . '&#039;e', workspace_render_test_html("https://a.test'a, https://b.test'e"), "'a and 'e");
}

function test_workspace_render_address_keeps_its_query_and_plain_cases()
{
	pg_assert_same(workspace_render_test_link('https://a.test/?a=1&amp;b=2'), workspace_render_test_html('https://a.test/?a=1&b=2'), '&amp; in the query');
	pg_assert_same(workspace_render_test_link('https://a.test/?a=1') . '&amp;.', workspace_render_test_html('https://a.test/?a=1&.'), 'a trailing & stays whole outside');
	pg_assert_same('Düz ' . workspace_render_test_link('https://a.test/e'), workspace_render_test_html('Düz https://a.test/e'), 'plain');
	pg_assert_same('Düz ' . workspace_render_test_link('https://a.test/e') . '.', workspace_render_test_html('Düz https://a.test/e.'), 'a trailing dot');
	pg_assert_same('(' . workspace_render_test_link('https://a.test/e') . '),', workspace_render_test_html('(https://a.test/e),'), 'a bracket and a comma');
}

// A closing bracket the address opened is part of it (a Wikipedia page);
// one closing a bracket of the sentence stays outside.
function test_workspace_render_address_keeps_its_own_brackets()
{
	$wiki = workspace_render_test_link('https://en.wikipedia.org/wiki/Mercury_(planet)');
	pg_assert_same('See ' . $wiki . ' now', workspace_render_test_html('See https://en.wikipedia.org/wiki/Mercury_(planet) now'), 'a bracket pair in the path');
	pg_assert_same($wiki . '.', workspace_render_test_html('https://en.wikipedia.org/wiki/Mercury_(planet).'), 'a dot after the pair');
	pg_assert_same('(' . $wiki . ')', workspace_render_test_html('(https://en.wikipedia.org/wiki/Mercury_(planet))'), 'the pair inside a sentence bracket');
	pg_assert_same('(' . workspace_render_test_link('https://a.test/e') . '),', workspace_render_test_html('(https://a.test/e),'), 'a sentence bracket alone');
	pg_assert_same(workspace_render_test_link('https://en.wikipedia.org/wiki/Mercury_(planet)', true) . '.', ws_guest_render('https://en.wikipedia.org/wiki/Mercury_(planet).'), 'the guest page');
}

function test_workspace_render_link_with_words_ends_at_quotes()
{
	pg_assert_same('<a href="https://a.test/?a=1&amp;b=2" target="_blank" rel="noopener noreferrer">see</a>', workspace_render_test_html('[see](https://a.test/?a=1&b=2)'), '&amp; in the query');
	pg_assert_same('[see](' . workspace_render_test_link('https://a.test/x') . '&quot;)', workspace_render_test_html('[see](https://a.test/x")'), 'a quote inside stays text');
	pg_assert_same('[see](' . workspace_render_test_link('https://a.test') . '&#039;da)', workspace_render_test_html("[see](https://a.test'da)"), 'an apostrophe inside stays text');
}

function test_workspace_render_guest_page_address_ends_at_quotes()
{
	pg_assert_same('&quot;' . workspace_render_test_link('https://a.test/x', true) . '&quot;', ws_guest_render('"https://a.test/x"'), 'double quotes');
	pg_assert_same(workspace_render_test_link('https://kodpen.com', true) . '&#039;da.', ws_guest_render("https://kodpen.com'da."), "'da");
	pg_assert_same(workspace_render_test_link('https://a.test/?a=1&amp;b=2', true), ws_guest_render('https://a.test/?a=1&b=2'), '&amp; in the query');
}

function test_workspace_render_plain_table_rows_read_apart()
{
	$viewer = array('id' => 1, 'role' => 0);
	$body = "Photo shoot schedule:\n| Time | Product | Who |\n|---|---|---|\n| 09:00 | Linen throws | Mehmet |\n| 10:30 | Ceramic bowls | Ayşe |";
	$line = 'Photo shoot schedule: Time · Product · Who / 09:00 · Linen throws · Mehmet / 10:30 · Ceramic bowls · Ayşe';

	pg_assert_same($line, ws_plain_line($viewer, $body, array()), 'cells joined by a dot, rows by a slash, outer pipes gone');
	pg_assert_same($line, ws_plain_text($viewer, $body, array()), 'the plain text the same');
	pg_assert_same('A · a|b / 1 · c', ws_plain_line($viewer, "| A | a\\|b |\n| :-- | --: |\n| 1 | | c |", array()), 'an escaped pipe kept, an empty cell dropped');
	pg_assert_same('x / y after', ws_plain_text($viewer, "| x |\n|---|\n| y |\n\nafter", array()), 'running text after the table on the same line');
	pg_assert_same('| a | b | | c | d |', ws_plain_line($viewer, "| a | b |\n| c | d |", array()), 'no row of dashes: no table, kept as written');
	pg_assert_same('| A | B | | 1 | 2 |', ws_plain_line($viewer, "```\n| A | B |\n|---|---|\n| 1 | 2 |\n```", array()), 'in code: as before');
}

// A fence is read as CommonMark reads it: three or more backticks or tildes,
// the first word after them the language, words after it allowed; only the
// opening fence's own sign, at least as long, closes it.
function test_workspace_render_code_fences()
{
	pg_assert_same('python', ws_code_fence_open('```python title=x'), 'words after the language');
	pg_assert_same('title=x', ws_code_fence_info('```python title=x'), 'are the info string');
	pg_assert_same('js', ws_code_fence_open('```js'), 'a language');
	pg_assert_same('', ws_code_fence_open('```'), 'no language');
	pg_assert_same('', ws_code_fence_open('~~~'), 'tildes');
	pg_assert_same('python', ws_code_fence_open('~~~python title=x'), 'tildes with words after the language');
	pg_assert_same('md', ws_code_fence_open('````md'), 'four backticks');
	pg_assert_same(null, ws_code_fence_open('```x``` text'), 'inline code at the start of a line opens nothing');
	pg_assert_same(null, ws_code_fence_open('``js'), 'two backticks open nothing');
	pg_assert_same(true, ws_code_fence_close('```', '```python title=x'), 'a bare fence closes');
	pg_assert_same(false, ws_code_fence_close('```js', '```'), 'a fence with a language closes nothing');
	pg_assert_same(false, ws_code_fence_close('```', '~~~'), 'backticks never close tildes');
	pg_assert_same(true, ws_code_fence_close('~~~~', '~~~'), 'a longer run closes');
	pg_assert_same(false, ws_code_fence_close('```', '````md'), 'a shorter run does not');
	pg_assert_same(true, ws_code_fence_close('````', '````md'), 'its own length closes');

	$titled = workspace_render_test_html("```python title=x\n# comment\n```\nafter");
	pg_assert_true(strpos($titled, '<pre><code># comment</code></pre>') !== false, 'a fence with words after the language is a block of code');
	pg_assert_true(strpos($titled, '<span>python</span>') !== false, 'named by its first word');
	pg_assert_true(strpos($titled, 'after') > strpos($titled, '</pre>'), 'and the closing fence ends it');
	pg_assert_true(strpos(workspace_render_test_html("```js\nlet a;\n```"), '<pre><code>let a;</code></pre>') !== false, 'a language');
	pg_assert_true(strpos(workspace_render_test_html("```\nplain\n```"), '<pre><code>plain</code></pre>') !== false, 'no language');
	pg_assert_true(strpos(workspace_render_test_html("~~~\n# t\n~~~\nout"), '<pre><code># t</code></pre>') !== false, 'tildes');

	$long = workspace_render_test_html("````md\n```js\nx\n```\n````\nout");
	pg_assert_true(strpos($long, "<pre><code>```js\nx\n```</code></pre>") !== false, 'four backticks keep a three-backtick block inside as written');
	pg_assert_true(strpos($long, 'out') > strpos($long, '</pre>'), 'and close at their own length');

	pg_assert_same(array(0 => true, 1 => true, 2 => true), ws_code_fence_lines(array('```python title=x', '# comment', '```', '# heading')), 'the lines of the block, the heading after it outside');
	pg_assert_same("```python title=x\n# comment\n```\n**heading**", ws_markdown_headings("```python title=x\n# comment\n```\n# heading"), 'the As read tab follows the same rule');
	pg_assert_same("~~~\n# comment\n~~~\n**heading**", ws_markdown_headings("~~~\n# comment\n~~~\n# heading"), 'tildes too');
}

// A Markdown link to a page of the site, written site-relative, is a link
// with its label; an address the renderer does not link reads as its label,
// never as the raw marks (an answer of the assistant).
function test_workspace_render_site_relative_markdown_link()
{
	pg_assert_same('Open <a href="/blog-ekle" target="_blank" rel="noopener noreferrer">Blog Gönderisi Ekle</a>.',
		workspace_render_test_html('Open [Blog Gönderisi Ekle](/blog-ekle).'), 'a site-relative link');
	pg_assert_same('<a href="/" target="_blank" rel="noopener noreferrer">Home</a>', workspace_render_test_html('[Home](/)'), 'the site root');
	pg_assert_same('<a href="/shop?a=1&amp;b=2" target="_blank" rel="noopener noreferrer"><strong>Shop</strong></a>',
		workspace_render_test_html('[**Shop**](/shop?a=1&b=2)'), 'a query and a bold label');
	pg_assert_same('<a href="https://a.test/x" target="_blank" rel="noopener noreferrer">Full</a>', workspace_render_test_html('[Full](https://a.test/x)'), 'a full address as before');

	pg_assert_same('Other host', workspace_render_test_html('[Other host](//evil.test/x)'), 'two slashes are another host: the label alone');
	pg_assert_same('Back', workspace_render_test_html('[Back](/\\evil.test)'), 'a backslash after the slash: the label alone');
	pg_assert_same('Run', workspace_render_test_html('[Run](javascript:void)'), 'a javascript address: the label alone');
	pg_assert_true(strpos(workspace_render_test_html('[Run](javascript:alert(1))'), 'href') === false, 'no href for a javascript address');
	pg_assert_same('Page', workspace_render_test_html('[Page](blog-ekle)'), 'a bare relative address: the label alone');
	pg_assert_same('[a] (b) and [c]', workspace_render_test_html('[a] (b) and [c]'), 'brackets that are no link stay as written');
	pg_assert_same('<code>[x](/y)</code>', workspace_render_test_html('`[x](/y)`'), 'inside code nothing is linked');

	pg_assert_same('Open Blog Gönderisi Ekle.', workspace_render_test_plain('Open [Blog Gönderisi Ekle](/blog-ekle).'), 'plain text reads the label');
}

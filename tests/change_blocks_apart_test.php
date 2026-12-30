<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the paragraphs, list items, headings and cells of a proposed
 * rich text: they stay apart where the drawer, the card and a sentence tell
 * the text without its markup (ws_change_blocks_apart() in
 * includes/workspace/changes.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_difference.php');

// Each text on one line, then by its lines ("|" between two).
function test_change_blocks_apart_reads_as_the_page_shows()
{
	$texts = array(
		'paragraphs'         => array('<p>It lasts for months.</p><p>Water the plant.</p>', 'It lasts for months. Water the plant.', 'It lasts for months.|Water the plant.'),
		'with attributes'    => array('<p class="a">One.</p><p style="color: red">Two.</p>', 'One. Two.', 'One.|Two.'),
		'a line break'       => array('One<br>Two<br />Three<BR class="x">Four', 'One Two Three Four', 'One|Two|Three|Four'),
		'a heading'          => array('<h2>Care</h2>Water it.<h3>Light</h3><p>Shade.</p>', 'Care Water it. Light Shade.', 'Care|Water it.|Light|Shade.'),
		'a list'             => array('You need<ul><li>soil</li><li>a pot<ol><li>round</li></ol></li></ul>and time', 'You need soil a pot round and time', 'You need|soil|a pot|round|and time'),
		'items left open'    => array('<ul><li>soil<li>a pot</ul>', 'soil a pot', 'soil|a pot'),
		'a table'            => array('<table><tr><th>Size</th><th>Price</th></tr><tr><td>S</td><td>10</td></tr></table>', 'Size Price S 10', 'Size Price|S 10'),
		'a table on lines'   => array("<table>\n <tr>\n  <th>Size</th>\n  <th>\n Price</th>\n </tr>\n <tr>\n  <td>S</td>\n  <td>10</td>\n </tr>\n</table>", 'Size Price S 10', 'Size Price|S 10'),
		'a quote and a rule' => array('Said:<blockquote>Go.</blockquote>Then<hr>End', 'Said: Go. Then End', 'Said:|Go.|Then|End'),
		'inside a word'      => array('<p>un<strong>be<em>liev</em></strong>able, <a href="/x">link</a>s</p>', 'unbelievable, links', 'unbelievable, links'),
		'entities'           => array('<p>Salt &amp; pepper</p><p>&lt;p&gt; &ouml;l&nbsp;x</p>', 'Salt & pepper <p> öl x', 'Salt & pepper|<p> öl x'),
		'no tags'            => array('Plain words, 3 > 2', 'Plain words, 3 > 2', 'Plain words, 3 > 2'),
		'names like a block' => array('<picture><param>a</picture>b', 'ab', 'ab'),
		'empty'              => array('', '', ''),
	);

	foreach ($texts as $case => $text) {
		pg_assert_same($text[1], ws_change_plain_text($text[0]), $case . ', on one line');
		pg_assert_same(str_replace('|', "\n\n", $text[2]), ws_assist_diff_lines($text[0]), $case . ', by its lines');
	}

	pg_assert_same('a < b and <p', ws_change_blocks_apart('a < b and <p'), 'a "<" that opens no tag');
	pg_assert_same("a\xff\n<p>b", ws_change_blocks_apart("a\xff<p>b"), 'text that is not UTF-8');
	pg_assert_same(200002, strlen(ws_change_blocks_apart('a' . str_repeat(' ', 200000) . 'b')), 'a long run of spaces');
}

// A new article is a form's answers: each from a line of its own.
function test_change_blocks_apart_answers_in_the_drawer()
{
	$field = array('answers', array(50, 10000), 'Answers', '__answers');
	$answers = array('title' => 'Size <M>', 'body' => "<p>For months.</p>\n<p>Water\n the <b>pl</b>ant.</p>", 'note' => "One\r\nTwo", 'none' => '');

	pg_assert_same("title: Size <M>\n\nbody: For months.\n\nWater the plant.\n\nnote: One\nTwo\n\nnone: —", ws_assist_diff_text('form', 'answers', $field, $answers));
	pg_assert_same('title: Size <M> · body: For months. Water the plant. · note: One Two · none: —', ws_change_show('form', 'answers', $answers), 'on one line');
	pg_assert_same(ws_change_show('form', 'answers', array()), ws_assist_diff_text('form', 'answers', $field, array()), 'no answers');
	pg_assert_same('One. Two. · Three', ws_assist_pt_show(array('a:1' => '<p>One.</p><p>Two.</p>', 'b:1' => 'Three')), 'a page\'s texts');
}

// Where the source breaks its lines marks nothing, and only the changed
// word is marked beside a paragraph's end.
function test_change_blocks_apart_marks_words_alone()
{
	$field = array('answers', array(50, 10000), 'Answers', '__answers');
	$sides = array();

	foreach (array('<p>For months.</p><p>Water it.</p><table><tr><td>S</td><td>1</td></tr></table>', "<p>For months.</p>\n\n<p>Water\nit.</p>\n<table>\n<tr>\n<td>S</td>\n<td>1</td>\n</tr>\n</table>") as $body) {
		$sides[] = ws_assist_diff_text('form', 'answers', $field, array('body' => $body));
	}

	pg_assert_same(0, ws_assist_diff_words($sides[0], $sides[1])['count']);

	$whole = ws_change_text_pair('<p>For months.</p><p>Water it.</p>', "<p>For years.</p>\n<p>Water it.</p>");
	$words = ws_change_pair_words($whole['from'], $whole['to']);
	pg_assert_same(array('For ', 'months.', "\n\nWater it."), array_column($words['from'], 'text'));
	pg_assert_same(array('same', 'ins', 'same'), array_column($words['to'], 'kind'));
	pg_assert_same(null, $whole['source']);
	pg_assert_same('For years. Water it.', ws_change_text_show($whole, 300)['to'], 'the card');
}

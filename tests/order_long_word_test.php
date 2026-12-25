<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for pg_order_long_words_breakable() (includes/fn/order_view.php): a
 * long product code, answer or address breaks inside its cell on the order
 * screens and in the receipt e-mail, ordinary words are left as they were.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_order_long_word_gets_a_breakable_box()
{
	$code = str_repeat('AB12-', 14);
	$html = pg_order_long_words_breakable('<td style="white-space: nowrap">See ' . $code . ' here</td>');

	pg_assert_true(strpos($html, 'overflow-wrap:anywhere') !== false, 'browsers may break the word');
	pg_assert_true(strpos($html, 'word-break:break-word') !== false, 'mail programs may break the word');
	pg_assert_true(strpos($html, 'white-space:normal') !== false, 'a nowrap cell does not keep it whole');
	pg_assert_true(strpos($html, 'min-width:') !== false, 'the column is never squeezed to single letters');
	pg_assert_true(preg_match('/>See <span style="[^"]*">' . preg_quote($code, '/') . '<\/span> here</', $html) === 1, 'only the word is boxed');
	pg_assert_same('See ' . $code . ' here', strip_tags($html), 'the text itself does not change');
}

function test_order_long_word_ordinary_words_stay()
{
	$html = '<table class="products"><tr><td>SKU-1001</td><td>Gerçekleştirme bedeli &amp; kargo</td>'
		. '<td>1.250,00&nbsp;TL&nbsp;(1.041,67&nbsp;TL)</td><td>&quot;&quot;&quot;&quot;</td></tr></table>';

	pg_assert_same($html, pg_order_long_words_breakable($html), 'an ordinary order is printed as before');
	pg_assert_same('', pg_order_long_words_breakable(''), 'nothing stays nothing');
}

function test_order_long_word_letters_are_counted_not_bytes()
{
	$short = str_repeat('ğ', 16);
	pg_assert_same($short, pg_order_long_words_breakable($short), 'sixteen Turkish letters are one ordinary word');
	pg_assert_true(pg_order_long_words_breakable($short . 'ğ') !== $short . 'ğ', 'seventeen are a long one');
}

function test_order_long_word_leaves_markup_and_scripts()
{
	$long = str_repeat('x', 60);
	$html = '<!-- ' . $long . ' --><a href="/' . $long . '" title="a > ' . $long . '">open</a>'
		. '<script>var a = "' . $long . '";</script><style>.' . $long . '{color:red}</style>'
		. '<textarea>' . $long . '</textarea><select><option>' . $long . '</option></select>';

	pg_assert_same($html, pg_order_long_words_breakable($html), 'attributes, scripts, styles and fields are not touched');

	$link = pg_order_long_words_breakable('<a href="/' . $long . '">' . $long . '</a>');
	pg_assert_true(strpos($link, '<a href="/' . $long . '"><span ') === 0, 'the text of a link breaks, its address is kept');
}

function test_order_long_word_unreadable_text_is_kept()
{
	$bytes = '<td>' . str_repeat('x', 30) . "\xC3\x28" . '</td>';
	pg_assert_same($bytes, pg_order_long_words_breakable($bytes), 'text that is not UTF-8 is printed as it came');
}

// The Order View widget's markup still carries the values a later pass reads:
// conditions, attributes, a list's record. They stay as they are; the text
// around them breaks.
function test_order_long_word_order_view_keeps_carried_values()
{
	$long  = str_repeat('A', 70);
	$nonce = pg_sw_marker_nonce();
	$cond  = '<!--pg-cv:' . $nonce . ':a1-->' . $long . '<!--/pg-cv:' . $nonce . ':a1-->';
	$list  = '<!--pg-list:' . $nonce . ':1--><!--pg-lv:' . $nonce . ':1:0-->' . $long . '<!--/pg-lv:' . $nonce . ':1:0--><!--/pg-list:' . $nonce . ':1-->';
	$token = '^^__order_reference_code^^(%%' . $long . '%%)';

	$html = pg_sw_order_long_words($cond . '<p title="' . $long . '">' . $long . '</p>' . $list . $token);
	pg_assert_contains($cond, $html, 'a condition reads the value itself');
	pg_assert_contains($list, $html, 'a list too');
	pg_assert_contains($token, $html, 'a value filled later');
	pg_assert_contains('<p title="' . $long . '"><span style="', $html, 'the text breaks');
	pg_assert_same(1, substr_count($html, '<span '), 'once');

	$plain = '<p>Blue shirt</p>' . $cond;
	pg_assert_same($plain, pg_sw_order_long_words($plain), 'an ordinary order is drawn as before');
	pg_assert_same('', pg_sw_order_long_words(''));
}

// The rows of an order's list are drawn later than its page: they break
// there, once, and only in the Order View widget.
function test_order_long_word_order_view_page_and_rows()
{
	pg_assert_same(2, substr_count(pg_test_function_source('_render_system_widget_order_view'), 'pg_sw_order_long_words('), 'both ways the page is returned');
	pg_assert_contains("if (\$breaks) \$filled = pg_sw_order_long_words(\$filled);", pg_test_function_source('pg_sw_lists_expand'));
	pg_assert_contains("=== 'order_view'", pg_test_function_source('pg_sw_lists_expand'));
}

function test_order_long_word_every_order_screen_uses_it()
{
	$root = dirname(__DIR__) . '/pinegrap/';
	foreach (array('get_order_receipt.php' => 2, 'get_view_order_screen_content.php' => 2, 'view_order.php' => 3) as $file => $places) {
		pg_assert_same($places, substr_count(file_get_contents($root . $file), 'pg_order_long_words_breakable('), $file);
	}
}

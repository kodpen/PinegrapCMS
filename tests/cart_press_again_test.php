<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for Add to Cart and the other shop forms of a kept page that came
 * without their token: the small page that names what was chosen and asks for
 * the button once more (includes/fn/cart_press_again.php), and the scripts
 * that ask for it before the token check.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_press_again.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// Every posted field goes along, lists too, escaped; what may not be kept or
// belongs to the kept page does not.
function test_cart_press_again_fields()
{
	pg_assert_same(
		'<input type="hidden" name="product_id" value="12">'
		. '<input type="hidden" name="attribute_3" value="&quot;&gt;&lt;script&gt;">'
		. '<input type="hidden" name="gift[2][to]" value="Ann">'
		. '<input type="hidden" name="gift[2][note][0]" value="a&#039;b">'
		. '<input type="hidden" name="&quot;x" value="">'
		. '<input type="hidden" name="pg_lang" value="de">',
		pg_cart_press_fields_html(array(
			'token' => '', 'pg_kept' => '1', 'product_id' => '12', 'attribute_3' => '"><script>',
			'gift' => array(2 => array('to' => 'Ann', 'note' => array("a'b"))), '"x' => '', 'pg_lang' => 'de',
			'card_number' => '4111', 'password' => 'x', 'captcha_submitted_answer' => '7',
		)));
}

function test_cart_press_again_page_names_what_was_chosen()
{
	$html = pg_cart_press_html('/pinegrap/catalog_detail.php', array('product_id' => '12'), 'Mug <b>', array(array('Size', 'M & L')), '1,250', true, '<input name="token">');

	foreach (array('Mug &lt;b&gt;', 'Size', 'M &amp; L', '1,250', 'name="product_id" value="12"', '<form method="post" action="/pinegrap/catalog_detail.php">', '<input name="token">') as $part) {
		pg_assert_contains($part, $html, $part);
	}

	pg_assert_same(1, substr_count($html, '<button'), 'one button');
	pg_assert_contains('>' . h(lang('Add to Cart')) . '</button>', $html);
	pg_assert_contains(h(lang('A chosen file does not come along; it has to be chosen again.')), $html);
	pg_assert_same(false, strpos($html, 'data-pg-values'), 'its form holds its own token');

	$plain = pg_cart_press_html('/x', array(), 'Mug', array(), '', false, '');
	pg_assert_same(false, strpos($plain, h(lang('A chosen file does not come along; it has to be chosen again.'))), 'no file');
	pg_assert_same(false, strpos($plain, h(lang('Quantity'))), 'a quantity that is none is not named');
}

// The quantity as it will be read, in the site's writing.
function test_cart_press_again_quantity()
{
	pg_assert_same('2', pg_cart_press_quantity(array('quantity' => ' 2 ')));

	foreach (array(array(), array('quantity' => ''), array('quantity' => '0'), array('quantity' => '2x'), array('quantity' => array('2'))) as $post) {
		pg_assert_same('', pg_cart_press_quantity($post), json_encode($post));
	}
}

// Posted text is put in after the page was drawn: the drawing runs a page's
// own markers and PHP.
function test_cart_press_again_posted_text_is_never_drawn()
{
	$screen = pg_test_function_source('pg_small_page_answer');
	$draw = strpos($screen, 'get_error_screen(');
	$put = strpos($screen, 'str_replace($place, $html');

	pg_assert_true(($draw !== false) && ($put !== false) && ($draw < $put));
	pg_assert_contains("header('X-Robots-Tag: noindex", $screen);
	pg_assert_contains("header('Cache-Control: private, no-store')", $screen);
}

// Each script asks before its token check, and a script's request to
// stock_notify.php is refused in JSON as before.
function test_cart_press_again_asked_before_the_token()
{
	foreach (array(
		'catalog_detail.php' => array('pg_cart_press_again();', 'validate_token_field();', 'initialize_order();'),
		'update_currency.php' => array('pg_form_values_again(', 'validate_token_field();', '$_SESSION[\'ecommerce\']'),
		'stock_notify.php' => array('if (!$stock_notify_json) {', 'pg_form_values_again(', 'hash_equals($session_token', 'pg_stock_notify_request('),
	) as $file => $order) {
		$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
		$at = -1;

		foreach ($order as $part) {
			$next = strpos($source, $part, $at + 1);
			pg_assert_true($next !== false, $file . ': ' . $part);
			$at = $next;
		}
	}
}

// What was typed into the back-in-stock form before the page was drawn
// afresh: an address alone, never a text the design would read as its own.
function test_cart_press_again_typed_address()
{
	$saved = $_SESSION ?? null;

	try {
		foreach (array('a@example.com' => 'a@example.com', '^^__price^^' => '', 'x' => '') as $typed => $shown) {
			$_SESSION = array('software' => array('liveforms' => array('catalog_detail' => array(array('email_address' => array('value' => $typed))))));
			pg_assert_same($shown, pg_stock_notify_typed_email(), $typed);
		}

		$_SESSION = array('software' => array('token' => 'x'));
		pg_assert_same('', pg_stock_notify_typed_email(), 'nothing typed');
	} finally {
		$_SESSION = $saved;
	}
}

// The small page is read with GET, so Back from the cart finds it again: what
// was posted waits in the visitor's own session under a key of its own.
function test_cart_press_again_kept_for_its_address()
{
	$saved = $_SESSION ?? null;

	try {
		$_SESSION = array('software' => array('token' => 'x'));
		$first = pg_cart_press_keep(array('token' => '', 'pg_kept' => '1', 'product_id' => '12', 'password' => 'p', 'card_number' => '4111', 'gift' => array('to' => 'Ann')), true);
		pg_assert_true(preg_match('/^[0-9a-f]{32}$/D', $first) === 1);
		pg_assert_same(array('post' => array('product_id' => '12', 'gift' => array('to' => 'Ann')), 'file' => true), pg_cart_press_kept($first), 'no token, password or card');
		pg_assert_same(false, strpos(json_encode($_SESSION), '4111'));

		foreach (array('', str_repeat('0', 32), 'x', array($first), null) as $key) {
			pg_assert_same(null, pg_cart_press_kept($key), json_encode($key));
		}

		$last = '';
		for ($i = 0; $i < 5; $i++) {
			$last = pg_cart_press_keep(array('product_id' => (string) $i), false);
		}

		pg_assert_same(null, pg_cart_press_kept($first), 'the oldest of six goes');
		pg_assert_same('4', pg_cart_press_kept($last)['post']['product_id']);
		pg_assert_same(5, count($_SESSION['software']['cart_press']));
		pg_assert_same('', pg_cart_press_keep(array('note' => str_repeat('a', 70000)), false), 'too much for a session');
	} finally {
		$_SESSION = $saved;
	}
}

function test_cart_press_again_address()
{
	$key = str_repeat('a', 32);
	pg_assert_same('/pinegrap/catalog_detail.php?press_again=' . $key, pg_cart_press_address('/pinegrap/', $key, array()));
	pg_assert_same('/pinegrap/catalog_detail.php?press_again=' . $key . '&pg_lang=de', pg_cart_press_address('/pinegrap/', $key, array('pg_lang' => 'de')), 'the language of the page');
	pg_assert_same('/pinegrap/catalog_detail.php?press_again=' . $key, pg_cart_press_address('/pinegrap/', $key, array('pg_lang' => array('de'))));
}

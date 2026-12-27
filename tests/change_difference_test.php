<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a proposed change's card and "Compare" say was altered
 * (includes/workspace/change_difference.php) and for an offer's words on its
 * card (includes/workspace/change_offer_words.php).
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_offer_words.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function _change_difference_joined($segments)
{
	return implode('', array_map(function ($part) {
		return ($part['kind'] === 'same') ? $part['text'] : '{' . $part['text'] . '}';
	}, $segments));
}

// A long text is cut around the first difference, on both sides alike.
function test_change_difference_card_shows_the_difference()
{
	$start = str_repeat('Çok uzun bir açıklama ğüşiö. ', 40);
	$shown = ws_change_pair_cut($start . 'Kargo bedava.' . $start, $start . 'Kargo ücretli.' . $start, 300);

	pg_assert_contains('Kargo bedava.', $shown['from']);
	pg_assert_contains('Kargo ücretli.', $shown['to']);
	pg_assert_true($shown['cut']);

	foreach (array('from', 'to') as $side) {
		pg_assert_true(mb_check_encoding($shown[$side], 'UTF-8') && (mb_strlen($shown[$side]) <= 300), $side);
		pg_assert_same('…', mb_substr($shown[$side], 0, 1));
		pg_assert_same('…', mb_substr($shown[$side], -1));
	}

	// Letters that share their first byte are not cut in two.
	$shown = ws_change_pair_cut(str_repeat('a', 400) . 'ş', str_repeat('a', 400) . 'ş'  . 'x', 100);
	pg_assert_true(mb_check_encoding($shown['from'] . $shown['to'], 'UTF-8'));
	$shown = ws_change_pair_cut(str_repeat('a', 400) . 'ğ', str_repeat('a', 400) . 'Ğ', 100);
	pg_assert_same(array('ğ', 'Ğ'), array(mb_substr($shown['from'], -1), mb_substr($shown['to'], -1)));

	pg_assert_same(array('from' => 'a', 'to' => 'b', 'cut' => false), ws_change_pair_cut('a', 'b', 80));
	pg_assert_same(str_repeat('a', 79) . '…', ws_change_pair_cut('', str_repeat('a', 200), 80)['to'], 'a new text from its beginning');
	pg_assert_contains('END', ws_change_pair_cut(str_repeat('a', 300), str_repeat('a', 300) . ' END', 80)['to'], 'words added at the end');
}

// Only a link's address, a picture or a tag changed.
function test_change_difference_what_the_words_do_not_say()
{
	$link = ws_change_text_pair('<p>See <a href="/old?a=1&amp;b=2">our offers</a> and <a href="/x">this</a>.</p>', '<p>See <a class="b" href=\'/new\'>our offers</a> and <a href="/x">this</a>.</p>');
	pg_assert_same('See our offers (/old?a=1&b=2) and this.', $link['from']);
	pg_assert_same('See our offers (/new) and this.', $link['to']);
	pg_assert_true(is_array($link['source']), 'the class is told beside it');

	$twice = ws_change_text_pair('<a href="/a">one</a> <a href="/a">two</a>', '<a href="/a">one</a> <a href="/b">two</a>');
	pg_assert_same(array('one two (/a)', 'one two (/b)', null), array_values($twice));

	$swap = ws_change_text_pair('<a href="/a">one</a> <a href="/b">two</a>', '<a href="/b">one</a> <a href="/a">two</a>');
	pg_assert_same('one (/a) two (/b)', $swap['from']);

	$picture = ws_change_text_pair('<p>Mug <img src="a.jpg" alt="x > y"></p>', '<p>Mug <img src="b.jpg" alt="x > y"></p>');
	pg_assert_same(array('Mug [a.jpg]', 'Mug [b.jpg]', null), array_values($picture));

	$tag = ws_change_text_pair('<p>Big <b>sale</b></p>', '<p>Big <i>sale</i></p>');
	pg_assert_same(array('<p>Big <b>sale</b></p>', '<p>Big <i>sale</i></p>', null), array_values($tag));

	$both = ws_change_text_pair('<p>Big <b>sale</b></p>', '<h2 onclick="x()">Small <i>sale</i></h2>');
	pg_assert_same(array('Big sale', 'Small sale'), array($both['from'], $both['to']));
	pg_assert_contains('onclick', $both['source'][1], 'a tag beside changed words is said too');

	pg_assert_same('See x (javascript:<b>1)', ws_change_text_pair('See <a href="/">x</a>', 'See <a href="javascript:<b>1">x</a>')['to']);
	pg_assert_same(array('x', 'x', null), array_values(ws_change_text_pair('<b>x</b>', '<b>x</b>')));
}

// A field's two sides on the card, of any kind.
function test_change_difference_of_a_field()
{
	$types = ws_change_types();
	$field = ws_change_field($types['product'], 'full_description');
	$long = str_repeat('Same words here. ', 60);
	$shown = ws_change_pair_show('product', $field, array('name' => 'full_description', 'from' => '<p>' . $long . 'old end</p>', 'to' => '<p>' . $long . 'new end</p>'), 300);
	pg_assert_contains('old end', $shown['from']);
	pg_assert_contains('new end', $shown['to']);
	pg_assert_true($shown['cut']);

	$shown = ws_change_pair_show('product', $field, array('name' => 'full_description', 'from' => '', 'to' => 'x'), 300);
	pg_assert_same(array('(empty)', 'x', false), array($shown['from'], $shown['to'], $shown['cut']));

	$shown = ws_change_pair_show('product', $field, array('name' => 'full_description', 'to' => 'x'), 300, 0, false);
	pg_assert_same('', $shown['from'], 'a new record has no side from before');

	$name = ws_change_pair_show('product', ws_change_field($types['product'], 'name'), array('name' => 'name', 'from' => 'Size <M>', 'to' => 'Size <L>'), 300);
	pg_assert_same(array('Size <M>', 'Size <L>'), array($name['from'], $name['to']), 'a name is no markup');
}

function test_change_difference_of_page_words_and_translations()
{
	$words = ws_change_pair_show('page_text', array('words', array(9, 999), 'Texts', '__words'), array('name' => 'texts', 'from' => array('a:1' => 'Old', 'b:1' => 'Same'), 'to' => array('a:1' => 'New', 'b:1' => 'Same')), 300);
	pg_assert_same(array('Old', 'New'), array($words['from'], $words['to']));

	$field = array('texts', array(9, 999), 'Texts', '__texts');
	$item = array('name' => 'texts', 'from' => array(3 => 'Eski'), 'to' => array(3 => 'Yeni', 4 => 'Ek'));
	pg_assert_same("Yeni\n\nEk", ws_change_pair_show('translation', $field, $item, 0)['to']);
}

// The whole values with the differences marked, far ones apart.
function test_change_difference_compare_rows()
{
	$middle = str_repeat("The same line of the text stands here once more.\n\n", 200);
	$rows = ws_change_compare_rows(array(array('label' => 'Description', 'from' => 'One mug. ' . "\n\n" . $middle . 'Ends old.', 'to' => 'Two mugs. ' . "\n\n" . $middle . 'Ends new.', 'source' => array('<b>a</b>', '<i>a</i>'))), 'update');

	pg_assert_same(2, count($rows), 'the markup has a row of its own');
	pg_assert_contains('HTML', $rows[1]['label']);
	pg_assert_contains('{One mug.}', _change_difference_joined($rows[0]['from']));
	pg_assert_contains('Ends {new.}', _change_difference_joined($rows[0]['to']));
	pg_assert_same('Two mugs. ' . "\n\n" . $middle . 'Ends new.', implode('', array_column($rows[0]['to'], 'text')), 'nothing is left out');

	$new = ws_change_compare_rows(array(array('label' => 'Name', 'from' => '', 'to' => 'Mug'), array('label' => 'Text', 'from' => '', 'to' => '(empty)')), 'create');
	pg_assert_same(array('same'), array_column($new[0]['to'], 'kind'), 'a new record has nothing to mark');
	pg_assert_same(array(), $new[1]['to']);
}

// Every place that tells a change reads it through the pair, and "Compare"
// asks the reader's rights before it answers.
function test_change_difference_is_read_by_every_card()
{
	foreach (array('ws_changes_map', 'ws_api_change_field_present', 'ws_change_card_told') as $function) {
		pg_assert_contains('ws_change_pair_show(', pg_test_function_source($function), $function);
	}

	// What tells the card from "Compare" is never written over on the way.
	pg_assert_same(0, preg_match('/\\$uncut\s*=[^=]/', (string) strstr(pg_test_function_source('ws_changes_map'), '{')));

	$source = pg_test_function_source('ws_change_compare');

	foreach (array('ws_can_read_channel(', 'ws_can_see_task(', "'hidden'", "'deleted_at'") as $asked) {
		pg_assert_contains($asked, $source);
		pg_assert_true(strpos($source, $asked) < strpos($source, "'ok' => true"), $asked);
	}

	$script = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_cards.js');
	$drawn = substr($script, (int) strpos($script, 'function side('), 1800);
	pg_assert_same(false, strpos($drawn, 'innerHTML'), 'markup in a value is read, never drawn');
}

// A new offer's conditions and results in the words of the Offers screen.
function test_change_offer_words()
{
	$text = ws_change_show('offer', 'actions', array(array('type' => 'discount_order', 'percentage' => 10)));
	pg_assert_same(false, strpos($text, 'discount_order'));
	pg_assert_same(false, strpos($text, 'percentage'));
	pg_assert_contains('10', $text);

	$text = ws_change_show('offer', 'conditions', array(array('type' => 'subtotal', 'amount' => 5000), array('type' => 'new_customer')));
	pg_assert_same(false, strpos($text, 'new_customer'));
	pg_assert_same(false, strpos($text, 'amount'));

	pg_assert_same('type moon, size 3', ws_change_show('offer', 'actions', array(array('type' => 'moon', 'size' => 3))), 'what the route does not take is said as sent');
	pg_assert_same(ws_ai_cn_groups_hidden(), str_replace('the customer is in ', '', ws_change_offer_text('conditions', array(array('type' => 'contact_group', 'contact_group_id' => 4)))), 'a group is named to nobody unknown');
}

function test_change_offer_default_rows()
{
	$rows = array_column(ws_change_offer_default_rows(array('code' => 'A', 'actions' => array())), 'to', 'name');
	pg_assert_same(array('conditions', 'status', 'start_date', 'end_date'), array_keys($rows));
	pg_assert_same('No end date', $rows['end_date']);
	pg_assert_same(array('conditions', 'end_date'), array_column(ws_change_offer_default_rows(array('status' => 'disabled', 'start_date' => '2027-01-01')), 'name'));
}

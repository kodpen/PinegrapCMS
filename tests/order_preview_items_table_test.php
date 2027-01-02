<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the classic order preview page's own tables drawn by its widget:
 * which table an item and a recipient stand in, an item's gift cards, forms
 * and answers as lists, the store credit box, and the converter's rules the
 * tables brought: a block read once per case, words beside a list in a line
 * of text, two conditions around words that stay on their line.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/layout_convert.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_order_preview.php');

// The converted tree's loop areas by source, its flags and its text.
function _test_opit_read($code)
{
	$r = pg_layout_convert('order preview', $code, array('state' => pg_layout_convert_state('order preview', array())));
	$json = json_encode($r['tree'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
	preg_match_all('~"source":"([a-z0-9_.]+)"~', $json, $s);
	preg_match_all('~"eo_visible_if":"([a-z0-9_]+)"~', $json, $f);
	return array('dropped' => $r['dropped'], 'json' => $json, 'lists' => $s[1], 'flags' => $f[1], 'tree' => $r['tree']);
}

function test_opit_which_table()
{
	$today = pg_op_table_recipient(array('id' => 7, 'in_nonrecurring' => true, 'non_donations_in_nonrecurring' => true, 'in_recurring' => true, 'shipping' => true, 'complete' => true));
	pg_assert_same(array('1', '1', '1', '', '', '1'), array($today['__ship_to_today'], $today['__ship_to_today_products'], $today['__ship_to_recurring'],
		$today['__ship_to_recurring_products'], $today['__ship_to_recurring_only'], $today['__ship_to_complete']), 'a recipient of both tables');
	$later = pg_op_table_recipient(array('id' => 8, 'in_recurring' => true, 'complete' => true));
	pg_assert_same(array('', '1', ''), array($later['__ship_to_today'], $later['__ship_to_recurring_only'], $later['__ship_to_complete']), 'the recurring table alone, nothing to ship');
	pg_assert_same(array('1', ''), array($later['__ship_to_method_alone'], pg_op_table_recipient(array('shipping_method_description' => 'By van'))['__ship_to_method_alone']));
	pg_assert_same(array('71', '81'), array($today['__answers_key'], $later['__answers_key']), 'its form\'s key');

	$line = pg_op_table_line(array('in_recurring' => true, 'recurring_schedule' => true, 'recurring_payment_period' => 'Monthly', 'recurring_number_of_payments' => 0));
	pg_assert_same(array('', '1', '1', '1', '', '1', 'Monthly'), array($line['__line_today'], $line['__line_in_recurring'], $line['__line_recurring_only'],
		$line['__line_schedule'], $line['__line_payments'], $line['__line_no_limit'], $line['__line_period']), 'paid again without a limit');
	$line = pg_op_table_line(array('in_nonrecurring' => true, 'image_url' => '/x.jpg', 'recurring_number_of_payments' => 12));
	pg_assert_same(array('1', '', '/x.jpg', '', '12', ''), array($line['__line_today'], $line['__line_recurring_only'], $line['__line_image'],
		$line['__line_no_image'], $line['__line_payments'], $line['__line_no_limit']), 'charged today, with a picture');
}

function test_opit_line_lists()
{
	$field = array('label' => 'Monogram', 'type' => 'text box', 'data_info' => 'A &amp; M');
	$item = array('id' => 104, 'gift_card' => true, 'number_of_gift_cards' => 2, 'form' => true, 'number_of_forms' => 2,
		'gift_cards' => array(
			array('quantity_number' => 1, 'recipient_email_address' => 'ann@example.com', 'from_name' => 'Bo', 'message' => "Hi <b>\nyou", 'delivery_date' => '0000-00-00'),
			array('quantity_number' => 2, 'recipient_email_address' => '', 'from_name' => '', 'message' => '', 'delivery_date' => '2030-05-04'),
		),
		'forms' => array(array('quantity_number' => 1, 'fields' => array($field, array('type' => 'information', 'information' => '<i>Note</i>'))), array('quantity_number' => 2, 'fields' => array())),
	);
	$lists = pg_op_table_line_lists($item);
	pg_assert_same(2, count($lists['cards']), 'a card without a recipient stands too');
	pg_assert_same('1 of 2', $lists['cards'][0]['__line_gift_number_text']);
	pg_assert_same('Hi &lt;b&gt;<br />' . "\n" . 'you', $lists['cards'][0]['__line_gift_message_html'], 'the message escaped, its lines kept');
	pg_assert_same(array('1', ''), array($lists['cards'][0]['__line_gift_now'], $lists['cards'][0]['__line_gift_delivery']), 'at once');
	pg_assert_same('', $lists['cards'][1]['__line_gift_now']);
	pg_assert_true($lists['cards'][1]['__line_gift_delivery'] !== '', 'on its date');
	$keys = array_column($lists['forms'], '__answers_key');
	pg_assert_same(array('1040002', '1040012'), $keys, 'a key for each form');
	pg_assert_same($keys, array_map('strval', array_keys($lists['answers'])));
	$rows = $lists['answers'][$keys[0]];
	pg_assert_same(array('1', '', 'Monogram', 'A &amp; M'), array($rows[0]['__answer_is_field'], $rows[0]['__answer_is_info'], $rows[0]['__answer_label'], $rows[0]['__answer_html']));
	pg_assert_same(array('', '1', '<i>Note</i>', ''), array($rows[1]['__answer_is_field'], $rows[1]['__answer_is_info'], $rows[1]['__answer_info_html'], $rows[1]['__answer_label']), 'an information field in its place');
	pg_assert_same(array('cards' => array(), 'forms' => array(), 'answers' => array()), pg_op_table_line_lists(array('id' => 5, 'gift_cards' => array(array()), 'forms' => array(array()))), 'neither a gift card nor a form');
}

// A row's tokens are the ones its list offers, and its markup is printed raw.
function test_opit_rows_have_the_lists_tokens()
{
	$item = array('id' => 104, 'name' => 'GC', 'quantity' => 1, 'full_description' => '', 'short_description' => '', 'amount_info' => '', 'in_nonrecurring' => true,
		'gift_card' => true, 'number_of_gift_cards' => 1, 'gift_cards' => array(array('recipient_email_address' => 'a@example.com', 'from_name' => '', 'delivery_date' => '0000-00-00')),
		'form' => true, 'number_of_forms' => 1, 'forms' => array(array('quantity_number' => 1, 'data' => false, 'fields' => array(array('label' => 'L', 'type' => 'text box', 'data_info' => 'x')))));
	$rows = pg_op_list_rows(array('product_description_type' => 'full_description', 'recipients' => array(array('id' => 0, 'ship_to_heading' => false, 'items' => array($item)))));
	$sources = pg_sw_list_checkout_sources();
	foreach (array('checkout.ship_tos' => 0, 'checkout.lines' => '0', 'checkout.line_cards' => '104', 'checkout.line_forms' => '104', 'checkout.answers' => '1040002') as $name => $key) {
		$offered = array_column($sources[$name]['tokens'], 0);
		$got = array_keys($rows[$name][$key][0]);
		sort($offered);
		sort($got);
		pg_assert_same($offered, $got, $name);
		foreach ($got as $token) if (substr($token, -5) === '_html') pg_assert_true(isset(pg_sw_raw_token_keys()[$token]), $token . ' is printed as markup');
	}
}

function test_opit_flags()
{
	$f = pg_op_flags(array('nonrecurring_items' => true, 'applied_gift_cards' => array(1), 'number_of_applied_offers' => 2, 'store_credit' => array('show' => true)));
	pg_assert_true($f['has_nonrecurring'] && $f['has_one_gift_card'] && $f['has_many_offers'] && $f['has_store_credit']);
	pg_assert_false($f['no_nonrecurring'] || $f['has_many_gift_cards'] || $f['has_one_offer']);
	$f = pg_op_flags(array('applied_gift_cards' => array(1, 2), 'number_of_applied_offers' => 1));
	pg_assert_true($f['no_nonrecurring'] && $f['has_many_gift_cards'] && $f['has_one_offer']);
	$f = pg_op_flags(array());
	pg_assert_false($f['has_many_gift_cards'] || $f['has_one_gift_card'] || $f['has_many_offers'] || $f['has_one_offer'] || $f['has_store_credit'], 'an empty order');
}

function test_opit_store_credit_box()
{
	pg_assert_same('', pg_op_store_credit_html(array('show' => false, 'balance' => 0)), 'no credit, no box');
	$html = pg_op_store_credit_html(array('show' => true, 'checked' => true, 'balance' => 3000));
	foreach (array('name="store_credit_shown"', 'name="use_store_credit"', 'name="submit_store_credit"', ' checked') as $part) pg_assert_contains($part, $html);
	pg_assert_false(strpos(pg_op_store_credit_html(array('show' => true, 'checked' => false, 'balance' => 3000)), ' checked') !== false, 'left out by the member');
}

// The layout's own count of the cards: each case keeps its markup.
function test_opit_one_card_or_a_list()
{
	$r = _test_opit_read('<?php if ($applied_gift_cards): ?><div class="g"><?php if ($number_of_applied_gift_cards > 1): ?><h5><?=h(lang(\'Applied Gift Cards\'))?></h5><ul><?php foreach($applied_gift_cards as $gift_card): ?><li><?=h($gift_card[\'protected_code\'])?></li><?php endforeach ?></ul>'
		. '<?php else: ?><h5><?=h(lang(\'Applied Gift Card\'))?></h5><p><?php foreach($applied_gift_cards as $gift_card): ?> <?=h($gift_card[\'protected_code\'])?> <a href="<?=h($gift_card[\'remove_url\'])?>">x</a><?php endforeach ?></p><?php endif ?></div><?php endif ?>');
	pg_assert_same(array(), $r['dropped']);
	pg_assert_same(array('checkout.gift_cards', 'checkout.gift_cards'), $r['lists'], 'a list in the paragraph is a list too');
	pg_assert_same(array('has_many_gift_cards', 'has_one_gift_card'), array_values(array_unique($r['flags'])));
	pg_assert_same(1, substr_count($r['json'], '"ul"'), 'one card is no list item');
	pg_assert_false((bool)preg_match('~pg-(source|vis)~', $r['json']), 'no marker left');
}

// "City, State Zip": words under two conditions stay on their line.
function test_opit_words_under_two_conditions()
{
	$n = _pg_lc_flag(array('type' => 'semantic', 'props' => array('tag' => 'span', 'text' => 'a', '_bindings' => array('eo_visible_if' => 'x')), 'children' => array()), 'y');
	pg_assert_same(array('span', 'y', 'x'), array($n['props']['tag'], $n['props']['_bindings']['eo_visible_if'], $n['children'][0]['props']['_bindings']['eo_visible_if']));
	$n = _pg_lc_flag(array('type' => 'semantic', 'props' => array('tag' => 'p', '_bindings' => array('eo_visible_if' => 'x')), 'children' => array()), 'y');
	pg_assert_same('div', $n['props']['tag'], 'a block keeps a block around it');
}

// The classic layout's one gift card line names the credit too: a converted
// page is not given the widget's second line.
function test_opit_classic_page_keeps_one_gift_card_line()
{
	$r = pg_layout_convert('order preview', '<p><?=$total_info?></p>', array());
	pg_assert_true(!empty($r['cfg']['classic_page']), 'the converted widget says so');
}

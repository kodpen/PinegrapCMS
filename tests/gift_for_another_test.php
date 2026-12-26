<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A present bought for somebody else: the note asked on the shipping form
 * and on the product's form reaches the packing slip and the ShipWorks feed,
 * the feed carries the recipient's district, and MailChimp's gift mark knows
 * the buyer's own recipient in every language.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/recipient_answers.php');

function gift_for_another_source($file)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
}

function gift_for_another_row($field_id, $data, $label = 'Gift note', $type = 'standard', $name = 'gift_note')
{
	return array('form_field_id' => $field_id, 'data' => $data, 'name' => $name, 'type' => $type, 'label' => $label);
}

// The note arrives whole: Turkish letters, its line ends, and no markup of
// the buyer's own.
function test_gift_for_another_note_whole_on_the_slip()
{
	$html = pg_recipient_answers_html(array(gift_for_another_row(7, "İyi ki doğdun Ayşe!\nÖptüm <b>Çağrı</b>")));

	pg_assert_contains('Gift note', $html, 'the label');
	pg_assert_contains("İyi ki doğdun Ayşe!<br />\nÖptüm &lt;b&gt;Çağrı&lt;/b&gt;", $html, 'the note with its line end, escaped');
}

function test_gift_for_another_answers_joined_and_empty_left_out()
{
	$answers = pg_recipient_answers_join(array(
		gift_for_another_row(3, 'Ribbon', 'Wrapping'),
		gift_for_another_row(3, 'Card', 'Wrapping'),
		gift_for_another_row(4, '', 'Doorbell'),
		gift_for_another_row(5, 'Blue', '', 'standard', 'colour'),
	));

	pg_assert_same(array('Wrapping', 'colour'), array_column($answers, 'label'), 'an empty answer is left out, a deleted field goes by its stored name');
	pg_assert_same('Ribbon, Card', $answers[0]['data'], 'the values of one field in one answer');
	pg_assert_same('', pg_recipient_answers_html(array(gift_for_another_row(4, '  '))), 'nothing answered, nothing printed');
}

function test_gift_for_another_label_of_one_piece_and_escaped()
{
	$html = pg_recipient_answers_html(array(gift_for_another_row(1, '0', 'Pieces <x>')));

	pg_assert_contains('Pieces &lt;x&gt;', $html, 'the label is escaped');
	pg_assert_contains('>0</td>', $html, 'a zero is an answer');
}

function test_gift_for_another_packing_slip_prints_the_shipping_form()
{
	$source = gift_for_another_source('print_packing_slip.php');

	pg_assert_contains("pg_recipient_answers_html(pg_pack_rows_shown(pg_recipient_answers_rows(\$ship_to['id']), \$sees_orders))", $source);
	pg_assert_contains("' . \$output_ship_to_answers . '", $source);
}

// A present's text asked on the product's form stays on the slip after the
// product is deleted or its form switched off.
function test_gift_for_another_packing_slip_keeps_answers_of_a_gone_product()
{
	$source = gift_for_another_source('print_packing_slip.php');

	pg_assert_contains("\$number_of_answered = \$order_forms[(int) \$order_item['id']]['own'] ?? 0;", $source, 'its answers count, whatever its product says today');
	pg_assert_contains("get_submitted_product_form_content_without_form_fields(\$order_item['id'], \$quantity_number, 'print')", $source);
	pg_assert_false(strpos($source, "} elseif (\$order_item['form_quantity_type'] == 'One Form per Product') {") !== false, 'every product form has a number of forms');
}

// The ShipWorks address names the district: without it a parcel to a big
// city has no town on its label.
function test_gift_for_another_shipworks_names_the_district()
{
	pg_assert_same('Kadıköy, İstanbul', pg_recipient_city_line('Kadıköy', 'İstanbul'));
	pg_assert_same('Boston', pg_recipient_city_line('', 'Boston'));
	pg_assert_same('AYDIN', pg_recipient_city_line('Aydın', 'AYDIN'), 'a district that repeats the city is not written twice');
	pg_assert_same('Çankaya', pg_recipient_city_line('Çankaya', ''));

	$source = gift_for_another_source('shipworks.php');

	pg_assert_contains('(pg_ship_to_district_ready() ? "ship_tos.district," : "")', $source);
	pg_assert_contains("<City>' . pg_product_feed_xml_text(pg_recipient_city_line(\$ship_to['district'] ?? '', \$ship_to['city'])) . '</City>", $source);
}

function test_gift_for_another_shipworks_notes_of_the_product_form()
{
	$row = function ($item, $number, $data, $type = 'standard') {
		return array('order_item_id' => $item, 'product_name' => 'MUG-' . $item, 'quantity_number' => $number) + gift_for_another_row(9, $data, 'Text on the card:', $type);
	};

	pg_assert_same(
		array("MUG-1 (1): Text on the card: Ayşe'ye\nsevgiler", 'MUG-1 (2): Text on the card: Can'),
		pg_recipient_line_notes(array($row(1, 1, "Ayşe'ye\nsevgiler"), $row(1, 2, 'Can'), $row(3, 1, ''))),
		'one note an answer, with its line and piece'
	);

	// A rich text answer needs the site's address: form_rich_answer_test.php.
	pg_assert_same(array(), pg_recipient_line_notes(array()));

	pg_assert_contains("pg_recipient_line_notes(pg_recipient_line_rows(\$ship_to['id']))", gift_for_another_source('shipworks.php'));
}

// On a Turkish shop the buyer's own recipient is "kendime": it is no present.
function test_gift_for_another_mailchimp_knows_the_buyer_in_every_language()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_own_recipient.php');

	pg_assert_same('S', pg_own_recipient_mix(array('myself')));
	pg_assert_same('S', pg_own_recipient_mix(array('kendime')));
	pg_assert_same('S', pg_own_recipient_mix(array()), 'nothing to ship');
	pg_assert_same('G', pg_own_recipient_mix(array('Ayşe', 'Can')));
	pg_assert_same('B', pg_own_recipient_mix(array('kendime', 'Ayşe')));

	$source = gift_for_another_source('mailchimp.php');

	pg_assert_contains('$order_self_gift = pg_own_recipient_mix(', $source);
	pg_assert_false(strpos($source, "ship_to_name = 'myself'") !== false, 'no word of one language');
}

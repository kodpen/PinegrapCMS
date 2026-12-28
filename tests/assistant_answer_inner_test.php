<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what is taken out of an assistant's answer before a person reads
 * it (includes/workspace/answer_inner.php), and first for what is not: code,
 * addresses, a number the person asked for, a refusal and a warning.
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
require_once(__DIR__ . '/helpers/source_reader.php');

// An answer as a person in Istanbul (UTC+3) reads it.
function answer_inner_test_out($text, $asked = '', $zone = 'Europe/Istanbul', $now = '2026-12-26 12:00', $clock = 'twenty_four_hours')
{
	$cards = array('c33' => 'Coffee mug', 'c34' => '', 'd34.1' => 'Price list');
	$given = array(
		'asked'    => $asked,
		'kinds'    => array('product' => 'Product', 'task' => 'Task', 'product_attribute' => 'Product attribute'),
		'zone'     => new DateTimeZone($zone),
		'clock'    => pg_time_format_code($clock),
		'now'      => strtotime($now . ' UTC'),
		'untitled' => 'the card',
		'card'     => function ($handle) use ($cards) {
			return $cards[strtolower($handle)] ?? null;
		},
	);
	$out = ws_answer_inner_out($text, $given);
	pg_assert_same($out, ws_answer_inner_out($out, $given), 'a second pass changes nothing: ' . $text);

	return $out;
}

function test_answer_inner_leaves_what_is_not_prose()
{
	foreach (array(
		"See:\n```\nc33 = product:57 # 2026-12-26T14:33:00Z (ID: 57)\n```\nand run it.",
		"Not closed yet:\n```\nc33 14:33 UTC",
		'Type `c33` or ``product:57`` there.',
		'[Open](https://example.com/c33?product:57&at=2026-12-26T14:33:00Z) it.',
		'https://example.com/a/c33/d34.1 and www.example.com/c33',
		'[Mug](/admin/edit.php?id=57&t=c33(1))',
		'Write to c33@example.com.',
		'<#product:57> is ready.',
		"| Sum |\n| =SUM(c33:c34) |",
		'Cell C4, size c12, model d34.2, file c33.pdf, part A-c33, #c33.',
		'Order #57 and (#57) stay.',
		'No name before: (ID: 57)',
		'The product (ID: 57) has no name.',
		'Mug (ID: 5) and Mug (ID: 7) are two products.',
		'Ratio 14:33, at 14:33 local time, UTC+3 and 14:33 UTC+3.',
		'Price list — correction: two rows were wrong.',
		'It is low... Wait for the delivery.',
		'<@user:3> <#task:12>',
	) as $text) {
		pg_assert_same($text, answer_inner_test_out($text));
	}
}

function test_answer_inner_leaves_what_was_asked()
{
	pg_assert_same('Mug (ID: 57)', answer_inner_test_out('Mug (ID: 57)', 'What is the id of the mug?'));
	pg_assert_same('Mug (ID: 57)', answer_inner_test_out('Mug (ID: 57)', "Ürünün ID'si ne?"));
	pg_assert_same('Mug (ID: 57)', answer_inner_test_out('Mug (ID: 57)', 'show 57'));
	pg_assert_same('product:57', answer_inner_test_out('product:57', 'what is product:57'));
	pg_assert_same('c33 is a card.', answer_inner_test_out('c33 is a card.', 'what is c33?'));
	pg_assert_same('14:33 UTC', answer_inner_test_out('14:33 UTC', 'Give it in UTC'));
}

// The lines the server writes and a plain refusal or warning stay whole.
function test_answer_inner_hides_no_warning()
{
	foreach (array(
		lang('No proposal stands under this answer.'),
		lang(array('string' => 'Not proposed: {var:1}. {var:2}', 'vars' => array('Meeting', 'It has no end.'))),
		'You may not change this product — ask a manager.',
		'Stop... no: this deletes 12 orders.',
		'Hayır — bu ürün silinemez.',
		'Wait — actually, this cannot be undone.',
	) as $text) {
		pg_assert_same($text, answer_inner_test_out($text));
	}
}

function test_answer_inner_cards_by_their_title()
{
	pg_assert_same('I changed “Coffee mug” for you.', answer_inner_test_out('I changed c33 for you.'));
	pg_assert_same('“Coffee mug” waits for you.', answer_inner_test_out('[card c33] waits for you.'));
	pg_assert_same('Look at “Coffee mug”, please.', answer_inner_test_out('Look at card c33, please.'));
	pg_assert_same('The price is set.', answer_inner_test_out('The price is set (c33).'));
	pg_assert_same('Fiyat hazır.', answer_inner_test_out('Fiyat hazır (kart c33).'));
	pg_assert_same('The list is ready.', answer_inner_test_out('The list is ready [card d34.1].'));
	pg_assert_same('See the card.', answer_inner_test_out('See c34.'));
	pg_assert_same('See c99.', answer_inner_test_out('See c99.'), 'no card of the talk');
}

function test_answer_inner_records_by_their_name()
{
	pg_assert_same('Coffee Mug is out of stock.', answer_inner_test_out('Coffee Mug (ID: 57) is out of stock.'));
	pg_assert_same('**coffee mug** is out.', answer_inner_test_out('**coffee mug** (id=57) is out.'));
	pg_assert_same('“kahve” bitti.', answer_inner_test_out('“kahve” (ID 57) bitti.'));
	pg_assert_same('[mug](https://a.b/c) is out.', answer_inner_test_out('[mug](https://a.b/c) (ID: 57) is out.'));
	pg_assert_same('Look at <#product:57>.', answer_inner_test_out('Look at product:57.'));
	pg_assert_same('Look at nothing:57.', answer_inner_test_out('Look at nothing:57.'), 'no kind');
}

function test_answer_inner_sentence_taken_back()
{
	pg_assert_same('The mug costs 12.', answer_inner_test_out('The mug is — let me rephrase: The mug costs 12.'));
	pg_assert_same('Hello. The mug costs 12.', answer_inner_test_out('Hello. The mug is... scratch that. The mug costs 12.'));
	pg_assert_same("Merhaba.\nBardak 12 lira.", answer_inner_test_out("Merhaba.\nBardak şu an… düzeltiyorum: Bardak 12 lira."));
	pg_assert_same('The mug is — let me rephrase:', answer_inner_test_out('The mug is — let me rephrase:'), 'nothing would be left');
}

function test_answer_inner_times_of_the_site()
{
	pg_assert_same('It ran at 2026-12-26 17:33.', answer_inner_test_out('It ran at 2026-12-26T14:33:00Z.'));
	pg_assert_same('It ran at 2026-12-27 01:10.', answer_inner_test_out('It ran at 2026-12-26 22:10 UTC.'), 'the day goes with it');
	pg_assert_same('26.12.2026 17:33', answer_inner_test_out('26.12.2026 14:33 (UTC)'));
	pg_assert_same('Saat 17:33 oldu.', answer_inner_test_out('Saat 14:33 UTC oldu.'));
	pg_assert_same('Open 12:00–17:33.', answer_inner_test_out('Open 09:00–14:33 UTC.'));
	pg_assert_same('At 17:33.', answer_inner_test_out('At 17:33 (14:33 UTC).'));
	pg_assert_same('At 22:10 UTC.', answer_inner_test_out('At 22:10 UTC.'), 'it would be another day');
	pg_assert_same('From 09:00 to 14:33 UTC.', answer_inner_test_out('From 09:00 to 14:33 UTC.'), 'only one of the two would be turned');
	pg_assert_same('Day 2026-02-31 10:00 UTC', answer_inner_test_out('Day 2026-02-31 10:00 UTC'), 'no such day');
	pg_assert_same('At 14:33 UTC.', answer_inner_test_out('At 14:33 UTC.', '', 'Europe/Berlin', '2026-10-24 12:00'), 'the clocks change tomorrow');
	pg_assert_same('On 5 July at 14:33 UTC.', answer_inner_test_out('On 5 July at 14:33 UTC.', '', 'Europe/Berlin'), 'summer time, read in winter');
	pg_assert_same('At 5:33 PM, 2026-12-26 5:33 PM.', answer_inner_test_out('At 14:33 UTC, 2026-12-26 14:33 UTC.', '', 'Europe/Istanbul', '2026-12-26 12:00', 'twelve_hours'), 'the site\'s Time Format');
	pg_assert_same('At 5:33 PM.', answer_inner_test_out('At 17:33 (14:33 UTC).', '', 'Europe/Istanbul', '2026-12-26 12:00', 'twelve_hours'));
	pg_assert_same('Today at 15:33.', answer_inner_test_out('Today at 14:33 UTC.', '', 'Europe/Berlin'));
	pg_assert_same('2026-07-01 16:33', answer_inner_test_out('2026-07-01T14:33:00Z', '', 'Europe/Berlin'), 'the offset of that day');
}

// The form the reading tools give a time in, quoted as it stands.
function test_answer_inner_times_with_their_offset()
{
	pg_assert_same('Changed at 2026-12-25 01:22.', answer_inner_test_out('Changed at 2026-12-25T01:22:00+03:00.'));
	pg_assert_same('Changed at 2026-12-25 1:22 AM.', answer_inner_test_out('Changed at 2026-12-25T01:22:00+03:00.', '', 'Europe/Istanbul', '2026-12-26 12:00', 'twelve_hours'));
	pg_assert_same('From 2026-10-25 02:30 to 2026-10-25 02:30.', answer_inner_test_out('From 2026-10-25T02:30:00+02:00 to 2026-10-25T02:30:00+01:00.', '', 'Europe/Berlin'), 'the hour that comes twice');
	pg_assert_same('2026-12-24 21:00', answer_inner_test_out('2026-12-24T21:00:00-0600', '', 'America/Chicago'));
	pg_assert_same('2026-02-31T10:00:00+03:00', answer_inner_test_out('2026-02-31T10:00:00+03:00'), 'no such day');
	pg_assert_same('`2026-12-25T01:22:00+03:00`', answer_inner_test_out('`2026-12-25T01:22:00+03:00`'), 'code');
	pg_assert_same('2026-12-25T01:22:00+03:00', answer_inner_test_out('2026-12-25T01:22:00+03:00', 'when, in UTC?'), 'asked for');
	pg_assert_same('Between 09:00-14:33.', answer_inner_test_out('Between 09:00-14:33.'));
}

// Every answer a person reads passes the one filter, and what it needs is
// asked first without a query.
function test_answer_inner_stands_on_every_path()
{
	ws_ai_cards_load();
	pg_assert_contains('ws_answer_inner_said(', pg_test_function_source('ws_answer_tags_said'));

	foreach (array('ws_ai_deliver', 'ws_ai_note_answer', 'ws_ai_task_answer') as $name) {
		pg_assert_contains('ws_answer_tags_said(', pg_test_function_source($name), $name);
	}

	pg_assert_same(2, substr_count((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/api_claude.php'), 'ws_answer_tags_said('), 'the Studio\'s and the talk\'s');
	pg_assert_same('Plain words, 12 of them.', ws_answer_inner_said('Plain words, 12 of them.', 5, 9));
	pg_assert_same('c33', ws_answer_inner_said('c33', 0, 9), 'nobody asked');
}

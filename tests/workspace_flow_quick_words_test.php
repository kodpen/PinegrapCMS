<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the words of Quick setup's start cards
 * (includes/workspace/flow_quick.php): a card's second line is left out
 * when it says what its title says.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

function test_workspace_flow_quick_words_line_repeating_the_title_goes()
{
	pg_assert_true(ws_flow_quick_line_repeats('When a new order is placed', 'A new order is placed'), 'the title with "When"');
	pg_assert_true(ws_flow_quick_line_repeats('When an order\'s parcel is packed and checked', 'An order is packed'), 'every word of the line in the title');
	pg_assert_true(ws_flow_quick_line_repeats('Bir görev tamamlandığında', 'Görev tamamlandı'), 'Turkish endings');
	pg_assert_true(ws_flow_quick_line_repeats('Start manually', 'Start manually'), 'the same words');
	pg_assert_true(ws_flow_quick_line_repeats('İLK SİPARİŞ', 'ilk sipariş'), 'Turkish I folds');
	pg_assert_true(ws_flow_quick_line_repeats('Bir iadenin ücreti geri ödendiğinde', 'Bir iadenin ücreti geri ödenir'), 'another tense of the same verb');

	pg_assert_false(ws_flow_quick_line_repeats('When a volunteer signs up for a shift', 'A volunteer takes a shift'), 'a word the title lacks');
	pg_assert_false(ws_flow_quick_line_repeats('Yeni sipariş geldiğinde', 'Yeni sipariş verildi'), 'another verb stays');
	pg_assert_false(ws_flow_quick_line_repeats('When a guest comments on a prototype share link', 'A guest comments on a prototype page'), 'one word more stays');
}

function test_workspace_flow_quick_words_start_card_drops_the_repeat()
{
	$kinds = array('event' => array('label' => 'Event', 'trigger' => true));
	$events = array(
		'order.created' => array('label' => 'A new order is placed', 'when' => 'When a new order is placed', 'record' => ''),
		'shift.signed_up' => array('label' => 'A volunteer takes a shift', 'when' => 'When a volunteer signs up for a shift', 'record' => ''),
	);

	$placed = ws_flow_quick_start('event:order.created', $events, $kinds);
	$shift = ws_flow_quick_start('event:shift.signed_up', $events, $kinds);

	pg_assert_same('When a new order is placed', $placed['label'] ?? null, 'the title stays');
	pg_assert_same('', $placed['name'] ?? null, 'no second line saying the title again');
	pg_assert_same('A volunteer takes a shift', $shift['name'] ?? null, 'a line that says more stays');
}

// {{record_title}} of an order reads "Order #1003": after "your order" the
// customer read the word twice.
function test_workspace_flow_quick_recipes_name_an_order_once()
{
	foreach (ws_flow_quick_recipes(array('me' => 1)) as $recipe) {
		foreach ($recipe['steps'] as $step) {
			if ($step['kind'] === 'email') {
				pg_assert_false(strpos($step['config']['body'], 'order {{record_title}}'), $recipe['key']);
			}
		}
	}

	pg_assert_contains('your order {{trigger.order_number}}.', ws_flow_quick_recipes(array('me' => 1))[0]['steps'][0]['config']['body']);
}

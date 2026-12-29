<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a tick and "Make a task" pressed on a checklist drawn before
 * somebody else changed it: the press finds its item by the item's words
 * (ws_checklist_item_now() in includes/workspace/interact.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once PG_FUNCTIONS_DIR . '/includes/workspace/interact.php';
require_once PG_FUNCTIONS_DIR . '/includes/workspace/render.php';

function test_a_press_follows_its_item_by_its_words()
{
	$proof = ws_checklist_mark('Proof');

	pg_assert_same(0, ws_checklist_item_now("- [ ] Proof\n- [ ] Paper", 0, $proof), 'nothing changed');
	pg_assert_same(1, ws_checklist_item_now("- [ ] Ask the chef\n- [x] Proof", 0, $proof), 'a line put in above it');
	pg_assert_same(-1, ws_checklist_item_now("- [ ] Ask the chef", 0, $proof), 'its line is gone: no other line is pressed');
	pg_assert_same(-1, ws_checklist_item_now("- [ ] Ink\n- [ ] Proof\n- [ ] Proof", 0, $proof), 'two lines read the same: none is guessed');
	pg_assert_same(1, ws_checklist_item_now("- [ ] Proof\n- [ ] Proof", 1, $proof), 'its own number among lines that read the same');
	pg_assert_same(2, ws_checklist_item_now('- [ ] Proof', 2, ''), 'a press without a mark names the number');
}

function test_a_box_carries_its_items_words_where_it_can_be_pressed()
{
	$mark = 'data-ws-item-mark="' . ws_checklist_mark('Proof') . '"';

	pg_assert_contains($mark, ws_render_body('- [ ] Proof', array(), null, true), 'a box that can be ticked');
	pg_assert_same(false, strpos(ws_render_body('- [ ] Proof', array(), null, false), 'data-ws-item-mark'), 'a closed box needs none');
}

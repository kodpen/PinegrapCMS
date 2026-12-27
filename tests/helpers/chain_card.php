<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The data of a chain's card as the server hands it on
 * (ws_change_chain_talk_card()), for the tests that draw it: the steps of
 * "cancel the order and its invoice". Not a test file: a test requires it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_chain_cards.php');

/**
 * @param array   $over  over the chain
 * @param string  $state of every step
 * @param array[] $steps position => over that step; one past 2 adds a step
 * @return array
 */
function pg_test_chain_card($over = array(), $state = 'waiting', $steps = array())
{
	$titles = array(1 => 'Cancel the invoice', 2 => 'Cancel the order');
	$all = array();

	foreach (array_unique(array_merge(array(1, 2), array_keys($steps))) as $position) {
		$all[] = array_merge(array('position' => $position, 'change_id' => 10 + $position, 'type' => 'order', 'type_label' => 'Order', 'action' => 'update', 'action_label' => '', 'title' => $titles[$position] ?? 'Step ' . $position,
			'record_html' => '', 'record_label' => '', 'fields' => ($position === 2) ? array(array('label' => 'Status', 'from' => 'Complete', 'to' => 'Cancelled', 'html' => '')) : array(), 'reason' => '', 'warning' => '', 'hidden' => false, 'marks' => array(), 'after' => array(), 'after_text' => '',
			'state' => $state, 'error' => '', 'already' => false, 'made_html' => '', 'choices' => array(), 'chosen' => array(), 'can_undo' => false, 'found' => null), $steps[$position] ?? array());
	}

	return ws_change_chain_talk_card(array_merge(array('id' => 11, 'state' => 'waiting', 'total' => count($all), 'applied' => 0, 'next' => 1, 'asker' => 'Ada', 'proposer' => '', 'head' => array('html' => '', 'text' => 'Order 1702', 'meta' => 'Grace · 40.00'),
		'steps' => $all, 'money' => array(), 'can_apply' => true, 'can_try' => false, 'can_leave' => true, 'decision_id' => 0, 'decided' => ''), $over));
}

<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Communication › Sends (includes/fn/messages_sends.php): the faults a read
 * of the list and its figures found, each held here.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once PG_FUNCTIONS_DIR . '/includes/fn/mail_queue.php';
require_once PG_FUNCTIONS_DIR . '/includes/fn/messages_sends.php';

// An automatic campaign whose only recipient opted out loses the recipient
// row and is marked complete; its row read "Queued · On the next run" for
// ever, since every recipient column was NULL and the state fell to its
// ELSE.
function test_messages_sends_hunt_automatic_without_recipient_is_not_queued()
{
	$sql = pg_messages_sends_branch_sql('automatic', pg_messages_sends_filters(array()), array('id' => 4, 'role' => 2), 1700000000);
	$complete = strpos($sql['sql'], "WHEN c.status = 'complete' THEN 'completed'");
	$else = strpos($sql['sql'], "ELSE 'queued'");

	pg_assert_true($complete !== false, 'a complete campaign with no recipient reads Completed');
	pg_assert_true(($complete !== false) && ($complete < $else), 'before the queued fallback');
	pg_assert_true($complete > strpos($sql['sql'], "WHEN r.complete = 1 THEN 'sent'"), 'after the recipient\'s own outcome');
}

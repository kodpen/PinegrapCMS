<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for ws_events_person_name() (includes/workspace/watch.php): the
 * {{customer}} of a flow's e-mail is never empty while the order or the form
 * has an e-mail address.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/watch.php');

function test_workspace_event_person_name()
{
	pg_assert_same('Acme', ws_events_person_name('Acme', 'Ada Lovelace', 'ada@example.com'), 'the company first, as before');
	pg_assert_same('Ada', ws_events_person_name('', 'Ada ', 'ada@example.com'), 'a first name alone, no space left');
	pg_assert_same('ada@example.com', ws_events_person_name('', ' ', 'ada@example.com'), 'only an address');
	pg_assert_same('', ws_events_person_name(null, null, null));
}

function test_workspace_event_values_read_the_address()
{
	$source = pg_test_function_source('ws_events_fill_values');
	pg_assert_contains("\$order['billing_email_address'])", $source, 'an order');
	pg_assert_contains('get_submitter_email_address($id)', $source, 'a form that makes no contact');
}

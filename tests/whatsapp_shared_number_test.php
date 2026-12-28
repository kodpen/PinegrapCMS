<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Which contact a WhatsApp message belongs to when two people have one phone
 * number: the one who writes under their name (pg_whatsapp_contact_pick()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/whatsapp_webhook.php');

function _whatsapp_shared_number_contacts()
{
    // The newest first, as the query reads them.
    return array(
        array('id' => 12, 'first_name' => 'Nermin', 'last_name' => 'Aras', 'company' => ''),
        array('id' => 7, 'first_name' => 'Selin', 'last_name' => 'Aras', 'company' => ''),
    );
}

function test_whatsapp_message_goes_to_the_contact_of_the_name_it_is_sent_under()
{
    pg_assert_same(7, pg_whatsapp_contact_pick(_whatsapp_shared_number_contacts(), 'Selin Aras'));
    pg_assert_same(7, pg_whatsapp_contact_pick(_whatsapp_shared_number_contacts(), 'Selin'));
    pg_assert_same(12, pg_whatsapp_contact_pick(_whatsapp_shared_number_contacts(), 'nermin aras'));
}

function test_whatsapp_message_under_an_unknown_name_goes_to_the_newest_contact()
{
    pg_assert_same(12, pg_whatsapp_contact_pick(_whatsapp_shared_number_contacts(), ''));
    pg_assert_same(12, pg_whatsapp_contact_pick(_whatsapp_shared_number_contacts(), '🌻'));
    pg_assert_same(12, pg_whatsapp_contact_pick(_whatsapp_shared_number_contacts(), 'Aras'));
    pg_assert_same(0, pg_whatsapp_contact_pick(array(), 'Selin Aras'));
}

function test_whatsapp_message_is_kept_under_the_name_it_was_sent_with()
{
    pg_assert_contains("\$event['profile_name']", strstr(pg_test_function_source('pg_whatsapp_inbox_receive'), 'if ($contact_id === 0)', true));
}

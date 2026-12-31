<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Which contact a WhatsApp message belongs to when two people have one phone
 * number: the one who writes under their name (pg_phone_cards_pick()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_phone_held.php');

function _whatsapp_shared_number_contacts()
{
    return array(
        array('id' => 7, 'first_name' => 'Selin', 'last_name' => 'Aras', 'company' => ''),
        array('id' => 12, 'first_name' => 'Nermin', 'last_name' => 'Aras', 'company' => ''),
    );
}

function test_whatsapp_message_goes_to_the_contact_of_the_name_it_is_sent_under()
{
    pg_assert_same(7, pg_phone_cards_pick(_whatsapp_shared_number_contacts(), 'Selin Aras'));
    pg_assert_same(7, pg_phone_cards_pick(_whatsapp_shared_number_contacts(), 'Selin'));
    pg_assert_same(12, pg_phone_cards_pick(_whatsapp_shared_number_contacts(), 'nermin aras'));
}

function test_whatsapp_message_under_an_unknown_name_goes_to_nobody()
{
    pg_assert_same(0, pg_phone_cards_pick(_whatsapp_shared_number_contacts(), ''));
    pg_assert_same(0, pg_phone_cards_pick(_whatsapp_shared_number_contacts(), '🌻'));
    pg_assert_same(0, pg_phone_cards_pick(_whatsapp_shared_number_contacts(), 'Aras'));
    pg_assert_same(0, pg_phone_cards_pick(array(), 'Selin Aras'));
}

function test_whatsapp_message_of_a_number_on_one_card_goes_there_under_any_name()
{
    pg_assert_same(7, pg_phone_cards_pick(array_slice(_whatsapp_shared_number_contacts(), 0, 1), 'Deniz Kaya'));
    pg_assert_same(7, pg_phone_cards_pick(array_slice(_whatsapp_shared_number_contacts(), 0, 1), ''));
}

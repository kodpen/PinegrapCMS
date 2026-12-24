<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A membership is activated, and a contact's address changed by it, only
 * through the address on file (includes/fn/membership_activation.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/membership_activation.php');

function test_membership_activation_address_hint()
{
    pg_assert_same('g…@example.com', pg_membership_activation_address_hint(' grace@example.com '), 'first letter and domain');
    pg_assert_same('ж…@пример.рф', pg_membership_activation_address_hint('женя@пример.рф'), 'letters, not bytes');
    pg_assert_same('', pg_membership_activation_address_hint('example.com'), 'no address');
    pg_assert_same('', pg_membership_activation_address_hint('@example.com'), 'no name');
    pg_assert_same('', pg_membership_activation_address_hint(array('a@b.c')), 'a list');
}

function test_membership_activation_route()
{
    $contact = array('email_address' => 'Grace@example.com');

    pg_assert_same('on_file', pg_membership_activation_route(true, $contact, 'grace@example.com', false), 'same address: its link');
    pg_assert_same('on_file', pg_membership_activation_route(true, $contact, 'other@example.net', false), 'other address: the link goes to the one on file');
    pg_assert_same('on_file', pg_membership_activation_route(true, $contact, 'other@example.net', true), 'a proven other address changes nothing');
    pg_assert_same('activate', pg_membership_activation_route(true, $contact, 'grace@example.com', true), 'the address on file, proven');
    pg_assert_same('typed', pg_membership_activation_route(true, array('email_address' => ' '), 'a@example.com', true), 'no address on file: staff confirm');
    pg_assert_same('none', pg_membership_activation_route(true, null, 'a@example.com', true), 'no match');
    pg_assert_same('none', pg_membership_activation_route(false, $contact, 'grace@example.com', true), 'over the limit');
}

function test_membership_activation_token()
{
    $token = pg_membership_activation_token();

    pg_assert_same($token, pg_membership_activation_token_in(array('t' => $token)), 'its own token is read');
    pg_assert_same('', pg_membership_activation_token_in(array('t' => array($token))), 'a list');
    pg_assert_same('', pg_membership_activation_token_in(array('t' => strtoupper(str_repeat('ab', 32)))), 'upper case');
    pg_assert_same('', pg_membership_activation_token_in(array('t' => $token . "\n")), 'a line break');
    pg_assert_same('', pg_membership_activation_token_in(null), 'nothing');
}

function test_membership_activation_link_state()
{
    $pending = array(
        'token_hash'  => hash('sha256', 'yes'),
        'refuse_hash' => hash('sha256', 'no'),
        'expires_at'  => 1000,
        'user_id'     => 0,
        'sent_to'     => 'grace@example.com',
        'on_file'     => 'Grace@example.com',
    );
    $state = 'pg_membership_activation_link_state';

    pg_assert_same('confirm', $state($pending, 'yes', 999), 'the link');
    pg_assert_same('refuse', $state($pending, 'no', 999), 'this was not me');
    pg_assert_same('invalid', $state($pending, 'yes', 1000), 'too old');
    pg_assert_same('invalid', $state($pending, 'no', 1000), 'too old to refuse');
    pg_assert_same('invalid', $state($pending, 'older', 999), 'replaced by a later request');
    pg_assert_same('invalid', $state($pending, '', 999), 'no token');
    pg_assert_same('invalid', $state(null, 'yes', 999), 'nothing pending');
    pg_assert_same('invalid', $state(array('user_id' => 5) + $pending, 'yes', 999), 'used');
    pg_assert_same('invalid', $state(array('on_file' => 'new@example.com') + $pending, 'yes', 999), 'the address on file changed since');
    pg_assert_same('refuse', $state(array('on_file' => 'new@example.com') + $pending, 'no', 999), 'refusing still works');
    pg_assert_same('confirm', $state(array('on_file' => '', 'sent_to' => 'a@example.com') + $pending, 'yes', 999), 'no address on file');
    pg_assert_same('invalid', $state(array('token_hash' => '', 'refuse_hash' => '') + $pending, 'yes', 999), 'no hash kept');
}

function test_membership_activation_mail_hides_the_other_address()
{
    $other = pg_membership_activation_mail('on_file', false, 'grace@example.net', 'My Club', 'https://a/yes', 'https://a/no');

    pg_assert_contains('g…@example.net', $other['body'], 'first letter and domain');
    pg_assert_true(strpos($other['body'], 'grace@') === false, 'never in full');
    pg_assert_true(strpos($other['body'], 'https://a/yes') < strpos($other['body'], 'https://a/no'), 'both links, the confirmation first');
    pg_assert_contains('My Club', $other['subject']);

    $same = pg_membership_activation_mail('on_file', true, 'grace@example.net', 'My Club', 'https://a/yes', 'https://a/no');

    pg_assert_contains('with this e-mail address', $same['body']);
}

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
    $token = pg_link_request_token();

    pg_assert_same($token, pg_link_request_token_in(array('t' => $token)), 'its own token is read');
    pg_assert_same('', pg_link_request_token_in(array('t' => array($token))), 'a list');
    pg_assert_same('', pg_link_request_token_in(array('t' => strtoupper(str_repeat('ab', 32)))), 'upper case');
    pg_assert_same('', pg_link_request_token_in(array('t' => $token . "\n")), 'a line break');
    pg_assert_same('', pg_link_request_token_in(null), 'nothing');
}

function test_membership_activation_link_state()
{
    $pending = array(
        'token_hash'  => hash('sha256', 'yes'),
        'refuse_hash' => hash('sha256', 'no'),
        'expires_at'  => 1000,
        'user_id'     => 0,
        'sent_to'     => pg_membership_activation_mailbox('grace@example.com'),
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
    pg_assert_same('confirm', $state(array('on_file' => '', 'sent_to' => pg_membership_activation_mailbox('a@example.com')) + $pending, 'yes', 999), 'no address on file');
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

// The body of a function of auth.php or membership_activation.php.
function membership_activation_test_body($file, $name)
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . $file);

	return preg_match('/^function ' . $name . '\(.*?^}/ms', $source, $match) ? $match[0] : '';
}

// A request writes nothing: every write of an activation stands behind the
// confirmed address.
function test_membership_activation_request_writes_nothing()
{
	$request = membership_activation_test_body('/includes/fn/auth.php', 'pg_member_activate');

	pg_assert_true($request !== '', 'found');
	pg_assert_same(0, preg_match('/UPDATE\s+contacts|INSERT\s+INTO|create_member_user\(|pg_session_sign_in\(/', $request), 'no contact, account or session');
	pg_assert_contains('return pg_membership_activation_request(', $request);

	$module = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/membership_activation.php');

	pg_assert_same(3, substr_count($module, 'pg_member_activate_write($form'), 'the proven address, the link, and the account that waits');
	pg_assert_contains("if (\$route === 'activate') {\n        return pg_member_activate_write(", $module, 'at once only for the proven address on file');
}

// Opening a link changes nothing: the page acts on a POST with its token.
function test_membership_activation_page_acts_on_a_post()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/confirm_membership.php');

	pg_assert_same(1, substr_count($source, 'pg_membership_activation_confirm('), 'one confirmation');
	pg_assert_same(1, substr_count($source, 'pg_membership_activation_refuse('), 'one refusal');
	pg_assert_contains("if (\$pg_ma_post && (\$pg_ma_state === 'confirm')) {", $source);
	pg_assert_contains("if (\$pg_ma_post && (\$pg_ma_state === 'refuse')) {", $source);
	pg_assert_contains("if (\$pg_ma_post) {\n    validate_token_field();", $source);
	pg_assert_contains('t', waf_credential_params('confirm_membership.php'), 'the firewall log masks the token');
}

function test_membership_activation_bell_is_for_who_edits_contacts()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/notifications.php');

	$row = array('action' => 'membership_waits', 'reference_id' => 0, 'target_user_id' => 0);
	$rights = array('id' => 1, 'role' => 0, 'manage_ecommerce' => false, 'manage_forms' => false, 'manage_erp' => false, 'manage_erp_cash' => false, 'manage_contacts' => true);

	pg_assert_true(pg_notification_visible($row, $rights), 'staff');
	pg_assert_false(pg_notification_visible($row, array('role' => 3, 'manage_contacts' => false) + $rights), 'a person without contacts');
	pg_assert_false(pg_notification_visible($row, array('orders_read' => true) + $rights), 'an application without customers:read');
}

// A site's own layout may still draw the password boxes: they go, the rest of
// the page stays.
function test_membership_activation_takes_the_password_boxes_out_of_a_layout()
{
	$login = '<form><input type="password" name="password" id="other"><input name="email"></form>';
	$html = $login . '<form><div class="a"><label for="n">Number</label><input name="member_id" id="n"></div>'
		. '<div class="b"><label for="pw">Password*</label> <input type="password" name="password" id="pw"></div>'
		. '<div class="c"><p>Keep</p><label for="pv">Again</label><input type="password" name="password_verify" id="pv"></div>'
		. '<button>Go</button></form>';

	pg_assert_same($login . '<form><div class="a"><label for="n">Number</label><input name="member_id" id="n"></div>'
		. '<div class="c"><p>Keep</p></div><button>Go</button></form>', pg_link_request_form_html($html, 'member_id'));
}

// Staff confirm in a request of their own: the form's language is kept with
// the request, or a member who wrote on a German page is answered in the
// site's language.
function test_membership_activation_confirmed_mail_keeps_the_forms_language()
{
    require_once(__DIR__ . '/helpers/source_reader.php');

    $form = new class {
        public function get($name) { return ''; }
        public function get_field_value($name) { return ''; }
    };
    $data = function () use ($form) { return pg_membership_activation_data($form, array(), false); };

    pg_assert_same('de', pg_tr_hold_language('de', $data)['language']);
    pg_assert_same('', pg_tr_hold_language(pg_tr_source_language(), $data)['language'], 'the site\'s own');
    pg_assert_contains("(string) (\$row['data']['language'] ?? '')", pg_test_function_source('pg_membership_activation_staff'));
    pg_assert_contains("'language' => (string) \$language)", pg_test_function_source('pg_membership_activation_confirmed_mail'));
}

// The screen that ends an activation is sent on to like the sign-up's.
function test_membership_activation_confirmation_screen_keeps_the_language()
{
    foreach (array('registration_confirmation.php', 'membership_confirmation.php') as $script) {
        pg_assert_true(in_array($script, pg_tr_visitor_scripts(), true), $script);
    }
}

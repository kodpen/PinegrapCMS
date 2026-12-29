<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Affiliate Sign Up Form system widget
 * (includes/fn/widgets_affiliate_sign_up.php): the page row its settings
 * write, the values the form opens with, its flags and the places the kind
 * is registered in.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_affiliate_sign_up_widget_page_row_changes()
{
	$row = array('terms_page_id' => '4', 'submit_button_label' => 'Apply', 'next_page_id' => '9');
	pg_assert_same(array(), pg_aff_page_row_changes($row, array()), 'a widget never set keeps the row');
	pg_assert_same(array(), pg_aff_page_row_changes($row, array('terms_page_id' => 0, 'next_page_id' => '')), 'zero means the page\'s own setting');
	pg_assert_same(array('next_page_id' => 12), pg_aff_page_row_changes($row, array('next_page_id' => '12', 'submit_button_label' => ' Apply ')), 'only what changes');
	pg_assert_same(array('submit_button_label' => str_repeat('x', 50)), pg_aff_page_row_changes(null, array('submit_button_label' => str_repeat('x', 60))), 'a label is kept to 50 characters');
}

function test_affiliate_sign_up_widget_prefill()
{
	$v = pg_aff_prefill(array('first_name' => 'Ada', 'business_address_1' => 'Main St 1', 'business_country' => 'TR',
		'business_phone' => '123', 'company' => 'Ada Ltd', 'website' => ''));
	pg_assert_same('Ada', $v['first_name'], 'the contact\'s name');
	pg_assert_same('Main St 1', $v['address_1'], 'the business address');
	pg_assert_same('TR', $v['country'], 'the business country');
	pg_assert_same('Ada Ltd', $v['affiliate_name'], 'the company as the affiliate name');
	pg_assert_same('', $v['affiliate_website'], 'an empty website opens empty: the box is a URL box');
	pg_assert_same('', $v['affiliate_code'], 'the code is the visitor\'s to choose');
	$approved = pg_aff_prefill(array('affiliate_code' => 'ADA01', 'affiliate_approved' => '1'));
	pg_assert_same('ADA01', $approved['affiliate_code'], 'an approved affiliate opens with the code it has');
	$pending = pg_aff_prefill(array('affiliate_code' => 'ADA01', 'affiliate_approved' => '0'));
	pg_assert_same('ADA01', $pending['affiliate_code'], 'a waiting applicant opens with the code that was sent');
	$blank = pg_aff_prefill(null);
	pg_assert_same('', $blank['email_address'], 'no contact, blank fields');
	pg_assert_same(14, count($blank), 'every control of the form');
}

// The website box is a URL box (type="url"): the browser refuses to send a
// form whose URL box holds a bare "http://", so an applicant without a
// website could not apply. A bare scheme opens empty, a real address stays.
function test_affiliate_sign_up_website_box()
{
	pg_assert_same('', pg_aff_website_box('http://'), 'the classic placeholder');
	pg_assert_same('', pg_aff_website_box(' HTTPS:// '), 'any bare scheme');
	pg_assert_same('', pg_aff_website_box(null), 'none');
	pg_assert_same('https://ada.example', pg_aff_website_box('https://ada.example'), 'a real address');
	pg_assert_same('ada.example', pg_aff_website_box('ada.example'), 'typed without a scheme');
	$widget = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_affiliate_sign_up.php');
	pg_assert_contains("\$values['affiliate_website'] = pg_aff_website_box(\$values['affiliate_website']);", $widget, 'a refused post\'s bare scheme opens empty too');
}

// The form opens with the account of the visitor it is drawn for: found by
// the session's user id (a renamed account's session keeps a stale username
// copy, which found no contact or another account's), nobody's in an e-mail
// body or a Preview as a signed-out visitor, the sample account's in a
// Preview as a signed-in one.
function test_affiliate_sign_up_widget_prefill_viewer()
{
	$widget = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_affiliate_sign_up.php');
	pg_assert_false(strpos($widget, 'sessionusername') !== false, 'no lookup by the session username');
	pg_assert_contains('pg_session_user_id(', $widget, 'the account by the session id');
	pg_assert_contains('_pg_acct_signed_in()', $widget, 'only for a signed-in viewer');
	pg_assert_contains("pg_preview_as_sample_account()['contact']", $widget, 'the Preview\'s sample account');
}

// An approved affiliate who sends the form again (to change the address)
// keeps the code its links, key code and commissions carry; a pending or new
// applicant writes the posted one.
function test_affiliate_sign_up_kept_code()
{
	pg_assert_same('ADA01', pg_aff_kept_code('NEW99', 'ADA01', 1), 'an approved affiliate keeps its code');
	pg_assert_same('ADA01', pg_aff_kept_code('ada01', 'ADA01', '1'), 'the stored spelling stays');
	pg_assert_same('NEW99', pg_aff_kept_code('NEW99', 'ADA01', 0), 'a pending request may choose another');
	pg_assert_same('NEW99', pg_aff_kept_code('NEW99', '', 1), 'an approved contact without a code takes the posted one');
	pg_assert_same('NEW99', pg_aff_kept_code('NEW99', null, null), 'a new contact');
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/affiliate_sign_up_form.php');
	pg_assert_contains('pg_aff_kept_code(', $source, 'the handler writes the kept code');
	$classic = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_affiliate_sign_up_form_screen_content.php');
	pg_assert_contains('pg_aff_kept_code(', $classic, 'the classic screen opens with the kept code');
}

// The second mail of a sign-up: the welcome when the program approves by
// itself, the staff's approval request otherwise; an affiliate approved
// before the form was sent again (a changed address) gets neither.
function test_affiliate_sign_up_second_mail()
{
	pg_assert_same('welcome', pg_aff_sign_up_mail(true, 0), 'automatic approval welcomes a new affiliate');
	pg_assert_same('approval', pg_aff_sign_up_mail(false, null), 'staff approve a new request');
	pg_assert_same('approval', pg_aff_sign_up_mail(false, '0'), 'a pending request asks again');
	pg_assert_same('', pg_aff_sign_up_mail(true, 1), 'no second welcome');
	pg_assert_same('', pg_aff_sign_up_mail(false, '1'), 'no approval request for an approved affiliate');
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/affiliate_sign_up_form.php');
	pg_assert_contains('pg_aff_sign_up_mail(', $source, 'the handler asks it');
}

function test_affiliate_sign_up_widget_flags()
{
	pg_assert_same(array('has_terms' => true, 'no_terms' => false, 'is_signed_in' => true, 'is_signed_out' => false), pg_aff_flags(true), 'a terms page');
	pg_assert_same(array('has_terms' => false, 'no_terms' => true, 'is_signed_in' => true, 'is_signed_out' => false), pg_aff_flags(false), 'none');
	pg_assert_same(array('has_terms' => false, 'no_terms' => true, 'is_signed_in' => false, 'is_signed_out' => true), pg_aff_flags(false, false), 'a signed-out visitor');
}

// A signed-out visitor is asked to sign in before the form is shown, as on a
// page of the classic type: the sign-in link brings them back to this page,
// so nothing they typed is lost at sign-in (#14132).
function test_affiliate_sign_up_widget_signed_out()
{
	pg_assert_same('/login?send_to=%2Fapply%3Fa%3D1', pg_acct_login_url_send_to('/login', '/apply?a=1'), 'back to the page');
	pg_assert_same('/s/registration_entrance.php?x=1&send_to=%2Fapply', pg_acct_login_url_send_to('/s/registration_entrance.php?x=1', '/apply'), 'a query already there');
	pg_assert_same('/login', pg_acct_login_url_send_to('/login', ''), 'no page address');
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_affiliate_sign_up.php');
	pg_assert_contains('_pg_acct_render_signed_out(', $source, 'the signed-out view of the account widgets');
	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_contains("_regionType === 'affiliate_sign_up_form'", $js, 'the sign-in page and message rows');
	pg_assert_contains("customName: _sdT('Affiliate Form'),", $js, 'the starter keeps the form for a signed-in visitor');
}

// A tree designed before the signed-out part: the form goes into a group
// shown to a signed-in visitor and the signed-out part follows it, so a
// signed-out visitor gets the heading, the message and the sign-in link.
function test_affiliate_sign_up_widget_fit_signed_out()
{
	$ctl = function ($tag, $name) {
		return array('type' => 'semantic', 'props' => array('tag' => $tag, '_attrs' => array(array('name' => 'name', 'value' => $name))), 'children' => array());
	};
	$heading = array('type' => 'content', 'props' => array('contentType' => 'heading', 'text' => 'Become an Affiliate'), 'children' => array());
	$field = array('type' => 'semantic', 'props' => array('tag' => 'div'), 'children' => array($ctl('input', 'first_name')));
	$body = array('type' => 'semantic', 'props' => array('tag' => 'div', 'cssClass' => 'card-body'), 'children' => array($heading, $field, $ctl('button', 'submit')));
	$tree = array('type' => 'root', 'props' => array(), 'children' => array(array('type' => 'container', 'props' => array(), 'children' => array($body))));
	$fit = pg_aff_fit_signed_out($tree);
	$kids = $fit['children'][0]['children'][0]['children'];
	pg_assert_same(3, count($kids), 'heading, form, signed-out part');
	pg_assert_same($heading, $kids[0], 'the heading stays for both');
	pg_assert_same('is_signed_in', $kids[1]['props']['_bindings']['eo_visible_if'], 'the form for a signed-in visitor');
	pg_assert_same(array($field, $ctl('button', 'submit')), $kids[1]['children'], 'the form as designed');
	pg_assert_same('is_signed_out', $kids[2]['props']['_bindings']['eo_visible_if'], 'the signed-out part');
	pg_assert_contains('__login_url', json_encode($kids[2]), 'its sign-in link');
	pg_assert_contains('__not_logged_in', json_encode($kids[2]), 'its message');
	pg_assert_same($fit, pg_aff_fit_signed_out($fit), 'a tree with a signed-out part is kept');
	$bare = array('type' => 'root', 'props' => array(), 'children' => array($heading));
	$fit_bare = pg_aff_fit_signed_out($bare);
	pg_assert_same(2, count($fit_bare['children']), 'no submit button: the part goes at the end');
	pg_assert_same('is_signed_out', $fit_bare['children'][1]['props']['_bindings']['eo_visible_if'], 'still shown');
}

function test_affiliate_sign_up_widget_registered()
{
	$labels = pg_sw_type_labels();
	pg_assert_true(isset($labels['affiliate_sign_up_form']), 'panel label');
	$map = pg_sw_page_type_widgets();
	pg_assert_same('affiliate_sign_up_form', $map['affiliate sign up form'], 'stands in for the classic type');
	$designer = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/designer.php');
	pg_assert_contains("_render_system_widget_affiliate_sign_up_form(", $designer, 'dispatched by _expand_system_widgets()');
	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_contains("{ type: 'affiliate_sign_up_form'", $js, 'in SW_TYPES');
	pg_assert_contains("case 'affiliate_sign_up_form': {", $js, 'has a starter tree');
	pg_assert_contains("affiliate_sign_up_form: SW_AFFILIATE_SIGN_UP_TOKEN_GROUPS", $js, 'has a token palette');
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_affiliate_sign_up.php');
	pg_assert_contains("_pg_inject_messages_node(\$tree, 'affiliate_sign_up_form')", $source, 'Messages named after the classic liveform');
}

// A sign-up widget's confirmation message: plain text escaped once, its line
// breaks kept; empty, missing or not text keeps the default sentence.
function test_affiliate_sign_up_widget_confirmation_notice()
{
	$default = 'Thank you. Your affiliate application has been sent.';
	pg_assert_same("We got it &lt;b&gt;<br>\nThanks", pg_member_confirmation_notice(array('confirmation_message' => "  We got it <b>\r\nThanks "), $default));
	pg_assert_same($default, pg_member_confirmation_notice(array('confirmation_message' => '  '), $default), 'blank');
	pg_assert_same($default, pg_member_confirmation_notice(array('confirmation_message' => array('x')), $default), 'not text');
	pg_assert_same($default, pg_member_confirmation_notice(null, $default), 'no widget');
	pg_assert_same(null, pg_member_widget_cfg(array(1), 'registration'), 'an id that is not a number');
	pg_assert_same(null, pg_member_widget_cfg('0', 'registration'), 'no id');
}

// The handlers read the posting widget's message only when the visitor stays
// on the designed page; the affiliate widget names itself in its post.
function test_affiliate_sign_up_widget_confirmation_wiring()
{
	foreach (array('includes/fn/email_confirmation.php' => "\$widget_id, 'registration'", 'affiliate_sign_up_form.php' => "\$_POST['pg_widget_id'] ?? 0, 'affiliate_sign_up_form'") as $file => $widget) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_contains('pg_member_widget_cfg(' . $widget . ')', $source, $file);
		pg_assert_contains('pg_member_confirmation_notice(', $source, $file);
	}
	$activation = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/membership_activation.php');
	pg_assert_contains("pg_member_widget_cfg(\$widget_id, 'membership')", $activation, 'a membership activation');
	pg_assert_contains('pg_membership_activated_notice(', $activation, 'a membership activation');
	pg_assert_contains('pg_member_confirmation_notice(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/membership.php'), 'the activation notice prints the message of the widget');
	$widget = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_affiliate_sign_up.php');
	pg_assert_contains("'pg_widget_id'    => \$widget_id,", $widget, 'the affiliate form names its widget');
	pg_assert_contains("(string)\$lf->get_field_value('screen') === 'confirm'", $widget, 'the confirmation screen');
	pg_assert_contains('_pg_member_drop_all_controls($tree);', $widget, 'the design stays, its controls go');
	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_same(3, substr_count($js, '_swConfirmRow(sid, _cfg, _sdT('), 'the setting on all three widgets');
	pg_assert_contains('data-sw-cfg="confirmation_message" data-sw-cfg-max="2000"', $js, 'a message longer than a label');
	pg_assert_contains("\$confirmed->assign_field_value('screen', 'confirm');", (string) file_get_contents(PG_FUNCTIONS_DIR . '/affiliate_sign_up_form.php'), 'the handler asks for it');
}

// The page whose content becomes the applicant's e-mail is the one the form's
// page row names, never the posted next_page_id: a posted id would mail the
// content of any page, a members-only one included.
function test_affiliate_sign_up_next_page_from_row()
{
	pg_assert_same(42, pg_aff_handler_next_page_id(array('next_page_id' => '42')), 'the row names the next page');
	pg_assert_same(0, pg_aff_handler_next_page_id(array('next_page_id' => '0')), 'the row names none');
	pg_assert_same(0, pg_aff_handler_next_page_id(null), 'no row (legacy screen or not an affiliate page)');
	pg_assert_same(0, pg_aff_handler_next_page_id(array()), 'a row without the column');
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/affiliate_sign_up_form.php');
	pg_assert_contains('pg_aff_handler_next_page_id(', $source, 'the handler reads the next page from the row');
	pg_assert_false(strpos($source, "\$_POST['next_page_id']") !== false, 'the posted next page is not read');
}

// An affiliate known as "Ada Blog" whose company is "Ada Ltd" opened the form
// to change the phone: the name box held the company, and the save renamed
// the affiliate on the Commissions screen. Each name now stays its own.
function test_affiliate_sign_up_name_and_company_stay_apart()
{
	$v = pg_aff_prefill(array('affiliate_name' => 'Ada Blog', 'company' => 'Ada Ltd'));
	pg_assert_same('Ada Blog', $v['affiliate_name'], 'the box opens with the affiliate name');
	pg_assert_same('Ada Ltd', pg_aff_name_box(' ', 'Ada Ltd'), 'the company while there is none');
	pg_assert_same('', pg_aff_name_box(null, null), 'a new contact');

	pg_assert_same('Ada Ltd', pg_aff_company('Ada Blog 2', 'Ada Blog', 'Ada Ltd'), 'a company of another name stays');
	pg_assert_same('Ada Blog 2', pg_aff_company('Ada Blog 2', 'Ada Blog', 'Ada Blog'), 'one that was the affiliate name follows it');
	pg_assert_same('Ada Blog', pg_aff_company('Ada Blog', 'Ada Blog', ''), 'no company yet');
	pg_assert_same('Ada Blog', pg_aff_company('Ada Blog', null, 'Ada Ltd'), 'a first application writes both, as before');

	$classic = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_affiliate_sign_up_form_screen_content.php');
	pg_assert_contains("pg_aff_name_box(\$row['affiliate_name'], \$row['company'])", $classic, 'the classic screen too');
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/affiliate_sign_up_form.php');
	pg_assert_contains('pg_aff_company($liveform->get_field_value(\'affiliate_name\'), $existing_affiliate_name, $existing_company)', $source, 'the handler asks it');
}

function test_affiliate_company_is_shortened_on_purpose()
{
	$long = str_repeat('ş', 49) . ' Blog';

	pg_assert_same(str_repeat('ş', 49), pg_aff_company($long, '', ''), 'contacts.company holds 50 characters');
	pg_assert_same('Ada', pg_aff_company('Ada', $long, str_repeat('ş', 49)), 'the shortened company follows the affiliate name');
	pg_assert_same('Ada Ltd', pg_aff_company($long, $long, 'Ada Ltd'));
}

class _aff_lengths_form
{
	public $errors = array('city' => 'required');
	public $values;
	public function __construct($values) { $this->values = $values; }
	public function get_field_value($name) { return $this->values[$name] ?? ''; }
	public function check_field_error($name) { return isset($this->errors[$name]); }
	public function mark_error($name, $text) { $this->errors[$name] = $text; }
}

function test_affiliate_long_texts_are_refused()
{
	$form = new _aff_lengths_form(array('zip_code' => '01310-100 SP', 'city' => str_repeat('a', 60), 'affiliate_name' => str_repeat('a', 100), 'affiliate_website' => 'http://' . str_repeat('a', 255), 'phone_number' => '5551234'));
	pg_aff_text_lengths($form);

	pg_assert_same(array('city', 'affiliate_website', 'zip_code'), array_keys($form->errors));
	pg_assert_same('required', $form->errors['city'], 'an error the box has stays');
	pg_assert_contains('10', $form->errors['zip_code']);
}

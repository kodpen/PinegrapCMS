<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a flow's e-mail, SMS and WhatsApp boxes writing to the customer
 * of an ERP sales quote: the address the quote's own e-mail starts with and
 * the phone its paper prints, the flow owner's right to open the quote,
 * marketing only for an account with a contact, no other ERP document, and
 * the language of the words the software adds.
 *
 * The functions that read the quote are run as they are written, copied into
 * a namespace whose ERP readers, rights and db_value() answer from the test
 * instead of a database.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_quote_person.php');
require_once(__DIR__ . '/helpers/source_reader.php');

/**
 * Calls one of the boxes' person functions on a run a quote's event started.
 *
 * @param string $function ws_flow_mail_person, ws_step_sms_person or ws_step_whatsapp_person
 * @param array  $world    what differs from a customer who can be written to:
 *                         rights, quote, to, phone, country, contact_id, contact, language
 * @param array  $more     the arguments after the owner and the run
 * @return array
 */
function workspace_flow_quote_person_test_person($function, $world = array(), $more = array())
{
	$space = 'PgFlowQuotePersonTest';

	if (!function_exists($space . '\\erp_quote')) {
		$code = 'namespace ' . $space . ';'
			. ' function world($key) { return $GLOBALS["pg_flow_quote_test"][$key]; }'
			. ' function db_item($sql) { throw new \\Exception("The account is read a second time: " . $sql); }'
			. ' function db_value($sql) { return world("contact"); }'
			. ' function ws_person_ask_again($id) { $GLOBALS["pg_flow_quote_test"]["asked"][] = "anew " . $id; }'
			. ' function ws_change_viewer_for_id($id) { $GLOBALS["pg_flow_quote_test"]["asked"][] = $id; return world("rights"); }'
			. ' function ws_step_record_get_read($owner, $kind, $id) { throw new \\Exception("The quote is not read as another record."); }'
			. ' function ws_flow_run_context($run) { return array("event" => "erp.quote.accepted", "event_payload" => array("id" => 31)); }'
			. ' function erp_quote($id) { return ($id === 31) ? world("quote") : null; }'
			. ' function erp_quote_mail_defaults($quote) { return array("to" => world("to"), "subject" => "", "message" => ""); }'
			. ' function erp_quote_document_source($quote) { return array("invoice" => array("live_phone" => world("phone"), "live_country_code" => world("country"))); }'
			. ' function erp_account($id) { return ($id === 8) ? array("id" => 8, "contact_id" => world("contact_id")) : null; }'
			. ' function pg_contact_of_account($id) { return (($id === 8) && world("theirs")) ? world("contact_id") : 0; }'
			. ' function erp_account_language($id) { return ($id === 8) ? world("language") : ""; }';

		foreach (array('ws_flow_quote_person', 'ws_flow_quote_marketing_line', 'ws_flow_mail_person', 'ws_step_sms_person', 'ws_step_whatsapp_person') as $name) {
			$code .= "\n" . pg_test_function_source($name);
		}

		eval($code);
	}

	$GLOBALS['pg_flow_quote_test'] = $world + array(
		'asked'      => array(),
		'rights'     => array('id' => 1, 'erp' => true),
		'quote'      => array('id' => 31, 'account_id' => 8),
		'to'         => 'buyer@example.com',
		'phone'      => '0532 111 22 33',
		'country'    => 'TR',
		'contact_id' => 5,
		'theirs'     => true,
		'contact'    => 5,
		'language'   => '',
	);

	return call_user_func_array($space . '\\' . $function, array_merge(array(array('id' => 7, 'erp' => true), array()), $more));
}

function test_workspace_flow_quote_person_is_the_record_of_a_quotes_event()
{
	foreach (array('accepted', 'rejected', 'change_requested') as $what) {
		pg_assert_same(array('erp_quote', 31), ws_flow_mail_person_source('', 0, array('event' => 'erp.quote.' . $what, 'event_payload' => array('id' => 31))), $what);
	}

	pg_assert_same(array('', 0), ws_flow_mail_person_source('', 0, array('event' => 'erp.quote.accepted', 'event_payload' => array())), 'an event that names no quote');
}

function test_workspace_flow_quote_person_no_other_erp_document_has_one()
{
	foreach (array('erp.invoice.created', 'erp.invoice.paid', 'erp.receipt.created', 'erp.edoc.received', 'erp.purchase_order.created', 'erp.waybill.created') as $event) {
		pg_assert_same(array('', 0), ws_flow_mail_person_source('', 0, array('event' => $event, 'event_payload' => array('id' => 31))), $event);
	}
}

function test_workspace_flow_quote_person_address_is_the_quotes_own_mails()
{
	pg_assert_same(array('email' => 'buyer@example.com', 'contact_id' => 5, 'error' => '', 'language' => ''), workspace_flow_quote_person_test_person('ws_flow_mail_person'));

	// The screen's e-mail card, its API route and the box ask one function.
	pg_assert_contains("erp_quote_mail_defaults(\$quote)['to']", pg_test_function_source('ws_flow_quote_person'));
	pg_assert_contains('erp_quote_mail_defaults(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_erp_quote.php'));
}

// Whose the account is, is asked of the account: its day alone would leave out
// the contact staff linked to an older one.
function test_workspace_flow_quote_person_contact_is_the_accounts()
{
	pg_assert_same(5, workspace_flow_quote_person_test_person('ws_flow_mail_person')['contact_id']);
	pg_assert_same(0, workspace_flow_quote_person_test_person('ws_flow_mail_person', array('theirs' => false))['contact_id'], 'an account that is not the contact\'s');
	pg_assert_contains('pg_contact_of_account(', pg_test_function_source('ws_flow_quote_person'));
}

function test_workspace_flow_quote_person_phone_is_the_quotes_own()
{
	pg_assert_same(array('number' => '905321112233', 'error' => '', 'language' => ''), workspace_flow_quote_person_test_person('ws_step_sms_person'));
	pg_assert_same('4915123456789', workspace_flow_quote_person_test_person('ws_step_sms_person', array('phone' => '01512 3456789', 'country' => 'DE'))['number'], 'read by the account\'s country');

	$whatsapp = workspace_flow_quote_person_test_person('ws_step_whatsapp_person', array(), array(true));

	pg_assert_same(array('905321112233', 'buyer@example.com', ''), array($whatsapp['number'], $whatsapp['email'], $whatsapp['error']));
}

function test_workspace_flow_quote_person_without_an_address_or_a_phone_gets_nothing()
{
	$mail = workspace_flow_quote_person_test_person('ws_flow_mail_person', array('to' => ''));

	pg_assert_same(array('', lang('The person of the record the run is about has no e-mail address.')), array($mail['email'], $mail['error']));

	$sms = workspace_flow_quote_person_test_person('ws_step_sms_person', array('phone' => ''));

	pg_assert_same(array('', lang('The person of the record the run is about has no mobile number an SMS can be sent to.')), array($sms['number'], $sms['error']));

	$whatsapp = workspace_flow_quote_person_test_person('ws_step_whatsapp_person', array('phone' => '', 'to' => ''), array(true));

	pg_assert_same(array('', ''), array($whatsapp['number'], $whatsapp['email']));
	pg_assert_true(ws_step_whatsapp_nothing_goes($whatsapp, true), 'neither a number nor an address: the box ends');
}

// The right is the quote screen's: asked of the account as it is now, at each
// call, whatever the run was handed; a missing answer is a refusal.
function test_workspace_flow_quote_person_needs_an_owner_who_may_open_the_quote()
{
	$mail_line = lang('The flow\'s owner may not read the record the run is about, so no e-mail was sent.');
	$sms_line = lang('The flow\'s owner may not read the record the run is about, so no SMS was sent.');
	$whatsapp_line = lang('The flow\'s owner may not read the record the run is about, so no WhatsApp message was sent.');

	$closed = array(
		'may not open the ERP' => array('rights' => array('id' => 7, 'erp' => false)),
		'no answer'            => array('rights' => array('id' => 7)),
		'no rights at all'     => array('rights' => array()),
		'the account is gone'  => array('rights' => null),
		'the quote is gone'    => array('quote' => null),
	);

	foreach ($closed as $what => $world) {
		$mail = workspace_flow_quote_person_test_person('ws_flow_mail_person', $world);
		pg_assert_same(array('', 0, $mail_line), array($mail['email'], $mail['contact_id'], $mail['error']), $what);
		pg_assert_same(array('anew 7', 7), $GLOBALS['pg_flow_quote_test']['asked'], 'the owner\'s account is asked now');

		pg_assert_same(array('number' => '', 'error' => $sms_line), workspace_flow_quote_person_test_person('ws_step_sms_person', $world), $what);

		$whatsapp = workspace_flow_quote_person_test_person('ws_step_whatsapp_person', $world, array(true));
		pg_assert_same(array('', '', $whatsapp_line), array($whatsapp['number'], $whatsapp['email'], $whatsapp['error']), $what);
		pg_assert_true(ws_step_whatsapp_nothing_goes($whatsapp, true), $what);
	}

	$reader = workspace_flow_quote_person_test_person('ws_flow_mail_person', array('rights' => array('id' => 7, 'erp' => true, 'erp_readonly' => true)));

	pg_assert_same('buyer@example.com', $reader['email'], 'an accountant who only reads opens the quote');

	// The answer the box asks for is one the real account carries.
	pg_assert_contains('return ws_change_viewer_from_row($row);', pg_test_function_source('ws_change_viewer_for_id'));
	pg_assert_contains('return ws_viewer(array(', pg_test_function_source('ws_change_viewer_from_row'));
	pg_assert_true(array_key_exists('erp', ws_viewer_rights(array('id' => 7, 'role' => 3, 'member' => true), array())), 'the ERP right is among an account\'s');
	pg_assert_false(ws_viewer_rights(array('id' => 7, 'role' => 3, 'member' => true), array('manage_erp' => '0'))['erp'], 'and is not there without the grant');

	foreach (array('function_exists', 'is_callable', 'defined(') as $guard) {
		pg_assert_false(strpos(pg_test_function_source('ws_flow_quote_person'), $guard), 'no guard decides the right: ' . $guard);
	}
}

function test_workspace_flow_quote_person_marketing_needs_the_accounts_contact()
{
	$line = ws_flow_quote_marketing_line();

	foreach (array(array('contact_id' => 0), array('contact' => null), array('contact_id' => 5, 'contact' => '0')) as $world) {
		pg_assert_same('buyer@example.com', workspace_flow_quote_person_test_person('ws_flow_mail_person', $world)['email'], 'information goes');
		$mail = workspace_flow_quote_person_test_person('ws_flow_mail_person', $world, array(true));
		pg_assert_same(array('', $line), array($mail['email'], $mail['error']), 'marketing does not');

		pg_assert_same('905321112233', workspace_flow_quote_person_test_person('ws_step_sms_person', $world)['number']);
		pg_assert_same(array('number' => '', 'error' => $line), workspace_flow_quote_person_test_person('ws_step_sms_person', $world, array(true)));

		$whatsapp = workspace_flow_quote_person_test_person('ws_step_whatsapp_person', $world, array(true, true));
		pg_assert_same(array('', '', $line), array($whatsapp['number'], $whatsapp['email'], $whatsapp['error']), 'nor the e-mail in its place');
	}

	// With a contact the consent is asked as for any other record.
	pg_assert_same('buyer@example.com', workspace_flow_quote_person_test_person('ws_flow_mail_person', array(), array(true))['email']);
	pg_assert_same('905321112233', workspace_flow_quote_person_test_person('ws_step_sms_person', array(), array(true))['number']);
}

function test_workspace_flow_quote_person_run_and_try_hand_over_the_purpose()
{
	foreach (array('ws_step_run', 'ws_flow_box_try') as $function) {
		$source = pg_test_function_source($function);

		pg_assert_contains("ws_flow_mail_person(\$owner, \$run, ((\$config['purpose'] ?? '') === 'marketing'))", $source, $function);
		pg_assert_contains("ws_step_sms_person(\$owner, \$run, ((\$config['purpose'] ?? '') === 'marketing'))", $source, $function);
		pg_assert_contains("ws_step_whatsapp_person(\$owner, \$run, !empty(\$config['fallback']), ", $source, $function);
		pg_assert_contains('ws_step_whatsapp_marketing($config)', $source, $function);
		pg_assert_contains('ws_step_whatsapp_nothing_said(', $source, $function . ' says why with the same words');
	}
}

function test_workspace_flow_quote_person_whatsapp_says_why_nothing_goes()
{
	$out = array('number' => '', 'email' => '', 'error' => 'No right.', 'email_error' => 'No right either.');

	pg_assert_same('No right.', ws_step_whatsapp_nothing_said($out, false));
	pg_assert_same('No right. ' . lang('No e-mail could go in its place either.'), ws_step_whatsapp_nothing_said($out, true));
	pg_assert_same(ws_flow_marketplace_buyer_line(), ws_step_whatsapp_nothing_said(array('error' => ws_flow_marketplace_buyer_line()) + $out, true));
}

function test_workspace_flow_quote_person_whatsapp_try_tells_the_consent()
{
	$person = array('number' => '905321112233', 'email' => 'buyer@example.com', 'error' => '', 'email_error' => '');
	$yes = function () {
		return '';
	};
	$no = function () {
		return 'No yes.';
	};
	$not_queued = lang(array('string' => 'The WhatsApp message was not queued: {var:1}', 'vars' => 'No yes.'));
	$in_place = lang('Without a number, or when it cannot be queued, an e-mail goes in its place.');

	pg_assert_same(array('said' => '', 'idle' => false), ws_step_whatsapp_refusal_said($person, true, $yes, $no));
	pg_assert_same(array('said' => $not_queued, 'idle' => true), ws_step_whatsapp_refusal_said($person, false, $no, $yes));
	// The rule looks a contact up by the bare digits, as the queue asks it.
	$asked = array();
	ws_step_whatsapp_refusal_said($person, true, function ($number) use (&$asked) {
		$asked[] = $number;

		return '';
	}, $yes);
	pg_assert_same(array('905321112233'), $asked);
	pg_assert_same(array('said' => $not_queued . ' No yes.', 'idle' => true), ws_step_whatsapp_refusal_said($person, true, $no, $no));
	pg_assert_same(array('said' => $not_queued . ' ' . $in_place, 'idle' => false), ws_step_whatsapp_refusal_said($person, true, $no, $yes));
	pg_assert_same(array('said' => 'No number. No yes.', 'idle' => true), ws_step_whatsapp_refusal_said(array('number' => '', 'error' => 'No number.') + $person, true, $yes, $no));
}

function test_workspace_flow_quote_person_added_words_are_in_the_quotes_language()
{
	pg_assert_same('de', workspace_flow_quote_person_test_person('ws_flow_mail_person', array('language' => 'de'))['language']);
	pg_assert_same('de', workspace_flow_quote_person_test_person('ws_step_whatsapp_person', array('language' => 'de'), array(true))['language']);

	pg_assert_same('de', workspace_flow_quote_person_test_person('ws_step_sms_person', array('language' => 'de'))['language'], 'the line a marketing SMS carries');
	pg_assert_contains('ws_flow_mail_in_language($action, function ()', pg_test_function_source('ws_step_sms_do'));

	$held = function () {
		return pg_tr_held_language();
	};

	pg_assert_same('de', ws_flow_mail_in_language(array('language' => 'de'), $held));
	pg_assert_same(pg_tr_source_language(), ws_flow_mail_in_language(array('language' => ''), $held), 'the site\'s own');
	pg_assert_same(pg_tr_held_language(), ws_flow_mail_in_language(array(), $held), 'another record\'s person: as before');
}

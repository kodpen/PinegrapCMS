<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for answering an e-mail conversation by e-mail
 * (includes/workspace/mail_reply.php) and the parts of email() it uses:
 * the answer's Message-ID, subject, threading headers and text, how a box
 * sends, the threading headers email() lets through and the site's mark.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_parse.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

function test_workspace_mail_reply_message_id()
{
	pg_assert_same('pg.c42.ab12@shop.example.com', ws_mail_reply_message_id(42, 'AB12', 'Shop.Example.com'));
	pg_assert_same('pg.c42.ab@localhost', ws_mail_reply_message_id(42, 'a<b>', ''), 'no host, and nothing that breaks the id');
}

function test_workspace_mail_reply_subject()
{
	pg_assert_same('Re: Order 15 [#T7]', ws_mail_reply_subject('Order 15', 7));
	pg_assert_same('RE: Order 15 [#T7]', ws_mail_reply_subject('RE: Order 15', 7), 'already an answer');
	pg_assert_same('Ynt: Sipariş [#T7]', ws_mail_reply_subject('Ynt: Sipariş', 7), 'a Turkish mail program\'s answer');
	pg_assert_same('Re: Order 15 [#T7]', ws_mail_reply_subject('Re: Order 15 [#T7]', 7), 'the tag is not added twice');
	pg_assert_same('Re: Order [#T7]', ws_mail_reply_subject('Order [#T3]', 7), 'another conversation\'s tag is removed');
	pg_assert_same('Re: Broken mug [#T9]', ws_mail_reply_subject('Re: [#T4] Broken mug', 9), 'a foreign tag in front gives way to ours');
	pg_assert_same(9, ws_mail_subject_tag(ws_mail_reply_subject('Re: [#T4] Broken mug [#T9]', 9)), 'the first tag of an answer is the conversation\'s own');
	pg_assert_same(1, preg_match_all('/\[#T[0-9]+\]/', ws_mail_reply_subject('Order [#T[#T3]4]', 7)), 'a tag nested in another leaves no tag behind');
	pg_assert_same('Re: [#T7]', ws_mail_reply_subject('', 7), 'no subject');
	pg_assert_true(mb_strlen(ws_mail_reply_subject(str_repeat('ş', 300), 7)) <= 255, 'fits the column');
	pg_assert_same(7, ws_mail_subject_tag(ws_mail_reply_subject(str_repeat('ş', 255), 7)), 'a subject as long as the column keeps the tag');
	pg_assert_same(7, ws_mail_subject_tag(ws_mail_reply_subject(str_repeat('a', 247) . ' [#T7]', 7)), 'a full subject that carries the tag keeps it after Re:');
	pg_assert_true(mb_strlen(ws_mail_reply_subject(str_repeat('a', 247) . ' [#T7]', 7)) <= 255, 'and still fits the column');
}

function test_workspace_mail_reply_headers()
{
	pg_assert_same(array('Message-ID' => '<pg.c1.ab@shop.test>'), ws_mail_reply_headers(null, 'pg.c1.ab@shop.test'), 'nothing answered');

	$answered = array('rfc_message_id' => 'm3@client.test', 'reference_ids' => 'm1@client.test pg.c1.x@shop.test');

	pg_assert_same(array(
		'Message-ID'  => '<pg.c1.ab@shop.test>',
		'In-Reply-To' => '<m3@client.test>',
		'References'  => '<m1@client.test> <pg.c1.x@shop.test> <m3@client.test>',
	), ws_mail_reply_headers($answered, 'pg.c1.ab@shop.test'));

	$many = array();

	for ($i = 1; $i <= 30; $i++) {
		$many[] = 'r' . $i . '@client.test';
	}

	$headers = ws_mail_reply_headers(array('rfc_message_id' => 'last@client.test', 'reference_ids' => implode(' ', $many)), 'pg.c1.ab@shop.test');
	$ids = explode(' ', $headers['References']);

	pg_assert_same(WS_MAIL_REPLY_REFERENCES, count($ids), 'the oldest are dropped');
	pg_assert_same('<last@client.test>', end($ids), 'the answered mail is last');

	pg_assert_same(array('Message-ID', 'In-Reply-To', 'References'), array_keys(pg_mail_thread_headers($headers)), 'email() takes them all');
}

function test_workspace_mail_reply_body()
{
	pg_assert_same("Thanks.\n\n-- \nAyşe Yılmaz\nSupport", ws_mail_reply_body("Thanks.\r\n", 'Ayşe Yılmaz', 'Support', null));

	$answered = array('from_name' => 'Can', 'from_email' => 'can@client.test', 'sent_at' => mktime(9, 5, 0, 11, 2, 2026), 'created_at' => 0,
		'body_text' => "Where is my order?\n\nCan");
	$body = ws_mail_reply_body('On its way.', 'Ayşe', 'Support', $answered);

	pg_assert_contains("On its way.\n\n-- \nAyşe\nSupport\n\n", $body);
	pg_assert_contains('02.11.2026 09:05', $body, 'when the mail was written');
	pg_assert_contains('Can <can@client.test>', $body);
	pg_assert_contains("> Where is my order?\n>\n> Can", $body, 'quoted, empty lines without a trailing space');

	$long = ws_mail_reply_body('Ok', '', '', array_merge($answered, array('body_text' => str_repeat("line\n", 100))));

	pg_assert_same(WS_MAIL_REPLY_QUOTE_LINES + 1, substr_count($long, "\n> "), 'the quote is cut, with a mark');
	pg_assert_contains('> …', $long);
	pg_assert_true(strpos($long, '-- ') === false, 'no names, no signature');
}

function test_workspace_mail_answer_body_takes_the_signature()
{
	$answered = array('from_name' => '', 'from_email' => 'can@client.test', 'sent_at' => 0, 'created_at' => mktime(9, 5, 0, 11, 2, 2026),
		'body_text' => 'Where is my order?');
	$plain = array('name' => 'Support', 'settings' => '');
	$signed = array('name' => 'Support', 'settings' => json_encode(array('signature' => "Shop Ltd.\n+90 212 000 00 00")));

	pg_assert_same("On its way.\n\n-- \nAyşe\nSupport", ws_mail_answer_body('On its way.', 'Ayşe', $plain, null), 'the mailbox\'s name without a Signature');
	pg_assert_same("On its way.\n\n-- \nAyşe\nShop Ltd.\n+90 212 000 00 00\n\n" . ws_mail_reply_quote($answered),
		ws_mail_answer_body('On its way.', 'Ayşe', $signed, $answered), 'the Signature, then the quote');
	pg_assert_contains("can@client.test wrote:\n> Where is my order?", ws_mail_reply_quote($answered), 'the address when the sender gave no name');
	pg_assert_same('', ws_mail_reply_quote(array_merge($answered, array('body_text' => " \n"))), 'nothing to quote');
	pg_assert_same('', ws_mail_reply_quote(null));
}

function test_workspace_mail_answer_own_addresses()
{
	pg_assert_true(ws_mail_answer_own('Support@Shop.test', 'support@shop.test', array()), 'its address, any case');
	pg_assert_true(ws_mail_answer_own('support+returns@shop.test', 'support@shop.test', array()), 'a +tag of it');
	pg_assert_true(ws_mail_answer_own('help@shop.test', 'support@shop.test', array('help@shop.test')), 'an address a route answers to');
	pg_assert_false(ws_mail_answer_own('supporter@shop.test', 'support@shop.test', array()), 'another local part');
	pg_assert_false(ws_mail_answer_own('support+x@other.test', 'support@shop.test', array()), 'another domain');
	pg_assert_false(ws_mail_answer_own('sales@shop.test', 'support@shop.test', array()), 'a colleague');
}

function test_workspace_mail_answer_others()
{
	$answered = array('from_email' => 'can@client.test', 'to_list' => 'support@shop.test, Ece@Client.test', 'cc_list' => 'support+orders@shop.test, ece@client.test, help@shop.test, bad');

	pg_assert_same(array('ece@client.test'), ws_mail_answer_others($answered, 'can@client.test', 'support@shop.test', array('help@shop.test')),
		'To and Cc without the customer and the mailbox, each once');
	pg_assert_same(array('can@client.test', 'ece@client.test'), ws_mail_answer_others($answered, 'first@client.test', 'support@shop.test', array('help@shop.test')),
		'a sender who is not the customer is added too');
	pg_assert_same(array(), ws_mail_answer_others(null, 'can@client.test', 'support@shop.test', array()), 'nothing answered');

	$many = array();

	for ($i = 1; $i <= 30; $i++) {
		$many[] = 'p' . $i . '@client.test';
	}

	pg_assert_same(WS_MAIL_SEND_ADDRESSES - 1, count(ws_mail_answer_others(array('from_email' => 'can@client.test', 'to_list' => implode(', ', $many), 'cc_list' => ''),
		'can@client.test', 'support@shop.test', array())), 'as many as fit beside the customer');
}

function test_workspace_mail_reply_route()
{
	$box = array('address' => 'support@shop.test', 'reply_via' => 'box',
		'settings' => json_encode(array('host' => 'imap.shop.test', 'user' => 'support@shop.test', 'secret' => 'sealed:iv', 'smtp_host' => 'smtp.shop.test', 'smtp_port' => 465)));

	pg_assert_same(array('ok' => true, 'error' => '', 'smtp' => array('host' => 'smtp.shop.test', 'port' => 465, 'user' => 'support@shop.test', 'secret' => 'sealed:iv', 'box' => 0)),
		ws_mail_reply_route($box, 'shop.test'), 'the box\'s own server');

	$no_smtp = array_merge($box, array('settings' => json_encode(array('host' => 'imap.shop.test', 'user' => 'u', 'secret' => 's'))));

	pg_assert_same('no_smtp', ws_mail_reply_route($no_smtp, 'shop.test')['error'], 'no sending server');
	pg_assert_same('no_smtp', ws_mail_reply_route(array_merge($box, array('settings' => json_encode(array('smtp_host' => 'smtp.shop.test')))), 'shop.test')['error'], 'no sign-in');

	$site = array_merge($no_smtp, array('reply_via' => 'site'));

	pg_assert_same(array('ok' => true, 'error' => '', 'smtp' => null), ws_mail_reply_route($site, 'Shop.Test'), 'the site\'s settings on its own domain');
	pg_assert_same('domain', ws_mail_reply_route($site, 'other.test')['error'], 'another domain would fail DMARC');
	pg_assert_same('domain', ws_mail_reply_route($site, '')['error']);
	pg_assert_same('connection', ws_mail_reply_route(array_merge($box, array('reply_via' => 'connection')), 'shop.test')['error'], 'a connected account waits for G4');
}

function test_workspace_mail_reply_error_texts()
{
	foreach (array('empty', 'too_long', 'no_access', 'no_box', 'no_customer', 'no_smtp', 'domain', 'connection', 'not_sent') as $error) {
		pg_assert_true(ws_mail_reply_error_text($error) !== '', $error);
	}

	pg_assert_same(ws_mail_reply_error_text('not_sent'), ws_mail_reply_error_text('anything'), 'an unknown reason');
}

function test_workspace_mail_reply_keeps_the_send_limits()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/mail_reply.php');
	$start = strpos($source, 'function ws_mail_reply_check(');
	$check = substr($source, $start, strpos($source, 'function ws_mail_reply_target(') - $start);

	pg_assert_contains("ws_mail_send_limits(array((string) \$target['conversation']['customer_email'])", $check, 'the bounce list holds the customer');
	pg_assert_contains("ws_mail_send_last_hour((int) \$viewer['id'], time())", $check, 'the hourly limit counts the writer');

	pg_assert_same(array('status' => 429, 'code' => 'rate_limited', 'field' => null), ws_api_mail_reply_refusal('hourly'));
	pg_assert_same(array('status' => 422, 'code' => 'validation_failed', 'field' => null), ws_api_mail_reply_refusal('blocked'));

	pg_assert_same(ws_mail_send_error_text('hourly'), ws_mail_reply_error_text('hourly'), 'the words of a new mail');
	pg_assert_same(ws_mail_send_error_text('blocked', 'a@shop.test'), ws_mail_reply_error_text('blocked', 'a@shop.test'), 'the address named');
}

function test_mail_thread_headers_lets_only_threading_ids_through()
{
	pg_assert_same(array('Message-ID' => '<a@b.test>', 'In-Reply-To' => '<c@d.test>', 'References' => '<e@f.test> <c@d.test>'),
		pg_mail_thread_headers(array('message-id' => '<a@b.test>', 'In-Reply-To' => ' <c@d.test> ', 'References' => "<e@f.test>\n <c@d.test>")));

	pg_assert_same(array(), pg_mail_thread_headers(array('Bcc' => '<a@b.test>', 'X-Other' => 'x')), 'no other header');
	pg_assert_same(array(), pg_mail_thread_headers(array('In-Reply-To' => "<a@b.test>\r\nBcc: x@y.test")), 'no header smuggled in');
	pg_assert_same(array(), pg_mail_thread_headers(array('Message-ID' => '<a@b.test> <c@d.test>')), 'one id for a Message-ID');
	pg_assert_same(array(), pg_mail_thread_headers(array('Message-ID' => 'a@b.test')), 'brackets required');
	pg_assert_same(array(), pg_mail_thread_headers(array('References' => array('<a@b.test>'))), 'text only');
	pg_assert_same(array(), pg_mail_thread_headers('nonsense'));
}

function test_mail_site_mark()
{
	pg_assert_same(1, preg_match('/^[0-9a-f]{16}$/', pg_mail_site_mark()), 'sixteen hex characters');
	pg_assert_same(pg_mail_site_mark(), pg_mail_site_mark(), 'the same on every mail');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/mail.php');

	pg_assert_contains("\$mail->addCustomHeader('X-Pinegrap-Mail', pg_mail_site_mark());", $source, 'every mail carries it');
	pg_assert_same(strtolower('X-Pinegrap-Mail'), WS_MAIL_LOOP_HEADER, 'the header the loop gate reads');
}

function test_workspace_mail_reply_offer()
{
	$item = array('conversation' => array('id' => 3, 'message_id' => 100));

	pg_assert_same(3, ws_mail_reply_offer(array('id' => 100), $item, true), 'the card');
	pg_assert_same(0, ws_mail_reply_offer(array('id' => 101), $item, true), 'not an answer under it');
	pg_assert_same(0, ws_mail_reply_offer(array('id' => 100), $item, false), 'a reader who cannot write');
	pg_assert_same(0, ws_mail_reply_offer(array('id' => 100), array('conversation' => null), true), 'no conversation');
	pg_assert_same(0, ws_mail_reply_offer(array('id' => 100), null, true), 'the mail gone');
}

function test_workspace_mail_reply_reaches_the_screen()
{
	$messages = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/messages.php');
	$actions = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php');
	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');
	$script = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_mail.js');

	pg_assert_contains("'mail_reply'  => (\$mail && !\$deleted && function_exists('ws_mail_reply_offer') && !(function_exists('ws_mail_item_is_phone')", $messages, 'the payload offers it, not on a WhatsApp card');
	pg_assert_contains("case 'ws_mail_reply':", $actions, 'the action');
	pg_assert_contains('$result = ws_mail_send($viewer, array(\'conversation_id\' => $conversation_id,', $actions, 'checked and sent by the server, through the queue');
	pg_assert_contains('window.PGWsMail.node(message, self, featureHelpers(), mailCard)', $screen, 'drawn as the card\'s foot');
	pg_assert_contains('(message.mail_reply || message.mail_resend || message.whatsapp_reply || message.sms_reply) && window.PGWsMail', $screen, 'and under an answer that could not leave, and under a WhatsApp card');
	pg_assert_contains("h.api('ws_mail_reply_form', { conversation_id: message.mail_reply })", $script, 'whom it goes to, asked first');
	pg_assert_contains("var post = { conversation_id: conversation, cc: cc.field.value, bcc: bcc.field.value, text: body.value() };", $script);
	pg_assert_contains("post.format = 'markup';", $script, 'the writing box\'s text is sent as its markup');
	pg_assert_contains("formPost(h, 'ws_mail_reply', post, files)", $script);
	pg_assert_contains("'ws_mail_reply_form',", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/panel/actions.php'), 'the panel knows the action');
	pg_assert_contains("} else if (keep) {\n                    pane.querySelector('h2').focus({ preventScroll: true });", str_replace("\r\n", "\n", $script), 'a redrawn pane keeps the keyboard in it after the answer');
	pg_assert_true(in_array('assets/js/workspace_mail.js', pg_js_bundles()['assets/js/workspace.min.js'], true), 'in the bundle');

	foreach (array_keys(ws_mail_js_strings()) as $key) {
		pg_assert_contains("'" . $key . "'", $script, $key . ' is used');
	}
}

function test_workspace_mail_reply_blocked()
{
	$box = array('enabled' => 1, 'address' => 'support@shop.test', 'reply_via' => 'box',
		'settings' => json_encode(array('user' => 'support@shop.test', 'secret' => 'sealed:iv', 'smtp_host' => 'smtp.shop.test')));

	pg_assert_same('', ws_mail_reply_blocked($box, 'can@client.test', 'shop.test'), 'a box that sends');
	pg_assert_same('no_box', ws_mail_reply_blocked(null, 'can@client.test', 'shop.test'), 'the box deleted');
	pg_assert_same('no_box', ws_mail_reply_blocked(array_merge($box, array('enabled' => 0)), 'can@client.test', 'shop.test'), 'the box switched off');
	pg_assert_same('no_customer', ws_mail_reply_blocked($box, 'no address', 'shop.test'), 'nobody to answer');
	pg_assert_same('no_smtp', ws_mail_reply_blocked(array_merge($box, array('settings' => json_encode(array('user' => 'u', 'secret' => 's')))), 'can@client.test', 'shop.test'),
		'read from .eml files only, no sending server');
	pg_assert_same('domain', ws_mail_reply_blocked(array_merge($box, array('reply_via' => 'site')), 'can@client.test', 'other.test'), 'the route\'s own reason');

	// The click-time check and the offer read the same test.
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/mail_reply.php');
	$start = strpos($source, 'function ws_mail_reply_target(');

	pg_assert_contains('ws_mail_reply_blocked($box, (string) $conversation[\'customer_email\'], ws_mail_reply_site_domain())', substr($source, $start, 1500), 'the answer\'s check');
}

function test_workspace_mail_reply_off_is_offered_disabled()
{
	pg_assert_same('', ws_mail_reply_off(array('enabled' => 1, 'address' => 'a@shop.test', 'reply_via' => 'site', 'settings' => '{}'), 'can@client.test', 'shop.test'));
	pg_assert_same(ws_mail_reply_error_text('no_box'), ws_mail_reply_off(null, 'can@client.test', 'shop.test'), 'the reason the answer would be refused with');

	$pane = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/mail_pane.php');
	$map = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/mail.php');
	$messages = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/messages.php');
	$script = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_mail.js');

	pg_assert_contains("'reply_off'  => (\$pane['can_post'] && (\$phone['phone'] === '')) ? ws_mail_reply_off(\$box, (string) \$conversation['customer_email'], ws_mail_reply_site_domain()) : '',", $pane, 'the pane');
	pg_assert_contains("\$items[\$id]['reply_off'] = \$conversation ? ws_mail_reply_off(", $map, 'the card\'s mail');
	pg_assert_contains("'mail_reply_off' =>", $messages, 'the card');
	pg_assert_contains('replyButton(', $script, 'drawn by one function in both places');
	pg_assert_contains("button.disabled = true;", $script, 'disabled, not hidden');
	pg_assert_contains("button.setAttribute('aria-describedby', note.id);", $script, 'the reason printed and tied to the button');
}

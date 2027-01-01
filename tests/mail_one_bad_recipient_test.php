<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * One address of several that nothing can be sent to, or that the mail server
 * refuses: the others get the message, once.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once __DIR__ . '/helpers/source_reader.php';
require_once PG_FUNCTIONS_DIR . '/includes/mail/message.php';

// A message whose server answers RCPT as $answers says (250 when unnamed) and
// keeps who DATA went out to in $server->sent.
function _mail_partly_message(array $answers)
{
	require_once PG_FUNCTIONS_DIR . '/includes/mail/recipients.php';
	require_once PG_FUNCTIONS_DIR . '/includes/mail/smtp.php';

	$server = new class($answers) extends PgMailSmtp {
		public $answers;
		public $sent = array();
		private $asked = array();

		public function __construct($answers) { $this->answers = $answers; }
		public function connect($host, $port = null, $timeout = 30, $options = array()) { return true; }
		public function connected() { return true; }
		public function hello($host = '') { return true; }
		public function quit($close_on_error = true) { return true; }
		public function close() {}
		public function getServerExt($name) { return null; }
		public function mail($from) { $this->asked = array(); return true; }
		public function data($body) { $this->sent[] = $this->asked; return true; }

		protected function sendCommand($command, $string, $expect)
		{
			preg_match('/<([^>]+)>/', $string, $match);
			$code = $this->answers[$match[1]] ?? 250;

			if ($code !== 250) {
				$this->setError($command . ' command failed', 'No such user', (string) $code);

				return false;
			}

			$this->asked[] = $match[1];

			return true;
		}
	};

	$mail = new PgMailMessage(true);
	$mail->isSMTP();
	$mail->setSMTPInstance($server);
	$mail->setFrom('shop@example.com');
	$mail->Subject = 'Order';
	$mail->Body = 'Thank you.';

	return array($mail, $server);
}

// The copy to the shop is refused: the buyer has the message, so it is sent.
function test_mail_refused_copy_is_a_sent_message()
{
	list($mail, $server) = _mail_partly_message(array('gone@example.com' => 550));
	$mail->addAddress('buyer@example.com');
	$mail->addBCC('gone@example.com');

	pg_assert_true($mail->send());
	pg_assert_same(array(array('buyer@example.com')), $server->sent);
	pg_assert_same(array('gone@example.com' => array('code' => 550, 'reason' => '550 No such user')), $mail->refusedRecipients());
}

// The buyer is refused while the shop's copy went: still a failure, and the
// next attempt passes the shop by.
function test_mail_refused_buyer_is_tried_again_without_the_copy()
{
	list($mail, $server) = _mail_partly_message(array('buyer@example.com' => 451));
	$mail->addAddress('buyer@example.com');
	$mail->addBCC('shop@example.com');

	$failed = false;

	try {
		$mail->send();
	} catch (\PHPMailer\PHPMailer\Exception $e) {
		$failed = true;
	}

	pg_assert_true($failed);
	pg_assert_same(array('shop@example.com'), $mail->takenRecipients());

	$again = pg_mail_with_delivered(array('to' => 'buyer@example.com'), $mail->takenRecipients());
	pg_assert_same(array('shop@example.com'), $again['delivered']);

	$server->answers = array();
	$mail->passBy($again['delivered']);
	pg_assert_true($mail->send());
	pg_assert_same(array('buyer@example.com'), $server->sent[1]);
	pg_assert_true(isset($mail->getAllRecipientAddresses()['shop@example.com']));
}

// An address no message can go to is left out; a blank one says nothing.
function test_mail_unsendable_address_is_left_out()
{
	list($mail, $server) = _mail_partly_message(array());
	$left_out = array();

	pg_assert_same(null, pg_mail_add_people($mail, 'addAddress', array('', 'not an address', 'ok@example.com'), '', $left_out));
	pg_mail_add_people($mail, 'addBCC', 'shop@@example.com', '', $left_out);
	pg_mail_add_people($mail, 'addReplyTo', 'nobody', '', $left_out);

	pg_assert_true($mail->send());
	pg_assert_same(array(array('ok@example.com')), $server->sent);
	pg_assert_same(array('not an address', 'shop@@example.com', 'nobody'), array_keys($left_out));
	pg_assert_same('', $mail->ErrorInfo);
}

// With no usable main recipient the message fails, with the reason.
function test_mail_only_address_unsendable_still_fails()
{
	list($mail) = _mail_partly_message(array());
	$left_out = array();

	pg_assert_true(pg_mail_add_people($mail, 'addAddress', 'not an address', '', $left_out) instanceof \Exception);
	pg_assert_true($mail->ErrorInfo !== '');
}

// Only a refusal that may pass leaves a message for the rest, and it passes by
// everybody who has it or was refused for good.
function test_mail_for_the_rest_of_the_recipients()
{
	_mail_partly_message(array());
	$sent = array('to' => 'a@example.com', 'bcc' => 'b@example.com', 'outcome_ref' => '7', 'on_outcome' => 'x', 'subject' => 'S');

	pg_assert_same(null, pg_mail_for_the_rest($sent, array('a@example.com'), array('b@example.com' => array('code' => 550, 'reason' => ''))));

	$rest = pg_mail_for_the_rest($sent, array('a@example.com'), array(
		'b@example.com' => array('code' => 451, 'reason' => ''),
		'c@example.com' => array('code' => 550, 'reason' => ''),
	));

	pg_assert_same(array('a@example.com', 'c@example.com'), $rest['delivered']);
	pg_assert_false(isset($rest['outcome_ref']) || isset($rest['on_outcome']));
	pg_assert_same('S', $rest['subject']);
}

// A sending service is handed the message before PHPMailer writes it, and by
// then an address with letters beyond ASCII in its domain is among the
// recipients, in the spelling that is sent to.
function test_mail_address_in_letters_reaches_a_sending_service()
{
	require_once PG_FUNCTIONS_DIR . '/includes/fn/mail_transport.php';

	list($mail) = _mail_partly_message(array());
	$left_out = array();

	pg_mail_add_people($mail, 'addAddress', array('ok@example.com', 'ali@çiçek.example'), '', $left_out);
	pg_mail_add_people($mail, 'addBCC', 'shop@çiçek.example', '', $left_out);
	pg_mail_add_people($mail, 'addReplyTo', 'reply@çiçek.example', '', $left_out);

	$message = pg_mail_transport_message($mail, 'system');

	pg_assert_same(array('ok@example.com', 'ali@xn--iek-1lab.example'), array_column($message['to'], 0));
	pg_assert_same(array('shop@xn--iek-1lab.example'), array_column($message['bcc'], 0));
	pg_assert_same(array('reply@xn--iek-1lab.example'), array_column($message['reply_to'], 0));
	pg_assert_same(array(), $left_out);
}

// A domain in letters that is no domain is left out as any other address
// nothing can be sent to: it does not stop the message.
function test_mail_malformed_domain_in_letters_is_left_out()
{
	list($mail, $server) = _mail_partly_message(array());
	$left_out = array();

	pg_assert_same(null, pg_mail_add_people($mail, 'addAddress', array('ali@çiçek..example', 'ok@example.com'), '', $left_out));
	// İ would name another domain than the one that was meant.
	pg_mail_add_people($mail, 'addBCC', array('ali@ÇİÇEK.example', 'ali@çi çek.example'), '', $left_out);

	pg_assert_true($mail->send());
	pg_assert_same(array(array('ok@example.com')), $server->sent);
	pg_assert_same(array('ali@çiçek..example', 'ali@ÇİÇEK.example', 'ali@çi çek.example'), array_keys($left_out));

	list($alone) = _mail_partly_message(array());
	pg_assert_true(pg_mail_add_people($alone, 'addAddress', 'ali@çiçek..example', '', $left_out) instanceof \Exception);
}

// One mailbox written in both spellings gets one message.
function test_mail_same_address_in_two_spellings_is_sent_once()
{
	list($mail, $server) = _mail_partly_message(array());
	$left_out = array();

	pg_mail_add_people($mail, 'addAddress', array('ali@çiçek.example', 'Ali@xn--iek-1lab.example'), '', $left_out);
	pg_mail_add_people($mail, 'addBCC', ' ali@Çiçek.example ', '', $left_out);

	pg_assert_true($mail->send());
	pg_assert_same(array(array('ali@xn--iek-1lab.example')), $server->sent);
	pg_assert_same(array(), $left_out);
}

// Who still waits for a message, whatever the spelling of those who have it.
function test_mail_still_waiting()
{
	require_once PG_FUNCTIONS_DIR . '/includes/mail/recipients.php';

	$message = array('to' => 'Buyer@example.com', 'cc' => array('ali@çiçek.example', ''), 'bcc' => 'shop@example.com');

	pg_assert_same(array('Buyer@example.com', 'ali@çiçek.example', 'shop@example.com'), pg_mail_still_waiting($message));
	pg_assert_same(array('shop@example.com'), pg_mail_still_waiting($message + array('delivered' => array('buyer@example.com', 'ali@xn--iek-1lab.example'))));
	pg_assert_same(array(), pg_mail_still_waiting(array('to' => 'a@example.com', 'delivered' => array('a@example.com'))));
}

// Staff read that the shop's copy was given up, not the mail of the buyer,
// who has it; and the row names whom it waits for.
function test_mail_given_up_names_who_did_not_get_it()
{
	require_once PG_FUNCTIONS_DIR . '/includes/fn/mail_queue.php';

	$message = array('to' => 'buyer@example.com', 'bcc' => 'shop@example.com');

	pg_assert_same('buyer@example.com', pg_mail_missed_by('buyer@example.com', $message));
	pg_assert_same('shop@example.com', pg_mail_missed_by('buyer@example.com', $message + array('delivered' => array('buyer@example.com'))));
	pg_assert_same('buyer@example.com', pg_mail_missed_by('buyer@example.com', false));

	pg_assert_same('b@example.com: 451 Later; c@example.com: 0', pg_mail_refused_for_now(array(
		'a@example.com' => array('code' => 550, 'reason' => '550 No such user'),
		'b@example.com' => array('code' => 451, 'reason' => '451 Later'),
		'c@example.com' => array('code' => 0, 'reason' => '0'),
	)));

	$run = pg_test_function_source('pg_mail_queue_run');
	pg_assert_same(2, substr_count($run, "'recipient' => pg_mail_missed_by("));
}

// The buyer has the message and is blocked before the copy that was refused
// for now is tried again: the copy still goes. With nobody left it stops.
function test_mail_blocked_recipient_who_has_it_stops_nobody_else()
{
	require_once PG_FUNCTIONS_DIR . '/includes/fn/mail_queue.php';
	require_once PG_FUNCTIONS_DIR . '/includes/fn/mail_bounces.php';

	$blocks = function ($addresses) {
		return function (array $asked) use ($addresses) {
			return array_fill_keys(array_intersect($asked, $addresses), true);
		};
	};
	$rest = array('to' => 'buyer@example.com', 'bcc' => 'shop@example.com', 'delivered' => array('buyer@example.com'));

	pg_assert_same('buyer@example.com', pg_mail_queue_gate($rest, $blocks(array('buyer@example.com'))));

	// Not sent yet: To decides, as before.
	unset($rest['delivered']);
	pg_assert_same(null, pg_mail_queue_gate($rest, $blocks(array('buyer@example.com'))));
	pg_assert_same('buyer@example.com', pg_mail_queue_gate($rest, $blocks(array('shop@example.com'))));

	$two = array('to' => array('a@example.com', 'b@example.com'));
	pg_assert_same(array('b@example.com'), pg_mail_queue_gate($two, $blocks(array('a@example.com'))));
	pg_assert_same(null, pg_mail_queue_gate($two, $blocks(array('a@example.com', 'b@example.com'))));

	// The one who waited is blocked, the other has it: nothing to send.
	pg_assert_same(null, pg_mail_queue_gate($two + array('delivered' => array('b@example.com')), $blocks(array('a@example.com'))));
}

// A reply address nothing can be sent to is no recipient who was missed.
function test_mail_bad_reply_address_is_told_as_one()
{
	pg_assert_contains("pg_mail_add_people(\$mail, 'addReplyTo', \$header_reply_to, '', \$no_reply);", pg_test_function_source('email'));

	$lines = pg_mail_left_out_lines('Order', array('gone@example.com' => '550 No such user'), array('nobody' => 'Invalid address'));

	pg_assert_same(2, count($lines));
	pg_assert_contains('gone@example.com', $lines[0]);
	pg_assert_same(pg_log_lang(array(
		'string' => 'The e-mail "{var:1}" was sent without the reply address {var:2}: {var:3}',
		'vars'   => array('Order', 'nobody', 'Invalid address'),
	)), $lines[1]);
}

// Communication › Sends shows a message left for the rest beside those it is
// for, not beside the buyer, who has it.
function test_mail_sends_list_names_who_a_row_is_for()
{
	require_once PG_FUNCTIONS_DIR . '/includes/fn/mail_queue.php';
	require_once PG_FUNCTIONS_DIR . '/includes/fn/mail_queue_list.php';
	require_once PG_FUNCTIONS_DIR . '/includes/fn/messages_sends.php';

	$message = array('to' => 'buyer@example.com', 'bcc' => 'shop@example.com');

	pg_assert_same(array(7 => 'shop@example.com'), pg_mail_queue_missed_of(array(
		array('id' => '7', 'properties' => json_encode($message + array('delivered' => array('buyer@example.com')))),
		array('id' => '8', 'properties' => json_encode($message)),
		array('id' => '9', 'properties' => 'no JSON'),
	)));
	pg_assert_same(array(), pg_mail_queue_missed(array()));
	pg_assert_contains('pg_mail_queue_missed(', pg_test_function_source('pg_messages_sends_list_source'));
}

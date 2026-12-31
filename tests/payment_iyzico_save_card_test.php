<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the card iyzico keeps for an order that charges nothing today
 * (save_card, includes/payments/iyzico.php). iyzico is the stand-in HTTP
 * client of tests/payment_iyzico_test.php, with its fixtures; the customer's
 * card user key comes from a given function, so no database is reached.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/payments/iyzico.php');
// The stand-in client and the fixtures.
require_once(__DIR__ . '/payment_iyzico_test.php');

/* ---------------------------------------------------------------------------
   Fixtures
   --------------------------------------------------------------------------- */

function payment_iyzico_save_card_test_run($known = '', $payment = array(), $order = array())
{
	$asked = function ($user_id) use ($known) {
		return ($user_id === 7) ? $known : '';
	};

	return pg_payment_answer('save_card', pg_payment_iyzico_save_card_with(
		array_merge(payment_iyzico_test_order(), array('user_id' => '7'), $order),
		payment_iyzico_test_payment($payment),
		payment_iyzico_test_settings(),
		$asked));
}

function payment_iyzico_save_card_test_stored($changes = array())
{
	return payment_iyzico_test_success(array_merge(array(
		'email' => 'ayse@example.com', 'cardUserKey' => 'ukey-9', 'cardToken' => 'ctok-9', 'binNumber' => '55287900', 'lastFourDigits' => '0008',
	), $changes));
}

// Answers the posts to /cardstorage/card one after the other.
function payment_iyzico_save_card_test_in_turn($answers)
{
	$http = new class extends PaymentIyzicoTestHttp {
		public $turns = array();

		public function post($url, $header, $content)
		{
			$this->answers['/cardstorage/card'] = array_shift($this->turns);

			return parent::post($url, $header, $content);
		}
	};
	$http->turns = $answers;
	\Iyzipay\ApiResource::setHttpClient($http);

	return $http;
}

/* ---------------------------------------------------------------------------
   The card is stored
   --------------------------------------------------------------------------- */

function test_payment_iyzico_save_card_stores_the_typed_card()
{
	$http = payment_iyzico_test_http(array('/cardstorage/card' => payment_iyzico_save_card_test_stored()));
	$answer = payment_iyzico_save_card_test_run();

	pg_assert_same(1, count($http->posts), 'one request, and no payment');
	pg_assert_same('/cardstorage/card', $http->posts[0]['path']);

	pg_assert_same(array(
		'locale' => 'TR',
		'email'  => 'ayse@example.com',
		'card'   => array('cardNumber' => '5528790000000008', 'expireYear' => '2030', 'expireMonth' => '12', 'cardHolderName' => 'Ayşe Yılmaz'),
	), payment_iyzico_test_without_conversation($http->posts[0]['body']), 'the e-mail and the card, no CVC and no amount');

	pg_assert_same(array(true, 'saved', 'ukey-9|ctok-9', '0008'), array($answer['success'], $answer['status'], $answer['card_ref'], $answer['card_last4']));
	pg_assert_same('', $answer['transaction_id'], 'nothing was paid');
	pg_assert_same(array(), $answer['log'], 'the token is never logged');
}

function test_payment_iyzico_save_card_reuses_the_customer_iyzico_knows()
{
	$http = payment_iyzico_test_http(array('/cardstorage/card' => payment_iyzico_save_card_test_stored(array('cardUserKey' => 'ukey-1'))));
	$answer = payment_iyzico_save_card_test_run('ukey-1');

	pg_assert_same('ukey-1', $http->posts[0]['body']['cardUserKey']);
	pg_assert_false(isset($http->posts[0]['body']['email']), 'iyzico takes the key in place of the e-mail');
	pg_assert_same('ukey-1|ctok-9', $answer['card_ref']);

	// The key is not said back: it is the one asked with.
	payment_iyzico_test_http(array('/cardstorage/card' => payment_iyzico_save_card_test_stored(array('cardUserKey' => ''))));
	pg_assert_same('ukey-1|ctok-9', payment_iyzico_save_card_test_run('ukey-1')['card_ref']);

	// A visitor without an account is a new customer, whatever e-mail they typed.
	$http = payment_iyzico_test_http(array('/cardstorage/card' => payment_iyzico_save_card_test_stored()));
	payment_iyzico_save_card_test_run('ukey-1', array(), array('user_id' => '0'));
	pg_assert_false(isset($http->posts[0]['body']['cardUserKey']));
	pg_assert_same('', pg_payment_iyzico_known_user_key(0), 'no account, no lookup');
}

// The other mode's key, or a customer removed at iyzico.
function test_payment_iyzico_save_card_starts_anew_when_iyzico_lost_the_customer()
{
	$http = payment_iyzico_save_card_test_in_turn(array(
		array('status' => 'failure', 'errorCode' => '3005', 'errorMessage' => 'cardUserKey bulunamadı'),
		payment_iyzico_save_card_test_stored(),
	));
	$answer = payment_iyzico_save_card_test_run('ukey-old');

	pg_assert_same(2, count($http->posts));
	pg_assert_false(isset($http->posts[1]['body']['cardUserKey']));
	pg_assert_same('ayse@example.com', $http->posts[1]['body']['email']);
	pg_assert_same('ukey-9|ctok-9', $answer['card_ref']);

	$http = payment_iyzico_save_card_test_in_turn(array(array('status' => 'failure', 'errorCode' => '12', 'errorMessage' => 'Kart numarası geçersizdir')));
	pg_assert_false(payment_iyzico_save_card_test_run('ukey-1')['success']);
	pg_assert_same(1, count($http->posts), 'a refused card is not sent twice');
}

/* ---------------------------------------------------------------------------
   The card is not stored
   --------------------------------------------------------------------------- */

function test_payment_iyzico_save_card_off_sends_nothing()
{
	pg_assert_true(pg_payment_can('iyzico', 'save_card'));
	pg_assert_false(pg_payment_can('pay_with_iyzico', 'save_card'));
	pg_assert_false(pg_payment_can('iyzico', 'prepare'), 'the card form is the checkout\'s own, for any amount');

	$http = payment_iyzico_test_http(array('/cardstorage/card' => payment_iyzico_save_card_test_stored()));
	$answer = pg_payment_call('iyzico', 'save_card', array(payment_iyzico_test_order(), payment_iyzico_test_payment()));

	pg_assert_same(array(), $http->posts, 'stored-card renewals are off');
	pg_assert_same(array(false, false, 'This payment method cannot do that.'), array($answer['success'], $answer['unclear'], $answer['error']));
}

function test_payment_iyzico_save_card_refusal_gives_iyzicos_reason()
{
	payment_iyzico_test_http(array('/cardstorage/card' => array('status' => 'failure', 'errorCode' => '12', 'errorMessage' => 'Kart numarası geçersizdir')));
	$answer = payment_iyzico_save_card_test_run();

	pg_assert_same(array(false, false, ''), array($answer['success'], $answer['unclear'], $answer['card_ref']));
	pg_assert_same('Your card could not be saved (Kart numarası geçersizdir). Please try again or use another card.', $answer['error']);
	pg_assert_same(1, count($answer['log']));
	pg_assert_true(strpos($answer['log'][0], '#438') !== false);
	pg_assert_true(strpos($answer['log'][0], 'Kart numarası geçersizdir') !== false);
}

function test_payment_iyzico_save_card_refused_keys_are_not_named()
{
	payment_iyzico_test_http(array('/cardstorage/card' => array('status' => 'failure', 'errorCode' => '1001', 'errorMessage' => 'api bilgileri bulunamadı')));
	$answer = payment_iyzico_save_card_test_run();

	pg_assert_same(lang('This payment method is not available.'), $answer['error']);
	pg_assert_contains('api bilgileri bulunamadı', $answer['log'][0]);
}

function test_payment_iyzico_save_card_lost_or_unusable_answer_is_a_plain_failure()
{
	$answers = array(
		'no answer'        => '',
		'a page'           => '<html>502</html>',
		'a JSON list'      => '["x"]',
		'a timeout'        => array('status' => 'failure', 'errorCode' => 'curl_28', 'errorMessage' => 'Operation timed out'),
		'never sent'       => array('status' => 'failure', 'errorCode' => 'curl_6', 'errorMessage' => 'Could not resolve host'),
		'no token'         => payment_iyzico_save_card_test_stored(array('cardToken' => '')),
		'no user key'      => payment_iyzico_save_card_test_stored(array('cardUserKey' => '')),
	);

	foreach ($answers as $name => $body) {
		payment_iyzico_test_http(array('/cardstorage/card' => $body));
		$answer = payment_iyzico_save_card_test_run();

		pg_assert_same(array(false, false), array($answer['success'], $answer['unclear']), $name . ': no money moved, the visitor may try again');
		pg_assert_same('Your card could not be saved. Please try again or use another card.', $answer['error'], $name);
		pg_assert_same(1, count($answer['log']), $name . ': the shop can read why');
	}
}

/* ---------------------------------------------------------------------------
   The typed card stays in the request
   --------------------------------------------------------------------------- */

function test_payment_iyzico_save_card_never_lets_the_typed_card_out()
{
	$echoes = array('5528790000000008', '5528 7900 0000 0008', '5528-7900-0000-0008');
	$typed = array('5528790000000008', '5528 7900 0000 0008');

	foreach ($typed as $number) {
		foreach ($echoes as $echo) {
			$bodies = array(
				'refused'  => array('status' => 'failure', 'errorCode' => '12', 'errorMessage' => 'Geçersiz kart ' . $echo . ' reddedildi'),
				'code'     => array('status' => 'failure', 'errorCode' => $echo, 'errorMessage' => $echo),
				'lost'     => array('status' => 'failure', 'errorCode' => 'curl_56', 'errorMessage' => 'Failure while sending ' . $echo),
				'page'     => '<html>' . $echo . '</html>',
				'stored'   => payment_iyzico_save_card_test_stored(array('cardAlias' => $echo)),
				'no token' => payment_iyzico_save_card_test_stored(array('cardToken' => '', 'cardAlias' => $echo)),
			);

			foreach ($bodies as $name => $body) {
				payment_iyzico_test_http(array('/cardstorage/card' => $body));
				$answer = payment_iyzico_save_card_test_run('', array('card_number' => $number));
				$digits = preg_replace('/[^0-9]/', '', json_encode($answer, JSON_UNESCAPED_UNICODE));

				pg_assert_false(strpos($digits, '5528790000000008'), $name . ': ' . $echo);
			}
		}
	}

	payment_iyzico_test_http(array('/cardstorage/card' => array('status' => 'failure', 'errorCode' => '12', 'errorMessage' => 'Geçersiz kart 5528790000000008')));
	pg_assert_true(strpos(payment_iyzico_save_card_test_run()['error'], 'Geçersiz kart') !== false, 'the reason itself is still told');
}

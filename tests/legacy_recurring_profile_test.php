<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what an older payment gateway answers when it is asked for a
 * recurring profile (includes/fn/legacy_recurring_profile.php): whether the
 * profile was made, what the store is told when it was not, and that no card
 * number, security code, password or key is in those words.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/legacy_recurring_profile.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/legacy_recurring_profile.php');
}

/** Each gateway's yes and no, as its answer comes back. */
function legacy_recurring_profile_test_answers()
{
	$arb = "HTTP/1.1 200 OK\r\nContent-Type: application/xml\r\n\r\n\xEF\xBB\xBF<?xml version=\"1.0\" encoding=\"utf-8\"?><ARBCreateSubscriptionResponse xmlns=\"AnetApi/xml/v1/schema/AnetApiSchema.xsd\"><messages><resultCode>%s</resultCode><message><code>%s</code><text>%s</text></message></messages>%s</ARBCreateSubscriptionResponse>";
	$clear = '<EngineDocList><EngineDoc><MessageList><Message><Text DataType="String">%s</Text></Message></MessageList><OrderFormDoc><Transaction><CardProcResp><CcErrCode DataType="S32">%s</CcErrCode><CcReturnMsg DataType="String">%s</CcReturnMsg></CardProcResp></Transaction></OrderFormDoc></EngineDoc></EngineDocList>';

	return array(
		'Authorize.Net' => array(
			sprintf($arb, 'Ok', 'I00001', 'Successful.', '<subscriptionId>100748</subscriptionId>'),
			sprintf($arb, 'Error', 'E00018', 'The credit card expires before the subscription start date.', ''),
			'The credit card expires before the subscription start date.'),
		'ClearCommerce' => array(
			sprintf($clear, '', '1', 'Approved.'),
			sprintf($clear, '', '50', 'Insufficient funds.'),
			'Insufficient funds.'),
		'First Data Global Gateway' => array(
			'<r_error></r_error><r_approved>APPROVED</r_approved><r_message>APPROVED</r_message>',
			'<r_error>SGS-005000: The merchant is not setup to support the requested service.</r_error><r_approved>DECLINED</r_approved><r_message></r_message>',
			'SGS-005000: The merchant is not setup to support the requested service.'),
		'PayPal Payflow Pro' => array(
			'RESULT=0&RPREF=R1&PROFILEID=RT0000000100&RESPMSG=Approved',
			'RESULT=36&RPREF=R1&RESPMSG=Unable to process transaction at this time',
			'Unable to process transaction at this time'),
		'PayPal Payments Pro' => array(
			'PROFILEID=I%2dABCDEF&STATUS=ActiveProfile&ACK=Success',
			'ACK=Failure&L_ERRORCODE0=11556&L_SHORTMESSAGE0=Invalid+profile&L_LONGMESSAGE0=Billing+start+date+is+not+valid',
			'Billing start date is not valid'),
		'Sage' => array(
			'<?xml version="1.0"?><DataSet><RECURRING_ID>77</RECURRING_ID></DataSet>',
			'<?xml version="1.0"?><DataSet><Table1><MESSAGE>INVALID C_CARDNUMBER</MESSAGE></Table1></DataSet>',
			'INVALID C_CARDNUMBER'),
	);
}

function test_legacy_recurring_profile_yes_no_and_nothing()
{
	foreach (legacy_recurring_profile_test_answers() as $gateway => $answers) {
		list($yes, $no, $words) = $answers;

		pg_assert_same('made', pg_recurring_profile_answer($gateway, $yes)['state'], $gateway . ' made it');

		$refused = pg_recurring_profile_answer($gateway, $no);
		pg_assert_same('refused', $refused['state'], $gateway . ' refused it');
		pg_assert_same($words, $refused['words'], $gateway . ' in its own words');

		foreach (array('none' => false, 'null' => null, 'empty' => '', 'a page' => '<html><body><h1>502 Bad Gateway</h1></body></html>', 'text' => 'Service unavailable') as $name => $answer) {
			pg_assert_same('unclear', pg_recurring_profile_answer($gateway, $answer)['state'], $gateway . ': ' . $name);
		}

		pg_assert_contains('502 Bad Gateway', pg_recurring_profile_answer($gateway, '<html><body><h1>502 Bad Gateway</h1></body></html>')['words'], $gateway);
	}

	pg_assert_same('made', pg_recurring_profile_answer('PayPal Payflow Pro', array('RESULT' => '0', 'PROFILEID' => 'RT1'))['state'], 'the pfpro extension answers an array');
	pg_assert_same('I-ABCDEF', pg_recurring_profile_answer('PayPal Payments Pro', 'PROFILEID=I%2dABCDEF&ACK=Success')['profile_id']);
	pg_assert_same('refused', pg_recurring_profile_answer('PayPal Payments Pro', 'PROFILEID=&ACK=Failure&L_LONGMESSAGE0=No')['state'], 'an empty profile id is none');
	pg_assert_same('made', pg_recurring_profile_answer('First Data Global Gateway', '<r_approved>SUBMITTED</r_approved>')['state']);
	pg_assert_same('unclear', pg_recurring_profile_answer('First Data Global Gateway', '<r_approved>HELD</r_approved>')['state'], 'an answer nobody knows');
	pg_assert_same('made', pg_recurring_profile_answer('Sage', '<CUSTOMER_ID>5</CUSTOMER_ID>', 'CUSTOMER_ID')['state'], 'a step before the last');
	pg_assert_same('refused', pg_recurring_profile_answer('Sage', false, 'CUSTOMER_ID')['state'], 'no profile can exist before the last step');
}

// A service that sends the request back, in any form, tells the store none of its secrets.
function test_legacy_recurring_profile_words_hold_no_secret()
{
	$secrets = array('4111111111111111', '987', 'p&ss wörd"1', 'KEY-77ab', 'sig.Nature');
	$sent = array(
		'plain' => 'declined ' . implode(' | ', $secrets),
		'grouped' => 'declined 4111 1111 1111 1111, 4111-1111-1111-1111 and 987',
		'encoded' => 'declined ' . implode(' | ', array_map('urlencode', $secrets)) . ' ' . implode(' | ', array_map('rawurlencode', $secrets)),
		'escaped' => 'declined ' . implode(' | ', array_map('h', $secrets)),
		'fields' => 'declined CVV2=987 PWD[11]=other-pass ACCT=5500005555555559',
	);
	$forms = array(
		'Authorize.Net' => '<messages><resultCode>Error</resultCode><message><text>%s</text></message></messages>',
		'ClearCommerce' => '<CcErrCode DataType="S32">50</CcErrCode><CcReturnMsg DataType="String">%s</CcReturnMsg>',
		'First Data Global Gateway' => '<r_approved>DECLINED</r_approved><r_error>%s</r_error>',
		'PayPal Payflow Pro' => array('RESULT' => '7', 'RESPMSG' => '%s'),
		'PayPal Payments Pro' => array('ACK' => 'Failure', 'L_LONGMESSAGE0' => '%s'),
		'Sage' => '<DataSet><MESSAGE>%s</MESSAGE></DataSet>',
	);

	foreach ($forms as $gateway => $form) {
		foreach ($sent as $name => $text) {
			$answer = is_array($form)
				? array_map(function ($value) use ($text) { return ($value === '%s') ? $text : $value; }, $form)
				: str_replace('%s', $text, $form);
			// The words of a readable no, and the raw page of an answer nobody can read.
			$page = '<html><cardnumber>4111111111111111</cardnumber><Password>other-pass</Password><p>' . $text . '</p></html>';

			foreach (array($answer, $page) as $case) {
				$message = pg_recurring_profile_message($gateway, '1044', 'Coffee club', pg_recurring_profile_answer($gateway, $case), $secrets, 56, 'failed for 4111111111111111 with KEY-77ab');

				foreach (array('4111', '5500005555555559', '987', 'KEY-77ab', 'sig.Nature', 'other-pass', 'wörd', 'rd%221') as $secret) {
					pg_assert_same(false, stripos($message, $secret), $gateway . ', ' . $name . ': ' . $secret);
				}

				pg_assert_contains('declined', $message, $gateway . ', ' . $name);
				pg_assert_contains('1044', $message);
				pg_assert_contains('Coffee club', $message);
			}
		}
	}

	pg_assert_true(mb_strlen(pg_recurring_profile_clean(str_repeat('long ', 500), array())) <= 303, 'never a whole page');
	pg_assert_same('Error E00018 on 2027-01-05', pg_recurring_profile_clean('Error E00018 on 2027-01-05', array('100')), 'the rest stays');
}

// An answer that did not come may have made the profile: nobody is told to make a second one blindly.
function test_legacy_recurring_profile_says_whether_it_is_known()
{
	$keeps = lang('The order keeps only the last four digits of the card, so please ask the customer for the card.');
	$refused = pg_recurring_profile_message('Authorize.Net', '7', 'Club', array('state' => 'refused', 'words' => 'No.', 'profile_id' => ''), array());
	$unclear = pg_recurring_profile_message('Authorize.Net', '7', 'Club', array('state' => 'unclear', 'words' => '', 'profile_id' => ''), array(), 28, 'timed out');

	pg_assert_contains($keeps, $refused);
	pg_assert_contains($keeps, $unclear);
	pg_assert_contains('No.', $refused);
	pg_assert_contains('timed out', $unclear);
	pg_assert_true(strpos($unclear, substr($refused, 0, 40)) === false, 'two sentences');
	pg_assert_contains('CREATE_RECURRING_GROUP', pg_recurring_profile_answer('Sage', '', 'GROUP_ID')['words'], 'the step that failed');
}

// Every gateway that is asked for a profile has its answer read, once, and only PayPal Payments Pro's id is kept.
function test_legacy_recurring_profile_is_read_for_every_gateway()
{
	$submit = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/submit_order.php');
	$recurring = substr($submit, (int) strpos($submit, '$recurring_gateway = '));

	pg_assert_same(1, substr_count($recurring, 'pg_recurring_profile_tell('));
	pg_assert_same(0, substr_count($recurring, 'log_activity($payment_gateway_error_message'), 'no second way');
	pg_assert_same(1, substr_count($recurring, 'recurring_profile_id = ?'));

	foreach (array('Authorize.Net', 'ClearCommerce', 'First Data Global Gateway', 'PayPal Payflow Pro', 'PayPal Payments Pro') as $gateway) {
		pg_assert_contains("pg_recurring_profile_answer('" . $gateway . "', ", $recurring, $gateway);
	}

	pg_assert_same(5, substr_count($recurring, "pg_recurring_profile_answer('Sage', "), 'each step of Sage');
	pg_assert_same(false, strpos($recurring, 'trim($response_data)'), 'never the raw answer');
}

/**
 * Runs submit_order.php's own recurring part for one paid order, with a
 * stand-in for the service: the part is evaluated in a namespace whose curl
 * functions answer from a list and whose database and notice keep what they get.
 *
 * @param string $gateway
 * @param array  $answers one a request; the last one is repeated
 * @return array sent (request bodies), told (messages), saved (query params)
 */
function legacy_recurring_profile_test_checkout($gateway, array $answers)
{
	static $ready = false;

	if (!$ready) {
		$ready = true;
		$source = str_replace("\r", '', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/submit_order.php'));
		$start = strpos($source, "    if (\n        (\$recurring_transaction == TRUE)\n        && (\$liveform->get_field_value('payment_method') == 'Credit/Debit Card')\n        && (\$recurring_gateway != '')");
		$end = strpos($source, '    // store order id as completed order id', (int) $start);

		pg_assert_true(($start !== false) && ($end !== false), 'the recurring part is found');

		foreach (array(
			'ECOMMERCE_PAYMENT_GATEWAY_MODE' => 'test', 'PROXY_ADDRESS' => '', 'BASE_CURRENCY_CODE' => 'EUR', 'FILE_DIRECTORY_PATH' => '/none',
			'ECOMMERCE_AUTHORIZENET_API_LOGIN_ID' => 'login', 'ECOMMERCE_AUTHORIZENET_TRANSACTION_KEY' => 'SECRETKEY',
			'ECOMMERCE_CLEARCOMMERCE_USER_ID' => 'login', 'ECOMMERCE_CLEARCOMMERCE_PASSWORD' => 'SECRETKEY', 'ECOMMERCE_CLEARCOMMERCE_CLIENT_ID' => 'login',
			'ECOMMERCE_FIRST_DATA_GLOBAL_GATEWAY_STORE_NUMBER' => 'SECRETKEY', 'ECOMMERCE_FIRST_DATA_GLOBAL_GATEWAY_PEM_FILE_NAME' => 'x.pem',
			'ECOMMERCE_PAYPAL_PAYFLOW_PRO_PARTNER' => 'PayPal', 'ECOMMERCE_PAYPAL_PAYFLOW_PRO_MERCHANT_LOGIN' => 'login', 'ECOMMERCE_PAYPAL_PAYFLOW_PRO_PASSWORD' => 'SECRETKEY',
			'ECOMMERCE_PAYPAL_PAYMENTS_PRO_API_PASSWORD' => 'SECRETKEY', 'ECOMMERCE_PAYPAL_PAYMENTS_PRO_API_USERNAME' => 'login', 'ECOMMERCE_PAYPAL_PAYMENTS_PRO_API_SIGNATURE' => 'SECRETKEY',
			'ECOMMERCE_SAGE_MERCHANT_ID' => 'login', 'ECOMMERCE_SAGE_MERCHANT_KEY' => 'SECRETKEY',
		) as $name => $value) {
			define('PgLegacyProfileStandIn\\' . $name, $value);
		}

		eval('namespace PgLegacyProfileStandIn;
			class Form { function get_field_value($name) { return ($name === "payment_method") ? "Credit/Debit Card" : "987"; } }
			function kept($what = null, $value = null) {
				static $kept = array();
				if ($what === null) { $all = $kept; $kept = array("sent" => array(), "told" => array(), "saved" => array(), "answers" => (array) $value); return $all; }
				if ($what === "next") { return (count($kept["answers"]) > 1) ? array_shift($kept["answers"]) : $kept["answers"][0]; }
				$kept[$what][] = $value;
			}
			function curl_init() { return new \stdClass; }
			function curl_setopt($ch, $option, $value) { if ($option === CURLOPT_POSTFIELDS) { $ch->body = $value; } }
			function curl_exec($ch) { kept("sent", $ch->body); $ch->answer = kept("next"); return is_string($ch->answer) ? str_replace("{request}", $ch->body, $ch->answer) : false; }
			function curl_errno($ch) { return is_string($ch->answer) ? 0 : 28; }
			function curl_error($ch) { return is_string($ch->answer) ? "" : "timed out"; }
			function pg_curl_tls($ch) { }
			function get_country_number($code) { return "840"; }
			function db_q($query, $values) { kept("saved", $values); return true; }
			function pg_recurring_profile_secrets($card, $code) { return array($card, $code, "SECRETKEY"); }
			function pg_recurring_profile_tell($order_id, $message) { kept("told", $message); }
			function run($recurring_gateway) {
				$recurring_transaction = true; $total_day = date("Y-m-d"); $include_tax = 0; $liveform = new Form; $order_number = "1044"; $card_number = "4111111111111111";
				$expiration_month = "09"; $expiration_year = "2031"; $credit_card_type = "Visa"; $payment_gateway_host = "stand-in"; $payment_gateway_user = "login";
				$payment_gateway_communication_method = "curl"; $sage_transaction_type = "01"; $clearcommerce_mode = "Y"; $clearcommerce_type = "Auth"; $clearcommerce_currency_code = "978";
				$first_data_global_gateway_type = "SALE"; $first_data_global_gateway_mode = "LIVE";
				$billing_first_name = "Ada"; $billing_last_name = "Byron"; $billing_company = $billing_phone_number = $billing_fax_number = $billing_address_2 = $billing_state = "";
				$billing_address_1 = "Rue 12"; $billing_city = "Lyon"; $billing_zip_code = "69001"; $billing_country = "FR"; $billing_email_address = "ada@example.test";
				$recurring_products = array(array("order_item_id" => 5, "ship_to_id" => 0, "price" => 1000, "quantity" => 2, "tax_total" => 400, "short_description" => "Coffee club", "product_name" => "CC",
					"recurring_start_date" => "2020-01-01", "recurring_payment_period" => "Monthly", "recurring_number_of_payments" => 0, "sage_group_id" => 0));
				' . substr($source, (int) $start, $end - $start) . '
			}');
	}

	$kept = 'PgLegacyProfileStandIn\kept';
	$kept(null, $answers);
	call_user_func('PgLegacyProfileStandIn\run', $gateway);

	return $kept(null, array());
}

// The checkout itself, against a stand-in for each service: a profile that is
// made is told to nobody, one refused or unanswered is told once, and an answer
// that repeats the whole request gives none of its secrets away.
function test_legacy_recurring_profile_at_the_checkout()
{
	foreach (legacy_recurring_profile_test_answers() as $gateway => $answers) {
		list($yes, $no, $words) = $answers;
		$steps = ($gateway === 'Sage') ? array('<CUSTOMER_ID>1</CUSTOMER_ID>', '<GROUP_ID>2</GROUP_ID>', '<SCHEDULE_ID>3</SCHEDULE_ID>') : array();

		$made = legacy_recurring_profile_test_checkout($gateway, array_merge($steps, array($yes)));
		pg_assert_same(count($steps) + 1, count($made['sent']), $gateway);
		pg_assert_contains('4111111111111111', end($made['sent']), $gateway . ' is sent the card');
		pg_assert_same(array(), $made['told'], $gateway . ' made it');
		pg_assert_same(($gateway === 'PayPal Payments Pro') ? array(array('I-ABCDEF', '5')) : array(), $made['saved'], $gateway);

		$echo = ($gateway === 'PayPal Payflow Pro') ? 'RESULT=7&RESPMSG=declined {request}' : '<html>declined {request}</html>';

		foreach (array('refused' => $no, 'silent' => false, 'empty' => '', 'echo' => $echo) as $name => $answer) {
			$told = legacy_recurring_profile_test_checkout($gateway, array_merge($steps, array($answer)));
			pg_assert_same(1, count($told['told']), $gateway . ', ' . $name . ': told once');
			pg_assert_same(array(), $told['saved'], $gateway . ', ' . $name . ': no profile on the line');
			pg_assert_contains('1044', $told['told'][0]);
			pg_assert_contains('Coffee club', $told['told'][0]);
			pg_assert_contains(array('refused' => $words, 'silent' => 'timed out', 'empty' => $gateway, 'echo' => 'declined')[$name], $told['told'][0], $gateway . ', ' . $name);

			foreach (array('4111', '987', 'SECRETKEY') as $secret) {
				pg_assert_same(false, strpos($told['told'][0], $secret), $gateway . ', ' . $name . ': ' . $secret);
			}
		}
	}

	$first = legacy_recurring_profile_test_checkout('Sage', array('<DataSet><MESSAGE>INVALID M_KEY</MESSAGE></DataSet>'));
	pg_assert_same(1, count($first['sent']), 'Sage stops at the step that failed');
	pg_assert_contains('CREATE_RECURRING_CUSTOMER: INVALID M_KEY', $first['told'][0]);

	foreach (array('Iyzipay', 'Stripe') as $gateway) {
		$none = legacy_recurring_profile_test_checkout($gateway, array(false));
		pg_assert_same(array(array(), array()), array($none['sent'], $none['told']), $gateway . ' is asked for no profile');
	}
}

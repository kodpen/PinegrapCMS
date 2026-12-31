<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the iyzico payment drivers (includes/payments/iyzico.php) and the
 * checkout helpers submit_order.php calls (includes/fn/payments.php).
 *
 * Each request the drivers send is compared with a reference request built
 * by the statements the gateway code used (submit_order.php's former
 * Iyzipay and Pay With Iyzico blocks, view_order.php's refund,
 * process_order_cancellation(), iyzipay_cancel_payment()), copied below as
 * legacy_*() builders. iyzico is replaced by a stand-in HTTP client that
 * records what is posted and answers with canned JSON; no network and no
 * database is reached (the 3-D Secure row goes to a recording writer). The
 * last test keeps the bundled SDK (includes/iyzipay-php) to what PHP 7.1 runs.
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

pg_payment_iyzico_sdk();

if (!class_exists('PaymentIyzicoTestHttp', false)) {
	// Stands in for iyzico: answers by the end of the address, records every post.
	// A text answer is sent as it is (a gateway's page).
	class PaymentIyzicoTestHttp implements \Iyzipay\HttpClient
	{
		public $answers = array();
		public $posts = array();

		public function get($url)
		{
			return $this->answer($url, '');
		}

		public function getV2($url, $header)
		{
			return $this->answer($url, '');
		}

		public function post($url, $header, $content)
		{
			return $this->answer($url, $content);
		}

		public function put($url, $header, $content)
		{
			return $this->answer($url, $content);
		}

		public function delete($url, $header, $content = null)
		{
			return $this->answer($url, (string) $content);
		}

		private function answer($url, $content)
		{
			$path = (string) parse_url($url, PHP_URL_PATH);
			$this->posts[] = array('path' => $path, 'body' => json_decode($content, true));

			if (!isset($this->answers[$path])) {
				return '';
			}

			return is_string($this->answers[$path]) ? $this->answers[$path] : json_encode($this->answers[$path]);
		}
	}
}

/* ---------------------------------------------------------------------------
   Fixtures
   --------------------------------------------------------------------------- */

function payment_iyzico_test_http($answers = array())
{
	$http = new PaymentIyzicoTestHttp();
	$http->answers = $answers;
	\Iyzipay\ApiResource::setHttpClient($http);

	return $http;
}

function payment_iyzico_test_settings($changes = array())
{
	return array_merge(array(
		'api_key'            => 'sandbox-key',
		'secret_key'         => 'sandbox-secret',
		'base_url'           => 'https://sandbox-api.iyzipay.com',
		'locale'             => 'TR',
		'threeds'            => false,
		'installments'       => '6',
		'currency'           => 'TRY',
		'protected_currency' => '',
		'protected_rate'     => 0.0,
	), $changes);
}

function payment_iyzico_test_order()
{
	return array(
		'id'                    => '438',
		'billing_first_name'    => 'Ayşe',
		'billing_last_name'     => 'Yılmaz',
		'billing_address_1'     => 'Atatürk Cad. 12',
		'billing_address_2'     => 'D:4',
		'billing_city'          => 'Konak',
		'billing_state'         => 'İzmir',
		'billing_zip_code'      => '35210',
		'billing_country'       => 'TR',
		'billing_phone_number'  => '+905551112233',
		'billing_email_address' => 'ayse@example.com',
		'custom_field_1'        => '12345678901',
		'transaction_id'        => '24680',
		'cancellation_reason'   => 'Müşteri vazgeçti',
	);
}

function payment_iyzico_test_lines()
{
	return array(
		array('id' => '17', 'product_name' => 'KILIF-1', 'short_description' => 'Deri Kalem Kılıfı', 'price' => '3995', 'quantity' => '2'),
		array('id' => null, 'product_name' => 'NOT-1', 'short_description' => 'Defter', 'price' => '1500', 'quantity' => '1'),
		array('id' => '19', 'product_name' => 'FREE', 'short_description' => 'Hediye', 'price' => '0', 'quantity' => '1'),
	);
}

function payment_iyzico_test_payment($changes = array())
{
	return array_merge(array(
		'card_number'              => '5528790000000008',
		'expiration_month'         => '12',
		'expiration_year'          => '2030',
		'card_verification_number' => '123',
		'installment'              => 0,
		'threeds'                  => false,
		'recurring'                => false,
		'subtotal'                 => 9490,
		'discount'                 => 500,
		'lines'                    => payment_iyzico_test_lines(),
		'ship_to'                  => null,
		'customer_id'              => 7,
		'ip'                       => '203.0.113.9',
		'basket_id'                => '1023',
		'return_url'               => 'https://shop.example/pinegrap/express_order.php?mode=iyzipay_threedsecure_return&page_id=1023',
	), $changes);
}

// The order total the checkout computed: subtotal less discount plus tax and shipping.
function payment_iyzico_test_total()
{
	return 10714;
}

function payment_iyzico_test_success($fields = array())
{
	return array_merge(array('status' => 'success', 'locale' => 'tr', 'systemTime' => 1760950000000), $fields);
}

function payment_iyzico_test_without_conversation($body)
{
	unset($body['conversationId']);

	return $body;
}

/* ---------------------------------------------------------------------------
   The gateway code's requests, as submit_order.php and the others build them
   --------------------------------------------------------------------------- */

// submit_order.php, case 'Iyzipay': the CreatePaymentRequest.
function legacy_iyzico_payment_request($order, $products, $subtotal, $total, $payment_installment, $threeds, $callbackurl, $ship_to, $protected_currency, $protected_currency_exchange_rate, $register_card, $page_id, $user_id)
{
	$billing_first_name = $order['billing_first_name'];
	$billing_last_name = $order['billing_last_name'];
	$billing_address_1 = $order['billing_address_1'];
	$billing_address_2 = $order['billing_address_2'];
	$billing_city = $order['billing_city'];
	$billing_state = $order['billing_state'];
	$billing_zip_code = $order['billing_zip_code'];
	$billing_country = $order['billing_country'];
	$billing_phone_number = $order['billing_phone_number'];
	$billing_email_address = $order['billing_email_address'];
	$custom_field_1 = $order['custom_field_1'];
	$card_number = '5528790000000008';
	$expiration_month = '12';
	$expiration_year = '2030';
	$conversationid = 0;
	$user_id_output = $user_id ? $user_id : 'Guest';
	$ip = h('203.0.113.9');

	if ($custom_field_1 && is_numeric($custom_field_1)) {
		$identitynumber = substr($custom_field_1, 0, 11);
	} else {
		$identitynumber = '11111111111';
	}

	$Iyzipay_ship_name = '';
	$Iyzipay_ship_address = '';
	$Iyzipay_ship_state = '';
	$Iyzipay_ship_zip = '';
	$Iyzipay_ship_country = '';

	if ($ship_to) {
		$row = $ship_to;
		$Iyzipay_ship_name = $row['first_name'] . ' ' . $row['last_name'];
		$Iyzipay_ship_address = $row['address_1'] . ' ' . $row['address_2'] . ' ' . $row['city'];
		$Iyzipay_ship_state = $row['state'];
		$Iyzipay_ship_zip = $row['zip_code'];
		$Iyzipay_ship_country = $row['country'];
	}

	if ($Iyzipay_ship_name === '' || $Iyzipay_ship_address === '') {
		$Iyzipay_ship_name    = trim($billing_first_name . ' ' . $billing_last_name);
		$Iyzipay_ship_address = trim($billing_address_1 . ' ' . $billing_address_2 . ' ' . $billing_city);
		$Iyzipay_ship_state   = $billing_state;
		$Iyzipay_ship_zip     = $billing_zip_code;
		$Iyzipay_ship_country = $billing_country;
	}

	$currency_code = 'TRY';
	$c_subtotal = $subtotal;
	$c_total = $total;

	if ($protected_currency !== '') {
		$currency_code = $protected_currency;

		if ($subtotal > 0) {
			$c_subtotal = (int)round(($subtotal / 100.0) * $protected_currency_exchange_rate * 100);
		}
		if ($total > 0) {
			$c_total = (int)round(($total / 100.0) * $protected_currency_exchange_rate * 100);
		}
	}

	$request = new \Iyzipay\Request\CreatePaymentRequest();
	$request->setConversationId($conversationid);
	$request->setLocale('TR');
	$request->setPrice(sprintf("%01.2lf", $c_subtotal / 100));
	$request->setPaidPrice(sprintf("%01.2lf", $c_total / 100));
	$request->setCurrency($currency_code);
	$request->setInstallment($payment_installment);
	$request->setBasketId((string)$page_id);
	$request->setPaymentChannel(\Iyzipay\Model\PaymentChannel::WEB);
	$request->setPaymentGroup(\Iyzipay\Model\PaymentGroup::PRODUCT);

	if ($threeds) {
		$request->setCallbackUrl($callbackurl);
	}

	$paymentCard = new \Iyzipay\Model\PaymentCard();
	$paymentCard->setCardHolderName(trim($billing_first_name . ' ' . $billing_last_name));
	$paymentCard->setCardNumber($card_number);
	$paymentCard->setExpireMonth($expiration_month);
	$paymentCard->setExpireYear($expiration_year);
	$paymentCard->setCvc('123');
	$paymentCard->setRegisterCard($register_card);
	$request->setPaymentCard($paymentCard);

	$buyer = new \Iyzipay\Model\Buyer();
	$buyer->setId($user_id_output);
	$buyer->setName($billing_first_name);
	$buyer->setSurname($billing_last_name);
	$buyer->setGsmNumber($billing_phone_number);
	$buyer->setEmail($billing_email_address);
	$buyer->setIdentityNumber($identitynumber);
	$buyer->setRegistrationAddress(trim($billing_address_1 . ' ' . $billing_address_2 . ' ' . $billing_city));
	$buyer->setIp($ip);
	$buyer->setCity($billing_state);
	$buyer->setCountry($billing_country);
	$buyer->setZipCode($billing_zip_code);
	$request->setBuyer($buyer);

	$shippingAddress = new \Iyzipay\Model\Address();
	$shippingAddress->setContactName($Iyzipay_ship_name);
	$shippingAddress->setCity($Iyzipay_ship_state);
	$shippingAddress->setCountry($Iyzipay_ship_country);
	$shippingAddress->setAddress($Iyzipay_ship_address);
	$shippingAddress->setZipCode($Iyzipay_ship_zip);
	$request->setShippingAddress($shippingAddress);

	$billingAddressObj = new \Iyzipay\Model\Address();
	$billingAddressObj->setContactName(trim($billing_first_name . ' ' . $billing_last_name));
	$billingAddressObj->setCity($billing_state);
	$billingAddressObj->setCountry($billing_country);
	$billingAddressObj->setAddress(trim($billing_address_1 . ' ' . $billing_address_2 . ' ' . $billing_city));
	$billingAddressObj->setZipCode($billing_zip_code);
	$request->setBillingAddress($billingAddressObj);

	$basketItems = array();
	foreach ($products as $i => $product) {
		$priceCents = isset($product['price']) && is_numeric($product['price']) ? (int)$product['price'] : 0;
		$qty = isset($product['quantity']) ? (int)$product['quantity'] : 1;

		if ($priceCents <= 0) { continue; }

		if ($protected_currency_exchange_rate > 0) {
			$priceCents = (int)round(($priceCents / 100.0) * $protected_currency_exchange_rate * 100);
		}
		$lineCents = $priceCents * $qty;

		$item = new \Iyzipay\Model\BasketItem();
		$item->setId((string)(isset($product['id']) ? $product['id'] : $product['product_name']));
		$item->setName(($qty > 1 ? $qty . ' Qty/Adet - ' : '') . $product['short_description']);
		$item->setPrice(sprintf("%01.2lf", $lineCents / 100));
		$item->setItemType(!empty($product['shippable']) ? \Iyzipay\Model\BasketItemType::PHYSICAL : \Iyzipay\Model\BasketItemType::VIRTUAL);
		$item->setCategory1($product['short_description']);

		$basketItems[] = $item;
	}
	$request->setBasketItems($basketItems);

	return payment_iyzico_test_without_conversation(json_decode($request->toJsonString(), true));
}

// submit_order.php, case 'Iyzipay': the RetrieveInstallmentInfoRequest.
function legacy_iyzico_installment_request($total)
{
	$reqInst = new \Iyzipay\Request\RetrieveInstallmentInfoRequest();
	$reqInst->setLocale('TR');
	$reqInst->setConversationId(0);
	$reqInst->setBinNumber(substr('5528790000000008', 0, 6));
	$reqInst->setPrice(sprintf("%01.2lf", $total / 100));

	return payment_iyzico_test_without_conversation(json_decode($reqInst->toJsonString(), true));
}

// submit_order.php, case 'Pay With Iyzico': the initialize request.
function legacy_pay_with_iyzico_request($order, $products, $subtotal, $total, $callbackUrl, $page_id, $user_id)
{
	$billing_first_name = $order['billing_first_name'];
	$billing_last_name = $order['billing_last_name'];
	$billing_address_1 = $order['billing_address_1'];
	$billing_address_2 = $order['billing_address_2'];
	$billing_city = $order['billing_city'];
	$billing_state = $order['billing_state'];
	$billing_zip_code = $order['billing_zip_code'];
	$billing_country = $order['billing_country'];
	$billing_phone_number = $order['billing_phone_number'];
	$billing_email_address = $order['billing_email_address'];
	$custom_field_1 = $order['custom_field_1'];
	$conversationid = 0;
	$user_id_output = $user_id ? $user_id : 'Guest';

	if ($custom_field_1 && is_numeric($custom_field_1)) {
		$identitynumber = substr($custom_field_1, 0, 11);
	} else {
		$identitynumber = '11111111111';
	}

	$request = new \Iyzipay\Request\CreatePayWithIyzicoInitializeRequest();
	$request->setLocale('TR');
	$request->setConversationId($conversationid);
	$request->setPrice(sprintf("%01.2lf", $subtotal / 100));
	$request->setPaidPrice(sprintf("%01.2lf", $total / 100));
	$request->setCurrency('TRY');
	$request->setBasketId((string)$page_id);
	$request->setPaymentGroup(\Iyzipay\Model\PaymentGroup::PRODUCT);

	$buyer = new \Iyzipay\Model\Buyer();
	$buyer->setId($user_id_output);
	$buyer->setName($billing_first_name);
	$buyer->setSurname($billing_last_name);
	$buyer->setGsmNumber($billing_phone_number);
	$buyer->setEmail($billing_email_address);
	$buyer->setIdentityNumber($identitynumber);
	$buyer->setRegistrationAddress(trim($billing_address_1 . ' ' . $billing_address_2 . ' ' . $billing_city));
	$buyer->setIp(h('203.0.113.9'));
	$buyer->setCity($billing_state);
	$buyer->setCountry($billing_country);
	$buyer->setZipCode($billing_zip_code);
	$request->setBuyer($buyer);

	$billingAddressObj = new \Iyzipay\Model\Address();
	$billingAddressObj->setContactName(trim($billing_first_name . ' ' . $billing_last_name));
	$billingAddressObj->setCity($billing_state);
	$billingAddressObj->setCountry($billing_country);
	$billingAddressObj->setAddress(trim($billing_address_1 . ' ' . $billing_address_2 . ' ' . $billing_city));
	$billingAddressObj->setZipCode($billing_zip_code);
	$request->setBillingAddress($billingAddressObj);

	$shippingAddress = new \Iyzipay\Model\Address();
	$shippingAddress->setContactName(trim($billing_first_name . ' ' . $billing_last_name));
	$shippingAddress->setCity($billing_state);
	$shippingAddress->setCountry($billing_country);
	$shippingAddress->setAddress(trim($billing_address_1 . ' ' . $billing_address_2 . ' ' . $billing_city));
	$shippingAddress->setZipCode($billing_zip_code);
	$request->setShippingAddress($shippingAddress);

	$basketItems = array();
	foreach ($products as $product) {
		$priceCents = isset($product['price']) && is_numeric($product['price']) ? (int)$product['price'] : 0;
		$qty        = isset($product['quantity']) ? (int)$product['quantity'] : 1;
		if ($priceCents <= 0) { continue; }
		$lineCents = $priceCents * $qty;

		$item = new \Iyzipay\Model\BasketItem();
		$item->setId((string)(isset($product['id']) ? $product['id'] : $product['product_name']));
		$item->setName(($qty > 1 ? $qty . ' Qty/Adet - ' : '') . $product['short_description']);
		$item->setPrice(sprintf("%01.2lf", $lineCents / 100));
		$item->setItemType(!empty($product['shippable']) ? \Iyzipay\Model\BasketItemType::PHYSICAL : \Iyzipay\Model\BasketItemType::VIRTUAL);
		$item->setCategory1($product['short_description']);
		$basketItems[] = $item;
	}
	$request->setBasketItems($basketItems);
	$request->setCallbackUrl($callbackUrl);

	return payment_iyzico_test_without_conversation(json_decode($request->toJsonString(), true));
}

// submit_order.php, Pay With Iyzico return: the retrieve request.
function legacy_pay_with_iyzico_retrieve_request($conversationid, $pwi_token)
{
	$retrieveRequest = new \Iyzipay\Request\RetrievePayWithIyzicoRequest();
	$retrieveRequest->setLocale('TR');
	$retrieveRequest->setConversationId($conversationid);
	$retrieveRequest->setToken($pwi_token);

	return json_decode($retrieveRequest->toJsonString(), true);
}

// view_order.php, submit_iyzico_refund: the AmountBaseRefundRequest.
function legacy_iyzico_refund_request($transaction_id, $refund_amount)
{
	$refund_request = new \Iyzipay\Request\AmountBaseRefundRequest();
	$refund_request->setLocale(\Iyzipay\Model\Locale::TR);
	$refund_request->setConversationId((string)0);
	$refund_request->setPaymentId($transaction_id);
	$refund_request->setPrice($refund_amount);
	$refund_request->setIp($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');

	return payment_iyzico_test_without_conversation(json_decode($refund_request->toJsonString(), true));
}

// process_order_cancellation(): the CreateCancelRequest.
function legacy_iyzico_cancel_request($order, $reason_clean)
{
	$request = new \Iyzipay\Request\CreateCancelRequest();
	$request->setLocale(\Iyzipay\Model\Locale::TR);
	$request->setConversationId('x');
	$request->setPaymentId((string) $order['transaction_id']);
	$request->setIp(isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '127.0.0.1');

	if ($reason_clean !== '') {
		$request->setDescription(mb_substr($reason_clean, 0, 240));
	}

	return payment_iyzico_test_without_conversation(json_decode($request->toJsonString(), true));
}

// iyzipay_cancel_payment(): the CreateCancelRequest.
function legacy_iyzico_void_request($payment_id, $conversation_id, $reason)
{
	$request = new \Iyzipay\Request\CreateCancelRequest();
	$request->setLocale(\Iyzipay\Model\Locale::TR);
	$request->setConversationId((string) $conversation_id);
	$request->setPaymentId($payment_id);
	$request->setIp(isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '127.0.0.1');
	$request->setDescription(mb_substr($reason, 0, 240));

	return json_decode($request->toJsonString(), true);
}

function payment_iyzico_test_authorize($settings, $payment, &$kept = null, $total = null)
{
	$kept = array();
	$keep = function ($row) use (&$kept) {
		$kept[] = $row;
	};

	return pg_payment_answer('authorize', pg_payment_iyzico_authorize_with(
		payment_iyzico_test_order(),
		($total === null) ? payment_iyzico_test_total() : $total,
		$payment,
		$settings,
		$keep));
}

/* ---------------------------------------------------------------------------
   Card payment
   --------------------------------------------------------------------------- */

function test_payment_iyzico_direct_payment_sends_the_legacy_request()
{
	$http = payment_iyzico_test_http(array('/payment/auth' => payment_iyzico_test_success(array(
		'paymentId' => '24680', 'fraudStatus' => 1, 'cardAssociation' => 'MASTER_CARD', 'installment' => 1, 'paidPrice' => 107.14))));

	$answer = payment_iyzico_test_authorize(payment_iyzico_test_settings(), payment_iyzico_test_payment(), $kept);

	pg_assert_same(1, count($http->posts), 'no instalment lookup without a choice');
	pg_assert_same('/payment/auth', $http->posts[0]['path']);
	pg_assert_same(
		legacy_iyzico_payment_request(payment_iyzico_test_order(), payment_iyzico_test_lines(), 9490, 10714, 1, false, '', null, '', 0.0, 0, '1023', 7),
		payment_iyzico_test_without_conversation($http->posts[0]['body']));
	pg_assert_true(preg_match('/^[0-9]{9}$/', (string) $http->posts[0]['body']['conversationId']) === 1, 'nine digit conversation id');

	pg_assert_true($answer['success']);
	pg_assert_same('paid', $answer['status']);
	pg_assert_same('24680', $answer['transaction_id']);
	pg_assert_same(10714, $answer['amount']);
	pg_assert_same(1, $answer['installments']);
	pg_assert_same('MASTER_CARD', $answer['card_brand']);
	pg_assert_same(array(), $answer['log']);
	pg_assert_same(array(), $kept, 'no 3-D Secure row');
	pg_assert_same(array(), $answer['state'], 'nothing waits for a return');

	pg_assert_same(
		array('total' => 10714, 'installment_charge' => 0, 'total_without_installment_charge' => 0, 'payment_installment' => 1),
		pg_payment_checkout_totals($answer, 10714));
}

function test_payment_iyzico_guest_recurring_and_placeholder_identity()
{
	$http = payment_iyzico_test_http(array('/payment/auth' => payment_iyzico_test_success(array('paymentId' => '1', 'fraudStatus' => 1))));
	$order = payment_iyzico_test_order();
	$order['custom_field_1'] = 'not a number';

	pg_payment_iyzico_authorize_with($order, 10714, payment_iyzico_test_payment(array('customer_id' => '', 'recurring' => true)), payment_iyzico_test_settings(), function () {});

	pg_assert_same(
		legacy_iyzico_payment_request($order, payment_iyzico_test_lines(), 9490, 10714, 1, false, '', null, '', 0.0, 1, '1023', ''),
		payment_iyzico_test_without_conversation($http->posts[0]['body']));
	pg_assert_same('Guest', $http->posts[0]['body']['buyer']['id']);
	pg_assert_same('11111111111', $http->posts[0]['body']['buyer']['identityNumber']);
}

function test_payment_iyzico_single_delivery_address_is_sent()
{
	$ship_to = array('first_name' => 'Mehmet', 'last_name' => 'Kaya', 'address_1' => 'Kordon 5', 'address_2' => '', 'city' => 'Alsancak', 'state' => 'İzmir', 'zip_code' => '35220', 'country' => 'TR');
	$http = payment_iyzico_test_http(array('/payment/auth' => payment_iyzico_test_success(array('paymentId' => '1', 'fraudStatus' => 1))));

	pg_payment_iyzico_authorize_with(payment_iyzico_test_order(), 10714, payment_iyzico_test_payment(array('ship_to' => $ship_to)), payment_iyzico_test_settings(), function () {});

	pg_assert_same(
		legacy_iyzico_payment_request(payment_iyzico_test_order(), payment_iyzico_test_lines(), 9490, 10714, 1, false, '', $ship_to, '', 0.0, 0, '1023', 7),
		payment_iyzico_test_without_conversation($http->posts[0]['body']));
	pg_assert_same('Kordon 5  Alsancak', $http->posts[0]['body']['shippingAddress']['address']);
}

function test_payment_iyzico_installment_charge_is_added()
{
	$installment_prices = array('installmentDetails' => array(array('installmentPrices' => array(
		array('installmentNumber' => 1, 'totalPrice' => '107.14'),
		array('installmentNumber' => 3, 'totalPrice' => '110.35'),
	))));
	$http = payment_iyzico_test_http(array(
		'/payment/iyzipos/installment' => payment_iyzico_test_success($installment_prices),
		'/payment/auth'                => payment_iyzico_test_success(array('paymentId' => '555', 'fraudStatus' => 1, 'installment' => 3)),
	));

	$answer = payment_iyzico_test_authorize(payment_iyzico_test_settings(), payment_iyzico_test_payment(array('installment' => 3)));

	pg_assert_same('/payment/iyzipos/installment', $http->posts[0]['path']);
	pg_assert_same(legacy_iyzico_installment_request(10714), payment_iyzico_test_without_conversation($http->posts[0]['body']), 'quoted at the order total');
	pg_assert_same($http->posts[0]['body']['conversationId'], $http->posts[1]['body']['conversationId'], 'one conversation');
	pg_assert_same(
		legacy_iyzico_payment_request(payment_iyzico_test_order(), payment_iyzico_test_lines(), 9490, 11035, 3, false, '', null, '', 0.0, 0, '1023', 7),
		payment_iyzico_test_without_conversation($http->posts[1]['body']));

	pg_assert_same(11035, $answer['amount']);
	pg_assert_same(3, $answer['installments']);
	pg_assert_same(
		array('total' => 11035, 'installment_charge' => 321, 'total_without_installment_charge' => 10714, 'payment_installment' => 3),
		pg_payment_checkout_totals($answer, 10714));
}

function test_payment_iyzico_installment_without_a_higher_price_adds_nothing()
{
	$http = payment_iyzico_test_http(array(
		'/payment/iyzipos/installment' => payment_iyzico_test_success(array('installmentDetails' => array(array('installmentPrices' => array(
			array('installmentNumber' => 2, 'totalPrice' => '107.14')))))),
		'/payment/auth'                => payment_iyzico_test_success(array('paymentId' => '1', 'fraudStatus' => 1)),
	));

	$answer = payment_iyzico_test_authorize(payment_iyzico_test_settings(), payment_iyzico_test_payment(array('installment' => 2)));

	pg_assert_same(10714, $answer['amount']);
	pg_assert_same(2, $answer['installments']);
	pg_assert_same('2', (string) $http->posts[1]['body']['installment']);
	pg_assert_same(
		array('total' => 10714, 'installment_charge' => 0, 'total_without_installment_charge' => 0, 'payment_installment' => 2),
		pg_payment_checkout_totals($answer, 10714));
}

// Where the quoted instalment charge would leave a rate's total one the VAT,
// taken on the whole, never reaches, the card is charged the fewest kurus
// less (pg_order_installment_charge()): 57.92 at 20% with the bank's 59.97 is
// charged 59.96, and the 3-D Secure row and the order keep 2.04
// (pg_payment_threeds_state_totals() on the bank's return).
function test_payment_iyzico_installment_charge_keeps_the_rate_reachable()
{
	$quote = array('installmentDetails' => array(array('installmentPrices' => array(
		array('installmentNumber' => 3, 'totalPrice' => '59.97'),
	))));
	$settle = array(
		'subtotal' => 3995,
		'discount' => 0,
		'installment' => 3,
		'settle_rates' => true,
		'charged_lines' => array(442 => array('amount' => 3995, 'rate' => '20.000', 'tax' => 799)),
		'charges' => array('shipping' => 998, 'surcharge' => 0),
	);

	$http = payment_iyzico_test_http(array(
		'/payment/iyzipos/installment' => payment_iyzico_test_success($quote),
		'/payment/auth'                => payment_iyzico_test_success(array('paymentId' => '777', 'fraudStatus' => 1, 'installment' => 3)),
	));
	$answer = payment_iyzico_test_authorize(payment_iyzico_test_settings(), payment_iyzico_test_payment($settle), $kept, 5792);

	pg_assert_same('59.96', $http->posts[1]['body']['paidPrice']);
	pg_assert_same(5996, $answer['amount']);
	pg_assert_same(
		array('total' => 5996, 'installment_charge' => 204, 'total_without_installment_charge' => 5792, 'payment_installment' => 3),
		pg_payment_checkout_totals($answer, 5792));

	// The 3-D Secure start keeps the same figure for the return to check.
	$http = payment_iyzico_test_http(array(
		'/payment/iyzipos/installment'  => payment_iyzico_test_success($quote),
		'/payment/3dsecure/initialize' => payment_iyzico_test_success(array('threeDSHtmlContent' => base64_encode('<form></form>'))),
	));
	payment_iyzico_test_authorize(payment_iyzico_test_settings(array('threeds' => true)), payment_iyzico_test_payment($settle), $kept, 5792);

	pg_assert_same('59.96', $http->posts[1]['body']['paidPrice']);
	pg_assert_same(204, $kept[0]['installment_charge_cents']);
	pg_assert_same(5792, $kept[0]['base_total_cents']);
	pg_assert_same(
		array('total' => 5996, 'installment_charge' => 204, 'total_without_installment_charge' => 5792),
		pg_payment_threeds_state_totals($kept[0]),
		'the bank\'s return records the same figures');

	// Where the checkout does not settle its rates, the bank's figure stands.
	$http = payment_iyzico_test_http(array(
		'/payment/iyzipos/installment' => payment_iyzico_test_success($quote),
		'/payment/auth'                => payment_iyzico_test_success(array('paymentId' => '778', 'fraudStatus' => 1, 'installment' => 3)),
	));
	$answer = payment_iyzico_test_authorize(payment_iyzico_test_settings(), payment_iyzico_test_payment(array_merge($settle, array('settle_rates' => false))), $kept, 5792);

	pg_assert_same('59.97', $http->posts[1]['body']['paidPrice']);
	pg_assert_same(5997, $answer['amount']);
}

// A count iyzico quoted no price for (not offered for the card, a posted
// count off the list, or a failed quote) is refused before the card is
// charged: sent as is it was taken in instalments with no charge, the store
// paying the instalment cost.
function test_payment_iyzico_unquoted_installment_is_refused_before_the_charge()
{
	$quoted = payment_iyzico_test_success(array('installmentDetails' => array(array('installmentPrices' => array(
		array('installmentNumber' => 1, 'totalPrice' => '107.14'),
		array('installmentNumber' => 3, 'totalPrice' => '110.35'),
		array('installmentNumber' => 6, 'totalPrice' => '115.99'))))));

	foreach (array(
		'count off the list' => array(4, $quoted),
		'failed quote'       => array(6, array('status' => 'failure', 'errorCode' => '1', 'errorMessage' => 'Sistem hatası')),
		'no answer'          => array(3, null),
	) as $case => $data) {
		$answers = array('/payment/auth' => payment_iyzico_test_success(array('paymentId' => '556', 'fraudStatus' => 1)));
		if ($data[1] !== null) $answers['/payment/iyzipos/installment'] = $data[1];
		$http = payment_iyzico_test_http($answers);

		$answer = payment_iyzico_test_authorize(payment_iyzico_test_settings(), payment_iyzico_test_payment(array('installment' => $data[0])));

		pg_assert_false($answer['success'], $case);
		pg_assert_same(lang('The selected number of installments is not offered for this card. Please choose another number of installments.'), $answer['error'], $case);
		pg_assert_same(array('/payment/iyzipos/installment'), array_column($http->posts, 'path'), $case . ': no charge sent');
	}

	// A single payment needs no quoted price.
	$http = payment_iyzico_test_http(array('/payment/auth' => payment_iyzico_test_success(array('paymentId' => '557', 'fraudStatus' => 1))));
	$answer = payment_iyzico_test_authorize(payment_iyzico_test_settings(), payment_iyzico_test_payment(array('installment' => 1)));
	pg_assert_true($answer['success']);
	pg_assert_same(1, $answer['installments']);
}

function test_payment_iyzico_installment_above_the_limit_is_refused_before_iyzico()
{
	$http = payment_iyzico_test_http();

	$answer = payment_iyzico_test_authorize(payment_iyzico_test_settings(array('installments' => '6')), payment_iyzico_test_payment(array('installment' => 9)));

	pg_assert_false($answer['success']);
	pg_assert_same(lang('Payment Installment cannot be bigger than accepted Installment!'), $answer['error']);
	pg_assert_same(array(), $http->posts);
}

function test_payment_iyzico_protected_currency_converts_every_amount()
{
	$http = payment_iyzico_test_http(array('/payment/auth' => payment_iyzico_test_success(array('paymentId' => '1', 'fraudStatus' => 1))));

	payment_iyzico_test_authorize(payment_iyzico_test_settings(array('protected_currency' => 'USD', 'protected_rate' => 0.0297)), payment_iyzico_test_payment());

	$body = $http->posts[0]['body'];
	$legacy = legacy_iyzico_payment_request(payment_iyzico_test_order(), payment_iyzico_test_lines(), 9490, 10714, 1, false, '', null, 'USD', 0.0297, 0, '1023', 7);

	pg_assert_same('USD', $body['currency']);
	pg_assert_same('2.82', $body['price']);
	pg_assert_same('3.18', $body['paidPrice']);

	// iyzico refuses a basket whose items do not add up to the price. Each
	// unit converted on its own gave 1.19 x 2 + 0.45 = 2.83 against 2.82; the
	// lines now share the converted subtotal by their weight.
	pg_assert_same(array('2.37', '0.45'), array_column($body['basketItems'], 'price'));

	unset($body['basketItems'], $legacy['basketItems']);
	pg_assert_same($legacy, payment_iyzico_test_without_conversation($body));
}

// Free goods with a delivery to pay: iyzico refuses a price of 0.00, so the
// price is the delivery, the basket its one item, an instalment charge left out.
function test_payment_iyzico_only_the_delivery_is_charged()
{
	$lines = array(array('id' => '19', 'product_name' => 'FREE', 'short_description' => 'Hediye', 'price' => '0', 'quantity' => '1'));
	$payment = payment_iyzico_test_payment(array('subtotal' => 0, 'discount' => 0, 'lines' => $lines));
	$paid = payment_iyzico_test_success(array('paymentId' => '1', 'fraudStatus' => 1));

	$http = payment_iyzico_test_http(array('/payment/auth' => $paid));
	pg_payment_iyzico_authorize_with(payment_iyzico_test_order(), 4990, $payment, payment_iyzico_test_settings(), function () {});
	$body = $http->posts[0]['body'];
	pg_assert_same(array('49.9', '49.9', array('49.9')), array($body['price'], $body['paidPrice'], array_column($body['basketItems'], 'price')));

	$quote = payment_iyzico_test_success(array('installmentDetails' => array(array('installmentPrices' => array(array('installmentNumber' => 3, 'totalPrice' => 52.0))))));
	$http = payment_iyzico_test_http(array('/payment/iyzipos/installment' => $quote, '/payment/auth' => $paid));
	pg_payment_iyzico_authorize_with(payment_iyzico_test_order(), 4990, array('installment' => 3) + $payment, payment_iyzico_test_settings(), function () {});
	$body = $http->posts[1]['body'];
	pg_assert_same(array('49.9', '52.0', array('49.9')), array($body['price'], $body['paidPrice'], array_column($body['basketItems'], 'price')), 'in instalments');

	$http = payment_iyzico_test_http();
	pg_payment_pay_with_iyzico_authorize_with(payment_iyzico_test_order(), 4990, $payment, payment_iyzico_test_settings());
	$body = $http->posts[0]['body'];
	pg_assert_same(array('49.9', '49.9', array('49.9')), array($body['price'], $body['paidPrice'], array_column($body['basketItems'], 'price')), 'Pay With Iyzico');
}

// With no exchange rate for the protected currency (the currency was deleted,
// its rate is 0) every amount converted to 0.00: iyzico was asked for a free
// payment and refused it in words the store could not trace. Nothing is sent
// and the log names the cause, on the direct payment and the 3-D Secure start.
function test_payment_iyzico_protected_currency_without_a_rate_is_refused_before_iyzico()
{
	foreach (array('direct' => false, '3-D Secure' => true) as $label => $threeds) {
		$http = payment_iyzico_test_http(array('/payment/auth' => payment_iyzico_test_success(array('paymentId' => '1', 'fraudStatus' => 1))));

		$answer = payment_iyzico_test_authorize(payment_iyzico_test_settings(array('threeds' => $threeds, 'protected_currency' => 'USD', 'protected_rate' => 0.0)), payment_iyzico_test_payment(array('installment' => 3)), $kept);

		pg_assert_false($answer['success'], $label);
		pg_assert_same(lang('Payment could not be initiated. Please try again.'), $answer['error'], $label);
		pg_assert_same(array(), $http->posts, $label . ': iyzico is not asked');
		pg_assert_same(array(), $kept, $label . ': no 3-D Secure row');
		pg_assert_same(array(lang(array('string' => 'iyzico payment for order #{var:1} was not started: the protected currency {var:2} has no exchange rate. Check it in Shipping › All Currencies.', 'vars' => array(438, 'USD')))), $answer['log'], $label);
	}
}

// The basket's items add up to the price in the protected currency, whatever
// the units and rates.
function test_payment_iyzico_protected_currency_basket_adds_up_to_the_price()
{
	$cases = array(
		array(array(array('price' => '5', 'quantity' => '3')), 3.33),
		array(array(array('price' => '3995', 'quantity' => '2'), array('price' => '1500', 'quantity' => '1')), 0.0297),
		array(array(array('price' => '1', 'quantity' => '7'), array('price' => '2', 'quantity' => '5'), array('price' => '9999', 'quantity' => '3')), 41.5),
	);

	foreach ($cases as $case) {
		list($lines, $rate) = $case;
		$subtotal = 0;

		foreach ($lines as $index => $line) {
			$lines[$index] += array('id' => (string) $index, 'short_description' => 'Line ' . $index);
			$subtotal += (int) $line['price'] * (int) $line['quantity'];
		}

		$charged = (int) round(($subtotal / 100.0) * $rate * 100);
		$sum = 0;

		foreach (pg_payment_iyzico_basket($lines, $charged) as $item) {
			$sum += (int) round((float) $item->getPrice() * 100);
		}

		pg_assert_same($charged, $sum, 'basket at rate ' . $rate);
	}
}

// A line below zero lowers the price: the lines above zero share the
// subtotal charged today, so the items add up to it (50.00 - 15.00 = 35.00).
function test_payment_iyzico_basket_shares_a_below_zero_line()
{
	$lines = array(
		array('id' => '1', 'short_description' => 'Lamp', 'price' => '5000', 'quantity' => '1'),
		array('id' => '2', 'short_description' => 'Coupon', 'price' => '-1500', 'quantity' => '1'),
	);

	$items = pg_payment_iyzico_basket($lines, 3500);

	pg_assert_same(array('35.00'), array_map(function ($item) { return $item->getPrice(); }, $items));
	pg_assert_same('1', $items[0]->getId());

	// Two lines above zero share the lowering by their weight, largest
	// remainder first: 30.00 and 10.00 less 15.00 is 25.00.
	$lines = array(
		array('id' => '1', 'short_description' => 'Lamp', 'price' => '1000', 'quantity' => '3'),
		array('id' => '2', 'short_description' => 'Coupon', 'price' => '-1500', 'quantity' => '1'),
		array('id' => '3', 'short_description' => 'Bulb', 'price' => '1000', 'quantity' => '1'),
	);

	pg_assert_same(array('18.75', '6.25'), array_map(function ($item) { return $item->getPrice(); }, pg_payment_iyzico_basket($lines, 2500)));
}

// A subscription that starts later is not charged today, so it is not in
// the basket; one that starts today or earlier is.
function test_payment_iyzico_basket_leaves_out_a_later_subscription()
{
	$lines = array(
		array('id' => '1', 'short_description' => 'Lamp', 'price' => '5000', 'quantity' => '1', 'recurring' => '0', 'recurring_start_date' => '0000-00-00'),
		array('id' => '2', 'short_description' => 'Club', 'price' => '2000', 'quantity' => '1', 'recurring' => '1', 'recurring_start_date' => '2026-12-01'),
		array('id' => '3', 'short_description' => 'Box', 'price' => '900', 'quantity' => '1', 'recurring' => '1', 'recurring_start_date' => '2026-11-24'),
	);

	$items = pg_payment_iyzico_basket($lines, 5900, '2026-11-24');

	pg_assert_same(array('1', '3'), array_map(function ($item) { return $item->getId(); }, $items));
	pg_assert_same(array('50.00', '9.00'), array_map(function ($item) { return $item->getPrice(); }, $items));
}

// A line whose share comes to nothing is left out: iyzico refuses an item
// of no price.
function test_payment_iyzico_basket_drops_an_item_of_no_share()
{
	$lines = array(
		array('id' => '1', 'short_description' => 'Lamp', 'price' => '10000', 'quantity' => '1'),
		array('id' => '2', 'short_description' => 'Pin', 'price' => '1', 'quantity' => '1'),
		array('id' => '3', 'short_description' => 'Coupon', 'price' => '-9000', 'quantity' => '1'),
	);

	$items = pg_payment_iyzico_basket($lines, 1001);

	pg_assert_same(array('10.01'), array_map(function ($item) { return $item->getPrice(); }, $items));
	pg_assert_same(array(), pg_payment_iyzico_basket($lines, 0));
}

// iyzico refuses a basket item without a name or a category. A product's
// short description may be empty, and a line whose product was deleted has
// neither the description nor the product's id: the line's SKU, then its
// order item, stand in.
function test_payment_iyzico_basket_item_always_has_a_name_and_an_id()
{
	$lines = array(
		array('order_item_id' => '51', 'id' => '1', 'product_name' => 'LAMP-1', 'short_description' => '', 'price' => '1000', 'quantity' => '2'),
		array('order_item_id' => '52', 'id' => null, 'product_name' => 'BULB-1', 'short_description' => null, 'price' => '500', 'quantity' => '1'),
		array('order_item_id' => '53', 'id' => null, 'product_name' => '', 'short_description' => null, 'price' => '500', 'quantity' => '1'),
		array('order_item_id' => '54', 'id' => '4', 'product_name' => 'PEN-1', 'short_description' => '  ', 'price' => '500', 'quantity' => '1'),
	);

	$items = pg_payment_iyzico_basket($lines, 3500);

	pg_assert_same(array('2 Qty/Adet - LAMP-1', 'BULB-1', '53', 'PEN-1'), array_map(function ($item) { return $item->getName(); }, $items));
	pg_assert_same(array('LAMP-1', 'BULB-1', '53', 'PEN-1'), array_map(function ($item) { return $item->getCategory1(); }, $items));
	pg_assert_same(array('1', 'BULB-1', '53', '4'), array_map(function ($item) { return $item->getId(); }, $items));

	// A line with its description keeps it.
	$items = pg_payment_iyzico_basket(array(array('id' => '7', 'product_name' => 'CUP-1', 'short_description' => 'Cup', 'price' => '900', 'quantity' => '1')), 900);
	pg_assert_same('Cup', $items[0]->getName());
	pg_assert_same('Cup', $items[0]->getCategory1());
}

function test_payment_iyzico_threeds_start_keeps_the_row_the_return_reads()
{
	$http = payment_iyzico_test_http(array(
		'/payment/iyzipos/installment'  => payment_iyzico_test_success(array('installmentDetails' => array(array('installmentPrices' => array(
			array('installmentNumber' => 3, 'totalPrice' => '110.35')))))),
		'/payment/3dsecure/initialize' => payment_iyzico_test_success(array('threeDSHtmlContent' => base64_encode('<form id="bank"></form>'))),
	));

	$answer = payment_iyzico_test_authorize(payment_iyzico_test_settings(array('threeds' => true)), payment_iyzico_test_payment(array('installment' => 3)), $kept);

	pg_assert_same('/payment/3dsecure/initialize', $http->posts[1]['path']);
	pg_assert_same(
		legacy_iyzico_payment_request(payment_iyzico_test_order(), payment_iyzico_test_lines(), 9490, 11035, 3, true, payment_iyzico_test_payment()['return_url'], null, '', 0.0, 0, '1023', 7),
		payment_iyzico_test_without_conversation($http->posts[1]['body']));

	pg_assert_same(1, count($kept));
	pg_assert_same(array(
		'conversation_id'          => $http->posts[1]['body']['conversationId'],
		'order_id'                 => 438,
		'subtotal_cents'           => 9490,
		'discount_cents'           => 500,
		'installment_charge_cents' => 321,
		'base_total_cents'         => 10714,
	), $kept[0]);

	pg_assert_true($answer['success']);
	pg_assert_same('redirect', $answer['status']);
	pg_assert_same('<form id="bank"></form>', $answer['html']);
	pg_assert_same('', $answer['transaction_id']);
	pg_assert_same(array('installment' => 3), $answer['state'], 'the return checks the visitor\'s choice against the limit');
	pg_assert_same(array(lang(array('string' => 'The 3D Security process has been started by {var:1} {var:2} ({var:3}).', 'vars' => array('Ayşe', 'Yılmaz', 'ayse@example.com')))), $answer['log']);
}

function test_payment_iyzico_threeds_asked_by_the_visitor()
{
	$http = payment_iyzico_test_http(array('/payment/3dsecure/initialize' => payment_iyzico_test_success(array('threeDSHtmlContent' => base64_encode('<form></form>')))));

	$answer = payment_iyzico_test_authorize(payment_iyzico_test_settings(array('threeds' => false)), payment_iyzico_test_payment(array('threeds' => true)), $kept);

	pg_assert_same('/payment/3dsecure/initialize', $http->posts[0]['path']);
	pg_assert_same(10714, $kept[0]['base_total_cents']);
	pg_assert_same(0, $kept[0]['installment_charge_cents']);
	pg_assert_same('redirect', $answer['status']);
}

function test_payment_iyzico_threeds_start_failure_names_iyzicos_reason()
{
	payment_iyzico_test_http(array('/payment/3dsecure/initialize' => array('status' => 'failure', 'errorCode' => '12', 'errorMessage' => 'Kart numarası geçersizdir')));

	$answer = payment_iyzico_test_authorize(payment_iyzico_test_settings(array('threeds' => true)), payment_iyzico_test_payment(), $kept);

	pg_assert_false($answer['success']);
	pg_assert_same(lang('Payment could not be initiated. Please try again.') . ' (Kart numarası geçersizdir)', $answer['error']);
	pg_assert_same(1, count($answer['log']));
	pg_assert_contains('iyzico 3D Secure could not be started: status failure, code 12, message Kart numarası geçersizdir. Answer: {', $answer['log'][0]);
	pg_assert_same(1, count($kept), 'the row is written before iyzico is asked, as before');
}

// iyzico's words about the store's keys and cURL's about the connection are
// the shop's: a page or a 3-D Secure payment that could not be started is told in
// the site's sentence, and the log keeps them.
function test_payment_iyzico_shop_side_start_failure_is_not_shown()
{
	$cases = array(
		'the API key'   => array('1001', 'api bilgileri bulunamadı', lang('This payment method is not available.')),
		'the signature' => array('1000', 'Geçersiz imza', lang('This payment method is not available.')),
		'not reached'   => array('curl_7', 'Failed to connect to api.iyzipay.com port 443', lang('The payment service could not be reached.')),
	);

	foreach ($cases as $label => $case) {
		list($code, $message, $sentence) = $case;
		$refused = array('status' => 'failure', 'errorCode' => $code, 'errorMessage' => $message);
		payment_iyzico_test_http(array('/payment/3dsecure/initialize' => $refused, '/payment/pay-with-iyzico/initialize' => $refused));

		$answers = array(
			'3-D Secure'      => payment_iyzico_test_authorize(payment_iyzico_test_settings(array('threeds' => true)), payment_iyzico_test_payment(), $kept),
			'Pay With Iyzico' => pg_payment_answer('authorize', pg_payment_pay_with_iyzico_authorize_with(payment_iyzico_test_order(), 10714, payment_iyzico_test_payment(), payment_iyzico_test_settings())),
		);

		foreach ($answers as $way => $answer) {
			pg_assert_false($answer['success'], $label . ', ' . $way);
			pg_assert_same($sentence, $answer['error'], $label . ', ' . $way);
			pg_assert_contains($message, implode("\n", $answer['log']), $label . ', ' . $way);
		}
	}
}

function test_payment_iyzico_payment_failure_and_fraud()
{
	// A refusal is told by its code, as on the 3-D Secure return: the bank's
	// words for a reason on the card's side, no bank to turn to for any other
	// bank code, and the plain sentence for the rest. The log names the order
	// and what the payment is found by at iyzico.
	$refused_line = 'iyzico payment for order #{var:1} was not accepted: code {var:2}, group {var:3}, message {var:4} (payment {var:5}, conversation {var:6}).';
	$bank_answer_line = lang('iyzico gave no card-side reason for this refusal. The bank\'s own answer is shown on the payment\'s detail in the iyzico panel; iyzico support can say what it means.');

	$refusals = array(
		'no funds' => array(
			array('status' => 'failure', 'errorCode' => '10051', 'errorGroup' => 'NOT_SUFFICIENT_FUNDS', 'errorMessage' => 'Yetersiz bakiye'),
			lang(array('string' => 'Your bank did not approve the payment ({var:1}). Please check your card with your bank or try another card.', 'vars' => array('Yetersiz bakiye'))),
			array('10051', 'NOT_SUFFICIENT_FUNDS', 'Yetersiz bakiye', '-'),
			false),
		'an answer iyzico does not know' => array(
			array('status' => 'failure', 'errorCode' => '10202', 'errorGroup' => 'UNKNOWN', 'errorMessage' => 'Ödeme işlemi esnasında genel bir hata oluştu', 'paymentId' => '9911'),
			lang('The payment could not be taken with this card right now. Please try another card or contact us.'),
			array('10202', 'UNKNOWN', 'Ödeme işlemi esnasında genel bir hata oluştu', '9911'),
			true),
		'not a bank code' => array(
			array('status' => 'failure', 'errorCode' => '1001', 'errorMessage' => 'Api bilgileri bulunamadı'),
			lang('Payment failed. Please try again.'),
			array('1001', '-', 'Api bilgileri bulunamadı', '-'),
			false),
	);

	foreach ($refusals as $label => $refusal) {
		list($body, $error, $logged, $bank_answer) = $refusal;

		$http = payment_iyzico_test_http(array('/payment/auth' => $body));
		$failed = payment_iyzico_test_authorize(payment_iyzico_test_settings(), payment_iyzico_test_payment());

		$log = array(lang(array('string' => $refused_line, 'vars' => array(438, $logged[0], $logged[1], $logged[2], $logged[3], $http->posts[0]['body']['conversationId']))));

		if ($bank_answer) {
			$log[] = $bank_answer_line;
		}

		pg_assert_false($failed['success'], $label);
		pg_assert_same($error, $failed['error'], $label);
		pg_assert_same($log, $failed['log'], $label);
	}

	payment_iyzico_test_http(array('/payment/auth' => payment_iyzico_test_success(array('paymentId' => '77', 'fraudStatus' => -1))));
	$rejected = payment_iyzico_test_authorize(payment_iyzico_test_settings(), payment_iyzico_test_payment());

	pg_assert_false($rejected['success']);
	pg_assert_same(lang('Payment was found to be risky and rejected.'), $rejected['error']);
	pg_assert_same(array(lang(array('string' => 'iyzico rejected payment {var:1} as fraud.', 'vars' => array('77')))), $rejected['log']);

	payment_iyzico_test_http(array('/payment/auth' => payment_iyzico_test_success(array('paymentId' => '78', 'fraudStatus' => 0))));
	$review = payment_iyzico_test_authorize(payment_iyzico_test_settings(), payment_iyzico_test_payment());

	pg_assert_true($review['success'], 'a payment under review completes the order, as before');
	pg_assert_same('paid', $review['status']);
	pg_assert_same(array(lang(array('string' => 'iyzico holds payment {var:1} for a fraud review.', 'vars' => array('78')))), $review['log']);
}

/* ---------------------------------------------------------------------------
   Pay With Iyzico
   --------------------------------------------------------------------------- */

function payment_iyzico_test_pwi_state($changes = array())
{
	return array_merge(array('token' => 'tok-1', 'conversation_id' => 123456789, 'order_id' => 438, 'base_total_cents' => 10714), $changes);
}

function test_payment_iyzico_pay_with_iyzico_start_sends_the_legacy_request()
{
	$http = payment_iyzico_test_http(array('/payment/pay-with-iyzico/initialize' => payment_iyzico_test_success(array(
		'token' => 'tok-1', 'payWithIyzicoPageUrl' => 'https://sandbox-ode.iyzico.com/?token=tok-1&lang=tr'))));
	$payment = payment_iyzico_test_payment(array('return_url' => 'https://shop.example/pinegrap/express_order.php?mode=pay_with_iyzico_return&page_id=1023'));

	$answer = pg_payment_answer('authorize', pg_payment_pay_with_iyzico_authorize_with(payment_iyzico_test_order(), 10714, $payment, payment_iyzico_test_settings(array('protected_currency' => 'USD', 'protected_rate' => 0.03))));

	pg_assert_same(
		legacy_pay_with_iyzico_request(payment_iyzico_test_order(), payment_iyzico_test_lines(), 9490, 10714, $payment['return_url'], '1023', 7),
		payment_iyzico_test_without_conversation($http->posts[0]['body']),
		'base currency and unconverted prices, as before');

	pg_assert_true($answer['success']);
	pg_assert_same('redirect', $answer['status']);
	pg_assert_same('https://sandbox-ode.iyzico.com/?token=tok-1&lang=tr', $answer['redirect_url']);
	pg_assert_same(array('token' => 'tok-1', 'page_url' => $answer['redirect_url'], 'conversation_id' => $http->posts[0]['body']['conversationId'], 'order_id' => 438, 'base_total_cents' => 10714), $answer['state']);
	pg_assert_same(array(lang(array('string' => 'Pay with iyzico has been started by {var:1} {var:2} ({var:3}).', 'vars' => array('Ayşe', 'Yılmaz', 'ayse@example.com')))), $answer['log']);
}

// iyzico refuses an address without a city, and a country without provinces
// leaves billing_state empty.
function test_payment_iyzico_city_of_an_address_without_a_state()
{
	foreach (array('' => 'Berlin', '35' => '35') as $state => $city) {
		$http = payment_iyzico_test_http(array('/payment/pay-with-iyzico/initialize' => payment_iyzico_test_success(array(
			'token' => 'tok-1', 'payWithIyzicoPageUrl' => 'https://sandbox-ode.iyzico.com/?token=tok-1'))));
		$order = array_merge(payment_iyzico_test_order(), array('billing_state' => (string) $state, 'billing_city' => 'Berlin'));

		pg_payment_pay_with_iyzico_authorize_with($order, 10714, payment_iyzico_test_payment(), payment_iyzico_test_settings());

		pg_assert_same($city, $http->posts[0]['body']['buyer']['city']);
		pg_assert_same($city, $http->posts[0]['body']['billingAddress']['city']);
	}
}

function test_payment_iyzico_pay_with_iyzico_start_failure()
{
	payment_iyzico_test_http(array('/payment/pay-with-iyzico/initialize' => array('status' => 'failure', 'errorCode' => '1', 'errorMessage' => '')));

	$answer = pg_payment_answer('authorize', pg_payment_pay_with_iyzico_authorize_with(payment_iyzico_test_order(), 10714, payment_iyzico_test_payment(), payment_iyzico_test_settings()));

	pg_assert_false($answer['success']);
	pg_assert_same(lang('Payment could not be initiated. Please try again.'), $answer['error'], 'an empty message adds nothing');
	pg_assert_same(array(), $answer['state']);
	pg_assert_contains('Pay with iyzico could not be started: code 1, message . Answer: ', $answer['log'][0]);
}

function test_payment_iyzico_pay_with_iyzico_return_needs_its_token_and_order()
{
	$cases = array(
		'no token'      => array(array(), payment_iyzico_test_pwi_state(), payment_iyzico_test_order()),
		'another token' => array(array('token' => 'tok-2'), payment_iyzico_test_pwi_state(), payment_iyzico_test_order()),
		'a token array' => array(array('token' => array('tok-1')), payment_iyzico_test_pwi_state(), payment_iyzico_test_order()),
		'no state'      => array(array('token' => 'tok-1'), array(), payment_iyzico_test_order()),
		'another order' => array(array('token' => 'tok-1'), payment_iyzico_test_pwi_state(array('order_id' => 437)), payment_iyzico_test_order()),
		'no order'      => array(array('token' => 'tok-1'), payment_iyzico_test_pwi_state(), array()),
	);

	foreach ($cases as $label => $case) {
		$http = payment_iyzico_test_http();
		$answer = pg_payment_answer('complete', pg_payment_pay_with_iyzico_complete_with($case[2], 10714, $case[0], $case[1], payment_iyzico_test_settings()));

		pg_assert_false($answer['success'], $label);
		pg_assert_same(lang('Session could not be verified. Please try again.'), $answer['error'], $label);
		pg_assert_same($case[1], $answer['state'], $label . ': the wait goes on');
		pg_assert_same(array(), $http->posts, $label . ': iyzico is not asked');
		pg_assert_contains('Pay with iyzico answer does not match this order (order #', $answer['log'][0], $label);
	}
}

// The site is updated while the visitor pays on iyzico's page: the release
// before kept the payment under its own session keys, not in payment_state.
function test_payment_iyzico_pay_with_iyzico_return_finishes_a_payment_of_the_release_before()
{
	$earlier = array(
		'order_id'                         => 438,
		'pay_with_iyzico_token'            => 'tok-1',
		'pay_with_iyzico_conversation_id'  => 123456789,
		'pay_with_iyzico_order_id'         => 438,
		'pay_with_iyzico_base_total_cents' => 10714,
	);

	pg_assert_same(payment_iyzico_test_pwi_state(), pg_payment_pay_with_iyzico_earlier_state($earlier));
	pg_assert_same(array(), pg_payment_pay_with_iyzico_earlier_state(null));
	pg_assert_same(array(), pg_payment_pay_with_iyzico_earlier_state(array('order_id' => 438)));
	pg_assert_same(array(), pg_payment_pay_with_iyzico_earlier_state(array('pay_with_iyzico_token' => array('tok-1'))));

	$before = isset($_SESSION) ? $_SESSION : null;
	$_SESSION = array('ecommerce' => $earlier);
	payment_iyzico_test_http();

	// Another token: iyzico is not asked, and the wait goes on in payment_state.
	$answer = pg_payment_pay_with_iyzico_complete(payment_iyzico_test_order(), 10714, array('token' => 'tok-2'), array());
	$session = $_SESSION;

	if ($before === null) {
		unset($_SESSION);
	} else {
		$_SESSION = $before;
	}

	pg_assert_same(payment_iyzico_test_pwi_state(), $answer['state']);
	pg_assert_same(array('ecommerce' => array('order_id' => 438)), $session, 'the earlier keys are used once');
}

// An install in a subfolder takes such a payment over from the session of
// before the update (session_payment_bridge.php). It brings the state only:
// the posted token is still compared with it.
function test_payment_iyzico_pay_with_iyzico_return_checks_the_token_of_a_payment_taken_over()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/session_payment_bridge.php');

	$old = array('ecommerce' => array(
		'order_id'                         => 438,
		'pay_with_iyzico_token'            => 'tok-of-another-payment',
		'pay_with_iyzico_conversation_id'  => 123456789,
		'pay_with_iyzico_order_id'         => 438,
		'pay_with_iyzico_base_total_cents' => 10714,
	));

	foreach (array('order_preview.php', 'express_order.php') as $script) {
		$payment = pg_session_payment_find($old, $script, 'pay_with_iyzico', 0);
		$before = isset($_SESSION) ? $_SESSION : null;
		$_SESSION = $payment['carry'];
		$http = payment_iyzico_test_http();
		$answer = pg_payment_pay_with_iyzico_complete(payment_iyzico_test_order(), 10714, array('token' => 'tok-1'), array());

		if ($before === null) {
			unset($_SESSION);
		} else {
			$_SESSION = $before;
		}

		pg_assert_false($answer['success'], $script);
		pg_assert_same(lang('Session could not be verified. Please try again.'), $answer['error'], $script);
		pg_assert_same(array(), $http->posts, $script . ': iyzico is not asked');
	}
}

function test_payment_iyzico_pay_with_iyzico_return_takes_the_payment()
{
	$http = payment_iyzico_test_http(array('/payment/iyzipos/checkoutform/auth/ecom/detail' => payment_iyzico_test_success(array(
		'paymentId' => '9001', 'installment' => 1, 'paidPrice' => 107.14))));

	$answer = pg_payment_answer('complete', pg_payment_pay_with_iyzico_complete_with(payment_iyzico_test_order(), 10714, array('token' => 'tok-1'), payment_iyzico_test_pwi_state(), payment_iyzico_test_settings()));

	pg_assert_same(legacy_pay_with_iyzico_retrieve_request(123456789, 'tok-1'), $http->posts[0]['body']);
	pg_assert_true($answer['success']);
	pg_assert_same('paid', $answer['status']);
	pg_assert_same('9001', $answer['transaction_id']);
	pg_assert_same(array(), $answer['state'], 'the wait ends');
	pg_assert_same(
		array('total' => 10714, 'installment_charge' => 0, 'total_without_installment_charge' => 0, 'payment_installment' => 1),
		pg_payment_checkout_totals($answer, 10714));
	pg_assert_same(array(lang(array('string' => 'Pay with iyzico has been completed by {var:1} {var:2} ({var:3}).', 'vars' => array('Ayşe', 'Yılmaz', 'ayse@example.com')))), $answer['log']);
}

// iyzico answers the request with success and tells the payment's own result
// in paymentStatus: a card refused on its page (FAILURE) or a 3-D Secure the
// buyer never finished (INIT_THREEDS) still carries a payment id and a price.
function test_payment_iyzico_pay_with_iyzico_return_needs_a_successful_payment()
{
	$cases = array(
		'refused on the page' => array('FAILURE', array('errorCode' => '10051', 'errorMessage' => 'Kart limiti yetersiz')),
		'3-D Secure unfinished' => array('INIT_THREEDS', array()),
		'callback only'       => array('CALLBACK_THREEDS', array()),
	);

	foreach ($cases as $label => $case) {
		$http = payment_iyzico_test_http(array('/payment/iyzipos/checkoutform/auth/ecom/detail' => payment_iyzico_test_success(array_merge(array(
			'paymentId' => '9005', 'installment' => 1, 'paidPrice' => 107.14, 'paymentStatus' => $case[0]), $case[1]))));

		$answer = pg_payment_answer('complete', pg_payment_pay_with_iyzico_complete_with(payment_iyzico_test_order(), 10714, array('token' => 'tok-1'), payment_iyzico_test_pwi_state(), payment_iyzico_test_settings()));

		pg_assert_false($answer['success'], $label . ': not paid');
		pg_assert_same(lang('Payment could not be verified. Please try again.'), $answer['error'], $label);
		pg_assert_same(1, count($http->posts), $label . ': nothing to cancel');
		pg_assert_contains('9005', $answer['log'][0], $label);
		pg_assert_contains($case[0], $answer['log'][0], $label);
	}

	payment_iyzico_test_http(array('/payment/iyzipos/checkoutform/auth/ecom/detail' => payment_iyzico_test_success(array(
		'paymentId' => '9006', 'installment' => 1, 'paidPrice' => 107.14, 'paymentStatus' => 'SUCCESS'))));
	$answer = pg_payment_answer('complete', pg_payment_pay_with_iyzico_complete_with(payment_iyzico_test_order(), 10714, array('token' => 'tok-1'), payment_iyzico_test_pwi_state(), payment_iyzico_test_settings()));
	pg_assert_true($answer['success'], 'SUCCESS is paid');
}

function test_payment_iyzico_pay_with_iyzico_return_reads_the_fraud_status()
{
	payment_iyzico_test_http(array('/payment/iyzipos/checkoutform/auth/ecom/detail' => payment_iyzico_test_success(array(
		'paymentId' => '9007', 'installment' => 1, 'paidPrice' => 107.14, 'paymentStatus' => 'SUCCESS', 'fraudStatus' => -1))));
	$answer = pg_payment_answer('complete', pg_payment_pay_with_iyzico_complete_with(payment_iyzico_test_order(), 10714, array('token' => 'tok-1'), payment_iyzico_test_pwi_state(), payment_iyzico_test_settings()));

	pg_assert_false($answer['success'], 'rejected as fraud');
	pg_assert_same(lang('Payment was found to be risky and rejected.'), $answer['error']);
	pg_assert_same(array(lang(array('string' => 'iyzico rejected payment {var:1} as fraud.', 'vars' => array('9007')))), $answer['log']);

	payment_iyzico_test_http(array('/payment/iyzipos/checkoutform/auth/ecom/detail' => payment_iyzico_test_success(array(
		'paymentId' => '9008', 'installment' => 1, 'paidPrice' => 107.14, 'paymentStatus' => 'SUCCESS', 'fraudStatus' => 0))));
	$answer = pg_payment_answer('complete', pg_payment_pay_with_iyzico_complete_with(payment_iyzico_test_order(), 10714, array('token' => 'tok-1'), payment_iyzico_test_pwi_state(), payment_iyzico_test_settings()));

	pg_assert_true($answer['success'], 'held for review, paid');
	pg_assert_same(lang(array('string' => 'iyzico holds payment {var:1} for a fraud review.', 'vars' => array('9008'))), $answer['log'][0]);
}

function test_payment_iyzico_pay_with_iyzico_installment_charge()
{
	payment_iyzico_test_http(array('/payment/iyzipos/checkoutform/auth/ecom/detail' => payment_iyzico_test_success(array(
		'paymentId' => '9002', 'installment' => 6, 'paidPrice' => 115.99))));

	$answer = pg_payment_answer('complete', pg_payment_pay_with_iyzico_complete_with(payment_iyzico_test_order(), 10714, array('token' => 'tok-1'), payment_iyzico_test_pwi_state(), payment_iyzico_test_settings()));

	pg_assert_true($answer['success']);
	pg_assert_same(
		array('total' => 11599, 'installment_charge' => 885, 'total_without_installment_charge' => 10714, 'payment_installment' => 6),
		pg_payment_checkout_totals($answer, 10714));
}

function test_payment_iyzico_pay_with_iyzico_return_cancels_a_payment_for_another_total()
{
	$cases = array(
		'cart changed'             => array(10914, 107.14, 1),
		'paid less'                => array(10714, 100.00, 1),
		'single payment, paid more' => array(10714, 110.00, 1),
		'instalments, paid less'   => array(10714, 100.00, 3),
	);

	foreach ($cases as $label => $case) {
		$http = payment_iyzico_test_http(array(
			'/payment/iyzipos/checkoutform/auth/ecom/detail' => payment_iyzico_test_success(array('paymentId' => '9003', 'installment' => $case[2], 'paidPrice' => $case[1])),
			'/payment/cancel'                                => payment_iyzico_test_success(array('paymentId' => '9003')),
		));

		$answer = pg_payment_answer('complete', pg_payment_pay_with_iyzico_complete_with(payment_iyzico_test_order(), $case[0], array('token' => 'tok-1'), payment_iyzico_test_pwi_state(), payment_iyzico_test_settings()));

		pg_assert_false($answer['success'], $label);
		pg_assert_same(lang('The order total changed while the payment was being verified. The payment was cancelled. Please review your order and try again.'), $answer['error'], $label);
		pg_assert_same('/payment/cancel', $http->posts[1]['path'], $label);
		pg_assert_same(legacy_iyzico_void_request('9003', 123456789, 'Order total changed during Pay with Iyzico checkout'), $http->posts[1]['body'], $label);
		pg_assert_contains('Pay with iyzico payment 9003 does not match order #438:', $answer['log'][0], $label);
		pg_assert_same(lang(array('string' => 'iyzico payment {var:1} was cancelled: {var:2}.', 'vars' => array('9003', 'Order total changed during Pay with Iyzico checkout'))), $answer['log'][1], $label);
	}
}

function test_payment_iyzico_pay_with_iyzico_refused_cancel_asks_for_a_manual_refund()
{
	payment_iyzico_test_http(array(
		'/payment/iyzipos/checkoutform/auth/ecom/detail' => payment_iyzico_test_success(array('paymentId' => '9004', 'installment' => 1, 'paidPrice' => 99.00)),
		'/payment/cancel'                                => array('status' => 'failure', 'errorMessage' => 'İptal süresi geçti'),
	));

	$answer = pg_payment_answer('complete', pg_payment_pay_with_iyzico_complete_with(payment_iyzico_test_order(), 10714, array('token' => 'tok-1'), payment_iyzico_test_pwi_state(), payment_iyzico_test_settings()));

	pg_assert_same(lang(array('string' => 'iyzico payment {var:1} could not be cancelled ({var:2}). MANUAL REFUND REQUIRED. Gateway message: {var:3}', 'vars' => array('9004', 'Order total changed during Pay with Iyzico checkout', 'İptal süresi geçti'))), $answer['log'][1]);
}

function test_payment_iyzico_pay_with_iyzico_unverified_payment()
{
	payment_iyzico_test_http(array('/payment/iyzipos/checkoutform/auth/ecom/detail' => array('status' => 'failure', 'errorCode' => '5', 'errorMessage' => 'Token bulunamadı')));

	$answer = pg_payment_answer('complete', pg_payment_pay_with_iyzico_complete_with(payment_iyzico_test_order(), 10714, array('token' => 'tok-1'), payment_iyzico_test_pwi_state(), payment_iyzico_test_settings()));

	pg_assert_false($answer['success']);
	pg_assert_same(lang('Payment could not be verified. Please try again.'), $answer['error']);
	pg_assert_same(array(), $answer['state'], 'asked once, the wait ends as before');
	pg_assert_same(array(lang(array('string' => 'Pay with iyzico payment was not accepted: code {var:1}, message {var:2}', 'vars' => array('5', 'Token bulunamadı')))), $answer['log']);
}

/* ---------------------------------------------------------------------------
   Refund and cancel
   --------------------------------------------------------------------------- */

function test_payment_iyzico_refund_sends_the_legacy_amount_base_refund()
{
	foreach (array(1250 => 12.5, 1200 => 12.0, 1999 => 19.99, 10714 => 107.14) as $hundredths => $legacy_amount) {
		$http = payment_iyzico_test_http(array('/v2/payment/refund' => payment_iyzico_test_success(array('paymentId' => 'r-' . $hundredths))));

		$answer = pg_payment_answer('refund', pg_payment_iyzico_refund_with(payment_iyzico_test_order(), $hundredths, payment_iyzico_test_settings()));

		pg_assert_same('/v2/payment/refund', $http->posts[0]['path']);
		pg_assert_same(legacy_iyzico_refund_request('24680', $legacy_amount), payment_iyzico_test_without_conversation($http->posts[0]['body']), (string) $hundredths);
		pg_assert_true($answer['success']);
		pg_assert_same('refunded', $answer['status']);
		pg_assert_same($hundredths, $answer['amount']);
		pg_assert_same('r-' . $hundredths, $answer['refund_reference']);
	}

	payment_iyzico_test_http(array('/v2/payment/refund' => array('status' => 'failure', 'errorMessage' => 'İade tutarı fazla')));
	$refused = pg_payment_answer('refund', pg_payment_iyzico_refund_with(payment_iyzico_test_order(), 99999, payment_iyzico_test_settings()));

	pg_assert_false($refused['success']);
	pg_assert_same('İade tutarı fazla', $refused['error']);
}

// The body of one function of the drivers' file, for the wrappers that read
// the store's settings and cannot be called with other ones.
function payment_iyzico_test_function_source($name)
{
	$function = new ReflectionFunction($name);
	$lines = file($function->getFileName());

	return implode('', array_slice($lines, $function->getStartLine() - 1, $function->getEndLine() - $function->getStartLine() + 1));
}

// iyzico with a payment taken in $currency behind the refund: the answers of
// the payment detail and of the refund. The detail names the asked payment.
function payment_iyzico_test_refund_http($currency, $detail = array())
{
	return payment_iyzico_test_http(array(
		'/payment/detail'    => payment_iyzico_test_success(array_merge(array('paymentId' => '24680', 'paymentStatus' => 'SUCCESS', 'currency' => $currency), $detail)),
		'/v2/payment/refund' => payment_iyzico_test_success(array('paymentId' => 'r-1')),
	));
}

// The addresses asked, in order.
function payment_iyzico_test_paths($http)
{
	return array_map(function ($post) { return $post['path']; }, $http->posts);
}

function payment_iyzico_test_other_currency_sentence($currency)
{
	return lang(array(
		'string' => 'Card payments are taken in the protected currency ({var:1}), so this refund cannot be sent from here. Refund it in the iyzico panel, then record it on the order\'s return request with "Record a refund made another way"; the order screen has no place to record it.',
		'vars'   => array($currency)));
}

function payment_iyzico_test_unknown_currency_sentence($reason)
{
	return lang(array(
		'string' => 'iyzico did not say which currency this payment was taken in ({var:1}), so no refund was sent. Try again later. If it stays so, refund it in the iyzico panel, then record it on the order\'s return request with "Record a refund made another way"; the order screen has no place to record it.',
		'vars'   => array($reason)));
}

function test_payment_iyzico_card_refund_in_another_currency_is_not_sent()
{
	// The card was charged in USD (10714 hundredths at 0.0297 is 3.18 USD):
	// iyzico reads a refund's price in that currency, so 20.00 TRY must not
	// go out as 20.00.
	$protected = array('protected_currency' => 'USD', 'protected_rate' => 0.0297);
	$cases = array(
		'the protected currency is on'                 => array(array(), $protected),
		'the protected currency was turned off since'  => array(array(), array()),
		'the base moved to EUR, the order says TRY'    => array(array('charged_currency' => 'TRY'), array('currency' => 'EUR') + $protected),
		'the base moved to the protected currency'     => array(array('charged_currency' => 'TRY'), array('currency' => 'USD')),
	);

	foreach ($cases as $label => $case) {
		$http = payment_iyzico_test_refund_http('USD');

		$answer = pg_payment_answer('refund', pg_payment_iyzico_card_refund_with($case[0] + payment_iyzico_test_order(), 2000, payment_iyzico_test_settings($case[1])));

		pg_assert_same(array('/payment/detail'), payment_iyzico_test_paths($http), $label . ': only the question is sent');
		pg_assert_false($answer['success'], $label);
		pg_assert_false($answer['unclear'], $label . ': a refusal, no money moved');
		pg_assert_same(payment_iyzico_test_other_currency_sentence('USD'), $answer['error'], $label);
		pg_assert_same(array(), $answer['raw'], 'iyzico refused nothing: no words of its own for the log');
	}

	// The sentence names the return screen's choice for a refund made outside
	// the driver; it has to be the label that screen draws.
	pg_assert_contains("h(lang('Record a refund made another way'))", (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_return.php'), 'the return screen records a refund made in the iyzico panel');
}

function test_payment_iyzico_card_refund_in_the_payments_currency_is_sent()
{
	$protected = array('protected_currency' => 'USD', 'protected_rate' => 0.0297);
	$cases = array(
		'a base order'                                      => array(array(), array(), 'TRY'),
		'charged before the protected currency was on'      => array(array(), $protected, 'TRY'),
		'a market\'s order'                                 => array(array('charged_currency' => 'EUR'), $protected, 'EUR'),
		'the base moved, the order says the old one'        => array(array('charged_currency' => 'TRY'), array('currency' => 'USD'), 'TRY'),
		'iyzico\'s code in lower case'                      => array(array(), array(), 'try'),
	);

	foreach ($cases as $label => $case) {
		$http = payment_iyzico_test_refund_http($case[2]);

		$answer = pg_payment_answer('refund', pg_payment_iyzico_card_refund_with($case[0] + payment_iyzico_test_order(), 1250, payment_iyzico_test_settings($case[1])));

		pg_assert_same(array('/payment/detail', '/v2/payment/refund'), payment_iyzico_test_paths($http), $label);
		pg_assert_same('24680', $http->posts[0]['body']['paymentId'], 'asked by the payment id kept on the order');
		pg_assert_false(isset($http->posts[0]['body']['paymentConversationId']), 'and by nothing else');
		pg_assert_same(legacy_iyzico_refund_request('24680', 12.5), payment_iyzico_test_without_conversation($http->posts[1]['body']), $label);
		pg_assert_true($answer['success'], $label);
		pg_assert_same('r-1', $answer['refund_reference'], $label);
	}
}

function test_payment_iyzico_card_refund_of_an_unknown_currency_is_not_sent()
{
	$no_answer = lang('no answer');
	$success = payment_iyzico_test_success(array('paymentId' => '24680'));
	$cases = array(
		'nothing came back'      => array('', $no_answer),
		'a gateway\'s page'      => array('<html>502 Bad Gateway</html>', $no_answer),
		'a timeout'              => array(array('status' => 'failure', 'errorCode' => 'curl_28', 'errorMessage' => 'cURL: Operation timed out'), 'cURL: Operation timed out'),
		'iyzico refuses'         => array(array('status' => 'failure', 'errorCode' => '5085', 'errorMessage' => 'Ödeme bulunamadı'), 'Ödeme bulunamadı'),
		'a refusal with a code'  => array(array('status' => 'failure', 'errorCode' => '5085', 'currency' => 'TRY'), $no_answer),
		'no currency'            => array($success, $no_answer),
		'an empty currency'      => array(array('currency' => '') + $success, $no_answer),
		'not a currency'         => array(array('currency' => 'LIRA') + $success, $no_answer),
		'another payment'        => array(array('paymentId' => '99999', 'currency' => 'TRY') + $success, $no_answer),
	);

	foreach ($cases as $label => $case) {
		$http = payment_iyzico_test_http(array('/payment/detail' => $case[0], '/v2/payment/refund' => payment_iyzico_test_success(array('paymentId' => 'r-1'))));

		$answer = pg_payment_answer('refund', pg_payment_iyzico_card_refund_with(payment_iyzico_test_order(), 2000, payment_iyzico_test_settings()));

		pg_assert_same(array('/payment/detail'), payment_iyzico_test_paths($http), $label);
		pg_assert_false($answer['success'], $label);
		pg_assert_false($answer['unclear'], $label . ': reading moves no money, so the refund can be asked for again');
		pg_assert_same(payment_iyzico_test_unknown_currency_sentence($case[1]), $answer['error'], $label);
	}

	// An order that names no payment has nothing to be asked with.
	$http = payment_iyzico_test_refund_http('TRY');
	$answer = pg_payment_answer('refund', pg_payment_iyzico_card_refund_with(array('transaction_id' => ' ') + payment_iyzico_test_order(), 2000, payment_iyzico_test_settings()));
	pg_assert_same(array(), $http->posts);
	pg_assert_false($answer['success']);
}

function test_payment_iyzico_pay_with_iyzico_refund_ignores_the_protected_currency()
{
	// Pay With Iyzico is always taken in the base currency, whatever the
	// card's protected currency.
	$settings = payment_iyzico_test_settings(array('protected_currency' => 'USD'));
	$http = payment_iyzico_test_http(array('/v2/payment/refund' => payment_iyzico_test_success(array('paymentId' => 'r-2000'))));

	$answer = pg_payment_answer('refund', pg_payment_iyzico_refund_with(payment_iyzico_test_order(), 2000, $settings));

	pg_assert_same(legacy_iyzico_refund_request('24680', 20.0), payment_iyzico_test_without_conversation($http->posts[0]['body']));
	pg_assert_true($answer['success']);

	// After a move of the base the order keeps its old figures and says their
	// currency, the one the payment was taken in: the same request.
	$http = payment_iyzico_test_http(array('/v2/payment/refund' => payment_iyzico_test_success(array('paymentId' => 'r-2000'))));
	$answer = pg_payment_answer('refund', pg_payment_iyzico_refund_with(array('charged_currency' => 'TRY') + payment_iyzico_test_order(), 2000, payment_iyzico_test_settings(array('currency' => 'USD'))));
	pg_assert_same(array('/v2/payment/refund'), payment_iyzico_test_paths($http));
	pg_assert_same(legacy_iyzico_refund_request('24680', 20.0), payment_iyzico_test_without_conversation($http->posts[0]['body']));
	pg_assert_true($answer['success']);

	pg_assert_contains('pg_payment_iyzico_card_refund_with(', payment_iyzico_test_function_source('pg_payment_iyzico_refund'), 'the card driver refunds only in the payment\'s currency');
	pg_assert_contains('pg_payment_iyzico_refund_with(', payment_iyzico_test_function_source('pg_payment_pay_with_iyzico_refund'));
	pg_assert_false(strpos(payment_iyzico_test_function_source('pg_payment_pay_with_iyzico_refund'), 'card_refund') !== false, 'Pay With Iyzico refunds without it');
}

function test_payment_iyzico_cancel_sends_the_legacy_cancel()
{
	$http = payment_iyzico_test_http(array('/payment/cancel' => payment_iyzico_test_success(array('paymentId' => ''))));

	$answer = pg_payment_answer('cancel', pg_payment_iyzico_cancel_with(payment_iyzico_test_order(), '24680', payment_iyzico_test_settings()));

	pg_assert_same(legacy_iyzico_cancel_request(payment_iyzico_test_order(), 'Müşteri vazgeçti'), payment_iyzico_test_without_conversation($http->posts[0]['body']));
	pg_assert_true(preg_match('/^438-[0-9]+$/', $http->posts[0]['body']['conversationId']) === 1, 'order id and time');
	pg_assert_true($answer['success']);
	pg_assert_same('cancelled', $answer['status']);
	pg_assert_same('24680', $answer['refund_reference'], 'the payment id when iyzico gives none back');

	$order = payment_iyzico_test_order();
	$order['cancellation_reason'] = '';
	$http = payment_iyzico_test_http(array('/payment/cancel' => array('status' => 'failure')));
	$refused = pg_payment_answer('cancel', pg_payment_iyzico_cancel_with($order, '24680', payment_iyzico_test_settings()));

	pg_assert_false(isset($http->posts[0]['body']['description']), 'no reason, no description');
	pg_assert_false($refused['success']);
	pg_assert_same(lang('The payment was not accepted.'), $refused['error']);
}

/* ---------------------------------------------------------------------------
   Checkout helpers
   --------------------------------------------------------------------------- */

function test_payment_iyzico_drivers_are_shipped()
{
	pg_assert_same('iyzico', pg_payment_driver_for_gateway('Iyzipay'));
	pg_assert_same('pay_with_iyzico', pg_payment_driver_for_method('Pay With Iyzico'));
	pg_assert_same('config', pg_payment_driver('iyzico')['settings']);
	pg_assert_same('config', pg_payment_driver('pay_with_iyzico')['settings']);
	pg_assert_same(array('stored_card_renewals'), array_column(pg_payment_fields('iyzico'), 'name'), 'the config columns stay the settings; only the renewals switch is the driver\'s own');
	pg_assert_same('switch', pg_payment_fields('iyzico')[0]['type']);
	pg_assert_same('', pg_payment_fields('iyzico')[0]['default'], 'off until the merchant has iyzico\'s approval');
	pg_assert_same(array(), pg_payment_fields('pay_with_iyzico'));
	pg_assert_false(strpos(pg_payment_settings_gateway_options('Iyzipay'), 'Iyzipay') !== false, 'the gateway list already has Iyzipay');

	pg_assert_true(pg_payment_can('iyzico', 'authorize'));
	pg_assert_true(pg_payment_can('iyzico', 'complete'), 'the card driver finishes the 3-D Secure return');
	pg_assert_true(pg_payment_can('iyzico', 'threeds'));
	pg_assert_true(pg_payment_can('pay_with_iyzico', 'complete'));
	pg_assert_true(pg_payment_can('iyzico', 'installments'));
	pg_assert_true(pg_payment_can('iyzico', 'refund'));
	pg_assert_true(pg_payment_can('pay_with_iyzico', 'cancel'));

	$addon = pg_payment_driver_definition_normalize('addonpay', array('label' => 'Add-on', 'kind' => 'card', 'gateway' => 'Add-on', 'file' => '/srv/addon.php', 'settings' => 'config'), '');
	pg_assert_same('connect', $addon['settings'], 'an add-on keeps its settings in connect_apps');
}

function test_payment_iyzico_checkout_driver_choice()
{
	pg_assert_same('iyzico', pg_payment_checkout_driver('Credit/Debit Card', 'Iyzipay', ''));
	pg_assert_same('iyzico', pg_payment_checkout_driver('Credit/Debit Card', 'Iyzipay', 'iyzipay_threedsecure_return'), 'the bank\'s return goes to the driver');
	pg_assert_same('Credit/Debit Card', pg_payment_return_method('iyzipay_threedsecure_return'));
	pg_assert_same('pay_with_iyzico', pg_payment_checkout_driver('Pay With Iyzico', 'Iyzipay', ''));
	pg_assert_same('pay_with_iyzico', pg_payment_checkout_driver('Pay With Iyzico', 'Stripe', 'pay_with_iyzico_return'));
	pg_assert_same('', pg_payment_checkout_driver('Credit/Debit Card', 'Stripe', ''), 'a legacy gateway');
	pg_assert_same('', pg_payment_checkout_driver('Credit/Debit Card', '', ''), 'no gateway');
	pg_assert_same('', pg_payment_checkout_driver('Offline Payment', 'Iyzipay', ''));
	pg_assert_same('', pg_payment_checkout_driver('PayPal Express Checkout', 'Iyzipay', 'paypal_express_checkout_return'));

	pg_assert_same('iyzipay_threedsecure_return', pg_payment_return_mode('iyzico'));
	pg_assert_same('pay_with_iyzico_return', pg_payment_return_mode('pay_with_iyzico'));
	pg_assert_same('', pg_payment_return_mode('nosuchdriver'));
}

function test_payment_iyzico_checkout_totals_without_an_amount()
{
	pg_assert_same(
		array('total' => 5000, 'installment_charge' => 0, 'total_without_installment_charge' => 0, 'payment_installment' => 1),
		pg_payment_checkout_totals(pg_payment_answer('authorize', array('success' => true, 'status' => 'paid')), 5000));
	pg_assert_same(
		array('total' => 5000, 'installment_charge' => 0, 'total_without_installment_charge' => 0, 'payment_installment' => 1),
		pg_payment_checkout_totals(pg_payment_answer('authorize', array('success' => true, 'status' => 'paid', 'amount' => 4000, 'installments' => -2)), 5000),
		'less than the total charges nothing extra');
}

/* ---------------------------------------------------------------------------
   The bundled SDK
   --------------------------------------------------------------------------- */

// The SDK under includes/iyzipay-php asks for PHP 7.4 and the product runs on
// 7.1 and up. A typed property (7.4) is a parse error on 7.1-7.3 as soon as
// the autoloader loads its class, and PHP 7.1 reads an "object" parameter type
// (7.2) as a class named "object": the refund stopped at the first and every
// iyzico answer failed to map at the second. Neither shows on the PHP version
// CI runs, and tools/lint.php skips the folder.
function test_payment_iyzico_sdk_keeps_to_php_7_1()
{
	$typed = array();
	$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR . '/includes/iyzipay-php', FilesystemIterator::SKIP_DOTS));

	foreach ($files as $file) {
		if (substr($file->getFilename(), -4) !== '.php') {
			continue;
		}

		// A property declaration with a type between its modifiers and its name.
		preg_match_all(
			'/^[ \t]*(?:(?:public|protected|private|var|static|readonly)[ \t]+)+(?!(?:function|const|public|protected|private|var|static|readonly|abstract|final)\b)\??[\w\\\\|&]+[ \t]+\$\w+/m',
			(string) file_get_contents($file->getPathname()),
			$matches);

		foreach ($matches[0] as $declaration) {
			$typed[] = $file->getFilename() . ': ' . trim($declaration);
		}
	}

	pg_assert_same(array(), $typed, 'typed properties in the SDK');

	$type = (new ReflectionMethod('Iyzipay\Model\Mapper\AmountBaseRefundMapper', 'mapAmountBaseRefundFrom'))->getParameters()[1]->getType();

	pg_assert_same('stdClass', ($type instanceof ReflectionNamedType) ? $type->getName() : '', 'the refund mapper takes the decoded answer as \stdClass, not object');
}

/* ---------------------------------------------------------------------------
   Stored-card renewals
   --------------------------------------------------------------------------- */

function payment_iyzico_test_subscription($changes = array())
{
	return array_merge(array(
		'id'         => 61,
		'user_id'    => 7,
		'product_id' => 44,
		'amount'     => 17688,
		'currency'   => 'TRY',
		'card_ref'   => 'ukey-1|ctok-1',
		'order'      => payment_iyzico_test_order(),
	), $changes);
}

function payment_iyzico_test_card_list($tokens)
{
	$cards = array();

	foreach ($tokens as $token => $last4) {
		$cards[] = array('cardToken' => $token, 'lastFourDigits' => $last4, 'cardAlias' => 'Kart');
	}

	return payment_iyzico_test_success(array('cardUserKey' => 'ukey-1', 'cardDetails' => $cards));
}

function test_payment_iyzico_renewals_capability_follows_the_setting()
{
	pg_assert_same(array('installments', 'partial_refund', 'threeds', 'order_currency'), pg_payment_iyzico_capabilities_with(false));
	pg_assert_same('', pg_payment_recurring_mode_declared(pg_payment_iyzico_capabilities_with(false)), 'off: no subscriptions through iyzico');
	pg_assert_same('store', pg_payment_recurring_mode_declared(pg_payment_iyzico_capabilities_with(true)), 'on: the store runs them');
	pg_assert_same(array('installments', 'recurring', 'partial_refund', 'threeds', 'order_currency'), pg_payment_capabilities_normalize(pg_payment_iyzico_capabilities_with(true)));

	pg_assert_false(pg_payment_iyzico_stored_card_renewals(), 'no stored setting: off');
	pg_assert_same('', pg_payment_recurring_mode('iyzico'));
	pg_assert_same('', pg_payment_recurring_mode('pay_with_iyzico'));

	foreach (array('charge_renewal', 'update_card', 'subscription_cancel') as $operation) {
		pg_assert_true(pg_payment_can('iyzico', $operation), $operation);
		pg_assert_false(pg_payment_can('pay_with_iyzico', $operation), 'Pay with iyzico has no ' . $operation);
	}
}

function test_payment_iyzico_first_payment_registers_the_card_and_answers_it()
{
	$http = payment_iyzico_test_http(array('/payment/auth' => payment_iyzico_test_success(array(
		'paymentId' => '24681', 'fraudStatus' => 1, 'lastFourDigits' => '0008', 'cardUserKey' => 'ukey-1', 'cardToken' => 'ctok-1'))));

	$answer = payment_iyzico_test_authorize(payment_iyzico_test_settings(), payment_iyzico_test_payment(array('recurring' => true)));

	pg_assert_same(1, $http->posts[0]['body']['paymentCard']['registerCard'], 'a recurring line registers the card');
	pg_assert_true($answer['success']);
	pg_assert_same('ukey-1|ctok-1', $answer['card_ref'], 'card user key and token, for the caller to seal');
	pg_assert_same('0008', $answer['card_last4']);
	pg_assert_same(array(), $answer['log'], 'the token is never logged');

	$http = payment_iyzico_test_http(array('/payment/auth' => payment_iyzico_test_success(array('paymentId' => '24682', 'fraudStatus' => 1))));
	$plain = payment_iyzico_test_authorize(payment_iyzico_test_settings(), payment_iyzico_test_payment());

	pg_assert_same(0, $http->posts[0]['body']['paymentCard']['registerCard']);
	pg_assert_same('', $plain['card_ref'], 'no stored card, no card_ref');
}

function test_payment_iyzico_card_ref_shape()
{
	pg_assert_same('a|b', pg_payment_iyzico_card_ref(' a ', 'b'));
	pg_assert_same('', pg_payment_iyzico_card_ref('a', ''), 'both halves are needed');
	pg_assert_same('', pg_payment_iyzico_card_ref('a|x', 'b'), 'the separator is never inside a half');
	pg_assert_same('', pg_payment_iyzico_card_ref(str_repeat('k', 100), str_repeat('t', 60)), 'longer than a card_ref may be');
	pg_assert_same(array('ukey-1', 'ctok-1'), pg_payment_iyzico_card_ref_parts('ukey-1|ctok-1'));
	pg_assert_same(null, pg_payment_iyzico_card_ref_parts('ctok-1'));
	pg_assert_same(null, pg_payment_iyzico_card_ref_parts(''));

	// What the checkout keeps is the sealed form only: the plain pair is refused.
	pg_assert_same(null, pg_subscription_row_from_order_line(array('id' => 1), array('id' => 2, 'price' => 100), 'iyzico', 'monthly', 'TRY', 'ukey-1|ctok-1', '0008', time()));
}

function test_payment_iyzico_renewal_charges_the_stored_card()
{
	$http = payment_iyzico_test_http(array(
		'/cardstorage/cards' => payment_iyzico_test_card_list(array('ctok-1' => '0008')),
		'/payment/auth'      => payment_iyzico_test_success(array('paymentId' => '99001', 'fraudStatus' => 1, 'lastFourDigits' => '0008', 'cardAssociation' => 'MASTER_CARD')),
	));

	$answer = pg_payment_answer('charge_renewal', pg_payment_iyzico_charge_renewal_with(payment_iyzico_test_subscription(), payment_iyzico_test_settings()));

	pg_assert_same(array('/cardstorage/cards', '/payment/auth'), array_column($http->posts, 'path'));
	pg_assert_same('ukey-1', $http->posts[0]['body']['cardUserKey']);

	$body = $http->posts[1]['body'];
	pg_assert_same(array('cardToken' => 'ctok-1', 'cardUserKey' => 'ukey-1'), $body['paymentCard'], 'the stored card only: no number, no CVC, no registration');
	pg_assert_same('176.88', $body['price']);
	pg_assert_same('176.88', $body['paidPrice']);
	pg_assert_same('TRY', $body['currency']);
	pg_assert_same(1, $body['installment']);
	pg_assert_same('SUBSCRIPTION', $body['paymentGroup']);
	pg_assert_same('subscription-61', $body['basketId']);
	pg_assert_false(isset($body['callbackUrl']), 'no 3-D Secure');
	pg_assert_same('7', $body['buyer']['id']);
	pg_assert_same('ayse@example.com', $body['buyer']['email']);
	pg_assert_same('176.88', $body['basketItems'][0]['price']);

	pg_assert_true($answer['success']);
	pg_assert_same('paid', $answer['status']);
	pg_assert_same('99001', $answer['transaction_id']);
	pg_assert_same(17688, $answer['amount']);
	pg_assert_same('', $answer['card_ref'], 'the same card: nothing new to keep');
}

function test_payment_iyzico_renewal_in_the_protected_currency()
{
	$http = payment_iyzico_test_http(array(
		'/cardstorage/cards' => payment_iyzico_test_card_list(array('ctok-1' => '0008')),
		'/payment/auth'      => payment_iyzico_test_success(array('paymentId' => '99002', 'fraudStatus' => 1)),
	));

	$answer = pg_payment_answer('charge_renewal', pg_payment_iyzico_charge_renewal_with(
		payment_iyzico_test_subscription(array('amount' => 1000, 'currency' => 'USD')),
		payment_iyzico_test_settings(array('currency' => 'USD', 'protected_currency' => 'TRY', 'protected_rate' => 41.5))));

	pg_assert_same('415.0', $http->posts[1]['body']['paidPrice'], 'the SDK trims the zeros');
	pg_assert_same('TRY', $http->posts[1]['body']['currency']);
	pg_assert_same(1000, $answer['amount'], 'the store records its own amount');

	payment_iyzico_test_http();
	$no_rate = pg_payment_iyzico_charge_renewal_with(payment_iyzico_test_subscription(array('currency' => 'USD')),
		payment_iyzico_test_settings(array('currency' => 'USD', 'protected_currency' => 'TRY', 'protected_rate' => 0.0)));
	pg_assert_false($no_rate['success']);
}

function test_payment_iyzico_renewal_follows_a_replaced_card()
{
	$http = payment_iyzico_test_http(array(
		'/cardstorage/cards' => payment_iyzico_test_card_list(array('ctok-2' => '4242')),
		'/payment/auth'      => payment_iyzico_test_success(array('paymentId' => '99003', 'fraudStatus' => 1)),
	));

	$answer = pg_payment_answer('charge_renewal', pg_payment_iyzico_charge_renewal_with(payment_iyzico_test_subscription(), payment_iyzico_test_settings()));

	pg_assert_same('ctok-2', $http->posts[1]['body']['paymentCard']['cardToken'], 'the one card left in the wallet');
	pg_assert_same('ukey-1|ctok-2', $answer['card_ref'], 'answered for the caller to keep');
	pg_assert_same('4242', $answer['card_last4']);

	$http = payment_iyzico_test_http(array('/cardstorage/cards' => payment_iyzico_test_card_list(array('ctok-2' => '4242', 'ctok-3' => '1111'))));
	$unsure = pg_payment_answer('charge_renewal', pg_payment_iyzico_charge_renewal_with(payment_iyzico_test_subscription(), payment_iyzico_test_settings()));

	pg_assert_same(1, count($http->posts), 'two other cards: none is guessed, nothing charged');
	pg_assert_false($unsure['success']);
	pg_assert_false($unsure['unclear']);
}

// The customer added a card on iyzico's page and left the expired one there:
// the new one is charged, kept, and the old one deleted.
function test_payment_iyzico_renewal_takes_a_card_added_beside_the_old_one()
{
	$answers = array(
		'/cardstorage/cards' => payment_iyzico_test_card_list(array('ctok-1' => '0008', 'ctok-2' => '4242')),
		'/payment/auth'      => payment_iyzico_test_success(array('paymentId' => '99004', 'fraudStatus' => 1)),
		'/cardstorage/card'  => payment_iyzico_test_success(),
	);
	$charge = function ($changes) use ($answers) {
		$http = payment_iyzico_test_http($answers);
		$answer = pg_payment_answer('charge_renewal', pg_payment_iyzico_charge_renewal_with(payment_iyzico_test_subscription($changes), payment_iyzico_test_settings()));

		return array($http->posts, $answer);
	};

	list($posts, $answer) = $charge(array('card_page_opened' => true));
	pg_assert_same(array('/cardstorage/cards', '/payment/auth', '/cardstorage/card'), array_column($posts, 'path'));
	pg_assert_same('ctok-2', $posts[1]['body']['paymentCard']['cardToken'], 'the card the customer added');
	pg_assert_same('ukey-1|ctok-2', $answer['card_ref']);
	pg_assert_same('4242', $answer['card_last4']);
	pg_assert_same('ctok-1', $posts[2]['body']['cardToken'], 'the replaced card is deleted');

	list($posts, $answer) = $charge(array());
	pg_assert_same('ctok-1', $posts[1]['body']['paymentCard']['cardToken'], 'the card page was not opened: the stored card');
	pg_assert_same(2, count($posts), 'nothing deleted');

	list($posts, $answer) = $charge(array('card_page_opened' => true, 'cards_elsewhere' => array('ukey-1|ctok-2', '')));
	pg_assert_same('ctok-1', $posts[1]['body']['paymentCard']['cardToken'], 'the other card is another subscription\'s');

	$card = array('ukey-1', 'ctok-1');
	pg_assert_same('ctok-1', pg_payment_iyzico_changed_token($card, array('ctok-1', 'ctok-2', 'ctok-3'), array()), 'two other cards: none is guessed');
	pg_assert_same('ctok-3', pg_payment_iyzico_changed_token($card, array('ctok-1', 'ctok-2', 'ctok-3'), array('ukey-1|ctok-2')));
}

// Two subscriptions of one customer stand in one wallet: the stored card is
// gone, the other subscription's card and the new one are left.
function test_payment_iyzico_renewal_follows_a_replaced_card_beside_another_subscription()
{
	$charge = function ($tokens, $changes) {
		$http = payment_iyzico_test_http(array(
			'/cardstorage/cards' => payment_iyzico_test_card_list($tokens),
			'/payment/auth'      => payment_iyzico_test_success(array('paymentId' => '99005', 'fraudStatus' => 1)),
			'/cardstorage/card'  => payment_iyzico_test_success(),
		));
		$answer = pg_payment_answer('charge_renewal', pg_payment_iyzico_charge_renewal_with(payment_iyzico_test_subscription($changes), payment_iyzico_test_settings()));

		return array($http->posts, $answer);
	};
	$two = array('ctok-2' => '1111', 'ctok-3' => '4242');

	list($posts, $answer) = $charge($two, array('cards_elsewhere' => array('ukey-1|ctok-2')));
	pg_assert_same(array('/cardstorage/cards', '/payment/auth'), array_column($posts, 'path'), 'charged, nothing to delete');
	pg_assert_same('ctok-3', $posts[1]['body']['paymentCard']['cardToken'], 'the card no other subscription is charged to');
	pg_assert_same('ukey-1|ctok-3', $answer['card_ref']);
	pg_assert_same('4242', $answer['card_last4']);
	pg_assert_same('gone', $answer['raw']['stored_card'], 'the caller is told that the stored card left the wallet');

	$plain = array(
		'the customer removed the card and entered none' => array(array('ctok-2' => '1111'), array('ukey-1|ctok-2')),
		'every card left is another subscription\'s'      => array($two, array('ukey-1|ctok-2', 'ukey-1|ctok-3')),
		'two cards nobody is charged to'                 => array($two + array('ctok-4' => '2222'), array('ukey-1|ctok-2')),
		'another subscription\'s card cannot be read'     => array($two, array('ukey-1|ctok-2', '')),
		'one card left, and it may be the unreadable one' => array(array('ctok-2' => '1111'), array('')),
		'no card left'                                   => array(array(), array()),
	);

	foreach ($plain as $label => $case) {
		list($posts, $answer) = $charge($case[0], array('cards_elsewhere' => $case[1], 'card_page_opened' => true));
		pg_assert_same(array('/cardstorage/cards'), array_column($posts, 'path'), $label . ': nothing is charged');
		pg_assert_false($answer['success'], $label);
		pg_assert_false($answer['unclear'], $label);
		pg_assert_same(lang('The stored card is no longer at the payment service. The customer needs to enter a card again.'), $answer['error'], $label);
	}

	list($posts, $answer) = $charge(array('ctok-2' => '1111'), array('cards_elsewhere' => array('ukey-9|ctok-2')));
	pg_assert_same('ctok-2', $posts[1]['body']['paymentCard']['cardToken'], 'a card of another wallet reserves nothing here');
}

// Beside the stored card nothing is taken while another subscription's card
// cannot be read, and a card another subscription is charged to is not deleted.
function test_payment_iyzico_renewal_keeps_what_another_subscription_is_charged_to()
{
	$charge = function ($elsewhere) {
		$http = payment_iyzico_test_http(array(
			'/cardstorage/cards' => payment_iyzico_test_card_list(array('ctok-1' => '0008', 'ctok-2' => '4242')),
			'/payment/auth'      => payment_iyzico_test_success(array('paymentId' => '99006', 'fraudStatus' => 1)),
			'/cardstorage/card'  => payment_iyzico_test_success(),
		));
		$answer = pg_payment_answer('charge_renewal', pg_payment_iyzico_charge_renewal_with(
			payment_iyzico_test_subscription(array('card_page_opened' => true, 'cards_elsewhere' => $elsewhere)), payment_iyzico_test_settings()));

		return array($http->posts, $answer);
	};

	list($posts, $answer) = $charge(array(''));
	pg_assert_same('ctok-1', $posts[1]['body']['paymentCard']['cardToken'], 'unreadable: the stored card, none is guessed');
	pg_assert_same('', $answer['card_ref']);
	pg_assert_same(2, count($posts));

	list($posts, $answer) = $charge(array('ukey-1|ctok-1'));
	pg_assert_same('ctok-2', $posts[1]['body']['paymentCard']['cardToken'], 'the card the customer added');
	pg_assert_same('ukey-1|ctok-2', $answer['card_ref']);
	pg_assert_same(array('/cardstorage/cards', '/payment/auth'), array_column($posts, 'path'), 'the old card stays: another subscription is charged to it');
	pg_assert_false(isset($answer['raw']['stored_card']), 'the old card is still there');
}

function test_payment_iyzico_renewal_refused_and_unclear()
{
	payment_iyzico_test_http(array(
		'/cardstorage/cards' => payment_iyzico_test_card_list(array('ctok-1' => '0008')),
		'/payment/auth'      => array('status' => 'failure', 'errorCode' => '10051', 'errorMessage' => 'Kart limiti yetersiz'),
	));
	$refused = pg_payment_answer('charge_renewal', pg_payment_iyzico_charge_renewal_with(payment_iyzico_test_subscription(), payment_iyzico_test_settings()));

	pg_assert_false($refused['success']);
	pg_assert_false($refused['unclear'], 'a refusal is clear: the ladder may try again');
	pg_assert_same('Kart limiti yetersiz', $refused['error'], 'iyzico\'s own words');
	pg_assert_same('10051', $refused['raw']['code']);
	pg_assert_false(strpos(implode(' ', $refused['log']), 'ctok-1') !== false, 'the token is never logged');

	payment_iyzico_test_http(array('/cardstorage/cards' => payment_iyzico_test_card_list(array('ctok-1' => '0008'))));
	$unclear = pg_payment_answer('charge_renewal', pg_payment_iyzico_charge_renewal_with(payment_iyzico_test_subscription(), payment_iyzico_test_settings()));

	pg_assert_false($unclear['success']);
	pg_assert_true($unclear['unclear'], 'no answer to the charge: it may have been taken');

	payment_iyzico_test_http(array(
		'/cardstorage/cards' => payment_iyzico_test_card_list(array('ctok-1' => '0008')),
		'/payment/auth'      => array('status' => 'failure', 'errorCode' => 'curl_28', 'errorMessage' => 'Operation timed out'),
	));
	pg_assert_true(pg_payment_answer('charge_renewal', pg_payment_iyzico_charge_renewal_with(payment_iyzico_test_subscription(), payment_iyzico_test_settings()))['unclear'], 'a timeout is unclear');

	payment_iyzico_test_http(array(
		'/cardstorage/cards' => payment_iyzico_test_card_list(array('ctok-1' => '0008')),
		'/payment/auth'      => array('status' => 'failure', 'errorCode' => 'curl_6', 'errorMessage' => 'Could not resolve host'),
	));
	pg_assert_false(pg_payment_answer('charge_renewal', pg_payment_iyzico_charge_renewal_with(payment_iyzico_test_subscription(), payment_iyzico_test_settings()))['unclear'], 'never sent: a plain failure');

	$http = payment_iyzico_test_http();
	$no_card = pg_payment_answer('charge_renewal', pg_payment_iyzico_charge_renewal_with(payment_iyzico_test_subscription(array('card_ref' => '')), payment_iyzico_test_settings()));
	pg_assert_same(lang('The subscription has no stored card.'), $no_card['error']);
	pg_assert_same(array(), $http->posts, 'iyzico is not asked');

	payment_iyzico_test_http(array('/cardstorage/cards' => array('status' => 'failure', 'errorMessage' => 'Kart bulunamadı')));
	$lookup = pg_payment_answer('charge_renewal', pg_payment_iyzico_charge_renewal_with(payment_iyzico_test_subscription(), payment_iyzico_test_settings()));
	pg_assert_same('Kart bulunamadı', $lookup['error']);
	pg_assert_false($lookup['unclear'], 'nothing was charged');
}

function test_payment_iyzico_update_card_opens_iyzicos_card_page()
{
	$http = payment_iyzico_test_http(array('/v1/card-management/pages' => payment_iyzico_test_success(array('token' => 't-1', 'cardPageUrl' => 'https://sandbox-cpp.iyzipay.com/?token=t-1'))));

	$answer = pg_payment_answer('update_card', pg_payment_iyzico_update_card_with(
		payment_iyzico_test_subscription(array('return_url' => 'https://shop.example/my-account')), payment_iyzico_test_settings()));

	$body = $http->posts[0]['body'];
	pg_assert_same('ukey-1', $body['cardUserKey']);
	pg_assert_same('https://shop.example/my-account', $body['callbackUrl']);
	pg_assert_same('ayse@example.com', $body['email']);
	pg_assert_same('subscription-61', $body['externalId']);
	pg_assert_true($body['addNewCardEnabled']);
	pg_assert_false(isset($body['cardToken']), 'the page works on the wallet, not on one card');

	pg_assert_true($answer['success']);
	pg_assert_same('redirect', $answer['status']);
	pg_assert_same('https://sandbox-cpp.iyzipay.com/?token=t-1', $answer['redirect_url']);

	payment_iyzico_test_http(array('/v1/card-management/pages' => array('status' => 'failure', 'errorMessage' => 'Geçersiz istek')));
	$refused = pg_payment_answer('update_card', pg_payment_iyzico_update_card_with(payment_iyzico_test_subscription(), payment_iyzico_test_settings()));
	pg_assert_false($refused['success']);
	pg_assert_same('Geçersiz istek', $refused['error']);

	payment_iyzico_test_http();
	pg_assert_false(pg_payment_answer('update_card', pg_payment_iyzico_update_card_with(payment_iyzico_test_subscription(), payment_iyzico_test_settings()))['unclear'], 'asking for a page changes nothing');
}

function test_payment_iyzico_subscription_cancel_deletes_the_stored_card()
{
	$http = payment_iyzico_test_http(array('/cardstorage/card' => payment_iyzico_test_success()));

	$answer = pg_payment_answer('subscription_cancel', pg_payment_iyzico_subscription_cancel_with(payment_iyzico_test_subscription(), payment_iyzico_test_settings()));

	pg_assert_same('/cardstorage/card', $http->posts[0]['path']);
	pg_assert_same('ukey-1', $http->posts[0]['body']['cardUserKey']);
	pg_assert_same('ctok-1', $http->posts[0]['body']['cardToken']);
	pg_assert_true($answer['success']);
	pg_assert_same('cancelled', $answer['status']);

	payment_iyzico_test_http(array('/cardstorage/card' => array('status' => 'failure', 'errorMessage' => 'Kart bulunamadı')));
	$refused = pg_payment_answer('subscription_cancel', pg_payment_iyzico_subscription_cancel_with(payment_iyzico_test_subscription(), payment_iyzico_test_settings()));
	pg_assert_false($refused['success']);
	pg_assert_same('Kart bulunamadı', $refused['error']);
}

/* ---------------------------------------------------------------------------
   The fee iyzico kept
   --------------------------------------------------------------------------- */

// iyzico's commission at the merchant's rate plus its fixed fee; the
// instalment charge the buyer paid (merchantCommissionRateAmount) is not one.
function test_payment_iyzico_fee_from_the_payment_answer()
{
	payment_iyzico_test_http(array('/payment/auth' => payment_iyzico_test_success(array(
		'paymentId' => '24680', 'fraudStatus' => 1, 'paidPrice' => 107.14, 'currency' => 'TRY',
		'iyziCommissionRateAmount' => 2.67, 'iyziCommissionFee' => 0.25, 'merchantCommissionRateAmount' => 0))));

	$answer = payment_iyzico_test_authorize(payment_iyzico_test_settings(), payment_iyzico_test_payment());

	pg_assert_true($answer['success']);
	pg_assert_same(292, $answer['fee']);
	pg_assert_same('', $answer['fee_currency']);
	pg_assert_same(0.0, $answer['fee_rate']);

	payment_iyzico_test_http(array('/payment/auth' => payment_iyzico_test_success(array('paymentId' => '1', 'fraudStatus' => 1))));
	pg_assert_same(null, payment_iyzico_test_authorize(payment_iyzico_test_settings(), payment_iyzico_test_payment())['fee'], 'no fee named');

	payment_iyzico_test_http(array('/payment/auth' => payment_iyzico_test_success(array('paymentId' => '1', 'fraudStatus' => 1, 'iyziCommissionRateAmount' => 'n/a'))));
	pg_assert_same(null, payment_iyzico_test_authorize(payment_iyzico_test_settings(), payment_iyzico_test_payment())['fee'], 'a fee that is not a number');
}

// In the protected currency the fee is in that currency, with the rate the
// payment was converted at: 107.14 was sent as 3.18.
function test_payment_iyzico_fee_in_the_protected_currency()
{
	payment_iyzico_test_http(array('/payment/auth' => payment_iyzico_test_success(array(
		'paymentId' => '1', 'fraudStatus' => 1, 'paidPrice' => 3.18, 'currency' => 'USD',
		'iyziCommissionRateAmount' => 0.08, 'iyziCommissionFee' => 0.01))));

	$answer = payment_iyzico_test_authorize(payment_iyzico_test_settings(array('protected_currency' => 'USD', 'protected_rate' => 0.0297)), payment_iyzico_test_payment());

	pg_assert_same(9, $answer['fee']);
	pg_assert_same('USD', $answer['fee_currency']);
	pg_assert_same(10714 / 318, $answer['fee_rate']);
}

function test_payment_iyzico_pay_with_iyzico_fee()
{
	payment_iyzico_test_http(array('/payment/iyzipos/checkoutform/auth/ecom/detail' => payment_iyzico_test_success(array(
		'paymentId' => '9001', 'installment' => 1, 'paidPrice' => 107.14, 'currency' => 'TRY',
		'iyziCommissionRateAmount' => 3.1, 'iyziCommissionFee' => 0.25))));

	$answer = pg_payment_answer('complete', pg_payment_pay_with_iyzico_complete_with(payment_iyzico_test_order(), 10714, array('token' => 'tok-1'), payment_iyzico_test_pwi_state(), payment_iyzico_test_settings()));

	pg_assert_true($answer['success']);
	pg_assert_same(335, $answer['fee']);
	pg_assert_same('', $answer['fee_currency']);
}

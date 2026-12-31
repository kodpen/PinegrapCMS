<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A small shop front on another host than the shop's, with which a person
 * pays an order of the storefront API with Stripe's own card fields in
 * Stripe's test mode. It makes the cart, fills in the checkout, builds the
 * fields in the browser from what POST /storefront/checkout/payment-intent
 * answers and calls the confirm from here, its server side. Every refusal is
 * shown with its code and message as the shop answered it.
 *
 * Usage:  STOREFRONT_API=https://shop.example/pinegrap/integration.php \
 *         STOREFRONT_KEY=... STOREFRONT_SECRET=... \
 *         STOREFRONT_ADDRESS=https://front.example STOREFRONT_PASSWORD=... \
 *         php tools/storefront_trial_app.php [--listen=127.0.0.1:8090] [--check]
 *
 * --check says what is missing or malformed in the settings, by name alone,
 * and ends with 0 or 1. It opens no port and calls nobody.
 *
 *   STOREFRONT_API      the API's address, as Application Access shows it
 *   STOREFRONT_KEY      the application's key, with "Storefront cart" and
 *   STOREFRONT_SECRET   "Storefront checkout" on Write, "Storefront catalogue"
 *                       and, to see the payment's id here, "Orders" on Read
 *   STOREFRONT_ADDRESS  where a browser opens this application: the https
 *                       address of the tunnel or proxy in front of it, whose
 *                       host is written under Return addresses after a
 *                       payment; or, with a test key, http://localhost:8090.
 *   STOREFRONT_PASSWORD 16 characters or more, typed once at /enter. Every
 *                       other address answers 404 until then.
 *
 * The key and the password stay in the environment: they are in no page, no
 * log and no message.
 * No card number is read, sent or kept here; it is typed into Stripe's own
 * frame. A page is answered only for the host of STOREFRONT_ADDRESS.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

/* ----- Settings ----------------------------------------------------------- */

/**
 * scheme://host[:port] of an address in one spelling, '' for anything else
 * than http or https with a host and without a user part.
 *
 * @param mixed $address
 * @return string
 */
function storefront_trial_origin($address)
{
	if (!is_string($address) || (preg_match('~^(https?)://([a-z0-9.-]+)(?::([0-9]{1,5}))?(?:[/?][^\s\\\\]*)?$~iD', $address, $match) !== 1)) {
		return '';
	}

	$scheme = strtolower($match[1]);
	$port = isset($match[3]) ? (int) $match[3] : 0;

	return $scheme . '://' . strtolower($match[2]) . ((($port === 0) || ($port === (($scheme === 'https') ? 443 : 80))) ? '' : ':' . $port);
}

/**
 * Whether an origin is this computer, the only one http is taken for.
 *
 * @param string $origin
 * @return bool
 */
function storefront_trial_is_local($origin)
{
	return preg_match('~^https?://(127\.0\.0\.1|localhost)(:[0-9]+)?$~D', $origin) === 1;
}

/**
 * What the environment says, and what is wrong with it. The key and the
 * secret are only looked at, never answered.
 *
 * @param array  $env    name => value
 * @return array api, address, errors
 */
function storefront_trial_settings(array $env)
{
	$api = isset($env['STOREFRONT_API']) ? rtrim(trim($env['STOREFRONT_API']), '/') : '';
	$address = storefront_trial_origin(isset($env['STOREFRONT_ADDRESS']) ? trim($env['STOREFRONT_ADDRESS']) : '');
	$errors = array();

	foreach (array('STOREFRONT_API' => storefront_trial_origin($api), 'STOREFRONT_ADDRESS' => $address) as $name => $origin) {
		if ($origin === '') {
			$errors[] = $name . ' has to be an https address.';
		} elseif ((strpos($origin, 'https://') !== 0) && !storefront_trial_is_local($origin)) {
			$errors[] = $name . ' has to be https: http is taken for this computer alone.';
		}
	}

	if (strpos($address, '://127.0.0.1') !== false) {
		$errors[] = 'STOREFRONT_ADDRESS has to say localhost: the shop sends no buyer back to 127.0.0.1.';
	}

	if (strpbrk($api, '?#') !== false) {
		$errors[] = 'STOREFRONT_API ends with integration.php.';
	}

	foreach (array('STOREFRONT_KEY', 'STOREFRONT_SECRET') as $name) {
		if (empty($env[$name])) {
			$errors[] = $name . ' is not set.';
		} elseif (preg_match('/^[\x21-\x7e]+$/D', $env[$name]) !== 1) {
			$errors[] = $name . ' has a space or a sign no key has.';
		}
	}

	if (!isset($env['STOREFRONT_PASSWORD']) || (strlen($env['STOREFRONT_PASSWORD']) < 16)) {
		$errors[] = 'STOREFRONT_PASSWORD has to have 16 characters or more.';
	}

	return array('api' => $api, 'address' => $address, 'errors' => $errors);
}

/**
 * Whether a request names the host this application was told of.
 *
 * @param mixed  $host    the Host header
 * @param string $address settings' address
 * @return bool
 */
function storefront_trial_host_known($host, $address)
{
	$scheme = (string) substr($address, 0, (int) strpos($address, ':'));

	return is_string($host) && ($host !== '') && (strpbrk($host, '/?@') === false) && (storefront_trial_origin($scheme . '://' . $host) === $address);
}

/* ----- The password ------------------------------------------------------- */

/**
 * Counts one more try of the password: five a minute, whoever they are from,
 * as a tunnel gives every visitor one address.
 *
 * @param string $kept what the last try left, 'start of the minute,tries'
 * @param int    $now
 * @return array whether it may be compared, what is kept for the next
 */
function storefront_trial_try($kept, $now)
{
	$last = array_map('intval', explode(',', $kept . ',0'));
	$fresh = ($last[0] > $now) || (($now - $last[0]) >= 60);
	$tries = $fresh ? 1 : $last[1] + 1;

	return array($tries <= 5, ($fresh ? $now : $last[0]) . ',' . min($tries, 6));
}

/** Whether another try is taken now. Without its file none is. */
function storefront_trial_try_taken()
{
	$file = @fopen(storefront_trial_folder() . DIRECTORY_SEPARATOR . 'tries', 'c+');

	if (!$file || !flock($file, LOCK_EX)) {
		return false;
	}

	$try = storefront_trial_try((string) stream_get_contents($file), time());
	$kept = rewind($file) && ftruncate($file, 0) && (fwrite($file, $try[1]) !== false);
	fclose($file);

	return $try[0] && $kept;
}

/** What a visit keeps once the password was typed: another password ends it. */
function storefront_trial_pass($mark, $password)
{
	return hash_hmac('sha256', (string) $mark, (string) $password);
}

/** Opens the visit of the request's cookie; none is made for a stranger. */
function storefront_trial_visit_open()
{
	$id = (isset($_COOKIE['storefront_trial']) && is_string($_COOKIE['storefront_trial'])) ? $_COOKIE['storefront_trial'] : '';

	if ((preg_match('/^[A-Za-z0-9,-]{22,128}$/D', $id) !== 1) || !is_file(storefront_trial_folder() . DIRECTORY_SEPARATOR . 'sess_' . $id)) {
		return false;
	}

	session_start();

	return isset($_SESSION['mark'], $_SESSION['pass']) && is_string($_SESSION['pass'])
		&& hash_equals(storefront_trial_pass($_SESSION['mark'], getenv('STOREFRONT_PASSWORD')), $_SESSION['pass']);
}

/** The page the password is typed on, and what becomes of one sent. */
function storefront_trial_enter($posted)
{
	$told = '';

	if ($posted) {
		if (!storefront_trial_try_taken()) {
			storefront_trial_refuse(429, 'Too many tries. Wait a minute.');

			return;
		}

		$typed = (isset($_POST['password']) && is_string($_POST['password'])) ? $_POST['password'] : '';

		if (hash_equals(hash('sha256', (string) getenv('STOREFRONT_PASSWORD')), hash('sha256', $typed))) {
			if (session_status() !== PHP_SESSION_ACTIVE) {
				session_start();
			}

			session_regenerate_id(true);
			$mark = bin2hex(random_bytes(16));
			$_SESSION = array('mark' => $mark, 'pass' => storefront_trial_pass($mark, getenv('STOREFRONT_PASSWORD')), 'carts' => array());
			header('Location: /', true, 303);

			return;
		}

		http_response_code(403);
		$told = '<div class="told">This is not the password.</div>';
	}

	storefront_trial_page('Password', $told . '<form method="post" action="/enter"><label>Password<input type="password" name="password" autocomplete="current-password" autofocus></label><button>Go on</button></form>', array(), false);
}

/* ----- What an answer says ------------------------------------------------ */

function storefront_trial_h($text)
{
	return htmlspecialchars(is_scalar($text) ? (string) $text : '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function storefront_trial_money($amount, $currency)
{
	return is_int($amount) ? number_format($amount / 100, 2, '.', ',') . ' ' . $currency : '-';
}

/**
 * How a cart stands, from any answer about it.
 *
 * @param int   $status HTTP status, 0 for no answer
 * @param array $answer the decoded body
 * @return string open, bank, waiting, placed, closed, refused or lost
 */
function storefront_trial_state($status, array $answer)
{
	$code = isset($answer['error']['code']) ? $answer['error']['code'] : '';

	if (($status === 201) && isset($answer['order_number'])) {
		return 'placed';
	}

	if ($status === 202) {
		return 'bank';
	}

	// Without an order number the cart was cancelled or removed.
	if (($status === 410) && ($code === 'cart_closed')) {
		return isset($answer['error']['order_number']) ? 'placed' : 'closed';
	}

	if (($status === 409) && ($code === 'cart_being_paid')) {
		return 'waiting';
	}

	if (($status === 0) || ($status >= 500)) {
		return 'lost';
	}

	return (($status >= 200) && ($status < 300)) ? 'open' : 'refused';
}

/**
 * The arrival date a checkout is sent with: the first that needs no day,
 * else the first with a day in a week.
 *
 * @param array  $dates arrival_dates of the checkout
 * @param string $day   YYYY-MM-DD
 * @return array what goes with the call, empty where the shop offers none
 */
function storefront_trial_arrival(array $dates, $day)
{
	foreach ($dates as $date) {
		if (empty($date['custom'])) {
			return array('arrival_date_id' => (int) $date['id']);
		}
	}

	if ($dates === array()) {
		return array();
	}

	$latest = isset($dates[0]['latest']) ? (string) $dates[0]['latest'] : '';

	return array('arrival_date_id' => (int) $dates[0]['id'], 'arrival_date' => (($latest !== '') && ($latest < $day)) ? $latest : $day);
}

/* ----- Asking the shop ---------------------------------------------------- */

/**
 * One call of the API. The cart keeps a line of it: the call, the status and
 * a refusal's code, message and field.
 *
 * @param array  $cart   the visit's cart, by reference
 * @param string $method
 * @param string $path
 * @param array  $send   query of a GET, body of a POST
 * @param string $key    Idempotency-Key
 * @return array status, answer
 */
function storefront_trial_call(array &$cart, $method, $path, array $send = array(), $key = '')
{
	$settings = storefront_trial_settings(getenv());
	$headers = array(
		'Authorization: Basic ' . base64_encode(getenv('STOREFRONT_KEY') . ':' . getenv('STOREFRONT_SECRET')),
		'Accept: application/json',
		'Connection: close',
	);
	$http = array('method' => $method, 'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 150, 'user_agent' => 'StorefrontTrial/1.0');
	$url = $settings['api'] . $path;

	if (isset($cart['token']) && (preg_match('/^[A-Za-z0-9._-]+$/D', $cart['token']) === 1)) {
		$headers[] = 'Pinegrap-Cart-Token: ' . $cart['token'];
	}

	if ($key !== '') {
		$headers[] = 'Idempotency-Key: ' . $key;
	}

	if ($method === 'GET') {
		$url .= ($send !== array()) ? '?' . http_build_query($send, '', '&') : '';
	} else {
		$headers[] = 'Content-Type: application/json';
		$http['content'] = json_encode((object) $send);
	}

	$http['header'] = $headers;
	$status = 0;
	$body = '';
	// The words of a failed connection name the address alone.
	$stream = @fopen($url, 'r', false, stream_context_create(array('http' => $http)));

	if ($stream) {
		$body = (string) stream_get_contents($stream);
		$meta = stream_get_meta_data($stream);

		foreach ((array) $meta['wrapper_data'] as $line) {
			if (is_string($line) && (preg_match('~^HTTP/[0-9.]+ ([0-9]{3})~', $line, $match) === 1)) {
				$status = (int) $match[1];
			}
		}

		// Half an answer is none.
		$status = $meta['timed_out'] ? 0 : $status;
		fclose($stream);
	}

	$answer = json_decode($body, true);
	$answer = is_array($answer) ? $answer : array();
	$error = (isset($answer['error']) && is_array($answer['error'])) ? $answer['error'] : array();

	if (($status === 0) || (($status >= 400) && ($error === array()))) {
		$error = array('code' => '-', 'message' => ($status === 0) ? 'No answer came from the shop.' : 'The answer is not one of the API.');
	}

	$cart['calls'][] = array(
		'at'      => gmdate('H:i:s'),
		'call'    => $method . ' ' . $path,
		'status'  => $status,
		'code'    => isset($error['code']) ? (string) $error['code'] : '',
		'message' => isset($error['message']) ? (string) $error['message'] : '',
		'field'   => isset($error['field']) ? (string) $error['field'] : '',
		'request' => isset($error['request_id']) ? (string) $error['request_id'] : '',
	);
	$cart['calls'] = array_slice($cart['calls'], -60);

	return array('status' => $status, 'answer' => $answer);
}

/** The record or the rows of an answer, an empty array for a refusal. */
function storefront_trial_data(array $call)
{
	if (($call['status'] < 200) || ($call['status'] > 299)) {
		return array();
	}

	return (isset($call['answer']['data']) && is_array($call['answer']['data'])) ? $call['answer']['data'] : $call['answer'];
}

/**
 * Starts the checkout and gives each recipient the buyer's address with the
 * cheapest method, until the shop refuses something.
 *
 * @param array $cart
 * @param array $buyer the fields of the form
 */
function storefront_trial_fill(array &$cart, array $buyer)
{
	$call = storefront_trial_call($cart, 'POST', '/storefront/checkout', $buyer);
	$checkout = storefront_trial_data($call);

	if ($checkout === array()) {
		return;
	}

	$cart['id'] = (int) $checkout['id'];
	$to_ship = array_unique(array_filter(array_column($checkout['missing'], 'recipient_id')));
	$arrival = storefront_trial_arrival($checkout['arrival_dates'], gmdate('Y-m-d', time() + 7 * 86400));

	foreach ($to_ship as $recipient) {
		$place = array_intersect_key($buyer, array('country' => 1, 'state' => 1, 'zip' => 1, 'address_1' => 1));
		$methods = storefront_trial_data(storefront_trial_call($cart, 'GET', '/storefront/cart/shipping-methods', array('recipient_id' => $recipient) + array_filter($place, 'strlen') + $arrival));

		if (!isset($methods[0]['id'])) {
			return;
		}

		$address = array_diff_key($buyer, array('email' => 1));
		$sent = storefront_trial_call($cart, 'POST', '/storefront/cart/shipping', array('recipient_id' => $recipient, 'shipping_method_id' => (int) $methods[0]['id']) + $address + $arrival);

		if ($sent['status'] !== 200) {
			return;
		}
	}
}

/**
 * Sends the confirm that stands in the cart: the same call with the same key
 * however often it is asked for.
 *
 * @param array $cart
 */
function storefront_trial_confirm(array &$cart)
{
	$call = storefront_trial_call($cart, 'POST', '/storefront/checkout/confirm', $cart['confirm']['send'], $cart['confirm']['key']);
	$data = storefront_trial_data($call);
	$error = isset($call['answer']['error']) ? (array) $call['answer']['error'] : array();
	$cart['confirm']['state'] = storefront_trial_state($call['status'], $call['answer']);
	$cart['confirm']['code'] = isset($error['code']) ? (string) $error['code'] : '';
	$cart['confirm']['message'] = isset($error['message']) ? (string) $error['message'] : '';

	if ($cart['confirm']['state'] === 'bank') {
		$cart['bank'] = isset($data['next_action']['url']) ? (string) $data['next_action']['url'] : '';
	}

	if ($cart['confirm']['state'] === 'placed') {
		$cart['placed'] = $data;
	}
}

/* ----- Pages -------------------------------------------------------------- */

/**
 * @param string $title
 * @param string $body   HTML
 * @param array  $policy further directives of the Content-Security-Policy
 * @param bool   $inside whether the visit is open
 */
function storefront_trial_page($title, $body, array $policy = array(), $inside = true)
{
	$policy += array(
		'default-src'     => "'none'",
		'style-src'       => "'unsafe-inline'",
		'img-src'         => 'data: https:',
		'form-action'     => "'self'",
		'frame-ancestors' => "'none'",
		'base-uri'        => "'none'",
	);
	$directives = array();

	foreach ($policy as $name => $value) {
		$directives[] = $name . ' ' . $value;
	}

	header('Content-Type: text/html; charset=utf-8');
	header('Content-Security-Policy: ' . implode('; ', $directives));
	header('Cache-Control: no-store');
	header('X-Content-Type-Options: nosniff');
	header('Referrer-Policy: strict-origin-when-cross-origin');

	echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">'
		. '<title>' . storefront_trial_h($title) . '</title><style>'
		. 'body{font:16px/1.5 system-ui,sans-serif;max-width:56rem;margin:2rem auto;padding:0 1rem;color:#1c2024}'
		. 'label{display:block;margin:.5rem 0}input:not([type=checkbox]){display:block;width:100%;max-width:24rem;padding:.4rem;font:inherit;box-sizing:border-box}'
		. 'button,.go{display:inline-block;margin:.75rem .5rem .75rem 0;padding:.5rem 1rem;font:inherit;border:1px solid #2456a6;border-radius:.3rem;background:#2456a6;color:#fff;text-decoration:none;cursor:pointer}'
		. 'table{border-collapse:collapse;width:100%;margin:1rem 0}th,td{text-align:left;vertical-align:top;padding:.3rem .5rem;border-bottom:1px solid #d5d9de;overflow-wrap:anywhere}'
		. '.told{padding:.75rem 1rem;border-left:.3rem solid #b3261e;background:#fbeceb}.done{border-color:#1b7f4b;background:#e9f6ef}'
		. 'iframe[srcdoc],iframe.bank{width:100%;height:16rem;border:1px solid #d5d9de}iframe.bank{height:36rem}.two{display:grid;grid-template-columns:repeat(auto-fit,minmax(14rem,1fr));gap:0 1rem}'
		. '</style></head><body>' . ($inside ? '<p><a href="/">All carts of this browser</a></p>' : '') . '<h1>' . storefront_trial_h($title) . '</h1>' . $body . '</body></html>';
}

/** Rows of name => text as a table. */
function storefront_trial_table(array $rows)
{
	$html = '<table>';

	foreach ($rows as $name => $text) {
		$html .= '<tr><th>' . storefront_trial_h($name) . '</th><td>' . storefront_trial_h($text) . '</td></tr>';
	}

	return $html . '</table>';
}

/** A form of this application, with the visit's own mark. */
function storefront_trial_form($to, $ref, $inside, $id = '')
{
	return '<form method="post" action="/' . $to . '"' . (($id !== '') ? ' id="' . $id . '"' : '') . '>'
		. '<input type="hidden" name="mark" value="' . storefront_trial_h($_SESSION['mark']) . '">'
		. (($ref !== '') ? '<input type="hidden" name="c" value="' . storefront_trial_h($ref) . '">' : '') . $inside . '</form>';
}

/** The fields a buyer fills in, with what was typed last. */
function storefront_trial_buyer_fields()
{
	$fields = array('email' => 'E-mail', 'first_name' => 'First name', 'last_name' => 'Last name', 'phone' => 'Phone', 'address_1' => 'Address',
		'city' => 'City', 'country' => 'Country code, as DE or TR', 'state' => 'State, where the shop asks for one', 'zip' => 'Zip code');
	$html = '<div class="two">';

	foreach ($fields as $name => $label) {
		$value = isset($_SESSION['buyer'][$name]) ? $_SESSION['buyer'][$name] : '';
		$html .= '<label>' . $label . '<input name="' . $name . '" value="' . storefront_trial_h($value) . '"></label>';
	}

	return $html . '</div>';
}

/** The last of the calls as a refusal, '' when it was taken. */
function storefront_trial_refusal(array $calls)
{
	$call = end($calls);

	return ($call && (($call['status'] < 200) || ($call['status'] > 299)))
		? '<div class="told"><strong>' . storefront_trial_h($call['code']) . '</strong><br>' . storefront_trial_h((($call['field'] !== '') ? $call['field'] . ': ' : '') . $call['message']) . '</div>'
		: '';
}

/** What the shop answered to the calls about a cart, the newest first. */
function storefront_trial_calls(array $cart)
{
	$html = '<h2>What the shop answered</h2><table><tr><th>UTC</th><th>Call</th><th>Status</th><th>Code</th><th>Message</th></tr>';

	foreach (array_reverse($cart['calls']) as $call) {
		$html .= '<tr><td>' . storefront_trial_h($call['at']) . '</td><td>' . storefront_trial_h($call['call']) . '</td><td>' . (int) $call['status'] . '</td><td>'
			. storefront_trial_h($call['code']) . (($call['field'] !== '') ? '<br>field ' . storefront_trial_h($call['field']) : '') . '</td><td>'
			. storefront_trial_h($call['message']) . (($call['request'] !== '') ? '<br><small>' . storefront_trial_h($call['request']) . '</small>' : '') . '</td></tr>';
	}

	return $html . '</table>';
}

function storefront_trial_home()
{
	$html = '<p>Pays an order of the shop with a card in Stripe\'s own fields. Use a test card of Stripe\'s testing page; the shop has to have Stripe\'s test keys.</p>'
		. '<ol><li>A plain card: the order is placed at once.</li><li>A card with 3-D Secure: the bank\'s page, then back here.</li>'
		. '<li>A refused card, then a good one in the same cart.</li><li>A card with 3-D Secure, and "Pay without coming back": the order is placed by Stripe\'s message alone. Look at the cart afterwards.</li></ol>';

	if (!empty($_SESSION['carts'])) {
		$html .= '<h2>Carts</h2><table><tr><th>Started (UTC)</th><th>Order id</th><th>Last answer</th><th></th></tr>';

		foreach (array_reverse($_SESSION['carts'], true) as $ref => $cart) {
			$last = end($cart['calls']);
			$html .= '<tr><td>' . storefront_trial_h($cart['at']) . '</td><td>' . (isset($cart['id']) ? (int) $cart['id'] : '-') . '</td><td>'
				. (int) $last['status'] . ' ' . storefront_trial_h($last['code']) . '</td><td><a href="/cart?c=' . storefront_trial_h($ref) . '">Look at this cart</a></td></tr>';
		}

		$html .= '</table>';
	}

	storefront_trial_page('Storefront trial', $html . '<h2>New cart</h2>' . storefront_trial_form('start', '',
		'<div class="two"><label>Product id<input name="product_id" inputmode="numeric" value="' . storefront_trial_h(isset($_SESSION['product']) ? $_SESSION['product'] : '') . '"></label>'
		. '<label>Quantity<input name="quantity" inputmode="numeric" value="1"></label></div>' . storefront_trial_buyer_fields() . '<button>Make the cart and fill in the checkout</button>'));
}

/**
 * The script that draws Stripe's fields from the shop's answer and posts the
 * token. What the card is stays in Stripe's frame.
 *
 * @return string
 */
function storefront_trial_script()
{
	return <<<'JS'
(function () {
	'use strict';
	var form = document.getElementById('pay');
	var said = JSON.parse(form.getAttribute('data-client'));
	var told = document.getElementById('told');
	var button = form.querySelector('button');
	var tell = function (text) { told.textContent = text; told.hidden = !text; };

	if (typeof window.Stripe !== 'function') {
		tell('The script of the payment service was not loaded.');
		return;
	}

	var client = said.client;
	var stripe = window.Stripe(client.publishable_key, { locale: client.locale || 'auto' });
	var options = {
		mode: 'payment',
		amount: client.amount,
		currency: client.currency,
		captureMethod: client.capture_method,
		allowedPaymentMethodTypes: client.payment_method_types
	};
	if (client.setup_future_usage) { options.setupFutureUsage = client.setup_future_usage; }
	var elements = stripe.elements(options);
	// Without link in the list the shop has Link off; the list alone does not hide its wallet.
	var offered = client.payment_method_types.indexOf('link') !== -1;
	(offered ? elements.create('payment') : elements.create('payment', { wallets: { link: 'never' } })).mount('#card');

	form.addEventListener('submit', function (event) {
		event.preventDefault();
		button.disabled = true;
		tell('');
		elements.submit().then(function (result) {
			if (result && result.error) { throw result.error; }
			return stripe.createConfirmationToken({ elements: elements, params: { payment_method_data: { billing_details: said.billing } } });
		}).then(function (result) {
			if (!result || result.error) { throw (result && result.error) || new Error('No token came.'); }
			form.elements.payment_token.value = result.confirmationToken.id;
			form.submit();
		}).catch(function (error) {
			tell('Stripe: ' + (error.message || 'refused') + (error.code ? ' (' + error.code + ')' : ''));
			button.disabled = false;
		});
	});
}());
JS;
}

/** The end: how the order stands, from the confirm and from the order itself. */
function storefront_trial_show_placed(array &$cart, $number)
{
	$placed = isset($cart['placed']) ? $cart['placed'] : array();
	$order = isset($cart['id']) ? storefront_trial_data(storefront_trial_call($cart, 'GET', '/orders/' . (int) $cart['id'])) : array();
	$rows = array('Order number' => isset($placed['order_number']) ? $placed['order_number'] : $number);

	if ($placed !== array()) {
		$rows['Payment, as the confirm answered'] = $placed['payment_status'];
		$rows['Amount, as the confirm answered'] = storefront_trial_money($placed['totals']['total_with_card'], $placed['currency']);
	}

	if (isset($order['payment'])) {
		$waits = $order['payment']['awaiting_payment'];
		$rows += array(
			'Order'      => $order['status'],
			'Payment'    => ($waits === null) ? '-' : ($waits ? 'awaited' : 'paid ' . $order['payment']['paid_at']),
			'Amount'     => storefront_trial_money($order['totals']['total'], $order['currency']),
			'Payment id' => $order['payment']['transaction_id'],
			'Taken by'   => $order['payment']['provider'],
		);
	} else {
		$rows['Payment id'] = 'Not to be read: give the application "Orders" on Read, or look at the order in the panel.';
	}

	return '<div class="told done">The order is placed.</div>' . storefront_trial_table($rows);
}

/** The fields of the card, with what has to be accepted and the button. */
function storefront_trial_show_pay(array &$cart, $ref, array $checkout, array &$policy)
{
	$html = '';
	$offered = false;

	foreach (storefront_trial_data(storefront_trial_call($cart, 'GET', '/storefront/checkout/payment-methods')) as $way) {
		$offered = $offered || ($way['kind'] === 'card_fields');
		$html .= '<li>' . storefront_trial_h($way['label'] . ' (' . $way['kind'] . '), ' . storefront_trial_money($way['total'], $checkout['currency'])) . '</li>';
	}

	$html = '<h2>Ways to pay</h2>' . (($html !== '') ? '<ul>' . $html . '</ul>' : '<p>The shop lists none.</p>');

	if (!$offered) {
		return $html . '<div class="told">The shop offers this order no card in a service\'s own fields.</div>';
	}

	$documents = storefront_trial_data(storefront_trial_call($cart, 'GET', '/storefront/checkout/documents', array('method' => 'Credit/Debit Card')));
	$intent = storefront_trial_data(storefront_trial_call($cart, 'POST', '/storefront/checkout/payment-intent', array(), 'intent-' . bin2hex(random_bytes(12))));
	$script = isset($intent['client']['script']) ? $intent['client']['script'] : '';
	$origin = storefront_trial_origin($script);

	if (strpos($origin, 'https://') !== 0) {
		return $html . '<div class="told">The shop did not say what the card fields are built with.</div>';
	}

	$inside = '';

	foreach ($documents as $document) {
		$inside .= (($document['html'] !== null) ? '<iframe sandbox="" title="' . storefront_trial_h($document['label']) . '" srcdoc="' . storefront_trial_h($document['html']) . '"></iframe>' : '')
			. '<label><input type="checkbox" name="accepted[]" value="' . storefront_trial_h($document['type']) . '"> ' . storefront_trial_h($document['label'] . ($document['required'] ? ' (required)' : '')) . '</label>';
	}

	$billing = $checkout['billing'];
	$said = json_encode(array('client' => $intent['client'], 'billing' => array_filter(array(
		'name'  => trim($billing['first_name'] . ' ' . $billing['last_name']),
		'email' => $checkout['email'],
		'phone' => $billing['phone'],
	), 'strlen')));
	$form = storefront_trial_form('pay', $ref, '<input type="hidden" name="payment_token"><input type="hidden" name="total" value="' . (int) $intent['total'] . '">'
		. '<div id="card"></div>' . $inside . '<div class="told" id="told" hidden></div><button>Pay ' . storefront_trial_h(storefront_trial_money($intent['total'], $intent['currency'])) . '</button>', 'pay');
	$nonce = bin2hex(random_bytes(16));
	$policy = array(
		'script-src'  => "'nonce-" . $nonce . "' " . $origin . ' ' . str_replace('https://', 'https://*.', $origin),
		'frame-src'   => 'https:',
		'connect-src' => 'https:',
	);

	return $html . '<h2>Card</h2>' . str_replace('id="pay"', 'id="pay" data-client="' . storefront_trial_h($said) . '"', $form)
		. '<script src="' . storefront_trial_h($script) . '"></script><script nonce="' . $nonce . '">' . storefront_trial_script() . '</script>';
}

/** How a cart stands now, and what can be done with it. */
function storefront_trial_show_cart($ref)
{
	$cart = &$_SESSION['carts'][$ref];
	$policy = array();

	if ($cart['empty']) {
		storefront_trial_page('Cart', storefront_trial_refusal($cart['calls']) . '<p>The product was not put in the cart. Start a new one.</p>' . storefront_trial_calls($cart));

		return;
	}

	// What stopped the form last sent, not the reading of the checkout.
	$stopped = storefront_trial_refusal(array_slice($cart['calls'], -1));
	$call = storefront_trial_call($cart, 'GET', '/storefront/checkout');
	$state = storefront_trial_state($call['status'], $call['answer']);
	$checkout = storefront_trial_data($call);
	$again = storefront_trial_form('again', $ref, '<button>Send the same confirm again</button>');
	$look = '<a class="go" href="/cart?c=' . storefront_trial_h($ref) . '">Look again</a>';
	$confirm = isset($cart['confirm']) ? $cart['confirm'] : null;
	$html = '';

	if ($confirm && in_array($confirm['state'], array('refused', 'lost', 'waiting'), true) && ($state !== 'placed')) {
		$html .= '<div class="told"><strong>' . storefront_trial_h(($confirm['code'] !== '') ? $confirm['code'] : 'no answer') . '</strong><br>'
			. storefront_trial_h(($confirm['message'] !== '') ? $confirm['message'] : 'No answer came to the confirm: send the same one again.') . '</div>';
	}

	if ($confirm && ($confirm['state'] === 'bank') && ($state === 'open')) {
		$html .= '<div class="told">Nothing was paid at the bank. The cart is open: try another card.</div>';
	}

	if ($state === 'placed') {
		$html .= storefront_trial_show_placed($cart, $call['answer']['error']['order_number']) . ($confirm ? $again : '');
	} elseif ($state === 'closed') {
		$html .= '<div class="told">The shop cancelled or removed the cart: no order came of it. Start a new one.</div>';
	} elseif ($state === 'waiting') {
		$html .= '<div class="told">The cart is being paid: the shop does not know the end yet.</div>' . $look . $again;

		if (!empty($cart['bank'])) {
			$html .= '<p><a href="/bank?c=' . storefront_trial_h($ref) . '">The bank\'s page</a></p>';
		}
	} elseif (($state === 'lost') || (($state === 'refused') && ($call['status'] !== 404))) {
		$html .= '<div class="told">The checkout could not be read; the shop\'s answer is below.</div>' . $look;
	} else {
		if ($checkout !== array()) {
			$html .= storefront_trial_table(array(
				'Order id'  => $checkout['id'],
				'Subtotal'  => storefront_trial_money(isset($checkout['totals']['subtotal']) ? $checkout['totals']['subtotal'] : null, $checkout['currency']),
				'Shipping'  => storefront_trial_money(isset($checkout['totals']['shipping']) ? $checkout['totals']['shipping'] : null, $checkout['currency']),
				'Tax'       => storefront_trial_money(isset($checkout['totals']['tax']) ? $checkout['totals']['tax'] : null, $checkout['currency']),
				'Total by card' => storefront_trial_money(isset($checkout['totals']['total_with_card']) ? $checkout['totals']['total_with_card'] : null, $checkout['currency']),
			));

			foreach (array_merge($checkout['missing'], $checkout['messages']) as $line) {
				$html .= '<div class="told">' . storefront_trial_h((isset($line['field']) ? $line['field'] . ': ' : '') . $line['message']) . '</div>';
			}
		}

		if ($confirm && ($confirm['state'] === 'lost')) {
			$html .= $again;
		} elseif (($checkout !== array()) && ($checkout['totals'] !== null) && $checkout['payment_required']) {
			$html .= storefront_trial_show_pay($cart, $ref, $checkout, $policy);
		} elseif (($checkout === array()) || ($checkout['totals'] === null)) {
			$html .= $stopped . '<h2>Buyer</h2>' . storefront_trial_form('fill', $ref, storefront_trial_buyer_fields() . '<button>Fill in the checkout</button>');
		} else {
			$html .= '<div class="told">Nothing is due: no card is asked.</div>';
		}
	}

	storefront_trial_page('Cart', $html . storefront_trial_calls($cart), $policy);
}

/**
 * The bank's page: gone to, or opened in a frame that may not leave it. The
 * frame's policy names Stripe alone, so the browser never opens the shop's
 * return address and only Stripe's message can place the order.
 */
function storefront_trial_show_bank($ref, $stay)
{
	$cart = $_SESSION['carts'][$ref];
	$origin = storefront_trial_origin(isset($cart['bank']) ? $cart['bank'] : '');

	if ($origin === '') {
		header('Location: /cart?c=' . $ref, true, 303);

		return;
	}

	$look = '<p><a class="go" href="/cart?c=' . storefront_trial_h($ref) . '">Look at this cart</a></p>';

	if ($stay) {
		storefront_trial_page('The bank\'s page, without coming back', '<p>Approve the payment below. The frame then turns empty or says that it was refused: the browser was kept from going back. Give Stripe\'s message a moment before you look.</p>'
			. '<iframe class="bank" title="The bank\'s page" src="' . storefront_trial_h($cart['bank']) . '"></iframe>' . $look, array('frame-src' => $origin . ' https://*.stripe.com'));

		return;
	}

	storefront_trial_page('The bank asks the buyer', '<p>The order is not placed yet.</p><a class="go" href="' . storefront_trial_h($cart['bank']) . '">Go to the bank\'s page</a>'
		. '<a class="go" href="/bank?c=' . storefront_trial_h($ref) . '&amp;stay=1">Pay without coming back</a>' . $look . storefront_trial_calls($cart));
}

/* ----- One request -------------------------------------------------------- */

function storefront_trial_refuse($status, $message)
{
	http_response_code($status);
	header('Content-Type: text/plain; charset=utf-8');
	echo $message, "\n";
}

/** A field of the posted form as text. */
function storefront_trial_sent($name)
{
	return (isset($_POST[$name]) && is_string($_POST[$name])) ? trim($_POST[$name]) : '';
}

/** The buyer's fields as posted, kept for the next cart. */
function storefront_trial_sent_buyer()
{
	$buyer = array();

	foreach (array('email', 'first_name', 'last_name', 'phone', 'address_1', 'city', 'country', 'state', 'zip') as $name) {
		$buyer[$name] = storefront_trial_sent($name);
	}

	return $_SESSION['buyer'] = $buyer;
}

function storefront_trial_post($path, $ref)
{
	if ($path === '/start') {
		$ref = bin2hex(random_bytes(6));
		$cart = array('at' => gmdate('Y-m-d H:i:s'), 'calls' => array(), 'empty' => true);
		$buyer = storefront_trial_sent_buyer();
		$_SESSION['product'] = storefront_trial_sent('product_id');
		$made = storefront_trial_data(storefront_trial_call($cart, 'POST', '/storefront/cart', (strlen($buyer['country']) === 2) ? array('country' => $buyer['country']) : array()));

		if (isset($made['cart_token'])) {
			$cart['token'] = $made['cart_token'];
			$cart['id'] = (int) $made['id'];
			$added = storefront_trial_call($cart, 'POST', '/storefront/cart/lines', array('product_id' => (int) $_SESSION['product'], 'quantity' => max(1, (int) storefront_trial_sent('quantity'))));

			$cart['empty'] = ($added['status'] !== 200);

			if (!$cart['empty']) {
				storefront_trial_fill($cart, $buyer);
			}
		}

		$_SESSION['carts'][$ref] = $cart;
	} elseif ($path === '/fill') {
		storefront_trial_fill($_SESSION['carts'][$ref], storefront_trial_sent_buyer());
	} elseif ($path === '/pay') {
		$token = storefront_trial_sent('payment_token');
		$cart = &$_SESSION['carts'][$ref];

		// A button pressed twice sends one token: the same call again.
		if (!isset($cart['confirm']) || ($cart['confirm']['send']['payment_token'] !== $token)) {
			$cart['confirm'] = array('key' => 'confirm-' . bin2hex(random_bytes(12)), 'send' => array(
				'method'             => 'Credit/Debit Card',
				'total'              => (int) storefront_trial_sent('total'),
				'payment_token'      => $token,
				'return_url'         => storefront_trial_settings(getenv())['address'] . '/cart?c=' . $ref,
				'accepted_documents' => isset($_POST['accepted']) ? array_values(array_filter((array) $_POST['accepted'], 'is_string')) : array(),
			));
		}

		storefront_trial_confirm($cart);
	} elseif (($path === '/again') && isset($_SESSION['carts'][$ref]['confirm'])) {
		storefront_trial_confirm($_SESSION['carts'][$ref]);
	}

	$bank = isset($_SESSION['carts'][$ref]['confirm']) && ($_SESSION['carts'][$ref]['confirm']['state'] === 'bank');
	header('Location: /' . ($bank ? 'bank' : 'cart') . '?c=' . $ref, true, 303);
}

function storefront_trial_request()
{
	ini_set('display_errors', '0');
	$settings = storefront_trial_settings(getenv());

	if ($settings['errors'] !== array()) {
		storefront_trial_refuse(503, 'Start this application with php tools/storefront_trial_app.php.');

		return;
	}

	if (!storefront_trial_host_known(isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : '', $settings['address'])) {
		storefront_trial_refuse(421, 'This application answers at the address it was given in STOREFRONT_ADDRESS alone.');

		return;
	}

	foreach (array('save_path' => storefront_trial_folder(), 'use_strict_mode' => '1', 'use_only_cookies' => '1', 'cookie_httponly' => '1', 'cookie_samesite' => 'Lax',
		'cookie_secure' => (strpos($settings['address'], 'https://') === 0) ? '1' : '0', 'gc_maxlifetime' => '86400') as $name => $value) {
		ini_set('session.' . $name, $value);
	}

	session_name('storefront_trial');

	$path = (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
	$posted = ($_SERVER['REQUEST_METHOD'] === 'POST');
	$open = storefront_trial_visit_open();

	if ($path === '/enter') {
		storefront_trial_enter($posted);

		return;
	}

	if (!$open) {
		storefront_trial_refuse(404, 'There is no such page.');

		return;
	}

	$ref = $posted ? storefront_trial_sent('c') : ((isset($_GET['c']) && is_string($_GET['c'])) ? $_GET['c'] : '');

	if ($posted && !hash_equals($_SESSION['mark'], storefront_trial_sent('mark'))) {
		storefront_trial_refuse(403, 'This form is not of this visit. Open the page again.');
	} elseif ($path === '/') {
		storefront_trial_home();
	} elseif (($path !== '/start') && !isset($_SESSION['carts'][$ref])) {
		storefront_trial_refuse(404, 'This browser has no such cart here. Open it in the browser the cart was made in.');
	} elseif ($posted && in_array($path, array('/start', '/fill', '/pay', '/again'), true)) {
		storefront_trial_post($path, $ref);
	} elseif (!$posted && ($path === '/bank')) {
		storefront_trial_show_bank($ref, !empty($_GET['stay']));
	} elseif (!$posted && ($path === '/cart')) {
		storefront_trial_show_cart($ref);
	} else {
		storefront_trial_refuse(404, 'There is no such page.');
	}
}

/* ----- Start -------------------------------------------------------------- */

/** Where the visits are kept: the carts' tokens, never the key. */
function storefront_trial_folder()
{
	return sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'storefront-trial' . (function_exists('posix_geteuid') ? '-' . posix_geteuid() : '');
}

function storefront_trial_start(array $args)
{
	$listen = '127.0.0.1:8090';
	$check = false;

	foreach ($args as $arg) {
		if ($arg === '--check') {
			$check = true;

			continue;
		}

		if (preg_match('/^--listen=([A-Za-z0-9.-]+:[0-9]{1,5})$/D', $arg, $match) !== 1) {
			fwrite(STDERR, "Usage: php tools/storefront_trial_app.php [--listen=127.0.0.1:8090] [--check]\n");

			return 2;
		}

		$listen = $match[1];
	}

	$settings = storefront_trial_settings(getenv());
	$folder = storefront_trial_folder();

	if (!is_dir($folder)) {
		@mkdir($folder, 0700);
	}

	if (is_link($folder) || !is_writable($folder) || (function_exists('posix_geteuid') && (fileowner($folder) !== posix_geteuid()))) {
		$settings['errors'][] = 'The folder ' . $folder . ' cannot be used.';
	}

	if (!extension_loaded('openssl') || !ini_get('allow_url_fopen')) {
		$settings['errors'][] = 'PHP needs its openssl extension and allow_url_fopen to call the shop.';
	}

	if ($settings['errors'] !== array()) {
		fwrite(STDERR, implode("\n", $settings['errors']) . "\n");

		return $check ? 1 : 2;
	}

	if ($check) {
		echo "The settings are in order. The shop and Stripe were not asked.\n";

		return 0;
	}

	echo 'Open ' . $settings['address'] . "/enter, type the password and stop with Ctrl+C.\n";
	passthru(escapeshellarg(PHP_BINARY) . ' -S ' . $listen . ' ' . escapeshellarg(__FILE__), $code);

	return $code;
}

if (get_included_files()[0] === __FILE__) {
	if (PHP_SAPI === 'cli-server') {
		storefront_trial_request();
	} elseif (PHP_SAPI === 'cli') {
		exit(storefront_trial_start(array_slice($argv, 1)));
	}
}

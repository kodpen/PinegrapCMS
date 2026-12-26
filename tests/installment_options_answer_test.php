<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the public api.php action get_installment_options under Iyzipay
 * (pg_panel_get_installment_options(), includes/panel/commerce.php), which
 * the installment boxes of custom checkout layouts call: a refusal, no
 * connection or an answer with fewer installments writes no PHP warning, and
 * the answer to the browser keeps its keys and values. The action runs in a
 * fresh PHP with a stand-in for iyzico's HTTP client; no network is reached.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs the action with iyzico answering $reply. Returns array(answer =>
// decoded JSON, warnings => list, asked => what iyzico was sent), or null
// when PHP cannot be started again.
function installment_options_run($reply, $limit = 12, $price = '499.95')
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pginst');

	if ($file === false) {
		return null;
	}

	$script = <<<'PHP'
$GLOBALS['warnings'] = array();
$GLOBALS['asked'] = array();

// Deprecations of the bundled iyzico SDK are not this action's.
set_error_handler(function ($severity, $message) {
	if (($severity & (E_WARNING | E_NOTICE)) !== 0) $GLOBALS['warnings'][] = $message;
	return true;
});

define('PG_PANEL_ACTIONS', true);
define('PG_FUNCTIONS_DIR', $pg_dir);
define('ECOMMERCE_PAYMENT_GATEWAY', 'Iyzipay');
define('ECOMMERCE_PAYMENT_GATEWAY_MODE', 'test');
define('ECOMMERCE_IYZIPAY_API_KEY', 'stand-in');
define('ECOMMERCE_IYZIPAY_SECRET_KEY', 'stand-in');
define('ECOMMERCE_IYZIPAY_INSTALLMENT', $limit);
define('BASE_CURRENCY_SYMBOL', '$');
define('BASE_CURRENCY_CODE', 'USD');

function lang($text) { return is_array($text) ? 'en' : $text; }
function encode_json($value) { return json_encode($value); }

chdir($pg_dir);
require $pg_dir . '/includes/iyzipay-php/IyzipayBootstrap.php';
IyzipayBootstrap::init();

class InstallmentOptionsHttp implements \Iyzipay\HttpClient
{
	public function get($url) { return ''; }
	public function getV2($url, $header) { return ''; }
	public function put($url, $header, $content) { return ''; }
	public function delete($url, $header, $content = null) { return ''; }
	public function post($url, $header, $content)
	{
		$GLOBALS['asked'][] = array($url, json_decode($content, true));
		return $GLOBALS['reply'];
	}
}
\Iyzipay\ApiResource::setHttpClient(new InstallmentOptionsHttp());

require $pg_dir . '/includes/fn/order_currency.php';
require $pg_dir . '/includes/panel/commerce.php';

ob_start();
register_shutdown_function(function () {
	$answer = json_decode(ob_get_clean(), true);
	echo json_encode(array('answer' => $answer, 'warnings' => $GLOBALS['warnings'], 'asked' => $GLOBALS['asked']));
});
pg_panel_get_installment_options(array('card' => '5528 790', 'price' => $price), 'get_installment_options');
PHP;

	file_put_contents($file, '<?php' . "\n"
		. '$pg_dir = ' . var_export(PG_FUNCTIONS_DIR, true) . ";\n"
		. '$reply = ' . var_export($reply, true) . ";\n"
		. '$limit = ' . var_export($limit, true) . ";\n"
		. '$price = ' . var_export($price, true) . ";\n"
		. $script . "\n");

	$lines = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	@unlink($file);

	$run = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($run) && is_array($run['answer']), 'the action answers JSON: ' . implode("\n", $lines));

	return is_array($run) ? $run : array('answer' => array(), 'warnings' => array(), 'asked' => array());
}

// iyzico's reply with a price row per installment count: count => total.
function installment_options_reply($totals, $status = 'success')
{
	$rows = array();

	foreach ($totals as $number => $total) {
		$rows[] = array('installmentPrice' => round($total / $number, 2), 'totalPrice' => $total, 'installmentNumber' => $number);
	}

	return json_encode(array('status' => $status, 'locale' => 'en', 'installmentDetails' => array(array(
		'binNumber' => '552879', 'price' => 499.95, 'cardFamilyName' => 'Paraf', 'installmentPrices' => $rows,
	))));
}

// The answer to the browser: every key, "0" but for the given counts.
function installment_options_answer($changes = array())
{
	$answer = array();

	foreach (array('two', 'three', 'six', 'nine', 'twelve') as $word) {
		$row = isset($changes[$word]) ? $changes[$word] : array('0', '0', '0', '0');
		$answer['monthly' . $word] = $row[0];
		$answer['total' . $word] = $row[1];
		$answer[$word . '_supported'] = $row[2];
		$answer[$word . '_inst_increase'] = $row[3];
	}

	return $answer;
}

function test_installment_options_without_installments_write_no_warning()
{
	$replies = array(
		'a refusal' => json_encode(array('status' => 'failure', 'errorCode' => '1001', 'errorMessage' => 'api credentials not found')),
		'no connection' => false,
		'an empty body' => '',
		'not JSON' => '<html>Bad gateway</html>',
		'no bank' => json_encode(array('status' => 'success', 'installmentDetails' => array())),
		'a bank without prices' => json_encode(array('status' => 'success', 'installmentDetails' => array(array('cardFamilyName' => 'Paraf')))),
		'a price row without amounts' => json_encode(array('status' => 'success', 'installmentDetails' => array(array(
			'installmentPrices' => array(array('installmentNumber' => 1), array('installmentNumber' => 2, 'installmentPrice' => 250)),
		)))),
	);

	foreach ($replies as $name => $reply) {
		$run = installment_options_run($reply);

		if ($run === null) {
			pg_assert_true(true, 'PHP cannot be started again here');
			return;
		}

		pg_assert_same(array(), $run['warnings'], $name . ': no warning');
		pg_assert_same(installment_options_answer(), $run['answer'], $name . ': no installment is supported');
	}
}

function test_installment_options_full_answer_keeps_its_values()
{
	$reply = installment_options_reply(array(1 => 499.95, 2 => 510, 3 => 519.95, 6 => 540, 9 => 559.95, 12 => 600));
	$run = installment_options_run($reply);

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	$full = array(
		'two' => array('$255', '$510', '1', '$10.05'),
		'three' => array('$173.32', '$519.95', '1', '$20'),
		'six' => array('$90', '$540', '1', '$40.05'),
		'nine' => array('$62.22', '$559.95', '1', '$60'),
		'twelve' => array('$50', '$600', '1', '$100.05'),
	);
	pg_assert_same(array(), $run['warnings'], 'no warning');
	pg_assert_same(installment_options_answer($full), $run['answer'], 'every count with its amounts');
	pg_assert_same(1, count($run['asked']), 'iyzico is asked once');
	pg_assert_contains('https://sandbox-api.iyzipay.com/', $run['asked'][0][0]);
	pg_assert_same('552879', $run['asked'][0][1]['binNumber'], 'the first six digits of the card');
	pg_assert_same('EN', $run['asked'][0][1]['locale']);

	$run = installment_options_run($reply, 3);
	pg_assert_same(installment_options_answer(array('two' => $full['two'], 'three' => $full['three'])), $run['answer'], 'nothing past the configured limit');
}

// A bank that offers fewer counts: each amount stays under its own count.
function test_installment_options_fewer_installments()
{
	$run = installment_options_run(installment_options_reply(array(1 => 499.95)));

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_same(array(), $run['warnings'], 'a single payment only: no warning');
	pg_assert_same(installment_options_answer(), $run['answer'], 'a single payment only');

	$run = installment_options_run(installment_options_reply(array(1 => 499.95, 3 => 519.95, 6 => 540)));
	pg_assert_same(array(), $run['warnings'], '3 and 6: no warning');
	pg_assert_same(installment_options_answer(array(
		'three' => array('$173.32', '$519.95', '1', '$20'),
		'six' => array('$90', '$540', '1', '$40.05'),
	)), $run['answer'], '3 and 6 are not shown as 2 and 3');
}

<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for Link's wallet in Stripe's Payment Element: kept out while the
 * shop's Link switch is off, left to Stripe while it is on, on the checkout
 * (assets/js/payment_hosted.js) and in the storefront API's trial application
 * (tools/storefront_trial_app.php). Stripe.js is a stand-in.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/payments/stripe.php');
require_once(dirname(__DIR__) . '/tools/storefront_trial_app.php');

// What each script passes to elements.create() for a list of method types, in
// the order the boxes are drawn; null without Node. The checkout is drawn for
// a payment and then again for a card only saved.
function payment_stripe_link_wallet_test_created($types)
{
	$out = array();
	$code = 1;

	if (function_exists('exec')) {
		@exec('node --version 2>&1', $out, $code);
	}

	if ($code !== 0) {
		return null;
	}

	$script = <<<'JS'
var fs = require('fs');
var types = JSON.parse(process.argv[4]);
var seen = { checkout: [], trial: [] };

function stripe(list) {
    return function () {
        return { elements: function () {
            return { create: function () {
                list.push(Array.prototype.slice.call(arguments));
                return { mount: function () {}, destroy: function () {} };
            } };
        } };
    };
}

var client = { publishable_key: 'pk_test_123', amount: 4714, currency: 'eur', payment_method_types: types,
    other: { publishable_key: 'pk_test_123', mode: 'setup', currency: 'eur', payment_method_types: types } };
var form = {
    querySelector: function (selector) { return selector.indexOf('payment_token') > 0 ? { value: '' } : null; },
    querySelectorAll: function () { return []; },
    addEventListener: function () {}, contains: function () { return true; }
};
var box = {
    style: {}, parentNode: form,
    closest: function () { return form; },
    getAttribute: function () { return JSON.stringify({ driver: 'stripe', client: client }); },
    querySelector: function (selector) { return selector === '.pg-eo-hosted-card-element' ? {} : null; }
};
new Function('window', 'document', fs.readFileSync(process.argv[2], 'utf8'))({ Stripe: stripe(seen.checkout) }, {
    readyState: 'complete', addEventListener: function () {},
    querySelectorAll: function (selector) { return selector === '[data-pg-payment-hosted]' ? [box] : []; }
});
form.pgHosted.total(0);

var pay = {
    getAttribute: function () { return JSON.stringify({ client: client, billing: {} }); },
    querySelector: function () { return {}; }, addEventListener: function () {}
};
new Function('window', 'document', fs.readFileSync(process.argv[3], 'utf8'))({ Stripe: stripe(seen.trial) }, {
    getElementById: function (id) { return id === 'pay' ? pay : {}; }
});

console.log(JSON.stringify(seen));
JS;

	$file = tempnam(sys_get_temp_dir(), 'pglink');
	$trial = tempnam(sys_get_temp_dir(), 'pgtrial');
	file_put_contents($file, $script);
	file_put_contents($trial, storefront_trial_script());
	$out = array();
	exec('node ' . escapeshellarg($file) . ' ' . escapeshellarg(PG_FUNCTIONS_DIR . '/assets/js/payment_hosted.js') . ' ' . escapeshellarg($trial) . ' ' . escapeshellarg(json_encode($types)) . ' 2>&1', $out, $code);
	unlink($file);
	unlink($trial);

	$seen = json_decode(implode("\n", $out), true);
	pg_assert_true(is_array($seen), 'node ran: ' . implode("\n", $out));

	return $seen;
}

function test_payment_stripe_link_wallet_is_kept_out_while_link_is_off()
{
	$never = array('payment', array('wallets' => array('link' => 'never')));

	// Another method switched on does not bring the wallet back.
	foreach (array(array(), array('klarna' => true)) as $methods) {
		$types = pg_payment_stripe_method_types('EUR', array('link' => false, 'methods' => $methods));
		$seen = payment_stripe_link_wallet_test_created($types);

		if ($seen === null) {
			return;
		}

		pg_assert_same(array('checkout' => array($never, $never), 'trial' => array($never)), $seen, implode(', ', $types));
	}
}

function test_payment_stripe_link_wallet_is_left_alone_while_link_is_on()
{
	foreach (array(false, true) as $recurring) {
		$seen = payment_stripe_link_wallet_test_created(pg_payment_stripe_method_types('EUR', array('link' => true), $recurring));

		if ($seen === null) {
			return;
		}

		pg_assert_same(array('checkout' => array(array('payment'), array('payment')), 'trial' => array(array('payment'))), $seen);
	}
}

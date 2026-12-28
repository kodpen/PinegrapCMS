<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The payment method script of the classic checkout pages,
 * software.init_payment_method() of frontend.src.js and of its twin
 * frontend.min.js, run under Node against a small stand-in for jQuery: a page
 * without a card number field (only offline payment, a gift card, an outside
 * payment page, nothing at all) runs it to its end as a page with one does,
 * and the surcharge rows, the card fields and the button's label follow the
 * chosen method.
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

// The function's own text, "function() {...}"; '' when it is not found.
function checkout_payment_method_script_test_function($suffix)
{
	$source = (string) pg_test_read_source(dirname(__DIR__) . '/pinegrap/frontend.' . $suffix . '.js');

	if (!preg_match('/init_payment_method: ?(function\(\) ?\{.*?\}),\s*init_product_attributes:/s', $source, $found)) {
		return '';
	}

	return $found[1];
}

function checkout_payment_method_script_test_harness()
{
	return <<<'JS'
var vm = require('vm');

// page: card (the card fields), cvc, hidden (the only method), methods (the
// radios), paypal_label, iyzico_label, surcharge. picks: the methods clicked in turn.
function report(script, page, picks) {
    var chosen = page.chosen || '', handler = null, shown = {}, required = {}, enhanced = [], errors = [], states = [];
    var button = { value: 'Purchase', attrs: {} };

    if (page.paypal_label) { button.attrs['data-paypal-label'] = 'Continue to PayPal'; }
    if (page.iyzico_label) { button.attrs['data-iyzico-label'] = 'Continue to iyzico'; }

    function field(name, there) {
        return {
            length: there ? 1 : 0,
            prop: function (key, on) { if (there) { required[name] = on; } },
            payment: function () { if (there) { enhanced.push(name); } },
            closest: function () { return { submit: function () {} }; }
        };
    }

    // A part of the page as jQuery and the browser treat it: a class with a display of its own
    // (page.flex, Bootstrap's d-flex) beats a plain inline "none", not an !important one.
    function part(name, there, flex) {
        var display = '', priority = '';
        var element = { style: {
            getPropertyPriority: function () { return priority; },
            setProperty: function (key, value, important) { display = value; priority = important || ''; }
        } };
        function look() { if (there) { shown[name] = display !== 'none' || (!!flex && !priority); } }
        var set = {
            length: there ? 1 : 0,
            queue: function (fn) { if (there) { fn.call(element, function () {}); } return set; },
            slideDown: function () { if (display === 'none' && !priority) { display = ''; } look(); return set; },
            slideUp: function (done) { if (display !== 'none') { display = 'none'; priority = ''; } if (there && done) { done.call(element); } look(); return set; }
        };
        return set;
    }

    var parts = {
        'input[name=card_number]': field('card_number', page.card),
        'input[name=expiration]': field('expiration', page.card),
        'input[name=cardholder]': field('cardholder', false),
        'input[name=card_verification_number]': field('card_verification_number', page.card && page.cvc !== false),
        '.credit_debit_card': part('card', page.card),
        '.surcharge_row': part('surcharge', page.surcharge, page.flex),
        '.surcharge_total_row': part('surcharge_total', page.surcharge, page.flex),
        '.total_row': part('total', true, page.flex),
        '.purchase_button': {
            is: function () { return true; },
            val: function (value) { if (!arguments.length) { return button.value; } button.value = value; },
            attr: function (key, value) { if (arguments.length < 2) { return button.attrs[key]; } button.attrs[key] = value; }
        },
        'input[type=hidden][name=payment_method]': { val: function () { return page.hidden; } },
        'input[type=radio][name=payment_method]:checked': { val: function () { return chosen || undefined; } },
        'input[type=radio][name=payment_method]': { click: function (fn) { handler = fn; } }
    };

    function state() { states.push({ shown: JSON.parse(JSON.stringify(shown)), required: JSON.parse(JSON.stringify(required)), label: button.value }); }
    function run(fn) { try { fn(); } catch (e) { errors.push(String(e.message || e)); } state(); }

    var world = vm.createContext({ software_$: function (selector) { return parts[selector]; } });
    var init = vm.runInContext('(' + script + ')', world);

    run(init);
    (picks || []).forEach(function (method) { chosen = method; run(function () { if (handler) { handler(); } }); });

    return { errors: errors, states: states, enhanced: enhanced, listens: handler !== null };
}

var out = {};
Object.keys(SCRIPTS).forEach(function (suffix) {
    out[suffix] = {};
    Object.keys(CASES).forEach(function (name) { out[suffix][name] = report(SCRIPTS[suffix], CASES[name].page, CASES[name].picks); });
});
process.stdout.write(JSON.stringify(out));
JS;
}

// The answers for each twin, "frontend.<suffix>.js" => answer; empty without Node.
function checkout_payment_method_script_test_run($page, $picks = array())
{
	if (!function_exists('exec')) {
		return array();
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);
	$file = ($code === 0) ? @tempnam(sys_get_temp_dir(), 'pgpay') : false;

	if ($file === false) {
		return array();
	}

	file_put_contents($file, 'var SCRIPTS = ' . json_encode(array(
		'src' => checkout_payment_method_script_test_function('src'),
		'min' => checkout_payment_method_script_test_function('min'),
	)) . ', CASES = ' . json_encode(array('case' => array('page' => $page, 'picks' => $picks))) . ";\n"
		. checkout_payment_method_script_test_harness());

	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	$answer = json_decode(implode("\n", $out), true);
	pg_assert_true(is_array($answer), 'the script ran: ' . implode("\n", $out));

	return is_array($answer)
		? array('frontend.src.js' => $answer['src']['case'], 'frontend.min.js' => $answer['min']['case'])
		: array();
}

function test_checkout_payment_method_script_is_found_in_both_twins()
{
	pg_assert_true(checkout_payment_method_script_test_function('src') !== '', 'frontend.src.js');
	pg_assert_true(checkout_payment_method_script_test_function('min') !== '', 'frontend.min.js');
}

function test_checkout_without_card_fields_runs_to_its_end()
{
	$pages = array(
		'only offline payment'     => array('hidden' => 'Offline Payment'),
		'only an outside page'     => array('hidden' => 'PayTR'),
		'no method, a gift card'   => array(),
		'offline and outside page' => array('chosen' => 'Offline Payment'),
	);

	foreach ($pages as $name => $page) {
		foreach (checkout_payment_method_script_test_run($page + array('card' => false), array('PayTR')) as $file => $answer) {
			pg_assert_same(array(), $answer['errors'], $file . ', ' . $name . ': no script fails');
			pg_assert_true($answer['listens'], $file . ', ' . $name . ': a choice is followed');
			pg_assert_same(array(), $answer['enhanced'], $file . ', ' . $name . ': no card field to format');
			pg_assert_same('Purchase', $answer['states'][1]['label'], $file . ', ' . $name . ': the label');
		}
	}
}

function test_checkout_without_card_fields_shows_the_total_without_a_surcharge()
{
	$page = array('card' => false, 'surcharge' => true, 'hidden' => 'Offline Payment');

	foreach (checkout_payment_method_script_test_run($page) as $file => $answer) {
		pg_assert_same(array('surcharge' => false, 'surcharge_total' => false, 'total' => true), $answer['states'][0]['shown'], $file);
	}
}

function test_checkout_without_card_fields_names_paypal_on_the_button()
{
	$page = array('card' => false, 'paypal_label' => true);

	foreach (checkout_payment_method_script_test_run($page, array('PayPal Express Checkout', 'Offline Payment')) as $file => $answer) {
		pg_assert_same(array('Purchase', 'Continue to PayPal', 'Purchase'), array_column($answer['states'], 'label'), $file);
	}

	foreach (checkout_payment_method_script_test_run($page + array('hidden' => 'PayPal Express Checkout')) as $file => $answer) {
		pg_assert_same('Continue to PayPal', $answer['states'][0]['label'], $file . ', the only method');
	}
}

function test_checkout_names_iyzico_on_the_button()
{
	$page = array('card' => false, 'paypal_label' => true, 'iyzico_label' => true);
	$picks = array('Pay With Iyzico', 'PayPal Express Checkout', 'Pay With Iyzico', 'Offline Payment');

	foreach (checkout_payment_method_script_test_run($page, $picks) as $file => $answer) {
		pg_assert_same(array('Purchase', 'Continue to iyzico', 'Continue to PayPal', 'Continue to iyzico', 'Purchase'), array_column($answer['states'], 'label'), $file);
	}

	foreach (checkout_payment_method_script_test_run($page + array('hidden' => 'Pay With Iyzico')) as $file => $answer) {
		pg_assert_same('Continue to iyzico', $answer['states'][0]['label'], $file . ', the only method');
	}
}

// A layout of the site's own may print the button without the labels.
function test_checkout_button_without_a_label_keeps_its_text()
{
	foreach (checkout_payment_method_script_test_run(array('card' => false), array('PayPal Express Checkout', 'Pay With Iyzico')) as $file => $answer) {
		pg_assert_same(array('Purchase', 'Purchase', 'Purchase'), array_column($answer['states'], 'label'), $file);
	}
}

function test_checkout_with_card_fields_follows_the_choice()
{
	$page = array('card' => true, 'surcharge' => true, 'paypal_label' => true);
	$picks = array('Credit/Debit Card', 'Offline Payment', 'PayPal Express Checkout');

	foreach (checkout_payment_method_script_test_run($page, $picks) as $file => $answer) {
		pg_assert_same(array(), $answer['errors'], $file . ': no script fails');
		pg_assert_same(array(false, true, false, false), array_column(array_column($answer['states'], 'shown'), 'surcharge'), $file . ': the surcharge');
		pg_assert_same(array(true, false, true, true), array_column(array_column($answer['states'], 'shown'), 'total'), $file . ': the total without it');
		pg_assert_same(array(false, true, false, false), array_column(array_column($answer['states'], 'shown'), 'card'), $file . ': the card fields');

		foreach (array('card_number', 'expiration', 'card_verification_number') as $field) {
			pg_assert_same(array(false, true, false, false), array_column(array_column($answer['states'], 'required'), $field), $file . ': ' . $field . ' is required');
		}

		pg_assert_same(array('card_number', 'expiration', 'card_verification_number'), $answer['enhanced'], $file . ': the fields are formatted');
	}
}

function test_checkout_rows_with_a_display_class_follow_the_choice()
{
	$page = array('card' => true, 'surcharge' => true, 'flex' => true);
	$picks = array('Credit/Debit Card', 'Offline Payment', 'Credit/Debit Card');

	foreach (checkout_payment_method_script_test_run($page, $picks) as $file => $answer) {
		$shown = array_column($answer['states'], 'shown');
		pg_assert_same(array(false, true, false, true), array_column($shown, 'surcharge'), $file . ': the surcharge');
		pg_assert_same(array(false, true, false, true), array_column($shown, 'surcharge_total'), $file . ': the total with it');
		pg_assert_same(array(true, false, true, false), array_column($shown, 'total'), $file . ': the total without it');
	}
}

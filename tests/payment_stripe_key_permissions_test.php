<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the permissions a restricted Stripe key needs: every endpoint
 * the driver calls is named here with its permission, the driver's list
 * covers them all, and the help of Secret Key prints that list.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/payments.php');
require_once(PG_FUNCTIONS_DIR . '/includes/payments/stripe.php');

/**
 * The endpoints and the permission of each, by Stripe's API permissions
 * reference (docs/memory/commerce/payment-stripe-restricted-key.md).
 */
function payment_stripe_key_permissions_test_endpoints()
{
	return array(
		'GET /v1/checkout/sessions/{id}'          => 'checkout_session_read',
		'GET /v1/customers/{id}/payment_methods'  => 'payment_method_read',
		'GET /v1/payment_intents'                 => 'payment_intent_read',
		'GET /v1/payment_intents/{id}'            => 'payment_intent_read',
		'GET /v1/payment_methods/{id}'            => 'payment_method_read',
		'GET /v1/refunds'                         => 'charge_read',
		'GET /v1/setup_intents/{id}'              => 'setup_intent_read',
		'POST /v1/checkout/sessions'              => 'checkout_session_write',
		'POST /v1/customers'                      => 'customer_write',
		'POST /v1/payment_intents'                => 'payment_intent_write',
		'POST /v1/payment_intents/{id}/cancel'    => 'payment_intent_write',
		'POST /v1/payment_intents/{id}/confirm'   => 'payment_intent_write',
		'POST /v1/payment_methods/{id}/detach'    => 'payment_method_write',
		'POST /v1/refunds'                        => 'charge_write',
		'POST /v1/setup_intents'                  => 'setup_intent_write',
		'POST /v1/setup_intents/{id}/cancel'      => 'setup_intent_write',
	);
}

function test_payment_stripe_key_permissions_name_every_endpoint()
{
	// Comments name the function too; only the code is read.
	$source = php_strip_whitespace(PG_FUNCTIONS_DIR . '/includes/payments/stripe.php');
	$calls = preg_match_all('/(?<!function )pg_payment_stripe_call\(/', $source);
	preg_match_all("/(?<!function )pg_payment_stripe_call\\(\\\$http, \\\$settings, '(GET|POST)', ('\\/v1\\/[^,)]*)/", $source, $found, PREG_SET_ORDER);
	pg_assert_same($calls, count($found), 'every call names its method and path where it is made');

	$called = array();

	foreach ($found as $call) {
		// '/v1/x/' . $id . '/cancel' reads /v1/x/{id}/cancel.
		$called[] = $call[1] . ' ' . str_replace("'", '', preg_replace('/\' \. \$[^\']+(?: \. \'|$)/', '{id}', $call[2]));
	}

	$called = array_values(array_unique($called));
	sort($called);
	pg_assert_same(array_keys(payment_stripe_key_permissions_test_endpoints()), $called, 'the driver calls the endpoints listed here and no other: a new one is added here, to pg_payment_stripe_key_permissions() and to the memory file');
}

function test_payment_stripe_key_permissions_cover_the_endpoints()
{
	$permissions = pg_payment_stripe_key_permissions();
	$given = array_merge($permissions['payments'], $permissions['subscriptions']);

	foreach (payment_stripe_key_permissions_test_endpoints() as $endpoint => $needed) {
		pg_assert_true(in_array($needed, $given, true) || in_array(str_replace('_read', '_write', $needed), $given, true), $endpoint . ' has ' . $needed);
	}
}

function test_payment_stripe_key_permissions_are_in_the_help()
{
	$help = array_column(pg_payment_fields('stripe'), 'help', 'name');

	foreach (pg_payment_stripe_key_permissions() as $codes) {
		pg_assert_contains(implode(', ', $codes), $help['secret_key']);
	}
}

<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Sends Stripe's messages to pg_payment_callback_receive() as it is, for
 * tests/payment_held_message_test.php. The order is a row kept here; the lock,
 * the completion and what the shop is told are played and noted. The names are
 * in a namespace, where the receiver finds them before the store's own.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace PaymentMessageScene;

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

class Answered extends \Exception {}

class Scene
{
	public static $order = array();
	public static $body = '';
	public static $lock = true;
	// What another request does while the message waits for the order's lock,
	// and after the message has read the order.
	public static $while_waiting = null;
	public static $before_completion = null;
	public static $placed = 0;
	public static $asked = 0;
	public static $log = array();
	public static $alerts = array();
}

// Placing the order: only one that is still incomplete is changed
// (pg_order_complete_query()).
function place($transaction_id)
{
	if (Scene::$order['status'] !== 'incomplete') {
		return false;
	}

	Scene::$order = array('status' => 'complete', 'order_number' => '1001', 'transaction_id' => $transaction_id) + Scene::$order;
	Scene::$placed++;

	return true;
}

function start($order)
{
	Scene::$order = $order;
	Scene::$lock = true;
	Scene::$while_waiting = null;
	Scene::$before_completion = null;
	Scene::$placed = 0;
	Scene::$asked = 0;
	Scene::$log = array();
	Scene::$alerts = array();
}

function send($body)
{
	$before = array($_SERVER, $_GET);
	$_SERVER['REQUEST_METHOD'] = 'POST';
	$_GET = array('driver' => 'stripe');
	unset($_SERVER['CONTENT_LENGTH']);
	Scene::$body = $body;
	$said = null;

	try {
		pg_payment_callback_receive();
	} catch (Answered $answered) {
		$said = json_decode($answered->getMessage(), true);
	}

	list($_SERVER, $_GET) = $before;

	return $said;
}

function file_get_contents($path) { return ($path === 'php://input') ? Scene::$body : \file_get_contents($path); }
function pg_payment_callback_answer($http, $data) { throw new Answered(json_encode(array('http' => $http) + $data)); }
function pg_payment_can($key, $what) { return ($what === 'notify'); }
function pg_payment_call($key, $what, $with) { return \payment_stripe_webhook_test_notify($with[1]); }
function pg_payment_notify_order($answer) { return Scene::$order; }
function pg_payment_let_go_find($answer, $order) { return null; }
function pg_payment_notify_wait_placed($answer, $order, $read, $wait) { return $order; }
function pg_payment_notify_attempt_started($answer) { return 'unknown'; }
function pg_base_move_message_order($answer, $order) { return $order; }
function pg_order_amount_currency($order, $base) { return 'TRY'; }
function pg_subscription_checkout_record($order_id, $key, $answer) {}
function pg_payment_fee_record($order_id, $answer) {}
function log_activity($line, $user) { Scene::$log[] = $line; }
function pg_ops_alert($type, $text, $subject) { Scene::$alerts[] = $text; }

function pg_payment_order_lock($order_id, $seconds)
{
	if (Scene::$while_waiting !== null) {
		$other = Scene::$while_waiting;
		Scene::$while_waiting = null;
		$other();
	}

	return Scene::$lock;
}

function pg_order_complete_from_payment($order_id, $status, $paid, $driver)
{
	Scene::$asked++;

	if (Scene::$before_completion !== null) {
		$other = Scene::$before_completion;
		$other();
	}

	return place($paid['transaction_id']) ? array('status' => 'completed', 'order_number' => '1001') : array('status' => 'nothing');
}

eval('namespace PaymentMessageScene; ' . \pg_test_function_source('pg_payment_callback_receive'));

<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the payment tests put in Stripe's place: the answer to a created
 * intent, and a Stripe that keeps its payments. Not a test file: a test
 * requires it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The intent a create call answers: not confirmed, for what was asked. null for
// any other call, a renewal's (created and confirmed in one) included.
function payment_stripe_test_opened($method, $path, $params, $id = 'pi_3Abc')
{
	if (($method . ' ' . $path !== 'POST /v1/payment_intents') || !empty($params['confirm'])) {
		return null;
	}

	return array('object' => 'payment_intent', 'id' => $id, 'status' => 'requires_payment_method') + $params;
}

/**
 * Stripe with a memory. 'lose' answers are dropped after the work is done,
 * 'refuse' declines the card, 'change' alters what an intent is answered with.
 */
class Payment_Second_Try_Stripe
{
	public $intents = array();
	public $by_key = array();
	public $calls = array();
	public $charged = 0;
	public $lose = array();
	public $refuse = false;
	public $change = array();

	public function http()
	{
		return function ($secret, $method, $path, $params, $key) {
			$this->calls[] = $method . ' ' . $path;
			$body = $this->answer($method, $path, $params, $key);

			foreach ($this->lose as $lost) {
				if (preg_match($lost, $method . ' ' . $path) === 1) {
					return array('status' => 0, 'body' => null, 'error' => 'Operation timed out');
				}
			}

			return array('status' => ($body === null) ? 404 : 200, 'body' => $body, 'error' => '');
		};
	}

	private function answer($method, $path, $params, $key)
	{
		if (($method === 'POST') && ($path === '/v1/payment_intents')) {
			if (($key !== '') && isset($this->by_key[$key])) {
				return $this->intents[$this->by_key[$key]];
			}

			$id = 'pi_' . (count($this->intents) + 1) . 'Made';
			$this->by_key[$key] = $id;
			$this->intents[$id] = payment_stripe_test_intent(array('id' => $id, 'amount' => $params['amount'], 'status' => 'requires_payment_method', 'metadata' => $params['metadata']));

			if (!empty($params['confirm'])) {
				$this->confirm($id);
			}

			return $this->intents[$id];
		}

		if (preg_match('#^/v1/payment_intents/(pi_\w+)(/confirm|/cancel)?$#', $path, $part) !== 1 || !isset($this->intents[$part[1]])) {
			return null;
		}

		if (($part[2] ?? '') === '/confirm') {
			$this->confirm($part[1]);
		} elseif (($part[2] ?? '') === '/cancel') {
			$this->intents[$part[1]]['status'] = 'canceled';
		}

		return $this->intents[$part[1]];
	}

	private function confirm($id)
	{
		if ($this->intents[$id]['status'] === 'succeeded') {
			return;
		}

		if ($this->refuse) {
			$this->intents[$id]['last_payment_error'] = array('type' => 'card_error', 'code' => 'card_declined', 'decline_code' => 'insufficient_funds', 'message' => 'declined');

			return;
		}

		$this->charged++;
		$this->intents[$id] = $this->change + array('status' => 'succeeded', 'latest_charge' => array('id' => 'ch_1', 'refunded' => false, 'amount_refunded' => 0)) + $this->intents[$id];
	}
}

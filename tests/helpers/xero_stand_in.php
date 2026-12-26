<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A Xero organisation kept in memory, answering the calls the accounting
 * sync driver makes: items found by code or by id (an inactive one is not
 * found by code, yet its code stays taken), items made, invoices and credit
 * notes that move the count of an item tracked as inventory by the line's
 * Quantity, and a repeated Idempotency-Key answered with the first answer.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

class xero_stand_in
{
	public $items = array();
	public $documents = array();
	public $calls = array();

	// The next answers to a write of these collections are lost on the way.
	public $lost = array();

	private $answers = array();
	private $last_id = 0;

	private function id()
	{
		return sprintf('00000000-0000-4000-8000-%012d', ++$this->last_id);
	}

	/**
	 * An item the shop has made there itself.
	 *
	 * @param array $item Code, IsTrackedAsInventory, QuantityOnHand, inactive
	 * @return string its ItemID
	 */
	public function item(array $item)
	{
		$id = $this->id();
		$this->items[$id] = $item + array('ItemID' => $id, 'IsTrackedAsInventory' => false);

		return $id;
	}

	private function answer(array $data, $status = 200)
	{
		return array('ok' => $status < 300, 'status' => $status, 'data' => $data, 'body' => '', 'error' => '', 'headers' => array());
	}

	private function refused($message)
	{
		return $this->answer(array('Message' => 'A validation exception occurred', 'Elements' => array(array('ValidationErrors' => array(array('Message' => $message))))), 400);
	}

	/** Answers as pg_connect_api() does. */
	public function call($method, $url, array $options)
	{
		$parts = parse_url($url);
		parse_str((string) ($parts['query'] ?? ''), $query);
		$path = explode('/', preg_replace('#^/api\.xro/2\.0/#', '', $parts['path']));
		$this->calls[] = $method . ' ' . implode('/', $path) . (isset($query['where']) ? ' ' . $query['where'] : '');

		if ($method === 'GET') {
			return $this->read($path, (string) ($query['where'] ?? ''));
		}

		$key = '';

		foreach ($options['headers'] as $header) {
			$key = (strpos($header, 'Idempotency-Key: ') === 0) ? substr($header, 17) : $key;
		}

		if (!isset($this->answers[$key])) {
			$this->answers[$key] = $this->write($path[0], json_decode($options['body'], true)[$path[0]][0]);
		}

		$lost = array_search($path[0], $this->lost, true);

		if ($lost !== false) {
			unset($this->lost[$lost]);

			return array('ok' => false, 'status' => 0, 'data' => null, 'body' => '', 'error' => 'timed out', 'headers' => array());
		}

		return $this->answers[$key];
	}

	/** Xero forgets the keys after six minutes. */
	public function forget_keys()
	{
		$this->answers = array();
	}

	private function read(array $path, $where)
	{
		if ($path[0] !== 'Items') {
			return $this->answer(array($path[0] => array()));
		}

		if (isset($path[1])) {
			return isset($this->items[$path[1]]) ? $this->answer(array('Items' => array($this->items[$path[1]]))) : $this->answer(array(), 404);
		}

		if (!preg_match('/^Code=="([^"]*)"$/', $where, $asked)) {
			return $this->refused('Invalid where clause');
		}

		return $this->answer(array('Items' => array_values(array_filter($this->items, function ($item) use ($asked) {
			return empty($item['inactive']) && ($item['Code'] === $asked[1]);
		}))));
	}

	private function by_code($code)
	{
		foreach ($this->items as $id => $item) {
			if ($item['Code'] === $code) {
				return $id;
			}
		}

		return '';
	}

	private function write($collection, array $body)
	{
		if ($collection === 'Contacts') {
			return $this->answer(array('Contacts' => array(array('ContactID' => $this->id()))));
		}

		if ($collection === 'Payments') {
			return $this->answer(array('Payments' => array(array('PaymentID' => $this->id()))));
		}

		if ($collection === 'Items') {
			if (mb_strlen($body['Code']) > 30) {
				return $this->refused('The Code field must be a maximum of 30 characters');
			}

			if ($this->by_code($body['Code']) !== '') {
				return $this->refused('The Code is in use');
			}

			return $this->answer(array('Items' => array($this->items[$this->item($body)])));
		}

		$back = ($collection === 'CreditNotes') ? 1 : -1;
		$lines = array();

		foreach ($body['LineItems'] as $line) {
			$code = (string) ($line['ItemCode'] ?? '');

			if (($code !== '') && ($this->by_code($code) === '')) {
				return $this->refused('Item code \'' . $code . '\' is not valid');
			}

			if (($back === 1) && isset($line['DiscountAmount'])) {
				return $this->refused('A credit note takes no discount');
			}

			$item = $this->items[$this->by_code($code)] ?? array();

			if (($back === -1) && !empty($item['IsTrackedAsInventory']) && ($item['QuantityOnHand'] < $line['Quantity'])) {
				return $this->refused('Not enough of the item on hand');
			}

			$lines[] = array('item' => $code, 'quantity' => $line['Quantity'], 'text' => $line['Description'], 'tax' => $line['TaxAmount'],
				'amount' => round($line['Quantity'] * $line['UnitAmount'], 2) - ($line['DiscountAmount'] ?? 0));
		}

		foreach ($lines as $line) {
			$id = $this->by_code($line['item']);

			if (($id !== '') && !empty($this->items[$id]['IsTrackedAsInventory'])) {
				$this->items[$id]['QuantityOnHand'] += $back * $line['quantity'];
			}
		}

		$this->documents[] = array('collection' => $collection, 'lines' => $lines);

		return $this->answer(array($collection => array(array((($back === 1) ? 'CreditNoteID' : 'InvoiceID') => $this->id()))));
	}
}

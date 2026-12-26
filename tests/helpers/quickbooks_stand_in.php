<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A QuickBooks company kept in memory, answering the calls the accounting
 * sync driver makes: items found by name (an inactive one is not found, yet
 * its name stays taken), items made and updated, sales and credits that move
 * the count of an item tracked as stock by the line's Qty, and a repeated
 * requestid answered with the first write.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

class quickbooks_stand_in
{
	public $items = array();
	public $documents = array();
	public $calls = array();
	private $answers = array();
	private $last_id = 100;

	/**
	 * An item the shop has made there itself.
	 *
	 * @param array $item Name, Type, QtyOnHand, Active, IncomeAccountRef
	 * @return string its Id
	 */
	public function item(array $item)
	{
		$id = (string) ++$this->last_id;
		$this->items[$id] = $item + array('Id' => $id, 'SyncToken' => '0', 'Type' => 'NonInventory', 'Active' => true,
			'IncomeAccountRef' => array('value' => '79'));

		return $id;
	}

	private function fault($code, $message)
	{
		return $this->answer(array('Fault' => array('Error' => array(array('Message' => $message, 'code' => (string) $code)), 'type' => 'ValidationFault')), 400);
	}

	private function answer(array $data, $status = 200)
	{
		return array('ok' => $status < 300, 'status' => $status, 'data' => $data, 'body' => '', 'error' => '', 'headers' => array());
	}

	/** Answers as pg_connect_api() does. */
	public function call($method, $url, array $options)
	{
		$parts = parse_url($url);
		parse_str((string) ($parts['query'] ?? ''), $query);
		$path = explode('/', preg_replace('#^/v3/company/[^/]+/#', '', $parts['path']));
		$body = isset($options['body']) ? json_decode($options['body'], true) : null;
		$this->calls[] = $method . ' ' . implode('/', $path) . (isset($query['query']) ? ' ' . $query['query'] : '');

		if ($path[0] === 'query') {
			return $this->query($query['query']);
		}

		if ($method === 'GET') {
			return isset($this->items[$path[1]]) ? $this->answer(array('Item' => $this->items[$path[1]])) : $this->fault(610, 'Object Not Found');
		}

		$key = (string) ($query['requestid'] ?? '');

		if (isset($this->answers[$key])) {
			return $this->answers[$key];
		}

		$answer = $this->write($path[0], $body);

		if ($answer['ok'] && ($key !== '')) {
			$this->answers[$key] = $answer;
		}

		return $answer;
	}

	private function query($sql)
	{
		if (!preg_match("/^select ([\w, ]+) from (\w+) where (\w+) = '([^']*)' maxresults 1$/", $sql, $asked)) {
			return $this->fault(4000, 'Error parsing query');
		}

		$rows = array();

		foreach (($asked[2] === 'Item') ? $this->items : array() as $item) {
			if ($item['Active'] && (mb_strtolower($item['Name']) === mb_strtolower($asked[4]))) {
				$rows[] = array_intersect_key($item, array_flip(array_map('trim', explode(',', $asked[1]))));
				break;
			}
		}

		return $this->answer(array('QueryResponse' => $rows ? array('Item' => $rows) : array()));
	}

	private function write($entity, array $body)
	{
		if ($entity === 'customer') {
			return $this->answer(array('Customer' => array('Id' => '7', 'SyncToken' => '0')));
		}

		if ($entity === 'item') {
			if (isset($body['Id'])) {
				$this->items[$body['Id']] = $body + $this->items[$body['Id']];

				return $this->answer(array('Item' => $this->items[$body['Id']]));
			}

			if ((mb_strlen($body['Name']) > 100) || (strpbrk($body['Name'], ":\t\r\n") !== false)) {
				return $this->fault(2050, 'String length is either shorter or longer than supported by specification');
			}

			foreach ($this->items as $item) {
				if (mb_strtolower($item['Name']) === mb_strtolower($body['Name'])) {
					return $this->fault(6240, 'Duplicate Name Exists Error');
				}
			}

			return $this->answer(array('Item' => $this->items[$this->item($body)]));
		}

		$back = in_array($entity, array('creditmemo', 'refundreceipt'), true) ? 1 : -1;
		$lines = array();

		foreach ($body['Line'] as $line) {
			$detail = $line['SalesItemLineDetail'];
			$item = $detail['ItemRef']['value'];

			if (!isset($this->items[$item])) {
				return $this->fault(2500, 'Invalid Reference Id');
			}

			if (round($detail['Qty'] * $detail['UnitPrice'], 2) !== round($line['Amount'], 2)) {
				return $this->fault(6070, 'Amount calculation incorrect in the request');
			}

			$lines[] = array('item' => $this->items[$item]['Name'], 'qty' => $detail['Qty'], 'amount' => $line['Amount'], 'text' => $line['Description']);
		}

		foreach ($body['Line'] as $line) {
			$item = $line['SalesItemLineDetail']['ItemRef']['value'];

			if ($this->items[$item]['Type'] === 'Inventory') {
				$this->items[$item]['QtyOnHand'] += $back * $line['SalesItemLineDetail']['Qty'];
			}
		}

		$id = (string) ++$this->last_id;
		$this->documents[] = array('entity' => $entity, 'lines' => $lines);
		$names = array('salesreceipt' => 'SalesReceipt', 'invoice' => 'Invoice', 'refundreceipt' => 'RefundReceipt', 'creditmemo' => 'CreditMemo');

		return $this->answer(array($names[$entity] => array('Id' => $id, 'SyncToken' => '0')));
	}
}

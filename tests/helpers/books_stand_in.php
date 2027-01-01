<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The books of a Xero organisation or a QuickBooks company kept in memory:
 * what the accounting sync sends for orders without the ERP module, with the
 * money on each account and the tax on each side. Records are made, paid,
 * voided and deleted; a repeated key is answered with the first answer, made
 * or voided since, until the keys are forgotten; an answer can be lost on the
 * way, and a reading can be refused. Xero's lists are filtered by one field.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

class books_stand_in
{
	// id => type, total, tax, lines (rate or code => net), account, live
	public $records = array();
	public $calls = array();
	public $lists = array();

	// The items of a QuickBooks company: id => name, account.
	public $items = array();

	// The answer to the nth next write of this kind is lost on the way.
	public $lost = '';
	public $lost_after = 0;

	// The status the next reading is refused with, -1 for no answer.
	public $read_refused = 0;

	// The bodies of the payments and of QuickBooks' expenses, in their order.
	public $sent = array();

	// A QuickBooks company's accounts receivable: id => currency.
	public $receivable = array('84' => 'USD');

	private $answers = array();
	private $last_id = 100;

	private function answer(array $data, $status = 200)
	{
		return array('ok' => $status < 300, 'status' => $status, 'data' => $data, 'body' => '', 'error' => ($status < 300) ? '' : 'refused', 'headers' => array());
	}

	/** The service keeps a key for minutes only. */
	public function forget()
	{
		$this->answers = array();
	}

	/** The money on an account, as its records leave it. */
	public function money($account)
	{
		$money = 0;

		foreach ($this->records as $record) {
			$money += ($record['live'] && ($record['account'] === $account)) ? $record['side'] * $record['total'] : 0;
		}

		return $money;
	}

	/** What was paid of each live document: its total => the payments' sum. */
	public function paid()
	{
		$paid = array();

		foreach ($this->records as $id => $record) {
			if ($record['live'] && in_array($record['type'], array('CreditNotes', 'CreditMemo'), true)) {
				$paid[] = array($record['total'], array_sum(array_map(function ($other) use ($id) {
					return ($other['live'] && ($other['of'] === (string) $id)) ? ($other['linked'] ?? $other['total']) : 0;
				}, $this->records)));
			}
		}

		return $paid;
	}

	/** What the lines of the live documents came to on an account, tax left out for QuickBooks. */
	public function booked($account)
	{
		$booked = 0;

		foreach ($this->records as $record) {
			$booked += $record['live'] ? $record['side'] * ($record['accounts'][$account] ?? 0) : 0;
		}

		return $booked;
	}

	/** Answers as pg_connect_api() does. */
	public function call($method, $url, array $options)
	{
		$parts = parse_url($url);
		parse_str((string) ($parts['query'] ?? ''), $query);
		$path = explode('/', preg_replace('#^(/api\.xro/2\.0/|/v3/company/[^/]+/)#', '', $parts['path']));
		$body = isset($options['body']) ? json_decode($options['body'], true) : array();
		$key = (string) ($query['requestid'] ?? '');

		foreach ($options['headers'] as $header) {
			$key = (strpos($header, 'Idempotency-Key: ') === 0) ? substr($header, 17) : $key;
		}

		if ($method === 'GET') {
			return $this->read($path, $query);
		}

		$this->calls[] = $path[0] . (isset($body['SyncToken']) || isset($path[1]) ? ' undo' : '');

		if (!isset($this->answers[$key])) {
			$answer = (strpos($url, '/api.xro/') !== false) ? $this->xero($path, $body) : $this->quickbooks($path[0], $body, $query);

			if (!$answer['ok']) {
				return $answer;
			}

			$this->answers[$key] = $answer;
		}

		if (($this->lost === end($this->calls)) && (--$this->lost_after < 1)) {
			$this->lost = '';

			return array('ok' => false, 'status' => 0, 'data' => null, 'body' => '', 'error' => 'timed out', 'headers' => array());
		}

		return $this->answers[$key];
	}

	private function read(array $path, array $query)
	{
		if ($this->read_refused !== 0) {
			$status = max(0, $this->read_refused);
			$this->read_refused = 0;

			return array('ok' => false, 'error' => 'refused') + $this->answer(array('Message' => 'not now'), $status);
		}

		if (isset($path[1]) && (($path[0] === 'CreditNotes') || ($path[0] === 'Invoices'))) {
			$payments = array_filter($this->records, function ($record) use ($path) { return $record['live'] && ($record['of'] === $path[1]); });

			return $this->answer(array($path[0] => array(array('Status' => $this->records[$path[1]]['live'] ? 'PAID' : 'VOIDED',
				'Payments' => array_map(function ($id, $record) { return array('PaymentID' => $id, 'Amount' => $record['total'] / 100, 'Reference' => $record['fields']['Reference'] ?? ''); },
					array_keys($payments), $payments)))));
		}

		if (isset($query['where']) && (preg_match('/^(\w+)=="([^"]*)"$/', $query['where'], $asked) === 1)) {
			$this->lists[] = $path[0] . ' ' . $asked[1];

			$ids = array('Invoices' => 'InvoiceID', 'CreditNotes' => 'CreditNoteID', 'Contacts' => 'ContactID', 'Items' => 'ItemID');
			$found = array();

			foreach ($this->records as $id => $record) {
				if ((($record['list'] ?? '') === $path[0]) && (($record['fields'][$asked[1]] ?? null) === $asked[2])
					&& (empty($record['fields']['typed']) || (($query['createdByMyApp'] ?? '') !== 'true'))) {
					$found[] = array($ids[$path[0]] => $id, $asked[1] => $asked[2], 'Name' => $record['fields']['Name'] ?? '',
						'Status' => $record['live'] ? 'AUTHORISED' : 'VOIDED', 'Total' => $record['total'] / 100);
				}
			}

			return $this->answer(array($path[0] => $found));
		}

		if ($path[0] === 'refundreceipt') {
			return $this->records[$path[1]]['live'] ? $this->answer(array('RefundReceipt' => array('Id' => $path[1], 'SyncToken' => '3')))
				: array('error' => '') + $this->answer(array('Fault' => array('Error' => array(array('Message' => 'Object Not Found', 'code' => '610')))), 400);
		}

		if (in_array($path[0], array('creditmemo', 'payment', 'purchase', 'invoice', 'salesreceipt'), true)) {
			$record = $this->records[$path[1]];
			$entity = $record['type'];

			return $record['live'] ? $this->answer(array($entity => array('Id' => $path[1], 'SyncToken' => '3', 'CustomerRef' => array('value' => '7'), 'CurrencyRef' => array('value' => 'USD'))))
				: $this->answer(array('Fault' => array('Error' => array(array('Message' => 'Object Not Found', 'code' => '610')))), 400);
		}

		if (strpos((string) ($query['query'] ?? ''), 'from Account') !== false) {
			return $this->answer(array('QueryResponse' => array('Account' => array_map(function ($id, $currency) {
				return array('Id' => (string) $id, 'AccountType' => 'Accounts Receivable', 'CurrencyRef' => array('value' => $currency));
			}, array_keys($this->receivable), $this->receivable))));
		}

		if (($path[0] === 'item') && isset($this->items[$path[1] ?? ''])) {
			return $this->answer(array('Item' => array('Id' => $path[1], 'SyncToken' => '0', 'Name' => $this->items[$path[1]]['name'],
				'IncomeAccountRef' => array('value' => $this->items[$path[1]]['account']))));
		}

		return $this->answer(isset($query['query']) ? array('QueryResponse' => array()) : array($path[0] => array()));
	}

	/** An invoice somebody typed into the books by hand. */
	public function typed(array $fields, $total, $by_hand = true)
	{
		return $this->keep(array('type' => 'typed', 'list' => 'Invoices', 'side' => 0, 'total' => $total, 'text' => '', 'fields' => $fields + array('typed' => $by_hand)));
	}

	/** A document voided or deleted in the books by hand: the last one made of this kind. */
	public function undone($type)
	{
		$ids = array_keys(array_filter($this->records, function ($record) use ($type) { return $record['type'] === $type; }));
		$this->records[end($ids)]['live'] = false;
	}

	private function keep(array $record)
	{
		$id = sprintf('00000000-0000-4000-8000-%012d', ++$this->last_id);
		$this->records[$id] = $record + array('live' => true, 'of' => '', 'account' => '', 'lines' => array(), 'tax' => 0);

		return $id;
	}

	private function numbered(array $record)
	{
		$this->records[(string) ++$this->last_id] = $record + array('live' => true, 'of' => '', 'account' => '', 'lines' => array(), 'tax' => 0);

		return $this->last_id;
	}

	private function xero(array $path, array $body)
	{
		if (isset($path[1])) {
			$record = $this->records[$path[1]];
			$paid = array_filter($this->records, function ($other) use ($path) { return $other['live'] && ($other['of'] === $path[1]); });

			if (!$record['live'] || $paid) {
				return $this->answer(array('Message' => 'cannot be voided'), 400);
			}

			$this->records[$path[1]]['live'] = false;

			return $this->answer(array($path[0] => array(array())));
		}

		$body = $body[$path[0]][0];

		if ($path[0] === 'Payments') {
			$this->sent[] = $body;
		}

		if (($path[0] === 'Contacts') || ($path[0] === 'Items')) {
			return $this->answer(array($path[0] => array(array((($path[0] === 'Items') ? 'ItemID' : 'ContactID') => $this->keep(array('type' => 'other', 'list' => $path[0], 'fields' => $body, 'side' => 0, 'total' => 0))))));
		}

		if ($path[0] === 'Payments') {
			$of = $body['Invoice']['InvoiceID'] ?? $body['CreditNote']['CreditNoteID'];
			$amount = (int) round($body['Amount'] * 100);

			$paid = array_sum(array_map(function ($other) use ($of) { return ($other['live'] && ($other['of'] === $of)) ? $other['total'] : 0; }, $this->records));

			if (!$this->records[$of]['live'] || ($amount > $this->records[$of]['total'] - $paid)) {
				return $this->answer(array('Message' => 'cannot be paid'), 400);
			}

			return $this->answer(array('Payments' => array(array('PaymentID' => $this->keep(array('type' => 'Payment', 'fields' => $body, 'of' => $of, 'account' => $body['Account']['AccountID'],
				'side' => isset($body['Invoice']) ? 1 : -1, 'total' => $amount))))));
		}

		foreach (isset($body['InvoiceNumber']) ? $this->records : array() as $other) {
			if (($other['fields']['InvoiceNumber'] ?? '') === $body['InvoiceNumber']) {
				return $this->answer(array('Message' => 'Invoice # must be unique.'), 400);
			}
		}

		$record = array('type' => $path[0], 'list' => $path[0], 'fields' => $body, 'total' => 0, 'tax' => 0, 'side' => ($path[0] === 'Invoices') ? 1 : -1, 'lines' => array());

		foreach ($body['LineItems'] as $line) {
			$tax = (int) round($line['TaxAmount'] * 100);
			$amount = (int) round($line['Quantity'] * $line['UnitAmount'] * 100) + (($body['LineAmountTypes'] === 'Exclusive') ? $tax : 0);
			$record['total'] += $amount;
			$record['tax'] += $tax;
			$record['lines'][$line['TaxType']] = ($record['lines'][$line['TaxType']] ?? 0) + $amount;
			$record['accounts'][$line['AccountID']] = ($record['accounts'][$line['AccountID']] ?? 0) + $amount;
			$record['text'] = $line['Description'];
		}

		return $this->answer(array($path[0] => array(array((($path[0] === 'Invoices') ? 'InvoiceID' : 'CreditNoteID') => $this->keep($record)))));
	}

	/** A QuickBooks Payment of invoices: no more of one than is open on it. */
	private function received(array $body)
	{
		$pays = array();

		foreach ($body['Line'] as $line) {
			$pays[$line['LinkedTxn'][0]['TxnId']] = (int) round($line['Amount'] * 100);
		}

		foreach ($pays as $id => $amount) {
			if (!$this->records[$id]['live'] || ($amount > $this->records[$id]['total'] - $this->received_of($id))) {
				return $this->answer(array('Fault' => array('Error' => array(array('Message' => 'cannot be paid', 'code' => '6000')))), 400);
			}
		}

		return $this->answer(array('Payment' => array('Id' => (string) $this->numbered(array('type' => 'Payment', 'side' => 1, 'total' => (int) round($body['TotalAmt'] * 100),
			'account' => $body['DepositToAccountRef']['value'], 'pays' => $pays)), 'SyncToken' => '0')));
	}

	/** What the live payments hold of an invoice. */
	public function received_of($id)
	{
		return array_sum(array_map(function ($other) use ($id) {
			return $other['live'] ? (isset($other['pays']) ? ($other['pays'][$id] ?? 0) : (($other['of'] === (string) $id) ? $other['total'] : 0)) : 0;
		}, $this->records));
	}

	private function quickbooks($entity, array $body, array $query)
	{
		if (($entity === 'invoice') && (($query['operation'] ?? '') === 'void')) {
			$this->records[$body['Id']]['live'] = false;

			return $this->answer(array('Invoice' => array('Id' => $body['Id'], 'SyncToken' => '4')));
		}

		if (($query['include'] ?? '') === 'void') {
			$this->records[$body['Id']]['live'] = false;

			return $this->answer(array('Payment' => array('Id' => $body['Id'], 'SyncToken' => '4')));
		}

		if (($entity === 'purchase') && !isset($query['operation'])) {
			$this->sent[] = $body;

			return $this->answer(array('Purchase' => array('Id' => (string) $this->numbered(array('type' => 'Purchase', 'side' => -1, 'total' => (int) round($body['Line'][0]['Amount'] * 100),
				'account' => $body['AccountRef']['value'])), 'SyncToken' => '0')));
		}

		if (($entity === 'payment') && !isset($query['operation'])) {
			$this->sent[] = $body;

			if (isset($body['DepositToAccountRef'])) {
				return $this->received($body);
			}

			$linked = array('CreditMemo' => 0, 'Expense' => 0);
			$of = '';

			foreach ($body['Line'] as $line) {
				$to = $line['LinkedTxn'][0];
				$linked[$to['TxnType']] += (int) round($line['Amount'] * 100);
				$of = ($to['TxnType'] === 'CreditMemo') ? $to['TxnId'] : $of;

				if (!$this->records[$to['TxnId']]['live']) {
					return $this->answer(array('Fault' => array('Error' => array(array('Message' => 'Object Not Found', 'code' => '610')))), 400);
				}
			}

			$free = $this->records[$of]['total'] - array_sum(array_map(function ($other) use ($of) { return ($other['live'] && ($other['of'] === $of)) ? $other['linked'] : 0; }, $this->records));

			if (($linked['CreditMemo'] !== $linked['Expense']) || ($linked['CreditMemo'] > $free)) {
				return $this->answer(array('Fault' => array('Error' => array(array('Message' => 'cannot be linked', 'code' => '6000')))), 400);
			}

			return $this->answer(array('Payment' => array('Id' => (string) $this->numbered(array('type' => 'Payment', 'side' => 0, 'total' => 0, 'linked' => $linked['CreditMemo'], 'of' => $of)), 'SyncToken' => '0')));
		}

		if (($query['operation'] ?? '') === 'delete') {
			if (!$this->records[$body['Id']]['live'] || ($body['SyncToken'] !== '3')) {
				return $this->answer(array('Fault' => array('Error' => array(array('Message' => 'Stale object', 'code' => '5010')))), 400);
			}

			$this->records[$body['Id']]['live'] = false;

			return $this->answer(array($this->records[$body['Id']]['type'] => array('Id' => $body['Id'])));
		}

		$names = array('customer' => 'Customer', 'item' => 'Item', 'salesreceipt' => 'SalesReceipt', 'refundreceipt' => 'RefundReceipt',
			'invoice' => 'Invoice', 'creditmemo' => 'CreditMemo');

		if ($entity === 'item') {
			$id = (string) ($body['Id'] ?? 70 + count($this->items));
			$this->items[$id] = array('name' => $body['Name'] ?? $this->items[$id]['name'], 'account' => $body['IncomeAccountRef']['value']);

			return $this->answer(array('Item' => array('Id' => $id, 'SyncToken' => '0', 'Name' => $this->items[$id]['name'])));
		}

		if ($entity === 'customer') {
			return $this->answer(array($names[$entity] => array('Id' => '7', 'SyncToken' => '0', 'Name' => 'x')));
		}

		$tax = (int) round(($body['TxnTaxDetail']['TotalTax'] ?? 0) * 100);
		$record = array('type' => $names[$entity], 'note' => $body['PrivateNote'] ?? '', 'total' => $tax, 'tax' => $tax, 'side' => in_array($entity, array('salesreceipt', 'invoice'), true) ? 1 : -1,
			'account' => $body['DepositToAccountRef']['value'] ?? '', 'lines' => array());

		foreach ($body['Line'] as $line) {
			$code = $line['SalesItemLineDetail']['TaxCodeRef']['value'];
			$record['total'] += (int) round($line['Amount'] * 100);
			$record['lines'][$code] = ($record['lines'][$code] ?? 0) + (int) round($line['Amount'] * 100);
			$account = $this->items[$line['SalesItemLineDetail']['ItemRef']['value']]['account'];
			$record['accounts'][$account] = ($record['accounts'][$account] ?? 0) + (int) round($line['Amount'] * 100);
			$record['text'] = $line['Description'];
		}

		$id = (string) ++$this->last_id;
		$this->records[$id] = $record + array('live' => true, 'of' => '');

		return $this->answer(array($names[$entity] => array('Id' => $id, 'SyncToken' => '0')));
	}
}

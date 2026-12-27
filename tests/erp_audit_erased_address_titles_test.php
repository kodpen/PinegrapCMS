<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the e-mail addresses and the earlier titles an erasure takes out
 * of the ERP audit trail (includes/erp/audit.php): which log lines are the
 * erased account's, and that a line another account may own stays.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_ERP_ENTRY')) {
	define('PG_ERP_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/audit.php');
require_once(__DIR__ . '/helpers/source_reader.php');

/** The tables erp_audit_erase_changes() reads, held in arrays. */
class PgTestErpAuditErase
{
	public static $accounts = array();
	public static $documents = array();
	public static $trail = array();

	public static function ids($sql, $pattern)
	{
		return preg_match($pattern, $sql, $m) ? array_map('intval', explode(',', $m[1])) : array();
	}

	public static function values($sql)
	{
		if (strpos($sql, 'SELECT title FROM erp_accounts') === 0) {
			return array_values(array_intersect_key(self::$accounts, array_flip(self::ids($sql, '/id IN \(([\d, ]+)\)/'))));
		}

		// The numbers of one kind of document, of the accounts or of others.
		preg_match('/FROM (\w+)/', $sql, $table);
		$out = array();
		$others = strpos($sql, 'NOT IN') !== false;
		$ids = self::ids($sql, '/account_id(?:, 0\))? (?:NOT )?IN \(([\d, ]+)\)/');

		foreach (self::$documents[$table[1]] ?? array() as $document) {
			if (in_array($document[1], $ids, true) !== $others) {
				$out[] = $document[2];
			}
		}

		return $out;
	}

	public static function value($sql)
	{
		preg_match("/title = '(.*?)' AND id NOT IN \(([\d, ]+)\)/", $sql, $m);
		$ids = array_map('intval', explode(',', $m[2]));

		return count(array_filter(self::$accounts, function ($title, $id) use ($m, $ids) {
			return ($title === stripslashes($m[1])) && !in_array($id, $ids, true);
		}, ARRAY_FILTER_USE_BOTH));
	}

	// The filters on the description only narrow what is read; the code
	// decides on the exact text, so every log line is handed over.
	public static function items($sql)
	{
		$out = array();

		foreach (self::$trail as $row) {
			if (strpos($sql, 'object_type =') !== false) {
				$own = false;

				foreach (array('account' => '') + array('invoice' => 'erp_invoices', 'quote' => 'erp_quotes', 'purchase_order' => 'erp_purchase_orders') as $type => $table) {
					if ($row['object_type'] !== $type) {
						continue;
					}

					$accounts = self::ids($sql, "/object_type = 'account' AND object_id IN \(([\d, ]+)\)/");
					$ids = $accounts;

					if ($table !== '') {
						$ids = array();
						foreach (self::$documents[$table] ?? array() as $document) {
							if (in_array($document[1], $accounts, true)) {
								$ids[] = $document[0];
							}
						}
					}

					$own = in_array($row['object_id'], $ids, true);
				}

				if (!$own) {
					continue;
				}
			} elseif (preg_match('/request_id (NOT )?IN \((.*?)\)/', $sql, $m)) {
				if ((strpos($m[2], "'" . $row['request_id'] . "'") !== false) === ($m[1] !== '')) {
					continue;
				}
			}

			if ((strpos($sql, "event = 'log'") !== false) && ($row['event'] !== 'log')) {
				continue;
			}

			$out[] = $row;
		}

		return $out;
	}

	public static function log($id, $line, $request = '')
	{
		self::$trail[$id] = array('id' => $id, 'request_id' => ($request === '') ? 'r' . $id : $request, 'event' => 'log', 'object_type' => '', 'object_id' => 0, 'label' => '', 'detail' => null, 'description' => $line);
	}

	public static function event($id, $event, $type, $object_id, $label, $detail, $request)
	{
		self::$trail[$id] = array('id' => $id, 'request_id' => $request, 'event' => $event, 'object_type' => $type, 'object_id' => $object_id, 'label' => $label, 'detail' => json_encode($detail, JSON_UNESCAPED_UNICODE), 'description' => null);
	}
}

// What an erasure of these accounts and addresses finds: changes and left.
function erp_audit_erased_address_result(array $account_ids, array $emails = array(), array $shared = array())
{
	static $loaded = false;

	if (!$loaded) {
		$loaded = true;
		$code = 'namespace PgTestErpAuditEraseRun;'
			. 'function escape($text) { return addslashes((string) $text); }'
			. 'function db_value($sql) { return \PgTestErpAuditErase::value($sql); }'
			. 'function db_values($sql) { return \PgTestErpAuditErase::values($sql); }'
			. 'function db_items($sql) { return \PgTestErpAuditErase::items($sql); }'
			. 'function pg_schema_has($table, $column = "") { return true; }';

		foreach (get_defined_functions()['user'] as $function) {
			if (strpos($function, 'erp_audit_erase_') === 0) {
				$code .= pg_test_function_source($function);
			}
		}

		eval($code);
	}

	return \PgTestErpAuditEraseRun\erp_audit_erase_changes($account_ids, pg_privacy_erase_erp_audit_fields(), 'Deleted customer', function ($value) {
		return ($value === '') ? '' : hash('sha256', strtolower($value));
	}, $emails, $shared);
}

function erp_audit_erased_address_changes(array $account_ids)
{
	return erp_audit_erased_address_result($account_ids)['changes'];
}

function erp_audit_erased_address_lines(array $account_ids)
{
	return array_map(function ($change) {
		return $change['description'] ?? null;
	}, erp_audit_erased_address_changes($account_ids));
}

function erp_audit_erased_address_reset(array $accounts, array $documents = array())
{
	PgTestErpAuditErase::$accounts = $accounts;
	PgTestErpAuditErase::$documents = $documents;
	PgTestErpAuditErase::$trail = array();
}

// A letter and the e-mails of the account's own documents lose the address,
// one line each way of writing them; the number and the rest stay.
function test_erp_audit_erase_addresses_of_the_account()
{
	erp_audit_erased_address_reset(array(5 => 'Defne Örnek', 6 => 'Başka Kişi'), array(
		'erp_invoices' => array(array(1, 5, 'FTR-1'), array(2, 6, 'FTR-2')),
		'erp_quotes' => array(array(1, 5, 'TKL-1')),
		'erp_purchase_orders' => array(array(1, 5, 'SIP-1')),
	));
	$add = array('PgTestErpAuditErase', 'log');
	$add(1, 'erp reconciliation letter for account (Defne Örnek) was e-mailed to defne@example.com');
	$add(2, 'erp cari (Defne Örnek) mutabakat mektubu defne@example.com adresine e-postayla gönderildi');
	$add(3, 'erp invoice FTR-1 was e-mailed to defne@example.com, muhasebe@example.net');
	$add(4, 'erp faturası FTR-1, defne@example.com, muhasebe@example.net adresine e-postalandı');
	$add(5, 'ERP invoice FTR-1 was e-mailed to defne@example.com through the API. (API: Depo, k1)');
	$add(6, 'erp quote TKL-1 was e-mailed to defne@example.com');
	$add(7, 'ERP quote TKL-1 was e-mailed to defne@example.com through the API. (API: Depo, k1)');
	$add(8, 'erp purchase order SIP-1 was e-mailed to defne@example.com');
	$add(9, 'ERP purchase order SIP-1 was e-mailed to defne@example.com through the API. (API: Depo, k1)');
	$add(10, 'erp invoice FTR-2 was e-mailed to baska@example.com');
	$add(11, 'erp invoice FTR-11 was e-mailed to baska@example.com');
	$add(12, 'erp quote FTR-1 was e-mailed to baska@example.com');
	$add(13, 'erp reconciliation letter for account (Başka Kişi) was e-mailed to baska@example.com');
	$add(14, 'Accountant pack for 2026-11 sent to mm@example.com.');

	pg_assert_same(array(
		1 => 'erp reconciliation letter for account (Deleted customer) was e-mailed to ' . hash('sha256', 'defne@example.com'),
		2 => 'erp cari (Deleted customer) mutabakat mektubu ' . hash('sha256', 'defne@example.com') . ' adresine e-postayla gönderildi',
		3 => 'erp invoice FTR-1 was e-mailed to ' . hash('sha256', 'defne@example.com') . ', ' . hash('sha256', 'muhasebe@example.net'),
		4 => 'erp faturası FTR-1, ' . hash('sha256', 'defne@example.com') . ', ' . hash('sha256', 'muhasebe@example.net') . ' adresine e-postalandı',
		5 => 'ERP invoice FTR-1 was e-mailed to ' . hash('sha256', 'defne@example.com') . ' through the API. (API: Depo, k1)',
		6 => 'erp quote TKL-1 was e-mailed to ' . hash('sha256', 'defne@example.com'),
		7 => 'ERP quote TKL-1 was e-mailed to ' . hash('sha256', 'defne@example.com') . ' through the API. (API: Depo, k1)',
		8 => 'erp purchase order SIP-1 was e-mailed to ' . hash('sha256', 'defne@example.com'),
		9 => 'ERP purchase order SIP-1 was e-mailed to ' . hash('sha256', 'defne@example.com') . ' through the API. (API: Depo, k1)',
	), erp_audit_erased_address_sorted(erp_audit_erased_address_lines(array(5))), 'the lines of the account only');
}

function erp_audit_erased_address_sorted(array $lines)
{
	ksort($lines);

	return $lines;
}

// A second account of the same title, or a document of the same number:
// nothing says whose the line is, so it stays as it was written.
function test_erp_audit_erase_leaves_a_second_account_of_the_same_title()
{
	erp_audit_erased_address_reset(array(5 => 'Defne Örnek', 6 => 'Defne Örnek'), array(
		'erp_invoices' => array(array(1, 5, 'FTR-1'), array(2, 6, 'FTR-1')),
	));
	PgTestErpAuditErase::log(1, 'erp reconciliation letter for account (Defne Örnek) was e-mailed to other@example.com');
	PgTestErpAuditErase::log(2, 'erp account (Defne Örnek) was changed');
	PgTestErpAuditErase::log(3, 'erp invoice FTR-1 was e-mailed to other@example.com');
	PgTestErpAuditErase::log(4, 'ERP account #6 (Defne Örnek) was changed through the API: title. (API: Depo, k1)');
	PgTestErpAuditErase::log(5, 'ERP account #5 (Defne Örnek) was changed through the API: title. (API: Depo, k1)');
	PgTestErpAuditErase::event(6, 'erp.account.created', 'account', 6, 'Defne Örnek', array('id' => 6, 'title' => 'Defne Örnek'), 'r6');

	pg_assert_same(array(
		5 => 'ERP account #5 (Deleted customer) was changed through the API: title. (API: Depo, k1)',
	), erp_audit_erased_address_lines(array(5)), 'only the line that names the account by its id');
}

// Every title the account's own rows carry is looked for: the one it was
// opened with and those a change through the API was logged under. One that
// only the panel gave it is in no row that names the account.
function test_erp_audit_erase_earlier_titles()
{
	erp_audit_erased_address_reset(array(5 => 'Defne Son', 6 => 'Başka Kişi'));
	PgTestErpAuditErase::event(1, 'erp.account.created', 'account', 5, 'Defne İlk', array('id' => 5, 'title' => 'Defne İlk'), 'r1');
	PgTestErpAuditErase::log(2, 'erp account (Defne İlk) was sent to Paraşüt');
	PgTestErpAuditErase::log(3, 'ERP account #5 (Defne Ara) was changed through the API: title. (API: Depo, k1)');
	PgTestErpAuditErase::log(4, 'erp reconciliation letter for account (Defne Ara) was e-mailed to defne@example.com');
	PgTestErpAuditErase::log(5, 'erp price list of account (Defne Ara) was changed');
	PgTestErpAuditErase::log(6, 'erp account (Defne Son) was changed');
	PgTestErpAuditErase::log(7, 'erp account (Defne Panel) was changed');
	PgTestErpAuditErase::log(8, 'ERP account #55 (Defne Arada) was changed through the API: title. (API: Depo, k1)');

	$changes = erp_audit_erased_address_changes(array(5));
	pg_assert_same('Deleted customer', $changes[1]['label'], 'the opening');
	unset($changes[1]);
	ksort($changes);

	pg_assert_same(array(
		2 => array('description' => 'erp account (Deleted customer) was sent to Paraşüt'),
		3 => array('description' => 'ERP account #5 (Deleted customer) was changed through the API: title. (API: Depo, k1)'),
		4 => array('description' => 'erp reconciliation letter for account (Deleted customer) was e-mailed to ' . hash('sha256', 'defne@example.com')),
		5 => array('description' => 'erp price list of account (Deleted customer) was changed'),
		6 => array('description' => 'erp account (Deleted customer) was changed'),
	), $changes, 'the titles the rows of the account carry');
}

// Every log line of the ERP that carries an address, or an account's number
// with its title, is a known sentence: one added later cannot keep them.
function test_erp_audit_sentences_with_an_address_are_complete()
{
	$mails = array();
	$numbered = array();

	foreach (array_merge(glob(PG_FUNCTIONS_DIR . '/*erp*.php'), glob(PG_FUNCTIONS_DIR . '/includes/erp/*.php'), glob(PG_FUNCTIONS_DIR . '/includes/erp/*/*.php')) as $file) {
		if (basename($file) === 'audit.php') {
			continue;
		}

		// A notice on the screen says the address alone, without the record.
		preg_match_all("/'([^'\\n]*e-mailed to \\{var:2\\}[^'\\n]*)'/u", (string) file_get_contents($file), $matches);
		$mails += array_flip($matches[1]);
		preg_match_all("/'([^'\\n]*account #\\{var:\\d\\} \\(\\{var:\\d\\}\\)[^'\\n]*)'/u", (string) file_get_contents($file), $matches);
		$numbered += array_flip($matches[1]);
	}

	$known = array_keys(erp_audit_mail_sentence_keys());
	$found = array_keys($mails);
	sort($known);
	sort($found);
	pg_assert_same($found, $known, 'the sentences with an address');
	pg_assert_same(10, count($known), 'and how many they are');

	$known = array_keys(erp_audit_numbered_account_sentence_keys());
	$found = array_keys($numbered);
	sort($known);
	sort($found);
	pg_assert_same($found, $known, 'the sentences with an account number');
}

// What the screen says under the kept records when an accounting record of
// the person is among them.
function test_privacy_erase_says_what_it_does_not_clean()
{
	$notes = pg_privacy_erase_left_notes(array('erp_accounts' => array('rows' => 1)), 0);
	pg_assert_same(2, count($notes), 'with an account: the lines of a namesake, and an old address');
	pg_assert_same($notes, pg_privacy_erase_left_notes(array('erp_audit_log' => array('rows' => 2)), 0), 'with lines of the trail');
	pg_assert_same(array(), pg_privacy_erase_left_notes(array('orders' => array('rows' => 3)), 0), 'without the accounting');

	$counted = pg_privacy_erase_left_notes(array('orders' => array('rows' => 3)), 4);
	pg_assert_same(3, count($counted), 'with lines left for a shared address');
	pg_assert_contains('4', $counted[1], 'how many they are');
}

// The person's own address leaves every sending line, whoever the line is
// about: the title or the number says nothing of them there and stays.
function test_erp_audit_erase_the_persons_address_in_any_sending_line()
{
	erp_audit_erased_address_reset(array(5 => 'Defne Son', 6 => 'Aynı Unvan', 7 => 'Aynı Unvan', 8 => 'Örnek A.Ş.'), array(
		'erp_invoices' => array(array(2, 8, 'FTR-2')),
	));
	$add = array('PgTestErpAuditErase', 'log');
	$token = hash('sha256', 'defne@example.com');
	$add(1, 'erp reconciliation letter for account (Defne Panel) was e-mailed to defne@example.com');
	$add(2, 'erp cari (Aynı Unvan) mutabakat mektubu Defne@Example.com adresine e-postayla gönderildi');
	$add(3, 'erp invoice FTR-2 was e-mailed to muhasebe@example.net, defne@example.com');
	$add(4, 'erp quote TKL-9 was e-mailed to defne@example.com.tr');
	$add(5, 'erp quote TKL-9 was e-mailed to a.defne@example.com');
	$add(6, 'erp quote TKL-9 was e-mailed to defne@example.org');
	$add(7, 'erp quote TKL-9 was e-mailed to baska@example.com');
	$add(8, 'erp till (defne@example.com) was opened');
	$add(9, 'Accountant pack for 2026-11 sent to defne@example.com.');

	$expected = array(
		1 => array('description' => 'erp reconciliation letter for account (Defne Panel) was e-mailed to ' . $token),
		2 => array('description' => 'erp cari (Aynı Unvan) mutabakat mektubu ' . $token . ' adresine e-postayla gönderildi'),
		3 => array('description' => 'erp invoice FTR-2 was e-mailed to muhasebe@example.net, ' . $token),
	);

	foreach (array(array(5), array()) as $account_ids) {
		$result = erp_audit_erased_address_result($account_ids, array('defne@example.com'));
		ksort($result['changes']);
		pg_assert_same($expected, $result['changes'], 'the exact address only, with ' . count($account_ids) . ' account(s)');
		pg_assert_same(0, $result['left'], 'none is left');
	}

	foreach ($expected as $id => $change) {
		PgTestErpAuditErase::$trail[$id]['description'] = $change['description'];
	}

	$again = erp_audit_erased_address_result(array(5), array('defne@example.com'));
	pg_assert_same(array(array(), 0), array($again['changes'], $again['left']), 'a second erasure changes nothing');

	// The other recipient of that e-mail, erased later.
	$later = erp_audit_erased_address_result(array(), array('muhasebe@example.net'));
	pg_assert_same(array(3 => array('description' => 'erp invoice FTR-2 was e-mailed to ' . hash('sha256', 'muhasebe@example.net') . ', ' . $token)), $later['changes'], 'beside a replaced address');
}

// On the person's own letters and documents an address another living record
// has goes too, so no line of theirs is counted as left. A line under a title
// or a number another account has is not theirs for certain: it keeps the
// shared address and is counted.
function test_erp_audit_erase_takes_a_shared_address_from_the_persons_own_lines()
{
	erp_audit_erased_address_reset(array(5 => 'Defne Son', 6 => 'Aynı Unvan', 7 => 'Aynı Unvan'), array(
		'erp_invoices' => array(array(1, 5, 'FTR-1'), array(2, 5, 'FTR-2'), array(3, 7, 'FTR-2')),
	));
	PgTestErpAuditErase::log(1, 'erp invoice FTR-1 was e-mailed to ortak@example.com, defne@example.com');
	PgTestErpAuditErase::log(2, 'erp reconciliation letter for account (Defne Son) was e-mailed to ORTAK@example.com');
	PgTestErpAuditErase::log(3, 'erp invoice FTR-2 was e-mailed to ortak@example.com');
	PgTestErpAuditErase::log(4, 'erp reconciliation letter for account (Aynı Unvan) was e-mailed to ortak@example.com');

	$result = erp_audit_erased_address_result(array(5, 6), array('defne@example.com', 'ortak@example.com'), array('ortak@example.com'));

	pg_assert_same(false, strpos($result['changes'][1]['description'] ?? '@', '@'), 'both addresses leave their invoice');
	pg_assert_same(false, strpos($result['changes'][2]['description'] ?? '@', '@'), 'and their letter');
	pg_assert_false(isset($result['changes'][3]), 'a number another account has too');
	pg_assert_false(isset($result['changes'][4]), 'a title two accounts have');
	pg_assert_same(2, $result['left'], 'only those two are counted');
}

// On a line that is not the person's own an address another living record has
// stays, and the line is counted once.
function test_erp_audit_erase_leaves_a_shared_address()
{
	erp_audit_erased_address_reset(array(5 => 'Defne Son'), array('erp_invoices' => array(array(1, 5, 'FTR-1'))));
	PgTestErpAuditErase::log(1, 'erp invoice FTR-1 was e-mailed to ortak@example.com, defne@example.com');
	PgTestErpAuditErase::log(2, 'erp quote TKL-9 was e-mailed to ortak@example.com');
	PgTestErpAuditErase::log(3, 'erp reconciliation letter for account (Defne Son) was e-mailed to ORTAK@example.com');
	PgTestErpAuditErase::log(4, 'erp quote TKL-9 was e-mailed to baska@example.com');

	$result = erp_audit_erased_address_result(array(5), array('defne@example.com', 'ortak@example.com'), array('ortak@example.com'));
	ksort($result['changes']);
	pg_assert_same(array(
		1 => array('description' => 'erp invoice FTR-1 was e-mailed to ' . hash('sha256', 'ortak@example.com') . ', ' . hash('sha256', 'defne@example.com')),
		3 => array('description' => 'erp reconciliation letter for account (Deleted customer) was e-mailed to ' . hash('sha256', 'ortak@example.com')),
	), $result['changes'], 'the title and the addresses go from their own lines');
	pg_assert_same(1, $result['left'], 'the line that keeps it');
}

// Fields hold one address or several, in any case and with spaces around.
function test_privacy_erase_addresses_in_fields()
{
	pg_assert_same(array('defne@example.com', 'iki@example.com'), pg_privacy_erase_field_emails(array(' Defne@Example.com ', 'iki@example.com; defne@example.com', '', null, 'no address', str_repeat('a', 64))), 'the addresses');
}

// The erasure loads audit.php and no other file of the module: what it reads a
// receipt's number with has to come with it, before and after the columns.
function test_erp_audit_erase_runs_with_its_file_alone()
{
	foreach (array('numbered' => 'full_number', 'before' => "CONCAT('#', id)") as $schema => $number) {
		$lines = array();
		exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/erp_audit_erase_alone_run.php') . ' ' . $schema . ' 2>&1', $lines, $code);
		pg_assert_same(0, $code, implode("\n", $lines));
		$asked = json_decode(implode('', $lines), true);
		pg_assert_same(1, count((array) $asked), implode("\n", $lines));
		pg_assert_contains($number, $asked[0]);
	}
}

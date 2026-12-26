<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a SQL dump in the repository may carry: no public IP address, written
 * out or as the number INET_ATON() makes of it; people who are invented and
 * read as invented; no card number, password or key beyond a public test
 * value; and an empty site log.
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
require_once(__DIR__ . '/helpers/starter_dump.php');

// Every dump by its path: the shipped ones first (each starter folder and
// what includes/ holds), then those of the tests and the tools. A backup
// somebody made in data/backups on this machine is not a starter.
function _sql_dump_files()
{
	static $files = null;

	if ($files !== null) {
		return $files;
	}

	$root = dirname(__DIR__);
	$files = array();

	foreach ((array) glob($root . '/pinegrap/data/backups/*_default/*.sql') as $path) {
		$files[] = $path;
	}

	foreach (array('pinegrap/includes', 'tests', 'tools') as $folder) {
		$found = array();
		$walk = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/' . $folder, FilesystemIterator::SKIP_DOTS));

		foreach ($walk as $file) {
			if (strtolower($file->getExtension()) === 'sql') {
				$found[] = $file->getPathname();
			}
		}

		sort($found);
		$files = array_merge($files, $found);
	}

	return $files;
}

function _sql_dump_name($path)
{
	return ltrim(str_replace('\\', '/', substr($path, strlen(dirname(__DIR__)))), '/');
}

// The tables a dump makes: name => array(column => type).
function _sql_dump_tables($sql)
{
	$tables = array();
	preg_match_all('/^CREATE TABLE `(\w+)` \((.*?)^\)/ms', $sql, $found, PREG_SET_ORDER);

	foreach ($found as $table) {
		preg_match_all('/^\s*`(\w+)` (\w+)/m', $table[2], $columns);
		$tables[$table[1]] = array_combine($columns[1], array_map('strtolower', $columns[2]));
	}

	return $tables;
}

function _sql_dump_is_number($type)
{
	return in_array($type, array('tinyint', 'smallint', 'mediumint', 'int', 'bigint'), true);
}

function _sql_dump_is_empty($value)
{
	return in_array(trim($value), array('', '0', 'NULL'), true);
}

function _sql_dump_ip_is_public($ip)
{
	return (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false)
		&& !_sql_dump_ip_is_documentation($ip);
}

function _sql_dump_ip_is_documentation($ip)
{
	return preg_match('/^(192\.0\.2|198\.51\.100|203\.0\.113)\.\d+$|^2001:db8:/i', $ip) === 1;
}

// Public addresses written out anywhere in the text. Four numbers inside a
// longer row of numbers are none.
function _sql_dump_written_ips($sql)
{
	preg_match_all('/(?<![\d.])\d{1,3}(?:\.\d{1,3}){3}(?![\d.])/', $sql, $v4);
	preg_match_all('/(?<![\w:])[0-9a-f]{0,4}(?::[0-9a-f]{0,4}){2,7}(?![\w:])/i', $sql, $v6);

	return count(array_filter(array_merge($v4[0], $v6[0]), '_sql_dump_ip_is_public'));
}

// Mail addresses that are neither at example.com, .org or .net nor under a
// top level domain kept for examples and tests.
function _sql_dump_real_mails($sql)
{
	preg_match_all('/[\w.+-]+@((?:[a-z0-9-]+\.)+[a-z]{2,})/i', $sql, $found);

	return count(array_filter($found[1], function ($host) {
		return preg_match('/(^|\.)(example\.(com|org|net)|example|test|invalid)$/i', $host) !== 1;
	}));
}

// 555 is the exchange no telephone has.
function _sql_dump_phone_is_invented($value)
{
	return _sql_dump_is_empty($value) || (preg_match('/^\(?555\)?[ -]?555-?\d{4}$/', trim($value)) === 1);
}

// The columns of a dump whose rows break a rule: "table.column" => rows.
function _sql_dump_faults($sql)
{
	$cards = array('4111111111111111', '4242424242424242', '5555555555554444', '378282246310005');
	$people = array('address_book', 'contacts', 'gift_cards', 'order_item_gift_cards', 'orders', 'ship_tos', 'user', 'visitors');
	$faults = array();

	foreach (_sql_dump_tables($sql) as $table => $columns) {
		$rows = pg_test_starter_rows($sql, $table);

		if ($rows && in_array($table, $people, true)) {
			$faults[$table] = count($rows);
		}

		foreach ($rows as $row) {
			foreach ($columns as $column => $type) {
				$value = $row[$column];

				if (_sql_dump_is_empty($value)) {
					continue;
				}

				$bad = false;

				if (preg_match('/(^|_)ip(_address)?$/', $column)) {
					$bad = !_sql_dump_ip_is_documentation(_sql_dump_is_number($type) ? long2ip((int) $value) : $value);
				} elseif (_sql_dump_is_number($type)) {
					continue;
				} elseif (preg_match('/(phone|fax)(_number)?$/', $column)) {
					$bad = !_sql_dump_phone_is_invented($value);
				} elseif (preg_match('/^(card_number|card_verification_number|cardholder)$/', $column)) {
					$bad = !in_array(preg_replace('/\D/', '', $value), $cards, true);
				} elseif (preg_match('/(password|passwd|token|secret|signature|_key|_key_iv|api_username|merchant_login)$/', $column)) {
					$bad = true;
				} elseif (preg_match('/^(street|address|.*_address)_1$/', $column)) {
					$bad = strpos($value, '1234 ') !== 0;
				}

				if ($bad) {
					$name = $table . '.' . $column;
					$faults[$name] = (isset($faults[$name]) ? $faults[$name] : 0) + 1;
				}
			}

			// A form's answers carry the field's name beside the value.
			if (($table === 'form_data') && preg_match('/phone|fax/i', $row['name']) && !_sql_dump_phone_is_invented($row['data'])) {
				$faults['form_data.data'] = (isset($faults['form_data.data']) ? $faults['form_data.data'] : 0) + 1;
			}
		}
	}

	return $faults;
}

function test_sql_dump_no_public_ip_address_written_out()
{
	$names = array_map('_sql_dump_name', _sql_dump_files());

	pg_assert_true(in_array('pinegrap/data/backups/english_default/sql.sql', $names, true), 'the classic starter is read');
	pg_assert_true(in_array('pinegrap/includes/install/baseline.sql', $names, true), 'the installation baseline is read');

	foreach (_sql_dump_files() as $path) {
		pg_assert_same(0, _sql_dump_written_ips((string) pg_test_read_source($path)), _sql_dump_name($path) . ': no public IP address');
	}
}

function test_sql_dump_mail_addresses_are_at_example_com()
{
	foreach (_sql_dump_files() as $path) {
		pg_assert_same(0, _sql_dump_real_mails((string) pg_test_read_source($path)), _sql_dump_name($path) . ': every mail address is at example.com, .org or .net');
	}
}

// Address numbers, telephones, streets, card values, passwords and keys. The
// message names the columns, never a value.
function test_sql_dump_rows_carry_invented_data_only()
{
	foreach (_sql_dump_files() as $path) {
		$faults = _sql_dump_faults((string) pg_test_read_source($path));
		pg_assert_same('', implode(', ', array_keys($faults)), _sql_dump_name($path) . ': columns with a value that is not invented');
	}
}

function test_sql_dump_site_log_is_empty()
{
	foreach (_sql_dump_files() as $path) {
		$rows = preg_match('/^\s*(INSERT|REPLACE)\s[^(]*?`?\blog\b`?[\s(]/mi', (string) pg_test_read_source($path));
		pg_assert_same(0, $rows, _sql_dump_name($path) . ': the site log is empty');
	}
}

// Each check finds what it looks for (8.8.8.8 is 134744072, 192.0.2.7 is
// 3221225991).
function test_sql_dump_checks_see_a_fault()
{
	pg_assert_same(1, _sql_dump_written_ips("(1,'8.8.8.8','127.0.0.1','203.0.113.9')"), 'a public IPv4 address');
	pg_assert_same(1, _sql_dump_written_ips("(1,'2606:4700:4700::1111','::1','12:30:45')"), 'a public IPv6 address');
	pg_assert_same(0, _sql_dump_written_ips('8.8.8.8.8 and 1.12.3'), 'longer and shorter rows of numbers');

	pg_assert_same(1, _sql_dump_real_mails("'joe@shop.example.com','joe@example.org','joe@example.test','joe@notexample.com'"), 'a mail address elsewhere');

	$make = function ($table, $columns, $values) {
		return 'CREATE TABLE `' . $table . "` (\n  " . implode(",\n  ", $columns) . "\n) ENGINE=InnoDB;\nINSERT INTO `" . $table . '` VALUES ' . $values . ";\n";
	};

	$ip = array('`id` int(10)', '`ip_address` int(10) unsigned');
	pg_assert_same(array('forms.ip_address' => 1), _sql_dump_faults($make('forms', $ip, '(1,134744072),(2,3221225991),(3,0)')), 'an address as a number');
	pg_assert_same(array('list.ip_address' => 1), _sql_dump_faults($make('list', array('`ip_address` varchar(45)'), "('8.8.8.8'),('192.0.2.7'),('')")), 'an address in its own column');

	$shop = array('`phone_number` varchar(50)', '`address_1` varchar(50)', '`card_number` varchar(100)', '`api_key` varchar(100)', '`password_hint` tinyint(4)');
	pg_assert_same(array(), _sql_dump_faults($make('shop', $shop, "('555-555-0100','1234 Any Street','4111 1111 1111 1111','',1)")), 'invented values');
	pg_assert_same(
		array('shop.phone_number' => 1, 'shop.address_1' => 1, 'shop.card_number' => 1, 'shop.api_key' => 1),
		_sql_dump_faults($make('shop', $shop, "('+1 212 0000000','9 High Road','************1111','abc',0)")),
		'values that are not'
	);

	pg_assert_same(array('contacts' => 1), _sql_dump_faults($make('contacts', array('`id` int(10)'), '(1)')), 'a person\'s row');
	pg_assert_same(
		array('form_data.data' => 1),
		_sql_dump_faults($make('form_data', array('`data` longtext', '`name` varchar(100)'), "('+1 212 0000000','phone'),('555-555-5555','phone')")),
		'a telephone in a form\'s answers'
	);
}

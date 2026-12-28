<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The audit trail shows a document's amounts to who may open that kind of
 * document (includes/erp/audit_reader.php): on the screen, in the CSV and in
 * the Excel file, and a search finds no line by what is left out.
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

if (!defined('PG_ERP_ENTRY')) {
	define('PG_ERP_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/audit.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/waybills.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/audit_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_excel.php');

function erp_audit_reader_users()
{
	$erp = array('role' => 3, 'manage_erp' => 1);

	return array(
		'erp' => $erp,
		'erp with settings' => $erp + array('manage_erp_settings' => 1),
		'accountant' => $erp + array('manage_erp_readonly' => 1),
		'money' => $erp + array('manage_erp_cash' => 1, 'manage_erp_settings' => 1),
		'without erp' => array('role' => 3),
		'nobody' => array('role' => 3, 'manage_erp_settings' => 1, 'manage_erp_cash' => 1),
		'manager' => array('role' => 2),
	);
}

// What a user gets for an address of the screen: its text, the cells of a
// workbook too.
function erp_audit_reader_open($user, $query = '')
{
	$out = tempnam(sys_get_temp_dir(), 'pgaud');
	$errors = array();
	$code = 1;
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/erp_audit_reader_run.php') . ' ' . escapeshellarg(json_encode(erp_audit_reader_users()[$user])) . ' ' . escapeshellarg($query) . ' 2>&1 >' . escapeshellarg($out), $errors, $code);
	$text = (string) file_get_contents($out);

	// The command line keeps no headers, so the export stays the captured CSV
	// there; its cells are the workbook's (pg_list_excel_finish()).
	if ((strpos($query, 'excel=1') !== false) && ($text !== 'REFUSED')) {
		$handle = fopen($out, 'rb');
		$text = json_encode(pg_list_excel_table($handle, array(0 => 'date', 6 => 'number', 8 => 'money'), 'day_month'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
		fclose($handle);
	}

	unlink($out);
	pg_assert_same(array(0, array()), array($code, $errors), $user . ' ' . $query);

	return $text;
}

function erp_audit_reader_doors()
{
	return array('screen' => '', 'csv' => 'format=csv', 'excel' => 'format=csv&excel=1');
}

function test_erp_audit_reader_without_the_money_right_gets_lines_without_amounts()
{
	foreach (array('erp with settings', 'accountant') as $user) {
		foreach (erp_audit_reader_doors() as $door => $query) {
			$text = erp_audit_reader_open($user, $query);
			$at = $user . ', ' . $door;

			foreach (array('Back drawer', '1234.56', '1,234.56', '1.234,56', '123456', '0,04', '777') as $left_out) {
				pg_assert_true(strpos($text, $left_out) === false, $at . ': ' . $left_out);
			}

			// The line stays: who, and what kind of document.
			foreach (array('keeper', '#7', 'Payment recorded', 'erp payment was recorded', 'erp receipt (#8) was cancelled (API: Till app, 1a2b)', erp_audit_neutral_line('till'), erp_audit_neutral_line('receipt'), erp_audit_neutral_line('')) as $kept) {
				pg_assert_contains($kept, $text, $at);
			}

			// An invoice reads as for everyone.
			pg_assert_contains('INV-3', $text, $at);
			pg_assert_true(preg_match('/987[.,]65/', $text) === 1, $at . ': the invoice amount');
		}
	}
}

function test_erp_audit_reader_with_the_money_right_sees_everything()
{
	foreach (array('money', 'manager') as $user) {
		foreach (erp_audit_reader_doors() as $door => $query) {
			$text = erp_audit_reader_open($user, $query);

			foreach (array('erp till (Back drawer) was changed', 'için nakit 0,04 TL alındı', 'Back drawer took 777.00 by hand', 'INV-3') as $shown) {
				pg_assert_contains($shown, $text, $user . ', ' . $door);
			}

			pg_assert_true(preg_match('/1[.,]?234[.,]56/', $text) === 1, $user . ', ' . $door . ': the payment amount');
			pg_assert_true(strpos($text, erp_audit_neutral_line('till')) === false, $user . ', ' . $door . ': no neutral line');
		}
	}
}

function test_erp_audit_reader_others_are_refused_at_every_door()
{
	foreach (array('erp', 'without erp', 'nobody') as $user) {
		foreach (erp_audit_reader_doors() as $door => $query) {
			pg_assert_same('REFUSED', erp_audit_reader_open($user, $query), $user . ', ' . $door);
		}
	}
}

function test_erp_audit_reader_search_finds_nothing_by_what_is_left_out()
{
	foreach (array('Back drawer', '0,04', '777') as $words) {
		$query = 'search=' . rawurlencode($words);

		pg_assert_contains('EMPTY', erp_audit_reader_open('accountant', $query), $words);
		pg_assert_same(1, substr_count(trim(erp_audit_reader_open('accountant', $query . '&format=csv')), "\n") + 1, $words . ': only the headings');
		pg_assert_true(strpos(erp_audit_reader_open('money', $query), 'EMPTY') === false, $words . ', with the right');
	}
}

function test_erp_audit_reader_search_finds_what_is_shown()
{
	foreach (array('keeper' => erp_audit_neutral_line('till'), '#7' => 'Payment recorded', 'payment was' => 'Payment recorded', 'INV-3' => 'Invoice issued') as $words => $line) {
		$text = erp_audit_reader_open('accountant', 'search=' . rawurlencode($words));

		pg_assert_contains($line, $text, $words);
	}

	// The rounding line names the invoice too, and that part is left out.
	pg_assert_true(strpos(erp_audit_reader_open('accountant', 'search=INV-3'), erp_audit_neutral_line('receipt')) === false, 'not by a part that is left out');
}

function test_erp_audit_reader_one_record_gives_its_lines()
{
	$text = erp_audit_reader_open('accountant', 'type=receipt&id=7');

	pg_assert_contains('Payment recorded', $text, 'the line is there');
	pg_assert_true(preg_match('/1[.,]?234[.,]56/', $text) === 0, 'without its amount');
	pg_assert_contains('EMPTY', erp_audit_reader_open('accountant', 'type=receipt&id=99'), 'a record without lines reads as an empty list');
}

function test_erp_audit_reader_leaves_no_kind_open_that_is_not_known()
{
	$row = array('event' => 'erp.loan.created', 'object_type' => 'loan', 'object_id' => 4, 'label' => 'Bank of Ankara', 'amount' => 500, 'currency' => 'TRY', 'description' => null, 'detail' => '{"id":4,"bank":"Bank of Ankara"}');

	pg_assert_same(array('label' => '', 'amount' => null, 'currency' => '', 'detail' => null), array_intersect_key(erp_audit_row_for_reader($row, false), array('label' => 1, 'amount' => 1, 'currency' => 1, 'detail' => 1)), 'a kind of its own');
	pg_assert_same($row, erp_audit_row_for_reader($row, true), 'with the right');
}

// A sentence with values in its places.
function erp_audit_reader_filled($sentence, $key)
{
	$sentence = preg_replace('/#\{var:\d\}/', '#12', $sentence);
	$words = array(1 => '12', 2 => (strpos($key, 'marked') !== false) ? 'collected' : '3', 3 => 'Main 45,60 TL', 4 => 'EUR');

	return preg_replace_callback('/\{var:(\d)\}/', function ($m) use ($words) { return $words[(int) $m[1]] ?? 'x'; }, $sentence);
}

function test_erp_audit_reader_knows_every_sentence_in_every_language()
{
	$operator = '(done by {var:1}, logged in as this user)';

	foreach (erp_audit_languages() as $language) {
		$suffix = ' ' . str_replace('{var:1}', 'admin', array_keys(erp_audit_sentences(array($operator => true), $language))[0] ?? $operator);

		foreach (erp_audit_closed_sentence_keys() as $key => $kind) {
			foreach (array_keys(erp_audit_sentences(array($key => true), $language)) as $sentence) {
				$line = erp_audit_reader_filled($sentence, $key);

				foreach (array($line, $line . $suffix, $line . ' (API: Shop, 1a2b)') as $written) {
					pg_assert_same(erp_audit_neutral_line($kind), erp_audit_line_for_reader($written), $language . ': ' . $written);
				}
			}
		}

		foreach (erp_audit_open_sentence_keys() as $key => $shapes) {
			foreach (array_keys(erp_audit_sentences(array($key => true), $language)) as $sentence) {
				$line = erp_audit_reader_filled($sentence, $key);

				foreach (array($line, $line . $suffix, $line . ' (API: Shop, 1a2b)') as $written) {
					pg_assert_same($written, erp_audit_line_for_reader($written), $language . ': ' . $written);
				}
			}
		}
	}
}

function test_erp_audit_reader_does_not_show_words_added_to_a_known_line()
{
	foreach (array('erp receipt (#8) was cancelled 45,60 TL', 'erp receipt (#8) was cancelled (45,60 TL)', 'erp payment was recorded: Back drawer', 'erp cheque or note (#4) was marked 45,60', "erp payment was recorded\n45,60") as $line) {
		pg_assert_same(erp_audit_neutral_line(''), erp_audit_line_for_reader($line), $line);
	}
}

// The sentences the ERP's files give to the log: the texts of lang() inside
// log_activity() and erp_api_log().
function erp_audit_reader_written_sentences()
{
	$found = array();
	$pieces = array('taken off the calculated VAT', 'shown beside the calculated VAT');
	$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS));

	foreach ($files as $file) {
		$path = str_replace('\\', '/', $file->getPathname());

		if ((substr($path, -4) !== '.php') || !erp_audit_is_erp_file($path) || !preg_match('~/pinegrap/(?:[^/]+|includes/(?:erp|fn)/.+)$~', $path)) {
			continue;
		}

		$tokens = token_get_all((string) pg_test_read_source($path));

		foreach ($tokens as $i => $token) {
			if (!is_array($token) || !in_array($token[1], array('log_activity', 'erp_api_log'), true) || (($tokens[$i + 1] ?? '') !== '(')) {
				continue;
			}

			$depth = 0;

			for ($j = $i + 1; isset($tokens[$j]); $j++) {
				$depth += ($tokens[$j] === '(') ? 1 : (($tokens[$j] === ')') ? -1 : 0);

				if ($depth === 0) {
					break;
				}

				$text = (is_array($tokens[$j]) && ($tokens[$j][0] === T_CONSTANT_ENCAPSED_STRING)) ? stripslashes(substr($tokens[$j][1], 1, -1)) : '';

				// Not a query, nor a word a sentence takes in ("prices (").
				if (preg_match('/^\S+ [^\s(]/', $text) && (strpos($text, 'SELECT ') !== 0) && ($text !== "' LIMIT 1") && !in_array($text, $pieces, true)) {
					$found[$text] = basename($path);
				}
			}
		}
	}

	return $found;
}

function test_erp_audit_reader_has_every_sentence_the_erp_writes_in_a_list()
{
	$written = erp_audit_reader_written_sentences();
	$listed = erp_audit_open_sentence_keys() + erp_audit_closed_sentence_keys();

	pg_assert_true(count($written) > 150, 'the sentences are found: ' . count($written));
	pg_assert_same(array(), array_diff_key($written, $listed), 'a new ERP log sentence goes into a list of includes/erp/audit_reader.php: open when it names no amount and no till of a receipt, else closed');
	pg_assert_same(array(), array_values(array_intersect(array_keys(erp_audit_open_sentence_keys()), array_keys(erp_audit_closed_sentence_keys()))), 'in one of them');
}

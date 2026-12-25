<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Static checks on the e-mail campaign files and the visitor report
 * (add_email_campaign.php, edit_email_campaign.php, send_email_campaign.php,
 * email_campaign_job.php, view_visitor_report.php): their raw queries with
 * values run through db_q() placeholders, not escape()/e() concatenated
 * into the SQL text, every db_q() call passes one value per '?', and no '?'
 * stands inside a quoted SQL literal. The raw queries left are those
 * without values, the table locks ($sql_calendar_event_locks), the job's
 * batch read with the configured LIMIT $number_of_emails, the campaign
 * update completed by $sql_body / $sql_bcc_email_address, and the report
 * queries completed by $where (one of them unbuffered, MYSQLI_USE_RESULT).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Each mysqli_query() / db_q() call of a file with the text of its
// arguments, its first argument and, when that argument is a variable, the
// text of the variable's last assignment before the call.
function db_q_campaigns_visitor_report_test_calls($path)
{
	$tokens = token_get_all(file_get_contents(PG_FUNCTIONS_DIR . '/' . $path));
	$count = count($tokens);
	$assigned = array();
	$calls = array();

	for ($i = 0; $i < $count; $i++) {
		$token = $tokens[$i];

		if (!is_array($token)) {
			continue;
		}

		if ($token[0] === T_VARIABLE) {
			$j = $i + 1;

			while ($j < $count && is_array($tokens[$j]) && $tokens[$j][0] === T_WHITESPACE) {
				$j++;
			}

			if ($j < $count && $tokens[$j] === '=') {
				$text = '';

				for ($k = $j + 1; $k < $count && $tokens[$k] !== ';'; $k++) {
					$text .= is_array($tokens[$k]) ? $tokens[$k][1] : $tokens[$k];
				}

				$assigned[$token[1]] = $text;
			}

			continue;
		}

		if ($token[0] !== T_STRING || !in_array($token[1], array('mysqli_query', 'db_q'), true)) {
			continue;
		}

		$j = $i + 1;

		while ($j < $count && is_array($tokens[$j]) && $tokens[$j][0] === T_WHITESPACE) {
			$j++;
		}

		if ($j >= $count || $tokens[$j] !== '(') {
			continue;
		}

		// Arguments split at the commas of the call's own level.
		$depth = 0;
		$text = '';
		$arguments = array('');

		for ($k = $j; $k < $count; $k++) {
			$piece = is_array($tokens[$k]) ? $tokens[$k][1] : $tokens[$k];

			if ($piece === '(' || $piece === '[') {
				$depth++;
			} elseif ($piece === ')' || $piece === ']') {
				$depth--;
			}

			$text .= $piece;

			if ($depth === 0) {
				break;
			}

			if ($depth === 1 && $piece === ',') {
				$arguments[] = '';
			} elseif ($k > $j) {
				$arguments[count($arguments) - 1] .= $piece;
			}
		}

		$arguments = array_map('trim', $arguments);

		if ($token[1] === 'mysqli_query') {
			array_shift($arguments);
		}

		$sql = $arguments[0];

		if (preg_match('/^\$\w+$/', $sql) && isset($assigned[$sql])) {
			$sql = $assigned[$sql];
		}

		$calls[] = array(
			'line' => $token[2],
			'call' => $token[1],
			'text' => $text . $sql,
			'sql' => $sql,
			'values' => isset($arguments[1]) ? $arguments[1] : '',
		);
	}

	return $calls;
}

function db_q_campaigns_visitor_report_test_files()
{
	return array(
		'add_email_campaign.php' => 2,
		'includes/fn/email_campaign_create.php' => 6,
		'edit_email_campaign.php' => 7,
		'send_email_campaign.php' => 8,
		'email_campaign_job.php' => 5,
		'view_visitor_report.php' => 10,
	);
}

// Clause variables a raw query may still be completed by.
function db_q_campaigns_visitor_report_test_built($text)
{
	return (bool) preg_match('/\$(sql_body|sql_bcc_email_address|where|sql_calendar_event_locks)\b/', $text);
}

// The SQL text of a call's string literals, PHP code between them left out.
function db_q_campaigns_visitor_report_test_literals($sql)
{
	$text = '';

	foreach (token_get_all('<?php ' . $sql . ';') as $token) {
		if (is_array($token) && in_array($token[0], array(T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE), true)) {
			$text .= $token[1];
		}
	}

	return $text;
}

function test_db_q_campaigns_visitor_report_value_queries_use_db_q()
{
	foreach (db_q_campaigns_visitor_report_test_files() as $path => $minimum) {
		$db_q = 0;

		foreach (db_q_campaigns_visitor_report_test_calls($path) as $call) {
			if ($call['call'] === 'db_q') {
				$db_q++;

				pg_assert_false(
					(bool) preg_match('/(?<![\w>$])(escape|e)\s*\(/', $call['sql']),
					$path . ' line ' . $call['line'] . ' concatenates an escaped value into its db_q() SQL');
				continue;
			}

			if (db_q_campaigns_visitor_report_test_built($call['text'])) {
				continue;
			}

			pg_assert_false(
				(bool) preg_match('/(?<![\w>$])(escape|e)\s*\(|\'"\s*\.|\'\$[a-z_]/i', $call['text']),
				$path . ' line ' . $call['line'] . ' writes a value into a raw query');
		}

		pg_assert_true($db_q >= $minimum, $path . ' runs ' . $db_q . ' queries through db_q()');
	}
}

// One value per '?': a literal array(...) of values has as many top-level
// elements as the SQL text has placeholders, and no '?' is quoted.
function test_db_q_campaigns_visitor_report_values_fit_placeholders()
{
	foreach (array_keys(db_q_campaigns_visitor_report_test_files()) as $path) {
		foreach (db_q_campaigns_visitor_report_test_calls($path) as $call) {
			if ($call['call'] !== 'db_q') {
				continue;
			}

			// A query built by the recipient rule has its one placeholder
			// pinned by email_campaign_recipients_test.php, the batch insert
			// its three a row by email_campaign_got_test.php.
			if (preg_match('/pg_email_campaign_(recipient|group_count|recipient_insert)_query\(/', $call['sql'])) {
				continue;
			}

			$literals = db_q_campaigns_visitor_report_test_literals($call['sql']);

			pg_assert_false(
				(bool) preg_match('/\'\?|\?\'/', $literals),
				$path . ' line ' . $call['line'] . ' quotes a placeholder');

			pg_assert_same(
				0,
				strpos($call['values'], 'array('),
				$path . ' line ' . $call['line'] . ' passes its values as a literal array');

			$depth = 0;
			$elements = 1;

			foreach (token_get_all('<?php ' . $call['values'] . ';') as $token) {
				$piece = is_array($token) ? $token[1] : $token;

				if ($piece === '(' || $piece === '[') {
					$depth++;
				} elseif ($piece === ')' || $piece === ']') {
					$depth--;
				} elseif ($piece === ',' && $depth === 1) {
					$elements++;
				}
			}

			// Only the '?' of the SQL text count: a PHP ternary or '??' adds none.
			pg_assert_same(
				substr_count($literals, '?'),
				$elements,
				$path . ' line ' . $call['line'] . ' passes ' . $elements . ' values for its placeholders');
		}
	}
}

function test_db_q_campaigns_visitor_report_binds_as_before()
{
	$escape = function ($value) {
		return addcslashes($value, "\\'\"");
	};

	// The recipient's contact read wrote the id bare and still does.
	pg_assert_same(
		'SELECT first_name FROM contacts WHERE id = 42',
		pg_db_bind('SELECT first_name FROM contacts WHERE id = ?', array((int) '42'), $escape));
	// An interpolated '$email_campaign_id' is the same text as (string).
	$email_campaign_id = 7;
	pg_assert_same(
		"VALUES ('$email_campaign_id', 'a@b.c', '0')",
		pg_db_bind('VALUES (?, ?, ?)', array((string) $email_campaign_id, (string) 'a@b.c', (string) 0), $escape));
}

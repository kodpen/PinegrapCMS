<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A person or an account taken by an e-mail address is compared exactly with
 * the stored address, through one function: pg_email_address_sql(), or
 * pg_email_addresses_sql() for several addresses. Every comparison of an
 * address column written beside it is listed here with its reason, so a new
 * lookup that misses the function fails. Two address columns are put together
 * by pg_email_address_columns_sql() and nowhere beside it; the address of
 * mail_bounces, of application_reviewers and of ws_mail_blocks is exact in the
 * column itself. SQLite stands in for
 * the database, with a collation that takes an accent for its letter.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

/**
 * The comparisons of an address column (or of a user name, which may be an
 * address) with a given value that a source writes itself.
 *
 * @param string $source
 * @return string[]
 */
function address_exact_test_lookups($source)
{
	$columns = '(?:user_email|user_username|email_address|billing_email_address|recipient_email_address|customer_email|from_email|party_email|approver_email|to_list|email)';

	preg_match_all('/(?:(?:WHERE|AND|OR|ON|\|\|)\s+|(?:\[\]\s*=\s*|array\()")[^\S\n]*(?:\(|NOT\s|\s)*(?:BINARY\s+|LOWER\(|TRIM\()*`?(?:[a-z_]+\.)?' . $columns . '`?\)*\s*(?:=|IN)\s*\(?(?:\?|\'?"\s*\.|\'\s*\.)/', $source, $found);

	return $found[0];
}

function test_address_exact_scan_sees_a_lookup()
{
	foreach (array(
		'WHERE user_email = ?', 'WHERE user.user_email = \'" . e($a) . "\'', "AND (email_address = ?)", 'OR ((email_address = ?) AND',
		'WHERE LOWER(email) = \'" . e($a) . "\'', "WHERE\n                email_address IN (\" . \$in . \")", '|| ((email_address = ?)',
		'$where[] = "email = \'" . e($a) . "\'"',
	) as $lookup) {
		pg_assert_same(1, count(address_exact_test_lookups($lookup)), $lookup);
	}

	foreach (array('WHERE " . pg_email_address_sql(\'user_email\', $a)', "SET email_address = ?", "WHERE email_address != ''", 'WHERE contacts.id = ?') as $other) {
		pg_assert_same(0, count(address_exact_test_lookups($other)), $other);
	}
}

function test_address_exact_every_lookup_asks_the_function()
{
	// file => how many it writes itself, and why that is right.
	$left = array(
		// The name a new account gets: one that only looks taken is numbered.
		'includes/fn/core.php'                  => 1,
		// A list staff read: where the company's old address is still in use.
		'includes/fn/company_address_left.php'  => 1,
		// The table's own column, folded as the sign-in compares it.
		'includes/fn/email_confirmation.php'    => 1,
		// The rows of one request; pg_support_request_item_visible() then
		// compares each exactly.
		'includes/fn/support_requests.php'      => 1,
		// How many messages one phone number sent within the hour.
		'includes/workspace/mail_phone.php'     => 1,
		// An AI agent's alias, never an address.
		'includes/workspace/mcp.php'            => 1,
		// The account signed in to an installation before its upgrade.
		'install/index.php'                     => 1,
	);
	$found = array();
	$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS));

	foreach ($files as $file) {
		$path = str_replace('\\', '/', substr($file->getPathname(), strlen(PG_FUNCTIONS_DIR) + 1));

		if ((substr($path, -4) !== '.php') || preg_match('~^(data|includes/(phpmailer|migrations|templates|local|vendor))/~', $path)) {
			continue;
		}

		$lookups = address_exact_test_lookups((string) file_get_contents($file->getPathname()));

		if ($lookups) {
			$found[$path] = count($lookups);
		}
	}

	ksort($found);
	ksort($left);
	pg_assert_same($left, $found);
}

/**
 * The places where a source puts two address columns together itself: a
 * comparison of two, or a column looked for in a subquery of addresses.
 *
 * @param string $source
 * @return string[]
 */
function address_exact_test_pairs($source)
{
	$name = '`?(?:[a-z_0-9]*_)?(?:email|email_address|username|to_list)`?';
	$column = '(?:`?[a-z_][a-z_0-9]*`?\.)?' . $name;
	$open = '(?:(?:LOWER|TRIM|RTRIM|BINARY|CAST|CONVERT)\b\s*\(?\s*|\(\s*)*';

	preg_match_all('/(?<![$\w>.\'])' . $column . '\)*(?:\s+COLLATE\s+\w+)?\s*(?:=|<=>|!=|<>)\s*' . $open . '`?[a-z_][a-z_0-9]*`?\.' . $name . '(?![\w(.])'
		. '|(?<![$\w>.\'])' . $column . '\)*,?[^\S\n]*(?:\'\'\))?\s*(?:NOT\s+)?IN\s*\(\s*SELECT\s+(?:DISTINCT\s+)?' . $open . $column . '(?![\w(.])/i', $source, $found);

	return $found[0];
}

function test_address_exact_scan_sees_two_columns()
{
	foreach (array(
		'ON contacts.email_address = email_recipients.email_address', 'WHERE bookings.email = contacts.email_address AND', '(w.email_address = u.user_email)',
		'ON LOWER(a.email) = LOWER(b.user_email)', 'contacts.email_address IN (SELECT joined.email_address FROM', "COALESCE(contacts.email_address, '') NOT IN (SELECT same.email_address FROM",
		'user_email = contacts.email_address', 'contacts.email_address NOT IN (SELECT email FROM bookings', 'ON a.customer_email = b.billing_email_address',
	) as $pair) {
		pg_assert_same(1, count(address_exact_test_pairs($pair)), $pair);
	}

	foreach (array(
		"pg_email_address_columns_sql('w.email_address', 'u.user_email')", "contacts.email_address = ''", 'SET email_address = ?', 'contacts.id = bookings.email_id',
		'contacts.email_address IN (SELECT id FROM', '$row->email = $a.email',
	) as $other) {
		pg_assert_same(0, count(address_exact_test_pairs($other)), $other);
	}
}

function test_address_exact_no_query_joins_two_columns_itself()
{
	$found = array();
	$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS));

	foreach ($files as $file) {
		$path = str_replace('\\', '/', substr($file->getPathname(), strlen(PG_FUNCTIONS_DIR) + 1));

		// A migration step ran on data of its time and is not run again.
		if ((substr($path, -4) !== '.php') || preg_match('~^(data|includes/(phpmailer|migrations|templates|local|vendor))/~', $path)) {
			continue;
		}

		foreach (address_exact_test_pairs((string) file_get_contents($file->getPathname())) as $pair) {
			$found[] = $path . ': ' . $pair;
		}
	}

	sort($found);
	pg_assert_same(array(), $found, 'pg_email_address_columns_sql() puts two address columns together');
}

/**
 * The subqueries of a source that compare an address with one of the query
 * around them and do not name that outer row's id: MariaDB gives a look-alike
 * the answer it remembers for the other address.
 *
 * @param string $source
 * @return string[]
 */
function address_exact_test_outer($source)
{
	$found = array();
	$offset = 0;

	while (preg_match('/\(\s*SELECT\b/', $source, $match, PREG_OFFSET_CAPTURE, $offset)) {
		$start = $match[0][1];
		$offset = $start + 1;

		// Up to the bracket that closes it.
		for ($end = $start, $depth = 0; $end < strlen($source); $end++) {
			$depth += ($source[$end] === '(') ? 1 : (($source[$end] === ')') ? -1 : 0);

			if ($depth === 0) {
				break;
			}
		}

		$query = substr($source, $start, $end - $start + 1);
		preg_match_all('/\b(?:FROM|JOIN)\s+`?([a-z_0-9]+)`?(?:\s+(?:AS\s+)?(?!ON\b|WHERE\b|INNER\b|LEFT\b|JOIN\b|AS\b)([a-z_0-9]+))?/', $query, $tables);
		$inside = array_merge($tables[1], array_filter($tables[2], 'strlen'));

		// The helper's two columns, then two compared by hand.
		preg_match_all('/pg_email_address_columns_sql\(\s*\'([a-z_0-9]+)\.\w+\'\s*,\s*\'([a-z_0-9]+)\.\w+\'/', $query, $pairs, PREG_SET_ORDER);
		preg_match_all('/\b([a-z_0-9]+)\.(?:[a-z_0-9]*_)?(?:email|email_address|username|address|recipient)\)*\s*=\s*(?:\w+\()*([a-z_0-9]+)\.(?:[a-z_0-9]*_)?(?:email|email_address|username)\b/', $query, $plain, PREG_SET_ORDER);

		foreach (array_merge($pairs, $plain) as $pair) {
			foreach (array($pair[1], $pair[2]) as $table) {
				if (!in_array($table, $inside, true) && !preg_match('/\b' . $table . '\.(?:id|user_id)\b/', $query)) {
					$found[] = preg_replace('/\s+/', ' ', $query);
				}
			}
		}
	}

	return $found;
}

function test_address_exact_scan_sees_an_outer_address()
{
	foreach (array(
		"EXISTS (SELECT 1 FROM bookings WHERE \" . pg_email_address_columns_sql('bookings.email', 'contacts.email_address') . \" AND x = 1)",
		"(SELECT kind FROM mail_bounces WHERE mail_bounces.address = LOWER(contacts.email_address) LIMIT 1)",
		"NOT EXISTS (\nSELECT 1 FROM contacts AS i WHERE i.email_address = o.email_address)",
	) as $query) {
		pg_assert_same(1, count(address_exact_test_outer($query)), $query);
	}

	foreach (array(
		"EXISTS (SELECT 1 FROM bookings WHERE \" . pg_email_address_outer_sql('bookings.email', 'contacts.email_address', 'contacts.id') . \")",
		"(SELECT 1 FROM bookings LEFT JOIN contacts AS named ON \" . pg_email_address_columns_sql('named.email_address', 'bookings.email') . \")",
		'(SELECT 1 FROM mail_bounces WHERE mail_bounces.address = contacts.email_address AND contacts.id > 0)',
		'x IN (SELECT mail_bounces.address FROM mail_bounces)',
	) as $query) {
		pg_assert_same(array(), address_exact_test_outer($query), $query);
	}
}

function test_address_exact_no_subquery_names_an_outer_address_alone()
{
	// u is the account of the record f, whose id the subquery names.
	$left = array('includes/fn/comments.php' => 1);
	$found = array();
	$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS));

	foreach ($files as $file) {
		$path = str_replace('\\', '/', substr($file->getPathname(), strlen(PG_FUNCTIONS_DIR) + 1));

		if ((substr($path, -4) !== '.php') || preg_match('~^(data|includes/(phpmailer|migrations|templates|local|vendor))/~', $path)) {
			continue;
		}

		$source = (string) file_get_contents($file->getPathname());
		$queries = (stripos($source, 'email') !== false) ? address_exact_test_outer($source) : array();

		if ($queries) {
			$found[$path] = count($queries);
		}
	}

	pg_assert_same($left, $found, 'pg_email_address_outer_sql() compares with an address of the outer query');
	pg_assert_same('(' . pg_email_address_columns_sql('a.email', 'b.email') . ' AND b.id > 0)', pg_email_address_outer_sql('a.email', 'b.email', 'b.id'));
}

/**
 * A SQLite database whose address columns fold case and accents, as the
 * site's do.
 *
 * @param string[] $statements
 * @return PDO
 */
function address_exact_test_db(array $statements)
{
	// PDO::sqliteCreateCollation() is deprecated from PHP 8.5; its replacement
	// is on the driver's own class, which PHP 8.4 brought.
	$class = class_exists('Pdo\\Sqlite') ? 'Pdo\\Sqlite' : 'PDO';
	$define = ($class === 'PDO') ? 'sqliteCreateCollation' : 'createCollation';
	$db = new $class('sqlite::memory:');
	$db->$define('FOLDED', function ($a, $b) {
		$fold = function ($text) {
			return rtrim(strtolower(str_replace(array('é', 'ü'), array('e', 'u'), $text)), ' ');
		};

		return strcmp($fold($a), $fold($b));
	});

	foreach ($statements as $statement) {
		$db->exec($statement);
	}

	return $db;
}

/**
 * The first column of a query's rows; SQLite reads BINARY as a number type and
 * has no CONVERT ... USING. Its own BINARY collation is utf8mb4_bin here.
 */
function address_exact_test_column(PDO $db, $sql)
{
	$sql = preg_replace('/CONVERT\((.*?) USING utf8mb4\) COLLATE utf8mb4_bin/', '($1) COLLATE BINARY', $sql);
	$result = $db->query(str_replace('AS BINARY)', 'AS BLOB)', $sql));
	pg_assert_true($result !== false, 'runs: ' . $sql);

	return $result ? array_map('strval', $result->fetchAll(PDO::FETCH_COLUMN)) : array();
}

function test_address_exact_columns()
{
	pg_assert_same('(a.email = b.email AND CAST(LOWER(RTRIM(a.email)) AS BINARY) = CAST(LOWER(RTRIM(b.email)) AS BINARY))',
		pg_email_address_columns_sql('a.email', 'b.email'), 'the plain comparison first, for the index');

	$db = address_exact_test_db(array(
		'CREATE TABLE a (id INT, email TEXT COLLATE FOLDED)', 'CREATE TABLE b (email TEXT COLLATE FOLDED)',
		"INSERT INTO a VALUES (1, 'René@x.test'), (2, 'Rene@X.test '), (3, 'rene@xü.test'), (4, NULL)", "INSERT INTO b VALUES ('rene@x.test'), (NULL)",
	));

	pg_assert_same(array('1', '2'), address_exact_test_column($db, 'SELECT a.id FROM a INNER JOIN b ON a.email = b.email ORDER BY a.id'), 'the collation takes both');
	pg_assert_same(array('2'), address_exact_test_column($db, 'SELECT a.id FROM a INNER JOIN b ON ' . pg_email_address_columns_sql('a.email', 'b.email')), 'letter case does not count, an accent does');
}

function test_address_exact_audiences_tell_look_alikes_apart()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/audiences.php');

	$db = address_exact_test_db(array(
		'CREATE TABLE contacts (id INTEGER PRIMARY KEY, email_address TEXT COLLATE FOLDED)',
		'CREATE TABLE user (user_id INTEGER PRIMARY KEY, user_contact INT)',
		'CREATE TABLE booking_services (id INTEGER PRIMARY KEY, enabled INT)',
		'CREATE TABLE bookings (id INTEGER PRIMARY KEY, service_id INT, user_id INT, email TEXT COLLATE FOLDED, end_at INT, status TEXT)',
		'CREATE TABLE forms (contact_id INT, complete INT, page_id INT)',
		"INSERT INTO contacts VALUES (1, 'rene@x.test'), (2, 'rené@x.test'), (3, 'Rene@x.test'), (4, NULL), (5, 'muller@x.test')",
		'INSERT INTO user VALUES (50, 4)',
		// The second is of the account's contact: müller has no contact.
		"INSERT INTO bookings VALUES (1, 7, 0, 'RENE@x.test', 1700000000, 'done'), (2, 8, 50, 'müller@x.test', 1700000000, 'done')",
		'INSERT INTO forms VALUES (1, 1, 44)',
	));
	$ids = function (array $condition) use ($db) {
		$query = pg_audience_sql(array('conditions' => array($condition)), 1800000000);

		return address_exact_test_column($db, pg_db_bind($query['sql'], $query['params'], 'addslashes') . ' ORDER BY contacts.id');
	};

	pg_assert_same(array('1', '3'), $ids(array('key' => 'booking_service', 'op' => 'yes', 'value' => 7)), 'booked');
	pg_assert_same(array('2', '4', '5'), $ids(array('key' => 'booking_service', 'op' => 'no', 'value' => 7)), 'did not book');
	pg_assert_same(array('4'), $ids(array('key' => 'booking_service', 'op' => 'yes', 'value' => 8)), 'booked from an account');
	pg_assert_same(array('1', '2', '3', '5'), $ids(array('key' => 'booking_service', 'op' => 'no', 'value' => 8)));
	pg_assert_same(array('2', '4', '5'), $ids(array('key' => 'submitted_form', 'op' => 'no', 'value' => 44)), 'sent no form: the look-alike is another person');
}

function test_address_exact_mailchimp_opt_out_keeps_both()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/mailchimp_opt_out.php');

	$query = str_replace(pg_contact_refused_sql('out_contact'), '(out_contact.opt_in = 0)', pg_mailchimp_opt_out_query());
	$db = address_exact_test_db(array(
		'CREATE TABLE contacts (id INTEGER PRIMARY KEY, email_address TEXT COLLATE FOLDED, opt_in INT)',
		"INSERT INTO contacts VALUES (1, 'rene@x.test', 0), (2, 'rené@x.test', 1), (3, 'jose@x.test', 0), (4, 'josé@x.test', 0), (5, 'Jose@x.test', 0), (6, 'ali@x.test', 0), (7, 'Ali@x.test', 1)",
	));
	$rows = array_map(function ($address) {
		return array('address' => $address);
	}, address_exact_test_column($db, $query . ' ORDER BY out_contact.id'));

	pg_assert_same(array('rene@x.test', 'jose@x.test', 'josé@x.test'), pg_mailchimp_opt_out_addresses($rows), 'a look-alike\'s opt-in keeps nobody subscribed');
}

/** The collation a migration step or the baseline gives a column of a table. */
function address_exact_test_collation($source, $table, $column)
{
	$found = preg_match('/CREATE TABLE `?' . $table . '`? \(.*?\n\s*`?' . $column . '`?\s+([^\n]+)\n/s', $source, $match);

	return ($found && preg_match('/COLLATE (\w+)/', $match[1], $name)) ? $name[1] : '';
}

function test_address_exact_columns_of_three_tables_are_exact()
{
	foreach (array('2026.11.0.php' => 'migrations', 'baseline.sql' => 'install') as $file => $folder) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/' . $folder . '/' . $file);

		pg_assert_same('utf8mb4_bin', address_exact_test_collation($source, 'mail_bounces', 'address'), $file);
		pg_assert_same('utf8mb4_bin', address_exact_test_collation($source, 'application_reviewers', 'email'), $file);
		pg_assert_same('utf8mb4_bin', address_exact_test_collation($source, 'ws_mail_blocks', 'value'), $file);
	}
}

/** What SQLite's own LOWER() leaves: a capital letter that is not Latin. */
function address_exact_test_lower(PDO $db)
{
	$define = (get_class($db) === 'PDO') ? 'sqliteCreateFunction' : 'createFunction';
	$db->$define('LOWER', function ($text) {
		return ($text === null) ? null : mb_strtolower($text, 'UTF-8');
	}, 1);
}

function test_address_exact_returned_mail_leaves_the_look_alike_free()
{
	$db = address_exact_test_db(array(
		'CREATE TABLE mail_bounces (address TEXT NOT NULL UNIQUE, kind TEXT, suppressed INT)',
		'CREATE TABLE contacts (id INTEGER PRIMARY KEY, email_address TEXT COLLATE FOLDED)',
		"INSERT INTO contacts VALUES (1, 'josé@x.test'), (2, 'jose@x.test'), (3, 'JOSÉ@x.test'), (4, 'şen@x.test'), (5, 'sen@x.test')",
	));
	address_exact_test_lower($db);
	$insert = $db->prepare("INSERT INTO mail_bounces VALUES (?, 'hard', 1)");
	// The second is a row from before the key was lower-cased.
	$insert->execute(array(pg_mail_bounce_address('José@x.test')));
	$insert->execute(array('Şen@x.test'));
	$blocked = function ($address) use ($db) {
		return count(address_exact_test_column($db, 'SELECT address FROM mail_bounces WHERE ' . pg_mail_bounce_address_sql(pg_mail_bounce_spellings($address))));
	};

	pg_assert_same(0, $blocked('jose@x.test'), 'the look-alike is free');
	pg_assert_same(1, $blocked('josé@x.test'));
	pg_assert_same(1, $blocked('José@x.test'), 'letter case does not count');
	pg_assert_same(1, $blocked('JOSÉ@X.TEST'));
	pg_assert_same(1, $blocked('şen@x.test'), 'an old row with a capital letter');
	pg_assert_same(0, $blocked('sen@x.test'));

	$aliases = pg_mail_bounce_alias_rows(array(array('address' => 'josé@x.test', 'kind' => 'hard'), array('address' => 'Şen@x.test', 'kind' => 'hard')));

	pg_assert_same(array('1', '3', '4'), address_exact_test_column($db, 'SELECT id FROM contacts WHERE ' . pg_mail_bounce_suppressed_sql('contacts.email_address', $aliases) . ' ORDER BY id'), 'the Suppressed view');
	pg_assert_same(array('hard', '', 'hard', 'hard', ''), address_exact_test_column($db, 'SELECT ' . pg_mail_bounce_status_sql('contacts.email_address', $aliases) . ' FROM contacts ORDER BY id'), 'the export column');
	// The erasure and the personal data export read the same rows.
	pg_assert_same(array('Şen@x.test'), address_exact_test_column($db, 'SELECT address FROM mail_bounces WHERE ' . _pg_privacy_export_in('address', pg_mail_bounce_spellings_of(array('şen@x.test')))));
}

function test_address_exact_reviewers_leave_the_look_alike_free()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/application_reviewers.php');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/application_reviewers.php');
	pg_assert_contains("mb_strtolower(mb_substr(pg_email_one_spelling(trim((string) \$email)), 0, 190))", $source, 'the writer folds the address');
	pg_assert_contains("pg_email_address_sql('email', \$email)", $source, 'the reader asks the function');

	$db = address_exact_test_db(array(
		"CREATE TABLE application_reviewers (id INTEGER PRIMARY KEY, program_id INT, user_id INT, email TEXT NOT NULL DEFAULT '', UNIQUE (program_id, user_id, email))",
		"INSERT INTO application_reviewers VALUES (1, 7, 0, 'josé@x.test')", "INSERT INTO application_reviewers VALUES (2, 7, 0, 'jose@x.test')", "INSERT INTO application_reviewers VALUES (3, 7, 5, '')",
	));
	$ids = function ($email) use ($db) {
		return address_exact_test_column($db, 'SELECT id FROM application_reviewers WHERE program_id = 7 AND ' . pg_email_address_sql('email', $email));
	};

	pg_assert_same(array('2'), $ids('jose@x.test'), 'invited beside the look-alike');
	pg_assert_same(array('1'), $ids('José@x.test'), 'letter case does not count');
	pg_assert_same(array('3'), $ids(''), 'a panel user has no address here');
}

function test_address_exact_a_blocked_sender_leaves_the_look_alike_to_be_blocked()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

	$db = address_exact_test_db(array('CREATE TABLE ws_mail_blocks (id INTEGER PRIMARY KEY, box_id INT, kind TEXT, value TEXT NOT NULL, UNIQUE (box_id, kind, value))'));
	address_exact_test_lower($db);
	$block = function ($email, $kind) use ($db) {
		$db->prepare('INSERT INTO ws_mail_blocks (box_id, kind, value) VALUES (3, ?, ?)')->execute(array($kind, ws_mail_block_value($email, $kind)));
	};
	$there = function ($email, $kind) use ($db) {
		return count(address_exact_test_column($db, 'SELECT id FROM ws_mail_blocks WHERE box_id = 3 AND ' . ws_mail_block_value_sql($kind, array(ws_mail_block_value($email, $kind)))));
	};

	$block('jose@x.test', 'address');
	pg_assert_same(0, $there('josé@x.test', 'address'), 'not blocked already');
	$block('josé@x.test', 'address');
	pg_assert_same(1, $there('José@x.test', 'address'), 'blocked beside the look-alike, in any letter case');
	pg_assert_same(1, $there('JOSE@x.test', 'address'));

	$block('a@munchen.test', 'domain');
	pg_assert_same(0, $there('a@münchen.test', 'domain'), 'a domain the same');
	$block('a@münchen.test', 'domain');
	pg_assert_same(1, $there('b@MÜNCHEN.test', 'domain'));
	pg_assert_same(1, $there('b@munchen.test', 'domain'));

	// Rows from before a domain had one spelling, one with a capital letter.
	$db->exec("INSERT INTO ws_mail_blocks (box_id, kind, value) VALUES (3, 'domain', 'KÖLN.test'), (3, 'address', 'Şen@x.test')");

	if (pg_email_idn_ready()) {
		pg_assert_same('xn--mnchen-3ya.test', ws_mail_block_value('a@münchen.test', 'domain'), 'stored in the xn-- form');
		pg_assert_same(1, $there('a@xn--kln-sna.test', 'domain'), 'an old row in letters');
	}

	pg_assert_same(1, $there('şen@x.test', 'address'), 'an old row with a capital letter');
	pg_assert_same(0, $there('sen@x.test', 'address'));

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/mail_blocks.php');
	pg_assert_same(4, substr_count($source, ' . ws_mail_block_value_sql('), 'the match, the check and the read back ask it');
	pg_assert_false((bool) preg_match('/value (?:=|IN) (?:\'|\()"/', str_replace("(value IN (\" . implode", '', $source)), 'and nothing compares the value beside it');
}

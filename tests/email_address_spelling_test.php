<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the one spelling of an e-mail address whose domain is written
 * with letters that are not Latin (info@例え.jp, info@xn--r8jz45g.jp): the
 * function every save, lookup and comparison goes through, what it refuses to
 * guess, and the doors that ask it. No database.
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

// A plain Latin address, and any text that is not one address, comes back
// byte for byte, with intl and without it.
function test_email_spelling_latin_is_untouched()
{
	$texts = array('ann@example.com', 'Ann.B+tag@Example.COM', ' ann@example.com ', "o'neil@example.co.uk", 'x@xn--r8jz45g.jp',
		'X@XN--R8JZ45G.JP', 'admin', '', '@', 'a@b@c', 'Müller', 'Müller <a@example.com>', "\xFF@example.com", 'müller@example.com');

	foreach ($texts as $text) {
		pg_assert_same($text, pg_email_one_spelling($text), $text);
		pg_assert_same($text, pg_email_one_spelling($text, false), $text);
	}

	pg_assert_same("user_username = 'admin'", pg_email_address_sql('user_username', 'admin'));
	pg_assert_same('Ann@Example.com', pg_email_address_pasted('Ann@Example.com'));
	pg_assert_same('', pg_email_one_spelling(null));
	pg_assert_same('', pg_email_one_spelling(array('a@例え.jp')));
}

function test_email_spelling_letters_become_xn()
{
	if (!pg_email_idn_ready()) {
		return;
	}

	foreach (array(
		'info@例え.jp'          => 'info@xn--r8jz45g.jp',
		'Info@例え。JP'         => 'Info@xn--r8jz45g.jp',
		'a+b@MÜNCHEN.de'       => 'a+b@xn--mnchen-3ya.de',
		"a@mu\u{0308}nchen.de" => 'a@xn--mnchen-3ya.de',
		'a@ｅｘａｍｐｌｅ.com'  => 'a@example.com',
		'a@mail.例え.jp'        => 'a@mail.xn--r8jz45g.jp',
		'müller@münchen.de'    => 'müller@xn--mnchen-3ya.de',
	) as $typed => $stored) {
		pg_assert_same($stored, pg_email_one_spelling($typed), $typed);
		pg_assert_same($stored, pg_email_one_spelling(pg_email_one_spelling($typed)), 'twice');
	}

	pg_assert_same('info@例え.jp', pg_email_one_spelling('info@例え.jp', false), 'without intl nothing is changed');
}

// Domains that look or read alike stay apart: one address never becomes
// another person's.
function test_email_spelling_other_domains_stay_apart()
{
	if (!pg_email_idn_ready()) {
		return;
	}

	$apart = array(
		array('a@straße.de', 'a@strasse.de'),
		array('a@νάος.gr', 'a@νάοσ.gr'),
		array("a@\u{0430}pple.com", 'a@apple.com'),
		array('a@münchen.de', 'a@munchen.de'),
		array('a@şirket.com', 'a@sirket.com'),
		array("a@\u{0646}\u{0627}\u{0645}\u{0647}\u{200C}\u{0627}\u{06CC}.com", "a@\u{0646}\u{0627}\u{0645}\u{0647}\u{0627}\u{06CC}.com"),
	);

	foreach ($apart as $pair) {
		pg_assert_true(pg_email_address_pasted($pair[0]) !== pg_email_address_pasted($pair[1]), $pair[0]);
		pg_assert_same(false, pg_email_address_matches($pair[0], $pair[1]), $pair[0]);
	}

	// Letters without one answer in every version of ICU, signs, a misplaced
	// joiner, a label too long: left as written, which the check refuses.
	foreach (array('a@STRAẞE.de', 'a@ŞİRKET.com', 'a@ex＠a.jp', 'a@例_え.jp', 'a@=例.jp', "a@b\u{200D}c.com", 'a@-例.jp', 'a@' . str_repeat('例', 60) . '.jp', 'a@xn--例.jp') as $typed) {
		pg_assert_same($typed, pg_email_one_spelling($typed), $typed);
		pg_assert_same(false, validate_email_address(pg_email_one_spelling($typed)), $typed);
	}
}

// The second spelling is given only when it leads back to the first.
function test_email_spelling_second_leads_back()
{
	if (!pg_email_idn_ready()) {
		return;
	}

	pg_assert_same(array('xn--r8jz45g.jp', '例え.jp'), pg_email_domain_spellings('例え.jp'));
	pg_assert_same(array('xn--r8jz45g.jp', '例え.jp'), pg_email_domain_spellings('xn--r8jz45g.jp'));
	pg_assert_same(array('example.com'), pg_email_domain_spellings('example.com'));
	pg_assert_same(array('xn--abc-.jp'), pg_email_domain_spellings('xn--abc-.jp'), 'never abc.jp');
	pg_assert_same(array('xn--zzzzzz.jp'), pg_email_domain_spellings('xn--zzzzzz.jp'));
}

function test_email_spelling_accepted_and_refused()
{
	pg_assert_same(false, validate_email_address('info@例え.jp'), 'a door that does not ask for the one spelling refuses');
	pg_assert_same(false, validate_email_address(pg_email_address_pasted('山田@example.jp')), 'the part before the @ is Latin');

	if (!pg_email_idn_ready()) {
		return;
	}

	pg_assert_same(true, validate_email_address(pg_email_address_pasted(' info@例え.jp ')));
	pg_assert_same(false, validate_email_address(pg_email_address_pasted('山田@例え.jp')));
	pg_assert_same('info@xn--r8jz45g.jp', pg_email_address_pasted("info@例え.jp\u{200B}"));
	pg_assert_same('ali@xn--irket-idb.com', pg_email_address_pasted('ali@ŞİRKET.com'), 'a typed İ is an I');
	pg_assert_same('a@xn--r8jz45g.jp, b@example.com', pg_email_list_spelling('a@例え.jp, b@example.com'));
}

function test_email_spelling_comparisons()
{
	if (!pg_email_idn_ready()) {
		return;
	}

	pg_assert_same(true, pg_email_address_matches('Info@例え.jp', 'info@xn--r8jz45g.jp'));
	pg_assert_same(true, pg_email_address_matches('info@xn--r8jz45g.jp', 'info@例え.jp'), 'an old row in letters');
	pg_assert_same(false, pg_email_address_matches('info@例.jp', 'info@xn--r8jz45g.jp'));
	pg_assert_same(true, pg_member_email_repeat_ok('info@xn--r8jz45g.jp', 'info@例え.jp'));
	pg_assert_same(pg_login_throttle_account_subject('info@xn--r8jz45g.jp'), pg_login_throttle_account_subject('info@例え.jp'), 'one lockout counter');
	pg_assert_same(pg_privacy_normalize_email('info@xn--r8jz45g.jp'), pg_privacy_normalize_email('INFO@例え.jp'));

	foreach (array('info@例え.jp', '例え.jp', '@例え.jp', '*@例え.jp', '*@xn--r8jz45g.jp', 'XN--R8JZ45G.jp') as $entry) {
		pg_assert_same(true, pg_auth_email_on_list('info@xn--r8jz45g.jp', $entry), $entry);
		pg_assert_same(true, pg_auth_email_on_list('info@例え.jp', $entry), $entry);
		pg_assert_same(false, pg_auth_email_on_list('info@例.jp', $entry), $entry);
	}
}

// A lookup compares the stored address exactly, a row written in letters
// before there was one spelling included.
function test_email_spelling_lookup_sql()
{
	$exact = 'CAST(LOWER(RTRIM(c)) AS BINARY)';

	pg_assert_same("(c = 'ann@example.com' AND " . $exact . " = CAST('ann@example.com' AS BINARY))", pg_email_address_sql('c', 'Ann@Example.com '));
	pg_assert_same("(c = 'o\\'neil@example.com' AND " . $exact . " = CAST('o\\'neil@example.com' AS BINARY))", pg_email_address_sql('c', "o'neil@example.com"));
	// db_q() reads a ? in its query as a placeholder.
	$mark = "_utf8mb4 X'" . bin2hex('a?b@example.com') . "'";
	pg_assert_same('(c = ' . $mark . ' AND ' . $exact . ' = CAST(' . $mark . ' AS BINARY))', pg_email_address_sql('c', 'a?b@example.com'));

	pg_assert_same("(c IN ('a@example.com', 'b@example.com') AND " . $exact . " IN (CAST('a@example.com' AS BINARY), CAST('b@example.com' AS BINARY)))",
		pg_email_addresses_sql('c', array('A@example.com', 'b@example.com', 'a@example.com')));
	pg_assert_same('(1 = 0)', pg_email_addresses_sql('c', array()));

	if (!pg_email_idn_ready()) {
		return;
	}

	$sql = "(c IN ('a@xn--mnchen-3ya.de', 'a@münchen.de') AND " . $exact . " IN (CAST('a@xn--mnchen-3ya.de' AS BINARY), CAST('a@münchen.de' AS BINARY)))";

	pg_assert_same($sql, pg_email_address_sql('c', 'a@münchen.de'));
	pg_assert_same($sql, pg_email_address_sql('c', 'a@xn--mnchen-3ya.de'));
	pg_assert_same("(c = 'a@xn--abc-.de' AND " . $exact . " = CAST('a@xn--abc-.de' AS BINARY))", pg_email_address_sql('c', 'a@xn--abc-.de'));
}

function test_email_spelling_search_finds_either()
{
	if (!pg_email_idn_ready()) {
		return;
	}

	pg_assert_same('info@xn--r8jz45g.jp', pg_email_search_spelling('info@例え.jp'));
	pg_assert_same('xn--r8jz45g', pg_email_search_spelling('例え'));
	pg_assert_same('info@例え.jp', pg_email_search_spelling('info@xn--r8jz45g.jp'));
	pg_assert_same('', pg_email_search_spelling('ann@example.com'));
	pg_assert_same('', pg_email_search_spelling('京都 旅行'));
	pg_assert_same('', pg_email_search_or_sql(array('email'), 'ann'));
	pg_assert_same(" OR email LIKE '%xn--r8jz45g%'", pg_email_search_or_sql(array('email'), '例え'));

	$where = pg_list_search_where(array('例え.jp'), array('contacts.first_name', 'contacts.email_address'), array(), '');
	pg_assert_same('(contacts.first_name LIKE ? OR contacts.email_address LIKE ? OR contacts.email_address LIKE ?)', $where['sql']);
	pg_assert_same(array('%例え.jp%', '%例え.jp%', '%xn--r8jz45g.jp%'), $where['params']);

	$where = pg_list_search_where(array('ann@example.com'), array('contacts.email_address'), array(), '');
	pg_assert_same(array('%ann@example.com%'), $where['params'], 'a Latin word asks what it asked');
}

function test_email_spelling_incoming_mail()
{
	if (!pg_email_idn_ready()) {
		return;
	}

	$from = pg_mail_address_list('Tanaka <Tanaka@例え.JP>, b@Example.com');
	pg_assert_same('Tanaka@xn--r8jz45g.jp', $from[0]['email']);
	pg_assert_same('b@example.com', $from[1]['email']);
}

// The Workspace's recipients, block list and mail rules hold for both
// spellings, an entry kept in letters included.
function test_email_spelling_workspace_mail()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mail_rules.php');

	if (!pg_email_idn_ready()) {
		return;
	}

	pg_assert_same(array('info@xn--r8jz45g.jp', 'b@example.com'), ws_mail_send_addresses('佐藤 <Info@例え.jp>; info@xn--r8jz45g.jp, B@Example.com'));

	foreach (array('例え.jp', 'xn--r8jz45g.jp') as $domain) {
		$block = array(array('box_id' => 0, 'kind' => 'domain', 'value' => $domain));
		pg_assert_true(ws_mail_block_match('info@例え.jp', 1, $block) !== null, $domain);
		pg_assert_true(ws_mail_block_match('info@mail.xn--r8jz45g.jp', 1, $block) !== null, $domain);
		pg_assert_same(null, ws_mail_block_match('info@例.jp', 1, $block), $domain);

		$rule = array(array('field' => 'domain', 'value' => ws_mail_rule_value('domain', $domain), 'action' => 'close'));
		pg_assert_true(ws_mail_rule_match($rule, 'info@mail.例え.jp', '') !== null, $domain);
	}
}

// Every comparison of an account's address or user name with a given text is
// one pg_email_address_sql() writes. The lines left compare the name of the
// signed-in account with itself, or write the column.
function test_email_spelling_no_account_lookup_beside_it()
{
	$found = array();
	$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS));

	foreach ($files as $file) {
		$path = str_replace('\\', '/', substr($file->getPathname(), strlen(PG_FUNCTIONS_DIR) + 1));

		if ((substr($path, -4) !== '.php') || preg_match('~^(data|includes/(phpmailer|migrations|templates|local))/~', $path)) {
			continue;
		}

		if (preg_match_all('/^.*(?:WHERE|AND|OR)\s*\(*\s*(?:user\.|u\.)?user_email\s*=\s*(?:\?|\'" ?\.).*$/m', (string) file_get_contents($file->getPathname()), $lines)) {
			$found[$path] = count($lines[0]);
		}
	}

	pg_assert_same(array(), $found);
}

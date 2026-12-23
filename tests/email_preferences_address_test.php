<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for includes/fn/email_address_proof.php: the signed link that
 * confirms a new address typed on the e-mail preferences page by a visitor
 * who is not signed in (token, query, parsing, the state a link is in) and
 * the decisions taken on the save (whether a proof is needed, whether a mail
 * may go).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A keyed hash over the time and both normalised addresses, with its own purpose.
function test_email_address_proof_token_is_keyed_and_bound()
{
	$token = pg_eap_token('old@example.com', 'new@example.com', 1760000000, 'k1');

	pg_assert_same(hash_hmac('sha256', "email-address-confirm\n1760000000\nold@example.com\nnew@example.com", 'k1'), $token, 'HMAC of the purpose and the values');
	pg_assert_same($token, pg_eap_token(' OLD@Example.com ', 'New@example.COM', '1760000000', 'k1'), 'same addresses, other spelling');

	pg_assert_false($token === pg_eap_token('old@example.com', 'other@example.com', 1760000000, 'k1'), 'another new address');
	pg_assert_false($token === pg_eap_token('other@example.com', 'new@example.com', 1760000000, 'k1'), 'another old address');
	pg_assert_false($token === pg_eap_token('new@example.com', 'old@example.com', 1760000000, 'k1'), 'addresses swapped');
	pg_assert_false($token === pg_eap_token('old@example.com', 'new@example.com', 1760000001, 'k1'), 'another time');
	pg_assert_false($token === pg_eap_token('old@example.com', 'new@example.com', 1760000000, 'k2'), 'another key');
}

// The contact the link is made for is part of what is signed.
function test_email_address_proof_token_carries_the_contact()
{
	$plain = pg_eap_token('old@example.com', 'new@example.com', 1760000000, 'k1');
	$token = pg_eap_token(' OLD@Example.com', 'new@example.com', 1760000000, 'k1', 12);
	$mac = substr($token, 3);

	pg_assert_same(1, preg_match('/^12-[0-9a-f]{40}$/', $token), 'the contact in front');
	pg_assert_same(12, pg_email_preferences_signature_contact($token), 'read as the preferences link reads it');
	pg_assert_same($plain, pg_eap_token('old@example.com', 'new@example.com', 1760000000, 'k1', 0), 'contact 0 is none');
	pg_assert_false($mac === substr(pg_eap_token('old@example.com', 'new@example.com', 1760000000, 'k1', 13), 3), 'another contact');
	pg_assert_false($mac === substr($plain, 0, 40), 'not cut out of the one without a contact');
	pg_assert_false($mac === substr(hash_hmac('sha256', "Contact:12\nold@example.com", 'k1'), 0, 40), 'not the preferences link\'s');

	$link = pg_eap_parse(array('o' => 'old@example.com', 'n' => 'new@example.com', 't' => '1760000000', 's' => $token));
	pg_assert_same($token, $link['s'] ?? null, 'parsed');
	pg_assert_same('confirm', pg_eap_link_state($link, $token, 1760000000, 12, false), 'valid');

	foreach (array('13-' . $mac, '012-' . $mac, '0-' . $mac, $mac, $token . "\n", '12-' . $plain) as $forged) {
		$link = pg_eap_parse(array('o' => 'old@example.com', 'n' => 'new@example.com', 't' => '1760000000', 's' => $forged));
		$expected = is_array($link) ? pg_eap_link_token($link, 'k1') : '';
		pg_assert_same('invalid', pg_eap_link_state($link, $expected, 1760000000, 12, false), 'forged ' . trim($forged));
	}
}

// No token without every part, and none for an address that does not change.
function test_email_address_proof_token_needs_every_part()
{
	pg_assert_same('', pg_eap_token('old@example.com', 'new@example.com', 1760000000, ''), 'no key');
	pg_assert_same('', pg_eap_token('', 'new@example.com', 1760000000, 'k1'), 'no old address');
	pg_assert_same('', pg_eap_token('old@example.com', 'not an address', 1760000000, 'k1'), 'no new address');
	pg_assert_same('', pg_eap_token('old@example.com', 'new@example.com', 0, 'k1'), 'no time');
	pg_assert_same('', pg_eap_token('old@example.com', 'OLD@example.com', 1760000000, 'k1'), 'the same address');
}

// Seven days.
function test_email_address_proof_ttl()
{
	pg_assert_same(604800, pg_eap_ttl());
}

// The query a link carries, read back by the parser.
function test_email_address_proof_query_round_trip()
{
	$sig = str_repeat('b2', 32);
	$query = pg_eap_query('old+tag@example.com', 'New@example.com', 1760000000, $sig);

	pg_assert_same('o=old%2Btag%40example.com&n=New%40example.com&t=1760000000&s=' . $sig, $query, 'query');
	pg_assert_same('o=old%2Btag%40example.com&amp;n=New%40example.com&amp;t=1760000000&amp;s=' . $sig, pg_eap_query('old+tag@example.com', 'New@example.com', 1760000000, $sig, '&amp;'), 'for HTML');

	parse_str($query, $values);

	pg_assert_same(array('o' => 'old+tag@example.com', 'n' => 'New@example.com', 't' => 1760000000, 's' => $sig), pg_eap_parse($values), 'parsed back');
}

// Anything but two addresses, a plain time and 64 hex characters is no link.
function test_email_address_proof_parse_refuses()
{
	$good = array('o' => 'old@example.com', 'n' => 'new@example.com', 't' => '1760000000', 's' => str_repeat('c3', 32));

	pg_assert_true(is_array(pg_eap_parse($good)), 'good');
	pg_assert_same(null, pg_eap_parse('o=x'), 'not an array');

	foreach (array(
		'no old'          => array('o' => ''),
		'old not address' => array('o' => 'old example.com'),
		'old an array'    => array('o' => array('old@example.com')),
		'no new'          => array('n' => null),
		'new not address' => array('n' => 'new<@example.com'),
		'time with sign'  => array('t' => '+1760000000'),
		'time zero'       => array('t' => '0'),
		'time letters'    => array('t' => '17600x0000'),
		'short signature' => array('s' => str_repeat('c3', 31)),
		'upper signature' => array('s' => str_repeat('C3', 32)),
		'same addresses'  => array('n' => 'OLD@example.com'),
	) as $label => $change) {
		pg_assert_same(null, pg_eap_parse(array_merge($good, $change)), $label);
	}
}

// What a link can do now: good, changed, run out, another purpose's token.
function test_email_address_proof_link_state()
{
	$now = 1760000000;
	$t = $now - 3600;
	$sig = pg_eap_token('old@example.com', 'new@example.com', $t, 'k1');
	$link = pg_eap_parse(array('o' => 'old@example.com', 'n' => 'new@example.com', 't' => (string) $t, 's' => $sig));
	$expected = pg_eap_token($link['o'], $link['n'], $link['t'], 'k1');

	pg_assert_same('confirm', pg_eap_link_state($link, $expected, $now, 2, false), 'a good link');
	pg_assert_same('confirm', pg_eap_link_state($link, $expected, $t + pg_eap_ttl(), 1, false), 'the last second');
	pg_assert_same('done', pg_eap_link_state($link, $expected, $now, 0, true, true), 'this change was made');
	pg_assert_same('done', pg_eap_link_state($link, $expected, $t + pg_eap_ttl() + 1, 0, true, true), 'done before run out');

	// Every other link is invalid, without telling the page why.
	pg_assert_same('invalid', pg_eap_link_state($link, $expected, $now, 1, true), 'the new address has a contact');
	pg_assert_same('invalid', pg_eap_link_state($link, $expected, $t + pg_eap_ttl() + 1, 1, false), 'run out');
	pg_assert_same('invalid', pg_eap_link_state($link, $expected, $now, 0, false), 'the contact left the old address');
	pg_assert_same('invalid', pg_eap_link_state($link, $expected, $now, 0, true), 'it left, and the new address has a contact');

	// A changed address: the link's values no longer match the signature.
	$changed = array('n' => 'evil@example.com') + $link;
	pg_assert_same('invalid', pg_eap_link_state($changed, pg_eap_token($changed['o'], $changed['n'], $changed['t'], 'k1'), $now, 1, false), 'a changed new address');

	// Another purpose's token under the same key: the double opt-in link and
	// the preferences link are not this link.
	foreach (array(
		'double opt-in' => pg_fs_token(5, 7, 'new@example.com', $t, 'k1'),
		'preferences'   => hash_hmac('sha256', 'new@example.com', 'k1'),
		'no purpose'    => hash_hmac('sha256', $t . "\nold@example.com\nnew@example.com", 'k1'),
	) as $label => $other) {
		pg_assert_same('invalid', pg_eap_link_state(array('s' => $other) + $link, $expected, $now, 1, false), $label);
	}

	pg_assert_same('invalid', pg_eap_link_state(null, $expected, $now, 1, false), 'not parsed');
	pg_assert_same('invalid', pg_eap_link_state($link, '', $now, 1, false), 'no key');
	pg_assert_same('invalid', pg_eap_link_state(array('t' => $now + 301) + $link, pg_eap_token('old@example.com', 'new@example.com', $now + 301, 'k1'), $now, 1, false), 'issued in the future');
}

// A proof is asked only for another address; a change of case is no change.
function test_email_address_proof_needed()
{
	pg_assert_true(pg_eap_needed('old@example.com', 'new@example.com'), 'another address');
	pg_assert_false(pg_eap_needed('old@example.com', 'old@example.com'), 'the same');
	pg_assert_false(pg_eap_needed('old@example.com', ' OLD@Example.com '), 'case and spaces');
}

// One mail a day to a new address, three a day from one old address.
function test_email_address_proof_mail_limits()
{
	$counts = array();
	$record = function ($subject, $scope, $window) use (&$counts) {
		$key = $scope . '|' . $subject;
		$counts[$key] = isset($counts[$key]) ? $counts[$key] + 1 : 1;
		pg_assert_same(86400, $window, 'a day');
		return $counts[$key];
	};

	pg_assert_true(pg_eap_mail_allowed('old@example.com', 'a@example.com', $record), 'first');
	pg_assert_false(pg_eap_mail_allowed('old@example.com', 'a@example.com', $record), 'second to the same new address');
	pg_assert_false(pg_eap_mail_allowed('other@example.com', 'A+x@example.com', $record), 'a tag of the same inbox, from another old address');
	pg_assert_true(pg_eap_mail_allowed('old@example.com', 'b@example.com', $record), 'third from the old address');
	pg_assert_false(pg_eap_mail_allowed('old@example.com', 'c@example.com', $record), 'fourth from the old address');
	pg_assert_same(4, $counts['epo|old@example.com'], 'every try counted on the old address');
	pg_assert_false(isset($counts['epn|c@example.com']), 'a refused old address does not count the new one');
}

// Whether this link's change was made: an audit line of a contact that holds
// the new address now, with the old address before and the new one after.
function test_email_address_proof_change_made_in_audit()
{
	$line = function ($before, $after) {
		return array(
			'before_json' => json_encode(array('email_address' => $before)),
			'after_json'  => json_encode(array('email_address' => $after)),
		);
	};

	pg_assert_true(pg_eap_change_made_in(array($line('old@example.com', 'new@example.com')), 'old@example.com', 'new@example.com'), 'the confirmation\'s line');
	pg_assert_true(pg_eap_change_made_in(array($line('x@example.com', 'y@example.com'), $line('Old@Example.com', 'NEW@example.com ')), ' old@example.com', 'new@example.com'), 'other case and spaces, among other lines');
	pg_assert_false(pg_eap_change_made_in(array(), 'old@example.com', 'new@example.com'), 'no line: another contact had the new address');
	pg_assert_false(pg_eap_change_made_in(array($line('other@example.com', 'new@example.com')), 'old@example.com', 'new@example.com'), 'moved from another address');
	pg_assert_false(pg_eap_change_made_in(array($line('old@example.com', 'third@example.com')), 'old@example.com', 'new@example.com'), 'moved to another address');
	pg_assert_false(pg_eap_change_made_in(array(array('before_json' => '{"first_name":"A"}', 'after_json' => '{"first_name":"B"}')), 'old@example.com', 'new@example.com'), 'another field');
	pg_assert_false(pg_eap_change_made_in(array(array('before_json' => null, 'after_json' => 'not json'), 'junk'), 'old@example.com', 'new@example.com'), 'unreadable lines');
}

// The page has one sentence for a link that cannot be used.
function test_email_address_proof_page_has_one_sentence_for_an_invalid_link()
{
	$page = (string) file_get_contents(PG_FUNCTIONS_DIR . '/confirm_email_address.php');

	pg_assert_same(array("'confirm'", "'confirmed'", "'done'", "'failed'"), preg_match_all("/case ('\\w+'):/", $page, $cases) ? $cases[1] : array(), 'the states with a sentence of their own');
	pg_assert_contains("in_array(\$pg_eap_state, array('confirmed', 'done'), true)", $page, 'no preferences link beside an invalid one');
	pg_assert_contains('pg_eap_link_contact($pg_eap_link)', $page, 'asks for the contact');
}

// The save signs the link for the contact whose preferences the link opened.
function test_email_address_proof_request_names_the_contact()
{
	$save = preg_replace('/\s+/', ' ', (string) file_get_contents(PG_FUNCTIONS_DIR . '/email_preferences.php'));

	pg_assert_true(strpos($save, "pg_eap_request(\$current_email_address, trim((string) \$liveform->get_field_value('email_address')), (int) \$contact_id);") !== false, 'the contact is handed on');
}

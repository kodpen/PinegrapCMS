<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Bug hunt tests for a mailbox's incoming mail rules
 * (includes/workspace/mail_rules.php). No database.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_parse.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

function workspace_mail_rules_hunt_rule($field, $value)
{
	return ws_mail_rule_clean(array('id' => 'ab12cd34', 'field' => $field, 'value' => $value, 'action' => 'close'));
}

// A Turkish keyboard with Caps Lock types "İ" for "i": mb_strtolower('İ')
// gives "i" + U+0307, so "İNFO@SHOP.TEST" was kept as "i̇nfo@shop.test"
// and never fitted the sender info@shop.test.
function test_workspace_mail_rules_hunt_address_dotted_capital_i()
{
	$rule = workspace_mail_rules_hunt_rule('address', 'İNFO@SHOP.TEST');
	pg_assert_same('info@shop.test', $rule['value']);
	pg_assert_same('ab12cd34', ws_mail_rule_match(array($rule), 'info@shop.test', '')['id'] ?? '');

	$rule = workspace_mail_rules_hunt_rule('domain', 'ŞİRKET.COM.TR');
	pg_assert_same('şirket.com.tr', $rule['value']);
	pg_assert_same('ab12cd34', ws_mail_rule_match(array($rule), 'ali@mail.şirket.com.tr', '')['id'] ?? '');

	// The sender's own capital İ is folded too (the ingest lowers bytes only).
	$rule = workspace_mail_rules_hunt_rule('domain', 'şirket.com.tr');
	pg_assert_same('ab12cd34', ws_mail_rule_match(array($rule), 'ali@ŞİRKET.COM.TR', '')['id'] ?? '');

	// Same condition twice is refused whichever way it was typed.
	pg_assert_true(ws_mail_rule_taken(array(workspace_mail_rules_hunt_rule('address', 'info@shop.test')),
		ws_mail_rule_input(array('box_id' => 3, 'field' => 'address', 'value' => 'İNFO@SHOP.TEST', 'action' => 'close'), array())['rule']));
}

// A subject with a no-break space (or another Unicode space) between the
// words did not fit the words typed with a plain space.
function test_workspace_mail_rules_hunt_subject_unicode_spaces()
{
	$rule = workspace_mail_rules_hunt_rule('subject', 'iade talebi');
	pg_assert_same('ab12cd34', ws_mail_rule_match(array($rule), 'a@b.test', "Re: İADE\u{00A0}TALEBİ #12")['id'] ?? '');
	pg_assert_same('ab12cd34', ws_mail_rule_match(array($rule), 'a@b.test', "Fwd: iade\u{2009}\u{2009}talebi")['id'] ?? '');
	pg_assert_same('iade talebi', workspace_mail_rules_hunt_rule('subject', "iade\u{00A0}talebi")['value']);
	pg_assert_same(null, workspace_mail_rules_hunt_rule('subject', "\u{00A0}\u{3000}"));
}

// A pasted link ("https://shop.test/") or a domain with a path was kept as
// a domain rule, drawn as "@https://shop.test/" and never fitted a sender.
function test_workspace_mail_rules_hunt_domain_not_a_host_refused()
{
	foreach (array('https://shop.test', 'shop.test/', 'shop.test:25', 'shop.test?x', 'shop.test#a', 'sh!op.test', "shop.test\u{00A0}") as $typed) {
		pg_assert_same('', ws_mail_rule_value('domain', $typed), $typed);
	}

	pg_assert_same('', ws_mail_rule_value('address', 'ali@shop.test/'));
	pg_assert_same('mail.shop-1.test', workspace_mail_rules_hunt_rule('domain', '@Mail.Shop-1.TEST.')['value']);
	pg_assert_same('müşteri.com.tr', workspace_mail_rules_hunt_rule('domain', 'MÜŞTERİ.com.tr')['value']);
	pg_assert_same("o'brien+x@shop.test", workspace_mail_rules_hunt_rule('address', "O'Brien+x@shop.test")['value']);
}

// An international domain arrives either way: as typed (müşteri.com) or in
// its ASCII form (xn--mteri-kva70e.com). A rule typed one way did not fit a
// sender written the other.
function test_workspace_mail_rules_hunt_idn_either_spelling()
{
	if (!function_exists('idn_to_utf8')) {
		return;
	}

	$rule = workspace_mail_rules_hunt_rule('domain', 'müşteri.com');
	pg_assert_same('ab12cd34', ws_mail_rule_match(array($rule), 'ali@xn--mteri-kva70e.com', '')['id'] ?? '');
	pg_assert_same('ab12cd34', ws_mail_rule_match(array($rule), 'ali@destek.XN--MTERI-KVA70E.com', '')['id'] ?? '');

	$rule = workspace_mail_rules_hunt_rule('domain', 'xn--mteri-kva70e.com');
	pg_assert_same('müşteri.com', $rule['value']);
	pg_assert_same('ab12cd34', ws_mail_rule_match(array($rule), 'ali@müşteri.com', '')['id'] ?? '');

	$rule = workspace_mail_rules_hunt_rule('address', 'ali@xn--mteri-kva70e.com');
	pg_assert_same('ab12cd34', ws_mail_rule_match(array($rule), 'ALI@MÜŞTERİ.COM', '')['id'] ?? '');

	// A label that is not valid punycode stays as it is.
	pg_assert_same('xn--zz.test', workspace_mail_rules_hunt_rule('domain', 'xn--zz.test')['value']);
}

// A valid international domain whose letters fall outside letters, marks
// and digits: a Persian label with ZERO WIDTH NON-JOINER, a symbol label.
// Both were refused in either spelling once the host check read them back.
function test_workspace_mail_rules_hunt_idn_zwnj_and_symbol_labels()
{
	pg_assert_true(ws_mail_rule_value('domain', 'xn--mgbn2ecje63gr19l.ir') !== '', 'a ZWNJ domain in its ASCII form');
	pg_assert_true(ws_mail_rule_value('address', 'a@xn--i-7iq.com') !== '', 'a symbol label in its ASCII form');

	if (function_exists('idn_to_utf8') && defined('INTL_IDNA_VARIANT_UTS46')) {
		$letters = idn_to_utf8('xn--mgbn2ecje63gr19l', 0, INTL_IDNA_VARIANT_UTS46) . '.ir';
		pg_assert_contains("\u{200C}", $letters, 'the label holds a ZWNJ');
		pg_assert_same($letters, ws_mail_rule_value('domain', $letters), 'the ZWNJ domain typed in letters');
		pg_assert_same($letters, ws_mail_rule_value('domain', 'xn--mgbn2ecje63gr19l.ir'), 'read back to its letters');
		pg_assert_same('ab12cd34', ws_mail_rule_match(array(workspace_mail_rules_hunt_rule('domain', $letters)), 'ali@xn--mgbn2ecje63gr19l.ir', '')['id'] ?? '');
		pg_assert_same("a@i\u{2764}.com", ws_mail_rule_value('address', 'a@xn--i-7iq.com'));
		// A lone ZWNJ between Latin letters is not valid IDNA (CONTEXTJ).
		pg_assert_same('', ws_mail_rule_value('domain', "a\u{200C}b.test"));
	}

	foreach (array('https://shop.test/', 'shop.test/', 'shop.test:25') as $typed) {
		pg_assert_same('', ws_mail_rule_value('domain', $typed), $typed);
	}
}

// A kept rule is cleaned again on every read: a stricter host check must
// not make it vanish from the card and from the next write.
function test_workspace_mail_rules_hunt_kept_rule_survives_clean()
{
	pg_assert_true(workspace_mail_rules_hunt_rule('domain', 'xn--mgbn2ecje63gr19l.ir') !== null, 'a kept ZWNJ domain');
	pg_assert_true(workspace_mail_rules_hunt_rule('address', 'a@xn--i-7iq.com') !== null, 'a kept symbol label');
	pg_assert_same('xn--zz.test', workspace_mail_rules_hunt_rule('domain', 'xn--zz.test')['value']);

	// A value Add rule refuses now but that was kept before stays as it was.
	pg_assert_same('shop.test:25', workspace_mail_rules_hunt_rule('domain', 'shop.test:25')['value'] ?? '');
	pg_assert_same(null, workspace_mail_rules_hunt_rule('domain', 'shop'), 'still no domain at all');
}

function test_workspace_mail_rules_hunt_same_when_read_count_once()
{
	$kept = array(
		array('id' => 'aaaaaaa1', 'field' => 'address', 'value' => "\u{0130}NFO@SHOP.TEST", 'action' => 'close', 'user_id' => 0),
		array('id' => 'aaaaaaa2', 'field' => 'address', 'value' => 'info@shop.test', 'action' => 'assign', 'user_id' => 7),
		array('id' => 'aaaaaaa3', 'field' => 'subject', 'value' => 'IŞIK', 'action' => 'close', 'user_id' => 0),
		array('id' => 'aaaaaaa4', 'field' => 'subject', 'value' => 'ışık', 'action' => 'close', 'user_id' => 0),
		array('id' => 'aaaaaaa5', 'field' => 'domain', 'value' => 'shop.test', 'action' => 'close', 'user_id' => 0),
	);
	$rules = ws_mail_rules_read($kept);
	pg_assert_same(array('aaaaaaa1', 'aaaaaaa3', 'aaaaaaa5'), array_column($rules, 'id'), 'the earlier of two rules the same when read stays; the later is not listed');
	pg_assert_same('close', $rules[0]['action'], 'the first keeps its own action');

	$many = array($kept[0], $kept[1]);

	for ($i = 0; $i < WS_MAIL_RULES_MAX; $i++) {
		$many[] = array('id' => sprintf('b%07x', $i), 'field' => 'domain', 'value' => 'd' . $i . '.test', 'action' => 'close', 'user_id' => 0);
	}

	pg_assert_same(WS_MAIL_RULES_MAX, count(ws_mail_rules_read($many)), 'a merged rule does not count against the limit');
	pg_assert_same('b0000012', ws_mail_rules_read($many)[WS_MAIL_RULES_MAX - 1]['id'], 'so one more distinct rule is listed');
}

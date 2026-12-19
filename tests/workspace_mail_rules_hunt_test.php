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
		pg_assert_same(null, workspace_mail_rules_hunt_rule('domain', $typed), $typed);
	}

	pg_assert_same(null, workspace_mail_rules_hunt_rule('address', 'ali@shop.test/'));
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

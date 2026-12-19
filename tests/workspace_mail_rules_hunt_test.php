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

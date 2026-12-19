<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the faults a bug hunt found in a flow's e-mail box sent as a
 * campaign (includes/workspace/flow_mail_campaign.php): a page body's
 * addresses that are already whole (protocol-relative, tel:, data:, cid:),
 * the commercial footer a plain text body could lose, and an e-mail to a
 * contact group filling its {{values}} and the run's start ^^fields^^
 * before the campaign is made.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/templates.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flows.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_runs.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/steps.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/scheduled.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_mail_person.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_mail_campaign.php');

// An address that names its own scheme or host is left whole; a relative
// one still gets the site.
function test_workspace_flow_mail_campaign_hunt_absolute_links()
{
	$page = '<html><head></head><body>'
		. '<a href="//cdn.example/x">a</a><a href="tel:+905551112233">t</a><a href="sms:123">s</a>'
		. '<img src="data:image/png;base64,AAA"><img src="//cdn.example/i.png"><img src="cid:logo">'
		. '<div style="background-image: url(//cdn.example/b.png)"></div><td background="data:image/gif;base64,R0">'
		. '<td style="background-image:url(\'//cdn.example/q.png\')"></td><td style=\'background-image:url("https://cdn.example/r.png")\'></td>'
		. '<a href="HTTPS://other.example/u">u</a><a href="/shop">shop</a><img src="files/a.png">'
		. '</body></html>';
	$out = pg_mail_page_absolute_links($page, 'https://example.com');

	pg_assert_true(strpos($out, 'href="//cdn.example/x"') !== false, 'a protocol-relative link');
	pg_assert_true(strpos($out, 'href="tel:+905551112233"') !== false, 'a phone link');
	pg_assert_true(strpos($out, 'href="sms:123"') !== false, 'an SMS link');
	pg_assert_true(strpos($out, 'src="data:image/png;base64,AAA"') !== false, 'an inline picture');
	pg_assert_true(strpos($out, 'src="//cdn.example/i.png"') !== false, 'a protocol-relative picture');
	pg_assert_true(strpos($out, 'src="cid:logo"') !== false, 'an attached picture');
	pg_assert_true(strpos($out, 'url(//cdn.example/b.png)') !== false, 'a protocol-relative background');
	pg_assert_true(strpos($out, 'background="data:image/gif;base64,R0"') !== false, 'an inline background');
	pg_assert_true(strpos($out, 'url(\'//cdn.example/q.png\')') !== false, 'a quoted protocol-relative background');
	pg_assert_true(strpos($out, 'url("https://cdn.example/r.png")') !== false, 'a quoted whole background');
	pg_assert_true(strpos($out, 'href="HTTPS://other.example/u"') !== false, 'a whole address in capitals');
	pg_assert_true(strpos($out, 'href="https://example.com/shop"') !== false, 'a relative link still gets the site');
	pg_assert_true(strpos($out, 'src="https://example.com/files/a.png"') !== false, 'a relative picture still gets the site');
	pg_assert_same(0, substr_count($out, 'example.com//'), 'no doubled slash');
}

// Only a page body (HTML) carries the footer waiting for the address; a
// plain text body that holds the placeholder's text still gets its footer.
function test_workspace_flow_mail_campaign_hunt_footer_waiting()
{
	$placeholder = ws_flow_mail_preferences_placeholder();

	pg_assert_true(ws_flow_mail_footer_waiting('<p>x</p><a href="/p?id=' . $placeholder . '">p</a>', 'html'), 'a page body');
	pg_assert_true(!ws_flow_mail_footer_waiting('A visitor wrote ' . $placeholder, 'plain_text'), 'plain text never');
	pg_assert_true(!ws_flow_mail_footer_waiting('<p>x</p>', 'html'), 'a page without it');
}

// The run's start values fill a group e-mail's ^^fields^^ once for all; the
// recipient's own ^^name^^ and the rest, and their [[...||...]] blocks, are
// left for the campaign to fill per contact.
function test_workspace_flow_mail_campaign_hunt_group_start_fields()
{
	$texts = ws_flow_mail_group_texts('Code ^^coupon^^ for ^^first_name^^',
		"Hello[[ ^^first_name^^||]],\n\nuse ^^coupon^^ by ^^until^^. ^^unknown^^",
		array('coupon' => 'SPRING<b>', 'until' => 'Friday', 'items' => array(1)));

	pg_assert_same('Code SPRING<b> for ^^first_name^^', $texts['subject']);
	pg_assert_same("Hello[[ ^^first_name^^||]],\n\nuse SPRING<b> by Friday. ^^unknown^^", $texts['body'], 'plain here, escaped when the card is drawn');
	pg_assert_true(strpos(ws_flow_mail_digest_html('S', $texts['body'], array()), 'SPRING&lt;b&gt;') !== false, 'a value is text in the card');

	$none = ws_flow_mail_group_texts('Hi ^^name^^', 'Hi ^^name^^', array());

	pg_assert_same(array('subject' => 'Hi ^^name^^', 'body' => 'Hi ^^name^^'), $none, 'no start value: the contact\'s fields wait');
	$named = ws_flow_mail_group_texts('Hi ^^name^^ ^^first_name^^ ^^last_name^^, ^^code^^', 'Hi[[ ^^first_name^^||]][[ ^^name^^||]]',
		array('name' => 'Blue Shirt', 'first_name' => 'A', 'last_name' => 'B', 'code' => 'X1'));

	pg_assert_same('Hi ^^name^^ ^^first_name^^ ^^last_name^^, X1', $named['subject'], 'a start value named as a contact\'s field never takes each recipient\'s own name');
	pg_assert_same('Hi[[ ^^first_name^^||]][[ ^^name^^||]]', $named['body'], 'nor their blocks');
}

// The start fields are the ones ws_flow_mail_fields() gives before the
// contact's.
function test_workspace_flow_mail_campaign_hunt_start_fields()
{
	pg_assert_same(array(array('name' => 'a', 'data' => '1', 'type' => '')), ws_flow_mail_start_fields(array('a' => 1, 'b c' => 2, 'l' => array())));
	pg_assert_same(4, count(ws_flow_mail_fields(array('a' => 1), null)), 'one start value and three of the contact');
}

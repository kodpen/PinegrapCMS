<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the notice of a shared channel (assets/js/workspace.js): while a
 * link is open the share bar is a full row that stands out; once none is,
 * the row goes and a small button with an exclamation mark in the channel's
 * head opens the same Manage.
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

// The body of a method of the screen object in workspace.js, by its name
// and its parameter list.
function workspace_share_notice_method($name, $params)
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');
	preg_match('/\n        ' . preg_quote($name, '/') . ': function \(' . preg_quote($params, '/') . '\) \{\n(.*?)\n        \},\n/s', $js, $match);

	return $match[1] ?? '';
}

function test_the_open_link_is_a_chip_only_while_it_is_open()
{
	$state = workspace_share_notice_method('barState', '');

	pg_assert_contains('shared: channel.guest ? 0 : openShares(channel).length,', $state, 'only an open link counts, and never in a guest\'s room');

	$part = workspace_share_notice_method('barSharedPart', '');

	pg_assert_contains('self.shareSentence()', $part, 'the panel says who reads');
	pg_assert_contains("channel.shares.can_host ? ['manage'", $part, 'Manage only for who may manage the links');
	pg_assert_contains('guest.online', $part, 'and who of them is here now');
}

function test_with_no_link_open_the_head_carries_the_button()
{
	$button = workspace_share_notice_method('shareHeadButton', 'channel');

	pg_assert_contains("info.guests.some(function (guest) { return guest.open; })", $button, 'only when no link is open');
	pg_assert_contains("'bi-exclamation-circle', t('share_bar_closed')", $button, 'an exclamation mark named by the closed sentence');
	pg_assert_contains('self.shareManage(channel)', $button, 'it opens the same Manage');

	$draw = workspace_share_notice_method('drawCenter', '');
	pg_assert_contains('self.shareHeadButton(channel)', $draw, 'the head draws it');
}

function test_a_change_while_open_redraws_both()
{
	$notice = workspace_share_notice_method('drawShareNotice', '');

	pg_assert_contains("querySelectorAll('.ws-head-share')", $notice, 'the old button goes first');
	pg_assert_contains('this.drawBar()', $notice, 'the chip as it now stands');
	pg_assert_contains('this.barSay.textContent', $notice, 'a link opened meanwhile is said to a screen reader');
	pg_assert_contains('this.shareHeadButton(channel)', $notice, 'the button as it now stands');
}

function test_the_head_button_has_its_look()
{
	$css = (string) pg_test_css_bundle_text('assets/css/backend.min.css');

	pg_assert_contains('.ws-head-share {', $css, 'the head button its colour');
}

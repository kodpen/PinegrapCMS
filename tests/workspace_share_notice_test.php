<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the notice of a shared channel (assets/js/workspace.js): while a
 * link is open the channel bar carries an amber chip; once none is, the chip
 * goes and a small button with an exclamation mark in the channel's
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

function test_an_open_link_is_a_chip_of_the_bar_with_its_part()
{
	$facts = workspace_share_notice_method('barFacts', '');
	$part = workspace_share_notice_method('barShared', 'facts');

	pg_assert_contains('shares: openShares(channel),', $facts, 'the open links only, on every tab');
	pg_assert_contains("self.barSentence('shared', facts)", $part, 'the sentence names who reads along');
	pg_assert_contains('if (facts.host) {', $part, 'Manage only for who may manage the links');
	pg_assert_contains('self.shareManage(channel);', $part, 'it opens the links');
	pg_assert_contains("t('guest_online')", $part, 'and who of them is here now');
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
	pg_assert_contains('this.drawBar();', $notice, 'the chip as it now stands');
	pg_assert_contains('this.shareHeadButton(channel)', $notice, 'the button as it now stands');
}

function test_the_chip_and_the_button_have_their_look()
{
	$css = (string) pg_test_css_bundle_text('assets/css/backend.min.css');

	pg_assert_contains('.ws-chbar-chip.ws-chbar-amber {', $css, 'the chip its amber');
	pg_assert_contains('.ws-head-share {', $css, 'the head button its colour');
	pg_assert_false(strpos($css, '.ws-share-bar') !== false, 'the row is gone');
}

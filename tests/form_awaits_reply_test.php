<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for "Waits for a reply" (includes/fn/form_reply.php): the rule that
 * says whether a form waits (a content form never; custom_form_pages.
 * awaits_reply 1 and 0 as stored; 2 by a text area field), what the switch
 * stores at a save, and the rule in SQL inside the Not answered condition
 * (pg_submitted_form_list_unanswered_sql()) that every unanswered count
 * reads.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_reply.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list.php');

// The stored value: 1, 0, else not chosen.
function test_form_awaits_reply_stored()
{
	pg_assert_same(1, pg_form_awaits_reply_stored('1'), 'waits');
	pg_assert_same(0, pg_form_awaits_reply_stored('0'), 'does not wait');
	pg_assert_same(2, pg_form_awaits_reply_stored('2'), 'not chosen');
	pg_assert_same(2, pg_form_awaits_reply_stored(null), 'no row or no column');
	pg_assert_same(2, pg_form_awaits_reply_stored(''), 'empty');
	pg_assert_same(2, pg_form_awaits_reply_stored('7'), 'an unknown value');
	pg_assert_same(1, pg_form_awaits_reply_stored(true), 'true');
	pg_assert_same(0, pg_form_awaits_reply_stored(0), 'an integer 0');
}

// A contact form (a text area) waits, a sign-up form (none) does not, each
// until it is switched the other way; a content form never waits.
function test_form_awaits_reply_rule()
{
	pg_assert_same(true, pg_form_awaits_reply('2', true, false), 'a contact form not chosen waits');
	pg_assert_same(false, pg_form_awaits_reply('2', false, false), 'a sign-up form not chosen does not wait');
	pg_assert_same(false, pg_form_awaits_reply('0', true, false), 'a contact form switched off');
	pg_assert_same(true, pg_form_awaits_reply('1', false, false), 'a sign-up form switched on');
	pg_assert_same(false, pg_form_awaits_reply('1', true, true), 'a content form switched on still does not wait');
	pg_assert_same(false, pg_form_awaits_reply('2', true, true), 'a content form with a text area');
	pg_assert_same(true, pg_form_awaits_reply(null, true, false), 'before the upgrade the fields decide');
}

// The switch stores the rule's answer as not chosen, anything else as a
// choice.
function test_form_awaits_reply_choice()
{
	pg_assert_same(2, pg_form_awaits_reply_choice('2', true, true), 'a contact form saved on stays not chosen');
	pg_assert_same(2, pg_form_awaits_reply_choice('2', false, false), 'a sign-up form saved off stays not chosen');
	pg_assert_same(0, pg_form_awaits_reply_choice('2', false, true), 'a contact form switched off');
	pg_assert_same(1, pg_form_awaits_reply_choice('2', true, false), 'a sign-up form switched on');
	pg_assert_same(1, pg_form_awaits_reply_choice('1', true, true), 'a choice is kept even where the rule agrees');
	pg_assert_same(0, pg_form_awaits_reply_choice('1', false, true), 'switched back off');
	pg_assert_same(1, pg_form_awaits_reply_choice('0', true, false), 'switched back on');
}

// The rule in SQL: the stored choice once the column is there, else a text
// area field.
function test_form_awaits_reply_sql()
{
	$sql = pg_form_awaits_reply_sql('forms', array('awaits_reply' => true));

	pg_assert_contains('(NOT (EXISTS (SELECT 1 FROM custom_form_pages AS reply_form WHERE (reply_form.page_id = forms.page_id) AND (reply_form.awaits_reply = 0))))', $sql, 'a form switched off does not wait');
	pg_assert_contains('(reply_form.awaits_reply = 1)', $sql, 'a form switched on waits');
	pg_assert_contains("(reply_field.type = 'text area')", $sql, 'not chosen: a text area waits');
	pg_assert_contains('(reply_field.page_id = forms.page_id)', $sql, 'the fields of the row\'s form');

	$before = pg_form_awaits_reply_sql('forms', array());

	pg_assert_same("(EXISTS (SELECT 1 FROM form_fields AS reply_field WHERE (reply_field.page_id = forms.page_id) AND (reply_field.type = 'text area')))", $before, 'before the upgrade only the fields decide');
	pg_assert_contains('(reply_field.page_id = f.page_id)', pg_form_awaits_reply_sql('f', array()), 'alias');
	pg_assert_contains('(reply_field.page_id = forms.page_id)', pg_form_awaits_reply_sql('forms; DROP', array()), 'an unsafe alias falls back');
}

// Not answered keeps its rule and adds the forms that wait.
function test_form_awaits_reply_unanswered_sql()
{
	$context = array('blog_page_id' => 7, 'collections' => true, 'awaits_reply' => true);
	$sql = pg_submitted_form_list_unanswered_sql($context);

	pg_assert_contains("(forms.complete = '1')", $sql, 'sent whole');
	pg_assert_contains('(NOT ' . pg_form_answered_sql('forms') . ')', $sql, 'not answered');
	pg_assert_contains('(NOT ' . pg_form_content_sql('forms', $context) . ')', $sql, 'not a content form');
	pg_assert_contains(pg_form_awaits_reply_sql('forms', $context), $sql, 'a form that waits');
	pg_assert_contains(pg_form_awaits_reply_sql('forms', array()), pg_submitted_form_list_unanswered_sql(array('blog_page_id' => 0, 'collections' => false, 'awaits_reply' => false)), 'before the upgrade');
}

// A kept Not answered or Last 24 hours is not applied to a list of forms
// none of which waits.
function test_form_awaits_reply_conditions_none_waits()
{
	$state = array('answered' => 'no', 'recent' => '1');
	$context = array('blog_page_id' => 0, 'collections' => false, 'awaits_reply' => true);

	pg_assert_same(array(), pg_submitted_form_list_reply_conditions($state, true, 1000000, $context), 'none waits');
	pg_assert_same(2, count(pg_submitted_form_list_reply_conditions($state, false, 1000000, $context)), 'some wait');
	pg_assert_same(false, pg_submitted_form_list_none_waits(array('custom_form' => '[All]')), 'every form');
}

<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the content form rule (includes/fn/form_reply.php): the blog
 * form and every collection hold published records, which wait for no
 * reply, so the Not answered condition of Submitted Forms
 * (pg_submitted_form_list_unanswered_sql()) and every count built on it
 * leave them out; a contact form waits as before.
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

// The rule: the blog form, a form with the collection flag; never a
// contact form or a missing page.
function test_form_content_rule()
{
	pg_assert_same(true, pg_form_is_content(7, 0, 7), 'the blog form');
	pg_assert_same(true, pg_form_is_content('9', '1', 7), 'a collection');
	pg_assert_same(false, pg_form_is_content(12, 0, 7), 'a contact form');
	pg_assert_same(false, pg_form_is_content(12, null, 0), 'no blog, before the collections upgrade');
	pg_assert_same(false, pg_form_is_content(0, 0, 0), 'no page is never the blog of a site without one');
	pg_assert_same(true, pg_form_is_content(9, 1, 0), 'a collection on a site without a blog');
}

// The rule in SQL: the blog's page, the collection flag once it exists.
function test_form_content_sql()
{
	$both = pg_form_content_sql('forms', array('blog_page_id' => 7, 'collections' => true));

	pg_assert_contains('(forms.page_id = 7)', $both, 'the blog form');
	pg_assert_contains('content_form.page_id = forms.page_id', $both, 'the form of the row');
	pg_assert_contains('content_form.collection = 1', $both, 'a collection');

	pg_assert_same('((forms.page_id = 7))', pg_form_content_sql('forms', array('blog_page_id' => 7, 'collections' => false)), 'before the collections upgrade');
	pg_assert_same('(0 = 1)', pg_form_content_sql('forms', array('blog_page_id' => 0, 'collections' => false)), 'no content form at all');
	pg_assert_contains('(f.page_id = 7)', pg_form_content_sql('f', array('blog_page_id' => 7)), 'alias');
	pg_assert_contains('(forms.page_id = 7)', pg_form_content_sql('forms; DROP', array('blog_page_id' => 7)), 'an unsafe alias falls back');
	pg_assert_contains('(forms.page_id = 7)', pg_form_content_sql('forms', array('blog_page_id' => '7 OR 1')), 'the id is a number');
}

// Not answered leaves content forms out and keeps the rest of its rule.
function test_form_content_unanswered_sql()
{
	$context = array('blog_page_id' => 7, 'collections' => true);
	$sql = pg_submitted_form_list_unanswered_sql($context);

	pg_assert_contains("(forms.complete = '1')", $sql, 'sent whole');
	pg_assert_contains('(NOT ' . pg_form_answered_sql('forms') . ')', $sql, 'not answered');
	pg_assert_contains('(NOT ' . pg_form_content_sql('forms', $context) . ')', $sql, 'not a content form');
	pg_assert_contains('(NOT (0 = 1))', pg_submitted_form_list_unanswered_sql(array('blog_page_id' => 0, 'collections' => false)), 'a site with neither waits as before');
}

// The forms the list is narrowed to, read from its session filters.
function test_form_content_narrowed_forms()
{
	pg_assert_same(null, pg_submitted_form_list_narrowed_forms(array('custom_form' => '[All]')), 'every form');
	pg_assert_same(null, pg_submitted_form_list_narrowed_forms(array()), 'nothing chosen');
	pg_assert_same(array('7'), pg_submitted_form_list_narrowed_forms(array('custom_form' => '7')), 'one form');
	pg_assert_same(array('7', '9'), pg_submitted_form_list_narrowed_forms(array('advanced_filters' => true, 'custom_form' => '12', 'custom_forms' => array('7', '9', '7'))), 'the checked forms');
	pg_assert_same(array(), pg_submitted_form_list_narrowed_forms(array('advanced_filters' => true)), 'none checked');
	pg_assert_same(false, pg_submitted_form_list_content_only(array('custom_form' => '[All]')), 'every form is not content only');
}

// The Not answered filter and its "Last 24 hours" chip go together: on a
// list narrowed to content forms neither is shown, so neither is applied,
// or the list would keep only the last day with no chip to take it off.
function test_form_content_reply_conditions_follow_the_shown_buttons()
{
	$context = array('blog_page_id' => 7, 'collections' => false);
	$state = array('answered' => 'no', 'recent' => '1');

	pg_assert_same(2, count(pg_submitted_form_list_reply_conditions($state, false, 1000000, $context)), 'both on a form that waits');
	pg_assert_same(array(), pg_submitted_form_list_reply_conditions($state, true, 1000000, $context), 'neither on content forms only');
	pg_assert_same(array(pg_submitted_form_list_recent_sql(1000000)), pg_submitted_form_list_reply_conditions(array('recent' => '1'), false, 1000000, $context), 'the chip alone');
	pg_assert_same(array(), pg_submitted_form_list_reply_conditions(array(), false, 1000000, $context), 'nothing chosen');
}

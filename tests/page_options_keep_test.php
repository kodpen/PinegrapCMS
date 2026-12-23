<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the page picker keeping the page a record already points at
 * (get_page_options() $keep_id, pg_page_option_status()): the menu item and
 * campaign profile edit screens pass their stored page, so a plain Save
 * keeps it even when its folder is archived.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function page_options_keep_test_source($relative)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $relative);
}

function test_page_option_status_keeps_the_stored_page()
{
	pg_assert_same('archived', pg_page_option_status(true, false, true, true), 'a kept page in an archived folder stays, marked archived');
	pg_assert_same('archived', pg_page_option_status(true, false, false, true), 'also when the bin is left out');
	pg_assert_same('bin', pg_page_option_status(true, true, false, true), 'a kept page in the bin keeps its bin mark');
	pg_assert_same('bin', pg_page_option_status(false, true, false, true), 'a kept page in a folder sent into the bin keeps its bin mark');
	pg_assert_same('show', pg_page_option_status(false, false, true, true), 'a kept page in a live folder is listed as it is');
}

function test_page_option_status_leaves_other_pages_out()
{
	pg_assert_same('skip', pg_page_option_status(true, false, true, false), 'another page in an archived folder is left out');
	pg_assert_same('skip', pg_page_option_status(true, true, true, false), 'another page in the bin is left out');
	pg_assert_same('skip', pg_page_option_status(false, true, false, false), 'a folder sent into the bin is left out when asked');
	pg_assert_same('show', pg_page_option_status(false, true, true, false), 'and listed when not');
	pg_assert_same('show', pg_page_option_status(false, false, false, false), 'a live page is listed');
}

function test_page_options_kept_page_passes_the_folder_filter()
{
	pg_assert_contains('if ($kept || (($access == \'edit\')', page_options_keep_test_source('includes/fn/content.php'), 'the kept page skips the role-3 folder filter');
}

function test_menu_item_edit_keeps_its_stored_page()
{
	$form = page_options_keep_test_source('includes/forms/menu_item_form.php');
	$edit = page_options_keep_test_source('edit_menu_item.php');
	// The page field shows the stored page however it is and posts it unchanged.
	pg_assert_contains("pg_picker_field('page', 'link_page_id', \$liveform->get_field_value('link_page_id'))", $form, 'the page field holds the stored page');
	pg_assert_false(strpos($form, 'get_page_options(') !== false, 'no list of every page');
	pg_assert_contains("\$liveform->assign_field_value('link_page_id', \$stored_item['link_page_id']);", $edit, 'edit fills it from the stored link');
	pg_assert_contains('window.pgPicker.clear(document.getElementById(\\\'link_page_id\\\'))', $form, 'a typed URL empties the page');
}

function test_campaign_profile_edit_keeps_its_stored_pages()
{
	$form = page_options_keep_test_source('includes/forms/email_campaign_profile_form.php');
	$edit = page_options_keep_test_source('edit_email_campaign_profile.php');
	// The page fields show the stored page however it is and post it unchanged.
	pg_assert_contains("pg_picker_field('page_form', 'custom_form_page_id', \$liveform->get_field_value('custom_form_page_id')", $form, 'the custom form field holds the stored page');
	pg_assert_contains("pg_picker_field('page_view', 'page_id', \$liveform->get_field_value('page_id')", $form, 'the body page field holds the stored page');
	pg_assert_false(strpos($form, 'get_page_options(') !== false, 'no list of every page');
	pg_assert_contains("'email_campaign_profile_id' => (\$email_campaign_profile['action'] == 'email_campaign_sent')", $edit, 'the stored follow-up profile is still kept');
	pg_assert_contains('pg_email_campaign_profile_form_cards($liveform, $user)', page_options_keep_test_source('add_email_campaign_profile.php'), 'add keeps nothing');
}

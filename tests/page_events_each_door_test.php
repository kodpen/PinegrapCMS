<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that a page made or changed by the designer's save, by an
 * assistant's proposal or by an approved change is announced as the panel's
 * form and the API announce theirs (page.created, page.updated), once each.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function page_events_each_door_test_source($file)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/' . $file);
}

// Every door reads from the save itself whether the page is new or changed.
function test_the_page_save_says_whether_the_page_is_new_or_changed()
{
	$source = page_events_each_door_test_source('fn/designer.php');

	pg_assert_contains("'page_name' => \$name, 'created' => \$page_created, 'changed' => \$changed", $source);
	// The save itself announces nothing: the API's routes, which call it,
	// announce on their own, and a bulk door tells of no page.
	pg_assert_false(strpos($source, "pg_announce('page."), 'the shared save leaves the event to its door');
}

function test_the_designer_announces_the_pages_it_made_or_changed()
{
	$source = page_events_each_door_test_source('designer_screen.php');
	$kept = strpos($source, "'created' => \$r['created']");
	$told = strpos($source, "pg_announce('page.updated'");

	pg_assert_true($kept !== false, 'the save keeps the event of each page');
	pg_assert_contains("if (\$r['changed']) {", substr($source, $kept - 200, 200), 'a page stored as sent is not told');
	pg_assert_contains("pg_announce('page.created'", $source);
	pg_assert_true($told > strpos($source, "foreach (\$cf_plan['again']"), 'told once the forms are stored');
}

function test_a_page_or_form_an_assistant_makes_is_announced()
{
	foreach (array('assist_page_new.php', 'assist_form_new.php') as $file) {
		pg_assert_same(1, substr_count(page_events_each_door_test_source('workspace/' . $file), "pg_announce('page.created'"), $file);
	}
}

function test_the_page_form_and_on_page_editing_announce_the_change()
{
	pg_assert_same(1, substr_count(page_events_each_door_test_source('../edit_page.php'), "pg_announce('page.updated'"));

	$source = page_events_each_door_test_source('../save_region_content.php');
	$at = strpos($source, "pg_announce('page.updated'");

	pg_assert_true($at !== false);
	pg_assert_contains("if (\$seo_page_markup_changed) {", substr($source, $at - 60, 60), 'words saved as they were are not told');
}

function test_an_approved_change_is_announced_when_it_changed_the_page()
{
	$source = page_events_each_door_test_source('fn/content_proposals.php');
	$at = strpos($source, "pg_announce('page.updated'");

	pg_assert_true($at !== false);
	pg_assert_contains("!empty(\$saved['changed'])", substr($source, $at - 120, 120));
}

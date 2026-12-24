<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what still names a contact by its old number after a merge: a
 * Workspace tag (ws_refs_resolve(), ws_refs_store(), ws_ref_source_write())
 * and a saved link to edit_contact.php. Each follows the contact that
 * stayed, and the right to see is asked for that contact.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

function test_contact_merged_tag_store()
{
	$tag = function ($type, $id) {
		return array('sigil' => '#', 'type' => $type, 'id' => $id);
	};
	$into = array(3 => 8);
	$got = ws_ref_tokens_stayed(array($tag('contact', 3), $tag('order', 3), $tag('contact', 5)), function ($ids) use ($into) {
		return array_intersect_key($into, array_flip($ids));
	});

	pg_assert_same(array(8, 3, 5), array_column($got, 'id'), 'the contact alone, an order of the same number stays');
	pg_assert_same(array(array('type' => 'order', 'id' => 3)), ws_ref_tokens_stayed(array(array('type' => 'order', 'id' => 3)), function () {
		pg_assert_true(false, 'nothing is read without a contact tag');
	}));

	$both = ws_ref_tokens_stayed(array($tag('contact', 3), $tag('contact', 8)), function () use ($into) {
		return $into;
	});
	pg_assert_same(array(8), array_column($both, 'id'), 'the old and the new number of one contact are one tag');
}

function test_contact_merged_tag_wiring()
{
	foreach (array('ws_refs_store', 'ws_ref_source_write') as $function) {
		pg_assert_contains('ws_ref_tokens_stayed(', pg_test_function_source($function), $function);
	}

	$source = pg_test_function_source('ws_refs_resolve');
	$stayed = strpos($source, 'ws_contacts_stayed($gone)');
	$right = strpos($source, 'ws_viewer_contacts_open($viewer, ');
	pg_assert_true(($stayed !== false) && ($right !== false) && ($stayed < $right), 'the contact that stayed is found before the right is asked');
}

// An old link goes on only when the person may open the contact that stayed.
function test_contact_merged_old_link()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_contact.php');
	$into = strpos($source, 'pg_contact_merged_into($id)');
	$right = strpos($source, 'validate_contact_access($user, $stayed_id)');
	$go = strpos($source, "header('Location: '", (int) $right);
	$gone = strpos($source, "output_error(lang('Record not found.')");

	pg_assert_true(($into !== false) && ($into < $right) && ($right < $go) && ($go < $gone), 'found, asked, sent on, else the answer of a missing contact');
}

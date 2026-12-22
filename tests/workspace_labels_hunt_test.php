<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for task labels (includes/workspace/labels.php, api_labels.php):
 * a label brought back from the archive meets the same name rule as one made
 * or renamed, and a label write the database refused is never answered as
 * saved.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/labels.php');

// The name rule of ws_label_names_same() over a list of names.
function test_workspace_labels_hunt_name_in_use()
{
	pg_assert_true(ws_label_name_in_use('iade', array('Urgent', 'İade')), 'İade is iade');
	pg_assert_true(ws_label_name_in_use('Işık', array('IŞIK')), 'IŞIK is Işık');
	pg_assert_true(ws_label_name_in_use('idea', array('IDEA')), 'IDEA is idea');
	pg_assert_false(ws_label_name_in_use('kir', array('kır', 'Kır')), 'kır and kir stay two names');
	pg_assert_false(ws_label_name_in_use('iade', array()), 'no other label');
	pg_assert_false(ws_label_name_in_use('iade', 'iade'), 'a list is needed');
}

// Bringing a label back compares names in PHP by the same rule, not with
// SQL LOWER(), which leaves İade and iade two names.
function test_workspace_labels_hunt_restore_uses_name_rule()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/labels.php');
	$start = strpos($source, 'function ws_label_archive(');
	$body = substr($source, $start, strpos($source, "\n}\n", $start) - $start);

	pg_assert_true(strpos($body, 'ws_label_name_in_use(') !== false, 'the restore asks the name rule');
	pg_assert_true(stripos($body, 'LOWER(') === false, 'no SQL LOWER() comparison');
}

// A write the database refused answers save_failed with status 500, and
// the callers stop on it instead of answering the label as saved.
function test_workspace_labels_hunt_failed_write_is_refused()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/labels.php');
	$start = strpos($source, 'function ws_label_save(');
	$body = substr($source, $start, strpos($source, "\n}\n", $start) - $start);

	pg_assert_true(substr_count($body, "'save_failed'") >= 1, 'ws_label_save() names save_failed');
	pg_assert_true(strpos($body, '=== false') !== false, 'the query\'s false is read');
	pg_assert_same(lang('The label could not be saved.'), ws_label_error_text('save_failed'), 'its sentence');

	$api = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/api_labels.php');
	$start = strpos($api, 'function ws_api_labels_update(');
	$update = substr($api, $start, strpos($api, "\n}\n", $start) - $start);

	pg_assert_true(strpos($update, '$saved = ws_label_save(') !== false && strpos($update, "if (!\$saved['ok'])") !== false, 'the API change stops on a refused write');

	$start = strpos($api, 'function ws_api_labels_archive(');
	$archive = substr($api, $start, strpos($api, "\n}\n", $start) - $start);

	pg_assert_true(strpos($archive, "if (!\$done['ok'])") !== false, 'the API archive stops on a refused write');

	$start = strpos($api, 'function ws_api_label_refuse(');
	$refuse = substr($api, $start, strpos($api, "\n}\n", $start) - $start);

	pg_assert_true(strpos($refuse, "api_fail(500, 'server_error'") !== false, 'a refused write is 500, not 422');
}

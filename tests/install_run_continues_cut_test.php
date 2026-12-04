<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A new installation continued across requests when one is cut, sent twice
 * or met by another door: the owed last steps run once from the state on
 * disk, and a continuation that meets the request before it still at work
 * waits for it instead of stopping the installation.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/install_owed.php');

function install_run_cut_test_source($path)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $path);
}

function install_run_cut_test_state($id, $done)
{
	$owed = pg_install_owed_new('en', array('title' => 'A', 'organization_name' => 'A'), 1, true, null);
	$owed['done'] = $done;

	return array('id' => $id, 'folder' => 'starter', 'phase' => 'upgrade', 'offset' => 0, 'owed' => $owed);
}

function test_install_owed_current_works_from_the_state_on_disk()
{
	$mine = install_run_cut_test_state('aaaaaaaaaaaaaaaa', array());
	$fresh = install_run_cut_test_state('aaaaaaaaaaaaaaaa', array('legal_documents', 'image_preview'));

	pg_assert_same($fresh['owed'], pg_install_owed_current($mine, $fresh), 'what another door ran since this request read the state counts');

	// Another door finished the installation and forgot its state: nothing is run again.
	pg_assert_same(null, pg_install_owed_current($mine, null), 'a state that is gone owes nothing');
	pg_assert_same(null, pg_install_owed_current($mine, install_run_cut_test_state('bbbbbbbbbbbbbbbb', array())), 'nor does the state of another installation');

	$no_owed = $fresh;
	unset($no_owed['owed']);
	pg_assert_same(null, pg_install_owed_current($mine, $no_owed), 'nor a state without its last steps');
}

function test_install_owed_run_never_runs_a_stale_copy()
{
	$source = install_run_cut_test_source('includes/fn/install_owed.php');

	pg_assert_contains('$current = pg_install_owed_current($state, pg_restore_state_read());', $source, 'the run reads the state after the lock');
	pg_assert_contains("\$answer['gone'] = true;", $source, 'and says when the installation was finished elsewhere');
	pg_assert_contains("if (!\$answer['busy'] && !\$answer['gone'] && !pg_install_owed_outstanding(", $source, 'a door never forgets a state it did not run');

	$installer = install_run_cut_test_source('install/index.php');
	pg_assert_contains("(\$install_owed_result['busy'] == false) && (\$install_owed_result['gone'] == false)", $installer, 'nor does the installing request');
}

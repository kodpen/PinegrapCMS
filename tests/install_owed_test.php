<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The last steps of a new installation are owed from the moment its site is
 * in place: kept beside its state without the password, run once by whichever
 * door finishes the versions, and a request the server cuts is posted again.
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

function install_owed_test_source($path)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $path);
}

function install_owed_test_design()
{
	return array('template' => 'bakery', 'name' => 'Bakery', 'starters' => array('home' => array()), 'look' => 'soft', 'palette' => 'warm');
}

function test_install_owed_new_keeps_what_the_steps_need_and_no_password()
{
	$owed = pg_install_owed_new('tr', array('title' => 'Fırın', 'organization_name' => 'Fırın Ltd'), '7', 1, install_owed_test_design());

	pg_assert_same('tr', $owed['language'], 'the starter language');
	pg_assert_same(array('title' => 'Fırın', 'organization_name' => 'Fırın Ltd'), $owed['site_name'], 'the site name values');
	pg_assert_same(7, $owed['user_id'], 'the administrator id as a number');
	pg_assert_same(true, $owed['admin_created'], 'whether the installer created the administrator');
	pg_assert_same('bakery', $owed['design']['template'], 'the design template');
	pg_assert_same('Bakery', $owed['design']['name'], 'its name for the line');
	pg_assert_same(array(), $owed['done'], 'nothing done yet');

	$keys = array_keys($owed);
	sort($keys);
	pg_assert_same(array('admin_created', 'design', 'done', 'language', 'site_name', 'user_id'), $keys, 'no other key, the password above all');

	$plain = pg_install_owed_new('en', array(), 3, false, null);
	pg_assert_same(null, $plain['design'], 'no design template');
	pg_assert_same(array(), $plain['site_name'], 'no site name typed');
	pg_assert_same(null, pg_install_owed_new('en', 'x', 3, false, array('template' => ''))['design'], 'an empty template is none');
}

function test_install_owed_pending_for_a_starter_site()
{
	$owed = pg_install_owed_new('tr', array('title' => 'A', 'organization_name' => 'A'), 1, true, null);

	pg_assert_same(
		array('legal_documents', 'image_preview', 'site_name', 'image_cap', 'webp', 'scheduled_checks', 'admin_dashboard', 'new_site_mark', 'shipping_mail'),
		pg_install_owed_pending($owed),
		'every step but the design template, in order');

	$owed['design'] = install_owed_test_design();
	$pending = pg_install_owed_pending($owed);
	pg_assert_true(in_array('design_template', $pending, true), 'a chosen template is owed');
	pg_assert_false(in_array('shipping_mail', $pending, true), 'the template request switches on the shipping e-mail');

	$owed['site_name'] = array();
	pg_assert_false(in_array('site_name', pg_install_owed_pending($owed), true), 'no name typed, no name step');
}

function test_install_owed_pending_for_a_backup()
{
	pg_assert_same(array('admin_dashboard'), pg_install_owed_pending(pg_install_owed_new('', array(), 4, true, null)), 'a backup gets only the new dashboard of the administrator the installer created');
	pg_assert_same(array(), pg_install_owed_pending(pg_install_owed_new('', array(), 4, false, null)), 'and nothing when the backup had the administrator');
	pg_assert_same(array(), pg_install_owed_pending(null), 'no state owes nothing');
	pg_assert_same(array(), pg_install_owed_pending('owed'), 'nor does a broken one');
}

function test_install_owed_pending_skips_what_is_done()
{
	$owed = pg_install_owed_new('en', array(), 1, false, null);
	$owed['done'] = array('legal_documents', 'image_preview', 'image_cap');

	pg_assert_same(array('webp', 'scheduled_checks', 'new_site_mark', 'shipping_mail'), pg_install_owed_pending($owed), 'a step written down as done never runs again');

	$owed['done'] = pg_install_owed_keys();
	pg_assert_same(array(), pg_install_owed_pending($owed), 'all done');
}

function test_install_owed_restore_takes_the_fixed_id()
{
	$source = install_owed_test_source('includes/fn/backup_restore.php');

	pg_assert_contains("function pg_restore_begin(\$folder, \$database, \$host, \$id = '')", $source, 'the restore can begin with the id the installation fixed');
	pg_assert_contains("(preg_match('/^[a-f0-9]{16}$/', \$id) === 1)) ? \$id : bin2hex(random_bytes(8))", $source, 'only a well-formed id is taken');
}

function test_install_owed_installer_wiring()
{
	$source = install_owed_test_source('install/index.php');

	// The session holds the id before anything is sent, so a killed request still lets the
	// next post through the lock.
	$session_at = strpos($source, "\$_SESSION['software']['install']['continue_id'] = \$install_restore_new_id;");
	$flush_at = strpos($source, 'session_write_close();', (int) $session_at);
	$stream_at = strpos($source, 'start_install_stream();', (int) $session_at);
	pg_assert_true(($session_at !== false) && ($flush_at > $session_at) && ($stream_at > $flush_at), 'the session is written with the id before the stream starts');
	pg_assert_contains("'restore' => (string) \$install_progress_restore_id", $source, 'the progress file names the installation for the screen');

	// The owed steps are written with the state, and every door runs them.
	$owed_at = strpos($source, "\$install_restore['owed'] = pg_install_owed_new(");
	$save_at = strpos($source, '$install_restore_save();', (int) $owed_at);
	$versions_at = strpos($source, "'deadline' => \$install_versions_deadline");
	pg_assert_true(($owed_at !== false) && ($save_at > $owed_at) && ($versions_at > $save_at), 'what the last steps need is saved before the versions run');
	pg_assert_contains('pg_install_owed_run($install_restore, $install_restore_save, true)', $source, 'the installing screen runs them through the state');
	pg_assert_true(substr_count($source, 'pg_install_owed_finish(') >= 3, 'the upgrade screen, its fallback and the installer opened again run them too');
	pg_assert_contains("'owed' => (\$owed === null) ? array() : \$owed['lines']", $source, 'the upgrade step answer lists what was applied');
	pg_assert_contains('$output_install_owed = pg_install_owed_notice_html(', $source, 'the installer opened again says what was applied');
	pg_assert_contains("&& (\$output_install_owed == '')) {", $source, 'and does not send the administrator away before it has');

	// The inline steps are gone: one place runs them.
	pg_assert_false(strpos($source, "db(\"UPDATE config SET max_image_preview_large = 1\");") !== false, 'no second copy of the last steps');

	// A frame that ends without its end is posted again; "stopped" only at the same point twice.
	pg_assert_contains('pg_install_after_cut(answer);', $source, 'the frame posts again after a cut');
	pg_assert_contains('if ((id) && (point !== pg_install_cut_point)) {', $source, 'unless it was cut at the same point before');
	pg_assert_contains('onclick=\\"pg_install_continue_after_cut();\\"', $source, 'the stopped message continues with a button');
}

function test_install_owed_runner_writes_each_step_down_as_it_runs()
{
	$source = install_owed_test_source('includes/fn/install_owed.php');

	$step_at = strpos($source, '$step = pg_install_owed_step($key, $state[\'owed\']);');
	$done_at = strpos($source, "\$state['owed']['done'][] = \$key;");
	$save_at = strpos($source, 'call_user_func($save);');
	pg_assert_true(($step_at !== false) && ($done_at > $step_at) && ($save_at > $done_at), 'run, write down, save: one step at a time');
	pg_assert_contains('GET_LOCK(', $source, 'two doors at once do not both run them');
	pg_assert_false(stripos($source, 'admin_password') !== false, 'the password never reaches the owed steps');
}

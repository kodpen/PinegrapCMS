<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Security Scan's file scan (includes/fn/security_scan_files.php)
 * in the folder an update, a repair or a rollback unpacks its package into,
 * data/temp/update_stage_<12 hex>: each PHP file is judged by its place in
 * the package and its content against the release reference.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

/**
 * Write a scratch software folder and scan it: "kind place" of each finding.
 *
 * @param array $files place => content
 * @param array|null $places The reference's places (place => digest)
 * @param array|null $baseline
 * @return string[]
 */
function _update_stage_scan(array $files, $places, $baseline = array())
{
	$site = sys_get_temp_dir() . '/pg_update_stage_' . getmypid() . '_' . mt_rand();

	foreach ($files as $place => $content) {
		if (!is_dir(dirname($site . '/' . $place))) {
			mkdir(dirname($site . '/' . $place), 0755, true);
		}

		file_put_contents($site . '/' . $place, $content);
	}

	$found = array();
	pg_security_files_advance(pg_security_files_state(array('baseline' => $baseline)), array('' => $site), $places, function () {
		return false;
	}, function (array $sighting) use (&$found) {
		$found[] = $sighting['kind'] . ' ' . $sighting['place'];
	});

	pg_backup_delete_tree($site);
	sort($found);

	return $found;
}

function _update_stage_blob($content)
{
	return sha1('blob ' . strlen($content) . "\0" . $content);
}

function test_update_stage_the_softwares_own_files_give_no_finding()
{
	$stage = 'data/temp/update_stage_0123456789ab/';
	$auth = "<?php\n// auth\n";
	$files = array(
		$stage . 'index.php' => "<?php // router\n",
		$stage . 'download_assistant.php' => "<?php // download\n",
		$stage . 'pinegrap/init.php' => $auth,
		$stage . 'pinegrap/includes/fn/auth.php' => $auth,
		$stage . 'pinegrap/includes/fn/crlf.php' => "<?php\r\n// auth\r\n",
		$stage . 'pinegrap/install/index.php' => "<?php // install\n",
		$stage . 'pinegrap/data/config(default).php' => "<?php ?>\n",
		$stage . 'pinegrap/data/.htaccess' => "deny from all\n",
	);

	foreach (array('git blob' => _update_stage_blob($auth), 'SHA-256' => hash('sha256', $auth)) as $label => $digest) {
		$places = array('init.php' => $digest, 'includes/fn/auth.php' => $digest, 'includes/fn/crlf.php' => $digest);
		pg_assert_same(array(), _update_stage_scan($files, $places), $label);
	}
}

function test_update_stage_planted_and_changed_files_are_reported()
{
	$stage = 'data/temp/update_stage_0123456789ab/';
	$places = array('init.php' => _update_stage_blob('<?php // init'), 'includes/fn/auth.php' => _update_stage_blob('<?php // auth'));

	pg_assert_same(
		array(
			'file_php_unknown ' . $stage . 'pinegrap/data/config.php',
			'file_php_unknown ' . $stage . 'pinegrap/data/temp/lang_tr.php',
			'file_php_unknown ' . $stage . 'pinegrap/includes/fn/auth.php',
			'file_php_unknown ' . $stage . 'pinegrap/includes/fn/planted.php',
			'file_php_unknown ' . $stage . 'pinegrap/planted.php',
			'file_php_unknown ' . $stage . 'planted.php',
			'file_shell_mark ' . $stage . 'pinegrap/includes/fn/auth.php',
		),
		_update_stage_scan(array(
			$stage . 'planted.php' => '<?php',
			$stage . 'pinegrap/init.php' => '<?php // init',
			$stage . 'pinegrap/planted.php' => '<?php',
			$stage . 'pinegrap/includes/fn/planted.php' => '<?php',
			$stage . 'pinegrap/includes/fn/auth.php' => pg_test_join('<?php eval', '($_', 'POST[1]);'),
			$stage . 'pinegrap/data/config.php' => '<?php',
			$stage . 'pinegrap/data/temp/lang_tr.php' => '<?php',
		), $places)
	);
}

function test_update_stage_a_retired_place_is_reported_as_retired()
{
	$place = 'data/temp/update_stage_0123456789ab/pinegrap/page_designer.php';
	pg_assert_same(array('file_php_retired ' . $place), _update_stage_scan(array($place => '<?php'), array('init.php' => '')), 'a rollback unpacks the files of the earlier version');
}

function test_update_stage_a_place_without_a_digest_is_not_taken_as_unchanged()
{
	$place = 'data/temp/update_stage_0123456789ab/pinegrap/init.php';
	pg_assert_same(array('file_php_unknown ' . $place), _update_stage_scan(array($place => '<?php'), array('init.php' => true)));
}

function test_update_stage_files_outside_the_reference_are_compared_with_the_live_ones()
{
	$place = 'data/temp/update_stage_0123456789ab/pinegrap/install/index.php';
	pg_assert_same(array(), _update_stage_scan(array('install/index.php' => '<?php // a', $place => '<?php // a'), array()));
	pg_assert_same(array('file_php_unknown ' . $place), _update_stage_scan(array('install/index.php' => '<?php // a', $place => '<?php // b'), array()), 'changed');
	pg_assert_same(array(), _update_stage_scan(array($place => '<?php // b'), array()), 'the install folder was deleted after setup');
	pg_assert_same(array('file_shell_mark ' . $place), _update_stage_scan(array($place => pg_test_join('<?php eval', '($_', 'POST[1]);')), array()), 'still read for shell marks');
}

function test_update_stage_without_a_reference()
{
	$stage = 'data/temp/update_stage_0123456789ab/';

	pg_assert_same(
		array(
			'file_php_unknown ' . $stage . 'pinegrap/assets/x.php',
			'file_shell_mark ' . $stage . 'pinegrap/includes/marked.php',
		),
		_update_stage_scan(array(
			$stage . 'pinegrap/init.php' => '<?php // of another build',
			$stage . 'pinegrap/includes/marked.php' => pg_test_join('<?php eval', '($_', 'POST[1]);'),
			$stage . 'pinegrap/assets/x.php' => '<?php',
		), null),
		'the software files are not judged, as in the software folder; shell marks are'
	);
}

function test_update_stage_only_a_folder_of_exactly_that_name()
{
	$places = array('init.php' => _update_stage_blob('<?php'));

	foreach (array(
		'data/temp/update_stage_0123456789a/',
		'data/temp/update_stage_0123456789abc/',
		'data/temp/update_stage_0123456789AB/',
		'data/temp/update_stage_0123456789ag/',
		'data/temp/update_stage_0123456789ab.old/',
		'data/temp/x/update_stage_0123456789ab/',
		'data/update_stage_0123456789ab/',
		'data/temp/rollback_20261222101112_0123abcd/',
	) as $folder) {
		$place = $folder . 'pinegrap/init.php';
		pg_assert_same(array('file_php_unknown ' . $place), _update_stage_scan(array($place => '<?php'), $places), $folder);
	}
}

function test_update_stage_a_file_moved_away_meanwhile_is_no_finding()
{
	$check = pg_security_files_check('data/temp/update_stage_0123456789ab/pinegrap/init.php', sys_get_temp_dir() . '/pg_update_stage_gone.php', false, array());
	pg_assert_same(array(), $check['sightings']);
}

function test_update_stage_findings_of_a_reference_that_no_longer_counts_are_closed()
{
	$stage = 'data/temp/update_stage_0123456789ab/';
	$rows = array(
		array('id' => 1, 'kind' => 'file_php_unknown', 'place' => $stage . 'pinegrap/includes/a.php'),
		array('id' => 2, 'kind' => 'file_shell_mark', 'place' => $stage . 'pinegrap/includes/a.php'),
		array('id' => 3, 'kind' => 'file_php_unknown', 'place' => $stage . 'pinegrap/assets/a.php'),
		array('id' => 4, 'kind' => 'file_php_unknown', 'place' => $stage . 'a.php'),
	);
	pg_assert_same(array(1), pg_security_files_unjudgeable_ids($rows), 'a shell mark there is read without a reference too');
}

function test_update_stage_no_shipped_php_file_holds_a_shell_mark()
{
	exec('git -C ' . escapeshellarg(PG_FUNCTIONS_DIR) . ' ls-files -z . 2>/dev/null', $lines, $code);

	if (($code !== 0) || empty($lines)) {
		pg_assert_true(true, 'no git work tree: skipped');

		return;
	}

	$marked = array();

	foreach (explode("\0", implode("\n", $lines)) as $place) {
		if (pg_security_name_is_php($place) && is_file(PG_FUNCTIONS_DIR . '/' . $place) && (pg_security_text_shell_mark((string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $place)) !== '')) {
			$marked[] = $place;
		}
	}

	pg_assert_same(array(), $marked, 'an unpacked package is read for shell marks without a reference');
}

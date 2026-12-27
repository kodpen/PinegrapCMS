<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for whose rights a read of the Site API has (includes/api/owner.php,
 * api_reads_for()): the person it is given, else the calling application's
 * owner, else a person who holds no right.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/php_run.php');

function test_api_reads_for_the_person_then_the_application_then_nobody()
{
	$run = pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_API_ENTRY', true);
$GLOBALS['app'] = null;
function api_current_app() { return $GLOBALS['app']; }
require $pg_dir . '/includes/api/owner.php';
$who = function ($owner) { return array($owner['id'], $owner['role']); };
$person = array('id' => 5, 'role' => 3);
$out['person'] = $who(api_reads_for($person));
$out['neither'] = api_reads_for();
$out['no role'] = $who(api_reads_for(array('id' => 5)));
$out['no id'] = $who(api_reads_for(array('role' => 0)));
$out['empty'] = $who(api_reads_for(array()));
$GLOBALS['app'] = array('owner' => array('id' => 1, 'role' => 0));
$out['application'] = $who(api_reads_for());
$out['person before the application'] = $who(api_reads_for($person));
$out['an empty person is not the application'] = $who(api_reads_for(array()));
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array(
		'person' => array(5, 3),
		'neither' => array('id' => 0, 'username' => '', 'role' => 3, 'manage_ecommerce' => false, 'manage_contacts' => false, 'manage_forms' => false),
		'no role' => array(0, 3),
		'no id' => array(0, 3),
		'empty' => array(0, 3),
		'application' => array(1, 0),
		'person before the application' => array(5, 3),
		'an empty person is not the application' => array(0, 3),
	), $run);
}

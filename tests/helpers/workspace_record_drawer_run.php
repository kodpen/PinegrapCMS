<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs ws_record_drawer_viewer() (includes/workspace/screen.php) for one case
 * given as JSON: the reader's rights and the record as ws_refs_resolve()
 * gives it now. The functions around it stand in for the database's. Prints
 * whether the drawer is answered. For tests/workspace_record_drawer_test.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('PG_API_ENTRY', true);

$case = json_decode((string) $argv[1], true) + array('ready' => true, 'on' => true, 'member' => true, 'kinds' => array('contact', 'page'), 'type' => 'contact', 'id' => 5, 'ref' => array('known' => true));

function ws_ready()
{
	return $GLOBALS['case']['ready'];
}

function ws_enabled()
{
	return $GLOBALS['case']['on'];
}

function ws_viewer($user)
{
	return array('id' => (int) $user['id'], 'member' => $GLOBALS['case']['member']);
}

function ws_ref_types($viewer)
{
	return array_fill_keys($GLOBALS['case']['kinds'], array());
}

function ws_record_type_keys()
{
	return array('contact', 'page');
}

function ws_refs_resolve($viewer, $tokens)
{
	return array($tokens[0]['type'] . ':' . $tokens[0]['id'] => $GLOBALS['case']['ref']);
}

require(PG_FUNCTIONS_DIR . '/includes/workspace/screen.php');

print (ws_record_drawer_viewer(array('id' => 7), $case['type'], $case['id']) === null) ? 'refused' : 'answered';

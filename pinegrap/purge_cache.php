<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
$user = validate_user();
validate_area_access($user, 'manager');
validate_token_field();

// The work itself is pg_purge_caches() in functions.php. This screen is one of
// two doors onto it -- the other is api.php, which the System Status widget
// calls so that clearing the cache no longer throws the operator off the
// dashboard onto the settings screen. Keeping the body here as well would have
// meant two purges that could quietly come to clear different things.
$purge = pg_purge_caches();

log_activity(lang(array('string' => 'Cache purged ({var:1}).', 'vars' => array($purge['message']))), $_SESSION['sessionusername']);

include_once('liveform.class.php');
// Back to the System tools screen the job is started from, which prints the
// notice left for it.
$liveform = new liveform('system_tools');
$liveform->add_notice(lang(array('string' => 'Cache cleared: {var:1}', 'vars' => array(h($purge['message'])))));
header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . SOFTWARE_DIRECTORY . '/system_tools.php');
exit();

<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Clean Up has no screen of its own: its list opens in place in Site
 * Settings > Maintenance scan, under the Clean Up line of the Tools row
 * (includes/fn/clean_up_tool.php). This address stays so a stored link, the
 * search entry of an older panel or a bookmark still arrives on that row.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
$user = validate_user();
validate_area_access($user, 'manager');

header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . SOFTWARE_DIRECTORY . '/' . pg_settings_link('maintenance_scan', 'pgset-tools'));
exit();

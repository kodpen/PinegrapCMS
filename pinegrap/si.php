<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The System Info page: the site, the server and PHP's own information
 * (si.php?part=php, drawn in the page's frame). Open only to a signed-in
 * Administrator unless "Public System Info page" is on in Site Settings >
 * Firewall and HTTPS (includes/fn/system_info.php).
 *
 * Originally developed as LiveSite by Camelback Web Architects.
 * Since 2017, maintained and evolved by Erdal Güral (Kodpen) under the name Pinegrap.
 *
 * @author      Camelback Web Architects
 *              Erdal Güral (Kodpen)
 * @link        https://livesite.com
 *              https://kodpen.com
 * @copyright   2001–2019 Camelback Consulting, Inc.
 *              2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

require('init.php');

// Off, the page is an Administrator's: nobody signed in goes to the sign-in
// screen, another role is refused.
if (!pg_system_info_public()) {
    $user = validate_user();

    if (!pg_system_info_open(false, (int) $user['role'])) {
        output_error(lang('Access denied'), 403);
    }
}

// Server details are for the reader, never for a cache or a search engine.
if (!headers_sent()) {
    header('Cache-Control: no-store');
    header('X-Robots-Tag: noindex, nofollow');
}

// PHP's own information, for the page's frame.
if (isset($_GET['part']) && ($_GET['part'] === 'php')) {
    if (function_exists('phpinfo')) {
        phpinfo();
    }

    exit();
}

echo output_header_secure(array('title'=>lang('System Info'),'icon'=>'setting'));

pg_picture_load();

echo render(array(
    'template' => 'si.php',
    'disk_usage' => pg_files_disk_usage(),
    'storage_usage' => pg_file_storage_usage(),
    'storage_name' => pg_os_store_name(pg_os_settings())));

echo output_footer_secure();
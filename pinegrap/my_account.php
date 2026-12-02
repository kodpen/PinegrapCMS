<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Originally developed as LiveSite by Camelback Web Architects.
 * Since 2017, maintained and evolved by Erdal Güral (Kodpen) under the name Pinegrap.
 * The final LiveSite update (2019) has been integrated into Pinegrap.
 * LiveSite remains available as a separate downloadable legacy version.
 *
 * @author      Camelback Web Architects
 *              Erdal Güral (Kodpen)
 * @link        https://livesite.com
 *              https://kodpen.com
 * @copyright   2001–2019 Camelback Consulting, Inc.
 *              2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');

// The site's account page; without one a signed-out visitor signs in and
// comes back here, and a signed-in member gets the built-in account screen
// (pg_my_account_answer()). Before, the missing page sent everybody to the
// site root, a 404 on a site with no home page.
$answer = pg_my_account_answer(
    get_page_type_url('my account'),
    pg_session_signed_in(),
    PATH . SOFTWARE_DIRECTORY . '/index.php?send_to=' . urlencode(PATH . SOFTWARE_DIRECTORY . '/my_account.php'));
if (isset($answer['go'])) {
    go($answer['go']);
}
print pg_my_account_screen();

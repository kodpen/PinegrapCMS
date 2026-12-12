<?php
/**
 * PineGrap - Enterprise Website Platform
 *
 * Originally developed as LiveSite by Camelback Web Architects.
 * Since 2017, maintained and evolved by Erdal Güral (Kodpen) under the name PineGrap.
 * The final LiveSite update (2019) has been integrated into PineGrap.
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

// The screen tells the visitor they are now signed in and may print a page of
// a membership folder: a visitor who is not signed in (an old bookmark, a
// session that ended) signs in or activates a membership first.
if (!pg_session_signed_in()) {
    header('Location: ' . URL_SCHEME . HOSTNAME . pg_membership_confirmation_entrance_path(PATH . SOFTWARE_DIRECTORY, ($_GET['send_to'] ?? '')));
    exit();
}

print get_membership_confirmation_screen();
?>
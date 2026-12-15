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

/**
 * The default registration confirmation content.
 *
 * @param string|null $host host of the "Continue" link; null takes the
 *        request host (the visitor's own screen), an e-mail passes
 *        HOSTNAME_SETTING so the request cannot choose where it points
 * @return string
 */
function get_registration_confirmation_screen_content($host = null)
{
    if ($host === null) {
        $host = HOSTNAME;
    }

    $email_address = '';
    $username = '';
    
    // The signed-in account's e-mail address and username, found by the
    // session's user id: the session's username is a copy taken at sign-in
    // and goes stale when the account is renamed.
    $user_id = pg_session_user_id($_SESSION);

    if ($user_id > 0) {
        $query = "SELECT user_username, user_email FROM user WHERE user_id = ?";
        $result = db_q($query, array($user_id)) or output_error('Query failed.');
        $row = mysqli_fetch_assoc($result);
        $email_address = $row['user_email'] ?? '';
        $username = $row['user_username'] ?? '';
    }
    
    return
        lang('Email') . ': ' . h($email_address) . '<br />
        ' . lang('Username') . ': ' . h($username) . '<br />
        <br />
        <a href="' . URL_SCHEME . $host . h(pg_safe_redirect_path($_REQUEST['send_to'] ?? '')) . '" class="software_button_primary">' . lang('Continue') . '</a><br />';
}
?>
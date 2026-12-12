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
 * The default membership confirmation content.
 *
 * @param string|null $host host of the "Continue" link; null takes the
 *        request host (the visitor's own screen), an e-mail passes
 *        HOSTNAME_SETTING so the request cannot choose where it points
 * @return string
 */
function get_membership_confirmation_screen_content($host = null)
{
    if ($host === null) {
        $host = HOSTNAME;
    }

    $email_address = '';
    $username = '';
    $ended_notice = '';

    // if the user is logged in, then get user's e-mail address and username
    if (isset($_SESSION['sessionusername']) == true) {
        // The e-mail address, and the membership of the account's contact:
        // an expired membership can be activated, and its member pages stay
        // closed, so the screen says so instead of only confirming.
        $query = "SELECT user.user_email, contacts.member_id, contacts.expiration_date
            FROM user
            LEFT JOIN contacts ON contacts.id = user.user_contact
            WHERE user.user_username = ?";
        $result = db_q($query, array((string) $_SESSION['sessionusername'])) or output_error('Query failed.');
        $row = mysqli_fetch_assoc($result);
        $email_address = $row['user_email'] ?? '';
        $ended_notice = pg_membership_confirmation_ended_notice($row['member_id'] ?? '', $row['expiration_date'] ?? '', date('Y-m-d'));

        // set username
        $username = $_SESSION['sessionusername'];
    }

    return
        $ended_notice .
        lang('Email') . ': ' . h($email_address) . '<br />
        ' . lang('Username') . ': ' . h($username) . '<br />
        <br />
        <a href="' . URL_SCHEME . $host . h(pg_safe_redirect_path($_REQUEST['send_to'] ?? '')) . '" class="software_button_primary">' . lang('Continue') . '</a><br />';
}
?>
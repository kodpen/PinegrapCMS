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

function get_affiliate_welcome_screen_content() {

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/outside_mail_language.php');

    // get commission rate for affiliate
    $query = "SELECT affiliate_commission_rate FROM contacts WHERE affiliate_code = ?";
    $result = db_q($query, array((string) ($_SESSION['software']['affiliate_welcome']['affiliate_code'] ?? ''))) or output_error('Query failed.');
    $row = mysqli_fetch_assoc($result);
    
    // if affiliate has a commission rate specifically defined, then use that rate
    if ($row['affiliate_commission_rate'] > 0) {
        $affiliate_commission_rate = $row['affiliate_commission_rate'];
        
    // else use default rate
    } else {
        $affiliate_commission_rate = AFFILIATE_DEFAULT_COMMISSION_RATE;
    }
    
    // This content is only ever mailed (sign-up with automatic approval,
    // approval from the panel or the API): the link is built on the site's
    // configured address, never on the request's Host header.
    $affiliate_link = pg_affiliate_link(URL_SCHEME, HOSTNAME_SETTING, PATH, (string) ($_SESSION['software']['affiliate_welcome']['affiliate_code'] ?? ''));

    $output =
        '<div>
            ' . lang('Affiliate Code') . ': ' . h(($_SESSION['software']['affiliate_welcome']['affiliate_code'] ?? '')) . '<br />
            ' . lang('Affiliate Link') . ': <a href="' . h($affiliate_link) . '">' . h($affiliate_link) . '</a><br>
            ' . lang('Affiliate Commission Rate') . ': ' . h(pg_outside_mail_percent($affiliate_commission_rate)) . '
        </div>';

    return $output;
}
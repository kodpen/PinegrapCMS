<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The MailChimp sync's opt-out step (mailchimp.php, mailchimp_sync_opt_outs()):
 * an address whose contacts are all opted out on the site is set to
 * unsubscribed in the MailChimp audience, once per opt-out.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

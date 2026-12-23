<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a page opened from an old e-mail says when the thing it was about is
 * gone: a product removed or switched off, a campaign deleted, an event taken
 * off the calendar. Loaded by the pages that use it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * The message for a recipient whose e-mail cannot be shown on the site. A
 * deleted campaign takes its recipients with it, so its code cannot be told
 * from a wrong one: the message names both. The link is a real address, as a
 * tab opened from an e-mail has no page to go back to.
 *
 * @return string HTML
 */
function pg_mail_web_version_gone_html()
{
    return lang('This e-mail is no longer kept on our site, or its link is incomplete.')
        . ' <a href="' . h(defined('PATH') ? PATH : '/') . '">' . lang('Visit the site') . '</a>';
}

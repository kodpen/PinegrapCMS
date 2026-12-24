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

/**
 * An event e-mail's web version with a note at its top, for an event deleted
 * since: the dates are read from the calendar when the e-mail is opened, so
 * the sentence that held them would only show a gap. An e-mail that names no
 * event date is returned as it is. Pure but for lang().
 *
 * @param string $body the e-mail's HTML, its variables not yet replaced
 * @return string
 */
function pg_mail_web_version_event_note($body)
{
    $body = (string) $body;

    if (strpos($body, '^^calendar_event_') === false) {
        return $body;
    }

    // Styled inline, as the e-mail brings its own styles and none of the site's.
    $note = '<p style="margin: 0; padding: 12px 16px; background-color: #fff3cd; color: #4d3800; font-family: arial, sans-serif; font-size: 15px; text-align: center">'
        . h(lang('This event has been removed from our calendar, so its date can no longer be shown here.')) . '</p>';

    if (preg_match('/<body\b[^>]*>/i', $body, $tag, PREG_OFFSET_CAPTURE)) {
        return substr_replace($body, $note, $tag[0][1] + strlen($tag[0][0]), 0);
    }

    return $note . $body;
}

/**
 * The link under the message of a product page whose product was removed or
 * is switched off: into the shop, or the site when it has no shop page.
 *
 * @param string $shop_url pg_wishlist_widget_shop_url(0), '' for none
 * @return string HTML
 */
function pg_catalog_item_gone_link_html($shop_url)
{
    $url = ((string) $shop_url !== '') ? (string) $shop_url : (defined('PATH') ? PATH : '/');
    $label = ((string) $shop_url !== '') ? lang('Continue Shopping') : lang('Visit the site');

    return '<p class="mt-4 mb-4"><a href="' . h($url) . '">' . h($label) . '</a></p>';
}

/**
 * The refusal Add to Cart left for the product page it sends the buyer back
 * to (catalog_detail.php, liveform::mark_error() with $heading false), '' for
 * none. Reads only: the caller takes the form's messages out of the session.
 * Pure.
 *
 * @param array|null $form_data the catalog_detail form as the session keeps it
 * @return string HTML, as stored
 */
function pg_catalog_refusal_pending($form_data)
{
    foreach (is_array($form_data) ? $form_data : array() as $field) {
        if (is_array($field) && !empty($field['error']) && isset($field['error_heading'])
            && is_string($field['error_message'] ?? null) && ($field['error_message'] !== '')) {
            return $field['error_message'];
        }
    }

    return '';
}

/**
 * What the classic product page says for a product that is gone or off sale.
 * A buyer whose Add to Cart was refused because of
 * it is sent back to this page: they read that refusal in place of the
 * page's own sentence. The form's messages leave the session here, or they
 * would be printed on the next product opened: a notice is still read, an
 * error of a field this page does not offer is not.
 *
 * @param liveform $form   the catalog_detail form
 * @param string   $answer the page's own message, error()'s HTML: its status
 *                         holds whichever text is read
 * @return string HTML
 */
function pg_catalog_gone_answer_html($form, $answer)
{
    $data = $_SESSION['software']['liveforms'][$form->form][$form->index] ?? null;

    if (!is_array($data) || pg_sw_messages_held_back()) {
        return $answer;
    }

    $refusal = pg_catalog_refusal_pending($data);
    $notices = pg_messages_form_alerts(array_intersect_key($data, array('notices' => 1, 'warnings' => 1)));

    $form->remove_form();
    pg_page_cache_personal('message');

    if ($refusal !== '') {
        $answer = pg_messages_alert_html('error', '<p class="error mb-0">' . pg_defuse_page_message($refusal) . '</p>', array(), '', false);
    }

    return implode('', $notices) . $answer;
}

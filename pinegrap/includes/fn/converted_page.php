<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A page converted from a classic page type and opened outside its flow: a
 * shipping step without a recipient, set password without a good token, e-mail
 * preferences signed out, a record, event or product page with no item in its
 * address, a record or event page whose address names one that is not there.
 * It answers what the classic page answers.
 *
 * The conversion leaves the page its own page type; a page built in the
 * visual designer is 'standard' and keeps its widget's own answer.
 *
 * Loaded where it is needed (require_once), not by functions.php.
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
 * Whether a page row is one of the classic type the widget $kind stands for.
 * The home page is not: it is drawn whole whatever widget it carries. Pure.
 *
 * @param array|null $page page_type, page_home
 * @param string     $kind the widget's regionType
 * @return bool
 */
function pg_converted_page_is($page, $kind)
{
    // The types with a detail or list page of their own are not in the map.
    $types = pg_sw_page_type_widgets() + array('form item view' => 'form_item_view', 'catalog' => 'catalog_listing', 'catalog detail' => 'catalog_item_view');

    return is_array($page) && (($page['page_home'] ?? '') !== 'yes')
        && (($types[(string) ($page['page_type'] ?? '')] ?? '') === (string) $kind);
}

/**
 * The page being drawn when it was converted from the classic type of the
 * widget $kind and this is a visitor's own request for it; null otherwise:
 * the editor and its Preview, an e-mail, the search index, the SEO pass and
 * an error screen draw the widget whole.
 *
 * @param string $kind the widget's regionType
 * @param string $mode the widget's render mode
 * @return array|null page_id, page_type, page_home, page_folder
 */
function pg_converted_page($kind, $mode = 'preview')
{
    if (($mode === 'edit') || ($mode === 'background') || pg_sw_messages_held_back()
        || (defined('UPDATE_SEARCH_INDEX') && (UPDATE_SEARCH_INDEX === true))
        || (pg_sw_error_context() !== null)) {
        return null;
    }

    $page_id = pg_sw_drawn_page_id();
    $page = ($page_id > 0) ? db_item("SELECT page_id, page_type, page_home, page_folder FROM page WHERE page_id = '" . (int) $page_id . "'") : null;

    return pg_converted_page_is($page, $kind) ? $page : null;
}

/**
 * The answer of a converted shipping step opened without a recipient: the
 * classic page's message in place of the widget, or null to draw the widget.
 *
 * @param string $kind shipping_address_and_arrival or shipping_method
 * @param string $mode
 * @return string|null HTML
 */
function pg_converted_shipping_answer($kind, $mode)
{
    // The panel opens the page with this word to see its form.
    if ((($_GET['from'] ?? '') === 'control_panel') || (pg_converted_page($kind, $mode) === null)) {
        return null;
    }

    $form = new liveform($kind);
    $form->mark_error('', h(lang('We\'re sorry, shipping information can only be gathered during the checkout process.')) . ' <a href="javascript:history.go(-1)">' . h(lang('Go back')) . '</a>');
    $html = '<div class="software_' . $kind . '">' . $form->get_messages() . '</div>';
    $form->remove();

    return $html;
}

/**
 * A converted set password page refuses a missing, unknown or old token with
 * the error page, as the classic one; this does not return then. Somebody who
 * edits the page sees the form without a token.
 *
 * @param string $reason  missing, invalid or expired
 * @param string $send_to the address to go back to after signing in
 * @param string $mode
 * @return bool true to draw the form, false to draw the widget's own refusal
 */
function pg_converted_set_password_answer($reason, $send_to, $mode)
{
    $page = pg_converted_page('set_password', $mode);

    if ($page === null) {
        return false;
    }

    if ($reason === 'missing') {
        if (check_edit_access($page['page_folder'])) {
            return true;
        }

        log_activity(pg_log_lang(array('string' => 'Set Password: missing token')));
        output_error(lang('Sorry, the token is missing from the address, so we can\'t allow you to set a password.'));
    }

    log_activity(pg_log_lang(array('string' => ($reason === 'expired') ? 'Set Password: expired token' : 'Set Password: invalid token')));
    output_error(_pg_set_password_token_text($reason, array(h(pg_url_with_send_to(pg_sign_in_screen_url('forgot password', 'forgot_password.php'), $send_to)))));

    return false;
}

/**
 * A converted e-mail preferences page sends a signed-out visitor to sign in,
 * and answers a link that is not good as the classic page does; this does not
 * return then. Returns on a page that was not converted.
 *
 * @param string $link_id  the address in the link (?id=)
 * @param string $link_sig its signature (?sig=)
 * @param string $mode
 * @return void
 */
function pg_converted_email_preferences_answer($link_id, $link_sig, $mode)
{
    if (pg_converted_page('email_preferences', $mode) === null) {
        return;
    }

    $path = PATH . SOFTWARE_DIRECTORY;

    if (($link_id === '') || ($link_sig === '')) {
        header('Location: ' . URL_SCHEME . HOSTNAME . pg_tr_script_url($path . '/registration_entrance.php?send_to=' . urlencode(pg_url_without_send_to(get_request_uri()))));
        exit();
    }

    $address = str_rot13((string) base64_decode($link_id));

    if (!validate_email_address($address)) {
        output_error(lang('The id for the email address is not valid.'));
    }

    if (!pg_email_preferences_signature_valid($address, $link_sig)) {
        output_error(lang('The email preferences link is not valid.'));
    }

    // A good link whose person has another address by now: the unsubscribe card.
    header('Location: ' . URL_SCHEME . HOSTNAME . pg_tr_script_url($path . '/email_preferences.php?id=' . urlencode($link_id) . '&sig=' . urlencode($link_sig)));
    exit();
}

/**
 * The answer of a converted record, event or product page whose address names
 * no item: 404. The record and the event page end in the error page, as the
 * classic ones, and this does not return; the product page says it in place
 * of the product. Null to draw the widget: a page that was not converted, or
 * one opened from the panel.
 *
 * @param string $kind form_item_view, calendar_event_view or catalog_item_view
 * @return string|null HTML
 */
function pg_converted_bare_item_answer($kind)
{
    $page = pg_converted_page($kind);

    if ($page === null) {
        return null;
    }

    if ($kind === 'form_item_view') {
        // Somebody who edits the page opens it without a record.
        if (pg_page_edit_access($page['page_id'], $page['page_folder'])) {
            return null;
        }

        output_error(lang('There was no reference code passed to this page, so a submitted form could not be found. You may browse to a submitted form from a form list view page.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.', 404);
    }

    if (($_GET['from'] ?? '') === 'control_panel') {
        return null;
    }

    if ($kind === 'calendar_event_view') {
        output_error(lang('The requested calendar event could not be found. <a href="javascript:history.go(-1)">Go back</a>.'), 404);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_link_gone.php');
    // The head says nothing of the page's own address, as on a missing item.
    pg_sw_item_missing(true);

    return pg_catalog_gone_answer_html(new liveform('catalog_detail'), error(lang('This product is no longer in our shop, or its address is not complete.'), 404))
        . pg_catalog_item_gone_link_html(pg_wishlist_widget_shop_url(0));
}

/**
 * The answer of a converted record page whose address names a record it does
 * not show: the error page with the classic page's words, and this does not
 * return. 404 for a record that is not there or not Complete, 200 where the
 * widget's setting keeps it from this person. Returns on a page that was not converted, and for
 * somebody who edits the page.
 *
 * @param array|null $form_row       the record of the address: id, page_id,
 *                                   reference_code, user_id,
 *                                   form_editor_user_id
 * @param string     $access_control the widget's setting
 * @return void
 */
function pg_converted_missing_record_answer($form_row, $access_control)
{
    $page = pg_converted_page('form_item_view');

    if (($page === null) || pg_page_edit_access($page['page_id'], $page['page_folder'])) {
        return;
    }

    $back = ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.';

    if (is_array($form_row) && !pg_sw_submitted_form_visible($form_row, $access_control, $page['page_id'])) {
        log_activity(pg_log_lang(array('string' => 'access denied to view submitted form ({var:1}) on form item view because submitter security is enabled and visitor does not have access', 'vars' => $form_row['reference_code'])), $_SESSION['sessionusername'] ?? '');
        output_error(lang('Sorry, you do not have access to view this submitted form.') . $back);
    }

    if (defined('PRETTY_URL_PATH')) {
        output_error(lang('The submitted form could not be found. Please check that you have entered the correct address. The address for the submitted form might have changed, or the submitted form might have been deleted.') . $back, 404);
    }

    if (trim((string) (is_scalar($_GET['r'] ?? null) ? $_GET['r'] : '')) === '') {
        output_error(lang('There was no reference code passed to this page, so a submitted form could not be found. You may browse to a submitted form from a form list view page.') . $back, 404);
    }

    output_error(lang('The submitted form could not be found. The reference code might be invalid or the submitted form might have been deleted.') . $back, 404);
}

/**
 * The answer of a converted event page whose address names an event it does
 * not show: the error page with the classic page's words and its status, 200,
 * and this does not return. Returns on a page that was not converted, and for
 * one opened from the panel.
 *
 * @param array|false $event      get_calendar_event()
 * @param int         $recurrence the date of a repeated event
 * @return void
 */
function pg_converted_missing_event_answer($event, $recurrence)
{
    if ((($_GET['from'] ?? '') === 'control_panel') || (pg_converted_page('calendar_event_view') === null)) {
        return;
    }

    if (is_array($event) && ((int) $event['published'] === 0)) {
        output_error(lang('The requested calendar event is not currently published. <a href="javascript:history.go(-1)">Go back</a>.'));
    }

    if (is_array($event) && pg_calendar_event_occurrence_takes_place($event, $recurrence)) {
        output_error(lang('The requested calendar event is not allowed in this calendar event view. <a href="javascript:history.go(-1)">Go back</a>.'));
    }

    output_error(lang('The requested calendar event could not be found. <a href="javascript:history.go(-1)">Go back</a>.'));
}

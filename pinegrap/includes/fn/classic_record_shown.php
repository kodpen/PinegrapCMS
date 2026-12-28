<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Whom a classic form item view page without submitter security shows a
 * record that is not Complete: its sender and whoever that page lets edit it.
 * For anybody else the record does not exist. The page, its comments and
 * their files, watching and the record's uploads ask here; a page with
 * submitter security keeps its own rule
 * (pg_submitted_form_item_view_sees_record()). Loaded by those that ask, the
 * file gate too, which runs without functions.php: the first function needs
 * nothing else.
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
 * The rule. Someone who watches the record or only shares the address of its
 * contact is not its sender. Pure.
 *
 * @param mixed $submitter_security form_item_view_pages.submitter_security
 * @param mixed $complete           forms.complete
 * @param array $facts sent_here (sent in this browser session), user_id (0 for
 *                     one who is not signed in), submitter_id,
 *                     form_editor_user_id, staff (may manage the form's
 *                     records), members_edit (the page's setting
 *                     submitted_form_editable_by_registered_user)
 * @return bool
 */
function pg_classic_record_shown($submitter_security, $complete, array $facts)
{
    if (((int) $submitter_security === 1) || ((int) $complete === 1) || !empty($facts['sent_here'])) {
        return true;
    }

    $user_id = (int) ($facts['user_id'] ?? 0);

    if ($user_id <= 0) {
        return false;
    }

    return !empty($facts['staff'])
        || !empty($facts['members_edit'])
        || ($user_id === (int) ($facts['submitter_id'] ?? 0))
        || ($user_id === (int) ($facts['form_editor_user_id'] ?? 0));
}

/**
 * pg_classic_record_shown() for the person of this request. What is drawn
 * for the search index or an SEO pass is drawn for nobody.
 *
 * @param array $view   submitter_security,
 *                      submitted_form_editable_by_registered_user
 * @param array $record complete, reference_code, submitter_id,
 *                      form_editor_user_id, form_page_id, form_folder_id
 * @return bool
 */
function pg_classic_record_sees(array $view, array $record)
{
    $security = $view['submitter_security'] ?? 0;
    $complete = $record['complete'] ?? 0;

    if (pg_classic_record_shown($security, $complete, array())) {
        return true;
    }

    if (pg_seo_rendering() || (defined('UPDATE_SEARCH_INDEX') && (UPDATE_SEARCH_INDEX === true))) {
        return false;
    }

    $codes = $_SESSION['software']['submitted_form_reference_codes'] ?? null;
    $signed_in = defined('USER_LOGGED_IN') && (USER_LOGGED_IN == true) && defined('USER_ID');

    $facts = array(
        'sent_here'           => is_array($codes) && in_array((string) ($record['reference_code'] ?? ''), $codes, true),
        'user_id'             => $signed_in ? USER_ID : 0,
        'submitter_id'        => $record['submitter_id'] ?? 0,
        'form_editor_user_id' => $record['form_editor_user_id'] ?? 0,
        'members_edit'        => ((int) ($view['submitted_form_editable_by_registered_user'] ?? 0) === 1),
    );

    $facts['staff'] = $signed_in && ((USER_ROLE < 3)
        || ((USER_MANAGE_FORMS == true) && (pg_page_edit_access($record['form_page_id'] ?? 0, $record['form_folder_id'] ?? 0) == true)));

    return pg_classic_record_shown($security, $complete, $facts);
}

/**
 * Whether a classic form item view page keeps a record from the person of
 * this request, by the record's id. A record that is gone, or another form's,
 * is kept from nobody here: the caller finds it missing by itself.
 *
 * @param mixed $page_id the form item view page
 * @param mixed $form_id forms.id
 * @return bool
 */
function pg_classic_record_hidden($page_id, $form_id)
{
    if (!is_scalar($form_id) || ((int) $form_id <= 0)) {
        return false;
    }

    $row = db_item(
        "SELECT form_item_view_pages.submitter_security, form_item_view_pages.submitted_form_editable_by_registered_user,
            forms.complete, forms.reference_code, forms.user_id AS submitter_id, forms.form_editor_user_id,
            forms.page_id AS form_page_id, page.page_folder AS form_folder_id
        FROM form_item_view_pages
        INNER JOIN forms ON forms.id = '" . (int) $form_id . "'
        LEFT JOIN page ON page.page_id = forms.page_id
        WHERE (form_item_view_pages.page_id = '" . (int) $page_id . "') AND (form_item_view_pages.collection = 'a')");

    return is_array($row) && !empty($row) && !pg_classic_record_sees($row, $row);
}

/**
 * Whether a record on a classic form item view page is one its page shows to
 * everybody, whoever asks: a Complete one on a page without submitter
 * security. Null for a page or record that is not there, and for a page with
 * submitter security, whose rule is its own.
 *
 * @param mixed $page_id
 * @param mixed $form_id
 * @return bool|null
 */
function pg_classic_record_live($page_id, $form_id)
{
    $complete = db_value(
        "SELECT forms.complete
        FROM form_item_view_pages
        INNER JOIN page ON page.page_id = form_item_view_pages.page_id
        INNER JOIN forms ON forms.id = '" . (int) $form_id . "'
        WHERE (form_item_view_pages.page_id = '" . (int) $page_id . "') AND (form_item_view_pages.collection = 'a')
            AND (form_item_view_pages.submitter_security != '1') AND (page.page_type = 'form item view')");

    return (($complete === null) || ($complete === false) || ($complete === '')) ? null : ((int) $complete === 1);
}

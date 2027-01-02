<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Whom a classic form item view page without submitter security shows a
 * record that is not Complete: its sender and whoever that page lets edit it;
 * and whom such a page lets change a record. A converted page's record widget
 * asks the same two rules.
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

    return pg_classic_record_shown($security, $complete, pg_classic_record_person($view, $record));
}

/**
 * What the two rules ask about the person of this request and a record.
 *
 * @param array $view   as in pg_classic_record_sees() and pg_classic_record_edits()
 * @param array $record as there
 * @return array
 */
function pg_classic_record_person(array $view, array $record)
{
    $codes = $_SESSION['software']['submitted_form_reference_codes'] ?? null;
    $signed_in = defined('USER_LOGGED_IN') && (USER_LOGGED_IN == true) && defined('USER_ID');

    return array(
        'sent_here'           => is_array($codes) && in_array((string) ($record['reference_code'] ?? ''), $codes, true),
        'user_id'             => $signed_in ? USER_ID : 0,
        'submitter_id'        => $record['submitter_id'] ?? 0,
        'form_editor_user_id' => $record['form_editor_user_id'] ?? 0,
        'members_edit'        => ((int) ($view['submitted_form_editable_by_registered_user'] ?? 0) === 1),
        'submitter_edits'     => ((int) ($view['submitted_form_editable_by_submitter'] ?? 0) === 1),
        'staff'               => $signed_in && ((USER_ROLE < 3)
            || ((USER_MANAGE_FORMS == true) && (pg_page_edit_access($record['form_page_id'] ?? 0, $record['form_folder_id'] ?? 0) == true))),
    );
}

/**
 * Whom a form item view page lets change a record: staff, a member where the
 * page lets members edit, the sender while the record is not Complete or
 * where the page lets the sender edit, and the record's form editor, who
 * never deletes. A form that is switched off keeps a sent answer from
 * everybody but staff (pg_form_answers_closed()). Pure.
 *
 * @param mixed $complete     forms.complete
 * @param mixed $form_enabled custom_form_pages.enabled, null for a form that is gone
 * @param array $facts        pg_classic_record_person()
 * @return array edit, delete, closed (the switched off form took the edit away)
 */
function pg_classic_record_editing($complete, $form_enabled, array $facts)
{
    $may = array('edit' => false, 'delete' => false, 'closed' => false);
    $user_id = (int) ($facts['user_id'] ?? 0);

    if ($user_id <= 0) {
        return $may;
    }

    $sender = ($user_id === (int) ($facts['submitter_id'] ?? 0));
    $editor = (int) ($facts['form_editor_user_id'] ?? 0);

    $may['delete'] = !empty($facts['staff'])
        || !empty($facts['members_edit'])
        || ($sender && (!$complete || !empty($facts['submitter_edits'])));
    $may['edit'] = $may['delete'] || ($user_id === $editor);

    if ($may['edit'] && empty($facts['staff'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_answers_closed.php');

        $answer = array('complete' => $complete, 'form_editor_user_id' => $editor);

        if (pg_form_answers_closed($form_enabled, $answer, $user_id, true)) {
            $may['delete'] = false;
        }

        if (pg_form_answers_closed($form_enabled, $answer, $user_id)) {
            $may['edit'] = false;
            $may['closed'] = true;
        }
    }

    return $may;
}

/**
 * pg_classic_record_editing() for the person of this request.
 *
 * @param array $view   submitted_form_editable_by_registered_user,
 *                      submitted_form_editable_by_submitter
 * @param array $record complete, submitter_id, form_editor_user_id,
 *                      form_page_id, form_folder_id, form_enabled
 * @return array
 */
function pg_classic_record_edits(array $view, array $record)
{
    return pg_classic_record_editing($record['complete'] ?? 0, $record['form_enabled'] ?? null, pg_classic_record_person($view, $record));
}

/**
 * The settings of a converted page's record widget, named as the classic
 * page's row names them. Pure.
 *
 * @param array $cfg the widget's settings
 * @return array
 */
function pg_classic_record_widget_view(array $cfg)
{
    return array(
        'submitter_security'                         => (($cfg['access_control'] ?? '') === 'submitter_only') ? 1 : 0,
        'submitted_form_editable_by_registered_user' => empty($cfg['edit_by_members']) ? 0 : 1,
        'submitted_form_editable_by_submitter'       => empty($cfg['edit_by_submitter']) ? 0 : 1,
    );
}

/**
 * A record as the widget reads it, as the two rules ask for it.
 *
 * @param array $record id, page_id, reference_code, user_id,
 *                      form_editor_user_id, complete
 * @return array
 */
function pg_classic_record_widget_row(array $record)
{
    static $forms = array();

    $form_page_id = (int) ($record['page_id'] ?? 0);

    if (!isset($forms[$form_page_id])) {
        $forms[$form_page_id] = (array) db_item(
            "SELECT page.page_folder, custom_form_pages.enabled
            FROM page
            LEFT JOIN custom_form_pages ON custom_form_pages.page_id = page.page_id
            WHERE page.page_id = '" . $form_page_id . "'");
    }

    return array(
        'complete'            => $record['complete'] ?? 0,
        'reference_code'      => $record['reference_code'] ?? '',
        'submitter_id'        => $record['user_id'] ?? 0,
        'form_editor_user_id' => $record['form_editor_user_id'] ?? 0,
        'form_page_id'        => $form_page_id,
        'form_folder_id'      => $forms[$form_page_id]['page_folder'] ?? 0,
        'form_enabled'        => $forms[$form_page_id]['enabled'] ?? null,
    );
}

/**
 * The buttons of a converted record page, as the classic page draws them for
 * the person of this request, and the classic page's own edit form where the
 * Edit button was followed.
 *
 * @param array $cfg    the widget's settings
 * @param array $record as in pg_classic_record_widget_row()
 * @return array|null back_url, edit_url, closed (HTML), form (HTML); null on
 *                    a page that was not converted
 */
function pg_classic_record_widget_buttons(array $cfg, array $record)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/converted_page.php');

    $page = pg_converted_page('form_item_view');

    if ($page === null) {
        return null;
    }

    $may = pg_classic_record_edits(pg_classic_record_widget_view($cfg), pg_classic_record_widget_row($record));
    $send_to = $_GET['send_to'] ?? '';
    $form = '';

    if ($may['edit'] && (($_GET['edit_submitted_form'] ?? '') === 'true')) {
        require_once(PG_FUNCTIONS_DIR . '/get_form_item_view.php');
        $form = get_form_item_view(array('page_id' => $page['page_id'], 'form_id' => '', 'editable' => false));
    }

    $closed = '';

    if ($may['closed']) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_answers_closed.php');
        $closed = '<p class="software_answers_closed">' . h(pg_form_answers_closed_sentence()) . '</p>';
    }

    return array(
        'back_url' => (is_string($send_to) && ($send_to !== '')) ? pg_safe_redirect_path($send_to) : '',
        'edit_url' => $may['edit'] ? build_url(array('url' => get_request_uri(), 'parameters' => array('edit_submitted_form' => 'true'))) : '',
        'closed'   => $closed,
        'form'     => $form,
    );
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

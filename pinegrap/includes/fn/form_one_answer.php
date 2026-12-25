<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * One answer a member, and none after the form was switched off. A form that
 * shows a message or a page to whoever answered it before ("If User has
 * already submitted form in the past, then show") counts the answers already
 * stored; two devices of one member asking at the same moment both read none
 * and both stored one. The question and the record that answers it run under
 * one lock. A draft saved for later is held to the same two rules when it is
 * completed on the record's page.
 *
 * Loaded by custom_form.php and edit_submitted_form.php (require_once), not
 * by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// Seconds an answer waits for the same member's other one.
define('PG_FORM_ONE_ANSWER_WAIT', 10);

/**
 * The name of a member's lock on a form. GET_LOCK names belong to the whole
 * database server, so the database is part of the name; hashed, so it never
 * passes the 64 characters a name may have. Pure.
 *
 * @param string $database
 * @param int    $page_id the form's page
 * @param int    $user_id
 * @return string
 */
function pg_form_one_answer_lock_name($database, $page_id, $user_id)
{
    return 'pg_answer_' . md5((string) $database . ':' . (int) $page_id . ':' . (int) $user_id);
}

/**
 * Whether a form takes one answer of each member: it shows something else to
 * whoever answered it. Pure.
 *
 * @param array|null $form return_type, return_message, return_page_id
 * @return bool
 */
function pg_form_one_answer_asked($form)
{
    return is_array($form)
        && (pg_cf_return_type_shown($form['return_type'] ?? '', $form['return_message'] ?? '', $form['return_page_id'] ?? 0) !== 'custom_form');
}

/**
 * Waits until no other request of this member answers the form. Called before
 * the answers are counted; the lock ends with the request's connection. After
 * the wait the request goes on without the lock: the other answer was stored
 * long before, so the count finds it.
 *
 * @param int        $page_id
 * @param array|null $form    its return_* columns
 * @param int        $user_id 0 for a visitor who is not signed in, who is never recognised
 */
function pg_form_one_answer_hold($page_id, $form, $user_id)
{
    if (((int) $user_id <= 0) || !pg_form_one_answer_asked($form)) {
        return;
    }

    db_value("SELECT GET_LOCK('" . e(pg_form_one_answer_lock_name(defined('DB_DATABASE') ? DB_DATABASE : '', $page_id, $user_id)) . "', " . PG_FORM_ONE_ANSWER_WAIT . ")");
}

/**
 * Why a draft cannot be completed: '' when it can, 'closed' for a form
 * switched off since the draft was saved, 'answered' for a second answer to a
 * form that takes one. A record that was sent before and taken back is no new
 * answer, so a form switched off does not hold it. Pure.
 *
 * @param array|null $form       enabled and the return_* columns; null for a form that is gone
 * @param bool       $sent_before the record was complete once
 * @param int        $others      the sender's other answers to the form
 * @return string
 */
function pg_form_draft_refused($form, $sent_before, $others)
{
    if (!is_array($form)) {
        return '';
    }

    if (empty($form['enabled']) && !$sent_before) {
        return 'closed';
    }

    return (((int) $others > 0) && pg_form_one_answer_asked($form)) ? 'answered' : '';
}

/**
 * The sentence that refuses the completion of a draft, or ''. Holds the
 * sender's lock on the form until the request ends.
 *
 * @param int    $page_id        the form's page
 * @param int    $form_id        the draft
 * @param string $reference_code
 * @param int    $sender_id      forms.user_id
 * @return string plain text
 */
function pg_form_draft_refusal($page_id, $form_id, $reference_code, $sender_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_finish.php');

    $form = db_item("SELECT enabled, return_type, return_message, return_page_id FROM custom_form_pages WHERE page_id = '" . (int) $page_id . "'");
    $form = $form ? $form : null;

    pg_form_one_answer_hold($page_id, $form, $sender_id);

    $others = (((int) $sender_id > 0) && pg_form_one_answer_asked($form))
        ? (int) db_value("SELECT COUNT(*) FROM forms WHERE " . pg_cf_answers_where($page_id, $sender_id, false, pg_form_payment_ready()) . " AND (forms.id != '" . (int) $form_id . "')")
        : 0;

    // Without the audit trail nothing tells a record taken back from a draft.
    $sent_before = is_array($form) && empty($form['enabled'])
        && (!pg_audit_ready() || pg_form_finish_was_given($form_id, $reference_code));

    switch (pg_form_draft_refused($form, $sent_before, $others)) {
        case 'closed':
            return lang('The form was closed in the meantime, so your saved form was not sent.');
        case 'answered':
            return lang('You have already sent this form once, so your saved form was not sent.');
    }

    return '';
}

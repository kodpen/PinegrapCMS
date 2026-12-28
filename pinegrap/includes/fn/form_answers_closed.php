<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The sent answers of a switched off form stay as they are: what a page's
 * general edit rights let its visitors do is refused, what staff opened by
 * name for one record goes on. The form item view page and Edit Submitted
 * Form posted from it ask pg_form_answers_closed() and say
 * pg_form_answers_closed_sentence(). Loaded by those that ask.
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
 * Whether a form that is switched off keeps this person, who does not manage
 * it, from changing a stored answer. An incomplete record is a draft, not a
 * sent answer. The record's form editor goes on editing, also one who sent it:
 * only staff name an editor, for that one record. That right never deletes.
 * Staff are not asked about. Pure.
 *
 * @param mixed      $enabled  custom_form_pages.enabled; null for a form that is gone
 * @param array|null $record   forms row: complete, form_editor_user_id
 * @param int|string $user_id  the person asking; 0 for one who is not signed in
 * @param bool       $deleting the change is a deletion
 * @return bool
 */
function pg_form_answers_closed($enabled, $record, $user_id, $deleting = false)
{
    if (($enabled === null) || !empty($enabled) || empty($record['complete'])) {
        return false;
    }

    $user_id = (int) $user_id;
    $editor = ($user_id > 0) && ((int) ($record['form_editor_user_id'] ?? 0) === $user_id);

    return $deleting || !$editor;
}

/**
 * What the person reads in place of the edit, and when a save is refused.
 *
 * @return string plain text
 */
function pg_form_answers_closed_sentence()
{
    return lang('This form is closed, so an answer already sent cannot be changed or deleted.');
}

<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The comment edit form's checks and save, shared by the edit screen
 * (edit_comment.php) and the Comments list's quick edit
 * (includes/fn/comment_list_edit.php): the publish choice, the message and
 * schedule checks, the UPDATE, and what a newly published comment sets off
 * (the record's comment info and the two comment e-mails).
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
 * A comment's publish choice as the edit screen's select opens it:
 * 'published', 'schedule' (a publish date is stored) or 'not_published'.
 * Pure.
 *
 * @param array $comment comments row (published, publish_date_and_time)
 * @return string
 */
function pg_comment_form_publish_state(array $comment)
{
    if ((string) ($comment['published'] ?? '') === '1') {
        return 'published';
    }

    $when = (string) ($comment['publish_date_and_time'] ?? '');

    if (($when !== '') && ($when !== '0000-00-00 00:00:00')) {
        return 'schedule';
    }

    return 'not_published';
}

/**
 * Whether a comment takes a rating on the edit screen and the Comments
 * list: only while its page rates comments, and never for a product
 * question or its answer, which carry no stars and count in no rating.
 * Pure.
 *
 * @param mixed $comments_rating page.comments_rating (null when the page is gone)
 * @param mixed $kind            comments.kind; null on a site before the column
 * @return bool
 */
function pg_comment_form_rates($comments_rating, $kind)
{
    if (empty($comments_rating)) {
        return false;
    }

    return !in_array((string) $kind, array('question', 'answer'), true);
}

/**
 * Whether a comment is a verified buyer's review (comments.verified_order_id),
 * whose stars and words stay the buyer's: the store answers in its reply
 * and may hide the review, never rewrite it (Ticari Reklam Yönetmeliği 28/B).
 * Pure.
 *
 * @param mixed $verified_order_id
 * @return bool
 */
function pg_comment_review_locked($verified_order_id)
{
    return is_scalar($verified_order_id) && ((int) $verified_order_id > 0);
}

/**
 * The columns a save may write for a comment: a verified review loses its
 * message and rating, whatever was posted (pg_comment_review_locked()).
 * Pure.
 *
 * @param array $columns           column => value
 * @param mixed $verified_order_id comments.verified_order_id
 * @return array
 */
function pg_comment_review_locked_columns(array $columns, $verified_order_id)
{
    if (pg_comment_review_locked($verified_order_id)) {
        unset($columns['message'], $columns['rating']);
    }

    return $columns;
}

/**
 * The edit screen's checks: a message is required, unless it is a verified
 * review's, which is not a field; a scheduled comment needs a valid date and
 * time in the future. Errors are marked on the form.
 *
 * @param liveform $liveform
 * @param bool     $review_locked pg_comment_review_locked() of the comment
 */
function pg_comment_form_validate($liveform, $review_locked = false)
{
    if (!$review_locked) {
        $liveform->validate_required_field('message', lang('A comment is required.'));
    }

    if ($liveform->get_field_value('publish') != 'schedule') {
        return;
    }

    $liveform->validate_required_field('publish_date_and_time', lang('Please select the date & time when you want the comment to be published.'));

    if (
        ($liveform->check_field_error('publish_date_and_time') == false)
        && (validate_date_and_time($liveform->get_field_value('publish_date_and_time')) == false)
    ) {
        $liveform->mark_error('publish_date_and_time', lang('Please enter a valid date & time when you want the comment to be published.'));
    }

    if (
        ($liveform->check_field_error('publish_date_and_time') == false)
        && (prepare_form_data_for_input($liveform->get_field_value('publish_date_and_time'), 'date and time') < date('Y-m-d H:i'))
    ) {
        $liveform->mark_error('publish_date_and_time', lang('Sorry, the date & time you entered is in the past. Please enter a future date & time.'));
    }
}

/**
 * The publish columns a save writes from the form's publish choice: a
 * published comment has no schedule, a scheduled one keeps its date and
 * whether a newer comment cancels it, an unpublished one neither.
 *
 * @param liveform $liveform
 * @return array published, publish_date_and_time, publish_cancel
 */
function pg_comment_form_publish_columns($liveform)
{
    $columns = array('published' => '', 'publish_date_and_time' => '', 'publish_cancel' => '');

    switch ($liveform->get_field_value('publish')) {
        case 'published':
            $columns['published'] = '1';
            break;

        case 'schedule':
            $columns['publish_date_and_time'] = (string) prepare_form_data_for_input($liveform->get_field_value('publish_date_and_time'), 'date and time');

            if ($liveform->get_field_value('publish_cancel')) {
                $columns['publish_cancel'] = '1';
            }

            break;
    }

    return $columns;
}

/**
 * The columns of Edit Comment compared with what the form was drawn with;
 * question_answer is the text of the staff answer, a row of its own.
 *
 * @return array column => kind (includes/fn/form_opened_values.php)
 */
function pg_comment_form_opened_kinds()
{
    return array(
        'name' => 'text', 'message' => 'text', 'featured' => 'number', 'rating' => 'number',
        'published' => 'number', 'publish_date_and_time' => 'date', 'publish_cancel' => 'number',
        'seller_reply' => 'text', 'question_answer' => 'text',
    );
}

/**
 * The columns nobody changed on Edit Comment. Published, its date and its end
 * are one choice on the form; the reply's date goes with the reply. Pure.
 *
 * @param mixed $opened  the posted opened_values
 * @param array $columns column => value the save would write
 * @return array column names
 */
function pg_comment_form_untouched($opened, array $columns)
{
    $untouched = pg_form_opened_untouched($opened, $columns, pg_comment_form_opened_kinds(), array(
        array('published', 'publish_date_and_time', 'publish_cancel'),
    ));

    return in_array('seller_reply', $untouched, true) ? array_merge($untouched, array('seller_reply_at')) : $untouched;
}

/**
 * Writes a comment's changed columns and stamps the change. Only the
 * columns the edit screen writes are taken; any other key is left out, and
 * so are a verified review's message and rating
 * (pg_comment_review_locked_columns()).
 *
 * @param int $id
 * @param array $columns column => value
 * @param int $user_id the user who made the change
 * @return bool whether the UPDATE ran
 */
function pg_comment_form_save($id, array $columns, $user_id)
{
    $allowed = array('name', 'message', 'rating', 'file_id', 'seller_reply', 'seller_reply_at', 'published', 'publish_date_and_time', 'publish_cancel', 'featured');
    $set = array();

    if (pg_reviews_ready()) {
        $columns = pg_comment_review_locked_columns($columns, db_value("SELECT verified_order_id FROM comments WHERE id = '" . (int) $id . "'"));
    }
    $params = array();

    foreach ($allowed as $column) {
        if (array_key_exists($column, $columns)) {
            $set[] = $column . ' = ?';
            $params[] = (string) $columns[$column];
        }
    }

    $set[] = 'last_modified_user_id = ?';
    $params[] = (string) (int) $user_id;
    $params[] = (string) (int) $id;

    return (bool) db_q("UPDATE comments SET " . implode(', ', $set) . ", last_modified_timestamp = UNIX_TIMESTAMP() WHERE id = ?", $params);
}

/**
 * What a saved comment sets off: the record's comment count and newest
 * comment (read by the form lists and by the e-mails' subject), and, for a
 * comment just published, its announcement to the record's submitter and the
 * page's watchers unless it was announced before (pg_comment_announce()) and,
 * for a product question or its answer, the asker's e-mail.
 *
 * @param array $comment the comment as it was before the save: id, page_id,
 *                       item_type, item_id, published
 * @param string $new_published the saved published column
 */
function pg_comment_form_after_save(array $comment, $new_published)
{
    pg_comment_refresh_record_info($comment['page_id'], $comment['item_type'], $comment['item_id']);

    if (((string) $new_published !== '1') || ((string) $comment['published'] === '1')) {
        return;
    }

    pg_comment_announce($comment['id']);

    // A product question or its answer published now: the asker hears of
    // the answer (includes/fn/product_questions.php).
    pg_product_question_published($comment['id']);
}

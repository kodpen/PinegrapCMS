<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The writer's own Edit and Delete of a comment: who may change which
 * comment, the switch a comments widget stores, the "Edited" mark, and the
 * edit and the delete themselves.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A module of functions.php: comment_own.
//
// A signed-in member changes the words of a comment they wrote
// (comments.created_user_id), or deletes it, where the page's comments
// widget has "Writers edit their comments" on and the thread still takes
// comments. comment_own.php is the door; the comments widget asks the same
// rule for each row it draws. An edit writes the writer as
// last_modified_user_id, which is what the "Edited" mark reads: no column of
// its own.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * Why a member may not edit or delete a comment, or '' when they may. Pure.
 * The checks run in this order, so a comment the member may not read
 * answers as a missing one, whatever its state:
 *
 * - sign_in: no account (user_id is not an int above 0).
 * - not_found: no comment, a comment on no page (a panel reply to a
 *   submission), or a page or thread the member may not read.
 * - off: the page's comments widget does not take the writer's changes (its
 *   switch is off, comments are off, or the classic comments block draws
 *   the thread).
 * - not_own: somebody else wrote it, or nobody signed in did.
 * - locked: a product's review, a question or its answer: those keep their
 *   words (commerce/product-review-locked.md).
 * - closed: the thread no longer takes comments.
 *
 * @param mixed $facts user_id (int), comment (row: id, page_id,
 *                     created_user_id, kind; null for none), may_read
 *                     (bool), own_on (bool), review (bool), allow_new (bool)
 * @return string
 */
function pg_comment_own_refusal($facts)
{
    if (!is_array($facts)) {
        return 'not_found';
    }

    $user_id = (isset($facts['user_id']) && is_int($facts['user_id'])) ? $facts['user_id'] : 0;

    if ($user_id <= 0) {
        return 'sign_in';
    }

    $comment = (isset($facts['comment']) && is_array($facts['comment'])) ? $facts['comment'] : null;

    if (($comment === null) || (_pg_comments_row_int($comment, 'id') <= 0) || (_pg_comments_row_int($comment, 'page_id') <= 0)
        || !isset($facts['may_read']) || ($facts['may_read'] !== true)
    ) {
        return 'not_found';
    }

    if (!isset($facts['own_on']) || ($facts['own_on'] !== true)) {
        return 'off';
    }

    if (_pg_comments_row_int($comment, 'created_user_id') !== $user_id) {
        return 'not_own';
    }

    $kind = (isset($comment['kind']) && is_string($comment['kind'])) ? $comment['kind'] : '';

    if (!empty($facts['review']) || in_array($kind, array('question', 'answer'), true)) {
        return 'locked';
    }

    if (!isset($facts['allow_new']) || ($facts['allow_new'] !== true)) {
        return 'closed';
    }

    return '';
}

/**
 * Whether a comments widget's stored options let writers edit their
 * comments. Pure. A widget stored before the switch existed has no
 * 'own_edit' key and takes no change.
 *
 * @param mixed $cfg the widget's system_region_config
 * @return bool
 */
function pg_comment_own_switch($cfg)
{
    if (!is_array($cfg) || !isset($cfg['own_edit'])) {
        return false;
    }

    return ($cfg['own_edit'] === true) || ($cfg['own_edit'] === '1') || ($cfg['own_edit'] === 1);
}

/**
 * Whether a comment shows "Edited": its writer changed it after writing it.
 * Pure. The writer is the comment's account (user_id as the thread reads it,
 * from created_user_id); a change by staff, or a comment without an account,
 * is no edit.
 *
 * @param mixed $row user_id, created_timestamp, last_modified_user_id,
 *                   last_modified_timestamp
 * @return bool
 */
function pg_comment_own_edited($row)
{
    $writer = _pg_comments_row_int($row, 'user_id');

    return ($writer > 0)
        && (_pg_comments_row_int($row, 'last_modified_user_id') === $writer)
        && (_pg_comments_row_int($row, 'last_modified_timestamp') > _pg_comments_row_int($row, 'created_timestamp'));
}

/**
 * The words an edit sends, trimmed, with the line ends a textarea sends
 * written as \n; '' for nothing to save. Pure.
 *
 * @param mixed $value
 * @return string
 */
function pg_comment_own_message($value)
{
    return is_string($value) ? trim(str_replace(array("\r\n", "\r"), "\n", $value)) : '';
}

/**
 * A comment's words as the bell's line of it keeps them: cut to the
 * notifications.title column (256 characters). Pure.
 *
 * @param mixed $message
 * @return string
 */
function pg_comment_own_notification_title($message)
{
    return is_string($message) ? mb_substr($message, 0, 256) : '';
}

/**
 * The action a post names. Pure.
 *
 * @param mixed $value
 * @return string 'edit', 'delete' or ''
 */
function pg_comment_own_action($value)
{
    return (is_string($value) && in_array($value, array('edit', 'delete'), true)) ? $value : '';
}

/**
 * What pg_comment_own_refusal() is asked for a comment and the member signed
 * in now: the comment's row, whether the member may read its thread (as for
 * a like, pg_comment_like_facts()), whether every comments widget the page
 * reaches lets writers edit (pg_comment_likes_page_decision() with
 * pg_comment_own_switch()), whether it is a product's review, and whether
 * the thread still takes comments (pg_comments_allow_new()).
 *
 * @param int $comment_id
 * @return array the facts, plus 'held' (bool: an edit waits for approval
 *               again), 'label' (the page's comment label) and the row's
 *               published, item_type, item_id, file_id, file_name
 */
function pg_comment_own_facts($comment_id)
{
    $user_id = (defined('USER_ID') && is_scalar(USER_ID)) ? (int) USER_ID : 0;
    $signed_in = defined('USER_LOGGED_IN') && (USER_LOGGED_IN == true) && ($user_id > 0);
    $facts = array(
        'user_id' => $signed_in ? $user_id : 0,
        'comment' => null,
        'may_read' => false,
        'own_on' => false,
        'review' => false,
        'allow_new' => false,
        'held' => false,
        'label' => '',
    );

    if (!$signed_in || ($comment_id <= 0)) {
        return $facts;
    }

    $result = db_q(
        "SELECT comments.id, comments.page_id, comments.item_type, comments.item_id, comments.published, comments.created_user_id,
            comments.file_id, files.name AS file_name
            " . (pg_product_questions_ready() ? ", comments.kind" : ", 'comment' AS kind") . "
        FROM comments
        LEFT JOIN files ON comments.file_id = files.id
        WHERE comments.id = ?",
        array((string) (int) $comment_id));
    $comment = $result ? mysqli_fetch_assoc($result) : null;

    if (!is_array($comment) || ((int) $comment['page_id'] <= 0)) {
        return $facts;
    }

    $facts['comment'] = $comment;
    $page = db_item("SELECT * FROM page WHERE page_id = '" . (int) $comment['page_id'] . "'");

    if (!is_array($page)) {
        return $facts;
    }

    if (pg_page_view_access($comment['page_id'], $page['page_folder'])) {
        $thread = pg_comment_thread_verify((int) $comment['page_id'], $page['page_type'], $comment['item_type'], $comment['item_id']);
        $facts['may_read'] = !empty($thread['accept'])
            && ((string) $thread['item_type'] === (string) $comment['item_type'])
            && ((int) $thread['item_id'] === (int) $comment['item_id']);
    }

    // A comment on a page its record left is read, and changed, on the page
    // that shows the record now.
    $read_on = $facts['may_read'] ? (int) $comment['page_id'] : pg_comment_read_elsewhere_with($comment, 'pg_comment_own_switch');

    if (!$facts['may_read'] && ($read_on > 0)) {
        $facts['may_read'] = true;
        $page = db_item("SELECT * FROM page WHERE page_id = '" . $read_on . "'");
    }

    $settings = pg_comments_settings($page);

    if ($facts['may_read'] && $settings['enabled']) {
        pg_widget_load('comments');
        $facts['own_on'] = pg_comment_likes_page_decision(
            pg_comment_likes_page_widgets($read_on),
            pg_comments_page_facts($read_on)['blocks'],
            $page['page_type'],
            'pg_comment_own_switch');
    }

    $facts['review'] = pg_review_gate_applies($comment['item_type'], (int) $comment['item_id']);
    $facts['allow_new'] = pg_comments_allow_new($read_on, $comment['item_type'], (int) $comment['item_id'], $settings['allow_new']);
    // A page that holds comments for approval holds an edit too; those who
    // may edit the page publish their own.
    $facts['held'] = !$settings['auto_publish'] && !pg_page_edit_access($page['page_id'], $page['page_folder']);
    $facts['label'] = $settings['label'];

    return $facts;
}

/**
 * Saves the writer's new words: the message only, never the name, the
 * stars, the file or the comment answered. $held sets it back to waiting
 * for approval (a page that holds comments for approval), with no schedule;
 * a record's counters follow (pg_comment_refresh_record_info()). The writer
 * is written as the last to change it, which is the "Edited" mark. The
 * caller has asked pg_comment_own_refusal().
 *
 * @param array  $facts   pg_comment_own_facts()
 * @param string $message pg_comment_own_message(), not ''
 * @return bool
 */
function pg_comment_own_save($facts, $message)
{
    $comment = $facts['comment'];
    $set = "message = ?, last_modified_user_id = ?, last_modified_timestamp = UNIX_TIMESTAMP()";

    if (!empty($facts['held'])) {
        $set .= ", published = '0', publish_date_and_time = '0000-00-00 00:00:00', publish_cancel = '0'";
    }

    $done = (bool) db_q("UPDATE comments SET " . $set . " WHERE (id = ?) AND (created_user_id = ?)",
        array((string) $message, (string) (int) $facts['user_id'], (string) (int) $comment['id'], (string) (int) $facts['user_id']));

    // The moderators' bell line of the comment shows its words: it would
    // keep showing the ones the writer has just replaced.
    if ($done) {
        db_q("UPDATE notifications SET title = ? WHERE (comment_id = ?) AND (action = 'new_comment')",
            array(pg_comment_own_notification_title($message), (string) (int) $comment['id']));
    }

    if ($done && !empty($facts['held']) && ((string) $comment['published'] === '1')) {
        pg_comment_refresh_record_info((int) $comment['page_id'], (string) $comment['item_type'], (int) $comment['item_id']);
    }

    return $done;
}

/**
 * Deletes the writer's comment as a staff delete does (edit_comment.php):
 * its file when no other comment shares it, its likes, the row, its
 * notification, and a record's counters. Replies stay; they are drawn as
 * replies to a comment that is gone. The caller has asked
 * pg_comment_own_refusal().
 *
 * @param array $facts pg_comment_own_facts()
 * @return bool
 */
function pg_comment_own_delete($facts)
{
    $comment = $facts['comment'];
    $id = (string) (int) $comment['id'];
    $file_id = (string) (int) $comment['file_id'];
    $file_name = isset($comment['file_name']) ? (string) $comment['file_name'] : '';

    if (!pg_comment_likes_forget_ids(array((int) $id))) {
        return false;
    }

    $result = db_q("DELETE FROM comments WHERE (id = ?) AND (created_user_id = ?)", array($id, (string) (int) $facts['user_id']));

    if (!$result) {
        return false;
    }

    // A duplicated page's comments share their files.
    if (($file_id !== '0') && ($file_name !== '')
        && ((int) db_value("SELECT COUNT(*) FROM comments WHERE file_id = '" . $file_id . "'") === 0)
    ) {
        db_q("DELETE FROM files WHERE id = ?", array($file_id));
        @unlink(FILE_DIRECTORY_PATH . '/' . $file_name);
        pg_image_derivative_forget(array($file_id));
        log_activity(pg_log_lang(array('string' => 'file attachment ({var:1}) was deleted because a comment on page ({var:2}) was deleted',
            'vars' => array($file_name, get_page_name((int) $comment['page_id'])))));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/notification_records.php');
    pg_notification_delete_for_record('comment_id', (int) $id);
    pg_comment_refresh_record_info((int) $comment['page_id'], (string) $comment['item_type'], (int) $comment['item_id']);
    log_activity(pg_log_lang(array('string' => 'comment on page ({var:1}) was deleted', 'vars' => get_page_name((int) $comment['page_id']))));

    return true;
}

<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Deletes a page comment for good, with all that hangs on it, for the
 * Comments list's Delete Selected (delete_comments.php). It takes the same
 * steps as the comment screen's Delete (edit_comment.php): what one of them
 * learns to delete, the other needs too.
 *
 * Loaded by the screens that use it (require_once), not by functions.php.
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
 * The comment, its attachment unless another comment names the same file (a
 * duplicated page copies its comments), its likes, its bell lines, a
 * question's answers; then the record's comment counters and the product's
 * rating are worked out again. The caller has checked the user's right.
 *
 * @param array $comment a pg_comment_list_sql() row
 * @return bool false when the database refused
 */
function pg_comment_delete(array $comment)
{
    $id = (int) $comment['id'];
    $file_id = (int) ($comment['file_id'] ?? 0);
    $file_name = (string) ($comment['file_name'] ?? '');
    $page_id = (int) $comment['page_id'];

    if ($id < 1) {
        return false;
    }

    if ($file_name !== '') {
        $shared = db_q("SELECT id FROM comments WHERE (file_id = ?) AND (id != ?)", array((string) $file_id, (string) $id));

        if (!$shared) {
            return false;
        }

        if (mysqli_num_rows($shared) == 0) {
            if (!db_q("DELETE FROM files WHERE id = ?", array((string) $file_id))) {
                return false;
            }

            @unlink(FILE_DIRECTORY_PATH . '/' . $file_name);
            pg_image_derivative_forget(array($file_id));

            log_activity(lang(array('string'=>'file attachment ({var:1}) was deleted because a comment on page ({var:2}) was deleted','vars'=>array($file_name, get_page_name($page_id)))), $_SESSION['sessionusername']);
        }
    }

    // Its bell rows with their read marks and its likes, then the comment: a
    // request that ends on the way leaves nothing that only it leads to.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/notification_records.php');
    pg_notification_delete_for_record('comment_id', $id);

    if (!pg_comment_likes_forget_ids(array($id)) || !db_q("DELETE FROM comments WHERE id = ?", array((string) $id))) {
        return false;
    }

    // A question goes with its answer.
    if (($comment['kind'] ?? '') === 'question') {
        pg_product_question_delete_answers($id);
    }

    // A form record's comment count and newest comment, read by the form
    // lists (includes/fn/comments.php).
    pg_comment_refresh_record_info($page_id, $comment['item_type'], $comment['item_id']);

    // A deleted review moves its product's rating (includes/fn/reviews.php).
    pg_review_comment_changed($comment['item_type'], $comment['item_id']);

    log_activity(lang(array('string'=>'comment on page ({var:1}) was deleted','vars'=>get_page_name($page_id))), $_SESSION['sessionusername']);

    return true;
}

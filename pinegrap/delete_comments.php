<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Comments list's Delete Selected (view_comments.php): deletes the
 * comments picked there, each with the right its own screen asks.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
$user = validate_user();
validate_area_access($user, 'user');

validate_token_field();

include_once('liveform.class.php');
$liveform = new liveform('view_comments');

require_once(PG_FUNCTIONS_DIR . '/includes/forms/comment_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/comment_list_edit.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/comment_list.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/comment_delete.php');

// The comments picked, or the whole list by its condition less the
// exceptions: the rows not scrolled to yet are in it, the ones written after
// the list was counted are not.
$comment_ids = pg_comment_list_selected_ids($user, $_POST['selection'] ?? '');

if ($comment_ids === false) {
    output_error(lang('Query failed.'));
}

if ($comment_ids === null) {
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/bulk_result.php');
    output_error(h(pg_bulk_result_limit_text()) . ' <a href="javascript:history.go(-1);">' . lang('Go back') . '</a>.');
}

// A long selection is deleted to its end.
pg_time_limit(0);

$number_of_comments = 0;
$reviews_ready = pg_reviews_ready();
$questions_ready = pg_product_questions_ready();

foreach ($comment_ids as $comment_id) {
    // A comment deleted meanwhile (another tab, another user, an answer that
    // went with its question) is passed over, and so is one on a page the
    // user may not edit.
    $comment = db_item(pg_comment_list_sql('', $comment_id, $reviews_ready, $questions_ready));

    if (!$comment || !pg_page_edit_access($comment['page_id'], $comment['page_folder'])) {
        continue;
    }

    pg_comment_delete($comment) or output_error(lang('Query failed.'));
    $number_of_comments++;
}

if ($number_of_comments > 0) {
    $liveform->add_notice(lang(array('string' => '{var:1} comment(s) have been deleted.', 'vars' => pg_format_number($number_of_comments, 0))));
} else {
    $liveform->mark_error('', lang('No comments were deleted.'));
}

go(PATH . SOFTWARE_DIRECTORY . '/view_comments.php');

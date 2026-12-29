<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Comments list (view_comments.php) as the list table driver reads it
 * (includes/fn/list_table.php): one source for the screen, the driver's
 * list_table_rows action, the export and Delete Selected
 * (delete_comments.php).
 *
 * The list is picked, counted, searched and sorted over the comments, and
 * the whole rows (pg_comment_list_sql()) are read for a batch only: what a
 * comment is written under and how many answers it has is not worked out for
 * a row nobody scrolled to.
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
 * The list's filters, each checked: one sent as a list, a choice the screen
 * does not offer, or one of a site without its columns counts as not given.
 * Pure.
 *
 * @param mixed $input           'verified', 'questions'
 * @param bool  $reviews_ready   pg_reviews_ready()
 * @param bool  $questions_ready pg_product_questions_ready()
 * @return array verified, questions
 */
function pg_comment_list_filters($input, $reviews_ready, $questions_ready)
{
    $input = is_array($input) ? $input : array();
    $verified = $input['verified'] ?? '';
    $questions = $input['questions'] ?? '';

    return array(
        'verified' => ($reviews_ready && in_array($verified, array('yes', 'no'), true)) ? $verified : '',
        'questions' => ($questions_ready && in_array($questions, array('questions', 'unanswered'), true)) ? $questions : '',
    );
}

/**
 * What each column sorts by. The keys are the sort codes of the screen's
 * sort menu. Pure.
 *
 * @return array column key => SQL
 */
function pg_comment_list_sorts()
{
    return array(
        'name' => 'comments.name',
        'submitted' => 'comments.created_timestamp',
        'published' => 'comments.published',
        'rating' => 'comments.rating',
        'featured' => 'comments.featured',
        // As text: of a NOT NULL date column the servers may answer IS NULL
        // with the zero date, and the condition of the next batch asks IS
        // NULL (pg_list_table_keyset_where()), so the comments without a
        // schedule came again in every batch.
        'scheduled' => 'CAST(comments.publish_date_and_time AS CHAR)',
        'publish_cancel' => 'comments.publish_cancel',
    );
}

/**
 * The condition of the list: no reply to a form submission, the filters, and
 * the folders whose comments the user may see.
 *
 * @param array      $filters         pg_comment_list_filters()
 * @param bool       $questions_ready pg_product_questions_ready()
 * @param array|null $folder_ids      the folders the user may edit, null for
 *                                    every comment
 * @return string
 */
function pg_comment_list_where(array $filters, $questions_ready, $folder_ids)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_reply.php');

    $parts = array(
        pg_form_reply_out_sql(),
        pg_review_verified_filter_sql($filters['verified']),
        pg_product_question_filter_sql($filters['questions'], $questions_ready),
    );

    if ($folder_ids !== null) {
        $parts[] = pg_page_judged_folder_sql($folder_ids);
    }

    return '(' . implode(') AND (', array_filter($parts, 'strlen')) . ')';
}

/**
 * What the search box looks in: the words a row shows. The name, the whole
 * message, what the comment is written under (else its page) and who was
 * signed in are read as they are stored; the marks and the stars by the words
 * they are shown with.
 *
 * @param bool  $reviews_ready   pg_reviews_ready()
 * @param bool  $questions_ready pg_product_questions_ready()
 * @param array $bin_folders     folder ids of the Recycle Bin
 * @return array columns, labels, as pg_list_table_source() takes them
 */
function pg_comment_list_search($reviews_ready, $questions_ready, array $bin_folders)
{
    $stars = array();

    for ($rating = 1; $rating <= 5; $rating++) {
        $stars[(string) $rating] = lang(array('string' => 'Rated {var:1} out of 5', 'vars' => array((string) $rating)));
    }

    $labels = array(
        array('expr' => "(comments.name IN ('', 'Anonymous'))", 'labels' => array('1' => lang('Anonymous'))),
        array('expr' => 'comments.rating', 'labels' => $stars),
    );

    if ($reviews_ready) {
        $labels[] = array('expr' => '(comments.verified_order_id > 0)', 'labels' => array('1' => lang('Verified purchase')));
    }

    if ($questions_ready) {
        $labels[] = array(
            'expr' => "(CASE WHEN " . pg_product_question_unanswered_sql() . " THEN 'unanswered' ELSE comments.kind END)",
            'labels' => array(
                'unanswered' => pg_product_question_badge('question', false),
                'question' => pg_product_question_badge('question', true),
                'answer' => pg_product_question_badge('answer', false),
            ),
        );
    }

    if ($bin_folders) {
        $labels[] = array('expr' => '(page.page_folder IN (' . implode(', ', array_map('intval', $bin_folders)) . '))', 'labels' => array('1' => lang('In the Recycle Bin')));
    }

    return array(
        'columns' => array(
            'comments.name',
            'comments.message',
            // One reading of the subject a comment: NULLIF() would run it again.
            'COALESCE(' . pg_comment_subject_sql() . ', page.page_name)',
            'user.user_username',
        ),
        'labels' => $labels,
    );
}

/**
 * The rows of a batch, in the order given: the whole records are read here,
 * and the folder that decides about each one's page is asked again, once a
 * folder.
 *
 * @param array $ids             comment ids
 * @param array $quick_edit      pg_comment_quick_edit_columns()
 * @param array $bin_folders     folder ids of the Recycle Bin
 * @param bool  $reviews_ready   pg_reviews_ready()
 * @param bool  $questions_ready pg_product_questions_ready()
 * @return array rows as the list table driver takes them
 */
function pg_comment_list_rows(array $ids, array $quick_edit, array $bin_folders, $reviews_ready, $questions_ready)
{
    if (!$ids) {
        return array();
    }

    $comments = array();

    foreach ((array) db_items(pg_comment_list_sql('', $ids, $reviews_ready, $questions_ready)) as $comment) {
        $comments[(int) $comment['id']] = $comment;
    }

    $bin_folders = array_flip($bin_folders);
    $may_edit = array();
    // A draft's comments are judged by the folder it is published to.
    $judged = pg_page_draft_judged_folders();
    $rows = array();

    foreach ($ids as $id) {
        // Deleted between the two reads.
        if (!isset($comments[(int) $id])) {
            continue;
        }

        $comment = $comments[(int) $id];
        $folder = (string) ($judged[(int) $comment['page_id']] ?? $comment['page_folder']);

        if (!isset($may_edit[$folder])) {
            $may_edit[$folder] = (check_edit_access($folder) == true);
        }

        if ($may_edit[$folder]) {
            $rows[] = array('id' => (int) $id, 'cells' => pg_comment_list_cells($comment, $quick_edit, $bin_folders));
        }
    }

    return $rows;
}

/**
 * The Comments list for the list table driver. The screen's gate is the
 * source's (validate_area_access($user, 'user')), asked again on every batch,
 * and so are the folders the user may edit.
 *
 * @param array $user   the signed-in user
 * @param mixed $params 'verified', 'questions': the filters
 * @return array|null pg_list_table_source(), or null when the user may not
 *                    open the list
 */
function pg_comment_list_source($user, $params)
{
    if (!isset($user['role'], $user['id']) || !is_numeric($user['role']) || ((int) $user['role'] > 3)
        || (((int) $user['role'] === 3) && !no_acl_check($user['id']))) {
        return null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/forms/comment_form.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/comment_list_edit.php');

    $reviews_ready = pg_reviews_ready();
    $questions_ready = pg_product_questions_ready();
    $filters = pg_comment_list_filters($params, $reviews_ready, $questions_ready);
    $folder_ids = ((int) $user['role'] < 3) ? null : get_folders_that_user_has_access_to($user['id']);
    $bin_folders = array_map('intval', (array) pg_recycle_bin_folder_ids());
    $quick_edit = pg_comment_quick_edit_columns();
    $columns = pg_comment_list_columns(true);

    foreach (pg_comment_list_sorts() as $key => $sql) {
        $columns[$key]['sort'] = $sql;
    }

    return pg_list_table_source(array(
        'list' => 'view_comments',
        'records' => 'comment',
        'columns' => $columns,
        'from' => 'comments
            LEFT JOIN page ON page.page_id = comments.page_id
            LEFT JOIN user ON user.user_id = comments.created_user_id',
        'where' => pg_comment_list_where($filters, $questions_ready, $folder_ids),
        'id' => 'comments.id',
        'search' => pg_comment_list_search($reviews_ready, $questions_ready, $bin_folders),
        'levels' => pg_list_state('view_comments', pg_list_table_sort_columns(pg_list_table_columns($columns)), array('sort' => 'submitted', 'order' => 'desc'))['sorts'],
        // No 'created': an imported comment keeps the day it was written, so
        // only the highest id counted tells the comments that came after.
        'rows' => function ($records) use ($quick_edit, $bin_folders, $reviews_ready, $questions_ready) {
            return pg_comment_list_rows(array_column($records, 'pg_lt_id'), $quick_edit, $bin_folders, $reviews_ready, $questions_ready);
        },
        'params_out' => $filters,
        'edit' => array('url' => 'view_comments.php', 'columns' => $quick_edit),
    ));
}

/**
 * The comments Delete Selected acts on: the selection the list posted, read
 * with the list's own query and the user's rights. The whole list carries its
 * filters itself; comments picked one by one are read without them, so one
 * answered meanwhile is still the one picked.
 *
 * @param array $user      the signed-in user
 * @param mixed $selection the posted selection, JSON
 *                         (pg_list_table_selection_parse())
 * @return array|false|null comment ids (empty when nothing or nothing
 *                          reachable was selected), false when the query
 *                          failed, null when the selection holds more than
 *                          PG_LIST_SELECTION_MAX comments
 */
function pg_comment_list_selected_ids($user, $selection)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');

    $selection = pg_list_table_selection_parse(is_string($selection) ? json_decode($selection, true) : null, time());

    if ($selection === null) {
        return array();
    }

    $source = pg_comment_list_source($user, ($selection['mode'] === 'condition') ? $selection['params'] : array());

    if ($source === null) {
        return array();
    }

    $selected = pg_list_table_selected_ids($source, $selection);

    if ($selected === false) {
        return false;
    }

    return $selected['more'] ? null : $selected['ids'];
}

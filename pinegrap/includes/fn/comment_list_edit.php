<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Comments list (view_comments.php) and its quick edit: every
 * value the comment screen (edit_comment.php) changes is a field,
 * checked and written by that screen's own form code
 * (includes/forms/comment_form.php).
 *
 * Loaded where it is needed (require_once), not by functions.php; it needs
 * includes/forms/comment_form.php.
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
 * The quick edit fields. The schedule is typed in the site's date and time
 * format, as on the screen; the screen's checks read it. Pure but for
 * lang().
 *
 * @return array field => definition
 */
function pg_comment_quick_edit_columns()
{
    $yes_no = array('1' => lang('Yes'), '0' => lang('No'));
    $ratings = array('0' => lang('None'));

    for ($stars = 1; $stars <= 5; $stars++) {
        $ratings[(string) $stars] = lang(array('string' => 'Rated {var:1} out of 5', 'vars' => array((string) $stars)));
    }

    return array(
        'name' => array('type' => 'text', 'label' => lang('Name'), 'max' => 100),
        'message' => array('type' => 'textarea', 'label' => lang('Message'), 'required' => true),
        'published' => array('type' => 'select', 'label' => lang('Published'), 'options' => $yes_no),
        'featured' => array('type' => 'select', 'label' => lang('Featured'), 'options' => $yes_no),
        'scheduled' => array('type' => 'text', 'label' => lang('Scheduled for'), 'max' => 19),
        'publish_cancel' => array('type' => 'select', 'label' => lang('Cancel on a new comment'), 'options' => $yes_no),
        'rating' => array('type' => 'select', 'label' => lang('Rating'), 'options' => $ratings),
    );
}

/**
 * The list's columns; each one the screen changes is editable (the message
 * over several lines). The store's reply and a question's answer are not
 * list columns; they stay on the comment screen.
 *
 * A phone's card shows the first four after the name: the words and when
 * they were sent stand before the switches, which are empty on most rows.
 *
 * @param bool $edit whether the list has quick edit
 * @return array key => spec, as pg_list_table_printed() takes them
 */
function pg_comment_list_columns($edit)
{
    $columns = array(
        'name' => array('heading' => lang('Name'), 'editable' => 'text'),
        'message' => array('heading' => lang('Message'), 'sortable' => false, 'editable' => 'textarea'),
        'submitted' => array('heading' => lang('Submitted'), 'kind' => 'date'),
        'published' => array('heading' => lang('Published'), 'kind' => 'check', 'editable' => 'select'),
        'rating' => array('heading' => lang('Rating'), 'editable' => 'select'),
        'featured' => array('heading' => lang('Featured'), 'kind' => 'check', 'editable' => 'select'),
        'scheduled' => array('heading' => lang('Scheduled for'), 'kind' => 'date', 'editable' => 'text'),
        'publish_cancel' => array('heading' => lang('Cancel on a new comment'), 'kind' => 'check', 'editable' => 'select'),
        'go' => array('heading' => lang('Go To Comment'), 'kind' => 'actions'),
    );

    if (!$edit) {
        foreach ($columns as $key => $column) {
            unset($columns[$key]['editable']);
        }
    }

    return $columns;
}

/**
 * What a comment is written under on a page that draws many items, as a
 * SELECT expression over `comments`: the title of a form's record (its
 * first Title field with a value), the name of a product, a product group
 * or a calendar event; NULL for a comment on the page itself and for an
 * empty name. Pure.
 *
 * @return string
 */
function pg_comment_subject_sql()
{
    return "(CASE comments.item_type
                WHEN 'submitted_form' THEN (
                    SELECT form_data.data FROM form_data
                    INNER JOIN form_fields ON form_fields.id = form_data.form_field_id
                    WHERE (form_data.form_id = comments.item_id) AND (form_fields.rss_field = 'title') AND (form_data.data != '')
                    ORDER BY form_fields.sort_order, form_data.id LIMIT 1)
                WHEN 'product' THEN (SELECT NULLIF(IF(products.short_description != '', products.short_description, products.name), '') FROM products WHERE products.id = comments.item_id)
                WHEN 'product_group' THEN (SELECT NULLIF(IF(product_groups.short_description != '', product_groups.short_description, product_groups.name), '') FROM product_groups WHERE product_groups.id = comments.item_id)
                WHEN 'calendar_event' THEN (SELECT NULLIF(calendar_events.name, '') FROM calendar_events WHERE calendar_events.id = comments.item_id)
                ELSE NULL END)";
}

/**
 * The words a panel screen names a comment's place with: what it is written
 * under (pg_comment_subject_sql(), the row's `subject`), else its page.
 * Plain text. Pure.
 *
 * @param array $comment subject, page_name, page_id
 * @return string
 */
function pg_comment_subject_label(array $comment)
{
    $subject = trim((string) preg_replace('/\s+/u', ' ', (string) ($comment['subject'] ?? '')));

    return ($subject !== '') ? $subject : pg_comment_page_label($comment['page_name'] ?? '', $comment['page_id'] ?? 0);
}

/**
 * The list's query, without its ORDER BY.
 *
 * The answers are counted in one grouped read joined to the comments, never
 * by a subquery per comment: while every answer_of is 0, MySQL judges
 * idx_answer_of useless and reads the whole table for each run of such a
 * subquery. answer_of > 0 keeps the grouped read to the answers.
 *
 * @param string    $where           a WHERE clause, '' for none
 * @param int|array $id              one comment only, or a list of ids (the
 *                                   batch the list shows; an empty one is no
 *                                   comment), 0 for all; with an id $where is
 *                                   ignored and only its answers are counted
 * @param bool      $reviews_ready   pg_reviews_ready()
 * @param bool      $questions_ready pg_product_questions_ready()
 * @return string
 */
function pg_comment_list_sql($where, $id, $reviews_ready, $questions_ready)
{
    $answers_of = '> 0';

    if (is_array($id)) {
        $answers_of = 'IN (' . ($id ? implode(', ', array_map('intval', $id)) : 'NULL') . ')';
        $where = 'WHERE comments.id ' . $answers_of;
    } elseif ((int) $id > 0) {
        $answers_of = "= '" . (int) $id . "'";
        $where = 'WHERE comments.id ' . $answers_of;
    }

    // A reply to a form submission (page_id 0) belongs to Edit Submitted
    // Form alone: never listed here, and answered by id as a comment that
    // does not exist.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_reply.php');

    $where = trim((string) $where);
    $where = ($where === '')
        ? 'WHERE ' . pg_form_reply_out_sql()
        : 'WHERE ' . pg_form_reply_out_sql() . ' AND (' . preg_replace('/^WHERE\s+/i', '', $where) . ')';

    return "SELECT
            comments.id,
            comments.page_id,
            comments.item_id,
            comments.item_type,
            " . pg_comment_subject_sql() . " AS subject,
            comments.name,
            comments.message,
            comments.rating,
            files.id AS file_id,
            files.name AS file_name,
            files.size AS file_size,
            comments.published,
            comments.publish_date_and_time,
            comments.publish_cancel,
            comments.featured,
            comments.created_user_id,
            page.page_name,
            page.page_type,
            page.page_folder,
            page.comments_submitter_email_page_id,
            page.comments_watcher_email_page_id,
            page.comments_rating AS comments_rating,
            user.user_username AS created_username,
            forms.reference_code AS reference_code,
            forms.user_id AS submitter_user_id,
            product_groups.address_name AS product_group_address_name,
            products.address_name AS product_address_name,
            " . ($reviews_ready ? "comments.verified_order_id," : "0 AS verified_order_id,") . "
            " . ($questions_ready
                ? "comments.kind, COALESCE(answer_counts.answers, 0) AS answer_count,"
                : "'comment' AS kind, 0 AS answer_count,") . "
            comments.created_timestamp
        FROM comments
        LEFT JOIN forms ON forms.id = comments.item_id
        LEFT JOIN product_groups ON product_groups.id = comments.item_id
        LEFT JOIN products ON products.id = comments.item_id
        LEFT JOIN files ON comments.file_id = files.id
        LEFT JOIN page ON page.page_id = comments.page_id
        LEFT JOIN user ON comments.created_user_id = user.user_id
        " . ($questions_ready
            ? "LEFT JOIN (SELECT answers.answer_of, COUNT(*) AS answers
                FROM comments AS answers
                WHERE (answers.answer_of " . $answers_of . ") AND (answers.kind = 'answer')
                GROUP BY answers.answer_of) AS answer_counts ON answer_counts.answer_of = comments.id
        "
            : '') . $where;
}

/**
 * The fields a comment's row offers: the cancel switch only while the
 * comment is scheduled (the screen shows it only then), the rating only
 * while its page rates comments and the comment is no product question or
 * answer (pg_comment_form_rates(), as the screen draws the stars), and
 * neither the message nor the rating of a verified review. Pure.
 *
 * @param array $comment    pg_comment_list_sql() row
 * @param array $quick_edit field => definition, empty for none
 * @return array field => definition
 */
function pg_comment_quick_row_fields(array $comment, array $quick_edit)
{
    if (pg_comment_form_publish_state($comment) !== 'schedule') {
        unset($quick_edit['publish_cancel']);
    }

    if (!pg_comment_form_rates($comment['comments_rating'] ?? null, $comment['kind'] ?? null)) {
        unset($quick_edit['rating']);
    }

    // A verified buyer's stars and words are theirs (pg_comment_review_locked()).
    if (pg_comment_review_locked($comment['verified_order_id'] ?? 0)) {
        unset($quick_edit['message'], $quick_edit['rating']);
    }

    return $quick_edit;
}

/**
 * The value a comment's field opens with: the stored value; the schedule in
 * the site's date and time format, as the screen shows it. Pure but for the
 * site's date format.
 *
 * @param string $field a pg_comment_quick_edit_columns() field
 * @param array  $comment
 * @return string
 */
function pg_comment_quick_value($field, array $comment)
{
    switch ($field) {
        case 'published':
        case 'featured':
        case 'publish_cancel':
            return ((string) ($comment[$field] ?? '') === '1') ? '1' : '0';

        case 'scheduled':
            return (pg_comment_form_publish_state($comment) === 'schedule')
                ? (string) prepare_form_data_for_output($comment['publish_date_and_time'], 'date and time', false)
                : '';

        case 'rating':
            return (string) pg_comment_rating_value($comment['rating'] ?? 0);
    }

    return (string) ($comment[$field] ?? '');
}

/**
 * The edit screen's form values for a change made on the list: the stored
 * comment as the screen opens it, with the one change. Published Yes
 * publishes now; No takes a published comment off the site and leaves a
 * scheduled one scheduled. A date schedules the comment (a newer comment
 * cancels it unless it was scheduled without that); an empty date takes a
 * scheduled comment off the schedule. Pure but for the site's date format.
 *
 * @param array  $comment pg_comment_list_sql() row
 * @param string $field
 * @param mixed  $value   pg_list_edit_request()'s value
 * @return array field => value
 */
function pg_comment_quick_form_values(array $comment, $field, $value)
{
    $state = pg_comment_form_publish_state($comment);
    $value = (string) $value;

    $values = array(
        'name' => (string) $comment['name'],
        'message' => (string) $comment['message'],
        'rating' => pg_comment_quick_value('rating', $comment),
        'publish' => $state,
        'publish_date_and_time' => pg_comment_quick_value('scheduled', $comment),
        'publish_cancel' => ((string) $comment['publish_cancel'] === '1') ? '1' : '',
        'featured' => ((string) $comment['featured'] === '1') ? '1' : '',
    );

    switch ($field) {
        case 'name':
        case 'message':
        case 'rating':
            $values[$field] = $value;
            break;

        case 'featured':
        case 'publish_cancel':
            $values[$field] = ($value === '1') ? '1' : '';
            break;

        case 'published':
            if ($value === '1') {
                $values['publish'] = 'published';
            } elseif ($state === 'published') {
                $values['publish'] = 'not_published';
            }

            break;

        case 'scheduled':
            if ($value !== '') {
                $values['publish'] = 'schedule';
                $values['publish_date_and_time'] = $value;

                if ($state !== 'schedule') {
                    $values['publish_cancel'] = '1';
                }
            } elseif ($state === 'schedule') {
                $values['publish'] = 'not_published';
            }

            break;
    }

    return $values;
}

/**
 * A comment's cells on the list, with their quick edit attributes.
 *
 * @param array $comment     pg_comment_list_sql() row
 * @param array $quick_edit  field => definition, empty for none
 * @param array $bin_folders folder id => anything, the Recycle Bin's folders
 * @return array key => pg_list_cell()
 */
function pg_comment_list_cells(array $comment, array $quick_edit, array $bin_folders = array())
{
    $id = (int) $comment['id'];
    $fields = pg_comment_quick_row_fields($comment, $quick_edit);
    $binned = isset($bin_folders[(int) $comment['page_folder']]);

    $attributes = function ($field, array $more = array()) use ($comment, $fields, $id) {
        return $more + pg_list_edit_cell_attributes($fields, $field, $id, pg_comment_quick_value($field, $comment));
    };

    $check = function ($field) use ($comment, $attributes) {
        $cell = pg_list_table_check_cell((string) $comment[$field] === '1');

        return pg_list_cell($cell['html'], $cell['class'], $attributes($field, $cell['attributes']));
    };

    $scheduled = pg_comment_quick_value('scheduled', $comment);

    // The comment's place on the site, when it has one. A page in the
    // Recycle Bin is not on the site: no address to go to.
    $path = $binned ? '' : pg_comment_site_path((string) ($comment['page_name'] ?? ''), $comment);
    $go = ($path === '') ? '' : '<a class="btn btn-sm btn-text theme-secondary" href="' . h(OUTPUT_PATH . $path . '#c-' . $id) . '" title="' . h(lang('Go To Comment')) . '" aria-label="' . h(lang('Go To Comment')) . '"><i class="bi bi-link" aria-hidden="true"></i></a>';

    $kind = (string) ($comment['kind'] ?? 'comment');
    $name = pg_comment_list_name($comment['name'])
        . ((int) $comment['verified_order_id'] > 0 ? ' <span class="badge theme-success fw-light">' . h(lang('Verified purchase')) . '</span>' : '')
        . ($kind !== 'comment' ? ' <span class="badge ' . ((($kind === 'question') && ((int) $comment['answer_count'] === 0)) ? 'theme-warning' : 'theme-secondary') . ' fw-light">' . h(pg_product_question_badge($kind, (int) $comment['answer_count'] > 0)) . '</span>' : '')
        . ($binned ? ' <span class="badge theme-secondary fw-light">' . h(lang('In the Recycle Bin')) . '</span>' : '');

    // The article, product or page the comment stands under, so a letter can
    // be judged without opening it.
    $about = pg_comment_subject_label($comment);
    $about = ($about === '') ? '' : '<div class="small fg-secondary">' . h(truncate($about, 30, '...')) . '</div>';

    $rating = pg_comment_rating_value($comment['rating'] ?? 0);
    $output_rating = ($rating > 0)
        ? '<span aria-hidden="true">' . str_repeat('★', $rating) . '</span><span class="visually-hidden">' . h(lang(array('string' => 'Rated {var:1} out of 5', 'vars' => array((string) $rating)))) . '</span>'
        : '';

    $photo = pg_comment_image_thumbnail_html($comment['file_name'] ?? '', 50, 'float-start me-2', 'width: 50px; height: 50px; object-fit: cover', 320);

    return array(
        'name' => pg_list_cell_export(pg_list_cell('<a href="edit_comment.php?id=' . $id . '" data-pg-open>' . $name . '</a>' . $about, 'align-middle', $attributes('name')), 'text', html_entity_decode(strip_tags($name), ENT_QUOTES, 'UTF-8')),
        'published' => $check('published'),
        'featured' => $check('featured'),
        'scheduled' => pg_list_cell_export(pg_list_cell(($scheduled === '') ? '' : '<span class="badge theme-primary fw-light">' . h($scheduled) . '</span>', 'align-middle', $attributes('scheduled', array('data-pg-sort-value' => ($scheduled === '') ? '' : (string) $comment['publish_date_and_time']))), 'datetime', ($scheduled === '') ? null : (string) $comment['publish_date_and_time']),
        'publish_cancel' => $check('publish_cancel'),
        'rating' => pg_list_cell($output_rating, 'align-middle text-nowrap', $attributes('rating', array('data-pg-sort-value' => $rating))),
        'message' => pg_list_cell($photo . '<p class="mb-0" dir="auto">' . h(truncate($comment['message'], 84, '...')) . '</p>', 'align-middle', $attributes('message')),
        'submitted' => pg_list_table_when_cell($comment['created_timestamp'], $comment['created_username'] ?? ''),
        'go' => pg_list_cell($go),
    );
}

/**
 * The quick edit answer from a comment read again: the edited cell and
 * every other cell of the row (publishing clears the schedule, the cancel
 * switch comes and goes with it), each with the value its field opens with.
 *
 * @param array  $cells pg_comment_list_cells()
 * @param string $field the edited cell's column
 * @return array
 */
function pg_comment_quick_saved(array $cells, $field)
{
    $view = function ($cell) {
        $out = array('html' => $cell['html'], 'class' => $cell['class']);

        if (isset($cell['attributes']['data-pg-edit-value'])) {
            $out['value'] = (string) $cell['attributes']['data-pg-edit-value'];
        }

        // The browser sorts the printed rows by this value, so a changed
        // row has to carry its new one.
        if (isset($cell['attributes']['data-pg-sort-value'])) {
            $out['sort'] = (string) $cell['attributes']['data-pg-sort-value'];
        }

        return $out;
    };

    $answer = array('ok' => true) + $view($cells[$field]);
    $answer['value'] = $answer['value'] ?? '';
    $answer['cells'] = array();

    foreach ($cells as $key => $cell) {
        if ($key !== $field) {
            $answer['cells'][$key] = $view($cell);
        }
    }

    return $answer;
}

/**
 * Writes one value changed on the list through the comment screen's own
 * check and save, with the screen's rights (the page's folder editable by
 * the user) and what a save there sets off: the record's comment info, the
 * e-mails for a comment just published, the product's rating.
 *
 * @param int    $id
 * @param string $field a pg_comment_quick_edit_columns() field
 * @param mixed  $value pg_list_edit_request()'s value
 * @param array  $user  validate_user()
 * @param array  $quick_edit
 * @return array the answer for pg_list_edit_reply()
 */
function pg_comment_quick_update($id, $field, $value, array $user, array $quick_edit)
{
    $refuse = function ($message) {
        return array('ok' => false, 'code' => 'invalid', 'message' => (string) $message);
    };

    $reviews_ready = pg_reviews_ready();
    $questions_ready = pg_product_questions_ready();
    $comment = db_item(pg_comment_list_sql('', $id, $reviews_ready, $questions_ready));

    if (!$comment) {
        return $refuse(lang('Record not found.'));
    }

    if (!pg_page_edit_access($comment['page_id'], $comment['page_folder'])) {
        return array('ok' => false, 'code' => 'denied', 'message' => lang('Access denied.'));
    }

    if (!isset(pg_comment_quick_row_fields($comment, $quick_edit)[$field])) {
        return $refuse(lang('This column cannot be changed here.'));
    }

    $form = new liveform('comment_quick_edit');
    $form->remove_form();

    foreach (pg_comment_quick_form_values($comment, $field, $value) as $form_field => $form_value) {
        $form->assign_field_value($form_field, $form_value);
    }

    pg_comment_form_validate($form, pg_comment_review_locked($comment['verified_order_id'] ?? 0));

    if ($form->check_form_errors()) {
        $messages = array_values(array_filter($form->field_error_texts(), 'strlen'));
        $form->remove_form();

        return $refuse($messages ? $messages[0] : lang('The value could not be saved.'));
    }

    $columns = array(
        'name' => (string) $form->get_field_value('name'),
        'message' => (string) $form->get_field_value('message'),
        'featured' => (string) $form->get_field_value('featured'),
    ) + pg_comment_form_publish_columns($form);

    if (pg_comment_form_rates($comment['comments_rating'], $comment['kind'] ?? null)) {
        $columns['rating'] = (string) pg_comment_rating_value($form->get_field_value('rating'));
    }

    $form->remove_form();

    if (!pg_comment_form_save($id, $columns, (int) $user['id'])) {
        return $refuse(lang('The value could not be saved.'));
    }

    log_activity(lang(array('string' => 'comment on page ({var:1}) was modified', 'vars' => array((string) $comment['page_name']))), $_SESSION['sessionusername'] ?? '');

    pg_comment_form_after_save($comment, $columns['published']);
    pg_review_comment_changed($comment['item_type'], $comment['item_id']);

    $row = db_item(pg_comment_list_sql('', $id, $reviews_ready, $questions_ready));

    if (!$row) {
        return array('ok' => true, 'value' => (string) $value);
    }

    $bin_folders = array_flip(array_map('intval', (array) pg_recycle_bin_folder_ids()));

    return pg_comment_quick_saved(pg_comment_list_cells($row, $quick_edit, $bin_folders), $field);
}

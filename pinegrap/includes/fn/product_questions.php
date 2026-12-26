<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Product questions on the comments system: a visitor's question about a
 * product and the staff answer to it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A module of functions.php: product questions.
//
// A question is a comment of kind 'question' on a product's thread (the
// thread a product review sits on: item_type 'product', or a product group
// sold as one product with options). The staff answer is a comment of kind
// 'answer' on the same thread whose answer_of and parent_id name the
// question, so the threaded comments widget draws it under the question.
// Every other comment is kind 'comment'. A question needs no purchase, carries
// no stars and counts in no rating; its verified_order_id stays 0, so the
// verified-only review list never shows it.
//
// Nothing here does anything until the 11.0.148 columns exist.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * Whether comments.kind and comments.answer_of are there (2026.11.0,
 * 11.0.148). False before the step has run, since files land before the
 * upgrade, and without a connection.
 *
 * @return bool
 */
function pg_product_questions_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = function_exists('pg_schema_has') && pg_schema_has('comments', 'kind') && pg_schema_has('comments', 'answer_of');
    }

    return $ready;
}

/**
 * The kind a post on add_comment.php stores. Pure.
 *
 * 'comment' unless the columns are there, the thread is a product's (the
 * review thread) and the form posted kind 'question'. Then staff answering a
 * question write its 'answer'; a reply to a review stays a 'comment'; any
 * other post is a 'question'.
 *
 * @param mixed  $posted         the posted kind
 * @param bool   $product_thread pg_review_gate_applies() for the thread
 * @param bool   $ready          pg_product_questions_ready()
 * @param bool   $staff          the writer may edit the page
 * @param string $parent_kind    the kind of the comment answered, '' for none
 * @return string 'comment', 'question' or 'answer'
 */
function pg_product_question_post_kind($posted, $product_thread, $ready, $staff, $parent_kind)
{
    if (!$ready || !$product_thread || !is_string($posted) || ($posted !== 'question')) {
        return 'comment';
    }

    if ($parent_kind === 'comment') {
        return 'comment';
    }

    if ($staff && ($parent_kind === 'question')) {
        return 'answer';
    }

    return 'question';
}

/**
 * Whether a comment of $kind may be stored as a reply to a comment of
 * $parent_kind ('' when it answers none). Pure.
 *
 * Staff's answer goes under a question, and only there; a question is never
 * a reply; a comment never answers a question or an answer. The widgets
 * offer no other reply (pg_product_question_reply_fits()), so anything else
 * is a forged or stale post: a visitor's "question" under another question
 * would be drawn nested under it as if it answered it, and a review under a
 * question would hang in the reviews list without its comment.
 *
 * @param string $kind        pg_product_question_post_kind()
 * @param string $parent_kind pg_product_question_state()'s kind of the comment answered, '' for none
 * @return bool
 */
function pg_product_question_parent_fits($kind, $parent_kind)
{
    if ($kind === 'answer') {
        return $parent_kind === 'question';
    }

    if ($parent_kind === '') {
        return true;
    }

    if ($kind === 'question') {
        return false;
    }

    return !in_array($parent_kind, array('question', 'answer'), true);
}

/**
 * The session slot and the page anchor of a comment form, by the kind it
 * posts. Pure.
 *
 * A product page places a reviews widget and a questions widget, each with
 * a form posting to add_comment.php. The questions form posts kind
 * 'question' and keeps its refused state under 'add_question' and its anchor
 * 'software_add_question', so neither widget prints, refills or uses up the
 * other's refused post, and a reply link or a refusal opens the form that
 * posts it. Every other form keeps 'add_comment' / 'software_add_comment'.
 *
 * @param mixed $kind the posted kind
 * @return array 'state' (the liveform name) and 'anchor' (the form's id)
 */
function pg_product_question_form_names($kind)
{
    if (is_string($kind) && ($kind === 'question')) {
        return array('state' => 'add_question', 'anchor' => 'software_add_question');
    }

    return array('state' => 'add_comment', 'anchor' => 'software_add_comment');
}

/**
 * The page parameter and the anchor of a comments widget's list, by what
 * it shows. Pure.
 *
 * A product page places a reviews widget and a questions widget: the
 * questions widget pages at ?questions_page= and its links land on
 * #software_questions, so paging one list never moves the other and each
 * page link comes back to the list it pages. Every other widget keeps
 * ?comments_page= and #software_comments.
 *
 * @param bool $questions the widget shows questions
 * @return array 'page' (the query parameter) and 'anchor' (the list's id)
 */
function pg_product_question_list_names($questions)
{
    if ($questions === true) {
        return array('page' => 'questions_page', 'anchor' => 'software_questions');
    }

    return array('page' => 'comments_page', 'anchor' => 'software_comments');
}

/**
 * Whether a widget's form may answer a comment of this kind. Pure.
 *
 * The questions widget answers only a question (its form posts kind
 * 'question', stored as the answer); the reviews widget never a question or
 * an answer, which its list does not show and its form would store as a
 * plain comment.
 *
 * @param bool   $questions   the widget shows questions
 * @param string $parent_kind pg_product_question_state()'s kind of the comment answered
 * @return bool
 */
function pg_product_question_reply_fits($questions, $parent_kind)
{
    if ($questions) {
        return $parent_kind === 'question';
    }

    return !in_array($parent_kind, array('question', 'answer'), true);
}

/**
 * What a comments widget shows, from its Display setting. Pure.
 *
 * @param mixed $cfg the widget's config
 * @return string 'comments' or 'questions'
 */
function pg_product_question_widget_shows($cfg)
{
    return (is_array($cfg) && isset($cfg['shows']) && ($cfg['shows'] === 'questions')) ? 'questions' : 'comments';
}

/**
 * The SQL filter of the kinds a thread read keeps. Pure.
 *
 * 'questions': the questions and their answers; 'comments': everything but
 * those; anything else, or before the columns: no filter.
 *
 * @param mixed $shows
 * @param bool  $ready
 * @return string
 */
function pg_product_question_kind_sql($shows, $ready)
{
    if (!$ready) {
        return '';
    }

    if ($shows === 'questions') {
        return " AND (comments.kind IN ('question', 'answer'))";
    }

    if ($shows === 'comments') {
        return " AND (comments.kind = 'comment')";
    }

    return '';
}

/**
 * The SQL condition of a question that has no answer yet, for a query on
 * comments. The answered questions are read once: MySQL 5.7 runs a NOT EXISTS
 * on answer_of for each question, over the whole table while no question has
 * an answer. Pure.
 *
 * @return string
 */
function pg_product_question_unanswered_sql()
{
    return "(comments.kind = 'question') AND (comments.id NOT IN (SELECT answers.answer_of FROM comments AS answers WHERE (answers.answer_of > 0) AND (answers.kind = 'answer')))";
}

/**
 * The Comments screen's kind filter as SQL, '' for every comment. Pure.
 *
 * @param mixed $filter 'questions' (every question), 'unanswered'
 * @param bool  $ready
 * @return string
 */
function pg_product_question_filter_sql($filter, $ready)
{
    if (!$ready) {
        return '';
    }

    if ($filter === 'questions') {
        return "(comments.kind = 'question')";
    }

    if ($filter === 'unanswered') {
        return pg_product_question_unanswered_sql();
    }

    return '';
}

/**
 * The thread's rows split by kind. Pure.
 *
 * 'comments' keeps the rows of kind 'comment' (a row without a kind is one)
 * in the order read; 'questions' each question in the order read with its
 * answers (answer_of naming it) in the order read; an answer whose question
 * is not among the rows is left out.
 *
 * @param mixed $rows
 * @return array 'comments' (rows), 'questions' (list of array('row', 'answers'))
 */
function pg_product_question_split($rows)
{
    $comments = array();
    $questions = array();
    $answers = array();

    foreach ((is_array($rows) ? $rows : array()) as $row) {
        if (!is_array($row)) {
            continue;
        }

        $kind = (isset($row['kind']) && is_string($row['kind'])) ? $row['kind'] : 'comment';
        $id = _pg_comments_row_int($row, 'id');

        if ($kind === 'question') {
            if ($id > 0) {
                $questions[$id] = array('row' => $row, 'answers' => array());
            }
        } elseif ($kind === 'answer') {
            $answers[] = $row;
        } else {
            $comments[] = $row;
        }
    }

    foreach ($answers as $row) {
        $of = _pg_comments_row_int($row, 'answer_of');

        if (isset($questions[$of])) {
            $questions[$of]['answers'][] = $row;
        }
    }

    return array('comments' => $comments, 'questions' => array_values($questions));
}

/**
 * The rows without the answers whose question is not among them. Pure.
 *
 * A threaded read draws a reply whose comment it did not read at the top
 * level, so the answer to a question the reader may not see (held back, not
 * yet published) would stand alone. The rows keep their order and keys
 * renumbered.
 *
 * @param mixed $rows comment rows with id, kind and answer_of
 * @return array
 */
function pg_product_question_rows_with_question($rows)
{
    $rows = is_array($rows) ? $rows : array();
    $questions = array();

    foreach ($rows as $row) {
        if (is_array($row) && isset($row['kind']) && ($row['kind'] === 'question')) {
            $questions[_pg_comments_row_int($row, 'id')] = true;
        }
    }

    $kept = array();

    foreach ($rows as $row) {
        if (is_array($row) && isset($row['kind']) && ($row['kind'] === 'answer') && !isset($questions[_pg_comments_row_int($row, 'answer_of')])) {
            continue;
        }

        $kept[] = $row;
    }

    return $kept;
}

/**
 * How many questions the rows hold: the count a questions widget shows,
 * which names questions, so an answer is not one of them. Pure.
 *
 * @param mixed $rows comment rows with kind
 * @return int
 */
function pg_product_question_count($rows)
{
    $count = 0;

    foreach ((is_array($rows) ? $rows : array()) as $row) {
        if (is_array($row) && isset($row['kind']) && ($row['kind'] === 'question')) {
            $count++;
        }
    }

    return $count;
}

/**
 * The questions that have an answer among the rows: their ids as keys.
 * Pure.
 *
 * @param mixed $rows comment rows with kind and answer_of
 * @return array question id => true
 */
function pg_product_question_answered_ids($rows)
{
    $ids = array();

    foreach ((is_array($rows) ? $rows : array()) as $row) {
        if (!is_array($row) || !isset($row['kind']) || ($row['kind'] !== 'answer')) {
            continue;
        }

        $of = _pg_comments_row_int($row, 'answer_of');

        if ($of > 0) {
            $ids[$of] = true;
        }
    }

    return $ids;
}

/**
 * The label a moderation list shows beside a comment's name, '' for a
 * comment. Pure.
 *
 * @param mixed $kind
 * @param bool  $answered for a question: whether it has an answer
 * @return string
 */
function pg_product_question_badge($kind, $answered)
{
    if ($kind === 'question') {
        return $answered ? lang('Question, answered') : lang('Question, not answered');
    }

    if ($kind === 'answer') {
        return lang('Answer');
    }

    return '';
}

/**
 * The name every answer to a product question is read under: the site's. An
 * answer stored earlier under a person's sign-in name keeps it in its row,
 * and the site shows this one.
 *
 * @return string
 */
function pg_product_question_shop_name()
{
    return pg_comment_site_name(
        defined('ORGANIZATION_NAME') ? ORGANIZATION_NAME : '',
        defined('HOSTNAME_SETTING') ? HOSTNAME_SETTING : '');
}

/**
 * The comment label the moderators' e-mail uses: a product question and its
 * answer are named as such, anything else keeps the page's label ($label).
 * Pure.
 *
 * @param mixed $kind  comments.kind
 * @param mixed $label page.comments_label
 * @return string for get_comment_label()
 */
function pg_product_question_mail_label($kind, $label)
{
    if ($kind === 'question') {
        return lang('Question');
    }

    return ($kind === 'answer') ? lang('Answer') : (string) $label;
}

/**
 * The subject of the moderators' e-mail about a product question, '' for
 * any other comment. The page's own subject speaks of its reviews. Pure.
 *
 * @param mixed $kind      comments.kind
 * @param mixed $item_name the product's name, '' when unknown
 * @return string
 */
function pg_product_question_mail_subject($kind, $item_name)
{
    if ($kind !== 'question') {
        return '';
    }

    $item_name = trim((string) $item_name);

    return ($item_name !== '')
        ? lang(array('string' => 'New question about {var:1}', 'vars' => $item_name))
        : lang('New product question');
}

/**
 * Whether a node is, or holds, the comment form of a design. Pure.
 *
 * @param mixed $node
 * @return bool
 */
function _pg_product_question_is_form($node)
{
    return is_array($node) && (($node['props']['_bindings']['action'] ?? '') === 'comment_form');
}

/**
 * Turns a questions widget's layout into staff's answer form, for a page
 * drawn to answer a question: the message box's label, the send button and
 * the heading beside the form speak of the answer, and the box loses a
 * placeholder written for the question. The name part is left out by the
 * thread flags. A design without a form is left alone. Pure.
 *
 * @param array $node the layout, changed in place
 * @return void
 */
function pg_product_question_answer_form(&$node)
{
    if (!is_array($node) || empty($node['children']) || !is_array($node['children'])) {
        return;
    }

    $holds_form = false;

    foreach ($node['children'] as $i => $child) {
        if (_pg_product_question_is_form($child)) {
            $holds_form = true;
            $box = _pg_product_question_message_id($child);
            _pg_product_question_answer_words($node['children'][$i], $box);
        } else {
            pg_product_question_answer_form($node['children'][$i]);
        }
    }

    if (!$holds_form) {
        return;
    }

    // The first heading beside the form: a content heading or an h1-h6.
    foreach ($node['children'] as $i => $child) {
        if (!is_array($child) || _pg_product_question_is_form($child)) {
            continue;
        }

        $is_heading = (($child['props']['contentType'] ?? '') === 'heading')
            || (preg_match('/^h[1-6]$/i', (string) ($child['props']['tag'] ?? '')) === 1);

        if ($is_heading && empty($child['props']['_bindings']['text'])) {
            $node['children'][$i]['props']['text'] = lang('Answer the question');
            break;
        }
    }
}

/**
 * The id of the message box in a comment form's layout. Pure.
 *
 * @param array $node
 * @return string '' when there is none
 */
function _pg_product_question_message_id($node)
{
    if (!is_array($node)) {
        return '';
    }

    if (($node['props']['_bindings']['value'] ?? '') === 'comment_message') {
        $id = trim((string) ($node['props']['id'] ?? ''));

        return ($id !== '') ? $id : 'comment_message';
    }

    foreach ((isset($node['children']) && is_array($node['children'])) ? $node['children'] : array() as $child) {
        $id = _pg_product_question_message_id($child);

        if ($id !== '') {
            return $id;
        }
    }

    return '';
}

/**
 * Writes the answer's words into a comment form's layout. Pure.
 *
 * @param array  $node
 * @param string $box the message box's id
 * @return void
 */
function _pg_product_question_answer_words(&$node, $box)
{
    if (!is_array($node)) {
        return;
    }

    $bindings = $node['props']['_bindings'] ?? array();

    if (($node['props']['tag'] ?? '') === 'label') {
        foreach ((array) ($node['props']['_attrs'] ?? array()) as $attr) {
            if (($box !== '') && (($attr['name'] ?? '') === 'for') && (($attr['value'] ?? '') === $box)) {
                $node['props']['text'] = lang('Your answer');
                $node['children'] = array();
            }
        }
    } elseif (($bindings['value'] ?? '') === 'comment_message') {
        $node['props']['_attrs'] = array_values(array_filter((array) ($node['props']['_attrs'] ?? array()), function ($attr) {
            return ($attr['name'] ?? '') !== 'placeholder';
        }));
    } elseif (($bindings['action'] ?? '') === 'comment_submit') {
        $node['props']['text'] = lang('Send answer');
        $node['children'] = array();
    }

    foreach ((isset($node['children']) && is_array($node['children'])) ? array_keys($node['children']) : array() as $i) {
        _pg_product_question_answer_words($node['children'][$i], $box);
    }
}

/**
 * The answer text staff typed: trimmed, at most 5000 characters. Pure.
 *
 * @param mixed $value
 * @return string
 */
function pg_product_question_answer_text($value)
{
    if (!is_string($value)) {
        return '';
    }

    return mb_substr(trim($value), 0, 5000);
}

/**
 * How many questions wait for an answer, on pages the reader may edit when
 * $folder_ids is a list (null: every page). 0 before the columns.
 *
 * @param array|null $folder_ids
 * @return int
 */
function pg_product_questions_unanswered_count($folder_ids = null)
{
    if (!pg_product_questions_ready()) {
        return 0;
    }

    $where = pg_product_question_unanswered_sql();

    if (is_array($folder_ids)) {
        $ids = array();

        foreach ($folder_ids as $id) {
            if (is_scalar($id) && ((int) $id > 0)) {
                $ids[] = (int) $id;
            }
        }

        if (!$ids) {
            return 0;
        }

        $where .= " AND (page.page_folder IN (" . implode(',', array_unique($ids)) . "))";
    }

    return (int) db_value(
        "SELECT COUNT(*)
        FROM comments
        LEFT JOIN page ON page.page_id = comments.page_id
        WHERE " . $where);
}

/**
 * A comment's kind and, for a question, its answer's row (id, message,
 * published), read with one query each. array('kind' => 'comment',
 * 'answer' => null) before the columns or for no such comment.
 *
 * @param mixed $comment_id
 * @return array
 */
function pg_product_question_state($comment_id)
{
    $state = array('kind' => 'comment', 'answer' => null);
    $id = (is_scalar($comment_id) && !is_bool($comment_id)) ? (int) $comment_id : 0;

    if (($id <= 0) || !pg_product_questions_ready()) {
        return $state;
    }

    $kind = db_value("SELECT kind FROM comments WHERE id = '" . $id . "'");
    $state['kind'] = in_array($kind, array('question', 'answer'), true) ? $kind : 'comment';

    if ($state['kind'] === 'question') {
        $answer = db_item(
            "SELECT id, message, published
            FROM comments
            WHERE (answer_of = '" . $id . "') AND (kind = 'answer')
            ORDER BY id ASC
            LIMIT 1");
        $state['answer'] = is_array($answer) && $answer ? $answer : null;
    }

    return $state;
}

/**
 * Deletes a question's staff answers and their panel notifications, for a
 * question being deleted: an answer left behind would show without its
 * question. Nothing before the kind columns exist.
 *
 * @param int $question_id
 * @return bool whether the deletes ran
 */
function pg_product_question_delete_answers($question_id)
{
    $id = (is_scalar($question_id) && !is_bool($question_id)) ? (int) $question_id : 0;

    if (($id <= 0) || !pg_product_questions_ready()) {
        return false;
    }

    $params = array((string) $id);

    // The answers' bell rows and their read marks, read while the answers
    // are there.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/notification_records.php');
    pg_notification_delete_for_record('comment_id', db_values("SELECT id FROM comments WHERE (answer_of = '" . $id . "') AND (kind = 'answer')"));

    $notified = pg_comment_likes_forget_comments("(answer_of = ?) AND (kind = 'answer')", $params);

    return $notified && (db_q("DELETE FROM comments WHERE (answer_of = ?) AND (kind = 'answer')", $params) !== false);
}

/**
 * Write, change or remove the staff answer to a question: a published
 * comment of kind 'answer' on the question's thread whose answer_of and
 * parent_id name it. An empty text removes the answer, so the question waits
 * again. Answers 'added', 'changed', 'removed' or '' when nothing was
 * written (not a question, before the columns, a failed query).
 *
 * A new answer is the shop's, so it carries the site's name whoever wrote it
 * and whatever name the caller passes; a changed one keeps the name it has.
 *
 * @param mixed  $question_id
 * @param mixed  $text    pg_product_question_answer_text()
 * @param int    $user_id the member of staff
 * @param string $name    the writer's name, which the answer does not show
 * @return string
 */
function pg_product_question_answer_save($question_id, $text, $user_id, $name)
{
    $text = pg_product_question_answer_text($text);
    $id = (is_scalar($question_id) && !is_bool($question_id)) ? (int) $question_id : 0;

    if (($id <= 0) || !pg_product_questions_ready()) {
        return '';
    }

    $question = db_item("SELECT id, page_id, item_type, item_id, kind FROM comments WHERE id = '" . $id . "'");

    if (!is_array($question) || !$question || ($question['kind'] !== 'question')) {
        return '';
    }

    $state = pg_product_question_state($id);
    $answer = $state['answer'];

    if ($text === '') {
        if ($answer === null) {
            return '';
        }

        // An answer staff wrote from the page has a panel notification; left
        // behind, the bell would name a comment that no longer exists.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/notification_records.php');
        pg_notification_delete_for_record('comment_id', (int) $answer['id']);
        $notified = pg_comment_likes_forget_ids(array((int) $answer['id']));
        $done = $notified ? db_q("DELETE FROM comments WHERE (id = ?) AND (kind = 'answer')", array((string) (int) $answer['id'])) : false;

        return ($done !== false) ? 'removed' : '';
    }

    if ($answer !== null) {
        if ((string) $answer['message'] === $text) {
            return '';
        }

        $done = db_q(
            "UPDATE comments
            SET message = ?, last_modified_user_id = ?, last_modified_timestamp = UNIX_TIMESTAMP()
            WHERE (id = ?) AND (kind = 'answer')",
            array($text, (string) (int) $user_id, (string) (int) $answer['id']));

        return ($done !== false) ? 'changed' : '';
    }

    $name = pg_product_question_shop_name();

    $done = db_q(
        "INSERT INTO comments (
            page_id, item_id, item_type, name, message, published,
            created_user_id, created_timestamp, last_modified_user_id, last_modified_timestamp,
            kind, answer_of" . (pg_comment_announce_ready() ? ", announced_timestamp" : "") . (pg_comment_replies_ready() ? ", parent_id" : "") . ")
        VALUES (?, ?, ?, ?, ?, '1', ?, UNIX_TIMESTAMP(), ?, UNIX_TIMESTAMP(), 'answer', ?" . (pg_comment_announce_ready() ? ", UNIX_TIMESTAMP()" : "") . (pg_comment_replies_ready() ? ", ?" : "") . ")",
        array_merge(
            array((string) $question['page_id'], (string) $question['item_id'], (string) $question['item_type'], (string) $name, $text,
                (string) (int) $user_id, (string) (int) $user_id, (string) $id),
            pg_comment_replies_ready() ? array((string) $id) : array()));

    return ($done !== false) ? 'added' : '';
}

/**
 * The subject and body of the e-mail that tells the asker their question
 * was answered. Pure: plain text, the question and the answer quoted, the
 * link on its own line.
 *
 * @param string $item_name the product's name ('' when unknown)
 * @param string $question
 * @param string $answer
 * @param string $url       the question on the product page
 * @return array 'subject', 'body'
 */
function pg_product_question_answer_mail_text($item_name, $question, $answer, $url)
{
    $item_name = trim((string) $item_name);

    $subject = ($item_name !== '')
        ? lang(array('string' => 'Your question about {var:1} was answered', 'vars' => $item_name))
        : lang('Your question was answered');

    $body = lang('Your question') . ':' . "\n" . trim((string) $question) . "\n\n"
        . lang('Answer') . ':' . "\n" . trim((string) $answer) . "\n";

    if ((string) $url !== '') {
        $body .= "\n" . lang('See it on the product page:') . "\n" . $url . "\n";
    }

    return array('subject' => $subject, 'body' => $body);
}

/**
 * Whether the asker is mailed about an answer. Pure: a published question
 * and answer, an asker who signed in (a guest left no address) with an
 * address, and not the member of staff who answered.
 *
 * @param mixed $question the question's row: published, created_user_id
 * @param mixed $answer   the answer's row: published, created_user_id
 * @param mixed $email    the asker's address
 * @return bool
 */
function pg_product_question_answer_mail_due($question, $answer, $email)
{
    if (!is_array($question) || !is_array($answer)) {
        return false;
    }

    $asker = _pg_comments_row_int($question, 'created_user_id');

    return ((string) ($question['published'] ?? '') === '1')
        && ((string) ($answer['published'] ?? '') === '1')
        && ($asker > 0)
        && ($asker !== _pg_comments_row_int($answer, 'created_user_id'))
        && is_string($email) && (trim($email) !== '');
}

/**
 * The address an answer's own e-mail to the asker goes to, '' when it sends
 * none (pg_product_question_answer_mail_due()).
 *
 * @param int $answer_id the answer's comment id
 * @return string
 */
function pg_product_question_asker_address($answer_id)
{
    $answer = db_item("SELECT id, published, created_user_id, answer_of FROM comments WHERE (id = '" . (int) $answer_id . "') AND (kind = 'answer')");

    if (!is_array($answer) || !$answer) {
        return '';
    }

    $question = db_item(
        "SELECT comments.published, comments.created_user_id, user.user_email AS email
        FROM comments
        LEFT JOIN user ON user.user_id = comments.created_user_id
        WHERE (comments.id = '" . (int) $answer['answer_of'] . "') AND (comments.kind = 'question')");
    $email = is_array($question) ? (string) ($question['email'] ?? '') : '';

    return pg_product_question_answer_mail_due($question, $answer, $email) ? trim($email) : '';
}

/**
 * Mail the asker that their question has an answer: the newest published
 * answer, once each time an answer is first published (edit_comment.php's
 * Answer box, add_comment.php when staff answer from the page), or the
 * question or its held answer is published later
 * (pg_product_question_published()). Answers whether a mail was queued.
 *
 * @param mixed $question_id
 * @param array $told the administrators' addresses the answer was mailed to:
 *                    an asker among them has heard of it
 *                    (pg_comment_mail_recipients())
 * @return bool
 */
function pg_product_question_answer_mail($question_id, array $told = array())
{
    $id = (is_scalar($question_id) && !is_bool($question_id)) ? (int) $question_id : 0;

    if (($id <= 0) || !pg_product_questions_ready()) {
        return false;
    }

    $question = db_item(
        "SELECT comments.id, comments.page_id, comments.item_type, comments.item_id, comments.message,
            comments.published, comments.created_user_id, user.user_email AS email,
            page.page_name, page.page_type
        FROM comments
        LEFT JOIN user ON user.user_id = comments.created_user_id
        LEFT JOIN page ON page.page_id = comments.page_id
        WHERE (comments.id = '" . $id . "') AND (comments.kind = 'question')");

    if (!is_array($question) || !$question) {
        return false;
    }

    $answer = db_item(
        "SELECT id, message, published, created_user_id
        FROM comments
        WHERE (answer_of = '" . $id . "') AND (kind = 'answer') AND (published = '1')
        ORDER BY id DESC
        LIMIT 1");
    $email = isset($question['email']) ? (string) $question['email'] : '';

    if (!pg_product_question_answer_mail_due($question, $answer, $email)
        || !pg_comment_mail_recipients(array('administrator' => $told, 'asker' => array($email)))['asker']) {
        return false;
    }

    // Mailed links use the configured hostname, as the other comment mails.
    $url = URL_SCHEME . HOSTNAME_SETTING . PATH . encode_url_path((string) $question['page_name'])
        . pg_comment_view_query(get_query_string_for_page_url((string) $question['page_type'], $question['item_id'], $question['item_type']), $id)
        . '#c-' . $id;
    // The request is the answering staff member's or the job's, not the asker's.
    $text = pg_site_lang(function () use ($question, $answer, $url) {
        return pg_product_question_answer_mail_text(pg_comment_item_name($question['item_type'], $question['item_id']), $question['message'], $answer['message'], $url);
    });

    email(array(
        'to' => $email,
        'from_name' => ORGANIZATION_NAME,
        'from_email_address' => EMAIL_ADDRESS,
        'subject' => $text['subject'],
        'body' => $text['body'],
        'queue' => true,
    ));

    return true;
}

/**
 * The question whose asker hears of its answer when this comment is
 * published: a question's own id, an answer's question, 0 for anything
 * else. Pure.
 *
 * @param mixed $row the comment: id, kind, answer_of
 * @return int
 */
function pg_product_question_published_mail_id($row)
{
    if (!is_array($row) || !isset($row['kind'])) {
        return 0;
    }

    if ($row['kind'] === 'question') {
        return _pg_comments_row_int($row, 'id');
    }

    if ($row['kind'] === 'answer') {
        return _pg_comments_row_int($row, 'answer_of');
    }

    return 0;
}

/**
 * A held comment was just published (the comment screen, the Comments
 * list, the API, a Workspace flow): when it is a question that has a
 * published answer, or the answer to a published question, the asker is
 * mailed (pg_product_question_answer_mail() checks both are published).
 * Answers whether a mail was queued.
 *
 * @param mixed $comment_id
 * @return bool
 */
function pg_product_question_published($comment_id)
{
    $id = (is_scalar($comment_id) && !is_bool($comment_id)) ? (int) $comment_id : 0;

    if (($id <= 0) || !pg_product_questions_ready()) {
        return false;
    }

    $row = db_item("SELECT id, kind, answer_of FROM comments WHERE id = '" . $id . "'");
    $question_id = pg_product_question_published_mail_id($row);

    if ($question_id <= 0) {
        return false;
    }

    // A held answer told the administrators when it was written.
    return pg_product_question_answer_mail($question_id, ($row['kind'] === 'answer') ? pg_comment_admin_told($id) : array());
}

/**
 * Whether a page places a comments widget that shows a product's questions,
 * on the page or in a component it reaches.
 *
 * @param mixed $page_id
 * @return bool
 */
function pg_product_question_page_has_widget($page_id)
{
    $page_id = (is_scalar($page_id) && !is_bool($page_id)) ? (int) $page_id : 0;

    if (($page_id <= 0) || !function_exists('pg_comments_component_census')) {
        return false;
    }

    $census = pg_comments_tree_census(json_decode((string) pg_page_tree_json($page_id), true));

    if (!$census['refs']) {
        return false;
    }

    foreach (pg_comments_component_census(array_keys($census['refs'])) as $component) {
        if (is_array($component) && isset($component['type']) && ($component['type'] === 'comments_questions')) {
            return true;
        }
    }

    return false;
}

/**
 * Whether page $page_id, drawn for this request's address, shows the
 * questions of product $product_id: comments on, a designed product page
 * with a questions widget, and the address thread this product's. As the
 * rating markup asks it (pg_comment_rating_markup_decision()), without the
 * stars.
 *
 * @param mixed $page_id
 * @param mixed $product_id
 * @return bool
 */
function pg_product_question_markup_shown($page_id, $product_id)
{
    $page_id = (is_scalar($page_id) && !is_bool($page_id)) ? (int) $page_id : 0;

    if (($page_id <= 0) || !pg_product_questions_ready()) {
        return false;
    }

    $page = db_item("SELECT page_type, comments FROM page WHERE page_id = '" . $page_id . "'");

    if (!is_array($page)) {
        return false;
    }

    $thread_type = pg_comment_thread_page_type($page_id, $page['page_type']);
    $has_widget = ($thread_type === 'catalog detail') && pg_product_question_page_has_widget($page_id);
    $item = $has_widget
        ? pg_comment_address_item($thread_type, pg_comment_address_item_facts($page_id, $thread_type, array(), $thread_type !== (string) $page['page_type']))
        : null;

    return pg_comment_rating_markup_decision($page + array('comments_rating' => '1'), $thread_type, $has_widget, $item, $product_id);
}

/**
 * The schema.org Question items of a product's answered questions. Pure.
 *
 * Each row: question, question_name, question_at (unix), answer,
 * answer_name, answer_at. A row without a question or an answer text is
 * left out; at most $limit items, in the order given. The answer is the
 * shop's, an Organization named $site_name, whatever name its row holds;
 * without $site_name the row's name is a Person's.
 *
 * @param mixed  $rows
 * @param int    $limit
 * @param string $site_name pg_comment_site_name(), '' for none
 * @return array
 */
function pg_product_question_jsonld_items($rows, $limit = 10, $site_name = '')
{
    $items = array();
    $text = function ($row, $key) {
        return (isset($row[$key]) && is_scalar($row[$key])) ? trim((string) $row[$key]) : '';
    };
    $when = function ($row, $key) {
        $at = _pg_comments_row_int($row, $key);
        return ($at > 0) ? gmdate('c', $at) : '';
    };
    $author = function ($name) {
        return array('@type' => 'Person', 'name' => ($name !== '') ? $name : lang('Anonymous'));
    };

    foreach ((is_array($rows) ? $rows : array()) as $row) {
        if (count($items) >= $limit) {
            break;
        }

        if (!is_array($row) || ($text($row, 'question') === '') || ($text($row, 'answer') === '')) {
            continue;
        }

        $answer = array(
            '@type' => 'Answer',
            'text' => $text($row, 'answer'),
            'author' => ($site_name !== '')
                ? array('@type' => 'Organization', 'name' => $site_name) : $author($text($row, 'answer_name')),
        );

        if ($when($row, 'answer_at') !== '') {
            $answer['dateCreated'] = $when($row, 'answer_at');
        }

        $question = array(
            '@type' => 'Question',
            'name' => $text($row, 'question'),
            'text' => $text($row, 'question'),
            'answerCount' => 1,
            'author' => $author($text($row, 'question_name')),
            'acceptedAnswer' => $answer,
        );

        if ($when($row, 'question_at') !== '') {
            $question['dateCreated'] = $when($row, 'question_at');
        }

        $items[] = $question;
    }

    return $items;
}

/**
 * The newest ten published questions of a product on a page that have a
 * published answer, as schema.org Question items (subjectOf of its Product
 * markup).
 *
 * answer_of > 0 lets MySQL start from the answers: while no question has
 * one, it reads the whole table for each question otherwise.
 *
 * @param mixed $page_id
 * @param mixed $product_id
 * @return array
 */
function pg_product_question_jsonld($page_id, $product_id)
{
    if (!pg_product_questions_ready()) {
        return array();
    }

    $rows = db_items(
        "SELECT
            questions.id AS question_id,
            questions.message AS question,
            questions.name AS question_name,
            questions.created_timestamp AS question_at,
            answers.message AS answer,
            answers.name AS answer_name,
            answers.created_timestamp AS answer_at
        FROM comments AS questions
        INNER JOIN comments AS answers ON (answers.answer_of = questions.id) AND (answers.answer_of > 0) AND (answers.kind = 'answer') AND (answers.published = '1')
        WHERE
            (questions.page_id = '" . (int) $page_id . "')
            AND (questions.item_type = 'product')
            AND (questions.item_id = '" . (int) $product_id . "')
            AND (questions.kind = 'question')
            AND (questions.published = '1')
        ORDER BY questions.created_timestamp DESC, answers.id ASC
        LIMIT 30");

    // One answer per question: the first.
    $seen = array();
    $kept = array();

    foreach ((is_array($rows) ? $rows : array()) as $row) {
        $key = (int) $row['question_id'];

        if (!isset($seen[$key])) {
            $seen[$key] = true;
            $kept[] = $row;
        }
    }

    return pg_product_question_jsonld_items($kept, 10, pg_product_question_shop_name());
}

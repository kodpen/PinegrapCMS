<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Replies to a form submission written from the panel. A reply is a
 * comments row in the submission's thread with no page: page_id 0,
 * item_type 'submitted_form', item_id the submission. No other writer makes
 * such a row (every comment writer takes a page that exists), so these three
 * columns mark a reply.
 *
 * The mark is written here once, for a reader that wants replies
 * (pg_form_reply_sql()) and for one that leaves them out
 * (pg_form_reply_out_sql()): the panel's lists of comments, its dashboard
 * figures, Edit Comment and the external API never show a reply.
 *
 * "Answered" (pg_form_answered_sql()) is a published comment in the
 * submission's thread, on any page or none, written by a signed-in person
 * other than the submitter: a panel reply or a staff comment in the
 * conversation on the site.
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
 * A SQL alias accepted by the helpers below: a bare identifier, else the
 * table's own name.
 *
 * @param string $alias
 * @param string $default
 * @return string
 */
function pg_form_reply_alias($alias, $default)
{
    return (is_string($alias) && preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $alias)) ? $alias : $default;
}

/**
 * The condition true for a reply row of comments.
 *
 * @param string $alias the comments table's name or alias in the query
 * @return string a parenthesised SQL condition
 */
function pg_form_reply_sql($alias = 'comments')
{
    $a = pg_form_reply_alias($alias, 'comments');

    return "(($a.page_id = 0) AND ($a.item_type = 'submitted_form') AND ($a.item_id > 0))";
}

/**
 * The condition that leaves replies out of a reader of comments.
 *
 * @param string $alias the comments table's name or alias in the query
 * @return string a parenthesised SQL condition
 */
function pg_form_reply_out_sql($alias = 'comments')
{
    return '(NOT ' . pg_form_reply_sql($alias) . ')';
}

/**
 * The condition true for a submission that was answered: a published
 * comment in its thread, on any page or none, written by a signed-in person
 * other than the submitter. A guest comment (created_user_id 0) is never an
 * answer: in a conversation on the site only the submitter writes as a
 * guest.
 *
 * @param string $forms_alias the forms table's name or alias in the query
 * @return string a parenthesised SQL condition
 */
function pg_form_answered_sql($forms_alias = 'forms')
{
    $f = pg_form_reply_alias($forms_alias, 'forms');

    return "(EXISTS (SELECT 1 FROM comments AS answer_comment"
        . " WHERE (answer_comment.item_type = 'submitted_form')"
        . " AND (answer_comment.item_id = $f.id)"
        . " AND (answer_comment.published = '1')"
        . " AND (answer_comment.created_user_id > 0)"
        . " AND (answer_comment.created_user_id <> $f.user_id)))";
}

/**
 * The reply's text as it is stored: trimmed, line breaks made "\n". Pure.
 *
 * @param mixed $message
 * @return string '' when there is nothing to send
 */
function pg_form_reply_message($message)
{
    if (!is_string($message)) {
        return '';
    }

    return trim(str_replace(array("\r\n", "\r"), "\n", $message));
}

/**
 * Write a reply once the mailer took the e-mail. Writes the comments row and
 * nothing else: no submitted_form_info row (keyed by page), no notification,
 * no comment e-mail, no comment event.
 *
 * @param int    $submitted_form_id
 * @param int    $user_id  the person who answers
 * @param string $message  the text as typed
 * @return int the new row's id, 0 when nothing was written
 */
function pg_form_reply_write($submitted_form_id, $user_id, $message)
{
    $submitted_form_id = (int) $submitted_form_id;
    $user_id = (int) $user_id;
    $message = pg_form_reply_message($message);

    if (($submitted_form_id < 1) || ($user_id < 1) || ($message === '')) {
        return 0;
    }

    if ((int) db_value("SELECT COUNT(*) FROM forms WHERE id = '" . $submitted_form_id . "'") < 1) {
        return 0;
    }

    $name = (string) db_value("SELECT user_username FROM user WHERE user_id = '" . $user_id . "'");

    $result = db_q(
        "INSERT INTO comments (
            page_id,
            item_id,
            item_type,
            name,
            message,
            published,
            created_user_id,
            created_timestamp,
            last_modified_user_id,
            last_modified_timestamp)
        VALUES (0, ?, 'submitted_form', ?, ?, 1, ?, UNIX_TIMESTAMP(), ?, UNIX_TIMESTAMP())",
        array((string) $submitted_form_id, $name, $message, (string) $user_id, (string) $user_id)
    );

    if (!$result) {
        return 0;
    }

    return (int) mysqli_insert_id(db::$con);
}

/**
 * The replies to one submission, newest first: id, message, the time
 * written, who wrote them.
 *
 * @param int $submitted_form_id
 * @return array of rows: id, message, created_timestamp, created_user_id, created_username
 */
function pg_form_reply_rows($submitted_form_id)
{
    $submitted_form_id = (int) $submitted_form_id;

    if ($submitted_form_id < 1) {
        return array();
    }

    return (array) db_items(
        "SELECT
            comments.id,
            comments.message,
            comments.created_timestamp,
            comments.created_user_id,
            user.user_username AS created_username
        FROM comments
        LEFT JOIN user ON user.user_id = comments.created_user_id
        WHERE " . pg_form_reply_sql() . "
        AND (comments.item_id = '" . $submitted_form_id . "')
        ORDER BY comments.created_timestamp DESC, comments.id DESC"
    );
}

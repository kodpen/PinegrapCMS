<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - site upkeep for an assistant's job (the flow box "Complete
 * with an assistant"): three sources of the list under "Site upkeep" and
 * the two areas they need.
 *
 * Comments: the site's comments in the pages the person edits, form
 * replies and staff answers left out, filters "Unanswered" and "Waiting for
 * approval". Kind comment of the catalogue (changes.php), area "Comments":
 * its field published publishes or hides it, its field reply answers it
 * (a question's staff answer, else a reply under it), written as the
 * person the flow runs for. A comment's words are a visitor's: the job
 * hands them to the assistant as data, never as its instruction.
 *
 * Pages with SEO problems: the pages the panel's SEO check marks with a
 * missing or long title or description (seo_flags); a change to them is a
 * page update of the area "Page information".
 *
 * Addresses not found: the 404 log's rows no short link holds, filter
 * "Asked for at least N times". Kind redirect, area "Redirects": its field
 * page is the page of the site the address is sent to by a 301 short link,
 * never an outside address; undo takes that link away.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The longest reply, as a question's staff answer takes it. */
define('WS_ASSIST_UP_REPLY_MAX', 5000);

/** "Asked for at least N times": by default, and at most. */
define('WS_ASSIST_UP_TIMES_DEFAULT', 5);
define('WS_ASSIST_UP_TIMES_MAX', 1000000);

/** The seo_flags bits of a missing or long title or description. */
define('WS_ASSIST_UP_SEO_FLAGS', 1 | 4 | 32 | 128);

/** The characters of a comment a card row or a title shows. */
define('WS_ASSIST_UP_TITLE_CHARS', 60);

/**
 * Loads what the kinds read and write: the 404 log, comments, questions.
 */
function ws_assist_up_load()
{
    foreach (array('not_found_log', 'comments', 'product_questions', 'form_reply', 'short_link_redirects') as $module) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php');
    }
}

/**
 * The two kinds of the catalogue (ws_change_types()). Pure but for lang().
 * Neither has a tag: a comment and a logged address are named by their own
 * words, and the gate reads them as the source lists them.
 *
 * @return array
 */
function ws_assist_up_types()
{
    return array(
        // A comment published or hidden, answered, or deleted.
        'comment' => array(
            'label'   => lang('Comment'),
            'right'   => '',
            'tag'     => '',
            'table'   => 'comments',
            'actions' => array('update', 'delete'),
            'names'   => array('message'),
            'fields'  => array(
                'published' => array('bool', 0, lang('Published'), 'published'),
                'reply'     => array('long', WS_ASSIST_UP_REPLY_MAX, lang('Reply text'), '__reply'),
            ),
            'guide'   => 'delete removes it with its uploaded file and, for a product question, its staff answers; hiding it (published false) keeps it',
        ),
        // An address of the 404 log sent on to a page of the site.
        'redirect' => array(
            'label'   => lang('Redirection'),
            'right'   => '',
            'tag'     => '',
            'table'   => 'not_found_log',
            'actions' => array('update'),
            'names'   => array('path'),
            'fields'  => array(
                'page' => array('int', array(0, 2147483647), lang('Page'), '__page'),
            ),
        ),
    );
}

/**
 * The kinds the site runs: a redirect only with the 404 log.
 *
 * @return array
 */
function ws_assist_up_types_offered()
{
    ws_assist_up_load();
    $types = ws_assist_up_types();

    if (!pg_not_found_log_ready()) {
        unset($types['redirect']);
    }

    return $types;
}

/**
 * What to do with a comment's replies to make its reply read $wanted: the
 * newest reply is the one shown; writing the text it had before that
 * newest one takes the newest away (an undo), any other text is a new
 * reply. Pure.
 *
 * @param string $wanted
 * @param string $newest   the newest reply's text, '' for none
 * @param string $previous the one before it, '' for none
 * @return string none | insert | remove
 */
function ws_assist_up_reply_step($wanted, $newest, $previous)
{
    $wanted = trim((string) $wanted);

    if ($wanted === trim((string) $newest)) {
        return 'none';
    }

    if ((trim((string) $newest) !== '') && ($wanted === trim((string) $previous))) {
        return 'remove';
    }

    return ($wanted === '') ? 'none' : 'insert';
}

/**
 * Whether a comment is answered in the store's reply under it
 * (comments.seller_reply), as Comment Moderation answers a product review:
 * a review is no question or answer, and a reply comment under it would be
 * a staff comment, which the product's review thread hides. Pure.
 *
 * @param string $kind   comments.kind ('' before the column)
 * @param bool   $review a product review on a site with the reply columns
 * @return bool
 */
function ws_assist_up_store_reply($kind, $review)
{
    return (bool) $review && in_array((string) $kind, array('', 'comment'), true);
}

/**
 * A comment's replies, newest first: a product review's store reply, a
 * question's staff answer, else the comments whose parent_id names it.
 *
 * @param array $row comments
 * @return array[] id, message, at most two
 */
function ws_assist_up_replies($row)
{
    if (!empty($row['__store_reply'])) {
        $reply = trim((string) ($row['seller_reply'] ?? ''));

        return ($reply !== '') ? array(array('id' => (int) $row['id'], 'message' => $reply)) : array();
    }

    if ((string) ($row['kind'] ?? '') === 'question') {
        $state = pg_product_question_state((int) $row['id']);

        return is_array($state['answer']) ? array(array('id' => (int) $state['answer']['id'], 'message' => (string) $state['answer']['message'])) : array();
    }

    if (!pg_comment_replies_ready()) {
        return array();
    }

    return (array) db_items("SELECT id, message FROM comments WHERE parent_id = '" . (int) $row['id'] . "' ORDER BY id DESC LIMIT 2");
}

/**
 * Reads the values the kinds keep beside their table: a comment's reply,
 * the page a logged address is sent to now (a live short link with its
 * name, 0 for none).
 *
 * @param string $type
 * @param array  $row
 * @return array
 */
function ws_assist_up_record($type, $row)
{
    if ($type === 'comment') {
        ws_assist_up_load();
        $row['__store_reply'] = ws_assist_up_store_reply((string) ($row['kind'] ?? ''),
            function_exists('pg_review_replies_ready') && pg_review_replies_ready()
            && pg_review_gate_applies((string) ($row['item_type'] ?? ''), (int) ($row['item_id'] ?? 0)));
        $replies = ws_assist_up_replies($row);
        $row['__reply'] = isset($replies[0]) ? trim(str_replace("\r\n", "\n", (string) $replies[0]['message'])) : '';
        $row['__reply_before'] = isset($replies[1]) ? trim(str_replace("\r\n", "\n", (string) $replies[1]['message'])) : '';
        // The page's comment mails live on page, not on comments: read here so
        // publishing mails the watchers and the submitter as the Comments
        // screen does.
        $page = db_item("SELECT comments_watcher_email_page_id, comments_submitter_email_page_id FROM page WHERE page_id = '" . (int) ($row['page_id'] ?? 0) . "'");
        $row['__watcher_page'] = is_array($page) ? (int) $page['comments_watcher_email_page_id'] : 0;
        $row['__submitter_page'] = is_array($page) ? (int) $page['comments_submitter_email_page_id'] : 0;
    }

    if ($type === 'redirect') {
        $link = db_item("SELECT id, page_id FROM short_links WHERE name = '" . e((string) $row['path']) . "' AND destination_type = 'page' LIMIT 1");
        $row['__page'] = is_array($link) ? (int) $link['page_id'] : 0;
        $row['__link'] = is_array($link) ? (int) $link['id'] : 0;
    }

    return $row;
}

/**
 * May a person of this role change a kind of these areas? A comment: whoever
 * edits its page's folder; a redirect: roles 0 to 2, who open the 404 log
 * and the short link screens. null for another kind. Pure.
 *
 * @param string    $type
 * @param int       $role
 * @param bool|null $folder_open the comment page's folder, null for no record
 * @return bool|null
 */
function ws_assist_up_allowed_decision($type, $role, $folder_open)
{
    if ($type === 'comment') {
        return ($folder_open === null) ? true : (bool) $folder_open;
    }

    if ($type === 'redirect') {
        return (int) $role <= 2;
    }

    return null;
}

/**
 * ws_assist_up_allowed_decision() for a person and a record.
 *
 * @param array  $viewer
 * @param string $type
 * @param int    $record_id
 * @return bool|null
 */
function ws_assist_up_allowed($viewer, $type, $record_id)
{
    $open = null;

    if (($type === 'comment') && ((int) $record_id > 0)) {
        $folder = db_value("SELECT p.page_folder FROM comments c JOIN page p ON p.page_id = c.page_id WHERE c.id = '" . (int) $record_id . "'");
        $open = ($folder !== null) && ($folder !== false) && ws_viewer_folder_open($viewer, (int) $folder);
    }

    return ws_assist_up_allowed_decision((string) $type, (int) ($viewer['role'] ?? 9), $open);
}

/**
 * Why a redirect to this page cannot be made, '' when it can: a page of the
 * site outside the Recycle Bin. 0 takes the redirect away. Pure but for
 * lang().
 *
 * @param int        $page_id
 * @param array|null $page    page_id, page_folder; null when there is none
 * @param int[]      $bin     the Recycle Bin's folders
 * @return string
 */
function ws_assist_up_target_refusal($page_id, $page, $bin)
{
    if ((int) $page_id === 0) {
        return '';
    }

    if (!is_array($page) || ((int) $page['page_id'] !== (int) $page_id)) {
        return lang('A redirect leads to a page of this site: give the id of one.');
    }

    return in_array((int) $page['page_folder'], array_map('intval', (array) $bin), true) ? lang('That page is in the Recycle Bin.') : '';
}

/**
 * Why a change of these kinds cannot be written, '' when it can.
 *
 * @param string $type
 * @param array  $record ws_change_record()
 * @param array  $values
 * @return string
 */
function ws_assist_up_check($type, $record, $values, $action = 'update')
{
    ws_assist_up_load();

    if ($type === 'comment') {
        // A deletion takes any comment of a page, a staff answer too, as the
        // Comments screen deletes one.
        if ((int) $record['page_id'] <= 0) {
            return lang('This comment is not answered or moderated here.');
        }

        if ($action === 'delete') {
            return '';
        }

        if ((string) ($record['kind'] ?? '') === 'answer') {
            return lang('This comment is not answered or moderated here.');
        }

        $question = ((string) ($record['kind'] ?? '') === 'question');

        return (array_key_exists('reply', (array) $values) && !$question && empty($record['__store_reply']) && !pg_comment_replies_ready()) ? lang('Comments on this site take no replies yet.') : '';
    }

    if (!array_key_exists('page', (array) $values)) {
        return '';
    }

    $page_id = (int) $values['page'];
    $page = ($page_id > 0) ? db_item("SELECT page_id, page_folder FROM page WHERE page_id = '" . $page_id . "'") : null;
    $refusal = ws_assist_up_target_refusal($page_id, $page, function_exists('pg_recycle_bin_folder_ids') ? pg_recycle_bin_folder_ids() : array());

    if (($refusal === '') && ($page_id > 0)) {
        $answers = pg_not_found_log_answers(array((string) $record['path']));
        $state = (string) ($answers[(string) $record['path']]['state'] ?? '');
        $refusal = ($state === 'reserved') ? lang('A language directory cannot be redirected.') : ((pg_short_link_name_problem((string) $record['path']) !== '') ? pg_short_link_name_problem((string) $record['path']) : '');

        // A page, a file or another short link made with this name since it
        // was logged would clash with the new link, as the Short Links
        // screen refuses; the link this redirect already has is its own.
        if (($refusal === '') && !check_name_availability(array('name' => (string) $record['path'], 'ignore_item_id' => (int) ($record['__link'] ?? 0), 'ignore_item_type' => 'short_link'))) {
            $refusal = lang('A page, a file or a short link has this address now.');
        }
    }

    return $refusal;
}

/**
 * Publishes or hides a comment and answers it, as the person the flow runs
 * for (ws_assist_up_author()): the Comments screen's write, with its
 * record counts, ratings and mails.
 */
function ws_change_write_comment($viewer, $action, $record, $values)
{
    ws_assist_up_load();
    $id = (int) $record['id'];

    if ($action === 'delete') {
        return ws_assist_up_comment_delete($record);
    }

    $author = ws_assist_up_author($viewer);

    if (array_key_exists('published', (array) $values)) {
        $publishing = !empty($values['published']) && ((int) $record['published'] !== 1);

        db_q("UPDATE comments SET published = ?, publish_date_and_time = '', publish_cancel = '0', last_modified_user_id = ?, last_modified_timestamp = UNIX_TIMESTAMP() WHERE id = ?",
            array(!empty($values['published']) ? '1' : '0', (int) $author['id'], $id));
        pg_comment_refresh_record_info((int) $record['page_id'], (string) $record['item_type'], (int) $record['item_id']);

        if (function_exists('pg_review_comment_changed')) {
            pg_review_comment_changed((string) $record['item_type'], (int) $record['item_id']);
        }

        if ($publishing) {
            $record_id = pg_comment_record_id((string) $record['item_type'], (int) $record['item_id']);
            $submitter = ($record_id > 0) ? (int) db_value("SELECT user_id FROM forms WHERE id = '" . $record_id . "'") : 0;
            $mails = ws_assist_up_publish_mails($record, $submitter);

            if ($mails['submitter'] && function_exists('send_comment_email_to_custom_form_submitter')) {
                send_comment_email_to_custom_form_submitter($id);
            }

            if ($mails['watchers'] && function_exists('send_comment_email_to_watchers')) {
                send_comment_email_to_watchers($id);
            }

            // A product question or its answer: the asker hears of the answer.
            if (function_exists('pg_product_question_published')) {
                pg_product_question_published($id);
            }
        }
    }

    if (array_key_exists('reply', (array) $values)) {
        $done = ws_assist_up_reply_write($record, (string) $values['reply'], $author);

        if ($done !== '') {
            return array('ok' => false, 'error' => $done, 'id' => $id);
        }
    }

    return array('ok' => true, 'error' => '', 'id' => $id);
}

/**
 * A comment deleted as DELETE /comments/{id} deletes it: its uploaded file
 * when no other comment holds it, its likes, its bell rows, a question's
 * staff answers, and the counts of its page or record.
 *
 * @param array $record ws_assist_up_record() of the comment
 * @return array ok, error, id
 */
function ws_assist_up_comment_delete($record)
{
    $id = (int) $record['id'];
    $file_id = (int) ($record['file_id'] ?? 0);
    $file_name = (string) db_value("SELECT name FROM files WHERE id = '" . $file_id . "'");

    if (($file_id > 0) && ($file_name !== '') && ((int) db_value("SELECT COUNT(*) FROM comments WHERE file_id = '" . $file_id . "' AND id <> '" . $id . "'") === 0)) {
        db("DELETE FROM files WHERE id = '" . $file_id . "'");
        @unlink(FILE_DIRECTORY_PATH . '/' . basename($file_name));
    }

    db("DELETE FROM comments WHERE id = '" . $id . "'");

    if (mysqli_affected_rows(db::$con) !== 1) {
        return array('ok' => false, 'error' => lang('Record not found.'), 'id' => $id);
    }

    pg_comment_likes_forget_ids(array($id));
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/notification_records.php');
    pg_notification_delete_for_record('comment_id', $id);

    if ((string) ($record['kind'] ?? '') === 'question') {
        pg_product_question_delete_answers($id);
    }

    pg_comment_refresh_record_info((int) $record['page_id'], (string) $record['item_type'], (int) $record['item_id']);

    if (function_exists('pg_review_comment_changed')) {
        pg_review_comment_changed((string) $record['item_type'], (int) $record['item_id']);
    }

    ws_change_log(lang(array('string' => 'A comment on page ({var:1}) was deleted in the Workspace.', 'vars' => array((string) db_value("SELECT page_name FROM page WHERE page_id = '" . (int) $record['page_id'] . "'")))));

    return array('ok' => true, 'error' => '', 'id' => $id);
}

/**
 * The mails publishing a comment sends, as api_comments_update() sends
 * them: the page's watchers, and a form record's submitter when someone
 * else wrote the comment. Pure but for pg_comment_submitter_mail_due().
 *
 * @param array $record            ws_assist_up_record() of the comment
 * @param int   $submitter_user_id the user who submitted the record, 0 for none
 * @return array watchers, submitter (bool)
 */
function ws_assist_up_publish_mails($record, $submitter_user_id)
{
    return array(
        'watchers'  => ((int) ($record['__watcher_page'] ?? 0) > 0),
        'submitter' => pg_comment_submitter_mail_due((string) ($record['item_type'] ?? ''), (int) ($record['item_id'] ?? 0), (int) ($record['__submitter_page'] ?? 0),
            (int) ($record['created_user_id'] ?? 0), (int) $submitter_user_id),
    );
}

/**
 * The person a comment's reply is written as: the one the assistant's job
 * runs for while a change of it is written (ws_assist_up_in_hand()), else
 * the person applying it.
 *
 * @param array $viewer
 * @return array id, name
 */
function ws_assist_up_author($viewer)
{
    $change = ws_assist_up_in_hand();
    $actor = ((int) ($change['assist_job_id'] ?? 0) > 0) ? (int) db_value("SELECT actor_id FROM ws_assist_jobs WHERE id = '" . (int) $change['assist_job_id'] . "'") : 0;
    $id = ($actor > 0) ? $actor : (int) $viewer['id'];

    return array('id' => $id, 'name' => ws_person_name($id));
}

/**
 * The change being written, kept for its writer, which is handed only the
 * record and the values (ws_change_apply()). With no argument: the one kept.
 *
 * @param array|null $change ws_ai_changes; array() to forget it
 * @return array
 */
function ws_assist_up_in_hand($change = null)
{
    static $kept = array();

    if ($change !== null) {
        $kept = (array) $change;
    }

    return $kept;
}

/**
 * Writes a comment's reply: a product review's store reply, a question's
 * staff answer, else a published reply under it; the text it had before
 * takes the newest reply away.
 *
 * @param array  $record ws_change_record() of the comment
 * @param string $text
 * @param array  $author id, name
 * @return string '' or the error
 */
function ws_assist_up_reply_write($record, $text, $author)
{
    if ((string) ($record['kind'] ?? '') === 'question') {
        $saved = pg_product_question_answer_save((int) $record['id'], $text, (int) $author['id'], (string) $author['name']);

        if (($saved === '') && (trim($text) !== trim((string) $record['__reply']))) {
            return lang('The answer could not be saved.');
        }

        ws_assist_up_reply_follow($record, ws_assist_up_reply_effects($record, $saved, (int) $author['id'], 0), 0);

        return '';
    }

    // A product review: the store's reply, dated as the moderation screen
    // dates it; writing the old text back (the undo) restores it. No mail,
    // as the moderation screen sends none.
    if (!empty($record['__store_reply'])) {
        $reply = pg_review_reply_text($text);

        if ($reply === trim((string) $record['__reply'])) {
            return '';
        }

        $done = db_q("UPDATE comments SET seller_reply = ?, seller_reply_at = ?, last_modified_user_id = ?, last_modified_timestamp = UNIX_TIMESTAMP() WHERE id = ?",
            array($reply, (string) pg_review_reply_time($record['seller_reply'] ?? '', $reply, $record['seller_reply_at'] ?? 0, time()), (int) $author['id'], (int) $record['id']));

        return $done ? '' : lang('The reply could not be saved.');
    }

    $step = ws_assist_up_reply_step($text, (string) $record['__reply'], (string) $record['__reply_before']);
    $reply_id = 0;

    if ($step === 'remove') {
        $newest = (int) db_value("SELECT id FROM comments WHERE parent_id = '" . (int) $record['id'] . "' ORDER BY id DESC LIMIT 1");
        db("DELETE FROM comments WHERE id = '" . $newest . "'");
        pg_comment_likes_forget_ids(array($newest));
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/notification_records.php');
        pg_notification_delete_for_record('comment_id', $newest);
    } elseif ($step === 'insert') {
        $done = db_q("INSERT INTO comments (page_id, item_id, item_type, name, message, published, created_user_id, created_timestamp, last_modified_user_id, last_modified_timestamp, parent_id)
            VALUES (?, ?, ?, ?, ?, '1', ?, UNIX_TIMESTAMP(), ?, UNIX_TIMESTAMP(), ?)",
            array((int) $record['page_id'], (int) $record['item_id'], (string) $record['item_type'], (string) $author['name'], trim($text), (int) $author['id'], (int) $author['id'], (int) $record['id']));

        if (!$done) {
            return lang('The reply could not be saved.');
        }

        $reply_id = (int) mysqli_insert_id(db::$con);
    }

    if ($step !== 'none') {
        pg_comment_refresh_record_info((int) $record['page_id'], (string) $record['item_type'], (int) $record['item_id']);
    }

    if (($step === 'insert') && ($reply_id > 0)) {
        $record_id = pg_comment_record_id((string) $record['item_type'], (int) $record['item_id']);
        $submitter = ($record_id > 0) ? (int) db_value("SELECT user_id FROM forms WHERE id = '" . $record_id . "'") : 0;
        ws_assist_up_reply_follow($record, ws_assist_up_reply_effects($record, $step, (int) $author['id'], $submitter), $reply_id);
    }

    return '';
}

/**
 * What writing a reply sets off besides its row, as the panel does: a
 * question's first answer mails the asker (edit_comment.php's Answer box,
 * the API's answer route); a reply is a new published comment, so, as
 * add_comment.php does, it ends the schedules that wait for a new comment,
 * mails the form record's submitter and the page's watchers, and goes back
 * to a Fediverse comment as a Note. An undo sets off nothing. Pure but for
 * pg_comment_submitter_mail_due().
 *
 * @param array  $record            ws_assist_up_record() of the comment answered
 * @param string $done              a question's pg_product_question_answer_save(),
 *                                  else ws_assist_up_reply_step()
 * @param int    $author_id         the reply's writer
 * @param int    $submitter_user_id the user who submitted the record, 0 for none
 * @return string[] asker_mail | cancel_scheduled | submitter | watchers | fediverse
 */
function ws_assist_up_reply_effects($record, $done, $author_id, $submitter_user_id)
{
    if ((string) ($record['kind'] ?? '') === 'question') {
        return ((string) $done === 'added') ? array('asker_mail') : array();
    }

    if ((string) $done !== 'insert') {
        return array();
    }

    // The reply's writer is the one the submitter rule weighs, not the
    // comment's.
    $mails = ws_assist_up_publish_mails(array('created_user_id' => (int) $author_id) + (array) $record, (int) $submitter_user_id);
    $out = array('cancel_scheduled');

    if ($mails['submitter']) {
        $out[] = 'submitter';
    }

    if ($mails['watchers']) {
        $out[] = 'watchers';
    }

    $out[] = 'fediverse';

    return $out;
}

/**
 * Carries out ws_assist_up_reply_effects().
 *
 * @param array    $record   the comment answered
 * @param string[] $effects
 * @param int      $reply_id the reply's row, 0 for a question's answer
 */
function ws_assist_up_reply_follow($record, $effects, $reply_id)
{
    foreach ((array) $effects as $effect) {
        if ($effect === 'asker_mail') {
            pg_product_question_answer_mail((int) $record['id']);
        } elseif ($effect === 'cancel_scheduled') {
            // A scheduled comment set to be cancelled once a new comment is
            // added in its thread.
            db_q("UPDATE comments SET publish_date_and_time = '0000-00-00 00:00:00', publish_cancel = '0'
                WHERE publish_cancel = '1' AND page_id = ? AND item_id = ? AND item_type = ?",
                array((int) $record['page_id'], (int) $record['item_id'], (string) $record['item_type']));
        } elseif (($effect === 'submitter') && function_exists('send_comment_email_to_custom_form_submitter')) {
            send_comment_email_to_custom_form_submitter($reply_id);
        } elseif (($effect === 'watchers') && function_exists('send_comment_email_to_watchers')) {
            send_comment_email_to_watchers($reply_id);
        } elseif (($effect === 'fediverse') && function_exists('pg_config_text') && (pg_config_text('ap_settings') !== '')) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/activitypub_comments.php');
            pg_ap_reply_send($reply_id);
        }
    }
}

/**
 * What writing page $page does to a logged address's short link $link (0
 * for none): 0 takes the link away, another page moves the link it has, or
 * makes one. Pure.
 *
 * @param int $page
 * @param int $link
 * @return string none | delete | update | insert
 */
function ws_assist_up_redirect_step($page, $link)
{
    if ((int) $page <= 0) {
        return ((int) $link > 0) ? 'delete' : 'none';
    }

    return ((int) $link > 0) ? 'update' : 'insert';
}

/**
 * Sends a logged address on to a page by a 301 short link of its name, or,
 * for page 0, takes the link that does so away.
 */
function ws_change_write_redirect($viewer, $action, $record, $values)
{
    ws_assist_up_load();
    $page = (int) ($values['page'] ?? 0);
    $name = (string) $record['path'];
    $link = (int) ($record['__link'] ?? 0);
    $step = ws_assist_up_redirect_step($page, $link);

    if ($step === 'delete') {
        db("DELETE FROM short_links WHERE id = '" . $link . "'");
    }

    if ($step === 'update') {
        $done = db_q("UPDATE short_links SET page_id = ?, last_modified_user_id = ?, last_modified_timestamp = UNIX_TIMESTAMP() WHERE id = ?",
            array($page, (int) $viewer['id'], $link));

        if ($done === false) {
            return array('ok' => false, 'error' => lang('The redirect could not be saved.'), 'id' => (int) $record['id']);
        }
    }

    if ($step !== 'insert') {
        return array('ok' => true, 'error' => '', 'id' => (int) $record['id']);
    }

    $set = array('name' => $name, 'destination_type' => 'page', 'page_id' => $page, 'product_group_id' => 0, 'product_id' => 0, 'url' => '', 'file_id' => 0, 'tracking_code' => '');
    $answer = pg_short_link_redirect_columns(array('id' => 0, 'name' => $name, 'destination_type' => 'page', 'url' => ''), 301, 0);

    if ($answer['problem'] !== null) {
        return array('ok' => false, 'error' => (string) $answer['problem']['message'], 'id' => (int) $record['id']);
    }

    $set += $answer['columns'];
    $columns = array();

    foreach ($set as $column => $value) {
        $columns[] = $column . " = '" . e((string) $value) . "'";
    }

    db("INSERT INTO short_links SET " . implode(', ', $columns) . ", created_user_id = '" . (int) $viewer['id'] . "', created_timestamp = UNIX_TIMESTAMP(),
        last_modified_user_id = '" . (int) $viewer['id'] . "', last_modified_timestamp = UNIX_TIMESTAMP()");

    if ((int) mysqli_insert_id(db::$con) <= 0) {
        return array('ok' => false, 'error' => lang('The redirect could not be saved.'), 'id' => (int) $record['id']);
    }

    log_activity(lang(array('string' => 'Short link ({var:1}) was created by an assistant\'s job.', 'vars' => $name)), (string) ($viewer['username'] ?? ''));

    return array('ok' => true, 'error' => '', 'id' => (int) $record['id']);
}

/**
 * The problems a page's SEO check found in its title and description, as
 * the job and the card name them. Pure but for lang().
 *
 * @param int    $flags       page.seo_flags
 * @param string $title
 * @param string $description
 * @return string[]
 */
function ws_assist_up_seo_problems($flags, $title, $description)
{
    $out = array();
    $words = array(
        1   => lang('title missing'),
        4   => lang(array('string' => 'title long ({var:1} characters)', 'vars' => mb_strlen((string) $title))),
        32  => lang('description missing'),
        128 => lang(array('string' => 'description long ({var:1} characters)', 'vars' => mb_strlen((string) $description))),
    );

    foreach ($words as $bit => $word) {
        if ((int) $flags & $bit) {
            $out[] = $word;
        }
    }

    return $out;
}

/**
 * The SQL of the filters of these sources on a source's id column. Pure.
 *
 * @param string $kind      unanswered | awaiting | asked
 * @param string $id        the qualified id column
 * @param array  $ready     replies, questions, reviews (bool)
 * @param int    $times     of "Asked for at least N times"
 * @return string
 */
function ws_assist_up_filter_sql($kind, $id, $ready, $times = 0)
{
    if ($kind === 'awaiting') {
        return "comments.published = '0' AND (comments.publish_date_and_time = '0000-00-00 00:00:00' OR comments.publish_date_and_time IS NULL)";
    }

    if ($kind === 'asked') {
        return "not_found_log.hit_count >= '" . max(1, (int) $times) . "'";
    }

    $parts = array();

    if (!empty($ready['replies'])) {
        $parts[] = "NOT EXISTS (SELECT 1 FROM comments AS replies WHERE replies.parent_id = " . $id . ")";
    }

    if (!empty($ready['questions'])) {
        $parts[] = "NOT EXISTS (SELECT 1 FROM comments AS answers WHERE answers.answer_of = " . $id . " AND answers.kind = 'answer')";
    }

    if (!empty($ready['reviews'])) {
        $parts[] = "COALESCE(comments.seller_reply, '') = ''";
    }

    return empty($parts) ? '1 = 1' : implode(' AND ', $parts);
}

/**
 * The filters of these sources, as ws_assist_filters() rows; each fits its
 * own source only.
 *
 * @return array
 */
function ws_assist_up_filters()
{
    $fits = function ($kind) {
        return function ($source) use ($kind) {
            return in_array($kind, (array) ($source['upkeep_filters'] ?? array()), true);
        };
    };
    $sql = function ($kind) {
        return function ($source, $filter, $context) use ($kind) {
            ws_assist_up_load();

            return ws_assist_up_filter_sql($kind, $source['id'], array(
                'replies'   => pg_comment_replies_ready(),
                'questions' => pg_product_questions_ready(),
                'reviews'   => pg_schema_has('comments', 'seller_reply'),
            ), (int) ($filter['times'] ?? WS_ASSIST_UP_TIMES_DEFAULT));
        };
    };

    return array(
        'unanswered' => array('label' => lang('Unanswered'), 'days' => false, 'fits' => $fits('unanswered'), 'sql' => $sql('unanswered')),
        'awaiting'   => array('label' => lang('Waiting for approval'), 'days' => false, 'fits' => $fits('awaiting'), 'sql' => $sql('awaiting')),
        'asked'      => array('label' => lang(array('string' => 'Asked for at least {var:1} times', 'vars' => WS_ASSIST_UP_TIMES_DEFAULT)), 'days' => false, 'fits' => $fits('asked'), 'sql' => $sql('asked')),
    );
}

/**
 * "Asked for at least N times" as a box keeps it: N between 1 and
 * WS_ASSIST_UP_TIMES_MAX, the default for anything else. Pure.
 *
 * @param mixed $times
 * @return int
 */
function ws_assist_up_times($times)
{
    return (is_bool($times) || !is_numeric($times)) ? WS_ASSIST_UP_TIMES_DEFAULT : max(1, min(WS_ASSIST_UP_TIMES_MAX, (int) $times));
}

/**
 * A comment as a list's title: its words in quotes, cut. Pure.
 *
 * @param string $message
 * @return string
 */
function ws_assist_up_comment_title($message)
{
    // A comment is plain text: only what reads as a tag is dropped, so "I <3
    // this" keeps its words (strip_tags() would cut them at the "<").
    $text = trim((string) preg_replace('/\s+/u', ' ', (string) preg_replace('~</?[a-z][^<>]*>~i', '', (string) $message)));

    return '"' . ((mb_strlen($text) > WS_ASSIST_UP_TITLE_CHARS) ? rtrim(mb_substr($text, 0, WS_ASSIST_UP_TITLE_CHARS - 1)) . '…' : $text) . '"';
}

/**
 * The name of the thread a comment stands in: its item's, else its page's.
 *
 * @param array $row comments
 * @return string
 */
function ws_assist_up_thread_name($row)
{
    $name = ((string) $row['item_type'] !== '') ? (string) pg_comment_item_name((string) $row['item_type'], (int) $row['item_id']) : '';

    return ($name !== '') ? $name : ws_assist_up_page_name($row['page_id']);
}

/**
 * A page's own name. One in the Recycle Bin is stored under a parked name;
 * its own is the address it had and a restore gives back.
 *
 * @param int $page_id
 * @return string '' when there is no such page
 */
function ws_assist_up_page_name($page_id)
{
    return pg_row_own_name((string) db_value("SELECT page_name FROM page WHERE page_id = '" . (int) $page_id . "'"), (int) $page_id);
}

/**
 * The sources under "Site upkeep" for a person, each with its count. The
 * pages are those of $folders (the folders they edit).
 *
 * @param array $actor
 * @param int[] $folders
 * @return array key => ws_assist_source_sql() row
 */
function ws_assist_up_sources($actor, $folders)
{
    ws_assist_up_load();
    $in = ws_assist_up_folders_sql('page_folder', $folders);
    $group = lang('Site upkeep');
    $out = array();

    $comment = ws_assist_source_sql(array(
        'key'     => 'comments',
        'label'   => lang('Comments'),
        'kind'    => lang('site upkeep'),
        'group'   => $group,
        'type'    => 'comment',
        'review'  => '',
        'table'   => 'comments',
        'id'      => 'comments.id',
        'where'   => pg_form_reply_out_sql() . ' AND comments.page_id IN (SELECT page_id FROM page WHERE ' . $in . ')'
            . (pg_product_questions_ready() ? " AND comments.kind <> 'answer'" : ''),
        'changed' => 'comments.last_modified_timestamp',
        'upkeep_filters' => array('unanswered', 'awaiting'),
        'help'    => lang('Filters for comments: Unanswered · Waiting for approval.'),
    ));
    $comment['title'] = function ($actor, $id) {
        return ws_assist_up_comment_title((string) db_value("SELECT message FROM comments WHERE id = '" . (int) $id . "'"));
    };
    $comment['fields'] = function ($actor, $id) {
        $row = db_item("SELECT * FROM comments WHERE id = '" . (int) $id . "'");

        return is_array($row) ? ws_assist_up_comment_fields(ws_assist_up_record('comment', $row)) : null;
    };
    $out['comments'] = $comment;

    if (ws_assist_up_seo_ready()) {
        $seo = ws_assist_source_sql(array(
            'key'     => 'seo',
            'label'   => lang('Pages with SEO problems'),
            'kind'    => lang('site upkeep'),
            'group'   => $group,
            'type'    => 'page',
            'review'  => '',
            'table'   => 'page',
            'id'      => 'page.page_id',
            'where'   => ws_assist_up_folders_sql('page.page_folder', $folders) . " AND (page.seo_flags & " . WS_ASSIST_UP_SEO_FLAGS . ") <> 0",
            'changed' => 'page.page_timestamp',
        ));
        $fields = $seo['fields'];
        $seo['fields'] = function ($actor, $id) use ($fields) {
            $read = $fields($actor, $id);
            $page = db_item("SELECT page_title, page_meta_description, seo_flags FROM page WHERE page_id = '" . (int) $id . "'");

            if (is_array($read) && is_array($page)) {
                $read['seo_problems'] = ws_assist_up_seo_problems((int) $page['seo_flags'], (string) $page['page_title'], (string) $page['page_meta_description']);
            }

            return $read;
        };
        $out['seo'] = $seo;
    }

    if (pg_not_found_log_ready() && ((int) $actor['role'] <= 2)) {
        $log = ws_assist_source_sql(array(
            'key'     => 'not_found',
            'label'   => lang('Addresses not found'),
            'kind'    => lang('site upkeep'),
            'group'   => $group,
            'type'    => 'redirect',
            'review'  => '',
            'table'   => 'not_found_log',
            'id'      => 'not_found_log.id',
            // Inside the log's days, no short link holding the name.
            'where'   => "not_found_log.last_seen >= '" . pg_not_found_log_since() . "' AND NOT EXISTS (SELECT 1 FROM short_links WHERE short_links.name = not_found_log.path)",
            'changed' => '',
            'upkeep_filters' => array('asked'),
            'help'    => lang('For addresses not found: asked for at least N times.'),
        ));
        $log['title'] = function ($actor, $id) {
            return '/' . (string) db_value("SELECT path FROM not_found_log WHERE id = '" . (int) $id . "'");
        };
        $log['fields'] = function ($actor, $id) {
            $row = db_item("SELECT path, referrer, hit_count, crawler_hits, first_seen, last_seen FROM not_found_log WHERE id = '" . (int) $id . "'");

            return is_array($row) ? array(
                'address'      => '/' . (string) $row['path'],
                'asked_for'    => (int) $row['hit_count'],
                'by_crawlers'  => (int) $row['crawler_hits'],
                'came_from'    => (string) $row['referrer'],
                'first_asked'  => date('Y-m-d', (int) $row['first_seen']),
                'last_asked'   => date('Y-m-d', (int) $row['last_seen']),
            ) : null;
        };
        $out['not_found'] = $log;
    }

    return $out;
}

/**
 * The condition "in these folders" on a folder column; none matches no
 * row. Pure.
 *
 * @param string $column the qualified page_folder column
 * @param int[]  $folders
 * @return string
 */
function ws_assist_up_folders_sql($column, $folders)
{
    return empty($folders) ? '0 = 1' : $column . " IN ('" . implode("', '", array_map('intval', (array) $folders)) . "')";
}

/**
 * Are the SEO columns of page there?
 *
 * @return bool
 */
function ws_assist_up_seo_ready()
{
    return function_exists('pg_schema_has') && pg_schema_has('page', 'seo_flags');
}

/**
 * A comment as the job reads it: the visitor's words, who wrote them,
 * where, whether it is published, the reply it has. Pure but for the
 * thread's name.
 *
 * @param array $row ws_assist_up_record() of the comment
 * @return array
 */
function ws_assist_up_comment_fields($row)
{
    return array(
        'comment'   => (string) $row['message'],
        'kind'      => in_array((string) ($row['kind'] ?? ''), array('question', 'answer'), true) ? (string) $row['kind'] : (((int) ($row['rating'] ?? 0) > 0) ? 'review' : 'comment'),
        'rating'    => (int) ($row['rating'] ?? 0),
        'written_by' => pg_comment_display_name((string) $row['name']),
        'written'   => date('Y-m-d', (int) $row['created_timestamp']),
        'on'        => ws_assist_up_thread_name($row),
        'published' => ((int) $row['published'] === 1),
        'reply'     => (string) $row['__reply'],
    );
}

/**
 * A change's words on the card and in the drawer's head for these sources:
 * "Comment · reply draft · Ceramic mug", "Comment · hide", "Redirect →
 * /campaigns · asked for 37 times", and a page's title or description
 * "SEO · title 78 → 56 characters". '' for any other change. Pure but for
 * lang().
 *
 * @param string  $type
 * @param array[] $fields ws_ai_changes.fields (name, from, to)
 * @param string  $status
 * @param array   $about  thread (a comment's), to (the redirect's address), hits
 * @return string
 */
function ws_assist_up_type_label($type, $fields, $status, $about)
{
    $by = array();

    foreach ((array) $fields as $item) {
        if (is_array($item) && isset($item['name'])) {
            $by[(string) $item['name']] = $item;
        }
    }

    if ($type === 'comment') {
        $parts = array(lang('Comment'));

        if (isset($by['reply'])) {
            $parts[] = in_array((string) $status, array('pending', 'applying'), true) ? lang('reply draft') : lang('reply');
        }

        if (isset($by['published'])) {
            $parts[] = !empty($by['published']['to']) ? lang('publish') : lang('hide');
        }

        if ((string) ($about['thread'] ?? '') !== '') {
            $parts[] = (string) $about['thread'];
        }

        return implode(' · ', $parts);
    }

    if ($type === 'redirect') {
        $to = ((string) ($about['to'] ?? '') !== '') ? ' → ' . (string) $about['to'] : '';

        return lang('Redirection') . $to . ' · ' . lang(array('string' => 'asked for {var:1} times', 'vars' => (int) ($about['hits'] ?? 0)));
    }

    if (($type === 'page') && !empty($by) && (array_diff(array_keys($by), array('title', 'meta_description')) === array())) {
        $parts = array();

        foreach (array('title' => lang('title'), 'meta_description' => lang('description')) as $name => $word) {
            if (isset($by[$name])) {
                $parts[] = $word . ' ' . mb_strlen((string) ($by[$name]['from'] ?? '')) . ' → ' . lang(array('string' => '{var:1} characters', 'vars' => mb_strlen((string) ($by[$name]['to'] ?? ''))));
            }
        }

        return 'SEO · ' . implode(', ', $parts);
    }

    return '';
}

/**
 * ws_assist_up_type_label() for a stored change of an assistant's job, its
 * thread, address and count read; the kind of a store record changed or of a
 * booking moved, so its card names the record; '' for any other.
 *
 * @param array $row ws_ai_changes
 * @return string
 */
function ws_assist_up_change_label($row)
{
    $type = (string) $row['record_type'];
    $store = function_exists('ws_ai_store_card_type') ? ws_ai_store_card_type($type, (string) ($row['action'] ?? 'update')) : '';

    if ($store !== '') {
        return $store;
    }

    // A booking has no tag: its card, a job's or not, is headed by the
    // kind and names the booking with ws_assist_up_record_label().
    if (($type === 'booking') && ((int) ($row['record_id'] ?? 0) > 0) && ((string) ($row['action'] ?? '') === 'update')) {
        return lang('Booking');
    }

    if (((int) ($row['assist_job_id'] ?? 0) <= 0) || !in_array($type, array('comment', 'redirect', 'page'), true)) {
        return '';
    }

    $fields = (array) json_decode((string) $row['fields'], true);
    $about = array();

    if ($type === 'comment') {
        ws_assist_up_load();
        $comment = db_item("SELECT page_id, item_type, item_id FROM comments WHERE id = '" . (int) $row['record_id'] . "'");
        $about['thread'] = is_array($comment) ? ws_assist_up_thread_name($comment) : '';
    }

    if ($type === 'redirect') {
        $about['hits'] = (int) db_value("SELECT hit_count FROM not_found_log WHERE id = '" . (int) $row['record_id'] . "'");

        foreach ($fields as $item) {
            if (((string) ($item['name'] ?? '') === 'page') && ((int) ($item['to'] ?? 0) > 0)) {
                $about['to'] = '/' . ws_assist_up_page_name($item['to']);
            }
        }
    }

    return ws_assist_up_type_label($type, $fields, (string) $row['status'], $about);
}

/**
 * The name of a comment, a logged address, a booking or a store record
 * (ws_ai_store_record_label()), for the drawer's and the card's title.
 *
 * @param string $type
 * @param int    $id
 * @return string '' for another kind
 */
function ws_assist_up_record_label($type, $id)
{
    if ($type === 'comment') {
        return ws_assist_up_comment_title((string) db_value("SELECT message FROM comments WHERE id = '" . (int) $id . "'"));
    }

    if ($type === 'redirect') {
        return '/' . (string) db_value("SELECT path FROM not_found_log WHERE id = '" . (int) $id . "'");
    }

    if ($type === 'booking') {
        return ws_ai_agenda_booking_label((int) $id);
    }

    return function_exists('ws_ai_store_record_label') ? ws_ai_store_record_label($type, $id) : '';
}

/**
 * The drawer's tab of a redirect: the address on the site now and the
 * one it is sent to, "from → to". null for another kind. Pure but for the
 * page's name.
 *
 * @param string     $type
 * @param array[]    $fields
 * @param array|null $record
 * @return array[]|null
 */
function ws_assist_up_diff_tabs($type, $fields, $record)
{
    if ($type !== 'redirect') {
        return null;
    }

    $tabs = array();

    foreach ((array) $fields as $item) {
        if ((string) ($item['name'] ?? '') !== 'page') {
            continue;
        }

        $page = (int) ($item['to'] ?? 0);
        $to = ($page > 0) ? '/' . ws_assist_up_page_name($page) : '';
        $from = is_array($record) ? '/' . (string) $record['path'] : '';

        $tabs[] = array(
            'name'     => 'page',
            'label'    => lang('Redirection'),
            'diff'     => ws_assist_diff_words($from, $from . ' → ' . $to),
            'count'    => 1,
            'editable' => false,
            'raw'      => '',
            'long'     => false,
        );
    }

    return $tabs;
}

/**
 * The drawer's lines under "Why:" for these kinds: a comment's words and
 * who wrote them (its reply is the tab), a redirect's count. Each [label,
 * text, new].
 *
 * @param string     $type
 * @param array|null $record ws_change_record()
 * @return array[]
 */
function ws_assist_up_diff_notes($type, $record)
{
    if (!is_array($record)) {
        return array();
    }

    if ($type === 'comment') {
        return array(array(lang('Comment:'), '"' . trim((string) $record['message']) . '" · ' . pg_comment_display_name((string) $record['name']), ''));
    }

    return ($type === 'redirect') ? array(array(lang('Asked for:'), lang(array('string' => '{var:1} times', 'vars' => (int) $record['hit_count'])), '')) : array();
}

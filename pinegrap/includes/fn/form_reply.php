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
 * "Answered" (pg_form_answered_sql()) follows the last word: the newest
 * published comment in the submission's thread, on any page or none, is by a
 * signed-in person other than the submitter, a panel reply or a staff
 * comment in the conversation on the site. When the submitter writes after
 * it, the submission waits again. A form that opens support requests has a
 * second place to write, the request: the later word of the two decides, and
 * a reply sent from here is written into the request too.
 *
 * A content form (pg_form_is_content()) is one whose records are published
 * pages: the blog form and every collection. Its records wait for no reply,
 * so no count of submissions waiting for one includes them. Any other form
 * waits by its "Waits for a reply" setting, or by its fields while it has
 * not chosen (pg_form_awaits_reply()).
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
 * The condition true for a submission that was answered: the last word is an
 * answer. It is looked for where the submission's people write: in its
 * comment thread and, for a form that opens support requests, in the request
 * opened from it (pg_form_request_word_sql()). The answer is 0 or 1, never
 * NULL, so a caller may put NOT before it.
 *
 * In the thread the word is the newest published comment, on any page or
 * none, and it is an answer by a signed-in person other than the submitter.
 * A guest comment (created_user_id 0) is never an answer: in a conversation
 * on the site only the submitter writes as a guest. A comment waiting for
 * approval does not count until it is published.
 *
 * With a request each place gives its last word as twice its time, plus one
 * when it is an answer, so the greater of the two is the later word and an
 * odd one is an answer; of one second the answer wins.
 *
 * The index is named: every comment on a page has the item id 0, so on a
 * site whose comments are nearly all on pages the server takes the index for
 * worthless and walks the comments of the whole site for each submission.
 *
 * @param string    $forms_alias the forms table's name or alias in the query
 * @param bool|null $requests    the site keeps support requests; null asks
 * @return string a parenthesised SQL condition
 */
function pg_form_answered_sql($forms_alias = 'forms', $requests = null)
{
    $f = pg_form_reply_alias($forms_alias, 'forms');
    $answer = "((answer_comment.created_user_id > 0)"
        . " AND (answer_comment.created_user_id <> $f.user_id))";
    $newest = " FROM comments AS answer_comment FORCE INDEX (item_id)"
        . " WHERE (answer_comment.item_type = 'submitted_form')"
        . " AND (answer_comment.item_id = $f.id)"
        . " AND (answer_comment.published = '1')"
        . " ORDER BY answer_comment.created_timestamp DESC, answer_comment.id DESC LIMIT 1), 0)";

    if (!(($requests === null) ? pg_form_requests_kept() : $requests)) {
        return "(COALESCE((SELECT " . $answer . $newest . " = 1)";
    }

    return "(GREATEST(COALESCE((SELECT answer_comment.created_timestamp * 2 + " . $answer . $newest
        . ', ' . pg_form_request_word_sql($f) . ") % 2 = 1)";
}

/**
 * Does the site keep the support requests submissions open? Not before the
 * Workspace's mail tables carry a conversation's source.
 *
 * @return bool
 */
function pg_form_requests_kept()
{
    return pg_schema_has('ws_mail_conversations', 'source') && pg_schema_has('ws_mail_items', 'send_state');
}

/**
 * The last word of the support request a submission opened, for
 * pg_form_answered_sql(): twice its time, plus one when it is an answer, 0
 * without a request. The conversation's own times say it: last_in_at is the
 * customer's newest mail, last_out_at the newest answer; an automatic answer,
 * a draft, an internal note, a cancelled or failed answer and a delivery
 * failure are in neither.
 *
 * An answer still waiting for its time or in the queue has set last_out_at
 * but has not gone: such a conversation's answers are looked up among those
 * that left. They are few and found by the send state's index.
 *
 * The requests are gathered once into a derived table (GROUP BY keeps it
 * from being merged) and met by its key, as source_id has no index: asked
 * for each submission, every one would read all conversations.
 *
 * @param string $f the forms table's alias, checked by the caller
 * @return string SQL, a number
 */
function pg_form_request_word_sql($f)
{
    $left = "(SELECT MAX(IF(left_item.sent_at > 0, left_item.sent_at, left_item.created_at))"
        . " FROM ws_mail_items AS left_item"
        . " WHERE (left_item.conversation_id = request.id) AND (left_item.direction = 'out')"
        . " AND (((left_item.user_id > 0) AND (left_item.send_state IN ('', 'sent')))"
        . " OR ((left_item.send_state = 'external') AND ((INSTR(left_item.to_list, request.customer_email) > 0) OR (INSTR(left_item.cc_list, request.customer_email) > 0)))))";

    return "COALESCE((SELECT GREATEST(request_word.in_at * 2, IF(request_word.out_at > 0, request_word.out_at * 2 + 1, 0))"
        . " FROM (SELECT request.source_id, MAX(request.last_in_at) AS in_at,"
        . " MAX(IF(waiting_item.conversation_id IS NULL, request.last_out_at, COALESCE(" . $left . ", 0))) AS out_at"
        . " FROM ws_mail_conversations AS request"
        . " LEFT JOIN (SELECT DISTINCT conversation_id FROM ws_mail_items WHERE send_state IN ('queued', 'later')) AS waiting_item"
        . " ON waiting_item.conversation_id = request.id"
        . " WHERE (request.source = 'form') AND (request.source_id > 0)"
        . " GROUP BY request.source_id) AS request_word"
        . " WHERE request_word.source_id = $f.id), 0)";
}

/**
 * Is the form content, its records published pages rather than messages
 * waiting for a reply? The site's blog form and every form with the
 * collection flag are. Pure.
 *
 * @param int   $page_id      the form's page
 * @param mixed $collection   custom_form_pages.collection (0 before the
 *                            collections upgrade)
 * @param int   $blog_page_id pg_blog_form_page_id(), 0 for no blog
 * @return bool
 */
function pg_form_is_content($page_id, $collection, $blog_page_id)
{
    $page_id = (int) $page_id;

    if ($page_id <= 0) {
        return false;
    }

    return (($page_id === (int) $blog_page_id) || ((int) $collection === 1));
}

/**
 * What pg_form_content_sql() reads from the site: the blog form's page and
 * whether the collection flag exists yet (pg_coll_ready()).
 *
 * @return array array('blog_page_id' => int, 'collections' => bool)
 */
function pg_form_content_context()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/blog_form.php');

    return array(
        'blog_page_id' => (int) pg_blog_form_page_id(),
        'collections'  => function_exists('pg_coll_ready') && pg_coll_ready(),
        // custom_form_pages.awaits_reply (2026.11.0, 11.0.312): before the
        // upgrade every form is "not chosen" and its fields decide.
        'awaits_reply' => function_exists('pg_cf_awaits_reply_ready') && pg_cf_awaits_reply_ready(),
    );
}

/**
 * custom_form_pages.awaits_reply as the rule reads it: 1 waits, 0 does not,
 * 2 not chosen. A missing row or column, or any other value, is not
 * chosen. Pure.
 *
 * @param mixed $stored
 * @return int 0, 1 or 2
 */
function pg_form_awaits_reply_stored($stored)
{
    if (is_bool($stored)) {
        return $stored ? 1 : 0;
    }

    if (is_int($stored) || (is_string($stored) && preg_match('/^\s*[0-9]+\s*$/', $stored))) {
        $value = (int) $stored;

        if (($value === 0) || ($value === 1)) {
            return $value;
        }
    }

    return 2;
}

/**
 * Does a form wait for a reply? A content form never; a form that chose
 * says so (1 waits, 0 does not); a form that did not choose (2) waits when
 * it has a text area field, a place to write something to be answered.
 * Pure; its SQL twin is pg_form_awaits_reply_sql().
 *
 * @param mixed $stored        custom_form_pages.awaits_reply
 * @param bool  $has_text_area the form has a field of type 'text area'
 * @param bool  $is_content    pg_form_is_content()
 * @return bool
 */
function pg_form_awaits_reply($stored, $has_text_area, $is_content)
{
    if ($is_content) {
        return false;
    }

    $stored = pg_form_awaits_reply_stored($stored);

    return ($stored === 2) ? (bool) $has_text_area : ($stored === 1);
}

/**
 * What a "Waits for a reply" switch stores at a save. The switch shows the
 * rule's answer until it is changed: a form that never chose and is saved
 * with the switch where the rule put it stays not chosen (2), so it keeps
 * following its fields; any other state is a choice. Pure.
 *
 * @param mixed $stored        custom_form_pages.awaits_reply before the save
 * @param bool  $on            the switch as saved
 * @param bool  $has_text_area the form has a text area field
 * @return int 0, 1 or 2
 */
function pg_form_awaits_reply_choice($stored, $on, $has_text_area)
{
    if ((pg_form_awaits_reply_stored($stored) === 2) && ((bool) $on === (bool) $has_text_area)) {
        return 2;
    }

    return $on ? 1 : 0;
}

/**
 * The condition true for a submission on a form that waits for a reply by
 * its own setting and fields, the rule of pg_form_awaits_reply() without its
 * content part (pg_form_content_sql() says that). A submission whose form
 * row is gone has no setting and is judged by the fields left. Pure.
 *
 * @param string $forms_alias the forms table's name or alias in the query
 * @param array  $context     pg_form_content_context()
 * @return string a parenthesised SQL condition
 */
function pg_form_awaits_reply_sql($forms_alias, array $context)
{
    $f = pg_form_reply_alias($forms_alias, 'forms');

    $text_area = "(EXISTS (SELECT 1 FROM form_fields AS reply_field"
        . " WHERE (reply_field.page_id = $f.page_id)"
        . " AND (reply_field.type = 'text area')))";

    if (empty($context['awaits_reply'])) {
        return $text_area;
    }

    $chose = function ($value) use ($f) {
        return "(EXISTS (SELECT 1 FROM custom_form_pages AS reply_form"
            . " WHERE (reply_form.page_id = $f.page_id)"
            . " AND (reply_form.awaits_reply = $value)))";
    };

    return '((NOT ' . $chose(0) . ') AND (' . $chose(1) . ' OR ' . $text_area . '))';
}

/**
 * What decides whether each of the given forms waits for a reply, read in
 * two queries.
 *
 * @param array $page_ids
 * @return array page id => array('stored' => 0|1|2, 'text_area' => bool,
 *               'content' => bool, 'waits' => bool)
 */
function pg_form_awaits_reply_facts(array $page_ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $page_ids), function ($id) {
        return $id > 0;
    })));

    if (!$ids) {
        return array();
    }

    $context = pg_form_content_context();
    $in = implode(', ', array_fill(0, count($ids), '?'));
    $params = array_map('strval', $ids);
    $rows = array();

    if ($context['collections'] || $context['awaits_reply']) {
        $result = db_q(
            'SELECT page_id'
            . ($context['collections'] ? ', collection' : '')
            . ($context['awaits_reply'] ? ', awaits_reply' : '')
            . " FROM custom_form_pages WHERE page_id IN ($in)",
            $params);

        while ($result && ($row = mysqli_fetch_assoc($result))) {
            $rows[(int) $row['page_id']] = $row;
        }
    }

    $text_area = array();
    $result = db_q("SELECT DISTINCT page_id FROM form_fields WHERE (type = 'text area') AND (page_id IN ($in))", $params);

    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $text_area[(int) $row['page_id']] = true;
    }

    $facts = array();

    foreach ($ids as $id) {
        $stored = pg_form_awaits_reply_stored($rows[$id]['awaits_reply'] ?? null);
        $content = pg_form_is_content($id, $rows[$id]['collection'] ?? 0, $context['blog_page_id']);
        $facts[$id] = array(
            'stored'    => $stored,
            'text_area' => isset($text_area[$id]),
            'content'   => $content,
            'waits'     => pg_form_awaits_reply($stored, isset($text_area[$id]), $content),
        );
    }

    return $facts;
}

/**
 * The condition true for a submission on a content form, the rule of
 * pg_form_is_content() in SQL. Pure.
 *
 * @param string $forms_alias the forms table's name or alias in the query
 * @param array  $context     pg_form_content_context()
 * @return string a parenthesised SQL condition
 */
function pg_form_content_sql($forms_alias, array $context)
{
    $f = pg_form_reply_alias($forms_alias, 'forms');
    $parts = array();
    $blog = (int) ($context['blog_page_id'] ?? 0);

    if ($blog > 0) {
        $parts[] = "($f.page_id = $blog)";
    }

    if (!empty($context['collections'])) {
        $parts[] = "(EXISTS (SELECT 1 FROM custom_form_pages AS content_form"
            . " WHERE (content_form.page_id = $f.page_id)"
            . " AND (content_form.collection = 1)))";
    }

    return $parts ? '(' . implode(' OR ', $parts) . ')' : '(0 = 1)';
}

/**
 * Which of the given form pages are content forms, read in one query.
 *
 * @param array $page_ids
 * @return int[] the content forms among them
 */
function pg_form_content_page_ids(array $page_ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $page_ids), function ($id) {
        return $id > 0;
    })));

    if (!$ids) {
        return array();
    }

    $context = pg_form_content_context();
    $collection = array();

    if ($context['collections']) {
        $result = db_q(
            'SELECT page_id, collection FROM custom_form_pages WHERE page_id IN (' . implode(', ', array_fill(0, count($ids), '?')) . ')',
            array_map('strval', $ids));

        while ($result && ($row = mysqli_fetch_assoc($result))) {
            $collection[(int) $row['page_id']] = (int) $row['collection'];
        }
    }

    $content = array();

    foreach ($ids as $id) {
        if (pg_form_is_content($id, $collection[$id] ?? 0, $context['blog_page_id'])) {
            $content[] = $id;
        }
    }

    return $content;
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
 * @return array of rows: id, message, created_timestamp, created_user_id, name
 *               (the username when it was written), created_username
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
            comments.name,
            user.user_username AS created_username
        FROM comments
        LEFT JOIN user ON user.user_id = comments.created_user_id
        WHERE " . pg_form_reply_sql() . "
        AND (comments.item_id = '" . $submitted_form_id . "')
        ORDER BY comments.created_timestamp DESC, comments.id DESC"
    );
}

/**
 * The newest reply another person sent after the card was drawn, so that two
 * people who opened the same submission do not both answer it unknowingly.
 * Pure.
 *
 * @param array $rows    pg_form_reply_rows(), newest first
 * @param mixed $seen    the id of the newest reply the card showed, '0' for
 *                       none; anything but a number says nothing
 * @param int   $user_id the person who answers now
 * @return array|null the reply's row, null for none
 */
function pg_form_reply_newer(array $rows, $seen, $user_id)
{
    if (!is_scalar($seen) || !preg_match('/^[0-9]+$/', (string) $seen)) {
        return null;
    }

    foreach ($rows as $row) {
        if (((int) $row['id'] > (int) $seen) && ((int) $row['created_user_id'] !== (int) $user_id)) {
            return $row;
        }
    }

    return null;
}

/**
 * The support request a submission opened (support_forms.php): the newest
 * conversation whose source is this submission, whichever way it was
 * answered. Its words are not read; who may open it is the caller's
 * $may_open.
 *
 * @param int           $submitted_form_id
 * @param callable|null $may_open  fn(int $channel_id): bool, null for nobody
 * @return array|null  id, status, last_out_at, answered_at (the newest answer
 *                     given from the request itself, a reply sent from the
 *                     Reply card left out), url ('' when not openable)
 */
function pg_form_reply_request($submitted_form_id, $may_open = null)
{
    $submitted_form_id = (int) $submitted_form_id;

    if (($submitted_form_id < 1) || !pg_schema_has('ws_mail_conversations', 'source')) {
        return null;
    }

    $row = db_item(
        "SELECT id, channel_id, status, last_out_at
        FROM ws_mail_conversations
        WHERE (source = 'form') AND (source_id = '" . $submitted_form_id . "')
        ORDER BY id DESC
        LIMIT 1"
    );

    if (!is_array($row) || empty($row['id'])) {
        return null;
    }

    return array(
        'id'          => (int) $row['id'],
        'status'      => (string) $row['status'],
        'last_out_at' => (int) $row['last_out_at'],
        'answered_at' => pg_form_reply_request_answered_at((int) $row['id'], (int) $row['last_out_at']),
        'url'         => (($may_open !== null) && call_user_func($may_open, (int) $row['channel_id'])) ? 'messages_mail.php?conversation=' . (int) $row['id'] : '',
    );
}

/**
 * When a support request was last answered from the request itself. A reply
 * sent from the Reply card stands in the request too and sets its last
 * answer; the card knows it as a reply already (pg_form_reply_newer()), and
 * asked for again here it would hold a person back over their own words.
 *
 * @param int $conversation_id
 * @param int $last_out_at the conversation's last answer, from either place
 * @return int 0 for none
 */
function pg_form_reply_request_answered_at($conversation_id, $last_out_at)
{
    if (((int) $last_out_at < 1) || !pg_schema_has('ws_mail_items', 'send_state')) {
        return (int) $last_out_at;
    }

    $where = "(conversation_id = '" . (int) $conversation_id . "') AND (direction = 'out')";
    $copy = "(rfc_message_id LIKE '" . pg_form_reply_message_id_prefix() . "%')";

    // Another answer given since the newest copy left it behind.
    if ((int) db_value("SELECT COUNT(*) FROM ws_mail_items WHERE " . $where . " AND " . $copy . " AND (sent_at >= '" . (int) $last_out_at . "')") < 1) {
        return (int) $last_out_at;
    }

    return (int) db_value(
        "SELECT MAX(IF(sent_at > 0, sent_at, created_at))
        FROM ws_mail_items
        WHERE " . $where . " AND (NOT " . $copy . ")
        AND (send_state NOT IN ('failed', 'draft')) AND ((user_id > 0) OR (send_state = 'external'))"
    );
}

/**
 * Whether the submission's support request was answered after the Reply card
 * was drawn. A card that did not say what it showed asks nothing. Pure.
 *
 * @param array|null $request  pg_form_reply_request()
 * @param mixed      $seen     answered_at when the card was drawn, as posted
 * @return bool
 */
function pg_form_reply_request_newer($request, $seen)
{
    return is_array($request) && is_scalar($seen) && preg_match('/^[0-9]+$/', (string) $seen)
        && ((int) ($request['answered_at'] ?? $request['last_out_at']) > (int) $seen);
}

/**
 * The Reply card's lines on the submission's support request: its number,
 * its state and the last answer, so nobody answers the customer a second
 * time here. Pure but for the words.
 *
 * @param array|null $request  pg_form_reply_request()
 * @return string  HTML rows of a pg-kv list, '' without a request
 */
function pg_form_reply_request_rows($request)
{
    if (!is_array($request)) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/support_requests.php');

    $states = array('open' => lang('Open'), 'waiting' => lang('Waiting for the customer'), 'closed' => lang('Closed'));
    $number = h(pg_support_request_number($request['id']));
    $answered = ((int) $request['last_out_at'] > 0) ? get_relative_time(array('timestamp' => (int) $request['last_out_at'])) : h(lang('Not answered'));

    return pg_submitted_form_status_row(lang('Support Request'), (((string) $request['url'] !== '') ? '<a class="pg-link-secondary" href="' . h($request['url']) . '">' . $number . '</a>' : $number)
            . ' · ' . h($states[$request['status']] ?? $states['open']))
        . pg_submitted_form_status_row(lang('Last answer'), $answered);
}

/**
 * Who sent a reply: the account's name now, else the one stored when the
 * reply was written (the account was deleted), else Unknown.
 *
 * @param array $row one of pg_form_reply_rows()
 * @return string plain text
 */
function pg_form_reply_who(array $row)
{
    $who = (string) ($row['created_username'] ?? '');

    if ($who !== '') {
        return $who;
    }

    return ((string) ($row['name'] ?? '') !== '') ? (string) $row['name'] : lang('Unknown');
}

/**
 * The longest reply the card takes, in characters.
 *
 * @return int
 */
function pg_form_reply_max_length()
{
    return 10000;
}

/**
 * The reply e-mail's subject: "Re:" and the form's name, else the
 * submission's reference code. Pure.
 *
 * @param string $form_name
 * @param string $reference_code
 * @return string
 */
function pg_form_reply_subject($form_name, $reference_code = '')
{
    $name = trim(preg_replace('/\s+/u', ' ', (string) $form_name));

    if ($name === '') {
        $name = trim((string) $reference_code);
    }

    return ($name === '') ? 'Re:' : 'Re: ' . $name;
}

/**
 * The text that keeps a reply from being sent, '' when it may go. Pure.
 *
 * @param string $message  pg_form_reply_message()'s answer
 * @return string
 */
function pg_form_reply_message_error($message)
{
    if ($message === '') {
        return lang('Write the reply first.');
    }

    if (mb_strlen($message, 'UTF-8') > pg_form_reply_max_length()) {
        return lang(array('string' => 'The reply may be {var:1} characters long at most.', 'vars' => array(pg_form_reply_max_length())));
    }

    return '';
}

/**
 * The conversation on the site a submission has: its custom form confirms on
 * a page that shows the record (a form item view page, or a page carrying a
 * Form Item View widget) with comments on. Its address with the submission's
 * reference code, as the form sends the submitter there; '' for none.
 *
 * @param int $submitted_form_id
 * @return string
 */
function pg_form_reply_conversation_url($submitted_form_id)
{
    $row = db_item(
        "SELECT
            forms.reference_code,
            custom_form_pages.confirmation_type,
            custom_form_pages.confirmation_page_id,
            page.page_name,
            page.page_type,
            page.comments
        FROM forms
        LEFT JOIN custom_form_pages ON custom_form_pages.page_id = forms.page_id
        LEFT JOIN page ON page.page_id = custom_form_pages.confirmation_page_id
        WHERE forms.id = '" . (int) $submitted_form_id . "'"
    );

    if (!is_array($row) || ((string) $row['confirmation_type'] !== 'page') || ((int) $row['confirmation_page_id'] < 1)
        || ((string) $row['page_name'] === '') || ((string) $row['comments'] !== '1') || ((string) $row['reference_code'] === '')) {
        return '';
    }

    $page_id = (int) $row['confirmation_page_id'];

    if (function_exists('pg_recycle_page_binned') && pg_recycle_page_binned($page_id)) {
        return '';
    }

    $shows_record = ((string) $row['page_type'] === 'form item view')
        || (function_exists('pg_sw_page_widget') && pg_sw_page_widget($page_id, 'form_item_view'));

    if (!$shows_record) {
        return '';
    }

    return URL_SCHEME . HOSTNAME_SETTING . PATH . encode_url_path((string) $row['page_name']) . '?r=' . rawurlencode((string) $row['reference_code']);
}

/**
 * What keeps a reply from going, checked before any mail: the text, the
 * address, a conversation on the site, the submission itself. The Reply card
 * and the API's reply route refuse with the same words.
 *
 * @param int    $submitted_form_id
 * @param string $message  pg_form_reply_message()'s answer
 * @return array code ('' when it may go; message, no_address, conversation,
 *               not_found), text (the refusal), to (the address), subject,
 *               request (pg_form_reply_request_open(), null without one)
 */
function pg_form_reply_check($submitted_form_id, $message)
{
    $submitted_form_id = (int) $submitted_form_id;
    $out = array('code' => '', 'text' => '', 'to' => '', 'subject' => '', 'request' => null);
    $error = pg_form_reply_message_error($message);

    if ($error !== '') {
        return array('code' => 'message', 'text' => $error) + $out;
    }

    $to = (string) get_submitter_email_address($submitted_form_id);

    if (!validate_email_address($to)) {
        return array('code' => 'no_address', 'text' => lang('This submission has no e-mail address.')) + $out;
    }

    if (pg_form_reply_conversation_url($submitted_form_id) !== '') {
        return array('code' => 'conversation', 'text' => lang('This submission has a conversation on the site; answer it there.')) + $out;
    }

    $form = db_item(
        "SELECT forms.reference_code, custom_form_pages.form_name
        FROM forms
        LEFT JOIN custom_form_pages ON custom_form_pages.page_id = forms.page_id
        WHERE forms.id = '" . $submitted_form_id . "'"
    );

    if (!is_array($form)) {
        return array('code' => 'not_found', 'text' => lang('Record not found.')) + $out;
    }

    $request = pg_form_reply_request_open($submitted_form_id);
    $subject = pg_form_reply_subject($form['form_name'], $form['reference_code']);

    // The request's tag brings the customer's answer into the request from a
    // mail program that drops the threading headers.
    if (($request !== null) && ($request['reply_to'] !== '')) {
        $subject = ws_mail_reply_subject($subject, (int) $request['conversation']['id']);
    }

    return array('to' => $to, 'subject' => $subject, 'request' => $request) + $out;
}

/**
 * How the Message-ID of a reply sent from the Reply card or the API starts.
 * The request keeps the reply under it, which tells the reply from an answer
 * given in the request (ws_mail_reply_message_id()).
 *
 * @return string
 */
function pg_form_reply_message_id_prefix()
{
    return 'pg.f';
}

/**
 * The support request a reply is written into as well: the submission's
 * newest conversation with its mailbox. Who may read it is not asked, as
 * nothing of it is shown.
 *
 * @param int $submitted_form_id
 * @return array|null conversation (ws_mail_conversations row), box
 *                    (ws_mail_boxes row, null when removed), reply_to (the
 *                    box's address, '' when the box is not read any more)
 */
function pg_form_reply_request_open($submitted_form_id)
{
    $submitted_form_id = (int) $submitted_form_id;

    if (($submitted_form_id < 1) || !pg_form_requests_kept()) {
        return null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/support_requests.php');

    if (!pg_support_request_ready()) {
        return null;
    }

    $conversation = db_item(
        "SELECT *
        FROM ws_mail_conversations
        WHERE (source = 'form') AND (source_id = '" . $submitted_form_id . "')
        ORDER BY id DESC
        LIMIT 1"
    );

    if (!is_array($conversation) || empty($conversation['id'])) {
        return null;
    }

    $box = ws_mail_box((int) $conversation['box_id']);

    return array('conversation' => $conversation, 'box' => $box, 'reply_to' => pg_form_reply_request_address($box));
}

/**
 * The mailbox address a customer's answer to a reply goes to, so that it is
 * read into the request: '' for a mailbox that is gone, switched off or has
 * no e-mail address. Pure.
 *
 * @param array|null $box ws_mail_boxes row
 * @return string
 */
function pg_form_reply_request_address($box)
{
    if (!is_array($box) || ((int) ($box['enabled'] ?? 0) !== 1)) {
        return '';
    }

    $address = trim((string) ($box['address'] ?? ''));

    return (filter_var($address, FILTER_VALIDATE_EMAIL) !== false) ? $address : '';
}

/**
 * The threading of a reply that goes into a support request as well: a
 * Message-ID of its own, and the customer's newest mail as the one answered.
 * The first mail of a request is the form itself, which the customer never
 * received; naming it does no harm and keeps the thread's order.
 *
 * @param int   $submitted_form_id
 * @param array $request pg_form_reply_request_open()
 * @return array message_id (without angle brackets), answered
 *               (ws_mail_items row or null), headers (for email())
 */
function pg_form_reply_request_thread($submitted_form_id, $request)
{
    $host = pg_mail_hostname();

    if ($host === '') {
        $host = (string) substr((string) strrchr((string) ($request['box']['address'] ?? EMAIL_ADDRESS), '@'), 1);
    }

    $host = preg_replace('/[^a-z0-9.\-]/', '', strtolower($host));
    $message_id = pg_form_reply_message_id_prefix() . (int) $submitted_form_id . '.' . bin2hex(random_bytes(8)) . '@' . (($host !== '') ? $host : 'localhost');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
    $answered = ws_mail_reply_answered((int) $request['conversation']['id']);

    return array('message_id' => $message_id, 'answered' => $answered, 'headers' => ws_mail_reply_headers($answered, $message_id));
}

/**
 * Write a reply that was sent into its support request, as an answer sent
 * from the request is written (ws_mail_reply_send()): the outgoing item with
 * who, when and the typed text, its line under the request's card, the
 * request waiting for the customer and its clocks met. Sends nothing. In a
 * channel that is gone or archived nobody writes, and under a deleted card
 * the line would stand in the channel by itself: there the item and the
 * state are kept without a line.
 *
 * @param array  $request pg_form_reply_request_open()
 * @param array  $thread  pg_form_reply_request_thread()
 * @param int    $user_id the person who answered
 * @param string $to      the address the reply went to
 * @param string $subject as sent
 * @param string $message the typed text
 * @return int the item's id, 0 when it could not be written
 */
function pg_form_reply_request_write($request, $thread, $user_id, $to, $subject, $message)
{
    $conversation = $request['conversation'];
    $conversation_id = (int) $conversation['id'];
    $now = time();

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
    $written = db_q(
        "INSERT INTO ws_mail_items (
            box_id, conversation_id, direction, rfc_message_id, rfc_message_hash, in_reply_to, reference_ids,
            from_email, from_name, to_list, subject, body_text, auth, user_id, sent_at, created_at)
        VALUES (?, ?, 'out', ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pass', ?, ?, ?)",
        array(
            (string) (int) $conversation['box_id'],
            (string) $conversation_id,
            $thread['message_id'],
            ws_mail_hash($thread['message_id'], ''),
            is_array($thread['answered']) ? (string) $thread['answered']['rfc_message_id'] : '',
            trim(str_replace(array('<', '>'), '', (string) ($thread['headers']['References'] ?? ''))),
            mb_substr((string) EMAIL_ADDRESS, 0, 255),
            mb_substr((string) ws_person_name((int) $user_id), 0, 255),
            $to,
            mb_substr($subject, 0, 255),
            $message,
            (string) (int) $user_id,
            (string) $now,
            (string) $now,
        )
    );

    $item_id = $written ? (int) mysqli_insert_id(db::$con) : 0;

    if ($item_id < 1) {
        return 0;
    }

    $channel = ws_channel((int) $conversation['channel_id']);
    $card = ws_message((int) $conversation['message_id']);
    $card_shown = $card && ((int) $card['deleted_at'] === 0);

    if ($channel && ((int) $channel['archived_at'] === 0) && ($card_shown || !$card)) {
        $parent_id = ($card_shown && ((int) $card['channel_id'] === (int) $channel['id'])) ? (int) $card['id'] : 0;
        $line = ws_mail_message_write((int) $channel['id'], $parent_id, $item_id, ws_mail_message_body($message), 0, '', $now);

        db("UPDATE ws_mail_items SET message_id = '" . (int) $line . "' WHERE id = '" . $item_id . "'");
    }

    // Answered: the request waits for the customer, whose next mail opens it again.
    db("UPDATE ws_mail_conversations SET last_out_at = '" . $now . "', status = 'waiting', closed_at = 0,
            first_reply_at = IF(first_reply_at = 0, '" . $now . "', first_reply_at), updated_at = '" . $now . "'
        WHERE id = '" . $conversation_id . "'");
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/support_request_address.php');
    pg_support_request_address_follow($conversation_id);
    ws_mail_notice_answered($conversation);

    if ($card_shown) {
        ws_message_touch((int) $card['id']);
    }

    return $item_id;
}

/**
 * The longest visitor's message quoted under a reply, in characters, labels
 * included.
 *
 * @return int
 */
function pg_form_reply_quote_max_length()
{
    return 2000;
}

/**
 * A stored text area answer as text: a rich text answer (form_data.type
 * 'html') as its words, a line for each block; any other answer is text
 * already, a "<" in it was typed. Pure.
 *
 * @param mixed  $data form_data.data
 * @param string $type form_data.type
 * @return string
 */
function pg_form_reply_answer_text($data, $type)
{
    $text = (string) $data;

    if ((string) $type !== 'html') {
        return $text;
    }

    $text = preg_replace('#<(script|style)\b[^>]*>.*?</\1\s*>#is', '', $text);
    $text = preg_replace('/\s+/', ' ', (string) $text);
    $text = preg_replace('#<br\b[^>]*>|</(?:li|tr)\s*>#i', "\n", (string) $text);
    $text = preg_replace('#</(?:p|div|h[1-6]|blockquote|ul|ol|table|pre)\s*>#i', "\n\n", (string) $text);
    $text = html_entity_decode(strip_tags((string) $text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $text = str_replace("\xC2\xA0", ' ', $text);
    $text = preg_replace('/ *\n */', "\n", $text);

    return trim((string) preg_replace('/\n{3,}/', "\n\n", (string) $text));
}

/**
 * What a reply's e-mail carries under the typed text, as plain text: a
 * separator line, the visitor's message, the reference code last. Several
 * answers each stand under their label; one needs none. The message is cut
 * at pg_form_reply_quote_max_length(), the reference code never. Pure.
 *
 * @param array  $answers        list of label (may hold markup), text, in the
 *                               order to show; a blank text is left out
 * @param array  $words          message and code, the two fixed words
 * @param string $reference_code
 * @return string '' when there is neither a message nor a code
 */
function pg_form_reply_quote(array $answers, array $words, $reference_code)
{
    $given = array();

    foreach ($answers as $answer) {
        $text = pg_form_reply_message($answer['text'] ?? '');

        if ($text !== '') {
            $label = html_entity_decode(strip_tags((string) ($answer['label'] ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $given[] = array('label' => rtrim(trim((string) preg_replace('/\s+/', ' ', $label)), ': '), 'text' => $text);
        }
    }

    $blocks = array();

    foreach ($given as $answer) {
        $blocks[] = (((count($given) > 1) && ($answer['label'] !== '')) ? $answer['label'] . ":\n" : '') . $answer['text'];
    }

    $message = implode("\n\n", $blocks);
    $max = pg_form_reply_quote_max_length();

    if (mb_strlen($message, 'UTF-8') > $max) {
        $message = rtrim(mb_substr($message, 0, $max - 1, 'UTF-8')) . '…';
    }

    $parts = array();

    if ($message !== '') {
        $parts[] = $words['message'] . "\n\n" . $message;
    }

    $reference_code = trim((string) $reference_code);

    if ($reference_code !== '') {
        $parts[] = $words['code'] . ': ' . $reference_code;
    }

    return $parts ? "----------\n" . implode("\n\n", $parts) : '';
}

/**
 * pg_form_reply_quote() for a submission: the answers of its form's text
 * area fields, in form order. No other type is read, and no field hidden
 * from the submitter: its text is the office's own. The two words are in the
 * site's source language, as the submission does not keep the language it was
 * sent in; never in the panel language of the person who answers.
 *
 * @param int $submitted_form_id
 * @return string
 */
function pg_form_reply_quote_for($submitted_form_id)
{
    $id = (string) (int) $submitted_form_id;
    $answers = array();
    $result = db_q(
        "SELECT form_fields.label, form_data.data, form_data.type
        FROM form_data
        INNER JOIN form_fields ON form_fields.id = form_data.form_field_id
        WHERE (form_data.form_id = ?)
        AND (form_fields.type = 'text area')
        AND (form_fields.office_use_only = 0)
        ORDER BY form_fields.sort_order, form_fields.id, form_data.id",
        array($id));

    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $answers[] = array('label' => $row['label'], 'text' => pg_form_reply_answer_text($row['data'], $row['type']));
    }

    $words = pg_tr_hold_language(pg_tr_source_language(), function () {
        return array('message' => lang('Your message'), 'code' => lang('Reference code'));
    });

    return pg_form_reply_quote($answers, $words, (string) db_value("SELECT reference_code FROM forms WHERE id = '" . $id . "'"));
}

/**
 * The reply e-mail's body: the typed text, the quote under it. Pure.
 *
 * @param string $message pg_form_reply_message()'s answer
 * @param string $quote   pg_form_reply_quote()'s answer
 * @return string
 */
function pg_form_reply_mail_body($message, $quote)
{
    return ($quote === '') ? $message : $message . "\n\n" . $quote;
}

/**
 * E-mail a reply to the person who sent the submission, at once, and keep
 * it once the mailer took it. Plain text, with the visitor's message and the
 * reference code under the typed text, which alone is kept; From the site's
 * address, Reply-To the person who answers. A submission that opened a
 * support request: the same one e-mail carries the request's threading, its
 * Reply-To is the request's mailbox, so the customer's answer comes into the
 * request, and the reply is written into the request too.
 *
 * @param int    $submitted_form_id
 * @param int    $user_id  the person who answers
 * @param string $message  the text as typed
 * @param array  $outcome  set to code (pg_form_reply_check()'s, or
 *                         not_sent, not_kept, '' when kept) and id (the row)
 * @return string '' when sent and kept, else the text to show
 */
function pg_form_reply_send($submitted_form_id, $user_id, $message, &$outcome = null)
{
    $submitted_form_id = (int) $submitted_form_id;
    $user_id = (int) $user_id;
    $message = pg_form_reply_message($message);
    $check = pg_form_reply_check($submitted_form_id, $message);
    $outcome = array('code' => $check['code'], 'id' => 0);

    if ($check['code'] !== '') {
        return $check['text'];
    }

    $request = $check['request'];
    $thread = ($request !== null) ? pg_form_reply_request_thread($submitted_form_id, $request) : null;
    $reply_to = (($request !== null) && ($request['reply_to'] !== '')) ? $request['reply_to']
        : (string) db_value("SELECT user_email FROM user WHERE user_id = '" . $user_id . "'");

    $sent = email(array(
        'to'                 => $check['to'],
        'from_name'          => ORGANIZATION_NAME,
        'from_email_address' => EMAIL_ADDRESS,
        'reply_to'           => validate_email_address($reply_to) ? $reply_to : '',
        'subject'            => $check['subject'],
        'format'             => 'plain_text',
        'body'               => pg_form_reply_mail_body($message, pg_form_reply_quote_for($submitted_form_id)),
        'type'               => 'system',
        'headers'            => ($thread !== null) ? $thread['headers'] : array(),
    ));

    if (!$sent) {
        $reason = function_exists('pg_mail_last_error') ? trim((string) pg_mail_last_error()) : '';
        $outcome['code'] = 'not_sent';

        return trim(lang('The reply could not be sent.') . ' ' . $reason);
    }

    $outcome['id'] = pg_form_reply_write($submitted_form_id, $user_id, $message);

    // The mail has left; a line that cannot be written only costs its record.
    if ($request !== null) {
        pg_form_reply_request_write($request, $thread, $user_id, $check['to'], $check['subject'], $message);
    }

    if ($outcome['id'] < 1) {
        $outcome['code'] = 'not_kept';

        return lang('The reply was sent but could not be kept under the submission.');
    }

    return '';
}

/**
 * The submission screen's "Reply" card: the address it goes to, the box and
 * "Send reply", the sent replies under it, newest first. Without an address
 * it says so and has no box; with a conversation on the site it offers that
 * instead of the box. The button posts a separate form (returned as 'form')
 * through its form attribute, as the card sits inside the screen's own form.
 * The reason of a refusal is printed under the box by the panel's own
 * field feedback (the liveform error of reply_message); the card marks the
 * box. Pure.
 *
 * @param array $state id, address, conversation_url, rows (pg_form_reply_rows()),
 *                     message (the text kept after a refusal), error
 * @return array array('card' => HTML, 'form' => HTML)
 */
function pg_form_reply_card($state)
{
    $id = (int) ($state['id'] ?? 0);
    $address = (string) ($state['address'] ?? '');
    $conversation_url = (string) ($state['conversation_url'] ?? '');
    $error = (string) ($state['error'] ?? '');
    $form = '';

    // The newest reply shown, posted back: a colleague's reply sent since is
    // shown before this one goes (pg_form_reply_newer()).
    $seen = 0;

    foreach ((array) ($state['rows'] ?? array()) as $row) {
        $seen = max($seen, (int) ($row['id'] ?? 0));
    }

    // The request the submission opened stands above the box: its answers go
    // to the same person.
    $request_rows = pg_form_reply_request_rows($state['request'] ?? null);

    if ($address === '') {
        $body = (($request_rows !== '') ? '<dl class="pg-kv">' . $request_rows . '</dl>' : '')
            . '<div class="pg-text-meta">' . h(lang('This submission has no e-mail address.')) . '</div>';
    } elseif ($conversation_url !== '') {
        $body = '<dl class="pg-kv">' . $request_rows . pg_submitted_form_status_row(lang('To'), h($address)) . '</dl>'
            . '<div class="pg-text-meta mt-2">' . h(lang('This submission has a conversation on the site.')) . '</div>'
            . '<a class="pg-button pg-button-quiet pg-button-sm mt-3" href="' . h($conversation_url) . '" target="_blank" rel="noopener">' . h(lang('Open conversation')) . '</a>';
    } else {
        $body = '<dl class="pg-kv">' . $request_rows . pg_submitted_form_status_row(lang('To'), h($address)) . '</dl>'
            . '<div class="mt-3"><label class="pg-field-label" for="reply_message">' . h(lang('Message')) . '</label>'
            . '<textarea class="pg-input' . (($error !== '') ? ' is-invalid' : '') . '" id="reply_message" name="reply_message" form="pg_form_reply" rows="4" maxlength="' . pg_form_reply_max_length() . '"'
            . (($error !== '') ? ' aria-invalid="true"' : '') . '>' . h((string) ($state['message'] ?? '')) . '</textarea>'
            . '<button type="submit" form="pg_form_reply" name="reply_send" value="1" class="pg-button pg-button-quiet pg-button-sm mt-3">' . h(lang('Send reply')) . '</button></div>';
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_saved_once.php');
        $form = '<form id="pg_form_reply" action="edit_submitted_form.php?id=' . $id . '" method="post">' . get_token_field() . pg_form_saved_once_field() . '<input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="reply_seen" value="' . $seen . '">'
            . '<input type="hidden" name="request_seen" value="' . (int) ($state['request']['answered_at'] ?? ($state['request']['last_out_at'] ?? 0)) . '"></form>';
    }

    foreach ((array) ($state['rows'] ?? array()) as $index => $row) {
        $who = pg_form_reply_who($row);

        $body .= '<div class="' . (($index === 0) ? 'mt-4 pt-4 border-top' : 'mt-3 pt-3 border-top') . '">'
            . '<div class="d-flex flex-wrap justify-content-between gap-2"><span class="pg-text-2 text-break">' . h($who) . '</span>'
            . '<span class="pg-text-meta">' . get_relative_time(array('timestamp' => (int) ($row['created_timestamp'] ?? 0))) . '</span></div>'
            . '<div class="pg-text-2 mt-1 text-break">' . nl2br(h((string) ($row['message'] ?? ''))) . '</div></div>';
    }

    return array('card' => pg_submitted_form_status_card(lang('Reply'), $body), 'form' => $form);
}

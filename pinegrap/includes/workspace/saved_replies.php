<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - saved replies: a person's own texts, each under a short word
 * (its shortcut), picked in the composer with ; and put into the message
 * being written. The body may hold {customer} and {order}; they stay
 * placeholders in the row and are filled from the channel's customer when
 * the reply is put in, so no customer data is kept here.
 *
 * Every row has a scope. A 'personal' row is its person's alone: nobody else
 * reaches it, administrators included, and it goes with its user
 * (delete_users.php, edit_user.php). A 'team' row has user_id 0: every
 * Workspace member reads it, and adding, changing or deleting one takes the
 * right to manage team replies (ws_rights() 'replies').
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
 * How many saved replies one person may keep.
 */
const WS_SAVED_REPLIES_MAX = 200;

/**
 * How many saved replies the team keeps together.
 */
const WS_SAVED_REPLIES_TEAM_MAX = 500;

/**
 * The longest shortcut and title, as their columns hold them.
 */
const WS_SAVED_REPLY_SHORTCUT_MAX = 32;
const WS_SAVED_REPLY_TITLE_MAX = 100;

/**
 * The two scopes: a person's own replies and the team's.
 */
const WS_SAVED_REPLY_PERSONAL = 'personal';
const WS_SAVED_REPLY_TEAM = 'team';

/**
 * A scope as sent: 'team' or 'personal' (anything else).
 *
 * @param mixed $scope
 * @return string
 */
function ws_saved_reply_scope($scope)
{
    return ($scope === WS_SAVED_REPLY_TEAM) ? WS_SAVED_REPLY_TEAM : WS_SAVED_REPLY_PERSONAL;
}

/**
 * The user_id a scope's rows carry: the person's for their own, 0 for the
 * team's.
 *
 * @param int    $user_id
 * @param string $scope
 * @return int
 */
function ws_saved_reply_owner_id($user_id, $scope)
{
    return (ws_saved_reply_scope($scope) === WS_SAVED_REPLY_TEAM) ? 0 : (int) $user_id;
}

/**
 * How many replies a scope keeps.
 *
 * @param string $scope
 * @return int
 */
function ws_saved_reply_limit($scope)
{
    return (ws_saved_reply_scope($scope) === WS_SAVED_REPLY_TEAM) ? WS_SAVED_REPLIES_TEAM_MAX : WS_SAVED_REPLIES_MAX;
}

/**
 * Whether the viewer may add, change and delete the team's replies.
 *
 * @param array $viewer ws_viewer()
 * @return bool
 */
function ws_saved_reply_can_manage_team($viewer)
{
    return !empty($viewer['member']) && !empty($viewer['replies']);
}

/**
 * Whether the table is there: the files land before the upgrade runs.
 *
 * @return bool
 */
function ws_saved_replies_ready()
{
    return function_exists('pg_schema_has') && pg_schema_has('ws_saved_replies');
}

/**
 * The longest body: a reply is put into a message, so it is never longer
 * than a message may be.
 *
 * @return int
 */
function ws_saved_reply_body_max()
{
    return defined('WS_MESSAGE_MAX') ? (int) WS_MESSAGE_MAX : 4000;
}

/**
 * A shortcut as it is kept: without the ; it is typed after, trimmed, in
 * Turkish lower case. '' when it is not one word of letters, digits, - and _
 * of at most WS_SAVED_REPLY_SHORTCUT_MAX characters.
 *
 * @param mixed $typed
 * @return string
 */
function ws_saved_reply_shortcut($typed)
{
    if (!is_string($typed)) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/commands.php');

    $shortcut = ws_lower(ltrim(trim($typed), ';'));

    if (!preg_match('/^[\p{L}\p{N}_-]{1,' . WS_SAVED_REPLY_SHORTCUT_MAX . '}$/u', $shortcut)) {
        return '';
    }

    return $shortcut;
}

/**
 * Checks the fields of a reply and gives them back as they are kept. On a
 * change only the fields sent are checked and given back; a new reply needs
 * a shortcut and a body, and a reply without a title is called by its
 * shortcut.
 *
 * @param mixed $input   shortcut, title, body
 * @param bool  $partial a change to a kept reply
 * @return array ok, sets; or ok false, status 422, error (shortcut_invalid,
 *               title_too_long, body_empty, body_too_long, nothing_to_change)
 *               and field
 */
function ws_saved_reply_input_check($input, $partial = false)
{
    $input = is_array($input) ? $input : array();
    $refuse = function ($error, $field) {
        return array('ok' => false, 'status' => 422, 'error' => $error, 'field' => $field);
    };
    $sets = array();

    if (!$partial || array_key_exists('shortcut', $input)) {
        $sets['shortcut'] = ws_saved_reply_shortcut($input['shortcut'] ?? null);

        if ($sets['shortcut'] === '') {
            return $refuse('shortcut_invalid', 'shortcut');
        }
    }

    if (!$partial || array_key_exists('title', $input)) {
        $title = is_string($input['title'] ?? null) ? trim((string) preg_replace('/[\p{Cc}\s]+/u', ' ', $input['title'])) : '';

        if (mb_strlen($title, 'UTF-8') > WS_SAVED_REPLY_TITLE_MAX) {
            return $refuse('title_too_long', 'title');
        }

        $sets['title'] = $title;
    }

    if (!$partial || array_key_exists('body', $input)) {
        $body = is_string($input['body'] ?? null) ? rtrim(str_replace(array("\r\n", "\r"), "\n", $input['body'])) : '';

        if (trim($body) === '') {
            return $refuse('body_empty', 'body');
        }

        if (mb_strlen($body, 'UTF-8') > ws_saved_reply_body_max()) {
            return $refuse('body_too_long', 'body');
        }

        $sets['body'] = $body;
    }

    if ($partial && ($sets === array())) {
        return $refuse('nothing_to_change', null);
    }

    if (!$partial && ($sets['title'] === '')) {
        $sets['title'] = $sets['shortcut'];
    }

    return array('ok' => true, 'sets' => $sets);
}

/**
 * A person's saved replies, or the team's, by shortcut.
 *
 * @param int    $user_id the person; for the team, the person reading
 * @param string $scope
 * @return array[] ws_saved_replies rows
 */
function ws_saved_replies_rows($user_id, $scope = WS_SAVED_REPLY_PERSONAL)
{
    if (((int) $user_id <= 0) || !ws_saved_replies_ready()) {
        return array();
    }

    $result = db_q("SELECT id, user_id, scope, shortcut, title, body, created_at, updated_at FROM ws_saved_replies WHERE user_id = ? AND scope = ? ORDER BY shortcut, id",
        array(ws_saved_reply_owner_id($user_id, $scope), ws_saved_reply_scope($scope)));
    $rows = array();

    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $rows[] = $row;
    }

    return $rows;
}

/**
 * One of a person's saved replies, or one of the team's; null for one that
 * is not in that scope or is another person's.
 *
 * @param int    $user_id the person; for the team, the person reading
 * @param int    $id
 * @param string $scope
 * @return array|null
 */
function ws_saved_reply_find($user_id, $id, $scope = WS_SAVED_REPLY_PERSONAL)
{
    if (((int) $user_id <= 0) || ((int) $id <= 0) || !ws_saved_replies_ready()) {
        return null;
    }

    $result = db_q("SELECT id, user_id, scope, shortcut, title, body, created_at, updated_at FROM ws_saved_replies WHERE id = ? AND user_id = ? AND scope = ?",
        array((int) $id, ws_saved_reply_owner_id($user_id, $scope), ws_saved_reply_scope($scope)));
    $row = $result ? mysqli_fetch_assoc($result) : null;

    return is_array($row) ? $row : null;
}

/**
 * Which of the given rows holds a shortcut, leaving one row out.
 *
 * @param array[] $rows     ws_saved_replies_rows()
 * @param string  $shortcut ws_saved_reply_shortcut()
 * @param int     $except   the id of the reply being changed
 * @return array|null
 */
function ws_saved_reply_holder($rows, $shortcut, $except = 0)
{
    foreach ($rows as $row) {
        if (((int) $row['id'] !== (int) $except) && ((string) $row['shortcut'] === (string) $shortcut)) {
            return $row;
        }
    }

    return null;
}

/**
 * The checks of saving a reply, shared by the panel and both API calls (a
 * rehearsal meets the same refusals): a team reply only with the right, the
 * fields, the shortcut free within its scope (the person's own replies, or
 * the team's), and at most ws_saved_reply_limit() of them.
 *
 * @param array      $viewer ws_viewer()
 * @param mixed      $input  shortcut, title, body
 * @param array|null $row    the kept reply being changed, null for a new one
 * @param string     $scope  a new reply's scope; a change keeps the row's
 * @return array ok, sets; or ok false, status (403, 422, 409, 503), error
 *               (also not_allowed, shortcut_taken, limit_reached, not_ready)
 *               and field
 */
function ws_saved_reply_save_check($viewer, $input, $row = null, $scope = WS_SAVED_REPLY_PERSONAL)
{
    $scope = ws_saved_reply_scope(($row !== null) ? $row['scope'] : $scope);

    if (($scope === WS_SAVED_REPLY_TEAM) && !ws_saved_reply_can_manage_team($viewer)) {
        return array('ok' => false, 'status' => 403, 'error' => 'not_allowed', 'field' => null);
    }

    if (!ws_saved_replies_ready()) {
        return array('ok' => false, 'status' => 503, 'error' => 'not_ready', 'field' => null);
    }

    $checked = ws_saved_reply_input_check($input, $row !== null);

    if (!$checked['ok']) {
        return $checked;
    }

    return ws_saved_reply_rows_check($checked, ws_saved_replies_rows((int) $viewer['id'], $scope), $row, $scope);
}

/**
 * The checks of ws_saved_reply_save_check() against the replies the scope
 * already keeps: at most ws_saved_reply_limit() of them, and the shortcut
 * free among them (a team shortcut among the team's, a personal one among
 * the person's own).
 *
 * @param array      $checked ws_saved_reply_input_check(), ok
 * @param array[]    $rows    the scope's replies (ws_saved_replies_rows())
 * @param array|null $row     the kept reply being changed, null for a new one
 * @param string     $scope
 * @return array $checked, its title filled on a change; or ok false, status
 *               409, error (shortcut_taken, limit_reached) and field
 */
function ws_saved_reply_rows_check($checked, $rows, $row, $scope)
{
    if (($row === null) && (count($rows) >= ws_saved_reply_limit($scope))) {
        return array('ok' => false, 'status' => 409, 'error' => 'limit_reached', 'field' => null);
    }

    if (isset($checked['sets']['shortcut'])
        && (ws_saved_reply_holder($rows, $checked['sets']['shortcut'], ($row === null) ? 0 : (int) $row['id']) !== null)) {
        return array('ok' => false, 'status' => 409, 'error' => 'shortcut_taken', 'field' => 'shortcut');
    }

    // A title cleared on a change is the shortcut again.
    if (($row !== null) && (($checked['sets']['title'] ?? null) === '')) {
        $checked['sets']['title'] = $checked['sets']['shortcut'] ?? (string) $row['shortcut'];
    }

    return $checked;
}

/**
 * Saves a new reply, the person's or the team's, or a change to one.
 *
 * @param array      $viewer ws_viewer()
 * @param mixed      $input  shortcut, title, body
 * @param array|null $row    the kept reply being changed, null for a new one
 * @param string     $scope  a new reply's scope; a change keeps the row's
 * @return array ok, id; or what ws_saved_reply_save_check() refused
 */
function ws_saved_reply_save($viewer, $input, $row = null, $scope = WS_SAVED_REPLY_PERSONAL)
{
    $checked = ws_saved_reply_save_check($viewer, $input, $row, $scope);

    if (!$checked['ok']) {
        return $checked;
    }

    $sets = $checked['sets'];
    $now = time();
    $scope = ws_saved_reply_scope(($row !== null) ? $row['scope'] : $scope);
    $user_id = ws_saved_reply_owner_id((int) $viewer['id'], $scope);

    if ($row === null) {
        $ok = db_q("INSERT INTO ws_saved_replies (user_id, scope, shortcut, title, body, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?)",
            array($user_id, $scope, $sets['shortcut'], $sets['title'], $sets['body'], $now, $now));

        // The unique key answers a shortcut written meanwhile, or one the
        // collation counts as the same word.
        if (!$ok) {
            return array('ok' => false, 'status' => 409, 'error' => 'shortcut_taken', 'field' => 'shortcut');
        }

        return array('ok' => true, 'id' => (int) mysqli_insert_id(db::$con));
    }

    $parts = array();
    $values = array();

    foreach (array('shortcut', 'title', 'body') as $field) {
        if (array_key_exists($field, $sets)) {
            $parts[] = $field . ' = ?';
            $values[] = $sets[$field];
        }
    }

    $values[] = $now;
    $values[] = (int) $row['id'];
    $values[] = $user_id;
    $values[] = $scope;

    if (!db_q("UPDATE ws_saved_replies SET " . implode(', ', $parts) . ", updated_at = ? WHERE id = ? AND user_id = ? AND scope = ?", $values)) {
        return array('ok' => false, 'status' => 409, 'error' => 'shortcut_taken', 'field' => 'shortcut');
    }

    return array('ok' => true, 'id' => (int) $row['id']);
}

/**
 * Deletes one of the person's replies, or one of the team's with the right.
 *
 * @param array $viewer ws_viewer()
 * @param array $row    ws_saved_reply_find()
 * @return bool
 */
function ws_saved_reply_delete($viewer, $row)
{
    $scope = ws_saved_reply_scope($row['scope'] ?? null);

    if (!ws_saved_replies_ready() || (($scope === WS_SAVED_REPLY_TEAM) && !ws_saved_reply_can_manage_team($viewer))) {
        return false;
    }

    return (bool) db_q("DELETE FROM ws_saved_replies WHERE id = ? AND user_id = ? AND scope = ?",
        array((int) $row['id'], ws_saved_reply_owner_id((int) $viewer['id'], $scope), $scope));
}

/**
 * A reply as the API and the composer read it.
 *
 * @param array $row ws_saved_replies row
 * @return array
 */
function ws_saved_reply_present($row)
{
    return array(
        'id'         => (int) $row['id'],
        'scope'      => ws_saved_reply_scope($row['scope'] ?? null),
        'shortcut'   => (string) $row['shortcut'],
        'title'      => (string) $row['title'],
        'body'       => (string) $row['body'],
        'created_at' => ws_flow_time($row['created_at']),
        'updated_at' => ws_flow_time($row['updated_at']),
    );
}

/**
 * What a refusal of ws_saved_reply_save_check() says to the person, shared by
 * the panel and the API.
 *
 * @param string $error
 * @param string $scope the reply's scope
 * @return string
 */
function ws_saved_reply_error_text($error, $scope = WS_SAVED_REPLY_PERSONAL)
{
    $team = (ws_saved_reply_scope($scope) === WS_SAVED_REPLY_TEAM);
    $messages = array(
        'shortcut_invalid'  => lang('A shortcut is one word of letters, digits, - and _, at most 32 characters.'),
        'shortcut_taken'    => $team ? lang('Another team reply has this shortcut.') : lang('Another of your saved replies has this shortcut.'),
        'not_allowed'       => lang('Managing team replies takes the right to manage them.'),
        'title_too_long'    => lang('The title is longer than 100 characters.'),
        'body_empty'        => lang('The reply is empty.'),
        'body_too_long'     => lang(array('string' => 'A message can be at most {var:1} characters long.', 'vars' => ws_saved_reply_body_max())),
        'nothing_to_change' => lang('Nothing to change was sent.'),
        'limit_reached'     => $team
            ? lang(array('string' => 'The team may keep {var:1} saved replies.', 'vars' => WS_SAVED_REPLIES_TEAM_MAX))
            : lang(array('string' => 'A person may keep {var:1} saved replies.', 'vars' => WS_SAVED_REPLIES_MAX)),
        'not_ready'         => lang('The database has to be updated first.'),
    );

    return $messages[(string) $error] ?? (string) $error;
}

/**
 * A reply's body with {customer} and {order} filled, in any case. A
 * placeholder without a value stays as typed, so the writer sees what is
 * left to fill before sending.
 *
 * @param string $body
 * @param array  $values customer, order (ws_saved_reply_values())
 * @return string
 */
function ws_saved_reply_fill($body, $values)
{
    return (string) preg_replace_callback('/\{(customer|order)\}/i', function ($match) use ($values) {
        $value = trim((string) ($values[strtolower($match[1])] ?? ''));

        return ($value !== '') ? $value : $match[0];
    }, (string) $body);
}

/**
 * The channel whose customer fills a reply: a discussion's own row carries
 * no customer (threads.php writes contact_id 0), so a reply put in there is
 * filled from the channel the discussion is about. Pure.
 *
 * @param array      $channel the channel being written in
 * @param array|null $parent  ws_thread_parent_channel() of a discussion
 * @return array
 */
function ws_saved_reply_place($channel, $parent)
{
    return (ws_channel_is_thread($channel) && is_array($parent)) ? $parent : $channel;
}

/**
 * The place a reply written to an e-mail, WhatsApp or SMS conversation is
 * filled for: the conversation's channel, about the conversation's own
 * sender. A box's channel holds many customers' conversations, so its own
 * customer, if it has one, is somebody else; a sender matched to no contact
 * or account leaves the place about nobody, and {customer} and {order} stay
 * as typed. Pure.
 *
 * @param array|null $channel      the conversation's channel
 * @param array      $conversation ws_mail_conversations row: contact_id,
 *                                 user_id (a verified sender's record)
 * @return array a channel row with customer_type, customer_id, contact_id
 */
function ws_saved_reply_conversation_place($channel, $conversation)
{
    $place = is_array($channel) ? $channel : array();
    $contact_id = (int) ($conversation['contact_id'] ?? 0);
    $user_id = (int) ($conversation['user_id'] ?? 0);

    $place['customer_type'] = '';
    $place['customer_id'] = 0;
    $place['contact_id'] = 0;
    // The day ws_channel_as_held() asks for is the sender's conversation's,
    // not that of the box's channel.
    $place['created_at'] = (int) ($conversation['created_at'] ?? 0);

    if ($contact_id > 0) {
        $place['customer_type'] = 'contact';
        $place['customer_id'] = $contact_id;
        $place['contact_id'] = $contact_id;
    } elseif ($user_id > 0) {
        $place['customer_type'] = 'user_account';
        $place['customer_id'] = $user_id;
    }

    return $place;
}

/**
 * The place an answer to a conversation of a mail, WhatsApp or SMS box is
 * filled for (ws_saved_reply_conversation_place()), for a reader who may
 * answer it (ws_mail_can_answer()); null otherwise.
 *
 * @param array $viewer
 * @param int   $conversation_id ws_mail_conversations.id
 * @return array|null
 */
function ws_saved_reply_conversation_channel($viewer, $conversation_id)
{
    if (((int) $conversation_id <= 0) || !function_exists('ws_mail_can_answer') || !function_exists('pg_schema_has')
        || !pg_schema_has('ws_mail_conversations')) {
        return null;
    }

    $result = db_q("SELECT * FROM ws_mail_conversations WHERE id = ?", array((int) $conversation_id));
    $conversation = $result ? mysqli_fetch_assoc($result) : null;
    $channel = is_array($conversation) ? ws_channel((int) $conversation['channel_id']) : null;

    if (!is_array($channel) || !ws_mail_can_answer($viewer, $channel)) {
        return null;
    }

    return ws_saved_reply_conversation_place($channel, pg_contact_since_rows('ws_mail_conversations', array($conversation))[0]);
}

/**
 * The values a reply is filled with in a channel, as the reader sees its
 * customer (ws_customer_summary()): the customer's name when the reader may
 * see the record, the number of their latest order when the reader holds
 * the ecommerce right. Empty for a channel about nobody. In a discussion,
 * the customer of the channel it is about (ws_saved_reply_place()).
 *
 * @param array $viewer
 * @param array $channel a ws_channels row the reader may read
 * @return array customer, order; a value missing is not there
 */
function ws_saved_reply_values($viewer, $channel)
{
    $channel = ws_saved_reply_place($channel, ws_channel_is_thread($channel) ? ws_thread_parent_channel($channel) : null);
    $identity = ws_customer_identity($viewer, $channel);

    if (!is_array($identity)) {
        return array();
    }

    $values = array();

    if (!empty($identity['customer']['known'])) {
        $values['customer'] = (string) $identity['customer']['label'];
    }

    $summary = ws_customer_summary($viewer, $channel, $identity);
    $order = (string) ($summary['orders']['latest'][0]['number'] ?? '');

    if ($order !== '') {
        $values['order'] = $order;
    }

    return $values;
}

/**
 * The person's own replies and the team's in the order the ; list offers
 * them: the person's first, then the team's, so on a shortcut both hold the
 * person's reply comes first. Each part keeps its own order (by shortcut).
 *
 * @param array[] $personal
 * @param array[] $team
 * @return array[]
 */
function ws_saved_replies_order($personal, $team)
{
    return array_merge(array_values((array) $personal), array_values((array) $team));
}

/**
 * The person's replies and the team's, for the composer's ; list and the
 * list that manages them: each as kept, its body filled for the channel
 * being written in (text) and the names of the tags it holds (labels), for
 * the writing box. A member who is no Workspace member reads none of the
 * team's.
 *
 * @param array      $viewer
 * @param array|null $channel the channel being written in; null fills nothing
 * @return array[] ws_saved_reply_present() and text, labels
 */
function ws_saved_replies_for_box($viewer, $channel = null)
{
    $rows = ws_saved_replies_order(
        ws_saved_replies_rows((int) $viewer['id']),
        empty($viewer['member']) ? array() : ws_saved_replies_rows((int) $viewer['id'], WS_SAVED_REPLY_TEAM)
    );

    if (empty($rows)) {
        return array();
    }

    $values = is_array($channel) ? ws_saved_reply_values($viewer, $channel) : array();
    $tokens = array();

    foreach ($rows as $row) {
        $tokens = array_merge($tokens, ws_tokens((string) $row['body']));
    }

    $refs = $tokens ? ws_refs_resolve($viewer, $tokens) : array();
    $items = array();

    foreach ($rows as $row) {
        $labels = array();

        foreach (ws_tokens((string) $row['body']) as $token) {
            $key = $token['type'] . ':' . $token['id'];

            if (isset($refs[$key])) {
                $labels['<' . $token['sigil'] . $key . '>'] = $refs[$key]['label'];
            }
        }

        $items[] = array_merge(ws_saved_reply_present($row), array(
            'text'   => ws_saved_reply_fill((string) $row['body'], $values),
            'labels' => $labels,
        ));
    }

    return $items;
}

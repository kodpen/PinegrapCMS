<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - approval requests: a message that asks chosen people of the
 * channel to approve something, with a card under it that shows who has
 * approved, who has refused and who is still to answer.
 *
 * The text of the request is the message (its tags work as anywhere else;
 * the first record tagged in it is the record the card points at); the
 * title, the rule, the deadline and the people are the card's. The rule is
 * "any" - the first approval settles it - or "all" - everybody has to
 * approve. A refusal settles it at once, and a deadline that passes with the
 * rule unmet lets it expire. Only the people asked may answer, each once;
 * the server checks that, whatever the screen offers. The person who asked
 * may take the request back, and staff (roles 0-2) may close it.
 *
 * A settled request is closed first, with one conditional update, so two
 * answers arriving together do not both write a result. The result is
 * written into the channel as a locked decision, in the name of the person
 * who asked, answering the request: it lands on the Decisions tab and the
 * Decision Timeline, and a request of a discussion has its decision copied
 * into the channel the way every decision of a discussion is. A request
 * taken back or closed is said as a line of the system's.
 *
 * The people asked are told in their inbox, and everybody concerned when the
 * request is settled. A day before a deadline the ones still to answer are
 * reminded once; the reminder and the expiry run with the scheduled actions
 * (ws_scheduled_run()), and a channel that is opened lets its overdue
 * requests expire as it does its polls.
 *
 * A guest of a room reads the card; they are never asked there. Somebody
 * outside the team - a customer - is asked by e-mail instead, with a link
 * of their own that needs no account (approval_guests.php); their answer
 * counts like everybody else's. A request can be about a task: asked from
 * the task, or with the task tagged when no record is; how it ended is then
 * written onto the task as well.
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
 * The most people one request asks.
 */
define('WS_APPROVAL_MAX_PEOPLE', 10);

/**
 * How long before its deadline a request reminds the people still to
 * answer, in seconds.
 */
define('WS_APPROVAL_REMIND_BEFORE', 86400);

/**
 * The latest deadline ws_approvals.closes_at (INT UNSIGNED) keeps.
 */
define('WS_APPROVAL_CLOSES_LAST', 4294967295);

/**
 * Are the tables there (2026.4.8, 8.87)?
 *
 * @return bool
 */
function ws_approvals_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = pg_schema_has('ws_approvals') && pg_schema_has('ws_approval_people');
    }

    return $ready;
}

/**
 * @param int $approval_id
 * @return array|null
 */
function ws_approval($approval_id)
{
    if (!ws_approvals_ready()) {
        return null;
    }

    $row = db_item("SELECT * FROM ws_approvals WHERE id = '" . (int) $approval_id . "'");

    return is_array($row) ? $row : null;
}

/**
 * Whether a scheduled action asks in this request (scheduled_ask.php): its
 * record is the action, which no reader is shown as a record. Pure.
 *
 * @param array|null $approval
 * @return bool
 */
function ws_approval_scheduled($approval)
{
    return is_array($approval) && (strpos((string) ($approval['record_type'] ?? ''), 'scheduled') === 0);
}

/**
 * The request a message carries, if any.
 *
 * @param int $message_id
 * @return array|null
 */
function ws_approval_of_message($message_id)
{
    if (!ws_approvals_ready()) {
        return null;
    }

    $ahead = ws_row_ahead('approval', $message_id);

    if ($ahead !== false) {
        return $ahead;
    }

    $row = db_item("SELECT * FROM ws_approvals WHERE message_id = '" . (int) $message_id . "'");

    return is_array($row) ? $row : null;
}

/**
 * The rules, as the form and the card name them.
 *
 * @return array rule => label
 */
function ws_approval_rules()
{
    return array(
        'any' => lang('Any one of them'),
        'all' => lang('All of them'),
    );
}

/**
 * Where a request stands, from its rule and the answers given so far. A
 * refusal settles it whatever the rule; "any" is met by one approval, "all"
 * by everybody's; a deadline that passed with the rule unmet lets it expire.
 * Pure: no database, no clock of its own.
 *
 * @param string   $rule      any | all
 * @param string[] $decisions one per person asked: pending | approved | rejected
 * @param int      $now
 * @param int      $closes_at 0 = no deadline
 * @return string open | approved | rejected | expired
 */
function ws_approval_outcome($rule, $decisions, $now, $closes_at)
{
    $decisions = array_values((array) $decisions);
    $approved = 0;

    foreach ($decisions as $decision) {
        if ($decision === 'rejected') {
            return 'rejected';
        }

        if ($decision === 'approved') {
            $approved++;
        }
    }

    if (($approved > 0) && (($rule !== 'all') || ($approved === count($decisions)))) {
        return 'approved';
    }

    if (((int) $closes_at > 0) && ((int) $now >= (int) $closes_at)) {
        return 'expired';
    }

    return 'open';
}

/**
 * What is wrong with a deadline, '' when nothing: 'past' when it is not at
 * least a minute away, 'far' when the table cannot keep it (a date in the
 * year 9999, or a big number over the API, failed the insert after the
 * request's message was posted). 0 is no deadline. Pure.
 *
 * @param int $closes_at
 * @param int $now
 * @return string '' | past | far
 */
function ws_approval_deadline_problem($closes_at, $now)
{
    $closes_at = (int) $closes_at;

    if ($closes_at === 0) {
        return '';
    }

    if ($closes_at <= (int) $now + 60) {
        return 'past';
    }

    return ($closes_at > WS_APPROVAL_CLOSES_LAST) ? 'far' : '';
}

/**
 * Has an open request's deadline come? It refuses answers, taking back and
 * closing from then on; the clock or the next answer lets it expire. Pure.
 *
 * @param array $approval
 * @param int   $now
 * @return bool
 */
function ws_approval_due($approval, $now)
{
    return ((int) ($approval['closes_at'] ?? 0) > 0) && ((int) $approval['closes_at'] <= (int) $now);
}

/**
 * The people of a channel who may be asked: members of the team who are in
 * the channel and may write in it. A guest of a room is not a member of the
 * channel, so never among them; a disabled account keeps its membership and
 * its rights, so its state is asked apart.
 *
 * @param array $channel
 * @param int[] $user_ids
 * @return int[] the ones that may, in the order given
 */
function ws_approval_eligible($channel, $user_ids)
{
    $out = array();
    $disabled = ws_disabled_ids($user_ids);

    foreach ((array) $user_ids as $user_id) {
        $user_id = (int) $user_id;

        if (($user_id <= 0) || in_array($user_id, $out, true) || in_array($user_id, $disabled, true) || !ws_channel_membership($channel['id'], $user_id)) {
            continue;
        }

        if (ws_can_post_channel(ws_rights_for_id($user_id), $channel)) {
            $out[] = $user_id;
        }
    }

    return $out;
}

/**
 * The people an approval box asking in a channel may name, for its list: the
 * channel's members who could be asked (ws_approval_eligible()), read by
 * somebody who reads the channel; null when they do not.
 *
 * @param array      $viewer
 * @param array|null $channel
 * @return int[]|null
 */
function ws_approval_choices($viewer, $channel)
{
    if (!$channel || !ws_can_read_channel($viewer, $channel)) {
        return null;
    }

    return ws_approval_eligible($channel, array_map('intval', (array) db_values("SELECT user_id FROM ws_channel_members
        WHERE channel_id = '" . (int) $channel['id'] . "' ORDER BY joined_at, user_id")));
}

/**
 * The answers given to one request, per person, in the order they were asked.
 *
 * @param int $approval_id
 * @return array[] user_id, decision, note, decided_at
 */
function ws_approval_people($approval_id)
{
    return (array) db_items("SELECT user_id, decision, note, decided_at FROM ws_approval_people
        WHERE approval_id = '" . (int) $approval_id . "' ORDER BY decided_at = 0, decided_at, user_id");
}

/**
 * Asks people of the channel to approve something. The text is the message;
 * the title, the rule, the deadline and the people are the card's.
 *
 * @param array $viewer
 * @param array $channel
 * @param array $data   title, text, approvers (user ids), agents (agent:<id> |
 *                      model:<id>, only with may_ask_agents true), rule (any | all),
 *                      closes_at (timestamp, 0 = none), may_ask_agents (the panel's
 *                      form, or the API in the person's own session)
 * @param int   $app_id an application asking for its owner (0 = the person)
 * @param bool  $strict false drops the people who may not be asked rather than refusing (a scheduled action)
 * @param bool  $unattended a flow or a scheduled action asks (ws_message_send())
 * @return array ok, error, field, message_id, approval_id, unsent (the names of
 *               the people outside the team no link went to)
 */
function ws_approval_create($viewer, $channel, $data, $app_id = 0, $strict = true, $unattended = false)
{
    $fail = function ($error, $field = '') {
        return array('ok' => false, 'error' => $error, 'field' => $field, 'message_id' => 0, 'approval_id' => 0);
    };

    $checked = ws_approval_input($viewer, $channel, $data, $strict, $app_id);

    if (!$checked['ok']) {
        return $fail($checked['error'], $checked['field']);
    }

    $title = $checked['title'];
    $text = $checked['text'];
    $body = '**' . $title . '**' . (($text !== '') ? "\n\n" . $text : '');

    if (mb_strlen($body) > WS_MESSAGE_MAX) {
        return $fail(lang(array('string' => 'A message can be at most {var:1} characters long.', 'vars' => WS_MESSAGE_MAX)), 'text');
    }

    $sent = ws_message_send($viewer, $channel, $body, array('app_id' => (int) $app_id, 'unattended' => (bool) $unattended));

    if (!$sent['ok']) {
        return $fail($sent['error'], 'text');
    }

    // The record the request is about: the task it was asked from, else the
    // first record tagged in its text, else the first task or plan item.
    $record_type = '';
    $record_id = 0;

    if ((int) ($data['task_id'] ?? 0) > 0) {
        $record_type = 'task';
        $record_id = (int) $data['task_id'];
    } else {
        $record_type = ws_approval_record_of(ws_tokens($text), $record_id);
    }

    // A change of a kind no tag names (ws_step_change_ask()).
    if (($record_type === '') && !empty($data['change'][0]) && ((int) $data['change'][1] > 0)) {
        list($record_type, $record_id) = $data['change'];
    }

    $record = ws_approval_record(array('title' => $title, 'record_type' => $record_type, 'record_id' => $record_id));
    $now = time();

    // A deadline less than a day away was just told to the people asked:
    // the reminder is marked sent so it never goes (the expiry still runs).
    $reminded_at = (((int) $checked['closes_at'] > 0) && ((int) $checked['closes_at'] - $now < WS_APPROVAL_REMIND_BEFORE)) ? $now : 0;

    db("INSERT INTO ws_approvals (message_id, channel_id, title, rule, record_type, record_id, closes_at, reminded_at, created_by, created_at)
        VALUES ('" . (int) $sent['message_id'] . "', '" . (int) $channel['id'] . "', '" . e($title) . "', '" . e($checked['rule']) . "',
            '" . e($record_type) . "', '" . $record_id . "', '" . (int) $checked['closes_at'] . "', '" . $reminded_at . "', '" . (int) $viewer['id'] . "', '" . $now . "')");

    $approval_id = (int) mysqli_insert_id(db::$con);

    if ($approval_id <= 0) {
        return $fail(lang('The message could not be saved.'));
    }

    foreach ($checked['approvers'] as $user_id) {
        db("INSERT IGNORE INTO ws_approval_people (approval_id, user_id) VALUES ('" . $approval_id . "', '" . (int) $user_id . "')");
    }

    // The agents asked are woken at once, the request in their brief
    // (approval_agents.php); the tags below never ask them a second time.
    $asked = array();

    if (!empty($checked['agents'])) {
        $asked = ws_approval_agents_ask($viewer, $channel, ws_approval($approval_id), $checked['agents']);
    }

    // People outside the team get their links by e-mail (approval_guests.php).
    // An application's request keeps them until a person of the staff presses
    // Send on its card.
    $links = array();
    $mails_wait = !empty($checked['guests']) && (((int) $app_id > 0) || $unattended);

    if (!empty($checked['guests'])) {
        $approval = ws_approval($approval_id);

        foreach ($checked['guests'] as $guest) {
            $link = ws_approval_guest_add($viewer, $approval, $guest, $mails_wait);
            $links[] = array('name' => (string) $guest['name'], 'sent' => $link['sent'] || ($mails_wait && $link['ok']));
        }
    }

    ws_message_touch($sent['message_id']);

    foreach ($checked['approvers'] as $user_id) {
        if (($app_id > 0) || ((int) $user_id !== (int) $viewer['id'])) {
            ws_notify($user_id, 'approval_requested', array('channel_id' => (int) $channel['id'], 'message_id' => (int) $sent['message_id'], 'actor_id' => (int) $viewer['id']));
        }
    }

    // The person the application acts for reads that e-mails wait for Send;
    // asked to approve as well, they read it in that line.
    if ($mails_wait && !in_array((int) $viewer['id'], array_map('intval', $checked['approvers']), true)) {
        ws_notify((int) $viewer['id'], 'approval_requested', array('channel_id' => (int) $channel['id'], 'message_id' => (int) $sent['message_id'], 'actor_id' => (int) $viewer['id']));
    }

    // Announced for public channels only, the way their messages are.
    if (((string) $channel['kind'] === 'public') && function_exists('pg_announce')) {
        pg_announce('workspace.approval.requested', array(
            'id'          => $approval_id,
            'message_id'  => (int) $sent['message_id'],
            'channel_id'  => (int) $channel['id'],
            'channel'     => (string) $channel['name'],
            'title'       => $title,
            'rule'        => $checked['rule'],
            'approvers'   => $checked['approvers'],
            'agents'      => $checked['agents'],
            'guests'      => array_map(function ($guest) {
                return array('name' => (string) $guest['name']);
            }, $checked['guests']),
            'closes_at'   => (int) $checked['closes_at'],
            'record_type' => $record['record_type'],
            'record_id'   => $record['record_id'],
            'created_by'  => (int) $viewer['id'],
            'app_id'      => (int) $app_id,
        ));
    }

    // A tag in its title or text asks as in a message, once the approval
    // it shows is written; an agent asked to approve is not asked again.
    ws_message_ask_noted($viewer, $channel, $sent['message_id'], $body, ws_message_by_app($app_id), $asked);

    return array('ok' => true, 'error' => '', 'field' => '', 'message_id' => (int) $sent['message_id'], 'approval_id' => $approval_id,
        'unsent' => empty($links) ? array() : ws_approval_guests_unsent($links));
}

/**
 * Checks a request as the form, the API or a scheduled action sends it,
 * before anything is written: a dry run meets the same refusals.
 *
 * @param array $viewer
 * @param array $channel
 * @param array $data
 * @param bool  $strict
 * @param int   $app_id an application asking (0 = the person)
 * @return array ok, error, field, title, text, approvers, agents, guests, rule, closes_at
 */
function ws_approval_input($viewer, $channel, $data, $strict = true, $app_id = 0)
{
    $fail = function ($error, $field = '') {
        return array('ok' => false, 'error' => $error, 'field' => $field);
    };

    if (!ws_approvals_ready()) {
        return $fail(lang('The workspace is not installed yet: the database has to be updated first.'));
    }

    if (!ws_can_post_channel($viewer, $channel)) {
        return $fail(lang('You cannot post in that channel.'));
    }

    // The title is said in the decision as it is: no tags, no new lines.
    $title = mb_substr(trim(preg_replace('/\s+/u', ' ', str_replace(array('<', '>', '*'), '', (string) ($data['title'] ?? '')))), 0, 255);

    if ($title === '') {
        return $fail(lang('An approval request needs a title.'), 'title');
    }

    $text = ws_tokens_normalise(trim(str_replace("\r\n", "\n", (string) ($data['text'] ?? ''))));
    $given = array_values(array_unique(array_filter(array_map('intval', (array) ($data['approvers'] ?? array())))));

    // People outside the team, asked by e-mail (approval_guests.php): staff
    // only; with them, the people of the channel may be left out.
    $guests = array();

    if (!empty($data['guests']) && function_exists('ws_approval_guests_clean')) {
        $cleaned = ws_approval_guests_clean((array) $data['guests']);
        $problems = array(
            'name'  => lang('Write the name of every customer asked.'),
            'email' => lang('Write a valid e-mail address for every customer asked.'),
            'twice' => lang('The same e-mail address is written twice.'),
            'many'  => lang(array('string' => 'At most {var:1} customers can be asked to approve.', 'vars' => WS_APPROVAL_MAX_GUESTS)),
        );

        if ($cleaned['problem'] !== '') {
            return $fail($problems[$cleaned['problem']], 'guests');
        }

        $guests = $cleaned['guests'];

        if (!empty($guests) && !ws_approval_can_ask_guests($viewer)) {
            return $fail(lang('Only staff can ask people outside the team to approve.'), 'guests');
        }
    }

    // The channel's agents, only on a request a person makes by hand
    // (approval_agents.php): a flow's, a scheduled action's and an
    // application's ask people only.
    $agents = function_exists('ws_approval_agents_clean') ? ws_approval_agents_clean($data['agents'] ?? array()) : array();

    if (!empty($agents)) {
        if (!ws_approval_agents_allowed(($data['may_ask_agents'] ?? false) === true, $app_id)) {
            return $fail(lang('Only a request a person makes by hand can ask agents to approve.'), 'agents');
        }

        if (!ws_approval_agents_ready()) {
            return $fail(lang('The workspace is not installed yet: the database has to be updated first.'), 'agents');
        }

        $allowed = array_column(ws_approval_agent_options($channel), 'value');

        if (count(array_intersect($agents, $allowed)) !== count($agents)) {
            return $fail(lang('Only the channel\'s active agents can be asked to approve.'), 'agents');
        }

        if (count($agents) > WS_APPROVAL_MAX_PEOPLE) {
            return $fail(lang(array('string' => 'At most {var:1} agents can be asked to approve.', 'vars' => WS_APPROVAL_MAX_PEOPLE)), 'agents');
        }

        // Pinegrap AI and Claude are asked under the asker's own limit: a
        // full one is said here, before an approval waits for an assistant
        // that was never asked.
        foreach ($agents as $value) {
            $limit = ws_approval_agent_limit_problem($viewer, $value);

            if ($limit !== '') {
                return $fail($limit, 'agents');
            }
        }
    }

    if (empty($given) && empty($guests) && empty($agents)) {
        return $fail(lang('Choose who is to approve it.'), 'approvers');
    }

    $approvers = empty($given) ? array() : ws_approval_eligible($channel, $given);

    if ($strict && (count($approvers) !== count($given))) {
        return $fail(lang('Only people in the channel who may write in it can be asked to approve.'), 'approvers');
    }

    if (empty($approvers) && empty($guests) && empty($agents)) {
        return $fail(lang('Choose who is to approve it.'), 'approvers');
    }

    if (count($approvers) > WS_APPROVAL_MAX_PEOPLE) {
        return $fail(lang(array('string' => 'At most {var:1} people can be asked to approve.', 'vars' => WS_APPROVAL_MAX_PEOPLE)), 'approvers');
    }

    $rule = ((string) ($data['rule'] ?? 'any') === 'all') ? 'all' : 'any';
    $closes_at = max(0, (int) ($data['closes_at'] ?? 0));
    $deadline = ws_approval_deadline_problem($closes_at, time());

    if ($deadline === 'past') {
        return $fail(lang('The deadline has to be later than now.'), 'closes_at');
    }

    if ($deadline === 'far') {
        return $fail(lang('The deadline is too far away.'), 'closes_at');
    }

    return array('ok' => true, 'error' => '', 'field' => '', 'title' => $title, 'text' => $text, 'approvers' => $approvers, 'agents' => $agents, 'guests' => $guests, 'rule' => $rule, 'closes_at' => $closes_at);
}

/**
 * Rows with a stored text that may hold the title of a request to approve a
 * change, that text as this reader is given it (ws_app_texts_as_read()).
 * Taken before the text is cut short.
 *
 * @param array   $viewer
 * @param array[] $rows
 * @param string  $field
 * @return array[]
 */
function ws_titles_as_read($viewer, $rows, $field = 'title')
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/app_titles.php');

    // The message a text stands in: its request is known by it. A request's
    // own row names its message, a message's row is one.
    $places = array_map(function ($row) use ($field) {
        return array((int) ($row[($field === 'title') ? 'message_id' : 'id'] ?? 0), (int) ($row['channel_id'] ?? 0));
    }, in_array($field, array('title', 'body'), true) ? (array) $rows : array());

    foreach (ws_app_texts_as_read(array_filter(array_map(function ($row) use ($field) {
        return $row[$field] ?? null;
    }, (array) $rows), 'is_string'), $viewer['record_scopes'] ?? null, $viewer, $places) as $key => $text) {
        $rows[$key][$field] = $text;
    }

    return $rows;
}

/**
 * The record a request tells of. One that asks for a change keeps the
 * record of a kind no tag names too, for who may read its title
 * (title_readers.php): that one is told to nobody.
 *
 * @param array $row ws_approvals row
 * @return array record_type ('' for none), record_id
 */
function ws_approval_record($row)
{
    $type = (string) $row['record_type'];

    if (($type !== '') && ($type !== 'task') && ($type !== 'plan')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/app_titles.php');

        if (!in_array($type, ws_record_type_keys(), true) || ((ws_app_title_place((string) $row['title'])[0] ?? -1) === 0
            && ((string) (ws_change_types()[$type]['tag'] ?? 'none') === ''))) {
            $type = '';
        }
    }

    return array('record_type' => $type, 'record_id' => ($type !== '') ? (int) $row['record_id'] : 0);
}

/**
 * A request's row as its card is made from: with the record it tells of; one
 * a scheduled action asks in keeps the action (ws_approval_scheduled()).
 *
 * @param array $row ws_approvals row
 * @return array
 */
function ws_approval_shown_row($row)
{
    return (ws_approval_scheduled($row) ? array() : ws_approval_record($row)) + $row;
}

/**
 * The record a request is about, from the tags of its text: the first
 * record of the site; without one, the first task or plan item. Pure.
 *
 * @param array $tokens ws_tokens() output
 * @param int   $id     set to the record's id
 * @return string the record's type, '' for none
 */
function ws_approval_record_of($tokens, &$id)
{
    $id = 0;
    $workspace = null;

    foreach ((array) $tokens as $token) {
        if (($token['sigil'] ?? '') !== '#') {
            continue;
        }

        if (in_array($token['type'], ws_record_type_keys(), true)) {
            $id = (int) $token['id'];

            return (string) $token['type'];
        }

        if (($workspace === null) && in_array($token['type'], array('task', 'plan'), true)) {
            $workspace = $token;
        }
    }

    if ($workspace !== null) {
        $id = (int) $workspace['id'];

        return (string) $workspace['type'];
    }

    return '';
}

/**
 * The requests a set of messages carries, as this reader sees them.
 *
 * @param int[] $message_ids
 * @param array $viewer
 * @return array message id => card
 */
function ws_approvals_map($message_ids, $viewer)
{
    $message_ids = array_values(array_filter(array_map('intval', (array) $message_ids)));

    if (empty($message_ids) || !ws_approvals_ready()) {
        return array();
    }

    $rows = ws_titles_as_read($viewer, array_map(function ($row) {
        return ws_approval_shown_row($row);
    }, (array) db_items("SELECT * FROM ws_approvals WHERE message_id IN (" . implode(',', $message_ids) . ")")));

    if (empty($rows)) {
        return array();
    }

    $ids = array();
    $user_ids = array();
    $tokens = array();

    foreach ($rows as $row) {
        $ids[] = (int) $row['id'];
        $user_ids[] = (int) $row['created_by'];

        if (($row['record_type'] !== '') && !ws_approval_scheduled($row)) {
            $tokens[] = array('sigil' => '#', 'type' => (string) $row['record_type'], 'id' => (int) $row['record_id']);
        }
    }

    $answers = array();

    foreach ((array) db_items("SELECT * FROM ws_approval_people WHERE approval_id IN (" . implode(',', $ids) . ")
        ORDER BY decided_at = 0, decided_at, user_id") as $row) {
        $answers[(int) $row['approval_id']][] = $row;
        $user_ids[] = (int) $row['user_id'];
    }

    // The people outside the team, after the team (approval_guests.php).
    $outsiders = array();

    if (function_exists('ws_approval_guests_ready') && ws_approval_guests_ready()) {
        foreach ((array) db_items("SELECT * FROM ws_approval_guests WHERE approval_id IN (" . implode(',', $ids) . ") ORDER BY id") as $row) {
            $outsiders[(int) $row['approval_id']][] = $row;
        }
    }

    // The messages of the requests with an e-mail never sent, in one read.
    $unsent_messages = array();

    foreach ($rows as $row) {
        if (in_array(0, array_map('intval', array_column($outsiders[(int) $row['id']] ?? array(), 'sent_at')), true)) {
            $unsent_messages[] = (int) $row['message_id'];
        }
    }

    if ($unsent_messages) {
        $unsent_messages = array_column((array) db_items("SELECT * FROM ws_messages WHERE id IN (" . implode(',', $unsent_messages) . ")"), null, 'id');
    }

    $agent_entries = function_exists('ws_approval_agents_card') ? ws_approval_agents_card($ids) : array();
    $people = ws_people($user_ids);
    $refs = empty($tokens) ? array() : ws_refs_resolve($viewer, $tokens);
    // What Approve asks for, of the open requests a flow's box waits on.
    $waited = array();
    $asked = ws_approval_answers_asked(array_map(function ($row) {
        return ((int) $row['closed_at'] === 0) ? (int) $row['id'] : 0;
    }, $rows), $waited);
    $channels = ws_channels_by_ids(array_column($rows, 'channel_id'));
    $guest = ((int) ($viewer['guest_id'] ?? 0) > 0);
    $staff = !$guest && !empty($viewer['member']) && ((int) ($viewer['role'] ?? 3) <= 2);
    $rules = ws_approval_rules();
    $out = array();

    foreach ($rows as $row) {
        $approval_id = (int) $row['id'];
        $open = ((int) $row['closed_at'] === 0);
        // Its deadline came and the clock has not settled it yet: no answer,
        // Take back or Close is offered, as none would be taken.
        $answerable = $open && !ws_approval_due($row, time());
        $channel = $channels[(int) $row['channel_id']] ?? null;
        $can_post = !$guest && $channel && ws_can_post_channel($viewer, $channel)
            && !ws_message_in_past(array('id' => (int) $row['message_id'], 'channel_id' => (int) $row['channel_id']));
        $list = array();
        $counts = array('pending' => 0, 'approved' => 0, 'rejected' => 0);
        $mine = '';

        foreach ($answers[$approval_id] ?? array() as $answer) {
            $user_id = (int) $answer['user_id'];
            $person = $people[$user_id] ?? array();
            $decision = (string) $answer['decision'];
            $counts[$decision] = ($counts[$decision] ?? 0) + 1;

            if (!$guest && ($user_id === (int) $viewer['id'])) {
                $mine = $decision;
            }

            $list[] = array(
                'id'       => $user_id,
                'name'     => (string) ($person['name'] ?? ws_person_name($user_id)),
                'avatar'   => (string) ($person['avatar'] ?? ''),
                'avatar_kind' => (string) ($person['avatar_kind'] ?? ''),
                'decision' => $decision,
                'note'     => (string) $answer['note'],
                'time'     => ((int) $answer['decided_at'] > 0) ? ws_time_label($answer['decided_at']) : '',
            );
        }

        // Whether an e-mail that has not gone waits for Send or never goes.
        $message = $unsent_messages[(int) $row['message_id']] ?? null;
        $ended = !$message || ws_approval_guests_ended($row, $message);
        $waiting = $message ? ws_approval_guests_waiting($outsiders[$approval_id], $ended) : array();

        // Their address and where an answer came from are for staff alone.
        foreach ($outsiders[$approval_id] ?? array() as $answer) {
            $decision = (string) $answer['decision'];
            $counts[$decision] = ($counts[$decision] ?? 0) + 1;
            $audit = '';
            $mail = ws_approval_guest_mail_state($answer, $ended);

            if ($staff && ($mail === 'sent')) {
                $audit = ($decision === 'pending')
                    ? lang(array('string' => 'link sent {var:1}, valid until {var:2}', 'vars' => array(ws_time_label($answer['sent_at']), pg_short_time_text((int) $answer['expires_at']))))
                    : lang(array('string' => 'answered through the link {var:1}… from {var:2}', 'vars' => array((string) $answer['decided_hint'], (string) $answer['decided_ip'])));
            }

            $list[] = array(
                'id'          => 0,
                'guest'       => true,
                'guest_id'    => (int) $answer['id'],
                'name'        => (string) $answer['name'],
                'avatar'      => function_exists('pg_initials_avatar_url') ? pg_initials_avatar_url(pg_initials((string) $answer['name'], ''), 'contact', 'approval-guest' . (int) $answer['id']) : '',
                'avatar_kind' => 'contact',
                'initials'    => function_exists('pg_initials') ? pg_initials((string) $answer['name'], '') : '?',
                'tone'        => function_exists('pg_avatar_tone') ? pg_avatar_tone('', 'approval-guest' . (int) $answer['id']) : 0,
                'email'       => $staff ? pg_privacy_shown_address($answer['email'], 'words') : '',
                'audit'       => $audit,
                // sent | waiting (for Send) | failed | not_sent
                'mail'        => $mail,
                'decision'    => $decision,
                'note'        => (string) $answer['note'],
                'time'        => ((int) $answer['decided_at'] > 0) ? ws_time_label($answer['decided_at']) : '',
                'can_resend'  => $answerable && $can_post && ($decision === 'pending') && ((int) $answer['sent_at'] > 0) && ws_approval_can_ask_guests($viewer),
            );
        }

        // The agents asked, after the people (approval_agents.php).
        foreach ($agent_entries[$approval_id] ?? array() as $entry) {
            $counts[$entry['decision']] = ($counts[$entry['decision']] ?? 0) + 1;
            $list[] = $entry;
        }

        $record = null;
        $key = $row['record_type'] . ':' . (int) $row['record_id'];

        if (($row['record_type'] !== '') && isset($refs[$key]) && $refs[$key]['known']) {
            $record = array(
                'type'  => (string) $row['record_type'],
                'id'    => (int) $row['record_id'],
                'label' => (string) $refs[$key]['label'],
                'icon'  => (string) $refs[$key]['icon'],
                'meta'  => (string) $refs[$key]['meta'],
            );
        }

        $asker = $people[(int) $row['created_by']] ?? null;

        $out[(int) $row['message_id']] = array(
            'id'          => $approval_id,
            'title'       => (string) $row['title'],
            'rule'        => (string) $row['rule'],
            'rule_label'  => (string) ($rules[$row['rule']] ?? ''),
            'outcome'     => (string) $row['outcome'],
            'open'        => $open,
            'closes'      => ((int) $row['closes_at'] > 0) ? pg_short_time_text((int) $row['closes_at']) : '',
            'closed_on'   => $open ? '' : ws_time_label($row['closed_at']),
            'closed_by'   => ((int) $row['closed_by'] > 0) ? ws_person_name($row['closed_by']) : '',
            'asker'       => $asker ? array('id' => (int) $asker['id'], 'name' => (string) $asker['name'], 'avatar' => (string) $asker['avatar']) : null,
            'record'      => $record,
            'people'      => $list,
            'counts'      => $counts,
            // The e-mails to people outside the team that wait for Send.
            'mails'       => ($waiting && !$guest)
                ? ws_approval_guests_mails($row, $waiting, $message, $staff, $can_post && ws_approval_can_ask_guests($viewer)) : null,
            'mine'        => $mine,
            'can_decide'  => $answerable && $can_post && ($mine === 'pending'),
            'can_withdraw' => $answerable && !$guest && ((int) $row['created_by'] === (int) $viewer['id']) && ($channel !== null) && ws_can_read_channel($viewer, $channel),
            'can_close'   => $answerable && !$guest && ((int) $row['created_by'] !== (int) $viewer['id']) && ((int) ($viewer['role'] ?? 3) < 3)
                && ($channel !== null) && ws_can_read_channel($viewer, $channel),
            'result_id'   => (int) $row['result_message_id'],
            'answer'      => (string) ($asked[$approval_id]['answer'] ?? 'none'),
            'answer_label' => (string) ($asked[$approval_id]['label'] ?? ''),
            // The change of their own flow or scheduled action, whole: for its owner alone.
            'change'      => ($open && !$guest && (isset($waited[$approval_id]) || ws_approval_scheduled($row)) && function_exists('ws_step_change_asked_whole')) ? ws_step_change_asked_whole($viewer, $row) : '',
        );
    }

    return $out;
}

/**
 * The number an answer holds, read as the workspace calculator reads a
 * figure or a formula (ws_calc_number(), else ws_calc_evaluate(): "27",
 * "27,5", "25 + 2"); a cell or a word is no number. Pure but for the site's
 * language.
 *
 * @param string $text
 * @return string the number with up to six decimals, '' when unreadable
 */
function ws_approval_answer_number($text)
{
    $text = trim((string) $text);

    if (($text === '') || !function_exists('ws_calc_number')) {
        return '';
    }

    $number = ws_calc_number($text);

    if ($number === null) {
        $result = ws_calc_evaluate($text, function () {
            return 'ref';
        });
        $number = (!empty($result['ok']) && is_numeric($result['value'])) ? (float) $result['value'] : null;
    }

    if (($number === null) || !is_finite((float) $number)) {
        return '';
    }

    $out = rtrim(rtrim(sprintf('%.6F', round((float) $number, 6)), '0'), '.');

    return (($out === '-0') || ($out === '')) ? '0' : $out;
}

/**
 * Why an answer may not be given as it is, '' when it may: a request that
 * asks for an answer (an approval box's `answer`, text or number) needs it
 * with an approval, a number one readable (ws_approval_answer_number()). A
 * refusal's note stays free. Pure.
 *
 * @param string $mode     none | text | number
 * @param string $decision approve | reject
 * @param string $note
 * @return string
 */
function ws_approval_answer_problem($mode, $decision, $note)
{
    if (($decision !== 'approve') || !in_array($mode, array('text', 'number'), true)) {
        return '';
    }

    $note = trim((string) $note);

    if ($note === '') {
        return lang('Write your answer to approve.');
    }

    if (($mode === 'number') && (ws_approval_answer_number($note) === '')) {
        return lang('The answer has to be a number.');
    }

    return '';
}

/**
 * The answer an approval box keeps: the one of whoever answered last
 * (with rule all, the answer that settled it), as text and as a number,
 * and who gave it. Pure.
 *
 * @param array[] $people ws_approval_people() rows
 * @return array answer, answer_number, decided_by (null when nobody answered)
 */
function ws_approval_answer_values($people)
{
    $last = null;

    foreach ((array) $people as $row) {
        if (((string) ($row['decision'] ?? 'pending') !== 'pending')
            && (($last === null) || ((int) $row['decided_at'] >= (int) $last['decided_at']))) {
            $last = $row;
        }
    }

    if ($last === null) {
        return array('answer' => null, 'answer_number' => null, 'decided_by' => null);
    }

    $number = ws_approval_answer_number($last['note'] ?? '');

    return array(
        'answer'        => (string) ($last['note'] ?? ''),
        'answer_number' => ($number === '') ? null : $number,
        'decided_by'    => ((int) $last['user_id'] > 0) ? (int) $last['user_id'] : null,
    );
}

/**
 * The boxes of flows waiting on these requests, the oldest first, each with
 * the version its run follows. What a list read ahead answers for its own.
 *
 * @param int[] $approval_ids
 * @return array approval id => rows (run_id, node_id, pass, version_id)
 */
function ws_approval_waits($approval_ids)
{
    $out = array();
    $keys = array();

    foreach ((array) $approval_ids as $approval_id) {
        $ahead = ws_row_ahead('approval_waits', $approval_id);

        if ($ahead !== false) {
            $out[(int) $approval_id] = $ahead;
        } elseif ((int) $approval_id > 0) {
            $keys[] = "'" . e('approval:' . (int) $approval_id) . "'";
        }
    }

    if ($keys && defined('WS_FLOW_APPROVAL_WAIT')) {
        foreach ((array) db_items("SELECT s.run_id, s.node_id, s.pass, s.wait_key, r.version_id FROM ws_flow_run_steps s
            LEFT JOIN ws_flow_runs r ON r.id = s.run_id
            WHERE s.status = 'waiting' AND s.wait_event = '" . e(WS_FLOW_APPROVAL_WAIT) . "' AND s.wait_key IN (" . implode(', ', array_unique($keys)) . ")
            ORDER BY s.id") as $row) {
            $out[(int) substr((string) $row['wait_key'], 9)][] = $row;
        }
    }

    return array_filter($out);
}

/**
 * What a request asks with an approval, from the approval box of a flow
 * waiting on it (its `answer` and `answer_label`); a request asked by a
 * person, a scheduled action or another box asks for none.
 *
 * @param int[] $approval_ids
 * @param array $waited       filled with approval id => true, those any box
 *                            of a flow waits on
 * @return array approval id => array(answer, label), only the ones that ask
 */
function ws_approval_answers_asked($approval_ids, &$waited = array())
{
    $waited = array();

    if (!function_exists('ws_flow_run_graph')) {
        return array();
    }

    $out = array();

    foreach (ws_approval_waits($approval_ids) as $approval_id => $rows) {
        $waited[$approval_id] = true;

        foreach ($rows as $row) {
            $node = ws_flow_graph_node(ws_flow_run_graph($row), $row['node_id']);

            if (!$node || ((string) $node['kind'] !== 'approval')) {
                continue;
            }

            $config = ws_step_config_normalize('approval', (array) ($node['config'] ?? array()));

            if ($config['answer'] !== 'none') {
                $out[$approval_id] = array('answer' => $config['answer'], 'label' => $config['answer_label']);
            }
        }
    }

    return $out;
}

/**
 * Whether the person may give this answer: the checks of
 * ws_approval_decide(), made on their own and writing nothing, so that the
 * API's dry run meets the same refusals. A request whose time ran out is
 * refused with expired set; settling it is the caller's to do.
 *
 * @param array       $viewer
 * @param array       $approval
 * @param string      $decision approve | reject
 * @param string|null $note     the answer or the refusal's note; null skips
 *                              the answer's check (ws_approval_answer_problem())
 * @return array ok, error, expired, outcome (what the request would be after
 *               the answer: open, approved or rejected)
 */
function ws_approval_decide_check($viewer, $approval, $decision, $note = null)
{
    if (!in_array($decision, array('approve', 'reject'), true)) {
        return array('ok' => false, 'error' => lang('Invalid request.'), 'expired' => false);
    }

    if ((int) $approval['closed_at'] > 0) {
        return array('ok' => false, 'error' => ws_approval_closed_error($approval, $viewer), 'expired' => false);
    }

    if (ws_approval_due($approval, time())) {
        return array('ok' => false, 'error' => ws_approval_closed_error($approval, $viewer), 'expired' => true);
    }

    $answers = ws_row_ahead('approval_answers', $approval['id']);

    if ($answers !== false) {
        $answer = ws_approval_answers_keyed($answers)['user:' . (int) $viewer['id']] ?? null;
        $answer = ($answer !== null) ? array('decision' => $answer) : null;
    } else {
        $answer = db_item("SELECT decision FROM ws_approval_people
            WHERE approval_id = '" . (int) $approval['id'] . "' AND user_id = '" . (int) $viewer['id'] . "'");
    }

    if (!is_array($answer)) {
        return array('ok' => false, 'error' => lang('You were not asked to approve this.'), 'expired' => false);
    }

    if ((string) $answer['decision'] !== 'pending') {
        return array('ok' => false, 'error' => lang('You have already answered.'), 'expired' => false);
    }

    $message = ws_message($approval['message_id']);

    if (!$message || ((int) $message['deleted_at'] > 0)) {
        return array('ok' => false, 'error' => lang('That approval request could not be found.'), 'expired' => false);
    }

    // An earlier version of a conversation is kept as it was (eras.php);
    // checked here so the panel, the external API and its dry run agree.
    if (function_exists('ws_message_in_past') && ws_message_in_past($message)) {
        return array('ok' => false, 'error' => lang('This message is in an earlier version of the conversation, which is kept as it was.'), 'expired' => false);
    }

    if (!ws_can_post_channel($viewer, ws_channel($approval['channel_id']))) {
        return array('ok' => false, 'error' => lang('You cannot post in that channel.'), 'expired' => false);
    }

    // An approval box that asks for an answer gets it with the approval.
    if (($note !== null) && ($decision === 'approve')) {
        $asked = ws_approval_answers_asked(array((int) $approval['id']));
        $problem = ws_approval_answer_problem($asked[(int) $approval['id']]['answer'] ?? 'none', $decision, mb_substr((string) $note, 0, 255));

        if ($problem !== '') {
            return array('ok' => false, 'error' => $problem, 'expired' => false);
        }
    }

    // The answers as they would stand, the way ws_approval_evaluate() reads
    // them after the answer is written.
    $decisions = ws_approval_decisions($approval['id']);
    $decisions['user:' . (int) $viewer['id']] = ($decision === 'approve') ? 'approved' : 'rejected';

    return array('ok' => true, 'error' => '', 'expired' => false,
        'outcome' => ws_approval_outcome($approval['rule'], array_values($decisions), time(), (int) $approval['closes_at']));
}

/**
 * One person's answer: approve or refuse, with a note. Only the people
 * asked, each once, while the request is open and they may write in its
 * channel.
 *
 * @param array  $viewer
 * @param array  $approval
 * @param string $decision approve | reject
 * @param string $note
 * @return array ok, error
 */
function ws_approval_decide($viewer, $approval, $decision, $note = '')
{
    $checked = ws_approval_decide_check($viewer, $approval, $decision, (string) $note);

    if (!$checked['ok']) {
        // Its time ran out before the answer came: it expires now.
        if ($checked['expired']) {
            ws_approval_evaluate($approval);
        }

        return array('ok' => false, 'error' => $checked['error']);
    }

    $note = mb_substr(trim(preg_replace('/\s+/u', ' ', (string) $note)), 0, 255);

    // Pending first, so an answer sent twice counts once.
    db("UPDATE ws_approval_people SET decision = '" . (($decision === 'approve') ? 'approved' : 'rejected') . "',
            note = '" . e($note) . "', decided_at = '" . time() . "'
        WHERE approval_id = '" . (int) $approval['id'] . "' AND user_id = '" . (int) $viewer['id'] . "' AND decision = 'pending'");

    if (mysqli_affected_rows(db::$con) < 1) {
        return array('ok' => false, 'error' => lang('You have already answered.'));
    }

    // Answered: their own line asks no more, while the others are waited for.
    // The person whose application asks people outside the team keeps it until
    // the e-mails are sent.
    if (function_exists('ws_inbox_settled') && !(((int) $approval['created_by'] === (int) $viewer['id'])
        && array_filter(array_column(ws_approval_answers((int) $approval['id']), 'mail_waits')))) {
        ws_inbox_settled(array('approval_requested', 'approval_reminder'), 'message_id', (int) $approval['message_id'], array((int) $viewer['id']));
    }

    ws_message_touch($approval['message_id']);
    ws_approval_evaluate($approval, (int) $viewer['id']);

    return array('ok' => true, 'error' => '');
}

/**
 * Every answer to one request, keyed by who gave it: user:<id> for the
 * team, guest:<id> for somebody outside it, agent:<value> for an agent
 * (approval_agents.php). The rule counts them alike.
 *
 * @param int $approval_id
 * @return array key => pending | approved | rejected
 */
function ws_approval_decisions($approval_id)
{
    $ahead = ws_row_ahead('approval_answers', $approval_id);

    if ($ahead !== false) {
        return ws_approval_answers_keyed($ahead);
    }

    $out = array();

    foreach (ws_approval_people($approval_id) as $row) {
        $out['user:' . (int) $row['user_id']] = (string) $row['decision'];
    }

    foreach (function_exists('ws_approval_guests_of') ? ws_approval_guests_of($approval_id) : array() as $row) {
        $out['guest:' . (int) $row['id']] = (string) $row['decision'];
    }

    foreach (function_exists('ws_approval_agents_of') ? ws_approval_agents_of($approval_id) : array() as $row) {
        $out['agent:' . (string) $row['agent']] = (string) $row['decision'];
    }

    return $out;
}

/**
 * Whose answer settled a request. Two answers given at the same moment are
 * both read by whichever request comes to settle it first, so the person
 * settling may be one who approved what the other rejected: the outcome is
 * then the other's, never theirs. Pure.
 *
 * @param string $outcome   open | approved | rejected | expired
 * @param array  $decisions ws_approval_decisions()
 * @param int    $actor_id  whoever's answer is being written (0 = the clock,
 *                          a guest or an agent)
 * @return int a person, 0 when somebody from outside or an agent settled it
 */
function ws_approval_settled_by($outcome, $decisions, $actor_id)
{
    $actor_id = (int) $actor_id;

    if (!in_array($outcome, array('approved', 'rejected'), true) || ($actor_id <= 0)
        || (($decisions['user:' . $actor_id] ?? '') === $outcome)) {
        return $actor_id;
    }

    foreach ($decisions as $who => $decision) {
        if (((string) $decision === $outcome) && (strpos((string) $who, 'user:') === 0)) {
            return (int) substr((string) $who, 5);
        }
    }

    return 0;
}

/**
 * Settles a request whose rule is met or whose deadline passed; leaves an
 * open one as it is.
 *
 * @param array $approval
 * @param int   $actor_id whoever's answer settled it (0 = the clock)
 * @return string the outcome now
 */
function ws_approval_evaluate($approval, $actor_id = 0)
{
    $decisions = ws_approval_decisions($approval['id']);
    $outcome = ws_approval_outcome($approval['rule'], array_values($decisions), time(), (int) $approval['closes_at']);

    if ($outcome !== 'open') {
        ws_approval_settle($approval, $outcome, ws_approval_settled_by($outcome, $decisions, $actor_id));
    }

    return $outcome;
}

/**
 * Whether the person may take a request back or close it: the checks of
 * ws_approval_close(), with nothing written, so the external API's dry run
 * meets the same refusals.
 *
 * @param array $viewer
 * @param array $approval
 * A request whose deadline came is refused as closed with expired set:
 * it expires, it is not taken back (a flow waiting on it leaves on expired).
 *
 * @param array $viewer
 * @param array $approval
 * @return array ok, error, refusal ('' | closed | missing | forbidden), expired
 */
function ws_approval_close_check($viewer, $approval)
{
    if ((int) $approval['closed_at'] > 0) {
        return array('ok' => false, 'error' => ws_approval_closed_error($approval, $viewer), 'refusal' => 'closed', 'expired' => false);
    }

    $channel = ws_channel($approval['channel_id']);

    if (!$channel || !ws_can_read_channel($viewer, $channel)) {
        return array('ok' => false, 'error' => lang('That approval request could not be found.'), 'refusal' => 'missing', 'expired' => false);
    }

    if (((int) $approval['created_by'] !== (int) $viewer['id']) && ((int) $viewer['role'] >= 3)) {
        return array('ok' => false, 'error' => lang('Only the person who asked, or staff, can close the approval request.'), 'refusal' => 'forbidden', 'expired' => false);
    }

    if (ws_approval_due($approval, time())) {
        return array('ok' => false, 'error' => ws_approval_closed_error($approval, $viewer), 'refusal' => 'closed', 'expired' => true);
    }

    return array('ok' => true, 'error' => '', 'refusal' => '', 'expired' => false);
}

/**
 * The person who asked takes the request back; staff close it. Either way
 * nothing was decided, and the channel is told so in a line of the system's.
 *
 * @param array $viewer
 * @param array $approval
 * @return array ok, error
 */
function ws_approval_close($viewer, $approval)
{
    $checked = ws_approval_close_check($viewer, $approval);

    if (!$checked['ok']) {
        // Its time ran out before it was taken back: it expires now.
        if ($checked['expired']) {
            ws_approval_evaluate($approval);
        }

        return array('ok' => false, 'error' => $checked['error']);
    }

    ws_approval_settle($approval, 'withdrawn', (int) $viewer['id']);

    return array('ok' => true, 'error' => '');
}

/**
 * A request message deleted for everyone closes its request without a
 * decision, as Take back or Close does: with the message gone nobody can
 * answer it, so it would wait for ever (a flow box with no deadline among
 * them) or expire under a deleted message.
 *
 * @param int $message_id
 * @param int $actor_id whoever deleted it
 */
function ws_approval_message_deleted($message_id, $actor_id)
{
    $approval = ws_approval_of_message($message_id);

    if ($approval && ((int) $approval['closed_at'] === 0)) {
        ws_approval_settle($approval, 'withdrawn', (int) $actor_id);
    }
}

/**
 * Closes a request with its outcome and writes the result into the channel:
 * a locked decision for an approval, a refusal or an expiry; a line of the
 * system's for a request taken back or closed. The people concerned are
 * told.
 *
 * @param array  $approval
 * @param string $outcome  approved | rejected | expired | withdrawn
 * @param int    $actor_id
 * @return int the result message, 0 when another request settled it first
 */
function ws_approval_settle($approval, $outcome, $actor_id = 0)
{
    $now = time();

    // Closed first, so two answers arriving together do not both write a result.
    db("UPDATE ws_approvals SET closed_at = '" . $now . "', closed_by = '" . (int) $actor_id . "', outcome = '" . e($outcome) . "'
        WHERE id = '" . (int) $approval['id'] . "' AND closed_at = 0");

    if (mysqli_affected_rows(db::$con) < 1) {
        return 0;
    }

    // The agents still to answer are asked no more, whatever the outcome.
    if (function_exists('ws_approval_agent_requests_close')) {
        ws_approval_agent_requests_close($approval);
    }

    $channel = ws_channel($approval['channel_id']);
    $answers = ws_approval_people($approval['id']);
    $outsiders = function_exists('ws_approval_guests_of') ? ws_approval_guests_of($approval['id']) : array();
    $agents = function_exists('ws_approval_agents_of') ? ws_approval_agents_of($approval['id']) : array();
    $people = ws_people(array_map(function ($row) { return (int) $row['user_id']; }, $answers));

    // Everybody asked, the team first, as the sentence names them: a person
    // of the team by name, somebody from outside by the name staff gave them.
    $name = function ($row) use ($people) {
        if (isset($row['approval_guest'])) {
            return lang(array('string' => (ws_approval_guest_mail_state($row, true) === 'not_sent') ? '{var:1} (customer, not sent)' : '{var:1} (customer)', 'vars' => (string) $row['name']));
        }

        if (isset($row['approval_agent'])) {
            return ws_approval_agent_label($row['agent']);
        }

        return (string) ($people[(int) $row['user_id']]['name'] ?? ws_person_name($row['user_id']));
    };
    $title = (string) $approval['title'];
    $by = array('approved' => array(), 'rejected' => array(), 'pending' => array());

    foreach ($answers as $row) {
        $by[(string) $row['decision']][] = $row;
    }

    foreach ($outsiders as $row) {
        $by[(string) $row['decision']][] = $row + array('approval_guest' => true);
    }

    foreach ($agents as $row) {
        $by[(string) $row['decision']][] = $row + array('approval_agent' => true);
    }

    $body = '';

    if ($outcome === 'approved') {
        $body = lang(array('string' => 'Approved: **{var:1}** — {var:2}', 'vars' => array($title, implode(', ', array_map(function ($row) use ($name) {
            return $name($row);
        }, $by['approved'])))));
    } elseif ($outcome === 'rejected') {
        $body = lang(array('string' => 'Rejected: **{var:1}** — {var:2}', 'vars' => array($title, implode('; ', array_map(function ($row) use ($name) {
            return $name($row) . ((string) $row['note'] !== '' ? ': ' . $row['note'] : '');
        }, $by['rejected'])))));
    } elseif ($outcome === 'expired') {
        $body = lang(array('string' => 'Expired without a decision: **{var:1}** — still waiting for {var:2}', 'vars' => array($title, implode(', ', array_map(function ($row) use ($name) {
            return $name($row);
        }, $by['pending'])))));
    }

    $result_id = 0;

    if ($channel && ($body !== '')) {
        // Written in the asker's name: the decision answers their request.
        // A request an agent made is answered in the agent's name, so the
        // outcome never reads as a decision of the person it acts for.
        // The asker typed none of it, however many requests end together.
        $asker = ws_viewer((array) pg_load_user_row((int) $approval['created_by']));
        $app_id = ws_message_app_id($approval['message_id']);

        // A disabled account keeps its role and rights, so it is still a
        // member here; nothing is written in its name.
        if ($asker['member'] && !pg_user_id_is_disabled((int) $approval['created_by']) && ws_can_post_channel($asker, $channel)) {
            $sent = ws_message_send($asker, $channel, $body, array('kind' => 'decision', 'parent_id' => (int) $approval['message_id'], 'app_id' => $app_id, 'unattended' => true)
                + array('via_client_id' => ($app_id > 0) ? (int) (ws_message($approval['message_id'])['via_client_id'] ?? 0) : 0));
            $result_id = $sent['ok'] ? (int) $sent['message_id'] : 0;

            // Nobody edits it; staff alone may delete it or take its mark off.
            if (($result_id > 0) && function_exists('ws_changes_ready') && ws_changes_ready()) {
                db("UPDATE ws_messages SET locked = 1 WHERE id = '" . $result_id . "'");

                // Settled in a discussion: the channel's copy is locked as well.
                if (function_exists('ws_thread_copy_sync')) {
                    ws_thread_copy_sync($result_id);
                }
            }
        }

        if ($result_id === 0) {
            $result_id = ws_message_system($channel['id'], $body);
        }
    } elseif ($channel) {
        $actor = '<@user:' . (int) $actor_id . '>';

        $result_id = ((int) $actor_id === (int) $approval['created_by'])
            ? ws_message_system($channel['id'], lang(array('string' => '{var:1} took back the approval request: {var:2}', 'vars' => array($actor, $title))))
            : ws_message_system($channel['id'], lang(array('string' => '{var:1} closed the approval request without a decision: {var:2}', 'vars' => array($actor, $title))));
    }

    db("UPDATE ws_approvals SET result_message_id = '" . (int) $result_id . "' WHERE id = '" . (int) $approval['id'] . "'");
    ws_message_touch($approval['message_id']);

    // A request about a task: how it ended is on the task too.
    if (function_exists('ws_approval_task_note')) {
        ws_approval_task_note($approval, $body);
    }

    // Everybody concerned hears how it ended, but not from themselves.
    $told = array((int) $approval['created_by']);

    foreach ($answers as $row) {
        $told[] = (int) $row['user_id'];
    }

    // The request and its reminder ask nobody any more: somebody back from
    // weeks away reads how it ended, not that their answer is awaited.
    if (function_exists('ws_inbox_settled')) {
        ws_inbox_settled(array('approval_requested', 'approval_reminder'), 'message_id', (int) $approval['message_id'], $told);
    }

    foreach (array_unique($told) as $user_id) {
        if ($user_id !== (int) $actor_id) {
            ws_notify_reader($user_id, 'approval_decided', array('channel_id' => (int) $approval['channel_id'], 'message_id' => (int) $approval['message_id'], 'actor_id' => (int) $actor_id));
        }
    }

    // Announced for public channels only, the way their messages are.
    if ($channel && ((string) $channel['kind'] === 'public') && function_exists('pg_announce')) {
        $list = array();

        foreach ($answers as $row) {
            $list[] = array('user_id' => (int) $row['user_id'], 'decision' => (string) $row['decision'], 'note' => (string) $row['note']);
        }

        $guests = array();

        foreach ($outsiders as $row) {
            $guests[] = array('name' => (string) $row['name'], 'decision' => (string) $row['decision'], 'note' => (string) $row['note']);
        }

        $asked_agents = array();

        foreach ($agents as $row) {
            $asked_agents[] = array('agent' => (string) $row['agent'], 'decision' => (string) $row['decision'], 'note' => (string) $row['note']);
        }

        pg_announce('workspace.approval.decided', array(
            'id'                => (int) $approval['id'],
            'message_id'        => (int) $approval['message_id'],
            'channel_id'        => (int) $channel['id'],
            'channel'           => (string) $channel['name'],
            'title'             => $title,
            'rule'              => (string) $approval['rule'],
            'outcome'           => $outcome,
            'people'            => $list,
            'guests'            => $guests,
            'agents'            => $asked_agents,
            'closed_by'         => (int) $actor_id,
            'result_message_id' => (int) $result_id,
        ));
    }

    // The scheduled actions waiting for it (watch.php), in a private channel
    // too: each is started only where its creator reads the channel.
    if ($channel && function_exists('ws_event')) {
        ws_event('workspace.approval.decided', array(
            'id'          => (int) $approval['id'],
            'channel_id'  => (int) $channel['id'],
            'message_id'  => (int) $approval['message_id'],
            'title'       => $title,
            'status'      => (string) $outcome,
            'record_type' => ws_approval_record($approval)['record_type'],
            'record_id'   => ws_approval_record($approval)['record_id'],
            'actor_id'    => (int) $actor_id,
        ));
    }

    // A scheduled action's: a yes runs it now (scheduled_ask.php).
    if (ws_approval_scheduled($approval)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/scheduled_ask.php');
        ws_scheduled_asked_settled($approval, $outcome, (int) $actor_id);
    }

    // A waiting content change asked in this request: a designer's yes
    // applies it, a no dismisses it (includes/fn/content_proposals.php).
    if (!function_exists('pg_content_proposals_settled') && is_file(PG_FUNCTIONS_DIR . '/includes/fn/content_proposals.php')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/content_proposals.php');
    }

    if (function_exists('pg_content_proposals_settled')) {
        pg_content_proposals_settled($approval, $outcome, (int) $actor_id);
    }

    return (int) $result_id;
}

/**
 * Lets the requests of a channel whose deadline passed expire. Asked when
 * the channel is opened or read again, beside its polls.
 *
 * @param int $channel_id
 */
function ws_approvals_autoclose($channel_id)
{
    if (!ws_approvals_ready()) {
        return;
    }

    foreach ((array) db_items("SELECT * FROM ws_approvals
        WHERE channel_id = '" . (int) $channel_id . "' AND closed_at = 0 AND closes_at > 0 AND closes_at <= '" . time() . "'
        LIMIT 10") as $approval) {
        ws_approval_evaluate($approval);
    }

    // Those left open under an earlier clear are withdrawn (eras.php).
    if (function_exists('ws_cleared_approvals_close')) {
        ws_cleared_approvals_close($channel_id, 10);
    }
}

/**
 * Is a deadline due - passed, or a day away with the reminder not yet sent -
 * or a request of a cleared conversation still open? Indexed reads
 * (idx_due), for ws_scheduled_due().
 *
 * @return bool
 */
function ws_approvals_due()
{
    if (!ws_approvals_ready()) {
        return false;
    }

    $now = time();

    return (bool) db_value("SELECT id FROM ws_approvals
        WHERE closed_at = 0 AND closes_at > 0 AND closes_at <= '" . ($now + WS_APPROVAL_REMIND_BEFORE) . "'
        AND (reminded_at = 0 OR closes_at <= '" . $now . "')
        LIMIT 1") || (function_exists('ws_cleared_approvals_due') && ws_cleared_approvals_due());
}

/**
 * Lets the overdue requests expire, withdraws those a clear left open, and
 * reminds, once, the people still to answer a request whose deadline is a day
 * away. Run with the scheduled actions; a few at a time.
 *
 * @param int $limit
 * @return array expired, reminded
 */
function ws_approvals_run($limit = 20)
{
    $result = array('expired' => 0, 'reminded' => 0);

    if (!ws_approvals_ready()) {
        return $result;
    }

    $now = time();

    foreach ((array) db_items("SELECT * FROM ws_approvals
        WHERE closed_at = 0 AND closes_at > 0 AND closes_at <= '" . $now . "'
        ORDER BY closes_at LIMIT " . max(1, (int) $limit)) as $approval) {
        if (ws_approval_evaluate($approval) !== 'open') {
            $result['expired']++;
        }
    }

    if (function_exists('ws_cleared_approvals_close')) {
        ws_cleared_approvals_close(0, $limit);
    }

    foreach ((array) db_items("SELECT * FROM ws_approvals
        WHERE closed_at = 0 AND closes_at > '" . $now . "' AND closes_at <= '" . ($now + WS_APPROVAL_REMIND_BEFORE) . "' AND reminded_at = 0
        ORDER BY closes_at LIMIT " . max(1, (int) $limit)) as $approval) {
        // Claimed first: two runs that overlap remind once.
        db("UPDATE ws_approvals SET reminded_at = '" . $now . "' WHERE id = '" . (int) $approval['id'] . "' AND reminded_at = 0");

        if (mysqli_affected_rows(db::$con) < 1) {
            continue;
        }

        $message = ws_message($approval['message_id']);

        if (!$message || ((int) $message['deleted_at'] > 0)) {
            continue;
        }

        // Asked before the conversation was cleared: nobody can answer it.
        if (function_exists('ws_message_in_past') && ws_message_in_past($message)) {
            continue;
        }

        $channel = ws_channel($approval['channel_id']);

        foreach ((array) db_values("SELECT user_id FROM ws_approval_people
            WHERE approval_id = '" . (int) $approval['id'] . "' AND decision = 'pending'") as $user_id) {
            // Whoever cannot answer any more (the channel archived, or they
            // are out of it) is asked for nothing (ws_approval_decide_check()).
            if (!ws_can_post_channel(ws_rights_for_id((int) $user_id), $channel)) {
                continue;
            }

            ws_notify((int) $user_id, 'approval_reminder', array('channel_id' => (int) $approval['channel_id'], 'message_id' => (int) $approval['message_id'], 'actor_id' => (int) $approval['created_by']));
            $result['reminded']++;
        }
    }

    return $result;
}

/**
 * The join that leaves out the requests asked before their channel's
 * conversation was cleared: the message is in an earlier version, kept as it
 * was, and takes no answer (ws_live_messages_join_sql()). '' on a database
 * without those versions.
 *
 * @return string SQL, for a query with the requests as a
 */
function ws_approvals_live_join_sql()
{
    $join = function_exists('ws_live_messages_join_sql') ? ws_live_messages_join_sql('a.channel_id', 'a.message_id') : '';

    return ($join !== '') ? "\n        " . $join : '';
}

/**
 * The requests waiting for a person's answer, as a query's FROM and WHERE:
 * open, their own answer pending, the deadline not passed, and asked in the
 * conversation the channel has now. A request whose deadline went by refuses
 * the answer (ws_approval_decide_check()) before the job lets it expire
 * (ws_approvals_run()), so it waits for nobody.
 *
 * @param int $user_id
 * @param int $now
 * @return string SQL, the requests as a
 */
function ws_approvals_waiting_from_sql($user_id, $now)
{
    return "FROM ws_approval_people p
        INNER JOIN ws_approvals a ON a.id = p.approval_id AND a.closed_at = 0
            AND (a.closes_at = 0 OR a.closes_at > '" . (int) $now . "')
        INNER JOIN ws_messages m ON m.id = a.message_id AND m.deleted_at = 0" . ws_approvals_live_join_sql() . "
        WHERE p.user_id = '" . (int) $user_id . "' AND p.decision = 'pending'";
}

/**
 * The read of the newest fifty of them.
 *
 * @param int $user_id
 * @param int $now
 * @return string SQL
 */
function ws_approvals_waiting_sql($user_id, $now)
{
    return "SELECT a.* " . ws_approvals_waiting_from_sql($user_id, $now) . "
        ORDER BY a.id DESC LIMIT 50";
}

/**
 * Does something open wait for this person? Only what is asked of them by
 * name and what they may answer: an agent's question to them, an approval
 * request with their answer pending. A poll and a check-in are asked of the
 * whole channel and wait for nobody. The one rule of the channel's "waits
 * for you" (ws_channel_open_items()) and of Today
 * (ws_agent_questions_for(), ws_approvals_waiting()). Pure.
 *
 * @param string $kind       question, approval, poll, checkin
 * @param bool   $asked      it asks this person and still lacks their answer
 * @param bool   $can_answer they may write in the channel
 * @return bool
 */
function ws_waits_for_person($kind, $asked, $can_answer)
{
    return $asked && $can_answer && in_array($kind, array('question', 'approval'), true);
}

/**
 * The requests waiting for this person's answer, newest first, from the
 * channels they may still write in: for the overview.
 *
 * @param array $viewer
 * @param int   $limit
 * @return array[]
 */
function ws_approvals_waiting($viewer, $limit = 5)
{
    if (!ws_approvals_ready()) {
        return array();
    }

    $rows = ws_titles_as_read($viewer, (array) db_items(ws_approvals_waiting_sql((int) $viewer['id'], time())));

    $base = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/workspace.php';
    $out = array();

    foreach ($rows as $row) {
        $channel = ws_channel($row['channel_id']);

        // The query gives only what asks this person and is still pending.
        if (!$channel || !ws_waits_for_person('approval', true, ws_can_post_channel($viewer, $channel))) {
            continue;
        }

        $out[] = array(
            'id'         => (int) $row['id'],
            'message_id' => (int) $row['message_id'],
            'title'      => (string) $row['title'],
            'asker'      => ws_person_name($row['created_by']),
            'asker_id'   => (int) $row['created_by'],
            'closes'     => ((int) $row['closes_at'] > 0) ? pg_short_time_text((int) $row['closes_at']) : '',
            'closes_at'  => (int) $row['closes_at'],
            'time'       => ws_time_label($row['created_at']),
            'channel'    => array('id' => (int) $channel['id'], 'name' => (string) $channel['name'], 'private' => ($channel['kind'] !== 'public')),
            'url'        => $base . '?channel=' . (int) $channel['id'] . '&message=' . (int) $row['message_id'],
        );

        if (count($out) >= $limit) {
            break;
        }
    }

    return $out;
}

/**
 * The answers to these requests as they are stored, in the order they were
 * given: of the team, of people outside it and of agents.
 *
 * @param int[] $approval_ids
 * @return array approval id => rows (approval_id, who, user_id, guest_id, name, decision, decided_at,
 *               mail_waits: 1 while a guest's e-mail waits for Send, 2 when
 *               it could not be handed over)
 */
function ws_approval_answer_rows($approval_ids)
{
    $of = " WHERE approval_id IN (" . implode(',', array_map('intval', (array) $approval_ids)) . ")";
    $reads = array("SELECT approval_id, 'user' AS who, user_id, 0 AS guest_id, '' AS name, decision, decided_at, 0 AS mail_waits FROM ws_approval_people" . $of);

    if (ws_approval_guests_ready()) {
        $reads[] = "SELECT approval_id, 'guest', 0, id, name, decision, decided_at, CASE WHEN decision <> 'pending' OR email NOT LIKE '%@%' THEN 0 WHEN sent_at = 0 THEN 1 WHEN expires_at = 0 THEN 2 ELSE 0 END FROM ws_approval_guests" . $of;
    }

    if (ws_approval_agents_ready()) {
        $reads[] = "SELECT approval_id, 'agent', 0, 0, agent, decision, decided_at, 0 FROM ws_approval_agents" . $of;
    }

    $out = array();

    foreach ((array) db_items(implode(' UNION ALL ', $reads) . ' ORDER BY approval_id, decided_at, user_id, name') as $row) {
        $out[(int) $row['approval_id']][] = $row;
    }

    return $out;
}

/**
 * The decisions of ws_approval_answer_rows() under the keys of
 * ws_approval_decisions(). Pure.
 *
 * @param array[] $rows one request's
 * @return array key => pending | approved | rejected
 */
function ws_approval_answers_keyed($rows)
{
    $out = array();
    $columns = array('user' => 'user_id', 'guest' => 'guest_id', 'agent' => 'name');

    foreach ($rows as $row) {
        $out[$row['who'] . ':' . $row[$columns[$row['who']]]] = (string) $row['decision'];
    }

    return $out;
}

/**
 * Everybody a request was put to and what each answered, named as the
 * channel's decision names them: the team, people outside it, agents. One
 * read, as the inbox and the bell ask it for each of their lines.
 *
 * @param int $approval_id
 * @return array[] user_id (0 for nobody of the team), name, decision, mail_waits
 */
function ws_approval_answers($approval_id)
{
    $rows = ws_row_ahead('approval_answers', $approval_id);

    if ($rows === false) {
        $rows = ws_approval_answer_rows(array($approval_id))[(int) $approval_id] ?? array();
    }

    $people = ws_people(array_column($rows, 'user_id'));
    $out = array();

    foreach ($rows as $row) {
        $user_id = (int) $row['user_id'];
        $name = (string) $row['name'];

        if ($user_id > 0) {
            $name = (string) ($people[$user_id]['name'] ?? '');
        } elseif ((string) $row['who'] === 'guest') {
            $name = lang(array('string' => '{var:1} (customer)', 'vars' => $name));
        } else {
            $name = ws_approval_agent_label($name);
        }

        $out[] = array('user_id' => $user_id, 'name' => $name, 'decision' => (string) $row['decision'], 'mail_waits' => (int) ($row['mail_waits'] ?? 0));
    }

    return $out;
}

/**
 * Who decided a closed request, in a sentence that holds for its rule: the
 * one whose answer settled it, everybody where all had to approve, the
 * deadline, or whoever closed it. Never '', and never whoever asked unless
 * they answered or closed it themselves. Pure.
 *
 * @param array  $approval  outcome, created_by, closed_by
 * @param array  $answers   ws_approval_answers()
 * @param int    $reader_id who reads it: their own answer is "you"
 * @param string $closer    the name of closed_by
 * @return string
 */
function ws_approval_ended_said($approval, $answers, $reader_id, $closer = '')
{
    $outcome = (string) $approval['outcome'];
    $closed_by = (int) ($approval['closed_by'] ?? 0);

    if ($outcome === 'expired') {
        return lang('The deadline passed before it was decided.');
    }

    if ($outcome === 'withdrawn') {
        $back = ($closed_by === (int) ($approval['created_by'] ?? 0));

        if (($closed_by > 0) && ($closed_by === (int) $reader_id)) {
            return $back ? lang('You took it back.') : lang('You closed it.');
        }

        if (($closed_by <= 0) || ((string) $closer === '')) {
            return lang('It was closed before it was decided.');
        }

        return lang(array('string' => $back ? '{var:1} took it back.' : '{var:1} closed it.', 'vars' => $closer));
    }

    $decided = array_values(array_filter((array) $answers, function ($row) use ($outcome) {
        return (string) $row['decision'] === $outcome;
    }));

    if (count($decided) === 1) {
        $mine = ((int) $decided[0]['user_id'] > 0) && ((int) $decided[0]['user_id'] === (int) $reader_id);

        if ($outcome === 'rejected') {
            return $mine ? lang('You rejected it.') : lang(array('string' => '{var:1} rejected it.', 'vars' => $decided[0]['name']));
        }

        return $mine ? lang('You approved it.') : lang(array('string' => '{var:1} approved it.', 'vars' => $decided[0]['name']));
    }

    if (empty($decided)) {
        return lang('Open it to see who decided.');
    }

    $names = implode(', ', array_column($decided, 'name'));

    if (($outcome === 'approved') && (count($decided) === count($answers))) {
        return lang(array('string' => 'Everybody asked approved it: {var:1}', 'vars' => $names));
    }

    return lang(array('string' => ($outcome === 'approved') ? 'Approved by: {var:1}' : 'Rejected by: {var:1}', 'vars' => $names));
}

/**
 * What an answer to a closed request, or its closing, is refused with: that
 * it is closed, and why. Names are given only to a reader of its channel;
 * an agent, a guest or anybody else is told the outcome alone.
 *
 * @param array      $approval outcome, closed_at, closed_by, created_by; one
 *                             past its deadline and not yet settled expired
 * @param array|null $viewer
 * @return string
 */
function ws_approval_closed_error($approval, $viewer = null)
{
    $outcome = ((int) $approval['closed_at'] > 0) ? (string) ($approval['outcome'] ?? '') : 'expired';
    $reasons = array(
        'approved'  => 'It was approved.',
        'rejected'  => 'It was rejected.',
        'expired'   => 'The deadline passed before it was decided.',
        'withdrawn' => 'It was closed before it was decided.',
    );
    $reason = isset($reasons[$outcome]) ? lang($reasons[$outcome]) : '';

    if (($outcome !== 'expired') && ($reason !== '') && is_array($viewer) && ws_can_read_channel($viewer, ws_channel($approval['channel_id']))) {
        $closer = ((int) ($approval['closed_by'] ?? 0) > 0) ? ws_person_name($approval['closed_by']) : '';
        $answers = ($outcome === 'withdrawn') ? array() : ws_approval_answers($approval['id']);

        if (($outcome === 'withdrawn') || !empty($answers)) {
            $reason = ws_approval_ended_said($approval, $answers, (int) $viewer['id'], $closer);
        }
    }

    return trim(lang('The approval request is closed.') . ' ' . $reason);
}

/**
 * An inbox row about a request, as a sentence (notify.php). settled: it asks
 * its reader for nothing, as the request is closed or they answered already;
 * the bell draws no "Approve" for it.
 *
 * @param array  $viewer
 * @param array  $row
 * @param string $actor
 * @param string $base
 * @return array title, body, url, icon, settled
 */
function ws_approval_inbox_describe($viewer, $row, $actor, $base)
{
    $approval = ws_approval_of_message((int) $row['message_id']);
    $title = $approval ? (string) ws_titles_as_read($viewer, array($approval))[0]['title'] : '';
    $url = $base . 'workspace.php?channel=' . (int) $row['channel_id'] . '&message=' . (int) $row['message_id'];

    // Settled meanwhile: a request or its reminder says how it ended, below,
    // and the bell offers no "Approve" for it (ws_bell_describe()).
    $asked = in_array((string) $row['kind'], array('approval_requested', 'approval_reminder'), true);
    $settled = $asked && $approval && ((int) $approval['closed_at'] > 0);
    $answers = ($approval && ($asked || ((string) $row['kind'] === 'approval_decided'))) ? ws_approval_answers((int) $approval['id']) : array();
    // How many e-mails to people outside the team wait for Send.
    $mails = count(array_keys(array_column($answers, 'mail_waits'), 1, true));

    // Answered by the reader while others are still asked: the line says what
    // they answered and who is waited for.
    if ($asked && $approval && !$settled) {
        $own = array_search((int) $viewer['id'], array_column($answers, 'user_id'), true);
        $answer = ($own !== false) ? $answers[$own]['decision'] : 'pending';

        if ($answer !== 'pending') {
            $waiting = array_column(array_filter($answers, function ($item) {
                return $item['decision'] === 'pending';
            }), 'name');

            return array(
                'title'   => lang(array('string' => ($answer === 'approved') ? 'You approved: {var:1}' : 'You rejected: {var:1}', 'vars' => $title)),
                'body'    => ($mails > 0) ? lang('The e-mails to the customers wait for a person of the staff to send them.') : ($waiting ? lang(array('string' => 'Still waiting for: {var:1}', 'vars' => implode(', ', $waiting))) : lang('The others still have to answer.')),
                'url'     => $url,
                'icon'    => ($answer === 'approved') ? 'bi-patch-check' : 'bi-patch-exclamation',
                'settled' => true,
            );
        }
    }

    // The change a flow of the person asks them to approve, whole: this line
    // is theirs alone (steps.php).
    $change = (!$settled && $asked && function_exists('ws_step_change_asked_whole'))
        ? ws_step_change_asked_whole($viewer, $approval) : '';
    $asks = ($change !== '') ? ((mb_strlen($change) > 300) ? rtrim(mb_substr($change, 0, 299)) . '…' : $change) : $title;

    // E-mails of an application's request to people outside the team wait for
    // Send: the person it acts for reads so, in the line that asks them to
    // approve when they are asked too.
    $failed = in_array(2, array_column($answers, 'mail_waits'), true);
    $asked_too = in_array((int) $viewer['id'], array_column($answers, 'user_id'), true);

    if (($row['kind'] === 'approval_requested') && !$settled && $approval && !$asked_too && ((int) $row['actor_id'] === (int) $viewer['id'])) {
        return array(
            'title'   => ($mails > 0)
                ? lang(array('string' => 'E-mails wait for your Send: {var:1}', 'vars' => $title))
                : ($failed ? lang(array('string' => 'An e-mail could not be sent: {var:1}', 'vars' => $title)) : lang(array('string' => 'The e-mails were sent: {var:1}', 'vars' => $title))),
            'body'    => ($mails > 0) ? lang('An application asks customers to approve. Read the e-mail in the channel, then press Send.') : '',
            'url'     => $url,
            'icon'    => ($mails > 0) ? 'bi-envelope-exclamation' : ($failed ? 'bi-envelope-x' : 'bi-envelope-check'),
            'button'  => 'show',
            'settled' => ($mails === 0) && !$failed,
        );
    }

    if ($mails > 0) {
        $asks .= ' · ' . lang('The e-mails to the customers wait for a person of the staff to send them.');
    }

    if (($row['kind'] === 'approval_requested') && !$settled) {
        // A request in the person's own name that asks them (a flow's MCP
        // box asks its owner to approve a call, steps.php).
        return array(
            'title' => ((int) $row['actor_id'] === (int) $viewer['id'])
                ? (ws_approval_scheduled($approval) ? lang('One of your scheduled actions asks you to approve') : lang('One of your flows asks you to approve'))
                : lang(array('string' => '{var:1} asks you to approve', 'vars' => $actor)),
            'body'  => $asks,
            'url'   => $url,
            'icon'  => 'bi-patch-question',
        );
    }

    // Somebody outside the team answered and the request is still open
    // (approval_guests.php): the one who did by the time the row was written,
    // not whoever answered after it.
    if ($row['kind'] === 'approval_answered') {
        $ahead = ws_row_ahead('approval_answered', $row['id'] ?? 0);
        $answer = ($approval && ($ahead === false) && function_exists('ws_approval_guests_ready') && ws_approval_guests_ready())
            ? db_item("SELECT name, decision FROM ws_approval_guests WHERE approval_id = '" . (int) $approval['id'] . "' AND decision <> 'pending'
                AND decided_at <= '" . (int) ($row['created_at'] ?? time()) . "'
                ORDER BY decided_at DESC, id DESC LIMIT 1")
            : (($ahead !== false) ? $ahead : null);
        $who = is_array($answer) ? (string) $answer['name'] : '';
        $refused = is_array($answer) && ((string) $answer['decision'] === 'rejected');

        return array(
            'title' => $refused
                ? lang(array('string' => '{var:1} (customer) rejected', 'vars' => $who))
                : lang(array('string' => '{var:1} (customer) approved', 'vars' => $who)),
            'body'  => $title,
            'url'   => $url,
            'icon'  => $refused ? 'bi-patch-exclamation' : 'bi-patch-check',
        );
    }

    if (($row['kind'] === 'approval_reminder') && !$settled) {
        return array(
            'title' => lang(array('string' => 'Your approval is awaited until {var:1}', 'vars' => ($approval && ((int) $approval['closes_at'] > 0)) ? pg_short_time_text((int) $approval['closes_at']) : '')),
            'body'  => $asks,
            'url'   => $url,
            'icon'  => 'bi-hourglass-split',
        );
    }

    $sentences = array(
        'approved'  => 'Approved: {var:1}',
        'rejected'  => 'Rejected: {var:1}',
        'expired'   => 'Expired without a decision: {var:1}',
        'withdrawn' => 'Closed without a decision: {var:1}',
    );
    $outcome = $approval ? (string) $approval['outcome'] : '';

    return array(
        'title' => isset($sentences[$outcome]) ? lang(array('string' => $sentences[$outcome], 'vars' => $title)) : lang('Approval request'),
        // A request's actor is whoever asked and an outcome's whoever answered
        // last: the answers themselves say who decided.
        'body'  => ($approval && ((int) $approval['closed_at'] > 0))
            ? ws_approval_ended_said($approval, $answers, (int) $viewer['id'], ((int) ($approval['closed_by'] ?? 0) > 0) ? ws_person_name($approval['closed_by']) : '') : '',
        'url'   => $url,
        'icon'  => ($outcome === 'approved') ? 'bi-patch-check' : 'bi-patch-exclamation',
        'settled' => $settled,
    );
}

/**
 * The texts of approval requests on the channel screen and the overview.
 *
 * @return array key => text
 */
function ws_approvals_js_strings()
{
    return array(
        'apv_new'            => lang('Ask for approval'),
        'apv_form_title'     => lang('Ask for approval'),
        'apv_title'          => lang('Title'),
        'apv_title_help'     => lang('What is to be approved, in a line.'),
        'apv_text'           => lang('Details'),
        'apv_text_help'      => lang('Optional. @ and # tags work here; the first record tagged is shown on the card.'),
        'apv_people'         => lang('Who approves'),
        'apv_people_help'    => lang('People of this channel, one to ten.'),
        'apv_rule'           => lang('Approved when'),
        'apv_rule_any'       => lang('Any one of them approves'),
        'apv_rule_all'       => lang('All of them approve'),
        'apv_closes'         => lang('Deadline'),
        'apv_closes_time'    => lang('Time'),
        'apv_closes_help'    => lang('Left empty, it waits until it is answered. A day before, the people still to answer are reminded.'),
        'apv_send'           => lang('Ask'),
        'apv_result_help'    => lang('A refusal settles it at once. The result is written into the channel as a locked decision and lands on the Decision Timeline.'),
        'apv_card'           => lang('Approval request'),
        'apv_asked_by'       => ws_js_template('asked by {var:1}', 1),
        'apv_closes_on'      => ws_js_template('until {var:1}', 1),
        'apv_closed_on'      => ws_js_template('Closed {var:1}', 1),
        'apv_pending'        => lang('Waiting'),
        'apv_unanswered'     => lang('Not answered'),
        'apv_approved'       => lang('Approved'),
        'apv_rejected'       => lang('Rejected'),
        'apv_has_approved'   => lang('Has approved'),
        'apv_has_rejected'   => lang('Has rejected'),
        'apv_expired'        => lang('Expired'),
        'apv_withdrawn'      => lang('Closed without a decision'),
        'apv_approve'        => lang('Approve'),
        'apv_reject'         => lang('Reject'),
        'apv_reject_note'    => lang('Why? (optional)'),
        'apv_reject_confirm' => lang('Reject this request? It is settled at once.'),
        'apv_change'         => lang('Only you see this'),
        'apv_answer'         => lang('Your answer'),
        'apv_answer_number'  => lang('Your answer (a number)'),
        'apv_answer_confirm' => lang('Approve with this answer? It is given to the flow that asked.'),
        'apv_withdraw'       => lang('Take back'),
        'apv_withdraw_confirm' => lang('Take back the approval request? Nothing is decided and the channel is told.'),
        'apv_close'          => lang('Close'),
        'apv_close_confirm'  => lang('Close the approval request without a decision? The channel is told.'),
        'apv_result'         => lang('See the decision'),
        'apv_count'          => ws_js_template('{var:1} of {var:2} approved', 2),
        'apv_home'           => lang('Approvals waiting for you'),
        'apv_home_asks'      => lang('asks for your approval'),
        'apv_home_until'     => ws_js_template('until {var:1}', 1),
        'apv_sa_title'       => lang('Title of the request'),
        'apv_sa_text'        => lang('Details'),
        'apv_sa_people'      => lang('Who approves'),
        'apv_sa_people_help' => lang('People of the channel; when it runs, anybody no longer in it is left out.'),
        'apv_sa_rule'        => lang('Approved when'),
        'sa_do_approval'     => lang('Ask for approval in a channel'),
    );
}

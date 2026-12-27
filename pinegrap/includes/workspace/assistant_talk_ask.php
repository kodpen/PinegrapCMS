<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace: asking in a person's talk with an assistant
 * (assistant_talk.php). A line written in the talk asks the talk's
 * assistant with no name written, and nobody else; its request is an
 * ordinary ws_ai_requests row of the talk, and the answer, or the reason it
 * failed, comes back as the talk's next line, written through the talk's
 * person (ws_talk_answer_writer()) with no mention. While the person's
 * panel Assistant is open the answer is read there and raises nothing;
 * shut, it raises the bell's line once, with the place "Assistant"
 * (ws_talk_answer_notice()). The questions of one talk are answered one
 * after the other.
 *
 * Each line carries where it was asked (ws_messages.asked_place): a short
 * tag the server builds from the screens it knows (ws_talk_place_for()),
 * never a text the browser sends; an answer carries its question's place.
 * ws_talk_place_label() gives the words a place shows, read with the
 * viewer's rights.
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
 * The longest place tag, the size of ws_messages.asked_place.
 */
if (!defined('WS_TALK_PLACE_MAX')) {
    define('WS_TALK_PLACE_MAX', 100);
}

/**
 * Whether a talk draws the questions its assistant asks before a job
 * (assistant_talk_questions.php). Defined false before this file is
 * read, the tool is not offered, no round is read and nothing is sent.
 */
if (!defined('WS_TALK_QUESTIONS')) {
    define('WS_TALK_QUESTIONS', true);
}

/**
 * May an assistant ask its person before a job? (WS_TALK_QUESTIONS)
 *
 * @return bool
 */
function ws_talk_questions_on()
{
    return (bool) WS_TALK_QUESTIONS;
}

/**
 * Which assistant a line of a talk asks: the talk's own, unless the same
 * save asked it already. The line's words are not read: a name of another
 * assistant written in it asks nobody, the talk says who it goes to. Pure.
 *
 * @param string $assistant the talk's assistant (ws_channels.assistant)
 * @param array  $skip      ws_message_ask_skip()
 * @return string ai | claude | model:<id> | '' for nobody
 */
function ws_talk_ask_plan($assistant, $skip = array())
{
    $assistant = (string) $assistant;

    if (!ws_talk_assistant_known($assistant) || !empty($skip[$assistant])) {
        return '';
    }

    return $assistant;
}

/**
 * Why a line of a talk asks nobody, as the quiet line written under it: the
 * person's waiting requests are at the assistant's limit, or Pinegrap AI
 * has used the licence's tokens for the day. '' when it may ask. Pure but
 * for lang().
 *
 * @param string $assistant ai | claude | model:<id>
 * @param int    $waiting   the person's open requests to it
 * @param bool   $spent     Pinegrap AI's day of tokens is used up
 * @param string $name      a model assistant's name
 * @return string
 */
function ws_talk_ask_refusal($assistant, $waiting, $spent, $name = '')
{
    if (ws_talk_model_id($assistant) > 0) {
        return ((int) $waiting >= WS_AI_PER_PERSON)
            ? lang(array('string' => '{var:1} already has {var:2} requests of yours waiting. Please wait for those to be answered.', 'vars' => array((string) $name, WS_AI_PER_PERSON)))
            : '';
    }

    if ($assistant === 'claude') {
        return ((int) $waiting >= WS_CLAUDE_PER_PERSON)
            ? lang(array('string' => 'Claude already has {var:1} requests of yours waiting. Please wait for those to be answered.', 'vars' => WS_CLAUDE_PER_PERSON))
            : '';
    }

    if ((int) $waiting >= WS_AI_PER_PERSON) {
        return lang(array('string' => 'Pinegrap AI already has {var:1} requests of yours waiting. Please wait for those to be answered.', 'vars' => WS_AI_PER_PERSON));
    }

    return $spent ? lang('Pinegrap AI has used the licence\'s tokens for today. Please ask again once they are renewed.') : '';
}

/**
 * Has Pinegrap AI used the licence's tokens for today, as the site last
 * learned it (pg_ai_quota_view())? A count at its limit is read again
 * first, once in a few minutes (ws_ai_allowance_ask()): the allowance may
 * have been raised.
 *
 * @return bool
 */
function ws_talk_ai_spent()
{
    if (!function_exists('pg_ai_quota')) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_allowance.php');

    if (ws_ai_allowance_room(pg_ai_quota(), time()) !== 0) {
        return false;
    }

    ws_ai_allowance_ask();

    return ws_ai_allowance_room(pg_ai_quota(), time()) === 0;
}

/**
 * After a person's line was written in their talk: the talk's assistant is
 * asked, as a discussion that follows an assistant asks it
 * (ws_thread_follow_ask()), but every line asks and a refusal is said. A
 * line written while Pinegrap AI or a model assistant works is given to its
 * open request (ws_talk_added_join()); Claude's next request waits behind
 * the open one (ws_talk_queue_free_sql()).
 *
 * @param array  $viewer
 * @param array  $channel    the talk
 * @param int    $message_id
 * @param string $body       normalised
 * @param array  $skip       ws_message_ask_skip()
 * @return array ws_message_ask_assistants()'s shape
 */
function ws_talk_ask($viewer, $channel, $message_id, $body, $skip = array())
{
    $asked = ws_message_asked_none();
    $assistant = ws_talk_ask_plan((string) ($channel['assistant'] ?? ''), $skip);

    if ($assistant === '') {
        return $asked;
    }

    $model = (ws_talk_model_id($assistant) > 0);

    // Written while the assistant works: the open request takes the line in
    // (assistant_talk_added.php).
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_added.php');

    if (ws_talk_added_join($viewer, $channel, $message_id, $assistant) > 0) {
        return $model ? array('agents' => array($assistant), 'models' => true) + $asked : array($assistant => true) + $asked;
    }

    if ($model) {
        $made = ws_talk_ask_model($viewer, $channel, $message_id, $assistant);

        if ($made !== '') {
            ws_message_system($channel['id'], $made);
        } else {
            $asked['agents'][] = $assistant;
            $asked['models'] = true;
        }

        return $asked;
    }

    $ready = ($assistant === 'claude') ? ws_claude_ready() : ws_ai_ready();

    if (!$ready) {
        ws_message_system($channel['id'], ($assistant === 'claude') ? ws_claude_setup_hint() : ws_ai_setup_hint());

        return $asked;
    }

    $waiting = (int) db_value("SELECT COUNT(*) FROM ws_ai_requests
        WHERE requested_by = '" . (int) $viewer['id'] . "' AND status IN ('queued', 'sent', 'running')"
        . (($assistant === 'claude') ? ws_claude_only() : " AND agent = 'ai'"));
    $refused = ws_talk_ask_refusal($assistant, $waiting, ($assistant === 'ai') && ws_talk_ai_spent());

    if ($refused !== '') {
        ws_message_system($channel['id'], $refused);

        return $asked;
    }

    $asked[$assistant] = ($assistant === 'claude')
        ? ws_claude_after_send($viewer, $channel, $message_id, $body, true)
        : ws_ai_after_send($viewer, $channel, $message_id, $body, true);

    return $asked;
}

/**
 * Asks a model assistant from a line of its talk: the request it makes
 * waits for ws_model_kick(), as one asked in a channel does.
 *
 * @param array  $viewer
 * @param array  $channel    the talk
 * @param int    $message_id
 * @param string $assistant  model:<id>
 * @return string '' once asked, else the quiet line that says why not
 */
function ws_talk_ask_model($viewer, $channel, $message_id, $assistant)
{
    $agent = ws_talk_assistant_on($assistant) ? ws_model_agent_row(ws_talk_model_id($assistant)) : null;

    if (!$agent) {
        return ws_talk_closed_reason($assistant);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_setup.php');
    $missing = ws_setup_sentence($agent);

    if ($missing !== '') {
        return $missing;
    }

    $waiting = (int) db_value("SELECT COUNT(*) FROM ws_ai_requests
        WHERE requested_by = '" . (int) $viewer['id'] . "' AND status IN ('queued', 'sent', 'running') AND agent = '" . e($assistant) . "'");
    $refused = ws_talk_ask_refusal($assistant, $waiting, false, (string) $agent['name']);

    if ($refused !== '') {
        return $refused;
    }

    list($pv_column, $pv_value) = pg_ai_prompt_version_insert();

    db("INSERT INTO ws_ai_requests (channel_id, message_id, requested_by, status, agent, created_at" . $pv_column . ")
        VALUES ('" . (int) $channel['id'] . "', '" . (int) $message_id . "', '" . (int) $viewer['id'] . "', 'queued', '" . e($assistant) . "', '" . time() . "'" . $pv_value . ")");

    if ((int) mysqli_insert_id(db::$con) <= 0) {
        return lang('The request could not be saved.');
    }

    ws_message_touch((int) $message_id);

    return '';
}

/**
 * Runs $work with the talk's answer reach open (ws_talk_answer_reach()):
 * the one write of an assistant's answer or refusal into a talk, whoever
 * calls. Any other channel runs it as it is.
 *
 * @param array|null $channel
 * @param callable   $work
 * @return mixed what $work returns
 */
function ws_talk_answering($channel, $work)
{
    if (!ws_channel_is_assistant_talk($channel)) {
        return $work();
    }

    $before = ws_talk_answer_reach();
    ws_talk_answer_reach((int) $channel['id']);

    try {
        return $work();
    } finally {
        ws_talk_answer_reach($before);
    }
}

/**
 * Who an answer goes into a talk through (ws_assistant_writer()): its one
 * person, the one who asked, while they may still write in it; never the
 * owner of the assistant's application.
 *
 * @param array|null $asker   ws_viewer() of the person who asked
 * @param array      $channel the talk
 * @return array|null
 */
function ws_talk_answer_writer($asker, $channel)
{
    if (!is_array($asker) || !ws_channel_is_assistant_talk($channel)) {
        return null;
    }

    $may = ws_talk_answering($channel, function () use ($asker, $channel) {
        return ws_can_post_channel(array('role' => 3) + $asker, $channel);
    });

    return $may ? $asker : null;
}

/**
 * Writes an assistant's answer, or why it failed, where its request was
 * asked. In a talk it is the next line, not a reply, and carries its
 * question's place; the caller leaves the mention out. Any other channel
 * gets ws_message_send() as it was.
 *
 * @param array  $writer  ws_assistant_writer()
 * @param array  $channel
 * @param array  $row     ws_ai_requests
 * @param string $text
 * @param array  $options ws_message_send()'s
 * @return array ws_message_send()'s
 */
function ws_talk_answer_send($writer, $channel, $row, $text, $options = array())
{
    if (!ws_channel_is_assistant_talk($channel)) {
        return ws_message_send($writer, $channel, $text, $options);
    }

    $question = ws_message((int) ($row['message_id'] ?? 0));
    $options['parent_id'] = 0;
    $options['asked_place'] = is_array($question) ? (string) ($question['asked_place'] ?? '') : '';

    $sent = ws_talk_answering($channel, function () use ($writer, $channel, $text, $options) {
        return ws_message_send($writer, $channel, $text, $options);
    });

    if (!empty($sent['ok'])) {
        ws_talk_answer_notice((int) ($row['requested_by'] ?? 0), $channel);
    }

    return $sent;
}

/**
 * Should an answer written into a talk raise the bell's line: not while the
 * person's panel Assistant is open (it is read there), nor for anybody but
 * the talk's person. Pure.
 *
 * @param int  $asker_id the request's asker
 * @param int  $owner_id the talk's one person (ws_channels.created_by)
 * @param bool $open     pg_assistant_panel_open_for() of the asker
 * @return bool
 */
function ws_talk_answer_rings($asker_id, $owner_id, $open)
{
    return ((int) $asker_id > 0) && ((int) $asker_id === (int) $owner_id) && !$open;
}

/**
 * The bell's line for an answer that came while the person's panel
 * Assistant was shut: one unread line for the talk (message 0, so the
 * answers that come before it is read do not add more), named
 * "Assistant" (ws_inbox_place()). Reading the talk in the column reads it
 * (pg_assistant_talk_open()).
 *
 * @param int   $asker_id the request's asker
 * @param array $channel  the talk
 * @return int the inbox line, 0 for none
 */
function ws_talk_answer_notice($asker_id, $channel)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');

    if (!ws_talk_answer_rings($asker_id, (int) ($channel['created_by'] ?? 0), pg_assistant_panel_open_for($asker_id))) {
        return 0;
    }

    return ws_notify((int) $asker_id, 'agent_answer', array('channel_id' => (int) $channel['id'], 'message_id' => 0, 'actor_id' => 0));
}

/**
 * What the bell's line of a talk's answer says (ws_inbox_describe()): who
 * answered, with the place "Assistant", and the Assistant column opened by
 * the link. No word of the answer: it is read in the column.
 *
 * @param array  $channel the talk
 * @param string $place   ws_inbox_place()'s name: "Assistant"
 * @param string $base    the panel's address, with its slash
 * @return array title, body, url, icon, who
 */
function ws_talk_inbox_describe($channel, $place, $base)
{
    $who = ws_talk_assistant_name((string) ($channel['assistant'] ?? ''));

    return array(
        'title' => lang(array('string' => '{var:1} answered you in {var:2}', 'vars' => array($who, $place))),
        'body'  => '',
        'url'   => $base . 'welcome.php#assistant',
        'icon'  => 'bi-stars',
        'who'   => $who,
    );
}

/**
 * The SQL that keeps a question of a talk waiting while an earlier request
 * of the same talk is open: appended to a WHERE on ws_ai_requests (no
 * alias), '' before the talk's step has run.
 *
 * @return string
 */
function ws_talk_queue_free_sql()
{
    if (!ws_talk_ready()) {
        return '';
    }

    return " AND NOT EXISTS (SELECT 1 FROM ws_ai_requests ahead
        INNER JOIN ws_channels talk ON talk.id = ahead.channel_id AND talk.kind = 'assistant'
        WHERE ahead.channel_id = ws_ai_requests.channel_id AND ahead.id < ws_ai_requests.id
            AND ahead.status IN ('queued', 'sent', 'running'))";
}

/**
 * Does this request of a talk wait behind an earlier open one of it?
 *
 * @param array $row ws_ai_requests
 * @return bool
 */
function ws_talk_request_waits($row)
{
    if (!ws_talk_ready() || ((int) ($row['channel_id'] ?? 0) <= 0)) {
        return false;
    }

    return (int) db_value("SELECT COUNT(*) FROM ws_ai_requests ahead
        INNER JOIN ws_channels talk ON talk.id = ahead.channel_id AND talk.kind = 'assistant'
        WHERE ahead.channel_id = '" . (int) $row['channel_id'] . "' AND ahead.id < '" . (int) $row['id'] . "'
            AND ahead.status IN ('queued', 'sent', 'running')") > 0;
}

/**
 * The requests among $rows asked in a talk, in one query.
 *
 * @param array[] $rows ws_ai_requests rows: id, channel_id
 * @return array request id => true
 */
function ws_talk_request_ids($rows)
{
    $channels = array();

    foreach ((array) $rows as $row) {
        if ((int) ($row['channel_id'] ?? 0) > 0) {
            $channels[(int) $row['channel_id']] = (int) $row['channel_id'];
        }
    }

    if (empty($channels) || !ws_talk_ready()) {
        return array();
    }

    $talks = array_flip(array_map('intval', (array) db_values("SELECT id FROM ws_channels
        WHERE kind = 'assistant' AND id IN (" . implode(',', $channels) . ")")));
    $out = array();

    foreach ((array) $rows as $row) {
        if (isset($talks[(int) ($row['channel_id'] ?? 0)])) {
            $out[(int) $row['id']] = true;
        }
    }

    return $out;
}

/**
 * The places a line may be asked from, each with the kind of record its id
 * names ('' for a place that names its record by its own tag, or none).
 * Pure.
 *
 * @return array origin => record kind
 */
function ws_talk_place_origins()
{
    return array(
        'panel'     => '',
        'studio'    => 'page',
        'canvas'    => 'file',
        'workspace' => '',
        'dashboard' => '',
    );
}

/**
 * The panel screens a place may name, each with its name in English ('' for
 * a record's screen, named by its record's kind): the screens of the
 * panel's search (pg_panel_search_screens()), the record screens and the
 * list and report screens that name themselves to the assistant
 * (pg_assistant_panel_kinds(), pg_assistant_panel_view_screens()).
 *
 * @return array screen file => English name
 */
function ws_talk_place_screens()
{
    static $screens = null;

    if ($screens !== null) {
        return $screens;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/panel_screens.php');

    $screens = array();

    foreach (pg_panel_search_screens() as $screen) {
        if (preg_match('/^[a-z0-9_]+\.php$/', $screen['url']) && !isset($screens[$screen['url']])) {
            $screens[$screen['url']] = pg_panel_search_screen_label($screen);
        }
    }

    foreach (array_merge(array_values(pg_assistant_panel_kinds()), array_keys(pg_assistant_panel_view_screens())) as $file) {
        if (!isset($screens[$file])) {
            $screens[$file] = '';
        }
    }

    return $screens;
}

/**
 * The tag of the place a line was asked from, built from what the screen
 * says it is: a place of ws_talk_place_origins(), a panel screen of
 * $screens, and the record it shows, already checked as one the asker may
 * open. Anything else is left out; a text the browser sends is never the
 * tag. Pure.
 *
 * panel[:<screen file>][ <#kind:id>], studio[:<page id>],
 * canvas[:<file id>], workspace, dashboard.
 *
 * @param string     $origin
 * @param string     $screen  the panel screen's file
 * @param array|null $record  kind, id; null for none
 * @param array      $screens ws_talk_place_screens()
 * @return string '' for no place
 */
function ws_talk_place_tag($origin, $screen, $record, $screens)
{
    $origins = ws_talk_place_origins();

    if (!is_string($origin) || !isset($origins[$origin])) {
        return '';
    }

    $kind = is_array($record) ? (string) ($record['kind'] ?? '') : '';
    $id = is_array($record) ? (int) ($record['id'] ?? 0) : 0;
    $record = preg_match('/^[a-z_]{1,30}$/', $kind) && ($id > 0);
    $tag = $origin;

    if ($origin === 'panel') {
        $tag .= (is_string($screen) && isset($screens[$screen])) ? ':' . $screen : '';
        $tag .= $record ? ' <#' . $kind . ':' . $id . '>' : '';
    } elseif (($origins[$origin] !== '') && $record && ($kind === $origins[$origin])) {
        $tag .= ':' . $id;
    }

    return (strlen($tag) <= WS_TALK_PLACE_MAX) ? $tag : $origin;
}

/**
 * A place tag split into its parts, null for a text that is not one. Pure.
 *
 * @param mixed $tag
 * @return array|null origin, screen, kind, id (the record, '' and 0 for none)
 */
function ws_talk_place_parse($tag)
{
    if (!is_string($tag) || (strlen($tag) > WS_TALK_PLACE_MAX)
        || !preg_match('/^(panel|studio|canvas|workspace|dashboard)(?::([a-z0-9_]+\.php|[1-9][0-9]{0,9}))?(?: <#([a-z_]{1,30}):([1-9][0-9]{0,9})>)?$/', $tag, $match)) {
        return null;
    }

    $origin = $match[1];
    $detail = (string) ($match[2] ?? '');
    $own = ws_talk_place_origins()[$origin];
    $file = (bool) preg_match('/\.php$/', $detail);

    // A screen is the panel's, an id the studio's or the canvas's; only the
    // panel names a record by its tag.
    if ((($detail !== '') && ($file !== ($origin === 'panel'))) || (($own === '') && ($detail !== '') && !$file)
        || (!empty($match[3]) && ($origin !== 'panel'))) {
        return null;
    }

    if ($own !== '') {
        return array('origin' => $origin, 'screen' => '', 'kind' => ($detail !== '') ? $own : '', 'id' => (int) $detail);
    }

    return array('origin' => $origin, 'screen' => $detail, 'kind' => (string) ($match[3] ?? ''), 'id' => (int) ($match[4] ?? 0));
}

/**
 * A place tag as ws_message_send() keeps it: '' for a text that is not one.
 * Pure.
 *
 * @param mixed $tag
 * @return string
 */
function ws_talk_place_clean($tag)
{
    return ws_talk_place_parse($tag) ? (string) $tag : '';
}

/**
 * What the asker may open of a record a place names: its label as the
 * record tags show it, or null when the kind is not theirs or the record is
 * gone or out of their reach.
 *
 * @param array  $viewer ws_viewer()
 * @param string $kind
 * @param int    $id
 * @return string|null
 */
function ws_talk_place_record($viewer, $kind, $id)
{
    $types = ws_ref_types($viewer);

    if (!isset($types[$kind]) || ((int) $id <= 0)) {
        return null;
    }

    $row = ws_refs_resolve($viewer, array(array('sigil' => '#', 'type' => $kind, 'id' => (int) $id)))[$kind . ':' . (int) $id] ?? null;

    if (!is_array($row) || empty($row['known']) || !empty($row['gone']) || (trim((string) ($row['label'] ?? '')) === '')) {
        return null;
    }

    return trim((string) $row['label']);
}

/**
 * The place of a line sent from a screen (ws_send): what the screen says it
 * is (place, place_screen, place_kind, place_id), kept only where the
 * server knows it, the record only when the asker may open it.
 *
 * @param array $viewer  ws_viewer()
 * @param array $request
 * @return string the tag, '' for none
 */
function ws_talk_place_for($viewer, $request)
{
    $origin = is_string($request['place'] ?? null) ? $request['place'] : '';
    $origins = ws_talk_place_origins();

    if (!isset($origins[$origin])) {
        return '';
    }

    $kind = ($origins[$origin] !== '') ? $origins[$origin] : (is_string($request['place_kind'] ?? null) ? $request['place_kind'] : '');
    $id = (is_scalar($request['place_id'] ?? null) && preg_match('/^[1-9][0-9]{0,9}$/', (string) $request['place_id'])) ? (int) $request['place_id'] : 0;
    $screens = ($origin === 'panel') ? ws_talk_place_screens() : array();

    // The panel names a record of a screen of its own (pg_assistant_panel_kinds()).
    $record = (($kind !== '') && ($id > 0) && (($origin !== 'panel') || pg_assistant_panel_subject_of($kind, $id))
        && (ws_talk_place_record($viewer, $kind, $id) !== null)) ? array('kind' => $kind, 'id' => $id) : null;

    return ws_talk_place_tag($origin, is_string($request['place_screen'] ?? null) ? $request['place_screen'] : '', $record, $screens);
}

/**
 * The words a place line shows. A record the viewer may open is named by
 * its label after its kind ("Order · 1042"), one they may not by its kind
 * alone; the Studio and the canvas name their page or file after
 * themselves ("Studio · Home page"). Pure but for lang().
 *
 * @param array  $place       ws_talk_place_parse()
 * @param string $screen_name the panel screen's name, '' for none
 * @param string $kind_name   the record kind's name for the viewer, '' when not theirs
 * @param string $label       the record's label, '' when the viewer may not open it
 * @return string
 */
function ws_talk_place_words($place, $screen_name, $kind_name, $label)
{
    $record = ($label !== '') ? $label : $kind_name;

    switch ((string) ($place['origin'] ?? '')) {
        case 'workspace':
            return lang('Workspace');

        case 'dashboard':
            return lang('Dashboard');

        case 'studio':
            return lang('Studio') . (($record !== '') ? ' · ' . $record : '');

        case 'canvas':
            return lang('Artifact Canvas') . (($record !== '') ? ' · ' . $record : '');
    }

    if ((string) ($place['kind'] ?? '') !== '') {
        if (($kind_name !== '') && ($label !== '')) {
            return $kind_name . ' · ' . $label;
        }

        if ($kind_name !== '') {
            return $kind_name;
        }
    }

    return ($screen_name !== '') ? $screen_name : lang('Panel');
}

/**
 * The words a place line shows for this viewer ("Orders", "Studio · Home
 * page"): the record read with their rights, its kind alone when they may
 * no longer open it. '' for a line with no place.
 *
 * @param string $tag    ws_messages.asked_place
 * @param array  $viewer ws_viewer()
 * @return string
 */
function ws_talk_place_label($tag, $viewer)
{
    $place = ws_talk_place_parse($tag);

    if (!$place) {
        return '';
    }

    $kind_name = '';
    $label = '';

    if ($place['kind'] !== '') {
        $kind_name = (string) (ws_ref_types($viewer)[$place['kind']]['label'] ?? '');
        $label = ($kind_name !== '') ? (string) ws_talk_place_record($viewer, $place['kind'], $place['id']) : '';
    }

    $english = ($place['screen'] !== '') ? (string) (ws_talk_place_screens()[$place['screen']] ?? '') : '';

    return ws_talk_place_words($place, ($english !== '') ? lang($english) : '', $kind_name, $label);
}

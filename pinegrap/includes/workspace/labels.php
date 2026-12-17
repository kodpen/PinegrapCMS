<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - task labels. A label is a name in one of eight tones that
 * tasks carry, several a task (WS_TASK_LABELS_MAX at most). A label is the
 * team's (ws_labels.channel_id 0), offered on every task, or one channel's
 * own, offered on that channel's tasks only. A team label is made and
 * changed by who manages the Workspace settings, a channel's by who manages
 * the channel; whoever may change a task sets its labels. An archived label
 * stays on the tasks that carry it and leaves the pickers; it is never
 * deleted, so nothing a task carries disappears from under it.
 *
 * Labels are not the @ and # tags of a message or a task's tagged records:
 * on screen they are always "Labels".
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The most labels the team keeps (archived ones not counted). */
if (!defined('WS_LABELS_TEAM_MAX')) {
    define('WS_LABELS_TEAM_MAX', 50);
}

/** The most labels one channel keeps of its own (archived ones not counted). */
if (!defined('WS_LABELS_CHANNEL_MAX')) {
    define('WS_LABELS_CHANNEL_MAX', 30);
}

/** The most labels one task carries. */
if (!defined('WS_TASK_LABELS_MAX')) {
    define('WS_TASK_LABELS_MAX', 10);
}

/** The longest name of a label, in characters (ws_labels.name). */
if (!defined('WS_LABEL_NAME_MAX')) {
    define('WS_LABEL_NAME_MAX', 40);
}

/**
 * Has the database the label tables (2026.11.0, 11.0.309)?
 *
 * @return bool
 */
function ws_labels_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = function_exists('pg_schema_has') && pg_schema_has('ws_labels', 'tone') && pg_schema_has('ws_task_labels', 'label_id');
    }

    return $ready;
}

/**
 * The eight tones of the look a label is drawn in, in the pickers' order.
 *
 * @return string[]
 */
function ws_label_tones()
{
    return array('gray', 'blue', 'teal', 'green', 'amber', 'orange', 'rose', 'violet');
}

/**
 * A tone's dot colour, for a screen that has no tone class of its own (the
 * label rows of the Site Settings). Unknown tones are gray.
 *
 * @param string $tone
 * @return string #rrggbb
 */
function ws_label_tone_colour($tone)
{
    $colours = array(
        'gray'   => '#90a4ae',
        'blue'   => '#64b5f6',
        'teal'   => '#4dd0e1',
        'green'  => '#81c784',
        'amber'  => '#ffd54f',
        'orange' => '#ffb74d',
        'rose'   => '#e57373',
        'violet' => '#9575cd',
    );

    return $colours[(string) $tone] ?? $colours['gray'];
}

/**
 * A tone's name as the screens read it.
 *
 * @param string $tone
 * @return string
 */
function ws_label_tone_label($tone)
{
    switch ((string) $tone) {
        case 'blue':
            return lang('Blue');
        case 'teal':
            return lang('Teal');
        case 'green':
            return lang('Green');
        case 'amber':
            return lang('Amber');
        case 'orange':
            return lang('Orange');
        case 'rose':
            return lang('Rose');
        case 'violet':
            return lang('Violet');
        default:
            return lang('Gray');
    }
}

/**
 * The first labels offered while the channel and the team have none: six
 * names in the panel's language at that moment, each with its tone. A chip
 * pressed makes an ordinary channel label of it.
 *
 * @return array[] name, tone
 */
function ws_label_starter_set()
{
    return array(
        array('name' => lang('Design'), 'tone' => 'blue'),
        array('name' => lang('Content'), 'tone' => 'violet'),
        array('name' => lang('Store'), 'tone' => 'green'),
        array('name' => lang('Customer'), 'tone' => 'amber'),
        array('name' => lang('Idea'), 'tone' => 'teal'),
        array('name' => lang('Problem'), 'tone' => 'rose'),
    );
}

/**
 * Whether the first labels are offered: the team and the channel hold no
 * label at all, archived ones counted, and the reader may make one in the
 * channel. Pure.
 *
 * @param int  $labels   the team's and the channel's labels, archived ones too
 * @param bool $can_make whether the reader may make a label in the channel
 * @return bool
 */
function ws_label_starter_offered($labels, $can_make)
{
    return ((int) $labels === 0) && (bool) $can_make;
}

/**
 * A label's name as it is kept: no control characters, spaces run together,
 * trimmed. Pure.
 *
 * @param mixed $name
 * @return string
 */
function ws_label_name_clean($name)
{
    if (!is_scalar($name)) {
        return '';
    }

    $name = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string) $name);

    return trim((string) preg_replace('/\s+/u', ' ', (string) $name));
}

/**
 * Whether two label names are one, case not counted: lower cased by the
 * general rule (IDEA is idea) or by the Turkish one, where the capital of i
 * is İ and the capital of ı is I (İADE is iade, IŞIK is ışık).
 * mb_strtolower() alone turns İ into i and a combining dot, and I into i.
 * Letters are not folded beyond case: kır and kir stay two names. Pure.
 *
 * @param string $a
 * @param string $b
 * @return bool
 */
function ws_label_names_same($a, $b)
{
    $turkish = function ($text) {
        return mb_strtolower(str_replace(array('İ', 'I'), array('i', 'ı'), (string) $text), 'UTF-8');
    };

    return (mb_strtolower((string) $a, 'UTF-8') === mb_strtolower((string) $b, 'UTF-8'))
        || ($turkish($a) === $turkish($b));
}

/**
 * Whether one of the given names is this name by ws_label_names_same(). Pure.
 *
 * @param string $name
 * @param mixed  $names string[] the other labels' names
 * @return bool
 */
function ws_label_name_in_use($name, $names)
{
    if (!is_array($names)) {
        return false;
    }

    foreach ($names as $other) {
        if (ws_label_names_same((string) $other, (string) $name)) {
            return true;
        }
    }

    return false;
}

/**
 * The first tone none of the given labels uses, or the first tone when all
 * are taken: what a new label starts with. Pure.
 *
 * @param string[] $used
 * @return string
 */
function ws_label_next_tone($used)
{
    foreach (ws_label_tones() as $tone) {
        if (!in_array($tone, (array) $used, true)) {
            return $tone;
        }
    }

    return 'gray';
}

/**
 * The sentence for a refused label write.
 *
 * @param string $error a code ws_label_fields_check() and ws_label_check() give
 * @param int    $channel_id the label's place
 * @return string
 */
function ws_label_error_text($error, $channel_id = 0)
{
    switch ((string) $error) {
        case 'name_empty':
            return lang('Write the label\'s name.');
        case 'name_too_long':
            return lang(array('string' => 'A label\'s name has {var:1} characters at most.', 'vars' => WS_LABEL_NAME_MAX));
        case 'name_taken':
            return lang('A label of the same place already has this name.');
        case 'tone_invalid':
            return lang('Choose one of the eight tones.');
        case 'limit_reached':
            return ((int) $channel_id > 0)
                ? lang(array('string' => 'A channel keeps {var:1} labels of its own at most. Move one to the archive first.', 'vars' => WS_LABELS_CHANNEL_MAX))
                : lang(array('string' => 'The team keeps {var:1} labels at most. Move one to the archive first.', 'vars' => WS_LABELS_TEAM_MAX));
        case 'not_allowed':
            return ((int) $channel_id > 0)
                ? lang('Only who manages the channel makes and changes its labels.')
                : lang('Only who manages the Workspace settings makes and changes the team\'s labels.');
        case 'not_ready':
            return lang('Labels need the software update to finish first.');
        default:
            return lang('The label could not be saved.');
    }
}

/**
 * Checks a label's fields. Pure: what the database knows is handed in.
 *
 * @param array      $data   name, tone (each optional on a change)
 * @param array|null $label  the label changed, null for a new one
 * @param string[]   $taken  the names the other labels of the same place carry
 * @param int        $active how many active labels the place has now
 * @param int        $limit  how many it may have
 * @return array ok, error, field, sets
 */
function ws_label_fields_check($data, $label, $taken, $active, $limit)
{
    $fail = function ($error, $field) {
        return array('ok' => false, 'error' => $error, 'field' => $field, 'sets' => array());
    };

    $sets = array();

    if (($label === null) || array_key_exists('name', (array) $data)) {
        $name = ws_label_name_clean($data['name'] ?? '');

        if ($name === '') {
            return $fail('name_empty', 'name');
        }

        if (mb_strlen($name, 'UTF-8') > WS_LABEL_NAME_MAX) {
            return $fail('name_too_long', 'name');
        }

        if (ws_label_name_in_use($name, (array) $taken)) {
            return $fail('name_taken', 'name');
        }

        $sets['name'] = $name;
    }

    if (($label === null) || array_key_exists('tone', (array) $data)) {
        $tone = is_scalar($data['tone'] ?? null) ? strtolower(trim((string) $data['tone'])) : '';

        if (($tone === '') && ($label === null)) {
            $tone = 'gray';
        }

        if (!in_array($tone, ws_label_tones(), true)) {
            return $fail('tone_invalid', 'tone');
        }

        $sets['tone'] = $tone;
    }

    if (($label === null) && ((int) $active >= (int) $limit)) {
        return $fail('limit_reached', '');
    }

    return array('ok' => true, 'error' => '', 'field' => '', 'sets' => $sets);
}

/**
 * How many labels a place keeps at most.
 *
 * @param int $channel_id 0 for the team
 * @return int
 */
function ws_label_limit($channel_id)
{
    return ((int) $channel_id > 0) ? WS_LABELS_CHANNEL_MAX : WS_LABELS_TEAM_MAX;
}

/**
 * May this person make and change the labels of a place: the team's with the
 * Workspace settings right, a channel's when they manage the channel.
 *
 * @param array $viewer ws_viewer()
 * @param int   $channel_id 0 for the team
 * @return bool
 */
function ws_label_can_manage($viewer, $channel_id)
{
    if (empty($viewer['member'])) {
        return false;
    }

    if ((int) $channel_id <= 0) {
        return !empty($viewer['settings']);
    }

    $channel = ws_channel((int) $channel_id);

    return is_array($channel) && ws_can_manage_channel($viewer, $channel);
}

/**
 * May this person see the labels of a place: every member the team's, a
 * channel's who reads the channel.
 *
 * @param array $viewer
 * @param int   $channel_id
 * @return bool
 */
function ws_label_can_read($viewer, $channel_id)
{
    if (empty($viewer['member'])) {
        return false;
    }

    if ((int) $channel_id <= 0) {
        return true;
    }

    $channel = ws_channel((int) $channel_id);

    return is_array($channel) && ws_can_read_channel($viewer, $channel);
}

/**
 * One label.
 *
 * @param int $label_id
 * @return array|null
 */
function ws_label($label_id)
{
    if (!ws_labels_ready() || ((int) $label_id <= 0)) {
        return null;
    }

    $row = db_item("SELECT * FROM ws_labels WHERE id = '" . (int) $label_id . "'");

    return is_array($row) ? $row : null;
}

/**
 * The labels of one place in their order.
 *
 * @param int  $channel_id 0 for the team's
 * @param bool $archived   true: the archived ones too, after the others
 * @return array[]
 */
function ws_labels_rows($channel_id, $archived = false)
{
    if (!ws_labels_ready()) {
        return array();
    }

    return (array) db_items("SELECT * FROM ws_labels WHERE channel_id = '" . (int) $channel_id . "'"
        . ($archived ? '' : " AND archived_at = 0")
        . " ORDER BY (archived_at > 0), position, id");
}

/**
 * A label as the screens and the API read it.
 *
 * @param array      $label  ws_labels row
 * @param array|null $viewer adds can_change for this person
 * @return array
 */
function ws_label_present($label, $viewer = null)
{
    $out = array(
        'id'         => (int) $label['id'],
        'name'       => (string) $label['name'],
        'tone'       => in_array((string) $label['tone'], ws_label_tones(), true) ? (string) $label['tone'] : 'gray',
        'scope'      => ((int) $label['channel_id'] > 0) ? 'channel' : 'team',
        'channel_id' => ((int) $label['channel_id'] > 0) ? (int) $label['channel_id'] : null,
        'position'   => (int) $label['position'],
        'archived'   => ((int) $label['archived_at'] > 0),
    );

    if ($viewer !== null) {
        $out['can_change'] = ws_label_can_manage($viewer, (int) $label['channel_id']);
    }

    return $out;
}

/**
 * Checks a label to make or change, without writing.
 *
 * @param array      $viewer
 * @param array      $data       name, tone
 * @param array|null $label      null for a new one
 * @param int        $channel_id the place of a new one (0 the team)
 * @return array ok, status, error, field, sets, channel_id
 */
function ws_label_check($viewer, $data, $label = null, $channel_id = 0)
{
    $channel_id = ($label !== null) ? (int) $label['channel_id'] : (int) $channel_id;
    $fail = function ($status, $error, $field = '') use ($channel_id) {
        return array('ok' => false, 'status' => $status, 'error' => $error, 'field' => $field, 'sets' => array(), 'channel_id' => $channel_id);
    };

    if (!ws_labels_ready()) {
        return $fail(503, 'not_ready');
    }

    if (!ws_label_can_manage($viewer, $channel_id)) {
        return $fail(403, 'not_allowed');
    }

    $taken = array();
    $active = 0;

    foreach (ws_labels_rows($channel_id, true) as $row) {
        if (($label !== null) && ((int) $row['id'] === (int) $label['id'])) {
            continue;
        }

        $taken[] = (string) $row['name'];

        if ((int) $row['archived_at'] === 0) {
            $active++;
        }
    }

    $check = ws_label_fields_check($data, $label, $taken, $active, ws_label_limit($channel_id));

    if (!$check['ok']) {
        return $fail(($check['error'] === 'limit_reached') ? 409 : (($check['error'] === 'name_taken') ? 409 : 422), $check['error'], $check['field']);
    }

    return array('ok' => true, 'status' => 200, 'error' => '', 'field' => '', 'sets' => $check['sets'], 'channel_id' => $channel_id);
}

/**
 * Makes or changes a label.
 *
 * @param array      $viewer
 * @param array      $data
 * @param array|null $label
 * @param int        $channel_id the place of a new one
 * @return array ws_label_check()'s shape, with id
 */
function ws_label_save($viewer, $data, $label = null, $channel_id = 0)
{
    $check = ws_label_check($viewer, $data, $label, $channel_id);

    if (!$check['ok']) {
        return $check + array('id' => 0);
    }

    $sets = $check['sets'];

    if ($label === null) {
        $position = (int) db_value("SELECT MAX(position) FROM ws_labels WHERE channel_id = '" . (int) $check['channel_id'] . "'") + 1;

        $inserted = db("INSERT INTO ws_labels (channel_id, name, tone, position, archived_at, created_by, created_at)
            VALUES ('" . (int) $check['channel_id'] . "', '" . e($sets['name']) . "', '" . e($sets['tone']) . "', '" . $position . "', 0, '" . (int) $viewer['id'] . "', '" . time() . "')");
        $new_id = ($inserted === false) ? 0 : (int) mysqli_insert_id(db::$con);

        // A refused insert has no id: a caller that took it as saved would
        // put label 0 on tasks (a board import) or answer a missing label.
        if ($new_id <= 0) {
            return array('ok' => false, 'status' => 500, 'error' => 'save_failed', 'field' => '') + $check + array('id' => 0);
        }

        ws_board_changed_announce($check['channel_id'], 'label', 'created', $new_id, $viewer['id']);

        return $check + array('id' => $new_id);
    }

    $parts = array();

    foreach ($sets as $field => $value) {
        $parts[] = $field . " = '" . e($value) . "'";
    }

    if (!empty($parts)) {
        if (db("UPDATE ws_labels SET " . implode(', ', $parts) . " WHERE id = '" . (int) $label['id'] . "'") === false) {
            return array('ok' => false, 'status' => 500, 'error' => 'save_failed', 'field' => '') + $check + array('id' => (int) $label['id']);
        }

        ws_board_changed_announce($label['channel_id'], 'label', 'updated', $label['id'], $viewer['id']);
    }

    return $check + array('id' => (int) $label['id']);
}

/**
 * Moves a label to the archive, or brings it back. Its tasks keep it either
 * way; bringing it back counts against the place's limit.
 *
 * @param array $viewer
 * @param array $label
 * @param bool  $archive
 * @param bool  $write false: check only
 * @return array ok, status, error, field, channel_id
 */
function ws_label_archive($viewer, $label, $archive = true, $write = true)
{
    $channel_id = (int) $label['channel_id'];
    $fail = function ($status, $error) use ($channel_id) {
        return array('ok' => false, 'status' => $status, 'error' => $error, 'field' => '', 'channel_id' => $channel_id);
    };

    if (!ws_labels_ready()) {
        return $fail(503, 'not_ready');
    }

    if (!ws_label_can_manage($viewer, $channel_id)) {
        return $fail(403, 'not_allowed');
    }

    $archived = ((int) $label['archived_at'] > 0);

    if (!$archive && $archived) {
        $active = (int) db_value("SELECT COUNT(*) FROM ws_labels WHERE channel_id = '" . $channel_id . "' AND archived_at = 0");

        if ($active >= ws_label_limit($channel_id)) {
            return $fail(409, 'limit_reached');
        }

        // The same name rule as a label made or renamed: the column's lower case leaves
        // İade and iade two names, so both could be offered side by side.
        $taken = (array) db_values("SELECT name FROM ws_labels WHERE channel_id = '" . $channel_id . "' AND archived_at = 0
            AND id <> '" . (int) $label['id'] . "'");

        if (ws_label_name_in_use((string) $label['name'], $taken)) {
            return $fail(409, 'name_taken');
        }
    }

    if ($write && ($archive !== $archived)) {
        if (db("UPDATE ws_labels SET archived_at = '" . ($archive ? time() : 0) . "' WHERE id = '" . (int) $label['id'] . "'") === false) {
            return $fail(500, 'save_failed');
        }

        ws_board_changed_announce($channel_id, 'label', $archive ? 'archived' : 'restored', $label['id'], $viewer['id']);
    }

    return array('ok' => true, 'status' => 200, 'error' => '', 'field' => '', 'channel_id' => $channel_id);
}

/**
 * The labels a person may put on a task of a channel: the team's, then the
 * channel's own, active ones only, each in its order.
 *
 * @param array $viewer
 * @param int   $channel_id 0: the team's alone
 * @return array[] ws_labels rows
 */
function ws_labels_offered($viewer, $channel_id)
{
    $rows = ws_labels_rows(0);

    if (((int) $channel_id > 0) && ws_label_can_read($viewer, $channel_id)) {
        $rows = array_merge($rows, ws_labels_rows($channel_id));
    }

    return $rows;
}

/**
 * The labels of a page of tasks in one query: the team's first, then the
 * channel's, each in its order; archived ones too, as the tasks keep them.
 *
 * @param int[] $task_ids
 * @return array task id => array[] id, name, tone, scope, channel_id, archived; every task asked for is there
 */
function ws_task_labels_map($task_ids)
{
    $out = array();

    foreach ((array) $task_ids as $task_id) {
        if ((int) $task_id > 0) {
            $out[(int) $task_id] = array();
        }
    }

    if (empty($out) || !ws_labels_ready()) {
        return $out;
    }

    foreach ((array) db_items("SELECT tl.task_id, l.id, l.channel_id, l.name, l.tone, l.position, l.archived_at
        FROM ws_task_labels tl
        INNER JOIN ws_labels l ON l.id = tl.label_id
        WHERE tl.task_id IN (" . implode(',', array_keys($out)) . ")
        ORDER BY (l.channel_id > 0), l.position, l.id") as $row) {
        $present = ws_label_present($row);
        unset($present['position']);
        $out[(int) $row['task_id']][] = $present;
    }

    return $out;
}

/**
 * The ids of a task's labels.
 *
 * @param int $task_id
 * @return int[]
 */
function ws_task_label_ids($task_id)
{
    if (!ws_labels_ready()) {
        return array();
    }

    return array_map('intval', (array) db_values("SELECT label_id FROM ws_task_labels WHERE task_id = '" . (int) $task_id . "' ORDER BY label_id"));
}

/**
 * Checks the labels asked for a task. Pure: the labels named are handed in.
 * A label must be the team's or the task's channel's; an archived one may
 * only stay where it already is.
 *
 * @param mixed   $asked      the label ids asked for (the whole new set)
 * @param array[] $labels     id => ws_labels row of every label asked for that exists
 * @param int[]   $current    the task's label ids now
 * @param int     $channel_id the task's channel
 * @return array ok, error, ids (unique, in the order asked)
 */
function ws_task_labels_pick($asked, $labels, $current, $channel_id)
{
    $fail = function ($error) {
        return array('ok' => false, 'error' => $error, 'ids' => array());
    };

    if (!is_array($asked)) {
        return $fail('labels_invalid');
    }

    $ids = array();

    foreach ($asked as $id) {
        if (!is_scalar($id) || !preg_match('/^\d+$/', trim((string) $id)) || ((int) $id <= 0)) {
            return $fail('labels_invalid');
        }

        $id = (int) $id;

        if (in_array($id, $ids, true)) {
            continue;
        }

        $label = $labels[$id] ?? null;

        if (!is_array($label)) {
            return $fail('label_unknown');
        }

        if (((int) $label['channel_id'] > 0) && ((int) $label['channel_id'] !== (int) $channel_id)) {
            return $fail('label_elsewhere');
        }

        if (((int) $label['archived_at'] > 0) && !in_array($id, array_map('intval', (array) $current), true)) {
            return $fail('label_archived');
        }

        $ids[] = $id;
    }

    if (count($ids) > WS_TASK_LABELS_MAX) {
        return $fail('labels_too_many');
    }

    return array('ok' => true, 'error' => '', 'ids' => $ids);
}

/**
 * The labels a task keeps when it moves to another channel: the team's and
 * the new channel's own; another channel's label is offered only there, so
 * it leaves with the move. Pure.
 *
 * @param array[] $labels     the task's labels: id, channel_id (0 or null the team's)
 * @param int     $channel_id the channel the task moves to (0 none)
 * @return int[] label ids, in the order given
 */
function ws_task_labels_kept_in($labels, $channel_id)
{
    $ids = array();

    foreach ((array) $labels as $label) {
        $own = (int) ($label['channel_id'] ?? 0);

        if (($own === 0) || ($own === (int) $channel_id)) {
            $ids[] = (int) $label['id'];
        }
    }

    return $ids;
}

/**
 * The sentence for refused task labels.
 *
 * @param string $error ws_task_labels_pick()'s
 * @return string
 */
function ws_task_labels_error_text($error)
{
    switch ((string) $error) {
        case 'labels_too_many':
            return lang(array('string' => 'A task carries {var:1} labels at most.', 'vars' => WS_TASK_LABELS_MAX));
        case 'label_elsewhere':
            return lang('A channel\'s own label goes only on that channel\'s tasks.');
        case 'label_archived':
            return lang('An archived label cannot be put on a task.');
        case 'label_unknown':
            return lang('One of the labels does not exist.');
        case 'not_ready':
            return lang('Labels need the software update to finish first.');
        default:
            return lang('The labels must be a list of label ids.');
    }
}

/**
 * The labels asked for that a person may name on a task: a channel's label
 * of a channel they cannot read counts as missing, unless the task carries
 * it already (who may change a task without reading its channel, as one of
 * its people, keeps the labels on it). Pure but for the callback.
 *
 * @param array[]  $rows     ws_labels rows asked for
 * @param int[]    $current  the task's label ids now
 * @param callable $can_read channel id => bool
 * @return array id => row
 */
function ws_task_labels_known($rows, $current, $can_read)
{
    $current = array_map('intval', (array) $current);
    $out = array();

    foreach ((array) $rows as $row) {
        $id = (int) $row['id'];

        if (((int) $row['channel_id'] > 0) && !in_array($id, $current, true) && !$can_read((int) $row['channel_id'])) {
            continue;
        }

        $out[$id] = $row;
    }

    return $out;
}

/**
 * Checks the labels asked for a task against the database: called by
 * ws_task_update_check() when its data carries labels.
 *
 * @param array $viewer
 * @param array $task
 * @param mixed $asked label ids
 * @return array ok, error (a sentence), code, ids
 */
function ws_task_labels_check($viewer, $task, $asked)
{
    if (!ws_labels_ready()) {
        return array('ok' => false, 'error' => ws_task_labels_error_text('not_ready'), 'code' => 'not_ready', 'ids' => array());
    }

    $wanted = array();

    foreach ((array) $asked as $id) {
        if (is_scalar($id) && ((int) $id > 0)) {
            $wanted[] = (int) $id;
        }
    }

    $labels = array();
    $current = ws_task_label_ids($task['id']);

    if (!empty($wanted)) {
        $labels = ws_task_labels_known((array) db_items("SELECT * FROM ws_labels WHERE id IN (" . implode(',', array_unique($wanted)) . ")"), $current, function ($channel_id) use ($viewer) {
            return ws_label_can_read($viewer, $channel_id);
        });
    }

    $pick = ws_task_labels_pick($asked, $labels, $current, (int) $task['channel_id']);

    return array('ok' => $pick['ok'], 'error' => $pick['ok'] ? '' : ws_task_labels_error_text($pick['error']), 'code' => $pick['error'], 'ids' => $pick['ids']);
}

/**
 * Writes a task's labels: the whole set, as ws_task_labels_check() let it
 * through. Announces workspace.task.labels_changed when anything changed.
 *
 * @param array $task
 * @param int[] $ids
 * @return array added, removed (label ids)
 */
function ws_task_labels_write($task, $ids)
{
    $task_id = (int) $task['id'];
    $current = ws_task_label_ids($task_id);
    $ids = array_values(array_unique(array_map('intval', (array) $ids)));
    $added = array_values(array_diff($ids, $current));
    $removed = array_values(array_diff($current, $ids));

    if (!empty($removed)) {
        db("DELETE FROM ws_task_labels WHERE task_id = '" . $task_id . "' AND label_id IN (" . implode(',', $removed) . ")");
    }

    foreach ($added as $label_id) {
        db("INSERT IGNORE INTO ws_task_labels (task_id, label_id) VALUES ('" . $task_id . "', '" . (int) $label_id . "')");
    }

    if (!empty($added) || !empty($removed)) {
        db("UPDATE ws_tasks SET updated_at = '" . time() . "' WHERE id = '" . $task_id . "'");

        $now = ws_task($task_id);

        if (is_array($now) && function_exists('pg_announce')) {
            pg_announce('workspace.task.labels_changed', ws_task_event_payload($now, ws_task_assignee_ids($task_id)) + array(
                'labels'  => $ids,
                'added'   => $added,
                'removed' => $removed,
            ));
        }
    }

    return array('added' => $added, 'removed' => $removed);
}

/**
 * How many tasks carry each label, in one query.
 *
 * @param int[] $label_ids
 * @return array label id => count
 */
function ws_label_task_counts($label_ids)
{
    $ids = array_values(array_filter(array_map('intval', (array) $label_ids)));

    if (empty($ids) || !ws_labels_ready()) {
        return array();
    }

    $out = array();

    foreach ((array) db_items("SELECT label_id, COUNT(*) AS n FROM ws_task_labels WHERE label_id IN (" . implode(',', $ids) . ") GROUP BY label_id") as $row) {
        $out[(int) $row['label_id']] = (int) $row['n'];
    }

    return $out;
}

/**
 * A label's line in the Site Settings: its tone, then how many tasks carry
 * it ("Blue · 3 tasks", "Gray · On no task").
 *
 * @param string $tone
 * @param int    $tasks
 * @return string
 */
function ws_settings_label_line($tone, $tasks)
{
    if ((int) $tasks === 0) {
        $count = lang('On no task');
    } elseif ((int) $tasks === 1) {
        $count = lang('On 1 task');
    } else {
        $count = lang(array('string' => 'On {var:1} tasks', 'vars' => (int) $tasks));
    }

    return ws_label_tone_label($tone) . ' · ' . $count;
}

/**
 * A team label's row in Team and working hours: the tone's tile, the name,
 * "In the archive" on an archived one, its line, and the actions handed in.
 *
 * @param array  $label   ws_labels row
 * @param int    $tasks   how many tasks carry it
 * @param string $actions HTML
 * @return string HTML
 */
function ws_settings_label_row_html($label, $tasks, $actions)
{
    return '
        <div class="pg-list-row ws-settings-row">
            <span class="pg-icon-tile" style="--pg-tone: ' . h(ws_label_tone_colour($label['tone'])) . '" aria-hidden="true"><i class="bi bi-tag"></i></span>
            <div class="pg-list-row-main">
                <div class="pg-list-row-head pg-list-row-head-wrap"><span class="pg-list-row-title">' . h($label['name']) . '</span>'
                    . (((int) $label['archived_at'] > 0) ? '<span class="pg-pill pg-tone-gray">' . h(lang('In the archive')) . '</span>' : '') . '</div>
                <div class="pg-list-row-text">' . h(ws_settings_label_line($label['tone'], $tasks)) . '</div>
            </div>
            <div class="d-flex align-items-center gap-1 align-self-center">' . $actions . '
            </div>
        </div>';
}

/**
 * A team label's drawer in Team and working hours: Name, Tone and the Save
 * button, a named submit button (ws_label_save = the label id, 0 for a new
 * one) joining the settings form by its id, as a department's drawer does.
 *
 * @param array|null $label
 * @param string     $tone      a new label's tone
 * @param string     $form      the settings form's id
 * @param bool       $in_dialog
 * @return string HTML (pg_settings_drawer())
 */
function ws_settings_label_drawer($label, $tone, $form, $in_dialog)
{
    $id = $label ? (int) $label['id'] : 0;
    $prefix = 'ws_l' . $id;
    $current = $label ? (string) $label['tone'] : (string) $tone;
    $options = '';

    foreach (ws_label_tones() as $choice) {
        $options .= '<option value="' . h($choice) . '"' . (($choice === $current) ? ' selected' : '') . '>' . h(ws_label_tone_label($choice)) . '</option>';
    }

    $body = '
            <div class="row g-3 mb-5">
                <div class="col">
                    <label class="pg-field-label" for="' . $prefix . '_name">' . h(lang('Name')) . '</label>
                    <input class="pg-input pg-input-sm" type="text" name="ws_label[' . $id . '][name]" id="' . $prefix . '_name" maxlength="' . (int) WS_LABEL_NAME_MAX . '" form="' . h($form) . '" value="' . h($label ? $label['name'] : '') . '">
                </div>
                <div class="col-auto">
                    <label class="pg-field-label" for="' . $prefix . '_tone">' . h(lang('Tone')) . '</label>
                    <select class="pg-input pg-input-sm" name="ws_label[' . $id . '][tone]" id="' . $prefix . '_tone" form="' . h($form) . '">' . $options . '</select>
                </div>
            </div>
            <p class="pg-field-help">' . h(lang('A team label is offered on the tasks of every channel. A channel\'s own labels are made in its task drawer.')) . '</p>
            <button type="submit" name="ws_label_save" value="' . $id . '" form="' . h($form) . '" class="pg-button pg-button-fill pg-button-sm"><i class="bi bi-check2" aria-hidden="true"></i>' . h($label ? lang('Save') : lang('Make the label')) . '</button>';

    return pg_settings_drawer('pgset-ws-label-' . $id, $label ? h($label['name']) : h(lang('New label')), $body, $in_dialog);
}

/**
 * The tone classes a label chip and dot are drawn with (backend.src.css,
 * .ws-lb-tone-*). Unknown tones are gray. Pure.
 *
 * @param string $tone
 * @return string
 */
function ws_label_tone_class($tone)
{
    return 'ws-lb-tone-' . (in_array((string) $tone, ws_label_tones(), true) ? (string) $tone : 'gray');
}

/**
 * How a row of label chips is cut: the first ones shown, and the names of
 * the rest that a gray "+n" chip lists in its title. Pure.
 *
 * @param array[] $labels id, name, tone, in the order they are drawn
 * @param int     $max    how many chips at most before "+n"
 * @return array shown (array[]), rest (string[] names)
 */
function ws_label_chips_cut($labels, $max = 3)
{
    $labels = array_values(array_filter((array) $labels, 'is_array'));
    $max = max(1, (int) $max);

    if (count($labels) <= $max) {
        return array('shown' => $labels, 'rest' => array());
    }

    $rest = array();

    foreach (array_slice($labels, $max) as $label) {
        $rest[] = (string) ($label['name'] ?? '');
    }

    return array('shown' => array_slice($labels, 0, $max), 'rest' => $rest);
}

/**
 * A task's labels as the tone dots of a narrow place (My Tasks' row, the
 * Planning Board, the Work Calendar): name and tone of the first three, in
 * the order they are drawn. Pure.
 *
 * @param array[] $labels ws_task_labels_map() entries
 * @param int     $max    how many dots at most
 * @return array[] name, tone
 */
function ws_label_dots($labels, $max = 3)
{
    $out = array();

    foreach (ws_label_chips_cut($labels, $max)['shown'] as $label) {
        $out[] = array(
            'name' => (string) ($label['name'] ?? ''),
            'tone' => in_array((string) ($label['tone'] ?? ''), ws_label_tones(), true) ? (string) $label['tone'] : 'gray',
        );
    }

    return $out;
}

/**
 * The tone dots of every task of a page, in one query.
 *
 * @param int[] $task_ids
 * @return array task id => ws_label_dots()
 */
function ws_task_label_dots_map($task_ids)
{
    $out = array();

    foreach (ws_task_labels_map($task_ids) as $task_id => $labels) {
        $out[$task_id] = ws_label_dots($labels);
    }

    return $out;
}

/**
 * A label's name as a chip shows it: cut at 16 characters with three dots.
 * Pure.
 *
 * @param string $name
 * @return string
 */
function ws_label_chip_name($name)
{
    $name = (string) $name;

    return (mb_strlen($name, 'UTF-8') > 16) ? rtrim(mb_substr($name, 0, 16, 'UTF-8')) . '…' : $name;
}

/**
 * A task's labels as tone chips, three at most and a gray "+n" chip whose
 * title lists the rest: the channel's task card message.
 *
 * @param array[] $labels ws_task_labels_map() entries
 * @return string HTML, '' without labels
 */
function ws_task_label_chips_html($labels)
{
    $cut = ws_label_chips_cut($labels, 3);

    if (empty($cut['shown'])) {
        return '';
    }

    $html = '';

    foreach ($cut['shown'] as $label) {
        $html .= '<span class="ws-lb-chip ' . h(ws_label_tone_class($label['tone'] ?? '')) . '" title="' . h($label['name'] ?? '') . '">' . h(ws_label_chip_name($label['name'] ?? '')) . '</span>';
    }

    if (!empty($cut['rest'])) {
        $html .= '<span class="ws-lb-chip ws-lb-more" title="' . h(implode(', ', $cut['rest'])) . '">+' . count($cut['rest']) . '</span>';
    }

    return '<div class="ws-lb-chips" aria-label="' . h(lang('Labels')) . '">' . $html . '</div>';
}

/**
 * Keeps the tasks a "Label" filter lets through. Pure.
 *
 * @param array[] $tasks briefs or board cards, each with labels
 * @param int     $label a label id; -1 the tasks without a label; 0 all
 * @return array[]
 */
function ws_tasks_for_label($tasks, $label)
{
    $label = (int) $label;

    if ($label === 0) {
        return array_values((array) $tasks);
    }

    return array_values(array_filter((array) $tasks, function ($task) use ($label) {
        $ids = array();

        foreach ((array) ($task['labels'] ?? array()) as $item) {
            $ids[] = (int) (is_array($item) ? ($item['id'] ?? 0) : $item);
        }

        return ($label < 0) ? empty($ids) : in_array($label, $ids, true);
    }));
}

/**
 * A task's labels after a card is dropped on the Board's "By label": the
 * label of the column it came from taken off, the new column's put on (0
 * for "No label" on either side). Pure.
 *
 * @param int[] $current the task's label ids now
 * @param int   $add
 * @param int   $remove
 * @return int[]
 */
function ws_task_labels_moved($current, $add, $remove)
{
    $ids = array();

    foreach ((array) $current as $id) {
        if (((int) $id > 0) && ((int) $id !== (int) $remove) && !in_array((int) $id, $ids, true)) {
            $ids[] = (int) $id;
        }
    }

    if (((int) $add > 0) && !in_array((int) $add, $ids, true)) {
        $ids[] = (int) $add;
    }

    return $ids;
}

/**
 * The Board's "By label" columns: one a label offered on the channel's
 * tasks (the team's, then the channel's, each in its order), then "No
 * label". A task with two labels stands in both; a task none of whose
 * labels has a column (an archived one only) stands in "No label". Pure but
 * for the words.
 *
 * @param array[] $labels the labels offered (ws_label_present() shape)
 * @param array[] $cards  ws_channel_board_task_card() cards, with labels
 * @return array[] key, title, icon, drop, add, items, more, label
 */
function ws_channel_board_label_columns($labels, $cards)
{
    $columns = array();
    $offered = array();

    foreach ((array) $labels as $label) {
        $offered[(int) $label['id']] = true;
    }

    foreach ((array) $labels as $label) {
        $id = (int) $label['id'];

        $columns[] = array(
            'key'   => 'label:' . $id,
            'title' => (string) $label['name'],
            'icon'  => 'bi-tag',
            'drop'  => $id,
            'add'   => array('labels' => array($id)),
            'items' => ws_tasks_for_label($cards, $id),
            'more'  => 0,
            'label' => array('id' => $id, 'tone' => (string) $label['tone']),
        );
    }

    $none = array_values(array_filter((array) $cards, function ($card) use ($offered) {
        foreach ((array) ($card['labels'] ?? array()) as $item) {
            if (isset($offered[(int) (is_array($item) ? ($item['id'] ?? 0) : $item)])) {
                return false;
            }
        }

        return true;
    }));

    $columns[] = array(
        'key'   => 'label:0',
        'title' => lang('No label'),
        'icon'  => 'bi-tag',
        'drop'  => 0,
        'add'   => array('labels' => array()),
        'items' => $none,
        'more'  => 0,
        'label' => array('id' => 0, 'tone' => 'gray'),
    );

    return $columns;
}

/**
 * The labels a task drawer's picker and the screens' "Label" filters offer:
 * the team's and the channel's, active ones in their order, each with
 * can_change; whether the person may make one for the team and for the
 * channel, and the tone a new label starts with.
 *
 * @param array $viewer
 * @param int   $channel_id 0: the team's alone (My Tasks)
 * @return array team, channel (array[]), can_team, can_channel, tone, max,
 *               task_max, empty (no label at all), starter (the first labels
 *               offered, ws_label_starter_set(), or none)
 */
function ws_labels_panel_list($viewer, $channel_id)
{
    $channel_id = ((int) $channel_id > 0) && ws_label_can_read($viewer, (int) $channel_id) ? (int) $channel_id : 0;
    $team = array();
    $own = array();
    $tones = array();
    $ever = 0;

    // Archived labels are read too: they count against "no label at all"
    // and a starter name could clash with one.
    foreach (ws_labels_rows(0, true) as $row) {
        $ever++;

        if ((int) $row['archived_at'] === 0) {
            $team[] = ws_label_present($row, $viewer);
            $tones[] = (string) $row['tone'];
        }
    }

    if ($channel_id > 0) {
        foreach (ws_labels_rows($channel_id, true) as $row) {
            $ever++;

            if ((int) $row['archived_at'] === 0) {
                $own[] = ws_label_present($row, $viewer);
                $tones[] = (string) $row['tone'];
            }
        }
    }

    $can_channel = ws_labels_ready() && ($channel_id > 0) && ws_label_can_manage($viewer, $channel_id);

    return array(
        'ready'       => ws_labels_ready(),
        'team'        => $team,
        'channel'     => $own,
        'can_team'    => ws_labels_ready() && ws_label_can_manage($viewer, 0),
        'can_channel' => $can_channel,
        'tone'        => ws_label_next_tone($tones),
        'tones'       => ws_label_tones(),
        'task_max'    => WS_TASK_LABELS_MAX,
        'name_max'    => WS_LABEL_NAME_MAX,
        'empty'       => ($ever === 0),
        'starter'     => ws_label_starter_offered($ever, $can_channel) ? ws_label_starter_set() : array(),
    );
}

/**
 * The words the label chips, the drawer's "Labels" picker and the "Label"
 * filters need (assets/js/workspace_task_labels.js).
 *
 * @return array key => text
 */
function ws_labels_js_strings()
{
    $strings = array(
        'lb_labels'       => lang('Labels'),
        'lb_label'        => lang('Label'),
        'lb_every'        => lang('Every label'),
        'lb_none'         => lang('No label'),
        'lb_search'       => lang('Search or make a label'),
        'lb_team'         => lang('Team'),
        'lb_channel'      => lang('This channel'),
        'lb_make'         => ws_js_template('Make a label “{var:1}”', 1),
        'lb_make_ok'      => lang('Make the label'),
        'lb_save'         => lang('Save'),
        'lb_name'         => lang('Name'),
        'lb_tone'         => lang('Tone'),
        'lb_where'        => lang('Where it is offered'),
        'lb_edit'         => ws_js_template('Change the label “{var:1}”', 1),
        'lb_archive'      => lang('Move to the archive'),
        'lb_archived'     => lang('In the archive'),
        'lb_nothing'      => lang('No label matches.'),
        'lb_drop'         => ws_js_template('Drop here: gets the label “{var:1}”', 1),
        'lb_drop_none'    => lang('Drop here: no label'),
        'lb_start'        => lang('No labels yet. Start with these:'),
        'lb_none_yet'     => lang('No labels yet.'),
        'lb_add_all'      => lang('Add all six'),
        'lb_add_one'      => ws_js_template('Make the label “{var:1}”', 1),
        'lb_make_labels'  => lang('Make labels'),
    );

    foreach (ws_label_tones() as $tone) {
        $strings['lb_tone_' . $tone] = ws_label_tone_label($tone);
    }

    return $strings;
}

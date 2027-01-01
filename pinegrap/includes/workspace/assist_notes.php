<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - working notes of the flow box "Complete with an assistant"
 * (kind assist).
 *
 * A box with "Keep working notes" on (`notes`, ws_step_assist_normalize())
 * keeps one memory entry in its report channel, "Working notes · <box>",
 * found by its tags (WS_ASSIST_NOTES_TAG and ws_assist_notes_key()) and
 * made at the first note. A job writes it with the tool note_for_next_time
 * (a note of WS_ASSIST_NOTE_MAX characters; WS_ASSIST_NOTES_MAX notes, the
 * oldest dropped) and every job of the box reads it last with its memory
 * (ws_assist_notes_with()). A note of a job whose words the channel is not
 * told (ws_assist_told_channel()) stays with the box instead, in the job's
 * config `kept_notes`: only the box's next jobs for the same person read it,
 * and the box shows it to whoever is told that job's words
 * (assets/js/workspace_flow_assist_notes.js).
 *
 * A job that ends with a proposal a person dismissed asks its assistant
 * once for one rule in a sentence (Pinegrap AI and model assistants, after
 * the response has gone). The done card shows it with "Add to memory": only
 * a decider of the job adds it to the notes; nothing is written without it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The characters of one note.
define('WS_ASSIST_NOTE_MAX', 500);

// The notes an entry keeps; past it the oldest is dropped.
define('WS_ASSIST_NOTES_MAX', 20);

// The notes one job may write, so one job does not push out every other.
define('WS_ASSIST_NOTES_PER_JOB', 5);

// The tag every working notes entry carries.
define('WS_ASSIST_NOTES_TAG', 'working-notes');

/**
 * A note as kept: one line, inner spaces folded, WS_ASSIST_NOTE_MAX
 * characters at most; '' for none. Pure.
 *
 * @param mixed $text
 * @return string
 */
function ws_assist_notes_line($text)
{
    return mb_substr(trim((string) preg_replace('/\s+/u', ' ', (string) $text)), 0, WS_ASSIST_NOTE_MAX);
}

/**
 * The notes of an entry's text, oldest first: each line, its leading dash
 * taken off (a person may edit the entry and type a line without one). Pure.
 *
 * @param string $text
 * @return string[]
 */
function ws_assist_notes_lines($text)
{
    $out = array();

    foreach (preg_split('/\n/u', str_replace("\r\n", "\n", (string) $text)) as $line) {
        $line = ws_assist_notes_line(preg_replace('/^\s*[-*]\s+/u', '', (string) $line));

        if ($line !== '') {
            $out[] = $line;
        }
    }

    return $out;
}

/**
 * The entry's text with a note added last: the same note again moves to
 * the end, past WS_ASSIST_NOTES_MAX notes or $max characters the oldest
 * are dropped. Pure.
 *
 * @param string $text the entry's text
 * @param string $note
 * @param int    $max  the entry's text limit
 * @return string
 */
function ws_assist_notes_add($text, $note, $max = 4000)
{
    $lines = ws_assist_notes_lines($text);
    $note = ws_assist_notes_line($note);

    if ($note !== '') {
        $lines = array_values(array_filter($lines, function ($line) use ($note) {
            return $line !== $note;
        }));
        $lines[] = $note;
    }

    $lines = array_slice($lines, -WS_ASSIST_NOTES_MAX);
    $join = function ($lines) {
        return implode("\n", array_map(function ($line) {
            return '- ' . $line;
        }, $lines));
    };

    while ((count($lines) > 1) && (mb_strlen($join($lines)) > (int) $max)) {
        array_shift($lines);
    }

    return $join($lines);
}

/**
 * The tag that finds a box's entry in its report channel: one a box of a
 * flow, short enough for a memory tag. Pure.
 *
 * @param int    $flow_id
 * @param string $node_id
 * @return string
 */
function ws_assist_notes_key($flow_id, $node_id)
{
    return 'notes-' . substr(md5((int) $flow_id . ':' . (string) $node_id), 0, 12);
}

/**
 * The entry's title: "Working notes · <box name>". Pure but for lang().
 *
 * @param string $box the box's name
 * @return string
 */
function ws_assist_notes_title($box)
{
    $head = lang('Working notes');
    $box = trim((string) preg_replace('/\s+/u', ' ', (string) $box));

    return ($box === '') ? $head : mb_substr($head . ' · ' . $box, 0, 150);
}

/**
 * Whether a memory entry is the working notes of a box. Pure.
 *
 * @param array $row ws_channel_memory (tags)
 * @return bool
 */
function ws_assist_notes_is($row)
{
    return in_array(WS_ASSIST_NOTES_TAG, ws_memory_tags((string) ($row['tags'] ?? '')), true);
}

/**
 * A memory entry's name in the job record: the notes as "Working notes (N)",
 * any other by its title. Pure but for lang().
 *
 * @param array $row ws_channel_memory
 * @return string
 */
function ws_assist_notes_read_title($row)
{
    if (!ws_assist_notes_is($row)) {
        return (string) ($row['title'] ?? '');
    }

    return lang('Working notes') . ' (' . count(ws_assist_notes_lines((string) ($row['text'] ?? ''))) . ')';
}

/**
 * The tool that writes a note, the last of a job's tools. Pure.
 *
 * @return array
 */
function ws_assist_notes_tool()
{
    return array('type' => 'function', 'function' => array(
        'name'        => 'note_for_next_time',
        'description' => 'Keep one short note for the next jobs of this box: what you learned about the site that will save the next job work (a source that is out of date, a term to use). Not a summary of this job. Up to ' . WS_ASSIST_NOTE_MAX . ' characters; the box keeps the last ' . WS_ASSIST_NOTES_MAX . ' notes.',
        'parameters'  => array('type' => 'object', 'properties' => (object) array(
            'note' => array('type' => 'string', 'description' => 'One or two sentences in the site\'s language.'),
        ), 'required' => array('note')),
    ));
}

/**
 * The box's entry in its report channel, live, or null.
 *
 * @param array $job ws_assist_jobs
 * @return array|null
 */
function ws_assist_notes_entry($job)
{
    if (!function_exists('ws_memory_ready') || !ws_memory_ready()) {
        return null;
    }

    $key = ws_assist_notes_key((int) $job['flow_id'], (string) $job['node_id']);
    $rows = (array) db_items("SELECT * FROM ws_channel_memory WHERE channel_id = '" . (int) $job['channel_id'] . "' AND " . ws_memory_shared_sql() . " AND FIND_IN_SET('" . e($key) . "', REPLACE(tags, ' ', ''))
        AND (expires_at = 0 OR expires_at > '" . time() . "') ORDER BY id LIMIT 5");

    foreach ($rows as $row) {
        if (in_array($key, ws_memory_tags((string) $row['tags']), true)) {
            return $row;
        }
    }

    return null;
}

/**
 * Writes a note into the box's entry, making it at the first note, as the
 * person or application given; the entry's channel note says who.
 *
 * @param array  $job
 * @param string $note
 * @param array  $viewer whose right to write the channel's memory is asked
 * @param string $kind   user | app
 * @param int    $id
 * @return array ok, error, count (the notes kept)
 */
function ws_assist_notes_write($job, $note, $viewer, $kind, $id)
{
    $note = ws_assist_notes_line($note);
    $channel = ws_channel((int) $job['channel_id']);

    if ($note === '') {
        return array('ok' => false, 'error' => lang('Write the note.'), 'count' => 0);
    }

    if (!$channel || !function_exists('ws_memory_ready') || !ws_memory_ready()) {
        return array('ok' => false, 'error' => lang('The report channel keeps no memory.'), 'count' => 0);
    }

    // Two jobs of one box write one after the other, or the later would lose
    // the earlier one's note. GET_LOCK names belong to the whole database
    // server, hence the database.
    $lock = "CONCAT('pg_ws_notes_', MD5(CONCAT(DATABASE(), ':', '" . e(ws_assist_notes_key((int) $job['flow_id'], (string) $job['node_id'])) . "')))";
    db_value("SELECT GET_LOCK(" . $lock . ", 10)");
    $held = 0;

    try {
        $current = ws_assist_notes_entry($job);

        // A person may be saving the same entry on the Memory screen: read it
        // again once theirs is written.
        if ($current) {
            $held = (int) $current['id'];
            ws_memory_in_hand($held);
            $current = ws_assist_notes_entry($job);
        }

        $config = json_decode((string) $job['config'], true);
        $text = ws_assist_notes_add($current ? (string) $current['text'] : '', $note, WS_MEMORY_TEXT_MAX);
        $input = array('text' => $text);

        if (!$current) {
            $input += array(
                'title' => ws_assist_notes_title((string) ($config['box_title'] ?? '')),
                'tags'  => array(WS_ASSIST_NOTES_TAG, ws_assist_notes_key((int) $job['flow_id'], (string) $job['node_id'])),
            );
        }

        $checked = ws_memory_check($viewer, $channel, $input, $current);

        if (!$checked['ok']) {
            return array('ok' => false, 'error' => $checked['error'], 'count' => 0);
        }

        // What the channel is not told is not written where all of it reads.
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_told.php');
        $now = ws_assist_job((int) $job['id']) ?: $job;

        if (!ws_assist_told_channel($now)) {
            return array('ok' => true, 'error' => '', 'count' => ws_assist_notes_keep($now, $note));
        }

        ws_memory_save((int) $channel['id'], $checked['values'], $kind, (int) $id, $current);

        return array('ok' => true, 'error' => '', 'count' => count(ws_assist_notes_lines($text)));
    } finally {
        if ($held > 0) {
            ws_memory_in_hand($held, false);
        }

        db_value("SELECT RELEASE_LOCK(" . $lock . ")");
    }
}

/**
 * The notes kept with a box, the oldest first, each with the job that wrote
 * it.
 *
 * @param int    $flow_id
 * @param string $node_id
 * @param int    $actor_id the person the flow ran for, 0 for anybody
 * @return array[] note, job (ws_assist_jobs)
 */
function ws_assist_notes_kept($flow_id, $node_id, $actor_id = 0)
{
    $kept = array();

    foreach ((array) db_items("SELECT id, flow_id, run_id, step_id, node_id, channel_id, actor_id, assistant, config, created_at FROM ws_assist_jobs
        WHERE flow_id = '" . (int) $flow_id . "' AND node_id = '" . e((string) $node_id) . "'" . (((int) $actor_id > 0) ? " AND actor_id = '" . (int) $actor_id . "'" : '') . "
        AND config LIKE '%\"kept_notes\":%' ORDER BY id") as $job) {
        foreach ((array) (json_decode((string) $job['config'], true)['kept_notes'] ?? array()) as $note) {
            $kept[] = array('note' => (string) $note, 'job' => $job);
        }
    }

    return $kept;
}

/**
 * Takes a note away from the job that keeps it.
 *
 * @param int    $job_id
 * @param string $note   '' for all of them
 * @return bool
 */
function ws_assist_notes_kept_drop($job_id, $note = '')
{
    return ws_assist_config_change((int) $job_id, function ($config) use ($note) {
        $left = ($note === '') ? array() : array_values(array_diff((array) ($config['kept_notes'] ?? array()), array($note)));
        unset($config['kept_notes']);

        return $left ? ($config + array('kept_notes' => $left)) : $config;
    });
}

/**
 * Keeps a note with the box: the same note again moves to the end, past
 * WS_ASSIST_NOTES_MAX the oldest goes.
 *
 * @param array  $job
 * @param string $note
 * @return int the notes kept
 */
function ws_assist_notes_keep($job, $note)
{
    $kept = ws_assist_notes_kept((int) $job['flow_id'], (string) $job['node_id'], (int) $job['actor_id']);
    $same = array_filter($kept, function ($one) use ($note) {
        return $one['note'] === $note;
    });
    $others = array_diff_key($kept, $same);

    foreach (array_merge($same, array_slice($others, 0, max(0, count($others) + 1 - WS_ASSIST_NOTES_MAX))) as $one) {
        ws_assist_notes_kept_drop((int) $one['job']['id'], $one['note']);
    }

    ws_assist_config_change((int) $job['id'], function ($config) use ($note) {
        $config['kept_notes'] = array_merge((array) ($config['kept_notes'] ?? array()), array($note));

        return $config;
    });

    return min(WS_ASSIST_NOTES_MAX, count($others) + 1);
}

/**
 * Drops every note kept with the boxes of a flow, as it goes to another
 * person: what was read for the one before is not theirs.
 *
 * @param int $flow_id
 */
function ws_assist_notes_kept_forget($flow_id)
{
    if (!function_exists('ws_assist_ready') || !ws_assist_ready()) {
        return;
    }

    foreach ((array) db_values("SELECT id FROM ws_assist_jobs WHERE flow_id = '" . (int) $flow_id . "' AND config LIKE '%\"kept_notes\":%'") as $job_id) {
        ws_assist_notes_kept_drop((int) $job_id);
    }
}

/**
 * The panel action ws_flow_assist_notes: the notes kept with a box, those of
 * the jobs whose words this person is told, and with `job_id` and `note` that
 * one deleted first.
 *
 * @param array $viewer
 * @param array $request flow_id, node_id, job_id, note
 * @return array ok, error, notes (job_id, note, at)
 */
function ws_assist_notes_kept_action($viewer, $request)
{
    $flow = ws_flow_for($viewer, (int) ($request['flow_id'] ?? 0));

    if (!$flow) {
        return array('ok' => false, 'error' => lang('That flow could not be found.'), 'notes' => array());
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_told.php');
    $notes = array();
    $told = array();

    foreach (ws_assist_notes_kept((int) $flow['id'], ws_flow_line($request['node_id'] ?? '', 32)) as $one) {
        $id = (int) $one['job']['id'];
        $told += array($id => ws_assist_told($viewer, $one['job']));

        if (!$told[$id]) {
            continue;
        }

        if (($id === (int) ($request['job_id'] ?? 0)) && ($one['note'] === (string) ($request['note'] ?? ''))) {
            ws_assist_notes_kept_drop($id, $one['note']);
            continue;
        }

        $notes[] = array('job_id' => $id, 'note' => $one['note'], 'at' => ws_flow_time($one['job']['created_at']));
    }

    return array('ok' => true, 'error' => '', 'notes' => $notes);
}

/**
 * The tool note_for_next_time of a job (from ws_assist_tool_run()): the box
 * keeps notes, the job has written fewer than WS_ASSIST_NOTES_PER_JOB; the
 * note goes in as the assistant's application, else the flow's person.
 *
 * @param array $job
 * @param array $args note
 * @return array what the model is told
 */
function ws_assist_notes_run($job, $args)
{
    if (empty(ws_assist_job_settings($job)['notes'])) {
        return array('error' => 'This box keeps no working notes. Go on without them.');
    }

    $written = count(array_filter(ws_assist_log_lines((string) $job['log']), function ($line) {
        return (string) $line['kind'] === 'note';
    }));

    if ($written >= WS_ASSIST_NOTES_PER_JOB) {
        return array('error' => 'This job has kept ' . WS_ASSIST_NOTES_PER_JOB . ' notes already. Go on.');
    }

    $channel = ws_channel((int) $job['channel_id']);
    $writer = $channel ? ws_assist_card_writer($job, $channel, (string) $job['assistant']) : null;
    $note = ws_assist_notes_line($args['note'] ?? '');
    $kept = ws_assist_notes_write($job, $note, ws_ai_viewer((int) $job['actor_id']), $writer ? 'app' : 'user', $writer ? (int) $writer['app_id'] : (int) $job['actor_id']);

    if (!$kept['ok']) {
        return array('error' => $kept['error']);
    }

    ws_assist_notes_carry((int) $job['id']);
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/outside_words.php');

    if (!ws_outside_words_read($job)) {
        ws_assist_notes_vouch((int) $job['id'], $note);
    }

    ws_assist_log((int) $job['id'], 'note', array('note' => mb_substr($note, 0, 160)));

    return array('ok' => true, 'note' => 'Kept for the next jobs of this box (' . $kept['count'] . ' notes).');
}

/**
 * Marks a job that keeps a note after it read private material
 * (content_rules.php): the note may repeat it to the next jobs of the box.
 *
 * @param int $job_id
 */
function ws_assist_notes_carry($job_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/content_rules.php');

    ws_assist_config_change((int) $job_id, function ($config) {
        return empty($config['read_private']) ? $config : array('note_private' => 1) + $config;
    });
}

/**
 * Whether the box's working notes may repeat private material: a job of the
 * box kept one after it read some, since the entry was made.
 *
 * @param array $job   ws_assist_jobs, the one that reads them
 * @param array $entry ws_assist_notes_entry()
 * @return bool
 */
function ws_assist_notes_private($job, $entry)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/content_rules.php');

    return (bool) db_value("SELECT id FROM ws_assist_jobs WHERE flow_id = '" . (int) $job['flow_id'] . "' AND node_id = '" . e((string) $job['node_id']) . "'
        AND id <> '" . (int) $job['id'] . "' AND updated_at >= '" . (int) $entry['created_at'] . "' AND config LIKE '%\"note_private\":1%' LIMIT 1");
}

/**
 * Whose memory a note kept with a box may repeat: its job's report channel's,
 * and what that job was given (assist_readers.php). Pure.
 *
 * @param array $job ws_assist_jobs, the one that wrote it
 * @return int[] channel ids, 0 for the general memory
 */
function ws_assist_notes_kept_of($job)
{
    return array_values(array_unique(array_map('intval', array_merge((array) (json_decode((string) $job['config'], true)['memory_of'] ?? array()), array($job['channel_id'])))));
}

/**
 * Keeps with a job that a note it wrote holds no words from outside
 * (outside_words.php): the job knew none as it wrote, or a person added it.
 *
 * @param int    $job_id
 * @param string $note
 */
function ws_assist_notes_vouch($job_id, $note)
{
    ws_assist_config_change((int) $job_id, function ($config) use ($note) {
        $config['notes_inside'] = array_values(array_unique(array_merge((array) ($config['notes_inside'] ?? array()), array(md5(ws_assist_notes_line($note))))));

        return $config;
    });
}

/**
 * Whether every one of a box's notes is known to hold no words from outside.
 * One no job of the box vouches for (its job knew such words, is gone, or
 * the line was written on the Memory tab) counts as outside.
 *
 * @param array    $job   ws_assist_jobs, of the box
 * @param string[] $notes
 * @return bool
 */
function ws_assist_notes_inside($job, $notes)
{
    $open = array_fill_keys(array_map('md5', array_map('ws_assist_notes_line', (array) $notes)), true);

    if ($open) {
        foreach ((array) db_items("SELECT config FROM ws_assist_jobs WHERE flow_id = '" . (int) $job['flow_id'] . "' AND node_id = '" . e((string) $job['node_id']) . "'
            AND config LIKE '%\"notes_inside\":%' ORDER BY id DESC LIMIT 500") as $row) {
            $open = array_diff_key($open, array_flip((array) (json_decode((string) $row['config'], true)['notes_inside'] ?? array())));
        }
    }

    return !$open;
}

/**
 * The memory entries a job reads, the box's working notes last while the
 * box keeps them and the person the flow runs for may read them.
 *
 * @param array[] $entries ws_assist_memory_entries()
 * @param array   $job
 * @param array   $actor
 * @return array[] id, channel_id, title, text
 */
function ws_assist_notes_with($entries, $job, $actor)
{
    $entries = (array) $entries;

    if (!is_array($job) || empty(ws_assist_job_settings($job)['notes'])) {
        return $entries;
    }

    $row = ws_assist_notes_entry($job);
    $given = ($row && ws_memory_can_read($actor, $row)) ? ws_assist_notes_lines((string) $row['text']) : array();

    if ($row && !in_array((int) $row['id'], array_map('intval', array_column($entries, 'id')), true) && ws_memory_can_read($actor, $row)) {
        if (ws_assist_notes_private($job, $row)) {
            ws_content_rules_job_mark((int) $job['id']);
        }

        $entries[] = array('id' => (int) $row['id'], 'channel_id' => (int) $row['channel_id'], 'title' => (string) $row['title'], 'text' => (string) $row['text']);
    }

    // The notes kept with the box carry what their jobs read: who is told
    // this job's words is asked for those too.
    $kept = ws_assist_notes_kept((int) $job['flow_id'], (string) $job['node_id'], (int) $job['actor_id']);
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_readers.php');
    $places = $kept ? ws_assist_job_places($job) : array();
    // Handed over only where the channel its job reported to and the memory
    // that job read may be opened by everybody who reads what this one writes.
    $kept = array_filter($kept, function ($one) use ($places) {
        return ws_assist_read_open(ws_assist_notes_kept_of($one['job']), $places);
    });

    if ($kept) {
        ws_assist_memory_note((int) $job['id'], array_merge(...array_values(array_map(function ($one) {
            return ws_assist_notes_kept_of($one['job']);
        }, $kept))));
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_told.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/content_rules.php');
        $reads = array();

        foreach ($kept as $one) {
            // So does the mark of a private read (content_rules.php).
            if (ws_content_rules_job_private($one['job'])) {
                ws_content_rules_job_mark((int) $job['id']);
            }

            $reads = array_merge($reads, (array) (json_decode((string) $one['job']['config'], true)['read'] ?? array('other')));
        }

        ws_assist_told_keep($job, array_values(array_unique($reads)));
        $entries[] = array('id' => 0, 'channel_id' => (int) $job['channel_id'], 'title' => ws_assist_notes_title(''), 'text' => implode("\n", array_map(function ($one) {
            return '- ' . $one['note'];
        }, $kept)));
    }

    // A note that may repeat words from outside makes this job know them.
    if (!ws_assist_notes_inside($job, array_merge($given, array_column($kept, 'note')))) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/outside_words.php');
        ws_outside_words_mark($job);
    }

    return $entries;
}

/**
 * The assistant's answer as a rule: its first line, unquoted, one note
 * long; '' when it gave none. Pure.
 *
 * @param string $text
 * @return string
 */
function ws_assist_notes_rule_text($text)
{
    $lines = preg_split('/\n/u', trim((string) $text));
    // Quotes are taken off as characters: trim()'s list works on bytes and
    // would cut a last letter that shares a byte with a curly quote.
    $rule = (string) preg_replace('/^[\s"\'“”«»]+|[\s"\'“”«»]+$/u', '', (string) ($lines[0] ?? ''));

    if (($rule === '') || (strtoupper(rtrim($rule, '.')) === 'NONE')) {
        return '';
    }

    return ws_assist_notes_line($rule);
}

/**
 * The rule a job's log offers: the last one offered, whether it was added
 * and by whom; null for none. Pure.
 *
 * @param array[] $lines ws_assist_log_lines()
 * @return array|null rule, added, by
 */
function ws_assist_notes_rule_offer($lines)
{
    $offer = null;

    foreach ((array) $lines as $line) {
        $kind = (string) ($line['kind'] ?? '');

        if ($kind === 'rule_offered') {
            $offer = array('rule' => (string) ($line['values']['rule'] ?? ''), 'added' => false, 'by' => 0);
        } elseif (($kind === 'rule_added') && $offer) {
            $offer['added'] = true;
            $offer['by'] = (int) ($line['values']['by'] ?? 0);
        }
    }

    return ($offer && ($offer['rule'] !== '')) ? $offer : null;
}

/**
 * Whether a person adds the rule to the working notes: one who decides on
 * the job's dismissals (ws_assist_decider_is()). Pure.
 *
 * @param array $deciders   ws_step_assist_deciders_normalize()
 * @param int   $viewer_id
 * @param int   $actor_id   the person the flow runs for
 * @param bool  $writes     the person writes in the report channel
 * @param bool  $may_change the person may change a dismissed record
 * @param bool  $staff
 * @return bool
 */
function ws_assist_notes_rule_may($deciders, $viewer_id, $actor_id, $writes, $may_change, $staff)
{
    return ws_assist_decider_is($deciders, $viewer_id, $actor_id, $writes, $may_change, $staff, 'dismiss');
}

/**
 * Whether this person decides on one of the proposals people dismissed.
 *
 * @param array $viewer
 * @param array $job
 * @return bool
 */
function ws_assist_notes_decider($viewer, $job)
{
    $settings = ws_assist_job_settings($job);

    foreach ((array) db_items("SELECT * FROM ws_ai_changes WHERE assist_job_id = '" . (int) $job['id'] . "' AND status = 'dismissed' AND decided_by > 0 ORDER BY id LIMIT 20") as $change) {
        if (ws_assist_decider_may($viewer, $job, $settings, $change, 'dismiss')) {
            return true;
        }
    }

    return false;
}

/**
 * The rule the done card shows to this reader, or null.
 *
 * @param array  $viewer
 * @param array  $job
 * @param string $state ws_assist_card_state()
 * @return array|null rule, added, may
 */
function ws_assist_notes_card_rule($viewer, $job, $state)
{
    if ($state !== 'done') {
        return null;
    }

    $offer = ws_assist_notes_rule_offer(ws_assist_log_lines((string) $job['log']));

    if (!$offer) {
        return null;
    }

    return $offer + array('may' => !$offer['added'] && ws_assist_notes_decider($viewer, $job));
}

/**
 * The card's box "Make your dismissal a rule?" with the rule and "Add to
 * memory" for a decider; once added, a quiet line says so. Pure but for
 * lang().
 *
 * @param array|null $rule ws_assist_notes_card_rule()
 * @return string
 */
function ws_assist_notes_card_html($rule)
{
    if (!is_array($rule) || ((string) $rule['rule'] === '')) {
        return '';
    }

    $button = (!empty($rule['may']) && empty($rule['added']))
        ? '<button type="button" class="pg-button pg-button-quiet pg-button-sm" data-ws-assist="rule-add">' . h(lang('Add to memory')) . '</button>'
        : (!empty($rule['added']) ? '<span class="pg-pill pg-tone-teal">' . h(lang('Added to memory')) . '</span>' : '');

    return '<div class="ws-assist-rule" role="note"><i class="bi bi-lightbulb ws-assist-rule-mark" aria-hidden="true"></i>'
        . '<div class="ws-assist-rule-text"><span>' . h(lang('Make your dismissal a rule?')) . '</span>'
        . '<span>"' . h((string) $rule['rule']) . '"</span></div>' . $button . '</div>';
}

/**
 * "Add to memory" on the done card: a decider adds the rule offered to the
 * box's working notes, as themselves, once.
 *
 * @param array $viewer
 * @param int   $job_id
 * @return array ok, error
 */
function ws_assist_notes_rule_add($viewer, $job_id)
{
    $job = ws_assist_job((int) $job_id);
    $offer = $job ? ws_assist_notes_rule_offer(ws_assist_log_lines((string) $job['log'])) : null;

    if (!$offer) {
        return array('ok' => false, 'error' => lang('That rule could not be found.'));
    }

    if ($offer['added']) {
        return array('ok' => false, 'error' => lang('The rule is in the working notes already.'));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_told.php');

    if (!ws_assist_notes_decider($viewer, $job) || !ws_assist_told($viewer, $job)) {
        return array('ok' => false, 'error' => lang('Only who decides on this job\'s proposals adds its rule.'));
    }

    $kept = ws_assist_notes_write($job, $offer['rule'], $viewer, 'user', (int) $viewer['id']);

    if (!$kept['ok']) {
        return array('ok' => false, 'error' => $kept['error']);
    }

    // A person read the rule and added it.
    ws_assist_notes_vouch((int) $job['id'], $offer['rule']);
    ws_assist_log((int) $job['id'], 'rule_added', array('by' => (int) $viewer['id']));

    return array('ok' => true, 'error' => '');
}

/**
 * At a job's end (ws_assist_job_settle()): with a proposal a person
 * dismissed and the box keeping notes, its assistant is asked for a rule
 * once the response has gone. Pinegrap AI and model assistants answer in
 * one call; Claude is not asked.
 *
 * @param array $job
 */
function ws_assist_notes_ask_later($job)
{
    $assistant = (string) ($job['assistant'] ?? '');

    if ((($assistant !== 'ai') && (strpos($assistant, 'model:') !== 0)) || empty(ws_assist_job_settings($job)['notes'])
        || !db_value("SELECT id FROM ws_ai_changes WHERE assist_job_id = '" . (int) $job['id'] . "' AND status = 'dismissed' AND decided_by > 0 LIMIT 1")) {
        return;
    }

    $job_id = (int) $job['id'];

    register_shutdown_function(function () use ($job_id) {
        pg_finish_request();

        if (function_exists('ignore_user_abort')) {
            pg_ignore_user_abort(true);
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_later.php');
        ws_ai_later_do('rule', $job_id, function () use ($job_id) {
            ws_assist_notes_ask($job_id);
        });
    });
}

/**
 * A line for each change of a job a person dismissed. The rule made of them
 * is kept for every reader of the notes, so no contact value is told.
 *
 * @param int $job_id
 * @return string[]
 */
function ws_assist_notes_dismissed($job_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/contact_values_card.php');
    $rows = array();

    foreach ((array) db_items("SELECT c.record_type, c.record_id, c.fields, c.reason, i.title FROM ws_ai_changes c
        LEFT JOIN ws_assist_items i ON i.job_id = c.assist_job_id AND i.record_type = c.record_type AND i.record_id = c.record_id
        WHERE c.assist_job_id = '" . (int) $job_id . "' AND c.status = 'dismissed' AND c.decided_by > 0 ORDER BY c.id LIMIT 10") as $change) {
        $fields = (string) json_encode(ws_contact_values_change_fields($change, true), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
        $why = ws_contact_values_masked($change['reason']);
        $rows[] = '- ' . trim(ws_contact_values_masked($change['title'] ?? '')) . ' (' . $change['record_type'] . ' #' . (int) $change['record_id'] . '): '
            . mb_substr($fields, 0, 400) . (($why !== '') ? ' · why: ' . mb_substr($why, 0, 200) : '');
    }

    return $rows;
}

/**
 * Asks a job's assistant for one rule from what people dismissed and keeps
 * it in the log as rule_offered; nothing is written to the notes.
 *
 * @param int $job_id
 */
function ws_assist_notes_ask($job_id)
{
    $job = ws_assist_job((int) $job_id);

    if (!$job || ws_assist_notes_rule_offer(ws_assist_log_lines((string) $job['log']))) {
        return;
    }

    $rows = ws_assist_notes_dismissed((int) $job['id']);

    if (empty($rows)) {
        return;
    }

    $messages = ws_assist_notes_rule_messages($rows, ws_ai_language_name());

    $model = (strpos((string) $job['assistant'], 'model:') === 0) ? ws_model_agent_row(ws_model_agent_id_of((string) $job['assistant'])) : null;

    if ((strpos((string) $job['assistant'], 'model:') === 0) && !$model) {
        return;
    }

    if ($model) {
        ws_model_running($model);
    }

    // The job's last step may have been a person's decision, with no model
    // asked in this request.
    require_once(PG_FUNCTIONS_DIR . '/includes/translate/engine_ai.php');

    $answer = pg_ai_chat($messages, array('max_tokens' => 300));

    if ($model) {
        ws_model_running(null);
    }

    $rule = !empty($answer['ok']) ? ws_assist_notes_rule_text((string) $answer['text']) : '';

    if ($rule !== '') {
        ws_assist_log((int) $job['id'], 'rule_offered', array('rule' => $rule));
    }
}

/**
 * The call that asks for a rule: what to write, the shared rules, and the
 * dismissed proposals as data. Pure.
 *
 * @param string[] $rows     a line each dismissed proposal
 * @param string   $language the site's language
 * @return array[] chat messages
 */
function ws_assist_notes_rule_messages($rows, $language)
{
    $lines = array_merge(array(
        'A person dismissed these changes you proposed. Write the one rule in one sentence that would have kept you from proposing them, so the next jobs follow it.',
        'Write it in ' . $language . '. Answer with the sentence alone, or NONE when there is no rule to learn.',
    ), pg_ai_prompt_rules('writer'));

    return array(
        array('role' => 'system', 'content' => implode("\n", $lines)),
        array('role' => 'user', 'content' => pg_ai_data_block('dismissed proposals', implode("\n", (array) $rows))),
    );
}

/**
 * The record's lines of the notes: "Working note written", "Rule offered",
 * "Rule added to the working notes". Pure but for lang().
 *
 * @param string $kind
 * @param array  $values
 * @param array  $context names (id => name)
 * @return array text, detail
 */
function ws_assist_notes_record_sentence($kind, $values, $context)
{
    if ($kind === 'note') {
        return array('text' => lang('Working note written'), 'detail' => ((string) ($values['note'] ?? '') !== '') ? array('"' . (string) $values['note'] . '"') : array());
    }

    if ($kind === 'rule_offered') {
        $rule = ((string) ($values['rule'] ?? '') !== '') ? array('"' . (string) $values['rule'] . '"') : array();

        return array('text' => lang('Rule offered'), 'detail' => array_merge($rule, array(lang('waits for "Add to memory"'))));
    }

    $by = (int) ($values['by'] ?? 0);

    return array('text' => lang('Rule added to the working notes'), 'detail' => isset($context['names'][$by]) ? array((string) $context['names'][$by]) : array());
}

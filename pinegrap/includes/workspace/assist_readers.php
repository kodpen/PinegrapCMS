<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - who reads what the flow box "Complete with an assistant"
 * makes, and so which memory records its job is handed.
 *
 * The readers of a job's answer are those of every channel the flow writes
 * its outputs into (ws_assist_places()). A record is handed over only where
 * all of them may open it (ws_assist_record_kept_from()); one that is left
 * out is named on the box and stops nothing. A job keeps whose memory it was
 * given, so a box about to write its values into a channel asks the readers
 * again and waits for the flow's person where one of them may not open it
 * (ws_assist_post_hold()). Loaded where a job is handed its memory, a flow's
 * warnings are gathered, and a run with such a box writes.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The jobs of a box looked at for a value kept in a variable between runs. */
define('WS_ASSIST_READ_JOBS', 50);

/**
 * The records of a tag looked at for one job, of those that may be handed
 * over and of those left out each, and how many of them one query reads.
 */
define('WS_ASSIST_MEMORY_LOOKED_MAX', 10000);
define('WS_ASSIST_MEMORY_PAGE', 2000);

/**
 * The boxes a job's outputs reach: every one that reads a value of its box,
 * of a box that does, or of a variable one of them sets. Pure.
 *
 * @param array  $graph
 * @param string $box   the assistant's box
 * @return array boxes (ids, the box itself only where it reads its own), kept
 *               (a variable carries them, into later runs too)
 */
function ws_assist_outputs_reach($graph, $box)
{
    $from = array((string) $box => true);
    $boxes = array();
    $variables = array();

    do {
        $before = count($boxes) + count($variables);

        foreach ((array) ($graph['nodes'] ?? array()) as $node) {
            $id = (string) $node['id'];
            $text = (string) json_encode((array) ($node['config'] ?? array()), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
            $reads = (bool) array_intersect(ws_flow_variable_names_read($text), array_keys($variables));

            foreach (array_keys($from) as $giver) {
                $reads = $reads || (strpos($text, '{{node.' . $giver . '.') !== false);
            }

            if ($reads) {
                $boxes[$id] = $id;
                $from[$id] = true;

                if (($node['kind'] === 'set_variable') && ((string) ($node['config']['name'] ?? '') !== '')) {
                    $variables[(string) $node['config']['name']] = true;
                }
            }
        }
    } while (count($boxes) + count($variables) > $before);

    return array('boxes' => array_values($boxes), 'kept' => (bool) $variables);
}

/**
 * The channels a box writes its texts into, 0 for a task in no channel, which
 * the team reads. Pure.
 *
 * @param array $node
 * @param array $context channel_id (the run's), join_channel_id
 * @return int[] none for a box that writes in no channel
 */
function ws_assist_box_places($node, $context)
{
    $channel_id = (int) ($node['config']['channel_id'] ?? 0);

    switch ((string) $node['kind']) {
        case 'task':
            return array(max(0, (int) ($context['channel_id'] ?? 0)));

        case 'task_open':
            return array(max(0, $channel_id));

        case 'post':
            $channel_id = ($channel_id === -1) ? (int) ($context['join_channel_id'] ?? 0) : $channel_id;
            // no break
        case 'checkin':
        case 'report':
        case 'approval':
        case 'agent':
        case 'assist':
        // The request an MCP server's tool asks with shows what it sends.
        case 'mcp':
            return ($channel_id > 0) ? array($channel_id) : array();
    }

    return array();
}

/**
 * The places an answer is read in: whose readers they are (a discussion has
 * its channel's) and whether a guest reads along in one.
 *
 * @param int[] $channel_ids 0 for the team
 * @return array channels (ids), outside
 */
function ws_assist_places_of($channel_ids)
{
    $places = array('channels' => array(), 'outside' => false);

    foreach (array_unique(array_map('intval', $channel_ids)) as $id) {
        $channel = ($id > 0) ? ws_channel($id) : null;
        $parent = $channel ? ws_thread_parent_channel($channel) : null;
        $places['channels'][] = $parent ? (int) $parent['id'] : $id;
        $places['outside'] = $places['outside'] || ($channel && ws_memory_guests_read($channel));
    }

    $places['channels'] = array_values(array_unique($places['channels']));

    return $places;
}

/**
 * Where a box's answer goes: its report channel and every channel the flow
 * writes its outputs into.
 *
 * @param array  $graph
 * @param string $box
 * @param int    $channel_id the report channel
 * @param array  $context    ws_assist_box_places()
 * @return array ws_assist_places_of()
 */
function ws_assist_places($graph, $box, $channel_id, $context)
{
    $ids = array((int) $channel_id);
    $boxes = ws_assist_outputs_reach($graph, $box)['boxes'];

    foreach ((array) ($graph['nodes'] ?? array()) as $node) {
        if (in_array((string) $node['id'], $boxes, true)) {
            $ids = array_merge($ids, ws_assist_box_places($node, $context));
        }
    }

    return ws_assist_places_of($ids);
}

/**
 * ws_assist_places() of a job, on the graph its run follows; a trial's, which
 * has no run, on the flow's draft.
 *
 * @param array $job ws_assist_jobs
 * @return array
 */
function ws_assist_job_places($job)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_digest_job.php');
    // The Site keeper's daily digest is read in the digest's own channel.
    $digest = ws_keeper_digest_duty($job) ? ws_assist_places_of(array((int) ws_digest_config()['channel_id'])) : null;
    $run = ((int) ($job['run_id'] ?? 0) > 0) ? ws_flow_run((int) $job['run_id']) : null;

    if ($run) {
        $places = ws_assist_places(ws_flow_run_graph($run), (string) $job['node_id'], (int) $job['channel_id'], ws_flow_run_context($run));

        return $digest ? array(
            'channels' => array_values(array_unique(array_merge($places['channels'], $digest['channels']))),
            'outside'  => $places['outside'] || $digest['outside'],
        ) : $places;
    }

    $config = (array) json_decode((string) $job['config'], true);
    $flow = ws_flow((int) ($config['trial_flow'] ?? 0));

    return ws_assist_places($flow ? ws_flow_graph_of($flow) : array(), (string) ($config['trial_node'] ?? ''), (int) $job['channel_id'], array('channel_id' => (int) ($flow['channel_id'] ?? 0)));
}

/**
 * The place of a request of a flow's job (ws_ai_answer_place()) with every
 * other one its answer is read in: what the job reads of the site is asked
 * for all of them. The place as it is where the report channel is the only
 * one.
 *
 * @param array $place  of the report channel
 * @param int   $job_id
 * @return array with also, and outsider where one of them has a guest
 */
function ws_assist_answer_places($place, $job_id)
{
    $job = ws_assist_job((int) $job_id);
    $also = array();

    foreach ($job ? ws_assist_job_places($job)['channels'] : array() as $id) {
        if ((int) $id !== (int) $place['told']) {
            $channel = ((int) $id > 0) ? ws_channel((int) $id) : null;
            $also[] = array('alone' => false, 'channel' => (int) $id, 'told' => (int) $id, 'outsider' => $channel && ws_change_channel_outsider($channel));
        }
    }

    return $also ? array('also' => $also, 'outsider' => $place['outsider'] || in_array(true, array_column($also, 'outsider'), true)) + $place : $place;
}

/**
 * What a job may have drawn on by reading the site, kept with it as the
 * memory it was given is (memory_of), so that a box about to write its
 * values asks the readers of a place that was not known before. The records
 * a right opens whole (orders, products, customers) are of no channel. Pure.
 *
 * @param string[] $reads ws_assist_told_reads()
 * @param array    $place ws_ai_answer_place()
 * @return int[] 0 for what the team reads, else the report channel's id
 */
function ws_assist_reads_of($reads, $place)
{
    $rights = ws_assist_told_rights();
    $kept = array_filter($reads, function ($key) use ($rights) {
        return !isset($rights[preg_match('/^([a-z_]+):[0-9]+$/', (string) $key, $match) ? (string) ws_ai_type_scope($match[1]) : (string) $key]);
    });

    if (!$kept) {
        return array();
    }

    return array_merge($place['outsider'] ? array() : array(0), (empty($place['also']) && ((int) $place['told'] > 0)) ? array((int) $place['told']) : array());
}

/**
 * Why a box's job reads nothing of the channel it reports to, though its
 * answer is written there: '' when it does.
 *
 * @param array $places     ws_assist_places_of()
 * @param int   $channel_id the report channel
 * @return string '' | place (others read the answer elsewhere) | guest (and
 *                one of them is a guest: no channel is read)
 */
function ws_assist_readings_held($places, $channel_id)
{
    if (count($places['channels']) < 2) {
        return '';
    }

    return $places['outside'] ? 'guest' : ((ws_assist_record_kept_from((int) $channel_id, $places) !== '') ? 'place' : '');
}

/**
 * Why the records of one memory are not handed to a job: the readers of a
 * place may not open them, or the assistant is not let into their channel.
 * '' when they are: the general memory's, a public channel's, and a
 * channel's own where it is the only place; where a guest reads along, the
 * last alone.
 *
 * @param int    $channel_id the records' channel, 0 for the general memory
 * @param array  $places     ws_assist_places_of()
 * @param string $assistant  '' to leave its own reach unasked
 * @return string '' | readers | assistant
 */
function ws_assist_record_kept_from($channel_id, $places, $assistant = '')
{
    $channel = ((int) $channel_id > 0) ? ws_channel((int) $channel_id) : null;
    $parent = $channel ? ws_thread_parent_channel($channel) : null;

    if ($channel && ($places['channels'] === array($parent ? (int) $parent['id'] : (int) $channel['id']))) {
        return '';
    }

    if ($places['outside'] || (((int) $channel_id > 0) && (!$channel || ((string) $channel['kind'] !== 'public')))) {
        return 'readers';
    }

    if (!$channel || ($assistant === '') || in_array((int) $channel['id'], $places['channels'], true)) {
        return '';
    }

    $model = (strpos($assistant, 'model:') === 0) ? ws_model_agent_row(ws_model_agent_id_of($assistant)) : null;

    return (ws_step_assist_channel_allowed($assistant, $model, $channel) && (($assistant === 'claude') || ws_ai_channel_allowed($channel))) ? '' : 'assistant';
}

/**
 * The records of a job's choice its readers may open, and those left out.
 *
 * @param array[] $entries   ws_assist_memory_entries()
 * @param array   $places    ws_assist_places_of()
 * @param string  $assistant
 * @return array given (entries), left (id => readers | assistant)
 */
function ws_assist_entries_read($entries, $places, $assistant)
{
    $out = array('given' => array(), 'left' => array());

    foreach ($entries as $entry) {
        $why = ws_assist_record_kept_from((int) $entry['channel_id'], $places, (string) $assistant);

        if ($why === '') {
            $out['given'][] = $entry;
        } else {
            $out['left'][(int) $entry['id']] = $why;
        }
    }

    return $out;
}

/**
 * The records of these memories that hold this very tag, by number: the
 * general memory's first, then pinned, then the newest. The column's
 * collation finds a tag that differs by its accents alone too, so rows are
 * read by the page, without their texts, until enough hold the tag or
 * WS_ASSIST_MEMORY_LOOKED_MAX were looked at.
 *
 * @param string $tag
 * @param int[]  $channels 0 for the general memory
 * @param int    $limit    of the records at most
 * @return array ids, all (bool: no row was left unlooked at for the bound)
 */
function ws_assist_memory_tag_ids($tag, $channels, $limit)
{
    $ids = array();

    if (!$channels || ($limit <= 0)) {
        return array('ids' => $ids, 'all' => true);
    }

    for ($looked = 0; $looked < WS_ASSIST_MEMORY_LOOKED_MAX; $looked += WS_ASSIST_MEMORY_PAGE) {
        // One row more than the page says whether another page follows.
        $rows = (array) db_items("SELECT id, tags FROM ws_channel_memory WHERE " . ws_assist_memory_tag_sql($tag) . " AND " . ws_memory_shared_sql() . " AND channel_id IN (" . implode(', ', array_map('intval', $channels)) . ")
            ORDER BY (channel_id = 0) DESC, pinned DESC, updated_at DESC, id DESC LIMIT " . $looked . ", " . (WS_ASSIST_MEMORY_PAGE + 1));

        foreach (array_slice($rows, 0, WS_ASSIST_MEMORY_PAGE) as $row) {
            if (in_array((string) $tag, ws_memory_tags((string) $row['tags']), true)) {
                $ids[(int) $row['id']] = (int) $row['id'];

                if (count($ids) >= $limit) {
                    return array('ids' => array_values($ids), 'all' => true);
                }
            }
        }

        if (count($rows) <= WS_ASSIST_MEMORY_PAGE) {
            return array('ids' => array_values($ids), 'all' => true);
        }
    }

    return array('ids' => array_values($ids), 'all' => false);
}

/**
 * The live records of a tag as the column's collation finds them. Whose they
 * are the query says itself (ws_memory_shared_sql()).
 *
 * @param string $tag
 * @return string SQL
 */
function ws_assist_memory_tag_sql($tag)
{
    return "FIND_IN_SET('" . e((string) $tag) . "', REPLACE(tags, ' ', '')) AND (expires_at = 0 OR expires_at > '" . time() . "')";
}

/**
 * The records a job's memory by tag names. Who may open them is asked of
 * each memory before its records are counted, the flow's person first and
 * then the answer's readers, or the closed ones would take the places of
 * those to hand over. What the person may not read is not told of.
 *
 * @param array  $actor
 * @param string $tag
 * @param array  $places    ws_assist_places_of()
 * @param string $assistant
 * @param bool   $given     false to ask only whether one is left out
 * @return array ids (to hand over, WS_ASSIST_MEMORY_RECORDS_MAX at most), more
 *               (bool: there are more of them), left (how many the person
 *               reads and the readers may not), all (bool: every one was
 *               looked at)
 */
function ws_assist_memory_tagged($actor, $tag, $places, $assistant, $given = true)
{
    $open = array();
    $closed = array();
    $ready = function_exists('ws_memory_ready') && ws_memory_ready();

    foreach ($ready ? array_map('intval', (array) db_values("SELECT DISTINCT channel_id FROM ws_channel_memory WHERE " . ws_assist_memory_tag_sql($tag) . " AND " . ws_memory_shared_sql())) : array() as $channel_id) {
        if (!ws_memory_can_read($actor, array('channel_id' => $channel_id))) {
            continue;
        }

        if (ws_assist_record_kept_from($channel_id, $places, (string) $assistant) === '') {
            $open[] = $channel_id;
        } else {
            $closed[] = $channel_id;
        }
    }

    $hand = ws_assist_memory_tag_ids($tag, $open, $given ? WS_ASSIST_MEMORY_RECORDS_MAX + 1 : 0);
    $kept = ws_assist_memory_tag_ids($tag, $closed, $given ? WS_ASSIST_MEMORY_LOOKED_MAX + 1 : 1);

    return array(
        'ids'  => array_slice($hand['ids'], 0, WS_ASSIST_MEMORY_RECORDS_MAX),
        'more' => count($hand['ids']) > WS_ASSIST_MEMORY_RECORDS_MAX,
        'left' => count($kept['ids']),
        'all'  => $hand['all'] && $kept['all'],
    );
}

/**
 * Keeps with a job whose memory it was given: 0 for the general one, else
 * the channel's id.
 *
 * @param int   $job_id
 * @param int[] $of
 * @param bool  $none   keep it too that nothing was given: the job's record
 *                      has a line of its memory, for what was left out
 */
function ws_assist_memory_note($job_id, $of, $none = false)
{
    if (!$of && !$none) {
        return;
    }

    ws_assist_config_change((int) $job_id, function ($config) use ($of) {
        $config['memory_of'] = array_values(array_unique(array_merge((array) ($config['memory_of'] ?? array()), array_map('intval', $of))));

        return $config;
    });
}

/**
 * What the canvas is told of what a flow's boxes leave out: the report
 * channel's own (readings_left_out, held: ws_assist_readings_held()), and the
 * chosen records, as
 * warnings by their numbers: the panel names those its reader may open. Read
 * with the rights of the flow's owner, as a run reads them.
 *
 * @param int   $owner_id
 * @param array $graph      ws_flow_graph_normalize()
 * @param int   $channel_id the flow's home channel
 * @return array[] ws_flow_problem(), with field and left (readers and
 *                 assistant: record ids; null for the records of a tag)
 */
function ws_assist_memory_warnings($owner_id, $graph, $channel_id)
{
    $owner = ws_change_viewer_for_id((int) $owner_id);
    $names = ws_flow_box_names($graph['nodes']);
    $warnings = array();

    foreach (is_array($owner) ? $graph['nodes'] : array() as $node) {
        $config = ($node['kind'] === 'assist') ? ws_step_assist_normalize($node['config']) : null;

        if (!$config || ($config['channel_id'] <= 0)) {
            continue;
        }

        $places = ws_assist_places($graph, (string) $node['id'], $config['channel_id'], array('channel_id' => (int) $channel_id));
        $held = ws_assist_readings_held($places, $config['channel_id']);
        $name = $names[(string) $node['id']] ?? ws_flow_box_name($node);

        if ($held !== '') {
            $warnings[] = ws_flow_problem('readings_left_out', (string) $node['id'], null, ($held === 'guest')
                ? lang(array('string' => 'The box {var:1} reads nothing of any channel: what it writes goes to more than one place and a guest reads one of them.', 'vars' => $name))
                : lang(array('string' => 'The box {var:1} reads nothing of the channel it reports to: not everybody who reads what it writes may open that channel.', 'vars' => $name)), true)
                + array('field' => 'channel_id', 'held' => $held);
        }

        $tag = ($config['memory']['kind'] === 'tag');
        $read = in_array($config['memory']['kind'], array('selected', 'one'), true)
            ? ws_assist_entries_read(ws_assist_memory_entries($owner, $config['memory']), $places, $config['assistant']) : array('left' => array());

        if (!$read['left'] && (!$tag || !ws_assist_memory_tagged($owner, (string) $config['memory']['tag'], $places, (string) $config['assistant'], false)['left'])) {
            continue;
        }

        $text = $tag
            ? lang(array('string' => 'The box {var:1} does not hand its assistant every record of the tag: not everybody who reads what the job writes may open them, or the assistant is not let into their channel.', 'vars' => $name))
            : lang(array('string' => 'The box {var:1} does not hand its assistant the memory records {var:2}: not everybody who reads what the job writes may open them, or the assistant is not let into their channel.', 'vars' => array($name, '#' . implode(', #', array_keys($read['left'])))));
        $warnings[] = ws_flow_problem('memory_left_out', (string) $node['id'], null, $text, true) + array('field' => 'memory', 'left' => $tag ? null : array(
            'readers'   => array_keys($read['left'], 'readers', true),
            'assistant' => array_keys($read['left'], 'assistant', true),
        ));
    }

    return $warnings;
}

/* ---------------------------------------------------------------------------
   A box that writes a job's values into a channel
   --------------------------------------------------------------------------- */

/**
 * Whose memory was read by the jobs whose values a box writes: those of the
 * run, and the box's latest where a variable carries them between runs.
 *
 * @param array  $run
 * @param array  $graph
 * @param string $box
 * @return int[]|null 0 for the general memory, else channel ids; null where a job does not say
 */
function ws_assist_box_read($run, $graph, $box)
{
    $of = array();

    foreach ($graph['nodes'] as $node) {
        $reach = ($node['kind'] === 'assist') ? ws_assist_outputs_reach($graph, (string) $node['id']) : array('boxes' => array());

        if (!in_array((string) $box, $reach['boxes'], true)) {
            continue;
        }

        $jobs = "SELECT config, log LIKE '%\"memory_read\"%' AS told FROM ws_assist_jobs
            WHERE flow_id = '" . (int) $run['flow_id'] . "' AND node_id = '" . e((string) $node['id']) . "'";

        // The run's own are read whole: a loop makes many.
        foreach (array_merge((array) db_items($jobs . " AND run_id = '" . (int) $run['id'] . "'"),
            $reach['kept'] ? (array) db_items($jobs . " ORDER BY id DESC LIMIT " . WS_ASSIST_READ_JOBS) : array()) as $job) {
            $config = json_decode((string) $job['config'], true);

            if (isset($config['memory_of'])) {
                $of = array_merge($of, (array) $config['memory_of']);
            } elseif ((int) $job['told'] > 0) {
                return null;
            }
        }
    }

    return array_values(array_unique(array_map('intval', $of)));
}

/**
 * Whether the readers of these places may open what was read.
 *
 * @param int[]|null $of     ws_assist_box_read()
 * @param array      $places ws_assist_places_of()
 * @return bool
 */
function ws_assist_read_open($of, $places)
{
    return ($of !== null) && !array_filter($of, function ($id) use ($places) {
        return ws_assist_record_kept_from($id, $places) !== '';
    });
}

/**
 * Asked right before a box writes: where its texts hold values of a job that
 * read what a reader of the place may not open, or that does not say what it
 * read, the box waits for the flow's person, asked in the job's report
 * channel. Texts that person let out go through.
 *
 * @param array $run   ws_flow_runs row
 * @param array $step  ws_flow_run_steps row, running
 * @param array $node
 * @param array $graph the run's graph
 * @param array $owner the flow's person
 * @param array $texts the box's texts, filled
 * @return bool whether the box waits, or failed as nobody could be asked
 */
function ws_assist_post_hold($run, $step, $node, $graph, $owner, $texts)
{
    $places = ws_assist_box_places($node, ws_flow_run_context($run));

    if (!$places) {
        return false;
    }

    ws_channel_share_open(null, true);
    $of = ws_assist_box_read($run, $graph, (string) $node['id']);

    if (ws_assist_read_open($of, ws_assist_places_of($places))) {
        return false;
    }

    $texts = array_filter(array_map('trim', array_filter($texts, 'is_string')), 'strlen');
    $mark = md5((string) json_encode($texts));

    if ((ws_flow_effect_approved_id((string) ($step['effect'] ?? '')) > 0) && (ws_flow_step_let_out($step) === $mark)) {
        return false;
    }

    $channel = null;

    foreach ($graph['nodes'] as $one) {
        if (!$channel && ($one['kind'] === 'assist') && in_array((string) $node['id'], ws_assist_outputs_reach($graph, (string) $one['id'])['boxes'], true)) {
            $channel = ws_channel((int) $one['config']['channel_id']);
        }
    }

    $box = ws_flow_graph_box_name($graph, $node);
    $title = mb_substr(lang(array('string' => 'Let the box {var:1} write', 'vars' => $box)), 0, 255);
    $text = lang(array('string' => 'Flow “{var:1}” waits for {var:2}: this box writes where not everybody may open what its assistant read. Look at the run before you answer.',
        'vars' => array((string) (ws_flow_run_context($run)['flow_name'] ?? ''), ws_person_name((int) $owner['id']))));
    $shown = str_replace(array('```', '<'), array("'''", "<\u{2060}"), implode("\n\n", $texts));

    // Its words only where whoever reads the request may read them.
    if ($channel && ws_assist_read_open($of, ws_assist_places_of(array((int) $channel['id'])))) {
        $text .= "\n```\n" . mb_substr($shown, 0, max(0, WS_MESSAGE_MAX - mb_strlen($title . $text) - 20)) . "\n```";
    }

    $asked = $channel ? ws_approval_create($owner, $channel, array('title' => $title, 'text' => $text, 'approvers' => array((int) $owner['id']), 'rule' => 'any', 'closes_at' => 0), 0, true, true)
        : array('ok' => false, 'error' => lang('The channel to write in is gone.'));

    if (!$asked['ok']) {
        $end = ws_step_settlement(false, ws_flow_outcome_routed($graph, $node['id'], 'failed'));
        ws_flow_step_settle($step, 'running', $end['status'], $end['outcome'], lang(array('string' => 'The box wrote nothing: not everybody there may open what its assistant read, and {var:1} could not be asked. {var:2}', 'vars' => array(ws_person_name((int) $owner['id']), (string) $asked['error']))));

        return true;
    }

    ws_notify((int) $owner['id'], 'approval_requested', array('channel_id' => (int) $channel['id'], 'message_id' => (int) $asked['message_id'], 'actor_id' => (int) $owner['id']));
    ws_flow_approval_wait($step, (int) $asked['approval_id'], lang(array('string' => 'waits for {var:1}: not everybody there may open what its assistant read', 'vars' => ws_person_name((int) $owner['id']))),
        array('call' => array('memory' => $mark)), (string) $node['kind']);

    return true;
}

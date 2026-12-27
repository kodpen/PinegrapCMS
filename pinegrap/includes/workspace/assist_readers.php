<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - who reads what the flow box "Complete with an assistant"
 * makes, and so which memory records its job is handed.
 *
 * A record is handed over only where everybody who reads the job's answer may
 * open it (ws_assist_record_kept_from()); one that is left out is named on
 * the box and stops nothing. Loaded where a job is handed its memory and
 * where a flow's warnings are gathered.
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
 * What the canvas is told of the chosen records a flow's boxes leave out, as
 * warnings by their numbers: the panel names those its reader may open. Read
 * with the rights of the flow's owner, as a run reads them.
 *
 * @param int   $owner_id
 * @param array $graph    ws_flow_graph_normalize()
 * @return array[] ws_flow_problem(), with field and left (readers and
 *                 assistant: record ids; null for the records of a tag)
 */
function ws_assist_memory_warnings($owner_id, $graph)
{
    $owner = ws_change_viewer_for_id((int) $owner_id);
    $names = ws_flow_box_names($graph['nodes']);
    $warnings = array();

    foreach (is_array($owner) ? $graph['nodes'] : array() as $node) {
        $config = ($node['kind'] === 'assist') ? ws_step_assist_normalize($node['config']) : null;

        if (!$config || ($config['channel_id'] <= 0) || !in_array($config['memory']['kind'], array('selected', 'one', 'tag'), true)) {
            continue;
        }

        $read = ws_assist_entries_read(ws_assist_memory_entries($owner, $config['memory']),
            ws_assist_places_of(array($config['channel_id'])), $config['assistant']);

        if (!$read['left']) {
            continue;
        }

        $name = $names[(string) $node['id']] ?? ws_flow_box_name($node);
        $tag = ($config['memory']['kind'] === 'tag');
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

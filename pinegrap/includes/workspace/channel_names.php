<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the name of a channel in a line, a sentence or a box. A
 * private channel is named to those who may open it: a person by
 * ws_can_read_channel(), an assistant where the channel is open to it as
 * well. All others read "a private channel" in its place. It is asked as the
 * sentence is read, so a membership given or taken since counts.
 *
 * Loaded by what writes or reads such a sentence.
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
 * Is this channel named to the reader?
 *
 * @param array|null $viewer  ws_viewer(); null for a text many read. Two keys
 *                            may be added: assistant_reads, where a site
 *                            assistant is told the text, and channel_app, the
 *                            id of the application a delivery goes to
 * @param array      $channel ws_channels row
 * @return bool
 */
function ws_channel_told($viewer, $channel)
{
    if ((string) ($channel['kind'] ?? '') === 'public') {
        return true;
    }

    if (empty($viewer['member']) || ((int) ($viewer['id'] ?? 0) <= 0) || !ws_can_read_channel($viewer, $channel)) {
        return false;
    }

    if (!empty($viewer['assistant_reads']) && !ws_ai_loop_channel_told($channel, $viewer)) {
        return false;
    }

    // The application Claude works through reads the channels opened to it.
    if (isset($viewer['channel_app'])) {
        $claude = ((int) $viewer['channel_app'] === (int) ws_claude_config()['app_id']);
    } elseif (!function_exists('api_current_app') || !api_current_app()) {
        return true;
    } elseif (!function_exists('ws_api_is_claude')) {
        return false;
    } else {
        $claude = ws_api_is_claude();
    }

    return !$claude || ws_claude_channel_allowed($channel);
}

/**
 * A channel in a sentence, as its reader reads it.
 *
 * @param array|null $viewer
 * @param array|null $channel ws_channels row, null when it is gone
 * @return string
 */
function ws_channel_said($viewer, $channel)
{
    if (!$channel) {
        return lang('a channel that is gone');
    }

    return ws_channel_told($viewer, $channel) ? '#' . $channel['name'] : lang('a private channel');
}

/**
 * The activity log's sentence for an answer an assistant wrote: the one that
 * names the channel or, for a channel without a name (a person's own
 * conversation with an assistant), one that says so in words. Pure.
 *
 * @param string $who     the assistant, as its sentence names it
 * @param array  $channel the channel or discussion the answer was written in
 * @param string $named   the sentence with the channel's name
 * @return string
 */
function ws_channel_log_answered($who, $channel, $named)
{
    if (trim((string) ($channel['name'] ?? '')) !== '') {
        return $named;
    }

    return lang(array('string' => '{var:1} answered a request in a conversation with it', 'vars' => $who));
}

/**
 * The channel somebody joined, as a value that is filled names it: judged
 * as it is filled, with the rights of the person the flow or the action is
 * of. What is written with it stays as written.
 *
 * @param array|null $owner
 * @param int        $channel_id 0 for none
 * @param bool       $mark       with the "#" before a name
 * @return string '' for none
 */
function ws_channel_filled($owner, $channel_id, $mark = true)
{
    if ((int) $channel_id <= 0) {
        return '';
    }

    $said = ws_channel_said($owner, ws_channel($channel_id));

    return (!$mark && (strpos($said, '#') === 0)) ? substr($said, 1) : $said;
}

/**
 * The channels a box's or an action's settings point at.
 *
 * @param mixed $config
 * @return int[]
 */
function ws_channel_ids_in($config)
{
    $ids = array();

    foreach (is_array($config) ? $config : array() as $key => $value) {
        if (is_array($value)) {
            $ids = array_merge($ids, ws_channel_ids_in($value));
        } elseif (((string) $key === 'channel_id')
            || (((string) $key === 'param') && ((ws_scheduled_metrics()[(string) ($config['metric'] ?? ($config['key'] ?? ''))]['scope'] ?? '') === 'channel'))) {
            $ids[] = (int) $value;
        }
    }

    return array_values(array_filter($ids, function ($id) {
        return $id > 0;
    }));
}

/**
 * The channels these kept texts name, and the ones their boxes point at,
 * each asked once for all the texts.
 *
 * @param array|null $viewer
 * @param string[]   $texts
 * @param int[]      $ids   ws_channel_ids_in()
 * @return array names (name => is it told, the longest first), ids (id => name, of the ones not told)
 */
function ws_channel_names_held($viewer, $texts, $ids = array())
{
    $held = array('names' => array(), 'ids' => array());
    $said = array();

    // A name holds spaces and is up to 80 characters long: whatever stands
    // after a "#" up to the end of a word may be one.
    foreach ($texts as $text) {
        if (strpos((string) $text, '#') !== false) {
            preg_match_all('/(?=#([^\s#].{0,79}))/su', (string) $text, $found);

            foreach ($found[1] as $piece) {
                preg_match_all('/(?<!^)(?![\p{L}\p{N}])/u', $piece, $ends, PREG_OFFSET_CAPTURE);

                foreach ($ends[0] as $end) {
                    $said[substr($piece, 0, $end[1])] = true;
                }
            }
        }
    }

    if (!$said) {
        return $held;
    }

    $rows = ws_channels_by_ids($ids);

    foreach ((array) db_items("SELECT * FROM ws_channels WHERE name IN ('" . implode("','", array_map('e', array_map('strval', array_keys($said)))) . "')") as $row) {
        $rows[(int) $row['id']] = $row;
    }

    ws_channels_can_read_ahead($viewer ?? array(), $rows);

    foreach ($rows as $id => $row) {
        $told = ws_channel_told($viewer, $row);
        $name = (string) $row['name'];

        if (!$told) {
            $held['ids'][(int) $id] = $name;
        }

        // "#12" is a task's number too; it is held by the box's own channel.
        if (($name !== '') && !ctype_digit($name)) {
            $held['names'][$name] = $told && ($held['names'][$name] ?? true);
        }
    }

    uksort($held['names'], function ($a, $b) {
        return strlen((string) $b) - strlen((string) $a);
    });

    return $held;
}

/**
 * A kept text with the names of the channels its reader may not open taken
 * out.
 *
 * @param string $text
 * @param array  $held ws_channel_names_held()
 * @param int[]  $ids  the channels the text's own box points at
 * @return string|null null where the box's channel is not told and the text
 *                     still names one, by a name it no longer has
 */
function ws_channel_names_read($text, $held, $ids = array())
{
    $text = (string) $text;

    if (strpos($text, '#') === false) {
        return $text;
    }

    $names = $held['names'];

    if (in_array(false, $names, true)) {
        $text = (string) preg_replace_callback('/#(' . implode('|', array_map(function ($name) {
            return preg_quote((string) $name, '/');
        }, array_keys($names))) . ')(?![\p{L}\p{N}])/u', function ($found) use ($names) {
            return $names[$found[1]] ? $found[0] : lang('a private channel');
        }, $text);
    }

    $own = array_intersect_key($held['ids'], array_flip($ids));

    if (!$own) {
        return $text;
    }

    preg_match_all('/#([^\s#]+)/u', $text, $left);

    foreach ($left[1] as $word) {
        $word = (string) preg_replace('/[^\p{L}\p{N}].*$/su', '', $word);
        $told = false;

        foreach ($names as $name => $is_told) {
            $told = $told || ($is_told && ($word !== '') && (strpos((string) $name, $word) === 0));
        }

        if (!$told && (!ctype_digit($word) || in_array($word, $own, true))) {
            return null;
        }
    }

    return $text;
}

<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace: the lines a channel gets when the channel itself changes - its
 * name or a discussion's title, its topic, its customer and department, the
 * watch switch, its summary and its group.
 *
 * Each line is a system line (ws_message_system()): it rings nobody, is not
 * counted as unread (the count leaves sender_kind 'system' out) and wakes no
 * agent. It is written by the function that makes the change, so the screen
 * and the API write the same line. A save that changes nothing writes
 * nothing; a save that changes several things writes one line naming them.
 * The colour and the icon write nothing.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The longest topic a line carries: the most a channel's topic holds. */
define('WS_CHANNEL_TOPIC_LINE_MAX', 255);

/**
 * Whether a channel takes the lines of its own changes: a public or private
 * channel and a discussion that are not archived. A direct conversation, a
 * guest's room, a talk with an assistant and a mailbox's own room do not.
 * Pure.
 *
 * @param array|null $channel ws_channels row
 * @return bool
 */
function ws_channel_state_line_due($channel)
{
    return is_array($channel)
        && in_array((string) ($channel['kind'] ?? ''), array('public', 'private', 'thread'), true)
        && ((int) ($channel['archived_at'] ?? 0) === 0);
}

/**
 * What of a channel its line speaks of. The watch switch is null where the
 * channel has none (ws_watch_channel_state()). Pure but for the watch
 * switch's readiness.
 *
 * @param array $channel ws_channels row
 * @return array kind, name, topic, customer (type, id), department_id, watch (int|null)
 */
function ws_channel_state_facts($channel)
{
    $kind = (string) ($channel['kind'] ?? '');
    $watch = null;

    if (in_array($kind, array('public', 'private'), true) && array_key_exists('watch', $channel)) {
        $watch = ((int) $channel['watch'] === 1) ? 1 : 0;
    }

    return array(
        'kind'          => $kind,
        'name'          => (string) ($channel['name'] ?? ''),
        'topic'         => (string) ($channel['topic'] ?? ''),
        'customer'      => ws_channel_customer_written($channel),
        'department_id' => (int) ($channel['department_id'] ?? 0),
        'watch'         => $watch,
    );
}

/**
 * The line a save of a channel's settings writes: one sentence for each
 * thing it changed, in one line. '' when it changed nothing a line speaks
 * of. Pure.
 *
 * @param array    $before           ws_channel_state_facts() before the save
 * @param array    $after            the same after it
 * @param int      $actor_id         who saved
 * @param string[] $department_names department id => name; a department not
 *                                   in it (deleted) writes no sentence
 * @return string
 */
function ws_channel_update_line($before, $after, $actor_id, $department_names)
{
    $actor = '<@user:' . (int) $actor_id . '>';
    $out = array();

    if ($before['name'] !== $after['name']) {
        $vars = array($actor, ws_channel_tie_name($before['name']), ws_channel_tie_name($after['name']));

        $out[] = ($after['kind'] === 'thread')
            ? lang(array('string' => '{var:1} renamed the discussion from “{var:2}” to “{var:3}”.', 'vars' => $vars))
            : lang(array('string' => '{var:1} renamed the channel from “{var:2}” to “{var:3}”.', 'vars' => $vars));
    }

    if (trim($before['topic']) !== trim($after['topic'])) {
        // Whole, as the channel keeps it: a cut would break a web address
        // or a record's tag in it.
        $topic = ws_channel_tie_name($after['topic'], WS_CHANNEL_TOPIC_LINE_MAX);

        $out[] = ($topic === '')
            ? lang(array('string' => '{var:1} cleared the topic.', 'vars' => $actor))
            : lang(array('string' => '{var:1} set the topic: {var:2}', 'vars' => array($actor, $topic)));
    }

    $tie = function ($way, $name) use ($actor) {
        return ($way === 'away')
            ? lang(array('string' => '{var:1} took this channel\'s tie to {var:2} away.', 'vars' => array($actor, $name)))
            : lang(array('string' => '{var:1} tied this channel to {var:2}.', 'vars' => array($actor, $name)));
    };

    // The customer by its tag: each reader sees of it what they may.
    if ($before['customer'] !== $after['customer']) {
        if ($before['customer'][0] !== '') {
            $out[] = $tie('away', '<#' . $before['customer'][0] . ':' . (int) $before['customer'][1] . '>');
        }

        if ($after['customer'][0] !== '') {
            $out[] = $tie('tied', '<#' . $after['customer'][0] . ':' . (int) $after['customer'][1] . '>');
        }
    }

    if ($before['department_id'] !== $after['department_id']) {
        foreach (array('away' => $before['department_id'], 'tied' => $after['department_id']) as $way => $id) {
            if (($id > 0) && isset($department_names[$id])) {
                $out[] = $tie($way, '“' . ws_channel_tie_name($department_names[$id]) . '”');
            }
        }
    }

    if (($before['watch'] !== null) && ($after['watch'] !== null) && ($before['watch'] !== $after['watch'])) {
        $label = lang('Write the events of the records tied to it in the channel');

        $out[] = ($after['watch'] === 1)
            ? lang(array('string' => '{var:1} turned on “{var:2}”.', 'vars' => array($actor, $label)))
            : lang(array('string' => '{var:1} turned off “{var:2}”.', 'vars' => array($actor, $label)));
    }

    return implode("\n", $out);
}

/**
 * Writes the line of a save of a channel's name, topic, customer,
 * department or watch switch: reads the channel as the save left it and
 * lays it against the row from before.
 *
 * @param array $before         the channel row before the save
 * @param int   $actor_id       who saved
 * @param bool  $customer_given the save chose the customer: a channel whose
 *                              contact number was somebody else's was about
 *                              nobody, so the same number is a new tie
 * @return bool a line was written
 */
function ws_channel_state_lines_write($before, $actor_id, $customer_given = false)
{
    if (!ws_channel_state_line_due($before) || ((int) $actor_id <= 0)) {
        return false;
    }

    $after = ws_channel((int) $before['id']);

    if (!is_array($after)) {
        return false;
    }

    $names = array();

    foreach (array((int) ($before['department_id'] ?? 0), (int) ($after['department_id'] ?? 0)) as $id) {
        $department = ($id > 0) ? ws_department($id) : null;

        if (is_array($department)) {
            $names[$id] = (string) $department['name'];
        }
    }

    if ($customer_given) {
        $before = ws_channel_as_held($before);
    }

    $line = ws_channel_update_line(ws_channel_state_facts($before), ws_channel_state_facts($after), $actor_id, $names);

    if ($line === '') {
        return false;
    }

    ws_message_system((int) $before['id'], $line);

    return true;
}

/**
 * The line a changed summary writes, without its words. Pure.
 *
 * @param int $actor_id
 * @return string
 */
function ws_channel_summary_line($actor_id)
{
    return lang(array('string' => '{var:1} changed the channel\'s summary.', 'vars' => '<@user:' . (int) $actor_id . '>'));
}

/**
 * The line a channel moved into a group or out of one writes. '' when it
 * stays where it was. Pure.
 *
 * @param int    $actor_id
 * @param int    $from_id   the group it was in, 0 for none
 * @param string $from_name
 * @param int    $to_id     the group it is in now, 0 for none
 * @param string $to_name
 * @return string
 */
function ws_channel_group_line($actor_id, $from_id, $from_name, $to_id, $to_name)
{
    $actor = '<@user:' . (int) $actor_id . '>';

    if ((int) $from_id === (int) $to_id) {
        return '';
    }

    if ((int) $to_id > 0) {
        return lang(array('string' => '{var:1} moved this channel to the group “{var:2}”.', 'vars' => array($actor, ws_channel_tie_name($to_name))));
    }

    return lang(array('string' => '{var:1} moved this channel out of the group “{var:2}”.', 'vars' => array($actor, ws_channel_tie_name($from_name))));
}

/**
 * Writes the line of a channel that changed its group: moved by a person, or
 * left where the group it was in was taken away.
 *
 * @param array  $channel   ws_channels row
 * @param int    $actor_id
 * @param int    $from_id   the group it was in, 0 for none
 * @param string $from_name
 * @param int    $to_id     the group it is in now, 0 for none
 * @return bool a line was written
 */
function ws_channel_group_line_write($channel, $actor_id, $from_id, $from_name, $to_id)
{
    $to = ((int) $to_id > 0) ? ws_group((int) $to_id) : null;
    $line = ws_channel_group_line($actor_id, $from_id, $from_name, $to_id, is_array($to) ? (string) $to['name'] : '');

    if (($line === '') || !ws_channel_state_line_due($channel)) {
        return false;
    }

    ws_message_system((int) $channel['id'], $line);

    return true;
}

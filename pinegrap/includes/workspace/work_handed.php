<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the line that says a person's work went to a colleague ("Hand
 * over the work" on Edit User, includes/fn/user_hand_over.php). One line for
 * the colleague and one for whoever held the work, each naming how many tasks
 * and customer visits; who, to whom and how many stand beside the line
 * (ws_scheduled_notices), so a hand-over that goes on in several requests
 * counts on in the same unread line.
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
 * What stands beside a line. Pure.
 *
 * @param string|null $text JSON
 * @return array from, to (people), tasks, visits (how many), at (the start
 *               of the first visit, Unix, 0 for none)
 */
function ws_work_handed_read($text)
{
    $of = json_decode((string) $text, true);
    $of = is_array($of) ? $of : array();
    $out = array();

    foreach (array('from', 'to', 'tasks', 'visits', 'at') as $name) {
        $out[$name] = (int) ($of[$name] ?? 0);
    }

    return $out;
}

/**
 * One more task or visit laid into what a line counts. Pure.
 *
 * @param array  $of   ws_work_handed_read()
 * @param string $kind tasks or visits
 * @param int    $at   a visit's start
 * @return array the same shape
 */
function ws_work_handed_more($of, $kind, $at = 0)
{
    $of[$kind]++;

    if (((int) $at > 0) && (($of['at'] === 0) || ((int) $at < $of['at']))) {
        $of['at'] = (int) $at;
    }

    return $of;
}

/**
 * Counts one task or visit handed over in the lines of the two people. The
 * line is there from the first record on, so a request cut short leaves it
 * with what was done until then. Nobody is told of what they did themselves,
 * nor is somebody who is no longer in the team. The devices are queued and
 * not woken: the caller ends with ws_push_batch_done().
 *
 * @param array  $lines    user id => array(id, of) of this run, by reference
 * @param int    $actor_id
 * @param int    $from     whose work it was
 * @param int    $to
 * @param string $kind     tasks or visits
 * @param int    $at       a visit's start
 */
function ws_work_handed_tell(&$lines, $actor_id, $from, $to, $kind, $at = 0)
{
    foreach (array((int) $to, (int) $from) as $user_id) {
        if (($user_id === (int) $actor_id) || !ws_is_team_member($user_id)) {
            continue;
        }

        $made = false;

        if (!isset($lines[$user_id])) {
            $lines[$user_id] = ws_work_handed_unread($user_id, $actor_id, $from, $to);
        }

        if ($lines[$user_id]['id'] === 0) {
            $made = true;
            $lines[$user_id]['id'] = ws_notify($user_id, 'work_handed', array(
                'actor_id' => (int) $actor_id,
                'quiet'    => ($user_id === (int) $from),
                'separate' => true,
                'batch'    => true,
            ));
        }

        if ($lines[$user_id]['id'] === 0) {
            continue;
        }

        $lines[$user_id]['of'] = ws_work_handed_more($lines[$user_id]['of'], $kind, $at);

        db("REPLACE INTO ws_scheduled_notices (inbox_id, action_id, text, created_at)
            VALUES ('" . $lines[$user_id]['id'] . "', 0, '" . e(json_encode($lines[$user_id]['of'])) . "', '" . time() . "')");

        // The bell kept its sentence before the people stood beside the line.
        if ($made) {
            ws_bell_renew($user_id, $lines[$user_id]['id']);
        }
    }
}

/**
 * The line of the same hand-over a person has not read yet.
 *
 * @param int $user_id
 * @param int $actor_id
 * @param int $from
 * @param int $to
 * @return array id (0 for none), of
 */
function ws_work_handed_unread($user_id, $actor_id, $from, $to)
{
    foreach ((array) db_items("SELECT i.id, n.text FROM ws_inbox i
        INNER JOIN ws_scheduled_notices n ON n.inbox_id = i.id
        WHERE i.user_id = '" . (int) $user_id . "' AND i.kind = 'work_handed' AND i.read_at = 0 AND i.actor_id = '" . (int) $actor_id . "'
        ORDER BY i.id DESC") as $row) {
        $of = ws_work_handed_read($row['text']);

        if (($of['from'] === (int) $from) && ($of['to'] === (int) $to)) {
            return array('id' => (int) $row['id'], 'of' => $of);
        }
    }

    return array('id' => 0, 'of' => ws_work_handed_read(json_encode(array('from' => (int) $from, 'to' => (int) $to))));
}

/**
 * What the line says (ws_inbox_describe()).
 *
 * @param array  $row   ws_inbox row
 * @param string $actor the name of who handed the work over
 * @param string $base  the panel's address
 * @return array title, body, url, icon
 */
function ws_work_handed_describe($row, $actor, $base)
{
    $notice = ws_row_ahead('notice', (int) ($row['id'] ?? 0));
    $of = ws_work_handed_read(($notice !== false) ? ($notice['text'] ?? '')
        : db_value("SELECT text FROM ws_scheduled_notices WHERE inbox_id = '" . (int) ($row['id'] ?? 0) . "'"));
    $body = array();

    if ($of['tasks'] > 0) {
        $body[] = lang(array('string' => 'Open tasks: {var:1}', 'vars' => pg_format_number($of['tasks'], 0)));
    }

    if ($of['visits'] > 0) {
        $body[] = lang(array('string' => 'Customer visits ahead: {var:1}', 'vars' => pg_format_number($of['visits'], 0)));
    }

    return array(
        'title' => ((int) $row['user_id'] === $of['from'])
            ? lang(array('string' => '{var:1} took over your work', 'vars' => ws_person_name($of['to'])))
            : lang(array('string' => '{var:1} gave you the work of {var:2}', 'vars' => array($actor, ws_person_name($of['from'])))),
        'body'  => implode(' · ', $body),
        'url'   => $base . ((($of['tasks'] === 0) && ($of['at'] > 0)) ? 'workspace_calendar.php?month=' . date('Y-m', $of['at']) : 'workspace_tasks.php'),
        'icon'  => 'bi-person-check',
    );
}

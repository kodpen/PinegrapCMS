<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - who may see the record the title of a flow's request to
 * approve a change names (app_titles.php): asked at the moment of reading,
 * of the reader's rights as they are now. Where the record cannot be told
 * for sure, or the reader cannot, the answer is no.
 *
 * Loaded by ws_app_title_reader_ready() for a text that holds such a title.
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
 * Which of these titles this reader may read. A kind the reader opens whole
 * asks the database nothing; for the others the records are found with one
 * query, a second one for titles that are not of the request their message
 * belongs to, and opened once a kind (once a record where a kind is asked so).
 *
 * @param array|null $viewer
 * @param array[]    $asked  key => title (what follows the beginning),
 *                           closed (whether it ends where the title does),
 *                           place (the message it stands in and its channel,
 *                           0 where unknown)
 * @return bool[] by the same keys
 */
function ws_titles_open($viewer, $asked)
{
    $out = array_fill_keys(array_keys($asked), false);

    if (!$asked || !is_array($viewer) || (((int) ($viewer['id'] ?? 0) <= 0) && ((int) ($viewer['guest_id'] ?? 0) <= 0))) {
        return $out;
    }

    ws_change_open_load();
    $viewer = ws_title_viewer($viewer);
    $kinds = array();
    $left = array();

    foreach ($asked as $key => $item) {
        $whole = true;

        foreach (ws_title_ends($item['title'], $item['closed']) as $end) {
            $open = !empty($end['types']);

            foreach ($end['types'] as $type) {
                if (!array_key_exists($type, $kinds)) {
                    $kinds[$type] = ws_title_kind_open($viewer, $type);
                }

                $open = $open && ($kinds[$type] === true);
            }

            if (!$open) {
                $whole = false;
                $left[$key][] = $end;
            }
        }

        $out[$key] = $whole;
    }

    if (!$left) {
        return $out;
    }

    $own = ws_title_own_records(array_column(array_intersect_key($asked, $left), 'place'));
    $texts = array();

    foreach ($left as $key => $ends) {
        foreach ($ends as $index => $end) {
            if ($end['id'] > 0) {
                continue;
            }

            // A request's own message, and the line that tells how it ended,
            // is read by that request; any other text by every request of
            // that title.
            $left[$key][$index]['own'] = $own[implode(' ', $asked[$key]['place'] ?? array())][ws_title_plain($end['text'])] ?? array();

            if (!$left[$key][$index]['own']) {
                $texts[] = $end['text'];
            }
        }
    }

    $records = ws_title_records($texts);
    $wanted = array();

    foreach ($left as $key => $ends) {
        foreach ($ends as $index => $end) {
            $rows = ($end['id'] > 0) ? array_map(function ($type) use ($end) {
                return array($type, $end['id']);
            }, $end['types']) : ($end['own'] ?: ($records[$end['text']] ?? array()));
            $left[$key][$index]['records'] = $rows;

            foreach ($rows as $row) {
                if (in_array($row[0], $end['types'], true) && ($row[1] > 0) && ($kinds[$row[0]] !== true)) {
                    $wanted[$row[0]][$row[1]] = $row[1];
                }
            }
        }
    }

    $opened = array();

    foreach ($wanted as $type => $ids) {
        $opened[$type] = ws_title_records_open($viewer, $type, array_values($ids));
    }

    foreach ($left as $key => $ends) {
        $found = 0;
        $closed = false;

        foreach ($ends as $end) {
            foreach ($end['records'] as $row) {
                $found++;
                $closed = $closed || !in_array($row[0], $end['types'], true) || ($row[1] <= 0)
                    || (($kinds[$row[0]] !== true) && !in_array($row[1], $opened[$row[0]] ?? array(), true));
            }
        }

        $out[$key] = ($found > 0) && !$closed;
    }

    return $out;
}

/**
 * The reader with their rights on the site's modules: a reader known by the
 * workspace's rights alone is read whole.
 *
 * @param array $viewer
 * @return array
 */
function ws_title_viewer($viewer)
{
    if (((int) ($viewer['id'] ?? 0) <= 0) || !empty($viewer['guest_id']) || array_key_exists('contacts', $viewer)) {
        return $viewer;
    }

    $user = pg_load_user_row((int) $viewer['id']);

    return is_array($user) ? ws_viewer($user) : $viewer;
}

/**
 * Where a title can end: a closed one at its last end alone; one that may
 * run on into other words at each “…” (kind) it shows. Pure.
 *
 * @param string $title
 * @param bool   $closed
 * @return array[] text (up to that end), types, id (0 where the title gives none)
 */
function ws_title_ends($title, $closed)
{
    $parts = explode('” (', $title);
    $out = array();

    for ($index = $closed ? max(1, count($parts) - 1) : 1; $index < count($parts); $index++) {
        $types = array();
        $id = 0;
        $length = 0;

        foreach (ws_change_types() as $type => $kind) {
            if (((string) $kind['label'] !== '') && preg_match('/^' . preg_quote((string) $kind['label'], '/') . '(?: #(\d+))?\)/u', $parts[$index], $end)) {
                $types[] = (string) $type;
                $id = (int) ($end[1] ?? 0);
                $length = strlen($end[0]);
            }
        }

        if ($types) {
            $out[] = array('text' => implode('” (', array_slice($parts, 0, $index)) . '” (' . substr($parts[$index], 0, $length), 'types' => $types, 'id' => $id);
        }
    }

    return $out;
}

/**
 * Whether a reader opens every record of a kind: null where it is asked
 * record by record.
 *
 * @param array  $viewer
 * @param string $type
 * @return bool|null
 */
function ws_title_kind_open($viewer, $type)
{
    $told = ws_change_decision_told($type);
    $person = ((int) ($viewer['id'] ?? 0) > 0) && empty($viewer['guest_id']);

    if ($told === 'named') {
        return true;
    }

    if ($told === 'team') {
        return $person && !empty($viewer['member']);
    }

    if (!$person || !in_array($told, array('open', 'site'), true)) {
        return null;
    }

    // Nobody but a reader below the managers is asked record by record.
    return ws_change_people_open(array($viewer), $type, array()) ? true : null;
}

// A title without its beginning; a text of the panel may be HTML already.
function ws_title_plain($text)
{
    return html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

/**
 * The records of the requests these messages belong to, found by the message
 * that asks or, in its channel, by the one that tells how it ended.
 *
 * @param array[] $places message, channel
 * @return array[] "message channel" => title without its beginning => list of (type, id)
 */
function ws_title_own_records($places)
{
    $channels = array();

    foreach ($places as $place) {
        if ((int) $place[0] > 0) {
            $channels[(int) $place[0]][(int) $place[1]] = (int) $place[1];
        }
    }

    if (!$channels || !ws_approvals_ready()) {
        return array();
    }

    $ids = implode(',', array_keys($channels));
    $in = array_filter(array_unique(array_merge(...array_map('array_values', array_values($channels)))));
    $rows = (array) db_items("SELECT message_id AS place, 0 AS channel_id, title, record_type, record_id FROM ws_approvals WHERE message_id IN (" . $ids . ")"
        . ($in ? " UNION ALL SELECT result_message_id AS place, channel_id, title, record_type, record_id FROM ws_approvals
            WHERE channel_id IN (" . implode(',', $in) . ") AND result_message_id IN (" . $ids . ")" : ''));
    $out = array();

    foreach ($rows as $row) {
        $place = ws_app_title_place((string) $row['title']);

        if (($place === null) || ($place[0] !== 0)) {
            continue;
        }

        foreach ($channels[(int) $row['place']] ?? array() as $channel_id) {
            if (((int) $row['channel_id'] === 0) || ((int) $row['channel_id'] === $channel_id)) {
                $out[(int) $row['place'] . ' ' . $channel_id][trim(substr((string) $row['title'], $place[1]))][] = array((string) $row['record_type'], (int) $row['record_id']);
            }
        }
    }

    return $out;
}

/**
 * The records the requests with these titles were asked for, one query for
 * all of them.
 *
 * @param string[] $texts titles without their beginning
 * @return array[] text => list of (type, id); type '' for a request that
 *                 keeps none
 */
function ws_title_records($texts)
{
    $titles = array();

    foreach (array_unique($texts) as $text) {
        foreach (array_unique(array($text, ws_title_plain($text))) as $plain) {
            foreach (ws_app_title_beginnings() as $beginning) {
                $titles[$beginning . ' ' . $plain][] = $text;
            }
        }
    }

    if (!$titles || !ws_approvals_ready()) {
        return array();
    }

    $out = array();

    foreach ((array) db_items("SELECT DISTINCT title, record_type, record_id FROM ws_approvals
        WHERE title IN ('" . implode("', '", array_map('e', array_map('strval', array_keys($titles)))) . "')") as $row) {
        foreach ($titles[(string) $row['title']] ?? array() as $text) {
            $out[$text][] = array((string) $row['record_type'], (int) $row['record_id']);
        }
    }

    return $out;
}

/**
 * Which of these records a reader sees, by the rule each kind has.
 *
 * @param array  $viewer
 * @param string $type
 * @param int[]  $ids
 * @return int[]
 */
function ws_title_records_open($viewer, $type, $ids)
{
    $told = ws_change_decision_told($type);
    $person = ((int) ($viewer['id'] ?? 0) > 0) && empty($viewer['guest_id']);
    $open = array();

    if ($person && in_array($told, array('shared', 'place', 'own'), true)) {
        return array_values(array_filter($ids, function ($id) use ($viewer, $type) {
            return ws_change_reader_record($viewer, $type, $id) !== null;
        }));
    }

    if ($person && in_array($told, array('open', 'site'), true)) {
        $right = (string) (ws_change_types()[$type]['right'] ?? '');

        if (($right === '') || !empty($viewer[$right])) {
            $opened = ws_change_opened(array((int) $viewer['id']), $type, $ids);
            $open = ($opened !== null) ? array_map('intval', $opened[(int) $viewer['id']] ?? array()) : array_values(array_filter($ids, function ($id) use ($viewer, $type) {
                return ws_change_allowed($viewer, $type, $id);
            }));
        }
    }

    // What every visitor reads is nobody's to miss.
    foreach (($told === 'site') ? array_diff($ids, $open) : array() as $id) {
        if (ws_change_on_site($type, null, array($id), 'update')) {
            $open[] = $id;
        }
    }

    return $open;
}

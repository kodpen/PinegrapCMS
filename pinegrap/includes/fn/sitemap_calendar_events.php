<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The calendar events of sitemap.xml: those of the classic calendar view
 * pages and those of the calendar widgets on designed pages. Both are
 * gathered by the page the events open on, so an event is listed once
 * however many calendars lead there, and each such page costs one query. An
 * event a designed calendar shows on a page of its own while another page
 * lists it already is not listed again.
 *
 * Loaded on demand (get_sitemap_info.php, the tests).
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
 * Notes that a public calendar shows the events of some calendars on an
 * event page. $targets is page id => 'page_name', 'shown' (calendar id =>
 * true, of every calendar page that leads there), 'allowed' (the calendars
 * the event page itself answers for) and 'new_only' (whether it lists only
 * the events no page before it lists). Pure.
 *
 * @param array  $targets
 * @param int    $page_id   the event page
 * @param string $page_name its address name
 * @param array  $shown     ids of the calendars the calendar page shows
 * @param array  $allowed   ids of the calendars the event page answers for
 * @param bool   $new_only  for a page not in $targets yet
 */
function pg_sitemap_event_target_add(array &$targets, $page_id, $page_name, array $shown, array $allowed, $new_only = false)
{
    $page_id = (int) $page_id;

    if (!isset($targets[$page_id])) {
        $targets[$page_id] = array('page_name' => (string) $page_name, 'shown' => array(), 'allowed' => array(), 'new_only' => (bool) $new_only);
    }

    foreach (array('shown' => $shown, 'allowed' => $allowed) as $key => $ids) {
        foreach ($ids as $id) {
            if ((int) $id > 0) {
                $targets[$page_id][$key][(int) $id] = true;
            }
        }
    }
}

/**
 * The calendars a classic calendar event view page answers for.
 *
 * @param int $page_id
 * @return int[]
 */
function pg_sitemap_event_view_calendars($page_id)
{
    return array_map('intval', (array) db_values("SELECT calendar_id FROM calendar_event_views_calendars_xref WHERE page_id = '" . (int) $page_id . "'"));
}

/**
 * Adds the event pages the calendar widgets on the listed pages link to. A
 * designed event page is judged as a record's page is: public and not marked
 * noindex, its site map switch being about the bare page. A classic one needs
 * the switch too, as it does behind a classic calendar. The oldest event page
 * comes first, so an event keeps its address when a page is renamed.
 *
 * @param array $targets          pg_sitemap_event_target_add()
 * @param array $listed_pages     listed designed pages, by id
 * @param array $indexable_pages  public designed pages not marked noindex, by id
 * @param array $public_folder_ids
 * @param bool  $noindex_ready    whether page.noindex exists
 */
function pg_sitemap_designed_calendar_targets(array &$targets, array $listed_pages, array $indexable_pages, array $public_folder_ids, $noindex_ready)
{
    // Event page id => its name, the calendars it answers for and those the
    // widgets show there; null when it lists nothing.
    $event_pages = array();

    foreach (pg_sitemap_list_widgets('calendar_view', $listed_pages) as $cfg) {
        $page_id = _pg_sw_calendar_event_page_id($cfg);

        if ($page_id <= 0) {
            continue;
        }

        if (!array_key_exists($page_id, $event_pages)) {
            $event_pages[$page_id] = null;

            if (isset($indexable_pages[$page_id])) {
                $widget = pg_sw_page_widget($page_id, 'calendar_event_view');

                if ($widget) {
                    $event_pages[$page_id] = array(
                        'name' => (string) $indexable_pages[$page_id]['page_name'],
                        'allowed' => array_column(_pg_sw_calendars($widget['cfg']), 'id'),
                        'shown' => array(),
                    );
                }
            } else {
                $row = db_item("SELECT page_name, page_folder FROM page
                                WHERE (page_id = '" . $page_id . "') AND (page_type = 'calendar event view') AND (sitemap = '1')"
                                . ($noindex_ready ? " AND (noindex = '0')" : ""));

                if ($row && in_array($row['page_folder'], $public_folder_ids)) {
                    $event_pages[$page_id] = array(
                        'name' => (string) $row['page_name'],
                        'allowed' => pg_sitemap_event_view_calendars($page_id),
                        'shown' => array(),
                    );
                }
            }
        }

        if ($event_pages[$page_id] !== null) {
            $event_pages[$page_id]['shown'] = array_merge($event_pages[$page_id]['shown'], array_column(_pg_sw_calendars($cfg), 'id'));
        }
    }

    ksort($event_pages);

    foreach ($event_pages as $page_id => $event_page) {
        if ($event_page !== null) {
            pg_sitemap_event_target_add($targets, $page_id, $event_page['name'], $event_page['shown'], $event_page['allowed'], true);
        }
    }
}

/**
 * The part of an event's address after its page: ?id=, and the number of the
 * first date that takes place when the event's own first date was removed
 * from the calendar (the address without a number answers "not found" then).
 * '' when no date is left. Pure.
 *
 * @param array $event   id, recurrence, recurrence_number, recurrence_type
 * @param array $removed removed occurrence number => true
 * @return string
 */
function pg_sitemap_event_query(array $event, array $removed)
{
    $query = '?id=' . (int) $event['id'];

    if (((string) $event['recurrence'] !== '1') || !isset($removed[0])) {
        return $query;
    }

    $last = pg_calendar_repeat_count($event['recurrence_number'], $event['recurrence_type']);

    for ($number = 1; $number <= $last; $number++) {
        if (!isset($removed[$number])) {
            return $query . '&recurrence_number=' . $number;
        }
    }

    return '';
}

/**
 * The events to list, newest change first within a page: the published ones
 * that a calendar page shows and their event page answers for.
 *
 * @param array      $targets pg_sitemap_event_target_add()
 * @param int[]|null $ids     only these events; null for all
 * @return array[] 'path' (page name and query, not escaped),
 *                 'last_modified_timestamp', 'id' and 'page_id'
 */
function pg_sitemap_event_entries(array $targets, $ids = null)
{
    $entries = array();
    $listed = array();
    $removed = null;

    foreach ($targets as $page_id => $target) {
        if (!$target['shown'] || !$target['allowed']) {
            continue;
        }

        // The removed dates matter only where the first one is among them.
        if ($removed === null) {
            $removed = array();

            foreach ((array) db_items(
                "SELECT calendar_event_id, recurrence_number FROM calendar_event_exceptions
                WHERE calendar_event_id IN (SELECT calendar_event_id FROM calendar_event_exceptions WHERE recurrence_number = 0)") as $row) {
                $removed[(int) $row['calendar_event_id']][(int) $row['recurrence_number']] = true;
            }
        }

        // The calendar that shows an event and the one its page answers for
        // may be two different calendars of the event.
        $where = is_array($ids) ? " AND (id IN (" . implode(', ', $ids ? array_map('intval', $ids) : array(0)) . "))" : '';

        foreach (array('shown', 'allowed') as $key) {
            $where .= " AND (id IN (SELECT calendar_event_id FROM calendar_events_calendars_xref WHERE calendar_id IN (" . implode(', ', array_keys($target[$key])) . ")))";
        }

        foreach ((array) db_items(
            "SELECT id, last_modified_timestamp, recurrence, recurrence_number, recurrence_type
            FROM calendar_events
            WHERE (published = 1)" . $where . "
            ORDER BY last_modified_timestamp DESC") as $event) {
            if ($target['new_only'] && isset($listed[(int) $event['id']])) {
                continue;
            }

            $query = pg_sitemap_event_query($event, isset($removed[(int) $event['id']]) ? $removed[(int) $event['id']] : array());

            if ($query !== '') {
                $listed[(int) $event['id']] = true;
                $entries[] = array(
                    'path' => encode_url_path($target['page_name']) . $query,
                    'last_modified_timestamp' => $event['last_modified_timestamp'],
                    'id' => (int) $event['id'],
                    'page_id' => (int) $page_id,
                );
            }
        }
    }

    return $entries;
}

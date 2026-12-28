<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Which pages of the site show a calendar, and the address an event opens
 * at: the answer the calendar screens of the panel print (Calendars, Edit
 * Calendar, Edit Calendar Event). A calendar is shown by a classic calendar
 * view page or by the calendar widget of a designed page; both are read once
 * for every calendar, so a list of calendars costs what one calendar does.
 *
 * Loaded on demand (the three screens, the tests).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(__DIR__ . '/sitemap_calendar_events.php');

/**
 * The pages a visitor can reach that draw a calendar: classic ones, then
 * designed ones. Pages in the Recycle Bin, among the drafts or in an archived
 * folder are left out, and there is none while Calendars is switched off.
 *
 * @return array[] page_id, page_name, page_folder, 'calendars' (calendar ids,
 *                 null for a widget that shows every calendar) and
 *                 'event_page_id' (the page its events open on, 0 for none;
 *                 null when 'cfg', the widget's settings, answers that)
 */
function pg_calendar_view_pages()
{
    if (pg_sw_feature_off('calendar_view') !== '') {
        return array();
    }

    $views = array();
    $off_site = pg_calendar_off_site_folders();

    foreach ((array) db_items(
        "SELECT page.page_id, page.page_name, page.page_folder, calendar_views_calendars_xref.calendar_id, calendar_view_pages.calendar_event_view_page_id
        FROM page
        INNER JOIN calendar_views_calendars_xref ON calendar_views_calendars_xref.page_id = page.page_id
        LEFT JOIN calendar_view_pages ON calendar_view_pages.page_id = page.page_id
        WHERE page.page_type = 'calendar view'
        ORDER BY page.page_name, page.page_id") as $row) {
        $page_id = (int) $row['page_id'];

        if (isset($off_site[(int) $row['page_folder']])) {
            continue;
        }

        if (!isset($views[$page_id])) {
            $views[$page_id] = array(
                'page_id' => $page_id,
                'page_name' => (string) $row['page_name'],
                'page_folder' => (int) $row['page_folder'],
                'calendars' => array(),
                'event_page_id' => (int) $row['calendar_event_view_page_id'],
            );
        }

        $views[$page_id]['calendars'][] = (int) $row['calendar_id'];
    }

    $views = array_values($views);

    foreach ((array) pg_sw_widget_pages('calendar_view') as $page) {
        if (isset($off_site[(int) $page['page_folder']])) {
            continue;
        }

        foreach (pg_sw_page_widgets($page['page_id']) as $widget) {
            if (($widget['cfg']['regionType'] ?? '') !== 'calendar_view') {
                continue;
            }

            $ids = array();

            foreach ((array) ($widget['cfg']['calendar_ids'] ?? array()) as $id) {
                if ((int) $id > 0) {
                    $ids[] = (int) $id;
                }
            }

            $views[] = array(
                'page_id' => (int) $page['page_id'],
                'page_name' => (string) $page['page_name'],
                'page_folder' => (int) $page['page_folder'],
                'calendars' => $ids ? $ids : null,
                'event_page_id' => null,
                'cfg' => $widget['cfg'],
            );
        }
    }

    return $views;
}

/**
 * The folders whose pages no visitor is served: the Recycle Bin, the Drafts
 * folder and the archived ones (pg_page_put_away() reads a page's own folder).
 * Read once per request.
 *
 * @return array folder id => true
 */
function pg_calendar_off_site_folders()
{
    static $folders = null;

    if ($folders === null) {
        $folders = array_fill_keys(array_map('intval', array_merge(
            (array) pg_page_off_site_folder_ids(),
            (array) db_values("SELECT folder_id FROM folder WHERE folder_archived = '1'"))), true);
    }

    return $folders;
}

/**
 * The calendar pages that show one of some calendars, each page once. Pure.
 *
 * @param array $views        pg_calendar_view_pages()
 * @param int[] $calendar_ids
 * @return array[] the rows of $views
 */
function pg_calendar_views_of(array $views, array $calendar_ids)
{
    $found = array();

    if (!$calendar_ids) {
        return $found;
    }

    foreach ($views as $view) {
        if (!isset($found[$view['page_id']])
            && (($view['calendars'] === null) || array_intersect($calendar_ids, $view['calendars']))) {
            $found[$view['page_id']] = $view;
        }
    }

    return array_values($found);
}

/**
 * Where a visitor finds an event: the page it opens on, the event's address
 * there, and whether a calendar page leads to it. A page open to everyone is
 * taken before one only some may open.
 *
 * @param int   $event_id
 * @param array $views    pg_calendar_view_pages()
 * @return array 'state' ('shown', 'unpublished', 'no_date' when every date of
 *               it was removed, 'none'), 'url' ('' when it opens on no page of
 *               its own), 'page' (page_name and page_folder of the page that
 *               shows it, null for 'none'), 'listed' (whether a calendar page
 *               shows it), 'classic' (whether that page is a calendar page of
 *               the classic kind, which names its event page itself) and
 *               'reservations' (whether the event accepts them)
 */
function pg_calendar_event_address($event_id, array $views)
{
    $none = array('state' => 'none', 'url' => '', 'page' => null, 'listed' => false, 'classic' => false, 'reservations' => false);
    $event = db_item("SELECT id, published, reservations, recurrence, recurrence_number, recurrence_type FROM calendar_events WHERE id = '" . (int) $event_id . "'");
    $calendars = _pg_sw_calendar_event_calendar_ids($event_id);

    if (!$event || !$calendars || (pg_sw_feature_off('calendar_event_view') !== '')) {
        return $none;
    }

    $showing = array();

    foreach ($views as $view) {
        if (($view['calendars'] === null) || array_intersect($calendars, $view['calendars'])) {
            $showing[] = $view;
        }
    }

    $place = null;
    $asked = array();

    foreach ($showing as $view) {
        $page_id = ($view['event_page_id'] === null) ? _pg_sw_calendar_event_page_id($view['cfg']) : $view['event_page_id'];

        if (($page_id <= 0) || isset($asked[$page_id])) {
            continue;
        }

        $asked[$page_id] = true;
        $place = pg_calendar_event_address_better($place, pg_calendar_event_page($page_id, $event_id, $calendars), true);

        if (($place !== null) && (get_access_control_type($place['page_folder']) === 'public')) {
            break;
        }
    }

    // No calendar leads to the event's own page: another event page may still
    // answer at the event's address, for whoever is given it.
    if ($place === null) {
        foreach (pg_calendar_event_other_pages($calendars) as $page_id) {
            if (!isset($asked[$page_id])) {
                $place = pg_calendar_event_address_better($place, pg_calendar_event_page($page_id, $event_id, $calendars), false);
            }
        }
    }

    // A calendar page that opens no page for its events still shows them.
    if ($showing && (($place === null) || !$place['listed'])) {
        foreach ($showing as $view) {
            $place = pg_calendar_event_address_better((($place !== null) && $place['listed']) ? $place : null, array('page_id' => 0) + $view, true);
        }
    }

    if ($place === null) {
        return $none;
    }

    $removed = array();

    if ((string) $event['recurrence'] === '1') {
        foreach ((array) db_values("SELECT recurrence_number FROM calendar_event_exceptions WHERE calendar_event_id = '" . (int) $event_id . "'") as $number) {
            $removed[(int) $number] = true;
        }
    }

    $query = pg_sitemap_event_query($event, $removed);
    $state = 'shown';

    if ((string) $event['published'] !== '1') {
        $state = 'unpublished';
    } elseif ($query === '') {
        $state = 'no_date';
    }

    $url = (($place['page_id'] > 0) && ($query !== '')) ? _pg_member_page_url($place['page_id']) : '';

    return array(
        'state' => $state,
        'url' => ($url !== '') ? $url . $query : '',
        'page' => array('page_name' => $place['page_name'], 'page_folder' => $place['page_folder']),
        'listed' => $place['listed'],
        'classic' => isset($place['event_page_id']),
        'reservations' => ((string) $event['reservations'] === '1'),
    );
}

/**
 * The page to keep of two: the one already found, unless only the other is
 * open to everyone.
 *
 * @param array|null $place  the page found so far
 * @param array|null $page   page_id, page_name, page_folder; null for none
 * @param bool       $listed whether a calendar page leads to $page
 * @return array|null
 */
function pg_calendar_event_address_better($place, $page, $listed)
{
    if ($page === null) {
        return $place;
    }

    if (($place !== null)
        && ((get_access_control_type($place['page_folder']) === 'public') || (get_access_control_type($page['page_folder']) !== 'public'))) {
        return $place;
    }

    return array('listed' => $listed) + $page;
}

/**
 * A page events open on, when it answers for one of an event's calendars and
 * a visitor is served it.
 *
 * @param int   $page_id
 * @param int   $event_id
 * @param int[] $calendars the event's calendars
 * @return array|null page_id, page_name, page_folder
 */
function pg_calendar_event_page($page_id, $event_id, array $calendars)
{
    $page = db_item("SELECT page_id, page_name, page_folder, page_type FROM page WHERE page_id = '" . (int) $page_id . "'");

    if (!$page || isset(pg_calendar_off_site_folders()[(int) $page['page_folder']])) {
        return null;
    }

    if ($page['page_type'] === 'calendar event view') {
        $allowed = (bool) array_intersect($calendars, pg_sitemap_event_view_calendars($page_id));
    } else {
        $widget = pg_sw_page_widget($page_id, 'calendar_event_view');
        $allowed = $widget && _pg_sw_calendar_event_allowed($widget['cfg'], $event_id, $calendars);
    }

    return $allowed ? array('page_id' => (int) $page['page_id'], 'page_name' => (string) $page['page_name'], 'page_folder' => (int) $page['page_folder']) : null;
}

/**
 * The event pages of the site that may answer for some calendars, whether or
 * not a calendar page leads to them.
 *
 * @param int[] $calendars
 * @return int[] page ids
 */
function pg_calendar_event_other_pages(array $calendars)
{
    return array_values(array_unique(array_map('intval', array_merge(
        array_column((array) pg_sw_widget_pages('calendar_event_view'), 'page_id'),
        (array) db_values(
            "SELECT page.page_id
            FROM page
            INNER JOIN calendar_event_views_calendars_xref ON calendar_event_views_calendars_xref.page_id = page.page_id
            WHERE (page.page_type = 'calendar event view') AND (calendar_event_views_calendars_xref.calendar_id IN (" . implode(', ', array_map('intval', $calendars)) . "))
            ORDER BY page.page_id")))));
}

/**
 * A page as the calendar screens name it: a link to it on the site, with who
 * may open it when that is not everyone. A page the signed-in user may not
 * open themselves is not named.
 *
 * @param array  $page page_name, page_folder
 * @param string $url  the address to open, '' for the page's own
 * @param string $text the link's text, '' for the page's name
 * @return string HTML
 */
function pg_calendar_page_link_html(array $page, $url = '', $text = '')
{
    if (!check_view_access($page['page_folder'], true)) {
        return h(lang('A page you may not open'));
    }

    $access = get_access_control_type($page['page_folder']);

    return '<a class="text-break" href="' . h(($url !== '') ? $url : OUTPUT_PATH . encode_url_path($page['page_name'])) . '" target="_blank" rel="noopener">' . h(($text !== '') ? $text : $page['page_name']) . '</a>'
        . (($access !== 'public') ? ' <span class="fw-normal fg-secondary">(' . h(get_access_control_type_name($access)) . ')</span>' : '');
}

/**
 * The pages that show a calendar, as links; the catalog's sentence when none
 * does.
 *
 * @param array $views pg_calendar_views_of()
 * @param int   $limit the most pages to name, 0 for all
 * @return string HTML
 */
function pg_calendar_pages_html(array $views, $limit = 0)
{
    if (!$views) {
        return '<span class="fw-normal">' . h(lang('No page shows this yet.')) . '</span>';
    }

    $links = array();

    foreach (($limit > 0) ? array_slice($views, 0, $limit) : $views as $view) {
        $links[] = pg_calendar_page_link_html($view);
    }

    $left = count($views) - count($links);

    return implode('<br>', $links) . (($left > 0) ? '<br>' . h(lang(array('string' => 'and {var:1} more', 'vars' => array($left)))) : '');
}

/**
 * How a calendar gets onto a page, or that Calendars is switched off.
 *
 * @return string plain text
 */
function pg_calendar_pages_how()
{
    if (pg_sw_feature_off('calendar_view') !== '') {
        return lang('Calendars are switched off on this site.');
    }

    return lang('To show a calendar, put the Calendar View widget on a page in the Page Design Studio, or give a page the Calendar View page type, and choose the calendar there.');
}

/**
 * How an event a calendar page shows gets a page of its own. A designed
 * calendar finds the event page itself; a classic one has it chosen.
 *
 * @param bool $classic      whether the calendar page is a classic one
 * @param bool $reservations whether the event accepts reservations
 * @return string plain text
 */
function pg_calendar_event_page_how($classic, $reservations)
{
    return ($classic
        ? lang('To give the event a page, give a page the Calendar Event View page type and choose the calendar there, then choose that page under Calendar Event View in the settings of the calendar page.')
        : lang('To give the event a page, put the Calendar Event widget on a page in the Page Design Studio, or give a page the Calendar Event View page type, and choose the calendar there.'))
        . ($reservations ? ' ' . lang('Visitors cannot reserve a place until then.') : '');
}

/**
 * The event's place on the site for the status column of its edit screen:
 * the address, or why a visitor does not reach it.
 *
 * @param array $place pg_calendar_event_address()
 * @return string HTML
 */
function pg_calendar_event_address_html(array $place)
{
    if ($place['state'] === 'none') {
        $value = h(lang('No page shows this yet.'));
        $help = pg_calendar_pages_how();
    } elseif ($place['state'] === 'no_date') {
        $value = h(lang('No page shows this yet.'));
        $help = lang('Every date of this event was removed from the calendar.');
    } elseif ($place['state'] === 'unpublished') {
        $value = h(lang('Not published'));
        $help = lang('Visitors do not see this event until it is published.');
    } elseif ($place['url'] === '') {
        $value = pg_calendar_page_link_html($place['page']);
        $help = lang('The calendar on this page shows the event, but opens no page of its own for it.') . ' ' . pg_calendar_event_page_how($place['classic'], $place['reservations']);
    } else {
        $value = pg_calendar_page_link_html($place['page'], $place['url'], $place['url']);
        $help = $place['listed'] ? '' : lang('No calendar page shows this event. Only a visitor who has this address finds it.');
    }

    return '
                                            <div class="col-12 mb-3" id="calendar_event_place">
                                                <h3 class="pg-group-label">' . h(lang('Address on the site')) . '</h3>
                                                <div class="text-break">' . $value . '</div>'
                                                . (($help !== '') ? '
                                                <div class="form-text">' . h($help) . '</div>' : '') . '
                                            </div>';
}

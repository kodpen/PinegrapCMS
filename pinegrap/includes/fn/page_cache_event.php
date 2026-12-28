<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A calendar and the page of its event in the page cache, while the setting
 * page_cache_forms is on. The event widget says that it shows an event at the
 * address the calendar and the sitemap write for it
 * (pg_page_cache_event_shown()); the gate then lets that address through.
 *
 * "Back to Calendar" is the one part of the page that is the visitor's own.
 * The page drawn for a visitor whose session knows the calendar holds the
 * address; the copy holds a hidden link without one, which the page's script
 * fills from the browser's sessionStorage, where the calendar left it.
 *
 * Loaded on demand (the calendar widgets, the classic calendar page,
 * pg_page_cache_apply()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_cache_forms.php');

/**
 * The query of the address the calendar and the sitemap write for a date of
 * an event: ?id=5, and &recurrence_number=2 for a repeat. '' for a number the
 * event has no date for: a single event is drawn whatever number the address
 * carries, and each of them would be one more copy. Whether the date was
 * taken off the calendar is the caller's question. Pure.
 *
 * @param array $event      get_calendar_event(): id, recurrence,
 *                          total_recurrence_number, recurrence_type
 * @param int   $recurrence the occurrence shown, 0 for the first
 * @return string
 */
function pg_page_cache_event_query(array $event, $recurrence)
{
    $id = (int) ($event['id'] ?? 0);
    $recurrence = (int) $recurrence;
    $last = ((int) ($event['recurrence'] ?? 0) === 1)
        ? pg_calendar_repeat_count($event['total_recurrence_number'] ?? 0, $event['recurrence_type'] ?? '') : 0;

    if (($id < 1) || ($recurrence < 0) || ($recurrence > $last)) {
        return '';
    }

    return '?id=' . $id . (($recurrence > 0) ? '&recurrence_number=' . $recurrence : '');
}

/**
 * The next moment at which an event's page changes by the clock alone: the
 * sale of its date closes, or the date is over and can no longer be reserved.
 * Pure but for the site's zone.
 *
 * @param array $event  get_calendar_event()
 * @param int   $now
 * @param bool  $listed a list shows the date until it is over, reserved or not
 * @return int 0 when nothing is left to change
 */
function pg_page_cache_event_turns_at(array $event, $now, $listed = false)
{
    $reserved = ((int) ($event['reservations'] ?? 0) === 1);

    if (!$reserved && !$listed) {
        return 0;
    }

    $start = strtotime((string) ($event['start_date_and_time'] ?? ''));
    $end = strtotime((string) ($event['end_date_and_time'] ?? ''));
    $minutes = (int) ($event['reservations_close_minutes'] ?? 0);
    $moments = array();

    if ($reserved && ($start !== false) && ($minutes > 0)) {
        $moments[] = $start - ($minutes * 60);
    }

    // The last second of the date still counts as before its end.
    // A date stored without an end is over as it starts.
    if (($end !== false) || ($start !== false)) {
        $moments[] = max((int) $start, (int) $end) + 1;
    }

    $ahead = array_filter($moments, function ($moment) use ($now) {
        return $moment > (int) $now;
    });

    return $ahead ? min($ahead) : 0;
}

/**
 * Whether the page being drawn is an event at its own address, which the
 * event widget says; the gate asks it.
 *
 * @param bool|null $value
 * @return bool
 */
function pg_page_cache_event_kept($value = null)
{
    static $kept = false;

    if ($value !== null) {
        $kept = (bool) $value;
    }

    return $kept;
}

/**
 * Called by the event widget for an event it shows: whether this request asks
 * for the event's own address and the page may be kept. If so the gate is
 * told, and the moment the copy ends at.
 *
 * @param array $event      get_calendar_event()
 * @param int   $recurrence the occurrence shown
 * @return bool false: the page is drawn each time, as while the setting is off
 */
function pg_page_cache_event_shown(array $event, $recurrence)
{
    $query = pg_page_cache_event_query($event, $recurrence);

    if (($query === '') || !pg_page_cache_forms_on()
        || (pg_page_cache_query_string((string) ($_SERVER['REQUEST_URI'] ?? '')) !== $query)) {
        return false;
    }

    pg_page_cache_event_kept(true);
    pg_page_cache_ends_by(pg_page_cache_event_turns_at($event, pg_page_cache_drawn_at()));

    return true;
}

/**
 * Whether a calendar's page may be kept, which its widget asks. The copy
 * writes no address into the session, so the page its events open on has to
 * be one that finds its way back from the browser.
 *
 * @param array $cfg the calendar widget's settings
 * @return bool
 */
function pg_page_cache_calendar_kept(array $cfg)
{
    if (!pg_page_cache_forms_on()) {
        return false;
    }

    return pg_page_cache_event_page_finds_back(_pg_sw_calendar_event_page_id($cfg));
}

/**
 * Whether the page a calendar's events open on finds its way back from the
 * browser: a designed one whose links pg_event_back_mark() can mark, the
 * classic event page, or no page at all.
 *
 * @param int $page_id
 * @return bool
 */
function pg_page_cache_event_page_finds_back($page_id)
{
    $page_id = (int) $page_id;

    if (($page_id === 0) || (db_value("SELECT page_type FROM page WHERE page_id = '" . $page_id . "'") === 'calendar event view')) {
        return true;
    }

    $widget = pg_sw_page_widget($page_id, 'calendar_event_view');
    $tree = $widget ? json_decode((string) db_value("SELECT tree_json FROM shared_components WHERE id = '" . (int) $widget['id'] . "'"), true) : null;

    return is_array($tree) && pg_event_back_mark($tree);
}

/**
 * Names the moments at which a kept calendar changes inside its day: a date
 * it shows is over, which a list of coming dates drops, or its sale closes.
 * A month or a week without the places left says nothing of either.
 *
 * @param array $details pg_sw_calendar_occurrence_details()
 */
function pg_page_cache_calendar_ends(array $details)
{
    foreach ($details as $detail) {
        pg_page_cache_ends_by(pg_page_cache_event_turns_at($detail, pg_page_cache_drawn_at(), true));
    }
}

/**
 * Called by reserve_calendar_event.php before the token is checked: for the
 * form of a kept page that came without its values, keeps what was typed for
 * the next drawing of the event and gives the address to go to. Nothing is
 * reserved and nobody is put on the waiting list. '' for every other post.
 *
 * @param array $post $_POST
 * @return string
 */
function pg_page_cache_event_again(array $post)
{
    $event_id = $post['calendar_event_id'] ?? '';
    $send_to = $post['send_to'] ?? '';

    if (!is_string($event_id) || !preg_match('/^[1-9]\d{0,9}\z/', $event_id) || !is_string($send_to)) {
        return '';
    }

    $again = pg_form_values_again('reserve_calendar_event', $send_to, '', (int) $event_id);

    if ($again !== '') {
        // Tells the waiting line that its address was typed for this press.
        (new liveform('reserve_calendar_event', (int) $event_id))->assign_field_value('pg_again', '1');
    }

    return $again;
}

/**
 * Marks the links that lead back to the calendar, and the parts shown only
 * when there is a way back, so that the copy can go without the address. Pure.
 *
 * @param array $tree a widget's tree
 * @return bool false, and nothing marked, when the tree names the way back
 *              anywhere else: a text, a condition, another attribute
 */
function pg_event_back_mark(array &$tree)
{
    $marked = $bare = $tree;

    $walk = function (&$node, &$left) use (&$walk) {
        $bindings = $node['props']['_bindings'] ?? array();
        $link = (($bindings['href'] ?? '') === '__back_url');
        $part = (($bindings['eo_visible_if'] ?? '') === 'has_back_url');

        if ($link || $part) {
            _pg_member_set_attr($node, 'data-pg-calendar-back', $link ? 'link' : 'part');

            foreach (array('href' => $link, 'eo_visible_if' => $part) as $name => $known) {
                if ($known) {
                    unset($left['props']['_bindings'][$name]);
                }
            }
        }

        foreach (array_keys((isset($node['children']) && is_array($node['children'])) ? $node['children'] : array()) as $key) {
            if (is_array($node['children'][$key])) {
                $walk($node['children'][$key], $left['children'][$key]);
            }
        }
    };
    $walk($marked, $bare);

    if (strpos((string) json_encode($bare), '_back_url') !== false) {
        return false;
    }

    $tree = $marked;

    return true;
}

/**
 * A page, or a widget's part of one, with every marked link hidden and
 * without its address. Taking twice changes nothing more. Pure.
 *
 * @param string $html
 * @return string|null null when a marked link does not hold its address the
 *                     way it is taken out
 */
function pg_event_back_taken($html)
{
    if (strpos($html, 'data-pg-calendar-back="') === false) {
        return $html;
    }

    $whole = true;

    $taken = preg_replace_callback(
        '~<[a-z](?:[^>"\']++|"[^"]*+"|\'[^\']*+\')*+>~i',
        function ($match) use (&$whole) {
            if (!preg_match('~\sdata-pg-calendar-back="(link|part)"(?: hidden)?~', $match[0], $mark)) {
                return $match[0];
            }

            $tag = str_replace($mark[0], ' data-pg-calendar-back="' . $mark[1] . '" hidden', $match[0]);

            if ($mark[1] === 'link') {
                $tag = preg_replace('~\shref="[^"]*"~i', ' href=""', $tag, -1, $links);
                $whole = $whole && ($links === 1);
            }

            return $tag;
        },
        $html);

    return ($whole && ($taken !== null)) ? $taken : null;
}

/**
 * The event page's script: gives the links the address of the calendar this
 * tab looked at last, a path of this site, and shows them. A link drawn from
 * the session gets it too: a kept calendar never told the session. A theme's
 * display rule never shows a hidden one.
 *
 * @return string
 */
function pg_event_back_script()
{
    return '<style>[data-pg-calendar-back][hidden]{display:none!important}</style>'
        . '<script>(function(){function f(){try{var a=sessionStorage.getItem("pg_calendar_back");'
        . 'if(!a||!/^\/(?![\/\\\\])/.test(a))return;'
        . '[].forEach.call(document.querySelectorAll("[data-pg-calendar-back]"),function(e){'
        . 'if(e.getAttribute("data-pg-calendar-back")==="link")e.setAttribute("href",a);e.hidden=false;});}catch(e){}}'
        . 'f();document.addEventListener("DOMContentLoaded",f);})();</script>';
}

/**
 * The calendar page's script: keeps the page's address in the browser for the
 * event page's way back, also when the browser brings the calendar back from
 * its own memory. It writes once the page is read: an event page that shows a
 * small calendar too has taken the address before by then.
 *
 * @return string '' while the setting is off
 */
function pg_calendar_back_script()
{
    if (!pg_page_cache_forms_on()) {
        return '';
    }

    return '<script>(function(){function f(){try{sessionStorage.setItem("pg_calendar_back",location.pathname+location.search);}catch(e){}}'
        . 'document.addEventListener("DOMContentLoaded",function(){setTimeout(f,0);});window.addEventListener("pageshow",f);})();</script>';
}

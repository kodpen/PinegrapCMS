<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// Loaded by pg_widget_load('calendar') (includes/fn/widget_load.php): the
// markup of the calendar widgets' sections that depend on the request, built
// from plain values so the designer's canvas can draw the same markup (its
// twins in style_designer.src.js):
//
//   calendar_picker  the calendar view's calendar and view choice
//                    (_render_system_widget_calendar_view());
//   classic_calendar the whole calendar as the classic page draws it, not
//                    drawn on the canvas (_render_system_widget_calendar_view());
//   reserve_form     the event view's Reserve button
//                    (_render_system_widget_calendar_event_view()).

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * The calendar view's picker: a form that reloads the page with the chosen
 * calendar (only when the widget shows more than one) and view. The daily
 * view is fixed: its picker offers the calendars alone, and is '' for one.
 *
 * @param string $action      the page's path
 * @param string $hidden      the visitor's other query parameters as hidden inputs
 * @param array  $calendars   rows with id and name
 * @param int    $calendar_id the calendar chosen, 0 for all
 * @param string $view        monthly, weekly or daily
 * @return string
 */
function pg_sw_calendar_picker_html($action, $hidden, $calendars, $calendar_id, $view)
{
    if ($view === 'daily' && count($calendars) < 2) {
        return '';
    }

    $opts = '';
    if (count($calendars) > 1) {
        $opts .= '<select name="calendar_id" class="form-select form-select-sm w-auto" aria-label="' . h(lang('Calendar')) . '">'
               . '<option value="">' . h(lang('All Calendars')) . '</option>';
        foreach ($calendars as $c) {
            $opts .= '<option value="' . (int)$c['id'] . '"' . ((int)$c['id'] === (int)$calendar_id ? ' selected' : '') . '>' . h($c['name']) . '</option>';
        }
        $opts .= '</select>';
    }
    $opts .= ($view === 'daily') ? '' : '<select name="view" class="form-select form-select-sm w-auto" aria-label="' . h(lang('View')) . '">'
           . '<option value="monthly"' . ($view === 'monthly' ? ' selected' : '') . '>' . h(lang('Monthly')) . '</option>'
           . '<option value="weekly"' . ($view === 'weekly' ? ' selected' : '') . '>' . h(lang('Weekly')) . '</option>'
           . '</select>';

    return '<form method="get" action="' . h($action) . '" class="d-flex flex-wrap align-items-center gap-2">'
         . $hidden
         . $opts
         . '<button type="submit" class="btn btn-sm btn-outline-secondary">' . h(lang('Update')) . '</button>'
         . '</form>';
}

/**
 * The event view's Reserve button: a form posting the occurrence to
 * reserve_calendar_event.php, which puts its product in the cart.
 *
 * @param string $action      reserve_calendar_event.php's address
 * @param string $token       the CSRF field (get_token_field())
 * @param string $send_to     the page to come back to
 * @param int    $page_id
 * @param int    $event_id
 * @param int    $recurrence
 * @param string $label       the button's words
 * @param bool|null $shop_on  null reads the site's switch
 * @return string             '' while the shop is switched off
 */
function pg_sw_calendar_reserve_form_html($action, $token, $send_to, $page_id, $event_id, $recurrence, $label, $shop_on = null)
{
    if (pg_shop_off($shop_on)) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_cache_forms.php');

    return '<form action="' . h($action) . '" method="post" class="d-inline"' . pg_form_values_mark('cart') . '>'
        . $token
        . '<input type="hidden" name="send_to" value="' . h($send_to) . '">'
        . '<input type="hidden" name="page_id" value="' . (int)$page_id . '">'
        . '<input type="hidden" name="calendar_event_id" value="' . (int)$event_id . '">'
        . '<input type="hidden" name="recurrence_number" value="' . (int)$recurrence . '">'
        . '<input type="hidden" name="require_cookies" value="true">'
        . '<button type="submit" class="btn btn-primary">' . h($label) . '</button>'
        . '</form>';
}

/**
 * The layout of a converted classic calendar page: the classic calendar as
 * one box bound to the section classic_calendar. Pure.
 *
 * @return array the widget's tree
 */
function pg_sw_classic_calendar_tree()
{
    return array('type' => 'root', 'props' => array(), 'children' => array(
        array('type' => 'semantic', 'props' => array(
            'tag' => 'div', 'cssClass' => '', 'customName' => lang('Classic calendar'),
            '_bindings' => array('section' => 'classic_calendar')), 'children' => array()),
    ));
}

/**
 * Whether a layout draws the classic calendar, and whether nothing else in
 * it reads the calendar's events, so that they need no second reading. Pure.
 *
 * @param string $tree_json
 * @return string '' (not drawn), 'beside' other bound elements or 'alone'
 */
function pg_sw_classic_calendar_drawn($tree_json)
{
    if (!preg_match('/"section"\s*:\s*"classic_calendar"/', (string) $tree_json)) {
        return '';
    }

    return preg_match('/loop_area|\^\^__|"__|eo_visible_if|month_grid|calendar_picker/', (string) $tree_json) ? 'beside' : 'alone';
}

/**
 * The section classic_calendar: the calendar as the classic calendar page
 * draws it, with its own month table, week, upcoming list, picker and links,
 * for the calendars and settings of the widget.
 *
 * @param array  $cfg        the widget's settings
 * @param array  $calendars  id and name of each calendar of the widget
 * @return string HTML
 */
function pg_sw_classic_calendar_html($cfg, $calendars)
{
    require_once(PG_FUNCTIONS_DIR . '/get_calendar_view_screen_content.php');

    return get_calendar_view_screen_content(array(
        'current_page_id'             => _pg_sw_current_page_id(),
        'default_view'                => (string) ($cfg['default_view'] ?? 'monthly'),
        'number_of_upcoming_events'   => (int) ($cfg['number_of_upcoming_events'] ?? 0),
        'calendar_event_view_page_id' => (int) ($cfg['event_page_id'] ?? 0),
        'calendars'                   => $calendars,
        'device_type'                 => (string) ($_SESSION['software']['device_type'] ?? 'desktop'),
    ));
}

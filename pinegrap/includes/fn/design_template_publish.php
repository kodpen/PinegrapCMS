<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What publishing a design opened from a template sets up on the site. A
 * template lists the features it needs in its top-level `features` key, each
 * one switch of Site Settings > Features or the shop; the Publish sheet lists
 * the ones that are off first and switches them on before the save. A
 * feature is switched on, never off.
 *
 * The set-ups are a list (pg_design_template_publish_setups()): each has a
 * preview, the lines the sheet shows, and a run, what it does: 'features'
 * here, 'booking' (the template's sample services and hours) and
 * 'booking_mail' (its e-mails) in
 * includes/fn/design_template_booking.php, 'events' (its sample calendar
 * events) in includes/fn/design_template_events.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/design_template_booking.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/design_template_events.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/design_template_replace.php');

/**
 * The names a template's `features` may hold, each the key of its row on
 * the Modules board (pg_features_module_order()). Accounting is left out (its
 * own category switches it, with its set-up), as are Content approval (it
 * holds the editors' saves; only a designer or an administrator sets it) and
 * Mobile view (it turns the page cache off). Pure.
 *
 * @return string[]
 */
function pg_design_template_feature_names()
{
    return array('commerce', 'forms', 'calendars', 'workspace', 'courses', 'tickets', 'ads',
        'auto_dialogs', 'sharing', 'site_push', 'maps', 'page_clicks');
}

/**
 * The template's `features` that are known, once each, in its order. Pure.
 *
 * @param array $tpl a template (pg_design_template())
 * @return string[]
 */
function pg_design_template_features($tpl)
{
    $known = array_flip(pg_design_template_feature_names());
    $out = array();

    foreach (_pg_design_template_feature_list($tpl) as $name) {
        if (isset($known[$name]) && !in_array($name, $out, true)) {
            $out[] = $name;
        }
    }

    return $out;
}

/**
 * The template's `features` entries that name no known switch: a value that
 * is not a string, or a name pg_design_template_feature_names() lacks. A
 * `features` key that is not a list is one such entry. Pure.
 *
 * @param array $tpl
 * @return string[] the entries as text
 */
function pg_design_template_features_unknown($tpl)
{
    if (is_array($tpl) && array_key_exists('features', $tpl) && !is_array($tpl['features'])) {
        return array(is_scalar($tpl['features']) ? (string) $tpl['features'] : gettype($tpl['features']));
    }

    $known = array_flip(pg_design_template_feature_names());
    $out = array();

    foreach ((is_array($tpl) && isset($tpl['features']) && is_array($tpl['features'])) ? $tpl['features'] : array() as $name) {
        if (!is_string($name)) {
            $out[] = is_scalar($name) ? (string) $name : gettype($name);
        } elseif (!isset($known[$name])) {
            $out[] = $name;
        }
    }

    return $out;
}

// The `features` entries that are strings.
function _pg_design_template_feature_list($tpl)
{
    $list = (is_array($tpl) && isset($tpl['features']) && is_array($tpl['features'])) ? $tpl['features'] : array();

    return array_values(array_filter($list, 'is_string'));
}

/**
 * A feature's name as the Modules board shows it.
 *
 * @param string $name one of pg_design_template_feature_names()
 * @return string
 */
function pg_design_template_feature_label($name)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/features_modules.php');
    $face = pg_features_module_face($name);

    return (string) $face['name'];
}

// The config column of a switch kept on the config row, '' for one kept in
// config_text.
function _pg_design_template_feature_column($name)
{
    $columns = array('commerce' => 'ecommerce', 'forms' => 'forms', 'calendars' => 'calendars',
        'workspace' => 'workspace_enabled', 'ads' => 'ads', 'auto_dialogs' => 'auto_dialogs',
        'sharing' => 'social_networking');

    return isset($columns[$name]) ? $columns[$name] : '';
}

/**
 * Whether this install has the feature: its column, its tables, its module.
 *
 * @param string $name
 * @return bool
 */
function pg_design_template_feature_available($name)
{
    $column = _pg_design_template_feature_column($name);

    if ($column !== '') {
        return (bool) pg_schema_has('config', $column);
    }

    if (!pg_schema_has('config_text')) {
        return false;
    }

    switch ($name) {
        case 'courses':
            return function_exists('pg_course_ready') && pg_course_ready();
        case 'tickets':
            return function_exists('pg_event_tickets_ready') && pg_event_tickets_ready();
        case 'site_push':
            return function_exists('pg_site_push_ready') && pg_site_push_ready();
        case 'maps':
            return true;
        case 'page_clicks':
            return function_exists('pg_page_clicks_ready') && pg_page_clicks_ready();
    }

    return false;
}

/**
 * Whether the feature's switch is on, read now (not from this request's
 * constants).
 *
 * @param string $name
 * @return bool
 */
function pg_design_template_feature_on($name)
{
    $column = _pg_design_template_feature_column($name);

    if ($column !== '') {
        return (int) db_value("SELECT `" . $column . "` FROM config LIMIT 1") === 1;
    }

    switch ($name) {
        case 'courses':
            return pg_course_switch_on();
        case 'tickets':
            return pg_event_tickets_switch_on();
        case 'site_push':
            return pg_site_push_switch_on();
        case 'maps':
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/config_text.php');
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/place_tiles.php');
            return pg_place_tiles_switch_on();
        case 'page_clicks':
            return pg_page_clicks_switch_on();
    }

    return false;
}

/**
 * Switches the feature on through the saver Settings > Features uses.
 *
 * @param string $name
 * @return bool whether it was written
 */
function pg_design_template_feature_switch_on($name)
{
    $column = _pg_design_template_feature_column($name);

    if ($column !== '') {
        $was_on = pg_design_template_feature_on($name);
        $done = db("UPDATE config SET `" . $column . "` = '1', last_modified_timestamp = UNIX_TIMESTAMP()") !== false;

        // The Workspace brings its scheduled job.
        if ($done && ($name === 'workspace')) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/workspace_job.php');
            pg_workspace_job_switch_on($was_on);
        }

        return $done;
    }

    switch ($name) {
        case 'courses':
            return (bool) pg_course_switch_save(true);
        case 'tickets':
            return (bool) pg_event_tickets_switch_save(true);
        case 'site_push':
            return (bool) pg_site_push_switch_save(true);
        case 'maps':
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/config_text.php');
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/place_tiles.php');
            return (bool) pg_place_tiles_switch_save(true);
        case 'page_clicks':
            return (bool) pg_page_clicks_switch_save(true);
    }

    return false;
}

/**
 * The template's features this install has and that are off now.
 *
 * @param array $tpl
 * @return string[]
 */
function pg_design_template_features_off($tpl)
{
    $out = array();

    foreach (pg_design_template_features($tpl) as $name) {
        if (pg_design_template_feature_available($name) && !pg_design_template_feature_on($name)) {
            $out[] = $name;
        }
    }

    return $out;
}

/**
 * Whether the user may have Publish set the site up: one who may change
 * Site Settings > Features (role 0 to 2, pg_settings_gate_open()).
 *
 * @param array $user
 * @return bool
 */
function pg_design_template_publish_may($user)
{
    return is_array($user) && isset($user['role']) && (int) $user['role'] <= 2;
}

/**
 * The feature whose switch meets a template part's `requires`: 'ecommerce'
 * (the shop pages) is met by 'commerce'. '' for a requirement no feature of
 * pg_design_template_feature_names() meets. Pure.
 *
 * @param string $requirement
 * @return string
 */
function pg_design_template_requirement_feature($requirement)
{
    $features = array('ecommerce' => 'commerce');

    return (is_string($requirement) && isset($features[$requirement])) ? $features[$requirement] : '';
}

/**
 * Whether a template part's `requires` is met for the template opened by
 * $user: met on the site now, or met once Publish runs the template's own
 * set-up - the template's `features` switch it on, this install has the
 * feature and the user may run the set-up (pg_design_template_publish_may()).
 * Opening and installing a template use it, so the pages Publish switches a
 * feature on for are in the design. Pure when $met and $available are.
 *
 * @param array    $tpl a template (pg_design_template())
 * @param string   $requirement a part's `requires`
 * @param array    $user the user opening the template
 * @param callable $met function (string $requirement): bool, the site now
 * @param callable $available function (string $feature): bool, the install has it
 * @return bool
 */
function pg_design_template_requirement_met($tpl, $requirement, $user, $met = '_pg_tpl_requirement_met', $available = 'pg_design_template_feature_available')
{
    if (call_user_func($met, $requirement)) {
        return true;
    }

    $feature = pg_design_template_requirement_feature($requirement);

    return $feature !== ''
        && pg_design_template_publish_may($user)
        && in_array($feature, pg_design_template_features($tpl), true)
        && call_user_func($available, $feature);
}

/**
 * The set-ups Publish runs for a design opened from a template, in the
 * order the sheet lists them. Each: preview($tpl, $user) => items, run($tpl, $user)
 * => items done, note => the line under the preview when it has items. An
 * item is array('setup', 'key', 'icon', 'label', 'line'); the line,
 * when not '', is drawn beside the label.
 *
 * @return array key => array('preview' => callable, 'run' => callable)
 */
function pg_design_template_publish_setups()
{
    return array(
        'features' => array(
            'preview' => 'pg_design_template_features_preview',
            'run'     => 'pg_design_template_features_run',
            'note'    => lang('The template needs these: Publish switches them on in Site Settings, Features, where you can switch them off later.'),
        ),
        'booking' => array(
            'preview' => 'pg_design_template_booking_preview',
            'run'     => 'pg_design_template_booking_run',
            'note'    => lang('Sample services for the booking page: change them, or add your team, in Settings, Bookings.'),
        ),
        'booking_mail' => array(
            'preview' => 'pg_design_template_booking_mail_preview',
            'run'     => 'pg_design_template_booking_mail_run',
            'note'    => lang('The customer gets these e-mails about a booking: change their words, or switch one off, in Communication, Automatic sends.'),
        ),
        'events' => array(
            'preview' => 'pg_design_template_events_preview',
            'run'     => 'pg_design_template_events_run',
            'note'    => lang('Sample events for the calendar page, dated from today: change or delete them in Calendars.'),
        ),
    );
}

/**
 * The items of the switches Publish turns on. Pure but for lang().
 *
 * @param string[] $names
 * @return array
 */
function pg_design_template_features_items($names)
{
    $items = array();

    foreach ($names as $name) {
        $items[] = array(
            'setup' => 'features',
            'key'   => $name,
            'label' => pg_design_template_feature_label($name),
            'icon'  => 'bi-toggle-on',
            'line'  => '',
        );
    }

    return $items;
}

/**
 * @param array $tpl
 * @return array items
 */
function pg_design_template_features_preview($tpl)
{
    return pg_design_template_features_items(pg_design_template_features_off($tpl));
}

/**
 * Switches on the template's features that are off and logs them.
 *
 * @param array $tpl
 * @param array $user
 * @return array items switched on
 */
function pg_design_template_features_run($tpl, $user)
{
    $done = array();

    foreach (pg_design_template_features_off($tpl) as $name) {
        if (pg_design_template_feature_switch_on($name)) {
            $done[] = $name;
        }
    }

    if ($done) {
        $labels = array_map('pg_design_template_feature_label', $done);
        log_activity(lang(array(
            'string' => 'publishing the design template "{var:1}" switched on: {var:2}',
            'vars'   => array(isset($tpl['name']) ? (string) $tpl['name'] : '', implode(', ', $labels)))),
            isset($user['username']) ? (string) $user['username'] : '');
    }

    return pg_design_template_features_items($done);
}

/**
 * What Publish will set up for the template: every set-up's items, in the
 * order of pg_design_template_publish_setups(). Nothing for a user who may
 * not change the settings.
 *
 * @param array $tpl
 * @param array $user
 * @return array items
 */
function pg_design_template_publish_preview($tpl, $user)
{
    if (!is_array($tpl) || !pg_design_template_publish_may($user)) {
        return array();
    }

    $items = array();

    foreach (pg_design_template_publish_setups() as $setup) {
        $items = array_merge($items, (array) call_user_func($setup['preview'], $tpl, $user));
    }

    return $items;
}

/**
 * Runs every set-up for the template; each does only what is still missing,
 * so a second run does nothing.
 *
 * @param array $tpl
 * @param array $user
 * @return array items done
 */
function pg_design_template_publish_run($tpl, $user)
{
    if (!is_array($tpl) || !pg_design_template_publish_may($user)) {
        return array();
    }

    $done = array();

    foreach (pg_design_template_publish_setups() as $setup) {
        $done = array_merge($done, (array) call_user_func($setup['run'], $tpl, $user));
    }

    // The set-up journey learns what the template needs (its purpose, its
    // "Booking hours" step), whether or not anything was made now.
    if (function_exists('pg_launch_journey_template_noted') && isset($tpl['id'])) {
        pg_launch_journey_template_noted((string) $tpl['id']);
    }

    return $done;
}

/**
 * The notes under the preview, one a set-up that has items, joined by a
 * space. Pure but for lang().
 *
 * @param array $items as pg_design_template_publish_preview()
 * @return string
 */
function pg_design_template_publish_note($items)
{
    $notes = array();

    foreach (pg_design_template_publish_setups() as $key => $setup) {
        foreach ($items as $item) {
            if (isset($item['setup']) && ($item['setup'] === $key)) {
                $notes[] = $setup['note'];
                break;
            }
        }
    }

    return implode(' ', $notes);
}

/**
 * A starter layout with the parts a template adds to it ('starter_add' of a
 * widget whose 'tree' is 'starter'): each entry's nodes go right after the
 * first element whose text is bound to the token it names ('after'). The
 * layout stays the editor's, so what is put right in it reaches the
 * template too. A token the layout does not show adds nothing. Twin of
 * _swStarterAdd() in style_designer.src.js. Pure.
 *
 * @param array $tree
 * @param mixed $adds  list of ['after' => token, 'nodes' => list of nodes]
 * @return array
 */
function pg_design_template_starter_add($tree, $adds)
{
    foreach (is_array($adds) ? $adds : array() as $add) {
        if (!is_array($add) || empty($add['after']) || empty($add['nodes']) || !is_array($add['nodes'])) continue;
        $put = function (&$node) use (&$put, $add) {
            if (!is_array($node) || empty($node['children']) || !is_array($node['children'])) return false;
            foreach (array_keys($node['children']) as $place => $i) {
                $bound = isset($node['children'][$i]['props']['_bindings']['text']) ? $node['children'][$i]['props']['_bindings']['text'] : '';
                if ($bound === $add['after']) {
                    array_splice($node['children'], $place + 1, 0, array_values($add['nodes']));
                    return true;
                }
                if ($put($node['children'][$i])) return true;
            }
            return false;
        };
        if (is_array($tree)) $put($tree);
    }
    return $tree;
}

<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Site Settings - Team and working hours: the departments (each created or
 * changed in a drawer), the team members (each a list row, edited in a
 * drawer: job title, working day, taken out of the team), the team's task
 * labels (each made or changed in a drawer, moved to the archive by its
 * button), the Workspace defaults (the hours of a working day, the
 * working week, the hours a task with no estimate counts as), and the
 * working calendar (days off kept by hand, public holiday calendar
 * addresses and the days read from them).
 *
 * Each part is one folded row (includes/settings/fold.php) holding its card
 * unchanged; the rows' names and lines of state are in
 * includes/workspace/team_fold.php. Fills $pg_settings_cards with the rows.
 * Which cards belong here is said once, in includes/settings/registry.php;
 * this file holds them, and workspace_team.save.php writes what they edit. The fields
 * are named ws_* so they stay apart from every other category's.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_SETTINGS_ENTRY')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/team_settings.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/team_fold.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistants_fold.php');
require_once(PG_FUNCTIONS_DIR . '/includes/settings/fold.php');

// A drawer sits outside the settings form (the dialog's drawer host, or the
// page's Bootstrap drawer after the form), so its fields and its button join
// the form by its id: the department is saved with the pane's Save path.
$ws_form = !empty($pg_settings_in_dialog) ? 'pg_settings_modal_form' : 'pg_settings_page_form';
$ws_viewer = ws_viewer($user);
$ws_departments = ws_departments(true, true);
$ws_people_by_id = ws_people(ws_team_ids());
$ws_candidates = ws_settings_candidates();

// Each part is one folded row: key => its card and its line of state.
$ws_parts = array();

// A list shows five rows, then "Show all N" opens a drawer with every
// row; inside the dialog a drawer opens another over it by the dialog's
// own trigger.
$ws_in_dialog = !empty($pg_settings_in_dialog);
$ws_list = function ($key, $rows, $title) use (&$pg_settings_modals, $ws_in_dialog) {
    $shown = '';

    foreach (ws_team_fold_people_cut(array_keys($rows)) as $ws_row_id) {
        $shown .= $rows[$ws_row_id];
    }

    if (count($rows) > 5) {
        $all = implode('', $rows);

        if ($ws_in_dialog) {
            $all = str_replace('data-bs-toggle="drawer"', 'data-pgdrawer="open"', $all);
        }

        $pg_settings_modals[] = pg_settings_drawer('pgset-' . $key . '-all', h($title), $all, $ws_in_dialog);
    }

    return $shown . ws_assistants_show_all_html($key, count($rows));
};

// ── Departments ──
$ws_department_rows = '';

foreach ($ws_departments as $ws_department) {
    $ws_id = (int) $ws_department['id'];
    $ws_channel = ((int) $ws_department['channel_id'] > 0) ? ws_channel($ws_department['channel_id']) : null;
    $ws_archive_label = $ws_department['archived'] ? lang('Bring it back') : lang('Move to the archive');

    $ws_department_rows .= ws_settings_department_row_html($ws_department, $ws_people_by_id, $ws_channel, '
                    <button type="button" class="pg-button pg-button-quiet pg-button-sm" data-bs-toggle="drawer" data-bs-target="#pgset-ws-dept-' . $ws_id . '" aria-controls="pgset-ws-dept-' . $ws_id . '" title="' . h(lang('Edit')) . '" aria-label="' . h(lang(array('string' => '{var:1}: {var:2}', 'vars' => array(lang('Edit'), $ws_department['name'])))) . '"><i class="bi bi-pencil" aria-hidden="true"></i><span class="pg-btn-label">' . h(lang('Edit')) . '</span></button>
                    <button type="submit" name="ws_department_archive" value="' . $ws_id . '" class="pg-icon-button pg-icon-button-sm" title="' . h($ws_archive_label) . '" aria-label="' . h(lang(array('string' => '{var:1}: {var:2}', 'vars' => array($ws_archive_label, $ws_department['name'])))) . '"><i class="bi ' . ($ws_department['archived'] ? 'bi-arrow-counterclockwise' : 'bi-archive') . '" aria-hidden="true"></i></button>');

    $pg_settings_modals[] = ws_settings_department_drawer($ws_department, ws_settings_department_primary_ids($ws_id), $ws_channel, $ws_form, !empty($pg_settings_in_dialog));
}

$pg_settings_modals[] = ws_settings_department_drawer(null, array(), null, $ws_form, !empty($pg_settings_in_dialog));

if ($ws_department_rows === '') {
    $ws_department_rows = '<p class="pg-text-meta mb-0">' . h(lang('No departments yet. A department groups people so work can be handed to it and its lead sees its board.')) . '</p>';
}

$ws_parts['ws-departments'] = array('html' => '
    <div id="pgset-ws-departments" class="pg-set-card">
        <div class="card">
            <div class="card-header bg-reset border-0 d-flex align-items-center gap-3">
                <span class="pg-title-section ws-grow">' . h(lang('Departments')) . '</span>
                <button type="button" class="pg-button pg-button-quiet pg-button-sm" data-bs-toggle="drawer" data-bs-target="#pgset-ws-dept-0" aria-controls="pgset-ws-dept-0"><i class="bi bi-plus-lg" aria-hidden="true"></i>' . h(lang('New department')) . '</button>
            </div>
            <div class="card-body">
                ' . $ws_department_rows . '
            </div>
        </div>
    </div>') + ws_team_fold_departments(ws_team_fold_facts_departments($ws_departments));

// ── Team members ──
// A member is a list row; Edit opens the member's drawer, whose fields join
// the settings form by its id. Five rows stand in the pane, the rest in the
// drawer "Show all N" opens, where a row's Edit opens the member's drawer
// over it.
$ws_decimal = pg_number_separators()['decimal'];
$ws_week = array('day_minutes' => (int) WS_DAY_MINUTES, 'workdays' => ws_workweek());
$ws_person_rows = array();
$ws_leave_people = ws_workdays_ready() ? ws_leave_people($ws_viewer) : array();

foreach ($ws_candidates as $ws_person) {
    $ws_person_id = (int) $ws_person['id'];
    $ws_person_rows[$ws_person_id] = ws_settings_person_row_html($ws_person, ws_team_fold_person_line($ws_person, $ws_week, $ws_decimal), isset($ws_leave_people[$ws_person_id]));
    $pg_settings_modals[] = ws_settings_person_drawer($ws_person, $ws_viewer, function ($field) use ($ws_person_id) {
        return 'ws_people[' . $ws_person_id . '][' . $field . ']';
    }, $ws_form, !empty($pg_settings_in_dialog));
}

$ws_parts['ws-people'] = array('html' => '
    <div id="pgset-ws-people" class="pg-set-card">
        <div class="card">
            <div class="card-header bg-reset border-0 pg-title-section">
                ' . h(lang('Team members')) . '
            </div>
            <div class="card-body">
                <div class="ws-people-list">' . $ws_list('ws-people', $ws_person_rows, lang('Team members')) . '</div>
                <div class="pg-field-help">' . h(lang('Every administrator, designer and manager is in the team, unless taken out of it on this screen.')) . ' ' . h(lang('A basic user joins the team when the Workspace right is switched on in their user settings. The same place gives them the right to hand work to others, to see the whole team\'s board and to change these settings.')) . ' <a href="view_users.php">' . h(lang('Users')) . '</a></div>
            </div>
        </div>
    </div>') + ws_team_fold_people(ws_team_fold_facts_people($ws_candidates));

// ── Labels ──
// The team's task labels: a row each, Edit opens its drawer, the archive
// button moves it to the archive or brings it back. A channel's own labels
// are made and changed where its tasks are, not here.
if (ws_labels_ready()) {
    $ws_labels = ws_labels_rows(0, true);
    $ws_label_counts = ws_label_task_counts(array_column($ws_labels, 'id'));
    $ws_label_rows = array();
    $ws_label_facts = array('active' => 0, 'archived' => 0);
    $ws_label_tones = array();

    foreach ($ws_labels as $ws_label) {
        $ws_id = (int) $ws_label['id'];
        $ws_archived = ((int) $ws_label['archived_at'] > 0);
        $ws_archive_label = $ws_archived ? lang('Bring it back') : lang('Move to the archive');
        $ws_label_facts[$ws_archived ? 'archived' : 'active']++;
        $ws_label_tones[] = (string) $ws_label['tone'];

        $ws_label_rows[$ws_id] = ws_settings_label_row_html($ws_label, $ws_label_counts[$ws_id] ?? 0, '
                    <button type="button" class="pg-button pg-button-quiet pg-button-sm" data-bs-toggle="drawer" data-bs-target="#pgset-ws-label-' . $ws_id . '" aria-controls="pgset-ws-label-' . $ws_id . '" title="' . h(lang('Edit')) . '" aria-label="' . h(lang(array('string' => '{var:1}: {var:2}', 'vars' => array(lang('Edit'), $ws_label['name'])))) . '"><i class="bi bi-pencil" aria-hidden="true"></i><span class="pg-btn-label">' . h(lang('Edit')) . '</span></button>
                    <button type="submit" name="ws_label_archive" value="' . $ws_id . '" class="pg-icon-button pg-icon-button-sm" title="' . h($ws_archive_label) . '" aria-label="' . h(lang(array('string' => '{var:1}: {var:2}', 'vars' => array($ws_archive_label, $ws_label['name'])))) . '"><i class="bi ' . ($ws_archived ? 'bi-arrow-counterclockwise' : 'bi-archive') . '" aria-hidden="true"></i></button>');

        $pg_settings_modals[] = ws_settings_label_drawer($ws_label, '', $ws_form, $ws_in_dialog);
    }

    $pg_settings_modals[] = ws_settings_label_drawer(null, ws_label_next_tone($ws_label_tones), $ws_form, $ws_in_dialog);

    $ws_parts['ws-labels'] = array('html' => '
    <div id="pgset-ws-labels" class="pg-set-card">
        <div class="card">
            <div class="card-header bg-reset border-0 d-flex align-items-center gap-3">
                <span class="pg-title-section ws-grow">' . h(lang('Labels')) . '</span>
                <button type="button" class="pg-button pg-button-quiet pg-button-sm" data-bs-toggle="drawer" data-bs-target="#pgset-ws-label-0" aria-controls="pgset-ws-label-0"><i class="bi bi-plus-lg" aria-hidden="true"></i>' . h(lang('New label')) . '</button>
            </div>
            <div class="card-body">
                ' . ($ws_label_rows ? $ws_list('ws-labels', $ws_label_rows, lang('Labels')) : '<p class="pg-text-meta mb-0">' . h(lang('No label yet. A label names a kind of work in a colour, and every channel\'s tasks can carry the team\'s labels.')) . '</p>') . '
                <div class="pg-field-help">' . h(lang(array('string' => 'The team keeps {var:1} labels at most, a task carries {var:2}. An archived label stays on its tasks and is no longer offered.', 'vars' => array(WS_LABELS_TEAM_MAX, WS_TASK_LABELS_MAX)))) . '</div>
            </div>
        </div>
    </div>') + ws_team_fold_labels($ws_label_facts);
}

// ── Working week ──
// The card keeps its id and its old heading "Defaults", a search word; the
// row is named Working week (ws_team_fold_face()).
$ws_parts['ws-defaults'] = array('html' => '
    <div id="pgset-ws-defaults" class="pg-set-card">
        <div class="card">
            <div class="card-header bg-reset border-0 pg-title-section">
                ' . h(lang('Defaults')) . '
            </div>
            <div class="card-body">
                <div class="row gy-5">
                    <div class="col-12">
                        <label class="pg-field-label" for="ws_day_hours">' . h(lang('Hours in a working day')) . '</label>
                        <input class="pg-input" type="text" inputmode="decimal" name="ws_day_hours" id="ws_day_hours" value="' . h(ws_settings_hours(WS_DAY_MINUTES)) . '">
                    </div>
                    <div class="col-12">
                        <div class="pg-field-label">' . h(lang('Working days')) . '</div>
                        ' . ws_settings_days_html('ws_workdays', (int) WS_WORKDAYS, 'ws_default_day') . '
                        ' . (ws_workdays_ready() ? '<div class="mt-3"><button type="button" class="pg-button pg-button-quiet pg-button-sm" data-pg-set-goto="pgset-ws-calendar"><i class="bi bi-calendar-week" aria-hidden="true"></i>' . h(lang('Open the Working calendar')) . '</button></div>' : '') . '
                    </div>
                    <div class="col-12">
                        <label class="pg-field-label" for="ws_default_task_hours">' . h(lang('A task with no estimate counts as (hours)')) . '</label>
                        <input class="pg-input" type="text" inputmode="decimal" name="ws_default_task_hours" id="ws_default_task_hours" value="' . h(ws_settings_hours(WS_DEFAULT_TASK_MINUTES)) . '" aria-describedby="ws_default_task_hours_help">
                        <div class="pg-field-help" id="ws_default_task_hours_help">' . h(lang('The board spreads a task\'s estimate over the working days between its start and its due date, and warns when a day goes over.')) . '</div>
                    </div>
                </div>
            </div>
        </div>
    </div>') + ws_team_fold_week($ws_week, $ws_decimal);

// ── Working calendar ──
// Its row actions are named submit buttons of the settings form, run after
// the pane is saved; adding a holiday or a calendar address and a calendar's
// days open in drawers, whose fields join the form by its id.
if (ws_workdays_ready()) {
    $ws_button = function ($action, $values, $class, $inner, $label) use ($ws_form) {
        list($name, $value) = ws_holidays_settings_button($action, $values);

        return '<button type="submit" name="' . h($name) . '" value="' . (int) $value . '" form="' . h($ws_form) . '" class="' . h($class) . '"'
            . (($label !== '') ? ' title="' . h(lang('Remove')) . '" aria-label="' . h($label) . '"' : '') . '>' . $inner . '</button>';
    };
    $ws_drawer_button = function ($id, $class, $inner, $label = '', $attr = '') {
        return '<button type="button" class="' . $class . '" data-bs-toggle="drawer" data-bs-target="#' . $id . '" aria-controls="' . $id . '"' . $attr
            . (($label !== '') ? ' aria-label="' . h($label) . '"' : '') . '>' . $inner . '</button>';
    };
    $ws_calendar_departments = ws_departments();
    $ws_feed_rows = ws_holiday_feeds();
    $ws_feeds = array();

    foreach ($ws_feed_rows as $ws_feed) {
        $ws_id = (int) $ws_feed['id'];
        $ws_days = ws_holiday_feed_days_html($ws_feed, $ws_button);
        $ws_feeds[$ws_id] = ws_holiday_feed_row_html($ws_feed, $ws_departments, $ws_days['left_out'], $ws_button, ($ws_days['count'] > 0)
            ? $ws_drawer_button('pgset-ws-feed-' . $ws_id, 'pg-button pg-button-quiet pg-button-sm', '<i class="bi bi-list-ul" aria-hidden="true"></i>' . h(lang(array('string' => 'Days ({var:1})', 'vars' => $ws_days['count']))), lang(array('string' => 'Days from this calendar ({var:1})', 'vars' => $ws_days['count'])))
            : '');

        if ($ws_days['count'] > 0) {
            $pg_settings_modals[] = pg_settings_drawer('pgset-ws-feed-' . $ws_id, h($ws_feed['name']), '
            <p class="pg-text-meta">' . h(lang('A day that is not a day off at this company can be left out; reading the calendar again keeps the choice.')) . '</p>
            <ul class="list-unstyled pg-text-meta mb-0">' . $ws_days['html'] . '</ul>', !empty($pg_settings_in_dialog));
        }
    }

    $ws_leaves = ws_leaves_kept($ws_viewer);
    $ws_holiday_rows = ws_holidays_list_rows($ws_departments, $ws_button, $ws_leaves);
    $ws_holidays_html = $ws_holiday_rows
        ? $ws_list('ws-holidays', $ws_holiday_rows, lang('Days off'))
        : '<p class="pg-text-meta mb-0">' . h(lang('No holiday or leave written yet.')) . '</p>';
    $ws_feeds_html = $ws_feeds
        ? $ws_list('ws-feeds', $ws_feeds, lang('Calendar addresses'))
        : '<p class="pg-text-meta mb-0">' . h(lang('No calendar address yet. A public holiday calendar adds the country\'s days off by itself.')) . '</p>';

    $ws_name = function ($action) {
        return function ($field) use ($action) {
            return ws_holidays_settings_field($action, $field);
        };
    };

    $pg_settings_modals[] = pg_settings_drawer('pgset-ws-holiday-new', h(lang('Add a holiday or a leave')), ws_holidays_add_fields_html('holiday_add', $ws_calendar_departments, $ws_name('holiday_add'), 'pgset_ws_hol_', $ws_form, $ws_leave_people) . '
                            </div>
            <button type="submit" name="ws_holiday_add" value="1" form="' . h($ws_form) . '" class="pg-button pg-button-fill mt-5">' . h(lang('Add')) . '</button>', !empty($pg_settings_in_dialog));

    $pg_settings_modals[] = pg_settings_drawer('pgset-ws-feed-new', h(lang('Add a calendar address')), ws_holiday_feeds_intro_html() . ws_holidays_add_fields_html('feed_add', $ws_calendar_departments, $ws_name('feed_add'), 'pgset_ws_feed_', $ws_form) . '
                    </div>
            <button type="submit" name="ws_feed_add" value="1" form="' . h($ws_form) . '" class="pg-button pg-button-fill mt-5">' . h(lang('Add and read')) . '</button>', !empty($pg_settings_in_dialog));

    $ws_parts['ws-calendar'] = array('html' => '
    <div id="pgset-ws-calendar" class="pg-set-card">
        <div class="card">
            <div class="card-header bg-reset border-0 pg-title-section">
                ' . h(lang('Working calendar')) . '
            </div>
            <div class="card-body">
                ' . ws_holidays_settings_intro_html() . '
                <div class="d-flex flex-wrap align-items-center gap-3 mb-2">
                    <h3 class="pg-group-label mb-0 ws-grow">' . h(lang('Days off')) . '</h3>
                    ' . $ws_drawer_button('pgset-ws-holiday-new', 'pg-button pg-button-quiet pg-button-sm', '<i class="bi bi-plus-lg" aria-hidden="true"></i>' . h(lang('Add a holiday or a leave')), '', ' data-pg-ws-give-leave=""') . '
                </div>
                ' . $ws_holidays_html . '
                <div class="mt-5">' . ws_holidays_next_html($ws_departments) . '</div>
                <div class="d-flex flex-wrap align-items-center gap-3 mt-7 mb-2">
                    <h3 class="pg-group-label mb-0 ws-grow">' . h(lang('Calendar addresses')) . '</h3>
                    ' . $ws_drawer_button('pgset-ws-feed-new', 'pg-button pg-button-quiet pg-button-sm', '<i class="bi bi-plus-lg" aria-hidden="true"></i>' . h(lang('Add a calendar address'))) . '
                </div>
                ' . $ws_feeds_html . '
            </div>
        </div>
    </div>' . get_date_picker_format() . pg_fields_script()) + ws_team_fold_calendar(ws_team_fold_facts_calendar(ws_holiday_year((int) date('Y')), $ws_feed_rows, count($ws_holiday_rows) - count($ws_leaves), count($ws_leaves)));
}

// "Give leave" on a member's row chooses that member in the add drawer, and
// the add button takes such a choice back; with a person chosen the drawer
// says the name is optional and offers no "Every year". Bound once on the
// document, before the drawer opens: the pane's markup is replaced on every
// visit.
if (ws_workdays_ready()) {
    $pg_settings_scripts[] = '
    <script>
        (function () {
            if (window.pgWsGiveLeaveBound) {
                return;
            }

            window.pgWsGiveLeaveBound = true;

            function follow(whom) {
                var drawer = whom.closest("#pgset-ws-holiday-new");
                var leave = whom.value.indexOf("person-") === 0;

                if (!drawer) {
                    return;
                }

                drawer.querySelectorAll("[data-pg-ws-leave-only]").forEach(function (el) {
                    el.classList.toggle("d-none", !leave);
                });
                drawer.querySelectorAll("[data-pg-ws-day-off-only]").forEach(function (el) {
                    var box = el.querySelector("input[type=checkbox]");

                    el.classList.toggle("d-none", leave);

                    if (leave && box && box.checked) {
                        box.checked = false;
                        box.dispatchEvent(new Event("change", {bubbles: true}));
                    }
                });
            }

            function choose(whom, value) {
                if (whom.value !== value) {
                    whom.value = value;
                    whom.dispatchEvent(new Event("change", {bubbles: true}));
                }

                follow(whom);
            }

            document.addEventListener("change", function (event) {
                if (event.target.matches("[data-pg-ws-whom]")) {
                    follow(event.target);
                }
            });

            document.addEventListener("click", function (event) {
                var button = event.target.closest("[data-pg-ws-give-leave]");
                var whom = button ? document.querySelector("#pgset-ws-holiday-new [data-pg-ws-whom]") : null;
                var person = button ? button.getAttribute("data-pg-ws-give-leave") : "";

                if (!whom) {
                    return;
                }

                if (person !== "") {
                    choose(whom, person);
                    whom.setAttribute("data-pg-ws-given", person);
                } else if (whom.getAttribute("data-pg-ws-given") === whom.value) {
                    choose(whom, "0");
                    whom.removeAttribute("data-pg-ws-given");
                } else {
                    follow(whom);
                }
            }, true);
        })();
    </script>';
}

// ── The rows ──
$ws_rows = array();

foreach (ws_team_fold_order(ws_workdays_ready(), ws_labels_ready()) as $ws_key) {
    if (isset($ws_parts[$ws_key])) {
        $ws_rows[] = array('key' => $ws_key) + ws_team_fold_face($ws_key) + $ws_parts[$ws_key];
    }
}

$ws_card = pg_settings_fold($ws_rows);

// The repeating tasks and the calendar addresses wait for a scheduled job.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/workspace_job.php');

if ($ws_card !== '') {
    $pg_settings_cards[] = pg_workspace_job_line($user, true) . $ws_card;
}

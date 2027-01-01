<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Site Settings - what Team and working hours writes: the team members' rows
 * and the Workspace defaults with the pane's Save, then the job of the card
 * button that asked for the save: a department's drawer (ws_department_save),
 * a department's archive button (ws_department_archive) or a Working calendar
 * button (ws_holidays_settings_request(): a holiday or a calendar address
 * added from its drawer, removed, read again, or one of its days left out).
 *
 * Runs in the scope of includes/settings/screen.php or of
 * pg_settings_apply(), after the token check and after post_value() is
 * defined. The checks and the writes are the ones Workspace Settings uses
 * (includes/workspace/team_settings.php, ws_settings_defaults_save(),
 * ws_holidays_settings_post()), so a
 * form still open there saves the same way. Everything is checked before
 * anything is written: a refused value is marked on its field and nothing is
 * stored.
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

$ws_viewer = ws_viewer($user);

// Team members: only the rows posted are written, so a request without the
// table changes nobody.
$ws_candidates = ws_settings_candidates();
$ws_people = ws_settings_people_check($ws_viewer, $ws_candidates, post_value('ws_people'));

foreach ($ws_people['refused'] as $ws_person_id => $ws_sentence) {
    $liveform->mark_error('ws_people[' . (int) $ws_person_id . '][day_hours]', $ws_sentence);
    // The box sits in the member's drawer: the pane opens it again.
    pg_settings_drawer_refused('pgset-ws-person-' . (int) $ws_person_id);
}

// A department's drawer asked for this save: its own fields, by its id.
$ws_department_id = post_value('ws_department_save');
$ws_department = null;

if (($ws_department_id !== null) && is_scalar($ws_department_id)) {
    $ws_department_id = (int) $ws_department_id;
    $ws_department_input = $_POST['ws_dept'][$ws_department_id] ?? array();
    $ws_department_input = is_array($ws_department_input) ? $ws_department_input : array();
    $ws_department = ws_settings_department_check($ws_department_id, $ws_department_input);

    if ($ws_department['error'] !== '') {
        $liveform->mark_error('ws_dept[' . $ws_department_id . '][name]', $ws_department['error']);
    }
}

// A team label's drawer asked for this save: its own fields, by its id
// (labels.php).
$ws_label_id = post_value('ws_label_save');
$ws_label = null;
$ws_label_input = array();

if (($ws_label_id !== null) && is_scalar($ws_label_id) && ws_labels_ready()) {
    $ws_label_id = (int) $ws_label_id;
    $ws_label_input = $_POST['ws_label'][$ws_label_id] ?? array();
    $ws_label_input = is_array($ws_label_input) ? array_intersect_key($ws_label_input, array('name' => 1, 'tone' => 1)) : array();
    $ws_label = ($ws_label_id > 0) ? ws_label($ws_label_id) : null;

    // Only the team's labels are made and changed here.
    if (($ws_label_id > 0) && (($ws_label === null) || ((int) $ws_label['channel_id'] !== 0))) {
        $ws_label = false;
        $liveform->add_warning(ws_label_error_text(''));
    } else {
        $ws_label_check = ws_label_check($ws_viewer, $ws_label_input, $ws_label, 0);

        if (!$ws_label_check['ok']) {
            $liveform->mark_error('ws_label[' . $ws_label_id . '][' . (($ws_label_check['field'] === 'tone') ? 'tone' : 'name') . ']', ws_label_error_text($ws_label_check['error']));
            pg_settings_drawer_refused('pgset-ws-label-' . $ws_label_id);
        }
    }
}

// The Working calendar's button that asked for this save, if any. A holiday
// or a calendar address to add is checked with the rest, before anything is
// written, and refused on its drawer's field.
$ws_calendar = ws_holidays_settings_request($_POST);

if ($ws_calendar !== null) {
    foreach (ws_holidays_settings_refused($ws_calendar[0], $ws_calendar[1]) as $ws_field => $ws_sentence) {
        $liveform->mark_error(ws_holidays_settings_field($ws_calendar[0], $ws_field), $ws_sentence);
    }

    // A person the viewer may not write a leave for, or not in the team.
    if (($ws_calendar[0] === 'holiday_add') && ($ws_calendar[1]['person_id'] !== '')) {
        $ws_sentence = ws_leave_person_refused($ws_viewer, $ws_calendar[1]['person_id']);

        if ($ws_sentence !== '') {
            $liveform->mark_error(ws_holidays_settings_field('holiday_add', 'department_id'), $ws_sentence);
        } else {
            // Days the person is away on already, asked once the days read.
            $ws_days_asked = ws_holiday_input($ws_calendar[1]);
            $ws_sentence = ($ws_days_asked['error'] === '')
                ? ws_leave_covered_refusal(array($ws_calendar[1]['person_id']), $ws_days_asked['from'], $ws_days_asked['to'], null) : '';

            if ($ws_sentence !== '') {
                $liveform->mark_error(ws_holidays_settings_field('holiday_add', 'from'), h($ws_sentence));
            }
        }
    }

    // An address already kept for the same people is refused on its field
    // too, before the rest of the pane is written (an address that is none
    // is never known, so it is not marked twice).
    if (($ws_calendar[0] === 'feed_add')
        && (ws_holiday_feed_known($ws_calendar[1]['url'] ?? '', (int) ($ws_calendar[1]['department_id'] ?? 0), ws_holiday_feeds()) > 0)) {
        $liveform->mark_error(ws_holidays_settings_field('feed_add', 'url'), lang('This calendar address is already added.'));
    }
}

if ($liveform->check_form_errors()) {
    return;
}

// The card's fields missing from a hand-made request leave the defaults
// alone: an empty box means the default, so a missing one would reset it.
if (isset($_POST['ws_day_hours'], $_POST['ws_default_task_hours'])) {

    $ws_refused = ws_settings_defaults_save(post_value('ws_day_hours'), post_value('ws_workdays'), post_value('ws_default_task_hours'));

    foreach ($ws_refused as $ws_field => $ws_sentence) {
        $liveform->mark_error('ws_' . $ws_field, $ws_sentence);
    }

    if ($ws_refused) {
        return;
    }
}

if ($ws_people['writes']) {
    ws_settings_people_write($ws_people['writes'], (int) $ws_viewer['id']);

    // Somebody taken out of the team or brought back: the rooms of the
    // mailboxes kept in no channel follow (mail_room.php), so a person whose
    // box or department names them reads its mail again on their return.
    $ws_team_after = ws_mail_room_team_after($ws_candidates, $ws_people['writes']);

    if ($ws_team_after['changed']) {
        ws_mail_rooms_follow_team($ws_team_after['team']);
    }
}

if ($ws_department !== null) {
    $ws_saved = ws_settings_department_save($ws_viewer, $ws_department, $ws_department_input, ws_team_ids());

    if ($ws_saved['warning'] !== '') {
        $liveform->add_warning($ws_saved['warning']);
    }

    $liveform->add_notice(lang(array('string' => 'The department was saved: {var:1}.', 'vars' => h($ws_department['name']))));
}

if (($ws_label_id !== null) && is_array($ws_label_input) && ($ws_label !== false) && ws_labels_ready()) {
    $ws_label_saved = ws_label_save($ws_viewer, $ws_label_input, $ws_label, 0);

    if ($ws_label_saved['ok']) {
        $liveform->add_notice(lang(array('string' => 'The label was saved: {var:1}.', 'vars' => h(ws_label($ws_label_saved['id'])['name'] ?? ''))));
    } else {
        $liveform->add_warning(ws_label_error_text($ws_label_saved['error']));
    }
}

// A team label's archive button: moves it to the archive or brings it back.
$ws_label_archive_id = post_value('ws_label_archive');

if (($ws_label_archive_id !== null) && is_scalar($ws_label_archive_id) && ws_labels_ready()) {
    $ws_archive_label = ws_label((int) $ws_label_archive_id);

    if (($ws_archive_label === null) || ((int) $ws_archive_label['channel_id'] !== 0)) {
        $liveform->add_warning(ws_label_error_text(''));
    } else {
        $ws_back = ((int) $ws_archive_label['archived_at'] > 0);
        $ws_label_archived = ws_label_archive($ws_viewer, $ws_archive_label, !$ws_back);

        if (!$ws_label_archived['ok']) {
            $liveform->add_warning(ws_label_error_text($ws_label_archived['error']));
        } else {
            $liveform->add_notice($ws_back
                ? lang(array('string' => 'The label is offered again: {var:1}.', 'vars' => h($ws_archive_label['name'])))
                : lang(array('string' => 'The label was moved to the archive: {var:1}. The tasks that carry it keep it.', 'vars' => h($ws_archive_label['name']))));
        }
    }
}

// A department's archive button: the rest of the pane is saved by now, so a
// refusal is a warning, not a mark.
$ws_archive_id = post_value('ws_department_archive');

if (($ws_archive_id !== null) && is_scalar($ws_archive_id)) {
    $ws_archived = ws_settings_department_archive((int) $ws_archive_id);

    if ($ws_archived['error'] !== '') {
        $liveform->add_warning($ws_archived['error']);
    } elseif ($ws_archived['notice'] !== '') {
        $liveform->add_notice($ws_archived['notice']);
    }
}

// The Working calendar's job: the rest of the pane is saved by now, so a
// refusal is a warning.
if ($ws_calendar !== null) {
    ws_holidays_settings_post($ws_viewer, $ws_calendar[0], $liveform, $ws_calendar[1], true);
}

// The line that says the Workspace's scheduled job is off: its button.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/workspace_job.php');

if (pg_workspace_job_press($user)) {
    $liveform->add_notice(lang('The scheduled job is switched on.'));
}

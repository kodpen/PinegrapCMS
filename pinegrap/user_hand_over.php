<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * "Hand over the work" of a person: the open tasks and the customer visits
 * ahead go to one colleague, a tick for each kind
 * (includes/fn/user_hand_over.php). Opened from Edit User and from its
 * questions before the account is deleted or disabled. Below the form stands
 * what the last press did, what stayed and why, and what of the person is not
 * handed over here.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_held.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_hand_over.php');

$user = validate_user();
validate_area_access($user, 'manager');

$over_person = pg_user_held_account($_POST ? ($_POST['id'] ?? 0) : ($_GET['id'] ?? 0), $user);
$over_id = (int) $over_person['user_id'];
$over_viewer = pg_user_held_viewer($user);

if (($over_viewer === null) || !pg_user_held_open('tasks', true, ws_enabled())) {
    output_error(lang('Only a member of the Workspace team can hand over tasks and customer visits, while the Workspace is on.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
}

$over_colleagues = pg_user_hand_over_colleagues($over_viewer, $over_id);
$over_self = 'user_hand_over.php?id=' . $over_id;

// A run of this person is kept under the key its form was drawn with: a press
// sent twice shows the first one's result, and a long list goes on under it.
$over_run = $_POST ? ($_POST['run'] ?? '') : ($_GET['run'] ?? '');
$over_run = (is_string($over_run) && preg_match('/^[a-f0-9]{16}\z/', $over_run)) ? $over_run : '';

if (!isset($_SESSION['software']['hand_over'][$over_id]) || !is_array($_SESSION['software']['hand_over'][$over_id])) {
    $_SESSION['software']['hand_over'][$over_id] = array();
}

$over_runs = &$_SESSION['software']['hand_over'][$over_id];
$over_error = '';

if ($_POST) {
    validate_token_field();

    if (($over_run !== '') && !isset($over_runs[$over_run])) {
        $over_to = is_scalar($_POST['to'] ?? '') ? (int) ($_POST['to'] ?? 0) : 0;
        $over_kinds = is_array($_POST['kinds'] ?? null) ? array_filter($_POST['kinds'], 'is_string') : array();
        $over_state = pg_user_hand_over_state($over_to, $over_kinds);

        if (!isset($over_colleagues[$over_to])) {
            $over_error = 'to';
        } elseif (!$over_state['kinds']) {
            $over_error = 'kinds';
        } else {
            $over_runs = array_slice($over_runs, -2, null, true) + array($over_run => $over_state);
        }
    }

    if (($over_error === '') && isset($over_runs[$over_run])) {
        $over_state = &$over_runs[$over_run];

        // One hand-over of a person at a time, whoever pressed. The name
        // belongs to the whole database server.
        $over_lock = "CONCAT('pg_hand_over_', MD5(CONCAT(DATABASE(), ':" . $over_id . "')))";

        if ($over_state['more'] && isset($over_colleagues[$over_state['to']]) && ((int) db_value('SELECT GET_LOCK(' . $over_lock . ', 10)') === 1)) {
            $over_before = $over_state['done'];
            $over_lines = array();

            pg_user_hand_over_run($over_viewer, $over_id, $over_state, microtime(true) + PG_USER_HAND_OVER_SECONDS, function ($kind, $at) use (&$over_lines, $over_viewer, $over_id, &$over_state) {
                require_once(PG_FUNCTIONS_DIR . '/includes/workspace/work_handed.php');
                require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
                ws_work_handed_tell($over_lines, $over_viewer['id'], $over_id, $over_state['to'], $kind, $at);
            });

            db_value('SELECT RELEASE_LOCK(' . $over_lock . ')');
            ws_push_batch_done(!empty($over_lines));

            $over_log = pg_user_hand_over_log($over_person['user_username'], ws_person_name($over_state['to']), array(
                'tasks'  => $over_state['done']['tasks'] - $over_before['tasks'],
                'visits' => $over_state['done']['visits'] - $over_before['visits'],
            ));

            if ($over_log !== '') {
                log_activity($over_log, $_SESSION['sessionusername']);
            }
        }

        header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/' . $over_self . '&run=' . $over_run);
        exit();
    }
}

$over_result = (!$_POST && isset($over_runs[$over_run])) ? $over_runs[$over_run] : null;
$over_going_on = ($over_result !== null) && $over_result['more'];
$over_counts = pg_user_left_behind($over_id);
$over_ways = pg_user_held_ways($over_id, $over_counts, $user);
$over_number = function ($count) {
    return pg_format_number((int) $count, 0);
};
$over_card = function ($id, $title, $html) {
    return '<section class="pg-card p-5 mb-5" aria-labelledby="' . $id . '"><h2 class="pg-title-section mb-4" id="' . $id . '">' . h($title) . '</h2>' . $html . '</section>';
};
$over_link = function ($way, $name) {
    return ($way !== '') ? '<a class="pg-button pg-button-ghost pg-button-sm flex-shrink-0" href="' . h($way) . '" aria-label="' . h(lang('Open it') . ': ' . $name) . '">' . h(lang('Open it')) . '</a>' : '';
};

// What the last press did, and what stayed.
$over_result_html = '';

if ($over_result !== null) {
    $over_to_name = $over_colleagues[$over_result['to']] ?? ws_person_name($over_result['to']);
    $over_done = lang(array('string' => 'Open tasks: {var:1}', 'vars' => $over_number($over_result['done']['tasks']))) . ' · '
        . lang(array('string' => 'Customer visits ahead: {var:1}', 'vars' => $over_number($over_result['done']['visits'])));
    $over_any = ($over_result['done']['tasks'] + $over_result['done']['visits']) > 0;
    $over_rows = '';

    foreach ($over_result['stays']['tasks'] as $reason => $count) {
        $over_rows .= '<div class="pg-card-inner-row"><div class="flex-grow-1"><div class="pg-text-2">' . h(lang(array('string' => 'Open tasks: {var:1}', 'vars' => $over_number($count)))) . '</div>'
            . '<div class="pg-text-meta">' . h(pg_user_hand_over_reason('tasks', $reason, $over_to_name)) . '</div></div>'
            . (($reason === 'unseen') ? '' : $over_link($over_ways['ways']['tasks'] ?? '', lang('Open tasks'))) . '</div>';
    }

    if ($over_result['left']) {
        foreach (pg_user_held_rows('visits', $over_id, $over_viewer) as $record) {
            if (isset($over_result['left'][$record['id']])) {
                $name = ($record['name'] !== '') ? $record['name'] : lang('No name');
                $over_rows .= '<div class="pg-card-inner-row"><div class="flex-grow-1 min-w-0"><div class="pg-text-2 text-break">' . h($name) . '</div>'
                    . '<div class="pg-text-meta">' . h(get_absolute_time(array('timestamp' => $record['at'], 'format' => 'plain_text')) . ' · ' . pg_user_hand_over_reason('visits', $over_result['left'][$record['id']], $over_to_name)) . '</div></div>'
                    . $over_link($record['url'], $name) . '</div>';
            }
        }
    }

    $over_result_html = $over_card('over_result_title', $over_going_on ? lang('Handing over…') : lang('Result'),
        '<div class="pg-result" role="status"><span class="pg-icon-tile pg-tone-' . ($over_any ? 'teal' : 'gray') . '" aria-hidden="true"><i class="bi ' . ($over_any ? 'bi-check-lg' : 'bi-info-lg') . '"></i></span>'
        . '<div><span class="pg-result-title">' . h($over_any ? lang(array('string' => 'Given to {var:1}', 'vars' => $over_to_name)) : lang('Nothing was handed over')) . '</span>'
        . '<span class="pg-result-line">' . h($over_done) . '</span></div></div>'
        . ($over_going_on
            ? '<form id="over_go_on" class="mt-4" action="user_hand_over.php" method="post">' . get_token_field() . '<input type="hidden" name="id" value="' . $over_id . '"><input type="hidden" name="run" value="' . $over_run . '">'
                . '<p class="pg-field-help mb-3">' . h(lang('The list is long and goes on by itself. What is given stays given if you leave this screen.')) . '</p>'
                . '<button type="submit" class="pg-button pg-button-quiet">' . h(lang('Go on')) . '</button></form><script>document.getElementById("over_go_on").submit();</script>'
            : (($over_rows !== '') ? '<h3 class="pg-group-label mt-5 mb-2">' . h(lang(array('string' => 'Stays with {var:1}', 'vars' => $over_person['user_username']))) . '</h3><div class="pg-card-inner">' . $over_rows . '</div>' : '')));
}

// The form: a tick for each kind there is something of, and the colleague.
$over_form_html = '';

if (!$over_going_on) {
    $over_kind_rows = '';
    $over_posted_kinds = ($_POST && is_array($_POST['kinds'] ?? null)) ? $_POST['kinds'] : ($_POST ? array() : array('tasks', 'visits'));

    foreach (array('tasks' => lang('Open tasks'), 'visits' => lang('Customer visits ahead')) as $kind => $name) {
        $hidden = (int) ($over_ways['hidden'][$kind] ?? 0);
        $line = ($hidden > 0) ? lang(array('string' => 'In channels you are not in, which stay: {var:1}', 'vars' => $over_number($hidden))) : '';
        $can = ($over_counts[$kind] - $hidden) > 0;
        $over_kind_rows .= '<div class="pg-card-inner-row"><input type="checkbox" class="pg-checkbox flex-shrink-0" id="over_' . $kind . '" name="kinds[]" value="' . $kind . '"' . (($can && in_array($kind, $over_posted_kinds, true)) ? ' checked' : '') . ($can ? '' : ' disabled') . '>'
            . '<label class="pg-text-2 flex-grow-1" for="over_' . $kind . '">' . h($name) . ' (' . $over_number($over_counts[$kind]) . ')' . (($line !== '') ? '<span class="pg-text-meta d-block">' . h($line) . '</span>' : '') . '</label>'
            . $over_link($over_ways['ways'][$kind] ?? '', $name) . '</div>';
    }

    $over_options = '<option value="">' . h(lang('Choose a colleague')) . '</option>';

    foreach ($over_colleagues as $colleague_id => $name) {
        $over_options .= '<option value="' . $colleague_id . '"' . ((((string) $colleague_id) === (is_scalar($_POST['to'] ?? '') ? (string) ($_POST['to'] ?? '') : '')) ? ' selected' : '') . '>' . h($name) . '</option>';
    }

    $over_say = function ($field, $text) use ($over_error) {
        return ($over_error === $field) ? '<div class="fg-danger small mt-2" role="alert">' . h($text) . '</div>' : '';
    };

    $over_form_html = ($over_ways['hand_over'] === '')
        ? $over_card('over_form_title', lang('What goes'), '<p class="pg-text-2 mb-0">' . h(lang('There is no open task or customer visit ahead you can hand over.')) . '</p>')
        : $over_card('over_form_title', lang('What goes'), '<form action="user_hand_over.php" method="post">' . get_token_field()
            . '<input type="hidden" name="id" value="' . $over_id . '"><input type="hidden" name="run" value="' . bin2hex(random_bytes(8)) . '">'
            . '<div class="pg-card-inner mb-2">' . $over_kind_rows . '</div>' . $over_say('kinds', lang('Tick what goes.'))
            . '<div class="mt-5" style="max-width:26rem"><label class="pg-field-label" for="over_to">' . h(lang('To')) . '</label>'
            . '<select class="pg-input" id="over_to" name="to" required data-pg-combobox data-placeholder="' . h(lang('Choose a colleague')) . '">' . $over_options . '</select>' . $over_say('to', lang('Choose a colleague of the team.')) . '</div>'
            . '<p class="pg-field-help mt-3 mb-5">' . h(lang('The colleague hears of it once. Whoever else is on a task or a visit stays on it. What the colleague cannot take stays and is listed.')) . '</p>'
            . '<button type="submit" class="pg-button pg-button-fill" data-confirm-content="' . h(lang('Hand over what is ticked? It can be given back only one by one.')) . '">' . h(lang('Hand over')) . '</button></form>');
}

// What else hangs on the person and is not handed over here.
$over_rest_rows = '';

foreach (array_diff_key(pg_user_held_kinds(), array('visits' => 1)) + array('records' => lang('Submitted forms')) as $kind => $name) {
    if ((int) ($over_counts[$kind] ?? 0) > 0) {
        $over_rest_rows .= '<div class="pg-card-inner-row"><div class="pg-text-2 flex-grow-1">' . h($name) . ' (' . $over_number($over_counts[$kind]) . ')</div>' . $over_link($over_ways['ways'][$kind] ?? '', $name) . '</div>';
    }
}

$over_rest_html = ($over_rest_rows === '') ? '' : $over_card('over_rest_title', lang('Not handed over here'),
    '<p class="pg-field-help mb-3">' . h(lang('Bookings are given one by one, and a flow is changed by its owner.')) . '</p><div class="pg-card-inner">' . $over_rest_rows . '</div>');
$over_title = lang(array('string' => 'Hand over the work of {var:1}', 'vars' => $over_person['user_username']));

echo
pg_page_shell(array(
        'title'               => $over_title,
        'extra classes'       => 'users pg-measure-edit',
        'icon'                => 'account',
        'heading'             => h($over_title),
        'heading_description' => lang('Give the open tasks and the customer visits ahead of this person to one colleague.'),
        'breadcrumb'          => array(
            array('label' => lang('Users'), 'url' => 'view_users.php'),
            array('label' => (string) $over_person['user_username'], 'url' => 'edit_user.php?id=' . $over_id),
            array('label' => lang('Hand over the work')),
        ),
        'help'                => 'users#create-edit-user-hand-over',
    )) . '
<main id="content" class="container-fluid">
    ' . $over_result_html . $over_form_html . $over_rest_html . '
</main>
' . output_footer();

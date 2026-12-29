<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what the Site keeper's screen (site_keeper.php) shows: one
 * sentence where a keeper cannot be had, the empty state before one is set
 * up, else the step of the set-up the person is at, and the panel actions
 * its script asks. It holds no rule of its own: who may, whether a keeper is
 * offered, what a plan may hold and what is allowed are the answers of
 * site_keeper.php, site_keeper_plan_ask.php and site_keeper_permission.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_card.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_permission.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_setup.php');

/**
 * What the screen shows: update (its table is not there yet), closed (no
 * site can have a keeper yet), offer (this site cannot), empty, or a step of
 * the set-up, or allowed. A step that needs what an earlier one gives falls back to it.
 * Pure.
 *
 * @param array      $facts  ready, open, offered, asked (an agent works out the plan)
 * @param array|null $keeper ws_site_keeper()
 * @param string     $step   the step asked for, '' for none
 * @return string update | closed | offer | empty | waiting | 1 | 2 | 3 | allowed
 */
function ws_keeper_screen_view($facts, $keeper, $step)
{
    foreach (array('ready' => 'update', 'open' => 'closed') as $fact => $view) {
        if (empty($facts[$fact])) {
            return $view;
        }
    }

    $permission = ws_keeper_permission(($keeper && $keeper['living']) ? $keeper : null);

    // What is allowed can be looked at, paused and taken away anywhere.
    if (empty($facts['offered'])) {
        return $permission['allowed'] ? 'allowed' : 'offer';
    }

    // An agent takes the question from its queue: the screen waits for it,
    // and the two steps before stay open. A keeper at work is not hidden
    // behind it: it can be paused meanwhile.
    if (!empty($facts['asked']) && !in_array($step, array('1', '2'), true) && (!$permission['allowed'] || ($step === '3'))) {
        return 'waiting';
    }

    // Its duties stand in the second step, also when it gave no plan.
    if (isset($facts['asked']) && in_array($step, array('2', '3'), true)) {
        return '2';
    }

    if (!$keeper || !$keeper['living']) {
        return in_array($step, array('1', '2', '3'), true) ? '1' : 'empty';
    }

    if (in_array($step, array('1', '2'), true)) {
        return $step;
    }

    if ($permission['allowed'] && ($step !== '3')) {
        return 'allowed';
    }

    return $permission['proposed'] ? '3' : ($permission['allowed'] ? 'allowed' : '2');
}

/**
 * The screen under its heading.
 *
 * @param array  $viewer ws_viewer(), an administrator
 * @param string $step
 * @param int    $run    a run to open, 0 for none
 * @return string HTML
 */
function ws_keeper_screen_html($viewer, $step, $run = 0)
{
    $ready = ws_site_keeper_ready();
    $keeper = $ready ? ws_site_keeper() : null;
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan_queue.php');
    $question = $ready ? ws_keeper_question_last() : null;
    $facts = array('ready' => $ready, 'open' => WS_SITE_KEEPER_OPEN, 'offered' => WS_SITE_KEEPER_OPEN && ws_site_keeper_offered());
    // No key where the newest question has nothing left to tell.
    $said = ws_keeper_question_ended_said($question, time());
    $proposed = ws_keeper_permission(($keeper && $keeper['living']) ? $keeper : null)['proposed'];
    $said = ($proposed && ($proposed['at'] >= (int) ($question['created_at'] ?? 0))) ? '' : $said;
    $facts += (ws_keeper_question_waits($question, time()) || ($said !== '')) ? array('asked' => ($said === '')) : array();
    $view = ws_keeper_screen_view($facts, $keeper, $step);
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_left.php');
    // What a removed one left is read anywhere, but for the set-up's steps.
    $left = in_array($view, array('closed', 'offer', 'empty', 'allowed'), true) ? ws_keeper_left_html(ws_keeper_removed_list($viewer, time())) : '';

    switch ($view) {
        case 'update':
            return ws_keeper_screen_note_html('bi-database', h(lang('The database has to be updated first.')));

        case 'closed':
            return ws_keeper_screen_note_html('bi-house-check', h(lang('The Site keeper is not open on this site yet.'))) . $left;

        case 'offer':
            return ws_keeper_screen_note_html('bi-house-check', ws_site_keeper_sentence_html(false)) . $left;

        case 'waiting':
            return ws_keeper_screen_waiting_html($question);

        case 'empty':
            return ws_keeper_screen_note_html('bi-house-check', ws_site_keeper_sentence_html(true) . ' ' . h(lang('It does only what you allowed, and you can stop it at any time.')),
                '<a class="pg-button pg-button-fill" href="site_keeper.php?step=1">' . h(lang('Set up the site keeper')) . '</a>') . $left;

        case 'allowed':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_running.php');

            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_worth.php');

            return pg_fields_script() . ws_keeper_worth_around(ws_keeper_running_html($viewer, $keeper, time(), $run), ws_keeper_worth_nothing($keeper, PG_SITE_KEEPER_ID, time())) . $left;
    }

    return pg_fields_script() . ws_keeper_setup_html($viewer, $keeper, (int) $view, isset($facts['asked']) ? $question : null, $said);
}

/**
 * The screen's card when there is no set-up to draw: a sentence and, where
 * there is one, its button. Pure but for lang().
 *
 * @param string $icon
 * @param string $text   HTML
 * @param string $action HTML
 * @return string HTML
 */
function ws_keeper_screen_note_html($icon, $text, $action = '')
{
    return '<div class="pg-card"><div class="ws-empty-screen"><span class="pg-icon-tile ws-empty-screen-tile pg-tone-blue" aria-hidden="true"><i class="bi ' . h($icon) . '"></i></span>'
        . '<h2 class="pg-title-section ws-empty-screen-title">' . h(lang('Site keeper')) . '</h2><p class="pg-text-2 ws-empty-screen-text">' . $text . '</p>' . $action . '</div></div>';
}

/**
 * The third step while an agent works out the plan. The script looks for the
 * plan now and then.
 *
 * @param array $question ws_ai_requests row
 * @return string HTML
 */
function ws_keeper_screen_waiting_html($question)
{
    $name = ws_assist_agents_name((string) $question['agent']);

    return ws_keeper_setup_frame_html(3, '<div data-ws-keeper-waiting="' . (int) $question['id'] . '">' . ws_keeper_setup_card_html(
        lang(array('string' => '{var:1} works out the plan', 'vars' => $name)),
        lang('An agent answers when it looks at its requests, which can take minutes. You can leave this page; the plan waits for you here, and nothing is allowed or runs before you read it.'),
        '<div class="pg-text-2">' . h(((int) $question['claimed_at'] > 0) ? lang('The agent has taken the question.') : lang('The agent has not taken the question yet.')) . '</div>',
        '<a class="pg-button pg-button-ghost" href="site_keeper.php?step=2"><i class="bi bi-arrow-left" aria-hidden="true"></i>' . h(lang('Back')) . '</a>') . '</div>');
}

/**
 * The panel actions of the screen's script.
 *
 * @return string[]
 */
function ws_keeper_screen_actions()
{
    return array('ws_site_keeper_ask', 'ws_site_keeper_assistants', 'ws_site_keeper_allow', 'ws_site_keeper_question',
        'ws_site_keeper_state', 'ws_site_keeper_trial_end', 'ws_site_keeper_alone', 'ws_site_keeper_share', 'ws_site_keeper_duty_pause', 'ws_site_keeper_duty_resume', 'ws_site_keeper_duty_remove', 'ws_site_keeper_emergency', 'ws_site_keeper_remove', 'ws_site_keeper_report', 'ws_site_keeper_test_mail', 'ws_site_keeper_note_delete', 'ws_site_keeper_note_back', 'ws_site_keeper_week_skip', 'ws_site_keeper_week_start', 'ws_site_keeper_rehearse', 'ws_site_keeper_rehearsal', 'ws_site_keeper_right_remove', 'ws_site_keeper_runs', 'ws_site_keeper_run', 'ws_site_keeper_run_undo', 'ws_site_keeper_run_why', 'ws_site_keeper_wake_remove', 'ws_site_keeper_left', 'ws_site_keeper_left_runs', 'ws_site_keeper_left_file', 'ws_site_keeper_left_keep',
        'ws_site_keeper_run_now', 'ws_site_keeper_tell', 'ws_site_keeper_run_judge', 'ws_site_keeper_seen', 'ws_site_keeper_beat');
}

/**
 * Runs one of them. pg_panel_ws() has checked the sign-in and the token.
 *
 * @param string $action
 * @param array  $request
 * @return array
 */
function ws_keeper_screen_action($action, $request)
{
    if (!ws_enabled()) {
        return ws_action_error(lang('The workspace is not switched on.'));
    }

    $viewer = ws_viewer(validate_user());
    // The assistant's answer takes its time; the person's other tabs do not
    // wait for it.
    session_write_close();

    if (!ws_site_keeper_may($viewer)) {
        return ws_action_error(lang('Only an administrator sets up or changes the Site keeper.'));
    }

    // Those of the running keeper ask what they need themselves: a pause and
    // a right taken away ask nothing of the offer. The question to the
    // administrators belongs to the set-up, so it is not theirs.
    if (ws_site_keeper_ready() && in_array($action, array('ws_site_keeper_rehearse', 'ws_site_keeper_rehearsal'), true)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_rehearsal_screen.php');

        return ws_keeper_rehearsal_action($action, $viewer, is_array($request) ? $request : array(), time());
    }

    if (ws_site_keeper_ready() && !in_array($action, array('ws_site_keeper_ask', 'ws_site_keeper_assistants', 'ws_site_keeper_allow', 'ws_site_keeper_question'), true)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_running.php');

        return ws_keeper_running_action($action, $viewer, is_array($request) ? $request : array(), time());
    }

    if (!ws_site_keeper_ready() || !ws_site_keeper_offered()) {
        return ws_action_error(lang('The Site keeper is not open on this site yet.'));
    }

    if ($action === 'ws_site_keeper_assistants') {
        $chosen = is_string($request['assistant'] ?? null) ? $request['assistant'] : '';

        return ws_action_ok(array('html' => ws_keeper_setup_assistants_html(ws_keeper_setup_assistants($viewer), $chosen)));
    }

    // Has the question changed since the page was drawn?
    if ($action === 'ws_site_keeper_question') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan_queue.php');
        $question = ws_keeper_question_last();

        return ws_action_ok(array('id' => (int) ($question['id'] ?? 0), 'waits' => ws_keeper_question_waits($question, time())));
    }

    if ($action === 'ws_site_keeper_allow') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_allow.php');

        return ws_keeper_allow_action($viewer, is_array($request) ? $request : array(), time());
    }

    return ws_keeper_screen_ask($viewer, defined('USER_EMAIL_ADDRESS') ? (string) USER_EMAIL_ADDRESS : '', is_array($request) ? $request : array(), time());
}

/**
 * "Continue" of the step "Duties": the assistant works out the plan, and the
 * site keeps it as a proposal. Nothing is allowed by it. The keeper's record
 * is made with the first plan, so a set-up left half way leaves none.
 *
 * @param array  $viewer
 * @param string $address the person's own address, the first the reports go to
 * @param array  $request assistant, duties (key, ready, text), quiet_start, quiet_end
 * @param int    $now
 * @return array
 */
function ws_keeper_screen_ask($viewer, $address, $request, $now)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan_ask.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_report.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_allowance.php');

    $assistant = is_string($request['assistant'] ?? null) ? $request['assistant'] : '';
    $refused = ws_site_keeper_assistant_refusal($assistant);

    if ($refused !== '') {
        return ws_action_error($refused);
    }

    // An address nobody can read is told of, never left out in silence.
    foreach (is_array($request['duties'] ?? null) ? $request['duties'] : array() as $duty) {
        foreach ((is_array($duty) && is_array($duty['sources'] ?? null)) ? $duty['sources'] : array() as $url) {
            if (ws_assist_outside_address($url) === '') {
                return ws_action_error(lang(array('string' => '“{var:1}” is no web address. Write it as https://example.com/news.', 'vars' => is_string($url) ? mb_substr($url, 0, 100) : '')));
            }
        }
    }

    // Both empty is none; not sent is not changed.
    if (isset($request['quiet_start'], $request['quiet_end'])) {
        $quiet = ws_keeper_quiet_save($viewer, $request['quiet_start'], $request['quiet_end']);

        if (!$quiet['ok']) {
            return ws_action_error($quiet['error']);
        }
    }

    $keeper = ws_site_keeper();
    $permission = ws_keeper_permission(($keeper && $keeper['living']) ? $keeper : null);
    $before = $permission['proposed']['plan'] ?? $permission['allowed'];
    $report_to = $before ? $before['report_to'] : array($address);

    // An application agent answers from its queue.
    if (strpos($assistant, 'agent:') === 0) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan_queue.php');
        $asked = ws_keeper_question_ask($viewer, $assistant, $request['duties'] ?? array(), $report_to, $before ? $before['report_channel'] : 0, $now);

        return $asked['ok'] ? ws_action_ok(array('url' => 'site_keeper.php?step=3')) : ws_action_error($asked['error']);
    }

    // The day's tokens the duties are laid against; 0, not known, says nothing
    // of them. A new keeper has the share its record starts with.
    $day = ws_keeper_allowance(array('assistant' => $assistant) + (($keeper && $keeper['living']) ? $keeper : array('share' => 30)), $now)['day'];
    $asked = ws_keeper_ask($viewer, $assistant, $request['duties'] ?? array(), $report_to, $day, $before ? $before['report_channel'] : 0, $permission['allowed']);

    if (!$asked['ok']) {
        return ws_action_error($asked['error']);
    }

    if (!$keeper || !$keeper['living']) {
        $made = ws_site_keeper_create($viewer, $assistant, $now);

        if (!$made['ok']) {
            return ws_action_error($made['error']);
        }
    }

    $kept = ws_keeper_propose($viewer, $asked['plan'], $now);

    return $kept['ok'] ? ws_action_ok(array('url' => 'site_keeper.php?step=3')) : ws_action_error($kept['error']);
}

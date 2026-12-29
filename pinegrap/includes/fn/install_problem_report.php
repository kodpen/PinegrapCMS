<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The problem report's question at the installation: the Summary step of a
 * new site asks it with the settings' own markup, ticked on Anonymous. The
 * answer waits beside the run's state until the versions have made the table
 * it is kept in, and is written by one of the last steps
 * (includes/fn/install_owed.php). A form that did not ask (the command line
 * without PG_INSTALL_PROBLEM_REPORT) leaves the report off.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once PG_FUNCTIONS_DIR . '/includes/fn/problem_report_send.php';

// The answer of a posted form as array('problem_report' => 0 off, 1 anonymous,
// 2 with the Hostname); an empty array when the form did not ask or the site
// may not send ($allowed: pg_problem_report_allowed()). Pure.
function pg_install_problem_report_answer($asked, $on, $identity, $allowed)
{
    if (!$allowed || ($asked !== '1')) {
        return array();
    }

    return array('problem_report' => pg_problem_report_question_mode($on, $identity));
}

// What the question opens on: the form's own answer when it comes back (a
// refused step, another language), else the one a stopped installation kept
// ($state, null without one), else ticked on Anonymous. Pure.
function pg_install_problem_report_open($asked, $on, $identity, $state)
{
    $answer = pg_install_problem_report_answer($asked, $on, $identity, true);

    if (count($answer) > 0) {
        return $answer['problem_report'];
    }

    if (is_array($state) && isset($state['problem_report'])) {
        return pg_problem_report_mode_value($state['problem_report']);
    }

    return 1;
}

// The question for the Summary step; '' in hosted and demo mode.
function pg_install_problem_report_html($mode, $allowed)
{
    require_once PG_FUNCTIONS_DIR . '/includes/fn/maintenance_settings_open.php';

    $question = pg_problem_report_question_html($mode, $allowed, true);

    return ($question === '') ? '' : '<div class="row gy-5" id="pg_problem_report_row">' . $question . '</div>';
}

// The last step that writes the answer: the settings text, then, through
// $saved($mode) (pg_problem_report_choice_saved()), the installation id.
// Returns the line of the installation's list, or an empty array.
function pg_install_problem_report_write($mode, $saved = 'pg_problem_report_choice_saved')
{
    $mode = pg_problem_report_mode_value($mode);

    if (($mode === 0) || !pg_problem_report_allowed()) {
        return array();
    }

    $place = lang('Site Settings › Updates and maintenance › Update Channel');

    if (!pg_problem_report_store_ready() || !pg_problem_report_mode_save($mode)) {
        return array(lang('The problem report could not be switched on'), $place, 'warning');
    }

    call_user_func($saved, $mode);

    return array(lang('Switched on the problem report to Kodpen'), (($mode === 2) ? lang('With domain') : lang('Anonymous')) . ' · ' . $place, 'ok');
}

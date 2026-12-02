<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The installer's screen frame (install/index.php): the top bar with the
 * logo, the version and the language menu, the step line of the five steps
 * (one line with a bar on a phone), a step's panel with its heading and
 * purpose line, a labelled field with its help and fault lines, and a
 * step's foot with Back and Continue. The steps' own markup is in the files
 * beside this one; what the form posts is unchanged.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The five steps of a new installation by number; a backup skips 4.
function pg_install_ui_step_names()
{
    return array(
        1 => lang('Language'),
        2 => lang('Database'),
        3 => lang('Administrator'),
        4 => lang('Design'),
        5 => lang('Summary'),
    );
}

// "Step 2 of 5: Database", the phone's step line and the status a screen
// reader hears.
function pg_install_ui_step_text($position, $total, $name)
{
    return lang('Step') . ' ' . str_replace(array('{var:1}', '{var:2}'), array((string) (int) $position, (string) (int) $total), lang('{var:1} of {var:2}')) . ': ' . $name;
}

// The top bar: the logo on the left; on the right the version and, on a new
// installation, the language chosen as a menu that changes it on any step.
// $languages maps a code to its name.
function pg_install_ui_top($version, $languages, $chosen, $show_language)
{
    $menu = '';

    if ($show_language && (count($languages) > 1)) {
        $name = isset($languages[$chosen]) ? $languages[$chosen] : (string) reset($languages);
        $items = '';

        foreach ($languages as $code => $language_name) {
            $items .= '<li><button type="button" class="menu-item" data-pg-install-language="' . h($code) . '"' . (((string) $code === (string) $chosen) ? ' aria-current="true"' : '') . '>' . h($language_name) . '</button></li>';
        }

        $menu = '<div class="pg-install-top-language">'
            . '<button type="button" class="pg-button pg-button-ghost pg-button-sm" id="pg_install_language_menu" data-bs-toggle="menu" data-bs-placement="bottom-end" aria-expanded="false">'
            . '<i class="bi bi-translate" aria-hidden="true"></i><span class="visually-hidden">' . h(lang('Language')) . ': </span><span id="pg_install_language_name">' . h($name) . '</span></button>'
            . '<ul class="menu pg-menu-end" aria-labelledby="pg_install_language_menu">' . $items . '</ul>'
            . '</div>';
    }

    return '<header class="pg-install-top">'
        . '<span class="pg-install-logo">' . pg_logo_markup('-in2') . '</span>'
        . '<div class="pg-install-top-end"><span class="pg-text-meta">' . h(lang('Version')) . ' ' . h($version) . '</span>' . $menu . '</div>'
        . '</header>';
}

// The step line: five numbered steps with their names, a finished one a
// button back to it, the later ones not reachable. Under 576 px it gives way
// to one line "Step 2 of 5: Database" over a bar. #pg_step_status is what a
// screen reader hears when the step changes.
function pg_install_ui_stepper()
{
    $names = pg_install_ui_step_names();
    $items = '';

    foreach ($names as $number => $name) {
        $items .= '<li class="stepper-item"' . (($number === 4) ? ' id="pg_rail_design"' : '') . (($number === 1) ? ' aria-current="step"' : '') . '>'
            . '<button type="button" class="pg-install-step" data-step="' . $number . '"' . (($number > 1) ? ' disabled' : '') . '>'
            . '<span class="pg-steps-name">' . h($name) . '</span><span class="visually-hidden pg-step-done-text" hidden> (' . h(lang('Completed')) . ')</span>'
            . '</button></li>';
    }

    $first = pg_install_ui_step_text(1, count($names), $names[1]);

    return '<nav class="pg-install-steps-bar" id="pg_progress_row" aria-label="' . h(lang('Installation steps')) . '">'
        . '<ol class="stepper pg-steps pg-install-stepper" id="pg_rail">' . $items . '</ol>'
        . '<div class="pg-install-phone-step" aria-hidden="true">'
        . '<div class="pg-install-phone-line" id="pg_step_line">' . h($first) . '</div>'
        . '<div class="progress pg-install-progress"><div class="progress-bar" id="pg_progress_bar" style="width:20%;"></div></div>'
        . '</div>'
        . '<span class="visually-hidden" id="pg_step_status" role="status">' . h($first) . '</span>'
        . '</nav>';
}

// One step: its heading (focused when the step opens), one line saying what
// it is for, its fields and its foot.
function pg_install_ui_panel($step, $heading, $lead, $body, $foot)
{
    $step = (int) $step;

    return '<section class="pg-step-panel' . (($step === 1) ? ' active' : '') . '" data-panel="' . $step . '" aria-labelledby="pg_step_heading_' . $step . '">'
        . '<h1 class="pg-install-heading" id="pg_step_heading_' . $step . '" tabindex="-1">' . h($heading) . '</h1>'
        . '<p class="pg-install-lead">' . h($lead) . '</p>'
        . '<div class="pg-install-body">' . $body . '</div>'
        . $foot
        . '</section>';
}

// A step's foot: Back quiet on the left, Continue filled on the right; on a
// phone it stays at the screen's bottom. $end replaces Continue (the
// Summary's Install is moved in by the script).
function pg_install_ui_foot($back, $next, $id = '', $end = '')
{
    $output_back = $back
        ? '<button type="button" class="pg-button pg-button-quiet pg-previous"><i class="bi bi-arrow-left" aria-hidden="true"></i>' . h(lang('Back')) . '</button>'
        : '<span></span>';

    $output_next = $next
        ? '<button type="button" class="pg-button pg-button-fill pg-install-next">' . h(lang('Continue')) . '<i class="bi bi-arrow-right" aria-hidden="true"></i></button>'
        : $end;

    return '<div class="pg-install-foot"' . (($id !== '') ? ' id="' . h($id) . '"' : '') . '>' . $output_back . $output_next . '</div>';
}

// A labelled field: the control's markup (from the form), a help line and
// the line its fault is said in, filled by the script when the field is
// left or Continue is pressed.
function pg_install_ui_field($label, $control, $id, $help = '')
{
    return '<div class="pg-install-field">'
        . '<label class="pg-field-label" for="' . h($id) . '">' . h($label) . '</label>'
        . $control
        . (((string) $help !== '') ? '<div class="pg-field-help" id="' . h($id) . '_help">' . h($help) . '</div>' : '')
        . '<div class="pg-field-help pg-field-error" id="' . h($id) . '_error" hidden></div>'
        . '</div>';
}

// A password field with its show/hide button. $control is the form's input,
// printed without a class: the frame around it is the field.
function pg_install_ui_password($control)
{
    return '<span class="pg-input pg-install-password">' . $control
        . '<button type="button" class="pg-icon-button pg-icon-button-sm" data-pg-reveal aria-pressed="false" data-pg-show="' . h(lang('Show')) . '" data-pg-hide="' . h(lang('Hide')) . '" aria-label="' . h(lang('Show')) . '" title="' . h(lang('Show')) . '"><i class="bi bi-eye" aria-hidden="true"></i></button>'
        . '</span>';
}

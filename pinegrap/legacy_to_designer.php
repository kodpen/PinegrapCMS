<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Move to the visual designer: the readiness report of the classic styles
 * (includes/fn/legacy_to_designer.php). Each style with its pages, own and
 * by folder, its regions by type, what stays classic, what needs a look
 * first and whether the designer opens it. Reached from All Page Styles;
 * designers and administrators, as the conversion itself. The chosen styles'
 * dry run (includes/fn/legacy_to_designer_plan.php) lists what a bulk move
 * would write for each; Convert starts that move (legacy_to_designer_run.php),
 * worked by this screen's short requests and the general job. Designs
 * moved earlier (includes/fn/legacy_earlier_designs.php) lists the Legacy
 * designs with their fully editable pages, a design's dry run in a drawer
 * and its run on the design's pages. Back to classic sends a set's pages back; Towards Bootstrap 5 reports what a
 * Legacy design's move to Bootstrap 5.3.8 would convert
 * (includes/fn/legacy_bootstrap_report.php), makes and deletes its trial
 * design and previews a page in it (includes/fn/legacy_bootstrap_trial.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Erdal Güral. All rights reserved.
 * @license     Proprietary, see license-editors.txt
 */

include('init.php');

require_once(PG_FUNCTIONS_DIR . '/includes/fn/legacy_to_designer_run.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/legacy_to_classic.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/legacy_earlier_designs.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/legacy_bootstrap_move.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/legacy_bootstrap_theme.php');

// The run's short requests (ajax=1) are read by the screen's script as JSON:
// an ended session, a missing right or a stale token is answered in that
// shape.
if (($_SERVER['REQUEST_METHOD'] === 'POST') && (($_POST['ajax'] ?? '') === '1')) {
    $ltd_json = function ($status, $body) {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($body);
        exit;
    };
    if (!defined('USER_LOGGED_IN') || !USER_LOGGED_IN) {
        $ltd_json(401, array('ok' => false, 'text' => lang('Your session has expired. Reload the page and sign in again.')));
    }
    if (!defined('USER_ROLE') || ((int)USER_ROLE > 1)) {
        $ltd_json(403, array('ok' => false, 'text' => lang('Access denied.')));
    }
    $ltd_token = (string)($_SESSION['software']['token'] ?? '');
    $ltd_post = (isset($_POST['token']) && is_string($_POST['token'])) ? $_POST['token'] : '';
    $ltd_step = (string)($_POST['step'] ?? '');
    if ($ltd_token === '' || !hash_equals($ltd_token, $ltd_post) || !in_array($ltd_step, array('run', 'i18n'), true)) {
        $ltd_json(403, array('ok' => false, 'text' => lang('Your session expired. Reload the page and try again.')));
    }
    // The editor's texts, for the starter layouts Convert builds in the
    // browser (StyleDesigner.starterTree()).
    if ($ltd_step === 'i18n') {
        $ltd_json(200, array('ok' => true, 'i18n' => (object)pg_designer_i18n_map()));
    }
    // Other panel tabs do not wait behind a step.
    session_write_close();
    if (function_exists('ignore_user_abort')) pg_ignore_user_abort(true);
    // A move to or from a trial design, else the move to the Page Design
    // Studio: only one of them runs at a time.
    $run = is_file(pg_lbs_move_state_path()) ? pg_lbs_move_run(8) : pg_ltd_run(8);
    $ltd_json(200, array('ok' => true, 'status' => $run['status'], 'progress' => $run['progress'], 'counts' => $run['counts']));
}

$user = validate_user();
validate_area_access($user, 'designer');

// The dry run of the chosen sets and styles writes nothing. Convert starts
// the run of the sets and styles a dry run listed, then the screen works it.
$chosen = array();
$chosen_sets = array();
$plan = null;
$run_error = '';
$liveform = new liveform('legacy_to_designer');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validate_token_field();
    // Back to classic: a set's design, or one page of it, returns to the
    // classic styles its pages came from. Not while a move runs.
    if (!empty($_POST['back'])) {
        $back_page = (int)($_POST['page'] ?? 0);
        if (pg_lbs_moves_running()) {
            $liveform->add_error(h(lang('A move is running: send pages back when it has ended.')));
        } else {
            $back = pg_ltc_back((int)($_POST['design'] ?? 0), ($back_page > 0) ? array($back_page) : null, $user);
            if ($back['moved']) {
                $liveform->add_notice(h(lang(array('string' => '{var:1} pages went back to their classic styles: {var:2}',
                    'vars' => array(count($back['moved']), implode(', ', $back['moved']))))));
            }
            foreach ($back['skipped'] as $line) {
                $liveform->add_warning(h($line));
            }
            if (!$back['moved'] && !$back['skipped']) {
                $liveform->add_error(h(lang('No page went back.')));
            }
        }
        header('Location: ' . PATH . SOFTWARE_DIRECTORY . '/legacy_to_designer.php#ltd-back-result');
        exit;
    }
    // Towards Bootstrap 5: a Legacy design's trial design made or deleted.
    // Not while a move runs.
    if (isset($_POST['bootstrap_trial'])) {
        $trial_design = (int)($_POST['design'] ?? 0);
        if (pg_lbs_moves_running()) {
            $liveform->add_error(h(lang('A move is running: make or delete a trial design when it has ended.')));
        } elseif ($_POST['bootstrap_trial'] === 'delete') {
            $trial_result = pg_lbs_trial_delete($trial_design, $user);
            if ($trial_result['ok']) {
                $liveform->add_notice(h(lang(array('string' => 'The trial design {var:1} was deleted, with {var:2} shared parts and {var:3} files made for it.',
                    'vars' => array($trial_result['name'], $trial_result['parts'], $trial_result['files'])))));
            } else {
                $liveform->add_error(h($trial_result['error']));
            }
        } else {
            $trial_result = pg_lbs_trial_make($trial_design, $user);
            if ($trial_result['ok']) {
                $liveform->add_notice(h(lang(array('string' => 'The trial design {var:1} was made: {var:2} shared parts copied, files copied: {var:3}. No page uses it.',
                    'vars' => array($trial_result['name'], $trial_result['parts'], $trial_result['files'] ? implode(', ', $trial_result['files']) : lang('none'))))));
            } else {
                $liveform->add_error(h($trial_result['error']));
            }
            foreach ($trial_result['notes'] as $line) {
                $liveform->add_warning(h($line));
            }
        }
        header('Location: ' . PATH . SOFTWARE_DIRECTORY . '/legacy_to_designer.php#ltd-back-result');
        exit;
    }
    // Towards Bootstrap 5: a trial design's palette and look read from its
    // Theme file and put on it.
    if (isset($_POST['bootstrap_theme'])) {
        $theme_design = (int)($_POST['design'] ?? 0);
        $theme_result = pg_lbs_theme_make($theme_design, $user);
        if ($theme_result['ok']) {
            $liveform->add_notice(h(lang(array('string' => 'The trial design wears the palette {var:1} and the look {var:2}, read from its Theme file.',
                'vars' => array($theme_result['palette'], $theme_result['look'])))));
        } else {
            $liveform->add_error(h($theme_result['error']));
        }
        header('Location: ' . PATH . SOFTWARE_DIRECTORY . '/legacy_to_designer.php#ltd-theme-' . $theme_design);
        exit;
    }
    // Towards Bootstrap 5: a Legacy design's pages, all or the chosen ones,
    // moved to its trial design, or the trial's pages that came from it sent
    // back, one or all. The run is worked as the move above (#ltd-run).
    if (isset($_POST['bootstrap_move'])) {
        $move_design = (int)($_POST['design'] ?? 0);
        if ($_POST['bootstrap_move'] === 'back') {
            $move_direction = 'back';
            $move_pages = ((int)($_POST['page'] ?? 0) > 0) ? array((int)$_POST['page']) : null;
        } else {
            $move_direction = 'move';
            $move_pages = !empty($_POST['all']) ? null : array_map('intval', (array)($_POST['pages'] ?? array()));
        }
        $move_error = pg_lbs_move_start($move_direction, $move_design, $move_pages, $user);
        if ($move_error === '') {
            header('Location: ' . PATH . SOFTWARE_DIRECTORY . '/legacy_to_designer.php#ltd-run');
            exit;
        }
        $liveform->add_error(h($move_error));
        header('Location: ' . PATH . SOFTWARE_DIRECTORY . '/legacy_to_designer.php#ltd-trial-' . $move_design);
        exit;
    }
    // Designs moved earlier: Convert in a design's dry run drawer runs the
    // page_parts and types steps on its pages, with the starter layouts the
    // browser built for the page types its dry run converts.
    if (!empty($_POST['earlier_convert'])) {
        $earlier_id = (int)($_POST['earlier'] ?? 0);
        $earlier_row = pg_lte_row(pg_lte_designs(pg_ltd_closed_measure()), $earlier_id);
        $starters = ($earlier_row !== null) ? pg_ltd_starters_clean($_POST['starters'] ?? '', pg_ltd_plan_type_kinds(array(pg_lte_plan($earlier_row)))) : array();
        unset($_POST['starters'], $_REQUEST['starters']);
        $earlier_error = pg_lte_run_start($earlier_id, $user, $starters);
        if ($earlier_error === '') {
            log_activity(lang(array('string' => 'the conversion of the design {var:1} in the Page Design Studio was started', 'vars' => array((string)$earlier_row['name']))), $_SESSION['sessionusername']);
            header('Location: ' . PATH . SOFTWARE_DIRECTORY . '/legacy_to_designer.php#ltd-run');
            exit;
        }
        $liveform->add_error(h($earlier_error));
        header('Location: ' . PATH . SOFTWARE_DIRECTORY . '/legacy_to_designer.php#ltd-back-result');
        exit;
    }
    foreach ((array)($_POST['styles'] ?? array()) as $id) {
        if ((int)$id > 0) $chosen[(int)$id] = true;
    }
    foreach ((array)($_POST['sets'] ?? array()) as $key) {
        if (is_string($key) && preg_match('/^[0-9a-f]{16}$/', $key)) $chosen_sets[$key] = true;
    }
    if (!empty($_POST['convert'])) {
        // The page types' starter layouts the browser built at Convert, kept
        // for the kinds this dry run converts.
        $starters = pg_ltd_starters_clean($_POST['starters'] ?? '', pg_ltd_plan_type_kinds(pg_ltd_plan(array_keys($chosen), array_keys($chosen_sets))));
        unset($_POST['starters'], $_REQUEST['starters']);
        $run_error = pg_ltd_run_start(array_keys($chosen), $user, array_keys($chosen_sets), $starters);
        if ($run_error === '') {
            $started = pg_ltd_state_read();
            log_activity(lang(array('string' => 'the move of {var:1} styles to the Page Design Studio was started', 'vars' => array(count((array)($started['styles'] ?? array()))))), $_SESSION['sessionusername']);
            header('Location: ' . PATH . SOFTWARE_DIRECTORY . '/legacy_to_designer.php#ltd-run');
            exit;
        }
    }
    $plan = pg_ltd_plan(array_keys($chosen), array_keys($chosen_sets));
}

$running = pg_ltd_state_read();
$moving = pg_lbs_move_state_read();
// Buttons that write wait for either kind of move.
$busy = pg_lbs_moves_running();
$report = pg_ltd_report();
$sets = pg_ltd_sets($report);
$back_designs = pg_ltc_designs();
$moved = pg_ltd_moved_styles($report, $back_designs, pg_ltc_runs());

// The one door from All Page Styles (?style=<id>): the style, or the set it
// moves with, arrives ticked with its dry run drawn; the link's
// #ltd-dry-run scrolls to it. Nothing is written.
if ($plan === null && !$busy && is_scalar($_GET['style'] ?? null)) {
    $door = pg_ltd_door_choice($sets, (int)$_GET['style']);
    if ($door['styles'] || $door['sets']) {
        $chosen = array_fill_keys($door['styles'], true);
        $chosen_sets = array_fill_keys($door['sets'], true);
        $plan = pg_ltd_plan($door['styles'], $door['sets']);
    }
}

$state_badges = array(
    'ready'     => array('theme-success', lang('Ready')),
    'attention' => array('theme-warning', lang('Needs attention')),
    'blocked'   => array('bg-1 fg-body border', lang('Cannot be opened')),
);

$region_labels = array(
    'page'             => lang('Page regions'),
    'system'           => lang('System region'),
    'common'           => lang('Common regions'),
    'common_converted' => lang('Common regions already components'),
    'designer'         => lang('Designer regions'),
    'missing'          => lang('Common regions not found'),
    'dynamic'          => lang('Dynamic regions'),
    'menu'             => lang('Menus'),
    'menu_sequence'    => lang('Menu sequences'),
    'login'            => lang('Login regions'),
    'ad'               => lang('Ad regions'),
    'cart'             => lang('Cart regions'),
    'tag_cloud'        => lang('Tag clouds'),
    'mobile_switch'    => lang('Mobile switches'),
    'pdf'              => lang('PDF regions'),
    'comments_block'   => lang('Comments blocks'),
);

// The names of a page list, folded under a summary.
$page_list = function ($pages, $summary) {
    if (!$pages) return '';
    $items = '';
    foreach ($pages as $p) {
        $extra = isset($p['holder']) ? ' <span class="fg-secondary">(' . h(lang(array('string' => 'held by {var:1}', 'vars' => array($p['holder'] !== '' ? $p['holder'] : lang('Unknown'))))) . ')</span>' : '';
        $items .= '<li>' . h($p['page_name']) . $extra . '</li>';
    }
    return '<details><summary>' . h($summary) . '</summary><ul class="mb-0 mt-1 ps-12">' . $items . '</ul></details>';
};

// One row per style, under its set's head row or under the styles that
// move alone.
$style_row = function ($s) use ($state_badges, $region_labels, $page_list, $chosen, $moved) {
    $is_moved = isset($moved[$s['id']]);
    $badge = $is_moved ? array('bg-1 fg-body border', lang('Already moved')) : $state_badges[$s['state']];

    $output_pages = $page_list($s['own'], lang(array('string' => '{var:1} own', 'vars' => array(pg_format_number(count($s['own']), 0)))))
        . $page_list($s['folder'], lang(array('string' => '{var:1} by folder', 'vars' => array(pg_format_number(count($s['folder']), 0)))));
    if ($s['trees'] > 0) {
        $output_pages .= '<div class="small fg-secondary">' . h(lang(array('string' => '{var:1} already designed', 'vars' => array(pg_format_number($s['trees'], 0))))) . '</div>';
    }
    if ($output_pages === '') $output_pages = '<span class="fg-secondary">0</span>';

    $output_regions = '';
    foreach ($region_labels as $type => $label) {
        if (empty($s['regions']['counts'][$type])) continue;
        $tone = ($type === 'missing') ? 'theme-warning' : 'bg-1 fg-body border';
        $output_regions .= '<span class="badge rounded-pill ' . $tone . ' me-1 mb-1 fw-normal">' . h($label) . ': ' . (int)$s['regions']['counts'][$type] . '</span>';
    }
    if ($s['page_regions'] > 0) {
        $output_regions .= '<div class="small fg-secondary">' . h(lang(array('string' => '{var:1} page region contents on its pages', 'vars' => array(pg_format_number($s['page_regions'], 0))))) . '</div>';
    }

    $lines = array();
    foreach ($s['reasons'] as $code) {
        switch ($code) {
            case 'refusal':
                $lines[] = array('fg-danger', $s['refusal']);
                break;
            case 'php':
                $lines[] = array('fg-warning', lang('The style\'s code holds PHP, which the import into the Page Design Studio does not keep: check the frame before saving.') . ($s['php_line'] !== '' ? ' ' . $s['php_line'] : ''));
                break;
            case 'missing':
                $lines[] = array('fg-warning', lang(array('string' => 'Common regions with no record: {var:1}', 'vars' => array(implode(', ', $s['regions']['missing'])))));
                break;
            case 'locked':
                $lines[] = array('fg-warning', lang(array('string' => '{var:1} pages are being edited in the Page Design Studio.', 'vars' => array(count($s['locked'])))));
                break;
            case 'open':
                $lines[] = array('fg-warning', lang(array('string' => 'Open in the Page Design Studio by {var:1}.', 'vars' => array(implode(', ', $s['open'])))));
                break;
        }
    }
    foreach ($s['notes'] as $code) {
        switch ($code) {
            case 'dynamic':
                $lines[] = array('fg-secondary', lang('Dynamic regions stay PHP, edited from their node.'));
                break;
            case 'custom_layout':
                $lines[] = array('fg-secondary', lang(array('string' => '{var:1} pages keep a custom layout inside the system region.', 'vars' => array($s['custom_layouts']))));
                break;
            case 'no_pages':
                $lines[] = array('fg-secondary', $is_moved ? lang('Its pages are in the design: it stays so that Back to classic can bring them back.') : lang('No page uses this style.'));
                break;
        }
    }
    if ($s['mobile'] > 0 && defined('MOBILE') && MOBILE) {
        $lines[] = array('fg-secondary', lang('A folder or page uses it as its mobile style: the classic style stays and keeps serving phones.'));
    }
    $output_notes = '';
    foreach ($lines as $l) {
        $output_notes .= '<div class="small ' . $l[0] . '">' . h($l[1]) . '</div>';
    }

    $output_action = '';
    if ($s['state'] !== 'blocked' && !$is_moved) {
        $output_action .= '<input class="check m-1" type="checkbox" name="styles[]" value="' . (int)$s['id'] . '" form="ltd_dry_run" aria-label="' . h($s['name']) . '"' . (isset($chosen[$s['id']]) ? ' checked' : '') . '>';
        $output_action .= '<a class="m-1 btn-data-control btn btn-outline theme-secondary border-2" title="' . h(lang('Open in the Page Design Studio')) . '" href="legacy_to_designer.php?style=' . (int)$s['id'] . '#ltd-dry-run"><i class="bi bi-magic"></i></a>';
    }

    return '
        <tr>
            <td class="align-middle text-start">' . $output_action . '</td>
            <td class="align-middle"><a href="edit_' . h($s['type']) . '_style.php?id=' . (int)$s['id'] . '">' . h($s['name']) . '</a>'
                . ($s['theme'] !== '' ? '<div class="small fg-secondary">' . h($s['theme']) . '</div>' : '') . '</td>
            <td class="align-middle"><span class="badge rounded-pill ' . $badge[0] . '">' . h($badge[1]) . '</span></td>
            <td class="align-middle">' . $output_pages . '</td>
            <td class="align-middle">' . $output_regions . '</td>
            <td class="align-middle">' . $output_notes . '</td>
        </tr>';
};

// A set: its box (for the dry run), its design's name, how many styles and
// pages, its theme file and the stylesheets and scripts its styles share,
// then its styles. The styles that move alone close the table.
$by_id = array();
foreach ($report as $s) $by_id[$s['id']] = $s;
$output_rows = '';
foreach ($sets['sets'] as $set) {
    $files = '';
    foreach (array('css' => 'bi-filetype-css', 'js' => 'bi-filetype-js') as $kind => $icon) {
        foreach ($set['refs'][$kind] as $address) {
            $files .= '<li class="text-break"><i class="bi ' . $icon . ' me-1" aria-hidden="true"></i>' . h($address) . '</li>';
        }
    }
    // A set moved whole has nothing left to choose.
    $set_moved = !array_diff_key(array_flip($set['styles']), $moved);
    $summary = lang(array('string' => '{var:1} stylesheets, {var:2} scripts', 'vars' => array(count($set['refs']['css']), count($set['refs']['js']))));
    $output_rows .= '
        <tbody class="ltd-set">
        <tr class="ltd-set-head">
            <td class="align-middle text-start">' . ($set_moved ? '' : '<input class="check m-1" type="checkbox" name="sets[]" value="' . h($set['key']) . '" form="ltd_dry_run" aria-label="' . h($set['name']) . '"' . (isset($chosen_sets[$set['key']]) ? ' checked' : '') . '>') . '</td>
            <th scope="rowgroup" colspan="5" class="align-middle fw-normal">
                <span class="fw-semibold">' . h($set['name']) . '</span>
                <span class="small fg-secondary ms-2">' . h(lang(array('string' => '{var:1} styles, {var:2} pages', 'vars' => array(pg_format_number(count($set['styles']), 0), pg_format_number($set['pages'], 0))))) . '</span>
                <div class="small fg-secondary">' . h($set['theme'] !== '' ? lang(array('string' => 'Theme file: {var:1}', 'vars' => array($set['theme']))) : lang('The site\'s activated theme')) . '</div>'
                . ($files !== '' ? '<details class="small"><summary>' . h($summary) . '</summary><ol class="mb-0 mt-1 ps-12">' . $files . '</ol></details>' : '') . '
            </th>
        </tr>';
    foreach ($set['styles'] as $id) $output_rows .= $style_row($by_id[$id]);
    $output_rows .= '
        </tbody>';
}
if ($sets['alone']) {
    $output_rows .= '
        <tbody>
        <tr class="ltd-set-head">
            <td></td>
            <th scope="rowgroup" colspan="5" class="align-middle fw-normal"><span class="fw-semibold">' . h(lang('Styles that move alone')) . '</span>
                <div class="small fg-secondary">' . h(lang('No other style loads the same files with the same theme file and collection, or the Page Design Studio cannot open the style.')) . '</div></th>
        </tr>';
    foreach ($report as $s) {
        if (isset($sets['alone'][$s['id']])) $output_rows .= $style_row($s);
    }
    $output_rows .= '
        </tbody>';
}

// The measure: every page a Legacy design serves, counted by the region
// nodes left in its tree and in the components it places
// (pg_classic_closed_census()); the kinds most often left are named.
$measure = pg_ltd_closed_measure();
$figures = pg_ltd_closed_figures($measure['censuses'], count($report) - count($moved), $measure['designs']);
$left_kinds = array();
foreach (array_slice($figures['kinds'], 0, 3, true) as $kind => $n) {
    $left_kinds[] = (isset($region_labels[$kind]) ? $region_labels[$kind] : lang('Unknown')) . ' ' . pg_format_number($n, 0);
}
// Designs moved earlier: each Legacy design with its fully editable pages,
// its dry run in a drawer (?earlier=<id>, nothing written) and Convert.
$earlier_rows = pg_lte_designs($measure, array_column($back_designs, 'id'));
$earlier_open = is_scalar($_GET['earlier'] ?? null) ? (int)$_GET['earlier'] : 0;
$earlier_open_row = ($earlier_open > 0) ? pg_lte_row($earlier_rows, $earlier_open) : null;
$output_earlier = pg_lte_card_html($earlier_rows);
if ($earlier_open_row !== null) {
    $output_earlier .= pg_lte_drawer_html($earlier_open_row, pg_lte_plan($earlier_open_row), $busy);
}

$output_summary = '';
foreach (array(
    array(lang('Pages fully editable'), pg_format_number($figures['editable'], 0) . ' <small>/ ' . pg_format_number($figures['pages'], 0) . '</small>', lang('pages of the moved designs')),
    array(lang('Pages with a classic part'), pg_format_number($figures['classic'], 0), $left_kinds ? implode(' · ', $left_kinds) : lang('no classic part left')),
    array(lang('Styles still classic'), pg_format_number($figures['styles'], 0),
        $moved ? lang(array('string' => 'not moved yet; {var:1} moved ones are kept for Back to classic', 'vars' => array(pg_format_number(count($moved), 0)))) : lang('not moved yet')),
    array(lang('Designs moved'), pg_format_number($figures['designs'], 0), lang('Legacy designs')),
) as $tile) {
    $output_summary .= '
        <div class="pg-card pg-figure">
            <span class="pg-figure-label">' . h($tile[0]) . '</span>
            <span class="pg-figure-value">' . $tile[1] . '</span>
            <span class="pg-figure-note">' . h($tile[2]) . '</span>
        </div>';
}

$output_table = $report
    ? '<table class="table table-hover mb-0">
            <thead>
                <tr>
                    <th>' . lang('Action') . '</th>
                    <th>' . lang('Style') . '</th>
                    <th>' . lang('Status') . '</th>
                    <th>' . lang('Pages') . '</th>
                    <th>' . lang('Regions') . '</th>
                    <th>' . lang('Notes') . '</th>
                </tr>
            </thead>
            ' . $output_rows . '
        </table>'
    : '<p class="p-7 mb-0">' . h(lang('There is no classic style left: every style is a design.')) . '</p>';

// What stays classic after every style is moved: refused styles, dynamic
// regions, custom layouts and a card gateway no payment driver serves.
$frozen_gateway = '';
if (defined('ECOMMERCE') && ECOMMERCE && defined('ECOMMERCE_CREDIT_DEBIT_CARD') && ECOMMERCE_CREDIT_DEBIT_CARD
    && defined('ECOMMERCE_PAYMENT_GATEWAY') && in_array((string)ECOMMERCE_PAYMENT_GATEWAY, pg_payment_legacy_gateways(), true)
    && pg_payment_driver_for_gateway((string)ECOMMERCE_PAYMENT_GATEWAY) === '') {
    $frozen_gateway = (string)ECOMMERCE_PAYMENT_GATEWAY;
}
$output_classic = '';
foreach (pg_ltd_stays_classic($report, $frozen_gateway) as $item) {
    $styles = $item['styles'] ? ' <span class="fg-secondary">(' . h(implode(', ', $item['styles'])) . ')</span>' : '';
    switch ($item['code']) {
        case 'blocked':
            $text = lang(array('string' => '{var:1} styles the Page Design Studio cannot open stay as they are.', 'vars' => array($item['count'])));
            break;
        case 'dynamic':
            $text = lang(array('string' => '{var:1} dynamic regions stay PHP, edited from their node.', 'vars' => array($item['count'])));
            break;
        case 'custom_layout':
            $text = lang(array('string' => '{var:1} pages keep a custom layout inside the system region.', 'vars' => array($item['count'])));
            break;
        default:
            $text = lang(array('string' => 'Card payments stay on the {var:1} gateway code; a moved checkout page posts to it unchanged.', 'vars' => array($item['gateway'])));
    }
    $output_classic .= '<li>' . h($text) . $styles . '</li>';
}
if ($output_classic !== '') {
    $output_classic = '
    <div class="card my-7" id="ltd-stays-classic">
        <div class="card-header"><h2 class="h5 mb-0">' . h(lang('What stays classic')) . '</h2>
            <div class="small fg-secondary">' . h(lang('Kept and working after the move; nothing here is converted.')) . '</div></div>
        <div class="card-body"><ul class="small mb-0 ps-12">' . $output_classic . '</ul></div>
    </div>';
}

$output_plan = '';
if ($plan !== null) {
    $output_plan = $plan ? '' : '<p class="mb-0">' . h(lang('Choose a set or the styles to move first.')) . '</p>';
    $common_converts = false;
    foreach ($plan as $p) {
        $output_plan .= pg_ltd_plan_html($p);
        if (pg_ltd_plan_groups($p)['common']) $common_converts = true;
    }
    // A converted common region's component is its one source, on classic
    // pages too (classic-regions-in-designer): said before Convert.
    if ($common_converts) {
        $output_plan .= '<p class="pg-field-help mb-0"><i class="bi bi-info-circle me-1" aria-hidden="true"></i>' . h(lang('From now on these common regions are edited in the Page Design Studio, on classic pages too.')) . '</p>';
    }
    $output_convert = '';
    if ($plan && !$busy) {
        $hidden = '';
        foreach ($plan as $p) {
            if ($p['skip'] !== '') continue;
            if ($p['kind'] === 'style') $hidden .= '<input type="hidden" name="styles[]" value="' . (int)$p['id'] . '">';
            if ($p['kind'] === 'set') $hidden .= '<input type="hidden" name="sets[]" value="' . h($p['key']) . '">';
        }
        if ($hidden !== '') {
            // The page types' widgets start from the editor's own starter
            // layouts: built here at Convert and posted with it.
            $convert_kinds = pg_ltd_plan_type_kinds($plan);
            $output_convert .= '
        <form method="post" action="legacy_to_designer.php" id="ltd_convert" class="card-footer d-flex flex-wrap align-items-center gap-3" data-kinds="' . h(json_encode($convert_kinds)) . '">' . get_token_field() . $hidden . '
            <input type="hidden" name="convert" value="1"><input type="hidden" name="starters" value="">
            <button type="submit" class="pg-button pg-button-fill"><i class="bi bi-magic" aria-hidden="true"></i>' . h(lang('Convert')) . '</button>
            <a class="pg-button pg-button-quiet" href="legacy_to_designer.php">' . h(lang('Cancel')) . '</a>
            <span class="small fg-secondary" id="ltd_convert_note" aria-live="polite">' . h(lang('Writes what is listed above. A page somebody holds is skipped; undo is a page\'s revision history and deleting a shared component.')) . '</span>
        </form>';
            // Always, page types or none: with no kinds the script sends at
            // once and disables the button, so a second press posts nothing.
            $output_convert .= pg_ltd_convert_script();
        }
    }
    $output_plan = '
    <div class="card my-7" id="ltd-dry-run">
        <div class="card-header"><h2 class="h5 mb-0">' . h(lang('Dry run')) . '</h2>
            <div class="small fg-secondary">' . h(lang('What moving the chosen sets and styles would write. Nothing has been changed.')) . '</div></div>
        <div class="card-body">' . ($run_error !== '' ? '<div class="fg-danger mb-3">' . h($run_error) . '</div>' : '') . $output_plan . '</div>' . $output_convert . '
    </div>';
}

// The run under way, worked by this screen's requests while it is open and
// by the general job when it is not.
$output_run = '';
if ($running !== null || $moving !== null) {
    if ($moving !== null) {
        // Pages moving to a trial design or back (legacy_bootstrap_move.php).
        $progress = pg_lbs_move_state_progress($moving);
        $run_title = ($moving['direction'] === 'back') ? lang('Sending pages back to the Legacy design') : lang('Moving pages to the trial design');
        $run_text = lang('{var:1} of {var:2} pages done');
        $run_done = 'legacy_to_designer.php?ended=1#ltd-moves-' . (int)$moving['legacy'];
    } else {
        $progress = pg_ltd_state_progress($running);
        $run_title = lang('Moving to the Page Design Studio');
        $run_text = !empty($running['earlier']) ? lang('{var:1} of {var:2} designs done') : lang('{var:1} of {var:2} styles done');
        $run_done = 'legacy_to_designer.php?ended=1#ltd-ended';
    }
    $output_run = '
    <div class="card my-7" id="ltd-run">
        <div class="card-header"><h2 class="h5 mb-0">' . h($run_title) . '</h2></div>
        <div class="card-body"><div id="ltd_progress" aria-live="polite">' . h(str_replace(array('{var:1}', '{var:2}'), array($progress['done'], $progress['total']), $run_text)) . '</div>
            <div class="small fg-secondary mt-1">' . h(lang('You can leave this screen: the general job carries the move on.')) . '</div></div>
    </div>
<script>
(function () {
    var token = ' . json_encode((string)($_SESSION['software']['token'] ?? '')) . ';
    var texts = ' . json_encode(array('progress' => $run_text, 'done' => $run_done, 'error' => lang('The connection failed. Reload the page to carry on.'))) . ';
    var box = document.getElementById("ltd_progress");
    var step = function () {
        var body = new URLSearchParams();
        body.set("ajax", "1");
        body.set("step", "run");
        body.set("token", token);
        fetch("legacy_to_designer.php", {method: "POST", body: body, credentials: "same-origin"}).then(function (r) { return r.json(); }).then(function (a) {
            if (!a.ok) { box.textContent = a.text || texts.error; return; }
            if (a.status === "running" || a.status === "busy") {
                if (a.progress) { box.textContent = texts.progress.replace("{var:1}", a.progress.done).replace("{var:2}", a.progress.total); }
                setTimeout(step, a.status === "busy" ? 3000 : 200);
            } else {
                window.location.href = texts.done;
            }
        }, function () { box.textContent = texts.error; });
    };
    step();
})();
</script>';
}

// The kept reports of the last runs; the one just ended opens.
$ended = !empty($_GET['ended']) && $running === null && $moving === null;
$output_runs = '';
$output_ended = '';
foreach (pg_ltd_reports(5) as $r_index => $r) {
    $c = $r['counts'];
    $lines = '';
    foreach ($r['lines'] as $l) {
        $tone = ($l['kind'] === 'failed') ? 'fg-danger' : (($l['kind'] === 'skipped') ? 'fg-warning' : '');
        $style = isset($r['names'][(string)$l['style']]) ? $r['names'][(string)$l['style']] . ': ' : '';
        $lines .= '<li' . ($tone !== '' ? ' class="' . $tone . '"' : '') . '>' . h($style . $l['text']) . '</li>';
    }
    if (!empty($r['more'])) $lines .= '<li class="fg-secondary">' . h(lang(array('string' => '{var:1} more lines', 'vars' => array(pg_format_number($r['more'], 0))))) . '</li>';
    $output_runs .= '
        <details class="mb-3"' . (($ended && $r_index === 0) ? ' open' : '') . '><summary>' . h(get_absolute_time(array('timestamp' => (int)($r['finished'] ?? $r['started']), 'format' => 'plain_text'))) . ' · '
        . h(lang(array('string' => '{var:1} styles, {var:2} pages, {var:3} components, {var:4} widgets, {var:5} skipped, {var:6} failed',
            'vars' => array($c['styles'], $c['pages'], $c['components'], $c['widgets'], $c['skipped'], $c['failed'])))) . ' · ' . h((string)$r['username']) . '</summary>
            <ul class="small mb-0 mt-1 ps-12">' . $lines . '</ul></details>';
}
// The move just ended: the designs it made open in the editor, the report
// is the first of the earlier moves.
if ($ended) {
    $last = pg_ltd_reports(1);
    $designs = $last ? pg_ltd_run_designs($last[0]) : array();
    $design_rows = $designs ? db_items("SELECT style_id, style_name FROM style WHERE style_layout = 'visual_designer' AND style_id IN (" . implode(',', array_map('intval', $designs)) . ") ORDER BY style_name") : array();
    $open = '';
    foreach ($design_rows as $i => $d) {
        $open .= '<a class="pg-button ' . ($i === 0 ? 'pg-button-fill' : 'pg-button-quiet') . '" href="edit_system_style.php?id=' . (int)$d['style_id'] . '">'
            . '<i class="bi bi-brush" aria-hidden="true"></i>'
            . h(count($design_rows) === 1 ? lang('Open the design') : lang(array('string' => 'Open {var:1}', 'vars' => array((string)$d['style_name'])))) . '</a>';
    }
    if ($last) {
        $output_ended = '
    <div class="card my-7" id="ltd-ended">
        <div class="card-header"><h2 class="h5 mb-0">' . h(lang('The move has ended')) . '</h2></div>
        <div class="card-footer d-flex flex-wrap align-items-center gap-3">' . $open . '
            <a class="pg-button pg-button-quiet" href="#ltd-runs">' . h(lang('Report')) . '</a>
        </div>
    </div>';
    }
}
if ($output_runs !== '') {
    $output_runs = '
    <div class="card my-7" id="ltd-runs">
        <div class="card-header"><h2 class="h5 mb-0">' . h(lang('Earlier moves')) . '</h2></div>
        <div class="card-body">' . $output_runs . '</div>
    </div>';
}

// Back to classic: each set's design with its pages, the whole design or one
// page sent back to the classic style it came from. No button while a move
// runs.
$output_back = '';
foreach ($back_designs as $d) {
    $rows = '';
    $ready = 0;
    foreach ($d['pages'] as $p) {
        if ($p['refusal'] === '') {
            $ready++;
            $action = '<form method="post" action="legacy_to_designer.php" class="d-inline">' . get_token_field()
                . '<input type="hidden" name="back" value="1"><input type="hidden" name="design" value="' . (int)$d['id'] . '">'
                . '<input type="hidden" name="page" value="' . (int)$p['page_id'] . '">'
                . '<button type="submit" class="btn btn-sm btn-outline theme-secondary rounded-pill px-4"'
                . ' aria-label="' . h(lang(array('string' => 'Send {var:1} back to {var:2}', 'vars' => array($p['page_name'], $p['origin_name'])))) . '"'
                . ($busy ? ' disabled' : '') . '>' . h(lang('Send back')) . '</button></form>';
        } else {
            $action = '<span class="small fg-secondary">' . h(pg_ltc_refusal_text($p['refusal'])) . '</span>';
        }
        // Below md the classic style goes under the page name, so the button
        // column stays in view without scrolling the table.
        $rows .= '<tr><td>' . h($p['page_name'])
            . '<div class="small fg-secondary md:d-none">' . h($p['origin_name']) . '</div></td>'
            . '<td class="d-none md:d-table-cell">' . h($p['origin_name']) . '</td>'
            . '<td class="text-end">' . $action . '</td></tr>';
    }
    $all = '';
    if ($ready > 0) {
        $all = '<form method="post" action="legacy_to_designer.php" class="mb-3">' . get_token_field()
            . '<input type="hidden" name="back" value="1"><input type="hidden" name="design" value="' . (int)$d['id'] . '">'
            . '<button type="submit" class="pg-button pg-button-fill"' . ($busy ? ' disabled' : '') . '>'
            . '<i class="bi bi-arrow-counterclockwise me-2" aria-hidden="true"></i>'
            . h(lang(array('string' => 'Send {var:1} pages back', 'vars' => array($ready)))) . '</button></form>';
    }
    $output_back .= '
        <div class="mb-7" id="ltd-back-' . (int)$d['id'] . '">
            <h3 class="h6">' . h($d['name']) . '</h3>
            ' . $all . '
            <details><summary>' . h(lang(array('string' => '{var:1} pages', 'vars' => array(count($d['pages']))))) . '</summary>
                <div class="table-responsive"><table class="table table-sm align-middle mb-0 mt-3">
                    <thead><tr><th scope="col">' . h(lang('Page')) . '</th><th scope="col" class="d-none md:d-table-cell">' . h(lang('Classic style')) . '</th><th scope="col" class="text-end">' . h(lang('Back to classic')) . '</th></tr></thead>
                    <tbody>' . $rows . '</tbody></table></div></details>
        </div>';
}
if ($output_back !== '') {
    $output_back = '
    <div class="card my-7" id="ltd-back">
        <div class="card-header"><h2 class="h5 mb-0">' . h(lang('Back to classic')) . '</h2>
            <div class="small fg-secondary">' . h(lang('A set\'s design sends its pages back to the classic styles they came from. Each page\'s design is kept in its History; the design stays for a later move.')) . '</div></div>
        <div class="card-body">' . $output_back . '</div>
    </div>';
}

// Towards Bootstrap 5: each Legacy design, and the report of the one asked
// for (?bootstrap=<id>), read and converted in memory only; each one's
// trial design, and the preview asked for (?preview=<id>&page=<page id>).
$bootstrap_open = (int)($_GET['bootstrap'] ?? 0);
$bootstrap_preview = (int)($_GET['preview'] ?? 0);
$bootstrap_designs = pg_lbs_designs();
$bootstrap_trials = array();
$bootstrap_records = pg_lbs_trials_read();
$bootstrap_pictures = false;
foreach ($bootstrap_designs as $d) {
    if (!$d['assets']['bootstrap3']) continue;
    $trial = pg_lbs_trial_of($d['id'], $bootstrap_records);
    $preview = null;
    if ($trial !== null && $bootstrap_preview === $d['id']) {
        $preview = array('pages' => pg_lbs_trial_pages($d['id']), 'page' => (int)($_GET['page'] ?? 0));
        $bootstrap_pictures = true;
    }
    $bootstrap_trials[$d['id']] = pg_lbs_trial_card_html($d['id'], $trial, array(
        'users' => $trial !== null ? pg_lbs_trial_users($trial['trial']) : 0,
        'running' => $busy,
        'preview' => $preview,
        'theme' => $trial !== null ? pg_lbs_theme_card_html($d['id'], $trial, pg_design_look_ready() ? db_item("SELECT style_palette AS palette, style_look AS look FROM style WHERE style_id = '" . (int)$trial['trial'] . "' LIMIT 1") : null) : '',
        'move' => $trial !== null ? pg_lbs_move_card_html($d['id'], $trial, pg_lbs_trial_pages($d['id']), pg_lbs_moved_pages($d['id'], $trial['trial']), pg_lbs_move_reports($d['id'], 3), $busy) : '',
    ));
}
$output_bootstrap = pg_lbs_card_html($bootstrap_designs, $bootstrap_open, $bootstrap_open > 0 ? pg_lbs_design_report($bootstrap_open, $bootstrap_designs) : null, $bootstrap_trials)
    . ($bootstrap_pictures ? pg_js_bundle_tags('assets/js/pg_live_picture.min.js') : '');

// Dry run is the toolbar's primary action; it submits this hidden form, which
// carries the token and the ticked styles (their checkboxes name it in form=).
// Neither is drawn while a move runs.
$output_form = '';
$toolbar_primary = '';
$toolbar_grow = '';
if ($report && !$busy) {
    $toolbar_primary = '<button type="submit" form="ltd_dry_run" class="pg-button pg-button-fill"><i class="bi bi-clipboard-check" aria-hidden="true"></i>' . h(lang('Dry run')) . '</button>';
    $toolbar_grow = '<span class="small fg-secondary">' . h(lang('Tick a set or the styles to move, then see what would be written for each.')) . '</span>';
    $output_form = '<form id="ltd_dry_run" method="post" action="legacy_to_designer.php#ltd-dry-run" hidden>' . get_token_field() . '</form>';
}

print
pg_page_shell([
        'title' => lang('Move to the Page Design Studio'),
        'extra classes' => 'design',
        'icon' => 'design',
        'heading' => lang('Move to the Page Design Studio'),
        'heading_description' => lang('Every classic style with its pages and regions, and what each needs before it is opened in the Page Design Studio. Nothing is changed here.'),
        'breadcrumb' => array(array('label' => lang('All Page Styles'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_styles.php'), array('label' => lang('Move to the Page Design Studio'))),
    ]) . '
<main id="content" class="container-fluid">
    ' . pg_screen_toolbar(array(
        'primary' => $toolbar_primary,
        'grow' => $toolbar_grow,
        'secondary' => array('label' => lang('All Page Styles'), 'url' => 'view_styles.php', 'icon' => 'bi-arrow-left'),
    )) . '
    <div class="pg-figures my-7" role="group" aria-label="' . h(lang('The move')) . '">' . $output_summary . '</div>
    ' . $output_form . $output_run . $output_ended . $output_plan . '
    <div class="card my-7" id="ltd-styles">
        <div class="card-header"><h2 class="h5 mb-0">' . h(lang('Styles')) . '</h2>
            <div class="small fg-secondary">' . h(lang(array('string' => 'Sets: {var:1}. Styles that load the same stylesheets and scripts in the same order, with the same theme file and collection, form a set and move as one Legacy design.', 'vars' => array(count($sets['sets']))))) . '</div></div>
        <div class="card-body p-0 table-responsive">' . $output_table . '</div>
    </div>
    ' . $output_earlier . '
    <div id="ltd-back-result">' . $liveform->output_errors() . $liveform->output_notices() . $liveform->get_warnings() . '</div>
    ' . $output_back . $output_bootstrap . $output_classic . $output_runs . '
</main>
' .
output_footer();

$liveform->remove_form('legacy_to_designer');

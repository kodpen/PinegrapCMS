<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The new dashboard's System Status card and its look. The card draws the
 * gauge and the check chips dashboard widget 2 draws (includes/fn/
 * health_gauge.php), from the same cached checks, for the same roles;
 * "Details" opens the Release Notes dialog widget 2's header opens. The
 * look is the person's card style, backdrop, density and lights, the site's
 * Appearance values until they choose their own.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_DASHBOARD_V2')) {
    exit;
}

/**
 * The person's look, cleaned: what they chose where they chose it, the
 * site's Appearance values (pg_dashboard_appearance()) for the rest. An
 * unknown value counts as not chosen.
 *
 * @param string     $look_json the person's row's look column
 * @param array|null $site_row  the dashboard row (widget_theme, panel_backdrop)
 * @return array style, backdrop (the choice, "auto" kept), drawn (the
 *               backdrop the page draws), dense, calm
 */
function pg_dashboard_v2_look($look_json, $site_row)
{
    $choices = pg_dashboard_appearance_choices();
    $styles = pg_dashboard_v2_styles();
    $site = pg_dashboard_appearance($site_row);

    $look = json_decode((string) $look_json, true);

    if (!is_array($look)) {
        $look = array();
    }

    $style = (isset($look['style']) && is_string($look['style']) && isset($styles[$look['style']]))
        ? $look['style']
        : $site['widget_theme'];

    $backdrop = (isset($look['backdrop']) && in_array($look['backdrop'], $choices['panel_backdrop'], true))
        ? $look['backdrop']
        : $site['panel_backdrop'];

    // "auto" is resolved from the style this person sees, which may be one
    // of the new dashboard's own (pg_dashboard_appearance() knows only the
    // site's four).
    $drawn = ($backdrop === 'auto') ? $styles[$style] : $backdrop;

    return array(
        'style'    => $style,
        'backdrop' => $backdrop,
        'drawn'    => $drawn,
        'dense'    => !empty($look['dense']),
        'calm'     => !empty($look['calm']),
    );
}

/**
 * The attributes of the page's main#content for a look: the card style and
 * the backdrop as the old dashboard's attributes, which the panel stylesheet
 * already reads, and compact and lights off as classes.
 *
 * @param array $look from pg_dashboard_v2_look()
 * @return string HTML attributes, with a leading space
 */
function pg_dashboard_v2_look_attributes($look)
{
    $classes = 'container-fluid pg-dash'
        . (!empty($look['dense']) ? ' pg-dash-compact' : '')
        . (!empty($look['calm']) ? ' pg-dash-calm' : '');

    return ' class="' . $classes . '" data-widget-theme="' . h($look['style']) . '" data-panel-backdrop="' . h($look['drawn']) . '"';
}

/**
 * The checks as chips in widget 2's order. Only the failed ones are always
 * drawn: they are what needs somebody now. Every other check (warnings, the
 * priority checks, the calm rest) folds behind one chip that opens them, so
 * a healthy site's card is its gauge and one quiet chip.
 *
 * That chip reads "+n more" after failed chips and "n checks" when it stands
 * alone. Warnings inside it are counted in words and tint it: the tint alone
 * would not tell them to someone who cannot see the colour.
 *
 * @param array $checks get_system_status_checks()['checks']
 * @param int   $role
 * @param array $fixes     check key => its Fix (pg_maintenance_tools_fixes())
 * @param bool  $mailboxes whether the reader may open the Mailboxes card
 *                         (pg_system_status_mailboxes_open())
 * @return string HTML
 */
function pg_dashboard_v2_status_chips($checks, $role, $fixes = array(), $mailboxes = true)
{
    $urgent = array();
    $folded = array();
    $warnings = 0;

    foreach (pg_system_status_order($checks) as $check) {

        if ($check['state'] === 'fail') {
            $urgent[] = $check;
            continue;
        }

        $folded[] = $check;

        if ($check['state'] === 'warn') {
            $warnings++;
        }
    }

    $output = pg_system_status_chips($urgent, $role, 'system_status_detail_', $fixes, $mailboxes);

    if (empty($folded)) {
        return $output;
    }

    if (!empty($urgent)) {
        $summary = lang(array('string' => '+{var:1} more', 'vars' => count($folded)));
    } elseif (count($folded) === 1) {
        $summary = lang('1 check');
    } else {
        $summary = lang(array('string' => '{var:1} checks', 'vars' => count($folded)));
    }

    if ($warnings === 1) {
        $summary .= ' · ' . lang('1 warning');
    } elseif ($warnings > 1) {
        $summary .= ' · ' . lang(array('string' => '{var:1} warnings', 'vars' => $warnings));
    }

    return $output . '<details class="pg-dash-status-more"><summary' . (($warnings > 0) ? ' data-tone="warn"' : '') . '>'
        . h($summary) . '</summary>'
        . '<div class="pg-dash-status-more-list">' . pg_system_status_chips($folded, $role, 'system_status_more_', $fixes, $mailboxes) . '</div></details>';
}

/**
 * The checks the Maintenance scan settles in place (Web Server Rules, Write
 * Permissions, CA Certificate Bundle, Database Health) lead to its Problems
 * row while they are wrong: their chip's "Open it". A
 * check with a screen of its own keeps it; a Fix in the chip keeps running
 * there. Pure.
 *
 * @param array  $checks get_system_status_checks()['checks']
 * @param string $href   the section's Problems row; '' for a person who may
 *                       not open it
 * @return array the checks
 */
function pg_dashboard_v2_status_scan_links(array $checks, $href)
{
    if ((string) $href === '') {
        return $checks;
    }

    $settled = array('Web Server Rules', 'Write Permissions', 'CA Certificate Bundle', 'Database Health');

    foreach ($checks as $index => $check) {
        $key = isset($check['key']) ? (string) $check['key'] : '';
        $state = isset($check['state']) ? (string) $check['state'] : '';

        if (in_array($key, $settled, true) && in_array($state, array('fail', 'warn'), true) && empty($check['href'])) {
            $checks[$index]['href'] = (string) $href;
        }
    }

    return $checks;
}

/**
 * The System Status card, or nothing for a person widget 2 is not drawn for.
 *
 * Every check is a chip here, jobs included: the card has no jobs column,
 * and a job's chip links where its line in widget 2 does. A check whose way
 * out is a tool carries that tool's Fix in its panel; the other tools live
 * in Site Settings > Maintenance scan > Tools, which "Tools" in the
 * head opens.
 *
 * @param array      $user   the row validate_user() returned
 * @param array|null $status get_system_status_checks()'s answer; read when null
 * @param bool       $off    the person hid the card: drawn hidden, so the
 *                           edit mode can show it again
 * @param array|null $tools  pg_maintenance_tools_list() for this person; read
 *                           when null
 * @return string HTML
 */
function pg_dashboard_v2_status($user, $status = null, $off = false, $tools = null)
{
    if (!isset($user['role']) || ($user['role'] >= 3)) {
        return '';
    }

    if ($status === null) {
        $status = get_system_status_checks();
    }

    $score = isset($status['score']) ? (int) $status['score'] : 0;
    $checks = (isset($status['checks']) && is_array($status['checks'])) ? $status['checks'] : array();

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/maintenance_tools.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/server_rules_ask.php');

    // The Mailboxes card is gated by the Workspace settings right, not by a
    // role, so the reader's answer is passed to the chips.
    $mailboxes_open = pg_system_status_mailboxes_open($user);

    if ($tools === null) {
        $tools = pg_maintenance_tools_list(pg_maintenance_tools_facts($status), (int) $user['role'], null, $mailboxes_open);
    }

    // A check the Maintenance scan settles leads to its Problems row, for
    // whoever may open the section: its gate is the manager's (role 2 and
    // above), as settings_pane.php asks.
    $checks = pg_dashboard_v2_status_scan_links($checks, ((int) $user['role'] <= 2) ? pg_settings_link('maintenance_scan', 'pgset-scan') : '');

    $changelog = pg_changelog_dialog();

    // The button opens the Release Notes dialog, so it is named for what the
    // dialog lists, the changes, not for the card's own details.
    $details = ($changelog['dialog'] !== '')
        ? '<button type="button" class="pg-dash-status-details" data-bs-toggle="dialog" data-bs-target="#changelog_modal" title="' . h(lang('Release Notes')) . '">' . h(lang('Changes')) . '</button>'
        : '';

    // The maintenance tools' home. A real address: the Site Settings dialog
    // takes the link over and opens at the row; without the dialog it is the
    // settings screen. Left out for a person the row has no line for.
    if (pg_maintenance_tools_row_lines($tools)) {
        $details = '<a class="pg-dash-status-details" href="' . h(pg_settings_link('maintenance_scan', 'pgset-tools')) . '">' . h(lang('Tools')) . '</a>' . $details;
    }

    return '
        <section class="card pg-dash-card pg-dash-status" id="pg_dash_status"' . ($off ? ' data-off="1" hidden' : '') . ' aria-labelledby="pg_dash_status_title">
            <div class="pg-dash-status-head">
                <h2 class="pg-dash-status-title" id="pg_dash_status_title"><span class="pg-dash-status-icon" aria-hidden="true"><i class="bi bi-activity"></i></span>' . h(lang('System Status')) . '</h2>
                ' . (($details !== '') ? '<span class="pg-dash-status-links">' . $details . '</span>' : '') . '
            </div>
            ' . pg_health_gauge($score, 'dash', pg_system_status_security_problem($checks)) . pg_health_gauge_flow_script() . '
            <div class="pg-checks pg-dash-status-checks">' . pg_dashboard_v2_status_chips($checks, $user['role'], pg_maintenance_tools_fixes($tools), $mailboxes_open) . '
            </div>
            <script>
                pgUI.ready(function () {
                    pgUI.popover.get(document.getElementById("pg_dash_status"), {
                        selector: ".status-popover",
                        trigger: "hover focus"
                    });
                });
            </script>' . ($off ? '' : pg_server_rules_ask_script($user['role'])) . '
        </section>' . $changelog['dialog'];
}

/**
 * The System Status card when its checks are not cached: the card's frame
 * with its heading and a skeleton, filled after the page by api.php's
 * dashboard_status, which builds the checks and answers
 * pg_dashboard_v2_status()'s markup. Building them runs the file integrity
 * check, the write permission walk and the CA store probe, seconds on a slow
 * disk or network, and the first paint no longer waits for them. The card
 * keeps the id, head and hidden state the edit script reads
 * (pg_dash_edit.js drawStatus()); the answer takes them over. A failed
 * request leaves a line with Try again.
 *
 * @param array $user the row validate_user() returned
 * @param bool  $off  the card is switched off in the top section
 * @return string HTML; '' for a role the card is not drawn for
 */
function pg_dashboard_v2_status_later($user, $off = false)
{
    if (!isset($user['role']) || ($user['role'] >= 3)) {
        return '';
    }

    $strings = array(
        'error' => lang('This card could not be loaded.'),
        'retry' => lang('Try again'),
    );

    return '
        <section class="card pg-dash-card pg-dash-status" id="pg_dash_status"' . ($off ? ' data-off="1" hidden' : '') . ' aria-labelledby="pg_dash_status_title" aria-busy="true" data-pg-later="1">
            <div class="pg-dash-status-head">
                <h2 class="pg-dash-status-title" id="pg_dash_status_title"><span class="pg-dash-status-icon" aria-hidden="true"><i class="bi bi-activity"></i></span>' . h(lang('System Status')) . '</h2>
            </div>
            <div class="pg-dash-skeleton pg-dash-status-later" aria-hidden="true"><span class="pg-dash-skeleton-line"></span><span class="pg-dash-skeleton-line"></span><span class="pg-dash-skeleton-line"></span></div>
            <script>
                pgUI.ready(function () {
                    var strings = ' . pg_dashboard_v2_json($strings) . ';

                    function load() {
                        var card = document.getElementById("pg_dash_status");

                        if (!card || !card.hasAttribute("data-pg-later")) {
                            return;
                        }

                        $.ajax({
                            contentType: "application/json",
                            url: "api.php",
                            type: "POST",
                            dataType: "json",
                            data: JSON.stringify({action: "dashboard_status"})
                        }).done(function (answer) {
                            if (!answer || (answer.status !== "success") || (typeof answer.html !== "string")) {
                                failed();
                                return;
                            }

                            var now = document.getElementById("pg_dash_status");
                            var off = now.hasAttribute("data-off");
                            var hidden = now.hidden;
                            var $html = $($.parseHTML(answer.html, document, true));
                            $(now).replaceWith($html);

                            var card = document.getElementById("pg_dash_status");

                            if (card) {
                                card.toggleAttribute("data-off", off);
                                card.hidden = hidden;
                            }
                        }).fail(failed);
                    }

                    function failed() {
                        var card = document.getElementById("pg_dash_status");
                        var box = card ? card.querySelector(".pg-dash-status-later") : null;

                        if (!box) {
                            return;
                        }

                        card.removeAttribute("aria-busy");
                        box.className = "pg-dash-card-error pg-dash-status-later";
                        box.removeAttribute("aria-hidden");
                        box.textContent = "";

                        var line = document.createElement("p");
                        line.textContent = strings.error;
                        box.appendChild(line);

                        var retry = document.createElement("button");
                        retry.type = "button";
                        retry.className = "pg-button pg-button-quiet pg-button-sm";
                        retry.textContent = strings.retry;
                        retry.addEventListener("click", function () {
                            card.setAttribute("aria-busy", "true");
                            box.className = "pg-dash-skeleton pg-dash-status-later";
                            box.setAttribute("aria-hidden", "true");
                            box.textContent = "";
                            load();
                        });
                        box.appendChild(retry);
                    }

                    load();
                });
            </script>
        </section>';
}

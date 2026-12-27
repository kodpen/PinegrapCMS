<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Accessibility report: the WCAG 2.2 checklist of the published pages and
 * what the nightly accessibility pass (seo_a11y_job.php, includes/fn/a11y.php)
 * found on each, with the checklist as a PDF to download. Reached from the
 * Pages list beside the SEO buttons; managers and up, as the SEO tools.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
$user = validate_user();
validate_area_access($user, 'manager');

require_once(dirname(__FILE__) . '/seo.php');
require_once(dirname(__FILE__) . '/seo_structure.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/a11y.php');

include_once('liveform.class.php');
$liveform = new liveform('view_accessibility');

$ready = pg_seo_structure_schema_ready() && class_exists('DOMDocument');

// ---- Check now -------------------------------------------------------------

// Check Pages Now posts to audit_run.php: the same pass as the nightly job
// with a short budget, rendered as a visitor who is not signed in, as the job
// renders. It carries on where the job stopped and returns here.

// The Findings table's filter: a check's code or a criterion's number. An
// unknown value shows every finding.
$filter_codes = pg_a11y_filter_codes($_GET['code'] ?? '', pg_a11y_rules());
$code = $filter_codes ? $_GET['code'] : '';
// The end of the last full pass: the job's completion marker, which a tick
// that stopped with pages left does not move.
$runs = pg_cron_health_last_runs();
$last_run = isset($runs['seo_a11y_job']) ? (int) $runs['seo_a11y_job'] : 0;

// ---- PDF -------------------------------------------------------------------

if ($ready && isset($_GET['pdf'])) {
    // The pages the last full pass rendered, not the whole scope.
    $pass = pg_a11y_pass_record(pg_config_text('a11y_last_pass'), count(pg_a11y_covered_page_ids()));
    $pdf = pg_privacy_export_pdf(pg_a11y_report_html(pg_a11y_report_summary(), pg_a11y_report_rows('', 2000), $pass['pages'], $last_run, HOSTNAME_SETTING, $pass['checked'], pg_a11y_report_count('')));

    if ($pdf === false) {
        $liveform->add_notice(lang('The PDF library is not installed.'));
        go(PATH . SOFTWARE_DIRECTORY . '/view_accessibility.php');
    }

    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="accessibility-report-' . date('Y-m-d') . '.pdf"');
    header('Content-Length: ' . strlen($pdf));
    echo $pdf;
    exit();
}

// ---- Statement -------------------------------------------------------------

// The accessibility statement as a printable page, for a site without a page
// carrying the Accessibility Statement widget (includes/fn/widgets_accessibility.php).
if ($ready && isset($_GET['statement'])) {
    pg_widget_load('accessibility');
    header('Content-Type: text/html; charset=utf-8');
    echo pg_a11y_statement_html(pg_a11y_statement_parts(pg_a11y_statement_settings(), pg_a11y_statement_data(), pg_a11y_rules(), HOSTNAME_SETTING));
    exit();
}

$shell = array(
    'title'               => lang('Accessibility report'),
    'extra classes'       => 'page pg-measure-list',
    'icon'                => 'page',
    'heading'             => lang('Accessibility report'),
    'heading_description' => lang('What the nightly accessibility check found on the published pages, against WCAG 2.2 Level A and the contrast and target size of Level AA. Only what the markup shows can be checked automatically; a person must review the rest.'),
    'breadcrumb'          => array(
        array('label' => lang('Pages'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_pages.php'),
        array('label' => lang('Accessibility report')),
    ),
);

if (!$ready) {
    echo pg_page_shell($shell) . '
<main id="content" class="container-fluid">
    <div class="alert theme-warning my-7">
        <i class="bi bi-exclamation-triangle me-3" aria-hidden="true"></i>' . h(lang('The accessibility check needs the software upgrade and the PHP DOM extension.')) . '
    </div>
</main>' . output_footer();

    $liveform->remove_form();
    exit();
}

// ---- Checklist -------------------------------------------------------------

$summary = pg_a11y_report_summary();
$criteria = pg_a11y_criteria();
// Criterion number order, as the PDF lists them.
$rules = pg_a11y_rules_by_criterion(pg_a11y_rules());
$output_checklist = '';
// The links end at the Findings heading: the browser scrolls to it and
// focuses it, with or without a script.
$findings_anchor = '#a11y-findings';

foreach ($rules as $rule_code => $rule) {
    $found = isset($summary[$rule_code]) ? $summary[$rule_code] : null;
    $state = pg_a11y_result_state($found, $last_run);

    if ($state === 'found') {
        $result = '<a class="pg-link-danger" href="view_accessibility.php?code=' . h($rule_code) . $findings_anchor . '">' . h(lang(array('string' => '{var:1} page(s), {var:2} time(s)', 'vars' => array($found['pages'], $found['occurrences'])))) . '</a>';
    } elseif ($state === 'ok') {
        $result = '<span class="fg-success"><i class="bi bi-check-lg me-1" aria-hidden="true"></i>' . h(lang('No problem found')) . '</span>';
    } else {
        $result = '<span class="fg-secondary">' . h(lang('Not checked yet')) . '</span>';
    }

    $output_criterion = h($rule['criterion']);

    // A link when any check of the criterion found something.
    if (array_intersect_key($summary, array_flip(pg_a11y_filter_codes($rule['criterion'], $rules)))) {
        $output_criterion = '<a href="view_accessibility.php?code=' . h(rawurlencode($rule['criterion'])) . $findings_anchor . '" title="' . h(lang('Show the findings of this criterion')) . '">' . $output_criterion . '</a>';
    }

    $output_checklist .=
        '<tr>
            <td class="align-middle text-nowrap">' . $output_criterion . ' <span class="fg-secondary">' . h(isset($criteria[$rule['criterion']]) ? $criteria[$rule['criterion']] : '') . '</span></td>
            <td class="align-middle">' . h($rule['level']) . '</td>
            <td class="align-middle">' . h(pg_a11y_issue_label($rule_code)) . '</td>
            <td class="align-middle">' . $result . '</td>
        </tr>';
}

// ---- Findings --------------------------------------------------------------

$row_limit = 1000;
$output_rows = '';
$severity_badges = array(
    'error'   => array('theme-danger', lang('Error')),
    'warning' => array('theme-warning', lang('Warning')),
    'notice'  => array('bg-1 fg-body border', lang('Notice')),
);

$report_rows = pg_a11y_report_rows($code, $row_limit);
$output_rows_cut = (count($report_rows) >= $row_limit) ? pg_a11y_rows_cut_note(count($report_rows), pg_a11y_report_count($code)) : '';

foreach ($report_rows as $row) {
    $badge = isset($severity_badges[$row['severity']]) ? $severity_badges[$row['severity']] : $severity_badges['notice'];
    $note = pg_a11y_measured_note($row['source']);

    $output_rows .=
        '<tr>
            <td class="align-middle"><a href="' . OUTPUT_PATH . h(encode_url_path($row['page_name'])) . '" target="_blank" rel="noopener">' . h($row['page_name']) . '</a></td>
            <td class="align-middle"><span class="badge rounded-pill ' . $badge[0] . ' me-1">' . h($badge[1]) . '</span>' . h(pg_a11y_issue_label($row['code']))
                . (($note !== '') ? '<div class="small fg-secondary">' . h($note) . '</div>' : '') . '</td>
            <td class="align-middle">' . (int) $row['occurrences'] . '</td>
            <td class="align-middle small font-monospace text-break">' . h($row['detail']) . '</td>
        </tr>';
}

// A criterion with one check has no option of its own: the check is selected.
$code_options = pg_a11y_filter_options($rules);
$code_selected = isset($code_options[$code]) ? $code : $filter_codes[0];

$output_filter = '';

if ($code !== '') {
    $totals = pg_a11y_report_totals($code);
    $output_filter = '<p class="card-body pt-3 pb-5 mb-0">'
        . h(lang(array('string' => 'Shown: {var:1}', 'vars' => array(pg_a11y_filter_label($code, $rules)))))
        . ' <span class="fg-secondary">' . h(lang(array('string' => '{var:1} page(s), {var:2} time(s)', 'vars' => array($totals['pages'], $totals['occurrences'])))) . '</span>'
        . ' <a class="ms-3" href="view_accessibility.php' . $findings_anchor . '">' . h(lang('Show all findings')) . '</a></p>';
}

// HTML: the relative time is a <time> element; the texts are escaped here.
$output_status = $last_run
    ? lang(array('string' => 'Last full check: {var:1}.', 'vars' => array(get_relative_time(array('timestamp' => $last_run)))))
    : h(lang('No full check has finished yet.'));

if (!pg_cron_job_is_enabled('seo_a11y_job')) {
    $output_status .= ' ' . h(lang('The nightly check is off: in Site Settings › Updates and maintenance › Scheduled jobs, with Run the jobs with the general job on, switch on "Accessibility report", or check the pages now.'));
}

echo pg_page_shell($shell) . '
<main id="content" class="container-fluid">
    <div class="row">
        <div class="col-12">
            ' . $liveform->output_errors() . '
            ' . $liveform->output_notices() . '
            ' . pg_screen_toolbar(array(
                'secondary' => array(
                    '<form method="post" action="audit_run.php" class="d-inline">
                        ' . get_token_field() . '
                        <input type="hidden" name="pass" value="a11y">
                        <button type="submit" name="submit_check" value="1" class="pg-button pg-button-ghost"><i class="bi bi-arrow-repeat" aria-hidden="true"></i>' . h(lang('Check Pages Now')) . '</button>
                    </form>',
                    '<a class="pg-button pg-button-ghost" href="view_accessibility.php?pdf=1"><i class="bi bi-file-earmark-pdf" aria-hidden="true"></i>' . h(lang('Download PDF')) . '</a>',
                    '<a class="pg-button pg-button-ghost" href="' . h(pg_settings_link('privacy', 'pgset-a11y-statement')) . '"><i class="bi bi-universal-access" aria-hidden="true"></i>' . h(lang('Create the statement page')) . '</a>',
                    '<a class="pg-button pg-button-ghost" href="view_accessibility.php?statement=1" target="_blank" rel="noopener"><i class="bi bi-printer" aria-hidden="true"></i>' . h(lang('Print the statement')) . '</a>',
                ),
                'search'    => pg_filter_select('code', $code_options, $code_selected, array('label' => lang('Automatic check'), 'icon' => 'funnel', 'action' => 'view_accessibility.php')),
            ), array('class' => 'my-3')) . '
            <p class="small fg-secondary mb-0">' . $output_status . '</p>
            <div class="card my-7">
                <h2 class="card-header bg-reset border-0 pg-title-section">' . h(lang('Checklist')) . '</h2>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-sm mb-0 pg-card-table">
                            <thead><tr><th>' . h(lang('Criterion')) . '</th><th>' . h(lang('Level')) . '</th><th>' . h(lang('Automatic check')) . '</th><th>' . h(lang('Result')) . '</th></tr></thead>
                            <tbody>' . $output_checklist . '</tbody>
                        </table>
                    </div>
                </div>
            </div>
            <div class="card my-7">
                <h2 class="card-header bg-reset border-0 pg-title-section" id="a11y-findings" tabindex="-1">' . h(lang('Findings')) . '</h2>
                <div class="card-body p-0">
                    ' . $output_filter . '
                    ' . (($output_rows === '')
                        ? '<p class="fg-secondary m-7">' . h($last_run ? lang('Nothing was found.') : lang('Not checked yet')) . '</p>'
                        : '<div class="table-responsive">
                            <table class="table table-sm table-hover mb-0 pg-card-table">
                                <thead><tr><th>' . h(lang('Page')) . '</th><th>' . h(lang('Problem')) . '</th><th>' . h(lang('Times')) . '</th><th>' . h(lang('Example')) . '</th></tr></thead>
                                <tbody>' . $output_rows . '</tbody>
                            </table>
                        </div>'
                        . (($output_rows_cut !== '') ? '<p class="small fg-secondary m-7">' . h($output_rows_cut) . '</p>' : '')) . '
                </div>
            </div>
        </div>
    </div>
</main>
' . output_footer();

$liveform->remove_form();

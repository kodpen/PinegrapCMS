<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Site Settings - the Visitors and privacy cards: visitor tracking, how long
 * the site keeps data, cookie consent, the location database, the checkout's
 * legal documents, the KVKK notice, the accessibility statement and the way to the Privacy centre.
 *
 * Each part is one folded row (includes/settings/fold.php) holding its card;
 * the rows' order, names and lines are includes/fn/privacy_settings_fold.php.
 * A switch's fields sit under it, drawn whatever its state. Fills
 * $pg_settings_cards with the one list of rows. Which cards belong here is
 * said once, in includes/settings/registry.php; this file holds them, and
 * privacy.save.php writes what they edit. The variables they read are
 * prepared by includes/settings/prep.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_SETTINGS_ENTRY')) {
    exit;
}

// ── Visitor Tracking ──
// The Google tag and the Google Analytics figures are set on Google
// Analytics' page of Connections; this card shows the connection and leads
// there.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/google_analytics.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/connections_screen.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_settings_fold.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_retention_overview.php');
require_once(PG_FUNCTIONS_DIR . '/includes/settings/fold.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/picker.php');

// Each part's card and its line of state, by row key; drawn as rows at the
// end in pg_privacy_fold_order().
$privacy_parts = array();

$google_analytics_connected = ($google_analytics == 1) && (pg_ga_tag_id($google_analytics_web_property_id) !== '');
$google_analytics_figures_on = pg_ga_linked();

// One line of two parts, the same as Connections' Google Analytics row: the
// tag and the account that reads the GA4 figures.
$google_analytics_state = pg_ga_two_part_state($google_analytics_connected, pg_ga_figures_state());

$google_analytics_line = $google_analytics_connected
    ? lang(array('string' => 'The Google tag {var:1} counts visits on the site\'s pages. Its ID, the analytics address and the dashboard figures are kept on Google Analytics\' page of Connections.', 'vars' => pg_ga_tag_id($google_analytics_web_property_id)))
    : lang('With a Google tag ID, Google Analytics counts visits on the site\'s pages and its figures can be shown on the dashboard. Both are set on Google Analytics\' page of Connections.');

if ($google_analytics_figures_on) {
    $google_analytics_line .= ' ' . lang('The dashboard shows its figures.');
}

$privacy_parts['analytics'] = array('html' => '
                        <div id="pgset-analytics" class="pg-set-card">
                            <div class="card">
                                <div class="card-header bg-reset border-0 pg-title-section">
                                    ' . lang('Visitor tracking') . '
                                </div>
                                <div class="card-body">
                                   <div class="row gy-5">
                                        <div class="col-12">
                                            <div class="d-flex align-items-center gap-3">
                                                <input type="checkbox" class="pg-switch" value="1"' . $visitor_tracking_checked . ' id="visitor_tracking" name="visitor_tracking" aria-describedby="visitor_tracking_help"/>
                                                <label class="pg-text-2" for="visitor_tracking">' . h(lang('Record visits')) . '</label>
                                            </div>
                                            <p class="pg-field-help pg-text-meta fg-secondary mb-0" id="visitor_tracking_help">' . h(lang('Where visitors come from and which pages they open, for the visitor reports.')) . '</p>
                                        </div>
                                        <div class="pg-f-xs">
                                            <label for="tracking_code_duration" class="form-label">' . lang('Remember a tracking code for') . '<span class="pg-required-marker fg-danger ms-1" aria-hidden="true">*</span></label>
                                            <label class="form-control form-adorn form-adorn-end">
                                                <span class="form-adorn-text" aria-hidden="true">' . lang('day(s)') . '</span>
                                                <input type="text" required name="tracking_code_duration" id="tracking_code_duration" class="form-ghost text-end" value="' . h($tracking_code_duration) . '" size="7" maxlength="3" inputmode="numeric" data-inputmask-alias="integer" data-inputmask-placeholder="1" aria-describedby="tracking_code_duration_help" />
                                            </label>
                                        </div>
                                        <div class="col-12">
                                            <div class="form-text mt-0" id="tracking_code_duration_help">' . h(lang('A link\'s tracking code is kept in a cookie this many days, so a later order still counts for it.')) . '</div>
                                        </div>
                                        <div class="pg-f-md">
                                            <label for="pay_per_click_flag" class="form-label">' . lang('Paid tracking code mark') . '</label>
                                            <input type="text" name="pay_per_click_flag" id="pay_per_click_flag" class="form-control" value="' . h($pay_per_click_flag) . '" aria-describedby="pay_per_click_flag_help" />
                                            <div class="form-text" id="pay_per_click_flag_help">' . h(lang('A tracking code holding this text counts as paid advertising.')) . '</div>
                                        </div>
                                        <div id="pgsub-google-analytics" class="col-12">
                                            <div class="pg-card-inner connections-list">
                                                <div class="pg-card-inner-row connections-row">
                                                    <span class="pg-icon-tile pg-icon-tile-lg pg-tone-blue" aria-hidden="true"><i class="bi bi-google"></i></span>
                                                    <span class="connections-row-main"><span class="connections-row-name">Google Analytics</span><span class="pg-text-meta d-block">' . h($google_analytics_line) . '</span></span>
                                                    <span class="connections-row-side flex-wrap"><span class="pg-pill pg-tone-' . h($google_analytics_state['tone']) . '">' . h($google_analytics_state['text']) . '</span><a class="pg-button pg-button-quiet pg-button-sm" href="' . h(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/' . pg_connections_lead_url('google_analytics', 'privacy', 'pgset-analytics')) . '">' . h(($google_analytics_state['state'] !== 'not_connected') ? lang('Manage in Connections') : lang('Connect in Connections')) . '</a></span>
                                                </div>
                                            </div>
                                        </div>
                                   </div>
                                </div>
                            </div>
                        </div>') + pg_privacy_fold_tracking($visitor_tracking_checked !== '', $google_analytics_state, $google_analytics_connected && pg_ga_cookieless_active());

// ── How long we keep data ──
// The visitor records' periods and their daily summary, the Recycle Bin's
// days (an administrator's field, words for anyone else), then one value row
// a period set elsewhere (pg_privacy_retention_overview()): its value today
// and Change leading to where it is set. A fixed period has no Change, nor
// has a place the reader may not open.
$recycle_days_field = $recycle_days_available && isset($user['role']) && ((int) $user['role'] === 0);
require_once(PG_FUNCTIONS_DIR . '/includes/fn/whatsapp_webhook.php');
$retention_overview = pg_privacy_retention_overview(array(
    'audit_years'   => $audit_retention_ready ? $audit_retention_years : null,
    'consent_years' => pg_privacy_retention_limits()['consent_years'],
    'waf_days'      => $waf_log_retention_days,
    'waf_rows'      => $waf_log_max_rows,
    'api_days'      => $api_log_retention_days,
    'booking_days'  => pg_booking_ready() ? pg_booking_retention_limits()['days'] : null,
    'whatsapp_years' => pg_schema_has('whatsapp_inbox') ? (int) round(PG_WHATSAPP_INBOX_KEEP / 31536000) : null,
    'memory_days'   => pg_schema_has('ws_channel_memory', 'user_id') ? PG_PRIVACY_MEMORY_DAYS : null,
    'rules'         => pg_privacy_rules(),
    'present'       => pg_privacy_rules_present(),
    'journey_months' => pg_privacy_overview_journey_months(($visitor_tracking_checked !== '') && $cookie_consent),
    'queue_days'    => pg_privacy_overview_queue_days(),
    'bin_days'      => ($recycle_days_available && !$recycle_days_field) ? pg_recycle_days_applied($recycle_days) : null,
));
$retention_screens = isset($user['role']) && ((int) $user['role'] <= 2);
$retention_rows = '';

foreach ($retention_overview as $retention_row) {
    $retention_change = '';

    if ($retention_row['url'] !== '') {
        $retention_change = $retention_screens ? OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/' . $retention_row['url'] : '';
    } elseif (($retention_row['category'] !== '') && pg_settings_may_open($retention_row['category'], $user)) {
        $retention_change = pg_settings_link($retention_row['category'], $retention_row['card']);
    }

    $retention_rows .= '<div class="pg-value-row">'
        . '<span class="pg-icon-tile ' . h($retention_row['tone']) . '" aria-hidden="true"><i class="bi ' . h($retention_row['icon']) . '"></i></span>'
        . '<span class="pg-value-row-text"><span class="pg-value-row-name">' . h($retention_row['name']) . '</span><span class="pg-value-row-line">' . h($retention_row['line']) . '</span></span>'
        . (($retention_change !== '') ? '<a class="pg-button pg-button-quiet pg-button-sm" href="' . h($retention_change) . '" aria-label="' . h(lang('Change') . ': ' . $retention_row['name']) . '">' . h(lang('Change')) . '</a>' : '')
        . (($retention_row['goto'] !== '') ? '<button type="button" class="pg-button pg-button-quiet pg-button-sm" data-pg-set-goto="' . h($retention_row['goto']) . '" aria-label="' . h(lang('Change') . ': ' . $retention_row['name']) . '">' . h(lang('Change')) . '</button>' : '')
        . '</div>';
}

$privacy_parts['retention'] = array('html' => '
                        <div id="pgset-retention" class="pg-set-card">
                            <div class="card">
                                <div class="card-header bg-reset border-0 pg-title-section">
                                    ' . lang('How long we keep data') . '
                                </div>
                                <div class="card-body">
                                   <div class="row gy-5">' . ($visitor_retention_available ? '
                                        <div class="pg-f-xs">
                                            <label for="visitor_retention_days" class="form-label">' . lang('Keep visitor records for') . '</label>
                                            <label class="form-control form-adorn form-adorn-end">
                                                <span class="form-adorn-text" aria-hidden="true">' . lang('day(s)') . '</span>
                                                <input type="text" name="visitor_retention_days" id="visitor_retention_days" class="form-ghost text-end" value="' . h($visitor_retention_days) . '" size="5" maxlength="4" inputmode="numeric" />
                                            </label>
                                        </div>
                                        <div class="col-12">
                                            <div class="form-text">' . h(lang(array('string' => 'Older visitor records are removed a little at a time by the general job, so the table stays small. 0 keeps every record; otherwise at least {var:1} and at most {var:2} days.', 'vars' => array(PG_VISITOR_RETENTION_MIN_DAYS, PG_VISITOR_RETENTION_MAX_DAYS)))) . '</div>
                                        </div>
                                        ' . ($visitor_ip_available ? '<div class="pg-f-xs">
                                            <label for="visitor_ip_days" class="form-label">' . lang('Remove IP addresses after') . '</label>
                                            <label class="form-control form-adorn form-adorn-end">
                                                <span class="form-adorn-text" aria-hidden="true">' . lang('day(s)') . '</span>
                                                <input type="text" name="visitor_ip_days" id="visitor_ip_days" class="form-ghost text-end" value="' . h($visitor_ip_days) . '" size="5" maxlength="4" inputmode="numeric" />
                                            </label>
                                        </div>
                                        <div class="col-12">
                                            <div class="form-text">' . h(lang(array('string' => 'The IP address of a visit is taken out of its record after this many days; the record, its source and its figures stay. 0 keeps it as long as the record; otherwise at least {var:1} and at most {var:2} days.', 'vars' => array(PG_VISITOR_IP_MIN_DAYS, PG_VISITOR_IP_MAX_DAYS)))) . '</div>
                                        </div>
                                        ' : '') . '<div class="col-12">
                                            <div class="d-flex align-items-center gap-3">
                                                <input type="checkbox" class="pg-switch" value="1"' . ($visitor_summary ? ' checked="checked"' : '') . ' id="visitor_summary" name="visitor_summary" aria-describedby="visitor_summary_help"/>
                                                <label class="pg-text-2" for="visitor_summary">' . lang('Keep a daily summary of every day') . '</label>
                                            </div>
                                            <div class="form-text" id="visitor_summary_help">' . lang('Every day through yesterday is added up by source, landing page, campaign, place and device, whatever the period above, so the visitor overview reads it quickly and the visitor report and the API still count a day once its records are removed. Turned off, removed days are gone from the visitor report; the dashboard charts keep them either way.') . '</div>
                                            <div class="form-text"><a href="database_engine.php#visitor-records">' . lang('The size of the table, and a cleanup you can start yourself, are on the Database Engine screen.') . '</a></div>
                                        </div>' : '') . ($recycle_days_field ? '
                                        <div class="pg-f-xs">
                                            <label for="recycle_retention_days" class="form-label">' . lang('Keep the Recycle Bin for') . '</label>
                                            <label class="form-control form-adorn form-adorn-end">
                                                <span class="form-adorn-text" aria-hidden="true">' . lang('day(s)') . '</span>
                                                <input type="text" name="recycle_retention_days" id="recycle_retention_days" class="form-ghost text-end" value="' . h(pg_recycle_days_applied($recycle_days)) . '" size="5" maxlength="4" inputmode="numeric" aria-describedby="recycle_retention_days_help" />
                                            </label>
                                        </div>
                                        <div class="col-12">
                                            <div class="form-text mt-0" id="recycle_retention_days_help">' . h(lang(array('string' => 'This many days after they were deleted, these leave the bin for good: folders, pages, files, page styles, short links, products and product groups, Data tables and their rows, and tasks (a page with submitted forms and a task with time on an invoice stay). At least {var:1} and at most {var:2} days. A shorter period deletes nothing when you save it; it holds from the next cleanup.', 'vars' => array(PG_RECYCLE_DAYS_MIN, PG_RECYCLE_DAYS_MAX)))) . '</div>
                                        </div>' : '') . '
                                        <div class="col-12">
                                            <div class="pg-card-inner">' . $retention_rows . '</div>
                                            <div class="pg-field-help">' . h(lang(array('string' => 'Erasures and retention rule runs are destruction records: their lines stay at least {var:1} years, whatever is set here.', 'vars' => array(pg_privacy_retention_limits()['record_years'])))) . '</div>
                                        </div>
                                   </div>
                                </div>
                            </div>
                        </div>') + pg_privacy_fold_retention($visitor_retention_available ? $visitor_retention_days : null, $visitor_ip_available ? $visitor_ip_days : null);

// ── Cookie Consent ──
// The notice itself is drawn by pg_consent_markup() (includes/fn/consent.php).
$privacy_parts['cookies'] = array('html' => '
                        <div id="pgset-cookies" class="pg-set-card">
                            <div class="card">
                                <div class="card-header bg-reset border-0 pg-title-section">
                                    ' . lang('Cookie consent') . '
                                </div>
                                <div class="card-body">
                                   <div class="row gy-5">
                                        <div class="col-12">
                                            <div class="d-flex align-items-center gap-3">
                                                <input type="checkbox" class="pg-switch" value="1"' . ($cookie_consent ? ' checked="checked"' : '') . ' id="cookie_consent" name="cookie_consent" aria-describedby="cookie_consent_help"/>
                                                <label class="pg-text-2" for="cookie_consent">' . lang('Ask visitors for cookie consent') . '</label>
                                            </div>
                                            ' . pg_privacy_cookie_switch_hidden_note() . '
                                            <div class="form-text" id="cookie_consent_help">' . pg_privacy_cookie_consent_help(pg_ga_cookieless_active(), OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/' . pg_connections_lead_url('google_analytics', 'privacy', 'pgset-cookies')) . '</div>
                                        </div>
                                        <div class="col-12">
                                            <div class="d-flex align-items-center gap-3">
                                                <input type="checkbox" class="pg-switch" value="1"' . ($cookie_consent_players ? ' checked="checked"' : '') . ' id="cookie_consent_players" name="cookie_consent_players" aria-describedby="cookie_consent_players_help"/>
                                                <label class="pg-text-2" for="cookie_consent_players">' . lang('Hold video players until consent') . '</label>
                                            </div>
                                            <div class="form-text" id="cookie_consent_players_help">' . pg_privacy_cookie_players_help((bool) $cookie_consent, $cookie_consent_players) . '</div>
                                        </div>
                                        <div class="pg-f-lg">
                                            <label for="cookie_consent_policy_url" class="form-label">' . lang('Cookie Policy Address') . '</label>
                                            <input type="text" inputmode="url" spellcheck="false" autocapitalize="off" name="cookie_consent_policy_url" id="cookie_consent_policy_url" class="form-control" maxlength="500" value="' . h($cookie_consent_policy_url) . '" placeholder="/cookie-policy"/>
                                            <div class="form-text">' . lang('A page that explains the cookies in detail, shown as a link in the notice. Start it with / or https://; leave it empty for no link.') . '</div>
                                        </div>
                                        <div class="col-12">
                                            <div class="form-text">' . lang(array('string' => 'After a choice the notice folds into a cookie button in the bottom-left corner, so the visitor can change it later. Put a link to {var:1} on the site (in the footer, for example) and the link reopens the notice; the button is then hidden.', 'vars' => '<code>#cookie-settings</code>')) . '</div>
                                        </div>
                                        <div class="col-12">
                                            <details>
                                                <summary class="form-text">' . h(lang('Your own scripts')) . '</summary>
                                                <div class="form-text mb-3">' . lang(array('string' => 'To hold a script of your own until the visitor agrees, write its tag as {var:1} (or {var:2}). The notice lists it under that category with the name you give it.', 'vars' => array('<code>' . h('<script type="text/plain" data-pg-consent="analytics" data-pg-consent-name="Hotjar">') . '</code>', '<code>data-pg-consent="marketing"</code>'))) . '</div>
                                                <div class="form-text mb-3">' . lang(array('string' => 'To hold a player of another service the same way, add {var:1} to its iframe tag. Its place on the page stays empty until the visitor agrees.', 'vars' => '<code>' . h('data-pg-consent="marketing" data-pg-consent-name="Spotify"') . '</code>')) . '</div>
                                                <div class="form-text">' . lang(array('string' => 'Google tags you add yourself (Tag Manager, Google Ads) are told the answer through Google Consent Mode v2: they set no cookies until the visitor allows statistics or marketing. Such a tag can stay as it is; for the notice to ask about its category, add an empty held tag such as {var:1}.', 'vars' => '<code>' . h('<script type="text/plain" data-pg-consent="marketing" data-pg-consent-name="Google Ads"></script>') . '</code>')) . '</div>
                                            </details>
                                        </div>
                                   </div>
                                </div>
                            </div>
                        </div>') + pg_privacy_fold_cookies((bool) $cookie_consent);

// ── Interest score ──
// The visitor journey's scores (includes/fn/lead_score.php): from which
// score a contact is hot, the points each act gives, the pages that count
// as pricing and contact, and under Advanced the half-life and the keep
// period. Drawn once the journey's tables exist; privacy.save.php writes
// them to config_text 'lead_score' only when this card was posted.
if (pg_schema_has('contact_scores', 'interest') && pg_schema_has('config_text')) {
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/lead_score.php');

    $lead_settings = pg_lead_score_settings(pg_config_text('lead_score'));
    $lead_defaults = pg_lead_score_settings(array());
    $lead_pages = (array) db_items("SELECT page_id, page_name FROM page ORDER BY page_name");

    // A number field with its unit after it; data-pg-default is the value
    // Back to the defaults puts back. The required star is printed on the
    // field's label: without one the panel's script adds it inside the
    // field's line, after the unit.
    $lead_star = '<span class="pg-required-marker fg-danger ms-1" aria-hidden="true">*</span>';
    $lead_number = function ($name, $value, $default, $unit, $max_length) {
        return '<label class="form-control form-adorn form-adorn-end">
                    <span class="form-adorn-text" aria-hidden="true">' . h($unit) . '</span>
                    <input type="text" required name="' . $name . '" id="' . $name . '" class="form-ghost text-end" value="' . (int) $value . '" data-pg-default="' . (int) $default . '" size="5" maxlength="' . (int) $max_length . '" inputmode="numeric"/>
                </label>';
    };

    $lead_page_select = function ($name, array $chosen, $label) use ($lead_pages) {
        $options = '';

        foreach ($lead_pages as $lead_page) {
            $options .= '<option value="' . (int) $lead_page['page_id'] . '"' . (in_array((int) $lead_page['page_id'], $chosen, true) ? ' selected="selected"' : '') . '>' . h(pg_row_own_name($lead_page['page_name'], $lead_page['page_id'])) . '</option>';
        }

        return '<select multiple data-pg-combobox data-pg-default="" name="' . $name . '[]" id="' . $name . '" class="form-control" data-placeholder="' . h($label) . '">' . $options . '</select>';
    };

    $lead_act_rows = '';

    foreach ($lead_settings['weights'] as $lead_kind => $lead_points) {
        $lead_act_rows .= '
                                                <div class="pg-card-inner-row">
                                                    <label class="flex-grow-1" for="lead_score_weight_' . $lead_kind . '">' . h(pg_lead_score_reason_text($lead_kind)) . $lead_star . '</label>
                                                    <span class="pg-f-xs">' . $lead_number('lead_score_weight_' . $lead_kind, $lead_points, $lead_defaults['weights'][$lead_kind], lang('points'), 3) . '</span>
                                                </div>';
    }

    $privacy_parts['interest-score'] = array('html' => '
                        <div id="pgset-interest-score" class="pg-set-card" data-pg-lead-score>
                            <input type="hidden" name="lead_score_card" value="1"/>
                            <div class="card">
                                <div class="card-header bg-reset border-0 pg-title-section">
                                    ' . h(lang('Interest score')) . '
                                </div>
                                <div class="card-body">
                                    <p class="pg-field-help mt-0">' . h(lang('Scores how interested each contact is from the pages they open and what they do, and marks them hot from the score below. Only visitors who said yes to marketing cookies in the cookie notice are followed.')) . '</p>
                                    <div class="row gy-5">
                                        <div class="pg-f-xs">
                                            <label for="lead_score_threshold" class="form-label">' . h(lang('Hot from')) . $lead_star . '</label>
                                            ' . $lead_number('lead_score_threshold', $lead_settings['threshold'], $lead_defaults['threshold'], lang('of 100'), 3) . '
                                        </div>
                                        <div class="col-12">
                                            <div class="form-label">' . h(lang('What counts')) . '</div>
                                            <div class="pg-card-inner">' . $lead_act_rows . '
                                            </div>
                                            <div class="form-text">' . h(lang('Points fade with time; a contact\'s score is the sum, at most 100.')) . '</div>
                                        </div>
                                        <div class="pg-f-md">
                                            <label for="lead_score_pricing_pages" class="form-label">' . h(lang('Pricing pages')) . '</label>
                                            ' . $lead_page_select('lead_score_pricing_pages', $lead_settings['pricing_pages'], lang('Choose the pages')) . '
                                        </div>
                                        <div class="pg-f-md">
                                            <label for="lead_score_contact_pages" class="form-label">' . h(lang('Contact pages')) . '</label>
                                            ' . $lead_page_select('lead_score_contact_pages', $lead_settings['contact_pages'], lang('Choose the pages')) . '
                                        </div>
                                        <div class="col-12">
                                            <div class="form-text mt-0">' . h(lang('With no page chosen, a page named pricing, fiyat, contact or iletisim counts.')) . '</div>
                                        </div>
                                        <div class="col-12">
                                            <details>
                                                <summary class="form-text">' . h(lang('Advanced')) . '</summary>
                                                <div class="row gy-5 mt-0">
                                                    <div class="pg-f-xs">
                                                        <label for="lead_score_half_life" class="form-label">' . h(lang('Points halve in')) . $lead_star . '</label>
                                                        ' . $lead_number('lead_score_half_life', $lead_settings['half_life'], $lead_defaults['half_life'], lang('day(s)'), 3) . '
                                                    </div>
                                                    <div class="pg-f-xs" id="lead_score_keep">
                                                        <label for="lead_score_keep_months" class="form-label">' . h(lang('Keep the journey for')) . $lead_star . '</label>
                                                        ' . $lead_number('lead_score_keep_months', $lead_settings['keep_months'], $lead_defaults['keep_months'], lang('month(s)'), 2) . '
                                                    </div>
                                                </div>
                                            </details>
                                        </div>
                                        <div class="col-12">
                                            <button type="button" class="pg-button pg-button-quiet pg-button-sm" data-pg-lead-score-defaults>' . h(lang('Back to the defaults')) . '</button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>') + pg_privacy_fold_interest($visitor_tracking_checked !== '', (bool) $cookie_consent, $lead_settings['threshold']);

    // Back to the defaults fills the fields with the code's values; the
    // pane's Save writes them. Bound once on the document: the pane's
    // markup is replaced on every visit.
    $pg_settings_scripts[] = '
    <script>
        (function () {
            if (window.pgLeadScoreDefaultsBound) {
                return;
            }

            window.pgLeadScoreDefaultsBound = true;

            document.addEventListener("click", function (event) {
                var button = event.target.closest("[data-pg-lead-score-defaults]");
                var card = button ? button.closest("[data-pg-lead-score]") : null;

                if (!card) {
                    return;
                }

                card.querySelectorAll("input[data-pg-default]").forEach(function (input) {
                    input.value = input.getAttribute("data-pg-default");
                    input.dispatchEvent(new Event("change", {bubbles: true}));
                });

                card.querySelectorAll("select[data-pg-default]").forEach(function (select) {
                    if (window.pgCombobox && window.pgCombobox.set) {
                        window.pgCombobox.set(select, []);
                        return;
                    }

                    Array.prototype.forEach.call(select.options, function (option) {
                        option.selected = false;
                    });
                    jQuery(select).trigger("change");
                });
            });
        })();
    </script>';
}

// ── Location database ──
// The one place the database is shown and downloaded; the settings that read
// a visitor's location lead here (pg_geo_settings_lead()).
$location_database = pg_geo_db_meta();

$privacy_parts['location-database'] = array('html' => '
                        <div id="pgset-location-database" class="pg-set-card">
                            <div class="card">
                                <div class="card-header bg-reset border-0 pg-title-section">
                                    ' . lang('Location database') . '
                                </div>
                                <div class="card-body">' . pg_geo_settings_note() . '
                                </div>
                            </div>
                        </div>') + pg_privacy_fold_location_database(
    is_array($location_database) ? (string) $location_database['version'] : '',
    is_array($location_database) ? get_absolute_time(array('timestamp' => (int) $location_database['built_at'], 'type' => 'date', 'format' => 'plain_text')) : '',
    pg_geo_db_needed()
);

// ── Legal Documents ──
// The pre-information form and the distance sales contract, filled from the
// order. Drawn once the schema has its fields; the save writes them only then.
if ($legal_documents_ready) {
    $legal_placeholder_rows = '';

    foreach (pg_legal_document_placeholders() as $legal_name => $legal_description) {
        $legal_placeholder_rows .= '<tr><td class="text-nowrap"><code>^^' . h($legal_name) . '^^</code></td><td>' . h($legal_description) . '</td></tr>';
    }

    // The language the built-in templates below are drawn in; the save tells an
    // untouched one by it.
    $legal_template_fields = '<input type="hidden" name="ecommerce_legal_templates_language" value="' . h(lang(array('info' => true))) . '"/>';

    foreach (pg_legal_document_types() as $legal_type => $legal_label) {
        $legal_field = 'ecommerce_' . $legal_type . '_template';
        $legal_template_fields .= '
                                                        <div class="col-12">
                                                            <label class="form-label" for="' . $legal_field . '">' . h($legal_label) . '</label>
                                                            <textarea class="form-control font-monospace" id="' . $legal_field . '" name="' . $legal_field . '" rows="12" spellcheck="false">' . h($ecommerce_legal_templates[$legal_type]) . '</textarea>
                                                        </div>';
    }

    $legal_on = ($ecommerce_legal_documents_checked !== '');

    $privacy_parts['legal'] = array('html' => '
    <div id="pgset-legal" class="pg-set-card">
        <div class="card">
            <div class="card-header bg-reset border-0 pg-title-section">
                ' . lang('Legal documents') . '
            </div>
            <div class="card-body">
                <div class="row gy-5">
                    <div class="col-12">
                        <div class="d-flex align-items-center gap-3">
                            <input type="checkbox" class="pg-switch" value="1"' . $ecommerce_legal_documents_checked . ' id="ecommerce_legal_documents" name="ecommerce_legal_documents" aria-describedby="ecommerce_legal_documents_help"/>
                            <label class="pg-text-2" for="ecommerce_legal_documents">' . lang('Ask customers to accept the pre-information form and the distance sales contract') . '</label>
                        </div>
                        <div class="form-text" id="ecommerce_legal_documents_help">' . lang('Both documents are filled from the order and a copy is kept with it as the customer saw it, so a later change to a template never changes an accepted copy.') . '</div>
                    </div>
                    <div class="col-12">
                        <div class="form-text mt-0">' . lang('The templates are a starting point. Have them reviewed for your business before switching this on, and add what only you know, such as your MERSİS number and your return carrier. Clear a template to go back to the built-in one.') . '</div>
                    </div>' . pg_legal_document_field_note_html(pg_legal_document_field_news_now()) . $legal_template_fields . '
                    <div class="col-12">
                        <details>
                            <summary class="form-text">' . lang('Fields you can use in a template') . '</summary>
                            <div class="form-text">' . lang('[[text ^^field^^ text]] shows the text only when the field has a value.') . '</div>
                            <table class="table table-hover mt-3 mb-0 pg-embedded-table"><tbody>' . $legal_placeholder_rows . '</tbody></table>
                        </details>
                    </div>
                </div>
            </div>
        </div>
    </div>') + pg_privacy_fold_legal($legal_on);

    // The KVKK lines of the checkout and the sign-up forms: a link to the
    // store's own notice page and an optional explicit consent box, shown
    // while their own switch is on, whatever Legal documents says
    // (pg_legal_kvkk_settings()). A deleted notice page gives them no link,
    // so the row's line does not count it as chosen.
    if ($legal_kvkk_ready) {
        $privacy_parts['kvkk'] = array('html' => '
    <div id="pgset-kvkk" class="pg-set-card">
        <div class="card">
            <div class="card-header bg-reset border-0 pg-title-section">
                ' . lang('KVKK notice') . '
            </div>
            <div class="card-body">
                <div class="row gy-5">
                    <div class="col-12">
                        <div class="d-flex align-items-center gap-3">
                            <input type="checkbox" class="pg-switch" value="1"' . ($ecommerce_kvkk_enabled ? ' checked="checked"' : '') . ' id="ecommerce_kvkk_enabled" name="ecommerce_kvkk_enabled" aria-describedby="ecommerce_kvkk_enabled_help"/>
                            <label class="pg-text-2" for="ecommerce_kvkk_enabled">' . h(lang('Show the KVKK notice')) . '</label>
                        </div>
                        <div class="form-text" id="ecommerce_kvkk_enabled_help">' . h(lang('The checkout and the sign-up forms link the notice page and show the consent box, whether or not Legal documents is on.')) . '</div>
                    </div>
                    <div class="col-12 md:col-6">
                        <label class="form-label" for="ecommerce_kvkk_page_id">' . lang('KVKK Notice Page') . '</label>
                        ' . pg_picker_field('page', 'ecommerce_kvkk_page_id', $ecommerce_kvkk_page_id ?: '', array('placeholder' => lang('Choose a page'))) . pg_picker_script() . '
                        <div class="form-text">' . lang('The checkout and the sign-up forms link this page where they explain how personal data is processed.') . '</div>
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="ecommerce_kvkk_consent_text">' . lang('Explicit Consent Sentence') . '</label>
                        <textarea class="form-control" id="ecommerce_kvkk_consent_text" name="ecommerce_kvkk_consent_text" rows="3">' . h($ecommerce_kvkk_consent_text) . '</textarea>
                        <div class="form-text">' . lang('Shown beside a box the customer may leave unticked; the answer is kept with the order, or in the consent log on sign-up. Leave it empty for no box.') . '</div>
                    </div>
                </div>
            </div>
        </div>
    </div>') + pg_privacy_fold_kvkk($ecommerce_kvkk_enabled, ($ecommerce_kvkk_page_id > 0) && ((string) get_page_name($ecommerce_kvkk_page_id) !== ''), $ecommerce_kvkk_consent_text);
    }
}

// ── Accessibility Statement ──
// The fixed texts of the statement the Accessibility Statement widget and
// view_accessibility.php?statement=1 draw (includes/fn/widgets_accessibility.php);
// the conformance and the known limitations come from the nightly report.
// One config_text row as JSON, so the card needs only that table.
if (pg_schema_has('config_text')) {
    pg_widget_load('accessibility');
    $a11y_statement = pg_a11y_statement_settings();
    $a11y_statement_limits = pg_a11y_statement_fields();
    $a11y_statement_field = function ($field, $label, $help, $rows) use ($a11y_statement, $a11y_statement_limits) {
        $id = 'a11y_statement_' . $field;
        $control = ($rows > 1)
            ? '<textarea class="form-control" id="' . $id . '" name="' . $id . '" rows="' . (int) $rows . '" maxlength="' . (int) $a11y_statement_limits[$field] . '">' . h($a11y_statement[$field]) . '</textarea>'
            : '<input type="text" class="form-control" id="' . $id . '" name="' . $id . '" maxlength="' . (int) $a11y_statement_limits[$field] . '" value="' . h($a11y_statement[$field]) . '"/>';

        return '
                                        <div class="col-12">
                                            <label class="form-label" for="' . $id . '">' . h($label) . '</label>
                                            ' . $control . '
                                            <div class="form-text">' . h($help) . '</div>
                                        </div>';
    };

    $privacy_parts['a11y-statement'] = array('html' => '
                        <div id="pgset-a11y-statement" class="pg-set-card">
                            <div class="card">
                                <div class="card-header bg-reset border-0 pg-title-section">
                                    ' . lang('Accessibility statement') . '
                                </div>
                                <div class="card-body">
                                    <input type="hidden" name="a11y_statement_card" value="1"/>
                                    <div class="row gy-5">
                                        <div class="col-12">
                                            <div class="form-text mt-0">' . h(lang('The EU Accessibility Act asks for a statement on the site. Place the Accessibility Statement widget on a page in the Page Design Studio: it shows these texts with the conformance and the known limitations of the nightly accessibility report.')) . '</div>
                                            <a class="pg-button pg-button-quiet pg-button-sm mt-2" href="' . h(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_accessibility.php?statement=1') . '" target="_blank" rel="noopener">' . h(lang('Print the statement')) . '</a>
                                        </div>'
        . $a11y_statement_field('organisation', lang('Organisation Name'), lang('Who makes the statement. Empty: the site name.'), 1)
        . $a11y_statement_field('scope', lang('Scope'), lang('What the statement applies to, such as the site address and its online shop. Empty: the site name.'), 2)
        . $a11y_statement_field('contact', lang('Contact Address'), lang('An e-mail address, telephone number or postal address for accessibility questions.'), 2)
        . $a11y_statement_field('feedback', lang('Feedback Mechanism'), lang('How visitors report a barrier and how soon they get an answer.'), 3)
        . $a11y_statement_field('enforcement', lang('Enforcement Procedure'), lang('The authority a visitor may turn to when the answer does not satisfy them, with its address. Empty: the section is left out.'), 3) . '
                                        <div class="pg-f-sm">
                                            <label class="form-label" for="a11y_statement_date">' . lang('Statement Date') . '</label>
                                            <input type="date" data-pg-date class="form-control" id="a11y_statement_date" name="a11y_statement_date" value="' . h($a11y_statement['date']) . '" aria-describedby="a11y_statement_date_help"/>' . get_date_picker_format() . pg_fields_script() . '
                                            <div class="form-text" id="a11y_statement_date_help">' . h(lang('When the statement was prepared or last reviewed. Empty: today.')) . '</div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>') + pg_privacy_fold_a11y(($a11y_statement['date'] !== '') ? get_absolute_time(array('timestamp' => strtotime($a11y_statement['date'] . ' 12:00:00'), 'format' => 'plain_text', 'type' => 'date')) : '', implode('', array_diff_key($a11y_statement, array('date' => ''))) !== '');
}

// ── Privacy centre ──
// The personal data inventory, its retention rules, transfers, requests and
// downloads live on their own screen under Contacts (privacy_centre.php);
// this row says what the centre holds and leads there.
$privacy_parts['privacy-centre'] = array('html' => '
                        <div id="pgset-privacy-centre" class="pg-set-card">
                            <div class="card">
                                <div class="card-header bg-reset border-0 pg-title-section">
                                    ' . lang('Privacy centre') . '
                                </div>
                                <div class="card-body">
                                    <p class="pg-field-help mt-0">' . h(lang('The personal data the site keeps, why and for how long, and the outside services it goes to; the retention rules that delete what is no longer needed, such as old site chats; the privacy requests people send; an Excel and a PDF download for your KVKK or GDPR records.')) . '</p>
                                    <a class="pg-button pg-button-quiet pg-button-sm" href="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/privacy_centre.php">' . h(lang('Open the Privacy centre')) . '</a>
                                </div>
                            </div>
                        </div>') + pg_privacy_fold_centre();

// ── The rows ──
$privacy_rows = array();

foreach (pg_privacy_fold_order() as $privacy_key) {
    if (isset($privacy_parts[$privacy_key])) {
        $privacy_rows[] = array('key' => $privacy_key) + pg_privacy_fold_face($privacy_key) + $privacy_parts[$privacy_key];
    }
}

$pg_settings_cards[] = pg_settings_fold($privacy_rows);

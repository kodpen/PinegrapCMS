<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Site Settings - the Integrations cards: the application API (master switch, HTTPS, public description, team devices), its uploads and logs, Google reviews' connection and the related screens.
 *
 * Fills $pg_settings_cards with the cards as folded rows
 * (includes/settings/fold.php), each with its line of state from
 * includes/fn/integrations_settings_fold.php, then Related screens as a
 * group of links under the rows. Which cards belong here is said once, in
 * includes/settings/registry.php; this file holds them, and api.save.php
 * writes what they edit. The variables they read are prepared by
 * includes/settings/prep.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_SETTINGS_ENTRY')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/settings/fold.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/integrations_settings_fold.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/maintenance_settings_open.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/settings_home_lines.php');

// Each part: its card's markup and its row's line, pill and attention.
$integrations_parts = array();

// The switches only make sense once the 2026.4.4 columns exist. Without them
// the card says so instead of drawing controls that the save would ignore.
//
// The Team devices switch (includes/api/device_switch.php) needs the kind
// column of api_apps (2026.4.5); without it the switch is not drawn and the
// save leaves the applications alone.
$api_device_switch_ready = $api_settings_ready && waf_table_has_column('api_apps', 'kind');

if ($api_device_switch_ready) {

    if (!defined('PG_API_PANEL')) {
        define('PG_API_PANEL', true);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/api/device_switch.php');
}

$api_device_switch_on = $api_device_switch_ready && api_device_switch_state();

$output_api_not_ready = '
                    <div class="col-12">
                        <div class="alert theme-secondary mb-0 py-3 small">' . lang('These settings arrive with the 2026.4.4 upgrade, which this site has not run yet.') . '</div>
                    </div>';

// ── Application API ──
//
// The master switch, then the three that only matter while it is on. Those
// are hidden while it is off, never disabled, so a save keeps what they hold.
$output_api_switches = pg_maintenance_settings_switch('api_enabled', ($api_enabled == 1), lang('Enable the application API'), lang('While this is off no application can read or change anything; their keys are kept for when it is back on.')) . '
                    <div class="col-12' . (($api_enabled == 1) ? '' : ' d-none') . '" id="api_switches_more">
                        <div class="row gy-5">'
    . pg_maintenance_settings_switch('api_require_https', ($api_require_https == 1), lang('Require HTTPS'), lang('A call over plain HTTP is refused; turn this off only on an internal network without a certificate.'))
    . pg_maintenance_settings_switch('api_openapi_public', ($api_openapi_public == 1), lang('Publish the API description without credentials'), lang('Anyone may read the list of endpoints at /openapi.json; off, it needs an application key.'))
    . ($api_device_switch_ready ? pg_maintenance_settings_switch('api_team_devices', $api_device_switch_on, lang('Team devices'), lang('Members sign in on the team app on their phone and may do there what their own account may.')) : '') . '
                        </div>
                    </div>
                    <script>
                        (function () {
                            var master = document.getElementById("api_enabled");
                            var more = document.getElementById("api_switches_more");

                            if (!master || !more) {
                                return;
                            }

                            master.addEventListener("change", function () {
                                more.classList.toggle("d-none", !master.checked);
                            });
                        })();
                    </script>';

$integrations_parts['api'] = array('html' => '
    <div id="pgset-api" class="pg-set-card">
        <div class="card">
            <div class="card-header bg-reset border-0 pg-title-section">
                ' . lang('Application API') . '
            </div>
            <div class="card-body">
                <div class="row gy-5">' . ($api_settings_ready ? $output_api_switches : $output_api_not_ready) . '
                    <div class="col-12">
                        <p class="pg-text-meta fg-secondary mb-0">
                            <i class="bi bi-key me-1" aria-hidden="true"></i>' . lang(array(
                                'string' => 'Application keys and permissions are managed on the {var:1} screen.',
                                'vars'   => array('<a href="api_settings.php">' . lang('Application Access') . '</a>'))) . '
                        </p>' . ($api_settings_ready ? pg_settings_home_line('browser_origins', lang(array('string' => 'The web pages that may call the API from a browser are listed under {var:1}.', 'vars' => array('{link}'))), lang('Allowed browser origins'), $user) : '') . '
                    </div>
                </div>
            </div>
        </div>
    </div>') + pg_integrations_fold_api($api_settings_ready, ($api_enabled == 1), ($api_require_https == 1), $api_device_switch_on);

// ── Uploads and logs ──
$output_api_storage = '
                    <div class="pg-f-lg">
                        <label for="api_upload_folder_id" class="form-label">' . lang('Upload Folder') . '</label>
                        <select name="api_upload_folder_id" id="api_upload_folder_id" class="form-control">
                            <option value="0">' . lang('-Not selected-') . '</option>' . pg_settings_select_folder($api_upload_folder_id) . '
                        </select>
                        <div class="form-text">' . lang('Files uploaded through the API are filed in this folder. When no folder is selected, or the selected one has since been deleted, they go to the topmost folder.') . '</div>
                    </div>
                    <div class="pg-f-xs">
                        <label for="api_log_retention_days" class="form-label">' . lang('Log Retention') . '</label>
                        <label class="form-control form-adorn form-adorn-end">
                            <span class="form-adorn-text" aria-hidden="true">' . lang('day(s)') . '</span>
                            <input type="number" name="api_log_retention_days" id="api_log_retention_days" class="form-ghost text-end" value="' . (int) $api_log_retention_days . '" min="1" max="3650" inputmode="numeric"/>
                        </label>
                        <div class="form-text">' . lang('Requests older than this are removed from the API log once a day by the cron job. Between 1 and 3650 days.') . '</div>
                    </div>';

$integrations_parts['api-storage'] = array('html' => '
    <div id="pgset-api-storage" class="pg-set-card">
        <div class="card">
            <div class="card-header bg-reset border-0 pg-title-section">
                ' . lang('Uploads and logs') . '
            </div>
            <div class="card-body">
                <div class="row gy-5">' . ($api_settings_ready ? $output_api_storage : $output_api_not_ready) . '
                </div>
            </div>
        </div>
    </div>') + pg_integrations_fold_storage(
    $api_settings_ready,
    ((int) $api_upload_folder_id > 0) ? pg_row_own_name((string) db_value("SELECT folder_name FROM folder WHERE folder_id = '" . (int) $api_upload_folder_id . "'"), $api_upload_folder_id) : '',
    (int) $api_log_retention_days,
    pg_settings_folder_choice_ok((int) $api_upload_folder_id)
);

// ── Google reviews ──
// No key here: the Places API key and the Place ID are typed on Google
// reviews' page of Connections; the card shows that connection.
$integrations_reviews_connected = pg_grev_configured();

$integrations_parts['google-reviews'] = array('html' => '
    <div id="pgset-google-reviews" class="pg-set-card">
        <div class="card">
            <div class="card-header bg-reset border-0 pg-title-section">
                ' . lang('Google reviews') . '
            </div>
            <div class="card-body">
                <div class="row gy-5">' . pg_grev_settings_connection_html($integrations_reviews_connected) . '
                </div>
            </div>
        </div>
    </div>') + pg_integrations_fold_reviews($integrations_reviews_connected, pg_integrations_fold_reviews_failing(pg_grev_state()['cache']));

$integrations_rows = array();

foreach (pg_integrations_fold_order() as $integrations_key) {
    $integrations_rows[] = array('key' => $integrations_key) + pg_integrations_fold_face($integrations_key) + $integrations_parts[$integrations_key];
}

// ── Related screens ──
// The screens that connect the site to other services, each under the gate
// of the screen itself (pg_settings_integration_links()), as quiet links
// under the rows; nothing when the user may open none of them.
$pg_settings_cards[] = pg_settings_fold($integrations_rows) . pg_integrations_settings_links_html(pg_settings_integration_links($user));

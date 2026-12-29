<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Site Settings - what the Updates and maintenance screen writes: which releases the site takes, what runs on a schedule, how the site is backed up, who is told when something stops working and the maintenance screen.
 *
 * Runs in the scope of includes/settings/screen.php, after the token check and
 * after post_value() is defined. Only the columns edited by the cards on this
 * screen are written, so a screen that was not submitted cannot have its
 * settings overwritten.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_SETTINGS_ENTRY')) {
    exit;
}

    // The stored values: the thresholds an empty box keeps,
    // the maintenance state a save compares with, and the site's time zone.
    $result = mysqli_query(db::$con, "SELECT * FROM config") or output_error('Query failed.');
    $row = mysqli_fetch_assoc($result);

    // ── Storage ──────────────────────────────────────────────────────────
    // Only when the card was drawn (a site that cannot seal draws a note).
    // Switched on, or about to be tested, the settings must be complete and
    // the save is refused before anything is written; switched off they are
    // kept as typed. An empty secret box keeps the saved secret. Written at
    // the end of this module.
    $object_storage_save = (post_value('object_storage_card') && function_exists('pg_os_settings')
        && pg_connect_schema_ready() && pg_connect_can_seal());
    $object_storage_new = null;
    $object_storage_on = false;

    if ($object_storage_save) {

        $object_storage_now = pg_os_settings();
        $object_storage_on = (bool) post_value('object_storage_enabled');

        $object_storage_new = pg_os_normalize(array(
            'endpoint'   => post_value('object_storage_endpoint'),
            'region'     => post_value('object_storage_region'),
            'bucket'     => post_value('object_storage_bucket'),
            'prefix'     => post_value('object_storage_prefix'),
            'path_style' => (bool) post_value('object_storage_path_style'),
            'key_id'     => post_value('object_storage_key_id'),
            'secret'     => post_value('object_storage_secret'),
        ));

        $object_storage_check = $object_storage_new;

        if ($object_storage_check['secret'] === '') {
            $object_storage_check['secret'] = $object_storage_now['secret'];
        }

        if ($object_storage_on || post_value('object_storage_test')) {
            foreach (pg_os_config_errors($object_storage_check) as $object_storage_field => $object_storage_error) {
                $liveform->mark_error($object_storage_field, $object_storage_error);
            }
        }

        // Stored files keep their keys in the saved store: refuse a save that
        // would switch it off or point it elsewhere until they are home.
        if (function_exists('pg_file_storage_settings_lock_errors')) {
            $object_storage_usage = pg_file_storage_usage();

            foreach (pg_file_storage_settings_lock_errors($object_storage_now, $object_storage_new, $object_storage_on, $object_storage_usage['stored_files']) as $object_storage_field => $object_storage_error) {
                $liveform->mark_error($object_storage_field, $object_storage_error);
            }
        }

        if ($liveform->check_form_errors()) {
            return;
        }
    }

    // ── Number boxes ─────────────────────────────────────────────────────
    // A figure past its limit is refused before anything is written, not cut
    // to the limit.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/settings_fields.php');

    foreach (pg_settings_figure_refusals($_POST, array(
        'backup_keep'             => array(lang('Automatic backups to keep'), 0, 9999),
        'ops_alert_error_rate'    => array(lang('PHP errors in an hour'), 0, 100000),
        'ops_alert_disk_percent'  => array(lang('Free disk space below %'), 0, 50),
        'ops_alert_mail_failures' => array(lang('Failed e-mails in a day'), 0, 100000),
        'ops_alert_cert_days'     => array(lang('Certificate days left'), 0, 60),
    )) as $maintenance_figure_field => $maintenance_figure_refusal) {
        $liveform->mark_error($maintenance_figure_field, h($maintenance_figure_refusal));
    }

    if ($liveform->check_form_errors()) {
        return;
    }

    // ── Scheduled job dispatch ───────────────────────────────────────────
    // Same fragment pattern: an install that has not run the 2026.4.2 upgrade
    // saves nothing here instead of failing the whole screen on an unknown
    // column.
    $sql_job_dispatch_settings = '';

    if (function_exists('waf_table_has_column')
        && waf_table_has_column('config', 'job_dispatch_enabled')
    ) {
        $job_dispatch_posted = post_value('job_dispatch_job');

        if (!is_array($job_dispatch_posted)) {
            $job_dispatch_posted = array();
        }

        // The button of the line that says the Workspace's job is off.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/workspace_job.php');

        if (post_value(PG_WORKSPACE_JOB_BUTTON) === '1') {
            $job_dispatch_posted[PG_WORKSPACE_JOB] = '1';
        }

        // Filtered against the catalogue rather than stored as posted. The
        // dispatcher turns these names into file paths, so nothing that is not
        // a job this software ships may reach the column.
        $job_dispatch_selected = array();

        foreach (pg_cron_jobs() as $job_dispatch_name => $job_dispatch_job) {

            if (!$job_dispatch_job['dispatch']) {
                continue;
            }

            if (isset($job_dispatch_posted[$job_dispatch_name])) {
                $job_dispatch_selected[] = $job_dispatch_name;
            }
        }

        $sql_job_dispatch_settings =
            "job_dispatch_enabled = '" . escape(post_value('job_dispatch_enabled') ? 1 : 0) . "',
             job_dispatch = '" . escape(implode(',', $job_dispatch_selected)) . "',";
    }

    // ── Backups ──────────────────────────────────────────────────────────
    // The 2026.4.8 columns (8.33); before the upgrade nothing is written here.
    // The password and the secret key are never drawn back into the form, so
    // an empty box keeps what is stored. Choosing no remote destination
    // forgets the stored connection details altogether.
    $sql_backup_settings = '';

    if (function_exists('pg_backup_settings_ready') && pg_backup_settings_ready()) {

        $backup_post = function ($key) {
            $value = post_value($key);
            return is_scalar($value) ? trim((string) $value) : '';
        };

        $backup_keep_value = ($backup_post('backup_keep') === '')
            ? (int) $row['backup_keep']
            : min(9999, max(0, (int) $backup_post('backup_keep')));

        $backup_type_value = pg_backup_remote_type($backup_post('backup_remote_type'));

        $backup_stored = pg_backup_remote_decode($row['backup_remote_settings']);
        $backup_values = array();
        $backup_blob_value = '';

        if ($backup_type_value !== '') {

            $backup_ftp = pg_backup_remote_normalize('ftp', array(
                'host'     => $backup_post('backup_ftp_host'),
                'port'     => $backup_post('backup_ftp_port'),
                'user'     => $backup_post('backup_ftp_user'),
                'password' => $backup_post('backup_ftp_password'),
                'path'     => $backup_post('backup_ftp_path'),
                'tls'      => ($backup_post('backup_ftp_tls') !== ''),
            ));

            // Kept only for the server it was given for (pg_backup_ftp_password_kept()).
            $backup_ftp_typed = ($backup_ftp['password'] !== '');
            $backup_ftp['password'] = pg_backup_ftp_password_kept($backup_ftp, $backup_stored['ftp']);

            if (($backup_type_value === 'ftp') && !$backup_ftp_typed && ($backup_ftp['password'] === '') && ($backup_stored['ftp']['password'] !== '')) {
                $liveform->mark_error('backup_ftp_password', lang('The FTP server or its encryption changed. Enter the password again.'));
            }

            $backup_s3 = pg_backup_remote_normalize('s3', array(
                'endpoint'   => $backup_post('backup_s3_endpoint'),
                'region'     => $backup_post('backup_s3_region'),
                'bucket'     => $backup_post('backup_s3_bucket'),
                'prefix'     => $backup_post('backup_s3_prefix'),
                'access_key' => $backup_post('backup_s3_access_key'),
                'secret_key' => $backup_post('backup_s3_secret_key'),
                'path_style' => ($backup_post('backup_s3_path_style') !== ''),
            ));

            if ($backup_s3['secret_key'] === '') {
                $backup_s3['secret_key'] = $backup_stored['s3']['secret_key'];
            }

            // Only the destination in use has to be complete.
            if (($backup_type_value === 'ftp') && ($backup_ftp['host'] === '')) {
                $liveform->mark_error('backup_ftp_host', lang(array('string' => '{var:1} is required.', 'vars' => lang('FTP server'))));
            }

            if ($backup_type_value === 's3') {
                if ($backup_s3['bucket'] === '') {
                    $liveform->mark_error('backup_s3_bucket', lang(array('string' => '{var:1} is required.', 'vars' => lang('Bucket name'))));
                }
                if ($backup_s3['access_key'] === '') {
                    $liveform->mark_error('backup_s3_access_key', lang(array('string' => '{var:1} is required.', 'vars' => lang('Access Key'))));
                }
                if ($backup_s3['secret_key'] === '') {
                    $liveform->mark_error('backup_s3_secret_key', lang(array('string' => '{var:1} is required.', 'vars' => lang('Secret Key'))));
                }
            }

            // Google Drive, OneDrive, Dropbox: an account connected for
            // backups, and a folder. Every destination's choice is kept, as
            // for the two above.
            $backup_cloud = array();

            foreach (array_keys(pg_backup_cloud_types()) as $backup_cloud_type) {

                $backup_cloud_folder = pg_backup_cloud_folder($backup_post('backup_' . $backup_cloud_type . '_folder'));

                $backup_cloud[$backup_cloud_type] = pg_backup_remote_normalize($backup_cloud_type, array(
                    'connection_id' => $backup_post('backup_' . $backup_cloud_type . '_connection'),
                    'folder'        => ($backup_cloud_folder === null) ? '' : $backup_cloud_folder,
                ));

                // "Continue with the new folder" answers for the destination
                // in use, the only one the warning is drawn for.
                $backup_cloud[$backup_cloud_type] = pg_backup_cloud_folder_saved(
                    $backup_cloud[$backup_cloud_type],
                    $backup_stored[$backup_cloud_type],
                    ($backup_type_value === $backup_cloud_type) ? $backup_post('backup_folder_continue') : '',
                    HOSTNAME_SETTING
                );

                if ($backup_type_value !== $backup_cloud_type) {
                    continue;
                }

                if ($backup_cloud_folder === null) {
                    $liveform->mark_error('backup_' . $backup_cloud_type . '_folder', lang('A folder name may hold letters, digits, spaces, dots, dashes and underscores, up to three levels separated by /.'));
                }

                $backup_cloud_account = pg_backup_cloud_account($backup_cloud_type, $backup_cloud[$backup_cloud_type]);

                if (!$backup_cloud_account['ok']) {
                    $liveform->mark_error('backup_' . $backup_cloud_type . '_connection', $backup_cloud_account['error']);
                }
            }

            // Nothing on this screen is written when the backup card is
            // refused: a half-saved category is worse than none.
            if ($liveform->check_form_errors()) {
                return;
            }

            $backup_values = array_merge(array('ftp' => $backup_ftp, 's3' => $backup_s3), $backup_cloud);
            $backup_blob_value = pg_backup_remote_encode($backup_values);
        }

        // A destination that changed starts without the previous one's error.
        // Compared decoded: the blob gets a fresh IV on every save.
        $backup_changed = ($backup_type_value !== pg_backup_remote_type($row['backup_remote_type']))
            || (($backup_type_value !== '') && (pg_backup_remote_destinations($backup_values) !== pg_backup_remote_destinations($backup_stored)));

        $sql_backup_settings = pg_backup_settings_sql($backup_keep_value, $backup_type_value, $backup_blob_value, $backup_changed);
    }

    // ── Alerts ───────────────────────────────────────────────────────────
    // The 2026.11.0 columns (11.0.5); before the upgrade nothing is written
    // here. A recipient that is not an address refuses the whole save: a
    // half-saved category is worse than none. The list is stored comma-separated, whatever the operator typed
    // between the addresses.
    $sql_ops_alert_settings = '';

    if (array_key_exists('ops_alerts', $row) && function_exists('pg_ops_alert_recipients')) {

        $ops_alert_recipients_posted = trim(pg_email_list_spelling(post_value('ops_alert_recipients')));
        $ops_alert_recipients_invalid = pg_ops_alert_recipients_invalid($ops_alert_recipients_posted);

        if ($ops_alert_recipients_invalid) {
            $liveform->mark_error('ops_alert_recipients', lang(array(
                'string' => 'Not an e-mail address: {var:1}',
                'vars'   => array(h(implode(', ', $ops_alert_recipients_invalid))),
            )));
        }

        if ($liveform->check_form_errors()) {
            return;
        }

        $sql_ops_alert_settings =
            "ops_alerts = '" . (post_value('ops_alerts') ? 1 : 0) . "',
             ops_alert_email = '" . (post_value('ops_alert_email') ? 1 : 0) . "',
             ops_alert_push = '" . (post_value('ops_alert_push') ? 1 : 0) . "',
             ops_alert_recipients = '" . escape(implode(', ', pg_ops_alert_recipients($ops_alert_recipients_posted, array()))) . "',";

        // The thresholds (0 = that check off), held to what each column and
        // check can take, the way the backup retention is. An empty box
        // keeps what is stored.
        if (array_key_exists('ops_alert_error_rate', $row)) {

            $ops_alert_limits = array(
                'ops_alert_error_rate'    => 100000,
                'ops_alert_disk_percent'  => 50,
                'ops_alert_mail_failures' => 100000,
                'ops_alert_cert_days'     => 60,
            );

            foreach ($ops_alert_limits as $ops_alert_column => $ops_alert_max) {

                $ops_alert_posted = trim((string) post_value($ops_alert_column));

                $ops_alert_value = ($ops_alert_posted === '')
                    ? (int) $row[$ops_alert_column]
                    : min($ops_alert_max, max(0, (int) $ops_alert_posted));

                $sql_ops_alert_settings .= "
             " . $ops_alert_column . " = '" . $ops_alert_value . "',";
            }
        }
    }

    // ── Sales watch ──────────────────────────────────────────────────────
    // Only when its part of the Alerts card was drawn (the shop on, the
    // config_text table there). The calendar may post a date in the site's
    // format; it is read as ISO first. A date that is not one refuses the
    // save. Written after the config row.
    $sales_watch_save = null;

    if (post_value('sales_watch_card') && function_exists('pg_sales_watch_settings_from_post') && pg_schema_has('config_text')) {

        $sales_watch_pause_posted = array();

        foreach ((array) post_value('sales_watch_pause') as $sales_watch_key => $sales_watch_date) {

            $sales_watch_date = trim(is_string($sales_watch_date) ? $sales_watch_date : '');

            if (($sales_watch_date !== '') && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $sales_watch_date) && validate_date($sales_watch_date)) {
                $sales_watch_date = (string) prepare_form_data_for_input($sales_watch_date, 'date');
            }

            $sales_watch_pause_posted[(string) $sales_watch_key] = $sales_watch_date;
        }

        $sales_watch_result = pg_sales_watch_settings_from_post(array(
            'alerts'         => (array) post_value('sales_watch_alerts'),
            'level'          => (string) post_value('sales_watch_level'),
            'close_products' => (bool) post_value('sales_watch_close_products'),
            'price_drop'     => trim((string) post_value('sales_watch_price_drop')),
            'pause'          => $sales_watch_pause_posted,
        ), array_keys(pg_sales_watch_channel_list()), time());

        foreach ($sales_watch_result['invalid'] as $sales_watch_key) {
            $liveform->mark_error('sales_watch_pause[' . $sales_watch_key . ']', lang('This is not a date.'));
        }

        if ($liveform->check_form_errors()) {
            return;
        }

        $sales_watch_save = pg_sales_watch_settings_encode($sales_watch_result['settings']);
    }

    // ── Maintenance mode ─────────────────────────────────────────────────
    // The 2026.11.0 columns (11.0.7); before the upgrade nothing is written.
    // The end time arrives from a datetime-local box in the site's own time
    // zone. An address the firewall's lists would not take, a time that is
    // not one, or an end that has already passed while the mode is being
    // switched on, refuses the save.
    $maintenance_set = null;
    $maintenance_switched = null;

    if (array_key_exists('maintenance_mode', $row) && function_exists('pg_maintenance_allow_invalid')) {

        $maintenance_on = post_value('maintenance_mode') ? 1 : 0;
        $maintenance_allow_posted = trim((string) post_value('maintenance_allow_ips'));
        $maintenance_allow_invalid = pg_maintenance_allow_invalid($maintenance_allow_posted);

        if ($maintenance_allow_invalid) {
            $liveform->mark_error('maintenance_allow_ips', lang(array(
                'string' => 'Not an address or a range: {var:1}',
                'vars'   => array(h(implode(', ', $maintenance_allow_invalid))),
            )));
        }

        // Read in the site's time zone, saved by the General card (an empty
        // one is the server's).
        $maintenance_timezone = (string) $row['timezone'];

        if (($maintenance_timezone === '') && defined('SERVER_TIMEZONE')) {
            $maintenance_timezone = (string) SERVER_TIMEZONE;
        }

        $maintenance_until_saved = pg_maintenance_until_parse(post_value('maintenance_until'), $maintenance_timezone);

        if ($maintenance_until_saved === false) {
            $maintenance_until_saved = 0;
            $liveform->mark_error('maintenance_until', lang('The end time is not a date and time.'));
        } elseif (pg_maintenance_until_refused((bool) $maintenance_on, $maintenance_until_saved, time(), (int) $row['maintenance_mode'] === 1, (int) $row['maintenance_until'])) {
            $liveform->mark_error('maintenance_until', lang('The end time has already passed.'));
        }

        if ($liveform->check_form_errors()) {
            return;
        }

        $maintenance_set = array('on' => $maintenance_on, 'until' => (int) $maintenance_until_saved, 'allow' => implode(', ', waf_parse_list($maintenance_allow_posted)));
    }

    // ── Problem report ───────────────────────────────────────────────────
    // The settings text problem_report (includes/fn/problem_report_send.php),
    // from the question under Update Channel: its marker says it was drawn,
    // since an unticked switch posts nothing. In hosted and demo mode, where
    // it is not drawn, nothing is written. Written after the config row, with
    // the installation id a change needs (data/problem_report.json).
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/problem_report_send.php');

    $problem_report_saved = null;

    if ((post_value('problem_report_question') !== null) && pg_problem_report_allowed() && pg_problem_report_store_ready()) {
        $problem_report_saved = pg_problem_report_question_mode(post_value('problem_report_on'), post_value('problem_report_identity'));
    }

    // ── Backup before updating ───────────────────────────────────────────
    // The 2026.11.0 column (11.0.6); before the upgrade nothing is written.
    $sql_update_backup = array_key_exists('update_backup', $row)
        ? "update_backup = '" . (post_value('update_backup') ? 1 : 0) . "',"
        : '';

    // Only what the cards on this screen edit. Every part is empty on a
    // database that has not been upgraded yet; the user stamp keeps the
    // statement whole.
    db("UPDATE config
        SET
            " . $sql_job_dispatch_settings . "
            " . $sql_backup_settings . "
            " . $sql_ops_alert_settings . "
            " . $sql_update_backup . "
            last_modified_user_id = '" . USER_ID . "',
            last_modified_timestamp = UNIX_TIMESTAMP()");

    if (($problem_report_saved !== null) && ($problem_report_saved !== pg_problem_report_mode())) {
        pg_problem_report_mode_save($problem_report_saved);
        pg_problem_report_choice_saved($problem_report_saved);

        log_activity(lang(array('string' => 'The problem report was set to {var:1}.', 'vars' => array(
            ($problem_report_saved === 0) ? lang('Off') : (($problem_report_saved === 1) ? lang('Anonymous') : lang('With domain'))))), $_SESSION['sessionusername']);
    }

    if ($sales_watch_save !== null) {
        pg_config_text_save('sales_watch', $sales_watch_save);
    }

    // Development mode: written only when its card was drawn and config.php
    // does not set it (its box is disabled then and posts nothing). A change
    // is audited and has its own Site Log line; System Status forgets its
    // tile that reads the mode.
    if (post_value('development_mode_card') && !pg_development_mode_config()) {
        $development_before = pg_development_mode();

        pg_development_mode_save((bool) post_value('development_mode'));

        if (pg_development_mode() !== $development_before) {
            log_activity(pg_development_mode_log_line(!$development_before), $_SESSION['sessionusername']);

            pg_system_status_forget();
        }
    }

    // Maintenance mode, by the one function that writes it
    // (includes/fn/maintenance_mode.php), which tells System Status too.
    if ($maintenance_set !== null) {
        $maintenance_written = pg_maintenance_write($maintenance_set, array('on' => (int) $row['maintenance_mode'], 'until' => (int) $row['maintenance_until']), USER_ID);
        $maintenance_switched = $maintenance_written['switched'];

        if (!$maintenance_written['ok']) {
            $liveform->add_warning(lang('Maintenance Mode could not be saved. It is as it was.'));
        }
    }

    if ($maintenance_switched !== null) {
        log_activity($maintenance_switched ? lang('Maintenance mode was switched on.') : lang('Maintenance mode was switched off.'), $_SESSION['sessionusername']);
    }

    // An address every visitor shares on the list (the server behind a
    // tunnel, a proxy that is not declared) lets everyone through. The list
    // is saved as typed - on a machine without such a proxy it is the
    // operator's own - and the warning says what it does.
    if (($maintenance_set !== null) && function_exists('waf_client_ip')) {
        $maintenance_my_ip = (string) waf_client_ip();

        if (pg_maintenance_list_opens_to_all($maintenance_allow_posted, $maintenance_my_ip, pg_maintenance_ip_is_shared($maintenance_my_ip))) {
            $liveform->add_warning(lang(array(
                'string' => '{var:1} is on the list, but it is the server or a proxy every visitor arrives through, so everyone sees the site during maintenance. Add it to Trusted Proxies in Site Settings › Firewall and HTTPS and list your own address instead.',
                'vars'   => array(h($maintenance_my_ip)),
            )));
        }
    }

    // Update channel: its column arrives with migration 4.21, so a database that
    // has not been upgraded yet must not break the rest of this save. Changing
    // the channel also clears the last answer and the check timestamp — that
    // answer came from the other channel, and leaving it there would show the
    // wrong "an update is available" (or hide a real one) until the next daily
    // check happened to run.
    $channel_column = @mysqli_query(db::$con, "SHOW COLUMNS FROM config WHERE Field = 'software_update_channel'");

    if ($channel_column && (mysqli_num_rows($channel_column) > 0)) {

        $channel_value = ((post_value('software_update_channel') === 'beta') ? 'beta' : 'stable');

        if ($channel_value !== (defined('SOFTWARE_UPDATE_CHANNEL') ? SOFTWARE_UPDATE_CHANNEL : 'stable')) {

            db("UPDATE config SET software_update_channel = '" . escape($channel_value) . "', software_update_available = '0', last_software_update_check_timestamp = '0'");

            db("DELETE FROM notifications WHERE action = 'software_update'");

            log_activity(lang(array('string' => 'The update channel was changed to {var:1}.', 'vars' => $channel_value)), $_SESSION['sessionusername']);
        }
    }

    // "Save and test the connection": the settings above are stored first, so
    // the test reads exactly what the next automatic backup will use. A small
    // file is sent under a fixed name, so repeated tests replace one another
    // on the remote side instead of piling up. A refusal is a warning: the
    // settings were saved all the same, which an error would deny, and a
    // notice put it in the green "saved" box beside "Site Settings saved.".
    if (post_value('backup_remote_test') && function_exists('pg_backup_settings_ready') && pg_backup_settings_ready()) {

        pg_backup_settings(true);

        list($backup_test_type, $backup_test_config) = pg_backup_remote_config();

        if ($backup_test_type === '') {

            $liveform->add_notice(lang('No remote backup destination is set.'));

        } else {

            $backup_test_directory = PG_FUNCTIONS_DIR . '/data/temp/backup_test_' . substr(md5(uniqid('', true)), 0, 8);
            $backup_test_file = $backup_test_directory . '/pinegrap_connection_test.txt';

            $backup_test_result = array('ok' => false, 'error' => lang(array('string' => 'The file {var:1} cannot be read.', 'vars' => array(basename($backup_test_file)))));

            if (@mkdir($backup_test_directory, 0755, true)
                && (file_put_contents($backup_test_file, 'Pinegrap connection test ' . gmdate('Y-m-d H:i:s') . " UTC\n") !== false)
            ) {
                $backup_test_result = pg_backup_remote_send($backup_test_file, $backup_test_type, $backup_test_config);
            }

            if (is_file($backup_test_file)) {
                @unlink($backup_test_file);
            }

            if (is_dir($backup_test_directory)) {
                @rmdir($backup_test_directory);
            }

            if ($backup_test_result['ok'] && !empty($backup_test_result['unchecked'])) {
                $liveform->add_notice(lang('The remote backup destination accepted the test file. This server does not tell the size of a file, so a copy that arrives cut short is not noticed.'));
            } elseif ($backup_test_result['ok']) {
                $liveform->add_notice(lang('The remote backup destination accepted the test file.'));
            } else {
                $liveform->add_warning(lang(array('string' => 'The remote backup destination refused the test file: {var:1}', 'vars' => array(h($backup_test_result['error'])))));
            }
        }
    }

    // Storage: written after the rest of the category, then "Save and test"
    // reads exactly what was stored. A failure is a warning, as for the
    // backup test: the rest of the category was saved.
    if ($object_storage_new !== null) {

        if (!pg_os_settings_save($object_storage_new, $object_storage_on, USER_ID)) {
            $liveform->add_warning(lang('This site has no encryption key, so the storage settings were not saved.'));
        } elseif (post_value('object_storage_test')) {

            $object_storage_test = pg_os_test(pg_os_settings());
            pg_os_health_test_save($object_storage_test, time());

            if ($object_storage_test['ok']) {
                $liveform->add_notice(lang('The storage accepted, returned and deleted the test file.'));
            } else {
                $liveform->add_warning(lang(array('string' => 'The storage test failed: {var:1}', 'vars' => array(h($object_storage_test['message'])))));
            }
        }

        // The Files buttons, after the settings they work with were saved.
        // A start in either direction begins a fresh walk at once: the
        // direction's cursor, rest and failures are cleared, so files left
        // behind by an earlier walk are tried again. Pause and resume keep
        // the walk where it is.
        $object_storage_action = (string) post_value('object_storage_files_action');
        $object_storage_value = ($object_storage_action !== '') ? pg_file_storage_mode_after(pg_config_text('object_storage_files'), $object_storage_action) : null;

        if (($object_storage_value !== null) && pg_file_storage_ready() && pg_os_ready(pg_os_settings())) {

            if (in_array($object_storage_action, array('move', 'back'), true)) {
                pg_config_text_save(
                    pg_file_move_state_key(($object_storage_action === 'back') ? 'back' : 'to'),
                    json_encode(pg_file_move_state_normalize(array()))
                );
            }

            pg_config_text_save('object_storage_files', $object_storage_value);

            $object_storage_notices = array(
                'move'   => lang('The files are moved to the storage by the general job, a few each run.'),
                'back'   => lang('The files are brought back to the disk by the general job, a few each run.'),
                'pause'  => lang('Paused. Files already moved stay where they are.'),
                'resume' => lang('Resumed.'),
            );
            $liveform->add_notice($object_storage_notices[$object_storage_action]);
        } elseif ($object_storage_action !== '') {
            $liveform->add_notice(lang('Switch on "Use object storage" and save a complete connection before moving files.'));
        }
    }

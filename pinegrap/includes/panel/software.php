<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Panel actions - backups and software updates.
 *
 *   software_backup        the backup screen's step-by-step backup (folder,
 *                          database dump, files, archive)
 *   software_update_check  the background update check output_header() starts
 *   software_update        the step-by-step software update (check, download,
 *                          backup, replace)
 *   software_rollback      Repair Software's rollback to the backup an update
 *                          took before it replaced the files
 *
 * Called by pg_panel_dispatch() (includes/panel/actions.php); see that file
 * for the contract.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_PANEL_ACTIONS')) {
    exit;
}

function pg_panel_software_backup($request, $action)
{

    // A backup writes the whole database out to disk and copies every file
    // beside it. The Designer and the Administrator take backups: the same
    // reach backups.php asks for at its own door (pg_backup_validate_access()),
    // with a valid token.
    // Exempt: an ended session gets the JSON refusal here, before
    // validate_user() could redirect the request to the sign-in page.
    if (!USER_LOGGED_IN) {
        respond(panel_login_refusal());
    }
    $user = validate_user();
    pg_backup_validate_access($user);
    validate_token();

    // This feature can take a long time to run for a large site,
    // so increase the allowed execution time for the PHP script.
    pg_ini_set('memory_limit', '512M');
    pg_ini_set('max_execution_time', 500);
    $step = isset($request['step']) ? (string) $request['step'] : '';
    $backup_name = isset($request['backup_name']) ? (string) $request['backup_name'] : '';

    $backup_location = 'data/backups/';

    // The name travels back to the client after every step and returns
    // with the next one, so each step has to treat it as input. It is
    // reduced once, here, to a single folder-name character class: path
    // separators, dots and anything else outside it become underscores,
    // which keeps every step's mkdir, dump, copy and unlink inside the
    // backups directory. The result is stable under a second pass, so the
    // name a step hands back is the name the next step will compute.
    // Turkish and other Latin letters are mapped to ASCII first
    // (pg_backup_folder_name()), so they do not become underscores.
    $backup_folder_name = pg_backup_folder_name($backup_name);

    // The install dumps, the automatic backups and the pre-upgrade dumps
    // are the software's: every step refuses them, so no step can clear or
    // rewrite one, whichever step a request starts at.
    if (($backup_folder_name !== '') && pg_backup_name_reserved($backup_folder_name)) {
        echo encode_json(array(
            'status' => 'error',
            'message' => lang(array('string' => 'The name {var:1} belongs to a backup the software keeps. Choose another name.', 'vars' => array(h($backup_folder_name))))
        ));
        exit();
    }

    // Only the first step may start without a name; it makes its own. Every
    // later step works on a folder that must already exist under a name.
    if (($backup_folder_name === '') && ($step != 'create_backup_folder')) {
        $response = array(
            'status' => 'error',
            'message' => lang('The backup name is not valid.')
        );
        echo encode_json($response);
        exit();
    }

    // The folder this backup is written into: beside an earlier finished
    // backup of the same name, which stays until this one is whole.
    $backup_path = pg_backup_folder_target($backup_location . $backup_folder_name);

    // What a step that ran out of disk space says once its folder is removed;
    // '' when it failed for another reason.
    $backup_full_text = function ($dump, $kept) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/backup_full_disk.php');

        return pg_backup_full_disk_text(pg_backup_needed_bytes($dump), $kept
            ? lang('The new backup was not made and nothing half-made was kept. The earlier backup is still there.')
            : lang('The backup was not made and nothing half-made was kept.'));
    };

    switch ($step) {

        case 'create_backup_folder':
            // A typed name with no usable character ("!!!", "../..") is
            // refused rather than replaced by the host-date name, which
            // would write a backup under a name the person never gave.
            if (($backup_folder_name === '') && (trim($backup_name) !== '')) {
                echo encode_json(array(
                    'status' => 'error',
                    'message' => lang('The backup name is not valid.')
                ));
                exit();
            }

            if ($backup_folder_name === '') {
                $hostname_clean = defined('HOSTNAME') ? HOSTNAME : '';
                $backup_name = ($hostname_clean ? $hostname_clean . '_' : '') . date('Y-m-d@H-i');
                $backup_folder_name = pg_backup_folder_name($backup_name);
            }

            // A backup under this name already exists: the next steps would
            // replace its dump, files and layouts, so the screen asks first
            // and sends the step again with "overwrite".
            if (file_exists($backup_location . $backup_folder_name) && empty($request['overwrite'])) {
                echo encode_json(array(
                    'status' => 'confirm',
                    'backup_name' => $backup_folder_name,
                    'message' => lang(array('string' => 'A backup named {var:1} already exists. Replace it with a new backup?', 'vars' => array($backup_folder_name)))
                ));
                exit();
            }

            pg_backup_folder_sweep();
            $backup_path = pg_backup_folder_target($backup_location . $backup_folder_name, true);

            if (!is_dir($backup_path)) {
                @mkdir($backup_path, 0777, true);
            }

            // mkdir() fails without a word when the folder is not writable
            // or the path is too long for the system; the later steps would
            // then fail on a missing folder with a library message.
            // Until the check step finds every part in, the folder is listed
            // as incomplete: a tab closed while the files are copied leaves a
            // dump beside half of the files.
            if (!is_dir($backup_path) || !pg_dir_writable($backup_path) || !pg_backup_folder_writing($backup_path, true)) {
                require_once(PG_FUNCTIONS_DIR . '/includes/fn/backup_full_disk.php');
                pg_backup_full_disk_look($backup_location);

                // An unfinished folder of an earlier try stays; one without
                // a file of its own is this try's.
                if (is_dir($backup_path) && !glob($backup_path . '/*')) {
                    pg_backup_delete_tree($backup_path);
                }

                $full_error = $backup_full_text(null, $backup_path !== $backup_location . $backup_folder_name);

                if ($full_error !== '') {
                    log_activity(lang(array('string' => 'Software Backup ({var:1}) failed: {var:2}', 'vars' => array($backup_folder_name, $full_error))), $_SESSION['sessionusername']);
                    echo encode_json(array('status' => 'error', 'message' => h($full_error)));
                    exit();
                }

                $mkdir_reason = pg_dir_writable($backup_location)
                    ? lang('the server refused a folder of that name.')
                    : lang('the data/backups folder does not accept new files.');
                log_activity(lang(array('string' => 'Software Backup ({var:1}) failed: {var:2}', 'vars' => array($backup_folder_name, $mkdir_reason))), $_SESSION['sessionusername']);
                echo encode_json(array(
                    'status' => 'error',
                    'message' => h(lang(array('string' => 'The backup folder could not be created: {var:1}', 'vars' => array($mkdir_reason))))
                ));
                exit();
            }

            //return success json output
            $response = array(
                'status' => 'success',
                'backup_name' => $backup_folder_name,
                'message' => lang('The backup folder is ready. Writing the database dump, please wait...')
            );
            echo encode_json($response);
            exit();
            break;

        case 'create_mysql_dumb':
            //Create mysql dump file named slq.sql and save it in backup directory
            // first backup Mysql because, if there is timeout when file copy mysql important for us. so even timeout to copy files or layouts we have mysql dump anyway.
            // The same dump the automatic backup writes: pg_backup_dump_database().
            try {
                if (!is_dir($backup_path) || !pg_dir_writable($backup_path)) {
                    throw new \Exception(lang('the backup folder is missing or does not accept files.'));
                }
                pg_backup_dump_database($backup_path . '/sql.sql');
            } catch (\Exception $e) {
                $backups_error_message = $e->getMessage();

                //if mysql error and backup folder is empty, delete it.
                if (is_dir($backup_path) && (($backup_path !== $backup_location . $backup_folder_name) || (count(glob($backup_path . '/*')) === 0))) {
                    pg_backup_delete_tree($backup_path);
                }

                $full_error = $backup_full_text(null, $backup_path !== $backup_location . $backup_folder_name);
                $backups_error_message = ($full_error !== '') ? $full_error : $backups_error_message;

                log_activity(lang(array('string' => 'The database dump for the software backup failed: {var:1}', 'vars' => array($backups_error_message))), $_SESSION['sessionusername']);
                // The dump library speaks English; the sentence around its
                // reason is the panel's language.
                $response = array(
                    'status' => 'error',
                    'message' => h(lang(array('string' => 'The database dump could not be written: {var:1}', 'vars' => array($backups_error_message))))
                );

                if ($full_error !== '') {
                    $response['message'] = h($full_error);
                }

                echo encode_json($response);
                exit();
            }

            //return success json output
            $response = array(
                'status' => 'success',
                'backup_name' => $backup_folder_name,
                'message' => lang('The database dump is written. Clearing the old files, please wait...')
            );
            echo encode_json($response);
            exit();
            //Mysql Backup complete
            break;

        case 'clear_files_and_layouts':
            //Prepare for files and layouts**
            //if files directory not exist Create directory
            if (!file_exists($backup_path . '/files')) {
                mkdir($backup_path . '/files', 0777, true);
            }
            //if layouts directory not exist Create directory
            if (!file_exists($backup_path . '/layouts')) {
                mkdir($backup_path . '/layouts', 0777, true);
            }
            //CLEAR//
            // delete all files from template files directory
            $files = pg_glob_brace($backup_path . '/files/{,.}*'); // get all file names
            foreach ($files as $file) { // iterate files
                if (is_file($file))
                    unlink($file); // delete file
            }
            // delete all files from template layouts directory
            $layouts = pg_glob_brace($backup_path . '/layouts/{,.}*'); // get all layouts names
            foreach ($layouts as $layout) { // iterate layouts files
                if (is_file($layout))
                    unlink($layout); // delete layouts files
            }

            //return success json output
            $response = array(
                'status' => 'success',
                'backup_name' => $backup_folder_name,
                'message' => lang('Files and layouts cleared in backup directory. Copying files, please wait...')
            );
            echo encode_json($response);
            exit();
            break;


        case 'move_files':

            //WRITE//
            // prepare path to template files
            $backup_files_path = $backup_path . '/files/';
            $failed = pg_backup_copy_folder(FILE_DIRECTORY_PATH, rtrim($backup_files_path, '/'));

            // A half-copied folder would be listed and downloadable as a
            // complete backup; removing it also gives back the space a full
            // disk ran out of.
            if ($failed) {
                $dump_bytes = (float) @filesize($backup_path . '/sql.sql');
                pg_backup_delete_tree($backup_path);
                $copy_error = $backup_full_text($dump_bytes, $backup_path !== $backup_location . $backup_folder_name);
                $copy_error = ($copy_error !== '') ? $copy_error : pg_backup_copy_failure_message($failed, 3, $backup_path !== $backup_location . $backup_folder_name);
                log_activity(lang(array('string' => 'Software Backup ({var:1}) failed: {var:2}', 'vars' => array($backup_folder_name, $copy_error))), $_SESSION['sessionusername']);
                $response = array(
                    'status' => 'error',
                    'message' => h($copy_error)
                );
                echo encode_json($response);
                exit();
            }

            //return success json output
            $response = array(
                'status' => 'success',
                'backup_name' => $backup_folder_name,
                'message' => lang('Files copied to backup directory. Copying layouts, please wait...')
            );
            echo encode_json($response);
            exit();
            break;

        case 'move_layouts':

            //WRITE//
            // prepare path to template layouts
            $backup_layouts_path = $backup_path . '/layouts/';
            $failed = pg_backup_copy_folder(LAYOUT_DIRECTORY_PATH, rtrim($backup_layouts_path, '/'));

            // A half-copied folder would be listed and downloadable as a
            // complete backup; removing it also gives back the space a full
            // disk ran out of.
            if ($failed) {
                $dump_bytes = (float) @filesize($backup_path . '/sql.sql');
                pg_backup_delete_tree($backup_path);
                $copy_error = $backup_full_text($dump_bytes, $backup_path !== $backup_location . $backup_folder_name);
                $copy_error = ($copy_error !== '') ? $copy_error : pg_backup_copy_failure_message($failed, 3, $backup_path !== $backup_location . $backup_folder_name);
                log_activity(lang(array('string' => 'Software Backup ({var:1}) failed: {var:2}', 'vars' => array($backup_folder_name, $copy_error))), $_SESSION['sessionusername']);
                $response = array(
                    'status' => 'error',
                    'message' => h($copy_error)
                );
                echo encode_json($response);
                exit();
            }

            //return success json output
            $response = array(
                'status' => 'success',
                'backup_name' => $backup_folder_name,
                'message' => lang('Layouts copied to backup directory. Creating .htaccess for security reason, please wait...')
            );
            echo encode_json($response);
            exit();
            break;

        case 'create_htaccess_and_config':
            //create .htaccess file to make directory unaccessable.
            if (@file_put_contents($backup_path . '/.htaccess', 'deny from all') !== 13) {
                require_once(PG_FUNCTIONS_DIR . '/includes/fn/backup_full_disk.php');
                pg_backup_full_disk_look($backup_path);

                $dump_bytes = (float) @filesize($backup_path . '/sql.sql');

                pg_backup_delete_tree($backup_path);

                $full_error = $backup_full_text($dump_bytes, $backup_path !== $backup_location . $backup_folder_name);
                $full_error = ($full_error !== '') ? $full_error : lang(array('string' => '{var:1} could not be written to disk.', 'vars' => array('.htaccess')));
                log_activity(lang(array('string' => 'Software Backup ({var:1}) failed: {var:2}', 'vars' => array($backup_folder_name, $full_error))), $_SESSION['sessionusername']);
                echo encode_json(array('status' => 'error', 'message' => h($full_error)));
                exit();
            }

            //return success json output
            $response = array(
                'status' => 'success',
                'backup_name' => $backup_folder_name,
                'message' => lang('The backup folder is closed to web access. Checking that the backup is complete, please wait...')
            );
            echo encode_json($response);
            exit();
            break;

        case 'check':

            if (file_exists($backup_path)) {

                if (file_exists($backup_path . '/sql.sql')) {
                    if (file_exists($backup_path . '/files')) {
                        if (file_exists($backup_path . '/layouts')
                            && pg_backup_folder_finish($backup_location . $backup_folder_name)) {
                            $liveform_backups = new liveform('backups');

                            log_activity(lang(array('string' => 'Backup ({var:1}) created.', 'vars' => array($backup_folder_name))), $_SESSION['sessionusername']);
                            // Add notice to liveform.
                            $liveform_backups->add_notice(h(lang(array('string' => 'Backup ({var:1}) created.', 'vars' => array($backup_folder_name)))));
                            //return success json output
                            $response = array(
                                'status' => 'success',
                                'backup_name' => $backup_folder_name,
                                'message' => lang('The backup is complete. The page will refresh...')
                            );
                            echo encode_json($response);
                            exit();
                        }
                    }
                }

            }

            //return error json output
            $response = array(
                'status' => 'error',
                'message' => lang('The backup could not be checked; its folder may still have been written.')
            );
            echo encode_json($response);
            exit();


            break;

        default:
            //return error json output
            $response = array(
                'status' => 'error',
                'message' => lang('Unknown backup step.')
            );
            echo encode_json($response);
            exit();
    }
}

function pg_panel_software_update_check($request, $action)
{
    // Async background check triggered by output_header() JS injection.
    // Runs the daily/periodic software update check without blocking the page load.
    validate_token();
    $user = validate_user();
    $current_timestamp = time();
    if (
        (defined('SOFTWARE_UPDATE_CHECK') == false or SOFTWARE_UPDATE_CHECK == true)
        and ($current_timestamp >= (LAST_SOFTWARE_UPDATE_CHECK_TIMESTAMP + 259200))
    ) {
        require(PG_FUNCTIONS_DIR . '/software_update_check.php');
        software_update_check();
        exit();
    }
}

function pg_panel_software_update($request, $action)
{
    //software update is not software update check.
    //it is action to update software from software_update.php
    //used api because some slow servers connections down, timeout or somethings like this when do this one step.

    // The steps below download a package and unpack it over the codebase.
    // The action sits in the exemption list at the top of api.php, so
    // the general gate does not run for it: ask here for the same thing
    // software_update.php asks at its own door - a signed-in manager with
    // a valid token - before any step is looked at.
    if (!USER_LOGGED_IN) {
        respond(panel_login_refusal());
    }
    $user = validate_user();
    validate_area_access($user, 'manager');
    validate_token();

    // A hosted site's code is replaced by the platform for every site on
    // the account at once, never by one of them.
    if (pg_hosted()) {
        respond(array(
            'status' => 'error',
            'message' => lang('Software updates are managed by the hosting platform.')
        ));
    }

    // The same three steps run for Repair Software (software_repair.php),
    // which writes the channel's current package over the software whether
    // or not it is newer. That replaces executable code on request, so it is
    // an administrator's, like the screen that starts it.
    $repair = !empty($request['repair']);

    if ($repair && ((int) $user['role'] !== 0)) {
        respond(array(
            'status' => 'error',
            'message' => lang('Access denied.')
        ));
    }

    // This feature can take a long time to run for a large site,
    // so increase the allowed execution time for the PHP script.
    pg_ini_set('max_execution_time', '9999');

    $step = isset($request['step']) ? $request['step'] : '';
    if (!in_array($step, array('check', 'download', 'backup', 'replace'), true)) {
        respond(array(
            'status' => 'error',
            'message' => 'Invalid step.'
        ));
    }
    switch ($step) {
        case 'check':
            //check if there is really have a software update, also software_update page check but may user open 2 page and update and update again.
            // now if try software update after an update user get error message and update stop.
            // The caller is software_update.php's script, which shows the
            // message of an error answer in its log box and offers a retry.
            if ($repair) {
                // Refused while update checks are off (the repair asks the
                // same server). A server that offers no release or an older
                // version refuses further down (pg_vendor_release_offer()).
                $checks_enabled = !(defined('SOFTWARE_UPDATE_CHECK') && (SOFTWARE_UPDATE_CHECK === false));

                if (!$checks_enabled) {
                    respond(array(
                        'status' => 'error',
                        'message' => pg_update_repair_checks_off_message()
                    ));
                }
            }

            // The Kodpen API (includes/fn/vendor_api.php): the release is
            // pinned in the session for the steps after this one, which read
            // nothing else, or the answer's own reason ends the update here.
            // With update checks off in data/config.php nothing is asked.
            if (!$repair && defined('SOFTWARE_UPDATE_CHECK') && (SOFTWARE_UPDATE_CHECK != true)) {
                respond(array(
                    'status' => 'error',
                    'message' => lang('There is no update available.')
                ));
            }

            // A run that never finished is written to the Site Log, and what
            // it left goes before the backup needs the disk.
            pg_extract_archive_unfinished(pg_update_run_key(), true);

            $server_error = pg_vendor_update_server_error();

            if ($server_error !== '') {
                respond(array(
                    'status' => 'error',
                    'message' => $server_error
                ));
            }

            $server = pg_update_server_version($repair ? 'repair' : 'update');

            if ($server['error'] === 'curl_missing') {
                respond(array(
                    'status' => 'error',
                    'message' => lang('Software update check could not communicate with the software update server, because cURL is not installed, so it is not known if there is a software update available.')
                ));
            }

            if ($server['error'] === 'curl_error') {
                log_activity(pg_update_check_error_text($server));
                respond(array(
                    'status' => 'error',
                    'message' => lang('No access to the update server.') . pg_curl_tls_hint($server['curl_errno'], true)
                ));
            }

            // An error page names its HTTP status; an answer that holds no
            // release is called invalid, not missing.
            if ($server['error'] !== '') {
                log_activity(pg_update_check_error_text($server));
                respond(array(
                    'status' => 'error',
                    'message' => pg_update_check_error_text($server)
                ));
            }

            $decision = $server['decision'];

            if ($decision['pin'] === null) {
                respond(array(
                    'status' => 'error',
                    'message' => pg_vendor_release_message($decision, VERSION)
                ));
            }

            // The download is written under a name of its own in
            // data/temp/. What an earlier run of this session has of the
            // same release is kept and gone on with.
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/update_download.php');
            $_SESSION['software']['update'] = pg_vendor_update_download_pin($decision['pin'], isset($_SESSION['software']['update']) ? $_SESSION['software']['update'] : null);
            unset($_SESSION['software']['update_ended']);

            respond(array(
                'status' => 'success',
                'message' => pg_vendor_release_message($decision, VERSION)
            ));

            break;
        case 'download':
            // The release the check step pinned: its signed manifest, then
            // its package, each checked before the next is fetched
            // (pg_vendor_update_download()). A call fetches for some seconds
            // and answers done false with the run id while there is more to
            // come; the screen then calls the step again with that id. A
            // refusal deletes the package and forgets the pin; a line that
            // broke leaves both, and the next check goes on with them.
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/update_download.php');

            $download_run = (isset($request['run']) && is_string($request['run'])) ? $request['run'] : '';
            $ended = isset($_SESSION['software']['update_ended']) ? $_SESSION['software']['update_ended'] : null;

            // The run ended in a call whose answer never reached the screen.
            if (($download_run !== '') && is_array($ended) && ($ended['run'] === $download_run)) {
                respond(array(
                    'status' => 'error',
                    'message' => $ended['message']
                ));
            }

            $pin = pg_panel_software_update_pin();

            if (($download_run !== '') && ($download_run !== pg_vendor_update_download_run($pin))) {
                respond(array(
                    'status' => 'error',
                    'message' => lang('The update was not checked in this session. Start the update again.')
                ));
            }

            $download_state = isset($pin['download']) ? $pin['download'] : array();
            unset($pin['download']);

            // Seen by the next call if the server ends this one.
            if (isset($download_state['mode']) && ($download_state['mode'] === 'whole')) {
                $_SESSION['software']['update']['download']['began'] = true;
            }

            pg_ignore_user_abort(true);

            // Every other page of this person would wait for the session
            // until the call is over.
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/session_release.php');
            $held = pg_session_release();

            $download = pg_vendor_update_download($pin, $download_state);

            if (is_array($held)) {
                pg_session_install_open();
                $current = isset($_SESSION['software']['update']['package_file']) ? $_SESSION['software']['update']['package_file'] : '';

                // Started again meanwhile (a gateway gave up on this request
                // and the person pressed the button once more), or signed
                // out: the pin of now stays, this run's package goes.
                if ($current !== $pin['package_file']) {
                    $path = pg_vendor_update_package_path($pin['package_file']);

                    if (is_file($path)) {
                        @unlink($path);
                    }

                    respond(array(
                        'status' => 'error',
                        'message' => lang('The update was not checked in this session. Start the update again.')
                    ));
                }
            }

            if ($download['log'] !== '') {
                log_activity($download['log']);
            }

            if (!$download['ok']) {
                $_SESSION['software']['update_ended'] = array('run' => pg_vendor_update_download_run($pin), 'message' => $download['message']);

                if ($download['keep']) {
                    $_SESSION['software']['update']['download'] = $download['state'];
                } else {
                    pg_vendor_update_forget();
                }

                respond(array(
                    'status' => 'error',
                    'message' => $download['message']
                ));
            }

            if (!$download['done']) {
                // An earlier call still at work writes the state itself.
                if (!$download['busy']) {
                    $_SESSION['software']['update']['download'] = $download['state'];
                }

                respond(array(
                    'status'  => 'success',
                    'done'    => false,
                    'run'     => pg_vendor_update_download_run($pin),
                    'part'    => $download['part'],
                    'wait'    => $download['wait'],
                    'whole'   => $download['whole'],
                    'message' => $download['message']
                ));
            }

            // The verified manifest's git_ref, for the build file the
            // replace step writes.
            $_SESSION['software']['update'] = $download['pin'] + array('download' => $download['state']);

            respond(array(
                'status' => 'success',
                'message' => lang('Files overwriting...')
            ));

            break;

        case 'backup':
            // Step 3: the files the package is about to replace and the
            // database, into data/backups/pre-update-<version>-<time>.zip
            // (pg_update_backup_create()), so Repair Software can roll the
            // files back and the installation screen can restore the
            // database. A backup that cannot be written stops the update
            // before anything is replaced: the operator asked for one. The
            // setting is the way past it.
            //
            // A call works for pg_update_backup_step_seconds() and answers
            // done false with the run id while there is more to do; the
            // screen then calls the step again with that id, so no request
            // runs long enough for a proxy in front of the site to cut it.
            if (!pg_update_backup_enabled()) {
                respond(array(
                    'status' => 'success',
                    'message' => lang('No backup is taken before the update (switched off in the settings). Files overwriting...')
                ));
            }

            // The verified package of the pin.
            $update_package = pg_vendor_update_package_path(pg_panel_software_update_pin()['package_file']);

            $backup_run = isset($request['run']) ? pg_update_backup_run_id($request['run']) : '';

            if (isset($request['run']) && ($backup_run === '')) {
                respond(array(
                    'status' => 'error',
                    'message' => lang('The backup was stopped and cannot go on. Start the update again.')
                ));
            }

            $update_backup = pg_update_backup_create($update_package, $backup_run, pg_update_backup_step_seconds());

            if (!$update_backup['ok']) {
                pg_vendor_update_forget();

                log_activity(lang(array('string' => 'The backup before the software update could not be written: {var:1}', 'vars' => array($update_backup['error']))), $_SESSION['sessionusername']);

                respond(array(
                    'status' => 'error',
                    // The sentence of a full disk says itself to make room.
                    'message' => !empty($update_backup['disk_full'])
                        ? lang(array('string' => 'The backup before the update could not be written: {var:1} Nothing was changed. To update without it, switch off "Back up before updating" under Site Settings › Updates and maintenance › Update Channel.', 'vars' => array($update_backup['error'])))
                        : lang(array('string' => 'The backup before the update could not be written: {var:1} Nothing was changed. Free some disk space and try again, or switch off "Back up before updating" under Site Settings › Updates and maintenance › Update Channel to update without it.', 'vars' => array($update_backup['error'])))
                ));
            }

            if (!$update_backup['done']) {
                respond(array(
                    'status' => 'success',
                    'done' => false,
                    'run' => $update_backup['run'],
                    'message' => $update_backup['progress']
                ));
            }

            if (!empty($update_backup['reused'])) {
                respond(array(
                    'status' => 'success',
                    'message' => lang(array('string' => 'Already backed up before this package today: {var:1}. Files overwriting...', 'vars' => array($update_backup['name'])))
                ));
            }

            log_activity(lang(array('string' => 'Backup taken before the software update: {var:1}', 'vars' => array($update_backup['name']))), $_SESSION['sessionusername']);

            respond(array(
                'status' => 'success',
                'message' => lang(array('string' => 'Backed up to {var:1} ({var:2}). Files overwriting...', 'vars' => array($update_backup['name'], convert_bytes_to_string($update_backup['size'], 1))))
            ));
            break;

        case 'replace':
            //Step 4: replace files.
            define('_PATH', PG_FUNCTIONS_DIR);
            // The pin's package, checked again right before extraction: the
            // size, sha256 and in-ZIP version the download step accepted.
            //
            // A call works for pg_update_replace_step_seconds() and answers
            // done false with the run id while there is more to do; the
            // screen then calls the step again with that id. The state is
            // signed with a secret of this session (pg_update_run_key()).
            $replace_key = pg_update_run_key();
            $replace_run = isset($request['run']) ? pg_extract_archive_run_id($request['run']) : '';

            if (isset($request['run']) && ($replace_run === '')) {
                respond(array(
                    'status' => 'error',
                    'message' => lang('The replacement of the files was stopped and cannot go on. Start again from the beginning.')
                ));
            }

            // The last call finished although its answer was cut.
            $replace_answer = pg_extract_archive_finished($replace_run, $replace_key);

            if ($replace_answer !== null) {
                respond(array(
                    'status' => 'success',
                    'message' => $replace_answer
                ));
            }

            $pin = pg_panel_software_update_pin();
            $recheck = pg_vendor_update_recheck($pin);

            if ($recheck['outcome'] !== 'extract') {
                pg_vendor_update_forget();
                log_activity(pg_vendor_update_security_event($recheck['reason'])
                    ? lang(array('string' => 'software update {var:1} refused as a security event at the replace step: {var:2}.', 'vars' => array($pin['version'], $recheck['reason'])))
                    : lang(array('string' => 'software update {var:1} refused at the replace step: {var:2}.', 'vars' => array($pin['version'], $recheck['reason']))));

                respond(array(
                    'status' => 'error',
                    'message' => pg_vendor_update_refusal_message($recheck['reason'])
                ));
            }

            $filename = pg_vendor_update_package_path($pin['package_file']);

            // Read before the new files can change what counts.
            $installed_build = pg_update_build_read()['build'];

            // Unzip path
            $path = _PATH . "/../";

            // pg_extract_archive() checks archive consistency BEFORE
            // touching anything, unpacks into a staging folder under
            // data/temp and proves it there, refuses to start while a file
            // on disk cannot be replaced (another owner, read-only), moves
            // only the files that differ into place by rename (added files
            // first, entry points last), then proves each with the
            // archive's own size and CRC - not merely that a file of that
            // name exists, which an old copy the server kept would satisfy.
            //
            // The previous code called extractTo() and discarded its
            // return value. Extraction stops at the first entry it cannot
            // write — one locked file, one permission problem, a full disk
            // — and everything after it is silently never created, while
            // the screen reports a successful update. That is why an
            // update could leave files missing and need repairing by hand.
            // From the first file written until the build file names the
            // new build, the hourly integrity check and its alert wait
            // (pg_update_replacing_active()).
            pg_update_replacing_mark();

            $extract = pg_extract_archive($filename, $path, array(
                'seconds' => pg_update_replace_step_seconds(),
                'run'     => $replace_run,
                'key'     => $replace_key,
                'sha256'  => (string) $pin['sha256'],
                'keep'    => true,
            ));

            if ($extract['ok'] && !$extract['done']) {
                respond(array(
                    'status'  => 'success',
                    'done'    => false,
                    'run'     => $extract['run'],
                    'wait'    => $extract['wait'],
                    'part'    => $extract['part'],
                    'message' => $extract['progress']
                ));
            }

            if (!$extract['ok']) {
                // A run refused because of another one leaves the other
                // one's mark.
                if (empty($extract['busy'])) {
                    pg_update_replacing_clear();
                }

                // The next try starts from a check, with a package of its own.
                pg_vendor_update_forget();

                log_activity(lang(array('string' => 'software update extraction failed: {var:1}', 'vars' => array($extract['message'])))
                    . (!empty($extract['missing']) ? ' ' . lang(array('string' => 'Missing: {var:1}', 'vars' => array(implode(', ', array_slice($extract['missing'], 0, 10))))) : '')
                    . (!empty($extract['stale']) ? ' ' . lang(array('string' => 'Not replaced: {var:1}', 'vars' => array(implode(', ', array_slice($extract['stale'], 0, 10))))) : '')
                    . (!empty($extract['blocked']) ? ' ' . lang(array('string' => 'Cannot be replaced: {var:1}', 'vars' => array(implode(', ', array_slice($extract['blocked'], 0, 10))))) : ''));

                $response = array(
                    'status' => 'error',
                    'message' => $extract['message']
                );
                echo encode_json($response);
                exit();
            }

            // A file a rename could not replace (held open on Windows) was
            // copied over its target instead: written in place, as before.
            if (!empty($extract['copied'])) {
                log_activity(lang(array('string' => 'software update: {var:1} file(s) could not be renamed into place and were copied over the old ones', 'vars' => array($extract['copied']))));
            }

            // The package's files are in place: its archive is not reused by
            // the next run with it (a second repair takes its own backup of
            // what is installed now). Not fatal; an unmarked archive only
            // keeps the reuse it had.
            if (!pg_update_backup_mark_replaced(strtolower((string) $pin['sha256']))) {
                log_activity(lang(array('string' => '{var:1} could not be written to disk.', 'vars' => array('data/update_backups.json'))));
            }

            // The bytecode cache still holds the OLD files; dropped here, not
            // left to its own timestamp check (pg_update_clear_opcache()
            // says why). Failure is not fatal - purge_cache.php exists for the
            // hosts that refuse the API - but a cache that says it runs and
            // refuses every attempt is worth a log line, because "I updated
            // and nothing changed" starts here.
            $pg_update_opcache = pg_update_clear_opcache((isset($extract['files']) && is_array($extract['files'])) ? $extract['files'] : array());

            if (!$pg_update_opcache['cleared'] && ($pg_update_opcache['running'] === true)) {
                log_activity(lang('software update: the bytecode cache could not be cleared - run Purge Cache if the update does not take effect'));
            }

            // Another build of the running version, or a repair at it, runs
            // its upgrade steps again; the build file then names what is
            // installed.
            $build_error = pg_vendor_update_record_build($pin, $installed_build);

            if ($build_error !== '') {
                pg_extract_archive_end($extract, null);
                pg_vendor_update_forget();
                pg_update_replacing_clear();
                log_activity(lang(array('string' => 'software update {var:1}: {var:2}', 'vars' => array($pin['version'], $build_error))));
                respond(array(
                    'status' => 'error',
                    'message' => $build_error
                ));
            }

            $query = "DELETE FROM notifications WHERE action = 'software_update'";
            $result = mysqli_query(db::$con, $query) or output_error(lang('Query failed.'));

            // Here, not on a screen opened next: the panel now sends every
            // address to the upgrade screen (pg_vendor_update_finish()).
            pg_vendor_update_finish($pin, $repair);

            // Last: a call killed before this goes on, and records the rest.
            $replace_answer = lang('Success. Being redirected for Upgrade.');
            pg_extract_archive_end($extract, $replace_answer);
            pg_vendor_update_forget();

            //there is no error so update complete.
            //return success json output
            $response = array(
                'status' => 'success',
                'message' => $replace_answer
            );
            echo encode_json($response);
            exit();

            break;

        default:
            //return error json output
            $response = array(
                'status' => 'error',
                'message' => 'Crashed.'
            );
            echo encode_json($response);
            exit();
    }

    exit();
}

/**
 * The release the check step pinned for this session, or the update ends
 * here: the steps after the check read nothing else.
 *
 * @return array
 */
function pg_panel_software_update_pin()
{
    $pin = isset($_SESSION['software']['update']) ? $_SESSION['software']['update'] : null;

    if (!is_array($pin) || (pg_vendor_update_package_path(isset($pin['package_file']) ? $pin['package_file'] : null) === '')) {
        respond(array(
            'status' => 'error',
            'message' => lang('The update was not checked in this session. Start the update again.')
        ));
    }

    return $pin;
}

function pg_panel_software_rollback($request, $action)
{
    // Writes an older version's code over the software, so it is an
    // administrator's, like Repair Software, the screen that offers it. The
    // refusal is JSON, like every answer of this endpoint.
    $user = validate_user();

    if ((int) $user['role'] !== 0) {
        respond(array(
            'status' => 'error',
            'message' => lang('Access denied.')
        ));
    }

    validate_token();

    // A hosted site's code is replaced by the platform, never from one site.
    if (pg_hosted()) {
        respond(array(
            'status' => 'error',
            'message' => lang('Software updates are managed by the hosting platform.')
        ));
    }

    pg_ini_set('max_execution_time', '9999');

    $name = (isset($request['name']) && is_string($request['name'])) ? $request['name'] : '';

    // Works in calls like the replace step: done false with a run id while
    // there is more to do.
    $key = pg_update_run_key();
    $run = isset($request['run']) ? pg_update_backup_run_id($request['run']) : '';

    if (isset($request['run']) && ($run === '')) {
        respond(array(
            'status' => 'error',
            'message' => lang('The rollback was stopped and cannot go on. Start it again.')
        ));
    }

    // The last call finished although its answer was cut.
    $answer = ($run !== '') ? pg_extract_archive_finished('rollback_' . $run, $key) : null;

    if ($answer !== null) {
        respond(array(
            'status' => 'success',
            'message' => $answer
        ));
    }

    $rollback = pg_update_rollback($name, array('seconds' => pg_update_replace_step_seconds(), 'run' => $run, 'key' => $key));

    if ($rollback['ok'] && !$rollback['done']) {
        respond(array(
            'status'  => 'success',
            'done'    => false,
            'run'     => $rollback['run'],
            'wait'    => $rollback['wait'],
            'message' => $rollback['progress']
        ));
    }

    log_activity(
        $rollback['ok']
            ? lang(array('string' => 'Software rolled back to {var:1} from {var:2}.', 'vars' => array($rollback['version'], $name)))
            : lang(array('string' => 'The software could not be rolled back from {var:1}: {var:2}', 'vars' => array($name, $rollback['message']))),
        $_SESSION['sessionusername']
    );

    respond(array(
        'status'  => $rollback['ok'] ? 'success' : 'error',
        'message' => $rollback['message'],
        'version' => $rollback['version'],
    ));
}

<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The last steps of a new installation: what it writes once its versions are
 * done (the site's name, the starter's first-day switches, the new dashboard,
 * the design template's note, the shipping e-mail). They are owed from the
 * moment the site is in place and kept beside the installation's state
 * (data/temp/restore.json), so whichever door finishes the versions runs
 * them, each once: the installing screen, the installer opened again, or the
 * upgrade screen. Loaded by install/index.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// Whether the design template's note waits for a request.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/install_design_cut.php');

// The last steps in the order they run. Pure.
function pg_install_owed_keys()
{
    return array(
        'old_address',
        'lost_key',
        'old_server',
        'secure_mode_off',
        'legal_documents',
        'secure_settings',
        'image_preview',
        'structured_data',
        'site_name',
        'image_cap',
        'webp',
        'scheduled_checks',
        'problem_report',
        'admin_dashboard',
        'new_site_mark',
        'design_template',
        'shipping_mail',
        'metric_units',
        'sample_pictures',
        // The installer's last screen shows the end of its list without scrolling, and this line is read there.
        'search_closed',
        'site_purpose',
        'design_later',
    );
}

// The note the design template's request works from; gone once the template
// is in place (includes/install_design_template.php).
function pg_install_owed_design_note_path()
{
    return PG_FUNCTIONS_DIR . '/data/temp/install_design_template.json';
}

// What the last steps need, written with the state when the site is in
// place. Never the administrator's password: the modern hash is stored by
// the installing request while it holds the form, or by the first sign-in.
// $site_name: pg_install_site_name_values(); $design: null, or the template's
// id, name, starters, look and palette, and whether the site came from the
// baseline; $now: when the site was put in place
// (time() when null).
function pg_install_owed_new($starter_language, $site_name, $user_id, $admin_created, $design, $now = null)
{
    $owed_design = null;

    if (is_array($design) && isset($design['template']) && ((string) $design['template'] !== '')) {
        $owed_design = array(
            'template' => (string) $design['template'],
            'name' => isset($design['name']) ? (string) $design['name'] : '',
            'starters' => isset($design['starters']) ? $design['starters'] : array(),
            'look' => isset($design['look']) ? (string) $design['look'] : '',
            'palette' => isset($design['palette']) ? (string) $design['palette'] : '',
            'baseline' => !empty($design['baseline']),
            'created' => ($now === null) ? time() : (int) $now,
        );
    }

    $site_name = is_array($site_name) ? $site_name : array();

    return array(
        'language' => (string) $starter_language,
        'site_name' => (isset($site_name['title'], $site_name['organization_name'])) ? array('title' => (string) $site_name['title'], 'organization_name' => (string) $site_name['organization_name']) : array(),
        'user_id' => (int) $user_id,
        'admin_created' => (bool) $admin_created,
        'design' => $owed_design,
        // A new site's only, and said here: the state of an installation begun with an older
        // package may still wait when a running site is updated, which is not closed then.
        'search_closed' => ((string) $starter_language !== ''),
        // A new site's only for the same reason: such a site keeps the units it runs with.
        'metric_units' => ((string) $starter_language !== ''),
        'done' => array(),
    );
}

// The language chosen at the installation, kept beside the owed state for the
// checkout legal documents: '' for a restored backup (no content language),
// else the software language posted with the form, or the content's language
// when none was posted. The classic sample site loads the English folder
// whatever the language, so its content language is not the chosen one. Pure.
function pg_install_owed_chosen_language($content_language, $software_language)
{
    $content_language = strtolower(trim((string) $content_language));

    if ($content_language === '') {
        return '';
    }

    $software_language = strtolower(trim((string) $software_language));

    return ($software_language !== '') ? $software_language : $content_language;
}

// The language whose home country the legal documents step falls back on: the
// chosen language, or the content's language for a state kept before it was written; '' for a
// restored backup. Pure.
function pg_install_owed_legal_language($owed)
{
    $content_language = (is_array($owed) && isset($owed['language'])) ? (string) $owed['language'] : '';

    if ($content_language === '') {
        return '';
    }

    if (isset($owed['chosen_language']) && ((string) $owed['chosen_language'] !== '')) {
        return (string) $owed['chosen_language'];
    }

    return $content_language;
}

// The country a new site is in, kept beside the owed state for the checkout
// legal documents: the one named at the installation, else the home country
// of the chosen language, from the function the region is written by; '' for
// a restored backup.
function pg_install_owed_country($owed, $country)
{
    $language = pg_install_owed_legal_language($owed);

    if ($language === '') {
        return '';
    }

    require_once PG_FUNCTIONS_DIR . '/includes/fn/install_region.php';

    return pg_install_region_country($language, $country);
}

// The country the legal documents step and the units step ask with. A state
// kept by an older package has none and takes the home country of its
// language; '' for a restored backup.
function pg_install_owed_legal_country($owed)
{
    return pg_install_owed_country($owed, (is_array($owed) && isset($owed['country'])) ? $owed['country'] : '');
}

// The steps still owed, in order. A restored backup (no starter language) is
// owed only the new dashboard of an administrator the installer created and,
// at another address than its own ('moved'), the note of the old one. With
// a design template the template's own request switches on the shipping
// e-mail. Pure.
function pg_install_owed_pending($owed)
{
    if (!is_array($owed)) {
        return array();
    }

    $starter = (isset($owed['language']) && ((string) $owed['language'] !== ''));

    $done = isset($owed['done']) ? (array) $owed['done'] : array();

    $design = (isset($owed['design']) && is_array($owed['design']));

    $applies = array(
        'old_address' => !$starter && !empty($owed['moved']['hostname']),
        'lost_key' => !$starter && !empty($owed['key_missing']),
        'old_server' => !$starter && !empty($owed['old_server']),
        'secure_mode_off' => !$starter && !empty($owed['secure_mode_off']),
        'legal_documents' => $starter,
        'secure_settings' => $starter,
        'image_preview' => $starter,
        'structured_data' => $starter,
        'site_name' => $starter && !empty($owed['site_name']),
        'image_cap' => $starter,
        'webp' => $starter,
        'scheduled_checks' => $starter,
        'problem_report' => $starter && !empty($owed['answers']['problem_report']),
        'admin_dashboard' => !empty($owed['admin_created']),
        'new_site_mark' => $starter,
        'design_template' => $starter && $design,
        'shipping_mail' => $starter && !$design,
        'metric_units' => $starter && !empty($owed['metric_units']),
        'sample_pictures' => $starter && !empty($owed['baseline']),
        'search_closed' => $starter && !empty($owed['search_closed']),
        'site_purpose' => $starter && isset($owed['answers']['purpose']) && ((string) $owed['answers']['purpose'] !== ''),
        'design_later' => $starter && !$design && !empty($owed['answers']['design_later']),
    );

    $pending = array();

    foreach (pg_install_owed_keys() as $key) {
        if ($applies[$key] && !in_array($key, $done, true)) {
            $pending[] = $key;
        }
    }

    return $pending;
}

// Whether the design template an installation owes is too old to install:
// its request replaces every page and page style the site has, so a site put
// in place more than a day ago (the limit of the template's own note) may
// have been worked on since. A state kept before the date was written is not
// judged. Pure.
function pg_install_owed_design_expired($owed, $now)
{
    if (!is_array($owed) || !isset($owed['design']['created'])) {
        return false;
    }

    return ((int) $now - (int) $owed['design']['created']) > 86400;
}

// Whether the design template's note, written by its step, still waits for
// the template's request: the template is owed until it is in place (the
// request takes the note) or given up after a day; the note having been
// written does not pay it. $note_exists: is_file() of the note. Pure.
function pg_install_owed_note_waits($owed, $note_exists, $now)
{
    if (!$note_exists || !is_array($owed) || !isset($owed['design']['template']) || !isset($owed['done'])) {
        return false;
    }

    return in_array('design_template', (array) $owed['done'], true) && !pg_install_owed_design_expired($owed, $now);
}

// Whether the installation still owes something: a step not run, or a
// design template whose note waits. Its state is kept until it owes nothing.
// Pure.
function pg_install_owed_outstanding($owed, $note_exists, $now)
{
    return (count(pg_install_owed_pending($owed)) > 0) || pg_install_owed_note_waits($owed, $note_exists, $now);
}

// Whether the design template's request, once the template is written, ends
// the installation's state ($state: pg_restore_state_read()): its versions
// are done and every other last step has run. Pure.
function pg_install_owed_settled_by_template($state)
{
    if (!is_array($state) || !isset($state['phase'], $state['owed']) || ($state['phase'] !== 'upgrade') || !is_array($state['owed'])) {
        return false;
    }

    return count(pg_install_owed_pending($state['owed'])) === 0;
}

// Whether this request may send an administrator from the panel to the
// installer, which runs what an installation still owes: a GET of a panel
// screen (a script directly in the software directory, $panel_dir as
// PATH . SOFTWARE_DIRECTORY), never an XHR, a fetch, the API or a site page,
// and once a session ($checked). $role: user_role, 0 is the administrator.
// Pure.
function pg_install_owed_panel_request(array $server, $role, $checked, $panel_dir)
{
    if ($checked || ((string) $role !== '0')) {
        return false;
    }

    if (!isset($server['REQUEST_METHOD']) || ($server['REQUEST_METHOD'] !== 'GET')) {
        return false;
    }

    if (strtolower(isset($server['HTTP_X_REQUESTED_WITH']) ? (string) $server['HTTP_X_REQUESTED_WITH'] : '') === 'xmlhttprequest') {
        return false;
    }

    // A browser says what the answer is for; one that does not is asked for a page.
    if (isset($server['HTTP_SEC_FETCH_DEST']) && ((string) $server['HTTP_SEC_FETCH_DEST'] !== '')) {
        if (strtolower((string) $server['HTTP_SEC_FETCH_DEST']) !== 'document') {
            return false;
        }
    } elseif (stripos(isset($server['HTTP_ACCEPT']) ? (string) $server['HTTP_ACCEPT'] : '', 'text/html') === false) {
        return false;
    }

    $script = isset($server['SCRIPT_NAME']) ? str_replace('\\', '/', (string) $server['SCRIPT_NAME']) : '';

    $slash = strrpos($script, '/');

    if (($slash === false) || (rtrim(substr($script, 0, $slash), '/') !== rtrim((string) $panel_dir, '/'))) {
        return false;
    }

    return !in_array(strtolower(substr($script, $slash + 1)), array('api.php', 'mcp.php', 'index.php'), true);
}

// The last steps to work from once a door holds the lock: those in the state
// on disk ($fresh, pg_restore_state_read()) when it is still this
// installation's ($state), since another door may have run some since this
// request read it; null when the state is gone or belongs to another
// installation, which means the installation was finished elsewhere and a
// copy read earlier must not run its steps again. Pure.
function pg_install_owed_current(array $state, $fresh)
{
    if (!is_array($fresh) || !isset($fresh['id'], $state['id'], $fresh['owed']) || !is_array($fresh['owed']) || ((string) $fresh['id'] !== (string) $state['id'])) {
        return null;
    }

    return $fresh['owed'];
}

// Whether an installation's progress file ($contents, its text) says the run
// was finished: done, and no step failed. A request the web server cut off
// for the browser may have been finished by the server all the same. Pure.
function pg_install_progress_done($contents)
{
    $progress = json_decode((string) $contents, true);

    return is_array($progress) && isset($progress['done']) && ($progress['done'] === true) && empty($progress['error']);
}

// The result of an installation that went on behind a screen whose answer was
// cut: what the run wrote when steps of the update could not do their work,
// else the plain one.
function pg_install_progress_result($contents)
{
    $progress = json_decode((string) $contents, true);

    if (is_array($progress) && isset($progress['undone']) && is_string($progress['undone']) && ($progress['undone'] !== '')) {
        return $progress['undone'];
    }

    return pg_install_ui_cut_done();
}

// Runs one last step on the site's database. Returns array('line' =>
// array(label, detail, state) or null when there is nothing to report,
// 'key' => the design template note's key).
function pg_install_owed_step($key, array $owed)
{
    // Most steps write what this module decides; a door that loads this file alone runs them too.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/install_first_day.php');

    $answer = array('line' => null, 'key' => '');

    $language = (string) $owed['language'];

    $user_id = (int) $owed['user_id'];

    switch ($key) {

        // A backup set up at another address: what is kept outside the site stays the old
        // address's, and General settings says what this copy sends. An older backup has
        // the table both are kept in only now.
        case 'old_address':
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_outside.php');
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_copy.php');
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_address_move.php');
            $here = db_item("SELECT hostname, path FROM config");
            if (is_array($here)) {
                pg_outside_moved($owed['moved']['hostname'], $owed['moved']['path'], $here['hostname'], $here['path']);
                pg_site_copy_note($owed['moved']['hostname'], $owed['moved']['path']);
                pg_address_move_keep($owed['moved']['hostname']);
            }
            break;

        // A backup set up without its key: what the site can make again by itself. The key is
        // read from the file, as the command line's request began before it was written.
        case 'lost_key':
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/encryption_key.php');
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_key_check.php');
            pg_site_key_lost_mend((string) pg_encryption_key_config_key((string) @file_get_contents(PG_FUNCTIONS_DIR . '/data/config.php')));
            break;

        // A backup set up on another server at its own address: both servers may run.
        case 'old_server':
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_outside.php');
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_copy.php');
            pg_site_copy_note_same();
            break;

        // The restore switched Secure Mode off: General settings says so until it is answered.
        case 'secure_mode_off':
            pg_config_text_save('secure_mode_off_by_restore', '1');
            log_activity(lang('The restore turned Secure Mode off, because the server was opened over http.'), '');
            break;

        // The texts, products and addresses of a new site are samples: search engines come in
        // with "Go live", which takes the rule away. Visitors are not kept out.
        case 'search_closed':
            $answer['line'] = pg_install_search_closed_write();
            break;

        // A site in Türkiye asks for the pre-information form and the distance sales
        // contract at checkout from its first day, whatever its language; the upgrade
        // added the switch off.
        case 'legal_documents':
            if (pg_legal_documents_on_for_new_site(pg_install_owed_legal_country($owed)) && install_column_exists('config', 'ecommerce_legal_documents')) {
                db("UPDATE config SET ecommerce_legal_documents = 1");
                $answer['line'] = array(lang('Switched on the pre-information form and the distance sales contract at checkout'), lang('Site Settings › Visitors and privacy › Legal Documents'), 'ok');
            }
            break;

        // The settings a new site is safer with from its first day (pg_install_secure_settings()),
        // over whatever the starter's own row says; the versions added the firewall's columns.
        case 'secure_settings':
            $written = true;
            foreach (pg_install_secure_settings() as $column => $value) {
                if (install_column_exists('config', $column) && !db_q("UPDATE config SET " . $column . " = ?", array((string) $value))) {
                    $written = false;
                }
            }
            $answer['line'] = $written
                ? array(lang('Strong passwords are required, the password hint is off and the firewall watches in monitor mode'), lang('Site Settings › Accounts and sign-in, Firewall and HTTPS'), 'ok')
                : array(lang('The strong password, password hint or firewall setting could not be saved. Check them in Site Settings.'), lang('Site Settings › Accounts and sign-in, Firewall and HTTPS'), 'warning');
            break;

        // Search engines may show a new site's pictures large (max-image-preview:large).
        case 'image_preview':
            if (install_column_exists('config', 'max_image_preview_large')) {
                db("UPDATE config SET max_image_preview_large = 1");
                $answer['line'] = array(lang('Allowed large image previews in search results'), lang('Site Settings › SEO › Search engines'), 'ok');
            }
            break;

        // A new site describes its pages to search engines with JSON-LD from its first day
        // (STRUTURED_DATA); the column's default stays 0 for running sites and backups.
        case 'structured_data':
            if (install_column_exists('config', 'strutured_data')) {
                db("UPDATE config SET strutured_data = 1");
                $answer['line'] = array(lang('Switched on structured data for search engines'), lang('Site Settings › SEO › Structured Data'), 'ok');
            }
            break;

        // The name typed on the Administrator step replaces the starter's.
        case 'site_name':
            if (db_q("UPDATE config SET title = ?, organization_name = ?", array($owed['site_name']['title'], $owed['site_name']['organization_name']))) {
                $answer['line'] = array(lang('Named the site'), $owed['site_name']['title'], 'ok');
            }
            break;

        // Pictures larger than 2560 px are shrunk on upload (pg_image_upload_cap_apply()).
        case 'image_cap':
            if (install_column_exists('config', 'image_upload_max_dimension')) {
                db("UPDATE config SET image_upload_max_dimension = 2560");
                $answer['line'] = array(lang('Pictures larger than 2560 px are shrunk on upload'), lang('Site Settings › Features › Images'), 'ok');
            }
            break;

        // A JPEG or PNG is answered with its WebP copy at its own address (bit 4 of
        // image_derivative_formats) where WebP is offered.
        case 'webp':
            if (install_column_exists('config', 'image_derivative_formats')) {
                db("UPDATE config SET image_derivative_formats = image_derivative_formats | 4 WHERE (image_derivative_formats & 1) = 1");
                $answer['line'] = array(lang('Pictures are sent as WebP at their own address to browsers that read it'), lang('Site Settings › Features › Images'), 'ok');
            }
            break;

        // The search index and the structure and accessibility checks run through the
        // general job (pg_search_audits_new_site_jobs()).
        case 'scheduled_checks':
            if (install_column_exists('config', 'job_dispatch_enabled') && install_column_exists('config', 'job_dispatch')) {
                require_once(PG_FUNCTIONS_DIR . '/includes/fn/search_audits.php');
                $list = pg_search_audits_new_site_list((string) db_value("SELECT job_dispatch FROM config"), pg_search_audits_dispatchable());
                db("UPDATE config SET job_dispatch_enabled = 1, job_dispatch = '" . e($list) . "'");
                $answer['line'] = array(lang('Switched on the scheduled search index, HTML structure and accessibility checks'), lang('Site Settings › Updates and maintenance › Scheduled jobs'), 'ok');
            }
            break;

        // The Summary step's answer, kept in a table the versions have made by now.
        case 'problem_report':
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/install_problem_report.php');
            $answer['line'] = pg_install_problem_report_write($owed['answers']['problem_report']);
            break;

        // The administrator the installer created starts on the new dashboard, where "Set up
        // your site" stands; the switch stays theirs.
        case 'admin_dashboard':
            if (install_column_exists('dashboard_layout', 'enabled')) {
                require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/layout.php');
                pg_dashboard_v2_set_enabled($user_id, true);
            }
            break;

        // Everyone added to a new site starts on the new dashboard (pg_dashboard_v2_enabled()).
        case 'new_site_mark':
            pg_install_players_wait_write();
            pg_booking_settings_start();
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/install_seed.php');
            pg_install_seed_fields_printed_write();
            if (pg_install_mark_new_site(time()) == true) {
                $answer['line'] = array(lang('Everyone starts on the new dashboard'), lang('Each person can switch back on their dashboard'), 'ok');
            }
            break;

        // The template is written by the site itself, in a request of its own that the screen
        // sends with this key (includes/install_design_template.php).
        case 'design_template':
            $design = $owed['design'];
            $answer['key'] = write_install_design_template_note($design['template'], $language, $design['starters'], $user_id, $design['look'], $design['palette'], !empty($design['baseline']));
            $answer['line'] = ($answer['key'] === '')
                ? array(lang('The note for the design template could not be written to data/temp. The site is installed as the starter site.'), '', 'warning')
                : array(lang('Prepared the design template'), $design['name'], 'ok');
            break;

        // A new site shows and takes weights and sizes in the units of its country
        // (pg_site_metric_units()); the columns hold pounds and inches either way, so no
        // sample product changes. The upgrade added pounds and inches.
        case 'metric_units':
            if (install_column_exists('config', 'ecommerce_metric_units')) {
                $metric = pg_install_metric_country(pg_install_owed_legal_country($owed));
                db("UPDATE config SET ecommerce_metric_units = " . ($metric ? 1 : 0));
                $answer['line'] = array($metric ? lang('Weights and sizes are in kilograms and centimetres') : lang('Weights and sizes are in pounds and inches'), lang('Site Settings › Ecommerce › Shipping'), 'ok');
            }
            break;

        // A site from the baseline gets the "Sample pictures" folder in the File Manager
        // (includes/fn/install_samples.php); a picture that cannot be made is left out.
        case 'sample_pictures':
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/install_samples.php');
            $samples = pg_install_samples_write($language, $user_id);
            if ($samples['photos'] > 0) {
                $answer['line'] = array(lang('Added sample pictures to the File Manager'), lang(array('string' => '{var:1}: {var:2} pictures', 'vars' => array($samples['folder'], $samples['photos'] + $samples['posters']))), 'ok');
            }
            break;

        // The customer gets the "Order Shipped" e-mail from the site's first day.
        case 'shipping_mail':
            if (in_array(pg_install_order_shipped_mail($language, $user_id), array('enable', 'add'), true)) {
                $answer['line'] = array(lang('Switched on the shipping e-mail'), lang('My Campaign Profiles'), 'ok');
            }
            break;

        // The Design step's answers (pg_install_first_day_answers()): what the site is
        // for, and the design chosen later in the panel.
        case 'site_purpose':
            $answer['line'] = pg_install_site_purpose_write($owed['answers']['purpose']);
            break;

        case 'design_later':
            $answer['line'] = pg_install_design_later_write(time());
            break;
    }

    return $answer;
}

// Runs the last steps still owed by the installation whose state is $state
// (its 'owed'), each once: a step is written down as done, through $save(),
// the moment it has run, so a request cut in the middle leaves only what it
// had not reached. Two doors at once: the second finds the lock held and runs
// nothing. Without a screen to send the design template's request ($design
// false) that step stays owed. Returns array('lines' => list of array(label,
// detail, state), 'ran' => keys run by this call (the new dashboard has no
// line), 'design_key' => string, 'pending' => keys still owed, 'busy' => bool,
// 'gone' => true when another door had finished the installation and forgotten
// its state, so nothing was run and the state is not written again).
function pg_install_owed_run(array &$state, $save, $design = true)
{
    $answer = array('lines' => array(), 'ran' => array(), 'design_key' => '', 'pending' => array(), 'busy' => false, 'gone' => false);

    $lock = "CONCAT('pg_install_owed_', LEFT(MD5(DATABASE()), 16))";

    if ((string) db_value("SELECT GET_LOCK(" . $lock . ", 0)") !== '1') {
        $answer['busy'] = true;
        $answer['pending'] = pg_install_owed_pending(isset($state['owed']) ? $state['owed'] : null);
        return $answer;
    }

    // Another door may have run some of them since this request read the state, or
    // finished the installation and forgotten it: a copy read before then would run
    // every step again (the design template too) and write the state back.
    $current = pg_install_owed_current($state, pg_restore_state_read());

    if ($current === null) {
        db_value("SELECT RELEASE_LOCK(" . $lock . ")");
        $answer['gone'] = true;
        return $answer;
    }

    $state['owed'] = $current;

    foreach (pg_install_owed_pending(isset($state['owed']) ? $state['owed'] : null) as $key) {
        if (($key === 'design_template') && !$design) {
            continue;
        }

        // Given up, not run: the site stays as it is and the screen says so.
        if (($key === 'design_template') && pg_install_owed_design_expired($state['owed'], time())) {
            $step = array('line' => array(lang('The design template was not installed: the installation was started more than a day ago, and the site may have been changed since.'), $state['owed']['design']['name'], 'warning'), 'key' => '');
        } else {
            $step = pg_install_owed_step($key, $state['owed']);
        }

        $state['owed']['done'][] = $key;

        call_user_func($save);

        $answer['ran'][] = $key;

        if ($step['line'] !== null) {
            $answer['lines'][] = $step['line'];
        }

        if ($step['key'] !== '') {
            $answer['design_key'] = $step['key'];
        }
    }

    // The template was prepared by a request whose answer never reached a screen (it was
    // cut, or its door had no screen): while its note still waits, a door with a screen
    // writes it again, and only the new key opens it.
    if ($design && ($answer['design_key'] === '') && pg_install_owed_note_waits($state['owed'], pg_install_design_waits(pg_install_owed_design_note_path()), time())) {
        $step = pg_install_owed_step('design_template', $state['owed']);

        if ($step['key'] !== '') {
            $answer['lines'][] = $step['line'];
            $answer['design_key'] = $step['key'];
        }
    }

    db_value("SELECT RELEASE_LOCK(" . $lock . ")");

    $answer['pending'] = pg_install_owed_pending($state['owed']);

    return $answer;
}

// The door that finishes the versions of an installation other than its own
// screen (the upgrade screen, the installer opened again by an administrator)
// runs what the installation still owes, once the database is at the
// software's version. Forgets the state when nothing is owed any more (a
// design template's note that still waits is owed), and
// writes the steps into the site's log. Returns pg_install_owed_run()'s
// answer, or null when no installation owes anything.
function pg_install_owed_finish($design = true)
{
    $state = pg_restore_state_read();

    if (!is_array($state) || ($state['phase'] !== 'upgrade') || !isset($state['owed']) || !is_array($state['owed'])) {
        return null;
    }

    // Every step ran: the state goes, unless the design template's note still
    // waits, which a door with a screen writes again below with a new key.
    if (!pg_install_owed_outstanding($state['owed'], pg_install_design_waits(pg_install_owed_design_note_path()), time())) {
        // While the template's request runs, the state is that request's to end.
        if (!is_file(pg_install_owed_design_note_path() . '.running')) {
            pg_restore_state_clear();
        }
        return null;
    }

    $save = function () use (&$state) {
        pg_restore_state_write($state);
    };

    $answer = pg_install_owed_run($state, $save, $design);

    if (!$answer['busy'] && !$answer['gone'] && !pg_install_owed_outstanding($state['owed'], pg_install_design_waits(pg_install_owed_design_note_path()), time())) {
        pg_restore_state_clear();
    }

    $labels = array();

    foreach ($answer['lines'] as $line) {
        $labels[] = $line[0];
    }

    if (count($labels) > 0) {
        log_activity(lang('The last steps of the installation were applied') . ': ' . implode('; ', $labels), function_exists('get_install_log_username') ? get_install_log_username() : '');
    }

    return $answer;
}

// Whether this run of the owed last steps applied any: a step with a line, or
// one without (the new dashboard of a restored backup's administrator).
function pg_install_owed_applied(array $answer)
{
    return (count($answer['lines']) > 0) || !empty($answer['ran']);
}

// Whether the installer opened again shows only the result of the owed last
// steps it ran: true when it applied one, or has a design template to send;
// false when another door held the lock or nothing was applied, and the screen
// stays the existing-site screen.
function pg_install_owed_is_result(array $answer)
{
    return !$answer['busy'] && (pg_install_owed_applied($answer) || ((string) $answer['design_key'] !== ''));
}

// What the installer opened again says once it has run the last steps an
// installation owed: which were applied, and the holder whose key the screen
// sends to install the design template (pg_install_apply_design(), called
// when the screen is ready). On the result screen ($result) it carries the
// screen's one way on, "Go to the control panel".
function pg_install_owed_notice_html(array $answer, $result = false)
{
    $items = '';

    foreach ($answer['lines'] as $line) {
        // A step that could not do its work is marked, not read as one more success.
        $warning = (isset($line[2]) && ($line[2] === 'warning'));

        $items .= ($warning ? '<li class="fg-warning"><i class="bi bi-exclamation-triangle-fill me-1" aria-hidden="true"></i><span class="visually-hidden">' . h(lang('Warning')) . ': </span>' : '<li>')
            . h($line[0]) . (((string) $line[1] !== '') ? ' <span class="fg-secondary">' . h($line[1]) . '</span>' : '') . '</li>';
    }

    if ($answer['busy']) {
        $title = lang('The last steps of the installation are being applied in another window. Refresh this screen in a minute.');
    } elseif (!pg_install_owed_applied($answer)) {
        $title = lang('The installation had nothing left to apply.');
    } else {
        $title = lang('The installation was not finished: its last steps were applied now.');
    }

    $holder = ($answer['design_key'] !== '')
        ? '<div class="d-none" id="pg_design_apply" data-key="' . h($answer['design_key']) . '"></div>'
        : '';

    // While another window holds them nothing is done yet: the notice asks to wait.
    $look = $answer['busy']
        ? array('theme-info', 'bi-hourglass-split')
        : array('theme-success pg-install-done', 'bi-check-circle-fill');

    return '
    <div id="pg_install_owed">
        <div class="alert ' . $look[0] . ' d-flex gap-3 align-items-start mt-5 mb-0">
            <i class="bi ' . $look[1] . '"></i>
            <div class="flex-grow-1">
                <b>' . h($title) . '</b>
                ' . (($items !== '') ? '<ul class="small mt-2 mb-0">' . $items . '</ul>' : '') . '
                ' . ($result ? '<div class="d-flex gap-3 flex-wrap mt-3" id="pg_install_result"><a class="pg-button pg-button-fill" href="../welcome.php"><i class="bi bi-arrow-right" aria-hidden="true"></i>' . h(lang('Go to the control panel')) . '</a></div>' : '') . '
            </div>
        </div>
        ' . $holder . '
    </div>';
}

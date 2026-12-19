<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Security Scan's rules on accounts and settings: a new Administrator or
 * Designer account (made, or raised to the role), a new application key, a core folder anyone on the
 * server may write to, risky PHP settings and the PHP security fixes
 * (PHP2Shell) that System Status checks. Each rule turns what it reads into
 * sightings of the finding model (includes/fn/security_scan.php); the scan
 * merges them and only reads, so nothing here changes an account, a key, a
 * folder or a setting.
 *
 * The rules are pure functions of the rows and the environment they are
 * given; pg_security_accounts_scan() reads both and is what the scan runs.
 * A finding's detail is JSON facts, never a sentence: the reason is drawn
 * in the reader's language by pg_security_accounts_reason().
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// An account or a key is new for this long after it was made. A finding
// nobody acted on turns gone after it; Ignore keeps it out of the way sooner.
define('PG_SECURITY_NEW_WINDOW', 30 * 86400);

// The config_text row that keeps the role of every Administrator and
// Designer and when the scan first saw it: user id => role and since. Ids,
// roles and times only, no name or address. It lets the scan tell an old
// account raised to one of the two roles, which user_created cannot show.
define('PG_SECURITY_STAFF_ROLES_STATE', 'security_scan_staff_roles');

// The config_text row that keeps the web server's PHP settings and version
// as the last web run read them, for a run of the scheduled task on the
// command line, whose PHP may be another (pg_security_php_env_choose()).
define('PG_SECURITY_WEB_PHP_STATE', 'security_scan_web_php');

/**
 * The kinds this module reports.
 *
 * @return array
 */
function pg_security_accounts_kinds()
{
    return array(
        'account_new_admin',
        'account_new_designer',
        'api_key_new',
        'core_folder_writable',
        'php_allow_url_include',
        'php_display_errors',
        'php_security_fixes',
        'system_info_public',
    );
}

/**
 * The place of a server setting: "setting:<name>". The software folder
 * itself is the setting "software_folder", since a path place cannot name it.
 *
 * @param string $name
 * @return string
 */
function pg_security_place_setting($name)
{
    if (!is_string($name) || (preg_match('/^[a-z][a-z0-9_]{0,39}$/', $name) !== 1)) {
        return '';
    }

    return 'setting:' . $name;
}

/**
 * Sightings for new staff accounts and new application keys.
 *
 * $users are user rows (user_id, user_role, user_created); an Administrator
 * (0) or Designer (1) made inside the window is a finding. An account whose
 * creation time is unknown (0, made before the column) is not new.
 * $apps are api_apps rows (id, name, kind, status, created_timestamp); an
 * active 'server' application, the kind that carries a key and a secret,
 * made inside the window is a finding. Device and OAuth applications are
 * made by a person's own sign-in and are listed on their own screens.
 *
 * @param array $users
 * @param array $apps
 * @param int $now
 * @return array Sightings
 */
function pg_security_accounts_sightings(array $users, array $apps, $now)
{
    $now = (int) $now;
    $sightings = array();

    foreach ($users as $user) {
        $created = isset($user['user_created']) ? (int) $user['user_created'] : 0;
        $role = isset($user['user_role']) ? (string) $user['user_role'] : '';

        if (($created <= 0) || ($created < $now - PG_SECURITY_NEW_WINDOW) || (($role !== '0') && ($role !== '1'))) {
            continue;
        }

        $sighting = pg_security_sighting(
            ($role === '0') ? 'account_new_admin' : 'account_new_designer',
            pg_security_place_record('user', isset($user['user_id']) ? (string) $user['user_id'] : ''),
            ($role === '0') ? PG_SECURITY_SEVERITY_HIGH : PG_SECURITY_SEVERITY_MEDIUM,
            json_encode(array('created' => $created))
        );

        if ($sighting !== null) {
            $sightings[] = $sighting;
        }
    }

    foreach ($apps as $app) {
        $created = isset($app['created_timestamp']) ? (int) $app['created_timestamp'] : 0;

        if (($created <= 0) || ($created < $now - PG_SECURITY_NEW_WINDOW)
            || !isset($app['kind'], $app['status']) || ($app['kind'] !== 'server') || ($app['status'] !== 'active')) {
            continue;
        }

        $sighting = pg_security_sighting(
            'api_key_new',
            pg_security_place_record('api_app', isset($app['id']) ? (string) $app['id'] : ''),
            PG_SECURITY_SEVERITY_MEDIUM,
            json_encode(array('created' => $created, 'name' => isset($app['name']) ? (string) $app['name'] : ''))
        );

        if ($sighting !== null) {
            $sightings[] = $sighting;
        }
    }

    return $sightings;
}

/**
 * How many application keys were made inside the window: the apps the
 * api_key_new rule would see. An info kind (pg_security_info_kinds()), so
 * the number is said in one info line, never counted as a problem.
 *
 * @param array $apps api_apps rows, as pg_security_accounts_sightings() reads them
 * @param int $now
 * @return int
 */
function pg_security_new_key_count(array $apps, $now)
{
    return count(pg_security_accounts_sightings(array(), $apps, $now));
}

/**
 * The info line for new application keys, in the reader's language; '' for
 * none.
 *
 * @param int $count pg_security_new_key_count()
 * @return string
 */
function pg_security_new_key_line($count)
{
    $count = (int) $count;

    if ($count < 1) {
        return '';
    }

    return ($count === 1)
        ? lang('1 application key was created in the last 30 days')
        : lang(array('string' => '{var:1} application keys were created in the last 30 days', 'vars' => $count));
}

/**
 * The new application keys now, read from api_apps.
 *
 * @param int $now
 * @return int
 */
function pg_security_new_key_count_now($now)
{
    if (!pg_schema_has('api_apps', 'kind')) {
        return 0;
    }

    $apps = db_items("SELECT id, name, kind, status, created_timestamp FROM api_apps WHERE (kind = 'server') AND (status = 'active') AND (created_timestamp >= '" . (int) ((int) $now - PG_SECURITY_NEW_WINDOW) . "')");

    return pg_security_new_key_count(is_array($apps) ? $apps : array(), $now);
}

/**
 * The stored staff role map from its config_text value: null when there is
 * no row yet (the first run), else user id => role (0 or 1) and since.
 *
 * @param string $text
 * @return array|null
 */
function pg_security_staff_roles_decode($text)
{
    $text = (string) $text;

    if ($text === '') {
        return null;
    }

    $stored = json_decode($text, true);

    return is_array($stored) ? $stored : null;
}

/**
 * The staff role map as its config_text value; always a JSON object, so an
 * empty map is still a row and the next run is not taken for the first.
 * $run, the time of the run that stores it, goes in under the key 'run'
 * (never a user id), so the next run can tell an account made since.
 *
 * @param array $map
 * @param int $run
 * @return string
 */
function pg_security_staff_roles_encode(array $map, $run = 0)
{
    if ((int) $run > 0) {
        $map['run'] = (int) $run;
    }

    return (string) json_encode($map, JSON_FORCE_OBJECT);
}

/**
 * The time of the run that stored the map; 0 before the first run or for a
 * map stored before the time was kept.
 *
 * @param array|null $stored
 * @return int
 */
function pg_security_staff_roles_last_run($stored)
{
    return (is_array($stored) && isset($stored['run']) && is_int($stored['run']) && ($stored['run'] > 0)) ? $stored['run'] : 0;
}

/**
 * Follow the Administrator (0) and Designer (1) roles from one scan to the
 * next. $users are user rows (user_id, user_role, user_created); rows of
 * another role are left out. $stored is the map of the last run, or null
 * before the first one.
 *
 * - No stored map: every account is stored with since 0, known and never
 *   new, so the first scan reports nobody by this rule.
 * - An id the map does not hold, or a Designer now an Administrator: since
 *   is now. An id the map does not hold whose user_created is inside the
 *   window and after the last run was made with its role: since is its
 *   creation, so the raise never outlasts the creation rule's sighting (a
 *   scan a day after the account would otherwise report it "raised" for a
 *   day after the window, and open an ignored finding again). The same
 *   role, or an Administrator lowered to Designer, keeps its since. An id no longer of role 0 or 1 is dropped, so a later raise
 *   is seen again.
 * - A since inside PG_SECURITY_NEW_WINDOW is a sighting of the account's
 *   kind at user:<id>, with the time in 'raised', unless user_created
 *   inside the window already gives the account's sighting.
 *
 * @param array $users
 * @param array|null $stored
 * @param int $now
 * @return array sightings (array), map (the map to store)
 */
function pg_security_staff_roles_track(array $users, $stored, $now)
{
    $now = (int) $now;
    $first = !is_array($stored);
    $last_run = pg_security_staff_roles_last_run($stored);
    $map = array();
    $sightings = array();

    foreach ($users as $user) {
        $role = isset($user['user_role']) ? (string) $user['user_role'] : '';
        $id = isset($user['user_id']) ? (string) $user['user_id'] : '';

        if ((($role !== '0') && ($role !== '1')) || (preg_match('/^[1-9][0-9]{0,19}$/', $id) !== 1)) {
            continue;
        }

        $role = (int) $role;
        $before = (!$first && isset($stored[$id]) && is_array($stored[$id])) ? $stored[$id] : null;
        $created = isset($user['user_created']) ? (int) $user['user_created'] : 0;

        if ($first) {
            $since = 0;
        } elseif (($before === null) || !isset($before['role'], $before['since'])) {
            $made_since_last_run = ($last_run > 0) && ($created > $last_run) && ($created <= $now)
                && ($created >= $now - PG_SECURITY_NEW_WINDOW);
            $since = $made_since_last_run ? $created : $now;
        } elseif (((int) $before['role'] === 1) && ($role === 0)) {
            $since = $now;
        } else {
            $since = (int) $before['since'];
        }

        $map[$id] = array('role' => $role, 'since' => $since);

        if (($since <= 0) || ($since < $now - PG_SECURITY_NEW_WINDOW)
            || (($created > 0) && ($created >= $now - PG_SECURITY_NEW_WINDOW))) {
            continue;
        }

        $sighting = pg_security_sighting(
            ($role === 0) ? 'account_new_admin' : 'account_new_designer',
            pg_security_place_record('user', $id),
            ($role === 0) ? PG_SECURITY_SEVERITY_HIGH : PG_SECURITY_SEVERITY_MEDIUM,
            json_encode(array('raised' => $since))
        );

        if ($sighting !== null) {
            $sightings[] = $sighting;
        }
    }

    return array('sightings' => $sightings, 'map' => $map);
}

/**
 * Is a boolean ini value on, as PHP reads it? 'On', 'yes' or 'true' in any
 * case, or a number other than 0 ('1', and '2' as an .htaccess php_value may
 * leave it); false for a setting PHP does not know.
 *
 * @param mixed $value
 * @return bool
 */
function pg_security_ini_on($value)
{
    if (!is_string($value)) {
        return false;
    }

    $value = strtolower(trim($value));

    return in_array($value, array('on', 'yes', 'true'), true) || ((int) $value !== 0);
}

/**
 * Does display_errors send errors to the page? PHP reads 'On', 'yes',
 * 'true' and 'stdout' as the page, 'stderr' (or 2) as the error stream, and
 * any other number but 0 as the page.
 *
 * @param mixed $value
 * @return bool
 */
function pg_security_display_errors_on($value)
{
    if (!is_string($value)) {
        return false;
    }

    $value = strtolower(trim($value));

    if (in_array($value, array('on', 'yes', 'true', 'stdout'), true)) {
        return true;
    }

    $mode = (int) $value;

    return ($mode !== 0) && ($mode !== 2);
}

/**
 * May anyone on the server write to a folder with this mode (the "others"
 * write bit)? false for a mode that could not be read.
 *
 * @param mixed $mode
 * @return bool
 */
function pg_security_mode_world_writable($mode)
{
    return is_int($mode) && (($mode & 0002) === 0002);
}

/**
 * Sightings for the server's settings, from the environment
 * pg_security_settings_env() reads:
 * - 'windows': no mode bits to read, so the folder rule is skipped.
 * - 'folders': core folder path ('' for the software folder) => its mode, or
 *   false when unreadable. A folder others may write to lets any account or
 *   site on the server change the code. The owner's own write access is not
 *   a finding: the update needs it.
 * - 'allow_url_include': on lets an include run code from another host.
 * - 'display_errors': on (not 'stderr') shows paths and queries to visitors.
 * - 'php_version', 'php2shell' and 'php2shell_fixed_in': pg_php2shell_status()
 *   read as System Status reads it; missing is critical, unknown medium, and
 *   likely_fixed passes as it does there.
 * - 'system_info_public': the System Info page is open to everybody
 *   (pg_system_info_public()); critical, as it hands any visitor the server's
 *   versions, paths and PHP settings. "Turn it off" on the row closes it.
 *
 * @param array $env
 * @return array Sightings
 */
function pg_security_settings_sightings(array $env)
{
    $sightings = array();

    if (empty($env['windows']) && isset($env['folders']) && is_array($env['folders'])) {
        foreach ($env['folders'] as $folder => $mode) {
            if (!pg_security_mode_world_writable($mode)) {
                continue;
            }

            $folder = (string) $folder;
            $sightings[] = pg_security_sighting(
                'core_folder_writable',
                ($folder === '') ? pg_security_place_setting('software_folder') : pg_security_place_path($folder),
                PG_SECURITY_SEVERITY_HIGH,
                json_encode(array('mode' => sprintf('%04o', $mode & 07777)))
            );
        }
    }

    if (isset($env['allow_url_include']) && pg_security_ini_on($env['allow_url_include'])) {
        $sightings[] = pg_security_sighting('php_allow_url_include', pg_security_place_setting('allow_url_include'), PG_SECURITY_SEVERITY_HIGH, '{}');
    }

    if (isset($env['display_errors']) && pg_security_display_errors_on($env['display_errors'])) {
        $sightings[] = pg_security_sighting('php_display_errors', pg_security_place_setting('display_errors'), PG_SECURITY_SEVERITY_LOW, '{}');
    }

    if (!empty($env['system_info_public'])) {
        $sightings[] = pg_security_sighting('system_info_public', pg_security_place_setting('system_info_public'), PG_SECURITY_SEVERITY_CRITICAL, '{}');
    }

    $state = isset($env['php2shell']) ? (string) $env['php2shell'] : '';

    if (($state === 'missing') || ($state === 'unknown')) {
        $sightings[] = pg_security_sighting(
            'php_security_fixes',
            pg_security_place_setting('php_version'),
            ($state === 'missing') ? PG_SECURITY_SEVERITY_CRITICAL : PG_SECURITY_SEVERITY_MEDIUM,
            json_encode(array(
                'version' => isset($env['php_version']) ? (string) $env['php_version'] : '',
                'state' => $state,
                'fixed_in' => isset($env['php2shell_fixed_in']) ? (string) $env['php2shell_fixed_in'] : '',
            ))
        );
    }

    return array_values(array_filter($sightings));
}

/**
 * The core folders the folder rule looks at, relative to the software
 * folder: the software folder itself ('') and the code folders below it.
 * The upload folders and data/ must be writable and are not code.
 *
 * @return array
 */
function pg_security_core_folders()
{
    return array('', 'includes', 'includes/fn', 'includes/api', 'includes/migrations', 'install', 'assets');
}

/**
 * The PHP settings and version the settings rule reads, as this process's
 * PHP has them.
 *
 * @return array
 */
function pg_security_php_env_live()
{
    $status = pg_php2shell_status(PHP_VERSION, pg_php_build_time());

    return array(
        'allow_url_include' => ini_get('allow_url_include'),  // phpcs:ignore PHPCompatibility.IniDirectives.RemovedIniDirectives.allow_url_includeDeprecated -- read to report it on; ini_get() answers false where PHP no longer knows it
        'display_errors' => ini_get('display_errors'),
        'php_version' => PHP_VERSION,
        'php2shell' => $status['state'],
        'php2shell_fixed_in' => $status['fixed_in'],
    );
}

/**
 * Which PHP the settings rule judges. The site is served by the web
 * server's PHP; the scheduled task often runs another one on the command
 * line (`php job.php`), with its own version, build and php.ini. A web run
 * reads its own PHP and keeps it in the config_text row
 * PG_SECURITY_WEB_PHP_STATE; a command-line run judges that kept copy, and
 * none at all before the first web run (Scan now, or the job opened by hand).
 *
 * @param bool $cli The run is on the command line
 * @param array $live pg_security_php_env_live()
 * @param string $stored_text The kept copy, '' for none
 * @return array env (the PHP keys of the settings environment, or none),
 *               save (the text to keep, or null for no write)
 */
function pg_security_php_env_choose($cli, array $live, $stored_text)
{
    $keys = array('allow_url_include', 'display_errors', 'php_version', 'php2shell', 'php2shell_fixed_in');
    $stored = json_decode((string) $stored_text, true);
    $kept = array();

    if (is_array($stored)) {
        foreach ($keys as $key) {
            if (!array_key_exists($key, $stored) || (!is_string($stored[$key]) && ($stored[$key] !== false))) {
                $kept = array();
                break;
            }

            $kept[$key] = $stored[$key];
        }
    }

    if ($cli) {
        return array('env' => $kept, 'save' => null);
    }

    $env = array();

    foreach ($keys as $key) {
        $env[$key] = array_key_exists($key, $live) ? $live[$key] : false;
    }

    return array('env' => $env, 'save' => ($env === $kept) ? null : (string) json_encode($env));
}

/**
 * The environment the settings rule reads, from this server.
 *
 * @return array
 */
function pg_security_settings_env()
{
    $folders = array();

    foreach (pg_security_core_folders() as $folder) {
        $path = rtrim(PG_FUNCTIONS_DIR . '/' . $folder, '/');
        $mode = is_dir($path) ? @fileperms($path) : false;
        $folders[$folder] = is_int($mode) ? $mode : false;
    }

    $php = pg_security_php_env_choose(PHP_SAPI === 'cli', pg_security_php_env_live(), pg_config_text(PG_SECURITY_WEB_PHP_STATE));

    if ($php['save'] !== null) {
        pg_config_text_save(PG_SECURITY_WEB_PHP_STATE, $php['save']);
    }

    return array_merge($php['env'], array(
        'windows' => (DIRECTORY_SEPARATOR === '\\'),
        'folders' => $folders,
        'system_info_public' => function_exists('pg_system_info_public') && pg_system_info_public(),
    ));
}

/**
 * Every sighting of this module's rules on this site, for a full scan. The
 * accounts and keys are read without any person's data: role and creation
 * time only, and an application's name. The site is only read; the staff
 * role map (PG_SECURITY_STAFF_ROLES_STATE) is the scan's own state and is
 * saved here, so this runs once per joined run, in its accounts step.
 *
 * @param int $now
 * @return array Sightings
 */
function pg_security_accounts_scan($now)
{
    $users = array();
    $apps = array();

    $raised = array();

    if (pg_schema_has('user', 'user_created')) {
        $users = db_items("SELECT user_id, user_role, user_created FROM user WHERE user_role IN ('0', '1')");
        $users = is_array($users) ? $users : array();

        // The role map is this rule's own state, kept from run to run.
        $track = pg_security_staff_roles_track($users, pg_security_staff_roles_decode(pg_config_text(PG_SECURITY_STAFF_ROLES_STATE)), $now);
        $raised = $track['sightings'];
        pg_config_text_save(PG_SECURITY_STAFF_ROLES_STATE, pg_security_staff_roles_encode($track['map'], $now));
    }

    if (pg_schema_has('api_apps', 'kind')) {
        $apps = db_items("SELECT id, name, kind, status, created_timestamp FROM api_apps WHERE (kind = 'server') AND (status = 'active') AND (created_timestamp >= '" . (int) ((int) $now - PG_SECURITY_NEW_WINDOW) . "')");
    }

    return array_merge(
        pg_security_accounts_sightings($users, is_array($apps) ? $apps : array(), $now),
        $raised,
        pg_security_settings_sightings(pg_security_settings_env())
    );
}

/**
 * The reason of a finding of this module in the reader's language, as plain
 * text (the screen escapes it). '' for a kind of another module.
 *
 * @param string $kind
 * @param string $detail The finding's JSON detail
 * @return string
 */
function pg_security_accounts_reason($kind, $detail)
{
    $facts = json_decode((string) $detail, true);
    $facts = is_array($facts) ? $facts : array();
    $created = isset($facts['created']) ? date('Y-m-d', (int) $facts['created']) : '';

    if (isset($facts['raised']) && (($kind === 'account_new_admin') || ($kind === 'account_new_designer'))) {
        $text = ($kind === 'account_new_admin')
            ? lang('An account became an Administrator; the scan first saw it on {date}.')
            : lang('An account became a Designer; the scan first saw it on {date}.');

        return str_replace('{date}', date('Y-m-d', (int) $facts['raised']), $text);
    }

    switch ($kind) {
        case 'account_new_admin':
            return str_replace('{date}', $created, lang('An Administrator account was created on {date}.'));
        case 'account_new_designer':
            return str_replace('{date}', $created, lang('A Designer account was created on {date}.'));
        case 'api_key_new':
            return str_replace(
                array('{name}', '{date}'),
                array(isset($facts['name']) ? (string) $facts['name'] : '', $created),
                lang('The application key "{name}" was created on {date}.')
            );
        case 'core_folder_writable':
            return str_replace('{mode}', isset($facts['mode']) ? (string) $facts['mode'] : '', lang('Anyone on the server may write to this software folder (permissions {mode}).'));
        case 'php_allow_url_include':
            return lang('PHP\'s allow_url_include is on: an include can run code from another host.');
        case 'php_display_errors':
            return lang('PHP\'s display_errors is on: error messages show paths and queries to visitors.');
        case 'system_info_public':
            return lang('The System Info page is open to everybody: any visitor reads the server\'s software versions, folders and PHP settings.');
        case 'php_security_fixes':
            $text = (isset($facts['state']) && ($facts['state'] === 'missing'))
                ? lang('PHP {version} lacks the PHP2Shell security fixes (in {fixed} and later).')
                : lang('It cannot be told whether PHP {version} has the PHP2Shell security fixes (in {fixed} and later).');

            return str_replace(
                array('{version}', '{fixed}'),
                array(isset($facts['version']) ? (string) $facts['version'] : '', isset($facts['fixed_in']) ? (string) $facts['fixed_in'] : ''),
                $text
            );
    }

    return '';
}

/**
 * What to do about a finding of this module, in the reader's language. ''
 * for a kind of another module. A staff account raised to its role (detail
 * 'raised') gets its own advice.
 *
 * @param string $kind
 * @param string $detail The finding's JSON detail
 * @return string
 */
function pg_security_accounts_advice($kind, $detail = '')
{
    $facts = json_decode((string) $detail, true);

    if (is_array($facts) && isset($facts['raised']) && (($kind === 'account_new_admin') || ($kind === 'account_new_designer'))) {
        return lang('If nobody on your team gave this account its role, lower it, change the passwords of the other staff accounts and look at the Site Log.');
    }

    switch ($kind) {
        case 'account_new_admin':
        case 'account_new_designer':
            return lang('If nobody on your team made this account, disable it, change the passwords of the other staff accounts and look at the Site Log.');
        case 'api_key_new':
            return lang('If nobody on your team made this key, revoke it on Application Access.');
        case 'core_folder_writable':
            return lang('Ask your host to remove the write permission for others from this folder (for example 755).');
        case 'php_allow_url_include':
            return lang('Ask your host to turn allow_url_include off.');
        case 'php_display_errors':
            return lang('Ask your host to turn display_errors off; errors still go to the error log.');
        case 'system_info_public':
            return lang('Turn it off: only a signed-in Administrator then opens the page.');
        case 'php_security_fixes':
            return lang('Ask your host to update PHP; System Status shows the details under PHP Security Fixes.');
    }

    return '';
}

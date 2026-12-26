<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The file scan of the Security Scan (2026.11.0): a resumable walk of the
 * software folder and the upload folders that reports, as findings
 * (includes/fn/security_scan.php):
 *
 *   - file_php_unknown        a PHP file the release does not carry
 *   - file_php_retired        such a file at a place an earlier release
 *                             carried, on the Cleanup tool's list
 *                             (pg_clean_up_file_list())
 *   - file_upload_executable  a name in the upload folders the server may run
 *                             (.php, .phtml, .phar, a double extension)
 *   - file_picture_php        PHP tags inside a picture in the upload folders
 *   - file_server_config      a new or changed .htaccess / .user.ini
 *   - file_shell_mark         a known web shell mark (eval of decoded text,
 *                             assert of a request value ...) in a PHP file
 *                             outside the release reference
 *
 * The scan only reads: it never deletes, moves or blocks a file. It runs from
 * the scheduled task inside a time budget and carries on where it stopped
 * (security_scan_job.php). Everything above the "Disk and database" line is
 * pure.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The config_text row that keeps the file scan's run: its cursor, the last
// finished run and the server-config baseline.
define('PG_SECURITY_FILES_STATE', 'security_scan_files');

// A content check reads at most this much of one file, in chunks.
define('PG_SECURITY_FILES_READ_MAX', 32 * 1048576);

// One read of a content check. fread() sets aside the whole length before it
// reads, so a large chunk costs every small picture of the walk that much
// (1 MB took about 170 microseconds a file in a large, fragmented heap).
define('PG_SECURITY_FILES_READ_CHUNK', 65536);

/**
 * How many of the files a release tree lists may be missing or differ on
 * disk while the tree still counts as this build's reference: a hand fix
 * touches a few files, another build differs in dozens.
 */
define('PG_SECURITY_REFERENCE_MISMATCH_MAX', 10);

/**
 * The rules of the file scan: kind => severity.
 *
 * @return array<string, int>
 */
function pg_security_file_kinds()
{
    return array(
        'file_php_unknown' => PG_SECURITY_SEVERITY_HIGH,
        'file_php_retired' => PG_SECURITY_SEVERITY_MEDIUM,
        'file_upload_executable' => PG_SECURITY_SEVERITY_CRITICAL,
        'file_picture_php' => PG_SECURITY_SEVERITY_HIGH,
        'file_server_config' => PG_SECURITY_SEVERITY_MEDIUM,
        'file_shell_mark' => PG_SECURITY_SEVERITY_CRITICAL,
    );
}

/**
 * The reason of a file rule in words, for the screen.
 *
 * @param string $kind
 * @return string
 */
function pg_security_file_reason($kind)
{
    switch ((string) $kind) {
        case 'file_php_unknown':
            return lang('A PHP file the release does not carry.');
        case 'file_php_retired':
            return lang('A file of an earlier version that this version no longer uses.');
        case 'file_upload_executable':
            return lang('A file in the upload folders whose name lets the server run it.');
        case 'file_picture_php':
            return lang('A picture with PHP code inside.');
        case 'file_server_config':
            return lang('A server settings file (.htaccess or .user.ini) was added or changed.');
        case 'file_shell_mark':
            return lang('A PHP file outside the release with the mark of a web shell.');
    }

    return '';
}

/**
 * What to do about a file finding, in words, for the screen.
 *
 * @param string $kind
 * @return string
 */
function pg_security_file_advice($kind)
{
    switch ((string) $kind) {
        case 'file_php_unknown':
            return lang('If nobody on your team put this file here, quarantine it and change the passwords of the staff and hosting accounts.');
        case 'file_php_retired':
            return lang('The update leaves the files of earlier versions in place. Delete them with Clean Up in the Tools row, or quarantine this one.');
        case 'file_upload_executable':
            return lang('Uploads never need a name the server can run: quarantine the file, then look at who uploaded it.');
        case 'file_picture_php':
            return lang('A real picture never holds PHP code: quarantine the file.');
        case 'file_server_config':
            return lang('Compare the file with what your team or host set. If nobody changed it, put back the earlier copy; if the change is expected, ignore this finding.');
        case 'file_shell_mark':
            return lang('Quarantine the file at once, change every password of the site and the hosting account, and ask your host to look for other changed files.');
    }

    return '';
}

/**
 * The extensions PHP may run a file under, whatever handler a host mapped.
 *
 * @return string[]
 */
function pg_security_php_extensions()
{
    return array('php', 'php2', 'php3', 'php4', 'php5', 'php6', 'php7', 'php8', 'phps', 'phtml', 'phtm', 'phar', 'pht', 'phpt', 'hphp', 'ctp');
}

/**
 * The extensions read as pictures.
 *
 * @return string[]
 */
function pg_security_picture_extensions()
{
    return array('jpg', 'jpeg', 'jpe', 'png', 'gif', 'webp', 'avif', 'bmp', 'ico', 'svg', 'tif', 'tiff', 'heic');
}

/**
 * The last segment of a place, lower case.
 *
 * @param string $place
 * @return string
 */
function pg_security_file_name($place)
{
    $place = (string) $place;
    $slash = strrpos($place, '/');

    return strtolower(($slash === false) ? $place : substr($place, $slash + 1));
}

/**
 * The last extension of a name, lower case, '' when it has none.
 *
 * @param string $name
 * @return string
 */
function pg_security_file_extension($name)
{
    $name = pg_security_file_name($name);
    $dot = strrpos($name, '.');

    return (($dot === false) || ($dot === 0)) ? '' : substr($name, $dot + 1);
}

/**
 * Does a name end in an extension PHP runs?
 *
 * @param string $name
 * @return bool
 */
function pg_security_name_is_php($name)
{
    return in_array(pg_security_file_extension($name), pg_security_php_extensions(), true);
}

/**
 * The PHP extension a name carries anywhere after its first segment
 * ("shell.php", "shell.php.jpg", "a.PHTML"), '' when none. Apache's
 * AddHandler runs "shell.php.jpg" as PHP, so any segment counts.
 *
 * @param string $name
 * @return string
 */
function pg_security_name_executable($name)
{
    $parts = explode('.', pg_security_file_name($name));

    array_shift($parts);

    foreach ($parts as $part) {
        if (in_array($part, pg_security_php_extensions(), true)) {
            return $part;
        }
    }

    return '';
}

/**
 * Is this a picture by its last extension?
 *
 * @param string $name
 * @return bool
 */
function pg_security_name_is_picture($name)
{
    return in_array(pg_security_file_extension($name), pg_security_picture_extensions(), true);
}

/**
 * Is this a server settings file (.htaccess, .user.ini)?
 *
 * @param string $name
 * @return bool
 */
function pg_security_name_is_server_config($name)
{
    return in_array(pg_security_file_name($name), array('.htaccess', '.user.ini'), true);
}

/**
 * The PHP files the release carries outside what the integrity reference
 * covers (the root files and includes/): they are compared by place.
 *
 * @return string[]
 */
function pg_security_php_shipped_outside_reference()
{
    return array(
        'data/config.php',
        'data/config(default).php',
        'install/index.php',
    );
}

/**
 * Is a PHP place outside the reference's scope one this software puts there:
 * a file the release ships (pg_security_php_shipped_outside_reference()),
 * the compiled language cache, data/temp/lang_<code>.php
 * (pg_lang_cache_path()), the new config.php while it is written,
 * data/config.tmp<uniqid>.php (pg_write_config_file()), or a generated data
 * file (pg_security_php_generated_kind()), which passes only with the
 * content pg_security_php_generated_content_known() accepts.
 *
 * @param string $place
 * @return bool
 */
function pg_security_php_known_outside_reference($place)
{
    return in_array((string) $place, pg_security_php_shipped_outside_reference(), true)
        || (preg_match('#^data/temp/lang_[A-Za-z0-9_-]{1,32}\.php$#', (string) $place) === 1)
        || (preg_match('#^data/config\.tmp[0-9a-f]{13}\.php$#', (string) $place) === 1)
        || (pg_security_php_generated_kind($place) !== '');
}

/**
 * The generated PHP data file a place is, '' for none: a file this software
 * writes with a .php name only so the web server never serves its content,
 * and whose content the scan checks. 'campaign_profile_flows' is the state
 * of the switch of e-mail campaign profiles to flows that earlier betas of
 * 2026.11.0 left on a site, data/campaign_profile_flows_<md5>.php
 * (pg_profile_flow_switch_file()).
 *
 * @param string $place
 * @return string
 */
function pg_security_php_generated_kind($place)
{
    return (preg_match('#^data/campaign_profile_flows_[0-9a-f]{32}\.php$#', (string) $place) === 1) ? 'campaign_profile_flows' : '';
}

/**
 * Is a generated data file's text what the software writes there? The
 * campaign profile switch file: its guard line, then a state its own reader
 * accepts (pg_profile_flow_switch_parse()); code after the guard, another
 * first line or no valid state is not.
 *
 * @param string $kind From pg_security_php_generated_kind()
 * @param string $text
 * @return bool
 */
function pg_security_php_generated_content_known($kind, $text)
{
    if ($kind === 'campaign_profile_flows') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/campaign_profile_switch.php');

        return pg_profile_flow_switch_parse((string) $text) !== null;
    }

    return false;
}

/**
 * Is a place in the integrity reference's scope: a file directly in the
 * software folder or under includes/? The same scope as
 * pg_integrity_in_scope(), without its ignored names.
 *
 * @param string $place
 * @return bool
 */
function pg_security_place_in_reference_scope($place)
{
    $place = (string) $place;
    $slash = strpos($place, '/');

    return ($slash === false) || (substr($place, 0, $slash) === 'includes');
}

/**
 * The place a file has in the package an update, a repair or a rollback
 * unpacked: the part after data/temp/update_stage_<12 hex>/
 * (pg_extract_archive()), '' for every other place. The folder is there while
 * the files are replaced, and stays when the server stopped half way.
 *
 * @param string $place
 * @return string
 */
function pg_security_stage_place($place)
{
    return (preg_match('#^data/temp/update_stage_[0-9a-f]{12}/(.+)$#Ds', (string) $place, $match) === 1) ? $match[1] : '';
}

/**
 * The place a package's file takes in the software folder ("pinegrap/" in
 * every package), '' for a file of the web root.
 *
 * @param string $entry From pg_security_stage_place()
 * @return string
 */
function pg_security_stage_software_place($entry)
{
    return (strpos((string) $entry, 'pinegrap/') === 0) ? substr((string) $entry, 9) : '';
}

/**
 * The PHP files an update package carries outside what the integrity
 * reference covers, by their place in the package.
 *
 * @return string[]
 */
function pg_security_stage_shipped_outside_reference()
{
    return array(
        'index.php',
        'download_assistant.php',
        'pinegrap/data/config(default).php',
        'pinegrap/install/index.php',
    );
}

/**
 * The upload area a place is in: 'files' (data/files/), 'layouts'
 * (data/layouts/) or '' for the software folder.
 *
 * @param string $place
 * @return string
 */
function pg_security_place_area($place)
{
    foreach (array('files', 'layouts') as $area) {
        if (strpos((string) $place, 'data/' . $area . '/') === 0) {
            return $area;
        }
    }

    return '';
}

/**
 * The web shell marks: name => pattern. Only looked for in PHP files outside
 * the release reference, where nothing of this software uses them. A name is
 * written in two parts, so this file holds no mark itself: an unpacked update
 * is read for them (pg_security_stage_place()).
 *
 * @return array<string, string>
 */
function pg_security_shell_marks()
{
    return array(
        'eval' . '(base64_decode(' => '/\beval\s*\(\s*base64_decode\s*\(/i',
        'eval' . '(gzinflate(' => '/\beval\s*\(\s*(gzinflate|gzuncompress|str_rot13)\s*\(/i',
        'eval' . '($_' => '/\beval\s*\(\s*\$_(GET|POST|REQUEST|COOKIE|SERVER)\b/i',
        'assert' . '($_' => '/\bassert\s*\(\s*\$_(GET|POST|REQUEST|COOKIE|SERVER)\b/i',
        'system' . '($_' => '/\b(system|passthru|shell_exec|exec|popen|proc_open)\s*\(\s*\$_(GET|POST|REQUEST|COOKIE)\b/i',
    );
}

/**
 * The name of the first shell mark found in a text, '' when none.
 *
 * @param string $text
 * @return string
 */
function pg_security_text_shell_mark($text)
{
    foreach (pg_security_shell_marks() as $name => $pattern) {
        if (preg_match($pattern, (string) $text) === 1) {
            return $name;
        }
    }

    return '';
}

/**
 * Does a text hold an opening PHP tag? Only "<?php" followed by a space or
 * the end counts: "<?=" and "<?" are three and two bytes that turn up by
 * chance in the compressed data of a large picture.
 *
 * @param string $text
 * @return bool
 */
function pg_security_text_has_php_tag($text)
{
    return preg_match('/<\?php(\s|$)/i', (string) $text) === 1;
}

/**
 * What a server settings file is against the baseline of the last finished
 * run: 'new', 'changed' or '' (as it was). No baseline yet (the first run)
 * gives '' for every file: the first run takes them as they are.
 *
 * @param array|null $baseline place => sha1
 * @param string $place
 * @param string $digest
 * @return string
 */
function pg_security_config_verdict($baseline, $place, $digest)
{
    if (!is_array($baseline)) {
        return '';
    }

    if (!isset($baseline[$place])) {
        return 'new';
    }

    return ((string) $baseline[$place] === (string) $digest) ? '' : 'changed';
}

/**
 * Does a server settings file only shut its folder to the web? An .htaccess
 * of nothing but "deny from all", "Require all denied", their "Order" and
 * "<IfModule>" lines, "Options -Indexes", comments and blank lines can only
 * take access away. This software writes such a file into every folder it
 * makes for private data (data/, includes/, a backup or mailbox folder), so
 * one that is new or changed is no finding.
 *
 * @param string $place
 * @param string $text The file's content
 * @return bool
 */
function pg_security_config_denies_only($place, $text)
{
    if (pg_security_file_name($place) !== '.htaccess') {
        return false;
    }

    $denies = false;

    foreach (preg_split('/\r\n|\r|\n/', (string) $text) as $line) {
        $line = strtolower(preg_replace('/\s+/', ' ', trim($line)));

        if (($line === '') || ($line[0] === '#')) {
            continue;
        }

        if (in_array($line, array('deny from all', 'require all denied'), true)) {
            $denies = true;
            continue;
        }

        if (
            in_array($line, array('order deny,allow', 'order allow,deny', 'options -indexes', '</ifmodule>'), true)
            || (preg_match('/^<ifmodule !?[a-z0-9_.]+>$/', $line) === 1)
        ) {
            continue;
        }

        return false;
    }

    return $denies;
}

/**
 * The content checks a file needs: 'shell' (shell marks), 'php_tag' (a
 * picture in the upload folders), 'digest' (a server settings file),
 * 'generated' (a generated data file's content, pg_security_php_generated_kind()).
 *
 * @param string $place
 * @param bool|null $in_reference Whether the release reference lists it; null when no reference could be read.
 *                                For a file of an unpacked update: pg_security_stage_in_reference()
 * @return string[]
 */
function pg_security_file_reads($place, $in_reference)
{
    $reads = array();
    $area = pg_security_place_area($place);

    if (pg_security_name_is_server_config($place)) {
        $reads[] = 'digest';
    }

    if (($area !== '') && pg_security_name_is_picture($place) && (pg_security_name_executable($place) === '')) {
        $reads[] = 'php_tag';
    }

    if (pg_security_php_generated_kind($place) !== '') {
        $reads[] = 'generated';
    }

    // A file of an unpacked update that is not proven to be the release's is
    // read, without a reference too.
    if (pg_security_stage_place($place) !== '') {
        if (pg_security_name_is_php($place) && ($in_reference !== true)) {
            $reads[] = 'shell';
        }

        return $reads;
    }

    if (pg_security_name_is_php($place) || (($area !== '') && (pg_security_name_executable($place) !== ''))) {
        $outside = ($area !== '')
            || (pg_security_place_in_reference_scope($place) ? ($in_reference === false) : !in_array($place, pg_security_php_shipped_outside_reference(), true));

        // The language cache is written by this software but outside any
        // reference, so its content is still looked at.

        if ($outside) {
            $reads[] = 'shell';
        }
    }

    return $reads;
}

/**
 * The sightings for one file (pg_security_sighting() rows).
 *
 * @param string $place
 * @param bool|null $in_reference As for pg_security_file_reads()
 * @param array $facts What the reads found: shell (mark name), php_tag (bool), config (verdict)
 * @return array[]
 */
function pg_security_file_sightings($place, $in_reference, array $facts)
{
    $kinds = pg_security_file_kinds();
    $area = pg_security_place_area($place);
    $stage = pg_security_stage_place($place);
    $found = array();

    if ($area === 'files') {
        $extension = pg_security_name_executable($place);

        if ($extension !== '') {
            $found['file_upload_executable'] = '.' . $extension;
        }
    } elseif ($area === 'layouts') {
        // A custom layout is the page's id with .php: data/layouts/12.php;
        // the 2017.2.2 password pages step kept the earlier one as 12.bak.php
        // (includes/migrations/legacy.php).
        $extension = pg_security_name_executable($place);

        if (($extension !== '') && (preg_match('#^data/layouts/[1-9][0-9]*(?:\.bak)?\.php$#', $place) !== 1)) {
            $found['file_upload_executable'] = '.' . $extension;
        }
    } elseif (pg_security_name_is_php($place)) {
        // A generated data file passes by its name and its content: an
        // unread one, or one whose content is not the software's, is
        // reported as any unknown PHP file. A file of an unpacked update was
        // judged by pg_security_stage_in_reference().
        $unknown = (($stage !== '') || pg_security_place_in_reference_scope($place))
            ? ($in_reference === false)
            : (!pg_security_php_known_outside_reference($place)
                || ((pg_security_php_generated_kind($place) !== '') && empty($facts['generated'])));

        // A place an earlier release carried is reported as retired: the
        // update writes over the files and deletes none, and Clean Up removes
        // them. It is still reported, since a file left callable is a risk
        // and a retired name can be a planted file; its content is read for
        // shell marks as any file outside the reference.
        if ($unknown) {
            $found[pg_clean_up_place_listed(($stage !== '') ? pg_security_stage_software_place($stage) : $place) ? 'file_php_retired' : 'file_php_unknown'] = '';
        }
    }

    if (!empty($facts['php_tag'])) {
        $found['file_picture_php'] = '<?php';
    }

    if (!empty($facts['shell'])) {
        $found['file_shell_mark'] = (string) $facts['shell'];
    }

    $sightings = array();

    foreach ($found as $kind => $detail) {
        $severity = $kinds[$kind];
        $sighting = pg_security_sighting($kind, pg_security_place_storable($place), $severity, $detail);

        if ($sighting !== null) {
            $sightings[] = $sighting;
        }
    }

    if (!empty($facts['config'])) {
        // In the upload folders nothing of this software adds or changes one.
        $severity = ($area !== '') ? PG_SECURITY_SEVERITY_HIGH : $kinds['file_server_config'];
        $sighting = pg_security_sighting('file_server_config', pg_security_place_storable($place), $severity, (string) $facts['config']);

        if ($sighting !== null) {
            $sightings[] = $sighting;
        }
    }

    return $sightings;
}

/**
 * Compare two places segment by segment, as the walk visits them: a folder's
 * files come in the order of their names, and everything inside "a/" comes
 * before "a.b" and "a0".
 *
 * @param string $a
 * @param string $b
 * @return int <0, 0, >0
 */
function pg_security_place_compare($a, $b)
{
    $a = explode('/', (string) $a);
    $b = explode('/', (string) $b);
    $count = min(count($a), count($b));

    for ($i = 0; $i < $count; $i++) {
        $order = strcmp($a[$i], $b[$i]);

        if ($order !== 0) {
            return $order;
        }
    }

    return count($a) - count($b);
}

/**
 * May the walk skip a folder because the run has gone past it? True when the
 * cursor (the last place done) comes after the folder and is not inside it.
 *
 * @param string $folder Place of the folder
 * @param string $cursor Last place done, '' at the start
 * @return bool
 */
function pg_security_folder_done($folder, $cursor)
{
    if ((string) $cursor === '') {
        return false;
    }

    if (strpos((string) $cursor, $folder . '/') === 0) {
        return false;
    }

    return pg_security_place_compare($folder, $cursor) < 0;
}

/**
 * Folders of the software folder the walk never enters: the upload folders
 * (walked on their own, as they may live elsewhere), the backups and a
 * restore's unpacked copy (archives and copies the site does not run), the
 * quarantine folder (files a person moved away) and the Git folder.
 *
 * @param string $place
 * @return bool
 */
function pg_security_walk_skipped($place)
{
    // data/temp/restore_<id> holds a backup being restored
    // (pg_restore_work_path()), the same content as data/backups.
    return in_array((string) $place, array('.git', 'data/backups', 'data/files', 'data/layouts', PG_SECURITY_QUARANTINE_FOLDER), true)
        || (preg_match('#^data/temp/restore_[^/]+$#', (string) $place) === 1);
}

/**
 * A fresh run state, or the stored one with its defaults filled in.
 *
 * @param mixed $stored Decoded JSON of the config_text row
 * @return array
 */
function pg_security_files_state($stored)
{
    $state = array(
        'started' => 0,
        'root' => 0,
        'cursor' => '',
        'files' => 0,
        'reference' => '',
        'baseline' => null,
        'configs' => array(),
        'unread' => array(),
        'last_finished' => 0,
        'last_files' => 0,
        'last_reference' => '',
        'reference_key' => '',
        'last_reference_key' => '',
    );

    if (is_array($stored)) {
        foreach ($state as $key => $value) {
            if (array_key_exists($key, $stored)) {
                $state[$key] = $stored[$key];
            }
        }
    }

    if (!is_array($state['configs'])) {
        $state['configs'] = array();
    }

    if (!is_array($state['unread'])) {
        $state['unread'] = array();
    }

    if (($state['baseline'] !== null) && !is_array($state['baseline'])) {
        $state['baseline'] = null;
    }

    // A cursor JSON cannot hold is kept in hex (pg_security_files_state_encode()).
    if (is_array($stored) && isset($stored['cursor_hex']) && is_string($stored['cursor_hex']) && (preg_match('/^(?:[0-9a-f]{2})+$/', $stored['cursor_hex']) === 1)) {
        $state['cursor'] = (string) hex2bin($stored['cursor_hex']);
    }

    return $state;
}

/**
 * The run state as JSON for its config_text row. The cursor is the place of
 * the last file done as the disk names it; one that is not valid UTF-8 is
 * kept in hex, since json_encode() refuses it and an empty value would delete
 * the row, losing the baseline and starting the walk over on every run.
 *
 * @param array $state From pg_security_files_state()
 * @return string
 */
function pg_security_files_state_encode(array $state)
{
    $cursor = (string) $state['cursor'];

    if (preg_match('//u', $cursor) !== 1) {
        $state['cursor'] = '';
        $state['cursor_hex'] = bin2hex($cursor);
    }

    $json = json_encode($state);

    // Anything else JSON cannot hold is dropped rather than the whole row.
    return is_string($json) ? $json : (string) json_encode($state, JSON_PARTIAL_OUTPUT_ON_ERROR);
}

/**
 * A place as a finding, the baseline and the state keep it: a byte that is
 * not valid UTF-8 is spelled out as %XX (the table and JSON refuse it), and a
 * place over the column's 500 characters keeps its start and ends in a digest
 * of the whole, so a file in a very deep folder is still reported.
 *
 * @param string $place
 * @return string
 */
function pg_security_place_storable($place)
{
    $place = (string) $place;

    if (preg_match('//u', $place) !== 1) {
        $place = (string) preg_replace_callback(
            '/[\x00-\x7F]|[\xC2-\xDF][\x80-\xBF]|\xE0[\xA0-\xBF][\x80-\xBF]|[\xE1-\xEC\xEE\xEF][\x80-\xBF]{2}|\xED[\x80-\x9F][\x80-\xBF]|\xF0[\x90-\xBF][\x80-\xBF]{2}|[\xF1-\xF3][\x80-\xBF]{3}|\xF4[\x80-\x8F][\x80-\xBF]{2}|(.)/s',
            function ($match) {
                return isset($match[1]) ? sprintf('%%%02X', ord($match[1])) : $match[0];
            },
            $place
        );
    }

    if (mb_strlen($place, 'UTF-8') > 500) {
        $place = mb_substr($place, 0, 450, 'UTF-8') . '…#' . sha1($place);
    }

    return $place;
}

/**
 * The kinds a finished run may mark gone: the file kinds, without the three
 * that need the release reference when the run had none.
 *
 * @param string $reference 'local', 'github' or ''
 * @return string[]
 */
function pg_security_files_judged_kinds($reference)
{
    $kinds = array_keys(pg_security_file_kinds());

    if ((string) $reference === '') {
        $kinds = array_values(array_diff($kinds, array('file_php_unknown', 'file_php_retired', 'file_shell_mark')));
    }

    return $kinds;
}

/**
 * The findings of a run without the release reference that are gone all the
 * same: the file at their place no longer exists. A file still there cannot
 * be judged without the reference and keeps its finding; so does a place
 * under a folder the walk could not list.
 *
 * @param array $rows Rows with id and place
 * @param string[] $unread Folder places the walk could not list
 * @param callable $exists function (string $place): bool, is the file still on disk
 * @return int[]
 */
function pg_security_files_gone_ids(array $rows, array $unread, callable $exists)
{
    $ids = array();

    foreach ($rows as $row) {
        $place = (string) $row['place'];

        if (!pg_security_place_unread($place, $unread) && !$exists($place)) {
            $ids[] = (int) $row['id'];
        }
    }

    return $ids;
}

/**
 * Did the last finished file pass run without the release reference, so
 * that unknown, retired and shell-marked PHP files still on disk were not
 * judged?
 *
 * @param array $state From pg_security_files_state()
 * @return bool
 */
function pg_security_files_unjudged(array $state)
{
    return ((int) $state['last_finished'] > 0) && ((string) $state['last_reference'] === '');
}

// ---------------------------------------------------------------------------
// Disk and database
// ---------------------------------------------------------------------------

/**
 * Is the file a finding's place names still on disk? A place that maps to no
 * file, or a file in a folder that cannot be read, counts as there: only a
 * file surely gone is judged without the reference.
 *
 * @param string $place
 * @return bool
 */
function pg_security_place_on_disk($place)
{
    $path = pg_security_place_disk_path($place);

    if (($path === '') || file_exists($path) || is_link($path)) {
        return true;
    }

    $folder = dirname($path);

    return is_dir($folder) && !is_readable($folder);
}

/**
 * Is the last finished file pass one that ran without the release reference?
 * The row is read from the table, not through pg_config_text(): that keeps
 * the value it read first in the request, and the Scan now step that ends
 * the file pass saved a new one since.
 *
 * @return bool
 */
function pg_security_files_last_unjudged()
{
    if (!pg_security_finding_ready() || !pg_schema_has('config_text')) {
        return false;
    }

    $stored = db_value("SELECT value FROM config_text WHERE name = '" . e(PG_SECURITY_FILES_STATE) . "'");

    return pg_security_files_unjudged(pg_security_files_state(json_decode((string) $stored, true)));
}

/**
 * The places the release reference lists, as place => digest (SHA-256 in the
 * dev machine's own, git blob SHA-1 in a GitHub tree), and which reference it
 * is. Only what check_directory_file_integrity() already keeps
 * is read: the dev machine's own reference when stamped for this host and
 * version, else the cached GitHub tree of the build installed
 * (pg_security_files_reference_pick()) when it describes the files on disk
 * (pg_security_files_reference_counts()). Nothing is fetched.
 *
 * @return array array('source' => 'local'|'github'|'', 'key' => string, 'places' => array)
 */
function pg_security_files_reference()
{
    $base = PG_FUNCTIONS_DIR . '/data/temp/';
    $read = function ($file) use ($base) {
        return is_file($base . $file) ? json_decode((string) @file_get_contents($base . $file), true) : null;
    };

    $picked = pg_security_files_reference_pick(
        $read('hash_reference.json'),
        $read('hash_reference_github.json'),
        defined('VERSION') ? (string) VERSION : '',
        pg_integrity_host(),
        pg_integrity_build_ref()
    );

    if ($picked['source'] !== 'github') {
        return $picked;
    }

    return pg_security_files_reference_counts(
        $picked,
        pg_security_working_copy(PG_FUNCTIONS_DIR),
        function () use ($read, $picked) {
            // Counted once a request for a key: Fix the selected asks for
            // every file it moves.
            static $counted = array();

            if (!isset($counted[$picked['key']])) {
                $tree = $read('hash_reference_github.json');
                $counted[$picked['key']] = pg_integrity_tree_mismatches(
                    $tree['files'],
                    PG_FUNCTIONS_DIR,
                    pg_integrity_ignored_files(),
                    PG_SECURITY_REFERENCE_MISMATCH_MAX + 1
                );
            }

            return $counted[$picked['key']];
        }
    );
}

/**
 * Does a release tree describe the files on disk? It does not when the
 * software is a version-control working copy without a reference stamped
 * for this machine (a checkout runs files no tag carries), or when the tree
 * disagrees with the disk on more than PG_SECURITY_REFERENCE_MISMATCH_MAX of
 * its files (another build is on disk). Then the scan has no reference: an
 * unknown PHP file cannot be told from the software's own, and Quarantine
 * refuses ('no_reference'). The hourly integrity check keeps the tree.
 *
 * @param array $picked From pg_security_files_reference_pick()
 * @param bool $working_copy pg_security_working_copy()
 * @param callable $mismatches function (): int, the tree's files missing or changed on disk
 * @return array $picked, or no reference with refused ('working_copy' or 'mismatch')
 */
function pg_security_files_reference_counts(array $picked, $working_copy, callable $mismatches)
{
    if ((string) $picked['source'] !== 'github') {
        return $picked;
    }

    $refused = '';

    if ($working_copy) {
        $refused = 'working_copy';
    } elseif ((int) $mismatches() > PG_SECURITY_REFERENCE_MISMATCH_MAX) {
        $refused = 'mismatch';
    }

    if ($refused === '') {
        return $picked;
    }

    return array('source' => '', 'key' => '', 'places' => array(), 'refused' => $refused);
}

/**
 * Is the software folder a version-control working copy: a .git (a folder,
 * or a file in a worktree) at the folder or in a folder above it?
 *
 * @param string $folder
 * @return bool
 */
function pg_security_working_copy($folder)
{
    $folder = rtrim(str_replace('\\', '/', (string) $folder), '/');

    while ($folder !== '') {
        if (@file_exists($folder . '/.git')) {
            return true;
        }

        $parent = rtrim(str_replace('\\', '/', dirname($folder)), '/');

        if (($parent === $folder) || ($parent === '.')) {
            break;
        }

        $folder = $parent;
    }

    return false;
}

/**
 * The open findings a reference that no longer counts leaves behind: an
 * unknown, retired or shell-marked PHP file at the root or under includes/.
 * They were opened by a tree that does not describe the disk, so they may
 * name the software's own files. An unknown or retired one that has such a
 * place in an unpacked update is among them; a shell mark there is not, since
 * it is looked for without a reference too.
 *
 * @param array $rows Rows with id, kind and place
 * @return int[]
 */
function pg_security_files_unjudgeable_ids(array $rows)
{
    $ids = array();

    foreach ($rows as $row) {
        $place = (string) $row['place'];
        $kinds = array('file_php_unknown', 'file_php_retired', 'file_shell_mark');
        $stage = pg_security_stage_place($place);

        if ($stage !== '') {
            $place = pg_security_stage_software_place($stage);
            $kinds = array('file_php_unknown', 'file_php_retired');
        }

        if (($place !== '') && in_array((string) $row['kind'], $kinds, true) && pg_security_place_in_reference_scope($place)) {
            $ids[] = (int) $row['id'];
        }
    }

    return $ids;
}

/**
 * The reference out of what the integrity check keeps: the dev reference
 * stamped for this host and version, else the cached GitHub tree when it is
 * of the build installed (pg_integrity_reference_current()). A tree of
 * another build of the same version is no reference: after an update it
 * would read every file the new build added as unknown.
 *
 * @param mixed $local Decoded hash_reference.json
 * @param mixed $github Decoded hash_reference_github.json
 * @param string $version
 * @param string $host pg_integrity_host()
 * @param string $git_ref pg_integrity_build_ref()
 * @return array source ('local', 'github' or ''), key (the build judged by), places (place => digest),
 *               build_places (place => true: listed only by another build of the version, for the
 *               Quarantine guard; the scan judges by places alone, and by the digest in an
 *               unpacked update)
 */
function pg_security_files_reference_pick($local, $github, $version, $host, $git_ref)
{
    $version = (string) $version;
    $none = array('source' => '', 'key' => '', 'places' => array());

    if ($version === '') {
        return $none;
    }

    if (
        is_array($local) && isset($local['_generated']['version'], $local['_generated']['host'])
        && ((string) $local['_generated']['version'] === $version)
        && (strtolower((string) $local['_generated']['host']) === strtolower((string) $host))
    ) {
        $files = pg_integrity_reference_files($local);

        if (!empty($files)) {
            return array('source' => 'local', 'key' => 'local:' . $version, 'places' => $files);
        }
    }

    if (pg_integrity_reference_current($github, $version, $git_ref)) {
        $others = (isset($github['other_builds']) && is_array($github['other_builds'])) ? array_filter($github['other_builds'], 'is_string') : array();

        return array(
            'source' => 'github',
            'key' => pg_integrity_reference_key($version, $git_ref),
            'places' => $github['files'],
            'build_places' => array_fill_keys($others, true),
        );
    }

    return $none;
}

/**
 * The open findings a reference of a new build clears: an unknown, retired
 * or shell-marked PHP file at the root or under includes/ that the reference
 * lists. Left open they would offer the product's own files to Quarantine.
 *
 * @param array $rows Rows with id, kind and place
 * @param array $places The reference's places (place => digest)
 * @return int[]
 */
function pg_security_files_cleared_ids(array $rows, array $places)
{
    $ids = array();

    foreach ($rows as $row) {
        $place = (string) $row['place'];

        if (
            in_array((string) $row['kind'], array('file_php_unknown', 'file_php_retired', 'file_shell_mark'), true)
            && pg_security_place_in_reference_scope($place)
            && isset($places[$place])
        ) {
            $ids[] = (int) $row['id'];
        }
    }

    return $ids;
}

/**
 * Start a pass when none runs, or start it again when the reference turned
 * to another build on the way, so no pass finishes judged by two lists.
 * clear is true when the pass is judged by another build than the last
 * finished one: its open findings that the new reference lists are closed
 * at once (pg_security_files_cleared_ids()).
 *
 * @param array $state From pg_security_files_state()
 * @param array $reference From pg_security_files_reference()
 * @param int $now
 * @return array state, clear (bool)
 */
function pg_security_files_begin(array $state, array $reference, $now)
{
    $key = (string) $reference['key'];
    $restart = ((int) $state['started'] === 0)
        || (($key !== '') && ((string) $state['reference_key'] !== '') && ((string) $state['reference_key'] !== $key));

    if (!$restart) {
        return array('state' => $state, 'clear' => false);
    }

    $state['started'] = (int) $now;
    $state['root'] = 0;
    $state['cursor'] = '';
    $state['files'] = 0;
    $state['configs'] = array();
    $state['unread'] = array();
    $state['reference'] = (string) $reference['source'];
    $state['reference_key'] = $key;

    return array('state' => $state, 'clear' => ($key !== '') && ($key !== (string) $state['last_reference_key']));
}

/**
 * The roots the walk goes through, in order: place prefix => folder on disk.
 *
 * @return array<string, string>
 */
function pg_security_files_roots()
{
    return array(
        '' => PG_FUNCTIONS_DIR,
        'data/files' => defined('FILE_DIRECTORY_PATH') ? FILE_DIRECTORY_PATH : PG_FUNCTIONS_DIR . '/data/files',
        'data/layouts' => defined('LAYOUT_DIRECTORY_PATH') ? LAYOUT_DIRECTORY_PATH : PG_FUNCTIONS_DIR . '/data/layouts',
    );
}

/**
 * The root folder on disk a file place lies in and the place's part inside
 * it, or null when it is not a file place.
 *
 * @param string $place
 * @return array|null array(folder, relative)
 */
function pg_security_place_disk_parts($place)
{
    $place = pg_security_place_path($place);

    if ($place === '') {
        return null;
    }

    foreach (array_reverse(pg_security_files_roots(), true) as $prefix => $folder) {
        if (($prefix !== '') && (strpos($place, $prefix . '/') === 0)) {
            return array(rtrim($folder, '/\\'), substr($place, strlen($prefix) + 1));
        }
    }

    return array(rtrim(PG_FUNCTIONS_DIR, '/\\'), $place);
}

/**
 * The file on disk a file finding's place names (for the section's
 * Quarantine), '' when it is not a file place.
 *
 * @param string $place
 * @return string
 */
function pg_security_place_disk_path($place)
{
    $parts = pg_security_place_disk_parts($place);

    return ($parts === null) ? '' : $parts[0] . '/' . $parts[1];
}

/**
 * Is the folder a file place names on disk still the folder the walk found
 * it in: no segment of it turned into a symbolic link since? A folder
 * swapped for a link between the scan and a click would let Quarantine move
 * a file from anywhere, or Restore write one there.
 *
 * @param string $place
 * @return bool
 */
function pg_security_place_folder_real($place)
{
    $parts = pg_security_place_disk_parts($place);

    if ($parts === null) {
        return false;
    }

    $root = realpath($parts[0]);
    $slash = strrpos($parts[1], '/');
    $folder = realpath(($slash === false) ? $parts[0] : $parts[0] . '/' . substr($parts[1], 0, $slash));

    if (!is_string($root) || !is_string($folder)) {
        return false;
    }

    $expected = rtrim(str_replace('\\', '/', $root), '/') . (($slash === false) ? '' : '/' . substr($parts[1], 0, $slash));

    return str_replace('\\', '/', $folder) === $expected;
}

/**
 * The files under a folder after the cursor, in walk order, as place => path.
 * Symbolic links are not followed.
 *
 * @param string $folder Folder on disk
 * @param string $prefix Its place, '' for the software folder
 * @param string $cursor Last place done
 * @param callable|null $unread Given the place of a folder that is there but cannot be listed
 * @return Generator
 */
function pg_security_files_walk($folder, $prefix, $cursor, $unread = null)
{
    $names = @scandir($folder);

    if (!is_array($names)) {
        // A folder that is there but cannot be listed was not looked at; an
        // upload folder that does not exist has nothing in it.
        if (is_callable($unread) && is_dir($folder)) {
            $unread($prefix);
        }

        return;
    }

    sort($names, SORT_STRING);

    foreach ($names as $name) {
        if (($name === '.') || ($name === '..')) {
            continue;
        }

        $place = ($prefix === '') ? $name : $prefix . '/' . $name;
        $path = $folder . '/' . $name;

        if (is_link($path)) {
            continue;
        }

        if (is_dir($path)) {
            if (!pg_security_walk_skipped($place) && !pg_security_folder_done($place, $cursor)) {
                foreach (pg_security_files_walk($path, $place, $cursor, $unread) as $inner_place => $inner_path) {
                    yield $inner_place => $inner_path;
                }
            }

            continue;
        }

        if (($cursor === '') || (pg_security_place_compare($place, $cursor) > 0)) {
            yield $place => $path;
        }
    }
}

/**
 * Read a file in chunks and run the checks on it; a chunk keeps the end of
 * the one before it, so a mark cut in two is still found.
 *
 * @param string $path
 * @param string[] $reads From pg_security_file_reads()
 * @param string $place The file's place, for the 'generated' read
 * @return array Facts for pg_security_file_sightings(), plus digest
 */
function pg_security_files_read($path, array $reads, $place = '')
{
    $facts = array('shell' => '', 'php_tag' => false, 'digest' => '', 'denies_only' => false, 'generated' => false);

    // A generated data file is small; one over 1 MB is not the software's.
    if (in_array('generated', $reads, true) && (@filesize($path) <= 1048576)) {
        $text = @file_get_contents($path);
        $facts['generated'] = is_string($text) && pg_security_php_generated_content_known(pg_security_php_generated_kind($place), $text);
    }

    if (in_array('digest', $reads, true)) {
        $digest = @sha1_file($path);
        $facts['digest'] = is_string($digest) ? $digest : '';

        // A server settings file is a few lines; one over 64 KB is never
        // only a deny.
        if (($facts['digest'] !== '') && (@filesize($path) <= 65536)) {
            $facts['denies_only'] = pg_security_config_denies_only($path, (string) @file_get_contents($path));
        }
    }

    $shell = in_array('shell', $reads, true);
    $php_tag = in_array('php_tag', $reads, true);

    if (!$shell && !$php_tag) {
        return $facts;
    }

    $handle = @fopen($path, 'rb');

    if ($handle === false) {
        return $facts;
    }

    $carry = '';
    $read = 0;

    while (!feof($handle) && ($read < PG_SECURITY_FILES_READ_MAX)) {
        $chunk = fread($handle, PG_SECURITY_FILES_READ_CHUNK);

        if (!is_string($chunk) || ($chunk === '')) {
            break;
        }

        $read += strlen($chunk);
        $text = $carry . $chunk;

        if ($shell && ($facts['shell'] === '')) {
            $facts['shell'] = pg_security_text_shell_mark($text);
        }

        if ($php_tag && !$facts['php_tag']) {
            $facts['php_tag'] = pg_security_text_has_php_tag($text);
        }

        if ((!$shell || ($facts['shell'] !== '')) && (!$php_tag || $facts['php_tag'])) {
            break;
        }

        $carry = substr($text, -512);
    }

    fclose($handle);

    return $facts;
}

/**
 * Is a file on disk the one a reference's digest names: SHA-256 as the dev
 * machine's reference keeps it, or a git blob SHA-1, line endings aside as in
 * check_directory_file_integrity()? Anything but a digest is no match.
 *
 * @param string $path
 * @param mixed $digest
 * @return bool
 */
function pg_security_file_matches($path, $digest)
{
    $digest = is_string($digest) ? $digest : '';

    if (preg_match('/^[0-9a-f]{64}$/D', $digest) === 1) {
        return (@hash_file('sha256', $path) === $digest) || (pg_integrity_hash_file($path) === $digest);
    }

    return (preg_match('/^[0-9a-f]{40}$/D', $digest) === 1) && pg_integrity_git_blob_matches($path, $digest);
}

/**
 * Is a PHP file of an unpacked update the software's own? The hourly
 * integrity check does not look into that folder, so the content counts here
 * and not the place alone.
 *
 * - A place the reference covers: the file must be the one it lists.
 * - One of the four files a package carries outside it: the file must equal
 *   the site's own; without one (the install folder deleted after the setup)
 *   it cannot be judged.
 * - Any other place: not the software's.
 *
 * @param string $place The file's place, under data/temp/update_stage_<12 hex>/
 * @param string $path Its path on disk, ending in the place
 * @param array|null $places The reference's places (place => digest), null when the run has none
 * @return bool|null null when it cannot be judged
 */
function pg_security_stage_in_reference($place, $path, $places)
{
    $entry = pg_security_stage_place($place);
    $software_place = pg_security_stage_software_place($entry);

    if (($software_place !== '') && pg_security_place_in_reference_scope($software_place)) {
        if (!is_array($places)) {
            return null;
        }

        return isset($places[$software_place]) && pg_security_file_matches($path, $places[$software_place]);
    }

    if (!in_array($entry, pg_security_stage_shipped_outside_reference(), true)) {
        return false;
    }

    $software = substr($path, 0, -strlen($place) - 1);
    $live = ($software_place !== '') ? $software . '/' . $software_place : dirname($software) . '/' . $entry;

    if (!is_array($places) || !is_file($live)) {
        return null;
    }

    return (@filesize($live) === @filesize($path)) && (@sha1_file($live) === @sha1_file($path));
}

/**
 * Check one file: the reads its place needs, then its sightings. A server
 * settings file also gives its digest for the run's baseline.
 *
 * @param string $place
 * @param string $path
 * @param bool|null $in_reference As for pg_security_file_reads()
 * @param array|null $baseline The last finished run's server settings digests
 * @return array digest (string), sightings (array[])
 */
function pg_security_files_check($place, $path, $in_reference, $baseline)
{
    $reads = pg_security_file_reads($place, $in_reference);
    $facts = empty($reads) ? array('shell' => '', 'php_tag' => false, 'digest' => '', 'denies_only' => false, 'generated' => false) : pg_security_files_read($path, $reads, $place);

    if ($facts['digest'] !== '') {
        $facts['config'] = $facts['denies_only'] ? '' : pg_security_config_verdict($baseline, pg_security_place_storable($place), $facts['digest']);
    }

    $sightings = pg_security_file_sightings($place, $in_reference, $facts);

    // A running update moves its files out of the folder while the walk is in
    // it: one that is gone was not looked at.
    if (!empty($sightings) && (pg_security_stage_place($place) !== '')) {
        clearstatcache(true, $path);

        if (!is_file($path)) {
            $sightings = array();
        }
    }

    // A finding carries the file's digest, so an ignored one opens again
    // when the file changes (pg_security_finding_merge()). Only a file with
    // a finding is hashed: they are few.
    if (!empty($sightings)) {
        $digest = ($facts['digest'] !== '') ? $facts['digest'] : @sha1_file($path);

        foreach ($sightings as $index => $sighting) {
            $sightings[$index]['detail'] = pg_security_detail_with_digest($sighting['detail'], is_string($digest) ? $digest : '');
        }
    }

    return array('digest' => (string) $facts['digest'], 'sightings' => $sightings);
}

/**
 * Walk on from the state's root and cursor, checking each file, until every
 * root is done or $stop answers true before a file. The state comes back
 * with the place to go on from, so the next call resumes there.
 *
 * @param array $state From pg_security_files_state()
 * @param array<string, string> $roots From pg_security_files_roots()
 * @param array|null $places The reference's places (place => digest), null when the run has none
 * @param callable $stop Asked before each file
 * @param callable $found Given each sighting
 * @return array state, stopped (bool), files (checked this call)
 */
function pg_security_files_advance(array $state, array $roots, $places, callable $stop, callable $found)
{
    $folders = array_values($roots);
    $prefixes = array_keys($roots);
    $files = 0;

    $unread = function ($place) use (&$state) {
        $place = pg_security_place_storable($place);

        if (!in_array($place, $state['unread'], true)) {
            $state['unread'][] = $place;
        }
    };

    for ($root = (int) $state['root']; $root < count($folders); $root++) {
        foreach (pg_security_files_walk($folders[$root], $prefixes[$root], (string) $state['cursor'], $unread) as $place => $path) {
            if ($stop()) {
                return array('state' => $state, 'stopped' => true, 'files' => $files);
            }

            $in_reference = is_array($places) ? isset($places[$place]) : null;

            if ((pg_security_stage_place($place) !== '') && pg_security_name_is_php($place)) {
                $in_reference = pg_security_stage_in_reference($place, $path, $places);
            }

            $check = pg_security_files_check($place, $path, $in_reference, $state['baseline']);

            if ($check['digest'] !== '') {
                $state['configs'][pg_security_place_storable($place)] = $check['digest'];
            }

            foreach ($check['sightings'] as $sighting) {
                $found($sighting);
            }

            $state['cursor'] = $place;
            $state['files']++;
            $files++;
        }

        $state['root'] = $root + 1;
        $state['cursor'] = '';
    }

    return array('state' => $state, 'stopped' => false, 'files' => $files);
}

/**
 * Write a sighting: a new row, or the stored one merged.
 *
 * @param array $sighting
 * @param int $now
 * @return void
 */
function pg_security_finding_record(array $sighting, $now)
{
    $stored = db_item("SELECT * FROM security_finding WHERE fingerprint = '" . e($sighting['fingerprint']) . "'");
    $row = pg_security_finding_merge(is_array($stored) ? $stored : null, $sighting, $now);

    if (is_array($stored)) {
        db_q(
            "UPDATE security_finding SET severity = ?, state = ?, detail = ?, last_seen = ? WHERE id = ?",
            array((int) $row['severity'], (int) $row['state'], (string) $row['detail'], (int) $row['last_seen'], (int) $stored['id'])
        );

        return;
    }

    db_q(
        "INSERT INTO security_finding (kind, place, fingerprint, severity, state, detail, note, acted_by, first_seen, last_seen, acted_at)
        VALUES (?, ?, ?, ?, ?, ?, '', 0, ?, ?, 0)
        ON DUPLICATE KEY UPDATE last_seen = VALUES(last_seen)",
        array($row['kind'], $row['place'], $row['fingerprint'], (int) $row['severity'], (int) $row['state'], (string) $row['detail'], (int) $row['first_seen'], (int) $row['last_seen'])
    );
}

/**
 * Close the open findings the reference of a new build lists
 * (pg_security_files_cleared_ids()): nothing stays open from the previous
 * build's list. With null, the reference no longer counts and every such
 * finding at the root or under includes/ is closed
 * (pg_security_files_unjudgeable_ids()).
 *
 * @param array|null $places The reference's places (place => digest)
 * @return void
 */
function pg_security_files_clear_listed($places)
{
    $rows = db_items(
        (string) pg_db_bind(
            "SELECT id, kind, place FROM security_finding WHERE kind IN (?, ?, ?) AND state = ?",
            array('file_php_unknown', 'file_php_retired', 'file_shell_mark', PG_SECURITY_STATE_OPEN),
            'escape'
        )
    );
    $rows = is_array($rows) ? $rows : array();
    $ids = is_array($places) ? pg_security_files_cleared_ids($rows, $places) : pg_security_files_unjudgeable_ids($rows);

    foreach (array_chunk($ids, 500) as $chunk) {
        db_q("UPDATE security_finding SET state = '" . PG_SECURITY_STATE_GONE . "' WHERE id IN (" . implode(', ', $chunk) . ")");
    }
}

/**
 * End a full run: what the run did not see becomes gone (a quarantined
 * finding stays quarantined, pg_security_state_unseen()), but for the places
 * under a folder it could not list, and gone rows past their 90 days are
 * removed.
 *
 * @param int $started When the run started
 * @param string $reference The run's reference source
 * @param int $now
 * @param string[] $unread Folder places the walk could not list
 * @return void
 */
function pg_security_files_close($started, $reference, $now, array $unread = array())
{
    pg_security_scan_close_kinds(pg_security_files_judged_kinds($reference), (int) $started, $unread);

    // Without the reference a file still there is not judged, but one that is
    // gone (Clean Up deleted it, a person removed it) needs no reference.
    if ((string) $reference === '') {
        $kinds = array('file_php_unknown', 'file_php_retired', 'file_shell_mark');
        $rows = db_items(
            (string) pg_db_bind(
                "SELECT id, place FROM security_finding WHERE kind IN (?, ?, ?) AND state IN (?, ?) AND last_seen < ?",
                array_merge($kinds, array(PG_SECURITY_STATE_OPEN, PG_SECURITY_STATE_IGNORED, (int) $started)),
                'escape'
            )
        );
        $ids = pg_security_files_gone_ids(is_array($rows) ? $rows : array(), $unread, 'pg_security_place_on_disk');

        foreach (array_chunk($ids, 500) as $chunk) {
            db_q("UPDATE security_finding SET state = '" . PG_SECURITY_STATE_GONE . "' WHERE id IN (" . implode(', ', $chunk) . ")");
        }
    }

    db_q(
        "DELETE FROM security_finding WHERE state = ? AND last_seen < ?",
        array(PG_SECURITY_STATE_GONE, (int) $now - PG_SECURITY_GONE_KEEP)
    );
}

/**
 * Work on the file scan for at most $budget seconds, from where the last run
 * stopped.
 *
 * @param int $budget Seconds
 * @return array done (bool), files (checked this call), findings (sightings written)
 */
function pg_security_files_run($budget)
{
    $result = array('done' => false, 'files' => 0, 'findings' => 0);

    if (!pg_security_finding_ready()) {
        $result['done'] = true;

        return $result;
    }

    $state = pg_security_files_state(json_decode(pg_config_text(PG_SECURITY_FILES_STATE), true));
    $now = time();
    $deadline = microtime(true) + max(1, (int) $budget);

    $reference = pg_security_files_reference();
    $begin = pg_security_files_begin($state, $reference, $now);
    $state = $begin['state'];

    if ($begin['clear']) {
        pg_security_files_clear_listed($reference['places']);
    } elseif (!empty($reference['refused'])) {
        // The tree does not describe the disk: what it opened is closed.
        pg_security_files_clear_listed(null);
    }

    // A pass that started without a reference, or lost it on the way, does
    // not judge by one: its unknown-PHP and shell findings are marked gone
    // only when their file no longer exists (pg_security_files_close()).
    $has_reference = ($reference['source'] !== '') && ($state['reference'] !== '');
    $walk = pg_security_files_advance(
        $state,
        pg_security_files_roots(),
        $has_reference ? $reference['places'] : null,
        function () use ($deadline) {
            return microtime(true) >= $deadline;
        },
        function (array $sighting) use ($now, &$result) {
            pg_security_finding_record($sighting, $now);
            $result['findings']++;
        }
    );
    $state = $walk['state'];
    $stopped = $walk['stopped'];
    $result['files'] = $walk['files'];

    if (!$stopped) {
        pg_security_files_close((int) $state['started'], $has_reference ? $state['reference'] : '', $now, $state['unread']);

        // The first finished run sets the baseline; later ones only drop the
        // files that are gone, so a changed file stays reported until a
        // person deals with it.
        if ($state['baseline'] === null) {
            $state['baseline'] = $state['configs'];
        } else {
            $state['baseline'] = array_intersect_key($state['baseline'], $state['configs']);
        }

        $state['last_finished'] = $now;
        $state['last_files'] = (int) $state['files'];
        $state['last_reference'] = $has_reference ? (string) $state['reference'] : '';
        $state['last_reference_key'] = $has_reference ? (string) $state['reference_key'] : '';
        $state['started'] = 0;
        $state['reference_key'] = '';
        $state['root'] = 0;
        $state['cursor'] = '';
        $state['files'] = 0;
        $state['configs'] = array();
        $state['unread'] = array();
        $result['done'] = true;
    }

    pg_config_text_save(PG_SECURITY_FILES_STATE, pg_security_files_state_encode($state));

    return $result;
}

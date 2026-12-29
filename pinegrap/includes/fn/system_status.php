<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A module of functions.php: The System Status widget and its checks, cache purge, file integrity, write permissions, changelog reading, table repair.
//
// Loaded by functions.php through require_once, never on its own. The
// functions were moved here from functions.php as they were; PG_FUNCTIONS_DIR
// is the software directory (what dirname(__FILE__) was in functions.php),
// see the note at the top of functions.php.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_keeper_number.php');

// The host this installation answers on, the way the integrity reference records it:
// lowercase, without a port. A reference generated here carries it, and that is what
// makes the reference authoritative here and nowhere else.
function pg_integrity_host()
{
    $host = defined('HOSTNAME') ? (string) HOSTNAME : (isset($_SERVER['HTTP_HOST']) ? (string) $_SERVER['HTTP_HOST'] : '');

    $host = strtolower(trim($host));

    if (($colon = strrpos($host, ':')) !== false && strpos($host, ']') === false) {
        $host = substr($host, 0, $colon);
    }

    return $host;
}

/**
 * The file entries of a reference: the keys whose value is a SHA-256 digest.
 *
 * A reference can carry things that are not files, and used to carry them by
 * accident - the generator's stamp, and the bookkeeping older versions wrote
 * into the reference itself before it moved to hash_reference_state.json. They
 * were dropped by name, which can only cover the names known when that list was
 * written: a copy still carrying last_local_check was compared against the disk
 * and reported it as a missing file on every installation reading that copy.
 * Deciding by shape answers the question for anything that is not a hash,
 * whatever it is called and wherever the reference came from.
 */
function pg_integrity_reference_files($reference)
{
    if (!is_array($reference)) {
        return [];
    }

    $files = [];

    foreach ($reference as $path => $hash) {
        if (is_string($hash) && preg_match('/^[0-9a-f]{64}$/', $hash)) {
            $files[$path] = $hash;
        }
    }

    return $files;
}

/**
 * Files the integrity check never looks at, by name, wherever they appear:
 * server-generated or per-host files that differ from the release by design.
 * Shared with the reference generator so the two cannot disagree.
 */
function pg_integrity_ignored_files()
{
    return ['error_log', '.htaccess', '.user.ini', '.DS_Store', 'Thumbs.db'];
}

/**
 * The subdirectories of the software directory the check covers in full,
 * besides the files directly in it. Shared with the reference generator.
 *
 * includes/ holds the code that decides who may do what - authentication, the
 * external API's credential check, the payment libraries - and nothing writes
 * into it at runtime. data/ is absent because the configuration, the caches and
 * the backups change on a live site by design; install/ because operators
 * delete it after setup and a missing file would read as tampering.
 */
function pg_integrity_scope_directories()
{
    return ['includes'];
}

// Whether a path relative to the software directory, with forward slashes, is
// one the check covers.
function pg_integrity_in_scope($relative_path, $ignored_files)
{
    $relative_path = (string) $relative_path;

    if ($relative_path === '' || in_array(basename($relative_path), $ignored_files, true)) {
        return false;
    }

    $slash = strpos($relative_path, '/');

    if ($slash === false) {
        return true;
    }

    return in_array(substr($relative_path, 0, $slash), pg_integrity_scope_directories(), true);
}

/**
 * Reads a file with its line endings rewritten - 'lf': every CRLF as LF,
 * 'crlf': every line ending as CRLF - feeding the result to a hash context when
 * one is given. Returns the length of the rewritten content, or false when the
 * file cannot be read.
 *
 * Only a CR directly before an LF is touched, so nothing that changes what the
 * code does can hide behind the rewrite. Streamed in 1 MB chunks so no file has
 * to fit in memory; a CR that ends a chunk is held back until the next one
 * shows whether an LF follows it.
 */
function pg_integrity_read_line_endings($path, $line_endings, $context)
{
    $handle = @fopen($path, 'rb');

    if (!$handle) {
        return false;
    }

    $length = 0;
    $carry = '';

    while (!feof($handle)) {
        $chunk = fread($handle, 1048576);

        if ($chunk === false) {
            fclose($handle);
            return false;
        }

        $chunk = $carry . $chunk;
        $carry = '';

        if ($chunk !== '' && substr($chunk, -1) === "\r" && !feof($handle)) {
            $carry = "\r";
            $chunk = substr($chunk, 0, -1);
        }

        $chunk = str_replace("\r\n", "\n", $chunk);

        if ($line_endings === 'crlf') {
            $chunk = str_replace("\n", "\r\n", $chunk);
        }

        $length += strlen($chunk);

        if ($context !== null) {
            hash_update($context, $chunk);
        }
    }

    fclose($handle);

    if ($carry !== '') {
        $length += strlen($carry);

        if ($context !== null) {
            hash_update($context, $carry);
        }
    }

    return $length;
}

/**
 * SHA-256 of a file with every CRLF read as LF: the digest a reference made by
 * _software_create_hash.php is built from.
 *
 * The same source file does not have the same bytes everywhere it lives. Git
 * on Windows checks text files out with CRLF (core.autocrlf), the release
 * package carries them with LF, and an FTP client in ASCII mode converts them
 * again on the way to a server. A reference hashed byte for byte on the machine
 * that generated it therefore disagreed with every installation that got its
 * files any other way: in 2026.4.4, 764 of 1916 files were reported as tampered
 * with on every Linux site while the development machine reported a healthy
 * installation.
 *
 * Binary files go through the same function: they are not converted in
 * transit, both sides read the same bytes and arrive at the same digest.
 *
 * Returns the hex digest, or false when the file cannot be read.
 */
function pg_integrity_hash_file($path)
{
    $context = hash_init('sha256');

    if (pg_integrity_read_line_endings($path, 'lf', $context) === false) {
        return false;
    }

    return hash_final($context);
}

/**
 * The git blob SHA-1 of a file read with the given line endings: 'raw' as it
 * is on disk, 'lf' or 'crlf' as pg_integrity_read_line_endings() rewrites it.
 * False when the file cannot be read.
 *
 * Git names a file by SHA-1("blob <length>\0<content>"). The length comes
 * first, so a rewritten file is read twice: once to measure, once to hash.
 */
function pg_integrity_git_blob_sha($path, $line_endings)
{
    if ($line_endings === 'raw') {
        $length = @filesize($path);

        if ($length === false) {
            return false;
        }

        $handle = @fopen($path, 'rb');

        if (!$handle) {
            return false;
        }

        $context = hash_init('sha1');
        hash_update($context, 'blob ' . $length . "\0");

        while (!feof($handle)) {
            $chunk = fread($handle, 1048576);

            if ($chunk === false) {
                fclose($handle);
                return false;
            }

            hash_update($context, $chunk);
        }

        fclose($handle);

        return hash_final($context);
    }

    $length = pg_integrity_read_line_endings($path, $line_endings, null);

    if ($length === false) {
        return false;
    }

    $context = hash_init('sha1');
    hash_update($context, 'blob ' . $length . "\0");

    if (pg_integrity_read_line_endings($path, $line_endings, $context) === false) {
        return false;
    }

    return hash_final($context);
}

/**
 * Whether a file on disk is the blob a git tree lists for it.
 *
 * The blob is the file as it sits in the repository, which is not always the
 * file as it sits on disk: Git for Windows checks LF files out with CRLF, and an
 * FTP client in ASCII mode turns a file committed with CRLF into LF. The file
 * matches when it is the blob as it is, with CRLF read as LF, or with every
 * line ending as CRLF. The rewritten forms are only read when the file as it is
 * does not match.
 */
function pg_integrity_git_blob_matches($path, $blob_sha)
{
    // Kept for the request, by the file's size and time: choosing among a
    // version's tags (pg_integrity_github_reference()) and then comparing
    // with the chosen one reads each file once.
    static $digests = [];

    $stamp = $path . "\0" . @filesize($path) . "\0" . @filemtime($path);

    foreach (['raw', 'lf', 'crlf'] as $line_endings) {
        $key = $stamp . "\0" . $line_endings;

        if (!array_key_exists($key, $digests)) {
            $digests[$key] = pg_integrity_git_blob_sha($path, $line_endings);
        }

        if ($digests[$key] === false) {
            return false;
        }

        if ($digests[$key] === $blob_sha) {
            return true;
        }
    }

    return false;
}

// The public repository every release is tagged in, and the directory the
// software lives under inside it (whatever the installation calls its own).
function pg_integrity_github_repository()
{
    return 'kodpen/PinegrapCMS';
}

function pg_integrity_github_software_path()
{
    return 'pinegrap/';
}

// The tags the files of a version are looked up under. A stable release is
// tagged v<version>; a beta build v<version>-beta.<YYYYMMDDHHMM>, which only
// the build file (data/update_build.json) can name, so its ref is asked first:
// it lists exactly the files that build shipped.
function pg_integrity_release_tags($version, $git_ref = '')
{
    $tags = ['v' . $version];

    if ((string) $git_ref !== '') {
        array_unshift($tags, (string) $git_ref);
    }

    return array_values(array_unique($tags));
}

// How many beta tags of a version the files on disk choose among. The newest
// ALWAYS are fetched every time (their extra files protect a retired build's
// files from Quarantine); older ones, newest first, up to MAX, only while no
// tree matches the files: a site with no build file (a fresh install from the
// full package, files copied by hand) cannot update to another build of its
// version (#3204), so it stays on its build while newer betas are tagged, and
// once three newer existed its 4,000 files were judged by another build's
// tree and some 500 reported as missing or tampered.
define('PG_INTEGRITY_BETA_TAGS_ALWAYS', 3);
define('PG_INTEGRITY_BETA_TAGS_MAX', 12);

// More files off than a hand fix explains (the Security Scan's own limit,
// PG_SECURITY_REFERENCE_MISMATCH_MAX): the cached tree may be the build's
// before, so GitHub is asked at once which build is on disk.
define('PG_INTEGRITY_BUILD_OFF_MAX', 10);

// How often in an hour that is done beside the hourly attempt. One search may
// be 17 requests, and GitHub answers 60 an hour to an address.
define('PG_INTEGRITY_EARLY_ASKS_MAX', 2);

// The branches of the software's repository a checkout's commit has to lie on.
define('PG_INTEGRITY_BRANCHES', 'development,main');

// The git_ref of the beta build this installation runs, '' when none is
// recorded. The update channel does not matter: a site switched back to
// Stable keeps the beta's files until a stable release replaces them (that
// update deletes the build file), so the stable tag would list files it never
// received.
function pg_integrity_build_ref($path = null, $code_version = null)
{
    if (!function_exists('pg_update_build_read')) {
        return '';
    }

    return pg_update_build_read($path, $code_version)['git_ref'];
}

// What the cached GitHub tree is kept under: the version, and the build's ref
// when one is asked, so another build of the same version is fetched anew.
function pg_integrity_reference_key($version, $git_ref)
{
    return (string) $version . (((string) $git_ref !== '') ? '@' . $git_ref : '');
}

// Is a cached GitHub tree the reference of the build installed: of this
// version, kept under this build's key (a cache without a key counts as its
// version), with files? Beta builds of one version share the version, so the
// version alone would judge a new build by the previous build's tree. The
// integrity check and the Security Scan both take their reference only
// through this test.
function pg_integrity_reference_current($cache, $version, $git_ref)
{
    if (!is_array($cache) || !isset($cache['version'], $cache['files']) || !is_array($cache['files']) || empty($cache['files'])) {
        return false;
    }

    if ((string) $cache['version'] !== (string) $version) {
        return false;
    }

    $key = isset($cache['key']) ? (string) $cache['key'] : (string) $cache['version'];

    return $key === pg_integrity_reference_key($version, $git_ref);
}

/**
 * GET over https for the integrity check. Returns ['status' => int, 'body' =>
 * string], or false when no answer arrived at all (no route, TLS failure,
 * timeout).
 *
 * Whoever answers this request decides which files count as genuine, so it is
 * made with the same certificate verification as an update download
 * (pg_curl_tls()) and never falls back to an unverified connection. The
 * timeouts are short because the System Status widget waits for the answer.
 */
function pg_integrity_http_get($url, $headers)
{
    $user_agent = function_exists('pinegrap_user_agent') ? pinegrap_user_agent() : 'Pinegrap';

    if (function_exists('curl_init') && function_exists('pg_curl_run')) {
        // The tree of a release is over a megabyte of JSON; compressed it is a
        // quarter of that.
        $answer = pg_curl_run('GET', $url, [
            'headers'         => $headers,
            'timeout'         => 10,
            'connect_timeout' => 3,
            'follow'          => 3,
            'max_size'        => 16 * 1024 * 1024,
            'encoding'        => true,
        ]);

        if ($answer['errno'] !== 0) {
            return false;
        }

        return ['status' => $answer['status'], 'body' => $answer['body']];
    }

    $context = stream_context_create([
        'http' => [
            'timeout' => 10,
            'ignore_errors' => true,
            'header' => implode("\r\n", array_merge($headers, ['User-Agent: ' . $user_agent])),
        ],
    ]);

    // The response headers are taken from the stream: PHP 8.5 deprecates the
    // variable file_get_contents() leaves them in and reports any read of it
    // when this file is compiled, on every request that loads it.
    $stream = @fopen($url, 'rb', false, $context);

    if ($stream === false) {
        return false;
    }

    $meta = stream_get_meta_data($stream);
    $body = stream_get_contents($stream);
    fclose($stream);

    $response_headers = (isset($meta['wrapper_data']) && is_array($meta['wrapper_data'])) ? $meta['wrapper_data'] : [];

    if ($body === false || empty($response_headers)) {
        return false;
    }

    // The last status line is the answer after any redirect.
    $status = 0;

    foreach ($response_headers as $line) {
        if (is_string($line) && preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $match)) {
            $status = (int) $match[1];
        }
    }

    return ['status' => $status, 'body' => (string) $body];
}

/**
 * The files of a release as its tag on GitHub lists them.
 *
 * The tag's tree is the reference: it names every file by its git blob SHA-1,
 * and it is exactly what GitHub hands out for that release - a clone, a source
 * archive, a package built from the tag. Nothing has to be generated or
 * uploaded for it, and nothing on a development machine can leak into it.
 *
 * With the software directory given ($base_path) the files on disk choose
 * the tag among the build on record ($git_ref, from data/update_build.json),
 * v<version> and the beta builds of the version (the newest three always,
 * older ones only while no tree matches exactly, PG_INTEGRITY_BETA_TAGS_MAX
 * at most): the tree with the fewest files missing or changed, then the one
 * listing more files, then the earlier. The record cannot be trusted alone: only the updater writes it, so
 * files put in place by hand (FTP, a backup, the old updater, which writes no
 * build file at all) leave it naming another build, and every file that build
 * lacks read as unknown. A file changed on a tampered site matches no tag, so
 * it is still reported.
 *
 * The result is kept under the key the record asks for
 * (pg_integrity_reference_key()), so pg_integrity_reference_current() stays
 * the one test. 'other_builds' lists the files only the other trees of the
 * version list: no product file of any build is moved to quarantine.
 *
 * A checkout names its commit; one that lies on a branch of the software's own
 * repository is asked for first and answers alone when every file is its.
 *
 * Returns ['version', 'key', 'tag', 'sha', 'fetched', 'files' => [relative
 * path => blob SHA-1], 'partial' => true when GitHub stopped answering before
 * the search was over, 'other_builds' => [relative path]] for the files in
 * scope; 'not_released' when none of the
 * version's tags exists (a build between two releases, a branch, a fork); false
 * when GitHub could not be asked or its answer cannot be used (no route, rate
 * limit, TLS failure, a truncated or unreadable tree).
 *
 * $get answers like pg_integrity_http_get() (a test passes its own).
 */
function pg_integrity_github_reference($version, $ignored_files, $git_ref = '', $base_path = null, $get = null)
{
    $get = ($get === null) ? 'pg_integrity_http_get' : $get;

    // Without the software directory the first tag that exists answers.
    if ($base_path === null) {
        foreach (pg_integrity_release_tags($version, $git_ref) as $tag) {
            $reference = pg_integrity_github_tree($version, $git_ref, $tag, $ignored_files, $get);

            if ($reference !== 404) {
                if (is_array($reference)) {
                    $reference['other_builds'] = [];
                }

                return $reference;
            }
        }

        return 'not_released';
    }

    $best = null;
    $best_count = PHP_INT_MAX;
    $seen = [];
    $tried = [];
    $tags = pg_integrity_release_tags($version, $git_ref);
    $listed = false;
    $betas_tried = 0;

    $partial = false;
    $commit = pg_integrity_checkout_commit($base_path);

    if ($commit !== '') {
        $ours = pg_integrity_commit_is_ours($commit, $get);
        $reference = ($ours === true) ? pg_integrity_github_tree($version, $git_ref, $commit, $ignored_files, $get) : (($ours === null) ? false : 404);

        if ($reference === false) {
            return false;
        }

        if (is_array($reference)) {
            $best = $reference;
            $best_count = pg_integrity_tree_mismatches($reference['files'], $base_path, $ignored_files);
            $seen = $reference['files'];
            // An updated checkout holds a build's files beside its old commit.
            $tags = ($best_count === 0) ? [] : $tags;
            $listed = ($best_count === 0);
        }
    }

    while (true) {
        // Past the newest PG_INTEGRITY_BETA_TAGS_ALWAYS betas an older build
        // is asked only while no tree matches the files exactly.
        if ($listed && ($betas_tried >= PG_INTEGRITY_BETA_TAGS_ALWAYS) && ($best !== null) && ($best_count === 0)) {
            break;
        }

        $tag = array_shift($tags);

        if ($tag === null) {
            if ($listed) {
                break;
            }

            // Then the beta builds of the version, newest first.
            $listed = true;
            $beta_tags = pg_integrity_beta_tags($version, $get, PG_INTEGRITY_BETA_TAGS_MAX);

            // GitHub could not be asked for them.
            if ($beta_tags === false) {
                if ($best === null) {
                    return false;
                }

                $partial = ($best_count > 0);
                break;
            }

            $tags = array_values(array_diff($beta_tags, $tried));
            continue;
        }

        $tried[] = $tag;

        if ($listed) {
            $betas_tried++;
        }

        $reference = pg_integrity_github_tree($version, $git_ref, $tag, $ignored_files, $get);

        if ($reference === 404) {
            continue;
        }

        // GitHub stopped answering: what was found so far, if anything.
        if ($reference === false) {
            if ($best === null) {
                return false;
            }

            $partial = ($best_count > 0);

            break;
        }

        $seen += $reference['files'];

        // The fewest files missing or changed; on a tie the tree that lists
        // more files (a newer build that only added some), then the earlier.
        $count = pg_integrity_tree_mismatches($reference['files'], $base_path, $ignored_files, ($best === null) ? PHP_INT_MAX : $best_count + 1);

        if (($best === null) || ($count < $best_count) || (($count === $best_count) && (count($reference['files']) > count($best['files'])))) {
            $best = $reference;
            $best_count = $count;
        }
    }

    if ($best === null) {
        return 'not_released';
    }

    $best['key'] = pg_integrity_reference_key($version, $git_ref);
    $best['partial'] = $partial;
    $best['other_builds'] = array_values(array_diff(array_keys($seen), array_keys($best['files'])));
    sort($best['other_builds']);

    return $best;
}

/**
 * Should the integrity check ask GitHub again although its cached tree is
 * not 12 hours old? Yes when the files on disk no longer match it (they were
 * replaced without the updater, which leaves the build file naming the build
 * before them), the hourly limit of github_attempt allows it, and the tree
 * was not just fetched.
 */
function pg_integrity_reference_refetch($mismatches, $may_ask, $just_fetched)
{
    return ((int) $mismatches > 0) && $may_ask && !$just_fetched;
}

/**
 * Is GitHub asked which build the files are although the hourly attempt was
 * made? For more files than a hand fix explains, or any in a checkout that
 * has moved to another commit than the list's. Once for each state of the files, and within
 * PG_INTEGRITY_EARLY_ASKS_MAX an hour. Pure.
 *
 * @param int    $mismatches files missing or changed
 * @param string $files      pg_integrity_files_state()
 * @param string $asked      the state GitHub was last asked about
 * @param int[]  $early      when it was asked so
 * @param int    $now
 * @param bool   $pulled     the checkout holds another commit than the list's
 * @return bool
 */
function pg_integrity_ask_early($mismatches, $files, $asked, array $early, $now, $pulled = false)
{
    return ((int) $mismatches > ($pulled ? 0 : PG_INTEGRITY_BUILD_OFF_MAX))
        && ((string) $files !== (string) $asked)
        && (count(pg_integrity_early_asks($early, $now)) < PG_INTEGRITY_EARLY_ASKS_MAX);
}

/** The early asks of the last hour; a time ahead of the clock counts. Pure. */
function pg_integrity_early_asks(array $early, $now)
{
    return array_values(array_filter(array_map('intval', $early), function ($at) use ($now) {
        return ((int) $now - $at) < 3600;
    }));
}

/**
 * The files that are off as one value: their names and what they hold now, so
 * a further change is another state.
 *
 * @param string   $base_path
 * @param string[] $paths relative paths, missing or changed
 * @return string
 */
function pg_integrity_files_state($base_path, array $paths)
{
    $held = array();

    foreach ($paths as $path) {
        $held[$path] = (string) @hash_file('sha256', $base_path . '/' . $path);
    }

    ksort($held);

    return hash('sha256', (string) json_encode($held));
}

/** What is said of files compared while GitHub could not name their build. */
function pg_integrity_older_list_text()
{
    return lang('GitHub could not be asked for the list of the installed build, so the files were compared with the list this site had, which may be of an older build.');
}

/**
 * What names the build on disk, read anew: the build file's ref and the
 * version list, the last files a replacement writes. '' while files are being
 * replaced. A check whose files changed under it finds another answer at its
 * end than at its start.
 *
 * @return string
 */
function pg_integrity_build_stamp()
{
    if (function_exists('pg_update_replacing_active') && pg_update_replacing_active()) {
        return '';
    }

    clearstatcache();

    return md5(pg_integrity_build_ref() . '|' . (string) @file_get_contents(PG_FUNCTIONS_DIR . '/includes/migrations/versions.php'));
}

/**
 * The commit a git checkout of the software says it holds, '' for none. The
 * software lies in a folder of its repository, so .git is looked for there and
 * one folder above; in a worktree it is a file that names the folder.
 *
 * @param string $base_path the software directory
 * @return string 40 hex digits or ''
 */
function pg_integrity_checkout_commit($base_path)
{
    foreach ([$base_path, dirname((string) $base_path)] as $folder) {
        $git = $folder . '/.git';

        if (@is_file($git) && preg_match('/^gitdir: (.+)$/m', (string) @file_get_contents($git, false, null, 0, 4096), $match)) {
            $git = trim($match[1]);
            $git = preg_match('/^(\/|[A-Za-z]:)/', $git) ? $git : $folder . '/' . $git;
        }

        if (!@is_file($git . '/HEAD')) {
            continue;
        }

        $head = trim((string) @file_get_contents($git . '/HEAD', false, null, 0, 4096));

        if (preg_match('/^ref: (refs\/[A-Za-z0-9._\/+-]+)$/', $head, $match) && (strpos($match[1], '..') === false)) {
            $common = trim((string) @file_get_contents($git . '/commondir', false, null, 0, 4096));
            $common = ($common === '') ? $git : (preg_match('/^(\/|[A-Za-z]:)/', $common) ? $common : $git . '/' . $common);
            $head = trim((string) @file_get_contents($common . '/' . $match[1], false, null, 0, 4096));

            if (($head === '') && preg_match('/^([0-9a-f]{40}) ' . preg_quote($match[1], '/') . '$/m', (string) @file_get_contents($common . '/packed-refs'), $packed)) {
                $head = $packed[1];
            }
        }

        return preg_match('/^[0-9a-f]{40}$/', $head) ? $head : '';
    }

    return '';
}

/**
 * Does a commit lie on a branch of the software's own repository? GitHub says
 * it: a commit it can name but that is on none of them, a fork's, does not
 * pass.
 *
 * @param string   $commit
 * @param callable $get
 * @return bool|null null when GitHub could not be asked
 */
function pg_integrity_commit_is_ours($commit, $get)
{
    foreach (explode(',', PG_INTEGRITY_BRANCHES) as $branch) {
        // The second page of one commit each: without the list of files.
        $response = call_user_func(
            $get,
            'https://api.github.com/repos/' . pg_integrity_github_repository() . '/compare/' . $commit . '...' . $branch . '?per_page=1&page=2',
            ['Accept: application/vnd.github+json', 'X-GitHub-Api-Version: 2022-11-28']
        );

        if (is_array($response) && ($response['status'] === 404)) {
            return false;
        }

        $answer = (is_array($response) && ($response['status'] === 200)) ? json_decode($response['body'], true) : null;

        if (!is_array($answer) || !isset($answer['behind_by'], $answer['merge_base_commit']['sha'])) {
            return null;
        }

        if (((int) $answer['behind_by'] === 0) && ((string) $answer['merge_base_commit']['sha'] === (string) $commit)) {
            return true;
        }
    }

    return false;
}

/**
 * One tag's tree as a reference (pg_integrity_github_reference()), 404 when
 * the tag does not exist, false when GitHub could not be asked or its answer
 * cannot be used.
 */
function pg_integrity_github_tree($version, $git_ref, $tag, $ignored_files, $get)
{
    $software_path = pg_integrity_github_software_path();

    $response = call_user_func(
        $get,
        // The software's folder alone: the whole repository's tree is three
        // times as long and near the 7 MB at which GitHub cuts it.
        'https://api.github.com/repos/' . pg_integrity_github_repository() . '/git/trees/' . rawurlencode($tag . ':' . rtrim($software_path, '/')) . '?recursive=1',
        ['Accept: application/vnd.github+json', 'X-GitHub-Api-Version: 2022-11-28']
    );

    if (!is_array($response)) {
        return false;
    }

    if ($response['status'] === 404) {
        return 404;
    }

    if ($response['status'] !== 200) {
        return false;
    }

    $tree = json_decode($response['body'], true);

    // A truncated tree lists only part of the release; the rest would go
    // unchecked without anything saying so.
    if (!is_array($tree) || !isset($tree['tree']) || !is_array($tree['tree']) || !empty($tree['truncated'])) {
        return false;
    }

    $files = [];

    foreach ($tree['tree'] as $entry) {
        // Blobs only: directories, submodules and symbolic links (mode
        // 120000) are not files that can be hashed on disk.
        if (
            !is_array($entry) ||
            !isset($entry['type'], $entry['path'], $entry['sha'], $entry['mode']) ||
            $entry['type'] !== 'blob' ||
            $entry['mode'] === '120000' ||
            !preg_match('/^[0-9a-f]{40}$/', (string) $entry['sha'])
        ) {
            continue;
        }

        $relative_path = (string) $entry['path'];

        if (pg_integrity_in_scope($relative_path, $ignored_files)) {
            $files[$relative_path] = (string) $entry['sha'];
        }
    }

    if (empty($files)) {
        return false;
    }

    ksort($files);

    return [
        'version' => (string) $version,
        'key' => pg_integrity_reference_key($version, $git_ref),
        'tag' => $tag,
        'sha' => isset($tree['sha']) ? (string) $tree['sha'] : '',
        'fetched' => time(),
        'files' => $files,
    ];
}

/**
 * The beta tags of a version on GitHub (v<version>-beta.<YYYYMMDDHHMM>),
 * newest first, at most $limit of them; false when GitHub could not be asked.
 */
function pg_integrity_beta_tags($version, $get = null, $limit = 3)
{
    $get = ($get === null) ? 'pg_integrity_http_get' : $get;
    $prefix = 'v' . $version . '-beta.';

    $response = call_user_func(
        $get,
        'https://api.github.com/repos/' . pg_integrity_github_repository() . '/git/matching-refs/tags/' . rawurlencode($prefix),
        ['Accept: application/vnd.github+json', 'X-GitHub-Api-Version: 2022-11-28']
    );

    if (is_array($response) && ($response['status'] === 404)) {
        return [];
    }

    if (!is_array($response) || ($response['status'] !== 200)) {
        return false;
    }

    $refs = json_decode($response['body'], true);
    $tags = [];

    foreach (is_array($refs) ? $refs : [] as $ref) {
        $name = (is_array($ref) && isset($ref['ref'])) ? (string) $ref['ref'] : '';

        if (preg_match('/^refs\/tags\/(' . preg_quote($prefix, '/') . '[0-9]{12})$/', $name, $match)) {
            $tags[] = $match[1];
        }
    }

    // The stamp is UTC year to minute, so the newest sorts last.
    rsort($tags, SORT_STRING);

    return array_slice(array_values(array_unique($tags)), 0, $limit);
}

/**
 * A reference path that may be hashed: relative, inside the software
 * directory, not an ignored name. The reference arrives over the network, so
 * anything absolute, with a drive letter or with a .. segment is refused
 * rather than resolved. '' when refused.
 */
function pg_integrity_safe_relative_path($relative_path, $ignored_files)
{
    $relative_path = str_replace('\\', '/', (string) $relative_path);

    if (
        $relative_path === '' ||
        $relative_path[0] === '/' ||
        strpos($relative_path, '..') !== false ||
        preg_match('#^[a-zA-Z]:#', $relative_path) === 1 ||
        in_array(basename($relative_path), $ignored_files)
    ) {
        return '';
    }

    return $relative_path;
}

/**
 * How many files of a tree ($files: relative path => blob SHA-1) are missing
 * or differ under $base_path, counted up to $stop.
 */
function pg_integrity_tree_mismatches($files, $base_path, $ignored_files, $stop = PHP_INT_MAX)
{
    $count = 0;

    foreach ($files as $relative_path => $blob_sha) {
        $relative_path = pg_integrity_safe_relative_path($relative_path, $ignored_files);

        if ($relative_path === '') {
            continue;
        }

        $full_path = $base_path . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative_path);
        $intact = is_file($full_path) && pg_integrity_git_blob_matches($full_path, (string) $blob_sha);

        if (!$intact && (++$count >= $stop)) {
            return $count;
        }
    }

    return $count;
}

/**
 * Lets the next check_directory_file_integrity() hash the files again, where
 * its answer of the last hour is not good enough.
 *
 * @return void
 */
function pg_integrity_look_again()
{
    $path = PG_FUNCTIONS_DIR . '/data/temp/hash_reference_state.json';
    $state = is_file($path) ? json_decode((string) @file_get_contents($path), true) : null;

    if (is_array($state)) {
        @file_put_contents($path, json_encode(array('last_local_check' => 0) + $state, JSON_PRETTY_PRINT));
    }
}

/**
 * When a file of the software was last written, by the inode's change time:
 * a copy that keeps the files' own dates still sets it. A stamp in the future
 * says nothing and is passed over.
 *
 * @param int $now
 * @return int unix time, 0 when nothing could be read
 */
function pg_integrity_last_written($now)
{
    clearstatcache();
    $last = 0;
    $ignored = pg_integrity_ignored_files();
    $look = function ($path) use (&$last, $now, $ignored) {
        $at = in_array(basename($path), $ignored, true) ? 0 : (int) @filectime($path);
        $last = ($at <= $now) ? max($last, $at) : $last;
    };

    foreach ((array) glob(PG_FUNCTIONS_DIR . '/*.php') as $path) {
        $look($path);
    }

    foreach (array_merge(pg_integrity_scope_directories(), array('assets')) as $directory) {
        if (!is_dir(PG_FUNCTIONS_DIR . '/' . $directory)) {
            continue;
        }

        try {
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR . '/' . $directory, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::LEAVES_ONLY, RecursiveIteratorIterator::CATCH_GET_CHILD) as $file) {
                $look((string) $file);
            }
        } catch (\UnexpectedValueException $e) {
            continue;
        }
    }

    return $last;
}

/**
 * Verifies the shipped source files - those directly in the software directory
 * and everything under pg_integrity_scope_directories() - against a reference,
 * to detect tampered or missing files. Ignores server-generated files like
 * error_log, .htaccess, etc.
 *
 * The reference is one of three things:
 *
 *   - Generated on THIS installation for THIS version by _software_create_hash.php
 *     (data/temp/hash_reference.json, stamped "_generated": host, version, time).
 *     That is the ground truth on the development machine, which runs code no
 *     release has been tagged for yet. Compared hourly, SHA-256 of the file as it
 *     is and then with CRLF read as LF.
 *   - In a git checkout, the commit it names, when GitHub finds it on a branch of
 *     the software's own repository (pg_integrity_commit_is_ours()).
 *   - Everywhere else, the release's tag on GitHub (pg_integrity_github_reference()):
 *     the tree of v<version>, cached in data/temp/hash_reference_github.json and
 *     fetched again every 12 hours, so a cache an intruder rewrote to match their
 *     files is replaced by the copy they cannot rewrite. The files are compared
 *     hourly by git blob SHA-1 (pg_integrity_git_blob_matches()).
 *
 * The reference used to be a file generated on the development machine and
 * published on kodpen.com. It was hashed from the development working tree, so
 * it listed files that were never pushed, files still being edited and local
 * leftovers, and every installation made from GitHub reported them as missing
 * or tampered with. The tag cannot carry any of that.
 *
 * The check's own bookkeeping - when it last ran, what it found, when it last
 * asked GitHub - lives in data/temp/hash_reference_state.json.
 *
 * Returns 'success', 'missing_or_tampered_files', 'unable_to_fetch_reference'
 * (no reference for this version: not tagged yet, or GitHub not reachable),
 * 'unable_to_resolve_directory' or 'version_not_defined'.
 *
 * @param bool $asked GitHub has just chosen the tree by these files (its own
 *                    second pass)
 * @return string
 */
function check_directory_file_integrity($asked = false)
{
    $reference_file = 'data/temp/hash_reference.json';
    $github_file = 'data/temp/hash_reference_github.json';
    $state_file = 'data/temp/hash_reference_state.json';

    $ignored_files = pg_integrity_ignored_files();

    // Get current software version (must be defined as a constant)
    $current_version = defined('VERSION') ? (string) VERSION : null;
    if ($current_version === null) {
        log_activity(lang('VERSION constant not defined.'), 'SYSTEM');
        return 'version_not_defined';
    }

    // The bookkeeping
    $state = [
        'last_local_check' => 0,
        'last_local_result' => null,
        'reference_stamp' => '',
        'github_attempt' => 0,
        'github_attempt_version' => '',
        'asked_state' => '',
        'early_asks' => [],
        'older_list' => false,
    ];

    if (is_file($state_file)) {
        $saved_state = json_decode((string) @file_get_contents($state_file), true);

        if (is_array($saved_state)) {
            $state = array_merge($state, $saved_state);
        }
    }

    // An update, a repair or a rollback is writing the files: they are
    // neither build until it ends, so nothing is hashed or fetched now and
    // the last answer stands (pg_update_replacing_mark()).
    if (function_exists('pg_update_replacing_active') && pg_update_replacing_active()) {
        return is_string($state['last_local_result']) ? $state['last_local_result'] : 'unable_to_fetch_reference';
    }

    $save_state = function () use (&$state, $state_file) {
        if (!is_dir(dirname($state_file))) {
            @mkdir(dirname($state_file), 0755, true);
        }

        @file_put_contents($state_file, json_encode($state, JSON_PRETTY_PRINT));
    };

    $base_path = getcwd();
    if ($base_path === false) {
        log_activity(lang('Unable to resolve current working directory.'), 'SYSTEM');
        return 'unable_to_resolve_directory';
    }

    // A reference generated on this host for this version is the truth here.
    $local_reference = is_file($reference_file) ? json_decode((string) @file_get_contents($reference_file), true) : null;
    $generated = (is_array($local_reference) && isset($local_reference['_generated']) && is_array($local_reference['_generated'])) ? $local_reference['_generated'] : null;

    $authoritative = ($generated !== null)
        && isset($generated['version'], $generated['host'])
        && ((string) $generated['version'] === $current_version)
        && (strtolower((string) $generated['host']) === pg_integrity_host());

    // Only a GitHub tree is chosen again when the files no longer match it.
    $may_ask = false;
    $just_fetched = true;
    $git_ref = '';
    $reference_key = '';
    $github = null;

    if ($authoritative) {
        $expected = pg_integrity_reference_files($local_reference);

        if (empty($expected)) {
            log_activity(lang('Hash reference file is corrupted, unreadable, or empty.'), 'SYSTEM');
            return 'unable_to_resolve_directory';
        }

        $reference_stamp = md5('local|' . @filemtime($reference_file) . '|' . @filesize($reference_file) . '|' . json_encode($generated));
    } else {
        $github = is_file($github_file) ? json_decode((string) @file_get_contents($github_file), true) : null;
        $git_ref = pg_integrity_build_ref();
        $reference_key = pg_integrity_reference_key($current_version, $git_ref);

        $usable = pg_integrity_reference_current($github, $current_version, $git_ref)
            && isset($github['fetched']);

        $now = time();

        // Fetched again every 12 hours. A failed attempt is not repeated within
        // the hour for the same version, so an unreachable GitHub or a spent rate
        // limit is not asked on every request; a new version is asked at once.
        $due = !$usable || (($now - (int) $github['fetched']) >= 43200);
        $may_ask = ((string) $state['github_attempt_version'] !== $reference_key)
            || (($now - (int) $state['github_attempt']) >= 3600);
        $just_fetched = false;

        if ($due && $may_ask) {
            $just_fetched = true;
            $state['github_attempt'] = $now;
            $state['github_attempt_version'] = $reference_key;

            $fetched = pg_integrity_github_reference($current_version, $ignored_files, $git_ref, $base_path);

            // Logged when the reference goes missing, not on every hourly retry.
            $was_unavailable = ($state['last_local_result'] === 'unable_to_fetch_reference');

            if (is_array($fetched)) {
                if (!is_dir(dirname($github_file))) {
                    @mkdir(dirname($github_file), 0755, true);
                }

                @file_put_contents($github_file, json_encode($fetched, JSON_PRETTY_PRINT));

                $github = $fetched;
                $usable = true;
            } elseif ($fetched === 'not_released') {
                // No tag for this version: a cached tree cannot be right either.
                $usable = false;

                if (!$was_unavailable) {
                    log_activity(
                        lang([
                            'string' => 'Version {var:1} is not tagged on GitHub, so its files cannot be verified until it is released.',
                            'vars' => [$current_version],
                        ]),
                        'SYSTEM'
                    );
                }
            } else {
                // GitHub could not be asked; a cached tree of this version stays in use.
                if (!$usable && !$was_unavailable) {
                    log_activity(lang('Unable to fetch remote hash reference.'), 'SYSTEM');
                }
            }
        }

        if (!$usable) {
            $state['last_local_check'] = $now;
            $state['last_local_result'] = 'unable_to_fetch_reference';
            $save_state();

            return 'unable_to_fetch_reference';
        }

        $expected = [];

        foreach ($github['files'] as $relative_path => $blob_sha) {
            if (is_string($blob_sha) && preg_match('/^[0-9a-f]{40}$/', $blob_sha)) {
                $expected[$relative_path] = $blob_sha;
            }
        }

        $reference_stamp = md5('github|' . (isset($github['tag']) ? $github['tag'] : '') . '|' . (isset($github['sha']) ? $github['sha'] : '') . '|' . (int) $github['fetched']);
    }

    $last_answer = is_string($state['last_local_result']) ? $state['last_local_result'] : 'unable_to_fetch_reference';

    // A regenerated, fetched or replaced reference must not be answered from the
    // cached result of the previous one.
    if ($state['reference_stamp'] !== $reference_stamp) {
        $state['last_local_check'] = 0;
        $state['last_local_result'] = null;
        $state['reference_stamp'] = $reference_stamp;
    }

    // Short-circuit: return cached result if the local file hash run is less than 1 hour old.
    if (($state['last_local_result'] !== null) && ((time() - (int) $state['last_local_check']) < 3600)) {
        return $state['last_local_result'];
    }

    $build_stamp = pg_integrity_build_stamp();

    // An update, a repair or a rollback that began since: part of the files
    // were read before it and part after, so nothing is concluded or kept.
    $moved = function () use ($build_stamp) {
        return ($build_stamp === '') || (pg_integrity_build_stamp() !== $build_stamp);
    };

    // Array to collect tampered or missing files
    $tampered_files = [];
    $off_paths = [];

    // Compare each expected hash with the file on disk.
    //
    // The reference arrives over the network, so a path out of it is treated as
    // untrusted input: anything absolute, anything with a drive letter and
    // anything containing a .. segment is refused rather than resolved. Only
    // files inside the software directory are ever hashed.
    foreach ($expected as $relative_path => $expected_hash) {
        $relative_path = pg_integrity_safe_relative_path($relative_path, $ignored_files);

        if ($relative_path === '') {
            continue;
        }

        $full_path = $base_path . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative_path);

        if (!file_exists($full_path)) {
            $tampered_files[] = $relative_path . ' (missing)';
            $off_paths[] = $relative_path;
            continue;
        }

        if ($authoritative) {
            // Byte for byte first: what a reference made before
            // pg_integrity_hash_file() holds, and what every file whose line
            // endings were never converted matches.
            $intact = (hash_file('sha256', $full_path) === $expected_hash)
                || (pg_integrity_hash_file($full_path) === $expected_hash);
        } else {
            $intact = pg_integrity_git_blob_matches($full_path, $expected_hash);
        }

        if (!$intact) {
            $tampered_files[] = $relative_path;
            $off_paths[] = $relative_path;
        }
    }

    if ($moved()) {
        return $last_answer;
    }

    // The files no longer match the cached tree: they may have been replaced
    // by another build's without the updater. The files choose the tree again
    // and, when they choose another, are compared with it before anything is
    // reported: inside the hourly limit, and for more files than a hand fix
    // explains at once (pg_integrity_ask_early()).
    $commit = ($authoritative || empty($off_paths)) ? '' : pg_integrity_checkout_commit($base_path);
    $pulled = ($commit !== '') && ($commit !== (isset($github['tag']) ? (string) $github['tag'] : ''));
    $many = $pulled || (!$authoritative && (count($off_paths) > PG_INTEGRITY_BUILD_OFF_MAX));
    $answered = $just_fetched ? is_array($fetched) : $asked;

    if (!$authoritative && !$asked && !$just_fetched && !empty($off_paths)) {
        // Asked about these very files before, the answer then still counts.
        $files_state = $many ? pg_integrity_files_state($base_path, $off_paths) : '';
        $early = !$may_ask && pg_integrity_ask_early(count($off_paths), $files_state, $state['asked_state'], (array) $state['early_asks'], time(), $pulled);
        $answered = $many && ($files_state === $state['asked_state']) && empty($state['older_list']);

        if ($early || pg_integrity_reference_refetch(count($off_paths), $may_ask, $just_fetched)) {
            if ($early) {
                $state['early_asks'] = array_merge(pg_integrity_early_asks((array) $state['early_asks'], time()), [time()]);
            }

            $state['github_attempt'] = time();
            $state['github_attempt_version'] = $reference_key;
            $state['asked_state'] = $files_state;
            $save_state();

            $fetched = pg_integrity_github_reference($current_version, $ignored_files, $git_ref, $base_path);

            if ($moved()) {
                return $last_answer;
            }

            $answered = ($fetched !== false);

            if (is_array($fetched)) {
                @file_put_contents($github_file, json_encode($fetched, JSON_PRETTY_PRINT));
                $github['partial'] = $fetched['partial'];

                if ((string) $fetched['tag'] !== (isset($github['tag']) ? (string) $github['tag'] : '')) {
                    return check_directory_file_integrity(true);
                }
            }
        }
    }

    $local_result = empty($tampered_files) ? 'success' : 'missing_or_tampered_files';

    // Reported all the same; the log and the alert say what they were
    // compared with.
    $state['older_list'] = $many && (!$answered || !empty($github['partial']));

    // Persist the result so the next request within 1 hour can skip the
    // per-file hashing entirely.
    $state['last_local_check'] = time();
    $state['last_local_result'] = $local_result;
    $save_state();

    // If tampered or missing files are found, log them
    if ($local_result === 'missing_or_tampered_files') {
        $output_names = '';
        foreach ($tampered_files as $tampered_file) {
            $output_names .= " " . $tampered_file . ", ";
        }

        log_activity(
            lang([
                'string' => 'Tampered or missing files detected: {var:1}',
                'vars' => [$output_names]
            ])
            . ($state['older_list'] ? ' ' . pg_integrity_older_list_text() : ''),
            'SYSTEM'
        );
    }

    return $local_result;
}

/**
 * Checks whether the current request is securely served over HTTPS
 * and returns 'success' or 'warning' for UI feedback. The answer is Secure
 * Mode's own (check_if_request_is_secure(): direct TLS, or a forwarded
 * header from a trusted peer), so the card and the guard never disagree.
 */
function check_ssl_status()
{
    return pg_ssl_status_reading(
        check_if_request_is_secure(),
        function_exists('pg_cron_is_background_run') && pg_cron_is_background_run(),
        defined('URL_SCHEME') ? URL_SCHEME : ''
    );
}

/**
 * The SSL reading, 'success' or 'warning'. A request that came over HTTPS
 * answers it. A scheduled run (the command line, the general job's
 * dispatcher) has no visitor's request to ask: there the scheme the site is
 * set to serve, Secure Mode's URL_SCHEME, is the reading, or the scheduled
 * Maintenance scan would cache "SSL is not active" for every reader. Pure.
 *
 * @param bool   $request_secure check_if_request_is_secure()
 * @param bool   $background     pg_cron_is_background_run()
 * @param string $url_scheme     URL_SCHEME
 * @return string
 */
function pg_ssl_status_reading($request_secure, $background, $url_scheme)
{
    if ($request_secure) {
        return 'success';
    }

    return ($background && ((string) $url_scheme === 'https://')) ? 'success' : 'warning';
}

/**
 * How the Scheduled Tasks check reads one job: 'never' (no finish
 * recorded), 'ok', 'stopped' (its last finish is older than its stale_after
 * while somebody still expects it, pg_ops_cron_expected()) or 'off' (as old,
 * for a job switched off: its own setting stops it, or the general job does
 * not run it). Pure.
 *
 * @param int  $last        its last recorded finish, 0 for none
 * @param int  $stale_after the catalogue's limit, in seconds
 * @param int  $now
 * @param bool $expected    pg_ops_cron_expected()
 * @return string
 */
function pg_system_status_cron_state($last, $stale_after, $now, $expected)
{
    if ((int) $last < 1) {
        return 'never';
    }

    if (((int) $now - (int) $last) > (int) $stale_after) {
        return $expected ? 'stopped' : 'off';
    }

    return 'ok';
}

/**
 * Function: pg_system_status_webhook_row
 * ------------------------------------------
 * How one subscription reads in the Webhooks tile: 'failing', 'stopped',
 * 'no_application' (its application is gone or switched off), 'expired'
 * (its application is past its expiry date), 'owner' (the owner of its
 * application is disabled or deleted) or 'active'. Only 'active' is
 * counted as being delivered to, so the test of the application is the
 * dispatcher's own (api_webhook_app_usable()). Pure; needs
 * includes/api/outbound/webhooks.php.
 *
 * Compatibility: PHP 7.1 - 8.6
 *
 * @param string $status api_webhooks.status
 * @param array  $app    api_app_state_row() of its application; status null when that is gone
 * @param int    $now
 * @return string
 */
function pg_system_status_webhook_row($status, $app, $now)
{
    if ($status === 'failing') {
        return 'failing';
    }

    if ($status === 'disabled') {
        return 'stopped';
    }

    if (api_webhook_app_usable($app, $now)) {
        return 'active';
    }

    if ((string) ($app['status'] ?? '') !== 'active') {
        return 'no_application';
    }

    return (api_app_hooks_blocked($app, $now) === 'owner') ? 'owner' : 'expired';
}

/**
 * Function: pg_storage_usage
 * ------------------------------------------
 * What this installation is holding, in bytes: the database, the backup
 * folder, the file library and the image derivatives made from it. Reported on the System Status card and scored
 * nowhere -- there is no size at which any of the three is wrong, and any
 * threshold set here would be a number invented in this file and charged to
 * sites that grew.
 *
 * Cached for six hours in a file of its own, NOT in the status cache. The
 * status cache turns over every ten minutes and two of these are cheap, but
 * the backup folder is a recursive walk over what can be gigabytes -- the same
 * walk backups.php does on its own screen, where the operator asked for it.
 * The dashboard did not ask for it, and a card that is drawn dozens of times a
 * day must not pay for it dozens of times a day. Sizes move slowly enough that
 * six hours is indistinguishable from live.
 *
 * Every figure is optional. information_schema is readable for one's own
 * schema on ordinary hosting but not everywhere, the backup folder may not
 * exist, and files.size is a column an old installation may predate. A null
 * simply leaves that line out rather than printing a confident zero.
 *
 * Compatibility: PHP 7.1 - 8.6
 * Returns: array('database' => int|null, 'backups' => int|null, 'files' => int|null,
 *                'images' => int|null, 'total' => int)
 */

function pg_storage_usage($force = false)
{
    $cache_file = PG_FUNCTIONS_DIR . '/data/temp/storage_usage.json';

    if (!$force && file_exists($cache_file)) {
        $cached = json_decode(file_get_contents($cache_file), true);
        if (is_array($cached) && isset($cached['ts']) && ((time() - $cached['ts']) < 21600)) {
            return $cached;
        }
    }

    // The storage engine's own estimate, which is what every other tool
    // reports for a MySQL database.
    $database = db_value(
        "SELECT SUM(data_length + index_length)
         FROM information_schema.TABLES
         WHERE table_schema = DATABASE()");

    $database = (($database === null) || ($database === '')) ? null : (int) $database;

    // From the table, not from a walk of the directory. files.size is written
    // when a file is stored and is the same number the file manager prints, so
    // reading it costs one scan of a small table instead of a stat per file --
    // and the two screens cannot come to disagree.
    $files = null;

    if (function_exists('waf_table_has_column') ? waf_table_has_column('files', 'size') : true) {
        $files_total = db_value("SELECT SUM(size) FROM files");
        $files = (($files_total === null) || ($files_total === '')) ? null : (int) $files_total;
    }

    // The expensive one, and the reason this function has a cache of its own.
    $backup_path = PG_FUNCTIONS_DIR . '/data/backups';
    $backups = is_dir($backup_path) ? (int) folderSize($backup_path) : null;

    // The image derivatives (includes/image_engine.php): a walk as well, of a
    // folder that grows with the pictures visitors look at.
    $image_path = function_exists('pg_image_derivative_directory') ? pg_image_derivative_directory() : '';
    $images = (($image_path !== '') && is_dir($image_path)) ? (int) folderSize($image_path) : null;

    $result = array(
        'ts'       => time(),
        'database' => $database,
        'backups'  => $backups,
        'files'    => $files,
        'images'   => $images,
        'total'    => (int) $database + (int) $backups + (int) $files + (int) $images,
    );

    $cache_dir = PG_FUNCTIONS_DIR . '/data/temp';

    if (!is_dir($cache_dir)) {
        mkdir($cache_dir, 0755, true);
    }

    file_put_contents($cache_file, json_encode($result));

    return $result;
}

/**
 * Function: pg_purge_caches
 * ------------------------------------------
 * Clears every cache this software controls and reports what was actually
 * cleared. Two callers: purge_cache.php, which is a screen and redirects, and
 * api.php, which answers the System Status widget in JSON without leaving the
 * dashboard. The work is written once here because a purge that clears
 * different things depending on which door it was opened from is a purge the
 * operator cannot reason about.
 *
 * Everything is reported only on confirmation. An unconditional list told the
 * operator a LiteSpeed purge had happened on IIS, and printed a file count that
 * was simply how many files the directory held.
 *
 * Compatibility: PHP 7.1 - 8.6
 * Returns: array('cleared' => array of string, 'failed' => array of string
 * (what was asked and refused, not escaped), 'message' => string)
 */

function pg_purge_caches()
{
    $cleared = array();

    // LiteSpeed server-level cache purge. Only claim this when the server
    // really is LiteSpeed; every other web server ignores the header without
    // complaint, so reporting it unconditionally told the operator a purge had
    // happened on Apache, nginx and IIS, where none had.
    $server_software = isset($_SERVER['SERVER_SOFTWARE']) ? $_SERVER['SERVER_SOFTWARE'] : '';
    $is_litespeed    = (stristr($server_software, 'litespeed') !== false) || isset($_SERVER['LSWS_EDITION']);

    if ($is_litespeed && !headers_sent()) {
        header('X-LiteSpeed-Purge: *');
        $cleared[] = 'LiteSpeed Cache';

        // Touching .htaccess makes LiteSpeed recycle its LSPHP workers and
        // reload config.
        $htaccess_file = PG_FUNCTIONS_DIR . '/.htaccess';
        if (file_exists($htaccess_file) && @touch($htaccess_file)) {
            $cleared[] = 'LiteSpeed Worker Reload (.htaccess)';
        }
    }

    // PHP OPcache (bytecode). function_exists() does not answer the question:
    // the extension can be compiled in while opcache.enable is off, and then
    // every function exists, returns false and emits a warning. Ask the cache
    // whether it is running, and treat "cannot tell" (opcache.restrict_api
    // hides the status) as "try anyway" -- a reset may still be permitted.
    $opcache_status  = function_exists('opcache_get_status') ? @opcache_get_status(false) : null;
    $opcache_running = is_array($opcache_status) ? !empty($opcache_status['opcache_enabled']) : null;

    $opcache_reset_ok = false;
    if (($opcache_running !== false) && function_exists('opcache_reset')) {
        if (@opcache_reset()) {
            $opcache_reset_ok = true;
            $cleared[] = 'OPcache (Reset)';
        }
    }

    // Per-file invalidation is a fallback for hosts that refuse the full reset
    // (opcache.restrict_api, or a control panel that disables opcache_reset).
    //
    // It used to run unconditionally, right after the reset had already emptied
    // the cache. opcache_invalidate() returns TRUE when "there was nothing to
    // invalidate", so every call succeeded and the counter reported how many
    // .php files exist on disk -- the identical number on every single purge.
    if (!$opcache_reset_ok && ($opcache_running !== false) && function_exists('opcache_invalidate')) {
        $root_dir = PG_FUNCTIONS_DIR . '/';
        $invalidated_count = 0;

        try {
            $directory = new RecursiveDirectoryIterator($root_dir, RecursiveDirectoryIterator::SKIP_DOTS);
            $iterator  = new RecursiveIteratorIterator($directory);

            foreach ($iterator as $file_info) {
                if ($file_info->isFile() && $file_info->getExtension() === 'php') {
                    if (@opcache_invalidate($file_info->getPathname(), true)) {
                        $invalidated_count++;
                    }
                }
            }
        } catch (Exception $e) {
            $php_files = glob($root_dir . '*.php');
            if (is_array($php_files)) {
                foreach ($php_files as $f) {
                    if (@opcache_invalidate($f, true)) {
                        $invalidated_count++;
                    }
                }
            }
        }

        if ($invalidated_count > 0) {
            $cleared[] = 'OPcache (' . $invalidated_count . ')';
        }
    }

    // APC / APCu (application cache). Report only when the extension actually
    // confirms the flush.
    if (function_exists('apc_clear_cache')) {
        $apc_user   = @apc_clear_cache('user');
        $apc_opcode = @apc_clear_cache('opcode');
        if ($apc_user || $apc_opcode) {
            $cleared[] = 'APC';
        }
    }
    if (function_exists('apcu_clear_cache')) {
        if (@apcu_clear_cache()) {
            $cleared[] = 'APCu';
        }
    }

    // The PHP stat cache was cleared here. It lives only for the duration of
    // the current request, so the call was discarded either way.

    // Touch backend CSS / JS. The backend header includes these as
    // "?v=filemtime(...)" query strings, so a new timestamp does reach the
    // browser. The minified copies, the script source and every source of
    // the stylesheet (pg_css_bundles()): a few files, bounded cost.
    $backend_dir   = PG_FUNCTIONS_DIR . '/assets/';
    $backend_files = array(
        $backend_dir . 'css/backend.min.css',
        $backend_dir . 'js/backend.src.js',
        $backend_dir . 'js/backend.min.js',
    );
    $css_bundles = pg_css_bundles();
    foreach ($css_bundles['assets/css/backend.min.css'] ?? array() as $css_source) {
        $backend_files[] = PG_FUNCTIONS_DIR . '/' . $css_source;
    }
    $backend_touched = 0;
    foreach ($backend_files as $f) {
        if (file_exists($f) && @touch($f)) {
            $backend_touched++;
        }
    }
    if ($backend_touched > 0) {
        $cleared[] = lang('Backend assets') . ' (' . $backend_touched . ')';
    }

    // Touch frontend system CSS / JS. Of the root *.min.css / *.min.js files
    // only frontend.<suffix>.js is linked with a ?v=filemtime(...) suffix
    // (get_page_content.php), so that is the file whose new timestamp reaches
    // the browser; the other files matched by the globs are touched harmlessly.
    //
    // These are kept because they ship inside the update package, and
    // ZipArchive::extractTo() preserves the archive's timestamps -- a freshly
    // updated file can land on disk with an mtime older than the copy the
    // visitor already holds. Nine files at most.
    $root             = PG_FUNCTIONS_DIR . '/';
    $frontend_touched = 0;
    $min_css = glob($root . '*.min.css');
    if (is_array($min_css)) {
        foreach ($min_css as $f) {
            if (@touch($f)) {
                $frontend_touched++;
            }
        }
    }
    $min_js = glob($root . '*.min.js');
    if (is_array($min_js)) {
        foreach ($min_js as $f) {
            if (@touch($f)) {
                $frontend_touched++;
            }
        }
    }
    if ($frontend_touched > 0) {
        $cleared[] = lang('Frontend assets') . ' (' . $frontend_touched . ')';
    }

    // Removed: bulk touch of theme files and uploaded images.
    //
    // Both directories are served by get_file.php, which sends
    // "Cache-Control: public, max-age=604800". While that max-age is fresh the
    // browser makes no request at all, so it never sees the new Last-Modified
    // and the 304 handshake further up in get_file.php never runs. Touching 63
    // theme files and 134 images changed nothing for a week, and the counts
    // printed on screen were simply how many files the directory held.
    //
    // Since output-time asset versioning landed, mtime reaches the browser
    // inside the URL, so editing a file invalidates it on its own. That also
    // inverts the old cost: touching every image would now hand each visitor a
    // full re-download of the whole media library for no reason.

    // Application file caches in data/temp. The System Status widget is served
    // from a 10 minute file cache, and the database health check behind it from
    // a separate 1 hour one. Without dropping these, a purge did nothing to the
    // one widget the operator is usually staring at while purging.
    //
    // data/temp/hash_reference.json is deliberately NOT touched: it is the file
    // integrity baseline, not a cache. Deleting it would make the integrity
    // check report a tampered installation.
    $temp_directory = PG_FUNCTIONS_DIR . '/data/temp/';
    $temp_cache_files = array(
        'system_status_cache.json',
        'db_health_cache.json',
        'storage_usage.json',
        'cors_preflight_cache.json',
    );
    $temp_cleared = 0;
    foreach ($temp_cache_files as $temp_cache_file) {
        $temp_cache_path = $temp_directory . $temp_cache_file;
        if (file_exists($temp_cache_path) && @unlink($temp_cache_path)) {
            $temp_cleared++;
        }
    }
    if ($temp_cleared > 0) {
        $cleared[] = lang('System status') . ' (' . $temp_cleared . ')';
    }

    // The image derivatives get_file.php made (includes/image_engine.php),
    // and the formats this server was found to write: both are made again on
    // the next requests. The folder is set aside at once; what the purge has
    // no time to delete goes with the general job.
    if (function_exists('pg_image_derivative_purge') && pg_image_derivative_purge(pg_image_derivative_directory())) {
        $cleared[] = lang('Image derivatives');
    }

    // The pages the page cache keeps (includes/fn/page_cache.php): all made
    // old at once and their folder set aside for the general job to delete.
    // Each is drawn and kept again on its next anonymous visit.
    if (function_exists('pg_page_cache_purge') && pg_page_cache_purge()) {
        $cleared[] = lang('Page Cache');
    }

    // The kept sitemap.xml (includes/fn/seo.php), drawn again on its next
    // request.
    if (function_exists('pg_sitemap_cache_purge') && pg_sitemap_cache_purge()) {
        $cleared[] = lang('Sitemap');
    }

    // The pages drawn in the other languages (page_translations): their
    // bodies, and what they answered the search engines, which sitemap.xml
    // and the hreflang alternates follow. Each is drawn and answered again
    // on its next visit in that language; until then its language address
    // is not offered (includes/translate/seo.php).
    if (function_exists('pg_tr_ready') && pg_tr_ready()) {
        pg_tr_load();
        $translated_pages = pg_tr_invalidate_pages();
        if ($translated_pages > 0) {
            $cleared[] = lang(array('string' => 'Translated pages ({var:1})', 'vars' => $translated_pages));
        }
    }

    // What pg_schema_has() remembers about tables and columns. A schema
    // changed by hand (a column added or dropped outside an upgrade) is
    // otherwise only noticed after the next upgrade.
    $schema_cache_files = glob($temp_directory . 'schema_*.json');
    pg_schema_cache_clear();
    if (is_array($schema_cache_files) && (count($schema_cache_files) > 0)) {
        $cleared[] = lang(array('string' => 'Schema cache ({var:1})', 'vars' => count($schema_cache_files)));
    }

    // Cloudflare's copy of the site (includes/fn/cloudflare_connection.php),
    // when the site is connected and the switch "Clear it together with
    // Pinegrap's cache" of Cloudflare Tools is on. Last, so a Cloudflare that
    // does not answer delays nothing above; its failure is named in the
    // result and stops nothing.
    $failed = array();
    $cloudflare = function_exists('pg_cloudflare_purge_with_pinegrap') ? pg_cloudflare_purge_with_pinegrap() : null;
    if (is_array($cloudflare)) {
        if ($cloudflare['ok']) {
            $cleared[] = lang('Cloudflare cache');
        } else {
            $failed[] = lang(array('string' => 'Cloudflare cache could not be cleared: {var:1}', 'vars' => array($cloudflare['reason'])));
        }
    }

    $message = implode(', ', $cleared);
    if ($message === '') {
        $message = lang('nothing to clear');
    }
    if ($failed) {
        $message .= '. ' . implode('. ', $failed);
    }

    return array(
        'cleared' => $cleared,
        'failed'  => $failed,
        'message' => $message,
    );
}

/**
 * Function: pg_write_permission_scan
 * ------------------------------------------
 * Every folder and file of the software directory the web server cannot
 * write to.
 *
 * An update is applied by two different users on many servers: the panel's
 * own updater runs as the web server, a package extracted through the file
 * manager or FTP runs as the hosting account. A folder either of them cannot
 * write into keeps its old files through every extraction - a new migration
 * file is never created there, an old one is never replaced - and the
 * software then runs new code on an old schema. dev.kodpen.com had
 * includes/migrations at 0555 with its files at 0666: the files could be
 * overwritten, nothing could be added or renamed into place, and the old
 * 2026.4.4.php survived five extractions. This scan is what would have said
 * so beforehand.
 *
 * Folders are the question that matters (a file that cannot be replaced can
 * still be deleted and rewritten when its folder allows it, which is what
 * pg_extract_archive() does), so every folder is checked. Files are checked
 * everywhere except under data/, whose contents are the site's own (backups,
 * caches, uploads) and are never shipped.
 *
 * Memoized per request: the System Status check and the repair's report both
 * read it. The status cache (ten minutes) holds the result between requests.
 *
 * $files false asks about the folders only, which is all the update and
 * repair screens show (pg_update_permissions_block()): no file is asked
 * whether it can be written, and 'files' stays empty. On Windows each of
 * those questions reads the file's access list, so the few thousand files
 * of the software were most of the seconds those screens took to open. A
 * full scan already made in the request answers a folders-only call too.
 *
 * The walk runs inside the request that asks (the dashboard's System Status
 * card among them), so it has a time budget as well as an entry ceiling
 * (pg_write_permission_time_budget()): on a slow file system (a checkout in
 * a OneDrive folder) every is_writable() took long enough for the walk to
 * outlast max_execution_time and the dashboard never answered. Out of time,
 * it answers what it reached, 'truncated' and 'timed_out' set.
 *
 * Compatibility: PHP 7.1 - 8.6
 * Returns: array(
 *     'directories'         => array relative path => octal mode, the folders that refuse (at most 200)
 *     'files'               => array relative path => octal mode, the files that refuse (at most 200)
 *     'directories_count'   => int   every folder that refuses, listed or not
 *     'files_count'         => int
 *     'checked_directories' => int
 *     'checked_files'       => int
 *     'truncated'           => bool  the walk stopped at its entry ceiling or its time budget
 *     'timed_out'           => bool  it stopped at its time budget
 * )
 */
function pg_write_permission_scan($fresh = false, $files = true)
{
    static $results = array();

    if ($fresh) {
        $results = array();
    }

    if (isset($results['full'])) {
        return $results['full'];
    }

    $key = $files ? 'full' : 'folders';

    if (!isset($results[$key])) {
        $results[$key] = pg_write_permission_walk(
            rtrim(str_replace('\\', '/', PG_FUNCTIONS_DIR), '/'),
            $files,
            pg_write_permission_time_budget(ini_get('max_execution_time'))
        );
    }

    return $results[$key];
}

/**
 * Function: pg_write_permission_time_budget
 * ------------------------------------------
 * Seconds the write permission walk may take in one request: a quarter of
 * PHP's max_execution_time, at least one second and at most ten. No limit
 * (0, or a value that does not read as a number) gets the ten seconds, so a
 * dashboard still answers in a few seconds whatever the setting says.
 *
 * Compatibility: PHP 7.1 - 8.6
 * Returns: float seconds
 */
function pg_write_permission_time_budget($max_execution_time)
{
    $limit = is_numeric($max_execution_time) ? (float) $max_execution_time : 0.0;

    if ($limit <= 0) {
        return 10.0;
    }

    return max(1.0, min(10.0, $limit / 4));
}

/**
 * Function: pg_write_permission_walk_stop
 * ------------------------------------------
 * Whether the walk stops before its next entry: 'entries' past the entry
 * ceiling (40,000), 'time' once $elapsed seconds reach $budget (a budget of
 * 0 never stops it), '' to go on. The entry ceiling is named first when both
 * apply.
 *
 * Compatibility: PHP 7.1 - 8.6
 * Returns: string '', 'entries' or 'time'
 */
function pg_write_permission_walk_stop($seen, $elapsed, $budget)
{
    // The software directory holds a few thousand entries; a site whose
    // data/ folder has grown past this is answered from what was seen.
    if ($seen > 40000) {
        return 'entries';
    }

    if ($budget > 0 && $elapsed >= $budget) {
        return 'time';
    }

    return '';
}

/**
 * Function: pg_write_permission_walk
 * ------------------------------------------
 * The walk behind pg_write_permission_scan(), over any folder: every folder
 * under $root (itself included) asked through pg_dir_writable(), and, when
 * $files is true, every file outside data/ asked through is_writable().
 * $budget is the time it may take in seconds (0: no limit); the root is
 * always asked, the rest until pg_write_permission_walk_stop() says stop.
 *
 * Compatibility: PHP 7.1 - 8.6
 * Returns: the array pg_write_permission_scan() describes
 */
function pg_write_permission_walk($root, $files = true, $budget = 0.0)
{
    $started = microtime(true);

    $result = array(
        'directories' => array(),
        'files' => array(),
        'directories_count' => 0,
        'files_count' => 0,
        'checked_directories' => 0,
        'checked_files' => 0,
        'truncated' => false,
        'timed_out' => false,
    );

    // is_writable() answers from the stat cache, and the repair runs in the
    // same request as the scan it reports on.
    clearstatcache();

    $mode = function ($path) {
        $perms = @fileperms($path);
        return ($perms === false) ? '?' : substr(sprintf('%o', $perms), -4);
    };

    // Folders are asked through pg_dir_writable(), not is_writable(), which
    // calls a folder with the Windows read-only attribute closed (see there).
    $result['checked_directories'] = 1;

    if (!pg_dir_writable($root)) {
        $result['directories']['.'] = $mode($root);
        $result['directories_count']++;
    }

    try {
        // No FOLLOW_SYMLINKS, so a link out of the tree is not walked, and
        // CATCH_GET_CHILD so a folder that cannot be listed is reported as
        // itself rather than ending the walk.
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS | FilesystemIterator::UNIX_PATHS),
            RecursiveIteratorIterator::SELF_FIRST,
            RecursiveIteratorIterator::CATCH_GET_CHILD
        );

        $seen = 0;

        foreach ($iterator as $path => $entry) {
            $seen++;

            $stop = pg_write_permission_walk_stop($seen, microtime(true) - $started, $budget);

            if ($stop !== '') {
                $result['truncated'] = true;
                $result['timed_out'] = ($stop === 'time');
                break;
            }

            $relative = substr(str_replace('\\', '/', $path), strlen($root) + 1);

            if ($entry->isDir()) {
                $result['checked_directories']++;

                if (!pg_dir_writable($path)) {
                    $result['directories_count']++;

                    if (count($result['directories']) < 200) {
                        $result['directories'][$relative] = $mode($path);
                    }
                }

                continue;
            }

            if (!$files || !$entry->isFile()) {
                continue;
            }

            // The site's own files are not the update's business.
            if ((strpos($relative, 'data/') === 0)) {
                continue;
            }

            $result['checked_files']++;

            if (!is_writable($path)) {
                $result['files_count']++;

                if (count($result['files']) < 200) {
                    $result['files'][$relative] = $mode($path);
                }
            }
        }
    } catch (\Throwable $e) {
        $result['truncated'] = true;
    }

    ksort($result['directories']);
    ksort($result['files']);

    return $result;
}

/**
 * Function: pg_write_permission_repair
 * ------------------------------------------
 * Opens every folder and file pg_write_permission_scan() reported: 0777 on
 * folders, 0666 on files. Not 0755/0644, on purpose - the web server owns
 * some of these entries and the hosting account owns others, and both have
 * to be able to replace them, which only "everyone" covers without knowing
 * which user is which. On a server with one tenant that costs nothing; on a
 * shared server the operator is told what the button does before it runs.
 *
 * chmod() only works for the owner of an entry (or root). An entry that
 * belongs to another user stays as it is and is reported by name: the fix
 * for that one is chown or chmod from the hosting panel, and the report says
 * so rather than leaving the operator to guess why a button did nothing.
 *
 * Compatibility: PHP 7.1 - 8.6
 * Returns: array('status' => 'success'|'partial'|'error', 'message' => string,
 *                'fixed' => int, 'failed' => array relative path => mode)
 */
function pg_write_permission_repair()
{
    $scan = pg_write_permission_scan(true);

    $root = rtrim(str_replace('\\', '/', PG_FUNCTIONS_DIR), '/');

    $todo = array();

    foreach ($scan['directories'] as $relative => $mode) {
        $todo[] = array('path' => ($relative === '.') ? $root : $root . '/' . $relative, 'relative' => $relative, 'mode' => 0777);
    }

    foreach ($scan['files'] as $relative => $mode) {
        $todo[] = array('path' => $root . '/' . $relative, 'relative' => $relative, 'mode' => 0666);
    }

    if (count($todo) === 0) {
        return array(
            'status' => 'success',
            'message' => lang('Every folder and file of the software is already writable by the web server.'),
            'fixed' => 0,
            'failed' => array(),
        );
    }

    $fixed = 0;
    $failed = array();

    foreach ($todo as $item) {
        function_exists('chmod') && @chmod($item['path'], $item['mode']);

        clearstatcache(true, $item['path']);

        if (is_writable($item['path'])) {
            $fixed++;
        } else {
            $failed[$item['relative']] = substr(sprintf('%o', @fileperms($item['path'])), -4);
        }
    }

    // What the widget reads next has to be what the folders look like now.
    pg_write_permission_scan(true);

    $more = ($scan['directories_count'] + $scan['files_count']) - count($todo);

    if (count($failed) === 0) {
        $message = lang(array(
            'string' => '{var:1} folder(s) and file(s) are writable now.',
            'vars' => pg_format_number($fixed, 0),
        ));

        // The listing is capped; a tree with more than two hundred refusing
        // entries is repaired in rounds, and the report says a round is left.
        if ($more > 0) {
            $message .= ' ' . lang(array(
                'string' => '{var:1} more were not listed this time; press Fix again.',
                'vars' => pg_format_number($more, 0),
            ));
        }

        $status = 'success';
    } else {
        $message = lang(array(
            'string' => '{var:1} made writable, {var:2} could not be changed because they belong to another system user: {var:3}. Give them to the web server user, or set the permission from the hosting panel or over FTP.',
            'vars' => array(pg_format_number($fixed, 0), pg_format_number(count($failed), 0), implode(', ', array_slice(array_keys($failed), 0, 8)) . ((count($failed) > 8) ? ', …' : '')),
        ));

        $status = ($fixed > 0) ? 'partial' : 'error';
    }

    return array(
        'status' => $status,
        'message' => $message,
        'fixed' => $fixed,
        'failed' => $failed,
    );
}

// The PHP2Shell flaws (CVE-2026-109618, CVE-2026-109619, published
// 2026-10-21) are in PHP itself: anyone who can reach a PHP page can run code
// on the server, under FPM, mod_php, CGI and LiteSpeed alike. Only the host
// can cure that; System Status says whether the PHP it runs on has the fixes.
//
// The php.net releases with the fixes, by line. The 8.1 and older lines got
// no release, so the lowest one here is what such a line has to move to.
function pg_php2shell_fixed_releases()
{
    return array(
        '8.2' => '8.2.35',
        '8.3' => '8.3.36',
        '8.4' => '8.4.27',
        '8.5' => '8.5.12',
    );
}

/**
 * Whether a PHP build has the PHP2Shell fixes.
 *
 * The version alone cannot tell: Linux distributions add security fixes to
 * their own packages and keep the number (Ubuntu 24.04's patched PHP still
 * says 8.3.6). The build date settles what the number cannot. A build from
 * before October 2026 cannot carry fixes that did not exist yet; the weeks
 * before 2026-10-21 are left open because distributions may have had them
 * under embargo; and an older number built after they were published is what
 * a patched distribution package looks like.
 *
 * @param string   $version     PHP_VERSION
 * @param int|null $build_time  When the binary was built (pg_php_build_time()), null when unknown
 * @return array  'state'    => 'fixed' | 'missing' | 'likely_fixed' | 'unknown'
 *                'fixed_in' => the release to update to
 */
function pg_php2shell_status($version, $build_time = null)
{
    $releases = pg_php2shell_fixed_releases();
    $published = gmmktime(0, 0, 0, 10, 21, 2026);
    $embargo_start = gmmktime(0, 0, 0, 10, 1, 2026);

    $version = (string) $version;
    $known_build = is_int($build_time) && ($build_time > 0);
    $fixed_in = $releases['8.2'];

    if (!preg_match('/^(\d+)\.(\d+)\.\d+/', $version, $match)) {
        return array('state' => 'unknown', 'fixed_in' => $fixed_in);
    }

    $line = $match[1] . '.' . $match[2];

    if (isset($releases[$line])) {
        $fixed_in = $releases[$line];

        // version_compare() puts "8.3.36-dev" before 8.3.36 and a
        // distribution's "8.5.13-1+ubuntu24.04.1" after 8.5.12.
        if (version_compare($version, $fixed_in, '>=')) {
            return array('state' => 'fixed', 'fixed_in' => $fixed_in);
        }
    } elseif (version_compare($line . '.0', '8.6.0', '>=')) {
        // A later line is released after the fixes; only a pre-release built
        // before them can lack them.
        if (!$known_build || ($build_time >= $published)) {
            return array('state' => 'fixed', 'fixed_in' => $fixed_in);
        }
    }

    if ($known_build && ($build_time < $embargo_start)) {
        return array('state' => 'missing', 'fixed_in' => $fixed_in);
    }

    if ($known_build && ($build_time >= $published)) {
        return array('state' => 'likely_fixed', 'fixed_in' => $fixed_in);
    }

    return array('state' => 'unknown', 'fixed_in' => $fixed_in);
}

// The build date in phpinfo() output: "Build Date => Oct  7 2026 18:06:38" on
// the command line, a table row on a web page. It is the compiler's local
// time; read as UTC, which is close enough for a decision taken in weeks.
// Null when there is none to read.
function pg_php_build_time_from_info($info)
{
    if (!preg_match('/Build Date\s*(?:=>|<\/td>\s*<td[^>]*>)\s*([A-Z][a-z]{2}) +(\d{1,2}) +(\d{4}) +(\d{1,2}):(\d{2}):(\d{2})/', (string) $info, $match)) {
        return null;
    }

    $months = array('Jan' => 1, 'Feb' => 2, 'Mar' => 3, 'Apr' => 4, 'May' => 5, 'Jun' => 6, 'Jul' => 7, 'Aug' => 8, 'Sep' => 9, 'Oct' => 10, 'Nov' => 11, 'Dec' => 12);

    if (!isset($months[$match[1]]) || ((int) $match[2] < 1) || ((int) $match[2] > 31)) {
        return null;
    }

    return gmmktime((int) $match[4], (int) $match[5], (int) $match[6], $months[$match[1]], (int) $match[2], (int) $match[3]);
}

// A build time from pg_php_build_time_from_info() as a date for a message, in
// UTC as it was read: in the site's time zone a build of 21 October could show
// as the 20th, before the fixes it is said to come after.
function pg_php_build_date_text($build_time)
{
    return defined('DATE_FORMAT')
        ? gmdate(get_date_format_code() . '/Y', (int) $build_time)
        : gmdate('Y-m-d', (int) $build_time);
}

// When the PHP serving this request was built. PHP 8.5 says it in
// PHP_BUILD_DATE; before that phpinfo() is the only place, and a host that
// disables phpinfo() (disable_functions) leaves it unknown: function_exists()
// is false for a disabled function on PHP 7 and 8 alike. The @ keeps a
// warning from phpinfo() itself off the page.
function pg_php_build_time()
{
    if (defined('PHP_BUILD_DATE')) {
        // Read through constant(): the static analysers run on an older PHP
        // and would report the name as unknown.
        $from_constant = pg_php_build_time_from_info('Build Date => ' . constant('PHP_BUILD_DATE'));

        if ($from_constant !== null) {
            return $from_constant;
        }
    }

    if (!function_exists('phpinfo')) {
        return null;
    }

    ob_start();
    @phpinfo(INFO_GENERAL);

    return pg_php_build_time_from_info(ob_get_clean());
}

/**
 * The address System Status sends its CORS preflight to: the site's own
 * mcp.php in the software folder. '' without a host to ask.
 *
 * Compatibility: PHP 7.1 - 8.6
 * Returns: string
 */
function pg_cors_preflight_url($scheme, $host, $path, $software_directory)
{
    if ((string) $host === '') {
        return '';
    }

    return $scheme . $host . $path . $software_directory . '/mcp.php';
}

/**
 * Reads the answer pg_curl_run() gave to the preflight (with
 * 'response_headers'). 'ok': it carries Access-Control-Allow-Origin, so PHP
 * answered it. 'missing': a 2xx without that header, which is IIS answering
 * OPTIONS itself because the PHP handler mapping does not take the verb.
 * 'unknown': no answer (loopback blocked, a timeout) or an error status (a
 * firewall, maintenance), where the handler change would be the wrong advice.
 *
 * Compatibility: PHP 7.1 - 8.6
 * Returns: string
 */
function pg_cors_preflight_verdict($answer)
{
    if (!is_array($answer) || !empty($answer['errno']) || empty($answer['status'])) {
        return 'unknown';
    }

    $headers = isset($answer['headers']) ? (string) $answer['headers'] : '';

    if (preg_match('/^access-control-allow-origin[ \t]*:/im', $headers) === 1) {
        return 'ok';
    }

    $status = (int) $answer['status'];

    return ($status >= 200 && $status < 300) ? 'missing' : 'unknown';
}

/**
 * Sends one OPTIONS request to the site's own mcp.php, as a browser-based MCP
 * or OAuth client does before its POST, and answers pg_cors_preflight_verdict().
 * The verdict is kept a day in data/temp/cors_preflight_cache.json: the
 * answer only changes when the server's handler mapping does, and a host that
 * cannot reach itself would otherwise cost the widget five seconds on every
 * recompute. A cache purge drops the file, so a fixed server is seen at once.
 *
 * Compatibility: PHP 7.1 - 8.6
 * Returns: string 'ok', 'missing' or 'unknown'
 */
function pg_cors_preflight_probe()
{
    $cache_file = PG_FUNCTIONS_DIR . '/data/temp/cors_preflight_cache.json';

    if (is_file($cache_file)) {
        $cached = json_decode((string) @file_get_contents($cache_file), true);

        if (is_array($cached) && isset($cached['ts'], $cached['verdict']) && ((time() - (int) $cached['ts']) < 86400)) {
            return (string) $cached['verdict'];
        }
    }

    $url = '';

    if (defined('URL_SCHEME') && defined('HOSTNAME_SETTING') && defined('PATH') && defined('SOFTWARE_DIRECTORY')) {
        $url = pg_cors_preflight_url(URL_SCHEME, HOSTNAME_SETTING, PATH, SOFTWARE_DIRECTORY);
    }

    $verdict = 'unknown';

    if (($url !== '') && function_exists('pg_curl_run')) {
        $verdict = pg_cors_preflight_verdict(pg_curl_run('OPTIONS', $url, array(
            'headers'          => array(
                'Origin: https://example.com',
                'Access-Control-Request-Method: POST',
                'Access-Control-Request-Headers: content-type',
            ),
            'timeout'          => 5,
            'connect_timeout'  => 3,
            'follow'           => 0,
            'response_headers' => true,
            // A site served over http asks itself over http.
            'allow_http'       => (strpos($url, 'http://') === 0),
            'forbid_reuse'     => true,
        )));
    }

    $cache_dir = dirname($cache_file);

    if (is_dir($cache_dir) || @mkdir($cache_dir, 0755, true)) {
        @file_put_contents($cache_file, json_encode(array('ts' => time(), 'verdict' => $verdict)));
    }

    return $verdict;
}

/**
 * Drops the cached System Status result, so the next draw runs the checks
 * again. Called by a screen that has just changed what a tile reports (a
 * Site Settings save, a webhook switch or Retry, the Maintenance Mode switch),
 * otherwise the tile keeps the old state for up to ten minutes. A missing
 * file is not an error.
 *
 * Compatibility: PHP 7.1 - 8.6
 * Returns: void
 */

function pg_system_status_forget()
{
    $file = PG_FUNCTIONS_DIR . '/data/temp/system_status_cache.json';

    if (is_file($file)) {
        @unlink($file);
    }
}

/**
 * Function: get_system_status_checks
 * ------------------------------------------
 * This function evaluates the overall health and security status of the system.
 * It performs multiple checks including:
 *   - File integrity validation
 *   - SSL/TLS connection status
 *   - Application-level security settings (password hint, CAPTCHA, strong password enforcement)
 *   - IndexNow key configuration
 *   - PHP version compatibility
 *   - Database table health (with repair attempts)
 *   - Required PHP extensions availability
 *   - Critical php.ini directives
 *
 * Each check contributes to a cumulative health score (0–100).
 *
 * It returns the checks as data, not as markup. The bar this used to print was
 * the only thing that could be done with a string of <span>s; the dashboard now
 * draws a gauge and a card per check from the same results, and settings.php
 * draws the same widget. Rendering lives in
 * includes/dashboard/widgets/widget_2.php, the checks live here.
 *
 * Returned shape:
 *   array(
 *     'score'  => int 0-100,
 *     'checks' => array of array(
 *         'group'   => 'security' | 'seo' | 'server',
 *         'icon'    => Bootstrap Icons class,
 *         'color'   => the text-* class the bar used,
 *         'state'   => 'ok' | 'warn' | 'fail' | 'info',
 *         'title'   => full check name, translated,
 *         'label'   => short name for a card, translated,
 *         'message' => explanation for the popover, translated,
 *         'value'   => short state text for the card, translated,
 *         'href'    => optional screen that acts on this check,
 *         'lead'    => optional first line of the chip's panel, translated,
 *     ),
 *   )
 *
 * Translations are baked in before caching, which is safe because
 * SOFTWARE_LANGUAGE comes from the site config row and is the same for every
 * user of an installation.
 *
 * Compatibility: PHP 7.1 - 8.6
 * Returns: array
 */

/**
 * Whether a cached get_system_status_checks() answer may still be served.
 *
 * A cache written by the version that stored rendered HTML has no 'checks'
 * key, so it simply misses and the checks run once more. The shape version
 * 'v': a cache written before a key was added to every check is not wrong, it
 * is incomplete, and a reader that tests each key separately grows one test
 * per release; bumping it costs one recompute on the first load after an
 * update. The answer lives ten minutes, and never past 'stale_at': the moment
 * a tile it holds changes by the clock alone (the end time of maintenance
 * mode), which no save is there to drop the cache for. Pure.
 *
 * @param mixed $cached the decoded cache file
 * @param int   $now    unix time
 * @return bool
 */
function pg_system_status_cache_fresh($cached, $now)
{
    if (!is_array($cached) || !isset($cached['ts']) || !isset($cached['checks'])) {
        return false;
    }

    if (!isset($cached['v']) || (int) $cached['v'] !== 6) {
        return false;
    }

    if (((int) $now - (int) $cached['ts']) >= 600) {
        return false;
    }

    if (!empty($cached['stale_at']) && (int) $now >= (int) $cached['stale_at']) {
        return false;
    }

    return true;
}

/**
 * The cached get_system_status_checks() answer when it may still be served,
 * without running a check: null when it is missing or stale. The new
 * dashboard asks this before its first paint and leaves a stale card to a
 * request of its own.
 *
 * @return array|null
 */
function pg_system_status_cache_read()
{
    $cache_file = PG_FUNCTIONS_DIR . '/data/temp/system_status_cache.json';

    if (!file_exists($cache_file)) {
        return null;
    }

    $cached = json_decode((string) @file_get_contents($cache_file), true);

    if (pg_system_status_cache_fresh($cached, time())
        // The web server rules row is the one the operator acts on from
        // this screen, and the button that acts on it reads the file live.
        // A row saying "2 missing" beside a button that has nothing to do
        // reads as a repair that refuses to run, so a file that no longer
        // matches what the cache was written from costs a full recompute
        // instead of being served stale. One extra read of a file a few
        // kilobytes long, and only when it has actually changed.
        && (pg_server_rules_signature() === (isset($cached['server_rules']) ? $cached['server_rules'] : null))
    ) {
        return $cached;
    }

    return null;
}

function get_system_status_checks()
{
    // Cache result for 10 minutes to avoid running all checks on every call
    $cached = pg_system_status_cache_read();

    if ($cached !== null) {
        return $cached;
    }

    $output = '';
    $score = 100;

    // Filled by $makeIcon below. $group moves as the checks pass each divider
    // and the closure reads it by reference, so a check lands in whichever
    // group it is written under without having to name it.
    $checks = array();
    $group = 'security';

    // What each check is worth, RELATIVE TO THE OTHERS.
    //
    // These are shares, not points off. The score is worked out at the bottom
    // of this function as the fraction of the total weight that came through
    // clean, so the numbers only have to be right against each other and the
    // total can be anything.
    //
    // It used to be points off a hundred, and the sixteen checks added up to
    // 198. A site with five ordinary faults was at zero with eleven checks
    // still green, and every check added over the years made the cliff
    // steeper -- the later ones were not given a share of the hundred, they
    // were simply subtracted from it. Zero now means what it says: every
    // check on the list is failing.
    //
    // The ranking is the operator's:
    //
    //   Serious    the site is open, or the way in is
    //              -- tampered files, php.ini, passwords, the rules file,
    //                 a broken database, a firewall that is off, a PHP
    //                 without its security fixes
    //   Moderate   worth fixing this week
    //              -- PHP version, SSL, CAPTCHA, bot filtering, IndexNow,
    //                 CA bundle age
    //   Minor      housekeeping
    //              -- extensions, scheduled tasks, backup age, update status
    //
    // A missing backup is deliberately near the bottom. It is worth noticing
    // and it is not a hole in the site; scoring it like one taught the
    // operator to stop reading the number.
    $weights = array(
        // Serious
        'file_integrity'  => 20,
        'password'        => 18,
        'strong_password' => 18,
        'server_rules'    => 18,
        'directives'      => 18,
        'database'        => 16,
        'waf'             => 16,
        // A PHP without the PHP2Shell fixes lets anyone in through any page.
        'php_security'    => 18,
        // A stopped general job: the backups, the operations alerts and
        // every job it dispatches stop with it. Charged beside Scheduled
        // Tasks (pg_ops_cron_score_charge()), never on its own tile.
        'cron_general'    => 18,
        // Moderate
        'php_version'     => 12,
        'ssl'             => 12,
        // A folder the web server cannot write into keeps its old files
        // through every update. Not a hole today; the next update fails
        // there, or worse, half-lands.
        'permissions'     => 12,
        // Nobody signs in and no form is accepted. Weighed only while it
        // holds: the check has no row otherwise.
        'sessions'        => 12,
        // The shop takes no order. Weighed only while it holds, as above.
        'base_move'       => 12,
        'captcha'         => 10,
        'bot_filter'      => 10,
        'indexnow'        => 8,
        // A stale trust list breaks outbound verification quietly --
        // update downloads, payment and API calls -- rather than opening
        // the site, so it sits at the bottom of this class beside
        // IndexNow, not among the housekeeping below.
        'ca_bundle'       => 8,
        // No usable trust list at all: every outbound HTTPS call fails
        // (updates, Pinegrap AI, payment, webhooks). Weighed above the age
        // of the list for that reason.
        'ca_setting'      => 12,
        // Minor
        'extensions'      => 6,
        'cron'            => 6,
        'webhooks'        => 6,
        'backup'          => 5,
        'update'          => 5,
    );

    // The same weights by check title, so that a check which never runs -- no
    // CAPTCHA constant, no cron table, nginx in front -- leaves the total
    // instead of being scored as a pass. $makeIcon adds a title's weight the
    // first time it records it, which is also what keeps this map honest: a
    // check whose title is not here is reported and never scored, as
    // Database Size and CORS Preflight are on purpose.
    $check_weights = array(
        'Directory File Integrity' => $weights['file_integrity'],
        'SSL Status'               => $weights['ssl'],
        'CA Certificate Bundle'    => $weights['ca_bundle'],
        'CA Store'                 => $weights['ca_setting'],
        'Password Hint'            => $weights['password'],
        'CAPTCHA Protection'       => $weights['captcha'],
        'Strong Password'          => $weights['strong_password'],
        'Web Application Firewall' => $weights['waf'],
        'Unknown Bot Filtering'    => $weights['bot_filter'],
        'IndexNow'                 => $weights['indexnow'],
        'PHP Version'              => $weights['php_version'],
        'PHP Security Fixes'       => $weights['php_security'],
        'Database Health'          => $weights['database'],
        'PHP Extensions'           => $weights['extensions'],
        'PHP Directives'           => $weights['directives'],
        'Web Server Rules'         => $weights['server_rules'],
        'Write Permissions'        => $weights['permissions'],
        'Session Storage'          => $weights['sessions'],
        'Shop Prices'              => $weights['base_move'],
        'Last Backup'              => $weights['backup'],
        'Software Update'          => $weights['update'],
        'Scheduled Tasks'          => $weights['cron'],
        'Webhooks'                 => $weights['webhooks'],
    );

    // Colour and cost have to agree, so every charge below is read from the
    // chip's colour (pg_system_status_cost_share()). Red takes the whole
    // weight, yellow takes half of it, grey takes nothing; a finer fraction (0.3) is for the cases
    // where the answer really is "barely worth mentioning" -- a certificate
    // that exists while the site is served over http, a PHP version that is
    // old but still supported, a rules file missing only its recommended
    // blocks. Three checks used to print a warning and charge the full weight,
    // which is a yellow chip costing as much as a red one, and the fastest way
    // to teach an operator that the number is not worth reading.
    //
    // The weight of the checks that actually ran, filled in by $makeIcon.
    $possible = 0;
    $weighed  = array();

    // Icon rule for this bar — keep it when adding a check.
    //
    // The glyph identifies WHICH check it is, the colour identifies its STATE.
    // One glyph family per check, never shared: the bar is a row of ~12 icons at
    // 1.25rem, and two checks drawn from the same family (a shield for CAPTCHA and
    // a shield for the firewall, a padlock for SSL and a padlock for the password
    // hint) are indistinguishable at that size — the operator has to hover every
    // one of them to find out what they are looking at.
    //
    //   file      → file integrity        person   → CAPTCHA
    //   padlock   → SSL / TLS             key      → strong password
    //   eye       → password hint         shield   → web application firewall
    //   robot     → unknown bot filter    broadcast→ IndexNow
    //   terminal  → PHP version           database → database health
    //   puzzle    → PHP extensions        sliders  → php.ini directives
    //   patch     → CA certificate bundle  bell     → operations alerts
    //   crossed shield → encryption key
    //   cone      → maintenance mode       rss      → product feeds
    //   bug       → PHP security fixes    link     → certificate chain
    //   globe     → CORS preflight         hdd-network → unlisted proxy
    //   cart      → card orders without a payment
    //   credit-card → payment mode       arrow-left-right → post-quantum key exchange
    //   mailbox   → automatic e-mails      gift     → gift cards that carry tax
    //   ui-radios → forms with nothing to choose
    //
    // Where the family offers a natural negative form (unlock, shield-slash,
    // database-x) use it for the failing state: it reinforces the colour instead
    // of competing with it. Otherwise the same glyph in a different colour is fine.
    //
    // The icons are printed in three groups — security, SEO, server — divided by
    // this rule. Same markup as the divider in front of the score.

    // Short names for the cards. The popover carries the full title and the
    // explanation; a card in a quarter-width dashboard column carries about ten
    // characters. Keyed by title deliberately, and kept here rather than in
    // api.php, so renaming a check and forgetting its short name is one edit
    // away from being noticed instead of a screen away.
    $short_labels = array(
        'Directory File Integrity' => 'Files',
        'SSL Status'               => 'SSL',
        'CA Certificate Bundle'    => 'CA bundle',
        'CA Store'                 => 'CA store',
        'Certificate Chain'        => 'Chain',
        'Post-Quantum Key Exchange' => 'Key exchange',
        'Password Hint'            => 'Password hint',
        'Strong Password'          => 'Strong password',
        'CAPTCHA Protection'       => 'CAPTCHA',
        'Web Application Firewall' => 'WAF',
        'Encryption Key'           => 'Key',
        'Unknown Bot Filtering'    => 'Bots',
        'IndexNow'                 => 'IndexNow',
        'PHP Version'              => 'PHP',
        'PHP Security Fixes'       => 'PHP fixes',
        'Database Health'          => 'Database',
        'PHP Extensions'           => 'Extensions',
        'PHP Directives'           => 'php.ini',
        'PHP Memory'               => 'Memory',
        // The file's own name would be the clearest label, but it is not the
        // same name on every server and the tile is built before the answer is
        // known. The value line carries it instead.
        'Web Server Rules'         => 'Server rules',
        'CORS Preflight'           => 'CORS',
        'Write Permissions'        => 'Permissions',
        'Session Storage'          => 'Sessions',
        // 'Backup' and 'Update' are already translated elsewhere as the verbs
        // on buttons -- "Yedekle", "Güncelle". A tile wants the noun, so these
        // point at keys of their own rather than borrowing a label that reads
        // as an instruction.
        // "Son yedek" is one character too wide once the tile gives up room
        // for its arrow, and the value beside it is already a time.
        'Last Backup'              => 'Backup age',
        'Software Update'          => 'Update status',
        'Scheduled Tasks'          => 'Tasks',
        'Webhooks'                 => 'Webhook',
        'Storage Engine'           => 'Engine',
        'Database Answer Time'     => 'Answer time',
        'Visitor Records'          => 'Visitors',
        'Visitor Summary'          => 'Summary',
        'Operations Alerts'        => 'Alerts',
        'Maintenance Mode'         => 'Maintenance',
        'Product Feeds'            => 'Feeds',
        'Google Merchant Center'   => 'Merchant',
        'Incoming E-mail'          => 'Mailboxes',
        'e-Fatura Threshold'       => 'e-Fatura',
        'WebP At Own Address'      => 'WebP',
        'Object Storage'           => 'Storage',
        'Detail Date Filters'      => 'Date filters',
        'Regions of Closed Pages'  => 'Closed pages',
        'Canvas Drawing'           => 'Canvas',
        'Unlisted Proxy'           => 'Proxy',
        'Payment Mode'             => 'Payments',
        'Tax Zone'                 => 'Tax zone',
        'Marketplace Prices'       => 'Marketplace prices',
        'Unpaid Transfers'         => 'Transfers',
        'Card Orders'              => 'Card orders',
        'Card Data'                => 'Card Data',
        'Automatic E-mails'        => 'Auto E-mails',
        'Taxed Gift Cards'         => 'Gift cards',
        'Form Choices'             => 'Form choices',
        'Return Period'            => 'Return period',
        'Withdrawal Online'        => 'Withdrawal online',
    );

    // The three checks that answer "can someone get in": files that have been
    // tampered with, a connection in the clear, a firewall filtering nothing.
    // They lead the grid instead of sitting in run order among the rest, so the
    // first thing read is the thing that matters first. Titles again, for the
    // same reason as $short_labels -- renaming a check and forgetting this list
    // is one edit away from being noticed.
    $priority_titles = array(
        'Directory File Integrity',
        'SSL Status',
        'Web Application Firewall',
        'Encryption Key',
    );

    // The checks that are a job rather than a reading. Each of these has a
    // screen to open or a button to press, so the widget draws them as lines
    // in its actions column instead of as tiles among the readings. Titles
    // again, for the same reason as $short_labels and $priority_titles --
    // renaming a check and forgetting this list is one edit away from being
    // noticed rather than a screen away.
    $job_titles = array(
        'Web Server Rules',
        'CORS Preflight',
        'Write Permissions',
        'Encryption Key',
        'Session Storage',
        'Shop Prices',
        'Last Backup',
        'Software Update',
        'Scheduled Tasks',
        'Webhooks',
        'Storage Engine',
        'Visitor Records',
        'Visitor Summary',
        'Operations Alerts',
        'Maintenance Mode',
        'Product Feeds',
        'Google Merchant Center',
        'Incoming E-mail',
        'e-Fatura Threshold',
        'Object Storage',
        'Detail Date Filters',
        'Regions of Closed Pages',
        'Workspace Memory',
        'Site Keeper',
        'Unlisted Proxy',
        'Payment Mode',
        'Tax Zone',
        'Marketplace Prices',
        'Unpaid Transfers',
        'Card Orders',
        'Card Data',
        'Automatic E-mails',
        'Taxed Gift Cards',
        'Form Choices',
        'Return Period',
        'Withdrawal Online',
    );

    // Records one check. Named $makeIcon still, and still called as
    // `$output .= $makeIcon(...)`, because every one of the thirty-odd call
    // sites below keeps its exact condition, weight, glyph and wording that
    // way -- the change is where the result goes, not what is checked.
    //
    // 'value' defaults to a word derived from the colour. Checks with something
    // more specific to say -- a backup age, a version -- pass their own.
    $makeIcon = function ($icon, $color, $title, $content, $value = '', $href = '', $detail = array()) use (&$checks, &$group, &$possible, &$weighed, $short_labels, $priority_titles, $job_titles, $check_weights) {

        // Counted once per title, because the branches of a check are
        // exclusive and a title that reached this point is a check that ran.
        if (isset($check_weights[$title]) && !isset($weighed[$title])) {
            $weighed[$title] = true;
            $possible += $check_weights[$title];
        }

        $state = 'info';
        if (strpos($color, 'success') !== false) {
            $state = 'ok';
        } elseif (strpos($color, 'warning') !== false) {
            $state = 'warn';
        } elseif (strpos($color, 'danger') !== false) {
            $state = 'fail';
        }

        // Whether the check said anything of its own, or whether the word
        // below was put in its mouth. The two read identically once they are
        // in the array and they are not the same thing: "3 eksik" is the
        // check talking, "Sorun" is the colour spelled out. A chip that is
        // already red does not need to be told it has a problem, so the
        // renderer drops the generic ones and keeps the rest.
        $generic = ($value === '');

        if ($generic) {
            $defaults = array(
                'ok'   => 'OK',
                'warn' => 'Warning',
                'fail' => 'Problem',
                'info' => 'Not applicable',
            );
            $value = lang($defaults[$state]);
        }

        $checks[] = array(
            'group'   => $group,
            // The untranslated title, as a stable identifier. 'title' is
            // translated before it is cached, so a renderer that wants to
            // treat one particular check differently cannot match on it
            // without matching on Turkish.
            'key'     => $title,
            'icon'    => $icon,
            'color'   => $color,
            'state'   => $state,
            'title'   => lang($title),
            'label'   => lang(isset($short_labels[$title]) ? $short_labels[$title] : $title),
            'message' => lang($content),
            'value'   => $value,
            'generic' => $generic,
            'href'    => $href,
            'priority' => in_array($title, $priority_titles),
            // Reading or job: which column of the System Status widget this
            // belongs in. See $job_titles above.
            'job' => in_array($title, $job_titles),
            // Rows the tile can expand to. Filled by the checks whose count is
            // useless on its own: per-job run times exist nowhere else in the
            // panel, and "3 active" event subscriptions is a number the
            // operator has to be able to turn into three addresses.
            'detail'  => $detail,
        );

        return '';
    };

    // 🔍 File integrity check
    if (pg_development_mode()) {
        $output .= $makeIcon(
            'bi-file-earmark-minus-fill',
            'fg-secondary',
            'Directory File Integrity',
            'This feature cannot be used in development mode. For security, disable development mode if it is not required.'
        );
        $score -= $weights['file_integrity'] * pg_system_status_cost_share('fg-secondary');
    } else {
        $file_integrity = function_exists('check_directory_file_integrity') ? check_directory_file_integrity() : 'unable_to_resolve_directory';
        switch ($file_integrity) {
            case 'unable_to_resolve_directory':
                $output .= $makeIcon(
                    'bi-file-earmark-minus-fill',
                    'fg-warning',
                    'Directory File Integrity',
                    'Unable to resolve directory for file integrity check.'
                );
                $score -= $weights['file_integrity'] * pg_system_status_cost_share('fg-warning');
                break;
            case 'unable_to_fetch_reference':
                // Nothing to compare with is not evidence of tampering: the
                // version is not tagged on GitHub yet, or GitHub cannot be
                // reached from this server.
                $output .= $makeIcon(
                    'bi-file-earmark-minus-fill',
                    'fg-warning',
                    'Directory File Integrity',
                    'The integrity reference for this version could not be retrieved from GitHub. The version may not be released yet, or GitHub may be unreachable from this server.'
                );
                $score -= $weights['file_integrity'] * pg_system_status_cost_share('fg-warning');
                break;
            case 'missing_or_tampered_files':
                $output .= $makeIcon(
                    'bi-file-earmark-x-fill',
                    'fg-danger',
                    'Directory File Integrity',
                    'Warning: Missing or tampered files detected!',
                    '',
                    'software_repair.php'
                );
                $score -= $weights['file_integrity'] * pg_system_status_cost_share('fg-danger');
                break;
            case 'success':
                $output .= $makeIcon(
                    'bi-file-earmark-check-fill',
                    'fg-success',
                    'Directory File Integrity',
                    'All files are intact.'
                );
                break;
        }
    }

    // 🔒 SSL status check
    $ssl_status = function_exists('check_ssl_status') ? check_ssl_status() : 'unknown';
    $url_scheme = defined('URL_SCHEME') ? URL_SCHEME : '';
    if ($ssl_status === 'success' && $url_scheme !== 'https://') {
        $output .= $makeIcon(
            'bi-lock-fill',
            'fg-warning',
            'SSL Status',
            'SSL is active but URL scheme is not HTTPS. Please enable Secure Mode in Site Settings › Firewall and HTTPS.'
        );
        $score -= $weights['ssl'] * pg_system_status_cost_share('fg-warning', 0.3);
    } elseif ($ssl_status === 'success') {
        $output .= $makeIcon(
            'bi-lock-fill',
            'fg-success',
            'SSL Status',
            'Secure connection: SSL is active.'
        );
    } else {
        $output .= $makeIcon(
            'bi-unlock-fill',
            'fg-danger',
            'SSL Status',
            'SSL is not active. Your connection may not be secure.'
        );
        $score -= $weights['ssl'] * pg_system_status_cost_share('fg-danger');
    }

    // 🔗 Certificate chain -- the keys of the certificate authorities the
    // site's certificate chains to, as the Certificate alert read them once a
    // day (pg_ops_alerts_check_certificate()); nothing is read here. Not
    // scored: a chain that works today is no hole in the site, and the
    // provider, not the operator, changes it. No tile before the first
    // reading.
    $chain_state = function_exists('pg_ops_alert_state') ? pg_ops_alert_state() : null;
    $chain = (is_array($chain_state) && isset($chain_state['cert']['chain']['verdict']) && is_array($chain_state['cert']['chain']))
        ? $chain_state['cert']['chain']
        : array();

    if ($chain) {

        // The site's own key on P-256 is a quiet line of the detail: no
        // warning for it, and a reader who asks finds it.
        $chain_detail = array();

        if (!empty($chain['leaf_p256'])) {
            $chain_detail[] = array(
                'label' => lang('The site\'s own key is on P-256; nothing is needed for it.'),
                'state' => 'info',
            );
        }

        if ($chain['verdict'] === 'ca_p256') {
            $output .= $makeIcon(
                'bi-link-45deg',
                'fg-warning',
                'Certificate Chain',
                array(
                    'string' => 'A certificate authority in this site\'s chain uses a P-256 key ({var:1}). Ask the certificate\'s provider for a chain whose certificate authorities use P-384 or RSA keys of 3072 bits or more.',
                    'vars'   => array(implode(', ', isset($chain['authorities']) ? (array) $chain['authorities'] : array())),
                ),
                lang('P-256 authority'),
                '',
                $chain_detail
            );
        } elseif ($chain['verdict'] === 'root_unread') {
            $output .= $makeIcon(
                'bi-link-45deg',
                'fg-secondary',
                'Certificate Chain',
                'No certificate authority the server sends uses a P-256 key. The root certificate was not read: the server does not send it and the CA store outbound HTTPS uses is not a file this software can read, or does not hold it.',
                lang('Root not read'),
                '',
                $chain_detail
            );
        } else {
            $output .= $makeIcon(
                'bi-link-45deg',
                'fg-success',
                'Certificate Chain',
                'No certificate authority in this site\'s chain uses a P-256 key.',
                '',
                '',
                $chain_detail
            );
        }
    }

    // ↔ Post-quantum key exchange -- whether the site's own HTTPS took the
    // hybrid X25519MLKEM768 group offered alone, as the Certificate alert
    // read it once a day (pg_ops_pq_key_exchange_read()); nothing is read
    // here. Not scored, and never a warning: the web server or the service
    // in front of it chooses the key exchange. No tile before the first
    // reading.
    $pq_reading = (is_array($chain_state) && isset($chain_state['cert']['pq']['outcome']) && is_array($chain_state['cert']['pq']))
        ? $chain_state['cert']['pq']
        : array();

    if ($pq_reading) {
        $pq_line = pg_ops_pq_key_exchange_line($pq_reading);

        $output .= $makeIcon(
            'bi-arrow-left-right',
            $pq_line['color'],
            'Post-Quantum Key Exchange',
            $pq_line['content'],
            ($pq_line['value'] !== '') ? lang($pq_line['value']) : ''
        );
    }

    // 🔌 CA store — a plug, because what fails is every connection out. The
    // row always says which certificate store outbound HTTPS is verified
    // against and why (pg_ca_bundle_config_state(): the CURL_CA_BUNDLE
    // override, the bundled data/cacert.pem on a host whose PHP has no store
    // or whose store failed the probe, else the server's own store). Red only
    // when nothing verifies: the override names a missing file, or the
    // server's store is missing or failing and the bundled file is gone too.
    if (function_exists('pg_ca_bundle_config_state')) {
        $ca_store = pg_ca_bundle_config_state();
        $ca_choice = $ca_store['choice'];
        $ca_probe_date = ($ca_choice['probe']['checked_at'] > 0) ? pg_ca_bundle_date($ca_choice['probe']['checked_at']) : '';
        $ca_probe_error = ($ca_choice['probe']['error'] !== '') ? $ca_choice['probe']['error'] : lang('no answer');
        $ca_store_icon = 'bi-plug-fill';
        $ca_store_color = 'fg-success';

        if ($ca_store['state'] === 'broken') {
            $ca_store_color = 'fg-danger';
            $ca_store_value = lang('File missing');
            $ca_store_message = array(
                'string' => 'CURL_CA_BUNDLE in data/config.php names a file that does not exist ({var:1}); it is ignored, and outbound HTTPS is verified against {var:2}.',
                'vars'   => array(
                    $ca_choice['override_missing'],
                    ($ca_choice['file'] !== '') ? lang('the bundled data/cacert.pem') : lang('the server\'s own certificate store'),
                ),
            );
            $score -= $weights['ca_setting'] * pg_system_status_cost_share('fg-danger');
        } elseif ($ca_store['state'] === 'needed') {
            $ca_store_color = 'fg-danger';
            $ca_store_value = lang('No store');
            if ($ca_choice['probe']['state'] === 'needed') {
                $ca_store_message = array(
                    'string' => 'The server\'s own certificate store could not verify a connection on {var:1} ({var:2}) and the bundled data/cacert.pem is missing: outbound HTTPS calls - updates, Pinegrap AI, payments, webhooks - fail. Update the CA certificate bundle.',
                    'vars'   => array($ca_probe_date, $ca_probe_error),
                );
            } else {
                $ca_store_message = 'PHP has no certificate store of its own on this server and the bundled data/cacert.pem is missing: outbound HTTPS calls - updates, Pinegrap AI, payments, webhooks - fail. Update the CA certificate bundle.';
            }
            $score -= $weights['ca_setting'] * pg_system_status_cost_share('fg-danger');
        } elseif ($ca_choice['reason'] === 'override') {
            $ca_store_value = lang('Override');
            $ca_store_message = array(
                'string' => 'Outbound HTTPS is verified against the file CURL_CA_BUNDLE in data/config.php names ({var:1}).',
                'vars'   => array($ca_choice['file']),
            );
        } elseif ($ca_choice['reason'] === 'no_store') {
            $ca_store_value = lang('Bundled file');
            $ca_store_message = 'PHP has no certificate store of its own on this server; outbound HTTPS is verified against the bundled data/cacert.pem.';
        } elseif ($ca_choice['reason'] === 'probe') {
            $ca_store_value = lang('Bundled file');
            $ca_store_message = array(
                'string' => 'The server\'s own certificate store could not verify a connection on {var:1} ({var:2}); outbound HTTPS is verified against the bundled data/cacert.pem instead.',
                'vars'   => array($ca_probe_date, $ca_probe_error),
            );
        } elseif ($ca_store['state'] === 'unknown') {
            // Nothing is known: the probe reached nothing, or there is no
            // cURL to probe with. Grey, not yellow: the store may well be
            // fine, and the next probe says.
            $ca_store_color = 'fg-secondary';
            $ca_store_value = lang('Not probed');
            if ($ca_probe_date !== '') {
                $ca_store_message = array(
                    'string' => 'Outbound HTTPS is verified against the server\'s own certificate store; the probe of {var:1} reached nothing ({var:2}), so nothing is known about it yet.',
                    'vars'   => array($ca_probe_date, $ca_probe_error),
                );
            } else {
                $ca_store_message = 'Outbound HTTPS is verified against the server\'s own certificate store, which has not been probed yet.';
            }
        } else {
            $ca_store_value = lang('Server store');
            $ca_store_message = array(
                'string' => 'Outbound HTTPS is verified against the server\'s own certificate store, which verified a connection on {var:1}.',
                'vars'   => array($ca_probe_date),
            );
        }

        $output .= $makeIcon(
            $ca_store_icon,
            $ca_store_color,
            'CA Store',
            $ca_store_message,
            $ca_store_value
        );
    }

    // 🩹 CA certificate bundle age -- a patch, because the file is a trust list
    // kept current by replacing it whole, and the padlock is SSL's.
    //
    // Only measured when outbound TLS is verified against a file: the
    // CURL_CA_BUNDLE override, or the bundled data/cacert.pem the site chose
    // (pg_ca_bundle_effective()). With the server's own store in use the
    // package manager keeps that current; there is nothing here to read, so
    // no row at all rather than a grey "not applicable". The bundle carries
    // its own date in the header curl's mk-ca-bundle writes:
    //   ## Certificate data from Mozilla as of: Tue Jan 10 04:12:06 2023 GMT
    // A file without that line, or with one that does not parse, is skipped
    // the same way: a guess about its age is worse than no row. Only the first
    // lines are read; the file is a few hundred kilobytes and the header is at
    // the top.
    $ca_bundle_file = function_exists('pg_ca_bundle_effective') ? pg_ca_bundle_effective() : '';

    if (($ca_bundle_file !== '') && is_file($ca_bundle_file) && is_readable($ca_bundle_file)) {
        $ca_bundle_stamp = 0;
        $ca_bundle_handle = @fopen($ca_bundle_file, 'r');
        if ($ca_bundle_handle) {
            for ($ca_bundle_line = 0; $ca_bundle_line < 10; $ca_bundle_line++) {
                $ca_bundle_text = fgets($ca_bundle_handle);
                if ($ca_bundle_text === false) {
                    break;
                }
                if (preg_match('/^##\s*Certificate data from Mozilla as of:\s*(.+?)\s*$/', $ca_bundle_text, $ca_bundle_match)) {
                    $ca_bundle_stamp = (int) strtotime($ca_bundle_match[1]);
                    break;
                }
            }
            fclose($ca_bundle_handle);
        }

        // A date in the future is a clock or a parse gone wrong, not a fresh
        // bundle; it is skipped with the unreadable ones.
        if (($ca_bundle_stamp > 0) && ($ca_bundle_stamp <= time())) {
            // Whole months from the header date to today, the unit the
            // thresholds below are written in.
            $ca_bundle_diff = date_diff(date_create('@' . $ca_bundle_stamp), date_create('@' . time()));
            $ca_bundle_months = ($ca_bundle_diff->y * 12) + $ca_bundle_diff->m;
            $ca_bundle_date = defined('DATE_FORMAT')
                ? date(get_date_format_code() . '/Y', $ca_bundle_stamp)
                : date('Y-m-d', $ca_bundle_stamp);

            // Mozilla refreshes the list several times a year. A bundle that
            // has missed a year of them is behind; one that has missed two no
            // longer describes the roots current certificates chain to, and
            // outbound verification starts failing for no visible reason.
            if ($ca_bundle_months > 24) {
                $ca_bundle_icon = 'bi-patch-exclamation-fill';
                $ca_bundle_color = 'fg-danger';
                $ca_bundle_message = array(
                    'string' => 'The bundled CA certificate file is more than two years old: Mozilla data as of {var:1}, {var:2} months old. Outbound TLS verification may fail against current certificates; update cacert.pem.',
                    'vars'   => array($ca_bundle_date, $ca_bundle_months),
                );
                $score -= $weights['ca_bundle'] * pg_system_status_cost_share('fg-danger');
            } elseif ($ca_bundle_months > 12) {
                $ca_bundle_icon = 'bi-patch-exclamation-fill';
                $ca_bundle_color = 'fg-warning';
                $ca_bundle_message = array(
                    'string' => 'The bundled CA certificate file is more than a year old: Mozilla data as of {var:1}, {var:2} months old. Update cacert.pem.',
                    'vars'   => array($ca_bundle_date, $ca_bundle_months),
                );
                $score -= $weights['ca_bundle'] * pg_system_status_cost_share('fg-warning');
            } else {
                $ca_bundle_icon = 'bi-patch-check-fill';
                $ca_bundle_color = 'fg-success';
                $ca_bundle_message = array(
                    'string' => 'The bundled CA certificate file is current: Mozilla data as of {var:1}, {var:2} months old.',
                    'vars'   => array($ca_bundle_date, $ca_bundle_months),
                );
            }

            $output .= $makeIcon(
                $ca_bundle_icon,
                $ca_bundle_color,
                'CA Certificate Bundle',
                $ca_bundle_message,
                lang(array('string' => '{var:1} months', 'vars' => array($ca_bundle_months)))
            );
        }
    }

    // 👁 Password hint — an eye, because the risk is that the hint reveals something.
    //
    // Two things were wrong here. It shared the title 'Password Management'
    // with the strong-password check below, so a site failing both showed two
    // identical chips and neither said which was which. And it had no passing
    // branch: with the hint switched off -- the good state -- the check drew
    // nothing at all, so the panel was silent about it exactly when it had
    // good news, and the weight had nothing to attach to.
    if (defined('PASSWORD_HINT')) {
        if (PASSWORD_HINT) {
            $output .= $makeIcon(
                'bi-eye-fill',
                'fg-danger',
                'Password Hint',
                'Password hint is enabled. This may reduce security.'
            );
            $score -= $weights['password'] * pg_system_status_cost_share('fg-danger');
        } else {
            $output .= $makeIcon(
                'bi-eye-slash-fill',
                'fg-success',
                'Password Hint',
                'Password hint is disabled.'
            );
        }
    }

    // 🧍 CAPTCHA — a person, because the question it answers is "is this a human".
    if (defined('CAPTCHA')) {
        if (CAPTCHA) {
            $output .= $makeIcon(
                'bi-person-check-fill',
                'fg-success',
                'CAPTCHA Protection',
                'CAPTCHA protection is enabled.'
            );
        } else {
            $output .= $makeIcon(
                'bi-person-x-fill',
                'fg-danger',
                'CAPTCHA Protection',
                'CAPTCHA protection is disabled.'
            );
            $score -= $weights['captcha'] * pg_system_status_cost_share('fg-danger');
        }
    }

    // 🔑 Strong password — the key family belongs to passwords, filled when enforced.
    if (defined('STRONG_PASSWORD')) {
        if (STRONG_PASSWORD) {
            $output .= $makeIcon(
                'bi-key-fill',
                'fg-success',
                'Strong Password',
                'Strong password enforcement is enabled.'
            );
        } else {
            $output .= $makeIcon(
                'bi-key',
                'fg-danger',
                'Strong Password',
                'Strong password enforcement is disabled.'
            );
            $score -= $weights['strong_password'] * pg_system_status_cost_share('fg-danger');
        }
    }

    // 🛡️ Web application firewall
    // waf_mode() is the single source of truth: it already folds in the Enable
    // Firewall checkbox, the schema check and the monitor/block setting.
    $waf_current_mode = function_exists('waf_mode') ? waf_mode() : 'off';
    if ($waf_current_mode === 'block') {
        $output .= $makeIcon(
            'bi-shield-fill-check',
            'fg-success',
            'Web Application Firewall',
            'The firewall is enabled and blocking malicious requests.'
        );
    } elseif ($waf_current_mode === 'monitor') {
        // Monitor mode records what would have been blocked but stops nothing,
        // so it must not be scored as full protection.
        $output .= $makeIcon(
            'bi-shield-fill-exclamation',
            'fg-warning',
            'Web Application Firewall',
            'The firewall is in monitor mode: it records attacks but does not block them.'
        );
        $score -= $weights['waf'] * pg_system_status_cost_share('fg-warning');
    } else {
        $output .= $makeIcon(
            'bi-shield-slash-fill',
            'fg-danger',
            'Web Application Firewall',
            'The firewall is disabled. No requests are being filtered.'
        );
        $score -= $weights['waf'] * pg_system_status_cost_share('fg-danger');
    }

    // 🤖 Unknown bot filtering
    // The Enable Firewall checkbox is an absolute off switch (waf_run()), so this
    // option does nothing while the firewall is off. Reporting it as enabled in
    // that state would be a false all clear.
    if ($waf_current_mode === 'off') {
        $output .= $makeIcon(
            'bi-robot',
            'fg-danger',
            'Unknown Bot Filtering',
            'Unknown bots are not being blocked, because the firewall is disabled.'
        );
        $score -= $weights['bot_filter'] * pg_system_status_cost_share('fg-danger');
    } elseif (defined('BLOCK_UNKNOWN_BOTS') && BLOCK_UNKNOWN_BOTS && $waf_current_mode === 'monitor') {
        // waf_deny() refuses nothing in monitor mode: the bot filter only
        // logs would-block rows, so this is not an all clear either.
        $output .= $makeIcon(
            'bi-robot',
            'fg-warning',
            'Unknown Bot Filtering',
            'Unknown bots are only being recorded, not blocked, because the firewall is in monitor mode.'
        );
        $score -= $weights['bot_filter'] * pg_system_status_cost_share('fg-warning');
    } elseif (defined('BLOCK_UNKNOWN_BOTS') && BLOCK_UNKNOWN_BOTS) {
        $output .= $makeIcon(
            'bi-robot',
            'fg-success',
            'Unknown Bot Filtering',
            'Unknown bots are being blocked.'
        );
    } else {
        $output .= $makeIcon(
            'bi-robot',
            'fg-warning',
            'Unknown Bot Filtering',
            'Unknown bots are not being blocked.'
        );
        $score -= $weights['bot_filter'] * pg_system_status_cost_share('fg-warning');
    }

    // 🖧 Unlisted proxy (waf_unlisted_proxy_record()): signed-in staff came
    // through a proxy on a public address that Trusted Proxies does not list.
    // A job, not a reading: the fix is one box on the Trusted Proxies card.
    // Not scored, and no tile while nothing is recorded.
    if (function_exists('waf_unlisted_proxies')) {
        $unlisted_proxies = waf_unlisted_proxies();

        if ($unlisted_proxies) {
            $unlisted_detail = array();

            foreach ($unlisted_proxies as $unlisted_peer => $unlisted_row) {
                $unlisted_detail[] = array(
                    'label' => $unlisted_peer . ' (' . $unlisted_row['header'] . ')',
                    'state' => 'warn',
                    'when'  => get_relative_time(array('timestamp' => $unlisted_row['last'], 'format' => 'plain_text')),
                );
            }

            $output .= $makeIcon(
                'bi-hdd-network',
                'fg-warning',
                'Unlisted Proxy',
                'Requests from signed-in staff came through a proxy on a public address that is not listed under Trusted Proxies. Every visitor behind it looks like that one address, so the address limits and automatic bans leave it alone until it is listed.',
                implode(', ', array_keys($unlisted_proxies)),
                pg_settings_link('firewall', 'pgset-proxies'),
                $unlisted_detail
            );
        }
    }

    // Security checks end here. The groups still exist -- they are what lets
    // the cards be read as "is my site secure" then "is my server healthy"
    // rather than as one undifferentiated grid.
    $group = 'seo';

    // 📡 IndexNow — a broadcast, because the feature announces changes to search
    // engines. It used to borrow the key glyph, which collided with the password
    // check next to it.
    if (defined('INDEXNOW_KEY') && INDEXNOW_KEY !== '') {
        $key_file_path = FILE_DIRECTORY_PATH . '/' . INDEXNOW_KEY . '.txt';
        if (file_exists($key_file_path)) {
            $output .= $makeIcon(
                'bi-broadcast-pin',
                'fg-success',
                'IndexNow',
                'IndexNow configuration is successful.'
            );
        } else {
            $output .= $makeIcon(
                'bi-broadcast',
                'fg-warning',
                'IndexNow',
                'Warning: IndexNow key is set but the verification file is missing.'
            );
            $score -= $weights['indexnow'] * pg_system_status_cost_share('fg-warning');
        }
    } else {
        $output .= $makeIcon(
            'bi-broadcast',
            'fg-warning',
            'IndexNow',
            'Warning: IndexNow has not been configured yet.'
        );
        $score -= $weights['indexnow'] * pg_system_status_cost_share('fg-warning');
    }

    $group = 'server';

    // 🐘 PHP version
    $php_version = PHP_VERSION;
    if (version_compare($php_version, '7.1.0', '<')) {
        $output .= $makeIcon(
            'bi-terminal-x',
            'fg-danger',
            'PHP Version',
            'Your PHP version is outdated and insecure. Upgrade to PHP 8.3 or higher immediately.'
        );
        $score -= $weights['php_version'] * pg_system_status_cost_share('fg-danger');
    } elseif (version_compare($php_version, '8.3.0', '<')) {
        $output .= $makeIcon(
            'bi-terminal-dash',
            'fg-warning',
            'PHP Version',
            'Your PHP version is supported but may lack full compatibility. Please upgrade to PHP 8.3 or higher.'
        );
        $score -= $weights['php_version'] * pg_system_status_cost_share('fg-warning', 0.3);
    } else {
        $output .= $makeIcon(
            'bi-terminal-fill',
            'fg-success',
            'PHP Version',
            'Your PHP version is fully compatible.'
        );
    }

    // 🐛 PHP security fixes: whether the PHP serving the site has the
    // PHP2Shell fixes (pg_php2shell_status()). Read here, in the web server's
    // own PHP, because `php -v` on the command line may be another binary.
    $php2shell_build_time = pg_php_build_time();
    $php2shell = pg_php2shell_status(PHP_VERSION, $php2shell_build_time);

    // Until PHP is updated, the session upload progress is one of the ways in
    // and Pinegrap does not use it; said only while it is on.
    $php2shell_upload_note = filter_var(ini_get('session.upload_progress.enabled'), FILTER_VALIDATE_BOOLEAN)
        ? ' ' . lang('Until then, turning off session.upload_progress.enabled in php.ini closes one of the ways in; Pinegrap does not use it.')
        : '';

    if ($php2shell['state'] === 'missing') {
        $output .= $makeIcon(
            'bi-bug-fill',
            'fg-danger',
            'PHP Security Fixes',
            lang(array(
                'string' => 'PHP {var:1} does not have the fixes for the PHP2Shell flaws (CVE-2026-109618, CVE-2026-109619): anyone who can reach the site can run code on the server. Update PHP to {var:2} or later.',
                'vars'   => array(PHP_VERSION, $php2shell['fixed_in']),
            )) . $php2shell_upload_note
        );
        $score -= $weights['php_security'] * pg_system_status_cost_share('fg-danger');
    } elseif ($php2shell['state'] === 'unknown') {
        $output .= $makeIcon(
            'bi-bug-fill',
            'fg-warning',
            'PHP Security Fixes',
            lang(array(
                'string' => 'Whether PHP {var:1} has the fixes for the PHP2Shell flaws (CVE-2026-109618, CVE-2026-109619) cannot be told from here; without them anyone who can reach the site can run code on the server. php.net ships them from {var:2}, and Linux distributions add them to their own packages without changing the number: ask your host, and update PHP to {var:2} or later if this one does not have them.',
                'vars'   => array(PHP_VERSION, $php2shell['fixed_in']),
            )) . $php2shell_upload_note
        );
        $score -= $weights['php_security'] * pg_system_status_cost_share('fg-warning');
    } elseif ($php2shell['state'] === 'likely_fixed') {
        // Grey, with no points off (the row counts as passed in the score):
        // an older number built after the fixes were published is a
        // distribution's patched package far more often than not, and a
        // yellow chip would sit on every patched Ubuntu 24.04.
        $output .= $makeIcon(
            'bi-bug-fill',
            'fg-secondary',
            'PHP Security Fixes',
            lang(array(
                'string' => 'PHP {var:1} is numbered before {var:2}, the release with the fixes for the PHP2Shell flaws (CVE-2026-109618, CVE-2026-109619), but it was built on {var:3}, after they were published: Linux distributions add such fixes to their own packages without changing the number. Confirm with your host that this one has them.',
                'vars'   => array(
                    PHP_VERSION,
                    $php2shell['fixed_in'],
                    pg_php_build_date_text($php2shell_build_time),
                ),
            )),
            // A value of its own: grey otherwise reads "Not applicable" in
            // the API's answer, which this check is not.
            PHP_VERSION
        );
    } else {
        $output .= $makeIcon(
            'bi-bug-fill',
            'fg-success',
            'PHP Security Fixes',
            'This PHP has the fixes for the PHP2Shell flaws (CVE-2026-109618, CVE-2026-109619).'
        );
    }

    // 🗄️ Database tables check
    $db_report = check_and_repair_database_tables();
    $issues = 0;
    $repairs = 0;
    // The tables by name, the Maintenance scan's list under the line.
    $db_detail = array();
    foreach ($db_report as $table => $messages) {
        foreach ($messages as $msg) {
            if ($msg === "error")
                $issues++;
            if ($msg === "repaired")
                $repairs++;
        }
        if ((in_array('error', $messages, true) || in_array('repaired', $messages, true)) && (count($db_detail) < 12)) {
            $db_detail[] = array(
                'label' => (string) $table,
                'state' => in_array('error', $messages, true) ? 'fail' : 'info',
                'when'  => in_array('error', $messages, true) ? lang('Needs repair') : lang('Repaired'),
            );
        }
    }
    if ($issues > 0) {
        $output .= $makeIcon(
            'bi-database-x',
            'fg-danger',
            'Database Health',
            lang(array('string' => 'Database issues detected in {var:1} table(s).', 'vars' => array($issues))),
            '',
            '',
            $db_detail
        );
        $score -= $weights['database'] * pg_system_status_cost_share('fg-danger');
    } elseif ($repairs > 0) {
        $output .= $makeIcon(
            'bi-database-exclamation',
            'fg-warning',
            'Database Health',
            lang(array('string' => '{var:1} table(s) had issues but were repaired.', 'vars' => array($repairs))),
            '',
            '',
            $db_detail
        );
        $score -= $weights['database'] * pg_system_status_cost_share('fg-warning');
    } else {
        $output .= $makeIcon(
            'bi-database-check',
            'fg-success',
            'Database Health',
            'All database tables are healthy.'
        );
    }

    // 🗄️ Database answer time: drawn only while the database server has been
    // slow for the last six hours, from the general job's hourly record
    // (pg_db_answer_hourly_run()). Never measured here: this is a page build.
    // Not scored: a slow server is the host's, and the site cannot fix it.
    if (function_exists('pg_db_answer_slow_row')) {
        $answer_slow = pg_db_answer_slow_row(pg_db_answer_record_read(), time());

        if ($answer_slow !== null) {
            $output .= $makeIcon(
                'bi-hourglass-split',
                'fg-warning',
                'Database Answer Time',
                lang(array(
                    'string' => 'The database server answers slowly: over the last six hours a read by key took {var:1} ms; under 1 ms is usual. Every screen pays this for each of its queries. The host sets innodb_buffer_pool_size; nothing on the site changes it.',
                    'vars'   => array(pg_db_answer_ms($answer_slow)),
                )),
                pg_db_answer_ms($answer_slow) . ' ms',
                'database_engine.php'
            );
        }
    }

    // 🗄️ Storage engine: the tables still on MyISAM.
    //
    // The 2026.4.8 upgrade moves every table within its size limits to InnoDB
    // and leaves the larger ones for the Database Engine screen, where the
    // operator converts them one by one at a quiet hour. This line is how
    // they are found again. Reported and not scored, like Database Size: the
    // site works on either engine, and a table waiting for a quiet hour is
    // not a fault.
    if (function_exists('pg_innodb_capability')) {
        $engine_capability = pg_innodb_capability();

        if (!$engine_capability['ok']) {
            $output .= $makeIcon(
                'bi-database-gear',
                'fg-secondary',
                'Storage Engine',
                'The database server does not support the InnoDB row format the software needs; tables stay on MyISAM.',
                'MyISAM'
            );
        } else {
            $engine_pending = pg_innodb_pending_tables();

            if (count($engine_pending) == 0) {
                $output .= $makeIcon(
                    'bi-database-gear',
                    'fg-success',
                    'Storage Engine',
                    'All tables are on InnoDB.',
                    'InnoDB',
                    'database_engine.php'
                );
            } else {
                $engine_detail = array();
                $engine_bytes = 0;

                foreach ($engine_pending as $engine_table => $engine_row) {
                    $engine_bytes += $engine_row['bytes'];

                    // A table whose row cannot fit an InnoDB page stays on
                    // MyISAM whatever the hour; it says so rather than
                    // waiting for a quiet moment. Three information_schema
                    // reads per pending table, behind this widget's cache.
                    $engine_estimate = pg_innodb_row_estimate($engine_table);

                    if (is_array($engine_estimate) && ($engine_estimate['fits'] === false)) {
                        $engine_detail[] = array(
                            'label' => $engine_table,
                            'state' => 'warn',
                            'when'  => lang(array(
                                'string' => '{var:1} rows, {var:2} — too wide for InnoDB ({var:3} / {var:4} bytes)',
                                'vars'   => array(
                                    pg_format_number($engine_row['rows'], 0),
                                    pg_innodb_size_label($engine_row['bytes']),
                                    pg_format_number($engine_estimate['bytes'], 0),
                                    pg_format_number($engine_estimate['limit'], 0),
                                ),
                            )),
                        );
                        continue;
                    }

                    $engine_detail[] = array(
                        'label' => $engine_table,
                        'state' => 'info',
                        'when'  => lang(array(
                            'string' => '{var:1} rows, {var:2}',
                            'vars'   => array(pg_format_number($engine_row['rows'], 0), pg_innodb_size_label($engine_row['bytes'])),
                        )),
                    );
                }

                $output .= $makeIcon(
                    'bi-database-gear',
                    'fg-warning',
                    'Storage Engine',
                    lang(array(
                        'string' => '{var:1} table(s) are still on MyISAM ({var:2}). Convert them from the Database Engine screen when the site is quiet.',
                        'vars'   => array(pg_format_number(count($engine_pending), 0), pg_innodb_size_label($engine_bytes)),
                    )),
                    lang(array(
                        'string' => '{var:1} on MyISAM',
                        'vars'   => pg_format_number(count($engine_pending), 0),
                    )),
                    'database_engine.php',
                    $engine_detail
                );
            }
        }
    }

    // 👣 Visitor records: the visitors table, which grows by a row per visit.
    //
    // Left alone it becomes the largest table of the database, millions of
    // rows on a busy site. The general job keeps it to the retention period;
    // this line says when it is large anyway, because the period is "no
    // limit" or the job has not caught up yet. Reported and not scored, like
    // Storage Engine.
    if (function_exists('pg_visitor_retention_settings') && (($visitor_settings = pg_visitor_retention_settings()) !== false)) {
        $visitor_catalog = pg_db_table_catalog();

        if (isset($visitor_catalog['visitors'])) {
            // The same figures as the Database Engine card: counted and read
            // from the file where that can be done from here.
            $visitor_row = pg_visitor_table_figures($visitor_catalog['visitors']);
            $visitor_size = pg_visitor_figure_text(pg_innodb_size_label($visitor_row['file']), $visitor_row['file_source']);

            $visitor_figures = lang(array(
                'string' => 'The visitors table holds {var:1} records and its file takes {var:2}.',
                'vars'   => array(pg_visitor_figure_text(pg_format_number($visitor_row['rows'], 0), $visitor_row['rows_source']), $visitor_size),
            ));

            if ($visitor_settings['days'] > 0) {
                $visitor_kept = lang(array(
                    'string' => 'Records older than {var:1} days are removed a little at a time by the general job.',
                    'vars'   => array($visitor_settings['days']),
                ));
            } else {
                $visitor_kept = lang('Visitor records are kept without a limit. Set a period under Site Settings › Visitors and privacy › How long we keep data.');
            }

            $output .= $makeIcon(
                'bi-person-lines-fill',
                pg_visitor_table_is_large($visitor_row) ? 'fg-warning' : 'fg-success',
                'Visitor Records',
                $visitor_figures . ' ' . $visitor_kept,
                $visitor_size,
                'database_engine.php#visitor-records'
            );
        }

        // The daily summary is written every day through yesterday; the
        // overview and the API read it for every day before today. A last
        // day more than two days back means the general job has stopped
        // writing it. Reported and not scored, like the line above.
        if ($visitor_settings['summary']) {
            $visitor_range = pg_visitor_summary_range();
            $visitor_last_day = is_array($visitor_range) ? $visitor_range['last'] : '';
            $visitor_lag = pg_visitor_summary_lag($visitor_last_day, pg_visitor_oldest_day(), date('Y-m-d'));

            if ($visitor_lag > PG_VISITOR_SUMMARY_LATE_DAYS) {
                $output .= $makeIcon(
                    'bi-calendar-x',
                    'fg-warning',
                    'Visitor Summary',
                    ($visitor_last_day !== '')
                        ? lang(array(
                            'string' => 'The daily visitor summary was last written for {var:1}, {var:2} days back. The general job writes every day through yesterday; check that it runs.',
                            'vars'   => array(
                                get_absolute_time(array('timestamp' => strtotime($visitor_last_day . ' 00:00:00'), 'type' => 'date', 'format' => 'plain_text')),
                                pg_format_number($visitor_lag, 0),
                            ),
                        ))
                        : lang('The daily visitor summary has not been written yet. The general job writes every day through yesterday; check that it runs.'),
                    lang(array('string' => '{var:1} days back', 'vars' => array(pg_format_number($visitor_lag, 0)))),
                    'database_engine.php#visitor-records'
                );
            }
        }
    }

    // 📦 PHP extensions check with alias support for IIS and Apache
    // Some extensions report a different name depending on the build
    // (e.g. 'Zend OPcache' vs 'opcache'), hence the alias lists.
    //
    // Only extensions the software actually calls are listed here, in either
    // tier. 'memcache' used to sit in the scoring list although Pinegrap never
    // calls it anywhere — practically nobody has it installed, so it deducted the
    // full extension weight on every install forever, with nothing the operator
    // could do about it. A penalty that can never be cleared teaches the operator
    // to ignore the score.
    //
    // Moving it to the optional tier only made the trap quieter. The line still
    // read as something missing, and an operator chasing it spent an afternoon
    // building a Windows extension the software would never have called. An
    // unused extension has no place on a status screen in any colour, so
    // memcache and memcached are not checked at all any more.
    $required_extensions = array(
        'mysqli'   => array('mysqli'),                    // every database query
        'curl'     => array('curl'),                      // licence, updates, gateways, IndexNow
        'openssl'  => array('openssl'),                   // encrypt_string_with_iv(), API secret keys
        'mbstring' => array('mbstring'),                  // lang() case conversion, Turkish İ/ı
        'zip'      => array('zip'),                       // update packages, backups, import / export
        'fileinfo' => array('fileinfo'),                  // upload MIME detection
        'opcache'  => array('opcache', 'Zend OPcache')    // bytecode cache
    );

    // Reported but never deducted: the software works without it. imagick falls
    // back to GD in optimize_image() and the file window's tools, so a missing imagick
    // costs image quality and format support, not function.
    $optional_extensions = array(
        'imagick' => array('imagick')
    );

    $extension_is_loaded = function ($aliases) {
        foreach ($aliases as $ext_name) {
            if (extension_loaded($ext_name)) {
                return true;
            }
        }
        return false;
    };

    $missing_ext = array();
    foreach ($required_extensions as $label => $aliases) {
        if (!$extension_is_loaded($aliases)) {
            $missing_ext[] = $label;
        }
    }

    $missing_optional_ext = array();
    foreach ($optional_extensions as $label => $aliases) {
        if (!$extension_is_loaded($aliases)) {
            $missing_optional_ext[] = $label;
        }
    }

    // The prefix is translated on its own. Composing the sentence first and handing
    // the whole thing to lang() never matched a key, so the Turkish translation
    // already sitting in tr.json was never actually used.
    if (!empty($missing_ext)) {
        $output .= $makeIcon(
            'bi-puzzle-fill',
            'fg-danger',
            'PHP Extensions',
            rtrim(lang('Missing extension(s): ')) . ' ' . implode(', ', $missing_ext)
        );
        $score -= $weights['extensions'] * pg_system_status_cost_share('fg-danger');
    } elseif (!empty($missing_optional_ext)) {
        // Grey, not yellow: nothing is broken here. imagick is genuinely optional
        // and GD covers the same work, so a warning colour would sit on this icon
        // for as long as the operator chooses not to install it — the same trap
        // as the old memcache penalty, in a softer shade.
        $output .= $makeIcon(
            'bi-puzzle-fill',
            'fg-secondary',
            'PHP Extensions',
            rtrim(lang('All required PHP extensions are loaded.')) . ' '
                . rtrim(lang('Optional extension(s) not installed:')) . ' '
                . implode(', ', $missing_optional_ext)
        );
    } else {
        $output .= $makeIcon(
            'bi-puzzle-fill',
            'fg-success',
            'PHP Extensions',
            'All required PHP extensions are loaded.'
        );
    }


    // ⚙️ php.ini directives check
    $directives = array(
        'allow_url_fopen' => ini_get('allow_url_fopen'),
        'short_open_tag' => ini_get('short_open_tag')
    );
    $disabled = array();
    foreach ($directives as $dir => $val) {
        if (!$val || strtolower($val) === 'off' || $val == 0) {
            $disabled[] = $dir;
        }
    }
    if (empty($disabled)) {
        $output .= $makeIcon(
            'bi-sliders',
            'fg-success',
            'PHP Directives',
            'All critical php.ini directives are enabled.'
        );
    } else {
        $output .= $makeIcon(
            'bi-sliders',
            'fg-danger',
            'PHP Directives',
            rtrim(lang('Disabled directive(s): ')) . ' ' . implode(', ', $disabled)
        );
        $score -= $weights['directives'] * pg_system_status_cost_share('fg-danger');
    }

    // OPcache and memory_limit, only when there is something to ask the host
    // for. Reported and not scored: the panel works under PHP's defaults. A
    // command-line run reads the settings of another PHP and says nothing.
    if (PHP_SAPI !== 'cli') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/memory_limit.php');

        $memory_raised = pg_memory_limit_raise();
        $memory_advice = pg_memory_limit_advice(pg_lang_cache_useful(), pg_memory_limit_given(), $memory_raised);

        if ($memory_advice !== '') {
            $output .= $makeIcon(
                'bi-memory',
                $memory_raised ? 'fg-secondary' : 'fg-warning',
                'PHP Memory',
                $memory_advice,
                lang('OPcache off')
            );
        }
    }

    // 🧾 Web server rules — the web.config / .htaccess in the web root
    //
    // That file belongs to the site, not to the software: it is outside the
    // software folder and no update package contains it. A rule added to the
    // installer therefore reaches new installs only, and every site created
    // before it keeps the file it was given on its first day. This check is
    // what closes that gap — it reads the file the site actually has and names
    // the blocks that are not in it; the tile beside it writes them.
    //
    // Scored like the firewall, because two of the blocks are the firewall's
    // equivalent for static files: without them data/ (config.php with the
    // database password, the backups, every upload) is downloadable.
    $server_rules = pg_server_config_scan();

    $server_rules_detail = array();
    $server_rules_required = 0;
    $server_rules_recommended = 0;
    $server_rules_core = 0;

    foreach ($server_rules['missing'] as $server_rules_block) {
        $server_rules_detail[] = array(
            'label' => lang($server_rules_block['label']),
            'state' => ($server_rules_block['level'] == 'recommended') ? 'info' : 'fail',
            'when'  => lang('Missing'),
        );
        if ($server_rules_block['level'] == 'required') {
            $server_rules_required++;
        } elseif ($server_rules_block['level'] == 'core') {
            $server_rules_core++;
        } else {
            $server_rules_recommended++;
        }
    }

    // A rule that names a folder the software is not in. The router rule makes
    // that obvious -- the site 404s -- but the two deny rules fail silently and
    // this is the only place that says so.
    if ($server_rules['stale_path']) {
        $server_rules_detail[] = array(
            'label' => lang(array(
                'string' => 'Rules name another folder, not {var:1}',
                'vars'   => pg_server_config_software_dir(),
            )),
            'state' => 'fail',
            'when'  => lang('Wrong folder'),
        );
    }

    if ($server_rules['server'] == 'nginx') {
        // nginx reads nothing from the web root, so there is no file to be
        // missing anything. Saying "problem" here would be asking the operator
        // to fix something this software cannot see or reach.
        $output .= $makeIcon(
            'bi-file-earmark-code',
            'fg-secondary',
            'Web Server Rules',
            'This server is nginx, which reads no configuration file from the web root. The rules have to be pasted into the server block by hand; the tile writes a sample to copy.',
            lang('nginx'),
            '',
            array()
        );

    } elseif (!$server_rules['exists']) {
        $output .= $makeIcon(
            'bi-file-earmark-x',
            'fg-danger',
            'Web Server Rules',
            'The web server configuration file is missing from the web root, so no address other than a real file can be reached and nothing is blocked.',
            lang('Missing'),
            '',
            $server_rules_detail
        );
        $score -= $weights['server_rules'] * pg_system_status_cost_share('fg-danger');

    } elseif (!$server_rules['valid']) {
        // A web.config IIS cannot parse answers 500.19 to every request. The
        // repair refuses to touch it, and so does this: the number says so.
        $output .= $makeIcon(
            'bi-file-earmark-x',
            'fg-danger',
            'Web Server Rules',
            'The web server configuration file is not valid XML. It has to be repaired by hand — nothing here will write to a file it cannot read.',
            lang('Invalid'),
            '',
            array()
        );
        $score -= $weights['server_rules'] * pg_system_status_cost_share('fg-danger');

    } elseif ($server_rules_required > 0 || $server_rules_core > 0 || $server_rules['stale_path']) {
        $output .= $makeIcon(
            'bi-file-earmark-excel',
            'fg-danger',
            'Web Server Rules',
            'The web server configuration file is missing rules that keep private folders from being downloaded. Open the panel to see which, and use the tile below to add them.',
            lang(array(
                'string' => '{var:1} missing',
                'vars'   => pg_format_number(count($server_rules_detail), 0),
            )),
            '',
            $server_rules_detail
        );
        $score -= $weights['server_rules'] * pg_system_status_cost_share('fg-danger');

    } elseif ($server_rules_recommended > 0) {
        // Nothing is exposed; a header is absent. Worth a nudge, not a red tile.
        $output .= $makeIcon(
            'bi-file-earmark-text',
            'fg-warning',
            'Web Server Rules',
            'The private folders are protected. Some recommended rules are not in the file yet — open the panel to see which.',
            lang(array(
                'string' => '{var:1} missing',
                'vars'   => pg_format_number(count($server_rules_detail), 0),
            )),
            '',
            $server_rules_detail
        );
        $score -= $weights['server_rules'] * pg_system_status_cost_share('fg-warning', 0.3);

    } else {
        $output .= $makeIcon(
            'bi-file-earmark-check',
            'fg-success',
            'Web Server Rules',
            'The web server configuration file carries every rule this version expects.',
            $server_rules['name'],
            '',
            array()
        );
    }

    // 🌐 CORS preflight — can a browser-based MCP or OAuth client get in?
    //
    // A browser sends OPTIONS before its POST to mcp.php, oauth.php and
    // integration.php, and PHP answers it with the CORS headers. IIS's PHP
    // handler mapping takes GET, HEAD and POST by default, so there IIS
    // answers OPTIONS itself, without them, and the browser stops. Server-side
    // connectors never send a preflight, so this is a nudge, not a fault: no
    // row when PHP answers or when the site cannot ask itself, and no share of
    // the score. The software does not write the handler entry: its name and
    // FastCGI path differ per host, and a wrong one is a 500 on every request.
    if (pg_cors_preflight_probe() === 'missing') {
        $output .= $makeIcon(
            'bi-globe2',
            'fg-warning',
            'CORS Preflight',
            'Browser-based MCP and OAuth clients cannot connect: the web server answers their preflight (OPTIONS) request itself, without the CORS headers the software sends. On IIS, add OPTIONS to the verbs of the PHP handler mapping. Server-side connectors are not affected.',
            lang('Not passed to PHP'),
            '',
            array()
        );
    }

    // 🔏 Write permissions
    //
    // Can an update land here? The panel's updater writes as the web server;
    // a package extracted by hand writes as the hosting account. A folder
    // that refuses keeps its old files through every extraction, and the
    // software then runs new code against the old schema - which is the
    // stale-migration incident in one sentence (see pg_write_permission_scan()).
    // Folders are what count: a file that cannot be replaced is deleted and
    // rewritten by the updater as long as its folder allows it.
    $permissions = pg_write_permission_scan();

    $permissions_detail = array();

    foreach ($permissions['directories'] as $permissions_path => $permissions_mode) {
        if (count($permissions_detail) >= 12) {
            break;
        }
        $permissions_detail[] = array(
            'label' => $permissions_path . '/',
            'state' => 'fail',
            'when'  => $permissions_mode,
        );
    }

    foreach ($permissions['files'] as $permissions_path => $permissions_mode) {
        if (count($permissions_detail) >= 12) {
            break;
        }
        $permissions_detail[] = array(
            'label' => $permissions_path,
            'state' => 'info',
            'when'  => $permissions_mode,
        );
    }

    if ($permissions['directories_count'] > 0) {
        $output .= $makeIcon(
            'bi-folder-x',
            'fg-danger',
            'Write Permissions',
            'The web server cannot write into some folders of the software, so an update cannot add or replace files there and the site keeps old code next to new. Open the panel to see which; Fix sets them writable (0777 folders, 0666 files).',
            lang(array(
                'string' => '{var:1} folder(s), {var:2} file(s)',
                'vars'   => array(pg_format_number($permissions['directories_count'], 0), pg_format_number($permissions['files_count'], 0)),
            )),
            '',
            $permissions_detail
        );
        $score -= $weights['permissions'] * pg_system_status_cost_share('fg-danger');

    } elseif ($permissions['files_count'] > 0) {
        // Every folder takes new files, so the updater can delete and rewrite
        // these itself. Worth knowing, not worth red.
        $output .= $makeIcon(
            'bi-folder-symlink',
            'fg-warning',
            'Write Permissions',
            'Every folder is writable, but some files are not. The updater replaces such a file by deleting it first, so an update still lands; Fix makes them writable outright.',
            lang(array(
                'string' => '{var:1} file(s)',
                'vars'   => pg_format_number($permissions['files_count'], 0),
            )),
            '',
            $permissions_detail
        );
        $score -= $weights['permissions'] * pg_system_status_cost_share('fg-warning', 0.3);

    } elseif ($permissions['truncated']) {
        // Nothing it reached refuses, but it did not reach everything (its
        // time budget on a slow disk, or the entry ceiling), so green would
        // claim folders it never asked about. Not scored down: nothing failed.
        $output .= $makeIcon(
            'bi-folder',
            'fg-secondary',
            'Write Permissions',
            'The check stopped before it reached every folder of the software (it has a time limit, and this disk answers slowly). The web server can write to everything it reached; it checks again when this status is next refreshed.',
            lang(array(
                'string' => '{var:1} folders',
                'vars'   => pg_format_number($permissions['checked_directories'], 0),
            )),
            '',
            array()
        );

    } else {
        $output .= $makeIcon(
            'bi-folder-check',
            'fg-success',
            'Write Permissions',
            'The web server can write to every folder and file of the software, so an update can replace all of it.',
            lang(array(
                'string' => '{var:1} folders',
                'vars'   => pg_format_number($permissions['checked_directories'], 0),
            )),
            '',
            array()
        );
    }

    // Encryption key
    //
    // Only while the site has none of its own (pg_encryption_key_first_status()).
    if (pg_encryption_key_own() === '') {
        $encryption_key_status = pg_encryption_key_first_status(pg_encryption_key_now(), pg_encryption_key_first_held(), pg_encryption_key_config_writable());

        $output .= $makeIcon(
            'bi-shield-x',
            'fg-danger',
            'Encryption Key',
            $encryption_key_status['text'],
            $encryption_key_status['value'],
            pg_settings_link('security', 'pgset-encryption')
        );
    }

    // 🔑 Session storage
    //
    // A refused form found that the server cannot keep a session
    // (pg_session_store_report()). No row while sessions are kept.
    $session_failure = pg_session_store_open_failure(time());

    if ($session_failure !== null) {
        $output .= $makeIcon(
            'bi-person-lock',
            'fg-danger',
            'Session Storage',
            'The server could not keep the session of a visitor who sent a form, so nobody can sign in or send a form. Check that the folder of the sessions is writable and its disk is not full.',
            '',
            '',
            array(array(
                'label' => $session_failure['place'],
                'state' => 'fail',
                'when'  => get_relative_time(array('timestamp' => $session_failure['timestamp'], 'format' => 'plain_text')),
            ))
        );
        $score -= $weights['sessions'] * pg_system_status_cost_share('fg-danger');
    }

    // 💱 A move to another base currency that holds new sales for too long
    //
    // pg_base_move_sale_stuck(). The alert is asked here too, as the general
    // job that sends it may be what has stopped. No row otherwise.
    $base_move_stuck = '';

    try {
        $base_move_stuck = pg_base_move_sale_tell(time());
    } catch (\Throwable $e) {
        // A record that cannot be read leaves no row.
    }

    if ($base_move_stuck !== '') {
        $output .= $makeIcon(
            'bi-currency-exchange',
            'fg-danger',
            'Shop Prices',
            'The shop takes no order: it is moving to another base currency and its prices are not converted yet. Check that the scheduled job runs, or open the currency and press Convert Prices Now.',
            lang('Not converted'),
            OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/' . pg_base_move_sale_url()
        );
        $score -= $weights['base_move'] * pg_system_status_cost_share('fg-danger');
    }

    // 🖼 WebP at a picture's own address (includes/image_negotiation.php)
    //
    // Reported, not scored: an upgraded site has the switch off until the
    // operator turns it on, which is a choice, not a fault. Yellow when it is
    // on and the server writes no WebP, or the panel came through a CDN
    // nobody confirmed keeps a copy per format: pictures then go private
    // (the edge keeps no copy) or, when the self-test found the edge keeps
    // private answers too, as the original.
    if (function_exists('pg_image_delivery_ready') && pg_image_delivery_ready()) {

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/image_vary_check.php');

        $webp_written = pg_image_derivative_formats(pg_image_derivative_directory());
        $webp_state = pg_image_same_address_state(
            pg_image_delivery()['same_address'],
            !empty($webp_written['webp']),
            pg_image_behind_proxy($_SERVER),
            pg_image_same_address_mode(pg_image_vary_state()));
        $webp_href = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/settings_features.php#pgset-images';

        if ($webp_state === 'off') {
            $output .= $makeIcon(
                'bi-filetype-jpg',
                'fg-secondary',
                'WebP At Own Address',
                'Pictures are sent as uploaded at their own address. Switch on WebP at the picture\'s own address in Site Settings › Features › Images to send browsers that read WebP a lighter copy.',
                lang('Off'),
                $webp_href
            );
        } elseif ($webp_state === 'no_webp') {
            $output .= $makeIcon(
                'bi-filetype-jpg',
                'fg-warning',
                'WebP At Own Address',
                'WebP at the picture\'s own address is on, but this server cannot write WebP, so every reader gets the original.',
                lang('No WebP'),
                $webp_href
            );
        } elseif ($webp_state === 'private') {
            $output .= $makeIcon(
                'bi-filetype-jpg',
                'fg-warning',
                'WebP At Own Address',
                'WebP is sent; the CDN keeps no copy of pictures until confirmed. This site is reached through a CDN that is not confirmed to keep a copy per format, so pictures go out private and each first view reaches the server. A daily check confirms the CDN by itself once it keeps a copy per Accept value.',
                lang('Private'),
                $webp_href
            );
        } elseif ($webp_state === 'original') {
            $output .= $makeIcon(
                'bi-filetype-jpg',
                'fg-warning',
                'WebP At Own Address',
                'WebP at the picture\'s own address is on, but the CDN in front of this site keeps pictures marked private too, so requests through it get the original until a daily check finds it keeps a copy per format. Set up the CDN to cache pictures per Accept value.',
                lang('Original'),
                $webp_href
            );
        } else {
            $output .= $makeIcon(
                'bi-filetype-jpg',
                'fg-success',
                'WebP At Own Address',
                'Browsers that read WebP get a lighter WebP copy of each JPEG and PNG at its own address; every other reader gets the original.',
                lang('On'),
                $webp_href
            );
        }
    }

    // 🎨 Canvas drawing (includes/fn/image_draw.php)
    //
    // Reported, not scored: a canvas an agent writes is drawn by a member's
    // browser, and the languages of a translated Artifact Canvas picture by an
    // open panel, wherever the server cannot draw them, so nothing is broken
    // without it. Shown where either one happens: the Workspace is on, or the
    // site has a target language (includes/fn/picture_server_draw.php). The
    // probe behind it runs once per PHP / Imagick build and is kept in
    // data/temp, so this tile does not draw anything on its own. Yellow only
    // while drawing is paused after a drawing that never finished.
    $draw_agents = defined('WORKSPACE_ENABLED') && WORKSPACE_ENABLED;
    $draw_pictures = false;

    if (function_exists('pg_tr_ready') && pg_tr_ready()) {
        pg_tr_load();
        $draw_pictures = (bool) pg_tr_target_languages();
    }

    if (($draw_agents || $draw_pictures) && is_file(PG_FUNCTIONS_DIR . '/includes/fn/image_draw.php')) {

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/image_draw.php');

        $draw_can = pg_image_draw_can();

        // Each state's sentence names what the drawing is for here: the
        // canvases agents write, the translated pictures, or both.
        $draw_for = $draw_pictures ? ($draw_agents ? 'both' : 'pictures') : 'agents';
        $draw_texts = array(
            'paused' => array(
                'agents'   => 'A canvas drawing on this server did not finish, so the server draws no canvas for a day. Members\' browsers draw the canvases agents write until then.',
                'pictures' => 'A canvas drawing on this server did not finish, so the server draws no canvas for a day. An open panel draws the languages of translated Artifact Canvas pictures, animations and videos among them, until then.',
                'both'     => 'A canvas drawing on this server did not finish, so the server draws no canvas for a day. Until then members\' browsers draw the canvases agents write, and an open panel the languages of translated Artifact Canvas pictures, animations and videos among them.',
            ),
            'off' => array(
                'agents'   => 'This server does not draw canvases itself: Imagick is missing or does not draw the test pictures faithfully. Members\' browsers draw the canvases agents write.',
                'pictures' => 'This server does not draw canvases itself: Imagick is missing or does not draw the test pictures faithfully. An open panel draws the languages of translated Artifact Canvas pictures, animations and videos among them.',
                'both'     => 'This server does not draw canvases itself: Imagick is missing or does not draw the test pictures faithfully. Members\' browsers draw the canvases agents write, and an open panel the languages of translated Artifact Canvas pictures, animations and videos among them.',
            ),
            'on' => array(
                'agents'   => 'This server draws the canvases agents write at once, wherever it draws every part of one faithfully. A member\'s browser then draws each again with the image editor.',
                'pictures' => 'With nobody in the panel, this server draws the languages of translated Artifact Canvas pictures, GIF, APNG and WebP animations among them and videos where its ffmpeg can, wherever it draws every part of one faithfully. An open panel draws the others.',
                'both'     => 'This server draws the canvases agents write at once, and the languages of translated Artifact Canvas pictures, GIF, APNG and WebP animations among them and videos where its ffmpeg can, with nobody in the panel, wherever it draws every part of one faithfully. Browsers draw the others, and a member\'s browser draws an agent\'s canvas again with the image editor.',
            ),
        );

        if (!empty($draw_can['paused'])) {
            $output .= $makeIcon(
                'bi-palette-fill',
                'fg-warning',
                'Canvas Drawing',
                $draw_texts['paused'][$draw_for],
                lang('Paused')
            );
        } elseif (empty($draw_can['shapes'])) {
            $output .= $makeIcon(
                'bi-palette-fill',
                'fg-secondary',
                'Canvas Drawing',
                $draw_texts['off'][$draw_for],
                lang('Off')
            );
        } else {
            $draw_detail = array();
            $draw_parts = array(
                'Shapes'   => !empty($draw_can['shapes']),
                'Text'     => !empty($draw_can['text']),
                'Icons'    => !empty($draw_can['icons']),
                'Pictures' => !empty($draw_can['pictures']),
                'SVG'      => !empty($draw_can['svg']),
            );

            foreach ($draw_parts as $draw_part => $draw_drawn) {
                $draw_detail[] = array(
                    'label' => lang($draw_part) . ((($draw_part === 'Pictures') && $draw_drawn) ? ' (' . strtoupper(implode(', ', $draw_can['pictures'])) . ')' : ''),
                    'state' => $draw_drawn ? 'ok' : 'info',
                    'when'  => $draw_drawn ? lang('Drawn by the server') : lang('Left to browsers'),
                );
            }

            $draw_detail[] = array('label' => $draw_can['engine'], 'state' => 'info', 'when' => '');

            // A translated animation's copy: GIF, APNG and WebP by the own
            // writers (includes/fn/anim_encode.php), MP4 and WebM and a
            // video clip layer's frames by the host's ffmpeg where it is
            // installed (includes/fn/ffmpeg.php, probed once per binary and
            // kept in data/temp); the rest by an open panel. The rule is the
            // translation job's own (pg_picture_tr_server_makes()).
            if ($draw_pictures && is_file(PG_FUNCTIONS_DIR . '/includes/fn/picture_server_draw.php')) {
                require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_server_draw.php');

                $video_can = pg_ffmpeg_can();
                $draw_makes = pg_picture_tr_server_makes_from($draw_can, pg_anim_encode_formats(), $video_can);
                $draw_made = array(
                    array(lang('Animations'), $draw_makes['animations'], 'GIF, APNG, WebP'),
                    array(lang('Videos'), $draw_makes['videos'], 'MP4, WebM'),
                );

                foreach ($draw_made as $draw_formats) {
                    $draw_detail[] = array(
                        'label' => $draw_formats[0] . ' (' . ($draw_formats[1] ? implode(', ', $draw_formats[1]) : $draw_formats[2]) . ')',
                        'state' => $draw_formats[1] ? 'ok' : 'info',
                        'when'  => $draw_formats[1] ? lang('Drawn by the server') : lang('Left to browsers'),
                    );
                }

                $draw_detail[] = array(
                    'label' => lang('Video clips'),
                    'state' => $draw_makes['clips'] ? 'ok' : 'info',
                    'when'  => $draw_makes['clips'] ? lang('Drawn by the server') : lang('Left to browsers'),
                );

                if ($video_can['engine'] !== '') {
                    $draw_detail[] = array('label' => $video_can['engine'], 'state' => 'info', 'when' => '');
                }
            }

            $output .= $makeIcon(
                'bi-palette-fill',
                'fg-success',
                'Canvas Drawing',
                $draw_texts['on'][$draw_for],
                lang('On'),
                '',
                $draw_detail
            );
        }
    }

    $group = 'maintenance';

    // 💾 Last backup
    //
    // Read from the directory, NOT from config.last_software_auto_backup. That
    // column is the scheduler's cursor, not a record of what happened: opening
    // backups.php sets it to 0 to force the next run, so a check trusting it
    // would announce "never backed up" to anyone who had just visited the
    // backup screen. The folders are the only thing that knows, and
    // pg_backup_newest() is the one reading of them that the operations
    // alerts share.
    $backup_found = pg_backup_newest();
    $backup_count = $backup_found['count'];
    $backup_newest = $backup_found['newest'];

    $auto_backup_off = (defined('SOFTWARE_AUTO_BACKUP') && (SOFTWARE_AUTO_BACKUP == false));

    // The age is judged by pg_backup_age_state(), the rule the operations
    // alert follows too; colour and cost come from
    // pg_system_status_backup_reading(): a missing backup is red, one more
    // than a month old amber, a switched-off schedule grey and free, and a
    // failed remote copy amber at half the weight.
    $backup_age_state = pg_backup_age_state($backup_newest, time());
    $backup_icon = 'bi-hdd-network-fill';
    $backup_value = ($backup_age_state === 'fail')
        ? lang('Never')
        : get_relative_time(array('timestamp' => $backup_newest, 'format' => 'plain_text'));

    // The remote copy of the automatic backup (FTP, S3 or a cloud drive). A
    // backup that exists only on the server it protects is lost with that
    // server, so a failed copy is worth a warning even while the local backup
    // is fresh, and is listed as a row.
    $backup_detail = array();
    $backup_remote_failed = false;

    if (pg_backup_settings_ready()) {

        $backup_settings = pg_backup_settings();

        if (($backup_settings['backup_remote_type'] !== '') && ($backup_settings['backup_remote_error'] !== '')) {

            $backup_remote_failed = true;
            $backup_detail[] = array(
                'label' => $backup_settings['backup_remote_error'],
                'state' => 'fail',
                'when'  => lang('Remote copy'),
            );
        }
    }

    $backup_reading = pg_system_status_backup_reading($backup_age_state, $auto_backup_off, $backup_remote_failed);
    $backup_color = $backup_reading['color'];
    $backup_message = $backup_reading['remote_note']
        ? rtrim(lang($backup_reading['message'])) . ' ' . lang('The last remote backup copy failed.')
        : $backup_reading['message'];

    // The date of the last whole backup, and the one that is being written.
    // Neither changes the colour or the figure.
    if (!$auto_backup_off) {
        $backup_message = implode(' ', array_filter(array(
            lang($backup_message),
            ($backup_age_state === 'warn') ? pg_ops_backup_stale_text($backup_newest) : '',
            pg_backup_unfinished_text(pg_backup_unfinished()),
        )));
    }

    $score -= $weights['backup'] * $backup_reading['share'];

    $output .= $makeIcon(
        $backup_icon,
        $backup_color,
        'Last Backup',
        $backup_message,
        $backup_value,
        'backups.php',
        $backup_detail
    );

    // ⬆️ Software update
    //
    // SOFTWARE_UPDATE_AVAILABLE is set in init.php from the periodic check.
    // Green only from a recent check that got an answer: the stamp in config
    // is written before the request, so a failed check, an old one or checks
    // turned off say nothing about whether an update waits, and are scored
    // like a site never checked (pg_update_check_state()).
    $update_state = pg_update_check_state(
        (defined('SOFTWARE_UPDATE_AVAILABLE') && SOFTWARE_UPDATE_AVAILABLE),
        !(defined('SOFTWARE_UPDATE_CHECK') && (SOFTWARE_UPDATE_CHECK != true)),
        defined('LAST_SOFTWARE_UPDATE_CHECK_TIMESTAMP') ? (int) LAST_SOFTWARE_UPDATE_CHECK_TIMESTAMP : 0,
        pg_update_check_last_answer(),
        time()
    );

    // A server whose PHP has no OpenSSL verifies updates with the SLH-DSA
    // signature alone (pg_vendor_update_steps()): a check that is
    // otherwise green turns amber with that text, any other state carries
    // it as a row. The score is not touched: updates are still verified.
    $update_one_signature = pg_update_one_signature_warning();
    $update_detail = ($update_one_signature === '') ? array()
        : array(array('label' => lang($update_one_signature), 'state' => 'warn', 'when' => ''));

    if ($update_state === 'available') {
        $output .= $makeIcon(
            'bi-arrow-up-circle-fill',
            'fg-warning',
            'Software Update',
            'A software update is available.',
            lang('New version'),
            'software_update.php',
            $update_detail
        );
        $score -= $weights['update'] * pg_system_status_cost_share('fg-warning');
    } elseif ($update_state === 'off') {
        $output .= $makeIcon(
            'bi-arrow-up-circle',
            'fg-warning',
            'Software Update',
            'Update checks are turned off in data/config.php (SOFTWARE_UPDATE_CHECK), so it is not known whether an update is waiting.',
            lang('Checks off'),
            'software_update.php',
            $update_detail
        );
        $score -= $weights['update'] * pg_system_status_cost_share('fg-warning');
    } elseif ($update_state === 'never') {
        $output .= $makeIcon(
            'bi-arrow-up-circle',
            'fg-warning',
            'Software Update',
            'The software has never been checked for updates, so it is not known whether one is waiting.',
            lang('Not checked'),
            'software_update.php',
            $update_detail
        );
        $score -= $weights['update'] * pg_system_status_cost_share('fg-warning');
    } elseif ($update_state === 'failed') {
        $output .= $makeIcon(
            'bi-arrow-up-circle',
            'fg-warning',
            'Software Update',
            'The last update check got no answer from the update server, so it is not known whether an update is waiting. The Site Log has the reason.',
            lang('Check failed'),
            'software_update.php',
            $update_detail
        );
        $score -= $weights['update'] * pg_system_status_cost_share('fg-warning');
    } elseif ($update_state === 'stale') {
        $output .= $makeIcon(
            'bi-arrow-up-circle',
            'fg-warning',
            'Software Update',
            'The last answer of the update server is more than a week old, so it is not known whether an update is waiting.',
            lang('Not checked recently'),
            'software_update.php',
            $update_detail
        );
        $score -= $weights['update'] * pg_system_status_cost_share('fg-warning');
    } else {
        $output .= $makeIcon(
            'bi-check-circle-fill',
            ($update_one_signature === '') ? 'fg-success' : 'fg-warning',
            'Software Update',
            ($update_one_signature === '') ? 'The software is up to date.' : $update_one_signature,
            defined('VERSION') ? VERSION : lang('OK'),
            'software_update.php'
        );
    }

    // ⏱ Scheduled tasks
    //
    // The cron entries live outside the software, so nothing here can ask
    // whether a job is scheduled. What the panel has is the run each job
    // records when it finishes; the useful signal is a job that used to finish
    // and no longer does.
    //
    // Never run is therefore NOT a failure and costs nothing — it is a site
    // that does not use that job, or one whose cron was never set up. The
    // penalty is reserved for a job with a recorded run that has since gone
    // quiet, which is unambiguous: it worked, now it doesn't.
    //
    // A dispatched job reads its completion marker when it has one: the
    // dispatcher stamps every tick, finished or not (pg_cron_health_runs()).
    $cron_runs = function_exists('pg_cron_health_last_runs') ? pg_cron_health_last_runs() : null;

    // null means the table is not there yet. Silence beats reporting every job
    // as broken on an installation that has simply not been upgraded.
    if ($cron_runs !== null) {

        $cron_jobs = pg_cron_jobs();
        $cron_dispatched = pg_cron_dispatch_list();
        $cron_dispatching = (defined('JOB_DISPATCH_ENABLED') && JOB_DISPATCH_ENABLED);
        $cron_inactive = pg_cron_inactive_jobs();
        $cron_ok = 0;
        $cron_never = 0;
        $cron_stalled = array();
        $cron_detail = array();

        foreach ($cron_jobs as $cron_key => $cron_job) {

            $cron_seen = isset($cron_runs[$cron_key]) ? (int) $cron_runs[$cron_key] : 0;

            // A job switched off records no finish, by its own setting or
            // because the general job no longer runs it: the alert passes it
            // over (pg_ops_cron_stalled()), and so does the tile.
            $cron_reading = pg_system_status_cron_state(
                $cron_seen,
                (int) $cron_job['stale_after'],
                time(),
                pg_ops_cron_expected($cron_key, $cron_job, $cron_dispatched, $cron_dispatching, $cron_inactive)
            );
            $cron_word = '';

            if ($cron_reading === 'never') {
                $cron_never++;
                $cron_state = 'info';
                $cron_when = lang('Never');
            } elseif ($cron_reading === 'off') {
                $cron_state = 'info';
                $cron_word = lang('Off');
                $cron_when = get_relative_time(array('timestamp' => $cron_seen, 'format' => 'plain_text'));
            } elseif ($cron_reading === 'stopped') {
                $cron_stalled[] = $cron_job['label'];
                $cron_state = 'fail';
                // plain_text: a <time> element would be baked into the cache
                // and carry a tooltip built from a timestamp up to ten minutes
                // out of date. The text is relative either way.
                $cron_when = get_relative_time(array('timestamp' => $cron_seen, 'format' => 'plain_text'));
            } else {
                $cron_ok++;
                $cron_state = 'ok';
                $cron_when = get_relative_time(array('timestamp' => $cron_seen, 'format' => 'plain_text'));
            }

            $cron_row = array(
                'label' => $cron_job['label'],
                'state' => $cron_state,
                'when'  => $cron_when,
            );

            if ($cron_word !== '') {
                $cron_row['word'] = $cron_word;
            }

            // Where the general job's last tick ended the process, until a
            // later tick runs every part (includes/fn/job_parts.php).
            if (($cron_key === 'job') && function_exists('pg_job_stop_now')) {
                $cron_stop = pg_job_stop_now();

                if ($cron_stop !== null) {
                    $cron_row['note'] = pg_job_stop_text($cron_stop);
                }
            }

            $cron_detail[] = $cron_row;
        }

        // The general job runs the operations checks, so it cannot report
        // its own death: a panel visit that finds a job stopped asks the
        // alert check as well (one more read of cron_runs, once per cache
        // period; the alert itself goes out at most once a day).
        if ($cron_stalled && function_exists('pg_ops_alerts_enabled') && pg_ops_alerts_enabled()) {
            try {
                pg_ops_alerts_check_cron(time());
            } catch (\Throwable $e) {
                // The tile below says the same thing; the alert is a courtesy.
            }
        }

        if ($cron_stalled) {
            $cron_message = rtrim(lang('Scheduled task(s) that have stopped running:')) . ' ' . implode(', ', $cron_stalled);

            // A stopped general job and the jobs behind it weigh as failed
            // checks do, not as one housekeeping tile.
            $cron_charge = pg_ops_cron_score_charge(
                $cron_jobs,
                $cron_runs,
                time(),
                $cron_dispatched,
                $cron_dispatching,
                $cron_inactive,
                $weights['cron'],
                $weights['cron_general']
            );

            // The panel's first line says what is wrong when the general
            // job is the cause: every other job waits on it.
            $cron_lead = $cron_charge['general']
                ? lang(array(
                    'string' => 'The general job has not finished for {var:1}.',
                    'vars'   => pg_cron_stopped_for((int) $cron_runs['job'], time()),
                ))
                : '';

            if ($cron_lead !== '') {
                $cron_message = $cron_lead . ' ' . $cron_message;
            }

            $output .= $makeIcon(
                'bi-clock-fill',
                'fg-danger',
                'Scheduled Tasks',
                $cron_message,
                lang(array(
                    'string' => '{var:1} stopped',
                    'vars' => pg_format_number(count($cron_stalled), 0),
                )),
                // The Scheduled jobs row: the general job's command line and
                // each job's switch and schedule.
                pg_settings_link('maintenance', 'pgset-cron'),
                $cron_detail
            );
            if ($cron_lead !== '') {
                $checks[count($checks) - 1]['lead'] = $cron_lead;
            }

            $score -= ($weights['cron'] + $cron_charge['extra']) * pg_system_status_cost_share('fg-danger');
            $possible += $cron_charge['extra'];
        } elseif ($cron_ok > 0) {
            $output .= $makeIcon(
                'bi-clock-fill',
                'fg-success',
                'Scheduled Tasks',
                'Scheduled tasks are running on time.',
                lang(array(
                    'string' => '{var:1} running',
                    'vars' => pg_format_number($cron_ok, 0),
                )),
                '',
                $cron_detail
            );
        } else {
            $output .= $makeIcon(
                'bi-clock',
                'fg-secondary',
                'Scheduled Tasks',
                'No scheduled task has run yet. Set up cron jobs if you want them.',
                // Shorter than 'Never' on purpose: this tile carries a chevron
                // as well, and "Hiçbir zaman" does not fit beside it. The
                // per-job panel underneath spells it out anyway.
                lang('None yet'),
                '',
                $cron_detail
            );
        }
    }

    // 📡 Webhook deliveries
    //
    // The signal worth having is not "is the dispatcher running" - the
    // scheduled-task check above already covers that - but "has a subscription
    // stopped being delivered to". A delivery that fails six times marks its
    // subscription failing and new events are held, and from the outside that
    // looks exactly like a quiet week: the marketplace stops hearing about orders and
    // nothing on the site says so.
    //
    // A site with no subscriptions gets no tile at all. It is not a check that
    // passed, it is a feature that is not in use, and scoring it as a pass
    // would dilute the checks that did run.
    //
    // The table is asked for before it is read. Files land before the schema
    // does, and since PHP 8.1 a query on a table that is not there is an
    // exception that @ does not silence: this one line took the whole
    // dashboard down on a site whose 2026.4.4 step had not created the API
    // tables. The rule for anything that touches a table a migration adds is
    // to probe first (see the upgrade bridge near pg_code_version()).
    $webhook_list = false;

    if (defined('DB_CONNECTED') && DB_CONNECTED) {
        try {
            if (pg_schema_has('api_webhooks')) {

                // api_webhook_app_usable(), the dispatcher's test of the
                // application, and the columns it reads.
                require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/webhooks.php');

                // The rows themselves rather than a GROUP BY, because the tile
                // opens into a list and the question after "3 active" is which
                // three. The table holds one row per subscription and a busy
                // shop has a handful; twenty-five is a ceiling for the panel,
                // not a limit anyone is expected to meet.
                //
                // The application is joined in because it decides whether the
                // subscription is delivered to at all: the dispatcher skips one
                // whose application was deleted, switched off, is past its
                // expiry date or has no available owner, and something nothing
                // is sent to must not be counted as active.
                $webhook_list = @mysqli_query(db::$con,
                    "SELECT api_webhooks.url, api_webhooks.status, api_webhooks.app_id, api_webhooks.events,
                        api_apps.scopes AS app_scopes, api_apps.owner_user_id AS app_owner_user_id,
                        " . api_app_state_columns('app_') . "
                        FROM api_webhooks
                        LEFT JOIN api_apps ON api_apps.id = api_webhooks.app_id" . api_app_state_join() . "
                        ORDER BY api_webhooks.id ASC
                        LIMIT 25");
            }
        } catch (\Throwable $e) {
            $webhook_list = false;
        }
    }

    if ($webhook_list !== false) {

        $webhook_total = 0;
        $webhook_active = 0;
        $webhook_failing = 0;
        $webhook_detail = array();

        $webhook_now = time();

        while ($webhook_row = mysqli_fetch_assoc($webhook_list)) {

            $webhook_total++;

            $webhook_row_state = pg_system_status_webhook_row(
                $webhook_row['status'],
                api_app_state_row($webhook_row, 'app_'),
                $webhook_now
            );

            // Delivered to by its application, yet sent nothing for want of a
            // permission (api_webhook_hook_state()).
            if (($webhook_row_state === 'active') && api_webhook_hook_state(
                api_webhook_hook_app($webhook_row),
                (array) json_decode((string) $webhook_row['events'], true)
            )['stopped']) {
                $webhook_row_state = 'not_permitted';
            }

            if ($webhook_row_state === 'failing') {

                $webhook_failing++;
                $webhook_state = 'fail';
                $webhook_when = lang('Failing');

            } elseif ($webhook_row_state === 'stopped') {

                $webhook_state = 'info';
                $webhook_when = lang('Stopped');

            } elseif ($webhook_row_state === 'expired') {

                $webhook_state = 'fail';
                $webhook_when = lang('Application expired');

            } elseif ($webhook_row_state === 'owner') {

                $webhook_state = 'fail';
                $webhook_when = lang('Owner unavailable');

            } elseif ($webhook_row_state === 'not_permitted') {

                $webhook_state = 'fail';
                $webhook_when = lang('Not delivered');

            } elseif ($webhook_row_state === 'no_application') {

                $webhook_state = 'fail';
                $webhook_when = lang('No application');

            } else {

                $webhook_active++;
                $webhook_state = 'ok';
                $webhook_when = lang('Active');

            }

            $webhook_detail[] = array(
                // Scheme and host only: the path can carry the secret.
                'label' => pg_ops_alert_mask_url($webhook_row['url']),
                'state' => $webhook_state,
                'when'  => $webhook_when,
            );
        }

        if ($webhook_total > 0) {

            // Deliveries that ran out of attempts. next_attempt_at is set to
            // zero when a row is given up on, which is what separates them from
            // the ones still waiting their turn. Chat notifications
            // (webhook_id 0) are no subscription; their failures show on
            // their target in Site Settings.
            $webhook_stuck = 0;

            $webhook_queue = @mysqli_query(db::$con,
                "SELECT COUNT(*) AS total FROM api_webhook_queue WHERE next_attempt_at = 0 AND webhook_id > 0");

            if ($webhook_queue !== false) {
                $webhook_queue_row = mysqli_fetch_assoc($webhook_queue);
                $webhook_stuck = is_array($webhook_queue_row) ? (int) $webhook_queue_row['total'] : 0;
            }

            // The tile opens the list rather than the top of the application
            // screen: the subscriptions are at the foot of it, and one of them
            // may belong to no application at all.
            $webhook_href = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/api_settings.php#events';

            if ($webhook_failing > 0) {

                $output .= $makeIcon(
                    'bi-send-fill',
                    'fg-danger',
                    'Webhooks',
                    'An event notification address stopped answering and is no longer being tried. The system it feeds is not hearing about orders.',
                    lang(array(
                        'string' => '{var:1} not delivering',
                        'vars' => pg_format_number($webhook_failing, 0),
                    )),
                    $webhook_href,
                    $webhook_detail
                );

                $score -= $weights['webhooks'] * pg_system_status_cost_share('fg-danger');

            } elseif ($webhook_stuck > 0) {

                $output .= $makeIcon(
                    'bi-send-fill',
                    'fg-warning',
                    'Webhooks',
                    'Some event notifications could not be delivered and were given up on. The address is answering again, so the ones that follow will arrive.',
                    lang(array(
                        'string' => '{var:1} undelivered',
                        'vars' => pg_format_number($webhook_stuck, 0),
                    )),
                    $webhook_href,
                    $webhook_detail
                );

                $score -= $weights['webhooks'] * pg_system_status_cost_share('fg-warning');

            } elseif ($webhook_active > 0) {

                $output .= $makeIcon(
                    'bi-send-fill',
                    'fg-success',
                    'Webhooks',
                    'Event notifications are being delivered.',
                    lang(array(
                        'string' => '{var:1} active',
                        'vars' => pg_format_number($webhook_active, 0),
                    )),
                    $webhook_href,
                    $webhook_detail
                );

            } else {

                // Registered and not being sent to: every subscription is
                // switched off, or the application behind it is gone,
                // switched off or expired. Nothing
                // is wrong with the site, so nothing comes off the score - but
                // the green tile used to count these as active, and an
                // integrator reading "2 active" while their endpoint hears
                // nothing looks in the wrong place for the rest of the day.
                $output .= $makeIcon(
                    'bi-send',
                    'fg-secondary',
                    'Webhooks',
                    'Every event subscription is switched off, or the application that registered it is gone, switched off or expired. Nothing is being delivered.',
                    lang(array(
                        'string' => '{var:1} stopped',
                        'vars' => pg_format_number($webhook_total, 0),
                    )),
                    $webhook_href,
                    $webhook_detail
                );

            }

        }

    }

    // 🔔 Operations alerts (includes/fn/ops_alerts.php)
    //
    // What was told, not a check of its own: every problem behind an alert is
    // already a tile above, and scoring the alert as well would count it
    // twice. Reported, therefore, and not scored - like Database Size was. The
    // tile opens into the last alert of each kind from the past week, which is
    // the one place an operator who deleted the bell entries can still see
    // what went out. No tile before the upgrade adds the switch.
    //
    // A row says when the alert was sent, and whether its problem still
    // holds where this reading can tell cheaply: the backup age and the
    // scheduled tasks read above, the object storage's failed calls (a small
    // file the tile below reads too) and one grouped count of the open
    // security findings, the rule the alert itself follows. The chip warns
    // only while a row is still open. The rows carry the alert's code and no
    // address: the link is chosen for the reader when the chip is drawn.
    if (function_exists('pg_ops_alert_recent') && pg_schema_has('config', 'ops_alerts')) {

        $alerts_href = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/settings_maintenance.php#pgset-alerts';

        if (!pg_ops_alerts_enabled()) {

            $output .= $makeIcon(
                'bi-bell-slash',
                'fg-secondary',
                'Operations Alerts',
                'Operations alerts are switched off: a failed backup or a stopped scheduled task is not told to anyone.',
                lang('Off'),
                $alerts_href
            );

        } else {

            $alerts_recent = pg_ops_alert_recent(7);
            $alerts_detail = array();
            $alerts_states = array();
            $alerts_codes = pg_ops_alert_codes();
            $alerts_facts = pg_ops_alert_facts($alerts_recent, array(
                'backup_age' => isset($backup_age_state) ? ($backup_age_state !== 'pass') : null,
                'cron'       => (isset($cron_runs) && ($cron_runs !== null)) ? !empty($cron_stalled) : null,
                'base_move'  => ($base_move_stuck !== ''),
            ));

            foreach ($alerts_recent as $alerts_code => $alerts_row) {

                $alerts_state = pg_ops_alert_row_state(pg_ops_alert_holds($alerts_code, $alerts_facts));
                $alerts_states[] = $alerts_state;
                $alerts_when = get_relative_time(array('timestamp' => $alerts_row['timestamp'], 'format' => 'plain_text'));

                if ($alerts_state === 'sent') {
                    $alerts_word = lang('Sent');
                } else {
                    $alerts_word = ($alerts_state === 'open') ? lang('Still open') : lang('Resolved');
                    $alerts_when = lang(array('string' => 'Sent {var:1}', 'vars' => $alerts_when));
                }

                $alerts_detail[] = array(
                    'label'      => $alerts_row['label'] . (($alerts_row['detail'] !== '') ? ' - ' . $alerts_row['detail'] : ''),
                    'state'      => pg_ops_alert_row_dot($alerts_codes[$alerts_code]['type'], $alerts_state),
                    'word'       => $alerts_word,
                    'when'       => $alerts_when,
                    'alert_code' => $alerts_code,
                );
            }

            if ($alerts_detail) {
                $alerts_color = pg_ops_alert_chip_color($alerts_states);
                $output .= $makeIcon(
                    'bi-bell-fill',
                    $alerts_color,
                    'Operations Alerts',
                    ($alerts_color === 'fg-warning')
                        ? 'The alerts sent in the last seven days are listed; at least one problem is still open. A resolved alert stays listed for a week.'
                        : 'The alerts sent in the last seven days are listed. A resolved alert stays listed for a week.',
                    lang(array(
                        'string' => '{var:1} in 7 days',
                        'vars'   => pg_format_number(count($alerts_detail), 0),
                    )),
                    $alerts_href,
                    $alerts_detail
                );
            } else {
                $output .= $makeIcon(
                    'bi-bell-fill',
                    'fg-success',
                    'Operations Alerts',
                    'No operations alert was sent in the last seven days.',
                    lang('None'),
                    $alerts_href
                );
            }
        }
    }

    // Object storage (includes/fn/object_storage_health.php)
    //
    // A tile only while a store is set up and switched on. Reported, not
    // scored: calls that could not reach it in the last hour, else files the
    // move job left on the disk after its attempts, else reachable.
    if (function_exists('pg_os_health_recent') && pg_os_ready(pg_os_settings())) {

        $storage_href = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/settings_maintenance.php#pgset-storage';
        $storage_recent = pg_os_health_recent(time());
        $storage_move = pg_os_health_move_failures(pg_file_move_state_normalize(json_decode((string) pg_config_text('object_storage_move'), true)), pg_file_move_attempts());

        // Where the uploaded files are, a line under every state of the tile.
        $storage_usage = pg_file_storage_usage();
        $storage_name = pg_os_store_name(pg_os_settings());
        $storage_where = array(
            array('label' => lang(array('string' => 'On the disk: {var:1} files ({var:2})', 'vars' => array(pg_format_number($storage_usage['local_files'], 0), convert_bytes_to_string($storage_usage['local_bytes'], 1)))), 'state' => 'ok', 'when' => ''),
            array('label' => lang(array('string' => 'In {var:1}: {var:2} files ({var:3})', 'vars' => array($storage_name, pg_format_number($storage_usage['stored_files'], 0), convert_bytes_to_string($storage_usage['stored_bytes'], 1)))), 'state' => 'ok', 'when' => ''),
        );

        if ($storage_recent['count'] >= pg_os_health_threshold()) {
            $output .= $makeIcon(
                'bi-cloud-slash',
                'fg-danger',
                'Object Storage',
                'Calls to the object storage failed in the last hour. Files already there are not served until it answers again.',
                lang(array('string' => '{var:1} failed in 1 hour', 'vars' => pg_format_number($storage_recent['count'], 0))),
                $storage_href,
                array_merge(array(array('label' => $storage_recent['message'], 'state' => 'fail', 'when' => '')), $storage_where)
            );
        } elseif ($storage_move['given_up'] > 0) {
            $storage_detail = array();

            foreach ($storage_move['given_up_ids'] as $storage_id) {
                $storage_name = (string) db_value("SELECT name FROM files WHERE id = '" . (int) $storage_id . "'");
                $storage_detail[] = array('label' => ($storage_name !== '') ? $storage_name : '#' . $storage_id, 'state' => 'warn', 'when' => '');
            }

            $output .= $makeIcon(
                'bi-cloud-arrow-up',
                'fg-warning',
                'Object Storage',
                'Some files could not be moved to the object storage after three attempts and stay on the disk. The Site Log names each one.',
                lang(array('string' => '{var:1} left on the disk', 'vars' => pg_format_number($storage_move['given_up'], 0))),
                $storage_href,
                array_merge($storage_detail, $storage_where)
            );
        } else {
            $output .= $makeIcon(
                'bi-cloud-check',
                'fg-success',
                'Object Storage',
                'The object storage answered every call in the last hour.',
                ($storage_move['failing'] > 0)
                    ? lang(array('string' => '{var:1} being retried', 'vars' => pg_format_number($storage_move['failing'], 0)))
                    : lang('Reachable'),
                $storage_href,
                $storage_where
            );
        }
    }

    // 🚧 Maintenance mode (includes/fn/maintenance_mode.php)
    //
    // A tile only while the switch is on: a site that never uses the mode has
    // nothing to read here. Reported, not scored - closing the site to
    // visitors is a decision, not a fault - and in the actions column, so the
    // operator who opened it for an hour sees on every dashboard that it is
    // still on.
    //
    // While the tile says "on" with an end time, that end time goes into the
    // cache as 'stale_at': the mode ends by the clock, with no save to drop
    // the cache, and the tile must turn to "Ended" when visitors see the
    // site again, not up to ten minutes later.
    $stale_at = 0;

    if (function_exists('pg_maintenance_settings') && pg_schema_has('config', 'maintenance_mode')) {

        $maintenance = pg_maintenance_settings();
        $maintenance_href = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/settings_maintenance.php#pgset-maintenance';

        if ($maintenance['on'] && pg_maintenance_holds(true, $maintenance['until'], time())) {

            $stale_at = (int) $maintenance['until'];

            $output .= $makeIcon(
                'bi-cone-striped',
                'fg-warning',
                'Maintenance Mode',
                'Maintenance mode is on: visitors see the maintenance screen.',
                ($maintenance['until'] > 0)
                    ? lang(array('string' => 'Until {var:1}', 'vars' => array(pg_maintenance_time_text($maintenance['until']))))
                    : lang('On'),
                $maintenance_href
            );

        } elseif ($maintenance['on']) {

            $output .= $makeIcon(
                'bi-cone-striped',
                'fg-secondary',
                'Maintenance Mode',
                'The end time of maintenance mode has passed, so visitors see the site again. Switch it off, or set a new end time.',
                lang('Ended'),
                $maintenance_href
            );
        }
    }

    // 📶 Product feeds (includes/fn/product_feeds.php)
    //
    // A tile only while a feed is on. A platform keeps reading the last file
    // it was given, so a feed that stopped being built goes unnoticed until
    // the prices it shows are wrong: red when the last build failed, yellow
    // when a feed was never built or not for two days (the daily job is not
    // running). Reported, not scored, like Maintenance Mode: an integration
    // the operator chose, not a fault of the site itself.
    if (function_exists('pg_product_feed_health') && pg_product_feed_schema_ready()) {

        $feeds_health = pg_product_feed_health(pg_product_feed_settings(), time());

        if ($feeds_health['state'] !== 'none') {

            $feeds_texts = pg_product_feed_format_texts();
            $feeds_href = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/settings_commerce.php#pgset-feeds';
            $feeds_detail = array();

            foreach ($feeds_health['rows'] as $feeds_row) {
                if ($feeds_row['state'] === 'fail') {
                    $feeds_when = lang('Failing');
                } elseif ($feeds_row['built_at'] <= 0) {
                    $feeds_when = lang('Not built yet.');
                } else {
                    $feeds_when = get_relative_time(array('timestamp' => $feeds_row['built_at'], 'format' => 'plain_text'));
                }

                $feeds_detail[] = array(
                    'label' => $feeds_texts[$feeds_row['format']]['label'],
                    'state' => $feeds_row['state'],
                    'when'  => $feeds_when,
                );
            }

            if ($feeds_health['state'] === 'fail') {

                $output .= $makeIcon(
                    'bi-rss-fill',
                    'fg-danger',
                    'Product Feeds',
                    'A product feed could not be built. Platforms still read the file built before, which no longer follows the shop. The reason is on the Product Feeds card.',
                    lang(array('string' => '{var:1} failing', 'vars' => pg_format_number($feeds_health['failing'], 0))),
                    $feeds_href,
                    $feeds_detail
                );

            } elseif ($feeds_health['state'] === 'warn') {

                $output .= $makeIcon(
                    'bi-rss',
                    'fg-warning',
                    'Product Feeds',
                    'A product feed has not been built for more than two days. Check that the scheduled tasks run, or build it from the Product Feeds card.',
                    lang(array('string' => '{var:1} not built', 'vars' => pg_format_number($feeds_health['stale'], 0))),
                    $feeds_href,
                    $feeds_detail
                );

            } else {

                $output .= $makeIcon(
                    'bi-rss-fill',
                    'fg-success',
                    'Product Feeds',
                    'The product feeds that are on were built in the last two days.',
                    lang(array('string' => '{var:1} on', 'vars' => pg_format_number($feeds_health['on'], 0))),
                    $feeds_href,
                    $feeds_detail
                );

            }
        }
    }

    // 🛍 Google Merchant Center (includes/fn/merchant_center.php)
    //
    // A tile only once a Merchant Center account is chosen. It reads the
    // issues the daily feed job stored (pg_merchant_refresh_issues()), never
    // Google itself, so the panel does not wait on the Merchant API. Red
    // while products are disapproved or the feed could not be registered,
    // yellow for demoted products, a failed reading or a feed not registered
    // yet. The row opens the account's diagnostics in Merchant Center; the
    // detail rows are Merchant Center's own descriptions of the worst issues.
    if (function_exists('pg_merchant_health') && pg_merchant_ready()) {

        $merchant_state = pg_merchant_state();
        $merchant_health = pg_merchant_health($merchant_state);

        if ($merchant_health !== 'none') {

            $merchant_counts = $merchant_state['issues']['counts'];
            $merchant_tiles = array(
                'fail' => array('bi-bag-x', 'fg-danger', ($merchant_state['register_error'] !== '')
                    ? 'The product feed could not be registered in Merchant Center. Register it again on its page of Connections.'
                    : 'Merchant Center disapproves some products, so they are not shown on Google. Its own description of each issue is in the list.',
                    'DISAPPROVED', '{var:1} disapproving'),
                'warn' => array('bi-bag-dash', 'fg-warning', 'Merchant Center demotes some products, the issues could not be read, or the feed is not registered yet. Its page of Connections has the details.',
                    'DEMOTED', '{var:1} demoting'),
                'ok'   => array('bi-bag-check', 'fg-success', 'Merchant Center fetches the product feed and reports no issue that disapproves or demotes a product.',
                    'NOT_IMPACTED', '{var:1} warnings'),
            );
            $merchant_tile = $merchant_tiles[$merchant_health];

            $output .= $makeIcon(
                $merchant_tile[0],
                $merchant_tile[1],
                'Google Merchant Center',
                $merchant_tile[2],
                ($merchant_counts[$merchant_tile[3]] > 0)
                    ? lang(array('string' => $merchant_tile[4], 'vars' => pg_format_number($merchant_counts[$merchant_tile[3]], 0)))
                    : '',
                pg_merchant_center_url($merchant_state['account']),
                pg_merchant_issue_detail($merchant_state['issues'])
            );
        }
    }

    // 💳 Payment mode (pg_launch_journey_payment_test_ways() in includes/fn/launch_journey.php)
    //
    // A row only on a site whose shop is on and that pressed "Go live" on the
    // set-up card: a payment way put back to test there (a Stripe test key,
    // PayPal sandbox, PayTR test) leaves customers unable to pay for real,
    // and once the card is closed nothing else says so. The card's own rule
    // decides, so the two never disagree; a way whose mode cannot be read is
    // no warning. Reported, not scored, like Product Feeds.
    if (defined('ECOMMERCE') && (ECOMMERCE === true) && function_exists('pg_launch_journey_payment_test_ways')) {

        $payment_test = pg_launch_journey_payment_test_ways(
            true,
            pg_launch_journey_stored()['live_at'],
            pg_launch_journey_payment_facts(),
            defined('ECOMMERCE_PAYMENT_GATEWAY_MODE') ? (string) ECOMMERCE_PAYMENT_GATEWAY_MODE : ''
        );

        if ($payment_test !== null) {

            $payment_href = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/' . pg_settings_link('commerce', 'pgset-payments');

            if ($payment_test) {

                $payment_detail = array();

                foreach ($payment_test as $payment_way) {
                    $payment_driver = pg_payment_driver($payment_way);

                    $payment_detail[] = array(
                        'label' => ($payment_driver !== null) ? $payment_driver['label'] : pg_payment_method_label($payment_way),
                        'state' => 'warn',
                        'when'  => lang('Test'),
                    );
                }

                $output .= $makeIcon(
                    'bi-credit-card',
                    'fg-warning',
                    'Payment Mode',
                    'A payment way that is switched on is in test mode, so customers cannot pay for real. Switch it to live on the Payment Methods card.',
                    lang(array('string' => '{var:1} in test', 'vars' => pg_format_number(count($payment_test), 0))),
                    $payment_href,
                    $payment_detail
                );

            } else {

                $output .= $makeIcon(
                    'bi-credit-card',
                    'fg-success',
                    'Payment Mode',
                    'No payment way that is switched on is in test mode.',
                    lang('Live'),
                    $payment_href
                );

            }
        }
    }

    // 🧾 The shop's own tax zone (includes/fn/tax_shop_rate.php)
    //
    // A tile only while the shop charges tax and its own country is in no tax
    // zone and not on the EU list in use: buyers there pay no tax and nothing
    // else says so. Reported, not scored, like Product Feeds.
    $tax_shop_on = defined('ECOMMERCE') && (ECOMMERCE === true) && pg_tax_switched_on();
    $tax_shop = $tax_shop_on ? pg_shop_own_tax_state() : null;

    if ($tax_shop_on && pg_shop_tax_zone_missing(true, true, $tax_shop, pg_shop_country_in_tax_zone($tax_shop['country']))) {

        $output .= $makeIcon(
            'bi-receipt',
            'fg-warning',
            'Tax Zone',
            'Tax is on, but no tax zone has the shop\'s own country, so buyers there pay no tax. Add a tax zone for it.',
            lang('Missing'),
            OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_tax_zones.php',
            array(array(
                'label' => (string) db_value("SELECT name FROM countries WHERE code = '" . e($tax_shop['country']) . "' LIMIT 1"),
                'state' => 'warn',
                'when'  => lang('No tax zone'),
            ))
        );

    } elseif ($tax_shop_on && pg_shop_state_wanted($tax_shop['country'])) {

        // Zones by state and no state of the shop: the oldest zone's rate
        // stands for its own.
        $output .= $makeIcon(
            'bi-receipt',
            'fg-warning',
            'Tax Zone',
            'Tax zones are drawn by state, but the shop\'s own state is not set, so the rate of the oldest zone stands for the shop\'s own. Choose the state in the organization\'s address.',
            lang('Missing'),
            OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/' . pg_settings_link('general', 'pgset-organization'),
            array()
        );
    }

    // 🏷️ Marketplace prices that take the EU list's VAT for the first time,
    // or the rate of the shop's own state in place of another's
    // (mp_pricing_tax_notes()): the note of the account's card, for a seller
    // who does not open the Marketplaces screen. Gone after 14 days.
    if ($tax_shop_on) {

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/marketplace_pricing_settings.php');

        $price_notes = mp_pricing_tax_notes();

        if ($price_notes) {

            $price_detail = array();

            foreach ($price_notes as $price_note) {
                $price_detail[] = array('label' => $price_note['name'] . ': ' . $price_note['text'], 'state' => 'warn', 'when' => '');
            }

            $output .= $makeIcon(
                'bi-shop',
                'fg-warning',
                'Marketplace Prices',
                'From now on the prices sent to the marketplaces hold the VAT the checkout adds.',
                lang('Changed'),
                OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/marketplace_settings.php' . ((count($price_notes) === 1) ? '?account=' . key($price_notes) : ''),
                $price_detail
            );
        }
    }

    // 📨 Incoming e-mail (ws_mail_fetch_health() in includes/workspace/mail_settings.php)
    //
    // A tile only while a Workspace mailbox with a server is on. Mail that
    // is not read waits unseen in the box, so the team learns of it from the
    // customer: red when a box's last read failed, yellow when a mail over
    // 25 MB was left in a box or a box was not read for an hour (the general
    // job is not running). Reported, not scored, like Product Feeds.
    if (
        defined('WORKSPACE_ENABLED') && WORKSPACE_ENABLED
        && is_file(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php')
    ) {

        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mail_settings.php');

        if (ws_enabled() && ws_mail_ready()) {

            $mail_health = ws_mail_fetch_health((array) db_items("SELECT * FROM ws_mail_boxes WHERE enabled = 1 ORDER BY name"), time());

            if ($mail_health['state'] !== 'none') {

                $mail_href = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/' . pg_settings_workspace_link('ws-mail');
                $mail_detail = array();

                foreach ($mail_health['rows'] as $mail_row) {
                    if ($mail_row['error'] !== '') {
                        $mail_when = ws_mail_error_text($mail_row['error'], $mail_row['detail'], $mail_row['host']);
                    } elseif ($mail_row['checked_at'] <= 0) {
                        $mail_when = lang('Not checked yet');
                    } else {
                        $mail_when = get_relative_time(array('timestamp' => $mail_row['checked_at'], 'format' => 'plain_text'));
                    }

                    $mail_detail[] = array(
                        'label' => ($mail_row['name'] !== '') ? $mail_row['name'] : $mail_row['address'],
                        'state' => $mail_row['state'],
                        'when'  => $mail_when,
                    );
                }

                if ($mail_health['state'] === 'fail') {

                    $output .= $makeIcon(
                        'bi-envelope-exclamation-fill',
                        'fg-danger',
                        'Incoming E-mail',
                        'A mailbox could not be read, so the mail sent to it does not reach its channel. The reason is under Site Settings › E-mail › Mailboxes.',
                        lang(array('string' => '{var:1} failing', 'vars' => pg_format_number($mail_health['failing'], 0))),
                        $mail_href,
                        $mail_detail
                    );

                } elseif ($mail_health['state'] === 'warn') {

                    $output .= $makeIcon(
                        'bi-envelope-exclamation',
                        'fg-warning',
                        'Incoming E-mail',
                        'A mailbox was not read in the last hour, or an e-mail over 25 MB was left in it. Check that the scheduled tasks run.',
                        '',
                        $mail_href,
                        $mail_detail
                    );

                } else {

                    $output .= $makeIcon(
                        'bi-envelope-check-fill',
                        'fg-success',
                        'Incoming E-mail',
                        'The mailboxes that are on were read in the last hour.',
                        lang(array('string' => '{var:1} on', 'vars' => pg_format_number($mail_health['on'], 0))),
                        $mail_href,
                        $mail_detail
                    );

                }
            }
        }
    }

    // 🧾 e-Fatura threshold (includes/erp/efatura_threshold.php)
    //
    // A tile only once this year's sales (without VAT) passed four fifths of
    // a threshold the store keeps, or last year's reached one before its
    // 1 July deadline, and only where the Turkish features are in use: a
    // seller below both has nothing to do, and the rule is Turkish. Yellow
    // while near, red once reached, with the day the move to e-Fatura falls
    // due. Reported, not scored: a legal deadline, not a fault of the site.
    // The sums are read at most once a day.
    if (defined('ERP_ENABLED') && ERP_ENABLED && is_file(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php')) {

        require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');

        if (function_exists('erp_efatura_threshold_ready') && erp_efatura_threshold_ready() && erp_turkish_features()) {

            $efatura = erp_efatura_threshold_report();

            if (in_array($efatura['worst'], array('near', 'reached'), true)) {

                // The card is in Site Settings > Accounting for role < 3; only a
                // role 3 user with the ERP settings right edits it on the screen.
                $efatura_href = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/' . ((defined('USER_ROLE') && ((int) USER_ROLE >= 3))
                    ? 'erp_settings.php#erp_efatura_threshold'
                    : pg_settings_link('accounting', 'pgset-efatura-threshold'));
                $efatura_detail = array();
                $efatura_deadline = '';
                $efatura_deadline_year = 0;

                // Rows of two years (a threshold reached last year stays until
                // its 1 July) name their year; a row of last year names its
                // deadline too.
                $efatura_years = array_unique(array_column($efatura['rows'], 'year'));

                foreach ($efatura['rows'] as $efatura_row) {
                    $efatura_vars = array(
                        pg_format_number($efatura_row['sales'] / 100, 0),
                        pg_format_number($efatura_row['limit'] / 100, 0) . ' ' . BASE_CURRENCY_CODE,
                    );

                    if ($efatura_row['year'] < $efatura['year']) {
                        $efatura_label = lang(array(
                            'string' => ($efatura_row['key'] === 'web') ? 'Sales over the internet in {var:3}: {var:1} of {var:2}, e-Fatura from {var:4}' : 'All sales in {var:3}: {var:1} of {var:2}, e-Fatura from {var:4}',
                            'vars'   => array_merge($efatura_vars, array($efatura_row['year'], date(get_date_format_code() . '/Y', strtotime($efatura_row['deadline'])))),
                        ));
                    } elseif (count($efatura_years) > 1) {
                        $efatura_label = lang(array(
                            'string' => ($efatura_row['key'] === 'web') ? 'Sales over the internet in {var:3}: {var:1} of {var:2}' : 'All sales in {var:3}: {var:1} of {var:2}',
                            'vars'   => array_merge($efatura_vars, array($efatura_row['year'])),
                        ));
                    } else {
                        $efatura_label = lang(array(
                            'string' => ($efatura_row['key'] === 'web') ? 'Sales over the internet: {var:1} of {var:2}' : 'All sales: {var:1} of {var:2}',
                            'vars'   => $efatura_vars,
                        ));
                    }

                    $efatura_detail[] = array(
                        'label' => $efatura_label,
                        'state' => ($efatura_row['state'] === 'reached') ? 'fail' : (($efatura_row['state'] === 'near') ? 'warn' : 'ok'),
                        'when'  => lang(array('string' => '{var:1}%', 'vars' => array($efatura_row['share']))),
                    );

                    // The tile names the first deadline: last year's comes first.
                    if (($efatura_row['state'] === 'reached') && ($efatura_deadline === '')) {
                        $efatura_deadline = $efatura_row['deadline'];
                        $efatura_deadline_year = (int) $efatura_row['year'];
                    }
                }

                if (($efatura['worst'] === 'reached') && ($efatura_deadline_year < $efatura['year'])) {
                    $output .= $makeIcon(
                        'bi-receipt-cutoff',
                        'fg-danger',
                        'e-Fatura Threshold',
                        'Last year\'s sales reached an e-Fatura threshold: the store must issue e-Fatura from the date shown. Ask your accountant and set up an e-document provider.',
                        lang(array('string' => 'From {var:1}', 'vars' => array(date(get_date_format_code() . '/Y', strtotime($efatura_deadline))))),
                        $efatura_href,
                        $efatura_detail
                    );
                } elseif ($efatura['worst'] === 'reached') {
                    $output .= $makeIcon(
                        'bi-receipt-cutoff',
                        'fg-danger',
                        'e-Fatura Threshold',
                        'This year\'s sales reached an e-Fatura threshold: the store must issue e-Fatura from the date shown. Ask your accountant and set up an e-document provider.',
                        lang(array('string' => 'From {var:1}', 'vars' => array(date(get_date_format_code() . '/Y', strtotime($efatura_deadline))))),
                        $efatura_href,
                        $efatura_detail
                    );
                } else {
                    $output .= $makeIcon(
                        'bi-receipt-cutoff',
                        'fg-warning',
                        'e-Fatura Threshold',
                        'This year\'s sales are near an e-Fatura threshold. A store that reaches it must issue e-Fatura from the seventh month of the next year.',
                        lang('Near'),
                        $efatura_href,
                        $efatura_detail
                    );
                }
            }
        }
    }

    // 🏦 Unpaid transfers (includes/fn/transfer_cancel_wait.php)
    //
    // A tile only while the general job, back after standing still for more
    // than a day, holds back the cancelling of unpaid bank transfer orders:
    // the time left to enter the transfers that came in. Reported, not
    // scored, like Product Feeds. The wait ends by the clock, so its end goes
    // into the cache as 'stale_at' beside that of Maintenance Mode.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/transfer_cancel_wait.php');

    $transfer_wait = pg_transfer_cancel_waiting(time());

    if ($transfer_wait !== null) {

        $stale_at = ($stale_at > 0) ? min($stale_at, $transfer_wait['until']) : $transfer_wait['until'];

        $output .= $makeIcon(
            'bi-bank',
            'fg-warning',
            'Unpaid Transfers',
            pg_transfer_cancel_wait_text($transfer_wait['count'], $transfer_wait['until']),
            lang(array('string' => 'Until {var:1}', 'vars' => array(pg_maintenance_time_text($transfer_wait['until'])))),
            OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/' . pg_transfer_cancel_orders_url($transfer_wait['oldest'], time())
        );
    }

    // 🛒 Card orders (pg_card_orders_bare() in includes/fn/card_charge.php)
    //
    // A tile only while a placed card order carries neither a card nor a
    // payment. Reported, not scored: it says what is seen, and the orders are
    // looked at one by one, so the tile opens the newest.
    if (defined('ECOMMERCE') && (ECOMMERCE === true)) {

        $card_orders_bare = pg_card_orders_bare();

        if ($card_orders_bare !== null) {
            $output .= $makeIcon(
                'bi-cart-x',
                'fg-warning',
                'Card Orders',
                pg_card_orders_bare_text($card_orders_bare),
                pg_format_number($card_orders_bare['count'], 0),
                OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_order.php?id=' . $card_orders_bare['orders'][0]['id']
            );
        }
    }

    // Card data (includes/fn/order_card_data.php)
    //
    // A tile only while a gateway is chosen and an order needs no more than
    // its card's last four digits. Reported, not scored; the list opens with
    // these orders for staff to remove their card data.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_card_data.php');

    $order_card_data = pg_order_card_data_status();

    if ($order_card_data !== null) {
        $output .= $makeIcon(
            'bi-credit-card-2-front',
            'fg-warning',
            'Card Data',
            pg_order_card_data_text($order_card_data['count']),
            pg_format_number($order_card_data['count'], 0),
            OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/' . pg_order_card_data_orders_url($order_card_data['oldest'], time())
        );
    }

    // Automatic e-mails nobody sends (includes/fn/automatic_mail_wait.php)
    //
    // A tile only while a profile of automatic e-mails is on and the campaign
    // job is off or has not run for a day. Scheduled Tasks passes over a job
    // its own setting stops. Reported, not scored, like Product Feeds.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/automatic_mail_wait.php');

    $automatic_mail = pg_automatic_mail_status(time());

    if ($automatic_mail !== null) {
        $output .= $makeIcon(
            'bi-mailbox',
            'fg-warning',
            'Automatic E-mails',
            pg_automatic_mail_status_text($automatic_mail['state'], $automatic_mail['kinds']),
            lang('Not sent'),
            pg_settings_link('mail_sending', 'pgset-mail-campaign')
        );
    }

    // Forms with nothing to choose (includes/fn/reference_choice_status.php)
    //
    // A tile only while a required reference field of a form offers a visitor
    // who is not signed in no record: such a form takes no entry from them.
    // Its rows lead to the forms. Reported, not scored: a shop may take
    // entries from its members alone.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/reference_choice_status.php');

    $form_choices = pg_reference_choice_status();

    if ($form_choices !== null) {
        $output .= $makeIcon(
            'bi-ui-radios',
            'fg-warning',
            'Form Choices',
            'A required field of these forms offers nothing to a visitor who is not signed in, so they cannot send the form, or add a row to it. The field offers the records that a record view shows: open one of the views to everyone, or make the field optional.',
            pg_format_number($form_choices['count'], 0),
            '',
            $form_choices['rows']
        );
    }

    // The return period (includes/fn/return_period.php)
    //
    // A tile only while the number search engines are told has not been saved
    // in E-Commerce, so returns do not go by it. Reported, not scored.
    if (defined('ECOMMERCE') && (ECOMMERCE === true)) {

        if (pg_return_period_unsaved()) {
            $output .= $makeIcon(
                'bi-arrow-return-left',
                'fg-warning',
                'Return Period',
                'The return period search engines are told, and who pays for sending goods back, have not been saved in their new place. So buyers still have 14 days and are told nothing of the cost. Check both in Site Settings › Ecommerce › Store and save: they count from then on.',
                lang('Not saved'),
                pg_settings_link('commerce', 'pgset-store')
            );
        }

        // Withdrawal online (includes/fn/withdrawal_online.php): a tile only
        // for a shop in the EU that sells online and has it off.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/withdrawal_online.php');

        if (pg_withdrawal_online_wanted()) {
            $output .= $makeIcon(
                'bi-file-earmark-x',
                'fg-warning',
                'Withdrawal Online',
                'Your shop is in the EU and sells online. Since 19 June 2026 EU law asks such a shop to let buyers withdraw from an order online. Turn on "Withdrawal online" in Site Settings › Ecommerce and paste its sentence into your terms.',
                lang('Off'),
                pg_settings_link('commerce', 'pgset-withdrawal')
            );
        }
    }

    // Notices that wait a day (includes/fn/campaign_profile_start.php)
    //
    // A grey tile, never a fault: the form offered every action the same
    // delay and purpose, and the site may have meant them. Its rows lead to
    // the profiles; nothing here changes them.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/campaign_profile_start.php');

    $late_notices = pg_campaign_profile_late_status();

    if ($late_notices !== null) {
        $output .= $makeIcon(
            'bi-envelope-exclamation',
            'fg-secondary',
            'Late Notices',
            'These campaign profiles tell customers of their own booking, order, subscription or credit, but they wait a day and reach only opted-in contacts. To tell every customer at once, open the profile, set Send e-mail to 0 and Purpose to Transactional.',
            pg_format_number($late_notices['count'], 0),
            '',
            $late_notices['rows']
        );
    }

    // Gift card products that carry tax (includes/fn/gift_card_product_tax.php)
    //
    // A grey tile, never a fault: a card that buys goods of one known rate may
    // be taxed at its sale. Only in a shop that charges tax and sells cards,
    // and only while there is such a product. Its rows lead to the products;
    // nothing here changes them.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/gift_card_product_tax.php');

    $gift_card_taxed = pg_gift_card_taxed_status();

    if ($gift_card_taxed !== null) {
        $output .= $makeIcon(
            'bi-gift',
            'fg-secondary',
            'Taxed Gift Cards',
            'Tax is taken when the card is spent, so a gift card product that carries tax is taxed at its sale too. Keep the tax only on a card that buys goods of one known rate.',
            lang(array('string' => '{var:1} taxed', 'vars' => pg_format_number($gift_card_taxed['count'], 0))),
            '',
            $gift_card_taxed['rows']
        );
    }

    // Detail widgets without the date filter of their list
    // (includes/fn/detail_date_filter.php)
    //
    // A grey tile, not scored: a detail widget keeps back what its list keeps
    // back, and only the site knows whether it was meant otherwise. Its rows
    // lead to the pages; nothing here changes a widget.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/detail_date_filter.php');

    $detail_dates = pg_detail_date_filter_status();

    if ($detail_dates !== null) {
        $output .= $makeIcon(
            'bi-calendar-check',
            'fg-secondary',
            'Detail Date Filters',
            ($detail_dates['count'] === 1)
                ? 'A detail widget keeps back what its list keeps back. This detail widget has no date filter, but a list of the same form has one: open its page and give it the filter of the list.'
                : 'A detail widget keeps back what its list keeps back. These detail widgets have no date filter, but a list of the same form has one: open their pages and give each the filter of its list.',
            ($detail_dates['count'] === 1) ? lang('1 widget') : lang(array('string' => '{var:1} widgets', 'vars' => pg_format_number($detail_dates['count'], 0))),
            '',
            $detail_dates['rows']
        );
    }

    // System regions that name a page not open to everybody
    // (includes/fn/region_right_status.php)
    //
    // A grey tile, not scored: the region keeps to the named page's folder,
    // and only the site knows whether everybody was to see it. Its rows lead
    // to the named pages; nothing here changes who may see them.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/region_right_status.php');

    $closed_regions = pg_region_right_status();

    if ($closed_regions !== null) {
        $output .= $makeIcon(
            'bi-eye-slash',
            'fg-secondary',
            'Regions of Closed Pages',
            'A System region that shows another page is empty for a visitor who may not open that page. These pages are not open to everyone, so a visitor who is not signed in sees nothing in their regions. A page everyone should see belongs in a public folder.',
            ($closed_regions['count'] === 1) ? lang('1 page') : lang(array('string' => '{var:1} pages', 'vars' => pg_format_number($closed_regions['count'], 0))),
            '',
            $closed_regions['rows']
        );
    }

    // An account under the number the Site keeper works under
    // (PG_SITE_KEEPER_ID), as a database brought in from elsewhere may hold:
    // the keeper cannot be set up beside it. Said only where there is one.
    if (pg_site_keeper_number_taken()) {
        $output .= $makeIcon(
            'bi-house-x',
            'fg-warning',
            'Site Keeper',
            'An account of this site has the number the Site keeper works under, so the Site keeper cannot be set up. Make a new account for that person and delete this one.',
            lang(array('string' => 'Account {var:1}', 'vars' => PG_SITE_KEEPER_ID))
        );
    } elseif (defined('WORKSPACE_ENABLED') && WORKSPACE_ENABLED && pg_schema_has('ws_site_keepers')
        && (db_value("SELECT id FROM ws_site_keepers WHERE living = 1 AND allowed_at > 0") > 0)) {

        // A keeper that works and whose mails reach nobody. The Workspace is
        // loaded only on a site that has one.
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_report.php');

        if (ws_keeper_report_problem(ws_site_keeper()) !== '') {
            $output .= $makeIcon(
                'bi-envelope-x',
                'fg-warning',
                'Site Keeper',
                'The Site keeper has no report address, so nobody gets its mails.',
                lang('No address'),
                'settings_workspace_assistants.php'
            );
        }
    }

    // Assistants' keys that reach more than the request they work on
    // (includes/fn/key_reach_status.php)
    //
    // A grey tile, not scored: the site chose these keys, and each is changed
    // with one press where the tile leads.
    if (defined('WORKSPACE_ENABLED') && WORKSPACE_ENABLED) {

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/key_reach_status.php');

        $key_reach = pg_key_reach_status();

        if ($key_reach !== null) {
            $output .= $makeIcon(
                'bi-key',
                'fg-secondary',
                'Assistants\' Keys',
                'These keys reach everything their permissions allow, also outside a request, as before the update. Each can be set to work for its requests alone, with one press in Site Settings. A script that uses such a key then needs an application of its own.',
                ($key_reach['count'] === 1) ? lang('1 key') : lang(array('string' => '{var:1} keys', 'vars' => pg_format_number($key_reach['count'], 0))),
                'settings_workspace_assistants.php',
                $key_reach['rows']
            );
        }
    }

    // Workspace memory records that hold what memory does not keep
    // (includes/fn/memory_secret_status.php)
    //
    // Reported, not scored, and only numbers: neither a record's title nor
    // whose it is. Nothing here changes a record.
    if (defined('WORKSPACE_ENABLED') && WORKSPACE_ENABLED) {

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/memory_secret_status.php');

        $memory_secrets = pg_memory_secret_status();

        if ($memory_secrets !== null) {
            $output .= $makeIcon(
                'bi-journal-x',
                'fg-warning',
                'Workspace Memory',
                'These memory records hold something that looks like a password, a key, a card number, or in a shared memory an e-mail address or a phone number. They stay readable, and the next change of their words is saved only without it. Take it out, and change a password that stood there.',
                $memory_secrets['more']
                    ? lang(array('string' => 'At least {var:1}', 'vars' => pg_format_number($memory_secrets['count'], 0)))
                    : lang(array('string' => '{var:1} records', 'vars' => pg_format_number($memory_secrets['count'], 0))),
                '',
                $memory_secrets['rows']
            );
        }
    }

    // The fallback carrier, when the site names one.
    //
    // ECOMMERCE_DEFAULT_TRACKING_PROVIDER is what a shop sets when its shipping
    // method codes say nothing about the courier: every parcel without one is
    // then linked to that carrier. It is a config define with no settings
    // screen, its accepted values are the keys of pg_shipping_carriers(), and a
    // value outside that list does nothing at all - the customer simply sees a
    // number with no link, which looks like a shop that has not entered the
    // tracking number rather than a typo in a file.
    //
    // Reported and not scored, like Database Size: a site that names no
    // carrier gets no tile, because there is nothing to be right or wrong
    // about, and a site that names a real one is not healthier for it.
    if (defined('ECOMMERCE_DEFAULT_TRACKING_PROVIDER')
        && (trim((string) ECOMMERCE_DEFAULT_TRACKING_PROVIDER) !== '')
        && function_exists('pg_shipping_carriers')) {

        $default_carrier = trim((string) ECOMMERCE_DEFAULT_TRACKING_PROVIDER);

        // Read the way the order screens read it, capitals and all, so the
        // tile never contradicts the links customers are given.
        $default_carrier_key = function_exists('pg_shipping_default_carrier') ? pg_shipping_default_carrier() : $default_carrier;

        $known_carriers = pg_shipping_carriers();

        if (isset($known_carriers[$default_carrier_key])) {

            $output .= $makeIcon(
                'bi-truck',
                'fg-success',
                'Default Shipping Carrier',
                'Parcels whose shipping method does not name a courier are linked to this one.',
                $known_carriers[$default_carrier_key]['name']
            );

        } else {

            $output .= $makeIcon(
                'bi-truck',
                'fg-warning',
                'Default Shipping Carrier',
                lang(array(
                    'string' => 'ECOMMERCE_DEFAULT_TRACKING_PROVIDER is set to {var:1}, which is not a carrier this software knows, so no parcel is linked through it. Accepted values: {var:2}.',
                    'vars'   => array($default_carrier, implode(', ', array_keys($known_carriers))),
                )),
                $default_carrier
            );

        }

    }

    // Database size was a check here. It is not one: it was reported and never
    // scored, so it sat among the status chips as the one entry that could not
    // be right or wrong -- and it was alone, while the two figures it belongs
    // with (the backup folder and the file library) were nowhere. All three now
    // travel together as storage, on the maintenance side of the card, out of a
    // list whose whole job is to say what passed and what did not.

    // From points off a hundred to a share of what ran.
    //
    // Everything above subtracted weights from 100, and the weights total
    // nearly 200, so five ordinary faults put a site at zero with eleven
    // checks still green. What those branches actually produced is a penalty
    // in weight units; dividing it by the weight of the checks that ran turns
    // it into the fraction of the installation that is in trouble.
    //
    // The denominator is what RAN, not the whole table: a site behind nginx,
    // or one with no CAPTCHA constant, must not be marked down for a check
    // nobody could have passed -- nor credited for passing it.
    //
    // Zero therefore means every scored check is failing. In practice it is
    // out of reach: the database check repairs what it finds and goes green on
    // the next pass by itself.
    $penalty = 100 - $score;

    if ($penalty < 0) {
        $penalty = 0;
    }

    $score = pg_system_status_score($penalty, $possible);

    $result = array(
        'ts' => time(),
        'v' => 6,
        'score' => (int) round($score),
        'checks' => $checks,
        // Cached on its own six-hour clock inside pg_storage_usage(); carried
        // here so the widget makes one call rather than two.
        'storage' => pg_storage_usage(),
        // What the web server rules row was built from. Compared on the way
        // back in; see the cache read at the top of this function.
        'server_rules' => pg_server_rules_signature(),
        // When a tile turns by the clock alone; 0 for never. See
        // pg_system_status_cache_fresh().
        'stale_at' => $stale_at,
    );

    // A scheduled run (the Maintenance scan of the general job) reads without
    // a visitor's request: whether the panel is reached through a CDN is not
    // known there. It uses its answer and leaves the shared cache to a page.
    if (function_exists('pg_cron_is_background_run') && pg_cron_is_background_run()) {
        return $result;
    }

    // Write cache
    $cache_dir = PG_FUNCTIONS_DIR . '/data/temp';
    if (!is_dir($cache_dir)) {
        mkdir($cache_dir, 0755, true);
    }
    file_put_contents($cache_dir . '/system_status_cache.json', json_encode($result));

    return $result;
}


/**
 * What a chip's colour costs, as a share of its check's weight: red the
 * whole weight, amber half or the finer share given (0.3, "barely worth
 * mentioning"), grey and green nothing. Every charge of the System Status
 * figure is read through this, so a chip never costs what its colour does
 * not show. Pure.
 *
 * @param string     $color the chip's colour class (fg-danger, fg-warning,
 *                          fg-secondary, fg-success)
 * @param float|null $fine  amber's share when it is not half
 * @return float
 */
function pg_system_status_cost_share($color, $fine = null)
{
    if ($color === 'fg-danger') {
        return 1.0;
    }

    if ($color === 'fg-warning') {
        return ($fine === null) ? 0.5 : (float) $fine;
    }

    return 0.0;
}

/**
 * The Last Backup chip's colour, message and cost share. A missing backup is
 * red, one more than a month old amber, a fresh one green
 * (pg_backup_age_state()). A switched-off schedule is not a stale backup: a
 * missing or old one then reads grey and costs nothing. A failed remote copy
 * turns a green chip amber, or adds its half to an amber one; a grey one
 * stays grey. Pure.
 *
 * @param string $age_state     pg_backup_age_state(): fail, warn or pass
 * @param bool   $auto_off      SOFTWARE_AUTO_BACKUP is off
 * @param bool   $remote_failed the last remote copy failed
 * @return array color, message (untranslated), remote_note (the remote
 *               copy's sentence is added to the message), share (of the
 *               check's weight)
 */
function pg_system_status_backup_reading($age_state, $auto_off, $remote_failed)
{
    if ($age_state === 'fail') {
        $color = 'fg-danger';
        $backup_message = 'No backup has ever been taken of this site.';
    } elseif ($age_state === 'warn') {
        $color = 'fg-warning';
        $backup_message = 'The most recent backup is more than a month old.';
    } else {
        $color = 'fg-success';
        $backup_message = 'A recent backup exists.';
    }

    if ($auto_off && ($age_state !== 'pass')) {
        $color = 'fg-secondary';
        $backup_message = 'Automatic backup is turned off.';
    }

    $share = pg_system_status_cost_share($color);
    $remote_note = false;

    if ($remote_failed) {
        if ($color === 'fg-success') {
            $color = 'fg-warning';
            $backup_message = 'The last remote backup copy failed.';
            $share = pg_system_status_cost_share($color);
        } elseif ($color === 'fg-warning') {
            $remote_note = true;
            $share += pg_system_status_cost_share($color);
        }
    }

    return array('color' => $color, 'message' => $backup_message, 'remote_note' => $remote_note, 'share' => $share);
}

/**
 * The System Status figure: the share of the weight that ran which is not
 * in trouble, from 0 to 100. Nothing ran reads full. Pure.
 *
 * @param int|float $penalty the weight of what failed
 * @param int|float $possible the weight of the checks that ran
 * @return float
 */
function pg_system_status_score($penalty, $possible)
{
    $penalty = max(0, $penalty);

    $score = ($possible > 0)
        ? (100 - ((100 * $penalty) / $possible))
        : 100;

    return max(0, min(100, $score));
}

/**
 * How long a job has gone without finishing, as "7 days" or "3 hours": the
 * largest whole unit, translated. Pure but for lang().
 *
 * @param int $last its last recorded finish
 * @param int $now
 * @return string
 */
function pg_cron_stopped_for($last, $now)
{
    $age = max(0, (int) $now - (int) $last);

    if ($age >= 172800) {
        return lang(array('string' => '{var:1} days', 'vars' => pg_format_number(floor($age / 86400), 0)));
    }

    if ($age >= 7200) {
        return lang(array('string' => '{var:1} hours', 'vars' => pg_format_number(floor($age / 3600), 0)));
    }

    return lang(array('string' => '{var:1} minutes', 'vars' => pg_format_number(max(1, floor($age / 60)), 0)));
}

/**
 * Function: pg_changelog_sections
 * ------------------------------------------
 * Reads changelog.txt and returns it as versions, newest first, each with its
 * entries: array('version' => '2026.4.4', 'entries' => array(array('tags' =>
 * array('NEW','SCHEME'), 'text' => '…'), …)).
 *
 * The install screen parses the same file for its "what is new" panel, but that
 * copy has to keep working with the software folder gone -- install/index.php
 * includes nothing from here on purpose -- so the two parsers stay separate.
 * This one is the better of the two: it keeps every tag of a double-tagged
 * entry ([YENİ] [ŞEMA]) instead of only the last, and it keeps an untagged
 * paragraph (NOT …) as an entry of its own rather than gluing it onto whatever
 * came before it.
 *
 * The banner and the tag legend at the top of the file are skipped: they sit
 * before the first version heading, and the badges say the same thing.
 *
 * A version heading is the version number alone on its line with a rule of
 * equal signs directly above it (the current layout) or directly below it
 * (the layout of older files). Several versions released together share one
 * heading ("2026.2 / 2026.2.1"); the heading is kept as it is written.
 *
 * @return array
 */
function pg_changelog_sections($file_path = '')
{
    if ($file_path == '') {
        $file_path = PG_FUNCTIONS_DIR . '/changelog.txt';
    }
    if (!is_file($file_path)) {
        return array();
    }
    $contents = @file_get_contents($file_path);
    if ($contents === false || $contents === '') {
        return array();
    }
    $contents = str_replace("\r\n", "\n", $contents);

    // Same heading shape install/index.php looks for, so a file that reads
    // correctly there reads correctly here.
    if (!preg_match_all(pg_changelog_heading_pattern(),
            $contents, $matches, PREG_OFFSET_CAPTURE)) {
        return array();
    }

    $sections = array();

    foreach ($matches[0] as $index => $heading) {

        $section_start = $heading[1] + strlen($heading[0]);
        $section_end = isset($matches[0][$index + 1])
            ? $matches[0][$index + 1][1]
            : strlen($contents);

        $section_text = substr($contents, $section_start, $section_end - $section_start);
        $entries = array();
        $current = null;
        $group = '';

        // A version with many entries is written under topic headings: a line
        // of capitals at the margin over a rule of hyphens. They are read here
        // rather than skipped, so the screen can show the same grouping the
        // file has -- and so the heading never lands inside the text of the
        // entry above it, which is what happened while this parser knew only
        // about tags.
        $section_lines = explode("\n", $section_text);

        foreach ($section_lines as $line_index => $line) {

            $next_line = isset($section_lines[$line_index + 1]) ? $section_lines[$line_index + 1] : '';

            if ((preg_match('/^[ \t]{0,4}([A-ZÇĞİÖŞÜ0-9][A-ZÇĞİÖŞÜ0-9 ,:\/&()-]*[A-ZÇĞİÖŞÜ0-9)])[ \t]*$/u', $line, $found))
                && (preg_match('/^[ \t]{0,4}-{5,}[ \t]*$/', $next_line))) {
                if ($current !== null) {
                    $entries[] = $current;
                    $current = null;
                }
                $group = trim($found[1]);
                continue;
            }

            // The rule under a topic heading, the rule that opens the next
            // version and any other divider line. It also ends the entry above
            // it, so the closing rule and the note under it at the end of the
            // file never become part of the oldest entry.
            if (preg_match('/^[ \t]{0,4}(?:-{5,}|={5,})[ \t]*$/', $line)) {
                if ($current !== null) {
                    $entries[] = $current;
                    $current = null;
                }
                continue;
            }

            // An entry opens at the left margin, either with its tags in
            // brackets or with a bare word such as NOT. Everything indented
            // deeper belongs to the entry above it.
            if (preg_match('/^[ \t]{0,4}((?:\[[^\]\n]+\][ \t]*)+)(.*)$/', $line, $found)) {
                if ($current !== null) {
                    $entries[] = $current;
                }
                preg_match_all('/\[([^\]\n]+)\]/', $found[1], $tag_matches);
                $current = array(
                    'tags' => array_map('trim', $tag_matches[1]),
                    'text' => trim($found[2]),
                    'group' => $group);
                continue;
            }

            if (preg_match('/^[ \t]{0,4}([A-ZÇĞİÖŞÜ]{2,10})[ \t]{2,}(.*)$/u', $line, $found)) {
                if ($current !== null) {
                    $entries[] = $current;
                }
                $current = array(
                    'tags' => array(trim($found[1])),
                    'text' => trim($found[2]),
                    'group' => $group);
                continue;
            }

            if ($current !== null && trim($line) != '') {
                $current['text'] .= ' ' . trim($line);
            }
        }

        if ($current !== null) {
            $entries[] = $current;
        }

        $entries = array_values(array_filter($entries, function ($entry) {
            return trim($entry['text']) != '';
        }));

        if (count($entries) == 0) {
            continue;
        }

        $sections[] = array(
            'version' => preg_replace('/[ \t]*\/[ \t]*/', ' / ', $matches[1][$index][0]),
            'entries' => $entries);
    }

    return $sections;
}

/**
 * Function: pg_changelog_heading_pattern
 * ------------------------------------------
 * The pattern of a version heading in changelog.txt: one version number, or
 * several separated by slashes, alone on its line, with a rule of at least five
 * equal signs directly above it or directly below it. The branch reset keeps
 * the version in group 1 for both shapes.
 *
 * @return string
 */
function pg_changelog_heading_pattern()
{
    $version = '[0-9][0-9.]*(?:[ \t]*\/[ \t]*[0-9][0-9.]*)*';

    return '/^(?|[ \t]*={5,}[ \t]*\n[ \t]*(' . $version . ')[ \t]*'
        . '|[ \t]*(' . $version . ')[ \t]*\n[ \t]*={5,}[ \t]*)$/m';
}

/**
 * Function: pg_changelog_preamble
 * ------------------------------------------
 * Everything above the first version heading of changelog.txt: the wordmark
 * drawn in ASCII, the title and the two sentences under it, and the legend
 * that says what each tag means.
 *
 * Returned split in two, because the two halves want different treatment. The
 * banner is a drawing -- it only survives in a monospace block that is not
 * allowed to wrap. The legend is data: five tags with a description each, and
 * drawing it with the same badges the entries carry turns it into a real key
 * for the list below instead of a paragraph describing one.
 *
 * @return array array('banner' => string, 'legend' => array(array('tag','text')))
 */
function pg_changelog_preamble($file_path = '')
{
    if ($file_path == '') {
        $file_path = PG_FUNCTIONS_DIR . '/changelog.txt';
    }
    if (!is_file($file_path)) {
        return array('banner' => '', 'legend' => array());
    }
    $contents = @file_get_contents($file_path);
    if ($contents === false || $contents === '') {
        return array('banner' => '', 'legend' => array());
    }
    $contents = str_replace("\r\n", "\n", $contents);

    // Stop at the first version heading; the sections belong to
    // pg_changelog_sections().
    if (preg_match(pg_changelog_heading_pattern(),
            $contents, $found, PREG_OFFSET_CAPTURE)) {
        $contents = substr($contents, 0, $found[0][1]);
    }

    $banner_lines = array();
    $legend = array();

    foreach (explode("\n", $contents) as $line) {

        // A legend row is a tag and its description on one line, nothing else.
        if (preg_match('/^[ \t]*\[([^\]\n]+)\][ \t]+(\S.*?)[ \t]*$/', $line, $found)) {
            $legend[] = array('tag' => trim($found[1]), 'text' => trim($found[2]));
            continue;
        }

        $banner_lines[] = rtrim($line);
    }

    // Leading and trailing blank lines are file spacing, not part of the
    // drawing, and inside a <pre> they read as a gap nobody asked for.
    while (count($banner_lines) > 0 && trim($banner_lines[0]) == '') {
        array_shift($banner_lines);
    }
    while (count($banner_lines) > 0 && trim($banner_lines[count($banner_lines) - 1]) == '') {
        array_pop($banner_lines);
    }

    return array('banner' => implode("\n", $banner_lines), 'legend' => $legend);
}

/**
 * Function: pg_changelog_tag_class
 * ------------------------------------------
 * The badge colour for a changelog tag. Matches install/index.php so the same
 * entry is the same colour on both screens; both languages of every tag are
 * listed because the file is written in whichever one the site uses.
 *
 * @param string $tag
 * @return string
 */
function pg_changelog_tag_class($tag)
{
    $tag = mb_strtoupper($tag, 'UTF-8');

    if ($tag == 'GÜVENLIK' || $tag == 'GÜVENLİK' || $tag == 'SECURITY') {
        return 'theme-danger';
    }
    if ($tag == 'ŞEMA' || $tag == 'SEMA' || $tag == 'SCHEMA' || $tag == 'SCHEME') {
        return 'theme-warning';
    }
    if ($tag == 'DÜZELTME' || $tag == 'FIX') {
        return 'theme-primary';
    }
    if ($tag == 'HIZ' || $tag == 'SPEED' || $tag == 'PERFORMANCE') {
        return 'theme-info';
    }
    if ($tag == 'NOT' || $tag == 'NOTE') {
        return 'theme-secondary';
    }

    return 'theme-success';
}

/**
 * Check the database tables and repair a broken MyISAM-family one.
 *
 * The routine sweep (no arguments) runs CHECK TABLE FAST QUICK on the MyISAM
 * family and is cached for an hour; $deep runs the full CHECK TABLE on every
 * table; a list in $only runs the full check on those tables alone and
 * updates their states in the cached report.
 *
 * @param bool       $deep
 * @param array|null $only table names
 * @return array table => list of 'healthy' | 'error' | 'repaired' | 'check_failed'
 */

function check_and_repair_database_tables($deep = false, $only = null)
{
    // Cached for an hour. The routine sweep is cheap now, but it is still a
    // query per table and the dashboard asks for it on every load.
    $cache_file = PG_FUNCTIONS_DIR . '/data/temp/db_health_cache.json';

    // A list of tables narrows the sweep to them (the Maintenance scan's
    // Database Health fix): CHECK TABLE on a MyISAM or Aria table holds every
    // write to it for the whole read, so a healthy table is left alone. Their
    // states replace theirs in the cached report; the rest is kept.
    if (is_array($only)) {
        $only = array_values(array_map('strval', $only));
        $deep = true;
    }

    if (!$deep && file_exists($cache_file)) {
        $cache = json_decode(file_get_contents($cache_file), true);
        if (is_array($cache) && isset($cache['last_check']) && (time() - (int) $cache['last_check']) < 3600) {
            return $cache['report'] ?? [];
        }
    }

    $cache_dir = dirname($cache_file);

    if (!is_dir($cache_dir)) {
        mkdir($cache_dir, 0755, true);
    }

    // One sweep at a time.
    //
    // CHECK TABLE holds the table for its duration, so two sweeps started
    // together do not take twice as long -- they take an order of magnitude
    // longer, each waiting on the other's locks. Two dashboards opened at the
    // same moment were enough to trigger it. A request that cannot take the
    // lock answers with what the last sweep found instead of queueing.
    $lock_handle = @fopen($cache_dir . '/db_health.lock', 'c');

    if ($lock_handle !== false && !flock($lock_handle, LOCK_EX | LOCK_NB)) {

        fclose($lock_handle);

        $cache = file_exists($cache_file) ? json_decode(file_get_contents($cache_file), true) : null;

        return (is_array($cache) && isset($cache['report']) && is_array($cache['report']))
            ? $cache['report']
            : array();
    }

    // Stamp before the sweep, not after.
    //
    // The cache used to be written on the last line only, so a sweep that ran
    // into max_execution_time wrote nothing -- and the next request started the
    // same sweep from the top and died in the same place. A database large
    // enough to exceed the limit could therefore never produce a cached result
    // and every single dashboard load paid the full cost. Stamping first turns
    // that into one slow load an hour at worst.
    $previous = array();

    if (file_exists($cache_file)) {
        $cached = json_decode(file_get_contents($cache_file), true);
        if (is_array($cached) && isset($cached['report']) && is_array($cached['report'])) {
            $previous = $cached['report'];
        }
    }

    file_put_contents($cache_file, json_encode(array('last_check' => time(), 'report' => $previous)));

    // The list comes from the schema rather than from a copy of it kept here.
    // A hand-written list goes stale in both directions: a table added by an
    // upgrade is never checked, and one that has been dropped answers every
    // sweep with 'check_failed'.
    //
    // ENGINE arrives with it and decides how each table is checked. A NULL
    // engine is itself an answer -- the server could not read the table's
    // definition -- and it is the one corruption case that costs nothing to
    // find. information_schema is read here for the same reason and with the
    // same caveat as the database size check above.
    $catalog = db(
        "SELECT TABLE_NAME AS table_name, ENGINE AS table_engine
         FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'
         ORDER BY TABLE_NAME"
    );

    $tables = array();

    if (is_array($catalog)) {

        // db() collapses a single row into one associative array.
        if (isset($catalog['table_name'])) {
            $catalog = array($catalog);
        }

        foreach ($catalog as $catalog_row) {

            if (!is_array($catalog_row) || !isset($catalog_row['table_name'])) {
                continue;
            }

            $tables[(string) $catalog_row['table_name']] =
                (isset($catalog_row['table_engine']) && $catalog_row['table_engine'] !== null)
                    ? strtoupper((string) $catalog_row['table_engine'])
                    : '';
        }
    }

    if (is_array($only)) {
        $tables = array_intersect_key($tables, array_flip($only));
    }

    // Engines whose CHECK TABLE understands the cheap flags and whose REPAIR
    // TABLE actually repairs. Everything else is left to the deep sweep:
    // InnoDB ignores the flags and reads every row and every index, which on a
    // busy site's waf_log or perf_log is minutes on its own, and REPAIR TABLE
    // cannot fix an InnoDB table in any case. A broken tablespace still shows
    // up above, as a table whose engine came back NULL.
    $repairable_engines = array('MYISAM', 'ARIA', 'MRG_MYISAM', 'ISAM');

    $report = [];

    foreach ($tables as $table => $engine) {

        if ($engine === '') {

            log_activity(lang([
                'string' => 'Database table issue detected: {var:1} ({var:2})',
                'vars' => [$table, 'engine unavailable']
            ]), $_SESSION['sessionusername'] ?? 'SYSTEM');

            $report[$table][] = "error";
            continue;
        }

        $supports_repair = in_array($engine, $repairable_engines, true);

        if (!$deep && !$supports_repair) {
            continue;
        }

        // FAST skips a table the server closed cleanly; QUICK checks the index
        // without reading the data file behind it. Together they turn a
        // multi-gigabyte MyISAM table from a full read into little more than a
        // header check, and they still catch the crash-and-corrupt case that
        // REPAIR TABLE exists for. The full MEDIUM scan is what $deep asks for.
        $check = db("CHECK TABLE `$table`" . ($deep ? '' : ' FAST QUICK'));

        if ($check && is_array($check)) {

            // A check that has only one thing to say comes back as a single
            // associative row rather than as a list of them.
            $check_rows = isset($check['Msg_text']) ? array($check) : $check;

            // CHECK TABLE answers a broken table with several rows (the
            // error, then "Corrupt"): each is logged, and the table is
            // repaired once and gets one state.
            $broken = false;

            foreach ($check_rows as $row) {

                $status = (is_array($row) && isset($row['Msg_text'])) ? $row['Msg_text'] : '';

                if (stripos($status, 'error') !== false || stripos($status, 'corrupt') !== false) {
                    log_activity(lang([
                        'string' => 'Database table issue detected: {var:1} ({var:2})',
                        'vars' => [$table, $status]
                    ]), $_SESSION['sessionusername'] ?? 'SYSTEM');

                    $broken = true;
                }
            }

            if (!$broken) {
                $report[$table][] = "healthy";
                continue;
            }

            // Repair, where the engine has one.
            $fixed = false;

            if ($supports_repair) {

                $repair = db("REPAIR TABLE `$table`");

                if ($repair && is_array($repair)) {

                    $repair_rows = isset($repair['Msg_text']) ? array($repair) : $repair;

                    foreach ($repair_rows as $r) {
                        $repair_status = (is_array($r) && isset($r['Msg_text'])) ? $r['Msg_text'] : '';
                        if (stripos($repair_status, 'OK') !== false) {
                            $fixed = true;
                        }
                        log_activity(lang([
                            'string' => 'Repair attempted on table {var:1}: {var:2}',
                            'vars' => [$table, $repair_status]
                        ]), $_SESSION['sessionusername'] ?? 'SYSTEM');
                    }
                }
            }

            $report[$table][] = $fixed ? "repaired" : "error";
        } else {
            $report[$table][] = "check_failed";
        }
    }

    // Cache the result so subsequent loads within the hour skip the sweep.
    // A narrowed sweep updates its tables in the last full report.
    if (is_array($only)) {
        $merged = $previous;

        foreach ($only as $table) {
            unset($merged[$table]);
        }

        // Assigned one by one: array_merge() would renumber a table whose
        // name is all digits.
        foreach ($report as $table => $states) {
            $merged[$table] = $states;
        }

        file_put_contents($cache_file, json_encode(['last_check' => time(), 'report' => $merged]));
    } else {
        file_put_contents($cache_file, json_encode(['last_check' => time(), 'report' => $report]));
    }

    if ($lock_handle !== false) {
        flock($lock_handle, LOCK_UN);
        fclose($lock_handle);
    }

    return $report;
}

/**
 * Release notes, the dialog and the button that opens it, drawn on the
 * System Status header of both dashboards.
 *
 * Read here and embedded in the dialog rather than linked, so the browser
 * never requests changelog.txt over the network. The file sits in the
 * software directory, which is served directly, and a public release list
 * tells anyone which version a site runs and which security fixes it is
 * missing.
 *
 * Drawn the way the install screen draws it -- a coloured tag beside each
 * entry, grouped under its version -- rather than as the raw file in a
 * <pre>. Same file, same parse; the monospace dump kept the banner and the
 * column alignment of a text editor, which is exactly what a reader does
 * not need here. Newest version is open, the rest are folded away.
 *
 * @return array button, dialog (HTML; both empty without a changelog) and
 *               sections (pg_changelog_sections(), which the brief reads too)
 */
function pg_changelog_dialog()
{
    $output_changelog_button = '';
$output_changelog_modal = '';

$changelog_sections = pg_changelog_sections();

if (count($changelog_sections) > 0) {

        // The head of the file: the wordmark, the title and the tag key. The
        // drawing needs a monospace block that does not wrap; the key is drawn with
        // the same badges the entries below carry, so it reads as a key rather than
        // as a paragraph about one.
        $changelog_preamble = pg_changelog_preamble();
        $output_changelog_head = '';

        if ($changelog_preamble['banner'] != '') {
            $output_changelog_head .= '
        <pre class="mb-3 fg-secondary" style="white-space:pre; overflow-x:auto; font-size:.72rem; line-height:1.35; font-family:ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;">' . h($changelog_preamble['banner']) . '</pre>';
        }

        if (count($changelog_preamble['legend']) > 0) {

            $output_changelog_legend = '';

            foreach ($changelog_preamble['legend'] as $changelog_legend_row) {
                $output_changelog_legend .= '
            <span class="d-inline-flex align-items-center gap-1 me-5">
                <span class="badge ' . pg_changelog_tag_class($changelog_legend_row['tag']) . '">' . h($changelog_legend_row['tag']) . '</span>
                <span class="small fg-secondary">' . h($changelog_legend_row['text']) . '</span>
            </span>';
            }

            $output_changelog_head .= '
        <div class="d-flex flex-wrap row-gap-1 pb-5 mb-5 border-bottom">' . $output_changelog_legend . '</div>';
        }

        $output_changelog_versions = '';

        foreach ($changelog_sections as $changelog_index => $changelog_section) {

            $output_changelog_entries = '';
            $changelog_group = '';

            foreach ($changelog_section['entries'] as $changelog_entry) {

                // A release big enough to be written under topic headings keeps
                // them here. Sixty entries in one undifferentiated column is a
                // list nobody finishes; the heading is what lets a reader skip
                // the four areas they do not use and stop at the one they do.
                $changelog_entry_group = isset($changelog_entry['group']) ? $changelog_entry['group'] : '';

                if ($changelog_entry_group != $changelog_group) {

                    $changelog_group = $changelog_entry_group;

                    if ($changelog_group != '') {
                        $output_changelog_entries .= '
            <div class="small fw-bold text-uppercase fg-secondary pt-5 pb-1">' . h($changelog_group) . '</div>';
                    }
                }

                $output_changelog_tags = '';

                foreach ($changelog_entry['tags'] as $changelog_tag) {
                    $output_changelog_tags .=
                        '<span class="badge ' . pg_changelog_tag_class($changelog_tag) . '">'
                        . h($changelog_tag) . '</span>';
                }

                $output_changelog_entries .= '
            <div class="d-flex gap-3 py-3 border-bottom border-1">
                <div class="d-flex flex-column gap-1 flex-shrink-0" style="width:6.5rem">' . $output_changelog_tags . '</div>
                <div class="small">' . h($changelog_entry['text']) . '</div>
            </div>';
            }

            // Only the newest section is open. A reader who came for "what changed"
            // wants this version; the older ones are history and would bury it.
            $changelog_open = ($changelog_index == 0);
            $changelog_id = 'changelog_v' . preg_replace('/[^0-9]/', '_', $changelog_section['version']);

            $output_changelog_versions .= '
        <div class="mb-3">
            <button class="btn btn-link p-0 text-decoration-none fw-bold' . ($changelog_open ? '' : ' collapsed') . '"
                    type="button" data-bs-toggle="collapse" data-bs-target="#' . $changelog_id . '"
                    aria-expanded="' . ($changelog_open ? 'true' : 'false') . '" aria-controls="' . $changelog_id . '">
                <i class="bi bi-chevron-down me-1"></i>' . h($changelog_section['version']) . '
            </button>
            <div class="collapse' . ($changelog_open ? ' show' : '') . '" id="' . $changelog_id . '">
                ' . $output_changelog_entries . '
            </div>
        </div>';
        }

        // The trigger rides the System Status header; the dialog cannot follow it
        // there, because a widget card clips and scrolls its own content. It is
        // printed once with the page body instead.
        $output_changelog_button = '<button title="' . lang('Release Notes') . '" aria-label="' . lang('Release Notes') . '" class="pg-widget-action no-popover" type="button" data-bs-toggle="dialog" data-bs-target="#changelog_modal"><span class="bi bi-card-list"></span></button>';

        $output_changelog_modal = '
    <dialog class="dialog dialog-lg pg-dialog-centered" id="changelog_modal" aria-labelledby="changelog_modal_label">
                <div class="dialog-header">
                    <h5 class="dialog-title" id="changelog_modal_label">
                        <span class="bi bi-card-list me-3"></span>' . lang('Release Notes') . '
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="dialog" aria-label="' . lang('Close') . '"></button>
                </div>
                <div class="dialog-body text-start">
                    ' . $output_changelog_head . $output_changelog_versions . '
                </div>
                <div class="dialog-footer">
                    <button type="button" class="btn btn-sm btn-solid theme-secondary" data-bs-dismiss="dialog">' . lang('Close') . '</button>
                </div>
    </dialog>';
    }

    return array('button' => $output_changelog_button, 'dialog' => $output_changelog_modal, 'sections' => $changelog_sections);
}

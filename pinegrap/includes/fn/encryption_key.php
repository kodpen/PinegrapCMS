<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A module of functions.php: what a reset of ENCRYPTION_KEY carries over.
//
// Reset Encryption Key (Settings > Accounts and sign-in) seals again, in the
// same save, every value pg_reseal_registry() lists. The card counts the
// sealed values per area and splits them into those the registry carries over
// and those it does not; HMACs keyed with the key (signed-in devices, API
// application and OAuth client secrets) cannot be carried over at all. The save
// asks for a confirmation only when the second list is not empty.
//
// A site without a key gets its first one here too, as a reset from the empty
// key: by itself at the end of an update (pg_encryption_key_first_update()),
// or from the same card where the second list is not empty.
//
// A mark that opens an account, a person's data or a file is made and accepted
// only with a key of the site's own: pg_encryption_key_own() answers it.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// A value from the shipped configuration file does not count as a site's own key.
if (!defined('PG_ENCRYPTION_KEY_SHIPPED')) {
    define('PG_ENCRYPTION_KEY_SHIPPED', '186ef76e9d6a723ecb570d4d9c287487d001e5d35f7ed4a313350a407950318e');
}

/**
 * Whether a key is one of the site's own: set, and not a value from the
 * shipped configuration file.
 *
 * Pure.
 *
 * @param mixed  $key
 * @param string $shipped sha256 of the shipped value
 * @return bool
 */
function pg_encryption_key_is_own($key, $shipped = PG_ENCRYPTION_KEY_SHIPPED)
{
    return is_string($key) && (trim($key) !== '') && !hash_equals((string) $shipped, hash('sha256', trim($key)));
}

/**
 * The site's own key, '' where it has none: what every signed mark that opens
 * an account, a person's data or a file is made and checked with. Values that
 * are sealed, and marks that open nothing, go on with ENCRYPTION_KEY itself.
 *
 * @return string
 */
function pg_encryption_key_own()
{
    return (defined('ENCRYPTION_KEY') && pg_encryption_key_is_own((string) ENCRYPTION_KEY)) ? (string) ENCRYPTION_KEY : '';
}

/**
 * How many product feed formats keep a sealed token in config.product_feeds.
 *
 * @param string $json The stored column.
 * @return int
 */
function pg_encryption_key_reset_feed_tokens($json)
{
    $stored = json_decode((string) $json, true);

    if (!is_array($stored) || !isset($stored['formats']) || !is_array($stored['formats'])) {
        return 0;
    }

    $count = 0;

    foreach ($stored['formats'] as $entry) {
        if (is_array($entry) && isset($entry['token_secret']) && is_string($entry['token_secret']) && (trim($entry['token_secret']) !== '')) {
            $count++;
        }
    }

    return $count;
}

/**
 * The sealed values per area, from the raw counts the database gave.
 *
 * Pure: $source holds the row counts (connect_accounts, connect_apps,
 * marketplace_accounts, edoc_providers, mfa_keys, personal_calendars,
 * api_apps, oauth_clients, ebay_apps, devices, storefront) and the config row's
 * sealed columns (config). Areas with nothing sealed are left out; the
 * order is the order the card lists them in.
 *
 * @param array $source
 * @return array area => count, every count above zero
 */
function pg_encryption_key_reset_counts(array $source)
{
    $config = (isset($source['config']) && is_array($source['config'])) ? $source['config'] : array();

    $filled = function ($column) use ($config) {
        return (isset($config[$column]) && is_scalar($config[$column]) && (trim((string) $config[$column]) !== '')) ? 1 : 0;
    };

    $rows = function ($key) use ($source) {
        return (isset($source[$key]) && is_numeric($source[$key])) ? max(0, (int) $source[$key]) : 0;
    };

    $counts = array(
        'connect'       => $rows('connect_accounts') + $rows('connect_apps'),
        'marketplace'   => $rows('marketplace_accounts'),
        'edoc'          => $rows('edoc_providers'),
        'parasut'       => $filled('parasut_credentials_enc'),
        'backup'        => $filled('backup_remote_settings'),
        'product_feeds' => pg_encryption_key_reset_feed_tokens(isset($config['product_feeds']) && is_string($config['product_feeds']) ? $config['product_feeds'] : ''),
        'google'        => $filled('oauth_google_client_secret'),
        'mfa'           => $rows('mfa_keys'),
        'personal_calendars' => $rows('personal_calendars'),
        'api_apps'      => $rows('api_apps'),
        'oauth_clients' => $rows('oauth_clients'),
        'ebay_deletion' => min(1, $rows('ebay_apps')),
        'devices'       => $rows('devices'),
        'storefront'    => $rows('storefront'),
    );

    return array_filter($counts, function ($count) {
        return $count > 0;
    });
}

/**
 * The card's label of each area.
 *
 * @return array area => translated label
 */
function pg_encryption_key_reset_labels()
{
    return array(
        'connect'       => lang('Connected accounts and applications'),
        'marketplace'   => lang('Marketplace connectors'),
        'edoc'          => lang('E-document credentials'),
        'parasut'       => lang('Paraşüt credentials'),
        'backup'        => lang('Backup storage settings'),
        'product_feeds' => lang('Product feed tokens'),
        'google'        => lang('Google sign-in client secret'),
        'mfa'           => lang('Two-step verification keys'),
        'personal_calendars' => lang('Personal calendar addresses'),
        'api_apps'      => lang('API application secrets'),
        'oauth_clients' => lang('OAuth client secrets'),
        'ebay_deletion' => lang('eBay account deletion verification token'),
        'devices'       => lang('Signed-in devices'),
        'storefront'    => lang('Shoppers signed in through an application'),
        'cards'         => lang('Card numbers kept with orders'),
        'gateway'       => lang('Payment gateway secrets'),
        'subscriptions' => lang('Subscription card references'),
        'translation'   => lang('Machine translation key'),
        'activitypub'   => lang('ActivityPub signing key'),
        'workspace'     => lang('Workspace connections'),
        'supplier_feeds' => lang('Supplier feed credentials'),
        'map_tiles'     => lang('Map tiles key'),
        'prototype_links' => lang('Prototype link addresses'),
        'event_tickets' => lang('Event tickets key'),
        'ad_conversions' => lang('Ad conversion access tokens'),
        'erp_signatures' => lang('ERP document signatures'),
        'form_signatures' => lang('Form signatures'),
    );
}

/**
 * The areas the re-seal registry carries over to a new key.
 *
 * @param array $registry pg_reseal_registry()
 * @return array area names
 */
function pg_encryption_key_reset_carried_areas(array $registry)
{
    $areas = array();

    foreach ($registry as $entry) {
        if (is_array($entry) && isset($entry['area']) && is_string($entry['area']) && !in_array($entry['area'], $areas, true)) {
            $areas[] = $entry['area'];
        }
    }

    return $areas;
}

/**
 * The card's two lists: the counted areas a reset seals again and those it
 * cannot carry over.
 *
 * Pure. An area is carried over when the re-seal registry has an entry under
 * the same area name; signed-in devices hold HMACs keyed with the key and are
 * never carried over. Both lists keep the order of $counts.
 *
 * @param array $counts  pg_encryption_key_reset_counts()
 * @param array $carried pg_encryption_key_reset_carried_areas()
 * @return array 'resealed' => area => count, 'lost' => area => count
 */
function pg_encryption_key_reset_split(array $counts, array $carried)
{
    $split = array('resealed' => array(), 'lost' => array());

    foreach ($counts as $area => $count) {
        $list = (($area !== 'devices') && in_array((string) $area, $carried, true)) ? 'resealed' : 'lost';
        $split[$list][$area] = $count;
    }

    return $split;
}

/**
 * The lines of the save's message after a reset, from pg_reseal_run()'s
 * counts.
 *
 * Pure. One line per area that sealed something again or failed, with the
 * number done and, when any, the number that could not be sealed; values
 * that did not open with the old key (skipped) were unreadable already and
 * are not mentioned. An area without a label shows its name.
 *
 * @param array $areas  pg_reseal_run()['areas']: area => done/skipped/failed
 * @param array $labels pg_encryption_key_reset_labels()
 * @return array 'done' => lines, 'failed' => lines
 */
function pg_encryption_key_reset_summary(array $areas, array $labels)
{
    $summary = array('done' => array(), 'failed' => array());

    foreach ($areas as $area => $count) {
        if (!is_array($count)) {
            continue;
        }

        $label = isset($labels[$area]) ? (string) $labels[$area] : (string) $area;
        $done = isset($count['done']) ? (int) $count['done'] : 0;
        $failed = isset($count['failed']) ? (int) $count['failed'] : 0;

        if ($done > 0) {
            $summary['done'][] = $label . ': ' . $done;
        }

        if ($failed > 0) {
            $summary['failed'][] = $label . ': ' . $failed;
        }
    }

    return $summary;
}

/**
 * The text of data/config.php with $new_key in place of the ENCRYPTION_KEY
 * define.
 *
 * Pure. Only the define itself changes: a replace of the old key's text over
 * the whole file also changed another define holding the same text (a
 * database name), and missed a key written escaped or one that is empty, so
 * the values were sealed with a key the file did not hold. A define in
 * another shape is changed only where the old key's text occurs once in the
 * file. '' when the define cannot be found for sure: nothing may be written
 * then.
 *
 * @param string $content the file as read
 * @param string $old_key the key the request runs with
 * @param string $new_key
 * @param bool   $defined whether ENCRYPTION_KEY is defined now
 * @return string
 */
function pg_encryption_key_config_content($content, $old_key, $new_key, $defined)
{
    $content = (string) $content;
    $old_key = (string) $old_key;

    if (!$defined) {
        $written = pg_config_insert_line($content, pg_config_define_line('ENCRYPTION_KEY', $new_key) . ' // DO NOT MODIFY OR SHARE');

        return ($written === $content) ? '' : $written;
    }

    $pattern = "/define\\s*\\(\\s*'ENCRYPTION_KEY'\\s*,\\s*" . pg_config_define_value_pattern() . "\\s*\\);/i";

    // Another reset wrote its key after this request started (a save sent
    // twice): writing over it would leave every value that run sealed under
    // a key that exists nowhere.
    $current = pg_encryption_key_config_key($content);

    if (($current !== null) && ($current !== $old_key)) {
        return '';
    }

    if (preg_match_all($pattern, $content) === 1) {
        return (string) preg_replace($pattern, addcslashes(pg_config_define_line('ENCRYPTION_KEY', $new_key), '\\$'), $content);
    }

    if (($old_key !== '') && (substr_count($content, $old_key) === 1) && (stripos($content, 'ENCRYPTION_KEY') !== false)) {
        return str_replace($old_key, (string) $new_key, $content);
    }

    return '';
}

/**
 * The key a config.php text holds in its single-quoted ENCRYPTION_KEY define.
 *
 * Pure. null when the define is not there once in that shape (double quotes,
 * missing, twice), so nothing can be said about the key on disk.
 *
 * @param string $content the file as read
 * @return string|null
 */
function pg_encryption_key_config_key($content)
{
    $pattern = "/define\\s*\\(\\s*'ENCRYPTION_KEY'\\s*,\\s*(" . pg_config_define_value_pattern() . ")\\s*\\);/i";

    if (preg_match_all($pattern, (string) $content, $matches) !== 1) {
        return null;
    }

    // Between single quotes only \\ and \' are escapes.
    return (string) preg_replace("/\\\\([\\\\'])/", '$1', substr($matches[1][0], 1, -1));
}

/**
 * The name of the lock a key reset runs under. GET_LOCK names belong to the
 * whole database server, so the database's name is in it.
 *
 * @param string $database
 * @return string
 */
function pg_encryption_key_reset_lock($database)
{
    return 'pg_key_reset_' . md5((string) $database);
}

/**
 * The raw counts of this site for pg_encryption_key_reset_counts(). A table
 * or column an older schema lacks counts as nothing sealed.
 *
 * @return array
 */
function pg_encryption_key_reset_source()
{
    $source = array('config' => array());

    $tables = array(
        'connect_accounts'     => array('connect_accounts', 'secret'),
        'connect_apps'         => array('connect_apps', 'secret'),
        'marketplace_accounts' => array('marketplace_accounts', 'credentials'),
        'edoc_providers'       => array('erp_edoc_providers', 'credentials_enc'),
    );

    foreach ($tables as $key => $table) {
        if (pg_schema_has($table[0], $table[1])) {
            $source[$key] = (int) db_value("SELECT COUNT(*) FROM " . $table[0] . " WHERE " . $table[1] . " <> ''");
        }
    }

    if (pg_schema_has('user_mfa', 'totp_secret')) {
        $source['mfa_keys'] = (int) db_value("SELECT COUNT(*) FROM user_mfa WHERE enabled_at > 0 AND totp_secret <> ''");
    }

    // A person's calendar address is sealed with the key and not carried
    // over (ws_personal_ical_open()): it is added again after a reset.
    if (pg_schema_has('ws_holiday_feeds', 'user_id')) {
        $source['personal_calendars'] = (int) db_value("SELECT COUNT(*) FROM ws_holiday_feeds WHERE user_id > 0 AND url <> ''");
    }

    // API applications and OAuth clients holding a secret: only its HMAC
    // keyed with the key is stored (api_secret_hash()), so after a reset the
    // secret no longer matches and each needs a new one issued.
    if (pg_schema_has('api_apps', 'api_secret_hash')) {
        $source['api_apps'] = (int) db_value("SELECT COUNT(*) FROM api_apps WHERE api_secret_hash <> '' AND status = 'active' AND (expires_at = 0 OR expires_at > " . (int) time() . ")");
    }

    if (pg_schema_has('oauth_clients', 'secret_hash')) {
        $source['oauth_clients'] = (int) db_value("SELECT COUNT(*) FROM oauth_clients WHERE secret_hash <> '' AND status = 'active'");
    }

    // eBay's production application: its account deletion verification
    // token is an HMAC of the key (pg_ebay_deletion_token()), entered in
    // eBay's developer program, and has to be entered there again.
    if (pg_schema_has('connect_apps', 'client_id')) {
        $source['ebay_apps'] = (int) db_value("SELECT COUNT(*) FROM connect_apps WHERE provider = 'ebay' AND client_id <> ''");
    }

    // Devices whose refresh token still runs; their tokens are HMACs keyed
    // with the key and stop working after a reset.
    if (pg_schema_has('api_devices', 'refresh_expires')) {
        $source['devices'] = (int) db_value("SELECT COUNT(*) FROM api_devices WHERE refresh_expires > " . (int) time());
    }

    // Shoppers signed in through a storefront application; their tokens are
    // HMACs keyed with the key too.
    if (pg_schema_has('auth_tokens', 'kind')) {
        $source['storefront'] = (int) db_value("SELECT COUNT(*) FROM auth_tokens WHERE kind = 'customer' AND expires_at > " . (int) time());
    }

    $columns = array();

    foreach (array('parasut_credentials_enc', 'backup_remote_settings', 'product_feeds', 'oauth_google_client_secret') as $column) {
        if (pg_schema_has('config', $column)) {
            $columns[] = $column;
        }
    }

    if ($columns) {
        $row = db_item("SELECT " . implode(', ', $columns) . " FROM config LIMIT 1");
        $source['config'] = is_array($row) ? $row : array();
    }

    return $source;
}

/**
 * The config_text row that says what a first key still has to do.
 */
if (!defined('PG_ENCRYPTION_KEY_FIRST_STATE')) {
    define('PG_ENCRYPTION_KEY_FIRST_STATE', 'encryption_key_first');
}

/**
 * Seconds after which the job looks at a first key again: a request that began
 * before the key was written has ended by then.
 */
if (!defined('PG_ENCRYPTION_KEY_FIRST_WAIT')) {
    define('PG_ENCRYPTION_KEY_FIRST_WAIT', 900);
}

/**
 * The most runs the job makes over values that could not be written, a day
 * apart.
 */
if (!defined('PG_ENCRYPTION_KEY_FIRST_TRIES')) {
    define('PG_ENCRYPTION_KEY_FIRST_TRIES', 7);
}

/**
 * The key this request runs with; '' where none is set.
 *
 * @return string
 */
function pg_encryption_key_now()
{
    return defined('ENCRYPTION_KEY') ? (string) ENCRYPTION_KEY : '';
}

/**
 * What still holds a first key back: marks keyed with the key that are checked
 * later and cannot be computed again, because only the mark is stored.
 *
 * null when a count could not be read: nothing may be written then.
 *
 * @return array|null area => count, every count above zero
 */
function pg_encryption_key_first_held()
{
    $reads = array(
        'api_apps'      => array('api_apps', 'api_secret_hash', "api_secret_hash <> '' AND status <> 'revoked'"),
        'oauth_clients' => array('oauth_clients', 'secret_hash', "secret_hash <> '' AND status <> 'revoked'"),
        'devices'       => array('api_devices', 'refresh_expires', 'refresh_expires > ' . (int) time()),
    );
    $held = array();

    foreach ($reads as $area => $read) {
        if (!pg_schema_has($read[0], $read[1])) {
            continue;
        }

        $result = db_q("SELECT COUNT(*) FROM " . $read[0] . " WHERE " . $read[2]);
        $row = ($result instanceof mysqli_result) ? mysqli_fetch_row($result) : null;

        if (!is_array($row)) {
            return null;
        }

        if ((int) $row[0] > 0) {
            $held[$area] = (int) $row[0];
        }
    }

    return $held;
}

/**
 * Writes config.php without giving it another owner.
 *
 * pg_write_config_file() renames a new file over the old one, which then
 * belongs to the user that runs: an update started from the command line by
 * another user would leave a file the web server may not read. There the text
 * goes into the file itself.
 *
 * @param string      $content
 * @param string|null $path    null is CONFIG_FILE_PATH
 * @return bool
 */
function pg_encryption_key_first_write($content, $path = null)
{
    $path = ($path === null) ? CONFIG_FILE_PATH : (string) $path;
    $owner = @fileowner($path);

    if (($owner !== false) && function_exists('posix_geteuid') && (posix_geteuid() !== $owner)) {
        if (!is_string($content) || (trim($content) === '') || !pg_file_write_in_place($path, $content)) {
            return false;
        }

        pg_opcache_forget($path);

        return true;
    }

    return pg_write_config_file($content, $path);
}

/**
 * A config.php text without its comments, so a key line that is commented out
 * is not taken for the site's key.
 *
 * Pure.
 *
 * @param string $content
 * @return string
 */
function pg_encryption_key_uncommented($content)
{
    $text = '';

    foreach (token_get_all((string) $content) as $token) {
        if (!is_array($token)) {
            $text .= $token;
        } elseif (($token[0] !== T_COMMENT) && ($token[0] !== T_DOC_COMMENT)) {
            $text .= $token[1];
        }
    }

    return $text;
}

/**
 * Gives a site its first key, in the order that can go on from any point: the
 * row that says so, then config.php, then the stored values.
 *
 * Pure but for the callables and the file at 'path'.
 *
 * @param array $io 'key'      the key now, null when it is not defined
 *                  'openssl'  bool
 *                  'held'     pg_encryption_key_first_held()
 *                  'path'     config.php
 *                  'generate' () => a new key
 *                  'mark'     (state) => bool, keeps the state
 *                  'reseal'   (new key) => pg_reseal_run()'s result
 *                  'shipped'  sha256 of the shipped value, for a test
 * @return string 'has_key' there is one, here or in the file, 'held' something would stop
 *                working, or the key is not the site's own and its reset is the button's, 'failed' the state could not be read or kept,
 *                'unwritable' config.php does not take the line, 'written'
 */
function pg_encryption_key_first_set(array $io)
{
    $shipped = isset($io['shipped']) ? (string) $io['shipped'] : PG_ENCRYPTION_KEY_SHIPPED;
    $content = @file_get_contents($io['path']);
    $key = (string) $io['key'];

    // A key in the file that this request does not hold: the installation, or
    // another run, has just written it.
    if (($key === '') && is_string($content)) {
        $key = (string) pg_encryption_key_config_key(pg_encryption_key_uncommented($content));
    }

    if (pg_encryption_key_is_own($key, $shipped)) {
        return 'has_key';
    }

    // Replacing a value is an ordinary reset, which the administrator starts.
    if ($key !== '') {
        call_user_func($io['mark'], 'held');

        return 'held';
    }

    if (!$io['openssl'] || !is_array($io['held'])) {
        return 'failed';
    }

    if ($io['held']) {
        call_user_func($io['mark'], 'held');

        return 'held';
    }

    if (!is_string($content) || (trim($content) === '')) {
        return 'unwritable';
    }

    $new_key = (string) call_user_func($io['generate']);
    $written = ($new_key === '') ? '' : pg_encryption_key_config_content($content, '', $new_key, $io['key'] !== null);

    if ($written === '') {
        return 'unwritable';
    }

    // Kept before the file: from here on a run that stops is finished by the
    // job (pg_encryption_key_first_daily()).
    if (!call_user_func($io['mark'], 'written')) {
        return 'failed';
    }

    if (!pg_encryption_key_first_write($written, $io['path'])) {
        call_user_func($io['mark'], 'wanted');

        return 'unwritable';
    }

    call_user_func($io['reseal'], $new_key);

    return 'written';
}

/**
 * The links kept as a hash of their token, by kind: table, column of the
 * hash, its empty value (NULL where the column is unique), the rows whose
 * link still leads somewhere, the token of a row under a key, and what a row
 * has to be besides for somebody to miss its link (what a reset counts). A
 * set password link and the launch summary's are remade beside them
 * (pg_encryption_key_links_remake()). Pure.
 *
 * @param int $now
 * @return array kind => array(table, column, empty value, where, token: (row, key) => string, counted)
 */
function pg_encryption_key_link_kinds($now)
{
    return array(
        'booking' => array('bookings', 'manage_token', "''", 'end_at >= ' . (int) $now, function ($row, $key) {
            return pg_booking_manage_origin($row, $key);
        }, "status IN ('requested', 'confirmed')"),
        'waiting' => array('waiting_tickets', 'token_hash', "''", "cleared_at = 0 AND state IN ('waiting', 'called')", function ($row, $key) {
            return pg_waiting_ticket_token((int) $row['id'], (int) $row['joined_at'], $key);
        }, '1 = 1'),
        'volunteer' => array('volunteers', 'link_hash', 'NULL', "link_issued_at > 0 AND link_hash <> ''", function ($row, $key) {
            return pg_volunteer_link_token((int) $row['id'], (int) $row['link_issued_at'], $key);
        }, "state <> 'left'"),
        'juror' => array('application_reviewers', 'token_hash', 'NULL', "user_id = 0 AND token_hash <> ''", function ($row, $key) {
            return pg_application_juror_token((int) $row['id'], (int) $row['created_at'], $key);
        }, 'revoked_at = 0'),
    );
}

/**
 * The words for each kind of pg_encryption_key_link_kinds(), as the
 * confirmation of a reset names them.
 *
 * @return array kind => string
 */
function pg_encryption_key_link_labels()
{
    return array(
        'booking'   => lang('upcoming bookings'),
        'waiting'   => lang('people waiting now'),
        'volunteer' => lang('volunteers with a link'),
        'juror'     => lang('jurors invited'),
    );
}

/**
 * How many links of each kind a reset stops now.
 *
 * Pure but for $count.
 *
 * @param int           $now
 * @param callable|null $count (table, where, column) => number; null asks the
 *                             database
 * @return array kind => int, without the kinds that have none
 */
function pg_encryption_key_link_counts($now, $count = null)
{
    if ($count === null) {
        // The files arrive before the upgrade step makes the tables.
        $count = function ($table, $where, $column) {
            return pg_schema_has($table, $column) ? db_value("SELECT COUNT(*) FROM " . $table . " WHERE " . $where) : 0;
        };
    }

    $counts = array();

    foreach (pg_encryption_key_link_kinds($now) as $name => $kind) {
        list($table, $column, , $where, , $counted) = $kind;

        $number = (int) $count($table, $where . " AND " . $column . " <> '' AND " . $counted, $column);

        if ($number > 0) {
            $counts[$name] = $number;
        }
    }

    return $counts;
}

/**
 * The sentence that says which links a reset stops. Pure but for lang().
 *
 * @param array $counts pg_encryption_key_link_counts()
 * @return string '' when there are none
 */
function pg_encryption_key_link_text(array $counts)
{
    $labels = pg_encryption_key_link_labels();
    $parts = array();

    foreach ($counts as $kind => $count) {
        $parts[] = $labels[$kind] . ' (' . (int) $count . ')';
    }

    return $parts
        ? lang(array('string' => 'The links sent for these stop working: {var:1}.', 'vars' => array(implode(', ', $parts))))
        : '';
}

/**
 * Makes the stored hashes of the links under a new key: a link the site
 * writes again (a reminder, My Account) opens, and one made with the value
 * the key takes the place of does not. For a first key and for every reset
 * (pg_encryption_key_reset_write()); making them twice gives the same.
 *
 * @param string $old_key '' for none
 * @param string $new_key
 * @return bool false when a query failed: some hashes may be the earlier ones
 */
function pg_encryption_key_links_remake($old_key, $new_key)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/application_jurors.php');

    $old_key = (string) $old_key;
    $new_key = (string) $new_key;
    $done = true;

    foreach (pg_encryption_key_link_kinds(time()) as $kind) {
        list($table, $column, $none, $where, $token) = $kind;

        // The files arrive before the upgrade step makes the tables.
        if (!pg_schema_has($table, $column)) {
            continue;
        }

        $rows = db_q("SELECT * FROM " . $table . " WHERE " . $where);
        $done = is_object($rows) && $done;
        $rows = is_object($rows) ? mysqli_fetch_all($rows, MYSQLI_ASSOC) : array();

        if ($old_key !== '') {
            $done = (db_q("UPDATE " . $table . " SET " . $column . " = " . $none . " WHERE " . $column . " <> ''") !== false) && $done;
        }

        foreach ($rows as $row) {
            $done = (db_q("UPDATE " . $table . " SET " . $column . " = ? WHERE id = ?", array(hash('sha256', $token($row, $new_key)), (int) $row['id'])) !== false) && $done;
        }
    }

    if ($old_key === '') {
        return $done;
    }

    // An account's "Forgot password" token is a random one and stays.
    $rows = db_q("SELECT user_id, token, token_timestamp FROM user WHERE token <> '' AND token_timestamp > ?", array(time() - 86400));
    $done = is_object($rows) && $done;

    foreach (is_object($rows) ? mysqli_fetch_all($rows, MYSQLI_ASSOC) : array() as $row) {
        $signed = pg_set_password_link_token((int) $row['user_id'], (int) $row['token_timestamp'], $old_key);

        if (hash_equals((string) $row['token'], hash('sha256', $signed))) {
            $done = (db_q("UPDATE user SET token = ? WHERE user_id = ? AND token = ?", array(hash('sha256', pg_set_password_link_token((int) $row['user_id'], (int) $row['token_timestamp'], $new_key)), (int) $row['user_id'], (string) $row['token'])) !== false) && $done;
        }
    }

    $link = pg_launch_summary_link();

    if ($link['hash'] !== '') {
        $done = pg_launch_summary_link_store(array('hash' => hash('sha256', pg_launch_summary_token($link['issued_at'], $new_key))) + $link) && $done;
    }

    return $done;
}

/**
 * Writes a reset's new key and the link hashes made with it.
 *
 * On a site with its own key they are one: the hashes are made in a
 * transaction that is committed only once config.php holds the key, so a
 * reset that ends half way leaves no hash of a key that was never written. A
 * site without one makes them first: no link is accepted there until the key
 * is written, and one made before must not open after it.
 *
 * Pure but for the callables.
 *
 * @param bool  $own whether the key it takes the place of is the site's own
 * @param array $io  'keep' the old key for the marks made with it
 *                   (pg_person_keys_keep()), 'begin', 'commit', 'rollback' the
 *                   transaction, 'remake' the hashes, 'write' config.php:
 *                   () => bool; 'kept' what is left to tidy once it is written
 * @return string 'written', 'unwritable' config.php does not take the key,
 *                'unkept' the old key could not be kept, 'failed' the hashes
 *                could not be made; the key is then not written
 */
function pg_encryption_key_reset_write($own, array $io)
{
    // Before the transaction, which a cut would undo: from here on either key
    // finds the marks of every key before it.
    if (!call_user_func($io['keep'])) {
        return 'unkept';
    }

    if (!$own) {
        if (!call_user_func($io['remake'])) {
            return 'failed';
        }

        if (!call_user_func($io['write'])) {
            return 'unwritable';
        }

        call_user_func($io['kept']);

        return 'written';
    }

    if (!call_user_func($io['begin'])) {
        return 'failed';
    }

    if (!call_user_func($io['remake'])) {
        call_user_func($io['rollback']);

        return 'failed';
    }

    if (!call_user_func($io['write'])) {
        call_user_func($io['rollback']);

        return 'unwritable';
    }

    // The key is on disk: without its hashes the links from before would
    // go on opening.
    if (!call_user_func($io['commit'])) {
        call_user_func($io['remake']);
    }

    call_user_func($io['kept']);

    return 'written';
}

/**
 * The text kept for a state. Pure.
 *
 * @param string     $state
 * @param int        $tries runs the job has made
 * @param array|null $before the row as it is, decoded
 * @param int        $now
 * @param bool       $told  whether the administrators are told by now; a row
 *                          that says so goes on saying it
 * @return string '' for no state
 */
function pg_encryption_key_first_row($state, $tries, $before, $now, $told = false)
{
    return ((string) $state === '') ? '' : (string) json_encode(array(
        'state' => (string) $state,
        'at'    => (int) $now,
        'tries' => (int) $tries,
        'told'  => $told || (is_array($before) && !empty($before['told'])),
    ));
}

/**
 * Keeps what a first key still has to do; '' forgets it.
 *
 * @param string $state 'wanted', 'held', 'written' or ''
 * @param int    $tries runs the job has made
 * @param bool   $told  the administrators have just been told
 * @return bool
 */
function pg_encryption_key_first_mark($state, $tries = 0, $told = false)
{
    $before = json_decode(pg_config_text(PG_ENCRYPTION_KEY_FIRST_STATE), true);

    return pg_config_text_save(PG_ENCRYPTION_KEY_FIRST_STATE, pg_encryption_key_first_row($state, $tries, $before, time(), $told));
}

/**
 * Tells the administrators, once, that the site is still without a key of its
 * own: the bell, the e-mail and the log (pg_ops_alert()), the log alone where
 * the alerts are off.
 */
function pg_encryption_key_first_tell()
{
    $before = json_decode(pg_config_text(PG_ENCRYPTION_KEY_FIRST_STATE), true);

    // Kept first: an alert that cannot be noted would be sent every day.
    if ((is_array($before) && !empty($before['told'])) || !pg_encryption_key_first_mark('held', 0, true)) {
        return;
    }

    // At most 250 characters in either language (pg_ops_alert_clean_detail()).
    $detail = lang('This site has no encryption key of its own yet. Until it has one, links that set a password or open a booking or a file are neither made nor accepted. "Forgot password" goes on working. System Status says what to do.');

    if (!pg_ops_alert('encryption_key_wanted', $detail)['sent']) {
        log_activity($detail, 'SYSTEM');
    }
}

/**
 * pg_encryption_key_first_set() on this site, under the reset's own lock, and
 * the administrators told when a key was written, or was held back.
 *
 * @return string its answer, 'failed' while another reset runs
 */
function pg_encryption_key_first_run()
{
    if (pg_encryption_key_own() !== '') {
        return 'has_key';
    }

    $lock = e(pg_encryption_key_reset_lock(DB_DATABASE));

    if ((int) db_value("SELECT GET_LOCK('" . $lock . "', 0)") !== 1) {
        return 'failed';
    }

    pg_reseal_keep_running();

    $answer = pg_encryption_key_first_set(array(
        'key'      => defined('ENCRYPTION_KEY') ? (string) ENCRYPTION_KEY : null,
        'openssl'  => extension_loaded('openssl'),
        'held'     => pg_encryption_key_first_held(),
        'path'     => CONFIG_FILE_PATH,
        'generate' => 'generate_encryption_key',
        'mark'     => 'pg_encryption_key_first_mark',
        'reseal'   => function ($new_key) {
            // Told before the values are carried over: that part may be cut
            // and finished by the job.
            create_notification(array(
                'action'      => 'ops',
                'type'        => 'info',
                'title'       => lang('Keep a copy of data/config.php with your backups: a backup of the database alone cannot open the stored secrets.'),
                'order_total' => 'encryption_key_set',
                'user'        => 'system',
            ));
            log_activity(lang('The site was given its own encryption key.'), 'SYSTEM');

            pg_encryption_key_links_remake('', $new_key);

            return pg_reseal_run('', $new_key);
        },
    ));

    db_value("SELECT RELEASE_LOCK('" . $lock . "')");

    if ($answer === 'held') {
        pg_encryption_key_first_tell();
    }

    // The tile names the key as it is now, not as it was minutes ago.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/system_status.php');
    pg_system_status_forget();

    return $answer;
}

/**
 * The end of an update: a site without a key is given one. The wish is kept
 * first, so an update that ends in between is finished by the job.
 *
 * @param bool $spent the request has used up the time an update's pass may
 *                    take: no key is written in it, the job does it
 * @return string pg_encryption_key_first_run()'s answer, 'later' when the job
 *                does it
 */
function pg_encryption_key_first_update($spent = false)
{
    if (pg_encryption_key_own() !== '') {
        return 'has_key';
    }

    // A wish that could not be kept is nobody's work later: it is done now.
    if (pg_encryption_key_first_mark('wanted') && $spent) {
        return 'later';
    }

    return pg_encryption_key_first_run();
}

/**
 * What the job does about a first key.
 *
 * Pure. With a key and a kept state, the values are sealed again from the
 * empty key once more: for a run that stopped, for what a request stored that
 * began before the key was there, and for a line added to config.php by hand.
 * Without a key a wish is tried again, and what was held back once a day: the
 * applications that held it may be revoked by then.
 *
 * @param array|null $state the kept row, decoded
 * @param string     $key   the site's own key now (pg_encryption_key_own())
 * @param int        $now
 * @return string 'reseal', 'set' or ''
 */
function pg_encryption_key_first_due($state, $key, $now)
{
    if (!is_array($state) || !isset($state['state'])) {
        return '';
    }

    $tries = isset($state['tries']) ? (int) $state['tries'] : 0;
    $again = ($tries > 0) || (((string) $key === '') && ($state['state'] === 'held'));
    $wait = $again ? 86400 : PG_ENCRYPTION_KEY_FIRST_WAIT;

    if (((int) $now - (isset($state['at']) ? (int) $state['at'] : 0)) < $wait) {
        return '';
    }

    if ((string) $key !== '') {
        return 'reseal';
    }

    return in_array($state['state'], array('wanted', 'held'), true) ? 'set' : '';
}

/**
 * The job's part of a first key (pg_encryption_key_first_due()); one small
 * read while there is nothing to do.
 */
function pg_encryption_key_first_daily()
{
    $raw = pg_config_text(PG_ENCRYPTION_KEY_FIRST_STATE);

    if ($raw === '') {
        return;
    }

    $state = json_decode($raw, true);
    $due = pg_encryption_key_first_due($state, pg_encryption_key_own(), time());

    if ($due === '') {
        return;
    }

    // Kept before the work: a run that ends in between is not made again at
    // every tick.
    $tries = (isset($state['tries']) ? (int) $state['tries'] : 0) + 1;

    if (!pg_encryption_key_first_mark((string) $state['state'], $tries)) {
        return;
    }

    if ($due === 'set') {
        pg_encryption_key_first_run();

        return;
    }

    $failed = 0;

    pg_encryption_key_links_remake('', pg_encryption_key_own());

    foreach (pg_reseal_run('', pg_encryption_key_own())['areas'] as $count) {
        $failed += (int) $count['failed'];
    }

    if (($failed === 0) || ($tries >= PG_ENCRYPTION_KEY_FIRST_TRIES)) {
        pg_encryption_key_first_mark('');
    }
}

/**
 * The line a config.php without a key needs, with a placeholder for the key:
 * what is shown may be kept in a cache or sent in a message, so a real key is
 * never in it.
 *
 * @return string
 */
function pg_encryption_key_line_example()
{
    return "define('ENCRYPTION_KEY', '" . lang('32 random letters and digits') . "');";
}

/**
 * What Site health says while the site has no key of its own.
 *
 * Pure but for lang().
 *
 * @param string     $key      the key now
 * @param array|null $held     pg_encryption_key_first_held()
 * @param bool       $writable whether config.php takes a new line
 * @param string     $shipped  sha256 of the shipped value
 * @return array|null text and value; null with a key: there is no row then
 */
function pg_encryption_key_first_status($key, $held, $writable, $shipped = PG_ENCRYPTION_KEY_SHIPPED)
{
    if (pg_encryption_key_is_own((string) $key, $shipped)) {
        return null;
    }

    // What is there is replaced by a reset, never by a line written by hand.
    $reset = (trim((string) $key) !== '');

    $missing = lang('This site has no encryption key of its own yet.');

    if (!$writable && $reset) {
        return array(
            'text'  => $missing . ' ' . lang('The web server cannot write to data/config.php. Let it, then switch on Reset the encryption key and save.'),
            'value' => lang('No key yet'),
        );
    }

    if (!$writable) {
        return array(
            'text'  => $missing . ' ' . lang(array('string' => 'The web server cannot write to data/config.php: add this line to it, with your own letters and digits: {var:1}', 'vars' => array(pg_encryption_key_line_example()))),
            'value' => lang('Add the line'),
        );
    }

    if ($held) {
        $labels = pg_encryption_key_reset_labels();
        $lines = array();

        foreach ($held as $area => $count) {
            $lines[] = $labels[$area] . ' (' . (int) $count . ')';
        }

        $list = array(implode(', ', $lines));

        return array(
            'text'  => $missing . ' ' . ($reset
                ? lang(array('string' => 'With a key, these have to be set up again: {var:1}. Choose the moment and switch on Reset the encryption key.', 'vars' => $list))
                : lang(array('string' => 'With a key, these have to be set up again: {var:1}. Revoke or delete them, and the site takes its key by itself within a day; or choose the moment and switch on Reset the encryption key.', 'vars' => $list))),
            'value' => lang('No key yet'),
        );
    }

    return array(
        'text'  => $missing . ' ' . lang('Switch on Reset the encryption key and save.'),
        'value' => lang('No key yet'),
    );
}

/**
 * Whether config.php takes a new text the way pg_write_config_file() gives it:
 * through its folder, or in place.
 *
 * @return bool
 */
function pg_encryption_key_config_writable()
{
    return is_writable(CONFIG_FILE_PATH) || is_writable(dirname(CONFIG_FILE_PATH));
}

/**
 * What the installer adds when config.php could not be written.
 *
 * @return string
 */
function pg_encryption_key_install_help()
{
    return lang(array('string' => 'A site needs its own encryption key. If you write data/config.php yourself, add this line to it, with your own letters and digits: {var:1}', 'vars' => array(pg_encryption_key_line_example())));
}

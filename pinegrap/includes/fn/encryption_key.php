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
// application and OAuth client secrets) cannot be carried over at all. The save asks for a confirmation only when the
// second list is not empty.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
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
 * api_apps, oauth_clients, ebay_apps, devices) and the config row's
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

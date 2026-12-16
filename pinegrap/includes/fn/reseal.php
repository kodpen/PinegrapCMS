<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A module of functions.php: what a reset of ENCRYPTION_KEY seals again.
//
// Reset Encryption Key (Settings > Accounts and sign-in) writes the new key
// to config.php and then, in the same request, while the ENCRYPTION_KEY
// constant still holds the old key, opens every value the registry lists with
// the old key and seals it with the new one. A value that does not open with
// the old key was unreadable already and is left as it is.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * Every stored value sealed with the site's key, one entry per table and
 * column.
 *
 * An entry holds:
 * - area:      the group the counts are given under
 * - table, column: where the sealed value is
 * - key:       the row's primary key column, '' for the one-row config table
 * - kind:      'card' (encrypt_credit_card_number()), 'gateway'
 *              (pg_gateway_secret_seal()), 'iv' (encrypt_string_with_iv()) or
 *              'connect' (pg_connect_seal())
 * - where:     the SQL condition that picks the sealed rows (code, never input)
 * - iv_column: optional, for an 'iv' value whose older IV is kept in its own
 *              column instead of the "<ciphertext>:<iv>" shape; a value sealed
 *              again is stored whole ("pgenc2:") and leaves that column empty
 * - width:     the column's width, for 'gateway'
 * - json:      optional, true when an 'iv' value is JSON: one that does not
 *              decode after opening is taken as not sealed with the old key
 * - fields:    optional, for a column holding JSON with sealed values inside:
 *              the paths of those values ("formats.*.token_secret", '*' for
 *              every key at that level); each is sealed by its kind
 * - json_flags: optional, the json_encode() flags the column is written with
 *
 * @return array
 */
function pg_reseal_registry()
{
    $registry = array(
        array(
            'area'   => 'cards',
            'table'  => 'orders',
            'column' => 'card_number',
            'key'    => 'id',
            'kind'   => 'card',
            'where'  => "(card_number != '') AND (SUBSTRING(card_number, 1, 1) != '*')",
        ),
    );

    foreach (pg_gateway_secret_fields() as $column => $width) {
        $registry[] = array(
            'area'   => 'gateway',
            'table'  => 'config',
            'column' => $column,
            'key'    => '',
            'kind'   => 'gateway',
            'where'  => $column . " != ''",
            'width'  => $width,
        );
    }

    $config = function ($area, $column, $kind, array $extra = array()) {
        return $extra + array(
            'area'   => $area,
            'table'  => 'config',
            'column' => $column,
            'key'    => '',
            'kind'   => $kind,
            'where'  => $column . " <> ''",
        );
    };

    $config_text = function ($area, $name, $kind, array $extra = array()) {
        return $extra + array(
            'area'   => $area,
            'table'  => 'config_text',
            'column' => 'value',
            'key'    => 'name',
            'kind'   => $kind,
            'where'  => "name = '" . $name . "' AND value <> ''",
        );
    };

    $rows = function ($area, $table, $column, $key, $kind, array $extra = array()) {
        return $extra + array(
            'area'   => $area,
            'table'  => $table,
            'column' => $column,
            'key'    => $key,
            'kind'   => $kind,
            'where'  => $column . " <> ''",
        );
    };

    // Connected accounts and applications: every provider's row, the service
    // rows (Google Analytics, CAPTCHA, SMS, mail transport, storage, carriers,
    // payment drivers) included.
    $registry[] = $rows('connect', 'connect_apps', 'secret', 'provider', 'connect');
    $registry[] = $rows('connect', 'connect_accounts', 'secret', 'id', 'connect');

    $registry[] = $rows('marketplace', 'marketplace_accounts', 'credentials', 'id', 'iv', array('json' => true));
    $registry[] = $rows('edoc', 'erp_edoc_providers', 'credentials_enc', 'id', 'iv', array('json' => true));
    $registry[] = $config('parasut', 'parasut_credentials_enc', 'iv', array('json' => true));
    $registry[] = $config('backup', 'backup_remote_settings', 'iv', array('json' => true));
    $registry[] = $config('product_feeds', 'product_feeds', 'iv', array(
        'where'      => "product_feeds LIKE '%token_secret%'",
        'fields'     => array('formats.*.token_secret'),
        'json_flags' => JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
    ));
    $registry[] = $config('google', 'oauth_google_client_secret', 'iv', array('iv_column' => 'oauth_google_secret_iv'));

    // Two-step keys, the one in use and the one waiting for its first code.
    $registry[] = $rows('mfa', 'user_mfa', 'totp_secret', 'user_id', 'iv');
    $registry[] = $rows('mfa', 'user_mfa', 'pending_secret', 'user_id', 'iv');

    // A card_ref may hold a service's plain token: only the sealed shape is
    // picked, and a plain one that slips through does not open and is skipped.
    $registry[] = $rows('subscriptions', 'subscriptions', 'card_ref', 'id', 'iv', array('where' => "card_ref LIKE '%:%=='"));

    $registry[] = $config('translation', 'translation_google_key', 'iv');
    $registry[] = $config_text('activitypub', 'ap_keys', 'connect', array('fields' => array('private')));

    $registry[] = $rows('workspace', 'ws_mcp_servers', 'secret', 'id', 'iv', array('json' => true));
    $registry[] = $rows('workspace', 'ws_calendar_feeds', 'token_secret', 'id', 'iv');
    $registry[] = $rows('workspace', 'ws_mail_boxes', 'settings', 'id', 'connect', array(
        'where'  => "settings LIKE '%\"secret\"%'",
        'fields' => array('secret'),
    ));
    // A flow's web address secret, one row per flow (flow_web_start.php).
    $registry[] = $rows('workspace', 'config_text', 'value', 'name', 'iv', array('where' => "name LIKE 'ws\\_flow\\_web\\_%' AND value <> ''"));
    $registry[] = $config('workspace', 'ws_claude_token', 'iv');
    // The agent registry: a model agent's provider key and a door's secret
    // (workspace/agents.php), Claude's routine token among them.
    $registry[] = $rows('workspace', 'ws_agents', 'key_sealed', 'id', 'iv');
    $registry[] = $rows('workspace', 'ws_agents', 'door_secret_sealed', 'id', 'iv');
    $registry[] = $config_text('workspace', 'ws_voice_key', 'iv');
    $registry[] = $config_text('workspace', 'ws_voice_speech_key', 'iv');
    // The calls relay's shared secret (workspace/calls_settings.php).
    $registry[] = $config_text('workspace', 'ws_calls_turn_secret', 'iv');
    // The event tickets' own key (event_tickets.php): their codes and links.
    $registry[] = $config_text('event_tickets', 'event_tickets_key', 'iv');
    // Meta Conversions API's access token (ad_conversions_meta.php).
    $registry[] = $config_text('ad_conversions', 'ad_conversions_meta_capi', 'connect', array('fields' => array('token')));
    // TikTok Events API's access token (ad_conversions_tiktok.php).
    $registry[] = $config_text('ad_conversions', 'ad_conversions_tiktok_events', 'connect', array('fields' => array('token')));
    // GA4 Measurement Protocol's API secret (ad_conversions_ga4.php).
    $registry[] = $config_text('ad_conversions', 'ad_conversions_ga4_mp', 'connect', array('fields' => array('secret')));

    // A supplier feed's download secret (JSON, pg_supplier_feed_secret_encode()).
    $registry[] = $rows('supplier_feeds', 'supplier_feeds', 'secret', 'id', 'iv', array('json' => true));
    // A GitHub repository link's webhook secret (workspace/github_links.php).
    $registry[] = $rows('workspace', 'ws_channel_links', 'secret', 'id', 'connect');
    // The map tile service's key inside its JSON row (place_tiles.php).
    $registry[] = $config_text('map_tiles', 'place_map_tiles', 'connect', array(
        'fields'     => array('key'),
        'json_flags' => JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
    ));
    // A prototype link's token, kept so its address can be shown again
    // (prototype_links.php).
    $registry[] = $rows('prototype_links', 'prototype_links', 'token_secret', 'id', 'iv');

    return $registry;
}

/**
 * The sealed values inside a JSON column, each sealed again by the entry's
 * kind. The row's status is 'done' when at least one value was, and its
 * counts are per value.
 *
 * @param array  $entry   a registry entry with 'fields'
 * @param string $stored
 * @param string $old_key
 * @param string $new_key
 * @return array status, value, iv, counts
 */
function pg_reseal_json_value(array $entry, $stored, $old_key, $new_key)
{
    $counts = array('done' => 0, 'skipped' => 0, 'failed' => 0);
    $data = json_decode((string) $stored, true);

    if (!is_array($data)) {
        $counts['skipped']++;

        return array('status' => 'skipped', 'value' => (string) $stored, 'iv' => '', 'counts' => $counts);
    }

    $leaf_entry = $entry;
    unset($leaf_entry['fields']);

    foreach ((array) $entry['fields'] as $path) {
        pg_reseal_json_walk($data, explode('.', (string) $path), $leaf_entry, $old_key, $new_key, $counts);
    }

    if ($counts['done'] === 0) {
        return array('status' => ($counts['failed'] > 0) ? 'failed' : 'skipped', 'value' => (string) $stored, 'iv' => '', 'counts' => $counts);
    }

    $json = json_encode($data, isset($entry['json_flags']) ? (int) $entry['json_flags'] : 0);

    if ($json === false) {
        $counts['failed'] += $counts['done'];
        $counts['done'] = 0;

        return array('status' => 'failed', 'value' => (string) $stored, 'iv' => '', 'counts' => $counts);
    }

    return array('status' => 'done', 'value' => $json, 'iv' => '', 'counts' => $counts);
}

/**
 * Follows one path into $node and seals the string at its end again.
 *
 * @param mixed  $node     changed in place
 * @param array  $segments the path's keys; '*' is every key at that level
 * @param array  $entry    the entry without 'fields'
 * @param string $old_key
 * @param string $new_key
 * @param array  $counts   changed in place
 * @return void
 */
function pg_reseal_json_walk(&$node, array $segments, array $entry, $old_key, $new_key, array &$counts)
{
    if (!$segments) {
        if (!is_string($node) || ($node === '')) {
            return;
        }

        $result = pg_reseal_value($entry, $node, '', $old_key, $new_key);
        $counts[$result['status']]++;

        if ($result['status'] === 'done') {
            $node = $result['value'];
        }

        return;
    }

    if (!is_array($node)) {
        return;
    }

    $segment = array_shift($segments);
    $keys = ($segment === '*') ? array_keys($node) : (array_key_exists($segment, $node) ? array($segment) : array());

    foreach ($keys as $key) {
        pg_reseal_json_walk($node[$key], $segments, $entry, $old_key, $new_key, $counts);
    }
}

/**
 * One stored value opened with $old_key and sealed with $new_key.
 *
 * Pure apart from the cipher. Status 'done' carries the new value (and an
 * empty IV for an entry with an iv_column); 'skipped' means it does not open
 * with $old_key and stays as it is; 'failed' means it opened but could not
 * be sealed again.
 *
 * @param array  $entry   a pg_reseal_registry() entry
 * @param string $stored  the column's value
 * @param string $iv      the iv_column's value, '' without one
 * @param string $old_key
 * @param string $new_key
 * @return array status, value, iv
 */
function pg_reseal_value(array $entry, $stored, $iv, $old_key, $new_key)
{
    $stored = (string) $stored;
    $iv = (string) $iv;
    $old_key = (string) $old_key;
    $new_key = (string) $new_key;

    $skipped = array('status' => 'skipped', 'value' => $stored, 'iv' => $iv);
    $failed = array('status' => 'failed', 'value' => $stored, 'iv' => $iv);

    if (($stored === '') || ($new_key === '')) {
        return $skipped;
    }

    if (!empty($entry['fields'])) {
        return pg_reseal_json_value($entry, $stored, $old_key, $new_key);
    }

    switch (isset($entry['kind']) ? $entry['kind'] : '') {
        case 'card':
            // A value up to 16 characters is a plain number from before
            // encryption, sealed for the first time.
            if (mb_strlen($stored) > 16) {
                // The card cipher stops the request on a key over 32
                // characters, so no card was sealed with one; stopping here
                // would leave every later area under a key that is gone.
                if (mb_strlen($old_key) > 32) {
                    return $skipped;
                }

                $plain = decrypt_credit_card_number($stored, $old_key);

                if (!is_numeric($plain)) {
                    return $skipped;
                }
            } else {
                $plain = $stored;
            }

            $sealed = (string) encrypt_credit_card_number($plain, $new_key);

            return ($sealed === '') ? $failed : array('status' => 'done', 'value' => $sealed, 'iv' => '');

        case 'gateway':
            // A plain value is sealed for the first time; one that does not
            // open, or is too long to seal into its column, comes back as it
            // was stored.
            $sealed = (string) pg_gateway_secret_for_save('', $stored, $old_key, $new_key, isset($entry['width']) ? (int) $entry['width'] : 100);

            return ($sealed === $stored) ? $skipped : array('status' => 'done', 'value' => $sealed, 'iv' => '');

        case 'connect':
            $data = pg_connect_unseal($stored, $old_key);

            if (!$data) {
                return $skipped;
            }

            $sealed = pg_connect_seal($data, $new_key);

            return ($sealed === '') ? $failed : array('status' => 'done', 'value' => $sealed, 'iv' => '');

        case 'iv':
            $own_iv = !empty($entry['iv_column']);

            if ($own_iv) {
                $parts = array($stored, $iv);
            } else {
                $parts = explode(':', $stored, 2);

                if (count($parts) !== 2) {
                    return $skipped;
                }
            }

            $plain = pg_ssl_keys_open($parts[0], $parts[1], $old_key);

            // An older (CBC) value has no MAC, so a wrong key can open it to
            // garbage about once in 256 tries; a JSON value is checked so
            // that garbage is not taken for a value.
            if (($plain === null) || (!empty($entry['json']) && !is_array(json_decode($plain, true)))) {
                return $skipped;
            }

            // A value already sealed with the new key (a second run, a row
            // written after the key changed) may open with the old key to
            // garbage, and garbage now and then reads as text. Every plain
            // value is text, so a value that opens to text with the new key
            // (and decodes, for a JSON entry) was sealed with it. Only when
            // both keys open it to text is it taken as an old-key value, and
            // only when its old-key plain is plain ASCII while its new-key
            // plain is not: tokens and keys are ASCII, garbage text almost
            // never is. A binary value under the old key seldom opens with
            // the new key, never to text, and is sealed again as before.
            $plain_new = pg_ssl_keys_open($parts[0], $parts[1], $new_key);

            if (($plain_new !== null) && pg_reseal_is_text($plain_new)
                && (empty($entry['json']) || is_array(json_decode($plain_new, true)))
                && !(pg_reseal_is_ascii_text($plain) && !pg_reseal_is_ascii_text($plain_new))) {
                return $skipped;
            }

            $sealed = encrypt_string_with_iv($plain, $new_key);

            if (!is_array($sealed) || ((string) $sealed[0] === '') || ((string) $sealed[1] === '')) {
                return $failed;
            }

            // The authenticated form is stored whole; an IV column of its own
            // is left empty.
            return array('status' => 'done', 'value' => $sealed[0] . ':' . $sealed[1], 'iv' => '');
    }

    return $failed;
}

/**
 * Whether an opened value reads as text: valid UTF-8 without control
 * characters other than tab and line breaks. Every plain value the registry
 * seals is text (tokens, keys, JSON); what a wrong key opens to is random
 * bytes and almost never is.
 *
 * @param string $plain
 * @return bool
 */
function pg_reseal_is_text($plain)
{
    $plain = (string) $plain;

    return (preg_match('//u', $plain) === 1) && (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $plain) !== 1);
}

/**
 * Whether an opened value is plain ASCII text: printable characters, tab and
 * line breaks only. Tells a token or key from garbage that happens to be
 * valid UTF-8 when both keys open a value to text.
 *
 * @param string $plain
 * @return bool
 */
function pg_reseal_is_ascii_text($plain)
{
    return preg_match('/^[\x09\x0A\x0D\x20-\x7E]*$/', (string) $plain) === 1;
}

/**
 * Empty counts for each area of $registry, in registry order.
 *
 * @param array $registry
 * @return array area => array(done, skipped, failed)
 */
function pg_reseal_empty_counts(array $registry)
{
    $counts = array();

    foreach ($registry as $entry) {
        $counts[(string) $entry['area']] = array('done' => 0, 'skipped' => 0, 'failed' => 0);
    }

    return $counts;
}

/**
 * The SELECT of an entry's sealed rows, with $extra ANDed to its where.
 *
 * @param array  $entry
 * @param string $extra an SQL condition, '' for none
 * @return string
 */
function pg_reseal_select_sql(array $entry, $extra = '')
{
    $key = isset($entry['key']) ? (string) $entry['key'] : '';
    $iv_column = !empty($entry['iv_column']) ? (string) $entry['iv_column'] : '';
    $select = array();

    if ($key !== '') {
        $select[] = $key . ' AS reseal_key';
    }

    $select[] = (string) $entry['column'] . ' AS reseal_value';

    if ($iv_column !== '') {
        $select[] = $iv_column . ' AS reseal_iv';
    }

    return "SELECT " . implode(', ', $select) . " FROM " . (string) $entry['table']
        . " WHERE (" . $entry['where'] . ")" . (($extra !== '') ? " AND " . $extra : '');
}

/**
 * Writes a sealed-again value back, only where the column still holds the
 * value read.
 *
 * @param array $entry
 * @param array $row    as pg_reseal_select_sql() read it
 * @param array $result pg_reseal_value() with status 'done'
 * @return int|false the rows changed, false when the query failed
 */
function pg_reseal_write(array $entry, array $row, array $result)
{
    $column = (string) $entry['column'];
    $key = isset($entry['key']) ? (string) $entry['key'] : '';
    $iv_column = !empty($entry['iv_column']) ? (string) $entry['iv_column'] : '';

    $set = array($column . ' = ?');
    $values = array((string) $result['value']);

    if ($iv_column !== '') {
        $set[] = $iv_column . ' = ?';
        $values[] = (string) $result['iv'];
    }

    $where = array($column . ' = ?');
    $values[] = (string) $row['reseal_value'];

    if ($key !== '') {
        $where[] = $key . ' = ?';
        $values[] = (string) $row['reseal_key'];
    }

    if (!db_q("UPDATE " . (string) $entry['table'] . " SET " . implode(', ', $set) . " WHERE " . implode(' AND ', $where), $values)) {
        return false;
    }

    return max(0, (int) mysqli_affected_rows(db::$con));
}

/**
 * The row read again by its key, null when it is gone or no longer matches
 * the entry's where.
 *
 * @param array $entry
 * @param array $row
 * @return array|null
 */
function pg_reseal_reread(array $entry, array $row)
{
    $key = isset($entry['key']) ? (string) $entry['key'] : '';
    $sql = pg_reseal_select_sql($entry, ($key !== '') ? $key . ' = ?' : '') . " LIMIT 1";
    $result = db_q($sql, ($key !== '') ? array((string) $row['reseal_key']) : array());

    if (!($result instanceof mysqli_result)) {
        return null;
    }

    $fresh = mysqli_fetch_assoc($result);
    mysqli_free_result($result);

    return is_array($fresh) ? $fresh : null;
}

/**
 * One row sealed again and written back.
 *
 * A write that changes no row means another request changed the column
 * after it was read. That request may have started before the new key was
 * written and sealed its value with the old key, so the row is read again
 * and its current value sealed again, a few times at most; a value that does
 * not open with the old key was sealed with the new one and is left alone.
 *
 * @param array    $entry
 * @param array    $row     reseal_value, and reseal_key / reseal_iv as the entry has them
 * @param string   $old_key
 * @param string   $new_key
 * @param callable $write   pg_reseal_write()
 * @param callable $reread  pg_reseal_reread()
 * @return array status => count; empty for a row deleted meanwhile
 */
function pg_reseal_row(array $entry, array $row, $old_key, $new_key, $write, $reread)
{
    $iv_column = !empty($entry['iv_column']);

    for ($try = 1; ; $try++) {
        $result = pg_reseal_value($entry, (string) $row['reseal_value'], $iv_column ? (string) $row['reseal_iv'] : '', $old_key, $new_key);
        $counts = isset($result['counts']) ? $result['counts'] : array($result['status'] => 1);

        if ($result['status'] !== 'done') {
            return $counts;
        }

        $written = call_user_func($write, $entry, $row, $result);

        if (($written !== false) && ($written > 0)) {
            return $counts;
        }

        if (($written === false) || ($try >= 3)) {
            $counts['failed'] = (isset($counts['failed']) ? $counts['failed'] : 0) + $counts['done'];
            unset($counts['done']);

            return $counts;
        }

        $row = call_user_func($reread, $entry, $row);

        if (!is_array($row)) {
            return array();
        }
    }
}

/**
 * Keeps the request running to the end of the re-seal: the new key is on
 * disk already, so a value the run does not reach stays under a key that is
 * gone. A host may disable either function; then the run goes on as it can.
 *
 * @return void
 */
function pg_reseal_keep_running()
{
    if (function_exists('ignore_user_abort')) {
        @ignore_user_abort(true);
    }

    if (function_exists('set_time_limit')) {
        @set_time_limit(0);
    }
}

/**
 * Seals every registry value again: opened with $old_key, sealed with
 * $new_key, written back only where the column still holds the value read.
 *
 * Runs after pg_write_config_file() wrote the new key. A table or column an
 * older schema lacks counts as nothing sealed; a row whose write fails is
 * counted as failed and keeps its old value. A read that fails is logged and
 * the run goes on with the next entry.
 *
 * @param string     $old_key
 * @param string     $new_key
 * @param array|null $registry null is pg_reseal_registry()
 * @return array 'areas' => area => array(done, skipped, failed), and
 *               'seconds' the run took
 */
function pg_reseal_run($old_key, $new_key, $registry = null)
{
    $started = microtime(true);
    $registry = is_array($registry) ? $registry : pg_reseal_registry();
    $counts = pg_reseal_empty_counts($registry);

    pg_reseal_keep_running();

    foreach ($registry as $entry) {
        $area = (string) $entry['area'];
        $table = (string) $entry['table'];
        $column = (string) $entry['column'];
        $iv_column = !empty($entry['iv_column']) ? (string) $entry['iv_column'] : '';

        if (!pg_schema_has($table, $column) || (($iv_column !== '') && !pg_schema_has($table, $iv_column))) {
            continue;
        }

        // db_q() answers false on a failed read instead of ending the request
        // with the areas after it still under the old key.
        $rows = db_q(pg_reseal_select_sql($entry));

        if (!($rows instanceof mysqli_result)) {
            error_log('Pinegrap: the key re-seal could not read ' . $table . '.' . $column);
            continue;
        }

        while ($row = mysqli_fetch_assoc($rows)) {
            foreach (pg_reseal_row($entry, $row, $old_key, $new_key, 'pg_reseal_write', 'pg_reseal_reread') as $status => $count) {
                $counts[$area][$status] += $count;
            }
        }

        mysqli_free_result($rows);
    }

    return array('areas' => $counts, 'seconds' => round(microtime(true) - $started, 3));
}

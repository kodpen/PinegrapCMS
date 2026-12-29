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

    // A card_ref may hold a service's plain token: only the sealed shapes are
    // picked, and a plain one that slips through does not open and is skipped.
    // The older shape ends in its IV's '=='; the authenticated one has its
    // prefix and ends in '==', '=' or nothing by its length.
    $registry[] = $rows('subscriptions', 'subscriptions', 'card_ref', 'id', 'iv', array('where' => "(card_ref LIKE '%:%==' OR card_ref LIKE 'pgenc2:%')"));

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
    // Those kept from before: one sealed with an older key still is passed over.
    $registry[] = $rows('event_tickets', 'config_text', 'value', 'name', 'iv', array('where' => "name LIKE 'event\\_tickets\\_key\\_kept\\_%' AND value <> ''"));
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

    // With the key unchanged (the daily run), a value already in the
    // authenticated form has nothing to move to.
    if (($old_key === $new_key) && pg_sealed_value_is_sealed($stored)) {
        return $skipped;
    }

    switch (isset($entry['kind']) ? $entry['kind'] : '') {
        case 'card':
            // A value up to 16 characters is a plain number from before
            // encryption, sealed for the first time; so is a longer one of
            // digits alone (some cards have 19).
            if ((mb_strlen($stored) > 16) && !ctype_digit($stored)) {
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
            // With the key unchanged the check says nothing: both opens are
            // the same.
            $plain_new = ($old_key === $new_key) ? null : pg_ssl_keys_open($parts[0], $parts[1], $new_key);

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
        pg_ignore_user_abort(true);
    }

    if (function_exists('set_time_limit')) {
        pg_time_limit(0);
    }
}

/**
 * Seals every registry value again: opened with $old_key, sealed with
 * $new_key, written back only where the column still holds the value read.
 *
 * Runs after pg_write_config_file() wrote the new key. A table or column an
 * older schema lacks counts as nothing sealed; a row whose write fails is
 * counted as failed and keeps its old value. A read that fails is logged,
 * counted as one failure of its area, and the run goes on with the next
 * entry.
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

        // Its values stay under the old key, which is gone: the area is named
        // in the save's warning instead of the reset reading as complete.
        if (!($rows instanceof mysqli_result)) {
            error_log('Pinegrap: the key re-seal could not read ' . $table . '.' . $column);
            $counts[$area]['failed']++;
            continue;
        }

        while ($row = mysqli_fetch_assoc($rows)) {
            foreach (pg_reseal_row($entry, $row, $old_key, $new_key, 'pg_reseal_write', 'pg_reseal_reread') as $status => $count) {
                $counts[$area][$status] += $count;
            }
        }

        mysqli_free_result($rows);
    }

    $counts['erp_signatures'] = pg_reseal_erp_signatures($old_key, $new_key);
    $counts['form_signatures'] = pg_reseal_form_signatures($old_key, $new_key);

    return array('areas' => $counts, 'seconds' => round(microtime(true) - $started, 3));
}

/**
 * The columns of an erp_signatures row its seal is computed over, with the
 * id and the seal.
 */
if (!defined('PG_RESEAL_ERP_SIGNATURE_COLUMNS')) {
    define('PG_RESEAL_ERP_SIGNATURE_COLUMNS', 'id, doc_type, doc_id, file_id, image_hash, document_hash, signer_name, signed_at, ip_address, user_agent, user_id, seal');
}

/**
 * An ERP document signature's seal carried over to a new key.
 *
 * The seal is an HMAC of the record with the site's key, not a value that
 * opens: a record whose seal checks with $old_key gets the seal under
 * $new_key. One that does not check was changed after signing, or is
 * already under the new key, and stays as it is, so the document still
 * shows it as not intact.
 *
 * Pure but for the function that computes the seal.
 *
 * @param array  $record  an erp_signatures row, or a form_signatures row
 * @param string $old_key
 * @param string $new_key
 * @param string $seal    the function that computes the record's seal
 * @return array status ('done' or 'skipped'), seal
 */
function pg_reseal_erp_signature(array $record, $old_key, $new_key, $seal = 'erp_signature_seal')
{
    $old_key = (string) $old_key;
    $new_key = (string) $new_key;
    $stored = isset($record['seal']) ? (string) $record['seal'] : '';
    $skipped = array('status' => 'skipped', 'seal' => $stored);

    if (($stored === '') || ($new_key === '') || ($old_key === $new_key)) {
        return $skipped;
    }

    if (!hash_equals(call_user_func($seal, $record, $old_key), $stored)) {
        return $skipped;
    }

    return array('status' => 'done', 'seal' => call_user_func($seal, $record, $new_key));
}

/**
 * The ERP signature records sealed again and written back.
 *
 * A write goes back only where seal still holds the value read. One that
 * changes no row reads the record again, three tries at most, as
 * pg_reseal_row() does; a record gone meanwhile counts as nothing.
 *
 * @param array    $records erp_signatures rows
 * @param string   $old_key
 * @param string   $new_key
 * @param callable $write   (record, new seal) => rows changed, false on a failed query
 * @param callable $reread  (record) => the record now, null when gone
 * @param string   $seal    the function that computes a record's seal
 * @return array done, skipped, failed
 */
function pg_reseal_erp_signature_records(array $records, $old_key, $new_key, $write, $reread, $seal = 'erp_signature_seal')
{
    $counts = array('done' => 0, 'skipped' => 0, 'failed' => 0);

    foreach ($records as $record) {
        for ($try = 1; ; $try++) {
            $result = pg_reseal_erp_signature($record, $old_key, $new_key, $seal);

            if ($result['status'] !== 'done') {
                $counts['skipped']++;
                break;
            }

            $written = call_user_func($write, $record, $result['seal']);

            if (($written !== false) && ($written > 0)) {
                $counts['done']++;
                break;
            }

            if (($written === false) || ($try >= 3)) {
                $counts['failed']++;
                break;
            }

            $record = call_user_func($reread, $record);

            if (!is_array($record)) {
                break;
            }
        }
    }

    return $counts;
}

/**
 * Carries every ERP document signature's seal over to the new key
 * (Reset Encryption Key, after the registry). A site without the table counts
 * nothing; a read that fails is logged and counted as one failure.
 *
 * @param string $old_key
 * @param string $new_key
 * @return array done, skipped, failed
 */
function pg_reseal_erp_signatures($old_key, $new_key)
{
    $counts = array('done' => 0, 'skipped' => 0, 'failed' => 0);

    if (!pg_schema_has('erp_signatures', 'seal')) {
        return $counts;
    }

    // The seal lives with the ERP module, which only its own screens load.
    // A require from here is no web request, which is what the gate stops.
    if (!function_exists('erp_signature_seal')) {
        if (!defined('PG_ERP_ENTRY')) {
            define('PG_ERP_ENTRY', true);
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/erp/signatures.php');
    }

    return pg_reseal_signature_table('erp_signatures', PG_RESEAL_ERP_SIGNATURE_COLUMNS, 'erp_signature_seal', $old_key, $new_key);
}

/**
 * The columns of a form_signatures row its seal is computed over
 * (pg_signature_seal()), with the id and the seal.
 */
if (!defined('PG_RESEAL_FORM_SIGNATURE_COLUMNS')) {
    define('PG_RESEAL_FORM_SIGNATURE_COLUMNS', 'id, form_id, form_field_id, file_id, page_id, document_hash, consent_text, strokes, signed_at, ip_address, user_agent, user_id, image_hash, stamp_digest, stamp_time, stamp_authority, stamp_token, seal');
}

/**
 * Carries the seal of every signature drawn on a form over to the new key, by
 * the same rule as an ERP document signature's: one that does not check with
 * the old key stays as it is.
 *
 * @param string $old_key
 * @param string $new_key
 * @return array done, skipped, failed
 */
function pg_reseal_form_signatures($old_key, $new_key)
{
    // stamp_token is the last column the table was given.
    if (!pg_schema_has('form_signatures', 'seal') || !pg_schema_has('form_signatures', 'stamp_token')) {
        return array('done' => 0, 'skipped' => 0, 'failed' => 0);
    }

    return pg_reseal_signature_table('form_signatures', PG_RESEAL_FORM_SIGNATURE_COLUMNS, 'pg_signature_seal', $old_key, $new_key);
}

/**
 * Reads a signature table's records and writes their seals under the new key.
 *
 * Read a page at a time: a form's record holds its strokes, so a site with
 * years of signed forms would not fit in memory at once.
 *
 * @param string $table
 * @param string $columns the sealed columns, the id and the seal
 * @param string $seal    the function that computes a record's seal
 * @param string $old_key
 * @param string $new_key
 * @return array done, skipped, failed
 */
function pg_reseal_signature_table($table, $columns, $seal, $old_key, $new_key)
{
    $counts = array('done' => 0, 'skipped' => 0, 'failed' => 0);
    $page = 200;
    $after = 0;

    $write = function ($record, $value) use ($table) {
        if (!db_q("UPDATE " . $table . " SET seal = ? WHERE id = ? AND seal = ?", array((string) $value, (int) $record['id'], (string) $record['seal']))) {
            return false;
        }

        return max(0, (int) mysqli_affected_rows(db::$con));
    };

    $reread = function ($record) use ($table, $columns) {
        $result = db_q("SELECT " . $columns . " FROM " . $table . " WHERE id = ? LIMIT 1", array((int) $record['id']));

        if (!($result instanceof mysqli_result)) {
            return null;
        }

        $fresh = mysqli_fetch_assoc($result);
        mysqli_free_result($result);

        return is_array($fresh) ? $fresh : null;
    };

    do {
        $rows = db_q("SELECT " . $columns . " FROM " . $table . " WHERE seal <> '' AND id > ? ORDER BY id LIMIT " . $page, array($after));

        if (!($rows instanceof mysqli_result)) {
            error_log('Pinegrap: the key re-seal could not read ' . $table . '.seal');
            $counts['failed']++;

            return $counts;
        }

        $records = array();

        while ($row = mysqli_fetch_assoc($rows)) {
            $records[] = $row;
            $after = (int) $row['id'];
        }

        mysqli_free_result($rows);

        foreach (pg_reseal_erp_signature_records($records, $old_key, $new_key, $write, $reread, $seal) as $status => $count) {
            $counts[$status] += $count;
        }
    } while (count($records) === $page);

    return $counts;
}

/**
 * The config_text row that keeps where the daily re-seal stopped.
 */
if (!defined('PG_RESEAL_DAILY_STATE')) {
    define('PG_RESEAL_DAILY_STATE', 'reseal_daily');
}

/**
 * The most values the daily re-seal reads in one run.
 */
if (!defined('PG_RESEAL_DAILY_LIMIT')) {
    define('PG_RESEAL_DAILY_LIMIT', 300);
}

/**
 * A registry entry as the daily re-seal reads it: only the rows whose value
 * is not yet in the authenticated form. A JSON column with sealed values
 * inside is read whole, as its sealed values are inside the text.
 *
 * @param array $entry
 * @return array
 */
function pg_reseal_daily_entry(array $entry)
{
    if (!empty($entry['fields'])) {
        return $entry;
    }

    $entry['where'] = '(' . $entry['where'] . ") AND (" . (string) $entry['column'] . " NOT LIKE 'pgenc2:%')";

    return $entry;
}

/**
 * The daily re-seal's stored place, with its defaults.
 *
 * @param string $raw the config_text value
 * @return array entry (registry index), after (the last key read in that
 *               entry), resealed and failed (in this pass), day (the last
 *               run, Y-m-d), finished
 */
function pg_reseal_daily_state($raw)
{
    $state = array('entry' => 0, 'after' => '', 'resealed' => 0, 'failed' => 0, 'day' => '', 'finished' => false);
    $data = json_decode((string) $raw, true);

    if (!is_array($data)) {
        return $state;
    }

    return array(
        'entry'    => isset($data['entry']) ? max(0, (int) $data['entry']) : 0,
        'after'    => isset($data['after']) ? (string) $data['after'] : '',
        'resealed' => isset($data['resealed']) ? max(0, (int) $data['resealed']) : 0,
        'failed'   => isset($data['failed']) ? max(0, (int) $data['failed']) : 0,
        'day'      => isset($data['day']) ? (string) $data['day'] : '',
        'finished' => !empty($data['finished']),
    );
}

/**
 * Whether the daily re-seal runs today.
 *
 * @param array  $state pg_reseal_daily_state()
 * @param string $today Y-m-d
 * @return bool
 */
function pg_reseal_daily_due(array $state, $today)
{
    return empty($state['finished']) && ((string) $state['day'] !== (string) $today);
}

/**
 * The place after one read of an entry. A full page stays on the entry
 * after its last key; anything else moves to the next entry. Past the last
 * entry the pass ends: when it sealed nothing again and no write failed,
 * no place holds an older form that opens and the re-seal is finished;
 * otherwise the next pass starts from the first entry.
 *
 * @param array  $state    pg_reseal_daily_state()
 * @param int    $count    the registry's entries
 * @param bool   $full     whether the read filled its page
 * @param string $last_key the key of the last row read
 * @param array  $counts   status => count of this read
 * @return array the new state
 */
function pg_reseal_daily_advance(array $state, $count, $full, $last_key, array $counts)
{
    $state['resealed'] += isset($counts['done']) ? (int) $counts['done'] : 0;
    $state['failed'] += isset($counts['failed']) ? (int) $counts['failed'] : 0;

    if ($full) {
        $state['after'] = (string) $last_key;

        return $state;
    }

    $state['entry']++;
    $state['after'] = '';

    if ($state['entry'] < (int) $count) {
        return $state;
    }

    $state['finished'] = ($state['resealed'] === 0) && ($state['failed'] === 0);
    $state['entry'] = 0;
    $state['resealed'] = 0;
    $state['failed'] = 0;

    return $state;
}

/**
 * Once a day, seals again in the authenticated form what an older form
 * still holds, with the key unchanged: at most PG_RESEAL_DAILY_LIMIT values
 * a run, through the registry's entries in order, until a whole pass seals
 * nothing again. A value that does not open is left as it is. Each write
 * goes back only where the column still holds the value read, so a save in
 * between wins. Where it stopped is the config_text row
 * PG_RESEAL_DAILY_STATE; a run claims its day there first, so of two
 * overlapping runs only one reads.
 *
 * @param int|null $limit null is PG_RESEAL_DAILY_LIMIT
 * @return int the values sealed again
 */
function pg_reseal_daily($limit = null)
{
    // What a first key left to do comes before the daily share.
    pg_encryption_key_first_daily();

    $key = defined('ENCRYPTION_KEY') ? (string) ENCRYPTION_KEY : '';

    if (($key === '') || !function_exists('openssl_encrypt') || !pg_schema_has('config_text')) {
        return 0;
    }

    $raw = pg_config_text(PG_RESEAL_DAILY_STATE);
    $state = pg_reseal_daily_state($raw);
    $today = date('Y-m-d');

    if (!pg_reseal_daily_due($state, $today)) {
        return 0;
    }

    $state['day'] = $today;

    if (!pg_config_text_claim(PG_RESEAL_DAILY_STATE, $raw, json_encode($state))) {
        return 0;
    }

    $registry = pg_reseal_registry();
    $count = count($registry);
    $budget = ($limit === null) ? PG_RESEAL_DAILY_LIMIT : max(1, (int) $limit);
    $resealed = 0;

    if ($state['entry'] >= $count) {
        $state['entry'] = 0;
        $state['after'] = '';
    }

    while (($budget > 0) && !$state['finished']) {
        $entry = pg_reseal_daily_entry($registry[$state['entry']]);
        $table = (string) $entry['table'];
        $column = (string) $entry['column'];
        $row_key = isset($entry['key']) ? (string) $entry['key'] : '';
        $iv_column = !empty($entry['iv_column']) ? (string) $entry['iv_column'] : '';
        $counts = array();
        $read = 0;
        $last_key = '';
        $page = ($row_key !== '') ? $budget : 1;

        // The card cipher stops the request on a key over 32 characters.
        $readable = pg_schema_has($table, $column) && (($iv_column === '') || pg_schema_has($table, $iv_column))
            && !(($entry['kind'] === 'card') && (mb_strlen($key) > 32));

        if ($readable) {
            $sql = pg_reseal_select_sql($entry, ($row_key !== '') && ($state['after'] !== '') ? $row_key . ' > ?' : '')
                . (($row_key !== '') ? ' ORDER BY ' . $row_key : '') . ' LIMIT ' . (int) $page;
            $rows = db_q($sql, ($row_key !== '') && ($state['after'] !== '') ? array($state['after']) : array());

            if ($rows instanceof mysqli_result) {
                while ($row = mysqli_fetch_assoc($rows)) {
                    $read++;
                    $last_key = isset($row['reseal_key']) ? (string) $row['reseal_key'] : '';

                    foreach (pg_reseal_row($entry, $row, $key, $key, 'pg_reseal_write', 'pg_reseal_reread') as $status => $n) {
                        $counts[$status] = (isset($counts[$status]) ? $counts[$status] : 0) + $n;
                    }
                }

                mysqli_free_result($rows);
            } else {
                error_log('Pinegrap: the daily re-seal could not read ' . $table . '.' . $column);
                $counts['failed'] = 1;
            }
        }

        $budget -= max(1, $read);
        $resealed += isset($counts['done']) ? (int) $counts['done'] : 0;
        $before = $state['entry'];
        $state = pg_reseal_daily_advance($state, $count, ($row_key !== '') && ($read >= $page), $last_key, $counts);

        // A pass ends this run, so a value that does not open is read at
        // most once a day.
        if (($state['entry'] === 0) && ($before !== 0)) {
            break;
        }
    }

    pg_config_text_save(PG_RESEAL_DAILY_STATE, json_encode($state));

    return $resealed;
}

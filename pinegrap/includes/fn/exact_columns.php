<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The columns that have a character set and collation of their own, and the
 * conversion of a loaded dump to utf8mb4 that keeps them.
 *
 * Every other text column of the software is utf8mb4_unicode_ci. Identifiers,
 * token hashes and codes are ASCII, and names of an outside service compare
 * byte by byte (utf8mb4_bin); pg_exact_columns() is the one list of them.
 * tests/exact_columns_test.php compares it with includes/install/baseline.sql
 * and with the columns the migration steps create, so a step that adds such a
 * column adds its line here.
 *
 * Not loaded by functions.php: the installer (install/index.php) requires it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * The columns with a collation of their own, as an upgraded site has them.
 *
 * @return array table => array(column => collation)
 */
function pg_exact_columns()
{
    return array(
        'ai_fetch_daily' => array('id' => 'ascii_bin'),
        'ap_blocks' => array('value' => 'utf8mb4_bin'),
        'ap_followers' => array('actor_id' => 'utf8mb4_bin'),
        'ap_outbox' => array('inbox' => 'utf8mb4_bin'),
        'ap_reactions' => array('actor_id' => 'utf8mb4_bin'),
        'application_entries' => array('fix_token_hash' => 'ascii_bin'),
        'application_reviewers' => array('email' => 'utf8mb4_bin', 'token_hash' => 'ascii_bin'),
        'auth_tokens' => array('kind' => 'ascii_general_ci'),
        'comments' => array('remote_actor' => 'utf8mb4_bin', 'remote_id' => 'utf8mb4_bin'),
        'connect_accounts' => array('provider' => 'ascii_bin', 'external_id' => 'ascii_bin'),
        'connect_apps' => array('provider' => 'ascii_bin'),
        'content_review' => array('item_kind' => 'ascii_bin'),
        'customer_rhythm' => array('customer_key' => 'ascii_general_ci'),
        'erp_order_profit' => array('basis' => 'ascii_general_ci'),
        'event_tickets' => array('code_salt' => 'ascii_general_ci', 'code_hash' => 'ascii_general_ci'),
        'experiment_hourly' => array('id' => 'ascii_bin'),
        'feedback_responses' => array('person_hash' => 'ascii_bin', 'token_hash' => 'ascii_bin'),
        'file_translation' => array('language' => 'ascii_general_ci', 'doc_hash' => 'ascii_general_ci'),
        'lead_browsers' => array('key_hash' => 'ascii_bin'),
        'mail_bounces' => array('address' => 'utf8mb4_bin'),
        'marketplace_product_map' => array('remote_code' => 'utf8mb4_bin'),
        'marketplace_remote_products' => array('remote_code' => 'utf8mb4_bin'),
        'membership_activations' => array('token_hash' => 'ascii_bin', 'refuse_hash' => 'ascii_bin'),
        'not_found_log' => array('path_key' => 'ascii_bin'),
        'oauth_clients' => array('client_id' => 'ascii_bin'),
        'page_bundle' => array('status' => 'ascii_bin'),
        'page_bundle_item' => array('live_state' => 'ascii_bin', 'status' => 'ascii_bin', 'written_state' => 'ascii_bin'),
        'page_click_daily' => array('id' => 'ascii_bin', 'area' => 'ascii_bin', 'role' => 'ascii_bin', 'url' => 'utf8mb4_bin', 'label' => 'utf8mb4_bin'),
        'page_vitals_hourly' => array('id' => 'ascii_bin'),
        'prototype_comments' => array('node_id' => 'ascii_bin'),
        'prototype_links' => array('token_hash' => 'ascii_bin'),
        'prototype_verdicts' => array('verdict' => 'ascii_bin', 'fingerprint' => 'ascii_bin'),
        'security_finding' => array('kind' => 'ascii_bin', 'fingerprint' => 'ascii_bin'),
        'seo_search_daily' => array('row_key' => 'ascii_bin'),
        'site_push_subscription' => array('endpoint' => 'ascii_bin', 'endpoint_hash' => 'ascii_bin', 'p256dh' => 'ascii_bin', 'auth' => 'ascii_bin', 'service' => 'ascii_bin', 'secret_hash' => 'ascii_bin', 'language' => 'ascii_bin'),
        'site_search_daily' => array('id' => 'ascii_bin'),
        'user' => array('user_password' => 'ascii_general_ci', 'user_google_id' => 'ascii_general_ci'),
        'user_identities' => array('provider' => 'ascii_bin', 'subject' => 'ascii_bin'),
        'user_mfa' => array('totp_secret' => 'ascii_general_ci', 'pending_secret' => 'ascii_general_ci'),
        'user_mfa_recovery' => array('code_hash' => 'ascii_general_ci'),
        'user_passkeys' => array('credential_hash' => 'ascii_bin', 'credential_id' => 'ascii_bin', 'public_key' => 'ascii_general_ci', 'transports' => 'ascii_general_ci', 'aaguid' => 'ascii_general_ci', 'user_handle' => 'ascii_bin'),
        'volunteers' => array('link_hash' => 'ascii_bin'),
        'waiting_desks' => array('state' => 'ascii_general_ci'),
        'waiting_places' => array('status' => 'ascii_general_ci'),
        'waiting_tickets' => array('service' => 'ascii_general_ci', 'letter' => 'ascii_general_ci', 'state' => 'ascii_general_ci', 'source' => 'ascii_general_ci', 'phone' => 'ascii_general_ci', 'token_hash' => 'ascii_bin'),
        'whatsapp_inbox' => array('wamid' => 'ascii_general_ci'),
        'whatsapp_templates' => array('meta_id' => 'ascii_general_ci', 'name' => 'ascii_general_ci', 'language' => 'ascii_general_ci'),
        'ws_app_answers' => array('token' => 'ascii_general_ci'),
        'ws_approval_guests' => array('token_hash' => 'ascii_bin'),
        'ws_calendar_feeds' => array('token_hash' => 'ascii_bin'),
        'ws_call_signals' => array('kind' => 'ascii_general_ci'),
        'ws_mail_blocks' => array('value' => 'utf8mb4_bin'),
        'ws_note_sources' => array('external_id' => 'utf8mb4_bin'),
        'ws_reactions' => array('emoji' => 'utf8mb4_bin'),
        'ws_share_links' => array('token_hash' => 'ascii_general_ci'),
    );
}

/**
 * The character set a collation belongs to: "ascii" of "ascii_bin".
 *
 * @param string $collation
 * @return string
 */
function pg_exact_columns_charset($collation)
{
    return (string) strtok((string) $collation, '_');
}

/**
 * The collation a text column should have.
 *
 * A column of the software has the one of the list, else utf8mb4_unicode_ci.
 * A table that is not the software's (made by the site itself) keeps the
 * columns that are ASCII or utf8mb4_bin: whoever made them chose that, and an
 * upgrade never touches them either.
 *
 * @param string $table
 * @param string $column
 * @param string $collation what the column has now
 * @param bool   $own       the table is not the software's
 * @return string
 */
function pg_exact_columns_target($table, $column, $collation, $own = false)
{
    $exact = pg_exact_columns();

    if (isset($exact[$table][$column])) {
        return $exact[$table][$column];
    }

    if ($own && (($collation === 'utf8mb4_bin') || (pg_exact_columns_charset($collation) === 'ascii'))) {
        return $collation;
    }

    return 'utf8mb4_unicode_ci';
}

/**
 * A column's definition for MODIFY with another collation: its line of SHOW
 * CREATE TABLE, so the default, the comment and the rest stay as they are on
 * MySQL and MariaDB, which report a default differently elsewhere.
 *
 * With $grow a TEXT type takes the next size, as CONVERT TO CHARACTER SET
 * does when a character may need more bytes than before.
 *
 * No database access.
 *
 * @param string $create_table answer of SHOW CREATE TABLE
 * @param string $column
 * @param string $collation
 * @param bool   $grow
 * @return string '' when the column's line cannot be read
 */
function pg_exact_columns_definition($create_table, $column, $collation, $grow = false)
{
    $name = '`' . str_replace('`', '``', $column) . '`';

    // the type may hold quoted values: enum('a','it''s','(x)')
    $pattern = '/^\s+' . preg_quote($name, '/') . '\s+(\w+(?:\((?:[^()\']|\'(?:[^\'\\\\]|\\\\.|\'\')*\')*\))?)'
        . '(?:\s+CHARACTER SET \w+)?(?:\s+COLLATE \w+)?(.*?),?\s*$/m';

    if (preg_match($pattern, (string) $create_table, $match) !== 1) {
        return '';
    }

    $type = $match[1];

    if ($grow) {
        $larger = array('tinytext' => 'text', 'text' => 'mediumtext', 'mediumtext' => 'longtext');
        $type = isset($larger[strtolower($type)]) ? $larger[strtolower($type)] : $type;
    }

    return $name . ' ' . $type . ' CHARACTER SET ' . pg_exact_columns_charset($collation) . ' COLLATE ' . $collation . $match[2];
}

/**
 * The statement that gives a table's columns their collations, '' when the
 * table is right already.
 *
 * A table whose every column becomes utf8mb4_unicode_ci is converted as a
 * whole. CONVERT TO reaches every column and wins over a MODIFY beside it, so
 * a table with an exact column names each column it changes instead: in one
 * statement, hence one copy, and no unique key ever sees the exact column
 * under the looser comparison.
 *
 * No database access.
 *
 * @param string $table
 * @param string $table_collation the table's default now
 * @param array  $columns         text column => array(collation now, collation wanted)
 * @param string $create_table    answer of SHOW CREATE TABLE
 * @return string|null null when a column's definition cannot be read
 */
function pg_exact_columns_statement($table, $table_collation, array $columns, $create_table)
{
    $alter = 'ALTER TABLE `' . str_replace('`', '``', $table) . '` ';
    $default = 'DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci';
    $exact = false;
    $changes = array();

    foreach ($columns as $column => $collations) {

        list($now, $wanted) = $collations;

        $exact = $exact || ($wanted !== 'utf8mb4_unicode_ci');

        if ($now !== $wanted) {
            $changes[$column] = $collations;
        }
    }

    if (!$changes) {
        // the default alone is a change of the table's description, no copy
        return ($table_collation === 'utf8mb4_unicode_ci') ? '' : $alter . $default;
    }

    if (!$exact) {
        return $alter . 'CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci';
    }

    $modify = array();

    foreach ($changes as $column => $collations) {

        list($now, $wanted) = $collations;

        $grow = (pg_exact_columns_charset($wanted) === 'utf8mb4') && (pg_exact_columns_charset($now) !== 'utf8mb4');
        $definition = pg_exact_columns_definition($create_table, $column, $wanted, $grow);

        if ($definition === '') {
            return null;
        }

        $modify[] = 'MODIFY ' . $definition;
    }

    return $alter . implode(', ', $modify) . ', ' . $default;
}

/**
 * Whether every value of a column can be kept in ASCII. A character outside
 * ASCII takes more than one byte in UTF-8.
 *
 * @param string $table
 * @param string $column
 * @return bool
 */
function pg_exact_columns_is_ascii($table, $column)
{
    $table = '`' . str_replace('`', '``', $table) . '`';
    $column = '`' . str_replace('`', '``', $column) . '`';

    return (string) db_value(
        "SELECT 1 FROM $table
        WHERE LENGTH(CONVERT($column USING utf8mb4)) <> CHAR_LENGTH($column)
        LIMIT 1") !== '1';
}

/**
 * Brings the tables of a loaded dump to utf8mb4 and gives every column the
 * collation an upgraded site has.
 *
 * An old dump is utf8 or latin1; a backup of a site whose exact columns were
 * widened once gets them back. A table already right is not touched, because
 * on a large one a copy takes longer than a request may run. A column of the
 * list that holds a character outside ASCII stays utf8mb4, so no value is lost.
 *
 * @param array $software_tables every table the software creates
 * @return array the tables that were changed
 */
function pg_exact_columns_convert(array $software_tables)
{
    $changed = array();
    $tables = array();

    foreach ((array) db_items(
        "SELECT TABLE_NAME AS table_name, TABLE_COLLATION AS table_collation
        FROM information_schema.TABLES
        WHERE (TABLE_SCHEMA = DATABASE()) AND (TABLE_TYPE = 'BASE TABLE')
        ORDER BY TABLE_NAME") as $row) {

        $tables[$row['table_name']] = array('collation' => (string) $row['table_collation'], 'columns' => array());
    }

    foreach ((array) db_items(
        "SELECT TABLE_NAME AS table_name, COLUMN_NAME AS column_name, COLLATION_NAME AS collation_name
        FROM information_schema.COLUMNS
        WHERE (TABLE_SCHEMA = DATABASE()) AND (COLLATION_NAME IS NOT NULL)
        ORDER BY TABLE_NAME, ORDINAL_POSITION") as $row) {

        if (isset($tables[$row['table_name']])) {
            $tables[$row['table_name']]['columns'][$row['column_name']] = (string) $row['collation_name'];
        }
    }

    foreach ($tables as $table => $facts) {

        $table = (string) $table;
        $own = !in_array($table, $software_tables, true);
        $columns = array();

        foreach ($facts['columns'] as $column => $now) {

            $wanted = pg_exact_columns_target($table, (string) $column, $now, $own);

            if (($now !== $wanted) && (pg_exact_columns_charset($wanted) === 'ascii')
                && (pg_exact_columns_charset($now) !== 'ascii') && !pg_exact_columns_is_ascii($table, (string) $column)) {

                $wanted = 'utf8mb4_unicode_ci';
            }

            $columns[$column] = array($now, $wanted);
        }

        $statement = pg_exact_columns_statement($table, $facts['collation'], $columns, '');

        if ($statement === '') {
            continue;
        }

        if ($statement === null) {

            $create = mysqli_query(db::$con, 'SHOW CREATE TABLE `' . str_replace('`', '``', $table) . '`');
            $create = $create ? mysqli_fetch_row($create) : null;
            $statement = pg_exact_columns_statement($table, $facts['collation'], $columns, $create ? (string) $create[1] : '');

            if ($statement === null) {
                log_activity(lang(array('string' => 'The columns of the table {var:1} could not be read, so their character set was left as it is.', 'vars' => $table)));
                continue;
            }
        }

        db($statement);

        // MariaDB leaves the default of a table with only number columns as it
        // was after CONVERT TO, so it is set by itself.
        if (strpos($statement, ' CONVERT TO ') !== false) {
            db('ALTER TABLE `' . str_replace('`', '``', $table) . '` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        }

        $changed[] = $table;
    }

    return $changed;
}

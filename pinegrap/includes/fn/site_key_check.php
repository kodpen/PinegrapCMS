<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The encryption key of a site and its backups. data/config.php, which holds
 * the key, is in no backup: what the site sealed, and the marks its consent
 * log and audit trail hold in the place of an address, need the key of the
 * site the backup was taken from. A backup carries a check value of that key
 * (config_text row 'site_key_check'), written right before the database is
 * dumped, and the installation screen compares the key it is given with it
 * before the loaded tables take the place of anything.
 *
 * Loaded where it is needed (require_once), not by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

if (!defined('PG_SITE_KEY_CHECK_ROW')) {
    define('PG_SITE_KEY_CHECK_ROW', 'site_key_check');
}

// A key written by hand can be short: each guess against a backup costs this
// many rounds. A stored value keeps the count it was made with.
if (!defined('PG_SITE_KEY_CHECK_ROUNDS')) {
    define('PG_SITE_KEY_CHECK_ROUNDS', 300000);
}

/**
 * The check value of a key: "v1:<rounds>:<salt>:<hash>". Its label is used
 * for nothing else, so the value is no mark and no token of the site. Pure
 * but for the random salt.
 *
 * @param string      $key
 * @param int         $rounds
 * @param string|null $salt   hex, null for a new one
 * @return string '' for no key
 */
function pg_site_key_check_make($key, $rounds = PG_SITE_KEY_CHECK_ROUNDS, $salt = null)
{
    if ((string) $key === '') {
        return '';
    }

    $salt = ($salt === null) ? bin2hex(random_bytes(16)) : (string) $salt;

    return 'v1:' . (int) $rounds . ':' . $salt . ':' . hash_pbkdf2('sha256', (string) $key, 'pinegrap-site-key-check-v1|' . $salt, max(1, (int) $rounds), 64);
}

/**
 * Whether a key is the one a check value was made of. Pure.
 *
 * @param string $check
 * @param string $key
 * @return bool|null null when the value cannot be read: a backup from before
 *                   it, or a form this version does not know
 */
function pg_site_key_check_matches($check, $key)
{
    // The count comes from the backup: one past any this software writes
    // would keep the request busy instead of answering.
    if ((preg_match('/^v1:([1-9][0-9]{0,6}):([a-f0-9]{32}):[a-f0-9]{64}$/D', (string) $check, $part) !== 1) || ((int) $part[1] > 2000000)) {
        return null;
    }

    return ((string) $key !== '') && hash_equals((string) $check, pg_site_key_check_make($key, (int) $part[1], $part[2]));
}

/**
 * Writes the check value of the site's key, called right before the table it
 * stands in is dumped. A value that is right stays; a site without a key of
 * its own has none. A backup never fails over it.
 *
 * @return void
 */
function pg_site_key_check_renew()
{
    if (!function_exists('pg_config_text_save') || !pg_schema_has('config_text')) {
        return;
    }

    $key = pg_encryption_key_own();
    $check = (string) db_value("SELECT value FROM config_text WHERE name = '" . PG_SITE_KEY_CHECK_ROW . "'");

    if (($key === '') ? ($check !== '') : (pg_site_key_check_matches($check, $key) !== true)) {
        pg_config_text_save(PG_SITE_KEY_CHECK_ROW, pg_site_key_check_make($key));
    }
}

/**
 * What a key is to the site some tables belong to: its check value decides,
 * and where there is none, the values sealed in the authenticated form, which
 * open with the right key alone. An older sealed form tells nothing for sure.
 * Pure.
 *
 * @param string   $check
 * @param string[] $sealed
 * @param string   $key
 * @return string 'same', 'other' or 'unknown'
 */
function pg_site_key_verdict($check, array $sealed, $key)
{
    $matches = pg_site_key_check_matches($check, $key);

    if ($matches !== null) {
        return $matches ? 'same' : 'other';
    }

    $verdict = 'unknown';

    foreach ($sealed as $value) {
        if (!pg_sealed_value_is_sealed($value)) {
            continue;
        }

        if (pg_sealed_value_open($value, $key) !== null) {
            return 'same';
        }

        $verdict = 'other';
    }

    return $verdict;
}

/**
 * pg_site_key_verdict() of the tables of a restore.
 *
 * @param string   $prefix  pg_restore_prefix_new() before the swap, '' after
 * @param string[] $tables  the tables there are under it, without the prefix
 * @param string   $key
 * @return string 'same', 'other' or 'unknown'
 */
function pg_site_key_of_tables($prefix, array $tables, $key)
{
    $check = in_array('config_text', $tables, true)
        ? (string) db_value("SELECT value FROM `" . $prefix . "config_text` WHERE name = '" . PG_SITE_KEY_CHECK_ROW . "'")
        : '';

    return pg_site_key_verdict($check, ($check === '') ? _pg_site_key_sealed($prefix, $tables) : array(), $key);
}

/**
 * A few values of the tables sealed in the authenticated form, as they stand.
 *
 * @param string   $prefix
 * @param string[] $tables
 * @return string[]
 */
function _pg_site_key_sealed($prefix, array $tables)
{
    $sealed = array();
    $columns = array();

    foreach (pg_reseal_registry() as $entry) {
        if (!empty($entry['fields']) || !in_array($entry['table'], $tables, true)) {
            continue;
        }

        if (!isset($columns[$entry['table']])) {
            $columns[$entry['table']] = (array) db_values("SHOW COLUMNS FROM `" . $prefix . $entry['table'] . "`");
        }

        // An older backup lacks some of the columns.
        if (!in_array($entry['column'], $columns[$entry['table']], true)) {
            continue;
        }

        $value = (string) db_value("SELECT `" . $entry['column'] . "` FROM `" . $prefix . $entry['table'] . "` WHERE `" . $entry['column'] . "` LIKE 'pgenc2:%' LIMIT 1");

        if ($value !== '') {
            $sealed[] = $value;
        }

        if (count($sealed) >= 5) {
            break;
        }
    }

    return $sealed;
}

/**
 * The key given on the installation screen, '' for none. Read from the post
 * alone: it goes into no session, no state file and no text.
 *
 * @param array  $post
 * @param string $own  the key data/config.php has already: it stays
 * @return string
 */
function pg_site_key_posted(array $post, $own)
{
    $given = $post['backup_site_key'] ?? '';

    return (((string) $own === '') && is_string($given)) ? trim($given) : '';
}

/**
 * Whether the restored site goes on without the key its backup needs. A key
 * that could not be checked is taken as the right one: the one given, and the
 * one a server keeps when a backup of its own from before the check value is
 * put back. Pure.
 *
 * @param string $given
 * @param string $own
 * @param string $verdict pg_site_key_of_tables() of the one of the two there is
 * @return bool
 */
function pg_site_key_missing($given, $own, $verdict)
{
    if (((string) $given === '') && ((string) $own === '')) {
        return true;
    }

    return $verdict === 'other';
}

/**
 * What a key given for a backup is refused with, '' when it is taken.
 *
 * @param string $key
 * @param string $verdict pg_site_key_of_tables()
 * @return string
 */
function pg_site_key_refusal($key, $verdict)
{
    if ($key === '') {
        return '';
    }

    if (!pg_encryption_key_is_own($key)) {
        return lang('This is the key every copy of the software ships with, not one of a site. Leave the field empty to go on without a key.');
    }

    return ($verdict === 'other')
        ? lang('This is not the encryption key of the site the backup was taken from. Look at the ENCRYPTION_KEY line in that site\'s data/config.php and try again, or leave the field empty to go on without the key.')
        : '';
}

/**
 * What the site that was put in place cannot do without the key of the one
 * its backup was taken from, for the last screen.
 *
 * @param int   $two_step people whose codes come from an authenticator app
 * @param array $lost     pg_site_key_lost()
 * @return string[]
 */
function pg_site_key_missing_lines($two_step = 0, array $lost = array())
{
    $lines = array(
        lang('The encryption key of the site the backup was taken from is not on this server, so the passwords and keys stored in it (mail, payments, connected accounts, two-step sign-in) cannot be read here. Enter them again on their settings screens.'),
        lang('The marketing refusals and erasures of people who are no longer in the contacts cannot be recognised either. Before you import contacts or send a campaign, check the list yourself: an import can reach those people again.'),
        lang('If you still have the key (the ENCRYPTION_KEY line in the old site\'s data/config.php), restore the backup once more on a server whose data/config.php has no key yet, and give it there.'),
    );

    // They cannot reach a settings screen to enter anything again.
    if ((int) $two_step > 0) {
        array_splice($lines, 1, 0, array(lang(array('string' => '{var:1} person(s) sign in with codes from an authenticator app, which cannot be checked here. Each signs in with a recovery code and sets the app up again, or an administrator resets two-step verification on the person\'s user screen. If you are one of them and have no recovery code, restore the backup with the key.', 'vars' => array(pg_format_number((int) $two_step, 0))))));
    }

    return array_merge($lines, pg_site_key_lost_lines($lost));
}

/**
 * When the site was put in place without the key its values were sealed with,
 * as a time: a seal from before it proves nothing here, and is no sign of a
 * change either.
 */
if (!defined('PG_SITE_KEY_LOST_ROW')) {
    define('PG_SITE_KEY_LOST_ROW', 'site_key_lost_at');
}

/**
 * What was made with the key that is gone and only its mark is kept, so
 * nobody can enter it again on a screen: counted for the last screen.
 *
 * @return array 'marks' => label => count, 'links' => kind => count
 *               (pg_encryption_key_link_counts()), 'signatures' => int,
 *               'tickets' => bool the event tickets got a new key
 */
function pg_site_key_lost()
{
    $counts = pg_encryption_key_reset_counts(array('config' => array()) + pg_encryption_key_reset_source());
    $labels = pg_encryption_key_reset_labels();
    $marks = array();

    foreach (array('api_apps', 'oauth_clients', 'devices', 'storefront', 'personal_calendars', 'ebay_deletion') as $area) {
        if (!empty($counts[$area])) {
            $marks[$labels[$area]] = $counts[$area];
        }
    }

    $rows = function ($table, $column, $where) {
        return pg_schema_has($table, $column) ? (int) db_value('SELECT COUNT(*) FROM ' . $table . ' WHERE ' . $where) : 0;
    };

    $flows = $rows('config_text', 'value', "name LIKE 'ws\\_flow\\_web\\_%' AND value LIKE '%:%'");

    if ($flows > 0) {
        $marks[lang('Web addresses that start a flow')] = $flows;
    }

    return array(
        'marks'      => $marks,
        'links'      => pg_encryption_key_link_counts(time()),
        'signatures' => $rows('form_signatures', 'seal', "seal <> ''") + $rows('erp_signatures', 'seal', "seal <> ''"),
        'tickets'    => $rows('event_tickets', 'id', '1') > 0,
    );
}

/**
 * pg_site_key_lost() in sentences, only for what the site has. Pure but for
 * lang().
 *
 * @param array $lost
 * @return string[]
 */
function pg_site_key_lost_lines(array $lost)
{
    $lines = array();

    if (!empty($lost['marks'])) {
        $parts = array();

        foreach ($lost['marks'] as $label => $count) {
            $parts[] = $label . ' (' . pg_format_number((int) $count, 0) . ')';
        }

        $lines[] = lang(array('string' => 'These were made with the old key and no longer work: {var:1}. Make a new secret or address for each on its own screen; devices and shoppers sign in again.', 'vars' => array(implode(', ', $parts))));
    }

    $links = pg_encryption_key_link_text(isset($lost['links']) ? (array) $lost['links'] : array());

    if ($links !== '') {
        $lines[] = $links . ' ' . lang('The next message to each person carries a link that works.');
    }

    if (!empty($lost['signatures'])) {
        $lines[] = lang(array('string' => '{var:1} signature(s) on forms and quotes were sealed with the old key, so this site can no longer show that their records are unchanged. Keep the old site\'s data/config.php as long as you need them as proof.', 'vars' => array(pg_format_number((int) $lost['signatures'], 0))));
    }

    if (!empty($lost['tickets'])) {
        $lines[] = lang('Event tickets already given are still accepted at the door, but their page no longer shows the code to scan. New orders get tickets as before.');
    }

    return $lines;
}

/**
 * Puts right what a site without its earlier key can put right by itself, once
 * its versions are done: the links written from now on open, completed orders
 * give tickets again, and a seal made with the earlier key is known as such.
 *
 * @param string   $key the site's key as config.php holds it: the request that
 *                      wrote it may still run with another
 * @param int|null $now
 * @return bool
 */
function pg_site_key_lost_mend($key, $now = null)
{
    $key = (string) $key;

    if (!pg_encryption_key_is_own($key)) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_tickets.php');

    $done = pg_encryption_key_links_remake('', $key);

    if (pg_config_text(PG_EVENT_TICKETS_KEY_SETTING) !== '') {
        $done = pg_event_tickets_key_make(true, $key) && $done;
    }

    return pg_config_text_save(PG_SITE_KEY_LOST_ROW, (string) (($now === null) ? time() : (int) $now)) && $done;
}

/**
 * Whether a seal that does not check was made before the site lost its key, so
 * that it says nothing about the record.
 *
 * @param int         $sealed_at
 * @param string|null $lost_at the stored row, null reads it
 * @return bool
 */
function pg_site_key_seal_unknown($sealed_at, $lost_at = null)
{
    $lost_at = ($lost_at === null) ? pg_config_text(PG_SITE_KEY_LOST_ROW) : (string) $lost_at;

    return ctype_digit($lost_at) && ((int) $sealed_at > 0) && ((int) $sealed_at <= (int) $lost_at);
}

/**
 * The key's field under the backups on the installation screen, hidden while
 * no backup is chosen.
 *
 * @param bool $shown
 * @return string
 */
function pg_site_key_field_html($shown)
{
    return '<div id="pg_backup_key_row" class="mt-3' . ($shown ? '' : ' d-none') . '">'
        . pg_install_ui_field(
            lang('Encryption key of the site the backup was taken from'),
            pg_install_ui_password('<input type="password" name="backup_site_key" id="backup_site_key" value="" autocomplete="off" spellcheck="false" aria-describedby="backup_site_key_help backup_site_key_error">'),
            'backup_site_key',
            lang('It is the ENCRYPTION_KEY line in that site\'s data/config.php. A backup does not hold it. Without the key the site comes back, but not what the key keeps: stored passwords and keys, and the marketing refusals of people who are no longer in the contacts.')
        )
        . '</div>';
}

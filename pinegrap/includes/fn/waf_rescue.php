<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Firewall self-rescue and self-lockout guards: the block entries of a
 * Settings save that would shut the operator out, and the command-line
 * waf_unban.php that lifts a ban from the server when the panel cannot be
 * reached.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A module of functions.php. The matching itself is waf.php's
// (waf_ip_matches(), waf_valid_ip_pattern()), so a pattern judged here is
// judged the same way at request time and by the ban shield.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * The block entries that cover this address, unless an allow entry does.
 *
 * Settings › Firewall refuses a save with such an entry: the IP list applies
 * in every mode and in the ban shield, never expires and the Release button
 * lifts only automatic bans, so a mistyped range or a 0.0.0.0/0 left from a
 * test shuts the operator out of the screen that would undo it. The allow
 * list wins at request time, so an allow entry covering the address makes
 * the save safe. Entries that are not patterns are skipped: the save drops
 * them anyway.
 *
 * @param string $ip    the operator's address (waf_client_ip())
 * @param array  $block block entries as submitted
 * @param array  $allow allow entries as submitted
 * @return array the covering block entries, trimmed, in submitted order
 */
function pg_waf_own_address_blocks($ip, array $block, array $allow)
{
    $ip = trim((string) $ip);

    if (!waf_is_ip($ip)) {
        return array();
    }

    foreach ($allow as $entry) {
        $entry = trim((string) $entry);

        if (($entry !== '') && waf_valid_ip_pattern($entry) && waf_ip_matches($ip, $entry)) {
            return array();
        }
    }

    $covering = array();

    foreach ($block as $entry) {
        $entry = trim((string) $entry);

        if (($entry !== '') && waf_valid_ip_pattern($entry) && waf_ip_matches($ip, $entry)) {
            $covering[] = $entry;
        }
    }

    return $covering;
}

/**
 * The addresses a Settings › Firewall save is judged by: the one this request
 * comes from (waf_client_ip(), under the stored Trusted Proxies) and the one
 * the next request will come from, under the list as the save stores it.
 * Listing a proxy turns the next request's address from the proxy into the
 * visitor behind it, and removing one turns it back, so a block entry that
 * misses this request's address can still shut the operator out.
 *
 * @param string      $current the address this request comes from
 * @param array       $server  the request's server variables ($_SERVER)
 * @param string|null $proxies the Trusted Proxies list as the save stores it
 *                             (waf_proxy_list_on_save()); null when the save
 *                             does not write the list
 * @return array distinct addresses in one written form, the current first
 */
function pg_waf_save_own_addresses($current, array $server, $proxies)
{
    $addresses = array();

    $current = waf_ip_normalize(trim((string) $current));

    if ($current !== '') {
        $addresses[] = $current;
    }

    if ($proxies !== null) {
        $next = waf_ip_normalize(trim(waf_client_ip_resolve_with($server, (string) $proxies)));

        if (($next !== '') && !in_array($next, $addresses, true)) {
            $addresses[] = $next;
        }
    }

    return $addresses;
}

/**
 * The first of the operator's addresses a block entry covers, with the
 * covering entries (pg_waf_own_address_blocks()), for the save's refusal.
 *
 * @param array $addresses pg_waf_save_own_addresses() result
 * @param array $block     block entries as submitted
 * @param array $allow     allow entries as submitted
 * @return array array('ip' => string, 'entries' => array), or an empty array
 *               when the save is safe
 */
function pg_waf_own_address_refusal(array $addresses, array $block, array $allow)
{
    foreach ($addresses as $ip) {
        $entries = pg_waf_own_address_blocks($ip, $block, $allow);

        if ($entries) {
            return array('ip' => (string) $ip, 'entries' => $entries);
        }
    }

    return array();
}

/**
 * The arguments of waf_unban.php, without the script name.
 *
 * One address lifts every block row covering it; one range or wildcard lifts
 * the row that names it; --all lifts every automatic ban.
 *
 * @param array $args
 * @return array|null array('mode' => address|entry|all, 'target' => string),
 *                    or null for the usage text
 */
function pg_waf_unban_parse_args(array $args)
{
    if (count($args) !== 1) {
        return null;
    }

    $arg = trim((string) reset($args));

    if ($arg === '--all') {
        return array('mode' => 'all', 'target' => '');
    }

    // In its one written form, the form the offence counters are keyed on:
    // an IPv4 visitor copied as ::ffff:a.b.c.d had its counters left behind.
    if (waf_is_ip($arg)) {
        return array('mode' => 'address', 'target' => waf_ip_normalize($arg));
    }

    if (waf_valid_ip_pattern($arg)) {
        return array('mode' => 'entry', 'target' => $arg);
    }

    return null;
}

/**
 * The same entry written another way: a range compares the network its base
 * and prefix name (the base masked to the prefix, an IPv4-mapped range as the
 * IPv4 range it covers), anything else its lower-case text. An automatic ban
 * on a /64 is stored with a zero host part, and an operator who copies their
 * own address and adds /64 names the same row.
 */
function pg_waf_unban_entry_key($entry)
{
    $entry = strtolower(trim((string) $entry));
    $parts = explode('/', $entry, 2);

    if ((count($parts) !== 2) || !preg_match('/^\s*\d+\s*$/', $parts[1])) {
        return $entry;
    }

    $raw = @inet_pton(trim($parts[0]));

    if ($raw === false) {
        return $entry;
    }

    $bits = (int) trim($parts[1]);
    $packed = waf_ip_unmap($raw);

    if ($packed !== $raw) {
        if ($bits < 96) {
            $packed = $raw;
        } else {
            $bits -= 96;
        }
    }

    $bits = min($bits, strlen($packed) * 8);
    $network = '';

    for ($i = 0; $i < strlen($packed); $i++) {
        $keep = max(0, min(8, $bits - ($i * 8)));
        $network .= chr(ord($packed[$i]) & ((0xFF << (8 - $keep)) & 0xFF));
    }

    return bin2hex($network) . '/' . $bits;
}

/**
 * The entries of an IP list field as the Settings save stores them and the
 * own-address guard reads them: split on line breaks, commas and semicolons,
 * trimmed, empty ones left out, and a range written without spaces around
 * its slash. The ban mirror splits a line on spaces, so "203.0.113.0 / 24"
 * was enforced by the firewall as the range but by the mirror as the single
 * address 203.0.113.0.
 *
 * @param mixed $submitted the posted field; anything but a string is empty
 * @return array
 */
function pg_waf_list_entries($submitted)
{
    if (!is_string($submitted)) {
        return array();
    }

    $entries = array();

    foreach (preg_split('/[\r\n,;]+/', $submitted) as $entry) {
        $entry = preg_replace('/\s*\/\s*/', '/', trim($entry));

        if ($entry !== '') {
            $entries[] = $entry;
        }
    }

    return $entries;
}

/**
 * The block rows waf_unban.php removes.
 *
 * An address lifts manual rows too: the operator who runs it is shut out,
 * and a manual range covering their own address is one of the ways that
 * happens (the Settings guard refuses it only from then on).
 *
 * --all lifts the automatic bans in force only: an expired automatic row
 * shuts nobody out and is the memory waf_auto_ban() climbs the ban ladder
 * from; waf_sweep() removes it when its retention ends.
 *
 * @param array    $rows   block rows, each with ip_address, source and
 *                         expires_at (0 is a ban without end)
 * @param array    $parsed pg_waf_unban_parse_args() result
 * @param int|null $now    the time a ban in force is measured at
 * @return array the rows to remove, in the given order
 */
function pg_waf_unban_rows(array $rows, array $parsed, $now = null)
{
    $now = ($now === null) ? time() : (int) $now;

    $remove = array();

    foreach ($rows as $row) {
        $entry = (string) $row['ip_address'];

        if ($parsed['mode'] === 'all') {
            $expires = isset($row['expires_at']) ? (int) $row['expires_at'] : 0;
            $hit = ($row['source'] === 'auto') && (($expires === 0) || ($expires > $now));
        } elseif ($parsed['mode'] === 'address') {
            $hit = waf_ip_matches($parsed['target'], $entry);
        } else {
            $hit = (pg_waf_unban_entry_key($entry) === pg_waf_unban_entry_key($parsed['target']));
        }

        if ($hit) {
            $remove[] = $row;
        }
    }

    return $remove;
}

/**
 * The command that lifts a ban from the server, as the ban e-mail and the
 * usage text name it. Run from the software directory.
 */
function pg_waf_unban_command($target)
{
    return 'php waf_unban.php ' . $target;
}

/**
 * The statement that deletes one row pg_waf_unban_rows() picked: its entry
 * and its source. The unique key is entry, list and source, so a
 * hand-written block row and an automatic ban can name the same address;
 * deleted by the entry alone, --all (automatic bans only) took the
 * hand-written row with it.
 *
 * @param array $row        a block row with ip_address and source
 * @param bool  $has_source whether the list columns exist
 * @return array array(query, values) for db_q()
 */
function pg_waf_unban_delete(array $row, $has_source)
{
    if (!$has_source) {
        return array("DELETE FROM banned_ip_addresses WHERE ip_address = ?", array((string) $row['ip_address']));
    }

    return array(
        "DELETE FROM banned_ip_addresses WHERE ip_address = ? AND list_type = 'block' AND source = ?",
        array((string) $row['ip_address'], (string) $row['source']),
    );
}

/**
 * Lift the bans pg_waf_unban_rows() picks: the rows, the offence buckets
 * that earned them (or the next refusal puts the ban straight back) and the
 * ban shield's block lines, rewritten now rather than at its next refresh.
 *
 * @param array $parsed pg_waf_unban_parse_args() result
 * @return array|false the removed rows, or false without the table
 */
function pg_waf_unban(array $parsed)
{
    $has_source = waf_table_has_column('banned_ip_addresses', 'source');

    $result = mysqli_query(
        db::$con,
        $has_source
            ? "SELECT ip_address, source, expires_at FROM banned_ip_addresses WHERE list_type = 'block'"
            : "SELECT ip_address, 'manual' AS source, 0 AS expires_at FROM banned_ip_addresses"
    );

    if (!$result) {
        return false;
    }

    $removed = pg_waf_unban_rows(mysqli_fetch_items($result), $parsed);

    foreach ($removed as $row) {
        $delete = pg_waf_unban_delete($row, $has_source);

        db_q($delete[0], $delete[1]);

        waf_offence_clear($row['ip_address']);
    }

    if ($parsed['mode'] === 'address') {
        waf_offence_clear($parsed['target']);
    }

    waf_ip_lists(true);
    waf_ban_shield_refresh(true);

    return $removed;
}

/**
 * Rewrite the ban mirror after a Settings › Firewall save, from the row and
 * the lists as just saved. waf_config() is read again (the request began
 * with the old row, and WAF_ENABLED with it), so the mirror's mode, proxies
 * and log switch are the saved ones.
 */
function pg_waf_save_refresh_mirror()
{
    if (!function_exists('waf_ban_shield_refresh')) {
        return;
    }

    waf_config(null, false, true);
    waf_ip_lists(true);
    waf_ban_shield_refresh(true);
}

/**
 * Release one automatic ban: the row, the offences that earned it (or the
 * next refusal puts it straight back) and the mirror's block line, rewritten
 * now rather than within five minutes. Hand-written entries are not touched:
 * they belong to the Banned IP Addresses field.
 *
 * @param string $ip the ban's stored entry
 * @return bool false when no automatic ban on it was found
 */
function pg_waf_release_auto_ban($ip)
{
    $ip = trim((string) $ip);

    if (($ip === '') || !waf_table_has_column('banned_ip_addresses', 'source')) {
        return false;
    }

    db_q(
        "DELETE FROM banned_ip_addresses
         WHERE ip_address = ? AND source = 'auto'",
        array($ip)
    ) or output_error(lang('Query failed.'));

    // Nothing deleted: the ban ran out while the screen was open, another
    // admin released it, or the form was sent twice.
    if (mysqli_affected_rows(db::$con) < 1) {
        return false;
    }

    waf_ip_lists(true);
    waf_ban_shield_refresh(true);
    waf_offence_clear($ip);

    return true;
}

/**
 * Where a Release form goes back to: Settings › Firewall when it was sent
 * from there, otherwise the firewall log it came from.
 *
 * @param array  $post     the posted fields
 * @param string $list_url the firewall log address the form was posted to
 * @return string
 */
function pg_waf_release_return(array $post, $list_url)
{
    if (isset($post['release_return']) && ($post['release_return'] === 'settings')) {
        return 'settings_firewall.php#pgset-iplists';
    }

    return (string) $list_url;
}

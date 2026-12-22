<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A site moved to a new address: a new Hostname in Site Settings > General,
 * or a backup restored on another address. The addresses the site itself
 * wrote into e-mail campaigns waiting to be sent follow it; what else holds
 * the old address is counted, for the screen to say.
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
 * Whether the site's address changed. A site that had no address yet, and
 * one whose Hostname was cleared, moved nowhere. Pure.
 *
 * @param string $old_host
 * @param string $new_host
 * @param string $old_path
 * @param string $new_path
 * @return bool
 */
function pg_address_move_moved($old_host, $new_host, $old_path = '/', $new_path = '/')
{
    if (((string) $old_host === '') || ((string) $new_host === '')) {
        return false;
    }

    return (strtolower($old_host) !== strtolower($new_host))
        || (pg_address_move_path($old_path) !== pg_address_move_path($new_path));
}

/**
 * A stored folder with a slash at both ends; none stored is the root. Pure.
 *
 * @param string $path
 * @return string
 */
function pg_address_move_path($path)
{
    $path = trim((string) $path, '/');

    return ($path === '') ? '/' : '/' . $path . '/';
}

/**
 * A text with every address of the old site turned into the new one: http,
 * https and scheme-less addresses, and addresses inside another address's
 * query (percent-encoded). Another host that only begins or ends like the old
 * one, and the old one on another port, stay. Pure.
 *
 * @param string $text
 * @param string $old_host  with its port, when it has one
 * @param string $old_path  the folder the site is in
 * @param string $new_site  scheme and host, no slash at the end
 * @param string $new_path
 * @return string
 */
function pg_address_move_text($text, $old_host, $old_path, $new_site, $new_path)
{
    if ((string) $old_host === '') {
        return $text;
    }

    $old_path = pg_address_move_path($old_path);
    $new_path = pg_address_move_path($new_path);

    foreach (array(false, true) as $encoded) {
        $slash = $encoded ? '%2F' : '/';
        $colon = $encoded ? '%3A' : ':';
        $host = $encoded ? rawurlencode($old_host) : $old_host;
        $from = $encoded ? rawurlencode($old_path) : $old_path;
        $to = $encoded ? rawurlencode($new_path) : $new_path;
        $site = $encoded ? rawurlencode($new_site) : (string) $new_site;

        // The host ends where nothing a host or a port is made of follows; a
        // full stop ends it only when no further label comes after it.
        $pattern = '~(?<![A-Za-z0-9:%/])(https?' . $colon . ')?' . $slash . $slash . preg_quote($host, '~')
            . '(?![A-Za-z0-9-]|' . $colon . '[0-9]|\.[A-Za-z0-9])'
            . '(' . preg_quote($from, '~') . ')?~i';

        // In a query the address follows "=", which the look-behind allows;
        // an encoded address may also follow another encoded character.
        if ($encoded) {
            $pattern = str_replace('(?<![A-Za-z0-9:%/])', '', $pattern);
        }

        $changed = preg_replace_callback($pattern, function ($match) use ($site, $colon, $to) {
            $base = ($match[1] === '') ? substr($site, strpos($site, $colon) + strlen($colon)) : $site;

            return $base . (empty($match[2]) ? '' : $to);
        }, $text);

        // A text PCRE gives up on stays as it was.
        if ($changed !== null) {
            $text = $changed;
        }
    }

    return $text;
}

/**
 * Turns the addresses in the campaigns not sent yet into the new ones. A
 * campaign's body is stored ready to send, its base address, pictures, "view
 * on our site" and unsubscribe links written out in full when it is created,
 * so one waiting while the site moves would mail the old address. A sent
 * campaign is the record of what was mailed and stays.
 *
 * @param string $old_host
 * @param string $old_path
 * @param string $new_site  scheme and host
 * @param string $new_path
 * @return int the campaigns changed
 */
function pg_address_move_campaigns($old_host, $old_path, $new_site, $new_path)
{
    $changed = 0;
    $ids = db_q("SELECT id FROM email_campaigns WHERE (status <> 'complete') AND (body LIKE ?)",
        array('%' . addcslashes((string) $old_host, '\\%_') . '%'));

    // One body at a time: a long list of campaigns is not held in memory.
    while ($ids && ($row = mysqli_fetch_assoc($ids))) {
        $found = db_q("SELECT body FROM email_campaigns WHERE id = ?", array((int) $row['id']));
        $campaign = $found ? mysqli_fetch_assoc($found) : null;

        if (!is_array($campaign)) {
            continue;
        }

        $body = pg_address_move_text($campaign['body'], $old_host, $old_path, $new_site, $new_path);

        if (($body !== $campaign['body'])
            && db_q("UPDATE email_campaigns SET body = ? WHERE id = ?", array($body, (int) $row['id']))) {
            $changed++;
        }
    }

    return $changed;
}

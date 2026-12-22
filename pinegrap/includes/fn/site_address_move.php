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

/**
 * Where people write addresses, and the label each place has in the panel.
 * 'replace' are places Find & Replace changes, read with its conditions, so
 * that both count the same rows; the others are opened one by one: it changes
 * a design's words, not the addresses of its links. What is in the Recycle
 * Bin is left out.
 *
 * @return array of array(tables, condition, columns, label, group)
 */
function pg_address_move_places()
{
    $page_live = '1' . pg_pages_bin_sql(pg_recycle_bin_folder_ids(), false);
    $catalog = array('short_description', 'full_description', 'details');

    return array(
        array('pregion INNER JOIN page ON pregion.pregion_page = page.page_id', $page_live . ' AND ' . pg_page_region_read_sql(), array('pregion_content'), lang('Page Regions'), 'replace'),
        array('cregion', pg_common_region_not_converted_sql(), array('cregion_content'), lang('Common Regions'), 'replace'),
        array('dregion', '1', array('dregion_code'), lang('Dynamic Regions'), 'replace'),
        array('products', '1' . pg_catalog_bin_live_sql('products'), $catalog, lang('Products'), 'replace'),
        array('product_groups', '1' . pg_catalog_bin_live_sql('product_groups'), $catalog, lang('Product Groups'), 'replace'),
        array('ads', '1', array('content', 'caption'), lang('Ads'), 'replace'),
        array('page', $page_live, array('page_tree_json', 'canonical_url'), lang('Pages'), 'open'),
        array('style', pg_tree_search_design_where(pg_pages_bin_sql(pg_recycle_bin_folder_ids(), false)), array('style_tree_json'), lang('Visual Designs'), 'open'),
        array('shared_components', '1', array('tree_json'), lang('Shared Components'), 'open'),
        array('menu_items', '1', array('link_url'), lang('Menu Items'), 'open'),
        array('short_links', "recycled = '0'", array('url'), lang('Short Links'), 'open'),
        array('auto_dialogs', '1', array('url', 'content'), lang('Auto Dialogs'), 'open'),
        array('email_campaign_profiles', '1', array('body'), lang('Campaign Profiles'), 'open'),
        array('config', '1', array('additional_sitemap_content', 'additional_robots_content', 'custom_jsonld'), lang('SEO settings'), 'open'),
    );
}

/**
 * The condition that finds an address of the old host in a column: the host
 * right after a slash, which a design's JSON writes as "\/\/host". Pure.
 *
 * @param string[] $columns
 * @param string   $old_host
 * @return array the condition, its values
 */
function pg_address_move_where($columns, $old_host)
{
    $like = '%/' . addcslashes((string) $old_host, '\\%_') . '%';
    // The same end of the host as pg_address_move_text() reads.
    $regexp = '/' . str_replace('.', '[.]', strtolower((string) $old_host)) . '($|[^a-z0-9:.-]|[.]($|[^a-z0-9]))';
    $parts = array();
    $values = array();

    foreach ($columns as $column) {
        $parts[] = '((' . $column . ' LIKE ?) AND (LOWER(' . $column . ') REGEXP ?))';
        $values[] = $like;
        $values[] = $regexp;
    }

    return array(implode(' OR ', $parts), $values);
}

/**
 * A count, 0 when the table or a column is not there.
 *
 * @param string $sql
 * @param array  $values
 * @return int
 */
function pg_address_move_count($sql, $values = array())
{
    $result = db_q($sql, $values);
    $row = $result ? mysqli_fetch_row($result) : null;

    return is_array($row) ? (int) $row[0] : 0;
}

/**
 * Whether a Search Console property reports on a host: a domain property on
 * the domain and every name under it, an address property on its own host. No
 * property linked has nothing to change. Pure.
 *
 * @param string $property
 * @param string $host
 * @return bool
 */
function pg_address_move_property_covers($property, $host)
{
    $property = strtolower((string) $property);
    $host = preg_replace('/:[0-9]+$/', '', strtolower((string) $host));

    if ($property === '') {
        return true;
    }

    if (strpos($property, 'sc-domain:') === 0) {
        $domain = substr($property, 10);

        return ($host === $domain) || (substr($host, -strlen($domain) - 1) === '.' . $domain);
    }

    return (string) parse_url($property, PHP_URL_HOST) === $host;
}

/**
 * What still holds the old address after a move.
 *
 * @param string $old_host
 * @param string $new_host
 * @return array replace, open (label => rows), passkeys, push, followers,
 *               services (rows), search_console (bool)
 */
function pg_address_move_left($old_host, $new_host)
{
    $left = array('replace' => array(), 'open' => array());

    foreach (pg_address_move_places() as list($tables, $live, $columns, $label, $group)) {
        list($where, $values) = pg_address_move_where($columns, $old_host);
        $count = pg_address_move_count('SELECT COUNT(*) FROM ' . $tables . ' WHERE (' . $live . ') AND (' . $where . ')', $values);

        if ($count > 0) {
            $left[$group][$label] = $count;
        }
    }

    $result = db_q('SELECT search_console FROM config');
    $row = $result ? mysqli_fetch_row($result) : null;
    $console = is_array($row) ? json_decode((string) $row[0], true) : null;

    $left['search_console'] = is_array($console) && isset($console['property'])
        && !pg_address_move_property_covers($console['property'], $new_host);
    $left['passkeys'] = pg_address_move_count('SELECT COUNT(*) FROM user_passkeys');
    $left['push'] = pg_address_move_count('SELECT COUNT(*) FROM site_push_subscription')
        + pg_address_move_count('SELECT COUNT(*) FROM push_subscriptions');
    $left['followers'] = pg_address_move_count('SELECT COUNT(*) FROM ap_followers');
    $left['services'] = pg_address_move_count('SELECT COUNT(*) FROM connect_apps')
        + pg_address_move_count('SELECT COUNT(*) FROM connect_accounts')
        + pg_address_move_count('SELECT COUNT(*) FROM marketplace_accounts');

    return $left;
}

/**
 * The places and their counts as one line: "Page Regions (3), Ads (1)". Pure.
 *
 * @param array $places label => rows
 * @return string
 */
function pg_address_move_list($places)
{
    $parts = array();

    foreach ($places as $label => $count) {
        $parts[] = $label . ' (' . number_format($count) . ')';
    }

    return implode(', ', $parts);
}

/**
 * What the screen says after a move, one plain sentence or two each. Pure but
 * for lang().
 *
 * @param string $old_host
 * @param array  $left      pg_address_move_left()
 * @return string[]
 */
function pg_address_move_lines($old_host, $left)
{
    $lines = array();

    if ($left['replace']) {
        $lines[] = lang(array('string' => 'The old address {var:1} is still written in: {var:2}. Find & Replace changes it in all of them.', 'vars' => array($old_host, pg_address_move_list($left['replace']))));
    }

    if ($left['open']) {
        $lines[] = lang(array('string' => 'The old address {var:1} is also written in: {var:2}. Open each and change its links.', 'vars' => array($old_host, pg_address_move_list($left['open']))));
    }

    if ($left['passkeys'] > 0) {
        $lines[] = lang(array('string' => 'Passkeys work only on the address they were made on: {var:1} passkey(s) no longer sign in. Their owners sign in another way and add a new one.', 'vars' => array(number_format($left['passkeys']))));
    }

    if ($left['push'] > 0) {
        $lines[] = lang(array('string' => 'Browser notifications are tied to the old address: {var:1} subscriber(s) have to turn them on again on the new one.', 'vars' => array(number_format($left['push']))));
    }

    if ($left['followers'] > 0) {
        $lines[] = lang(array('string' => 'The site\'s Fediverse address changed with the Hostname: {var:1} follower(s) still follow the old one.', 'vars' => array(number_format($left['followers']))));
    }

    if ($left['search_console']) {
        $lines[] = lang('Search Console still reads the figures of the old address. Link the site again.');
    }

    if ($left['services'] > 0) {
        $lines[] = lang('Connected services keep calling the old address: give them the new webhook and return addresses shown on Connections and on the marketplace accounts.');
    }

    return $lines;
}

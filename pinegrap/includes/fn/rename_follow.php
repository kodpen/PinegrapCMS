<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What names a page by its name, kept when the page is renamed.
 *
 * Most settings keep a page's id and need nothing. These keep its name: a
 * system widget's search page, catalog page and older source page
 * (shared_components.system_region_config) and the promoted results of the
 * site search (config_text search_promoted). A redirect from the old address
 * does not help them: they look the name up in the page table.
 *
 * Two hold a typed address: the Cookie Policy Address
 * (config.cookie_consent_policy_url) and a page's Canonical Address
 * (page.canonical_url). The File Manager, Mass Edit and the Pages list
 * rename without a redirect, and a canonical link must not name one.
 *
 * pg_short_link_page_renamed(), which every rename of a page calls, loads
 * this file.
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
 * Whether two page names are one address: compared without case, as the
 * page table finds them. Pure.
 *
 * @param mixed $a
 * @param mixed $b
 * @return bool
 */
function pg_rename_same_page_name($a, $b)
{
    return is_scalar($a) && is_scalar($b) && (trim((string) $a) !== '')
        && (mb_strtolower(trim((string) $a), 'UTF-8') === mb_strtolower(trim((string) $b), 'UTF-8'));
}

/**
 * A system widget's settings after a page is renamed. Pure.
 *
 * @param mixed  $json system_region_config
 * @param string $old
 * @param string $new
 * @return string|null the settings to store, null when none names the page
 */
function pg_rename_widget_settings($json, $old, $new)
{
    $settings = json_decode((string) $json, true);
    $changed = false;

    if (!is_array($settings) || ((string) $new === '')) {
        return null;
    }

    foreach (array('search_page_name', 'catalog_listing_page_name', 'source_page') as $key) {
        if (isset($settings[$key]) && ($settings[$key] !== (string) $new) && pg_rename_same_page_name($settings[$key], $old)) {
            $settings[$key] = (string) $new;
            $changed = true;
        }
    }

    if (!$changed) {
        return null;
    }

    $out = json_encode($settings, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    return is_string($out) ? $out : null;
}

/**
 * The promoted results of the site search after a page is renamed: an
 * address is the page's name, alone or before a record's part, a query or
 * an anchor. Pure.
 *
 * @param mixed  $json search_promoted
 * @param string $old
 * @param string $new
 * @return string|null the text to store, null when no address names the page
 */
function pg_rename_promoted_results($json, $old, $new)
{
    $entries = json_decode((string) $json, true);
    $changed = false;

    if (!is_array($entries) || ((string) $new === '')) {
        return null;
    }

    foreach ($entries as $i => $entry) {
        if (!is_array($entry) || !isset($entry['url']) || !is_string($entry['url'])) {
            continue;
        }

        $length = strcspn($entry['url'], '/?#');
        $name = substr($entry['url'], 0, $length);

        if (($name !== (string) $new) && pg_rename_same_page_name(rawurldecode($name), $old)) {
            $entries[$i]['url'] = $new . substr($entry['url'], $length);
            $changed = true;
        }
    }

    if (!$changed) {
        return null;
    }

    $out = json_encode($entries, JSON_UNESCAPED_UNICODE);

    return is_string($out) ? $out : null;
}

/**
 * An address typed in a setting after a page is renamed: a path of this
 * site or a full http(s) address on its host, whose first part below the
 * site's folder is the page's name. Pure.
 *
 * @param mixed    $address
 * @param string   $old
 * @param string   $new
 * @param string[] $bases site folders the setting's paths may start with,
 *                        the longest first (PATH; "/" at the root)
 * @param string   $host  the site's host name
 * @return string|null the address to store, null when it names another page
 */
function pg_rename_stored_address($address, $old, $new, $bases, $host)
{
    if (!is_string($address) || ((string) $new === '') || !preg_match('~^(https?://([^/?#]*))?(/(?!/).*)$~isD', $address, $parts)) {
        return null;
    }

    if (($parts[1] !== '') && (strcasecmp($parts[2], (string) $host) !== 0)) {
        return null;
    }

    foreach ((array) $bases as $base) {
        $base = (string) $base;

        if (($base === '') || (strpos($parts[3], $base) !== 0)) {
            continue;
        }

        $rest = substr($parts[3], strlen($base));
        $length = strcspn($rest, '/?#');
        $name = rawurldecode(substr($rest, 0, $length));

        if (($name !== (string) $new) && pg_rename_same_page_name($name, $old)) {
            return $parts[1] . $base . encode_url_path($new) . substr($rest, $length);
        }
    }

    return null;
}

/**
 * Give a renamed page's new name to the settings that name it. Page names
 * are unique at every moment, so renames made one after the other (Mass
 * Edit giving a page the name another just left) are followed in order.
 *
 * @param string $old The name the page had
 * @param string $new The name it has now
 * @return int rows written
 */
function pg_page_rename_follow($old, $new)
{
    $old = trim((string) $old);
    $new = trim((string) $new);
    $written = 0;

    if (($old === '') || ($new === '') || ($old === $new)) {
        return 0;
    }

    if (pg_schema_has('shared_components', 'system_region_config')) {
        $rows = db_items("SELECT id, system_region_config FROM shared_components
            WHERE (system_region_config LIKE '%\"search_page_name\"%')
                OR (system_region_config LIKE '%\"catalog_listing_page_name\"%')
                OR (system_region_config LIKE '%\"source_page\"%')");

        foreach ((array) $rows as $row) {
            $settings = pg_rename_widget_settings($row['system_region_config'], $old, $new);

            if (($settings !== null) && (db_q("UPDATE shared_components SET system_region_config = ? WHERE id = ?", array($settings, (int) $row['id'])) !== false)) {
                $written++;
            }
        }
    }

    // Read past pg_config_text(), which keeps its first answer for the whole
    // request: a second rename in it would undo what the first one wrote.
    if (pg_schema_has('config_text')) {
        $promoted = pg_rename_promoted_results(db_value("SELECT value FROM config_text WHERE name = 'search_promoted'"), $old, $new);

        if (($promoted !== null) && pg_config_text_save('search_promoted', $promoted)) {
            $written++;
        }
    }

    $path = defined('PATH') ? (string) PATH : '/';
    $host = defined('HOSTNAME_SETTING') ? (string) HOSTNAME_SETTING : '';

    if (pg_schema_has('config', 'cookie_consent_policy_url')) {
        // The notice puts the site's folder before a path typed without it.
        $address = pg_rename_stored_address(db_value("SELECT cookie_consent_policy_url FROM config"), $old, $new, array_unique(array($path, '/')), $host);

        if (($address !== null) && (db_q("UPDATE config SET cookie_consent_policy_url = ?", array($address)) !== false)) {
            $written++;
        }
    }

    if (pg_schema_has('page', 'canonical_url')) {
        foreach ((array) db_items("SELECT page_id, canonical_url FROM page WHERE canonical_url <> ''") as $row) {
            $address = pg_rename_stored_address($row['canonical_url'], $old, $new, array($path), $host);

            if (($address !== null) && (db_q("UPDATE page SET canonical_url = ? WHERE page_id = ?", array($address, (int) $row['page_id'])) !== false)) {
                $written++;
            }
        }
    }

    return $written;
}

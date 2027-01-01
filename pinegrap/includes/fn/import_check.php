<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the check of a content import (pg_import_dry_run(),
 * includes/fn/importers.php) knows of the file so far. The run meets on the
 * site what it wrote a moment before: a SKU, an e-mail address, a post, a
 * redirect. The check writes nothing, so it keeps them here, and the
 * writers' questions (pg_import_precheck_<kind>()) ask it beside the site.
 * They get it as the import's 'check'; an import without one is running.
 *
 * Also the items the check cannot place, by kind and reason, with names.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The reasons the check lists, and the names it keeps under each; the rest
// are counted.
const PG_IMPORT_UNPLACED_GROUPS = 100;
const PG_IMPORT_UNPLACED_NAMES = 10;

// Redirect lines read at once, so that their names are asked together.
const PG_IMPORT_CHECK_AHEAD = 200;

/**
 * The check's memory at the start of a file. Objects, so that it is handed
 * on with every item without being copied.
 *
 * - items: the items it counted as new, by kind and source key.
 * - codes: their products' SKUs and barcodes.
 * - addresses: their contacts' and authors' e-mail addresses.
 * - item_page: whether any form has a page that shows its records; null until
 *   the first comment.
 * - links, asked, taken: see pg_import_redirect_check_ahead().
 *
 * @return object
 */
function pg_import_check_new()
{
    return (object) array(
        'items'     => pg_import_check_texts(),
        'codes'     => pg_import_check_texts(),
        'addresses' => (object) array('contact' => array(), 'user' => array()),
        'item_page' => null,
        'links'     => null,
        'asked'     => array(),
        'taken'     => array(),
    );
}

/**
 * An empty set of texts compared as the database compares them.
 *
 * @return object
 */
function pg_import_check_texts()
{
    return (object) array('keys' => array(), 'weighed' => false);
}

/**
 * The key a text has in a set. Plain letters, digits and signs differ to the
 * database by case alone, so they are compared here; from the first other
 * text on ("É" is "e" to it, "ß" is "ss") it is asked for every key.
 *
 * @param object $set
 * @param string $text
 * @return string
 */
function pg_import_check_text_key($set, $text)
{
    $text = rtrim((string) $text, ' ');

    if (!$set->weighed) {
        if (preg_match('/^[\x20-\x7E]*$/D', $text) === 1) {
            return strtolower($text);
        }

        $set->weighed = true;
        $set->keys = array_fill_keys(array_values(pg_short_link_keys(array_keys($set->keys))), true);
    }

    return pg_short_link_key($text);
}

function pg_import_check_add($set, $text)
{
    if (trim((string) $text) !== '') {
        $set->keys[pg_import_check_text_key($set, $text)] = true;
    }
}

function pg_import_check_has($set, $text)
{
    return (trim((string) $text) !== '') && isset($set->keys[pg_import_check_text_key($set, $text)]);
}

/**
 * An item's name among the items, its key cut as import_items keeps it. Pure.
 *
 * @param string $kind
 * @param string $key  the source key
 * @return string
 */
function pg_import_check_item_name($kind, $key)
{
    return $kind . ' ' . mb_substr(trim((string) $key), 0, 191);
}

/**
 * Whether the run will have made an item of this kind and key by now. False
 * in the run, which finds it on the site.
 *
 * @param array  $import
 * @param string $kind
 * @param string $key
 * @return bool
 */
function pg_import_check_made($import, $kind, $key)
{
    return isset($import['check']) && pg_import_check_has($import['check']->items, pg_import_check_item_name($kind, $key));
}

/**
 * Whether a product the run will have made by now has this SKU, as its own
 * or as its barcode.
 *
 * @param array  $import
 * @param string $sku
 * @return bool
 */
function pg_import_check_code_held($import, $sku)
{
    return isset($import['check']) && pg_import_check_has($import['check']->codes, trim((string) $sku));
}

/**
 * Whether a contact or an author the run will have made by now has this
 * e-mail address, in any spelling pg_email_address_sql() finds.
 *
 * @param array  $import
 * @param string $kind contact or user
 * @param string $address
 * @return bool
 */
function pg_import_check_address_held($import, $kind, $address)
{
    return isset($import['check']) && (trim((string) $address) !== '')
        && array_intersect_key(array_flip(pg_email_spellings(array($address))), $import['check']->addresses->$kind);
}

/**
 * Keeps an item the check counts as new: the run will have made it.
 *
 * @param object $check
 * @param array  $item
 */
function pg_import_check_keep($check, $item)
{
    $kind = (string) ($item['kind'] ?? '');
    $data = (array) ($item['data'] ?? array());
    pg_import_check_add($check->items, pg_import_check_item_name($kind, (string) ($item['source_key'] ?? '')));

    if (($kind === 'contact') || ($kind === 'user')) {
        $address = (string) ($data['email'] ?? '');

        if ($kind === 'contact') {
            require_once(PG_FUNCTIONS_DIR . '/includes/import/write_contact.php');
            $address = pg_import_contact_values($data, pg_import_contact_lengths())['email_address'];
        }

        if (trim($address) !== '') {
            $check->addresses->$kind += array_flip(pg_email_spellings(array($address)));
        }
    } elseif ($kind === 'product') {
        foreach (array_merge(array($data), (($data['type'] ?? '') === 'variable') ? (array) ($data['variants'] ?? array()) : array()) as $index => $one) {
            // A set's own code names its group, not a product.
            if (($index > 0) || (($data['type'] ?? '') === 'simple')) {
                pg_import_check_add($check->codes, mb_substr(trim((string) ($one['sku'] ?? '')), 0, 100));
            }

            $barcode = trim((string) ($one['barcode'] ?? ''));

            if (($barcode !== '') && defined('BARCODE_ENABLED') && BARCODE_ENABLED && !pg_sheet_shortened_number($barcode)
                && pg_barcode_matches_format($barcode, defined('BARCODE_DEFAULT_TYPE') ? BARCODE_DEFAULT_TYPE : 'CODE128')) {
                pg_import_check_add($check->codes, $barcode);
            }
        }
    } elseif ($kind === 'redirect') {
        require_once(PG_FUNCTIONS_DIR . '/includes/import/write_redirect.php');
        pg_import_redirect_check_keep($check, $data);
    }
}

/**
 * The next items of the file: one, but redirect lines up to
 * PG_IMPORT_CHECK_AHEAD, whose names are then asked of the site together. The
 * end of the file is a last null.
 *
 * @param string $next   the reader's pg_import_<kind>_next
 * @param array  $cursor
 * @param object $check
 * @return array
 */
function pg_import_check_read($next, &$cursor, $check)
{
    $items = array();

    do {
        $item = $next($cursor);
        $items[] = $item;
        $redirect = is_array($item) && (($item['kind'] ?? '') === 'redirect');
    } while ($redirect && (count($items) < PG_IMPORT_CHECK_AHEAD));

    if ((($items[0]['kind'] ?? '') === 'redirect') && pg_import_writer_load('redirect')) {
        pg_import_redirect_check_ahead($check, array_filter($items));
    }

    return $items;
}

/**
 * One more item that cannot be placed: counted under its kind and reason, and
 * named while there is room. A name is the item's title, else what the check
 * says of it, else its key; its person's address goes along, for an erasure
 * to find the line by.
 *
 * @param array  $unplaced array('groups' => array, 'lines' => array, 'more' => int), empty at the start
 * @param array  $item
 * @param array  $plan     the reader's title and detail
 * @param string $reason
 * @return int|null the line's index, null when it was only counted
 */
function pg_import_unplaced_add(&$unplaced, $item, $plan, $reason)
{
    $unplaced += array('groups' => array(), 'lines' => array(), 'more' => 0);
    $kind = (string) ($item['kind'] ?? '');
    $reason = mb_substr((string) $reason, 0, 500);
    $key = $kind . ' ' . $reason;

    if (!isset($unplaced['groups'][$key])) {
        if (count($unplaced['groups']) >= PG_IMPORT_UNPLACED_GROUPS) {
            $unplaced['more']++;

            return null;
        }

        $unplaced['groups'][$key] = array('kind' => $kind, 'reason' => $reason, 'count' => 0, 'number' => count($unplaced['groups']));
    }

    if (++$unplaced['groups'][$key]['count'] > PG_IMPORT_UNPLACED_NAMES) {
        return null;
    }

    $name = '';

    foreach (array($plan['title'] ?? '', $plan['detail'] ?? '', $item['source_key'] ?? '') as $text) {
        $name = ($name === '') ? trim((string) $text) : $name;
    }

    $data = (array) ($item['data'] ?? array());
    $email = $data['email_address'] ?? ($data['email'] ?? '');
    $unplaced['lines'][] = array(
        'group' => $unplaced['groups'][$key]['number'],
        'kind'  => $kind,
        'title' => mb_substr($name, 0, 200),
        'email' => is_scalar($email) ? mb_substr((string) $email, 0, 191) : '',
    );

    return count($unplaced['lines']) - 1;
}

/**
 * Whether the site has a design made in the Page Design Studio, the only
 * kind an imported page can be placed in.
 *
 * @return bool
 */
function pg_import_has_design()
{
    return (int) db_value("SELECT COUNT(*) FROM style WHERE style_layout = 'visual_designer'") > 0;
}

/**
 * Why a page cannot be placed on a site without a design.
 *
 * @return string
 */
function pg_import_no_design_reason()
{
    return lang('The site has no design to place the page in.');
}

/**
 * How many pages the check could not place for want of a design, and the
 * reason in the language the check ran in. The screen says it once, beside
 * the choice of the pages' folder.
 *
 * @param array $unplaced array('groups' => array, 'lines' => array, 'more' => int)
 * @return array{count:int,reason:string}
 */
function pg_import_no_design($unplaced)
{
    foreach ((array) ($unplaced['groups'] ?? array()) as $group) {
        if (($group['kind'] === 'page') && ($group['reason'] === pg_import_no_design_reason())) {
            return array('count' => (int) $group['count'], 'reason' => (string) $group['reason']);
        }
    }

    return array('count' => 0, 'reason' => '');
}

/**
 * Whether the site got its first design, or lost its last one, since the
 * check: what it says of the pages is then no longer so. Pure.
 *
 * @param array $dry        the check as the import's report keeps it
 * @param bool  $has_design the site has a design now
 * @return bool
 */
function pg_import_check_design_changed($dry, $has_design)
{
    if (!isset($dry['no_design'])) {
        return false;
    }

    return $has_design ? ((int) $dry['no_design']['count'] > 0) : ((int) ($dry['counts']['page']['made'] ?? 0) > 0);
}

/**
 * What the screen lists of the items that cannot be placed: a row a kind and
 * reason, with the names kept and how many more there are. Pure.
 *
 * @param array $unplaced  as pg_import_dry_run() keeps it
 * @param array $no_design pg_import_no_design(): its row is left out, the
 *                         screen says it in a sentence of its own
 * @return array[] kind, reason, count, names, more
 */
function pg_import_unplaced_rows($unplaced, $no_design = array())
{
    $rows = array();

    foreach (array_values((array) ($unplaced['groups'] ?? array())) as $group) {
        $rows[] = array('kind' => (string) $group['kind'], 'reason' => (string) $group['reason'], 'count' => (int) $group['count'], 'names' => array());
    }

    foreach ((array) ($unplaced['lines'] ?? array()) as $line) {
        if (isset($rows[$line['group'] ?? -1])) {
            $rows[$line['group']]['names'][] = (string) ($line['title'] ?? '');
        }
    }

    foreach ($rows as $index => $row) {
        $rows[$index]['more'] = max(0, $row['count'] - count($row['names']));

        if (!empty($no_design['count']) && ($row['kind'] === 'page') && ($row['reason'] === $no_design['reason'])) {
            unset($rows[$index]);
        }
    }

    return array_values($rows);
}

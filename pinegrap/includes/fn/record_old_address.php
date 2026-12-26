<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The earlier address names of a record (2026.11.0, 11.0.279): a post or a
 * category whose title or slug changes keeps answering at its old pretty
 * address.
 *
 * form_old_address holds one row per earlier name: the record (form_id), its
 * form page (page_id) and the name it had. The oldest row is the first name
 * the record was on the site under, which its feed item keeps as its guid
 * (pg_record_first_address_names()). A row is written by
 * update_submitted_form_address_name(), when a complete record's name
 * changes from a name that was not empty, and by
 * pg_record_old_address_taken_off(), when a complete record is made
 * incomplete: a name changed while it is off the site is no rename of a
 * record on it, so the name it was found under is kept as it leaves. A
 * record keeps at most PG_RECORD_OLD_ADDRESS_MAX of them: its first and the
 * newest.
 *
 * A live name always wins: a record taking a name removes the old rows other
 * records of the form page have for it, and every lookup asks the live names
 * first. A record that takes its own earlier name back keeps its row, which
 * no lookup answers with while the name is the record's own. An old name never draws a
 * page: /<page>/<old name> answers 301 to the record's address of today
 * under the same checks a live name passes (pg_sw_route_record_address(),
 * get_page.php), and a list filter value (?category=<old name>) lists as
 * the name of today does (pg_coll_reference_lookup()).
 *
 * The lookups join forms, so a row whose record is gone answers as an
 * unknown name; rows go with their record (pg_submitted_form_delete(), the
 * personal data erasure).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The earlier names a record keeps: the first one and the newest.
if (!defined('PG_RECORD_OLD_ADDRESS_MAX')) {
    define('PG_RECORD_OLD_ADDRESS_MAX', 20);
}

// Whether the table is there (before 11.0.279 nothing is kept or read).
function pg_record_old_address_ready()
{
    return function_exists('pg_schema_has') && pg_schema_has('form_old_address', 'address_name');
}

/**
 * Whether a record's address name change keeps the name it had: only a
 * complete record (a draft was never on the site) whose earlier name was
 * not empty and differs from the new one. Pure.
 *
 * @param string $old      the name before the save
 * @param string $new      the name after it
 * @param bool   $complete forms.complete
 * @return bool
 */
function pg_record_old_address_kept($old, $new, $complete)
{
    $old = trim((string)$old);
    return $complete && ($old !== '') && ($old !== trim((string)$new));
}

/**
 * Of a record's old-name row ids, the ones beyond the limit: the oldest but
 * the very first, which names the record's feed item. Pure.
 *
 * @param array $ids the record's row ids
 * @param int   $max how many it keeps
 * @return int[]
 */
function pg_record_old_address_overflow(array $ids, $max)
{
    $ids = array_map('intval', $ids);
    $max = max(0, (int)$max);
    if (count($ids) <= $max) return array();
    rsort($ids);
    if ($max > 0) {
        array_pop($ids);
        $max--;
    }
    return array_values(array_slice($ids, $max));
}

/**
 * After update_submitted_form_address_name() wrote a record's name: keeps
 * the earlier one when pg_record_old_address_kept() says so, and gives the
 * new name of a complete record to it alone by removing the old rows other
 * records of the form page held it with.
 *
 * @param int    $form_id  forms.id
 * @param int    $page_id  forms.page_id, the custom form's page
 * @param string $old      the name before the save
 * @param string $new      the name after it
 * @param bool   $complete forms.complete
 */
function pg_record_old_address_saved($form_id, $page_id, $old, $new, $complete)
{
    $form_id = (int)$form_id;
    $page_id = (int)$page_id;
    $old = trim((string)$old);
    $new = trim((string)$new);
    if ($form_id <= 0 || $page_id <= 0 || !pg_record_old_address_ready()) return;

    $kept = pg_record_old_address_kept($old, $new, $complete);
    if ($kept) {
        pg_record_old_address_keep($form_id, $page_id, $old);
    }

    // A live name is nobody's old name on the form page. A draft's name is
    // not live: the old address goes on to its record until the draft is
    // on the site, where the lookups ask the live names first.
    if ($complete && $new !== '') {
        db("DELETE FROM form_old_address WHERE page_id = '" . $page_id . "' AND address_name = '" . e($new) . "' AND form_id != '" . $form_id . "'");
    }

    if ($kept) {
        pg_record_old_address_trim($form_id);
    }
}

/**
 * Whether a save took a record off the site: complete before it and not
 * after, with an address name to keep. Pure.
 *
 * @param array|null $before address_name, complete before the save
 * @param array|null $after  the same after it
 * @return bool
 */
function pg_record_old_address_leaves($before, $after)
{
    return is_array($before) && is_array($after)
        && !empty($before['complete']) && empty($after['complete'])
        && (trim((string)($before['address_name'] ?? '')) !== '');
}

/**
 * Keeps the name a record was on the site under when it is made incomplete,
 * so a new title given to it before it comes back does not lose the old
 * address. While the record is off the site, and while it comes back under
 * the same name, the row answers nothing: the lookups ask the live names
 * first and complete records only.
 *
 * @param int    $form_id forms.id
 * @param int    $page_id forms.page_id
 * @param string $name    the name it was on the site under
 */
function pg_record_old_address_taken_off($form_id, $page_id, $name)
{
    $form_id = (int)$form_id;
    $page_id = (int)$page_id;
    $name = trim((string)$name);
    if ($form_id <= 0 || $page_id <= 0 || $name === '' || !pg_record_old_address_ready()) return;
    pg_record_old_address_keep($form_id, $page_id, $name);
    pg_record_old_address_trim($form_id);
}

// Writes one earlier name of a record: one row per name. A name it already
// keeps stays where it is, so the oldest row stays the first name.
function pg_record_old_address_keep($form_id, $page_id, $name)
{
    if (db_value("SELECT id FROM form_old_address WHERE form_id = '" . (int)$form_id . "' AND page_id = '" . (int)$page_id . "' AND address_name = '" . e($name) . "' LIMIT 1")) return;
    db("INSERT INTO form_old_address (form_id, page_id, address_name, created_at)
        VALUES ('" . (int)$form_id . "', '" . (int)$page_id . "', '" . e($name) . "', '" . time() . "')");
}

// Drops a record's names beyond PG_RECORD_OLD_ADDRESS_MAX.
function pg_record_old_address_trim($form_id)
{
    $drop = pg_record_old_address_overflow(db_values("SELECT id FROM form_old_address WHERE form_id = '" . (int)$form_id . "'"), PG_RECORD_OLD_ADDRESS_MAX);
    if ($drop) {
        db("DELETE FROM form_old_address WHERE id IN (" . implode(',', $drop) . ")");
    }
}

/**
 * The record of form page $page_id that had the address name $name, as it
 * is today: array('id', 'reference_code', 'address_name'), null when no
 * complete record had it. Ask the live names first: this one does not. The
 * name a record has now is no old name of it, so an address is never sent on
 * to itself.
 *
 * @param int    $page_id the custom form's page
 * @param string $name
 * @param bool   $binary  compare byte for byte (a list filter value) instead
 *                        of under the column's collation (an address)
 * @return array|null
 */
function pg_record_old_address_record($page_id, $name, $binary = false)
{
    $page_id = (int)$page_id;
    $name = trim((string)$name);
    if ($page_id <= 0 || $name === '' || strlen($name) > 255 || !pg_record_old_address_ready()) return null;

    $match = $binary
        ? "CAST(form_old_address.address_name AS BINARY) = CAST('" . e($name) . "' AS BINARY)"
        : "form_old_address.address_name = '" . e($name) . "'";
    $row = db_item(
        "SELECT forms.id, forms.reference_code, forms.address_name
         FROM form_old_address
         INNER JOIN forms ON forms.id = form_old_address.form_id AND forms.page_id = form_old_address.page_id
         WHERE form_old_address.page_id = '" . $page_id . "'
           AND $match
           AND forms.address_name != form_old_address.address_name
           AND forms.complete = 1
           AND forms.reference_code != ''
         ORDER BY form_old_address.id DESC
         LIMIT 1");
    return (is_array($row) && !empty($row['id'])) ? $row : null;
}

/**
 * The first name each record was on the site under: form id => name, only
 * the records that have an earlier name. Read with one query for the whole
 * feed. A name another record has now, or had after this one, is left out:
 * two records never answer with the same name.
 *
 * @param array $form_ids forms.id
 * @return array
 */
function pg_record_first_address_names($form_ids)
{
    $ids = array_filter(array_map('intval', (array)$form_ids));
    if (!$ids || !pg_record_old_address_ready()) return array();

    $names = array();
    foreach ((array)db_items(
        "SELECT kept.form_id, kept.address_name
         FROM form_old_address AS kept
         INNER JOIN forms ON forms.id = kept.form_id AND forms.page_id = kept.page_id
         WHERE kept.form_id IN (" . implode(',', $ids) . ")
           AND NOT EXISTS (
               SELECT 1 FROM forms AS live
               WHERE live.page_id = kept.page_id AND live.address_name = kept.address_name
                 AND live.id != kept.form_id AND live.complete = 1)
           AND NOT EXISTS (
               SELECT 1 FROM form_old_address AS later
               WHERE later.page_id = kept.page_id AND later.address_name = kept.address_name
                 AND later.form_id != kept.form_id AND later.id > kept.id)
         ORDER BY kept.id DESC") as $row) {
        // The oldest row comes last.
        $names[(int)$row['form_id']] = (string)$row['address_name'];
    }
    return $names;
}

// Removes a record's earlier names (with the record).
function pg_record_old_address_delete($form_id)
{
    $form_id = (int)$form_id;
    if ($form_id > 0 && pg_record_old_address_ready()) {
        db("DELETE FROM form_old_address WHERE form_id = '" . $form_id . "'");
    }
}

/**
 * Sends the visitor on to a record's address of today with a 301, the
 * visitor's query string kept (the router's page parameter left out).
 *
 * @param string $address the address from the site's root (PATH)
 */
function pg_record_address_redirect($address)
{
    header('Location: ' . URL_SCHEME . HOSTNAME . pg_record_address_redirect_location($address, $_GET), true, 301);
    exit();
}

/**
 * The address a 301 sends the visitor to: $address with the visitor's query
 * string kept, the router's page parameter left out. An address that
 * carries a query of its own (?r=<code>, a record with no name today) keeps
 * it: the visitor's parameters join it with '&', and one it names is not
 * repeated. Pure.
 *
 * @param string $address the address from the site's root
 * @param array  $get     the request's query parameters ($_GET)
 * @return string
 */
function pg_record_address_redirect_location($address, array $get)
{
    $address = (string)$address;
    unset($get['page']);
    $cut = strpos($address, '?');
    if ($cut !== false) {
        parse_str(substr($address, $cut + 1), $own);
        foreach (array_keys($own) as $key) {
            unset($get[$key]);
        }
    }
    // Empty also for a parameter that is null, as get_page.php leaves 'r'
    // when no record has the asked name.
    $query = http_build_query($get);
    if ($query === '') return $address;
    return $address . (($cut !== false) ? '&' : '?') . $query;
}

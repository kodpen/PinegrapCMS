<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The titles of the records, products and pages a form's answers point at,
 * for a text that leaves the panel: a form's e-mails
 * (get_variable_submitted_form_data_for_content()) and the values of a
 * flow's box that reads a submission (workspace/flow_record_get.php). Each
 * tells the title only of what its reader may open; anything else stays the
 * stored code or id.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list.php');

/**
 * Whether everyone may read a form's Complete records on a classic form item
 * view page: one in a public folder, neither archived, binned nor the
 * drafts, that is not kept for the record's own submitter. Such a page has
 * no filters.
 *
 * @param int $form_page_id
 * @return bool
 */
function pg_form_reference_classic_page_open($form_page_id)
{
    $folders = db_values(
        "SELECT DISTINCT page.page_folder
        FROM form_item_view_pages
        INNER JOIN page ON page.page_id = form_item_view_pages.page_id
        INNER JOIN folder ON folder.folder_id = page.page_folder
        WHERE form_item_view_pages.custom_form_page_id = '" . (int) $form_page_id . "'
            AND form_item_view_pages.submitter_security = '0'
            AND page.page_type = 'form item view'
            AND folder.folder_archived = '0'" . pg_designer_not_binned_sql('page.page_folder'));

    foreach ((array) $folders as $folder) {
        if (pg_form_reference_folder_public($folder)) {
            return true;
        }
    }

    return false;
}

/**
 * Whether a page in this folder is open to everyone, signed in or not.
 *
 * @param int $folder_id
 * @return bool
 */
function pg_form_reference_folder_public($folder_id)
{
    return !pg_page_is_draft((int) $folder_id) && (get_access_control_type((int) $folder_id) === 'public');
}

/**
 * Whether a form has a record page of any kind, open to everyone or not: a
 * record view component of the designer, placed or not, or a classic form
 * item view page. A failed read counts as one, so it opens nothing.
 *
 * @param int $form_page_id
 * @return bool
 */
function pg_form_reference_has_record_page($form_page_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/activitypub_outbox.php');

    if (pg_ap_record_view_ids($form_page_id)) {
        return true;
    }

    $count = db_value(
        "SELECT COUNT(*)
        FROM form_item_view_pages
        INNER JOIN page ON page.page_id = form_item_view_pages.page_id
        WHERE form_item_view_pages.custom_form_page_id = '" . (int) $form_page_id . "'
            AND page.page_type = 'form item view'");

    return !is_numeric($count) || ((int) $count > 0);
}

/**
 * Whether everyone may read a Complete record: its form's public record page
 * shows it under that page's filters, or, without such a designed page, a
 * classic one does. The records of a form with no record page of any kind
 * are choices only: the form that points at them offers every visitor their
 * titles (pg_coll_reference_options()), so there is nothing to hold back.
 *
 * @param int $form_page_id
 * @param int $form_id
 * @return bool
 */
function pg_form_reference_record_public($form_page_id, $form_id)
{
    static $pages = array();

    $form_page_id = (int) $form_page_id;

    if (!array_key_exists($form_page_id, $pages)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/activitypub_outbox.php');
        $pages[$form_page_id] = pg_ap_record_page($form_page_id)
            ?? (pg_form_reference_classic_page_open($form_page_id) || !pg_form_reference_has_record_page($form_page_id));
    }

    $page = $pages[$form_page_id];

    return is_array($page)
        ? pg_sw_record_passes_filters($form_page_id, pg_sw_record_view_filters($page['cfg']), (int) $form_id, (int) $page['page_id'], pg_sw_record_view_complete_only($page['cfg']))
        : $page;
}

/**
 * The title of what one stored reference names, null when it names nothing
 * or nothing its reader may open. Without $may_read the reader is everyone,
 * whoever is signed in as the text is written.
 *
 * @param array         $kind     one of pg_submitted_form_reference_kinds()
 * @param string        $code     a record's reference code or address name,
 *                                a product's or a page's id
 * @param callable|null $may_read ('record', forms id) or ('folder', folder
 *                                id) => whether the reader may read it though
 *                                it is not public
 * @return string|null
 */
function pg_form_reference_label($kind, $code, $may_read = null)
{
    $code = (string) $code;

    if ($kind['kind'] === 'reference') {
        $record = pg_coll_reference_lookup($kind['reference_page_id'], $code);

        if (!$record) {
            return null;
        }

        $id = (int) db_value("SELECT id FROM forms WHERE page_id = '" . (int) $kind['reference_page_id'] . "' AND reference_code = '" . e($record['code']) . "' LIMIT 1");

        return (($id > 0) && (pg_form_reference_record_public($kind['reference_page_id'], $id) || ($may_read && $may_read('record', $id))))
            ? $record['label'] : null;
    }

    if (!ctype_digit($code)) {
        return null;
    }

    if ($kind['kind'] === 'product') {
        return pg_coll_ref_load_products(array($code))['rows'][(int) $code]['name'] ?? null;
    }

    $page = ($kind['kind'] === 'page') ? db_item(
        "SELECT page.page_name, page.page_folder
        FROM page
        INNER JOIN folder ON folder.folder_id = page.page_folder
        WHERE page.page_id = '" . (int) $code . "'
            AND folder.folder_archived = '0'" . pg_designer_not_binned_sql('page.page_folder')) : null;

    if (!$page) {
        return null;
    }

    return (pg_form_reference_folder_public($page['page_folder']) || ($may_read && $may_read('folder', (int) $page['page_folder']))) ? (string) $page['page_name'] : null;
}

/**
 * An answer's stored rows as people read them, joined by ", ": the title of
 * each thing they name, the stored text where there is none to tell.
 *
 * @param array         $kind     one of pg_submitted_form_reference_kinds()
 * @param string[]      $values   the stored rows
 * @param callable|null $may_read pg_form_reference_label()
 * @param callable      $label_of ($kind, $code, $may_read) => title or null
 * @return string
 */
function pg_form_reference_titles($kind, $values, $may_read = null, $label_of = 'pg_form_reference_label')
{
    $texts = array();

    foreach ((array) $values as $value) {
        $value = trim((string) $value);
        $parts = array_unique(array_filter(array_map('trim', explode(',', $value)), 'strlen'));

        // Codes alone are read: a text typed before the field pointed at
        // records, or more codes than are read, is told whole as it is stored.
        $text = (count(pg_coll_ref_codes($value)) !== count($parts)) ? $value
            : pg_submitted_form_reference_text($kind, $value, function ($kind, $code) use ($may_read, $label_of) {
                return call_user_func($label_of, $kind, $code, $may_read);
            });

        if ($text !== '') {
            $texts[] = $text;
        }
    }

    return implode(', ', $texts);
}

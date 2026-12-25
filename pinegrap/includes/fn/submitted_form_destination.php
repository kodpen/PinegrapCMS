<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Where Edit Submitted Form goes after a save that changed the record's
 * address name: a send_to that is the record's own address
 * (/<page>/<address name>) follows the new name, any other address stays.
 * The parameter that opens the edit form is taken out of either.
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/short_link_redirects.php');

/**
 * A send_to with the record's old address name replaced by its new one, when
 * it is the record's own address: <base>[<language>/]<page>/<old name>, the
 * page being one that answers for the record's form by name. The query
 * string, the fragment and a closing slash stay. Any other address, one on
 * another host included, comes back as it was given. Pure.
 *
 * @param string     $send_to
 * @param string     $old_name      '' for a record that had no name
 * @param string     $new_name
 * @param string     $base          PATH: the site's folder, with its slashes
 * @param array|null $prefixes      language prefix => code; null reads the site's
 * @param callable   $names_records page name => whether the page answers for
 *                                  the form's records by name
 * @return string
 */
function pg_submitted_form_renamed_send_to($send_to, $old_name, $new_name, $base, $prefixes, $names_records)
{
    $send_to = (string) $send_to;
    $old_name = (string) $old_name;
    $new_name = (string) $new_name;
    $base = (string) $base;

    if (($old_name === '') || ($new_name === '') || ($old_name === $new_name)) {
        return $send_to;
    }

    $path = substr($send_to, 0, strcspn($send_to, '?#'));

    if (($base === '') || (strpos($path, $base) !== 0)) {
        return $send_to;
    }

    $below = substr($path, strlen($base));

    // Two slashes at the start name a host.
    if (($below === '') || ($below[0] === '/')) {
        return $send_to;
    }

    $parts = explode('/', pg_short_link_without_language(rtrim($below, '/'), $prefixes));

    if (
        (count($parts) !== 2)
        || ($parts[0] === '')
        || (mb_strtolower(rawurldecode($parts[1]), 'UTF-8') !== mb_strtolower($old_name, 'UTF-8'))
        || !call_user_func($names_records, rawurldecode($parts[0]))
    ) {
        return $send_to;
    }

    $address = rtrim($path, '/');

    return substr($address, 0, strrpos($address, '/') + 1)
        . encode_url_path($new_name)
        . substr($send_to, strlen($address));
}

/**
 * A send_to without edit_submitted_form=true, wherever it stands in the query
 * string, so the save leads to the record and not to its edit form. The other
 * parameters and the fragment stay as they are written. Pure.
 *
 * @param string $send_to
 * @return string
 */
function pg_submitted_form_send_to_without_edit($send_to)
{
    $send_to = (string) $send_to;
    $address = substr($send_to, 0, strcspn($send_to, '#'));
    $fragment = (string) substr($send_to, strlen($address));
    $parts = explode('?', $address, 2);

    if (!isset($parts[1])) {
        return $send_to;
    }

    $all = explode('&', $parts[1]);
    $kept = array_diff($all, array('edit_submitted_form=true'));

    if (count($kept) === count($all)) {
        return $send_to;
    }

    return $parts[0] . ($kept ? '?' . implode('&', $kept) : '') . $fragment;
}

/**
 * Whether a page answers for the records of a form at /<page>/<address name>,
 * as get_page.php routes them: a form list view page of the form, a designed
 * page whose first Form Item View widget shows the form, or a designed list
 * of the form whose detail page shows it.
 *
 * @param string $page_name
 * @param int    $form_page_id the form's page
 * @return bool
 */
function pg_submitted_form_page_names_records($page_name, $form_page_id)
{
    $form_page_id = (int) $form_page_id;
    $page = db_item("SELECT page_id, page_type, layout_type FROM page WHERE page_name = '" . e((string) $page_name) . "' LIMIT 1");

    if (!$page || ($form_page_id <= 0)) {
        return false;
    }

    $page_id = (int) $page['page_id'];

    if ($page['page_type'] === 'form list view') {
        return (int) db_value(
            "SELECT custom_form_page_id FROM form_list_view_pages
            WHERE (page_id = '" . $page_id . "') AND (collection = 'a')") === $form_page_id;
    }

    if (($page['layout_type'] !== 'system') || !pg_sw_record_named_on_page($page_id, $form_page_id)) {
        return false;
    }

    $item_view = pg_sw_page_widget($page_id, 'form_item_view');

    if ($item_view) {
        return pg_sw_form_widget_form_page_id($item_view['cfg']) === $form_page_id;
    }

    $shows_form = function ($cfg) use ($form_page_id) {
        return pg_sw_form_widget_form_page_id($cfg) === $form_page_id;
    };

    foreach (pg_sw_page_widgets($page_id) as $widget) {
        if (
            in_array((string) ($widget['cfg']['regionType'] ?? ''), pg_sw_form_list_types(), true)
            && $shows_form($widget['cfg'])
            && pg_sw_page_widget((int) ($widget['cfg']['detail_page_id'] ?? 0), 'form_item_view', $shows_form)
        ) {
            return true;
        }
    }

    return false;
}

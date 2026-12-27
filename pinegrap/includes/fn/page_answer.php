<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a script answers for a page whose number came with the request: the
 * page itself for a visitor who may open it, "not found" for everybody else.
 * A number of no page, of a page the script does not serve and of a page the
 * visitor may not open are answered alike, so the answer tells nobody which
 * of them it was.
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
 * Whether a page has been put away for this visitor: it lies in an archived
 * folder or in the Recycle Bin, and the visitor may not edit it. get_page.php
 * answers 410 for it before it asks for the folder's access type.
 *
 * @param int   $folder_id       the page's folder
 * @param mixed $folder_archived the folder's folder_archived
 * @return bool
 */
function pg_page_put_away($folder_id, $folder_archived)
{
    return (((string) $folder_archived === '1') || pg_folder_binned($folder_id)) && !check_edit_access($folder_id);
}

/**
 * The page a request names by its number, when it is of the type the script
 * serves and this visitor may open it (pg_page_put_away(),
 * pg_page_view_access(): the readers the page itself is held to).
 *
 * @param mixed  $page_id    as it came with the request
 * @param string $page_type  the type the script serves, '' for any page; a
 *                           designed page with that form's or checkout step's
 *                           settings, or the Shipping Method widget, counts
 *                           as one
 * @param bool   $signing_up true where the visitor is only sent to the page:
 *                           a folder anybody gets into by signing up, or as a
 *                           guest, asks them to there
 * @return array|null page_id, page_name, page_folder
 */
function pg_page_for_visitor($page_id, $page_type, $signing_up = false)
{
    // The designer's widgets give their page a row of these when it is drawn.
    $settings = array(
        'affiliate sign up form'       => 'affiliate_sign_up_form_pages',
        'custom form'                  => 'custom_form_pages',
        'order form'                   => 'order_form_pages',
        'shipping address and arrival' => 'shipping_address_and_arrival_pages',
        'billing information'          => 'billing_information_pages',
        'order preview'                => 'order_preview_pages',
        'express order'                => 'express_order_pages',
    );

    // MySQL would read "12abc" as 12: only a whole number names a page.
    $page_id = (is_scalar($page_id) && ctype_digit((string) $page_id)) ? (int) $page_id : 0;

    if ($page_id <= 0) {
        return null;
    }

    $of_type = "(page.page_type = '" . e($page_type) . "')";

    if (isset($settings[$page_type])) {
        $of_type = "(" . $of_type . " OR EXISTS (SELECT 1 FROM " . $settings[$page_type] . " AS settings WHERE settings.page_id = page.page_id))";
    // The Shipping Method widget keeps no such row: it is looked for on the page.
    } elseif (($page_type === '') || (($page_type === 'shipping method') && (pg_checkout_page_widget($page_id, 'shipping_method') !== null))) {
        $of_type = '(1 = 1)';
    }

    $page = db_item("SELECT page.page_id, page.page_name, page.page_folder, folder.folder_archived
        FROM page
        LEFT JOIN folder ON page.page_folder = folder.folder_id
        WHERE (page.page_id = '" . $page_id . "') AND " . $of_type);

    if (!$page
        || pg_page_put_away($page['page_folder'], $page['folder_archived'])
        || !pg_page_view_access($page['page_id'], $page['page_folder'], $signing_up)
    ) {
        return null;
    }

    return array(
        'page_id'     => (int) $page['page_id'],
        'page_name'   => (string) $page['page_name'],
        'page_folder' => (int) $page['page_folder'],
    );
}

/**
 * Whether this visitor may see another page inside the page that is drawn: a
 * classic System region that names a page asks that page's right to view. The
 * page a region draws for itself is not asked, its address was. An e-mail
 * being sent goes to its recipient, not to whoever makes the request, so it is
 * not asked either. The folder's access type decides, archived or not.
 *
 * @param int  $page_id   the named page
 * @param int  $folder_id its folder
 * @param bool $sent      true while an e-mail is drawn to be sent: its sender
 *                        gives get_page_content() the dynamic property
 *                        'email_sent', never anything of the request. The
 *                        body of a campaign somebody makes asks its maker
 * @return bool
 */
function pg_region_page_shown($page_id, $folder_id, $sent = false)
{
    return $sent || pg_page_view_access($page_id, $folder_id);
}

/**
 * The one answer for a page pg_page_for_visitor() does not give.
 *
 * @return void
 */
function pg_page_not_found()
{
    output_error(lang('Sorry, the page could not be found.'), 404);
}

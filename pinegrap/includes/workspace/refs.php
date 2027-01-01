<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - tags: people, departments and the site's own records written
 * into a message or attached to a task.
 *
 * A tag travels inside the message text as a token - <@user:12>,
 * <@dept:3>, <#order:1045>, <#erp_account:7> - so it survives a rename, and
 * it is drawn for
 * whoever reads it at the moment they read it. A person who may open orders
 * sees "Order #1045 · Shipped · 1,250.00"; somebody who may not sees
 * "Order #1045" and nothing that would tell them more. A tag must never be a
 * way round a right the reader does not hold.
 *
 * Each tag is also a row in ws_refs, which is what lets the order screen, the
 * contact card and the product editor ask where they were talked about. The
 * records a note tags and those a workflow table row links to are kept there
 * too (source note, wtable_row), each listed only to who reaches the note or
 * the table.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/frame.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_search.php');

/**
 * Every kind of token a text can hold, whatever the reader may see: what the
 * patterns that find tokens are built from. Record types are the ones that
 * live outside the workspace and have a screen of their own: the kinds of
 * ws_record_kinds(), in its order, so a new kind is written there only.
 *
 * @return string[]
 */
function ws_record_type_keys()
{
    static $keys = null;

    if ($keys === null) {
        $keys = array_keys(ws_record_kinds());
    }

    return $keys;
}

/**
 * Every kind of site record a tag can point at, described in one place: its
 * order is the order of the kinds everywhere. ws_record_type_keys() and
 * ws_customer_types() read their kinds from here; the other lists that name
 * kinds one by one (the tags, the change catalogue, the drawer, the audit
 * trail, the assistants' scopes) still hold a new kind as well, and
 * tests/workspace_record_kinds_registry_test.php names the list a kind here
 * is missing from, or the kind a list names that is missing here.
 *
 * Per kind:
 * - prefixes: the words typed after # that pick it (ws_ref_types());
 * - right: the ws_viewer() right that shows its tag (ws_ref_types()) and that
 *   its change asks (ws_change_types()), '' when every member may;
 * - scope: the external API scope its reads need, as the assistants ask it
 *   (ws_ai_type_scope()); workspace:read when no API scope reads the kind;
 * - change: the ws_change_types() kind that writes it, '' when the Workspace
 *   never writes it (the ERP's documents are tag-only, but a sales quote,
 *   which it adds; a cart quote is tag-only too);
 * - audit: the pg_audit_tables() table a Workspace write of it is recorded
 *   on (ws_change_audit_target()), '' when the trail does not follow it;
 * - quick_edit: the record drawer edits it (ws_quick_edit_types());
 * - customer: a customer channel can be about it (ws_customer_types());
 * - module: the constant of the site feature it belongs to, '' for none; no
 *   search finds it while that is off (ws_record_module_on());
 * - address and search: only on the kinds the panel's search box
 *   (includes/panel/search.php) and the Workspace's (ws_ref_search()) both
 *   find; the kinds the panel's alone finds are in ws_panel_record_kinds().
 *   address is the kind's screen under the software directory, %d the
 *   record (ws_record_address()); a tag of a page or a file opens the page or
 *   the file itself instead (ws_refs_resolve()).
 *
 * search holds SQL that is written here and never comes from a request:
 * - from, id: the tables, under their own names, and the record's id;
 * - title: the column a result is ranked by;
 * - names: columns of names and titles, matched with the Turkish letters
 *   folded; exact: numbers, SKUs and addresses;
 * - people: pairs of a first and a last name column, a query with a space
 *   being asked of the two joined;
 * - number: a whole number typed is the record's id as well;
 * - sort: the Workspace's order (the panel orders by relevance).
 * What is found with them is kept to the reader's own by
 * ws_record_search_scope().
 *
 * Nothing here reads the database or the reader's rights: what a given
 * person may see is still ws_ref_types() and the checks of each kind.
 *
 * @return array kind => prefixes, right, scope, change, audit, quick_edit, customer, module, and address and search where both boxes find it
 */
function ws_record_kinds()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_phone_search.php');

    return array(
        'order' => array(
            'prefixes'   => array('sip', 'siparis', 'sipariş', 'order', 'o'),
            'right'      => 'ecommerce',
            'scope'      => 'orders:read',
            'change'     => 'order',
            'audit'      => 'orders',
            'quick_edit' => true,
            'customer'   => false,
            'module'     => 'ECOMMERCE',
            'address'    => 'view_order.php?id=%d',
            'search'     => array(
                'from'   => 'orders LEFT JOIN contacts ON contacts.id = orders.contact_id',
                'id'     => 'orders.id',
                'title'  => 'orders.order_number',
                'names'  => array(pg_name_search_column('orders.billing_company')),
                'exact'  => array('orders.order_number', 'contacts.email_address'),
                'people' => array(array('orders.billing_first_name', 'orders.billing_last_name'), array('contacts.first_name', 'contacts.last_name')),
                // The address, the phones, the parcels and the payment's
                // number the order carries.
                'by'     => 'pg_order_search_own_sql',
                'number' => true,
                'sort'   => 'orders.id DESC',
            ),
        ),
        'product' => array(
            'prefixes'   => array('urun', 'ürün', 'product', 'p'),
            'right'      => 'ecommerce',
            'scope'      => 'products:read',
            'change'     => 'product',
            'audit'      => 'products',
            'quick_edit' => true,
            'customer'   => false,
            'module'     => 'ECOMMERCE',
            'address'    => 'edit_product.php?id=%d',
            'search'     => array(
                'from'   => 'products',
                'id'     => 'products.id',
                'title'  => 'products.name',
                // Every column is the shared product search's.
                'names'  => array(),
                'exact'  => array(),
                'people' => array(),
                'by'     => 'pg_product_search_sql',
                'rank'   => 'pg_product_search_order_sql',
                'number' => true,
                'sort'   => 'products.enabled DESC, products.short_description',
            ),
        ),
        'product_group' => array(
            'prefixes'   => array('grup', 'urungrubu', 'ürüngrubu', 'kategori', 'group'),
            'right'      => 'ecommerce',
            'scope'      => 'products:read',
            'change'     => 'product_group',
            'audit'      => 'product_groups',
            'quick_edit' => true,
            'customer'   => false,
            'module'     => 'ECOMMERCE',
            'address'    => 'edit_product_group.php?id=%d',
            'search'     => array(
                'from'   => 'product_groups',
                'id'     => 'product_groups.id',
                'title'  => 'product_groups.name',
                'names'  => array('product_groups.name', 'product_groups.short_description'),
                'exact'  => array(),
                'people' => array(),
                'rank'   => 'ws_product_group_search_order_sql',
                'number' => true,
                'sort'   => 'product_groups.enabled DESC, product_groups.name',
            ),
        ),
        // The site's discount, never the ERP's sales quote (erp_quote).
        'offer' => array(
            'prefixes'   => array('teklif', 'kampanya', 'kupon', 'offer'),
            'right'      => 'ecommerce',
            'scope'      => 'offers:read',
            'change'     => 'offer',
            'audit'      => 'offers',
            'quick_edit' => true,
            'customer'   => false,
            'module'     => 'ECOMMERCE',
            'address'    => 'edit_offer.php?id=%d',
            'search'     => array(
                'from'   => 'offers',
                'id'     => 'offers.id',
                'title'  => 'offers.code',
                'names'  => array('offers.code', 'offers.description'),
                'exact'  => array(),
                'people' => array(),
                'number' => false,
                'sort'   => "(offers.status = 'enabled') DESC, offers.id DESC",
            ),
        ),
        // The products and quantities sent to a customer as a link that fills
        // their cart (cart_quotes), never the ERP's sales quote (erp_quote).
        // Made and changed on its own screens: the Workspace writes none.
        // Read with the order routes' scope: its screens open to the same
        // right as the order screens.
        'cart_quote' => array(
            'prefixes'   => array('sepet', 'sepetteklifi', 'cartquote'),
            'right'      => 'ecommerce',
            'scope'      => 'orders:read',
            'change'     => '',
            'audit'      => '',
            'quick_edit' => false,
            'customer'   => false,
            'module'     => 'ECOMMERCE',
        ),
        'contact' => array(
            'prefixes'   => array('kisi', 'kişi', 'contact', 'k'),
            'right'      => 'contacts',
            'scope'      => 'customers:read',
            'change'     => 'contact',
            'audit'      => 'contacts',
            'quick_edit' => true,
            'customer'   => true,
            'module'     => '',
            'address'    => 'edit_contact.php?id=%d',
            'search'     => array(
                'from'   => 'contacts',
                'id'     => 'contacts.id',
                'title'  => 'TRIM(' . ws_record_name_sql('contacts.first_name', 'contacts.last_name') . ')',
                'names'  => array(pg_name_search_column('contacts.company')),
                'exact'  => array('contacts.email_address'),
                'people' => array(array('contacts.first_name', 'contacts.last_name')),
                // Any of the contact's phone numbers, in any spelling.
                'by'     => 'pg_contact_phone_search_sql',
                'number' => false,
                'sort'   => 'contacts.id DESC',
            ),
        ),
        // A login. Its role is given on the user screen, not in the drawer.
        'user_account' => array(
            'prefixes'   => array('kullanici', 'kullanıcı', 'kul', 'user', 'u'),
            'right'      => 'users',
            'scope'      => 'workspace:read',
            'change'     => 'user',
            'audit'      => 'user',
            'quick_edit' => false,
            'customer'   => true,
            'module'     => '',
            'address'    => 'edit_user.php?id=%d',
            'search'     => array(
                'from'   => 'user',
                'id'     => 'user.user_id',
                'title'  => 'user.user_username',
                'names'  => array(pg_name_search_column('user.user_username')),
                'exact'  => array('user.user_email'),
                'people' => array(),
                'number' => true,
                'sort'   => 'user.user_username',
            ),
        ),
        'erp_account' => array(
            'prefixes'   => array('cari', 'hesap', 'account', 'a'),
            'right'      => 'erp',
            'scope'      => 'erp:read',
            'change'     => 'erp_account',
            'audit'      => '',
            'quick_edit' => true,
            'customer'   => true,
            'module'     => 'ERP_ENABLED',
        ),
        'invoice' => array(
            'prefixes'   => array('fat', 'fatura', 'invoice', 'f'),
            'right'      => 'erp',
            'scope'      => 'erp:read',
            'change'     => 'erp_invoice',
            'audit'      => '',
            'quick_edit' => false,
            'customer'   => false,
            'module'     => 'ERP_ENABLED',
        ),
        'waybill' => array(
            'prefixes'   => array('irs', 'irsaliye', 'waybill', 'i'),
            'right'      => 'erp',
            'scope'      => 'erp:read',
            'change'     => '',
            'audit'      => '',
            'quick_edit' => false,
            'customer'   => false,
            'module'     => 'ERP_ENABLED',
        ),
        // An order's shipping label; its document opens with the right of the
        // order screen (shipment_label.php).
        'label' => array(
            'prefixes'   => array('etiket', 'kargoetiketi', 'label'),
            'right'      => 'ecommerce',
            'scope'      => 'orders:read',
            'change'     => '',
            'audit'      => '',
            'quick_edit' => false,
            'customer'   => false,
            'module'     => 'ECOMMERCE',
        ),
        'receipt' => array(
            'prefixes'   => array('makbuz', 'tahsilat', 'odeme', 'ödeme', 'receipt', 'm'),
            'right'      => 'erp_cash',
            'scope'      => 'erp_cash:read',
            'change'     => '',
            'audit'      => '',
            'quick_edit' => false,
            'customer'   => false,
            'module'     => 'ERP_ENABLED',
        ),
        'edoc' => array(
            'prefixes'   => array('gelen', 'ebelge', 'e-belge', 'edoc', 'e'),
            'right'      => 'erp',
            'scope'      => 'erp:read',
            'change'     => '',
            'audit'      => '',
            'quick_edit' => false,
            'customer'   => false,
            'module'     => 'ERP_ENABLED',
        ),
        'erp_quote' => array(
            'prefixes'   => array('satis', 'satış', 'satisteklifi', 'satışteklifi', 'salesquote'),
            'right'      => 'erp',
            'scope'      => 'erp:read',
            'change'     => 'erp_quote',
            'audit'      => '',
            'quick_edit' => false,
            'customer'   => false,
            'module'     => 'ERP_ENABLED',
        ),
        'form' => array(
            'prefixes'   => array('form', 'basvuru', 'başvuru', 'talep'),
            'right'      => 'forms',
            'scope'      => 'forms:read',
            'change'     => 'form',
            'audit'      => '',
            'quick_edit' => false,
            'customer'   => false,
            'module'     => 'FORMS',
            // A submission. The panel's search lists a form by its page, which
            // is found and opened as the kind page.
            'address'    => 'edit_submitted_form.php?id=%d',
            'search'     => array(
                'from'   => 'forms LEFT JOIN custom_form_pages ON custom_form_pages.page_id = forms.page_id LEFT JOIN page ON page.page_id = forms.page_id',
                'id'     => 'forms.id',
                'title'  => 'forms.reference_code',
                'names'  => array('custom_form_pages.form_name'),
                'exact'  => array('forms.reference_code'),
                'people' => array(),
                // The title of a collection's record: a book, a listing.
                'by'     => 'ws_form_title_search_sql',
                'number' => false,
                'sort'   => 'forms.id DESC',
            ),
        ),
        'calendar_event' => array(
            'prefixes'   => array('etkinlik', 'takvim', 'event', 't'),
            'right'      => 'calendars',
            'scope'      => 'calendars:read',
            'change'     => 'calendar_event',
            'audit'      => 'calendar_events',
            'quick_edit' => true,
            'customer'   => false,
            'module'     => 'CALENDARS',
        ),
        // An appointment of the staff agenda (bookings). Every member may tag
        // one; below the managers only the staff member's own bookings
        // resolve (pg_booking_agenda_scope()). Changed on the agenda, never
        // from the Workspace: a status move mails the customer and frees or
        // takes a slot (pg_booking_changed()).
        'booking' => array(
            'prefixes'   => array('randevu', 'rezervasyon', 'booking', 'appointment'),
            'right'      => '',
            'scope'      => 'bookings:read',
            'change'     => '',
            'audit'      => '',
            'quick_edit' => false,
            'customer'   => false,
            'module'     => 'CALENDARS',
            'address'    => 'edit_booking.php?id=%d',
            'search'     => array(
                'from'   => 'bookings LEFT JOIN booking_services ON booking_services.id = bookings.service_id',
                'id'     => 'bookings.id',
                'title'  => 'bookings.name',
                'names'  => array(pg_name_search_column('bookings.name'), 'booking_services.name'),
                'exact'  => array('bookings.email', 'bookings.phone'),
                'people' => array(),
                // The phone number in any other spelling.
                'by'     => 'pg_booking_phone_search_sql',
                'number' => true,
                'sort'   => 'bookings.start_at DESC, bookings.id',
            ),
        ),
        'file' => array(
            'prefixes'   => array('dosya', 'file', 'd'),
            'right'      => '',
            'scope'      => 'files:read',
            'change'     => 'file',
            'audit'      => 'files',
            'quick_edit' => false,
            'customer'   => false,
            'module'     => '',
            'address'    => 'view_folders.php?file=%d&window=1',
            'search'     => array(
                'from'   => 'files',
                'id'     => 'files.id',
                'title'  => 'files.name',
                'names'  => array('files.name'),
                'exact'  => array(),
                'people' => array(),
                'number' => false,
                'sort'   => 'files.timestamp DESC',
            ),
        ),
        'page' => array(
            'prefixes'   => array('sayfa', 'page', 's'),
            'right'      => '',
            'scope'      => 'pages:read',
            'change'     => 'page',
            'audit'      => 'page',
            'quick_edit' => false,
            'customer'   => false,
            'module'     => '',
            'address'    => 'edit_page.php?id=%d',
            'search'     => array(
                'from'   => 'page',
                'id'     => 'page.page_id',
                'title'  => 'page.page_name',
                'names'  => array('page.page_name'),
                'exact'  => array(),
                'people' => array(),
                'number' => false,
                'sort'   => 'page.page_name',
            ),
        ),
    );
}

/**
 * The record kinds only the panel's search box (includes/panel/search.php)
 * finds, in the shape of ws_record_kinds() and beside it: the Workspace has
 * no tag, no right and no change for them, so none of the lists built from
 * that function (ws_record_type_keys(), ws_ref_types(), the pickers, the
 * API) offers them. A kind stands in one of the two only.
 *
 * Per kind:
 * - role: the last role its screens open to (1: administrators and
 *   designers, 2: managers too), asked by the caller as a right is;
 * - module: as in ws_record_kinds();
 * - address: as in ws_record_kinds(), or one for each value of the column
 *   address_by, '' standing for any other value;
 * - search: from, id, title, names, exact and people as in
 *   ws_record_kinds(). There is no number: what is typed is matched as it
 *   stands, "#2024" being part of a name here. There is no sort: the panel
 *   orders by relevance. detail is the column shown under the name, '' for
 *   none.
 * Which rows are found is up to ws_record_search_scope(). Pure.
 *
 * @return array kind => role, module, address, search, and address_by where the address depends on a column
 */
function ws_panel_record_kinds()
{
    return array(
        'menu' => array(
            'role'    => 1,
            'module'  => '',
            'address' => 'edit_menu.php?id=%d',
            'search'  => array(
                'from'   => 'menus',
                'id'     => 'menus.id',
                'title'  => 'menus.name',
                'names'  => array('menus.name'),
                'exact'  => array(),
                'people' => array(),
                'detail' => '',
            ),
        ),
        // The calendar itself; its events are the kind calendar_event.
        'calendar' => array(
            'role'    => 2,
            'module'  => 'CALENDARS',
            'address' => 'edit_calendar.php?id=%d',
            'search'  => array(
                'from'   => 'calendars',
                'id'     => 'calendars.id',
                'title'  => 'calendars.name',
                'names'  => array('calendars.name'),
                'exact'  => array(),
                'people' => array(),
                'detail' => '',
            ),
        ),
        // A campaign profile.
        'email_campaign' => array(
            'role'    => 2,
            'module'  => '',
            'address' => 'edit_email_campaign_profile.php?id=%d',
            'search'  => array(
                'from'   => 'email_campaign_profiles',
                'id'     => 'email_campaign_profiles.id',
                'title'  => 'email_campaign_profiles.name',
                'names'  => array('email_campaign_profiles.name'),
                'exact'  => array(),
                'people' => array(),
                'detail' => '',
            ),
        ),
        'style' => array(
            'role'    => 1,
            'module'  => '',
            'address' => array(
                'custom' => 'edit_custom_style.php?id=%d',
                'system' => 'edit_system_style.php?id=%d',
                ''       => 'view_styles.php',
            ),
            'address_by' => 'style.style_type',
            'search'  => array(
                'from'   => 'style',
                'id'     => 'style.style_id',
                'title'  => 'style.style_name',
                'names'  => array('style.style_name'),
                'exact'  => array(),
                'people' => array(),
                'detail' => '',
            ),
        ),
        // Common and designer regions share a table (cregion_designer_type).
        'common_region' => array(
            'role'    => 1,
            'module'  => '',
            'address' => 'edit_common_region.php?id=%d',
            'search'  => array(
                'from'   => 'cregion',
                'id'     => 'cregion.cregion_id',
                'title'  => 'cregion.cregion_name',
                'names'  => array('cregion.cregion_name'),
                'exact'  => array(),
                'people' => array(),
                'detail' => '',
            ),
        ),
        'design_region' => array(
            'role'    => 1,
            'module'  => '',
            'address' => 'edit_designer_region.php?id=%d',
            'search'  => array(
                'from'   => 'cregion',
                'id'     => 'cregion.cregion_id',
                'title'  => 'cregion.cregion_name',
                'names'  => array('cregion.cregion_name'),
                'exact'  => array(),
                'people' => array(),
                'detail' => '',
            ),
        ),
        'login_region' => array(
            'role'    => 1,
            'module'  => '',
            'address' => 'edit_login_region.php?id=%d',
            'search'  => array(
                'from'   => 'login_regions',
                'id'     => 'login_regions.id',
                'title'  => 'login_regions.name',
                'names'  => array('login_regions.name'),
                'exact'  => array(),
                'people' => array(),
                'detail' => '',
            ),
        ),
        'short_link' => array(
            'role'    => 2,
            'module'  => '',
            'address' => 'edit_short_link.php?id=%d',
            'search'  => array(
                'from'   => 'short_links',
                'id'     => 'short_links.id',
                'title'  => 'short_links.name',
                'names'  => array('short_links.name'),
                'exact'  => array(),
                'people' => array(),
                'detail' => 'short_links.destination_type',
            ),
        ),
    );
}

/**
 * A kind's entry in ws_record_kinds() or, for a kind the panel's search box
 * alone finds, in ws_panel_record_kinds(). Pure.
 *
 * @param string $kind
 * @return array empty for a kind in neither
 */
function ws_searched_record_kind($kind)
{
    return ws_record_kinds()[$kind] ?? ws_panel_record_kinds()[$kind] ?? array();
}

/**
 * The tables a kind's search reads, as SQL. An order from before its contact
 * number was the contact's is found by what it says itself, never by the
 * contact's name or address.
 *
 * @param string $kind
 * @return string
 */
function ws_record_search_from($kind)
{
    return ws_searched_record_kind($kind)['search']['from'] . (($kind === 'order') ? pg_contact_since_sql('orders', null) : '');
}

/**
 * The address of a record's own screen, '' for a kind with none in
 * ws_record_kinds() or ws_panel_record_kinds(). Pure.
 *
 * @param string $kind
 * @param int    $id
 * @param string $base the software directory's address, with its last slash
 * @param string $by   the record's value of the kind's address_by column
 * @return string
 */
function ws_record_address($kind, $id, $base, $by = '')
{
    $address = ws_searched_record_kind($kind)['address'] ?? '';

    if (is_array($address)) {
        $address = $address[(string) $by] ?? $address[''];
    }

    return ($address === '') ? '' : $base . sprintf($address, (int) $id);
}

/**
 * Whether the site feature a kind belongs to is on (Site Settings,
 * Features). A closed feature's records keep their tags, but neither search
 * box offers them, as the menu offers none of its screens. The orders of a
 * shop that is switched off are the exception (pg_shop_part_open()).
 *
 * @param string $kind
 * @return bool
 */
function ws_record_module_on($kind)
{
    $module = ws_searched_record_kind($kind)['module'] ?? '';

    return ($module === '') || (defined($module) && (constant($module) == true))
        || (($kind === 'order') && pg_shop_part_open('orders'));
}

/**
 * A first and a last name column as one SQL text. CONCAT_WS() leaves out a
 * half that is NULL, where CONCAT() would answer NULL for the whole name;
 * REPLACE() makes one space of the two a name saved with a space at its end
 * gives. Both are kept few: the expression is worked out for every row, up
 * to three times (pg_list_search_where()). Pure.
 *
 * @param string $first
 * @param string $last
 * @return string
 */
function ws_record_name_sql($first, $last)
{
    return "REPLACE(CONCAT_WS(' ', $first, $last), '  ', ' ')";
}

/**
 * The query with every run of white space as one space; text that is not
 * valid UTF-8 stays as it is. Pure.
 *
 * @param string $query
 * @return string
 */
function ws_record_search_spaced($query)
{
    $spaced = preg_replace('/\s+/u', ' ', (string) $query);

    return is_string($spaced) ? $spaced : (string) $query;
}

/**
 * The WHERE condition that finds a kind's records by what is typed, over the
 * columns ws_record_kinds() or ws_panel_record_kinds() gives it: the one the
 * panel's search box and the Workspace's both ask. Nothing typed matches every record. Pure when $match
 * is.
 *
 * @param string   $kind  a kind with a search part
 * @param string   $query as typed; "#1045" is the number 1045 for a kind of
 *                        ws_record_kinds()
 * @param callable $match (array names, string[] exact, string query), a name
 *                        being an expression or a pg_name_search_column(): the
 *                        caller's condition, one of its columns holding the
 *                        query; the two boxes fold the Turkish letters under
 *                        rules of their own
 * @return string parenthesised SQL condition
 */
function ws_record_search_where($kind, $query, $match)
{
    $search = ws_searched_record_kind($kind)['search'];
    $query = trim((string) $query);

    if ($query === '') {
        return '(1 = 1)';
    }

    $number = isset($search['number']) ? ws_ref_search_number($query) : '';
    $query = ($number !== '') ? $number : $query;
    $spaced = ws_record_search_spaced($query);
    $names = $search['names'];
    $joined = array();

    foreach ($search['people'] as $person) {
        if (strpos($spaced, ' ') === false) {
            $names[] = pg_name_search_column($person[0]);
            $names[] = pg_name_search_column($person[1]);
        } else {
            $joined[] = pg_name_search_column(ws_record_name_sql($person[0], $person[1]));
        }
    }

    $parts = array();

    if ($names || $search['exact']) {
        $parts[] = call_user_func($match, $names, $search['exact'], $query);
    }

    // A kind with a search of its own: a product by its codes and name, an
    // order by the address, phone or parcel it carries ('' when what is
    // typed can be none of them).
    $own = isset($search['by']) ? (string) call_user_func($search['by'], $query) : '';

    if ($own !== '') {
        $parts[] = $own;
    }

    if ($joined) {
        $parts[] = call_user_func($match, $joined, array(), $spaced);
    }

    if ($number !== '' && $search['number']) {
        $parts[] = $search['id'] . " = '" . (int) $number . "'";
    }

    return '(' . implode(' OR ', $parts) . ')';
}

/**
 * Which of a kind's records a search may find for this reader, for both
 * search boxes: those whose screen would open for them, none in the Recycle
 * Bin, no unfinished order and no held booking. The right to the kind itself
 * (a panel kind's role) is the caller's to ask.
 *
 * @param string $kind   a kind with a search part
 * @param array  $reader id and role; folder_ids, the folders they may edit,
 *                       when the caller has read them already
 * @return string '' or SQL conditions, each starting with " AND "
 */
function ws_record_search_scope($kind, $reader)
{
    $role = (int) $reader['role'];

    $folder = function ($column) use ($role, $reader) {
        $ids = ($role >= 3) ? ($reader['folder_ids'] ?? get_folders_that_user_has_access_to((int) $reader['id'])) : array();

        return pg_panel_search_scope_sql('folder', $role, $column, $ids);
    };

    switch ($kind) {
        case 'page':
            // A draft is found by who may edit the folder it is published to.
            return (($role >= 3) ? ' AND ' . pg_page_judged_folder_sql($reader['folder_ids'] ?? get_folders_that_user_has_access_to((int) $reader['id'])) : '') . pg_designer_not_binned_sql('page.page_folder');

        case 'file':
            // Design files for designers and up only, never a document the
            // ERP module keeps, as the file window opens them; nor a
            // volunteer's document, which its programme's people alone open.
            return $folder('files.folder') . pg_designer_not_binned_sql('files.folder')
                . (($role > 1) ? ' AND files.design = 0' : '')
                . (waf_table_has_column('files', 'erp_doc_type') ? " AND files.erp_doc_type = ''" : '')
                . pg_volunteer_doc_files_sql('files.name');

        case 'form':
            return ($role >= 3) ? ' AND ' . pg_page_judged_folder_sql($reader['folder_ids'] ?? get_folders_that_user_has_access_to((int) $reader['id'])) : '';

        case 'user_account':
            return pg_panel_search_scope_sql('user_role', $role, 'user.user_role');

        case 'contact':
            return ($role >= 3) ? ' AND ' . pg_contact_owner_sql((int) $reader['id'], 'contacts.id') : '';

        case 'product':
            return pg_catalog_bin_live_sql('products');

        case 'product_group':
            return pg_catalog_bin_live_sql('product_groups');

        case 'offer':
            return '';

        case 'order':
            return " AND orders.status <> 'incomplete'";

        case 'booking':
            if (!pg_booking_ready()) {
                return ' AND (0 = 1)';
            }

            require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda.php');
            $scope = pg_booking_agenda_user_scope(array('id' => (int) $reader['id'], 'role' => $role));

            return ($scope === false) ? ' AND (0 = 1)' : " AND bookings.status <> 'held'" . pg_booking_agenda_scope_sql($scope);

        case 'menu':
        case 'calendar':
        case 'style':
        case 'login_region':
            return '';

        case 'email_campaign':
            // A profile a flow was made of opens that flow, which an account
            // taken out of the Workspace's team may not read; the profile
            // list no longer shows it either.
            if (!pg_flows_enabled() || ws_rights(array('id' => (int) $reader['id'], 'role' => $role))['member']) {
                return '';
            }

            require_once(PG_FUNCTIONS_DIR . '/includes/fn/campaign_profile_switch.php');

            return pg_profile_flow_left_sql(pg_profile_flow_converted());

        case 'common_region':
            return " AND cregion.cregion_designer_type = 'no'";

        case 'design_region':
            return " AND cregion.cregion_designer_type = 'yes'";

        case 'short_link':
            // A link with a token for its address has no name to edit, and
            // one in the Recycle Bin is refused by its screen.
            return " AND short_links.name <> ''" . (pg_schema_has('short_links', 'recycled') ? " AND short_links.recycled = '0'" : '');
    }

    return ' AND (0 = 1)';
}

/**
 * @return string[] people, records and the workspace's own things; app is an
 *                  application that can be asked (Claude, <@app:N>); message
 *                  is another message pointed at (message_refs.php)
 */
function ws_tag_type_keys()
{
    return array_merge(array('user', 'dept', 'app'), ws_record_type_keys(), array('task', 'plan', 'channel', 'message'));
}

/**
 * The regular expression alternation of every token type, for the patterns
 * that find tokens in a text.
 *
 * @return string
 */
function ws_token_types_pattern()
{
    return implode('|', ws_tag_type_keys());
}

/**
 * The kinds of record a tag may point at, for this reader.
 *
 * @param array $viewer
 * @return array type => label, icon, prefixes typed after # to pick the type,
 *               record (a record with a screen of its own, outside the workspace)
 */
function ws_ref_types($viewer)
{
    $types = array();

    $add = function ($key, $label, $icon, $prefixes, $record = true) use (&$types) {
        $types[$key] = array('label' => $label, 'icon' => $icon, 'prefixes' => $prefixes, 'record' => $record);
    };

    if ($viewer['ecommerce']) {
        $add('order', lang('Order'), 'bi-bag-check', array('sip', 'siparis', 'sipariş', 'order', 'o'));
        $add('product', lang('Product'), 'bi-box-seam', array('urun', 'ürün', 'product', 'p'));
        $add('product_group', lang('Product Group'), 'bi-collection', array('grup', 'urungrubu', 'ürüngrubu', 'kategori', 'group'));
        $add('offer', lang('Offer'), 'bi-tag', array('teklif', 'kampanya', 'kupon', 'offer'));
        // The product list sent to a customer as a link (cart_quotes): neither
        // the offer's "teklif" nor the sales quote's "satis" picks it.
        $add('cart_quote', lang('Cart quote'), 'bi-cart3', array('sepet', 'sepetteklifi', 'cartquote'));
        $add('label', lang('Shipping Label'), 'bi-upc-scan', array('etiket', 'kargoetiketi', 'label'));
    }

    // A contact (the address book), a user (a login) and a current account
    // (the ERP's customer or supplier) are three different things; each has
    // a tag of its own.
    if ($viewer['contacts']) {
        $add('contact', lang('Contact'), 'bi-person-vcard', array('kisi', 'kişi', 'contact', 'k'));
    }

    if ($viewer['users']) {
        $add('user_account', lang('User'), 'bi-person-badge', array('kullanici', 'kullanıcı', 'kul', 'user', 'u'));
    }

    if ($viewer['erp']) {
        $add('erp_account', lang('Current account'), 'bi-building', array('cari', 'hesap', 'account', 'a'));
        $add('invoice', lang('Invoice'), 'bi-receipt', array('fat', 'fatura', 'invoice', 'f'));
        $add('waybill', lang('Delivery Note'), 'bi-truck', array('irs', 'irsaliye', 'waybill', 'i'));
    }

    if ($viewer['erp_cash']) {
        $add('receipt', lang('Cash receipt'), 'bi-cash-coin', array('makbuz', 'tahsilat', 'odeme', 'ödeme', 'receipt', 'm'));
    }

    if ($viewer['erp']) {
        $add('edoc', lang('Incoming e-invoice'), 'bi-envelope-paper', array('gelen', 'ebelge', 'e-belge', 'edoc', 'e'));
        // The ERP's priced offer to an account (erp_quotes), never the
        // site's discount: an Offer keeps "teklif", so no prefix is shared.
        $add('erp_quote', lang('Sales quote'), 'bi-file-earmark-text', array('satis', 'satış', 'satisteklifi', 'satışteklifi', 'salesquote'));
    }

    if ($viewer['forms']) {
        $add('form', lang('Form'), 'bi-ui-checks', array('form', 'basvuru', 'başvuru', 'talep'));
    }

    if ($viewer['calendars']) {
        $add('calendar_event', lang('Calendar Event'), 'bi-calendar-event', array('etkinlik', 'takvim', 'event', 't'));
    }

    // Every member may tag a booking; which ones resolve is the agenda's
    // rule (ws_refs_resolve()).
    $add('booking', lang('Booking'), 'bi-calendar-check', array('randevu', 'rezervasyon', 'booking', 'appointment'));
    $add('file', lang('File'), 'bi-file-earmark', array('dosya', 'file', 'd'));
    $add('page', lang('Page'), 'bi-window', array('sayfa', 'page', 's'));
    $add('task', lang('Task'), 'bi-check2-square', array('gorev', 'görev', 'task', 'g'), false);
    $add('plan', lang('Plan item'), 'bi-calendar-week', array('plan', 'izin', 'toplanti', 'toplantı', 'ziyaret'), false);
    $add('channel', lang('Channel'), 'bi-hash', array('kanal', 'channel', 'c'), false);

    return $types;
}

/**
 * Every tag in a text, in order of appearance.
 *
 * @param string $body
 * @return array[] sigil, type, id
 */
function ws_tokens($body)
{
    $out = array();

    if (preg_match_all('/<([@#])(' . ws_token_types_pattern() . '):([0-9]{1,10})>/', (string) $body, $matches, PREG_SET_ORDER)) {
        foreach ($matches as $match) {
            $out[] = array('sigil' => $match[1], 'type' => $match[2], 'id' => (int) $match[3]);
        }
    }

    return $out;
}

/**
 * Keeps only tokens whose sigil and type belong together, so a text cannot
 * mention an order with @ or a person with #. A tag that names a kind of
 * change is first said as its record's tag or in words (kind_tags.php).
 *
 * @param string $body
 * @return string
 */
function ws_tokens_normalise($body)
{
    // The catalogue is read only for a text that holds such a tag.
    if (preg_match('/<#(?!(?:' . ws_token_types_pattern() . '):)[a-z][a-z_]{1,40}:[0-9]{1,10}>/', (string) $body)) {
        $body = ws_kind_tags_said($body, ws_change_types());
    }

    return preg_replace_callback('/<([@#])(' . ws_token_types_pattern() . '):([0-9]{1,10})>/', function ($match) {
        $people = in_array($match[2], array('user', 'dept', 'app'), true);

        if (($match[1] === '@') !== $people) {
            return '';
        }

        return $match[0];
    }, (string) $body);
}

/**
 * A mention typed by hand, as the tag a pick from the @ list writes: a word
 * @name (not after a letter, a digit, @, ., < or -, the boundary of
 * ws_message_tags(), so an e-mail address or a tag's own text never
 * matches) becomes <@app:N> when name is the handle of an agent the
 * channel's @ list offers, else <@user:N> when exactly one team member has
 * that username (folded as ws_command_fold() folds it) and may read the
 * channel. Everything else stays as typed: everyone, the assistants, an
 * alias, a username two people share, a prefix, a display name, a
 * department. A handle of $apps is looked up last, and only when no team
 * member has the name. Punctuation after the name stays; nothing inside a code
 * span, a fenced block or a web address changes. Pure.
 *
 * @param string  $body
 * @param array[] $agents ws_agent_picker_entries(): label (@handle), token (<@app:N>)
 * @param array[] $people id, username, reads (false: may not read the channel)
 * @param array[] $apps   ws_app_typed_entries(): label (@handle), token (<@app:N>)
 * @return string
 */
function ws_mentions_typed($body, $agents, $people, $apps = array())
{
    $body = (string) $body;

    if (strpos($body, '@') === false) {
        return $body;
    }

    $read = function ($entries) {
        $handles = array();

        foreach ((array) $entries as $entry) {
            $handle = ltrim((string) ($entry['label'] ?? ''), '@');
            $token = (string) ($entry['token'] ?? '');

            if (($handle !== '') && preg_match('/^<@app:[0-9]{1,10}>$/', $token)) {
                require_once(PG_FUNCTIONS_DIR . '/includes/workspace/commands.php');

                $handles[ws_command_fold($handle)] = $token;
            }
        }

        return $handles;
    };

    $handles = $read($agents);
    $app_handles = $read($apps);

    $names = array();

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/commands.php');

    foreach ((array) $people as $person) {
        $name = ws_command_fold((string) ($person['username'] ?? ''));

        if ($name !== '') {
            $names[$name][] = $person;
        }
    }

    $find = function ($word) use ($handles, $names, $app_handles) {
        $folded = ws_command_fold($word);

        // Everyone and the assistants are read as words (ws_message_everyone(),
        // the assistants' own patterns).
        if (in_array($folded, array('herkes', 'everyone', 'hepsi', 'ai', 'claude'), true)) {
            return null;
        }

        if (isset($handles[$folded])) {
            return $handles[$folded];
        }

        $found = $names[$folded] ?? array();

        if (empty($found)) {
            return $app_handles[$folded] ?? null;
        }

        if ((count($found) !== 1) || (isset($found[0]['reads']) && !$found[0]['reads'])) {
            return null;
        }

        return '<@user:' . (int) $found[0]['id'] . '>';
    };

    $lines = explode("\n", $body);
    $fenced = ws_code_fence_lines($lines);

    foreach ($lines as $index => $line) {
        if (isset($fenced[$index]) || (strpos($line, '@') === false)) {
            continue;
        }

        // Kept as written: a code span, a link's address, a web address.
        $parts = preg_split('/(`[^`]*`|\]\([^)\s]*\)|(?:https?:\/\/|www\.)\S+)/u', $line, -1, PREG_SPLIT_DELIM_CAPTURE);

        foreach ($parts as $at => $part) {
            if ($at % 2) {
                continue;
            }

            $parts[$at] = preg_replace_callback('/(?<![\w@.<-])@([\p{L}\p{N}_][\p{L}\p{N}_.-]*)/u', function ($match) use ($find) {
                // A dot or a hyphen after the name is the sentence's, unless
                // the username holds it.
                $word = $match[1];
                $short = rtrim($word, '.-');

                foreach (array_unique(array($word, $short)) as $name) {
                    $token = ($name !== '') ? $find($name) : null;

                    if ($token !== null) {
                        return $token . substr($word, strlen($name));
                    }
                }

                return $match[0];
            }, $part);
        }

        $lines[$index] = implode('', $parts);
    }

    return implode("\n", $lines);
}

/**
 * ws_mentions_typed() with the channel's own @ list: the agents it offers,
 * shared with a guest or not, the team, a person reading it when the
 * channel is public or they are in it, and the other applications
 * (ws_app_typed_entries()), read only when a typed name is left over. A guest's words never pass here
 * (ws_guest_send()), so a handle a guest types stays text.
 *
 * @param string     $body
 * @param array|null $channel
 * @return string
 */
function ws_mentions_typed_channel($body, $channel)
{
    static $lists = array();

    if (!is_array($channel) || (strpos((string) $body, '@') === false) || !function_exists('ws_team_members')) {
        return (string) $body;
    }

    $id = (int) $channel['id'];

    if (!isset($lists[$id])) {
        $agents = (function_exists('ws_agent_reach_rows') && function_exists('ws_agent_picker_entries'))
            ? ws_agent_picker_entries(ws_agent_reach_rows($channel)) : array();
        $members = ($channel['kind'] === 'public') ? null
            : array_flip(array_map('intval', (array) db_values("SELECT user_id FROM ws_channel_members WHERE channel_id = '" . $id . "'")));
        $people = array();

        foreach (ws_team_members() as $person) {
            $people[] = array('id' => (int) $person['id'], 'username' => (string) $person['username'], 'reads' => ($members === null) || isset($members[(int) $person['id']]));
        }

        $lists[$id] = array($agents, $people);
    }

    $body = ws_mentions_typed($body, $lists[$id][0], $lists[$id][1]);

    if (!function_exists('ws_app_typed_entries') || !preg_match('/(?<![\w@.<-])@[\p{L}\p{N}_]/u', $body)) {
        return $body;
    }

    if (!isset($lists[$id][2])) {
        $lists[$id][2] = ws_app_typed_entries($channel);
    }

    return ws_mentions_typed($body, $lists[$id][0], $lists[$id][1], $lists[$id][2]);
}

/**
 * The contacts among these that were merged into another one since, with
 * the contact that stayed (pg_contact_merged_into()): a text written before
 * the merge still names the old number. Who may see that contact is asked by
 * the caller.
 *
 * @param int[]    $ids
 * @param int|null $at when the text that names them was written, null for one
 *                     of today (pg_contact_merged_into())
 * @return array old id => id of the contact that stayed
 */
function ws_contacts_stayed($ids, $at = null)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_merged_into.php');

    $stayed = array();

    foreach ((array) $ids as $id) {
        $into = pg_contact_merged_into((int) $id, $at);

        if (($into > 0) && ($into !== (int) $id)) {
            $stayed[(int) $id] = $into;
        }
    }

    return $stayed;
}

/**
 * A text's tags as ws_refs keeps them: a contact merged away stands for the
 * one that stayed, so a text saved again stays in that contact's history,
 * and a text naming both holds one tag. Pure but for $read.
 *
 * @param array[]       $tokens type, id
 * @param callable|null $read   contact ids, day => old id => the one that stayed; ws_contacts_stayed()
 * @param int|null      $at     when the text was written, null for one of today
 * @param int[]|null    $dated  the contacts $at is asked for, null for all;
 *                              the others are tags of today
 * @return array[]
 */
function ws_ref_tokens_stayed($tokens, $read = null, $at = null, $dated = null)
{
    $contacts = array();

    foreach ((array) $tokens as $token) {
        if ($token['type'] === 'contact') {
            $contacts[(int) $token['id']] = (int) $token['id'];
        }
    }

    $stayed = array();
    $old = ($at === null) ? array() : (($dated === null) ? $contacts : array_intersect($contacts, array_map('intval', $dated)));

    foreach (array(array($old, $at), array(array_diff($contacts, $old), null)) as $group) {
        $stayed += empty($group[0]) ? array() : call_user_func($read ?: 'ws_contacts_stayed', $group[0], $group[1]);
    }

    if (empty($stayed)) {
        return (array) $tokens;
    }

    $out = array();

    foreach ((array) $tokens as $token) {
        if ($token['type'] === 'contact') {
            $token['id'] = $stayed[(int) $token['id']] ?? (int) $token['id'];
        }

        $out[$token['type'] . ':' . $token['id']] = $token;
    }

    return array_values($out);
}

/**
 * The contacts a text written before names by the numbers of its day: those
 * it already had, but for one ws_refs keeps for it under that number, as a
 * merge moves the tags it finds.
 *
 * @param string  $source_type
 * @param int     $source_id
 * @param array[] $was the tags the text had
 * @return int[]
 */
function ws_ref_contacts_dated($source_type, $source_id, $was)
{
    $ids = array();

    foreach ((array) $was as $token) {
        if ($token['type'] === 'contact') {
            $ids[] = (int) $token['id'];
        }
    }

    return empty($ids) ? array() : array_diff($ids, array_map('intval', (array) db_values("SELECT ref_id FROM ws_refs
        WHERE source_type = '" . e($source_type) . "' AND source_id = '" . (int) $source_id . "' AND ref_type = 'contact'")));
}

/**
 * Writes the tags of one message or task into ws_refs, replacing what was
 * there for it.
 *
 * @param string       $source_type 'message' | 'task'
 * @param int          $source_id
 * @param int          $channel_id
 * @param array        $tokens      ws_tokens() output, or [type, id] pairs
 * @param int|null     $at          when a text that was there before was
 *                                  written, null for a new one
 * @param array[]|null $was         the tags it had, when it is being changed
 */
function ws_refs_store($source_type, $source_id, $channel_id, $tokens, $at = null, $was = null)
{
    $dated = ($at === null) ? null : ws_ref_contacts_dated($source_type, $source_id, $was ?? $tokens);

    db("DELETE FROM ws_refs WHERE source_type = '" . e($source_type) . "' AND source_id = '" . (int) $source_id . "'");

    $seen = array();
    $values = array();
    $now = time();

    foreach (ws_ref_tokens_stayed($tokens, null, $at, $dated) as $token) {
        $key = $token['type'] . ':' . (int) $token['id'];

        // Asking an application is not talking about a record.
        if (isset($seen[$key]) || ((int) $token['id'] <= 0) || ($token['type'] === 'app')) {
            continue;
        }

        $seen[$key] = true;

        $values[] = "('" . e($source_type) . "', '" . (int) $source_id . "', '" . (int) $channel_id . "', '"
            . e($token['type']) . "', '" . (int) $token['id'] . "', '" . $now . "')";
    }

    if (!empty($values)) {
        db("INSERT INTO ws_refs (source_type, source_id, channel_id, ref_type, ref_id, created_at)
            VALUES " . implode(', ', $values));
    }
}

/**
 * The texts whose tags ws_refs keeps, as its source_type names them:
 * messages and tasks, and since 2026.11.0 (11.0.116) notes and the rows of
 * workflow tables, whose tags are written once the column takes them
 * (ws_ref_sources_ready()).
 *
 * @return string[]
 */
function ws_ref_source_types()
{
    return array('message', 'task', 'note', 'wtable_row');
}

/**
 * The ids of ws_refs rows grouped by the text each tag was written in, per
 * source of ws_ref_source_types(), each id once, in the order read. A row of
 * any other source is left out rather than read as one of these: its id
 * belongs to another table, and who may see it is that source's own check.
 * That includes the '' an ENUM column keeps, under the site's non-strict
 * sql_mode, for a value it does not list.
 *
 * @param array[] $rows source_type, source_id
 * @return array source type => int[] (id => id)
 */
function ws_ref_sources($rows)
{
    $out = array_fill_keys(ws_ref_source_types(), array());

    foreach ((array) $rows as $row) {
        $type = (string) ($row['source_type'] ?? '');
        $id = (int) ($row['source_id'] ?? 0);

        if (isset($out[$type]) && ($id > 0)) {
            $out[$type][$id] = $id;
        }
    }

    return $out;
}

/**
 * The seconds one run of the general job gives the backfill of older notes
 * and table rows (ws_ref_sources_backfill_run()), and how many it reads at a
 * time.
 */
define('WS_REF_BACKFILL_SECONDS', 5);
define('WS_REF_BACKFILL_BATCH', 100);

/**
 * Does ws_refs take the tags of notes and workflow table rows: is its
 * source_type a VARCHAR (2026.11.0, 11.0.116)? On the ENUM('message','task')
 * of 2026.4.4 such a row would be kept as '' (the site's sql_mode is not
 * strict), and the files land before the step runs, so their writers
 * (ws_ref_source_write()) and the backfill wait for it. The readers need not:
 * ws_ref_sources() leaves an unknown source out. Asked once a request.
 *
 * @return bool
 */
function ws_ref_sources_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = (strpos(pg_schema_column_type('ws_refs', 'source_type'), 'varchar(') === 0);
    }

    return $ready;
}

/**
 * The records a note's text tags, as ws_refs keeps them for it: the record
 * tokens (<#order:1045>) whose sign belongs to their kind, each once, in the
 * order written. People, departments, applications, tasks, plan items and
 * channels are left out: only a record's own screen and a customer's history
 * ask where it was written about. Pure.
 *
 * @param string $body
 * @return array[] type, id
 */
function ws_note_ref_tokens($body)
{
    $records = array_flip(ws_record_type_keys());
    $out = array();

    foreach (ws_tokens(ws_tokens_normalise((string) $body)) as $token) {
        if (isset($records[$token['type']]) && ($token['id'] > 0)) {
            $out[$token['type'] . ':' . $token['id']] = array('type' => $token['type'], 'id' => $token['id']);
        }
    }

    return array_values($out);
}

/**
 * The records a workflow table row points at, as ws_refs keeps them for it:
 * its record-link cells ({kind, id}) in the link columns the table has now,
 * whose kind is a record's (ws_record_type_keys()), and the rows its row
 * link cells point at (type wtable_row, wtable_links.php), each once. The
 * cell of a deleted column, kept in the row's JSON until the row is next
 * written, does not count. Pure.
 *
 * @param array $columns column id => column (type), ws_wtable_columns()
 * @param array $cells   column id => stored value
 * @return array[] type, id
 */
function ws_wtable_row_ref_tokens($columns, $cells)
{
    $records = array_flip(ws_record_type_keys());
    $out = array();

    foreach ((array) $cells as $column_id => $value) {
        $type = $columns[(string) $column_id]['type'] ?? '';

        if (($type === 'row') && is_numeric($value) && ((int) $value > 0)) {
            $out['wtable_row:' . (int) $value] = array('type' => 'wtable_row', 'id' => (int) $value);
            continue;
        }

        if (($type !== 'link') || !is_array($value)) {
            continue;
        }

        $kind = is_string($value['kind'] ?? null) ? $value['kind'] : '';
        $id = is_numeric($value['id'] ?? null) ? (int) $value['id'] : 0;

        if (isset($records[$kind]) && ($id > 0)) {
            $out[$kind . ':' . $id] = array('type' => $kind, 'id' => $id);
        }
    }

    return array_values($out);
}

/**
 * Writes the record tags of notes or of workflow table rows into ws_refs,
 * replacing what each had, as ws_refs_store() does for a message: one DELETE
 * and one INSERT for all of them. Their channel_id is 0: a note or a table
 * is no channel's, and a tag kept with a channel would make that channel
 * watch the record (ws_watch_channels()). Nothing is written before the
 * column takes the source (ws_ref_sources_ready()).
 *
 * @param string $source_type note | wtable_row
 * @param array  $tags        source id => ws_note_ref_tokens() or
 *                            ws_wtable_row_ref_tokens(); an empty list
 *                            removes that source's rows
 */
function ws_ref_source_write($source_type, $tags)
{
    if (!in_array($source_type, array('note', 'wtable_row'), true) || empty($tags) || !ws_ref_sources_ready()) {
        return;
    }

    $ids = array();
    $values = array();
    $now = time();

    foreach ((array) $tags as $source_id => $tokens) {
        if ((int) $source_id <= 0) {
            continue;
        }

        $ids[] = (int) $source_id;

        foreach (ws_ref_tokens_stayed($tokens) as $token) {
            $values[] = "('" . $source_type . "', '" . (int) $source_id . "', 0, '" . e($token['type']) . "', '" . (int) $token['id'] . "', '" . $now . "')";
        }
    }

    if (empty($ids)) {
        return;
    }

    db("DELETE FROM ws_refs WHERE source_type = '" . $source_type . "' AND source_id IN (" . implode(',', $ids) . ")");

    if (!empty($values)) {
        db("INSERT INTO ws_refs (source_type, source_id, channel_id, ref_type, ref_id, created_at)
            VALUES " . implode(', ', $values));
    }
}

/**
 * The notes among $ids the reader may read (ws_note_access(): its owner, a
 * person it is shared with, a reader of a channel it is shared in; being an
 * administrator gives nothing), the latest changed first, each with its
 * access; with $before, only those last changed before it. The text is read
 * as far as a list reads it, enough for a name and an excerpt.
 *
 * @param array $viewer
 * @param int[] $ids
 * @param int   $before 0 for any
 * @return array[] id, user_id, title, body, created_at, updated_at, access
 */
function ws_ref_notes_open($viewer, $ids, $before = 0)
{
    $ids = array_filter(array_map('intval', (array) $ids));
    $out = array();

    if (empty($ids) || !ws_notes_ready()) {
        return $out;
    }

    $rows = (array) db_items("SELECT id, user_id, title, LEFT(body, " . (int) WS_NOTE_LIST_BODY . ") AS body, created_at, updated_at"
            . ((function_exists('ws_note_lock_ready') && ws_note_lock_ready()) ? ', locked' : '')
            // A channel's note takes its access from its channel alone.
            . ((function_exists('ws_note_channel_owner_ready') && ws_note_channel_owner_ready()) ? ', owner_channel_id' : '') . "
        FROM ws_notes
        WHERE id IN (" . implode(',', $ids) . ")" . (((int) $before > 0) ? " AND updated_at < '" . (int) $before . "'" : '') . "
        ORDER BY updated_at DESC, id DESC");
    $shares = ws_note_shares_map(array_column($rows, 'id'));

    foreach ($rows as $row) {
        $row['access'] = ws_note_access($viewer, $row, $shares[(int) $row['id']] ?? array());

        if ($row['access'] === '') {
            continue;
        }

        // Behind the reader's closed notes lock: the title alone.
        if (function_exists('ws_note_lock_closed') && ws_note_lock_closed($viewer, $row)) {
            $row['body'] = '';
            $row['lock_closed'] = true;
        }

        $out[] = $row;
    }

    return $out;
}

/**
 * The workflow table rows among $ids whose table the reader reaches
 * (ws_wtable_access(): its owner while in the team, a person or a channel it
 * is shared with; being an administrator gives nothing) and that still point
 * at one of $records (a link column deleted since, or a cell an erasure
 * emptied, no longer counts), the latest changed first; with $before, only
 * those last changed before it. Each comes with its table's name, the
 * reader's access to the table, a title (its first filled text cell, else
 * "Row n") and its stage (ws_wtable_row_status_text(), '' for none).
 *
 * @param array    $viewer
 * @param int[]    $ids
 * @param string[] $records the records asked about, as type:id
 * @param int      $before  0 for any
 * @return array[] id, table_id, table, access, title, status, updated_at
 */
function ws_ref_rows_open($viewer, $ids, $records, $before = 0)
{
    $ids = array_filter(array_map('intval', (array) $ids));
    $records = array_flip((array) $records);
    $out = array();

    if (empty($ids) || !ws_wtables_ready()) {
        return $out;
    }

    $tables = array();

    foreach ((array) db_items("SELECT id, table_id, position, cells, updated_at FROM ws_wtable_rows
        WHERE id IN (" . implode(',', $ids) . ")" . (((int) $before > 0) ? " AND updated_at < '" . (int) $before . "'" : '') . "
        ORDER BY updated_at DESC, id DESC") as $row) {
        $table_id = (int) $row['table_id'];

        if (!array_key_exists($table_id, $tables)) {
            $table = ws_wtable($table_id);
            $access = ws_wtable_access($viewer, $table);
            $tables[$table_id] = ($access !== '') ? array('name' => (string) $table['name'], 'access' => $access, 'columns' => ws_wtable_columns($table_id)) : null;
        }

        if ($tables[$table_id] === null) {
            continue;
        }

        $columns = $tables[$table_id]['columns'];
        $cells = ws_wtable_cells_decode($row['cells']);
        $points = false;

        foreach (ws_wtable_row_ref_tokens($columns, $cells) as $token) {
            $points = $points || isset($records[$token['type'] . ':' . $token['id']]);
        }

        if (!$points) {
            continue;
        }

        $title = '';

        foreach ($columns as $column_id => $column) {
            if (($title === '') && ($column['type'] === 'text') && is_scalar($cells[$column_id] ?? null)) {
                $title = mb_substr(trim((string) preg_replace('/\s+/u', ' ', (string) $cells[$column_id])), 0, 140);
            }
        }

        $out[] = array(
            'id'         => (int) $row['id'],
            'table_id'   => $table_id,
            'table'      => $tables[$table_id]['name'],
            'access'     => $tables[$table_id]['access'],
            'title'      => ($title !== '') ? $title : lang(array('string' => 'Row {var:1}', 'vars' => ws_wtable_row_label($row))),
            'status'     => ws_wtable_row_status_text($columns, $cells),
            'updated_at' => (int) $row['updated_at'],
        );
    }

    return $out;
}

/**
 * Where the indexing of the notes and table rows saved before ws_refs took
 * them stands, as kept in config_text (ws_refs_backfill): the source being
 * read (note, then wtable_row), the last id done, and done once both are
 * through. Anything else reads as the start. Pure.
 *
 * @param string $text
 * @return array source, after, done
 */
function ws_ref_backfill_cursor($text)
{
    $cursor = json_decode((string) $text, true);
    $cursor = is_array($cursor) ? $cursor : array();

    return array(
        'source' => (($cursor['source'] ?? '') === 'wtable_row') ? 'wtable_row' : 'note',
        'after'  => max(0, (int) ($cursor['after'] ?? 0)),
        'done'   => !empty($cursor['done']),
    );
}

/**
 * The cursor after a batch: on past the last id read while the batch was
 * full; a shorter batch ends its source, the notes going on to the rows and
 * the rows ending the work. Pure.
 *
 * @param array $cursor  ws_ref_backfill_cursor()
 * @param int   $last_id the last id the batch read
 * @param int   $read    how many it read
 * @param int   $batch   how many it asked for
 * @return array source, after, done
 */
function ws_ref_backfill_next($cursor, $last_id, $read, $batch)
{
    if ((int) $read >= (int) $batch) {
        return array('source' => $cursor['source'], 'after' => (int) $last_id, 'done' => false);
    }

    return array('source' => 'wtable_row', 'after' => 0, 'done' => ($cursor['source'] === 'wtable_row'));
}

/**
 * Are there still notes or table rows whose tags were not written? Asked by
 * the general job before it loads the module, and by the pass itself.
 *
 * @return bool
 */
function ws_ref_sources_backfill_due()
{
    return !ws_ref_backfill_cursor(pg_config_text('ws_refs_backfill'))['done']
        && pg_schema_has('config_text') && ws_ref_sources_ready();
}

/**
 * Writes the tags of the notes and workflow table rows saved before ws_refs
 * took them (2026.11.0, 11.0.116), from the general job, for at most
 * $seconds a run: the notes first, then the rows, each batch's tags replaced
 * as a save replaces them, and the place kept in config_text after every
 * batch, so the next run goes on where this one stopped. Once through, the
 * marker says so and a run reads nothing more; with the marker removed, it
 * starts again, which changes nothing that is right. Waits for the column
 * (ws_ref_sources_ready()).
 *
 * @param int $seconds
 * @return array the cursor as left (ws_ref_backfill_cursor())
 */
function ws_ref_sources_backfill_run($seconds = WS_REF_BACKFILL_SECONDS)
{
    $cursor = ws_ref_backfill_cursor(pg_config_text('ws_refs_backfill'));

    if (!ws_ref_sources_backfill_due()) {
        return $cursor;
    }

    $started = microtime(true);

    while (!$cursor['done'] && ((microtime(true) - $started) < $seconds)) {
        $tags = array();
        $last = $cursor['after'];

        if ($cursor['source'] === 'note') {
            $rows = ws_notes_ready() ? (array) db_items("SELECT id, body FROM ws_notes
                WHERE id > '" . $cursor['after'] . "' ORDER BY id LIMIT " . WS_REF_BACKFILL_BATCH) : array();

            foreach ($rows as $row) {
                $tags[(int) $row['id']] = ws_note_ref_tokens($row['body']);
                $last = (int) $row['id'];
            }
        } else {
            $rows = ws_wtables_ready() ? (array) db_items("SELECT id, table_id, cells FROM ws_wtable_rows
                WHERE id > '" . $cursor['after'] . "' ORDER BY id LIMIT " . WS_REF_BACKFILL_BATCH) : array();
            $columns = array();

            foreach ($rows as $row) {
                if (!isset($columns[(int) $row['table_id']])) {
                    $columns[(int) $row['table_id']] = ws_wtable_columns((int) $row['table_id']);
                }

                $tags[(int) $row['id']] = ws_wtable_row_ref_tokens($columns[(int) $row['table_id']], ws_wtable_cells_decode($row['cells']));
                $last = (int) $row['id'];
            }
        }

        ws_ref_source_write($cursor['source'], $tags);

        $cursor = ws_ref_backfill_next($cursor, $last, count($rows), WS_REF_BACKFILL_BATCH);

        pg_config_text_save('ws_refs_backfill', (string) json_encode($cursor['done'] ? array('done' => 1) : $cursor));
    }

    return $cursor;
}

/**
 * A base-currency money amount in minor units, as the panel prints prices
 * (prepare_amount(): the base symbol, no conversion to the currency the
 * operator's browser picked for the shop). Plain text the caller escapes.
 *
 * @param int $minor
 * @return string
 */
function ws_money_out($minor)
{
    // The currency symbol is kept as an HTML entity (&#8378;); the text is
    // escaped where it is printed, so it travels decoded.
    if (function_exists('prepare_amount') && defined('BASE_CURRENCY_SYMBOL')) {
        return html_entity_decode(prepare_amount(((int) $minor) / 100), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    return function_exists('pg_format_number') ? pg_format_number(((int) $minor) / 100, 2) : number_format(((int) $minor) / 100, 2);
}

/**
 * One of an order's amounts in minor units, in the currency the order is
 * kept in: a market's order charged in EUR reads in EUR, never under the
 * base symbol (pg_order_money()). An order in the base currency prints as
 * ws_money_out() prints it. Plain text the caller escapes.
 *
 * @param array      $order    charged_currency (absent on a site before the column)
 * @param int        $minor
 * @param array|null $symbols  code => symbol; null reads the store's currencies
 * @return string
 */
function ws_order_money_out($order, $minor, $symbols = null)
{
    $base = defined('BASE_CURRENCY_CODE') ? (string) BASE_CURRENCY_CODE : '';
    $code = function_exists('pg_order_amount_currency') ? pg_order_amount_currency((array) $order, $base) : '';

    if (($code === '') || ($code === pg_order_currency_code($base))) {
        return ws_money_out($minor);
    }

    if ($symbols === null) {
        return pg_order_money((array) $order, (int) $minor);
    }

    $parts = pg_order_money_parts($code, $base, defined('BASE_CURRENCY_SYMBOL') ? (string) BASE_CURRENCY_SYMBOL : '', (array) $symbols);

    return pg_money_text(((int) $minor) / 100, $parts['symbol'], $parts['suffix'], $parts['code']);
}

/**
 * An ERP document's amount in minor units, in the document's own currency,
 * as the ERP screens print it (erp_money_out_currency()). Loads the ERP
 * money helpers alone when the module's bootstrap has not run. Plain text
 * the caller escapes.
 *
 * @param int    $minor
 * @param string $currency ISO code; '' for the base currency
 * @return string
 */
function ws_erp_money_out($minor, $currency)
{
    if (!function_exists('erp_money_out_currency')) {
        // The gate every file under includes/erp/ checks; the ERP bootstrap
        // defines it the same way.
        if (!defined('PG_ERP_ENTRY')) {
            define('PG_ERP_ENTRY', true);
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/erp/money.php');
    }

    $currency = trim((string) $currency);

    return erp_money_out_currency((int) $minor, ($currency !== '') ? $currency : (defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : ''));
}

/**
 * A current account's balance as the ERP screens print it: the amount
 * without a sign and who owes whom. Plain text the caller escapes.
 *
 * @param int $balance base-currency minor units, positive when the account owes
 * @return string
 */
function ws_erp_balance_out($balance)
{
    $balance = (int) $balance;

    return trim(ws_money_out(abs($balance)) . ' ' . (($balance > 0) ? lang('owes you') : (($balance < 0) ? lang('you owe') : '')));
}

/**
 * What stands beside the balance of each current account that holds a deposit
 * to be given back: the deposit, and what is owed without it. Such a deposit
 * covers no debt, so the balance alone may read "you owe" of who owes. Asked
 * for a reader who may see the balances.
 *
 * @param array $balances account id => base-currency minor units, a whole list
 * @return string[] account id => plain text; no entry without a deposit
 */
function ws_erp_deposits_beside(array $balances)
{
    if (!$balances) {
        return array();
    }

    if (!defined('PG_ERP_ENTRY')) {
        define('PG_ERP_ENTRY', true);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');

    return erp_held_deposit_beside($balances);
}

/**
 * Load the ERP's file that reads the name a receipt was written to; the rest
 * of the ERP is not needed for it.
 */
function ws_erp_account_copy_load()
{
    if (!defined('PG_ERP_ENTRY')) {
        define('PG_ERP_ENTRY', true);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/account_copy.php');
}

/**
 * erp_account_copy_select(), with its file loaded.
 *
 * @param string $table
 * @param string $row
 * @param string $account
 * @return string
 */
function ws_erp_account_copy_select($table, $row, $account)
{
    ws_erp_account_copy_load();

    return erp_account_copy_select($table, $row, $account);
}

/**
 * erp_account_copy_search_columns(), with its file loaded.
 *
 * @param string $table
 * @param string $row
 * @param string $account
 * @return string[]
 */
function ws_erp_account_copy_search_columns($table, $row, $account)
{
    ws_erp_account_copy_load();

    return erp_account_copy_search_columns($table, $row, $account);
}

/**
 * Which files the file tag's search may offer: those in a folder, less
 * every folder of the Workspace folder's branch, whose files are a
 * channel's attachments and the notes' files (staff may edit every folder,
 * so they were offered the files of private channels they are not in).
 * Pure.
 *
 * @param array $parents   folder id => parent folder id (ws_library_parents())
 * @param int   $workspace the Workspace folder, 0 when there is none
 * @return string an SQL condition on files.folder
 */
function ws_ref_file_search_where($parents, $workspace)
{
    $closed = ((int) $workspace > 0) && function_exists('ws_library_branch')
        ? array_keys(ws_library_branch((array) $parents, array((int) $workspace)))
        : array();

    sort($closed);

    return empty($closed) ? 'folder > 0' : 'folder > 0 AND folder NOT IN (' . implode(',', array_map('intval', $closed)) . ')';
}

/**
 * May this reader edit the folder a file, a page or a form lives in? Asked
 * of the reader, not of whoever is signed in: an API owner reads too. Staff
 * edit every folder but a Workspace one whose files they may not open;
 * anybody else the ones they were given.
 *
 * @param array $viewer
 * @param int   $folder_id
 * @return bool
 */
function ws_viewer_folder_open($viewer, $folder_id)
{
    if (function_exists('pg_folder_edit_access')) {
        return (bool) pg_folder_edit_access((int) $folder_id, (int) $viewer['id'], (int) $viewer['role']);
    }

    return function_exists('check_edit_access') && check_edit_access($folder_id);
}

/**
 * The rights the reader was given on folders themselves, not through a
 * folder above.
 *
 * @param array $viewer
 * @return array folder id => rights (2: edit)
 */
function ws_viewer_folder_rights($viewer)
{
    $out = array();

    foreach ((array) db_items("SELECT aclfolder_folder, aclfolder_rights FROM aclfolder
        WHERE aclfolder_user = '" . (int) $viewer['id'] . "'") as $row) {
        // The first row of a folder counts, as in pg_folder_edit_access().
        $out += array((int) $row['aclfolder_folder'] => (int) $row['aclfolder_rights']);
    }

    return $out;
}

/**
 * ws_viewer_folder_open() for somebody below the managers, answered from
 * rows already read: a folder is open when it, or a folder above it, was
 * given to them to edit (pg_folder_edit_access()). Pure.
 *
 * @param array $folders   pg_folder_access_tree()'s rows
 * @param array $rights    ws_viewer_folder_rights()
 * @param int   $folder_id
 * @return bool|null null when the folder is not among the rows
 */
function ws_folder_rights_open($folders, $rights, $folder_id)
{
    $folder_id = (int) $folder_id;

    if (!isset($folders[$folder_id])) {
        return null;
    }

    // A folder reached twice is a loop in the tree: nothing above is left.
    for ($visited = array(); ($folder_id > 0) && !isset($visited[$folder_id]); $folder_id = (int) ($folders[$folder_id]['folder_parent'] ?? 0)) {
        if (($rights[$folder_id] ?? 0) === 2) {
            return true;
        }

        $visited[$folder_id] = true;
    }

    return false;
}

/**
 * The contacts among these the reader may open. Staff open every contact;
 * the user role opens those filed in a contact group given to the person, as
 * on the contacts screens (validate_contact_access()) and in the external API
 * (pg_contact_owner_sql()), and none without the contacts right. Asked of the
 * reader, not of whoever is signed in.
 *
 * @param array $viewer
 * @param int[] $contact_ids
 * @return int[] the open ones, each once, in the order given
 */
function ws_viewer_contacts_open($viewer, $contact_ids)
{
    $ids = array();

    foreach ((array) $contact_ids as $id) {
        $id = (int) $id;

        if ($id > 0) {
            $ids[$id] = $id;
        }
    }

    $ids = array_values($ids);

    if (empty($ids) || ((int) $viewer['role'] < 3)) {
        return $ids;
    }

    if (empty($viewer['contacts'])) {
        return array();
    }

    $open = array_flip(array_map('intval', (array) db_values("SELECT id FROM contacts
        WHERE id IN ('" . implode("','", $ids) . "') AND " . pg_contact_owner_sql((int) $viewer['id'], 'contacts.id'))));

    return array_values(array_filter($ids, function ($id) use ($open) {
        return isset($open[$id]);
    }));
}

/**
 * Whether sales quotes can be read: the ERP is on and its quotes table is
 * there. Loads the quote helpers (erp_quote_state(), erp_quote_statuses())
 * and the money helpers (erp_money_out_currency()) alone rather than the
 * whole module through its bootstrap: a tag reads one table and needs
 * nothing else of it.
 *
 * @return bool
 */
function ws_erp_quotes_readable()
{
    if (!defined('ERP_ENABLED') || !ERP_ENABLED) {
        return false;
    }

    if (!function_exists('erp_quotes_ready') || !function_exists('erp_money_out_currency')) {
        // The gate every file under includes/erp/ checks; the ERP bootstrap
        // defines it the same way.
        if (!defined('PG_ERP_ENTRY')) {
            define('PG_ERP_ENTRY', true);
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/erp/money.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/erp/quotes.php');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
    return erp_quotes_ready();
}

/**
 * Whom an order tag names: the billing company, else the billing person.
 * The billing columns are NULL on an order whose billing form left them out,
 * and a NULL company is no company: the person is named. Pure.
 *
 * @param array $row orders row (billing_company, billing_first_name, billing_last_name, billing_country)
 * @return string '' when nobody is named
 */
function ws_order_ref_customer($row)
{
    $company = trim((string) ($row['billing_company'] ?? ''));

    if ($company !== '') {
        return $company;
    }

    return pg_person_name($row['billing_first_name'] ?? '', $row['billing_last_name'] ?? '', $row['billing_country'] ?? '');
}

/**
 * What an order is called: "Order #1729"; one nobody has placed has no
 * number and is called as View Order titles it (pg_order_view_head_title()),
 * so two of them are told apart, or "Open cart" while it holds no line. Pure
 * but for lang().
 *
 * @param array $row orders row (id, order_number, status), and cart_kept
 *                   (ws_order_ref_kept_sql())
 * @return string
 */
function ws_order_ref_label($row)
{
    $number = (string) ($row['order_number'] ?? '');

    if (($number !== '') && ($number !== '0')) {
        return lang('Order') . ' #' . $number;
    }

    if (($row['status'] ?? '') !== 'incomplete') {
        return lang('Order');
    }

    return !empty($row['cart_kept']) ? pg_order_view_head_title('', $row['id'] ?? 0) : lang('Open cart');
}

/**
 * The column that says whether an order is one the Orders list shows: placed,
 * or a cart that holds a line (pg_order_cart_lines_sql()).
 *
 * @return string SQL over `orders`
 */
function ws_order_ref_kept_sql()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_cart.php');

    return pg_order_cart_lines_sql() . ' AS cart_kept';
}

/**
 * What a contact tag shows a reader who may open the contact: its name
 * (pg_contact_heading_name()); beside a person's name the
 * company, else the address, never the label a second time. One known by a
 * phone number alone is called by it. Every one of these columns may be NULL,
 * which reads as empty. Pure.
 *
 * @param array $row contacts row (first_name, last_name, company,
 *                   email_address, mobile_phone, business_phone, home_phone,
 *                   business_country for the name's order)
 * @return array label ('' when nothing is known), meta
 */
function ws_contact_ref_text($row)
{
    $company = trim((string) ($row['company'] ?? ''));
    $email = trim((string) ($row['email_address'] ?? ''));

    $label = pg_contact_heading_name($row);
    $label = ($label !== '') ? $label : pg_phone_search_shown($row, array('mobile_phone', 'business_phone', 'home_phone'));
    $meta = (($label !== $company) && ($company !== '')) ? $company : $email;

    return array('label' => $label, 'meta' => ($meta !== $label) ? $meta : '');
}

/**
 * What a cart quote's tag shows a reader with the ecommerce right: its
 * number, whom it was made for and how many lines it holds, where it stands
 * now and its row on the cart quote list. An open quote past its last day
 * reads as expired, as on that list: nothing writes the expired status.
 * Pure.
 *
 * @param array  $row  cart_quotes row (id, status, valid_until) with its
 *                     contact's first_name, last_name, company,
 *                     business_country and its line_count
 * @param int    $now
 * @param string $base the panel's address, ending in /
 * @return array label, url, meta, status
 */
function ws_cart_quote_ref($row, $now, $base)
{
    // Read without the e-mail address: the store's right alone does not show it.
    $customer = pg_contact_heading_name($row);
    $lines = lang(array('string' => '{var:1} item(s)', 'vars' => array((int) ($row['line_count'] ?? 0))));

    return array(
        'label'  => lang('Cart quote') . ' #' . (int) $row['id'],
        'url'    => $base . 'view_cart_quotes.php?id=' . (int) $row['id'],
        'meta'   => ($customer !== '') ? $customer . ' · ' . $lines : $lines,
        'status' => pg_cart_quote_state_label(pg_cart_quote_state($row, $now)),
    );
}

/**
 * The pages of a set that have a content change waiting for approval this
 * person may read: any for who decides them (the designers), else one they
 * made. An assistant reads them with its own tools (ai_draft_reads.php).
 *
 * @param array  $viewer
 * @param string $in quoted page ids for an IN ()
 * @return int[] page ids
 */
function ws_refs_pages_waiting($viewer, $in)
{
    if (!empty($viewer['of_request']) || ((int) ($viewer['id'] ?? 0) <= 0) || !pg_schema_has('design_proposals', 'agent')) {
        return array();
    }

    return array_map('intval', (array) db_values("SELECT DISTINCT page_id FROM design_proposals WHERE page_id IN (" . $in . ") AND agent = 'editor' AND status = 'pending'"
        . (((int) ($viewer['role'] ?? 3) <= 1) ? '' : " AND requested_by = '" . (int) $viewer['id'] . "'")));
}

/**
 * The status on a page's tag for a person who may open the page: a change
 * waits for approval, the page is a draft, or none. None for an assistant.
 *
 * @param array $viewer
 * @param array $row     page_id, page_folder
 * @param int[] $waiting ws_refs_pages_waiting()
 * @return string
 */
function ws_refs_page_status($viewer, $row, $waiting)
{
    if (!empty($viewer['of_request'])) {
        return '';
    }

    if (in_array((int) $row['page_id'], $waiting, true)) {
        return lang('Waiting for approval');
    }

    return pg_page_is_draft((int) $row['page_folder']) ? lang('Draft') : '';
}

/**
 * The day the due day of a tagged task is worded by: the reader's own, as My
 * Tasks says it, when the tag is drawn for the person signed in to the panel.
 * ws_task_reader_today() knows the person signed in, not whom a tag is drawn
 * for, so everybody else keeps the site's day: an assistant answering them,
 * an application, cron, and a colleague whose line is written in this
 * person's request.
 *
 * @param array $viewer
 * @return string Y-m-d, '' for the site's day (ws_task_due_label())
 */
function ws_refs_task_day($viewer)
{
    $own = !defined('PG_API_ENTRY') && defined('USER_LOGGED_IN') && USER_LOGGED_IN && ((int) ($viewer['id'] ?? 0) === (int) USER_ID)
        && empty($viewer['of_request']) && !isset($viewer['answers_in']) && !isset($viewer['record_scopes']);

    return $own ? ws_task_reader_today() : '';
}

/**
 * What each tag in a set looks like to this reader.
 *
 * One query per type, however many messages the tags came from.
 *
 * @param array $viewer a right it does not name is one the reader does not have
 * @param array $tokens ws_tokens() rows, from any number of texts
 * @return array "type:id" => label, url, meta, status, known (the reader may see it), icon;
 *               a kind with a total, a time or a status also end and tone
 *               (ws_ref_status_tone()); a channel also badge (ws_channel_icon_badge()); a message
 *               also plain and, when known, message (ws_message_ref()); an event, a
 *               booking and a plan item also about, the meta with the day of the week
 *               for the assistant (ws_ai_ref_about()); a tag whose
 *               record is gone (or whose module is off) also gone (true)
 */
function ws_refs_resolve($viewer, $tokens)
{
    $viewer = ws_viewer_filled($viewer);
    $ids = array();

    foreach ((array) $tokens as $token) {
        $ids[$token['type']][(int) $token['id']] = (int) $token['id'];
    }

    $out = array();

    $put = function ($type, $id, $label, $url = '', $meta = '', $status = '', $known = true, $icon = '') use (&$out) {
        $out[$type . ':' . (int) $id] = array(
            'type'   => $type,
            'id'     => (int) $id,
            'label'  => (string) $label,
            'url'    => (string) $url,
            'meta'   => (string) $meta,
            'status' => (string) $status,
            'known'  => (bool) $known,
            'icon'   => (string) $icon,
        );
    };

    $in = function ($type) use ($ids) {
        return implode(',', array_map('intval', $ids[$type]));
    };

    // The # list's row end (a total, a balance, a time) and the tone of the
    // status, from its stored code (ws_ref_status_tone()).
    // $changed: the time of the last change, where the table keeps one and no
    // change kind reads the row (ws_ai_changed_line()).
    $finish = function ($type, $id, $end, $code, $changed = null) use (&$out) {
        $out[$type . ':' . (int) $id]['end'] = (string) $end;
        $out[$type . ':' . (int) $id]['tone'] = ws_ref_status_tone($type, (string) $code);

        if ($changed !== null) {
            $out[$type . ':' . (int) $id]['__changed_at'] = (int) $changed;
        }
    };

    // The meta as the assistant reads it, the date with its day of the week
    // (ws_ai_ref_about()).
    $about = function ($type, $id, $text) use (&$out) {
        $out[$type . ':' . (int) $id]['about'] = pg_trim_letters((string) $text, ' ·');
    };

    $base = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/';

    // The reader's folders are read once for the set, however many files,
    // pages and forms are tagged.
    $folder_rights = null;

    $folder_open = function ($folder_id) use ($viewer, &$folder_rights) {
        if ((int) $viewer['role'] < 3) {
            return ws_viewer_folder_open($viewer, $folder_id);
        }

        if ($folder_rights === null) {
            $folder_rights = ws_viewer_folder_rights($viewer);
        }

        $open = function_exists('pg_folder_access_tree')
            ? ws_folder_rights_open(pg_folder_access_tree()['rows'], $folder_rights, (int) $folder_id)
            : null;

        if ($open !== true) {
            return ($open === null) && ws_viewer_folder_open($viewer, $folder_id);
        }

        if (!function_exists('pg_folder_hidden')) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/folder_hidden.php');
        }

        return !pg_folder_hidden((int) $folder_id, array('id' => (int) $viewer['id']));
    };

    $date_out = function ($value) {
        $time = is_numeric($value) ? (int) $value : strtotime((string) $value);

        return ($time > 0) ? pg_short_time_text($time, 'date') : '';
    };

    if (!empty($ids['user'])) {
        foreach (ws_people($ids['user']) as $id => $person) {
            $put('user', $id, '@' . $person['name'], ws_person_edit_url($viewer, $person), $person['title'], '', true, 'bi-person');
        }
    }

    if (!empty($ids['dept'])) {
        foreach ((array) db_items("SELECT id, name FROM ws_departments WHERE id IN (" . $in('dept') . ")") as $row) {
            $put('dept', $row['id'], '@' . $row['name'], '', lang('Department'), '', true, 'bi-people');
        }
    }

    // An application's tag reads as its own name (app_handles.php); only the
    // application linked as Claude reads "@Claude" and Pinegrap AI's "@ai".
    // Every application's row is read in one query.
    if (!empty($ids['app'])) {
        $apps = array();

        foreach ((array) db_items("SELECT id, name FROM api_apps WHERE id IN (" . $in('app') . ")") as $row) {
            $apps[(int) $row['id']] = $row;
        }

        $claude_app_id = (function_exists('ws_claude_schema_ready') && ws_claude_schema_ready()) ? (int) ws_claude_config()['app_id'] : 0;
        $ai_app_id = (function_exists('ws_ai_schema_ready') && ws_ai_schema_ready()) ? (int) ws_ai_config()['app_id'] : 0;

        // MCP servers' aliases are only read when an application other than
        // the two assistants is drawn.
        $taken = null;
        $agents = function_exists('ws_agent_tags_drawn') ? ws_agent_tags_drawn($ids['app']) : array();

        foreach ($ids['app'] as $id) {
            if (($taken === null) && ($id !== $claude_app_id) && ($id !== $ai_app_id) && isset($apps[$id])) {
                $taken = function_exists('ws_mcp_servers') ? array_column(ws_mcp_servers(), 'alias') : array();
            }

            $tag = ws_app_tag($id, $apps[$id] ?? null, $claude_app_id, $ai_app_id, (array) $taken, $agents);

            $put('app', $id, $tag['label'], '', $tag['meta'], '', $tag['known'], $tag['icon']);

            if ($tag['face']) {
                $out['app:' . (int) $id]['face'] = $tag['face'];
            }

            if ($tag['gone']) {
                $out['app:' . (int) $id]['gone'] = true;
            }
        }
    }

    if (!empty($ids['order'])) {
        $rows = (defined('ECOMMERCE') && ECOMMERCE === true)
            ? (array) db_items("SELECT id, order_number, status, total, billing_first_name, billing_last_name, billing_company, billing_country, " . ws_order_ref_kept_sql()
                . (pg_order_charged_ready() ? ", charged_currency" : "") . "
                FROM orders WHERE id IN (" . $in('order') . ")")
            : array();

        foreach ($rows as $row) {
            $label = ws_order_ref_label($row);

            if ($viewer['ecommerce']) {
                $meta = pg_trim_letters(ws_order_ref_customer($row) . ' · ' . ws_order_money_out($row, $row['total']), ' ·');

                $order_statuses = array(
                    'incomplete' => lang('Incomplete'),
                    'complete'   => lang('Complete'),
                    'exported'   => lang('Exported'),
                    'cancelled'  => lang('Cancelled'),
                );

                $put('order', $row['id'], $label, ws_record_address('order', $row['id'], $base), $meta, $order_statuses[$row['status']] ?? (string) $row['status'], true, 'bi-bag-check');
                $finish('order', $row['id'], ws_order_money_out($row, $row['total']), $row['status']);
            } else {
                $put('order', $row['id'], $label, '', '', '', false, 'bi-bag-check');
            }
        }
    }

    if (!empty($ids['product'])) {
        $rows = (defined('ECOMMERCE') && ECOMMERCE === true)
            ? (array) db_items("SELECT id, name, short_description, price, enabled FROM products WHERE id IN (" . $in('product') . ")")
            : array();

        foreach ($rows as $row) {
            $title = ((string) $row['short_description'] !== '') ? $row['short_description'] : $row['name'];

            if ($viewer['ecommerce']) {
                $put('product', $row['id'], $title, ws_record_address('product', $row['id'], $base),
                    $row['name'] . ' · ' . ws_money_out($row['price']),
                    ((int) $row['enabled'] === 1) ? '' : lang('Disabled'), true, 'bi-box-seam');
                $finish('product', $row['id'], ws_money_out($row['price']), ((int) $row['enabled'] === 1) ? '' : 'disabled');
            } else {
                $put('product', $row['id'], lang('Product'), '', '', '', false, 'bi-box-seam');
            }
        }
    }

    if (!empty($ids['contact'])) {
        // A contact outside the reader's contact groups is drawn as for a
        // reader without the contacts right: no name, address or link. A
        // contact merged into another shows the one that stayed, under the
        // number the text holds, and the right is asked for the one shown.
        $contact_rows = function ($contact_ids) {
            return array_column((array) db_items("SELECT id, first_name, last_name, company, email_address, mobile_phone, business_phone, home_phone, business_country FROM contacts WHERE id IN (" . implode(',', array_map('intval', $contact_ids)) . ")"), null, 'id');
        };
        $rows = $contact_rows($ids['contact']);
        $gone = array_diff($ids['contact'], array_keys($rows));
        $stayed = empty($gone) ? array() : ws_contacts_stayed($gone);

        if (!empty($stayed)) {
            $rows += $contact_rows($stayed);
        }

        $contacts_open = !empty($viewer['contacts']) ? array_flip(ws_viewer_contacts_open($viewer, array_keys($rows))) : array();

        foreach ($ids['contact'] as $id) {
            $row = $rows[$stayed[$id] ?? $id] ?? null;

            if (!is_array($row)) {
                continue;
            }

            if (isset($contacts_open[(int) $row['id']])) {
                $text = ws_contact_ref_text($row);

                $put('contact', $id, ($text['label'] !== '') ? $text['label'] : lang('Contact'), ws_record_address('contact', $row['id'], $base), $text['meta'], '', true, 'bi-person-vcard');
            } else {
                $put('contact', $id, lang('Contact'), '', '', '', false, 'bi-person-vcard');
            }
        }
    }

    if (!empty($ids['invoice'])) {
        $rows = (defined('ERP_ENABLED') && ERP_ENABLED)
            ? (array) db_items("SELECT i.id, i.full_number, i.status, i.grand_total, i.currency, i.doc_type, i.updated_at, a.title AS account_title
                FROM erp_invoices i LEFT JOIN erp_accounts a ON a.id = i.account_id
                WHERE i.id IN (" . $in('invoice') . ")")
            : array();

        foreach ($rows as $row) {
            if ($viewer['erp']) {
                $number = ((string) $row['full_number'] !== '') ? $row['full_number'] : lang('Draft');
                $invoice_statuses = array(
                    'draft'          => lang('Draft'),
                    'issued'         => lang('Issued'),
                    'partially_paid' => lang('Partially paid'),
                    'paid'           => lang('Paid'),
                    'cancelled'      => lang('Cancelled'),
                );

                $put('invoice', $row['id'], lang('Invoice') . ' ' . $number, $base . 'edit_erp_invoice.php?id=' . (int) $row['id'],
                    pg_trim_letters((string) $row['account_title'] . ' · ' . ws_erp_money_out($row['grand_total'], $row['currency']), ' ·'),
                    $invoice_statuses[$row['status']] ?? (string) $row['status'], true, 'bi-receipt');
                $finish('invoice', $row['id'], ws_erp_money_out($row['grand_total'], $row['currency']), $row['status'], $row['updated_at']);
            } else {
                $put('invoice', $row['id'], lang('Invoice'), '', '', '', false, 'bi-receipt');
            }
        }
    }

    if (!empty($ids['file'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/file_readers.php');
        $rows = (array) db_items("SELECT id, name, folder, attachment FROM files WHERE id IN (" . $in('file') . ")");
        $opened = ws_files_opened($viewer, $rows);

        foreach ($rows as $row) {
            if (isset($opened[(int) $row['id']])) {
                $put('file', $row['id'], pg_row_own_name($row['name'], $row['id']), PATH . encode_url_path($row['name']), '', '', true, 'bi-file-earmark');
            } else {
                $put('file', $row['id'], lang('File'), '', '', '', false, 'bi-file-earmark');
            }
        }
    }

    if (!empty($ids['page'])) {
        $waiting = ws_refs_pages_waiting($viewer, $in('page'));
        $judged = ((int) $viewer['role'] >= 3) ? pg_page_draft_judged_folders() : array();

        foreach ((array) db_items("SELECT page_id, page_name, page_folder FROM page WHERE page_id IN (" . $in('page') . ")") as $row) {
            if ($folder_open($judged[(int) $row['page_id']] ?? $row['page_folder'])) {
                $put('page', $row['page_id'], pg_row_own_name($row['page_name'], $row['page_id']), OUTPUT_PATH . encode_url_path($row['page_name']), '',
                    ws_refs_page_status($viewer, $row, $waiting), true, 'bi-window');
            } else {
                $put('page', $row['page_id'], lang('Page'), '', '', '', false, 'bi-window');
            }
        }
    }

    if (!empty($ids['product_group'])) {
        $rows = (defined('ECOMMERCE') && ECOMMERCE === true)
            ? (array) db_items("SELECT id, name, short_description, enabled FROM product_groups WHERE id IN (" . $in('product_group') . ")")
            : array();

        foreach ($rows as $row) {
            if ($viewer['ecommerce']) {
                $put('product_group', $row['id'], $row['name'], ws_record_address('product_group', $row['id'], $base),
                    (string) $row['short_description'], ((int) $row['enabled'] === 1) ? '' : lang('Disabled'), true, 'bi-collection');
                $finish('product_group', $row['id'], '', ((int) $row['enabled'] === 1) ? '' : 'disabled');
            } else {
                $put('product_group', $row['id'], lang('Product Group'), '', '', '', false, 'bi-collection');
            }
        }
    }

    if (!empty($ids['offer'])) {
        $rows = (defined('ECOMMERCE') && ECOMMERCE === true)
            ? (array) db_items("SELECT id, code, description, status FROM offers WHERE id IN (" . $in('offer') . ")")
            : array();

        foreach ($rows as $row) {
            if ($viewer['ecommerce']) {
                $code = trim((string) $row['code']);
                $label = ($code !== '') ? $code : trim((string) $row['description']);
                $meta = ($code !== '') ? trim((string) $row['description']) : '';

                $put('offer', $row['id'], $label, ws_record_address('offer', $row['id'], $base), $meta,
                    ($row['status'] === 'enabled') ? '' : lang('Disabled'), true, 'bi-tag');
                $finish('offer', $row['id'], '', ($row['status'] === 'enabled') ? '' : 'disabled');
            } else {
                $put('offer', $row['id'], lang('Offer'), '', '', '', false, 'bi-tag');
            }
        }
    }

    if (!empty($ids['cart_quote'])) {
        // Whom each quote was made for and how many lines it holds, in one
        // query. The contact's name is shown to whoever opens the cart quote
        // list, which names it too: the ecommerce right.
        $rows = ((defined('ECOMMERCE') && ECOMMERCE === true) && pg_cart_quotes_ready())
            ? (array) db_items("SELECT q.id, q.status, q.valid_until, c.first_name, c.last_name, c.company, c.business_country,
                    (SELECT COUNT(*) FROM cart_quote_items AS i WHERE i.cart_quote_id = q.id) AS line_count
                FROM cart_quotes AS q
                LEFT JOIN contacts AS c ON c.id = q.contact_id" . pg_contact_since_sql('cart_quotes', null, 'q') . "
                WHERE q.id IN (" . $in('cart_quote') . ")")
            : array();

        $now = time();

        foreach ($rows as $row) {
            if ($viewer['ecommerce']) {
                $ref = ws_cart_quote_ref($row, $now, $base);

                $put('cart_quote', $row['id'], $ref['label'], $ref['url'], $ref['meta'], $ref['status'], true, 'bi-cart3');
                $finish('cart_quote', $row['id'], '', pg_cart_quote_state($row, $now));
            } else {
                $put('cart_quote', $row['id'], lang('Cart quote'), '', '', '', false, 'bi-cart3');
            }
        }
    }

    if (!empty($ids['user_account'])) {
        $roles = array(0 => lang('Administrator'), 1 => lang('Designer'), 2 => lang('Manager'), 3 => lang('User'));

        foreach ((array) db_items("SELECT user_id, user_username, user_email, user_role FROM user WHERE user_id IN (" . $in('user_account') . ")") as $row) {
            if ($viewer['users']) {
                // edit_user.php opens only a strictly lower role (any for an
                // administrator): otherwise the chip keeps its text, no link.
                $user_url = pg_can_open_user(array('role' => $viewer['role']), $row['user_role'])
                    ? ws_record_address('user_account', $row['user_id'], $base)
                    : '';

                $put('user_account', $row['user_id'], $row['user_username'], $user_url,
                    (string) $row['user_email'], $roles[(int) $row['user_role']] ?? '', true, 'bi-person-badge');
            } else {
                $put('user_account', $row['user_id'], lang('User'), '', '', '', false, 'bi-person-badge');
            }
        }
    }

    if (!empty($ids['erp_account'])) {
        $rows = (defined('ERP_ENABLED') && ERP_ENABLED)
            ? (array) db_items("SELECT id, kind, title, tax_number, balance, status FROM erp_accounts WHERE id IN (" . $in('erp_account') . ")")
            : array();

        $kinds = array('customer' => lang('Customer'), 'supplier' => lang('Supplier'), 'both' => lang('Customer and supplier'));
        $deposits = $viewer['erp'] ? ws_erp_deposits_beside(array_column($rows, 'balance', 'id')) : array();

        foreach ($rows as $row) {
            if ($viewer['erp']) {
                $balance = ws_erp_balance_out($row['balance']);
                $meta = pg_trim_letters(($kinds[$row['kind']] ?? '') . ' · ' . $balance . ' · ' . ($deposits[(int) $row['id']] ?? ''), ' ·');

                $put('erp_account', $row['id'], $row['title'], $base . 'edit_erp_account.php?id=' . (int) $row['id'], $meta,
                    ($row['status'] === 'passive') ? lang('Passive') : '', true, 'bi-building');
                $finish('erp_account', $row['id'], $balance, ($row['status'] === 'passive') ? 'passive' : '');
            } else {
                $put('erp_account', $row['id'], lang('Current account'), '', '', '', false, 'bi-building');
            }
        }
    }

    if (!empty($ids['waybill'])) {
        $rows = (defined('ERP_ENABLED') && ERP_ENABLED)
            ? (array) db_items("SELECT w.id, w.full_number, w.status, w.issue_date, w.updated_at, a.title AS account_title
                FROM erp_waybills w LEFT JOIN erp_accounts a ON a.id = w.account_id
                WHERE w.id IN (" . $in('waybill') . ")")
            : array();

        $statuses = array('draft' => lang('Draft'), 'issued' => lang('Issued'), 'cancelled' => lang('Cancelled'));

        foreach ($rows as $row) {
            if ($viewer['erp']) {
                $number = ((string) $row['full_number'] !== '') ? $row['full_number'] : lang('Draft');

                $put('waybill', $row['id'], lang('Delivery Note') . ' ' . $number, $base . 'edit_erp_waybill.php?id=' . (int) $row['id'],
                    pg_trim_letters((string) $row['account_title'] . ' · ' . $date_out($row['issue_date']), ' ·'),
                    $statuses[$row['status']] ?? (string) $row['status'], true, 'bi-truck');
                $finish('waybill', $row['id'], '', $row['status'], $row['updated_at']);
            } else {
                $put('waybill', $row['id'], lang('Delivery Note'), '', '', '', false, 'bi-truck');
            }
        }
    }

    if (!empty($ids['label'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipment_labels.php');

        $rows = pg_shipment_labels_ready()
            ? (array) db_items("SELECT l.id, l.order_id, l.number, l.driver, l.state, o.order_number
                FROM shipment_labels l LEFT JOIN orders o ON o.id = l.order_id
                WHERE l.id IN (" . $in('label') . ")")
            : array();

        $statuses = array('active' => lang('Active'), 'cancelled' => lang('Cancelled'), 'failed' => lang('Failed'), 'asked' => lang('Unknown'));

        foreach ($rows as $row) {
            if ($viewer['ecommerce']) {
                // Only an active label has a document to open.
                $put('label', $row['id'], lang('Shipping Label') . ' ' . (((string) $row['number'] !== '') ? $row['number'] : '#' . (int) $row['id']),
                    $base . (($row['state'] === 'active') ? 'shipment_label.php?id=' . (int) $row['id'] : 'view_order.php?id=' . (int) $row['order_id']),
                    pg_trim_letters(pg_shipment_label_driver_name($row['driver']) . (((string) $row['order_number'] !== '') ? ' · ' . lang('Order') . ' #' . $row['order_number'] : ''), ' ·'),
                    $statuses[$row['state']] ?? (string) $row['state'], true, 'bi-upc-scan');
                $finish('label', $row['id'], '', $row['state']);
            } else {
                $put('label', $row['id'], lang('Shipping Label'), '', '', '', false, 'bi-upc-scan');
            }
        }
    }

    if (!empty($ids['receipt'])) {
        $rows = (defined('ERP_ENABLED') && ERP_ENABLED)
            ? (array) db_items("SELECT c.id, c.doc_type, c.doc_date, c.amount, c.currency, " . ws_erp_account_copy_select('erp_cash_transactions', 'c', 'a') . "
                FROM erp_cash_transactions c LEFT JOIN erp_accounts a ON a.id = c.account_id
                WHERE c.id IN (" . $in('receipt') . ") AND c.doc_type IN ('collection', 'payment')")
            : array();

        $receipt_numbers = $rows ? array_column((array) db_items("SELECT c.id, " . ws_erp_receipt_number_sql() . " AS full_number
            FROM erp_cash_transactions c WHERE c.id IN (" . $in('receipt') . ")"), 'full_number', 'id') : array();

        foreach ($rows as $row) {
            $title = (($row['doc_type'] === 'collection') ? lang('Receipt') : lang('Payment')) . ' '
                . (((string) ($receipt_numbers[$row['id']] ?? '') !== '') ? $receipt_numbers[$row['id']] : '#' . (int) $row['id']);

            if ($viewer['erp_cash']) {
                $put('receipt', $row['id'], $title, $base . 'erp_receipt.php?id=' . (int) $row['id'],
                    pg_trim_letters((string) $row['account_title'] . ' · ' . ws_erp_money_out($row['amount'], $row['currency']) . ' · ' . $date_out($row['doc_date']), ' ·'),
                    '', true, 'bi-cash-coin');
                $finish('receipt', $row['id'], ws_erp_money_out($row['amount'], $row['currency']), '');
            } else {
                $put('receipt', $row['id'], lang('Cash receipt'), '', '', '', false, 'bi-cash-coin');
            }
        }
    }

    if (!empty($ids['edoc'])) {
        $rows = (defined('ERP_ENABLED') && ERP_ENABLED)
            ? (array) db_items("SELECT id, gib_number, supplier_title, total, currency, issue_date, status, updated_at FROM erp_edoc_inbox WHERE id IN (" . $in('edoc') . ")")
            : array();

        $statuses = array('new' => lang('New'), 'imported' => lang('Imported'), 'ignored' => lang('Ignored'));

        foreach ($rows as $row) {
            if ($viewer['erp']) {
                $put('edoc', $row['id'], lang('Incoming e-invoice') . ' ' . $row['gib_number'], $base . 'erp_inbox_document.php?id=' . (int) $row['id'],
                    pg_trim_letters((string) $row['supplier_title'] . ' · ' . ws_erp_money_out($row['total'], $row['currency']), ' ·'),
                    $statuses[$row['status']] ?? (string) $row['status'], true, 'bi-envelope-paper');
                $finish('edoc', $row['id'], ws_erp_money_out($row['total'], $row['currency']), $row['status'], $row['updated_at']);
            } else {
                $put('edoc', $row['id'], lang('Incoming e-invoice'), '', '', '', false, 'bi-envelope-paper');
            }
        }
    }

    if (!empty($ids['erp_quote'])) {
        // The joined invoice's status tells an invoiced quote whose invoice
        // was cancelled or deleted (accepted again) from one still invoiced.
        $rows = ws_erp_quotes_readable()
            ? (array) db_items("SELECT q.id, q.full_number, q.status, q.valid_until, q.grand_total, q.currency, a.title AS account_title,
                    i.status AS invoice_status
                FROM erp_quotes q
                LEFT JOIN erp_accounts a ON a.id = q.account_id
                LEFT JOIN erp_invoices i ON i.id = q.invoice_id
                WHERE q.id IN (" . $in('erp_quote') . ")")
            : array();

        if ($rows) {
            require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
        }

        $statuses = $rows ? erp_quote_statuses() : array();

        foreach ($rows as $row) {
            if ($viewer['erp']) {
                $number = ((string) $row['full_number'] !== '') ? $row['full_number'] : '#' . (int) $row['id'];
                $state = erp_quote_state($row);

                // grand_total is in the quote's own currency (erp_quote_save()
                // keeps the base figure apart), so it is printed in that
                // currency, as the quote screens print it; ws_money_out()
                // would show it under the base symbol.
                $put('erp_quote', $row['id'], lang('Sales quote') . ' ' . $number, $base . 'edit_erp_quote.php?id=' . (int) $row['id'],
                    pg_trim_letters((string) $row['account_title'] . ' · ' . erp_money_out_currency((int) $row['grand_total'], (string) $row['currency']), ' ·'),
                    $statuses[$state][0] ?? $state, true, 'bi-file-earmark-text');
                $finish('erp_quote', $row['id'], erp_money_out_currency((int) $row['grand_total'], (string) $row['currency']), $state);
            } else {
                $put('erp_quote', $row['id'], lang('Sales quote'), '', '', '', false, 'bi-file-earmark-text');
            }
        }
    }

    if (!empty($ids['form'])) {
        $rows = (array) db_items("SELECT f.id, f.page_id, f.reference_code, f.submitted_timestamp, f.complete, p.page_folder, c.form_name,
                (SELECT title_data.data " . ws_form_title_from_sql('f.id') . " LIMIT 1) AS title
            FROM forms f
            LEFT JOIN page p ON p.page_id = f.page_id
            LEFT JOIN custom_form_pages c ON c.page_id = f.page_id
            WHERE f.id IN (" . $in('form') . ")");

        $opened = array();
        $judged = ((int) $viewer['role'] >= 3) ? pg_page_draft_judged_folders() : array();

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_made_state.php');
        $tickets = pg_order_made_states(array_column($rows, 'id'));

        foreach ($rows as $row) {
            if ($viewer['forms'] && $folder_open($judged[(int) $row['page_id']] ?? $row['page_folder'])) {
                $name = ((string) $row['form_name'] !== '') ? $row['form_name'] : lang('Form');

                list($label, $code) = ws_form_ref_name($name, $row['reference_code'], $row['title']);

                $put('form', $row['id'], $label, ws_record_address('form', $row['id'], $base),
                    pg_trim_letters($code . ' · ' . $date_out($row['submitted_timestamp']), ' ·'), ((int) $row['complete'] === 1) ? pg_order_made_state_text($tickets[(int) $row['id']] ?? null) : lang('Incomplete'), true, 'bi-ui-checks');
                $opened[] = (int) $row['id'];
            } else {
                $put('form', $row['id'], lang('Form'), '', '', '', false, 'bi-ui-checks');
            }
        }

        // The first fields of the ones the reader may open, for the card
        // drawn under a message that tags them (watch.php).
        if (!empty($opened) && function_exists('ws_events_form_values')) {
            foreach (ws_events_form_values($opened, WS_FORM_CARD_FIELDS) as $form_id => $fields) {
                $out['form:' . (int) $form_id]['fields'] = $fields;
            }
        }
    }

    if (!empty($ids['calendar_event'])) {
        $rows = (array) db_items("SELECT id, name, start_time, all_day, location, published FROM calendar_events WHERE id IN (" . $in('calendar_event') . ")");

        // Below the managers, a calendar event is for whoever may edit one of
        // the calendars it is in.
        $allowed = array();

        if ($viewer['calendars'] && ($viewer['role'] >= 3) && !empty($rows)) {
            foreach ((array) db_values("SELECT DISTINCT x.calendar_event_id
                FROM calendar_events_calendars_xref x
                JOIN users_calendars_xref u ON u.calendar_id = x.calendar_id AND u.user_id = '" . (int) $viewer['id'] . "'
                WHERE x.calendar_event_id IN (" . $in('calendar_event') . ")") as $event_id) {
                $allowed[(int) $event_id] = true;
            }
        }

        foreach ($rows as $row) {
            $open = $viewer['calendars'] && (($viewer['role'] < 3) || isset($allowed[(int) $row['id']]));

            if ($open) {
                $time = strtotime((string) $row['start_time']);
                $when = ($time > 0) ? pg_short_time_text($time, ((int) $row['all_day'] === 1) ? 'date' : 'date_and_time') : '';

                $put('calendar_event', $row['id'], $row['name'], $base . 'edit_calendar_event.php?id=' . (int) $row['id'],
                    pg_trim_letters($when . ' · ' . (string) $row['location'], ' ·'), ((int) $row['published'] === 1) ? '' : lang('Unpublished'), true, 'bi-calendar-event');
                $about('calendar_event', $row['id'], (($time > 0) ? ws_day_label(date('Y-m-d', $time), true) . (((int) $row['all_day'] === 1) ? '' : ' ' . pg_short_time_text($time, 'time')) : '') . ' · ' . (string) $row['location']);
            } else {
                $put('calendar_event', $row['id'], lang('Calendar Event'), '', '', '', false, 'bi-calendar-event');
            }
        }
    }

    // A booking resolves for roles 0-2, and for a role-3 staff member only
    // when it is on their own agenda, as edit_booking.php opens it.
    if (!empty($ids['booking'])) {
        $rows = array();
        $scope = false;
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda.php');

        if (function_exists('pg_booking_ready') && pg_booking_ready()) {
            $scope = pg_booking_agenda_user_scope(array('id' => (int) $viewer['id'], 'role' => (int) $viewer['role']));
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_resources.php');
            $rows = (array) db_items("SELECT b.id, b.staff_id, b.name, b.start_at, b.status, s.name AS service_name" . pg_booking_row_took_sql('b') . "
                FROM bookings b
                LEFT JOIN booking_services s ON s.id = b.service_id
                WHERE b.id IN (" . $in('booking') . ")");
            $rows = pg_booking_rows_took($rows);
        }

        $statuses = $rows ? pg_booking_agenda_status_badges() : array();

        foreach ($rows as $row) {
            if (pg_booking_agenda_scope_allows($scope, (int) $row['staff_id'])) {
                $put('booking', $row['id'], implode(' · ', array_filter(array((string) $row['service_name'], (string) $row['name']), 'strlen')), ws_record_address('booking', $row['id'], $base),
                    pg_booking_agenda_time((int) $row['start_at'], true) . (isset($row['resources']) ? ' · ' . $row['resources'] : ''), (string) ($statuses[$row['status']][0] ?? $row['status']), true, 'bi-calendar-check');
                $finish('booking', $row['id'], pg_booking_agenda_time((int) $row['start_at'], true), $row['status']);
                $about('booking', $row['id'], ws_day_label(date('Y-m-d', (int) $row['start_at']), true) . ' ' . pg_booking_agenda_time((int) $row['start_at']) . (isset($row['resources']) ? ' · ' . $row['resources'] : ''));
            } else {
                $put('booking', $row['id'], lang('Booking'), '', '', '', false, 'bi-calendar-check');
            }
        }
    }

    if (!empty($ids['plan'])) {
        $rows = (array) db_items("SELECT * FROM ws_events WHERE id IN (" . $in('plan') . ")");
        $people = array();

        foreach ((array) db_items("SELECT event_id, user_id FROM ws_event_people WHERE event_id IN (" . $in('plan') . ")") as $row) {
            $people[(int) $row['event_id']][] = (int) $row['user_id'];
        }

        $kinds = ws_event_kinds();
        $scope = $viewer['member'] ? ws_board_scope($viewer) : array();
        $departments = $viewer['member'] ? ws_user_department_ids($viewer['id']) : array();

        foreach ($rows as $row) {
            $row['people'] = $people[(int) $row['id']] ?? array();

            // Seen by whoever it is about, and by whoever sees the board of
            // one of the people in it.
            // Not in an answer a guest reads along (ws_ai_asker()).
            $open = $viewer['member'] && empty($viewer['answers_in']['outsider']) && (($scope === true) || ws_event_applies($row, $viewer['id'], $departments)
                || !empty(array_intersect($row['people'], (array) $scope)));

            if ($open) {
                $from = pg_short_time_text((int) $row['starts_at'], 'date');
                $to = pg_short_time_text((int) $row['ends_at'], 'date');

                $put('plan', $row['id'], $row['title'], $base . 'workspace_board.php?from=' . date('Y-m-d', (int) $row['starts_at']),
                    pg_trim_letters(($kinds[$row['kind']] ?? '') . ' · ' . $from . (($to !== $from) ? ' – ' . $to : ''), ' ·'), '', true, 'bi-calendar-week');
                $about('plan', $row['id'], ($kinds[$row['kind']] ?? '') . ' · ' . ws_day_label(date('Y-m-d', (int) $row['starts_at']), true)
                    . (($to !== $from) ? ' – ' . ws_day_label(date('Y-m-d', (int) $row['ends_at']), true) : ''));
            } else {
                $put('plan', $row['id'], lang('Plan item'), '', '', '', false, 'bi-calendar-week');
            }
        }
    }

    if (!empty($ids['task'])) {
        $rows = ws_rows_ahead_all('task', $ids['task']);
        $assignees = ws_rows_ahead_all('task_people', $ids['task']);

        if (($rows === null) || ($assignees === null)) {
            $rows = (array) db_items("SELECT * FROM ws_tasks WHERE id IN (" . $in('task') . ") AND " . ws_task_live_sql());
            $assignees = ws_task_assignees_map(array_keys($ids['task']));
        }

        $task_day = ws_refs_task_day($viewer);

        foreach ($rows as $row) {
            $id = (int) $row['id'];

            if (ws_can_see_task($viewer, $row, $assignees[$id] ?? array())) {
                $due_label = ws_task_due_label($row, $task_day);

                $put('task', $id, ws_task_number($id) . ' · ' . $row['title'], $base . 'workspace_tasks.php?task=' . $id,
                    $due_label, ws_task_status_label($row['status']), true, 'bi-check2-square');
                $finish('task', $id, $due_label, $row['status']);
            } else {
                $put('task', $id, ws_task_number($id), '', '', '', false, 'bi-check2-square');
            }
        }
    }

    if (!empty($ids['channel'])) {
        $rows = ws_channels_by_ids($ids['channel']);
        ksort($rows);

        ws_channels_can_read_ahead($viewer, $rows);

        foreach ($rows as $row) {
            if (ws_can_read_channel($viewer, $row)) {
                // The icon the channel was given, with the mark of its kind in
                // the corner, else the icon its kind gives (channel_icons.php).
                $look = ws_channel_ref_icon($row);

                $put('channel', $row['id'], '#' . $row['name'], $base . 'workspace.php?channel=' . (int) $row['id'], $row['topic'], '', true, $look['icon']);

                $out['channel:' . (int) $row['id']]['badge'] = $look['badge'];
            } else {
                $put('channel', $row['id'], lang('Private channel'), '', '', '', false, 'bi-lock');
            }
        }
    }

    // Another message pointed at: seen only by a reader of its channel
    // (message_refs.php).
    if (!empty($ids['message'])) {
        $out = ws_message_refs_resolve($viewer, $ids['message']) + $out;
    }

    // Tags whose record is gone are still drawn, and say so. gone tells them
    // apart from a record the reader may not see (known false too).
    foreach ((array) $tokens as $token) {
        $key = $token['type'] . ':' . (int) $token['id'];

        if (!isset($out[$key])) {
            $put($token['type'], $token['id'], lang('Deleted record'), '', '', '', false, 'bi-x-circle');
            $out[$key]['gone'] = true;
        }
    }

    // An application is told a record's name with the scope that reads such
    // a record (change_scopes.php).
    return isset($viewer['record_scopes']) ? ws_change_scoped_refs($out, $viewer['record_scopes']) : $out;
}

/**
 * Message rows as this reader is given their words: the title of a request to
 * approve a change by the record it names (app_titles.php), the line of a
 * scheduled action's run by the records it names, and for an application
 * (ws_viewer_scoped()) the decision of a change by its scopes.
 * Taken before the tags of the rows are resolved, and for all rows at once.
 *
 * @param array   $viewer
 * @param array[] $rows   ws_messages rows, or parts of them with their id
 * @return array[]
 */
function ws_rows_as_read($viewer, $rows)
{
    $read = ws_titles_as_read($viewer, $rows, 'body');

    // The line of a scheduled action's run stands in a system message.
    foreach ($read as $row) {
        if ((string) ($row['kind'] ?? 'system') === 'system') {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/scheduled_lines.php');
            $read = ws_scheduled_lines_as_read($viewer, $read, $viewer['record_scopes'] ?? null);
            break;
        }
    }

    // A row whose title was held back says nothing more to be read.
    foreach (isset($viewer['record_scopes']) ? $read : array() as $key => $row) {
        if (($row['body'] ?? null) === ($rows[$key]['body'] ?? null)) {
            $read[$key] = ws_change_scoped_row($viewer, $row);
        }
    }

    return $read;
}

/**
 * The tone of a record's status pill in the # list, from the status code
 * the record stores: teal done or paid, blue under way, amber waiting on
 * somebody, rose cancelled or refused, gray switched off or over. '' for a
 * code with no pill (the status then stays in the row's detail). Pure.
 *
 * @param string $type ws_ref_types() key
 * @param string $code the stored status ('disabled' and 'passive' for the
 *                     records that keep a flag instead)
 * @return string teal, blue, amber, rose, violet, gray or ''
 */
function ws_ref_status_tone($type, $code)
{
    $tones = array(
        'order'         => array('complete' => 'teal', 'exported' => 'blue', 'incomplete' => 'amber', 'cancelled' => 'rose'),
        'invoice'       => array('draft' => 'gray', 'issued' => 'blue', 'partially_paid' => 'amber', 'paid' => 'teal', 'cancelled' => 'rose'),
        'waybill'       => array('draft' => 'gray', 'issued' => 'blue', 'cancelled' => 'rose'),
        'label'         => array('active' => 'teal', 'asked' => 'amber', 'failed' => 'amber', 'cancelled' => 'rose'),
        'edoc'          => array('new' => 'blue', 'imported' => 'teal', 'ignored' => 'gray'),
        'erp_quote'     => array('open' => 'blue', 'expired' => 'gray', 'accepted' => 'teal', 'rejected' => 'rose', 'invoiced' => 'violet', 'cancelled' => 'gray'),
        'cart_quote'    => array('open' => 'blue', 'ordered' => 'teal', 'expired' => 'gray', 'cancelled' => 'rose'),
        'booking'       => array('held' => 'gray', 'requested' => 'amber', 'confirmed' => 'teal', 'cancelled' => 'rose', 'no_show' => 'gray', 'done' => 'blue'),
        'task'          => array('todo' => 'gray', 'doing' => 'blue', 'waiting' => 'amber', 'done' => 'teal', 'cancelled' => 'rose'),
        'product'       => array('disabled' => 'gray'),
        'product_group' => array('disabled' => 'gray'),
        'offer'         => array('disabled' => 'gray'),
        'erp_account'   => array('passive' => 'gray'),
    );

    return $tones[(string) $type][(string) $code] ?? '';
}

/**
 * What the # list draws of a found record (ws_refs_resolve() entry): the
 * detail line without the end text, the end (a total, a balance, a time)
 * and the status as a pill with its tone. A status with no tone stays in
 * the detail, as the tag's meta has it. Pure.
 *
 * @param array $ref meta, status, and where the kind has them end, tone
 * @return array detail, end, status (label, tone; null when no pill)
 */
function ws_ref_search_row($ref)
{
    $end = trim((string) ($ref['end'] ?? ''));
    $status = trim((string) ($ref['status'] ?? ''));
    $tone = (string) ($ref['tone'] ?? '');
    $parts = array();

    foreach (explode(' · ', (string) ($ref['meta'] ?? '')) as $part) {
        $part = trim($part);

        if (($part !== '') && ($part !== $end)) {
            $parts[] = $part;
        }
    }

    if (($status !== '') && ($tone === '')) {
        $parts[] = $status;
    }

    return array(
        'detail' => implode(' · ', $parts),
        'end'    => $end,
        'status' => (($status !== '') && ($tone !== '')) ? array('label' => $status, 'tone' => $tone) : null,
    );
}

/**
 * The # list's answer to words typed with no kind picked: every kind the
 * reader may tag, in the order of ws_ref_types(), up to $per records each,
 * so the list draws them under each kind's label with how many it found.
 *
 * @param array  $viewer
 * @param string $query  two characters at least
 * @param int    $per    records asked of each kind, 1 to 10
 * @return array[] ws_ref_search() rows, each kind's together
 */
function ws_ref_search_grouped($viewer, $query, $per)
{
    $query = trim((string) $query);
    $per = max(1, min(10, (int) $per));
    $out = array();

    if (pg_search_text_length($query) < 2) {
        return $out;
    }

    foreach (array_keys(ws_ref_types($viewer)) as $key) {
        foreach (ws_ref_search($viewer, $key, $query, $per) as $item) {
            $out[] = $item;
        }
    }

    return $out;
}

/**
 * The number of a receipt or a payment, erp_cash_transactions read as c: ''
 * until the update adds the column. Read here and not from the ERP's own
 * file, which is not loaded for a tag.
 *
 * @return string
 */
function ws_erp_receipt_number_sql()
{
    return waf_table_has_column('erp_cash_transactions', 'full_number') ? 'c.full_number' : "''";
}

/**
 * What the tag picker's search reads as a record's number: what is typed
 * when it is a whole number (1045 or #1045), as the cart quote's search
 * reads it; '' for anything else, so the digits in "Q4 report" or a company
 * named "A101" do not turn a search by title or name into one by number.
 * Pure.
 *
 * @param string $query
 * @return string the digits, '' when the query is no number
 */
function ws_ref_search_number($query)
{
    return preg_match('/^#?([0-9]{1,20})$/', trim((string) $query), $match) ? $match[1] : '';
}

/**
 * The words typed after # looked for in a record's columns: a name, a title
 * or a company is matched as the Workspace's other searches match
 * (ws_text_like_sql()), so "yildiz" and "YILDIZ" find "Yıldız"; a number, an
 * SKU or an e-mail address holds no Turkish word and keeps the plain LIKE.
 * Every pattern is '%…%', which reads the rows without an index either way.
 * Pure when the charset is given.
 *
 * @param string      $query
 * @param array       $text    SQL expressions of names and titles, never
 *                             input; a person's or a company's name as
 *                             pg_name_search_column()
 * @param string[]    $exact   SQL expressions matched as typed, never input
 * @param string|null $charset the connection charset; null reads it
 * @return string parenthesised SQL condition
 */
function ws_ref_search_like_sql($query, $text, $exact = array(), $charset = null)
{
    $parts = array();

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/commands.php');

    foreach ($text as $column) {
        $parts[] = ws_text_like_sql($column, $query, $charset);
    }

    foreach ($exact as $column) {
        $parts[] = $column . " LIKE '%" . e(escape_like((string) $query)) . "%'";
    }

    return '(' . implode(' OR ', $parts) . ')';
}

/**
 * The rows of the Title field of a submitted form: a collection's record is
 * known by its title, as its form's lists and mails name it. Pure.
 *
 * @param string $form_id the SQL expression of the form's id
 * @return string FROM … WHERE …, the title in title_data.data
 */
function ws_form_title_from_sql($form_id)
{
    return "FROM form_data AS title_data
        INNER JOIN form_fields AS title_field ON (title_field.id = title_data.form_field_id) AND (title_field.rss_field = 'title') AND (title_field.office_use_only = 0)
        WHERE (title_data.form_id = " . $form_id . ")";
}

/**
 * The product group of the very name typed before those that only hold it:
 * the few rows of the search would else leave it out.
 *
 * @param string $query
 * @return string a part of ORDER BY, '' for nothing typed
 */
function ws_product_group_search_order_sql($query)
{
    $query = trim((string) $query);

    return ($query === '') ? '' : "(product_groups.name = '" . e($query) . "') DESC, ";
}

/**
 * The condition that finds a submitted form by its title.
 *
 * @param string $query
 * @return string
 */
function ws_form_title_search_sql($query)
{
    return 'EXISTS (SELECT 1 ' . ws_form_title_from_sql('forms.id') . ' AND ' . pg_list_search_text_sql('title_data.data', $query) . ')';
}

/**
 * How a submitted form is named where it is linked: by its title with the
 * form and the code beside it, by the form and the code when it has none.
 * Pure.
 *
 * @param string $form_name
 * @param string $code
 * @param string $title
 * @return array the name, and what stands beside it ('' for nothing)
 */
function ws_form_ref_name($form_name, $code, $title)
{
    $known = trim($form_name . ' ' . $code);
    $title = trim((string) preg_replace('/\s+/u', ' ', (string) $title));

    if ($title === '') {
        return array($known, '');
    }

    return array((mb_strlen($title) > 120) ? rtrim(mb_substr($title, 0, 119)) . '…' : $title, $known);
}

/**
 * The kinds whose search holds the reader's scope in its own query
 * (ws_record_search_scope()), so every row it matches is one they may see.
 * Pure.
 *
 * @return string[]
 */
function ws_ref_search_scoped_kinds()
{
    return array('order', 'product', 'product_group', 'offer', 'contact', 'user_account', 'form', 'booking', 'file', 'page');
}

/**
 * What ws_ref_search() asks of a kind of ws_ref_search_scoped_kinds(): the
 * words, then the reader's scope.
 *
 * @param array  $viewer
 * @param string $type
 * @param string $query
 * @return string SQL after WHERE, over the kind's search from
 */
function ws_ref_search_where($viewer, $type, $query)
{
    $where = ws_record_search_where($type, $query, function ($names, $exact, $words) {
        return ws_ref_search_like_sql($words, $names, $exact);
    }) . ws_record_search_scope($type, $viewer);

    // Files with no folder are the ones other modules keep for themselves
    // (ERP documents, a channel's attachments before channels had folders);
    // the Workspace folder's files belong to the conversation or note they
    // were posted in.
    if ($type === 'file') {
        $where .= ' AND ' . ws_ref_file_search_where(ws_library_parents(), ws_library_workspace_folder());
    }

    return $where;
}

/**
 * Records of one type that match what is being typed after # or @, for the
 * picker. Only what the reader may see is offered.
 *
 * @param array  $viewer
 * @param string $type
 * @param string $query
 * @param int    $limit
 * @param array|null $only the kinds asked among, for every kind at once
 * @param bool   $cut   by reference: there may be more than were returned
 * @return array[] token, type, id, label, meta, icon, badge; and for the #
 *                 list detail, end and status (ws_ref_search_row())
 */
function ws_ref_search($viewer, $type, $query, $limit = 8, $only = null, &$cut = false)
{
    $cut = false;
    $query = trim((string) $query);
    $like = e(escape_like($query));
    $limit = max(1, min(20, (int) $limit));
    $number = ws_ref_search_number($query);
    $out = array();
    $found = array();

    $types = ws_ref_types($viewer);

    if (($type === 'user') || ($type === 'dept')) {
        if ($type === 'user') {
            foreach (ws_team_members() as $person) {
                if (($query === '') || pg_name_search_matches($person['name'], $query) || pg_name_search_matches($person['username'], $query)) {
                    $out[] = array('token' => '<@user:' . $person['id'] . '>', 'type' => 'user', 'id' => $person['id'],
                        'label' => $person['name'], 'meta' => $person['title'], 'icon' => 'bi-person', 'avatar' => $person['avatar']);
                }

                if (count($out) >= $limit) {
                    $cut = true;
                    break;
                }
            }
        } else {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/commands.php');

            foreach (ws_departments() as $department) {
                if (($query === '') || ws_text_contains($department['name'], $query)) {
                    $out[] = array('token' => '<@dept:' . $department['id'] . '>', 'type' => 'dept', 'id' => $department['id'],
                        'label' => $department['name'], 'meta' => lang('Department'), 'icon' => 'bi-people');
                }
            }
        }

        return array_slice($out, 0, $limit);
    }

    // Every kind at once: a few of each, in the order the kinds are listed,
    // each line saying what it is. Only once something is typed - with
    // nothing to match, every table would answer with its newest rows.
    if ($type === 'all') {
        if (pg_search_text_length($query) < 2) {
            return array();
        }

        // Two of each, so the kinds further down the list are not crowded
        // out by the first ones that happen to match.
        $limit = max($limit, 12);

        foreach ($types as $key => $info) {
            // A field that takes only some kinds (a channel's customer) asks
            // among those.
            if (is_array($only) && !in_array($key, $only, true)) {
                continue;
            }

            if (count($out) >= $limit) {
                $cut = true;
                break;
            }

            // One more than taken, to know whether the kind has others.
            $more = false;
            $kind = ws_ref_search($viewer, $key, $query, 3, null, $more);
            $cut = $cut || $more;

            foreach (array_slice($kind, 0, 2) as $item) {
                $item['meta'] = pg_trim_letters($info['label'] . ' · ' . $item['meta'], ' ·');

                if (isset($item['about'])) {
                    $item['about'] = pg_trim_letters($info['label'] . ' · ' . $item['about'], ' ·');
                }

                $out[] = $item;
            }
        }

        $cut = $cut || (count($out) > $limit);

        return array_slice($out, 0, $limit);
    }

    if (!isset($types[$type]) || !ws_record_module_on($type)) {
        return array();
    }

    switch ($type) {

        case 'order':
        case 'product':
        case 'product_group':
        case 'offer':
        case 'contact':
        case 'user_account':
        case 'form':
        case 'booking':
        case 'file':
        case 'page':
            // The kinds the panel's search box finds too: the columns and the
            // reader's scope are one (ws_record_kinds(),
            // ws_record_search_scope()).
            if (($type === 'booking') && !pg_booking_ready()) {
                break;
            }

            $search = ws_record_kinds()[$type]['search'];
            $where = ws_ref_search_where($viewer, $type, $query);

            // A number typed: the record named by that very number first, then
            // those starting with it, then the one with it as its id, so
            // newer ones that only hold it do not take their place.
            $first = '';

            if ($search['number'] && ($number !== '')) {
                $first = '(' . $search['title'] . " = '" . $number . "') DESC, (" . $search['title'] . " LIKE '" . $number . "%') DESC, ("
                    . $search['id'] . " = '" . (int) $number . "') DESC, ";
            }

            // The names holding what was typed before those of another
            // spelling, which the few rows would else be filled with.
            if ($search['people'] && ($query !== '')) {
                $first .= pg_name_search_first_sql(array_map(function ($person) {
                    return ws_record_name_sql($person[0], $person[1]);
                }, $search['people']), ws_record_search_spaced($query));
            }

            // A kind that says how well a record matches: the best first.
            if (isset($search['rank'])) {
                $first .= call_user_func($search['rank'], $query);
            }

            $found = db_values("SELECT " . $search['id'] . " FROM " . ws_record_search_from($type) . "
                WHERE " . $where . "
                ORDER BY " . $first . $search['sort'] . " LIMIT " . $limit);
            break;

        case 'invoice':
            $found = db_values("SELECT i.id FROM erp_invoices i LEFT JOIN erp_accounts a ON a.id = i.account_id
                WHERE " . ws_ref_search_like_sql($query, array(pg_name_search_column('a.title')), array('i.full_number')) . "
                ORDER BY i.id DESC LIMIT " . $limit);
            break;

        case 'task':
            // By its number (17 or #17); "T-17" as the screens write it is
            // looked for in the titles too, the task itself first.
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/task_numbers.php');
            $asked = ws_task_number_asked($query);
            $where = ($number !== '')
                ? "id = '" . (int) $number . "'"
                : (($asked > 0) ? "(id = '" . $asked . "' OR " . ws_ref_search_like_sql($query, array('title')) . ')' : ws_ref_search_like_sql($query, array('title')));

            $found = db_values("SELECT id FROM ws_tasks WHERE " . ws_task_live_sql() . " AND " . $where . " ORDER BY " . (($asked > 0) ? "(id = '" . $asked . "') DESC, " : '') . "(status IN ('done', 'cancelled')), id DESC LIMIT " . ($limit * 3));
            break;

        case 'channel':
            $found = db_values("SELECT id FROM ws_channels WHERE archived_at = 0 AND kind NOT IN ('thread', 'mailbox', 'direct', 'assistant') AND " . ws_ref_search_like_sql($query, array('name')) . " ORDER BY name LIMIT " . ($limit * 3));
            break;

        case 'cart_quote':
            // By its number (12 or #12), else by whom it was made for;
            // newest first.
            if (preg_match('/^#?([0-9]{1,10})$/', $query, $digits)) {
                $where = "q.id = '" . (int) $digits[1] . "'";
            } elseif ($query === '') {
                $where = "1 = 1";
            } else {
                $where = '(' . ws_ref_search_like_sql($query, pg_name_search_columns(array('c.first_name', 'c.last_name', "CONCAT(c.first_name, ' ', c.last_name)", 'c.company')), array('c.email_address'))
                    . pg_email_search_or_sql(array('c.email_address'), $query) . pg_phone_search_or_sql(array('c.mobile_phone', 'c.business_phone', 'c.home_phone'), $query) . ')';
            }

            $found = pg_cart_quotes_ready()
                ? db_values("SELECT q.id FROM cart_quotes AS q LEFT JOIN contacts AS c ON c.id = q.contact_id" . pg_contact_since_sql('cart_quotes', null, 'q') . "
                    WHERE " . $where . "
                    ORDER BY q.id DESC LIMIT " . $limit)
                : array();
            break;

        case 'erp_account':
            $found = db_values("SELECT id FROM erp_accounts
                WHERE (" . ws_ref_search_like_sql($query, array(pg_name_search_column('title')), array('email')) . " OR tax_number LIKE '" . $like . "%'" . pg_email_search_or_sql(array('email'), $query) . pg_phone_search_or_sql(array('phone'), $query) . ")
                ORDER BY " . pg_name_search_first_sql(array('title'), $query) . "(status = 'active') DESC, title LIMIT " . $limit);
            break;

        case 'waybill':
            $found = db_values("SELECT w.id FROM erp_waybills w LEFT JOIN erp_accounts a ON a.id = w.account_id
                WHERE " . ws_ref_search_like_sql($query, array(pg_name_search_column('a.title')), array('w.full_number')) . "
                ORDER BY w.id DESC LIMIT " . $limit);
            break;

        case 'label':
            // By its tracking number or its order's number, newest first.
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipment_labels.php');

            $found = pg_shipment_labels_ready()
                ? db_values("SELECT l.id FROM shipment_labels l LEFT JOIN orders o ON o.id = l.order_id
                    WHERE " . ws_ref_search_like_sql($query, array('l.number', 'o.order_number')) . "
                    ORDER BY l.id DESC LIMIT " . $limit)
                : array();
            break;

        case 'receipt':
            $where = ($number !== '')
                ? "c.id = '" . (int) $number . "'"
                : ws_ref_search_like_sql($query, array_merge(pg_name_search_columns(ws_erp_account_copy_search_columns('erp_cash_transactions', 'c', 'a')), array('c.description')));

            // The receipt's number, whole or in part; digits alone are the end
            // of one, after the receipt with that id.
            $where = "(" . $where . " OR " . ws_erp_receipt_number_sql() . " LIKE '%" . e(escape_like(($number !== '') ? $number : (string) $query)) . (($number !== '') ? '' : '%') . "')";

            $found = db_values("SELECT c.id FROM erp_cash_transactions c LEFT JOIN erp_accounts a ON a.id = c.account_id
                WHERE c.doc_type IN ('collection', 'payment') AND " . $where . "
                ORDER BY " . (($number !== '') ? "(c.id = '" . (int) $number . "') DESC, " : '') . "c.id DESC LIMIT " . $limit);
            break;

        case 'edoc':
            $found = db_values("SELECT id FROM erp_edoc_inbox
                WHERE " . ws_ref_search_like_sql($query, array(pg_name_search_column('supplier_title')), array('gib_number')) . "
                ORDER BY id DESC LIMIT " . $limit);
            break;

        case 'erp_quote':
            // Found by what the list of quotes finds them by.
            if (ws_erp_quotes_readable()) {
                require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
                $where = erp_quote_search_sql($query, pg_list_search_connection_charset());

                $found = db_values("SELECT q.id FROM erp_quotes q
                    WHERE " . (($where !== '') ? $where : '1 = 1') . "
                    ORDER BY q.id DESC LIMIT " . $limit);
            }
            break;

        case 'calendar_event':
            $found = db_values("SELECT id FROM calendar_events
                WHERE " . ws_ref_search_like_sql($query, array('name', 'location')) . "
                ORDER BY start_time DESC LIMIT " . ($limit * 3));
            break;

        case 'plan':
            $found = db_values("SELECT id FROM ws_events
                WHERE " . ws_ref_search_like_sql($query, array('title')) . "
                ORDER BY starts_at DESC LIMIT " . ($limit * 3));
            break;
    }

    $tokens = array();

    // The kinds whose rights are asked below read three pages of rows.
    $cut = (count((array) $found) >= $limit * (in_array($type, array('task', 'channel', 'calendar_event', 'plan'), true) ? 3 : 1));

    foreach ((array) $found as $id) {
        $tokens[] = array('sigil' => '#', 'type' => $type, 'id' => (int) $id);
    }

    // In the order the search found them (newest first), not the order the
    // lookup happened to read them in.
    $resolved = ws_refs_resolve($viewer, $tokens);

    foreach ($tokens as $token) {
        $ref = $resolved[$token['type'] . ':' . $token['id']] ?? null;

        if (!$ref || !$ref['known']) {
            continue;
        }

        $out[] = array(
            'token' => '<#' . $ref['type'] . ':' . $ref['id'] . '>',
            'type'  => $ref['type'],
            'id'    => $ref['id'],
            'label' => $ref['label'],
            'meta'  => pg_trim_letters($ref['meta'] . (($ref['status'] !== '') ? ' · ' . $ref['status'] : ''), ' ·'),
            'icon'  => $ref['icon'],
            'badge' => (string) ($ref['badge'] ?? ''),
        ) + (isset($ref['about']) ? array('about' => pg_trim_letters($ref['about'] . (($ref['status'] !== '') ? ' · ' . $ref['status'] : ''), ' ·')) : array()) + ws_ref_search_row($ref);

        if (count($out) >= $limit) {
            $cut = $cut || (count($tokens) > $limit);
            break;
        }
    }

    return $out;
}

/**
 * Where the record's Workspace drawer says a message was written: its
 * channel's name, under a lock when the channel is private. A direct
 * message's row has no name: it reads as the other person, else "Direct
 * message", and under a lock, as only its two people read it. Pure.
 *
 * @param array  $channel    ws_channels row (name, kind)
 * @param string $other_name a direct message's other person, '' when gone
 * @return array name, private
 */
function ws_record_ref_where($channel, $other_name)
{
    // A talk with an assistant reads as its assistant, under a lock: only
    // its person reads it.
    if ((string) ($channel['kind'] ?? '') === 'assistant') {
        $name = function_exists('ws_talk_assistant_name') ? ws_talk_assistant_name((string) ($channel['assistant'] ?? '')) : '';

        return array('name' => ($name !== '') ? $name : lang('Assistant'), 'private' => true);
    }

    if ((string) ($channel['kind'] ?? '') === 'direct') {
        $other_name = trim((string) $other_name);

        return array('name' => ($other_name !== '') ? $other_name : lang('Direct message'), 'private' => true);
    }

    return array('name' => (string) ($channel['name'] ?? ''), 'private' => ((string) ($channel['kind'] ?? '') === 'private'));
}

/**
 * The namers ws_record_ref_sender() reads a message's writer with, one per
 * sender kind (an application's takes the line's time too); an e-mail's are read once for all the messages given.
 *
 * @param array $messages ws_messages rows (id, sender_kind, sender_id)
 * @return callable[] sender kind => function (int id): string
 */
function ws_record_ref_senders($messages)
{
    $mails = function_exists('ws_mail_items_map') ? ws_mail_items_map($messages) : array();

    return array(
        'user'  => 'ws_person_name',
        'app'   => function ($id, $at = 0) { return function_exists('ws_app_sender') ? ws_app_sender($id, $at)['name'] : ''; },
        'guest' => function ($id) { return function_exists('ws_guest_sender') ? ws_guest_sender($id)['name'] : ''; },
        'mail'  => function ($id) use ($mails) { return function_exists('ws_mail_sender') ? ws_mail_sender($mails[$id] ?? null)['name'] : ''; },
    );
}

/**
 * Who the record's Workspace drawer says wrote a message: sender_id is a
 * user's id only for a user's message; an application's, a guest's and an
 * e-mail's name their own rows, and a system line names nobody. Pure.
 *
 * @param array      $message  ws_messages row (sender_kind, sender_id)
 * @param callable[] $by_kind  sender kind => function (int id): string
 * @return string '' for a kind none names
 */
function ws_record_ref_sender($message, $by_kind)
{
    $kind = (string) ($message['sender_kind'] ?? '');
    $kind = ($kind !== '') ? $kind : 'user';

    return isset($by_kind[$kind]) ? (string) (($kind === 'app')
        ? call_user_func($by_kind[$kind], (int) ($message['sender_id'] ?? 0), (int) ($message['created_at'] ?? 0))
        : call_user_func($by_kind[$kind], (int) ($message['sender_id'] ?? 0))) : '';
}

/**
 * Where a record was talked about and which tasks point at it, for the
 * "Workspace" drawer on the record's own screen. Only what the reader may
 * see is counted: a mention in a channel they cannot read is not even
 * admitted to exist, nor a note or a table they do not reach.
 *
 * @param array  $viewer
 * @param string $type
 * @param int    $id
 * @param int    $limit
 * @return array messages, tasks, notes, rows (of workflow tables), channels
 *               (customer channels, for a contact), count
 */
function ws_record_refs($viewer, $type, $id, $limit = 20)
{
    $id = (int) $id;
    $out = array('messages' => array(), 'tasks' => array(), 'notes' => array(), 'rows' => array(), 'channels' => array(), 'count' => 0);

    if (!$viewer['member'] || ($id <= 0)) {
        return $out;
    }

    $sources = ws_ref_sources(db_items("SELECT r.source_type, r.source_id, r.channel_id
        FROM ws_refs r
        WHERE r.ref_type = '" . e($type) . "' AND r.ref_id = '" . $id . "'
        ORDER BY r.id DESC
        LIMIT 200"));

    $message_ids = $sources['message'];
    $task_ids = $sources['task'];

    if (!empty($message_ids)) {
        $messages = (array) db_items("SELECT m.id, m.channel_id, m.sender_kind, m.sender_id, m.body, m.kind, m.created_at, m.task_id
            FROM ws_messages m
            WHERE m.id IN (" . implode(',', $message_ids) . ") AND m.deleted_at = 0
            ORDER BY m.id DESC");

        $channels = array();
        $senders = ws_record_ref_senders($messages);
        $messages = ws_rows_as_read($viewer, $messages);

        foreach ($messages as $message) {
            $channel_id = (int) $message['channel_id'];

            if (!isset($channels[$channel_id])) {
                $channels[$channel_id] = ws_channel($channel_id);
            }

            if (!ws_can_read_channel($viewer, $channels[$channel_id])) {
                continue;
            }

            if (((int) $message['task_id'] > 0) && ($message['kind'] === 'task')) {
                $task_ids[(int) $message['task_id']] = (int) $message['task_id'];
            }

            if (count($out['messages']) < $limit) {
                $direct = ($channels[$channel_id]['kind'] === 'direct') ? ws_direct_other_id($channels[$channel_id], (int) $viewer['id']) : 0;
                $where = ws_record_ref_where($channels[$channel_id], ($direct > 0) ? ws_person_name($direct) : '');

                $out['messages'][] = array(
                    'id'         => (int) $message['id'],
                    'channel_id' => $channel_id,
                    'channel'    => $where['name'],
                    'private'    => $where['private'],
                    'sender'     => ws_record_ref_sender($message, $senders),
                    'kind'       => $message['kind'],
                    'excerpt'    => ws_plain_excerpt($viewer, $message['body'], 140),
                    'time'       => ws_time_label($message['created_at']),
                    'url'        => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/workspace.php?channel=' . $channel_id . '&message=' . (int) $message['id'],
                );
            }

            $out['count']++;
        }
    }

    if (!empty($task_ids)) {
        $tasks = (array) db_items("SELECT * FROM ws_tasks WHERE id IN (" . implode(',', $task_ids) . ") AND " . ws_task_live_sql() . " ORDER BY (status IN ('done', 'cancelled')), due_date IS NULL, due_date, id DESC");
        $assignees = ws_task_assignees_map(array_keys($task_ids));

        foreach (ws_tasks_with_parts($tasks) as $task) {
            $task_id = (int) $task['id'];

            if (!ws_can_see_task($viewer, $task, $assignees[$task_id] ?? array())) {
                continue;
            }

            $brief = ws_task_brief(array('_ws_today' => ws_task_reader_today()) + $task, $assignees[$task_id] ?? array());
            $brief['can_edit'] = ws_can_edit_task($viewer, $task, $assignees[$task_id] ?? array());
            $out['tasks'][] = $brief;
            $out['count']++;
        }
    }

    // Notes and table rows that tag it: each only where the reader reaches
    // the note or the row's table.
    $base = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/';

    foreach (ws_ref_notes_open($viewer, $sources['note']) as $note) {
        if (count($out['notes']) < $limit) {
            $out['notes'][] = array(
                'id'      => (int) $note['id'],
                'name'    => ws_note_title($viewer, $note),
                'owner'   => ws_person_name($note['user_id']),
                'excerpt' => ws_plain_excerpt($viewer, $note['body'], 140),
                'time'    => ws_time_label($note['updated_at']),
                'access'  => (string) $note['access'],
                'url'     => $base . 'workspace_notes.php?note=' . (int) $note['id'],
            );
        }

        $out['count']++;
    }

    foreach (ws_ref_rows_open($viewer, $sources['wtable_row'], array($type . ':' . $id)) as $row) {
        if (count($out['rows']) < $limit) {
            $out['rows'][] = $row + array('url' => $base . 'workspace_wtables.php?id=' . $row['table_id'] . '&row=' . $row['id'] . '#ws-wt-row-form');
        }

        $out['count']++;
    }

    // The channels about the customer this record is, or is tied to.
    if (in_array($type, ws_customer_types(), true)) {
        foreach (ws_customer_channels($type, $id) as $channel) {
            if (ws_can_read_channel($viewer, $channel)) {
                $out['channels'][] = array(
                    'id'      => (int) $channel['id'],
                    'name'    => $channel['name'],
                    'private' => ($channel['kind'] === 'private'),
                    'url'     => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/workspace.php?channel=' . (int) $channel['id'],
                );
            }
        }
    }

    return $out;
}

/**
 * How many times a record appears where the reader can see it, for the badge
 * on the record screen's button. The same rule as ws_record_refs().
 *
 * @param array  $viewer
 * @param string $type
 * @param int    $id
 * @return int
 */
function ws_record_ref_count($viewer, $type, $id)
{
    $refs = ws_record_refs($viewer, $type, $id, 1);

    return (int) $refs['count'] + count($refs['channels']);
}

<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The picker's registry and the answers of its endpoint (picker.php). A kind
 * names what is chosen (files of some types, pictures, pages), who may choose
 * it and what a pick stores; the browser names a kind and never a condition.
 * The requests are list (one folder's items, or without a folder every
 * item: picker_all.php), search (a folded name match
 * across the folders the user may use), tree (the folder tree's branches) and
 * resolve (the stored values a field already holds, with their state).
 *
 * The pure helpers build conditions, validate requests, match names and page
 * the answers without the database; the pg_picker_*_answer() functions read
 * it. file_picker_search.php answers through the same helpers.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/picker_all.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/picker_products.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_campaign_got.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/turning_object.php');

/**
 * The kinds a picker may ask for, by name.
 *
 *   source    'files' or 'pages': the table the items come from
 *   types     files: files.type values listed; pages: page.page_type values;
 *             empty lists every type
 *   public    files: only files every visitor may open
 *             (pg_public_image_files_where()), as what is chosen is shown to
 *             everyone
 *   design    files: design files listed too
 *   archived  pages: pages in an archived folder listed too, marked and not
 *             choosable (pg_picker_page_mark())
 *   forms     pages: only form pages (pg_form_page_sql(): custom form pages
 *             and visual designer pages holding a form)
 *   access    'edit' (a role 3 user's folders they may edit) or 'view' (also
 *             the folders they may view as a visitor, check_view_access())
 *   value     what a pick stores: 'name' (files.name) or 'id'
 *   role      the highest role that may ask (0 Administrator ... 3 User); a
 *             role 3 user only with edit rights, within the folders they may
 *             edit
 *   tree      the dialog shows the folder tree
 *   pictures  items are drawn as pictures
 *   upload    the dialog may upload into the open folder
 *   channel   files: a copy goes into a Workspace channel; the kind is
 *             open to the Workspace's members only, the Workspace folder and
 *             archived folders are closed (ws_library_closed_tops()), and a
 *             file a channel refuses is listed marked (ws_library_refusal())
 *
 * site_icon and public_image are the Site Settings pictures (Site Icon; App
 * Icon, Default Share Image, Organization Logo, Fediverse avatar), behind the
 * settings gate; file is a file by id (short link destination); image is a
 * picture by name (content and product pictures); page is a page by id.
 * channel_file is the Workspace writing box's "From the file manager";
 * canvas_picture (SVG too), canvas_photo, canvas_video and canvas_sound are
 * the Design Canvas's From the site lists, by id, in the types the editor
 * draws or plays; office_picture is a Word document's Picture in the file
 * window, by id. product is a product of the catalog by id, searched by
 * name, with no tree (picker_products.php; its commerce field asks a role 3
 * user for the commerce right instead of folder rights). erp_account is an
 * active ERP account by id, searched by name, tax number, e-mail and number;
 * its erp field asks for the ERP right (pg_picker_kind_open()).
 * email_campaign_got is a campaign that reached somebody, by id, searched by
 * subject (email_campaign_got.php).
 *
 * @return array name => definition
 */
function pg_picker_kinds()
{
    static $kinds = null;

    if ($kinds !== null) {
        return $kinds;
    }

    $file = array('source' => 'files', 'types' => array(), 'public' => false, 'design' => true, 'archived' => true, 'value' => 'id', 'role' => 3, 'tree' => true, 'pictures' => false, 'upload' => true);

    pg_picture_load();

    $kinds = array(
        'file' => $file,
        'image' => array_merge($file, array('types' => pg_picker_image_types(), 'value' => 'name', 'pictures' => true)),
        'public_image' => array_merge($file, array('types' => pg_public_image_file_types(), 'public' => true, 'value' => 'name', 'role' => 2, 'pictures' => true)),
        'site_icon' => array_merge($file, array('types' => array('png', 'svg'), 'public' => true, 'value' => 'name', 'role' => 2, 'pictures' => true)),
        'channel_file' => array_merge($file, array('upload' => false, 'channel' => true)),
        'canvas_picture' => array_merge($file, array('types' => array('jpg', 'jpeg', 'png', 'gif', 'webp', 'svg'), 'pictures' => true)),
        'canvas_photo' => array_merge($file, array('types' => array('jpg', 'jpeg', 'png', 'gif', 'webp'), 'pictures' => true)),
        // The views of a "Turning object", known by the end of their name.
        'turning_object' => array_merge($file, array('types' => pg_turning_object_types(), 'value' => 'name', 'pictures' => true, 'turning' => true)),
        // A picture put into a Word document from the file window: the
        // types the document writer takes (office_docx_picture.php).
        'office_picture' => array_merge($file, array('types' => array('png', 'jpg', 'jpeg', 'gif'), 'pictures' => true)),
        // The designer's "From a document" start (designer_document.php).
        'document' => array_merge($file, array('types' => array('docx', 'md', 'txt'), 'role' => 2)),
        'canvas_video' => array_merge($file, array('types' => pg_image_editor_clip_types())),
        'canvas_sound' => array_merge($file, array('types' => pg_image_editor_sound_types())),
        'page' => array('source' => 'pages', 'types' => array(), 'public' => false, 'design' => false, 'archived' => true, 'forms' => false, 'access' => 'edit', 'value' => 'id', 'role' => 3, 'tree' => true, 'pictures' => false, 'upload' => false),
    );

    // An e-mail campaign's body page: any page the sender may view.
    $kinds['page_view'] = array_merge($kinds['page'], array('access' => 'view'));
    // A form a campaign follows: custom form pages and designer form pages.
    $kinds['page_form'] = array_merge($kinds['page'], array('forms' => true));

    foreach (pg_picker_page_type_kinds() as $name => $types) {
        $kinds[$name] = array_merge($kinds['page'], array('types' => $types, 'widget' => pg_picker_page_widget_kinds()[$name] ?? ''));
    }

    $kinds['product'] = pg_picker_product_kind();
    $kinds['erp_account'] = pg_picker_erp_account_kind();
    $kinds['email_campaign_got'] = pg_email_campaign_got_kind();

    return $kinds;
}

/**
 * The page kinds kept to some page types, for the settings that take only
 * those (a catalog's detail page, an order's receipt page). Pure.
 *
 * @return array name => page.page_type values
 */
function pg_picker_page_type_kinds()
{
    return array(
        'page_catalog' => array('catalog'),
        'page_custom_form' => array('custom form'),
        'page_catalog_detail' => array('catalog detail'),
        'page_order_receipt' => array('order receipt'),
        'page_shipping_step' => array('shipping address and arrival', 'express order'),
        'page_billing_step' => array('billing information', 'express order'),
        'page_shipping_method' => array('shipping method'),
        'page_preview_step' => array('order preview', 'express order'),
        'page_form_item_view' => array('form item view'),
        'page_calendar_event_view' => array('calendar event view'),
        'page_affiliate_confirmation' => array('affiliate sign up confirmation'),
    );
}

/**
 * The page type kinds a page made in the visual designer joins by the system
 * widget it carries: such a page keeps the type standard, and its widget does
 * the work of the type. Pure.
 *
 * @return array kind name => the widget's regionType
 */
function pg_picker_page_widget_kinds()
{
    return array(
        'page_catalog' => 'catalog_listing',
        'page_catalog_detail' => 'catalog_item_view',
    );
}

/**
 * The designed pages a kind lists beside its page types: those carrying its
 * widget, found by the reader the product links use
 * (pg_sw_auto_catalog_detail_page()), so binned pages are left out. The
 * reader goes through the page trees once per request.
 *
 * @param array $kind one of pg_picker_kinds()
 * @return int[]
 */
function pg_picker_widget_page_ids($kind)
{
    $widget = (string) ($kind['widget'] ?? '');

    return ($widget === '') ? array() : pg_picker_ids(array_column(pg_sw_widget_pages($widget), 'page_id'));
}

/**
 * The page type a page does the work of: 'catalog' for a designed page with
 * the Catalog widget, 'catalog detail' for one with the Catalog Detail widget,
 * else its own type. A page with both is a catalog.
 *
 * @param mixed $page_id
 * @param mixed $page_type page.page_type, '' when unknown
 * @return string
 */
function pg_picker_page_works_as($page_id, $page_type)
{
    $page_id = is_scalar($page_id) ? (int) $page_id : 0;
    $kinds = pg_picker_kinds();

    foreach (array_keys(pg_picker_page_widget_kinds()) as $name) {
        if (in_array((string) $page_type, $kinds[$name]['types'], true)) {
            return (string) $page_type;
        }
    }

    foreach (array_keys(pg_picker_page_widget_kinds()) as $name) {
        if (($page_id > 0) && in_array($page_id, pg_picker_widget_page_ids($kinds[$name]), true)) {
            return $kinds[$name]['types'][0];
        }
    }

    return (string) $page_type;
}

/**
 * Whether a page kind has a page the user can choose: one it lists, not in an
 * archived folder.
 *
 * @param string $kind_name
 * @param array  $user validate_user()
 * @return bool
 */
function pg_picker_has_page($kind_name, $user)
{
    $kind = pg_picker_kinds()[$kind_name];

    return (bool) db_value(
        "SELECT page.page_id
        FROM page
        LEFT JOIN folder ON page.page_folder = folder.folder_id
        WHERE " . pg_picker_where_for($kind, $user) . " AND (folder.folder_archived = '0')
        LIMIT 1");
}

/**
 * The page kind that lists the given page types: 'page' for every type,
 * '' when no kind lists exactly those. Pure.
 *
 * @param string|string[] $types one page type, a list, or '' for every page
 * @return string
 */
function pg_picker_page_kind_for($types)
{
    $wanted = array_values(array_unique(array_map('strval', array_filter((array) $types, 'strlen'))));

    if (!$wanted) {
        return 'page';
    }

    sort($wanted);

    foreach (pg_picker_page_type_kinds() as $name => $listed) {
        sort($listed);

        if ($listed === $wanted) {
            return $name;
        }
    }

    return '';
}

/** The picture types the image kind lists: the editor's image browser's. */
function pg_picker_image_types()
{
    return array('gif', 'jpg', 'jpeg', 'png', 'tif', 'tiff', 'svg', 'webp', 'avif');
}

/** The requests the endpoint answers; upload is the one sent by POST. */
function pg_picker_requests()
{
    return array('list', 'search', 'tree', 'resolve', 'upload', 'short_links');
}

/**
 * The paging bounds: the page size when none is asked, the largest one, the
 * highest page number, the most values one resolve and branches one tree
 * request take.
 *
 * @return array default, max, max_page, max_values, max_nodes
 */
function pg_picker_bounds()
{
    return array('default' => 50, 'max' => 100, 'max_page' => 1000, 'max_values' => 50, 'max_nodes' => 25);
}

/** The most rows one search reads before the folded match filters them. */
function pg_picker_scan_limit()
{
    return 400;
}

/**
 * Whether a user may ask for a kind. Pure.
 *
 * @param mixed      $kind        the requested kind name
 * @param mixed      $role        user.user_role
 * @param bool       $edit_rights a role 3 user may edit at least one folder (no_acl_check())
 * @param array|null $kinds       the kinds to look in; pg_picker_kinds() when null
 * @return string 'ok', 'unknown' (no such kind) or 'denied'
 */
function pg_picker_access_verdict($kind, $role, $edit_rights, $kinds = null)
{
    if ($kinds === null) {
        $kinds = pg_picker_kinds();
    }

    if (!is_string($kind) || !isset($kinds[$kind])) {
        return 'unknown';
    }

    $role = (int) $role;

    if ($role > (int) $kinds[$kind]['role']) {
        return 'denied';
    }

    // A User without edit rights has no panel screen to pick from. An ERP
    // kind has no folders: pg_picker_kind_open() asks for its right.
    if (($role >= 3) && !$edit_rights && empty($kinds[$kind]['erp'])) {
        return 'denied';
    }

    return 'ok';
}

/**
 * Whether the Workspace is there for a channel kind: switched on, its module
 * loaded, and with $user, that person one of its members.
 *
 * @param array|null $user validate_user(); null asks only for the module
 * @return bool
 */
function pg_picker_channel_ready($user = null)
{
    if (!defined('WORKSPACE_ENABLED') || !WORKSPACE_ENABLED) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

    return ws_enabled() && (($user === null) || !empty(ws_rights($user)['member']));
}

/**
 * Whether a kind is open to a user beyond its role: a channel kind only to
 * the Workspace's members, an ERP kind only with the ERP right while the
 * module is on.
 *
 * @param string $kind_name a kind of pg_picker_kinds()
 * @param array  $user      validate_user()
 * @return bool
 */
function pg_picker_kind_open($kind_name, $user)
{
    $kinds = pg_picker_kinds();

    if (!empty($kinds[$kind_name]['erp']) && !pg_picker_erp_rights($user, defined('ERP_ENABLED') && ERP_ENABLED)) {
        return false;
    }

    return empty($kinds[$kind_name]['channel']) || pg_picker_channel_ready($user);
}

/**
 * The folders a kind never lists from: the Recycle Bin and its sub-folders,
 * and for a channel kind also the Workspace folder, archived folders and
 * everything under them, as the Workspace picker always left them out.
 *
 * @param array $kind one of pg_picker_kinds()
 * @return int[]
 */
function pg_picker_closed_folder_ids($kind)
{
    $closed = pg_recycle_bin_folder_ids();

    if (!empty($kind['channel']) && pg_picker_channel_ready()) {
        $closed = array_merge($closed, array_keys(ws_library_branch(ws_library_parents(), ws_library_closed_tops())));
    }

    return pg_picker_ids($closed);
}

/**
 * A whole number of 0 or more read from a request value, or null. Pure.
 *
 * @param mixed $value
 * @return int|null
 */
function pg_picker_whole($value)
{
    if (is_int($value)) {
        return ($value >= 0) ? $value : null;
    }

    if (is_string($value) && ($value !== '') && (strlen($value) <= 10) && ctype_digit($value)) {
        return (int) $value;
    }

    return null;
}

/**
 * The request read from the query string, checked. The kind and the request
 * must be named exactly; every other value falls back to its default when it
 * is missing or not of its shape, and the page size is held within its
 * bounds. Pure.
 *
 * @param array $input $_GET
 * A list without a folder is the list of everything (all): sorted by
 * sort and order (pg_picker_all_sort()) and paged by cursor, whose keys are
 * in after (null on the first page); a cursor this sort did not make is a
 * request error.
 *
 * @param array $input $_GET
 * @return array error ('' or 'kind', 'request'), kind, request, q, folder,
 *               page, per_page, values (resolve), node_ids (tree), all,
 *               sort, order, after
 */
function pg_picker_request($input)
{
    $input = is_array($input) ? $input : array();
    $bounds = pg_picker_bounds();
    $kinds = pg_picker_kinds();

    $request = array(
        'error' => '',
        'kind' => (isset($input['kind']) && is_string($input['kind'])) ? $input['kind'] : '',
        'request' => (isset($input['request']) && is_string($input['request'])) ? $input['request'] : '',
        'q' => (isset($input['q']) && is_string($input['q'])) ? mb_substr(trim($input['q']), 0, 100, 'UTF-8') : '',
        'folder' => 0,
        'page' => 1,
        'per_page' => $bounds['default'],
        'values' => array(),
        'node_ids' => array(),
        'all' => false,
        'sort' => 'modified',
        'order' => 'desc',
        'after' => null,
    );

    if (!isset($kinds[$request['kind']])) {
        $request['error'] = 'kind';
        return $request;
    }

    if (!in_array($request['request'], pg_picker_requests(), true)) {
        $request['error'] = 'request';
        return $request;
    }

    $folder = isset($input['folder']) ? pg_picker_whole($input['folder']) : null;
    $request['folder'] = ($folder !== null) ? $folder : 0;

    $page = isset($input['page']) ? pg_picker_whole($input['page']) : null;
    $request['page'] = (($page !== null) && ($page >= 1)) ? min($page, $bounds['max_page']) : 1;

    $per_page = isset($input['per_page']) ? pg_picker_whole($input['per_page']) : null;
    $request['per_page'] = (($per_page !== null) && ($per_page >= 1)) ? min($per_page, $bounds['max']) : $bounds['default'];

    $raw = isset($input['values']) ? $input['values'] : (isset($input['value']) ? array($input['value']) : array());
    $request['values'] = pg_picker_values($raw, $kinds[$request['kind']]['value']);

    $nodes = array();

    foreach ((isset($input['node_ids']) ? (array) $input['node_ids'] : array(0)) as $node) {
        $node = pg_picker_whole($node);

        if (($node !== null) && !in_array($node, $nodes, true)) {
            $nodes[] = $node;
        }

        if (count($nodes) >= $bounds['max_nodes']) {
            break;
        }
    }

    $request['node_ids'] = $nodes;

    // A list that names no folder is the list of everything; a folder of 0
    // stays the top, which holds no items.
    $request['all'] = ($request['request'] === 'list') && (!isset($input['folder']) || ($input['folder'] === ''));

    $source = $kinds[$request['kind']]['source'];
    $sort = pg_picker_all_sort($source, $input['sort'] ?? null, $input['order'] ?? null);
    $request['sort'] = $sort['sort'];
    $request['order'] = $sort['order'];

    if ($request['all'] && isset($input['cursor']) && ($input['cursor'] !== '')) {
        $request['after'] = pg_picker_cursor_decode($input['cursor'], $sort['sort'], $sort['order'], pg_picker_all_columns($source, $sort['sort']));

        if ($request['after'] === null) {
            $request['error'] = 'request';
        }
    }

    return $request;
}

/**
 * The stored values a resolve asks about: whole ids of 1 or more for an id
 * kind, names of at most 255 characters for a name kind; each once, at most
 * max_values. Pure.
 *
 * @param mixed  $raw
 * @param string $value 'id' or 'name'
 * @return array
 */
function pg_picker_values($raw, $value)
{
    $bounds = pg_picker_bounds();
    $values = array();

    foreach ((is_array($raw) ? $raw : array($raw)) as $item) {
        if ($value === 'id') {
            $item = pg_picker_whole($item);

            if (($item === null) || ($item < 1)) {
                continue;
            }
        } else {
            if (!is_string($item) || (trim($item) === '') || (mb_strlen($item, 'UTF-8') > 255)) {
                continue;
            }
        }

        if (!in_array($item, $values, true)) {
            $values[] = $item;
        }

        if (count($values) >= $bounds['max_values']) {
            break;
        }
    }

    return $values;
}

/**
 * The key a stored value is matched to its row with: an id as a whole
 * number, a name in lower case, since files.name is compared without case
 * (a hand-typed "Logo.PNG" reads the row "logo.png"). Pure.
 *
 * @param mixed  $value
 * @param string $kind_value 'id' or 'name'
 * @return int|string
 */
function pg_picker_value_key($value, $kind_value)
{
    return ($kind_value === 'id') ? (int) $value : strtolower((string) $value);
}

/**
 * Whether a user may use a folder in a picker: never the Recycle Bin or a
 * folder inside it, and for a role 3 user only a folder they may edit. Pure.
 *
 * @param mixed      $folder_id
 * @param int[]      $bin_ids the Recycle Bin and its sub-folders
 * @param int[]|null $granted the folders a role 3 user may edit; null for all
 * @return bool
 */
function pg_picker_folder_allowed($folder_id, $bin_ids, $granted)
{
    $folder_id = (int) $folder_id;

    if (($folder_id < 1) || in_array($folder_id, array_map('intval', (array) $bin_ids), true)) {
        return false;
    }

    return ($granted === null) || in_array($folder_id, array_map('intval', (array) $granted), true);
}

/**
 * Distinct whole ids. Pure.
 *
 * @param mixed $ids
 * @return int[]
 */
function pg_picker_ids($ids)
{
    return array_values(array_unique(array_map('intval', (array) $ids)));
}

/**
 * The plain types of a kind (extensions or page types); anything that is not
 * a plain word is dropped, though the types come from the registry. Pure.
 *
 * @param array $kind
 * @return string[]
 */
function pg_picker_kind_types($kind)
{
    $types = array();

    foreach ((array) ($kind['types'] ?? array()) as $type) {
        $type = strtolower((string) $type);

        if (preg_match('/^[a-z0-9 _]{1,40}$/', $type) && !in_array($type, $types, true)) {
            $types[] = $type;
        }
    }

    return $types;
}

/**
 * The `files` condition of a file kind. Pure.
 *
 * @param array      $kind         one of pg_picker_kinds()
 * @param string     $public_where pg_public_image_files_where() for a public kind
 * @param int[]      $bin_ids      the Recycle Bin and its sub-folders
 * @param int[]|null $folders      the folders a role 3 user may edit; null for all
 * @param int|null   $folder       one folder to list; null for every folder
 * @return string
 */
function pg_picker_files_where($kind, $public_where, $bin_ids, $folders, $folder = null)
{
    // Files without a folder belong to other modules: an ERP document's
    // kept PDF (erp/archive.php) is in no File Manager folder, and
    // get_file.php serves it only with the ERP right.
    $where = array("(name != '')", '(attachment = 0)', '(folder > 0)');

    if (empty($kind['design'])) {
        $where[] = '(design = 0)';
    }

    $types = array();

    foreach (pg_picker_kind_types($kind) as $type) {
        if (preg_match('/^[a-z0-9]{1,10}$/', $type)) {
            $types[] = $type;
        }
    }

    if ($types) {
        // files.type is varchar(4): a .webmanifest is stored as "webm", so
        // the name's own extension must be one of the types as well.
        $where[] = "(type IN ('" . implode("', '", $types) . "'))";
        $where[] = '(' . implode(' OR ', array_map(function ($type) { return "(LOWER(name) LIKE '%." . $type . "')"; }, $types)) . ')';
    }

    if (!empty($kind['turning'])) {
        $where[] = pg_turning_object_where();
    }

    // A public kind without its condition lists nothing.
    if (!empty($kind['public'])) {
        $where[] = (trim((string) $public_where) !== '') ? '(' . $public_where . ')' : '(folder IN (-1))';
    }

    $bin = pg_picker_ids($bin_ids);

    if ($bin) {
        $where[] = '(folder NOT IN (' . implode(', ', $bin) . '))';
    }

    if ($folders !== null) {
        $folders = pg_picker_ids($folders);
        $where[] = '(folder IN (' . ($folders ? implode(', ', $folders) : '-1') . '))';
    }

    if ($folder !== null) {
        $where[] = "(folder = '" . (int) $folder . "')";
    }

    return implode(' AND ', $where);
}

/**
 * The `page LEFT JOIN folder` condition of a page kind. Pure.
 *
 * @param array      $kind    one of pg_picker_kinds()
 * @param int[]      $bin_ids the Recycle Bin and its sub-folders
 * @param int[]|null $folders the folders a role 3 user may edit; null for all
 * @param int|null   $folder  one folder to list; null for every folder
 * @param string     $forms   pg_form_page_sql() for a forms kind
 * @param int[]      $widget_pages pg_picker_widget_page_ids(), listed beside the kind's types
 * @param string     $rights  pg_page_judged_folder_sql() of $folders, in the place of the
 *                            folder the page sits in; '' for that folder
 * @return string
 */
function pg_picker_pages_where($kind, $bin_ids, $folders, $folder = null, $forms = '', $widget_pages = array(), $rights = '')
{
    $where = array("(page.page_name != '')");

    // A forms kind without its condition lists nothing.
    if (!empty($kind['forms'])) {
        $where[] = (trim((string) $forms) !== '') ? '(' . $forms . ')' : '(page.page_id IN (-1))';
    }

    if (empty($kind['archived'])) {
        $where[] = "(folder.folder_archived = '0')";
    }

    $types = pg_picker_kind_types($kind);

    if ($types) {
        $by_type = "page.page_type IN ('" . implode("', '", $types) . "')";
        $designed = pg_picker_ids($widget_pages);
        $where[] = $designed ? '((' . $by_type . ') OR (page.page_id IN (' . implode(', ', $designed) . ')))' : '(' . $by_type . ')';
    }

    $bin = pg_picker_ids($bin_ids);

    if ($bin) {
        $where[] = '(page.page_folder NOT IN (' . implode(', ', $bin) . '))';
    }

    if ($folders !== null) {
        $folders = pg_picker_ids($folders);
        $where[] = ($rights !== '') ? $rights : '(page.page_folder IN (' . ($folders ? implode(', ', $folders) : '-1') . '))';
    }

    if ($folder !== null) {
        $where[] = "(page.page_folder = '" . (int) $folder . "')";
    }

    return implode(' AND ', $where);
}

/**
 * A name or a typed text folded for matching: lowercase, every i-letter a
 * plain i, accents dropped. Pure.
 *
 * @param mixed $text
 * @return string
 */
function pg_picker_fold($text)
{
    return fold_keyword_for_matching(trim((string) $text));
}

/**
 * The LIKE term (escaped for LIKE, not yet for SQL) the rows are read with:
 * the folded text, each i a one-letter wildcard. The column's collation
 * ignores case and accents but keeps i and ı apart, so "isik" would miss
 * "ışık"; the wildcard reads both and pg_picker_matches() keeps only the real
 * matches. Pure.
 *
 * @param mixed $query
 * @return string
 */
function pg_picker_like_term($query)
{
    return implode('_', array_map('escape_like', explode('i', pg_picker_fold($query))));
}

/**
 * The rows whose folded name holds the folded text, those starting with it
 * first, each group in the order read. Pure.
 *
 * @param array  $rows
 * @param mixed  $query    the typed text
 * @param string $name_key the column holding the name
 * @return array the matching rows
 */
function pg_picker_matches($rows, $query, $name_key = 'name')
{
    $needle = pg_picker_fold($query);

    if ($needle === '') {
        return array();
    }

    $first = array();
    $rest = array();

    foreach ((array) $rows as $row) {
        $name = (string) ($row[$name_key] ?? '');

        if ($name === '') {
            continue;
        }

        $at = mb_strpos(pg_picker_fold($name), $needle, 0, 'UTF-8');

        if ($at === 0) {
            $first[] = $row;
        } elseif ($at !== false) {
            $rest[] = $row;
        }
    }

    return array_merge($first, $rest);
}

/**
 * One page of a list read with one row more than the page holds. Pure.
 *
 * @param array $items    the rows from the page's offset on
 * @param int   $per_page
 * @return array items (at most $per_page), more (a next page exists)
 */
function pg_picker_page_slice($items, $per_page)
{
    $items = array_values((array) $items);
    $per_page = max(1, (int) $per_page);

    return array('items' => array_slice($items, 0, $per_page), 'more' => (count($items) > $per_page));
}

/**
 * The first row of a page. Pure.
 *
 * @param int $page     1 or more
 * @param int $per_page
 * @return int
 */
function pg_picker_offset($page, $per_page)
{
    return (max(1, (int) $page) - 1) * max(1, (int) $per_page);
}

/**
 * One item as the endpoint answers it. Pure.
 *
 * @param array $kind one of pg_picker_kinds()
 * @param array $row  files: id, name, type, folder; pages: page_id,
 *                    page_name, page_type, page_folder, page_timestamp,
 *                    folder_archived, binned (pg_picker_binned_page_row())
 * @return array id, value (what a pick stores), text, type, folder; a page
 *               also modified and mark (pg_picker_page_mark())
 */
function pg_picker_item($kind, $row)
{
    if ($kind['source'] === 'pages') {
        return array(
            'id' => (int) ($row['page_id'] ?? 0),
            'value' => (int) ($row['page_id'] ?? 0),
            'text' => (string) ($row['page_name'] ?? ''),
            'type' => (string) ($row['page_type'] ?? ''),
            'folder' => (int) ($row['page_folder'] ?? 0),
            'modified' => (int) ($row['page_timestamp'] ?? 0),
            'mark' => pg_picker_page_mark((string) ($row['folder_archived'] ?? '0') !== '0', !empty($row['binned'])),
        );
    }

    return array(
        'id' => (int) ($row['id'] ?? 0),
        'value' => ($kind['value'] === 'id') ? (int) ($row['id'] ?? 0) : (string) ($row['name'] ?? ''),
        'text' => (string) ($row['name'] ?? ''),
        'type' => (string) ($row['type'] ?? ''),
        'folder' => (int) ($row['folder'] ?? 0),
        'size' => (int) ($row['size'] ?? 0),
        'width' => (int) ($row['image_width'] ?? 0),
        'height' => (int) ($row['image_height'] ?? 0),
        'optimized' => !empty($row['optimized']),
        'modified' => (int) ($row['timestamp'] ?? 0),
    );
}

/**
 * The mark a page carries in the dialog, which keeps a marked page from being
 * chosen: a page in an archived folder is offline, a binned one is on its way
 * out. The Recycle Bin is itself an archived folder, so the bin wins. Pure.
 *
 * @param bool $archived its folder is archived
 * @param bool $binned   it is in the Recycle Bin
 * @return string '', 'archived' or 'binned'
 */
function pg_picker_page_mark($archived, $binned)
{
    if ($binned) {
        return 'binned';
    }

    return $archived ? 'archived' : '';
}

/**
 * A binned page's row as the dialog lists it: under the name it had before
 * the bin parked it, in the folder it came from (recycle_bin
 * .original_parent_id), flagged binned. Pure.
 *
 * @param array $row page_id, page_name, ..., original_parent_id
 * @return array the row with page_name, page_folder and binned set
 */
function pg_picker_binned_page_row($row)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/explorer/recycle_names.php');

    $original = pg_recycle_parked_original((string) ($row['page_name'] ?? ''), (int) ($row['page_id'] ?? 0));

    if ($original !== '') {
        $row['page_name'] = $original;
    }

    $row['page_folder'] = (int) ($row['original_parent_id'] ?? 0);
    $row['binned'] = true;

    return $row;
}

/**
 * The groups the dialog's type chips offer, in the order they are drawn,
 * with their labels. Every page type falls in one
 * (pg_picker_page_type_group()).
 *
 * @return array key => label
 */
function pg_picker_page_groups()
{
    return array(
        'standard' => lang('Standard'),
        'form' => lang('Forms'),
        'catalog' => lang('Catalog'),
        'calendar' => lang('Calendars'),
        'checkout' => lang('Cart and checkout'),
        'search' => lang('Search Results'),
        'account' => lang('Sign-in and account'),
        'other' => lang('Other'),
    );
}

/**
 * The type chip group of a page type (get_page_type_names()); a type no
 * group names is Other. Pure.
 *
 * @param string $type page.page_type
 * @return string a key of pg_picker_page_groups()
 */
function pg_picker_page_type_group($type)
{
    static $groups = array(
        'standard' => array('standard'),
        'form' => array('custom form', 'custom form confirmation', 'form list view', 'form item view', 'form view directory'),
        'catalog' => array('catalog', 'catalog detail'),
        'calendar' => array('calendar view', 'calendar event view'),
        'checkout' => array('express order', 'order form', 'shopping cart', 'shipping address and arrival', 'shipping method', 'billing information', 'order preview', 'order receipt'),
        'search' => array('search results'),
        'account' => array(
            'login', 'logout', 'change password', 'set password', 'forgot password', 'my account', 'my account profile',
            'email preferences', 'view order', 'update address book', 'membership confirmation', 'membership entrance',
            'registration confirmation', 'registration entrance', 'affiliate sign up form', 'affiliate sign up confirmation',
            'affiliate welcome'),
    );

    foreach ($groups as $group => $types) {
        if (in_array((string) $type, $types, true)) {
            return $group;
        }
    }

    return 'other';
}

/**
 * Whether an item's folder asks a visitor who they are before it opens the
 * item: any access but public. An item in the Recycle Bin opens for nobody.
 * Pure.
 *
 * @param array  $item   pg_picker_item()
 * @param string $access the folder's access type
 * @return bool
 */
function pg_picker_item_asks($item, $access)
{
    return (($item['mark'] ?? '') !== 'binned') && !in_array((string) $access, array('', 'public'), true);
}

/**
 * What the dialog draws beside a page item: its address (none for a binned
 * page, which no visitor reaches), its type's name and chip group, and with
 * $paths the folders down to it.
 *
 * @param array      $items   pg_picker_item() of a page kind
 * @param bool       $paths
 * @param int[]|null $granted a role 3 user's folders (pg_picker_visible_path()); null for all
 * @return array
 */
function pg_picker_page_details($items, $paths = false, $granted = null)
{
    if ($paths) {
        require_once(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');
    }

    $map = $paths ? pg_explorer_folder_map() : array();

    foreach ($items as $index => $item) {
        $label = get_page_type_name($item['type']);
        $item['address'] = ($item['mark'] === 'binned') ? '' : PATH . $item['text'];
        $item['type_label'] = ($label !== null) ? $label : $item['type'];
        $item['type_group'] = pg_picker_page_type_group($item['type']);
        $item['asks'] = pg_picker_item_asks($item, (string) get_access_control_type((int) $item['folder']));

        if ($paths) {
            $item['path'] = pg_picker_visible_path(pg_picker_folder_path($item['folder'], $map), $granted);
        }

        $items[$index] = $item;
    }

    return $items;
}

/**
 * The binned pages that came from the folders a user may use, as
 * pg_picker_binned_page_row() tells them: those from one folder, or those
 * whose name holds a typed text (at most pg_picker_scan_limit()), of the
 * page types a kind lists.
 *
 * @param array    $user   validate_user()
 * @param int|null $folder the folder they came from
 * @param string   $query  the typed text; '' for no name match
 * @param string[] $types  pg_picker_kind_types(); empty for every type
 * @param array    $kind   the kind asking (its access and forms rule)
 * @return array rows
 */
function pg_picker_binned_page_rows($user, $folder = null, $query = '', $types = array(), $kind = null)
{
    $bin = pg_picker_ids(pg_recycle_bin_folder_ids());

    if (!$bin) {
        return array();
    }

    $where = "(recycle_bin.item_type = 'page') AND (page.page_folder IN (" . implode(', ', $bin) . "))";

    if ($folder !== null) {
        $where .= " AND (recycle_bin.original_parent_id = '" . (int) $folder . "')";
    }

    if ($query !== '') {
        $where .= " AND (LOWER(page.page_name) LIKE '%" . e(pg_picker_like_term($query)) . "%')";
    }

    if ($types) {
        $where .= " AND (page.page_type IN ('" . implode("', '", array_map('e', $types)) . "'))";
    }

    if (!empty($kind['forms'])) {
        $where .= ' AND (' . pg_form_page_sql('page') . ')';
    }

    $rows = db_items(
        "SELECT page.page_id, page.page_name, page.page_type, page.page_folder, page.page_timestamp, folder.folder_archived, recycle_bin.original_parent_id
        FROM recycle_bin
        INNER JOIN page ON page.page_id = recycle_bin.item_id
        LEFT JOIN folder ON page.page_folder = folder.folder_id
        WHERE " . $where . "
        ORDER BY page.page_name
        LIMIT " . pg_picker_scan_limit());

    $granted = pg_picker_granted_folders($user, $kind);
    $out = array();

    foreach ((is_array($rows) ? $rows : array()) as $row) {
        $row = pg_picker_binned_page_row($row);

        if (pg_picker_folder_allowed($row['page_folder'], $bin, $granted)) {
            $out[] = $row;
        }
    }

    return ($query !== '') ? pg_picker_matches($out, $query, 'page_name') : $out;
}

/**
 * The folders from the top down to a folder, as the dialog's breadcrumb and
 * a search result's folder line show them. Pure.
 *
 * @param int   $folder_id
 * @param array $map folder_id => row with folder_name and folder_parent
 *                   (pg_explorer_folder_map())
 * @return array [{id, name}], empty for a folder the map does not hold
 */
function pg_picker_folder_path($folder_id, $map)
{
    $path = array();
    $seen = array();
    $id = (int) $folder_id;

    // A parent loop in damaged data must not hang the request.
    while (($id > 0) && isset($map[$id]) && !isset($seen[$id])) {
        $seen[$id] = true;
        array_unshift($path, array('id' => $id, 'name' => (string) $map[$id]['folder_name']));
        $id = (int) $map[$id]['folder_parent'];
    }

    return $path;
}

/**
 * A folder line kept to the folders a role 3 user may use: those above
 * their own stay unnamed, as their tree and the list's breadcrumb leave
 * them out. Pure.
 *
 * @param array      $path    pg_picker_folder_path()
 * @param int[]|null $granted pg_picker_granted_folders(); null for every folder
 * @return array
 */
function pg_picker_visible_path($path, $granted)
{
    if ($granted === null) {
        return $path;
    }

    $granted = pg_picker_ids($granted);

    return array_values(array_filter((array) $path, function ($crumb) use ($granted) {
        return in_array((int) $crumb['id'], $granted, true);
    }));
}

/**
 * The folder a role 3 user's right to a stored value is checked in: the
 * folder a binned item came from (recycle_bin.original_parent_id), as the
 * search lists binned pages, since the Recycle Bin is no folder of theirs;
 * otherwise its own. Pure.
 *
 * @param int      $folder          the folder the item is in
 * @param bool     $binned          it is in the Recycle Bin
 * @param mixed    $original_parent recycle_bin.original_parent_id, null without a record
 * @return int
 */
function pg_picker_value_folder($folder, $binned, $original_parent)
{
    if ($binned && ((int) $original_parent > 0)) {
        return (int) $original_parent;
    }

    return (int) $folder;
}

/**
 * Whether a stored value's folder is the user's to see in a kind: for a role
 * 3 user one of their folders, checked where pg_picker_value_folder() says,
 * and never a folder the kind closes beyond the Recycle Bin (a channel
 * kind's Workspace and archived folders), as its lists leave those out. Pure.
 *
 * @param int        $folder          the folder the item is in
 * @param bool       $binned          it is in the Recycle Bin
 * @param mixed      $original_parent recycle_bin.original_parent_id, null without a record
 * @param int[]|null $granted         pg_picker_granted_folders(); null for every folder
 * @param int[]      $closed          the kind's closed folders, the Recycle Bin left out
 * @return bool
 */
function pg_picker_value_visible($folder, $binned, $original_parent, $granted, $closed)
{
    if (in_array((int) $folder, pg_picker_ids($closed), true)) {
        return false;
    }

    return ($granted === null) || in_array(pg_picker_value_folder($folder, $binned, $original_parent), pg_picker_ids($granted), true);
}

/**
 * Whether the dialog draws an item's own picture: a picture kind's raster
 * or vector file. Pure.
 *
 * @param array  $kind one of pg_picker_kinds()
 * @param string $name the file name
 * @return bool
 */
function pg_picker_has_picture($kind, $name)
{
    if (empty($kind['pictures'])) {
        return false;
    }

    $extension = strtolower((string) pathinfo((string) $name, PATHINFO_EXTENSION));

    return in_array($extension, array('jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'svg', 'bmp'), true);
}

/**
 * File items with what the dialog shows beside the name: the size as text,
 * the access of the folder (inherited down the tree), the address, the 320
 * px picture (pg_image_panel_thumb_url()) for a picture kind, a video's
 * frame and length in any kind (pg_video_list_details()) and, with $paths,
 * the folders down to the item's own. Page items get
 * pg_picker_page_details().
 *
 * @param array      $kind
 * @param array      $items   pg_picker_item() of the kind
 * @param bool       $paths
 * @param int[]|null $granted a role 3 user's folders (pg_picker_visible_path()); null for all
 * @param array|null $user    validate_user(); a channel kind then marks the chat attachments they may not copy
 * @return array
 */
function pg_picker_file_details($kind, $items, $paths = false, $granted = null, $user = null)
{
    if ($kind['source'] !== 'files') {
        return pg_picker_page_details($items, $paths, $granted);
    }

    require_once(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/video_frame.php');

    $map = $paths ? pg_explorer_folder_map() : array();
    $access = array();

    foreach ($items as $index => $item) {
        $folder = (int) $item['folder'];

        if (!isset($access[$folder])) {
            $access[$folder] = (string) get_access_control_type($folder);
        }

        $url = PATH . $item['text'];
        $item['size_label'] = convert_bytes_to_string($item['size'], 'auto');
        $item['access'] = $access[$folder];
        $item['asks'] = pg_picker_item_asks($item, $access[$folder]);
        $item['url'] = $url;
        $item['thumb'] = pg_picker_has_picture($kind, $item['text'])
            ? pg_image_panel_thumb_url($url . ($item['modified'] ? '?v=' . $item['modified'] : ''))
            : '';

        // An MP4 or WebM in any kind: its frame where the host reads one,
        // with the length once the first frame has read it, drawn as the
        // File Manager's tile draws it (pg_picker.js).
        $video = pg_video_list_details($item['text'], $item['id']);

        if ($video['frame']) {
            $item['thumb'] = pg_image_panel_thumb_url($url . ($item['modified'] ? '?v=' . $item['modified'] : ''), true);
            $item['video'] = true;
            $item['length_label'] = $video['length_label'];
            $item['length_spoken'] = $video['length_spoken'];
        }

        if ($paths) {
            $item['path'] = pg_picker_visible_path(pg_picker_folder_path($folder, $map), $granted);
        }

        // A file a channel would refuse is listed with the reason and cannot
        // be chosen, as the Workspace picker showed it.
        if (!empty($kind['channel']) && function_exists('ws_library_refusal')) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
            $reason = ws_library_refusal($item['text'], $item['size']);

            if ($reason !== '') {
                $item['mark'] = 'refused';
                $item['mark_text'] = $reason;
            }
        }

        $items[$index] = $item;
    }

    // A file this person may not open is listed marked: its channel copy
    // would open for every member, so ws_library_file() refuses it.
    if (!empty($kind['channel']) && is_array($user) && function_exists('pg_files_refused_ids')) {
        $items = pg_files_mark_refused(
            $items,
            pg_files_refused_ids(array_column($items, 'id'), $user),
            lang('You may not open this file.'));
    }

    return $items;
}

/**
 * Each folder's count with the counts of the folders under it added, as the
 * tree shows a branch's total. Pure.
 *
 * @param int[] $direct folder id => items directly in it
 * @param array $map    folder_id => row with folder_parent
 * @return int[] folder id => items in it and under it
 */
function pg_picker_subtree_counts($direct, $map)
{
    $totals = array();

    foreach ($direct as $folder => $count) {
        $seen = array();
        $id = (int) $folder;

        // A parent loop in damaged data must not hang the request.
        while (($id > 0) && !isset($seen[$id])) {
            $seen[$id] = true;
            $totals[$id] = ($totals[$id] ?? 0) + (int) $count;
            $id = isset($map[$id]) ? (int) $map[$id]['folder_parent'] : 0;
        }
    }

    return $totals;
}

/**
 * How many of a kind's items each folder and the folders under it hold, for
 * the tree's counts. Read once per request.
 *
 * @param string $kind_name
 * @param array  $user
 * @return int[] folder id => count
 */
function pg_picker_folder_counts($kind_name, $user)
{
    static $counts = array();

    if (isset($counts[$kind_name])) {
        return $counts[$kind_name];
    }

    require_once(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');
    $counts[$kind_name] = pg_picker_subtree_counts(pg_picker_direct_counts($kind_name, $user), pg_explorer_folder_map());

    return $counts[$kind_name];
}

/**
 * How many of a kind's items the user may use each folder holds directly,
 * read once per request.
 *
 * @param string $kind_name
 * @param array  $user
 * @return int[] folder id => count
 */
function pg_picker_direct_counts($kind_name, $user)
{
    static $counts = array();

    if (isset($counts[$kind_name])) {
        return $counts[$kind_name];
    }

    $kinds = pg_picker_kinds();
    $kind = $kinds[$kind_name];
    $column = ($kind['source'] === 'pages') ? 'page.page_folder' : 'folder';
    $from = ($kind['source'] === 'pages') ? 'page LEFT JOIN folder ON page.page_folder = folder.folder_id' : 'files';

    $rows = db_items("SELECT " . $column . " AS folder_id, COUNT(*) AS items FROM " . $from . " WHERE " . pg_picker_where_for($kind, $user) . " GROUP BY " . $column);
    $direct = array();

    foreach ((is_array($rows) ? $rows : array()) as $row) {
        $direct[(int) $row['folder_id']] = (int) $row['items'];
    }

    $counts[$kind_name] = $direct;

    return $direct;
}

/**
 * The state of a stored value. Pure.
 *
 * @param bool $found   a row carries it
 * @param bool $visible the user may use its folder (role 3 folder rights)
 * @param bool $binned  it is in the Recycle Bin
 * @param bool $offline a public kind's file visitors cannot open, or a page
 *                      kind's page in an archived folder
 * @return string 'ok', 'missing', 'hidden' (its name is not told), 'binned'
 *                or 'offline'
 */
function pg_picker_value_state($found, $visible, $binned, $offline)
{
    if (!$found) {
        return 'missing';
    }

    if (!$visible) {
        return 'hidden';
    }

    if ($binned) {
        return 'binned';
    }

    return $offline ? 'offline' : 'ok';
}

/**
 * The folders a role 3 user may use in a kind, null for a higher role (every
 * folder): those they may edit, and for a view kind also those they may view
 * as a visitor (check_view_access(), which reads the signed-in user).
 *
 * @param array      $user validate_user()
 * @param array|null $kind one of pg_picker_kinds(); null for an edit kind
 * @return int[]|null
 */
function pg_picker_granted_folders($user, $kind = null)
{
    if ((int) $user['role'] < 3) {
        return null;
    }

    $granted = pg_picker_ids(get_folders_that_user_has_access_to($user['id']));

    if (($kind['access'] ?? 'edit') !== 'view') {
        return $granted;
    }

    static $viewable = array();
    $key = (int) $user['id'];

    if (!isset($viewable[$key])) {
        $viewable[$key] = array();

        foreach ((array) db_values("SELECT folder_id FROM folder") as $folder_id) {
            if (check_view_access((int) $folder_id)) {
                $viewable[$key][] = (int) $folder_id;
            }
        }
    }

    return pg_picker_ids(array_merge($granted, $viewable[$key]));
}

/**
 * The folders whose drafts a role 3 user is offered in a page kind (a draft
 * is judged by the folder it is published to): those the kind grants, but in
 * a view kind only where they may view the Drafts folder too; else those they
 * may edit (pg_page_draft_view_access()).
 *
 * @param array      $user    validate_user()
 * @param array      $kind    one of pg_picker_kinds()
 * @param int[]|null $granted pg_picker_granted_folders() of the kind
 * @return int[]|null
 */
function pg_picker_draft_folders($user, $kind, $granted)
{
    if (($granted === null) || (($kind['access'] ?? 'edit') !== 'view') || in_array(pg_page_draft_folder_id(false), $granted, true)) {
        return $granted;
    }

    return pg_picker_granted_folders($user);
}

/**
 * The drafts a view kind keeps from a role 3 user who may view the Drafts
 * folder: those a person has to choose the folder of, unless the user may
 * edit the top folder (pg_page_draft_view_access()).
 *
 * @param array      $user    validate_user()
 * @param array      $kind    one of pg_picker_kinds()
 * @param int[]|null $granted pg_picker_granted_folders() of the kind
 * @return int[] page ids
 */
function pg_picker_drafts_kept_back($user, $kind, $granted)
{
    if (($granted === null) || (($kind['access'] ?? 'edit') !== 'view') || !in_array(pg_page_draft_folder_id(false), $granted, true)) {
        return array();
    }

    $unplaced = array_keys(pg_page_drafts_unplaced());

    return ($unplaced && !in_array(pg_page_top_folder_id(), (array) pg_picker_granted_folders($user), true)) ? $unplaced : array();
}

/**
 * The SELECT of a kind's items under a condition.
 *
 * @param array  $kind
 * @param string $where
 * @return string
 */
function pg_picker_select($kind, $where)
{
    if ($kind['source'] === 'pages') {
        return "SELECT page.page_id, page.page_name, page.page_type, page.page_folder, page.page_timestamp, folder.folder_archived
            FROM page
            LEFT JOIN folder ON page.page_folder = folder.folder_id
            WHERE " . $where;
    }

    return "SELECT id, name, type, folder, size, image_width, image_height, optimized, timestamp FROM files WHERE " . $where;
}

/**
 * A kind's condition for a user, optionally kept to one folder.
 *
 * @param array    $kind
 * @param array    $user
 * @param int|null $folder
 * @return string
 */
function pg_picker_where_for($kind, $user, $folder = null)
{
    if ($kind['source'] === 'pages') {
        $granted = pg_picker_granted_folders($user, $kind);
        $drafts = pg_picker_draft_folders($user, $kind, $granted);
        $rights = ($granted !== null) ? pg_page_judged_folder_sql($drafts) : '';

        if (($drafts !== $granted) && $granted) {
            $rights = '((page.page_folder IN (' . implode(', ', $granted) . ')) OR ' . $rights . ')';
        }

        $unplaced = pg_picker_drafts_kept_back($user, $kind, $granted);

        if ($unplaced) {
            $rights = '(' . $rights . ' AND page.page_id NOT IN (' . implode(', ', $unplaced) . '))';
        }

        return pg_picker_pages_where($kind, pg_picker_closed_folder_ids($kind), $granted, $folder, !empty($kind['forms']) ? pg_form_page_sql('page') : '', pg_picker_widget_page_ids($kind), $rights);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_translation.php');

    // A language's picture of a Design Canvas file is never offered.
    return '(' . pg_picker_files_where(
        $kind,
        !empty($kind['public']) ? pg_public_image_files_where() : '',
        pg_picker_closed_folder_ids($kind),
        pg_picker_granted_folders($user, $kind),
        $folder) . ')' . pg_picture_tr_hidden_sql('id');
}

/**
 * The ORDER BY of a search read: names starting with the LIKE term first,
 * then by name. The read stops at pg_picker_scan_limit() rows, so ordered by
 * name alone a site with more names merely holding the text ("a-logo-1.png"
 * ...) never read "logo.png", which pg_picker_matches() would put first.
 * Pure.
 *
 * @param string $column a fixed column name (name, page.page_name)
 * @param string $term   pg_picker_like_term()
 * @return string
 */
function pg_picker_search_order($column, $term)
{
    return "ORDER BY (LOWER(" . $column . ") LIKE '" . e($term) . "%') DESC, " . $column;
}

/**
 * The rows of a kind whose name matches the typed text, read with the LIKE
 * term (at most pg_picker_scan_limit()) and kept by the folded match.
 *
 * @param string $kind_name
 * @param mixed  $query
 * @param array  $user validate_user()
 * @return array
 */
function pg_picker_search_rows($kind_name, $query, $user)
{
    $kinds = pg_picker_kinds();
    $query = mb_substr(trim((string) $query), 0, 100, 'UTF-8');

    if (!isset($kinds[$kind_name]) || (pg_picker_fold($query) === '')) {
        return array();
    }

    $kind = $kinds[$kind_name];
    $column = ($kind['source'] === 'pages') ? 'page.page_name' : 'name';

    $term = pg_picker_like_term($query);

    $rows = db_items(
        pg_picker_select($kind, pg_picker_where_for($kind, $user))
        . " AND (LOWER(" . $column . ") LIKE '%" . e($term) . "%')
        " . pg_picker_search_order($column, $term) . "
        LIMIT " . pg_picker_scan_limit());

    if ($kind['source'] !== 'pages') {
        return pg_picker_matches(is_array($rows) ? $rows : array(), $query, 'name');
    }

    // Binned pages are found too, under their own names, after the others:
    // marked, so the person sees why the page they look for cannot be chosen.
    return array_merge(pg_picker_matches(is_array($rows) ? $rows : array(), $query, 'page_name'), pg_picker_binned_page_rows($user, null, $query, pg_picker_kind_types($kind), $kind));
}

/**
 * The answer to a search request.
 *
 * @param array $request pg_picker_request()
 * @param array $user
 * @return array items, page, per_page, more
 */
function pg_picker_search_answer($request, $user)
{
    $kinds = pg_picker_kinds();
    $kind = $kinds[$request['kind']];
    $rows = array_slice(pg_picker_search_rows($request['kind'], $request['q'], $user), pg_picker_offset($request['page'], $request['per_page']), $request['per_page'] + 1);
    $slice = pg_picker_page_slice($rows, $request['per_page']);

    return array(
        'items' => pg_picker_file_details($kind, array_map(function ($row) use ($kind) {
            return pg_picker_item($kind, $row);
        }, $slice['items']), true, pg_picker_granted_folders($user, $kind), $user),
        'page' => $request['page'],
        'per_page' => $request['per_page'],
        'more' => $slice['more'],
    );
}

/**
 * The answer to a list request: one folder's items by name. A folder the
 * user may not use lists nothing.
 *
 * @param array $request pg_picker_request()
 * @param array $user
 * @return array folder, items, page, per_page, more; for a page kind's
 *               first page also binned (the pages binned from the folder)
 */
function pg_picker_list_answer($request, $user)
{
    $kinds = pg_picker_kinds();
    $kind = $kinds[$request['kind']];
    $answer = array('folder' => $request['folder'], 'crumbs' => array(), 'items' => array(), 'page' => $request['page'], 'per_page' => $request['per_page'], 'more' => false);

    if (!pg_picker_folder_allowed($request['folder'], pg_picker_closed_folder_ids($kind), pg_picker_granted_folders($user, $kind))) {
        return $answer;
    }

    require_once(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');

    // The folders above a role 3 user's own stay unnamed, as in their tree.
    $granted = pg_picker_granted_folders($user, $kind);

    foreach (pg_picker_folder_path($request['folder'], pg_explorer_folder_map()) as $crumb) {
        if (($granted === null) || in_array($crumb['id'], $granted, true)) {
            $answer['crumbs'][] = $crumb;
        }
    }

    $column = ($kind['source'] === 'pages') ? 'page.page_name' : 'name';

    $rows = db_items(
        pg_picker_select($kind, pg_picker_where_for($kind, $user, $request['folder']))
        . " ORDER BY " . $column . "
        LIMIT " . pg_picker_offset($request['page'], $request['per_page']) . ", " . ($request['per_page'] + 1));

    $slice = pg_picker_page_slice(is_array($rows) ? $rows : array(), $request['per_page']);

    $answer['items'] = pg_picker_file_details($kind, array_map(function ($row) use ($kind) {
        return pg_picker_item($kind, $row);
    }, $slice['items']), false, null, $user);
    $answer['more'] = $slice['more'];

    // The pages binned from this folder come with its first page, apart
    // from the paged items, marked.
    if (($kind['source'] === 'pages') && ($request['page'] === 1)) {
        $answer['binned'] = pg_picker_page_details(array_map(function ($row) use ($kind) {
            return pg_picker_item($kind, $row);
        }, pg_picker_binned_page_rows($user, $request['folder'], '', pg_picker_kind_types($kind), $kind)));
    }

    // Whether the dialog offers Upload in this folder, and if not, why.
    if ($kind['source'] === 'files') {
        $verdict = pg_picker_folder_upload_verdict($kind, $request['folder'], $user);
        $answer['upload'] = array('ok' => ($verdict === ''), 'reason' => pg_picker_upload_reason($verdict));
    }

    return $answer;
}

/**
 * The answer to a tree request: the branches asked for (0 is the top), each
 * the folders under it the user may use, as the File Manager's tree in the
 * menu draws them (pg_explorer_side_folder_row()). A branch the user may not
 * use has no rows; the Recycle Bin is never one.
 *
 * @param array $request pg_picker_request()
 * @param array $user
 * @return array nodes: [{id, rows}]
 */
function pg_picker_tree_answer($request, $user)
{
    // check_folder_access_in_array() reads the user through `global`.
    global $folders_that_user_has_access_to;

    require_once(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');

    $kinds = pg_picker_kinds();
    $granted = pg_picker_granted_folders($user, $kinds[$request['kind']]);
    $folders_that_user_has_access_to = ($granted !== null) ? $granted : array();
    $bin_ids = pg_picker_closed_folder_ids($kinds[$request['kind']]);

    // Which folders hold a folder this person may use.
    $under = array();

    foreach (pg_explorer_folder_map() as $id => $row) {
        if (pg_picker_folder_allowed($id, $bin_ids, $granted)) {
            $under[(int) $row['folder_parent']] = true;
        }
    }

    $nodes = array();

    foreach ($request['node_ids'] as $node) {
        $rows = array();

        if (($node === 0) || pg_picker_folder_allowed($node, $bin_ids, $granted)) {
            foreach ((array) pg_explorer_child_folders($node, $user, $folders_that_user_has_access_to) as $row) {
                $id = (int) $row['folder_id'];

                if (pg_picker_folder_allowed($id, $bin_ids, $granted)) {
                    $counts = pg_picker_folder_counts($request['kind'], $user);
                    $rows[] = pg_explorer_side_folder_row($row, get_access_control_type($id), isset($under[$id])) + array('count' => $counts[$id] ?? 0);
                }
            }
        }

        $nodes[] = array('id' => $node, 'rows' => $rows);
    }

    return array('nodes' => $nodes);
}

/**
 * The answer to a resolve request: each stored value with its name and
 * state (pg_picker_value_state()), in the order asked. A value in a folder a
 * role 3 user may not edit is answered without its name.
 *
 * @param array $request pg_picker_request()
 * @param array $user
 * @return array items: [{value, text, state, id, type, folder}]
 */
function pg_picker_resolve_answer($request, $user)
{
    $kinds = pg_picker_kinds();
    $kind = $kinds[$request['kind']];
    $items = array();

    if (!$request['values']) {
        return array('items' => $items);
    }

    if ($kind['source'] === 'products') {
        return pg_picker_product_resolve_answer($request, $user);
    }

    if ($kind['source'] === 'erp_accounts') {
        return pg_picker_erp_account_resolve_answer($request);
    }

    if ($kind['source'] === 'email_campaigns') {
        return pg_email_campaign_got_answer(array('request' => 'resolve') + $request, $user);
    }

    $bin_ids = pg_recycle_bin_folder_ids();
    $granted = pg_picker_granted_folders($user, $kind);
    // The folders the kind closes beyond the Recycle Bin (a channel kind's
    // Workspace and archived folders), whose files its lists never offer.
    $closed = array_values(array_diff(pg_picker_closed_folder_ids($kind), pg_picker_ids($bin_ids)));
    $found = array();

    if ($kind['source'] === 'pages') {
        $rows = db_items(
            "SELECT page.page_id, page.page_name, page.page_type, page.page_folder, page.page_timestamp, folder.folder_archived, recycle_bin.original_parent_id
            FROM page
            LEFT JOIN folder ON page.page_folder = folder.folder_id
            LEFT JOIN recycle_bin ON (recycle_bin.item_type = 'page') AND (recycle_bin.item_id = page.page_id)
            WHERE page.page_id IN (" . implode(', ', pg_picker_ids($request['values'])) . ")");

        foreach ((is_array($rows) ? $rows : array()) as $row) {
            $found[(int) $row['page_id']] = $row;
        }
    } else {
        $column = ($kind['value'] === 'id') ? 'id' : 'name';
        $list = ($kind['value'] === 'id')
            ? implode(', ', pg_picker_ids($request['values']))
            : "'" . implode("', '", array_map('e', $request['values'])) . "'";

        $rows = db_items(
            "SELECT files.id, files.name, files.type, files.folder, files.size, files.image_width, files.image_height, files.optimized, files.timestamp, recycle_bin.original_parent_id
            FROM files
            LEFT JOIN recycle_bin ON (recycle_bin.item_type = 'file') AND (recycle_bin.item_id = files.id)
            WHERE " . pg_picker_resolve_files_where($column, $list));
        $public = !empty($kind['public']) ? pg_public_folder_ids() : array();

        foreach ((is_array($rows) ? $rows : array()) as $row) {
            $key = pg_picker_value_key(($kind['value'] === 'id') ? $row['id'] : $row['name'], $kind['value']);

            if (!isset($found[$key])) {
                $row['offline'] = !empty($kind['public']) && !in_array((int) $row['folder'], $public, true);
                $found[$key] = $row;
            }
        }
    }

    $judged = (($kind['source'] === 'pages') && ($granted !== null)) ? pg_page_draft_judged_folders() : array();
    $drafts = $judged ? pg_picker_draft_folders($user, $kind, $granted) : $granted;
    $kept_back = $judged ? pg_picker_drafts_kept_back($user, $kind, $granted) : array();

    foreach ($request['values'] as $value) {
        $row = $found[($kind['source'] === 'pages') ? $value : pg_picker_value_key($value, $kind['value'])] ?? null;
        $folder = ($row === null) ? 0 : (int) (($kind['source'] === 'pages') ? $row['page_folder'] : $row['folder']);
        $binned = ($row !== null) && in_array($folder, array_map('intval', $bin_ids), true);
        $draft = ($kind['source'] === 'pages') ? ($judged[(int) $value] ?? null) : null;
        $visible = ($row !== null) && pg_picker_value_visible($draft ?? $folder, $binned, $row['original_parent_id'] ?? null, ($draft !== null) ? $drafts : $granted, $closed) && !in_array((int) $value, $kept_back, true);
        $offline = ($row !== null) && (($kind['source'] === 'pages') ? ((string) ($row['folder_archived'] ?? '0') !== '0') : !empty($row['offline']));
        $state = pg_picker_value_state($row !== null, $visible, $binned, $offline);

        $item = array('value' => $value, 'text' => ($kind['value'] === 'name') ? (string) $value : '', 'state' => $state);

        if (in_array($state, array('ok', 'binned', 'offline'), true)) {
            // A page binned by itself is told in the folder it came from;
            // one inside a binned folder has no record of its own.
            if (($kind['source'] === 'pages') && $binned) {
                $row = isset($row['original_parent_id']) ? pg_picker_binned_page_row($row) : array_merge($row, array('binned' => true));
            }

            $item = array_merge(pg_picker_item($kind, $row), $item);
            $item['text'] = ($kind['source'] === 'pages') ? (string) $row['page_name'] : (string) $row['name'];

            // A binned item is told under the name it had before the bin
            // parked it.
            if ($binned) {
                require_once(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');
                $original = pg_recycle_parked_original($item['text'], $item['id']);
                $item['text'] = ($original !== '') ? $original : $item['text'];
            }
        }

        $items[] = $item;
    }

    // Only found items carry a size and a folder to describe.
    foreach ($items as $index => $item) {
        if (isset($item['id'])) {
            $items[$index] = pg_picker_file_details($kind, array($item), true, $granted, $user)[0];
        }
    }

    return array('items' => $items);
}

/**
 * The `files` condition a resolve reads stored values with: the files the
 * lists offer, so a file in no folder (an ERP document's PDF, which
 * get_file.php serves only with the ERP right) is answered as missing, as
 * pg_picker_files_where() leaves it out. Pure.
 *
 * @param string $column 'id' or 'name'
 * @param string $list   the values, already escaped and joined
 * @return string
 */
function pg_picker_resolve_files_where($column, $list)
{
    $column = ($column === 'name') ? 'name' : 'id';

    return "(files." . $column . " IN (" . $list . ")) AND (files.attachment = 0) AND (files.name != '') AND (files.folder > 0)";
}

/**
 * Why a kind may not take an upload into a folder, '' when it may. Pure.
 *
 * @param array $kind       one of pg_picker_kinds()
 * @param int   $folder     the folder the files go into
 * @param bool  $usable     the folder exists and the user may pick from it (pg_picker_folder_allowed())
 * @param bool  $edit_right the user may add to what the folder holds (pg_folder_edit_access())
 * @param bool  $public     every visitor may open the folder (pg_public_folder_ids())
 * @return string '', 'kind' (the kind takes no upload), 'folder' (no folder
 *                or no right to it) or 'public' (a public kind's file would
 *                land where visitors cannot open it)
 */
function pg_picker_upload_verdict($kind, $folder, $usable, $edit_right, $public)
{
    if (empty($kind['upload']) || (($kind['source'] ?? '') !== 'files')) {
        return 'kind';
    }

    if (((int) $folder < 1) || !$usable || !$edit_right) {
        return 'folder';
    }

    // The list of a public kind leaves such a file out, so it would vanish
    // from the dialog the moment it was stored.
    if (!empty($kind['public']) && !$public) {
        return 'public';
    }

    return '';
}

/**
 * What the dialog says beside a disabled Upload.
 *
 * @param string $verdict pg_picker_upload_verdict()
 * @return string '' when Upload is offered
 */
function pg_picker_upload_reason($verdict)
{
    switch ($verdict) {
        case 'kind':
            return lang('Files cannot be uploaded here.');

        case 'folder':
            return lang('You do not have the right to add files to this folder.');

        case 'public':
            return lang('Files in this folder are not public. Upload into a public folder.');
    }

    return '';
}

/**
 * Whether a file name has one of a kind's types; any name passes a kind
 * without types. Pure.
 *
 * @param array  $kind
 * @param string $name the name as it was sent
 * @return bool
 */
function pg_picker_upload_type_ok($kind, $name)
{
    $types = pg_picker_kind_types($kind);

    if (!$types) {
        return true;
    }

    return in_array(strtolower((string) pathinfo((string) $name, PATHINFO_EXTENSION)), $types, true);
}

/**
 * Whether the token a POST carries is the session's, compared in constant
 * time as validate_token_field() does. Pure.
 *
 * @param mixed $session $_SESSION['software']['token']
 * @param mixed $sent    $_POST['token']
 * @return bool
 */
function pg_picker_token_valid($session, $sent)
{
    return is_string($session) && ($session !== '') && is_string($sent) && hash_equals($session, $sent);
}

/**
 * pg_picker_upload_verdict() for a user and a folder of the database.
 *
 * @param array $kind
 * @param int   $folder
 * @param array $user validate_user()
 * @return string
 */
function pg_picker_folder_upload_verdict($kind, $folder, $user)
{
    $folder = (int) $folder;

    if (empty($kind['upload']) || (($kind['source'] ?? '') !== 'files') || ($folder < 1)) {
        return pg_picker_upload_verdict($kind, $folder, false, false, false);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/folder_hidden.php');
    $usable = !pg_folder_hidden($folder, $user) && pg_picker_folder_allowed($folder, pg_recycle_bin_folder_ids(), pg_picker_granted_folders($user))
        && ((string) db_value("SELECT folder_id FROM folder WHERE folder_id = '" . $folder . "'") !== '');

    return pg_picker_upload_verdict(
        $kind,
        $folder,
        $usable,
        $usable && pg_folder_edit_access($folder, (int) $user['id'], (int) $user['role']),
        !empty($kind['public']) && in_array($folder, pg_public_folder_ids(), true));
}

/**
 * The answer to an upload: one file stored into the folder by
 * pg_file_store_upload(), under the library's upload rules, and handed back as
 * the dialog's item. The caller has checked the method, the body and the
 * token.
 *
 * @param array $request pg_picker_request()
 * @param array $user
 * @param mixed $file    $_FILES['file']
 * @return array [status, payload]: payload item, with line for a picture
 *               that has one (pg_picker_upload_line()), or error
 */
function pg_picker_upload_answer($request, $user, $file)
{
    $kinds = pg_picker_kinds();
    $kind = $kinds[$request['kind']];

    $verdict = pg_picker_folder_upload_verdict($kind, $request['folder'], $user);

    if ($verdict !== '') {
        return array(403, array('error' => pg_picker_upload_reason($verdict)));
    }

    // One file per request: the dialog sends them one after another, so a
    // selection never meets max_file_uploads or post_max_size all at once.
    if (!is_array($file) || !isset($file['error']) || is_array($file['error']) || ((int) $file['error'] === UPLOAD_ERR_NO_FILE)) {
        return array(400, array('error' => lang('Please select a file.')));
    }

    $name = pg_basename((string) ($file['name'] ?? ''));
    $limits = pg_upload_limits();
    $refusal = pg_upload_error_message($name, $file['error'], $limits['file_max']);

    if ($refusal !== '') {
        return array(400, array('error' => $refusal));
    }

    // A dialog that takes pictures alone refuses a HEIC photo, whatever its
    // name says, and tells what to do with it.
    $types = pg_picker_kind_types($kind);

    if ($types && !array_diff($types, pg_picker_image_types()) && pg_image_file_heic((string) $file['tmp_name'])) {
        return array(415, array('error' => pg_image_heic_refusal($name)));
    }

    if (!pg_picker_upload_type_ok($kind, $name)) {
        return array(415, array('error' => lang(array(
            'string' => 'Only {var:1} files can be chosen here.',
            'vars'   => array(strtoupper(implode(', ', pg_picker_kind_types($kind))))))));
    }

    if (!empty($kind['turning']) && !pg_turning_object_set($name)) {
        return array(415, array('error' => lang('The name of the file has to end in -turn and the number of its views (8 to 72), such as lamp-turn36.webp.')));
    }

    $stored = pg_file_store_upload((string) $file['tmp_name'], $name, (int) ($file['size'] ?? 0), array(
        'folder'         => $request['folder'],
        'description'    => '',
        'design'         => null,
        'image_profile'  => '',
        'image_settings' => pg_image_settings(),
        'file_max'       => $limits['file_max']));

    if (!$stored['ok']) {
        return array(400, array('error' => $stored['message']));
    }

    $row = db_item("SELECT id, name, type, folder, size, image_width, image_height, optimized, timestamp FROM files WHERE id = '" . (int) $stored['file']['id'] . "'");

    $answer = array('item' => pg_picker_file_details($kind, array(pg_picker_item($kind, is_array($row) ? $row : array())), true, pg_picker_granted_folders($user, $kind), $user)[0]);
    $line = pg_picker_upload_line((string) ($row['type'] ?? ''), $user);

    if ($line !== '') {
        $answer['line'] = $line;
    }

    return array(200, $answer);
}

/**
 * What the dialog says under its uploaded files once one of them is a
 * picture: a feature easy to miss (includes/fn/easy_to_miss.php), as HTML,
 * or ''.
 *
 * @param string $type the stored file's type
 * @param array  $user validate_user()
 * @return string
 */
function pg_picker_upload_line($type, $user)
{
    if (!in_array(strtolower($type), pg_picker_image_types(), true)) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/easy_to_miss.php');

    return pg_easy_to_miss_line_html('picker_upload', $user);
}

/**
 * The ERP account kind's registry row (pg_picker_kinds()). erp: open with
 * the ERP right, whatever folders a user may edit. Pure.
 *
 * @return array
 */
function pg_picker_erp_account_kind()
{
    return array('source' => 'erp_accounts', 'types' => array(), 'public' => false, 'design' => false, 'archived' => false, 'value' => 'id', 'role' => 3, 'erp' => true, 'tree' => false, 'pictures' => false, 'upload' => false);
}

/**
 * Whether a user may read the ERP's records, as validate_erp_access() lets
 * them in, without its error page. Pure.
 *
 * @param array $user    validate_user()
 * @param bool  $enabled the ERP module is on
 * @return bool
 */
function pg_picker_erp_rights($user, $enabled)
{
    return $enabled && isset($user['role']) && (((int) $user['role'] < 3) || !empty($user['manage_erp']));
}

/**
 * An ERP account as a picker item: the line under its name is its tax
 * number, city and account number, which tell two accounts of one name
 * apart. Pure.
 *
 * @param array $row id, title, tax_number, city
 * @return array id, value, text, type, folder, detail, thumb
 */
function pg_picker_erp_account_item($row)
{
    $id = (int) ($row['id'] ?? 0);

    return array(
        'id' => $id,
        'value' => $id,
        'text' => (string) ($row['title'] ?? ''),
        'type' => 'erp_account',
        'folder' => 0,
        'detail' => implode(' · ', array_filter(array(
            trim((string) ($row['tax_number'] ?? '')),
            trim((string) ($row['city'] ?? '')),
            '#' . $id,
        ), 'strlen')),
        'thumb' => '',
    );
}

/**
 * The account number a typed text names, written "42" or "#42". Pure.
 *
 * @param mixed $query
 * @return int 0 for none
 */
function pg_picker_erp_account_code($query)
{
    return preg_match('/^#?([1-9][0-9]{0,8})$/', trim((string) $query), $match) ? (int) $match[1] : 0;
}

/**
 * The condition of an account search: the columns the ERP's account list
 * searches (name, tax number, e-mail, phone), and the account number.
 *
 * @param string $query
 * @return string
 */
function pg_picker_erp_account_search_sql($query)
{
    $term = e(pg_picker_like_term($query));
    $code = pg_picker_erp_account_code($query);

    return "((LOWER(title) LIKE '%" . $term . "%') OR (tax_number LIKE '%" . $term . "%') OR (LOWER(email) LIKE '%" . $term . "%')"
        . pg_email_search_or_sql(array('email'), $query) . pg_phone_search_or_sql(array('phone'), $query)
        . (($code > 0) ? " OR (id = " . $code . ")" : '') . ")";
}

/**
 * The account rows a typed text finds, folded as the picker folds: the
 * account of that number first, then those with a column starting with the
 * text, then the rest, each group in the order read. Pure.
 *
 * @param array $rows
 * @param mixed $query
 * @return array
 */
function pg_picker_erp_account_matches($rows, $query)
{
    $needle = pg_picker_fold($query);
    $code = pg_picker_erp_account_code($query);
    $digits = pg_phone_search_national($query);
    $groups = array(array(), array(), array());

    if ($needle === '') {
        return array();
    }

    foreach ((array) $rows as $row) {
        if (($code > 0) && ((int) $row['id'] === $code)) {
            $groups[0][] = $row;
            continue;
        }

        $at = array();

        foreach (array('title', 'tax_number', 'email') as $key) {
            $found = mb_strpos(pg_picker_fold($row[$key] ?? ''), $needle, 0, 'UTF-8');

            if ($found !== false) {
                $at[] = $found;
            }
        }

        $found = ($digits !== '') ? strpos(str_replace(pg_sms_number_separators(), '', (string) ($row['phone'] ?? '')), $digits) : false;

        if ($found !== false) {
            $at[] = $found;
        }

        if ($at) {
            $groups[(min($at) === 0) ? 1 : 2][] = $row;
        }
    }

    return array_merge($groups[0], $groups[1], $groups[2]);
}

/**
 * The answer to a request of the ERP account kind: search, list (every
 * active account by name, paged), tree (no folders; the count of accounts),
 * resolve. The caller has asked for the ERP right (pg_picker_kind_open()).
 *
 * @param array $request pg_picker_request()
 * @return array
 */
function pg_picker_erp_account_answer($request)
{
    $columns = 'id, title, tax_number, email, phone, city';
    $live = "status = 'active'";

    switch ($request['request']) {
        case 'search':
            $rows = array();

            if (pg_picker_fold($request['q']) !== '') {
                $term = e(pg_picker_like_term($request['q']));
                $rows = db_items(
                    "SELECT " . $columns . " FROM erp_accounts
                    WHERE " . $live . " AND " . pg_picker_erp_account_search_sql($request['q']) . "
                    ORDER BY (id = " . pg_picker_erp_account_code($request['q']) . ") DESC,
                        ((LOWER(title) LIKE '" . $term . "%') OR (tax_number LIKE '" . $term . "%') OR (LOWER(email) LIKE '" . $term . "%')) DESC, title, id
                    LIMIT " . pg_picker_scan_limit());
            }

            $rows = array_slice(pg_picker_erp_account_matches(is_array($rows) ? $rows : array(), $request['q']), pg_picker_offset($request['page'], $request['per_page']), $request['per_page'] + 1);
            $slice = pg_picker_page_slice($rows, $request['per_page']);

            return array('items' => array_map('pg_picker_erp_account_item', $slice['items']), 'page' => $request['page'], 'per_page' => $request['per_page'], 'more' => $slice['more']);

        case 'list':
            $rows = db_items(
                "SELECT " . $columns . " FROM erp_accounts
                WHERE " . $live . "
                ORDER BY title, id
                LIMIT " . pg_picker_offset($request['page'], $request['per_page']) . ", " . ($request['per_page'] + 1));
            $slice = pg_picker_page_slice(is_array($rows) ? $rows : array(), $request['per_page']);

            return array('folder' => 0, 'crumbs' => array(), 'items' => array_map('pg_picker_erp_account_item', $slice['items']), 'page' => $request['page'], 'per_page' => $request['per_page'], 'more' => $slice['more'], 'next' => '');

        case 'tree':
            return array('types' => array(), 'nodes' => array(), 'total' => (int) db_value("SELECT COUNT(*) FROM erp_accounts WHERE " . $live));

        case 'resolve':
            return pg_picker_erp_account_resolve_answer($request);
    }

    return array('items' => array());
}

/**
 * The state of each account id a field holds: 'ok', 'passive' (with its
 * name) or 'missing'.
 *
 * @param array $request values
 * @return array items: [{value, text, state, ...}]
 */
function pg_picker_erp_account_resolve_answer($request)
{
    $ids = pg_picker_ids($request['values'] ?? array());
    $rows = $ids ? db_items("SELECT id, title, tax_number, city, status FROM erp_accounts WHERE id IN (" . implode(', ', $ids) . ")") : array();
    $found = array();
    $items = array();

    foreach ((is_array($rows) ? $rows : array()) as $row) {
        $found[(int) $row['id']] = $row;
    }

    foreach ((array) ($request['values'] ?? array()) as $value) {
        $row = $found[(int) $value] ?? null;

        if ($row === null) {
            $items[] = array('value' => $value, 'text' => '', 'state' => 'missing');
            continue;
        }

        $items[] = array_merge(pg_picker_erp_account_item($row), array('value' => $value, 'state' => ($row['status'] === 'active') ? 'ok' : 'passive'));
    }

    return array('items' => $items);
}

/**
 * The answer to a checked request (pg_picker_request() without an error) of
 * a user the caller has let through pg_picker_access_verdict().
 *
 * @param array $request
 * @param array $user
 * @return array
 */
function pg_picker_answer($request, $user)
{
    $kinds = pg_picker_kinds();
    $answer = array('kind' => $request['kind'], 'request' => $request['request']);

    if ($kinds[$request['kind']]['source'] === 'products') {
        return $answer + pg_picker_product_answer($request, $user);
    }

    if ($kinds[$request['kind']]['source'] === 'erp_accounts') {
        return $answer + pg_picker_erp_account_answer($request);
    }

    if ($kinds[$request['kind']]['source'] === 'email_campaigns') {
        return $answer + pg_email_campaign_got_answer($request, $user);
    }

    switch ($request['request']) {
        case 'list':
            $answer += $request['all'] ? pg_picker_all_answer($request, $user) : pg_picker_list_answer($request, $user);
            break;

        case 'search':
            $answer += pg_picker_search_answer($request, $user);
            break;

        case 'tree':
            // The dialog's title line names the kind's file types, or the
            // page types a page kind keeps to, by their labels.
            $answer['types'] = pg_picker_kind_types($kinds[$request['kind']]);

            if ($kinds[$request['kind']]['source'] === 'pages') {
                $answer['types'] = array_map('get_page_type_name', $answer['types']);
            }

            $answer += $kinds[$request['kind']]['tree'] ? pg_picker_tree_answer($request, $user) : array('nodes' => array());

            // The All row's count: every item of the kind the user may use.
            $answer['total'] = pg_picker_total(pg_picker_direct_counts($request['kind'], $user));
            break;

        case 'resolve':
            $answer += pg_picker_resolve_answer($request, $user);
            break;

        case 'short_links':
            $answer['items'] = pg_picker_short_link_entries($user);
            break;
    }

    return $answer;
}

/**
 * Where a short link sends its visitor, as the link dialog shows it beside
 * the short link: the page, product group or product address with the
 * tracking code, or the address it was given. Pure.
 *
 * @param array  $row  destination_type, page_name, product_group_address_name,
 *                     product_address_name, url, tracking_code
 * @param string $path the site's path (PATH)
 * @return string
 */
function pg_picker_short_link_destination($row, $path)
{
    $type = (string) ($row['destination_type'] ?? '');
    $page = $path . (string) ($row['page_name'] ?? '');

    switch ($type) {
        case 'page':
            $destination = $page;
            break;

        case 'product_group':
            $destination = $page . '/' . (string) ($row['product_group_address_name'] ?? '');
            break;

        case 'product':
            $destination = $page . '/' . (string) ($row['product_address_name'] ?? '');
            break;

        default:
            return (string) ($row['url'] ?? '');
    }

    $code = (string) ($row['tracking_code'] ?? '');

    return ($code !== '') ? $destination . '?t=' . $code : $destination;
}

/**
 * A short link as an entry of the page dialog's own list (pgPicker.open()
 * extra): its name is the value the editor turns into an address, its
 * destination the note. Pure.
 *
 * @param array  $row  name and the columns pg_picker_short_link_destination() reads
 * @param string $path the site's path (PATH)
 * @param string $label the type's name ("Short link")
 * @return array value, text, type, type_group, type_label, note
 */
function pg_picker_short_link_entry($row, $path, $label)
{
    $destination = pg_picker_short_link_destination($row, $path);

    return array(
        'value' => (string) ($row['name'] ?? ''),
        'text' => (string) ($row['name'] ?? ''),
        'type' => 'short link',
        'type_group' => 'short_link',
        'type_label' => $label,
        'note' => ($destination !== '') ? '→ ' . $destination : '',
    );
}

/**
 * The short links the link dialog offers beside the pages (request
 * short_links): every named one not in the Recycle Bin, the first 2,000
 * by name. Short links are a manager area, so a
 * user (role 3) gets none, as the editor's old link window gave them none.
 *
 * @param array $user validate_user()
 * @return array pg_picker_short_link_entry() rows
 */
function pg_picker_short_link_entries($user)
{
    if ((int) $user['role'] > 2) {
        return array();
    }

    $rows = db_items(
        "SELECT
            short_links.name,
            short_links.destination_type,
            page.page_name,
            product_groups.address_name AS product_group_address_name,
            products.address_name AS product_address_name,
            short_links.tracking_code,
            short_links.url
        FROM short_links
        LEFT JOIN page ON short_links.page_id = page.page_id
        LEFT JOIN product_groups ON short_links.product_group_id = product_groups.id
        LEFT JOIN products ON short_links.product_id = products.id
        WHERE (short_links.name <> '') AND (short_links.name NOT LIKE '%*%')"
        . (pg_schema_has('short_links', 'recycled') ? " AND (short_links.recycled = '0')" : '') . "
        ORDER BY short_links.name ASC
        LIMIT 2000");

    $label = lang('Short link');
    $entries = array();

    foreach (is_array($rows) ? $rows : array() as $row) {
        $entries[] = pg_picker_short_link_entry($row, PATH, $label);
    }

    return $entries;
}

/**
 * The words of the picker dialog (assets/js/pg_picker.js), by the English
 * text the script asks for.
 *
 * @return array
 */
function pg_picker_texts()
{
    $texts = array();

    foreach (array(
        'Choose a file', 'Choose a picture', 'Choose a folder', 'Close', 'Up', 'Folders', 'Files', 'Folder', 'Search',
        'Clear the search', 'Search results', 'Sort', 'View', 'Grid', 'List', 'Name', 'Modified', 'Size', 'Type', 'Access', 'Best match',
        'Cancel', 'Back', 'Choose', 'Loading…', 'Searching…', 'No results found', 'There is nothing to choose in this folder',
        'The list could not be loaded.', '1 item', '{n} items', '{folders} folders, {files} files', '{n} results for “{q}”',
        'in every folder', 'Only in “{folder}”', 'Capital letters and Turkish letters do not matter',
        'Only the first 2,000 are shown; search to find the rest.', 'Esc clears the search', 'A column heading sorts',
        'Double-click or Enter chooses', 'Nothing chosen yet', 'Tapping a folder shows its files', 'Folders in {folder}',
        'Public', 'Private', 'Guest', 'Registration', 'Membership',
        'Upload', 'Upload File', 'Recently used', 'Uploading · {done} / {total}', 'Uploaded · {done} / {total}',
        'Drop to upload into “{folder}”', '1 file · at most {size} per file', '{n} files · at most {size} per file',
        'Drag files here or choose them from your computer. An uploaded file is saved in this folder and chosen.',
        'uploaded', 'uploaded, chosen', 'Not uploaded', 'Only {types} files can be chosen here.',
        'Larger than {size}, the biggest single file this server accepts.', 'The upload failed.',
        'Open a folder to upload into it.', 'Files you choose appear here.', 'Your last picks in this browser',
        '{n} chosen', 'A click adds or removes, Shift+click adds a row',
        'Choose a page', 'Pages', 'Page', 'Address', 'Archived', 'In the Recycle Bin', 'All', 'Page types', 'Not saved yet',
        'Pages you choose appear here.', 'Archived pages and pages in the Recycle Bin cannot be chosen.',
        'Type to search…', '1 result · in every folder', '{n} results · in every folder', '{n}+ results · in every folder',
        'All results for “{q}” in Browse', 'Browse…',
        'All folders', 'Show in its folder', 'Upload into', 'There is nothing to choose yet', 'Marked files cannot be chosen.',
        'Drag files here or choose them from your computer. An uploaded file is saved in “{folder}” and chosen.',
        'Open a folder to choose it.', '1 result', '{n} results', '{n}+ results',
    ) as $text) {
        $texts[$text] = lang($text);
    }

    return $texts;
}

/**
 * The picker dialog's script and its settings, once per request: the
 * address of picker.php and the texts as JSON the script reads when it
 * opens, so the pair also works in markup a screen injects with jQuery.
 *
 * @return string
 */
function pg_picker_script()
{
    static $printed = false;

    if ($printed) {
        return '';
    }

    $printed = true;

    return '<script type="application/json" id="pg_picker_config">' . json_encode(pg_picker_config(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) . '</script>'
        . pg_js_bundle_tags('assets/js/pg_picker.min.js');
}

/**
 * The settings the picker dialog reads from #pg_picker_config; the Design
 * Canvas carries them too and writes that element when it loads the picker
 * on a screen that did not print it.
 *
 * @return array
 */
function pg_picker_config()
{
    $limits = pg_upload_limits();

    // One file goes in one request, so the request's own ceiling holds it
    // too.
    $file_max = (int) $limits['file_max'];

    if (((int) $limits['request_max'] > 0) && (($file_max === 0) || ((int) $limits['request_max'] < $file_max))) {
        $file_max = (int) $limits['request_max'];
    }

    // The token goes with an upload, as in every panel form; the user names
    // whose Recent list this browser keeps; a file over the server's largest
    // is refused before it is sent. The page kinds and the type chips' groups
    // let the dialog draw pages as pages.
    $page_kinds = array();
    $picture_kinds = array();

    foreach (pg_picker_kinds() as $name => $kind) {
        if ($kind['source'] === 'pages') {
            $page_kinds[] = $name;
        }

        // A picture kind opens as tiles, the others as a list.
        if (!empty($kind['pictures'])) {
            $picture_kinds[] = $name;
        }
    }

    $groups = array();

    foreach (pg_picker_page_groups() as $key => $label) {
        $groups[] = array('key' => $key, 'label' => $label);
    }

    return array(
        'endpoint' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/picker.php',
        'texts' => pg_picker_texts(),
        'token' => (string) ($_SESSION['software']['token'] ?? ''),
        'user' => defined('USER_ID') ? (int) USER_ID : 0,
        'file_max' => $file_max,
        'file_max_label' => ($file_max > 0) ? convert_bytes_to_string($file_max, 1) : '',
        'page_kinds' => $page_kinds,
        'picture_kinds' => $picture_kinds,
        'record_kinds' => pg_picker_config_record_kinds(),
        'page_groups' => $groups);
}

/**
 * The icon of a file that has no picture of its own, as the dialog draws
 * it (fileIcon() in pg_picker.js). Pure.
 *
 * @param string $type the file's extension
 * @return string a Bootstrap Icons class
 */
function pg_picker_file_icon($type)
{
    $type = strtolower((string) $type);
    $map = array('pdf' => 'pdf', 'zip' => 'zip', 'rar' => 'zip', 'doc' => 'word', 'docx' => 'word', 'xls' => 'excel', 'xlsx' => 'excel', 'csv' => 'spreadsheet', 'ppt' => 'ppt', 'pptx' => 'ppt', 'txt' => 'text', 'md' => 'text', 'mp3' => 'music', 'wav' => 'music', 'ogg' => 'music', 'mp4' => 'play', 'webm' => 'play', 'mov' => 'play', 'js' => 'code', 'css' => 'code', 'html' => 'code', 'json' => 'code', 'xml' => 'code');

    if (preg_match('/^(jpe?g|png|gif|webp|avif|svg|bmp)$/', $type)) {
        return 'bi-file-earmark-image';
    }

    return isset($map[$type]) ? 'bi-file-earmark-' . $map[$type] : 'bi-file-earmark';
}

/**
 * The line under a chosen item's name: its folder (the top folder left out
 * once there is one below it), its picture size and its file size; a
 * page's address first. Pure.
 *
 * @param array $item a resolve, search or list item
 * @return string
 */
function pg_picker_field_meta($item)
{
    $parts = array();

    if (isset($item['address'])) {
        $parts[] = (string) $item['address'];
    }

    // A record's own line (a product's short description, an account's
    // tax number and city).
    if (isset($item['detail'])) {
        $parts[] = (string) $item['detail'];
    }

    $path = (isset($item['path']) && is_array($item['path'])) ? $item['path'] : array();
    $names = array();

    foreach ((count($path) > 1) ? array_slice($path, 1) : $path as $crumb) {
        $names[] = (string) $crumb['name'];
    }

    $parts[] = implode(' / ', $names);

    if (!empty($item['width']) && !empty($item['height'])) {
        $parts[] = (int) $item['width'] . ' × ' . (int) $item['height'];
    }

    $parts[] = (string) ($item['size_label'] ?? '');

    return implode(' · ', array_filter($parts, 'strlen'));
}

/**
 * What a field shows for its stored value: the state the resolve request
 * gives it, the name, the line under it, the picture or an icon, and the
 * note under the field for a value visitors or the site cannot use. The
 * stored value stays whatever its state. Pure.
 *
 * @param array      $kind  one of pg_picker_kinds()
 * @param mixed      $value the stored value
 * @param array|null $item  its pg_picker_resolve_answer() item
 * @return array state ('empty' or a pg_picker_value_state()), text, meta,
 *               thumb, icon, note, tone ('', 'warning' or 'danger')
 */
function pg_picker_field_view($kind, $value, $item)
{
    $view = array('state' => 'empty', 'text' => '', 'meta' => '', 'thumb' => '', 'icon' => '', 'note' => '', 'tone' => '', 'asks' => false);
    $values = pg_picker_values(array($value), $kind['value']);

    if (!$values) {
        return $view;
    }

    $state = is_array($item) ? (string) ($item['state'] ?? 'missing') : 'missing';
    $view['state'] = $state;
    $page = ($kind['source'] === 'pages');

    // A product is gone, in the Recycle Bin, or there.
    if ($kind['source'] === 'products') {
        $view['icon'] = 'bi-box-seam';

        if ($state === 'missing') {
            $view['text'] = lang('Product not found');
            $view['meta'] = lang(array('string' => 'Stored value · #{var:1}', 'vars' => (string) $values[0]));
            $view['note'] = lang('This product is no longer in Products; choose another.');
            $view['tone'] = 'warning';

            return $view;
        }

        $view['text'] = (string) ($item['text'] ?? '');
        $view['meta'] = pg_picker_field_meta($item);
        $view['thumb'] = (string) ($item['thumb'] ?? '');

        if ($state === 'binned') {
            $view['note'] = lang('This product is in the Recycle Bin. Restore it or choose another.');
            $view['tone'] = 'danger';
        }

        return $view;
    }

    if ($kind['source'] === 'email_campaigns') {
        return pg_email_campaign_got_view(array('state' => 'empty') + $view, $item);
    }

    // Only an active account can be chosen: a passive or deleted one leaves
    // the field empty, and nothing of it is posted.
    if ($kind['source'] === 'erp_accounts') {
        if ($state !== 'ok') {
            $view['state'] = 'empty';

            return $view;
        }

        $view['text'] = (string) ($item['text'] ?? '');
        $view['meta'] = pg_picker_field_meta($item);
        $view['icon'] = 'bi-person-vcard';

        return $view;
    }

    if ($state === 'missing') {
        // A name stays as stored. An id has no name left to tell, so the
        // field says so in words and the id goes to the meta line.
        if ($kind['value'] === 'id') {
            $view['text'] = $page ? lang('Page not found') : lang('File not found');
            $view['meta'] = lang(array('string' => 'Stored value · #{var:1}', 'vars' => (string) $values[0]));
        } else {
            $view['text'] = (string) $values[0];
            $view['meta'] = $page ? lang('Stored value · page not found') : lang('Stored value · file not found');
        }
        $view['icon'] = !empty($kind['pictures']) ? 'bi-image' : 'bi-file-earmark-x';
        $view['note'] = $page ? lang('This page no longer exists; choose another.') : lang('This file is no longer in Files; choose another.');
        $view['tone'] = 'warning';

        return $view;
    }

    if ($state === 'hidden') {
        $view['text'] = $page ? lang('A page in a folder you cannot open') : lang('A file in a folder you cannot open');
        $view['icon'] = 'bi-lock';

        return $view;
    }

    $view['text'] = (string) ($item['text'] ?? '');
    $view['meta'] = pg_picker_field_meta($item);
    $view['thumb'] = (string) ($item['thumb'] ?? '');
    $view['icon'] = $page ? 'bi-file-earmark-text' : pg_picker_file_icon($item['type'] ?? '');
    $view['asks'] = ($state !== 'binned') && !empty($item['asks']);

    if ($state === 'binned') {
        $view['note'] = $page
            ? lang('This page is in the Recycle Bin; visitors cannot open it. Restore it or choose another.')
            : lang('This file is in the Recycle Bin; visitors cannot open it. Restore it or choose another.');
        $view['tone'] = 'danger';
    } elseif ($state === 'offline') {
        // A page is offline in an archived folder (get_page.php shows it
        // to editors only).
        $view['note'] = $page
            ? lang('This page is in an archived folder; visitors cannot open it. Choose another, or take its folder out of the archive.')
            : lang('Visitors cannot open this file; choose a picture everyone may see.');
        $view['tone'] = 'warning';
    }

    return $view;
}

/**
 * The field's markup: the posted value in a hidden input, the combobox the
 * label names (the text input carries the field's id), the chosen value's
 * picture and line, clear, Browse, the list the search fills and the note.
 * pg_picker.js adds no markup of its own to the field and listens on the
 * document, so the field also works where a screen injects it. Pure.
 *
 * @param string $kind_name a kind of pg_picker_kinds()
 * @param string $name      the posted name
 * @param mixed  $value     the stored value
 * @param array  $view      pg_picker_field_view()
 * @param array  $options   id (default the name), title (the dialog's),
 *                          placeholder, describedby (ids of the help text),
 *                          invalid (a form's check refused the value: a red
 *                          box until another is chosen; the form shows the
 *                          message), required (the browser refuses to send
 *                          the form while nothing is chosen), aria_required
 *                          (the label carries the required mark and the
 *                          server refuses an empty one, for a field a form
 *                          can hide),
 *                          value_attributes (name => value,
 *                          more attributes of the posted hidden input, such
 *                          as a screen script's data-on hook), browse
 *                          (false: no Browse button nor row, for a kind
 *                          the dialog does not list), asks_note (the line
 *                          under the field while the chosen page or file
 *                          is not open to everyone; pg_picker.js shows and
 *                          hides it)
 * @return string
 */
function pg_picker_field_markup($kind_name, $name, $value, $view, $options = array())
{
    $id = (string) ($options['id'] ?? $name);
    $title = (string) ($options['title'] ?? lang('Choose a file'));
    $placeholder = (string) ($options['placeholder'] ?? lang('Type to search…'));
    $empty = ($view['state'] === 'empty');
    $note = ($view['note'] !== '');
    $described = trim($id . '_meta ' . ($options['describedby'] ?? '') . ($note ? ' ' . $id . '_note' : ''));
    $invalid = !empty($options['invalid']);
    $browse = !array_key_exists('browse', $options) || !empty($options['browse']);
    $classes = 'pg-pfield' . ($empty ? ' is-empty' : '') . (($view['tone'] !== '') ? ' is-' . $view['tone'] : '') . ($invalid ? ' is-error' : '');
    $thumb = '';
    $value_attributes = '';

    foreach ((array) ($options['value_attributes'] ?? array()) as $attribute => $attribute_value) {
        if (preg_match('/^[a-z][a-z0-9-]*$/', (string) $attribute)) {
            $value_attributes .= ' ' . $attribute . '="' . h((string) $attribute_value) . '"';
        }
    }

    // The icon rides on the picture: pg_picker.js puts it in the picture's
    // place when the picture will not load (a video's frame the host cannot
    // read, a binned file's address under its old name).
    if ($view['thumb'] !== '') {
        $thumb = '<img src="' . h($view['thumb']) . '" alt="" loading="lazy"'
            . (($view['icon'] !== '') ? ' data-pg-picker-icon="' . h($view['icon']) . '"' : '') . '/>';
    } elseif ($view['icon'] !== '') {
        $thumb = '<span class="bi ' . h($view['icon']) . '"></span>';
    }

    return '<div class="' . $classes . '" data-pg-picker-field data-pg-picker-kind="' . h($kind_name) . '" data-pg-picker-title="' . h($title) . '"' . ($browse ? '' : ' data-pg-picker-browse="off"') . '>'
        . '<input type="hidden" name="' . h($name) . '" value="' . h($empty ? '' : (string) $value) . '"' . $value_attributes . ' data-pg-picker-value/>'
        . '<div class="pg-pfield-row">'
        . '<div class="pg-pfield-box">'
        . '<span class="pg-pfield-thumb" aria-hidden="true">' . $thumb . '</span>'
        . '<span class="pg-pfield-text">'
        . '<input type="text" id="' . h($id) . '" class="pg-pfield-input" value="' . h($view['text']) . '" placeholder="' . h($placeholder) . '" role="combobox" aria-expanded="false" aria-autocomplete="list" aria-controls="' . h($id) . '_list" aria-describedby="' . h($described) . '"' . ($invalid ? ' aria-invalid="true"' : '') . (!empty($options['required']) ? ' required' : '') . (!empty($options['aria_required']) ? ' aria-required="true"' : '') . ' autocomplete="off" spellcheck="false"/>'
        . '<span class="pg-pfield-meta" id="' . h($id) . '_meta">' . h($view['meta']) . '</span>'
        . '</span>'
        . '<button type="button" class="pg-pfield-clear" aria-label="' . h(lang('Clear the choice')) . '" title="' . h(lang('Clear the choice')) . '"><span class="bi bi-x-lg" aria-hidden="true"></span></button>'
        . '<span class="pg-pfield-caret bi bi-chevron-down" aria-hidden="true"></span>'
        . '</div>'
        . ($browse ? '<button type="button" class="btn btn-outline theme-secondary pg-pfield-browse" aria-label="' . h(lang('Browse…') . ': ' . $title) . '" title="' . h(lang('Browse…')) . '"><span class="bi bi-folder2-open" aria-hidden="true"></span><span class="pg-btn-label">' . lang('Browse…') . '</span></button>' : '')
        . '</div>'
        . '<div class="pg-pfield-pop" hidden>'
        . '<div class="pg-pfield-status" role="status" aria-live="polite"></div>'
        . '<div class="pg-pfield-list" id="' . h($id) . '_list" role="listbox" aria-label="' . h($title) . '"></div>'
        . '</div>'
        . ($note ? '<div class="form-text pg-pfield-note" id="' . h($id) . '_note"><span class="bi ' . (($view['tone'] === 'danger') ? 'bi-trash3' : 'bi-exclamation-triangle-fill') . ' me-1" aria-hidden="true"></span>' . h($view['note']) . '</div>' : '')
        . (!empty($options['asks_note']) ? '<div class="form-text" role="status" data-pg-picker-asks' . (empty($view['asks']) ? ' hidden' : '') . '>' . h((string) $options['asks_note']) . '</div>' : '')
        . '</div>';
}

/**
 * The picker field (the second face of the picker): a type-to-search
 * combobox for a kind with Browse beside it, showing the stored value with
 * its picture, folder and size, or marked when it is missing, offline or
 * binned. The stored value is posted unchanged until another is chosen.
 * The screen prints pg_picker_script() once where the field is shown.
 *
 * @param string $kind_name a kind of pg_picker_kinds()
 * @param string $name      the posted name
 * @param mixed  $value     the stored value (a name or an id, as the kind stores)
 * @param array  $options   pg_picker_field_markup(); user (id, role) where
 *                          the request has no USER_ID / USER_ROLE
 * @return string
 */
function pg_picker_field($kind_name, $name, $value, $options = array())
{
    $kinds = pg_picker_kinds();

    if (!isset($kinds[$kind_name])) {
        return '';
    }

    $kind = $kinds[$kind_name];
    $item = null;
    $values = pg_picker_values(array($value), $kind['value']);

    if (($kind['source'] === 'pages') && !isset($options['title'])) {
        $options['title'] = lang('Choose a page');
    }

    $user = null;

    if (isset($options['user']['id'], $options['user']['role'])) {
        $user = array('id' => $options['user']['id'], 'role' => $options['user']['role']);
    } elseif (defined('USER_ID') && defined('USER_ROLE')) {
        $user = array('id' => USER_ID, 'role' => USER_ROLE);
    }

    if ($values && $user) {
        $answer = pg_picker_resolve_answer(array('kind' => $kind_name, 'values' => $values), $user);
        $item = $answer['items'][0] ?? null;
    }

    return pg_picker_field_markup($kind_name, $name, $value, pg_picker_field_view($kind, $value, $item), $options);
}

/**
 * The account field of the screens that open a new ERP document: the picker
 * on the active accounts, posted as account_id. The hidden input takes the
 * id account_id, which the screens' scripts and the "New account" dialog
 * read; the text box the label names is account_id_search. The screen
 * prints pg_picker_script().
 *
 * @param mixed $value   the chosen account id, '' for none
 * @param bool  $invalid the form's check refused the account
 * @param bool  $required the browser asks for an account before it sends
 * @return string
 */
function pg_picker_erp_account_field($value, $invalid = false, $required = false)
{
    return pg_picker_field('erp_account', 'account_id', $value, array(
        'id' => 'account_id_search',
        'title' => lang('Choose an account'),
        'browse' => false,
        'invalid' => $invalid,
        'required' => $required,
        'value_attributes' => array('id' => 'account_id')));
}

/**
 * The product id a product field shows and posts: a product there, or one
 * in the Recycle Bin when the record already has it. A deleted product
 * leaves the field empty, so the form asks for another. Pure.
 *
 * @param mixed  $value   the stored or posted id
 * @param string $state   pg_picker_product_state()
 * @param mixed  $keep_id the product the record already has, 0 for none
 * @return string '' for none
 */
function pg_picker_product_field_value($value, $state, $keep_id)
{
    $id = pg_picker_values(array($value), 'id')[0] ?? 0;
    $keep_id = is_scalar($keep_id) ? (int) $keep_id : 0;

    if (($id < 1) || ($state === 'missing') || (($state === 'binned') && ($id !== $keep_id))) {
        return '';
    }

    return (string) $id;
}

/**
 * The product field of a form that points at one product: the picker on the
 * products outside the Recycle Bin, disabled ones included, and the one the
 * record already has. The screen prints pg_picker_script().
 *
 * @param string $name    the posted name, also the text box's id
 * @param mixed  $value   the chosen product id, '' for none
 * @param mixed  $keep_id the product the record already has, 0 for none
 * @param array  $options pg_picker_field_markup()
 * @return string
 */
function pg_picker_product_field($name, $value, $keep_id, $options = array())
{
    $values = pg_picker_values(array($value), 'id');
    $state = 'missing';

    if ($values) {
        $answer = pg_picker_product_resolve_answer(array('values' => $values), array());
        $state = (string) ($answer['items'][0]['state'] ?? 'missing');
    }

    return pg_picker_field('product', $name, pg_picker_product_field_value($value, $state, $keep_id), $options + array(
        'title' => lang('Choose a product'),
        'browse' => false));
}

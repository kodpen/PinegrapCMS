<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the site content's writes an assistant proposes beside the
 * kinds of changes.php: a menu item made, changed or deleted, a short link
 * made, changed or sent to the Recycle Bin, and a folder made, renamed or
 * deleted while empty. Each is a kind of ws_change_types(), so Pinegrap AI
 * proposes it with propose_change and an application (Claude) with
 * workspace.changes.propose; the person who asked applies it with their own
 * rights, as the menu, short link and file manager screens and the Site
 * API's routes (POST /menus/{id}/items, /short-links, /folders) write it.
 * Pinegrap AI proposes one only while its application holds pages:read and
 * pages:write (ws_ai_store_scope_refusal()), and finds the ids it names with
 * search_records (record_ai_site.php), which marks them read.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// Rows search_records gives of a content kind.
define('WS_AI_CONTENT_MAX', 25);

/**
 * The permissions of the application each kind is read and written under:
 * the scopes of the Site API's menus, short links and folders routes. Pure.
 *
 * @return array kind => read, write
 */
function ws_ai_content_scopes()
{
    return array(
        'menu_item'  => array('read' => 'pages:read', 'write' => 'pages:write'),
        'short_link' => array('read' => 'pages:read', 'write' => 'pages:write'),
        'folder'     => array('read' => 'pages:read', 'write' => 'pages:write'),
    ) + ws_ai_agenda_scopes() + ws_ai_campaign_scopes() + ws_ai_cm_scopes() + ws_ai_dk_scopes();
}

/**
 * The kinds this file adds to ws_change_types(). A short link's name and
 * where it leads are tier 3 (visitors' links, as a page's address); a
 * delete is tier 3 for every kind (ws_change_tier()), so it is asked.
 *
 * @return array kind => as ws_change_types() holds one
 */
function ws_ai_content_kinds()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/explorer/short_links.php');
    $scopes = ws_ai_content_scopes();
    $destinations = pg_short_link_types();

    return array(
        'menu_item' => array(
            'label'    => lang('Menu Item'),
            'area'     => 'site',
            'right'    => '',
            'tag'      => '',
            'scope'    => $scopes['menu_item']['read'],
            'table'    => 'menu_items',
            'actions'  => array('create', 'update', 'delete'),
            'required' => array('name'),
            'names'    => array('name'),
            'fields'   => array(
                'name'       => array('text', 100, lang('Menu Item Name'), 'name', 'whole'),
                'page_id'    => array('int', array(0, 2147483647), lang('Page'), 'link_page_id'),
                'url'        => array('text', 255, lang('URL'), 'link_url', 'whole'),
                'new_window' => array('bool', 0, lang('Open in a new window'), '__new_window'),
                'parent_id'  => array('int', array(0, 2147483647), lang('Parent Menu Item'), 'parent_id'),
            ),
            'create'   => array(
                'menu_id' => array('int', array(1, 2147483647), lang('Menu'), ''),
            ),
            'create_reversible' => true,
            'guide'    => 'A new item names its menu_id (read_site kind menus lists menus and their items) and its name, and links to a page (page_id) or an address (url), not both; parent_id puts it under another item of the same menu, 0 at the top. A new or moved item goes last at its level; the order is changed on the menu\'s screen. delete takes the items under it too',
        ),
        'short_link' => array(
            'label'    => lang('Short Link'),
            'area'     => 'site',
            'right'    => '',
            'tag'      => '',
            'scope'    => $scopes['short_link']['read'],
            'table'    => 'short_links',
            'actions'  => array('create', 'update', 'delete'),
            'required' => array('name'),
            'names'    => array('name'),
            'fields'   => array(
                'name'             => array('text', function_exists('pg_short_link_name_max') ? pg_short_link_name_max() : 100, lang('Name'), 'name', 'whole'),
                'destination_type' => array('enum', $destinations, lang('Destination Type'), 'destination_type'),
                'page_id'          => array('int', array(0, 2147483647), lang('Page'), 'page_id'),
                'product_group_id' => array('int', array(0, 2147483647), lang('Product Group'), 'product_group_id'),
                'product_id'       => array('int', array(0, 2147483647), lang('Product'), 'product_id'),
                'url'              => array('text', function_exists('pg_short_link_url_max') ? pg_short_link_url_max() : 255, lang('Destination URL'), 'url', 'whole'),
                'file_id'          => array('int', array(0, 2147483647), lang('File'), 'file_id'),
                'tracking_code'    => array('text', 100, lang('Tracking Code'), 'tracking_code', 'whole'),
            ),
            'tier3'    => array('name', 'destination_type', 'page_id', 'product_group_id', 'product_id', 'url', 'file_id'),
            'guide'    => 'A link that opens for good under its name (an address at the root of the site, shared with pages and files). destination_type page (page_id), product_group (product_group_id and page_id: its catalog or catalog detail page), product (product_id and page_id: its catalog detail page), url (an address) or file (file_id). tracking_code is read by a page only. delete sends it to the Recycle Bin where the site has one. One-time and timed links are made on the short links screen',
        ),
        'folder' => array(
            'label'    => lang('Folder'),
            'area'     => 'site',
            'right'    => '',
            'tag'      => '',
            'scope'    => $scopes['folder']['read'],
            'table'    => 'folder',
            'key'      => 'folder_id',
            'actions'  => array('create', 'update', 'delete'),
            'required' => array('name'),
            'names'    => array('folder_name'),
            'fields'   => array(
                'name' => array('text', 100, lang('Name'), 'folder_name', 'whole'),
            ),
            'create'   => array(
                'parent_id' => array('int', array(1, 2147483647), lang('Parent Folder'), ''),
            ),
            'create_reversible' => true,
            'guide'    => 'A new folder names its parent_id and inherits its access; its access and place are changed in the file manager. update renames it. delete only an empty one: no folder, page or file in it and no draft published back into it',
        ),
    ) + ws_ai_agenda_kinds() + ws_ai_campaign_kinds() + ws_ai_cm_kinds() + ws_ai_dk_kinds();
}

/* ---------------------------------------------------------------------------
   Pure parts
   --------------------------------------------------------------------------- */

/**
 * Where a menu item links: a page clears the address and an address clears
 * the page, as on the menu item screen. Only what the change names is
 * returned. Pure.
 *
 * @param array $values
 * @return array columns (link_page_id, link_url), or error
 */
function ws_ai_content_menu_link($values)
{
    $page = isset($values['page_id']) ? (int) $values['page_id'] : null;
    $url = isset($values['url']) ? trim((string) $values['url']) : null;

    if (($page !== null) && ($page > 0) && ($url !== null) && ($url !== '')) {
        return array('error' => lang('Give either page_id or url, not both.'));
    }

    if (($page !== null) && ($page > 0)) {
        return array('link_page_id' => $page, 'link_url' => '');
    }

    if (($url !== null) && ($url !== '')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/forms/menu_item_form.php');

        return array('link_url' => pg_menu_item_url_stored($url, defined('PATH') ? PATH : '/'), 'link_page_id' => 0);
    }

    $out = array();

    if ($page !== null) {
        $out['link_page_id'] = 0;
    }

    if ($url !== null) {
        $out['link_url'] = '';
    }

    return $out;
}

/**
 * The fields of a menu item's change with what its link takes with it: the
 * address as it is stored, so the card and an Undo hold what the item will,
 * and the page or address the new link takes the place of, so the card says
 * it goes and an Undo brings it back. Pure.
 *
 * @param array      $fields field => value, as they were sent
 * @param array|null $record the item before the change, null for a new one
 * @param string     $path   the site's path, ending with /
 * @return array
 */
function ws_ai_content_menu_link_fill($fields, $record, $path)
{
    $url = is_string($fields['url'] ?? null) ? trim($fields['url']) : '';

    if (($url !== '') && (mb_strlen($url, 'UTF-8') <= 255)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/forms/menu_item_form.php');
        $fields['url'] = pg_menu_item_url_stored($url, $path);
    }

    if (!is_array($record)) {
        return $fields;
    }

    if (($url !== '') && !isset($fields['page_id']) && ((int) ($record['link_page_id'] ?? 0) > 0)) {
        $fields['page_id'] = 0;
    }

    if (is_scalar($fields['page_id'] ?? null) && ((int) $fields['page_id'] > 0) && !isset($fields['url']) && ((string) ($record['link_url'] ?? '') !== '')) {
        $fields['url'] = '';
    }

    return $fields;
}

/**
 * Whether $item_id would sit under itself with $parent_id as its parent.
 * Pure.
 *
 * @param array $parents item id => parent id, the menu's items
 * @param int   $item_id
 * @param int   $parent_id
 * @return bool
 */
function ws_ai_content_menu_under_itself($parents, $item_id, $parent_id)
{
    $walk = (int) $parent_id;
    $guard = 0;

    while (($walk > 0) && ($guard++ < 1000)) {
        if ($walk === (int) $item_id) {
            return true;
        }

        $walk = (int) ($parents[$walk] ?? 0);
    }

    return false;
}

/**
 * An item and every item under it, as the menu item screen deletes them.
 * Pure.
 *
 * @param array $parents item id => parent id, the menu's items
 * @param int   $item_id
 * @return int[]
 */
function ws_ai_content_menu_branch($parents, $item_id)
{
    $ids = array((int) $item_id);
    $queue = array((int) $item_id);

    while (!empty($queue) && (count($ids) < 10000)) {
        $parent = array_shift($queue);

        foreach ($parents as $id => $of) {
            if (((int) $of === $parent) && !in_array((int) $id, $ids, true)) {
                $ids[] = (int) $id;
                $queue[] = (int) $id;
            }
        }
    }

    return $ids;
}

/**
 * What pg_short_link_read_request() reads for a link as it would stand: the
 * stored destination with the change's fields over it, the page named by
 * what it is to the destination (a catalog page for a group, a catalog
 * detail page for a product). Pure.
 *
 * @param array      $values
 * @param array|null $record the stored link
 * @return array
 */
function ws_ai_content_short_link_request($values, $record = null)
{
    $request = array();

    foreach (array('destination_type' => '', 'page_id' => 0, 'product_group_id' => 0, 'product_id' => 0, 'url' => '', 'file_id' => 0) as $name => $empty) {
        $request[$name] = array_key_exists($name, (array) $values) ? $values[$name] : (is_array($record) ? ($record[$name] ?? $empty) : $empty);
    }

    $request['tracking_code'] = array_key_exists('tracking_code', (array) $values) ? $values['tracking_code'] : (is_array($record) ? ($record['tracking_code'] ?? '') : '');

    if ($request['destination_type'] === 'product_group') {
        $request['catalog_page_id'] = $request['page_id'];
    }

    if ($request['destination_type'] === 'product') {
        $request['catalog_detail_page_id'] = $request['page_id'];
    }

    return $request;
}

/**
 * The first value a short link of this destination type would not keep: the
 * writer empties what the type does not use, so the change would be told as
 * applied with the link as it was. An empty value loses nothing. Pure.
 *
 * @param array  $values the values given
 * @param string $type   the destination type the link has afterwards
 * @return string the field, or ''
 */
function ws_ai_content_short_link_unkept($values, $type)
{
    $kept = array(
        'page'          => array('page_id', 'tracking_code'),
        'product_group' => array('page_id', 'product_group_id', 'tracking_code'),
        'product'       => array('page_id', 'product_id', 'tracking_code'),
        'url'           => array('url'),
        'file'          => array('file_id'),
    );

    foreach (array('page_id', 'product_group_id', 'product_id', 'url', 'file_id', 'tracking_code') as $name) {
        if (isset($kept[$type]) && !empty($values[$name]) && !in_array($name, $kept[$type], true)) {
            return $name;
        }
    }

    return '';
}

/**
 * Whether a folder may take this change: a name on a new or renamed one, a
 * parent on a new one, never the top folder, the Recycle Bin or the drafts
 * folder, and a delete only of an empty one. Pure.
 *
 * @param string     $action
 * @param array|null $record   the folder row
 * @param array      $values
 * @param int[]      $system   the Recycle Bin's and the drafts folder's ids
 * @param int        $contents folders, pages, files and returning drafts in it
 * @return string why not, or ''
 */
function ws_ai_content_folder_refusal($action, $record, $values, $system, $contents = 0)
{
    $system = array_map('intval', (array) $system);

    if (($action !== 'create') && !is_array($record)) {
        return lang('That folder could not be found.');
    }

    if (($action !== 'create') && (((int) $record['folder_parent'] === 0) || in_array((int) $record['folder_id'], $system, true))) {
        return lang('The top folder, the Recycle Bin and the drafts folder are kept by their own screens.');
    }

    if (($action !== 'delete') && array_key_exists('name', (array) $values) && (trim((string) $values['name']) === '')) {
        return lang('The folder must have a name.');
    }

    if ($action === 'create') {
        if ((int) ($values['parent_id'] ?? 0) <= 0) {
            return lang(array('string' => '{var:1} is required', 'vars' => array('parent_id')));
        }

        if (in_array((int) $values['parent_id'], $system, true)) {
            return lang('A folder in the Recycle Bin cannot be used here.');
        }
    }

    if (($action === 'delete') && ((int) $contents > 0)) {
        return lang('Please delete all folders, pages, and files in this folder before deleting this folder.');
    }

    return '';
}

/* ---------------------------------------------------------------------------
   Rights and checks
   --------------------------------------------------------------------------- */

/**
 * Whether the person may change a menu item of this menu: a manager or
 * above, or a user the menu is given to, as the menu item screens ask.
 *
 * @param array $viewer
 * @param int   $menu_id
 * @return bool
 */
function ws_ai_content_menu_access($viewer, $menu_id)
{
    $role = (int) ($viewer['role'] ?? 9);

    if ($role <= 2) {
        return true;
    }

    return ($role === 3) && ((int) $menu_id > 0)
        && in_array((int) $menu_id, array_map('intval', (array) get_items_user_can_edit('menus', (int) $viewer['id'])), true);
}

/**
 * ws_change_allowed() for this file's kinds: null for another kind.
 *
 * @param array  $viewer
 * @param string $type
 * @param int    $record_id
 * @return bool|null
 */
function ws_ai_content_allowed($viewer, $type, $record_id = 0)
{
    // A calendar, a booking (ai_agenda_kinds.php).
    $agenda = ws_ai_agenda_allowed($viewer, $type, $record_id);

    if ($agenda !== null) {
        return $agenda;
    }

    // A campaign, a contact group, an event location (ai_campaign_kinds.php).
    $campaign = ws_ai_campaign_allowed($viewer, $type, $record_id);

    if ($campaign !== null) {
        return $campaign;
    }

    // A glossary term, a translation update, a group's members
    // (ai_content_more_kinds.php).
    $more = ws_ai_cm_allowed($viewer, $type, $record_id);

    if ($more !== null) {
        return $more;
    }

    // The design's writes (ai_design_kinds.php).
    $design = ws_ai_dk_allowed($viewer, $type);

    if ($design !== null) {
        return $design;
    }

    $role = (int) ($viewer['role'] ?? 9);

    switch ($type) {
        case 'menu_item':
            if ((int) $record_id <= 0) {
                return $role <= 3;
            }

            return ws_ai_content_menu_access($viewer, (int) db_value("SELECT menu_id FROM menu_items WHERE id = '" . (int) $record_id . "'"));

        // The short links screen is a manager's.
        case 'short_link':
            return $role <= 2;

        case 'folder':
            return ((int) $record_id <= 0) || pg_folder_edit_access((int) $record_id, (int) $viewer['id'], $role);
    }

    return null;
}

/**
 * The short link helpers, kept with the file manager.
 */
function ws_ai_content_short_link_load()
{
    if (!function_exists('pg_short_link_read_request')) {
        require_once(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');
    }
}

/**
 * The columns a short link is written with, or the problem that stops it:
 * its name free across pages, files, folders and other links, its
 * destination as the file manager reads it, and its answer columns.
 *
 * @param array      $values
 * @param array|null $record
 * @return array columns, or error
 */
function ws_ai_content_short_link_columns($values, $record = null)
{
    ws_ai_content_short_link_load();
    $id = is_array($record) ? (int) $record['id'] : 0;
    $set = array();

    if (array_key_exists('name', (array) $values)) {
        if (is_array($record) && ((string) $record['name'] === '')) {
            return array('error' => lang('A link with a generated address has no name to change.'));
        }

        $name = pg_short_link_name_from_address((string) $values['name']);
        $problem = pg_short_link_name_problem($name);

        if ($problem !== '') {
            return array('error' => $problem);
        }

        $check = array('name' => $name);

        if ($id > 0) {
            $check += array('ignore_item_id' => $id, 'ignore_item_type' => 'short_link');
        }

        if (check_name_availability($check) == false) {
            return array('error' => lang('The name that you entered is already in use, so please enter a different name.'));
        }

        $set['name'] = $name;
    }

    $destination = array('destination_type', 'page_id', 'product_group_id', 'product_id', 'url', 'file_id', 'tracking_code');

    if (!is_array($record) || array_intersect($destination, array_keys((array) $values))) {
        $request = ws_ai_content_short_link_request((array) $values, $record);
        $unkept = ws_ai_content_short_link_unkept((array) $values, (string) $request['destination_type']);

        if ($unkept !== '') {
            return array('error' => lang(array('string' => 'A short link whose destination type is {var:1} does not use {var:2}. Give destination_type with it, or leave it out.',
                'vars' => array((string) $request['destination_type'], $unkept))));
        }

        $read = pg_short_link_read_request($request, null, $record);

        if (isset($read['error'])) {
            return array('error' => $read['message']);
        }

        // Every destination column is written, the ones this type does not
        // use emptied, as the Site API writes them.
        $set = array_merge($set, array('destination_type' => $read['type'], 'page_id' => (int) $read['page_id'],
            'product_group_id' => 0, 'product_id' => 0, 'url' => '', 'file_id' => 0, 'tracking_code' => (string) $read['tracking_code']), $read['columns']);
    }

    $name = $set['name'] ?? (is_array($record) ? (string) $record['name'] : '');
    $answer = pg_short_link_redirect_columns(
        array('id' => $id, 'name' => $name, 'destination_type' => $set['destination_type'] ?? (string) $record['destination_type'], 'url' => $set['url'] ?? (string) $record['url']),
        null, is_array($record) ? (int) ($record['redirect_code'] ?? 0) : 0);

    if ($answer['problem'] !== null) {
        return array('error' => (string) $answer['problem']['message']);
    }

    return $set + $answer['columns'];
}

/**
 * Folders, pages, files and drafts to be published back in a folder.
 *
 * @param int $id
 * @return int
 */
function ws_ai_content_folder_contents($id)
{
    $id = (int) $id;
    $count = (int) db_value("SELECT COUNT(*) FROM folder WHERE folder_parent = '" . $id . "'")
        + (int) db_value("SELECT COUNT(*) FROM page WHERE page_folder = '" . $id . "'")
        + (int) db_value("SELECT COUNT(*) FROM files WHERE folder = '" . $id . "'");
    $drafts = (function_exists('pg_page_draft_ready') && pg_page_draft_ready()) ? (int) pg_page_draft_folder_id() : 0;

    if ($drafts > 0) {
        $count += (int) db_value("SELECT COUNT(*) FROM page_drafts
            INNER JOIN page ON page.page_id = page_drafts.page_id
            WHERE page_drafts.folder_id = '" . $id . "' AND page.page_folder = '" . $drafts . "'");
    }

    return $count;
}

/**
 * Why a folder the Workspace keeps files in, or one that holds such a
 * folder, is not deleted; '' for any other (includes/explorer/recycle_bin.php).
 *
 * @param int   $id
 * @param array $viewer
 * @return string
 */
function ws_ai_content_folder_workspace_refusal($id, $viewer)
{
    if (!function_exists('pg_recycle_workspace_refusal')) {
        require_once(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');
    }

    return pg_recycle_workspace_refusal((int) $id, array('id' => (int) ($viewer['id'] ?? 0)));
}

/**
 * The Recycle Bin's folders and the drafts folder.
 *
 * @return int[]
 */
function ws_ai_content_system_folders()
{
    $ids = array_map('intval', (array) pg_recycle_bin_folder_ids());

    if (function_exists('pg_page_draft_ready') && pg_page_draft_ready()) {
        $ids[] = (int) pg_page_draft_folder_id();
    }

    return array_values(array_filter($ids));
}

/**
 * ws_change_check() for this file's kinds: asked when the change is
 * proposed and again when it is applied.
 *
 * @param array      $viewer
 * @param string     $type
 * @param string     $action
 * @param array|null $record
 * @param array      $values
 * @return string why not, or ''
 */
function ws_ai_content_check($viewer, $type, $action, $record, $values)
{
    $values = (array) $values;

    if (($action === 'create') && array_key_exists('name', $values) === false) {
        return lang(array('string' => '{var:1} is required', 'vars' => array('name')));
    }

    if ($type === 'menu_item') {
        $menu_id = ($action === 'create') ? (int) ($values['menu_id'] ?? 0) : (int) ($record['menu_id'] ?? 0);

        if (($action !== 'create') && !is_array($record)) {
            return lang('Record not found.');
        }

        if (($menu_id <= 0) || !db_value("SELECT id FROM menus WHERE id = '" . $menu_id . "'")) {
            return lang('Record not found.');
        }

        if (!ws_ai_content_menu_access($viewer, $menu_id)) {
            return lang('Access denied.');
        }

        if ($action === 'delete') {
            return '';
        }

        if (array_key_exists('name', $values) && (trim((string) $values['name']) === '')) {
            return lang('Name is required.');
        }

        $link = ws_ai_content_menu_link($values);

        if (isset($link['error'])) {
            return $link['error'];
        }

        if (!empty($link['link_page_id'])) {
            $page = db_item("SELECT page_folder FROM page WHERE page_id = '" . (int) $link['link_page_id'] . "'");

            if (!is_array($page)) {
                return lang('There is no page with that id.');
            }

            if (in_array((int) $page['page_folder'], array_map('intval', (array) pg_recycle_bin_folder_ids()), true)
                || (pg_page_draft_ready() && pg_page_is_draft($page['page_folder']))) {
                return lang('The page is in the Recycle Bin or is a draft, so it is not on the site.');
            }
        }

        if (!empty($link['link_url'])) {
            require_once(PG_FUNCTIONS_DIR . '/includes/forms/menu_item_form.php');
            $problem = pg_menu_item_url_problem($link['link_url']);

            if ($problem !== '') {
                return $problem;
            }
        }

        $parent = (int) ($values['parent_id'] ?? 0);

        if ($parent > 0) {
            $parents = array();

            foreach ((array) db_items("SELECT id, parent_id FROM menu_items WHERE menu_id = '" . $menu_id . "'") as $item) {
                $parents[(int) $item['id']] = (int) $item['parent_id'];
            }

            if (!isset($parents[$parent])) {
                return lang('The parent is no item of this menu.');
            }

            if (($action === 'update') && ws_ai_content_menu_under_itself($parents, (int) $record['id'], $parent)) {
                return lang('An item cannot be moved under itself or an item under it.');
            }
        }

        return '';
    }

    if ($type === 'short_link') {
        if ((int) ($viewer['role'] ?? 9) > 2) {
            return lang('Access denied.');
        }

        // A guest's way into the Workspace is made and ended there: the
        // short links screen and the Site API do not reach it either.
        if (($action !== 'create') && (!is_array($record) || !empty($record['recycled'])
            || ((string) ($record['destination_type'] ?? '') === 'workspace_guest'))) {
            return lang('Record not found.');
        }

        if ($action === 'delete') {
            return '';
        }

        if (($action === 'create') && (trim((string) $values['name']) === '')) {
            return lang('Name is required.');
        }

        $columns = ws_ai_content_short_link_columns($values, ($action === 'create') ? null : $record);

        return isset($columns['error']) ? (string) $columns['error'] : '';
    }

    if ($type === 'folder') {
        if (($action === 'delete') && is_array($record)) {
            $workspace_refusal = ws_ai_content_folder_workspace_refusal((int) $record['folder_id'], $viewer);

            if ($workspace_refusal !== '') {
                return $workspace_refusal;
            }
        }

        $contents = (($action === 'delete') && is_array($record)) ? ws_ai_content_folder_contents((int) $record['folder_id']) : 0;
        $refusal = ws_ai_content_folder_refusal($action, $record, $values, ws_ai_content_system_folders(), $contents);

        if ($refusal !== '') {
            return $refusal;
        }

        $parent = ($action === 'create') ? (int) $values['parent_id'] : (int) $record['folder_parent'];

        if (!db_value("SELECT folder_id FROM folder WHERE folder_id = '" . $parent . "'")) {
            return lang('There is no folder with that id.');
        }

        if (!pg_folder_edit_access($parent, (int) $viewer['id'], (int) $viewer['role'])
            || (($action !== 'create') && !pg_folder_edit_access((int) $record['folder_id'], (int) $viewer['id'], (int) $viewer['role']))) {
            return lang('Access denied.');
        }

        if (($action !== 'delete') && array_key_exists('name', $values)
            && pg_folder_name_in_use($parent, (string) $values['name'], is_array($record) ? (int) $record['folder_id'] : 0)) {
            return lang('That name is already in use. Please choose a different name.');
        }
    }

    return '';
}

/**
 * A menu item's or a short link's fields that are read by code: whether an
 * item opens a new window.
 *
 * @param string $type
 * @param array  $row
 * @return array
 */
function ws_ai_content_record_of($type, $row)
{
    if ($type === 'menu_item') {
        $row['__new_window'] = ((string) ($row['link_target'] ?? '') === 'New Window') ? 1 : 0;
    }

    return ws_ai_dk_record_of($type, ws_ai_cm_record_of($type, $row));
}

/* ---------------------------------------------------------------------------
   Writers
   --------------------------------------------------------------------------- */

/**
 * One level of a menu numbered 1, 2, 3..., $last put at its end.
 *
 * @param int $menu_id
 * @param int $parent_id
 * @param int $user_id   who changed the menu
 * @param int $last
 */
function ws_ai_content_menu_renumber($menu_id, $parent_id, $user_id, $last = 0)
{
    $ids = array_map('intval', (array) db_values("SELECT id FROM menu_items
        WHERE menu_id = '" . (int) $menu_id . "' AND parent_id = '" . (int) $parent_id . "'
        ORDER BY sort_order ASC, id ASC"));

    if ((int) $last > 0) {
        $ids = array_values(array_diff($ids, array((int) $last)));
        $ids[] = (int) $last;
    }

    foreach ($ids as $i => $id) {
        db("UPDATE menu_items SET sort_order = '" . ($i + 1) . "' WHERE id = '" . $id . "'");
    }

    db("UPDATE menus SET last_modified_user_id = '" . (int) $user_id . "', last_modified_timestamp = UNIX_TIMESTAMP()
        WHERE id = '" . (int) $menu_id . "'");
}

/**
 * A menu item made, changed or deleted as the menu item screens and
 * POST /menus/{id}/items do it.
 *
 * @param array      $viewer
 * @param string     $action
 * @param array|null $record
 * @param array      $values
 * @return array ok, error, id
 */
function ws_change_write_menu_item($viewer, $action, $record, $values)
{
    $user_id = (int) $viewer['id'];

    if ($action === 'create') {
        $menu_id = (int) $values['menu_id'];
        $parent_id = (int) ($values['parent_id'] ?? 0);
        $link = array_merge(array('link_page_id' => 0, 'link_url' => ''), ws_ai_content_menu_link($values));

        db("INSERT INTO menu_items (menu_id, parent_id, name, sort_order, link_page_id, link_url, link_target,
                security, class, created_user_id, created_timestamp, last_modified_user_id, last_modified_timestamp)
            VALUES ('" . $menu_id . "', '" . $parent_id . "', '" . e(trim((string) $values['name'])) . "', '0',
                '" . (int) $link['link_page_id'] . "', '" . e((string) $link['link_url']) . "',
                '" . (!empty($values['new_window']) ? 'New Window' : 'Same Window') . "', '0', '',
                '" . $user_id . "', UNIX_TIMESTAMP(), '" . $user_id . "', UNIX_TIMESTAMP())");
        $id = (int) mysqli_insert_id(db::$con);

        if ($id <= 0) {
            return array('ok' => false, 'error' => lang('The menu item could not be saved.'), 'id' => 0);
        }

        ws_ai_content_menu_renumber($menu_id, $parent_id, $user_id, $id);
        // The menu's names in the languages that translate on save.
        pg_tr_owner_auto_saved('menu', $menu_id, $user_id);
        ws_change_log(lang(array('string' => 'Menu item ({var:1}) was created in the Workspace.', 'vars' => array(trim((string) $values['name'])))));

        return array('ok' => true, 'error' => '', 'id' => $id);
    }

    $id = is_array($record) ? (int) $record['id'] : 0;

    if ($id <= 0) {
        return array('ok' => false, 'error' => lang('Record not found.'), 'id' => 0);
    }

    $menu_id = (int) $record['menu_id'];

    if ($action === 'delete') {
        $parents = array();

        foreach ((array) db_items("SELECT id, parent_id FROM menu_items WHERE menu_id = '" . $menu_id . "'") as $item) {
            $parents[(int) $item['id']] = (int) $item['parent_id'];
        }

        db("DELETE FROM menu_items WHERE id IN (" . implode(',', ws_ai_content_menu_branch($parents, $id)) . ")");
        ws_ai_content_menu_renumber($menu_id, (int) $record['parent_id'], $user_id);
        ws_change_log(lang(array('string' => 'Menu item ({var:1}) was deleted in the Workspace.', 'vars' => array((string) $record['name']))));

        return array('ok' => true, 'error' => '', 'id' => $id);
    }

    $set = ws_ai_content_menu_link($values);

    if (isset($values['name'])) {
        $set['name'] = trim((string) $values['name']);
    }

    if (isset($values['new_window'])) {
        $set['link_target'] = !empty($values['new_window']) ? 'New Window' : 'Same Window';
    }

    $old_parent = (int) $record['parent_id'];
    $parent_id = isset($values['parent_id']) ? (int) $values['parent_id'] : $old_parent;

    if ($parent_id !== $old_parent) {
        $set['parent_id'] = $parent_id;
    }

    $sql = array();

    foreach ($set as $column => $value) {
        $sql[] = $column . " = '" . e((string) $value) . "'";
    }

    if (!empty($sql)) {
        db("UPDATE menu_items SET " . implode(', ', $sql) . ", last_modified_user_id = '" . $user_id . "', last_modified_timestamp = UNIX_TIMESTAMP()
            WHERE id = '" . $id . "'");
    }

    // A new parent puts the item last there, and closes the gap it left.
    if ($parent_id !== $old_parent) {
        ws_ai_content_menu_renumber($menu_id, $parent_id, $user_id, $id);
    }

    ws_ai_content_menu_renumber($menu_id, $old_parent, $user_id);
    pg_tr_owner_auto_saved('menu', $menu_id, $user_id);
    ws_change_log(lang(array('string' => 'Menu item ({var:1}) was modified in the Workspace.', 'vars' => array($set['name'] ?? (string) $record['name']))));

    return array('ok' => true, 'error' => '', 'id' => $id);
}

/**
 * A short link made, changed, or sent to the Recycle Bin (deleted where the
 * site has none), as the short links screen and POST /short-links do it.
 *
 * @param array      $viewer
 * @param string     $action
 * @param array|null $record
 * @param array      $values
 * @return array ok, error, id
 */
function ws_change_write_short_link($viewer, $action, $record, $values)
{
    ws_ai_content_short_link_load();
    $user_id = (int) $viewer['id'];
    $id = is_array($record) ? (int) $record['id'] : 0;

    if ($action === 'delete') {
        if ($id <= 0) {
            return array('ok' => false, 'error' => lang('Record not found.'), 'id' => 0);
        }

        if (pg_short_link_recycle_ready()) {
            db("UPDATE short_links SET recycled = '1' WHERE id = '" . $id . "'");
            db("DELETE FROM recycle_bin WHERE (item_type = 'short_link') AND (item_id = '" . $id . "')");
            db("INSERT INTO recycle_bin (item_type, item_id, original_parent_id, deleted_at, deleted_by)
                VALUES ('short_link', '" . $id . "', '0', UNIX_TIMESTAMP(), '" . $user_id . "')");
            ws_change_log(lang(array('string' => 'Short link ({var:1}) was moved to the Recycle Bin in the Workspace.', 'vars' => array((string) $record['name']))));

            return array('ok' => true, 'error' => '', 'id' => $id, 'binned' => true);
        }

        db("DELETE FROM short_links WHERE id = '" . $id . "' LIMIT 1");
        ws_change_log(lang(array('string' => 'Short link ({var:1}) was deleted in the Workspace.', 'vars' => array((string) $record['name']))));

        return array('ok' => true, 'error' => '', 'id' => $id);
    }

    // Read again at the write: the name may have been taken in between.
    $set = ws_ai_content_short_link_columns((array) $values, ($action === 'create') ? null : $record);

    if (isset($set['error'])) {
        return array('ok' => false, 'error' => (string) $set['error'], 'id' => $id);
    }

    if (($action === 'create') && pg_short_link_modes_ready()) {
        $set += array('link_mode' => 'permanent', 'expires_at' => 0);
    }

    $columns = array();

    foreach ($set as $column => $value) {
        $columns[] = $column . " = '" . e((string) $value) . "'";
    }

    if ($action === 'create') {
        db("INSERT INTO short_links SET " . implode(', ', $columns) . ",
            created_user_id = '" . $user_id . "', created_timestamp = UNIX_TIMESTAMP(),
            last_modified_user_id = '" . $user_id . "', last_modified_timestamp = UNIX_TIMESTAMP()");
        $id = (int) mysqli_insert_id(db::$con);

        if ($id <= 0) {
            return array('ok' => false, 'error' => lang('The short link could not be saved.'), 'id' => 0);
        }

        ws_change_log(lang(array('string' => 'Short link ({var:1}) was created in the Workspace.', 'vars' => array((string) $set['name']))));

        return array('ok' => true, 'error' => '', 'id' => $id);
    }

    if (!empty($columns)) {
        db("UPDATE short_links SET " . implode(', ', $columns) . ",
                last_modified_user_id = '" . $user_id . "', last_modified_timestamp = UNIX_TIMESTAMP()
            WHERE id = '" . $id . "'");
    }

    ws_change_log(lang(array('string' => 'Short link ({var:1}) was modified in the Workspace.', 'vars' => array($set['name'] ?? (string) $record['name']))));

    return array('ok' => true, 'error' => '', 'id' => $id);
}

/**
 * A folder made under its parent (its access inherited), renamed, or
 * deleted while empty, as the file manager and POST /folders do it.
 *
 * @param array      $viewer
 * @param string     $action
 * @param array|null $record
 * @param array      $values
 * @return array ok, error, id
 */
function ws_change_write_folder($viewer, $action, $record, $values)
{
    $user_id = (int) $viewer['id'];

    if ($action === 'create') {
        $parent_id = (int) $values['parent_id'];
        $name = trim((string) $values['name']);
        $level = (int) db_value("SELECT folder_level FROM folder WHERE folder_id = '" . $parent_id . "'") + 1;

        db("INSERT INTO folder (folder_name, folder_parent, folder_level, folder_order, folder_access_control_type,
                folder_archived, folder_style, mobile_style_id, folder_timestamp, folder_user)
            VALUES ('" . e($name) . "', '" . $parent_id . "', '" . $level . "', '0', '', '0', '0', '0', UNIX_TIMESTAMP(), '" . $user_id . "')");
        $id = (int) mysqli_insert_id(db::$con);

        if ($id <= 0) {
            return array('ok' => false, 'error' => lang('The folder could not be saved.'), 'id' => 0);
        }

        ws_change_log(lang(array('string' => 'Folder ({var:1}) was created in the Workspace.', 'vars' => array($name))));
        pg_tr_owner_auto_saved('gallery_album', $id, $user_id);

        return array('ok' => true, 'error' => '', 'id' => $id);
    }

    $id = is_array($record) ? (int) $record['folder_id'] : 0;

    if ($id <= 0) {
        return array('ok' => false, 'error' => lang('That folder could not be found.'), 'id' => 0);
    }

    if ($action === 'delete') {
        // Checked again here: the folder may have become a channel's or a
        // page may have been put in it since.
        $workspace_refusal = ws_ai_content_folder_workspace_refusal($id, $viewer);

        if ($workspace_refusal !== '') {
            return array('ok' => false, 'error' => $workspace_refusal, 'id' => $id);
        }

        if (ws_ai_content_folder_contents($id) > 0) {
            return array('ok' => false, 'error' => lang('Please delete all folders, pages, and files in this folder before deleting this folder.'), 'id' => $id);
        }

        db("DELETE FROM aclfolder WHERE aclfolder_folder = '" . $id . "'");
        db("DELETE FROM folder WHERE folder_id = '" . $id . "' LIMIT 1");
        ws_change_log(lang(array('string' => 'Folder ({var:1}) was deleted in the Workspace.', 'vars' => array((string) $record['folder_name']))));

        return array('ok' => true, 'error' => '', 'id' => $id);
    }

    if (isset($values['name'])) {
        db("UPDATE folder SET folder_name = '" . e(trim((string) $values['name'])) . "', folder_timestamp = UNIX_TIMESTAMP(), folder_user = '" . $user_id . "'
            WHERE folder_id = '" . $id . "'");
        pg_tr_owner_auto_saved('gallery_album', $id, $user_id);
    }

    ws_change_log(lang(array('string' => 'Folder ({var:1}) was modified in the Workspace.', 'vars' => array(trim((string) ($values['name'] ?? $record['folder_name']))))));

    return array('ok' => true, 'error' => '', 'id' => $id);
}

/* ---------------------------------------------------------------------------
   Reading: search_records and read_record (record_ai_site.php)
   --------------------------------------------------------------------------- */

/**
 * The kinds search_records reads of this file, so the ids it gives are
 * taken by propose_change. Pure.
 *
 * @return array kind => label, scope
 */
function ws_ai_content_read_kinds()
{
    return array(
        'menu_item'  => array('label' => 'Menu items', 'scope' => 'pages:read'),
        'short_link' => array('label' => 'Short links', 'scope' => 'pages:read'),
        'folder'     => array('label' => 'Folders', 'scope' => 'pages:read'),
    ) + ws_ai_agenda_read_kinds() + ws_ai_campaign_read_kinds() + ws_ai_cm_read_kinds() + ws_ai_dk_read_kinds();
}

/**
 * Whether the person may read a kind of this file in the panel: menus from
 * the user role (their menus), short links and folders from the manager
 * role up (a folder of their own is read through the file manager); a
 * calendar or a booking as ws_ai_agenda_read_right() says, a contact group
 * or an event location as ws_ai_campaign_read_right() does, a glossary term
 * from the manager role up.
 *
 * @param array  $viewer
 * @param string $kind
 * @return bool
 */
function ws_ai_content_read_right($viewer, $kind)
{
    if (isset(ws_ai_agenda_read_kinds()[$kind])) {
        return ws_ai_agenda_read_right($viewer, $kind);
    }

    if (isset(ws_ai_campaign_read_kinds()[$kind])) {
        return ws_ai_campaign_read_right($viewer, $kind);
    }

    if (isset(ws_ai_dk_read_kinds()[$kind])) {
        return pg_page_bundle_user_may($viewer);
    }

    $role = (int) ($viewer['role'] ?? 9);

    return ($kind === 'menu_item') ? ($role <= 3) : ($role <= 2);
}

/**
 * The menu items a person reaches, as a condition of the query: every one
 * below the user role, else those of the menus given to them (the rule of
 * ws_ai_content_menu_access()). Pure.
 *
 * @param array $viewer
 * @return string SQL starting with AND, or ''
 */
function ws_ai_content_menu_reach_sql($viewer)
{
    return ((int) ($viewer['role'] ?? 9) < 3) ? ''
        : " AND mi.menu_id IN (SELECT menu_id FROM users_menus_xref WHERE user_id = '" . (int) ($viewer['id'] ?? 0) . "')";
}

/**
 * The folders a person may edit, as a condition of the query: every one
 * below the user role, else those named (the rule of
 * pg_folder_edit_access()). Pure.
 *
 * @param array $viewer
 * @param array $folder_ids get_folders_that_user_has_access_to(): the folders
 *                          given to the person and every folder below them
 * @return string SQL starting with AND, or ''
 */
function ws_ai_content_folder_reach_sql($viewer, $folder_ids)
{
    if ((int) ($viewer['role'] ?? 9) < 3) {
        return '';
    }

    $ids = array_unique(array_filter(array_map('intval', (array) $folder_ids)));

    return empty($ids) ? ' AND 1 = 0' : ' AND folder_id IN (' . implode(',', $ids) . ')';
}

/**
 * Rows of a kind by a number (the id) or a word of the name, newest first,
 * each marked read. The person's reach is part of the query, so its limit
 * counts only rows they may change.
 *
 * @param array  $viewer
 * @param array  $state by reference
 * @param string $kind
 * @param string $try
 * @param int    $id    one row by id
 * @return array[]
 */
function ws_ai_content_rows($viewer, &$state, $kind, $try, $id = 0)
{
    $try = trim((string) $try);
    $like = e(escape_like($try));

    if (isset(ws_ai_agenda_read_kinds()[$kind])) {
        $rows = ws_ai_agenda_rows($viewer, $kind, $try, (int) $id, WS_AI_CONTENT_MAX);
    } elseif (isset(ws_ai_campaign_read_kinds()[$kind])) {
        $rows = ws_ai_campaign_rows($viewer, $kind, $try, (int) $id, WS_AI_CONTENT_MAX);
    } elseif ($kind === 'glossary_term') {
        $rows = ws_ai_cm_rows($try, (int) $id, WS_AI_CONTENT_MAX);
    } elseif (isset(ws_ai_dk_read_kinds()[$kind])) {
        $rows = ws_ai_dk_rows($viewer, $kind, $try, (int) $id, WS_AI_CONTENT_MAX);
    } elseif ($kind === 'menu_item') {
        $where = ($id > 0) ? "mi.id = '" . (int) $id . "'" : (ctype_digit($try) ? "(mi.id = '" . (int) $try . "' OR mi.menu_id = '" . (int) $try . "')"
            : (($try !== '') ? "(mi.name LIKE '%" . $like . "%' OR m.name LIKE '%" . $like . "%')" : '1 = 1'));
        $rows = (array) db_items("SELECT mi.id, mi.menu_id, m.name AS menu, mi.parent_id, mi.name, mi.link_page_id AS page_id, mi.link_url AS url, mi.link_target" . ws_ai_changed_sql('menu_items', 'mi') . "
            FROM menu_items mi JOIN menus m ON m.id = mi.menu_id WHERE " . $where . ws_ai_content_menu_reach_sql($viewer) . " ORDER BY mi.id DESC LIMIT " . (int) WS_AI_CONTENT_MAX);
    } elseif ($kind === 'short_link') {
        $recycled = function_exists('pg_schema_has') && pg_schema_has('short_links', 'recycled') ? ' AND recycled = 0' : '';
        $where = (($id > 0) ? "id = '" . (int) $id . "'" : (ctype_digit($try) ? "id = '" . (int) $try . "'"
            : (($try !== '') ? "(name LIKE '%" . $like . "%' OR url LIKE '%" . $like . "%')" : '1 = 1')))
            . " AND destination_type <> 'workspace_guest'";
        $rows = (array) db_items("SELECT id, name, destination_type, page_id, product_group_id, product_id, url, " . (pg_schema_has('short_links', 'file_id') ? 'file_id' : '0 AS file_id') . ", tracking_code" . ws_ai_changed_sql('short_links') . "
            FROM short_links WHERE " . $where . $recycled . " ORDER BY id DESC LIMIT " . (int) WS_AI_CONTENT_MAX);
    } else {
        $where = ($id > 0) ? "folder_id = '" . (int) $id . "'" : (ctype_digit($try) ? "folder_id = '" . (int) $try . "'"
            : (($try !== '') ? "folder_name LIKE '%" . $like . "%'" : '1 = 1'));
        $system = ws_ai_content_system_folders();
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/folder_hidden.php');
        $own = ((int) ($viewer['role'] ?? 9) < 3) ? array() : get_folders_that_user_has_access_to((int) $viewer['id']);
        $rows = (array) db_items("SELECT folder_id AS id, folder_name AS name, folder_parent AS parent_id, folder_access_control_type AS access" . ws_ai_changed_sql('folder', '', 'folder_id') . "
            FROM folder WHERE " . $where . (empty($system) ? '' : " AND folder_id NOT IN (" . implode(',', $system) . ")")
            . ws_ai_content_folder_reach_sql($viewer, $own) . pg_folders_hidden_sql('folder_id', $viewer) . " ORDER BY folder_id DESC LIMIT " . (int) WS_AI_CONTENT_MAX);
    }

    $out = array();

    foreach ($rows as $row) {
        $line = array('type' => $kind) + $row;

        if ($kind === 'menu_item') {
            $line['new_window'] = ((string) $row['link_target'] === 'New Window');
            unset($line['link_target']);
        }

        $out[] = ($id > 0) ? ws_ai_changed_line($line) : array_diff_key($line, ws_ai_changed_of($line));
        ws_ai_seen_record($state, $kind, (int) $row['id']);

        // A group's members are changed under the group's own id.
        if ($kind === 'contact_group') {
            ws_ai_seen_record($state, 'group_members', (int) $row['id']);
        }

        // An earlier version is put back under the page's own id.
        if ($kind === 'page_restore') {
            ws_ai_seen_record($state, 'page', (int) $row['id']);
        }
    }

    return $out;
}

/**
 * search_records for a kind of this file.
 *
 * @param array    $viewer
 * @param array    $state by reference
 * @param string   $kind
 * @param string[] $tries
 * @return array
 */
function ws_ai_content_search($viewer, &$state, $kind, $tries)
{
    $tries = empty($tries) ? array('') : array_values(array_map('strval', (array) $tries));
    $found = array();
    $matched = $tries[0];

    foreach ($tries as $try) {
        $found = ws_ai_content_rows($viewer, $state, $kind, $try);

        if (!empty($found)) {
            $matched = $try;
            break;
        }
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_search_counts.php');

    $told = array();

    // A menu no page draws, and where the links visitors see come from.
    if ($kind === 'menu_item') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_menu_use.php');
        $told = ws_ai_menu_use_told($viewer, $told, $found, 'menu_id', 'menu', $tries);
    }

    return $told + array('results' => $found) + ws_search_count_told(count($found), count($found) < WS_AI_CONTENT_MAX) + array('matched' => $matched,
        'note' => empty($found) ? 'Nothing matched. Try one shorter word, a number, or an empty query for the newest.'
            : 'At most ' . WS_AI_CONTENT_MAX . ', the newest first.' . (($kind === 'design') ? '' : ' Change one with propose_change (type ' . $kind . ').'));
}

/**
 * read_record for a kind of this file.
 *
 * @param array  $viewer
 * @param array  $state by reference
 * @param string $kind
 * @param int    $id
 * @return array
 */
function ws_ai_content_read($viewer, &$state, $kind, $id)
{
    $found = ((int) $id > 0) ? ws_ai_content_rows($viewer, $state, $kind, '', (int) $id) : array();

    if ($found && ($kind === 'menu_item')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_menu_use.php');
        $told = ws_ai_menu_use_told($viewer, array(), $found, 'menu_id', 'menu', array((string) $found[0]['name']));

        return $found[0] + $told;
    }

    return empty($found) ? array('error' => 'There is no such record, or the person who asked may not change it.') : $found[0];
}

// The calendars, the bookings and the submitted forms proposed the same way.
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_agenda_kinds.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_booking_room_kinds.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_calendar_day.php');

// The campaigns, contact groups and event locations proposed the same way.
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_campaign_kinds.php');

// The glossary terms, translation updates and contact group members proposed
// the same way.
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_content_more_kinds.php');

// The design's writes: an earlier version of a page, a release bundle, a
// page's times, ads, auto dialogs and common regions.
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_design_kinds.php');

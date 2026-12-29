<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the parts of a page a proposal changes beyond its details: its
 * address, its folder, the search engine fields past noindex (nofollow, the
 * canonical address, noarchive, the snippet's length) and its page and mobile
 * styles. The fields are listed with the page kind in ws_change_types()
 * (changes.php); this file reads, checks, shows and writes them the way Edit
 * Page does (edit_page.php):
 *
 * - The address is cleaned by pg_page_form_clean_name() and must be free. The
 *   old address always stays as a redirect to the page
 *   (pg_short_link_page_renamed()); nobody is asked, since a proposal has no
 *   box to untick.
 * - The folder is checked by pg_page_form_folder_errors() and the
 *   destination's edit right, and by the external API's page update rule: a
 *   move keeps or narrows who may open the page, never widens it
 *   (api_page_move_target()). A draft stays in the Drafts folder: its folder
 *   is where Publish puts it (page_drafts), as on the screen.
 * - The styles are a manager's or above, checked by
 *   pg_page_form_style_errors(); a page of a visual design keeps its style.
 * - The page's own share picture by change_picture.php.
 * - The canonical address and the snippet length by
 *   pg_page_canonical_url_check() and pg_page_max_snippet_check(); nofollow
 *   only on a page closed to search engines.
 *
 * A page in the Recycle Bin is not changed here: its address is parked there
 * (pg_recycle_park_name()).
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
 * The fields of the page kind this file reads, checks and writes.
 *
 * @return string[]
 */
function ws_page_reach_names()
{
    return array('address', 'folder_id', 'nofollow', 'canonical_url', 'noarchive', 'max_snippet', 'style', 'mobile_style', 'share_image');
}

/**
 * Loads the page screen's checks (pg_page_form_*()).
 */
function ws_page_reach_load()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/forms/page_form.php');
}

/**
 * A proposed address as the page screen saves a name: trimmed and cleaned
 * by pg_page_form_clean_name(). What the screen refuses (an empty name, a
 * too long one, a slash in a catalog page's name) is refused by
 * ws_page_reach_check(), which knows the page's type.
 *
 * @param mixed $value
 * @return string|null null for a value that is no text
 */
function ws_page_reach_address_value($value)
{
    if (!is_scalar($value) || is_bool($value)) {
        return null;
    }

    ws_page_reach_load();

    return pg_page_form_clean_name(trim((string) $value), 'standard')['name'];
}

/**
 * The page row with the folder a change reads: a draft's is the folder
 * Publish puts it in, as the page screen shows it.
 *
 * @param array $row the page row
 * @return array
 */
function ws_page_reach_record($row)
{
    $folder = (int) ($row['page_folder'] ?? 0);

    $row['__page_folder'] = (function_exists('pg_page_is_draft') && pg_page_is_draft($folder))
        ? (int) pg_page_draft_publish_folder((int) ($row['page_id'] ?? 0))
        : $folder;
    $row['__share_image'] = ws_cp_page_picture($row['page_meta_tags'] ?? '');

    return $row;
}

/**
 * Whether moving a page from one folder's access to another's serves it to
 * more people: a looser access type, or an account that opens the target
 * but not the source (api_folder_access_widens(),
 * api_folder_viewers_widen()). Pure.
 *
 * @param string     $before         the source's effective access type
 * @param string     $after          the target's
 * @param array|null $before_viewers user id => last day, null for an open type
 * @param array|null $after_viewers
 * @return string '' when it keeps or narrows, 'type' or 'viewers' when it widens
 */
function ws_page_reach_access_widens($before, $after, $before_viewers, $after_viewers)
{
    ws_page_reach_api_folders();

    if (api_folder_access_widens((string) $before, (string) $after)) {
        return 'type';
    }

    return api_folder_viewers_widen($before_viewers, $after_viewers) ? 'viewers' : '';
}

/**
 * Loads the external API's folder rules, whose pure functions are shared.
 */
function ws_page_reach_api_folders()
{
    if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {
        define('PG_API_PANEL', true);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/folders.php');
}

/**
 * A folder's effective access type and the accounts that open it, read the
 * way api_folder_viewers() reads them (the API's db helpers are not loaded
 * outside it).
 *
 * @param int $folder_id
 * @return array type, viewers (null for an open type)
 */
function ws_page_reach_folder_access($folder_id)
{
    static $tree = null;
    static $acl = null;
    static $members = null;

    ws_page_reach_api_folders();

    if ($tree === null) {
        $tree = array();

        foreach ((array) db_items("SELECT folder_id, folder_parent, folder_access_control_type FROM folder") as $row) {
            $tree[(int) $row['folder_id']] = array('parent' => (int) $row['folder_parent'], 'access' => (string) $row['folder_access_control_type']);
        }
    }

    $type = api_folder_access_walk($tree, $folder_id, array(), api_folder_bin_ids());

    if (!in_array($type, array('private', 'membership'), true)) {
        return array('type' => $type, 'viewers' => null);
    }

    // Roles above the user role read every private folder, so only the user
    // role's rows decide (api_folder_acl()).
    if ($acl === null) {
        $acl = array();

        foreach ((array) db_items("SELECT aclfolder.aclfolder_folder, aclfolder.aclfolder_user, aclfolder.aclfolder_rights, aclfolder.expiration_date
            FROM aclfolder
            INNER JOIN user ON user.user_id = aclfolder.aclfolder_user
            WHERE user.user_role >= 3") as $row) {
            $acl[(int) $row['aclfolder_folder']][(int) $row['aclfolder_user']] = array('rights' => (int) $row['aclfolder_rights'], 'expires' => (string) $row['expiration_date']);
        }
    }

    // The members whose membership runs (api_folder_members()).
    if (($members === null) && ($type === 'membership')) {
        $members = array();

        foreach ((array) db_items("SELECT user.user_id, contacts.expiration_date
            FROM user
            INNER JOIN contacts ON contacts.id = user.user_contact
            WHERE user.user_role >= 3 AND contacts.member_id != ''") as $row) {
            $until = (string) $row['expiration_date'];
            $members[(int) $row['user_id']] = (($until === '') || ($until === '0000-00-00')) ? '9999-12-31' : $until;
        }
    }

    return array('type' => $type, 'viewers' => api_folder_viewers_walk($tree, $acl, (array) $members, $folder_id, date('Y-m-d')));
}

/**
 * Who may open a page served under an access type, as the card says it
 * under the folder. Pure.
 *
 * @param string $type
 * @return string
 */
function ws_page_reach_access_text($type)
{
    switch ((string) $type) {
        case 'public':
            return lang('Anyone may open it');
        case 'guest':
            return lang('Anyone may open it, signed in or as a guest');
        case 'registration':
            return lang('Anyone with an account may open it');
        case 'membership':
            return lang('Only members and the folder\'s editors may open it');
        case 'private':
            return lang('Only the people given access may open it');
    }

    return '';
}

/**
 * What a change of this file's fields must satisfy, for the person who would
 * apply it.
 *
 * @param array $viewer
 * @param array $record the page row (ws_change_record())
 * @param array $values field => new value
 * @return string why not, or ''
 */
function ws_page_reach_check($viewer, $record, $values)
{
    $asked = array_intersect(array_keys($values), ws_page_reach_names());

    if (empty($asked)) {
        return '';
    }

    ws_page_reach_load();

    if (ws_change_recycle_ready() && pg_recycle_is_inside($record['page_folder'])) {
        return lang('This page is in the Recycle Bin.');
    }

    $page_id = (int) $record['page_id'];
    $page_name = (string) $record['page_name'];

    if (array_key_exists('address', $values)) {
        $clean = pg_page_form_clean_name((string) $values['address'], (string) $record['page_type']);

        if ($clean['error'] !== '') {
            return $clean['error'];
        }

        if (($clean['name'] !== $page_name) && !check_name_availability(array('name' => $clean['name'], 'ignore_item_id' => $page_id, 'ignore_item_type' => 'page', 'ignore_redirects_to_page' => $page_id))) {
            return lang('The page name that you entered is already in use. Please enter a different page name.');
        }
    }

    if (array_key_exists('folder_id', $values)) {
        $refusal = ws_page_reach_folder_check($viewer, $record, (int) $values['folder_id']);

        if ($refusal !== '') {
            return $refusal;
        }
    }

    if (array_key_exists('style', $values) || array_key_exists('mobile_style', $values)) {
        if ((int) $viewer['role'] >= 3) {
            return lang('A page\'s style is set by a manager or above.');
        }

        if (pg_page_is_visual_design(array('page_style' => $record['page_style']))) {
            return lang('This page is designed in the Page Design Studio, where its look is changed.');
        }

        $errors = pg_page_form_style_errors(array(
            'style' => $values['style'] ?? (int) $record['page_style'],
            'mobile_style_id' => $values['mobile_style'] ?? (int) $record['mobile_style_id'],
        ), (int) $record['page_style'], (int) $record['mobile_style_id']);

        if ($errors) {
            return (string) reset($errors);
        }
    }

    if (array_key_exists('share_image', $values)) {
        $refusal = ws_cp_page_refusal($viewer, $record, $values['share_image']);

        if ($refusal !== '') {
            return $refusal;
        }
    }

    // nofollow is the page screen's second switch under noindex.
    $noindex = array_key_exists('noindex', $values) ? (bool) $values['noindex'] : !empty($record['noindex']);

    if (array_key_exists('nofollow', $values) && $values['nofollow'] && !$noindex) {
        return lang('nofollow only applies to a page that is closed to search engines.');
    }

    if (array_key_exists('canonical_url', $values)) {
        $canonical = pg_page_canonical_url_check((string) $values['canonical_url']);

        if (!$canonical['ok']) {
            return pg_page_canonical_url_message($canonical['error'], $page_name);
        }
    }

    if (array_key_exists('max_snippet', $values) && !pg_page_max_snippet_check((string) $values['max_snippet'])['ok']) {
        return pg_page_max_snippet_message($page_name);
    }

    return '';
}

/**
 * Why a page may not move to a folder, or ''.
 *
 * @param array $viewer
 * @param array $record
 * @param int   $folder_id
 * @return string
 */
function ws_page_reach_folder_check($viewer, $record, $folder_id)
{
    $current = (int) ($record['__page_folder'] ?? $record['page_folder']);
    $errors = pg_page_form_folder_errors($folder_id, $current);

    if ($errors) {
        return (string) reset($errors);
    }

    if (!pg_folder_edit_access($folder_id, $viewer['id'], $viewer['role'])) {
        return lang('You may not edit that folder.');
    }

    // A draft whose folder is gone, and who could open it not known: every
    // open folder is wider, and choosing one is the page screen's.
    $before = ($current > 0) ? ws_page_reach_folder_access($current) : array('type' => 'private', 'viewers' => array());
    $after = ws_page_reach_folder_access($folder_id);
    $widens = ws_page_reach_access_widens($before['type'], $after['type'], $before['viewers'], $after['viewers']);

    if ($widens === 'type') {
        return lang(array(
            'string' => 'This change would serve the page as {var:1} instead of {var:2}, which opens it to more people. Move it on the page screen.',
            'vars'   => array(get_access_control_type_name($after['type']), get_access_control_type_name($before['type'])),
        ));
    }

    if ($widens === 'viewers') {
        return lang('This change would let people open the page who cannot open it now. Move it on the page screen.');
    }

    return '';
}

/**
 * A field of this file as the card shows it, or null for any other field:
 * a folder by its name and who may open a page or a file in it, a style by
 * its name.
 *
 * @param string $type
 * @param string $name
 * @param mixed  $value
 * @return string|null
 */
function ws_page_reach_show($type, $name, $value)
{
    // A file is served with its folder's access too.
    if (($type !== 'page') && (($type !== 'file') || ($name !== 'folder_id'))) {
        return null;
    }

    if ($name === 'folder_id') {
        $folder = db_value("SELECT folder_name FROM folder WHERE folder_id = '" . (int) $value . "'");

        if (($folder === null) || ($folder === false)) {
            return '#' . (int) $value;
        }

        $who = ws_page_reach_access_text(ws_page_reach_folder_access((int) $value)['type']);

        return pg_row_own_name((string) $folder, (int) $value) . (($who !== '') ? ' · ' . $who : '');
    }

    if (($name === 'style') || ($name === 'mobile_style')) {
        if ((int) $value === 0) {
            return lang('The folder\'s style');
        }

        $style = db_value("SELECT style_name FROM style WHERE style_id = '" . (int) $value . "'");

        return (($style === null) || ($style === false)) ? '#' . (int) $value : (string) $style;
    }

    return null;
}

/**
 * The rows of a page's change with the search switch that goes with noindex:
 * closed to search engines a page leaves the site map, opened again it
 * follows its links again (ws_change_write_page()). The card says so and an
 * Undo brings the switch back. Pure.
 *
 * @param array[]  $list    name, from, to
 * @param array    $record  the page before the change
 * @param string[] $fields  the page's fields on this site
 * @return array[]
 */
function ws_page_reach_search_fill($list, $record, $fields)
{
    $to = array_column($list, 'to', 'name');

    if (!array_key_exists('noindex', $to)) {
        return $list;
    }

    $name = $to['noindex'] ? 'sitemap' : 'nofollow';

    if (!array_key_exists($name, $to) && in_array($name, $fields, true) && !empty($record[$name])) {
        $list[] = array('name' => $name, 'from' => true, 'to' => false);
    }

    return $list;
}

/**
 * The columns of the page's UPDATE this file writes, as SQL, and the fields
 * they come from, which the writer leaves out of its own loop. A draft keeps
 * its folder: page_drafts takes the new one (ws_page_reach_after()).
 *
 * @param array $record
 * @param array $values
 * @return array names (string[]), parts (string[])
 */
function ws_page_reach_sql($record, $values)
{
    $out = array('names' => array(), 'parts' => array());

    if (array_key_exists('address', $values)) {
        $out['names'][] = 'address';
        $out['parts'][] = "page_name = '" . e((string) $values['address']) . "'";
    }

    if (array_key_exists('folder_id', $values)) {
        ws_page_reach_load();

        $write = pg_page_form_folder_write((int) $values['folder_id'], (int) $record['page_folder'], (int) pg_page_draft_folder_id(false));
        $out['names'][] = 'folder_id';
        $out['parts'][] = "page_folder = '" . (int) $write['page_folder'] . "'";
    }

    if (array_key_exists('share_image', $values)) {
        $out['names'][] = 'share_image';
        $out['parts'] = array_merge($out['parts'], ws_cp_page_sql($record, $values['share_image']));
    }

    // An empty snippet length is no directive: NULL, as the screen stores it.
    if (array_key_exists('max_snippet', $values)) {
        $out['names'][] = 'max_snippet';
        $out['parts'][] = "max_snippet = " . (((string) $values['max_snippet'] === '') ? "NULL" : "'" . (int) $values['max_snippet'] . "'");
    }

    return $out;
}

/**
 * What the page screen does after its UPDATE for these fields: a draft's
 * folder into page_drafts, the old address kept as a redirect.
 *
 * @param array $viewer
 * @param array $record the page as it was
 * @param array $values
 */
function ws_page_reach_after($viewer, $record, $values)
{
    $page_id = (int) $record['page_id'];

    if (array_key_exists('folder_id', $values)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/forms/page_form.php');
        $write = pg_page_form_folder_write((int) $values['folder_id'], (int) $record['page_folder'], (int) pg_page_draft_folder_id(false));

        if ($write['draft_folder'] !== null) {
            db("INSERT INTO page_drafts (page_id, folder_id, drafted_at, drafted_by)
                VALUES ('" . $page_id . "', '" . (int) $write['draft_folder'] . "', UNIX_TIMESTAMP(), '" . (int) $viewer['id'] . "')
                ON DUPLICATE KEY UPDATE folder_id = VALUES(folder_id)");
        }
    }

    if (array_key_exists('address', $values) && ((string) $values['address'] !== (string) $record['page_name'])) {
        pg_short_link_page_renamed($page_id, $record['page_name'], $values['address'], true, (int) $viewer['id'], (int) $record['page_folder']);
    }
}

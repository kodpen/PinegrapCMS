<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Visual designer — who may edit what.
 *
 * The editor was staff-only: `validate_area_access($user, 'designer')`, role
 * 0 or 1, everybody else turned away at the door. That is right for the
 * design itself and wrong for the words on the page — the person who writes
 * the announcement is usually not the person who built the layout, and
 * sending them to a different screen to change one sentence means the
 * sentence and the page it lives on are edited in two different places.
 *
 * So there are two levels:
 *
 *   full     administrator (0) and designer (1). The editor as it always was.
 *   content  manager (2) and user (3). On a page they may edit: text and
 *            images anywhere, plus everything inside a block an administrator
 *            or designer marked as an editable area (`props._editable`).
 *
 * Text and images are "always theirs" for the same reason — they are what a
 * page SAYS. An operator who can rewrite a caption but not replace the photo
 * above it has been given half a job.
 *
 * Three rules hold the second level together, and none of them is optional:
 *
 *   1. A shared component or system widget is never editable at `content`
 *      level from a page, marked area or not. Its tree belongs to every page
 *      that uses it, so an edit there is not an edit to "this page". The one
 *      way in is a component a designer opened (`content_editable`): it is
 *      edited as a whole, through its own save, by the operators
 *      pg_shared_component_content_editable_ids() names, under the same
 *      merge as a page. A system widget never opens.
 *   2. What the operator may see is decided by the folder, not by the design.
 *      A design can span folders; a user reads the tab strip, not the ACL.
 *   3. The browser decides what to SHOW. The server decides what is WRITTEN
 *      (pg_designer_merge_restricted_tree). A greyed-out node is a courtesy;
 *      a POST does not have to come from that screen.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Erdal Güral. All rights reserved.
 * @license     Proprietary, see license-editors.txt
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

if (!defined('PG_DESIGNER_ACCESS_FULL')) {
    define('PG_DESIGNER_ACCESS_FULL', 'full');
    define('PG_DESIGNER_ACCESS_CONTENT', 'content');
    define('PG_DESIGNER_ACCESS_NONE', 'none');
}

/**
 * What this user may do in the editor, before any page is named.
 *
 * @param array $user validate_user() row
 * @return string one of the PG_DESIGNER_ACCESS_* constants
 */
function pg_designer_access($user)
{
    $role = isset($user['role']) ? (int)$user['role'] : 3;

    if ($role <= 1) return PG_DESIGNER_ACCESS_FULL;      // administrator, designer
    if ($role <= 3) return PG_DESIGNER_ACCESS_CONTENT;   // manager, user

    return PG_DESIGNER_ACCESS_NONE;
}

function pg_designer_is_full($user)
{
    return pg_designer_access($user) === PG_DESIGNER_ACCESS_FULL;
}

/**
 * The one new page that may be saved by somebody who may not add pages, set
 * right before the save and taken away after it: the design and the page's
 * fields, value for value. Null for none.
 *
 * @param array|null $page array(style id, the page as pg_designer_save_page() takes it)
 * @return array|null
 */
function pg_designer_new_page_let($page = null)
{
    static $let = null;

    if (func_num_args() > 0) {
        $let = is_array($page) ? $page : null;
    }

    return $let;
}

/**
 * Is a save the new page that was let through for the Site keeper? Only a new
 * page, only as a draft, and only the very page that was let. Pure but for
 * the kept one.
 *
 * @param int   $style_id
 * @param array $page
 * @param array $user
 * @return bool
 */
function pg_designer_lets_new_page($style_id, $page, $user)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_keeper_number.php');

    return pg_user_id_is_keeper($user['id'] ?? 0) && is_array($page) && (($page['page_id'] ?? null) === 0) && (($page['page_draft'] ?? null) === 1)
        && (pg_designer_new_page_let() === array((int) $style_id, $page));
}

/**
 * What this user may do with one page.
 *
 *   edit    open it and change what their level allows
 *   locked  the name is shown, the page does not open
 *   hidden  not shown at all — the name itself is information
 *
 * The distinction between `locked` and `hidden` is the point of the whole
 * function. A page in a public folder the user cannot edit is a page they
 * already know exists; hiding it would only make the design look broken.
 * A page behind a private or membership folder is one they are not supposed
 * to know about, and a tab strip listing "prices-2027" tells them plenty
 * without ever opening it.
 *
 * @param array|int $page          page row (page_id, page_folder) or a page id
 * @param array     $user
 * @param int|null  $judged_folder the folder a draft is published to, where the
 *                                 caller read it (pg_page_draft_judged_folders())
 * @return string 'edit' | 'locked' | 'hidden'
 */
function pg_designer_page_access($page, $user, $judged_folder = null)
{
    if (pg_designer_is_full($user)) return 'edit';

    $folder_id = 0;
    if (is_array($page)) {
        $folder_id = (int)(isset($page['page_folder']) ? $page['page_folder'] : 0);
        if ($folder_id === 0 && isset($page['page_id'])) {
            $folder_id = (int)db_value("SELECT page_folder FROM page WHERE page_id = '" . e((int)$page['page_id']) . "' LIMIT 1");
        }
    } else {
        $page_id = (int)$page;
        if ($page_id <= 0) return 'edit';   // a brand-new unsaved tab is theirs
        $folder_id = (int)db_value("SELECT page_folder FROM page WHERE page_id = '$page_id' LIMIT 1");
    }
    if ($folder_id <= 0) return 'locked';

    $draft_page_id = 0;

    // A draft sits in the private drafts folder. Who may work on it is
    // decided by the folder it is published to, as it was before it was
    // taken off the site (pg_page_draft_publish_folder()).
    if (function_exists('pg_page_is_draft') && pg_page_is_draft($folder_id)) {
        $draft_page_id = is_array($page) ? (int)(isset($page['page_id']) ? $page['page_id'] : 0) : (int)$page;
        if ($draft_page_id > 0) {
            $folder_id = ($judged_folder === null) ? pg_page_judged_folder($draft_page_id, $folder_id) : (int)$judged_folder;
        }
    }

    // check_edit_access() answers true for every folder at role < 3, which is
    // the manager rule the rest of the software already applies. A request
    // that signs nobody in (pg_auth_anonymous_run(): design_preview.php)
    // asks for the operator it read from the session, by the row's own id
    // and role. So does the Site keeper, whose runs sign nobody in, for the
    // page whose words it writes at this moment (ws_keeper_words_within()).
    $judged_page = is_array($page) ? (int)(isset($page['page_id']) ? $page['page_id'] : 0) : (int)$page;
    $keeper_writes = isset($user['id']) && function_exists('ws_keeper_words_may') && pg_user_id_is_keeper($user['id']) && ws_keeper_words_may($judged_page);
    if ($keeper_writes || (function_exists('pg_auth_anonymous_run') && pg_auth_anonymous_run())) {
        $may_edit = isset($user['id']) && pg_folder_edit_access($folder_id, (int)$user['id'], isset($user['role']) ? (int)$user['role'] : 3);
    } else {
        $may_edit = check_edit_access($folder_id);
    }
    if ($may_edit) return 'edit';

    // No edit rights. Whether the operator may even know the page is there
    // depends on how the folder is published; a draft whose folder a person
    // has to choose has none yet.
    if ($draft_page_id > 0 && pg_page_draft_publish_folder($draft_page_id) <= 0) return 'hidden';
    $type = function_exists('get_access_control_type') ? get_access_control_type($folder_id) : 'public';
    if ($type === 'public' || $type === 'guest' || $type === '') return 'locked';

    return 'hidden';
}

/**
 * Is this node inside a block marked as an editable area?
 *
 * `$ancestors` is the chain from the root down to (and excluding) the node.
 * The mark is inherited: marking a card makes its heading, its text and its
 * button editable, which is the only reading of "this area" that a person
 * would expect.
 */
function pg_designer_in_editable_area($ancestors)
{
    foreach ((array)$ancestors as $a) {
        if (is_array($a) && !empty($a['props']['_editable'])) return true;
    }
    return false;
}

/**
 * May an operator of this role edit a shared component at content level?
 *
 * A component a designer opened (`content_editable`) is the visual
 * designer's form of a common region, and it follows the common region's
 * rule: a manager edits every one, a user the ones granted to them. Roles 0
 * and 1 edit every component through the designer's own save anyway. A
 * system widget never opens: its tree drives a renderer, not page text.
 *
 * @param int  $role              the operator's role
 * @param bool $content_editable  the component's flag
 * @param bool $is_widget         the row carries a system_region_config
 * @param bool $granted           a users_shared_components_xref row exists
 * @return bool
 */
function pg_shared_component_content_rule($role, $content_editable, $is_widget, $granted)
{
    if ($is_widget || !$content_editable) return false;

    $role = (int)$role;
    if ($role <= 2) return true;

    return ($role === 3) && $granted;
}

/**
 * Whether the schema can open shared components to the content level.
 *
 * @return bool
 */
function pg_shared_component_content_ready()
{
    return pg_schema_has('shared_components', 'content_editable')
        && pg_schema_has('users_shared_components_xref');
}

/**
 * The shared components this operator may edit at content level.
 *
 * @param array $user validate_user() row
 * @param int[] $ids  only these components; empty for every opened one
 * @return array id => true
 */
function pg_shared_component_content_editable_ids($user, array $ids = array())
{
    if (!pg_shared_component_content_ready()) return array();

    $role    = isset($user['role']) ? (int)$user['role'] : 3;
    $user_id = isset($user['id']) ? (int)$user['id'] : 0;

    $id_list = array();
    foreach ($ids as $id) {
        if ((int)$id > 0) $id_list[(int)$id] = (int)$id;
    }

    $rows = db_items(
        "SELECT id,
                (system_region_config IS NOT NULL AND system_region_config != '') AS is_widget
         FROM shared_components
         WHERE content_editable = 1"
        . ($id_list ? " AND id IN (" . implode(',', $id_list) . ")" : ''));

    $granted = array();
    if ($role === 3 && $user_id > 0) {
        $granted = array_flip(array_map('intval', (array)db_values(
            "SELECT shared_component_id FROM users_shared_components_xref WHERE user_id = '$user_id'")));
    }

    $out = array();
    foreach ((is_array($rows) ? $rows : array()) as $row) {
        $id = (int)$row['id'];
        if (pg_shared_component_content_rule($role, true, !empty($row['is_widget']), isset($granted[$id]))) {
            $out[$id] = true;
        }
    }

    return $out;
}

/**
 * The pages the editor opens for this operator: the one answer page_load
 * gives, for every page at once.
 *
 * Read whole and kept for the request, so a page that is not there and one
 * that is not theirs are looked up the same way and cost the same.
 *
 * @param array $user validate_user() row
 * @return array page_id => true
 */
function pg_designer_pages_open($user)
{
    static $kept = array();

    $who = (isset($user['id']) ? (int)$user['id'] : 0) . ':' . (isset($user['role']) ? (int)$user['role'] : 3);
    if (isset($kept[$who])) return $kept[$who];

    $rows = db_items(
        "SELECT page.page_id, page.page_folder
         FROM page
         INNER JOIN style ON page.page_style = style.style_id
         WHERE " . pg_page_visual_design_sql() . pg_designer_not_binned_sql());

    $open    = array();
    $folders = array();
    // A draft is judged by the folder it goes to, read for all of them at once.
    $judged  = pg_page_draft_judged_folders();
    foreach ((is_array($rows) ? $rows : array()) as $row) {
        $goes_to = $judged[(int)$row['page_id']] ?? null;
        $folder  = ($goes_to === null) ? (int)$row['page_folder'] : $goes_to;
        if (!isset($folders[$folder])) $folders[$folder] = pg_designer_page_access($row, $user, $goes_to);
        if ($folders[$folder] !== 'hidden') $open[(int)$row['page_id']] = true;
    }

    return $kept[$who] = $open;
}

/**
 * Which of a design's pages the editor opens on: the page its address asks
 * for when this operator may edit it, else the design's front page among
 * those they may edit, as its card on the home shows it.
 *
 * @param array $pages pg_designer_load_pages()
 * @param int   $asked the page the address names, 0 for none
 * @param array $user
 * @return array 'page_id' => the page to open, 0 when the design has pages
 *               and this operator may edit none of them;
 *               'refused' => '' or why the page asked for is not the one open
 */
function pg_designer_open_page($pages, $asked, $user)
{
    $asked  = (int)$asked;
    $rows   = array();
    $locked = '';
    foreach ($pages as $key => $page) {
        $access = pg_designer_page_access($page, $user);
        if ($access === 'edit') {
            if ($asked === (int)$page['page_id']) return array('page_id' => $asked, 'refused' => '');
            $rows[$key] = array('type' => $page['page_type'], 'home' => $page['page_home'], 'draft' => $page['page_draft'], 'folder' => $page['page_folder']);
        } elseif ($access === 'locked' && $asked === (int)$page['page_id']) {
            $locked = (string)$page['page_name'];
        }
    }
    if (!$rows) return array('page_id' => 0, 'refused' => '');

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/design_front_page.php');
    $open = $pages[pg_design_front_page_key($rows)];
    $out  = array('page_id' => (int)$open['page_id'], 'refused' => '');
    // A designer edits every page: the page asked for is not in this design.
    if ($asked <= 0 || pg_designer_is_full($user)) return $out;

    // A page in a folder this person does not reach is not named.
    $out['refused'] = ($locked !== '')
        ? lang(array('string' => 'The page "{var:1}" was not opened: you do not have the right to edit its folder. "{var:2}" is open instead.', 'vars' => array($locked, $open['page_name'])))
        : lang(array('string' => 'The page of this address is not one you can edit in this design. "{var:1}" is open instead.', 'vars' => array($open['page_name'])));

    return $out;
}

/**
 * Whether the editor opens this page for this operator. A designer is asked
 * nothing: every page is theirs, as before.
 *
 * @param int   $page_id
 * @param array $user validate_user() row
 * @return bool
 */
function pg_designer_page_opens($page_id, $user)
{
    if (pg_designer_is_full($user)) return true;
    $open = pg_designer_pages_open($user);
    return isset($open[(int)$page_id]);
}

/**
 * A chooser's page rows, for a content role those of the pages the editor
 * opens for it.
 *
 * @param array $rows rows with page_id
 * @param array $user validate_user() row
 * @return array list
 */
function pg_designer_page_rows_open($rows, $user)
{
    $rows = array_values((array)$rows);
    if (pg_designer_is_full($user)) return $rows;
    $open = pg_designer_pages_open($user);
    return array_values(array_filter($rows, function ($row) use ($open) {
        return isset($row['page_id'], $open[(int)$row['page_id']]);
    }));
}

/**
 * What a preview may do with the page it names: 'edit' for one not saved
 * yet, 'hidden' for one the editor does not open, else the page's own answer
 * (pg_designer_page_access()).
 *
 * @param int   $page_id
 * @param array $user validate_user() row
 * @return string
 */
function pg_designer_preview_page_access($page_id, $user)
{
    if ((int)$page_id <= 0) return 'edit';
    return pg_designer_page_opens($page_id, $user) ? pg_designer_page_access((int)$page_id, $user) : 'hidden';
}

/**
 * Everything the given components hold, themselves included (pure).
 *
 * @param array $ids   id => true
 * @param array $holds id => list of the ids placed in it
 * @param array $seen  ids already known, left out of the walk
 * @return array id => true, $seen included
 */
function pg_designer_components_within($ids, $holds, $seen = array())
{
    $queue = array_keys($ids);
    while ($queue) {
        $id = array_pop($queue);
        if (isset($seen[$id])) continue;
        $seen[$id] = true;
        foreach (isset($holds[$id]) ? $holds[$id] : array() as $child) {
            if (!isset($seen[$child])) $queue[] = $child;
        }
    }
    return $seen;
}

/**
 * The component ids a stored tree places (pure).
 *
 * @param string $json
 * @return array id => true
 */
function pg_designer_components_named($json)
{
    // The whole digit run, so id 1 never matches a reference to 10.
    if (!preg_match_all('/"sharedId":\s*"?(\d+)/', (string)$json, $m)) return array();
    $ids = array();
    foreach ($m[1] as $id) if ((int)$id > 0) $ids[(int)$id] = true;
    return $ids;
}

/**
 * Those of $ids this operator reads in the editor: the components on the
 * pages it opens for them (pg_designer_pages_open()), at any depth, those a
 * common region's tag draws there, and those opened to them
 * (pg_shared_component_content_editable_ids()) with what they hold. Without
 * them a page draws without its widgets. A component on no such page reads
 * as one that does not exist. A designer reads every one.
 *
 * Reckoned once for all the ids asked: the pages' trees are read in slices,
 * up to the slice that settles the last id.
 *
 * @param int[] $ids
 * @param array $user validate_user() row
 * @return int[] in the order asked
 */
function pg_designer_components_read($ids, $user)
{
    $asked = array();
    foreach ((array)$ids as $id) if ((int)$id > 0) $asked[(int)$id] = (int)$id;
    if (!$asked || pg_designer_is_full($user)) return array_values($asked);

    $holds = array();
    $rows  = db_items("SELECT id, tree_json FROM shared_components WHERE tree_json LIKE '%\"sharedId\"%'");
    foreach ((is_array($rows) ? $rows : array()) as $row) {
        $holds[(int)$row['id']] = array_keys(pg_designer_components_named($row['tree_json']));
    }
    unset($rows);

    $read  = pg_designer_components_within(pg_shared_component_content_editable_ids($user), $holds);
    $open  = pg_designer_pages_open($user);
    $trees = array();
    foreach (array_chunk(array_keys($open), 50) as $slice) {
        if (!array_diff_key($asked, $read)) break;
        $rows = db_items(
            "SELECT page.page_id, " . pg_page_tree_sql_expr() . " AS tree_json
             FROM page
             INNER JOIN style ON page.page_style = style.style_id
             WHERE page.page_id IN (" . implode(',', $slice) . ")");
        foreach ((is_array($rows) ? $rows : array()) as $row) {
            $read = pg_designer_components_within(pg_designer_components_named($row['tree_json']), $holds, $read);
            // A page's common region node, read below with the regions' tags.
            if (strpos((string)$row['tree_json'], '"regionName"') !== false) $trees[] = $row;
        }
    }
    if (array_diff_key($asked, $read)) {
        $drawn = db_values("SELECT id FROM shared_components WHERE category LIKE 'common\\_region:%'");
        foreach (pg_shared_component_region_usage_read(is_array($drawn) ? $drawn : array(), $trees, 'db_items') as $sid => $places) {
            foreach ($places as $place) {
                if (!isset($open[(int)$place['page_id']])) continue;
                $read = pg_designer_components_within(array((int)$sid => true), $holds, $read);
                break;
            }
        }
    }

    return array_values(array_intersect_key($asked, $read));
}

/**
 * A request's widget rows with those this operator does not read left out
 * (pg_designer_components_read()): they draw as widgets that do not exist.
 *
 * @param array $lists lists of widget rows (`id`, …), one for each page asked
 * @param array $user  validate_user() row
 * @return array the same lists, by the same keys
 */
function pg_designer_widgets_read($lists, $user)
{
    if (pg_designer_is_full($user)) return $lists;
    $ids = array();
    foreach ($lists as $widgets) {
        foreach ($widgets as $widget) if (isset($widget['id']) && is_scalar($widget['id'])) $ids[] = (int)$widget['id'];
    }
    $read = array_flip(pg_designer_components_read($ids, $user));
    foreach ($lists as $key => $widgets) {
        $lists[$key] = array_values(array_filter($widgets, function ($widget) use ($read) {
            return isset($widget['id']) && is_scalar($widget['id']) && isset($read[(int)$widget['id']]);
        }));
    }
    return $lists;
}

/**
 * Whether a content role reads the fields of the form on this page: a form
 * widget it reads is bound to it, or the page is open to it and holds the
 * form itself. The same work is done for a form that is not there.
 *
 * @param int   $form_page_id
 * @param array $user validate_user() row
 * @return bool
 */
function pg_designer_form_read($form_page_id, $user)
{
    $form_page_id = (int)$form_page_id;
    $rows  = db_items("SELECT id, system_region_config FROM shared_components WHERE system_region_config LIKE '%form_page_id%' OR system_region_config LIKE '%source_page%'");
    $bound = array();
    foreach ((is_array($rows) ? $rows : array()) as $row) {
        $cfg = json_decode((string)$row['system_region_config'], true);
        $bound[(int)$row['id']] = is_array($cfg) ? (int)pg_sw_form_widget_form_page_id($cfg) : 0;
    }
    foreach (pg_designer_components_read(array_keys($bound), $user) as $id) {
        if ($form_page_id > 0 && $bound[$id] === $form_page_id) return true;
    }
    return $form_page_id > 0 && pg_designer_page_opens($form_page_id, $user) && _pg_cf_page_direct_forms($form_page_id) !== array();
}

/**
 * A form's fields as a visitor of its page sees them (pure): the field's
 * name, label and type, an information block's text and the choices typed on
 * the field. A field for staff is left out, and so are a default value, the
 * rules and the choices read from other records; the caller leaves out the
 * hidden inputs (pg_cf_field_drawn_hidden()).
 *
 * `rss_field` and `collection_kind` are sent only where the canvas picks its
 * own sample text by them (a title, a summary, a number).
 *
 * @param array $fields list_form_fields rows, `options` included
 * @return array list
 */
function pg_designer_form_fields_seen($fields)
{
    $out = array();
    foreach ($fields as $field) {
        if (!empty($field['office_use_only'])) continue;
        $kind = isset($field['collection_kind']) ? (string)$field['collection_kind'] : '';
        $role = isset($field['rss_field']) ? (string)$field['rss_field'] : '';
        $seen = array(
            'id'              => $field['id'],
            'name'            => (string)$field['name'],
            'label'           => (string)$field['label'],
            'type'            => (string)$field['type'],
            'rss_field'       => in_array($role, array('title', 'description'), true) ? $role : '',
            'collection_kind' => ($kind === 'number') ? $kind : '',
        );
        if (isset($field['translate_values'])) $seen['translate_values'] = $field['translate_values'];
        if ($seen['type'] === 'information') $seen['information'] = (string)$field['information'];
        if (isset($field['options'])) $seen['options'] = in_array($kind, array('reference', 'product', 'page', 'rows'), true) ? array() : $field['options'];
        $out[] = $seen;
    }
    return $out;
}

/**
 * Merge a restricted operator's submission into the stored tree.
 *
 * The submitted tree is NOT written. The stored tree is walked, and only
 * these changes are taken from the submission:
 *
 *   - inside a node marked `_editable`, the whole subtree
 *   - anywhere else, the `text` of a node that already had one, and the
 *     ADDRESS of an image (nothing else about it)
 *
 * Everything else in the submission is discarded, including nodes that were
 * added or removed outside a marked area. Nothing needs to be detected or
 * refused: a change that is not copied has not happened.
 *
 * Children are matched by `_id`, falling back to position for a tree old
 * enough not to carry ids. Position alone was wrong: a node duplicated
 * outside a marked area shifts every sibling after it by one, so the stored
 * B ended up reading the submitted A's text and the page came back with its
 * paragraphs rotated. The duplicate itself was correctly dropped — the
 * damage was to everything below it.
 *
 * Trusting an id from the request body costs nothing here: outside a marked
 * area the only things copied are text and an image address, both of which
 * the operator may set on that node anyway, so pointing an id at a different
 * node grants no permission it did not already have.
 *
 * A shared_ref is copied from the stored tree untouched wherever it appears.
 * Its tree lives in `shared_components` and belongs to every page using it.
 * A custom_php or custom_html content node is treated the same way: its
 * source is code the public page runs (see _pg_dm_locked_kind), so it is
 * never taken from the submission at this level.
 *
 * Every string that IS taken from the submission goes through
 * _pg_dm_neutralise_markers(): the render pipeline recognises its own code
 * nodes by an HTML comment in the generated page, and a text prop is emitted
 * into that page raw, so the comment has to be defused at content level too.
 *
 * The dynamic regions of the page stay as they are (_pg_dm_regions_kept()).
 * A submission that adds, moves or changes one is refused as a whole: the
 * stored tree comes back and $refusal says why, so a caller that does not
 * read it writes nothing new.
 *
 * @param array  $stored
 * @param array  $submitted
 * @param string $refusal   set to the message of a refused submission, else ''
 * @return array the tree to store
 */
function pg_designer_merge_restricted_tree($stored, $submitted, &$refusal = '')
{
    $refusal = '';
    if (!is_array($stored)) {
        if (!is_array($submitted)) return array();
        if (_pg_dm_regions_kept(array(), $submitted)) return $submitted;
        $refusal = pg_designer_region_refusal();
        return array();
    }
    if (!is_array($submitted)) return $stored;

    $merged = _pg_dm_node($stored, $submitted, false);
    if (!_pg_dm_regions_kept($stored, $merged)) {
        $refusal = pg_designer_region_refusal();
        return $stored;
    }
    return $merged;
}

/**
 * What a content editor is told when their save adds, moves or changes a
 * dynamic region. The second sentence is the editor's: a copy made with Find &
 * Replace has nothing to put back.
 *
 * @param bool $editor
 * @return string
 */
function pg_designer_region_refusal($editor = true)
{
    $said = lang('Only a Designer or an Administrator can add, move or change a dynamic region.');
    return $editor ? $said . ' ' . lang('Take out the one you added, or put the one that was there back as it was, then save again.') : $said;
}

/**
 * The dynamic region tags in a text as get_page_content.php finds them,
 * each with its attribute and name; a tag left open or only closed counts
 * too, as it would take in what follows it on the page. Record placeholders
 * and designer regions are drawn before the tags are read and may leave
 * nothing behind, so the text is read once more without them.
 *
 * @param string $text
 * @return string[]
 */
function _pg_dm_region_tags($text)
{
    $drawn = preg_replace('/\{pg-r[vu][^{}]*\}/i', '', $text);
    if ($drawn !== null) $drawn = preg_replace('/<cregion>.*?<\/cregion>/i', '', $drawn);

    $tags = array();
    foreach (array('typed' => $text, 'drawn' => ($drawn === null) ? $text : $drawn) as $as => $read) {
        if (stripos($read, 'dregion') === false) continue;
        preg_match_all('/<dregion(.*?)>(.*?)<\/dregion>|<\/?dregion/i', $read, $found, PREG_SET_ORDER);
        foreach ($found as $m) {
            $tags[] = $as . ':' . (isset($m[2]) ? $m[1] . '>' . $m[2] : strtolower($m[0]));
        }
    }
    return $tags;
}

/**
 * The dynamic regions a node holds itself, or with $deep with everything
 * below it: the region node, and the tags typed into any of its texts. A note
 * is never drawn, and a placed shared component's own tree is not the page's.
 *
 * @param mixed $node
 * @param bool  $deep
 * @return array what a region is => how many times it is there
 */
function _pg_dm_regions($node, $deep = false)
{
    $found = array();
    $read = function ($value) use (&$read, &$found) {
        if (is_string($value)) {
            foreach (_pg_dm_region_tags($value) as $tag) $found[$tag] = (isset($found[$tag]) ? $found[$tag] : 0) + 1;
            return;
        }
        if (!is_array($value)) return;
        if (isset($value['regionType']) && $value['regionType'] === 'dynamic') {
            $name = isset($value['regionName']) ? $value['regionName'] : '';
            $attr = isset($value['regionAttr']) ? $value['regionAttr'] : '';
            $key = 'node:' . json_encode(array(is_scalar($name) ? (string)$name : $name, is_string($attr) ? trim($attr) : ''));
            $found[$key] = (isset($found[$key]) ? $found[$key] : 0) + 1;
        }
        foreach ($value as $k => $v) {
            if ($k !== '_notes') $read($v);
        }
    };

    if (!is_array($node)) return $found;
    $kids = (isset($node['children']) && is_array($node['children'])) ? $node['children'] : array();
    unset($node['children']);
    $read($node);
    if ($deep && (!isset($node['type']) || $node['type'] !== 'shared_ref')) {
        foreach ($kids as $kid) {
            foreach (_pg_dm_regions($kid, true) as $key => $n) $found[$key] = (isset($found[$key]) ? $found[$key] : 0) + $n;
        }
    }
    return $found;
}

/**
 * Whether every dynamic region of $tree is one $stored has in the same place:
 * in the same node, under the same parents, on the same side of the blocks
 * beside it that are still there. One that is gone is no matter.
 *
 * @param array $stored
 * @param array $tree
 * @return bool
 */
function _pg_dm_regions_kept($stored, $tree)
{
    if (!_pg_dm_regions($tree, true)) return true;

    $had = _pg_dm_regions($stored);
    foreach (_pg_dm_regions($tree) as $key => $n) {
        if ($n > (isset($had[$key]) ? $had[$key] : 0)) return false;
    }
    if (isset($tree['type']) && $tree['type'] === 'shared_ref') return true;

    $s_kids = (isset($stored['children']) && is_array($stored['children'])) ? array_values($stored['children']) : array();
    $t_kids = (isset($tree['children']) && is_array($tree['children'])) ? array_values($tree['children']) : array();

    // Each block's place among the stored ones: by its id, and in a tree from
    // before ids were stored the next block that holds a region.
    $by_id = $no_id = $holds = $place = array();
    foreach ($s_kids as $i => $kid) {
        $id = (is_array($kid) && isset($kid['_id']) && is_scalar($kid['_id'])) ? (string)$kid['_id'] : '';
        if ($id !== '') $by_id[$id][] = $i;
        elseif (_pg_dm_regions($kid, true)) $no_id[] = $i;
    }
    foreach ($t_kids as $i => $kid) {
        $id = (is_array($kid) && isset($kid['_id']) && is_scalar($kid['_id'])) ? (string)$kid['_id'] : '';
        $holds[$i] = (bool)_pg_dm_regions($kid, true);
        if ($id !== '' && !empty($by_id[$id])) $place[$i] = array_shift($by_id[$id]);
        elseif ($holds[$i] && $no_id) $place[$i] = array_shift($no_id);
        elseif ($holds[$i]) return false;
    }
    foreach ($t_kids as $i => $kid) {
        if (!$holds[$i]) continue;
        foreach ($place as $other => $at) {
            if (($other < $i && $at > $place[$i]) || ($other > $i && $at < $place[$i])) return false;
        }
        if (!_pg_dm_regions_kept($s_kids[$place[$i]], $kid)) return false;
    }
    return true;
}

function _pg_dm_node($stored, $submitted, $in_editable)
{
    $type = isset($stored['type']) ? (string)$stored['type'] : '';

    // A shared component is never the page's to change; only its place's
    // values of the component's open fields are (_pg_dm_take_place()).
    if ($type === 'shared_ref') return _pg_dm_take_place($stored, $submitted);

    $editable_here = $in_editable || !empty($stored['props']['_editable']);

    // A code node is never theirs, editable mark or not; it falls through to
    // the stored copy below, where only text, notes and an image address move.
    if ($editable_here && is_array($submitted) && _pg_dm_locked_kind($stored) === '') {
        // The area is theirs — but the mark itself is not. Re-stamp it from
        // the stored node so a restricted operator cannot widen their own
        // permission by sending `_editable` on a node beside it.
        $out = $submitted;
        // The stored node was an ordinary one; a submission that turns it into
        // a code node is a code node the operator added, and is refused.
        if (_pg_dm_locked_kind($out) !== '') return $stored;
        if (!isset($out['props']) || !is_array($out['props'])) $out['props'] = array();
        if (!empty($stored['props']['_editable'])) $out['props']['_editable'] = 1;
        else unset($out['props']['_editable']);
        _pg_dm_strip_editable_flags($out, true);
        _pg_dm_restore_locked($out, $stored);
        _pg_dm_neutralise_markers($out);
        return $out;
    }

    $out = $stored;

    // Text is always theirs. Only `text` — a node that also carries an href,
    // a class or a binding keeps the stored ones.
    if (is_array($submitted) && array_key_exists('text', (array)(isset($stored['props']) ? $stored['props'] : array()))
        && isset($submitted['props']) && array_key_exists('text', (array)$submitted['props'])) {
        $out['props']['text'] = (string)$submitted['props']['text'];
        _pg_dm_neutralise_markers($out['props']['text']);
    }

    // A note is an annotation, not page content: the collaboration feature
    // deliberately lets even a view-mode session leave one, so a content-level
    // operator must be able to leave one anywhere too. The author is NOT
    // copied — pg_designer_save_page() stamps it from the session.
    if (is_array($submitted) && isset($submitted['props']) && is_array($submitted['props'])) {
        if (array_key_exists('_notes', $submitted['props'])) {
            $note = trim((string)$submitted['props']['_notes']);
            if ($note === '') unset($out['props']['_notes'], $out['props']['_notes_by'], $out['props']['_notes_at']);
            else              $out['props']['_notes'] = mb_substr($note, 0, 4000);
        }
    }

    // So is the picture. Swapping the photo in a block somebody else laid out
    // is the same kind of edit as changing the sentence beside it, and the
    // alternative is an operator who can rewrite a caption but not replace
    // the image above it. Only the ADDRESS moves — size, classes, alt text
    // and everything else stay as stored.
    if (is_array($submitted)) {
        _pg_dm_take_image_src($out, $submitted);
    }

    $s_kids = (isset($stored['children']) && is_array($stored['children'])) ? $stored['children'] : array();
    $b_kids = (isset($submitted['children']) && is_array($submitted['children'])) ? $submitted['children'] : array();
    if ($s_kids) {
        $by_id = array();
        foreach ($b_kids as $bi => $bk) {
            if (is_array($bk) && isset($bk['_id']) && $bk['_id'] !== '') $by_id[(string)$bk['_id']] = $bk;
        }
        $kids = array();
        foreach ($s_kids as $i => $child) {
            $mate = null;
            $sid  = (is_array($child) && isset($child['_id'])) ? (string)$child['_id'] : '';
            if ($sid !== '' && isset($by_id[$sid])) {
                $mate = $by_id[$sid];
            } elseif ($sid === '' && isset($b_kids[$i])) {
                // A tree from before ids were stored: position is all there is.
                $mate = $b_kids[$i];
            }
            $kids[] = _pg_dm_node($child, $mate, false);
        }
        $out['children'] = $kids;
    }
    return $out;
}

/**
 * Copy the image address, and nothing else.
 *
 * Two shapes carry one: the image content node keeps it in `props.src`, a
 * bare <img> in its `src` attribute. A background-image is deliberately NOT
 * included — that is styling, and it lives with the classes and the layout
 * this level does not own.
 */
function _pg_dm_take_image_src(&$out, $submitted)
{
    $type = isset($out['type']) ? (string)$out['type'] : '';

    if ($type === 'content'
        && (isset($out['props']['contentType']) ? $out['props']['contentType'] : '') === 'image'
        && isset($submitted['props']['src'])) {
        $out['props']['src'] = (string)$submitted['props']['src'];
        return;
    }

    if ($type === 'semantic'
        && strtolower((string)(isset($out['props']['tag']) ? $out['props']['tag'] : '')) === 'img') {
        $new = null;
        if (!empty($submitted['props']['_attrs']) && is_array($submitted['props']['_attrs'])) {
            foreach ($submitted['props']['_attrs'] as $a) {
                if (is_array($a) && isset($a['name']) && $a['name'] === 'src') {
                    $new = isset($a['value']) ? (string)$a['value'] : '';
                    break;
                }
            }
        }
        if ($new === null) return;
        if (!isset($out['props']['_attrs']) || !is_array($out['props']['_attrs'])) $out['props']['_attrs'] = array();
        $done = false;
        foreach ($out['props']['_attrs'] as &$a) {
            if (is_array($a) && isset($a['name']) && $a['name'] === 'src') { $a['value'] = $new; $done = true; break; }
        }
        unset($a);
        if (!$done) $out['props']['_attrs'][] = array('name' => 'src', 'value' => $new);
    }
}

// Inside an area they own, the operator must not be able to mint new
// editable areas — that would be granting themselves permission.
function _pg_dm_strip_editable_flags(&$node, $skip_self = false)
{
    if (!is_array($node)) return;
    if (!$skip_self && isset($node['props']['_editable'])) unset($node['props']['_editable']);
    if (!empty($node['children']) && is_array($node['children'])) {
        foreach ($node['children'] as &$c) { _pg_dm_strip_editable_flags($c, false); }
        unset($c);
    }
}

/**
 * The kind of node a content-level operator may never write, or '' for an
 * ordinary node.
 *
 *   shared_ref   its tree belongs to every page that uses it
 *   custom_php   its source is eval()ed on every public render
 *   custom_html  raw markup, and with PHP_REGIONS on the page pass runs any
 *                `<?` it contains as code
 *
 * The render side trusts these nodes because a designer put them there. A
 * manager or user session must not be able to put one there by hand-editing
 * the tree it POSTs, so all three are restored from the stored tree wherever
 * they appear, inside a marked area or not.
 */
function _pg_dm_locked_kind($node)
{
    if (!is_array($node)) return '';
    $type = isset($node['type']) ? (string)$node['type'] : '';
    if ($type === 'shared_ref') return 'shared_ref';
    if ($type === 'content') {
        $ct = isset($node['props']['contentType']) ? (string)$node['props']['contentType'] : '';
        if ($ct === 'custom_php' || $ct === 'custom_html') return $ct;
    }
    return '';
}

/**
 * A submitted tree as the save writes it for this user: a designer's as
 * sent, a content-level operator's merged into the stored one
 * (pg_designer_merge_restricted_tree()), or, on a page with no stored tree,
 * without the nodes their level may never create and with render markers
 * defused (a custom_php node is eval()ed on every render). The save and the
 * editor's SEO check, which renders the draft on the server, both go
 * through it.
 *
 * @param array $tree    the submitted tree, validated
 * @param int   $page_id the page, 0 when not saved yet
 * @param array $user    validate_user() row
 * @return array ok, tree, error
 */
function pg_designer_gate_tree($tree, $page_id, $user)
{
    $page_id = (int)$page_id;

    // A place's values of a shared component's open fields keep only what
    // fits (pg_co_clean_place()), whoever saves.
    if (is_array($tree) && function_exists('pg_co_clean_tree_places')) pg_co_clean_tree_places($tree);

    if (!is_array($tree) || pg_designer_is_full($user)) {
        return array('ok' => true, 'tree' => $tree, 'error' => '');
    }
    if ($page_id <= 0) {
        // No stored page to merge into, and a content-level operator has
        // no business creating one.
        return array('ok' => false, 'tree' => null, 'error' => lang('You do not have access to add pages.'));
    }
    if (pg_designer_page_access($page_id, $user) !== 'edit') {
        return array('ok' => false, 'tree' => null, 'error' => lang('You do not have access to edit this page.'));
    }

    $stored_json = pg_page_tree_json($page_id);
    $stored_tree = ($stored_json !== '') ? json_decode($stored_json, true) : null;
    if (is_array($stored_tree)) {
        $merged = pg_designer_merge_restricted_tree($stored_tree, $tree, $refusal);
        if ($refusal !== '') return array('ok' => false, 'tree' => null, 'error' => $refusal);
        return array('ok' => true, 'tree' => $merged, 'error' => '');
    }

    // No stored tree to merge into (a page saved before the per-page tree
    // existed). The submission is taken minus the nodes this level may never
    // create; the same marker typed into an ordinary text prop is defused,
    // since the renderers emit that text into the page raw.
    if (_pg_dm_locked_kind($tree) !== '') {
        $tree = array('type' => 'root', 'props' => array(), 'children' => array());
    }
    pg_designer_drop_locked_nodes($tree);
    _pg_dm_neutralise_markers($tree);
    if (!_pg_dm_regions_kept(array(), $tree)) {
        return array('ok' => false, 'tree' => null, 'error' => pg_designer_region_refusal());
    }

    return array('ok' => true, 'tree' => $tree, 'error' => '');
}

/**
 * Put the stored locked nodes back into an accepted subtree.
 *
 * Inside a marked area the submission is taken wholesale, and a shared_ref
 * that travelled through the browser could come back pointing at a different
 * component, or a code node with different source. The nodes are matched by
 * position among the subtree's nodes of the same kind, which is enough: a
 * restricted operator cannot add or remove them either (the editor refuses,
 * and an added one simply has no stored counterpart to restore, so it is
 * dropped).
 */
function _pg_dm_restore_locked(&$accepted, $stored)
{
    $stored_nodes = array();
    _pg_dm_collect_locked($stored, $stored_nodes);
    $i = array();
    _pg_dm_replace_locked($accepted, $stored_nodes, $i);
}

function _pg_dm_collect_locked($node, &$out)
{
    if (!is_array($node)) return;
    $kind = _pg_dm_locked_kind($node);
    if ($kind !== '') { $out[$kind][] = $node; return; }
    if (!empty($node['children']) && is_array($node['children'])) {
        foreach ($node['children'] as $c) _pg_dm_collect_locked($c, $out);
    }
}

// $i counts, per kind, how many locked nodes have been seen so far in the
// accepted subtree; the n-th one of a kind takes the n-th stored one.
function _pg_dm_replace_locked(&$node, $refs, &$i)
{
    if (!is_array($node) || empty($node['children']) || !is_array($node['children'])) return;
    $kids = array();
    foreach ($node['children'] as $c) {
        $kind = _pg_dm_locked_kind($c);
        if ($kind !== '') {
            $n = isset($i[$kind]) ? $i[$kind] : 0;
            $i[$kind] = $n + 1;
            if (!isset($refs[$kind][$n])) continue;   // added by the operator: dropped
            $kids[] = $kind === 'shared_ref' ? _pg_dm_take_place($refs[$kind][$n], $c) : $refs[$kind][$n];
            continue;
        }
        _pg_dm_replace_locked($c, $refs, $i);
        $kids[] = $c;
    }
    $node['children'] = $kids;
}

/**
 * A placed shared component as stored, with the place's values of the
 * component's open fields (`props._place`) taken from the submission: a
 * content editor may change them on a page that is theirs. The node was
 * matched by its id (or position); a value no open field of the stored
 * component takes is ignored when drawn. The values are cleaned
 * (pg_co_clean_place()) and their markers made inert. A submission without
 * values resets the place to the component.
 */
function _pg_dm_take_place($stored, $submitted)
{
    if (!is_array($submitted) || (isset($submitted['type']) ? $submitted['type'] : '') !== 'shared_ref') return $stored;
    $values = (isset($submitted['props']['_place']) && function_exists('pg_co_clean_place'))
        ? pg_co_clean_place($submitted['props']['_place']) : array();
    if (!isset($stored['props']) || !is_array($stored['props'])) $stored['props'] = array();
    if ($values) {
        _pg_dm_neutralise_markers($values);
        $stored['props']['_place'] = $values;
    } else {
        unset($stored['props']['_place']);
    }
    return $stored;
}

/**
 * Remove every locked node from a tree. Used where there is no stored tree
 * to restore them from, so a restricted operator's submission is written
 * without the nodes their level may not create.
 */
function pg_designer_drop_locked_nodes(&$node)
{
    if (!is_array($node) || empty($node['children']) || !is_array($node['children'])) return;
    $kids = array();
    foreach ($node['children'] as $c) {
        if (_pg_dm_locked_kind($c) !== '') continue;
        pg_designer_drop_locked_nodes($c);
        $kids[] = $c;
    }
    $node['children'] = $kids;
}

/**
 * Defuse render-pipeline markers in everything taken from a restricted
 * submission.
 *
 * generate_style_code_from_tree() writes a custom_php node into the page as
 * the HTML comment `<!--pg-custom-php:BASE64-->`, and _expand_custom_php()
 * later finds that comment anywhere in the rendered page and eval()s its
 * payload; _expand_shared_refs() and _expand_system_widgets() resolve
 * `<!--pg-shared-ref:ID-->` and `<!--pg-system-widget:ID-->` the same way.
 * The renderers emit a heading's, a paragraph's or a link's `text` raw, so
 * a node the operator may legitimately write is another way to put that
 * comment into the page — the node-kind gate above stops the code NODE, this
 * stops the code MARKER typed into ordinary text.
 *
 * Every string in the node is rewritten from `<!--pg-` to `<!-- pg-`, arrays
 * such as `_attrs` included. The inserted space is what the software already
 * uses for its inert diagnostic comments, and no expander matches it, while
 * the operator's text is otherwise left exactly as typed. Nodes of a locked
 * kind are skipped: they were restored from the stored tree, a designer wrote
 * them, and their source may legitimately carry a marker (a loop slot in a
 * custom_html node, for instance).
 *
 * A PHP open tag is the other way in: get_page_content.php evaluates the
 * assembled page when PHP_REGIONS is on, and a text prop is emitted into it
 * raw, so `<?` typed by a content-level operator would run on the server.
 * It is rewritten to `&lt;?` (pg_defuse_php_tags()), which the browser shows
 * as the same characters.
 *
 * `$value` is a node array or a bare string, so the same call serves the
 * whole accepted subtree and a single copied `text`.
 */
function _pg_dm_neutralise_markers(&$value)
{
    if (is_string($value)) {
        if (stripos($value, '<!--pg-') !== false) $value = str_ireplace('<!--pg-', '<!-- pg-', $value);
        if (strpos($value, '<?') !== false) $value = pg_defuse_php_tags($value);
        return;
    }
    if (!is_array($value)) return;
    if (_pg_dm_locked_kind($value) !== '') return;
    foreach ($value as &$v) {
        _pg_dm_neutralise_markers($v);
    }
    unset($v);
}

/**
 * The design a shared component opened on its own is drawn in: the one asked
 * for when it is a visual design, else the first design that places the
 * component on a page outside the recycle bin, else the first visual design.
 *
 * @param int   $asked       style id from the address, 0 for none
 * @param array $placements  pg_shared_component_usage() rows of the component
 * @param int[] $design_ids  the visual design style ids
 * @return int  0 when there is no visual design
 */
function pg_designer_component_style($asked, array $placements, array $design_ids)
{
    $designs = array();
    foreach ($design_ids as $id) {
        if ((int)$id > 0) $designs[(int)$id] = true;
    }
    if (isset($designs[(int)$asked])) return (int)$asked;
    foreach ($placements as $u) {
        if (empty($u['binned']) && isset($designs[(int)$u['style_id']])) return (int)$u['style_id'];
    }
    $first = array_keys($designs);
    sort($first);
    return $first ? (int)$first[0] : 0;
}

/**
 * A shared component this operator may open on its own in the designer: an
 * administrator or designer any component that is not a system widget, a
 * manager or user one opened to them (pg_shared_component_content_editable_ids()).
 * A user granted a component needs no folder right for it.
 *
 * @param int   $sid
 * @param array $user      validate_user() row
 * @param int   $style_id  the design asked for, 0 for none
 * @return array|string  array('id', 'name', 'style_id'), or the reason it is refused
 */
function pg_designer_component_entry($sid, $user, $style_id = 0)
{
    $sid = (int)$sid;
    $row = ($sid > 0) ? db_item("SELECT id, name, (system_region_config IS NOT NULL AND system_region_config != '') AS is_widget
                                 FROM shared_components WHERE id = '$sid' LIMIT 1") : null;
    if (!is_array($row) || !empty($row['is_widget'])) return lang('Record not found.');

    if (!pg_designer_is_full($user)) {
        $may = pg_shared_component_content_editable_ids($user, array($sid));
        if (empty($may[$sid])) return lang('Access denied.');
    }

    $usage = pg_shared_component_usage(array($sid));
    $style = pg_designer_component_style($style_id, isset($usage[$sid]) ? $usage[$sid] : array(), array_keys(pg_visual_design_style_ids()));
    if ($style <= 0) return lang('There is no design to open the shared component in.');

    return array('id' => $sid, 'name' => (string)$row['name'], 'style_id' => $style);
}

/**
 * Whether this operator may open a shared component on its own in the
 * designer (the edit link a converted common region shows in edit mode):
 * pg_designer_component_entry() without reading the component row. Answers
 * are kept for the request.
 *
 * @param array $user validate_user() row
 * @param int   $sid
 * @return bool
 */
function pg_designer_component_editable($user, $sid)
{
    static $known = array();

    $sid = (int)$sid;
    if ($sid <= 0 || !is_array($user)) return false;
    if (pg_designer_is_full($user)) return true;
    if (!isset($known[$sid])) {
        $known[$sid] = !empty(pg_shared_component_content_editable_ids($user, array($sid))[$sid]);
    }
    return $known[$sid];
}

<?php
/**
 * PineGrap - Enterprise Website Platform
 *
 * Originally developed as LiveSite by Camelback Web Architects.
 * Since 2017, maintained and evolved by Erdal Güral (Kodpen) under the name PineGrap.
 * The final LiveSite update (2019) has been integrated into PineGrap.
 * LiveSite remains available as a separate downloadable legacy version.
 *
 * @author      Camelback Web Architects
 *              Erdal Güral (Kodpen)
 * @link        https://livesite.com
 *              https://kodpen.com
 * @copyright   2001–2019 Camelback Consulting, Inc.
 *              2016–2025 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
$user = validate_user();
include_once('includes/designer_access.php');
// The editor is no longer designer-only. A manager or a user with content
// rights gets in at `content` level: text anywhere they may edit, plus the
// blocks an administrator marked as editable areas. What they may actually
// change is decided per node (client) and per save (server) — see
// includes/designer_access.php.
if (pg_designer_access($user) === PG_DESIGNER_ACCESS_NONE) {
    validate_area_access($user, 'designer');
}

// Stop early when the screen is opened without an existing record (stale
// link, hand-typed URL, row deleted meanwhile, an id sent as an array): a
// "not found" screen instead of PHP notices from the unchecked row below or
// an error page.
$id = is_scalar($_REQUEST['id'] ?? null) ? (int) $_REQUEST['id'] : 0;

// ?component=<id>: one shared component opened on its own, drawn in a design
// that places it (pg_designer_component_entry()). A content editor granted
// the component needs no folder right for it; Save writes the component only.
$component = null;
if (!$_POST && isset($_GET['component']) && is_scalar($_GET['component'])) {
    $component = pg_designer_component_entry((int) $_GET['component'], $user, $id);
    if (!is_array($component)) {
        output_error(h($component) . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.', 403);
    }
    $id = $component['style_id'];
    $_REQUEST['id'] = $id;
}

if (($id < 1) || ((int) db_value("SELECT COUNT(*) FROM style WHERE style_id = '" . $id . "'") < 1)) {
    output_error(lang('Record not found.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.', 404);
}

// One door for a classic style: a designer opening a row that is not a
// visual design (the designer home's card, the design chooser, an old link)
// goes to the move screen's dry run, never to an editor whose Save would
// convert the style alone (includes/fn/classic_style_door.php).
require_once(PG_FUNCTIONS_DIR . '/includes/fn/classic_style_door.php');
if (!$_POST) {
    $door_layout = db_value("SELECT style_layout FROM style WHERE style_id = '" . $id . "' LIMIT 1");
    $door = pg_classic_style_door($id, $door_layout, $user['role'], !empty($_GET['classic']), (bool)$component);
    if ($door !== '') {
        go(PATH . SOFTWARE_DIRECTORY . '/' . $door);
    }
    // A manager or user would get the editor of a classic row and have every
    // Save refused once the work was done: refused here, before the editor.
    $door_refusal = pg_classic_style_open_refusal($door_layout, $user['role'], (bool)$component);
    if ($door_refusal !== '') {
        output_error(h($door_refusal) . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.', 403);
    }
}

include_once('liveform.class.php');
include_once('includes/designer_screen.php');

// send_to goes into the form and back out through urlencode(): one value.
pg_request_single_values(array('send_to'));

$liveform = new liveform('edit_system_style', $_REQUEST['id']);
$liveform->assign_field_value('id', $_REQUEST['id']);
$liveform->assign_field_value('send_to', isset($_REQUEST['send_to']) ? $_REQUEST['send_to'] : '');

$style_id = (int)$liveform->get_field_value('id');

// Shared design fields. `style.*` so the asset columns added by the
// multi-page step of 2026.4.4 are picked up when present and simply absent
// when the database has not been upgraded yet.
$row = db_item(
    "SELECT style.*, user.user_username AS last_modified_username
     FROM style
     LEFT JOIN user ON style.style_user = user.user_id
     WHERE style.style_id = '$style_id'");
if (!$row) {
    output_error(lang('The style could not be found.'));
}

$style = array(
    'name'                              => trim((string)$row['style_name']),
    'theme_id'                          => $row['theme_id'],
    'collection'                        => $row['collection'],
    'social_networking_position'        => $row['social_networking_position'],
    'additional_body_classes'           => $row['additional_body_classes'],
    // get_page_content.php prints style_head only for a 'system' style: a
    // classic style (opened with ?classic=1) never
    // printed it, and Save makes it a design that prints the field. It
    // starts empty (pg_classic_style_design_columns()).
    'style_head'                        => (isset($row['style_head']) && (string)$row['style_type'] !== 'custom') ? $row['style_head'] : '',
    'style_empty_cell_width_percentage' => $row['style_empty_cell_width_percentage'],
    'style_custom_css'                  => _filter_orphan_designer_files(isset($row['style_custom_css'])   ? (string)$row['style_custom_css']   : ''),
    'style_custom_js'                   => _filter_orphan_designer_files(isset($row['style_custom_js'])    ? (string)$row['style_custom_js']    : ''),
    'style_custom_fonts'                => isset($row['style_custom_fonts']) ? (string)$row['style_custom_fonts'] : '',
    'last_modified_timestamp'           => $row['style_timestamp'],
    'last_modified_username'            => (string)$row['last_modified_username'],
    // Absent before 2026.4.5: every design until then was Bootstrap 5.
    'framework'                         => pg_design_framework_key(isset($row['style_framework']) ? $row['style_framework'] : ''),
    'template'                          => isset($row['style_template']) ? (string)$row['style_template'] : '',
    'template_version'                  => isset($row['style_template_version']) ? (string)$row['style_template_version'] : '',
    // Absent before 2026.4.5 (5.3): plain Bootstrap.
    'look'                              => pg_design_look_key(isset($row['style_look']) ? $row['style_look'] : ''),
    'palette'                           => pg_design_palette_key(isset($row['style_palette']) ? $row['style_palette'] : ''),
    // Absent before 2026.11.0 (11.0.186): no colour mode.
    'color_mode'                        => pg_design_color_mode_key(isset($row['style_color_mode']) ? $row['style_color_mode'] : ''),
    // Absent before 2026.4.8 (8.19): the tabs follow page_id.
    'tab_layout'                        => isset($row['style_tab_layout']) ? (string)$row['style_tab_layout'] : '',
    // Absent before 2026.11.0 (11.0.3): the design adds no meta tags.
    'meta_tags'                         => isset($row['style_meta_tags']) ? (string)$row['style_meta_tags'] : '',
);

// ?classic=1: a classic style opened from the style list. Its code is split
// around the page content into shared components framing every page that
// names the style, each page with a tree placing them around its own content
// (one component when the code has no page region); nothing is written to the
// pages or the style until Save, which makes the style a visual design
// (includes/fn/classic_style_design.php).
$classic = null;
if (!$_POST && !$component && !empty($_GET['classic'])) {
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/classic_style_design.php');
    $classic = pg_classic_style_design_open($style_id, $user);
    if ($classic['error'] !== '') {
        output_error(h($classic['error']) . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.', 403);
    }
    // The converting save is this open's alone (pg_classic_style_convert_refusal()).
    pg_classic_style_opened_mark($style_id);
    // The theme is not written for the designer's Bootstrap 5, and the
    // style's head files are the design's files now. The legacy key loads
    // no framework files, like a custom design, and marks the design as a
    // moved classic style; Save writes it (pg_classic_style_mark_design()).
    $style['framework']          = 'legacy';
    $style['style_custom_css']   = $classic['css'];
    $style['style_custom_js']    = $classic['js'];
    $style['style_custom_fonts'] = $classic['fonts'];
    $pages = $classic['pages'];
    $liveform->add_notice(h($classic['split']
        ? lang('The style opened in the Page Design Studio. The code before and after the page content is now shared components that frame its pages, and each page holds its own content in its tree. Nothing changes on the site until you save; saving makes the style a design.')
        : lang('The style opened in the Page Design Studio. Its code is now the shared component that frames its pages. Nothing changes on the site until you save; saving makes the style a design.')));
    foreach ($classic['warnings'] as $classic_warning) {
        $liveform->add_warning(h($classic_warning));
    }
} else {
    // Every page on this design, in creation order. Also performs the legacy
    // name-match link for designs saved by the single-page editor.
    $pages = pg_designer_load_pages($style_id, $style['name']);
}

// Bridge for designs that pre-date the migration AND have not been opened
// since: the assets are still on the (first) page. Read them from there so
// the assets panel is not empty on first open; the save writes them to the
// style and clears the page copies.
if (!$classic && $style['style_custom_css'] === '' && $style['style_custom_js'] === '' && $style['style_custom_fonts'] === '' && !empty($pages)) {
    $legacy = db_item(
        "SELECT page_custom_css, page_custom_js, page_custom_fonts FROM page
         WHERE page_id = '" . (int)$pages[0]['page_id'] . "' LIMIT 1");
    if (is_array($legacy)) {
        $style['style_custom_css']   = _filter_orphan_designer_files((string)$legacy['page_custom_css']);
        $style['style_custom_js']    = _filter_orphan_designer_files((string)$legacy['page_custom_js']);
        $style['style_custom_fonts'] = (string)$legacy['page_custom_fonts'];
    }
}

$from_pages = (isset($_GET['from']) && $_GET['from'] === 'pages')
           || ($liveform->field_in_session('from') && $liveform->get_field_value('from') === 'pages');

if (!$_POST) {
    if ($liveform->field_in_session('name') == FALSE) {
        $liveform->assign_field_value('name', $style['name']);
        $liveform->assign_field_value('theme_id', $style['theme_id']);
        $liveform->assign_field_value('additional_body_classes', $style['additional_body_classes']);
        $liveform->assign_field_value('collection', $style['collection']);
        $liveform->assign_field_value('style_head', $style['style_head']);
        $liveform->assign_field_value('style_empty_cell_width_percentage', $style['style_empty_cell_width_percentage']);
        if (SOCIAL_NETWORKING == TRUE) {
            $liveform->assign_field_value('social_networking_position', $style['social_networking_position']);
        }
    }

    // Deleting the design sends its live pages to the recycle bin and clears
    // the folders that use it (pg_designer_delete_design()); the button is
    // there for those who may do that, and the warning says what will happen.
    // A classic style opened to be moved (?classic=1) is no design yet: it
    // has no Delete here (pg_designer_delete_design() refuses it too).
    $delete_button = '';
    if (!$classic && pg_designer_is_full($user)) {
        $del_folders = (int)db_value("SELECT COUNT(folder_id) FROM folder WHERE folder_style = '$style_id' OR mobile_style_id = '$style_id'");
        // Once the bin holds styles the design goes there with its pages.
        require_once(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');
        if (pg_recycle_style_ready()) {
            $del_message = count($pages) > 0
                ? str_replace(array('{name}', '{n}'), array($style['name'], count($pages)), lang('The design "{name}" and its {n} page(s) will be moved to the Recycle Bin.'))
                : str_replace('{name}', $style['name'], lang('The design "{name}" will be moved to the Recycle Bin.'));
        } else {
            $del_message = str_replace('{name}', $style['name'], lang('The design "{name}" will be deleted.')) . ' '
                . (count($pages) > 0
                    ? str_replace('{n}', count($pages), lang('Its {n} page(s) will be moved to the Recycle Bin.'))
                    : lang('It has no pages.'));
        }
        if ($del_folders > 0) {
            $del_message .= ' ' . lang(array('string' => '{var:1} folder(s) use it as their default design; that setting will be cleared.', 'vars' => $del_folders));
        }
        // What its template made goes with it (pg_design_leftovers_plan()).
        if (pg_recycle_style_ready()) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/design_leftovers.php');
            $del_parts = pg_design_leftovers_plan(array($style_id));
            $del_parts = $del_parts[$style_id];
            if ($del_parts['folder_count'] > 0) {
                $del_message .= ' ' . lang(array('string' => 'The {var:1} component(s) and {var:2} folder(s) its template made will go with it; whatever another design or page uses stays.',
                                                 'vars'   => array(count($del_parts['components']), (int)$del_parts['folder_count'])));
            } elseif ($del_parts['components']) {
                $del_message .= ' ' . lang(array('string' => 'The {var:1} component(s) its template made will go with it; whatever another design or page uses stays.',
                                                 'vars'   => count($del_parts['components'])));
            }
        }
        // An item of the design's menu: the divider shares its <li>, so
        // whatever hides the item hides the divider with it.
        $delete_button = '<li class="sd-design-menu-del"><hr class="menu-divider"><button type="button" id="sd-delete-style" class="menu-item sd-menu-item-danger no-submit" data-confirm-content="' . h($del_message) . '"><span class="bi bi-trash me-3" aria-hidden="true"></span>' . lang('Delete') . '</button></li>';
    }

    $active = isset($_GET['page']) ? (int)$_GET['page'] : 0;
    if ($active <= 0 && !empty($pages)) {
        // The design's front page among the pages this operator may open, as
        // its card on the home shows it.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/design_front_page.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/designer_access.php');
        $rows = array();
        foreach ($pages as $key => $p) {
            if (pg_designer_page_access($p, $user) !== 'edit') continue;
            $rows[$key] = array('type' => $p['page_type'], 'home' => $p['page_home'], 'draft' => $p['page_draft'], 'folder' => $p['page_folder']);
        }
        $front = pg_design_front_page_key($rows);
        $active = (int)$pages[($front === null) ? 0 : $front]['page_id'];
    }

    pg_designer_screen_render(array(
        'mode'           => 'edit',
        'style_id'       => $style_id,
        'style'          => $style,
        'pages'          => $component ? array() : $pages,
        'component'      => $component,
        'active_page_id' => $component ? 0 : $active,
        'liveform'       => $liveform,
        'user'           => $user,
        'send_to'        => $liveform->get_field_value('send_to'),
        'from_pages'     => $from_pages,
        'delete_button'  => $component ? '' : $delete_button,
        // ?new_page / ?pick_page / ?copy_page from the design chooser.
        'start_action'   => pg_designer_start_action($user, $style_id),
        // A classic style's pages that take it from their folder: Save
        // converts them too unless the box is cleared.
        'classic_folder_pages' => $classic ? $classic['folder_pages'] : array(),
        // The frame's page tree for the blank tab of a classic style that no
        // page names as its own; '' otherwise.
        'classic_frame_tree'   => $classic ? $classic['frame_tree'] : '',
    ));

    $liveform->remove_form();

} else {
    validate_token_field();
    $liveform->add_fields_to_session();

    // Delete the design. The POST does not have to come from the toolbar,
    // so every check is the function's own; collab_key is this editor tab,
    // which must not count as somebody else having the design open.
    if (!empty($_POST['submit_delete'])) {
        $dd = pg_designer_delete_design($style_id, $user, isset($_POST['collab_key']) ? (string)$_POST['collab_key'] : '');
        if (!$dd['ok']) {
            output_error(h($dd['error']) . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
        }
        $dd_message = pg_designer_delete_design_message($dd);
        $liveform->remove_form();
        $lf_view = new liveform('view_system_styles');
        $lf_view->add_notice($dd_message);
        header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/view_system_styles.php');
        exit();
    }

    pg_designer_screen_post_once(array(
        'mode'       => 'edit',
        'style_id'   => $style_id,
        'liveform'   => $liveform,
        'user'       => $user,
        'from_pages' => $from_pages,
    ));
}
?>

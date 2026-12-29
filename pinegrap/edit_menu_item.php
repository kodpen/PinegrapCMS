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
 *              2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
$user = validate_user();
validate_area_access($user, 'user');

// Stop early when the screen is opened without an existing record (stale
// link, hand-typed URL, row deleted meanwhile, an id sent as an array): a
// "not found" screen instead of PHP notices from the unchecked row below or
// an error page. The id is the one the handlers act on (POST on a submit,
// GET on the form), never $_REQUEST, which a cookie named id can feed: the
// access check below would pass on one item while another was saved or
// deleted.
$requested_menu_item_id = $_POST ? ($_POST['id'] ?? '') : ($_GET['id'] ?? '');
$id = is_scalar($requested_menu_item_id) ? (int) $requested_menu_item_id : 0;
if (($id < 1) || ((int) db_value("SELECT COUNT(*) FROM menu_items WHERE id = '" . $id . "'") < 1)) {
    output_error(lang('Record not found.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.', 404);
}

// get menu id and name that menu item is in, to use for later
$query =
    "SELECT
        menus.id,
        menus.name,
        menu_items.name as menu_item_name,
        menu_items.parent_id,
        menu_items.link_page_id
    FROM menus
    LEFT JOIN menu_items ON menus.id = menu_items.menu_id
    WHERE menu_items.id = ?";
$result = db_q($query, array((string) $id)) or output_error('Query failed.');
$row = mysqli_fetch_assoc($result);

// Without a row every value below is empty and the queries further down read
// no menu. Stop here instead.
if (!$row) {
    output_error(lang('Sorry, the item could not be found.'), 404);
}

$menu_id = $row['id'];
$menu_name = $row['name'];
$menu_item_name = $row['menu_item_name'];
$parent_id = $row['parent_id'];

// if user has a user role and if they do not have access to this menu, output error
if (($user['role'] == 3) && (in_array($menu_id, get_items_user_can_edit('menus', $user['id'])) == FALSE)) {
    log_activity(lang(array('string'=>'access denied because user does not have access to edit menu item for menu ({var:1})','vars'=>$menu_name)), $_SESSION['sessionusername']);
    output_error(lang('Access denied.'));
}

include_once('liveform.class.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/menu_item_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
$liveform = new liveform('edit_menu_item', $id);

// The item as it is stored now: what the form is drawn from, and what a save
// is compared with.
$stored_item = pg_menu_item_form_stored($menu_id, $id);

if (!$_POST) {
    // if edit menu item screen has not been submitted already, pre-populate fields with data
    $typed = isset($_SESSION['software']['liveforms']['edit_menu_item'][$id]);

    if (!$typed) {
        // Assign the values to the fields.
        $liveform->assign_field_value('name', $stored_item['name']);
        $liveform->assign_field_value('link_page_id', $stored_item['link_page_id']);
        $liveform->assign_field_value('link_url', $stored_item['link_url']);
        $liveform->assign_field_value('link_target', $stored_item['link_target']);
        $liveform->assign_field_value('security', $stored_item['security']);
        $liveform->set('class', $stored_item['class']);

        // The position is the item printed just above this one; the first
        // item on its level has nothing above it.
        $liveform->assign_field_value('sort_order', $stored_item['sort_order']);
    }
    
    // After a refused save the form shows the parent that was posted.
    $selected_parent_id = $liveform->field_in_session('parent_id') ? (int) $liveform->get_field_value('parent_id') : (int) $parent_id;
    $parent_id_options = get_menu_item_options($menu_id, $id, 0, 1, $selected_parent_id);
    
    // The Position options: Top, then every other item of this level.
    $query =
        "SELECT
            id,
            name
        FROM menu_items
        WHERE
            (id != ?)
            AND (menu_id = ?)
            AND (parent_id = ?)
        ORDER BY sort_order, id";
    $result = db_q($query, array((string) $id, (string) $menu_id, (string) $parent_id)) or output_error('Query failed.');
    
    $level_rows = array();

    while ($row = mysqli_fetch_assoc($result)) {
        $level_rows[] = $row;
    }

    $sort_order_options = pg_menu_item_form_position_options($level_rows);
    
    $items_url = 'view_menu_items.php?id=' . (int) $menu_id . '&from=' . urlencode((string) ($_GET['from'] ?? '')) . '&send_to=' . urlencode((string) ($_GET['send_to'] ?? ''));

    // Delete removes the items under this one too, so the Summary counts
    // those of this menu: another menu's item never goes with it.
    $child_count = (int) db_value("SELECT COUNT(*) FROM menu_items WHERE parent_id = '" . (int) $id . "' AND menu_id = '" . (int) $menu_id . "'");

    // Every item under this one as the screen is drawn: Delete asks again
    // when more came meanwhile.
    $items_under = implode(',', array_slice(pg_menu_item_subtree_ids($id, pg_menu_item_parents($menu_id)), 1));

    print pg_page_shell([
        'title'=> lang('Edit Menu Item'),
        'extra classes'=>'design pg-measure-edit',
        'icon'=>'design',
        'heading'=>lang('Edit Menu Item'),
        'heading_description' => lang('Define the label to display for this menu item and where it links to.'),
        'cancel'=>array('enable'=>'true','url'=>'view_menu_items.php?id=' . (int)$menu_id . '&from=' . urlencode((string)($_GET['from'] ?? '')) . '&send_to=' . urlencode((string)($_GET['send_to'] ?? ''))),
        'breadcrumb' => array(
            array('label' => lang('All Menus'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_menus.php'),
            array('label' => lang('Edit Menu'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_menu_items.php?id=' . (int) $menu_id . '&from=' . urlencode((string) ($_GET['from'] ?? '')) . '&send_to=' . urlencode((string) ($_GET['send_to'] ?? ''))),
            array('label' => lang('Edit Menu Item')),
        ),
    ]) . '
<main id="content" class="container-fluid">
            <div class="row">
            <div class="col-12">
                ' . $liveform->output_errors() . '
                ' . $liveform->get_warnings() . '
                ' . $liveform->output_notices() . '
                <form name="form" action="edit_menu_item.php" method="post"' . pg_record_form_attributes('menu_item', $id, $typed) . '>
                    ' . get_token_field() . '
                    <input type="hidden" name="from" value="' . h(($_GET['from'] ?? '')) . '" />
                    <input type="hidden" name="send_to" value="' . h(($_GET['send_to'] ?? '')) . '" />
                    <input type="hidden" name="id" value="' . $id . '" />
                    <input type="hidden" name="items_under" value="' . h($items_under) . '" />
                    <input type="hidden" name="item_was" value="' . h(encode_json($stored_item)) . '" />
                    <input type="hidden" id="menu_id" name="menu_id" value="' . h($menu_id) . '" />
                    ' . pg_menu_item_form_layout(
                        pg_menu_item_form_cards($liveform, array(
                            'parent_id_options' => $parent_id_options,
                            'menu_name' => $menu_name,
                            'menu_url' => h($items_url),
                            'status' => pg_menu_item_form_children_status($child_count),
                            'extra' => '
                                        <div class="col-12 md:col-6 my-3">
                                            <label for="sort_order" class="form-label">' . lang('Position') . '</label>
                                            ' . $liveform->output_field(array('type'=>'select', 'id'=>'sort_order', 'name'=>'sort_order', 'class'=>'form-control', 'options'=>$sort_order_options, 'aria-describedby'=>'sort_order_hint')) . '
                                            <div class="form-text d-none" id="sort_order_hint">' . lang('On a new parent the item goes last on its level.') . '</div>
                                        </div>
                                        <script>
                                            // The positions are those of the stored level, so they are
                                            // set aside while another parent is chosen.
                                            (function () {
                                                var storedParent = ' . encode_json((string) (int) $parent_id) . ';
                                                function syncPosition() {
                                                    var moved = $("#parent_id").val() !== storedParent;
                                                    $("#sort_order").prop("disabled", moved);
                                                    $("#sort_order_hint").toggleClass("d-none", !moved);
                                                }
                                                $("#parent_id").on("change", syncPosition);
                                                syncPosition();
                                            })();
                                        </script>',
                        )),
                        '
                                        ' . pg_save_bar_return_button() . '
                                        <button type="submit" name="submit_delete" value="Delete" formnovalidate class="btn my-1 btn-solid theme-danger" data-confirm-content="' . lang(array('string'=>'WARNING: This {var:1} will be permanently deleted.','vars'=>array(lang('menu item and all menu items underneath it')))) . '"><i class="bi bi-trash me-3" aria-hidden="true"></i><span class="pg-btn-label">' . lang(array('string'=>'Delete') ) . '</span></button>
                                        <button type="submit" id="submit_save" name="submit_save" value="Save" class="btn my-1 btn-solid theme-success"><i class="bi bi-floppy me-3" aria-hidden="true"></i><span class="pg-btn-label">' . lang(array('string'=>'Save') ) . '</span></button>') . '
                </form>
            </div>
        </div>
    
</main>' .
    output_footer();
    
    $liveform->remove_form();

} else {
    validate_token_field();

    // A field posted as a list (name[]=x) would be saved as "Array".
    pg_request_refuse_lists($liveform, 'edit_menu_item.php?id=' . $id . '&from=' . urlencode((string) ($_POST['from'] ?? '')) . '&send_to=' . urlencode((string) ($_POST['send_to'] ?? '')));
    
    // A field nobody moved on this form keeps what another editor saved
    // meanwhile: an old form put a moved item and an old link back.
    $_POST = pg_menu_item_form_keep_unmoved($_POST, $_POST['item_was'] ?? null, $stored_item);

    // if menu_item was selected for deletion
    if (($_POST['submit_delete'] ?? '') == 'Delete') {
        // The item and every item under it in this menu, read in one query:
        // an item of another menu that names one of them as its parent (old
        // data) is not this menu's and stays.
        $parent_of = pg_menu_item_parents($menu_id);

        $delete_ids = pg_menu_item_subtree_ids($id, $parent_of);

        // Items another editor moved under this one after the screen was
        // drawn are not deleted unseen: the screen comes back with their
        // names, and a second Delete removes them too.
        $unseen_ids = pg_menu_item_unseen_ids($_POST['items_under'] ?? null, $delete_ids, $id);

        if ($unseen_ids) {
            $unseen_names = db_values("SELECT name FROM menu_items WHERE id IN (" . implode(',', $unseen_ids) . ") ORDER BY sort_order, id");

            $liveform->add_fields_to_session();
            $liveform->mark_error('items_under', lang(array('string' => 'Nothing was deleted: these items came under this one after the page was opened: {var:1}. Press Delete again to delete them with it.', 'vars' => h(implode(', ', $unseen_names)))));

            header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . SOFTWARE_DIRECTORY . '/edit_menu_item.php?id=' . $id . '&from=' . urlencode($_POST['from'] ?? '') . '&send_to=' . urlencode($_POST['send_to'] ?? ''));
            exit();
        }

        if ($delete_ids) {
            $audit_before = pg_audit_fetch_many('menu_items', $delete_ids);
            db_q("DELETE FROM menu_items WHERE id IN (" . implode(',', array_map('intval', $delete_ids)) . ") AND menu_id = ?", array((string) (int) $menu_id)) or output_error('Query failed.');
            pg_audit_record_many('delete', 'menu_items', $audit_before);
        }

        pg_menu_item_form_touch_menu($menu_id, $user['id']);

        log_activity(lang(array('string'=>'menu item ({var:1}) on menu ({var:2}) was deleted','vars'=>array($menu_item_name,$menu_name))), $_SESSION['sessionusername']);
        
        include_once('liveform.class.php');
        $liveform->remove_form();
        $liveform_view_menu_items = new liveform('view_menu_items');
        $liveform_view_menu_items->add_notice(lang('The menu item has been deleted.'));

        // forward user to view menu items screen
        header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . SOFTWARE_DIRECTORY . '/view_menu_items.php?id=' . $menu_id . '&from=' . urlencode($_POST['from'] ?? '') . '&send_to=' . urlencode($_POST['send_to'] ?? ''));
        
        
        
    // else menu item was not selected for deletion
    } else {
        $liveform->add_fields_to_session();
        
        $liveform->validate_required_field('name', lang('Name is required.'));
        
        // An address a browser would run, or one the external API refuses, is
        // refused here too; a chosen page blanks the URL, so it is not checked.
        $url_problem = empty($_POST['link_page_id']) ? pg_menu_item_url_problem($_POST['link_url'] ?? '') : '';
        if ($url_problem !== '') {
            $liveform->mark_error('link_url', $url_problem);
        }

        // The parent select only offers items of this menu outside the item's
        // own subtree; a posted id inside it would store a cycle that hides
        // the item and everything below it.
        if (!pg_menu_item_parent_allowed($menu_id, $id, $_POST['parent_id'] ?? '0', pg_menu_item_parent_lookup())) {
            $liveform->mark_error('parent_id', lang('Please choose a parent menu item of this menu.'));
        }

        // The column holds 255 characters and would cut a longer list mid-class.
        if (mb_strlen((string) ($_POST['class'] ?? ''), 'UTF-8') > 255) {
            $liveform->mark_error('class', lang('Classes can be at most 255 characters long.'));
        }

        // if there is an error, forward user back to edit menu screen
        if ($liveform->check_form_errors() == true) {
            header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . SOFTWARE_DIRECTORY . '/edit_menu_item.php?id=' . $id . '&from=' . urlencode($_POST['from'] ?? '') . '&send_to=' . urlencode($_POST['send_to'] ?? ''));
            exit();
        }
        
        // A chosen page wins over the URL.
        $link = pg_menu_item_form_link($_POST);
        $link_page_id = $link['link_page_id'];
        $link_url = pg_menu_item_url_stored($link['link_url'], PATH);
        
        // The position list belongs to the stored level: on a new parent the
        // item goes last on its new level.
        $new_parent_id = (int) ($_POST['parent_id'] ?? 0);
        $parent_changed = ($new_parent_id !== (int) $parent_id);
        
        // update menu item
        $audit_before = pg_audit_fetch('menu_items', $id);
        $query =
            "UPDATE menu_items
            SET
                name = ?,
                parent_id = ?,
                link_page_id = ?,
                link_url = ?,
                link_target = ?,
                security = ?,
                class = ?,
                last_modified_user_id = ?,
                last_modified_timestamp = UNIX_TIMESTAMP()
            WHERE id = ?";
        $result = db_q($query, array((string) ($_POST['name'] ?? ''), (string) $new_parent_id, (string) $link_page_id, (string) $link_url, pg_menu_item_form_link_target($_POST['link_target'] ?? ''), (string) ($_POST['security'] ?? ''), (string) ($_POST['class'] ?? ''), (string) $user['id'], (string) $id)) or output_error('Query failed.');
        pg_audit_record('update', 'menu_items', (int) $id, $audit_before);
        
        pg_menu_item_form_touch_menu($menu_id, $user['id']);
        
        /* begin: update sort orders for menu items */
        $sibling_ids = array();
        
        // get all menu items other than the menu item that is currently being edited
        $query =
            "SELECT id
            FROM menu_items
            WHERE 
                (menu_id = ?)
                AND (parent_id = ?)
                AND (id != ?)
            ORDER BY sort_order, id";
        $result = db_q($query, array((string) $menu_id, (string) $new_parent_id, (string) $id)) or output_error('Query failed.');
        
        while ($row = mysqli_fetch_assoc($result)) {
            $sibling_ids[] = $row['id'];
        }
        
        $menu_items = pg_menu_item_form_level_order($sibling_ids, $id, (string) ($_POST['sort_order'] ?? ''), $parent_changed);
        
        $count = 1;
        
        // loop through all menu items in order to update sort order
        foreach ($menu_items as $key => $current_menu_id) {
            // update sort order for menu item
            $query =
                "UPDATE menu_items
                SET sort_order = ?
                WHERE id = ?";
            $result = db_q($query, array((string) $count, (string) $current_menu_id)) or output_error('Query failed.');
            
            $count++;
        }
        
        /* end: update sort orders for menu items */

        // The menu's names in the languages that translate on save.
        pg_tr_owner_auto_saved('menu', (int) $menu_id, (int) $user['id']);

        log_activity(lang(array('string'=>'menu item ({var:1}) on menu ({var:2}) was modified','vars'=>array($_POST['name'],$menu_name) )), $_SESSION['sessionusername']);

        include_once('liveform.class.php');
        $liveform_view_menu_items = new liveform('view_menu_items');
        $liveform_view_menu_items->add_notice(lang('The menu item has been saved.'));

        // forward user to view menu items screen
        header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/view_menu_items.php?id=' . $menu_id . '&from=' . urlencode($_POST['from'] ?? '') . '&send_to=' . urlencode($_POST['send_to'] ?? ''));
        
        $liveform->remove_form();
    }
}
?>
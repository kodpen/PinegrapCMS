<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The page type settings of a classic page that lives in a visual design.
 *
 * edit_page.php sends every visual-design page to the designer, so the
 * page's type fields (the "System Options" card) and its Layout Type radio
 * are reached from the designer's settings modal instead: the pane there
 * reads and saves them through edit_page.php?properties=1, which answers in
 * JSON. The rights are those of edit_page.php: edit access to the page's
 * folder and the right to set the page's type.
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
 * Whether the designer pane has anything to show for a page type: fields of
 * its own (a <type>_pages table) or a Layout Type. A standard page has
 * neither, nor do the few system types such as logout or error.
 *
 * @param string $page_type
 * @return bool
 */
function pg_page_type_pane_has_fields($page_type)
{
    return ($page_type !== 'standard')
        && (check_for_page_type_properties($page_type) || check_if_page_type_supports_layout($page_type));
}

/**
 * The classic editors of a page type's own forms and views, as the button bar
 * of edit_page.php offers them: the custom form's fields, the form list and
 * item views, the custom shipping and billing forms once switched on. The
 * caller adds send_to.
 *
 * @param string $page_type
 * @param int    $page_id
 * @return array  Each with 'label' and 'url'
 */
function pg_page_type_pane_links($page_type, $page_id)
{
    $base = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/';
    $page_id = (int) $page_id;
    $stored = check_for_page_type_properties($page_type) ? get_page_type_properties($page_id, $page_type) : array();
    $links = array();

    switch ($page_type) {
        case 'custom form':
            $links[] = array('label' => lang('Edit Custom Form'), 'url' => $base . 'view_fields.php?page_id=' . $page_id);
            break;

        case 'form list view':
            $links[] = array('label' => lang('Edit Form List View'), 'url' => $base . 'edit_form_list_view.php?page_id=' . $page_id);
            break;

        case 'form item view':
            $links[] = array('label' => lang('Edit Form Item View'), 'url' => $base . 'edit_form_item_view.php?page_id=' . $page_id);
            break;

        case 'express order':
            if (!empty($stored['shipping_form'])) {
                $links[] = array('label' => lang('Edit Custom Shipping Form'), 'url' => $base . 'view_fields.php?page_id=' . $page_id . '&form_type=shipping');
            }

            if (($stored['form'] ?? '') == '1') {
                $links[] = array('label' => lang('Edit Custom Billing Form'), 'url' => $base . 'view_fields.php?page_id=' . $page_id . '&form_type=billing');
            }

            break;

        case 'shipping address and arrival':
            if (($stored['form'] ?? '') == '1') {
                $links[] = array('label' => lang('Edit Custom Shipping Form'), 'url' => $base . 'view_fields.php?page_id=' . $page_id);
            }

            break;

        case 'billing information':
            if (($stored['form'] ?? '') == '1') {
                $links[] = array('label' => lang('Edit Custom Billing Form'), 'url' => $base . 'view_fields.php?page_id=' . $page_id);
            }

            break;
    }

    return $links;
}

/**
 * The module a page type belongs to: 'forms', 'calendars', 'ecommerce' or
 * 'affiliate_program', '' for a type that needs none. The same types
 * select_page_type() leaves out of the picker while the module is off. Pure.
 *
 * @param string $page_type
 * @return string
 */
function pg_page_type_module($page_type)
{
    $modules = array(
        'custom form' => 'forms',
        'custom form confirmation' => 'forms',
        'form list view' => 'forms',
        'form item view' => 'forms',
        'form view directory' => 'forms',
        'calendar view' => 'calendars',
        'calendar event view' => 'calendars',
        'catalog' => 'ecommerce',
        'catalog detail' => 'ecommerce',
        'express order' => 'ecommerce',
        'order form' => 'ecommerce',
        'shopping cart' => 'ecommerce',
        'shipping address and arrival' => 'ecommerce',
        'shipping method' => 'ecommerce',
        'billing information' => 'ecommerce',
        'order preview' => 'ecommerce',
        'order receipt' => 'ecommerce',
        'view order' => 'ecommerce',
        'update address book' => 'ecommerce',
        'affiliate sign up form' => 'affiliate_program',
        'affiliate sign up confirmation' => 'affiliate_program',
        'affiliate welcome' => 'affiliate_program',
    );

    return $modules[(string) $page_type] ?? '';
}

/**
 * Whether the module a page type belongs to is switched on; true for a type
 * that needs none.
 *
 * @param string     $page_type
 * @param array|null $modules pg_page_type_module() name => on; null reads the
 *                            site's switches, one not defined counting as on
 * @return bool
 */
function pg_page_type_module_on($page_type, $modules = null)
{
    $module = pg_page_type_module($page_type);

    if ($module === '') {
        return true;
    }

    if ($modules === null) {
        $constant = strtoupper($module);

        return !defined($constant) || (constant($constant) == true);
    }

    return !empty($modules[$module]);
}

/**
 * Whether a user may set a page to the given type: roles above basic user may
 * set any type, a basic user needs the type's own right. edit_page.php and
 * the designer pane ask the same question.
 *
 * Nobody sets a type whose module is switched off. The type picker does not
 * offer it, so a page of that type opened on "Standard", and saving the page,
 * for its title say, made it a standard page and dropped its type's settings.
 * Edit Page now draws no picker for it, and the save keeps type and settings.
 *
 * @param array      $user       The signed-in user (validate_user())
 * @param string     $page_type
 * @param array|null $modules    See pg_page_type_module_on()
 * @return bool
 */
function pg_page_type_user_may_set($user, $page_type, $modules = null)
{
    if (!pg_page_type_module_on($page_type, $modules)) {
        return false;
    }

    if ((int) $user['role'] < 3) {
        return true;
    }

    if ($page_type == 'standard') {
        return true;
    }

    // Calendar pages also need the calendars right.
    if (($page_type == 'calendar view') || ($page_type == 'calendar event view')) {
        if (empty($user['manage_calendars'])) {
            return false;
        }
    }

    $rights = array(
        'email a friend' => 'set_page_type_email_a_friend',
        'folder view' => 'set_page_type_folder_view',
        'photo gallery' => 'set_page_type_photo_gallery',
        'catalog' => 'set_page_type_catalog',
        'catalog detail' => 'set_page_type_catalog_detail',
        'express order' => 'set_page_type_express_order',
        'order form' => 'set_page_type_order_form',
        'shopping cart' => 'set_page_type_shopping_cart',
        'shipping address and arrival' => 'set_page_type_shipping_address_and_arrival',
        'shipping method' => 'set_page_type_shipping_method',
        'billing information' => 'set_page_type_billing_information',
        'order preview' => 'set_page_type_order_preview',
        'order receipt' => 'set_page_type_order_receipt',
        'custom form' => 'set_page_type_custom_form',
        'custom form confirmation' => 'set_page_type_custom_form_confirmation',
        'form list view' => 'set_page_type_form_list_view',
        'form item view' => 'set_page_type_form_item_view',
        'form view directory' => 'set_page_type_form_view_directory',
        'calendar view' => 'set_page_type_calendar_view',
        'calendar event view' => 'set_page_type_calendar_event_view',
    );

    return isset($rights[$page_type]) && !empty($user[$rights[$page_type]]);
}

/**
 * Whether a pane save names another type than the page has now: the fields
 * were drawn for the type the pane loaded, and saved as the stored type they
 * would set that type's settings to its empty defaults. A post that names no
 * type is refused as well.
 *
 * @param mixed  $posted  The posted page_type (the type the pane loaded)
 * @param string $stored  The page's type now
 * @return bool
 */
function pg_page_type_pane_type_changed($posted, $stored)
{
    return !is_string($posted) || ($posted === '') || ($posted !== (string) $stored);
}

/**
 * The page type a form post names, or $fallback when it names none: a
 * string that is one of the page types (get_page_type_names()). The column
 * is an enum, so any other value would fail the write or store an empty
 * type, and an array would stop the request.
 *
 * @param mixed  $posted   The posted type
 * @param string $fallback The type to keep instead
 * @return string
 */
function pg_page_type_posted($posted, $fallback)
{
    if (is_string($posted) && (get_page_type_name($posted) !== null)) {
        return $posted;
    }

    return (string) $fallback;
}

/**
 * The rows a page keeps for its type, which go when the type changes: the
 * type's own options row and the records it keeps beside it (the calendars
 * a calendar page shows, a form list view's filters, browse fields and
 * directory links, a directory's form list views). Left behind, they came
 * back when the page took the type again: a calendar page showed calendars
 * nobody ticked, and a form list view filtered the new form's records by
 * the old form's fields, which its editor no longer lists. The page's
 * custom form fields stay: a custom form with submitted forms keeps its
 * type, and the fields are what a page set back to its form finds. Pure.
 *
 * @param string $current_type The type the page has
 * @param string $new_type     The type it is saved as
 * @return array  Each array(table, page id column), none for the same type
 */
function pg_page_type_change_leftovers($current_type, $new_type)
{
    $current_type = (string) $current_type;

    if ($current_type === (string) $new_type) {
        return array();
    }

    $rows = array();

    // The table name comes from the page type list, never from the request.
    if (check_for_page_type_properties($current_type)) {
        $rows[] = array(str_replace(' ', '_', $current_type) . '_pages', 'page_id');
    }

    switch ($current_type) {
        case 'form list view':
            $rows[] = array('form_view_directories_form_list_views_xref', 'form_list_view_page_id');
            $rows[] = array('form_list_view_filters', 'page_id');
            $rows[] = array('form_list_view_browse_fields', 'page_id');
            break;

        case 'form view directory':
            $rows[] = array('form_view_directories_form_list_views_xref', 'form_view_directory_page_id');
            break;

        case 'calendar view':
            $rows[] = array('calendar_views_calendars_xref', 'page_id');
            break;

        case 'calendar event view':
            $rows[] = array('calendar_event_views_calendars_xref', 'page_id');
            break;
    }

    return $rows;
}

/**
 * Deletes what a page kept for its old type when its type changes
 * (pg_page_type_change_leftovers()). edit_page.php and the Pages list's
 * quick edit change a page's type through it.
 *
 * @param string $current_type
 * @param string $new_type
 * @param int    $page_id
 * @return bool  false when a delete failed; the caller answers it in its
 *               own way (an error page, or JSON)
 */
function pg_page_type_change_drop($current_type, $new_type, $page_id)
{
    foreach (pg_page_type_change_leftovers($current_type, $new_type) as $row) {
        if (db_q("DELETE FROM " . $row[0] . " WHERE " . $row[1] . " = ?", array((string) (int) $page_id)) === false) {
            return false;
        }
    }

    return true;
}

/**
 * The layout type a save leaves on the page, as edit_page.php decides it: a
 * type without a layout keeps what it has; administrators and designers pick
 * either one, everybody else may only go back to the system layout.
 *
 * @param string $page_type
 * @param mixed  $posted   The posted layout_type
 * @param string $current  The stored layout_type
 * @param int    $role     The user's role
 * @return string
 */
function pg_page_type_pane_layout_type($page_type, $posted, $current, $role)
{
    if (!is_string($posted) || !in_array($posted, array('system', 'custom'), true)) {
        return $current;
    }

    if (!check_if_page_type_supports_layout($page_type)) {
        return $current;
    }

    if (((int) $role < 2) || ($posted == 'system')) {
        return $posted;
    }

    return $current;
}

/**
 * The custom form Grant Offer properties a save writes: the four posted
 * fields for a user with the commerce right, nothing for anyone else, so an
 * update keeps the stored offer and a crafted post changes nothing.
 *
 * @param array $post
 * @param bool  $may_manage_commerce  USER_MANAGE_ECOMMERCE
 * @return array
 */
function pg_page_type_offer_properties($post, $may_manage_commerce)
{
    if (!$may_manage_commerce) {
        return array();
    }

    return array(
        'offer' => $post['custom_form_offer'] ?? 0,
        'offer_id' => $post['custom_form_offer_id'] ?? '',
        'offer_days' => $post['custom_form_offer_days'] ?? '',
        'offer_eligibility' => $post['custom_form_offer_eligibility'] ?? '',
    );
}

/**
 * The settings a basic user chose on Create Page that are out of their
 * reach, as field => message: a custom form's contact group or private
 * folder, a form list or item view's custom form. Edit Page keeps the stored
 * one and says so; a new page has nothing stored to keep, so the save is
 * refused with what was typed rather than creating the page with the
 * setting quietly emptied. Pure: the rights come as callables.
 *
 * @param string   $page_type      The type the page is saved as
 * @param array    $source         The posted fields
 * @param int      $role           The user's role
 * @param callable $contact_group  int id => bool, the user may use the group
 * @param callable $edit_folder    int id => bool, the user may edit the folder
 * @param callable $page_folder    int page id => the page's folder id
 * @return array
 */
function pg_page_type_create_reach_errors($page_type, $source, $role, $contact_group, $edit_folder, $page_folder)
{
    if ((int) $role < 3) {
        return array();
    }

    $id = function ($field) use ($source) {
        $value = $source[$field] ?? '';

        return (is_scalar($value) && (preg_match('/^\d{1,10}$/', trim((string) $value)) === 1)) ? (int) $value : 0;
    };

    $errors = array();

    switch ($page_type) {
        case 'custom form':
            $group = $id('custom_form_contact_group_id');

            if (($group > 0) && !$contact_group($group)) {
                $errors['custom_form_contact_group_id'] = lang('You do not have access to the contact group you selected. Please select another contact group.');
            }

            $folder = $id('custom_form_private_folder_id');

            if (($folder > 0) && !$edit_folder($folder)) {
                $errors['custom_form_private_folder_id'] = lang('You do not have edit access to the private folder you selected. Please select another folder.');
            }

            break;

        case 'form list view':
        case 'form item view':
            $field = str_replace(' ', '_', $page_type) . '_custom_form_page_id';
            $form = $id($field);

            if (($form > 0) && !$edit_folder((int) $page_folder($form))) {
                $errors[$field] = lang('You do not have access to the custom form you selected. Please select another custom form.');
            }

            break;
    }

    return $errors;
}

/**
 * The post of a search results page with its product search put back as
 * stored while the shop is off: the form draws those rows only while it is
 * on, and a row that is not drawn posts nothing, which would switch the
 * product search off and drop the page's tag cloud keywords. Pure.
 *
 * @param array $post
 * @param array $stored  the page's row (get_page_type_properties()), empty
 *                       for a page that was no search results page
 * @param bool  $shop_on ECOMMERCE
 * @return array
 */
function pg_page_type_search_results_post($post, $stored, $shop_on)
{
    if ($shop_on || !$stored) {
        return $post;
    }

    foreach (array('search_catalog_items', 'product_group_id', 'catalog_detail_page_id') as $column) {
        $post['search_results_' . $column] = (string) ($stored[$column] ?? '');
    }

    return $post;
}

/**
 * The properties a save writes for a page type, read from $_POST and held to
 * the access rules of edit_page.php: a basic user keeps the stored contact
 * group, private folder or custom form when the posted one is out of their
 * reach, and the offer fields are left out of the row without the commerce
 * right (pg_page_type_offer_properties()), so the stored offer is kept.
 * edit_page.php and the designer pane both save through it.
 *
 * @param string $page_type
 * @param int    $page_id
 * @param array  $user  The signed-in user (validate_user())
 * @return array 'properties'  the row for the type's table,
 *               'errors'      messages for what was kept as stored,
 *               'before'      the custom form switches as stored before the
 *                             save (express order 'shipping_form', 'form';
 *                             'shipping_address_and_arrival_form';
 *                             'billing_information_form'), to tell whether
 *                             one was just switched on
 */
function pg_page_type_properties_for_save($page_type, $page_id, $user)
{
    if ($page_type == 'search results') {
        $_POST = pg_page_type_search_results_post($_POST, get_page_type_properties($page_id, $page_type) ?: array(), ECOMMERCE == true);
    }

    $properties = pg_page_form_type_properties_from_post($page_type, $page_id);
    $errors = array();
    $old_properties = array();
    $current_shipping_address_and_arrival_form = '';
    $current_billing_information_form = '';

    switch ($page_type) {
        case 'custom form':
            $new_contact_group_id = $properties['contact_group_id'];
            
            // if user has a user role, then verify that user has access to contact group that was selected
            if ($user['role'] == 3) {
                // get current contact group id
                $current_contact_group_id = db_value(
                    "SELECT contact_group_id
                    FROM custom_form_pages
                    WHERE page_id = '" . escape($page_id) . "'");
                
                // if contact group is trying to be changed
                // and a contact group was selected
                // and user does not have access to contact group,
                // then don't allow contact group to be changed
                if (($new_contact_group_id != $current_contact_group_id) && ($new_contact_group_id) && (validate_contact_group_access($user, $new_contact_group_id) == false)) {
                    $new_contact_group_id = $current_contact_group_id;
                    $errors[] = lang('The contact group for the custom form could not be changed, because you do not have access to the contact group you selected.');
                    log_activity(lang('access denied to change contact group for custom form because user did not have access to contact group'), $_SESSION['sessionusername']);
                }
            }

            $properties['contact_group_id'] = $new_contact_group_id;

            $new_private_folder_id = $properties['private_folder_id'];
            
            // If user has a user role, then verify that user has access to the selected private folder.
            if (USER_ROLE == 3) {
                $old_private_folder_id = db_value(
                    "SELECT private_folder_id
                    FROM custom_form_pages
                    WHERE page_id = '" . escape($page_id) . "'");
                
                // If the user is trying to change the private folder to a folder
                // that he/she does not have edit access to,
                // then don't allow folder to be set and log activity.
                if (
                    ($new_private_folder_id != $old_private_folder_id)
                    && ($new_private_folder_id)
                    && (check_edit_access($new_private_folder_id) == false)
                ) {
                    $new_private_folder_id = $old_private_folder_id;
                    $errors[] = lang('The private folder for the custom form could not be changed, because you do not have edit access to the folder you selected.');
                    log_activity(lang('access denied to change private folder for custom form because user did not have edit access to folder'), $_SESSION['sessionusername']);
                }
            }

            $properties['private_folder_id'] = $new_private_folder_id;

            // The Grant Offer fields are drawn only for a user with the commerce
            // right; for anyone else they stay out of the row, so the stored
            // offer is kept (an insert takes the column defaults).
            if (ECOMMERCE) {
                $properties = array_merge($properties, pg_page_type_offer_properties($_POST, USER_MANAGE_ECOMMERCE));
            }
            
            break;
        
        case 'form list view':
        case 'form item view':
            $new_custom_form_page_id = $properties['custom_form_page_id'];
            $page_type_table_name = str_replace(' ', '_', $page_type) . '_pages';
            
            // if user has a user role, then verify that user has access to custom form that was selected
            if ($user['role'] == 3) {
                // get current custom form
                $current_custom_form_page_id = db_value(
                    "SELECT custom_form_page_id
                    FROM $page_type_table_name
                    WHERE
                        (page_id = '" . escape($page_id) . "')
                        AND (collection = 'a')");
                
                // get folder of new custom_form
                $new_custom_form_folder_id = db_value(
                    "SELECT page_folder
                    FROM page
                    WHERE page_id = '" . escape($new_custom_form_page_id) . "'");
                
                // if custom form is trying to be changed and user does not have access to custom form, don't allow custom form to be changed
                if (($new_custom_form_page_id != $current_custom_form_page_id) && (pg_page_edit_access($new_custom_form_page_id, $new_custom_form_folder_id) == false)) {
                    $new_custom_form_page_id = $current_custom_form_page_id;

                    if ($page_type == 'form list view') {
                        $errors[] = lang('The custom form for the form list view could not be changed, because you do not have access to the custom form you selected.');
                        log_activity(lang('access denied to change custom form for form list view because user did not have access to modify folder that custom form was in'), $_SESSION['sessionusername']);
                    } else {
                        $errors[] = lang('The custom form for the form item view could not be changed, because you do not have access to the custom form you selected.');
                        log_activity(lang('access denied to change custom form for form item view because user did not have access to modify folder that custom form was in'), $_SESSION['sessionusername']);
                    }
                }
            }
            
            $properties['custom_form_page_id'] = $new_custom_form_page_id;

            // if there is not a record for this form list view yet, then set default values
            if (
                ($page_type == 'form list view')
                && (db_value("SELECT COUNT(*) FROM form_list_view_pages WHERE page_id = '" . escape($page_id) . "'") == 0)
            ) {
                $properties['search'] = 1;
                $properties['show_results_by_default'] = 1;
                $properties['maximum_number_of_results_per_page'] = 25;
            }
            
            break;
            
        case 'calendar view':
            // If the default_view property was changed, then forget the view
            // visitors last picked, so that the new default shows.
            $current_default_view = db_value(
                "SELECT default_view
                FROM calendar_view_pages
                WHERE page_id = '" . e($page_id) . "'");

            if ($current_default_view != $properties['default_view']) {
                unset($_SESSION['software']['calendar_views'][$page_id]['view']);
            }
            
            break;
        
        case 'express order':
            // Get current form values before we update it, so that we know later
            // if we should forward the user to the form designer or not.
            $old_properties = db_item(
                "SELECT shipping_form, form FROM express_order_pages
                WHERE page_id = '" . e($page_id) . "'");

            break;

        case 'shipping address and arrival':
            // get current form value before we update it, so that we know later if we should forward the user to the form designer or not
            $current_shipping_address_and_arrival_form = db_value("SELECT form FROM shipping_address_and_arrival_pages WHERE page_id = '" . escape($page_id) . "'");
            
            break;

        case 'billing information':
            // Get current form value before we update it, so that we know later
            // if we should forward the user to the form designer or not.
            $current_billing_information_form = db_value("SELECT form FROM billing_information_pages WHERE page_id = '" . escape($page_id) . "'");

            break;
    }

    return array(
        'properties' => $properties,
        'errors' => $errors,
        'before' => array(
            'shipping_form' => (string) ($old_properties['shipping_form'] ?? ''),
            'form' => (string) ($old_properties['form'] ?? ''),
            'shipping_address_and_arrival_form' => (string) $current_shipping_address_and_arrival_form,
            'billing_information_form' => (string) $current_billing_information_form,
        ),
    );
}

/**
 * Why a custom form page's posted settings cannot be saved, by field: its
 * form name taken by another page, or an e-mail switched on with nothing to
 * send or a "Next Page" confirmation without a live page
 * (pg_cf_legacy_settings_errors()). Empty when they can. add_page.php,
 * edit_page.php and the designer pane ask the same question.
 *
 * @param int  $page_id         The page being saved, 0 for a new page
 * @param bool $check_settings  false checks the form name only: edit_page.php
 *                              checks the settings only when the save writes
 *                              them (the user may set the page type)
 * @return array  Field name => message
 */
function pg_page_type_custom_form_errors($page_id, $check_settings = true)
{
    $page_id = (int) $page_id;
    $errors = array();
    $form_name = (string) ($_POST['custom_form_form_name'] ?? '');

    // The pages a form widget gives one name (designer/custom-form-shared-name.md)
    // hold it together: only another form holding it refuses it.
    $holders = db_values("SELECT page_id FROM custom_form_pages WHERE (form_name = '" . e($form_name) . "') AND (page_id != '" . $page_id . "')");

    if (pg_cf_form_name_held_by($holders, pg_cf_page_form_share_pages($page_id))) {
        $errors['custom_form_form_name'] = lang('The form name that you entered is already in use. Please enter a different form name.');
    }

    if (!$check_settings) {
        return $errors;
    }

    $setting_errors = pg_cf_legacy_settings_errors(
        pg_page_form_type_properties_from_post('custom form', $page_id),
        function ($next_page_id) {
            return ($next_page_id > 0)
                && (db_value("SELECT COUNT(*) FROM page WHERE page_id = '" . (int) $next_page_id . "'") > 0)
                && !(function_exists('pg_recycle_page_binned') && pg_recycle_page_binned((int) $next_page_id));
        });

    return $errors + $setting_errors;
}

/**
 * Answers edit_page.php?properties=1 in JSON and ends the request.
 *
 * GET returns the page's System Options fields and the links to its forms'
 * editors; POST saves the fields and the
 * layout type, nothing else of the page. A refusal is JSON with a status,
 * never an HTML error page.
 *
 * @param array $user     The signed-in user (validate_user())
 * @param int   $page_id
 */
function pg_page_type_pane_request($user, $page_id)
{
    $reply = function ($status, $data) {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo encode_json($data);
        exit();
    };

    $page_id = (int) $page_id;
    $row = ($page_id > 0)
        ? db_item("SELECT page_id, page_name, page_folder, page_type, layout_type FROM page WHERE page_id = '" . $page_id . "'")
        : null;

    if (!is_array($row)) {
        $reply(404, array('ok' => false, 'message' => lang('Record not found.')));
    }

    $is_post = (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST');

    // The form token before anything else of a save is looked at.
    if ($is_post) {
        $session_token = (string) ($_SESSION['software']['token'] ?? '');
        $post_token = (isset($_POST['token']) && is_string($_POST['token'])) ? $_POST['token'] : '';

        if (($session_token === '') || !hash_equals($session_token, $post_token)) {
            $reply(403, array('ok' => false, 'message' => lang('Your session has expired. Please sign in again.')));
        }
    }

    if (pg_page_edit_access($row['page_id'], $row['page_folder']) == false) {
        log_activity(lang('access denied because user does not have access to modify folder'), $_SESSION['sessionusername']);
        $reply(403, array('ok' => false, 'message' => lang('Access denied.')));
    }

    $page_type = (string) $row['page_type'];
    $type_name = (string) get_page_type_name($page_type);

    if (!pg_page_type_module_on($page_type)) {
        $reply(200, array('ok' => false, 'page_type_name' => $type_name, 'message' => lang('This page type belongs to a module that is switched off in Site Settings › Features. Its settings are kept and can be changed once the module is on.')));
    }

    if (!pg_page_type_user_may_set($user, $page_type)) {
        $reply(403, array('ok' => false, 'page_type_name' => $type_name, 'message' => lang('Access denied.')));
    }

    if (!pg_page_type_pane_has_fields($page_type)) {
        $reply(200, array('ok' => false, 'page_type_name' => $type_name, 'message' => lang('This page type has no settings of its own.')));
    }

    if (!$is_post) {
        $properties = array();

        if (check_for_page_type_properties($page_type)) {
            $properties[$page_type] = get_page_type_properties($page_id, $page_type);
        }

        // What each setting is stored as now, posted along with the pane: the
        // save writes only the ones changed in it.
        $opened = array('layout_type' => (string) $row['layout_type'])
            + pg_page_form_type_stored_fields($page_type, $page_id, ($properties[$page_type] ?? null) ?: array())
            + array_map('json_encode', pg_page_form_type_groups($page_type, $page_id, $user));

        // The page settings are picker fields, as on Create Page and Edit Page.
        $fields = pg_page_form_type_fields($page_type, $row['layout_type'], $properties, $user, $page_id, true);

        $reply(200, array(
            'ok' => true,
            'page_id' => $page_id,
            'page_type' => $page_type,
            'page_type_name' => $type_name,
            'html' => $fields['properties'] . pg_page_form_was_fields($opened, array()),
            'links' => pg_page_type_pane_links($page_type, $page_id),
        ));
    }

    // The designer holds a page for one tab at a time; a save from another
    // one would write under the holder's feet.
    require_once(PG_FUNCTIONS_DIR . '/includes/designer_collab.php');

    if (!pg_collab_may_edit_page((string) ($_POST['collab_key'] ?? ''), $page_id)) {
        $reply(409, array('ok' => false, 'message' => lang('These settings belong to the page somebody else is editing right now, so they are locked until they move on.')));
    }

    // The type changed elsewhere (Edit Page, the Pages list) since the pane
    // was drawn: its fields belong to the old type and are not saved.
    if (pg_page_type_pane_type_changed($_POST['page_type'] ?? null, $page_type)) {
        $reply(409, array('ok' => false, 'type_changed' => true, 'message' => lang('This page\'s type was changed elsewhere, so nothing was saved. The pane now shows the settings of its new type.')));
    }

    // A setting nobody changed in the pane keeps what is stored now, as on
    // Edit Page: a colleague may have changed it since the pane was drawn.
    $stored = check_for_page_type_properties($page_type) ? get_page_type_properties($page_id, $page_type) : array();
    $_POST = pg_page_form_keep_unmoved($_POST, array('layout_type' => (string) $row['layout_type']) + pg_page_form_type_stored_fields($page_type, $page_id, $stored ?: array()));
    $_POST = pg_page_form_keep_groups($_POST, pg_page_form_type_groups($page_type, $page_id, $user));

    // A custom form's name is its address among the forms, and a switched on
    // e-mail needs something to send: refused before anything is written, as
    // edit_page.php does.
    if ($page_type == 'custom form') {
        $refused = pg_page_type_custom_form_errors($page_id);

        if ($refused) {
            $reply(422, array('ok' => false, 'message' => implode(' ', $refused), 'fields' => $refused));
        }

        $pretty_urls_before = check_if_pretty_urls_are_enabled($page_id);
    }

    $refused = pg_page_form_number_errors($page_type, $_POST) + pg_whatsapp_form_errors($page_type, $page_id, $_POST) + pg_support_form_errors($page_type, $page_id, $_POST);

    if ($refused) {
        $reply(422, array('ok' => false, 'message' => implode(' ', $refused), 'fields' => $refused));
    }

    $audit_before = pg_audit_fetch('page', $page_id);

    $checked = pg_page_type_properties_for_save($page_type, $page_id, $user);
    $properties = $checked['properties'];

    pg_page_form_save_type_links($page_type, $page_id, $user, $properties);

    if (check_for_page_type_properties($page_type)) {
        create_or_update_page_type_record($page_type, $properties);
    }

    $layout_type = pg_page_type_pane_layout_type($page_type, $_POST['layout_type'] ?? null, (string) $row['layout_type'], USER_ROLE);

    db("UPDATE page
        SET
            layout_type = '" . e($layout_type) . "',
            page_timestamp = UNIX_TIMESTAMP(),
            page_user = '" . (int) $user['id'] . "'
        WHERE page_id = '" . $page_id . "'");

    log_activity(lang(array('string' => '{var:1} ({var:2}) was modified', 'vars' => array(lang('page'), $row['page_name']))), $_SESSION['sessionusername']);

    pg_audit_record('update', 'page', $page_id, $audit_before);

    // Submitted forms take addresses of their own once pretty URLs come on.
    if (($page_type == 'custom form') && !$pretty_urls_before && check_if_pretty_urls_are_enabled($page_id)) {
        update_multiple_submitted_form_address_names($page_id);
    }

    // A custom shipping or billing form just switched on has no fields yet;
    // the classic screen went on to the form designer, the pane says where.
    $before = $checked['before'];
    $form_switched_on = false;

    switch ($page_type) {
        case 'express order':
            $form_switched_on = (!empty($properties['shipping_form']) && !$before['shipping_form'])
                || ((($properties['form'] ?? '') == 1) && ($before['form'] != 1));
            break;

        case 'shipping address and arrival':
            $form_switched_on = (($properties['form'] ?? '') == 1) && ($before['shipping_address_and_arrival_form'] != 1);
            break;

        case 'billing information':
            $form_switched_on = (($properties['form'] ?? '') == 1) && ($before['billing_information_form'] != 1);
            break;
    }

    $reply(200, array(
        'ok' => true,
        'message' => $form_switched_on ? lang('Saved. Add the fields of the new form with the link below.') : lang('Saved.'),
        'layout_type' => $layout_type,
        'warnings' => $checked['errors'],
        'links' => pg_page_type_pane_links($page_type, $page_id),
    ));
}

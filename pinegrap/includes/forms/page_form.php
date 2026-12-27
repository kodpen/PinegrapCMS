<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The page form, shared by the create and the edit screens.
 *
 * Both screens offer the same page type picker and the same per-type options
 * (the "System Options" card). They used to be written out twice, once with
 * the defaults of a new page and once filled from the stored record, and every
 * field had to be kept in step by hand. The markup is now described once and
 * filled from a properties array: add_page.php passes the defaults of a new
 * page for every type, edit_page.php passes what is stored for the page's own
 * type.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The variables card of the custom form e-mails' subjects and bodies.
require_once(PG_FUNCTIONS_DIR . '/includes/forms/form_item_view_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/sub_fold.php');

/**
 * The help under a Search Engine Optimization field on Create Page and Edit
 * Page: one line, and the whole text folded under "How does this work?".
 *
 * @param string $id    the field's id; the line is "<id>_help"
 * @param string $line  the one line, translated
 * @param string $more  the whole text, translated
 * @param string $class extra classes of both parts (the nofollow indent)
 * @return string HTML
 */
function pg_page_form_seo_help($id, $line, $more, $class = '')
{
    return '<div class="form-text' . h($class) . '" id="' . h($id) . '_help">' . h($line) . '</div>'
        . '<details class="mt-1' . h($class) . '">'
        . '<summary class="pg-field-help">' . h(lang('How does this work?')) . '</summary>'
        . '<div class="form-text mt-1">' . h($more) . '</div>'
        . '</details>';
}

/**
 * The Web Browser Title and Web Browser Description rows of the Search Engine
 * Optimization card on Create Page and Edit Page. The place under each box is
 * filled by the character counters (pg_page_form_search_text_counters()).
 *
 * @param string $title       the title the box is drawn with
 * @param string $description the description the box is drawn with
 * @param array  $beside      what stands beside the labels, '' or missing for
 *                            none: 'title_button' and 'description_button'
 *                            (pg_ai_write_button()), 'title_marker' and
 *                            'description_marker' (pg_ai_fields_marker())
 * @return string HTML
 */
function pg_page_form_search_text_rows($title, $description, $beside = array())
{
    return '<div class="col-12 mt-1 mb-3">
                                                    ' . pg_ai_write_label_row('<label for="title" class="form-label">' . lang('Web Browser Title') . '</label>', $beside['title_button'] ?? '', $beside['title_marker'] ?? '') . '
                                                    <input type="text" value="' . h((string) $title) . '" name="title" id="title" class="form-control" maxlength="255"/>
                                                    <div id="seo_c_title"></div>
                                                </div>
                                                <div class="col-12 mt-1 mb-3">
                                                    ' . pg_ai_write_label_row('<label for="meta_description" class="form-label">' . lang('Web Browser Description') . '</label>', $beside['description_button'] ?? '', $beside['description_marker'] ?? '') . '
                                                    <textarea name="meta_description" id="meta_description" class="form-control" maxlength="255" >' . h((string) $description) . '</textarea>
                                                    <div id="seo_c_meta_description"></div>
                                                </div>';
}

/**
 * The script call that counts the characters of the two boxes above against
 * the lengths a search result shows, for the screen's own script block.
 *
 * @return string JavaScript
 */
function pg_page_form_search_text_counters()
{
    return 'initSeoCounters([
        { sel: "#title",            counterId: "seo_c_title",            min: 50,  max: 60  },
        { sel: "#meta_description", counterId: "seo_c_meta_description", min: 150, max: 160 }
    ]);';
}

/**
 * The heading of a named group of one page type's settings (Express Order's
 * "Cart and Products"). It stands in the card's row between the type's rows,
 * shown with them: change_page_type() toggles it by data-pg-type-group.
 *
 * @param string $type      the page type the group belongs to
 * @param string $name      the group's name, translated
 * @param string $page_type the type the form opens on
 * @return string HTML
 */
function pg_page_form_type_group($type, $name, $page_type)
{
    return '<div class="col-12 mt-5 mb-1 pg-page-type-group' . (((string) $type === (string) $page_type) ? '' : ' d-none') . '" data-pg-type-group="' . h($type) . '">'
        . '<h3 class="pg-title-status m-0">' . h($name) . '</h3></div>';
}

/**
 * The calendar check boxes of a calendar view and of a calendar event view,
 * the calendars the signed-in user has access to.
 *
 * What the page shows now is read once for each of the two, not once a
 * calendar.
 *
 * @param int   $page_id The page being edited, 0 for a new page
 * @param array $posted  What a refused save stored (pg_page_form_redraw_post())
 * @return array  'calendar view' and 'calendar event view' => their markup
 */
function pg_page_form_calendar_check_boxes($page_id, $posted)
{
    $tables = array(
        'calendar view' => 'calendar_views_calendars_xref',
        'calendar event view' => 'calendar_event_views_calendars_xref',
    );
    $output = array('calendar view' => '', 'calendar event view' => '');

    $result = mysqli_query(db::$con, "SELECT id, name FROM calendars ORDER BY name") or output_error('Query failed.');
    $calendars = array();

    while ($row = mysqli_fetch_assoc($result)) {
        // if user has access to calendar, then it is offered
        if (validate_calendar_access($row['id']) == true) {
            $calendars[] = $row;
        }
    }

    if (!$calendars) {
        return $output;
    }

    foreach ($tables as $page_type => $table) {
        $result = db_q("SELECT calendar_id FROM $table WHERE page_id = ?", array((string) $page_id)) or output_error('Query failed.');
        $shown = array();

        while ($row = mysqli_fetch_assoc($result)) {
            $shown[(int) $row['calendar_id']] = true;
        }

        foreach ($calendars as $calendar) {
            $field = str_replace(' ', '_', $page_type) . '_calendar_' . $calendar['id'];
            $checked = pg_page_form_redraw_box($posted, $field, isset($shown[(int) $calendar['id']])) ? ' checked="checked"' : '';

            $output[$page_type] .= '<div class="form-field"><input type="checkbox" id="' . $field . '" name="' . $field . '" value="1"' . $checked . ' class="check multiselect-checkbox" /><label class="" for="' . $field . '">' . h($calendar['name']) . '</label></div>';
        }
    }

    return $output;
}

/**
 * The page type picker and the per-type option rows.
 *
 * Only the rows of $page_type are shown; the others are printed hidden and the
 * picker's change_page_type() script reveals them when another type is chosen.
 *
 * @param string $page_type   The type the form opens on
 * @param string $layout_type 'system' or 'custom'
 * @param array  $properties  Page type name => that type's properties
 *                            (a row of its <type>_pages table, or the
 *                            defaults of a new page). A missing type falls
 *                            back to the defaults of an empty record.
 * @param array  $user        The signed-in user (validate_user())
 * @param int    $page_id     The page being edited, 0 for a new page
 * @param bool   $picker_fields The page settings are picker fields that
 *                            carry only their stored page, and the picker's
 *                            script is printed with them; else page selects
 *                            (the designer's page type pane)
 * @return array  'selector'   the page type card (no column around it),
 *                'properties' the System Options card,
 *                'wysiwyg'    the rich-text editor code for its message fields
 */
function pg_page_form_type_fields($page_type, $layout_type, $properties, $user, $page_id = 0, $picker_fields = false)
{
    pg_page_form_picker_fields($picker_fields);

    // What a refused save stored, for the boxes kept outside $properties.
    $posted = pg_page_form_redraw_post();

    $layout_type_row_style = ' d-none';

    $email_a_friend_submit_button_label_row_style = ' d-none';
    $email_a_friend_next_page_id_row_style = ' d-none';
    $folder_view_pages_row_style = ' d-none';
    $folder_view_files_row_style = ' d-none';
    $photo_gallery_number_of_columns_row_style = ' d-none';
    $photo_gallery_thumbnail_max_size_row_style = ' d-none';
    $search_results_search_folder_id_row_style = ' d-none';
    $search_results_search_catalog_items_row_style = ' d-none';
    $update_address_book_address_type_row_style = ' d-none';
    $custom_form_form_name_row_style = ' d-none';
    $custom_form_enabled_row_style = ' d-none';
    $custom_form_quiz_row_style = ' d-none';
    $custom_form_label_column_width_row_style = ' d-none';
    $custom_form_watcher_page_id_row_style = ' d-none';
    $custom_form_save_row_style = ' d-none';
    $custom_form_submit_button_label_row_style = ' d-none';
    $custom_form_auto_registration_row_style = ' d-none';
    $custom_form_hook_code_row_style = ' d-none';
    $custom_form_submitter_email_row_style = ' d-none';
    $custom_form_administrator_email_row_style = ' d-none';
    $custom_form_contact_group_id_row_style = ' d-none';
    $custom_form_membership_row_style = ' d-none';
    $custom_form_private_row_style = ' d-none';
    $custom_form_offer_row_style = ' d-none';
    $custom_form_confirmation_type_row_style = ' d-none';
    $custom_form_return_type_row_style = ' d-none';
    $custom_form_pretty_urls_row_style = ' d-none';
    $custom_form_confirmation_continue_button_label_row_style = ' d-none';
    $custom_form_confirmation_next_page_id_row_style = ' d-none';
    $form_list_view_custom_form_page_id_row_style = ' d-none';
    $form_list_view_form_item_view_page_id_row_style = ' d-none';
    $form_list_view_viewer_filter_row_style = ' d-none';
    $form_item_view_custom_form_page_id_row_style = ' d-none';
    $form_item_view_submitter_security_row_style = ' d-none';
    $form_item_view_submitted_form_editable_by_registered_user_row_style = ' d-none';
    $form_item_view_submitted_form_editable_by_submitter_row_style = ' d-none';
    $form_item_view_hook_code_row_style = ' d-none';
    $form_view_directory_form_list_views_row_style = ' d-none';
    $form_view_directory_summary_row_style = ' d-none';
    $form_view_directory_form_list_view_heading_row_style = ' d-none';
    $form_view_directory_subject_heading_row_style = ' d-none';
    $form_view_directory_number_of_submitted_forms_heading_row_style = ' d-none';
    $calendar_view_calendars_row_style = ' d-none';
    $calendar_view_default_view_row_style = ' d-none';
    $calendar_view_number_of_upcoming_events_row_style = ' d-none';
    $calendar_view_calendar_event_view_page_id_row_style = ' d-none';
    $calendar_event_view_calendars_row_style = ' d-none';
    $calendar_event_view_notes_row_style = ' d-none';
    $calendar_event_view_back_button_label_row_style = ' d-none';
    $catalog_product_group_id_row_style = ' d-none';
    $catalog_menu_row_style = ' d-none';
    $catalog_search_row_style = ' d-none';
    $catalog_number_of_featured_items_row_style = ' d-none';
    $catalog_number_of_new_items_row_style = ' d-none';
    $catalog_number_of_columns_row_style = ' d-none';
    $catalog_image_width_row_style = ' d-none';
    $catalog_image_height_row_style = ' d-none';
    $catalog_back_button_label_row_style = ' d-none';
    $catalog_catalog_detail_page_id_row_style = ' d-none';
    $catalog_detail_allow_customer_to_add_product_to_order_row_style = ' d-none';
    $catalog_detail_back_button_label_row_style = ' d-none';
    $express_order_shopping_cart_label_row_style = ' d-none';
    $express_order_quick_add_label_row_style = ' d-none';
    $express_order_quick_add_product_group_id_row_style = ' d-none';
    $express_order_product_description_type_row_style = ' d-none';
    $express_order_shipping_form_row_style = ' d-none';
    $express_order_special_offer_code_label_row_style = ' d-none';
    $express_order_special_offer_code_message_row_style = ' d-none';
    $express_order_custom_field_1_label_row_style = ' d-none';
    $express_order_custom_field_2_label_row_style = ' d-none';
    $express_order_po_number_row_style = ' d-none';
    $express_order_card_verification_number_page_id_row_style = ' d-none';
    $express_order_offline_payment_always_allowed_row_style = ' d-none';
    $express_order_offline_payment_label_row_style = ' d-none';
    $express_order_terms_page_id_row_style = ' d-none';
    $express_order_update_button_label_row_style = ' d-none';
    $express_order_purchase_now_button_label_row_style = ' d-none';
    $express_order_auto_registration_row_style = ' d-none';
    $express_order_form_row_style = ' d-none';
    $express_order_form_name_row_style = ' d-none';
    $express_order_form_label_column_width_row_style = ' d-none';
    $express_order_pre_save_hook_code_row_style = ' d-none';
    $express_order_post_save_hook_code_row_style = ' d-none';
    $express_order_order_receipt_email_row_style = ' d-none';
    $express_order_next_page_id_row_style = ' d-none';
    $order_form_product_group_id_row_style = ' d-none';
    $order_form_product_layout_row_1_style = ' d-none';
    $order_form_product_layout_row_2_style = ' d-none';
    $order_form_add_button_row_style = ' d-none';
    $order_form_skip_button_row_style = ' d-none';
    $shopping_cart_shopping_cart_label_row_style = ' d-none';
    $shopping_cart_quick_add_label_row_style = ' d-none';
    $shopping_cart_quick_add_product_group_id_row_style = ' d-none';
    $shopping_cart_product_description_type_row_style = ' d-none';
    $shopping_cart_special_offer_code_label_row_style = ' d-none';
    $shopping_cart_special_offer_code_message_row_style = ' d-none';
    $shopping_cart_update_button_label_row_style = ' d-none';
    $shopping_cart_checkout_button_label_row_style = ' d-none';
    $shopping_cart_hook_code_row_style = ' d-none';
    $shopping_cart_next_page_id_with_shipping_row_style = ' d-none';
    $shopping_cart_next_page_id_without_shipping_row_style = ' d-none';
    $shipping_address_and_arrival_address_type_row_style = ' d-none';
    $shipping_address_and_arrival_form_row_style = ' d-none';
    $shipping_address_and_arrival_form_name_row_style = ' d-none';
    $shipping_address_and_arrival_form_label_column_width_row_style = ' d-none';
    $shipping_address_and_arrival_submit_button_row_style = ' d-none';
    $shipping_method_product_description_type_row_style = ' d-none';
    $shipping_method_submit_button_row_style = ' d-none';
    $billing_information_custom_field_1_label_row_style = ' d-none';
    $billing_information_custom_field_2_label_row_style = ' d-none';
    $billing_information_po_number_row_style = ' d-none';
    $billing_information_form_row_style = ' d-none';
    $billing_information_form_name_row_style = ' d-none';
    $billing_information_form_label_column_width_row_style = ' d-none';
    $billing_information_submit_button_label_row_style = ' d-none';
    $billing_information_next_page_id_row_style = ' d-none';
    $order_preview_product_description_type_row_style = ' d-none';
    $order_preview_card_verification_number_page_id_row_style = ' d-none';
    $order_preview_offline_payment_always_allowed_row_style = ' d-none';
    $order_preview_offline_payment_label_row_style = ' d-none';
    $order_preview_terms_page_id_row_style = ' d-none';
    $order_preview_submit_button_label_row_style = ' d-none';
    $order_preview_auto_registration_row_style = ' d-none';
    $order_preview_pre_save_hook_code_row_style = ' d-none';
    $order_preview_post_save_hook_code_row_style = ' d-none';
    $order_preview_order_receipt_email_row_style = ' d-none';
    $order_preview_next_page_id_row_style = ' d-none';
    $order_receipt_product_description_type_row_style = ' d-none';
    $affiliate_sign_up_form_terms_page_id_row_style = ' d-none';
    $affiliate_sign_up_form_submit_button_label_row_style = ' d-none';
    $affiliate_sign_up_form_next_page_id_row_style = ' d-none';
    
    // Only the rows of the page's own type are shown below.
    if (check_if_page_type_supports_layout($page_type)) {
        $layout_type_row_style = '';
    }

    $activate_editors = false;

    // Each of these is only built when its feature is enabled, but all of
    // them are printed below.
    $output_wysiwyg_editor_code = '';
    $output_forms_page_type_properties = '';
    $output_calendars_page_type_properties = '';
    $output_affiliate_page_type_properties = '';

    // Every type's rows are printed whatever the page's type, so each type
    // starts from its own properties or, failing those, an empty record.
    $email_a_friend_properties = $properties['email a friend'] ?? array();
    $folder_view_properties = $properties['folder view'] ?? array();
    $photo_gallery_properties = $properties['photo gallery'] ?? array();
    $search_results_properties = $properties['search results'] ?? array();
    $update_address_book_properties = $properties['update address book'] ?? array();
    $custom_form_properties = $properties['custom form'] ?? array();
    $custom_form_confirmation_properties = $properties['custom form confirmation'] ?? array();
    $form_list_view_properties = $properties['form list view'] ?? array();
    $form_item_view_properties = $properties['form item view'] ?? array();
    $form_view_directory_properties = $properties['form view directory'] ?? array();
    $calendar_view_properties = $properties['calendar view'] ?? array();
    $calendar_event_view_properties = $properties['calendar event view'] ?? array();
    $catalog_properties = $properties['catalog'] ?? array();
    $catalog_detail_properties = $properties['catalog detail'] ?? array();
    $express_order_properties = $properties['express order'] ?? array();
    $order_form_properties = $properties['order form'] ?? array();
    $shopping_cart_properties = $properties['shopping cart'] ?? array();
    $shipping_address_and_arrival_properties = $properties['shipping address and arrival'] ?? array();
    $shipping_method_properties = $properties['shipping method'] ?? array();
    $billing_information_properties = $properties['billing information'] ?? array();
    $order_preview_properties = $properties['order preview'] ?? array();
    $order_receipt_properties = $properties['order receipt'] ?? array();
    $affiliate_sign_up_form_properties = $properties['affiliate sign up form'] ?? array();

    // Set only by the branch for a matching value below, but printed for
    // every page type.
    $custom_form_return_type_custom_form_checked = '';
    $custom_form_return_type_message_checked = '';
    $custom_form_return_type_page_checked = '';
    $calendar_view_calendar_check_boxes = '';
    $calendar_event_view_calendar_check_boxes = '';

    // Show the rows of the page's own type.
    switch($page_type) {
        case 'email a friend':
            $email_a_friend_submit_button_label_row_style = '';
            $email_a_friend_next_page_id_row_style = '';
            
            break;

        case 'folder view':
            $folder_view_pages_row_style = '';
            $folder_view_files_row_style = '';
            
            break;
            
        case 'photo gallery':
            $photo_gallery_number_of_columns_row_style = '';
            $photo_gallery_thumbnail_max_size_row_style = '';
            
            break;
            
        case 'search results':
            $search_results_search_folder_id_row_style = '';
            $search_results_search_catalog_items_row_style = '';
            
            break;
            
        case 'update address book':
            $update_address_book_address_type_row_style = '';

            break;
        
        case 'custom form':
            $custom_form_form_name_row_style = '';
            $custom_form_enabled_row_style = '';
            $custom_form_quiz_row_style = '';
            $custom_form_label_column_width_row_style = '';
            $custom_form_watcher_page_id_row_style = '';
            $custom_form_save_row_style = '';
            $custom_form_submit_button_label_row_style = '';
            $custom_form_auto_registration_row_style = '';
            $custom_form_hook_code_row_style = '';
            $custom_form_submitter_email_row_style = '';
            $custom_form_administrator_email_row_style = '';
            $custom_form_contact_group_id_row_style = '';
            $custom_form_membership_row_style = '';
            $custom_form_private_row_style = '';
            $custom_form_offer_row_style = '';
            $custom_form_confirmation_type_row_style = '';
            
            // If confirmation type is message, then show rows for it.
            if (($custom_form_properties['confirmation_type'] ?? '') != 'page') {
                // Enable rich-text editor.
                $activate_editors = true;
            }

            $custom_form_return_type_row_style = '';
            
            // If return type is message, then show rows for it.
            if (($custom_form_properties['return_type'] ?? '') == 'message') {

                // Enable rich-text editor.
                $activate_editors = true;
            }

            $custom_form_pretty_urls_row_style = '';
            
            break;

        case 'custom form confirmation':
            $custom_form_confirmation_continue_button_label_row_style = '';
            $custom_form_confirmation_next_page_id_row_style = '';
            
            break;
            
        case 'form list view':
            $form_list_view_custom_form_page_id_row_style = '';
            $form_list_view_form_item_view_page_id_row_style = '';
            $form_list_view_viewer_filter_row_style = '';
            
            break;
            
        case 'form item view':
            $form_item_view_custom_form_page_id_row_style = '';
            $form_item_view_submitter_security_row_style = '';
            $form_item_view_submitted_form_editable_by_registered_user_row_style = '';
            $form_item_view_submitted_form_editable_by_submitter_row_style = '';
            $form_item_view_hook_code_row_style = '';
            
            break;
            
        case 'form view directory':
            $form_view_directory_form_list_views_row_style = '';
            $form_view_directory_summary_row_style = '';
            $form_view_directory_form_list_view_heading_row_style = '';
            $form_view_directory_subject_heading_row_style = '';
            $form_view_directory_number_of_submitted_forms_heading_row_style = '';
            
            break;
            
        case 'calendar view':
            $calendar_view_calendars_row_style = '';
            $calendar_view_default_view_row_style = '';
            $calendar_view_calendar_event_view_page_id_row_style = '';
            
            // if the default view is set to upcoming, then display number_of_upcoming_events field
            if (($calendar_view_properties['default_view'] ?? '') == 'upcoming') {
                $calendar_view_number_of_upcoming_events_row_style = '';
            }
            
            break;
            
        case 'calendar event view':
            $calendar_event_view_calendars_row_style = '';
            $calendar_event_view_notes_row_style = '';
            $calendar_event_view_back_button_label_row_style = '';
            
            break;
            
        case 'catalog':
            $catalog_product_group_id_row_style = '';
            $catalog_menu_row_style = '';
            $catalog_search_row_style = '';
            $catalog_number_of_featured_items_row_style = '';
            $catalog_number_of_new_items_row_style = '';
            $catalog_number_of_columns_row_style = '';
            $catalog_image_width_row_style = '';
            $catalog_image_height_row_style = '';
            $catalog_back_button_label_row_style = '';
            $catalog_catalog_detail_page_id_row_style = '';
            
            break;
            
        case 'catalog detail':
            $catalog_detail_allow_customer_to_add_product_to_order_row_style = '';
            $catalog_detail_back_button_label_row_style = '';
            
            break;

        case 'express order':
            $express_order_shopping_cart_label_row_style = '';
            $express_order_quick_add_label_row_style = '';
            $express_order_quick_add_product_group_id_row_style = '';
            $express_order_product_description_type_row_style = '';

            $express_order_shipping_form_row_style = '';

            $express_order_special_offer_code_label_row_style = '';
            $express_order_special_offer_code_message_row_style = '';
            $express_order_custom_field_1_label_row_style = '';
            $express_order_custom_field_2_label_row_style = '';
            $express_order_po_number_row_style = '';

            $express_order_form_row_style = '';
            
            // If the form is enabled, then display its fields.
            if (($express_order_properties['form'] ?? '') == '1') {
                $express_order_form_name_row_style = '';
                $express_order_form_label_column_width_row_style = '';
            }

            $express_order_card_verification_number_page_id_row_style = '';
            $express_order_offline_payment_always_allowed_row_style = '';
            $express_order_offline_payment_label_row_style = '';
            $express_order_terms_page_id_row_style = '';
            $express_order_update_button_label_row_style = '';
            $express_order_purchase_now_button_label_row_style = '';
            $express_order_auto_registration_row_style = '';
            $express_order_pre_save_hook_code_row_style = '';
            $express_order_post_save_hook_code_row_style = '';
            $express_order_order_receipt_email_row_style = '';
            $express_order_next_page_id_row_style = '';
            
            break;

        case 'order form':
            $order_form_product_group_id_row_style = '';
            $order_form_product_layout_row_1_style = '';
            $order_form_product_layout_row_2_style = '';
            $order_form_add_button_row_style = '';
            $order_form_skip_button_row_style = '';
            
            break;

        case 'shopping cart':
            $shopping_cart_shopping_cart_label_row_style = '';
            $shopping_cart_quick_add_label_row_style = '';
            $shopping_cart_quick_add_product_group_id_row_style = '';
            $shopping_cart_product_description_type_row_style = '';
            $shopping_cart_special_offer_code_label_row_style = '';
            $shopping_cart_special_offer_code_message_row_style = '';
            $shopping_cart_update_button_label_row_style = '';
            $shopping_cart_checkout_button_label_row_style = '';
            $shopping_cart_hook_code_row_style = '';
            $shopping_cart_next_page_id_with_shipping_row_style = '';
            $shopping_cart_next_page_id_without_shipping_row_style = '';
            
            break;

        case 'shipping address and arrival':
            $shipping_address_and_arrival_address_type_row_style = '';
            
            $shipping_address_and_arrival_form_row_style = '';
            
            // if the form is enabled, then display its fields
            if (($shipping_address_and_arrival_properties['form'] ?? '') == '1') {
                $shipping_address_and_arrival_form_name_row_style = '';
                $shipping_address_and_arrival_form_label_column_width_row_style = '';
            }
            
            $shipping_address_and_arrival_submit_button_row_style = '';
            
            break;

        case 'shipping method':
            $shipping_method_product_description_type_row_style = '';
            $shipping_method_submit_button_row_style = '';
            
            break;
            
        case 'billing information':
            $billing_information_custom_field_1_label_row_style = '';
            $billing_information_custom_field_2_label_row_style = '';
            $billing_information_po_number_row_style = '';

            $billing_information_form_row_style = '';
            
            // If the form is enabled, then display its fields.
            if (($billing_information_properties['form'] ?? '') == '1') {
                $billing_information_form_name_row_style = '';
                $billing_information_form_label_column_width_row_style = '';
            }

            $billing_information_submit_button_label_row_style = '';
            $billing_information_next_page_id_row_style = '';
            
            break;

        case 'order preview':
            $order_preview_product_description_type_row_style = '';
            $order_preview_card_verification_number_page_id_row_style = '';
            $order_preview_offline_payment_always_allowed_row_style = '';
            $order_preview_offline_payment_label_row_style = '';
            $order_preview_terms_page_id_row_style = '';
            $order_preview_submit_button_label_row_style = '';
            $order_preview_auto_registration_row_style = '';
            $order_preview_pre_save_hook_code_row_style = '';
            $order_preview_post_save_hook_code_row_style = '';
            $order_preview_order_receipt_email_row_style = '';
            $order_preview_next_page_id_row_style = '';
            
            break;

        case 'order receipt':
            $order_receipt_product_description_type_row_style = '';
            
            break;
            
        case 'affiliate sign up form':
            $affiliate_sign_up_form_terms_page_id_row_style = '';
            $affiliate_sign_up_form_submit_button_label_row_style = '';
            $affiliate_sign_up_form_next_page_id_row_style = '';
            
            break;
    }
    
    // Only filled in for the system layout branch below, but always output in the form
    // further down, so they have to be set for the custom layout branch too.
    $layout_type_custom_label_class = '';
    $layout_type_custom_label_title = '';
    $layout_type_custom_option_disabled = '';

    if ($layout_type == 'system') {
        $layout_type_system_checked = ' checked="checked"';
        $layout_type_custom_checked = '';

        // If the user is not an admin or designer, then disable custom layout type option.
        if (USER_ROLE > 1) {
            $layout_type_custom_label_class = ' fg-secondary';
            $layout_type_custom_label_title = lang('Administrators & Designers are allowed to enable a custom layout type.');
            $layout_type_custom_option_disabled = ' disabled="disabled"';
        }

    } else {
        $layout_type_system_checked = '';
        $layout_type_custom_checked = ' checked="checked"';
    }

    $folder_view_pages_checked = '';

    // If pages are enabled for folder view or if there are not any properties, then check the checkbox
    if ((($folder_view_properties['pages'] ?? '') == '1') || (($folder_view_properties['pages'] ?? '') == '')) {
        $folder_view_pages_checked = ' checked="checked"';
    }

    $folder_view_files_checked = '';

    // If files are enabled for folder view or if there are not any properties, then check the checkbox
    if ((($folder_view_properties['files'] ?? '') == '1') || (($folder_view_properties['files'] ?? '') == '')) {
        $folder_view_files_checked = ' checked="checked"';
    }

    $photo_gallery_number_of_columns = pg_page_form_photo_gallery_columns_shown($photo_gallery_properties['number_of_columns'] ?? null);
    
    // Setup the photo galleries default thumbnail max size value
    if (($photo_gallery_properties['thumbnail_max_size'] ?? '') == '') {
        $photo_gallery_thumbnail_max_size = '100';
    } else {
        $photo_gallery_thumbnail_max_size = ($photo_gallery_properties['thumbnail_max_size'] ?? '');
    }
    
    // if the product search is enabled or if there are not any properties, then check the checkbox
    if ((($search_results_properties['search_catalog_items'] ?? '') == '1') || (($search_results_properties['search_catalog_items'] ?? '') == '')) {
        $search_results_search_catalog_items_checked = ' checked="checked"';
    
    // else leave the checkbox unchecked
    } else {
        $search_results_search_catalog_items_checked = '';
    }
    
    // if update address book address type is enabled prepare to check checkbox
    if (($update_address_book_properties['address_type'] ?? '') == 1) {
        $update_address_book_address_type_checked = ' checked="checked"';
    } else {
        $update_address_book_address_type_checked = '';
    }
    
    // if custom form is enabled prepare to check checkbox
    if ((($custom_form_properties['enabled'] ?? '') == 1) || (($custom_form_properties['enabled'] ?? '') == '')) {
        $custom_form_enabled_checked = ' checked="checked"';
    } else {
        $custom_form_enabled_checked = '';
    }
    
    // if custom form quiz is enabled prepare to check checkbox
    if (($custom_form_properties['quiz'] ?? '') == 1) {
        $custom_form_quiz_checked = ' checked="checked"';
    } else {
        $custom_form_quiz_checked = '';
    }

    // A pass percentage sorts nobody out while no question has a correct
    // answer: every submission passes, and is given what the form gives.
    $custom_form_quiz_no_answer = '';

    if (!pg_cf_quiz_has_question(($page_id > 0) ? db_items("SELECT type, quiz_question, quiz_answer FROM form_fields WHERE (page_id = '" . (int) $page_id . "') AND (quiz_question = '1')") : array())) {
        $custom_form_quiz_no_answer = '<div class="form-text" id="custom_form_quiz_no_answer">' . lang('No question of this form has a correct answer yet, so everyone who sends it passes and gets what the form gives.') . '</div>';
    }

    // If save is enabled, then check check box.
    if (($custom_form_properties['save'] ?? '') == 1) {
        $custom_form_save_checked = ' checked="checked"';
    } else {
        $custom_form_save_checked = '';
    }

    // If auto-registration is enabled, then check check box.
    if (($custom_form_properties['auto_registration'] ?? '') == 1) {
        $custom_form_auto_registration_checked = ' checked="checked"';
    } else {
        $custom_form_auto_registration_checked = '';
    }

    // Double opt-in: drawn only once the 11.0.27 column is there, inside the
    // contact group row so it shows and hides with it.
    $custom_form_double_opt_in_switch = '';

    if (pg_fs_ready()) {
        $custom_form_double_opt_in_switch =
            '<div class="form-field mt-3">
                <div class="switch"><input type="checkbox" class="" role="switch" id="custom_form_double_opt_in" name="custom_form_double_opt_in" value="1"' . ((($custom_form_properties['double_opt_in'] ?? '') == 1) ? ' checked="checked"' : '') . ' /></div>
                <label class="" for="custom_form_double_opt_in">' . h(lang('Ask for confirmation by e-mail before adding to the group (double opt-in)')) . '</label>
            </div>
            <div class="form-text">' . h(lang('The sender gets a link at the address of their contact record and joins the group only after pressing the button behind it.')) . ' ' . h(lang('Say in the message after submission that a confirmation e-mail is on its way: the form does not say it by itself.')) . '</div>';
    }

    // if submitter e-mail is enabled prepare to check check box
    if (($custom_form_properties['submitter_email'] ?? '') == 1) {
        $custom_form_submitter_email_checked = ' checked="checked"';
    } else {
        $custom_form_submitter_email_checked = '';
    }

    // if submitter e-mail format is set to plain text, then check the plain text radio button
    if (($custom_form_properties['submitter_email_format'] ?? '') == 'plain_text') {
        $custom_form_submitter_email_format_plain_text_checked = ' checked="checked"';
        $custom_form_submitter_email_format_html_checked = '';

    // else submitter e-mail format is set to HTML, so check the html radio button
    } else {
        $custom_form_submitter_email_format_plain_text_checked = '';
        $custom_form_submitter_email_format_html_checked = ' checked="checked"';
    }

    // if administrator e-mail is enabled prepare to check check box
    if (($custom_form_properties['administrator_email'] ?? '') == 1) {
        $custom_form_administrator_email_checked = ' checked="checked"';
    } else {
        $custom_form_administrator_email_checked = '';
    }

    // if administrator e-mail format is set to plain text, then check the plain text radio button
    if (($custom_form_properties['administrator_email_format'] ?? '') == 'plain_text') {
        $custom_form_administrator_email_format_plain_text_checked = ' checked="checked"';
        $custom_form_administrator_email_format_html_checked = '';

    // else administrator e-mail format is set to HTML, so check the html radio button
    } else {
        $custom_form_administrator_email_format_plain_text_checked = '';
        $custom_form_administrator_email_format_html_checked = ' checked="checked"';
    }
    
    // if custom form membership is enabled prepare to check checkbox
    if (($custom_form_properties['membership'] ?? '') == 1) {
        $custom_form_membership_checked = ' checked="checked"';
    } else {
        $custom_form_membership_checked = '';
    }

    if (($custom_form_properties['private'] ?? '') == 1) {
        $custom_form_private_checked = ' checked="checked"';
    } else {
        $custom_form_private_checked = '';
    }

    // If private days is 0, then change value to an empty string,
    // so that a 0 does not appear in the field.
    if (($custom_form_properties['private_days'] ?? '') == 0) {
        $custom_form_properties['private_days'] = '';
    }

    if (($custom_form_properties['offer'] ?? '') == 1) {
        $custom_form_offer_checked = ' checked="checked"';
    } else {
        $custom_form_offer_checked = '';
    }

    // If offer days is 0, then change value to an empty string,
    // so that a 0 does not appear in the field.
    if (($custom_form_properties['offer_days'] ?? '') == 0) {
        $custom_form_properties['offer_days'] = '';
    }

    $custom_form_offer_eligibility_everyone = '';
    $custom_form_offer_eligibility_new_contacts = '';
    $custom_form_offer_eligibility_existing_contacts = '';

    switch (($custom_form_properties['offer_eligibility'] ?? '')) {
        case 'everyone':
            $custom_form_offer_eligibility_everyone = ' selected="selected"';
            break;

        case 'new_contacts':
            $custom_form_offer_eligibility_new_contacts = ' selected="selected"';
            break;

        case 'existing_contacts':
            $custom_form_offer_eligibility_existing_contacts = ' selected="selected"';
            break;
    }

    // If confirmation type is not set to page, then select the message radio
    // button: a submission without a next page ends on the message
    // (pg_cf_confirmation_shows_message()).
    if (($custom_form_properties['confirmation_type'] ?? '') != 'page') {
        $custom_form_confirmation_type_message_checked = ' checked="checked"';
        $custom_form_confirmation_type_page_checked = '';

    // Otherwise confirmation type is set to page, so select the page radio button.
    } else {
        $custom_form_confirmation_type_message_checked = '';
        $custom_form_confirmation_type_page_checked = ' checked="checked"';
    }

    // If confirmation alternative page is enabled then check checkbox.
    if (($custom_form_properties['confirmation_alternative_page'] ?? '') == 1) {
        $custom_form_confirmation_alternative_page_checked = ' checked="checked"';
    } else {
        $custom_form_confirmation_alternative_page_checked = '';
    }

    // Select the correct radio button for return type.
    switch (($custom_form_properties['return_type'] ?? '')) {
        case 'custom_form':
            $custom_form_return_type_custom_form_checked = ' checked="checked"';
            $custom_form_return_type_message_checked = '';
            $custom_form_return_type_page_checked = '';
            break;

        case 'message':
            $custom_form_return_type_custom_form_checked = '';
            $custom_form_return_type_message_checked = ' checked="checked"';
            $custom_form_return_type_page_checked = '';
            break;

        case 'page':
            $custom_form_return_type_custom_form_checked = '';
            $custom_form_return_type_message_checked = '';
            $custom_form_return_type_page_checked = ' checked="checked"';
            break;
    }

    // If return alternative page is enabled then check checkbox.
    if (($custom_form_properties['return_alternative_page'] ?? '') == 1) {
        $custom_form_return_alternative_page_checked = ' checked="checked"';
    } else {
        $custom_form_return_alternative_page_checked = '';
    }

    // If pretty urls is enabled then check checkbox.
    if (($custom_form_properties['pretty_urls'] ?? '') == 1) {
        $custom_form_pretty_urls_checked = ' checked="checked"';
    } else {
        $custom_form_pretty_urls_checked = '';
    }

    // "Use as a collection", drawn only once the 11.0.43 column is there.
    $custom_form_collection_switch = pg_page_form_collection_switch($custom_form_properties);

    // The Schema author choice of the form's record pages, drawn only once
    // the 11.0.53 column is there.
    $custom_form_schema_author_rows = '';

    if (pg_blogposting_author_setting_ready()) {
        $custom_form_schema_author_rows = pg_page_form_schema_author_rows($custom_form_properties['schema_author'] ?? '', $page_id);
    }

    // The schema type of the form's record pages, drawn only once the
    // 11.0.55 column is there.
    if (pg_record_schema_type_setting_ready()) {
        $custom_form_schema_author_rows .= pg_page_form_schema_type_row($custom_form_properties['schema_type'] ?? '');
    }

    // The share image field of the form's record pages, drawn only once the
    // 11.0.18 column is there.
    if (pg_record_share_image_setting_ready()) {
        $custom_form_schema_author_rows .= pg_page_form_share_image_row($custom_form_properties['share_image_field_id'] ?? 0, $page_id);
    }

    $form_list_view_viewer_filter_checked = '';

    if (($form_list_view_properties['viewer_filter'] ?? '') == 1) {
        $form_list_view_viewer_filter_checked = ' checked="checked"';
    }

    $form_list_view_viewer_filter_submitter_checked = '';

    if ((($form_list_view_properties['viewer_filter_submitter'] ?? '') == 1) || (($form_list_view_properties['viewer_filter'] ?? '') == 0)) {
        $form_list_view_viewer_filter_submitter_checked = ' checked="checked"';
    }

    $form_list_view_viewer_filter_watcher_checked = '';

    if ((($form_list_view_properties['viewer_filter_watcher'] ?? '') == 1) || (($form_list_view_properties['viewer_filter'] ?? '') == 0)) {
        $form_list_view_viewer_filter_watcher_checked = ' checked="checked"';
    }

    $form_list_view_viewer_filter_editor_checked = '';

    if ((($form_list_view_properties['viewer_filter_editor'] ?? '') == 1) || (($form_list_view_properties['viewer_filter'] ?? '') == 0)) {
        $form_list_view_viewer_filter_editor_checked = ' checked="checked"';
    }

    // if form item view submitter security is enabled then prepare to check checkbox
    if (($form_item_view_properties['submitter_security'] ?? '') == 1) {
        $form_item_view_submitter_security_checked = ' checked="checked"';
    } else {
        $form_item_view_submitter_security_checked = '';
    }
    
    // if form item view allows registered users to edit form submissions, prepare to check checkbox
    if (($form_item_view_properties['submitted_form_editable_by_registered_user'] ?? '') == 1) {
        $form_item_view_submitted_form_editable_by_registered_user_checked = ' checked="checked"';
        $form_item_view_submitted_form_editable_by_submitter_row_style = ' d-none';
    } else {
        $form_item_view_submitted_form_editable_by_registered_user_checked = '';
    }
    
    // if form item view allows users to edit their own submissions, prepare to check checkbox
    if (($form_item_view_properties['submitted_form_editable_by_submitter'] ?? '') == 1) {
        $form_item_view_submitted_form_editable_by_submitter_checked = ' checked="checked"';
    } else {
        $form_item_view_submitted_form_editable_by_submitter_checked = '';
    }
    
    // if display is enabled for form view directory, prepare to check checkbox
    if (($form_view_directory_properties['summary'] ?? '') == 1) {
        $form_view_directory_summary_checked = ' checked="checked"';
    } else {
        $form_view_directory_summary_checked = '';
    }
    
    // if form view directory's summary date range is blank, then set it to the default value
    if (($form_view_directory_properties['summary_days'] ?? '') == '') {
        $form_view_directory_summary_days = '30';
        
    // else the form view directory's summary date range is not blank, so set it to the saved value
    } else {
        $form_view_directory_summary_days = ($form_view_directory_properties['summary_days'] ?? '');
    }
    
    // if form view directory's summary maximum number of results is blank, then set it to the default value
    if (($form_view_directory_properties['summary_maximum_number_of_results'] ?? '') == '') {
        $form_view_directory_summary_maximum_number_of_results = '5';
        
    // else the form view directory's summary maximum number of results is not blank, so set it to the saved value
    } else {
        $form_view_directory_summary_maximum_number_of_results = ($form_view_directory_properties['summary_maximum_number_of_results'] ?? '');
    }
    
    // if form view directory's form list view heading is blank, then set it to the default value
    if (($form_view_directory_properties['form_list_view_heading'] ?? '') == '') {
        $form_view_directory_form_list_view_heading = lang('Forum');
        
    // else the form view directory's form list view heading is not blank, so set it to the saved value
    } else {
        $form_view_directory_form_list_view_heading = ($form_view_directory_properties['form_list_view_heading'] ?? '');
    }
    
    // if form view directory's subject heading is blank, then set it to the default value
    if (($form_view_directory_properties['subject_heading'] ?? '') == '') {
        $form_view_directory_subject_heading = 'Subject';
        
    // else the form view directory's subject heading is not blank, so set it to the saved value
    } else {
        $form_view_directory_subject_heading = ($form_view_directory_properties['subject_heading'] ?? '');
    }
    
    // if form view directory's number of submitted forms heading is blank, then set it to the default value
    if (($form_view_directory_properties['number_of_submitted_forms_heading'] ?? '') == '') {
        $form_view_directory_number_of_submitted_forms_heading = lang('Forms');
        
    // else the form view directory's number of submitted forms heading is not blank, so set it to the saved value
    } else {
        $form_view_directory_number_of_submitted_forms_heading = ($form_view_directory_properties['number_of_submitted_forms_heading'] ?? '');
    }
    
    // if calendar view's default view is set to weekly, then prepare to select option
    if (($calendar_view_properties['default_view'] ?? '') == 'weekly') {
        $calendar_view_default_view_monthly = '';
        $calendar_view_default_view_weekly = ' selected="selected"';
        $calendar_view_default_view_upcoming = '';

    // else if calendar view's default view is set to upcoming, then prepare to select option
    } elseif (($calendar_view_properties['default_view'] ?? '') == 'upcoming') {
        $calendar_view_default_view_monthly = '';
        $calendar_view_default_view_weekly = '';
        $calendar_view_default_view_upcoming = ' selected="selected"';

    // else calendar view's default view is empty or is monthly, so prepare to select option
    } else {
        $calendar_view_default_view_monthly = ' selected="selected"';
        $calendar_view_default_view_weekly = '';
        $calendar_view_default_view_upcoming = '';
    }
    
    // Setup the calendar views default number_of_upcoming_events value
    if (($calendar_view_properties['number_of_upcoming_events'] ?? '') == '') {
        $calendar_view_number_of_upcoming_events_value = '5';
    } else {
        $calendar_view_number_of_upcoming_events_value = ($calendar_view_properties['number_of_upcoming_events'] ?? '');
    }
    
    // If the catalog menu is on, or if the original page type was not a catalog page then check the menu checkbox
    if ((($catalog_properties['menu'] ?? '') == '1') || (($catalog_properties['menu'] ?? '') == '')) {
        $catalog_menu_checked = ' checked="checked"';
        
    // else do not check the checkbox
    } else {
        $catalog_menu_checked = '';
    }
    
    // If the catalog search is on, or if the original page type was not a catalog page then check the search checkbox
    if ((($catalog_properties['search'] ?? '') == '1') || (($catalog_properties['search'] ?? '') == '')) {
        $catalog_search_checked = ' checked="checked"';
        
    // else do not check the checkbox
    } else {
        $catalog_search_checked = '';
    }
    
    // set the default number_of_columns value for the catalog page type
    if (($catalog_properties['number_of_columns'] ?? '') == '') {
        $catalog_number_of_columns = '4';
    } else {
        $catalog_number_of_columns = ($catalog_properties['number_of_columns'] ?? '');
    }
    
    // set the default image width value for the catalog page type
    if (($catalog_properties['image_width'] ?? '') == '') {
        $catalog_image_width = '50';
    } else {
        $catalog_image_width = ($catalog_properties['image_width'] ?? '');
    }
    
    // set the default image height value for the catalog page type
    if (($catalog_properties['image_height'] ?? '') == '') {
        $catalog_image_height = '50';
    } else {
        $catalog_image_height = ($catalog_properties['image_height'] ?? '');
    }
    
    // If allow_customer_to_add_product_to_order is on, or if the original page type was not a catalog detail page then check the allow_customer_to_add_product_to_order checkbox
    if ((($catalog_detail_properties['allow_customer_to_add_product_to_order'] ?? '') == '1') || (($catalog_detail_properties['allow_customer_to_add_product_to_order'] ?? '') == '')) {
        $catalog_detail_allow_customer_to_add_product_to_order_checked = ' checked="checked"';
        
    // else do not check the checkbox
    } else {
        $catalog_detail_allow_customer_to_add_product_to_order_checked = '';
    }

    // if product description type is set to full description, then check that radio button
    if (($express_order_properties['product_description_type'] ?? '') == 'full_description') {
        $express_order_product_description_type_full_description_checked = ' checked="checked"';
        $express_order_product_description_type_short_description_checked = '';

    // else product description type is set to short description, so check that radio button
    } else {
        $express_order_product_description_type_full_description_checked = '';
        $express_order_product_description_type_short_description_checked = ' checked="checked"';
    }

    $express_order_shipping_form_checked = '';

    if (($express_order_properties['shipping_form'] ?? '')) {
        $express_order_shipping_form_checked = ' checked="checked"';
    }
    
    // if express order custom field 1 required is enabled prepare to check checkbox
    if (($express_order_properties['custom_field_1_required'] ?? '') == 1) {
        $express_order_custom_field_1_required_checked = ' checked="checked"';
    } else {
        $express_order_custom_field_1_required_checked = '';
    }
    
    // if express order custom field 2 required is enabled prepare to check checkbox
    if (($express_order_properties['custom_field_2_required'] ?? '') == 1) {
        $express_order_custom_field_2_required_checked = ' checked="checked"';
    } else {
        $express_order_custom_field_2_required_checked = '';
    }
    
    // if express order po number is enabled prepare to check checkbox
    if (($express_order_properties['po_number'] ?? '') == 1) {
        $express_order_po_number_checked = ' checked="checked"';
    } else {
        $express_order_po_number_checked = '';
    }

    $express_order_form_checked = '';

    if (($express_order_properties['form'] ?? '') == 1) {
        $express_order_form_checked = ' checked="checked"';
    }

    // If offline payment is always allowed then prepare to check check box.
    if (($express_order_properties['offline_payment_always_allowed'] ?? '') == 1) {
        $express_order_offline_payment_always_allowed_checked = ' checked="checked"';
    } else {
        $express_order_offline_payment_always_allowed_checked = '';
    }

    // If auto-registration is enabled, then check check box.
    if (($express_order_properties['auto_registration'] ?? '') == 1) {
        $express_order_auto_registration_checked = ' checked="checked"';
    } else {
        $express_order_auto_registration_checked = '';
    }
    
    // if order receipt e-mail is enabled prepare to check checkbox
    if (($express_order_properties['order_receipt_email'] ?? '') == 1) {
        $express_order_order_receipt_email_checked = ' checked="checked"';
    } else {
        $express_order_order_receipt_email_checked = '';
    }

    // if order receipt format is set to "plain text", then check the plain text radio button
    if (($express_order_properties['order_receipt_email_format'] ?? '') == 'plain_text') {
        $express_order_order_receipt_email_format_plain_text_checked = ' checked="checked"';
        $express_order_order_receipt_email_format_html_checked = '';

    // else order receipt format is set to "HTML", so check the html radio button
    } else {
        $express_order_order_receipt_email_format_plain_text_checked = '';
        $express_order_order_receipt_email_format_html_checked = ' checked="checked"';
    }

    // if product layout is set to drop-down selection, prepare checked value for radio buttons
    if (($order_form_properties['product_layout'] ?? '') == 'drop-down selection') {
        $order_form_product_layout_list = '';
        $order_form_product_layout_drop_down_selection = ' checked="checked"';

    // else product layout is empty or is list, so prepare checked value for radio buttons
    } else {
        $order_form_product_layout_list = ' checked="checked"';
        $order_form_product_layout_drop_down_selection = '';
    }
    
    // if product description type is set to full description, then check that radio button
    if (($shopping_cart_properties['product_description_type'] ?? '') == 'full_description') {
        $shopping_cart_product_description_type_full_description_checked = ' checked="checked"';
        $shopping_cart_product_description_type_short_description_checked = '';

    // else product description type is set to short description, so check that radio button
    } else {
        $shopping_cart_product_description_type_full_description_checked = '';
        $shopping_cart_product_description_type_short_description_checked = ' checked="checked"';
    }
    
    // if shipping address and arrival address type is enabled prepare to check checkbox
    if (($shipping_address_and_arrival_properties['address_type'] ?? '') == 1) {
        $shipping_address_and_arrival_address_type_checked = ' checked="checked"';
    } else {
        $shipping_address_and_arrival_address_type_checked = '';
    }
    
    // if shipping address and arrival form is enabled prepare to check checkbox
    if (($shipping_address_and_arrival_properties['form'] ?? '') == 1) {
        $shipping_address_and_arrival_form_checked = ' checked="checked"';
    } else {
        $shipping_address_and_arrival_form_checked = '';
    }

    // if product description type is set to full description, then check that radio button
    if (($shipping_method_properties['product_description_type'] ?? '') == 'full_description') {
        $shipping_method_product_description_type_full_description_checked = ' checked="checked"';
        $shipping_method_product_description_type_short_description_checked = '';

    // else product description type is set to short description, so check that radio button
    } else {
        $shipping_method_product_description_type_full_description_checked = '';
        $shipping_method_product_description_type_short_description_checked = ' checked="checked"';
    }
    
    // if billing information custom field 1 required is enabled prepare to check checkbox
    if (($billing_information_properties['custom_field_1_required'] ?? '') == 1) {
        $billing_information_custom_field_1_required_checked = ' checked="checked"';
    } else {
        $billing_information_custom_field_1_required_checked = '';
    }
    
    // if billing information custom field 2 required is enabled prepare to check checkbox
    if (($billing_information_properties['custom_field_2_required'] ?? '') == 1) {
        $billing_information_custom_field_2_required_checked = ' checked="checked"';
    } else {
        $billing_information_custom_field_2_required_checked = '';
    }
    
    // if billing information po number is enabled prepare to check checkbox
    if (($billing_information_properties['po_number'] ?? '') == 1) {
        $billing_information_po_number_checked = ' checked="checked"';
    } else {
        $billing_information_po_number_checked = '';
    }

    $billing_information_form_checked = '';

    if (($billing_information_properties['form'] ?? '') == 1) {
        $billing_information_form_checked = ' checked="checked"';
    }

    // if product description type is set to full description, then check that radio button
    if (($order_preview_properties['product_description_type'] ?? '') == 'full_description') {
        $order_preview_product_description_type_full_description_checked = ' checked="checked"';
        $order_preview_product_description_type_short_description_checked = '';

    // else product description type is set to short description, so check that radio button
    } else {
        $order_preview_product_description_type_full_description_checked = '';
        $order_preview_product_description_type_short_description_checked = ' checked="checked"';
    }

    // If offline payment is always allowed then prepare to check check box.
    if (($order_preview_properties['offline_payment_always_allowed'] ?? '') == 1) {
        $order_preview_offline_payment_always_allowed_checked = ' checked="checked"';
    } else {
        $order_preview_offline_payment_always_allowed_checked = '';
    }

    // If auto-registration is enabled, then check check box.
    if (($order_preview_properties['auto_registration'] ?? '') == 1) {
        $order_preview_auto_registration_checked = ' checked="checked"';
    } else {
        $order_preview_auto_registration_checked = '';
    }

    // if order receipt e-mail is enabled prepare to check checkbox
    if (($order_preview_properties['order_receipt_email'] ?? '') == 1) {
        $order_preview_order_receipt_email_checked = ' checked="checked"';
    } else {
        $order_preview_order_receipt_email_checked = '';
    }

    // if order receipt e-mail format is set to "plain text", then check the plain text radio button
    if (($order_preview_properties['order_receipt_email_format'] ?? '') == 'plain_text') {
        $order_preview_order_receipt_email_format_plain_text_checked = ' checked="checked"';
        $order_preview_order_receipt_email_format_html_checked = '';

    // else order receipt format is set to "HTML", so check the html radio button
    } else {
        $order_preview_order_receipt_email_format_plain_text_checked = '';
        $order_preview_order_receipt_email_format_html_checked = ' checked="checked"';
    }

    // if product description type is set to full description, then check that radio button
    if (($order_receipt_properties['product_description_type'] ?? '') == 'full_description') {
        $order_receipt_product_description_type_full_description_checked = ' checked="checked"';
        $order_receipt_product_description_type_short_description_checked = '';

    // else product description type is set to short description, so check that radio button
    } else {
        $order_receipt_product_description_type_full_description_checked = '';
        $order_receipt_product_description_type_short_description_checked = ' checked="checked"';
    }
    
    $output_search_results_page_type_properties = '';

    // If advanced site search is enabled then output row for folder pick list
    // for search results properties.
    if (SEARCH_TYPE == 'advanced') {
        $output_search_results_page_type_properties .=
            '<div class="col-12 md:col-12 lg:col-6 my-3' . $search_results_search_folder_id_row_style . '" id="search_results_search_folder_id_row">
                <label for="search_results_search_folder_id" class="form-label">' . lang('Search Folder') . '</label>
                <select name="search_results_search_folder_id" id="search_results_search_folder_id" class="form-control"  >' . select_folder(($search_results_properties['search_folder_id'] ?? '')) . '</select>
            </div>';
    }

    $output_ecommerce_page_type_properties = '';
    
    if (ECOMMERCE == true) {
        // if the user is an advanced user then prepare to output search results page type properties
        if ($user['role'] < 3) {
            $output_search_results_page_type_properties .=
                '<div class="col-12 my-3' . $search_results_search_catalog_items_row_style . '" id="search_results_search_catalog_items_row">
                    <div class="form-field">
                        <div class="switch"><input value="1" id="search_results_search_catalog_items" name="search_results_search_catalog_items" class="collapse-switcher" type="checkbox" role="switch"' . $search_results_search_catalog_items_checked . ' data-bs-target="#search_catalog_items_options_row" /></div>
                        <label class="" for="search_results_search_catalog_items">' . lang('Search Products') . '</label>
                    </div>
                    <div class="collapse popover  fade bs-popover-bottom p-0 mb-3" id="search_catalog_items_options_row">
                        <div class="popover-arrow" style="position: absolute; left: 0px; transform: translate(59px, 0px);"></div>
                        <div class="popover-body">
                            <div class="row">
                                <div class="col-12 md:col-12 lg:col-6 my-1">
                                    <label for="search_results_product_group_id" class="form-label">' . lang('In Product Group') . '</label>
                                    ' . pg_page_form_group_field('search_results_product_group_id', $search_results_properties['product_group_id'] ?? '', false, lang(array('string'=>'Select {var:1}','vars'=>array(lang('Product Group')) ))) . '
                                    <div class="form-text">' . lang('leave unselected for all product groups') . '</div>
                                </div>
                                <div class="col-12 lg:col-6 my-1">
                                    <label for="search_results_catalog_detail_page_id" class="form-label">' . lang('Catalog Detail Page') . '</label>
                                    ' . pg_page_form_page_field('search_results_catalog_detail_page_id', ($search_results_properties['catalog_detail_page_id'] ?? ''), 'catalog detail', lang(array('string'=>'Select {var:1}','vars'=>array(lang('Page')) ))) . '
                                </div>
                            </div>
                        </div>
                    </div>
                </div>';
        }

        $output_express_order_offline_payment_rows = '';
        $output_express_order_offline_payment_checkbox_rows = '';
        $output_order_preview_offline_payment_rows = '';
        $output_order_preview_offline_payment_checkbox_rows = '';
        
        // if allow offline orders is on, then output offline payment label
        if (ECOMMERCE_OFFLINE_PAYMENT == TRUE) {
            $output_express_order_offline_payment_rows = 
            '<div class="col-12 sm:col-6 lg:col-4 my-3' . $express_order_offline_payment_label_row_style . '" id="express_order_offline_payment_label_row">
                <label class="form-label" for="express_order_offline_payment_label">'. lang('Offline Payment Label') . '</label>
                <input value="' . h(($express_order_properties['offline_payment_label'] ?? '')) . '" type="text" id="express_order_offline_payment_label" name="express_order_offline_payment_label" class="form-control" maxlength="255" >
            </div>';
            $output_express_order_offline_payment_checkbox_rows = 
            '<div class="col-12 my-3' . $express_order_offline_payment_always_allowed_row_style . '" id="express_order_offline_payment_always_allowed_row">
                <div class="form-field">
                    <div class="switch"><input class="" type="checkbox" name="express_order_offline_payment_always_allowed" id="express_order_offline_payment_always_allowed" value="1"' . $express_order_offline_payment_always_allowed_checked . ' /></div>
                    <label class="" for="express_order_offline_payment_always_allowed">' . lang('Always Allow Offline Payments') . '</label>
                </div>
            </div>';
            
            $output_order_preview_offline_payment_rows = 
            '<div class="col-12 sm:col-6 lg:col-4 my-3' . $order_preview_offline_payment_label_row_style . '" id="order_preview_offline_payment_label_row">
                <label class="form-label" for="order_preview_offline_payment_label">'. lang('Offline Payment Label') . '</label>
                <input value="' . h(($order_preview_properties['offline_payment_label'] ?? '')) . '" type="text" id="order_preview_offline_payment_label" name="order_preview_offline_payment_label" class="form-control" maxlength="255" >
            </div>';
            $output_order_preview_offline_payment_checkbox_rows = 
            '<div class="col-12 my-3' . $order_preview_offline_payment_always_allowed_row_style . '" id="order_preview_offline_payment_always_allowed_row">
                <div class="form-field">
                    <div class="switch"><input class="" type="checkbox" name="order_preview_offline_payment_always_allowed" id="order_preview_offline_payment_always_allowed" value="1"' . $order_preview_offline_payment_always_allowed_checked . ' /></div>
                    <label class="" for="order_preview_offline_payment_always_allowed">' . lang('Always Allow Offline Payments') . '</label>
                </div>
            </div>';
        }
        
        $output_ecommerce_page_type_properties =
            '<div class="col-12 md:col-6 my-3' . $catalog_product_group_id_row_style . '" id="catalog_product_group_id_row">
                <label for="catalog_product_group_id" class="form-label">' . lang('Product Group') . '</label>
                ' . pg_page_form_group_field('catalog_product_group_id', $catalog_properties['product_group_id'] ?? '', false, lang(array('string'=>'Select {var:1}','vars'=>array(lang('Product Group')) ))) . '
                <div class="form-text">' . lang('leave unselected for all product groups') . '</div>
            </div>
            <div class="col-12 my-3' . $catalog_menu_row_style . '" id="catalog_menu_row">
                <div class="form-field">
                    <div class="switch"><input class="" type="checkbox" id="catalog_menu" name="catalog_menu" value="1"' . $catalog_menu_checked . '></div>
                    <label class="" for="catalog_menu">' . lang('Enable Menu') . '</label>
                </div>
            </div>
            <div class="col-12 my-3' . $catalog_search_row_style . '" id="catalog_search_row">
                <div class="form-field">
                    <div class="switch"><input class="" type="checkbox" id="catalog_search" name="catalog_search" value="1"' . $catalog_search_checked . '></div>
                    <label class="" for="catalog_search">' . lang('Enable Search') . '</label>
                </div>
            </div>
            <div class="col-12 sm:col-6 lg:col-4 my-3' . $catalog_number_of_featured_items_row_style . '" id="catalog_number_of_featured_items_row">
                <label for="catalog_number_of_featured_items" class="form-label">' . lang('Number of Featured Items') . '</label>
                <input value="' . h($catalog_properties['number_of_featured_items'] ?? '') . '" type="text" name="catalog_number_of_featured_items" id="catalog_number_of_featured_items" maxlength="2" class="form-control text-start" inputmode="numeric" data-inputmask-alias="integer" data-inputmask-allowminus="false"  data-inputmask-placeholder="0" />
            </div>
            <div class="col-12 sm:col-6 lg:col-4 my-3' . $catalog_number_of_new_items_row_style . '" id="catalog_number_of_new_items_row">
                <label for="catalog_number_of_new_items" class="form-label">' . lang('Number of New Items') . '</label>
                <input value="' . h($catalog_properties['number_of_new_items'] ?? '') . '" type="text" name="catalog_number_of_new_items" id="catalog_number_of_new_items" maxlength="2" class="form-control text-start" inputmode="numeric" data-inputmask-alias="integer" data-inputmask-allowminus="false"  data-inputmask-placeholder="0" />
            </div>
            <div class="col-12 sm:col-6 lg:col-4 my-3' . $catalog_number_of_columns_row_style . '" id="catalog_number_of_columns_row">
                <label for="catalog_number_of_columns" class="form-label">' . lang('Number of Columns') . '</label>
                <input value="' . h($catalog_number_of_columns) . '" type="text" name="catalog_number_of_columns" id="catalog_number_of_columns" maxlength="2" class="form-control text-start" inputmode="numeric" data-inputmask-alias="integer" data-inputmask-allowminus="false"  data-inputmask-placeholder="0" />
            </div>
            <div class="col-12">
                <div class="row">
                    <div class="col-12 sm:col-6 lg:col-4 my-3' . $catalog_image_width_row_style . '" id="catalog_image_width_row">
                        <label for="catalog_image_width" class="form-label">' . lang('Image Width') . '</label>
                        <label class="form-control form-adorn form-adorn-end my-3">
                            <span class="form-adorn-text" aria-hidden="true">' . lang('pixels') . '</span>
                            <input value="' . h($catalog_image_width) . '" type="text" name="catalog_image_width" id="catalog_image_width" maxlength="4" class="form-ghost text-end" inputmode="numeric" data-inputmask-alias="integer" data-inputmask-allowminus="false"  data-inputmask-placeholder="0" />
                        </label>
                    </div>
                    <div class="col-12 sm:col-6 lg:col-4 my-3' . $catalog_image_height_row_style . '" id="catalog_image_height_row">
                        <label for="catalog_image_height" class="form-label">' . lang('Image Height') . '</label>
                        <label class="form-control form-adorn form-adorn-end my-3">
                            <span class="form-adorn-text" aria-hidden="true">' . lang('pixels') . '</span>
                            <input value="' . h($catalog_image_height) . '" type="text" name="catalog_image_height" id="catalog_image_height" maxlength="4" class="form-ghost text-end" inputmode="numeric" data-inputmask-alias="integer" data-inputmask-allowminus="false"  data-inputmask-placeholder="0" />
                        </label>
                    </div>
                </div>
            </div>
            <div class="col-12 sm:col-6 lg:col-4 my-3' . $catalog_back_button_label_row_style . '" id="catalog_back_button_label_row">
                <label for="catalog_back_button_label" class="form-label">' . lang('Back Button Label') . '</label>
                <input value="' . h($catalog_properties['back_button_label'] ?? '') . '" type="text" name="catalog_back_button_label" id="catalog_back_button_label" maxlength="50" class="form-control" />
            </div>
            <div class="col-12 lg:col-6 my-3' . $catalog_catalog_detail_page_id_row_style . '" id="catalog_catalog_detail_page_id_row">
                <label for="catalog_catalog_detail_page_id" class="form-label">' . lang('Catalog Detail Page') . '</label>
                ' . pg_page_form_page_field('catalog_catalog_detail_page_id', ($catalog_properties['catalog_detail_page_id'] ?? ''), 'catalog detail', lang(array('string'=>'Select {var:1}','vars'=>lang('Page') ))) . '
            </div>
            <div class="col-12 my-3' . $catalog_detail_allow_customer_to_add_product_to_order_row_style . '" id="catalog_detail_allow_customer_to_add_product_to_order_row">
                <div class="form-field">
                    <div class="switch"><input id="catalog_detail_allow_customer_to_add_product_to_order" name="catalog_detail_allow_customer_to_add_product_to_order" class="collapse-switcher" value="1"' . $catalog_detail_allow_customer_to_add_product_to_order_checked . ' type="checkbox" role="switch" data-bs-target="#catalog_detail_allow_customer_to_add_product_to_order_row_popover" /></div>
                    <label class="" for="catalog_detail_allow_customer_to_add_product_to_order">' . lang('Allow customer to add product to order') . '</label>
                </div>
                <div class="collapse popover  fade bs-popover-bottom p-0 mb-3" id="catalog_detail_allow_customer_to_add_product_to_order_row_popover">
                    <div class="popover-arrow" style="position: absolute; left: 0px; transform: translate(59px, 0px);"></div>
                    <div class="popover-body">
                        <div class="row">
                            <div class="col-12 md:col-12 my-1">
                                <label for="catalog_detail_add_button_label" class="form-label">' . lang('Add Button Label') . '</label>
                                <input value="' . h($catalog_detail_properties['add_button_label'] ?? '') . '" type="text" name="catalog_detail_add_button_label" id="catalog_detail_add_button_label" placeholder="' . h(pg_page_form_button_label_shown('add')) . '" maxlength="50" class="form-control" />
                            </div>
                            <div class="col-12 md:col-12 my-1">
                                <label for="catalog_detail_next_page_id" class="form-label">' . lang('Next Page') . '</label>
                                ' . pg_page_form_page_field('catalog_detail_next_page_id', ($catalog_detail_properties['next_page_id'] ?? ''), '', lang(array('string'=>'Select {var:1}','vars'=>lang('Page') ))) . '
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-12 sm:col-6 lg:col-4 my-3' . $catalog_detail_back_button_label_row_style . '" id="catalog_detail_back_button_label_row">
                <label for="catalog_detail_back_button_label" class="form-label">' . lang('Back Button Label') . '</label>
                <input value="' . h($catalog_detail_properties['back_button_label'] ?? '') . '" type="text" name="catalog_detail_back_button_label" id="catalog_detail_back_button_label" maxlength="50" class="form-control" />
            </div>
            ' . pg_page_form_type_group('express order', lang('Cart and Products'), $page_type) . '
            <div class="col-12 sm:col-6 lg:col-4 my-3' . $express_order_shopping_cart_label_row_style . '" id="express_order_shopping_cart_label_row">
                <label for="express_order_shopping_cart_label" class="form-label">' . lang('Shopping Cart Label') . '</label>
                <input value="' . h($express_order_properties['shopping_cart_label'] ?? '') . '" type="text" name="express_order_shopping_cart_label" id="express_order_shopping_cart_label" maxlength="50" class="form-control" />
            </div>
            <div class="col-12 sm:col-6 lg:col-4 my-3' . $express_order_quick_add_label_row_style . '" id="express_order_quick_add_label_row">
                <label for="express_order_quick_add_label" class="form-label">' . lang('Quick Add Label') . '</label>
                <input value="' . h($express_order_properties['quick_add_label'] ?? '') . '" type="text" name="express_order_quick_add_label" id="express_order_quick_add_label" maxlength="255" class="form-control" />
            </div>
            <div class="col-12 sm:col-6 lg:col-4 my-3' . $express_order_quick_add_product_group_id_row_style . '" id="express_order_quick_add_product_group_id_row">
                <label for="express_order_quick_add_product_group_id" class="form-label">' . lang('Quick Add Product Group') . '</label>
                ' . pg_page_form_group_field('express_order_quick_add_product_group_id', $express_order_properties['quick_add_product_group_id'] ?? '', true, lang(array('string'=>'Select {var:1}','vars'=>array(lang('Product Group')) ))) . '
            </div>
            <div class="col-12 my-3' . $express_order_product_description_type_row_style . '" id="express_order_product_description_type_row">
                <fieldset>
                    <legend class="form-label fs-md">' . lang('Product Description Type') . '</legend>
                    <div class="form-field">
                        <input value="full_description" class="radio" type="radio" id="express_order_product_description_type_full_description" name="express_order_product_description_type"' . $express_order_product_description_type_full_description_checked . '>
                        <label class="" for="express_order_product_description_type_full_description">'. lang('Full Description') . '</label>
                    </div>
                    <div class="form-field">
                        <input value="short_description" class="radio" type="radio" id="express_order_product_description_type_short_description" name="express_order_product_description_type"' . $express_order_product_description_type_short_description_checked . '>
                        <label class="" for="express_order_product_description_type_short_description">'. lang('Short Description') . '</label>
                    </div>
                </fieldset>
            </div>
            <div class="col-12 sm:col-6 lg:col-4 my-3' . $express_order_special_offer_code_label_row_style . '" id="express_order_special_offer_code_label_row">
                <label for="express_order_special_offer_code_label" class="form-label">' . lang('Special Offer Code Label') . '</label>
                <input value="' . h($express_order_properties['special_offer_code_label'] ?? '') . '" type="text" name="express_order_special_offer_code_label" id="express_order_special_offer_code_label" maxlength="50" class="form-control" />
            </div>
            <div class="col-12 sm:col-6 lg:col-8 my-3' . $express_order_special_offer_code_message_row_style . '" id="express_order_special_offer_code_message_row">
                <label for="express_order_special_offer_code_message" class="form-label">' . lang('Special Offer Code Message') . '</label>
                <input value="' . h($express_order_properties['special_offer_code_message'] ?? '') . '" type="text" name="express_order_special_offer_code_message" id="express_order_special_offer_code_message" maxlength="255" class="form-control" />
            </div>
            ' . pg_page_form_type_group('express order', lang('Checkout Fields'), $page_type) . '
            <div class="col-12 my-3' . $express_order_shipping_form_row_style . '" id="express_order_shipping_form_row">
                <div class="form-field">
                    <div class="switch"><input value="1" id="express_order_shipping_form" name="express_order_shipping_form" class="" type="checkbox" role="switch" onclick="toggle_express_order_custom_shipping_form();show_or_hide_express_order_custom_billing_form();"' . $express_order_shipping_form_checked . '/></div>
                    <label class="" for="express_order_shipping_form">' . lang('Enable Custom Shipping Form') . '</label>
                </div>
                <script>
                    var original_express_order_shipping_form = "' . ($express_order_properties['shipping_form'] ?? '') . '";
                </script>

                <div id="express_order_shipping_form_notice" class="d-none">
                    <div class="alert theme-primary">
                       <p class="mb-0">' . lang('When ready, click \'Save & Continue\' at the bottom of this screen to create the Custom Shipping Form.') . '</p>
                    </div>
                </div>
            </div>
            <div class="col-12 sm:col-6 my-3' . $express_order_custom_field_1_label_row_style . '" id="express_order_custom_field_1_label_row">
                <div class="border-1 border p-3 my-3 rounded-4">
                    <label for="express_order_custom_field_1_label" class="form-label">' . lang('Custom Field #1 Label') . '</label>
                    <input value="' . h($express_order_properties['custom_field_1_label'] ?? '') . '" type="text" name="express_order_custom_field_1_label" id="express_order_custom_field_1_label" maxlength="255" class="form-control" />
                    <div class="form-field ms-1 mt-3">
                        <div class="switch"><input class="" type="checkbox" name="express_order_custom_field_1_required" id="express_order_custom_field_1_required" value="1"' . $express_order_custom_field_1_required_checked . ' /></div>
                        <label class="" for="express_order_custom_field_1_required">' . lang('Required') . '</label>
                    </div>
                </div>
            </div>
            <div class="col-12 sm:col-6 my-3' . $express_order_custom_field_2_label_row_style . '" id="express_order_custom_field_2_label_row">
                <div class="border-1 border p-3 my-3 rounded-4">
                    <label for="express_order_custom_field_2_label" class="form-label">' . lang('Custom Field #2 Label') . '</label>
                    <input value="' . h($express_order_properties['custom_field_2_label'] ?? '') . '" type="text" name="express_order_custom_field_2_label" id="express_order_custom_field_2_label" maxlength="255" class="form-control" />
                    <div class="form-field ms-1 mt-3">
                        <div class="switch"><input class="" type="checkbox" name="express_order_custom_field_2_required" id="express_order_custom_field_2_required" value="1"' . $express_order_custom_field_2_required_checked . ' /></div>
                        <label class="" for="express_order_custom_field_2_required">' . lang('Required') . '</label>
                    </div>
                </div>
            </div>
            <div class="col-12 my-3' . $express_order_po_number_row_style . '" id="express_order_po_number_row">
                <div class="form-field">
                    <div class="switch"><input class="" type="checkbox" name="express_order_po_number" id="express_order_po_number" value="1"' . $express_order_po_number_checked . ' /></div>
                    <label class="" for="express_order_po_number">' . lang('Enable PO Number') . '</label>
                </div>
            </div>
            <div class="col-12 my-3' . $express_order_form_row_style . '" id="express_order_form_row">
                <div class="form-field">
                    <div class="switch"><input value="1"' . $express_order_form_checked . ' id="express_order_form" name="express_order_form" class="collapse-switcher" type="checkbox" onclick="show_or_hide_express_order_custom_billing_form()" data-bs-target="#show_or_hide_express_order_custom_billing_form_row"/></div>
                    <label class="" for="express_order_form">' . lang('Enable Custom Billing Form') . '</label>
                </div>
                <script>var original_express_order_form = "' . ($express_order_properties['form'] ?? '') . '";</script>
                <div class="collapse popover  fade bs-popover-bottom p-0 mb-3 w-100" id="show_or_hide_express_order_custom_billing_form_row">
                    <div class="popover-arrow" style="position: absolute; left: 0px; transform: translate(59px, 0px);"></div>
                    <div class="popover-body">
                        <div class="row">
                            <div class="col-12 my-1 d-none" id="express_order_form_notice">
                                <div class="alert theme-primary">
                                   <p class="mb-0">' . lang('When ready, click \'Save & Continue\' at the bottom of this screen to create the Custom Billing Form.') . '</p>
                                </div>
                            </div>
                            <div class="col-12 md:col-6 lg:col-8 my-1' . $express_order_form_name_row_style . '" id="express_order_form_name_row">
                                <label for="express_order_form_name" class="form-label">' . lang('Form Title for Display') . '</label>
                                <input value="' . h(($express_order_properties['form_name'] ?? '')) . '" type="text" name="express_order_form_name" id="express_order_form_name" maxlength="100" class="form-control" />
                            </div>
                            <div class="col-12 md:col-6 lg:col-4 my-1' . $express_order_form_label_column_width_row_style . '" id="express_order_form_label_column_width_row">
                                <label for="express_order_form_label_column_width" class="form-label">' . lang('Label Column Width') . '</label>
                                <label class="form-control form-adorn form-adorn-end">
                                    <span class="form-adorn-text" aria-hidden="true">%</span>
                                    <input value="' . h(($express_order_properties['form_label_column_width'] ?? '')) . '" type="text" name="express_order_form_label_column_width" id="express_order_form_label_column_width" maxlength="3" class="form-ghost" maxlength="3" inputmode="numeric" data-inputmask-alias="decimal" data-inputmask-placeholder="0"  style="text-align: right;" />
                                </label>
                                <div class="form-text text-end">'. lang('leave blank for auto') . '</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            ' . pg_page_form_type_group('express order', lang('Payment and Account'), $page_type) . '
            <div class="col-12 my-3' . $express_order_auto_registration_row_style . '" id="express_order_auto_registration_row">
                <div class="form-field">
                    <div class="switch"><input class="" type="checkbox" name="express_order_auto_registration" id="express_order_auto_registration" value="1"' . $express_order_auto_registration_checked . ' /></div>
                    <label class="" for="express_order_auto_registration">' . lang('Enable Auto-Registration') . '</label>
                </div>
            </div>
            ' . $output_express_order_offline_payment_checkbox_rows . '
            <div class="col-12 lg:col-6 my-3' . $express_order_card_verification_number_page_id_row_style . '" id="express_order_card_verification_number_page_id_row">
                <label for="express_order_card_verification_number_page_id" class="form-label">' . lang('Card Verification Number Page') . '</label>
                ' . pg_page_form_page_field('express_order_card_verification_number_page_id', ($express_order_properties['card_verification_number_page_id'] ?? ''), '', lang(array('string'=>'Select {var:1}','vars'=>array(lang('Page')) ))) . '
            </div>
            ' . $output_express_order_offline_payment_rows . '
            <div class="col-12 lg:col-6 my-3' . $express_order_terms_page_id_row_style . '" id="express_order_terms_page_id_row">
                <label for="express_order_terms_page_id" class="form-label">' . lang('Terms Page') . '</label>
                ' . pg_page_form_page_field('express_order_terms_page_id', ($express_order_properties['terms_page_id'] ?? ''), '', lang(array('string'=>'Select {var:1}','vars'=>array(lang('Page')) ))) . '
            </div>
            ' . pg_page_form_type_group('express order', lang('Buttons'), $page_type) . '
            <div class="col-12 sm:col-6 lg:col-4 my-3' . $express_order_update_button_label_row_style . '" id="express_order_update_button_label_row">
                <label class="form-label" for="express_order_update_button_label">'. lang('Update Button Label') . '</label>
                <input value="' . h($express_order_properties['update_button_label'] ?? '') . '" type="text" id="express_order_update_button_label" placeholder="' . h(pg_page_form_button_label_shown('update', $express_order_properties['shopping_cart_label'] ?? '')) . '" name="express_order_update_button_label" class="form-control" maxlength="50" >
            </div>
            <div class="col-12 sm:col-6 lg:col-4 my-3' . $express_order_purchase_now_button_label_row_style . '" id="express_order_purchase_now_button_label_row">
                <label class="form-label" for="express_order_purchase_now_button_label">'. lang('Purchase Now Button Label') . '</label>
                <input value="' . h($express_order_properties['purchase_now_button_label'] ?? '') . '" type="text" id="express_order_purchase_now_button_label" name="express_order_purchase_now_button_label" class="form-control" maxlength="50" >
            </div>';

        // If hooks are enabled and the user is a designer or administrator then output hook rows for PHP code.
        if ((defined('PHP_REGIONS') and PHP_REGIONS === true) && (USER_ROLE < 2)) {
            $output_ecommerce_page_type_properties .=
                pg_page_form_type_group('express order', lang('Hook Code'), $page_type) . '<div class="col-12">
                    <div class="row">
                        <div class="col-12 lg:col-6 my-3' . $express_order_pre_save_hook_code_row_style . '" id="express_order_pre_save_hook_code_row">
                            <label class="form-label" for="express_order_pre_save_hook_code">' . lang('Pre-Save Hook Code') . '</label>
                            <textarea id="express_order_pre_save_hook_code" name="express_order_pre_save_hook_code" class="form-control">' . h(($express_order_properties['pre_save_hook_code'] ?? '')) . '</textarea>
                        </div>
                        <div class="col-12 lg:col-6 my-3' . $express_order_post_save_hook_code_row_style . '" id="express_order_post_save_hook_code_row">
                            <label class="form-label" for="express_order_post_save_hook_code">' . lang('Post-Save Hook Code') . '</label>
                            <textarea id="express_order_post_save_hook_code" name="express_order_post_save_hook_code" class="form-control">' . h(($express_order_properties['post_save_hook_code'] ?? '')) . '</textarea>
                        </div>
                    </div>
                </div>';
        }

        $output_ecommerce_page_type_properties .=
            pg_page_form_type_group('express order', lang('After the Order'), $page_type) . '
            <div class="col-12 lg:col-6 my-3' . $express_order_next_page_id_row_style . '" id="express_order_next_page_id_row">
                <label class="form-label" for="express_order_next_page_id">' . lang('Next Page') . '</label>
                ' . pg_page_form_page_field('express_order_next_page_id', ($express_order_properties['next_page_id'] ?? ''), 'order receipt', lang(array('string'=>'Select {var:1}','vars'=>array(lang('Order Receipt Page')) ))) . '
            </div>
            <div class="col-12 my-3' . $express_order_order_receipt_email_row_style . '" id="express_order_order_receipt_email_row">
                <div class="form-field">
                    <div class="switch"><input value="1"' . $express_order_order_receipt_email_checked . ' id="express_order_order_receipt_email" name="express_order_order_receipt_email" class="collapse-switcher" type="checkbox" role="switch" data-bs-target="#show_or_hide_express_order_order_receipt_email" /></div>
                    <label class="" for="express_order_order_receipt_email">' . lang('E-mail Order Receipt') . '</label>
                </div>
                <div class="collapse popover  fade bs-popover-bottom p-0 mb-3 w-100" id="show_or_hide_express_order_order_receipt_email">
                    <div class="popover-arrow" style="position: absolute; left: 0px; transform: translate(59px, 0px);"></div>
                    <div class="popover-body">
                        <div class="row">
                            <div class="col-12 sm:col-6 md:col-8 my-1">
                                <label class="form-label" for="express_order_order_receipt_email_subject">' . lang('Subject') . '</label>
                                <input value="' . h(($express_order_properties['order_receipt_email_subject'] ?? '')) . '" type="text" id="express_order_order_receipt_email_subject" name="express_order_order_receipt_email_subject" class="form-control" maxlength="255">
                            </div> 
                            <div class="col-12 my-1">
                                <fieldset>
                                    <legend class="form-label fs-md">' . lang('Format') . '</legend>
                                    <div class="form-field  d-inline-grid me-5">
                                        <input class="radio collapse-switcher" type="radio" id="express_order_order_receipt_email_format_plain_text" name="express_order_order_receipt_email_format"' . $express_order_order_receipt_email_format_plain_text_checked . ' value="plain_text" data-bs-target="#express_order_order_receipt_email_format_plain_text_row" />
                                        <label for="express_order_order_receipt_email_format_plain_text">' . lang('Plain Text') . '</label> 
                                    </div>
                                    <div class="form-field  d-inline-grid me-5">
                                        <input class="radio collapse-switcher" type="radio" id="express_order_order_receipt_email_format_html" name="express_order_order_receipt_email_format"' . $express_order_order_receipt_email_format_html_checked . ' value="html" data-bs-target="#express_order_order_receipt_email_format_html_row"/>
                                        <label for="express_order_order_receipt_email_format_html">' . lang('HTML') . '</label>
                                    </div>
                                </fieldset>
                                <div class="collapse popover fade bs-popover-bottom p-0 mb-3 w-100" id="express_order_order_receipt_email_format_plain_text_row">
                                    <div class="popover-arrow" style="position: absolute; left: 0px; transform: translate(18px, 0px);"></div>
                                    <div class="popover-body">
                                        <div class="row">
                                            <div class="col-12 my-1">
                                              <label for="express_order_order_receipt_email_header" class="form-label">' . lang('Header') . '</label>
                                              <textarea class="form-control" id="express_order_order_receipt_email_header" name="express_order_order_receipt_email_header" rows="3">' . h(($express_order_properties['order_receipt_email_header'] ?? '')) . '</textarea>
                                            </div>
                                            <div class="col-12 my-1">
                                              <label for="express_order_order_receipt_email_footer" class="form-label">' . lang('Footer') . '</label>
                                              <textarea class="form-control" id="express_order_order_receipt_email_footer" name="express_order_order_receipt_email_footer" rows="3">' . h(($express_order_properties['order_receipt_email_footer'] ?? '')) . '</textarea>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="collapse popover fade bs-popover-bottom p-0 mb-3" id="express_order_order_receipt_email_format_html_row">
                                    <div class="popover-arrow" style="position: absolute; left: 0px; transform: translate(111px, 0px);"></div>
                                    <div class="popover-body">
                                        <div class="row">
                                            <div class="col-12 my-1">
                                                <label class="form-label" for="express_order_order_receipt_email_page_id">' . lang('Page') . '</label>
                                                ' . pg_page_form_page_field('express_order_order_receipt_email_page_id', ($express_order_properties['order_receipt_email_page_id'] ?? ''), 'order receipt', lang(array('string'=>'Select {var:1}','vars'=>array(lang('Order Receipt Page')) ))) . '
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-12 md:col-6 lg:col-4 my-3' . $order_form_product_group_id_row_style . '" id="order_form_product_group_id_row">
                <label class="form-label" for="order_form_product_group_id">' . lang('Product Group') . '</label>
                ' . pg_page_form_group_field('order_form_product_group_id', $order_form_properties['product_group_id'] ?? '', true, lang(array('string'=>'Select {var:1}','vars'=>array(lang('Product Group')) ))) . '
            </div>
            <div class="col-12 my-5' . $order_form_product_layout_row_1_style . '" id="order_form_product_layout_row_1">
                <fieldset>
                    <legend class="form-label fs-md">' . lang('Format') . '</legend>
                    <div class="form-field">
                        <input class="radio" type="radio" id="order_form_product_layout_list" name="order_form_product_layout"' . $order_form_product_layout_list . ' value="list" />
                        <label for="order_form_product_layout_list">' . lang('List (full description)') . '</label> 
                    </div>
                    <div class="form-field' . $order_form_product_layout_row_2_style . '" id="order_form_product_layout_row_2">
                        <input class="radio" type="radio" id="order_form_product_layout_drop_down_selection" name="order_form_product_layout"' . $order_form_product_layout_drop_down_selection . ' value="drop-down selection" />
                        <label for="order_form_product_layout_drop_down_selection">' . lang('Drop-Down Selection (short description)') . '</label>
                    </div>
                </fieldset>
            </div>
            <div class="col-12 my-3' . $order_form_add_button_row_style . '" id="order_form_add_button_row">
                <div class="row p-1 border border-1 rounded-4 bg-1">
                    <div class="col-12 md:col-6 lg:col-4 my-3">
                        <label class="form-label" for="order_form_add_button_label">' . lang('Add Button Label') . '</label>
                        <input value="' . h($order_form_properties['add_button_label'] ?? '') . '" type="text" class="form-control" id="order_form_add_button_label" placeholder="' . h(pg_page_form_button_label_shown('add')) . '" name="order_form_add_button_label" maxlength="50"/>
                    </div>
                    <div class="col-12 lg:col-6 my-3">
                        <label class="form-label" for="order_form_add_button_next_page_id">' . lang('Next Page') . '</label>
                        ' . pg_page_form_page_field('order_form_add_button_next_page_id', ($order_form_properties['add_button_next_page_id'] ?? ''), '', lang(array('string'=>'Select {var:1}','vars'=>array(lang('Page')) ))) . '
                    </div> 
                </div>
            </div>
            <div class="col-12 my-3' . $order_form_skip_button_row_style . '" id="order_form_skip_button_row">
                <div class="row p-1 border border-1 rounded-4 bg-1">
                    <div class="col-12 md:col-6 lg:col-4 my-3">
                        <label class="form-label" for="order_form_skip_button_label">' . lang('Skip Button Label') . '</label>
                        <input value="' . h($order_form_properties['skip_button_label'] ?? '') . '" type="text" class="form-control" id="order_form_skip_button_label" name="order_form_skip_button_label" maxlength="50"/>
                    </div>
                    <div class="col-12 lg:col-6 my-3">
                        <label class="form-label" for="order_form_skip_button_next_page_id">' . lang('Next Page') . '</label>
                        ' . pg_page_form_page_field('order_form_skip_button_next_page_id', ($order_form_properties['skip_button_next_page_id'] ?? ''), '', lang(array('string'=>'Select {var:1}','vars'=>array(lang('Page')) ))) . '
                    </div> 
                </div>
            </div>
            ' . pg_page_form_type_group('shopping cart', lang('Cart and Products'), $page_type) . '
            <div class="col-12 md:col-6 lg:col-4 my-3' . $shopping_cart_shopping_cart_label_row_style . '" id="shopping_cart_shopping_cart_label_row">
                <label class="form-label" for="shopping_cart_shopping_cart_label">' . lang('Shopping Cart Label') . '</label>
                <input value="' . h($shopping_cart_properties['shopping_cart_label'] ?? '') . '" type="text" class="form-control" id="shopping_cart_shopping_cart_label" name="shopping_cart_shopping_cart_label" maxlength="50"/>
            </div>
            <div class="col-12 md:col-6 lg:col-4 my-3' . $shopping_cart_quick_add_label_row_style . '" id="shopping_cart_quick_add_label_row">
                <label class="form-label" for="shopping_cart_quick_add_label">' . lang('Quick Add Label') . '</label>
                <input value="' . h($shopping_cart_properties['quick_add_label'] ?? '') . '" type="text" class="form-control" id="shopping_cart_quick_add_label" name="shopping_cart_quick_add_label" maxlength="255"/>
            </div>
            <div class="col-12 md:col-6 lg:col-4 my-3' . $shopping_cart_quick_add_product_group_id_row_style . '" id="shopping_cart_quick_add_product_group_id_row">
                <label class="form-label" for="shopping_cart_quick_add_product_group_id">' . lang('Quick Add Product Group') . '</label>
                ' . pg_page_form_group_field('shopping_cart_quick_add_product_group_id', $shopping_cart_properties['quick_add_product_group_id'] ?? '', true, lang('None')) . '
            </div> 
            <div class="col-12 my-5' . $shopping_cart_product_description_type_row_style . '" id="shopping_cart_product_description_type_row">
                <fieldset>
                    <legend class="form-label fs-md">' . lang('Product Description Type') . '</legend>
                    <div class="form-field">
                        <input class="radio" type="radio" id="shopping_cart_product_description_type_full_description" name="shopping_cart_product_description_type"' . $shopping_cart_product_description_type_full_description_checked . ' value="full_description" />
                        <label for="shopping_cart_product_description_type_full_description">' . lang('Full Description') . '</label> 
                    </div>
                    <div class="form-field">
                        <input class="radio" type="radio" id="shopping_cart_product_description_type_short_description" name="shopping_cart_product_description_type"' . $shopping_cart_product_description_type_short_description_checked . ' value="short_description" />
                        <label for="shopping_cart_product_description_type_short_description">' . lang('Short Description') . '</label>
                    </div>
                </fieldset>
            </div>
            <div class="col-12 md:col-6 lg:col-4 my-3' . $shopping_cart_special_offer_code_label_row_style . '" id="shopping_cart_special_offer_code_label_row">
                <label class="form-label" for="shopping_cart_special_offer_code_label">' . lang('Special Offer Code Label') . '</label>
                <input value="' . h($shopping_cart_properties['special_offer_code_label'] ?? '') . '" type="text" class="form-control" id="shopping_cart_special_offer_code_label" name="shopping_cart_special_offer_code_label" maxlength="50"/>
            </div>
            <div class="col-12 md:col-6 lg:col-8 my-3' . $shopping_cart_special_offer_code_message_row_style . '" id="shopping_cart_special_offer_code_message_row">
                <label class="form-label" for="shopping_cart_special_offer_code_message">' . lang('Special Offer Code Message') . '</label>
                <input value="' . h($shopping_cart_properties['special_offer_code_message'] ?? '') . '" type="text" class="form-control" id="shopping_cart_special_offer_code_message" name="shopping_cart_special_offer_code_message" maxlength="255"/>
            </div>
            ' . pg_page_form_type_group('shopping cart', lang('Buttons'), $page_type) . '
            <div class="col-12 md:col-6 lg:col-4 my-3' . $shopping_cart_update_button_label_row_style . '" id="shopping_cart_update_button_label_row">
                <label class="form-label" for="shopping_cart_update_button_label">' . lang('Update Button Label') . '</label>
                <input value="' . h($shopping_cart_properties['update_button_label'] ?? '') . '" type="text" class="form-control" id="shopping_cart_update_button_label" placeholder="' . h(pg_page_form_button_label_shown('update', $shopping_cart_properties['shopping_cart_label'] ?? '')) . '" name="shopping_cart_update_button_label" maxlength="50"/>
            </div>
            <div class="col-12 md:col-6 lg:col-4 my-3' . $shopping_cart_checkout_button_label_row_style . '" id="shopping_cart_checkout_button_label_row">
                <label class="form-label" for="shopping_cart_checkout_button_label">' . lang('Checkout Button Label') . '</label>
                <input value="' . h($shopping_cart_properties['checkout_button_label'] ?? '') . '" type="text" class="form-control" id="shopping_cart_checkout_button_label" placeholder="' . h(pg_page_form_button_label_shown('checkout')) . '" name="shopping_cart_checkout_button_label" maxlength="50"/>
            </div>';

        // If hooks are enabled and the user is a designer or administrator then output hook row for PHP code.
        if ((defined('PHP_REGIONS') and PHP_REGIONS === true) && (USER_ROLE < 2)) {
            $output_ecommerce_page_type_properties .=
                pg_page_form_type_group('shopping cart', lang('Hook Code'), $page_type) . '<div class="col-12 my-3' . $shopping_cart_hook_code_row_style . '" id="shopping_cart_hook_code_row">
                    <label class="form-label" for="shopping_cart_hook_code">' . lang('Hook Code') . '</label>
                    <textarea id="shopping_cart_hook_code" name="shopping_cart_hook_code" class="form-control">' . h(($shopping_cart_properties['hook_code'] ?? '')) . '</textarea>
                </div>';
        }

        $output_ecommerce_page_type_properties .=
            pg_page_form_type_group('shopping cart', lang('After the Cart'), $page_type) . '
            <div class="col-12 lg:col-6 my-3' . $shopping_cart_next_page_id_with_shipping_row_style . '" id="shopping_cart_next_page_id_with_shipping_row">
                <label class="form-label" for="shopping_cart_next_page_id_with_shipping">' . lang('Next Page') . ' (' . lang('with shipping') . ')</label>
                ' . pg_page_form_page_field('shopping_cart_next_page_id_with_shipping', ($shopping_cart_properties['next_page_id_with_shipping'] ?? ''), array('shipping address and arrival', 'express order'), lang(array('string'=>'Select {var:1}','vars'=>array(lang('Shipping Address & Arrival or Express Order Page')) ))) . '
            </div>
            <div class="col-12 lg:col-6 my-3' . $shopping_cart_next_page_id_without_shipping_row_style . '" id="shopping_cart_next_page_id_without_shipping_row">
                <label class="form-label" for="shopping_cart_next_page_id_without_shipping">' . lang('Next Page') . ' (' . lang('without shipping') . ')</label>
                ' . pg_page_form_page_field('shopping_cart_next_page_id_without_shipping', ($shopping_cart_properties['next_page_id_without_shipping'] ?? ''), array('billing information', 'express order'), lang(array('string'=>'Select {var:1}','vars'=>array(lang('Billing Information or Express Order Page')) ))) . '
            </div> 
            <div class="col-12 my-3' . $shipping_address_and_arrival_address_type_row_style . '" id="shipping_address_and_arrival_address_type_row">
                <div class="form-field">
                    <div class="switch"><input value="1" id="shipping_address_and_arrival_address_type" name="shipping_address_and_arrival_address_type" class="collapse-switcher" type="checkbox"' . $shipping_address_and_arrival_address_type_checked . '  data-bs-target="#shipping_address_and_arrival_address_type_page_row"/></div>
                    <label class="" for="shipping_address_and_arrival_address_type">' . lang('Enable Address Type') . '</label>
                </div>
                <div class="collapse popover  fade bs-popover-bottom p-0 mb-3" id="shipping_address_and_arrival_address_type_page_row">
                    <div class="popover-arrow" style="position: absolute; left: 0px; transform: translate(59px, 0px);"></div>
                    <div class="popover-body">
                        <div class="row">
                            <div class="col-12 my-1">
                                <label class="form-label" for="shipping_address_and_arrival_address_type_page_id">' . lang('Address Type Page') . '</label>
                                ' . pg_page_form_page_field('shipping_address_and_arrival_address_type_page_id', ($shipping_address_and_arrival_properties['address_type_page_id'] ?? ''), '', lang(array('string'=>'Select {var:1}','vars'=>array(lang('Page')) ))) . '
                            </div> 
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-12 my-3' . $shipping_address_and_arrival_form_row_style . '" id="shipping_address_and_arrival_form_row">
                <div class="form-field">
                    <div class="switch"><input value="1"' . $shipping_address_and_arrival_form_checked . ' id="shipping_address_and_arrival_form" name="shipping_address_and_arrival_form" class="collapse-switcher" type="checkbox" onclick="show_or_hide_custom_shipping_form()" data-bs-target="#show_or_hide_custom_shipping_form_row"/></div>
                    <label class="" for="shipping_address_and_arrival_form">' . lang('Enable Custom Shipping Form') . '</label>
                </div>
                <script type="text/javascript">var original_shipping_address_and_arrival_form = "' . ($shipping_address_and_arrival_properties['form'] ?? '') . '";</script>
                <div class="collapse popover  fade bs-popover-bottom p-0 mb-3 w-100" id="show_or_hide_custom_shipping_form_row">
                    <div class="popover-arrow" style="position: absolute; left: 0px; transform: translate(59px, 0px);"></div>
                    <div class="popover-body">
                        <div class="row">
                            <div class="col-12 my-1 d-none" id="shipping_address_and_arrival_form_notice">
                                <div class="alert theme-primary">
                                   <p class="mb-0">' . lang('When ready, click \'Save & Continue\' at the bottom of this screen to create the Custom Shipping Form.') . '</p>
                                </div>
                            </div>
                            <div class="col-12 md:col-6 lg:col-8 my-1' . $shipping_address_and_arrival_form_name_row_style . '" id="shipping_address_and_arrival_form_name_row">
                                <label for="shipping_address_and_arrival_form_name" class="form-label">' . lang('Form Title for Display') . '</label>
                                <input value="' . h(($shipping_address_and_arrival_properties['form_name'] ?? '')) . '" type="text" name="shipping_address_and_arrival_form_name" id="shipping_address_and_arrival_form_name" maxlength="100" class="form-control" />
                            </div>
                            <div class="col-12 md:col-6 lg:col-4 my-1' . $shipping_address_and_arrival_form_label_column_width_row_style . '" id="shipping_address_and_arrival_form_label_column_width_row">
                                <label for="shipping_address_and_arrival_form_label_column_width" class="form-label">' . lang('Label Column Width') . '</label>
                                <label class="form-control form-adorn form-adorn-end">
                                    <span class="form-adorn-text" aria-hidden="true">%</span>
                                    <input value="' . h(($shipping_address_and_arrival_properties['form_label_column_width'] ?? '')) . '" type="text" name="shipping_address_and_arrival_form_label_column_width" id="shipping_address_and_arrival_form_label_column_width" maxlength="3" class="form-ghost" maxlength="3" inputmode="numeric" data-inputmask-alias="decimal" data-inputmask-placeholder="0"  style="text-align: right;" />
                                </label>
                                <div class="form-text text-end">'. lang('leave blank for auto') . '</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-12 my-3' . $shipping_address_and_arrival_submit_button_row_style . '" id="shipping_address_and_arrival_submit_button_row">
                <div class="row p-1 border border-1 rounded-4 bg-1">
                    <div class="col-12 md:col-6 lg:col-4 my-3">
                        <label class="form-label" for="shipping_address_and_arrival_submit_button_label">' . lang('Submit Button Label') . '</label>
                        <input value="' . h($shipping_address_and_arrival_properties['submit_button_label'] ?? '') . '" type="text" class="form-control" id="shipping_address_and_arrival_submit_button_label" name="shipping_address_and_arrival_submit_button_label" maxlength="50"/>
                    </div>
                    <div class="col-12 lg:col-6 my-3">
                        <label class="form-label" for="shipping_address_and_arrival_next_page_id">' . lang('Next Page') . '</label>
                        ' . pg_page_form_page_field('shipping_address_and_arrival_next_page_id', ($shipping_address_and_arrival_properties['next_page_id'] ?? ''), 'shipping method', lang(array('string'=>'Select {var:1}','vars'=>array(lang('Shipping Method Page')) ))) . '
                    </div> 
                </div>
            </div>
            <div class="col-12 my-3' . $shipping_method_product_description_type_row_style . '" id="shipping_method_product_description_type_row">
                <fieldset>
                    <legend class="form-label fs-md">' . lang('Product Description Type') . '</legend>
                    <div class="form-field">
                        <input value="full_description" class="radio" type="radio" id="shipping_method_product_description_type_full_description" name="shipping_method_product_description_type"' . $shipping_method_product_description_type_full_description_checked . '>
                        <label class="" for="shipping_method_product_description_type_full_description">'. lang('Full Description') . '</label>
                    </div>
                    <div class="form-field">
                        <input value="short_description" class="radio" type="radio" id="shipping_method_product_description_type_short_description" name="shipping_method_product_description_type"' . $shipping_method_product_description_type_short_description_checked . '>
                        <label class="" for="shipping_method_product_description_type_short_description">'. lang('Short Description') . '</label>
                    </div>
                </fieldset>
            </div>
            <div class="col-12 my-3' . $shipping_method_submit_button_row_style . '" id="shipping_method_submit_button_row">
                <div class="row p-1 border border-1 rounded-4 bg-1">
                    <div class="col-12 md:col-6 lg:col-4 my-3">
                        <label class="form-label" for="shipping_method_submit_button_label">' . lang('Submit Button Label') . '</label>
                        <input value="' . h($shipping_method_properties['submit_button_label'] ?? '') . '" type="text" class="form-control" id="shipping_method_submit_button_label" name="shipping_method_submit_button_label" maxlength="50"/>
                    </div>
                    <div class="col-12 lg:col-6 my-3">
                        <label class="form-label" for="shipping_method_next_page_id">' . lang('Next Page') . '</label>
                        ' . pg_page_form_page_field('shipping_method_next_page_id', ($shipping_method_properties['next_page_id'] ?? ''), '', lang(array('string'=>'Select {var:1}','vars'=>array(lang('Page')) ))) . '
                    </div> 
                </div>
            </div>
            <div class="col-12 sm:col-6 my-3' . $billing_information_custom_field_1_label_row_style . '" id="billing_information_custom_field_1_label_row">
                <div class="border-1 border p-3 my-3 rounded-4">
                    <label for="billing_information_custom_field_1_label" class="form-label">' . lang('Custom Field #1 Label') . '</label>
                    <input value="' . h($billing_information_properties['custom_field_1_label'] ?? '') . '" type="text" name="billing_information_custom_field_1_label" id="billing_information_custom_field_1_label" maxlength="255" class="form-control" />
                    <div class="form-field ms-1 mt-3">
                        <div class="switch"><input class="" type="checkbox" name="billing_information_custom_field_1_required" id="billing_information_custom_field_1_required" value="1"' . $billing_information_custom_field_1_required_checked . ' /></div>
                        <label class="" for="billing_information_custom_field_1_required">' . lang('Required') . '</label>
                    </div>
                </div>
            </div>
            <div class="col-12 sm:col-6 my-3' . $billing_information_custom_field_2_label_row_style . '" id="billing_information_custom_field_2_label_row">
                <div class="border-1 border p-3 my-3 rounded-4">
                    <label for="billing_information_custom_field_2_label" class="form-label">' . lang('Custom Field #2 Label') . '</label>
                    <input value="' . h($billing_information_properties['custom_field_2_label'] ?? '') . '" type="text" name="billing_information_custom_field_2_label" id="billing_information_custom_field_2_label" maxlength="255" class="form-control" />
                    <div class="form-field ms-1 mt-3">
                        <div class="switch"><input class="" type="checkbox" name="billing_information_custom_field_2_required" id="billing_information_custom_field_2_required" value="1"' . $billing_information_custom_field_2_required_checked . ' /></div>
                        <label class="" for="billing_information_custom_field_2_required">' . lang('Required') . '</label>
                    </div>
                </div>
            </div>
            <div class="col-12 my-3' . $billing_information_po_number_row_style . '" id="billing_information_po_number_row">
                <div class="form-field">
                    <div class="switch"><input class="" type="checkbox" name="billing_information_po_number" id="billing_information_po_number" value="1"' . $billing_information_po_number_checked . ' /></div>
                    <label class="" for="billing_information_po_number">' . lang('Enable PO Number') . '</label>
                </div>
            </div>
            <div class="col-12 my-3' . $billing_information_form_row_style . '" id="billing_information_form_row">
                <div class="form-field">
                    <div class="switch"><input value="1"' . $billing_information_form_checked . ' id="billing_information_form" name="billing_information_form" class="collapse-switcher" type="checkbox" onclick="show_or_hide_billing_information_custom_billing_form()" data-bs-target="#show_or_hide_billing_information_custom_billing_form_row"/></div>
                    <label class="" for="billing_information_form">' . lang('Enable Custom Billing Form') . '</label>
                </div>
                <script type="text/javascript">var original_billing_information_form = "' . ($billing_information_properties['form'] ?? '') . '";</script>
                <div class="collapse popover  fade bs-popover-bottom p-0 mb-3 w-100" id="show_or_hide_billing_information_custom_billing_form_row">
                    <div class="popover-arrow" style="position: absolute; left: 0px; transform: translate(59px, 0px);"></div>
                    <div class="popover-body">
                        <div class="row">
                            <div class="col-12 my-1 d-none" id="billing_information_form_notice">
                                <div class="alert theme-primary">
                                   <p class="mb-0">' . lang('When ready, click \'Save & Continue\' at the bottom of this screen to create the Custom Billing Form.') . '</p>
                                </div>
                            </div>
                            <div class="col-12 md:col-6 lg:col-8 my-1' . $billing_information_form_name_row_style . '" id="billing_information_form_name_row">
                                <label for="billing_information_form_name" class="form-label">' . lang('Form Title for Display') . '</label>
                                <input value="' . h(($billing_information_properties['form_name'] ?? '')) . '" type="text" name="billing_information_form_name" id="billing_information_form_name" maxlength="100" class="form-control" />
                            </div>
                            <div class="col-12 md:col-6 lg:col-4 my-1' . $billing_information_form_label_column_width_row_style . '" id="billing_information_form_label_column_width_row">
                                <label for="billing_information_form_label_column_width" class="form-label">' . lang('Label Column Width') . '</label>
                                <label class="form-control form-adorn form-adorn-end">
                                    <span class="form-adorn-text" aria-hidden="true">%</span>
                                    <input value="' . h(($billing_information_properties['form_label_column_width'] ?? '')) . '" type="text" name="billing_information_form_label_column_width" id="billing_information_form_label_column_width" maxlength="3" class="form-ghost" maxlength="3" inputmode="numeric" data-inputmask-alias="decimal" data-inputmask-placeholder="0"  style="text-align: right;" />
                                </label>
                                <div class="form-text text-end">'. lang('leave blank for auto') . '</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-12 md:col-6 lg:col-4 my-3' . $billing_information_submit_button_label_row_style . '" id="billing_information_submit_button_label_row">
                <label class="form-label" for="billing_information_submit_button_label">' . lang('Submit Button Label') . '</label>
                <input value="' . h($billing_information_properties['submit_button_label'] ?? '') . '" type="text" class="form-control" id="billing_information_submit_button_label" name="billing_information_submit_button_label" maxlength="50"/>
            </div>
            <div class="col-12 lg:col-6 my-3' . $billing_information_next_page_id_row_style . '" id="billing_information_next_page_id_row">
                <label class="form-label" for="billing_information_next_page_id">' . lang('Next Page') . ' (' . lang('without shipping') . ')</label>
                ' . pg_page_form_page_field('billing_information_next_page_id', ($billing_information_properties['next_page_id'] ?? ''), array('order preview', 'express order'), lang(array('string'=>'Select {var:1}','vars'=>array(lang('Order Preview or Express Order Page')) ))) . '
            </div> 
            <div class="col-12 my-3' . $order_preview_product_description_type_row_style . '" id="order_preview_product_description_type_row">
                <fieldset>
                    <legend class="form-label fs-md">' . lang('Product Description Type') . '</legend>
                    <div class="form-field">
                        <input value="full_description" class="radio" type="radio" id="order_preview_product_description_type_full_description" name="order_preview_product_description_type"' . $order_preview_product_description_type_full_description_checked . '>
                        <label class="" for="order_preview_product_description_type_full_description">'. lang('Full Description') . '</label>
                    </div>
                    <div class="form-field">
                        <input value="short_description" class="radio" type="radio" id="order_preview_product_description_type_short_description" name="order_preview_product_description_type"' . $order_preview_product_description_type_short_description_checked . '>
                        <label class="" for="order_preview_product_description_type_short_description">'. lang('Short Description') . '</label>
                    </div>
                </fieldset>
            </div>
            <div class="col-12 my-3' . $order_preview_auto_registration_row_style . '" id="order_preview_auto_registration_row">
                <div class="form-field">
                    <div class="switch"><input class="" type="checkbox" name="order_preview_auto_registration" id="order_preview_auto_registration" value="1"' . $order_preview_auto_registration_checked . ' /></div>
                    <label class="" for="order_preview_auto_registration">' . lang('Enable Auto-Registration') . '</label>
                </div>
            </div>
            ' . $output_order_preview_offline_payment_checkbox_rows . '
            <div class="col-12 lg:col-6 my-3' . $order_preview_card_verification_number_page_id_row_style . '" id="order_preview_card_verification_number_page_id_row">
                <label for="order_preview_card_verification_number_page_id" class="form-label">' . lang('Card Verification Number Page') . '</label>
                ' . pg_page_form_page_field('order_preview_card_verification_number_page_id', ($order_preview_properties['card_verification_number_page_id'] ?? ''), '', lang(array('string'=>'Select {var:1}','vars'=>array(lang('Page')) ))) . '
            </div>
            ' . $output_order_preview_offline_payment_rows . '
            <div class="col-12 lg:col-6 my-3' . $order_preview_terms_page_id_row_style . '" id="order_preview_terms_page_id_row">
                <label for="order_preview_terms_page_id" class="form-label">' . lang('Terms Page') . '</label>
                ' . pg_page_form_page_field('order_preview_terms_page_id', ($order_preview_properties['terms_page_id'] ?? ''), '', lang(array('string'=>'Select {var:1}','vars'=>array(lang('Page')) ))) . '
            </div>
            <div class="col-12 sm:col-6 lg:col-4 my-3' . $order_preview_submit_button_label_row_style . '" id="order_preview_submit_button_label_row">
                <label class="form-label" for="order_preview_submit_button_label">'. lang('Purchase Now Button Label') . '</label>
                <input value="' . h($order_preview_properties['submit_button_label'] ?? '') . '" type="text" id="order_preview_submit_button_label" name="order_preview_submit_button_label" class="form-control" maxlength="50" >
            </div>';

        // If hooks are enabled and the user is a designer or administrator then output hook rows for PHP code.
        if ((defined('PHP_REGIONS') and PHP_REGIONS === true) && (USER_ROLE < 2)) {
            $output_ecommerce_page_type_properties .=
                '<div class="col-12">
                    <div class="row">
                        <div class="col-12 lg:col-6 my-3' . $order_preview_pre_save_hook_code_row_style . '" id="order_preview_pre_save_hook_code_row">
                            <label class="form-label" for="order_preview_pre_save_hook_code">' . lang('Pre-Save Hook Code') . '</label>
                            <textarea id="order_preview_pre_save_hook_code" name="order_preview_pre_save_hook_code" class="form-control">' . h(($order_preview_properties['pre_save_hook_code'] ?? '')) . '</textarea>
                        </div>
                        <div class="col-12 lg:col-6 my-3' . $order_preview_post_save_hook_code_row_style . '" id="order_preview_post_save_hook_code_row">
                            <label class="form-label" for="order_preview_post_save_hook_code">' . lang('Post-Save Hook Code') . '</label>
                            <textarea id="order_preview_post_save_hook_code" name="order_preview_post_save_hook_code" class="form-control">' . h(($order_preview_properties['post_save_hook_code'] ?? '')) . '</textarea>
                        </div> 
                    </div>
                </div>';
        }

        $output_ecommerce_page_type_properties .=
            '<div class="col-12 lg:col-6 my-3' . $order_preview_next_page_id_row_style . '" id="order_preview_next_page_id_row">
                <label class="form-label" for="order_preview_next_page_id">' . lang('Next Page') . '</label>
                ' . pg_page_form_page_field('order_preview_next_page_id', ($order_preview_properties['next_page_id'] ?? ''), 'order receipt', lang(array('string'=>'Select {var:1}','vars'=>array(lang('Order Receipt Page')) ))) . '
            </div>
            <div class="col-12 my-3' . $order_preview_order_receipt_email_row_style . '" id="order_preview_order_receipt_email_row">
                <div class="form-field">
                    <div class="switch"><input value="1"' . $order_preview_order_receipt_email_checked . ' id="order_preview_order_receipt_email" name="order_preview_order_receipt_email" class="collapse-switcher" type="checkbox" role="switch" data-bs-target="#show_or_hide_order_preview_order_receipt_email" /></div>
                    <label class="" for="order_preview_order_receipt_email">' . lang('E-mail Order Receipt') . '</label>
                </div>
                <div class="collapse popover  fade bs-popover-bottom p-0 mb-3 w-100" id="show_or_hide_order_preview_order_receipt_email">
                    <div class="popover-arrow" style="position: absolute; left: 0px; transform: translate(59px, 0px);"></div>
                    <div class="popover-body">
                        <div class="row">
                            <div class="col-12 sm:col-6 md:col-8 my-1">
                                <label class="form-label" for="order_preview_order_receipt_email_subject">' . lang('Subject') . '</label>
                                <input value="' . h(($order_preview_properties['order_receipt_email_subject'] ?? '')) . '" type="text" id="order_preview_order_receipt_email_subject" name="order_preview_order_receipt_email_subject" class="form-control" maxlength="255">
                            </div> 
                            <div class="col-12 my-1">
                                <fieldset>
                                    <legend class="form-label fs-md">' . lang('Format') . '</legend>
                                    <div class="form-field  d-inline-grid me-5">
                                        <input class="radio collapse-switcher" type="radio" id="order_preview_order_receipt_email_format_plain_text" name="order_preview_order_receipt_email_format"' . $order_preview_order_receipt_email_format_plain_text_checked . ' value="plain_text" data-bs-target="#order_preview_order_receipt_email_format_plain_text_row" />
                                        <label for="order_preview_order_receipt_email_format_plain_text">' . lang('Plain Text') . '</label> 
                                    </div>
                                    <div class="form-field  d-inline-grid me-5">
                                        <input class="radio collapse-switcher" type="radio" id="order_preview_order_receipt_email_format_html" name="order_preview_order_receipt_email_format"' . $order_preview_order_receipt_email_format_html_checked . ' value="html"  data-bs-target="#order_preview_order_receipt_email_format_html_row"/>
                                        <label for="order_preview_order_receipt_email_format_html">' . lang('HTML') . '</label>
                                    </div>
                                </fieldset>
                                <div class="collapse popover fade bs-popover-bottom p-0 mb-3 w-100" id="order_preview_order_receipt_email_format_plain_text_row">
                                    <div class="popover-arrow" style="position: absolute; left: 0px; transform: translate(18px, 0px);"></div>
                                    <div class="popover-body">
                                        <div class="row">
                                            <div class="col-12 my-1">
                                              <label for="order_preview_order_receipt_email_header" class="form-label">' . lang('Header') . '</label>
                                              <textarea class="form-control" id="order_preview_order_receipt_email_header" name="order_preview_order_receipt_email_header" rows="3">' . h(($order_preview_properties['order_receipt_email_header'] ?? '')) . '</textarea>
                                            </div>
                                            <div class="col-12 my-1">
                                              <label for="order_preview_order_receipt_email_footer" class="form-label">' . lang('Footer') . '</label>
                                              <textarea class="form-control" id="order_preview_order_receipt_email_footer" name="order_preview_order_receipt_email_footer" rows="3">' . h(($order_preview_properties['order_receipt_email_footer'] ?? '')) . '</textarea>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="collapse popover fade bs-popover-bottom p-0 mb-3" id="order_preview_order_receipt_email_format_html_row">
                                    <div class="popover-arrow" style="position: absolute; left: 0px; transform: translate(111px, 0px);"></div>
                                    <div class="popover-body">
                                        <div class="row">
                                            <div class="col-12 my-1">
                                                <label class="form-label" for="order_preview_order_receipt_email_page_id">' . lang('Page') . '</label>
                                                ' . pg_page_form_page_field('order_preview_order_receipt_email_page_id', ($order_preview_properties['order_receipt_email_page_id'] ?? ''), 'order receipt', lang(array('string'=>'Select {var:1}','vars'=>array(lang('Order Receipt Page')) ))) . '
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-12 my-3' . $order_receipt_product_description_type_row_style . '" id="order_receipt_product_description_type_row">
                <fieldset>
                    <legend class="form-label fs-md">' . lang('Product Description Type') . '</legend>
                    <div class="form-field">
                        <input value="full_description" class="radio" type="radio" id="order_receipt_product_description_type_full_description" name="order_receipt_product_description_type"' . $order_receipt_product_description_type_full_description_checked . '>
                        <label class="" for="order_receipt_product_description_type_full_description">'. lang('Full Description') . '</label>
                    </div>
                    <div class="form-field">
                        <input value="short_description" class="radio" type="radio" id="order_receipt_product_description_type_short_description" name="order_receipt_product_description_type"' . $order_receipt_product_description_type_short_description_checked . '>
                        <label class="" for="order_receipt_product_description_type_short_description">'. lang('Short Description') . '</label>
                    </div>
                </fieldset>
            </div>';
    }
    
    if (FORMS == true) {
        $output_wysiwyg_editor_code = get_wysiwyg_editor_code(array('custom_form_confirmation_message', 'custom_form_return_message'), $activate_editors);

        // the form list views this editor may link to a form view directory
        $form_list_views = pg_page_form_offered_form_list_views($user);
        
        // get selected form list views for this page
        $query =
            "SELECT
                form_list_view_page_id,
                form_list_view_name,
                subject_form_field_id
            FROM form_view_directories_form_list_views_xref
            WHERE form_view_directory_page_id = ?";
        $result = db_q($query, array((string) $page_id)) or output_error('Query failed.');
        
        // create selected form list views array
        $selected_form_list_views = array();
        
        // loop through the selected form list views in order to add them to array
        while ($row = mysqli_fetch_assoc($result)) {
            $selected_form_list_views[$row['form_list_view_page_id']] = $row;
        }

        $selected_form_list_views = pg_page_form_redraw_directory_links($selected_form_list_views, $form_list_views, $posted);
        
        $output_form_view_directory_form_list_view_rows = '';
        
        // loop through all of the form list views in order to prepare rows for each one
        foreach ($form_list_views as $form_list_view) {
            // assume that form list view should not be checked until we find out otherwise
            $form_list_view_checked = '';
            
            // assume that we will not show name and subject fields until we find out otherwise
            $name_container_style = ' d-none';
            $subject_form_field_id_container_style = ' d-none';
            
            // assume that the form list view name is blank until we find out otherwise
            $output_form_list_view_name = '';
            
            // if this form list view is selected, then prepare checkbox to be checked and prepare to show name and subject fields
            if (isset($selected_form_list_views[$form_list_view['page_id']]) == TRUE) {
                $form_list_view_checked = ' checked="checked"';
                $name_container_style = '';
                $subject_form_field_id_container_style = '';
                $output_form_list_view_name = h($selected_form_list_views[$form_list_view['page_id']]['form_list_view_name']);
            }
            
            $output_form_view_directory_subject_field_options = '';
            
            // loop through the fields for this form list view's custom form, in order to prepare to output subject field options
            foreach ($form_list_view['form_fields'] as $form_field) {
                // assume that this field should not be selected, until we find out otherwise
                $selected = '';
                
                // if this form list view is selected and this field is selected, then prepare to select it
                if ((isset($selected_form_list_views[$form_list_view['page_id']]) == TRUE) && ($form_field['id'] == $selected_form_list_views[$form_list_view['page_id']]['subject_form_field_id'])) {
                    $selected = ' selected="selected"';
                }
                
                $output_form_view_directory_subject_field_options .= '<option value="' . $form_field['id'] . '"' . $selected . '>' . h($form_field['name']) . '</option>';
            }
            
            $output_form_view_directory_form_list_view_rows .=
                '<div class="form-field">
                    <input type="checkbox" id="form_view_directory_form_list_view_' . $form_list_view['page_id'] . '" name="form_view_directory_form_list_view_' . $form_list_view['page_id'] . '" value="1"' . $form_list_view_checked . ' class="check collapse-switcher" data-bs-target="#form_view_directory_form_list_view_' . $form_list_view['page_id'] . '_row"/>
                    <label class="" for="form_view_directory_form_list_view_' . $form_list_view['page_id'] . '">' . h($form_list_view['page_name']) . '</label>
                </div>
                <div class="collapse popover fade bs-popover-bottom p-0 mb-3" id="form_view_directory_form_list_view_' . $form_list_view['page_id'] . '_row">
                    <div class="popover-arrow" style="position: absolute; left: 0px; transform: translate(59px, 0px);"></div>
                    <div class="popover-body">
                        <div class="row">
                            <div class="col-12 lg:col-6 my-1" id="form_view_directory_form_list_view_' . $form_list_view['page_id'] . '_name_container" >
                                <label for="form_view_directory_form_list_view_' . $form_list_view['page_id'] . '_name" class="form-label">' . lang('Name') . '</label>
                                <input value="' . $output_form_list_view_name . '" name="form_view_directory_form_list_view_' . $form_list_view['page_id'] . '_name" id="form_view_directory_form_list_view_' . $form_list_view['page_id'] . '_name" type="text" class="form-control" maxlength="100" />
                            </div>
                            <div class="col-12 lg:col-6 my-1" id="form_view_directory_form_list_view_' . $form_list_view['page_id'] . '_subject_form_field_id_container">
                                <label for="form_view_directory_form_list_view_' . $form_list_view['page_id'] . '_subject_form_field_id" class="form-label">' . lang('Subject Field') . '</label>
                                <select class="form-control" name="form_view_directory_form_list_view_' . $form_list_view['page_id'] . '_subject_form_field_id" id="form_view_directory_form_list_view_' . $form_list_view['page_id'] . '_subject_form_field_id"><option value=""></option>' . $output_form_view_directory_subject_field_options . '</select>
                            </div>
                        </div>
                    </div>
                </div>';
        }
        
        $output_forms_page_type_properties =
            '<div class="col-12 md:col-6 lg:col-4 my-3' . $custom_form_form_name_row_style . '" id="custom_form_form_name_row">
                <label for="custom_form_form_name" class="form-label">' . lang('Form Name') . '</label>
                <input value="' . h(($custom_form_properties['form_name'] ?? '')) . '" type="text" name="custom_form_form_name" id="custom_form_form_name" maxlength="100" class="form-control" />
            </div>
            <div class="col-12 my-3' . $custom_form_enabled_row_style . '" id="custom_form_enabled_row">
                <div class="form-field">
                    <div class="switch"><input type="checkbox" class="" id="custom_form_enabled" name="custom_form_enabled" value="1"' . $custom_form_enabled_checked . ' aria-describedby="custom_form_enabled_help" /></div>
                    <label for="custom_form_enabled">' . lang('Enable Form') . '</label> 
                </div>
                <div class="form-text" id="custom_form_enabled_help">' . h(lang('While the form is off, senders cannot change or delete the answers they sent.')) . '</div>
                ' . pg_page_form_awaits_reply_row($custom_form_properties, ($page_type == 'custom form') ? $page_id : 0, $posted) . '
            </div>
            <div class="col-12 my-3' . $custom_form_quiz_row_style . '" id="custom_form_quiz_row">
                <div class="form-field">
                    <div class="switch"><input value="1"' . $custom_form_quiz_checked . ' id="custom_form_quiz" name="custom_form_quiz" class="collapse-switcher" type="checkbox" role="switch" data-bs-target="#custom_form_quiz_collapse" /></div>
                    <label class="" for="custom_form_quiz">' . lang('Enable Quiz') . '</label>
                </div>
                <div class="collapse popover  fade bs-popover-bottom p-0 mb-3" id="custom_form_quiz_collapse">
                    <div class="popover-arrow" style="position: absolute; left: 0px; transform: translate(59px, 0px);"></div>
                    <div class="popover-body">
                        <div class="row">
                            <div class="col-12 md:col-12 my-1">
                                <label for="custom_form_quiz_pass_percentage" class="form-label">' . lang('Quiz Pass Percentage') . '</label>
                                <label class="form-control form-adorn form-adorn-end">
                                    <span class="form-adorn-text" aria-hidden="true">%</span>
                                    <input value="' . h($custom_form_properties['quiz_pass_percentage'] ?? '') . '" type="text" name="custom_form_quiz_pass_percentage" id="custom_form_quiz_pass_percentage" maxlength="3" class="form-ghost" maxlength="3" inputmode="numeric" data-inputmask-alias="decimal" data-inputmask-placeholder="0"  style="text-align: right;"' . (($custom_form_quiz_no_answer !== '') ? ' aria-describedby="custom_form_quiz_no_answer"' : '') . ' />
                                </label>
                                ' . $custom_form_quiz_no_answer . '
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-12 my-3' . $custom_form_save_row_style . '" id="custom_form_save_row">
                <div class="form-field">
                    <div class="switch"><input type="checkbox" class="" id="custom_form_save" name="custom_form_save" value="1"' . $custom_form_save_checked . ' /></div>
                    <label for="custom_form_save">' . lang('Enable Save-for-Later') . '</label> 
                </div>
            </div>
            <div class="col-12 my-3' . $custom_form_auto_registration_row_style . '" id="custom_form_auto_registration_row">
                <div class="form-field">
                    <div class="switch"><input type="checkbox" class="" id="custom_form_auto_registration" name="custom_form_auto_registration" value="1"' . $custom_form_auto_registration_checked . ' /></div>
                    <label for="custom_form_auto_registration">' . lang('Enable Auto-Registration') . '</label> 
                </div>
                <div class="form-text">' . lang('On a device several people use, open the form in kiosk mode: the account is opened and the browser stays signed out.') . '</div>
            </div>
            <div class="col-12 md:col-6 lg:col-4 my-3' . $custom_form_label_column_width_row_style . '" id="custom_form_label_column_width_row">
                <label for="custom_form_label_column_width" class="form-label">' . lang('Label Column Width') . '</label>
                <label class="form-control form-adorn form-adorn-end">
                    <span class="form-adorn-text" aria-hidden="true">%</span>
                    <input value="' . h(($custom_form_properties['label_column_width'] ?? '')) . '" type="text" name="custom_form_label_column_width" id="custom_form_label_column_width" maxlength="3" class="form-ghost" maxlength="3" inputmode="numeric" data-inputmask-alias="decimal" data-inputmask-placeholder="0"  style="text-align: right;" />
                </label>
                <div class="form-text text-end">' . lang('leave blank for auto') . '</div>
            </div>
            <div class="col-12 md:col-6 lg:col-4 my-3' . $custom_form_submit_button_label_row_style . '" id="custom_form_submit_button_label_row">
                <label for="custom_form_submit_button_label" class="form-label">' . lang('Submit Button Label') . '</label>
                <input value="' . h($custom_form_properties['submit_button_label'] ?? '') . '" type="text" name="custom_form_submit_button_label" id="custom_form_submit_button_label" maxlength="50" class="form-control" />
            </div>
            <div class="col-12 lg:col-6 my-3' . $custom_form_watcher_page_id_row_style . '" id="custom_form_watcher_page_id_row">
                <label for="custom_form_watcher_page_id" class="form-label">' . lang('Enable Watcher Option') . '</label>
                ' . pg_page_form_page_field('custom_form_watcher_page_id', ($custom_form_properties['watcher_page_id'] ?? ''), 'form item view', lang(array('string'=>'Select {var:1}','vars'=>array(lang('Form Item View Page')) ))) . '
            </div>';

        // If hooks are enabled and the user is a designer or administrator then output hook row for PHP code.
        if ((defined('PHP_REGIONS') and PHP_REGIONS === true) && (USER_ROLE < 2)) {
            $output_forms_page_type_properties .=
                '<div class="col-12 my-3' . $custom_form_hook_code_row_style . '" id="custom_form_hook_code_row">
                    <label class="form-label" for="custom_form_hook_code">' . lang('Hook Code') . '</label>
                    <textarea id="custom_form_hook_code" name="custom_form_hook_code" class="form-control">' . h(($custom_form_properties['hook_code'] ?? '')) . '</textarea>
                </div>';
        }

        // Get MySQL version so we know if viewer filter feature is supported.
        $query = "SELECT VERSION()";
        $result = mysqli_query(db::$con, $query) or output_error('Query failed.');
        $row = mysqli_fetch_row($result);
        $mysql_version = $row[0];

        $mysql_version_parts = explode('.', $mysql_version);
        $mysql_major_version = $mysql_version_parts[0];
        $mysql_minor_version = $mysql_version_parts[1];

        // Assume that MySQL version is old until we find out otherwise.
        $mysql_version_new = false;

        // If the MySQL version is at least 4.1 then remember that MySQL version is new.
        if (
            (
                ($mysql_major_version == 4)
                && ($mysql_minor_version >= 1)
            )
            || ($mysql_major_version >= 5)
        ) {
            $mysql_version_new = true;
        }

        $output_viewer_filter_warning = '';

        // If mysql version is old then output warning about viewer filter feature not being supported.
        if ($mysql_version_new == false) {
            $output_viewer_filter_warning = '<div class="form-text alert theme-danger">' . lang('Sorry, not supported with your MySQL version.') . '</div>';
        }

        // The variables the two e-mails' subjects and bodies can use, folded
        // under the E-mail Administrator row (shown with it for a custom form).
        // A click types the variable into the subject or body focused last.
        // The form's own fields are read only when the page is a custom form;
        // a new page (no id) gets the system fields.
        $custom_form_mail_variables = '
                <div class="mt-5">' . pg_form_item_view_form_variables(pg_cf_variables_help(($page_type == 'custom form') ? $page_id : 0), array(
                    'id' => 'pg_page_form_mail_variables',
                    'hints' => false,
                    'open' => false,
                    'hint' => lang('Click a variable to insert it at the cursor in the e-mail subject or body you last worked in.'),
                )) . '</div>'
            . pg_form_item_view_form_insert_script('pg_page_form_mail_variables', array('custom_form_submitter_email_body', 'custom_form_submitter_email_subject', 'custom_form_administrator_email_body', 'custom_form_administrator_email_subject'), array('transient' => true));

        // Said only while the body is an automatic list that names such a field.
        $custom_form_sender_list_note = '';
        if (($page_type == 'custom form') && pg_cf_sender_list_shortened($page_id, $custom_form_properties['submitter_email_body'] ?? '')) {
            $custom_form_sender_list_note = '<div class="form-text" id="custom_form_submitter_email_body_help">'
                . h(lang(array('string' => 'This body is an automatic list of the form\'s fields. Fields marked "{var:1}" are left out of the e-mail.', 'vars' => array(lang('Hide This Field from Submitter')))))
                . '</div>';
        }

        // The three contact group lists below are drawn from one read.
        $contact_group_choices = pg_contact_group_choices($user);

        $output_forms_page_type_properties .=
            '<div class="col-12 md:col-6 lg:col-4 my-3' . $custom_form_contact_group_id_row_style . '" id="custom_form_contact_group_id_row">
                <label class="form-label" for="custom_form_contact_group_id">' . lang('Add to Contact Group') . '</label>
                <select class="form-control" id="custom_form_contact_group_id" name="custom_form_contact_group_id"><option value="">-' . lang(array('string'=>'Select {var:1}','vars'=>array(lang('Contact Group')) )) . '-</option>' . select_contact_group(($custom_form_properties['contact_group_id'] ?? ''), $user, $contact_group_choices) . '</select>
                ' . $custom_form_double_opt_in_switch . '
            </div>
            <div class="col-12 my-3' . $custom_form_submitter_email_row_style . '" id="custom_form_submitter_email_row">
                <div class="form-field">
                    <div class="switch"><input value="1"' . $custom_form_submitter_email_checked . ' id="custom_form_submitter_email" name="custom_form_submitter_email" class="collapse-switcher" type="checkbox" role="switch" data-bs-target="#show_or_hide_custom_form_submitter_email" /></div>
                    <label class="" for="custom_form_submitter_email" id="custom_form_submitter_email_label">' . lang('E-mail Submitter') . '</label>
                </div>
                <div class="collapse popover fade bs-popover-bottom p-0 mb-3 w-100" id="show_or_hide_custom_form_submitter_email" role="group" aria-labelledby="custom_form_submitter_email_label">
                    <div class="popover-arrow" style="position: absolute; left: 0px; transform: translate(59px, 0px);"></div>
                    <div class="popover-body">
                        <div class="row">
                            <div class="col-12 sm:col-6 xl:col-4 my-1">
                                <label class="form-label" for="custom_form_submitter_email_from_email_address">' . lang('From E-mail Address') . '</label>
                                <input value="' . h($custom_form_properties['submitter_email_from_email_address'] ?? '') . '" type="text" class="form-control text-end" id="custom_form_submitter_email_from_email_address" name="custom_form_submitter_email_from_email_address" maxlength="100" inputmode="email" data-inputmask-alias="email"/>
                            </div>
                            <div class="col-12 sm:col-6 xl:col-8 my-1">
                                <label class="form-label" for="custom_form_submitter_email_subject">' . lang('Subject') . '</label>
                                <input value="' . h(($custom_form_properties['submitter_email_subject'] ?? '')) . '" type="text" id="custom_form_submitter_email_subject" name="custom_form_submitter_email_subject" class="form-control" maxlength="255">
                            </div>
                            <div class="col-12 my-1">
                                <fieldset>
                                    <legend class="form-label fs-md">' . lang('Format') . '</legend>
                                    <div class="form-field  d-inline-grid me-5">
                                        <input class="radio collapse-switcher" type="radio" id="custom_form_submitter_email_format_plain_text" name="custom_form_submitter_email_format"' . $custom_form_submitter_email_format_plain_text_checked . ' value="plain_text" data-bs-target="#custom_form_submitter_email_format_plain_text_row" />
                                        <label for="custom_form_submitter_email_format_plain_text">' . lang('Plain Text') . '</label> 
                                    </div>
                                    <div class="form-field  d-inline-grid me-5">
                                        <input class="radio collapse-switcher" type="radio" id="custom_form_submitter_email_format_html" name="custom_form_submitter_email_format"' . $custom_form_submitter_email_format_html_checked . ' value="html"  data-bs-target="#custom_form_submitter_email_format_html_row"/>
                                        <label for="custom_form_submitter_email_format_html">' . lang('HTML') . '</label>
                                    </div>
                                </fieldset>
                                <div class="collapse popover fade bs-popover-bottom p-0 mb-3 w-100" id="custom_form_submitter_email_format_plain_text_row">
                                    <div class="popover-arrow" style="position: absolute; left: 0px; transform: translate(18px, 0px);"></div>
                                    <div class="popover-body">
                                        <div class="row">
                                            <div class="col-12 my-1">
                                              <label for="custom_form_submitter_email_body" class="form-label">' . lang('Body') . '</label>
                                              <textarea class="form-control" id="custom_form_submitter_email_body" name="custom_form_submitter_email_body" rows="3"' . ($custom_form_sender_list_note !== '' ? ' aria-describedby="custom_form_submitter_email_body_help"' : '') . '>' . h(($custom_form_properties['submitter_email_body'] ?? '')) . '</textarea>
                                              ' . $custom_form_sender_list_note . '
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="collapse popover fade bs-popover-bottom p-0 mb-3" id="custom_form_submitter_email_format_html_row">
                                    <div class="popover-arrow" style="position: absolute; left: 0px; transform: translate(111px, 0px);"></div>
                                    <div class="popover-body">
                                        <div class="row">
                                            <div class="col-12 my-1">
                                                <label class="form-label" for="custom_form_submitter_email_page_id">' . lang('Page') . '</label>
                                                ' . pg_page_form_page_field('custom_form_submitter_email_page_id', ($custom_form_properties['submitter_email_page_id'] ?? ''), '', lang(array('string'=>'Select {var:1}','vars'=>array(lang('Page')) ))) . '
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            ' . (($page_type === 'custom form') ? pg_whatsapp_form_section_html($page_id, $posted) . pg_support_form_section_html($page_id) : '') . '
            <div class="col-12 my-3' . $custom_form_administrator_email_row_style . '" id="custom_form_administrator_email_row">
                <div class="form-field">
                    <div class="switch"><input value="1"' . $custom_form_administrator_email_checked . ' id="custom_form_administrator_email" name="custom_form_administrator_email" class="collapse-switcher" type="checkbox" role="switch" data-bs-target="#show_or_hide_custom_form_administrator_email" /></div>
                    <label class="" for="custom_form_administrator_email" id="custom_form_administrator_email_label">' . lang('E-mail Administrator') . '</label>
                </div>
                <div class="collapse popover fade bs-popover-bottom p-0 mb-3 w-100" id="show_or_hide_custom_form_administrator_email" role="group" aria-labelledby="custom_form_administrator_email_label">
                    <div class="popover-arrow" style="position: absolute; left: 0px; transform: translate(59px, 0px);"></div>
                    <div class="popover-body">
                        <div class="row">
                            <div class="col-12 sm:col-6 xl:col-4 my-1">
                                <label class="form-label" for="custom_form_administrator_email_to_email_address">' . lang('To E-mail Address') . '</label>
                                <input value="' . h($custom_form_properties['administrator_email_to_email_address'] ?? '') . '" type="text" class="form-control text-end" id="custom_form_administrator_email_to_email_address" name="custom_form_administrator_email_to_email_address" maxlength="100" inputmode="email" data-inputmask-alias="email"/>
                            </div>
                            <div class="col-12 sm:col-6 xl:col-4 my-1">
                                <label class="form-label" for="custom_form_administrator_email_bcc_email_address">' . lang('BCC E-mail Address') . '</label>
                                <input value="' . h($custom_form_properties['administrator_email_bcc_email_address'] ?? '') . '" type="text" class="form-control text-end" id="custom_form_administrator_email_bcc_email_address" name="custom_form_administrator_email_bcc_email_address" maxlength="100" inputmode="email" data-inputmask-alias="email"/>
                            </div>
                            <div class="col-12 sm:col-12 xl:col-4 my-1">
                                <label class="form-label" for="custom_form_administrator_email_subject">' . lang('Subject') . '</label>
                                <input value="' . h(($custom_form_properties['administrator_email_subject'] ?? '')) . '" type="text" id="custom_form_administrator_email_subject" name="custom_form_administrator_email_subject" class="form-control" maxlength="255">
                            </div>
                            <div class="col-12 my-1">
                                <fieldset>
                                    <legend class="form-label fs-md">' . lang('Format') . '</legend>
                                    <div class="form-field  d-inline-grid me-5">
                                        <input class="radio collapse-switcher" type="radio" id="custom_form_administrator_email_format_plain_text" name="custom_form_administrator_email_format"' . $custom_form_administrator_email_format_plain_text_checked . ' value="plain_text" data-bs-target="#custom_form_administrator_email_format_plain_text_row" />
                                        <label for="custom_form_administrator_email_format_plain_text">' . lang('Plain Text') . '</label> 
                                    </div>
                                    <div class="form-field  d-inline-grid me-5">
                                        <input class="radio collapse-switcher" type="radio" id="custom_form_administrator_email_format_html" name="custom_form_administrator_email_format"' . $custom_form_administrator_email_format_html_checked . ' value="html"  data-bs-target="#custom_form_administrator_email_format_html_row"/>
                                        <label for="custom_form_administrator_email_format_html">' . lang('HTML') . '</label>
                                    </div>
                                </fieldset>
                                <div class="collapse popover fade bs-popover-bottom p-0 mb-3 w-100" id="custom_form_administrator_email_format_plain_text_row">
                                    <div class="popover-arrow" style="position: absolute; left: 0px; transform: translate(18px, 0px);"></div>
                                    <div class="popover-body">
                                        <div class="row">
                                            <div class="col-12 my-1">
                                              <label for="custom_form_administrator_email_body" class="form-label">' . lang('Body') . '</label>
                                              <textarea class="form-control" id="custom_form_administrator_email_body" name="custom_form_administrator_email_body" rows="3">' . h(($custom_form_properties['administrator_email_body'] ?? '')) . '</textarea>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="collapse popover fade bs-popover-bottom p-0 mb-3" id="custom_form_administrator_email_format_html_row">
                                    <div class="popover-arrow" style="position: absolute; left: 0px; transform: translate(111px, 0px);"></div>
                                    <div class="popover-body">
                                        <div class="row">
                                            <div class="col-12 my-1">
                                                <label class="form-label" for="custom_form_administrator_email_page_id">' . lang('Page') . '</label>
                                                ' . pg_page_form_page_field('custom_form_administrator_email_page_id', ($custom_form_properties['administrator_email_page_id'] ?? ''), '', lang(array('string'=>'Select {var:1}','vars'=>array(lang('Page')) ))) . '
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                ' . $custom_form_mail_variables . '
            </div>
            <div class="col-12 my-3' . $custom_form_membership_row_style . '" id="custom_form_membership_row">
                <div class="form-field">
                    <div class="switch"><input value="1"' . $custom_form_membership_checked . ' id="custom_form_membership" name="custom_form_membership" class="collapse-switcher" type="checkbox" role="switch" data-bs-target="#show_or_hide_custom_form_membership" /></div>
                    <label class="" for="custom_form_membership">' . lang('Grant Membership Trial') . '</label>
                </div>
                <div class="collapse popover fade bs-popover-bottom p-0 mb-3 w-100" id="show_or_hide_custom_form_membership">
                    <div class="popover-arrow" style="position: absolute; left: 0px; transform: translate(59px, 0px);"></div>
                    <div class="popover-body">
                        <div class="row">
                            <div class="col-12 md:col-6 lg:col-4 my-1">
                                <label for="custom_form_membership_days" class="form-label">' . lang('Trial Length') . '</label>
                                <label class="form-control form-adorn form-adorn-end">
                                    <span class="form-adorn-text" aria-hidden="true">' . lang('day(s)') . '</span>
                                    <input value="' . h(($custom_form_properties['membership_days'] ?? '')) . '" type="text" name="custom_form_membership_days" id="custom_form_membership_days" class="form-ghost" size="7" maxlength="7" inputmode="numeric" data-inputmask-alias="decimal"  style="text-align: right;" />
                                </label>
                            </div>
                            <div class="col-12 lg:col-6 my-1">
                                <label class="form-label" for="custom_form_membership_start_page_id">' . lang('Set Member\'s Start Page to') . '</label>
                                ' . pg_page_form_page_field('custom_form_membership_start_page_id', ($custom_form_properties['membership_start_page_id'] ?? ''), '', lang(array('string'=>'Select {var:1}','vars'=>array(lang('Page')) ))) . '
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-12 my-3' . $custom_form_private_row_style . '" id="custom_form_private_row">
                <div class="form-field">
                    <div class="switch"><input value="1"' . $custom_form_private_checked . ' id="custom_form_private" name="custom_form_private" class="collapse-switcher" type="checkbox" role="switch" data-bs-target="#toggle_custom_form_private" /></div>
                    <label class="" for="custom_form_private">' . lang('Grant Private Access') . '</label>
                </div>
                <div class="collapse popover fade bs-popover-bottom p-0 mb-3 w-100" id="toggle_custom_form_private">
                    <div class="popover-arrow" style="position: absolute; left: 0px; transform: translate(59px, 0px);"></div>
                    <div class="popover-body">
                        <div class="row">
                            <div class="col-12 md:col-6 lg:col-4 my-1">
                                <label class="form-label" for="custom_form_private_folder_id">' . lang('Set "View" Access to Folder') . '</label>
                                <select class="form-control" id="custom_form_private_folder_id" name="custom_form_private_folder_id"><option value="">-' . lang(array('string'=>'Select {var:1}','vars'=>array(lang('Private Folder')) )) . '-</option>' . select_folder(($custom_form_properties['private_folder_id'] ?? ''), 0, 0, 0, array(), array(), 'private') . '</select>
                            </div>
                            <div class="col-12 md:col-6 lg:col-4 my-1">
                                <label for="custom_form_private_days" class="form-label">' . lang('Length') . '</label>
                                <label class="form-control form-adorn form-adorn-end">
                                    <span class="form-adorn-text" aria-hidden="true">' . lang('day(s)') . '</span>
                                    <input value="' . h(($custom_form_properties['private_days'] ?? '')) . '" type="text" name="custom_form_private_days" id="custom_form_private_days" class="form-ghost" size="7" maxlength="9" inputmode="numeric" data-inputmask-alias="decimal"  style="text-align: right;" />
                                </label>
                                <div class="text-end form-text">' . lang('leave blank for no expiration') . '</div>
                            </div>
                            <div class="col-12 lg:col-6 my-1">
                                <label class="form-label" for="custom_form_private_start_page_id">' . lang('Set User\'s Start Page to') . '</label>
                                ' . pg_page_form_page_field('custom_form_private_start_page_id', ($custom_form_properties['private_start_page_id'] ?? ''), '', lang(array('string'=>'Select {var:1}','vars'=>array(lang('Page')) ))) . '
                            </div>
                        </div>
                    </div>
                </div>
            </div>';

        // If commerce is enabled and the user has access to commerce, then output grant offer rows.
        if ((ECOMMERCE) && (USER_MANAGE_ECOMMERCE)) {
            $output_forms_page_type_properties .=
                '<div class="col-12 my-3' . $custom_form_offer_row_style . '" id="custom_form_offer_row">
                    <div class="form-field">
                        <div class="switch"><input value="1"' . $custom_form_offer_checked . ' id="custom_form_offer" name="custom_form_offer" class="collapse-switcher" type="checkbox" role="switch" data-bs-target="#toggle_custom_form_offer" /></div>
                        <label class="" for="custom_form_offer">' . lang('Grant Offer') . '</label>
                    </div>
                    <div class="collapse popover fade bs-popover-bottom p-0 mb-3 w-100" id="toggle_custom_form_offer">
                        <div class="popover-arrow" style="position: absolute; left: 0px; transform: translate(59px, 0px);"></div>
                        <div class="popover-body">
                            <div class="row">
                                <div class="col-12 md:col-6 lg:col-4 my-1">
                                    <label class="form-label" for="custom_form_offer_id">' . lang('Offer') . '</label>
                                    <select class="form-control" id="custom_form_offer_id" name="custom_form_offer_id"><option value="">-' . lang(array('string'=>'Select {var:1}','vars'=>array(lang('Offer')) )) . '-</option>' . select_offer(($custom_form_properties['offer_id'] ?? '')) . '</select>
                                </div>
                                <div class="col-12 md:col-6 lg:col-4 my-1">
                                    <label for="custom_form_offer_days" class="form-label">' . lang('Validity Length') . '</label>
                                    <label class="form-control form-adorn form-adorn-end">
                                        <span class="form-adorn-text" aria-hidden="true">' . lang('day(s)') . '</span>
                                        <input value="' . h(($custom_form_properties['offer_days'] ?? '')) . '" type="text" name="custom_form_offer_days" id="custom_form_offer_days" class="form-ghost" size="7" maxlength="9" inputmode="numeric" data-inputmask-alias="decimal"  style="text-align: right;" />
                                    </label>
                                    <div class="text-end form-text">' . lang('leave blank for no expiration') . '</div>
                                </div>
                                <div class="col-12 md:col-6 lg:col-4 my-1">
                                    <label class="form-label" for="custom_form_offer_eligibility">' . lang('Eligibility') . '</label>
                                    <select class="form-control" id="custom_form_offer_eligibility" name="custom_form_offer_eligibility"><option value="everyone"' . $custom_form_offer_eligibility_everyone . '>' . lang('Everyone') . '</option><option value="new_contacts"' . $custom_form_offer_eligibility_new_contacts . '>' . lang('New Contacts') . '</option><option value="existing_contacts"' . $custom_form_offer_eligibility_existing_contacts . '>' . lang('Existing Contacts') . '</option></select>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>';
        }

        $output_forms_page_type_properties .=
            '<div class="col-12 my-1' . $custom_form_confirmation_type_row_style . '" id="custom_form_confirmation_type_row">
                <fieldset>
                    <legend class="form-label fs-md" id="custom_form_confirmation_type_legend">' . lang('Confirmation Type') . '</legend>
                    <div class="form-field  d-inline-grid me-5">
                        <input class="radio collapse-switcher" type="radio" id="custom_form_confirmation_type_message" name="custom_form_confirmation_type"' . $custom_form_confirmation_type_message_checked . ' value="message" data-bs-target="#custom_form_confirmation_type_message_row" />
                        <label for="custom_form_confirmation_type_message">' . lang('Message') . '</label> 
                    </div>
                    <div class="form-field  d-inline-grid me-5">
                        <input class="radio collapse-switcher" type="radio" id="custom_form_confirmation_type_page" name="custom_form_confirmation_type"' . $custom_form_confirmation_type_page_checked . ' value="page" data-bs-target="#custom_form_confirmation_type_page_row"/>
                        <label for="custom_form_confirmation_type_page">' . lang('Next Page') . '</label>
                    </div>
                </fieldset>
                <div class="collapse popover fade bs-popover-bottom p-0 mb-3 w-100" id="custom_form_confirmation_type_message_row">
                    <div class="popover-arrow" style="position: absolute; left: 0px; transform: translate(18px, 0px);"></div>
                    <div class="popover-body">
                        <div class="row">
                            <div class="col-12 my-1">
                              <label for="custom_form_confirmation_message" class="form-label" id="custom_form_confirmation_message_label">' . lang('Message') . '</label>
                              <textarea class="form-control" id="custom_form_confirmation_message" aria-labelledby="custom_form_confirmation_type_legend custom_form_confirmation_message_label" name="custom_form_confirmation_message" rows="3">' . h(prepare_rich_text_editor_content_for_output(($custom_form_properties['confirmation_message'] ?? ''))) . '</textarea>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="collapse popover fade bs-popover-bottom p-0 mb-3 w-100" id="custom_form_confirmation_type_page_row">
                    <div class="popover-arrow" style="position: absolute; left: 0px; transform: translate(111px, 0px);"></div>
                    <div class="popover-body">
                        <div class="row">
                            <div class="col-12 lg:col-6 my-1">
                                <label class="form-label" for="custom_form_confirmation_page_id">' . lang('Next Page') . '</label>
                                ' . pg_page_form_page_field('custom_form_confirmation_page_id', ($custom_form_properties['confirmation_page_id'] ?? ''), '', lang(array('string'=>'Select {var:1}','vars'=>array(lang('Page')) ))) . '
                            </div>
                            <div class="col-12 my-1">
                                <div class="form-field">
                                    <div class="switch"><input value="1"' . $custom_form_confirmation_alternative_page_checked . ' id="custom_form_confirmation_alternative_page" name="custom_form_confirmation_alternative_page" class="collapse-switcher" type="checkbox" role="switch" data-bs-target="#show_or_hide_custom_form_confirmation_alternative_page" /></div>
                                    <label class="" for="custom_form_confirmation_alternative_page">' . lang('Alternative Next Page') . '</label>
                                </div>
                                <div class="collapse popover fade bs-popover-bottom p-0 mb-3 w-100" id="show_or_hide_custom_form_confirmation_alternative_page">
                                    <div class="popover-arrow" style="position: absolute; left: 0px; transform: translate(59px, 0px);"></div>
                                    <div class="popover-body">
                                        <div class="row p-1 border border-1 rounded-4 bg-1">
                                            <div class="col-12 lg:col-6 my-1">
                                                <label class="form-label" for="custom_form_confirmation_alternative_page_contact_group_id">' . lang('If Contact Group') . '</label>
                                                <select class="form-control" id="custom_form_confirmation_alternative_page_contact_group_id" name="custom_form_confirmation_alternative_page_contact_group_id"><option value="">-' . lang(array('string'=>'Select {var:1}','vars'=>array(lang('Contact Group')) )) . '-</option>' . select_contact_group(($custom_form_properties['confirmation_alternative_page_contact_group_id'] ?? ''), $user, $contact_group_choices) . '</select>
                                            </div>
                                            <div class="col-12 lg:col-6 my-1">
                                                <label class="form-label" for="custom_form_confirmation_alternative_page_id">' . lang('Then Go to Page') . '</label>
                                                ' . pg_page_form_page_field('custom_form_confirmation_alternative_page_id', ($custom_form_properties['confirmation_alternative_page_id'] ?? ''), '', lang(array('string'=>'Select {var:1}','vars'=>array(lang('Page')) ))) . '
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-12 my-1' . $custom_form_return_type_row_style . '" id="custom_form_return_type_row">
                <fieldset>
                    <legend class="form-label fs-md" id="custom_form_return_type_legend">' . lang('If User has already submitted form in the past, then show') . '</legend>
                    <div class="form-field d-inline-grid me-5">
                        <input class="radio collapse-switcher" type="radio" id="custom_form_return_type_custom_form" name="custom_form_return_type"' . $custom_form_return_type_custom_form_checked . ' value="custom_form"  />
                        <label for="custom_form_return_type_custom_form">' . lang('Custom Form') . '</label> 
                    </div>
                    <div class="form-field d-inline-grid me-5">
                        <input class="radio collapse-switcher" type="radio" id="custom_form_return_type_message" name="custom_form_return_type"' . $custom_form_return_type_message_checked . ' value="message" data-bs-target="#custom_form_return_type_message_row"/>
                        <label for="custom_form_return_type_message">' . lang('Message') . '</label>
                    </div>
                    <div class="form-field  d-inline-grid me-5">
                        <input class="radio collapse-switcher" type="radio" id="custom_form_return_type_page" name="custom_form_return_type"' . $custom_form_return_type_page_checked . ' value="page" data-bs-target="#custom_form_return_type_page_row"/>
                        <label for="custom_form_return_type_page">' . lang('Page') . '</label>
                    </div>
                </fieldset>
                <div class="collapse popover fade bs-popover-bottom p-0 mb-3 w-100" id="custom_form_return_type_message_row">
                    <div class="popover-arrow" style="position: absolute; left: 0px; transform: translate(140px, 0px);"></div>
                    <div class="popover-body">
                        <div class="row">
                            <div class="col-12 my-1">
                                <label for="custom_form_return_message" class="form-label" id="custom_form_return_message_label">' . lang('Message') . '</label>
                                <textarea class="form-control" id="custom_form_return_message" aria-labelledby="custom_form_return_type_legend custom_form_return_message_label" name="custom_form_return_message" rows="3">' . h(prepare_rich_text_editor_content_for_output(($custom_form_properties['return_message'] ?? ''))) . '</textarea>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="collapse popover fade bs-popover-bottom p-0 mb-3 w-100" id="custom_form_return_type_page_row">
                    <div class="popover-arrow" style="position: absolute; left: 0px; transform: translate(230px, 0px);"></div>
                    <div class="popover-body">
                        <div class="row">
                            <div class="col-12 lg:col-6 my-1">
                                <label class="form-label" for="custom_form_return_page_id">' . lang('Page') . '</label>
                                ' . pg_page_form_page_field('custom_form_return_page_id', ($custom_form_properties['return_page_id'] ?? ''), '', lang(array('string'=>'Select {var:1}','vars'=>array(lang('Page')) ))) . '
                            </div>
                            <div class="col-12 my-1">
                                <div class="form-field">
                                    <div class="switch"><input value="1"' . $custom_form_return_alternative_page_checked . ' id="custom_form_return_alternative_page" name="custom_form_return_alternative_page" class="collapse-switcher" type="checkbox" role="switch" data-bs-target="#show_or_hide_custom_form_return_alternative_page" /></div>
                                    <label class="" for="custom_form_return_alternative_page">' . lang('Alternative Next Page') . '</label>
                                </div>
                                <div class="collapse popover fade bs-popover-bottom p-0 mb-3 w-100" id="show_or_hide_custom_form_return_alternative_page">
                                    <div class="popover-arrow" style="position: absolute; left: 0px; transform: translate(59px, 0px);"></div>
                                    <div class="popover-body">
                                        <div class="row p-1 border border-1 rounded-4 bg-1">
                                            <div class="col-12 lg:col-6 my-1">
                                                <label class="form-label" for="custom_form_return_alternative_page_contact_group_id">' . lang('If Contact Group') . '</label>
                                                <select class="form-control" id="custom_form_return_alternative_page_contact_group_id" name="custom_form_return_alternative_page_contact_group_id"><option value="">-' . lang(array('string'=>'Select {var:1}','vars'=>array(lang('Contact Group')) )) . '-</option>' . select_contact_group(($custom_form_properties['return_alternative_page_contact_group_id'] ?? ''), $user, $contact_group_choices) . '</select>
                                            </div>
                                            <div class="col-12 lg:col-6 my-1">
                                                <label class="form-label" for="custom_form_return_alternative_page_id">' . lang('Then Go to Page') . '</label>
                                                ' . pg_page_form_page_field('custom_form_return_alternative_page_id', ($custom_form_properties['return_alternative_page_id'] ?? ''), '', lang(array('string'=>'Select {var:1}','vars'=>array(lang('Page')) ))) . '
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-12 my-5' . $custom_form_pretty_urls_row_style . '" id="custom_form_pretty_urls_row">
                <div class="form-field">
                    <div class="switch"><input value="1"' . $custom_form_pretty_urls_checked . ' id="custom_form_pretty_urls" name="custom_form_pretty_urls" class="" type="checkbox" role="switch" /></div>
                    <label class="" for="custom_form_pretty_urls">' . lang('Enable Pretty URLs') . '</label>
                </div>
                ' . $custom_form_collection_switch . '
                ' . $custom_form_schema_author_rows . '
            </div>
            <div class="col-12 md:col-6 lg:col-4 my-3' . $custom_form_confirmation_continue_button_label_row_style . '" id="custom_form_confirmation_continue_button_label_row">
                <label for="custom_form_confirmation_continue_button_label" class="form-label">' . lang('Continue Button Label') . '</label>
                <input value="' . h($custom_form_confirmation_properties['continue_button_label'] ?? '') . '" type="text" name="custom_form_confirmation_continue_button_label" id="custom_form_confirmation_continue_button_label" maxlength="50" class="form-control" />
            </div>
            <div class="col-12 lg:col-6 my-3' . $custom_form_confirmation_next_page_id_row_style . '" id="custom_form_confirmation_next_page_id_row">
                <label class="form-label" for="custom_form_confirmation_next_page_id">' . lang('Next Page') . '</label>
                ' . pg_page_form_page_field('custom_form_confirmation_next_page_id', ($custom_form_confirmation_properties['next_page_id'] ?? ''), '', lang(array('string'=>'Select {var:1}','vars'=>array(lang('Page')) ))) . '
            </div>
            <div class="col-12 md:col-6 lg:col-4 my-3' . $form_list_view_custom_form_page_id_row_style . '" id="form_list_view_custom_form_page_id_row">
                <label class="form-label" for="form_list_view_custom_form_page_id">' . lang('Custom Form') . '</label>
                ' . pg_page_form_custom_form_field('form_list_view_custom_form_page_id', ($form_list_view_properties['custom_form_page_id'] ?? ''), $user) . '
            </div>
            <div class="col-12 lg:col-6 my-3' . $form_list_view_form_item_view_page_id_row_style . '" id="form_list_view_form_item_view_page_id_row">
                <label class="form-label" for="form_list_view_form_item_view_page_id">' . lang('Form Item View') . '</label>
                ' . pg_page_form_page_field('form_list_view_form_item_view_page_id', ($form_list_view_properties['form_item_view_page_id'] ?? ''), 'form item view', lang(array('string'=>'Select {var:1}','vars'=>array(lang('Form Item View Page')) ))) . '
            </div>
            <div class="col-12 my-1' . $form_list_view_viewer_filter_row_style . '" id="form_list_view_viewer_filter_row">
                <div class="form-field">
                    <div class="switch"><input value="1"' . $form_list_view_viewer_filter_checked . ' id="form_list_view_viewer_filter" name="form_list_view_viewer_filter" class="collapse-switcher" type="checkbox" role="switch" data-bs-target="#show_or_hide_form_list_view_viewer_filter" /></div>
                    <label class="" for="form_list_view_viewer_filter">' . lang('Enable Viewer Filter') . '</label>
                    ' . $output_viewer_filter_warning . '
                </div>
                <div class="collapse popover fade bs-popover-bottom p-0 mb-3 w-100" id="show_or_hide_form_list_view_viewer_filter">
                    <div class="popover-arrow" style="position: absolute; left: 0px; transform: translate(59px, 0px);"></div>
                    <div class="popover-body">
                        <div class="row">
                            <div class="col-12 my-1">
                                <div class="form-field">
                                    <div class="switch"><input value="1"' . $form_list_view_viewer_filter_submitter_checked . ' id="form_list_view_viewer_filter_submitter" name="form_list_view_viewer_filter_submitter" class=""  type="checkbox" role="switch"/></div>
                                    <label class="" for="form_list_view_viewer_filter_submitter">' . lang('Include Forms from Submitter') . '</label>
                                </div>
                            </div>
                            <div class="col-12 my-1">
                                <div class="form-field">
                                    <div class="switch"><input value="1"' . $form_list_view_viewer_filter_watcher_checked . ' id="form_list_view_viewer_filter_watcher" name="form_list_view_viewer_filter_watcher" class=""  type="checkbox" role="switch"/></div>
                                    <label class="" for="form_list_view_viewer_filter_watcher">' . lang('Include Forms for Watchers') . '</label>
                                </div>
                            </div>
                            <div class="col-12 my-1">
                                <div class="form-field">
                                    <div class="switch"><input value="1"' . $form_list_view_viewer_filter_editor_checked . ' id="form_list_view_viewer_filter_editor" name="form_list_view_viewer_filter_editor" class=""  type="checkbox" role="switch"/></div>
                                    <label class="" for="form_list_view_viewer_filter_editor">' . lang('Include Forms for Form Editors') . '</label>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-12 md:col-6 lg:col-4 my-3' . $form_item_view_custom_form_page_id_row_style . '" id="form_item_view_custom_form_page_id_row">
                <label class="form-label" for="form_item_view_custom_form_page_id">' . lang('Custom Form') . '</label>
                ' . pg_page_form_custom_form_field('form_item_view_custom_form_page_id', ($form_item_view_properties['custom_form_page_id'] ?? ''), $user) . '
            </div>
            <div class="col-12 my-5' . $form_item_view_submitter_security_row_style . '" id="form_item_view_submitter_security_row">
                <div class="form-field">
                    <div class="switch"><input value="1"' . $form_item_view_submitter_security_checked . ' id="form_item_view_submitter_security" name="form_item_view_submitter_security" class=""  type="checkbox" role="switch"/></div>
                    <label class="" for="form_item_view_submitter_security">' . lang('Allow only submitter and watchers to view his/her submitted form(s)') . '</label>
                </div>
            </div>
            <div class="col-12 my-5' . $form_item_view_submitted_form_editable_by_registered_user_row_style . '" id="form_item_view_submitted_form_editable_by_registered_user_row">
                <div class="form-field">
                    <div class="switch"><input value="1"' . $form_item_view_submitted_form_editable_by_registered_user_checked . ' id="form_item_view_submitted_form_editable_by_registered_user" name="form_item_view_submitted_form_editable_by_registered_user" class="collapse-switcher"  type="checkbox" role="switch" data-bs-target="#show_or_hide_form_item_view_editor"/></div>
                    <label class="" for="form_item_view_submitted_form_editable_by_registered_user">' . lang('Allow any registered user to edit submitted form(s)') . '</label>
                </div>
            </div>
            <div class="col-12' . $form_item_view_submitted_form_editable_by_submitter_row_style . '" id="form_item_view_submitted_form_editable_by_submitter_row">
                <div class="my-5 collapse show-reverse" id="show_or_hide_form_item_view_editor">
                    <div class="form-field">
                        <div class="switch"><input value="1" ' . $form_item_view_submitted_form_editable_by_submitter_checked . ' id="form_item_view_submitted_form_editable_by_submitter" name="form_item_view_submitted_form_editable_by_submitter" class=""  type="checkbox" role="switch"/></div>
                        <label class="" for="form_item_view_submitted_form_editable_by_submitter">' . lang('Allow submitter to edit his/her submitted form(s)') . '</label>
                    </div>
                </div>
            </div>';

        // If hooks are enabled and the user is a designer or administrator then output hook row for PHP code.
        if ((defined('PHP_REGIONS') and PHP_REGIONS === true) && (USER_ROLE < 2)) {
            $output_forms_page_type_properties .=
                '<div class="col-12 my-3' . $form_item_view_hook_code_row_style . '" id="form_item_view_hook_code_row">
                    <label class="form-label" for="form_item_view_hook_code">' . lang('Hook Code') . '</label>
                    <textarea id="form_item_view_hook_code" name="form_item_view_hook_code" class="form-control">' . h(($form_item_view_properties['hook_code'] ?? '')) . '</textarea>
                </div>';
        }

        $output_forms_page_type_properties .=
            '<div class="col-12 my-3' . $form_view_directory_form_list_views_row_style . '" id="form_view_directory_form_list_views_row">
                <h3 class="h5">' . lang('Form List Views') . '</h3>
                <div class="card multiselect-checkbox-container rounded-0 mb-7">
                    <div class="card-body overflow-auto" >
                        ' . $output_form_view_directory_form_list_view_rows . '
                    </div>
                </div>
            </div>
            <div class="col-12 my-3' . $form_view_directory_summary_row_style . '" id="form_view_directory_summary_row">
                <div class="form-field">
                    <div class="switch"><input value="1"' . $form_view_directory_summary_checked . ' id="form_view_directory_summary" name="form_view_directory_summary" class="collapse-switcher" type="checkbox" role="switch" data-bs-target="#show_or_hide_form_view_directory_summary" /></div>
                    <label class="" for="form_view_directory_summary">' . lang('Display Summary') . '</label>
                </div>
                <div class="collapse popover fade bs-popover-bottom p-0 mb-3 w-100" id="show_or_hide_form_view_directory_summary">
                    <div class="popover-arrow" style="position: absolute; left: 0px; transform: translate(59px, 0px);"></div>
                    <div class="popover-body">
                        <div class="row">
                            <div class="col-12 md:col-6 lg:col-4 my-1">
                                <label for="form_view_directory_summary_days" class="form-label">' . lang('Date Range') . '</label>
                                <label class="form-control form-adorn form-adorn-end">
                                    <span class="form-adorn-text" aria-hidden="true">' . lang('day(s)') . '</span>
                                    <input value="' . $form_view_directory_summary_days . '" type="text" name="form_view_directory_summary_days" id="form_view_directory_summary_days" class="form-ghost" size="7" maxlength="4" inputmode="numeric" data-inputmask-alias="integer" data-inputmask-allowminus="false"  style="text-align: right;" />
                                </label>
                            </div>
                            <div class="col-12 md:col-6 lg:col-4 my-1">
                                <label for="form_view_directory_summary_maximum_number_of_results" class="form-label">' . lang('Maximum Number of Results') . '</label>
                                <input value="' . $form_view_directory_summary_maximum_number_of_results . '" type="text" name="form_view_directory_summary_maximum_number_of_results" id="form_view_directory_summary_maximum_number_of_results" class="form-control" size="2" maxlength="3" inputmode="numeric" data-inputmask-alias="integer" data-inputmask-allowminus="false"  style="text-align: right;" />
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-12 md:col-6 lg:col-4 my-3' . $form_view_directory_form_list_view_heading_row_style . '" id="form_view_directory_form_list_view_heading_row">
                <label for="form_view_directory_form_list_view_heading" class="form-label">' . lang('Form List View Heading') . '</label>
                <input value="' . h($form_view_directory_form_list_view_heading) . '" type="text" name="form_view_directory_form_list_view_heading" id="form_view_directory_form_list_view_heading" maxlength="50" class="form-control" />
            </div>
            <div class="col-12 md:col-6 lg:col-4 my-3' . $form_view_directory_subject_heading_row_style . '" id="form_view_directory_subject_heading_row">
                <label for="form_view_directory_subject_heading" class="form-label">' . lang('Subject Heading') . '</label>
                <input value="' . h($form_view_directory_subject_heading) . '" type="text" name="form_view_directory_subject_heading" id="form_view_directory_subject_heading" maxlength="50" class="form-control" />
            </div>
            <div class="col-12 md:col-6 lg:col-4 my-3' . $form_view_directory_number_of_submitted_forms_heading_row_style . '" id="form_view_directory_number_of_submitted_forms_heading_row">
                <label for="form_view_directory_number_of_submitted_forms_heading" class="form-label">' . lang('Number of Submitted Forms Heading') . '</label>
                <input value="' . h($form_view_directory_number_of_submitted_forms_heading) . '" type="text" name="form_view_directory_number_of_submitted_forms_heading" id="form_view_directory_number_of_submitted_forms_heading" maxlength="50" class="form-control" />
            </div>';
    }
    
    if (CALENDARS == true) {
        // get the check boxes of the calendars for calendar view and calendar event view
        $calendar_check_boxes = pg_page_form_calendar_check_boxes($page_id, $posted);
        $calendar_view_calendar_check_boxes = $calendar_check_boxes['calendar view'];
        $calendar_event_view_calendar_check_boxes = $calendar_check_boxes['calendar event view'];

        // if notes is enabled for calendar event view prepare to check checkbox
        if (($calendar_event_view_properties['notes'] ?? '') == 1) {
            $calendar_event_view_notes_checked = ' checked="checked"';
        } else {
            $calendar_event_view_notes_checked = '';
        }
        
        $output_calendars_page_type_properties =
            '<div class="col-12 my-3' . $calendar_view_calendars_row_style . '" id="calendar_view_calendars_row">
                <h3 class="h5">' . lang('Calendars') . '</h3>
                <div class="card multiselect-checkbox-container rounded-0 mb-7">
                    <div class="card-header border-0 bg-reset">
                        <div class="form-field">
                            <div class="switch"><input id="multiselect-checkbox-checker-0" class="multiselect-checkbox-checker" type="checkbox"></div>
                            <label for="multiselect-checkbox-checker-0" class="">' . lang('Select All') . '</label>
                        </div>
                    </div>
                    <div class="card-body overflow-auto" style="max-height:300px">
                        ' . $calendar_view_calendar_check_boxes . '
                    </div>
                </div>
            </div>
            <div class="col-12 md:col-6 lg:col-4 my-3' . $calendar_view_default_view_row_style . '" id="calendar_view_default_view_row">
                <label for="calendar_view_default_view" class="form-label">' . lang('View Type') . '</label>
                <select class="form-control" name="calendar_view_default_view" id="calendar_view_default_view" onchange="show_or_hide_calendar_view_number_of_upcoming_events()"><option value="monthly"' . $calendar_view_default_view_monthly . '>' . lang('Monthly') . '</option><option value="weekly"' . $calendar_view_default_view_weekly . '>' . lang('Weekly') . '</option><option value="upcoming"' . $calendar_view_default_view_upcoming . '>' . lang('Upcoming') . '</option></select>
            </div>
            <div class="col-12 md:col-6 lg:col-4 my-3' . $calendar_view_number_of_upcoming_events_row_style . '" id="calendar_view_number_of_upcoming_events_row">
                <label for="calendar_view_number_of_upcoming_events" class="form-label">' . lang('Number of Events') . '</label>
                <input value="' . h($calendar_view_number_of_upcoming_events_value) . '" name="calendar_view_number_of_upcoming_events" id="calendar_view_number_of_upcoming_events" type="text" maxlength="2" class="form-control" inputmode="numeric" data-inputmask-alias="integer" data-inputmask-allowminus="false" />
            </div>
            <div class="col-12 lg:col-6 my-3' . $calendar_view_calendar_event_view_page_id_row_style . '" id="calendar_view_calendar_event_view_page_id_row">
                <label for="calendar_view_calendar_event_view_page_id" class="form-label">' . lang('Calendar Event View') . '</label>
                ' . pg_page_form_page_field('calendar_view_calendar_event_view_page_id', ($calendar_view_properties['calendar_event_view_page_id'] ?? ''), 'calendar event view', lang(array('string'=>'Select {var:1}','vars'=>array(lang('Calendar Event View Page')) ))) . '
            </div>
            <div class="col-12 my-3' . $calendar_event_view_calendars_row_style . '" id="calendar_event_view_calendars_row">
                <h3 class="h5">' . lang('Calendars') . '</h3>
                <div class="card multiselect-checkbox-container rounded-0 mb-7">
                    <div class="card-header border-0 bg-reset">
                        <div class="form-field">
                            <div class="switch"><input id="multiselect-checkbox-checker-1" class="multiselect-checkbox-checker" type="checkbox"></div>
                            <label for="multiselect-checkbox-checker-1" class="">' . lang('Select All') . '</label>
                        </div>
                    </div>
                    <div class="card-body overflow-auto" style="max-height:300px">
                        ' . $calendar_event_view_calendar_check_boxes . '
                    </div>
                </div>
            </div>
            <div class="col-12 md:col-6 lg:col-4 my-3' . $calendar_event_view_back_button_label_row_style . '" id="calendar_event_view_back_button_label_row">
                <label for="calendar_event_view_back_button_label" class="form-label">' . lang('Back Button Label') . '</label>
                <input value="' . h($calendar_event_view_properties['back_button_label'] ?? '') . '" name="calendar_event_view_back_button_label" id="calendar_event_view_back_button_label" type="text" maxlength="50" class="form-control" />
            </div>
            <div class="col-12 my-3' . $calendar_event_view_notes_row_style . '" id="calendar_event_view_notes_row">
                <div class="form-field">
                    <div class="switch"><input class="" type="checkbox" id="calendar_event_view_notes" name="calendar_event_view_notes" value="1"' . $calendar_event_view_notes_checked . ' /></div>
                    <label class="" for="calendar_event_view_notes">' . lang('Show Notes') . '</label>
                </div>
            </div>';
    }
    
    if (AFFILIATE_PROGRAM == true) {
        $output_affiliate_page_type_properties =
            '<div class="col-12 lg:col-6 my-3' . $affiliate_sign_up_form_terms_page_id_row_style . '" id="affiliate_sign_up_form_terms_page_id_row">
                <label for="affiliate_sign_up_form_terms_page_id" class="form-label">' . lang('Terms Page') . '</label>
                ' . pg_page_form_page_field('affiliate_sign_up_form_terms_page_id', ($affiliate_sign_up_form_properties['terms_page_id'] ?? ''), '', lang(array('string'=>'Select {var:1}','vars'=>array(lang('Page')) ))) . '
            </div>
            <div class="col-12 md:col-6 lg:col-4 my-3' . $affiliate_sign_up_form_submit_button_label_row_style . '" id="affiliate_sign_up_form_submit_button_label_row">
                <label for="affiliate_sign_up_form_submit_button_label" class="form-label">' . lang('Submit Button Label') . '</label>
                <input value="' . h($affiliate_sign_up_form_properties['submit_button_label'] ?? '') . '" type="text" name="affiliate_sign_up_form_submit_button_label" id="affiliate_sign_up_form_submit_button_label" placeholder="' . h(pg_page_form_button_label_shown('sign_up')) . '"  class="form-control" maxlength="50"/>
            </div>
            <div class="col-12 lg:col-6 my-3' . $affiliate_sign_up_form_next_page_id_row_style . '" id="affiliate_sign_up_form_next_page_id_row">
                <label class="form-label" for="affiliate_sign_up_form_next_page_id">' . lang('Next Page') . '</label>
                ' . pg_page_form_page_field('affiliate_sign_up_form_next_page_id', ($affiliate_sign_up_form_properties['next_page_id'] ?? ''), 'affiliate sign up confirmation', lang(array('string'=>'Select {var:1}','vars'=>array(lang('Affiliate Sign Up Confirmation Page')) ))) . '
            </div>';
    }
    
    // A card for the screen's status column, which holds the stickiness. The
    // line under the picker says what the chosen type is for;
    // bindPageTypePicker() swaps it from data-pg-type-lines on a change.
    $type_lines = pg_page_form_type_lines();
    $output_page_type_selector = 
        '<div class="card mb-7">
                <h2 class="card-header bg-reset border-0 pg-title-section">
                    ' . lang('Page Type') . '
                </h2>
                <div class="card-body">
                    <div class="row">
                        <div class="col-12">
                            <label for="page_type" class="form-label visually-hidden">' . lang('Page Type') . '</label>
                            <select id="page_type" name="type" class="form-control" data-original-type="' . h($page_type) . '" aria-describedby="page_type_hint" data-pg-type-lines="' . h(json_encode($type_lines)) . '">' . select_page_type($page_type, $user) . '</select>
                            <div class="form-text" id="page_type_hint" aria-live="polite">' . h($type_lines[$page_type] ?? '') . '</div>
                        </div>
                    </div>
                </div>
            </div>';

    $output_page_type_properties =
        '<a name="interactive_page_feature"></a>
        <div class="card my-7 collapse" id="options_row">
            <h2 class="card-header bg-reset border-0 pg-title-section">
                ' . lang('Page Type Settings') . '
            </h2>
            <div class="card-body">
                <div class="row">
                    <div class="col-12 md:col-6 lg:col-4 my-3' . $email_a_friend_submit_button_label_row_style . '" id="email_a_friend_submit_button_label_row">
                        <label for="email_a_friend_submit_button_label" class="form-label">' . lang('Submit Button Label') . '</label>
                        <input value="' . h($email_a_friend_properties['submit_button_label'] ?? '') . '" type="text" name="email_a_friend_submit_button_label" id="email_a_friend_submit_button_label" placeholder="' . lang('Submit') . '"  class="form-control" maxlength="50"/>
                    </div>
                    <div class="col-12 lg:col-6 my-3' . $email_a_friend_next_page_id_row_style . '" id="email_a_friend_next_page_id_row">
                        <label for="email_a_friend_next_page_id" class="form-label">' . lang('Next Page') . '</label>
                        ' . pg_page_form_page_field('email_a_friend_next_page_id', ($email_a_friend_properties['next_page_id'] ?? ''), '', lang(array('string'=>'Select {var:1}','vars'=>array(lang('Page')) ))) . '
                    </div>
                    <div class="col-12 my-3' . $folder_view_pages_row_style . '" id="folder_view_pages_row">
                        <div class="form-field">
                            <div class="switch"><input class="" type="checkbox" id="folder_view_pages" name="folder_view_pages" value="1"' . $folder_view_pages_checked . '></div>
                            <label class="" for="folder_view_pages">' . lang('Include Pages') . '</label>
                        </div>
                    </div>
                    <div class="col-12 my-3' . $folder_view_files_row_style . '" id="folder_view_files_row">
                        <div class="form-field">
                            <div class="switch"><input class="" type="checkbox" id="folder_view_files" name="folder_view_files" value="1"' . $folder_view_files_checked . '></div>
                            <label class="" for="folder_view_files">' . lang('Include Files') . '</label>
                        </div>
                    </div>
                    <div class="col-12 md:col-4 lg:col-3 my-3' . $photo_gallery_number_of_columns_row_style . '" id="photo_gallery_number_of_columns_row">
                        <label for="photo_gallery_number_of_columns" class="form-label">' . lang('Number of Columns') . '</label>
                        <input value="' . $photo_gallery_number_of_columns . '" type="text" name="photo_gallery_number_of_columns" id="photo_gallery_number_of_columns" class="form-control" maxlength="2" inputmode="numeric" data-inputmask-alias="integer" data-inputmask-allowminus="false"/>
                    </div>
                    <div class="col-12 md:col-8 lg:col-6 xl:col-4 my-3' . $photo_gallery_thumbnail_max_size_row_style . '" id="photo_gallery_thumbnail_max_size_row">
                        <label for="photo_gallery_thumbnail_max_size" class="form-label">' . lang('Thumbnail Max Size') . '</label>
                        <label class="form-control form-adorn form-adorn-end">
                            <span class="form-adorn-text" aria-hidden="true">' . lang('pixels') . '</span>
                            <input value="' . $photo_gallery_thumbnail_max_size . '" type="text" name="photo_gallery_thumbnail_max_size" id="photo_gallery_thumbnail_max_size" class="form-ghost" maxlength="4" inputmode="numeric" data-inputmask-alias="integer" data-inputmask-allowminus="false" data-inputmask-placeholder="100" aria-describedby="photo_gallery_thumbnail_max_size_help" style="text-align: right;" />
                        </label>
                        <div class="form-text" id="photo_gallery_thumbnail_max_size_help">' . h(lang('0: full-size image')) . '</div>
                    </div>
                    ' . $output_search_results_page_type_properties . '
                    <div class="col-12 my-3' . $update_address_book_address_type_row_style . '" id="update_address_book_address_type_row">
                        <div class="form-field">
                            <div class="switch"><input value="1"' . $update_address_book_address_type_checked . ' id="update_address_book_address_type" name="update_address_book_address_type" class="collapse-switcher" type="checkbox" role="switch" data-bs-target="#update_address_book_address_type_page_id_row" /></div>
                            <label class="" for="update_address_book_address_type">' . lang('Enable Address Type') . '</label>
                        </div>
                        <div class="collapse border rounded p-5 mt-3 mb-3" id="update_address_book_address_type_page_id_row">
                            <div class="row">
                                <div class="col-12 md:col-12 my-1">
                                    <label for="update_address_book_address_type_page_id" class="form-label">' . lang('Address Type Page') . '</label>
                                    ' . pg_page_form_page_field('update_address_book_address_type_page_id', ($update_address_book_properties['address_type_page_id'] ?? ''), '', lang(array('string'=>'Select {var:1}','vars'=>array(lang('Page')) ))) . '
                                </div>
                            </div>
                        </div>
                    </div>
                    ' . $output_ecommerce_page_type_properties . '
                    ' . $output_forms_page_type_properties . '
                    ' . $output_calendars_page_type_properties . '
                    ' . $output_affiliate_page_type_properties . '
                    <div class="col-12 my-3' . $layout_type_row_style . '" id="layout_type_row">
                        ' . pg_sub_fold(lang('Advanced'), lang('Layout Type') . ': ' . (($layout_type === 'custom') ? lang('Custom') : lang('System')), '
                        <fieldset>
                            <legend class="form-label fs-md">' . lang('Layout Type') . '</legend>
                            <div class="form-field">
                                <input value="system" class="radio" type="radio" id="layout_type_system" name="layout_type"' . $layout_type_system_checked . '>
                                <label class="" for="layout_type_system">'. lang('System') . '</label>
                            </div>
                            <div class="form-field">
                                <input value="custom" class="radio" type="radio" id="layout_type_custom" name="layout_type"' . ($layout_type_custom_label_title !== '' ? ' aria-describedby="layout_type_custom_hint"' : '') . $layout_type_custom_option_disabled . $layout_type_custom_checked . '>
                                <label class="' . trim($layout_type_custom_label_class) . '" for="layout_type_custom">'. lang('Custom') . '</label>
                            </div>' . ($layout_type_custom_label_title !== '' ? '
                            <div class="form-text" id="layout_type_custom_hint">' . $layout_type_custom_label_title . '</div>' : '') . '
                        </fieldset>', 'layout_type_fold', $layout_type === 'custom') . '
                    </div>
                </div>
            </div>
        </div>';

    if ($picker_fields) {
        pg_page_form_picker_fields(false);
        $output_page_type_properties .= pg_picker_script();
    }

    return array(
        'selector' => $output_page_type_selector,
        'properties' => $output_page_type_properties,
        'wysiwyg' => $output_wysiwyg_editor_code,
    );
}


/**
 * One line a page type for the type picker: what a page of that type shows or
 * does for a visitor, in plain words. The picker shows the chosen type's line
 * under it (pg_page_form_type_fields()); every type of get_page_type_names()
 * has one (tests/page_type_lines_test.php).
 *
 * @return array  page type => translated line
 */
function pg_page_form_type_lines()
{
    return array(
        'standard' => lang('A page you fill with your own content.'),
        'change password' => lang('Lets a signed-in visitor change their password.'),
        'set password' => lang('Lets a visitor choose a password from the link in their e-mail.'),
        'email a friend' => lang('Lets a visitor send a link to a page by e-mail.'),
        'error' => lang('Shown when an address on the site does not exist.'),
        'folder view' => lang('Lists the pages and files of the folder it sits in.'),
        'forgot password' => lang('Sends a visitor a link to choose a new password.'),
        'login' => lang('The sign-in form for visitors with an account.'),
        'logout' => lang('Signs the visitor out.'),
        'photo gallery' => lang('Shows the images of its folder as a gallery.'),
        'membership confirmation' => lang('Shown after a visitor has become a member.'),
        'membership entrance' => lang('Where a visitor signs up or signs in to become a member.'),
        'my account' => lang('The visitor\'s own page with their orders and settings.'),
        'my account profile' => lang('Where a visitor changes their name and contact details.'),
        'email preferences' => lang('Where a visitor chooses which e-mails they receive.'),
        'view order' => lang('Shows one of the visitor\'s past orders.'),
        'update address book' => lang('Where a visitor adds or changes their saved addresses.'),
        'custom form' => lang('A form you design; what is sent is kept and can be e-mailed.'),
        'custom form confirmation' => lang('Shown after a custom form has been sent.'),
        'form list view' => lang('Lists what was sent through a custom form.'),
        'form item view' => lang('Shows one record sent through a custom form.'),
        'form view directory' => lang('Lists several form lists on one page.'),
        'calendar view' => lang('Shows the events of the calendars you choose.'),
        'calendar event view' => lang('Shows one event of a calendar.'),
        'catalog' => lang('Shows the products of a product group to browse.'),
        'catalog detail' => lang('Shows one product with its price and an add button.'),
        'express order' => lang('Cart, shipping, billing and payment on one page.'),
        'order form' => lang('Lists the products of a group to add to the order.'),
        'shopping cart' => lang('Shows the products in the order before checkout.'),
        'shipping address and arrival' => lang('Checkout step: where the order goes and when.'),
        'shipping method' => lang('Checkout step: the visitor chooses how the order is shipped.'),
        'billing information' => lang('Checkout step: the visitor\'s billing details.'),
        'order preview' => lang('Checkout step: the order to check and pay for.'),
        'order receipt' => lang('Shown after an order has been placed.'),
        'registration confirmation' => lang('Shown after a visitor has created an account.'),
        'registration entrance' => lang('Where a visitor creates an account.'),
        'search results' => lang('Shows what the site search found.'),
        'affiliate sign up form' => lang('Where a visitor applies to become an affiliate.'),
        'affiliate sign up confirmation' => lang('Shown after a visitor has applied to become an affiliate.'),
        'affiliate welcome' => lang('Welcomes a new affiliate with their link and details.'),
    );
}
/**
 * One page setting of the page form, by its posted name: a page picker field
 * on Create Page and Edit Page, which print every type's settings and so
 * would list every page dozens of times in selects; a select of the pages on
 * the designer's page type pane, which has no picker yet.
 *
 * @param string          $name  The posted name, also the field's id
 * @param mixed           $value The stored page id
 * @param string|string[] $types The page types the setting takes, '' for any
 *                               (pg_picker_page_type_kinds() lists each set)
 * @param string          $label The select's empty option
 * @return string
 */
function pg_page_form_page_field($name, $value, $types = '', $label = '')
{
    if (pg_page_form_picker_fields()) {
        return pg_picker_field(pg_picker_page_kind_for($types), $name, $value);
    }

    return '<select class="form-control" id="' . h($name) . '" name="' . h($name) . '"><option value="">-' . $label . '-</option>' . select_page($value, $types) . '</select>';
}

/**
 * One product group setting of the page form: the select, and under it what
 * is wrong with a stored group its list does not offer. That group stays
 * chosen, so a save that does not touch the field changes nothing.
 *
 * @param string $name      The posted name, also the field's id
 * @param mixed  $value     The stored group id
 * @param bool   $with_sets Whether the list offers variant sets
 * @param string $label     The select's empty option
 * @return string
 */
function pg_page_form_group_field($name, $value, $with_sets, $label)
{
    $options = get_product_group_options($value, 0, 0, 0, array(), $with_sets, 'text', false, true, false);
    $id = is_scalar($value) ? (int) $value : 0;
    $note = '';

    if (($id > 0) && (strpos($options, '<option value="' . $id . '" selected>') === false)) {
        $kept = pg_page_form_group_kept($id, db_item("SELECT name, display_type FROM product_groups WHERE id = '" . $id . "'"), $with_sets);
        $options .= '<option value="' . $id . '" selected>' . h($kept['label']) . '</option>';
        $note = $kept['note'];
    }

    return '<select class="form-control" id="' . h($name) . '" name="' . h($name) . '"' . (($note !== '') ? ' aria-describedby="' . h($name) . '_note"' : '') . '><option value="">-' . h($label) . '-</option>' . $options . '</select>'
        . (($note !== '') ? '<div class="form-text" id="' . h($name) . '_note">' . h($note) . '</div>' : '');
}

/**
 * How a stored product group that a page setting's list does not offer is
 * named there, and why it is not offered. Pure.
 *
 * @param int        $id
 * @param array|null $group     name and display_type; no row when it is gone
 * @param bool       $with_sets Whether the list offers variant sets
 * @return array label and note, plain text
 */
function pg_page_form_group_kept($id, $group, $with_sets)
{
    if (!is_array($group)) {
        return array('label' => $id . ' ' . lang('(deleted)'), 'note' => lang('The product group is not there any more. The page keeps it until you choose another one.'));
    }

    if (!$with_sets && ($group['display_type'] === 'select')) {
        return array('label' => $group['name'], 'note' => lang('This product group holds the variants of one product. The page keeps it until you choose another one.'));
    }

    return array('label' => $group['name'], 'note' => lang('This product group is under none of the groups in the list. The page keeps it until you choose another one.'));
}

/**
 * One Custom Form setting of the page form, by its posted name: a picker
 * field on the pages that hold a form, as pg_page_form_page_field() draws the
 * other page settings. A stored form in a folder the user may not edit keeps
 * the select, which names it; the picker field would only show a lock.
 *
 * @param string $name  The posted name, also the field's id
 * @param mixed  $value The stored page id
 * @param array  $user  The signed-in user (validate_user())
 * @return string
 */
function pg_page_form_custom_form_field($name, $value, $user)
{
    if (pg_page_form_picker_fields()) {
        $stored = pg_picker_resolve_answer(array('kind' => 'page_form', 'values' => pg_picker_values(array($value), 'id')), $user);

        if (($stored['items'][0]['state'] ?? '') !== 'hidden') {
            return pg_picker_field('page_form', $name, $value);
        }
    }

    return '<select class="form-control" id="' . h($name) . '" name="' . h($name) . '"><option value="">-' . lang(array('string'=>'Select {var:1}','vars'=>array(lang('Custom Form')) )) . '-</option>' . select_custom_form($value, $user) . '</select>';
}

/**
 * Whether pg_page_form_page_field() draws picker fields: $on switches it,
 * the call answers the setting in force. Set while pg_page_form_type_fields()
 * draws for Create Page and Edit Page.
 *
 * @param bool|null $on
 * @return bool
 */
function pg_page_form_picker_fields($on = null)
{
    static $fields = false;

    if ($on !== null) {
        $fields = (bool) $on;
    }

    return $fields;
}

/**
 * The properties a new page starts from, for every type that has them.
 *
 * @return array  Page type name => properties, in the shape of a row of the
 *                type's <type>_pages table
 */
/**
 * The Schema author rows of a custom form's settings: where the BlogPosting
 * author of the form's record pages comes from (the record's contact, the
 * site as an organization, a field of the form) and, for a field, which one
 * (includes/fn/seo.php). The fields offered are the form's at the time the
 * page is edited; a new page has none yet.
 *
 * @param string $stored  custom_form_pages.schema_author
 * @param int    $page_id The page being edited, 0 for a new page
 * @return string
 */
function pg_page_form_schema_author_rows($stored, $page_id)
{
    $choice = pg_blogposting_author_choice($stored);

    $sources = array(
        'contact' => lang('The contact of the record'),
        'organization' => lang('The site as an organization'),
        'field' => lang('A field of the form'),
    );

    $source_options = '';

    foreach ($sources as $value => $label) {
        $source_options .= '<option value="' . $value . '"' . (($choice['source'] === $value) ? ' selected="selected"' : '') . '>' . h($label) . '</option>';
    }

    $field_options = '<option value="">-' . h(lang(array('string' => 'Select {var:1}', 'vars' => array(lang('field'))))) . '-</option>';

    if ((int) $page_id > 0) {
        $result = db_q(
            "SELECT id, name, label
            FROM form_fields
            WHERE (page_id = ?) AND (type != 'file upload')
            ORDER BY sort_order ASC",
            array((string) (int) $page_id));

        while ($result && ($row = mysqli_fetch_assoc($result))) {
            $label = ((string) $row['label'] !== '') ? (string) $row['label'] : (string) $row['name'];
            $field_options .= '<option value="' . (int) $row['id'] . '"' . (((int) $row['id'] === $choice['field_id']) ? ' selected="selected"' : '') . '>' . h($label) . '</option>';
        }
    }

    return '
                <div class="row mt-3">
                    <div class="col-12 md:col-6 my-1">
                        <label class="form-label" for="custom_form_schema_author">' . lang('Schema Author') . '</label>
                        <select class="form-control" id="custom_form_schema_author" name="custom_form_schema_author">' . $source_options . '</select>
                        <div class="form-text">' . lang('The author named in the structured data of the record pages.') . '</div>
                    </div>
                    <div class="col-12 md:col-6 my-1">
                        <label class="form-label" for="custom_form_schema_author_field_id">' . lang('Author Field') . '</label>
                        <select class="form-control" id="custom_form_schema_author_field_id" name="custom_form_schema_author_field_id">' . $field_options . '</select>
                    </div>
                </div>';
}

/**
 * The Schema Type row of a custom form's settings: how the structured data
 * of the form's record pages names them (includes/fn/seo.php), or None to
 * leave the page's own JSON-LD as their only description.
 *
 * @param string $stored  custom_form_pages.schema_type
 * @return string
 */
function pg_page_form_schema_type_row($stored)
{
    $current = pg_record_schema_type($stored);
    $options = '';

    foreach (pg_record_schema_types() as $type) {
        if ($type === 'none') {
            $label = lang('None');
        } else if ($type === 'ItemPage') {
            $label = lang('Item page');
        } else {
            $label = $type;
        }

        $options .= '<option value="' . h($type) . '"' . (($current === $type) ? ' selected="selected"' : '') . '>' . h($label) . '</option>';
    }

    return '
                <div class="row mt-3">
                    <div class="col-12 md:col-6 my-1">
                        <label class="form-label" for="custom_form_schema_type">' . lang('Schema Type') . '</label>
                        <select class="form-control" id="custom_form_schema_type" name="custom_form_schema_type">' . $options . '</select>
                        <div class="form-text">' . lang('How the structured data of the record pages describes them. None leaves the page\'s own structured data as their only description.') . '</div>
                    </div>
                </div>';
}

/**
 * The Share Image Field row of a custom form's settings: the file field whose
 * upload is the record pages' share image, or the RSS media field (0), and
 * the notice that the records share the site's default image while the form
 * has neither (pg_record_share_image_sources(), includes/fn/seo.php).
 *
 * @param mixed $stored  custom_form_pages.share_image_field_id
 * @param int   $page_id The page being edited, 0 for a new page
 * @return string
 */
function pg_page_form_share_image_row($stored, $page_id)
{
    $stored = (int) $stored;
    $fields = array();

    if ((int) $page_id > 0) {
        $result = db_q(
            "SELECT id, name, label, type, rss_field, office_use_only
            FROM form_fields
            WHERE page_id = ?
            ORDER BY sort_order ASC, id ASC",
            array((string) (int) $page_id));

        while ($result && ($row = mysqli_fetch_assoc($result))) {
            $fields[] = $row;
        }
    }

    $options = '<option value="0">' . h(lang('The RSS media field')) . '</option>';

    foreach ($fields as $field) {
        if ($field['type'] !== 'file upload') {
            continue;
        }

        $label = ((string) $field['label'] !== '') ? (string) $field['label'] : (string) $field['name'];
        $options .= '<option value="' . (int) $field['id'] . '"' . (((int) $field['id'] === $stored) ? ' selected="selected"' : '') . '>' . h($label) . '</option>';
    }

    $notice = '';

    if (((int) $page_id > 0) && pg_record_share_image_uses_default($stored, $fields)) {
        $notice = '
                        <div class="form-text fg-warning"><span class="bi bi-exclamation-triangle-fill me-1"></span>' . lang('This form has no media field: its records share the site\'s default share image.') . '</div>';
    }

    return '
                <div class="row mt-3">
                    <div class="col-12 md:col-6 my-1">
                        <label class="form-label" for="custom_form_share_image_field_id">' . lang('Share Image Field') . '</label>
                        <select class="form-control" id="custom_form_share_image_field_id" name="custom_form_share_image_field_id">' . $options . '</select>
                        <div class="form-text">' . lang('The picture a record page shows when it is shared. It is used only when it is an image every visitor may open.') . '</div>' . $notice . '
                    </div>
                </div>';
}

/**
 * The "Use as a collection" switch of a custom form's settings, under Enable
 * Pretty URLs: the form's records become items other forms' records point
 * at (custom_form_pages.collection). Empty before the 11.0.43 column; the
 * hidden marker tells the save that the switch was drawn.
 *
 * @param array $properties the form's custom_form_pages row
 * @return string
 */
function pg_page_form_collection_switch($properties)
{
    if (!function_exists('pg_coll_ready') || !pg_coll_ready()) {
        return '';
    }

    $checked = ((int) ($properties['collection'] ?? 0) === 1) ? ' checked="checked"' : '';

    return '
                <div class="form-field mt-3">
                    <input type="hidden" name="custom_form_collection_shown" value="1" />
                    <div class="switch"><input value="1"' . $checked . ' id="custom_form_collection" name="custom_form_collection" type="checkbox" role="switch" /></div>
                    <label for="custom_form_collection">' . h(lang('Use as a collection')) . '</label>
                </div>
                <div class="form-text">' . h(lang('Its records become items that other forms\' records can point at. A form designed in the Page Design Studio can also give each field a kind there.')) . '</div>';
}

/**
 * The "Waits for a reply" switch of a custom form's settings, under Enable
 * Form: on when the form waits (pg_form_awaits_reply()), which before a
 * choice is the rule's answer by its fields. Not drawn on a content form
 * (the blog form, a collection), which waits for no reply, nor before the
 * 11.0.312 column is there. A hidden marker tells the save it was drawn.
 *
 * @param array $properties the form's custom_form_pages row
 * @param int   $page_id    the form's page, 0 for a new page
 * @param array $posted     what a refused save stored (pg_page_form_posted()):
 *                          the switch is drawn as it was set
 * @return string HTML
 */
function pg_page_form_awaits_reply_row($properties, $page_id, $posted = array())
{
    if (!function_exists('pg_cf_awaits_reply_ready') || !pg_cf_awaits_reply_ready()) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_reply.php');

    $page_id = (int) $page_id;
    $facts = ($page_id > 0) ? (pg_form_awaits_reply_facts(array($page_id))[$page_id] ?? null) : null;

    if ($facts === null) {
        $stored = pg_form_awaits_reply_stored($properties['awaits_reply'] ?? null);
        $facts = array('stored' => $stored, 'content' => false, 'waits' => pg_form_awaits_reply($stored, false, false));
    }

    if ($facts['content']) {
        return '';
    }

    $waits = pg_page_form_redraw_box($posted, 'custom_form_awaits_reply', $facts['waits'], 'custom_form_awaits_reply_shown');

    return '
                <input type="hidden" name="custom_form_awaits_reply_shown" value="1" />
                <div class="form-field mt-3">
                    <div class="switch"><input type="checkbox" role="switch" id="custom_form_awaits_reply" name="custom_form_awaits_reply" value="1"' . ($waits ? ' checked="checked"' : '') . ' aria-describedby="custom_form_awaits_reply_help" /></div>
                    <label for="custom_form_awaits_reply">' . h(lang('Waits for a reply')) . '</label>
                </div>
                <div class="form-text" id="custom_form_awaits_reply_help">' . h(lang('Submissions count as not answered until someone replies.')) . '</div>';
}

/**
 * The awaits_reply a posted "Waits for a reply" switch stores
 * (pg_form_awaits_reply_choice()): a form that never chose, saved with the
 * switch where its fields put it, stays not chosen.
 *
 * @param mixed $posted  the switch as posted ('1' on, else off)
 * @param int   $page_id
 * @return int 0, 1 or 2
 */
function pg_page_form_awaits_reply_value($posted, $page_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_reply.php');

    $page_id = (int) $page_id;
    $facts = ($page_id > 0) ? (pg_form_awaits_reply_facts(array($page_id))[$page_id] ?? null) : null;

    return pg_form_awaits_reply_choice($facts ? $facts['stored'] : 2, (string) $posted === '1', $facts ? $facts['text_area'] : false);
}

/**
 * The share_image_field_id a posted choice stores: the id of a file field of
 * the form on $page_id, 0 for anything else (the RSS media field).
 *
 * @param mixed $posted  The posted field id
 * @param int   $page_id
 * @return int
 */
function pg_page_form_share_image_value($posted, $page_id)
{
    $posted = (int) $posted;

    if (($posted <= 0) || ((int) $page_id <= 0)) {
        return 0;
    }

    return (int) db_value(
        "SELECT id FROM form_fields
        WHERE (id = '" . $posted . "') AND (page_id = '" . (int) $page_id . "') AND (type = 'file upload')
        LIMIT 1");
}

/**
 * The words a button prints while its label on the page form is empty, for the
 * box's placeholder: the site's own language, not the panel's. The box itself
 * stays empty, so a save stores no label and each site language keeps its own.
 *
 * @param string $button     update, checkout, add or sign_up
 * @param string $cart_label the page's word for the cart, for update
 * @return string plain text
 */
function pg_page_form_button_label_shown($button, $cart_label = '')
{
    return pg_site_lang(function () use ($button, $cart_label) {
        switch ($button) {
            case 'update':
                return ((string) $cart_label !== '') ? lang(array('string' => 'Update {var:1}', 'vars' => (string) $cart_label)) : lang('Update Cart');

            case 'checkout':
                return lang('Checkout');

            case 'add':
                return lang('Continue');

            default:
                return lang('Sign Up');
        }
    });
}

function pg_page_form_new_page_properties()
{
    $order_receipt_email = array(
        'order_receipt_email' => '1',
        'order_receipt_email_subject' => lang('Order Receipt') . ' #',
        'order_receipt_email_format' => 'plain_text',
        'order_receipt_email_header' => lang('Order Receipt'),
    );

    return array(
        'custom form' => array(
            'submitter_email_format' => 'plain_text',
            'administrator_email_format' => 'plain_text',
            'confirmation_type' => 'message',
            'return_type' => 'custom_form',
        ),
        // The three viewer filters start on, which the form reads from a
        // viewer filter that is switched off.
        'form list view' => array(
            'viewer_filter' => '0',
        ),
        'form view directory' => array(
            'summary' => '1',
            'subject_heading' => lang('Subject'),
        ),
        'catalog' => array(
            'number_of_featured_items' => '0',
            'number_of_new_items' => '0',
        ),
        'express order' => array(
            'product_description_type' => 'full_description',
        ) + $order_receipt_email,
        'shopping cart' => array(
            'product_description_type' => 'full_description',
        ),
        'shipping method' => array(
            'product_description_type' => 'full_description',
        ),
        'order preview' => array(
            'product_description_type' => 'full_description',
        ) + $order_receipt_email,
        'order receipt' => array(
            'product_description_type' => 'full_description',
        ),
    );
}

/**
 * The per-type options of a submitted page form, in the shape
 * create_or_update_page_type_record() takes.
 *
 * Only what the form says is read here. Fields a basic user may not be
 * allowed to set (a custom form's contact group and private folder, the
 * custom form behind a form list or item view) come back as submitted, and
 * the offer of a custom form is left out: the create and the edit screens
 * check those against different things (nothing, or the stored value) and
 * fill them in themselves.
 *
 * @param string     $page_type
 * @param int        $page_id
 * @param array|null $source  The submitted fields, $_POST when null; the
 *                            screens pass the copy a refused save stored
 *                            (pg_page_form_posted()) to draw the form again
 * @return array  Empty for a type that has no properties table
 */
function pg_page_form_type_properties_from_post($page_type, $page_id, $source = null)
{
    if ($source === null) {
        $source = $_POST;
    }

    // An unticked check box is not posted at all; it is stored as 0.
    $field = function ($name, $default = '') use ($source) {
        return $source[$name] ?? $default;
    };

    $hooks = (defined('PHP_REGIONS') and PHP_REGIONS === true) && (USER_ROLE < 2);

    // A product description type that was not posted falls back to the one
    // a new page starts with.
    $description_type = function ($prefix) use ($field) {
        return $field($prefix . '_product_description_type', 'full_description');
    };

    // A count box emptied or set below 1 saves the default the form shows:
    // the INT UNSIGNED column would store 0, which the site reads as none.
    $count = function ($name, $default) use ($field) {
        $value = $field($name);

        return ((int) $value < 1) ? $default : $value;
    };

    $properties = array();

    switch ($page_type) {
        case 'email a friend':
            $properties = array(
                'page_id' => $page_id,
                'submit_button_label' => $field('email_a_friend_submit_button_label'),
                'next_page_id' => $field('email_a_friend_next_page_id')
            );

            break;

        case 'folder view':
            $properties = array(
                'page_id' => $page_id,
                'pages' => $field('folder_view_pages', 0),
                'files' => $field('folder_view_files', 0)
            );

            break;

        case 'photo gallery':
            $properties = array(
                'page_id' => $page_id,
                'number_of_columns' => $count('photo_gallery_number_of_columns', 4),
                'thumbnail_max_size' => $field('photo_gallery_thumbnail_max_size')
            );

            break;

        case 'search results':
            $properties = array(
                'page_id' => $page_id,
                'search_folder_id' => $field('search_results_search_folder_id'),
                'search_catalog_items' => $field('search_results_search_catalog_items', 0),
                'product_group_id' => $field('search_results_product_group_id'),
                'catalog_detail_page_id' => $field('search_results_catalog_detail_page_id')
            );

            break;

        case 'update address book':
            $properties = array(
                'page_id' => $page_id,
                'address_type' => $field('update_address_book_address_type', 0),
                'address_type_page_id' => $field('update_address_book_address_type_page_id')
            );

            break;

        case 'custom form':
            $properties = array(
                'page_id' => $page_id,
                'form_name' => $field('custom_form_form_name'),
                'enabled' => $field('custom_form_enabled', 0),
                'quiz' => $field('custom_form_quiz', 0),
                'quiz_pass_percentage' => $field('custom_form_quiz_pass_percentage'),
                'label_column_width' => $field('custom_form_label_column_width'),
                'watcher_page_id' => $field('custom_form_watcher_page_id'),
                'save' => $field('custom_form_save', 0),
                'submit_button_label' => $field('custom_form_submit_button_label'),
                'auto_registration' => $field('custom_form_auto_registration', 0),
                'submitter_email' => $field('custom_form_submitter_email', 0),
                'submitter_email_from_email_address' => $field('custom_form_submitter_email_from_email_address'),
                'submitter_email_subject' => $field('custom_form_submitter_email_subject'),
                'submitter_email_format' => $field('custom_form_submitter_email_format'),
                'submitter_email_body' => $field('custom_form_submitter_email_body'),
                'submitter_email_page_id' => $field('custom_form_submitter_email_page_id'),
                'administrator_email' => $field('custom_form_administrator_email', 0),
                'administrator_email_to_email_address' => $field('custom_form_administrator_email_to_email_address'),
                'administrator_email_bcc_email_address' => $field('custom_form_administrator_email_bcc_email_address'),
                'administrator_email_subject' => $field('custom_form_administrator_email_subject'),
                'administrator_email_format' => $field('custom_form_administrator_email_format'),
                'administrator_email_body' => $field('custom_form_administrator_email_body'),
                'administrator_email_page_id' => $field('custom_form_administrator_email_page_id'),
                'contact_group_id' => $field('custom_form_contact_group_id'),
                'membership' => $field('custom_form_membership', 0),
                'membership_days' => $field('custom_form_membership_days'),
                'membership_start_page_id' => $field('custom_form_membership_start_page_id'),
                'private' => $field('custom_form_private', 0),
                'private_folder_id' => $field('custom_form_private_folder_id'),
                'private_days' => $field('custom_form_private_days'),
                'private_start_page_id' => $field('custom_form_private_start_page_id'),
                'confirmation_type' => $field('custom_form_confirmation_type'),
                'confirmation_message' => prepare_rich_text_editor_content_for_input($field('custom_form_confirmation_message')),
                'confirmation_page_id' => $field('custom_form_confirmation_page_id'),
                'confirmation_alternative_page' => $field('custom_form_confirmation_alternative_page', 0),
                'confirmation_alternative_page_contact_group_id' => $field('custom_form_confirmation_alternative_page_contact_group_id'),
                'confirmation_alternative_page_id' => $field('custom_form_confirmation_alternative_page_id'),
                'return_type' => $field('custom_form_return_type'),
                'return_message' => prepare_rich_text_editor_content_for_input($field('custom_form_return_message')),
                'return_page_id' => $field('custom_form_return_page_id'),
                'return_alternative_page' => $field('custom_form_return_alternative_page', 0),
                'return_alternative_page_contact_group_id' => $field('custom_form_return_alternative_page_contact_group_id'),
                'return_alternative_page_id' => $field('custom_form_return_alternative_page_id'),
                'pretty_urls' => $field('custom_form_pretty_urls', 0)
            );

            // Written only once the 11.0.53 column is there: every key here
            // becomes a column of the save query.
            if (pg_blogposting_author_setting_ready()) {
                $properties['schema_author'] = pg_blogposting_author_setting_value($field('custom_form_schema_author'), $field('custom_form_schema_author_field_id'));
            }

            if (pg_record_schema_type_setting_ready()) {
                $properties['schema_type'] = pg_record_schema_type($field('custom_form_schema_type'));
            }

            if (pg_record_share_image_setting_ready()) {
                $properties['share_image_field_id'] = pg_page_form_share_image_value($field('custom_form_share_image_field_id'), $page_id);
            }

            if ($hooks) {
                $properties['hook_code'] = $field('custom_form_hook_code');
            }

            // Written only once the 11.0.27 column is there: every key here
            // becomes a column of the save query.
            if (pg_fs_ready()) {
                $properties['double_opt_in'] = $field('custom_form_double_opt_in', 0) ? 1 : 0;
            }

            // Written only once the 11.0.43 column is there, and only from a
            // screen that drew the switch: another save of the page (the
            // list's type change) keeps what the form holds.
            if (($field('custom_form_collection_shown', '') === '1') && function_exists('pg_coll_ready') && pg_coll_ready()) {
                $properties['collection'] = $field('custom_form_collection', 0) ? 1 : 0;
            }

            // Written only once the 11.0.312 column is there, and only from a
            // screen that drew the switch (not on a content form).
            if (($field('custom_form_awaits_reply_shown', '') === '1') && function_exists('pg_cf_awaits_reply_ready') && pg_cf_awaits_reply_ready()) {
                $properties['awaits_reply'] = pg_page_form_awaits_reply_value($field('custom_form_awaits_reply', 0), $page_id);
            }

            break;

        case 'custom form confirmation':
            $properties = array(
                'page_id' => $page_id,
                'continue_button_label' => $field('custom_form_confirmation_continue_button_label'),
                'next_page_id' => $field('custom_form_confirmation_next_page_id')
            );

            break;

        case 'form list view':
            $properties = array(
                'page_id' => $page_id,
                'custom_form_page_id' => $field('form_list_view_custom_form_page_id'),
                'form_item_view_page_id' => $field('form_list_view_form_item_view_page_id'),
                'viewer_filter' => $field('form_list_view_viewer_filter', 0),
                'viewer_filter_submitter' => $field('form_list_view_viewer_filter_submitter', 0),
                'viewer_filter_watcher' => $field('form_list_view_viewer_filter_watcher', 0),
                'viewer_filter_editor' => $field('form_list_view_viewer_filter_editor', 0)
            );

            break;

        case 'form item view':
            $properties = array(
                'page_id' => $page_id,
                'custom_form_page_id' => $field('form_item_view_custom_form_page_id'),
                'submitter_security' => $field('form_item_view_submitter_security', 0),
                'submitted_form_editable_by_registered_user' => $field('form_item_view_submitted_form_editable_by_registered_user', 0),
                'submitted_form_editable_by_submitter' => $field('form_item_view_submitted_form_editable_by_submitter', 0)
            );

            if ($hooks) {
                $properties['hook_code'] = $field('form_item_view_hook_code');
            }

            break;

        case 'form view directory':
            $form_list_view_heading = $field('form_view_directory_form_list_view_heading');
            $subject_heading = $field('form_view_directory_subject_heading');
            $number_of_submitted_forms_heading = $field('form_view_directory_number_of_submitted_forms_heading');

            // if the form list view heading is blank, then set it to the default value
            if ($form_list_view_heading == '') {
                $form_list_view_heading = lang('Forum');
            }

            // if the subject heading is blank, then set it to the default value
            if ($subject_heading == '') {
                $subject_heading = 'Subject';
            }

            // if the number of submitted forms heading is blank, then set it to the default value
            if ($number_of_submitted_forms_heading == '') {
                $number_of_submitted_forms_heading = lang('Forms');
            }

            $properties = array(
                'page_id' => $page_id,
                'summary' => $field('form_view_directory_summary', 0),
                'summary_days' => $count('form_view_directory_summary_days', 30),
                'summary_maximum_number_of_results' => $count('form_view_directory_summary_maximum_number_of_results', 5),
                'form_list_view_heading' => $form_list_view_heading,
                'subject_heading' => $subject_heading,
                'number_of_submitted_forms_heading' => $number_of_submitted_forms_heading
            );

            break;

        case 'calendar view':
            $properties = array(
                'page_id' => $page_id,
                'default_view' => $field('calendar_view_default_view'),
                'number_of_upcoming_events' => $field('calendar_view_number_of_upcoming_events'),
                'calendar_event_view_page_id' => $field('calendar_view_calendar_event_view_page_id')
            );

            break;

        case 'calendar event view':
            $properties = array(
                'page_id' => $page_id,
                'notes' => $field('calendar_event_view_notes', 0),
                'back_button_label' => $field('calendar_event_view_back_button_label')
            );

            break;

        case 'catalog':
            // if number_of_columns is less than 1, then set number_of_columns to 1
            if ($field('catalog_number_of_columns') < 1) {
                $catalog_number_of_columns = 1;

            // else number_of_columns is not less than 1, so set number_of_columns to what user entered
            } else {
                $catalog_number_of_columns = $field('catalog_number_of_columns');
            }

            $properties = array(
                'page_id' => $page_id,
                'product_group_id' => $field('catalog_product_group_id'),
                'menu' => $field('catalog_menu', 0),
                'search' => $field('catalog_search', 0),
                'number_of_featured_items' => $field('catalog_number_of_featured_items'),
                'number_of_new_items' => $field('catalog_number_of_new_items'),
                'number_of_columns' => $catalog_number_of_columns,
                'image_width' => $field('catalog_image_width'),
                'image_height' => $field('catalog_image_height'),
                'back_button_label' => $field('catalog_back_button_label'),
                'catalog_detail_page_id' => $field('catalog_catalog_detail_page_id')
            );

            break;

        case 'catalog detail':
            $properties = array(
                'page_id' => $page_id,
                'allow_customer_to_add_product_to_order' => $field('catalog_detail_allow_customer_to_add_product_to_order', 0),
                'add_button_label' => $field('catalog_detail_add_button_label'),
                'next_page_id' => $field('catalog_detail_next_page_id'),
                'back_button_label' => $field('catalog_detail_back_button_label')
            );

            break;

        case 'express order':
            $properties = array(
                'page_id' => $page_id,
                'shopping_cart_label' => $field('express_order_shopping_cart_label'),
                'quick_add_label' => $field('express_order_quick_add_label'),
                'quick_add_product_group_id' => $field('express_order_quick_add_product_group_id'),
                'product_description_type' => $description_type('express_order'),
                'shipping_form' => $field('express_order_shipping_form', 0),
                'special_offer_code_label' => $field('express_order_special_offer_code_label'),
                'special_offer_code_message' => $field('express_order_special_offer_code_message'),
                'custom_field_1_label' => $field('express_order_custom_field_1_label'),
                'custom_field_1_required' => $field('express_order_custom_field_1_required', 0),
                'custom_field_2_label' => $field('express_order_custom_field_2_label'),
                'custom_field_2_required' => $field('express_order_custom_field_2_required', 0),
                'po_number' => $field('express_order_po_number', 0),
                'form' => $field('express_order_form', 0),
                'form_name' => $field('express_order_form_name'),
                'form_label_column_width' => $field('express_order_form_label_column_width'),
                'card_verification_number_page_id' => $field('express_order_card_verification_number_page_id'),
                'terms_page_id' => $field('express_order_terms_page_id'),
                'update_button_label' => $field('express_order_update_button_label'),
                'purchase_now_button_label' => $field('express_order_purchase_now_button_label'),
                'auto_registration' => $field('express_order_auto_registration', 0),
                'order_receipt_email' => $field('express_order_order_receipt_email', 0),
                'order_receipt_email_subject' => $field('express_order_order_receipt_email_subject'),
                'order_receipt_email_format' => $field('express_order_order_receipt_email_format'),
                'order_receipt_email_header' => $field('express_order_order_receipt_email_header'),
                'order_receipt_email_footer' => $field('express_order_order_receipt_email_footer'),
                'order_receipt_email_page_id' => $field('express_order_order_receipt_email_page_id'),
                'next_page_id' => $field('express_order_next_page_id')
            );

            // if online payments is on, then update the offline payment properties.
            if (ECOMMERCE_OFFLINE_PAYMENT == TRUE) {
                $properties['offline_payment_always_allowed'] = $field('express_order_offline_payment_always_allowed', 0);
                $properties['offline_payment_label'] = $field('express_order_offline_payment_label');
            }

            if ($hooks) {
                $properties['pre_save_hook_code'] = $field('express_order_pre_save_hook_code');
                $properties['post_save_hook_code'] = $field('express_order_post_save_hook_code');
            }

            break;

        case 'order form':
            $properties = array(
                'page_id' => $page_id,
                'product_group_id' => $field('order_form_product_group_id'),
                'product_layout' => $field('order_form_product_layout'),
                'add_button_label' => $field('order_form_add_button_label'),
                'add_button_next_page_id' => $field('order_form_add_button_next_page_id'),
                'skip_button_label' => $field('order_form_skip_button_label'),
                'skip_button_next_page_id' => $field('order_form_skip_button_next_page_id')
            );

            break;

        case 'shopping cart':
            $properties = array(
                'page_id' => $page_id,
                'shopping_cart_label' => $field('shopping_cart_shopping_cart_label'),
                'quick_add_label' => $field('shopping_cart_quick_add_label'),
                'quick_add_product_group_id' => $field('shopping_cart_quick_add_product_group_id'),
                'product_description_type' => $description_type('shopping_cart'),
                'special_offer_code_label' => $field('shopping_cart_special_offer_code_label'),
                'special_offer_code_message' => $field('shopping_cart_special_offer_code_message'),
                'update_button_label' => $field('shopping_cart_update_button_label'),
                'checkout_button_label' => $field('shopping_cart_checkout_button_label'),
                'next_page_id_with_shipping' => $field('shopping_cart_next_page_id_with_shipping'),
                'next_page_id_without_shipping' => $field('shopping_cart_next_page_id_without_shipping')
            );

            if ($hooks) {
                $properties['hook_code'] = $field('shopping_cart_hook_code');
            }

            break;

        case 'shipping address and arrival':
            $properties = array(
                'page_id' => $page_id,
                'address_type' => $field('shipping_address_and_arrival_address_type', 0),
                'address_type_page_id' => $field('shipping_address_and_arrival_address_type_page_id'),
                'form' => $field('shipping_address_and_arrival_form', 0),
                'form_name' => $field('shipping_address_and_arrival_form_name'),
                'form_label_column_width' => $field('shipping_address_and_arrival_form_label_column_width'),
                'submit_button_label' => $field('shipping_address_and_arrival_submit_button_label'),
                'next_page_id' => $field('shipping_address_and_arrival_next_page_id')
            );

            break;

        case 'shipping method':
            $properties = array(
                'page_id' => $page_id,
                'product_description_type' => $description_type('shipping_method'),
                'submit_button_label' => $field('shipping_method_submit_button_label'),
                'next_page_id' => $field('shipping_method_next_page_id')
            );

            break;

        case 'billing information':
            $properties = array(
                'page_id' => $page_id,
                'custom_field_1_label' => $field('billing_information_custom_field_1_label'),
                'custom_field_1_required' => $field('billing_information_custom_field_1_required', 0),
                'custom_field_2_label' => $field('billing_information_custom_field_2_label'),
                'custom_field_2_required' => $field('billing_information_custom_field_2_required', 0),
                'po_number' => $field('billing_information_po_number', 0),
                'form' => $field('billing_information_form', 0),
                'form_name' => $field('billing_information_form_name'),
                'form_label_column_width' => $field('billing_information_form_label_column_width'),
                'submit_button_label' => $field('billing_information_submit_button_label'),
                'next_page_id' => $field('billing_information_next_page_id')
            );

            break;

        case 'order preview':
            $properties = array(
                'page_id' => $page_id,
                'product_description_type' => $description_type('order_preview'),
                'card_verification_number_page_id' => $field('order_preview_card_verification_number_page_id'),
                'terms_page_id' => $field('order_preview_terms_page_id'),
                'submit_button_label' => $field('order_preview_submit_button_label'),
                'auto_registration' => $field('order_preview_auto_registration', 0),
                'order_receipt_email' => $field('order_preview_order_receipt_email', 0),
                'order_receipt_email_subject' => $field('order_preview_order_receipt_email_subject'),
                'order_receipt_email_format' => $field('order_preview_order_receipt_email_format'),
                'order_receipt_email_header' => $field('order_preview_order_receipt_email_header'),
                'order_receipt_email_footer' => $field('order_preview_order_receipt_email_footer'),
                'order_receipt_email_page_id' => $field('order_preview_order_receipt_email_page_id'),
                'next_page_id' => $field('order_preview_next_page_id')
            );

            // if online payments is on, then update the offline payment properties.
            if (ECOMMERCE_OFFLINE_PAYMENT == TRUE) {
                $properties['offline_payment_always_allowed'] = $field('order_preview_offline_payment_always_allowed', 0);
                $properties['offline_payment_label'] = $field('order_preview_offline_payment_label');
            }

            if ($hooks) {
                $properties['pre_save_hook_code'] = $field('order_preview_pre_save_hook_code');
                $properties['post_save_hook_code'] = $field('order_preview_post_save_hook_code');
            }

            break;

        case 'order receipt':
            $properties = array(
                'page_id' => $page_id,
                'product_description_type' => $description_type('order_receipt')
            );

            break;

        case 'affiliate sign up form':
            $properties = array(
                'page_id' => $page_id,
                'terms_page_id' => $field('affiliate_sign_up_form_terms_page_id'),
                'submit_button_label' => $field('affiliate_sign_up_form_submit_button_label'),
                'next_page_id' => $field('affiliate_sign_up_form_next_page_id')
            );

            break;
    }

    return $properties;
}

/**
 * The form list views an editor may link to a form view directory: those
 * outside an archived folder, in a folder a basic user may edit, whose custom
 * form has fields. The drawing and the save both read this list, so a save
 * changes only the links the screen offered.
 *
 * @param array $user  The signed-in user (validate_user())
 * @return array  Rows with page_id, page_name, folder_id, custom_form_page_id
 *                and form_fields (id, name), by name
 */
function pg_page_form_offered_form_list_views($user)
{
    $folders_that_user_has_access_to = array();
    $judged = array();

    if ($user['role'] == 3) {
        $folders_that_user_has_access_to = get_folders_that_user_has_access_to($user['id']);
        $judged = pg_page_draft_judged_folders();
    }

    $form_list_views = db_items(
        "SELECT
            page.page_id,
            page.page_name,
            page.page_folder as folder_id,
            form_list_view_pages.custom_form_page_id
        FROM page
        LEFT JOIN form_list_view_pages ON
            (page.page_id = form_list_view_pages.page_id)
            AND (form_list_view_pages.collection = 'a')
        LEFT JOIN folder ON page.page_folder = folder.folder_id
        WHERE
            (page.page_type = 'form list view')
            AND (folder.folder_archived = '0')
        ORDER BY page.page_name ASC");

    $form_fields = array();

    foreach (db_items("SELECT id, name, page_id FROM form_fields ORDER BY page_id ASC, sort_order ASC") as $form_field) {
        $form_fields[$form_field['page_id']][] = $form_field;
    }

    $offered = array();

    foreach ($form_list_views as $form_list_view) {
        if ((check_folder_access_in_array($judged[(int) $form_list_view['page_id']] ?? $form_list_view['folder_id'], $folders_that_user_has_access_to) == true) && (isset($form_fields[$form_list_view['custom_form_page_id']]) == true)) {
            $form_list_view['form_fields'] = $form_fields[$form_list_view['custom_form_page_id']];
            $offered[] = $form_list_view;
        }
    }

    return $offered;
}

/**
 * What a save does to a page's links: it removes a stored link only when the
 * screen offered it and the box was left unticked, adds a ticked one not yet
 * stored and updates a ticked one already stored. A stored link the screen
 * did not offer (a calendar the user has no access to, a form list view in an
 * archived folder or out of the user's folders) is left untouched.
 *
 * @param array $stored   Ids linked now
 * @param array $offered  Ids the screen drew a box for
 * @param array $ticked   Ids posted as ticked
 * @return array  'remove', 'add' and 'update' lists of ids as strings
 */
function pg_page_form_link_changes(array $stored, array $offered, array $ticked)
{
    $strings = function (array $ids) {
        return array_values(array_unique(array_map('strval', $ids)));
    };

    $stored = $strings($stored);
    $offered = $strings($offered);
    $ticked = array_values(array_intersect($strings($ticked), $offered));

    return array(
        'remove' => array_values(array_diff(array_intersect($stored, $offered), $ticked)),
        'add' => array_values(array_diff($ticked, $stored)),
        'update' => array_values(array_intersect($ticked, $stored)),
    );
}

/**
 * The records a page type keeps outside its own table: the site search tag
 * cloud of a search results page, and the form list views or calendars a
 * directory or calendar page shows. Only the links the screen offered the
 * user are changed (pg_page_form_link_changes()); the others stay. Called
 * before the type's own row is written: the tag cloud compares the posted
 * catalog search with the stored one.
 *
 * @param string $page_type
 * @param int    $page_id
 * @param array  $user        The signed-in user (validate_user())
 * @param array  $properties  The row the caller is about to write for the type
 */
function pg_page_form_save_type_links($page_type, $page_id, $user, $properties)
{
    switch ($page_type) {
        case 'custom form':
            // The form's WhatsApp message to its sender (includes/fn/whatsapp_forms.php),
            // checked before by pg_whatsapp_form_errors().
            pg_whatsapp_form_save($page_id, $_POST, USER_ID);
            // The support request it opens (includes/fn/support_forms.php),
            // checked before by pg_support_form_errors().
            pg_support_form_save($page_id, $_POST, USER_ID);
            // "Waits for a reply" follows the form name: the choice this save
            // writes (in $properties only when the screen drew the switch)
            // goes to the other pages its form widget shares the name with. A
            // page without a form row is only now becoming a form.
            if (isset($properties['awaits_reply'])) {
                $share = array_diff(pg_cf_page_form_share_pages($page_id), array((int) $page_id));

                if ($share && db_value("SELECT COUNT(*) FROM custom_form_pages WHERE page_id = '" . (int) $page_id . "'")) {
                    pg_cf_awaits_reply_spread_write($properties['awaits_reply'], $share);
                }
            }

            // So does a changed form name.
            if (isset($properties['form_name'])) {
                pg_cf_page_form_name_spread($page_id, $properties['form_name']);
            }

            break;

        case 'search results':
            // An unchecked box must arrive as 0: the helper tests it with == 0,
            // which an empty string no longer passes.
            update_tag_cloud_keywords_for_search_results_page_type($page_id, $_POST['search_results_search_catalog_items'] ?? 0, $_POST['search_results_product_group_id'] ?? '');

            break;

        case 'form view directory':
            $offered = array();
            $ticked = array();

            foreach (pg_page_form_offered_form_list_views($user) as $form_list_view) {
                $offered[] = $form_list_view['page_id'];

                if (($_POST['form_view_directory_form_list_view_' . $form_list_view['page_id']] ?? '') == 1) {
                    $ticked[] = $form_list_view['page_id'];
                }
            }

            $stored = array();
            $result = db_q("SELECT form_list_view_page_id FROM form_view_directories_form_list_views_xref WHERE form_view_directory_page_id = ?", array((string) $page_id)) or output_error('Query failed.');

            while ($row = mysqli_fetch_assoc($result)) {
                $stored[] = $row['form_list_view_page_id'];
            }

            $changes = pg_page_form_link_changes($stored, $offered, $ticked);

            foreach ($changes['remove'] as $form_list_view_page_id) {
                db_q("DELETE FROM form_view_directories_form_list_views_xref WHERE (form_view_directory_page_id = ?) AND (form_list_view_page_id = ?)", array((string) $page_id, $form_list_view_page_id)) or output_error('Query failed.');
            }

            foreach ($changes['add'] as $form_list_view_page_id) {
                $prefix = 'form_view_directory_form_list_view_' . $form_list_view_page_id;

                db_q(
                    "INSERT INTO form_view_directories_form_list_views_xref (
                        form_view_directory_page_id,
                        form_list_view_page_id,
                        form_list_view_name,
                        subject_form_field_id)
                    VALUES (?, ?, ?, ?)",
                    array((string) $page_id, $form_list_view_page_id, (string) ($_POST[$prefix . '_name'] ?? ''), (string) ($_POST[$prefix . '_subject_form_field_id'] ?? ''))) or output_error('Query failed.');
            }

            foreach ($changes['update'] as $form_list_view_page_id) {
                $prefix = 'form_view_directory_form_list_view_' . $form_list_view_page_id;

                db_q(
                    "UPDATE form_view_directories_form_list_views_xref
                    SET
                        form_list_view_name = ?,
                        subject_form_field_id = ?
                    WHERE
                        (form_view_directory_page_id = ?)
                        AND (form_list_view_page_id = ?)",
                    array((string) ($_POST[$prefix . '_name'] ?? ''), (string) ($_POST[$prefix . '_subject_form_field_id'] ?? ''), (string) $page_id, $form_list_view_page_id)) or output_error('Query failed.');
            }

            break;

        case 'calendar view':
        case 'calendar event view':
            if ($page_type == 'calendar view') {
                $table = 'calendar_views_calendars_xref';
                $prefix = 'calendar_view_calendar_';
            } else {
                $table = 'calendar_event_views_calendars_xref';
                $prefix = 'calendar_event_view_calendar_';
            }

            $offered = array();
            $ticked = array();

            foreach (db_items("SELECT id, name FROM calendars ORDER BY name") as $calendar) {
                if (validate_calendar_access($calendar['id']) == true) {
                    $offered[] = $calendar['id'];

                    if ($_POST[$prefix . $calendar['id']] ?? '') {
                        $ticked[] = $calendar['id'];
                    }
                }
            }

            $stored = array();
            $result = db_q("SELECT calendar_id FROM $table WHERE page_id = ?", array((string) $page_id)) or output_error('Query failed.');

            while ($row = mysqli_fetch_assoc($result)) {
                $stored[] = $row['calendar_id'];
            }

            $changes = pg_page_form_link_changes($stored, $offered, $ticked);

            foreach ($changes['remove'] as $calendar_id) {
                db_q("DELETE FROM $table WHERE (page_id = ?) AND (calendar_id = ?)", array((string) $page_id, $calendar_id)) or output_error('Query failed.');
            }

            foreach ($changes['add'] as $calendar_id) {
                db_q("INSERT INTO $table (page_id, calendar_id) VALUES (?, ?)", array((string) $page_id, $calendar_id)) or output_error('Query failed.');
            }

            break;
    }
}

/**
 * The name a page is saved under, as both screens clean it: spaces,
 * ampersands, question marks, percent signs, plus signs and control
 * characters become
 * underscores, leading slashes or backslashes are dropped (a name of
 * nothing else is refused as blank) and a "." or ".." path part, which a
 * browser resolves away, becomes underscores. The name is the page's address: IIS decodes the path before
 * PHP reads it, so a "?" (sent as %3F) cut the name at the router as the
 * start of the query string, and IIS request filtering (allowDoubleEscaping
 * off, its default) answers a path holding "+" or a "%" followed by two hex
 * digits with its own 404.11 before PHP runs. Catalog and catalog detail
 * pages take part of their address from the item after the page name, so
 * their name may not hold a forward slash. A name longer than the page_name
 * column (100 characters) is refused: the session is not strict, so the
 * column would cut it and the page could end up with the name of another
 * page.
 *
 * @param string $name       The trimmed posted name
 * @param string $page_type  The type the page is saved as
 * @return array  'name' the cleaned name, 'error' a message or '',
 *                'too_long' whether the error is the length
 */
function pg_page_form_clean_name($name, $page_type)
{
    $error = '';
    $too_long = false;
    $name = (string) $name;

    // A leading "/" or "\" makes the address "//name", which a browser reads
    // as another host, so every link to the page would leave the site.
    $cleaned = ltrim($name, '/\\');

    // A browser resolves "." and ".." path parts before it asks for the
    // address ("a/../b" is requested as "/b"), so such a part becomes
    // underscores.
    $cleaned = implode('/', array_map(function ($part) {
        return (($part === '.') || ($part === '..')) ? str_repeat('_', strlen($part)) : $part;
    }, explode('/', $cleaned)));

    if ((($page_type == 'catalog') || ($page_type == 'catalog detail')) && (mb_strpos($name, '/') !== false)) {
        $error = lang('The page name for catalog and catalog detail pages cannot contain forward slashes. Please type in a new name for the page.');
    } elseif (mb_strlen((string) $name, 'UTF-8') > 100) {
        $too_long = true;
        $error = lang(array('string' => 'The page name can be at most {var:1} characters long.', 'vars' => array(100)));
    } elseif ($cleaned === '') {
        $error = lang('The page must have a name. Please type in a name for the page.');
    }

    return array(
        // Control characters as well: the address cannot carry them.
        'name' => preg_replace('/[\x00-\x1F\x7F]/', '_', str_replace(array(' ', '&', '?', '%', '+'), '_', $cleaned)),
        'error' => $error,
        'too_long' => $too_long,
    );
}

/**
 * The name mass_edit.php saves a page under, by the rules the page screens
 * apply: trimmed and cleaned (pg_page_form_clean_name()). Null when the
 * page screens would refuse it: blank once trimmed, or a forward slash in a
 * catalog or catalog detail page name. Pure.
 *
 * @param mixed  $name      The posted or replaced name
 * @param string $page_type The page's type
 * @return string|null
 */
function pg_page_form_bulk_name($name, $page_type)
{
    if (!is_scalar($name)) {
        return null;
    }

    $name = trim((string) $name);

    if ($name === '') {
        return null;
    }

    $clean = pg_page_form_clean_name($name, (string) $page_type);

    // A name that is only too long is returned: mass_edit.php checks the
    // length itself and names the skipped page as too long.
    return (($clean['error'] === '') || $clean['too_long']) ? $clean['name'] : null;
}

/**
 * What Create Page and Edit Page say when check_name_availability() refuses
 * the name. A short link in the Recycle Bin keeps its name and is on no list,
 * so a plain "in use" would point nowhere: the short link form's message
 * names the bin instead. Pure.
 *
 * @param bool $short_link_binned Whether a short link in the Recycle Bin
 *                                holds the name
 * @return string
 */
function pg_page_form_name_taken_message($short_link_binned)
{
    if ($short_link_binned) {
        return lang('A short link in the Recycle Bin has this name: restore it, or delete it for good, in the File Manager.');
    }

    return lang('The page name that you entered is already in use. Please enter a different page name.');
}

/**
 * The message for a page name check_name_availability() refused, asking
 * whether a short link in the Recycle Bin holds it.
 *
 * @param string $name The cleaned page name
 * @return string
 */
function pg_page_form_name_taken_error($name)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/forms/short_link_form.php');

    return pg_page_form_name_taken_message(pg_short_link_form_name_binned($name, null));
}

/**
 * Marks the errors on the screen's liveform and sends the user back to the
 * form. Returns only when there is no error.
 *
 * @param liveform $liveform
 * @param array    $errors  Field name => message
 * @param string   $url     The form's address
 */
function pg_page_form_refuse($liveform, $errors, $url)
{
    if (!$errors) {
        return;
    }

    // The form comes back with what was typed (pg_page_form_posted()).
    $liveform->add_fields_to_session();

    foreach ($errors as $field => $error) {
        $liveform->mark_error($field, $error);
    }

    header('Location: ' . $url);
    exit();
}

/**
 * What a refused save stored with liveform::add_fields_to_session(), as
 * field => value, for the screen to draw in place of the defaults of a new
 * page or the stored page. Empty until a save is refused, and for the edit
 * screen when the stored copy belongs to another page.
 *
 * @param liveform $liveform
 * @param int|null $page_id  The page the edit screen draws, null on create
 * @return array
 */
function pg_page_form_posted($liveform, $page_id = null)
{
    if ($liveform->prefill()) {
        return array();
    }

    $posted = array();

    foreach (($_SESSION['software']['liveforms'][$liveform->form][$liveform->index] ?? array()) as $field => $entry) {
        if (is_array($entry) && array_key_exists('value', $entry)) {
            $posted[$field] = $entry['value'];
        }
    }

    if (($page_id !== null) && ((string) ($posted['id'] ?? '') !== (string) $page_id)) {
        return array();
    }

    return $posted;
}

/**
 * The values a screen draws its own fields with: the typed value of each
 * field a refused save stored, else the current one. A check box posted
 * unticked is missing from the stored copy and comes back as '0'; list only
 * the boxes the form printed.
 *
 * @param array $current      Field name => the value the screen would draw
 * @param array $posted       pg_page_form_posted()
 * @param array $check_boxes  The check box fields among $current
 * @return array  $current with the typed values
 */
function pg_page_form_redraw_fields($current, $posted, $check_boxes = array())
{
    if (!$posted) {
        return $current;
    }

    foreach ($current as $field => $value) {
        if (in_array($field, $check_boxes, true)) {
            $current[$field] = (array_key_exists($field, $posted) && !is_array($posted[$field])) ? (string) $posted[$field] : '0';
        } elseif (array_key_exists($field, $posted) && !is_array($posted[$field])) {
            $current[$field] = $posted[$field];
        }
    }

    return $current;
}

/**
 * A page form value as the "_was" fields carry it: a switch that is off, a
 * NULL or an empty value is '0'.
 *
 * @param mixed $value
 * @return string
 */
function pg_page_form_was_value($value)
{
    $value = is_scalar($value) ? (string) $value : '';

    return ($value === '') ? '0' : $value;
}

/**
 * The hidden "<field>_was" fields of Edit Page: the value each field had when
 * the screen opened, for pg_page_form_keep_unmoved(). A form drawn again after
 * a refused save carries the values it first opened with.
 *
 * @param array $opened  Field name => the stored value
 * @param array $posted  pg_page_form_posted()
 * @return string
 */
function pg_page_form_was_fields($opened, $posted)
{
    $output = '';

    foreach ($opened as $field => $value) {
        $output .= '<input type="hidden" name="' . h($field) . '_was" value="' . h((string) ($posted[$field . '_was'] ?? $value ?? '0')) . '" />';
    }

    return $output;
}

/**
 * Whether two values of a page form field are the same one. A browser posts
 * every line break as CRLF. An empty box and 0 are the same but for the
 * snippet length, where empty is no limit set and 0 is no snippet. The rich
 * text editor lays out the space between tags anew in a message nobody
 * touched. Pure.
 *
 * @param string $field
 * @param mixed  $one
 * @param mixed  $other
 * @return bool
 */
function pg_page_form_same_value($field, $one, $other)
{
    $one = str_replace("\r\n", "\n", is_scalar($one) ? (string) $one : '');
    $other = str_replace("\r\n", "\n", is_scalar($other) ? (string) $other : '');

    if ($field === 'max_snippet') {
        return $one === $other;
    }

    if (in_array($field, array('custom_form_confirmation_message', 'custom_form_return_message'), true)) {
        $one = trim((string) preg_replace('/>\s+</', '><', $one));
        $other = trim((string) preg_replace('/>\s+</', '><', $other));
    }

    return pg_page_form_was_value($one) === pg_page_form_was_value($other);
}

/**
 * Whether a posted field still has the value the screen opened with. False
 * for a form without the "_was" field, which one opened before it existed is.
 *
 * @param array  $post   The posted form
 * @param string $field
 * @return bool
 */
function pg_page_form_unmoved($post, $field)
{
    $was = $post[$field . '_was'] ?? null;
    $value = $post[$field] ?? '';

    if (!is_scalar($was) || !is_scalar($value)) {
        return false;
    }

    return pg_page_form_same_value($field, $value, $was);
}

/**
 * The posted page form with every field nobody changed on the screen set to
 * what is stored now. The form posts all it was opened with, so a save of a
 * new title moved a page back out of the private folder a colleague had moved
 * it to meanwhile. A field changed on the screen is written as posted, and so
 * is one that is stored as posted. Pure.
 *
 * @param array $post    The posted form
 * @param array $stored  Field name => the value stored now
 * @return array
 */
function pg_page_form_keep_unmoved($post, $stored)
{
    foreach ($stored as $field => $value) {
        if (pg_page_form_unmoved($post, $field) && !pg_page_form_same_value($field, $post[$field] ?? '', $value)) {
            $post[$field] = (string) ($value ?? '0');
        }
    }

    return $post;
}

/**
 * Whether a save keeps the page's type and settings because the type was
 * changed while the form was open: nobody touched the type on the screen, and
 * the page has another one now. The posted settings belong to the old type.
 * Pure.
 *
 * @param array  $post
 * @param string $stored  The page's type now
 * @return bool
 */
function pg_page_form_type_moved($post, $stored)
{
    return pg_page_form_unmoved($post, 'type') && ((string) ($post['type'] ?? '') !== (string) $stored);
}

/**
 * The page's own texts, comment settings and robots directives as Edit Page
 * draws them, for pg_page_form_was_fields() and pg_page_form_keep_unmoved().
 * While comments are off the screen shows their switches as a page that turns
 * comments on starts with. Pure.
 *
 * @param array $row     The page row
 * @param bool  $extras  pg_page_seo_extras_ready()
 * @return array  Field name => value
 */
function pg_page_form_page_fields($row, $extras)
{
    $fields = array(
        'title' => (string) $row['page_title'],
        'meta_description' => (string) $row['page_meta_description'],
        'search_keywords' => (string) $row['page_search_keywords'],
    );

    foreach (array(
        'comments', 'comments_label', 'comments_message', 'comments_rating', 'comments_allow_new_comments',
        'comments_disallow_new_comment_message', 'comments_automatic_publish', 'comments_allow_user_to_select_name',
        'comments_require_login_to_comment', 'comments_allow_file_attachments', 'comments_show_submitted_date_and_time',
        'comments_administrator_email_to_email_address', 'comments_administrator_email_subject',
        'comments_administrator_email_conditional_administrators', 'comments_submitter_email_page_id',
        'comments_submitter_email_subject', 'comments_watcher_email_page_id', 'comments_watcher_email_subject',
        'comments_watchers_managed_by_submitter',
    ) as $field) {
        $fields[$field] = (string) $row[$field];
    }

    $fields['comments_label'] = pg_comment_label_stored($fields['comments_label']);

    if ((int) $fields['comments'] !== 1) {
        $fields['comments_allow_new_comments'] = '1';
        $fields['comments_automatic_publish'] = '1';
        $fields['comments_allow_user_to_select_name'] = '1';
        $fields['comments_show_submitted_date_and_time'] = '1';
        $fields['comments_require_login_to_comment'] = '0';
        $fields['comments_allow_file_attachments'] = '0';
    }

    if ($extras) {
        $fields['canonical_url'] = (string) $row['canonical_url'];
        $fields['noarchive'] = (string) $row['noarchive'];
        $fields['max_snippet'] = (string) $row['max_snippet'];
    }

    return $fields;
}

/**
 * The settings of a page's type as the form draws them, by field name: the
 * columns of the type's own table this user's form posts
 * (pg_page_form_type_properties_from_post()), each named after its type. What
 * a type keeps beside its table is in pg_page_form_type_groups().
 *
 * @param string $page_type
 * @param int    $page_id
 * @param array  $row        The type's row (get_page_type_properties())
 * @return array  Field name => value
 */
function pg_page_form_type_stored_fields($page_type, $page_id, $row)
{
    if (!$row) {
        return array();
    }

    $columns = pg_page_form_type_properties_from_post($page_type, 0, array('custom_form_collection_shown' => '1'));
    unset($columns['page_id']);

    if (($page_type == 'custom form') && (ECOMMERCE == true) && USER_MANAGE_ECOMMERCE) {
        $columns += array('offer' => '', 'offer_id' => '', 'offer_days' => '', 'offer_eligibility' => '');
    }

    $prefix = str_replace(' ', '_', $page_type) . '_';
    $fields = array();

    foreach (array_intersect_key($row, $columns) as $column => $value) {
        $fields[$prefix . $column] = (string) $value;
    }

    if ($page_type == 'photo gallery') {
        $fields[$prefix . 'number_of_columns'] = pg_page_form_photo_gallery_columns_shown($row['number_of_columns'] ?? null);
    }

    if ($page_type == 'custom form') {
        foreach (array('confirmation_message', 'return_message') as $column) {
            $fields[$prefix . $column] = prepare_rich_text_editor_content_for_output($fields[$prefix . $column] ?? '');
        }

        if (isset($fields[$prefix . 'schema_author'])) {
            $author = pg_blogposting_author_choice($fields[$prefix . 'schema_author']);
            $fields[$prefix . 'schema_author'] = $author['source'];
            $fields[$prefix . 'schema_author_field_id'] = (string) $author['field_id'];
        }

        if (isset($fields[$prefix . 'schema_type'])) {
            $fields[$prefix . 'schema_type'] = pg_record_schema_type($fields[$prefix . 'schema_type']);
        }

        // The switch shows the rule's answer until somebody chooses.
        if (function_exists('pg_cf_awaits_reply_ready') && pg_cf_awaits_reply_ready()) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_reply.php');
            $facts = pg_form_awaits_reply_facts(array((int) $page_id));
            $fields[$prefix . 'awaits_reply'] = !empty($facts[(int) $page_id]['waits']) ? '1' : '0';
        }
    }

    return $fields;
}

/**
 * The fields a directory's list of form list views is drawn with: each ticked
 * one with its name and subject field. A subject field that is gone from the
 * form is not chosen in its list. Pure.
 *
 * @param array $links    Form list view page id => its link row
 * @param array $offered  pg_page_form_offered_form_list_views()
 * @return array  Field name => value
 */
function pg_page_form_directory_fields($links, $offered)
{
    $fields = array();

    foreach ($offered as $form_list_view) {
        $link = $links[$form_list_view['page_id']] ?? null;

        if ($link === null) {
            continue;
        }

        $box = 'form_view_directory_form_list_view_' . $form_list_view['page_id'];
        $chosen = in_array((string) $link['subject_form_field_id'], array_map('strval', array_column($form_list_view['form_fields'], 'id')), true);

        $fields[$box] = '1';
        $fields[$box . '_name'] = (string) $link['form_list_view_name'];
        $fields[$box . '_subject_form_field_id'] = $chosen ? (string) $link['subject_form_field_id'] : '';
    }

    return $fields;
}

/**
 * The settings a page type keeps beside its own table, as the form draws them
 * now: the calendars of a calendar page, the form list views of a directory,
 * the WhatsApp message and the support request of a form. Each is one setting
 * of several fields. The form posts them as JSON in "<group>_was"
 * (pg_page_form_was_fields()), for pg_page_form_keep_groups(). A list's group
 * is the name of its boxes without the id, and holds only the ticked ones.
 *
 * @param string $page_type
 * @param int    $page_id
 * @param array  $user  The signed-in user (validate_user())
 * @return array  Group => (field name => value)
 */
function pg_page_form_type_groups($page_type, $page_id, $user)
{
    $page_id = (int) $page_id;
    $groups = array();

    switch ($page_type) {
        case 'custom form':
            $groups['wa_form_card'] = pg_whatsapp_form_opened($page_id);
            $groups['support_form_card'] = pg_support_form_opened($page_id);
            break;

        case 'form view directory':
            $links = array();

            foreach (db_items("SELECT form_list_view_page_id, form_list_view_name, subject_form_field_id FROM form_view_directories_form_list_views_xref WHERE form_view_directory_page_id = '" . $page_id . "'") as $link) {
                $links[$link['form_list_view_page_id']] = $link;
            }

            $groups['form_view_directory_form_list_view'] = pg_page_form_directory_fields($links, pg_page_form_offered_form_list_views($user));
            break;

        case 'calendar view':
        case 'calendar event view':
            $box = str_replace(' ', '_', $page_type) . '_calendar';
            $table = ($page_type == 'calendar view') ? 'calendar_views_calendars_xref' : 'calendar_event_views_calendars_xref';
            $groups[$box] = array();

            foreach (db_values("SELECT calendars.id FROM $table AS xref INNER JOIN calendars ON calendars.id = xref.calendar_id WHERE xref.page_id = '" . $page_id . "'") as $calendar_id) {
                if (validate_calendar_access($calendar_id) == true) {
                    $groups[$box][$box . '_' . $calendar_id] = '1';
                }
            }

            break;
    }

    // A card the form does not draw (null) has nothing to compare.
    return array_filter($groups, 'is_array');
}

/**
 * The posted page form with every group of pg_page_form_type_groups() nobody
 * changed on the screen set to what is stored now, as
 * pg_page_form_keep_unmoved() does for a single field. A group with one
 * changed field or another set of ticked boxes is written as posted, and so
 * is one a form without its "_was" field posts. Pure.
 *
 * @param array $post    The posted form
 * @param array $stored  pg_page_form_type_groups()
 * @return array
 */
function pg_page_form_keep_groups($post, $stored)
{
    foreach ($stored as $group => $fields) {
        $was = $post[$group . '_was'] ?? null;
        $was = is_string($was) ? json_decode($was, true) : null;

        if (!is_array($was)) {
            continue;
        }

        foreach ($was as $field => $value) {
            if (!pg_page_form_same_value((string) $field, $post[$field] ?? '', $value)) {
                continue 2;
            }
        }

        foreach ($post as $field => $value) {
            if (!isset($was[$field]) && !empty($value) && preg_match('/^' . $group . '_\d+$/', (string) $field)) {
                continue 2;
            }
        }

        $post = array_merge(array_diff_key($post, $was), $fields);
    }

    return $post;
}

/**
 * The "Write with AI" marks a save writes when it kept a title or description
 * somebody else changed meanwhile: such a text has the mark it is stored
 * with, the others the one the form posted. Pure.
 *
 * @param mixed $posted  The posted ai_fields
 * @param array $marked  The columns marked as stored (pg_ai_fields_marked())
 * @param array $kept    The columns whose stored text was kept
 * @return mixed  $posted itself when nothing was kept or it is no list
 */
function pg_page_form_kept_ai_fields($posted, $marked, $kept)
{
    $list = pg_ai_fields_posted($posted);

    if (!$kept || ($list === null)) {
        return $posted;
    }

    return json_encode(array_values(array_merge(array_diff($list, $kept), array_intersect($marked, $kept))));
}

/**
 * The type a refused save comes back on: the one chosen, when the software
 * knows it and the user may set it, else $current.
 *
 * @param array  $posted   pg_page_form_posted()
 * @param string $current  The type the screen opens on otherwise
 * @param array  $user     The signed-in user (validate_user())
 * @return string
 */
function pg_page_form_redraw_type($posted, $current, $user)
{
    $type = $posted['type'] ?? '';

    if (!is_string($type) || ($type === '') || (get_page_type_name($type) === null) || !pg_page_type_user_may_set($user, $type)) {
        return $current;
    }

    return $type;
}

/**
 * The properties pg_page_form_type_fields() draws with, the chosen type's
 * settings replaced by what a refused save stored. The custom form's offer,
 * which the save reads apart, comes back when its rows were printed; the
 * share image field comes back as chosen, without the query the save makes.
 *
 * @param array  $properties  Page type name => properties, as drawn otherwise
 * @param string $page_type   pg_page_form_redraw_type()
 * @param array  $posted      pg_page_form_posted()
 * @return array
 */
function pg_page_form_redraw_type_properties($properties, $page_type, $posted)
{
    pg_page_form_redraw_post($posted);

    if (!$posted) {
        return $properties;
    }

    $redrawn = pg_page_form_type_properties_from_post($page_type, 0, $posted);

    if (!$redrawn) {
        return $properties;
    }

    unset($redrawn['page_id']);

    if (array_key_exists('share_image_field_id', $redrawn)) {
        $redrawn['share_image_field_id'] = (int) ($posted['custom_form_share_image_field_id'] ?? 0);
    }

    if (($page_type == 'custom form') && array_key_exists('custom_form_offer_id', $posted)) {
        $redrawn['offer'] = $posted['custom_form_offer'] ?? 0;
        $redrawn['offer_id'] = $posted['custom_form_offer_id'];
        $redrawn['offer_days'] = $posted['custom_form_offer_days'] ?? '';
        $redrawn['offer_eligibility'] = $posted['custom_form_offer_eligibility'] ?? '';
    }

    $properties[$page_type] = array_merge($properties[$page_type] ?? array(), $redrawn);

    return $properties;
}

/**
 * What a refused save stored, kept for the boxes pg_page_form_type_fields()
 * draws from other tables than the type's own: $posted sets it, the call
 * answers it.
 *
 * @param array|null $posted  pg_page_form_posted()
 * @return array
 */
function pg_page_form_redraw_post($posted = null)
{
    static $kept = array();

    if ($posted !== null) {
        $kept = is_array($posted) ? $posted : array();
    }

    return $kept;
}

/**
 * Whether a box is drawn ticked: as a refused save posted it, else as
 * stored. An unticked box is not posted. Pure.
 *
 * @param array  $posted  pg_page_form_posted()
 * @param string $field   The box
 * @param mixed  $stored  Whether it is on as stored
 * @param string $shown   A field the form posts whenever it drew the box
 * @return bool
 */
function pg_page_form_redraw_box($posted, $field, $stored, $shown = 'type')
{
    return isset($posted[$shown]) ? !empty($posted[$field]) : (bool) $stored;
}

/**
 * The form list views ticked for a directory page: as a refused save posted
 * them with their name and subject field, else as stored. Pure.
 *
 * @param array $stored   Form list view page id => its link row
 * @param array $offered  pg_page_form_offered_form_list_views()
 * @param array $posted   pg_page_form_posted()
 * @return array  Shaped as $stored
 */
function pg_page_form_redraw_directory_links($stored, $offered, $posted)
{
    if (!isset($posted['type'])) {
        return $stored;
    }

    $links = array();

    foreach ($offered as $form_list_view) {
        $field = 'form_view_directory_form_list_view_' . $form_list_view['page_id'];

        if (!empty($posted[$field])) {
            $links[$form_list_view['page_id']] = array(
                'form_list_view_page_id' => $form_list_view['page_id'],
                'form_list_view_name' => (string) ($posted[$field . '_name'] ?? ''),
                'subject_form_field_id' => (string) ($posted[$field . '_subject_form_field_id'] ?? ''),
            );
        }
    }

    return $links;
}

/**
 * The search engine switches a save stores. nofollow qualifies the noindex
 * directive and is never emitted on its own, so it is only stored while the
 * page is closed to search engines; such a page has no business in the site
 * map either. An unchecked box, absent from the POST, is 0.
 *
 * @param mixed $sitemap  Whether the page would be in the site map
 * @param array $posted   The posted form ($_POST)
 * @return array  'sitemap', 'noindex', 'nofollow' as 0 or 1
 */
function pg_page_form_index_flags($sitemap, $posted)
{
    $noindex = ((($posted['noindex'] ?? '') == 1) ? 1 : 0);

    return array(
        'sitemap' => (($sitemap && !$noindex) ? 1 : 0),
        'noindex' => $noindex,
        'nofollow' => (($noindex && (($posted['nofollow'] ?? '') == 1)) ? 1 : 0),
    );
}

/**
 * The noindex and nofollow pieces of the page INSERT and UPDATE, empty while
 * the columns are missing (pg_page_noindex_ready()). The values are the ints
 * of pg_page_form_index_flags(), written inline.
 *
 * @param array $flags  pg_page_form_index_flags()
 * @param bool  $ready  Whether the columns exist
 * @return array  'columns' and 'values' for an INSERT, 'set' for an UPDATE,
 *                each ending in a comma
 */
function pg_page_form_noindex_sql($flags, $ready)
{
    if (!$ready) {
        return array('columns' => '', 'values' => '', 'set' => '');
    }

    $noindex = (int) $flags['noindex'];
    $nofollow = (int) $flags['nofollow'];

    return array(
        'columns' => "noindex, nofollow,",
        'values' => "'" . $noindex . "', '" . $nofollow . "',",
        'set' => "noindex = '" . $noindex . "', nofollow = '" . $nofollow . "',",
    );
}

/**
 * The canonical address, noarchive and max-snippet pieces of the page
 * INSERT, empty while the columns are missing (pg_page_seo_extras_ready()) or
 * when the form did not carry the fields. The canonical address goes as a ?
 * value; the two numbers are written inline, and an empty snippet length as
 * NULL: '' is refused by the INT column under STRICT_TRANS_TABLES.
 *
 * @param bool     $ready          Whether the columns exist
 * @param bool     $sent           Whether the form carried the fields
 * @param string   $canonical_url  pg_page_canonical_url_check() 'value'
 * @param mixed    $noarchive      The posted box, 1 when ticked
 * @param int|null $max_snippet    pg_page_max_snippet_check() 'value'
 * @return array  'columns' and 'values', each ending in a comma, and 'params'
 *                for the ? in 'values'
 */
function pg_page_form_seo_extras_insert_sql($ready, $sent, $canonical_url, $noarchive, $max_snippet)
{
    if (!$ready || !$sent) {
        return array('columns' => '', 'values' => '', 'params' => array());
    }

    return array(
        'columns' => "canonical_url, noarchive, max_snippet,",
        'values' => "?, '" . (($noarchive == 1) ? 1 : 0) . "', " . (($max_snippet === null) ? "NULL" : "'" . (int) $max_snippet . "'") . ",",
        'params' => array((string) $canonical_url),
    );
}

/**
 * Whether a save sends the user on to the form designer, and to which form.
 * A new page ($current null) goes there for every form the page has on: a
 * custom form page, or a shipping, billing or express order form switched
 * on. An edited page goes only for a form this save switched on.
 *
 * @param string     $page_type  The type the page is saved as
 * @param array      $posted     The posted form ($_POST)
 * @param array|null $current    For an edited page what was stored before
 *                               the save: 'type', 'shipping_address_and_arrival_form',
 *                               'billing_information_form' and the express
 *                               order page's 'shipping_form' and 'form'
 * @return string|false  false for no redirect, else the form_type query
 *                       ('' or '&form_type=shipping' / '&form_type=billing')
 */
function pg_page_form_designer_redirect($page_type, $posted, $current = null)
{
    $was_on = function ($key) use ($current) {
        return ($current !== null) && !empty($current[$key]);
    };

    switch ($page_type) {
        case 'custom form':
            return (($current === null) || (($current['type'] ?? '') != 'custom form')) ? '' : false;

        case 'shipping address and arrival':
        case 'billing information':
            $key = ($page_type == 'billing information') ? 'billing_information_form' : 'shipping_address_and_arrival_form';

            return ((($posted[$key] ?? '') == 1) && !(($current !== null) && (($current[$key] ?? '') == 1))) ? '' : false;

        case 'express order':
            if (!empty($posted['express_order_shipping_form']) && !$was_on('shipping_form')) {
                return '&form_type=shipping';
            }

            if (!empty($posted['express_order_form']) && !$was_on('form')) {
                return '&form_type=billing';
            }

            break;
    }

    return false;
}

/**
 * The link to another page in the Edit Page info line (Next Page, Skip
 * Page): the name escaped as text, its address encoded and escaped. A page
 * name may hold < > and quotes, so it is never written into the markup as
 * it is. A page in the Recycle Bin is named by its own name, not the parked
 * one its address has there.
 *
 * @param string $name The page name
 * @param string $base The site's output path (OUTPUT_PATH)
 * @param int    $id   The page's id
 * @return string
 */
function pg_page_subnav_link($name, $base = null, $id = 0)
{
    if ($base === null) {
        $base = defined('OUTPUT_PATH') ? OUTPUT_PATH : '/';
    }

    return '<a href="' . h($base . encode_url_path((string) $name)) . '">' . h(pg_row_own_name($name, $id)) . '</a>';
}

/**
 * Where Edit Page goes after a rename and what it says there
 * (pg_short_link_page_renamed_messages()). With nothing to say the save goes
 * where it was going. Otherwise the messages are filed under the form of the
 * panel screen it opens (pg_redirect_notice_form()); a site page shows no
 * panel notice, so the save comes back to Edit Page instead. The messages are
 * escaped: the liveform prints notices as markup and a name may hold < >.
 * Pure.
 *
 * @param array  $said     array('notes' => string[], 'warnings' => string[])
 * @param string $location Where the save was going
 * @param string $edit_url Edit Page for this page, its send_to kept
 * @return array 'location', 'form' ('' for none), 'notes', 'warnings'
 */
function pg_page_rename_notice($said, $location, $edit_url)
{
    $notes = array_map('h', array_values((array) ($said['notes'] ?? array())));
    $warnings = array_map('h', array_values((array) ($said['warnings'] ?? array())));

    if (!$notes && !$warnings) {
        return array('location' => $location, 'form' => '', 'notes' => array(), 'warnings' => array());
    }

    $form = pg_redirect_notice_form($location);

    if ($form === '') {
        $form = 'edit_page';
        $location = $edit_url;
    }

    return array('location' => $location, 'form' => $form, 'notes' => $notes, 'warnings' => $warnings);
}

/**
 * Whether a page has nothing to be drawn in: no page style of its own, none
 * on its folder or above, and no layout made in the Page Design Studio.
 * Visitors are then answered with an empty page. Pure.
 *
 * @param int    $page_style   page.page_style
 * @param int    $folder_style get_style() of the page's folder
 * @param string $tree_code    page.page_tree_code
 * @return bool
 */
function pg_page_form_design_missing($page_style, $folder_style, $tree_code)
{
    return ((int) $page_style === 0) && ((int) $folder_style === 0) && (trim((string) $tree_code) === '');
}

/**
 * The sentence for such a page, on Edit Page and after Create Page.
 *
 * @return string plain text
 */
function pg_page_form_design_missing_text()
{
    return lang('This page has no page style, so visitors see an empty page. Choose a page style here, or make the page in the Page Design Studio instead: open your design there and press "Add Page".');
}

/**
 * The number boxes of the System Options a save refuses, as field id =>
 * message: a quiz pass percentage outside 0-100, a day count that is not a
 * whole number of 0 or more (trial, private access and offer length, read
 * only while their switch is on), and a minus sign, a decimal or a value
 * out of range in the catalog, form view directory, calendar view and
 * gallery boxes. A gallery thumbnail size of 0 is a full-size image, so it
 * is accepted. An empty box is left to the stored default. The session is not strict,
 * so these values would otherwise be cut by their columns without a word
 * (TINYINT keeps 127 of a percentage of 150, UNSIGNED keeps 0 of -5). Pure.
 *
 * @param string $page_type
 * @param array  $source The submitted fields
 * @return array
 */
function pg_page_form_number_errors($page_type, $source)
{
    $errors = array();
    $value = function ($name) use ($source) {
        $value = $source[$name] ?? '';

        return is_scalar($value) ? trim((string) $value) : 'x';
    };
    $whole = function ($typed) {
        return preg_match('/^\d{1,9}$/', $typed) === 1;
    };

    if ($page_type == 'custom form') {
        $percentage = $value('custom_form_quiz_pass_percentage');

        if (($value('custom_form_quiz') === '1') && ($percentage !== '') && (!$whole($percentage) || ((int) $percentage > 100))) {
            $errors['custom_form_quiz_pass_percentage'] = lang('The quiz pass percentage must be a whole number from 0 to 100.');
        }

        foreach (array('membership', 'private', 'offer') as $switch) {
            $days = $value('custom_form_' . $switch . '_days');

            if (($value('custom_form_' . $switch) === '1') && ($days !== '') && !$whole($days)) {
                $errors['custom_form_' . $switch . '_days'] = lang('The number of days must be a whole number of 0 or more.');
            }
        }
    }

    // The other whole-number boxes: field => array(minimum, maximum), the
    // maximum null where the column is a 32-bit UNSIGNED one (nine digits
    // always fit) and 99 where the box and its TINYINT column are smaller.
    $ranges = array(
        'catalog' => array(
            'catalog_number_of_featured_items' => array(0, 99),
            'catalog_number_of_new_items' => array(0, 99),
            'catalog_number_of_columns' => array(1, 99),
            'catalog_image_width' => array(0, null),
            'catalog_image_height' => array(0, null),
        ),
        'form view directory' => array(
            'form_view_directory_summary_days' => array(0, null),
            'form_view_directory_summary_maximum_number_of_results' => array(0, null),
        ),
        'calendar view' => array(
            'calendar_view_number_of_upcoming_events' => array(0, null),
        ),
        'photo gallery' => array(
            'photo_gallery_number_of_columns' => array(1, 99),
            'photo_gallery_thumbnail_max_size' => array(0, null),
        ),
    );

    foreach ($ranges[$page_type] ?? array() as $field => $range) {
        $typed = $value($field);

        if ($typed === '') {
            continue;
        }

        list($minimum, $maximum) = $range;

        if (!$whole($typed) || ((int) $typed < $minimum) || (($maximum !== null) && ((int) $typed > $maximum))) {
            $errors[$field] = ($maximum === null)
                ? lang(array('string' => 'Enter a whole number of {var:1} or more.', 'vars' => array($minimum)))
                : lang(array('string' => 'Enter a whole number from {var:1} to {var:2}.', 'vars' => array($minimum, $maximum)));
        }
    }

    return $errors;
}

/**
 * A photo gallery's column count as its box shows it: the stored count, or
 * the default of 4 when none is stored or it is below 1, the value a save
 * stores for a box below 1. Older saves and the starter's gallery pages
 * (custom layouts, which do not read the count) store 0; showing it as 0
 * made the next save of the page fail the 1 to 99 check. Pure.
 *
 * @param mixed $stored The stored number_of_columns, null with no gallery row
 * @return string
 */
function pg_page_form_photo_gallery_columns_shown($stored)
{
    return (is_scalar($stored) && ((int) $stored >= 1)) ? (string) (int) $stored : '4';
}

/**
 * Which way a posted page folder is refused, or '' when it is accepted. A
 * folder that is not there (deleted or binned in another tab, a crafted id)
 * is 'missing': nothing would show the page, and the region lookup found no
 * style. The Workspace's folder and what is below it is 'workspace', since
 * the page pickers leave it out. The page's own stored folder is never
 * refused for the bin or the Workspace, as its picker keeps showing it. A
 * page sent to the bin itself takes no other folder ('binned'): only a
 * restore gives it its own name back and removes its bin record. Pure over
 * the rows.
 *
 * @param mixed    $posted    The submitted folder
 * @param array    $rows      folder_id => array('folder_parent' => ...)
 * @param int      $workspace The Workspace's folder, 0 when there is none
 * @param int      $bin       The Recycle Bin folder, 0 when there is none
 * @param int|null $current   The page's stored folder, null for a new page
 * @return string
 */
function pg_page_form_folder_verdict($posted, $rows, $workspace, $bin, $current = null)
{
    $posted = is_scalar($posted) ? trim((string) $posted) : '';

    if ((preg_match('/^\d{1,10}$/', $posted) !== 1) || ((int) $posted < 1) || !isset($rows[(int) $posted])) {
        return 'missing';
    }

    $folder_id = (int) $posted;

    if (($current !== null) && ($folder_id === (int) $current)) {
        return '';
    }

    if (($current !== null) && pg_folder_holds_binned_row($current, $bin)) {
        return 'binned';
    }

    if (pg_folder_in_bin_chain($rows, $folder_id, (int) $bin)) {
        return 'missing';
    }

    if (pg_page_folder_left_out($folder_id, $rows, (int) $workspace)) {
        return 'workspace';
    }

    return '';
}

/**
 * Where a page save writes its folder. A draft stays in the Drafts folder:
 * the posted folder is the one it goes to when published, kept in
 * page_drafts; only Publish in the Page Design Studio takes it out, past
 * its approval, experiment and bundle holds. Pure.
 *
 * @param mixed $posted       The submitted folder
 * @param int   $current      The page's stored folder
 * @param int   $draft_folder The Drafts folder, 0 when there is none
 * @return array page_folder (int), draft_folder (int, or null for a live page)
 */
function pg_page_form_folder_write($posted, $current, $draft_folder)
{
    $posted = is_scalar($posted) ? (int) $posted : 0;

    if (((int) $draft_folder > 0) && ((int) $current === (int) $draft_folder)) {
        return array('page_folder' => (int) $current, 'draft_folder' => $posted);
    }

    return array('page_folder' => $posted, 'draft_folder' => null);
}

/**
 * Why a page in the Recycle Bin takes no other folder: the refusal of a save
 * and the hint under Edit Page's Folder field.
 *
 * @return string
 */
function pg_page_form_binned_text()
{
    return lang('This page is in the Recycle Bin. To move it to another folder, restore it in the File Manager first.');
}

/**
 * Why a page in the Recycle Bin takes no other name: the refusal of a save
 * and the hint under Edit Page's Page Name field.
 *
 * @return string
 */
function pg_page_form_binned_name_text()
{
    return lang('This page is in the Recycle Bin. To rename it, restore it in the File Manager first.');
}

/**
 * Why a page with submitted forms is not deleted. One sent to the Recycle Bin
 * takes no other folder, so it is not told to move to a private one.
 *
 * @param bool $binned pg_folder_holds_binned_row() of the page's folder
 * @return string
 */
function pg_page_form_submissions_text($binned)
{
    if ($binned) {
        return lang('This page could not be deleted because there are submitted forms for this page. All submitted forms for this page must be deleted before this page is allowed to be deleted. Until then it stays in the Recycle Bin, where visitors cannot open it.');
    }

    return lang('This page could not be deleted because there are submitted forms for this page. All submitted forms for this page must be deleted before this page is allowed to be deleted. You may disable the custom form on this page by unchecking the Enable Form check box below. You may archive this page by moving it to a private folder.');
}

/**
 * The folder error of a page save, as array('folder' => message), or an
 * empty array.
 *
 * @param mixed    $posted  The submitted folder
 * @param int|null $current The page's stored folder, null for a new page
 * @return array
 */
function pg_page_form_folder_errors($posted, $current = null)
{
    $tree = pg_folder_access_tree();
    $verdict = pg_page_form_folder_verdict($posted, $tree['rows'], (int) pg_workspace_folder_id(), (int) $tree['bin'], $current);

    if ($verdict === 'missing') {
        return array('folder' => lang('The folder you selected no longer exists. Please select another folder.'));
    }

    if ($verdict === 'binned') {
        return array('folder' => pg_page_form_binned_text());
    }

    if ($verdict === 'workspace') {
        return array('folder' => lang('A page cannot be placed in the Workspace folder. Please select another folder.'));
    }

    // Pages enter the Drafts folder only through the Page Design Studio,
    // which records the folder they go back to.
    $drafts = (int) pg_page_draft_folder_id(false);

    if (($drafts > 0) && is_scalar($posted) && ((int) $posted === $drafts) && ((int) $current !== $drafts)) {
        return array('folder' => lang('A page becomes a draft in the Page Design Studio. Please select another folder.'));
    }

    return array();
}

/**
 * Whether a posted page style may be saved: 0 (inherit from the folder), the
 * page's stored style, or a style the picker offers. The desktop picker
 * (select_style()) leaves out mobile layouts and visual-editor designs; the
 * mobile one (get_mobile_style_options()) offers only custom and mobile
 * styles while the mobile site is on. Pure.
 *
 * @param mixed      $posted    The submitted style id
 * @param string     $device    'desktop' or 'mobile'
 * @param array|null $style     The style row (style_type, style_layout),
 *                              null when no such style exists
 * @param int        $stored    The page's stored style, 0 for a new page
 * @param bool       $mobile_on MOBILE
 * @return bool
 */
function pg_page_form_style_ok($posted, $device, $style, $stored, $mobile_on)
{
    $posted = is_scalar($posted) ? trim((string) $posted) : 'x';

    if ($posted === '') {
        return true;
    }

    if (preg_match('/^\d{1,10}$/', $posted) !== 1) {
        return false;
    }

    $style_id = (int) $posted;

    if (($style_id === 0) || ($style_id === (int) $stored)) {
        return true;
    }

    if (!is_array($style)) {
        return false;
    }

    $layout = (string) ($style['style_layout'] ?? '');

    if ($device === 'mobile') {
        return !$mobile_on || (($style['style_type'] ?? '') === 'custom') || ($layout === 'one_column_mobile');
    }

    return ($layout !== 'one_column_mobile') && ($layout !== 'visual_designer');
}

/**
 * The two style ids a new page is stored with. A basic user chooses none: a
 * style named in the request is not taken, and 0, never NULL, says that the
 * page takes its folder's. Pure.
 *
 * @param int   $role   The user's role
 * @param array $source The submitted fields
 * @return string[] page_style, mobile_style_id
 */
function pg_page_form_new_page_styles($role, $source)
{
    if ((int) $role >= 3) {
        return array('0', '0');
    }

    return array((string) (int) ($source['style'] ?? 0), (string) (int) ($source['mobile_style_id'] ?? 0));
}

/**
 * The style errors of a page save, as field => message: a style deleted
 * while the form was open, or one its picker does not offer.
 *
 * @param array $source        The submitted fields
 * @param int   $stored_style  The page's stored desktop style, 0 when new
 * @param int   $stored_mobile The page's stored mobile style, 0 when new
 * @return array
 */
function pg_page_form_style_errors($source, $stored_style = 0, $stored_mobile = 0)
{
    $errors = array();
    $fields = array('style' => array('desktop', $stored_style), 'mobile_style_id' => array('mobile', $stored_mobile));

    foreach ($fields as $field => $setting) {
        $posted = $source[$field] ?? '';
        $style = (is_scalar($posted) && ((int) $posted > 0))
            ? db_item("SELECT style_type, style_layout FROM style WHERE style_id = '" . (int) $posted . "'")
            : null;

        if (!pg_page_form_style_ok($posted, $setting[0], $style ?: null, (int) $setting[1], defined('MOBILE') && MOBILE)) {
            $errors[$field] = lang('The page style you selected cannot be used. Please select another style.');
        }
    }

    return $errors;
}

/**
 * Whether a page of this type may be listed in the site map: the types
 * Edit Page, Create Page and the API agree on. Pure.
 *
 * @param string $page_type
 * @return bool
 */
function pg_page_form_sitemap_type($page_type)
{
    return in_array((string) $page_type, array(
        'standard', 'folder view', 'photo gallery', 'custom form', 'form list view',
        'form item view', 'form view directory', 'calendar view', 'calendar event view',
        'catalog', 'catalog detail', 'express order', 'order form', 'shopping cart',
        'search results',
    ), true);
}

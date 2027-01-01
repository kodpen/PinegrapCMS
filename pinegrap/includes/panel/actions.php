<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Panel actions - the table behind api.php.
 *
 * Every action api.php answers is listed in pg_panel_actions() and lives in
 * a group file under includes/panel/ as one function:
 *
 *     function pg_panel_<action>($request, $action)
 *
 * The chat_*, site_chat_* and ws_* actions share one handler per family
 * (pg_panel_chat, pg_panel_site_chat, pg_panel_ws), which hands the action
 * name on to its module.
 *
 * api.php asks pg_panel_gate() which of the general checks an action gets,
 * then calls pg_panel_dispatch(); a listed action is answered there and an
 * unknown one gets "Invalid action.".
 *
 * Unlike a dashboard widget, which only produces data and leaves the answer to
 * api.php, a panel action writes its own answer: the bodies respond() and exit
 * themselves. A handler may also return an array, which the dispatcher
 * respond()s, or nothing, which ends the request with an empty 200 - what
 * software_update_check and an unknown file_explorer type have always
 * answered.
 *
 * Columns:
 *   exempt     true lets the request past api.php's general gate (signed in,
 *              then role 1 or better) to the handler's own checks. Only
 *              this column changes what a request is answered.
 *   any_role   (optional) the general gate asks for the session but not the
 *              role.
 *   token      the handler calls validate_token().
 *   token_by   (optional) the function that checks the form token for a
 *              handler that hands the whole request on.
 *   write      the handler changes something.
 *   public     (optional) a storefront or site visitor endpoint that works
 *              without a login, so it neither asks for a session nor holds
 *              a form token.
 *
 * The access checks stay in the handlers, in the order they always ran. That
 * order decides how a request without a session is refused - "Invalid
 * login." from the general gate, "Invalid token." where validate_token()
 * comes first, a redirect where validate_user() does - so one uniform check
 * here would change answers clients already rely on.
 *
 * What the handlers inherit from api.php:
 *   - respond() and validate_token() stay defined in api.php (the barcode
 *     inventory endpoints define their own copies, so they cannot move to a
 *     file both would load);
 *   - $token stays in api.php's global scope, where validate_token() reads it
 *     with `global $token`;
 *   - the working directory is still api.php's directory, which relative paths
 *     such as 'data/backups/' rely on.
 *
 * A handler that loads the session user declares `global $user` first. The
 * user used to be loaded at api.php's top level, and helpers it reaches -
 * check_folder_access_in_array(), select_folder(), get_page_options(),
 * pg_tour_ready(), the page and widget renderers - still read it through
 * `global $user`; as a local it would be null there and their access checks
 * would fail closed.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The gate every handler file checks.
define('PG_PANEL_ACTIONS', true);

/**
 * @return array action => array('file', 'handler', 'exempt', 'token', 'write'
 *               [, 'any_role'] [, 'token_by'] [, 'public'])
 */
function pg_panel_actions()
{
    $actions = array(
        // Every panel page's background jobs and the dashboard.
        // user_online_check and sitemap_check are fired from every panel
        // page whatever the visitor's role, and the general gate would turn
        // away anyone above role 1; the handlers check the session and the
        // token for themselves.
        'user_online_check' => array('file' => 'dashboard.php', 'handler' => 'pg_panel_user_online_check', 'exempt' => true, 'token' => true, 'write' => true),
        // The session's current form token, for a page whose own token went
        // stale while the person stayed signed in (a remember-me sign-in
        // renewed it after the server dropped the session). Every signed-in
        // role; it reads, so it needs no token of its own.
        'session_token' => array('file' => 'dashboard.php', 'handler' => 'pg_panel_session_token', 'exempt' => false, 'any_role' => true, 'token' => false, 'write' => false),
        'sitemap_check' => array('file' => 'dashboard.php', 'handler' => 'pg_panel_sitemap_check', 'exempt' => true, 'token' => true, 'write' => true),
        'get_widget_data' => array('file' => 'dashboard.php', 'handler' => 'pg_panel_get_widget_data', 'exempt' => true, 'token' => false, 'write' => false),
        'get_widgets_data' => array('file' => 'dashboard.php', 'handler' => 'pg_panel_get_widgets_data', 'exempt' => true, 'token' => false, 'write' => false),
        'get_dashboard_brief' => array('file' => 'dashboard.php', 'handler' => 'pg_panel_get_dashboard_brief', 'exempt' => true, 'token' => false, 'write' => false),
        // Personal settings: the pinned apps live in the caller's own user
        // row. Every role; the handler checks the session and the token.
        'user_pinned_app_update' => array('file' => 'dashboard.php', 'handler' => 'pg_panel_user_pinned_app_update', 'exempt' => true, 'token' => true, 'write' => true),
        // Arranging the dashboard is open to every backend role; the handler
        // checks the session and the token for itself.
        'update_dashboard_widgets' => array('file' => 'dashboard.php', 'handler' => 'pg_panel_update_dashboard_widgets', 'exempt' => true, 'token' => true, 'write' => true),
        // Turning the new dashboard on or off is the caller's own choice,
        // open to every backend role; the handler checks the session and
        // the token for itself.
        // The new dashboard's card data, read like get_widgets_data: every
        // backend role, the session checked by the handler, each card's
        // own gate by its function.
        'dashboard_cards' => array('file' => 'dashboard.php', 'handler' => 'pg_panel_dashboard_cards', 'exempt' => true, 'token' => false, 'write' => false),
        // The new dashboard's System Status card after the page, read like
        // dashboard_cards; the handler checks the session and draws nothing
        // for a role the card is not for.
        'dashboard_status' => array('file' => 'dashboard.php', 'handler' => 'pg_panel_dashboard_status', 'exempt' => true, 'token' => false, 'write' => false),
        'dashboard_switch' => array('file' => 'dashboard.php', 'handler' => 'pg_panel_dashboard_switch', 'exempt' => true, 'token' => true, 'write' => true),
        // The top bar's "Ask the assistant" drawer, on its first opening:
        // the dashboard card's chat for every role with a seat in the
        // Workspace; the handler checks the session, the token and that gate.
        'assistant_panel_state' => array('file' => 'assistant.php', 'handler' => 'pg_panel_assistant_panel_state', 'exempt' => true, 'token' => true, 'write' => false),
        'assistant_talk_plans' => array('file' => 'assistant.php', 'handler' => 'pg_panel_assistant_talk_plans', 'exempt' => true, 'token' => true, 'write' => false),
        'assistant_talk_past' => array('file' => 'assistant.php', 'handler' => 'pg_panel_assistant_talk_past', 'exempt' => true, 'token' => true, 'write' => true),
        'assistant_leaves' => array('file' => 'assistant.php', 'handler' => 'pg_panel_assistant_leaves', 'exempt' => true, 'token' => true, 'write' => true),
        'assistant_talk_open' => array('file' => 'assistant.php', 'handler' => 'pg_panel_assistant_talk_open', 'exempt' => true, 'token' => true, 'write' => false),
        'assistant_talk_send' => array('file' => 'assistant.php', 'handler' => 'pg_panel_assistant_talk_send', 'exempt' => true, 'token' => true, 'write' => true),
        'assistant_talk_attach' => array('file' => 'assistant.php', 'handler' => 'pg_panel_assistant_talk_attach', 'exempt' => true, 'token' => true, 'write' => true),
        'assistant_talk_sync' => array('file' => 'assistant.php', 'handler' => 'pg_panel_assistant_talk_sync', 'exempt' => true, 'token' => true, 'write' => false),
        'assistant_talk_answers' => array('file' => 'assistant.php', 'handler' => 'pg_panel_assistant_talk_answers', 'exempt' => true, 'token' => true, 'write' => true),
        'assistant_talk_stop' => array('file' => 'assistant.php', 'handler' => 'pg_panel_assistant_talk_stop', 'exempt' => true, 'token' => true, 'write' => true),
        'assistant_talk_short' => array('file' => 'assistant.php', 'handler' => 'pg_panel_assistant_talk_short', 'exempt' => true, 'token' => true, 'write' => true),
        'assistant_conversations' => array('file' => 'assistant.php', 'handler' => 'pg_panel_assistant_conversations', 'exempt' => true, 'token' => true, 'write' => false),
        'assistant_conversation' => array('file' => 'assistant.php', 'handler' => 'pg_panel_assistant_conversation', 'exempt' => true, 'token' => true, 'write' => false),
        'assistant_conversation_rename' => array('file' => 'assistant.php', 'handler' => 'pg_panel_assistant_conversation_rename', 'exempt' => true, 'token' => true, 'write' => true),
        'assistant_conversation_pin' => array('file' => 'assistant.php', 'handler' => 'pg_panel_assistant_conversation_pin', 'exempt' => true, 'token' => true, 'write' => true),
        'assistant_conversation_continue' => array('file' => 'assistant.php', 'handler' => 'pg_panel_assistant_conversation_continue', 'exempt' => true, 'token' => true, 'write' => true),
        'assistant_conversation_delete' => array('file' => 'assistant.php', 'handler' => 'pg_panel_assistant_conversation_delete', 'exempt' => true, 'token' => true, 'write' => true),
        'assistant_conversation_note' => array('file' => 'assistant.php', 'handler' => 'pg_panel_assistant_conversation_note', 'exempt' => true, 'token' => true, 'write' => true),
        'assistant_talk_command' => array('file' => 'assistant.php', 'handler' => 'pg_panel_assistant_talk_command', 'exempt' => true, 'token' => true, 'write' => true),
        'assistant_talk_decide' => array('file' => 'assistant.php', 'handler' => 'pg_panel_assistant_talk_decide', 'exempt' => true, 'token' => true, 'write' => true),
        'assistant_permission_give' => array('file' => 'assistant.php', 'handler' => 'pg_panel_assistant_permission_give', 'exempt' => true, 'token' => true, 'write' => true),
        'assistant_talk_leave' => array('file' => 'assistant.php', 'handler' => 'pg_panel_assistant_talk_leave', 'exempt' => true, 'token' => true, 'write' => true),
        // What the column wrote of an answer's fill of the open screen.
        'assistant_talk_filled' => array('file' => 'assistant.php', 'handler' => 'pg_panel_assistant_talk_filled', 'exempt' => true, 'token' => true, 'write' => true),
        'assistant_screen' => array('file' => 'assistant.php', 'handler' => 'pg_panel_assistant_screen', 'exempt' => true, 'token' => true, 'write' => true),
        'assistant_talk_piece' => array('file' => 'assistant.php', 'handler' => 'pg_panel_assistant_talk_piece', 'exempt' => true, 'token' => true, 'write' => true),
        // The open canvas takes an assistant's operations and says how they went.
        'assistant_talk_canvas' => array('file' => 'assistant.php', 'handler' => 'pg_panel_assistant_talk_canvas', 'exempt' => true, 'token' => true, 'write' => true),
        // The assistants an @ list names that are not set up on the site.
        'assistant_setup' => array('file' => 'assistant.php', 'handler' => 'pg_panel_assistant_setup', 'exempt' => true, 'token' => true, 'write' => false),
        // An assistant's pieces and "Draw again" in a channel.
        'assistant_channel_sync' => array('file' => 'assistant.php', 'handler' => 'pg_panel_assistant_channel_sync', 'exempt' => true, 'token' => true, 'write' => false),
        'assistant_channel_again' => array('file' => 'assistant.php', 'handler' => 'pg_panel_assistant_channel_again', 'exempt' => true, 'token' => true, 'write' => true),
        'assistant_talk_download' => array('file' => 'assistant.php', 'handler' => 'pg_panel_assistant_talk_download', 'exempt' => true, 'token' => true, 'write' => false),
        // The caller's own layout of the new dashboard, every backend role;
        // the handler checks the session, the token and the role's lock.
        'dashboard_layout_save' => array('file' => 'dashboard.php', 'handler' => 'pg_panel_dashboard_layout_save', 'exempt' => true, 'token' => true, 'write' => true),
        // A role's default layout and its lock: administrators and
        // designers, so it keeps the general gate; the handler checks too.
        'dashboard_role_default' => array('file' => 'dashboard.php', 'handler' => 'pg_panel_dashboard_role_default', 'exempt' => false, 'token' => true, 'write' => true),
        // Removing a role's default and its lock: the same gate.
        'dashboard_role_default_remove' => array('file' => 'dashboard.php', 'handler' => 'pg_panel_dashboard_role_default_remove', 'exempt' => false, 'token' => true, 'write' => true),
        // The caller's own goals, pins or notes on the new dashboard, every
        // backend role; the handler checks the session, the token and the
        // role's lock.
        'dashboard_personal_save' => array('file' => 'dashboard.php', 'handler' => 'pg_panel_dashboard_personal_save', 'exempt' => true, 'token' => true, 'write' => true),
        // One of the caller's own goals over its last six spans, read when
        // its drawer opens, every backend role; the handler checks the
        // session and finds the goal in the caller's own layout.
        'dashboard_goal_history' => array('file' => 'dashboard.php', 'handler' => 'pg_panel_dashboard_goal_history', 'exempt' => true, 'token' => false, 'write' => false),
        'launch_journey_save' => array('file' => 'dashboard.php', 'handler' => 'pg_panel_launch_journey_save', 'exempt' => false, 'token' => true, 'write' => true),
        // The agency summary's lines and link: administrators, as the set-up
        // card; the handler checks the role.
        'launch_summary' => array('file' => 'dashboard.php', 'handler' => 'pg_panel_launch_summary', 'exempt' => false, 'token' => true, 'write' => true),
        // Site-wide, so it keeps the general gate.
        'update_dashboard_appearance' => array('file' => 'dashboard.php', 'handler' => 'pg_panel_update_dashboard_appearance', 'exempt' => false, 'token' => true, 'write' => true),
        // Noting that someone has watched a guided tour is theirs to do
        // whatever their role; the general gate would leave a basic user
        // watching the same tour on every visit.
        'tour_seen' => array('file' => 'dashboard.php', 'handler' => 'pg_panel_tour_seen', 'exempt' => true, 'token' => true, 'write' => true),
        // The account menu's quick form for one's own name: every role.
        'contact_quick_save' => array('file' => 'dashboard.php', 'handler' => 'pg_panel_contact_quick_save', 'exempt' => true, 'token' => true, 'write' => true),

        // The bell is drawn for every backend role.
        'check_unread_notifications' => array('file' => 'notifications.php', 'handler' => 'pg_panel_check_unread_notifications', 'exempt' => true, 'token' => false, 'write' => false),
        'edit_notifications' => array('file' => 'notifications.php', 'handler' => 'pg_panel_edit_notifications', 'exempt' => true, 'token' => true, 'write' => true),
        'get_notifications' => array('file' => 'notifications.php', 'handler' => 'pg_panel_get_notifications', 'exempt' => true, 'token' => true, 'write' => false),
        'remove_notifications' => array('file' => 'notifications.php', 'handler' => 'pg_panel_remove_notifications', 'exempt' => true, 'token' => true, 'write' => true),
        // Browser notifications for this device. Each touches only the
        // caller's own subscriptions and devices, so every role may use them.
        'push_config' => array('file' => 'notifications.php', 'handler' => 'pg_panel_push_config', 'exempt' => true, 'token' => true, 'write' => true),
        'push_subscribe' => array('file' => 'notifications.php', 'handler' => 'pg_panel_push_subscribe', 'exempt' => true, 'token' => true, 'write' => true),
        'push_unsubscribe' => array('file' => 'notifications.php', 'handler' => 'pg_panel_push_unsubscribe', 'exempt' => true, 'token' => true, 'write' => true),
        'push_test' => array('file' => 'notifications.php', 'handler' => 'pg_panel_push_test', 'exempt' => true, 'token' => true, 'write' => true),
        // Asked by the service worker, which cannot hold a form token. It
        // only reads what the bell would show the same person, so the
        // handler asks for the session alone.
        'push_pending' => array('file' => 'notifications.php', 'handler' => 'pg_panel_push_pending', 'exempt' => true, 'token' => false, 'write' => false),

        // Storefront endpoints: no login, no form token. The writes are the
        // visitor's own cart and the shipping rate caches.
        'get_installment_options' => array('file' => 'commerce.php', 'handler' => 'pg_panel_get_installment_options', 'exempt' => true, 'token' => false, 'write' => false, 'public' => true),
        'eo_get_installments' => array('file' => 'commerce.php', 'handler' => 'pg_panel_eo_get_installments', 'exempt' => true, 'token' => false, 'write' => false, 'public' => true),
        'eo_default_tree' => array('file' => 'commerce.php', 'handler' => 'pg_panel_eo_default_tree', 'exempt' => true, 'token' => false, 'write' => false, 'public' => true),
        'eo_required_sections' => array('file' => 'commerce.php', 'handler' => 'pg_panel_eo_required_sections', 'exempt' => true, 'token' => false, 'write' => false, 'public' => true),
        'add_to_cart' => array('file' => 'commerce.php', 'handler' => 'pg_panel_add_to_cart', 'exempt' => true, 'token' => false, 'write' => true, 'public' => true),
        'get_cross_sell_items' => array('file' => 'commerce.php', 'handler' => 'pg_panel_get_cross_sell_items', 'exempt' => true, 'token' => false, 'write' => false, 'public' => true),
        'get_cross_sell_for_product' => array('file' => 'commerce.php', 'handler' => 'pg_panel_get_cross_sell_for_product', 'exempt' => true, 'token' => false, 'write' => false, 'public' => true),
        'get_quantity_prices_for_product' => array('file' => 'commerce.php', 'handler' => 'pg_panel_get_quantity_prices_for_product', 'exempt' => true, 'token' => false, 'write' => false, 'public' => true),
        'get_attributes_for_product' => array('file' => 'commerce.php', 'handler' => 'pg_panel_get_attributes_for_product', 'exempt' => true, 'token' => false, 'write' => false, 'public' => true),
        'get_delivery_date' => array('file' => 'commerce.php', 'handler' => 'pg_panel_get_delivery_date', 'exempt' => true, 'token' => false, 'write' => true, 'public' => true),
        'get_product' => array('file' => 'commerce.php', 'handler' => 'pg_panel_get_product', 'exempt' => true, 'token' => false, 'write' => false, 'public' => true),
        'get_shipping_methods' => array('file' => 'commerce.php', 'handler' => 'pg_panel_get_shipping_methods', 'exempt' => true, 'token' => false, 'write' => true, 'public' => true),
        // The express order page's tax and totals on the address it shows:
        // writes the session cart's billing address and line taxes.
        'eo_tax_totals' => array('file' => 'commerce.php', 'handler' => 'pg_panel_eo_tax_totals', 'exempt' => true, 'token' => false, 'write' => true, 'public' => true),
        'delete_order' => array('file' => 'commerce.php', 'handler' => 'pg_panel_delete_order', 'exempt' => false, 'token' => true, 'write' => true),
        // The refund dialog is offered to the order screen's people with the
        // ERP right, past role 1; the handler checks them. Read only.
        'erp_refund_preview' => array('file' => 'commerce.php', 'handler' => 'pg_panel_erp_refund_preview', 'exempt' => true, 'token' => false, 'write' => false),
        'update_order' => array('file' => 'commerce.php', 'handler' => 'pg_panel_update_order', 'exempt' => false, 'token' => true, 'write' => true),
        // The product screens admit whoever manages the store (roles 0-2, or
        // a basic user with manage_ecommerce); the handlers apply that same
        // rule, so an endpoint never refuses a button its screen offered.
        'update_product_status' => array('file' => 'commerce.php', 'handler' => 'pg_panel_update_product_status', 'exempt' => true, 'token' => true, 'write' => true),
        'update_product_group_status' => array('file' => 'commerce.php', 'handler' => 'pg_panel_update_product_group_status', 'exempt' => true, 'token' => true, 'write' => true),
        'getproductlist' => array('file' => 'commerce.php', 'handler' => 'pg_panel_getproductlist', 'exempt' => false, 'token' => false, 'write' => false),
        'get_unselected_products' => array('file' => 'commerce.php', 'handler' => 'pg_panel_get_unselected_products', 'exempt' => true, 'token' => false, 'write' => false),
        // Edit Product's Performance card, read only (includes/fn/product_insights.php).
        'product_insights' => array('file' => 'commerce.php', 'handler' => 'pg_panel_product_insights', 'exempt' => true, 'token' => false, 'write' => false),
        'get_product_barcodes' => array('file' => 'commerce.php', 'handler' => 'pg_panel_get_product_barcodes', 'exempt' => true, 'token' => true, 'write' => false),
        'generate_product_barcode' => array('file' => 'commerce.php', 'handler' => 'pg_panel_generate_product_barcode', 'exempt' => true, 'token' => true, 'write' => false),
        'save_product_barcode' => array('file' => 'commerce.php', 'handler' => 'pg_panel_save_product_barcode', 'exempt' => true, 'token' => true, 'write' => true),
        'delete_product_barcode' => array('file' => 'commerce.php', 'handler' => 'pg_panel_delete_product_barcode', 'exempt' => true, 'token' => true, 'write' => true),
        'bulk_assign_barcodes' => array('file' => 'commerce.php', 'handler' => 'pg_panel_bulk_assign_barcodes', 'exempt' => true, 'token' => true, 'write' => true),
        'save_barcode_template' => array('file' => 'commerce.php', 'handler' => 'pg_panel_save_barcode_template', 'exempt' => true, 'token' => true, 'write' => true),
        // The main menu's To ship number, asked for after a page that was
        // drawn with the last one; the handler checks the shop right.
        'menu_to_ship_count' => array('file' => 'commerce.php', 'handler' => 'pg_panel_menu_to_ship_count', 'exempt' => false, 'any_role' => true, 'token' => true, 'write' => false),
        'product_name_check' => array('file' => 'commerce.php', 'handler' => 'pg_panel_product_name_check', 'exempt' => true, 'token' => true, 'write' => false),
        'product_unit_price' => array('file' => 'commerce.php', 'handler' => 'pg_panel_product_unit_price', 'exempt' => true, 'token' => true, 'write' => false),
        // The order screen's Create Label chooser: whoever may open the order
        // screen (roles 0-2, or a basic user with manage_ecommerce); the
        // handler checks that rule, the session and the token itself.
        'shipment_label_choose' => array('file' => 'commerce.php', 'handler' => 'pg_panel_shipment_label_choose', 'exempt' => true, 'token' => true, 'write' => false),
        // The offer editor belongs to whoever manages the store (roles 0-2,
        // or a basic user with manage_ecommerce); pg_offer_editor_handle()
        // checks the token, the session and that rule itself.
        'offer_editor' => array('file' => 'commerce.php', 'handler' => 'pg_panel_offer_editor', 'exempt' => true, 'token' => false, 'token_by' => 'pg_offer_editor_handle', 'write' => true),

        // Folder rights are checked per folder by the handler.
        'upload_file' => array('file' => 'content.php', 'handler' => 'pg_panel_upload_file', 'exempt' => true, 'token' => true, 'write' => true),
        // The product screens' and the Pictures card's multipart upload:
        // every backend role with an edit right; the handler checks the
        // session, the body size, the token and the folder in that order.
        'upload_files' => array('file' => 'content.php', 'handler' => 'pg_panel_upload_files', 'exempt' => true, 'token' => true, 'write' => true),
        // The File Manager Upload window's cloud picker: the same people
        // and checks as upload_files, the folder right per request.
        'cloud_pick' => array('file' => 'content.php', 'handler' => 'pg_panel_cloud_pick', 'exempt' => true, 'token' => true, 'write' => true),
        // get_common_regions, get_folders, get_pages and test are called by
        // the LiveSite migration on another site, with a user name and a
        // password in the body; their names and answers are a contract.
        'get_common_regions' => array('file' => 'content.php', 'handler' => 'pg_panel_get_common_regions', 'exempt' => false, 'token' => false, 'write' => false),
        'get_folders' => array('file' => 'content.php', 'handler' => 'pg_panel_get_folders', 'exempt' => false, 'token' => false, 'write' => false),
        // Forms decide who may read them in forms.php, so the general gate
        // only asks for the session.
        'get_form' => array('file' => 'content.php', 'handler' => 'pg_panel_get_form', 'exempt' => false, 'any_role' => true, 'token' => false, 'write' => false),
        'get_forms' => array('file' => 'content.php', 'handler' => 'pg_panel_get_forms', 'exempt' => false, 'any_role' => true, 'token' => false, 'write' => false),
        // Refresh now of a contact group filled by rules: every role with the
        // contacts right and the group; the handler checks both.
        'audience_refresh' => array('file' => 'audiences.php', 'handler' => 'pg_panel_audience_refresh', 'exempt' => false, 'any_role' => true, 'token' => true, 'write' => true),
        'audience_count' => array('file' => 'audiences.php', 'handler' => 'pg_panel_audience_count', 'exempt' => false, 'any_role' => true, 'token' => true, 'write' => false),
        'audit_log_changes' => array('file' => 'lists.php', 'handler' => 'pg_panel_audit_log_changes', 'exempt' => false, 'any_role' => true, 'token' => true, 'write' => false),
        'order_report_orders' => array('file' => 'lists.php', 'handler' => 'pg_panel_order_report_orders', 'exempt' => false, 'any_role' => true, 'token' => true, 'write' => false),
        'list_table_rows' => array('file' => 'lists.php', 'handler' => 'pg_panel_list_table_rows', 'exempt' => false, 'any_role' => true, 'token' => true, 'write' => false),
        'list_table_sort' => array('file' => 'lists.php', 'handler' => 'pg_panel_list_table_sort', 'exempt' => false, 'any_role' => true, 'token' => true, 'write' => false),
        'list_table_export' => array('file' => 'lists.php', 'handler' => 'pg_panel_list_table_export', 'exempt' => false, 'any_role' => true, 'token' => true, 'write' => false),
        'list_table_export_ticket' => array('file' => 'lists.php', 'handler' => 'pg_panel_list_table_export_ticket', 'exempt' => false, 'any_role' => true, 'token' => true, 'write' => false),
        'get_pages' => array('file' => 'content.php', 'handler' => 'pg_panel_get_pages', 'exempt' => false, 'token' => false, 'write' => false),
        'test' => array('file' => 'content.php', 'handler' => 'pg_panel_test', 'exempt' => false, 'token' => false, 'write' => false),
        // A basic user sorts the menus they may edit.
        'sort_menu_items' => array('file' => 'content.php', 'handler' => 'pg_panel_sort_menu_items', 'exempt' => true, 'token' => true, 'write' => true),

        // The LiveSite migration reads these two from another site as well,
        // with a user name and a password in the body; their names and
        // answers are a contract.
        'get_designer_regions' => array('file' => 'designer.php', 'handler' => 'pg_panel_get_designer_regions', 'exempt' => false, 'token' => false, 'write' => false),
        // The visual designs as templates, with their managed files
        // (includes/fn/site_migration.php); a designer or an administrator.
        'get_designs' => array('file' => 'designer.php', 'handler' => 'pg_panel_get_designs', 'exempt' => false, 'token' => false, 'write' => false),
        'get_styles' => array('file' => 'designer.php', 'handler' => 'pg_panel_get_styles', 'exempt' => false, 'token' => false, 'write' => false),
        // The front-end toolbar's open/closed state lives in the caller's own
        // session. Every role; the handler checks the session and the token.
        'update_toolbar_properties' => array('file' => 'designer.php', 'handler' => 'pg_panel_update_toolbar_properties', 'exempt' => true, 'token' => true, 'write' => true),
        // The visual editor is no longer designer-only. A manager or a user
        // with content rights opens it to edit text, images and the areas
        // marked for them, and the editor needs its endpoints to do that -
        // presence, page load, the SEO check. The handler has its own
        // allow-list and refuses everything that shapes the design, so the
        // general gate would only be a second, blunter copy of a decision
        // made properly there.
        'designer' => array('file' => 'designer.php', 'handler' => 'pg_panel_designer', 'exempt' => true, 'token' => true, 'write' => true),
        'designer_file' => array('file' => 'designer.php', 'handler' => 'pg_panel_designer_file', 'exempt' => true, 'token' => true, 'write' => true),
        // A dynamic region's PHP code from the visual designer's code tab.
        // The general gate (role 1 or better) runs first; the handler then
        // admits administrators only, the right of edit_dynamic_region.php.
        'dynamic_region_code' => array('file' => 'designer.php', 'handler' => 'pg_panel_dynamic_region_code', 'exempt' => false, 'token' => true, 'write' => true),
        // A page's custom layout from the visual designer's code tab; the
        // general gate (role 1 or better) is the classic layout editor's right.
        'layout_code' => array('file' => 'designer.php', 'handler' => 'pg_panel_layout_code', 'exempt' => false, 'token' => true, 'write' => true),
        // A collection item's fields corrected in place from the Preview
        // (includes/fn/record_edit.php). Every role reaches the handler; it
        // admits whoever the item's edit screen lets save it.
        'record_edit_read' => array('file' => 'record_edit.php', 'handler' => 'pg_panel_record_edit_read', 'exempt' => false, 'any_role' => true, 'token' => true, 'write' => false),
        'record_edit_save' => array('file' => 'record_edit.php', 'handler' => 'pg_panel_record_edit_save', 'exempt' => false, 'any_role' => true, 'token' => true, 'write' => true),
        'record_edit_publish' => array('file' => 'record_edit.php', 'handler' => 'pg_panel_record_edit_publish', 'exempt' => false, 'any_role' => true, 'token' => true, 'write' => true),
        'record_edit_warnings' => array('file' => 'record_edit.php', 'handler' => 'pg_panel_record_edit_warnings', 'exempt' => false, 'any_role' => true, 'token' => true, 'write' => false),
        'shared_component' => array('file' => 'shared_component.php', 'handler' => 'pg_panel_shared_component', 'exempt' => true, 'token' => true, 'write' => true),

        'file_explorer' => array('file' => 'explorer.php', 'handler' => 'pg_panel_file_explorer', 'exempt' => true, 'token' => true, 'write' => true),
        // A picture's file actions on the product screens' Pictures card;
        // every role reaches it, the File Manager's file gate decides.
        'picture_file' => array('file' => 'explorer.php', 'handler' => 'pg_panel_picture_file', 'exempt' => true, 'token' => true, 'write' => true),
        // The File Manager's and the Catalog Manager's tree in their menu
        // panels, one branch at a time; read only.
        'explorer_side' => array('file' => 'explorer_side.php', 'handler' => 'pg_panel_explorer_side', 'exempt' => true, 'token' => true, 'write' => false),

        'backend_search' => array('file' => 'search.php', 'handler' => 'pg_panel_backend_search', 'exempt' => true, 'token' => false, 'write' => false),

        // "Write with AI" is for whoever edits the record: roles 0-2, and a
        // basic user with the store right (products), edit rights to the
        // page's folder (pages) or the forms right with edit rights to the
        // form's folder (form records). The handler checks that, the session
        // and the token; it saves nothing but spends the site's daily
        // allowance.
        'ai_write' => array('file' => 'ai_write.php', 'handler' => 'pg_panel_ai_write', 'exempt' => true, 'token' => true, 'write' => true),

        'software_backup' => array('file' => 'software.php', 'handler' => 'pg_panel_software_backup', 'exempt' => true, 'token' => true, 'write' => true),
        'software_update_check' => array('file' => 'software.php', 'handler' => 'pg_panel_software_update_check', 'exempt' => true, 'token' => true, 'write' => true),
        'software_update' => array('file' => 'software.php', 'handler' => 'pg_panel_software_update', 'exempt' => true, 'token' => true, 'write' => true),
        'software_rollback' => array('file' => 'software.php', 'handler' => 'pg_panel_software_rollback', 'exempt' => false, 'token' => true, 'write' => true),

        // The System Status widget's jobs. Each checks the role it needs for
        // itself -- the table scan and the cache purge stand at manager, the
        // rule writer at administrator -- while the general gate wants role 1
        // or better and would turn away the manager the widget draws the
        // tiles for. A tile offered to somebody the endpoint then refuses is
        // worse than a tile that was never drawn. The two CA bundle jobs are
        // administrator-only and keep the general gate.
        'database_deep_check' => array('file' => 'system.php', 'handler' => 'pg_panel_database_deep_check', 'exempt' => true, 'token' => true, 'write' => true),
        'server_rules_ask' => array('file' => 'system.php', 'handler' => 'pg_panel_server_rules_ask', 'exempt' => true, 'token' => true, 'write' => false),
        'server_config_repair' => array('file' => 'system.php', 'handler' => 'pg_panel_server_config_repair', 'exempt' => true, 'token' => true, 'write' => true),
        'write_permissions_repair' => array('file' => 'system.php', 'handler' => 'pg_panel_write_permissions_repair', 'exempt' => true, 'token' => true, 'write' => true),
        'purge_cache' => array('file' => 'system.php', 'handler' => 'pg_panel_purge_cache', 'exempt' => true, 'token' => true, 'write' => true),
        'ca_bundle_update' => array('file' => 'system.php', 'handler' => 'pg_panel_ca_bundle_update', 'exempt' => false, 'token' => true, 'write' => true),
        // Send now on Site Settings' Problem report card: Manager and above,
        // as the card; the handler checks the role and the token.
        'problem_report_send' => array('file' => 'system.php', 'handler' => 'pg_panel_problem_report_send', 'exempt' => true, 'token' => true, 'write' => true),
        // The account menu's Send feedback window: any signed-in panel user;
        // the handler checks the token.
        'feedback_send' => array('file' => 'system.php', 'handler' => 'pg_panel_feedback_send', 'exempt' => false, 'any_role' => true, 'token' => true, 'write' => true),
        // The Security Scan's findings in Site Settings > Maintenance scan:
        // Manager and above; the handlers check the role and the token.
        'security_scan_step' => array('file' => 'security.php', 'handler' => 'pg_panel_security_scan_step', 'exempt' => false, 'any_role' => true, 'token' => true, 'write' => true),
        'security_scan_act' => array('file' => 'security.php', 'handler' => 'pg_panel_security_scan_act', 'exempt' => false, 'any_role' => true, 'token' => true, 'write' => true),
        // Scan now in Site Settings > Maintenance scan: Manager and above;
        // the handler checks the role and the token.
        // Site Settings > Maintenance scan's Tools row after the pane, when
        // the status checks were not cached; a read, the session closed.
        'maintenance_tools_row' => array('file' => 'security.php', 'handler' => 'pg_panel_maintenance_tools_row', 'exempt' => false, 'any_role' => true, 'token' => true, 'write' => false),
        'maintenance_scan_step' => array('file' => 'security.php', 'handler' => 'pg_panel_maintenance_scan_step', 'exempt' => false, 'any_role' => true, 'token' => true, 'write' => true),
        // Fix the selected in the same pane: POST only, Manager and above; the
        // handler checks the method, the role and the token, and each fix
        // its own role.
        'maintenance_scan_fix' => array('file' => 'security.php', 'handler' => 'pg_panel_maintenance_scan_fix', 'exempt' => false, 'any_role' => true, 'token' => true, 'write' => true),
        // Clean Up in place in the same pane: the list read on the click and
        // the delete (POST only); Manager and above, the handlers check the
        // role and the token.
        'clean_up_list' => array('file' => 'security.php', 'handler' => 'pg_panel_clean_up_list', 'exempt' => false, 'any_role' => true, 'token' => true, 'write' => false),
        'clean_up_run' => array('file' => 'security.php', 'handler' => 'pg_panel_clean_up_run', 'exempt' => false, 'any_role' => true, 'token' => true, 'write' => true),
        'signature_left_list' => array('file' => 'security.php', 'handler' => 'pg_panel_signature_left_list', 'exempt' => false, 'any_role' => true, 'token' => true, 'write' => false),
        'signature_left_run' => array('file' => 'security.php', 'handler' => 'pg_panel_signature_left_run', 'exempt' => false, 'any_role' => true, 'token' => true, 'write' => true),
        // Site Settings > Assistants and agents > Use by person: the figures,
        // and a person's switch saved at once; the handler checks the token,
        // then Administrators only.
        'assistant_use_by_person' => array('file' => 'assistant_use.php', 'handler' => 'pg_panel_assistant_use_by_person', 'exempt' => false, 'token' => true, 'write' => true),
    );

    // Live chat in the panel is open to every backend role, role 3 included;
    // the handler checks the session and the token, and the pairing,
    // ownership and role rules are chat.php's.
    foreach (array(
        'chat_bootstrap', 'chat_online_users', 'chat_open', 'chat_send',
        'chat_poll', 'chat_unread_check', 'chat_mark_read',
        'chat_conversations', 'chat_close', 'chat_delete', 'chat_attach',
        'chat_request_boxes', 'chat_request',
        'chat_close_many', 'chat_delete_many',
    ) as $chat_action) {
        $actions[$chat_action] = array('file' => 'chat.php', 'handler' => 'pg_panel_chat', 'exempt' => true, 'token' => true, 'write' => true);
    }

    // Live chat on the site works without a login; the visitor's token,
    // ownership, captcha and rate limiting live inside chat.php.
    foreach (array(
        'site_chat_bootstrap', 'site_chat_captcha', 'site_chat_send',
        'site_chat_poll', 'site_chat_update_identity', 'site_chat_attach',
    ) as $site_chat_action) {
        $actions[$site_chat_action] = array('file' => 'chat.php', 'handler' => 'pg_panel_site_chat', 'exempt' => true, 'token' => false, 'write' => true, 'public' => true);
    }

    // The workspace is open to its team, role 3 members included; the
    // handler checks the session and the token, the module decides the rest.
    foreach (array(
        'ws_bootstrap', 'ws_channels', 'ws_side', 'ws_read_all', 'ws_channel_unread', 'ws_channel_open', 'ws_channel_get', 'ws_direct_people',
        'ws_brief_recap',
        'ws_message_seen', 'ws_scheduled_list', 'ws_scheduled_get',
        'ws_scheduled_status', 'ws_scheduled_run_now',
        'ws_scheduled_message_save', 'ws_scheduled_messages',
        'ws_scheduled_message_delete', 'ws_scheduled_message_send',
        'ws_sync', 'ws_call_start', 'ws_call_join', 'ws_call_leave', 'ws_call_end', 'ws_call_signal', 'ws_call_decline', 'ws_call_sync', 'ws_calls_test_ice', 'ws_messages_before', 'ws_messages_after', 'ws_send', 'ws_command_suggest', 'ws_edit', 'ws_edit_hold', 'ws_delete', 'ws_delete_check',
        'ws_mark', 'ws_attach', 'ws_library_channels',
        'ws_library_attach', 'ws_channel_create', 'ws_templates',
        'ws_template_apply', 'ws_template_from_channel',
        'ws_channel_update', 'ws_customer_links', 'ws_channel_members_add',
        'ws_mention_invite', 'ws_channel_member_remove', 'ws_channel_owner', 'ws_channel_join',
        'ws_channel_leave', 'ws_channel_make_public',
        'ws_channel_make_private', 'ws_channel_eras', 'ws_pin',
        'ws_pin_hide', 'ws_forward', 'ws_block_search', 'ws_block_pull',
        'ws_saved_replies', 'ws_saved_reply_save', 'ws_saved_reply_delete',
        'ws_channel_clear', 'ws_channel_era_rename', 'ws_talk_compress', 'ws_talk_new', 'ws_talk_limit', 'ws_talk_post_draft',
        'ws_talk_memory_choose', 'ws_talk_memory_list', 'ws_group_save',
        'ws_group_move', 'ws_group_remove', 'ws_group_access',
        'ws_group_access_grant', 'ws_group_access_revoke',
        'ws_channel_group', 'ws_channel_archive', 'ws_channel_audit',
        'ws_audit_list', 'ws_timeline', 'ws_home', 'ws_tick', 'ws_calc',
        'ws_notes', 'ws_note_get', 'ws_note_save', 'ws_note_delete',
        'ws_note_from_message', 'ws_note_share', 'ws_note_channel',
        'ws_note_channel_write', 'ws_wtable_channel_new', 'ws_wtable_card_post', 'ws_note_channel_word', 'ws_note_card_word', 'ws_note_channel_edit', 'ws_note_move', 'ws_note_copy_mine', 'ws_channel_notes',
        'ws_note_unshare', 'ws_note_file', 'ws_note_claude',
        'ws_note_claude_deliver', 'ws_note_menu_pin', 'ws_note_groups',
        'ws_note_group_save', 'ws_note_group_order', 'ws_note_group_delete', 'ws_note_place',
        'ws_note_group_shares', 'ws_note_group_share', 'ws_note_group_unshare', 'ws_note_group_take_out', 'ws_note_lock', 'ws_note_lock_setup', 'ws_note_lock_open', 'ws_note_lock_now', 'ws_note_lock_change', 'ws_note_lock_time', 'ws_note_lock_off', 'ws_note_lock_code', 'ws_note_lock_note', 'ws_note_group_lock', 'ws_file_office', 'ws_file_office_save', 'ws_file_office_copy', 'ws_file_office_new',
        'ws_file_text', 'ws_file_text_save', 'ws_file_history', 'ws_message_ref', 'ws_message_ref_search', 'ws_channel_notify', 'ws_quiet_hours_save', 'ws_person_status_save',
        'ws_channel_pin', 'ws_channel_order', 'ws_channel_summary',
        'ws_memory_use',
        'ws_channel_decisions', 'ws_channel_files', 'ws_channel_tasks', 'ws_conversation_timeline',
        'ws_memory_list', 'ws_memory_save', 'ws_memory_delete', 'ws_memory_move',
        'ws_channel_agents_list', 'ws_channel_agents_set', 'ws_channel_agents_add_many', 'ws_channel_agents_remove', 'ws_channel_agents_take_back', 'ws_person_card', 'ws_model_test_start', 'ws_model_test_step', 'ws_model_test_stop', 'ws_agent_door_ask_token', 'ws_agent_door_ask_dismiss', 'ws_agent_test_start', 'ws_agent_test_look', 'ws_agent_test_stop', 'ws_model_list', 'ws_site_keeper_ask', 'ws_site_keeper_assistants', 'ws_site_keeper_allow', 'ws_site_keeper_question', 'ws_site_keeper_state', 'ws_site_keeper_trial_end', 'ws_site_keeper_alone', 'ws_site_keeper_share', 'ws_site_keeper_duty_pause', 'ws_site_keeper_duty_resume', 'ws_site_keeper_duty_remove', 'ws_site_keeper_emergency', 'ws_site_keeper_remove', 'ws_site_keeper_report', 'ws_site_keeper_test_mail', 'ws_site_keeper_note_delete', 'ws_site_keeper_note_back', 'ws_site_keeper_week_skip', 'ws_site_keeper_week_start', 'ws_site_keeper_rehearse', 'ws_site_keeper_rehearsal', 'ws_site_keeper_right_remove', 'ws_site_keeper_runs', 'ws_site_keeper_run', 'ws_site_keeper_run_undo', 'ws_site_keeper_run_why', 'ws_site_keeper_wake_remove', 'ws_site_keeper_left', 'ws_site_keeper_left_runs', 'ws_site_keeper_left_file', 'ws_site_keeper_left_keep',
        'ws_site_keeper_run_now', 'ws_site_keeper_tell', 'ws_site_keeper_run_judge', 'ws_site_keeper_seen', 'ws_site_keeper_beat',
        'ws_canvas_undo', 'ws_canvas_versions', 'ws_canvas_restore', 'ws_page_source', 'ws_page_undo', 'ws_page_call', 'ws_page_consent', 'ws_page_tables', 'ws_page_bind', 'ws_page_unbind', 'ws_canvas_binding_undo',
        'ws_link_preview_remove', 'ws_share_link_make', 'ws_share_link_revoke', 'ws_share_links_stop_all', 'ws_share_link_board_make',
        'ws_search', 'ws_palette', 'ws_channel_board', 'ws_channel_board_rules', 'ws_channel_board_rule_set', 'ws_ref_search',
        'ws_channel_stage_add', 'ws_channel_stage_change', 'ws_channel_stage_move', 'ws_channel_stage_delete', 'ws_task_stage', 'ws_task_place',
        'ws_record_refs', 'ws_record_fields', 'ws_record_fields_save',
        'ws_record_create',
        'ws_task_get', 'ws_task_cover', 'ws_task_check', 'ws_task_save',
        'ws_task_duplicate', 'ws_task_delete', 'ws_task_restore', 'ws_task_purge', 'ws_task_bin',
        'ws_task_fields', 'ws_task_field_save', 'ws_task_field_move', 'ws_task_field_delete', 'ws_task_field_value', 'ws_task_field_new',
        'ws_labels', 'ws_label_save', 'ws_label_archive', 'ws_task_labels',
        'ws_task_status', 'ws_task_move', 'ws_tasks', 'ws_board',
        'ws_conflicts', 'ws_calendar', 'ws_my_calendar', 'ws_site_calendars', 'ws_personal_plan_get', 'ws_personal_plan_save', 'ws_personal_plan_move', 'ws_personal_plan_mail', 'ws_personal_plan_delete', 'ws_personal_plan_roadmap', 'ws_personal_plan_steps_save', 'ws_personal_plan_step_task', 'ws_personal_plan_contact', 'ws_personal_plan_contact_save', 'ws_personal_plan_copy_draft', 'ws_event_save', 'ws_event_get',
        'ws_roadmap_templates', 'ws_roadmap_template_save', 'ws_roadmap_template_delete', 'ws_roadmap_template_draft',
        'ws_event_delete', 'ws_meeting_note', 'ws_meeting_transfer', 'ws_inbox', 'ws_inbox_read', 'ws_react',
        'ws_highlight_set', 'ws_highlight_note', 'ws_highlight_remove', 'ws_highlights_mine', 'ws_highlights_remove',
        'ws_check', 'ws_check_task', 'ws_poll_create', 'ws_poll_vote', 'ws_poll_close', 'ws_poll_withdraw', 'ws_poll_again',
        'ws_poll_edit', 'ws_approval_create', 'ws_approval_decide',
        'ws_approval_close', 'ws_ack_request', 'ws_ack', 'ws_ack_people',
        'ws_status_facts', 'ws_status_ai', 'ws_status_post', 'ws_checkin_start',
        'ws_checkin_answer',
        'ws_task_tick', 'ws_task_item_add', 'ws_task_item_task', 'ws_task_note_add',
        'ws_task_note_edit', 'ws_task_note_delete',
        'ws_task_recurrence_end', 'ws_channel_claude', 'ws_ai_draft_accept',
        'ws_ai_draft_dismiss', 'ws_ai_change_apply', 'ws_ai_chain_step', 'ws_change_compare', 'ws_ai_change_dismiss', 'ws_assist_decide_all', 'ws_assist_diff', 'ws_assist_change_edit', 'ws_assist_stop', 'ws_assist_answer', 'ws_assist_undo_run', 'ws_assist_rule_add', 'ws_agent_change_undo', 'ws_ai_found_fix', 'ws_agent_card', 'ws_channel_activity',
        'ws_ai_bulk_step', 'ws_ai_design_apply', 'ws_ai_design_revert',
        'ws_ai_design_dismiss', 'ws_claude_kick', 'ws_ai_kick', 'ws_added_short', 'ws_mcp_agent_kick',
        'ws_mcp_agent_cancel', 'ws_agent_feedback', 'ws_channel_ai', 'ws_channel_voice', 'ws_voice_kick',
        'ws_guest_start', 'ws_guest_relink',
        'ws_guest_end', 'ws_channel_share', 'ws_thread_start',
        'ws_thread_join', 'ws_thread_close', 'ws_thread_rename',
        'ws_thread_leave', 'ws_thread_follow', 'ws_share_relink', 'ws_share_end',
        'ws_task_time_start', 'ws_task_time_stop', 'ws_task_time_add',
        'ws_task_time_update', 'ws_task_time_delete', 'ws_task_time_channel',
        'ws_task_time_invoice', 'ws_task_time_unlink', 'ws_task_time_mine',
        'ws_time_rates', 'ws_time_rates_save',
        'ws_task_link_add', 'ws_task_link_remove', 'ws_task_delegate',
        'ws_task_delegation', 'ws_task_delegation_stop',
        'ws_task_approval_create', 'ws_approval_guest_resend', 'ws_approval_guests_send',
        'ws_mcp_connect', 'ws_mcp_disconnect_me',
        'ws_flow_list', 'ws_flow_get', 'ws_flow_create', 'ws_flow_save',
        'ws_flow_publish', 'ws_flow_pause', 'ws_flow_resume', 'ws_flow_bin', 'ws_flow_take',
        'ws_flow_run_start', 'ws_flow_run_now', 'ws_flow_runs_list', 'ws_flow_run_get', 'ws_flow_run_cancel',
        'ws_flow_step_mend', 'ws_flow_runs_again', 'ws_flow_box_try', 'ws_flow_trial', 'ws_flow_assist_preview', 'ws_flow_counts', 'ws_flow_tidy', 'ws_flow_template_setup',
        'ws_flow_assist_trial', 'ws_flow_assist_notes',
        'ws_flow_template_save', 'ws_flow_template_update', 'ws_flow_template_bin',
        'ws_flow_quick_setup', 'ws_flow_quick_check',
        'ws_flow_shares', 'ws_flow_share_set', 'ws_flow_share_remove', 'ws_flow_web_address', 'ws_flow_variable_set', 'ws_flow_approvers',
        'ws_flow_from_draft', 'ws_flow_draft_graph', 'ws_flow_draft_view', 'ws_flow_embed_config', 'ws_flow_editor_config', 'ws_flow_scheduled_copy',
        'ws_flow_scheduled_edit',
        'ws_channel_customer', 'ws_channel_customer_history',
        'ws_channel_customer_followup', 'ws_contact_followup',
        'ws_mail_reply', 'ws_mail_resend', 'ws_mail_conversation', 'ws_mail_rows', 'ws_mail_pane', 'ws_mail_read_all', 'ws_mail_check', 'ws_mail_suggest', 'ws_mail_block', 'ws_mail_unblock', 'ws_mail_draft_open', 'ws_mail_draft_save', 'ws_mail_draft_remove', 'ws_mail_later_send', 'ws_mail_later_cancel', 'ws_mail_undo_send',
        'ws_mail_compose', 'ws_mail_new', 'ws_mail_forward', 'ws_mail_reply_form', 'ws_mail_my_settings', 'ws_mail_my_settings_save', 'ws_mail_remind', 'ws_mail_menu_pin',
        'ws_whatsapp_reply_form', 'ws_whatsapp_reply', 'ws_sms_reply_form', 'ws_sms_reply',
    ) as $ws_action) {
        $actions[$ws_action] = array('file' => 'workspace.php', 'handler' => 'pg_panel_ws', 'exempt' => true, 'token' => true, 'write' => true);
    }

    return $actions;
}

/**
 * Names the general gate never stops, listed or not: a chat_*, site_chat_*
 * or ws_* action the table does not know reaches "Invalid action." rather
 * than a login error, as it always has.
 *
 * @return array
 */
function pg_panel_exempt_prefixes()
{
    return array('chat_', 'site_chat_', 'ws_');
}

/**
 * @param mixed $action
 * @return array|null the action's row, or null when it is not in the table
 */
function pg_panel_action($action)
{
    if (!is_string($action)) {
        return null;
    }

    $actions = pg_panel_actions();

    return isset($actions[$action]) ? $actions[$action] : null;
}

/**
 * What api.php's general gate asks of a request for this action:
 *   'exempt'   nothing, the handler checks for itself;
 *   'session'  a signed-in user, any role;
 *   'role'     a signed-in user with role 1 or better - also the answer for
 *              any name the table does not know.
 *
 * @param mixed $action
 * @return string
 */
function pg_panel_gate($action)
{
    $entry = pg_panel_action($action);

    if ($entry !== null) {
        if ($entry['exempt']) {
            return 'exempt';
        }

        return empty($entry['any_role']) ? 'role' : 'session';
    }

    if (is_string($action)) {
        foreach (pg_panel_exempt_prefixes() as $prefix) {
            if (strpos($action, $prefix) === 0) {
                return 'exempt';
            }
        }
    }

    return 'role';
}

/**
 * The refusal of a request whose page was drawn for another person than the
 * one signed in now, or null. Its page names that person (page_person) and
 * the name is only compared, never read as who acts. A request that names
 * nobody (a page drawn before the update, the service worker) or comes
 * without a sign-in passes to the checks after this one. The code is that of
 * an ended sign-in, so every screen keeps what was typed.
 *
 * @param mixed $request
 * @param mixed $user the person the session acts as, "log in as" included
 * @return array|null
 */
function pg_panel_other_person_refusal($request, $user)
{
    $page = is_array($request) ? ($request['page_person'] ?? 0) : 0;
    $page = is_scalar($page) ? (int) $page : 0;

    if (($page <= 0) || ((int) $user <= 0) || ($page === (int) $user)) {
        return null;
    }

    return array(
        'status' => 'error',
        'code' => 'session',
        'other' => true,
        'message' => lang('This page was opened by another account than the one signed in now, so this was not done. What you typed stays on this page: sign in with the account that opened it in a new tab, come back here and try again.')
    );
}

/**
 * Answers a listed action and ends the request; returns false for any other
 * action so api.php can answer "Invalid action.".
 *
 * @param mixed $action
 * @param array $request
 * @return bool
 */
function pg_panel_dispatch($action, $request)
{
    $entry = pg_panel_action($action);

    if ($entry === null) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/panel/' . $entry['file']);

    // A write that may change what pages show makes every page the page
    // cache keeps old once the request ends (includes/fn/page_cache.php).
    if (function_exists('pg_page_cache_panel_dirties') && pg_page_cache_panel_dirties($action, $entry, is_array($request) ? $request : array())) {
        pg_page_cache_mark_dirty();
    }

    if (!function_exists($entry['handler'])) {
        respond(array('status' => 'error', 'message' => lang('Invalid action.')));
    }

    $result = $entry['handler']($request, $action);

    if (is_array($result)) {
        respond($result);
    }

    exit;
}

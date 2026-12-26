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
validate_area_access($user, 'manager');

// Stop early when the screen is opened without an existing record (stale
// link, hand-typed URL, row deleted meanwhile, an id sent as an array): a
// "not found" screen instead of PHP notices from the unchecked row below or
// an error page.
$id = is_scalar($_REQUEST['id'] ?? null) ? (int) $_REQUEST['id'] : 0;
if (($id < 1) || ((int) db_value("SELECT COUNT(*) FROM auto_dialogs WHERE id = '" . $id . "'") < 1)) {
    output_error(lang('Record not found.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.', 404);
}

require_once(PG_FUNCTIONS_DIR . '/includes/forms/auto_dialog_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_opened_values.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');

$liveform = new liveform('edit_auto_dialog');

$auto_dialog = db_item(
    "SELECT
        auto_dialogs.id,
        auto_dialogs.name,
        auto_dialogs.enabled,
        auto_dialogs.url,
        auto_dialogs.width,
        auto_dialogs.height,
        auto_dialogs.delay,
        auto_dialogs.frequency,
        auto_dialogs.page,
        auto_dialogs.*,
        auto_dialogs.last_modified_timestamp,
        user.user_username
    FROM auto_dialogs
    LEFT JOIN user ON auto_dialogs.last_modified_user_id = user.user_id
    WHERE auto_dialogs.id = '" . e($_REQUEST['id']) . "'");

$stored = pg_auto_dialog_form_stored($auto_dialog, pg_auto_dialog_form_content_asked());

// If the form has not been submitted, then output it.
if (!$_POST) {

    // A refused save left what was typed; else the stored dialog is drawn.
    $typed = $liveform->field_in_session('id');

    if (!$typed) {
        foreach ($stored as $field => $value) {
            $liveform->assign_field_value($field, is_bool($value) ? (int) $value : $value);
        }
    }

    $screen = 'edit';

    // The form follows the stored dialog while it is open (includes/fn/assistant_panel.php).
    $record_form = pg_record_form_attributes('auto_dialog', $id, $typed);
    $record_opened = pg_form_opened_fields($stored, array(), $liveform->get_field_value('opened_values'));
    $record_saved = pg_record_saved_html($auto_dialog['last_modified_timestamp'], $auto_dialog['user_username']);

    // The last 30 days' counts the Summary shows (includes/fn/auto_dialog_counts.php).
    $auto_dialog_counts = pg_auto_dialog_count_of(pg_auto_dialog_count_figures($id), $id);

    $home_page_name = db_value("SELECT page_name FROM page WHERE page_home = 'yes' ORDER BY page_timestamp DESC LIMIT 1");

    $preview_url = PATH . encode_url_path($home_page_name) . '?preview_auto_dialog=' . $auto_dialog['id'];

    echo pg_page_shell(
        array(
            'title'=> lang('Edit Auto Dialog'),
            'extra classes'=>'page pg-measure-edit',
            'icon'=>'page',
            'heading'=>lang('Edit Auto Dialog'),
            'heading_description' => lang('Edit an auto dialog that can automatically popup for visitors.'),
            'cancel'=>array('enable'=>'true','url'=>'view_auto_dialogs.php'),
            'breadcrumb' => array(
                array('label' => lang('All Auto Dialogs'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_auto_dialogs.php'),
                array('label' => (string) $auto_dialog['name']),
            ),
        )
    );

    require('includes/templates/edit_auto_dialog.php');

    echo output_footer();
    
    $liveform->remove_form();

// Otherwise the form has been submitted so process it.
} else {

    validate_token_field();

    // The form draws no list: a field posted as one is refused before it
    // reaches the session.
    pg_request_refuse_lists($liveform, 'edit_auto_dialog.php?id=' . $id);

    // What moved while the form stood open, and nobody changed on it, goes in
    // as it is stored now, before the checks. When it opens, and what it
    // shows, are one choice each.
    $_REQUEST = pg_form_opened_post($_POST, $stored, array(), array(array('open_on', 'open_scroll'), array('content', 'component_id'))) + array_diff_key($_REQUEST, $_POST);

    $liveform->add_fields_to_session();

    // If the user selected to delete this auto dialog, then delete it.
    if ($liveform->field_in_session('delete')) {
        pg_auto_dialog_delete($id) or output_error('Query failed.');
        
        log_activity(lang(array('string'=>'{var:1} ({var:2}) was deleted','vars'=>array( lang('auto dialog'),$auto_dialog['name'] ) )), $_SESSION['sessionusername']);
        $liveform->remove_form();
        $liveform_view_auto_dialogs = new liveform('view_auto_dialogs');
        $liveform_view_auto_dialogs->add_notice( lang('The auto dialog has been deleted.') );

    // Otherwise the user selected to save the auto dialog, so save it.
    } else {
        pg_auto_dialog_form_validate($liveform, (string) $id, $auto_dialog);

        // If there is an error, forward user back to previous screen.
        if ($liveform->check_form_errors()) {
            go($_SERVER['PHP_SELF'] . '?id=' . $id);
        }

        pg_auto_dialog_save($id, pg_auto_dialog_form_values($liveform), USER_ID, pg_auto_dialog_form_open_values($liveform), pg_auto_dialog_form_content_values($liveform, pg_auto_dialog_form_content_asked())) or output_error('Query failed.');

        log_activity(lang(array('string'=>'{var:1} ({var:2}) was modified','vars'=>array(lang('auto dialog'),$liveform->get_field_value('name')))), $_SESSION['sessionusername']);
        $liveform->remove_form();
        $liveform_view_auto_dialogs = new liveform('view_auto_dialogs');
        $liveform_view_auto_dialogs->add_notice( lang('The auto dialog has been saved.') );
    }

    

    go(PATH . SOFTWARE_DIRECTORY . '/view_auto_dialogs.php');
    
}
?>
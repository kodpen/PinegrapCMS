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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_list.php');

// The rule editor's pickers (pg_audience_editor.js) search here and answer
// in JSON, a refusal too. Rules are a Manager's or above.
if (($_GET['request'] ?? '') === 'pick') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: private, no-store');
    header('X-Robots-Tag: noindex');

    if (!USER_LOGGED_IN || !defined('USER_ROLE') || (USER_ROLE >= 3)) {
        http_response_code(403);
        echo json_encode(array('results' => array()));
        exit();
    }

    $results = pg_audience_picker_search(is_string($_GET['kind'] ?? null) ? $_GET['kind'] : '', $_GET['q'] ?? '');

    echo json_encode(array('results' => $results), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE);
    exit();
}

$user = validate_user();
validate_contacts_access($user);

// Stop early when the screen is opened without an existing record (stale
// link, hand-typed URL, row deleted meanwhile, an id sent as an array): a
// "not found" screen instead of PHP notices from the unchecked row below or
// an error page. The id is the one the handlers below act on (POST on a
// submit, GET on the form), never $_REQUEST, which a cookie of the same name
// can feed past the access check.
$requested_contact_group_id = $_POST ? ($_POST['id'] ?? '') : ($_GET['id'] ?? '');
$id = is_scalar($requested_contact_group_id) ? (int) $requested_contact_group_id : 0;
if (($id < 1) || ((int) db_value("SELECT COUNT(*) FROM contact_groups WHERE id = '" . $id . "'") < 1)) {
    output_error(lang('Record not found.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.', 404);
}

// if user does not have access to edit contact group, output error
if (validate_contact_group_access($user, $id) == false) {
    log_activity(lang('access denied to edit contact group'), $_SESSION['sessionusername']);
    output_error(lang('Access denied.'));
}

include_once('liveform.class.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/contact_group_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/minimum_order.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_opened_values.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
$liveform = new liveform('edit_contact_group', $id);

// The group's minimum order value: set by whoever has the shop's rights.
$may_set_minimum_order = pg_minimum_order_may_set($user);

// The rule state of the group, once the upgrade has added the columns.
$audience_ready = pg_audience_ready();
$may_edit_rules = $audience_ready && ($user['role'] < 3);
$group_rules = array('id' => $id, 'kind' => 'static', 'rules' => '', 'computed_at' => 0, 'compute_cursor' => 0);

if ($audience_ready) {
    $group_rules = db_item("SELECT id, kind, rules, computed_at, compute_cursor FROM contact_groups WHERE id = '" . $id . "'") ?: $group_rules;
}

// Every member, the rule-added ones included, for the Summary. A membership
// whose contact is gone is no member: nobody could remove it on Contacts, and
// it would hold the group's delete back for ever.
$member_count = pg_contact_group_counts(array($id))[$id];

// The contacts that hold the group's delete back: all of them, but in a group
// filled by rules not those its rules gave it, they are derived.
$number_of_contacts = $member_count;

if ($group_rules['kind'] === 'dynamic') {
    $query = "SELECT COUNT(contacts.id)
        FROM contacts_contact_groups_xref
        LEFT JOIN contacts ON contacts.id = contacts_contact_groups_xref.contact_id
        WHERE contacts_contact_groups_xref.contact_group_id = ? AND contacts_contact_groups_xref.source <> 'rule'";
    $result = db_q($query, array((string) $id)) or output_error('Query failed.');
    $row = mysqli_fetch_row($result);
    $number_of_contacts = (int) $row[0];
}

// The form's fields as they are stored now: what the form is drawn from, and
// what a save compares it with. A field this user does not see is not in it.
$stored_fields = db_item("SELECT name, email_subscription, email_subscription_type, description FROM contact_groups WHERE id = '" . $id . "'");

if (!$stored_fields) {
    output_error('Query failed.');
}

if ($may_edit_rules) {
    $stored_fields += array('kind' => (string) $group_rules['kind'], 'rules' => (string) $group_rules['rules']);
}

if ($may_set_minimum_order) {
    $minimum_order_stored = pg_minimum_order_of_group($id);
    $stored_fields['minimum_order'] = ($minimum_order_stored > 0) ? pg_money_box($minimum_order_stored, pg_shop_currency_code()) : '';
}

if (!$_POST) {
    // if edit contact group screen has not been submitted already, pre-populate fields with data
    $typed = isset($_SESSION['software']['liveforms']['edit_contact_group'][$id]);

    if (!$typed) {
        foreach ($stored_fields + array('kind' => $group_rules['kind'], 'rules' => (string) $group_rules['rules']) as $field => $value) {
            $liveform->assign_field_value($field, $value);
        }

        $liveform->assign_field_value('opened_values', pg_form_opened_text(pg_contact_group_form_compared($stored_fields), pg_contact_group_form_opened_kinds()));
    }
    
    // A static group's hand, form and product rows, reviewed when it is
    // switched to rules.
    $switch_review = ($may_edit_rules && ($group_rules['kind'] !== 'dynamic')) ? pg_audience_switch_counts($id) : null;

    // if there are no contacts in this contact group, allow delete; the
    // confirmation names the offers its group condition would leave to nobody
    if ($number_of_contacts == 0) {
        $output_delete_button = '<button type="submit" name="submit_delete" value="Delete" formnovalidate class="btn my-1 btn-solid theme-danger" data-confirm-content="' . h(implode(' ', array_merge(array(lang(array('string'=>'WARNING: This {var:1} will be permanently deleted.','vars'=>array(lang('contact group'))))), array_map('lang', pg_contact_group_delete_offer_sentences(pg_contact_group_offer_names($id)))))) . '"><span class="material-icons me-3" aria-hidden="true">delete</span><span class="pg-btn-label">' . lang(array('string'=>'Delete') ) . '</span></button>';
        
    // else there is at least one contact in this contact group, so disable delete button
    } else {
        $output_delete_button = '<span class="d-inline-block" title="' . h(lang('Please delete or remove all contacts from this contact group before deleting this contact group.')) . '"><button type="button" class="btn my-1 btn-solid theme-danger" disabled aria-describedby="delete_blocked_reason"><span class="material-icons me-3" aria-hidden="true">delete</span><span class="pg-btn-label">' . lang(array('string'=>'Delete') ) . '</span></button></span><span id="delete_blocked_reason" class="visually-hidden">' . h(lang('Please delete or remove all contacts from this contact group before deleting this contact group.')) . '</span>';
    }

    print
    pg_page_shell(
        array(
            'title'=> lang('Edit Contact Group'),
            'extra classes'=>'contact pg-measure-edit',
            'icon'=>'contact', 
            'heading'=>lang('Edit Contact Group'),
            'heading_description' => lang('Update this contact group and its subscription features.'),
            'cancel'=>array('enable'=>'true','url'=>'view_contact_groups.php'),
        
            'breadcrumb' => array(array('label' => lang('All Contact Groups'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_contact_groups.php'), array('label' => lang('Edit Contact Group'))),
        )
    ) . '
<main id="content" class="container-fluid">
            <div class="row">
            <div class="col-12">
                ' . $liveform->output_errors() . '
                ' . $liveform->get_warnings() . '
                ' . $liveform->output_notices() . '

                
                <form name="form" action="edit_contact_group.php" method="post"' . pg_record_form_attributes('contact_group', $id, $typed) . '>
                    ' . get_token_field() . '
                    ' . pg_form_opened_field($liveform->get_field_value('opened_values')) . '
                    ' . pg_contact_group_form_layout(
                        pg_contact_group_form_cards($liveform, array(
                            'required' => true,
                            'cards' => ($audience_ready ? pg_contact_group_rules_card($liveform, $group_rules, $may_edit_rules, $switch_review) : '') . ($may_set_minimum_order ? pg_minimum_order_card($liveform) : ''),
                            'status' => pg_contact_group_form_members_status($member_count, $audience_ready ? (string) $group_rules['kind'] : null),
                        )),
                        '
                                        <button type="submit" id="create_button" name="submit_save" value="Save" class="btn my-1 btn-solid theme-success"><span class="material-icons me-3" aria-hidden="true">save</span><span class="pg-btn-label">' . lang(array('string'=>'Save') ) . '</span></button>
                                        ' . $output_delete_button) . '
                    <input type="hidden" name="id" value="' . $id . '">
                </form>
            </div>
        </div>
    
</main>' .
    ($may_edit_rules ? pg_contact_group_rules_scripts() : '') .
    output_footer();
    
    $liveform->remove_form();

} else {
    validate_token_field();

    // The form draws no list: a field posted as one is refused before it
    // reaches the session.
    pg_request_refuse_lists($liveform, 'edit_contact_group.php?id=' . $id);
    
    // if contact group was selected for delete
    if (($_POST['submit_delete'] ?? '') == 'Delete') {
        // if there are no contacts in this contact group, proceed with deleting contact group
        if ($number_of_contacts == 0) {
            // get contact group name for log
            $query = "SELECT name FROM contact_groups WHERE id = ?";
            $result = db_q($query, array((string) $id)) or output_error('Query failed.');
            $row = mysqli_fetch_assoc($result);
            $contact_group_name = $row['name'];
            
            // delete contact group
            $query = "DELETE FROM contact_groups WHERE id = ?";
            $result = db_q($query, array((string) $id)) or output_error('Query failed.');
            
            // delete contact group references in contacts_contact_groups_xref
            $query = "DELETE FROM contacts_contact_groups_xref WHERE contact_group_id = ?";
            $result = db_q($query, array((string) $id)) or output_error('Query failed.');
            
            // delete contact group references in users_contact_groups_xref
            $query = "DELETE FROM users_contact_groups_xref WHERE contact_group_id = ?";
            $result = db_q($query, array((string) $id)) or output_error('Query failed.');
            
            // delete contact group references in opt_in
            $query = "DELETE FROM opt_in WHERE contact_group_id = ?";
            $result = db_q($query, array((string) $id)) or output_error('Query failed.');
            
            // delete contact group references in contact_groups_email_campaigns_xref
            $query = "DELETE FROM contact_groups_email_campaigns_xref WHERE contact_group_id = ?";
            $result = db_q($query, array((string) $id)) or output_error('Query failed.');

            // Its SMS campaign rows, once the upgrade has created the table.
            if (pg_schema_has('contact_groups_sms_campaigns_xref')) {
                db_q("DELETE FROM contact_groups_sms_campaigns_xref WHERE contact_group_id = ?", array((string) $id)) or output_error('Query failed.');
            }

            // A recompute left half way keeps its state in a file.
            if ($audience_ready) {
                pg_audience_state_write($id, null);
            }

            // Its minimum order value goes with it: a group that is later
            // given the same id must not inherit it.
            pg_minimum_order_save($id, 0) or output_error('Query failed.');

            // The settings, forms and products that named it are set to no
            // group, as their screens already show them.
            pg_contact_group_release_references($id) or output_error('Query failed.');

            log_activity(lang(array('string'=>'contact group ({var:1}) was deleted','vars'=>$contact_group_name)), $_SESSION['sessionusername']);
            $liveform->remove_form();
            $liveform_view_contact_groups = new liveform('view_contact_groups');
            $liveform_view_contact_groups->add_notice(lang('The contact group has been deleted.'));
            
            header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . SOFTWARE_DIRECTORY . '/view_contact_groups.php');
            
            
        
        // else there is at least one contact in this contact group, so prepare error
        } else {
            $liveform->add_fields_to_session();
            
            $liveform->mark_error('', lang('Please delete or remove all contacts from this contact group before deleting this contact group.'));
            
            // forward user to edit contact group screen
            header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . SOFTWARE_DIRECTORY . '/edit_contact_group.php?id=' . $id);
        }
        
    // else contact group was not selected for delete
    } else {
        $liveform->add_fields_to_session();

        // A field nobody changed here stands for what is stored now, in the
        // checks and in the save.
        $posted_fields = $_POST;
        $_POST = pg_contact_group_form_keep($_POST, $stored_fields);

        foreach ($_POST as $field => $value) {
            if ($value !== ($posted_fields[$field] ?? null)) {
                $liveform->assign_field_value($field, $value);
            }
        }

        pg_contact_group_form_validate_name($liveform, (string) $id);
        pg_contact_group_form_validate_description($liveform);
        $posted_rules = $may_edit_rules ? pg_audience_editor_posted($_POST) : null;

        if ($posted_rules) {
            foreach (pg_audience_save_refusals($id, $posted_rules, $group_rules['rules'], (array) pg_audience_dynamic_rules()) as $refusal) {
                $liveform->mark_error('kind', $refusal);
            }
        }

        $minimum_order_posted = $may_set_minimum_order ? pg_minimum_order_posted($_POST['minimum_order'] ?? '') : 0;

        $minimum_order_refusal = $may_set_minimum_order ? pg_minimum_order_refusal($minimum_order_posted, pg_minimum_order_of_group($id), $_POST['minimum_order'] ?? '') : '';

        if ($minimum_order_refusal !== '') {
            $liveform->mark_error('minimum_order', h($minimum_order_refusal));
        }
        
        // if there is an error, forward user back to edit contact group screen
        if ($liveform->check_form_errors() == true) {
            header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . SOFTWARE_DIRECTORY . '/edit_contact_group.php?id=' . $id);
            exit();
        }
        
        // update contact group
        $query =
            "UPDATE contact_groups
            SET
                name = ?,
                email_subscription = ?,
                email_subscription_type = ?,
                description = ?,
                last_modified_user_id = ?,
                last_modified_timestamp = UNIX_TIMESTAMP()
            WHERE id = ?";
        $result = db_q($query, array_merge(pg_contact_group_form_values($liveform), array((string) $user['id'], (string) $id))) or output_error('Query failed.');

        // Translate on save: a mailing list's name and description go to the
        // engine.
        if (function_exists('pg_tr_owner_auto_saved')) {
            pg_tr_owner_auto_saved('contact_group', (int) $id, (int) $user['id']);
        }

        // The rules, and the switch review's choice for the rows the group had
        // while static.
        if ($posted_rules) {
            pg_audience_save($id, $posted_rules, $group_rules, pg_audience_switch_action($_POST)) or output_error('Query failed.');
        }
        if ($may_set_minimum_order) {
            pg_minimum_order_save($id, $minimum_order_posted) or output_error('Query failed.');
        }

        log_activity(lang(array('string'=>'contact group (name: {var:1}) was modified','vars'=>$liveform->get_field_value('name') )), $_SESSION['sessionusername']);
        $liveform->remove_form();
        $liveform_view_contact_groups = new liveform('view_contact_groups');
        $liveform_view_contact_groups->add_notice(lang('The contact group has been saved.'));
        
        header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . SOFTWARE_DIRECTORY . '/view_contact_groups.php');
        
        
    }
}
?>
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
validate_email_access($user);

validate_token_field();

// A copy needs an existing campaign profile. An id that is missing, unknown or
// sent as an array (?id[]=x) stops on "not found": the copy was made from an
// empty row, or escape() failed on the array with an error page.
$id = is_scalar($_GET['id'] ?? null) ? (int) $_GET['id'] : 0;
if (($id < 1) || ((int) db_value("SELECT COUNT(*) FROM email_campaign_profiles WHERE id = '" . $id . "'") < 1)) {
    output_error(lang('Record not found.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.', 404);
}

// The second press of a double click opens the copy already made.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/duplicate_once.php');
pg_duplicate_open_repeat('email_campaign_profile', $id);

// A profile a flow was made of is the flow's now: its address leads there.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/campaign_profile_switch.php');
pg_profile_flow_screen_go($id);

$email_campaign_profile = db_item(
    "SELECT
        name,
        action,
        action_item_id,
        subject,
        format,
        body,
        page_id,
        from_name,
        from_email_address,
        reply_email_address,
        bcc_email_address,
        schedule_time,
        schedule_length,
        schedule_unit,
        schedule_period,
        schedule_base,
        purpose,
        created_user_id
    FROM email_campaign_profiles
    WHERE id = '" . e($_GET['id']) . "'");

// A basic user only sees and edits the profiles they created; the copy
// follows the same rule as edit_email_campaign_profile.php.
if (
    (USER_ROLE == 3)
    && (USER_ID != $email_campaign_profile['created_user_id'])
) {
    log_activity(lang('access denied to duplicate campaign profile because user does not have access to it'), $_SESSION['sessionusername']);
    output_error(lang('Access denied') . '. <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
}

$original_name = $email_campaign_profile['name'];

$email_campaign_profile['name'] = get_unique_name(array(
    'name' => $email_campaign_profile['name'],
    'type' => 'email_campaign_profile'));

// The copy always starts disabled: it shares the original's action, subject
// and body, so an enabled copy would send every customer the same e-mail twice
// on each trigger until one of them is disabled.
db(
    "INSERT INTO email_campaign_profiles (
        name,
        enabled,
        action,
        action_item_id,
        subject,
        format,
        body,
        page_id,
        from_name,
        from_email_address,
        reply_email_address,
        bcc_email_address,
        schedule_time,
        schedule_length,
        schedule_unit,
        schedule_period,
        schedule_base,
        purpose,
        created_user_id,
        created_timestamp,
        last_modified_user_id,
        last_modified_timestamp)
    VALUES (
        '" . e($email_campaign_profile['name']) . "',
        '0',
        '" . e($email_campaign_profile['action']) . "',
        '" . e($email_campaign_profile['action_item_id']) . "',
        '" . e($email_campaign_profile['subject']) . "',
        '" . e($email_campaign_profile['format']) . "',
        '" . e($email_campaign_profile['body']) . "',
        '" . e($email_campaign_profile['page_id']) . "',
        '" . e($email_campaign_profile['from_name']) . "',
        '" . e($email_campaign_profile['from_email_address']) . "',
        '" . e($email_campaign_profile['reply_email_address']) . "',
        '" . e($email_campaign_profile['bcc_email_address']) . "',
        '" . e($email_campaign_profile['schedule_time']) . "',
        '" . e($email_campaign_profile['schedule_length']) . "',
        '" . e($email_campaign_profile['schedule_unit']) . "',
        '" . e($email_campaign_profile['schedule_period']) . "',
        '" . e($email_campaign_profile['schedule_base']) . "',
        '" . e($email_campaign_profile['purpose']) . "',
        '" . USER_ID . "',
        UNIX_TIMESTAMP(),
        '" . USER_ID . "',
        UNIX_TIMESTAMP())");

$new_id = mysqli_insert_id(db::$con);

log_activity(lang(array('string'=>'{var:1} ({var:2}) was duplicated','vars'=>array(lang('campaign profile'), $original_name) )), $_SESSION['sessionusername']);

include_once('liveform.class.php');
$liveform = new liveform('edit_email_campaign_profile');
$liveform->add_notice(lang('The campaign profile has been duplicated, and you are now editing the duplicate.') . ' ' . lang('The copy is disabled and sends nothing until you enable it.'));

$copy_url = PATH . SOFTWARE_DIRECTORY . '/edit_email_campaign_profile.php?id=' . $new_id;
pg_duplicate_remember('email_campaign_profile', $id, $new_id, $copy_url, $liveform);

go($copy_url);
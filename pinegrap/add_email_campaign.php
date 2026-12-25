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

// set memory limit to unlimited
pg_ini_set('memory_limit', '-1');
require_once(dirname(__FILE__) . '/includes/forms/email_campaign_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_campaign_recipients.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_campaign_create.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_campaign_got.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/campaign_content.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/campaign_merge_fields.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_saved_once.php');
$user = validate_user();
validate_email_access($user);

// The page is one value; one sent as an array (?page_id[]=x) counts as not
// given: it ended in an error page.
pg_request_single_values(array('page_id', 'got_campaign_id', 'got_count'));

// The lines under "People who got a campaign", asked when one is chosen.
if (!$_POST && isset($_GET['got_count'])) {
    $got_count_id = pg_email_campaign_got_id($user, $_GET['got_count']);

    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: private, no-store');

    if ($got_count_id === 0) {
        http_response_code(404);
    }

    echo json_encode(array('html' => ($got_count_id > 0) ? pg_email_campaign_got_lines_html($user, $got_count_id, 'commercial') : ''));
    exit;
}

// Refusals of the posted form, keyed by field. With any, the form is drawn
// again below with what was posted, the refusals listed above it.
$errors = array();
$groups = array();
$entered_email_address = '';
// The campaign whose people get this one: from the address (Edit Campaign's
// "Send a correction"), or as posted.
$got_campaign_id = $_POST ? 0 : pg_email_campaign_got_id($user, $_GET['got_campaign_id'] ?? 0);
$body_kind = null;
$start_time = array('value' => '', 'error' => '');

if ($_POST) {
    validate_token_field();
    pg_form_saved_once_open('add_email_campaign');

    // The format and purpose are ones the form offers, and the subject and
    // addresses are checked before anything is stored: a campaign without
    // a sender address only failed later, at every delivery.
    // The body kind names the format: a design and pasted HTML are HTML, a
    // pasted body without a page.
    $body_kind = pg_campaign_content_posted_kind($_POST);
    $_POST['format'] = ($body_kind !== null) ? pg_campaign_content_format($body_kind) : null;
    $_POST['purpose'] = pg_email_campaign_allowed_value('purpose', $_POST['purpose'] ?? null);
    $_POST['page_id'] = (isset($_POST['page_id']) && is_scalar($_POST['page_id'])) ? (string) $_POST['page_id'] : '';

    // The sender name and the body are text: one posted as an array
    // (from_name[]=x) was stored as 'Array'. The sender name goes into the
    // From header, so it is trimmed like the subject and the addresses.
    $_POST['from_name'] = trim(pg_email_campaign_posted_text($_POST, 'from_name'));
    $_POST['body'] = pg_email_campaign_posted_text($_POST, 'body');

    foreach (array('from_email_address', 'reply_email_address', 'entered_email_address') as $address_field) {
        if (is_string($_POST[$address_field] ?? null)) {
            $_POST[$address_field] = pg_email_address_pasted(trim($_POST[$address_field]));
        }
    }

    $errors = pg_email_campaign_field_errors(array(
        'subject' => $_POST['subject'] ?? '',
        'from_email_address' => $_POST['from_email_address'] ?? '',
        'reply_email_address' => $_POST['reply_email_address'] ?? '',
    ));

    if ($_POST['format'] === null) {
        $errors['format'] = lang('Select a format.');
    }

    if ($_POST['purpose'] === null) {
        $errors['purpose'] = lang('Select a purpose.');
    }

    $_POST['subject'] = trim(pg_email_campaign_posted_text($_POST, 'subject'));
    $_POST['from_email_address'] = trim(pg_email_campaign_posted_text($_POST, 'from_email_address'));
    $_POST['reply_email_address'] = trim(pg_email_campaign_posted_text($_POST, 'reply_email_address'));

    // A send time that is not one was stored as the zero date, which the
    // campaign job reads as due at once: the schedule was lost unseen.
    $start_time = pg_email_campaign_start_time($_POST['start_time'] ?? '');

    if ($start_time['error'] !== '') {
        $errors['start_time'] = $start_time['error'];
    }

    // Pasted HTML: cleaned by the outgoing mode before anything else, so an
    // empty or refused paste stops here.
    $pasted_html = '';

    if ($body_kind === 'html') {
        $pasted_html = pg_email_campaign_pasted_html(pg_email_campaign_posted_text($_POST, 'html_body'));

        if ($pasted_html === '') {
            $errors['html_body'] = lang('Paste the HTML of the e-mail: nothing that can be sent was left of it.');
        }
    }

    // A plain text body with nothing written mailed every recipient an empty
    // message once the campaign was ready.
    if (($body_kind === 'text') && (trim($_POST['body']) === '')) {
        $errors['body'] = lang('Type the e-mail body.');
    }

    // A design needs a page the user may view.
    if ($body_kind === 'design') {
        // if the user did not select a page, then refuse
        if ($_POST['page_id'] == '') {
            $errors['page_id'] = lang('Please select a page for the body of the campaign.');

        } else {
            // get folder id for selected page in order to check if user has access to view content in folder
            $query = "SELECT page_folder FROM page WHERE page_id = ?";
            $result = db_q($query, array((string) $_POST['page_id'])) or output_error('Query failed.');
            $row = mysqli_fetch_assoc($result);

            // A page that does not exist (a stale form, a hand-made post) stored
            // a ready campaign with an empty body.
            if (!$row) {
                $errors['page_id'] = lang('Please select a page for the body of the campaign.');

            // if the user does not have view access to the selected page's folder, then log activity and refuse
            } elseif (check_view_access($row['page_folder']) == false) {
                log_activity(lang('access denied for user to send a page for a campaign, because user does not have view access to the page'), $_SESSION['sessionusername']);
                $errors['page_id'] = lang('You are not authorized to send that page for the body of the campaign.');
            }
        }
    }

    // The included and excluded groups as the form posts them
    // (contact_group_<id>), and the one entered address.
    foreach ($_POST as $name => $value) {
        if ((preg_match('/^contact_group_(\d+)$/', (string) $name, $match) === 1) && is_string($value)) {
            $groups[(int) $match[1]] = $value;
        }
    }

    $entered_email_address = is_string($_POST['entered_email_address'] ?? null) ? $_POST['entered_email_address'] : '';

    if (($entered_email_address !== '') && (validate_email_address($entered_email_address) == false)) {
        $errors['entered_email_address'] = lang('The address you entered under Also send message to the following e-mail address is not valid.');
    }

    $got_posted = pg_email_campaign_posted_text($_POST, 'got_campaign_id');
    $got_campaign_id = pg_email_campaign_got_id($user, $got_posted);

    if (($got_posted !== '') && ($got_campaign_id === 0)) {
        $errors['got_campaign_id'] = lang('The campaign chosen under People who got a campaign cannot be used: it is being sent, reached nobody or is no longer there. Choose another.');
    }

    // The recipients are picked once the rest of the form is right.
    if (!$errors) {
        $picked = pg_email_campaign_pick_recipients($user, $_POST['purpose'], $groups, $entered_email_address, $got_campaign_id);

        if ($picked === false) {
            output_error(lang('Query failed.'));
        }

        // if there are no recipients, refuse
        if (!$picked['recipients']) {
            $errors['recipients'] = lang('Please select at least one recipient.');
        }
    }

    if (!$errors) {
        // A plain text or pasted body is stored without a page.
        if ($body_kind !== 'design') {
            $_POST['page_id'] = '0';
        }

        // if plain text was selected for the format, then store body in variable
        if ($_POST['format'] == 'plain_text') {
            $body = $_POST['body'];

        // Pasted HTML gets the same base, tracking code and footer as a design.
        } elseif ($body_kind === 'html') {
            $body = pg_email_campaign_prepare_html_body($pasted_html, $_POST['subject']);

        // else HTML was selected for the format, so prepare body and store in variable
        } else {
            // The page as its recipients may read it: nothing of the sender's
            // session (token, account widgets) goes into the e-mail.
            $body = pg_email_campaign_design_body($_POST['page_id']);
        }

        $email_campaign_id = pg_email_campaign_insert(array(
            'from_name'           => $_POST['from_name'],
            'from_email_address'  => $_POST['from_email_address'],
            'reply_email_address' => $_POST['reply_email_address'],
            'subject'             => $_POST['subject'],
            'format'              => $_POST['format'],
            'body'                => $body,
            'page_id'             => $_POST['page_id'],
            'start_time'          => $start_time['value'],
            'purpose'             => $_POST['purpose'],
            // Stored paused: it is looked at, tested and given its send time on
            // Edit Campaign, and is sent from there.
            'status'              => 'paused',
            'got_campaign_id'     => $got_campaign_id,
        ), $picked, $user['id']);

        if (!$email_campaign_id) {
            output_error(lang('Query failed.'));
        }

        $log_page = '';

        // if a design was chosen, then add page info to log message
        if ($body_kind === 'design') {
            $log_page = ', ' . lang('page') . ': ' . get_page_name($_POST['page_id']);
        }

        log_activity(lang(array('string'=>'campaign (subject: {var:1}) was created','vars'=>$_POST['subject'] . $log_page)), $_SESSION['sessionusername']);

        include_once('liveform.class.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_campaign_words.php');
        $edit_liveform = new liveform('edit_email_campaign');
        $edit_liveform->add_notice(h(pg_email_campaign_created_text(email_campaign_job_enabled())));

        pg_form_saved_once_remember('add_email_campaign', PATH . SOFTWARE_DIRECTORY . '/edit_email_campaign.php?id=' . (int) $email_campaign_id, 'edit_email_campaign');

        // open the new campaign on Edit Campaign
        header('Location: ' . URL_SCHEME . $_SERVER['HTTP_HOST'] . PATH . SOFTWARE_DIRECTORY . '/edit_email_campaign.php?id=' . (int) $email_campaign_id);
        exit;
    }
}

// The form: empty on the first visit, what was posted after a refusal.
$posted = (bool) $_POST;

// A page passed in the address (a page's "Send as campaign") is the
// design chosen; without one the design is still the first kind shown.
$output_body_kind = ($body_kind !== null) ? $body_kind : 'design';
$output_preview = '';
$output_edit_url = '';

if ($posted) {
    $output_body = $_POST['body'];
    $output_html = pg_email_campaign_posted_text($_POST, 'html_body');
} else {
    $output_body = '';
    $output_html = '';

    $plain_text_email_campaign_footer = db_value("SELECT plain_text_email_campaign_footer FROM config");

    if ($plain_text_email_campaign_footer != '') {
        $output_body =
            "\n" .
            "\n" .
            "\n" .
            $plain_text_email_campaign_footer;
    }
}

// The design is the page picker field (kind page_view: any page the
// sender may view, searched as typed). A page passed in the address
// (a page's "Send as campaign") or posted is drawn chosen, with its preview.
$output_page_id = (string) (int) ($posted ? $_POST['page_id'] : ($_GET['page_id'] ?? ''));

if ($output_page_id !== '0') {
    $result = db_q("SELECT page_name, page_folder, page_style FROM page WHERE page_id = ?", array($output_page_id)) or output_error('Query failed.');
    $row = mysqli_fetch_assoc($result);

    if ($row && check_view_access($row['page_folder'])) {
        $output_preview = OUTPUT_PATH . encode_url_path($row['page_name']) . '?edit=no&email=true';
        $output_edit_url = check_edit_access($row['page_folder']) ? pg_page_edit_url(array('page_id' => $output_page_id, 'page_style' => $row['page_style'])) : '';
    } else {
        // A page the user may not view is not drawn chosen again.
        $output_page_id = '';
    }
} else {
    $output_page_id = '';
}

$output_page_field = pg_picker_field('page_view', 'page_id', $output_page_id, array('value_attributes' => array('data-pg-campaign-page' => ''))) . pg_picker_script();

// get all contact groups
$query =
    "SELECT
       id,
       name,
       email_subscription
    FROM contact_groups
    ORDER BY name";
$result = mysqli_query(db::$con, $query) or output_error('Query failed.');

$output_contact_group_rows = '';
// Counted for the note shown when no group is listed.
$site_group_count = 0;
$reachable_group_count = 0;
$listed_group_count = 0;

// loop through all contact groups
while ($row = mysqli_fetch_assoc($result)) {
    $id = $row['id'];
    $name = $row['name'];
    $site_group_count++;

    // if user has access to contact group, then include this contact group
    if (validate_contact_group_access($user, $id) == true) {
        $reachable_group_count++;

        // count the contacts with an address and those opted in: both are
        // shown, so a change of purpose needs no reload
        $result_count = db_q(pg_email_campaign_group_count_query($row['email_subscription'] == 1), array((string) $id)) or output_error('Query failed.');
        $counts = mysqli_fetch_assoc($result_count);

        // if contact group has at least one contact with an address
        if ((int) $counts['total'] > 0) {
            $listed_group_count++;

            // The choice posted for the group, ignored when none.
            $choice = $groups[(int) $id] ?? 'ignored';

            if (!in_array($choice, array('included', 'excluded'), true)) {
                $choice = 'ignored';
            }

            $checked = function ($value) use ($choice) {
                return ($choice === $value) ? ' checked="checked"' : '';
            };

            $output_contact_group_rows .=
                '<tr>
                    <td><div><span id="contact_group_name_' . $id . '">' . pg_email_campaign_group_label($name, $counts['total'], $counts['opted_in']) . '</span>' . pg_email_campaign_pick_group_note($id) . '</div></td>
                    <td class="text-center" data-label="' . h(lang('Ignore')) . '"><div class="form-field d-inline-grid"><input class="radio" type="radio" name="contact_group_' . $id . '" value="ignored" aria-labelledby="contact_group_name_' . $id . ' contact_group_ignore"' . $checked('ignored') . ' /></div></td>
                    <td class="text-center" data-label="' . h(lang('Include')) . '"><div class="form-field d-inline-grid"><input class="radio" type="radio" name="contact_group_' . $id . '" value="included" aria-labelledby="contact_group_name_' . $id . ' contact_group_include"' . $checked('included') . ' /></div></td>
                    <td class="text-center" data-label="' . h(lang('Exclude')) . '"><div class="form-field d-inline-grid"><input class="radio" type="radio" name="contact_group_' . $id . '" value="excluded" aria-labelledby="contact_group_name_' . $id . ' contact_group_exclude"' . $checked('excluded') . ' /></div></td>
                </tr>';
        }
    }
}

// if there is at least one contact group to show, then prepare to output contact groups
if ($output_contact_group_rows != '') {
    $output_contact_groups =
        '<p class="pg-field-help mt-0" id="contact_groups_help">' . lang('Mark Include for each group that gets the message; Exclude keeps a group\'s contacts out even when they are in an included group.') . '</p>
        <div class="mb-3">
            <table class="table pg-campaign-groups" aria-describedby="contact_groups_help">
                <thead>
                    <tr>
                        <th scope="col"><span class="visually-hidden">' . lang('Contact Group') . '</span></th>
                        <th id="contact_group_ignore" scope="col" class="text-center">' . lang('Ignore') . '</th>
                        <th id="contact_group_include" scope="col" class="text-center">' . lang('Include') . '</th>
                        <th id="contact_group_exclude" scope="col" class="text-center">' . lang('Exclude') . '</th>
                    </tr>
                </thead>
                <tbody>
                ' . $output_contact_group_rows . '
                </tbody>
            </table>
        </div>';
} else {
    // A plain note saying what is missing; the entered address below still
    // takes the message.
    $output_contact_groups = pg_email_campaign_recipients_note_html(pg_email_campaign_recipients_note(
        $site_group_count,
        $reachable_group_count,
        $listed_group_count,
        validate_contacts_access($user, true),
        ((int) $user['role'] < 3)
    ));
}

print

pg_page_shell(
    array(
        'title'=> lang('Create Campaign'),
        'extra classes'=>'campaign pg-measure-edit',
        'icon'=>'campaign',
        'heading'=> lang('Create Campaign'),
        'heading_description' => lang('Create a new e-mail campaign to send to all subscribers in selected contact groups.'),
        'cancel'=>array('enable'=>'true','url'=>'view_email_campaigns.php'),
        'breadcrumb' => array(
            array('label' => lang('My Campaigns'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_email_campaigns.php'),
            array('label' => lang('Create Campaign')),
        ),
    )
) . '
<main id="content" class="container-fluid">
            ' . pg_email_campaign_refusals_alert($errors) . '
            <form name="form" action="add_email_campaign.php" method="post" >
                ' . get_token_field() . pg_form_saved_once_field() . '
                ' . pg_email_campaign_layout(
                    pg_campaign_content_card(array(
                        'mode'         => 'add',
                        'kind'         => $output_body_kind,
                        'subject'      => $posted ? $_POST['subject'] : '',
                        'page_field'   => $output_page_field,
                        'edit_url'     => $output_edit_url,
                        'html'         => $output_html,
                        'text'         => $output_body,
                        'preview'      => $output_preview,
                        // Making a design is a designer's job (add_system_style.php).
                        'new_design'   => ((int) $user['role'] <= 1),
                        'fields_help'  => pg_campaign_fields_help('email'),
                    )) . pg_email_campaign_card(
                        lang('Recipients'),
                        '<div class="col-12 my-3">
                            ' . $output_contact_groups . '
                        </div>
                        ' . pg_email_campaign_got_field($user, $got_campaign_id, ($posted && ($_POST['purpose'] !== null)) ? $_POST['purpose'] : 'commercial', isset($errors['got_campaign_id'])) . '
                        <div class="col-12 md:col-6 my-3">
                            <label class="form-label pg-field-label" for="entered_email_address">' . lang('Also send message to the following e-mail address') . '</label>
                            <input type="text" class="pg-input" id="entered_email_address" name="entered_email_address" maxlength="100" inputmode="email" data-inputmask-alias="email" value="' . h($entered_email_address) . '" aria-describedby="entered_email_address_help">
                            <div class="pg-field-help" id="entered_email_address_help">' . lang('One address, such as your own to see the message arrive.') . '</div>
                        </div>'
                    ) . pg_email_campaign_from_card($posted ? array(
                        'from_name' => $_POST['from_name'],
                        'from_email_address' => $_POST['from_email_address'],
                        'reply_email_address' => $_POST['reply_email_address'],
                    ) : array(
                        'from_name' => ORGANIZATION_NAME,
                        'from_email_address' => $user['email_address'],
                        'reply_email_address' => $user['email_address'],
                    )),
                    // A refused send time is drawn back as it was typed.
                    pg_email_campaign_schedule_card(
                        $posted ? $start_time['value'] : '',
                        false,
                        null,
                        ($posted && ($start_time['error'] !== '')) ? pg_email_campaign_posted_text($_POST, 'start_time') : null,
                        // Create stores the campaign paused.
                        true
                    )
                        . pg_email_campaign_purpose_card(($posted && ($_POST['purpose'] !== null)) ? $_POST['purpose'] : 'commercial'),
                    '<button type="submit" id="create_button" name="submit_create" value="Create" class="btn my-1  btn-solid theme-success "><span class="bi bi-plus-circle me-3"></span><span class="pg-btn-label">' . lang(array('string'=>'Create') ) . '</span></button>'
                ) . '
            </form>
            ' . pg_campaign_content_script() . pg_email_campaign_got_script() . '
</main>' .
output_footer();

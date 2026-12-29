<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Create and edit an SMS campaign: its text, the contact groups it goes to
 * and when it is sent (kept as a draft, now, or at a time). A queued or
 * cancelled campaign is shown read-only; a scheduled one can be cancelled.
 * The general job queues it (includes/fn/sms_campaigns.php). The cards are
 * the e-mail campaign form's (includes/forms/email_campaign_form.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/sms_campaigns.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/campaign_hold.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/campaign_merge_fields.php');
require_once(dirname(__FILE__) . '/includes/forms/email_campaign_form.php');

$user = validate_user();
validate_email_access($user);

if (!pg_sms_campaigns_ready()) {
    output_error(lang('The SMS campaigns are not available yet; run the upgrade.'));
}

// A field posted as a list counts as not given: trim() of a list start_at
// stopped the request, a cast name or text read "Array".
pg_request_single_values(array('id', 'name', 'body', 'send', 'start_at'));

$id = is_scalar($_REQUEST['id'] ?? null) ? (int) $_REQUEST['id'] : 0;

$campaign = array(
    'id' => 0, 'name' => '', 'body' => '', 'status' => 'draft', 'start_at' => 0,
    'queued_count' => 0, 'refused_count' => 0, 'queued_at' => 0, 'created_by' => $user['id'],
);
$choices = array();

if ($id) {
    $result = db_q("SELECT * FROM sms_campaigns WHERE id = ?", array((string) $id)) or output_error('Query failed.');
    $campaign = mysqli_fetch_assoc($result);

    if (!$campaign) {
        output_error(lang('The SMS campaign could not be found.') . ' <a href="view_email_campaigns.php?channel=sms">' . lang('Go back') . '</a>.');
    }

    if (($user['role'] == 3) && ((int) $campaign['created_by'] !== (int) $user['id'])) {
        log_activity(lang('access denied to edit an SMS campaign because the user did not create it'), $_SESSION['sessionusername']);
        output_error(lang('You do not have access to this SMS campaign.'));
    }

    $result = db_q("SELECT contact_group_id, type FROM contact_groups_sms_campaigns_xref WHERE sms_campaign_id = ?", array((string) $id)) or output_error('Query failed.');

    while ($row = mysqli_fetch_assoc($result)) {
        $choices[(int) $row['contact_group_id']] = $row['type'];
    }
}

$readonly = !in_array($campaign['status'], array('draft', 'ready', 'paused'), true);

// The room the text has: the SMS layer appends the sender identity and the
// type label before it applies its length limit.
$body_limit = pg_sms_campaign_body_limit(pg_sms_marketing_settings());
$groups = pg_sms_campaign_groups($user);
$errors = array();
$ask_unfilled = false;

// "Stop Sending" on a campaign whose texts are going out. The button's screen
// has no other form.
if (isset($_POST['submit_stop']) && $id) {
    validate_token_field();

    $stopped = pg_sms_campaign_stop($id, $user['id']);
    $liveform = new liveform('view_email_campaigns');

    if ($stopped > 0) {
        log_activity(lang(array('string' => 'SMS campaign stopped: {var:1} ({var:2} waiting messages were not sent)', 'vars' => array($campaign['name'], pg_format_number($stopped, 0)))), $_SESSION['sessionusername']);
        $liveform->add_notice(lang(array('string' => 'The SMS campaign was stopped: {var:1} waiting messages will not be sent.', 'vars' => array(pg_format_number($stopped, 0)))));
    } else {
        $liveform->add_error(lang('Nothing was stopped: no message of the SMS campaign waits any more.'));
    }

    header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/view_email_campaigns.php?channel=sms&state=finished');
    exit;
}

$send = in_array($campaign['status'], array('ready', 'paused'), true) ? 'at' : 'draft';
$start_text = ((int) $campaign['start_at'] > 0) ? prepare_form_data_for_output(date('Y-m-d H:i:s', (int) $campaign['start_at']), 'date and time') : '';

if ($_POST && !$readonly) {
    validate_token_field();

    if (isset($_POST['submit_cancel']) && $id && ($campaign['status'] === 'ready')) {
        $cancelled = pg_sms_campaign_cancel($id, $user['id']);

        if ($cancelled === -1) {
            output_error('Query failed.');
        }

        // Nothing was cancelled when the job claimed the campaign after it was
        // read: it is no longer ready, so there is nothing to log.
        $liveform = new liveform('view_email_campaigns');

        if ($cancelled === 1) {
            log_activity(lang(array('string' => 'SMS campaign cancelled: {var:1}', 'vars' => array($campaign['name']))), $_SESSION['sessionusername']);
            $liveform->add_notice(lang('The SMS campaign was cancelled.'));
        } else {
            $liveform->add_error(lang('The SMS campaign was not cancelled: it was queued, cancelled or deleted before.'));
        }

        header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/view_email_campaigns.php?channel=sms');
        exit;
    }

    // The two answers to a held campaign (pg_campaign_held_card()); the form
    // below is not posted.
    if (isset($_POST['held_answer'])) {
        $held_answer = is_string($_POST['held_answer']) ? $_POST['held_answer'] : '';
        $liveform = new liveform('view_email_campaigns');

        if (($held_answer === 'send') && (pg_sms_campaign_sender_refusal($user['id'], array('id' => $id, 'created_user_id' => $campaign['created_by'])) !== '')) {
            $liveform->add_error(h(pg_email_campaign_sender_refused_text('sms')));
        } elseif (($held_answer === 'send') && pg_campaign_unfilled_unread(pg_campaign_unfilled_fields('sms', $campaign), $_POST['unfilled_shown'] ?? '')) {
            // Not released: the screen names the fields first.
            header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/edit_sms_campaign.php?id=' . $id . '&unfilled=ask');
            exit;
        } elseif (!pg_sms_campaign_held_answer($id, $held_answer, $user['id'], time())) {
            $liveform->add_error(lang('Nothing was changed: the campaign is no longer paused.'));
        } elseif ($held_answer === 'send') {
            log_activity(lang(array('string' => 'SMS campaign released to be sent now: {var:1}', 'vars' => array($campaign['name']))), $_SESSION['sessionusername']);
            $liveform->add_notice(lang('The campaign goes out with the next run of the scheduled task.'));
        } else {
            log_activity(lang(array('string' => 'SMS campaign cancelled: {var:1}', 'vars' => array($campaign['name']))), $_SESSION['sessionusername']);
            $liveform->add_notice(lang('The SMS campaign was cancelled.'));
        }

        header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/view_email_campaigns.php?channel=sms');
        exit;
    }

    // The time as the date and time picker writes it, read in the site's
    // time zone; null when it is not a date and time.
    $start_text = trim((string) ($_POST['start_at'] ?? ''));
    $parsed = ($start_text === '') ? '' : prepare_form_data_for_input($start_text, 'date and time');
    $start_at = preg_match('/^(\d{4})-(\d{2})-(\d{2}) (\d{2}):(\d{2})$/', $parsed, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1])
        && ((int) $m[4] < 24) && ((int) $m[5] < 60) ? strtotime($parsed . ':00') : null;

    $decision = pg_sms_campaign_decide($_POST, array_keys($groups), time(), ($start_at === false) ? null : $start_at, $body_limit, $id ? pg_sms_campaign_saved_groups($id) : array());
    $errors = $decision['errors'];

    // Fields the texts would carry as written, not shown to the person yet: a
    // save that sends or schedules draws the form once more with them named.
    $ask_unfilled = !$errors && ($decision['values']['status'] === 'ready')
        && pg_campaign_unfilled_unread(pg_campaign_unfilled_fields('sms', $decision['values']), $_POST['unfilled_shown'] ?? '');

    if (!$errors && !$ask_unfilled) {
        $saved = pg_sms_campaign_save($id, $decision['values'], $user['id']);

        // Queued by the job, cancelled or deleted after this screen read it:
        // nothing was written, and the campaign is shown as it now stands.
        if ($saved === -1) {
            $liveform = new liveform('view_email_campaigns');
            $liveform->add_error(lang('The SMS campaign was queued, cancelled or deleted before your changes could be saved. They were not saved.'));

            header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/view_email_campaigns.php?channel=sms');
            exit;
        }

        if (!$saved) {
            output_error('Query failed.');
        }

        log_activity(lang(array('string' => 'SMS campaign saved: {var:1}', 'vars' => array($decision['values']['name']))), $_SESSION['sessionusername']);

        $liveform = new liveform('view_email_campaigns');
        // Scheduled by somebody who may not send it: said now, not first at
        // its send time.
        $refused_text = pg_campaign_save_refused_text(
            pg_sms_campaign_sender_refusal($user['id'], array('id' => $saved, 'created_user_id' => $campaign['created_by'])),
            $decision['values']['status'], 'sms');

        if ($refused_text !== '') {
            $liveform->add_notice(lang('The campaign has been saved.'));
            $liveform->add_warning(h($refused_text));
        } else {
            $liveform->add_notice(($decision['values']['status'] === 'ready')
                ? lang('The SMS campaign was scheduled. The scheduled job queues it at its time.')
                : lang('The SMS campaign was saved as a draft.'));
        }

        header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/view_email_campaigns.php?channel=sms');
        exit;
    }

    // Shown again with what was posted.
    $campaign['name'] = (string) ($_POST['name'] ?? '');
    $campaign['body'] = (string) ($_POST['body'] ?? '');
    $send = (string) ($_POST['send'] ?? 'draft');
    $choices = array();

    foreach (array_keys($groups) as $group_id) {
        $choice = $_POST['contact_group_' . $group_id] ?? 'ignored';
        $choices[$group_id] = is_scalar($choice) ? (string) $choice : 'ignored';
    }
}

$statuses = pg_sms_campaign_statuses();

// The text card.
if ($readonly) {
    $output_message =
        '<div class="col-12 my-3"><div class="form-label">' . lang('Name') . '</div><p>' . h($campaign['name']) . '</p></div>
        <div class="col-12 my-3"><div class="form-label">' . lang('Text') . '</div><p style="white-space: pre-wrap">' . h($campaign['body']) . '</p></div>';
} else {
    $output_message =
        '<div class="col-12 my-3">
            <label class="form-label" for="name">' . lang('Name') . '</label>
            <input type="text" class="form-control" id="name" name="name" maxlength="100" value="' . h($campaign['name']) . '">
            <div class="form-text">' . lang('Only shown in the panel.') . '</div>
        </div>
        <div class="col-12 my-3">
            <label class="form-label" for="body">' . lang('Text') . '</label>
            <textarea class="form-control" id="body" name="body" rows="5" data-pg-sms-limit="' . (int) $body_limit . '" aria-describedby="body_help body_fields_help body_count">' . h($campaign['body']) . '</textarea>
            <div class="form-text" id="body_help">' . lang('The sender identity and the type label from Site Settings › Communication › SMS messages are added below the text of every message.') . '</div>
            <div class="form-text" id="body_fields_help">' . h(pg_campaign_fields_help('sms')) . '</div>
            <div class="form-text" id="body_count" aria-live="polite" data-pg-sms-template="' . h(lang('{var:1} characters left')) . '"></div>
        </div>
        <script>
            (function () {
                var box = document.getElementById(\'body\');
                var count = document.getElementById(\'body_count\');
                var limit = parseInt(box.getAttribute(\'data-pg-sms-limit\'), 10);

                // Characters as the server counts them: a line break is one,
                // an emoji is one. The box has no maxlength, which counts
                // UTF-16 units (an emoji is two) and would stop typing while
                // the counter still shows room; the save check enforces it.
                function update() {
                    var used = Array.from(box.value.replace(/\r\n?/g, \'\n\').trim()).length;
                    count.textContent = count.getAttribute(\'data-pg-sms-template\').replace(\'{var:1}\', String(limit - used));
                    count.classList.toggle(\'text-danger\', used > limit);
                }

                box.addEventListener(\'input\', update);
                update();
            })();
        </script>';
}

// The contact group card: the e-mail campaign's Ignore, Include and Exclude
// table; a read-only campaign lists its groups.
$output_group_rows = '';

foreach ($groups as $group_id => $group_name) {
    $choice = $choices[$group_id] ?? 'ignored';

    if ($readonly) {
        if ($choice !== 'ignored') {
            $output_group_rows .= '<tr><td>' . h($group_name) . '</td><td>' . (($choice === 'included') ? lang('Include') : lang('Exclude')) . '</td></tr>';
        }

        continue;
    }

    $output_group_rows .= '<tr><td id="contact_group_name_' . $group_id . '">' . h($group_name) . '</td>';

    foreach (array('ignored' => 'contact_group_ignore', 'included' => 'contact_group_include', 'excluded' => 'contact_group_exclude') as $value => $heading) {
        $output_group_rows .=
            '<td class="text-center"><div class="form-field d-inline-grid"><input class="radio" type="radio" name="contact_group_' . $group_id . '" value="' . $value . '" aria-labelledby="contact_group_name_' . $group_id . ' ' . $heading . '"' . (($choice === $value) ? ' checked="checked"' : '') . ' /></div></td>';
    }

    $output_group_rows .= '</tr>';
}

if ($output_group_rows === '') {
    $output_groups = '<div class="alert theme-secondary"><p class="mb-0">' . lang('No contact group.') . '</p></div>';
} elseif ($readonly) {
    $output_groups = '<div class="table-responsive"><table class="table"><tbody>' . $output_group_rows . '</tbody></table></div>';
} else {
    $output_groups =
        '<div class="alert theme-primary"><p class="mb-0">' . lang('Send the message to the contacts with a mobile number in my selected contact groups.') . '</p></div>
        <div class="table-responsive"><table class="table">
            <thead><tr>
                <th><span class="visually-hidden">' . lang('Contact Group') . '</span></th>
                <th id="contact_group_ignore" class="text-center">' . lang('Ignore') . '</th>
                <th id="contact_group_include" class="text-center">' . lang('Include') . '</th>
                <th id="contact_group_exclude" class="text-center">' . lang('Exclude') . '</th>
            </tr></thead>
            <tbody>' . $output_group_rows . '</tbody>
        </table></div>';
}

// The delivery card.
$waiting = 0;

if ($readonly) {
    $output_delivery =
        pg_sms_campaign_status_row(lang('Status'), h($statuses[$campaign['status']] ?? $campaign['status']));

    if ((int) $campaign['start_at'] > 0) {
        $output_delivery .=
            pg_sms_campaign_status_row(lang('Send Time'), get_relative_time(array('timestamp' => (int) $campaign['start_at'])));
    }

    if ((int) ($campaign['queued_at'] ?? 0) > 0) {
        $output_delivery .=
            pg_sms_campaign_status_row(lang('Queued for sending'), get_relative_time(array('timestamp' => (int) $campaign['queued_at'])));
    }

    if (pg_sms_campaign_has_result($campaign)) {
        $outbox = pg_sms_campaign_outbox_counts($campaign['id']);

        // A message that expired unsent is not counted as queued.
        $counts = pg_sms_campaign_result_counts($campaign['queued_count'], $outbox);
        $waiting = ($campaign['status'] === 'queued') ? (int) ($outbox['queued'] ?? 0) : 0;
        $queue_text = $outbox ? pg_sms_campaign_queue_words($counts, $campaign['queued_at'], time())['text'] : '';

        // The reasons the queue keeps, so the sender learns whether to mend the
        // connection or the people refuse such messages.
        $output_problems = '';

        foreach (pg_sms_campaign_problem_lines(pg_sms_campaign_problems($campaign['id'])) as $problem_line) {
            $output_problems .= '<p class="small fg-danger mb-0 text-break">' . h($problem_line) . '</p>';
        }

        if (($output_problems !== '') && ($user['role'] <= 2)) {
            $output_problems .= '<p class="small mb-0"><a href="' . h(pg_settings_link('contact', 'pgset-sms')) . '">' . lang('SMS settings') . '</a></p>';
        }

        $output_delivery .=
            '<div class="col-12 my-3"><div class="form-label">' . lang('Result') . '</div><p class="mb-0">'
            . ($counts['expired']
                ? lang(array('string' => '{var:1} queued, {var:2} refused, {var:3} expired', 'vars' => array(pg_format_number($counts['queued'], 0), pg_format_number($campaign['refused_count'], 0), pg_format_number($counts['expired'], 0))))
                : lang(array('string' => '{var:1} queued, {var:2} refused', 'vars' => array(pg_format_number($counts['queued'], 0), pg_format_number($campaign['refused_count'], 0)))))
            . (($queue_text !== '') ? '<br>' . h($queue_text) : '')
            . '</p>' . $output_problems . '</div>';
    }

    // The numbers as they are kept now, whichever they were when it was queued.
    if ($campaign['status'] !== 'cancelled') {
        $contacts = pg_sms_campaign_group_contacts(pg_sms_campaign_saved_groups($id));
        $output_delivery .= pg_sms_campaign_unreadable_html(pg_sms_campaign_unreadable_pick($contacts['included'], $contacts['excluded']), $user);
    }
} else {
    $output_send_options = '';

    foreach (array('draft' => lang('Keep as a draft'), 'now' => lang('Send now'), 'at' => lang('Send at this Date & Time')) as $value => $label) {
        $output_send_options .=
            '<div class="form-field">
                <input class="radio" type="radio" id="send_' . $value . '" name="send" value="' . $value . '"' . (($send === $value) ? ' checked="checked"' : '') . ' />
                <label for="send_' . $value . '">' . $label . '</label>
            </div>';
    }

    // Before it is sent: an audience larger than the queue sends before the
    // messages expire is told how many of its numbers will get one.
    $output_reach = '';
    $chosen = array();

    foreach ($choices as $group_id => $choice) {
        if (in_array($choice, array('included', 'excluded'), true)) {
            $chosen[] = array('contact_group_id' => (int) $group_id, 'type' => $choice);
        }
    }

    if (in_array('included', array_column($chosen, 'type'), true)) {
        $contacts = pg_sms_campaign_group_contacts($chosen);
        $audience_size = count(pg_sms_campaign_audience_pick($contacts['included'], $contacts['excluded']));
        $reach = pg_sms_campaign_reach($audience_size);

        if ($reach < $audience_size) {
            $output_reach =
                '<div class="col-12 my-3"><div class="alert theme-warning" role="status"><p class="mb-0">' . h(lang(array(
                    'string' => 'Of the {var:1} numbers of the selected contact groups, about {var:2} can be sent before the messages expire after {var:3} hours.',
                    'vars'   => array(pg_format_number($audience_size, 0), pg_format_number($reach, 0), (int) (pg_sms_campaign_expiry() / 3600)),
                ))) . '</p></div></div>';
        }

        $output_reach .= pg_sms_campaign_unreadable_html(pg_sms_campaign_unreadable_pick($contacts['included'], $contacts['excluded']), $user);
    }

    $output_delivery =
        $output_reach .
        ($id ? pg_sms_campaign_status_row(lang('Status'), h($statuses[$campaign['status']] ?? $campaign['status'])) : '') . '
        <div class="col-12 my-3">
            <fieldset><legend class="form-label fs-md">' . lang('When') . '</legend>' . $output_send_options . '</fieldset>
        </div>
        <div class="col-12 my-3">
            <label class="form-label" for="start_at">' . lang('Date & Time') . '</label>
            <input value="' . h($start_text) . '" type="text" maxlength="19" class="form-control" id="start_at" name="start_at" data-pg-datetime />
            <div class="form-text">' . lang('Used with Send at this Date & Time.') . '</div>
            ' . get_date_time_picker_format() . pg_fields_script() . '
        </div>';
}

$output_errors = '';

if ($errors) {
    $output_errors = '<div class="alert theme-danger" role="alert"><p class="mb-0">' . implode('<br>', array_map('h', $errors)) . '</p></div>';
}

// Named while the campaign can still go; the marks say with the next save
// that they were read.
$unfilled = $readonly ? array() : pg_campaign_unfilled_fields('sms', $campaign);
$output_unfilled = pg_campaign_unfilled_alert($unfilled, lang('Write the text without them.'),
    $ask_unfilled
        ? lang('Nothing has been saved yet. Correct the text, or press the same button again to go on as it is.')
        : ((($_GET['unfilled'] ?? '') === 'ask') ? lang('Nothing has been sent yet.') : ''));

// A campaign held for its scheduler's right, or for being more than a day
// late, asks what to do with it.
$held = pg_sms_campaign_held($campaign, time());
$output_held = ($held === null) ? '' : pg_campaign_held_card('edit_sms_campaign.php', $id, $held,
    pg_sms_campaign_sender_refusal($user['id'], array('id' => $id, 'created_user_id' => $campaign['created_by'])) === '', 'sms', pg_campaign_unfilled_field($unfilled));

$output_buttons = '';

if (!$readonly) {
    $output_buttons =
                    pg_save_bar_return_button()
                    . (($campaign['status'] === 'ready') ? '<button type="submit" name="submit_cancel" value="Cancel" class="btn my-1 btn-solid theme-danger" data-confirm-cancels data-confirm-content="' . h(lang('This campaign will be cancelled. A cancelled campaign cannot be scheduled again.')) . '"><span class="bi bi-x-circle me-3" aria-hidden="true"></span>' . lang('Cancel Campaign') . '</button>' : '') . '
                    <button type="submit" name="submit_save" value="Save" class="btn my-1 btn-solid theme-success"><span class="bi bi-check-circle me-3" aria-hidden="true"></span>' . lang('Save') . '</button>';
}

if ($waiting > 0) {
    $output_buttons =
                    '<form action="edit_sms_campaign.php?id=' . $id . '" method="post">' . get_token_field() . '
                        <button type="submit" name="submit_stop" value="Stop" class="btn my-1 btn-solid theme-danger" data-confirm-content="' . h(lang(array('string' => 'The {var:1} messages that still wait will not be sent, and the campaign cannot be started again. What was sent already cannot be called back.', 'vars' => array(pg_format_number($waiting, 0))))) . '"><span class="bi bi-stop-circle me-3" aria-hidden="true"></span>' . lang('Stop Sending') . '</button>
                    </form>';
}

$heading = $id ? lang('Edit SMS Campaign') : lang('Create SMS Campaign');

echo
pg_page_shell(
    array(
        'title'               => $heading,
        'extra classes'       => 'campaign pg-measure-edit',
        'icon'                => 'campaign',
        'heading'             => $heading,
        'heading_description' => lang('A text message to the contacts of selected contact groups. Numbers without SMS consent, refused by İYS or without a sender identity are refused by the SMS checks.'),
        'cancel'              => array('enable' => 'true', 'url' => 'view_email_campaigns.php?channel=sms'),
        'breadcrumb'          => array(
            array('label' => lang('Campaigns'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_email_campaigns.php?channel=sms'),
            array('label' => $heading),
        ),
    )
) . '
<main id="content" class="container-fluid">
    <div class="row">
        <div class="col-12">
            ' . $output_held . $output_errors . $output_unfilled . '
            ' . ($readonly ? '' : '<form name="form" action="edit_sms_campaign.php' . ($id ? '?id=' . $id : '') . '" method="post">' . get_token_field() . pg_campaign_unfilled_field($unfilled)) . '
                ' . pg_email_campaign_layout(
                    pg_email_campaign_card(lang('SMS Message'), $output_message)
                    . pg_email_campaign_card(lang('SMS Message To My Contact Groups'), '<div class="col-12 my-3">' . $output_groups . '</div>'),
                    pg_email_campaign_card(lang('SMS Message Delivery'), $output_delivery),
                    $output_buttons
                ) . '
            ' . ($readonly ? '' : '</form>') . '
        </div>
    </div>
</main>' .
output_footer();

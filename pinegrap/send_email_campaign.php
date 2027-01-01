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
require_once(PG_FUNCTIONS_DIR . '/includes/iys/client.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_campaign_send.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/campaign_hold.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_campaign_right.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_campaign_pick.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/campaign_merge_fields.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/session_release.php');

// The window is drawn once and its script sends the next batches through the
// JSON mode (?format=json), which answers {sent, total, done, error}. A JSON
// caller gets its refusals in JSON: validate_user() redirects to the sign-in
// page, and validate_email_access(), validate_token_field() and output_error()
// print an HTML page, none of which the script can read.
$send_json = (($_GET['format'] ?? '') === 'json');

// The window is drawn without sending, so a slow mail server does not keep it
// blank; its script asks for the first batch at once. Only the reload of a
// browser without script (&batch=1) sends while it is drawn.
$send_batch = $send_json || isset($_GET['batch']);

// An ended session, a deleted or a disabled account leaves USER_LOGGED_IN
// false. The text asks to send the campaign again rather than to reload: a
// reload of this window replays its old token and ends on an HTML page.
if ($send_json && (!defined('USER_LOGGED_IN') || !USER_LOGGED_IN)) {
    send_email_campaign_json(array('error' => lang('Your session expired or you logged out. Sign in again and send the campaign again to resume it.')), 401);
}

$user = validate_user();

// The same rule and log line as validate_email_access(), answered in JSON.
if ($send_json && !(($user['role'] < 3) || $user['manage_emails'])) {
    log_activity(lang('access denied to e-mail page'), $_SESSION['sessionusername']);
    send_email_campaign_json(array('error' => lang('Access denied.')), 403);
}

validate_email_access($user);

// Sending is a change, so it carries the CSRF token like the other actions:
// both links that open this window and every request that sends the next
// batch pass it.
if ($send_json) {
    $session_token = (string) ($_SESSION['software']['token'] ?? '');
    $get_token = (isset($_GET['token']) && is_string($_GET['token'])) ? $_GET['token'] : '';
    if (($session_token === '') || !hash_equals($session_token, $get_token)) {
        send_email_campaign_json(array('error' => lang('Your session expired or you logged out. Sign in again and send the campaign again to resume it.')), 403);
    }
} else {
    validate_token_field();
}

// A campaign that is missing, unknown or sent as an array (?id[]=x) stops on
// "not found": escape() failed on the array with an error page, and a missing
// id ran the send loop on an empty row.
$id = is_scalar($_GET['id'] ?? null) ? (int) $_GET['id'] : 0;
if (($id < 1) || ((int) db_value("SELECT COUNT(*) FROM email_campaigns WHERE id = '" . $id . "'") < 1)) {
    if ($send_json) {
        send_email_campaign_json(array('error' => lang('Record not found.')), 404);
    }
    output_error(lang('Record not found.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.', 404);
}

// get e-mail campaign information
$query =
    "SELECT
        type,
        email_campaign_profile_id,
        action,
        action_item_id,
        order_id,
        calendar_event_recurrence_number,
        start_time,
        from_name,
        from_email_address,
        reply_email_address,
        bcc_email_address,
        subject,
        format,
        body,
        page_id,
        status,
        purpose,
        created_user_id,
        created_timestamp
    FROM email_campaigns
    WHERE id = ?";
$result = db_q($query, array((string) $_GET['id'])) or output_error('Query failed.');

$row = mysqli_fetch_assoc($result);

$type = $row['type'];
$email_campaign_profile_id = $row['email_campaign_profile_id'];
$action = $row['action'];
$action_item_id = $row['action_item_id'];
$calendar_event_recurrence_number = $row['calendar_event_recurrence_number'];
$from_name = $row['from_name'];
$from_email_address = $row['from_email_address'];
$reply_email_address = $row['reply_email_address'];
$bcc_email_address = $row['bcc_email_address'];
$subject_template = $row['subject'];
$format = $row['format'];
$body_template = $row['body'];
$page_id = $row['page_id'];
$status = $row['status'];
$purpose = $row['purpose'];
$email_campaign = $row;
$created_user_id = $row['created_user_id'];
$created_timestamp = $row['created_timestamp'];

// ^^order_reference_code^^ of an abandoned cart's mail.
$order_reference_code = ((int) $row['order_id'] > 0)
    ? (string) db_value("SELECT reference_code FROM orders WHERE id = '" . (int) $row['order_id'] . "'")
    : '';

// if user has a user role and user is not the creator of the e-mail campaign, then output error
if (($user['role'] == 3) && ($created_user_id != $user['id'])) {
    log_activity(lang('access denied to send e-mail campaign because user is not the creator of the e-mail campaign'), $_SESSION['sessionusername']);
    output_error_in_popup(lang('Access denied.'));
}

// A message set to go before an event that has begun is closed, as in the job.
if (($status == 'ready') && pg_email_campaign_close_begun(array('id' => $id) + $email_campaign, time(), $_SESSION['sessionusername'])) {
    output_error_in_popup(h(lang('The message was not sent: it was to go before an event that has begun.')));
}

// So is a review request with nothing left to ask: everything is reviewed
// already, or off sale by now.
if (($status == 'ready') && ($action == 'order_review_request') && ((int) $email_campaign['order_id'] > 0) && pg_reviews_ready()
    && pg_review_request_close_reviewed($id, $email_campaign['order_id'])) {
    output_error_in_popup(h(lang('Not sent: everything this message asks about is reviewed already, refunded or no longer on sale.')));
}

// And the notice of store credit that ends, once the card is spent or over.
if (($status == 'ready') && ($action == 'credit_expiring')) {
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/store_credit_mail_not_due.php');
    $credit_not_due = pg_credit_expiring_close_campaign($id, $action_item_id, time(), $_SESSION['sessionusername']);

    if ($credit_not_due !== '') {
        output_error_in_popup(h($credit_not_due));
    }
}

// Only a ready campaign is sent: a paused or cancelled one stops here even
// when the window was opened from an earlier link. A complete one skips
// the send and shows its summary.
$send_refusal = pg_email_campaign_send_refusal($status);
if ($send_refusal !== '') {
    output_error_in_popup(h($send_refusal));
}
$already_complete = ($status == 'complete');

// Whoever presses Send Campaign is the one who sends it: it goes with their
// right, asked at each batch.
if (!$already_complete && ($type == 'manual') && (pg_email_campaign_sender_refusal($user['id'], array('id' => $id) + $email_campaign) !== '')) {
    output_error_in_popup(h(pg_email_campaign_sender_refused_text()));
}

// The first batch goes out as soon as the window is drawn, so the fields that
// would reach the recipients as written are read first, and passed with
// "Send anyway". A window that sends already asks nothing.
$unfilled_shown = (isset($_GET['unfilled_shown']) && is_string($_GET['unfilled_shown'])) ? $_GET['unfilled_shown'] : '';

if (!$already_complete && !$send_json) {
    $unfilled = pg_campaign_unfilled_fields('email', $email_campaign);

    if (pg_campaign_unfilled_unread($unfilled, $unfilled_shown)) {
        send_email_campaign_ask_unfilled($id, $unfilled, pg_campaign_fields_help('email', $type, $action));
    }
}

// A delivery email() refuses is stored as an attempt, as the campaign job
// does, and the recipient waits out the mail backoff: the next batches skip
// it, so a run never loops on an address the server cannot deliver to. An
// installation without the retry columns (before the 2026.4.8 upgrade) keeps
// the flow it had.
$retry_ready = pg_email_retry_ready();

// The campaign job sends the same recipients: with the retry columns this
// window claims each batch as the job does and skips what a job run holds,
// so an overlapping run and this window never both deliver to one recipient.
// A claim left by a closed or crashed window is freed after fifteen minutes.
$claim_token = null;

if ($retry_ready && !$already_complete) {
    db(pg_email_campaign_stale_claim_query($id));

    // The first batch of a campaign to a group filled by rules picks who
    // meets the rules now, as the job does.
    $pick_refusal = pg_email_campaign_pick_refusal(pg_email_campaign_pick_at_send($id, $_SESSION['sessionusername']));

    if ($pick_refusal !== '') {
        output_error_in_popup(h($pick_refusal));
    }
}

// get next 10 e-mail recipients to send e-mail campaign to
$query =
    "SELECT
        id,
        email_address,
        contact_id" . ($retry_ready ? ",
        attempts" : "") . "
     FROM email_recipients
     WHERE
        (email_campaign_id = ?)
        AND (complete = '0')" . ($retry_ready ? "
        AND (claimed_at = 0)
        AND (next_attempt_at <= UNIX_TIMESTAMP())" : "") . "
     ORDER BY id
     LIMIT 10";
$result = db_q($query, array((string) $_GET['id'])) or output_error('Query failed.');

// Nobody is left to take, but another window or the campaign job is sending
// some, or was cut off while it did: they are not undelivered, and the
// campaign is not over. The window waits for them, and takes over a claim
// left behind once it is freed.
$number_of_held_email_recipients = ($retry_ready && !$already_complete && (mysqli_num_rows($result) === 0))
    ? (int) db_value("SELECT COUNT(*) FROM email_recipients WHERE (email_campaign_id = '" . $id . "') AND (complete = '0') AND (claimed_at > 0)")
    : 0;

// if there is at least one e-mail recipient left
if (!$already_complete && ((mysqli_num_rows($result) > 0) || ($number_of_held_email_recipients > 0))) {
    $email_recipients = array();
    
    // loop through e-mail recipients
    while ($row = mysqli_fetch_assoc($result)) {
        $email_recipients[] = $row;
    }

    if (!$send_batch) {
        $email_recipients = array();
    }

    // The mail server is waited for below: the same person's other screens
    // are not kept waiting with it.
    if ($send_json) {
        pg_session_release();
    }

    $batch_started = microtime(true);
    $batch_limit = (int) ini_get('max_execution_time');
    $batch_seconds = pg_email_campaign_batch_seconds($batch_limit);
    $number_sent = 0;
    $number_refused = 0;
    $last_refusal = '';

    if ($retry_ready && $email_recipients) {
        $claim_token = pg_email_campaign_claim_token();
        $claim_ids = array_map('intval', array_column($email_recipients, 'id'));

        db(pg_email_campaign_claim_query($claim_ids, $claim_token));

        // Keep only the rows this window won.
        $won = array_flip(array_map('intval', db_values(
            "SELECT id FROM email_recipients
            WHERE
                (id IN (" . implode(',', $claim_ids) . "))
                AND (claim_token = '" . e($claim_token) . "')")));

        $email_recipients = array_values(array_filter($email_recipients, function ($email_recipient) use ($won) {
            return isset($won[(int) $email_recipient['id']]);
        }));
    }
    
    foreach ($email_recipients as $email_recipient) {

        // The rest of the batch is released below and goes with the next one.
        if ((microtime(true) - $batch_started) >= $batch_seconds) {
            break;
        }

        // Taken by a job run meanwhile, or the campaign was stopped: this
        // recipient is no longer this window's to send.
        if (($claim_token !== null) && !pg_email_campaign_claim_renew($email_recipient['id'], $claim_token)) {
            continue;
        }

        // A commercial recipient who opted out since the campaign was created
        // (globally, or from the campaign's own lists) is dropped, as in the
        // job (pg_email_campaign_recipient_opted_out()).
        if (
            ($purpose == 'commercial')
            && pg_email_campaign_recipient_opted_out($id, $type, $email_recipient['contact_id'], $email_recipient['email_address'], $action, $action_item_id)
        ) {

            db("DELETE FROM email_recipients WHERE id = '" . (int) $email_recipient['id'] . "'");

            // Skip to the next recipient.
            continue;
        }

        // An address İYS holds a refusal for gets no commercial mail while
        // İYS is on for e-mail (includes/iys/client.php).
        if (($purpose == 'commercial') and pg_iys_email_refused($email_recipient['email_address'])) {

            db("DELETE FROM email_recipients WHERE id = '" . $email_recipient['id'] . "'");

            continue;
        }

        // A review request or an abandoned cart reminder to a disabled account
        // is dropped, as in the job.
        if (pg_email_campaign_account_disabled($action, $email_recipient['email_address'])) {

            db("DELETE FROM email_recipients WHERE id = '" . (int) $email_recipient['id'] . "'");

            continue;
        }

        // An address that bounced or complained gets nothing, whatever the
        // purpose (includes/fn/mail_bounces.php); the finish counts it.
        if (pg_email_campaign_skip_suppressed($email_recipient['id'], $email_recipient['email_address'], $retry_ready, $claim_token)) {
            continue;
        }

        // prepare email body content
        $subject = $subject_template;
        $body = $body_template;

        // get contact information for email recipient
        $query =
            "SELECT
                first_name,
                last_name,
                nickname,
                salutation,
                suffix
             FROM contacts
             WHERE id = ?";
        $row = null;
        // Manually entered recipients are stored with contact_id 0 and have no contact row.
        // An earlier holder of the contact number gets no name of today's.
        if (((int) $email_recipient['contact_id'] > 0) && pg_contact_since_holds($email_recipient['contact_id'], $created_timestamp)) {
            $result = db_q($query, array((int) $email_recipient['contact_id'])) or output_error('Query failed.');
            $row = mysqli_fetch_assoc($result);
        }

        // What this kind of campaign fills (pg_campaign_merge_field_names()).
        $fields = pg_campaign_merge_fields(array('order_reference_code' => $order_reference_code) + $email_campaign, $row ? $row : null);
        $mail_merge_dynamic_data = $fields[0]['data'];

        // Replace variables in subject (e.g. ^^name^^).
        $subject = replace_variables(array(
            'content' => $subject,
            'fields' => $fields,
            'format' => 'plain_text'));

        // Replace variables in body (e.g. ^^name^^).
        $body = replace_variables(array(
            'content' => $body,
            'fields' => $fields,
            'format' => $format));
        
        // create email address reference code
        $email_recipient['reference_code'] = generate_email_recipient_reference_code();

        // if the format of the e-mail should be plain text, then prepare that
        if ($format == 'plain_text') {

            // If this is a commercial email, then prepare organization and email preferences info.
            if ($purpose == 'commercial') {

                $organization = pg_mail_organization_line(pg_mail_organization());

                $body .=
                "\n" .
                "\n" .
                "\n" .
                $organization . "\n" .
                "\n" .
                pg_auto_campaign_preferences_label($id) . ':' . "\n" .
                "\n" .
                URL_SCHEME . HOSTNAME_SETTING . PATH . SOFTWARE_DIRECTORY . '/email_preferences.php?' . pg_email_preferences_query($email_recipient['email_address'], $email_recipient['contact_id']);

			}

        // else the format of the e-mail should be HTML, so prepare that
        } else {

            $body = preg_replace('/<reference_code><\/reference_code>/', $email_recipient['reference_code'], $body);
            $body = preg_replace('/<email_address_id><\/email_address_id>/', pg_email_preferences_placeholder_value($email_recipient['email_address'], $email_recipient['contact_id']), $body);

        }
        
        $properties = pg_email_campaign_mail_properties(array('id' => $id, 'reference_code' => $email_recipient['reference_code'], 'contact_id' => $email_recipient['contact_id']) + $email_campaign, $email_recipient['email_address'], $mail_merge_dynamic_data, $subject, $body);

        if ($retry_ready) {

            $properties['answer_wait'] = pg_email_campaign_answer_wait($batch_limit, $batch_seconds);

            // The sender is told about an undeliverable message once, on the
            // last attempt, as in the job.
            $properties['notify_sender'] = (((int) $email_recipient['attempts'] + 1) >= pg_mail_max_attempts());

            if (!email($properties)) {
                pg_email_campaign_record_failure($email_recipient['id'], $email_recipient['email_address'], $email_recipient['attempts'], $claim_token, $_SESSION['sessionusername']);
                $number_refused++;
                $last_refusal = pg_email_campaign_error_text(pg_mail_last_error(), $email_recipient['email_address']);
                continue;
            }

            $number_sent++;

        } else {
            email($properties);
        }

        // A database restarted while the mail server answered would leave the
        // recipient unmarked, and the next batch or the job would mail them
        // again.
        if (function_exists('pg_db_guard_wait_back')) {
            pg_db_guard_wait_back((PHP_SAPI === 'cli') ? 120 : 20);
        }

        // mark e-mail recipient as complete and set reference code, and
        // release the claim
        $query = 
            "UPDATE email_recipients
            SET
                complete = '1',
                reference_code = ?" . ($retry_ready ? ",
                claimed_at = 0,
                claim_token = ''" : "") . "
            WHERE id = ?";
        $result = db_q($query, array((string) $email_recipient['reference_code'], (string) $email_recipient['id'])) or output_error('Query failed.');

        // An abandoned-order mail sent by hand is a touch of that cart too.
        if ($action == 'order_abandoned') {
            pg_cart_recovery_touch($email_campaign['order_id'], 'email', 'campaign', $id);
        }
    }

    // Whatever this batch claimed and did not finish goes straight back.
    if ($claim_token !== null) {
        db("UPDATE email_recipients SET claimed_at = 0, claim_token = '' WHERE (email_campaign_id = '" . $id . "') AND (claim_token = '" . e($claim_token) . "')");
    }
    
    // get total number of recipients
    $query = "SELECT COUNT(*) FROM email_recipients WHERE email_campaign_id = ?";
    $result = db_q($query, array((string) $_GET['id'])) or output_error('Query failed.');
    $row = mysqli_fetch_row($result);
    $number_of_email_recipients = $row[0];
    
    // Only accepted deliveries count as sent: a given-up recipient is
    // complete but failed, and one waiting for another attempt is not complete.
    $number_of_completed_email_recipients = send_email_campaign_delivered_count($id, $retry_ready);
    $percent_complete = pg_email_campaign_send_summary($number_of_email_recipients, $number_of_completed_email_recipients, 0, 0)['percent'];

    if ($send_json) {
        // A mail server that takes nothing: going on would spend an attempt of
        // everybody left on the same outage, with the window showing nothing.
        $send_stopped = '';

        if (pg_email_campaign_server_refuses($number_sent, $number_refused, microtime(true) - $batch_started, $batch_seconds)) {
            $send_stopped = lang(array(
                'string' => 'Sending stopped because the mail server accepted none of the last {var:1} e-mail(s). The recipients not reached yet stay on the list: press Send Campaign again later to go on.',
                'vars' => array(pg_format_number($number_refused, 0))))
                . ' ' . pg_email_campaign_problem_line($last_refusal, $number_refused);
        }

        send_email_campaign_json(array(
            'error' => trim($send_stopped),
            'waiting' => ($number_of_held_email_recipients > 0)
                ? lang(array(
                    'string' => 'The last {var:1} e-mail(s) are being sent from another window or by the scheduled task. If that was cut off, this window takes them over within 15 minutes.',
                    'vars' => array(pg_format_number($number_of_held_email_recipients, 0))))
                : '',
            'sent' => (int) $number_of_completed_email_recipients,
            'total' => (int) $number_of_email_recipients,
            'done' => false,
            'percent' => (int) $percent_complete,
            'percent_text' => lang(array('string' => '{var:1}%', 'vars' => array($percent_complete))),
            'count' => pg_format_number($number_of_completed_email_recipients, 0) . lang(' of ') . pg_format_number($number_of_email_recipients, 0)));
    }

    // The batches are requested by the script below, each one second after the
    // previous answer, as the refresh did; without script the window still
    // reloads itself.
    $send_json_url = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/send_email_campaign.php?id=' . $id . '&format=json&token=' . urlencode((string) ($_SESSION['software']['token'] ?? ''));

    echo
    output_header_secure(array('title'=>lang('Send E-mail Campaign'),'icon'=>'campaign')) . '
    <noscript><meta http-equiv="refresh" content="1;url=' . URL_SCHEME . h($_SERVER['HTTP_HOST']) . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/send_email_campaign.php?id=' . h(urlencode($_GET['id'])) . '&amp;batch=1&amp;unfilled_shown=' . h(urlencode($unfilled_shown)) . get_token_query_string_field() . '"></noscript>
    <nav id="header" class="navbar sticky-top rounded-0 navbar-expand border-bottom shadow-sm bg-body">
        <div class="container-fluid">
            <span class="navbar-text me-auto">' . lang('Send E-mail Campaign') . '</span>
            <ul class="navbar-nav ms-auto">
                <li class="nav-item">
                    <button id="campaign_send_header_close" title="' . lang('Close') . '" type="button" class="nav-link nav-link-sm position-relative no-popover" onclick="pgSendClose(false)" aria-label="' . h(lang('Close')) . '">
                        <span class="bi bi-x-lg"></span>
                    </button>
                </li>
            </ul>
        </div>
    </nav>


    <main id="content" class="container-fluid">
        <!-- Edit screen layout of product_builder.php: the progress in the form column, the campaign in the sticky status column, the buttons in the sticky save bar. -->
        <div class="row">
            <div class="col-12 lg:col-8 2xl:col-9 order-1">
                <div class="card mb-7">
                    <h2 class="card-header bg-reset border-0 text-uppercase h5 fg-primary fw-bold">' . lang('Progress') . '</h2>
                    <div class="card-body pt-0">
                        <div id="campaign_sending">
                            <h3 id="campaign_send_heading" class="h5">' . lang('Sending Campaign Now') . '...</h3>
                            <p id="campaign_send_note">' . lang('Sending the e-mail message to each subscriber now.') . '</p>

                            <div class="d-flex align-items-center gap-3">
                                <div class="progress flex-grow-1">
                                    <div id="campaign_send_bar" class="progress-bar bg-success progress-bar-striped progress-bar-animated" role="progressbar" aria-labelledby="campaign_send_heading" aria-valuenow="' . $percent_complete . '" aria-valuemin="0" aria-valuemax="100" style="width: ' . $percent_complete . '%"></div>
                                </div>
                                <span id="campaign_send_percent" class="fw-bold" aria-hidden="true">' . lang(array('string' => '{var:1}%', 'vars' => array($percent_complete))) . '</span>
                            </div>
                            <p id="campaign_send_count" class="h5 my-5">(' . pg_format_number($number_of_completed_email_recipients, 0) . lang(' of ') . pg_format_number($number_of_email_recipients, 0) . ')</p>
                            <div id="campaign_send_keep_open" class="alert theme-danger mb-0"><p>' . lang('If you close this window before sending ends, sending stops; Send Campaign resumes it where it stopped.') . '</p></div>
                        </div>
                        <div id="campaign_sent" hidden>
                            <h3 id="campaign_sent_heading" class="h5">' . lang('Campaign Sent') . '.</h3>
                            <div id="campaign_sent_alert" class="alert theme-success"><p>' . lang('The e-mail campaign has been sent to all recipients.') . '</p><p id="campaign_sent_problem" class="mb-0" hidden></p><p id="campaign_sent_smtp" class="mb-0" hidden><a href="#" target="_blank" rel="noopener">' . lang('E-mail sending') . '</a></p></div>
                        </div>
                        <div>
                            <p id="campaign_send_status" role="status" class="visually-hidden"></p>
                            <div id="campaign_send_error" class="alert theme-danger" role="alert" hidden><p></p></div>
                        </div>
                    </div>
                </div>
            </div>
            ' . send_email_campaign_information_html($subject_template, $from_name, $from_email_address, $reply_email_address) . '
            ' . pg_save_bar('
                            <button id="campaign_send_stop" type="button" name="submit_save" onclick="pgSendClose(false)" value="Stop &amp; Close" class="btn mb-1 mt-1  btn-solid theme-danger submit-primary" ><span class="bi bi-x-lg me-3" aria-hidden="true"></span>' . lang(array('string'=>'Stop & Close') ) . '</button>
                            <button id="campaign_send_close" type="button" name="submit_save" value="Close" onclick="pgSendClose(true)" class="btn mb-1 mt-1  btn-solid theme-secondary submit-primary" hidden><span class="bi bi-x-lg me-3" aria-hidden="true"></span>' . lang(array('string'=>'Close') ) . '</button>', array('group' => 'btn-group btn-group-sm flex-wrap justify-content-center mb-0')) . '
        </div>
    </main>
    ' . send_email_campaign_close_script($id) . '
    <script>
    (function () {
        var url = ' . json_encode($send_json_url, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';
        var failed = ' . json_encode(lang('The campaign stopped because the server did not answer. Close this window and send the campaign again to resume it.'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';
        var bar = document.getElementById(\'campaign_send_bar\');
        var percent = document.getElementById(\'campaign_send_percent\');
        var count = document.getElementById(\'campaign_send_count\');
        var status = document.getElementById(\'campaign_send_status\');
        var error = document.getElementById(\'campaign_send_error\');
        var note = document.getElementById(\'campaign_send_note\');
        var sending = note.textContent;
        var stop = document.getElementById(\'campaign_send_stop\');
        var close = document.getElementById(\'campaign_send_close\');

        // The count is announced once per tenth of the campaign, not after
        // every batch of ten.
        var announced = -1;

        function show(answer) {
            bar.style.width = answer.percent + \'%\';
            bar.setAttribute(\'aria-valuenow\', answer.percent);
            percent.textContent = answer.percent_text;
            count.textContent = \'(\' + answer.count + \')\';
            var waiting = answer.waiting || sending;
            if (note.textContent !== waiting) {
                note.textContent = waiting;
            }
            var step = Math.floor(answer.percent / 10);
            if (step !== announced) {
                announced = step;
                status.textContent = answer.count;
            }
        }

        function fail(message) {
            bar.classList.remove(\'progress-bar-animated\');
            document.getElementById(\'campaign_send_heading\').textContent = ' . json_encode(lang('Sending Stopped'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';
            document.getElementById(\'campaign_send_keep_open\').hidden = true;
            note.hidden = true;
            document.getElementById(\'campaign_send_header_close\').onclick = close.onclick;
            stop.hidden = true;
            close.hidden = false;
            error.querySelector(\'p\').textContent = message;
            error.hidden = false;
        }

        // Done: the finished screen replaces the progress, Close (which
        // reloads the campaign list) replaces Stop & Close and takes focus.
        // The finish names how many e-mails could not be delivered; the
        // success text is kept only when every recipient got the message.
        function finish(answer) {
            var heading = document.getElementById(\'campaign_sent_heading\');
            var alert = document.getElementById(\'campaign_sent_alert\');
            if (answer.message) {
                heading.textContent = answer.heading + \'.\';
                alert.querySelector(\'p\').textContent = answer.message;
            }
            if (answer.all_sent === false) {
                alert.classList.remove(\'theme-success\');
                alert.classList.add(\'theme-warning\');
            }
            if (answer.problem) {
                var problem = document.getElementById(\'campaign_sent_problem\');
                problem.textContent = answer.problem;
                problem.hidden = false;
            }
            if (answer.smtp_url) {
                var smtp = document.getElementById(\'campaign_sent_smtp\');
                smtp.querySelector(\'a\').href = answer.smtp_url;
                smtp.hidden = false;
            }
            document.getElementById(\'campaign_sending\').hidden = true;
            document.getElementById(\'campaign_sent\').hidden = false;
            document.getElementById(\'campaign_send_header_close\').onclick = close.onclick;
            stop.hidden = true;
            close.hidden = false;
            status.textContent = heading.textContent + \' \' + alert.querySelector(\'p\').textContent;
            close.focus();
        }

        function next() {
            fetch(url, {credentials: \'same-origin\', cache: \'no-store\', headers: {\'Accept\': \'application/json\'}})
                .then(function (response) { return response.json(); })
                .then(function (answer) {
                    if (!answer || answer.error) {
                        if (answer && answer.count) {
                            show(answer);
                        }
                        fail((answer && answer.error) ? answer.error : failed);
                        return;
                    }
                    show(answer);
                    if (answer.done) {
                        finish(answer);
                    } else {
                        setTimeout(next, answer.waiting ? 5000 : 1000);
                    }
                })
                .catch(function () { fail(failed); });
        }

        next();
    })();
    </script>' . output_footer_secure();
    
// else there is not at least one e-mail recipient left, so e-mail campaign is complete
} else {
    // get total number of recipients
    $query = "SELECT COUNT(*) FROM email_recipients WHERE email_campaign_id = ?";
    $result = db_q($query, array((string) $_GET['id'])) or output_error('Query failed.');
    $row = mysqli_fetch_row($result);
    $number_of_email_recipients = $row[0];

    $number_of_delivered_email_recipients = send_email_campaign_delivered_count($id, $retry_ready);
    $number_of_failed_email_recipients = $retry_ready ? (int) db_value("SELECT COUNT(*) FROM email_recipients WHERE (email_campaign_id = '" . $id . "') AND (failed = '1')") : 0;
    $number_of_suppressed_email_recipients = $retry_ready ? (int) db_value("SELECT COUNT(*) FROM email_recipients WHERE (email_campaign_id = '" . $id . "') AND (failed = '1') AND (attempts = 0)") : 0;
    $query = "SELECT COUNT(*) FROM email_recipients WHERE (email_campaign_id = ?) AND (complete = '0')";
    $result = db_q($query, array((string) $_GET['id'])) or output_error('Query failed.');
    $row = mysqli_fetch_row($result);
    $number_of_waiting_email_recipients = (int) $row[0];

    // The stored reason of the deliveries that failed, and when a waiting
    // recipient may be tried again: without the job only another Send now
    // retries them, so the text names that instead of an automatic retry.
    $delivery_problem = pg_email_campaign_delivery_problem($id);
    $next_attempt_text = ($delivery_problem['next_attempt_at'] > time()) ? pg_short_time_text($delivery_problem['next_attempt_at'], 'time') : '';

    $summary = pg_email_campaign_send_summary($number_of_email_recipients, $number_of_delivered_email_recipients, $number_of_failed_email_recipients, $number_of_waiting_email_recipients, $number_of_suppressed_email_recipients, email_campaign_job_enabled(), $next_attempt_text);

    // Nobody left has another reason than an opt-out when rules pick them.
    if (((int) $number_of_email_recipients === 0) && (pg_email_campaign_pick_time($id) === 'sent')) {
        $summary['message'] = pg_email_campaign_nobody_text('complete', 0);
    }

    $problem_line = $summary['all_sent'] ? '' : pg_email_campaign_problem_line($delivery_problem['error'], $delivery_problem['count']);

    // Site Settings › E-mail sending is where a refused delivery is usually
    // fixed; it opens for a manager and above.
    $smtp_link = (($problem_line !== '') && ($user['role'] <= 2)) ? OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/' . pg_settings_link('mail_sending', 'pgset-mail-campaign') : '';

    // A campaign that was already complete was finished by an earlier run:
    // it is not finished, logged or followed up again.
    if ($already_complete) {
        $summary['complete'] = false;
    }

    // Recipients waiting for another attempt keep the campaign open: the
    // job, or the next Send now, tries them again.
    $became_complete = false;

    if ($summary['complete']) {
        $query = "UPDATE email_campaigns SET status = 'complete' WHERE id = ?";
        $result = db_q($query, array((string) $_GET['id'])) or output_error('Query failed.');
        $became_complete = (mysqli_affected_rows(db::$con) === 1);
    }

    $log_page = '';

    // if HTML was selected for the format, then add page info to log message
    if ($format == 'html') {
        $log_page = ', ' . lang('page') . ': ' . get_page_name($page_id);
    }
    
    // log end of sending e-mails
    if ($already_complete) {
        // Nothing was sent in this run.
    } elseif ($summary['all_sent']) {
        log_activity(lang(array('string'=>'e-mail campaign (subject: {var:1}) was sent to {var:2} recipients','vars'=>array($subject_template . $log_page, pg_format_number($number_of_email_recipients, 0)))), $_SESSION['sessionusername']);
    } else {
        log_activity(lang(array('string'=>'e-mail campaign (subject: {var:1}) was delivered to {var:2} of {var:3} recipients; {var:4} could not be delivered','vars'=>array($subject_template . $log_page, pg_format_number($number_of_delivered_email_recipients, 0), pg_format_number($number_of_email_recipients, 0), pg_format_number($number_of_failed_email_recipients + $number_of_waiting_email_recipients, 0)))), $_SESSION['sessionusername']);
    }

    // If this is an automatic campaign, then check if auto campaigns need to
    // be created: only by the run that finished it, so a job run that
    // finished it at the same time does not see the follow-ups queued twice.
    if (($type == 'automatic') && $became_complete) {
        // The profiles that follow this one, for its recipient's contact or
        // address.
        pg_email_campaign_create_follow_ups($id, $email_campaign_profile_id);
    }

    // Announced once, by the run that finished it, and last: a listener's
    // modules may need more memory than a small host has, and the log line
    // and the follow-ups are written by then.
    if ($became_complete) {
        pg_announce('campaign.sent', pg_campaign_sent_event('email', $id, (string) $type));
    }

    if ($send_json) {
        send_email_campaign_json(array(
            'sent' => (int) $number_of_delivered_email_recipients,
            'total' => (int) $number_of_email_recipients,
            'failed' => (int) ($number_of_failed_email_recipients + $number_of_waiting_email_recipients),
            'done' => true,
            'all_sent' => $summary['all_sent'],
            'heading' => $summary['heading'],
            'message' => $summary['message'],
            'problem' => $problem_line,
            'smtp_url' => $smtp_link,
            'percent' => $summary['percent'],
            'percent_text' => lang(array('string' => '{var:1}%', 'vars' => array($summary['percent']))),
            'count' => pg_format_number($number_of_delivered_email_recipients, 0) . lang(' of ') . pg_format_number($number_of_email_recipients, 0)));
    }

    echo
    output_header_secure(array('title'=>lang('Send E-mail Campaign'),'icon'=>'campaign')) . '
    <nav id="header" class="navbar sticky-top rounded-0 navbar-expand border-bottom shadow-sm bg-body">
        <div class="container-fluid">
            <span class="navbar-text me-auto">' . lang('Send E-mail Campaign') . '</span>
            <ul class="navbar-nav ms-auto">
                <li class="nav-item">
                    <button title="' . lang('Close') . '" type="button" class="nav-link nav-link-sm position-relative no-popover" onclick="pgSendClose(true)" aria-label="' . h(lang('Close')) . '">
                        <span class="bi bi-x-lg"></span>
                    </button>
                </li>
            </ul>
        </div>
    </nav>

    <main id="content" class="container-fluid">
        <!-- Edit screen layout of product_builder.php: the result in the form column, the campaign in the sticky status column, Close in the sticky save bar. -->
        <div class="row">
            <div class="col-12 lg:col-8 2xl:col-9 order-1">
                <div class="card mb-7">
                    <h2 class="card-header bg-reset border-0 text-uppercase h5 fg-primary fw-bold">' . h($summary['heading']) . '</h2>
                    <div class="card-body pt-0">
                        <div class="alert ' . ($summary['all_sent'] ? 'theme-success' : 'theme-warning') . ' mb-0"><p>' . h($summary['message']) . '</p>' . send_email_campaign_problem_html($problem_line, $smtp_link) . '</div>
                    </div>
                </div>
            </div>
            ' . send_email_campaign_information_html($subject_template, $from_name, $from_email_address, $reply_email_address) . '
            ' . pg_save_bar('
                            <button type="button" name="submit_save" value="Close" onclick="pgSendClose(true)" class="btn mb-1 mt-1  btn-solid theme-secondary submit-primary" ><span class="bi bi-x-lg me-3" aria-hidden="true"></span>' . lang(array('string'=>'Close') ) . '</button>', array('group' => 'btn-group btn-group-sm flex-wrap justify-content-center mb-0')) . '
        </div>
    </main>' . send_email_campaign_close_script($id) . output_footer_secure();
}

// Refusal inside the window's own frame (panel styles, theme, Close button),
// not a bare page: the window reloads itself while sending, so a cancel made
// meanwhile lands here.
function output_error_in_popup($error_message)
{
    global $send_json;

    if ($send_json) {
        send_email_campaign_json(array('error' => $error_message), 403);
    }

    echo
    output_header_secure(array('title'=>lang('Send E-mail Campaign'),'icon'=>'campaign')) . '
    <main id="content" class="container-fluid">
        <div class="row">
            <div class="col-12 mt-5">
                <div class="alert theme-danger" role="alert"><p>' . lang('Error') . ': ' . $error_message . '</p></div>
            </div>
        </div>
        ' . pg_save_bar('
                    <button type="button" name="submit_save" value="Close" onclick="pgSendClose(true)" class="btn mb-1 mt-1  btn-solid theme-secondary submit-primary" ><span class="bi bi-x-lg me-3" aria-hidden="true"></span>' . lang(array('string'=>'Close') ) . '</button>', array('group' => 'btn-group btn-group-sm flex-wrap justify-content-center mb-0')) . '
    </main>' . send_email_campaign_close_script(0) . output_footer_secure();
    exit();
}

// The fields the campaign sends as they are written, before its first batch:
// nothing is sent until "Send anyway" is pressed.
function send_email_campaign_ask_unfilled($id, $unfilled, $help)
{
    echo
    output_header_secure(array('title'=>lang('Send E-mail Campaign'),'icon'=>'campaign')) . '
    <main id="content" class="container-fluid">
        <h1 class="h5 mt-5">' . lang('Send E-mail Campaign') . '</h1>
        ' . pg_campaign_unfilled_alert($unfilled, $help, lang('Nothing has been sent yet.')) . '
        ' . pg_save_bar('
                    <button type="button" value="Close" onclick="pgSendClose(false)" class="btn mb-1 mt-1 btn-solid theme-secondary"><span class="bi bi-x-lg me-3" aria-hidden="true"></span>' . lang(array('string'=>'Close') ) . '</button>
                    <a class="btn mb-1 mt-1 btn-solid theme-warning" href="send_email_campaign.php?id=' . (int) $id . '&amp;unfilled_shown=' . h(pg_campaign_unfilled_marks($unfilled)) . get_token_query_string_field() . '"><span class="bi bi-send me-3" aria-hidden="true"></span>' . lang('Send anyway') . '</a>', array('group' => 'btn-group btn-group-sm flex-wrap justify-content-center mb-0')) . '
    </main>' . send_email_campaign_close_script($id) . output_footer_secure();
    exit();
}

// The campaign the window sends, in the status column: subject, sender and
// reply address, read-only.
function send_email_campaign_information_html($subject, $from_name, $from_email_address, $reply_email_address)
{
    $rows = array(
        array(lang('Subject'), $subject),
        array(lang('From Name'), $from_name),
        array(lang('From E-mail Address'), $from_email_address),
        array(lang('Reply to E-mail Address'), $reply_email_address),
    );
    $html = '';
    foreach ($rows as $i => $row) {
        $html .= '
                            <div class="d-flex justify-content-between gap-3 py-2' . ($i < count($rows) - 1 ? ' border-bottom' : '') . '">
                                <dt class="fw-normal">' . h($row[0]) . '</dt>
                                <dd class="mb-0 fw-bold text-end text-break">' . h((string) $row[1]) . '</dd>
                            </div>';
    }

    return '<div class="col-12 lg:col-4 2xl:col-3 order-2">
                <!-- 3.3rem: the fixed header of the window covers its top. -->
                <div class="position-sticky" style="top:3.3rem;">
                    <div class="card mb-7">
                        <h2 class="card-header bg-reset border-0 text-uppercase h5 fg-primary fw-bold">' . lang('Information') . '</h2>
                        <div class="card-body pt-0">
                            <dl class="mb-0">' . $html . '
                            </dl>
                        </div>
                    </div>
                </div>
            </div>';
}

// The window's Close and Stop & Close. Opened as a pop-up it reloads the
// screen that opened it (on Close) and closes. Opened as a tab (middle-click,
// a pop-up blocker) it has no opener and a script may not close it, so it
// goes to the campaign, or to My Campaigns when there is none, instead of
// throwing on window.opener or staying on a dead page.
function send_email_campaign_close_script($id)
{
    $fallback = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . (((int) $id > 0) ? '/edit_email_campaign.php?id=' . (int) $id : '/view_email_campaigns.php');

    return '<script>
    function pgSendClose(reload) {
        if (window.opener && !window.opener.closed) {
            if (reload) {
                try { window.opener.location.reload(); } catch (e) {}
            }
            window.close();
            return;
        }
        window.location.href = ' . json_encode($fallback, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';
    }
    </script>';
}

// Recipients that accepted the message: complete and, where the retry
// columns exist, not given up.
function send_email_campaign_delivered_count($id, $retry_ready)
{
    return (int) db_value(
        "SELECT COUNT(*)
        FROM email_recipients
        WHERE
            (email_campaign_id = '" . (int) $id . "')
            AND (complete = '1')" . ($retry_ready ? "
            AND (failed = '0')" : ""));
}

// One answer of the JSON mode, always with its four keys, and the end of the
// request.
function send_email_campaign_json($answer, $status = 200)
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo pg_json_encode_answer(array_merge(array('sent' => 0, 'total' => 0, 'done' => false, 'error' => ''), $answer));
    exit();
}

// The delivery problem under the finish message: the most frequent stored
// error and, for a manager, a link to the E-mail sending settings.
function send_email_campaign_problem_html($problem_line, $smtp_link)
{
    $html = '';

    if ($problem_line !== '') {
        $html .= '<p class="mb-0">' . h($problem_line) . '</p>';
    }

    if ($smtp_link !== '') {
        $html .= '<p class="mb-0"><a href="' . h($smtp_link) . '" target="_blank" rel="noopener">' . lang('E-mail sending') . '</a></p>';
    }

    return $html;
}

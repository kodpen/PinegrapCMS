<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Sending an e-mail campaign to one recipient, shared by Send now
 * (send_email_campaign.php) and the campaign job (email_campaign_job.php):
 * the properties handed to email(), the record of a refused delivery, and
 * the finish counts of a Send now run.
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
 * The UPDATE that claims campaign recipients for one run, Send now or the
 * job. One statement, conditional on nobody having claimed or finished the
 * rows since they were read: it is atomic even on MyISAM, so when two runs
 * overlap each row goes to whichever statement reaches it first, and the
 * token says which rows a run won. Without it Send now and a job run that
 * read the same recipients both delivered to them. '' when there is no id.
 * Pure.
 *
 * @param array  $ids    email_recipients.id values
 * @param string $token  the run's claim token
 * @return string
 */
function pg_email_campaign_claim_query($ids, $token)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', (array) $ids), function ($id) {
        return $id > 0;
    })));

    if (!$ids) {
        return '';
    }

    return "UPDATE email_recipients
        SET claimed_at = UNIX_TIMESTAMP(), claim_token = '" . e((string) $token) . "'
        WHERE
            (id IN (" . implode(',', $ids) . "))
            AND (complete = '0')
            AND (claimed_at = 0)
            AND (claim_token = '')
            AND (next_attempt_at <= UNIX_TIMESTAMP())";
}

/**
 * The UPDATE that gives back claims a run left behind (it died, or was
 * killed, between claiming its recipients and finishing with them) after
 * fifteen minutes, far longer than a run takes. With a campaign id only that
 * campaign's recipients: Send now frees its own campaign, so a claim left by
 * a crashed window does not hold a recipient forever while the job is off.
 * Pure.
 *
 * @param int $campaign_id  0 for every campaign
 * @return string
 */
function pg_email_campaign_stale_claim_query($campaign_id = 0)
{
    $campaign_id = (int) $campaign_id;

    return "UPDATE email_recipients
        SET claimed_at = 0, claim_token = ''
        WHERE
            (complete = '0')
            AND (claimed_at > 0)
            AND (claimed_at < (UNIX_TIMESTAMP() - 900))" . (($campaign_id > 0) ? "
            AND (email_campaign_id = '" . $campaign_id . "')" : "");
}

/**
 * Whether a run still holds a recipient it claimed, asked right before the
 * message is sent; the claim then counts from now. A run whose messages took
 * more than fifteen minutes together (a slow mail server, many e-mails a run)
 * had its last recipients freed and taken by the next run, and both sent to
 * them. False too once the campaign is no longer ready: a long run stops
 * where the campaign was paused or cancelled.
 *
 * @param int    $id    email_recipients.id
 * @param string $token the run's claim token
 * @return bool
 */
function pg_email_campaign_claim_renew($id, $token)
{
    $held = "(id = '" . (int) $id . "')
            AND (claim_token = '" . e((string) $token) . "')
            AND (complete = '0')
            AND EXISTS (SELECT 1 FROM email_campaigns WHERE (email_campaigns.id = email_recipients.email_campaign_id) AND (email_campaigns.status = 'ready'))";

    db("UPDATE email_recipients SET claimed_at = UNIX_TIMESTAMP() WHERE " . $held);

    // Read back: an UPDATE in the second of the claim changes no row.
    return (int) db_value("SELECT COUNT(*) FROM email_recipients WHERE " . $held) === 1;
}

/**
 * The bulk campaigns that are due with nobody waiting any more. The run that
 * marks the last recipient closes its campaign; when that run was killed
 * before the close, or the last one waiting was erased, no later run had a
 * recipient of it and it stood "Scheduled" for good. One without recipients
 * is taken after fifteen minutes: they are written after the campaign. Pure.
 *
 * @return string
 */
function pg_email_campaigns_finished_query()
{
    return "SELECT email_campaigns.id
        FROM email_campaigns
        WHERE
            (email_campaigns.status = 'ready')
            AND (email_campaigns.type = 'manual')
            AND (email_campaigns.start_time <= NOW())
            AND (email_campaigns.created_timestamp < (UNIX_TIMESTAMP() - 900))
            AND NOT EXISTS (
                SELECT 1 FROM email_recipients
                WHERE (email_recipients.email_campaign_id = email_campaigns.id) AND (email_recipients.complete = '0'))
        ORDER BY email_campaigns.id";
}

/**
 * A new claim token: 32 hex characters.
 *
 * @return string
 */
function pg_email_campaign_claim_token()
{
    if (function_exists('random_bytes')) {
        return bin2hex(random_bytes(16));
    }

    return bin2hex(openssl_random_pseudo_bytes(16));
}

/**
 * Which opt-out reading a commercial campaign recipient gets at the send.
 * 'contact': a recipient picked from the contacts is sent only while a
 * contact with its address is opted in. 'address': an automatic campaign's
 * recipient stored without a contact (the contact named by the action was
 * gone when the campaign was made) is refused when contacts with the address
 * exist and none is opted in. '': an address the sender typed in ("Also
 * send message to the following e-mail address") is sent as entered. Pure.
 *
 * @param string     $campaign_type  manual or automatic
 * @param int|string $contact_id     email_recipients.contact_id
 * @return string
 */
function pg_email_campaign_opt_out_rule($campaign_type, $contact_id)
{
    if ((int) $contact_id > 0) {
        return 'contact';
    }

    return ($campaign_type === 'automatic') ? 'address' : '';
}

/**
 * Whether an address read by its contacts is refused: some contact has it
 * and none of them is opted in. Pure.
 *
 * @param int $contacts    contacts with the address
 * @param int $opted_in    of them, opted in
 * @return bool
 */
function pg_email_campaign_address_refused($contacts, $opted_in)
{
    return ((int) $contacts > 0) && ((int) $opted_in === 0);
}

/**
 * Whether a recipient left the campaign's lists since the campaign was made:
 * it unticked an included subscription group (an opt_in row of 0) and takes
 * mail from no included group any more. A recipient with no refusal recorded
 * (its group deleted, or removed from it by staff) is left to the global
 * opt-in. Pure.
 *
 * @param int $opted_out  included subscription groups the address unticked
 * @param int $still_in   included groups the address still takes mail from
 * @return bool
 */
function pg_email_campaign_left_lists($opted_out, $still_in)
{
    return ((int) $opted_out > 0) && ((int) $still_in === 0);
}

/**
 * The SELECT behind pg_email_campaign_left_lists(): opted_out and still_in
 * of one address in one campaign's included groups. A group is still taken
 * as the pick reads it (pg_email_campaign_recipient_query()): a member
 * contact with the address, opted in, and for a subscription group an
 * opt_in row of 1 or none. Pure.
 *
 * @param int    $campaign_id
 * @param string $email_address
 * @return string
 */
function pg_email_campaign_list_counts_query($campaign_id, $email_address)
{
    $campaign_ids = array_map('intval', array_values((array) $campaign_id));
    $campaign = (count($campaign_ids) === 1) ? "= '" . $campaign_ids[0] . "'" : "IN ('" . implode("', '", $campaign_ids) . "')";
    $address = pg_email_address_sql('contacts.email_address', $email_address);
    $groups = "FROM contact_groups_email_campaigns_xref
            INNER JOIN contact_groups ON contact_groups.id = contact_groups_email_campaigns_xref.contact_group_id";
    $where = "(contact_groups_email_campaigns_xref.email_campaign_id " . $campaign . ")
                AND (contact_groups_email_campaigns_xref.type = 'included')";

    return "SELECT
        (SELECT COUNT(*)
            " . $groups . "
            INNER JOIN contacts ON " . $address . "
            INNER JOIN opt_in ON (opt_in.contact_id = contacts.id) AND (opt_in.contact_group_id = contact_groups.id)
            WHERE
                " . $where . "
                AND (contact_groups.email_subscription = 1)
                AND (opt_in.opt_in = 0)) AS opted_out,
        (SELECT COUNT(*)
            " . $groups . "
            INNER JOIN contacts_contact_groups_xref ON contacts_contact_groups_xref.contact_group_id = contact_groups.id
            INNER JOIN contacts ON (contacts.id = contacts_contact_groups_xref.contact_id) AND (" . $address . ")
            LEFT JOIN opt_in ON (opt_in.contact_id = contacts.id) AND (opt_in.contact_group_id = contact_groups.id)
            WHERE
                " . $where . "
                AND (contacts.opt_in = 1)
                AND ((contact_groups.email_subscription != 1) OR (opt_in.opt_in IS NULL) OR (opt_in.opt_in = 1))) AS still_in";
}

/**
 * The contact group an automatic campaign was made for when its action is
 * "joined a contact group", else 0. Pure.
 *
 * @param string|null     $action
 * @param int|string|null $action_item_id
 * @return int
 */
function pg_email_campaign_joined_group_id($action, $action_item_id)
{
    if ((string) $action !== 'contact_group_joined') {
        return 0;
    }

    return max(0, (int) $action_item_id);
}

/**
 * Whether a commercial campaign recipient opted out since the campaign was
 * made, so it is dropped rather than sent: the global opt-in read as
 * pg_email_campaign_opt_out_rule() says, then the campaign's own lists.
 * The caller asks only for a commercial campaign; transactional ones reach
 * opted-out contacts.
 *
 * An automatic "joined a contact group" campaign is read against that
 * group as well, as its creation reads it (pg_auto_campaign_group_opted_out()):
 * one scheduled for later went out to a contact who unticked the group in
 * the meantime.
 *
 * @param int        $campaign_id
 * @param string     $campaign_type  manual or automatic
 * @param int|string $contact_id
 * @param string     $email_address
 * @param string     $action          the campaign's action ('' for a manual one)
 * @param int|string $action_item_id  the campaign's action item
 * @return bool
 */
function pg_email_campaign_recipient_opted_out($campaign_id, $campaign_type, $contact_id, $email_address, $action = '', $action_item_id = 0)
{
    $rule = pg_email_campaign_opt_out_rule($campaign_type, $contact_id);

    if ($rule === '') {
        return false;
    }

    // Any contact with the address counts, not only the one stored: the
    // original contact might have been deleted or merged since.
    $counts = db_item(
        "SELECT COUNT(*) AS contacts, COALESCE(SUM(opt_in = '1'), 0) AS opted_in
        FROM contacts
        WHERE " . pg_email_address_sql('email_address', (string) $email_address));
    $contacts = $counts ? (int) $counts['contacts'] : 0;
    $opted_in = $counts ? (int) $counts['opted_in'] : 0;

    if (($rule === 'contact') && ($opted_in === 0)) {
        return true;
    }

    if (($rule === 'address') && pg_email_campaign_address_refused($contacts, $opted_in)) {
        return true;
    }

    // A contact who unticked the group it joined before the "joined" mail's
    // send time.
    $joined_group_id = pg_email_campaign_joined_group_id($action, $action_item_id);

    if (($rule === 'contact') && ($joined_group_id > 0)) {
        $group = db_item(
            "SELECT contact_groups.email_subscription, opt_in.opt_in
            FROM contact_groups
            LEFT JOIN opt_in ON (opt_in.contact_group_id = contact_groups.id) AND (opt_in.contact_id = '" . (int) $contact_id . "')
            WHERE contact_groups.id = '" . $joined_group_id . "'
            LIMIT 1");

        if ($group && pg_auto_campaign_group_opted_out($group['email_subscription'], $group['opt_in'])) {
            return true;
        }
    }

    // A recipient picked from the campaign's groups who unticked them on the
    // e-mail preferences screen after the campaign was scheduled. One made
    // for the people who got another campaign has that one's groups too.
    if ($rule === 'contact') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_campaign_got.php');
        $lists = db_item(pg_email_campaign_list_counts_query(pg_email_campaign_got_list_ids($campaign_id, $action, $action_item_id), $email_address));

        if ($lists && pg_email_campaign_left_lists($lists['opted_out'], $lists['still_in'])) {
            return true;
        }
    }

    return false;
}

/**
 * Whether an automatic campaign that asks the customer to come back (a review
 * request, an abandoned cart reminder, store credit about to end) is for an
 * address whose accounts are all disabled, so it is dropped rather than sent:
 * the campaign may have been made before the account was disabled, and none
 * of the review form, the account's cart and its credit opens for it. News of an order still goes. An address
 * without an account is not refused (pg_comment_address_disabled()).
 *
 * @param string|null $action        the campaign's action
 * @param string      $email_address
 * @param callable    $accounts      as pg_comment_mail_accounts()
 * @return bool
 */
function pg_email_campaign_account_disabled($action, $email_address, $accounts = 'pg_comment_mail_accounts')
{
    if (!in_array((string) $action, array('order_abandoned', 'order_review_request', 'credit_expiring'), true)) {
        return false;
    }

    return pg_comment_address_disabled($email_address, call_user_func($accounts, array(), array((string) $email_address)));
}

/**
 * What a finished automatic campaign hands to create_auto_email_campaigns()
 * for the profiles that follow it: its recipient's contact and address. The
 * address goes too, so a campaign stored for an address without a contact
 * (a guest's order) is followed up as well; given only the contact id 0,
 * the follow-ups were never made. null when there is nobody to follow up:
 * no profile, or the recipient was dropped (it opted out) or has no
 * address. Pure.
 *
 * @param int|string $profile_id the campaign's email_campaign_profile_id
 * @param array|null $recipient  contact_id and email_address of its recipient
 * @return array|null
 */
function pg_email_campaign_follow_up_action($profile_id, $recipient)
{
    $profile_id = (int) $profile_id;

    if (($profile_id < 1) || !is_array($recipient)) {
        return null;
    }

    $contact_id = (int) ($recipient['contact_id'] ?? 0);
    $email_address = trim((string) ($recipient['email_address'] ?? ''));

    if (($contact_id < 1) && ($email_address === '')) {
        return null;
    }

    return array(
        'action' => 'email_campaign_sent',
        'action_item_id' => $profile_id,
        'contact_id' => $contact_id,
        'email_address' => $email_address,
    );
}

/**
 * The follow-ups of a finished automatic campaign
 * (pg_email_campaign_follow_up_action()), made from its first recipient.
 *
 * @param int        $campaign_id
 * @param int|string $profile_id
 * @return void
 */
function pg_email_campaign_create_follow_ups($campaign_id, $profile_id)
{
    $recipient = db_item(
        "SELECT email_recipients.contact_id, email_recipients.email_address, email_campaigns.created_timestamp
        FROM email_recipients
        INNER JOIN email_campaigns ON email_campaigns.id = email_recipients.email_campaign_id
        WHERE email_recipients.email_campaign_id = '" . (int) $campaign_id . "'
        ORDER BY email_recipients.id
        LIMIT 1");

    // An earlier holder of the contact number is followed up at the address
    // the campaign went to.
    if ($recipient && !pg_contact_since_holds($recipient['contact_id'], $recipient['created_timestamp'])) {
        $recipient['contact_id'] = 0;
    }

    $follow_up = pg_email_campaign_follow_up_action($profile_id, $recipient ? $recipient : null);

    if ($follow_up !== null) {
        create_auto_email_campaigns($follow_up);
    }
}

/**
 * The email() properties of one campaign message. The purpose travels with
 * them: email() adds List-Unsubscribe and List-Unsubscribe-Post (RFC 8058)
 * only to a campaign whose purpose is commercial. The caller adds
 * notify_sender when it needs one. With the campaign's id (id or
 * email_campaign_id) the message carries bounce_ref for its return path.
 *
 * @param array  $campaign  from_name, from_email_address, reply_email_address,
 *                          bcc_email_address, format, purpose and, for one
 *                          recipient, reference_code and contact_id
 * @param string $to        the recipient's address
 * @param string $to_name   the name used for the recipient
 * @param string $subject   the merged subject
 * @param string $body      the merged body
 * @return array
 */
function pg_email_campaign_mail_properties($campaign, $to, $to_name, $subject, $body)
{
    $properties = array(
        'to' => (string) $to,
        'to_name' => (string) $to_name,
        'bcc' => (string) ($campaign['bcc_email_address'] ?? ''),
        'from_name' => (string) ($campaign['from_name'] ?? ''),
        'from_email_address' => (string) ($campaign['from_email_address'] ?? ''),
        'reply_to' => (string) ($campaign['reply_email_address'] ?? ''),
        'subject' => (string) $subject,
        'format' => (string) ($campaign['format'] ?? ''),
        'body' => (string) $body,
        'type' => 'campaign',
        'purpose' => (string) ($campaign['purpose'] ?? ''),
    );

    // The recipient row's reference code names the web version of this
    // customer's mail, which the BCC copy leaves out
    // (pg_mail_campaign_bcc_split()).
    if ((string) ($campaign['reference_code'] ?? '') !== '') {
        $properties['reference_code'] = (string) $campaign['reference_code'];
    }

    // The recipient's contact, for whom the List-Unsubscribe address is signed.
    if ((int) ($campaign['contact_id'] ?? 0) > 0) {
        $properties['contact_id'] = (int) $campaign['contact_id'];
    }

    // The return path's reference (includes/fn/mail_bounces.php): a bounce
    // is recorded against the campaign. The job's rows name it
    // email_campaign_id, Send now's campaign row id.
    $campaign_id = (int) ($campaign['email_campaign_id'] ?? ($campaign['id'] ?? 0));

    if ($campaign_id > 0) {
        $properties['bounce_ref'] = pg_mail_bounce_ref('campaign', $campaign_id);
    }

    // A booking's mail carries the booking as a calendar file, read at the
    // send (includes/fn/booking_messages.php).
    $ics = function_exists('pg_booking_ics_attachment') ? pg_booking_ics_attachment($campaign) : null;

    if ($ics) {
        $properties['attachments'] = array($ics);
    }

    return $properties;
}

/**
 * What a refused delivery does to a recipient: one more attempt, the
 * reason, and either a wait of the mail backoff or, on the last attempt,
 * giving the recipient up.
 *
 * @param int    $attempts_before  attempts stored before this one
 * @param string $error            why email() refused
 * @return array attempts, given_up, retry_in (seconds), last_error
 */
function pg_email_campaign_failure($attempts_before, $error)
{
    $attempt = (int) $attempts_before + 1;
    $given_up = ($attempt >= pg_mail_max_attempts());

    return array(
        'attempts' => $attempt,
        'given_up' => $given_up,
        'retry_in' => $given_up ? 0 : (int) pg_mail_backoff($attempt),
        'last_error' => pg_mail_clip((string) $error, 500),
    );
}

/**
 * How long one request of the send window sends before it answers: a third
 * of the time the host gives a request, five to twenty seconds, and at most
 * its ten messages. A host that cuts long requests otherwise ended the batch
 * in the middle and left its recipients held for fifteen minutes.
 *
 * @param mixed $limit ini_get('max_execution_time'); 0 is no limit
 * @return int seconds
 */
function pg_email_campaign_batch_seconds($limit)
{
    $limit = (int) $limit;

    return ($limit > 0) ? max(5, min(20, (int) floor($limit / 3))) : 20;
}

/**
 * How long a message waits for each answer of the mail server: what is left
 * of the request after a full batch, less five seconds for the closing
 * writes; ten to sixty seconds.
 *
 * @param mixed $limit         the request's limit in seconds; 0 is no limit
 * @param int   $batch_seconds when the last message may start
 * @return int seconds
 */
function pg_email_campaign_answer_wait($limit, $batch_seconds)
{
    $limit = (int) $limit;

    return ($limit > 0) ? max(10, min(60, $limit - (int) $batch_seconds - 5)) : 60;
}

/**
 * Whether a run stops because the mail server takes nothing at all: ten
 * messages refused with none accepted, or fewer once the time for them is
 * up. Going on would spend one of every recipient's attempts on the same
 * outage.
 *
 * @param int   $sent    messages accepted in this run
 * @param int   $refused messages refused in this run
 * @param float $elapsed seconds since the run started
 * @param int   $seconds the time for ten messages
 * @return bool
 */
function pg_email_campaign_server_refuses($sent, $refused, $elapsed, $seconds)
{
    return ((int) $sent === 0) && ((int) $refused > 0) && (((int) $refused >= 10) || ((float) $elapsed >= (int) $seconds));
}

/**
 * A delivery error without the recipient's own address: a mail server names
 * it in every refusal, so the same reason read as another one for each
 * recipient and was counted as one e-mail.
 *
 * @param string $error
 * @param string $address
 * @return string
 */
function pg_email_campaign_error_text($error, $address)
{
    $address = trim((string) $address);
    $error = (string) $error;

    if ($address === '') {
        return $error;
    }

    $address = preg_quote($address, '/');

    // PHPMailer's "address: reason" list first, then the server's "<address>".
    $text = preg_replace('/(?<![\w.+-])(?:' . $address . ':\s*|<' . $address . '>:?\s*)/iu', '', $error);

    return ($text === null) ? $error : trim($text);
}

/**
 * Stores a refused delivery on its email_recipients row (needs the retry
 * columns, pg_email_retry_ready()). A recipient given up is complete as far
 * as the campaign is concerned and marked failed; any other waits for
 * next_attempt_at. A run passes its claim token: the row is written only
 * while it holds the claim, and the claim is released.
 *
 * @param int         $recipient_id
 * @param string      $email_address    for the activity log line
 * @param int         $attempts_before  attempts stored before this one
 * @param string|null $claim_token      the run's claim, null without the retry columns
 * @param string      $user             the activity log user
 * @return bool true when the recipient was given up
 */
function pg_email_campaign_record_failure($recipient_id, $email_address, $attempts_before, $claim_token = null, $user = 'UNKNOWN')
{
    $failure = pg_email_campaign_failure($attempts_before, pg_email_campaign_error_text(pg_mail_last_error(), $email_address));

    $sql_set = "attempts = '" . (int) $failure['attempts'] . "', last_error = '" . e($failure['last_error']) . "'";

    if ($failure['given_up']) {
        $sql_set .= ", complete = '1', failed = '1'";
    } else {
        $sql_set .= ", next_attempt_at = UNIX_TIMESTAMP() + " . (int) $failure['retry_in'];
    }

    $sql_where = "id = '" . (int) $recipient_id . "'";

    if ($claim_token !== null) {
        $sql_set .= ", claimed_at = 0, claim_token = ''";
        $sql_where = "(" . $sql_where . ") AND (claim_token = '" . e((string) $claim_token) . "')";
    }

    db("UPDATE email_recipients SET " . $sql_set . " WHERE " . $sql_where);

    if ($failure['given_up']) {
        log_activity(lang(array(
            'string' => 'A campaign e-mail to {var:1} was given up after {var:2} attempts: {var:3}',
            'vars'   => array($email_address, $failure['attempts'], $failure['last_error']),
        )), $user);
    }

    return $failure['given_up'];
}

/**
 * The columns that mark a campaign recipient the send gate stopped: done for
 * the campaign and counted with the undelivered ones, with no attempt made.
 * A given-up recipient always has at least one attempt, so attempts = 0
 * tells a suppressed one apart. Pure.
 *
 * @return array column => value
 */
function pg_email_campaign_suppressed_set()
{
    return array('complete' => 1, 'failed' => 1, 'attempts' => 0);
}

/**
 * Skip a recipient whose address bounced or complained
 * (includes/fn/mail_bounces.php). With the retry columns the recipient is
 * marked as pg_email_campaign_suppressed_set() says, so the campaign counts
 * it; without them it is dropped, as an opted-out recipient is.
 *
 * @param int         $id           email_recipients.id
 * @param string      $address      the recipient's address
 * @param bool        $retry_ready  pg_email_retry_ready()
 * @param string|null $claim_token  the run's claim, released with the mark
 * @return bool  whether the recipient was skipped
 */
function pg_email_campaign_skip_suppressed($id, $address, $retry_ready, $claim_token = null)
{
    if (!function_exists('pg_mail_address_blocked') || !pg_mail_address_blocked($address)) {
        return false;
    }

    $id = (int) $id;

    if (!$retry_ready) {
        db("DELETE FROM email_recipients WHERE id = '" . $id . "'");

        return true;
    }

    $set = array();

    foreach (pg_email_campaign_suppressed_set() as $column => $value) {
        $set[] = $column . " = '" . (int) $value . "'";
    }

    $set[] = "last_error = '" . e(lang('Not sent: the address bounced or complained.')) . "'";

    $where = "(id = '" . $id . "')";

    if ($claim_token !== null) {
        $set[] = "claimed_at = 0";
        $set[] = "claim_token = ''";
        $where .= " AND (claim_token = '" . e((string) $claim_token) . "')";
    }

    db("UPDATE email_recipients SET " . implode(', ', $set) . " WHERE " . $where);

    return true;
}

/**
 * A campaign's progress as a whole percent: 100 only once nobody is left, 0
 * for a campaign to nobody. Pure.
 *
 * @param int $done
 * @param int $total
 * @return int
 */
function pg_email_campaign_percent($done, $total)
{
    if ((int) $total <= 0) {
        return 0;
    }

    return ((int) $done >= (int) $total) ? 100 : min(99, (int) round((int) $done / (int) $total * 100));
}

/**
 * The finish of a Send now run, counted from the campaign's recipients.
 * Only accepted deliveries count as sent, so the percent reaches 100 only
 * when every recipient got the message. The campaign is complete once no
 * recipient waits for another attempt; given-up recipients let it finish,
 * as in the job.
 *
 * @param int $total      recipients of the campaign
 * @param int $delivered  complete and not failed
 * @param int $failed     given up after the last attempt, suppressed ones
 *                        included
 * @param int $waiting    not complete: waiting for another attempt
 * @param int $suppressed of $failed, skipped by the send gate (the address
 *                        bounced or complained)
 * @param bool $job_enabled  whether the campaign job retries waiting
 *                        recipients by itself; without it only another Send
 *                        now does, and the text says so
 * @param string $next_attempt  the earliest time a waiting recipient may be
 *                        tried again, formatted for the reader ('' for none)
 * @return array percent, all_sent, complete, heading, message
 */
function pg_email_campaign_send_summary($total, $delivered, $failed, $waiting, $suppressed = 0, $job_enabled = true, $next_attempt = '')
{
    $total = (int) $total;
    $delivered = (int) $delivered;
    $suppressed = max(0, min((int) $suppressed, (int) $failed));
    $failed = (int) $failed - $suppressed;
    $waiting = (int) $waiting;

    $all_sent = ($total > 0) && ($delivered >= $total);

    $percent = pg_email_campaign_percent($delivered, $total);

    // Everybody opted out since the campaign was made.
    if ($total === 0) {
        return array(
            'percent' => 100,
            'all_sent' => false,
            'complete' => true,
            'heading' => lang('Nothing Was Sent'),
            'message' => lang('Nobody was left to send to: the recipients have opted out since the campaign was created.'),
        );
    }

    if ($all_sent) {
        return array(
            'percent' => $percent,
            'all_sent' => true,
            'complete' => true,
            'heading' => lang('Campaign Sent'),
            'message' => lang('The e-mail campaign has been sent to all recipients.'),
        );
    }

    $message = lang(array(
        'string' => 'Delivered to {var:1} of {var:2} recipients.',
        'vars'   => array(pg_format_number($delivered, 0), pg_format_number($total, 0)),
    ));

    if ($failed > 0) {
        $message .= ' ' . lang(array(
            'string' => '{var:1} e-mail(s) could not be delivered and will not be tried again.',
            'vars'   => array(pg_format_number($failed, 0)),
        ));
    }

    if ($suppressed > 0) {
        $message .= ' ' . lang(array(
            'string' => '{var:1} address(es) were skipped because they bounced or complained.',
            'vars'   => array(pg_format_number($suppressed, 0)),
        ));
    }

    if (($waiting > 0) && $job_enabled) {
        $message .= ' ' . lang(array(
            'string' => '{var:1} e-mail(s) could not be delivered yet and wait for another attempt.',
            'vars'   => array(pg_format_number($waiting, 0)),
        ));
    } elseif ($waiting > 0) {
        // Nothing retries them while the job is off: only another Send now,
        // once their backoff has passed.
        $message .= ' ' . lang(array(
            'string' => '{var:1} e-mail(s) could not be delivered yet. To try them again, press Send Campaign again.',
            'vars'   => array(pg_format_number($waiting, 0)),
        ));

        if ((string) $next_attempt !== '') {
            $message .= ' ' . lang(array(
                'string' => 'They can be tried again from {var:1}.',
                'vars'   => array((string) $next_attempt),
            ));
        }
    }

    return array(
        'percent' => $percent,
        'all_sent' => false,
        'complete' => ($waiting === 0),
        'heading' => lang('Some E-mails Could Not Be Delivered'),
        'message' => $message,
    );
}

/**
 * Why the send window does not send a campaign of this status: '' for a
 * ready campaign and for a complete one (the window shows its summary),
 * else the translated reason. The edit screen offers Send Campaign only for
 * a ready campaign; this keeps the window to the same rule for a link
 * opened earlier.
 *
 * @param string $status
 * @return string
 */
function pg_email_campaign_send_refusal($status)
{
    switch ((string) $status) {
        case 'ready':
        case 'complete':
            return '';

        case 'paused':
            return lang('The campaign is paused. To send it, set its status to Ready to Send.');

        case 'cancelled':
            return lang('The e-mail campaign may not be sent because it is cancelled.  Please update the status in order to send the e-mail campaign.');
    }

    return lang('The campaign may not be sent in its current status.');
}

/**
 * The line naming the most frequent delivery error of a campaign and how
 * many recipients it stopped; '' when there is none.
 *
 * @param string $error  email_recipients.last_error
 * @param int    $count
 * @return string plain text
 */
function pg_email_campaign_problem_line($error, $count)
{
    $error = trim((string) $error);

    if (($error === '') || ((int) $count < 1)) {
        return '';
    }

    return lang(array(
        'string' => 'Reason ({var:2} e-mail(s)): {var:1}',
        'vars'   => array($error, pg_format_number((int) $count, 0)),
    ));
}

/**
 * The most frequent error of the recipients still waiting or given up, with
 * its count, and the earliest time a waiting recipient may be tried again.
 * Needs the retry columns (pg_email_retry_ready()); without them all three
 * are empty.
 *
 * @param int $campaign_id
 * @return array error, count, next_attempt_at (0 when none waits)
 */
function pg_email_campaign_delivery_problem($campaign_id)
{
    $problem = array('error' => '', 'count' => 0, 'next_attempt_at' => 0);

    if (!pg_email_retry_ready()) {
        return $problem;
    }

    $campaign_id = (int) $campaign_id;

    $row = db_item(
        "SELECT last_error, COUNT(*) AS number
        FROM email_recipients
        WHERE " . pg_email_campaign_problem_where($campaign_id) . "
        GROUP BY last_error
        ORDER BY number DESC
        LIMIT 1");

    if ($row) {
        $problem['error'] = (string) $row['last_error'];
        $problem['count'] = (int) $row['number'];
    }

    $problem['next_attempt_at'] = (int) db_value(
        "SELECT MIN(next_attempt_at)
        FROM email_recipients
        WHERE
            (email_campaign_id = '" . $campaign_id . "')
            AND (complete = '0')");

    return $problem;
}

/**
 * The recipients whose delivery error the reason line counts: waiting or
 * given up with a stored error and at least one attempt. A recipient the
 * send gate skipped (pg_email_campaign_suppressed_set(): attempts = 0)
 * is left out: the summary counts it on its own line, and its "bounced or
 * complained" text outnumbered and hid the SMTP error the line offers to
 * fix. Pure.
 *
 * @param int $campaign_id
 * @return string SQL condition
 */
function pg_email_campaign_problem_where($campaign_id)
{
    return "(email_campaign_id = '" . (int) $campaign_id . "')
            AND (last_error != '')
            AND ((complete = '0') OR (failed = '1'))
            AND (attempts > 0)";
}

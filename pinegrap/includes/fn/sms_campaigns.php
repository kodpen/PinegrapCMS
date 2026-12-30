<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * SMS campaigns: a text sent to the contacts of chosen contact groups, now or
 * at a time, beside the e-mail campaigns. A campaign is a sms_campaigns row
 * with its groups in contact_groups_sms_campaigns_xref (2026.11.0, 11.0.137).
 * The general job queues a due campaign once: one `marketing` message per
 * number through pg_sms_enqueue(), which refuses a number without SMS
 * consent, one İYS refused and any message while the sender identity is
 * empty, and appends the identity and the type label. Nothing here sends or
 * writes the queue itself.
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
 * Whether the 2026.11.0 upgrade has created the campaign tables.
 *
 * @return bool
 */
function pg_sms_campaigns_ready()
{
    return pg_schema_has('sms_campaigns') && pg_schema_has('contact_groups_sms_campaigns_xref') && pg_sms_queue_ready();
}

/**
 * How long a queued campaign message may wait for its send: a promotion that
 * reaches a phone the next morning, after the queue stood still overnight,
 * is a message nobody asked for at that hour.
 *
 * @return int seconds
 */
function pg_sms_campaign_expiry()
{
    return 6 * 3600;
}

/**
 * How many numbers of a campaign's audience are sent before their messages
 * expire (pg_sms_campaign_expiry()), at the queue's pace: one pass every
 * interval of the general job, each taking at most $per_pass marketing
 * messages. An estimate for the screen: service messages and a slow provider
 * take from the same passes. No database.
 *
 * @param int $audience numbers the campaign goes to
 * @param int $per_pass pg_sms_queue_marketing_per_pass() when null
 * @param int $interval seconds between passes (the general job's interval)
 * @param int $expiry   pg_sms_campaign_expiry() when null
 * @return int
 */
function pg_sms_campaign_reach($audience, $per_pass = null, $interval = 60, $expiry = null)
{
    $audience = max(0, (int) $audience);
    $per_pass = ($per_pass === null) ? pg_sms_queue_marketing_per_pass() : (int) $per_pass;
    $expiry = ($expiry === null) ? pg_sms_campaign_expiry() : (int) $expiry;

    if ((int) $interval <= 0) {
        return $audience;
    }

    // The first pass runs in the job run that queues the campaign.
    return min($audience, $per_pass * (int) ceil($expiry / (int) $interval));
}

/**
 * A queued campaign's result: the messages queued minus those that expired
 * unsent, and what the queue still knows of them. No database.
 *
 * @param int   $queued_count the campaign's queued_count
 * @param array $outbox       pg_sms_campaign_outbox_counts()
 * @return array queued, sent, waiting, failed, expired
 */
function pg_sms_campaign_result_counts($queued_count, array $outbox)
{
    $expired = (int) ($outbox['expired'] ?? 0);

    return array(
        'queued'  => max(0, (int) $queued_count - $expired),
        'sent'    => (int) ($outbox['sent'] ?? 0),
        'waiting' => (int) ($outbox['queued'] ?? 0) + (int) ($outbox['sending'] ?? 0),
        'failed'  => (int) ($outbox['failed'] ?? 0) + (int) ($outbox['uncertain'] ?? 0),
        'expired' => $expired,
    );
}

/**
 * What the SMS queue still knows of a campaign, in words. A week after the
 * campaign its sent messages have left the queue while the failed ones stay
 * for a month: counted then, a campaign that reached everybody read "0 sent".
 * Pure but for lang().
 *
 * @param array $counts    pg_sms_campaign_result_counts()
 * @param int   $queued_at the campaign's queued_at
 * @param int   $now
 * @return array sent_known (the sent ones are all still counted), text (plain
 *               text, '' when there is nothing to say)
 */
function pg_sms_campaign_queue_words(array $counts, $queued_at, $now)
{
    if (((int) $now - (int) $queued_at) < pg_sms_queue_sent_kept()) {
        return array('sent_known' => true, 'text' => lang(array('string' => 'In the SMS queue: {var:1} sent, {var:2} waiting, {var:3} failed', 'vars' => array(
            pg_format_number($counts['sent'], 0),
            pg_format_number($counts['waiting'], 0),
            pg_format_number($counts['failed'], 0),
        ))));
    }

    return array('sent_known' => false, 'text' => ($counts['failed'] > 0)
        ? lang(array('string' => 'Failed: {var:1}. Sent messages are counted for 7 days.', 'vars' => array(pg_format_number($counts['failed'], 0))))
        : '');
}

/**
 * The status names a campaign shows.
 *
 * @return array status => label
 */
function pg_sms_campaign_statuses()
{
    return array(
        'draft'     => lang('Draft'),
        'ready'     => lang('Scheduled'),
        'queued'    => lang('Queued for sending'),
        'paused'    => lang('Paused'),
        'cancelled' => lang('Cancelled'),
    );
}

/**
 * One row of the SMS campaign screen's status column (inside a card's
 * .row): the label left, the value right, a line under it. Pure.
 *
 * @param string $label  The label, plain text
 * @param string $value  The value, already HTML
 * @return string  HTML
 */
function pg_sms_campaign_status_row($label, $value)
{
    return '
                        <div class="col-12 d-flex justify-content-between gap-3 py-2 border-bottom">
                            <span>' . h($label) . '</span>
                            <span class="fw-bold text-end text-break">' . $value . '</span>
                        </div>';
}

/**
 * The queue reference of one campaign message: what makes a second run of
 * the same campaign find the message already queued.
 *
 * @param int $campaign_id
 * @param int $contact_id
 * @return string
 */
function pg_sms_campaign_reference($campaign_id, $contact_id)
{
    return 'smscampaign:' . (int) $campaign_id . ':' . (int) $contact_id;
}

/**
 * The LIKE pattern of every message of one campaign in the SMS queue.
 *
 * @param int $campaign_id
 * @return string
 */
function pg_sms_campaign_reference_like($campaign_id)
{
    return 'smscampaign:' . (int) $campaign_id . ':%';
}

/**
 * Whether a campaign has a result to show: its texts were handed to the SMS
 * queue, also when it was stopped before all of them went out. Pure.
 *
 * @param array $campaign status, queued_at
 * @return bool
 */
function pg_sms_campaign_has_result($campaign)
{
    return ($campaign['status'] === 'queued')
        || (($campaign['status'] === 'cancelled') && ((int) $campaign['queued_at'] > 0));
}

/**
 * The longest campaign text, in characters: the layer's limit
 * (pg_sms_max_length()) less the line break, sender identity and type label
 * pg_sms_check() appends before it applies that limit.
 *
 * @param array $marketing pg_sms_marketing_normalize()
 * @return int
 */
function pg_sms_campaign_body_limit($marketing)
{
    return max(0, pg_sms_max_length() - mb_strlen("\n" . pg_sms_marketing_footer($marketing), 'UTF-8'));
}

/**
 * What the create and edit screen saves; no database.
 *
 * send is 'draft' (kept, never sent), 'now' (ready from now) or 'at'
 * (ready from $start_at, which must lie ahead). A draft may lack a text or a
 * group; a campaign that will be sent needs both. A text longer than
 * $limit (pg_sms_campaign_body_limit()) is refused, a draft's too: the layer
 * would refuse every message of it. A posted group the user may not pick is
 * dropped, as the e-mail campaign screen drops it; one the campaign was saved
 * with ($kept) stays as it is, or a save would write to the people an
 * excluded group leaves out.
 *
 * @param array    $post      name, body, send, contact_group_<id>
 * @param array    $groups    ids of the groups the user may pick
 * @param int      $now
 * @param int|null $start_at  the posted time as a timestamp, null when it
 *                            could not be read
 * @param int|null $limit     the longest text, null for no check
 * @param array    $kept      the saved groups (pg_sms_campaign_saved_groups())
 * @return array errors (list of messages), values (name, body, status,
 *               start_at, included, excluded)
 */
function pg_sms_campaign_decide($post, $groups, $now, $start_at, $limit = null, $kept = array())
{
    $errors = array();

    // A field posted as a list (name[]=x) counts as not given: cast, it
    // would be saved as "Array".
    $field = function ($key, $default = '') use ($post) {
        return (isset($post[$key]) && is_scalar($post[$key])) ? (string) $post[$key] : $default;
    };

    $name = trim($field('name'));
    $body = trim(str_replace("\r\n", "\n", $field('body')));
    $send = $field('send', 'draft');

    if (function_exists('mb_substr')) {
        $name = mb_substr($name, 0, 100);
    }

    $included = array();
    $excluded = array();

    foreach ($groups as $group_id) {
        $choice = $field('contact_group_' . (int) $group_id);

        if ($choice === 'included') {
            $included[] = (int) $group_id;
        } elseif ($choice === 'excluded') {
            $excluded[] = (int) $group_id;
        }
    }

    foreach ($kept as $group) {
        $group_id = (int) $group['contact_group_id'];

        if (in_array($group_id, array_map('intval', $groups), true)) {
            continue;
        }

        if ($group['type'] === 'included') {
            $included[] = $group_id;
        } else {
            $excluded[] = $group_id;
        }
    }

    $status = 'draft';
    $start = 0;

    // Counted as the layer counts it when the message is checked.
    if (($limit !== null) && (mb_strlen(pg_sms_text($body), 'UTF-8') > (int) $limit)) {
        $errors[] = lang(array('string' => 'The text is longer than {var:1} characters, the room left beside the sender identity and the type label.', 'vars' => array((int) $limit)));
    }

    if ($send === 'now' || $send === 'at') {
        $status = 'ready';

        if ($body === '') {
            $errors[] = lang('Please enter the text of the message.');
        } elseif (!$included) {
            $errors[] = lang('Please include at least one contact group.');
        } elseif ($send === 'now') {
            $start = (int) $now;
        } elseif ($start_at === null) {
            $errors[] = lang('Please enter the date and time to send at.');
        } elseif ((int) $start_at < (int) $now) {
            $errors[] = lang('The date and time to send at has already passed.');
        } else {
            $start = (int) $start_at;
        }
    }

    return array(
        'errors' => $errors,
        'values' => array(
            'name'     => $name,
            'body'     => $body,
            'status'   => $status,
            'start_at' => $start,
            'included' => $included,
            'excluded' => $excluded,
        ),
    );
}

/**
 * The numbers a campaign goes to; no database. One message per number: the
 * first contact of a number keeps it, so its reference stays the same on a
 * second run. A number that a contact of an excluded group has, in any form
 * it can be written in, is left out; a phone that is no mobile number
 * (pg_sms_number(), by the contact's own country) is skipped and counted by
 * pg_sms_campaign_unreadable_pick().
 *
 * @param array $included rows id, mobile_phone, home_country, business_country
 *                        of the included groups
 * @param array $excluded the same of the excluded groups
 * @return array number => contact id
 */
function pg_sms_campaign_audience_pick($included, $excluded)
{
    $left_out = array();

    foreach ($excluded as $row) {
        $left_out[str_replace(pg_sms_number_separators(), '', trim((string) ($row['mobile_phone'] ?? '')))] = true;
    }

    $audience = array();

    foreach ($included as $row) {
        $number = pg_sms_number($row['mobile_phone'] ?? '', pg_sms_contact_countries($row));

        if (($number === '') || isset($audience[$number])
            || ($left_out && array_intersect_key($left_out, array_flip(pg_sms_number_variants($number))))) {
            continue;
        }

        $audience[$number] = (int) $row['id'];
    }

    return $audience;
}

/**
 * The contacts of the included groups whose mobile number cannot be read, so
 * that they get no message: each once, without those an excluded group holds
 * too. No database.
 *
 * @param array $included as pg_sms_campaign_audience_pick() takes them
 * @param array $excluded
 * @return int[] contact ids
 */
function pg_sms_campaign_unreadable_pick($included, $excluded)
{
    $left_out = array_flip(array_map('intval', array_column($excluded, 'id')));
    $unreadable = array();

    foreach ($included as $row) {
        $id = (int) $row['id'];

        if (!isset($left_out[$id]) && (trim((string) ($row['mobile_phone'] ?? '')) !== '')
            && (pg_sms_number($row['mobile_phone'], pg_sms_contact_countries($row)) === '')) {
            $unreadable[$id] = $id;
        }
    }

    return array_values($unreadable);
}

/**
 * Whether the job should queue the campaign now.
 *
 * @param array $campaign status, start_at
 * @param int   $now
 * @return bool
 */
function pg_sms_campaign_due($campaign, $now)
{
    return (($campaign['status'] ?? '') === 'ready') && ((int) ($campaign['start_at'] ?? 0) <= (int) $now);
}

/**
 * Queues one message per number through the SMS layer's queue, as the
 * marketing kind. A refusal (no consent, refused by İYS, no sender identity,
 * SMS not set up) is counted and the number left, never sent another way.
 * A message already queued by an earlier run counts as queued.
 *
 * @param array    $campaign id, body
 * @param array    $audience number => contact id
 * @param int      $now
 * @param callable $enqueue  pg_sms_enqueue() or a stand-in with its signature
 * @return array queued, refused
 */
function pg_sms_campaign_queue($campaign, $audience, $now, $enqueue = 'pg_sms_enqueue')
{
    $counts = array('queued' => 0, 'refused' => 0);

    foreach ($audience as $number => $contact_id) {
        // With its plus: the layer reads the number again, and bare digits
        // would refuse a foreign number or take one for a Turkish mobile.
        $result = call_user_func($enqueue, pg_sms_dial((string) $number), (string) $campaign['body'], 'marketing', array(
            'reference'  => pg_sms_campaign_reference($campaign['id'], $contact_id),
            'expires_at' => (int) $now + pg_sms_campaign_expiry(),
        ));

        if (!empty($result['ok'])) {
            $counts['queued']++;
        } else {
            $counts['refused']++;
        }
    }

    return $counts;
}

/**
 * Why no SMS campaign of this site can go out at all, in the words the queue
 * refuses each message with: the sender identity is empty, or SMS has no
 * provider (pg_sms_site_refusal()).
 *
 * @param array|null  $marketing pg_sms_marketing_normalize() shape; read from
 *                               the settings when null
 * @param string|null $site      pg_sms_site_refusal() when null
 * @return string '' when it can
 */
function pg_sms_campaign_unsendable($marketing = null, $site = null)
{
    if (!pg_sms_marketing_identity_filled(($marketing === null) ? pg_sms_marketing_settings() : pg_sms_marketing_normalize($marketing))) {
        return pg_sms_marketing_identity_missing();
    }

    return ($site === null) ? pg_sms_site_refusal() : $site;
}

/**
 * What sending a text to an audience would do, by the checks the queue makes
 * of each message (pg_sms_enqueue()) and the provider's reach, with nothing
 * written: how many numbers would be written to, how many are refused and
 * why, and how many parts each message is billed as.
 *
 * @param string $body
 * @param array  $audience number => contact id
 * @param array  $options  stand-ins for a test: marketing (settings),
 *                         site (pg_sms_site_refusal()), refusals (callable,
 *                         pg_sms_marketing_permissions()), reachable
 *                         (callable: number => bool)
 * @return array numbers, refused, refusals (list of reason, count; the most
 *               frequent first), reach (of numbers, those sent before the
 *               messages expire), message (text as sent with the sender
 *               identity and label, encoding gsm or ucs2, parts), total_parts
 */
function pg_sms_campaign_rehearse($body, $audience, $options = array())
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/sms_reply.php');

    $marketing = pg_sms_marketing_normalize(isset($options['marketing']) ? $options['marketing'] : pg_sms_marketing_settings());
    $site = isset($options['site']) ? $options['site'] : pg_sms_site_refusal();
    $refusals_of = isset($options['refusals']) ? $options['refusals'] : 'pg_sms_marketing_permissions';
    $provider = isset($options['reachable']) ? '' : pg_sms_provider();
    $reachable = isset($options['reachable']) ? $options['reachable'] : function ($number) use ($provider) {
        return pg_sms_reachable($number, $provider);
    };

    $numbers = array_map('strval', array_keys($audience));
    $text = pg_sms_text($body);
    $text = ($text === '') ? '' : pg_sms_marketing_text($text, $marketing);

    // The text and the sender identity are the same for every number.
    $check = $numbers ? pg_sms_check(pg_sms_dial($numbers[0]), $body, 'marketing', $marketing) : array('error' => '');
    $refusals = ($check['error'] === '') ? call_user_func($refusals_of, $numbers) : array();
    $reasons = array();
    $taken = 0;

    foreach ($numbers as $number) {
        $reason = $check['error'];

        if ($reason === '') {
            $reason = $refusals[$number];
        }

        if ($reason === '') {
            $reason = $site;
        }

        if (($reason === '') && !call_user_func($reachable, $number)) {
            $reason = lang('The SMS provider does not send to this number.');
        }

        if ($reason === '') {
            $taken++;
        } else {
            $reasons[$reason] = isset($reasons[$reason]) ? $reasons[$reason] + 1 : 1;
        }
    }

    arsort($reasons);
    $list = array();

    foreach ($reasons as $reason => $count) {
        $list[] = array('reason' => (string) $reason, 'count' => $count);
    }

    $parts = pg_sms_parts($text);

    return array(
        'numbers'     => $taken,
        'refused'     => count($numbers) - $taken,
        'refusals'    => $list,
        'reach'       => pg_sms_campaign_reach($taken),
        'message'     => array('text' => $text, 'encoding' => $parts['encoding'], 'parts' => $parts['parts']),
        'total_parts' => $taken * $parts['parts'],
    );
}

/**
 * The contacts of a campaign's groups, as the e-mail campaign picks them: a
 * contact who opted in, and in a subscription group did not opt out of
 * that group, with a mobile number.
 *
 * @param int $campaign_id
 * @return array number => contact id
 */
function pg_sms_campaign_audience($campaign_id)
{
    return pg_sms_campaign_audience_of_groups(pg_sms_campaign_saved_groups($campaign_id));
}

/**
 * The contact groups saved with a campaign.
 *
 * @param int $campaign_id
 * @return array rows contact_group_id, type (included or excluded)
 */
function pg_sms_campaign_saved_groups($campaign_id)
{
    $result = db_q(
        "SELECT contact_group_id, type FROM contact_groups_sms_campaigns_xref WHERE sms_campaign_id = ?",
        array((string) (int) $campaign_id));

    if ($result === false) {
        return array();
    }

    $groups = array();

    while ($row = mysqli_fetch_assoc($result)) {
        $groups[] = $row;
    }

    return $groups;
}

/**
 * The audience of a choice of contact groups, saved or on the screen.
 *
 * @param array $groups rows contact_group_id, type (included or excluded)
 * @return array number => contact id
 */
function pg_sms_campaign_audience_of_groups(array $groups)
{
    $rows = pg_sms_campaign_group_contacts($groups);

    return pg_sms_campaign_audience_pick($rows['included'], $rows['excluded']);
}

/**
 * The contacts with something in their mobile number, of a choice of contact
 * groups: of the included ones those a campaign may write to, of the excluded
 * ones all.
 *
 * @param array $groups rows contact_group_id, type (included or excluded)
 * @return array included, excluded: rows id, mobile_phone, home_country,
 *               business_country
 */
function pg_sms_campaign_group_contacts(array $groups)
{
    $rows = array('included' => array(), 'excluded' => array());

    foreach ($groups as $group) {
        if ($group['type'] === 'included') {
            $result = db_q(
                "SELECT contacts.id, contacts.mobile_phone, contacts.home_country, contacts.business_country
                FROM contacts_contact_groups_xref
                LEFT JOIN contact_groups ON contacts_contact_groups_xref.contact_group_id = contact_groups.id
                LEFT JOIN contacts ON contacts_contact_groups_xref.contact_id = contacts.id
                LEFT JOIN opt_in ON (contacts_contact_groups_xref.contact_id = opt_in.contact_id) AND (contacts_contact_groups_xref.contact_group_id = opt_in.contact_group_id)
                WHERE
                    (contacts_contact_groups_xref.contact_group_id = ?)
                    AND (contacts.opt_in = 1)
                    AND ((contact_groups.email_subscription != 1) OR (opt_in.opt_in = 1) OR (opt_in.opt_in IS NULL))
                    AND (contacts.mobile_phone != '')
                ORDER BY contacts.id",
                array((string) (int) $group['contact_group_id']));
            $type = 'included';
        } else {
            $result = db_q(
                "SELECT contacts.id, contacts.mobile_phone, contacts.home_country, contacts.business_country
                FROM contacts_contact_groups_xref
                LEFT JOIN contacts ON contacts_contact_groups_xref.contact_id = contacts.id
                WHERE
                    (contacts_contact_groups_xref.contact_group_id = ?)
                    AND (contacts.mobile_phone != '')",
                array((string) (int) $group['contact_group_id']));
            $type = 'excluded';
        }

        while ($result && ($row = mysqli_fetch_assoc($result))) {
            $rows[$type][] = $row;
        }
    }

    return $rows;
}

/**
 * The line of the campaign screen for the contacts whose mobile number
 * cannot be read: how many, why they get no message, and who they are, the
 * first twenty by name with a link to the contact. Named are only contacts
 * the person at the screen may open.
 *
 * @param int[] $contact_ids pg_sms_campaign_unreadable_pick()
 * @param array $user        the person at the screen
 * @return string HTML, '' for none
 */
function pg_sms_campaign_unreadable_html(array $contact_ids, $user)
{
    if (!$contact_ids) {
        return '';
    }

    $count = count($contact_ids);
    $named = array();
    $names = array();

    foreach (validate_contacts_access($user, true) ? $contact_ids : array() as $contact_id) {
        if (validate_contact_access($user, $contact_id)) {
            $named[] = (int) $contact_id;
        }

        if (count($named) === 20) {
            break;
        }
    }

    foreach ($named ? (array) db_items(
        "SELECT id, first_name, last_name, company, email_address, mobile_phone
        FROM contacts
        WHERE id IN (" . implode(', ', $named) . ")
        ORDER BY last_name, first_name, id") : array() as $row) {
        $name = trim($row['first_name'] . ' ' . $row['last_name']);

        foreach (array('company', 'email_address') as $column) {
            $name = ($name === '') ? trim((string) $row[$column]) : $name;
        }

        $names[] = '<li><a href="edit_contact.php?id=' . (int) $row['id'] . '">' . h(($name !== '') ? $name : lang('No name')) . '</a> <span class="text-break" dir="ltr">' . h($row['mobile_phone']) . '</span></li>';
    }

    return
        '<div class="col-12 my-3"><div class="alert theme-warning" role="status">
            <p class="mb-0">' . h(($count === 1)
                ? lang('The mobile phone of 1 contact in the selected contact groups cannot be read as a mobile number, so this contact gets no message. Check the number and write it with its country code.')
                : lang(array('string' => 'The mobile phones of {var:1} contacts in the selected contact groups cannot be read as mobile numbers, so these contacts get no message. Check the numbers and write them with their country code.', 'vars' => array(pg_format_number($count, 0))))) . '</p>
            ' . ($names ? '<ul class="mt-2 mb-0">' . implode('', $names) . '</ul>' : '')
            . (($names && ($count > count($names))) ? '<p class="mt-2 mb-0">' . h(lang(array('string' => 'and {var:1} more', 'vars' => array(pg_format_number($count - count($names), 0))))) . '</p>' : '') . '
        </div></div>';
}

/**
 * Queues every due campaign; the general job calls it before it sends the
 * SMS queue. A campaign is claimed by moving it from ready to queued first,
 * so two runs at once never queue it twice; one a run was cut off in is
 * finished by the next (pg_sms_campaigns_resume()).
 *
 * @param int $now
 * @return int campaigns queued or finished
 */
function pg_sms_campaigns_run_due($now = null)
{
    if (!pg_sms_campaigns_ready()) {
        return 0;
    }

    $now = ($now === null) ? time() : (int) $now;

    // A campaign goes with the right of the person who scheduled it; without
    // it the campaign waits for a person. While a right cannot be read nothing
    // is queued, and the next run asks again.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/campaign_hold.php');
    pg_campaign_held_reasons_prune('sms');

    // Before anything new: these were on their way already.
    $done = pg_sms_campaigns_resume($now);

    if (!pg_sms_campaigns_hold_without_right($now, 'UNKNOWN')) {
        error_log('sms_campaigns: the right of a campaign\'s scheduler could not be read; the next run tries again');
        return $done;
    }

    // After a standstill: one more than a day late waits for a person.
    pg_sms_campaigns_hold_late($now, 'UNKNOWN');

    $result = db_q(
        "SELECT id, body, status, start_at FROM sms_campaigns WHERE status = 'ready' AND start_at <= ? ORDER BY start_at, id LIMIT 5",
        array((string) $now));

    if ($result === false) {
        return $done;
    }

    $campaigns = array();

    while ($row = mysqli_fetch_assoc($result)) {
        $campaigns[] = $row;
    }

    foreach ($campaigns as $campaign) {
        if (!pg_sms_campaign_due($campaign, $now)) {
            continue;
        }

        // Whoever queues a campaign holds its lock and leaves a mark until all
        // its numbers were asked: a mark without the lock is a run cut off.
        if (!pg_sms_campaign_queueing_lock($campaign['id'])) {
            continue;
        }

        pg_config_text_save(pg_sms_campaign_queueing_name($campaign['id']), (string) $now);

        $claim = db_q(
            "UPDATE sms_campaigns SET status = 'queued', queued_at = ? WHERE id = ? AND status = 'ready'",
            array((string) $now, (string) (int) $campaign['id']));

        if (($claim !== false) && (pg_sms_campaign_changed_rows() === 1)) {
            pg_sms_campaign_queue_all($campaign, $now);
            $done++;
        }

        pg_config_text_save(pg_sms_campaign_queueing_name($campaign['id']), '');
        pg_sms_campaign_queueing_unlock($campaign['id']);
    }

    return $done;
}

/**
 * The config_text name that stands while a campaign's messages are being put
 * into the SMS queue. Pure.
 *
 * @param int $campaign_id
 * @return string
 */
function pg_sms_campaign_queueing_name($campaign_id)
{
    return 'sms_campaign_queueing_' . (int) $campaign_id;
}

/**
 * Takes the named lock of the run that queues a campaign. The database gives
 * it back by itself when that run's connection ends, however it ended.
 *
 * @param int $campaign_id
 * @return bool false while another run holds it
 */
function pg_sms_campaign_queueing_lock($campaign_id)
{
    return (int) db_value("SELECT GET_LOCK(CONCAT('pg_sms_campaign_', MD5(CONCAT(DATABASE(), ':', " . (int) $campaign_id . "))), 0)") === 1;
}

/**
 * @param int $campaign_id
 * @return void
 */
function pg_sms_campaign_queueing_unlock($campaign_id)
{
    db_value("SELECT RELEASE_LOCK(CONCAT('pg_sms_campaign_', MD5(CONCAT(DATABASE(), ':', " . (int) $campaign_id . "))))");
}

/**
 * Finishes the campaigns a run was cut off in (the host's time limit, a
 * restart): it had moved them to queued, so no later run took them, the
 * numbers it had not reached got nothing and the result read "0 queued".
 *
 * @param int $now
 * @return int campaigns finished
 */
function pg_sms_campaigns_resume($now)
{
    $done = 0;

    foreach ((array) db_values("SELECT name FROM config_text WHERE name LIKE 'sms!_campaign!_queueing!_%' ESCAPE '!'") as $name) {
        $id = (int) substr((string) $name, strlen(pg_sms_campaign_queueing_name(0)) - 1);

        if (!pg_sms_campaign_queueing_lock($id)) {
            continue;
        }

        // Read under the lock: the run that held it may have finished.
        $campaign = ((int) db_value("SELECT COUNT(*) FROM config_text WHERE name = '" . e($name) . "'") === 1)
            ? db_item("SELECT id, body, status, queued_at FROM sms_campaigns WHERE id = '" . $id . "'")
            : null;

        if ($campaign && ((string) $campaign['status'] === 'queued')) {
            pg_sms_campaign_queue_all($campaign, $now);
            $done++;
        } elseif ($campaign && ((string) $campaign['status'] === 'cancelled')) {
            pg_sms_campaign_take_back($id);
        }

        pg_config_text_save($name, '');
        pg_sms_campaign_queueing_unlock($id);
    }

    return $done;
}

/**
 * Takes back what was queued after a campaign was stopped; its count is what
 * is left of it.
 *
 * @param int $campaign_id
 * @return void
 */
function pg_sms_campaign_take_back($campaign_id)
{
    pg_sms_campaign_unqueue($campaign_id);
    db_q("UPDATE sms_campaigns SET queued_count = (SELECT COUNT(*) FROM sms_outbox WHERE reference LIKE ?) WHERE id = ?",
        array(pg_sms_campaign_reference_like($campaign_id), (string) (int) $campaign_id));
}

/**
 * Puts a claimed campaign's messages into the SMS queue and writes the
 * counts. Numbers that have a message of it already are counted, not written
 * to again, so a run that was cut off is finished here as well; past the
 * messages' expiry nothing is added any more. Called with the campaign's
 * lock held.
 *
 * @param array $campaign id, body, queued_at (when it was cut off before)
 * @param int   $now
 * @return void
 */
function pg_sms_campaign_queue_all($campaign, $now)
{
    $id = (int) $campaign['id'];
    $queued_at = (int) ($campaign['queued_at'] ?? 0);
    $queued_at = ($queued_at > 0) ? $queued_at : (int) $now;
    $contacts = pg_sms_campaign_group_contacts(pg_sms_campaign_saved_groups($id));
    $unreadable = count(pg_sms_campaign_unreadable_pick($contacts['included'], $contacts['excluded']));
    $audience = pg_sms_campaign_audience_pick($contacts['included'], $contacts['excluded']);
    $there = array_flip((array) db_values("SELECT recipient FROM sms_outbox WHERE reference LIKE '" . e(pg_sms_campaign_reference_like($id)) . "'"));
    $late = ($queued_at + pg_sms_campaign_expiry()) <= (int) $now;

    $counts = pg_sms_campaign_queue($campaign, $late ? array() : array_diff_key($audience, $there), $queued_at);
    $counts['queued'] += count($there);

    db_q(
        "UPDATE sms_campaigns SET queued_count = ?, refused_count = ? WHERE id = ?",
        array((string) $counts['queued'], (string) $counts['refused'], (string) $id));

    // Stopped while its texts were still being queued.
    if ((string) db_value("SELECT status FROM sms_campaigns WHERE id = '" . $id . "'") === 'cancelled') {
        pg_sms_campaign_take_back($id);
    }

    pg_announce('campaign.sent', pg_campaign_sent_event('sms', $id, 'manual'));

    log_activity(lang(array(
        'string' => 'SMS campaign queued: {var:1} messages, {var:2} numbers refused by the SMS checks',
        'vars'   => array($counts['queued'], $counts['refused']),
    )) . ($unreadable ? '; ' . lang(array('string' => '{var:1} contacts with a mobile number that cannot be read', 'vars' => array($unreadable))) : ''), 'UNKNOWN');
}

/**
 * The rows the last statement changed.
 *
 * @return int
 */
function pg_sms_campaign_changed_rows()
{
    return (int) mysqli_affected_rows(db::$con);
}

/**
 * Takes a campaign's messages that still wait out of the SMS queue. One the
 * queue run has claimed ('sending') is with the provider and stays.
 *
 * @param int $campaign_id
 * @return int messages taken out
 */
function pg_sms_campaign_unqueue($campaign_id)
{
    $deleted = db_q("DELETE FROM sms_outbox WHERE (reference LIKE ?) AND (status = 'queued')",
        array(pg_sms_campaign_reference_like($campaign_id)));

    return ($deleted === false) ? 0 : max(0, pg_sms_campaign_changed_rows());
}

/**
 * A campaign's messages that still wait in the SMS queue: what
 * pg_sms_campaign_unqueue() would take out.
 *
 * @param int $campaign_id
 * @return int
 */
function pg_sms_campaign_waiting($campaign_id)
{
    return (int) db_value("SELECT COUNT(*) FROM sms_outbox WHERE (reference LIKE '" . e(pg_sms_campaign_reference_like($campaign_id)) . "') AND (status = 'queued')");
}

/**
 * Cancels a scheduled campaign, before the job queues it.
 *
 * @param int $campaign_id
 * @param int $user_id
 * @return int 1 when it was cancelled, 0 when it is no longer scheduled
 *             (queued, cancelled or deleted meanwhile), -1 when the write
 *             failed
 */
function pg_sms_campaign_cancel($campaign_id, $user_id)
{
    $cancelled = db_q("UPDATE sms_campaigns SET status = 'cancelled', updated_at = ?, updated_by = ? WHERE id = ? AND status = 'ready'",
        array((string) time(), (string) (int) $user_id, (string) (int) $campaign_id));

    if ($cancelled === false) {
        return -1;
    }

    return (pg_sms_campaign_changed_rows() === 1) ? 1 : 0;
}

/**
 * Stops a campaign whose texts are going out: it is cancelled and what still
 * waits in the SMS queue is not sent. What went out stays sent and counted.
 *
 * @param int $campaign_id
 * @param int $user_id
 * @return int messages taken out of the queue; 0 when none waited any more
 *             (the campaign stays as it is); -1 when it is not being sent
 */
function pg_sms_campaign_stop($campaign_id, $user_id)
{
    $campaign_id = (string) (int) $campaign_id;

    // Cancelled first: the job, still queueing a large audience, then takes
    // back what it adds after this.
    $claimed = db_q("UPDATE sms_campaigns SET status = 'cancelled', updated_at = ?, updated_by = ? WHERE id = ? AND status = 'queued'",
        array((string) time(), (string) (int) $user_id, $campaign_id));

    if (($claimed === false) || (pg_sms_campaign_changed_rows() !== 1)) {
        return -1;
    }

    $stopped = pg_sms_campaign_unqueue($campaign_id);

    if ($stopped === 0) {
        db_q("UPDATE sms_campaigns SET status = 'queued' WHERE id = ?", array($campaign_id));

        return 0;
    }

    db_q("UPDATE sms_campaigns SET queued_count = CASE WHEN queued_count > ? THEN queued_count - ? ELSE 0 END WHERE id = ?",
        array((string) $stopped, (string) $stopped, $campaign_id));

    return $stopped;
}

/**
 * The state a campaign message is counted under: its status, or 'expired'
 * for one past its expiry that never reached the provider: a queued row the
 * next run fails without an attempt, or a failed row with no provider
 * (pg_sms_queue_run() records none for an expired one). Pure.
 *
 * @param int $now
 * @return string SQL expression over sms_outbox
 */
function pg_sms_campaign_outbox_state_sql($now)
{
    return "CASE
                WHEN (expires_at > 0) AND (expires_at <= " . (int) $now . ") AND ((status = 'queued') OR ((status = 'failed') AND (provider = ''))) THEN 'expired'
                ELSE status
            END";
}

/**
 * What became of a campaign's queued messages while the queue keeps them
 * (sent rows are swept after 7 days, failed ones after 30), by
 * pg_sms_campaign_outbox_state_sql().
 *
 * @param int $campaign_id
 * @return array status (or expired) => count
 */
function pg_sms_campaign_outbox_counts($campaign_id)
{
    $counts = array();

    $result = db_q(
        "SELECT
            " . pg_sms_campaign_outbox_state_sql(time()) . " AS state,
            COUNT(*) AS number
        FROM sms_outbox
        WHERE reference LIKE ?
        GROUP BY state",
        array(pg_sms_campaign_reference_like($campaign_id)));

    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $counts[$row['state']] = (int) $row['number'];
    }

    return $counts;
}

/**
 * Why messages of a campaign did not go out, by the reason the queue keeps on
 * each: failed, of unknown outcome, or waiting for another attempt after one
 * that failed. An expired message is left out, the result counts it on its
 * own.
 *
 * @param int $campaign_id
 * @return array list of error, count; the most frequent first
 */
function pg_sms_campaign_problems($campaign_id)
{
    $problems = array();

    foreach ((array) db_items(
        "SELECT last_error, COUNT(*) AS number
        FROM sms_outbox
        WHERE
            (reference LIKE '" . e(pg_sms_campaign_reference_like($campaign_id)) . "')
            AND (last_error != '')
            AND ((status IN ('failed', 'uncertain')) OR ((status = 'queued') AND (attempts > 0)))
            AND (" . pg_sms_campaign_outbox_state_sql(time()) . " != 'expired')
        GROUP BY last_error
        ORDER BY number DESC, last_error") as $row) {
        $problems[] = array('error' => (string) $row['last_error'], 'count' => (int) $row['number']);
    }

    return $problems;
}

/**
 * The lines that tell a campaign's reasons: the five most frequent, then how
 * many messages the others stopped. Pure but for lang().
 *
 * @param array $problems pg_sms_campaign_problems()
 * @return array plain text lines
 */
function pg_sms_campaign_problem_lines(array $problems)
{
    $lines = array();

    foreach (array_slice($problems, 0, 5) as $problem) {
        $lines[] = lang(array(
            'string' => 'Reason ({var:2} message(s)): {var:1}',
            'vars'   => array($problem['error'], pg_format_number($problem['count'], 0)),
        ));
    }

    $others = array_sum(array_column(array_slice($problems, 5), 'count'));

    if ($others > 0) {
        $lines[] = lang(array('string' => 'Other reasons: {var:1} message(s)', 'vars' => array(pg_format_number($others, 0))));
    }

    return $lines;
}

/**
 * The contact groups a user may pick for a campaign.
 *
 * @param array $user
 * @return array id => name
 */
function pg_sms_campaign_groups($user)
{
    $groups = array();

    $result = db_q("SELECT id, name FROM contact_groups ORDER BY name", array());

    while ($result && ($row = mysqli_fetch_assoc($result))) {
        if (validate_contact_group_access($user, $row['id'])) {
            $groups[(int) $row['id']] = $row['name'];
        }
    }

    return $groups;
}

/**
 * Whether an UPDATE of an existing campaign really saved the edit; no
 * database. The UPDATE only touches a draft, scheduled or held campaign, so no
 * changed row means either the same values saved again within the same
 * second (still editable) or a campaign the job claimed, someone cancelled
 * or deleted after the screen read it.
 *
 * @param int         $affected   mysqli_affected_rows() of the UPDATE
 * @param string|null $status_now the campaign's status read after it, null
 *                                when the row is gone
 * @param string[]    $from       the statuses the UPDATE touches
 * @return bool
 */
function pg_sms_campaign_update_landed($affected, $status_now, $from = array('draft', 'ready', 'paused'))
{
    if ((int) $affected === 1) {
        return true;
    }

    return ((int) $affected === 0) && in_array($status_now, $from, true);
}

/**
 * Writes a campaign and its groups.
 *
 * @param int   $id     0 for a new campaign
 * @param array $values pg_sms_campaign_decide() values
 * @param int   $user_id
 * @param string $read_as the status the campaign was read with; given, it is
 *                        written only while it still has that one. '' for any
 *                        status it can be edited in
 * @return int the campaign's id, 0 when it or its groups could not be
 *             written (a scheduled one is then kept as a draft), -1 when the
 *             campaign is no longer a draft, scheduled or held (queued, cancelled
 *             or deleted since the screen read it): nothing was written
 */
function pg_sms_campaign_save($id, $values, $user_id, $read_as = '')
{
    $editable = array('draft', 'ready', 'paused');
    $from = in_array($read_as, $editable, true) ? array($read_as) : $editable;
    $now = (string) time();
    $user_id = (string) (int) $user_id;

    if ($id) {
        $result = db_q(
            "UPDATE sms_campaigns SET name = ?, body = ?, status = ?, start_at = ?, updated_at = ?, updated_by = ?
            WHERE id = ? AND status IN ('" . implode("', '", $from) . "')",
            array($values['name'], $values['body'], $values['status'], (string) $values['start_at'], $now, $user_id, (string) (int) $id));

        // The groups of a campaign the job has queued are its record of who
        // it went to, and the job reads them right after its claim: they are
        // left as they are when the edit did not land.
        // Read before any other query replaces it.
        $affected = ($result !== false) ? mysqli_affected_rows(db::$con) : -1;

        if (($result !== false) && ($affected !== 1)) {
            $status_now = db_value("SELECT status FROM sms_campaigns WHERE id = '" . (int) $id . "'");

            if (!pg_sms_campaign_update_landed($affected, $status_now, $from)) {
                return -1;
            }
        }
    } else {
        $result = db_q(
            "INSERT INTO sms_campaigns (name, body, status, start_at, created_at, created_by, updated_at, updated_by)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
            array($values['name'], $values['body'], $values['status'], (string) $values['start_at'], $now, $user_id, $now, $user_id));

        $id = ($result === false) ? 0 : (int) mysqli_insert_id(db::$con);
    }

    if (($result === false) || !$id) {
        return 0;
    }

    // A held campaign was answered by this save.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/campaign_hold.php');
    pg_campaign_held_clear('sms', (int) $id);

    // The new groups go in before the old ones go: a refused write leaves the
    // campaign with the groups it had. They are still not the ones the screen
    // showed, and the job would send to them: the campaign is kept as a draft
    // and the save reported as failed.
    if (!pg_sms_campaign_groups_save((int) $id, $values)) {
        db_q("UPDATE sms_campaigns SET status = 'draft', start_at = 0 WHERE id = ? AND status = 'ready'", array((string) (int) $id)) or output_error('Query failed.');

        return 0;
    }

    return (int) $id;
}

/**
 * Puts the groups of $values in place of the ones the campaign has.
 *
 * @param int   $id
 * @param array $values `included` and `excluded`, contact group ids
 * @return bool false when the database refused; no old group is lost then
 */
function pg_sms_campaign_groups_save($id, $values)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_rows_replace.php');

    $rows = array();

    foreach (array('included', 'excluded') as $type) {
        foreach ($values[$type] as $group_id) {
            $rows[] = array('contact_group_id' => (string) (int) $group_id, 'type' => $type);
        }
    }

    $held = (array) db_items("SELECT contact_group_id, type FROM contact_groups_sms_campaigns_xref WHERE sms_campaign_id = '" . (int) $id . "'");
    $sql = pg_list_rows_statements('contact_groups_sms_campaigns_xref', 'sms_campaign_id', $id, $rows, $held);

    foreach (array_merge($sql['add'], $sql['drop']) as $statement) {
        if (db_q($statement) === false) {
            pg_list_rows_refused();

            return false;
        }
    }

    return true;
}

/**
 * Deletes SMS campaigns and their contact group links; a role 3 user deletes
 * only campaigns they created. A queued campaign's messages stay in the SMS
 * queue.
 *
 * @param array $ids  sms_campaigns ids
 * @param array $user validate_user()
 * @return int how many were deleted
 */
function pg_sms_campaigns_delete(array $ids, array $user)
{
    $deleted = 0;

    foreach ($ids as $id) {
        // A nested list (ids[][]=x) cast to int is 1: skipped, it would
        // delete campaign 1.
        if (!is_scalar($id) || ((int) $id < 1)) {
            continue;
        }

        $id = (int) $id;
        $owner = db_value("SELECT created_by FROM sms_campaigns WHERE id = '" . $id . "'");

        if (($owner === null) || (((int) $user['role'] === 3) && ((int) $owner !== (int) $user['id']))) {
            continue;
        }

        // A failed DELETE ends the request before the xref rows go or the
        // campaign is counted as deleted.
        db_q("DELETE FROM sms_campaigns WHERE id = ?", array((string) $id)) or output_error('Query failed.');
        db_q("DELETE FROM contact_groups_sms_campaigns_xref WHERE sms_campaign_id = ?", array((string) $id)) or output_error('Query failed.');
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/campaign_hold.php');
        pg_campaign_held_clear('sms', $id);
        $deleted++;
    }

    return $deleted;
}

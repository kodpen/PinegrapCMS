<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * E-mail campaign profiles turned into flows: the converter, as pure
 * functions, and the dry-run report worked out from the rows with nothing
 * written. A chain (a profile started by an action and the profiles that
 * follow its e-mail, as a tree) becomes one flow: the event start box, a
 * Condition for a calendar event or a product, a Wait for the profile's delay
 * and send time, the Send an e-mail box; each follower hangs after its leader's e-mail
 * as a Condition on the e-mail sent, a Wait and its own e-mail. A chain any
 * profile of which no box can carry stays whole as profiles, with the
 * reason. The update step that writes the flows is a step of its own.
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
 * The event a profile's action becomes, '' for an action no start box
 * covers (it keeps running as a profile) or for a follower
 * (email_campaign_sent). Pure.
 *
 * @param string $action email_campaign_profiles.action
 * @return string
 */
function pg_profile_flow_event($action)
{
    $events = array(
        'custom_form_submitted'   => 'form.submitted',
        'order_completed'         => 'order.created',
        'order_shipped'           => 'order.shipped',
        'order_delivered'         => 'order.delivered',
        'contact_group_joined'    => 'contact_group.joined',
        'calendar_event_reserved' => 'calendar_event.reserved',
        'subscription_renewed'    => 'subscription.renewed',
        'subscription_failed'     => 'subscription.failed',
        'subscription_cancelled'  => 'subscription.cancelled',
        'booking_confirmed'       => 'booking.confirmed',
        'booking_rescheduled'     => 'booking.rescheduled',
        'booking_cancelled'       => 'booking.cancelled',
        'credit_issued'           => 'credit.issued',
        'order_abandoned'         => 'order.abandoned',
        'order_review_request'    => 'order.review_due',
        'product_ordered'         => 'order.product_ordered',
        'credit_expiring'         => 'credit.expiring',
        'access_ending'           => 'access.ending',
        'subscription_price_changed' => 'subscription.price_changed',
        'subscription_updated'    => 'subscription.updated',
    );

    return $events[(string) $action] ?? '';
}

/**
 * The event a head profile becomes: its action's, but the payment for a form
 * that always takes a fee, where its campaigns start. Pure.
 *
 * @param array $profile action; form_fee (pg_form_payment_campaign_start())
 * @return string
 */
function pg_profile_flow_profile_event($profile)
{
    $event = pg_profile_flow_event($profile['action'] ?? '');

    return (($event === 'form.submitted') && (($profile['form_fee'] ?? '') === 'always')) ? 'form.paid' : $event;
}

/**
 * How many days before the last day of bought access a profile writes, as the
 * start box counts them: whole days, 1 to PG_EVENT_DAYS_BEFORE_MAX, written
 * in days or in hours. Pure.
 *
 * @param array $profile schedule_length, schedule_unit
 * @return int 0 when no start box has that number
 */
function pg_profile_flow_access_days($profile)
{
    $length = max(0, (int) ($profile['schedule_length'] ?? 0));

    if (($profile['schedule_unit'] ?? '') === 'hours') {
        $length = (($length % 24) === 0) ? intdiv($length, 24) : 0;
    }

    return ($length <= PG_EVENT_DAYS_BEFORE_MAX) ? $length : 0;
}

/**
 * The start box a head profile becomes and, for a calendar event or a
 * product, the Condition that narrows it to that one. Pure.
 *
 * @param array $profile email_campaign_profiles row
 * @return array start (event box config, null without a start), condition
 *               (config or null)
 */
function pg_profile_flow_start($profile)
{
    $event = pg_profile_flow_profile_event($profile);
    $item = (int) ($profile['action_item_id'] ?? 0);

    if ($event === '') {
        return array('start' => null, 'condition' => null);
    }

    // A profile never told anybody of each e-mail it sent, so the flow tells
    // its owner of failed runs alone; the start box's "Tell me" changes it.
    $start = array('event' => $event, 'page_id' => 0, 'status' => '', 'channel_id' => 0, 'tell' => 'failures');
    $condition = null;

    if (in_array($event, array('form.submitted', 'form.paid'), true)) {
        $start['page_id'] = $item;
    } elseif ($event === 'contact_group.joined') {
        $start['status'] = (string) $item;
    } elseif ($event === 'order.shipped') {
        // The profile's e-mail goes for every address marked shipped, with
        // a tracking number or without one.
        $start['untracked'] = true;
    } elseif ($event === 'calendar_event.reserved') {
        $condition = array('rule' => array('type' => 'value', 'ref' => '{{trigger.record_id}}', 'op' => 'eq', 'value' => (string) $item));
    } elseif ($event === 'order.product_ordered') {
        $condition = array('rule' => array('type' => 'value', 'ref' => '{{trigger.product_id}}', 'op' => 'eq', 'value' => (string) $item));
    } elseif ($event === 'access.ending') {
        $start['days_before'] = pg_profile_flow_access_days($profile);
    }

    return array('start' => $start, 'condition' => $condition);
}

/**
 * Whether a profile's action ever fires for the item it names: a form, a
 * contact group, a calendar event or a product action is asked for its item,
 * every other action for item 0 alone (create_auto_email_campaigns() matches
 * action_item_id), so a profile naming anything else sends nothing. Pure.
 *
 * @param array $profile action, action_item_id
 * @return bool
 */
function pg_profile_flow_item_fires($profile)
{
    $item = (int) ($profile['action_item_id'] ?? 0);
    $named = in_array(pg_profile_flow_event($profile['action'] ?? ''), array('form.submitted', 'contact_group.joined', 'calendar_event.reserved', 'order.product_ordered'), true);

    return $named ? ($item > 0) : ($item === 0);
}

/**
 * The Wait box a profile's delay and send time become: none for "at once,
 * any time", a wait of its length moved on to its send time, or for a
 * calendar event a wait until the event's start less the length, or its start
 * or end and the length after it; before the end of bought access the days
 * are the start box's, so its send time alone; else why no Wait box can
 * carry it. Pure.
 *
 * @param array $profile   action, schedule_length, schedule_unit, schedule_time,
 *                         schedule_period, schedule_base
 * @param int   $max       the longest wait in minutes (WS_FLOW_DELAY_MAX)
 * @return array ok, config (null for no Wait box), minutes (how long it
 *               holds a run, 0 for until a date), reason (a lang()
 *               spec, '' when it carries)
 */
function pg_profile_flow_wait($profile, $max)
{
    $length = max(0, (int) ($profile['schedule_length'] ?? 0));
    $unit = (($profile['schedule_unit'] ?? '') === 'hours') ? 'hours' : 'days';
    $minutes = $length * (($unit === 'hours') ? 60 : 1440);
    $clock = substr((string) ($profile['schedule_time'] ?? ''), 0, 5);
    $time = (preg_match('/^\d\d:\d\d$/', $clock) && ($clock !== '00:00')) ? $clock : '';
    $before = (($profile['schedule_period'] ?? '') === 'before');
    $refuse = function ($reason) {
        return array('ok' => false, 'config' => null, 'minutes' => 0, 'reason' => $reason);
    };

    if (($profile['action'] ?? '') === 'access_ending') {
        if (pg_profile_flow_access_days($profile) === 0) {
            return $refuse(array('string' => 'It does not write a whole number of days, 1 to {var:1}, before the last day, as a flow\'s start does.', 'vars' => PG_EVENT_DAYS_BEFORE_MAX));
        }

        // The flow starts with the first job run after midnight: in the
        // day's first hour that run may come after the send time, and a Wait
        // box would then take the next day's.
        if ($time < '01:00') {
            return array('ok' => true, 'config' => null, 'minutes' => 0, 'reason' => '');
        }

        $length = $minutes = 0;
        $unit = 'days';
        $before = false;
    }

    $moments = array('calendar_event_start_time' => 'start_at', 'calendar_event_end_time' => 'end_at');
    $moment = $moments[(string) ($profile['schedule_base'] ?? '')] ?? '';

    if ($moment !== '') {
        if ($before && ($moment === 'end_at')) {
            return $refuse(array('string' => 'It counts back from the calendar event\'s end, which a campaign profile may not.'));
        }

        // The Wait box moves a moment on to its time of day, never back: a
        // send time before the start would land later than the profile's,
        // with no length too (the profile then sends on the start's day or
        // the day before, the Wait box after the start).
        if ($before && ($time !== '')) {
            return $refuse(array('string' => 'It sends at a time of day before the calendar event\'s start, which a Wait box would move to later.'));
        }

        // The Wait box keeps the time before or after its date within the
        // same limit.
        if ($minutes > (int) $max) {
            return $refuse(array('string' => 'It waits longer than a flow\'s Wait box may.'));
        }

        return array('ok' => true, 'minutes' => 0, 'reason' => '', 'config' => array('mode' => 'until',
            'side' => (!$before && ($length > 0)) ? 'after' : 'before', 'at' => '{{trigger.' . $moment . '}}',
            'amount' => $length, 'unit' => $unit, 'time' => $time, 'passed' => 'end'));
    }

    if ($before && ($length > 0)) {
        return $refuse(array('string' => 'It sends before its action, which no Wait box can do.'));
    }

    // Counted back from its action and then moved to a time of day on that
    // day or the day before, its moment has always passed: the profile makes
    // no campaign, while a Wait box would move on to the time and send.
    if ($before && ($time !== '')) {
        return $refuse(array('string' => 'Its send time falls before its action, so it sends nothing today.'));
    }

    if ($minutes > (int) $max) {
        return $refuse(array('string' => 'It waits longer than a flow\'s Wait box may.'));
    }

    if (($length === 0) && ($time === '')) {
        return array('ok' => true, 'config' => null, 'minutes' => 0, 'reason' => '');
    }

    return array('ok' => true, 'minutes' => $minutes + (($time !== '') ? 1440 : 0), 'reason' => '',
        'config' => array('mode' => 'for', 'side' => 'before', 'at' => '', 'amount' => $length, 'unit' => $unit, 'time' => $time, 'passed' => 'go'));
}

/**
 * The Send an e-mail box a profile becomes: to the person of the run's
 * record, its purpose, its subject and plain text or its page, its sender.
 * Pure.
 *
 * @param array $profile
 * @return array the box's config
 */
function pg_profile_flow_email($profile)
{
    $html = (($profile['format'] ?? '') === 'html');

    return array(
        'to'         => '',
        'subject'    => (string) ($profile['subject'] ?? ''),
        'body'       => $html ? '' : (string) ($profile['body'] ?? ''),
        'page_id'    => $html ? (int) ($profile['page_id'] ?? 0) : 0,
        'recipient'  => 'record_person',
        'purpose'    => (($profile['purpose'] ?? '') === 'transactional') ? 'info' : 'marketing',
        'from_name'  => (string) ($profile['from_name'] ?? ''),
        'from_email' => (string) ($profile['from_email_address'] ?? ''),
        'reply_to'   => (string) ($profile['reply_email_address'] ?? ''),
        'bcc'        => (string) ($profile['bcc_email_address'] ?? ''),
    );
}

/**
 * Whether the Send an e-mail box would cut its subject or plain text: the
 * box keeps them shorter than a profile may (ws_step_config_normalize()).
 * Spaces and line ends the box tidies are no cut. Pure.
 *
 * @param array $email pg_profile_flow_email()
 * @return bool
 */
function pg_profile_flow_email_cut($email)
{
    if (!function_exists('ws_step_config_normalize')) {
        return false;
    }

    $kept = ws_step_config_normalize('email', $email);
    $subject = (string) ($email['subject'] ?? '');
    $body = (string) ($email['body'] ?? '');

    return ($kept['subject'] !== ws_flow_line($subject, max(1, mb_strlen($subject))))
        || ($kept['body'] !== ws_flow_lines($body, max(1, mb_strlen($body))));
}

/**
 * The ^^fields^^ a profile's texts use, each once, in their order, read as
 * the campaign reads them (replace_variables()): any name, a form field's
 * hyphen, space or non-ASCII letter included. Pure.
 *
 * @param string[] $texts subject, plain text, the page's regions
 * @return string[]
 */
function pg_profile_flow_fields_used($texts)
{
    $names = array();

    foreach ((array) $texts as $text) {
        if (preg_match_all('/\^\^(.*?)\^\^/i', (string) $text, $matches)) {
            foreach ($matches[1] as $name) {
                $names[$name] = $name;
            }
        }
    }

    return array_values($names);
}

/**
 * The ^^fields^^ a flow would leave unfilled: those its start's values and
 * the recipient's contact do not give (ws_flow_mail_fields()), a campaign's
 * own name for a start value counted as given. Pure.
 *
 * @param string[] $used   pg_profile_flow_fields_used()
 * @param string[] $starts the start box's output keys
 * @return string[]
 */
function pg_profile_flow_fields_missing($used, $starts)
{
    $filled = array_merge((array) $starts, array('name', 'first_name', 'last_name', 'record_id', 'event'));

    foreach (ws_flow_mail_field_aliases() as $name => $key) {
        if (in_array($key, $filled, true)) {
            $filled[] = $name;
        }
    }

    return array_values(array_diff((array) $used, $filled));
}

/**
 * The names of the fields the e-mail box builds at send for an event
 * (ws_flow_mail_families()), whatever the record says: what a profile's text
 * may hold to read the same in a flow. Pure but for lang().
 *
 * @param string $event
 * @return array name => '' for a plain field, 'person' for a link only the
 *               record's person gets, 'copied' for one a copy of that mail
 *               keeps; a link the event never fills is a plain field
 */
function pg_profile_flow_family_names($event)
{
    $family = ws_flow_mail_families()[(string) $event] ?? null;

    if ($family === null) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/' . $family['file']);

    switch ($family['file']) {
        case 'flow_mail_fields_subscription.php':
            $fields = ws_flow_mail_subscription_empty_fields($event);
            break;

        case 'flow_mail_fields_review.php':
            $fields = ws_flow_mail_review_fields(array());
            break;

        case 'flow_mail_fields_access.php':
            $fields = ws_flow_mail_access_fields(pg_access_ending_fields(array()), array());
            break;

        case 'flow_mail_fields_cart.php':
            $fields = ws_flow_mail_cart_fields(0, '');
            break;

        case 'flow_mail_fields_credit.php':
            $fields = ws_flow_mail_credit_fields(pg_credit_mail_fields(array()), array());
            break;

        default:
            $fields = array();
    }

    // The review links open the public product page, so a copy keeps them.
    $link = ($family['file'] === 'flow_mail_fields_review.php') ? 'copied' : 'person';
    $filled = array_column((array) call_user_func($family['words'], $event), 'key');
    $names = array();

    foreach ($fields as $field) {
        $names[(string) $field['name']] = (!empty($field['link']) && in_array($field['name'], $filled, true)) ? $link : '';
    }

    return $names;
}

/**
 * Why a flow's e-mail would lack a link the profile's has, '' when it would
 * not: a link made for the customer is filled in the text alone, and only in
 * a mail with no copy to somebody else (ws_flow_mail_family()). Pure.
 *
 * @param string[] $texts  the subject first, then the text or the page's regions
 * @param array    $fields pg_profile_flow_family_names()
 * @param string   $bcc    the profile's BCC address
 * @return array|string a lang() spec, '' for none
 */
function pg_profile_flow_link_reason($texts, $fields, $bcc)
{
    $texts = array_values((array) $texts);
    $links = array_keys(array_filter((array) $fields));
    $subject = array_intersect(pg_profile_flow_fields_used(array_slice($texts, 0, 1)), $links);

    if (!empty($subject)) {
        return array('string' => 'Its subject holds {var:1}; a flow puts a customer\'s link in the text alone.', 'vars' => '^^' . implode('^^, ^^', $subject) . '^^');
    }

    $own = (trim((string) $bcc) !== '') ? array_intersect(pg_profile_flow_fields_used($texts), array_keys((array) $fields, 'person', true)) : array();

    return !empty($own)
        ? array('string' => 'It sends a copy to its BCC address and its text holds {var:1}; a flow leaves a customer\'s link out of an e-mail with a copy.', 'vars' => '^^' . implode('^^, ^^', $own) . '^^') : '';
}

/**
 * Why a profile's action stays one though a start of its name is there: the
 * profile writes at moments that start is not told of
 * (pg_subscription_mail_action(), pg_subscription_webhook_event()), and a
 * conversion loses no e-mail. It goes by the action, whatever happened on the
 * site. The last failed charge would also start subscription.failed, where
 * its profile is silent. Pure.
 *
 * @param string $action
 * @return array|string a lang() spec, '' for none
 */
function pg_profile_flow_moment_reason($action)
{
    $reasons = array(
        'subscription_failed'    => array('string' => 'It writes when a charge fails, when a charge waits for the customer\'s confirmation and when the payment service does not know the saved card. A flow\'s start is not told of the last one, so that e-mail would be lost.'),
        'subscription_cancelled' => array('string' => 'It writes when a subscription is cancelled, when its last failed charge ends it and when it ends by itself. A flow\'s start is told of the cancellation alone, so the other two e-mails would be lost.'),
    );

    return $reasons[(string) $action] ?? '';
}

/**
 * The profiles in chains: each head (a profile started by an action) with
 * the profiles below it, each after its leader; and the followers whose
 * leader is gone (or that follow each other in a ring), which send nothing
 * today. Pure.
 *
 * @param array $profiles id => row (id, action, action_item_id)
 * @return array chains (head id => list of array(id, leader id, 0 for the
 *               head)), orphans (ids)
 */
function pg_profile_flow_chains($profiles)
{
    $below = array();

    foreach ($profiles as $id => $profile) {
        if (($profile['action'] ?? '') === 'email_campaign_sent') {
            $below[(int) $profile['action_item_id']][] = (int) $id;
        }
    }

    $chains = array();
    $placed = array();

    foreach ($profiles as $id => $profile) {
        if (($profile['action'] ?? '') === 'email_campaign_sent') {
            continue;
        }

        $chain = array(array((int) $id, 0));
        $placed[(int) $id] = true;

        for ($i = 0; $i < count($chain); $i++) {
            foreach ($below[$chain[$i][0]] ?? array() as $follower) {
                if (empty($placed[$follower])) {
                    $placed[$follower] = true;
                    $chain[] = array($follower, $chain[$i][0]);
                }
            }
        }

        $chains[(int) $id] = $chain;
    }

    $orphans = array();

    foreach ($profiles as $id => $profile) {
        if (empty($placed[(int) $id])) {
            $orphans[] = (int) $id;
        }
    }

    return array('chains' => $chains, 'orphans' => $orphans);
}

/**
 * Who owns the flow a chain becomes: the head's creator while an
 * administrator, or on the staff and holding the start's right, else the
 * first active administrator. Pure.
 *
 * @param array|null $creator  id, name, admin (bool, role 0), staff (bool),
 *                             right (bool); null when the account is gone
 * @param array      $admin    id, name of the first active administrator
 * @return array id, name, changed (bool), reason ('' when the creator keeps it)
 */
function pg_profile_flow_owner($creator, $admin)
{
    if (is_array($creator) && (!empty($creator['admin']) || (!empty($creator['staff']) && !empty($creator['right'])))) {
        return array('id' => (int) $creator['id'], 'name' => (string) $creator['name'], 'changed' => false, 'reason' => '');
    }

    if (!is_array($creator)) {
        $reason = lang('the profile\'s creator no longer has an account');
    } elseif (empty($creator['staff'])) {
        $reason = lang(array('string' => '{var:1} is no longer on the staff', 'vars' => (string) $creator['name']));
    } else {
        $reason = lang(array('string' => '{var:1} lacks the right the start needs', 'vars' => (string) $creator['name']));
    }

    return array('id' => (int) ($admin['id'] ?? 0), 'name' => (string) ($admin['name'] ?? ''), 'changed' => true, 'reason' => $reason);
}

/**
 * Why a profile's last 30 days would pass 80% of a flow's limits, '' when
 * they would not: the starts of its busiest hour against the starts an hour
 * a flow and its start box take, the runs its waits would hold open (its
 * daily starts × the days they wait) against the open runs a flow keeps.
 * Pure.
 *
 * @param array $stats   made (campaigns in 30 days), busiest (in one hour)
 * @param int   $minutes how long its chain holds a run, waits added up
 * @param array $limits  starts_hourly, open_runs
 * @return array|string the reason as a lang() spec, '' when none
 */
function pg_profile_flow_limit_reason($stats, $minutes, $limits)
{
    if ((int) ($stats['busiest'] ?? 0) > 0.8 * (int) $limits['starts_hourly']) {
        return array('string' => 'Its busiest hour made {var:1} campaigns; a flow starts at most {var:2} runs an hour.', 'vars' => array((int) $stats['busiest'], (int) $limits['starts_hourly']));
    }

    $open = pg_profile_flow_open_runs((int) ($stats['made'] ?? 0), $minutes);

    if ($open > 0.8 * (int) $limits['open_runs']) {
        return array('string' => 'It would hold about {var:1} runs open; a flow keeps at most {var:2}.', 'vars' => array($open, (int) $limits['open_runs']));
    }

    return '';
}

/**
 * About how many runs a chain holds open: its starts of 30 days spread over
 * them, times how long a run waits. Pure.
 *
 * @param int $made    campaigns in 30 days
 * @param int $minutes the chain's waits added up
 * @return int
 */
function pg_profile_flow_open_runs($made, $minutes)
{
    return (int) ceil(max(0, (int) $made) * max(0, (int) $minutes) / 43200);
}

/**
 * The flow's graph of a chain: the start, the Condition on its item, then
 * per profile its Wait and e-mail; a follower after its leader's e-mail as a
 * Condition on that e-mail's sent count. Box ids name the profile. Pure.
 *
 * @param array $chain    pg_profile_flow_chains() chain
 * @param array $profiles id => row
 * @param array $boxes    id => array(wait => config|null, email => config);
 *                        the head's start and condition under 'start'
 * @return array v, nodes, edges, notes
 */
function pg_profile_flow_graph($chain, $profiles, $boxes)
{
    $nodes = array();
    $edges = array();
    $column = array();
    $row = 0;
    $node = function ($id, $kind, $label, $config, $x, $y) use (&$nodes) {
        $nodes[] = array('id' => $id, 'kind' => $kind, 'label' => $label, 'x' => $x * 280, 'y' => $y * 160, 'config' => $config);
    };

    $node('start', 'event', '', $boxes['start']['start'], 0, 0);
    $from = array('start', 'next');

    if ($boxes['start']['condition'] !== null) {
        $of = ($boxes['start']['start']['event'] === 'order.product_ordered') ? array('product', lang('Product')) : array('calendar', lang('The calendar event'));
        $node($of[0], 'condition', $of[1], $boxes['start']['condition'], 1, 0);
        $edges[] = array('from' => 'start', 'to' => $of[0], 'on' => 'next');
        $from = array($of[0], 'yes');
    }

    foreach ($chain as $place) {
        list($id, $leader) = $place;
        $name = (string) ($profiles[$id]['name'] ?? '');
        $x = ($leader > 0) ? $column[$leader] + 1 : count($nodes);
        $y = ($leader > 0) ? ++$row : 0;
        $at = ($leader > 0) ? array('mail_' . $leader, 'done') : $from;

        if ($leader > 0) {
            $node('sent_' . $id, 'condition', lang('The e-mail before was sent'), array('rule' => array('type' => 'value', 'ref' => '{{node.mail_' . $leader . '.sent}}', 'op' => 'gte', 'value' => '1')), $x++, $y);
            $edges[] = array('from' => $at[0], 'to' => 'sent_' . $id, 'on' => $at[1]);
            $at = array('sent_' . $id, 'yes');
        }

        if ($boxes[$id]['wait'] !== null) {
            $node('wait_' . $id, 'delay', '', $boxes[$id]['wait'], $x++, $y);
            $edges[] = array('from' => $at[0], 'to' => 'wait_' . $id, 'on' => $at[1]);
            $at = array('wait_' . $id, 'done');
        }

        $node('mail_' . $id, 'email', $name, $boxes[$id]['email'], $x, $y);
        $edges[] = array('from' => $at[0], 'to' => 'mail_' . $id, 'on' => $at[1]);
        $column[$id] = $x;
    }

    return array('v' => 1, 'nodes' => $nodes, 'edges' => $edges, 'notes' => array());
}

/**
 * The whole conversion worked out from what the rows say: per chain the flow
 * it becomes, or why it stays whole as profiles. Pure.
 *
 * @param array $profiles id => email_campaign_profiles row
 * @param array $facts    per profile id: texts (subject, plain text and
 *                        the page's regions), stats (made, busiest, waiting, ahead and
 *                        farthest: minutes from a campaign's making to
 *                        its send time, average and longest);
 *                        outputs (event => start output keys), fields
 *                        (event => pg_profile_flow_family_names()), translated
 *                        (id => true where another language of the site has
 *                        words of its own), owners
 *                        (head id => pg_profile_flow_owner()), limits
 *                        (delay_max, max_nodes, starts_hourly, open_runs);
 *                        switched (head id => flow id, optional: chains a
 *                        flow was already made of, left out); ceiling
 *                        (optional: the highest profile id of the update, a
 *                        profile above it stays a profile)
 * @return array flows (head id => graph, name, paused, owner, members),
 *               left (id => reason, a lang() spec drawn by
 *               pg_profile_flow_reason_text()), orphans (ids), done (head id =>
 *               flow id of the chains already switched)
 */
function pg_profile_flow_convert($profiles, $facts)
{
    $split = pg_profile_flow_chains($profiles);
    $limits = $facts['limits'];
    $flows = array();
    $left = array();
    $done = array();

    foreach ($split['orphans'] as $id) {
        $left[$id] = array('string' => 'It follows a profile that is gone, so it sends nothing today.');
    }

    foreach ($split['chains'] as $head => $chain) {
        if (isset($facts['switched'][$head])) {
            $done[$head] = (int) $facts['switched'][$head];
            continue;
        }

        $start = pg_profile_flow_start($profiles[$head]);
        $event = is_array($start['start']) ? $start['start']['event'] : '';
        $boxes = array('start' => $start);
        $reasons = array();
        $held = array();

        // A profile made after the update is not the update's to convert.
        foreach ($chain as $place) {
            if (((int) ($facts['ceiling'] ?? 0) > 0) && ((int) $place[0] > (int) $facts['ceiling'])) {
                $reasons[$place[0]] = array('string' => 'It was made after the update.');
            }
        }

        if ($event === '') {
            $reasons[$head] = array('string' => 'No start box covers its action yet.');
        } elseif (!pg_profile_flow_item_fires($profiles[$head]) && !isset($reasons[$head])) {
            // Its start box would hear every order or every form sent.
            $reasons[$head] = array('string' => 'Its action never fires for the item it names, so it sends nothing today.');
        } elseif (!empty(pg_profile_flow_moment_reason($profiles[$head]['action'])) && !isset($reasons[$head])) {
            $reasons[$head] = pg_profile_flow_moment_reason($profiles[$head]['action']);
        } elseif ((($profiles[$head]['form_fee'] ?? '') === 'maybe') && !isset($reasons[$head])) {
            $reasons[$head] = array('string' => 'Its form does not always ask for a fee: the profile starts at the send or at the payment, a flow at one of them only.');
        }

        // A follower that is off makes no campaign today, nor do the ones
        // under it; a flow has no box that is off, so it would send them. A
        // chain all off becomes a paused flow: turning it on is turning the
        // whole chain on.
        $on = array_filter($chain, function ($place) use ($profiles) {
            return (int) ($profiles[$place[0]]['enabled'] ?? 0) === 1;
        });

        if (!empty($on)) {
            foreach ($chain as $place) {
                if (($place[1] > 0) && ((int) ($profiles[$place[0]]['enabled'] ?? 0) !== 1) && !isset($reasons[$place[0]])) {
                    $reasons[$place[0]] = array('string' => 'It is off while a profile of its chain is on; its flow would send it.');
                }
            }
        }

        foreach ($chain as $place) {
            $id = $place[0];
            $wait = pg_profile_flow_wait($profiles[$id], $limits['delay_max']);
            $until = $wait['ok'] && is_array($wait['config']) && ($wait['config']['mode'] === 'until');
            // A wait counted from the event holds a run as long as its
            // reservations were ahead of the send time, read from its last
            // 30 days' campaigns.
            $held[$id] = (($place[1] > 0) ? $held[$place[1]] : 0) + ($until ? (int) ($facts['stats'][$id]['ahead'] ?? 0) : $wait['minutes']);
            $missing = pg_profile_flow_fields_missing(pg_profile_flow_fields_used($facts['texts'][$id] ?? array()), array_merge($facts['outputs'][$event] ?? array(), array_keys($facts['fields'][$event] ?? array())));
            $link = pg_profile_flow_link_reason($facts['texts'][$id] ?? array(), $facts['fields'][$event] ?? array(), $profiles[$id]['bcc_email_address'] ?? '');
            $boxes[$id] = array('wait' => $wait['config'], 'email' => pg_profile_flow_email($profiles[$id]));

            if (isset($reasons[$id])) {
                continue;
            }

            if (!$wait['ok']) {
                $reasons[$id] = $wait['reason'];
            } elseif ($until && ((int) ($facts['stats'][$id]['farthest'] ?? 0) > (int) $limits['delay_max'])) {
                $reasons[$id] = array('string' => 'A reservation of the last 30 days was sent its mail more than 90 days later; a Wait box waits at most 90 days.');
            } elseif (!empty($missing) && ($event !== '')) {
                $reasons[$id] = array('string' => 'No value of its start fills {var:1}.', 'vars' => '^^' . implode('^^, ^^', $missing) . '^^');
            } elseif (!empty($link)) {
                $reasons[$id] = $link;
            } elseif (!empty($facts['translated'][$id])) {
                $reasons[$id] = array('string' => 'Its words are translated into another language of the site; a flow writes them in one language.');
            } elseif ((($profiles[$id]['format'] ?? '') === 'html') && ((int) ($profiles[$id]['page_id'] ?? 0) <= 0)) {
                $reasons[$id] = array('string' => 'Its page is gone.');
            } elseif (pg_profile_flow_email_cut($boxes[$id]['email'])) {
                $reasons[$id] = array('string' => 'Its subject or text is longer than a flow\'s e-mail box keeps.');
            } else {
                $limit = pg_profile_flow_limit_reason($facts['stats'][$head] ?? array(), $held[$id], $limits);

                if (!empty($limit)) {
                    $reasons[$id] = $limit;
                }
            }
        }

        $graph = empty($reasons) ? pg_profile_flow_graph($chain, $profiles, $boxes) : null;

        if (is_array($graph) && (count($graph['nodes']) > (int) $limits['max_nodes'])) {
            $reasons[$head] = array('string' => 'The flow would hold more boxes than a flow may.');
        } elseif (is_array($graph) && function_exists('ws_flow_problems')) {
            // What the publish refuses (a box without its subject or text,
            // a sender that is no address) stays, as the switch would leave
            // it; the reason is the flow's own sentence naming the box.
            $problems = ws_flow_problems($graph);

            if (!empty($problems)) {
                $box = preg_match('/^(?:sent|wait|mail)_(\d+)$/', (string) ($problems[0]['node'] ?? ''), $match) ? (int) $match[1] : $head;
                $reasons[isset($profiles[$box]) ? $box : $head] = (string) $problems[0]['text'];
            }
        }

        if (!empty($reasons)) {
            foreach ($chain as $place) {
                $first = array_keys($reasons)[0];
                $left[$place[0]] = $reasons[$place[0]] ?? array('string' => 'A profile of its chain stays: {var:1}.', 'vars' => (string) $profiles[$first]['name']);
            }

            continue;
        }

        $flows[$head] = array(
            'name'    => (string) $profiles[$head]['name'],
            'paused'  => ((int) ($profiles[$head]['enabled'] ?? 0) !== 1),
            'owner'   => $facts['owners'][$head] ?? array('id' => 0, 'name' => '', 'changed' => true, 'reason' => ''),
            'members' => array_map(function ($place) {
                return $place[0];
            }, $chain),
            'graph'   => $graph,
        );
    }

    return array('flows' => $flows, 'left' => $left, 'orphans' => $split['orphans'], 'done' => $done);
}

/**
 * One line in words of a box of a converted flow. Pure.
 *
 * @param array    $node   a graph node
 * @param string[] $events event key => the name the flow screen shows for it
 *                         (ws_events_catalog() label); a key missing is
 *                         shown as it is
 * @return string
 */
function pg_profile_flow_box_line($node, $events = array())
{
    $config = $node['config'];

    switch ($node['kind']) {
        case 'event':
            $filter = ((int) $config['page_id'] > 0) ? ' · ' . lang(array('string' => 'form #{var:1}', 'vars' => (int) $config['page_id']))
                : (($config['status'] !== '') ? ' · ' . lang(array('string' => 'contact group #{var:1}', 'vars' => $config['status'])) : '');

            if ($config['event'] === 'order.shipped') {
                $filter .= ' · ' . (!empty($config['untracked']) ? lang('tracked or not') : lang('only when tracked'));
            } elseif (isset($config['days_before'])) {
                $days = (int) $config['days_before'];
                $filter .= ' · ' . lang(array('string' => '{var:1} day{suffix:1} before the last day', 'vars' => $days, 'suffix' => array(($days === 1) ? '' : 's')));
            }

            return lang(array('string' => 'When something happens: {var:1}', 'vars' => (string) ($events[$config['event']] ?? $config['event']))) . $filter;

        case 'condition':
            return lang(array('string' => 'Condition: {var:1} {var:2} {var:3}', 'vars' => array($config['rule']['ref'], $config['rule']['op'], $config['rule']['value'])));

        case 'delay':
            $length = pg_profile_flow_length_text($config['amount'], $config['unit']);

            if ($config['mode'] !== 'until') {
                $line = lang(array('string' => 'Wait {var:1}', 'vars' => $length));
            } elseif ((int) $config['amount'] === 0) {
                $line = lang(array('string' => 'Wait until {var:1}; if it has passed, end the run', 'vars' => $config['at']));
            } elseif (($config['side'] ?? '') === 'after') {
                $line = lang(array('string' => 'Wait until {var:1} plus {var:2}; if it has passed, end the run', 'vars' => array($config['at'], $length)));
            } else {
                $line = lang(array('string' => 'Wait until {var:1} less {var:2}; if it has passed, end the run', 'vars' => array($config['at'], $length)));
            }

            return $line . (($config['time'] !== '') ? ' · ' . lang(array('string' => 'then at {var:1}', 'vars' => $config['time'])) : '');

        case 'email':
            $what = ((int) $config['page_id'] > 0) ? lang(array('string' => 'page #{var:1}', 'vars' => (int) $config['page_id'])) : lang('its text');
            $from = implode(', ', array_filter(array($config['from_name'], $config['from_email'], ($config['reply_to'] !== '') ? 'Reply-to ' . $config['reply_to'] : '', ($config['bcc'] !== '') ? 'BCC ' . $config['bcc'] : '')));

            return lang(array('string' => 'Send an e-mail “{var:1}” to the record\'s person, {var:2}, {var:3}', 'vars' => array($config['subject'], ($config['purpose'] === 'marketing') ? lang('marketing') : lang('information'), $what)))
                . (($from !== '') ? ' · ' . lang(array('string' => 'sender: {var:1}', 'vars' => $from)) : '');
    }

    return (string) $node['kind'];
}

/**
 * Why a profile stays, in the reader's language. A reason is kept
 * untranslated, as the lang() spec it is drawn from (string, vars), so a
 * report stored by the general job is drawn in whoever reads it's language;
 * a plain string (a refusal of the flow code, or a report stored before) is
 * shown as it is.
 *
 * @param array|string $reason
 * @return string
 */
function pg_profile_flow_reason_text($reason)
{
    return (is_array($reason) && isset($reason['string'])) ? (string) lang($reason) : (string) $reason;
}

/**
 * A Wait box's length in words, in the forms the flow screen uses: "1 day",
 * "3 days", "1 hour", "5 hours". Pure.
 *
 * @param int    $amount
 * @param string $unit   days or hours
 * @return string
 */
function pg_profile_flow_length_text($amount, $unit)
{
    $amount = (int) $amount;

    if ($unit === 'hours') {
        return ($amount === 1) ? lang('1 hour') : lang(array('string' => '{var:1} hours', 'vars' => $amount));
    }

    return ($amount === 1) ? lang('1 day') : lang(array('string' => '{var:1} days', 'vars' => $amount));
}

/**
 * The dry-run report as lines of text: per flow its name and state, owner,
 * boxes and counts; per profile left its name, action, state and reason with
 * its counts. Pure.
 *
 * @param array $plan     pg_profile_flow_convert()
 * @param array $profiles id => row
 * @param array $stats    id => made, busiest, waiting, no_contact (marketing)
 * @param array $events   event key => its name on the flow screen
 *                        (pg_profile_flow_box_line())
 * @return string[]
 */
function pg_profile_flow_report_lines($plan, $profiles, $stats, $events = array())
{
    // A profile's last 30 days, '' when every number is 0: a line of zeros
    // says nothing.
    $counts = function ($id) use ($stats, $profiles) {
        $row = $stats[$id] ?? array();
        $no_contact = ((($profiles[$id]['purpose'] ?? '') === 'commercial') ? (int) ($row['no_contact'] ?? 0) : 0);

        if (((int) ($row['made'] ?? 0) + (int) ($row['busiest'] ?? 0) + (int) ($row['waiting'] ?? 0) + $no_contact) === 0) {
            return '';
        }

        $line = '    ' . lang(array('string' => 'Last 30 days: {var:1} campaigns, at most {var:2} in an hour; {var:3} of them ready or paused stay with the campaign job', 'vars' => array((int) ($row['made'] ?? 0), (int) ($row['busiest'] ?? 0), (int) ($row['waiting'] ?? 0))));

        if ((($profiles[$id]['purpose'] ?? '') === 'commercial') && ((int) ($row['no_contact'] ?? 0) > 0)) {
            $line .= '; ' . lang(array('string' => '{var:1} recipients no contact holds would no longer be mailed', 'vars' => (int) $row['no_contact']));
        }

        return $line;
    };
    $state = function ($id) use ($profiles) {
        return ((int) ($profiles[$id]['enabled'] ?? 0) === 1) ? lang('on') : lang('off');
    };
    $lines = array(lang(array('string' => 'Flows: {var:1}; profiles left: {var:2}', 'vars' => array(count($plan['flows']), count($plan['left'])))));

    foreach ((array) ($plan['done'] ?? array()) as $head => $flow_id) {
        $lines[] = lang(array('string' => '“{var:1}” became flow #{var:2}', 'vars' => array((string) ($profiles[$head]['name'] ?? ''), (int) $flow_id)));
    }

    foreach ($plan['flows'] as $head => $flow) {
        $lines[] = '';
        $lines[] = lang(array('string' => '“{var:1}” ({var:2}) becomes a flow, {var:3}', 'vars' => array($flow['name'], $state($head), $flow['paused'] ? lang('paused') : lang('live'))));
        $lines[] = '  ' . lang(array('string' => 'Owner: {var:1}', 'vars' => $flow['owner']['name'])) . ($flow['owner']['changed'] ? ' (' . $flow['owner']['reason'] . ')' : '');

        foreach ($flow['graph']['nodes'] as $node) {
            $lines[] = '  - ' . pg_profile_flow_box_line($node, $events);
        }

        foreach ($flow['members'] as $id) {
            $lines[] = '  ' . lang(array('string' => 'Profile “{var:1}”', 'vars' => (string) $profiles[$id]['name']));
            if (($count = $counts($id)) !== '') {
                $lines[] = $count;
            }
        }
    }

    foreach ($plan['left'] as $id => $reason) {
        $lines[] = '';
        $lines[] = lang(array('string' => '“{var:1}” ({var:2}, {var:3}) stays a profile: {var:4}', 'vars' => array((string) $profiles[$id]['name'], (string) $profiles[$id]['action'], $state($id), pg_profile_flow_reason_text($reason))));
        if (($count = $counts($id)) !== '') {
            $lines[] = $count;
        }
    }

    return $lines;
}

/**
 * The seconds from an automatic campaign's making to its send time, in SQL
 * over email_campaigns; 0 for one that starts before it was made (a campaign
 * due at once can, by the second that turned between the two readings).
 * created_timestamp is unsigned, and an unsigned difference below zero fails
 * the query (error 1690) even inside GREATEST(0, ...), so the larger of the
 * two is taken first. Pure.
 *
 * @return string SQL
 */
function pg_profile_flow_ahead_sql()
{
    return '(GREATEST(UNIX_TIMESTAMP(start_time), created_timestamp) - created_timestamp)';
}

/**
 * Whether a customer who ordered in another language of the site gets words
 * of their own from a profile: its subject or plain text has a translation,
 * or its page has (its texts, or its links into the language's directory).
 * Only a mail about an order follows a language (pg_auto_campaign_lang()).
 *
 * @param array    $profile action, format
 * @param string[] $texts   its subject, its plain text or its page's regions
 * @return bool
 */
function pg_profile_flow_translated($profile, $texts)
{
    $others = array_diff(pg_tr_served_languages(), array(pg_tr_source_language()));

    if (empty($others)) {
        return false;
    }

    pg_tr_load();

    if (!in_array((string) $profile['action'], pg_tr_campaign_profile_actions(), true)) {
        return false;
    }

    // The words of a profile that is off are used nowhere, so no page or mail
    // would draw their translation: the store is asked, not the renderer.
    $texts = array_values(array_map('strval', (array) $texts));
    $regions = ((string) $profile['format'] === 'html') ? array_splice($texts, 1) : array();
    $hashes = array_map(function ($text) {
        return e(pg_tr_hash(pg_tr_normalize($text)));
    }, $texts);

    if ((int) db_value("SELECT COUNT(*) FROM translations AS t
        INNER JOIN translation_strings AS s ON s.id = t.string_id
        WHERE (s.hash IN ('" . implode("', '", $hashes) . "')) AND (t.language IN ('" . implode("', '", array_map('e', $others)) . "')) AND (t.text <> s.source_text)") > 0) {
        return true;
    }

    foreach ($others as $language) {
        $own = pg_tr_hold_language($language, function () use ($regions) {
            foreach ($regions as $region) {
                if (pg_auto_campaign_page_translated($region) !== $region) {
                    return true;
                }
            }

            return false;
        });

        if ($own) {
            return true;
        }
    }

    return false;
}

/**
 * What the conversion needs to know besides the profiles, read from the
 * rows, nothing written: each profile's texts (a page's regions), its last
 * 30 days, the start values of each event, each head's owner. Needs the
 * Workspace's flow modules (includes/workspace/bootstrap.php).
 *
 * @param array $profiles id => email_campaign_profiles row
 * @param int   $now
 * @return array pg_profile_flow_convert() facts, with stats
 */
function pg_profile_flow_facts($profiles, $now)
{
    $since = (int) $now - 30 * 86400;
    $facts = array('texts' => array(), 'stats' => array(), 'outputs' => array(), 'fields' => array(), 'translated' => array(), 'owners' => array(), 'events' => array(), 'limits' => array(
        'delay_max'     => WS_FLOW_DELAY_MAX,
        'max_nodes'     => WS_FLOW_MAX_NODES,
        'starts_hourly' => min(WS_FLOW_STARTS_HOURLY, WS_SCHEDULED_CHAIN_HOURLY),
        'open_runs'     => WS_FLOW_MAX_OPEN_RUNS,
    ));
    $admin = db_item("SELECT user_id AS id, user_username AS name FROM user WHERE user_role = '0'" . pg_user_enabled_sql() . " ORDER BY user_id LIMIT 1");
    $catalog = ws_events_catalog();

    foreach ($profiles as $id => $profile) {
        $texts = array((string) $profile['subject'], ($profile['format'] === 'html') ? '' : (string) $profile['body']);

        if ($profile['format'] === 'html') {
            // A field in a link is stored percent-encoded, as the send reads it.
            $texts = array_merge($texts, array_map('pg_mail_decode_merge_fields', (array) db_values("SELECT pregion_content FROM pregion WHERE pregion_page = '" . (int) $profile['page_id'] . "'")));
        }

        $facts['texts'][$id] = $texts;

        if (pg_profile_flow_translated($profile, $texts)) {
            $facts['translated'][$id] = true;
        }

        $made = "FROM email_campaigns WHERE email_campaign_profile_id = '" . (int) $id . "' AND type = 'automatic' AND created_timestamp >= '" . $since . "'";
        $facts['stats'][$id] = array(
            'made'       => (int) db_value("SELECT COUNT(*) " . $made),
            'busiest'    => (int) db_value("SELECT MAX(n) FROM (SELECT COUNT(*) AS n " . $made . " GROUP BY FLOOR(created_timestamp / 3600)) AS hours"),
            'waiting'    => (int) db_value("SELECT COUNT(*) FROM email_campaigns WHERE email_campaign_profile_id = '" . (int) $id . "' AND status IN ('ready', 'paused')"),
            // Minutes from a campaign's making to its send time: how long a
            // wait until the calendar event's start would hold the run.
            'ahead'      => (int) db_value("SELECT ROUND(AVG(" . pg_profile_flow_ahead_sql() . ") / 60) " . $made),
            'farthest'   => (int) db_value("SELECT ROUND(MAX(" . pg_profile_flow_ahead_sql() . ") / 60) " . $made),
            'no_contact' => (int) db_value("SELECT COUNT(DISTINCT " . pg_email_address_exact_sql('r.email_address') . ") FROM email_recipients r
                JOIN email_campaigns c ON c.id = r.email_campaign_id
                LEFT JOIN contacts k ON " . pg_email_address_columns_sql('k.email_address', 'r.email_address') . "
                WHERE c.email_campaign_profile_id = '" . (int) $id . "' AND c.created_timestamp >= '" . $since . "' AND k.id IS NULL"),
        );

        $event = pg_profile_flow_profile_event($profile);

        if ($event === '') {
            continue;
        }

        $facts['events'][$event] = (string) ($catalog[$event]['label'] ?? $event);

        if (!isset($facts['outputs'][$event])) {
            $facts['outputs'][$event] = array_map(function ($output) {
                return (string) $output['key'];
            }, ws_flow_trigger_outputs('event', array('event' => $event)));
            $facts['fields'][$event] = pg_profile_flow_family_names($event);
        }

        $user = db_item("SELECT user_id AS id, user_username AS name, user_role AS role FROM user WHERE user_id = '" . (int) $profile['created_user_id'] . "'" . pg_user_enabled_sql());
        $right = (string) ($catalog[$event]['right'] ?? '');
        // The start's right is a module right (ecommerce, contacts, forms,
        // calendars, ...): ws_viewer() holds those, ws_rights() only the
        // workspace's own.
        $viewer = is_array($user) ? ws_change_viewer_for_id((int) $user['id']) : null;
        // An event about a contact is written to its person only when the
        // owner may read contacts (ws_flow_mail_person()).
        $may = ($right !== '') && !empty($viewer[$right]) && ((($catalog[$event]['record'] ?? '') !== 'contact') || !empty($viewer['contacts']));
        $creator = is_array($user) ? array('id' => (int) $user['id'], 'name' => (string) $user['name'], 'admin' => ((int) $user['role'] === 0),
            'staff' => ((int) $user['role'] <= 2), 'right' => $may) : null;
        $facts['owners'][$id] = pg_profile_flow_owner($creator, is_array($admin) ? $admin : array());
    }

    return $facts;
}

/**
 * The dry-run report of turning this site's e-mail campaign profiles into
 * flows, from the rows as they are now; nothing is written.
 *
 * @param int   $now
 * @param int[] $switched head id => flow id of the chains already switched
 * @param int   $ceiling  the highest profile id the update converts, 0 for all
 * @return array plan (pg_profile_flow_convert()), lines, profiles (id =>
 *               row), stats, events (what pg_profile_flow_report_lines()
 *               draws the plan from)
 */
function pg_profile_flow_dry_run($now, $switched = array(), $ceiling = 0)
{
    $profiles = array();

    foreach ((array) db_items("SELECT * FROM email_campaign_profiles ORDER BY id") as $row) {
        // An HTML profile whose page is gone sends nothing: its page_id 0
        // says so to the converter.
        if (($row['format'] === 'html') && !db_value("SELECT page_id FROM page WHERE page_id = '" . (int) $row['page_id'] . "'")) {
            $row['page_id'] = 0;
        }

        // Where the campaigns of a form with a fee start.
        if ($row['action'] === 'custom_form_submitted') {
            $row['form_fee'] = pg_form_payment_campaign_start((int) $row['action_item_id']);
        }

        $profiles[(int) $row['id']] = $row;
    }

    $facts = pg_profile_flow_facts($profiles, $now);
    $facts['switched'] = (array) $switched;
    $facts['ceiling'] = (int) $ceiling;
    $plan = pg_profile_flow_convert($profiles, $facts);

    return array('plan' => $plan, 'lines' => pg_profile_flow_report_lines($plan, $profiles, $facts['stats'], $facts['events']),
        'profiles' => $profiles, 'stats' => $facts['stats'], 'events' => $facts['events']);
}

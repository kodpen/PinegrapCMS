<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * E-mail campaign profiles switched to the flows they become: per chain the
 * flow is saved and published as its owner, the head profile turned off by
 * one conditional update at second S, and the flow's event start box keeps
 * the profile and S. Around S an event starts the flow only where the
 * profile did not serve it (pg_profile_flow_switch_starts()). The followers
 * stay on while campaigns of a profile above them still wait, and are turned
 * off once none is left. A chain already switched is never switched again.
 *
 * The update step only marks the conversion due, in config_text
 * (pg_profile_flow_switch_state()), with the highest profile id of that
 * moment; the general job converts chain by chain within its time budget and
 * keeps the result there for the E-mail Campaign Profiles screen. The mark is
 * in every dump, so a restored database brings the one that fits its
 * profiles, or none, and is then converted again. What is converted stays
 * where the switch writes it (the flow's start box, the head turned off).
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
 * How far either side of the switch second an event is judged by the
 * profile's own campaigns, in seconds.
 */
if (!defined('PG_PROFILE_FLOW_SWITCH_WINDOW')) {
    define('PG_PROFILE_FLOW_SWITCH_WINDOW', 60);
}

/**
 * How many days the done report stays a notice on the Automatic sends tab
 * before it gives way to a quiet line under the list.
 */
if (!defined('PG_PROFILE_FLOW_REPORT_DAYS')) {
    define('PG_PROFILE_FLOW_REPORT_DAYS', 30);
}

/**
 * The cron_runs lock one tick of the conversion holds (pg_cron_claim()).
 */
if (!defined('PG_PROFILE_FLOW_SWITCH_LOCK')) {
    define('PG_PROFILE_FLOW_SWITCH_LOCK', 'job_profile_flows');
}

/**
 * The config_text row the conversion's state is kept in; one too long for a
 * row goes on in rows of the same name with _2, _3 … behind it.
 */
if (!defined('PG_PROFILE_FLOW_SWITCH_ROW')) {
    define('PG_PROFILE_FLOW_SWITCH_ROW', 'campaign_profile_flows');
}

/**
 * The config_text row with the time of the last look at the followers, and
 * how often one is made, in seconds (pg_profile_flow_followers_look()).
 */
if (!defined('PG_PROFILE_FLOW_FOLLOWERS_ROW')) {
    define('PG_PROFILE_FLOW_FOLLOWERS_ROW', 'campaign_followers_look');
    define('PG_PROFILE_FLOW_FOLLOWERS_LOOK', 600);
}

/**
 * How much the converter knows, raised by the update that teaches it more
 * profile actions: 2 since the seven automatic e-mails of pg_event_mail_starts()
 * and the fields the e-mail box builds from the record. A conversion done
 * keeps the number it was done with (pg_profile_flow_switch_mark_learned()).
 */
if (!defined('PG_PROFILE_FLOW_KNOWS')) {
    define('PG_PROFILE_FLOW_KNOWS', 2);
}

/**
 * Whether an event starts the flow a profile became: one recorded more than
 * the window before the switch never does (the profile served its action),
 * one more than the window after it always does, one in between only when
 * the profile made no automatic campaign to the event's person from the
 * event's second less the window on. One request may run the profiles before
 * or after it records the event, so a boundary on either alone would lose or
 * double the mail of a request caught at the switch. Pure.
 *
 * @param int  $event_at    ws_events_in.created_at
 * @param int  $switched_at the second the head profile was turned off
 * @param bool $made        the profile made a campaign to the event's person
 * @return bool
 */
function pg_profile_flow_switch_starts($event_at, $switched_at, $made)
{
    $event_at = (int) $event_at;
    $switched_at = (int) $switched_at;

    if ($event_at < $switched_at - PG_PROFILE_FLOW_SWITCH_WINDOW) {
        return false;
    }

    if ($event_at > $switched_at + PG_PROFILE_FLOW_SWITCH_WINDOW) {
        return true;
    }

    return !$made;
}

/**
 * The e-mail address of the person an event is about, as the flow's e-mail
 * box reads it (ws_flow_mail_person_source()), lower case; '' for none.
 * Read without anybody's rights: it only compares the address with the
 * profile's campaigns.
 *
 * @param string $event
 * @param array  $payload
 * @return string
 */
function pg_profile_flow_event_email($event, $payload)
{
    if (!function_exists('ws_flow_mail_person_source')) {
        return '';
    }

    $person = pg_profile_flow_event_account($event, $payload);

    if (!empty($person['email'])) {
        return strtolower(trim((string) $person['email']));
    }

    list($kind, $id) = ws_flow_mail_person_source('', 0, array('event' => (string) $event, 'event_payload' => (array) $payload));

    switch ($kind) {
        case 'order':
            $email = db_value("SELECT billing_email_address FROM orders WHERE id = '" . (int) $id . "'");
            break;

        case 'form':
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail.php');
            $email = get_submitter_email_address((int) $id);
            break;

        case 'booking':
            $email = db_value("SELECT email FROM bookings WHERE id = '" . (int) $id . "'");
            break;

        case 'contact':
            $email = db_value("SELECT email_address FROM contacts WHERE id = '" . (int) $id . "'");
            break;

        default:
            $email = '';
    }

    return strtolower(trim((string) $email));
}

/**
 * The person of an event whose e-mail goes to an account or a cart's contact
 * and not to the address on its record (ws_flow_mail_person()).
 *
 * @param string $event
 * @param array  $payload
 * @return array email, contact_id, as far as each is known
 */
function pg_profile_flow_event_account($event, $payload)
{
    if ($event === 'order.abandoned') {
        return ws_flow_mail_cart_person($payload);
    }

    if ($event === 'access.ending') {
        return ws_flow_mail_access_person($payload, '', 0);
    }

    if (strpos((string) $event, 'credit.') === 0) {
        return ws_flow_mail_credit_person($payload, '');
    }

    return (strpos((string) $event, 'subscription.') === 0) ? ws_flow_mail_subscription_person($payload, '') : array();
}

/**
 * The contact of the person an event is about, 0 for none: the one a
 * profile's campaign names as its recipient (create_auto_email_campaigns()
 * writes to that contact's address when it has one, whatever the order's
 * billing address says).
 *
 * @param string $event
 * @param array  $payload
 * @return int
 */
function pg_profile_flow_event_contact($event, $payload)
{
    if (!function_exists('ws_flow_mail_person_source')) {
        return 0;
    }

    $person = pg_profile_flow_event_account($event, $payload);

    if ((int) ($person['contact_id'] ?? 0) > 0) {
        return (int) $person['contact_id'];
    }

    list($kind, $id) = ws_flow_mail_person_source('', 0, array('event' => (string) $event, 'event_payload' => (array) $payload));

    switch ($kind) {
        case 'order':
            return (int) db_value("SELECT contact_id FROM orders WHERE id = '" . (int) $id . "'");

        case 'form':
            return (int) db_value("SELECT contact_id FROM forms WHERE id = '" . (int) $id . "'");

        case 'contact':
            return (int) $id;
    }

    return 0;
}

/**
 * The condition on email_recipients (as r) that finds a campaign to the
 * event's person: by the address or by the contact, '' for nobody. Pure.
 *
 * @param string $email
 * @param int    $contact_id
 * @return string
 */
function pg_profile_flow_event_person_sql($email, $contact_id)
{
    $or = array();

    if ((string) $email !== '') {
        $or[] = pg_email_address_sql('r.email_address', $email);
    }

    if ((int) $contact_id > 0) {
        $or[] = "r.contact_id = '" . (int) $contact_id . "'";
    }

    return empty($or) ? '' : '(' . implode(' OR ', $or) . ')';
}

/**
 * Whether an event starts the flow a profile became, from the event's row:
 * its second, and inside the window whether the profile mailed its person.
 *
 * @param array  $rule     the start rule: profile_id, switched_at
 * @param int    $event_id ws_events_in id
 * @param string $event
 * @param array  $payload
 * @return bool
 */
function pg_profile_flow_event_starts($rule, $event_id, $event, $payload)
{
    $switched_at = (int) ($rule['switched_at'] ?? 0);
    $profile_id = (int) ($rule['profile_id'] ?? 0);

    if (($switched_at <= 0) || ($profile_id <= 0)) {
        return true;
    }

    // An event with no row of its own is as new as now.
    $event_at = (int) db_value("SELECT created_at FROM ws_events_in WHERE id = '" . (int) $event_id . "'");
    $event_at = ($event_at > 0) ? $event_at : time();

    if (($event_at < $switched_at - PG_PROFILE_FLOW_SWITCH_WINDOW) || ($event_at > $switched_at + PG_PROFILE_FLOW_SWITCH_WINDOW)) {
        return pg_profile_flow_switch_starts($event_at, $switched_at, false);
    }

    // A profile writes to the contact's address when the call names a
    // contact, so the campaign is found by either.
    $person = pg_profile_flow_event_person_sql(pg_profile_flow_event_email($event, $payload), pg_profile_flow_event_contact($event, $payload));
    $made = ($person !== '') && ((int) db_value("SELECT COUNT(*) FROM email_campaigns c
        JOIN email_recipients r ON r.email_campaign_id = c.id
        WHERE c.email_campaign_profile_id = '" . $profile_id . "' AND c.type = 'automatic'
        AND c.created_timestamp >= '" . ($event_at - PG_PROFILE_FLOW_SWITCH_WINDOW) . "'
        AND " . $person) > 0);

    return pg_profile_flow_switch_starts($event_at, $switched_at, $made);
}

/**
 * The profile id a flow's graph was switched from, 0 for a flow no profile
 * became: its event start box's profile_id. Pure.
 *
 * @param array $graph
 * @return int
 */
function pg_profile_flow_graph_profile($graph)
{
    foreach ((array) ($graph['nodes'] ?? array()) as $node) {
        if ((($node['kind'] ?? '') === 'event') && ((int) ($node['config']['profile_id'] ?? 0) > 0)) {
            return (int) $node['config']['profile_id'];
        }
    }

    return 0;
}

/**
 * The flows profiles became, head profile id => flow id, read from the
 * drafts of every flow, deleted ones included: a chain listed here is never
 * switched again, even after its flow was deleted.
 *
 * @return int[]
 */
function pg_profile_flow_switched()
{
    $rows = db_items("SELECT id, draft, version_id FROM ws_flows WHERE draft LIKE '%\"profile_id\"%'");

    return pg_profile_flow_switched_rows(is_array($rows) ? $rows : array());
}

/**
 * The flows profiles became, from ws_flows rows (id, draft, version_id):
 * per profile the first flow made and published, the one the switch wrote;
 * a start box copied into another flow later carries the same profile_id. A
 * draft never published is no switch: a tick cut between the save and the
 * publish left it, and counted as switched its head was turned off with no
 * live flow behind it. Pure.
 *
 * @param array $rows
 * @return int[] head profile id => flow id
 */
function pg_profile_flow_switched_rows($rows)
{
    $switched = array();

    usort($rows, function ($a, $b) {
        return (int) $a['id'] - (int) $b['id'];
    });

    foreach ($rows as $row) {
        if (array_key_exists('version_id', $row) && ((int) $row['version_id'] <= 0)) {
            continue;
        }

        $profile_id = pg_profile_flow_graph_profile((array) json_decode((string) $row['draft'], true));

        if (($profile_id > 0) && !isset($switched[$profile_id])) {
            $switched[$profile_id] = (int) $row['id'];
        }
    }

    return $switched;
}

/**
 * The drafts a cut tick left: per profile the never-published flows made
 * before its first published one. The switch publishes at once, and a start
 * box can only be pasted from a flow already made, so such a draft is the
 * switch's own, cut between its save and its publish. Left there, it would
 * be published by hand beside the flow a later tick makes, and both would
 * mail every event. Pure.
 *
 * @param array $rows ws_flows rows (id, draft, version_id)
 * @return int[] flow ids
 */
function pg_profile_flow_switch_orphans($rows)
{
    $orphans = array();
    $published = array();

    usort($rows, function ($a, $b) {
        return (int) $a['id'] - (int) $b['id'];
    });

    foreach ($rows as $row) {
        $profile_id = pg_profile_flow_graph_profile((array) json_decode((string) $row['draft'], true));

        if (($profile_id <= 0) || isset($published[$profile_id])) {
            continue;
        }

        if ((int) ($row['version_id'] ?? 0) > 0) {
            $published[$profile_id] = true;
        } else {
            $orphans[] = (int) $row['id'];
        }
    }

    return $orphans;
}

/**
 * A converted graph with its start box keeping the profile and the switch
 * second. Pure.
 *
 * @param array $graph       pg_profile_flow_graph()
 * @param int   $profile_id  the head profile
 * @param int   $switched_at
 * @return array
 */
function pg_profile_flow_graph_switched($graph, $profile_id, $switched_at)
{
    foreach ($graph['nodes'] as $key => $node) {
        if ($node['kind'] === 'event') {
            $graph['nodes'][$key]['config']['profile_id'] = (int) $profile_id;
            $graph['nodes'][$key]['config']['switched_at'] = (int) $switched_at;
        }
    }

    return $graph;
}

/**
 * Switches one chain: the flow saved and published as its owner, the head
 * turned off at second S by an update that only an enabled head passes, the
 * flow paused when the head was already off (a disabled profile becomes a
 * paused flow) or was turned off meanwhile. Nothing is written when the
 * owner may not build or publish it: the chain then stays, with the reason.
 *
 * The switch is a conversion, not a person's move, as the flows made of
 * old scheduled actions are: it runs with Workspace events held back
 * (ws_events_hush()), so no workspace.flow.changed tells made, published or
 * paused, nor a made for a refused draft deleted again.
 *
 * @param int   $head the head profile id
 * @param array $flow a flow of pg_profile_flow_convert()
 * @return array ok, flow_id, paused, reason ('' when switched)
 */
function pg_profile_flow_switch_chain($head, $flow)
{
    $held = ws_events_hush();
    ws_events_hush(true);

    try {
        return pg_profile_flow_switch_chain_write($head, $flow);
    } finally {
        ws_events_hush($held);
    }
}

/**
 * The writes of pg_profile_flow_switch_chain(), run under its hush.
 *
 * @param int   $head the head profile id
 * @param array $flow a flow of pg_profile_flow_convert()
 * @return array ok, flow_id, paused, reason ('' when switched)
 */
function pg_profile_flow_switch_chain_write($head, $flow)
{
    $owner = ws_change_viewer_for_id((int) $flow['owner']['id']);

    if (!is_array($owner)) {
        return array('ok' => false, 'flow_id' => 0, 'paused' => false, 'reason' => lang('The flow has no owner who could publish it.'));
    }

    $switched_at = time();
    $graph = pg_profile_flow_graph_switched($flow['graph'], (int) $head, $switched_at);
    $saved = ws_flow_save($owner, array('name' => (string) $flow['name'], 'graph' => $graph));

    if (empty($saved['ok'])) {
        return array('ok' => false, 'flow_id' => 0, 'paused' => false, 'reason' => (string) $saved['error']);
    }

    $flow_id = (int) $saved['flow_id'];
    $row = db_item("SELECT * FROM ws_flows WHERE id = '" . $flow_id . "'");
    $published = is_array($row) ? ws_flow_publish($owner, $row) : array('ok' => false, 'error' => lang('The flow could not be published.'));

    if (empty($published['ok'])) {
        // A draft carrying the profile would count as switched while the
        // profile still sends; the never-published draft goes, and the
        // chain stays a profile with the reason.
        db("DELETE FROM ws_flows WHERE id = '" . $flow_id . "' AND version_id = 0");

        return array('ok' => false, 'flow_id' => 0, 'paused' => false, 'reason' => (string) $published['error']);
    }

    db("UPDATE email_campaign_profiles SET enabled = 0 WHERE id = '" . (int) $head . "' AND enabled = 1");
    $turned_off = ((int) mysqli_affected_rows(db::$con) === 1);
    pg_email_campaign_profile_texts_read($head);

    if (!$turned_off) {
        $row = db_item("SELECT * FROM ws_flows WHERE id = '" . $flow_id . "'");

        if (is_array($row)) {
            ws_flow_pause($owner, $row);
        }
    } else {
        pg_profile_flow_switch_day_begun($head, $graph);
    }

    return array('ok' => true, 'flow_id' => $flow_id, 'paused' => !$turned_off, 'reason' => '');
}

/**
 * Tells the flow of the day under way when its profile wrote at a time of
 * day before the end of bought access: the flow starts as that day begins,
 * which was before it was there, and the profile is off before its time has
 * come, so the customers of that one day would hear from neither.
 *
 * @param int   $head  the head profile id
 * @param array $graph the flow's graph
 * @return void
 */
function pg_profile_flow_switch_day_begun($head, $graph)
{
    $days = 0;

    foreach ($graph['nodes'] as $node) {
        if (($node['kind'] === 'event') && ($node['config']['event'] === 'access.ending')) {
            $days = (int) $node['config']['days_before'];
        }
    }

    $time = ($days > 0) ? (string) db_value("SELECT schedule_time FROM email_campaign_profiles WHERE id = '" . (int) $head . "'") : '';

    if (($time !== '') && ($time !== '00:00:00')) {
        pg_profile_flow_access_day_begun($days, $time, time());
    }
}

/**
 * Tells the flows of the day under way, for a flow that has just taken the
 * place of a profile with a time of day (pg_profile_flow_switch_day_begun()): the
 * passes since midnight found no flow waiting, and the profile's time is
 * still to come. After that time the profile has written, and nothing is
 * told; a flow told before starts no second run (_key).
 *
 * @param int    $days
 * @param string $time the profile's schedule_time
 * @param int    $now
 * @return int how many accesses were told of
 */
function pg_profile_flow_access_day_begun($days, $time, $now)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/access_ending_mails.php');

    $last = pg_access_ending_window_start(pg_config_text('access_ending_mails_at'), (int) $now);
    $midnight = strtotime(date('Y-m-d', (int) $now) . ' 00:00:00');
    $told = 0;

    if (($last < $midnight) || ($last >= strtotime(date('Y-m-d', (int) $now) . ' ' . $time))) {
        return 0;
    }

    foreach (pg_access_ending_rows(pg_access_ending_flow_schedule($days), $midnight - 1, $last) as $row) {
        if (pg_access_ending_flow_tell($row, $days, $midnight - 1, $last)) {
            $told++;
        }
    }

    return $told;
}

/**
 * The followers to turn off now, among the profiles of switched chains: an
 * enabled follower none of whose profiles above it still has a ready or
 * paused campaign. Pure.
 *
 * @param array $profiles id => row (action, action_item_id, enabled)
 * @param int[] $heads    the switched head profile ids
 * @param int[] $waiting  profile id => its ready or paused campaigns
 * @return int[]
 */
function pg_profile_flow_followers_done($profiles, $heads, $waiting)
{
    $done = array();

    foreach ($profiles as $id => $profile) {
        if (((string) $profile['action'] !== 'email_campaign_sent') || ((int) $profile['enabled'] !== 1)) {
            continue;
        }

        $above = array();
        $leader = (int) $profile['action_item_id'];

        // Up the chain to its head; a ring or a gone leader ends the walk.
        while (isset($profiles[$leader]) && !isset($above[$leader])) {
            $above[$leader] = true;

            if ((string) $profiles[$leader]['action'] !== 'email_campaign_sent') {
                break;
            }

            $leader = (int) $profiles[$leader]['action_item_id'];
        }

        // A head still on still makes campaigns (a tick cut before its
        // turning off, or one under way): its followers wait for it.
        if (!in_array($leader, array_map('intval', $heads), true) || ((int) ($profiles[$leader]['enabled'] ?? 0) !== 0)) {
            continue;
        }

        $still = false;

        foreach (array_keys($above) as $up) {
            $still = $still || ((int) ($waiting[$up] ?? 0) > 0);
        }

        if (!$still) {
            $done[] = (int) $id;
        }
    }

    return $done;
}

/**
 * pg_profile_flow_followers_drain() every ten minutes at most, for the
 * general job. The time of the last look decides, never the clock's minute: a
 * host may start the job on minutes none of which divides by ten. Of two
 * ticks at the same moment one looks.
 *
 * @param int $now
 * @return bool whether it looked
 */
function pg_profile_flow_followers_look($now)
{
    $last = pg_config_text(PG_PROFILE_FLOW_FOLLOWERS_ROW);

    // A time ahead of the clock, which was set back since, holds nothing up.
    if (((int) $last <= (int) $now) && ((int) $last > (int) $now - PG_PROFILE_FLOW_FOLLOWERS_LOOK)) {
        return false;
    }

    if (!pg_config_text_claim(PG_PROFILE_FLOW_FOLLOWERS_ROW, $last, (string) (int) $now)) {
        return false;
    }

    pg_profile_flow_followers_drain();

    return true;
}

/**
 * Turns off the followers of switched chains whose campaigns above them have
 * all gone out (pg_profile_flow_followers_done()); a pass of the general job.
 *
 * @return int how many were turned off
 */
function pg_profile_flow_followers_drain()
{
    if (!function_exists('ws_flows_ready') || !ws_flows_ready()) {
        return 0;
    }

    $heads = array_keys(pg_profile_flow_switched());

    if (empty($heads)) {
        return 0;
    }

    $profiles = array();

    foreach ((array) db_items("SELECT id, action, action_item_id, enabled FROM email_campaign_profiles") as $row) {
        $profiles[(int) $row['id']] = $row;
    }

    $waiting = array();

    foreach ((array) db_items("SELECT email_campaign_profile_id AS id, COUNT(*) AS n FROM email_campaigns
        WHERE status IN ('ready', 'paused') AND email_campaign_profile_id > 0 GROUP BY email_campaign_profile_id") as $row) {
        $waiting[(int) $row['id']] = (int) $row['n'];
    }

    $turned = 0;

    foreach (pg_profile_flow_followers_done($profiles, $heads, $waiting) as $id) {
        db("UPDATE email_campaign_profiles SET enabled = 0 WHERE id = '" . (int) $id . "' AND enabled = 1");
        $turned += (int) mysqli_affected_rows(db::$con);
        pg_email_campaign_profile_texts_read($id);
    }

    return $turned;
}

/**
 * The file earlier betas of 2026.11.0 kept the conversion's state in: a PHP
 * file of data/ that exits first, named after the database. It is only read,
 * by the update step (pg_profile_flow_switch_mark()).
 *
 * An installation that finished in one request had no DB_DATABASE yet, as
 * data/config.php is written on the way, and left its mark under the
 * database's name alone.
 *
 * @return string
 */
function pg_profile_flow_switch_file()
{
    $folder = PG_FUNCTIONS_DIR . '/data/campaign_profile_flows_';

    if (!defined('DB_DATABASE')) {
        return $folder . md5((string) db_value("SELECT DATABASE()")) . '.php';
    }

    return pg_profile_flow_switch_newer($folder . md5(DB_DATABASE . '@' . (defined('DB_HOST') ? DB_HOST : '')) . '.php', $folder . md5(DB_DATABASE) . '.php');
}

/**
 * The file of an earlier beta: the site's own, unless an installation left
 * a newer one (a reinstallation finds the file of the site before it).
 *
 * @param string $own
 * @param string $installed
 * @return string
 */
function pg_profile_flow_switch_newer($own, $installed)
{
    clearstatcache();

    return (is_file($installed) && (!is_file($own) || (filemtime($installed) > filemtime($own)))) ? $installed : $own;
}

/**
 * The guard line an earlier beta's file starts with.
 *
 * @return string
 */
function pg_profile_flow_switch_guard()
{
    return "<?php exit; ?>\n";
}

/**
 * The state an earlier beta's file holds, from its text, null for a file that
 * is not one. Pure.
 *
 * @param string $text
 * @return array|null pg_profile_flow_switch_decode()
 */
function pg_profile_flow_switch_parse($text)
{
    $guard = pg_profile_flow_switch_guard();

    if (strpos((string) $text, $guard) !== 0) {
        return null;
    }

    return pg_profile_flow_switch_decode(substr((string) $text, strlen($guard)));
}

/**
 * The state from its JSON, null for anything else. Pure.
 *
 * @param string $json
 * @return array|null status (due, running, done), ceiling, due_at,
 *                    done_at, switched (head => flow id), failed (head =>
 *                    reason), report (plan, profiles, stats; once done),
 *                    new_site (true when the installer marked it), knows
 *                    (PG_PROFILE_FLOW_KNOWS of a done one, 1 when left out),
 *                    before (the flows an earlier conversion had made)
 */
function pg_profile_flow_switch_decode($json)
{
    $state = json_decode((string) $json, true);

    return (is_array($state) && in_array(($state['status'] ?? ''), array('due', 'running', 'done'), true)) ? $state : null;
}

/**
 * The config_text rows a state is kept in: the first says before a | how
 * many there are. A row takes 65535 bytes and the report of a site with many
 * profiles is longer; the JSON is plain ASCII, so it is cut anywhere. Pure.
 *
 * @param array $state
 * @param int   $size  bytes of the JSON a row takes
 * @return string[] name => value
 */
function pg_profile_flow_switch_rows($state, $size = 60000)
{
    $parts = str_split((string) json_encode($state, JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR), (int) $size);
    $rows = array();

    foreach ($parts as $index => $part) {
        $rows[PG_PROFILE_FLOW_SWITCH_ROW . (($index === 0) ? '' : '_' . ($index + 1))] = (($index === 0) ? count($parts) . '|' : '') . $part;
    }

    return $rows;
}

/**
 * The state from its config_text rows, null when there is none or a part is
 * missing. Rows past the number the first one says were left by a longer
 * state and are not read. Pure.
 *
 * @param string[] $rows name => value
 * @return array|null pg_profile_flow_switch_decode()
 */
function pg_profile_flow_switch_from_rows($rows)
{
    if (!preg_match('/^(\d{1,4})\|/', (string) ($rows[PG_PROFILE_FLOW_SWITCH_ROW] ?? ''), $count)) {
        return null;
    }

    $json = substr($rows[PG_PROFILE_FLOW_SWITCH_ROW], strlen($count[0]));

    for ($part = 2; $part <= (int) $count[1]; $part++) {
        if (!isset($rows[PG_PROFILE_FLOW_SWITCH_ROW . '_' . $part])) {
            return null;
        }

        $json .= $rows[PG_PROFILE_FLOW_SWITCH_ROW . '_' . $part];
    }

    return pg_profile_flow_switch_decode($json);
}

/**
 * The state of the conversion, null when none was marked due here. Read from
 * the table each time, as a tick reads it again once it holds the lock.
 *
 * @return array|null pg_profile_flow_switch_decode()
 */
function pg_profile_flow_switch_state()
{
    if (!pg_schema_has('config_text')) {
        return null;
    }

    $rows = db_items("SELECT name, value FROM config_text WHERE name = '" . PG_PROFILE_FLOW_SWITCH_ROW . "'
        OR name LIKE '" . e(escape_like(PG_PROFILE_FLOW_SWITCH_ROW . '_')) . "%'");

    return pg_profile_flow_switch_from_rows(array_column(is_array($rows) ? $rows : array(), 'value', 'name'));
}

/**
 * Writes the state, all its rows in one statement, so a cut request never
 * leaves half of it. A write that fails ends the update's version or the
 * job's part, as every failed db() does.
 *
 * @param array $state
 * @return bool
 */
function pg_profile_flow_switch_write($state)
{
    $values = array();

    foreach (pg_profile_flow_switch_rows($state) as $name => $value) {
        $values[] = "('" . e($name) . "', '" . e($value) . "')";
    }

    return (bool) db("INSERT INTO config_text (name, value) VALUES " . implode(', ', $values) . " ON DUPLICATE KEY UPDATE value = VALUES(value)");
}

/**
 * The state a conversion starts from. Pure.
 *
 * @param int $ceiling the highest profile id at the update
 * @param int $now
 * @return array
 */
function pg_profile_flow_switch_due($ceiling, $now)
{
    return array('status' => 'due', 'ceiling' => (int) $ceiling, 'due_at' => (int) $now, 'done_at' => 0,
        'switched' => array(), 'failed' => array(), 'report' => null);
}

/**
 * Whether profiles a state counts as switched came back with a dump: a head
 * whose flow is not in the database, or, once the conversion was done, one
 * that is on again and was not saved since (loading a dump of before the
 * update over the tables leaves the flows of this version beside it). Pure.
 *
 * @param array   $state
 * @param int[]   $switched head id => flow id (pg_profile_flow_switched())
 * @param array[] $profiles id => row (enabled, last_modified_timestamp)
 * @return bool
 */
function pg_profile_flow_switch_came_back($state, $switched, $profiles)
{
    foreach ((array) ($state['switched'] ?? array()) as $head => $flow_id) {
        if ((int) ($switched[$head] ?? 0) !== (int) $flow_id) {
            return true;
        }

        if (($state['status'] === 'done') && ((int) ($profiles[$head]['enabled'] ?? 0) === 1)
            && ((int) $profiles[$head]['last_modified_timestamp'] <= (int) $state['done_at'])) {
            return true;
        }
    }

    return false;
}

/**
 * Whether the database shows the conversion an earlier beta's file tells of:
 * the flows it made, none of their profiles come back. A conversion that made
 * no flow is shown by its bell line. The file outlives a restored dump, so on
 * its own it says nothing. Pure.
 *
 * @param array   $state    the file's
 * @param int[]   $switched head id => flow id (pg_profile_flow_switched())
 * @param array[] $profiles id => row
 * @param bool    $told     the bell line of a finished conversion is there
 * @return bool
 */
function pg_profile_flow_switch_shown($state, $switched, $profiles, $told)
{
    if (pg_profile_flow_switch_came_back($state, $switched, $profiles)) {
        return false;
    }

    // A tick cut before it wrote the file left a flow the file does not name.
    return !empty($state['switched']) || $told || (($state['status'] !== 'done') && !empty($switched));
}

/**
 * The update step's part: marks the conversion due, once. Nothing is marked
 * when it is marked already and its profiles did not come back, when the file
 * of an earlier beta fits the database (its state is taken over), when a flow
 * carries a profile and no state is left, or when the site has no profile. The
 * chains a flow was already made of are kept as switched, so a second
 * conversion never turns one again.
 *
 * @param int $now
 * @return array marked (bool), profiles (how many the job will look at)
 */
function pg_profile_flow_switch_mark($now)
{
    $none = array('marked' => false, 'profiles' => 0);
    $profiles = array();

    foreach ((array) db_items("SELECT id, enabled, last_modified_timestamp FROM email_campaign_profiles") as $row) {
        $profiles[(int) $row['id']] = $row;
    }

    $switched = pg_profile_flow_switched();
    $state = pg_profile_flow_switch_state();

    if (is_array($state)) {
        if (($state['status'] !== 'done') || !pg_profile_flow_switch_came_back($state, $switched, $profiles)) {
            return $none;
        }
    } else {
        $file = pg_profile_flow_switch_file();
        $earlier = is_file($file) ? pg_profile_flow_switch_parse((string) @file_get_contents($file)) : null;

        if (!is_array($earlier) && !empty($switched)) {
            return $none;
        }

        if (is_array($earlier) && pg_profile_flow_switch_shown($earlier, $switched, $profiles,
            (int) db_value("SELECT COUNT(*) FROM notifications WHERE action = 'profile_flows'") > 0)) {
            pg_profile_flow_switch_write($earlier);

            return $none;
        }
    }

    if (empty($profiles)) {
        return $none;
    }

    pg_profile_flow_switch_write(array('switched' => $switched) + pg_profile_flow_switch_due(max(array_keys($profiles)), $now));

    return array('marked' => true, 'profiles' => count($profiles));
}

/**
 * Whether a profile left could become a flow since the converter learned
 * more: one no flow was made of that starts a chain by an action it learned.
 * Pure.
 *
 * @param array[] $profiles id => row (action)
 * @param int[]   $switched head id => flow id
 * @return bool
 */
function pg_profile_flow_switch_learned($profiles, $switched)
{
    $learned = array(
        'order_abandoned', 'order_review_request', 'product_ordered', 'credit_expiring', 'access_ending',
        'subscription_price_changed', 'subscription_updated',
        // Their text may hold a field only the e-mail box builds.
        'subscription_renewed', 'credit_issued',
    );

    foreach ((array) $profiles as $id => $profile) {
        if (!isset($switched[$id]) && in_array((string) $profile['action'], $learned, true)) {
            return true;
        }
    }

    return false;
}

/**
 * The part of the update step that comes after the converter learned more:
 * marks a conversion due once more for the profiles an earlier one left.
 * Nothing is marked while one is due or under way (it knows as much), when
 * the last one done knew as much, or when no profile left is of an action it
 * learned. The chains a flow was made of are kept as switched, and how many
 * they are, so the bell tells of the new ones alone.
 *
 * @param int $now
 * @return array marked (bool), profiles (how many the job will look at)
 */
function pg_profile_flow_switch_mark_learned($now)
{
    $none = array('marked' => false, 'profiles' => 0);
    $state = pg_profile_flow_switch_state();

    if (is_array($state) && (($state['status'] !== 'done') || ((int) ($state['knows'] ?? 1) >= PG_PROFILE_FLOW_KNOWS))) {
        return $none;
    }

    $profiles = array();

    foreach ((array) db_items("SELECT id, action FROM email_campaign_profiles") as $row) {
        $profiles[(int) $row['id']] = $row;
    }

    $switched = pg_profile_flow_switched();

    if (!pg_profile_flow_switch_learned($profiles, $switched)) {
        return $none;
    }

    pg_profile_flow_switch_write(array('switched' => $switched, 'before' => count($switched)) + pg_profile_flow_switch_due(max(array_keys($profiles)), $now));

    return array('marked' => true, 'profiles' => count($profiles) - count(pg_profile_flow_converted()));
}

/**
 * The state a new installation's conversion starts from: due for every
 * profile there is, the chains a flow was already made of kept as switched.
 * Nobody worked with these profiles, so no report and no bell line speaks
 * of them (new_site). Pure.
 *
 * @param int   $ceiling  the highest profile id once the installer is done
 * @param int   $now
 * @param int[] $switched head id => flow id (pg_profile_flow_switched())
 * @return array
 */
function pg_profile_flow_switch_new_site($ceiling, $now, $switched)
{
    return array('switched' => (array) $switched) + pg_profile_flow_switch_due($ceiling, $now) + array('new_site' => true);
}

/**
 * The installer's part, once it wrote or enabled the "Order Shipped" e-mail:
 * marks the conversion due for it and the starter's other profiles. It comes
 * after the update steps, whose mark stops below the new profile, so a mark
 * that is there is written over: the flows are the record of what was
 * switched, and a conversion already done goes on with what is new, never
 * over again.
 *
 * @param int $now
 * @return bool false when there is no profile
 */
function pg_profile_flow_switch_mark_new_site($now)
{
    $ceiling = (int) db_value("SELECT MAX(id) FROM email_campaign_profiles");

    return ($ceiling > 0) && pg_profile_flow_switch_write(pg_profile_flow_switch_new_site($ceiling, $now, pg_profile_flow_switched()));
}

/**
 * Whether a profile is the "Order Shipped" e-mail the installer writes, as it
 * wrote it: the values of pg_install_order_shipped_profile() in an offered
 * language. The body is left out, as its lines grew between betas, and so is
 * the sender, which follows the site's name and address. Pure but for lang().
 *
 * @param array $profile email_campaign_profiles row
 * @return bool
 */
function pg_profile_flow_installer_made($profile)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/install_first_day.php');

    if ((string) ($profile['action'] ?? '') !== 'order_shipped') {
        return false;
    }

    $left_out = array_flip(array('body', 'from_name', 'from_email_address', 'reply_email_address'));

    foreach (array_keys(pg_software_languages()) as $language) {
        $same = true;

        foreach (array_diff_key(pg_install_order_shipped_profile($language, '', ''), $left_out) as $column => $value) {
            $same = $same && isset($profile[$column]) && ((string) $profile[$column] === (string) $value);
        }

        if ($same) {
            return true;
        }
    }

    return false;
}

/**
 * Whether a site is one installed from a beta whose installer wrote its
 * shipping e-mail above the mark, with every profile still as the
 * installation left it. The installer's e-mail is the last profile an
 * installation writes, so a higher id is a person's, and so is a profile made
 * later than the hour a design template may take. A profile whose two times
 * differ was changed since; the starter's rows get theirs from two statements
 * and may be a second apart. One profile a person made or changed is enough
 * for a no, as the mark covers them all. Pure but for lang().
 *
 * @param int     $installed_at when the site was installed, 0 for a site
 *                              that is not a new installation
 * @param array[] $profiles     email_campaign_profiles rows
 * @param int     $ceiling      the mark's ceiling, 0 without a mark
 * @param int[]   $switched     head id => flow id
 * @return bool
 */
function pg_profile_flow_switch_beta_site($installed_at, $profiles, $ceiling, $switched)
{
    if ((int) $installed_at <= 0) {
        return false;
    }

    $last = null;

    foreach ((array) $profiles as $profile) {
        $created = (int) $profile['created_timestamp'];

        if (($created > (int) $installed_at + 3600) || ((int) $profile['last_modified_timestamp'] > $created + 1)) {
            return false;
        }

        if (($last === null) || ((int) $profile['id'] > (int) $last['id'])) {
            $last = $profile;
        }
    }

    return ($last !== null) && ((int) $last['id'] > (int) $ceiling) && !isset($switched[(int) $last['id']])
        && pg_profile_flow_installer_made($last);
}

/**
 * The update step's part for a site installed from a beta
 * (pg_profile_flow_switch_beta_site()): the installer's mark, written late.
 * Its people have seen the profile, so the report and the bell tell them
 * where it went. A second run finds the profile under the mark. A site whose
 * shop is switched off ships nothing and is left alone.
 *
 * @param int $now
 * @return array marked (bool), error ('' or why it could not be marked)
 */
function pg_profile_flow_switch_mark_beta_site($now)
{
    $none = array('marked' => false, 'error' => '');

    if ((int) db_value("SELECT ecommerce FROM config LIMIT 1") !== 1) {
        return $none;
    }

    $state = pg_profile_flow_switch_state();
    $switched = pg_profile_flow_switched();
    $profiles = db_items("SELECT * FROM email_campaign_profiles");
    $profiles = is_array($profiles) ? $profiles : array();
    $installed_at = (int) db_value("SELECT value FROM config_text WHERE name = '" . e(pg_session_new_installation_name()) . "'");

    if (!pg_profile_flow_switch_beta_site($installed_at, $profiles, (int) ($state['ceiling'] ?? 0), $switched)) {
        return $none;
    }

    $due = array('switched' => $switched) + pg_profile_flow_switch_due(max(array_map('intval', array_column($profiles, 'id'))), $now);

    return pg_profile_flow_switch_write($due) ? array('marked' => true) + $none : array('error' => 'data/ cannot be written') + $none;
}

/**
 * What a tick writes when the installer marked again while it ran: its own
 * work under the newer mark, still due, so the next tick takes the profiles
 * the newer mark covers. Pure.
 *
 * @param array      $state the tick's state
 * @param array|null $kept  the state the database holds now
 * @return array
 */
function pg_profile_flow_switch_marked_again($state, $kept)
{
    $mark = function ($of) {
        return array((int) ($of['ceiling'] ?? 0), (int) ($of['due_at'] ?? 0), !empty($of['new_site']));
    };

    if (!is_array($kept) || ($mark($kept) === $mark($state))) {
        return $state;
    }

    return array('status' => 'due', 'ceiling' => $kept['ceiling'], 'due_at' => $kept['due_at'], 'done_at' => 0,
        'report' => null, 'new_site' => !empty($kept['new_site'])) + $state;
}

/**
 * Writes a tick's state, under a mark made meanwhile if there is one.
 *
 * @param array $state changed to what was written
 * @return bool
 */
function pg_profile_flow_switch_keep(&$state)
{
    $state = pg_profile_flow_switch_marked_again($state, pg_profile_flow_switch_state());

    return pg_profile_flow_switch_write($state);
}

/**
 * The plan the report is drawn from once the conversion is done: the
 * chains switched as done, a chain whose flow could not be published left
 * with its reason, its partners naming it. Pure.
 *
 * @param array $plan     pg_profile_flow_convert() with the switched chains done
 * @param array $failed   head => reason
 * @param array $profiles id => row
 * @return array
 */
function pg_profile_flow_switch_final($plan, $failed, $profiles)
{
    foreach ($plan['flows'] as $head => $flow) {
        if (!isset($failed[$head])) {
            continue;
        }

        foreach ($flow['members'] as $id) {
            // The flow code's refusal comes as a sentence in the job's
            // language; the partners' reason is kept as a spec.
            $plan['left'][$id] = ((int) $id === (int) $head) ? (string) $failed[$head]
                : array('string' => 'A profile of its chain stays: {var:1}.', 'vars' => (string) ($profiles[$head]['name'] ?? ''));
        }

        unset($plan['flows'][$head]);
    }

    return $plan;
}

/**
 * The heads of switched chains still on: a tick cut between its flow's
 * publish and the head's turning off left them so, and as their flow carries
 * the profile no later tick switches the chain again. Pure.
 *
 * @param int[] $done     head id => flow id (pg_profile_flow_convert() done)
 * @param array $profiles id => row (enabled)
 * @return int[]
 */
function pg_profile_flow_heads_left_on($done, $profiles)
{
    $on = array();

    foreach (array_keys((array) $done) as $head) {
        if (isset($profiles[$head]) && ((int) ($profiles[$head]['enabled'] ?? 0) === 1)) {
            $on[] = (int) $head;
        }
    }

    return $on;
}

/**
 * The chains the state counts as switched, with those a tick switched whole
 * (flow live, head off) but was cut before it wrote the state: without them
 * "Flows made so far" and the bell's count were short of the report. A head
 * still on is not added; the tick turns it off first. Pure.
 *
 * @param int[] $switched head id => flow id the state holds
 * @param int[] $done     head id => flow id (pg_profile_flow_convert() done)
 * @param array $profiles id => row (enabled)
 * @return int[]
 */
function pg_profile_flow_switch_recorded($switched, $done, $profiles)
{
    foreach ((array) $done as $head => $flow_id) {
        if (!isset($switched[$head]) && isset($profiles[$head]) && ((int) ($profiles[$head]['enabled'] ?? 0) === 0)) {
            $switched[$head] = (int) $flow_id;
        }
    }

    return $switched;
}

/**
 * Whether a tick goes on to its next chain: always to its first, whatever
 * the plan before it cost (the budget counts from before the dry run, which
 * on a large site may take all of it), else while the budget lasts. Pure.
 *
 * @param float $started microtime() the tick began at
 * @param float $now
 * @param float $budget  seconds
 * @param int   $tried   chains this tick already tried
 * @return bool
 */
function pg_profile_flow_switch_goes_on($started, $now, $budget, $tried)
{
    return ((int) $tried === 0) || (((float) $now - (float) $started) < (float) $budget);
}

/**
 * A pass of the general job: switches the chains still to switch within the
 * budget, one Site Log line each; with none left, writes the result and
 * rings the administrators' bell once (not on a new site).
 *
 * @param float $budget seconds
 * @return int chains switched in this pass
 */
function pg_profile_flow_switch_tick($budget)
{
    $state = pg_profile_flow_switch_state();

    if (!is_array($state) || ($state['status'] === 'done')) {
        return 0;
    }

    if (!is_file(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php')) {
        return 0;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/campaign_profile_flow.php');

    if (!function_exists('ws_flows_ready') || !ws_flows_ready()) {
        return 0;
    }

    // One tick at a time: the general job is not locked against itself, and
    // two ticks side by side both found no flow for a chain and both switched
    // it, a second flow live until its head update found the head off, and a
    // second bell line. The state is read again under the lock, as the other
    // tick may have written it meanwhile.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/cron.php');

    if (!pg_cron_claim(PG_PROFILE_FLOW_SWITCH_LOCK, 600)) {
        return 0;
    }

    register_shutdown_function('pg_cron_release', PG_PROFILE_FLOW_SWITCH_LOCK);
    $state = pg_profile_flow_switch_state();

    if (!is_array($state) || ($state['status'] === 'done')) {
        pg_cron_release(PG_PROFILE_FLOW_SWITCH_LOCK);

        return 0;
    }

    $started = microtime(true);
    $now = time();
    $state['status'] = 'running';

    // A draft a tick cut before its publish goes, so its chain is switched
    // again from the start.
    foreach (pg_profile_flow_switch_orphans((array) db_items("SELECT id, draft, version_id FROM ws_flows WHERE draft LIKE '%\"profile_id\"%'")) as $orphan) {
        db("DELETE FROM ws_flows WHERE id = '" . (int) $orphan . "' AND version_id = 0");

        if ((int) mysqli_affected_rows(db::$con) === 1) {
            db("DELETE FROM ws_flow_versions WHERE flow_id = '" . (int) $orphan . "'");
        }
    }

    $run = pg_profile_flow_dry_run($now, pg_profile_flow_switched(), (int) $state['ceiling']);
    $turned = 0;
    $tried = 0;

    // A head left on by a tick cut after its flow went live: off now, or
    // the profile and its flow would both mail every event.
    foreach (pg_profile_flow_heads_left_on($run['plan']['done'], $run['profiles']) as $head) {
        db("UPDATE email_campaign_profiles SET enabled = 0 WHERE id = '" . (int) $head . "' AND enabled = 1");

        if ((int) mysqli_affected_rows(db::$con) === 1) {
            pg_email_campaign_profile_texts_read($head);
            $state['switched'][$head] = (int) $run['plan']['done'][$head];
            log_activity(lang(array('string' => 'e-mail campaign profile ({var:1}) was turned into flow #{var:2}', 'vars' => array((string) $run['profiles'][$head]['name'], (int) $run['plan']['done'][$head]))), 'UNKNOWN');
            pg_profile_flow_switch_keep($state);
        }
    }

    // A chain a cut tick switched whole before it wrote the state.
    $state['switched'] = pg_profile_flow_switch_recorded((array) $state['switched'], $run['plan']['done'], $run['profiles']);
    $pending = false;

    foreach ($run['plan']['flows'] as $head => $flow) {
        if (isset($state['failed'][$head])) {
            continue;
        }

        if (!pg_profile_flow_switch_goes_on($started, microtime(true), (float) $budget, $tried)) {
            $pending = true;
            break;
        }

        $tried++;
        $result = pg_profile_flow_switch_chain((int) $head, $flow);

        if ($result['ok']) {
            $state['switched'][$head] = (int) $result['flow_id'];
            $turned++;
            log_activity(lang(array('string' => 'e-mail campaign profile ({var:1}) was turned into flow #{var:2}', 'vars' => array($flow['name'], (int) $result['flow_id']))), 'UNKNOWN');
        } else {
            $state['failed'][$head] = (string) $result['reason'];
            log_activity(lang(array('string' => 'e-mail campaign profile ({var:1}) could not be turned into a flow: {var:2}', 'vars' => array($flow['name'], (string) $result['reason']))), 'UNKNOWN');
        }

        // Written after every chain: a pass cut short keeps what it did.
        pg_profile_flow_switch_keep($state);
    }

    if ($pending) {
        pg_profile_flow_switch_keep($state);
        pg_cron_release(PG_PROFILE_FLOW_SWITCH_LOCK);

        return $turned;
    }

    $final = pg_profile_flow_dry_run($now, pg_profile_flow_switched(), (int) $state['ceiling']);
    $profiles = array();

    foreach ($final['profiles'] as $id => $row) {
        $profiles[$id] = array('name' => (string) $row['name'], 'action' => (string) $row['action'], 'enabled' => (int) $row['enabled'], 'purpose' => (string) $row['purpose']);
    }

    $state['status'] = 'done';
    $state['knows'] = PG_PROFILE_FLOW_KNOWS;
    $state['done_at'] = time();
    $state['report'] = array('plan' => pg_profile_flow_switch_final($final['plan'], $state['failed'], $profiles), 'profiles' => $profiles, 'stats' => $final['stats']);

    if (pg_profile_flow_switch_keep($state) && ($state['status'] === 'done')) {
        $made = pg_profile_flow_switch_bell($state);

        if ($made !== null) {
            create_notification(array('action' => 'profile_flows', 'type' => 'info', 'title' => (string) $made, 'user' => 'UNKNOWN'));
        }
    }

    pg_cron_release(PG_PROFILE_FLOW_SWITCH_LOCK);

    return $turned;
}

/**
 * How many flows the bell line of a done conversion tells of, null for no
 * line: a new site has no profiles its people knew, and a conversion after an
 * earlier one that made nothing more has no news. Pure.
 *
 * @param array $state
 * @return int|null
 */
function pg_profile_flow_switch_bell($state)
{
    $before = (int) ($state['before'] ?? 0);
    $made = count((array) $state['switched']) - $before;

    return (!empty($state['new_site']) || (($before > 0) && ($made <= 0))) ? null : max(0, $made);
}

/**
 * The notice of the E-mail Campaign Profiles screen: while the conversion is
 * due or running, that it is under way; once done, "Profiles turned into
 * flows on <date>" opening to the report (the flows made, each linked; the
 * profiles left with their reasons), drawn in the reader's language. '' when
 * no conversion was marked here, or the installer marked it: a new site has
 * no profiles its people knew.
 *
 * @param array|null $state   pg_profile_flow_switch_state()
 * @param string     $date    the day it was done, as the reader reads it
 * @param string[]   $actions action => its name on the screen; a key
 *                            missing is shown as it is
 * @param bool       $quiet   a done report as a quiet line under a list,
 *                            opening to the same details
 *                            (pg_profile_flow_switch_quiet())
 * @param array|null $reader  what the reader may see of it
 *                            (pg_profile_flow_report_reader()); null for
 *                            the person signed in
 * @return string HTML; '' too when nothing of a done report is the
 *                reader's
 */
function pg_profile_flow_switch_notice($state, $date, $actions = array(), $quiet = false, $reader = null)
{
    if (!is_array($state) || !empty($state['new_site'])) {
        return '';
    }

    if (!is_array($reader)) {
        $reader = pg_profile_flow_report_reader($state);
    }

    // The profiles the reader may see, by id; null: every one.
    $seen = is_array($reader['profiles'] ?? null) ? array_flip(array_map('intval', $reader['profiles'])) : null;
    $may_see = function ($id) use ($seen) {
        return ($seen === null) || isset($seen[(int) $id]);
    };
    $may_open = array_flip(array_map('intval', (array) ($reader['flows'] ?? array())));

    $open = function ($tone, $icon) {
        return '<div id="profile-flows" class="alert theme-' . $tone . ' d-flex align-items-start gap-3" role="status">'
            . '<i class="bi ' . $icon . '" aria-hidden="true"></i><div class="flex-grow-1 min-w-0">';
    };

    if ($state['status'] !== 'done') {
        return $open('info', 'bi-arrow-repeat')
            . '<strong>' . h(lang('Profiles are being turned into flows')) . '</strong>'
            . '<p class="mb-0">' . h(lang(array('string' => 'The general job turns these profiles into flows over its next runs; the report shows here when it is done. Flows made so far: {var:1}.', 'vars' => count(array_filter((array) $state['switched'], $may_see, ARRAY_FILTER_USE_KEY))))) . '</p>'
            . '</div></div>';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/campaign_profile_flow.php');

    $report = is_array($state['report'] ?? null) ? $state['report'] : array();
    $plan = (array) ($report['plan'] ?? array()) + array('flows' => array(), 'left' => array(), 'orphans' => array(), 'done' => array());
    $plan['done'] = array_filter((array) $plan['done'], $may_see, ARRAY_FILTER_USE_KEY);
    $plan['left'] = array_filter((array) $plan['left'], $may_see, ARRAY_FILTER_USE_KEY);
    $profiles = (array) ($report['profiles'] ?? array());
    $made = '';

    // A reader who sees only their own profiles and has none in it.
    if (($seen !== null) && empty($plan['done']) && empty($plan['left'])) {
        return '';
    }

    foreach ($profiles as $id => $profile) {
        $profiles[$id]['action'] = (string) ($actions[(string) ($profile['action'] ?? '')] ?? ($profile['action'] ?? ''));
    }

    // A flow made leads to the Flows screen only when that screen opens it
    // to the reader; otherwise its name is plain text.
    foreach ($plan['done'] as $head => $flow_id) {
        $name = h((string) ($profiles[$head]['name'] ?? ''));
        $made .= '<li>' . (isset($may_open[(int) $flow_id]) ? '<a href="workspace_flows.php?flow=' . (int) $flow_id . '">' . $name . '</a>' : $name) . '</li>';
    }

    // The profiles left, each as the dry-run report words it, its name
    // leading to the profile and its counts under it.
    $left = '';

    foreach ($plan['left'] as $id => $reason) {
        $lines = array_values(array_filter(pg_profile_flow_report_lines(array('flows' => array(), 'left' => array($id => $reason), 'done' => array()), $profiles, (array) ($report['stats'] ?? array())), function ($line) {
            return trim($line) !== '';
        }));
        $name = h('“' . (string) ($profiles[$id]['name'] ?? '') . '”');
        $text = h((string) ($lines[1] ?? ''));
        $at = strpos($text, $name);

        if ($at !== false) {
            $text = substr($text, 0, $at) . '<a href="edit_email_campaign_profile.php?id=' . (int) $id . '">' . $name . '</a>' . substr($text, $at + strlen($name));
        }

        $left .= '<li>' . $text . (isset($lines[2]) ? '<div class="fg-secondary">' . h(trim($lines[2])) . '</div>' : '') . '</li>';
    }

    $title = lang(array('string' => 'Profiles turned into flows on {var:1}', 'vars' => $date));
    $counts = lang(array('string' => 'Flows made: {var:1}; profiles left: {var:2}', 'vars' => array(count((array) $plan['done']), count((array) $plan['left']))));
    $details = (($made !== '') ? '<h3 class="h6 mt-3">' . h(lang('Flows made')) . '</h3><ul class="mb-0">' . $made . '</ul>' : '')
        . (($left !== '') ? '<h3 class="h6 mt-3">' . h(lang('Profiles left')) . '</h3><ul class="mb-0">' . $left . '</ul>' : '');

    if ($quiet) {
        return '<details id="profile-flows" class="mt-3 small fg-secondary"><summary>' . h($title . ' · ' . $counts) . '</summary>' . $details . '</details>';
    }

    return $open('success', 'bi-diagram-3')
        . '<strong>' . h($title) . '</strong>'
        . '<details class="mt-2"><summary>' . h($counts) . '</summary>' . $details . '</details></div></div>';
}

/**
 * What a person may see of the conversion's report, as the screens it
 * names would show it to them. Roles 0-2 read every profile; a user role
 * (3) reads only the profiles they made (created_user_id), as My Campaign
 * Profiles lists them and its edit screen opens them. The report keeps no
 * owner, so the profiles are read again here; one deleted since then is
 * not shown to a user role. A flow made is opened only for somebody the
 * Flows screen admits (pg_flows_user_may()) who reaches that flow there
 * (ws_flow_for() at view): a converted flow belongs to its owner, not to
 * the profile's creator.
 *
 * @param array|null $state pg_profile_flow_switch_state()
 * @param array|null $user  validate_user(); null for the person signed in
 * @return array profiles: the ids they may see, null for every one;
 *               flows: the ids of the flows made they may open
 */
function pg_profile_flow_report_reader($state, $user = null)
{
    static $signed_in = null;

    $reader = array('profiles' => null, 'flows' => array());

    if (!is_array($state)) {
        return $reader;
    }

    if ($user === null) {
        if ($signed_in === null) {
            $signed_in = validate_user();
        }

        $user = $signed_in;
    }

    $report = is_array($state['report'] ?? null) ? $state['report'] : array();
    $plan = (array) ($report['plan'] ?? array()) + array('left' => array(), 'done' => array());

    if ((int) ($user['role'] ?? 3) >= 3) {
        $ids = array_values(array_unique(array_map('intval', array_merge(array_keys((array) ($state['switched'] ?? array())), array_keys((array) $plan['done']), array_keys((array) $plan['left'])))));
        $reader['profiles'] = array();

        if (!empty($ids)) {
            foreach ((array) db_items("SELECT id FROM email_campaign_profiles WHERE created_user_id = '" . (int) ($user['id'] ?? 0) . "' AND id IN ('" . implode("', '", $ids) . "')") as $row) {
                $reader['profiles'][] = (int) $row['id'];
            }
        }
    }

    $done = (array) $plan['done'];

    if (is_array($reader['profiles'])) {
        $done = array_intersect_key($done, array_flip($reader['profiles']));
    }

    if (empty($done) || !function_exists('pg_flows_user_may') || !pg_flows_user_may($user)) {
        return $reader;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

    $viewer = ws_viewer($user);

    foreach ($done as $flow_id) {
        if (ws_flow_for($viewer, (int) $flow_id, 'view') !== null) {
            $reader['flows'][] = (int) $flow_id;
        }
    }

    return $reader;
}

/**
 * Whether a done report has had its time as a notice and is drawn as a
 * quiet line: 30 days after the conversion was done. Pure.
 *
 * @param array|null $state pg_profile_flow_switch_state()
 * @param int        $now
 * @return bool
 */
function pg_profile_flow_switch_quiet($state, $now)
{
    return is_array($state) && (($state['status'] ?? '') === 'done')
        && ((int) $now - (int) ($state['done_at'] ?? 0) > PG_PROFILE_FLOW_REPORT_DAYS * 86400);
}

/**
 * The name each profile action is shown under on the profile screens and in
 * the conversion's report.
 *
 * @return string[] action => name
 */
function pg_profile_flow_action_names()
{
    return array(
        'calendar_event_reserved'    => lang('Calendar Event Reserved'),
        'custom_form_submitted'      => lang('Custom Form Submitted'),
        'email_campaign_sent'        => lang('Auto Campaign Sent'),
        'order_abandoned'            => lang('Order Abandoned'),
        'order_completed'            => lang('Order Completed'),
        'order_review_request'       => lang('Order Review Request'),
        'order_shipped'              => lang('Order Shipped'),
        'order_delivered'            => lang('Order Delivered'),
        'subscription_renewed'       => lang('Subscription Renewed'),
        'subscription_failed'        => lang('Subscription Payment Failed'),
        'subscription_cancelled'     => lang('Subscription Cancelled'),
        'subscription_price_changed' => lang('Subscription Price Changed'),
        'subscription_updated'       => lang('Subscription Changed'),
        'product_ordered'            => lang('Product Ordered'),
        'booking_confirmed'          => lang('Booking Confirmed'),
        'booking_reminder'           => lang('Booking Reminder'),
        'booking_rescheduled'        => lang('Booking Rescheduled'),
        'booking_cancelled'          => lang('Booking Cancelled'),
        'contact_group_joined'       => lang('Joined a Contact Group'),
        'credit_issued'              => lang('Store Credit Issued'),
        'credit_expiring'            => lang('Store Credit Expiring'),
        'access_ending'              => lang('Access Ends Soon'),
    );
}

/**
 * Every profile of a chain a flow was made of, its head and its followers,
 * with the flow. Pure.
 *
 * @param array $profiles id => row (action, action_item_id)
 * @param int[] $switched head id => flow id (pg_profile_flow_switched())
 * @return int[] profile id => flow id
 */
function pg_profile_flow_members($profiles, $switched)
{
    require_once PG_FUNCTIONS_DIR . '/includes/fn/campaign_profile_flow.php';

    $members = array();

    foreach (pg_profile_flow_chains($profiles)['chains'] as $head => $chain) {
        if (!isset($switched[$head])) {
            continue;
        }

        foreach ($chain as $place) {
            $members[(int) $place[0]] = (int) $switched[$head];
        }
    }

    return $members;
}

/**
 * The profiles a flow was made of on this site, profile id => flow id; read
 * once a request.
 *
 * @return int[]
 */
function pg_profile_flow_converted()
{
    static $converted = null;

    if ($converted === null) {
        $switched = pg_profile_flow_switched();
        $profiles = array();

        if (!empty($switched)) {
            foreach ((array) db_items("SELECT id, action, action_item_id FROM email_campaign_profiles") as $row) {
                $profiles[(int) $row['id']] = $row;
            }
        }

        $converted = empty($profiles) ? array() : pg_profile_flow_members($profiles, $switched);
    }

    return $converted;
}

/**
 * Where a profile screen sends its visitor instead of drawing, '' when it
 * draws: a profile a flow was made of to that flow; any screen, on a site
 * with no profile left, to the Automatic sends tab, where the flows and the
 * conversion's report are. Pure.
 *
 * @param int   $profile_id the profile the screen is about, 0 for none
 * @param int[] $converted  pg_profile_flow_converted()
 * @param int   $left       how many profiles are left
 * @return string address relative to the software directory
 */
function pg_profile_flow_screen_door($profile_id, $converted, $left)
{
    if (((int) $profile_id > 0) && isset($converted[(int) $profile_id])) {
        return 'workspace_flows.php?flow=' . (int) $converted[(int) $profile_id];
    }

    return ((int) $left <= 0) ? 'messages_automatic.php' : '';
}

/**
 * How many campaign profiles the site has that no flow was made of.
 *
 * @param int[] $converted pg_profile_flow_converted()
 * @return int
 */
function pg_profile_flow_left_count($converted)
{
    return (int) db_value("SELECT COUNT(*) FROM email_campaign_profiles") - count($converted);
}

/**
 * Sends the visitor of a profile screen on (pg_profile_flow_screen_door()),
 * or returns when the screen draws.
 *
 * @param int $profile_id
 */
function pg_profile_flow_screen_go($profile_id = 0)
{
    $converted = pg_profile_flow_converted();
    $left = pg_profile_flow_left_count($converted);
    $door = pg_profile_flow_screen_door((int) $profile_id, $converted, $left);

    if ($door !== '') {
        go(PATH . SOFTWARE_DIRECTORY . '/' . $door);
    }
}

/**
 * The SQL that leaves out the profiles a flow was made of, '' when none
 * was. Pure.
 *
 * @param int[]  $converted pg_profile_flow_converted()
 * @param string $column
 * @return string " AND <column> NOT IN (…)"
 */
function pg_profile_flow_left_sql($converted, $column = 'email_campaign_profiles.id')
{
    if (empty($converted)) {
        return '';
    }

    return ' AND ' . $column . " NOT IN ('" . implode("', '", array_map('intval', array_keys($converted))) . "')";
}

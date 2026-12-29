<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace: "I am away" under My e-mail settings. A person keeps a first
 * and a last day, a text and an optional stand-in in ws_profiles.mail_away
 * (JSON). In that range, in their own time zone, a mail arriving in an
 * ongoing conversation they hold gets the text once per sender as an
 * automatic answer, sent the way a box's automatic answer is (never to a
 * forged sender; the loop gate and the hold have stopped automatic mail,
 * bounces and floods before the ingest gets here). A conversation given to
 * them by hand, the API or a rule goes to the stand-in, where the stand-in
 * may answer; the stand-in is told when they are named, when the days move
 * and when they are released. The range stands on My calendar as an all-day
 * plan the whole team sees, kept through personal_plans.php: the plan moved
 * or deleted there moves or clears the range.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The longest range, in days. */
if (!defined('WS_MAIL_AWAY_DAYS')) {
    define('WS_MAIL_AWAY_DAYS', 366);
}

/** The most stand-ins a conversation passes along when they are away too. */
if (!defined('WS_MAIL_AWAY_CHAIN')) {
    define('WS_MAIL_AWAY_CHAIN', 10);
}

/**
 * Has the database the column (2026.11.0, 11.0.211)? Before it nobody is
 * away and every mail comes in as it did.
 *
 * @return bool
 */
function ws_mail_away_ready()
{
    return pg_schema_has('ws_profiles', 'mail_away');
}

/**
 * A day written Y-m-d, or '' when it is no day. Pure.
 *
 * @param mixed $value
 * @return string
 */
function ws_mail_away_day($value)
{
    $value = is_scalar($value) ? trim((string) $value) : '';

    return (preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/', $value, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1])) ? $value : '';
}

/**
 * Checks the drawer's fields. No first day switches it off. Pure.
 *
 * @param array  $data  start, end ('' = the first day), text, stand_in
 * @param string $today the person's today, Y-m-d
 * @return array ok, error, field, away (start, end, text, stand_in) or null
 */
function ws_mail_away_input($data, $today)
{
    $fail = function ($field, $error) {
        return array('ok' => false, 'error' => $error, 'field' => $field, 'away' => null);
    };
    $raw_start = is_scalar($data['start'] ?? '') ? trim((string) ($data['start'] ?? '')) : '';

    if ($raw_start === '') {
        return array('ok' => true, 'error' => '', 'field' => '', 'away' => null);
    }

    $start = ws_mail_away_day($raw_start);

    if ($start === '') {
        return $fail('start', lang('Choose the first day you are away.'));
    }

    $raw_end = is_scalar($data['end'] ?? '') ? trim((string) ($data['end'] ?? '')) : '';
    $end = ($raw_end === '') ? $start : ws_mail_away_day($raw_end);

    if (($end === '') || ($end < $start)) {
        return $fail('end', lang('The last day cannot come before the first.'));
    }

    if ($end < (string) $today) {
        return $fail('end', lang('This range is already over.'));
    }

    if ((strtotime($end . ' 00:00:00 UTC') - strtotime($start . ' 00:00:00 UTC')) / 86400 >= WS_MAIL_AWAY_DAYS) {
        return $fail('end', lang(array('string' => 'At most {var:1} days.', 'vars' => array(WS_MAIL_AWAY_DAYS))));
    }

    $text = is_scalar($data['text'] ?? '') ? trim(str_replace(array("\r\n", "\r"), "\n", (string) ($data['text'] ?? ''))) : null;

    if (($text === null) || ($text === '')) {
        return $fail('text', lang('Write the answer the senders get.'));
    }

    if (mb_strlen($text) > WS_MAIL_AUTO_REPLY_MAX) {
        return $fail('text', lang(array('string' => 'At most {var:1} characters.', 'vars' => array(WS_MAIL_AUTO_REPLY_MAX))));
    }

    $stand_in = is_scalar($data['stand_in'] ?? '') ? trim((string) ($data['stand_in'] ?? '')) : 'x';

    if (($stand_in !== '') && !ctype_digit($stand_in)) {
        return $fail('stand_in', lang('Choose a team member.'));
    }

    return array('ok' => true, 'error' => '', 'field' => '', 'away' => array(
        'start'    => $start,
        'end'      => $end,
        'text'     => $text,
        'stand_in' => (int) $stand_in,
    ));
}

/**
 * The kept JSON read back, or null when nothing whole is kept. Pure.
 *
 * @param string|null $json
 * @return array|null start, end, text, stand_in, plan_id
 */
function ws_mail_away_decode($json)
{
    $data = json_decode((string) $json, true);

    if (!is_array($data)) {
        return null;
    }

    $start = ws_mail_away_day($data['start'] ?? '');
    $end = ws_mail_away_day($data['end'] ?? '');
    $text = is_string($data['text'] ?? null) ? trim($data['text']) : '';

    if (($start === '') || ($end === '') || ($end < $start) || ($text === '')) {
        return null;
    }

    return array(
        'start'    => $start,
        'end'      => $end,
        'text'     => $text,
        'stand_in' => max(0, (int) ($data['stand_in'] ?? 0)),
        'plan_id'  => max(0, (int) ($data['plan_id'] ?? 0)),
    );
}

/**
 * Is the person away on this day? Pure.
 *
 * @param array|null $away
 * @param string     $today Y-m-d
 * @return bool
 */
function ws_mail_away_on($away, $today)
{
    return is_array($away) && ((string) $today >= $away['start']) && ((string) $today <= $away['end']);
}

/**
 * Today in a time zone, Y-m-d; an empty or unknown zone is UTC. Pure.
 *
 * @param string $timezone
 * @param int    $now
 * @return string
 */
function ws_mail_away_today($timezone, $now)
{
    $date = new DateTime('@' . (int) $now);
    $date->setTimezone(ws_mail_away_zone($timezone));

    return $date->format('Y-m-d');
}

/**
 * The moment a day starts in a time zone. Pure.
 *
 * @param string $day Y-m-d
 * @param string $timezone
 * @return int
 */
function ws_mail_away_day_start($day, $timezone)
{
    $date = new DateTime((string) $day . ' 00:00:00', ws_mail_away_zone($timezone));

    return (int) $date->getTimestamp();
}

/**
 * A time zone by its name; an empty or unknown one is UTC. A name kept from
 * an older pick list (US/Eastern, Europe/Kiev) is read as the zone this PHP
 * knows (pg_timezone_canonical()), and any name DateTimeZone accepts counts:
 * listIdentifiers() leaves out old names and Etc/ zones.
 *
 * @param string $timezone
 * @return DateTimeZone
 */
function ws_mail_away_zone($timezone)
{
    $timezone = trim((string) $timezone);

    if (($timezone !== '') && function_exists('pg_timezone_canonical')) {
        $timezone = (string) pg_timezone_canonical($timezone);
    }

    if ($timezone !== '') {
        try {
            return new DateTimeZone($timezone);
        } catch (Throwable $exception) {
            // An unknown name (or one with a NUL byte on PHP 8) is UTC.
        }
    }

    return new DateTimeZone('UTC');
}

/**
 * Is the away text due for this mail: the person is away today, the
 * sender is not forged and has not had it in this range. Pure.
 *
 * @param array|null $away
 * @param string     $today    the holder's today
 * @param string     $auth     the mail's pass | fail | none
 * @param int        $answered automatic answers this sender had in the range
 * @return bool
 */
function ws_mail_away_reply_due($away, $today, $auth, $answered)
{
    return ws_mail_away_on($away, $today) && ($away['text'] !== '') && ((string) $auth !== 'fail') && ((int) $answered === 0);
}

/**
 * Who should hold a conversation meant for this person: the stand-in while
 * the person is away and the stand-in may answer there, else the person.
 * Pure.
 *
 * @param array|null $away
 * @param string     $today       the person's today
 * @param int        $user_id     the person it is meant for
 * @param bool       $stand_in_ok may the stand-in answer in its place
 * @return int
 */
function ws_mail_away_hand_to($away, $today, $user_id, $stand_in_ok)
{
    if (!ws_mail_away_on($away, $today) || ((int) $away['stand_in'] <= 0) || !$stand_in_ok) {
        return (int) $user_id;
    }

    return (int) $away['stand_in'];
}

/**
 * A person's kept range, or null.
 *
 * @param int $user_id
 * @return array|null
 */
function ws_mail_away($user_id)
{
    if (((int) $user_id <= 0) || !ws_mail_away_ready()) {
        return null;
    }

    $row = ws_row_ahead('mail_away', $user_id);

    return ws_mail_away_decode(($row !== false) ? ($row['mail_away'] ?? '') : db_value("SELECT mail_away FROM ws_profiles WHERE user_id = '" . (int) $user_id . "'"));
}

/**
 * A person's time zone (user.timezone), '' for the site's.
 *
 * @param int $user_id
 * @return string
 */
function ws_mail_away_timezone($user_id)
{
    $zone = (string) db_value("SELECT timezone FROM user WHERE user_id = '" . (int) $user_id . "'");

    return ($zone !== '') ? $zone : (string) date_default_timezone_get();
}

/**
 * Who among these people is away today by their range, each in their own
 * time zone.
 *
 * @param int[] $user_ids
 * @return int[]
 */
function ws_mail_away_now_ids($user_ids)
{
    $user_ids = array_filter(array_map('intval', (array) $user_ids));

    if (!$user_ids || !ws_mail_away_ready()) {
        return array();
    }

    $out = array();

    foreach ((array) db_items("SELECT user_id, mail_away FROM ws_profiles
        WHERE user_id IN (" . implode(',', $user_ids) . ") AND mail_away IS NOT NULL") as $row) {
        $away = ws_mail_away_decode($row['mail_away']);

        if ($away && ws_mail_away_on($away, ws_mail_away_today(ws_mail_away_timezone((int) $row['user_id']), time()))) {
            $out[] = (int) $row['user_id'];
        }
    }

    return $out;
}

/**
 * Who should hold a conversation given to this person in this channel: the
 * first person along the stand-in chain who is not away today, each
 * stand-in on the team and allowed to answer there (ws_mail_away_chain()).
 * When the chain reaches nobody like that, the person it was given to keeps
 * it. Asked when a conversation is given by hand, by the API or by an
 * incoming mail rule: the one place this rule is read.
 *
 * @param int   $user_id
 * @param array $channel ws_channels row
 * @return int
 */
function ws_mail_away_stand_in($user_id, $channel)
{
    return ws_mail_away_chain((int) $user_id, function ($id) use ($channel) {
        return ws_mail_away_stand_in_next($id, $channel);
    });
}

/**
 * One step of the chain: 0 when this person is not away today (they hold
 * the conversation), their stand-in when away and the stand-in may hold it,
 * -1 when away with no stand-in who may. A disabled account keeps its role,
 * so ws_rights() still calls it a member: the team's own list is asked as
 * well.
 *
 * @param int   $user_id
 * @param array $channel ws_channels row
 * @return int
 */
function ws_mail_away_stand_in_next($user_id, $channel)
{
    $away = ws_mail_away((int) $user_id);

    if (!$away) {
        return 0;
    }

    $today = ws_mail_away_today(ws_mail_away_timezone((int) $user_id), time());

    if (!ws_mail_away_on($away, $today)) {
        return 0;
    }

    if (((int) $away['stand_in'] <= 0) || ((int) $away['stand_in'] === (int) $user_id)) {
        return -1;
    }

    $person = ws_change_viewer_for_id((int) $away['stand_in']);
    $ok = is_array($person) && !empty($person['member']) && ws_is_team_member((int) $away['stand_in'])
        && is_array($channel) && ws_mail_can_answer($person, $channel);

    return $ok ? (int) $away['stand_in'] : -1;
}

/**
 * Follows the stand-ins from a person to the first one who is not away.
 * When the chain reaches nobody like that (an away person with no usable
 * stand-in, a loop such as A and B standing in for each other, or more than
 * WS_MAIL_AWAY_CHAIN steps), the person it started from keeps it: a
 * conversation never goes to an away person in the middle. Pure.
 *
 * @param int      $user_id
 * @param callable $next    function (int $id): int; 0 not away, the usable stand-in, or -1 away with none
 * @return int
 */
function ws_mail_away_chain($user_id, $next)
{
    $current = (int) $user_id;
    $seen = array($current => true);

    for ($step = 0; $step <= WS_MAIL_AWAY_CHAIN; $step++) {
        $stand_in = (int) $next($current);

        if ($stand_in === 0) {
            return $current;
        }

        if (($stand_in < 0) || isset($seen[$stand_in]) || ($step === WS_MAIL_AWAY_CHAIN)) {
            break;
        }

        $seen[$stand_in] = true;
        $current = $stand_in;
    }

    return (int) $user_id;
}

/**
 * The away text for a mail in an ongoing conversation whose holder is away
 * today: once per sender in the range, through the box's route, kept as an
 * automatic answer (user_id 0) under the card. Called by ws_mail_ingest()
 * after the loop gate, the block list and the hold have let the mail in.
 *
 * @param array $box          ws_mail_boxes row
 * @param int   $item_id      the incoming mail
 * @param array $conversation ws_mail_conversations row as it was found
 * @return bool sent
 */
function ws_mail_away_reply($box, $item_id, $conversation)
{
    $holder = (int) ($conversation['assignee_id'] ?? 0);

    if (($holder <= 0) || pg_demo()) {
        return false;
    }

    $away = ws_mail_away($holder);

    if (!$away) {
        return false;
    }

    $zone = ws_mail_away_timezone($holder);
    $today = ws_mail_away_today($zone, time());

    if (!ws_mail_away_on($away, $today)) {
        return false;
    }

    $item = db_item("SELECT * FROM ws_mail_items WHERE id = '" . (int) $item_id . "'");
    // Read again: the ingest may have given it a new card.
    $conversation = db_item("SELECT * FROM ws_mail_conversations WHERE id = '" . (int) $conversation['id'] . "'");
    $sender = $item ? (string) $item['from_email'] : '';

    if (!$conversation || !filter_var($sender, FILTER_VALIDATE_EMAIL)) {
        return false;
    }

    // Once per sender: this text sent to them since the first day began.
    $answered = (int) db_value("SELECT COUNT(*) FROM ws_mail_items
        WHERE box_id = '" . (int) $box['id'] . "' AND direction = 'out' AND user_id = 0
            AND " . pg_email_address_sql('to_list', $sender) . " AND body_text = '" . e($away['text']) . "'
            AND created_at >= '" . ws_mail_away_day_start($away['start'], $zone) . "'");

    if (!ws_mail_away_reply_due($away, $today, (string) $item['auth'], $answered)) {
        return false;
    }

    return ws_mail_auto_reply_send($box, $item, $conversation, $away['text'], $sender, (string) $item['from_name']);
}

/**
 * The range as the drawer shows it: null once it is over, so saving the
 * drawer again does not refuse a past range.
 *
 * @param int $user_id
 * @return array|null start, end, text, stand_in
 */
function ws_mail_away_offer($user_id)
{
    $away = ws_mail_away((int) $user_id);

    if (!$away || ($away['end'] < ws_mail_away_today(ws_mail_away_timezone((int) $user_id), time()))) {
        return null;
    }

    return array('start' => $away['start'], 'end' => $away['end'], 'text' => $away['text'], 'stand_in' => $away['stand_in']);
}

/**
 * The team members who may stand in for the viewer, for the drawer's list.
 *
 * @param array $viewer
 * @return array[] id, name
 */
function ws_mail_away_people($viewer)
{
    $out = array();

    foreach (ws_team_members() as $person) {
        if ((int) $person['id'] !== (int) $viewer['id']) {
            $out[] = array('id' => (int) $person['id'], 'name' => (string) $person['name']);
        }
    }

    return $out;
}

/**
 * Keeps the viewer's range, text and stand-in, and the all-day "Away" plan
 * the whole team sees on My calendar; no first day clears both. A plan of
 * a range already over stays on the calendar.
 *
 * @param array $viewer
 * @param array $data away_start, away_end, away_text, away_stand_in
 * @return array ok, error, field
 */
function ws_mail_away_save($viewer, $data)
{
    $checked = ws_mail_away_save_check($viewer, $data);

    if (!$checked['ok']) {
        return array('ok' => false, 'error' => $checked['error'], 'field' => $checked['field']);
    }

    ws_mail_away_write($viewer, $checked['away'], $checked['today']);

    return array('ok' => true, 'error' => '', 'field' => '');
}

/**
 * Checks the viewer's range, text and stand-in before anything is kept:
 * the column is there, the fields pass ws_mail_away_input() in the
 * person's today, and a stand-in is another team member. Shared by the
 * drawer and the API, so a dry run meets every refusal.
 *
 * @param array $viewer
 * @param array $data away_start, away_end, away_text, away_stand_in
 * @return array ok, error, field, away (null clears), today
 */
function ws_mail_away_save_check($viewer, $data)
{
    if (!ws_mail_away_ready()) {
        return array('ok' => false, 'error' => lang('The database has not been upgraded yet.'), 'field' => '', 'away' => null, 'today' => '');
    }

    $user_id = (int) $viewer['id'];
    $today = ws_mail_away_today(ws_mail_away_timezone($user_id), time());
    $input = ws_mail_away_input(array(
        'start'    => $data['away_start'] ?? '',
        'end'      => $data['away_end'] ?? '',
        'text'     => $data['away_text'] ?? '',
        'stand_in' => $data['away_stand_in'] ?? '',
    ), $today);

    if (!$input['ok']) {
        return array_merge($input, array('today' => $today));
    }

    $away = $input['away'];

    if ($away && ($away['stand_in'] > 0) && (($away['stand_in'] === $user_id) || !in_array($away['stand_in'], ws_team_ids(), true))) {
        return array('ok' => false, 'error' => lang('Choose a team member.'), 'field' => 'stand_in', 'away' => null, 'today' => $today);
    }

    return array('ok' => true, 'error' => '', 'field' => '', 'away' => $away, 'today' => $today);
}

/**
 * The "Away" plan a save moves or a clear deletes: the kept range's while
 * that range is not over. A past range's plan stays on My calendar, so a
 * new range makes a plan of its own. Pure.
 *
 * @param array|null $old   ws_mail_away()
 * @param string     $today the person's today, Y-m-d
 * @return int the plan's id, 0 for none
 */
function ws_mail_away_plan_kept($old, $today)
{
    return (is_array($old) && ((string) $old['end'] >= (string) $today)) ? (int) $old['plan_id'] : 0;
}

/**
 * Keeps a checked range with its all-day "Away" plan, or clears both.
 *
 * @param array      $viewer
 * @param array|null $away  ws_mail_away_save_check()'s away; null clears
 * @param string     $today the person's today, Y-m-d
 */
function ws_mail_away_write($viewer, $away, $today)
{
    ws_mail_away_locked((int) $viewer['id'], function () use ($viewer, $away, $today) {
        ws_mail_away_write_locked($viewer, $away, $today);
    });
}

/**
 * Runs a write of a person's range alone: two at once (the drawer pressed
 * twice, the drawer and the API, the plan moved meanwhile) would both read
 * no plan and both make one, so the kept range is read under the lock.
 *
 * @param int      $user_id
 * @param callable $write
 */
function ws_mail_away_locked($user_id, $write)
{
    $user_id = (int) $user_id;
    $lock = "CONCAT('pg_ws_mail_away_', MD5(CONCAT(DATABASE(), ':', " . $user_id . ")))";
    $locked = ((int) db_value("SELECT GET_LOCK(" . $lock . ", 5)") === 1);

    $write();

    if ($locked) {
        db_value("SELECT RELEASE_LOCK(" . $lock . ")");
    }
}

/**
 * ws_mail_away_write() under its lock.
 *
 * @param array      $viewer
 * @param array|null $away
 * @param string     $today
 */
function ws_mail_away_write_locked($viewer, $away, $today)
{
    $user_id = (int) $viewer['id'];
    $old = ws_mail_away($user_id);
    $old_plan = ws_mail_away_plan_kept($old, $today);
    $plans = function_exists('ws_personal_plans_ready') && ws_personal_plans_ready();

    // The plan is written from here, so its change does not write the range.
    ws_mail_away_plan_writing(true);

    if ($away) {
        $plan_id = $plans ? ws_mail_away_plan_write($viewer, $away, $old_plan) : 0;
        ws_mail_away_keep($user_id, array_merge($away, array('plan_id' => $plan_id)));
    } else {
        // A range not over yet leaves the calendar with it; the days they
        // were away already stay there.
        if ($plans && ($old_plan > 0) && !ws_mail_away_plan_end($viewer, $old_plan, $old, $today)) {
            ws_personal_plan_delete($viewer, $old_plan);
        }

        ws_mail_away_keep($user_id, null);
    }

    ws_mail_away_plan_writing(false);
    ws_mail_away_tell($user_id, $old, $away, $today);
}

/**
 * Whether the range itself is writing its plan just now: the plan's change
 * is then not read back into the range (ws_mail_away_plan_changed()).
 *
 * @param bool|null $set
 * @return bool
 */
function ws_mail_away_plan_writing($set = null)
{
    static $writing = false;

    if ($set !== null) {
        $writing = (bool) $set;
    }

    return $writing;
}

/**
 * Keeps the range, or clears it.
 *
 * @param int        $user_id
 * @param array|null $away start, end, text, stand_in, plan_id
 */
function ws_mail_away_keep($user_id, $away)
{
    $json = $away ? json_encode($away, JSON_UNESCAPED_UNICODE) : null;

    db_q("INSERT INTO ws_profiles (user_id, mail_away, updated_at) VALUES (?, ?, ?)
        ON DUPLICATE KEY UPDATE mail_away = VALUES(mail_away)", array((int) $user_id, $json, time()));
    ws_mail_away_plan_of((int) $user_id, true);
}

/**
 * Puts the range's days on its plan. One that already stands on them is left
 * as it is, and one that moves keeps its own words and reminder; without one
 * a new "Away" plan is made.
 *
 * @param array $viewer
 * @param array $away    start, end
 * @param int   $plan_id the kept range's plan, 0 for none
 * @return int the plan's id, 0 when none could be kept
 */
function ws_mail_away_plan_write($viewer, $away, $plan_id)
{
    $days = array('start' => $away['start'], 'end' => $away['end'], 'all_day' => '1', 'visibility' => 'team');
    $row = ($plan_id > 0) ? ws_personal_plan((int) $viewer['id'], $plan_id) : null;

    if ($row) {
        $plan = ws_personal_plan_present($row);

        if ($plan['all_day'] && ($plan['start'] === $away['start']) && ($plan['end'] === $away['end'])) {
            return (int) $plan_id;
        }

        $saved = ws_personal_plan_save($viewer, array_merge($plan, $days), $plan_id);

        // Its rule no longer fits the days: they stand once.
        if (empty($saved['ok'])) {
            $saved = ws_personal_plan_save($viewer, array_merge($plan, $days, array('repeat' => '')), $plan_id);
        }

        return !empty($saved['ok']) ? (int) $saved['plan']['id'] : (int) $plan_id;
    }

    $saved = ws_personal_plan_save($viewer, $days + array('title' => lang('Away'), 'note' => '', 'remind' => ''), 0);

    return !empty($saved['ok']) ? (int) ($saved['plan']['id'] ?? 0) : 0;
}

/**
 * The last day a range cleared today leaves on the calendar: yesterday, or
 * '' when it had not begun before today. Pure.
 *
 * @param array  $away  ws_mail_away()
 * @param string $today the person's today, Y-m-d
 * @return string Y-m-d or ''
 */
function ws_mail_away_been($away, $today)
{
    if (!is_array($away) || ((string) $away['start'] >= (string) $today) || ((string) $away['end'] < (string) $today)) {
        return '';
    }

    return gmdate('Y-m-d', strtotime($today . ' 12:00:00 UTC') - 86400);
}

/**
 * Ends the plan of a running range yesterday, so the days the person was
 * away stay on the team's calendar.
 *
 * @param array  $viewer
 * @param int    $plan_id
 * @param array  $away  the kept range
 * @param string $today the person's today, Y-m-d
 * @return bool the plan stays; false when no day of it has passed
 */
function ws_mail_away_plan_end($viewer, $plan_id, $away, $today)
{
    $last = ws_mail_away_been($away, $today);
    $row = ($last !== '') ? ws_personal_plan((int) $viewer['id'], (int) $plan_id) : null;

    if (!$row) {
        return false;
    }

    $saved = ws_personal_plan_save($viewer, array_merge(ws_personal_plan_present($row),
        array('start' => $away['start'], 'end' => $last, 'all_day' => '1', 'visibility' => 'team')), (int) $plan_id);

    return !empty($saved['ok']);
}

/**
 * Is this the plan of the person's "I am away" days? Moved or deleted, it
 * takes the automatic answer and the stand-in with it.
 *
 * @param int $user_id
 * @param int $plan_id
 * @return bool
 */
function ws_mail_away_plan_is($user_id, $plan_id)
{
    return ((int) $plan_id > 0) && (ws_mail_away_plan_of((int) $user_id) === (int) $plan_id);
}

/**
 * The plan of a person's range, 0 for none: read once a request, as a list
 * of plans asks it for each, and again once the range is written.
 *
 * @param int  $user_id
 * @param bool $forget
 * @return int
 */
function ws_mail_away_plan_of($user_id, $forget = false)
{
    static $plans = array();

    if ($forget) {
        unset($plans[(int) $user_id]);

        return 0;
    }

    if (!isset($plans[(int) $user_id])) {
        $away = ws_mail_away((int) $user_id);
        $plans[(int) $user_id] = $away ? (int) $away['plan_id'] : 0;
    }

    return $plans[(int) $user_id];
}

/**
 * Why the "Away" plan may not take these days, or '': it keeps the limit of
 * the range it stands for. Asked by ws_personal_plan_save_check(), so the
 * API's dry run meets it too.
 *
 * @param int    $user_id
 * @param int    $plan_id
 * @param string $start Y-m-d
 * @param string $end   Y-m-d
 * @return string
 */
function ws_mail_away_plan_refusal($user_id, $plan_id, $start, $end)
{
    if (ws_mail_away_plan_writing() || ((strtotime($end . ' 00:00:00 UTC') - strtotime($start . ' 00:00:00 UTC')) / 86400 < WS_MAIL_AWAY_DAYS)
        || !ws_mail_away_plan_is($user_id, $plan_id)) {
        return '';
    }

    return lang(array('string' => 'At most {var:1} days.', 'vars' => array(WS_MAIL_AWAY_DAYS)));
}

/**
 * The range after its plan changed on My calendar or over the API: the
 * plan's new days, or null when the plan was deleted. Null too when nothing
 * changes, with changed false. Pure.
 *
 * @param array|null $away    the kept range
 * @param int        $plan_id the plan that changed
 * @param array|null $days    start, end (Y-m-d), plan_id (the plan they stand
 *                            on now); null for a plan deleted
 * @return array changed, away
 */
function ws_mail_away_after_plan($away, $plan_id, $days)
{
    if (!is_array($away) || ((int) $plan_id <= 0) || ((int) $away['plan_id'] !== (int) $plan_id)) {
        return array('changed' => false, 'away' => null);
    }

    if ($days === null) {
        return array('changed' => true, 'away' => null);
    }

    $new = array_merge($away, array('start' => (string) $days['start'], 'end' => (string) $days['end'], 'plan_id' => (int) $days['plan_id']));

    return ($new === $away) ? array('changed' => false, 'away' => null) : array('changed' => true, 'away' => $new);
}

/**
 * The plan of a person's range was moved or deleted: the automatic answer
 * and the stand-in go by the same days. Called by personal_plans.php after
 * every change of a plan's days, whoever's screen or route made it (only a
 * plan's owner may change it).
 *
 * @param int        $user_id the plan's owner
 * @param int        $plan_id
 * @param array|null $days    ws_mail_away_after_plan()'s
 */
function ws_mail_away_plan_changed($user_id, $plan_id, $days)
{
    if (ws_mail_away_plan_writing() || !ws_mail_away_plan_is($user_id, $plan_id)) {
        return;
    }

    ws_mail_away_locked($user_id, function () use ($user_id, $plan_id, $days) {
        $old = ws_mail_away($user_id);
        $after = ws_mail_away_after_plan($old, $plan_id, $days);

        if ($after['changed']) {
            ws_mail_away_keep($user_id, $after['away']);
            ws_mail_away_tell($user_id, $old, $after['away'], ws_mail_away_today(ws_mail_away_timezone($user_id), time()));
        }
    });
}

/** The inbox kinds that tell a stand-in: named, the days moved, released. */
function ws_mail_away_kinds()
{
    return array('stand_in_named', 'stand_in_moved', 'stand_in_released');
}

/**
 * Who hears what when a range changes: a stand-in newly named, one whose
 * days moved and one who no longer stands in. A range that is over names
 * nobody, a save that changes neither the days nor the stand-in tells
 * nobody, and the person themselves is never told. Pure.
 *
 * @param int        $user_id the person who is away
 * @param array|null $old     the range before
 * @param array|null $new     the range after
 * @param string     $today   the person's today, Y-m-d
 * @return array user id => inbox kind
 */
function ws_mail_away_news($user_id, $old, $new, $today)
{
    $stand_in = function ($away) use ($user_id, $today) {
        $id = (is_array($away) && ((string) $away['end'] >= (string) $today)) ? (int) $away['stand_in'] : 0;

        return ($id !== (int) $user_id) ? max(0, $id) : 0;
    };
    $before = $stand_in($old);
    $after = $stand_in($new);
    $news = array();

    if ($before === $after) {
        if (($after > 0) && (($old['start'] !== $new['start']) || ($old['end'] !== $new['end']))) {
            $news[$after] = 'stand_in_moved';
        }

        return $news;
    }

    if ($before > 0) {
        $news[$before] = 'stand_in_released';
    }

    if ($after > 0) {
        $news[$after] = 'stand_in_named';
    }

    return $news;
}

/**
 * Tells the stand-ins of ws_mail_away_news() in their inbox. A line about
 * this person still unread goes with the new one, so only what holds now is
 * read. An account that is disabled or off the team is not told.
 *
 * @param int        $user_id
 * @param array|null $old
 * @param array|null $new
 * @param string     $today
 */
function ws_mail_away_tell($user_id, $old, $new, $today)
{
    foreach (ws_mail_away_news($user_id, $old, $new, $today) as $stand_in => $kind) {
        if (!ws_is_team_member($stand_in)) {
            continue;
        }

        $unread = "user_id = '" . (int) $stand_in . "' AND kind IN ('" . implode("','", ws_mail_away_kinds()) . "') AND actor_id = '" . (int) $user_id . "' AND read_at = 0";

        // Days that moved before they read that they stand in: that is what
        // they read, with the days of now.
        if (($kind === 'stand_in_moved') && db_value("SELECT id FROM ws_inbox WHERE " . $unread . " AND kind = 'stand_in_named' LIMIT 1")) {
            $kind = 'stand_in_named';
        }

        ws_inbox_delete($unread);
        // A line of its own: another person's stand-in line has the same ids.
        ws_notify((int) $stand_in, $kind, array('actor_id' => (int) $user_id, 'separate' => true));
    }
}

/**
 * A stand-in's inbox line (ws_inbox_describe()). The days are the ones the
 * person is away now, so an older line never names days that have moved.
 *
 * @param array  $row   ws_inbox row
 * @param string $actor the name of who is away
 * @param string $base  the panel's address
 * @return array title, body, url, icon
 */
function ws_mail_away_inbox_describe($row, $actor, $base)
{
    $away = ((string) $row['kind'] !== 'stand_in_released') ? ws_mail_away((int) $row['actor_id']) : null;
    $away = ($away && ((int) $away['stand_in'] === (int) $row['user_id'])) ? $away : null;

    if ((string) $row['kind'] === 'stand_in_released') {
        $title = lang(array('string' => 'You no longer stand in for {var:1}', 'vars' => $actor));
    } elseif ((string) $row['kind'] === 'stand_in_moved') {
        $title = lang(array('string' => 'The days you stand in for {var:1} have moved', 'vars' => $actor));
    } else {
        $title = lang(array('string' => 'You stand in for {var:1} while they are away', 'vars' => $actor));
    }

    return array(
        'title' => $title,
        'body'  => $away ? ws_mail_away_days_text($away) : '',
        'url'   => ($away && ws_enabled()) ? $base . 'workspace_my_calendar.php?view=list&date=' . $away['start'] : ws_mail_room_url($base),
        'icon'  => 'bi-person-check',
    );
}

/**
 * The days of a range as a line says them.
 *
 * @param array $away start, end
 * @return string
 */
function ws_mail_away_days_text($away)
{
    // The year is said when one of the days is not of this one.
    $year = (substr($away['start'], 0, 4) !== date('Y')) || (substr($away['end'], 0, 4) !== date('Y'));
    $first = ws_day_label($away['start'], $year);

    return ($away['start'] === $away['end']) ? $first
        : lang(array('string' => '{var:1} to {var:2}', 'vars' => array($first, ws_day_label($away['end'], $year))));
}

/**
 * The line of a conversation that went to a stand-in. The subject is the
 * sender's own text: no tag in it stays live. Pure.
 *
 * @param string $holder who holds it now
 * @param string $away   who it was given to
 * @param string $about  the conversation's subject, or its customer
 * @return string
 */
function ws_mail_away_given_text($holder, $away, $about)
{
    $about = mb_substr(trim((string) preg_replace('/\s+/u', ' ', ws_channel_gone_name($about))), 0, 200);

    return lang(array('string' => 'Given to {var:1}, as {var:2} is away: {var:3}', 'vars' => array(
        ws_channel_gone_name($holder), ws_channel_gone_name($away), ($about !== '') ? $about : lang('(no subject)'))));
}

/**
 * Writes that line in the conversation's channel, so whoever comes back
 * finds what was given on in their name. None for a plain box, which shows
 * no holder, and none in a mailbox's own room, which draws no system line.
 *
 * @param array $conversation ws_mail_conversations row
 * @param array $channel      its channel
 * @param int   $meant_for    who it was given to
 * @param int   $holder       who holds it now
 * @return int the message, 0 for none
 */
function ws_mail_away_given_line($conversation, $channel, $meant_for, $holder)
{
    if (((int) $meant_for <= 0) || ((int) $holder <= 0) || ((int) $meant_for === (int) $holder) || !is_array($conversation)
        || !ws_channel_gone_has_lines($channel) || !ws_mail_box_is_support(ws_mail_box((int) $conversation['box_id']))) {
        return 0;
    }

    $people = ws_people(array((int) $meant_for, (int) $holder));
    $about = array_filter(array_map('trim', array((string) $conversation['subject'], (string) ($conversation['customer_name'] ?? ''),
        ((string) ($conversation['customer_phone'] ?? '') !== '') ? '+' . $conversation['customer_phone'] : '')), 'strlen');

    return ws_message_system((int) $channel['id'], ws_mail_away_given_text((string) ($people[(int) $holder]['name'] ?? ''),
        (string) ($people[(int) $meant_for]['name'] ?? ''), (string) reset($about)));
}

/**
 * The words of the drawer's "I am away" part for the screen script.
 *
 * @return array
 */
function ws_mail_away_js_strings()
{
    return array(
        'mail_away_title'     => lang('I am away'),
        'mail_away_hint'      => lang('Between these days a sender writing again in a conversation you hold gets this text once, and a conversation given to you goes to your stand-in. The days stand on My calendar for the whole team.'),
        'mail_away_start'     => lang('First day'),
        'mail_away_end'       => lang('Last day'),
        'mail_away_text'      => lang('Answer'),
        'mail_away_text_hint' => lang(array('string' => 'At most {var:1} characters.', 'vars' => array(WS_MAIL_AUTO_REPLY_MAX))),
        'mail_away_stand_in'  => lang('Stand-in'),
        'mail_away_nobody'    => lang('Nobody'),
        'mail_away_clear'     => lang('Clear'),
    );
}

<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The recipients of a campaign to a contact group filled by rules are picked
 * again when the send starts: who meets the rules at that moment gets it.
 * People of a group kept by hand, a typed address and the people of an
 * earlier campaign stay as they were picked when the campaign was made.
 *
 * Until its first claim a recipient row has an empty claim_token. A campaign
 * that waits for this pick carries a mark there instead: where the row came
 * from (pick_rule, pick_hand, pick_typed) and how many excluded groups the
 * campaign was made with. A marked row cannot be claimed
 * (pg_email_campaign_claim_query()), so nothing goes out before the pick, and
 * a pick that is done clears the marks, so no later run picks again.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_campaign_recipients.php');

// Rows a statement writes, and contact ids a config_text row holds (ten
// digits and a comma each, within its 65535 bytes).
define('PG_CAMPAIGN_PICK_CHUNK', 500);
define('PG_CAMPAIGN_PICK_LEFT_OUT', 5900);

// Seconds a run may spend on starting picks, and how old a campaign's group,
// or one named in its rules, may be before it is worked out again first.
define('PG_CAMPAIGN_PICK_SECONDS', 20);
define('PG_CAMPAIGN_PICK_NAMED_AGE', 900);

/**
 * The rows of a SELECT.
 *
 * @param string $sql
 * @param array  $params
 * @return array|false false when the query failed
 */
function pg_email_campaign_pick_rows($sql, array $params = array())
{
    $result = db_q($sql, $params);

    if (!$result) {
        return false;
    }

    $rows = array();

    while ($row = mysqli_fetch_assoc($result)) {
        $rows[] = $row;
    }

    return $rows;
}

/**
 * A campaign's recipient rows one by one, read 10,000 at a time so a big
 * campaign is never held whole; false when a read failed, which ends them.
 *
 * @param int $campaign_id
 * @return Generator id, email_address, claim_token
 */
function pg_email_campaign_pick_stored($campaign_id)
{
    $after = 0;

    do {
        $rows = pg_email_campaign_pick_rows("SELECT id, email_address, claim_token FROM email_recipients WHERE (email_campaign_id = ?) AND (id > ?) ORDER BY id LIMIT 10000", array((int) $campaign_id, $after));

        if ($rows === false) {
            yield false;
            return;
        }

        foreach ($rows as $row) {
            $after = (int) $row['id'];
            yield $row;
        }
    } while (count($rows) === 10000);
}

/**
 * The mark of a row that waits for the pick. Pure.
 *
 * @param string $origin   rule, hand or typed
 * @param int    $excluded excluded groups the campaign was made with
 * @return string claim_token value
 */
function pg_email_campaign_pick_mark($origin, $excluded)
{
    return 'pick_' . $origin . '_' . (int) $excluded;
}

/**
 * What a claim_token says of a waiting row, null when it is no mark. Pure.
 *
 * @param string $token
 * @return array|null origin, excluded
 */
function pg_email_campaign_pick_mark_read($token)
{
    return preg_match('/^pick_(rule|hand|typed)_(\d+)$/', (string) $token, $match)
        ? array('origin' => $match[1], 'excluded' => (int) $match[2])
        : null;
}

/**
 * The condition of a row that waits for the pick. Run tokens are hex, so
 * none starts like a mark. Pure.
 *
 * @return string SQL
 */
function pg_email_campaign_pick_waiting_sql()
{
    return "((email_recipients.complete = '0') AND (email_recipients.claimed_at = 0) AND (email_recipients.claim_token LIKE 'pick%'))";
}

/**
 * Which of the campaigns wait for their pick.
 *
 * @param int[] $ids
 * @return int[]
 */
function pg_email_campaign_pick_waiting_ids(array $ids)
{
    $ids = array_values(array_unique(array_map('intval', $ids)));

    if (!$ids || !pg_audience_ready() || !pg_email_retry_ready()) {
        return array();
    }

    $rows = pg_email_campaign_pick_rows(
        "SELECT DISTINCT email_recipients.email_campaign_id AS id
        FROM email_recipients
        WHERE (email_recipients.email_campaign_id IN (" . implode(',', $ids) . ")) AND " . pg_email_campaign_pick_waiting_sql());

    return array_map('intval', array_column((array) $rows, 'id'));
}

/**
 * The contact groups of a campaign that are still there.
 *
 * @param int $campaign_id
 * @return array|false rows of id, type, kind, rules, email_subscription
 */
function pg_email_campaign_pick_groups($campaign_id)
{
    return pg_email_campaign_pick_rows(
        "SELECT DISTINCT
            contact_groups.id,
            contact_groups_email_campaigns_xref.type,
            contact_groups.kind,
            contact_groups.rules,
            contact_groups.email_subscription
        FROM contact_groups_email_campaigns_xref
        INNER JOIN contact_groups ON contact_groups.id = contact_groups_email_campaigns_xref.contact_group_id
        WHERE contact_groups_email_campaigns_xref.email_campaign_id = ?
        ORDER BY contact_groups.id",
        array((int) $campaign_id));
}

/**
 * The people of one group as a campaign takes them, address => contact id,
 * the first contact of an address keeping it. A group filled by rules is
 * read by its rules when $now is given: the contacts they select at that
 * time and those put into it another way. Otherwise its members are read.
 *
 * @param array    $group   a row of pg_email_campaign_pick_groups()
 * @param string   $purpose the campaign's; transactional takes every address
 * @param int|null $now
 * @return array|false
 */
function pg_email_campaign_pick_people($group, $purpose, $now = null)
{
    $group_id = (int) $group['id'];
    $subscription = ((int) $group['email_subscription'] === 1);
    $people = array();

    if (($now === null) || ($group['kind'] !== 'dynamic')) {
        $after = 0;

        do {
            $rows = pg_email_campaign_pick_rows(pg_email_campaign_recipient_query($purpose, $subscription) . ' AND (contacts.id > ?) ORDER BY contacts.id LIMIT 10000', array($group_id, $after));

            if ($rows === false) {
                return false;
            }

            foreach ($rows as $row) {
                $after = (int) $row['id'];
                $people += array(mb_strtolower((string) $row['email_address']) => $after);
            }
        } while (count($rows) === 10000);

        return $people;
    }

    $opt_in = pg_email_campaign_opt_in_required($purpose);
    $sql = "SELECT contacts.id, contacts.email_address
        FROM contacts"
        . (($opt_in && $subscription) ? "
        LEFT JOIN opt_in ON (opt_in.contact_id = contacts.id) AND (opt_in.contact_group_id = '" . $group_id . "')" : '') . "
        WHERE
            (contacts.id > ?)
            AND (contacts.id <= ?)
            AND (contacts.email_address != '')"
        . ($opt_in ? ' AND ' . pg_email_campaign_opt_in_condition($subscription) : '') . "
        ORDER BY contacts.id";
    $after = 0;

    do {
        $page = pg_audience_page_end($after);

        if ($page === null) {
            return false;
        }

        $range = array($after, $page['upto']);
        $select = pg_audience_sql_page((string) $group['rules'], $after, $page['upto'], $now);
        $selected = pg_audience_ids($select['sql'], $select['params']);
        $other = pg_audience_ids("SELECT contact_id FROM contacts_contact_groups_xref WHERE contact_group_id = ? AND source <> 'rule' AND contact_id > ? AND contact_id <= ?", array_merge(array($group_id), $range));

        if (($selected === null) || ($other === null)) {
            return false;
        }

        $ids = array_flip($selected) + array_flip($other);
        $rows = $ids ? pg_email_campaign_pick_rows($sql, $range) : array();

        if ($rows === false) {
            return false;
        }

        foreach ($rows as $row) {
            if (isset($ids[(int) $row['id']])) {
                $people += array(mb_strtolower((string) $row['email_address']) => (int) $row['id']);
            }
        }

        $after = $page['upto'];
    } while (!$page['last']);

    return $people;
}

/**
 * The people of the campaign's groups, sorted by what the pick asks of them.
 *
 * @param array    $groups  pg_email_campaign_pick_groups()
 * @param string   $purpose
 * @param int|null $now     read the rules at this time; null reads the members
 * @return array|false rule and hand (included groups, address => contact id),
 *                     out_rule and out_hand (excluded groups)
 */
function pg_email_campaign_pick_sets($groups, $purpose, $now = null)
{
    $sets = array('rule' => array(), 'hand' => array(), 'out_rule' => array(), 'out_hand' => array());

    foreach ($groups as $group) {
        $excluded = ($group['type'] === 'excluded');
        $people = pg_email_campaign_pick_people($group, $excluded ? 'transactional' : $purpose, $now);

        if ($people === false) {
            return false;
        }

        $sets[($excluded ? 'out_' : '') . (($group['kind'] === 'dynamic') ? 'rule' : 'hand')] += $people;
    }

    return $sets;
}

/**
 * What the pick changes in a campaign's rows.
 *
 * A typed address stays. Somebody an excluded group filled by rules selects
 * goes, whichever group they came from. A row that came from a group filled
 * by rules stays while one of them selects the address, or a group since
 * turned into a hand-kept one still has it. Everybody else stays. Added are
 * the addresses the rules select that have no row, less those an excluded
 * group has, and the hand-kept groups' people that an excluded group filled
 * by rules kept out when the campaign was made and does not any more.
 *
 * With fewer excluded groups than the campaign was made with, one was
 * deleted: whom it kept out is not known, so nobody is added. Pure.
 *
 * @param iterable $rows  pg_email_campaign_pick_stored()
 * @param array $sets     pg_email_campaign_pick_sets()
 * @param int   $excluded excluded groups still there
 * @param int[] $left_out contact ids kept out when the campaign was made
 * @return array|false drop (row ids), add (address => contact id), count;
 *                     false when the rows could not be read
 */
function pg_email_campaign_pick_plan($rows, $sets, $excluded, $left_out = array())
{
    $drop = array();
    $add = array();
    $seen = array();
    $made_with = 0;
    $count = 0;

    foreach ($rows as $row) {
        if ($row === false) {
            return false;
        }

        $count++;
        $address = mb_strtolower((string) $row['email_address']);
        $mark = pg_email_campaign_pick_mark_read($row['claim_token']);
        $origin = $mark ? $mark['origin'] : 'hand';
        $made_with = max($made_with, $mark ? $mark['excluded'] : 0);
        $seen[$address] = true;

        if ($origin === 'typed') {
            continue;
        }

        if (isset($sets['out_rule'][$address])
            || (($origin === 'rule') && !isset($sets['rule'][$address]) && !isset($sets['hand'][$address]))) {
            $drop[] = (int) $row['id'];
        }
    }

    if ((int) $excluded >= $made_with) {
        $left_out = array_flip(array_map('intval', $left_out));
        $back = $left_out ? array_filter($sets['hand'], function ($contact_id) use ($left_out) {
            return isset($left_out[$contact_id]);
        }) : array();
        $add = array_diff_key($sets['rule'] + $back, $seen, $sets['out_rule'], $sets['out_hand']);
    }

    return array('drop' => $drop, 'add' => $add, 'count' => $count - count($drop) + count($add));
}

/**
 * The config_text names of a campaign's kept-out people, as a LIKE pattern
 * with ! as its escape character. Pure.
 *
 * @param int $campaign_id 0 for every campaign
 * @return string
 */
function pg_email_campaign_left_out_like($campaign_id = 0)
{
    return 'campaign!_left!_out!_' . (((int) $campaign_id > 0) ? (int) $campaign_id . '!_' : '') . '%';
}

/**
 * Keeps the contact ids a campaign's excluded groups filled by rules kept
 * out of its hand-kept groups. Left ones of campaigns that are gone go.
 *
 * @param int   $campaign_id
 * @param int[] $contact_ids
 * @return bool
 */
function pg_email_campaign_left_out_save($campaign_id, array $contact_ids)
{
    $names = pg_email_campaign_pick_rows("SELECT name FROM config_text WHERE name LIKE ? ESCAPE '!'", array(pg_email_campaign_left_out_like()));

    foreach ((array) $names as $row) {
        $id = (int) substr((string) $row['name'], strlen('campaign_left_out_'));

        if ((int) db_value("SELECT COUNT(*) FROM email_campaigns WHERE id = '" . $id . "'") === 0) {
            pg_config_text_save((string) $row['name'], '');
        }
    }

    foreach (array_chunk($contact_ids, PG_CAMPAIGN_PICK_LEFT_OUT) as $number => $chunk) {
        if (!pg_config_text_save('campaign_left_out_' . (int) $campaign_id . '_' . $number, implode(',', $chunk))) {
            return false;
        }
    }

    return true;
}

/**
 * @param int $campaign_id
 * @return int[]|false
 */
function pg_email_campaign_left_out_read($campaign_id)
{
    $rows = pg_email_campaign_pick_rows("SELECT value FROM config_text WHERE name LIKE ? ESCAPE '!'", array(pg_email_campaign_left_out_like($campaign_id)));

    if ($rows === false) {
        return false;
    }

    $ids = array();

    foreach ($rows as $row) {
        $ids = array_merge($ids, array_map('intval', explode(',', (string) $row['value'])));
    }

    return $ids;
}

/**
 * Marks the recipients of a campaign just written so they are picked again
 * at the send, when one of its groups is filled by rules. Only a campaign
 * kept paused waits: one written ready goes out as it is picked. When the
 * marks cannot be written the campaign is taken back, or it would go out to
 * the people of today without a word.
 *
 * @param int    $campaign_id
 * @param array  $picked  pg_email_campaign_find_recipients()
 * @param string $status
 * @param string $purpose
 * @return bool
 */
function pg_email_campaign_pick_later($campaign_id, $picked, $status, $purpose)
{
    $campaign_id = (int) $campaign_id;

    if (($status !== 'paused') || !pg_audience_ready() || !pg_email_retry_ready()
        || !array_intersect(array_map('intval', array_merge($picked['included'], $picked['excluded'])), pg_audience_dynamic_group_ids())) {
        return true;
    }

    if (pg_email_campaign_pick_marks_write($campaign_id, $picked, $purpose)) {
        return true;
    }

    db_q('DELETE FROM email_recipients WHERE email_campaign_id = ?', array($campaign_id));
    db_q('DELETE FROM contact_groups_email_campaigns_xref WHERE email_campaign_id = ?', array($campaign_id));
    db_q('DELETE FROM email_campaigns WHERE id = ?', array($campaign_id));

    return false;
}

/**
 * The marks of pg_email_campaign_pick_later(). An address counts as typed
 * when it was typed, else as hand-kept when a hand-kept group or an earlier
 * campaign (action campaign_received) gave it, else as given by the rules.
 *
 * @param int    $campaign_id
 * @param array  $picked
 * @param string $purpose
 * @return bool
 */
function pg_email_campaign_pick_marks_write($campaign_id, $picked, $purpose)
{
    $groups = pg_email_campaign_pick_groups($campaign_id);
    $sets = ($groups === false) ? false : pg_email_campaign_pick_sets($groups, $purpose);
    $earlier = pg_email_campaign_pick_rows(
        "SELECT earlier.email_address
        FROM email_campaigns
        INNER JOIN email_recipients AS earlier ON (earlier.email_campaign_id = email_campaigns.action_item_id) AND (earlier.complete = '1')
        WHERE (email_campaigns.id = ?) AND (email_campaigns.action = 'campaign_received')",
        array($campaign_id));

    if (($sets === false) || ($earlier === false)) {
        return false;
    }

    $kept = $sets['hand'];

    foreach ($earlier as $row) {
        $kept[mb_strtolower((string) $row['email_address'])] = 0;
    }

    $excluded = count($picked['excluded']);
    $typed = (string) ($picked['entered'] ?? '');
    $ids = array('hand' => array(), 'typed' => array());

    foreach (pg_email_campaign_pick_stored($campaign_id) as $row) {
        if ($row === false) {
            return false;
        }

        $address = mb_strtolower((string) $row['email_address']);

        if (($typed !== '') && ($address === $typed)) {
            $ids['typed'][] = (int) $row['id'];
        } elseif (isset($kept[$address])) {
            $ids['hand'][] = (int) $row['id'];
        }
    }

    if (!db_q("UPDATE email_recipients SET claim_token = ? WHERE email_campaign_id = ?", array(pg_email_campaign_pick_mark('rule', $excluded), $campaign_id))) {
        return false;
    }

    foreach ($ids as $origin => $list) {
        foreach (array_chunk($list, PG_CAMPAIGN_PICK_CHUNK) as $chunk) {
            if (!db_q("UPDATE email_recipients SET claim_token = ? WHERE id IN (" . implode(',', $chunk) . ")", array(pg_email_campaign_pick_mark($origin, $excluded)))) {
                return false;
            }
        }
    }

    // The hand-kept groups' people that only an excluded group filled by
    // rules keeps out today.
    $left_out = array_values(array_diff_key(array_intersect_key($sets['hand'], $sets['out_rule']), $sets['out_hand']));

    return !$left_out || pg_email_campaign_left_out_save($campaign_id, $left_out);
}

/**
 * How many people a campaign that waits for its pick would go to today, by
 * the members its groups have now.
 *
 * @param int $campaign_id
 * @return int|null null when it does not wait or cannot be counted
 */
function pg_email_campaign_pick_estimate($campaign_id)
{
    $campaign_id = (int) $campaign_id;

    if (!pg_email_campaign_pick_waiting_ids(array($campaign_id))) {
        return null;
    }

    $plan = pg_email_campaign_pick_plan_read($campaign_id, (string) db_value("SELECT purpose FROM email_campaigns WHERE id = '" . $campaign_id . "'"));

    return $plan ? $plan['count'] : null;
}

/**
 * pg_email_campaign_pick_plan() of a stored campaign.
 *
 * @param int        $campaign_id
 * @param string     $purpose
 * @param int|null   $now    read the rules at this time; null reads the members
 * @param array|null $groups pg_email_campaign_pick_groups(), null reads them
 * @return array|false
 */
function pg_email_campaign_pick_plan_read($campaign_id, $purpose, $now = null, $groups = null)
{
    $groups = ($groups === null) ? pg_email_campaign_pick_groups($campaign_id) : $groups;
    $sets = ($groups === false) ? false : pg_email_campaign_pick_sets($groups, $purpose, $now);
    $left_out = pg_email_campaign_left_out_read($campaign_id);

    if (($sets === false) || ($left_out === false)) {
        return false;
    }

    return pg_email_campaign_pick_plan(pg_email_campaign_pick_stored($campaign_id), $sets, count(array_keys(array_column($groups, 'type'), 'excluded', true)), $left_out);
}

/**
 * The groups whose stored members the pick and the send read: the included
 * groups filled by rules and those the campaign's rules name, each after the
 * groups its own rules name. Pure.
 *
 * @param array $groups         pg_email_campaign_pick_groups()
 * @param array $rules_by_group pg_audience_dynamic_rules()
 * @return int[]
 */
function pg_email_campaign_pick_named($groups, $rules_by_group)
{
    $order = array();
    $met = array();
    $walk = function ($rules) use (&$walk, &$order, &$met, $rules_by_group) {
        foreach (pg_audience_rules_refs($rules)['contact_group'] as $id) {
            $id = (int) $id;

            if (!isset($met[$id]) && isset($rules_by_group[$id])) {
                $met[$id] = true;
                $walk($rules_by_group[$id]);
                $order[] = $id;
            }
        }
    };

    foreach ($groups as $group) {
        if ($group['kind'] === 'dynamic') {
            $walk((string) $group['rules']);
            $id = (int) $group['id'];

            // The check right before each e-mail reads the stored members of
            // an included group.
            if (($group['type'] === 'included') && !isset($met[$id]) && isset($rules_by_group[$id])) {
                $met[$id] = true;
                $order[] = $id;
            }
        }
    }

    return $order;
}

/**
 * Works out the groups of pg_email_campaign_pick_named(), unless that was
 * done in the last quarter of an hour. One that does not finish in time goes
 * on at the next run.
 *
 * @param array $groups
 * @param int   $now
 * @return string done, busy or failed
 */
function pg_email_campaign_pick_name_refresh($groups, $now)
{
    $rules = pg_audience_dynamic_rules();

    if ($rules === null) {
        return 'failed';
    }

    $until = microtime(true) + PG_CAMPAIGN_PICK_SECONDS;

    foreach (pg_email_campaign_pick_named($groups, $rules) as $id) {
        if ((int) db_value("SELECT COUNT(*) FROM contact_groups WHERE (id = '" . $id . "') AND (compute_cursor = 0) AND (computed_at >= '" . ((int) $now - PG_CAMPAIGN_PICK_NAMED_AGE) . "')") > 0) {
            continue;
        }

        $left = (int) floor($until - microtime(true));
        $run = ($left < 1) ? pg_audience_busy_answer() : pg_audience_recompute($id, $left);

        if ($run === null) {
            return 'failed';
        }

        if (!$run['done']) {
            return 'busy';
        }
    }

    return 'done';
}

/**
 * Picks a campaign's recipients for a send that starts now. Every send asks
 * here first; a campaign that does not wait for a pick is left alone. Two
 * runs never pick one campaign together: the second finds the lock taken, or
 * the marks gone.
 *
 * @param int    $campaign_id
 * @param string $log_user
 * @return string none (nothing to pick), done, busy (another run or a longer
 *                work holds it) or failed; nothing is sent on the last two
 */
function pg_email_campaign_pick_at_send($campaign_id, $log_user)
{
    $campaign_id = (int) $campaign_id;

    if (!pg_email_campaign_pick_waiting_ids(array($campaign_id))) {
        return 'none';
    }

    // Rules about money compare orders with an amount of one currency.
    if (pg_base_move_waits('orders')) {
        return 'busy';
    }

    $now = time();
    $groups = pg_email_campaign_pick_groups($campaign_id);
    $named = ($groups === false) ? 'failed' : pg_email_campaign_pick_name_refresh($groups, $now);

    if ($named !== 'done') {
        return $named;
    }

    $lock = "CONCAT('pg_campaign_pick_', MD5(CONCAT(DATABASE(), ':', " . $campaign_id . ")))";

    if ((int) db_value("SELECT GET_LOCK(" . $lock . ", 0)") !== 1) {
        return 'busy';
    }

    $answer = pg_email_campaign_pick_locked($campaign_id, $now, $log_user);

    db_value("SELECT RELEASE_LOCK(" . $lock . ")");

    return $answer;
}

/**
 * The pick of pg_email_campaign_pick_at_send() while its lock is held. The
 * marks are cleared last: a run that ends before that leaves the campaign
 * waiting, and the next one plans again from the rows it finds.
 *
 * @param int    $campaign_id
 * @param int    $now
 * @param string $log_user
 * @return string
 */
function pg_email_campaign_pick_locked($campaign_id, $now, $log_user)
{
    $campaign = pg_email_campaign_pick_rows("SELECT subject, purpose, status FROM email_campaigns WHERE id = ?", array($campaign_id));

    if ($campaign === false) {
        return 'failed';
    }

    if (!$campaign || ($campaign[0]['status'] !== 'ready') || !pg_email_campaign_pick_waiting_ids(array($campaign_id))) {
        return 'none';
    }

    $plan = pg_email_campaign_pick_plan_read($campaign_id, (string) $campaign[0]['purpose'], $now);

    if ($plan === false) {
        return 'failed';
    }

    db_q('START TRANSACTION');

    if (!pg_email_campaign_pick_write($campaign_id, $plan) || !db_q('COMMIT')) {
        db_q('ROLLBACK');

        return 'failed';
    }

    db_q("DELETE FROM config_text WHERE name LIKE ? ESCAPE '!'", array(pg_email_campaign_left_out_like($campaign_id)));

    log_activity(($plan['count'] > 0)
        ? lang(array(
            'string' => 'The recipients of the campaign (subject: {var:1}) were picked for the send: {var:2} ({var:3} added, {var:4} left out since it was created).',
            'vars'   => array($campaign[0]['subject'], pg_format_number($plan['count'], 0), pg_format_number(count($plan['add']), 0), pg_format_number(count($plan['drop']), 0))))
        : lang(array(
            'string' => 'The campaign (subject: {var:1}) was sent to nobody: nobody was in its contact groups when the send started.',
            'vars'   => array($campaign[0]['subject']))), $log_user);

    return 'done';
}

/**
 * @param int   $campaign_id
 * @param array $plan pg_email_campaign_pick_plan()
 * @return bool false when a write failed
 */
function pg_email_campaign_pick_write($campaign_id, $plan)
{
    $mark = pg_email_campaign_pick_mark('rule', 0);

    foreach (array_chunk($plan['add'], PG_CAMPAIGN_PICK_CHUNK, true) as $chunk) {
        $params = array();

        foreach ($chunk as $address => $contact_id) {
            array_push($params, (int) $campaign_id, (string) $address, (int) $contact_id, $mark);
        }

        if (!db_q("INSERT INTO email_recipients (email_campaign_id, email_address, contact_id, claim_token) VALUES " . implode(', ', array_fill(0, count($chunk), '(?, ?, ?, ?)')), $params)) {
            return false;
        }
    }

    foreach (array_chunk($plan['drop'], PG_CAMPAIGN_PICK_CHUNK) as $chunk) {
        if (!db_q("DELETE FROM email_recipients WHERE (id IN (" . implode(',', $chunk) . ")) AND (complete = '0') AND (claimed_at = 0)")) {
            return false;
        }
    }

    return (bool) db_q("UPDATE email_recipients SET claim_token = '' WHERE (email_campaign_id = ?) AND " . pg_email_campaign_pick_waiting_sql(), array((int) $campaign_id));
}

/**
 * Picks the due campaigns whose turn has come in this run of the campaign
 * job: recipients are sent in the order of the start time, so a campaign
 * behind enough others is picked in a later run, when its own send starts.
 *
 * @param int    $number   recipients a run sends
 * @param string $log_user
 * @return void
 */
function pg_email_campaigns_pick_due($number, $log_user)
{
    if (!pg_audience_ready() || !pg_email_retry_ready()) {
        return;
    }

    $due = pg_email_campaign_pick_rows(
        "SELECT email_campaigns.id, email_campaigns.start_time
        FROM email_campaigns
        WHERE
            (email_campaigns.status = 'ready')
            AND (email_campaigns.type = 'manual')
            AND (email_campaigns.start_time <= NOW())
            AND EXISTS (
                SELECT 1 FROM email_recipients
                WHERE (email_recipients.email_campaign_id = email_campaigns.id) AND " . pg_email_campaign_pick_waiting_sql() . ")
        ORDER BY email_campaigns.start_time, email_campaigns.id");
    $until = microtime(true) + PG_CAMPAIGN_PICK_SECONDS;

    foreach ((array) $due as $campaign) {
        $before = pg_email_campaign_pick_rows(
            "SELECT email_recipients.id
            FROM email_recipients
            INNER JOIN email_campaigns ON email_campaigns.id = email_recipients.email_campaign_id
            WHERE
                (email_recipients.complete = '0')
                AND (email_recipients.claimed_at = 0)
                AND (email_recipients.claim_token = '')
                AND (email_recipients.next_attempt_at <= ?)
                AND (email_campaigns.status = 'ready')
                AND ((email_campaigns.start_time < ?) OR ((email_campaigns.start_time = ?) AND (email_campaigns.id < ?)))
            LIMIT " . (int) $number,
            array(time(), (string) $campaign['start_time'], (string) $campaign['start_time'], (int) $campaign['id']));

        if (($before === false) || (count($before) >= (int) $number) || (microtime(true) >= $until)) {
            return;
        }

        if (pg_email_campaign_pick_at_send($campaign['id'], $log_user) === 'failed') {
            error_log('email_campaign_job: the recipients of campaign ' . (int) $campaign['id'] . ' could not be picked; the next run tries again');
        }
    }
}

/**
 * Why Send now does not go on after pg_email_campaign_pick_at_send(), ''
 * when it does.
 *
 * @param string $answer
 * @return string plain text
 */
function pg_email_campaign_pick_refusal($answer)
{
    if (!in_array($answer, array('busy', 'failed'), true)) {
        return '';
    }

    return ($answer === 'busy')
        ? lang('The recipients are being picked. Nothing was sent; send the campaign again in a minute.')
        : lang('The recipients could not be picked. Nothing was sent; send the campaign again.');
}

/**
 * When the recipients of a manual campaign are picked: 'send' while it waits
 * for the pick, 'sent' once a campaign to a group filled by rules has begun
 * to go out, 'made' for any other.
 *
 * @param int $campaign_id
 * @return string
 */
function pg_email_campaign_pick_time($campaign_id)
{
    $campaign_id = (int) $campaign_id;

    if (pg_email_campaign_pick_waiting_ids(array($campaign_id))) {
        return 'send';
    }

    if (!pg_audience_ready() || !pg_email_retry_ready()) {
        return 'made';
    }

    $rules = in_array('dynamic', array_column((array) pg_email_campaign_pick_groups($campaign_id), 'kind'), true);

    return ($rules && ((int) db_value(
        "SELECT COUNT(*) FROM email_campaigns
        WHERE
            (id = '" . $campaign_id . "')
            AND ((status = 'complete') OR EXISTS (SELECT 1 FROM email_recipients WHERE (email_campaign_id = '" . $campaign_id . "') AND ((complete = '1') OR (claimed_at > 0) OR (attempts > 0))))") > 0)) ? 'sent' : 'made';
}

/**
 * What Edit Campaign says of the recipients.
 *
 * @param string $time pg_email_campaign_pick_time()
 * @return string plain text
 */
function pg_email_campaign_pick_text($time)
{
    if ($time === 'send') {
        return lang('The recipients are picked when the campaign is sent: whoever meets the rules of its groups then gets it. The people of a group kept by hand stay as they were when the campaign was created.');
    }

    if ($time === 'sent') {
        return lang('The recipients were picked when the campaign was sent.');
    }

    return lang('The recipients were picked when the campaign was created. A contact added to an included group since then does not get it, and one added to an excluded group since then still does.');
}

/**
 * The count of a campaign that waits for its pick, said as an estimate.
 *
 * @param int $count
 * @return string plain text
 */
function pg_email_campaign_pick_about($count)
{
    return lang(array('string' => 'About {var:1} today', 'vars' => array(pg_format_number((int) $count, 0))));
}

/**
 * The line of a finished campaign that had nobody left to go to, '' for any
 * other.
 *
 * @param string $status
 * @param int    $total
 * @return string plain text
 */
function pg_email_campaign_nobody_text($status, $total)
{
    return (($status === 'complete') && ((int) $total === 0)) ? lang('Nobody was left to send to when the campaign was sent.') : '';
}

/**
 * Under a group filled by rules on New Campaign: its count is today's. ''
 * for a group kept by hand.
 *
 * @param int $group_id
 * @return string HTML
 */
function pg_email_campaign_pick_group_note($group_id)
{
    return pg_audience_group_is_dynamic($group_id)
        ? '<div class="pg-text-meta">' . h(lang('Filled by rules: the count is today\'s. The recipients are picked when the campaign is sent.')) . '</div>'
        : '';
}

/**
 * The lines under the progress of Edit Campaign: that the count is an
 * estimate, or that a finished campaign had nobody left.
 *
 * @param int|null $estimate pg_email_campaign_pick_estimate()
 * @param string   $status   '' for an automatic campaign
 * @param int      $total
 * @return string HTML
 */
function pg_email_campaign_pick_progress_note($estimate, $status, $total)
{
    $text = ($estimate !== null)
        ? pg_email_campaign_pick_about($estimate) . '. ' . lang('The recipients are picked when the campaign is sent.')
        : pg_email_campaign_nobody_text($status, $total);

    return ($text !== '') ? '<p class="pg-text-meta mb-0">' . h($text) . '</p>' : '';
}

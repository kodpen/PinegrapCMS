<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a skipped delivery leaves without access: a product may give folder
 * access or a membership for a number of days, and the charge that would add
 * the next days moves one period on. A folder given without days ends with the
 * period paid for (subscription_folder_access_skip.php). The question before a skip
 * (subscription_skip.php) and the new date beside a skip that stands name what
 * ends before that charge. A resume that leaves a date of the series uncharged
 * leaves the same gap: the question before it and the next charge after it
 * name it too. Worked out from the dates at hand; nothing is kept of it and no
 * mail is sent. The question before a change to another product says the same
 * of the folder that closes with it.
 *
 * Loaded where it is needed (require_once), not by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_access_account.php');

/**
 * The charge a subscription's access has to reach: the later one while a skip
 * stands, the one a skip would move it to while one is offered. Pure.
 *
 * @param array    $row the subscriptions row with pg_subscription_skip_facts_sql()
 * @param int|null $now null is the current time
 * @return int unix time, 0 when neither
 */
function pg_subscription_skip_ends_at($row, $now = null)
{
    if (pg_subscription_skip_left_out($row) !== '') {
        return in_array((string) ($row['status'] ?? ''), array('active', 'past_due'), true) ? (int) $row['next_charge_at'] : 0;
    }

    return (pg_subscription_skip_refusal($row, $now) === '') ? pg_subscription_skip_date($row) : 0;
}

/**
 * What the subscriptions give that ends before the charge of
 * pg_subscription_skip_ends_at(): by days, or without them on the day left
 * out.
 *
 * @param array[]  $rows subscriptions rows with pg_subscription_skip_facts_sql()
 * @param int|null $now  null is the current time
 * @param bool     $together whether all of them are skipped at once: one then
 *                           renews nothing for another before its own later charge
 * @return array[] pg_subscription_ends_before()
 */
function pg_subscription_skip_ends(array $rows, $now = null, $together = false)
{
    $ats = array();
    $skips = array();

    foreach ($rows as $row) {
        $ats[(int) $row['id']] = pg_subscription_skip_ends_at($row, $now);

        // A skip that stands has written its day already.
        if (($ats[(int) $row['id']] > 0) && (pg_subscription_skip_left_out($row) === '')) {
            $skips[(int) $row['id']] = date('Y-m-d', (int) $row['next_charge_at']);
        }
    }

    return pg_subscription_ends_before($rows, $ats, $together, $skips);
}

/**
 * The charge a subscription's access has to reach after a resume, when a date
 * of its series since the latest charge is left uncharged: the one a resume
 * gives a paused row, the next one of a row resumed after that date. A skip
 * that stands on a running row is pg_subscription_skip_ends_at()'s. Pure.
 *
 * @param array    $row        the subscriptions row with pg_subscription_skip_facts_sql()
 * @param int      $charged_at the latest renewal, 0 when only the first order was paid
 * @param int      $resumed_at the latest resume, 0 for none
 * @param int|null $now        null is the current time
 * @return int unix time, 0 when no date is left out
 */
function pg_subscription_resume_ends_at($row, $charged_at, $resumed_at, $now = null)
{
    $paused = ((string) ($row['status'] ?? '') === 'paused');
    $next = $paused ? pg_subscription_resume_date($row, $now) : (int) ($row['next_charge_at'] ?? 0);

    if (($next <= 0) || (!$paused && (!in_array((string) ($row['status'] ?? ''), array('active', 'past_due'), true) || (pg_subscription_skip_left_out($row) !== '')))) {
        return 0;
    }

    // The date that follows what was paid; the first charge of a line that
    // started later is its start itself.
    $paid = pg_subscription_renewal_day_end(max((int) $row['created_at'], (int) $charged_at));
    $start = pg_subscription_later_start_at($row['recurring_start_date'] ?? '', (int) $row['created_at']);
    $due = date('Y-m-d', ($start > $paid) ? $start : pg_subscription_price_series_after($row, $row, $paid));

    return (($due < date('Y-m-d', $next)) && ($paused || (((int) $resumed_at > 0) && (date('Y-m-d', (int) $resumed_at) >= $due)))) ? $next : 0;
}

/**
 * The next charge of a paused subscription once it is resumed now. Pure.
 *
 * @param array    $row the subscriptions row with recurring_start_date
 * @param int|null $now null is the current time
 * @return int unix time, 0 when it is not paused or has no charge ahead
 */
function pg_subscription_resume_date($row, $now = null)
{
    if ((string) ($row['status'] ?? '') !== 'paused') {
        return 0;
    }

    $fields = pg_subscription_transition_fields($row, 'active', ($now === null) ? time() : (int) $now);

    return (int) ($fields['next_charge_at'] ?? ($row['next_charge_at'] ?? 0));
}

/**
 * What the subscriptions give by days that ends before the charge of
 * pg_subscription_resume_ends_at(). One query reads the charges and the
 * resumes of all of them.
 *
 * @param array[]  $rows subscriptions rows with pg_subscription_skip_facts_sql()
 * @param int|null $now  null is the current time
 * @return array[] pg_subscription_ends_before()
 */
function pg_subscription_resume_ends(array $rows, $now = null)
{
    $asked = array_filter($rows, function ($row) {
        return in_array((string) $row['status'], array('active', 'past_due', 'paused'), true) && ((int) $row['next_charge_at'] > 0);
    });

    if (!$asked) {
        return array();
    }

    $moves = array_column((array) db_items("SELECT subscription_id, MAX(CASE WHEN kind = 'renewed' THEN created_at ELSE 0 END) AS charged_at,
            MAX(CASE WHEN kind = 'status_active' THEN created_at ELSE 0 END) AS resumed_at
        FROM subscription_events
        WHERE (subscription_id IN (" . implode(', ', array_map('intval', array_column($asked, 'id'))) . ")) AND (kind IN ('renewed', 'status_active'))
        GROUP BY subscription_id"), null, 'subscription_id');
    $ats = array();

    foreach ($asked as $row) {
        $id = (int) $row['id'];
        $ats[$id] = pg_subscription_resume_ends_at($row, (int) ($moves[$id]['charged_at'] ?? 0), (int) ($moves[$id]['resumed_at'] ?? 0), $now);
    }

    return pg_subscription_ends_before($asked, $ats);
}

/**
 * What the subscriptions give by days that ends before a charge. The rules
 * are those of the "Access Ends Soon" e-mail (access_ending_mails.php), read
 * for many rows at once: an edit right, a right without an end or with a later
 * one, on the folder or on one above it, and another subscription charged in
 * time leave no gap. The number of queries grows with the folders the products
 * open, not with the rows.
 *
 * @param array[] $rows     subscriptions rows
 * @param int[]   $ats      the charge by subscription id, 0 for one not asked about
 * @param bool    $together whether all of them move to that charge at once
 * @param array   $skips    by subscription id the delivery a skip would leave
 *                          out (Y-m-d): a folder given without days ends then
 * @return array[] by subscription id: access and membership, each the last
 *                 day (Y-m-d) and only when it ends too early; a subscription
 *                 without a gap is not in it
 */
function pg_subscription_ends_before(array $rows, array $ats, $together = false, array $skips = array())
{
    $charges = array();

    foreach ($rows as $row) {
        $at = (int) ($ats[(int) $row['id']] ?? 0);

        if (($at > 0) && ((int) $row['user_id'] > 0) && ((int) $row['product_id'] > 0)) {
            $charges[(int) $row['id']] = array('user' => (int) $row['user_id'], 'product' => (int) $row['product_id'], 'day' => date('Y-m-d', $at));
        }
    }

    $list = function (array $ids) {
        return implode(', ', array_unique(array_map('intval', $ids)));
    };
    $gives = !$charges ? array() : array_column((array) db_items("SELECT products.id, COALESCE(products.membership_renewal, 0) AS membership,
            CASE WHEN (products.grant_private_access = 1) AND (folder.folder_access_control_type = 'private')
                THEN products.private_folder ELSE 0 END AS folder
        FROM products
        LEFT JOIN folder ON folder.folder_id = products.private_folder
        WHERE products.id IN (" . $list(array_column($charges, 'product')) . ")"), null, 'id');
    $charges = array_filter($charges, function ($charge) use ($gives) {
        $given = $gives[$charge['product']] ?? array('folder' => 0, 'membership' => 0);

        return ((int) $given['folder'] > 0) || ((int) $given['membership'] > 0);
    });

    if (!$charges) {
        return array();
    }

    $gave = pg_subscription_skip_ends_gave(array_keys($charges));
    $trees = array();

    foreach ($gives as $given) {
        if (((int) $given['folder'] > 0) && !isset($trees[(int) $given['folder']])) {
            $trees[(int) $given['folder']] = pg_order_access_folder_and_above($given['folder']);
        }
    }

    $users = $list(array_column($charges, 'user'));

    // Staff open every folder and members' page.
    $members = array_column((array) db_items("SELECT user.user_id, contacts.member_id, contacts.expiration_date
        FROM user
        LEFT JOIN contacts ON contacts.id = user.user_contact
        WHERE (user.user_role = 3) AND (user.user_id IN (" . $users . "))"), null, 'user_id');
    $rights = array();

    foreach (!$trees ? array() : (array) db_items("SELECT aclfolder_user, aclfolder_folder, aclfolder_rights, expiration_date
        FROM aclfolder
        WHERE (aclfolder_rights > 0) AND (aclfolder_user IN (" . $users . ")) AND (aclfolder_folder IN (" . $list(array_merge(...array_values($trees))) . "))") as $right) {
        $rights[(int) $right['aclfolder_user']][(int) $right['aclfolder_folder']] = $right;
    }

    $renewals = pg_subscription_skip_ends_renewals($users, $together ? array_map(function ($charge) {
        return $charge['day'];
    }, $charges) : array());
    $ends = array();
    $untils = pg_subscription_skip_ends_untils($charges, $gives, $rights, $skips, $together);

    foreach ($charges as $id => $charge) {
        if (!isset($members[$charge['user']])) {
            continue;
        }

        $given = $gives[$charge['product']];
        $folder = (int) $given['folder'];
        $found = array();

        // Changed since: what none of its charges gave yet is another
        // purchase's, and no gap of this subscription.
        if (isset($gave[$id])) {
            $folder = in_array($folder, $gave[$id]['folders'], true) ? $folder : 0;
            $given['membership'] = $gave[$id]['membership'] ? $given['membership'] : 0;
        }

        if ($folder > 0) {
            $opened = pg_subscription_skip_ends_opened($renewals[$charge['user']] ?? array(), $id, $charge['day'], $trees[$folder]);
            $held = array_intersect_key($rights[$charge['user']] ?? array(), array_flip($trees[$folder]));

            if (isset($untils[$id])) {
                $held[$folder]['expiration_date'] = $untils[$id];
            }

            $found['access'] = pg_subscription_skip_ends_access($held, $folder, $opened);
        }

        if ((int) $given['membership'] > 0) {
            $member = $members[$charge['user']];
            $opened = pg_subscription_skip_ends_opened($renewals[$charge['user']] ?? array(), $id, $charge['day'], null);
            $found['membership'] = (pg_membership_refusal($member['member_id'], $member['expiration_date'], $opened) === 'expired') ? (string) $member['expiration_date'] : '';
        }

        $found = array_filter($found, 'strlen');

        if ($found) {
            $ends[$id] = $found;
        }
    }

    return $ends;
}

/**
 * The last day a skip would write on the folder rights of customers whose
 * subscription gives the folder without days. Only a view right that reaches
 * further is asked about.
 *
 * @param array[]  $charges  by subscription id: user, product and day
 * @param array[]  $gives    by product id: folder
 * @param array[]  $rights   aclfolder rows by user id and folder id
 * @param string[] $skips    by subscription id the delivery left out
 * @param bool     $together
 * @return string[] by subscription id, Y-m-d
 */
function pg_subscription_skip_ends_untils(array $charges, array $gives, array $rights, array $skips, $together)
{
    $asked = array();

    foreach (array_intersect_key($charges, $skips) as $id => $charge) {
        $folder = (int) ($gives[$charge['product']]['folder'] ?? 0);
        $right = $rights[$charge['user']][$folder] ?? null;

        if ($right && ((int) $right['aclfolder_rights'] === 1) && pg_order_access_folder_given(array($right), $charge['day'])) {
            $asked[$id] = array('user' => $charge['user'], 'folder' => $folder, 'day' => $skips[$id]);
        }
    }

    if (!$asked) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_folder_access_skip.php');

    return pg_subscription_folder_access_skip_until($asked, $together);
}

/**
 * What the subscriptions that were changed have given so far, by the products
 * they were charged with: the change itself gives nothing before its charge.
 *
 * @param int[] $ids
 * @return array[] by subscription id: folders (int[]) and membership (bool);
 *                 a subscription that was never changed is not in it
 */
function pg_subscription_skip_ends_gave(array $ids)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_line.php');

    $gave = array();

    if (!pg_subscription_line_ready()) {
        return $gave;
    }

    $changed = "(s.id IN (" . implode(', ', array_map('intval', $ids)) . ")) AND (s.quantity IS NOT NULL)";

    foreach ((array) db_items("SELECT charged.id, COALESCE(products.membership_renewal, 0) AS membership,
            CASE WHEN products.grant_private_access = 1 THEN products.private_folder ELSE 0 END AS folder
        FROM (SELECT s.id, oi.product_id
                FROM subscriptions AS s
                LEFT JOIN order_items AS oi ON (oi.id = s.order_item_id) AND (oi.order_id = s.order_id)
                WHERE " . $changed . "
            UNION SELECT s.id, oi.product_id
                FROM subscriptions AS s
                INNER JOIN subscription_events AS e ON (e.subscription_id = s.id) AND (e.kind = 'renewed') AND (e.order_id > 0)
                INNER JOIN order_items AS oi ON oi.order_id = e.order_id
                WHERE " . $changed . ") AS charged
        LEFT JOIN products ON products.id = charged.product_id") as $row) {
        $id = (int) $row['id'];
        $gave[$id]['folders'][] = (int) $row['folder'];
        $gave[$id]['membership'] = !empty($gave[$id]['membership']) || ((int) $row['membership'] > 0);
    }

    return $gave;
}

/**
 * What renews access or a membership of these customers: the subscriptions
 * the store charges, and the recurring profiles a payment service keeps.
 *
 * @param string   $users user ids, comma separated
 * @param string[] $moved the later charge (Y-m-d) by subscription id, of those
 *                        skipped together
 * @return array[] by user id, lists of id (0 for a profile), day (Y-m-d of the
 *                 next charge, '' when it is not known), folder and membership
 */
function pg_subscription_skip_ends_renewals($users, array $moved = array())
{
    $gives = "CASE WHEN products.grant_private_access = 1 THEN COALESCE(products.private_folder, 0) ELSE 0 END AS folder,
            COALESCE(products.membership_renewal, 0) AS membership";
    $any = "((products.grant_private_access = 1) OR (products.membership_renewal > 0))";
    $renewals = array();

    foreach (array_merge(
        (array) db_items("SELECT subscriptions.id, subscriptions.user_id, subscriptions.next_charge_at, " . $gives . "
            FROM subscriptions
            INNER JOIN products ON products.id = subscriptions.product_id
            WHERE (subscriptions.user_id IN (" . $users . ")) AND (subscriptions.status IN ('active', 'past_due')) AND " . $any),
        (array) db_items("SELECT 0 AS id, orders.user_id, 0 AS next_charge_at, " . $gives . "
            FROM orders
            INNER JOIN order_items ON order_items.order_id = orders.id
            INNER JOIN products ON products.id = order_items.product_id
            WHERE (orders.user_id IN (" . $users . ")) AND (orders.status NOT IN ('incomplete', 'cancelled'))
                AND (order_items.recurring_profile_id <> '') AND (order_items.recurring_profile_enabled = '1') AND " . $any)) as $renewal) {
        $renewals[(int) $renewal['user_id']][] = array(
            'id'         => (int) $renewal['id'],
            'day'        => $moved[(int) $renewal['id']] ?? (((int) $renewal['next_charge_at'] > 0) ? date('Y-m-d', (int) $renewal['next_charge_at']) : ''),
            'folder'     => (int) $renewal['folder'],
            'membership' => (int) $renewal['membership'],
        );
    }

    return $renewals;
}

/**
 * The day the access has to last to: the subscription's own charge, or that
 * of another one that gives the same sooner. Pure.
 *
 * @param array[]    $renewals pg_subscription_skip_ends_renewals() of the customer
 * @param int        $id       the subscription itself
 * @param string     $day      Y-m-d, its charge
 * @param int[]|null $folders  the folder and those above it, null for a membership
 * @return string Y-m-d, '' when something renews it on a day that is not known
 */
function pg_subscription_skip_ends_opened(array $renewals, $id, $day, $folders)
{
    foreach ($renewals as $renewal) {
        if (($renewal['id'] !== (int) $id) && (($folders === null) ? ($renewal['membership'] > 0) : in_array($renewal['folder'], $folders, true))) {
            $day = min($day, $renewal['day']);
        }
    }

    return $day;
}

/**
 * The last day of a folder access that ends before a day. Pure.
 *
 * @param array[] $rights the customer's aclfolder rows on the folder and those
 *                        above it, by folder id
 * @param int     $folder
 * @param string  $day    Y-m-d, '' when nothing ends
 * @return string Y-m-d, '' when it lasts, or was never given
 */
function pg_subscription_skip_ends_access(array $rights, $folder, $day)
{
    if (!isset($rights[$folder]) || pg_order_access_folder_given($rights, $day)) {
        return '';
    }

    return max(array_column($rights, 'expiration_date'));
}

/**
 * The sentences about what ends before the later charge.
 *
 * @param array    $ends its part of pg_subscription_ends_before()
 * @param callable $date unix time => date text
 * @param int      $at   the charge to name, for a subscription that delivers
 *                       nothing; 0 names the next delivery
 * @return string plain text, '' when nothing ends
 */
function pg_subscription_ends_text(array $ends, $date, $at = 0)
{
    $today = date('Y-m-d');
    $texts = array();

    foreach ($ends as $kind => $last) {
        $days = array((string) call_user_func($date, (int) strtotime($last)));
        $over = ($last < $today);

        if ((int) $at > 0) {
            $days[] = (string) call_user_func($date, (int) $at);

            if ($kind === 'access') {
                $texts[] = $over
                    ? lang(array('string' => 'The access that comes with this subscription ended on {var:1} and opens again with the charge on {var:2}.', 'vars' => $days))
                    : lang(array('string' => 'The access that comes with this subscription ends on {var:1} and opens again with the charge on {var:2}.', 'vars' => $days));
            } else {
                $texts[] = $over
                    ? lang(array('string' => 'The membership that comes with this subscription ended on {var:1} and starts again with the charge on {var:2}.', 'vars' => $days))
                    : lang(array('string' => 'The membership that comes with this subscription ends on {var:1} and starts again with the charge on {var:2}.', 'vars' => $days));
            }
        } elseif ($kind === 'access') {
            $texts[] = $over
                ? lang(array('string' => 'The access that comes with this subscription ended on {var:1} and opens again with the next delivery.', 'vars' => $days))
                : lang(array('string' => 'The access that comes with this subscription ends on {var:1} and opens again with the next delivery.', 'vars' => $days));
        } else {
            $texts[] = $over
                ? lang(array('string' => 'The membership that comes with this subscription ended on {var:1} and starts again with the next delivery.', 'vars' => $days))
                : lang(array('string' => 'The membership that comes with this subscription ends on {var:1} and starts again with the next delivery.', 'vars' => $days));
        }
    }

    return implode(' ', $texts);
}

/**
 * The sentences of a skip.
 *
 * @param array    $row  the subscriptions row; skip_ends, its part of
 *                       pg_subscription_skip_ends(), is read when it has none
 * @param callable $date unix time => date text
 * @return string plain text, '' when nothing ends
 */
function pg_subscription_skip_ends_text($row, $date)
{
    return pg_subscription_ends_text($row['skip_ends'] ?? (pg_subscription_skip_ends(array($row))[(int) ($row['id'] ?? 0)] ?? array()), $date);
}

/**
 * The same beside the next charge, while a skip stands or the days left out by
 * a pause last.
 *
 * @param array    $row  with skip_ends, and with resume_ends, its part of
 *                       pg_subscription_resume_ends(), where a resume is to be said
 * @param callable $date unix time => date text
 * @return string plain text, '' when nothing ends
 */
function pg_subscription_skip_ends_beside($row, $date)
{
    if (pg_subscription_skip_left_out($row) !== '') {
        return pg_subscription_skip_ends_text($row, $date);
    }

    // A paused row has no charge to stand beside: its question says it.
    return ((string) ($row['status'] ?? '') === 'paused') ? '' : pg_subscription_resume_ends_text($row, (int) ($row['next_charge_at'] ?? 0), $date);
}

/**
 * The same as the shop reads it on the subscription's page: the skip is named
 * as the reason, and a pause that began while it stands does not hide it.
 *
 * @param array    $row  with skip_ends and resume_ends
 * @param callable $date unix time => date text
 * @return string plain text, '' when nothing ends
 */
function pg_subscription_skip_ends_shop_beside($row, $date)
{
    $skipped = pg_subscription_skip_left_out($row);
    $ends = (($skipped !== '') && ((string) ($row['status'] ?? '') === 'paused'))
        ? pg_subscription_resume_ends_text($row, 0, $date)
        : pg_subscription_skip_ends_beside($row, $date);

    return (($skipped === '') || ($ends === '')) ? $ends : lang(array(
        'string' => 'The delivery of {var:1} is skipped.',
        'vars'   => array((string) call_user_func($date, (int) strtotime($skipped))),
    )) . ' ' . $ends;
}

/**
 * The sentences of a resume.
 *
 * @param array    $row  with resume_ends
 * @param int      $at   the next charge
 * @param callable $date unix time => date text
 * @return string plain text, '' when nothing ends
 */
function pg_subscription_resume_ends_text($row, $at, $date)
{
    return pg_subscription_ends_text($row['resume_ends'] ?? array(), $date, ((int) ($row['skip_ship_to_id'] ?? 0) > 0) ? 0 : $at);
}

/**
 * The question before a resume that leaves days without access: when the next
 * charge is, and what opens again with it only then.
 *
 * @param array    $row  a paused row with resume_ends
 * @param callable $date unix time => date text
 * @return string plain text, '' when nothing ends before that charge
 */
function pg_subscription_resume_question($row, $date)
{
    $at = pg_subscription_resume_date($row);
    $ends = ($at > 0) ? pg_subscription_resume_ends_text($row, $at, $date) : '';

    return ($ends === '') ? '' : lang(array(
        'string' => 'The next charge is on {var:1}. Nothing is charged for the days until then.',
        'vars'   => array((string) call_user_func($date, $at)),
    )) . ' ' . $ends;
}

/**
 * The question before a resume as the shop reads it: no mail goes out, which
 * leaves a gap to the shop to tell.
 *
 * @param array    $row  the subscriptions row; resume_ends is read when it has none
 * @param callable $date unix time => date text
 * @return string plain text
 */
function pg_subscription_resume_shop_question($row, $date)
{
    $row['resume_ends'] = $row['resume_ends'] ?? (pg_subscription_resume_ends(array($row))[(int) $row['id']] ?? array());
    $question = pg_subscription_resume_question($row, $date);

    return ($question === '') ? lang('The subscription is charged again from its next charge date.')
        : $question . ' ' . lang('No e-mail tells the customer: please tell them yourself.');
}

/**
 * The question before a skip as the shop reads it: until when it can be taken
 * back, and that no mail goes out, which leaves an end to the shop to tell.
 *
 * @param array    $row
 * @param callable $date unix time => date text
 * @return string plain text
 */
function pg_subscription_skip_shop_question($row, $date)
{
    $row['skip_ends'] = $row['skip_ends'] ?? (pg_subscription_skip_ends(array($row))[(int) $row['id']] ?? array());

    return pg_subscription_skip_question($row, $date) . ' ' . lang('It can be taken back until the day before.') . ' '
        . ($row['skip_ends'] ? lang('No e-mail tells the customer: please tell them yourself.') : lang('The customer is not e-mailed.'));
}

/**
 * The sentence of a change to another product: the folder access that comes
 * with the product left ends with the next payment. Customers never read a
 * folder's name, so the product is named.
 *
 * @param array $row        the subscriptions row before the change, with
 *                          change_product_id (pg_subscription_change_facts_sql())
 * @param int   $product_id the product changed to
 * @return string plain text, '' when nothing closes or the product stays
 */
function pg_subscription_change_ends_text($row, $product_id)
{
    if ((int) $product_id === (int) $row['change_product_id']) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_folder_access_change.php');
    $products = implode(', ', pg_subscription_folder_access_closing($row, $product_id));

    if ($products === '') {
        return '';
    }

    $first = db_item(pg_subscription_folder_access_sql("s.id = '" . (int) $row['id'] . "'"));
    $skipped = is_array($first) ? pg_subscription_skip_left_out($first) : '';

    return ($skipped === '')
        ? lang(array('string' => 'The access that comes with {var:1} ends with the next payment.', 'vars' => array($products)))
        : lang(array('string' => 'The access that comes with {var:1} ends on {var:2}, the day of the skipped delivery, and does not open again.',
            'vars' => array($products, prepare_form_data_for_output($skipped, 'date', false))));
}

/**
 * The same before all subscriptions of a product are changed: read from the
 * two products alone, as what each customer bought besides is not asked.
 *
 * @param int $from_id the product left
 * @param int $to_id   the product changed to
 * @return string plain text, '' when the first opens nothing the second does not
 */
function pg_subscription_change_ends_all_text($from_id, $to_id)
{
    $from = db_item("SELECT products.name, products.short_description, products.private_folder
        FROM products
        INNER JOIN folder ON folder.folder_id = products.private_folder
        WHERE (products.id = '" . (int) $from_id . "') AND (products.grant_private_access = '1') AND (products.private_days = '0')
            AND (products.private_folder <> '" . (int) ECOMMERCE_PRIVATE_FOLDER_ID . "') AND (folder.folder_access_control_type = 'private')");

    if (!$from || in_array((int) db_value("SELECT private_folder FROM products WHERE (id = '" . (int) $to_id . "') AND (grant_private_access = '1')"),
        pg_order_access_folder_and_above($from['private_folder']), true)) {
        return '';
    }

    return lang(array('string' => 'The access that comes with {var:1} ends with each one\'s next payment, unless something else the customer bought gives it.',
        'vars' => array(pg_product_store_name($from['short_description'], $from['name']))));
}

<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The e-mail before bought access ends (2026.11.0): the campaign profile
 * action access_ending, sent once per person, folder and end date, the
 * profile's own days or hours before the last day of a folder access an
 * order gave. The general job's pass takes the rows whose moment fell since
 * the last pass, whose time it keeps in config_text access_ending_mails_at;
 * a renewal moves the end date, so its own moment comes later. The same pass
 * tells the live flows that start on access.ending, each on its own days.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_line_title.php');

if (!function_exists('pg_order_access_folder_and_above')) {
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_access_account.php');
}

/**
 * The mail-merge fields of the action, as the profile form lists them.
 *
 * @return array field name => what it holds
 */
function pg_access_ending_field_meanings()
{
    return array(
        'access_product'  => lang('the name of the product that gave the access'),
        'access_last_day' => lang('the last day of the access'),
        'access_buy_url'  => lang('a link to buy the product again, empty when there is no way to buy it'),
        'access_name'     => lang('the customer\'s name'),
    );
}

/**
 * The mail-merge fields in the shape replace_variables() takes. Pure.
 *
 * @param array $values product, last_day, buy_url, name (text)
 * @return array
 */
function pg_access_ending_fields(array $values)
{
    $fields = array();

    foreach (array_keys(pg_access_ending_field_meanings()) as $name) {
        $fields[] = array(
            'name' => $name,
            'data' => (string) ($values[substr($name, strlen('access_'))] ?? ''),
            'type' => '',
        );
    }

    return $fields;
}

/**
 * When a profile's e-mail is due for an access: its length counted back from
 * the start of the last day by the calendar, so a clock change moves
 * nothing, then the next moment of its send time that is still within the
 * last day. Pure.
 *
 * @param mixed  $last_day aclfolder.expiration_date
 * @param int    $length   schedule_length, 0 for the last day itself
 * @param string $unit     'days' or 'hours'
 * @param string $time     schedule_time, 00:00:00 for any time
 * @return int 0 when the access never ends
 */
function pg_access_ending_moment($last_day, $length, $unit, $time)
{
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', (string) $last_day, $part) || !checkdate((int) $part[2], (int) $part[3], (int) $part[1])) {
        return 0;
    }

    $length = max(0, (int) $length);
    $moment = strtotime($last_day . ' 00:00:00');

    if ($length > 0) {
        $moment = strtotime('-' . $length . (($unit === 'hours') ? ' hours' : ' days'), $moment);
    }

    if (($moment === false) || ($moment <= 0)) {
        return 0;
    }

    if (((string) $time === '') || ((string) $time === '00:00:00')) {
        return $moment;
    }

    $timed = strtotime(date('Y-m-d', $moment) . ' ' . $time);

    if (($timed !== false) && ($timed < $moment)) {
        $timed = strtotime(date('Y-m-d', strtotime('+1 day', $moment)) . ' ' . $time);
    }

    return (($timed === false) || (date('Y-m-d', $timed) > (string) $last_day)) ? $moment : $timed;
}

/**
 * Whether an access is told of in this pass: its moment fell in (last, now],
 * its last day has not gone by, and it was sold before the moment (an order
 * that sold less than the notice said its last day itself). Pure.
 *
 * @param string $last_day aclfolder.expiration_date
 * @param int    $sold_at  when the last order that gave it was placed
 * @param array  $profile  schedule_length, schedule_unit, schedule_time
 * @param int    $last     the previous pass
 * @param int    $now
 * @return bool
 */
function pg_access_ending_due($last_day, $sold_at, array $profile, $last, $now)
{
    $moment = pg_access_ending_moment($last_day, $profile['schedule_length'], $profile['schedule_unit'], $profile['schedule_time']);

    return ($moment > 0)
        && ($moment > (int) $last)
        && ($moment <= (int) $now)
        && ((string) $last_day >= date('Y-m-d', (int) $now))
        && ((int) $sold_at <= $moment);
}

/**
 * The start of the window a pass reads: the pass before it, however long
 * ago, as an access that has ended meanwhile is not told anyway; a first
 * pass looks back one job tick. Pure.
 *
 * @param string $stored config_text access_ending_mails_at
 * @param int    $now
 * @return int
 */
function pg_access_ending_window_start($stored, $now)
{
    return ((string) $stored !== '') ? (int) $stored : (int) $now - 900;
}

/**
 * The accesses anybody is told the end of: view rights, of a customer whose
 * account is on and has an address, on a folder that is private.
 *
 * @return string FROM and the start of WHERE
 */
function pg_access_ending_told_sql()
{
    return "FROM aclfolder
        INNER JOIN user ON user.user_id = aclfolder.aclfolder_user
        INNER JOIN folder ON folder.folder_id = aclfolder.aclfolder_folder
        WHERE
            (aclfolder.aclfolder_rights = 1)
            AND (folder.folder_access_control_type = 'private')
            AND (user.user_role = 3)
            AND (user.user_email <> '')" . pg_user_enabled_sql('user');
}

/**
 * The last day of one such access as it is now.
 *
 * @param int $user_id
 * @param int $folder_id
 * @return string YYYY-MM-DD, 0000-00-00 without an end, '' when it is gone
 */
function pg_access_ending_last_day($user_id, $folder_id)
{
    return (string) db_value("SELECT aclfolder.expiration_date " . pg_access_ending_told_sql() . "
            AND (aclfolder.aclfolder_user = '" . (int) $user_id . "')
            AND (aclfolder.aclfolder_folder = '" . (int) $folder_id . "')");
}

/**
 * The accesses whose moment for a profile may have come
 * (pg_access_ending_told_sql()). The range is a day or two wider than the window; the
 * exact moment is pg_access_ending_due()'s.
 *
 * @param array $profile schedule_length, schedule_unit
 * @param int   $last
 * @param int   $now
 * @return array[] user_id, folder_id, folder_name, expiration_date
 */
function pg_access_ending_rows(array $profile, $last, $now)
{
    $length = '+' . max(0, (int) $profile['schedule_length']) . (($profile['schedule_unit'] === 'hours') ? ' hours' : ' days');
    $day = function ($from, $margin) use ($length) {
        $at = strtotime($length . ' ' . $margin, (int) $from);

        return (($at === false) || ((int) date('Y', $at) > 9999)) ? '9999-12-31' : date('Y-m-d', $at);
    };

    $rows = db_items(
        "SELECT
            aclfolder.aclfolder_user AS user_id,
            aclfolder.aclfolder_folder AS folder_id,
            folder.folder_name,
            aclfolder.expiration_date
        " . pg_access_ending_told_sql() . "
            AND (aclfolder.expiration_date >= '" . max(date('Y-m-d', (int) $now), $day($last, '-2 days')) . "')
            AND (aclfolder.expiration_date <= '" . $day($now, '+2 days') . "')
        ORDER BY aclfolder.expiration_date, aclfolder.aclfolder_user, aclfolder.aclfolder_folder");

    return is_array($rows) ? $rows : array();
}

/**
 * Whether the account opens the folder past the day anyway: an edit right,
 * or a view right without an end or with a later one, on it or on a folder
 * above it.
 *
 * @param int    $user_id
 * @param int    $folder_id
 * @param string $last_day
 * @return bool
 */
function pg_access_ending_held_longer($user_id, $folder_id, $last_day)
{
    return (int) db_value(
        "SELECT COUNT(*)
        FROM aclfolder
        WHERE
            (aclfolder_user = '" . (int) $user_id . "')
            AND (aclfolder_folder IN (" . implode(', ', array_map('intval', pg_order_access_folder_and_above((int) $folder_id))) . "))
            AND ((aclfolder_rights = 2)
                OR ((aclfolder_rights = 1) AND ((expiration_date = '0000-00-00') OR (expiration_date > '" . e((string) $last_day) . "'))))") > 0;
}

/**
 * The condition on products that open one of these folders. Pure.
 *
 * @param array $folder_ids the folder and every folder above it: a member
 *                          of a folder reaches what is inside it
 * @return string
 */
function pg_access_ending_grants_sql(array $folder_ids)
{
    return "(products.grant_private_access = '1') AND (products.private_folder IN (" . implode(', ', array_map('intval', $folder_ids)) . '))';
}

/**
 * The condition on subscriptions of one that goes on renewing what it sells,
 * for the folder's mail and the membership's: still charged, also while a
 * late payment is tried again, which has a mail of its own. The next charge
 * day is not asked: a skipped renewal says itself what it leaves open. Pure.
 *
 * @return string
 */
function pg_access_ending_subscription_runs_sql()
{
    return "(subscriptions.status IN ('active', 'past_due'))";
}

/**
 * Whether a subscription of the account goes on renewing the access: one of
 * a product that grants the folder or one above it, still charged, or a recurring profile
 * kept by the gateway.
 *
 * @param int $user_id
 * @param int $folder_id
 * @return bool
 */
function pg_access_ending_renewed_by_subscription($user_id, $folder_id)
{
    $grants = pg_access_ending_grants_sql(pg_order_access_folder_and_above((int) $folder_id));

    if (pg_subscriptions_ready() && ((int) db_value(
        "SELECT COUNT(*)
        FROM subscriptions
        INNER JOIN products ON products.id = subscriptions.product_id
        WHERE
            (subscriptions.user_id = '" . (int) $user_id . "')
            AND " . pg_access_ending_subscription_runs_sql() . "
            AND " . $grants) > 0)) {
        return true;
    }

    return (int) db_value(
        "SELECT COUNT(*)
        FROM order_items
        INNER JOIN orders ON orders.id = order_items.order_id
        INNER JOIN products ON products.id = order_items.product_id
        WHERE
            (orders.user_id = '" . (int) $user_id . "')
            AND (orders.status NOT IN ('incomplete', 'cancelled'))
            AND (order_items.recurring_profile_id <> '')
            AND (order_items.recurring_profile_enabled = '1')
            AND " . $grants) > 0;
}

/**
 * The condition that keeps the membership expiration warning from a member
 * whose membership a subscription goes on renewing. A renewal extends the
 * contact of the subscription's account and the others with its member number
 * (pg_order_complete_line_membership()), so the number is what is compared.
 * The member is not marked as warned: one who cancels in time is told. A
 * recurring profile kept by the gateway leaves nobody out. Pure.
 *
 * @param bool $ready pg_subscriptions_ready()
 * @return string SQL that starts with AND, for a query on contacts that asks
 *                for a member number; '' without the tables
 */
function pg_access_ending_membership_renewed_sql($ready)
{
    if (!$ready) {
        return '';
    }

    return "
                AND (contacts.member_id NOT IN (
                    SELECT renewed.member_id
                    FROM subscriptions
                    INNER JOIN products ON products.id = subscriptions.product_id
                    INNER JOIN user ON user.user_id = subscriptions.user_id
                    INNER JOIN contacts AS renewed ON renewed.id = user.user_contact
                    WHERE
                        " . pg_access_ending_subscription_runs_sql() . "
                        AND (products.membership_renewal > 0)
                        AND (renewed.member_id <> '')))";
}

/**
 * The newest line of the account's orders that gave the folder for a number
 * of days, with its product and its order. Null when no order did (a row a
 * member of staff gave), when everything was returned, or when a line gives
 * the folder without an end.
 *
 * @param int $user_id
 * @param int $folder_id
 * @return array|null order_id, order_number, order_date, legal_acceptance,
 *                    product_id, short_description and the product's sale columns
 */
function pg_access_ending_sale($user_id, $folder_id)
{
    $newest = null;

    foreach (pg_order_folder_access_bought_lines((int) $user_id, (int) $folder_id) as $line) {
        if ((int) $line['quantity'] <= 0) {
            continue;
        }

        if ((int) $line['private_days'] <= 0) {
            return null;
        }

        $newest = $line;
    }

    $sale = ($newest === null) ? null : db_item(
        "SELECT
            orders.order_number,
            orders.order_date,
            orders.legal_acceptance,
            order_items.product_id,
            " . pg_order_line_title_sql() . " AS short_description,
            products.enabled,
            products.selection_type,
            products.inventory,
            " . pg_stock_web_sql('products', 'public') . " AS inventory_quantity,
            products.backorder
        FROM order_items
        INNER JOIN orders ON orders.id = order_items.order_id
        INNER JOIN products ON products.id = order_items.product_id
        WHERE order_items.id = '" . (int) $newest['order_item_id'] . "'");

    return is_array($sale) && $sale ? array('order_id' => (int) $newest['order_id']) + $sale : null;
}

/**
 * Where the reader buys the access again: a link that puts the same product
 * into the cart while it is on sale, else what "Buy it again" leads to, ''
 * when there is neither. An account that still has a subscription to the
 * product (a paused one, which renews no access) gets the second: the cart
 * link signs nobody in, so nothing there could say that the order starts a
 * second subscription, as the order history does.
 *
 * @param array $sale      pg_access_ending_sale()
 * @param int   $user_id
 * @param int   $folder_id
 * @return string
 */
function pg_access_ending_buy_url(array $sale, $user_id, $folder_id)
{
    if (pg_customer_rhythm_product_available($sale) && !pg_subscription_running_names((int) $user_id, array((int) $sale['product_id']))) {
        $url = pg_customer_rhythm_link_url(array(array('product_id' => (int) $sale['product_id'], 'quantity' => 1)), time());

        if ($url !== '') {
            return $url;
        }
    }

    $again = pg_order_access_last_order((int) $user_id, "products.grant_private_access = '1' AND products.private_folder = '" . (int) $folder_id . "'");

    if ((string) $again[1] === '') {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/confirm_address.php');

    return URL_SCHEME . HOSTNAME_SETTING . pg_confirm_address_path((string) $again[1]);
}

/**
 * The language of the order an access was last bought with, '' for the
 * site's own.
 *
 * @param string|null $legal_acceptance orders.legal_acceptance
 * @return string
 */
function pg_access_ending_language($legal_acceptance)
{
    $legal = pg_order_legal_acceptance_read($legal_acceptance, '', 0, pg_tr_served_languages());

    return (string) $legal['language'];
}

/**
 * The mail-merge fields of an access as it stands now, in the language the
 * caller holds, and the account it goes to.
 *
 * @param int    $user_id
 * @param int    $folder_id
 * @param string $last_day aclfolder.expiration_date
 * @param array  $sale     pg_access_ending_sale()
 * @return array|null account, fields; null without an account or an address
 */
function pg_access_ending_content($user_id, $folder_id, $last_day, array $sale)
{
    $account = db_item(
        "SELECT user.user_id, user.user_email, user.user_contact, contacts.first_name, contacts.last_name
        FROM user
        LEFT JOIN contacts ON contacts.id = user.user_contact
        WHERE user.user_id = '" . (int) $user_id . "'");

    if (!is_array($account) || ((string) ($account['user_email'] ?? '') === '')) {
        return null;
    }

    return array('account' => $account, 'fields' => pg_access_ending_fields(array(
        'product'  => (string) pg_tr_data_text((string) $sale['short_description']),
        'last_day' => get_absolute_time(array('timestamp' => strtotime($last_day), 'type' => 'date', 'format' => 'plain_text')),
        'buy_url'  => pg_access_ending_buy_url($sale, $user_id, $folder_id),
        'name'     => trim((string) $account['first_name'] . ' ' . (string) $account['last_name']),
    )));
}

/**
 * The fields of a campaign still waiting, built again from the access as it
 * is now (includes/fn/campaign_present_text.php).
 *
 * @param int $order_id  email_campaigns.order_id, the order that sold it
 * @param int $folder_id email_campaigns.action_item_id
 * @return array|null null when the access or what sold it is gone
 */
function pg_access_ending_present_fields($order_id, $folder_id)
{
    $order = db_item("SELECT * FROM orders WHERE id = '" . (int) $order_id . "'");
    $user_id = is_array($order) && $order ? pg_order_rights_user_id($order) : 0;

    $last_day = ($user_id > 0) ? (string) db_value(
        "SELECT expiration_date FROM aclfolder
        WHERE (aclfolder_user = '" . (int) $user_id . "') AND (aclfolder_folder = '" . (int) $folder_id . "') AND (aclfolder_rights = 1)") : '';

    if (pg_access_ending_moment($last_day, 0, 'days', '') === 0) {
        return null;
    }

    $sale = pg_access_ending_sale($user_id, $folder_id);
    $content = ($sale === null) ? null : pg_access_ending_content($user_id, $folder_id, $last_day, $sale);

    return ($content === null) ? null : $content['fields'];
}

/**
 * The sale behind an access whose end is told of in this pass: due on the
 * schedule, still given by an order, and nothing goes on renewing it.
 *
 * @param array $row      pg_access_ending_rows() row
 * @param array $schedule schedule_length, schedule_unit, schedule_time
 * @param int   $last
 * @param int   $now
 * @return array|null pg_access_ending_sale(), null when nobody is told
 */
function pg_access_ending_told_sale(array $row, array $schedule, $last, $now)
{
    $user_id = (int) $row['user_id'];
    $folder_id = (int) $row['folder_id'];
    $last_day = (string) $row['expiration_date'];

    // Asked first without the sale, so the queries below are for few rows.
    if (!pg_access_ending_due($last_day, 0, $schedule, $last, $now)) {
        return null;
    }

    $sale = pg_access_ending_sale($user_id, $folder_id);

    return (
        ($sale === null)
        || !pg_access_ending_due($last_day, (int) $sale['order_date'], $schedule, $last, $now)
        || pg_access_ending_held_longer($user_id, $folder_id, $last_day)
        || pg_access_ending_renewed_by_subscription($user_id, $folder_id)
    ) ? null : $sale;
}

/**
 * The days before the last day the live flows start on, each number once
 * (pg_event_days_before()). With the Workspace off only a flow's own start
 * hears an event (pg_event_record()).
 *
 * @return int[] empty while none waits
 */
function pg_access_ending_flow_days()
{
    $workspace = defined('WORKSPACE_ENABLED') && WORKSPACE_ENABLED;

    if (
        (!$workspace && !(function_exists('pg_flows_enabled') && pg_flows_enabled()))
        || !pg_schema_has('ws_scheduled_actions')
        || (!$workspace && !pg_schema_has('ws_scheduled_actions', 'flow_id'))
    ) {
        return array();
    }

    $rows = db_items("SELECT rules FROM ws_scheduled_actions
        WHERE (status = 'active')" . ($workspace ? '' : ' AND (flow_id > 0)') . " AND (rules LIKE '%access.ending%')");
    $days = array();

    foreach (is_array($rows) ? $rows : array() as $row) {
        $rules = json_decode((string) $row['rules'], true);

        foreach (is_array($rules) ? $rules : array() as $rule) {
            if (is_array($rule) && (($rule['type'] ?? '') === 'event') && (($rule['event'] ?? '') === 'access.ending')) {
                $days[pg_event_days_before($rule['days_before'] ?? null)] = true;
            }
        }
    }

    $days = array_keys($days);
    sort($days);

    return $days;
}

/**
 * Tells the flows of one access, when it is due and nothing goes on renewing
 * it. The event carries ids and plain facts; the link to buy again is built
 * by the e-mail box as its mail goes.
 *
 * @param array $row  pg_access_ending_rows() row
 * @param int   $days the days before the last day
 * @param int   $last
 * @param int   $now
 * @return bool whether it was told
 */
function pg_access_ending_flow_tell(array $row, $days, $last, $now)
{
    $sale = pg_access_ending_told_sale($row, pg_access_ending_flow_schedule($days), $last, $now);

    if ($sale === null) {
        return false;
    }

    pg_event_record('access.ending', array(
        'user_id'      => (int) $row['user_id'],
        'folder_id'    => (int) $row['folder_id'],
        'folder_name'  => (string) $row['folder_name'],
        'last_day'     => (string) $row['expiration_date'],
        'days_before'  => (int) $days,
        'order_id'     => (int) $sale['order_id'],
        'order_number' => pg_event_number($sale['order_number'] ?? ''),
        '_key'         => (int) $row['user_id'] . ':' . (int) $row['folder_id'] . ':' . $row['expiration_date'] . ':' . (int) $days,
    ));

    return true;
}

/**
 * The days of a flow's start as a profile's schedule: at any time. Pure.
 *
 * @param int $days
 * @return array schedule_length, schedule_unit, schedule_time
 */
function pg_access_ending_flow_schedule($days)
{
    return array('schedule_length' => (int) $days, 'schedule_unit' => 'days', 'schedule_time' => '00:00:00');
}

/**
 * Makes the campaign of one access for one profile, when it is due and
 * nothing goes on renewing it.
 *
 * @param array $row     pg_access_ending_rows() row
 * @param array $profile id, schedule_length, schedule_unit, schedule_time
 * @param int   $last
 * @param int   $now
 * @return bool whether the campaign was asked for
 */
function pg_access_ending_mail_send(array $row, array $profile, $last, $now)
{
    $user_id = (int) $row['user_id'];
    $folder_id = (int) $row['folder_id'];
    $last_day = (string) $row['expiration_date'];
    $sale = pg_access_ending_told_sale($row, $profile, $last, $now);

    if ($sale === null) {
        return false;
    }

    if ((pg_access_ending_language($sale['legal_acceptance']) !== '') && !defined('FRONTEND_LANGUAGE')) {
        // The page renderer reads translations only where the constant is
        // there, as in pg_campaign_present_text(); the language itself is
        // the one held below.
        define('FRONTEND_LANGUAGE', '');
    }

    return pg_order_mail_lang($sale, function () use ($user_id, $folder_id, $last_day, $sale, $profile) {
        $content = pg_access_ending_content($user_id, $folder_id, $last_day, $sale);

        if ($content === null) {
            return false;
        }

        create_auto_email_campaigns(array(
            'action'           => 'access_ending',
            'action_item_id'   => 0,
            'due_profile_id'   => (int) $profile['id'],
            'campaign_item_id' => $folder_id,
            'order_id'         => (int) $sale['order_id'],
            'contact_id'       => (int) $content['account']['user_contact'],
            'email_address'    => (string) $content['account']['user_email'],
            'fields'           => $content['fields'],
        ));

        return true;
    });
}

/**
 * The general job's pass. The pass time is written before anything is sent,
 * and only while it still holds the time this pass read: a pass that dies
 * loses its notices rather than sending them twice, and of two overlapping
 * runs one sends. It moves with no profile enabled too, so a profile made
 * later starts from its own day. While maintenance holds or the shop is off
 * the pass waits and the time stands (pg_cron_waits()).
 *
 * @param int $now
 * @return int campaigns asked for
 */
function pg_access_ending_mails_run($now)
{
    $now = (int) $now;
    $sent = 0;

    if (pg_cron_waits('access_ending_notice')) {
        return 0;
    }

    $stored = pg_config_text('access_ending_mails_at');
    $last = pg_access_ending_window_start($stored, $now);

    if (!pg_config_text_claim('access_ending_mails_at', $stored, (string) $now)) {
        return 0;
    }

    $profiles = db_items(
        "SELECT id, schedule_length, schedule_unit, schedule_time
        FROM email_campaign_profiles
        WHERE (enabled = '1') AND (action = 'access_ending')
        ORDER BY name, id");

    foreach (is_array($profiles) ? $profiles : array() as $profile) {
        foreach (pg_access_ending_rows($profile, $last, $now) as $row) {
            try {
                if (pg_access_ending_mail_send($row, $profile, $last, $now)) {
                    $sent++;
                }
            } catch (\Throwable $exception) {
                log_activity(pg_log_lang(array(
                    'string' => 'The access ends soon mail of user {var:1} for folder {var:2} could not be prepared: {var:3}',
                    'vars'   => array((int) $row['user_id'], (int) $row['folder_id'], $exception->getMessage()),
                )), 'UNKNOWN');
            }
        }
    }

    foreach (pg_access_ending_flow_days() as $days) {
        foreach (pg_access_ending_rows(pg_access_ending_flow_schedule($days), $last, $now) as $row) {
            try {
                pg_access_ending_flow_tell($row, $days, $last, $now);
            } catch (\Throwable $exception) {
                log_activity(pg_log_lang(array(
                    'string' => 'The flows waiting for the end of access could not be told of user {var:1} and folder {var:2}: {var:3}',
                    'vars'   => array((int) $row['user_id'], (int) $row['folder_id'], $exception->getMessage()),
                )), 'UNKNOWN');
            }
        }
    }

    return $sent;
}

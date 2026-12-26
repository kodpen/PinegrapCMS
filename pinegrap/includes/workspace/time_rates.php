<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the stored rates of an hour (ws_time_rates): a person's own, a
 * customer's and a channel's, the last two for everyone or for one person.
 * The most specific one fills the draft of an invoice made from hours
 * (task_time_rates.php); the form stays open to change, and a rate changed
 * later touches no draft. A rate is read in the currency of the bill alone,
 * never converted. A rate of 0 is a rate, work that is not charged.
 *
 * Whoever may write in the ERP reads and writes them; a person reads their
 * own (ws_time_rate_card()). No API route or tool gives one.
 *
 * Loaded by the screens that type or use a rate, not with the module.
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
 * May this person read and write everybody's rates? The ERP is on and they
 * may write in it: Manager and above, or the ERP right without the
 * accountant's read-only one. Pure but for the ERP switch.
 *
 * @param array $user role, manage_erp, manage_erp_readonly, as validate_user() has them
 * @return bool
 */
function ws_time_rates_may($user)
{
    if (!defined('ERP_ENABLED') || !ERP_ENABLED) {
        return false;
    }

    return ((int) ($user['role'] ?? 3) < 3) || (!empty($user['manage_erp']) && empty($user['manage_erp_readonly']));
}

/**
 * Has the site the table, with the ERP that bills by it and the Workspace
 * that keeps the hours?
 *
 * @return bool
 */
function ws_time_rates_ready()
{
    return defined('ERP_ENABLED') && ERP_ENABLED && ws_enabled() && pg_schema_has('ws_time_rates');
}

/**
 * The rate of an hour: the first there is of the person's on the channel,
 * everyone's on the channel, the person's for the customer, everyone's for
 * the customer, the person's own, in this currency only. Pure.
 *
 * @param array  $rows       ws_time_rates rows
 * @param int    $user_id    0 for the rate everyone has
 * @param int    $account_id the customer's current account, 0 for none
 * @param int    $channel_id 0 for none
 * @param string $currency   the bill's
 * @return array|null rate (minor units), from (channel_person, channel,
 *                    account_person, account, person); null when there is none
 */
function ws_time_rate_pick($rows, $user_id, $account_id, $channel_id, $currency)
{
    $stored = array();

    foreach ($rows as $row) {
        if (strtoupper((string) $row['currency']) === strtoupper((string) $currency)) {
            $stored[(int) $row['user_id'] . ':' . (int) $row['erp_account_id'] . ':' . (int) $row['channel_id']] = (int) $row['rate'];
        }
    }

    $user_id = (int) $user_id;
    $account_id = (int) $account_id;
    $channel_id = (int) $channel_id;
    $places = array(
        'channel_person' => array($user_id, 0, $channel_id, $user_id && $channel_id),
        'channel'        => array(0, 0, $channel_id, $channel_id),
        'account_person' => array($user_id, $account_id, 0, $user_id && $account_id),
        'account'        => array(0, $account_id, 0, $account_id),
        'person'         => array($user_id, 0, 0, $user_id),
    );

    foreach ($places as $from => $place) {
        $key = $place[0] . ':' . $place[1] . ':' . $place[2];

        if ($place[3] && isset($stored[$key])) {
            return array('rate' => $stored[$key], 'from' => $from);
        }
    }

    return null;
}

/**
 * ws_time_rate_pick() for several people, read together. What bills an hour
 * asks this and nothing else.
 *
 * @param int[]  $user_ids   0 for the rate everyone has
 * @param int    $account_id
 * @param int    $channel_id
 * @param string $currency
 * @return array user id => ws_time_rate_pick()
 */
function ws_time_rates_for($user_ids, $account_id, $channel_id, $currency)
{
    $ids = array_values(array_unique(array_map('intval', $user_ids)));
    $rows = array();

    if ($ids && pg_schema_has('ws_time_rates')) {
        $rows = (array) db_items("SELECT user_id, erp_account_id, channel_id, rate, currency FROM ws_time_rates
            WHERE currency = '" . e((string) $currency) . "'
                AND user_id IN (0, " . implode(', ', $ids) . ")
                AND erp_account_id IN (0, " . (int) $account_id . ")
                AND channel_id IN (0, " . (int) $channel_id . ")");
    }

    $out = array();

    foreach ($ids as $id) {
        $out[$id] = ws_time_rate_pick($rows, $id, $account_id, $channel_id, $currency);
    }

    return $out;
}

/**
 * Where a filled rate came from, in words.
 *
 * @param string $from ws_time_rate_pick()
 * @return string
 */
function ws_time_rate_source($from)
{
    $words = array(
        'channel_person' => lang('Filled from: their rate in this channel'),
        'channel'        => lang('Filled from: this channel\'s rate for everyone'),
        'account_person' => lang('Filled from: their rate for this customer'),
        'account'        => lang('Filled from: this customer\'s rate for everyone'),
        'person'         => lang('Filled from: their own rate'),
    );

    return $words[(string) $from] ?? '';
}

/**
 * A rate as it was typed. Pure but for lang().
 *
 * @param mixed  $typed
 * @param string $currency
 * @return array ok, error, rate (minor units; null for an empty box)
 */
function ws_time_rate_typed($typed, $currency)
{
    $typed = is_scalar($typed) ? trim((string) $typed) : '';

    if ($typed === '') {
        return array('ok' => true, 'error' => '', 'rate' => null);
    }

    $rate = erp_kurus($typed, $currency);
    $error = '';

    // erp_kurus() answers 0 for words too: a zero is written with zeros.
    if (($rate < 0) || (($rate === 0) && !preg_match('/^[0.,\s]*0[0.,\s]*$/', $typed) && (erp_price_decimals_refusal('', $typed, $currency) === ''))) {
        $error = lang('Write the hourly rate.');
    } elseif (($refusal = erp_price_decimals_refusal(lang('Hourly rate'), $typed, $currency)) !== '') {
        $error = $refusal;
    } elseif (!erp_line_amount_fits($rate, 1)) {
        $error = lang('The hourly rate is too large.');
    }

    return array('ok' => ($error === ''), 'error' => $error, 'rate' => ($error === '') ? $rate : null);
}

/**
 * The rates typed on one card, by person; everyone's is 0.
 *
 * @param string $place    user_id, erp_account_id or channel_id
 * @param int    $id
 * @param string $currency
 * @return array user id => minor units
 */
function ws_time_rates_of($place, $id, $currency)
{
    $rates = array();

    if (((int) $id <= 0) || !pg_schema_has('ws_time_rates')) {
        return $rates;
    }

    foreach ((array) db_items("SELECT user_id, rate FROM ws_time_rates
        WHERE currency = '" . e((string) $currency) . "' AND " . ws_time_rates_place_sql($place, $id) . " ORDER BY user_id") as $row) {
        $rates[(int) $row['user_id']] = (int) $row['rate'];
    }

    return $rates;
}

/**
 * The rows typed on one card. Pure.
 *
 * @param string $place user_id, erp_account_id or channel_id
 * @param int    $id
 * @return string SQL condition
 */
function ws_time_rates_place_sql($place, $id)
{
    $parts = array();

    foreach (array('erp_account_id', 'channel_id') as $column) {
        $parts[] = $column . " = '" . (($place === $column) ? (int) $id : 0) . "'";
    }

    if ($place === 'user_id') {
        $parts[] = "user_id = '" . (int) $id . "'";
    }

    return implode(' AND ', $parts);
}

/**
 * Keeps the rates typed on one card. A box nobody changed ($was) is left as
 * it is stored now; an empty one takes the rate away. All boxes are read
 * before the first is written. The Site Log line names the place and no
 * figure, as others read the log.
 *
 * @param string $place     user_id, erp_account_id or channel_id
 * @param int    $id
 * @param array  $typed     user id (0 for everyone) => as typed
 * @param array  $was       user id => what the box held when it was drawn
 * @param string $currency
 * @param int    $editor_id
 * @return array ok, error, field (the user id of the refused box, null for none), changed
 */
function ws_time_rates_save($place, $id, $typed, $was, $currency, $editor_id)
{
    $id = (int) $id;
    $changes = array();
    $stored = null;
    $refused = function ($error, $field) {
        return array('ok' => false, 'error' => $error, 'field' => $field, 'changed' => 0);
    };

    if (($id <= 0) || !in_array($place, array('user_id', 'erp_account_id', 'channel_id'), true) || !pg_schema_has('ws_time_rates')) {
        return $refused(lang('The hourly rates could not be saved.'), null);
    }

    foreach (is_array($typed) ? $typed : array() as $user_id => $text) {
        $user_id = (int) $user_id;
        $text = is_scalar($text) ? trim((string) $text) : '';
        $before = is_scalar($was[$user_id] ?? null) ? trim((string) $was[$user_id]) : '';

        if (($text === $before) || ($user_id < 0) || (($place === 'user_id') && ($user_id !== $id))) {
            continue;
        }

        $read = ws_time_rate_typed($text, $currency);

        if (!$read['ok']) {
            return $refused($read['error'], $user_id);
        }

        // Somebody who left the team keeps the box they have.
        if (($read['rate'] !== null) && ($user_id > 0) && !ws_is_team_member($user_id)
            && !array_key_exists($user_id, $stored = $stored ?? ws_time_rates_of($place, $id, $currency))) {
            return $refused(lang('That person could not be found.'), $user_id);
        }

        $changes[$user_id] = $read['rate'];
    }

    foreach ($changes as $user_id => $rate) {
        if ($rate === null) {
            db("DELETE FROM ws_time_rates WHERE currency = '" . e((string) $currency) . "' AND user_id = '" . $user_id . "' AND " . ws_time_rates_place_sql($place, $id));
            continue;
        }

        db("INSERT INTO ws_time_rates (user_id, erp_account_id, channel_id, rate, currency, updated_at, updated_by)
            VALUES ('" . $user_id . "', '" . (($place === 'erp_account_id') ? $id : 0) . "', '" . (($place === 'channel_id') ? $id : 0) . "', '" . (int) $rate . "',
                '" . e((string) $currency) . "', '" . time() . "', '" . (int) $editor_id . "')
            ON DUPLICATE KEY UPDATE rate = VALUES(rate), updated_at = VALUES(updated_at), updated_by = VALUES(updated_by)");
    }

    if ($changes) {
        $lines = array(
            'user_id'        => 'hourly rate of user #{var:1} was changed',
            'erp_account_id' => 'hourly rates of erp account #{var:1} were changed',
            'channel_id'     => 'hourly rates of channel #{var:1} were changed',
        );
        log_activity(lang(array('string' => $lines[$place], 'vars' => $id)), $_SESSION['sessionusername'] ?? '');
    }

    return array('ok' => true, 'error' => '', 'field' => null, 'changed' => count($changes));
}

/**
 * The rates typed on one card in another currency than the site's: kept
 * after the base currency moved, they fill nothing.
 *
 * @param string $place    user_id, erp_account_id or channel_id
 * @param int    $id
 * @param string $currency the base currency
 * @return array text (one line, '' for none), currencies (their codes)
 */
function ws_time_rates_other($place, $id, $currency)
{
    $rows = (((int) $id > 0) && pg_schema_has('ws_time_rates')) ? (array) db_items("SELECT user_id, rate, currency FROM ws_time_rates
        WHERE currency <> '" . e((string) $currency) . "' AND " . ws_time_rates_place_sql($place, $id) . " ORDER BY currency, user_id") : array();
    $people = ($rows && ($place !== 'user_id')) ? ws_people(array_filter(array_map('intval', array_column($rows, 'user_id')))) : array();

    return ws_time_rates_other_line($rows, $people, $place === 'user_id');
}

/**
 * The line of ws_time_rates_other(). Pure but for lang().
 *
 * @param array $rows   user_id, rate, currency
 * @param array $people user id => brief
 * @param bool  $own    one person's own rates: nobody is named
 * @return array text, currencies
 */
function ws_time_rates_other_line($rows, $people, $own)
{
    $parts = array();

    foreach ($rows as $row) {
        $figure = erp_money_input((int) $row['rate'], (string) $row['currency']) . ' ' . $row['currency'];
        $name = ((int) $row['user_id'] === 0) ? lang('Everyone') : (string) ($people[(int) $row['user_id']]['name'] ?? '');
        $parts[] = ($own || ($name === '')) ? $figure : $name . ' ' . $figure;
    }

    return array(
        'text'       => $parts ? lang(array('string' => 'Kept in another currency, not used: {var:1}', 'vars' => implode('; ', $parts))) : '',
        'currencies' => array_values(array_unique(array_column($rows, 'currency'))),
    );
}

/**
 * Takes away the rates of ws_time_rates_other(), of the currencies the card
 * showed alone: one that is the base currency by now is left.
 *
 * @param string $place
 * @param int    $id
 * @param mixed  $shown     currency codes, a list or with commas
 * @param string $currency  the base currency
 * @param int    $editor_id
 * @return void
 */
function ws_time_rates_other_delete($place, $id, $shown, $currency, $editor_id)
{
    $shown = is_array($shown) ? $shown : explode(',', is_scalar($shown) ? (string) $shown : '');

    foreach (array_diff(array_map('strtoupper', array_filter($shown, 'is_string')), array((string) $currency, '')) as $other) {
        $people = array_keys(ws_time_rates_of($place, $id, $other));

        ws_time_rates_save($place, $id, array_fill_keys($people, ''), array_fill_keys($people, '-'), $other, $editor_id);
    }
}

/**
 * The rates of a customer account or a channel that is deleted go with it.
 * A deleted account's go by pg_user_doors_close_queries().
 *
 * @param string $place erp_account_id or channel_id
 * @param int    $id
 * @return void
 */
function ws_time_rates_forget($place, $id)
{
    if (((int) $id > 0) && in_array($place, array('erp_account_id', 'channel_id'), true) && pg_schema_has('ws_time_rates')) {
        db("DELETE FROM ws_time_rates WHERE " . $place . " = '" . (int) $id . "'");
    }
}

/**
 * The line of a person's own rate on their card in a channel: for whoever
 * may write rates, and for the person themselves once there is one.
 *
 * @param array $user      validate_user()
 * @param int   $person_id
 * @return array|null text ('' for none), value (as a box holds it), currency, can_edit; null for no line
 */
function ws_time_rate_card($user, $person_id)
{
    $may = ws_time_rates_may($user);

    if (!ws_time_rates_ready() || (!$may && ((int) ($user['id'] ?? 0) !== (int) $person_id))) {
        return null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');

    $currency = erp_base_currency();
    $rate = ws_time_rates_of('user_id', $person_id, $currency)[(int) $person_id] ?? null;

    if (!$may && ($rate === null)) {
        return null;
    }

    return array(
        'text'     => ($rate === null) ? '' : erp_money_out_currency($rate, $currency),
        'value'    => ($rate === null) ? '' : erp_money_input($rate, $currency),
        'currency' => $currency,
        'can_edit' => $may,
    );
}

/**
 * Answers ws_time_rates (a channel's rates, for its form) and
 * ws_time_rates_save (a channel's, or with person_id that person's own).
 *
 * @param array $viewer
 * @param array $user    validate_user()
 * @param array $request channel_id or person_id; rates and was (user id => as typed), or
 *                       other (currency codes): the rates kept in them are deleted
 * @param bool  $save
 * @return array a panel action's answer
 */
function ws_time_rates_answer($viewer, $user, $request, $save)
{
    if (!ws_time_rates_ready() || !ws_time_rates_may($user)) {
        return ws_action_error(lang('Access denied.'));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');

    $person_id = (int) ($request['person_id'] ?? 0);
    $currency = erp_base_currency();
    $list = function ($value) {
        return is_array($value) ? $value : (array) json_decode(is_scalar($value) ? (string) $value : '', true);
    };

    if ($person_id > 0) {
        $place = 'user_id';
        $id = $person_id;
    } else {
        $channel = ws_action_channel($viewer, $request);

        if (!is_array($channel)) {
            return ws_action_error($channel);
        }

        $place = 'channel_id';
        $id = (int) $channel['id'];
    }

    if ($save && !empty($request['other'])) {
        ws_time_rates_other_delete($place, $id, $request['other'], $currency, (int) $viewer['id']);
    } elseif ($save) {
        $saved = ws_time_rates_save($place, $id, $list($request['rates'] ?? null), $list($request['was'] ?? null), $currency, (int) $viewer['id']);

        if (!$saved['ok']) {
            return ws_action_error($saved['error'], ($saved['field'] === null) ? '' : 'rates[' . $saved['field'] . ']');
        }
    }

    return ws_action_ok(($place === 'user_id')
        ? array('rate' => ws_time_rate_card($user, $person_id))
        : array('rates' => ws_time_rates_boxes($place, $id, $currency), 'currency' => $currency, 'other' => ws_time_rates_other($place, $id, $currency)));
}

/**
 * The boxes of a customer's or a channel's rates: everyone's first, then
 * the people who have one, by name.
 *
 * @param string $place erp_account_id or channel_id
 * @param int    $id
 * @param string $currency
 * @return array list of id, name ('' for everyone), value
 */
function ws_time_rates_boxes($place, $id, $currency)
{
    $rates = ws_time_rates_of($place, $id, $currency);
    $people = ws_people(array_filter(array_keys($rates)));
    $boxes = array();

    foreach ($rates as $user_id => $rate) {
        if ($user_id > 0) {
            $boxes[] = array('id' => $user_id, 'name' => (string) ($people[$user_id]['name'] ?? ''), 'value' => erp_money_input($rate, $currency));
        }
    }

    usort($boxes, function ($a, $b) {
        return strcasecmp($a['name'], $b['name']) ?: ($a['id'] - $b['id']);
    });

    array_unshift($boxes, array('id' => 0, 'name' => '', 'value' => isset($rates[0]) ? erp_money_input($rates[0], $currency) : ''));

    return $boxes;
}

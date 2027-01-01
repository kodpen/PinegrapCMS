<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a customer's subscription moved on an assistant's proposal: its
 * next delivery skipped, that skip taken back, the subscription paused,
 * resumed or cancelled at the end of its period. The kind subscription of
 * ws_change_types(), joined through ws_ai_store_kinds(). One move a change,
 * as the Subscriptions screen makes it and through the same function
 * (pg_subscription_operator_action()), so the rules, the history, the mail
 * and the webhooks are the screen's; the history names the person who
 * applied it.
 *
 * Each move is about the customer's money and has no way back that is
 * certain, so a person is asked every time. A skip and its take back name
 * the day they are about: a charge made since the proposal leaves another
 * day next, and the change is refused.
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
 * The moves by the word the field takes, as the Subscriptions screen names
 * them. Pure but for lang().
 *
 * @return string[] move => label
 */
function ws_subscription_moves()
{
    return array(
        'skip'   => lang('Skip next delivery'),
        'unskip' => lang('Take back the skip'),
        'pause'  => lang('Pause'),
        'resume' => lang('Resume'),
        'cancel' => lang('Cancel at the end of the period'),
        'change' => lang('Change product or quantity'),
    );
}

/**
 * The kind as ws_change_types() holds it.
 *
 * @param array $scope read, write (ws_ai_store_scopes())
 * @return array
 */
function ws_subscription_kind($scope)
{
    return array(
        'label'      => lang('Subscription'),
        'area'       => 'orders', 'hint' => 'skip, pause, change, cancel',
        'words'      => array('abonel', 'subscription'),
        'right'      => 'ecommerce',
        'tag'        => '',
        'scope'      => $scope['read'],
        'table'      => 'subscriptions',
        'actions'    => array('update'),
        'names'      => array(),
        'fields'     => array(
            'move' => array('enum', array_keys(ws_subscription_moves()), lang('Action'), ''),
            'date' => array('date', 0, lang('Delivery of'), ''),
            'product_id' => array('int', array(1, 2147483647), lang('Product'), ''),
            'quantity' => array('int', array(1, 999), lang('Quantity'), ''),
            'amount'   => array('text', 40, lang('New amount'), ''),
        ),
        'tier3'      => array('move', 'date', 'product_id', 'quantity', 'amount'),
        'ask_always' => true,
        'guide'      => 'One move of a customer\'s subscription. move skip leaves out the next delivery: nothing is charged or sent for it and the next charge is one period later; unskip takes that back while its day is ahead. Both need date: for skip the day of next_charge_at in the site\'s time zone, for unskip skipped_date. pause (nothing is charged until resume), resume and cancel (at the end of the paid period, for good) take no date. Find the id with search_records (type subscription): its actions are the moves it takes now. One delivery can be skipped at a time; for a longer break propose pause. change puts another product (product_id), another quantity or both on it from the next charge on, and names amount, the new amount with its currency: propose it once without amount and the refusal says the amount. A higher one is told to the customer two weeks ahead, the goods go at once',
    );
}

/**
 * The subscription as the moves' rules read it, fresh from the database.
 *
 * @param int $id
 * @return array|null
 */
function ws_subscription_row($id)
{
    if (((int) $id <= 0) || !pg_subscriptions_ready()) {
        return null;
    }

    $row = db_item(pg_subscription_with_skip_facts_sql((int) $id));

    return (is_array($row) && !empty($row['id'])) ? $row : null;
}

/**
 * Why a move is not made on a subscription now: the screen's own rules, and
 * for a skip or its take back the day it names. Pure but for lang() and
 * the clock.
 *
 * @param array|null $row    ws_subscription_row()
 * @param array      $values move, date, product_id, quantity, amount
 * @return string '' when it may
 */
function ws_subscription_refusal($row, $values)
{
    $move = (string) ($values['move'] ?? '');
    $date = (string) ($values['date'] ?? '');

    if (!isset(ws_subscription_moves()[$move])) {
        return lang(array('string' => '{var:1} must be one of: {var:2}', 'vars' => array('move', implode(', ', array_keys(ws_subscription_moves())))));
    }

    if ($move === 'change') {
        return ($date !== '') ? lang(array('string' => '{var:1} is not read by the action {var:2}.', 'vars' => array('date', $move))) : ws_subscription_change_plan($row, $values)['refusal'];
    }

    foreach (array('product_id', 'quantity', 'amount') as $name) {
        if ((string) ($values[$name] ?? '') !== '') {
            return lang(array('string' => '{var:1} is not read by the action {var:2}.', 'vars' => array($name, $move)));
        }
    }

    $dated = in_array($move, array('skip', 'unskip'), true);

    if (!$dated && ($date !== '')) {
        return lang(array('string' => '{var:1} is not read by the action {var:2}.', 'vars' => array('date', $move)));
    }

    $refusal = pg_subscription_operator_refusal($row, $move);

    if (($refusal !== '') || !$dated || pg_subscription_skip_shown_fits($row, $move, $date)) {
        return $refusal;
    }

    $day = pg_subscription_skip_shown_day($row, $move);

    return ($move === 'skip')
        ? lang(array('string' => 'The next delivery of this subscription is the one of {var:1}. A skip names that day.', 'vars' => $day))
        : lang(array('string' => 'The delivery skipped is the one of {var:1}. Taking the skip back names that day.', 'vars' => $day));
}

/**
 * A change of the goods checked and priced (pg_subscription_change_shop_plan()),
 * and why it is not made. The amount is part of what the person agrees to: a
 * proposal without it, or with one that has moved since, is told the one it is.
 *
 * @param array|null $row    ws_subscription_row()
 * @param array      $values product_id, quantity, amount
 * @return array refusal ('' when it may) and plan
 */
function ws_subscription_change_plan($row, $values)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_change_shop.php');

    if (!is_array($row)) {
        return array('refusal' => lang('The subscription was not found.'), 'plan' => null);
    }

    $product = (int) ($values['product_id'] ?? 0);
    $quantity = (int) ($values['quantity'] ?? 0);

    if (($product <= 0) && ($quantity <= 0)) {
        return array('refusal' => lang('A change names the product, the quantity or both.'), 'plan' => null);
    }

    $plan = pg_subscription_change_shop_plan((int) $row['id'], $product, $quantity);

    if ($plan['result'] !== '') {
        $text = ($plan['result'] === 'same') ? pg_subscription_change_refusal_text('same') : implode(' ', $plan['errors']);

        return array('refusal' => $text . (($plan['result'] === 'answers') ? ' ' . lang('The answers of the product\'s form are given on the Subscriptions screen.') : ''), 'plan' => $plan);
    }

    $amount = ws_subscription_change_amount($plan['effect']['amount'], $plan['row']['currency']);

    return array(
        'refusal' => (trim((string) ($values['amount'] ?? '')) === $amount) ? '' : lang(array('string' => 'With this change a charge is {var:1}. The change names that amount.', 'vars' => array($amount))),
        'plan'    => $plan,
    );
}

/**
 * A mark of what a subscription renews, at what amount and what its customer
 * was told, for a proposed change of the goods: with another one now, the
 * card was looked at before something else changed.
 *
 * @param int $id
 * @return string '' for one that is gone
 */
function ws_subscription_change_mark($id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_change_shop.php');

    $row = (((int) $id > 0) && pg_subscriptions_ready() && pg_subscription_line_ready()) ? call_user_func(pg_subscription_change_io()['read'], (int) $id) : null;

    return is_array($row) ? pg_subscription_change_state($row) : '';
}

/**
 * An amount as a change of a subscription names it: "81.16 USD". Pure.
 *
 * @param int    $amount   minor units
 * @param string $currency
 * @return string
 */
function ws_subscription_change_amount($amount, $currency)
{
    return trim(number_format((int) $amount / 100, 2, '.', '') . ' ' . $currency);
}

/**
 * What the press does, for the card of a move still waiting: the sentences
 * the Subscriptions screen asks with. '' once the subscription does not take
 * the move any more, as the press says why.
 *
 * @param array|null $row    ws_subscription_row()
 * @param array      $values move, date, product_id, quantity, amount
 * @return string
 */
function ws_subscription_warning($row, $values)
{
    if (ws_subscription_refusal($row, $values) !== '') {
        return '';
    }

    $date = function ($time) {
        return get_absolute_time(array('timestamp' => $time, 'type' => 'date', 'format' => 'plain_text'));
    };

    switch ((string) $values['move']) {
        case 'change':
            $plan = ws_subscription_change_plan($row, $values)['plan'];
            $goods = $plan['quantity'] . ' × ' . pg_product_store_name($plan['product']['short_description'], $plan['product']['name']);

            require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_skip_ends.php');

            return implode(' ', array_filter(array_merge(pg_subscription_change_shop_words($plan['row'], $plan['effect'], $goods), array(
                pg_subscription_change_ends_text($plan['row'], (int) $plan['product']['id']),
                pg_subscription_change_shop_mail_text($plan['effect']['from'] > 0),
            )), 'strlen'));

        case 'skip':
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_skip_ends.php');

            return pg_subscription_skip_shop_question($row, $date);

        case 'unskip':
            return pg_subscription_skip_back_shop_question($row, $date);

        case 'pause':
            return lang('Nothing is charged until the subscription is resumed. The customer is not e-mailed.');

        case 'resume':
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_skip_ends.php');

            return pg_subscription_resume_shop_question($row, $date);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_change_shop.php');

    return pg_subscription_cancel_shop_question($row);
}

/**
 * A subscription as its card names it: its product and its number.
 *
 * @param int $id
 * @return string
 */
function ws_subscription_label($id)
{
    $product = trim((string) db_value("SELECT " . pg_subscription_product_name_sql() . "
        FROM subscriptions AS s
        LEFT JOIN order_items AS oi ON oi.id = s.order_item_id
        LEFT JOIN products AS p ON p.id = s.product_id
        WHERE s.id = '" . (int) $id . "'"));

    return trim(mb_substr($product, 0, 120) . ' #' . (int) $id);
}

/**
 * The product a change puts in a subscription's place, as its card names it.
 *
 * @param int $id
 * @return string its number for one that is gone
 */
function ws_subscription_product_name($id)
{
    $product = db_item("SELECT name, short_description FROM products WHERE id = '" . (int) $id . "'");
    $name = is_array($product) ? trim(pg_product_store_name($product['short_description'], $product['name'])) : '';

    return ($name !== '') ? $name : '#' . (int) $id;
}

/**
 * Makes the move as the person who applies the change. The day the proposal
 * named goes with it, so the check and the write mean the same delivery.
 *
 * @param array      $viewer
 * @param string     $action
 * @param array|null $record
 * @param array      $values move, date, product_id, quantity, amount
 * @return array ok, error, id
 */
function ws_change_write_subscription($viewer, $action, $record, $values)
{
    $id = is_array($record) ? (int) $record['id'] : 0;
    $move = (string) ($values['move'] ?? '');
    $refusal = ($action === 'update') ? ws_subscription_refusal(ws_subscription_row($id), (array) $values) : lang('Invalid request.');

    if ($refusal !== '') {
        return array('ok' => false, 'error' => $refusal, 'id' => $id);
    }

    // The history names the person by their username, as the screen's does;
    // a Workspace viewer carries none.
    $user = array('id' => (int) $viewer['id'], 'username' => (string) db_value("SELECT user_username FROM user WHERE user_id = '" . (int) $viewer['id'] . "'"));

    if ($move === 'change') {
        // The plan the write goes by is checked itself: the one of the check
        // above may be older.
        $asked = ws_subscription_change_plan(array('id' => $id), (array) $values);

        if ($asked['refusal'] !== '') {
            return array('ok' => false, 'error' => $asked['refusal'], 'id' => $id);
        }

        $saved = pg_subscription_change_posted(null, $id, $asked['plan']['post'], pg_subscription_operator_detail($user));
        $done = array('result' => $saved['result'], 'reason' => implode(' ', $saved['errors']));
    } else {
        $done = pg_subscription_operator_action($user, $id, $move, null, (string) ($values['date'] ?? ''));
    }

    if ($done['result'] !== 'done') {
        return array('ok' => false, 'error' => (string) $done['reason'], 'id' => $id);
    }

    ws_change_log(lang(array('string' => 'Subscription {var:1} was moved in the Workspace: {var:2}', 'vars' => array('#' . $id, ws_subscription_moves()[$move]))));

    return array('ok' => true, 'error' => '', 'id' => $id);
}

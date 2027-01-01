<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Reward points turned into store credit (2026.11.0).
 *
 * Two settings, each a config_text row so the config row keeps its room:
 * credit_points_per_unit (how many points make one unit of money, '' = off)
 * and credit_points_smallest (the smallest credit a conversion may give, in
 * minor units). A customer converts from My Account: the points leave
 * user.user_reward_points in one guarded UPDATE, then a card of kind
 * 'points' is issued through pg_credit_issue(). The reward goal is not
 * touched: it still fires on the order that crosses it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** Highest points-per-unit rate the setting keeps. */
define('PG_CREDIT_POINTS_RATE_MAX', 1000000);

/** Most points one conversion takes (user.user_reward_points is INT UNSIGNED). */
define('PG_CREDIT_POINTS_MAX', 4294967295);

/**
 * The points-per-unit rate typed in Site Settings, as it is stored: a plain
 * number with a dot ("10", "2.5", at most 4 decimals), '' for empty, zero or
 * not a number (conversion off). Read as pg_parse_amount() reads amounts, so
 * "1.000" on a Turkish panel is a thousand.
 *
 * @param mixed $raw
 * @return string
 */
function pg_credit_points_parse_rate($raw)
{
    if (!is_scalar($raw) || (trim((string) $raw) === '')) {
        return '';
    }

    $rate = round(pg_parse_amount($raw), 4);

    if ($rate <= 0) {
        return '';
    }

    $rate = min((float) PG_CREDIT_POINTS_RATE_MAX, $rate);

    return rtrim(rtrim(number_format($rate, 4, '.', ''), '0'), '.');
}

/**
 * The smallest conversion typed in Site Settings (an amount of money) in
 * minor units, rounded with round(); 0 for empty, negative or not a number.
 *
 * @param mixed $raw
 * @return int
 */
function pg_credit_points_parse_smallest($raw)
{
    if (!is_scalar($raw)) {
        return 0;
    }

    $minor = round(pg_parse_amount($raw) * 100);

    if ($minor <= 0) {
        return 0;
    }

    return ($minor >= 4294967295) ? 4294967295 : (int) $minor;
}

/**
 * Why the smallest conversion typed in Site Settings is refused: a third
 * decimal other than 0. '' when it is taken. Plain text.
 *
 * @param mixed $raw
 * @return string
 */
function pg_credit_points_smallest_refusal($raw)
{
    return pg_money_decimals_refusal(lang('Smallest conversion'), $raw, pg_shop_currency_code());
}

/**
 * The rate as the settings screen shows it, with the panel's decimal mark.
 *
 * @param string $stored  pg_credit_points_parse_rate()'s answer
 * @return string
 */
function pg_credit_points_rate_for_input($stored)
{
    $stored = (string) $stored;

    if (!is_numeric($stored)) {
        return '';
    }

    $s = pg_number_separators();

    return str_replace('.', $s['decimal'], $stored);
}

/**
 * The conversion settings. Points are only earned while the reward program
 * is on, so with it off there is nothing to convert either.
 *
 * @return array  rate (float, 0 = off), smallest (int, minor units)
 */
function pg_credit_points_settings()
{
    $moved = pg_base_move_settings_rate('credit_points_per_unit');
    $moved_smallest = pg_base_move_settings_rate('credit_points_smallest');
    $rate = (defined('ECOMMERCE_REWARD_PROGRAM') && ECOMMERCE_REWARD_PROGRAM) ? pg_config_text('credit_points_per_unit') : '';
    $smallest = pg_config_text('credit_points_smallest');

    $settings = array(
        'rate'     => is_numeric($rate) ? max(0.0, (float) $rate) : 0.0,
        'smallest' => ctype_digit($smallest) ? (int) $smallest : 0,
    );
    $code = defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : '';

    // Each by itself: one of them may have been saved since.
    return array(
        'rate'     => pg_credit_points_settings_moved($settings, $moved, $code)['rate'],
        'smallest' => pg_credit_points_settings_moved($settings, $moved_smallest, $code)['smallest'],
    );
}

/**
 * The conversion settings while the shop moves to another base currency and
 * the settings are still of the old one: a point keeps its worth, so there
 * are more or fewer of them to a unit of the new base. Pure.
 *
 * @param array        $settings  rate, smallest
 * @param float|string $moved     units of the new base for one of the old,
 *                                '' when the settings are read as they are
 * @param string       $code      the new base's code
 * @return array  rate, smallest
 */
function pg_credit_points_settings_moved(array $settings, $moved, $code)
{
    if ((float) $moved <= 0) {
        return $settings;
    }

    return array(
        'rate'     => $settings['rate'] / (float) $moved,
        'smallest' => pg_base_move_amount($settings['smallest'], $moved, $code),
    );
}

/**
 * What converting $points gives and how many of them it spends. The value is
 * the whole minor units the points are fully worth (never rounded up), and
 * only the points that value needs are spent; the rest stay with the
 * customer. Rounding half up here would let a customer split a conversion
 * into small pieces that each round up and get more than the points are
 * worth. Under the smallest conversion (or one minor unit) nothing is
 * converted. In a currency without decimals the value is in whole units: a
 * card of 2.33 yen cannot be spent.
 *
 * @param int       $points
 * @param int|float $rate      points per unit of money
 * @param int       $smallest  minor units
 * @param int       $step      the shop currency's smallest unit in hundredths (pg_shop_money_step())
 * @return array  value (minor units), points (spent)
 */
function pg_credit_points_take($points, $rate, $smallest = 0, $step = 1)
{
    $points = (int) $points;
    // The rate is stored with at most four decimals
    // (pg_credit_points_parse_rate()), so counted in ten-thousandths it is a
    // whole number and the division below is exact. Float division puts a
    // large value (61033 points at 0.28) a minor unit off.
    $rate = (int) round((float) $rate * 10000);
    $none = array('value' => 0, 'points' => 0);

    if (($points <= 0) || ($rate <= 0)) {
        return $none;
    }

    $value = intdiv($points * 1000000, $rate);
    $value -= $value % max(1, (int) $step);

    if ($value < max(1, (int) $smallest)) {
        return $none;
    }

    $spent = intdiv($value * $rate + 999999, 1000000);

    return array('value' => $value, 'points' => max(1, min($points, $spent)));
}

/**
 * The points typed into the conversion box, as digits: a plain figure, or one
 * grouped the site's way ("1.250" where thousands take a point). Pure with
 * $separators.
 *
 * @param mixed      $raw        the posted value
 * @param array|null $separators pg_number_separators() (null: the site's)
 * @return string  '' when it is no whole number ("1,5"), which
 *                 pg_credit_points_check() refuses
 */
function pg_credit_points_posted($raw, $separators = null)
{
    $raw = is_scalar($raw) ? trim((string) $raw) : '';

    // pg_cart_posted_quantity() stops at nine digits, a balance at ten.
    if (ctype_digit($raw)) {
        return $raw;
    }

    $points = pg_cart_posted_quantity($raw, $separators);

    return ($points === null) ? '' : (string) $points;
}

/**
 * Why a conversion of $points out of $balance is refused, '' when it may go
 * ahead.
 *
 * @param mixed     $points    the points the customer asked to convert
 * @param int       $balance   user.user_reward_points
 * @param int|float $rate      points per unit, 0 = conversion off
 * @param int       $smallest  minor units
 * @param int       $step      the shop currency's smallest unit in hundredths (pg_shop_money_step())
 * @return string  '', 'off', 'points', 'balance' or 'small'
 */
function pg_credit_points_check($points, $balance, $rate, $smallest, $step = 1)
{
    if ((float) $rate <= 0) {
        return 'off';
    }

    if (is_int($points)) {
        $points = (string) $points;
    }

    if (!is_string($points) || !ctype_digit($points) || ((int) $points <= 0) || ((float) $points > PG_CREDIT_POINTS_MAX)) {
        return 'points';
    }

    if ((int) $points > max(0, (int) $balance)) {
        return 'balance';
    }

    if (pg_credit_points_take((int) $points, $rate, $smallest, $step)['value'] <= 0) {
        return 'small';
    }

    return '';
}

/**
 * The fewest points that give the smallest conversion (and at least one
 * minor unit), for the sentence under the button.
 *
 * @param int|float $rate
 * @param int       $smallest  minor units
 * @param int       $step      the shop currency's smallest unit in hundredths (pg_shop_money_step())
 * @return int  0 when conversion is off
 */
function pg_credit_points_minimum($rate, $smallest, $step = 1)
{
    $rate = (float) $rate;

    if ($rate <= 0) {
        return 0;
    }

    $step = max(1, (int) $step);
    $target = max($step, intdiv((int) $smallest + $step - 1, $step) * $step);
    $points = max(1, (int) ceil(($target * $rate / 100) - 1e-9));

    while (pg_credit_points_take($points, $rate, $smallest, $step)['value'] < $target) {
        $points++;
    }

    while (($points > 1) && (pg_credit_points_take($points - 1, $rate, $smallest, $step)['value'] >= $target)) {
        $points--;
    }

    return $points;
}

/**
 * What a customer sees about converting on My Account.
 *
 * @param int $balance  user.user_reward_points
 * @return array  enabled (bool), points (all of them), value (minor units of
 *                all of them, 0 under the smallest), minimum (points)
 */
function pg_credit_points_offer($balance)
{
    $settings = pg_credit_points_settings();
    $balance = max(0, (int) $balance);
    $enabled = ($settings['rate'] > 0) && pg_credit_ready();

    return array(
        'enabled' => $enabled,
        'points'  => $balance,
        'value'   => $enabled ? pg_credit_points_take($balance, $settings['rate'], $settings['smallest'], pg_shop_money_step())['value'] : 0,
        'minimum' => $enabled ? pg_credit_points_minimum($settings['rate'], $settings['smallest'], pg_shop_money_step()) : 0,
    );
}

/**
 * Convert a customer's reward points into store credit. The points leave the
 * user row in one UPDATE guarded by the balance, so two requests at once can
 * never spend the same points; when the card cannot be written the points
 * are put back.
 *
 * @param int   $user_id
 * @param mixed $points
 * @return array  error ('' on success, a pg_credit_points_check() code, or
 *                'busy' when the guard missed, 'issue' when no card was
 *                written), card_id, value (minor units), points
 */
function pg_credit_points_convert($user_id, $points)
{
    $user_id = (int) $user_id;
    $answer = array('error' => 'off', 'card_id' => 0, 'value' => 0, 'points' => 0);

    if (($user_id <= 0) || !pg_credit_ready()) {
        return $answer;
    }

    $settings = pg_credit_points_settings();
    $balance = (int) db_value("SELECT user_reward_points FROM user WHERE user_id = " . $user_id);
    $error = pg_credit_points_check($points, $balance, $settings['rate'], $settings['smallest'], pg_shop_money_step());

    if ($error !== '') {
        $answer['error'] = $error;
        return $answer;
    }

    $take = pg_credit_points_take((int) $points, $settings['rate'], $settings['smallest'], pg_shop_money_step());
    $points = $take['points'];
    $value = $take['value'];

    $spent = db_q(
        "UPDATE user SET user_reward_points = user_reward_points - ? WHERE user_id = ? AND user_reward_points >= ?",
        array($points, $user_id, $points));

    if (($spent === false) || (mysqli_affected_rows(db::$con) !== 1)) {
        $answer['error'] = 'busy';
        return $answer;
    }

    // On a page in the site's own language lang() speaks the panel's.
    $reason = pg_site_lang(function () use ($points) {
        return lang(array('string' => '{var:1} reward points converted', 'vars' => array(pg_format_number($points, 0))));
    }, true);

    $card_id = pg_credit_issue(
        $user_id,
        $value,
        'points',
        $reason,
        0,
        0);

    if ($card_id <= 0) {
        db_q("UPDATE user SET user_reward_points = user_reward_points + ? WHERE user_id = ?", array($points, $user_id));
        $answer['error'] = 'issue';
        return $answer;
    }

    return array('error' => '', 'card_id' => $card_id, 'value' => $value, 'points' => $points);
}

/**
 * The sentence for a refused conversion.
 *
 * @param string $error  a pg_credit_points_convert() code
 * @return string
 */
function pg_credit_points_error_text($error)
{
    switch ($error) {
        case 'points':
            return lang('Enter a whole number of points.');
        case 'balance':
            return lang('You do not have that many reward points.');
        case 'small':
            return lang('That many points is under the smallest conversion.');
        case 'busy':
            return lang('Your reward points changed meanwhile. Please try again.');
        case 'issue':
            return lang('The store credit could not be created. Your points were not spent.');
    }

    return lang('Reward points cannot be converted to store credit.');
}

/**
 * The reward points column for the user screen's UPDATE, with a comma after
 * it, or '' to leave the balance alone. The screen posts the balance it was
 * opened with beside the field; the balance is written only when staff
 * changed the field, so a save of a record opened before a conversion or an
 * order does not put back the points they moved.
 *
 * @param mixed $posted    the reward_points field
 * @param mixed $original  the reward_points_original field (null on an older form)
 * @return string
 */
function pg_credit_points_staff_sql($posted, $original)
{
    if (!is_scalar($posted)) {
        return '';
    }

    $posted = trim((string) $posted);

    if (is_scalar($original) && (trim((string) $original) === $posted)) {
        return '';
    }

    $points = ctype_digit($posted) ? min((float) $posted, (float) PG_CREDIT_POINTS_MAX) : 0;

    return "user_reward_points = " . number_format($points, 0, '.', '') . ",";
}

/**
 * The reward points of an order's lines, recomputed with the function the
 * order's completion granted them with (pg_order_line_reward_points()), at
 * the products' points of today. With $quantities (order item id =>
 * quantity) only those lines count, each with at most its own quantity.
 * Pure.
 *
 * @param array      $lines       order_item_id, reward_points, quantity
 * @param array|null $quantities  null for every line with its own quantity
 * @param bool       $program_on  ECOMMERCE_REWARD_PROGRAM
 * @return int
 */
function pg_credit_points_of_lines(array $lines, $quantities, $program_on)
{
    $points = 0;

    foreach ($lines as $line) {
        $quantity = (int) $line['quantity'];

        if (is_array($quantities)) {
            $id = (int) $line['order_item_id'];
            $quantity = isset($quantities[$id]) ? min($quantity, max(0, (int) $quantities[$id])) : 0;
        }

        if ($quantity > 0) {
            $points += pg_order_line_reward_points(array('reward_points' => $line['reward_points'], 'quantity' => $quantity), $program_on);
        }
    }

    return max(0, $points);
}

/**
 * The note an order screen refund by lines leaves on its order_refunds row
 * when it took reward points back, so the cancellation that may follow does
 * not take them a second time. Pure.
 *
 * @param int $points
 * @return string  '' for none
 */
function pg_credit_points_marker($points)
{
    return ((int) $points > 0) ? 'Reward points taken back: ' . (int) $points : '';
}

/**
 * The reward points the markers in these order_refunds notes took back. Pure.
 *
 * @param array $notes
 * @return int
 */
function pg_credit_points_marked(array $notes)
{
    $points = 0;

    foreach ($notes as $note) {
        if (preg_match_all('/Reward points taken back: (\d+)/', (string) $note, $found)) {
            foreach ($found[1] as $number) {
                $points += (int) $number;
            }
        }
    }

    return $points;
}

/**
 * How a take-back of $points is covered: first from the points balance,
 * never below zero; the points the customer no longer has were converted, so
 * their worth at today's rate comes off the store credit, rounded up to the
 * minor unit (a conversion rounds down, so the customer never keeps more
 * than the points were worth): the whole unit in a currency without
 * decimals. With no rate nothing can be valued. Pure.
 *
 * @param int       $balance  user.user_reward_points
 * @param int       $points   the points to take back
 * @param int|float $rate     points per unit of money, 0 = off
 * @param int       $step     the smallest unit the cards count in, in hundredths
 * @return array  points (off the balance), short (points not there), value
 *                (minor units off the credit)
 */
function pg_credit_points_take_back_plan($balance, $points, $rate, $step = 1)
{
    $points = max(0, (int) $points);
    $from_balance = min(max(0, (int) $balance), $points);
    $short = $points - $from_balance;
    // In ten-thousandths of a point, as pg_credit_points_take() counts, so
    // the rounding up is exact on large values too.
    $rate = (int) round((float) $rate * 10000);
    $value = (($short > 0) && ($rate > 0)) ? intdiv($short * 1000000 + $rate - 1, $rate) : 0;
    $step = max(1, (int) $step);
    $value = intdiv($value + $step - 1, $step) * $step;

    return array('points' => $from_balance, 'short' => $short, 'value' => $value);
}

/**
 * The points the store credit a take-back took off was worth: all the points
 * missing from the balance when the cards gave their whole value, else those
 * the part given is worth, rounded down. A credit already spent gave
 * nothing, so its points are not counted. Pure.
 *
 * @param array     $plan  pg_credit_points_take_back_plan()'s
 * @param int       $cut   minor units the cards gave
 * @param int|float $rate  points per unit of money, 0 = off
 * @return int
 */
function pg_credit_points_of_cut(array $plan, $cut, $rate)
{
    $cut = (int) $cut;

    if ($cut <= 0) {
        return 0;
    }

    if ($cut >= (int) $plan['value']) {
        return (int) $plan['short'];
    }

    return min((int) $plan['short'], intdiv($cut * (int) round((float) $rate * 10000), 1000000));
}

/**
 * Which of a customer's open points cards give $value, newest first: the
 * newest card is reduced or closed, then the one before it. Pure.
 *
 * @param array $cards  id, balance
 * @param int   $value  minor units
 * @return array  card id => minor units to take off
 */
function pg_credit_points_card_cuts(array $cards, $value)
{
    $value = (int) $value;
    $cuts = array();

    usort($cards, function ($a, $b) {
        return (int) $b['id'] - (int) $a['id'];
    });

    foreach ($cards as $card) {
        if ($value <= 0) {
            break;
        }

        $cut = min($value, (int) $card['balance']);

        if ($cut > 0) {
            $cuts[(int) $card['id']] = $cut;
            $value -= $cut;
        }
    }

    return $cuts;
}

/**
 * An order's lines with their products' reward points (the lines saved for
 * later left out, as the completion reads them). Goods sent again gave none.
 *
 * @param int $order_id
 * @return array  order_item_id, product_id, reward_points, quantity
 */
function pg_credit_points_order_lines($order_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_follow_counts.php');

    $rows = db_items(
        "SELECT order_items.id AS order_item_id, order_items.product_id, order_items.quantity, COALESCE(products.reward_points, 0) AS reward_points
        FROM order_items
        LEFT JOIN orders ON orders.id = order_items.order_id
        LEFT JOIN products ON (products.id = order_items.product_id)" . pg_order_gave_sql() . "
        WHERE order_items.order_id = '" . (int) $order_id . "'" . pg_order_item_active_sql() . "
        ORDER BY order_items.id ASC");

    return is_array($rows) ? $rows : array();
}

/**
 * The units of an order's lines whose money went back, a unit both a refund
 * by lines and a return recorded with 0 name once
 * (pg_credit_points_units_taken()). Pure.
 *
 * @param array $counts pg_credit_points_lines_counted()
 * @return array  order item id => units
 */
function pg_credit_points_units_back(array $counts)
{
    $units = array();

    foreach ($counts as $item_id => $count) {
        $units[(int) $item_id] = pg_credit_points_units_taken(PHP_INT_MAX, (array) $count);
    }

    return $units;
}

/**
 * Units a screen asks about before their refund:
 * pg_credit_points_order_refunded() counts them as given back until they are
 * set to none.
 *
 * @param int        $order_id
 * @param array|null $units    order item id => units to set, null to read
 * @return array
 */
function pg_credit_points_units_asked($order_id, $units = null)
{
    static $asked = array();

    if ($units !== null) {
        $asked[(int) $order_id] = $units;
    }

    return $asked[(int) $order_id] ?? array();
}

/**
 * The quantities of an order's lines its refunds gave back, by returns (one
 * closed after its refund included) and by lines on the order screen, and
 * the notes of the order screen's refunds by lines that took points back.
 *
 * @param int $order_id
 * @return array  returned (order item id => quantity), notes
 */
function pg_credit_points_order_refunded($order_id)
{
    $order_id = (int) $order_id;
    $returned = pg_credit_points_units_back(pg_credit_points_lines_counted($order_id));

    foreach (pg_credit_points_units_asked($order_id) as $item_id => $units) {
        $returned[(int) $item_id] = ($returned[(int) $item_id] ?? 0) + (int) $units;
    }

    $notes = pg_schema_has('order_refunds', 'notes')
        ? db_values("SELECT notes FROM order_refunds WHERE order_id = '" . $order_id . "' AND notes LIKE 'Reward points taken back:%'")
        : array();

    return array('returned' => $returned, 'notes' => is_array($notes) ? $notes : array());
}

/**
 * Take an order's reward points back from its customer: off the points
 * balance (one guarded UPDATE, never below zero), and for the points no
 * longer there because they were converted, their worth off the newest
 * points cards through pg_credit_reduce(), each with a note naming the
 * order. One activity line says what was taken.
 *
 * @param int    $user_id
 * @param int    $points
 * @param string $order_number  as the log names it (pg_order_log_number())
 * @return array  points (off the balance), value (minor units off the credit),
 *                total (the points taken back, $points once written), held
 *                (the points the customer really gave: off the balance, and
 *                those the credit taken off was worth)
 */
function pg_credit_points_take_back($user_id, $points, $order_number)
{
    $user_id = (int) $user_id;
    $points = (int) $points;
    $taken = array('points' => 0, 'value' => 0, 'total' => 0, 'held' => 0);

    if (($user_id <= 0) || ($points <= 0)) {
        return $taken;
    }

    $settings = pg_credit_points_settings();
    $plan = null;

    // The balance may move between the read and the write (a conversion, an
    // order); the guarded UPDATE then misses and the plan is made again.
    for ($attempt = 0; $attempt < 3; $attempt++) {
        $balance = db_value("SELECT user_reward_points FROM user WHERE user_id = " . $user_id);

        if ($balance === null || $balance === false) {
            return $taken;
        }

        $plan = pg_credit_points_take_back_plan((int) $balance, $points, $settings['rate']);

        if ($plan['points'] === 0) {
            break;
        }

        $written = db_q(
            "UPDATE user SET user_reward_points = user_reward_points - ? WHERE user_id = ? AND user_reward_points >= ?",
            array($plan['points'], $user_id, $plan['points']));

        if ($written && (mysqli_affected_rows(db::$con) === 1)) {
            break;
        }

        $plan = null;
    }

    if ($plan === null) {
        return $taken;
    }

    $taken['points'] = $plan['points'];
    $taken['total'] = $points;

    if (($plan['value'] > 0) && pg_credit_ready()) {
        $cards = db_items(
            "SELECT id, balance FROM gift_cards
            WHERE " . pg_credit_open_sql($user_id, time()) . " AND kind = 'points'
            ORDER BY id DESC");
        $cards = is_array($cards) ? $cards : array();

        // In whole units of a currency without decimals, unless a card was
        // given in hundredths before: it goes back as it was given.
        $plan = pg_credit_points_take_back_plan((int) $balance, $points, $settings['rate'],
            pg_money_step_kept(pg_shop_money_step(), array_column($cards, 'balance')));

        $note = pg_log_lang(array(
            'string' => '{var:1} taken off on {var:2}: the reward points of order #{var:3} were taken back after they had been converted.',
            'vars'   => array(pg_order_log_money($plan['value']), date('Y-m-d'), $order_number)));

        foreach (pg_credit_points_card_cuts($cards, $plan['value']) as $card_id => $cut) {
            $taken['value'] += pg_credit_reduce($card_id, $cut, $note);
        }
    }

    $taken['held'] = $taken['points'] + pg_credit_points_of_cut($plan, $taken['value'], $settings['rate']);

    if (($taken['points'] > 0) || ($plan['short'] > 0)) {
        log_activity(pg_log_lang(array(
            'string' => 'Reward points of order #{var:1} taken back: {var:2} points off the balance, {var:3} off the store credit.',
            'vars'   => array($order_number, $taken['points'], pg_order_log_money($taken['value'])))));
    }

    return $taken;
}

/**
 * The note of a cancellation's record: the points it took and the account it
 * took them from. The record is an order_refunds row of type 'points' with
 * no money (amount_cents 0), open until a restore gives the points back. Its
 * words differ from pg_credit_points_marker()'s, so the points a refund by
 * lines took are never mixed with it. Pure.
 *
 * @param int  $points
 * @param int  $user_id
 * @param bool $open  false once a restore gave the points back, or none of them
 * @return string  '' for no points taken or no account
 */
function pg_credit_points_record_note($points, $user_id, $open = true)
{
    if ((((int) $points <= 0) && $open) || ((int) $user_id <= 0)) {
        return '';
    }

    return ($open ? 'Reward points taken by the cancellation: ' : 'Reward points given back by the restore: ')
        . (int) $points . ' user:' . (int) $user_id;
}

/**
 * The points and the account an open record names; null for a closed record
 * and any other note. Pure.
 *
 * @param string $note
 * @return array|null  points, user_id
 */
function pg_credit_points_record_read($note)
{
    if (!preg_match('/^Reward points taken by the cancellation: (\d+) user:(\d+)$/', (string) $note, $found)) {
        return null;
    }

    return array('points' => (int) $found[1], 'user_id' => (int) $found[2]);
}

/**
 * The open record of what an order's cancellation took.
 *
 * @param int $order_id
 * @return array|null  id, notes, points, user_id
 */
function pg_credit_points_record_open($order_id)
{
    if (!pg_schema_has('order_refunds', 'notes')) {
        return null;
    }

    $rows = db_items("SELECT id, notes FROM order_refunds WHERE order_id = '" . (int) $order_id . "' AND refund_type = 'points' ORDER BY id DESC");

    foreach ((array) $rows as $row) {
        $record = is_array($row) ? pg_credit_points_record_read($row['notes']) : null;

        if ($record !== null) {
            return $row + $record;
        }
    }

    return null;
}

/**
 * Run $work under the order's reward points lock, with the order's status
 * read under it. A cancellation and a restore change the status first and
 * the points after, so two of them at once can reach the points in the other
 * order; each then acts only while the status is still the one it wrote.
 * With the lock still busy after 10 seconds $work runs anyway: the record is
 * closed by a guarded UPDATE, so the points are given back once.
 *
 * @param int      $order_id
 * @param callable $work  given the status
 * @return mixed  what $work returns
 */
function pg_credit_points_order_locked($order_id, $work)
{
    $order_id = (int) $order_id;
    $lock = 'pg_order_points_' . $order_id;
    $locked = ((int) db_value("SELECT GET_LOCK('" . e($lock) . "', 10)") === 1);

    try {
        return call_user_func($work, (string) db_value("SELECT status FROM orders WHERE id = '" . $order_id . "'"));
    } finally {
        if ($locked) {
            db_value("SELECT RELEASE_LOCK('" . e($lock) . "')");
        }
    }
}

/**
 * The reward points a cancellation takes: those of the units no refund
 * counted yet (pg_credit_points_units_taken()), at the products' points now,
 * so a unit that is both in a refund by lines and in a recorded return is
 * left out once, and points a product gained or lost since a refund do not
 * move the other lines' figure. An older refund note that names no lines
 * tells only its points; they are taken off the sum. Pure.
 *
 * @param array $lines       pg_credit_points_order_lines()
 * @param array $counts      pg_credit_points_lines_counted()
 * @param array $notes       notes of the order screen's refunds by lines
 * @param bool  $program_on  ECOMMERCE_REWARD_PROGRAM
 * @return int
 */
function pg_credit_points_of_cancel(array $lines, array $counts, array $notes, $program_on)
{
    $left = array();

    foreach ($lines as $line) {
        $id = (int) $line['order_item_id'];
        $left[$id] = (int) $line['quantity'] - pg_credit_points_units_taken($line['quantity'], isset($counts[$id]) ? (array) $counts[$id] : array());
    }

    $unlisted = array_filter($notes, function ($note) {
        return !pg_credit_points_screen_noted(array($note));
    });

    return max(0, pg_credit_points_of_lines($lines, $left, $program_on) - pg_credit_points_marked($unlisted));
}

/**
 * The account an order gave its reward points to: as the trail has it for a
 * counter sale (pg_order_rights_given()), else the account its rights belong
 * to now, and nobody for a counter sale that came with a contact merge.
 *
 * @param array $order id, user_id
 * @return int 0 for nobody
 */
function pg_credit_points_account(array $order)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_merged_orders.php');
    $given = pg_order_rights_given($order['id'])['user_id'];

    if ($given !== null) {
        return $given;
    }

    return !empty(pg_order_came_with_merge($order['id'])['local']) ? 0 : pg_order_rights_user_id($order);
}

/**
 * Whether the account an order's rights belong to now is not the one it gave
 * its points to (pg_credit_points_account()): a counter sale to a contact
 * that had no account then, or another one.
 *
 * @param int $order_id
 * @return bool
 */
function pg_credit_points_merged($order_id)
{
    $order = db_item("SELECT id, user_id FROM orders WHERE id = '" . (int) $order_id . "'");

    return is_array($order) && (pg_credit_points_account($order) !== pg_order_rights_user_id($order));
}

/**
 * A cancellation takes back the reward points of the order's units no
 * refunded return and no refund by lines on the order screen counted yet
 * (pg_credit_points_of_cancel()), and records on the order what it took
 * (pg_credit_points_record_note()). While that record is open nothing is
 * taken again. A cart (never completed) and a guest order gave none, nor did
 * a counter sale to a contact without an account.
 *
 * @param array $order  id, user_id, status (before the cancellation),
 *                      order_number
 * @return array  pg_credit_points_take_back()'s
 */
function pg_credit_points_order_cancelled(array $order)
{
    $none = array('points' => 0, 'value' => 0, 'total' => 0, 'held' => 0);

    // The account the points went to: a counter sale's buyer of that day, not
    // its operator.
    $user_id = ((ECOMMERCE_REWARD_PROGRAM == true) && ((string) ($order['status'] ?? '') !== 'incomplete')) ? pg_credit_points_account($order) : 0;

    if ($user_id <= 0) {
        return $none;
    }

    return pg_credit_points_order_locked($order['id'], function ($status) use ($order, $user_id, $none) {
        if (($status !== 'cancelled') || (pg_credit_points_record_open($order['id']) !== null)) {
            return $none;
        }

        $points = pg_credit_points_of_cancel(
            pg_credit_points_order_lines($order['id']),
            pg_credit_points_lines_counted($order['id']),
            pg_credit_points_order_refunded($order['id'])['notes'],
            true);

        $taken = pg_credit_points_take_back($user_id, $points, pg_order_log_number($order));
        $note = pg_credit_points_record_note($taken['held'], $user_id);

        if (($note !== '') && pg_schema_has('order_refunds', 'notes')) {
            db_q("INSERT INTO order_refunds (order_id, amount_cents, refund_type, notes, created_at) VALUES (?, 0, 'points', ?, NOW())", array((int) $order['id'], $note));
        }

        return $taken;
    });
}

/**
 * The points a restore gives back of those the cancellation took: not those
 * of units refunded while the order was cancelled, whose refund noted the
 * lines and took no points (pg_order_refund_book()). Pure.
 *
 * @param int   $recorded pg_credit_points_record_open()'s points
 * @param array $lines    pg_credit_points_order_lines()
 * @param array $notes    notes of the refunds made after the record
 * @return int
 */
function pg_credit_points_of_restore($recorded, array $lines, array $notes)
{
    $units = pg_credit_points_screen_noted(array_filter($notes, function ($note) {
        return pg_credit_points_marked(array($note)) === 0;
    }));

    return max(0, (int) $recorded - pg_credit_points_of_lines($lines, $units, true));
}

/**
 * A restore gives back the reward points the order's cancellation recorded,
 * to the account they came from, and closes the record. The recorded figure
 * is given, not today's, less the units refunded since
 * (pg_credit_points_of_restore()). What came off a points card comes back as points,
 * the card stays as it is. An order cancelled without a record gives none.
 *
 * @param array $order  id, order_number
 * @return int  the points given back
 */
function pg_credit_points_order_restored(array $order)
{
    return pg_credit_points_order_locked($order['id'], function ($status) use ($order) {
        $record = ($status !== 'cancelled') ? pg_credit_points_record_open($order['id']) : null;

        if ($record === null) {
            return 0;
        }

        $notes = db_values("SELECT notes FROM order_refunds WHERE (order_id = '" . (int) $order['id'] . "') AND (refund_type = 'refund') AND (id > '" . (int) $record['id'] . "') AND (notes LIKE '%lines:%')");
        $points = pg_credit_points_of_restore($record['points'], pg_credit_points_order_lines($order['id']), is_array($notes) ? $notes : array());

        // Closed first, guarded by the open note: of two at once one gives.
        $closed = db_q(
            "UPDATE order_refunds SET notes = ? WHERE id = ? AND notes = ?",
            array(pg_credit_points_record_note($points, $record['user_id'], false), (int) $record['id'], $record['notes']));

        if (!$closed || (mysqli_affected_rows(db::$con) !== 1) || ($points <= 0)) {
            return 0;
        }

        $given = db_q("UPDATE user SET user_reward_points = user_reward_points + ? WHERE user_id = ?", array($points, $record['user_id']));

        // Not written: the record stays open. An account deleted since has
        // nobody to give the points to.
        if (!$given) {
            db_q("UPDATE order_refunds SET notes = ? WHERE id = ?", array($record['notes'], (int) $record['id']));

            return 0;
        }

        if (mysqli_affected_rows(db::$con) !== 1) {
            return 0;
        }

        log_activity(pg_log_lang(array(
            'string' => 'Reward points of order #{var:1} given back: {var:2} points.',
            'vars'   => array(pg_order_log_number($order), $points))));

        return $points;
    });
}

/**
 * How many units of a line have had their reward points taken back. The
 * order screen's refunds by lines (screen) and the returns refunded with
 * money (paid) each took their units; a return recorded as refunded with 0
 * (recorded: the money went back another way) is matched first to the
 * screen's units no other such return matched, and only its units above
 * them were taken. Never more than the line's quantity. Pure.
 *
 * @param int|string $quantity  the line's quantity
 * @param array      $counts    screen, paid, recorded (units; any missing is 0)
 * @return int
 */
function pg_credit_points_units_taken($quantity, array $counts)
{
    $screen = max(0, (int) ($counts['screen'] ?? 0));
    $paid = max(0, (int) ($counts['paid'] ?? 0));
    $recorded = max(0, (int) ($counts['recorded'] ?? 0));

    return min(max(0, (int) $quantity), $paid + max($screen, $recorded));
}

/**
 * The units of each line a new refund takes reward points for: what the
 * line counts as taken with the refund (pg_credit_points_units_taken()) less
 * what it counted before, so each unit's points are taken once whichever
 * way and in whichever order its refunds came. Pure.
 *
 * @param array $lines   order_item_id, quantity
 * @param array $before  order item id => counts (screen, paid, recorded)
 * @param array $add     order item id => the refund's counts
 * @return array  order item id => units, the lines with none left out
 */
function pg_credit_points_units_to_take(array $lines, array $before, array $add)
{
    $units = array();

    foreach ($lines as $line) {
        $id = (int) $line['order_item_id'];

        if (!isset($add[$id])) {
            continue;
        }

        $was = isset($before[$id]) ? (array) $before[$id] : array();
        $now = $was;

        foreach ((array) $add[$id] as $kind => $count) {
            $now[$kind] = (int) ($now[$kind] ?? 0) + max(0, (int) $count);
        }

        $new = pg_credit_points_units_taken($line['quantity'], $now) - pg_credit_points_units_taken($line['quantity'], $was);

        if ($new > 0) {
            $units[$id] = $new;
        }
    }

    return $units;
}

/**
 * The note an order screen refund by lines of an invoiced order leaves for
 * the reward points count: the order lines and quantities it gave back
 * (pg_credit_points_erp_quantities()). An order without an invoice notes its
 * lines for the ERP already (erp_order_refund_lines_note()); this marker is
 * written only where that one is not, and the ERP's count never reads it.
 * Pure.
 *
 * @param array $quantities  order item id => quantity
 * @return string  'points-lines:101=2,102=1'; '' for none
 */
function pg_credit_points_lines_marker(array $quantities)
{
    $parts = array();

    foreach ($quantities as $item_id => $quantity) {
        if (((int) $item_id > 0) && ((int) $quantity > 0)) {
            $parts[] = (int) $item_id . '=' . (int) $quantity;
        }
    }

    return $parts ? 'points-lines:' . implode(',', $parts) : '';
}

/**
 * The order lines and quantities the order screen's refunds by lines gave
 * back, from their order_refunds notes: the points-lines marker of an
 * invoiced order (pg_credit_points_lines_marker()), else the lines an order
 * without an invoice noted for the ERP (erp_order_refund_lines_note(),
 * 'lines:12=1,-1=1', shipping -1 and surcharge -2 left out). A note is read
 * from one of the two only, so no line counts twice. Pure.
 *
 * @param array $notes  order_refunds.notes values
 * @return array  order item id => quantity
 */
function pg_credit_points_screen_noted(array $notes)
{
    $noted = array();

    foreach ($notes as $note) {
        $note = (string) $note;

        if (!preg_match_all('/(?:^|\s)points-lines:([-\d=.,]+)/', $note, $found)
            && !preg_match_all('/(?:^|\s)lines:([-\d=.,]+)/', $note, $found)) {
            continue;
        }

        foreach ($found[1] as $list) {
            foreach (explode(',', $list) as $pair) {
                $parts = explode('=', $pair, 2);
                $id = (int) $parts[0];

                if (($id > 0) && isset($parts[1])) {
                    $noted[$id] = ($noted[$id] ?? 0) + (int) $parts[1];
                }
            }
        }
    }

    return $noted;
}

/**
 * The units of an order's lines whose reward points refunds took back so
 * far, by way (pg_credit_points_units_taken()): the refunded returns, the
 * one being refunded left out, split by whether money went back with them,
 * and the order screen's refunds by lines as their notes name them
 * (pg_credit_points_screen_noted()). An invoiced order's refunds written
 * before the points-lines marker name no lines and count none.
 *
 * @param int $order_id
 * @param int $except_return_id  the return being refunded, 0 for none
 * @return array  order item id => screen, paid, recorded
 */
function pg_credit_points_lines_counted($order_id, $except_return_id = 0)
{
    return pg_credit_points_orders_counted(array((int) $order_id), $except_return_id)[(int) $order_id] ?? array();
}

/**
 * pg_credit_points_lines_counted() of many orders, in two queries for every
 * 500 of them. An order whose lines no refund names is not in the answer.
 *
 * @param int[] $order_ids
 * @param int   $except_return_id  the return being refunded, 0 for none
 * @return array  order id => order item id => screen, paid, recorded
 */
function pg_credit_points_orders_counted(array $order_ids, $except_return_id = 0)
{
    $counts = array();

    foreach (array_chunk(array_unique(array_map('intval', $order_ids)), 500) as $chunk) {
        $in = implode(',', $chunk);

        if (pg_returns_ready()) {
            // Before the refund columns (11.0.34) a return's amount is unknown;
            // it counts as paid, which takes its points as before.
            $kept = pg_schema_has('order_returns', 'refund_amount');
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_follow_counts.php');
            $rows = db_items(
                "SELECT order_returns.order_id, order_return_items.order_item_id, SUM(order_return_items.quantity) AS quantity, "
                . ($kept ? pg_return_only_recorded_sql() : "0") . " AS recorded
                FROM order_return_items
                JOIN order_returns ON order_returns.id = order_return_items.return_id
                WHERE order_returns.order_id IN (" . $in . ") AND order_returns.refunded_at > 0
                    AND order_returns.id <> '" . (int) $except_return_id . "'
                GROUP BY order_returns.order_id, order_return_items.order_item_id, recorded
                ORDER BY order_returns.order_id, order_return_items.order_item_id, recorded");

            foreach (is_array($rows) ? $rows : array() as $row) {
                $kind = ((int) $row['recorded'] === 1) ? 'recorded' : 'paid';
                $counts[(int) $row['order_id']][(int) $row['order_item_id']][$kind] = (int) $row['quantity'];
            }
        }

        if (pg_schema_has('order_refunds', 'notes')) {
            $rows = db_items("SELECT order_id, notes FROM order_refunds WHERE order_id IN (" . $in . ") AND refund_type = 'refund' AND notes LIKE '%lines:%'");
            $notes = array();

            foreach (is_array($rows) ? $rows : array() as $row) {
                $notes[(int) $row['order_id']][] = $row['notes'];
            }

            foreach ($notes as $order_id => $noted) {
                foreach (pg_credit_points_screen_noted($noted) as $item_id => $quantity) {
                    $counts[$order_id][$item_id]['screen'] = $quantity;
                }
            }
        }
    }

    return $counts;
}

/**
 * The points of these units, without those of the parts of a set the buyer
 * kept. Pure.
 *
 * @param array $lines  pg_credit_points_order_lines()
 * @param array $units  order item id => units
 * @param array $shares order item id => the part of the units' price that was kept, 0 to 1
 * @return int
 */
function pg_credit_points_without_kept(array $lines, array $units, array $shares)
{
    $points = pg_credit_points_of_lines($lines, $units, true);

    foreach (array_intersect_key($shares, $units) as $item_id => $share) {
        $of_line = pg_credit_points_of_lines($lines, array($item_id => $units[$item_id]), true);
        $points -= (int) round($of_line * min(1, max(0, (float) $share)));
    }

    return $points;
}

/**
 * The points a refund of a returned set left with the buyer for the parts
 * they kept, that go back now that a later return brings the parts.
 *
 * @param int   $order_id
 * @param int   $return_id the later return
 * @param array $lines     pg_credit_points_order_lines()
 * @return int
 */
function pg_credit_points_kept_back($order_id, $return_id, array $lines)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_kept_later.php');
    $points = 0;

    foreach (pg_return_later_steps($order_id, $return_id) as $item_id => $step) {
        $left = 0;

        foreach (array_keys($step['sources']) as $source_id) {
            $units = (int) db_value("SELECT SUM(quantity) FROM order_return_items WHERE return_id = '" . (int) $source_id . "' AND order_item_id = '" . (int) $item_id . "'");
            $share = pg_return_kept_shares($order_id, $source_id)[$item_id] ?? 0;
            $left += (int) round(pg_credit_points_of_lines($lines, array($item_id => $units), true) * min(1, max(0, (float) $share)));
        }

        $points += (int) round($left * $step['upto']) - (int) round($left * $step['from']);
    }

    return $points;
}

/**
 * A refund of some of an order's lines (a return, the order screen's refund
 * by lines) takes back those lines' reward points, each unit once
 * (pg_credit_points_units_to_take()): a return recorded as refunded with 0
 * after the order screen gave the same lines back takes nothing, nor does
 * the screen after such a return. A cancelled order's points went back with
 * the cancellation, but those of a return that stood as refunded then: its
 * refund was under way or without a clear answer, and the cancellation left
 * its units to it.
 *
 * @param int        $order_id
 * @param array      $quantities  order item id => quantity refunded
 * @param array|null $return      the return being refunded: id, amount
 *                                (minor units); the points of what the buyer
 *                                kept of a returned set stay; null for the
 *                                order screen
 * @return array  pg_credit_points_take_back()'s
 */
function pg_credit_points_lines_refunded($order_id, array $quantities, $return = null)
{
    $none = array('points' => 0, 'value' => 0, 'total' => 0);

    if (ECOMMERCE_REWARD_PROGRAM != true) {
        return $none;
    }

    $order = db_item("SELECT id, user_id, status, order_number FROM orders WHERE id = '" . (int) $order_id . "'");
    $user_id = is_array($order) ? pg_order_rights_user_id($order) : 0;

    if (($user_id <= 0) || ((string) $order['status'] === 'incomplete') || (((string) $order['status'] === 'cancelled') && ($return === null))
        || pg_credit_points_merged($order['id'])) {
        return $none;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_follow_counts.php');
    $kind = pg_return_refund_kind($return);
    $add = array();

    foreach ($quantities as $item_id => $quantity) {
        $add[(int) $item_id] = array($kind => (int) $quantity);
    }

    $lines = pg_credit_points_order_lines($order['id']);
    $before = pg_credit_points_lines_counted($order['id'], is_array($return) ? (int) ($return['id'] ?? 0) : 0);
    $shares = array();

    if (is_array($return)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_kept.php');
        $shares = pg_return_kept_shares($order['id'], (int) ($return['id'] ?? 0));
    }

    $points = pg_credit_points_without_kept($lines, pg_credit_points_units_to_take($lines, $before, $add), $shares)
        + (is_array($return) ? pg_credit_points_kept_back((int) $order['id'], (int) ($return['id'] ?? 0), $lines) : 0);

    return pg_credit_points_take_back($user_id, $points, pg_order_log_number($order));
}

/**
 * The order lines and quantities an order screen refund by lines chose: the
 * ERP refund lines (erp_order_refund_lines()) mapped back to the order's
 * lines as a return maps them (pg_return_erp_line_map()). Empty when they do
 * not line up.
 *
 * @param int   $order_id
 * @param array $source      erp_order_refund_lines()
 * @param array $quantities  refund line id => quantity (erp_order_refund_amount())
 * @return array  order item id => quantity
 */
function pg_credit_points_erp_quantities($order_id, $source, array $quantities)
{
    $items = array();

    foreach (pg_credit_points_order_lines($order_id) as $line) {
        $items[(int) $line['order_item_id']] = (int) $line['product_id'];
    }

    $map = pg_return_erp_line_map($items, $source);
    $chosen = array();

    foreach ((array) $map as $item_id => $line_id) {
        if (isset($quantities[$line_id]) && ((int) $quantities[$line_id] > 0)) {
            $chosen[(int) $item_id] = (int) $quantities[$line_id];
        }
    }

    return $chosen;
}

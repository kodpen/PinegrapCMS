<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A marketplace account's Pricing tab and a listing's own price
 * (2026.11.0): the tab's fields read into marketplace_price_rules rows,
 * whether a save moves the prices, and the one-time requeue a price-moving
 * save or a change of the shop's tax or of an exchange rate asks for, done by the general job in
 * batches instead of in the request; a listing's own price and strategy in marketplace_price_state.
 *
 * The functions above the "readers and writers" line are pure.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/marketplace_pricing.php');

/** marketplace_price_state.strategy: the rules' price only (the default). */
define('MP_PRICING_STRATEGY_FIXED', 0);

/** marketplace_price_state.strategy: one step under the seller holding the buybox, never under the floor. */
define('MP_PRICING_STRATEGY_WIN', 1);

/** marketplace_price_state.strategy: a step up a day while the buybox is ours. */
define('MP_PRICING_STRATEGY_GROW', 2);

/** The listings one requeue statement covers. */
define('MP_PRICING_REQUEUE_BATCH', 500);

/** The general job's seconds a tick for the requeue. */
define('MP_PRICING_REQUEUE_BUDGET', 5);

/**
 * A typed figure in hundredths (a percent in hundredths of a percent, money
 * in minor units), or null when the box is empty.
 *
 * @param mixed $value
 * @return int|null
 */
function mp_pricing_settings_hundredths($value)
{
    if (!is_scalar($value) || (trim((string) $value) === '')) {
        return null;
    }

    return (int) round(pg_parse_amount($value) * 100);
}

/**
 * Whether a typed figure reads as a number: empty, or digits with no
 * letter among them (a percent or currency sign after it is fine), so a
 * word typed in a box is refused instead of being stored as zero.
 *
 * @param mixed $value
 * @return bool
 */
function mp_pricing_settings_is_figure($value)
{
    if (!is_scalar($value) || (trim((string) $value) === '')) {
        return true;
    }

    return (bool) preg_match('/[0-9]/', (string) $value) && !preg_match('/\p{L}/u', (string) $value);
}

/**
 * The posted value at an index of a posted list, or ''.
 *
 * @param array  $input
 * @param string $key
 * @param int    $index
 * @return string
 */
function mp_pricing_settings_list_value($input, $key, $index)
{
    $list = (isset($input[$key]) && is_array($input[$key])) ? array_values($input[$key]) : array();

    return (isset($list[$index]) && is_scalar($list[$index])) ? (string) $list[$index] : '';
}

/**
 * The Pricing tab as posted, read into the account's rule rows: its own row
 * first, then a row per category or brand rule. An empty rule line is
 * dropped; an empty box takes its default.
 *
 * Fields: pr_percent, pr_fixed, pr_rounding, pr_try (the Try first switch),
 * pr_step with pr_step_unit ('amount' or 'percent'), pr_margin, pr_grow, and the lists pr_rule_scope ("c:<group id>"
 * or "b:<brand>"), pr_rule_percent, pr_rule_fixed, pr_rule_rounding.
 *
 * @param array $input         $_POST
 * @param int[] $category_ids  the product groups that exist
 * @return array ['rules' => rows, 'errors' => field => message]
 */
function mp_pricing_settings_parse($input, $category_ids)
{
    $input = is_array($input) ? $input : array();
    $errors = array();
    $categories = array_flip(array_map('intval', (array) $category_ids));

    $figure = function ($key, $default, $min, $max, $message, $money = false) use ($input, &$errors) {
        $value = mp_pricing_settings_hundredths($input[$key] ?? null);

        if ($value === null) {
            return $default;
        }

        if (!mp_pricing_settings_is_figure($input[$key]) || ($value < $min) || ($value > $max)) {
            $errors[$key] = $message;
        } elseif ($money && (($refusal = pg_money_decimals_refusal(lang('Amount'), $input[$key], pg_shop_currency_code())) !== '')) {
            $errors[$key] = $refusal;
        }

        return $value;
    };

    $step_unit = (($input['pr_step_unit'] ?? '') === 'percent') ? MP_PRICING_STEP_PERCENT : MP_PRICING_STEP_AMOUNT;
    $percent_message = lang('A percent from -90 to 1000.');
    $amount_message = lang('An amount up to 1,000,000.');

    $account = array(
        'scope' => MP_PRICING_SCOPE_ACCOUNT,
        'scope_id' => 0,
        'scope_key' => '',
        'percent' => $figure('pr_percent', 0, -9000, 100000, $percent_message),
        'fixed' => $figure('pr_fixed', 0, -100000000, 100000000, $amount_message, true),
        'rounding' => mp_pricing_rounding($input['pr_rounding'] ?? 'none'),
        // The switch posts nothing when it is off; a form that never drew
        // it (no pr_step either) keeps try first on.
        'robot' => (!empty($input['pr_try']) || !array_key_exists('pr_step', $input))
            ? MP_PRICING_ROBOT_TRY : MP_PRICING_ROBOT_ON,
        'step_unit' => $step_unit,
        'step' => ($step_unit === MP_PRICING_STEP_PERCENT)
            ? $figure('pr_step', 100, 1, 1000, lang('A step from 0.01 to 10 percent.'))
            : $figure('pr_step', 100, 1, 100000000, lang('A step of more than zero.')),
        'min_margin' => $figure('pr_margin', MP_PRICING_DEFAULT_MARGIN, 0, 9000, lang('A margin from 0 to 90 percent.')),
        'grow_cap' => $figure('pr_grow', 1000, 0, 10000, lang('A limit from 0 to 100 percent.')),
    );

    $rules = array($account);
    $seen = array();
    $count = (isset($input['pr_rule_scope']) && is_array($input['pr_rule_scope'])) ? count($input['pr_rule_scope']) : 0;

    for ($i = 0; $i < $count; $i++) {
        $scope = trim(mp_pricing_settings_list_value($input, 'pr_rule_scope', $i));

        if ($scope === '') {
            continue;
        }

        $field = 'pr_rule_' . $i;
        $row = array('scope' => MP_PRICING_SCOPE_BRAND, 'scope_id' => 0, 'scope_key' => '');

        if (strpos($scope, 'c:') === 0) {
            $row['scope'] = MP_PRICING_SCOPE_CATEGORY;
            $row['scope_id'] = (int) substr($scope, 2);

            if (!isset($categories[$row['scope_id']])) {
                $errors[$field] = lang('That category no longer exists.');
            }
        } else {
            $row['scope_key'] = trim((strpos($scope, 'b:') === 0) ? substr($scope, 2) : $scope);

            if (($row['scope_key'] === '') || (mb_strlen($row['scope_key']) > 100)) {
                $errors[$field] = lang('A brand of 1 to 100 characters.');
            }
        }

        $key = $row['scope'] . '|' . $row['scope_id'] . '|' . mp_pricing_brand_key($row['scope_key']);

        if (isset($seen[$key]) && !isset($errors[$field])) {
            $errors[$field] = lang('This category or brand has a rule already.');
        }

        $seen[$key] = true;

        $typed_percent = mp_pricing_settings_list_value($input, 'pr_rule_percent', $i);
        $typed_fixed = mp_pricing_settings_list_value($input, 'pr_rule_fixed', $i);
        $row['percent'] = (int) mp_pricing_settings_hundredths($typed_percent);
        $row['fixed'] = (int) mp_pricing_settings_hundredths($typed_fixed);
        $row['rounding'] = mp_pricing_rounding(mp_pricing_settings_list_value($input, 'pr_rule_rounding', $i));

        if (!mp_pricing_settings_is_figure($typed_percent) || ($row['percent'] < -9000) || ($row['percent'] > 100000)) {
            $errors[$field] = $percent_message;
        } elseif (!mp_pricing_settings_is_figure($typed_fixed) || (abs($row['fixed']) > 100000000)) {
            $errors[$field] = $amount_message;
        } elseif (($refusal = pg_money_decimals_refusal(lang('Amount'), $typed_fixed, pg_shop_currency_code())) !== '') {
            $errors[$field] = $refusal;
        }

        $rules[] = $row;
    }

    return array('rules' => $rules, 'errors' => $errors);
}

/**
 * Whether parsed rows are what an account with no rows means: no rule, the
 * account's row at its defaults. A save of the drawer that left the tab
 * alone then writes nothing, so the site price goes out as before.
 *
 * @param array $rules  mp_pricing_settings_parse()['rules']
 * @return bool
 */
function mp_pricing_settings_is_default($rules)
{
    $rules = array_values((array) $rules);

    if (count($rules) !== 1) {
        return false;
    }

    $defaults = mp_pricing_settings_parse(array(), array())['rules'][0];

    foreach ($defaults as $column => $value) {
        if (!isset($rules[0][$column]) || ((string) $rules[0][$column] !== (string) $value)) {
            return false;
        }
    }

    return true;
}

/**
 * The figures of an account's rows that move a channel price, keyed by
 * scope: percent, fixed and rounding of every row, and on the account's row
 * the margin (the floor) and whether the robot sends: while it does, its
 * price goes out in place of the rules' (mp_repricer_send_price()), so
 * switching it to or from sending moves every price it set. While it sends,
 * Grow while winning's limit too: the robot's price is held under it at send
 * time, so a lower limit moves the prices over it.
 *
 * @param array $rules
 * @return array
 */
function mp_pricing_settings_price_keys($rules)
{
    $keys = array();

    foreach ((array) $rules as $rule) {
        $scope = (int) ($rule['scope'] ?? 0);
        $key = $scope . '|' . (int) ($rule['scope_id'] ?? 0) . '|' . mp_pricing_brand_key((string) ($rule['scope_key'] ?? ''));

        $keys[$key] = (int) ($rule['percent'] ?? 0) . '|' . (int) ($rule['fixed'] ?? 0) . '|'
            . mp_pricing_rounding($rule['rounding'] ?? 'none')
            . (($scope === MP_PRICING_SCOPE_ACCOUNT) ? '|' . (int) ($rule['min_margin'] ?? MP_PRICING_DEFAULT_MARGIN)
                . '|' . (((int) ($rule['robot'] ?? MP_PRICING_ROBOT_OFF) === MP_PRICING_ROBOT_ON)
                    ? 'sends|' . (int) ($rule['grow_cap'] ?? 1000) : 'holds') : '');
    }

    ksort($keys);

    return $keys;
}

/**
 * Whether going from one set of an account's rows to another moves its
 * channel prices, so they are sent again.
 *
 * @param array $before  stored rows
 * @param array $after   rows to store
 * @return bool
 */
function mp_pricing_settings_changed($before, $after)
{
    return mp_pricing_settings_price_keys($before) !== mp_pricing_settings_price_keys($after);
}

/**
 * The requeue state with an account marked from its first listing.
 *
 * @param array $state       account id => ['after' => product id, 'at' => time]
 * @param int   $account_id
 * @param int   $now
 * @param int   $level       mp_pricing_tax_level() of a tax move, 0 for every listing
 * @return array
 */
function mp_pricing_requeue_mark($state, $account_id, $now, $level = 0)
{
    $state = is_array($state) ? $state : array();
    $key = (string) (int) $account_id;

    // A pass still to be made keeps the listings it was to send.
    $level = isset($state[$key]) ? min((int) $level, (int) ($state[$key]['level'] ?? 0)) : (int) $level;
    $state[$key] = array('after' => 0, 'at' => (int) $now) + (($level > 0) ? array('level' => $level) : array());

    return $state;
}

/**
 * The requeue state after a batch of an account: moved on to the last
 * listing queued, or dropped when the pass is through. A mark newer than
 * the pass ('at' changed: the rules changed again meanwhile) is left as it
 * is, so the listings are queued once more from the start.
 *
 * @param array $state
 * @param int   $account_id
 * @param int   $at       the mark the pass started from
 * @param int   $last_id  the last product id queued
 * @param bool  $through
 * @return array
 */
function mp_pricing_requeue_step($state, $account_id, $at, $last_id, $through)
{
    $state = is_array($state) ? $state : array();
    $key = (string) (int) $account_id;

    if (!isset($state[$key]) || ((int) $state[$key]['at'] !== (int) $at)) {
        return $state;
    }

    if ($through) {
        unset($state[$key]);
    } else {
        $state[$key]['after'] = (int) $last_id;
    }

    return $state;
}

/**
 * The shop's tax as the prices sent hold it, for comparing: '' while the
 * shop charges none, 'none' while it has no rate of its own, else that rate;
 * where the rate comes from the EU list, the standard and the reduced rate
 * ("19.000/7.000"), so either one moving sends the listings again. A shop
 * whose prices hold their tax has " in" behind the rate: the setting moves
 * the price sent as a rate does. Pure.
 *
 * @param array $state  mp_shop_tax_state()
 * @return string
 */
function mp_pricing_tax_key($state)
{
    if (empty($state['enabled'])) {
        return '';
    }

    if (!isset($state['zone_rate']) || ($state['zone_rate'] === false)) {
        return 'none';
    }

    $key = number_format((float) $state['zone_rate'], 3, '.', '');

    if ((string) ($state['list_country'] ?? '') !== '') {
        $key .= '/' . number_format((float) pg_shop_own_product_rate($state, null, 'reduced'), 3, '.', '');
    }

    return empty($state['include']) ? $key : $key . ' in';
}

/**
 * Whether a key is a shop's whose prices hold their tax. Pure.
 *
 * @param string $key mp_pricing_tax_key()
 * @return bool
 */
function mp_pricing_tax_key_inside($key)
{
    return substr((string) $key, -3) === ' in';
}

/**
 * Whether the columns of a product import file hold a product's tax: a
 * marketplace is sent the price with the tax and the rate, so a file that
 * changes either changes what it is sent. Pure.
 *
 * @param array $column_names the file's column names
 * @return bool
 */
function mp_pricing_tax_columns($column_names)
{
    return (bool) array_intersect(array('tax_rate', 'taxable'), (array) $column_names);
}

/**
 * The accounts whose listings hold another tax than the shop charges now,
 * and the taxes to remember. An account met for the first time is only
 * remembered; one that is not in the list (paused, or sending no prices)
 * keeps the tax it was last sent, so it is found when it sends again. Pure.
 *
 * @param array  $known        account id => mp_pricing_tax_key() last sent
 * @param int[]  $account_ids  the accounts sending prices now
 * @param string $key          mp_pricing_tax_key() now
 * @return array array(account ids to send again, the taxes to remember)
 */
function mp_pricing_tax_moved($known, $account_ids, $key)
{
    $known = is_array($known) ? $known : array();
    $moved = array();

    foreach ((array) $account_ids as $account_id) {
        $id = (string) (int) $account_id;

        if (isset($known[$id]) && ((string) $known[$id] !== (string) $key)) {
            $moved[] = (int) $account_id;
        }

        $known[$id] = (string) $key;
    }

    return array($moved, $known);
}

/**
 * The currency an account's prices are converted to when they are sent, as
 * its connector chooses it: '' when nothing is converted (a marketplace that
 * sells in the shop's own currency, or an account not set up yet), '*' when
 * only the marketplace, or the feeds' market, tells it. Pure.
 *
 * @param array $account provider, credentials (decoded)
 * @return string
 */
function mp_pricing_rate_currency($account)
{
    $credentials = (isset($account['credentials']) && is_array($account['credentials'])) ? $account['credentials'] : array();
    $stored = function ($key) use ($credentials) {
        return (isset($credentials[$key]) && is_string($credentials[$key])) ? $credentials[$key] : '';
    };

    switch ((string) ($account['provider'] ?? '')) {
        case 'ebay':
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/ebay.php');
            $sites = pg_ebay_sites();

            return (string) ($sites[$stored('site')] ?? $sites['EBAY_US'])['currency'];

        case 'amazon':
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/amazon.php');

            return (string) (pg_amazon_marketplaces()[$stored('marketplace')]['currency'] ?? '');

        case 'tiktok_shop':
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/tiktok_shop.php');

            return (string) (pg_tiktok_shop_markets()[pg_tiktok_shop_shop_parts($stored('shop'))['region']] ?? '');

        case 'etsy':
        case 'merchant_center':
            return '*';
    }

    return '';
}

/**
 * The accounts whose prices were worked out with one of the rates that
 * moved. Pure.
 *
 * @param array    $accounts mp_accounts()
 * @param string[] $codes    the currencies whose rate moved
 * @return int[]
 */
function mp_pricing_rate_accounts($accounts, $codes)
{
    $codes = array_map('strtoupper', array_map('strval', (array) $codes));
    $moved = array();

    foreach ((array) $accounts as $account) {
        $currency = $codes ? mp_pricing_rate_currency($account) : '';

        if (($currency === '*') || (($currency !== '') && in_array($currency, $codes, true))) {
            $moved[] = (int) $account['id'];
        }
    }

    return $moved;
}

/**
 * The strategies a marketplace offers, strategy => label. Win and Grow
 * while winning work from a buybox read, which Trendyol answers; every
 * other marketplace (n11) keeps the rules' price.
 *
 * @param string $provider
 * @return array
 */
function mp_pricing_strategies($provider)
{
    $strategies = array(MP_PRICING_STRATEGY_FIXED => lang('Fixed'));

    if ((string) $provider === 'trendyol') {
        $strategies[MP_PRICING_STRATEGY_WIN] = lang('Win');
        $strategies[MP_PRICING_STRATEGY_GROW] = lang('Grow while winning');
    }

    return $strategies;
}

/**
 * A listing's own price and strategy as typed in its row: an empty price is
 * by the rules (0); a strategy the marketplace does not offer is Fixed.
 *
 * @param mixed  $own_price
 * @param mixed  $strategy
 * @param string $provider
 * @return array ['own_price' => int, 'strategy' => int, 'error' => string]
 */
function mp_pricing_listing_parse($own_price, $strategy, $provider)
{
    $strategy = (is_scalar($strategy) && ctype_digit((string) $strategy)) ? (int) $strategy : MP_PRICING_STRATEGY_FIXED;
    $answer = array(
        'own_price' => 0,
        'strategy' => array_key_exists($strategy, mp_pricing_strategies($provider)) ? $strategy : MP_PRICING_STRATEGY_FIXED,
        'error' => '',
    );

    $price = mp_pricing_settings_hundredths($own_price);

    if ($price === null) {
        return $answer;
    }

    if (($price <= 0) || ($price > 100000000)) {
        $answer['error'] = lang('Own price: an amount over zero and up to 1,000,000, or empty to price by the rules.');
        return $answer;
    }

    $answer['error'] = pg_money_decimals_refusal(lang('Own price'), $own_price, pg_shop_currency_code());

    if ($answer['error'] !== '') {
        return $answer;
    }

    $answer['own_price'] = $price;

    return $answer;
}

/**
 * Whether a listing's row save changes the price it sends, so it is queued
 * again: a typed price set, changed or cleared, or the strategy changed
 * while the robot holds a price for it (mp_repricer_send_price() sends that
 * price only on Win and Grow while winning). A strategy changed with no
 * robot price yet waits for the robot's next pass.
 *
 * @param array $before     mp_pricing_product_figures(): own_price, strategy, robot_price
 * @param int   $own_price  as saved, 0 by the rules
 * @param int   $strategy   as saved
 * @return bool
 */
function mp_pricing_listing_moves($before, $own_price, $strategy)
{
    if ((int) ($before['own_price'] ?? 0) !== (int) $own_price) {
        return true;
    }

    return ((int) ($before['strategy'] ?? 0) !== (int) $strategy) && ((int) ($before['robot_price'] ?? 0) > 0);
}

/* ------------------------------------------------------ readers and writers */

/**
 * Store an account's rows: each one written over the row of its scope, and
 * the account's rows the tab no longer has removed.
 *
 * @param int   $account_id
 * @param array $rules    mp_pricing_settings_parse()['rules']
 * @param int   $user_id
 * @return bool  false when a statement failed
 */
function mp_pricing_settings_save($account_id, $rules, $user_id)
{
    $account_id = (int) $account_id;
    $keep = array();
    $ok = true;
    // Before step 11.0.259 has run, the step is an amount and has no column
    // of its unit.
    $unit_column = mp_pricing_step_unit_ready() ? 'step_unit, ' : '';

    foreach ((array) $rules as $rule) {
        $own = ((int) $rule['scope'] === MP_PRICING_SCOPE_ACCOUNT);

        $ok = (db_q("INSERT INTO marketplace_price_rules
                (account_id, scope, scope_id, scope_key, percent, fixed, rounding, robot, step, " . $unit_column . "min_margin, grow_cap, updated_at, updated_by)
            VALUES ('" . $account_id . "', '" . (int) $rule['scope'] . "', '" . (int) $rule['scope_id'] . "',
                '" . e((string) $rule['scope_key']) . "', '" . (int) $rule['percent'] . "', '" . (int) $rule['fixed'] . "',
                '" . e(mp_pricing_rounding($rule['rounding'])) . "',
                '" . ($own ? (int) $rule['robot'] : 0) . "', '" . ($own ? (int) $rule['step'] : 100) . "', " . ($unit_column !== ''
                    ? "'" . ($own ? (int) ($rule['step_unit'] ?? 0) : 0) . "', " : '') . "
                '" . ($own ? (int) $rule['min_margin'] : MP_PRICING_DEFAULT_MARGIN) . "', '" . ($own ? (int) $rule['grow_cap'] : 1000) . "',
                UNIX_TIMESTAMP(), '" . (int) $user_id . "')
            ON DUPLICATE KEY UPDATE scope_key = VALUES(scope_key), percent = VALUES(percent), fixed = VALUES(fixed),
                rounding = VALUES(rounding), robot = VALUES(robot), step = VALUES(step), " . (($unit_column !== '')
                    ? 'step_unit = VALUES(step_unit), ' : '') . "min_margin = VALUES(min_margin),
                grow_cap = VALUES(grow_cap), updated_at = VALUES(updated_at), updated_by = VALUES(updated_by)") !== false) && $ok;

        $keep[] = "((scope = '" . (int) $rule['scope'] . "') AND (scope_id = '" . (int) $rule['scope_id'] . "')
            AND (scope_key = '" . e((string) $rule['scope_key']) . "'))";
    }

    // Only once every row is written, so a failed write leaves the old
    // rules standing instead of fewer.
    if ($ok) {
        $ok = db_q("DELETE FROM marketplace_price_rules WHERE (account_id = '" . $account_id . "')"
            . ($keep ? " AND NOT (" . implode(' OR ', $keep) . ")" : '')) !== false;
    }

    return $ok;
}

/**
 * The categories a rule can name, from the product group rows: id => name
 * with its parents. A group in the Recycle Bin is left out, unless a rule
 * names it: that rule still prices the products listed in the group, so it
 * is shown with the bin said beside its name. Pure but for lang().
 *
 * @param array $rows       id, name, parent_id and, where the bin is there, recycled
 * @param array $ruled_ids  the categories a rule names
 * @return array
 */
function mp_pricing_settings_category_names($rows, $ruled_ids)
{
    $by_id = array();
    $ruled = array_flip(array_map('intval', (array) $ruled_ids));

    foreach ((array) $rows as $row) {
        $by_id[(int) $row['id']] = $row;
    }

    $names = array();

    foreach ($by_id as $id => $row) {
        $binned = !empty($row['recycled']);

        if ($binned && !isset($ruled[$id])) {
            continue;
        }

        $path = array((string) $row['name']);
        $seen = array($id => true);
        $parent = (int) $row['parent_id'];

        while (($parent > 0) && isset($by_id[$parent]) && !isset($seen[$parent])) {
            $seen[$parent] = true;
            array_unshift($path, (string) $by_id[$parent]['name']);
            $parent = (int) $by_id[$parent]['parent_id'];
        }

        $names[$id] = implode(' › ', $path) . ($binned ? ' (' . lang('In the Recycle Bin') . ')' : '');
    }

    return $names;
}

/**
 * The categories a rule can name (mp_pricing_settings_category_names()), in
 * name order.
 *
 * @return array
 */
function mp_pricing_settings_categories()
{
    $names = mp_pricing_settings_category_names(
        db_items("SELECT id, name, parent_id" . (pg_catalog_bin_ready() ? ", recycled" : "") . " FROM product_groups ORDER BY name"),
        db_values("SELECT DISTINCT scope_id FROM marketplace_price_rules WHERE scope = '" . MP_PRICING_SCOPE_CATEGORY . "'"));

    uasort($names, function ($a, $b) {
        return pg_geo_label_compare($a, $b, true);
    });

    return $names;
}

/**
 * The brands the shop's products carry, for the rule's picker.
 *
 * @return string[]
 */
function mp_pricing_settings_brands()
{
    return array_map('strval', (array) db_values("SELECT DISTINCT TRIM(brand) AS brand FROM products
        WHERE (brand IS NOT NULL) AND (TRIM(brand) <> '') ORDER BY brand LIMIT 1000"));
}

/**
 * Write a listing's own price and strategy.
 *
 * @param int $account_id
 * @param int $product_id
 * @param int $own_price  minor units, 0 by the rules
 * @param int $strategy
 * @return bool
 */
function mp_pricing_listing_save($account_id, $product_id, $own_price, $strategy)
{
    return db_q("INSERT INTO marketplace_price_state (account_id, product_id, strategy, own_price, updated_at)
        VALUES ('" . (int) $account_id . "', '" . (int) $product_id . "', '" . (int) $strategy . "',
            '" . max(0, (int) $own_price) . "', UNIX_TIMESTAMP())
        ON DUPLICATE KEY UPDATE strategy = VALUES(strategy), own_price = VALUES(own_price),
            updated_at = VALUES(updated_at)") !== false;
}

/**
 * The file the requeue state is kept in.
 *
 * @return string
 */
function mp_pricing_requeue_file()
{
    return PG_FUNCTIONS_DIR . '/data/temp/mp_pricing_requeue.json';
}

/**
 * Change the requeue state under a lock.
 *
 * @param callable $change  state => state
 * @return bool
 */
function mp_pricing_requeue_update($change)
{
    $handle = @fopen(mp_pricing_requeue_file(), 'c+');

    if (!$handle) {
        return false;
    }

    $ok = false;

    if (@flock($handle, LOCK_EX)) {
        $state = @json_decode((string) stream_get_contents($handle), true);
        $state = $change(is_array($state) ? $state : array());

        ftruncate($handle, 0);
        rewind($handle);
        $ok = fwrite($handle, (string) json_encode($state)) !== false;
        fflush($handle);
        flock($handle, LOCK_UN);
    }

    fclose($handle);

    return $ok;
}

/**
 * Ask for an account's listings to be sent again, by the general job.
 *
 * @param int $account_id
 * @param int $level       mp_pricing_tax_level(), 0 for every active listing
 * @return bool
 */
function mp_pricing_requeue_request($account_id, $level = 0)
{
    return mp_pricing_requeue_update(function ($state) use ($account_id, $level) {
        return mp_pricing_requeue_mark($state, $account_id, time(), $level);
    });
}

/**
 * Ask for the listings again of every account whose prices were sent with
 * another tax than the shop charges now. A tax zone's rate, its countries,
 * the store's country and the Tax switch all move the price with tax inside
 * (mp_product_price()) without any product being saved, and are written by
 * several screens; so the general job compares instead of each writer
 * telling it.
 *
 * An account sent without tax until the shop took its rate from the EU list,
 * or with the rate of another state than the shop's own, is also remembered
 * with the day and what changed, for mp_pricing_tax_notes().
 *
 * @return int  the accounts asked for
 */
function mp_pricing_requeue_tax_check()
{
    if (!mp_pricing_ready()) {
        return 0;
    }

    $accounts = db_values("SELECT id FROM marketplace_accounts WHERE (status = 'active') AND (push_price = 1)");

    if (!$accounts) {
        return 0;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/connectors/base.php');

    $file = PG_FUNCTIONS_DIR . '/data/temp/mp_pricing_tax.json';
    $known = @json_decode((string) @file_get_contents($file), true);
    $key = mp_pricing_tax_key(mp_shop_tax_state());
    list($moved, $now) = mp_pricing_tax_moved($known, $accounts, $key);

    foreach ($moved as $account_id) {
        if (!mp_pricing_requeue_request($account_id, mp_pricing_tax_level($known[(string) $account_id], $key))) {
            // Not remembered, so the next tick asks again.
            return 0;
        }
    }

    $noted = array();
    $country_key = $moved ? mp_pricing_tax_country_key() : '';

    foreach ($moved as $account_id) {
        if (mp_pricing_tax_from_list($known[(string) $account_id], $key)) {
            $noted[(string) $account_id] = array('at' => time()) + mp_pricing_tax_counts($account_id);
        } elseif (mp_pricing_tax_from_state($known[(string) $account_id], $key, $country_key)) {
            $noted[(string) $account_id] = array('at' => time(), 'state' => 1) + mp_pricing_tax_counts($account_id, $key);
        }
    }

    if ($noted) {
        $sent = @json_decode((string) @file_get_contents(mp_pricing_tax_note_file()), true);
        @file_put_contents(mp_pricing_tax_note_file(), json_encode($noted + (is_array($sent) ? $sent : array())), LOCK_EX);

        // System Status carries the same note.
        if (function_exists('pg_system_status_forget')) {
            pg_system_status_forget();
        }
    }

    if ($now !== $known) {
        @file_put_contents($file, json_encode($now), LOCK_EX);
    }

    return count($moved);
}

/**
 * What each account's price send with the EU list's rate changed: account id
 * => ['at' => unix time] and mp_pricing_tax_counts().
 *
 * @return string
 */
function mp_pricing_tax_note_file()
{
    return PG_FUNCTIONS_DIR . '/data/temp/mp_pricing_tax_note.json';
}

/**
 * Whether prices sent without tax hold the EU list's rate now. Never where
 * the shop's prices hold their tax: the price sent stays the stored one. Pure.
 *
 * @param string $known mp_pricing_tax_key() the account was last sent
 * @param string $key   mp_pricing_tax_key() now
 * @return bool
 */
function mp_pricing_tax_from_list($known, $key)
{
    return ((string) $known === 'none') && (strpos((string) $key, '/') !== false) && !mp_pricing_tax_key_inside($key);
}

/**
 * Whether prices sent with the country's first tax zone go out with the rate
 * of the shop's own state now, or without tax where that state is in no
 * zone. A rate changed in the shop's own zone is no such move, and prices
 * that hold their tax are sent as they are stored. Pure.
 *
 * @param string|null $known       mp_pricing_tax_key() the account was last sent
 * @param string      $key         mp_pricing_tax_key() now
 * @param string      $country_key mp_pricing_tax_country_key()
 * @return bool
 */
function mp_pricing_tax_from_state($known, $key, $country_key)
{
    return ($known !== null) && ((string) $known === (string) $country_key) && ((string) $key !== (string) $country_key)
        && !in_array('', array((string) $known, (string) $key), true)
        && (strpos($known . $key, '/') === false) && !mp_pricing_tax_key_inside($key);
}

/**
 * mp_pricing_tax_key() as it would be with the shop's state not known.
 *
 * @return string
 */
function mp_pricing_tax_country_key()
{
    $tax = mp_shop_tax_state();

    return mp_pricing_tax_key(array('zone_rate' => ($tax['country'] === '') ? false : get_tax_rate_for_address($tax['country'], ''), 'list_country' => '') + $tax);
}

/**
 * Which listings a move of the shop's tax leaves as they are, as a level for
 * the requeue: 1 those with a price typed on them, which holds its tax
 * already; 2 also a product without tax or with a rate of its own of 0; 3
 * also the zero class, which a tax zone does not know. Pure.
 *
 * @param string $known mp_pricing_tax_key() before
 * @param string $key   mp_pricing_tax_key() now
 * @return int
 */
function mp_pricing_tax_level($known, $key)
{
    if (((string) $known === '') || ((string) $key === '')) {
        return 1;
    }

    $no_zone = function ($value) {
        return ($value === 'none') || (strpos($value, '/') !== false);
    };

    return ($no_zone((string) $known) && $no_zone((string) $key)) ? 3 : 2;
}

/**
 * The SQL condition of mp_pricing_tax_level() on a listing (map) and its
 * product (products), '' for level 0: every listing.
 *
 * @param int $level
 * @return string
 */
function mp_pricing_tax_level_sql($level)
{
    $sql = '';

    if ($level >= 1) {
        $sql .= " AND NOT EXISTS (SELECT 1 FROM marketplace_price_state AS own
            WHERE (own.account_id = map.account_id) AND (own.product_id = map.product_id) AND (own.own_price > 0))";
    }

    if ($level >= 2) {
        $sql .= " AND (products.taxable = 1) AND ((products.tax_rate IS NULL) OR (products.tax_rate > 0))";
    }

    if (($level >= 3) && pg_schema_has('products', 'tax_class')) {
        $sql .= " AND ((products.tax_rate IS NOT NULL) OR (products.tax_class <> 'zero'))";
    }

    return $sql;
}

/**
 * What a price send with the EU list's rate, or with the rate of the shop's
 * own state, changes on an account: the listings whose price moves, those of
 * them a rule marks up, and the listings that keep the price typed on them.
 *
 * @param int    $account_id
 * @param string $state_key  mp_pricing_tax_key() of the own state, '' for the list's rate
 * @return array ['changed' => int, 'marked' => int, 'own' => int]
 */
function mp_pricing_tax_counts($account_id, $state_key = '')
{
    // From one zone's rate to another a product with a rate of its own stays;
    // where the shop's state has no tax it loses its tax as well.
    $moves = ($state_key === '') ? mp_pricing_tax_level_sql(3)
        : mp_pricing_tax_level_sql(2) . (($state_key === 'none') ? '' : ' AND (products.tax_rate IS NULL)');
    $from = "FROM marketplace_product_map AS map
        INNER JOIN products ON products.id = map.product_id
        WHERE (map.account_id = '" . (int) $account_id . "') AND (map.status = 'active')";
    $counts = array(
        'changed' => 0,
        'marked' => 0,
        'own' => (int) db_value("SELECT COUNT(*) FROM marketplace_product_map AS map
            INNER JOIN marketplace_price_state AS own
                ON (own.account_id = map.account_id) AND (own.product_id = map.product_id)
            WHERE (map.account_id = '" . (int) $account_id . "') AND (map.status = 'active') AND (own.own_price > 0)"),
    );
    $rules = mp_pricing_account_rules($account_id);

    if (!array_filter($rules, 'mp_pricing_rule_marks_up')) {
        $counts['changed'] = (int) db_value("SELECT COUNT(*) " . $from . $moves);

        return $counts;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/marketplace_repricing.php');

    $groups = mp_repricing_groups($account_id, $rules);
    $parents = $groups ? mp_pricing_group_parents() : array();

    foreach ((array) db_items("SELECT products.id, products.brand " . $from . $moves) as $row) {
        $chains = isset($groups[(int) $row['id']]) ? mp_pricing_group_chains($groups[(int) $row['id']], $parents) : array();
        $counts['changed']++;
        $counts['marked'] += mp_pricing_rule_marks_up(mp_pricing_pick_rule($rules, $chains, (string) $row['brand'])) ? 1 : 0;
    }

    return $counts;
}

/**
 * Whether a price rule asks more than the site price. Pure.
 *
 * @param array|null $rule marketplace_price_rules row
 * @return bool
 */
function mp_pricing_rule_marks_up($rule)
{
    return is_array($rule) && (((int) ($rule['percent'] ?? 0) > 0) || ((int) ($rule['fixed'] ?? 0) > 0));
}

/**
 * What an account's note says of a price send that puts the EU list's rate
 * into prices sent without tax, or the rate of the shop's own state in place
 * of another's: 'waits' until the scheduled job asks for it,
 * 'sent' for 14 days after, else ''. Pure.
 *
 * @param string|null $known mp_pricing_tax_key() last sent, null when never sent
 * @param string      $key   mp_pricing_tax_key() now
 * @param int         $sent  when it was sent, 0 for never
 * @param int         $now   unix time
 * @param bool        $from_state mp_pricing_tax_from_state()
 * @param bool        $was_state  the send noted was one to the own state's rate
 * @return string
 */
function mp_pricing_tax_note_state($known, $key, $sent, $now, $from_state = false, $was_state = false)
{
    if ($from_state || mp_pricing_tax_from_list($known, $key)) {
        return 'waits';
    }

    return ((int) $sent > 0) && ((int) $now - (int) $sent < 14 * 86400) && ($was_state !== (strpos((string) $key, '/') !== false)) ? 'sent' : '';
}

/**
 * The accounts whose prices take the EU list's rate for the first time, or
 * the rate of the shop's own state in place of another's, for
 * the account's card and for System Status: account id => ['name', 'text'
 * (plain), 'marked', 'own']. An account none of whose prices moves is left
 * out.
 *
 * @return array
 */
function mp_pricing_tax_notes()
{
    if (!mp_pricing_ready()) {
        return array();
    }

    $accounts = (array) db_items("SELECT id, name FROM marketplace_accounts
        WHERE (status = 'active') AND (push_price = 1) ORDER BY id");

    if (!$accounts) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/connectors/base.php');

    $tax = mp_shop_tax_state();
    $key = mp_pricing_tax_key($tax);

    if (($key === '') || mp_pricing_tax_key_inside($key)) {
        return array();
    }

    $country_key = mp_pricing_tax_country_key();

    $known = @json_decode((string) @file_get_contents(PG_FUNCTIONS_DIR . '/data/temp/mp_pricing_tax.json'), true);
    $sent = @json_decode((string) @file_get_contents(mp_pricing_tax_note_file()), true);
    $rate = str_replace('.', pg_number_separators()['decimal'], format_tax_rate($tax['zone_rate']));
    $notes = array();

    foreach ($accounts as $account) {
        $id = (string) (int) $account['id'];
        $was = (isset($sent[$id]) && is_array($sent[$id])) ? $sent[$id] : array();
        $from_state = mp_pricing_tax_from_state($known[$id] ?? null, $key, $country_key);
        $state = mp_pricing_tax_note_state($known[$id] ?? null, $key, (int) ($was['at'] ?? 0), time(), $from_state, !empty($was['state']));

        if ($state === '') {
            continue;
        }

        $by_state = ($state === 'waits') ? $from_state : !empty($was['state']);
        $counts = ($state === 'waits') ? mp_pricing_tax_counts($id, $by_state ? $key : '') : $was;

        if (empty($counts['changed'])) {
            continue;
        }

        $changed = pg_format_number((int) $counts['changed'], 0);
        $marked = (int) ($counts['marked'] ?? 0);
        $own = (int) ($counts['own'] ?? 0);

        if ($by_state) {
            $text = array(($state === 'waits')
                ? lang(array(
                    'string' => 'The next run sends prices again, now with the tax rate of the shop\'s own state ({var:1}%). Listings that change: {var:2}.',
                    'vars'   => array($rate, $changed),
                ))
                : lang(array(
                    'string' => 'On {var:1} prices were sent again, now with the tax rate of the shop\'s own state ({var:2}%). Listings changed: {var:3}.',
                    'vars'   => array(pg_date_day_month((int) $was['at'], date('Y', (int) $was['at']) !== date('Y')), $rate, $changed),
                )));
        } else {
            $text = array(($state === 'waits')
                ? lang(array(
                    'string' => 'The next run sends prices again, now with the VAT the checkout adds ({var:1}% for a standard product). Listings that change: {var:2}.',
                    'vars'   => array($rate, $changed),
                ))
                : lang(array(
                    'string' => 'On {var:1} prices were sent again, now with the VAT the checkout adds ({var:2}% for a standard product). Listings changed: {var:3}.',
                    'vars'   => array(pg_date_day_month((int) $was['at'], date('Y', (int) $was['at']) !== date('Y')), $rate, $changed),
                )));

            $text[] = ($marked > 0)
                ? lang(array(
                    'string' => 'Marked up by your price rules: {var:1}. If you raised a rule or a price to cover VAT, lower it.',
                    'vars'   => array(pg_format_number($marked, 0)),
                ))
                : lang('If you raised a price to cover VAT, lower it.');
        }

        if ($own > 0) {
            $text[] = lang(array(
                'string' => 'Listings with their own price: {var:1}. These do not change.',
                'vars'   => array(pg_format_number($own, 0)),
            ));
        }

        $notes[(int) $id] = array('name' => (string) $account['name'], 'text' => implode(' ', $text), 'marked' => $marked, 'own' => $own);
    }

    return $notes;
}

/**
 * Ask for the listings again of the accounts that sell in a currency whose
 * exchange rate moved: a price is converted when it is sent, and no product
 * is saved when the rate moves. The writers of a rate tell it.
 *
 * @param string[] $codes the currencies whose rate moved
 * @return int  the accounts asked for
 */
function mp_pricing_requeue_rates($codes)
{
    if (!$codes || !mp_pricing_ready()) {
        return 0;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/connectors/base.php');

    $asked = 0;

    foreach (mp_pricing_rate_accounts(mp_accounts('', 'active'), $codes) as $account_id) {
        $asked += mp_pricing_requeue_request($account_id) ? 1 : 0;
    }

    return $asked;
}

/**
 * Whether an account waits for its requeue. A tick with nothing owed reads
 * one small file.
 *
 * @return bool
 */
function mp_pricing_requeue_due()
{
    $state = @json_decode((string) @file_get_contents(mp_pricing_requeue_file()), true);

    return is_array($state) && (count($state) > 0);
}

/**
 * The requeue pass: per marked account, its active listings in product id
 * order, a batch a statement, each queued unless a row waits for it that no
 * send has taken yet. An account that is paused, sends no prices or cannot
 * send them is dropped: nothing would go.
 *
 * @param int $seconds
 * @return int  the rows queued
 */
function mp_pricing_requeue_run($seconds = MP_PRICING_REQUEUE_BUDGET)
{
    $state = @json_decode((string) @file_get_contents(mp_pricing_requeue_file()), true);

    if (!is_array($state) || !$state || !mp_pricing_ready()) {
        return 0;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/connectors/base.php');

    $deadline = microtime(true) + max(1, (int) $seconds);
    $queued = 0;

    foreach ($state as $key => $mark) {
        $account_id = (int) $key;
        $at = (int) ($mark['at'] ?? 0);
        $after = (int) ($mark['after'] ?? 0);
        $only = mp_pricing_tax_level_sql((int) ($mark['level'] ?? 0));
        $account = db_item("SELECT id, provider, status, push_price FROM marketplace_accounts
            WHERE id = '" . $account_id . "'");

        if (!$account || ($account['status'] !== 'active') || empty($account['push_price'])
            || !mp_can((string) $account['provider'], 'push_stock_price')) {
            mp_pricing_requeue_update(function ($state) use ($account_id, $at) {
                return mp_pricing_requeue_step($state, $account_id, $at, 0, true);
            });
            continue;
        }

        while (microtime(true) < $deadline) {
            $ids = array_map('intval', (array) db_values("SELECT map.product_id FROM marketplace_product_map AS map
                " . (($only !== '') ? "INNER JOIN products ON products.id = map.product_id" : "") . "
                WHERE (map.account_id = '" . $account_id . "') AND (map.status = 'active') AND (map.product_id > '" . $after . "')" . $only . "
                ORDER BY map.product_id LIMIT " . MP_PRICING_REQUEUE_BATCH));

            if ($ids && (db_q("INSERT INTO marketplace_sync_queue
                    (account_id, product_id, operation, priority, status, run_after, created_timestamp, updated_timestamp)
                SELECT map.account_id, map.product_id, 'stock_price', 5, 'waiting', 0, UNIX_TIMESTAMP(), UNIX_TIMESTAMP()
                FROM marketplace_product_map AS map
                WHERE (map.account_id = '" . $account_id . "') AND (map.product_id IN (" . implode(',', $ids) . "))
                  AND NOT EXISTS (SELECT 1 FROM marketplace_sync_queue AS queue
                    WHERE (queue.account_id = map.account_id) AND (queue.product_id = map.product_id)
                      AND (queue.operation = 'stock_price') AND (queue.status = 'waiting')
                      AND (queue.remote_task_id = ''))") === false)) {
                // Asked again on the next tick from where it stood.
                return $queued;
            }

            $through = (count($ids) < MP_PRICING_REQUEUE_BATCH);
            $after = $ids ? end($ids) : $after;
            $queued += count($ids);

            $last = $after;
            mp_pricing_requeue_update(function ($state) use ($account_id, $at, $last, $through) {
                return mp_pricing_requeue_step($state, $account_id, $at, $last, $through);
            });

            if ($through) {
                break;
            }
        }

        if (microtime(true) >= $deadline) {
            break;
        }
    }

    return $queued;
}

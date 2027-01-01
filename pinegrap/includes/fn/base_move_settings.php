<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The settings' part of the move to another base currency (base_move.php):
 * the amounts kept in settings - credit limits, cost rates, the bounds of a
 * form's fee, "Total spent" in a contact group's rules, amounts in the
 * conditions of scheduled actions, the dashboard's goals, a group's minimum
 * order, the referral programme, reward points and the accounting bounds.
 *
 * These amounts name no currency and staff may save one while the job runs,
 * so they are told by the copy taken when the move is opened. Tables with a
 * row a setting use base_move_copy.php. The one row of config and the texts
 * of config_text have no numbered key: their copy is kept beside it, a text
 * for each setting (base_currency_move_settings_<name>), which is also what a
 * reader compares with until this part is through
 * (pg_base_move_settings_copy()).
 *
 * What is typed in whole units stays whole. A quote template that names no
 * currency gets the old base's code; its prices are not converted.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/base_move_copy.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/minimum_order.php');

// The highest goal the dashboard keeps, in whole units
// (PG_DASHBOARD_V2_GOAL_MAX, pg_dashboard_v2_goals_clean()).
define('PG_BASE_MOVE_GOAL_MAX', 1000000000000);

/**
 * The tables with a row a setting, in the order they are converted, described
 * as base_move_copy.php says. A text is of one of the kinds
 * pg_base_move_settings_walk() knows, or 'quote'; max is the highest amount
 * kept.
 *
 * @return array  table => description
 */
function pg_base_move_settings_tables()
{
    $tables = array(
        'erp_accounts' => array('amounts' => array('credit_limit'), 'max' => 9007199254740991),
        'erp_cost_rates' => array('amounts' => array('fixed'), 'max' => 9007199254740991),
        // Copying a form deletes the target's row and writes a new one.
        'custom_form_pages' => array('key' => 'page_id', 'text' => array('payment' => 'fee'), 'max' => pg_order_amount_max()),
        'contact_groups' => array('text' => array('rules' => 'group'), 'where' => "contact_groups.rules LIKE '%order\\_total%'"),
        'ws_scheduled_actions' => array('text' => array('rules' => 'action'),
            'where' => "(ws_scheduled_actions.rules LIKE '%\"metric\"%' OR ws_scheduled_actions.rules LIKE '%\"record\"%')"),
        'dashboard_layout' => array('text' => array('layout' => 'goals'), 'where' => "dashboard_layout.layout LIKE '%\"goals\"%'"),
        'erp_quote_templates' => array('text' => array('form_data' => 'quote')),
    );

    // The copy holds the amounts of a text, not the text: a layout may be
    // longer than a row of the copy, and is saved again for other reasons.
    foreach ($tables as $table => $about) {
        foreach ($about['text'] ?? array() as $column => $kind) {
            $tables[$table]['keep'] = function (array $row) use ($column, $kind) {
                $held = ($kind === 'quote')
                    ? ((pg_base_move_settings_quote($row[$column], 'XXX') === null) ? null : md5($row[$column]))
                    : pg_base_move_settings_amounts($kind, $row[$column]);

                return empty($held) ? null : array($column => $held);
            };
        }
    }

    return $tables;
}

/**
 * The amounts of the config row: column => how it is typed ('whole' units, or
 * 'minor') and the highest its column keeps.
 *
 * @return array
 */
function pg_base_move_settings_config()
{
    return array(
        'erp_auto_invoice_min_total' => array('whole', 9007199254740991),
        'erp_notify_collection_min' => array('whole', 9007199254740991),
        'erp_efatura_web_threshold' => array('whole', 9007199254740991),
        'erp_efatura_general_threshold' => array('whole', 9007199254740991),
        // -1 is none, 0 is free.
        'merchant_shipping_rate' => array('minor', 2147483647),
    );
}

/**
 * The amounts of config_text: name => 'groups' (a contact group's minimum
 * order), 'minor', or 'points' (points to one unit of money, the other way
 * round).
 *
 * @return array
 */
function pg_base_move_settings_texts()
{
    return array(
        PG_MINIMUM_ORDER_SETTING => 'groups',
        'referral_reward' => 'minor',
        'referral_smallest' => 'minor',
        'credit_points_smallest' => 'minor',
        'erp_remainder_limit' => 'minor',
        'credit_points_per_unit' => 'points',
    );
}

/**
 * Whether a condition of a scheduled action compares an amount kept in the
 * base: the counts in money (ws_scheduled_money_metrics()) and the money
 * fields of the records a condition may look at. Pure.
 *
 * @param object $rule
 * @return bool
 */
function pg_base_move_settings_rule_is_money($rule)
{
    if (($rule->type ?? '') === 'metric') {
        return in_array($rule->metric ?? '', array('sales_today', 'invoices_overdue_amount'), true);
    }

    return (($rule->type ?? '') === 'record')
        && in_array(($rule->record ?? '') . '.' . ($rule->field ?? ''),
            array('product.price', 'product.compare_at_price', 'product.extra_shipping_cost', 'erp_account.credit_limit'), true)
        && in_array($rule->op ?? '', array('eq', 'neq', 'gt', 'gte', 'lt', 'lte'), true);
}

/**
 * The amounts inside a setting kept as JSON, each handed to $change. Read as
 * objects, so an empty one is not written back as a list. Pure.
 *
 * @param string   $kind    fee, group, action, goals
 * @param string   $text
 * @param callable $change  (int amount): int
 * @return string|null  the text, as it was when no amount changed; null for
 *                      one that does not read
 */
function pg_base_move_settings_walk($kind, $text, $change)
{
    $data = json_decode((string) $text);

    if (!is_object($data) && !is_array($data)) {
        return null;
    }

    $changed = false;
    $visit = function ($holder, $key) use ($change, &$changed) {
        $value = $holder->$key ?? null;

        if ((!is_int($value) && !is_float($value) && !(is_string($value) && (preg_match('/^-?[0-9]{1,18}$/D', $value) === 1))) || ((int) round((float) $value) === 0)) {
            return;
        }

        $old = (int) $value;
        $new = (int) call_user_func($change, $old);

        if ($new !== $old) {
            $holder->$key = is_string($value) ? (string) $new : $new;
            $changed = true;
        }
    };

    if ($kind === 'fee') {
        if (is_object($data)) {
            $visit($data, 'amount_min');
            $visit($data, 'amount_max');
        }
    } elseif ($kind === 'goals') {
        foreach ((array) ($data->goals ?? array()) as $goal) {
            if (is_object($goal) && in_array($goal->metric ?? '', array('revenue', 'aov'), true)) {
                $visit($goal, 'target');
            }
        }
    } elseif ($kind === 'action') {
        foreach ((array) $data as $rule) {
            if (is_object($rule) && pg_base_move_settings_rule_is_money($rule)) {
                $visit($rule, 'value');
            }
        }
    } else {
        $conditions = is_object($data) ? array_values((array) ($data->conditions ?? array())) : array();

        // A condition may be a set of its own.
        while ($conditions !== array()) {
            $condition = array_shift($conditions);

            if (!is_object($condition)) {
                continue;
            }

            if (isset($condition->conditions)) {
                $conditions = array_merge($conditions, array_values((array) $condition->conditions));
            } elseif (($condition->key ?? '') === 'order_total') {
                $visit($condition, 'value');
            }
        }
    }

    return $changed ? (string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION) : (string) $text;
}

/**
 * The amounts a setting kept as JSON has. Pure.
 *
 * @param string $kind
 * @param string $text
 * @return array  ints
 */
function pg_base_move_settings_amounts($kind, $text)
{
    $amounts = array();
    pg_base_move_settings_walk($kind, $text, function ($amount) use (&$amounts) {
        $amounts[] = $amount;

        return $amount;
    });

    return $amounts;
}

/**
 * A quote template that names no currency with a code written in. Pure.
 *
 * @param string $text  erp_quote_templates.form_data
 * @param string $code
 * @return string|null  null for one that names a currency or does not read
 */
function pg_base_move_settings_quote($text, $code)
{
    $data = json_decode((string) $text);

    if (!is_object($data) || (is_string($data->currency ?? null) && (preg_match('/^[A-Z]{3}$/', strtoupper(trim($data->currency))) === 1))) {
        return null;
    }

    $data->currency = (string) $code;

    return (string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
}

/**
 * An amount typed in whole units in the new base, whole again; one above zero
 * never becomes zero. 0 and a negative one mean "none" and stay. Pure.
 *
 * @param int|string   $units
 * @param float|string $rate
 * @return int
 */
function pg_base_move_settings_whole($units, $rate)
{
    return ((int) $units <= 0) ? (int) $units : max(1, (int) round((int) $units * (float) $rate));
}

/**
 * Points to one unit of money in the new base, as the setting keeps them. Pure.
 *
 * @param string       $points
 * @param float|string $rate
 * @return string
 */
function pg_base_move_settings_points($points, $rate)
{
    if (!is_numeric($points) || ((float) $points <= 0)) {
        return (string) $points;
    }

    $moved = min((float) PG_CREDIT_POINTS_RATE_MAX, max(0.0001, round((float) $points / (float) $rate, 4)));

    return rtrim(rtrim(number_format($moved, 4, '.', ''), '0'), '.');
}

/**
 * One amount inside a text, in the new base. Pure.
 *
 * @param string $kind
 * @param int    $amount
 * @param array  $move  new, rate
 * @return int
 */
function pg_base_move_settings_amount($kind, $amount, array $move)
{
    return ($kind === 'goals')
        ? min(PG_BASE_MOVE_GOAL_MAX, pg_base_move_settings_whole($amount, $move['rate']))
        : pg_base_move_amount($amount, $move['rate'], $move['new']);
}

/**
 * What a row of a table had and what it gets. Pure.
 *
 * @param string $table
 * @param array  $row   its columns now
 * @param array  $copy  the same columns in the copy
 * @param array  $move  old, new, rate
 * @return array  was, set; kept (an amount was saved since the opening);
 *                broken (a text too long for the move's record, which stays)
 */
function pg_base_move_settings_values($table, array $row, array $copy, array $move)
{
    $about = pg_base_move_settings_tables()[$table];
    $values = array('was' => array(), 'set' => array(), 'kept' => false, 'broken' => false);

    foreach ($about['amounts'] ?? array() as $column) {
        if ((string) $row[$column] !== (string) $copy[$column]) {
            $values['kept'] = true;
        } elseif ((int) $row[$column] !== 0) {
            $values['was'][$column] = (int) $row[$column];
            $values['set'][$column] = pg_base_move_amount($row[$column], $move['rate'], $move['new']);
        }
    }

    foreach ($about['text'] ?? array() as $column => $kind) {
        $text = (string) $row[$column];

        if ($kind === 'quote') {
            $values['kept'] = (md5($text) !== (string) $copy[$column]);
            $moved = $values['kept'] ? null : pg_base_move_settings_quote($text, $move['old']);
        } else {
            $old = array_map('intval', (array) $copy[$column]);
            $moved = pg_base_move_settings_walk($kind, $text, function ($amount) use ($kind, $old, $move, &$values) {
                if (!in_array($amount, $old, true)) {
                    $values['kept'] = true;

                    return $amount;
                }

                return pg_base_move_settings_amount($kind, $amount, $move);
            });
        }

        if (($moved === null) || ($moved === $text)) {
            continue;
        }

        // Both texts of a write are kept in the move's record.
        if (strlen((string) json_encode(array($text, $moved))) > PG_BASE_MOVE_COPY_BATCH_BYTES / 2) {
            $values['broken'] = true;
            continue;
        }

        $values['was'][$column] = $text;
        $values['set'][$column] = $moved;
    }

    foreach ($values['set'] as $column => $value) {
        if ((string) $value === (string) $values['was'][$column]) {
            unset($values['was'][$column], $values['set'][$column]);
        }
    }

    return $values;
}

/**
 * Whether every amount of a row can be kept in the new base. Pure.
 *
 * @param string $table
 * @param array  $row
 * @param array  $move  rate
 * @return bool
 */
function pg_base_move_settings_fits($table, array $row, array $move)
{
    $about = pg_base_move_settings_tables()[$table];

    if (!isset($about['max'])) {
        return true;
    }

    $amounts = array_intersect_key($row, array_flip($about['amounts'] ?? array()));

    foreach ($about['text'] ?? array() as $column => $kind) {
        $amounts = array_merge(array_values($amounts), pg_base_move_settings_amounts($kind, $row[$column]));
    }

    foreach ($amounts as $amount) {
        if (abs((float) $amount) * (float) $move['rate'] > $about['max']) {
            return false;
        }
    }

    return true;
}

/**
 * The first setting of config and config_text whose amount could not be kept
 * in the new base, '' for none. Pure.
 *
 * @param array $now   pg_base_move_settings_own_read()
 * @param array $move  rate
 * @return string  its name
 */
function pg_base_move_settings_own_too_large(array $now, array $move)
{
    foreach (pg_base_move_settings_config() as $column => $about) {
        if ((float) ($now['config'][$column] ?? 0) * (float) $move['rate'] > $about[1]) {
            return (string) $column;
        }
    }

    foreach (pg_base_move_settings_texts() as $name => $kind) {
        $text = (string) ($now['texts'][$name] ?? '');
        $amounts = ($kind === 'groups') ? pg_minimum_order_read($text) : array(($kind === 'minor') ? (float) $text : 0);
        $max = ($kind === 'groups') ? PG_MINIMUM_ORDER_MAX : 4294967295;

        if (($amounts !== array()) && (max($amounts) * (float) $move['rate'] > $max)) {
            return (string) $name;
        }
    }

    return '';
}

/**
 * The amounts of config and config_text as they are now.
 *
 * @return array|null  config (column => value), texts (name => value); what
 *                     is not there is missing; null when a read failed
 */
function pg_base_move_settings_own_read()
{
    $now = array('config' => array(), 'texts' => array());
    $columns = array_values(array_filter(array_keys(pg_base_move_settings_config()), function ($column) {
        return pg_schema_has('config', $column);
    }));

    if ($columns !== array()) {
        $result = db_q("SELECT " . implode(', ', $columns) . " FROM config LIMIT 1");

        if (!($result instanceof mysqli_result)) {
            return null;
        }

        $now['config'] = (array) mysqli_fetch_assoc($result);
    }

    $result = db_q("SELECT name, value FROM config_text WHERE name IN ('" . implode("', '", array_keys(pg_base_move_settings_texts())) . "')");

    if (!($result instanceof mysqli_result)) {
        return null;
    }

    while ($row = mysqli_fetch_assoc($result)) {
        $now['texts'][$row['name']] = (string) $row['value'];
    }

    return $now;
}

/**
 * The copy of config and config_text.
 *
 * @return array|null  as pg_base_move_settings_own_read()
 */
function pg_base_move_settings_own_copy()
{
    $result = db_q("SELECT name, value FROM config_text WHERE name LIKE 'base\\\\_currency\\\\_move\\\\_settings\\\\_%'");

    if (!($result instanceof mysqli_result)) {
        return null;
    }

    $copy = array('config' => array(), 'texts' => array());

    while ($row = mysqli_fetch_assoc($result)) {
        $name = substr($row['name'], strlen('base_currency_move_settings_'));

        if ($name === 'config') {
            $copy['config'] = (array) json_decode((string) $row['value'], true);
        } elseif (isset(pg_base_move_settings_texts()[$name])) {
            $copy['texts'][$name] = (string) $row['value'];
        }
    }

    return $copy;
}

/**
 * The writes of config and config_text. Pure.
 *
 * @param array $now   pg_base_move_settings_own_read()
 * @param array $copy  pg_base_move_settings_own_copy()
 * @param array $move  new, rate
 * @return array  writes, counts
 */
function pg_base_move_settings_own_writes(array $now, array $copy, array $move)
{
    $writes = array();
    $counts = array();
    $count = function ($name) use (&$counts) {
        $counts[$name] = ($counts[$name] ?? 0) + 1;
    };
    $config = array('was' => array(), 'set' => array());

    foreach (pg_base_move_settings_config() as $column => $about) {
        $value = (int) ($now['config'][$column] ?? 0);

        if ($value <= 0) {
            continue;
        }

        if ((string) ($copy['config'][$column] ?? '') !== (string) $now['config'][$column]) {
            $count('kept');
            continue;
        }

        $moved = ($about[0] === 'whole')
            ? pg_base_move_settings_whole(max(1, (int) round($value / 100)), $move['rate']) * 100
            : pg_base_move_amount($value, $move['rate'], $move['new']);

        if ($moved !== $value) {
            $config['was'][$column] = $value;
            $config['set'][$column] = $moved;
            $count($column);
        }
    }

    if ($config['set'] !== array()) {
        $writes[] = array('table' => 'config', 'key' => '', 'ids' => array(0)) + $config;
    }

    foreach (pg_base_move_settings_texts() as $name => $kind) {
        $value = (string) ($now['texts'][$name] ?? '');
        $held = (string) ($copy['texts'][$name] ?? '');

        if ($value === '') {
            continue;
        }

        if ($kind === 'groups') {
            $map = pg_minimum_order_read($value);
            $changed = pg_minimum_order_moved($map, pg_minimum_order_read($held), $move['rate'], $move['new']);
            $moved = ($changed === $map) ? $value : pg_minimum_order_encode($changed);
        } elseif ($value === $held) {
            $moved = ($kind === 'points') ? pg_base_move_settings_points($value, $move['rate'])
                : (ctype_digit($value) ? (string) pg_base_move_amount($value, $move['rate'], $move['new']) : $value);
        } else {
            $moved = $value;
        }

        if ($value !== $held) {
            $count('kept');
        }

        if ($moved === $value) {
            continue;
        }

        if (strlen((string) json_encode(array($value, $moved))) > PG_BASE_MOVE_COPY_BATCH_BYTES / 2) {
            $count('broken');
            continue;
        }

        $writes[] = array('table' => 'config_text', 'key' => '', 'ids' => array(0), 'where' => array('name' => $name),
            'was' => array('value' => $value), 'set' => array('value' => $moved));
        $count($name);
    }

    return array('writes' => $writes, 'counts' => $counts);
}

/**
 * Takes the copy when the move is opened.
 *
 * @param array $move  new, rate
 * @return array|string|null  the first place (pg_base_move_copy_take()); a
 *                            text when an amount would not fit; null when a
 *                            query failed
 */
function pg_base_move_settings_start(array $move)
{
    $own = pg_base_move_settings_own_read();

    if ($own === null) {
        return null;
    }

    $place = pg_base_move_settings_own_too_large($own, $move);

    if ($place === '') {
        $place = pg_base_move_copy_take('settings', pg_base_move_settings_tables(), function ($table, $row) use ($move) {
            return pg_base_move_settings_fits($table, $row, $move);
        });
    }

    if (is_string($place)) {
        return lang(array(
            'string' => 'The shop cannot move to {var:1}: at this rate an amount would be higher than what can be stored. Look at: {var:2}.',
            'vars' => array($move['new'], pg_base_move_settings_names()[$place]),
        ));
    }

    $copies = $own['texts'] + array('config' => (string) json_encode($own['config']));

    foreach ($copies as $name => $value) {
        if (($value !== '') && !pg_config_text_save('base_currency_move_settings_' . $name, $value)) {
            return null;
        }
    }

    return $place;
}

/**
 * The next batch (base_move.php): the tables, then config and config_text,
 * then the copy goes.
 *
 * @param array $move
 * @param array $place  pg_base_move_settings_start()
 * @param array $again  keys of rows changed between a plan and its write
 * @param int   $limit
 * @return array|null
 */
function pg_base_move_settings_plan(array $move, array $place, array $again, $limit)
{
    $batch = array('writes' => array(), 'place' => $place, 'done' => false, 'counts' => array());

    if ($place === array()) {
        // The part joined the move after it was opened.
        $batch['place'] = pg_base_move_settings_start($move);

        return is_array($batch['place']) ? $batch : null;
    }

    if ($place['n'] <= $place['of']) {
        return pg_base_move_copy_plan('settings', pg_base_move_settings_tables(), $place, $again, $limit, function ($table, $row, $copy) use ($move) {
            return pg_base_move_settings_values($table, $row, $copy, $move);
        });
    }

    if (empty($place['own']) || ($again !== array())) {
        $now = pg_base_move_settings_own_read();
        $copy = pg_base_move_settings_own_copy();

        if (($now === null) || ($copy === null)) {
            return null;
        }

        $built = pg_base_move_settings_own_writes($now, $copy, $move);
        $batch['writes'] = $built['writes'];
        $batch['counts'] = ($again === array()) ? $built['counts'] : array();
        $batch['place']['own'] = 1;

        return $batch;
    }

    // The product markup has a shipping fee, System Status the thresholds.
    pg_page_cache_bump();
    pg_system_status_forget();

    return pg_base_move_copy_drop('settings') ? array('done' => true) + $batch : null;
}

/**
 * How many settings would be converted now, for the question before a move.
 * Reads only.
 *
 * @return array  as the part's counts
 */
function pg_base_move_settings_ahead()
{
    $now = pg_base_move_settings_own_read();

    // At any rate but 1 every amount there is would be written.
    return pg_base_move_copy_count(pg_base_move_settings_tables())
        + (($now === null) ? array() : pg_base_move_settings_own_writes($now, $now, array('old' => '', 'new' => '', 'rate' => 2))['counts']);
}

/**
 * The settings as the Site Log and a refusal name them.
 *
 * @return array  count => name
 */
function pg_base_move_settings_names()
{
    return array(
        'erp_accounts' => lang('Credit limits'),
        'erp_cost_rates' => lang('Cost rates'),
        'custom_form_pages' => lang('Bounds of form fees'),
        'contact_groups' => lang('Contact group rules'),
        'ws_scheduled_actions' => lang('Scheduled actions'),
        'dashboard_layout' => lang('Dashboard goals'),
        'erp_quote_templates' => lang('Quote templates'),
        'contact_group_minimum_order' => lang('Minimum order amounts'),
        'referral_reward' => lang('Referral programme'),
        'referral_smallest' => lang('Referral programme'),
        'credit_points_smallest' => lang('Reward points'),
        'credit_points_per_unit' => lang('Reward points'),
        'erp_auto_invoice_min_total' => lang('Accounting bounds'),
        'erp_notify_collection_min' => lang('Accounting bounds'),
        'erp_remainder_limit' => lang('Accounting bounds'),
        'erp_efatura_web_threshold' => lang('Accounting bounds'),
        'erp_efatura_general_threshold' => lang('Accounting bounds'),
        'merchant_shipping_rate' => lang('Shipping fee in search results'),
    );
}

/**
 * The part's line of the Site Log.
 *
 * @param array $move
 * @param array $counts  pg_base_move_settings_names(); kept: settings with an
 *                       amount saved since the opening; broken: texts that
 *                       stayed as they were
 * @return string
 */
function pg_base_move_settings_log(array $move, array $counts)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/base_move_told.php');

    $text = pg_log_lang(array(
        'string' => 'Move from {var:1} to {var:2}, settings expressed in {var:2} at the rate {var:3}: {var:4}.',
        'vars' => array($move['old'], $move['new'], $move['rate'], pg_base_move_told_line(pg_base_move_told_named($counts, pg_base_move_settings_names()))),
    ));

    if (!empty($counts['kept'])) {
        $text .= ' ' . pg_log_lang(array(
            'string' => '{var:1} records had an amount saved after the change; that amount is in {var:2} and stayed.',
            'vars' => array((int) $counts['kept'], $move['new']),
        ));
    }

    if (!empty($counts['broken'])) {
        $text .= ' ' . pg_log_lang(array(
            'string' => '{var:1} settings are too long to be written by this job and stayed as they were: look at quote templates, dashboard goals, contact group rules and minimum order amounts.',
            'vars' => array((int) $counts['broken']),
        ));
    }

    return $text;
}

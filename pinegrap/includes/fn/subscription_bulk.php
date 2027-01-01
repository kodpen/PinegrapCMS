<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * One move for every running subscription of a product: the next delivery
 * skipped, or another product put on them (edit_subscriptions.php). Each
 * subscription goes through the functions of the single move
 * (subscriptions_operator.php, subscription_change_shop.php) under its own
 * lock; nothing here checks, prices, writes or mails by itself.
 *
 * A run works in short requests and can be cut off at any place. Its files
 * are in data/subscription_runs, which the server never hands out, under the
 * product's number, so a product has one run at a time:
 *
 *   <product>.json         what the run is and the subscriptions it is about,
 *                          fixed at the start, each with the day of its next
 *                          charge
 *   <product>-<token>.log  one JSON line each, added as it happens: ["b", id]
 *                          before a subscription is moved, ["d", id, result,
 *                          words] after it, ["e", user, time] when the run is
 *                          ended by hand
 *   <product>.lock         held by the request that works on it
 *
 * Before a subscription is moved its history is asked whether the run has
 * moved it already, so a cut between the move and its line moves nothing
 * twice. The files hold numbers and the words of a refusal, no customer's
 * name; they go 30 days after the last line.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscriptions_operator.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_change_shop.php');

// How long a run is kept after its last line.
define('PG_SUBSCRIPTION_BULK_KEEP', 30 * 86400);

// A subscription that cut the run off this many times is left out.
define('PG_SUBSCRIPTION_BULK_TRIES', 2);

/* ---------------------------------------------------------------------------
   What a run reaches
   --------------------------------------------------------------------------- */

/**
 * The moves by their key.
 *
 * @return string[] move => label
 */
function pg_subscription_bulk_moves()
{
    return array(
        'skip'   => lang('Skip next delivery'),
        'change' => lang('Change the product'),
    );
}

/**
 * The products that have running subscriptions, by name.
 *
 * @return array[] product id => name (plain text) and count
 */
function pg_subscription_bulk_products()
{
    $products = array();

    foreach ((array) db_items("SELECT s.product_id, COUNT(*) AS number, MAX(COALESCE(p.short_description, '')) AS short_description, MAX(COALESCE(p.name, '')) AS name
        FROM subscriptions AS s
        LEFT JOIN products AS p ON p.id = s.product_id
        WHERE (s.status IN ('active', 'past_due', 'paused')) AND (s.product_id > 0)
        GROUP BY s.product_id") as $row) {
        $name = pg_product_store_name($row['short_description'], $row['name']);
        $products[(int) $row['product_id']] = array('name' => ($name !== '') ? $name : '#' . (int) $row['product_id'], 'count' => (int) $row['number']);
    }

    uasort($products, function ($a, $b) {
        return strnatcasecmp($a['name'], $b['name']);
    });

    return $products;
}

/**
 * The running subscriptions of a product with the facts the move's rules
 * read, those charged first at the front.
 *
 * @param int    $product_id
 * @param string $move
 * @return array[]
 */
function pg_subscription_bulk_rows($product_id, $move)
{
    return (array) db_items("SELECT s.*, " . (($move === 'change') ? pg_subscription_change_facts_sql() : pg_subscription_skip_facts_sql()) . "
        FROM subscriptions AS s
        LEFT JOIN order_items AS oi ON (oi.id = s.order_item_id) AND (oi.order_id = s.order_id)
        WHERE (s.product_id = '" . (int) $product_id . "') AND (s.status IN ('active', 'past_due', 'paused'))
        ORDER BY s.next_charge_at, s.id");
}

/**
 * How many of the rows the move can be made on now, and why not on the
 * others. A change meets the address, the stock and the product's form only
 * when it is made. Pure but for the default base.
 *
 * @param string      $move
 * @param array[]     $rows   pg_subscription_bulk_rows()
 * @param int|null    $now
 * @param array|null  $offers for a change: pg_subscription_bulk_offers()
 * @param int         $target the product to change to, 0 while none is chosen
 * @param string|null $base   the store's currency; null is the site's
 * @return array total, can and refused (code => how many, the most first)
 */
function pg_subscription_bulk_preview($move, array $rows, $now = null, $offers = null, $target = 0, $base = null)
{
    $refused = array();

    foreach ($rows as $row) {
        $code = ($move === 'change') ? pg_subscription_change_refusal($row, $now) : pg_subscription_skip_refusal($row, $now);

        if (($code === '') && ($offers !== null)) {
            if (!pg_subscription_price_comparable($row, $base)) {
                $code = 'currency';
            } elseif (((int) $target > 0) && !isset($offers[pg_subscription_bulk_kind($row)][(int) $target])) {
                $code = 'product';
            }
        }

        if ($code !== '') {
            $refused[$code] = ($refused[$code] ?? 0) + 1;
        }
    }

    arsort($refused);

    return array('total' => count($rows), 'can' => count($rows) - array_sum($refused), 'refused' => $refused);
}

/**
 * Why the move cannot be made on a row, in the words of its own page.
 *
 * @param string $move
 * @param string $code pg_subscription_bulk_preview()'s
 * @return string plain text
 */
function pg_subscription_bulk_refusal_text($move, $code)
{
    if ($move !== 'change') {
        return pg_subscription_skip_refusal_text($code);
    }

    return ($code === 'gone') ? lang('This subscription cannot be changed: its first order or its product is gone, or it may not be renewed any more.') : pg_subscription_change_refusal_text($code);
}

/**
 * What decides which products a row is offered, before its address and the
 * stock are looked at: its product, period, number of payments, currency and
 * whether it is delivered. Pure.
 *
 * @param array $row a pg_subscription_bulk_rows() row for a change
 * @return string
 */
function pg_subscription_bulk_kind($row)
{
    return implode('|', array($row['change_product_id'], $row['period'], $row['recurring_number_of_payments'], ((int) $row['change_ship_to_id'] > 0) ? 1 : 0, $row['currency']));
}

/**
 * The products each kind of row can be changed to.
 *
 * @param array[] $rows pg_subscription_bulk_rows() for a change
 * @return array[] pg_subscription_bulk_kind() => product id =>
 *                 pg_subscription_change_product_columns()
 */
function pg_subscription_bulk_offers(array $rows)
{
    $offers = array();

    foreach ($rows as $row) {
        $kind = pg_subscription_bulk_kind($row);

        if (!isset($offers[$kind]) && (pg_subscription_change_refusal($row) === '')) {
            $offers[$kind] = array_column(pg_subscription_change_products_on_sale($row), null, 'id');
        }
    }

    return $offers;
}

/**
 * The rows as a run keeps them: the number and the day of the next charge.
 * Pure.
 *
 * @param array[] $rows
 * @return array[] list of array(id, Y-m-d)
 */
function pg_subscription_bulk_items(array $rows)
{
    return array_map(function ($row) {
        return array((int) $row['id'], pg_subscription_skip_shown_day($row, 'skip'));
    }, array_values($rows));
}

/**
 * A mark of what the screen showed before it asked: a start with another one
 * is asked again. Pure.
 *
 * @param string  $move
 * @param int     $product_id
 * @param int     $target 0 for a skip
 * @param int     $price  the target's price, minor units
 * @param array[] $items  pg_subscription_bulk_items()
 * @return string
 */
function pg_subscription_bulk_state($move, $product_id, $target, $price, array $items)
{
    return hash('sha256', json_encode(array((string) $move, (int) $product_id, (int) $target, (int) $price, $items)));
}

/**
 * The words over what the move does, which follow the list of those it is not
 * made on. Pure but for lang().
 *
 * @param array $seen pg_subscription_bulk_preview()
 * @return string plain text, '' when it is made on all of them
 */
function pg_subscription_bulk_lead_text(array $seen)
{
    return $seen['refused'] ? lang('On the others:') : '';
}

/**
 * Which customers hear of a change by mail, in words: the mail about a price
 * stands in for the missing one about a change only where the amount goes up
 * (pg_subscription_change_set()). Pure but for lang().
 *
 * @param bool $change_mail pg_subscription_change_mails()
 * @param bool $price_mail  pg_subscription_price_mail_on()
 * @return string plain text
 */
function pg_subscription_bulk_mail_text($change_mail, $price_mail)
{
    if ($change_mail) {
        return lang('The customer is e-mailed.');
    }

    return $price_mail
        ? lang('Only the customers whose amount goes up are e-mailed: no campaign profile with the action Subscription Changed is on.')
        : lang('No e-mail tells the customer: no campaign profile with the action Subscription Changed is on.');
}

/* ---------------------------------------------------------------------------
   The files of a run
   --------------------------------------------------------------------------- */

/**
 * The folder of the runs, '' when it cannot be written.
 *
 * @return string
 */
function pg_subscription_bulk_directory()
{
    $directory = PG_FUNCTIONS_DIR . '/data/subscription_runs';

    if (!is_dir($directory)) {
        @mkdir($directory, 0700, true);
    }

    if (!is_dir($directory) || !is_writable($directory)) {
        return '';
    }

    // A second lock, for a server that serves data/ after all.
    if (!is_file($directory . '/.htaccess')) {
        @file_put_contents($directory . '/.htaccess', "Require all denied\n");
    }

    return $directory;
}

/**
 * One file of a product's run.
 *
 * @param int    $product_id
 * @param string $part json, lock, or the run's token with .log
 * @return string
 */
function pg_subscription_bulk_path($product_id, $part)
{
    return PG_FUNCTIONS_DIR . '/data/subscription_runs/' . (int) $product_id . ((strpos($part, '.') === false) ? '.' : '-') . $part;
}

/**
 * Takes a product's run for this request. The system lets go of it when the
 * process ends, however it ends. The file stays, so all take the same one.
 *
 * @param int $product_id
 * @param int $wait how many seconds to wait for another request
 * @return resource|false
 */
function pg_subscription_bulk_lock($product_id, $wait = 0)
{
    if (pg_subscription_bulk_directory() === '') {
        return false;
    }

    $handle = @fopen(pg_subscription_bulk_path($product_id, 'lock'), 'c');
    $until = microtime(true) + (int) $wait;

    while ($handle && !flock($handle, LOCK_EX | LOCK_NB)) {
        if (microtime(true) >= $until) {
            fclose($handle);

            return false;
        }

        usleep(200000);
    }

    return $handle;
}

/**
 * A product's run as its files stand.
 *
 * @param int $product_id
 * @return array|null the head (product_id, move, target, price, user_id,
 *                    started, items, token) with results (id =>
 *                    array(result, words)), open (the subscription begun and
 *                    not done, 0 for none), tries (id => how often begun),
 *                    ended_by, last (time of the last line), counts and
 *                    finished
 */
function pg_subscription_bulk_read($product_id)
{
    $path = pg_subscription_bulk_path($product_id, 'json');
    $run = is_file($path) ? json_decode((string) @file_get_contents($path), true) : null;

    if (!is_array($run) || !isset($run['move'], $run['token'], $run['started'], $run['items']) || !is_array($run['items'])) {
        return null;
    }

    $log = pg_subscription_bulk_path($product_id, $run['token'] . '.log');
    clearstatcache(true, $log);
    $run += array('results' => array(), 'open' => 0, 'tries' => array(), 'ended_by' => 0, 'last' => is_file($log) ? (int) filemtime($log) : (int) $run['started']);

    foreach (is_file($log) ? (array) @file($log, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : array() as $line) {
        // The last line of a request that was cut off may be a part of one.
        $line = json_decode($line, true);
        $kind = is_array($line) ? ($line[0] ?? '') : '';
        $id = is_array($line) ? (int) ($line[1] ?? 0) : 0;

        if ($kind === 'b') {
            $run['open'] = $id;
            $run['tries'][$id] = ($run['tries'][$id] ?? 0) + 1;
        } elseif ($kind === 'd') {
            $run['open'] = 0;
            $run['results'][$id] = array((string) ($line[2] ?? ''), (string) ($line[3] ?? ''));
        } elseif ($kind === 'e') {
            $run['ended_by'] = $id;
        }
    }

    $run['counts'] = pg_subscription_bulk_counts($run);
    $run['finished'] = ($run['ended_by'] > 0) || ($run['counts']['left'] === 0);

    return $run;
}

/**
 * How far a run is. Pure.
 *
 * @param array $run items and results
 * @return int[] total, done, refused, left
 */
function pg_subscription_bulk_counts(array $run)
{
    $kinds = array_count_values(array_column($run['results'], 0));
    $done = (int) ($kinds['done'] ?? 0);

    return array('total' => count($run['items']), 'done' => $done, 'refused' => count($run['results']) - $done, 'left' => count($run['items']) - count($run['results']));
}

/**
 * Adds a line to a run's log.
 *
 * @param resource $log
 * @param array    $line
 * @return bool false when it was not written whole
 */
function pg_subscription_bulk_note($log, array $line)
{
    return pg_stream_write_all($log, pg_json_encode_answer($line) . "\n") && fflush($log);
}

/**
 * Opens a run's log to add to it, behind a line that was cut short.
 *
 * @param array $run
 * @return resource|false
 */
function pg_subscription_bulk_log(array $run)
{
    $path = pg_subscription_bulk_path($run['product_id'], $run['token'] . '.log');
    $log = @fopen($path, 'ab');

    if ($log && ((int) fstat($log)['size'] > 0) && (substr((string) @file_get_contents($path), -1) !== "\n") && !pg_stream_write_all($log, "\n")) {
        fclose($log);

        return false;
    }

    return $log;
}

/* ---------------------------------------------------------------------------
   The run
   --------------------------------------------------------------------------- */

/**
 * Begins a product's run in the place of its finished one. No subscription is
 * moved yet.
 *
 * @param array $head product_id, move, target, price, user_id, started and items
 * @param int   $wait seconds to wait for another request
 * @return string started; running (the product has an unfinished run); busy;
 *                failed (the files cannot be written)
 */
function pg_subscription_bulk_start(array $head, $wait = 10)
{
    if (pg_subscription_bulk_directory() === '') {
        return 'failed';
    }

    $lock = pg_subscription_bulk_lock($head['product_id'], $wait);

    if (!$lock) {
        return 'busy';
    }

    $before = pg_subscription_bulk_read($head['product_id']);

    if ($before && !$before['finished']) {
        fclose($lock);

        return 'running';
    }

    $head['token'] = bin2hex(random_bytes(8));
    $written = pg_file_write_whole(pg_subscription_bulk_path($head['product_id'], 'json'), json_encode($head));

    if ($written && $before) {
        @unlink(pg_subscription_bulk_path($head['product_id'], $before['token'] . '.log'));
    }

    fclose($lock);

    return $written ? 'started' : 'failed';
}

/**
 * Moves the next subscriptions of a run until the time is up, at least one.
 *
 * @param int        $product_id
 * @param array      $user   validate_user()'s answer: who the histories name
 * @param int        $budget seconds
 * @param array|null $io     stand-ins for tests: was and act
 * @return array status (running, done, busy, none, failed) and counts
 */
function pg_subscription_bulk_step($product_id, $user, $budget = 8, $io = null)
{
    $io = $io ?: array('was' => 'pg_subscription_bulk_was', 'act' => 'pg_subscription_bulk_act');
    $until = microtime(true) + (int) $budget;
    $lock = pg_subscription_bulk_lock($product_id);
    $run = pg_subscription_bulk_read($product_id);

    if (!$run) {
        return array('status' => 'none', 'counts' => null);
    }

    if (!$lock) {
        return array('status' => (pg_subscription_bulk_directory() === '') ? 'failed' : 'busy', 'counts' => $run['counts']);
    }

    $log = $run['finished'] ? null : pg_subscription_bulk_log($run);

    try {
        foreach ($run['finished'] ? array() : $run['items'] as $item) {
            $id = (int) $item[0];

            if (isset($run['results'][$id])) {
                continue;
            }

            // Nothing is moved that the log could not tell of.
            if (!$log || !pg_subscription_bulk_note($log, array('b', $id))) {
                return array('status' => 'failed', 'counts' => pg_subscription_bulk_counts($run));
            }

            if (call_user_func($io['was'], $run, $id)) {
                $answer = array('result' => 'done', 'text' => '');
            } elseif (($run['tries'][$id] ?? 0) >= PG_SUBSCRIPTION_BULK_TRIES) {
                $answer = array('result' => 'refused', 'text' => lang('The run was cut off at this subscription twice. Make the change on its own page.'));
            } else {
                $answer = call_user_func($io['act'], $run, $item, $user);
            }

            $run['results'][$id] = array($answer['result'], $answer['text']);

            if (!pg_subscription_bulk_note($log, array('d', $id, $answer['result'], $answer['text']))) {
                unset($run['results'][$id]);

                return array('status' => 'failed', 'counts' => pg_subscription_bulk_counts($run));
            }

            if (microtime(true) >= $until) {
                break;
            }
        }
    } finally {
        if ($log) {
            fclose($log);
        }

        fclose($lock);
    }

    $counts = pg_subscription_bulk_counts($run);

    return array('status' => ($run['finished'] || ($counts['left'] === 0)) ? 'done' : 'running', 'counts' => $counts);
}

/**
 * Ends an unfinished run by hand: what was moved stays, the rest is left as
 * it is.
 *
 * @param int   $product_id
 * @param array $user
 * @param int   $wait seconds to wait for the step under way
 * @return string ended, busy, none (nothing to end) or failed
 */
function pg_subscription_bulk_end($product_id, $user, $wait = 15)
{
    $lock = pg_subscription_bulk_lock($product_id, $wait);

    if (!$lock) {
        return 'busy';
    }

    $run = pg_subscription_bulk_read($product_id);
    $log = ($run && !$run['finished']) ? pg_subscription_bulk_log($run) : null;
    $written = $log && pg_subscription_bulk_note($log, array('e', max(1, (int) $user['id']), time()));

    if ($log) {
        fclose($log);
    }

    fclose($lock);

    return (!$run || $run['finished']) ? 'none' : ($written ? 'ended' : 'failed');
}

/**
 * Whether the history of a subscription holds the run's own move already: a
 * request can end after the move and before its line.
 *
 * @param array $run
 * @param int   $id
 * @return bool
 */
function pg_subscription_bulk_was(array $run, $id)
{
    $days = array_column($run['items'], 1, 0);

    foreach ((array) db_items("SELECT kind, detail FROM subscription_events
        WHERE (subscription_id = '" . (int) $id . "') AND (kind = '" . (($run['move'] === 'change') ? 'changed' : 'skipped') . "') AND (created_at >= '" . (int) $run['started'] . "')") as $event) {
        if (pg_subscription_bulk_is_own($run, (string) ($days[$id] ?? ''), $event)) {
            return true;
        }
    }

    return false;
}

/**
 * Whether an event is the move of a run: the shop's skip of the day fixed at
 * the start, or the shop's change to the run's product. Pure.
 *
 * @param array  $run
 * @param string $day   Y-m-d
 * @param array  $event kind and detail
 * @return bool
 */
function pg_subscription_bulk_is_own(array $run, $day, array $event)
{
    if ($run['move'] === 'change') {
        $parts = pg_subscription_change_detail_parts((string) $event['kind'], (string) $event['detail']);

        return is_array($parts) && (strpos((string) $parts['who'], 'operator:') === 0)
            && (preg_match('/× #' . (int) $run['target'] . '$/u', (string) $parts['lines']) === 1);
    }

    $parts = pg_subscription_skip_detail_parts((string) $event['kind'], (string) $event['detail']);

    return is_array($parts) && ($parts['date'] === $day) && (strpos($parts['who'], 'operator:') === 0);
}

/**
 * Makes the run's move on one subscription, as its own page makes it.
 *
 * @param array $run
 * @param array $item array(id, Y-m-d of the next charge at the start)
 * @param array $user
 * @return array result (done or refused) and text, plain
 */
function pg_subscription_bulk_act(array $run, array $item, $user)
{
    $id = (int) $item[0];

    // Changed to another product since the start, it is no longer one of them.
    if ((int) db_value("SELECT product_id FROM subscriptions WHERE id = '" . $id . "'") !== (int) $run['product_id']) {
        return array('result' => 'refused', 'text' => lang('The subscription is no longer for this product, so it was left as it is.'));
    }

    if ($run['move'] === 'skip') {
        $made = pg_subscription_operator_action($user, $id, 'skip', null, $item[1]);

        return ($made['result'] === 'done')
            ? array('result' => 'done', 'text' => lang(array('string' => 'Nothing is charged or sent on {var:1}.', 'vars' => array(get_absolute_time(array('timestamp' => (int) strtotime($item[1]), 'type' => 'date', 'format' => 'plain_text'))))))
            : array('result' => 'refused', 'text' => $made['reason']);
    }

    // The price the start was agreed to with.
    if ((int) db_value("SELECT price FROM products WHERE id = '" . (int) $run['target'] . "'") !== (int) $run['price']) {
        return array('result' => 'refused', 'text' => lang('The price of the new product changed after the start. Begin again for the subscriptions that are left.'));
    }

    $plan = pg_subscription_change_shop_plan($id, (int) $run['target'], 0);

    if ($plan['result'] !== '') {
        return array('result' => 'refused', 'text' => pg_subscription_bulk_change_reason($plan));
    }

    $made = pg_subscription_change_posted(null, $id, $plan['post'], pg_subscription_operator_detail($user));
    // The form's answers wait there for a page that shows the form again.
    unset($_SESSION['software']['subscription_change']);

    if ($made['result'] !== 'done') {
        return array('result' => 'refused', 'text' => pg_subscription_bulk_change_reason($made));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_skip_ends.php');

    return array('result' => 'done', 'text' => trim(implode(' ', pg_subscription_change_shop_words($made['row'], $made['effect'],
        $made['quantity'] . ' × ' . pg_product_store_name($made['product']['short_description'], $made['product']['name'])))
        . ' ' . pg_subscription_change_ends_text($made['row'], (int) $run['target'])));
}

/**
 * Why a change was refused, in words. Pure but for lang().
 *
 * @param array $answer result and errors
 * @return string plain text
 */
function pg_subscription_bulk_change_reason(array $answer)
{
    $text = ($answer['result'] === 'same') ? pg_subscription_change_refusal_text('same') : implode(' ', $answer['errors']);

    return $text . (($answer['result'] === 'answers') ? ' ' . lang('The answers of the product\'s form are given on the Subscriptions screen.') : '');
}

/* ---------------------------------------------------------------------------
   Looking after the files
   --------------------------------------------------------------------------- */

/**
 * The runs that are kept, the latest first.
 *
 * @return array[] product id => pg_subscription_bulk_read()
 */
function pg_subscription_bulk_runs()
{
    $runs = array();

    foreach ((array) glob(PG_FUNCTIONS_DIR . '/data/subscription_runs/*.json') as $path) {
        $product_id = (int) basename($path, '.json');
        $run = pg_subscription_bulk_read($product_id);

        if ($run) {
            $runs[$product_id] = $run;
        }
    }

    uasort($runs, function ($a, $b) {
        return $b['last'] - $a['last'];
    });

    return $runs;
}

/**
 * Removes the runs whose last line is 30 days old; called by the general job.
 *
 * @param int|null $now
 * @return int how many
 */
function pg_subscription_bulk_sweep($now = null)
{
    $now = ($now === null) ? time() : (int) $now;
    $removed = 0;

    foreach (pg_subscription_bulk_runs() as $product_id => $run) {
        $lock = (($run['last'] + PG_SUBSCRIPTION_BULK_KEEP) < $now) ? pg_subscription_bulk_lock($product_id) : false;

        if (!$lock) {
            continue;
        }

        // Read again inside the lock: another run may stand there now.
        $run = pg_subscription_bulk_read($product_id);

        if ($run && (($run['last'] + PG_SUBSCRIPTION_BULK_KEEP) < $now)) {
            @unlink(pg_subscription_bulk_path($product_id, 'json'));
            @unlink(pg_subscription_bulk_path($product_id, $run['token'] . '.log'));
            $removed++;
        }

        fclose($lock);
    }

    return $removed;
}

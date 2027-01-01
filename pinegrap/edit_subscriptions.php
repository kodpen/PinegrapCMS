<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * "Skip or change for a product" of the Subscriptions screen: the next
 * delivery skipped, or another product put on them, for every running
 * subscription of a product. What the move reaches is shown first and asked
 * once; the run then goes on in short requests sent by the page, can be taken
 * up again where it was cut off, and leaves a list of what became of each
 * (includes/fn/subscription_bulk.php).
 *
 * Called with ?product=&move=[&target=] to look at a move, with ?run= for a
 * product's run.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');

if (pg_post_body_discarded()) {
    output_error(lang('The request was too large for this server and arrived empty.'), 413);
}

// Each of these is one value: one sent as an array counts as not given.
pg_request_single_values(array('product', 'move', 'target', 'run', 'price', 'state', 'action', 'ajax', 'token'));

$posted = ($_SERVER['REQUEST_METHOD'] === 'POST');
$stepping = $posted && (($_POST['ajax'] ?? '') === '1');
$answer = function ($status, $body) {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($body);
    exit;
};

// A page left open past its session is told so in words, not with a sign-in
// page its script cannot read.
if ($stepping) {
    $token = (string) ($_SESSION['software']['token'] ?? '');

    if (!defined('USER_LOGGED_IN') || !USER_LOGGED_IN || ($token === '') || !hash_equals($token, (string) ($_POST['token'] ?? ''))) {
        $answer(401, array('text' => lang('Your session has expired. Reload the page and sign in again.')));
    }
}

$user = validate_user();
validate_ecommerce_access($user);
pg_shop_part_refuse('subscriptions');

require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_bulk.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/session_release.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_line.php');

if (!pg_subscriptions_ready() || !pg_subscription_line_ready()) {
    output_error(lang('Record not found.'), 404);
}

$product_id = (int) ($_REQUEST['product'] ?? 0);
$move = isset(pg_subscription_bulk_moves()[(string) ($_REQUEST['move'] ?? '')]) ? (string) $_REQUEST['move'] : 'skip';
$target_id = ($move === 'change') ? (int) ($_REQUEST['target'] ?? 0) : 0;
$screen_url = PATH . SOFTWARE_DIRECTORY . '/edit_subscriptions.php';
$liveform = new liveform('edit_subscriptions');

if ($stepping) {
    // Other panel tabs do not wait behind a step, and a closed page does not
    // stop one inside a subscription.
    pg_session_release();
    pg_ignore_user_abort(true);
    $step = pg_subscription_bulk_step($product_id, $user);
    $answer(200, array('status' => $step['status'], 'counts' => $step['counts']));
}

$product_name = function ($id) {
    $row = db_item("SELECT name, short_description FROM products WHERE id = '" . (int) $id . "'");
    $name = $row ? pg_product_store_name($row['short_description'], $row['name']) : '';

    return ($name !== '') ? $name : '#' . (int) $id;
};
$user_name = function ($id) {
    $name = (string) db_value("SELECT user_username FROM user WHERE user_id = '" . (int) $id . "'");

    return ($name !== '') ? $name : '#' . (int) $id;
};
$moment = function ($time) {
    return get_absolute_time(array('timestamp' => (int) $time, 'format' => 'plain_text'));
};
$number = function ($figure) {
    return pg_format_number($figure, 0);
};

// What a look at a move shows and a start is held against.
$look = function () use ($product_id, $move, $target_id) {
    $rows = ($product_id > 0) ? pg_subscription_bulk_rows($product_id, $move) : array();
    $offers = ($move === 'change') ? pg_subscription_bulk_offers($rows) : null;
    $targets = $offers ? array_replace(...array_values($offers)) : array();
    $target = isset($targets[$target_id]) ? $target_id : 0;
    $price = ($target > 0) ? (int) db_value("SELECT price FROM products WHERE id = '" . $target . "'") : 0;
    $items = pg_subscription_bulk_items($rows);

    return array('rows' => $rows, 'targets' => $targets, 'target' => $target, 'price' => $price, 'items' => $items,
        'seen' => pg_subscription_bulk_preview($move, $rows, null, $offers, $target), 'state' => pg_subscription_bulk_state($move, $product_id, $target, $price, $items));
};

if ($posted) {
    validate_token_field();

    $action = (string) ($_POST['action'] ?? '');
    $back = $screen_url . '?run=' . $product_id;

    if ($action === 'start') {
        $open = lang('A run of this product is not finished yet, so no second one was started. This is it.');
        $there = pg_subscription_bulk_read($product_id);

        // The run itself moves what a second starter was shown: said first.
        if ($there && !$there['finished']) {
            $liveform->mark_error('_error', h($open));
            go($back);
        }

        $shown = $look();

        if (($shown['seen']['can'] < 1) || (($move === 'change') && ($shown['target'] < 1)) || !hash_equals($shown['state'], (string) ($_POST['state'] ?? ''))) {
            $liveform->mark_error('_error', h(lang('The subscriptions or the price changed meanwhile, so nothing was started. Look at them again below.')));
            go($screen_url . '?product=' . $product_id . '&move=' . $move . (($target_id > 0) ? '&target=' . $target_id : ''));
        }

        $started = pg_subscription_bulk_start(array('product_id' => $product_id, 'move' => $move, 'target' => $shown['target'], 'price' => $shown['price'],
            'user_id' => (int) $user['id'], 'started' => time(), 'items' => $shown['items']));

        if ($started === 'started') {
            log_activity('subscriptions of product #' . $product_id . ': ' . $move . ' for all begun (' . count($shown['items']) . ')', (string) ($user['username'] ?? ''));
            $_SESSION['software']['subscription_bulk_go'] = $product_id;
        } elseif ($started === 'failed') {
            $liveform->mark_error('_error', h(lang('The server could not write the run\'s file, so nothing was started.')));
            go($screen_url . '?product=' . $product_id . '&move=' . $move . (($target_id > 0) ? '&target=' . $target_id : ''));
        } else {
            $liveform->mark_error('_error', h($open));
        }
    } elseif ($action === 'continue') {
        $_SESSION['software']['subscription_bulk_go'] = $product_id;
    } elseif ($action === 'end') {
        $ended = pg_subscription_bulk_end($product_id, $user);

        if ($ended === 'ended') {
            log_activity('subscriptions of product #' . $product_id . ': the run for all ended by hand', (string) ($user['username'] ?? ''));
        } elseif ($ended !== 'none') {
            $liveform->mark_error('_error', h(lang('The run could not be ended just now. Try again in a moment.')));
        }
    }

    go($back);
}

$run_id = (int) ($_GET['run'] ?? 0);
$run = ($run_id > 0) ? pg_subscription_bulk_read($run_id) : null;

// A product whose run is not finished shows that run, however it is asked for.
if (!$run && ($product_id > 0)) {
    $run = pg_subscription_bulk_read($product_id);
    $run = ($run && !$run['finished']) ? $run : null;
}

// Only the button that starts or goes on lets this page work: no address does.
$going = $run && !$run['finished'] && ((int) ($_SESSION['software']['subscription_bulk_go'] ?? 0) === (int) $run['product_id']);
unset($_SESSION['software']['subscription_bulk_go']);

$run_title = function (array $run) use ($product_name) {
    return ($run['move'] === 'change')
        ? lang(array('string' => '{var:1}: changed to {var:2}', 'vars' => array($product_name($run['product_id']), $product_name($run['target']))))
        : lang(array('string' => '{var:1}: next delivery skipped', 'vars' => array($product_name($run['product_id']))));
};
$run_pill = function (array $run) {
    if (!$run['finished']) {
        return '<span class="pg-pill pg-tone-amber">' . h(lang('Not finished')) . '</span>';
    }

    return ($run['ended_by'] > 0) ? '<span class="pg-pill pg-tone-gray">' . h(lang('Ended early')) . '</span>' : '<span class="pg-pill pg-tone-teal">' . h(lang('Done')) . '</span>';
};
$counts_line = function (array $counts) use ($number) {
    return lang(array('string' => '{var:1} of {var:2} done, {var:3} not possible, {var:4} left', 'vars' => array($number($counts['done']), $number($counts['total']), $number($counts['refused']), $number($counts['left']))));
};

$output_content = '';
$output_scripts = '';

if ($run) {
    $id = (int) $run['product_id'];
    $counts = $run['counts'];
    $share = ($counts['total'] > 0) ? (int) floor(100 * ($counts['total'] - $counts['left']) / $counts['total']) : 100;
    $who = lang(array('string' => 'Started by {var:1} on {var:2}.', 'vars' => array($user_name($run['user_id']), $moment($run['started']))))
        . (($run['ended_by'] > 0) ? ' ' . lang(array('string' => 'Ended by {var:1} before the last one; those left are as they were.', 'vars' => array($user_name($run['ended_by'])))) : '');
    $output_buttons = '';

    if (!$run['finished']) {
        $button = function ($action, $label, $class, $icon, $confirm) use ($id) {
            return '
                        <form method="post" action="edit_subscriptions.php" class="d-inline-block disable_shortcut">
                            ' . get_token_field() . '
                            <input type="hidden" name="product" value="' . $id . '">
                            <input type="hidden" name="action" value="' . $action . '">
                            <button type="submit" class="pg-button ' . $class . '"' . (($confirm !== '') ? ' data-confirm-content="' . h($confirm) . '"' : '') . '><i class="bi bi-' . $icon . '" aria-hidden="true"></i>' . h($label) . '</button>
                        </form>';
        };
        $output_buttons = '
                    <div class="d-flex flex-wrap gap-3 mt-5">' . ($going ? '' : $button('continue', lang('Continue'), 'pg-button-fill', 'play-circle', ''))
            . $button('end', lang('End this run'), 'pg-button-danger', 'stop-circle', lang('The subscriptions already done stay as they are now, and the ones left are not touched.')) . '
                    </div>';
    }

    $output_content = '
            <div class="card pg-card mb-7">
                <h2 class="card-header bg-reset border-0 pg-title-section d-flex flex-wrap align-items-center gap-3"><span class="text-break">' . h($run_title($run)) . '</span>' . $run_pill($run) . '</h2>
                <div class="card-body">
                    <div class="progress mb-3" role="progressbar" id="bulk_bar" aria-label="' . h(lang('Progress')) . '" aria-valuenow="' . $share . '" aria-valuemin="0" aria-valuemax="100"><div class="progress-bar" style="width: ' . $share . '%"></div></div>
                    <p class="fw-semibold mb-2" id="bulk_line" role="status">' . h($counts_line($counts)) . '</p>
                    <p class="fg-secondary mb-0" id="bulk_note">' . h($who . ($run['finished'] ? '' : ' ' . ($going ? lang('Keep this page open. If it is closed, the run waits and can be taken up again.') : ((($run['last'] + 10) > time())
                        ? lang('Another page is working on this run just now. Continue follows it here and goes on if that one stops.')
                        : lang('The run is waiting. Continue takes it up where it stopped; no subscription is done twice.'))))) . '</p>' . $output_buttons . '
                </div>
            </div>';

    if ($going) {
        $output_scripts = '
<script>
(function () {
    var texts = ' . json_encode(array(
        'line'   => lang(array('string' => '{var:1} of {var:2} done, {var:3} not possible, {var:4} left')),
        'busy'   => lang('Another page is working on this run. This one waits and goes on if that one stops.'),
        'going'  => lang('Keep this page open. If it is closed, the run waits and can be taken up again.'),
        'failed' => lang('The server could not write the run\'s file, so the run stopped. Reload the page to go on.'),
        'error'  => lang('The connection failed. Reload the page to carry on.'),
    ), JSON_HEX_TAG | JSON_HEX_AMP) . ';
    var body = new URLSearchParams(' . json_encode(array('ajax' => '1', 'product' => (string) $id, 'token' => (string) ($_SESSION['software']['token'] ?? '')), JSON_HEX_TAG | JSON_HEX_AMP) . ');
    var bar = document.getElementById("bulk_bar");
    var line = document.getElementById("bulk_line");
    var note = document.getElementById("bulk_note");
    var figure = new Intl.NumberFormat(document.documentElement.lang || undefined);
    var stop = function (text) { note.textContent = text; note.setAttribute("role", "alert"); };
    var step = function () {
        fetch("edit_subscriptions.php", {method: "POST", body: body, credentials: "same-origin"}).then(function (response) { return response.json(); }).then(function (answer) {
            var counts = answer.counts;
            var share;
            if (!answer.status || answer.status === "failed") { stop(answer.text || texts.failed); return; }
            if (counts) {
                share = counts.total ? Math.floor(100 * (counts.total - counts.left) / counts.total) : 100;
                bar.setAttribute("aria-valuenow", share);
                bar.firstElementChild.style.width = share + "%";
                line.textContent = texts.line.replace("{var:1}", figure.format(counts.done)).replace("{var:2}", figure.format(counts.total)).replace("{var:3}", figure.format(counts.refused)).replace("{var:4}", figure.format(counts.left));
            }
            if (answer.status === "running" || answer.status === "busy") {
                note.textContent = answer.status === "busy" ? texts.busy : texts.going;
                setTimeout(step, answer.status === "busy" ? 3000 : 200);
            } else {
                window.location.replace("edit_subscriptions.php?run=' . $id . '");
            }
        }).catch(function () { stop(texts.error); });
    };
    step();
})();
</script>';
    } else {
        // Those not possible first: they are the ones left to look at.
        $most = 500;
        $lines = array();

        foreach ($run['items'] as $item) {
            $result = $run['results'][$item[0]] ?? array('left', '');
            $lines[] = array('id' => (int) $item[0], 'result' => $result[0], 'text' => $result[1], 'rank' => ($result[0] === 'refused') ? 0 : (($result[0] === 'left') ? 1 : 2));
        }

        usort($lines, function ($a, $b) {
            return ($a['rank'] - $b['rank']) ?: ($a['id'] - $b['id']);
        });

        $cut = count($lines) > $most;
        $lines = array_slice($lines, 0, $most);
        $customers = array_column((array) db_items(pg_subscription_operator_select_sql() . " WHERE s.id IN (" . implode(',', array_merge(array(0), array_column($lines, 'id'))) . ")"), null, 'id');
        $pills = array(
            'done'    => '<span class="pg-pill pg-tone-teal">' . h(lang('Done')) . '</span>',
            'refused' => '<span class="pg-pill pg-tone-rose">' . h(lang('Not possible')) . '</span>',
            'left'    => '<span class="pg-pill pg-tone-gray">' . h(lang('Left as it was')) . '</span>',
        );
        $list_rows = array();
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_skip_ends.php');
        $ends = ($run['move'] === 'skip') ? pg_subscription_skip_ends($customers) : array();
        $day = function ($time) {
            return get_absolute_time(array('timestamp' => $time, 'type' => 'date', 'format' => 'plain_text'));
        };

        foreach ($lines as $row) {
            $customer = $customers[$row['id']] ?? null;
            $ending = $customer ? pg_subscription_skip_ends_beside(array('skip_ends' => $ends[$row['id']] ?? array()) + $customer, $day) : '';
            $name = $customer ? pg_subscription_operator_customer_text($customer) : '';
            $list_rows[] = array('id' => $row['id'], 'cells' => array(
                'subscription' => pg_list_cell('<a href="' . h('view_subscriptions.php?id=' . $row['id'] . '&send_to=' . urlencode(REQUEST_URL)) . '" data-pg-open aria-label="' . h(lang('Subscription') . ' #' . $row['id']) . '">#' . $row['id'] . '</a>', 'align-middle', array('data-pg-sort-value' => $row['id'])),
                'customer' => pg_list_cell(h($name)),
                'result' => pg_list_cell($pills[$row['result']] ?? $pills['refused'], 'align-middle', array('data-pg-sort-value' => $row['rank'])),
                'details' => pg_list_cell(h(trim($row['text'] . ' ' . $ending))),
            ));
        }

        $columns = array(
            'subscription' => array('heading' => lang('Subscription')),
            'customer' => array('heading' => lang('Customer'), 'card' => true),
            'result' => array('heading' => lang('Result'), 'kind' => 'badge', 'card' => true),
            'details' => array('heading' => lang('Details'), 'card' => true),
        );
        $state = pg_list_state('edit_subscriptions', array_map(function ($column) { return $column['heading']; }, $columns), array('sort' => 'result', 'order' => 'asc'));
        $list = pg_list_table_printed(array('list' => 'edit_subscriptions', 'columns' => $columns, 'levels' => $state['sorts'], 'rows' => $list_rows));
        $output_content .= '
            ' . pg_screen_toolbar(array('search' => array(pg_list_table_search_box('edit_subscriptions')))) . ($cut ? '
            <p class="small fg-secondary">' . h(lang(array('string' => 'The first {var:1} subscriptions are shown, those not possible first.', 'vars' => array($number($most))))) . '</p>' : '') . '
            ' . pg_list_table_html($list['source'], $list['page'], lang('What became of each subscription'));
        $output_scripts = pg_js_bundle_tags('assets/js/pg_list_table.min.js');
    }
} else {
    $products = pg_subscription_bulk_products();
    $chosen = isset($products[$product_id]);
    $output_products = '<option value="">' . h(lang('Choose a product')) . '</option>';

    foreach ($products as $id => $product) {
        $output_products .= '<option value="' . (int) $id . '"' . (($id === $product_id) ? ' selected' : '') . '>' . h($product['name'] . ' (' . $number($product['count']) . ')') . '</option>';
    }

    $output_moves = '';

    foreach (pg_subscription_bulk_moves() as $value => $label) {
        $output_moves .= '<option value="' . $value . '"' . (($value === $move) ? ' selected' : '') . '>' . h($label) . '</option>';
    }

    $shown = $chosen ? $look() : null;
    $output_target = '';
    $output_effect = '';

    if ($shown && ($move === 'change') && $shown['targets']) {
        $output_target = '<option value="">' . h(lang('Choose a product')) . '</option>';

        foreach ($shown['targets'] as $id => $product) {
            $output_target .= '<option value="' . (int) $id . '"' . (($id === $shown['target']) ? ' selected' : '') . '>' . h(pg_product_store_name($product['short_description'], $product['name'])) . '</option>';
        }

        $output_target = '
                            <div class="col-12 md:col-6"><label class="form-label" for="target">' . h(lang('New product')) . '</label>
                                <select class="form-control" id="target" name="target">' . $output_target . '</select></div>';
    }

    if ($shown) {
        $seen = $shown['seen'];
        $sentences = array(lang(array('string' => 'Running subscriptions of this product: {var:1}. The move can be made on {var:2} of them now.', 'vars' => array($number($seen['total']), $number($seen['can'])))));
        $refusals = '';

        foreach ($seen['refused'] as $code => $count) {
            $refusals .= '
                        <li>' . h($number($count) . ' × ' . pg_subscription_bulk_refusal_text($move, $code)) . '</li>';
        }

        $startable = ($seen['can'] > 0) && (($move === 'skip') || ($shown['target'] > 0));

        if ($move === 'skip') {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_skip_ends.php');
            $moving = array_column(array_filter($shown['rows'], function ($row) {
                return pg_subscription_skip_refusal($row) === '';
            }), null, 'id');
            $ending = count(array_unique(array_column(array_intersect_key($moving, pg_subscription_skip_ends($moving, null, true)), 'user_id')));
            $words = array(
                lang('Nothing is charged or sent on the day of each one\'s next charge; the charge moves one period on.'),
                lang('Each skip can be taken back on the subscription\'s own page until the day before.'),
                lang('The customer is not e-mailed.'),
            );

            if ($ending > 0) {
                $words[] = lang(array('string' => 'Customers whose access or membership ends before their next charge: {var:1}. It opens again with the next delivery. Please tell them yourself; the list of the finished run names them.', 'vars' => array($number($ending))));
            }
        } elseif ($shown['target'] > 0) {
            $words = array(
                lang(array('string' => 'From its next renewal each one is {var:1}, in the quantity it has now, at the price of that product.', 'vars' => array($product_name($shown['target'])))),
                lang('A higher amount starts only once the customer was told of it in time.'),
                pg_subscription_bulk_mail_text(pg_subscription_change_mails(), pg_subscription_price_mail_on()),
                lang('One whose address, quantity, stock or form does not allow the new product is left as it is and named in the list.'),
            );
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_skip_ends.php');
            $ending = pg_subscription_change_ends_all_text($product_id, $shown['target']);

            if ($ending !== '') {
                array_splice($words, 1, 0, array($ending));
            }
        } else {
            $words = array($shown['targets'] ? lang('Choose the new product to see what happens.')
                : lang('No other product can take its place: one has to be on sale in the same product group, with the same period and number of payments.'));
        }

        $output_effect = '
            <div class="card pg-card mb-7">
                <h2 class="card-header bg-reset border-0 pg-title-section">' . h(lang('What will happen')) . '</h2>
                <div class="card-body">
                    <p class="fw-semibold mb-3">' . h($sentences[0]) . '</p>' . (($refusals !== '') ? '
                    <p class="mb-2">' . h(lang('Not possible now, and left as they are:')) . '</p>
                    <ul class="mb-3">' . $refusals . '
                    </ul>' : '') . (($seen['can'] > 0) ? '
                    ' . ($startable ? ((pg_subscription_bulk_lead_text($seen) !== '') ? '<p class="mb-2">' . h(pg_subscription_bulk_lead_text($seen)) . '</p>' : '') . '
                    <ul class="mb-0"><li>' . implode('</li><li>', array_map('h', $words)) . '</li></ul>' : '<p class="fg-secondary mb-0">' . h(implode(' ', $words)) . '</p>') : '') . ($startable ? '
                    <form method="post" action="edit_subscriptions.php" class="disable_shortcut mt-5">
                        ' . get_token_field() . '
                        <input type="hidden" name="action" value="start">
                        <input type="hidden" name="product" value="' . $product_id . '">
                        <input type="hidden" name="move" value="' . $move . '">
                        <input type="hidden" name="target" value="' . $shown['target'] . '">
                        <input type="hidden" name="state" value="' . h($shown['state']) . '">
                        <button type="submit" class="pg-button pg-button-fill" data-confirm-content="' . h($sentences[0] . ' ' . implode(' ', $words)) . '"><i class="bi bi-' . (($move === 'skip') ? 'skip-end-circle' : 'arrow-left-right') . '" aria-hidden="true"></i>' . h(($move === 'skip') ? lang('Skip for all') : lang('Change all')) . '</button>
                    </form>' : '') . '
                </div>
            </div>';
    }

    $output_runs = '';

    foreach (pg_subscription_bulk_runs() as $id => $kept) {
        $output_runs .= '
                        <a class="pg-card-inner-row text-decoration-none" href="edit_subscriptions.php?run=' . (int) $id . '"><span class="pg-look-grow"><strong class="pg-list-row-title text-break">' . h($run_title($kept)) . '</strong><span class="d-block pg-text-meta">' . h($counts_line($kept['counts']) . ' · ' . $moment($kept['started'])) . '</span></span>' . $run_pill($kept) . '</a>';
    }

    $output_content = '
            <div class="card pg-card mb-7">
                <h2 class="card-header bg-reset border-0 pg-title-section">' . h(lang('Product and move')) . '</h2>
                <div class="card-body">' . ($products ? '
                    <form method="get" action="edit_subscriptions.php" class="disable_shortcut">
                        <div class="row g-5 align-items-end">
                            <div class="col-12 md:col-6"><label class="form-label" for="product">' . h(lang('Product')) . '</label>
                                <select class="form-control" id="product" name="product" required>' . $output_products . '</select></div>
                            <div class="col-12 md:col-6"><label class="form-label" for="move">' . h(lang('What to do')) . '</label>
                                <select class="form-control" id="move" name="move">' . $output_moves . '</select></div>' . $output_target . '
                            <div class="col-auto"><button type="submit" class="pg-button pg-button-quiet">' . h(lang('Show what happens')) . '</button></div>
                        </div>
                    </form>' : '
                    <p class="fg-secondary mb-0">' . h(lang('No product has a running subscription.')) . '</p>') . '
                </div>
            </div>' . $output_effect . (($output_runs !== '') ? '
            <div class="card pg-card mb-7">
                <h2 class="card-header bg-reset border-0 pg-title-section">' . h(lang('Runs of the last 30 days')) . '</h2>
                <div class="card-body">
                    <div class="pg-card-inner">' . $output_runs . '
                    </div>
                </div>
            </div>' : '');
}

$title = lang('Skip or change for a product');

echo
    pg_page_shell(array(
        'title'               => $title,
        'extra classes'       => 'store pg-measure-edit',
        'icon'                => 'store',
        'heading'             => $title,
        'heading_description' => lang('One move for every running subscription of a product.'),
        'cancel'              => array('enable' => 'true', 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . ($run ? '/edit_subscriptions.php' : '/view_subscriptions.php')),
        'breadcrumb'          => array(
            array('label' => lang('Subscriptions'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_subscriptions.php'),
            array('label' => $title),
        ),
    )) . '
<main id="content" class="container-fluid">
    ' . $liveform->output_errors() . '
    ' . $liveform->output_notices() . '
    <div class="row">
        <div class="col-12">' . $output_content . '
        </div>
    </div>
</main>' . $output_scripts . output_footer();

$liveform->remove_form();

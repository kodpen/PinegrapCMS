<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * "Change" of the Subscriptions screen: another product, quantity or form
 * answers for a customer who asks. The amount is looked at first and saved
 * second; the rules are includes/fn/subscription_change.php, the shop's words
 * includes/fn/subscription_change_shop.php.
 *
 * Called with ?id=, and &product=&quantity= to look at an amount.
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

$user = validate_user();
validate_ecommerce_access($user);
pg_shop_part_refuse('subscriptions');

require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_change_shop.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/save_bar.php');

// Each of these is one value: one sent as an array counts as not given.
pg_request_single_values(array('id', 'product', 'quantity', 'amount', 'day', 'state'));

$id = is_scalar($_REQUEST['id'] ?? null) ? (int) $_REQUEST['id'] : 0;
$product_id = is_scalar($_REQUEST['product'] ?? null) ? (int) $_REQUEST['product'] : 0;
$quantity = is_scalar($_REQUEST['quantity'] ?? null) ? (int) $_REQUEST['quantity'] : 0;
$subscription_url = PATH . SOFTWARE_DIRECTORY . '/view_subscriptions.php' . (($id > 0) ? '?id=' . $id . pg_subscription_send_to_query() : '');
$liveform = new liveform('edit_subscription');

// Back to the subscription with a message there.
$leave = function ($refusal, $notice = '') use ($liveform, $subscription_url) {
    $liveform->remove_form();
    $target = new liveform('view_subscriptions');

    if ($refusal !== '') {
        $target->mark_error('_error', h($refusal));
    } else {
        $target->add_notice(h($notice));
    }

    go($subscription_url);
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validate_token_field();

    $saved = pg_subscription_change_posted(null, $id, $_POST, pg_subscription_operator_detail($user));

    if ($saved['result'] === 'done') {
        $goods = $saved['quantity'] . ' × ' . pg_product_store_name($saved['product']['short_description'], $saved['product']['name']);
        $words = $saved['same'] ? array(lang('The answers have been saved.')) : pg_subscription_change_shop_words($saved['row'], $saved['effect'], $goods);

        $leave('', lang('The subscription is changed.') . ' ' . implode(' ', $words));
    }

    if (!$saved['again']) {
        $leave(implode(' ', $saved['errors']));
    }

    foreach ($saved['errors'] as $key => $error) {
        $liveform->mark_error('_error_' . $key, h($error));
    }

    go(PATH . SOFTWARE_DIRECTORY . '/' . pg_subscription_change_shop_url($id, $product_id, $quantity) . pg_subscription_send_to_query());
}

$record = pg_subscription_operator_record($id);

if ($record === null) {
    output_error(lang('Record not found.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.', 404);
}

$form = pg_subscription_line_ready() ? pg_subscription_change_form($id, $product_id, $quantity, true) : null;

if (!$form || !$form['products']) {
    $row = pg_subscription_line_ready() ? call_user_func(pg_subscription_change_io()['read'], $id) : null;
    $code = $row ? pg_subscription_change_refusal($row) : 'gone';

    $leave(($code !== '') && ($code !== 'gone') ? pg_subscription_change_refusal_text($code) : lang('This subscription cannot be changed: its first order or its product is gone, or it may not be renewed any more.'));
}

$output_options = '';

foreach ($form['products'] as $option_id => $name) {
    $output_options .= '<option value="' . (int) $option_id . '"' . (((int) $option_id === $form['product']) ? ' selected' : '') . '>' . h($name) . '</option>';
}

$output_effect = '';
$output_form = '';
$output_save = '';

if ($form['refusal'] !== '') {
    $output_effect = '<p class="fw-semibold mb-0" role="alert">' . h($form['refusal']) . '</p>';
} elseif ($form['same']) {
    $output_effect = '<p class="fg-secondary mb-0">' . h((count($form['products']) > 1)
        ? lang('Choose another product or quantity to see what it costs.') : lang('Choose another quantity to see what it costs.')) . '</p>';
} else {
    $effect = $form['effect'];
    $words = pg_subscription_change_shop_words($form['row'], $effect, $form['quantity'] . ' × ' . $form['products'][$form['product']]);
    $output_effect = '<p class="fw-semibold text-break mb-2">' . h($words[0]) . '</p><p class="mb-2">' . h($words[1]) . '</p>' . (($form['ends'] !== '') ? '<p class="mb-2">' . h($form['ends']) . '</p>' : '') . (($form['leaves'] !== '') ? '<p class="mb-2">' . h($form['leaves']) . '</p>' : '') . '
                        <p class="fg-secondary mb-0">' . h(pg_subscription_change_shop_mail_text($effect['from'] > 0)) . '</p>';
}

foreach ($form['blocks'] as $block) {
    $output_form .= pg_subscription_change_shop_form_html($block);
}

if (($form['refusal'] === '') && $form['saves']) {
    $output_save = '<button type="submit" form="subscription_change" data-pg-save-shortcut class="pg-button pg-button-fill">' . h(lang('Save')) . '</button>';
}

$facts = $record['row'];
$next_charge = pg_subscription_operator_next_charge($facts);
$title = lang('Subscription') . ' #' . $id;

echo
    pg_page_shell(array(
        'title'               => lang('Change the subscription'),
        'extra classes'       => 'store pg-measure-edit',
        'icon'                => 'store',
        'heading'             => lang('Change the subscription'),
        'heading_description' => h($title),
        'cancel'              => array('enable' => 'true', 'url' => $subscription_url),
        'breadcrumb'          => array(
            array('label' => lang('Subscriptions'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_subscriptions.php'),
            array('label' => $title, 'url' => h($subscription_url)),
            array('label' => lang('Change')),
        ),
    )) . '
<main id="content" class="container-fluid">
    ' . $liveform->output_errors() . '
    ' . $liveform->output_notices() . '
    <div class="row g-7">
        <div class="col-12 lg:col-8 2xl:col-9 order-1">
            <div class="card pg-card mb-7">
                <h2 class="card-header bg-reset border-0 pg-title-section">' . h(lang('Product and quantity')) . '</h2>
                <div class="card-body">
                    <form method="get" action="edit_subscription.php" class="disable_shortcut">
                        <input type="hidden" name="send_to" value="' . h(pg_send_to_url('')) . '">
                        <input type="hidden" name="id" value="' . $id . '">
                        <div class="row g-5 align-items-end mb-5">
                            <div class="col-12 md:col-6"><label class="form-label" for="product">' . h(lang('Product')) . '</label>
                                <select class="form-control" id="product" name="product">' . $output_options . '</select></div>
                            <div class="col-5 md:col-2"><label class="form-label" for="quantity">' . h(lang('Quantity')) . '</label>
                                <input type="number" class="form-control" id="quantity" name="quantity" value="' . (int) $form['quantity'] . '" min="1" max="' . pg_subscription_change_most() . '" required></div>
                            <div class="col-auto"><button type="submit" class="pg-button pg-button-quiet">' . h(lang('Show the amount')) . '</button></div>
                        </div>
                    </form>
                    ' . $output_effect . '
                </div>
            </div>
            <form method="post" action="edit_subscription.php?id=' . $id . h(pg_subscription_send_to_query()) . '" id="subscription_change" autocomplete="off">
                ' . get_token_field() . '
                <input type="hidden" name="id" value="' . $id . '">
                <input type="hidden" name="product" value="' . (int) $form['product'] . '">
                <input type="hidden" name="quantity" value="' . (int) $form['quantity'] . '">
                <input type="hidden" name="amount" value="' . (int) $form['amount'] . '">
                <input type="hidden" name="day" value="' . h($form['day']) . '">
                <input type="hidden" name="state" value="' . h($form['state']) . '">' . (($output_form !== '') ? '
                <div class="card pg-card mb-7">
                    <h2 class="card-header bg-reset border-0 pg-title-section">' . h(lang('Form')) . '</h2>
                    <div class="card-body">' . $output_form . '
                    </div>
                </div>' : '') . '
            </form>
        </div>
        <div class="col-12 lg:col-4 2xl:col-3 order-2">
            <div class="position-sticky" style="top:3.3rem;">
                <div class="card pg-card mb-7">
                    <h2 class="card-header bg-reset border-0 pg-title-section">' . h(lang('Subscription now')) . '</h2>
                    <div class="card-body pt-0">
                        <dl class="pg-kv">
                            <div><dt>' . h(lang('Customer')) . '</dt><dd class="text-break">' . h(pg_subscription_operator_customer_text($facts)) . '</dd></div>
                            <div><dt>' . h(lang('Product')) . '</dt><dd class="text-break">' . h((string) $facts['product_name']) . '</dd></div>
                            <div><dt>' . h(lang('Quantity')) . '</dt><dd>' . (int) $facts['line_quantity'] . '</dd></div>
                            <div><dt>' . h(lang('Amount')) . '</dt><dd>' . h(trim(pg_money_figure((int) $facts['amount'] / 100, (string) $facts['currency']) . ' ' . (string) $facts['currency'])) . '</dd></div>
                            <div><dt>' . h(((string) $facts['status'] === 'paused') ? lang('Next charge if resumed') : lang('Next charge')) . '</dt><dd>' . (($next_charge > 0) ? h(get_absolute_time(array('timestamp' => $next_charge, 'type' => 'date', 'format' => 'plain_text'))) : '–') . '</dd></div>
                        </dl>
                    </div>
                </div>
            </div>
        </div>
        ' . pg_save_bar('
            <a class="pg-button pg-button-quiet" href="' . h($subscription_url) . '">' . h(lang('Cancel')) . '</a>
            ' . $output_save) . '
    </div>
    ' . pg_subscription_change_shop_scripts($form['blocks']) . '
</main>' . output_footer();

$liveform->remove_form();

<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Changing a subscription's product, quantity and form answers as its
 * customer does it in My Account: the button on a row, the form behind it
 * with the amount the next charge takes, and the post it is saved with. What
 * may be changed and what it costs is decided in
 * includes/fn/subscription_change.php.
 *
 * The form is two: the first asks for the amount of a product and quantity
 * (a plain GET of the page), the second saves what the page shows, with the
 * amount and the day it was shown with. Neither needs a script.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_change.php');

/**
 * The page that shows a subscription's change form, at the form.
 *
 * @param string $page_url   the My Account page (a path)
 * @param int    $id         the subscription
 * @param int    $product_id the product looked at, 0 for the one renewed now
 * @param int    $quantity
 * @return string
 */
function pg_subscription_change_form_url($page_url, $id, $product_id = 0, $quantity = 0)
{
    return $page_url . ((strpos($page_url, '?') === false) ? '?' : '&') . 'change_subscription=' . (int) $id
        . (((int) $product_id > 0) ? '&product=' . (int) $product_id . '&quantity=' . (int) $quantity : '')
        . '#pg-subscription-change-' . (int) $id;
}

/**
 * The rows with what the change button and the open form need: change, with
 * offered (the button shows) and, on the row the page asks for, form
 * (pg_subscription_change_form()). A row that cannot be changed now has none.
 *
 * @param array $rows  pg_subscription_customer_rows()
 * @param array $asked the page's query: change_subscription, product, quantity
 * @return array
 */
function pg_subscription_change_account_rows(array $rows, array $asked)
{
    if (!pg_subscriptions_ready() || !pg_subscription_line_ready()) {
        return $rows;
    }

    $number = function ($name) use ($asked) {
        return (isset($asked[$name]) && is_scalar($asked[$name])) ? (int) $asked[$name] : 0;
    };
    $open = $number('change_subscription');

    foreach ($rows as $key => $row) {
        $offered = pg_subscription_change_refusal($row) === '';
        $rows[$key]['change'] = array('offered' => $offered);

        if ($offered && ((int) $row['id'] === $open)) {
            $rows[$key]['change']['form'] = pg_subscription_change_form((int) $row['id'], $number('product'), $number('quantity'));
        }
    }

    return $rows;
}

/**
 * What the open form shows.
 *
 * @param int  $id         a subscription of the signed-in customer
 * @param int  $product_id the product looked at, 0 for the one renewed now
 * @param int  $quantity
 * @param bool $by_shop    drawn for the shop, whose dearer goods wait
 * @return array|null products (id => name), product (the chosen one's id),
 *                    quantity, refusal (words, '' when it can
 *                    be saved), summary (what is charged and from when),
 *                    lines (the lines under it), blocks (the product's form,
 *                    _pg_cart_item_form_blocks()), saves (whether there is
 *                    anything to save), amount, day, state
 *                    (pg_subscription_change_state()), effect
 *                    (pg_subscription_change_effect()), same (the line
 *                    renewed now) and row; null when the row cannot be
 *                    changed
 */
function pg_subscription_change_form($id, $product_id, $quantity, $by_shop = false)
{
    $row = call_user_func(pg_subscription_change_io()['read'], (int) $id);

    if (!is_array($row) || (pg_subscription_change_refusal($row) !== '')) {
        return null;
    }

    $products = pg_subscription_change_products($row);

    if (!$products) {
        return array('products' => array());
    }

    $asked = (int) $product_id > 0;
    $product_id = $asked ? (int) $product_id : (int) $row['change_product_id'];
    $product = $products[$product_id] ?? null;
    $quantity = $asked ? (int) $quantity : (int) $row['change_quantity'];
    $code = pg_subscription_change_line_refusal($row, $product, $quantity);
    $same = pg_subscription_change_is_same($row, $product_id, $quantity);
    $quote = null;

    if ($code === '') {
        $quote = $same ? array('amount' => (int) $row['amount']) : pg_subscription_change_quote($row, $product_id, $quantity);
        $code = ($quote === null) ? 'gone' : '';
    }

    $form = array(
        'products' => array_map(function ($product) {
            return pg_product_store_name($product['short_description'], $product['name']);
        }, $products),
        'product'  => $product_id,
        'quantity' => $quantity,
        'refusal'  => pg_subscription_change_form_refusal_text($code, $product, $asked),
        'summary'  => '',
        'lines'    => array(),
        'blocks'   => array(),
        'saves'    => false,
        'amount'   => 0,
        'day'      => date('Y-m-d', (int) $row['next_charge_at']),
        'state'    => '',
    );

    if ($code !== '') {
        return $form;
    }

    $form['amount'] = (int) $quote['amount'];
    $form['blocks'] = pg_subscription_change_blocks($row, $product, $quantity);
    $form['saves'] = !$same || $form['blocks'];
    $form['same'] = $same;
    $form['row'] = $row;
    $form['effect'] = pg_subscription_change_effect($row, $form['amount'], $by_shop, null, $same);
    $form['state'] = pg_subscription_change_state($row, $form['effect']);
    list($form['summary'], $form['lines']) = pg_subscription_change_words($row, $form['products'][$product_id], $quantity, $quote, $same);
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_skip_ends.php');
    $form['ends'] = pg_subscription_change_ends_text($row, $product_id);
    $form['leaves'] = pg_subscription_change_leaves_text($row, $product_id);
    $form['lines'] = array_merge($form['lines'], array_filter(array($form['ends'], $form['leaves']), 'strlen'));

    return $form;
}

/**
 * Why the form cannot be saved as it stands. The form opens on the product
 * renewed now, which is not among the choices when its form asks for a file:
 * nobody chose it, so another one is asked for.
 *
 * @param string     $code    pg_subscription_change_refusal_text()'s, '' for none
 * @param array|null $product the product looked at
 * @param bool       $asked   whether it was chosen
 * @return string plain text
 */
function pg_subscription_change_form_refusal_text($code, $product, $asked)
{
    return (($code === 'product') && !$asked)
        ? lang('The quantity of the current product cannot be changed here. Choose another product to see what it costs.')
        : pg_subscription_change_refusal_text($code, $product);
}

/**
 * That the product renewed now could not be chosen again after a change: a
 * set, which is never offered, or one that is off sale or sold out. Asked of
 * what would be offered after it.
 *
 * @param array $row
 * @param int   $product_id the product changed to
 * @return string plain text, '' when the way back is open
 */
function pg_subscription_change_leaves_text($row, $product_id)
{
    $now = (int) $row['change_product_id'];

    if (((int) $product_id === $now) || isset(pg_subscription_change_products(array('change_product_id' => (int) $product_id) + $row, $now)[$now])) {
        return '';
    }

    $product = db_item("SELECT name, short_description FROM products WHERE id = '" . $now . "'");

    return $product ? lang(array(
        'string' => '{var:1} is not offered at present: after this change it cannot be chosen again.',
        'vars'   => array(pg_product_store_name($product['short_description'], $product['name'])),
    )) : '';
}

/**
 * What the form says of the amount. Pure but for the site's number and date
 * form and the words.
 *
 * @param array  $row      with its facts and told
 * @param string $name     the product
 * @param int    $quantity
 * @param array  $quote    pg_subscription_change_quote(); for the line renewed
 *                         now its amount
 * @param bool   $same     it is the line renewed now
 * @return array the summary and the lines under it, plain text
 */
function pg_subscription_change_words($row, $name, $quantity, $quote, $same)
{
    $money = function ($amount) use ($row) {
        return trim(pg_money_figure((int) $amount / 100, (string) $row['currency']) . ' ' . (string) $row['currency']);
    };
    $day = function ($time) {
        return _pg_sw_short_date((int) $time, pg_sw_default_date_format('date'));
    };
    $line = (int) $quantity . ' × ' . $name;
    $told = pg_subscription_change_told($row, time());

    // Its own answers alone: an amount told before stays told.
    if ($same && $told) {
        $from = array_map(function ($change) use ($money, $day) {
            return lang(array('string' => 'New amount from {var:1}: {var:2}', 'vars' => array($day(strtotime($change['date'])), $money($change['amount']))));
        }, $told);

        return array($line . ': ' . array_shift($from),
            array_merge(array(lang(array('string' => 'Until then you go on with what you have now. The amount now: {var:1}', 'vars' => array($money($quote['amount']))))), $from));
    }

    if ($same) {
        return array($line . ': ' . lang(array('string' => 'The amount stays {var:1}.', 'vars' => array($money($quote['amount'])))), array());
    }

    $lines = array();

    if ($quote['tax'] > 0) {
        $lines[] = lang(array('string' => 'Tax included: {var:1}', 'vars' => array($money($quote['tax']))));
    }

    $lines[] = lang(array('string' => 'Until then you go on with what you have now. The amount now: {var:1}', 'vars' => array($money($row['amount']))));

    // The customer agrees to another amount than the one they were told.
    foreach ($told as $change) {
        $lines[] = lang(array('string' => 'Without this change it would be {var:1} from {var:2} on.', 'vars' => array($money($change['amount']), $day(strtotime($change['date'])))));
    }

    $lines[] = lang('No discount code and no offer counts for a subscription\'s renewals, and no shipping is added.');

    return array($line . ': ' . (pg_subscription_change_after_resume($row)
        ? lang(array('string' => 'New amount from the first renewal after you resume it: {var:1}', 'vars' => array($money($quote['amount']))))
        : lang(array('string' => 'New amount from {var:1}: {var:2}', 'vars' => array($day($row['next_charge_at']), $money($quote['amount']))))), $lines);
}

/**
 * What the page says once a change is saved: what is renewed now, from which
 * day, and what is charged then. It says all of it, as a shop may send no
 * mail about a change.
 *
 * @param array  $row      the subscription before the change, for its currency
 *                         and the day of its next charge
 * @param string $name     the product's name
 * @param int    $quantity
 * @param int    $due      what is charged that day, in minor units
 * @return string plain text
 */
function pg_subscription_change_done_text($row, $name, $quantity, $due)
{
    if (pg_subscription_change_after_resume($row)) {
        return lang(array(
            'string' => 'Your subscription is changed. From the first renewal after you resume it you get {var:1}, and {var:2} is charged then.',
            'vars'   => array((int) $quantity . ' × ' . $name, trim(pg_money_figure((int) $due / 100, (string) $row['currency']) . ' ' . (string) $row['currency'])),
        ));
    }

    return lang(array(
        'string' => 'Your subscription is changed. From {var:1} on you get {var:2}, and {var:3} is charged that day.',
        'vars'   => array(
            _pg_sw_short_date((int) $row['next_charge_at'], pg_sw_default_date_format('date')),
            (int) $quantity . ' × ' . $name,
            trim(pg_money_figure((int) $due / 100, (string) $row['currency']) . ' ' . (string) $row['currency']),
        ),
    ));
}

/* ---------------------------------------------------------------------------
   The product's form
   --------------------------------------------------------------------------- */

/**
 * A product's form fields as the change asks them.
 *
 * @param array $product pg_subscription_change_product_columns()
 * @return array form_fields rows
 */
function pg_subscription_change_fields($product)
{
    if ((int) ($product['form'] ?? 0) !== 1) {
        return array();
    }

    // `rows` and `cols` are reserved words.
    return (array) db_items("SELECT id, name, label, type, required, default_value, `rows` AS rows_, `cols` AS cols_, size, maxlength, multiple, information, wysiwyg
        FROM form_fields
        WHERE (product_id = '" . (int) $product['id'] . "') AND (form_type = 'product')
        ORDER BY sort_order, id");
}

/**
 * The answers the subscription's renewals carry now: its own, else the first
 * order's.
 *
 * @param array $row the subscriptions row
 * @return array[] pg_subscription_line_answers()
 */
function pg_subscription_change_answers_now($row)
{
    $own = pg_subscription_line_answers($row['line_answers'] ?? null);

    return $own ?? (array) db_items("SELECT form_field_id AS field_id, " . pg_form_data_name_sql() . " AS name, type, data, quantity_number AS unit
        FROM form_data
        WHERE (order_item_id = '" . (int) $row['order_item_id'] . "') AND (order_item_id > 0) AND (form_id = 0) AND (file_id = 0)"
        . (pg_schema_has('form_data', 'part_product_id') ? ' AND (part_product_id = 0)' : '') . "
        ORDER BY id");
}

/**
 * Answers dealt to a product's fields: by the field they were given to, else
 * by its name, so the grind chosen for one coffee is chosen for the next.
 * Pure.
 *
 * @param array[] $answers pg_subscription_change_answers_now()
 * @param array   $fields  pg_subscription_change_fields()
 * @return array rows as _pg_cart_item_form_blocks() reads a line's form_data
 */
function pg_subscription_change_answers_dealt(array $answers, array $fields)
{
    $ids = array();
    $by_name = array();

    foreach ($fields as $field) {
        if ((string) $field['type'] !== 'information') {
            $ids[(int) $field['id']] = (int) $field['id'];
            $by_name += array(mb_strtolower(trim((string) $field['name'])) => (int) $field['id']);
        }
    }

    unset($by_name['']);
    $dealt = array();

    foreach ($answers as $answer) {
        $id = $ids[(int) $answer['field_id']] ?? ($by_name[mb_strtolower(trim((string) $answer['name']))] ?? 0);

        if ($id > 0) {
            $dealt[] = array('form_field_id' => $id, 'data' => (string) $answer['data'], 'quantity_number' => max(1, (int) $answer['unit']), 'file_id' => 0, 'file_size' => 0);
        }
    }

    return $dealt;
}

/**
 * The options of some fields, field id => list of name and value.
 *
 * @param array $fields
 * @return array
 */
function pg_subscription_change_options(array $fields)
{
    $ids = array();
    $options = array();

    foreach ($fields as $field) {
        if (pg_cf_type_has_options((string) $field['type'])) {
            $ids[] = (int) $field['id'];
        }
    }

    foreach ($ids ? (array) db_items("SELECT form_field_id, label, value FROM form_field_options WHERE form_field_id IN (" . implode(', ', $ids) . ") ORDER BY sort_order, id") : array() as $option) {
        $options[(int) $option['form_field_id']][] = array('name' => (string) $option['label'], 'value' => (string) $option['value']);
    }

    return $options;
}

/**
 * The chosen product's form with the answers its controls show: those of a
 * post that was not taken, else those the renewals carry now.
 *
 * @param array $row
 * @param array $product
 * @param int   $quantity
 * @return array _pg_cart_item_form_blocks(), the subscription in the place of
 *               the cart's line; empty without a form
 */
function pg_subscription_change_blocks($row, $product, $quantity)
{
    $fields = pg_subscription_change_fields($product);
    $kept = &$_SESSION['software']['subscription_change'];
    $typed = (is_array($kept) && ((int) $kept['id'] === (int) $row['id']) && ((int) $kept['product'] === (int) $product['id'])) ? $kept['answers'] : null;
    $kept = null;

    if (!$fields) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_catalog.php');

    return _pg_cart_item_form_blocks((int) $row['id'], $fields, pg_subscription_change_answers_dealt($typed ?? pg_subscription_change_answers_now($row), $fields),
        pg_subscription_change_options($fields), $quantity, (string) $product['form_quantity_type'],
        ((string) $product['form_name'] !== '') ? (string) $product['form_name'] : pg_product_store_name($product['short_description'], $product['name']));
}

/**
 * The posted answers of a product's form, checked as the cart checks them.
 * Pure but for the site's date form.
 *
 * @param array $fields   pg_subscription_change_fields()
 * @param array $options  pg_subscription_change_options()
 * @param int   $id       the subscription, the line's number in the names
 * @param int   $pieces   how many pieces have a form
 * @param array $post
 * @return array answers (pg_subscription_line_answers()) and errors (plain
 *               text, each once)
 */
function pg_subscription_change_answers_posted(array $fields, array $options, $id, $pieces, array $post)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_form_pieces.php');

    $answers = array();
    $errors = array();

    for ($piece = 1; $piece <= (int) $pieces; $piece++) {
        foreach ($fields as $field) {
            $type = (string) $field['type'];

            if (in_array($type, array('information', 'file upload'), true)) {
                continue;
            }

            $value = pg_cf_posted_value($post['order_item_' . (int) $id . '_quantity_number_' . $piece . '_form_field_' . (int) $field['id']] ?? '',
                array('type' => $type, 'multiple' => $field['multiple'] ?? 0));
            $error = pg_product_form_value_error($field, $value, array_column($options[(int) $field['id']] ?? array(), 'value'));

            if ($error !== null) {
                $errors[] = html_entity_decode(strip_tags($error), ENT_QUOTES, 'UTF-8');
            }

            // A field with several choices is a row a choice, as in the cart.
            foreach ((is_array($value) && $value) ? $value : array(is_array($value) ? '' : $value) as $one) {
                $answers[] = array(
                    'field_id' => (int) $field['id'],
                    'name'     => (string) $field['name'],
                    'type'     => in_array($type, array('date', 'date and time', 'time'), true) ? $type : 'standard',
                    'data'     => ($error === null) ? (string) prepare_form_data_for_input(trim((string) $one), $type) : trim((string) $one),
                    'unit'     => $piece,
                );
            }
        }
    }

    $by_id = array_column($fields, null, 'id');
    $given = array_map(function ($answer) {
        return array('quantity_number' => $answer['unit'], 'form_field_id' => $answer['field_id'], 'data' => $answer['data']);
    }, $answers);

    foreach (pg_product_form_missing($fields, $pieces, $given) as $missing) {
        $field = $by_id[$missing['field_id']];
        $label = trim((string) $field['label']);
        $errors[] = lang(array('string' => '{var:1} is required.', 'vars' => array(($label !== '') ? $label : (string) $field['name'])));
    }

    return array('answers' => $answers, 'errors' => array_values(array_unique($errors)));
}

/* ---------------------------------------------------------------------------
   Saving
   --------------------------------------------------------------------------- */

/**
 * Takes the customer's change from the form they sent.
 *
 * @param int   $user_id the signed-in customer
 * @param int   $id      the subscription
 * @param array $post    product, quantity, amount, day and state as the page
 *                       showed them, and the product's form
 * @return array done, texts (what to tell, plain text) and again: whether the
 *               form is shown again
 */
function pg_subscription_change_customer($user_id, $id, array $post)
{
    $saved = pg_subscription_change_posted((int) $user_id, $id, $post, 'customer');

    if ($saved['result'] === 'done') {
        $row = $saved['row'];
        $product = $saved['product'];
        $due = $saved['same'] ? pg_subscription_change_due($row) : $saved['effect']['charged'];

        return array('done' => true, 'texts' => array(pg_subscription_change_done_text($row, pg_product_store_name($product['short_description'], $product['name']), $saved['quantity'], $due)), 'again' => false);
    }

    return array('done' => false, 'texts' => $saved['errors'], 'again' => $saved['again']);
}

/**
 * Saves the change a form sent, the customer's or the shop's.
 *
 * @param int|null $user_id the signed-in customer, null for the shop
 * @param int      $id      the subscription
 * @param array    $post    product, quantity, amount, day and state as the
 *                          page showed them, and the product's form
 * @param string   $who     pg_subscription_change_set()
 * @return array result (done, answers or a refusal's code), errors (plain
 *               text) and again (whether the form is shown again); when done
 *               row (before the change), product, quantity, effect and same
 */
function pg_subscription_change_posted($user_id, $id, array $post, $who)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_form_pieces.php');

    $number = function ($name) use ($post) {
        return (isset($post[$name]) && is_scalar($post[$name])) ? (int) $post[$name] : 0;
    };
    $answer = function ($code, $product = null) {
        return array('result' => $code, 'errors' => array(pg_subscription_change_refusal_text($code, $product)), 'again' => !in_array($code, array('not_found', 'closed', 'due', 'today', 'donation'), true));
    };

    if (!pg_subscriptions_ready() || !pg_subscription_line_ready()) {
        return $answer('not_found');
    }

    $io = pg_subscription_change_io();
    $row = call_user_func($io['read'], (int) $id);

    if (!is_array($row) || (($user_id !== null) && (((int) $user_id <= 0) || ((int) $row['user_id'] !== (int) $user_id)))) {
        return $answer('not_found');
    }

    $code = pg_subscription_change_refusal($row);

    if ($code !== '') {
        return $answer($code);
    }

    $quantity = $number('quantity');
    $product = call_user_func($io['product'], $row, $number('product'));
    $code = pg_subscription_change_line_refusal($row, $product, $quantity);

    if ($code !== '') {
        return $answer($code, $product);
    }

    $answers = null;
    $fields = pg_subscription_change_fields($product);

    if ($fields) {
        $posted = pg_subscription_change_answers_posted($fields, pg_subscription_change_options($fields), (int) $id,
            pg_product_form_pieces($product['form_quantity_type'], $quantity, 0), $post);
        $answers = $posted['answers'];
        // Shown again by the form should this post not be taken.
        $_SESSION['software']['subscription_change'] = array('id' => (int) $id, 'product' => (int) $product['id'], 'answers' => $answers);

        if ($posted['errors']) {
            return array('result' => 'answers', 'errors' => $posted['errors'], 'again' => true);
        }
    }

    $result = pg_subscription_change_set($id, $user_id, array('product_id' => (int) $product['id'], 'quantity' => $quantity, 'answers' => $answers),
        array('amount' => $number('amount'), 'day' => is_string($post['day'] ?? null) ? $post['day'] : '',
            'state' => is_string($post['state'] ?? null) ? $post['state'] : ''), $who, $io);

    if ($result['result'] !== 'done') {
        return $answer($result['result'], $result['product']);
    }

    unset($_SESSION['software']['subscription_change']);

    return array('result' => 'done', 'errors' => array(), 'again' => false, 'row' => $row, 'product' => $product, 'quantity' => $quantity, 'effect' => $result['effect'],
        'same' => pg_subscription_change_is_same($row, (int) $product['id'], $quantity));
}

/**
 * The lines before and after a change for the history, with the products'
 * names in the place of their numbers.
 *
 * @param string $lines pg_subscription_change_detail_parts()
 * @return string plain text
 */
function pg_subscription_change_lines_text($lines)
{
    return (string) preg_replace_callback('/#(\d+)/', function ($match) {
        $product = db_item("SELECT name, short_description FROM products WHERE id = '" . (int) $match[1] . "'");

        return $product ? pg_product_store_name($product['short_description'], $product['name']) : $match[0];
    }, (string) $lines);
}

/* ---------------------------------------------------------------------------
   Markup
   --------------------------------------------------------------------------- */

/**
 * The link that opens a row's change form, or the open form. Site output,
 * Bootstrap 5.3.8.
 *
 * @param array  $change     pg_subscription_change_account_rows()
 * @param int    $id         the subscription
 * @param string $product    its product's name
 * @param string $action_url subscription_action.php
 * @param string $send_to    the page to come back to (a path)
 * @param string $token      the session's form token
 * @return string '' for a row that cannot be changed
 */
function pg_subscription_change_account_html($change, $id, $product, $action_url, $send_to, $token)
{
    if (empty($change['offered'])) {
        return '';
    }

    if (!is_array($change['form'] ?? null)) {
        return '<a href="' . h(pg_subscription_change_form_url($send_to, $id)) . '" class="btn btn-sm btn-outline-secondary">' . h(lang('Change'))
            . '<span class="visually-hidden">: ' . h($product) . '</span></a>';
    }

    $form = $change['form'];
    $box = 'pg-subscription-change-' . (int) $id;
    $cancel = '<a href="' . h($send_to) . '" class="btn btn-sm btn-outline-secondary">' . h(lang('Close')) . '</a>';
    $html = '<div id="' . $box . '" class="pg-sw-subscription-change w-100 border-top pt-3 mt-2">'
        . '<h3 class="fs-6 fw-semibold mb-2">' . h(lang(array('string' => 'Change your subscription: {var:1}', 'vars' => array($product)))) . '</h3>';

    if (!$form['products']) {
        return $html . '<p class="small mb-2">' . h(pg_subscription_change_refusal_text('gone')) . '</p>' . $cancel . '</div>';
    }

    $hidden = function ($name, $value) {
        return '<input type="hidden" name="' . h($name) . '" value="' . h($value) . '">';
    };
    $options = '';

    foreach ($form['products'] as $product_id => $name) {
        $options .= '<option value="' . (int) $product_id . '"' . (((int) $product_id === $form['product']) ? ' selected' : '') . '>' . h($name) . '</option>';
    }

    // The first form asks the amount only; its choice is saved by the second.
    $html .= '<form method="get" action="' . h(strtok($send_to, '?#') . '#' . $box) . '" class="row g-2 align-items-end mb-3">'
        . $hidden('change_subscription', (int) $id)
        . ((count($form['products']) > 1)
            ? '<div class="col-12 col-sm"><label class="form-label small mb-1" for="' . $box . '-product">' . h(lang('Product')) . '</label>'
                . '<select class="form-select form-select-sm" id="' . $box . '-product" name="product">' . $options . '</select></div>'
            : $hidden('product', (int) key($form['products'])))
        . '<div class="col-5 col-sm-2"><label class="form-label small mb-1" for="' . $box . '-quantity">' . h(lang('Quantity')) . '</label>'
        . '<input type="number" class="form-control form-control-sm" id="' . $box . '-quantity" name="quantity" value="' . (int) $form['quantity'] . '" min="1" max="' . pg_subscription_change_most() . '" inputmode="numeric" required></div>'
        . '<div class="col-auto"><button type="submit" class="btn btn-sm btn-outline-secondary">' . h(lang('Show the amount')) . '</button></div>'
        . '</form>';

    if ($form['refusal'] !== '') {
        return $html . '<p class="small fw-semibold mb-2" role="alert">' . h($form['refusal']) . '</p>' . $cancel . '</div>';
    }

    $html .= '<form method="post" action="' . h($action_url) . '">'
        . $hidden('token', $token) . $hidden('id', (int) $id) . $hidden('action', 'change') . $hidden('send_to', $send_to)
        . $hidden('product', $form['product']) . $hidden('quantity', $form['quantity']) . $hidden('amount', $form['amount']) . $hidden('day', $form['day']) . $hidden('state', $form['state'])
        . '<p class="fw-semibold text-break mb-1">' . h($form['summary']) . '</p>';

    foreach ($form['lines'] as $line) {
        $html .= '<p class="small text-body-secondary mb-1">' . h($line) . '</p>';
    }

    if ($form['blocks']) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_catalog.php');
        $html .= _pg_render_cart_item_form_html($id, $form['blocks']);
    }

    if (!$form['saves']) {
        $html .= '<p class="small mb-2">' . h((count($form['products']) > 1)
            ? lang('Choose another product or quantity to see what it costs.')
            : lang('Choose another quantity to see what it costs.')) . '</p>';
    }

    return $html . '<div class="d-flex flex-wrap gap-2 mt-3">'
        . ($form['saves'] ? '<button type="submit" class="btn btn-sm btn-primary">' . h(lang('Save the change')) . '</button>' : '')
        . $cancel . '</div></form></div>';
}

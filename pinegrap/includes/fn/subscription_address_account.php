<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The delivery address of a subscription as its customer sees and changes it
 * in My Account: the address each row of the subscriptions section names, the
 * form that offers the entries of the customer's own address book with what
 * each does to the amount, and what the Address Book says before an entry a
 * subscription goes to is removed. Where a renewal goes and who may choose
 * what is decided in includes/fn/subscription_address.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/* ---------------------------------------------------------------------------
   Pure parts
   --------------------------------------------------------------------------- */

/**
 * An address on one line, as the order screens write it. Plain text. Pure but
 * for the country's name.
 *
 * @param array|null $address pg_subscription_address()'s address
 * @return string '' for none
 */
function pg_subscription_address_line($address)
{
    return is_array($address) ? implode(', ', pg_order_view_address_lines($address)) : '';
}

/**
 * The page that shows a subscription's address form, at the form.
 *
 * @param string $page_url the My Account page (a path)
 * @param int    $id       the subscription
 * @return string
 */
function pg_subscription_address_form_url($page_url, $id)
{
    return $page_url . ((strpos($page_url, '?') === false) ? '?' : '&') . 'change_address=' . (int) $id . '#pg-subscription-address-' . (int) $id;
}

/**
 * What a row says of its address. Pure but for the country's name.
 *
 * @param array $to pg_subscription_address()
 * @return array address, address_note: plain text, '' for none
 */
function pg_subscription_address_words($to)
{
    $line = pg_subscription_address_line($to['address'] ?? null);
    $note = '';

    if ($line === '') {
        $note = lang('No delivery address is known for this subscription. Please choose one.');
    } elseif (!empty($to['fell_back'])) {
        $note = lang('The address you had chosen is no longer in your address book, so this subscription goes to the address of its first order again.');
    }

    return array('address' => ($line !== '') ? lang('Delivery address:') . ' ' . $line : '', 'address_note' => $note);
}

/**
 * What choosing an address does to the amount, in words. Pure but for the
 * site's number and date form.
 *
 * @param array|null $change   pg_subscription_address_preview()
 * @param int        $charged  the amount charged now, minor units
 * @param string     $currency
 * @return string '' when nothing changes
 */
function pg_subscription_address_amount_text($change, $charged, $currency)
{
    if (!is_array($change)) {
        return '';
    }

    $money = function ($amount) use ($currency) {
        return trim(pg_money_figure((int) $amount / 100, (string) $currency) . ' ' . (string) $currency);
    };

    if (!empty($change['stays'])) {
        return lang(array('string' => 'The amount stays {var:1}.', 'vars' => array($money($charged))));
    }

    if ((string) $change['date'] === '') {
        return lang(array(
            'string' => 'New amount: {var:1}. You are told its date here at least {var:2} days before it is charged.',
            'vars'   => array($money($change['amount']), pg_subscription_price_notice_days()),
        ));
    }

    return lang(array(
        'string' => 'New amount from {var:1}: {var:2}',
        'vars'   => array(_pg_sw_short_date((int) strtotime($change['date']), pg_sw_default_date_format('date')), $money($change['amount'])),
    ));
}

/**
 * The words the customer reads when an address was not taken.
 *
 * @param string $code pg_subscription_address_refusal(), busy, or '' for a
 *                     form sent without a choice
 * @return string plain text
 */
function pg_subscription_address_customer_refusal_text($code)
{
    if ((string) $code === '') {
        return lang('Please choose a delivery address.');
    }

    return ((string) $code === 'entry') ? lang('That address is not in your address book.') : pg_subscription_address_refusal_text($code);
}

/**
 * The link that opens a row's address form, or the open form
 * (subscription_action.php, the form token): the customer's addresses as one
 * labelled group, each with what it changes; an address that cannot be
 * chosen says why. Works without a script. Site output, Bootstrap 5.3.8.
 *
 * @param array  $delivery   pg_subscription_address_account_rows()
 * @param int    $id         the subscription
 * @param string $product    its product's name
 * @param string $action_url subscription_action.php
 * @param string $send_to    the page to come back to (a path)
 * @param string $token      the session's form token
 * @return string '' when the row's address cannot be changed
 */
function pg_subscription_address_account_html($delivery, $id, $product, $action_url, $send_to, $token)
{
    if (empty($delivery['changeable'])) {
        return '';
    }

    if (!isset($delivery['choices'])) {
        return '<a href="' . h(pg_subscription_address_form_url($send_to, $id)) . '" class="btn btn-sm btn-outline-secondary">' . h(lang('Change address'))
            . '<span class="visually-hidden">: ' . h($product) . '</span></a>';
    }

    $group = '';
    $entries = 0;
    $offered = false;

    foreach ($delivery['choices'] as $choice) {
        $refused = ((string) $choice['refusal'] !== '');
        $entries += ((int) $choice['entry_id'] > 0) ? 1 : 0;
        $offered = $offered || (!$refused && !$choice['current']);
        $group .= '<div class="form-check mb-2"><label class="form-check-label d-block">'
            . '<input type="radio" class="form-check-input" name="entry_id" value="' . (int) $choice['entry_id'] . '" required'
            . ($refused ? ' disabled' : ($choice['current'] ? ' checked' : '')) . '>'
            . '<span class="fw-semibold text-break">' . h($choice['title']) . '</span>'
            . ($choice['current'] ? ' <span class="badge text-bg-secondary">' . h(lang('Current address')) . '</span>' : '')
            . '<span class="d-block small text-break">' . h($choice['line']) . '</span>'
            . ($refused ? '<span class="d-block small text-body-secondary">' . h($choice['refusal']) . '</span>' : '')
            . (((string) $choice['amount'] !== '') ? '<span class="d-block small fw-semibold">' . h($choice['amount']) . '</span>' : '')
            . '</label>'
            . (((string) $choice['edit_url'] !== '') ? '<a href="' . h($choice['edit_url']) . '" class="small">' . h(lang('Complete the address'))
                . '<span class="visually-hidden">: ' . h($choice['title']) . '</span></a>' : '')
            . '</div>';
    }

    return '<form method="post" action="' . h($action_url) . '" id="pg-subscription-address-' . (int) $id . '" class="pg-sw-subscription-address w-100 border-top pt-3 mt-2">'
        . '<input type="hidden" name="token" value="' . h($token) . '">'
        . '<input type="hidden" name="id" value="' . (int) $id . '">'
        . '<input type="hidden" name="action" value="address">'
        . '<input type="hidden" name="send_to" value="' . h($send_to) . '">'
        . '<fieldset><legend class="fs-6 fw-semibold mb-2">' . h(lang(array('string' => 'Delivery address of {var:1}', 'vars' => array($product)))) . '</legend>'
        . $group . '</fieldset>'
        . '<p class="small text-body-secondary mb-2">' . h(($entries > 0)
            ? lang('Each delivery goes to the address as it stands in your address book on that day.')
            : lang('Your address book is empty. Add an address to it, then choose it here.')) . '</p>'
        . '<div class="d-flex flex-wrap gap-2">'
        . ($offered ? '<button type="submit" class="btn btn-sm btn-primary">' . h(lang('Save address')) . '</button>' : '')
        . '<a href="' . h($delivery['add_url']) . '" class="btn btn-sm btn-outline-secondary">' . h(lang('Add an address')) . '</a>'
        . '<a href="' . h($send_to) . '" class="btn btn-sm btn-outline-secondary">' . h(lang('Cancel')) . '</a>'
        . '</div></form>';
}

/* ---------------------------------------------------------------------------
   The rows
   --------------------------------------------------------------------------- */

/**
 * The customer's subscription rows with where each goes, as delivery: the
 * words of pg_subscription_address_words(), changeable, and for the row whose
 * form is asked for choices (pg_subscription_address_choices()) and add_url.
 * A row that delivers nothing more has none: a product that is not sent, one
 * collected at a pickup location, a cancelled or ended subscription, which is
 * not renewed again.
 *
 * @param array  $rows     pg_subscription_customer_rows()
 * @param string $send_to  the page the form comes back to (a path)
 * @param string $book_url the Address Book page (a path)
 * @param int    $asked    the subscription whose form is open, 0 for none
 * @return array the rows, keys kept
 */
function pg_subscription_address_account_rows(array $rows, $send_to, $book_url, $asked)
{
    if (!pg_subscriptions_ready() || !pg_schema_has('subscriptions', 'address_book_id')) {
        return $rows;
    }

    foreach ($rows as $key => $row) {
        $id = (int) $row['id'];
        $stored = in_array((string) $row['status'], array('active', 'past_due', 'paused'), true) ? pg_subscription_address_row($id) : null;

        if (($stored === null) || ((int) $stored['ship_to_id'] <= 0)) {
            continue;
        }

        $first = pg_subscription_address_first_recipient($id);

        if (pg_stock_pickup_method_locations(array((int) ($first['shipping_method_id'] ?? 0)))) {
            continue;
        }

        $to = pg_subscription_address_of($stored, pg_subscription_address_entry($id), $first, true);

        // An address book entry has no district; an order's recipient may.
        if ($to['source'] === 'first_order') {
            $to['address']['district'] = (string) ($first['district'] ?? '');
        }

        $rows[$key]['delivery'] = pg_subscription_address_words($to) + array('changeable' => true);

        if ($id === (int) $asked) {
            $back = 'send_to=' . urlencode(pg_subscription_address_form_url($send_to, $id));
            $book = $book_url . ((strpos($book_url, '?') === false) ? '?' : '&');
            $rows[$key]['delivery'] += array(
                'choices' => pg_subscription_address_choices($row, $to, $first, $book, $back),
                'add_url' => $book . $back,
            );
        }
    }

    return $rows;
}

/**
 * The addresses that can stand for a subscription: the first order's, then
 * every entry of the customer's address book, also one that cannot be chosen,
 * with why. My Account, the panel and the API all offer these.
 *
 * @param array      $row     the subscription: id, user_id
 * @param array      $to      pg_subscription_address_of()
 * @param array|null $first   the first order's recipient
 * @param int|null   $user_id pg_subscription_address_check()
 * @return array list of entry_id (0 for the first order's), current, title,
 *               line, code (pg_subscription_address_refusal()), change
 *               (pg_subscription_address_preview(), null for the current one
 *               and for one that cannot be chosen), address (its row)
 */
function pg_subscription_address_options($row, $to, $first, $user_id)
{
    $id = (int) $row['id'];
    $changes = array();
    // The amount follows the tax of the place: read once for each.
    $change = function ($entry, $address) use ($id, &$changes) {
        $place = pg_subscription_address_tax_place($address);

        if (!array_key_exists($place, $changes)) {
            $changes[$place] = pg_subscription_address_preview($id, $entry);
        }

        return $changes[$place];
    };
    $options = array();

    if (is_array($first) && (pg_subscription_address_line($first) !== '')) {
        $current = ($to['source'] === 'first_order');
        $options[] = array('entry_id' => 0, 'current' => $current, 'title' => lang('Address of the first order'),
            'line' => pg_subscription_address_line($first), 'code' => '', 'change' => $current ? null : $change(null, $first), 'address' => $first);
    }

    foreach ((array) db_items("SELECT * FROM address_book WHERE (user = '" . (int) $row['user_id'] . "') AND (user > 0) ORDER BY ship_to_name, id") as $entry) {
        $entry_id = (int) $entry['id'];
        $code = pg_subscription_address_check($id, $entry_id, $user_id);
        $current = ($to['entry_id'] === $entry_id);
        $options[] = array(
            'entry_id' => $entry_id,
            'current'  => $current,
            'title'    => pg_address_book_label($entry),
            'line'     => pg_subscription_address_line($entry),
            'code'     => $code,
            'change'   => (($code === '') && !$current) ? $change($entry, $entry) : null,
            'address'  => $entry,
        );
    }

    return $options;
}

/**
 * pg_subscription_address_options() in the words of the customer's form.
 *
 * @param array      $row   a pg_subscription_customer_rows() row
 * @param array      $to    pg_subscription_address_of()
 * @param array|null $first the first order's recipient
 * @param string     $book  the Address Book page, ready for a parameter
 * @param string     $back  the parameter that brings the customer back
 * @return array list of entry_id, current, title, line, refusal, amount,
 *               edit_url
 */
function pg_subscription_address_choices($row, $to, $first, $book, $back)
{
    $choices = array();

    foreach (pg_subscription_address_options($row, $to, $first, (int) $row['user_id']) as $option) {
        $choices[] = array(
            'entry_id' => $option['entry_id'],
            'current'  => $option['current'],
            'title'    => $option['title'],
            'line'     => $option['line'],
            'refusal'  => ($option['code'] !== '') ? pg_subscription_address_customer_refusal_text($option['code']) : '',
            'amount'   => pg_subscription_address_amount_text($option['change'], (int) $row['amount'], (string) $row['currency']),
            'edit_url' => ($option['code'] === 'incomplete') ? $book . 'id=' . $option['entry_id'] . '&' . $back : '',
        );
    }

    return $choices;
}

/* ---------------------------------------------------------------------------
   Changing
   --------------------------------------------------------------------------- */

/**
 * What a choice just written does to the amount: from the notice now written,
 * else (a paused row) what will be told once charges go on.
 *
 * @param int   $id     the subscription
 * @param int   $amount the amount charged now, minor units
 * @param array $answer pg_subscription_address_set()
 * @return array|null amount, date, stays (pg_subscription_address_preview())
 */
function pg_subscription_address_set_change($id, $amount, $answer)
{
    $notices = !empty($answer['noticed']) ? pg_subscription_price_notices($id) : array();

    return $notices ? pg_subscription_address_change_told((int) $amount, $notices, date('Y-m-d'))
        : pg_subscription_address_preview($id, pg_subscription_address_entry($id));
}

/**
 * Takes the address form of a signed-in customer.
 *
 * @param int   $user_id  the signed-in customer
 * @param int   $id       the subscription
 * @param mixed $entry_id the posted choice; null or '' for none
 * @return array done; text: plain text for the notice; again: whether the
 *               form is shown again for another choice
 */
function pg_subscription_address_customer_change($user_id, $id, $entry_id)
{
    // Checked before the choice is asked for, so a form without one says the
    // same of another customer's subscription and of one that is not there.
    $code = pg_subscription_address_check($id, 0, (int) $user_id);

    if ($code !== '') {
        return array('done' => false, 'text' => pg_subscription_address_customer_refusal_text($code), 'again' => false);
    }

    if (!is_scalar($entry_id) || (preg_match('/^[0-9]{1,10}$/', (string) $entry_id) !== 1)) {
        return array('done' => false, 'text' => pg_subscription_address_customer_refusal_text(''), 'again' => true);
    }

    $answer = pg_subscription_address_set($id, (int) $entry_id, (int) $user_id, 'customer');

    if ($answer['result'] === 'unchanged') {
        return array('done' => true, 'text' => lang('The subscription already goes to this address.'), 'again' => false);
    }

    if ($answer['result'] !== 'done') {
        return array('done' => false, 'text' => pg_subscription_address_customer_refusal_text($answer['result']),
            'again' => in_array($answer['result'], array('entry', 'incomplete', 'not_delivered', 'busy'), true));
    }

    $text = lang('The delivery address of your subscription has been changed.');

    $row = db_item("SELECT amount, currency FROM subscriptions WHERE id = '" . (int) $id . "'");

    // The words the form had beside the choice.
    if ($row) {
        $text .= ' ' . pg_subscription_address_amount_text(pg_subscription_address_set_change($id, $row['amount'], $answer), (int) $row['amount'], (string) $row['currency']);
    }

    return array('done' => true, 'text' => trim($text), 'again' => false);
}

/* ---------------------------------------------------------------------------
   The Address Book
   --------------------------------------------------------------------------- */

/**
 * Address book rows with the running subscriptions that go to each, by their
 * product's name, as subscriptions.
 *
 * @param array $recipients address_book rows of one account
 * @param int   $user_id    the account
 * @return array the rows, keys kept
 */
function pg_subscription_address_book_uses($recipients, $user_id)
{
    if (!is_array($recipients) || !$recipients || ((int) $user_id <= 0) || !pg_subscriptions_ready()
        || !pg_schema_has('subscriptions', 'address_book_id')) {
        return $recipients;
    }

    $names = array();

    foreach ((array) db_items("SELECT s.address_book_id, " . pg_subscription_product_name_sql() . " AS product_name
        FROM subscriptions AS s
        LEFT JOIN order_items AS oi ON oi.id = s.order_item_id
        LEFT JOIN products AS p ON p.id = s.product_id
        WHERE (s.user_id = '" . (int) $user_id . "') AND (s.address_book_id > 0) AND (s.status IN ('active', 'past_due', 'paused'))
        ORDER BY s.id") as $row) {
        $names[(int) $row['address_book_id']][] = (string) $row['product_name'];
    }

    foreach ($recipients as $key => $recipient) {
        $recipients[$key]['subscriptions'] = array_values(array_unique($names[(int) ($recipient['id'] ?? 0)] ?? array()));
    }

    return $recipients;
}

/**
 * Where the subscriptions of an entry go once it is removed, for the question
 * before and the notice after. Pure.
 *
 * @param array $recipient a pg_subscription_address_book_uses() row
 * @return string plain text with a space before it, '' when none goes there
 */
function pg_subscription_address_book_left_text($recipient)
{
    if (empty($recipient['subscriptions'])) {
        return '';
    }

    return ' ' . lang(array(
        'string' => 'Your subscription is delivered there: {var:1}. Its next deliveries go to the address of its first order again.',
        'vars'   => array(implode(', ', $recipient['subscriptions'])),
    ));
}

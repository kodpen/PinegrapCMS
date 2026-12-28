<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What withdraw.php answers and draws: the door that asks for an order's
 * number and address, the statement (step one), the same read-only with
 * "Confirm withdrawal" (step two) and the receipt. The model is
 * includes/fn/withdrawals.php; a link to the page, the switch and its
 * settings are includes/fn/withdrawal_online.php.
 *
 * Loaded by withdraw.php alone.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/withdrawal_receipt.php');

// How long a session keeps an order it proved by its number and address, and
// how many orders, forms and statements it keeps.
define('PG_WITHDRAWAL_SESSION_SECONDS', 3600);
define('PG_WITHDRAWAL_SESSION_KEPT', 20);

/* ---------------------------------------------------------------------------
   The session
   --------------------------------------------------------------------------- */

/**
 * What the visitor's session keeps of the page: orders (order id => when it
 * was proved by its number and address) and made (a form's mark => the
 * statement it made). Anything else that is held there is dropped. Pure.
 *
 * @param mixed $held $_SESSION['software']['withdrawals']
 * @param int   $now
 * @return array orders, made
 */
function pg_withdrawal_session($held, $now)
{
    $of = function ($name) use ($held) {
        return (is_array($held) && isset($held[$name]) && is_array($held[$name])) ? array_filter($held[$name], 'is_int') : array();
    };

    return array(
        'orders' => array_filter($of('orders'), function ($at) use ($now) { return ($at <= $now) && ($at > $now - PG_WITHDRAWAL_SESSION_SECONDS); }),
        'made'   => $of('made'),
    );
}

/**
 * The session's part with one more entry, the oldest dropped. Pure.
 *
 * @param array      $held pg_withdrawal_session()
 * @param string     $name orders or made
 * @param int|string $key
 * @param int        $value
 * @return array
 */
function pg_withdrawal_session_with(array $held, $name, $key, $value)
{
    unset($held[$name][$key]);
    $held[$name][$key] = (int) $value;
    $held[$name] = array_slice($held[$name], -PG_WITHDRAWAL_SESSION_KEPT, null, true);

    return $held;
}

/* ---------------------------------------------------------------------------
   What a post does
   --------------------------------------------------------------------------- */

/**
 * The statement a form sent, as pg_withdrawal_check() takes it, with the
 * form's own mark. Pure.
 *
 * @param array $post
 * @return array name, email, whole, lines, note, once
 */
function pg_withdrawal_posted(array $post)
{
    $once = (isset($post['once']) && is_string($post['once'])) ? $post['once'] : '';

    return array(
        'name'  => $post['name'] ?? '',
        'email' => is_string($post['email'] ?? null) ? pg_email_address_pasted(trim($post['email'])) : '',
        'whole' => ($post['what'] ?? '') === 'whole',
        'lines' => (isset($post['pieces']) && is_array($post['pieces'])) ? $post['pieces'] : array(),
        'note'  => $post['note'] ?? '',
        'once'  => (preg_match('/^[0-9a-f]{32}\z/', $once) === 1) ? $once : '',
    );
}

/**
 * The statement the form is first drawn with: the whole order, and for a
 * visitor who holds the link or is its owner the name and the address of the
 * order. Who typed the number and the address is told no name.
 *
 * @param array  $order pg_withdrawal_order()
 * @param string $by    pg_withdrawal_opened_by()
 * @return array as pg_withdrawal_posted() gives it
 */
function pg_withdrawal_first_words(array $order, $by)
{
    $known = !pg_privacy_order_erased($order);

    return array(
        'name'  => ($known && ($by !== 'lookup')) ? (string) pg_person_name($order['billing_first_name'], $order['billing_last_name'], $order['billing_country']) : '',
        'email' => !$known ? '' : (($by === 'lookup') ? (string) $order['billing_email_address'] : pg_order_mail_address((int) $order['id'])),
        'whole' => true,
        'lines' => array(),
        'note'  => '',
        'once'  => '',
    );
}

/**
 * What the form sent does: step one reads and checks it, step two writes it.
 * One form makes one statement, however often it is sent and whenever.
 *
 * @param array  $order  pg_withdrawal_order()
 * @param array  $typed  pg_withdrawal_posted()
 * @param string $step   confirm, edit, or anything else for step one
 * @param array  $made   pg_withdrawal_session()'s
 * @param array  $maker  source, user_id, language
 * @param int    $now
 * @return array view ('form', 'confirm' or 'receipt'), id (the statement of a
 *               receipt), new (bool: it was written now), checked
 *               (pg_withdrawal_check()'s, null when nothing was asked)
 */
function pg_withdrawal_page_step(array $order, array $typed, $step, array $made, array $maker, $now)
{
    $answer = function ($view, $checked = null, $id = 0, $new = false) {
        return array('view' => $view, 'id' => (int) $id, 'new' => $new, 'checked' => $checked);
    };

    if ($step === 'edit') {
        return $answer('form');
    }

    $before = ($typed['once'] !== '') ? (int) ($made[$typed['once']] ?? 0) : 0;

    if ($before > 0) {
        return $answer('receipt', null, $before);
    }

    $checked = ($step === 'confirm')
        ? pg_withdrawal_create($order['id'], $typed, $maker + array('time' => $now))
        : pg_withdrawal_check($order['id'], $typed, $now);

    if (!$checked['ok']) {
        return $answer('form', $checked);
    }

    if ($checked['repeat'] > 0) {
        return $answer('receipt', $checked, $checked['repeat']);
    }

    return ($step === 'confirm') ? $answer('receipt', $checked, $checked['id'], true) : $answer('confirm', $checked);
}

/**
 * The HTTP status of a statement that was refused. Pure.
 *
 * @param string $code a code of pg_withdrawal_refusal()
 * @return int
 */
function pg_withdrawal_page_status($code)
{
    $statuses = array('often' => 429, 'busy' => 503, 'not_ready' => 503, 'failed' => 500);

    return $statuses[$code] ?? 422;
}

/**
 * Whether a visitor reads a statement's receipt: it is of the order they
 * proved, and whoever proved it by its number and address alone reads only
 * what they stated themselves. Pure.
 *
 * @param array  $statement pg_withdrawal_load()
 * @param array  $order     pg_withdrawal_order()
 * @param string $by        pg_withdrawal_opened_by()
 * @param array  $made      pg_withdrawal_session()'s
 * @return bool
 */
function pg_withdrawal_receipt_shown(array $statement, array $order, $by, array $made)
{
    if (((int) $statement['order_id'] !== (int) $order['id']) || ($by === '')) {
        return false;
    }

    return ($by !== 'lookup') || in_array((int) $statement['id'], $made, true);
}

/* ---------------------------------------------------------------------------
   The page
   --------------------------------------------------------------------------- */

/**
 * A sentence in a box. Pure.
 *
 * @param string $text  plain text
 * @param string $class pg-withdraw-error for a refusal, '' else
 * @return string HTML
 */
function pg_withdrawal_note_html($text, $class = '')
{
    return ((string) $text === '') ? '' : '<p class="pg-withdraw-note' . (($class !== '') ? ' ' . h($class) . '" role="alert"' : '"') . '>' . h($text) . '</p>';
}

/**
 * The door: an order's number and its billing address. Pure but for lang()
 * and the token.
 *
 * @param string $number as typed
 * @param string $email  as typed
 * @param string $error  plain text
 * @return string HTML
 */
function pg_withdrawal_door_html($number, $email, $error)
{
    return pg_withdrawal_note_html($error, 'pg-withdraw-error') . '
<p>' . h(lang('Enter your order number and the billing e-mail address of the order. You find both in your order confirmation. You need no account.')) . '</p>
<form method="post" action="' . h(pg_withdrawal_page_url()) . '" class="pg-withdraw-card">
' . get_token_field() . '
<label for="order_number">' . h(lang('Order Number')) . '</label>
<input type="text" id="order_number" name="order_number" value="' . h($number) . '" inputmode="numeric" autocomplete="off" required maxlength="40">
<label for="email_address">' . h(lang('Billing E-mail Address')) . '</label>
<input type="email" id="email_address" name="email_address" value="' . h($email) . '" autocomplete="email" required maxlength="100">
<div class="pg-withdraw-buttons"><button type="submit">' . h(lang('Continue')) . '</button></div>
</form>';
}

/**
 * What the first step says after too many failed lookups with an address: the
 * ways to this page that need no lookup.
 *
 * @return string plain text
 */
function pg_withdrawal_lookup_many_text()
{
    return lang('Too many unsuccessful lookups with this e-mail address. Please use the withdrawal link in an e-mail about your order, sign in and open your order page, or try again later.');
}

/**
 * One line of the order in step one: its pieces, then the box, or why there
 * is none. Pure but for lang().
 *
 * @param array  $line  a line of pg_withdrawal_order_state()
 * @param string $name  as the buyer knows it
 * @param mixed  $typed the box as it was sent
 * @param string $until the last day shown over the list, YYYY-MM-DD: a line
 *                      that ends on another day says its own
 * @return string HTML
 */
function pg_withdrawal_line_html(array $line, $name, $typed, $until)
{
    $id = 'pieces_' . (int) $line['id'];
    $facts = array(lang('Quantity') . ': ' . (int) $line['quantity']);

    if ($line['taken'] > 0) {
        $facts[] = lang(array('string' => '{var:1} already withdrawn from, returned or refunded', 'vars' => array(min((int) $line['taken'], (int) $line['quantity']))));
    }

    if ($line['exempt'] !== '') {
        $facts[] = lang(array('string' => 'No right of withdrawal: {var:1}', 'vars' => array(pg_withdrawal_exempt_reasons()[$line['exempt']] ?? $line['exempt'])));
    } elseif (!$line['open']) {
        $facts[] = lang(array('string' => 'The right of withdrawal ended on {var:1}.', 'vars' => array(pg_withdrawal_day_text($line['until']))));
    } elseif (($line['can'] > 0) && ($line['until'] !== $until)) {
        $facts[] = pg_legal_withdrawal_text($line, pg_withdrawal_day_text($line['until']));
    }

    return '<li><div><strong>' . h($name) . '</strong><br><small id="' . $id . '_help">' . implode('<br>', array_map('h', array_filter($facts))) . '</small></div>'
        . (($line['can'] > 0) ? '<div class="pg-withdraw-pieces"><label for="' . $id . '">' . h(lang('How many pieces?')) . '<span class="pg-withdraw-hidden">: ' . h($name) . '</span></label>'
            . '<input type="number" id="' . $id . '" name="pieces[' . (int) $line['id'] . ']" value="' . h(is_string($typed) ? $typed : '') . '" min="0" max="' . (int) $line['can'] . '" step="1" inputmode="numeric" placeholder="0" aria-describedby="' . $id . '_help"></div>' : '')
        . '</li>';
}

/**
 * A day of a line or an order.
 *
 * @param string $day Y-m-d
 * @return string plain text, '' for none
 */
function pg_withdrawal_day_text($day)
{
    $time = ((string) $day !== '') ? strtotime($day . ' 12:00:00') : false;

    return $time ? (string) get_absolute_time(array('timestamp' => $time, 'type' => 'date', 'size' => 'long', 'format' => 'plain_text')) : '';
}

/**
 * Step one: the statement to fill in. Which boxes show is the choice above
 * them, without a script.
 *
 * @param array  $order  pg_withdrawal_order()
 * @param array  $state  pg_withdrawal_order_state(), open
 * @param array  $names  pg_withdrawal_line_names()
 * @param array  $typed  pg_withdrawal_posted()
 * @param string $error  plain text
 * @param string $action
 * @return string HTML
 */
function pg_withdrawal_form_html(array $order, array $state, array $names, array $typed, $error, $action)
{
    $text = function ($name) use ($typed) { return h(is_string($typed[$name]) ? $typed[$name] : ''); };
    $choice = function ($value, $label, $on) {
        return '<input type="radio" id="what_' . $value . '" name="what" value="' . $value . '"' . ($on ? ' checked' : '') . '><label for="what_' . $value . '">' . h($label) . '</label>';
    };
    $lines = '';

    foreach ($state['lines'] as $id => $line) {
        $lines .= pg_withdrawal_line_html($line, $names[$id] ?? $line['name'], $typed['lines'][$id] ?? '', $state['until']);
    }

    $until = pg_legal_withdrawal_text(array('open' => true, 'estimated' => $state['estimated']), pg_withdrawal_day_text($state['until']));

    return pg_withdrawal_note_html($error, 'pg-withdraw-error') . '
<p>' . h(lang('Say what you withdraw from. You need to give no reason. You see everything once more before it is sent.')) . '</p>
<form method="post" action="' . h($action) . '" class="pg-withdraw-card">
' . get_token_field() . '
<p>' . h(lang('Order Number')) . ': <strong>' . h($order['order_number']) . '</strong>' . (($until !== '') ? '<br><small>' . h($until) . '</small>' : '') . '</p>
<label for="name">' . h(lang('Your name')) . '</label>
<input type="text" id="name" name="name" value="' . $text('name') . '" autocomplete="name" required maxlength="' . PG_WITHDRAWAL_NAME_MAX . '">
<label for="email">' . h(lang('E-mail address for the confirmation')) . '</label>
<input type="email" id="email" name="email" value="' . $text('email') . '" autocomplete="email" required maxlength="' . PG_WITHDRAWAL_EMAIL_MAX . '">
<fieldset>
<legend>' . h(lang('What do you withdraw from?')) . '</legend>
' . $choice('whole', lang('The whole order'), $typed['whole']) . '<br>
' . $choice('some', lang('Only some items'), !$typed['whole']) . '
<ul>' . $lines . '</ul>
</fieldset>
<label for="note">' . h(lang('Note to the shop (optional)')) . '</label>
<textarea id="note" name="note" rows="3" maxlength="' . PG_WITHDRAWAL_NOTE_MAX . '">' . $text('note') . '</textarea>
<div class="pg-withdraw-buttons"><button type="submit" name="step" value="check">' . h(lang('Continue')) . '</button></div>
</form>';
}

/**
 * A statement read-only: its rows as a list of terms. Pure.
 *
 * @param array $rows pg_withdrawal_receipt_rows()
 * @return string HTML
 */
function pg_withdrawal_rows_html(array $rows)
{
    $html = '';

    foreach ($rows as $label => $lines) {
        $html .= '<dt>' . h($label) . '</dt><dd>' . implode('<br>', array_map('h', $lines)) . '</dd>';
    }

    return '<dl>' . $html . '</dl>';
}

/**
 * Step two: the statement read-only above the one button that sends it, and
 * the way back to step one. Pure but for lang() and the token.
 *
 * @param array  $rows      pg_withdrawal_receipt_rows()
 * @param array  $statement pg_withdrawal_check()'s
 * @param string $once      the form's mark
 * @param string $action
 * @return string HTML
 */
function pg_withdrawal_confirm_html(array $rows, array $statement, $once, $action)
{
    $fields = array('name' => $statement['name'], 'email' => $statement['email'], 'what' => $statement['whole'] ? 'whole' : 'some', 'note' => $statement['note'], 'once' => $once);

    foreach ($statement['lines'] as $id => $pieces) {
        $fields['pieces[' . (int) $id . ']'] = is_scalar($pieces) ? (string) $pieces : '';
    }

    $hidden = '';

    foreach ($fields as $name => $value) {
        $hidden .= '<input type="hidden" name="' . h($name) . '" value="' . h($value) . '">' . "\n";
    }

    return '<p>' . h(lang('This is what you state to the shop. It is sent when you press the button below.')) . '</p>
<form method="post" action="' . h($action) . '" class="pg-withdraw-card">
' . get_token_field() . '
' . $hidden . pg_withdrawal_rows_html($rows) . '
<div class="pg-withdraw-buttons"><button type="submit" name="step" value="confirm">' . h(lang('Confirm withdrawal')) . '</button>
<button type="submit" name="step" value="edit" class="pg-withdraw-back">' . h(lang('Go back and change it')) . '</button></div>
</form>';
}

/**
 * The receipt on the page. Pure but for lang().
 *
 * @param array  $rows  pg_withdrawal_receipt_rows()
 * @param string $email the address it is mailed to
 * @param bool   $sent  the mail has left
 * @return string HTML
 */
function pg_withdrawal_receipt_html(array $rows, $email, $sent)
{
    return '<p class="pg-withdraw-note pg-withdraw-done" role="status">' . h($sent
            ? lang(array('string' => 'Your statement reached us. We sent this confirmation to {var:1}.', 'vars' => array($email)))
            : lang(array('string' => 'Your statement reached us. This confirmation is on its way to {var:1}. If it does not arrive, print this page.', 'vars' => array($email)))) . '</p>
<div class="pg-withdraw-card">' . pg_withdrawal_rows_html($rows) . '</div>
<p>' . h(lang('We will write to you about what happens next.')) . '</p>
<div class="pg-withdraw-buttons pg-withdraw-print"><button type="button" onclick="window.print()">' . h(lang('Print')) . '</button></div>';
}

/**
 * The whole page around its body: standalone as the parcel page is, light or
 * dark as the visitor's device is. Pure but for lang().
 *
 * @param string $title the heading
 * @param string $body  HTML
 * @param array  $home  pg_shipment_lookup_home()
 * @return string HTML
 */
function pg_withdrawal_page_html($title, $body, $home)
{
    return '<!DOCTYPE html>
<html' . pg_guest_page_html_attrs() . '>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="color-scheme" content="light dark">
<title>' . h($title) . ' - ' . h($home['name']) . '</title>
<style>
:root { color-scheme: light dark; --ink: #212529; --soft: #495057; --paper: #fff; --line: #868e96; --rule: #ced4da; --act: #0a58ca; --act-ink: #fff; --bad: #842029; --bad-bg: #f8d7da; --good: #0a3622; --good-bg: #d1e7dd; }
@media (prefers-color-scheme: dark) { :root { --ink: #dee2e6; --soft: #adb5bd; --paper: #1a1d20; --line: #868e96; --rule: #495057; --act: #6ea8fe; --act-ink: #052c65; --bad: #ea868f; --bad-bg: #2c0b0e; --good: #a3cfbb; --good-bg: #051b11; } }
body { margin: 0; padding: 1.5rem 1rem 3rem; background: var(--paper); color: var(--ink); font: 16px/1.6 system-ui, -apple-system, "Segoe UI", Roboto, Arial, sans-serif; overflow-wrap: anywhere; }
main { max-width: 40rem; margin: 0 auto; }
h1 { font-size: 1.5rem; margin: 0 0 .75rem; }
p { margin: 0 0 1rem; }
small { color: var(--soft); font-size: .875rem; }
a { color: var(--act); }
.pg-withdraw-home { display: inline-block; margin: 0 0 1rem; color: inherit; font-weight: 600; }
.pg-withdraw-note, .pg-withdraw-card { padding: 1rem; border: 1px solid var(--rule); border-radius: .375rem; margin: 0 0 1rem; }
.pg-withdraw-error { color: var(--bad); background: var(--bad-bg); }
.pg-withdraw-done { color: var(--good); background: var(--good-bg); }
label, legend, dt { font-weight: 600; }
.pg-withdraw-card > label { display: block; margin: 1rem 0 .25rem; }
fieldset { border: 0; margin: 1.25rem 0 0; padding: 0; min-width: 0; }
legend { padding: 0; margin: 0 0 .5rem; }
fieldset > label { display: inline-block; font-weight: 400; margin: .25rem .5rem; }
input[type=text], input[type=email], input[type=number], textarea { box-sizing: border-box; width: 100%; padding: .5rem .75rem; font: inherit; color: inherit; background: transparent; border: 1px solid var(--line); border-radius: .375rem; }
input[type=radio] { width: 1.1rem; height: 1.1rem; margin: 0; vertical-align: -.15rem; accent-color: var(--act); }
ul { list-style: none; margin: .75rem 0 0; padding: 0; border-top: 1px solid var(--rule); }
li { display: flex; justify-content: space-between; align-items: flex-start; gap: 1rem; padding: .75rem 0; border-bottom: 1px solid var(--rule); }
.pg-withdraw-pieces { flex: 0 0 6rem; }
.pg-withdraw-pieces label { display: block; font-size: .875rem; }
#what_whole:checked ~ ul .pg-withdraw-pieces { display: none; }
.pg-withdraw-hidden { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); white-space: nowrap; }
dl { margin: 0; }
dd { margin: 0 0 .75rem; }
.pg-withdraw-buttons { display: flex; flex-wrap: wrap; gap: .75rem; margin-top: 1.25rem; }
.pg-withdraw-buttons button { flex: 1 1 14rem; min-height: 2.75rem; padding: .5rem 1.25rem; font: inherit; font-weight: 600; color: var(--act-ink); background: var(--act); border: 1px solid var(--act); border-radius: .375rem; cursor: pointer; }
.pg-withdraw-buttons .pg-withdraw-back { color: var(--act); background: transparent; border-color: transparent; font-weight: 400; text-decoration: underline; }
@media print { :root { --ink: #000; --soft: #000; --paper: #fff; --good: #000; --good-bg: #fff; } .pg-withdraw-buttons { display: none; } }
</style>
<noscript><style>.pg-withdraw-print { display: none; }</style></noscript>
</head>
<body>
<main>
<a class="pg-withdraw-home" href="' . h($home['url']) . '">' . h($home['name']) . '</a>
<h1>' . h($title) . '</h1>
' . $body . '
</main>
</body>
</html>';
}

<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The page a sales quote's guest link leads to (includes/erp/quote_links.php):
 * the customer reads the quote and accepts it with a drawn signature, declines
 * it or asks for a change (includes/erp/quote_answers.php), without an
 * account. The token in the address opens this one quote.
 *
 *   GET  erp_quote.php?t=...   the quote, or where it stands
 *   POST erp_quote.php         t, d (the hash of the quote shown), signer_name,
 *                              signature, token (the form token); with act
 *                              decline or change: t, d, note, token
 *
 * Opening the page changes nothing, so a mail scanner or a link preview
 * accepts and declines nothing. A wrong, unknown or revoked token gets the same neutral
 * answer. There is no payment or collection here: the quote becomes an
 * invoice on the panel. Counted on the firewall's sensitive allowance
 * (waf_sensitive_scripts()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
pg_guest_page_language();
require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_link_landing.php');

// Nothing of the quote is kept by a proxy, indexed, framed by another site
// or passed on as the referrer.
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store, private');
header('X-Frame-Options: DENY');

if (defined('ERP_ENABLED') && ERP_ENABLED) {
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
}

if (!function_exists('erp_quote_links_ready') || !erp_quote_links_ready()) {
    http_response_code(404);
    output_error(lang('This link is not valid.'));
}

$self = PATH . SOFTWARE_DIRECTORY . '/erp_quote.php';
$error = '';
$signer_name = '';
$act = '';
$note = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    validate_token_field();

    // A field posted as an array counts as not given.
    pg_request_single_values(array('t', 'd', 'act', 'note', 'signer_name', 'signature'));

    $token = (isset($_POST['t']) && is_string($_POST['t'])) ? $_POST['t'] : '';
    $signer_name = (isset($_POST['signer_name']) && is_string($_POST['signer_name'])) ? mb_substr(trim($_POST['signer_name']), 0, 255) : '';
    $shown_hash = (isset($_POST['d']) && is_string($_POST['d'])) ? $_POST['d'] : '';
    $act = (isset($_POST['act']) && in_array($_POST['act'], array('decline', 'change'), true)) ? $_POST['act'] : '';
    $note = (isset($_POST['note']) && is_string($_POST['note'])) ? $_POST['note'] : '';
    $drawn = (isset($_POST['signature']) && is_string($_POST['signature'])) ? $_POST['signature'] : '';
    $png = pg_signature_png_from_data_url($drawn);

    // An empty pad posts nothing: the customer is told to draw, not that a
    // drawing could not be read.
    if ($act !== '') {
        $result = erp_quote_link_answer($token, $act, $note, $shown_hash);
    } elseif ($drawn === '') {
        $result = array('success' => false, 'error' => lang('Draw the signature in the box before signing.'));
    } elseif ($png === false) {
        $result = array('success' => false, 'error' => lang('The signature could not be read. Sign again.'));
    } else {
        $result = erp_quote_link_accept($token, $png, $signer_name, $shown_hash);
    }

    if ($result['success']) {
        header('Location: ' . pg_tr_script_url($self . '?t=' . rawurlencode($token)), true, 303);
        exit;
    }

    $error = (string) $result['error'];
} else {
    $token = (isset($_GET['t']) && is_string($_GET['t'])) ? $_GET['t'] : '';
}

$link = erp_quote_link_for_token($token);
$quote = is_array($link) ? erp_quote_link_quote((int) $link['quote_id']) : null;
$state = ($quote !== null) ? erp_quote_link_state($link, $quote, time()) : 'revoked';

if ($state === 'revoked') {
    http_response_code(404);
}

$software = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY;
$version = function ($path) {
    return (string) @filemtime(PG_FUNCTIONS_DIR . $path);
};
require_once(PG_FUNCTIONS_DIR . '/includes/fn/organization_address.php');
$site = defined('ORGANIZATION_NAME') ? (string) ORGANIZATION_NAME : '';
$card = '';
$scripts = '';

// Only over the form it is about: a second press of Sign and accept finds the
// link used by the first, and the refusal stood above the thanks. A link that
// takes no signature any more says so itself below.
if (($error !== '') && ($state === 'open')) {
    $card .= '<div class="alert theme-warning py-3 mb-5" role="alert">' . h($error) . '</div>';
}

if ($state === 'open') {
    $answers = erp_quote_answers(array((int) $quote['id']));
    $changes_waiting = count(erp_quote_changes_waiting($answers[(int) $quote['id']] ?? array(), (int) $link['created_at']));

    if (($changes_waiting > 0) && ($error === '')) {
        $card .= '<div class="alert theme-success py-3 mb-5" role="status">' . h(lang('Your request for a change has reached us. We will come back to you.')) . '</div>';
    }

    $money = function ($minor) use ($quote) {
        return pg_rtl_isolate(h(erp_money_out_currency((int) $minor, (string) $quote['currency'])));
    };
    $rows = '';
    $taxes = erp_quote_tax_split($quote);
    $has_tax2 = ($taxes['tax2'] !== 0);
    // The column heads, and on a phone the name before each figure of a line.
    $labels = array(
        'quantity' => lang('Quantity'),
        'price' => lang('Unit price'),
        'discount' => lang('Discount'),
        'tax' => $has_tax2 ? erp_line_tax_label('tax', true) : erp_tax_label('percent'),
        'total' => lang('Line total'),
    );

    $quote_lines = erp_quote_lines($quote);
    $codes = erp_line_product_codes($quote_lines);

    foreach ($quote_lines as $line) {
        // The same figures the panel's quote prints for the line.
        $amounts = erp_quote_line_amounts($line);
        $rows .= '<tr><td>' . pg_rtl_isolate(h((string) $line['description'])) . erp_line_code_html($codes[(int) ($line['product_id'] ?? 0)] ?? '', $line['description'], 'pg-cart-quote-code') . '</td>'
            . '<td class="text-end" data-label="' . h($labels['quantity']) . '"><span>' . erp_quantity_unit_html($line['quantity'], (string) ($line['unit_code'] ?? '')) . '</span></td>'
            . '<td class="text-end" data-label="' . h($labels['price']) . '">' . pg_rtl_isolate(h(erp_price_out(erp_price_exact($line, 'unit_price'), (string) $quote['currency']))) . '</td>'
            . '<td class="text-end" data-label="' . h($labels['discount']) . '">' . (($amounts['discount'] > 0) ? $money($amounts['discount']) : '') . '</td>'
            . '<td class="text-end" data-label="' . h($labels['tax']) . '">' . h(erp_percent_text($amounts['tax_rate']) . (($amounts['tax2_rate'] > 0) ? (' + ' . erp_percent_text($amounts['tax2_rate'])) : '')) . '</td>'
            . '<td class="text-end" data-label="' . h($labels['total']) . '">' . $money($amounts['total']) . '</td></tr>';
    }

    $total = function ($label, $value) {
        return '<div class="d-flex justify-content-between py-1"><span>' . h($label) . '</span><b>' . pg_rtl_isolate($value) . '</b></div>';
    };

    $card .= '<h1 class="pg-cart-quote-title">' . h(lang(array('string' => 'Quote {var:1}', 'vars' => (string) $quote['full_number']))) . '</h1>'
        . '<p class="pg-cart-quote-meta">' . pg_rtl_isolate(h((string) $quote['account_title'])) . ' · '
        . h(lang(array('string' => 'Valid until {var:1}', 'vars' => erp_quote_page_date((string) $quote['valid_until'])))) . '</p>'
        . '<div class="table-responsive"><table class="table pg-cart-quote-lines pg-cart-quote-stack"><thead><tr><th scope="col" style="min-width:10rem">' . h(lang('Description')) . '</th><th scope="col" class="text-end">' . h($labels['quantity'])
        . '</th><th scope="col" class="text-end">' . h($labels['price']) . '</th><th scope="col" class="text-end">' . h($labels['discount'])
        . '</th><th scope="col" class="text-end">' . h($labels['tax']) . '</th><th scope="col" class="text-end">' . h($labels['total']) . '</th></tr></thead><tbody>' . $rows . '</tbody></table></div>'
        . '<p class="pg-cart-quote-fine mt-0 mb-3">' . h($has_tax2 ? lang('Line totals are after the discount and include the taxes.') : lang('Line totals are after the discount and include VAT.')) . '</p>'
        . '<div class="mb-5">'
        . $total(lang('Subtotal'), $money($quote['subtotal']))
        . (((int) $quote['discount_total'] !== 0) ? $total(lang('Discount'), '&minus;' . $money($quote['discount_total'])) : '')
        . $total(erp_tax_label('tax'), $money($taxes['tax']))
        . ($has_tax2 ? $total((erp_tax2_name() !== '') ? erp_tax2_name() : lang('Second tax'), $money($taxes['tax2'])) : '')
        . (((int) $quote['withholding_total'] !== 0) ? $total(lang('VAT withholding'), '&minus;' . $money($quote['withholding_total'])) : '')
        . '<div class="d-flex justify-content-between py-3 border-top h5 mb-0"><span>' . h(lang('Total')) . '</span><b>' . $money($quote['grand_total']) . '</b></div>'
        . '</div>'
        . ((trim((string) $quote['notes']) !== '') ? '<p class="pg-cart-quote-meta">' . pg_rtl_isolate(nl2br(h((string) $quote['notes']))) . '</p>' : '');

    if (erp_signatures_ready()) {
        $card .= '<form method="post" action="' . h(pg_tr_script_url($self)) . '" autocomplete="off" class="mt-5">'
            . get_token_field()
            . '<input type="hidden" name="t" value="' . h($token) . '">'
            . '<input type="hidden" name="d" value="' . h(erp_quote_shown_hash($quote)) . '">'
            . '<label class="form-label" for="signer_name">' . h(lang('Name of the person signing')) . '</label>'
            . '<input type="text" class="form-control mb-3" id="signer_name" name="signer_name" value="' . h($signer_name) . '" maxlength="255" required>'
            . erp_signature_pad_markup('signature', array('id' => 'erp_quote_signature'))
            . '<button type="submit" class="btn btn-solid theme-primary mt-5"><i class="bi bi-pen me-1" aria-hidden="true"></i>' . h(lang('Sign and accept')) . '</button>'
            . '<p class="pg-cart-quote-fine">' . h(lang('By signing you accept this quote as shown. An ordinary electronic signature drawn on the screen; it is not a qualified electronic signature.')) . '</p>'
            . '</form>';
        $scripts = pg_signature_includes();
    }

    $card .= erp_quote_answer_forms_html(pg_tr_script_url($self), $token, $quote, ($error !== '') ? $act : '', $note, $changes_waiting, get_token_field());
} elseif ($state === 'declined') {
    $card .= '<h1 class="pg-cart-quote-title">' . h(lang(array('string' => 'Quote {var:1}', 'vars' => (string) $quote['full_number']))) . '</h1>'
        . '<p class="pg-cart-quote-meta">' . h(lang('You declined this quote. Thank you for letting us know.')) . '</p>' . pg_mail_link_way_on_html();
} elseif (($state === 'used') || ($state === 'accepted')) {
    $card .= '<h1 class="pg-cart-quote-title">' . h(lang(array('string' => 'Quote {var:1}', 'vars' => (string) $quote['full_number']))) . '</h1>'
        . '<p class="pg-cart-quote-meta">' . h(lang('This quote has been accepted. Thank you.')) . '</p>' . pg_mail_link_way_on_html();
} elseif (($state === 'expired') || ($state === 'closed')) {
    $card .= '<h1 class="pg-cart-quote-title">' . h(lang(array('string' => 'Quote {var:1}', 'vars' => (string) $quote['full_number']))) . '</h1>'
        . '<p class="pg-cart-quote-meta">' . h(($state === 'expired')
            ? erp_quote_link_expired_text(erp_quote_page_date((string) $quote['valid_until']))
            : lang('This quote can no longer be accepted through this link.')) . '</p>' . pg_mail_link_way_on_html();
} else {
    $card .= '<h1 class="pg-cart-quote-title">' . h(lang('This link is not valid.')) . '</h1>'
        . '<p class="pg-cart-quote-meta">' . h(lang('Check that the whole address from the message was opened, or ask for a new link.')) . '</p>' . pg_mail_link_way_on_html();
}

if ($state !== 'revoked') {
    $card .= erp_quote_contact_html(erp_reconciliation_sender(), (string) $quote['full_number'], pg_organization_phone());
}

// The browser names a saved PDF after the title: with its number, two quotes
// do not end up under one file name.
$title = h(lang('Sales quote') . ((($quote !== null) && ($state !== 'revoked')) ? ' ' . $quote['full_number'] : '') . (($site !== '') ? ' · ' . $site : ''));

echo '<!DOCTYPE html>
<html' . pg_guest_page_html_attrs() . '>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<meta name="referrer" content="no-referrer">
<title>' . $title . '</title>
<link rel="stylesheet" href="' . $software . '/assets/lib/bootstrap-6/css/bootstrap.min.css?v=' . $version('/assets/lib/bootstrap-6/css/bootstrap.min.css') . '">
<link rel="stylesheet" href="' . $software . '/assets/fonts/bootstrap-icons/bootstrap-icons.min.css?v=' . $version('/assets/fonts/bootstrap-icons/bootstrap-icons.min.css') . '">
<link rel="stylesheet" href="' . $software . '/assets/css/cart_quote.css?v=' . $version('/assets/css/cart_quote.css') . '">
</head>
<body class="pg-cart-quote">
<main class="pg-cart-quote-card pg-cart-quote-wide">
    <div class="pg-cart-quote-site"><i class="bi bi-file-earmark-text me-1" aria-hidden="true"></i>' . h(lang('Sales quote')) . (($site !== '') ? ' · ' . pg_rtl_isolate(h($site)) : '') . '</div>
    ' . $card . '
</main>' . $scripts . '
</body>
</html>';

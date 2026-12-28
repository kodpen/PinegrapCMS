<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The mails about the proofs of order lines (includes/fn/order_proofs.php),
 * each for one version (order_item_proofs.id):
 *
 *   pg_order_proof_mail_sent()      to the buyer: a version was sent
 *   pg_order_proof_mail_approved()  to the buyer: staff approved it for them
 *   pg_order_proof_mail_reminder()  to the buyer: a version waits for them
 *   pg_order_proof_mail_answer()    to the shop: the buyer answered
 *
 * Whoever writes the version or the answer calls the mail after it; a mail
 * that does not go changes nothing of what was written.
 *
 * Loaded by its callers with require_once.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_proofs_buyer.php');

/**
 * What every mail about a version needs.
 *
 * @param int $proof_id
 * @return array|null proof, line (pg_order_proof_line()), order (id, user_id,
 *                    legal_acceptance), to ('' without an address), customer,
 *                    number, from; null when the version or its line is gone,
 *                    the order is cancelled or the site has no sender
 */
function pg_order_proof_mail_context($proof_id)
{
    if (!pg_order_proofs_ready() || !defined('EMAIL_ADDRESS') || ((string) EMAIL_ADDRESS === '')) {
        return null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_mail_address.php');

    $proof = db_item("SELECT * FROM order_item_proofs WHERE id = '" . (int) $proof_id . "'");
    $line = $proof ? pg_order_proof_line($proof['order_item_id']) : null;

    if (($line === null) || !pg_order_proof_order_open($line['order_status'])) {
        return null;
    }

    $order = db_item("SELECT id, user_id, billing_first_name, billing_last_name, billing_country, legal_acceptance FROM orders WHERE id = '" . (int) $line['order_id'] . "'");

    return array(
        'proof' => $proof,
        'line' => $line,
        'order' => $order,
        'to' => pg_order_mail_address((int) $order['id']),
        'customer' => (string) pg_person_name($order['billing_first_name'], $order['billing_last_name'], $order['billing_country']),
        'number' => ((string) $line['order_number'] !== '') ? (string) $line['order_number'] : (string) (int) $order['id'],
        'from' => (defined('ORGANIZATION_NAME') && ((string) ORGANIZATION_NAME !== '')) ? ORGANIZATION_NAME : HOSTNAME_SETTING,
    );
}

/**
 * The whole address of the page a buyer's mail leads to: the signed link, or
 * without a key of the site's own the page the order's account signs in to.
 *
 * @param array $context pg_order_proof_mail_context()
 * @return string '' when the buyer has no way to the page
 */
function pg_order_proof_mail_url(array $context)
{
    $url = pg_order_proof_page_url($context['line'], true, $context['proof']['version']);

    if ($url === '') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_mail_button.php');
        $url = pg_order_mail_button_drawn((int) $context['order']['id']) ? pg_order_proof_page_url($context['line'], false, $context['proof']['version']) : '';
    }

    return ($url !== '') ? URL_SCHEME . HOSTNAME_SETTING . $url : '';
}

/**
 * What keeps the buyer from being mailed about a version.
 *
 * @param int $proof_id
 * @return string 'address' (the order has none), 'page' (no link can be signed
 *                and the order has no account), 'closed' (the version is gone,
 *                the order cancelled, or the site has no sender), '' for
 *                nothing
 */
function pg_order_proof_mail_problem($proof_id)
{
    $context = pg_order_proof_mail_context($proof_id);

    if ($context === null) {
        return 'closed';
    }

    if ($context['to'] === '') {
        return 'address';
    }

    return (pg_order_proof_mail_url($context) === '') ? 'page' : '';
}

/**
 * The product's name as the reader of the mail knows it, in the language held.
 *
 * @param array $context pg_order_proof_mail_context()
 * @return string
 */
function pg_order_proof_mail_product(array $context)
{
    $rows = pg_order_proof_buyer_rows($context['line']['order_id'], false, $context['line']['id']);

    return $rows ? (string) $rows[0]['product'] : '';
}

/**
 * A mail's body: a heading, paragraphs, a quote with who said it, a button.
 * Pure.
 *
 * @param array $words heading, lines (text), quote_label, quote, button, url,
 *                     from
 * @return string HTML
 */
function pg_order_proof_mail_body(array $words)
{
    $html = '';

    foreach ($words['lines'] as $line) {
        $html .= ((string) $line !== '') ? '<p style="margin:0 0 12px;">' . h($line) . '</p>' : '';
    }

    if ((string) $words['quote'] !== '') {
        $html .= '<p style="margin:0 0 12px;padding:12px;background:#f1f3f5;border-radius:4px;"><strong>' . h($words['quote_label']) . '</strong><br>' . nl2br(h($words['quote'])) . '</p>';
    }

    if ((string) $words['url'] !== '') {
        $html .= '<p style="margin:20px 0;"><a href="' . h($words['url']) . '" style="display:inline-block;padding:12px 20px;background:#0a58ca;color:#ffffff;text-decoration:none;border-radius:4px;">' . h($words['button']) . '</a></p>';
    }

    return '<!doctype html><html><body style="font-family:Arial,Helvetica,sans-serif;font-size:14px;color:#222;background:#f7f7f7;padding:20px;">'
        . '<div style="max-width:560px;margin:0 auto;background:#fff;padding:24px;border-radius:6px;border:1px solid #e5e5e5;overflow-wrap:anywhere;">'
        . '<h2 style="margin:0 0 16px;font-size:18px;">' . h($words['heading']) . '</h2>' . $html
        . '<p style="margin:16px 0 0;color:#666;font-size:12px;">' . h($words['from']) . '</p>'
        . '</div></body></html>';
}

/**
 * Hands a mail to the buyer over, in the language the order was placed in.
 *
 * @param array|null $context pg_order_proof_mail_context()
 * @param callable   $build   gives subject, heading, lines, quote_label,
 *                            quote, button from the product's name
 * @return bool sent or queued; false without an address, or when the buyer
 *              has no way to the page
 */
function pg_order_proof_mail_buyer($context, callable $build)
{
    if (($context === null) || ($context['to'] === '')) {
        return false;
    }

    $mail = pg_order_mail_lang($context['order'], function () use ($context, $build) {
        $words = $build(pg_order_proof_mail_product($context));
        array_unshift($words['lines'], trim(lang('Hello') . ' ' . $context['customer']) . ',');

        return $words + array('url' => pg_order_proof_mail_url($context), 'from' => $context['from']);
    });

    if ($mail['url'] === '') {
        return false;
    }

    return (bool) email(array(
        'to' => $context['to'],
        'to_name' => $context['customer'],
        'from_name' => $context['from'],
        'from_email_address' => EMAIL_ADDRESS,
        'subject' => $mail['subject'],
        'format' => 'html',
        'body' => pg_order_proof_mail_body($mail),
        'type' => 'system',
        'source' => 'order:' . (int) $context['order']['id'],
        'queue' => true,
    ));
}

/**
 * Tells the buyer that a version was sent. For whoever called
 * pg_order_proof_send().
 *
 * @param int $proof_id
 * @return bool sent or queued; false: tell the person that no mail went
 */
function pg_order_proof_mail_sent($proof_id)
{
    $context = pg_order_proof_mail_context($proof_id);

    return pg_order_proof_mail_buyer($context, function ($product) use ($context) {
        $vars = array($product, $context['number']);
        $first = ((int) $context['proof']['version'] === 1);

        return array(
            'subject' => $first
                ? lang(array('string' => 'Your proof is ready: order #{var:1}', 'vars' => array($context['number'])))
                : lang(array('string' => 'A new version of your proof: order #{var:1}', 'vars' => array($context['number']))),
            'heading' => $first ? lang('Your proof is ready') : lang('A new version of your proof is ready'),
            'lines' => array(
                lang(array('string' => 'This is how we are going to make {var:1} from order #{var:2}.', 'vars' => $vars)),
                lang('Look at the proof, then approve it or tell us what to change. We start once you approve.'),
            ),
            'quote_label' => lang('Note from the shop'),
            'quote' => (string) $context['proof']['note'],
            'button' => pg_order_proof_open_label('sent'),
        );
    });
}

/**
 * Reminds the buyer of a version they have not answered. For the general job,
 * which counts the reminder first (pg_order_proof_reminders_run()).
 *
 * @param int $proof_id
 * @return bool sent or queued; false for an answered version too
 */
function pg_order_proof_mail_reminder($proof_id)
{
    $context = pg_order_proof_mail_context($proof_id);

    if (($context === null) || ((string) $context['proof']['status'] !== 'sent')) {
        return false;
    }

    return pg_order_proof_mail_buyer($context, function ($product) use ($context) {
        return array(
            'subject' => lang(array('string' => 'Your proof waits for your answer: order #{var:1}', 'vars' => array($context['number']))),
            'heading' => lang('Your proof waits for your answer'),
            'lines' => array(
                lang(array('string' => 'On {var:1} we sent you the proof of {var:2} from order #{var:3}.', 'vars' => array(pg_order_proof_date($context['proof']['sent_at']), $product, $context['number']))),
                lang('Look at the proof, then approve it or tell us what to change. We start once you approve.'),
            ),
            'quote_label' => lang('Note from the shop'),
            'quote' => (string) $context['proof']['note'],
            'button' => pg_order_proof_open_label('sent'),
        );
    });
}

/**
 * Tells the buyer that staff approved a version for them. For whoever called
 * pg_order_proof_answer() with a member of staff.
 *
 * @param int $proof_id
 * @return bool sent or queued
 */
function pg_order_proof_mail_approved($proof_id)
{
    $context = pg_order_proof_mail_context($proof_id);

    if (($context === null) || ((string) $context['proof']['status'] !== 'approved') || ((int) $context['proof']['answered_by'] <= 0)) {
        return false;
    }

    return pg_order_proof_mail_buyer($context, function ($product) use ($context) {
        return array(
            'subject' => lang(array('string' => 'Your proof was approved for you: order #{var:1}', 'vars' => array($context['number']))),
            'heading' => lang('Your proof was approved for you'),
            'lines' => array(
                lang(array('string' => 'We approved the proof of {var:1} from order #{var:2} for you and start making it.', 'vars' => array($product, $context['number']))),
                lang('If this is not what you agreed with us, tell us right away.'),
            ),
            'quote_label' => lang('Note from the shop'),
            'quote' => (string) $context['proof']['answer_note'],
            'button' => pg_order_proof_open_label('approved'),
        );
    });
}

/**
 * Tells the shop that the buyer answered, in the staff's language: the
 * addresses the order's receipt is copied to, for this line's product.
 *
 * @param int $proof_id
 * @return bool whether a mail was handed over
 */
function pg_order_proof_mail_answer($proof_id)
{
    $context = pg_order_proof_mail_context($proof_id);

    if (($context === null) || !in_array((string) $context['proof']['status'], array('approved', 'changes'), true)) {
        return false;
    }

    $to = pg_order_receipt_bcc_list(ECOMMERCE_EMAIL_ADDRESS, (array) db_values(
        "SELECT products.order_receipt_bcc_email_address
        FROM order_items
        INNER JOIN products ON products.id = order_items.product_id
        WHERE order_items.id = '" . (int) $context['line']['id'] . "'"));

    $mail = pg_staff_lang(function () use ($context) {
        $proof = $context['proof'];
        $approved = ((string) $proof['status'] === 'approved');
        $vars = array((string) $proof['answer_name'], (int) $proof['version'], pg_order_proof_mail_product($context), $context['number']);

        return array(
            'subject' => $approved
                ? lang(array('string' => 'Proof approved: order #{var:1}', 'vars' => array($context['number'])))
                : lang(array('string' => 'Changes asked for in a proof: order #{var:1}', 'vars' => array($context['number']))),
            'heading' => $approved ? lang('Proof approved') : lang('Changes asked for in the proof'),
            'lines' => array($approved
                ? lang(array('string' => '{var:1} approved version {var:2} of the proof of {var:3}, order #{var:4}.', 'vars' => $vars))
                : lang(array('string' => '{var:1} asked for changes in version {var:2} of the proof of {var:3}, order #{var:4}.', 'vars' => $vars))),
            'quote_label' => lang('The buyer\'s words'),
            'quote' => (string) $proof['answer_note'],
            'button' => lang('View Order'),
            'url' => URL_SCHEME . HOSTNAME_SETTING . PATH . SOFTWARE_DIRECTORY . '/view_order.php?id=' . (int) $context['order']['id'],
            'from' => $context['from'],
        );
    });
    $sent = false;

    foreach ($to as $address) {
        $sent = (bool) email(array(
            'to' => $address,
            'from_name' => $context['from'],
            'from_email_address' => EMAIL_ADDRESS,
            'subject' => $mail['subject'],
            'format' => 'html',
            'body' => pg_order_proof_mail_body($mail),
            'type' => 'system',
            'source' => 'order:' . (int) $context['order']['id'],
            'queue' => true,
        )) || $sent;
    }

    return $sent;
}

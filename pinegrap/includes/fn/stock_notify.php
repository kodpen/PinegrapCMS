<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Back-in-stock notices: a visitor asks to be told when a product they
 * cannot buy for want of stock is back, and gets one e-mail when it is, or
 * one text message to the mobile number they gave while the notice can go
 * out by SMS. Kept in stock_notify (2026.11.0, 11.0.14): the product, the
 * address typed (or the account's, read when the notice goes out), phone
 * ('' for none), created_at, and sent_at, stamped once the notice went out.
 *
 * Asking (stock_notify.php, pg_stock_notify_request()): only for a product
 * the catalog shows that tracks stock, has none left and takes no back
 * order, the rule of the catalog widgets' __out_of_stock. One waiting
 * request per address and product, and per mobile number and product; an
 * address or a number may wait for at most PG_STOCK_NOTIFY_PENDING_LIMIT
 * products at once.
 *
 * Telling (pg_stock_notify_heard()): every announcer of inventory.changed
 * calls the listener - pg_announce() for the site's own writers (checkout,
 * local sale, product screens, barcode, bulk edit, file manager), the
 * Workspace and ERP documents, and the stock API after its own
 * announcement. A product import, a marketplace order import and an ERP
 * stock count announce nothing, so they mail nobody. When the product can be
 * bought again, each waiting row is claimed (sent_at stamped) and then
 * mailed, so two announcements at once mail it once. The mail goes to the
 * general job's queue; on a site whose job does not run it is sent in the
 * request, so fewer are taken there and the rest wait for the product's
 * next announcement.
 *
 * The waiting list of a full event date (11.0.248) lives in the same table:
 * a row with product_id 0 and the event and its date (recurrence_number) is
 * a request to be told when a place frees (pg_stock_notify_event_request()).
 * A product's notice reads only rows of its product id, an event's only rows
 * of product_id 0 (pg_stock_notify_waiting_where()), so neither mails the
 * other's requests. Places free when a cancelled order gives them back or
 * staff raise the spots (pg_stock_notify_event_freed()); everyone waiting for
 * the date is mailed once and nobody's place is held.
 *
 * A daily pass (pg_stock_notify_trim_daily(), from job.php) removes notices
 * sent a month ago and requests that waited a year; deleting an account or a
 * product removes its rows at once.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// Requests accepted from one address (its waf_ip_subject()) in the window.
define('PG_STOCK_NOTIFY_WRITE_LIMIT', 10);
define('PG_STOCK_NOTIFY_WRITE_WINDOW', 600);

// The products one e-mail address, or one mobile number, may wait for at
// once.
define('PG_STOCK_NOTIFY_PENDING_LIMIT', 50);

// Notices taken per announcement: queued for the general job, or sent in the
// request when the job does not run.
define('PG_STOCK_NOTIFY_SEND_QUEUED', 500);
define('PG_STOCK_NOTIFY_SEND_INLINE', 10);

// Event dates kept at most while maintenance mode holds their waiting list
// (pg_stock_notify_event_hold()).
define('PG_STOCK_NOTIFY_EVENT_HELD', 500);

// How long a sent notice is kept (only a waiting request answers
// "already"), how long a request waits, and the trim's batches.
define('PG_STOCK_NOTIFY_KEEP_SENT', 2592000);
define('PG_STOCK_NOTIFY_KEEP_WAITING', 31536000);
define('PG_STOCK_NOTIFY_TRIM_ROWS', 1000);
define('PG_STOCK_NOTIFY_TRIM_BATCHES', 20);

// The id of the hidden form a notice's "Stop waiting" button posts
// (pg_stock_notify_withdraw_form_html()).
define('PG_STOCK_NOTIFY_STOP_FORM', 'pg-stock-notify-stop');

/**
 * Whether the stock_notify table of 2026.11.0 (11.0.14) is there.
 *
 * @return bool
 */
function pg_stock_notify_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = function_exists('pg_schema_has')
            && pg_schema_has('stock_notify', 'email_address')
            && pg_schema_has('stock_notify', 'sent_at');
    }

    return $ready;
}

/**
 * Whether a product can be asked for: the catalog shows it, it tracks stock,
 * none is left and it takes no back order (the catalog widgets'
 * __out_of_stock).
 *
 * @param array|null $row enabled, inventory, inventory_quantity, backorder
 * @return bool
 */
function pg_stock_notify_product_out($row)
{
    if (!is_array($row) || !isset($row['enabled'], $row['inventory'], $row['inventory_quantity'])) {
        return false;
    }

    return ((string) $row['enabled'] === '1')
        && ((string) $row['inventory'] === '1')
        && ((int) $row['inventory_quantity'] <= 0)
        && empty($row['backorder']);
}

/**
 * Whether a product can be bought from stock again: the catalog shows it and
 * it has stock, or no longer tracks it. A back order is no stock.
 *
 * @param array|null $row enabled, inventory, inventory_quantity
 * @return bool
 */
function pg_stock_notify_product_back($row)
{
    if (!is_array($row) || !isset($row['enabled'], $row['inventory'], $row['inventory_quantity'])) {
        return false;
    }

    return ((string) $row['enabled'] === '1')
        && (((string) $row['inventory'] !== '1') || ((int) $row['inventory_quantity'] > 0));
}

/**
 * Waits until no other request of the address is being kept: whether it waits
 * already and how many it has are read before the row is written, so two that
 * met kept the address twice and mailed it twice. pg_turn_give() ends it.
 *
 * @param string $email pg_stock_notify_email()
 * @return string
 */
function pg_stock_notify_turn($email)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/turn.php');

    return pg_turn_take('stock_notify:' . mb_strtolower($email));
}

/**
 * The address a request keeps: trimmed, a valid address on one line, within
 * the column's 100 characters.
 *
 * @param mixed $value
 * @return string '' when it is none
 */
function pg_stock_notify_email($value)
{
    if (!is_string($value)) {
        return '';
    }

    $value = pg_email_address_pasted(trim($value));

    if (($value === '') || (strlen($value) > 100) || (strpbrk($value, "\r\n") !== false) || !validate_email_address($value)) {
        return '';
    }

    return $value;
}

/**
 * The address typed into the back-in-stock form, or an event's waiting line,
 * before its page was drawn afresh (pg_form_values_again()). Never a text the
 * design would take for a value of its own (^^name^^).
 *
 * @param string $form  liveform name
 * @param int    $index liveform index
 * @return string '' when none waits
 */
function pg_stock_notify_typed_email($form = 'catalog_detail', $index = 0)
{
    $typed = $_SESSION['software']['liveforms'][$form][$index]['email_address']['value'] ?? '';

    return (is_string($typed) && (strpos($typed, '^^') === false)) ? pg_stock_notify_email($typed) : '';
}

/**
 * The mobile number a request keeps for the text message: the international
 * form in digits (pg_sms_number()), '' when none was typed or it is no
 * number the SMS provider can text (pg_sms_reachable(): Netgsm texts Turkish
 * mobile numbers only). The text goes instead of the mail, so a number the
 * provider refuses only when the text is sent would leave the visitor told
 * nothing at all.
 *
 * @param mixed       $value
 * @param string|null $provider the provider asked, null for the one messages
 *                              go through (pg_sms_provider())
 * @return string
 */
function pg_stock_notify_phone($value, $provider = null)
{
    if (!is_string($value) || (trim($value) === '') || !function_exists('pg_sms_number') || !function_exists('pg_sms_reachable')) {
        return '';
    }

    $number = pg_sms_number($value);

    if ($number === '') {
        return '';
    }

    return pg_sms_reachable($number, ($provider === null) ? pg_sms_provider() : (string) $provider) ? $number : '';
}

/**
 * Whether a notice can go out as a text message: the Back in stock event of
 * the SMS Messages card is on and SMS is set up. Off, the form shows no
 * number field and a number sent anyway is not kept.
 *
 * @return bool
 */
function pg_stock_notify_sms_on()
{
    if (!function_exists('pg_sms_message_settings') || !function_exists('pg_sms_ready')) {
        return false;
    }

    $settings = pg_sms_message_settings();

    return !empty($settings['stock_back']['on']) && pg_sms_ready();
}

/**
 * Whether the request form asks for a mobile number: while the notice can go
 * out as a text message, or as a WhatsApp message (the WhatsApp Messages
 * card's Product back in stock event, pg_whatsapp_stock_back_on()).
 *
 * @return bool
 */
function pg_stock_notify_phone_asked()
{
    return pg_stock_notify_sms_on() || (function_exists('pg_whatsapp_stock_back_on') && pg_whatsapp_stock_back_on());
}

/**
 * The digits a request keeps of a mobile number typed: '' when none was
 * typed, the form asks for none (pg_stock_notify_phone_asked()), or it is
 * no number the notice can reach. Asked for WhatsApp alone, the number is
 * any mobile number WhatsApp can take; the SMS provider's own limit applies
 * only while it texts.
 *
 * @param mixed $value
 * @return string
 */
function pg_stock_notify_phone_kept($value)
{
    if (!is_string($value) || (trim($value) === '') || !pg_stock_notify_phone_asked()) {
        return '';
    }

    return pg_stock_notify_sms_on() ? pg_stock_notify_phone($value) : pg_sms_number($value);
}

/**
 * Whether a notice goes out as a text message now: the SMS event is on and
 * the general job sends the SMS queue (pg_sms_job_alive()). Without the job
 * the text would only wait there and expire, so the sender mails instead,
 * and the visitor's answer has to say so.
 *
 * @return bool
 */
function pg_stock_notify_sms_sends()
{
    return pg_stock_notify_sms_on() && function_exists('pg_sms_job_alive') && pg_sms_job_alive();
}

/**
 * What a request comes to, in the order it is checked. A mobile number typed
 * is held like the address, whatever address comes with it: one waiting
 * request per product and PG_STOCK_NOTIFY_PENDING_LIMIT products, since each
 * one kept is a paid text message later.
 *
 * @param bool       $ready   pg_stock_notify_ready()
 * @param string     $email   pg_stock_notify_email()
 * @param array|null $product the product row, null when there is none
 * @param bool       $already the address waits for this product already
 * @param int        $waiting the products the address waits for
 * @param array|null $number  the mobile number typed, null for none:
 *                            reachable (a text message can reach it),
 *                            already (it waits for this product already),
 *                            waiting (the products it waits for)
 * @return string added, already, limit, in_stock, product, phone, email,
 *                unavailable
 */
function pg_stock_notify_request_status($ready, $email, $product, $already, $waiting, $number = null)
{
    // No number typed: nothing of it holds the request back.
    $number = is_array($number)
        ? $number + array('reachable' => false, 'already' => false, 'waiting' => 0)
        : array('reachable' => true, 'already' => false, 'waiting' => 0);

    if (!$ready) {
        return 'unavailable';
    }

    if ($email === '') {
        return 'email';
    }

    if (empty($number['reachable'])) {
        return 'phone';
    }

    if (!is_array($product) || ((string) ($product['enabled'] ?? '') !== '1')) {
        return 'product';
    }

    if (!pg_stock_notify_product_out($product)) {
        return 'in_stock';
    }

    if ($already || !empty($number['already'])) {
        return 'already';
    }

    if (max((int) $waiting, (int) $number['waiting']) >= PG_STOCK_NOTIFY_PENDING_LIMIT) {
        return 'limit';
    }

    return 'added';
}

/**
 * Whether an answer means the visitor will be told.
 *
 * @param string $status pg_stock_notify_request_status()
 * @return bool
 */
function pg_stock_notify_status_ok($status)
{
    return in_array($status, array('added', 'already'), true);
}

/**
 * The sentence the visitor reads for an answer.
 *
 * @param string $status pg_stock_notify_request_status()
 * @param bool   $by_sms the notice goes out as a text message
 * @return string
 */
function pg_stock_notify_status_message($status, $by_sms = false)
{
    switch ($status) {
        case 'added':
            return $by_sms
                ? lang('We will send you one text message when this product is back in stock.')
                : lang('We will send you one e-mail when this product is back in stock.');
        case 'already':
            return lang('You have already asked to be told when this product is back in stock.');
        case 'in_stock':
            return lang('This product is in stock now, so you can order it.');
        case 'product':
            return lang('Sorry, this product is not available right now.');
        case 'email':
            return lang('Please enter a valid e-mail address.');
        case 'phone':
            return lang('Please enter a mobile number a text message can reach, or leave it empty.');
        case 'limit':
            return lang('You are already waiting for many products. Please try again later.');
        case 'unavailable':
            return lang('Back-in-stock notices are not available on this site yet.');
    }

    return lang('Something went wrong. Please try again.');
}

/**
 * The page a request is sent back to, on the variant it was made for: the
 * page of a variant set was drawn at the address of the set or of another
 * variant, and its form's send_to names that one. Pure.
 *
 * @param string $send_to the address the form was drawn at
 * @param string $drawn   the product's or the set's part of it, decoded; ''
 *                        leaves the address as it is
 * @param string $address products.address_name of the product asked for
 * @return string
 */
function pg_stock_notify_return_to($send_to, $drawn, $address)
{
    $send_to = (string) $send_to;

    if (((string) $drawn === '') || ((string) $address === '')) {
        return $send_to;
    }

    $path = substr($send_to, 0, strcspn($send_to, '?#'));
    $parts = explode('/', $path);

    // The first part is the empty one before the leading slash.
    for ($at = count($parts) - 1; $at > 0; $at--) {
        if (urldecode($parts[$at]) === (string) $drawn) {
            $parts[$at] = encode_url_path((string) $address);

            return implode('/', $parts) . substr($send_to, strlen($path));
        }
    }

    return $send_to;
}

/**
 * Keeps a request to be told when a product is back.
 *
 * @param int    $product_id
 * @param string $email   the address typed; '' takes the signed-in account's
 * @param int    $user_id the signed-in account, 0 for a guest
 * @param string $phone   the mobile number typed, '' for none; kept only
 *                        while the notice can go out as a text message and
 *                        the provider can text it
 * @param string $push_secret this browser's visitor notification secret,
 *                        '' for none: the device then waits for the notice
 *                        too (pg_stock_notify_push_watch())
 * @return string pg_stock_notify_request_status()
 */
function pg_stock_notify_request($product_id, $email, $user_id, $phone = '', $push_secret = '')
{
    $product_id = (int) $product_id;
    $user_id = max(0, (int) $user_id);
    $typed = is_string($phone) && (trim($phone) !== '') && pg_stock_notify_phone_asked();
    $phone = $typed ? pg_stock_notify_phone_kept($phone) : '';

    if (!pg_stock_notify_ready()) {
        return 'unavailable';
    }

    if (($email === '') && ($user_id > 0) && defined('USER_EMAIL_ADDRESS')) {
        $email = (string) USER_EMAIL_ADDRESS;
    }

    $email = pg_stock_notify_email($email);
    $product = null;
    $already = false;
    $already_id = 0;
    $waiting = 0;
    $number = $typed ? array('reachable' => ($phone !== ''), 'already' => false, 'waiting' => 0) : null;
    $turn = '';

    if (($email !== '') && ($product_id > 0)) {
        $product = db_item("SELECT enabled, inventory, " . pg_stock_web_sql('products') . " AS inventory_quantity, backorder FROM products WHERE id = '" . $product_id . "' LIMIT 1");
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/catalog_reach.php');

        // What only pages closed to the visitor list is not there.
        if ($product && pg_catalog_product_closed($product_id)) {
            $product = null;
        }

        $turn = pg_stock_notify_turn($email);

        // The address typed, or the account's own requests whatever address
        // it typed then.
        $already_id = (int) db_value(
            "SELECT id FROM stock_notify
            WHERE " . pg_stock_notify_waiting_where('product', $product_id) . "
            AND ((" . pg_email_address_sql('email_address', $email) . ")" . (($user_id > 0) ? " OR (user_id = '" . $user_id . "')" : '') . ")
            LIMIT 1");
        $already = ($already_id > 0);

        $waiting = (int) db_value("SELECT COUNT(*) FROM stock_notify WHERE (" . pg_email_address_sql('email_address', $email) . ") AND (sent_at = 0)");

        // The number's own requests, whatever address they came with: without
        // them one number, typed beside a fresh address each time, could wait
        // on every product and be texted for each.
        if ($phone !== '') {
            $number_id = (int) db_value(
                "SELECT id FROM stock_notify
                WHERE " . pg_stock_notify_waiting_where('product', $product_id) . " AND (phone = '" . e($phone) . "')
                LIMIT 1");
            $number['already'] = ($number_id > 0);

            // The device asked from waits for the number's row when the
            // address has none.
            if ($already_id === 0) {
                $already_id = $number_id;
            }

            $number['waiting'] = (int) db_value("SELECT COUNT(*) FROM stock_notify WHERE (phone = '" . e($phone) . "') AND (sent_at = 0)");
        }
    }

    $status = pg_stock_notify_request_status(true, $email, $product ? $product : null, $already, $waiting, $number);

    if ($status === 'added') {
        db("INSERT INTO stock_notify (product_id, email_address, user_id, phone, created_at, sent_at)
            VALUES ('" . $product_id . "', '" . e($email) . "', '" . $user_id . "', '" . e($phone) . "', UNIX_TIMESTAMP(), 0)");
        $already_id = (int) mysqli_insert_id(db::$con);
    }

    if ($turn !== '') {
        pg_turn_give($turn);
    }

    // The device asked from waits for the row, a new one or the one already
    // waiting: pressing again on another device adds that device.
    if (pg_stock_notify_status_ok($status)) {
        pg_stock_notify_push_watch($push_secret, $already_id);
    }

    return $status;
}

/**
 * Whether one address has asked too often in the window. Counted per
 * address with the firewall's counters, which work with the firewall off.
 *
 * @return bool
 */
function pg_stock_notify_throttled()
{
    if (!function_exists('waf_rate_exceeded') || !function_exists('waf_client_ip') || !function_exists('waf_ip_subject')) {
        return false;
    }

    $ip = (string) waf_client_ip();

    if ($ip === '') {
        return false;
    }

    $exceeded = waf_rate_exceeded(waf_ip_subject($ip), 'stock_notify', PG_STOCK_NOTIFY_WRITE_LIMIT, PG_STOCK_NOTIFY_WRITE_WINDOW);

    if (function_exists('waf_rate_sweep') && (mt_rand(1, 50) === 1)) {
        waf_rate_sweep();
    }

    if (!$exceeded) {
        return false;
    }

    if (function_exists('waf_log_event') && isset(db::$con) && db::$con) {
        waf_log_event('rate', 'rate-stock-notify', 'rate', 5, 'stock_notify.php', PG_STOCK_NOTIFY_WRITE_LIMIT . '/' . (int) round(PG_STOCK_NOTIFY_WRITE_WINDOW / 60) . 'min');
    }

    if (function_exists('waf_text_log')) {
        waf_text_log('DENY', $ip, array('status' => 429, 'rule' => 'rate-stock-notify'));
    }

    return true;
}

/**
 * The product an announcement may send notices for: an inventory.changed
 * that leaves the product not out of stock. A sale (checkout, local sale)
 * counts too: it brings nothing back, but the product may still have rows
 * left waiting from its restock (pg_stock_notify_send_plan() keeps a sale's
 * pass on the queue).
 *
 * @param string $event
 * @param mixed  $payload
 * @return int 0 when there is nothing to do
 */
function pg_stock_notify_heard_product($event, $payload)
{
    if (($event !== 'inventory.changed') || !is_array($payload) || !empty($payload['out_of_stock'])) {
        return 0;
    }

    $product_id = isset($payload['product_id']) && is_scalar($payload['product_id']) ? (int) $payload['product_id'] : 0;

    return max(0, $product_id);
}

/**
 * Whether an inventory.changed comes from a sale (checkout, local sale).
 * Pure.
 *
 * @param mixed $payload
 * @return bool
 */
function pg_stock_notify_heard_sale($payload)
{
    return is_array($payload) && isset($payload['source'])
        && in_array($payload['source'], array('checkout', 'local_sale'), true);
}

/**
 * How one pass sends a product's notices. A stock change queues
 * PG_STOCK_NOTIFY_SEND_QUEUED while the mail job runs, else sends
 * PG_STOCK_NOTIFY_SEND_INLINE in the request. A sale only writes to the
 * queue, never sends in the request: a checkout never waits on somebody
 * else's mail, so without the job it sends nothing. The general job's pass
 * (pg_stock_notify_send_waiting()) always queues. Pure.
 *
 * @param string $from      change, sale or job
 * @param bool   $job_alive pg_mail_job_alive()
 * @return array queue (bool), limit (rows, 0 for none)
 */
function pg_stock_notify_send_plan($from, $job_alive)
{
    if (($from === 'job') || $job_alive) {
        return array('queue' => true, 'limit' => PG_STOCK_NOTIFY_SEND_QUEUED);
    }

    if ($from === 'sale') {
        return array('queue' => true, 'limit' => 0);
    }

    return array('queue' => false, 'limit' => PG_STOCK_NOTIFY_SEND_INLINE);
}

/**
 * The listener every announcer of inventory.changed calls. One indexed read
 * when nobody waits for the product; a sale on a site whose mail job does
 * not run reads nothing. A failure here is logged and swallowed: nothing in
 * it may break the write that announced.
 *
 * @param string $event
 * @param mixed  $payload
 * @return void
 */
function pg_stock_notify_heard($event, $payload)
{
    $product_id = pg_stock_notify_heard_product($event, $payload);

    if (($product_id <= 0) || !defined('DB_CONNECTED')) {
        return;
    }

    $throws = pg_error_throws();
    pg_error_throws(true);

    try {
        $plan = pg_stock_notify_send_plan(pg_stock_notify_heard_sale($payload) ? 'sale' : 'change', function_exists('pg_mail_job_alive') && pg_mail_job_alive());

        if (($plan['limit'] > 0) && pg_stock_notify_ready()
            && (db_value("SELECT id FROM stock_notify WHERE " . pg_stock_notify_waiting_where('product', $product_id) . " LIMIT 1") !== null)) {
            pg_stock_notify_send($product_id, $plan);
        }
    } catch (Throwable $error) {
        error_log('Pinegrap back-in-stock notice for product ' . $product_id . ': ' . $error->getMessage());
    } finally {
        pg_error_throws($throws);
    }
}

/**
 * The product's address on the site.
 *
 * @param string $base_url    scheme, host and path of the site
 * @param string $detail_page the catalog detail page's name
 * @param string $address_name the product's address name
 * @return string '' without a page or an address name
 */
function pg_stock_notify_url($base_url, $detail_page, $address_name)
{
    $detail_page = trim((string) $detail_page);
    $address_name = trim((string) $address_name);

    if (($detail_page === '') || ($address_name === '')) {
        return '';
    }

    return rtrim((string) $base_url, '/') . '/' . encode_url_path($detail_page) . '/' . encode_url_path($address_name);
}

/**
 * Runs $build in the site's source language and gives the request its own
 * language back after. A notice is written for whoever asked, not for the
 * request that brought the stock back (a staff save in the panel, another
 * shopper's checkout on a translated page, the general job), so its words
 * and its link never take that request's language.
 *
 * @param callable $build
 * @return mixed what $build returns
 */
function pg_stock_notify_in_source_language(callable $build)
{
    return pg_tr_hold_language(function_exists('pg_tr_source_language') ? pg_tr_source_language() : '', $build);
}

/**
 * The notice: its subject (text) and HTML body.
 *
 * @param string $name the product's name as visitors read it
 * @param string $url  its address, '' for none
 * @return array subject, body
 */
function pg_stock_notify_mail($name, $url)
{
    $name = trim(preg_replace('/[\r\n]+/', ' ', (string) $name));

    $body = '<p>' . lang(array('string' => 'Good news: {var:1}, which you asked us about, is back in stock.', 'vars' => array('<strong>' . h($name) . '</strong>'))) . '</p>';

    if ((string) $url !== '') {
        $body .= '<p><a href="' . h($url) . '">' . h(lang('View the product')) . '</a></p>';
    }

    $body .= '<p>' . h(lang('You asked to be told once, so we will not write about this product again.')) . '</p>';

    return array(
        'subject' => lang(array('string' => '{var:1} is back in stock', 'vars' => array($name))),
        'body'    => $body,
    );
}

/**
 * The visitor notification kind of a back-in-stock notice
 * (site_push_message.kind, site_push_watch.kind).
 */
define('PG_SITE_PUSH_KIND_STOCK', 2);

/**
 * The device notification of a browser that asked: the name as its title,
 * cut to the title's limit rather than refused, a fixed sentence in the
 * subscription's language, and the product's path. Pure.
 *
 * @param string $name     the product's name as visitors read it
 * @param string $path     its path on the site, '' for none (the home page)
 * @param string $language the subscription's language ('' the site's)
 * @return array title, body, url
 */
function pg_stock_notify_push_input($name, $path, $language)
{
    $name = trim(preg_replace('/\s+/u', ' ', (string) $name));
    $in = ((string) $language !== '') ? array('language' => (string) $language) : array();

    return array(
        'title' => rtrim(mb_substr($name, 0, 60, 'UTF-8')),
        'body'  => mb_substr(lang(array('string' => 'Back in stock. You asked to be told once.') + $in), 0, 200, 'UTF-8'),
        'url'   => ((string) $path !== '') ? (string) $path : '/',
    );
}

/**
 * Makes the browser named by its secret wait for a request's notice
 * (site_push_watch, kind 2). An unknown secret, or visitor notifications
 * off, is ignored: the mail or text still goes.
 *
 * @param string $secret
 * @param int    $row_id the stock_notify row
 * @return int rows written
 */
function pg_stock_notify_push_watch($secret, $row_id)
{
    if (((string) $secret === '') || ((int) $row_id < 1) || !function_exists('pg_site_push_watch_ready')
        || !pg_site_push_enabled() || !pg_site_push_watch_ready()) {
        return 0;
    }

    $subscription = pg_site_push_subscription_by_secret((string) $secret);

    return $subscription ? pg_site_push_watch_add(PG_SITE_PUSH_KIND_STOCK, array((int) $row_id), (int) $subscription['id']) : 0;
}

/**
 * Tells the browsers waiting for one claimed request: one message each,
 * beside the mail or the text, the wait taken (deleted) first so it goes
 * once.
 *
 * @param int    $row_id the stock_notify row
 * @param string $name   the product's name
 * @param string $path   its path on the site
 * @return int messages written
 */
function pg_stock_notify_push_send($row_id, $name, $path)
{
    $sent = 0;

    foreach (pg_site_push_watchers(PG_SITE_PUSH_KIND_STOCK, $row_id) as $watcher) {
        if (!pg_site_push_watch_take(PG_SITE_PUSH_KIND_STOCK, $row_id, (int) $watcher['subscription_id'], 0, true)) {
            continue;
        }

        if (pg_site_push_message_to_one(pg_stock_notify_push_input($name, $path, (string) $watcher['language']), PG_SITE_PUSH_KIND_STOCK, (int) $watcher['subscription_id'])) {
            $sent++;
        }
    }

    return $sent;
}

/**
 * The fields of the text message's template.
 *
 * @param string $name the product's name as visitors read it
 * @param string $url  its address, '' for none
 * @return array product, url
 */
function pg_stock_notify_sms_fields($name, $url)
{
    return array(
        'product' => trim(preg_replace('/\s+/u', ' ', (string) $name)),
        'url'     => (string) $url,
    );
}

/**
 * Sends the notices of a product that is back, by the plan the caller gives
 * (pg_stock_notify_send_plan()); without one, as a stock change does.
 *
 * @param int        $product_id
 * @param array|null $plan queue, limit
 * @return int the notices handed on
 */
function pg_stock_notify_send($product_id, $plan = null)
{
    $product_id = (int) $product_id;

    // While maintenance mode holds no row is claimed: the general job's pass
    // sends them once it ends, the product still in stock.
    if (($product_id <= 0) || pg_cron_waits('stock_notify') || !pg_stock_notify_ready()) {
        return 0;
    }

    if (!is_array($plan)) {
        $plan = pg_stock_notify_send_plan('change', function_exists('pg_mail_job_alive') && pg_mail_job_alive());
    }

    $product = pg_stock_notify_send_product($product_id);

    if (!pg_stock_notify_product_back($product)) {
        return 0;
    }

    $result = pg_stock_notify_send_rows($product_id, $product, !empty($plan['queue']), (int) $plan['limit']);

    return $result['sent'];
}

/**
 * The product row a pass reads again before it sends.
 *
 * @param int $product_id
 * @return array|null
 */
function pg_stock_notify_send_product($product_id)
{
    return db_item("SELECT name, short_description, address_name, enabled, inventory, " . pg_stock_web_sql('products', 'public') . " AS inventory_quantity FROM products WHERE id = '" . (int) $product_id . "' LIMIT 1");
}

/**
 * Sends up to $limit waiting rows of a product that is back: each row is
 * claimed first and told only by the request that claimed it. One address
 * that waits on two rows (asked as a guest and from its account) gets one
 * notice. A row with a mobile number gets one text message instead of the
 * mail while the SMS event is on and the general job sends the SMS queue
 * (pg_sms_job_alive()): without the job the text would only wait there and
 * expire, so the mail goes. A text that cannot be queued falls back to the
 * mail too.
 *
 * @param int   $product_id
 * @param array $product    pg_stock_notify_send_product()
 * @param bool  $queued     the mail goes to the queue
 * @param int   $limit      rows at most
 * @return array rows (read), sent (notices handed on)
 */
function pg_stock_notify_send_rows($product_id, array $product, $queued, $limit)
{
    $product_id = (int) $product_id;
    $limit = (int) $limit;

    if (($product_id <= 0) || ($limit <= 0)) {
        return array('rows' => 0, 'sent' => 0);
    }

    $rows = db_items(
        "SELECT stock_notify.id, stock_notify.email_address, stock_notify.phone, user.user_email
        FROM stock_notify
        LEFT JOIN user ON (stock_notify.user_id > 0) AND (user.user_id = stock_notify.user_id)
        WHERE " . pg_stock_notify_waiting_where('product', $product_id) . "
        ORDER BY stock_notify.id
        LIMIT " . $limit);

    if (!is_array($rows)) {
        $rows = array();
    }

    $name = ((string) $product['short_description'] !== '') ? (string) $product['short_description'] : (string) $product['name'];

    // The words and the link in the source language (the text message's
    // link too), whatever language the announcing request speaks.
    list($url, $mail) = pg_stock_notify_in_source_language(function () use ($name, $product) {
        $detail_page = function_exists('pg_sw_catalog_detail_page_name') ? (string) pg_sw_catalog_detail_page_name(0) : '';
        $url = pg_stock_notify_url(URL_SCHEME . HOSTNAME_SETTING . PATH, $detail_page, $product['address_name']);

        return array($url, pg_stock_notify_mail($name, $url));
    });
    $sms_on = pg_stock_notify_sms_sends();
    $provider = $sms_on ? pg_sms_provider() : '';

    $whatsapp_on = function_exists('pg_whatsapp_stock_back_on') && pg_whatsapp_stock_back_on();

    $push_on = function_exists('pg_site_push_watch_ready') && pg_site_push_enabled() && pg_site_push_watch_ready();
    $path = ($push_on && ($url !== '')) ? pg_site_push_url_path($url, pg_site_push_hosts()) : '';

    $mailed = array();
    $whatsapped = array();
    $sent = 0;

    foreach ($rows as $row) {
        db("UPDATE stock_notify SET sent_at = UNIX_TIMESTAMP() WHERE (id = '" . (int) $row['id'] . "') AND (sent_at = 0)");

        if (mysqli_affected_rows(db::$con) !== 1) {
            continue;
        }

        $row_id = (int) $row['id'];

        // A failure past the claim (the mail or text queue, a device
        // message) puts the row back to waiting unless the visitor was told
        // already; the failure goes on to the caller.
        $sent += pg_stock_notify_guarded(function (&$told) use ($row, $row_id, $name, $url, $path, $mail, $queued, $provider, $push_on, $whatsapp_on, &$mailed, &$whatsapped) {
            // The devices that asked are told beside the mail or the text,
            // never instead: a notification unseen for a day is dropped.
            $pushed = $push_on ? pg_stock_notify_push_send($row_id, $name, $path) : 0;
            $told = ($pushed > 0);

            $to = pg_stock_notify_email((string) $row['email_address']);

            if ($to === '') {
                $to = pg_stock_notify_email((string) $row['user_email']);
            }

            // Kept as E.164 digits: read back with the plus, or a foreign
            // number could pass for a Turkish one. The provider is asked
            // again: it may have changed since the request.
            $phone = ($provider !== '') ? pg_stock_notify_phone(pg_sms_dial((string) $row['phone']), $provider) : '';

            // The WhatsApp message goes once per number, beside the text or
            // the mail and never in place of the mail.
            $whatsapp = $whatsapp_on ? pg_sms_number(pg_sms_dial((string) $row['phone'])) : '';
            $whatsapp_told = false;

            if (($whatsapp !== '') && !isset($whatsapped[$whatsapp])) {
                $whatsapped[$whatsapp] = true;
                $whatsapp_told = (bool) pg_whatsapp_message_queue('stock_back', pg_sms_dial($whatsapp), pg_stock_notify_sms_fields($name, $url), 'stock:' . (int) $row['id']);
                $told = $told || $whatsapp_told;
            }

            if ((($to === '') && ($phone === '')) || (($to !== '') && isset($mailed[strtolower($to)])) || (($phone !== '') && isset($mailed[$phone]))) {
                return $whatsapp_told ? 1 : 0;
            }

            if ($to !== '') {
                $mailed[strtolower($to)] = true;
            }

            if ($phone !== '') {
                $mailed[$phone] = true;

                if (pg_sms_message_queue('stock_back', pg_sms_dial($phone), pg_stock_notify_sms_fields($name, $url), 'stock:' . (int) $row['id'])) {
                    $told = true;

                    return 1;
                }
            }

            if ($to === '') {
                return $whatsapp_told ? 1 : 0;
            }

            $went = email(array(
                'to'                 => $to,
                'from_name'          => ORGANIZATION_NAME,
                'from_email_address' => EMAIL_ADDRESS,
                'subject'            => $mail['subject'],
                'format'             => 'html',
                'body'               => $mail['body'],
                'queue'              => $queued ? 'wait' : false,
            ));

            // A mail that failed told nobody: the row waits for the general
            // job's pass or the product's next announcement, unless a device
            // or WhatsApp message told the visitor already.
            if (!$told && pg_stock_notify_mail_unsent($went, function_exists('pg_mail_last_error_permanent') && pg_mail_last_error_permanent())) {
                pg_stock_notify_unclaim($row_id);
                unset($mailed[strtolower($to)]);

                // Its number was told nothing either: a later row with the
                // same number is not passed over as told in this pass.
                if ($phone !== '') {
                    unset($mailed[$phone]);
                }

                return 0;
            }

            $told = true;

            return 1;
        }, function () use ($row_id) {
            pg_stock_notify_unclaim($row_id);
        });
    }

    return array('rows' => count($rows), 'sent' => $sent);
}


/**
 * The products the general job's pass sends for: those with waiting rows
 * that the catalog shows and that are in stock now, or untracked
 * (pg_stock_notify_product_back()), the oldest request first. An event's
 * waiting list is never read. Pure.
 *
 * @param int $limit products at most
 * @return string
 */
function pg_stock_notify_pass_products_sql($limit)
{
    return "SELECT stock_notify.product_id
        FROM stock_notify
        INNER JOIN products ON products.id = stock_notify.product_id
        WHERE (stock_notify.product_id > 0) AND (stock_notify.sent_at = 0)" . pg_stock_notify_product_only_sql() . "
            AND (products.enabled = '1')
            AND ((products.inventory <> '1') OR (" . pg_stock_web_sql('products', 'public') . " > 0))
        GROUP BY stock_notify.product_id
        ORDER BY MIN(stock_notify.id)
        LIMIT " . max(1, (int) $limit);
}

/**
 * The pass over the products: each one is read again first and skipped when
 * it sold out since the list was read; the rows of one run stop at $budget.
 * Pure but for the two callbacks.
 *
 * @param array    $product_ids
 * @param int      $budget rows at most
 * @param callable $read   function ($product_id): array|null, the product row
 * @param callable $send   function ($product_id, $product, $limit): array rows, sent
 * @return array rows, sent
 */
function pg_stock_notify_pass_run(array $product_ids, $budget, callable $read, callable $send)
{
    $left = (int) $budget;
    $total = array('rows' => 0, 'sent' => 0);

    foreach ($product_ids as $product_id) {
        if ($left <= 0) {
            break;
        }

        $product = $read((int) $product_id);

        if (!pg_stock_notify_product_back($product)) {
            continue;
        }

        $result = $send((int) $product_id, $product, $left);
        $rows = min($left, max(0, (int) $result['rows']));
        $left -= $rows;
        $total['rows'] += $rows;
        $total['sent'] += max(0, (int) $result['sent']);
    }

    return $total;
}

/**
 * The general job's pass: the rows still waiting on products that are back
 * (past an announcement's limit, or put back when their mail failed) go to
 * the mail queue, PG_STOCK_NOTIFY_SEND_QUEUED rows a run at most. Each row
 * is claimed before it is sent, as in pg_stock_notify_send_rows(), so a sale
 * announced meanwhile never mails it twice.
 *
 * While maintenance mode holds the pass waits; the first one after it also
 * mails the event dates freed meanwhile (pg_stock_notify_event_held_run()).
 *
 * @return int the notices handed on
 */
function pg_stock_notify_send_waiting()
{
    if (pg_cron_waits('stock_notify')) {
        return 0;
    }

    $held = pg_stock_notify_event_held_run();

    if (!pg_stock_notify_ready()) {
        return $held;
    }

    $plan = pg_stock_notify_send_plan('job', true);

    // A failed query throws here, so a row it broke off is put back to
    // waiting (pg_stock_notify_guarded()) and the rest of the job runs,
    // instead of the process ending with the row claimed.
    $throws = pg_error_throws();
    pg_error_throws(true);

    try {
        $product_ids = db_values(pg_stock_notify_pass_products_sql($plan['limit']));

        if (!is_array($product_ids) || !$product_ids) {
            return $held;
        }

        $result = pg_stock_notify_pass_run(
            $product_ids,
            $plan['limit'],
            'pg_stock_notify_send_product',
            function ($product_id, $product, $limit) use ($plan) {
                return pg_stock_notify_send_rows($product_id, $product, $plan['queue'], $limit);
            }
        );

        return $held + $result['sent'];
    } catch (Throwable $error) {
        error_log('Pinegrap back-in-stock pass: ' . $error->getMessage());

        return $held;
    } finally {
        pg_error_throws($throws);
    }
}

/**
 * The event dates kept while maintenance mode held their waiting list, read
 * from config_text stock_notify_event_held. Pure.
 *
 * @param string $raw JSON list of [calendar_event_id, recurrence_number]
 * @return array list of array(int, int), each date once
 */
function pg_stock_notify_event_held_read($raw)
{
    $read = json_decode((string) $raw, true);
    $dates = array();

    foreach (is_array($read) ? $read : array() as $date) {
        if (!is_array($date) || !isset($date[0]) || !is_scalar($date[0]) || ((int) $date[0] <= 0)) {
            continue;
        }

        $pair = array((int) $date[0], max(0, (int) (is_scalar($date[1] ?? null) ? $date[1] : 0)));
        $dates[$pair[0] . ':' . $pair[1]] = $pair;
    }

    return array_slice(array_values($dates), 0, PG_STOCK_NOTIFY_EVENT_HELD);
}

/**
 * The kept list with more dates added, PG_STOCK_NOTIFY_EVENT_HELD at most.
 * Pure.
 *
 * @param string $raw   the kept list
 * @param array  $dates list of array(calendar_event_id, recurrence_number)
 * @return string JSON
 */
function pg_stock_notify_event_held_add($raw, array $dates)
{
    return (string) json_encode(pg_stock_notify_event_held_read(json_encode(array_merge(pg_stock_notify_event_held_read($raw), array_values($dates)))));
}

/**
 * The kept list as stored now: read past pg_config_text()'s cache, since
 * another request may have changed it.
 *
 * @return string
 */
function pg_stock_notify_event_held_raw()
{
    return pg_schema_has('config_text') ? (string) db_value("SELECT value FROM config_text WHERE name = 'stock_notify_event_held'") : '';
}

/**
 * Keeps the event dates freed while maintenance mode holds, so their waiting
 * list is mailed once it ends. Written only over the value read, so two
 * requests at once never drop each other's dates; a few tries.
 *
 * @param array $dates list of array(calendar_event_id, recurrence_number)
 * @return bool
 */
function pg_stock_notify_event_hold(array $dates)
{
    for ($try = 0; $try < 3; $try++) {
        $raw = pg_stock_notify_event_held_raw();

        if (pg_config_text_claim('stock_notify_event_held', $raw, pg_stock_notify_event_held_add($raw, $dates))) {
            return true;
        }
    }

    return false;
}

/**
 * Mails the waiting lists of the event dates kept during maintenance mode
 * (pg_stock_notify_event_hold()). The list is emptied before anything is
 * sent, over the value read, so of two runs one sends; a date whose place is
 * taken again sends nothing (pg_stock_notify_event_send()).
 *
 * @return int the mails handed on
 */
function pg_stock_notify_event_held_run()
{
    $raw = pg_stock_notify_event_held_raw();
    $dates = pg_stock_notify_event_held_read($raw);

    if (!$dates || !pg_config_text_claim('stock_notify_event_held', $raw, '[]')) {
        return 0;
    }

    return pg_stock_notify_event_freed($dates);
}

/**
 * The statement that removes the requests of a deleted account, product or
 * calendar event. A product's take the waiting list requests for it as a
 * kind of an event's ticket with them.
 *
 * @param string $column user_id, product_id or calendar_event_id
 * @param mixed  $id
 * @return string '' for anything else, so guest requests (user_id 0) are
 *                never touched
 */
function pg_stock_notify_forget_sql($column, $id)
{
    $id = is_scalar($id) ? (int) $id : 0;

    if (!in_array($column, array('user_id', 'product_id', 'calendar_event_id'), true) || ($id <= 0)) {
        return '';
    }

    return "DELETE FROM stock_notify WHERE " . $column . " = '" . $id . "'";
}

/**
 * The statement that removes the device waits (site_push_watch, kind 2) of
 * a deleted account's or product's requests; run before the requests go.
 * Pure.
 *
 * @param string $column user_id or product_id
 * @param mixed  $id
 * @return string '' for anything else
 */
function pg_stock_notify_forget_watch_sql($column, $id)
{
    if (pg_stock_notify_forget_sql($column, $id) === '') {
        return '';
    }

    return "DELETE w FROM site_push_watch AS w INNER JOIN stock_notify AS n ON (w.kind = '" . PG_SITE_PUSH_KIND_STOCK . "') AND (n.id = w.record_id) WHERE n." . $column . " = '" . (int) $id . "'";
}

/**
 * Runs the forget statements of an account or a product: the device waits
 * first, then the requests.
 *
 * @param string $column user_id or product_id
 * @param mixed  $id
 * @return void
 */
function pg_stock_notify_forget($column, $id)
{
    $delete = pg_stock_notify_forget_sql($column, $id);

    if (($delete === '') || !pg_stock_notify_ready()) {
        return;
    }

    // An event's rows exist only once 11.0.248 added the column.
    if (($column === 'calendar_event_id') && !pg_stock_notify_event_ready()) {
        return;
    }

    if (function_exists('pg_site_push_watch_ready') && pg_site_push_watch_ready()) {
        db(pg_stock_notify_forget_watch_sql($column, $id));
    }

    db($delete);
}

/**
 * Removes a deleted account's requests with the account (delete_users.php,
 * edit_user.php): MySQL 5.7 may hand the id to a new account after a
 * restart, which would get the old one's notices.
 *
 * @param mixed $user_id
 * @return void
 */
function pg_stock_notify_forget_user($user_id)
{
    // pg_stock_notify_forget_watch_sql() runs inside, before the requests go.
    pg_stock_notify_forget('user_id', $user_id);
}

/**
 * Removes the requests of a product deleted for good (pg_pb_delete_product()),
 * so a new product given the same id mails nobody who asked for the old one.
 *
 * @param mixed $product_id
 * @return void
 */
function pg_stock_notify_forget_product($product_id)
{
    // pg_stock_notify_forget_watch_sql() runs inside, before the requests go.
    pg_stock_notify_forget('product_id', $product_id);
}

/**
 * Removes the waiting list of a deleted calendar event (Edit Event's Delete,
 * the API, the Workspace), so an event given the same id after a MySQL 5.7
 * restart mails nobody who waited for the old one.
 *
 * @param mixed $calendar_event_id
 * @return void
 */
function pg_stock_notify_forget_event($calendar_event_id)
{
    pg_stock_notify_forget('calendar_event_id', $calendar_event_id);
}

/**
 * The trim's statements, one batch each: notices sent more than
 * PG_STOCK_NOTIFY_KEEP_SENT ago and requests that waited
 * PG_STOCK_NOTIFY_KEEP_WAITING.
 *
 * @param int $now
 * @param int $rows batch size
 * @return array
 */
function pg_stock_notify_trim_queries($now, $rows)
{
    $now = (int) $now;
    $rows = max(1, (int) $rows);

    return array(
        "DELETE FROM stock_notify WHERE (sent_at > 0) AND (sent_at < '" . ($now - PG_STOCK_NOTIFY_KEEP_SENT) . "') LIMIT " . $rows,
        "DELETE FROM stock_notify WHERE (sent_at = 0) AND (created_at < '" . ($now - PG_STOCK_NOTIFY_KEEP_WAITING) . "') LIMIT " . $rows,
    );
}

/**
 * The general job's daily trim (pg_stock_notify_trim_queries()). A tick
 * between passes reads one small file under data/temp.
 *
 * @return int the rows removed
 */
function pg_stock_notify_trim_daily()
{
    if (!pg_stock_notify_ready()) {
        return 0;
    }

    $path = PG_FUNCTIONS_DIR . '/data/temp/stock_notify_trimmed.txt';
    $last = is_file($path) ? (int) @file_get_contents($path) : 0;
    $now = time();

    if (($now - $last) < 86400) {
        return 0;
    }

    @file_put_contents($path, (string) $now, LOCK_EX);

    $removed = 0;

    foreach (pg_stock_notify_trim_queries($now, PG_STOCK_NOTIFY_TRIM_ROWS) as $delete) {
        for ($batch = 0; $batch < PG_STOCK_NOTIFY_TRIM_BATCHES; $batch++) {
            db($delete);
            $affected = max(0, (int) mysqli_affected_rows(db::$con));
            $removed += $affected;

            if ($affected < PG_STOCK_NOTIFY_TRIM_ROWS) {
                break;
            }
        }
    }

    return $removed;
}

/**
 * The condition that keeps an event's waiting list out of a read by product:
 * a request for one kind of ticket names the kind's product. '' before the
 * columns of 11.0.248 are there.
 *
 * @return string
 */
function pg_stock_notify_product_only_sql()
{
    return pg_stock_notify_event_ready() ? " AND (stock_notify.calendar_event_id = 0)" : '';
}

/**
 * The waiting rows of one product, or of one event's date, as a WHERE
 * clause on stock_notify. A product's rows name no event; an event's name it
 * and, on an event with several kinds of ticket, the kind asked for in
 * product_id (0 for any). So a product's notice never reads an event's
 * requests and an event's never reads a product's.
 *
 * @param string $kind       product or event
 * @param int    $id         the product's or the event's id
 * @param int    $recurrence the event's date (pg_stock_notify_event_date())
 * @return string '' for anything else
 */
function pg_stock_notify_waiting_where($kind, $id, $recurrence = 0)
{
    $id = is_scalar($id) ? (int) $id : 0;

    if ($id <= 0) {
        return '';
    }

    if ($kind === 'product') {
        return "(stock_notify.product_id = '" . $id . "') AND (stock_notify.sent_at = 0)" . pg_stock_notify_product_only_sql();
    }

    if ($kind === 'event') {
        return "(stock_notify.calendar_event_id = '" . $id . "')"
            . " AND (stock_notify.recurrence_number = '" . max(0, (int) $recurrence) . "') AND (stock_notify.sent_at = 0)";
    }

    return '';
}

/**
 * Whether the waiting list's columns of 2026.11.0 (11.0.248) are there.
 *
 * @return bool
 */
function pg_stock_notify_event_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = pg_stock_notify_ready()
            && pg_schema_has('stock_notify', 'calendar_event_id')
            && pg_schema_has('stock_notify', 'recurrence_number');
    }

    return $ready;
}

/**
 * Whether the waiting list is offered: it belongs to event tickets, so the
 * switch Tickets (pg_event_tickets_on()) and the calendars must be on.
 *
 * @return bool
 */
function pg_stock_notify_event_on()
{
    return defined('CALENDARS') && CALENDARS
        && function_exists('pg_event_tickets_on') && pg_event_tickets_on()
        && pg_stock_notify_event_ready();
}

/**
 * The date an event's places are counted on: its own occurrence for a
 * recurring event with separate spots, 0 otherwise (the rule of
 * get_calendar_event() and reserve_calendar_event.php). Pure.
 *
 * @param array $event      recurrence, separate_reservations
 * @param int   $recurrence the occurrence asked for
 * @return int
 */
function pg_stock_notify_event_date(array $event, $recurrence)
{
    if (((int) ($event['recurrence'] ?? 0) === 1) && ((int) ($event['separate_reservations'] ?? 0) === 1)) {
        return max(0, (int) $recurrence);
    }

    return 0;
}

/**
 * Whether a recurring event's dates share their places (separate
 * reservations off): its waiting rows are on date 0, which names no single
 * date. Pure.
 *
 * @param array $event recurrence, separate_reservations
 * @return bool
 */
function pg_stock_notify_event_shared(array $event)
{
    return ((int) ($event['recurrence'] ?? 0) === 1) && ((int) ($event['separate_reservations'] ?? 0) !== 1);
}

/**
 * The occurrence a freed place is read on: the date itself, but the last
 * date of the series (its stored repeat count) for a recurring event whose
 * dates share their places, since such a place can be taken on any date
 * until the series ends. Read on date 0, the first date, the list of a
 * series whose first date was over was never mailed. Pure.
 *
 * @param array $event recurrence, separate_reservations,
 *                     total_recurrence_number
 * @param int   $date  the date the places are counted on
 * @return int
 */
function pg_stock_notify_event_read_occurrence(array $event, $date)
{
    if (pg_stock_notify_event_shared($event)) {
        return max(0, (int) ($event['total_recurrence_number'] ?? 0));
    }

    return max(0, (int) $date);
}

/**
 * What an event's date is for the waiting list: none (it takes no
 * reservations, its product is gone or off, it has ended), closed (its sale
 * ended before its start), full (no place is left for a ticket of the kind
 * offered, pg_event_date_full(), while its product could be sold) or open
 * (a reservation can be made). A product out of stock is the product's own
 * notice, not a place: such a date is none. Pure.
 *
 * @param array|null $event get_calendar_event()'s row
 * @param int        $now
 * @return string none, closed, full or open
 */
function pg_stock_notify_event_state($event, $now)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_kinds.php');

    if (!is_array($event) || ((int) ($event['reservations'] ?? 0) !== 1)
        || ((string) ($event['product_id'] ?? '') === '') || ((int) ($event['product_enabled'] ?? 0) !== 1)
        || ((int) ($event['published'] ?? 1) !== 1)) {
        return 'none';
    }

    $end = strtotime((string) ($event['end_date_and_time'] ?? ''));

    if (($end === false) || ($end < (int) $now)) {
        return 'none';
    }

    if (((int) ($event['inventory'] ?? 0) === 1) && ((int) ($event['inventory_quantity'] ?? 0) <= 0) && ((int) ($event['backorder'] ?? 0) !== 1)) {
        return 'none';
    }

    if (pg_event_sale_closed($event['start_date_and_time'] ?? '', $event['reservations_close_minutes'] ?? 0, $now)) {
        return 'closed';
    }

    if (pg_event_date_full($event)) {
        return 'full';
    }

    return 'open';
}

/**
 * What a waiting list request comes to, in the order it is checked. Pure.
 *
 * @param bool   $ready   pg_stock_notify_event_on()
 * @param string $email   pg_stock_notify_email()
 * @param string $state   pg_stock_notify_event_state()
 * @param bool   $already the address, or the account, waits for this date
 * @param int    $waiting the requests the address waits on
 * @return string added, already, limit, open, closed, event, email, unavailable
 */
function pg_stock_notify_event_request_status($ready, $email, $state, $already, $waiting)
{
    if (!$ready) {
        return 'unavailable';
    }

    if ($email === '') {
        return 'email';
    }

    if (($state === 'open') || ($state === 'closed')) {
        return $state;
    }

    if ($state !== 'full') {
        return 'event';
    }

    if ($already) {
        return 'already';
    }

    if ((int) $waiting >= PG_STOCK_NOTIFY_PENDING_LIMIT) {
        return 'limit';
    }

    return 'added';
}

/**
 * The sentence the visitor reads for a waiting list answer.
 *
 * @param string $status pg_stock_notify_event_request_status()
 * @return string
 */
function pg_stock_notify_event_status_message($status)
{
    switch ($status) {
        case 'added':
            return lang('We will send you one e-mail when a place frees on this date. The place goes to whoever orders first.');
        case 'already':
            return lang('You are already on the waiting list for this date.');
        case 'open':
            return lang('There are places left on this date, so you can reserve now.');
        case 'closed':
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_kinds.php');

            return pg_event_sale_closed_text();
        case 'event':
            return lang('Sorry, this date cannot be reserved.');
        case 'email':
            return lang('Please enter a valid e-mail address.');
        case 'limit':
            return lang('You are already on many waiting lists. Please try again later.');
        case 'unavailable':
            return lang('The waiting list is not available on this site.');
    }

    return lang('Something went wrong. Please try again.');
}

/**
 * Keeps a request to be told when a place frees on an event's date. One
 * waiting request per address (or account) and date; the address's
 * requests for products and dates count together against
 * PG_STOCK_NOTIFY_PENDING_LIMIT.
 *
 * @param int    $event_id
 * @param int    $recurrence the occurrence asked for
 * @param string $email      the address typed; '' takes the signed-in
 *                           account's
 * @param int    $user_id    the signed-in account, 0 for a guest
 * @param int    $kind       the product of the kind of ticket waited for on
 *                           an event that sells several, 0 for any
 * @return string pg_stock_notify_event_request_status()
 */
function pg_stock_notify_event_request($event_id, $recurrence, $email, $user_id, $kind = 0)
{
    $event_id = (int) $event_id;
    $kind = max(0, (int) $kind);
    $user_id = max(0, (int) $user_id);

    if (!pg_stock_notify_event_on()) {
        return 'unavailable';
    }

    if (($email === '') && ($user_id > 0) && defined('USER_EMAIL_ADDRESS')) {
        $email = (string) USER_EMAIL_ADDRESS;
    }

    $email = pg_stock_notify_email($email);
    $state = 'none';
    $date = 0;
    $already = false;
    $waiting = 0;
    $turn = '';

    if (($email !== '') && ($event_id > 0)) {
        $event = get_calendar_event($event_id, max(0, (int) $recurrence));
        $state = pg_stock_notify_event_state($event ? $event : null, time());
        $date = is_array($event) ? pg_stock_notify_event_date($event, $recurrence) : 0;

        if (($kind > 0) && in_array($state, array('open', 'full'), true)) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_form.php');
            $rows = pg_event_ticket_form_on($event_id) ? pg_event_ticket_form_read($event, $recurrence) : array();
            $state = $rows ? ($rows[$kind]['state'] ?? 'none') : $state;
            $kind = $rows ? $kind : 0;
        }

        if ($state === 'full') {
            $turn = pg_stock_notify_turn($email);
            $already = db_value(
                "SELECT id FROM stock_notify
                WHERE " . pg_stock_notify_waiting_where('event', $event_id, $date) . " AND (product_id = '" . $kind . "')
                AND ((" . pg_email_address_sql('email_address', $email) . ")" . (($user_id > 0) ? " OR (user_id = '" . $user_id . "')" : '') . ")
                LIMIT 1") !== null;

            $waiting = (int) db_value("SELECT COUNT(*) FROM stock_notify WHERE (" . pg_email_address_sql('email_address', $email) . ") AND (sent_at = 0)");
        }
    }

    $status = pg_stock_notify_event_request_status(true, $email, $state, $already, $waiting);

    if ($status === 'added') {
        db("INSERT INTO stock_notify (product_id, calendar_event_id, recurrence_number, email_address, user_id, phone, created_at, sent_at)
            VALUES ('" . $kind . "', '" . $event_id . "', '" . $date . "', '" . e($email) . "', '" . $user_id . "', '', UNIX_TIMESTAMP(), 0)");
    }

    if ($turn !== '') {
        pg_turn_give($turn);
    }

    return $status;
}

/**
 * When a freed place is, as the event page words it: its start and its end
 * on the site's clock, never on the clock of whoever freed it. Shared places
 * were asked for on no single date: '', the mail names the event alone. Pure.
 *
 * @param array $event  get_calendar_event()
 * @param bool  $shared pg_stock_notify_event_shared()
 * @return string plain text
 */
function pg_stock_notify_event_when(array $event, $shared)
{
    return $shared ? '' : (string) ($event['date_and_time_range'] ?? '');
}

/**
 * An event date's address on the site, as the calendars link it. Pure.
 *
 * @param string $base_url   scheme, host and path of the site
 * @param string $page_name  the event page's name
 * @param int    $event_id
 * @param int    $occurrence the date's number, 0 the first
 * @return string '' without a page
 */
function pg_stock_notify_event_url($base_url, $page_name, $event_id, $occurrence)
{
    $page_name = trim((string) $page_name);

    if (($page_name === '') || ((int) $event_id <= 0)) {
        return '';
    }

    return rtrim((string) $base_url, '/') . '/' . encode_url_path($page_name) . '?id=' . (int) $event_id
        . (((int) $occurrence > 0) ? '&recurrence_number=' . (int) $occurrence : '');
}

/**
 * The name of the page that shows an event: the first designed page whose
 * calendar event widget holds one of its calendars, else the first page of
 * the legacy type that does. A page in the Recycle Bin or behind a sign-in
 * the reader may not have is passed over: whoever freed the place is not who
 * reads the mail.
 *
 * @param int $event_id
 * @return string '' for none
 */
function pg_stock_notify_event_page_name($event_id)
{
    $event_id = (int) $event_id;
    $open = function ($folder_id) {
        return !pg_page_is_draft($folder_id) && in_array(get_access_control_type($folder_id), array('public', 'guest', 'registration'), true);
    };

    foreach (pg_sw_widget_pages('calendar_event_view') as $page) {
        if ($open((int) $page['page_folder']) && pg_sw_calendar_event_page_allows((int) $page['page_id'], $event_id)) {
            return (string) $page['page_name'];
        }
    }

    $legacy = db_items(
        "SELECT DISTINCT page.page_id, page.page_name, page.page_folder
        FROM page
        INNER JOIN calendar_event_views_calendars_xref AS shown ON shown.page_id = page.page_id
        INNER JOIN calendar_events_calendars_xref AS held ON held.calendar_id = shown.calendar_id
        WHERE (page.page_type = 'calendar event view')
            AND (held.calendar_event_id = '" . $event_id . "')" . pg_designer_not_binned_sql('page.page_folder') . "
        ORDER BY page.page_id");
    $page = pg_sw_first_viewable_page(is_array($legacy) ? array_values($legacy) : array(), $open);

    return ($page === null) ? '' : (string) $page['page_name'];
}

/**
 * The mail of a freed place: its subject (text) and HTML body.
 *
 * @param string $name the event's name
 * @param string $when the date as the visitor reads it
 * @param string $url  the event page's address, or the site's, '' for none
 * @param bool   $page whether $url is the event's page
 * @return array subject, body
 */
function pg_stock_notify_event_mail($name, $when, $url, $page = false)
{
    $name = trim(preg_replace('/[\r\n]+/', ' ', (string) $name));
    $when = trim(preg_replace('/[\r\n]+/', ' ', (string) $when));
    $label = ($when !== '') ? $name . ' (' . $when . ')' : $name;

    $body = '<p>' . lang(array('string' => 'Good news: a place has freed for {var:1}, which you asked us about.', 'vars' => array('<strong>' . h($label) . '</strong>'))) . '</p>'
        . '<p>' . h(lang('No place is held for you: it goes to whoever orders first.')) . '</p>';

    if ((string) $url !== '') {
        $body .= '<p><a href="' . h($url) . '">' . h($page ? lang('View the event') : lang('Visit the site')) . '</a></p>';
    }

    $body .= '<p>' . h(lang('You asked to be told once, so we will not write about this date again.')) . '</p>';

    return array(
        'subject' => lang(array('string' => 'A place has freed for {var:1}', 'vars' => array($label))),
        'body'    => $body,
    );
}

/**
 * Mails everyone waiting for an event's date once a place is free there:
 * each row is claimed first (sent_at stamped by a conditional UPDATE) and
 * mailed only by the request that claimed it, so two frees at once mail a
 * request once. One address waiting on two rows (guest and account) gets
 * one mail. Queued while the general job runs, else a few in the request,
 * as a product's notice.
 *
 * @param int $event_id
 * @param int $date the date the places are counted on
 * @return int the mails handed on
 */
function pg_stock_notify_event_send($event_id, $date)
{
    $event_id = (int) $event_id;
    $date = max(0, (int) $date);

    if (($event_id <= 0) || !pg_stock_notify_event_ready()) {
        return 0;
    }

    $event = get_calendar_event($event_id, $date);
    $shared = is_array($event) && pg_stock_notify_event_shared($event);

    if ($shared) {
        $event = get_calendar_event($event_id, pg_stock_notify_event_read_occurrence($event, $date));
    }

    if (pg_stock_notify_event_state($event ? $event : null, time()) !== 'open') {
        return 0;
    }

    // A date removed from the series has its places back when its holders are
    // refunded, but it takes nobody: its requests wait on, for a date put back.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_changed.php');

    if (pg_calendar_event_date_gone_now($event_id, $date)) {
        return 0;
    }

    $queued = function_exists('pg_mail_job_alive') && pg_mail_job_alive();

    // On an event with several kinds of ticket, those who wait for a kind
    // that is still full wait on: four places for a family, not one.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_form.php');
    $kinds = pg_event_ticket_form_on($event_id) ? pg_event_ticket_form_read($event, $date) : array();
    $full = array_filter($kinds, function ($kind) {
        return $kind['state'] !== 'open';
    });

    $rows = db_items(
        "SELECT stock_notify.id, stock_notify.email_address, stock_notify.product_id, user.user_email
        FROM stock_notify
        LEFT JOIN user ON (stock_notify.user_id > 0) AND (user.user_id = stock_notify.user_id)
        WHERE " . pg_stock_notify_waiting_where('event', $event_id, $date) . ($full ? " AND (stock_notify.product_id NOT IN (" . implode(',', array_keys($full)) . "))" : '') . "
        ORDER BY stock_notify.id
        LIMIT " . ($queued ? PG_STOCK_NOTIFY_SEND_QUEUED : PG_STOCK_NOTIFY_SEND_INLINE));

    // The words and the date in the source language, whatever language the
    // request that freed the place speaks: the event is read again for it.
    $waited = array_unique(array_map('intval', array_column((array) $rows, 'product_id')));
    $mails = pg_stock_notify_in_source_language(function () use ($event_id, $date, $shared, $event, $kinds, $waited) {
        $named = $shared ? $event : get_calendar_event($event_id, $date);

        $site = URL_SCHEME . HOSTNAME_SETTING . PATH;
        // A series that shares its places is read on its last date.
        $occurrence = pg_stock_notify_event_read_occurrence((array) $event, $date);
        $url = ($shared && pg_calendar_event_date_gone_now($event_id, $occurrence)) ? '' : pg_stock_notify_event_url($site, pg_stock_notify_event_page_name($event_id), $event_id, $occurrence);

        $mails = array();

        foreach ($waited as $kind) {
            $mails[$kind] = pg_stock_notify_event_mail((isset($kinds[$kind]) ? $kinds[$kind]['title'] . ': ' : '') . $event['name'],
                pg_stock_notify_event_when((array) $named, $shared), ($url !== '') ? $url : $site, $url !== '');
        }

        return $mails;
    });
    $mailed = array();
    $sent = 0;

    foreach ($rows as $row) {
        if (pg_stock_notify_claim((int) $row['id']) !== 1) {
            continue;
        }

        $row_id = (int) $row['id'];
        $mail = $mails[(int) $row['product_id']];

        // A failure past the claim (the mail queue) puts the row back to
        // waiting; the failure goes on to the caller.
        $sent += pg_stock_notify_guarded(function (&$told) use ($row, $row_id, $mail, $queued, &$mailed) {
            $to = pg_stock_notify_email((string) $row['email_address']);

            if ($to === '') {
                $to = pg_stock_notify_email((string) $row['user_email']);
            }

            if (($to === '') || isset($mailed[strtolower($to)])) {
                return 0;
            }

            $mailed[strtolower($to)] = true;

            $went = email(array(
                'to'                 => $to,
                'from_name'          => ORGANIZATION_NAME,
                'from_email_address' => EMAIL_ADDRESS,
                'subject'            => $mail['subject'],
                'format'             => 'html',
                'body'               => $mail['body'],
                'queue'              => $queued ? 'wait' : false,
            ));

            // A mail that failed in the request told nobody: the row waits
            // for the next freed place.
            if (pg_stock_notify_mail_unsent($went, function_exists('pg_mail_last_error_permanent') && pg_mail_last_error_permanent())) {
                pg_stock_notify_unclaim($row_id);
                unset($mailed[strtolower($to)]);

                return 0;
            }

            $told = true;

            return 1;
        }, function () use ($row_id) {
            pg_stock_notify_unclaim($row_id);
        });
    }

    return $sent;
}

/**
 * Claims one waiting row: stamps sent_at only while it is 0, so of two
 * senders at once one gets the row.
 *
 * @param int $row_id
 * @return int 1 when this call claimed it
 */
function pg_stock_notify_claim($row_id)
{
    db("UPDATE stock_notify SET sent_at = UNIX_TIMESTAMP() WHERE (id = '" . (int) $row_id . "') AND (sent_at = 0)");

    return (int) mysqli_affected_rows(db::$con);
}

/**
 * Puts a claimed row back to waiting: its mail could not go out, so the
 * next announcement tries it again. Only the sender that claimed it calls
 * this, so the row is still its own.
 *
 * @param int $row_id
 * @return void
 */
function pg_stock_notify_unclaim($row_id)
{
    db("UPDATE stock_notify SET sent_at = 0 WHERE (id = '" . (int) $row_id . "') AND (sent_at > 0)");
}

/**
 * Whether a claimed row's mail did not go out and may be tried again: email()
 * failed, sending in the request without the queue, and not for good (a
 * failure for good, such as no way to send at all, would only fail again).
 * Pure.
 *
 * @param bool $sent      email()'s answer
 * @param bool $permanent pg_mail_last_error_permanent()
 * @return bool
 */
function pg_stock_notify_mail_unsent($sent, $permanent)
{
    return !$sent && !$permanent;
}

/**
 * Runs the telling of one claimed row. When it fails part-way (the mail or
 * text queue, a device message could not be written), the row is put back
 * to waiting unless $tell had already told the visitor (set $told), and the
 * failure goes on to the caller. A put-back that fails too is dropped so the
 * first failure is the one reported. Pure but for the two callbacks.
 *
 * @param callable $tell     function (&$told): int, the notices handed on
 * @param callable $put_back function (): void, pg_stock_notify_unclaim()
 * @return int what $tell answers
 */
function pg_stock_notify_guarded(callable $tell, callable $put_back)
{
    $told = false;

    try {
        return (int) $tell($told);
    } catch (Throwable $error) {
        if (!$told) {
            try {
                $put_back();
            } catch (Throwable $ignored) {
                // The row stays claimed; the first failure is the one to log.
            }
        }

        throw $error;
    }
}

/**
 * Places have freed on these dates (a cancelled order gave them back, staff
 * raised the spots): those waiting are mailed. One indexed read for a date
 * nobody waits on. A failure is logged and swallowed: it may never break the
 * cancel or the save that freed them.
 *
 * @param array $dates list of array(calendar_event_id, recurrence_number)
 * @return int the mails handed on
 */
function pg_stock_notify_event_freed(array $dates)
{
    if (!$dates || !defined('DB_CONNECTED') || !pg_stock_notify_event_on()) {
        return 0;
    }

    $throws = pg_error_throws();
    pg_error_throws(true);
    $sent = 0;

    try {
        // While maintenance mode holds nobody is mailed and no row claimed:
        // the dates are kept for the general job's first pass after it.
        if (pg_cron_waits('stock_notify')) {
            pg_stock_notify_event_hold($dates);
            return 0;
        }

        foreach ($dates as $date) {
            $where = pg_stock_notify_waiting_where('event', (int) ($date[0] ?? 0), (int) ($date[1] ?? 0));

            if (($where !== '') && (db_value("SELECT id FROM stock_notify WHERE " . $where . " LIMIT 1") !== null)) {
                $sent += pg_stock_notify_event_send((int) $date[0], (int) $date[1]);
            }
        }
    } catch (Throwable $error) {
        error_log('Pinegrap event waiting list: ' . $error->getMessage());
    } finally {
        pg_error_throws($throws);
    }

    return $sent;
}

/**
 * The reserve page's line under a full date: "Tell me when a place frees",
 * an address field (the signed-in visitor's filled in) and a button, posted
 * to reserve_calendar_event.php with waiting_list=1.
 *
 * @param string $action   reserve_calendar_event.php's address
 * @param string $token    the CSRF field (get_token_field())
 * @param string $send_to  the page to come back to
 * @param int    $page_id
 * @param int    $event_id
 * @param int    $recurrence
 * @param string $email    the address to fill in, '' for none
 * @param array  $kinds    the kinds of ticket that are full on an event that
 *                         sells several: product id => name
 * @param int    $chosen   the kind chosen before the page was drawn afresh
 * @return string
 */
function pg_stock_notify_event_form_html($action, $token, $send_to, $page_id, $event_id, $recurrence, $email, array $kinds = array(), $chosen = 0)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_cache_forms.php');

    $field = 'pg-waiting-email-' . (int) $event_id . '-' . (int) $recurrence;
    $kind_html = '';

    foreach ($kinds as $kind => $title) {
        $kind_html .= '<option value="' . (int) $kind . '"' . (((int) $kind === (int) $chosen) ? ' selected' : '') . '>' . h($title) . '</option>';
    }

    if ($kinds) {
        $kind_html = '<select name="waiting_kind" aria-label="' . h(lang('Ticket')) . '" class="form-select w-auto" style="max-width:100%;min-width:0">' . $kind_html . '</select>';
    }

    return '<form action="' . h($action) . '" method="post"' . ($kinds ? ' id="pg-waiting-' . (int) $event_id . '"' : '') . ' class="pg-waiting-list d-flex flex-wrap align-items-center gap-2 mt-2"' . pg_form_values_mark('cart') . '>'
        . $token
        . '<input type="hidden" name="send_to" value="' . h($send_to) . '">'
        . '<input type="hidden" name="page_id" value="' . (int) $page_id . '">'
        . '<input type="hidden" name="calendar_event_id" value="' . (int) $event_id . '">'
        . '<input type="hidden" name="recurrence_number" value="' . (int) $recurrence . '">'
        . '<input type="hidden" name="waiting_list" value="1">'
        . '<input type="hidden" name="require_cookies" value="true">'
        . '<label for="' . $field . '" class="w-100">' . h(lang('Tell me when a place frees')) . '</label>'
        . $kind_html
        . '<input type="email" id="' . $field . '" name="email_address" value="' . h($email) . '" maxlength="100" required autocomplete="email" class="form-control w-auto">'
        . '<button type="submit" class="btn btn-outline-primary">' . h(lang('Tell me')) . '</button>'
        . '</form>';
}

/**
 * The waiting line for an event's date as a page draws it: '' unless the
 * shop and the waiting list are on and the date, or one of its kinds of
 * ticket, is full.
 *
 * @param array  $event      get_calendar_event()'s row
 * @param int    $recurrence the occurrence shown
 * @param int    $page_id    the page drawn
 * @param string $send_to    the page to come back to
 * @param array  $kinds      the kinds that are full: product id => name
 * @return string
 */
function pg_stock_notify_event_line(array $event, $recurrence, $page_id, $send_to, array $kinds = array())
{
    if (pg_shop_off() || !in_array(pg_stock_notify_event_state($event, time()), $kinds ? array('open', 'full') : array('full'), true) || !pg_stock_notify_event_on()) {
        return '';
    }

    // Beside a signed-in person's own address, what was typed on a kept page
    // that was sent before it had its values.
    $typed = array('email' => defined('USER_EMAIL_ADDRESS') ? (string) USER_EMAIL_ADDRESS : '', 'kind' => 0);
    $before = $_SESSION['software']['liveforms']['reserve_calendar_event'][(int) $event['id']] ?? null;

    if (isset($before['pg_again']['value'])) {
        $typed = array('email' => pg_stock_notify_typed_email('reserve_calendar_event', (int) $event['id']), 'kind' => (int) ($before['waiting_kind']['value'] ?? 0));
    }

    // The hidden form of the notice's "Stop waiting" button.
    $stop = pg_stock_notify_withdraw_form_once('event', OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/stock_notify.php', $send_to, (int) $event['id']);

    return pg_stock_notify_event_form_html(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/reserve_calendar_event.php',
        get_token_field(), $send_to, $page_id, (int) $event['id'], $recurrence,
        $typed['email'], $kinds, $typed['kind'])
        . $stop;
}

/**
 * The start of an event's date as get_calendar_event() writes it (the
 * site's zone), '' when the event or the date is gone, or when the event's
 * dates share their places.
 *
 * @param int $event_id
 * @param int $date
 * @return string
 */
function pg_stock_notify_event_start($event_id, $date)
{
    $event = ((int) $event_id > 0) ? get_calendar_event((int) $event_id, max(0, (int) $date)) : false;

    // A series sharing its places was asked for on no single date.
    return (is_array($event) && !pg_stock_notify_event_shared($event)) ? (string) $event['start_date_and_time'] : '';
}

/**
 * The personal data export's waiting list rows: each event row gets
 * event_date, its date's start, read once per event and date; a product's
 * row is left as it is. Pure but for $start.
 *
 * @param array    $rows  stock_notify rows (calendar_event_id,
 *                        recurrence_number)
 * @param callable $start (event id, date) => the start, '' for none
 * @return array
 */
function pg_stock_notify_export_event_dates(array $rows, $start)
{
    $seen = array();

    foreach ($rows as $index => $row) {
        $event_id = (int) ($row['calendar_event_id'] ?? 0);

        if ($event_id <= 0) {
            continue;
        }

        $key = $event_id . ':' . (int) ($row['recurrence_number'] ?? 0);

        if (!isset($seen[$key])) {
            $seen[$key] = (string) call_user_func($start, $event_id, (int) ($row['recurrence_number'] ?? 0));
        }

        $rows[$index]['event_date'] = $seen[$key];
    }

    return $rows;
}

/**
 * Which waiting rows a withdraw removes: the rows of the address typed, since
 * a request is kept without proof of the address and taking one back asks
 * for no more, the rows of the mobile number typed, and, signed in, the
 * account's rows too, whatever address they were made with. Those are the
 * rows that answer a request "already", so a request made as a guest before
 * signing in, or with the same number beside another address, is taken back
 * as well. Only waiting rows (sent_at 0) of that product, or of that
 * event's date, are taken: a sent row is never touched. Whether a row was
 * there changes nothing in the answer. Pure.
 *
 * @param bool   $ready   the table (and, for an event, its columns) is there
 * @param string $kind    product or event
 * @param int    $id      the product's or the event's id
 * @param int    $date    the event's date (pg_stock_notify_event_date())
 * @param string $email   pg_stock_notify_email() of the address typed (signed
 *                        in with none typed, the account's)
 * @param int    $user_id the signed-in account, 0 for a guest
 * @param array  $rows    candidate stock_notify rows (id, product_id,
 *                        calendar_event_id, recurrence_number,
 *                        email_address, user_id, sent_at, phone)
 * @param string $phone   pg_stock_notify_phone_kept() of the number typed,
 *                        '' for none
 * @return array status (withdrawn, email, unavailable), ids (to delete)
 */
function pg_stock_notify_withdraw_status($ready, $kind, $id, $date, $email, $user_id, array $rows, $phone = '')
{
    $user_id = max(0, (int) $user_id);
    $email = (string) $email;
    $phone = (string) $phone;

    if (!$ready) {
        return array('status' => 'unavailable', 'ids' => array());
    }

    if (($user_id === 0) && ($email === '')) {
        return array('status' => 'email', 'ids' => array());
    }

    $id = (int) $id;
    $ids = array();

    foreach ($rows as $row) {
        if (!is_array($row) || ((int) ($row['sent_at'] ?? 1) !== 0) || ($id <= 0)) {
            continue;
        }

        if ($kind === 'product') {
            $same = ((int) ($row['product_id'] ?? 0) === $id) && ((int) ($row['calendar_event_id'] ?? 0) === 0);
        } elseif ($kind === 'event') {
            $same = ((int) ($row['calendar_event_id'] ?? 0) === $id)
                && ((int) ($row['recurrence_number'] ?? 0) === max(0, (int) $date));
        } else {
            $same = false;
        }

        $owner = (($user_id > 0) && ((int) ($row['user_id'] ?? 0) === $user_id))
            || (($email !== '') && (strcasecmp((string) ($row['email_address'] ?? ''), $email) === 0))
            || (($phone !== '') && ((string) ($row['phone'] ?? '') === $phone));

        if ($same && $owner && ((int) ($row['id'] ?? 0) > 0)) {
            $ids[] = (int) $row['id'];
        }
    }

    return array('status' => 'withdrawn', 'ids' => $ids);
}

/**
 * The sentence of a withdraw, the same whether a row was there or not.
 *
 * @param string $kind product or event
 * @return string
 */
function pg_stock_notify_withdraw_message($kind)
{
    return ($kind === 'event')
        ? lang('You will get no message about this date.')
        : lang('You will get no message about this product.');
}

/**
 * Takes back a waiting request for a product or an event's date
 * (stock_notify.php, withdraw=1).
 *
 * @param string $kind       product or event
 * @param int    $id         the product's or the event's id
 * @param int    $recurrence the event's occurrence asked for
 * @param string $email      the address typed; '' takes the signed-in
 *                           account's, as a request does
 * @param int    $user_id    the signed-in account, 0 for a guest
 * @param string $phone      the mobile number typed, '' for none: its
 *                           requests for the product go too
 * @return string withdrawn, email, unavailable
 */
function pg_stock_notify_withdraw($kind, $id, $recurrence, $email, $user_id, $phone = '')
{
    $id = (int) $id;
    $user_id = max(0, (int) $user_id);
    $phone = ($kind === 'product') ? pg_stock_notify_phone_kept($phone) : '';

    if (((string) $email === '') && ($user_id > 0) && defined('USER_EMAIL_ADDRESS')) {
        $email = (string) USER_EMAIL_ADDRESS;
    }

    $email = pg_stock_notify_email($email);
    $ready = ($kind === 'event') ? pg_stock_notify_event_ready() : pg_stock_notify_ready();
    $date = 0;
    $rows = array();

    if ($ready && ($id > 0) && (($user_id > 0) || ($email !== ''))) {
        if ($kind === 'event') {
            $event = get_calendar_event($id, max(0, (int) $recurrence));
            $date = is_array($event) ? pg_stock_notify_event_date($event, $recurrence) : 0;
        }

        $where = pg_stock_notify_waiting_where($kind, $id, $date);

        if ($where !== '') {
            $rows = db_items(
                "SELECT id, product_id, " . (($kind === 'event') ? 'calendar_event_id, recurrence_number' : "0 AS calendar_event_id, 0 AS recurrence_number") . ", email_address, user_id, sent_at, phone
                FROM stock_notify
                WHERE " . $where . "
                AND (" . implode(' OR ', array_filter(array(
                    ($user_id > 0) ? "(user_id = '" . $user_id . "')" : '',
                    ($email !== '') ? "(" . pg_email_address_sql('email_address', $email) . ")" : '',
                    ($phone !== '') ? "(phone = '" . e($phone) . "')" : '',
                ))) . ")");
        }
    }

    $result = pg_stock_notify_withdraw_status($ready, $kind, $id, $date, $email, $user_id, is_array($rows) ? $rows : array(), $phone);

    if ($result['ids']) {
        $list = implode(', ', array_map('intval', $result['ids']));

        // The row's device waits go first; a row the sender claimed meanwhile
        // (sent_at no longer 0) is left as it is.
        if (function_exists('pg_site_push_watch_ready') && pg_site_push_watch_ready()) {
            db("DELETE w FROM site_push_watch AS w INNER JOIN stock_notify AS n ON (w.kind = '" . PG_SITE_PUSH_KIND_STOCK . "') AND (n.id = w.record_id)
                WHERE n.id IN (" . $list . ") AND (n.sent_at = 0)");
        }

        db("DELETE FROM stock_notify WHERE id IN (" . $list . ") AND (sent_at = 0)");
    }

    return $result['status'];
}

/**
 * Remembers in the session what a notice's "Stop waiting" button takes
 * back: the request the visitor has just made, or found waiting. The page
 * that shows the notice prints the hidden form from it
 * (pg_stock_notify_withdraw_form_html()).
 *
 * @param string $kind       product or event
 * @param int    $id
 * @param int    $recurrence the event's occurrence, 0 for a product
 * @param string $email      the address typed
 * @param string $phone      the mobile number typed, '' for none
 * @return void
 */
function pg_stock_notify_withdraw_offer($kind, $id, $recurrence, $email, $phone = '')
{
    $_SESSION['software']['stock_notify_stop'] = array(
        'kind'       => ($kind === 'event') ? 'event' : 'product',
        'id'         => (int) $id,
        'recurrence' => max(0, (int) $recurrence),
        'email'      => pg_stock_notify_email($email),
        'phone'      => ($kind === 'event') ? '' : pg_stock_notify_phone_kept($phone),
    );
}

/**
 * The request the session offers to take back, null for none.
 *
 * @return array|null kind, id, recurrence, email
 */
function pg_stock_notify_withdraw_offered()
{
    $offer = $_SESSION['software']['stock_notify_stop'] ?? null;

    return is_array($offer) ? $offer : null;
}

/**
 * Forgets the offer once the request is taken back.
 *
 * @return void
 */
function pg_stock_notify_withdraw_forget()
{
    unset($_SESSION['software']['stock_notify_stop']);
}

/**
 * The hidden form a notice's "Stop waiting" button posts. It sits outside
 * the page's own forms (a notice may be drawn inside the add-to-cart form);
 * the button names it with form="". Pure.
 *
 * @param string     $action  stock_notify.php's address
 * @param string     $token   the CSRF field (get_token_field())
 * @param string     $send_to the page to come back to
 * @param array|null $offer   pg_stock_notify_withdraw_offered()
 * @return string '' without an offer
 */
function pg_stock_notify_withdraw_form_html($action, $token, $send_to, $offer)
{
    if (!is_array($offer) || ((int) ($offer['id'] ?? 0) <= 0)) {
        return '';
    }

    $event = (($offer['kind'] ?? '') === 'event');

    return '<form id="' . PG_STOCK_NOTIFY_STOP_FORM . '" action="' . h($action) . '" method="post" class="d-none">'
        . $token
        . '<input type="hidden" name="withdraw" value="1">'
        . '<input type="hidden" name="product_id" value="' . ($event ? 0 : (int) $offer['id']) . '">'
        . ($event
            ? '<input type="hidden" name="calendar_event_id" value="' . (int) $offer['id'] . '">'
                . '<input type="hidden" name="recurrence_number" value="' . max(0, (int) ($offer['recurrence'] ?? 0)) . '">'
            : '')
        . '<input type="hidden" name="email_address" value="' . h((string) ($offer['email'] ?? '')) . '">'
        . (((string) ($offer['phone'] ?? '') !== '') ? '<input type="hidden" name="phone" value="' . h(pg_sms_dial((string) $offer['phone'])) . '">' : '')
        . '<input type="hidden" name="send_to" value="' . h($send_to) . '">'
        . '</form>';
}

/**
 * The "Stop waiting" button a notice carries beside its sentence. Pure.
 *
 * @return string
 */
function pg_stock_notify_withdraw_button_html()
{
    return '<button type="submit" form="' . PG_STOCK_NOTIFY_STOP_FORM . '" class="btn btn-link btn-sm p-0 ms-1 align-baseline">'
        . h(lang('Stop waiting')) . '</button>';
}

/**
 * The hidden stop form for a page drawing the request's own controls, once
 * per page and only while the session offers a request of that kind.
 *
 * @param string $kind    product or event
 * @param string $action  stock_notify.php's address
 * @param string $send_to the page to come back to
 * @param int    $id      only for this product or event, 0 for any
 * @return string
 */
function pg_stock_notify_withdraw_form_once($kind, $action, $send_to, $id = 0)
{
    static $printed = false;
    $offer = pg_stock_notify_withdraw_offered();

    if ($printed || !$offer || (($offer['kind'] ?? '') !== $kind)
        || (((int) $id > 0) && ((int) ($offer['id'] ?? 0) !== (int) $id))) {
        return '';
    }

    $html = pg_stock_notify_withdraw_form_html($action, get_token_field(), $send_to, $offer);
    $printed = ($html !== '');

    return $html;
}

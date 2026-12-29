<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The text messages the shop sends on its own: an order received, shipped,
 * delivered, the back-in-stock notice a customer asked for, and the ERP
 * module's overdue receivable reminder.
 *
 * Each event has a switch and a template on the Communication settings' SMS
 * Messages card. They are kept in connect_apps under 'sms_templates', beside
 * the provider accounts but not in one of them, so changing or removing the
 * provider keeps the texts. An empty template is the built-in text, in the
 * site's language when the message is queued.
 *
 * Every event is off until an operator switches it on: each message is paid
 * for, so turning SMS on for the test message does not start texting every
 * customer. A message is only queued (pg_sms_enqueue()), with a reference per
 * order and event, so the same event saved twice is texted once while its
 * queue row is kept. These are transactional messages: no promotion goes in
 * them, which the card says. The same card holds the marketing messages'
 * sender identity and type label (options.marketing), which pg_sms_check()
 * appends to a marketing message and to no other kind.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * The events that send a message, in the order the card lists them.
 *
 * @return array event => kind (pg_sms_kinds()), label, text (the built-in
 *               template), fields (the ^^name^^ fields it may use), note
 *               (optional: what switching it on changes), erp (optional:
 *               only offered while the ERP module is on), booking
 *               (optional: only offered once the booking tables exist),
 *               shop (optional: only offered while the shop is on)
 */
function pg_sms_message_events()
{
    return array(
        'order_received' => array(
            'kind'   => 'order',
            'shop'   => true,
            'label'  => lang('Order received'),
            'text'   => lang('^^store^^: Your order ^^order_number^^ has been received. Total: ^^total^^.'),
            'fields' => array('store', 'name', 'order_number', 'total'),
        ),
        'order_shipped' => array(
            'kind'   => 'shipping',
            'shop'   => true,
            'label'  => lang('Order shipped'),
            'text'   => lang('^^store^^: Your order ^^order_number^^ has been shipped. ^^carrier^^ ^^tracking_number^^ ^^tracking_url^^'),
            'fields' => array('store', 'name', 'order_number', 'carrier', 'tracking_number', 'tracking_url'),
        ),
        'order_delivered' => array(
            'kind'   => 'shipping',
            'shop'   => true,
            'label'  => lang('Order delivered'),
            'text'   => lang('^^store^^: Your order ^^order_number^^ has been delivered.'),
            'fields' => array('store', 'name', 'order_number'),
        ),
        // Sent once, to the number the customer gave when asking for this
        // product: an informational message, so it names the product and
        // nothing else.
        'stock_back' => array(
            'kind'   => 'stock',
            'shop'   => true,
            'label'  => lang('Product back in stock'),
            'text'   => lang('^^store^^: ^^product^^, which you asked us about, is back in stock. ^^url^^'),
            'fields' => array('store', 'product', 'url'),
        ),
        // The one-time code a cash-on-delivery order is confirmed with
        // (includes/fn/sms_codes.php): sent before the order exists, so it
        // has no order number.
        'cod_code' => array(
            'kind'   => 'otp',
            'shop'   => true,
            'label'  => lang('Cash-on-delivery confirmation code'),
            'text'   => lang('^^store^^: Your code to confirm your cash-on-delivery order is ^^code^^. Do not share it with anyone.'),
            'fields' => array('store', 'code'),
            'note'   => lang('While this is on, an order with goods paid by offline payment (not one put on account) is placed only with the code texted to its billing phone number, which must be a mobile number.')
                . ' ' . lang('While it is on, unpaid offline payment orders with goods count as cash on delivery: they stay in "To ship" and Geliver collects them on delivery. An order without goods (a download, a membership, an event ticket) waits for a bank transfer.'),
        ),
        // A member's sign-in code, asked for at the second step in place of
        // the authenticator app's code.
        'signin_code' => array(
            'kind'   => 'otp',
            'label'  => lang('Sign-in code'),
            'text'   => lang('^^store^^: Your sign-in code is ^^code^^. Do not share it with anyone.'),
            'fields' => array('store', 'code'),
            'note'   => lang('While this is on, a member account (User role) with two-step verification may ask for a code to its contact\'s mobile phone number instead of the code from its app. Staff accounts are never offered it.'),
        ),
        // Sent with the overdue receivables digest (includes/erp/notify.php):
        // one per account at each of its two notices. A reminder of a debt,
        // so it carries the total and nothing to sell.
        'erp_overdue' => array(
            'kind'   => 'reminder',
            'label'  => lang('Overdue receivable reminder'),
            'text'   => lang('^^store^^: ^^count^^ document(s) of ^^account^^ are past their due date. Total due: ^^total^^. If you have already paid, please disregard this message.'),
            'fields' => array('store', 'account', 'count', 'total'),
            'note'   => lang('Sent with the overdue receivable reminders of the ERP module, once per account at each of the two notices, to the account\'s phone number or else its contact\'s mobile phone number. An account set not to receive reminders is not texted.'),
            'erp'    => true,
        ),
        // A booking's customer (includes/fn/booking_messages.php), to the
        // phone number given with the booking: offered once the booking
        // tables are in place.
        'booking_confirmed' => array(
            'kind'    => 'booking',
            'label'   => lang('Booking confirmed'),
            'text'    => lang('^^store^^: Your booking for ^^service^^ on ^^date^^ at ^^time^^ is confirmed. ^^manage_url^^'),
            'fields'  => array('store', 'name', 'service', 'resource', 'date', 'time', 'zone', 'manage_url', 'contact'),
            'booking' => true,
        ),
        'booking_reminder' => array(
            'kind'    => 'booking',
            'label'   => lang('Booking reminder'),
            'text'    => lang('^^store^^: A reminder of your booking for ^^service^^ on ^^date^^ at ^^time^^. ^^manage_url^^'),
            'fields'  => array('store', 'name', 'service', 'resource', 'date', 'time', 'zone', 'manage_url', 'contact'),
            'note'    => lang('Sent before a confirmed booking starts, at the reminder hours of the booking settings.'),
            'booking' => true,
        ),
        'booking_rescheduled' => array(
            'kind'    => 'booking',
            'label'   => lang('Booking rescheduled'),
            'text'    => lang('^^store^^: Your booking for ^^service^^ has been moved to ^^date^^ at ^^time^^. ^^manage_url^^'),
            'fields'  => array('store', 'name', 'service', 'resource', 'date', 'time', 'zone', 'manage_url', 'contact'),
            'booking' => true,
        ),
        'booking_cancelled' => array(
            'kind'    => 'booking',
            'label'   => lang('Booking cancelled'),
            'text'    => lang('^^store^^: Your booking for ^^service^^ on ^^date^^ at ^^time^^ has been cancelled.'),
            'fields'  => array('store', 'name', 'service', 'date', 'time', 'zone', 'contact'),
            'booking' => true,
        ),
    );
}

/**
 * The longest template the card takes, in characters. Three SMS parts of
 * Turkish text; the fields filled in can make the message longer, up to
 * pg_sms_max_length().
 *
 * @return int
 */
function pg_sms_message_max_length()
{
    return 480;
}

/**
 * The ^^name^^ fields a template uses, in order of first use.
 *
 * @param string $template
 * @return string[]
 */
function pg_sms_message_template_fields($template)
{
    preg_match_all('/\^\^([A-Za-z0-9_]+)\^\^/', (string) $template, $matches);

    return array_values(array_unique($matches[1]));
}

/**
 * A template with its fields filled in. A field without a value (an unknown
 * one too) becomes nothing, and the spaces it leaves are closed up, so an
 * order shipped without a carrier's name does not leave a gap.
 *
 * @param string $template
 * @param array  $fields name => value
 * @return string
 */
function pg_sms_message_render($template, $fields)
{
    $text = preg_replace_callback('/\^\^([A-Za-z0-9_]+)\^\^/', function ($match) use ($fields) {
        if (!isset($fields[$match[1]]) || !is_scalar($fields[$match[1]])) {
            return '';
        }

        // A value is one line: a line break typed into a name stays out.
        return trim((string) preg_replace('/\s+/u', ' ', (string) $fields[$match[1]]));
    }, (string) $template);

    $text = preg_replace('/[ \t]{2,}/', ' ', (string) $text);
    $text = preg_replace('/[ \t]+(?=[.,;:!?)]|\n|$)/', '', (string) $text);

    return pg_sms_text($text);
}

/**
 * The stored switches and templates, every event present.
 *
 * @param array|null $options connect_apps options of 'sms_templates'
 * @return array event => on (bool), text ('' for the built-in one)
 */
function pg_sms_message_normalize($options)
{
    $stored = (is_array($options) && isset($options['events']) && is_array($options['events'])) ? $options['events'] : array();
    $events = array();

    foreach (array_keys(pg_sms_message_events()) as $event) {
        $row = (isset($stored[$event]) && is_array($stored[$event])) ? $stored[$event] : array();

        $events[$event] = array(
            'on'   => !empty($row['on']),
            'text' => (isset($row['text']) && is_string($row['text'])) ? $row['text'] : '',
        );
    }

    return $events;
}

/**
 * The site's switches and templates.
 *
 * @return array pg_sms_message_normalize()
 */
function pg_sms_message_settings()
{
    $app = (function_exists('pg_connect_schema_ready') && pg_connect_schema_ready()) ? pg_connect_app('sms_templates') : null;

    return pg_sms_message_normalize(is_array($app) ? $app['options'] : null);
}

/**
 * What a post of the SMS Messages card asks for; no database.
 *
 * @param array $post
 * @param array $before pg_sms_message_settings()
 * @return array|null events (pg_sms_message_normalize() shape), changed,
 *                    marks (field => sentence); null when the post has no
 *                    such card
 */
function pg_sms_message_settings_decide($post, $before)
{
    if (empty($post['sms_msg_card'])) {
        return null;
    }

    $definitions = pg_sms_message_events();
    $english = pg_sms_message_english_texts();
    $drawn = isset($post['sms_msg_language']) ? $post['sms_msg_language'] : '';
    $language = lang(array('info' => true));
    $events = array();
    $marks = array();

    foreach ($definitions as $event => $definition) {
        $text = pg_sms_text(pg_sms_post($post, 'sms_msg_' . $event . '_text'));

        $built_in = function ($code) use ($english, $event) {
            return pg_sms_text(pg_lang_wording($english[$event], $code));
        };
        $text = pg_built_in_text_posted($text, isset($before[$event]['text']) ? $before[$event]['text'] : '', $drawn, $built_in, $language);

        $events[$event] = array(
            'on'   => !empty($post['sms_msg_' . $event . '_on']),
            'text' => $text,
        );

        if (mb_strlen($text, 'UTF-8') > pg_sms_message_max_length()) {
            $marks['sms_msg_' . $event . '_text'] = lang(array('string' => 'The message is longer than {var:1} characters.', 'vars' => array(pg_sms_message_max_length())));
            continue;
        }

        $used = pg_sms_message_template_fields($text);
        $unknown = array_diff($used, $definition['fields']);

        if ($unknown) {
            $marks['sms_msg_' . $event . '_text'] = lang(array(
                'string' => 'Unknown field {var:1}. This message can use: {var:2}',
                'vars'   => array(h('^^' . reset($unknown) . '^^'), h(pg_sms_message_field_list($definition['fields'])))));

        // A code's message without the code would confirm nothing.
        } elseif (($text !== '') && in_array('code', $definition['fields'], true) && !in_array('code', $used, true)) {
            $marks['sms_msg_' . $event . '_text'] = lang(array('string' => 'The message must contain {var:1}.', 'vars' => array(h('^^code^^'))));
        }
    }

    // Strict: a loose comparison reads two numeric-looking texts ("0100" and
    // "100") as the same number. Both sides have the keys of
    // pg_sms_message_normalize() in the same order.
    return array(
        'events'  => $events,
        'changed' => ($events !== $before),
        'marks'   => $marks,
    );
}

/**
 * Fields written the way a template uses them.
 *
 * @param string[] $fields
 * @return string
 */
function pg_sms_message_field_list($fields)
{
    $list = array();

    foreach ($fields as $field) {
        $list[] = '^^' . $field . '^^';
    }

    return implode(' ', $list);
}

/**
 * Whether the card offers an event: an ERP event only while the module is on,
 * a booking event only once the booking tables are in place, an order,
 * shipping, stock or cash on delivery event only while the shop is on.
 *
 * @param array $definition pg_sms_message_events() row
 * @param bool  $erp_on     ERP_ENABLED
 * @param bool  $booking_on pg_booking_ready()
 * @param bool|null $shop_on null reads the site's switch
 * @return bool
 */
function pg_sms_message_event_shown($definition, $erp_on, $booking_on = false, $shop_on = null)
{
    return (empty($definition['erp']) || $erp_on)
        && (empty($definition['booking']) || $booking_on)
        && (empty($definition['shop']) || !pg_shop_off($shop_on));
}

/**
 * An event the card does not offer, carried in hidden fields: a save keeps
 * its switch and text for when the module is switched on again.
 *
 * @param string $event
 * @param array  $stored pg_sms_message_settings() row
 * @return string
 */
function pg_sms_message_event_hidden_fields($event, $stored)
{
    $name = 'sms_msg_' . $event . '_';
    $html = '';

    if (!empty($stored['on'])) {
        $html .= '<input type="hidden" name="' . h($name) . 'on" value="1"/>';
    }

    if (isset($stored['text']) && ((string) $stored['text'] !== '')) {
        $html .= '<input type="hidden" name="' . h($name) . 'text" value="' . h($stored['text']) . '"/>';
    }

    return $html;
}

/**
 * Checks the SMS Messages card before the Communication settings are
 * written: a refused template is marked, so nothing of the category is.
 *
 * @param array    $post
 * @param liveform $liveform
 * @return array|null what pg_sms_message_settings_save() writes
 */
function pg_sms_message_settings_check($post, $liveform)
{
    $decision = pg_sms_message_settings_decide($post, pg_sms_message_settings());

    if ($decision === null) {
        return null;
    }

    $marketing = pg_sms_marketing_settings_decide($post, pg_sms_marketing_settings());
    $decision['marketing'] = $marketing['marketing'];
    $decision['changed'] = $decision['changed'] || $marketing['changed'];
    $decision['marks'] += $marketing['marks'];

    foreach ($decision['marks'] as $field => $sentence) {
        $liveform->mark_error($field, $sentence);
    }

    if ($decision['changed'] && !$decision['marks'] && !pg_connect_schema_ready()) {
        $liveform->mark_error('sms_msg_order_received_on', lang('The database has not been upgraded yet. Run the software update first.'));
    }

    return $decision;
}

/**
 * Writes the switches and templates, only when they changed. Not secret, so
 * nothing is sealed and no encryption key is needed.
 *
 * @param array|null $decision pg_sms_message_settings_check()
 * @param int        $user_id
 */
function pg_sms_message_settings_save($decision, $user_id)
{
    if (!is_array($decision) || !$decision['changed'] || $decision['marks'] || !pg_connect_schema_ready()) {
        return;
    }

    $options = array('events' => $decision['events']);

    if (isset($decision['marketing'])) {
        $options['marketing'] = $decision['marketing'];
    }

    $options = e(json_encode($options));

    db("INSERT INTO connect_apps
        SET
            provider = 'sms_templates',
            options = '" . $options . "',
            enabled = 1,
            updated_user_id = '" . (int) $user_id . "',
            updated_timestamp = UNIX_TIMESTAMP()
        ON DUPLICATE KEY UPDATE
            options = VALUES(options),
            updated_user_id = VALUES(updated_user_id),
            updated_timestamp = VALUES(updated_timestamp)");
}

/**
 * The built-in texts in English, the words the language files are read by.
 *
 * @return array event => text
 */
function pg_sms_message_english_texts()
{
    return pg_tr_hold_language('en', function () {
        return array_map(function ($definition) {
            return $definition['text'];
        }, pg_sms_message_events());
    });
}

/**
 * The language the card is drawn in, posted with it: its boxes hold the
 * built-in texts of this language (pg_built_in_text_posted()).
 *
 * @return string
 */
function pg_sms_message_language_field()
{
    return '<input type="hidden" name="sms_msg_language" value="' . h(lang(array('info' => true))) . '"/>';
}

/**
 * The SMS Messages card's fields.
 *
 * @return string
 */
function pg_sms_message_settings_fields()
{
    $settings = pg_sms_message_settings();
    $english = pg_sms_message_english_texts();

    $html = '
                                        <input type="hidden" name="sms_msg_card" value="1"/>
                                        ' . pg_sms_message_language_field() . '
                                        <div class="col-12 form-text">' . lang('Sent to the order\'s billing phone number, for a product back in stock to the number the customer gave, or for an overdue receivable to the ERP account\'s phone number, if it is a mobile number and SMS is set up. These are informational messages: put no promotion, discount or campaign in them, or they need the recipient\'s consent to marketing messages. Leave a text empty to send the built-in one.') . '</div>';

    if (!pg_sms_ready()) {
        $html .= '
                                        <div class="col-12"><div class="alert theme-warning mb-0">' . lang('SMS is not set up: no message is sent until an SMS account is saved and switched on.') . '</div></div>';
    }

    $erp_on = defined('ERP_ENABLED') && ERP_ENABLED;
    $booking_on = function_exists('pg_booking_ready') && pg_booking_ready();

    foreach (pg_sms_message_events() as $event => $definition) {
        if (!pg_sms_message_event_shown($definition, $erp_on, $booking_on)) {
            $html .= '
                                        ' . pg_sms_message_event_hidden_fields($event, $settings[$event]);
            continue;
        }

        $name = 'sms_msg_' . $event . '_';
        $text = ($settings[$event]['text'] !== '') ? $settings[$event]['text'] : $definition['text'];

        $html .= '
                                        <div class="col-12">
                                            <div id="' . h($name) . 'on_cell"><div class="d-flex align-items-center gap-5">
                                                <input type="checkbox" class="pg-switch" name="' . h($name) . 'on" id="' . h($name) . 'on" data-pg-feedback-in="' . h($name) . 'on_cell" value="1"' . ($settings[$event]['on'] ? ' checked="checked"' : '') . '/>
                                                <label class="pg-text-2" for="' . h($name) . 'on" id="' . h($name) . 'label">' . h($definition['label']) . '</label>
                                            </div></div>
                                            <textarea name="' . h($name) . 'text" id="' . h($name) . 'text" aria-labelledby="' . h($name) . 'label" class="form-control mt-3" rows="2" maxlength="' . (int) pg_sms_message_max_length() . '">' . h($text) . '</textarea>
                                            <div class="form-text">' . lang(array('string' => 'Fields: {var:1}', 'vars' => array(h(pg_sms_message_field_list($definition['fields']))))) . '</div>
                                            ' . pg_built_in_text_note($settings[$event]['text'], $english[$event]) . (isset($definition['note']) ? '
                                            <div class="form-text">' . h($definition['note']) . '</div>' : '') . '
                                        </div>';
    }

    return $html . pg_sms_marketing_settings_fields();
}

/**
 * The marketing messages' fields on the SMS Messages card: the sender
 * identity and the type label every marketing message carries.
 *
 * @return string
 */
function pg_sms_marketing_settings_fields()
{
    $marketing = pg_sms_marketing_settings();
    $label = ($marketing['label'] !== '') ? $marketing['label'] : pg_sms_marketing_label_default();
    $note = pg_built_in_text_note($marketing['label'], pg_tr_hold_language('en', 'pg_sms_marketing_label_default'));

    // MERSİS is Turkey's trade registry number: elsewhere the box is there
    // only to read or clear a number kept already.
    $mersis = ((strtoupper(trim(pg_address_default_country())) === 'TR') || ($marketing['mersis'] !== '')) ? '
                                        <div class="col-12 md:col-6">
                                            <label class="form-label" for="sms_mkt_mersis">' . lang('MERSİS Number') . '</label>
                                            <input type="text" name="sms_mkt_mersis" id="sms_mkt_mersis" value="' . h($marketing['mersis']) . '" maxlength="20" inputmode="numeric" class="form-control"/>
                                            <div class="form-text">' . lang('16 digits.') . '</div>
                                        </div>' : '';

    return '
                                        <div class="col-12">
                                            <h6 class="fw-bold mb-1">' . lang('Marketing Messages') . '</h6>
                                            <div class="form-text">' . lang('Every marketing SMS ends with the sender identity and the type label below; in Turkey the İYS and BTK rules require both. A marketing SMS goes only to a number whose owner consented to marketing SMS on the site and refused it neither here nor, for a Turkish number, in İYS, and none goes while both identity fields are empty. Order, shipping, code and reminder messages never carry them.') . '</div>
                                        </div>
                                        <div class="col-12 md:col-6">
                                            <label class="form-label" for="sms_mkt_trade_name">' . lang('Trade Name') . '</label>
                                            <input type="text" name="sms_mkt_trade_name" id="sms_mkt_trade_name" value="' . h($marketing['trade_name']) . '" maxlength="120" class="form-control"/>
                                        </div>' . $mersis . '
                                        <div class="col-12">
                                            <label class="form-label" for="sms_mkt_label">' . lang('Type Label') . '</label>
                                            <input type="text" name="sms_mkt_label" id="sms_mkt_label" value="' . h($label) . '" maxlength="120" class="form-control"/>
                                            ' . (($note !== '') ? $note : '<div class="form-text">' . lang('Leave it unchanged to send the built-in label in the site\'s language.') . '</div>') . '
                                        </div>';
}

/**
 * One event's message with its fields filled in: the site's template, or the
 * built-in one while the template is empty. The built-in one is in the
 * reader's page language or the site's, never in the panel language of the
 * member of staff whose act sends it.
 *
 * @param string     $event    pg_sms_message_events()
 * @param array      $fields   name => value; store is added when missing;
 *                             built_in: values the built-in text takes in
 *                             place of these
 * @param array|null $settings pg_sms_message_settings(), read when null
 * @return string
 */
function pg_sms_message_text($event, $fields, $settings = null)
{
    $settings = is_array($settings) ? $settings : pg_sms_message_settings();
    $template = isset($settings[$event]) ? $settings[$event]['text'] : '';

    if ($template === '') {
        $template = pg_site_lang('pg_sms_message_events', true)[$event]['text'];
        $fields = ($fields['built_in'] ?? array()) + $fields;
    }

    $fields += array('store' => defined('ORGANIZATION_NAME') ? ORGANIZATION_NAME : '');

    return pg_sms_message_render($template, $fields);
}

/**
 * Queues one event's message. Quiet: an event switched off, SMS not set up or
 * a number that is not a mobile one sends nothing and stops nothing.
 *
 * @param string $event  pg_sms_message_events()
 * @param string $to     the phone number, with its country code where the
 *                       caller knows the customer's country
 * @param array  $fields name => value
 * @param string $reference
 * @param int    $until  the time after which the message says nothing any
 *                       more, such as the start of the booking it reminds of;
 *                       0 for none
 * @return bool whether a message is queued (or already was)
 */
function pg_sms_message_queue($event, $to, $fields, $reference, $until = 0)
{
    $definitions = pg_sms_message_events();

    if (!isset($definitions[$event]) || (trim((string) $to) === '')) {
        return false;
    }

    $settings = pg_sms_message_settings();

    if (!$settings[$event]['on'] || !pg_sms_ready()) {
        return false;
    }

    // News of an order, of stock or of a debt is no use days late: a queue
    // held up that long (the general job stopped) drops it instead.
    $queued = pg_sms_enqueue($to, pg_sms_message_text($event, $fields, $settings), $definitions[$event]['kind'], array(
        'reference'  => $reference,
        'expires_at' => ((int) $until > 0) ? min((int) $until, time() + 2 * 86400) : time() + 2 * 86400,
    ));

    return $queued['ok'];
}

/**
 * Whether the shop texts the customer of an order (pure): not for an order a
 * marketplace sold (orders.type 'marketplace'). The marketplace tells its own
 * buyer, and the phone on the order may be the marketplace's relay; the
 * cancellation e-mail stays away from it too
 * (pg_order_cancellation_mails_customer()).
 *
 * @param array $order a row with `type`
 * @return bool
 */
function pg_sms_order_texted($order)
{
    return !(isset($order['type']) && ((string) $order['type'] === 'marketplace'));
}

/**
 * The order's own fields and its customer's number; null for an order the
 * shop does not text (pg_sms_order_texted()). The fields, the shipped
 * address's among them, are written in the language the customer ordered in
 * (pg_order_mail_lang()): staff and the job send these messages too.
 *
 * @param int      $order_id
 * @param int      $ship_to_id the address that was shipped, 0 for none
 * @param string[] $numbers    its tracking numbers as stored
 * @return array|null phone (with its country code, '' when no text can go to
 *                    it), fields, language (a row for pg_order_mail_lang())
 */
function pg_sms_message_order($order_id, $ship_to_id = 0, $numbers = array())
{
    // id, status and order_date tell an order a move of the base currency has
    // not reached yet (pg_order_in_move()): its total is in the old base.
    $order = db_item(
        "SELECT id, status, order_date, order_number, billing_first_name, billing_phone_number, billing_country, total, type" . (pg_order_charged_ready() ? ", charged_currency" : "") . (pg_schema_has('orders', 'legal_acceptance') ? ", legal_acceptance" : "") . "
        FROM orders
        WHERE id = '" . (int) $order_id . "'");

    if (!$order || !pg_sms_order_texted($order)) {
        return null;
    }

    $language = array('legal_acceptance' => $order['legal_acceptance'] ?? null);

    $fields = pg_order_mail_lang($language, function () use ($order, $ship_to_id, $numbers) {
        $fields = pg_sms_order_fields($order, pg_order_money_parts(
            pg_order_amount_currency($order, BASE_CURRENCY_CODE),
            BASE_CURRENCY_CODE,
            BASE_CURRENCY_SYMBOL,
            pg_sms_order_symbols($order)));

        return $ship_to_id ? $fields + pg_sms_order_shipped_fields($ship_to_id, $numbers) : $fields;
    });

    return array(
        // Read here, where the billing country is known.
        'phone'    => pg_sms_dial(pg_sms_number((string) $order['billing_phone_number'], (string) $order['billing_country'])),
        'fields'   => $fields,
        'language' => $language,
    );
}

/**
 * The template fields an order fills in (pure). A market's order keeps its
 * total in the currency it was charged in, so the total is written with
 * that currency's symbol and suffix (pg_order_money_parts()), never with
 * the base symbol.
 *
 * @param array $order  order_number, billing_first_name, total
 * @param array $money  symbol, suffix, code from pg_order_money_parts()
 * @return array order_number, name, total
 */
function pg_sms_order_fields($order, $money)
{
    return array(
        'order_number' => (string) $order['order_number'],
        'name'         => (string) $order['billing_first_name'],
        // A plain space beside the sign ("12,50 €"): the no-break one would put
        // the message into the alphabet of 70 places a part instead of 160.
        'total'        => str_replace("\u{00A0}", ' ', pg_money_text(((int) $order['total']) / 100, (string) $money['symbol'], (string) $money['suffix'], $money['code'] ?? null)),
    );
}

/**
 * The store's currency symbols by code, read only for an order kept in
 * another currency than the base.
 *
 * @param array $order charged_currency
 * @return array code => symbol
 */
function pg_sms_order_symbols($order)
{
    $symbols = array();

    if (pg_order_amount_currency($order, BASE_CURRENCY_CODE) === pg_order_currency_code(BASE_CURRENCY_CODE)) {
        return $symbols;
    }

    foreach ((array) db_items("SELECT code, symbol FROM currencies") as $row) {
        $symbols[pg_order_currency_code($row['code'])] = (string) $row['symbol'];
    }

    return $symbols;
}

/**
 * Queues an order's message in the language its customer ordered in: the
 * built-in text is written in it, the site's own text stays as it was typed.
 *
 * @param string $event
 * @param array  $order     pg_sms_message_order()
 * @param string $reference
 * @return bool
 */
function pg_sms_order_message_queue($event, $order, $reference)
{
    return pg_order_mail_lang($order['language'], function () use ($event, $order, $reference) {
        return pg_sms_message_queue($event, $order['phone'], $order['fields'], $reference);
    });
}

/**
 * An order was placed: called by submit_order() once the order has its
 * number.
 *
 * @param int $order_id
 * @return bool
 */
function pg_sms_order_received($order_id)
{
    if (!pg_sms_message_settings()['order_received']['on']) {
        return false;
    }

    $order = pg_sms_message_order($order_id);

    return $order && pg_sms_order_message_queue('order_received', $order, 'order:' . (int) $order_id . ':received');
}

/**
 * An address of an order gained its tracking numbers: called by
 * update_order(), for the order screen, the Workspace and the external API
 * alike, unless the caller keeps the customer's notice back. A marketplace's
 * order is not texted: the marketplace tells its buyer.
 *
 * One message per address: a number added to it later is not texted again.
 *
 * @param int      $order_id
 * @param int      $ship_to_id
 * @param string[] $numbers the address's numbers as stored
 * @return bool
 */
function pg_sms_order_shipped($order_id, $ship_to_id, $numbers)
{
    if (!pg_sms_message_settings()['order_shipped']['on']) {
        return false;
    }

    $order = pg_sms_message_order($order_id, $ship_to_id, $numbers);

    return $order && pg_sms_order_message_queue('order_shipped', $order, 'order:' . (int) $order_id . ':shipped:' . (int) $ship_to_id);
}

/**
 * An address's goods arrived: called by pg_shipment_delivered() the one time
 * it announces the delivery, when the customer is to be told.
 *
 * @param int $order_id
 * @param int $ship_to_id
 * @return bool
 */
function pg_sms_order_delivered($order_id, $ship_to_id)
{
    if (!pg_sms_message_settings()['order_delivered']['on']) {
        return false;
    }

    $order = pg_sms_message_order($order_id);

    return $order && pg_sms_order_message_queue('order_delivered', $order, 'order:' . (int) $order_id . ':delivered:' . (int) $ship_to_id);
}

/**
 * The shipped message's carrier, tracking numbers and tracking link for an
 * address's numbers, shared by the text and the WhatsApp message. The link
 * and the carrier are those of the number handed over first.
 *
 * @param int      $ship_to_id
 * @param string[] $numbers the address's numbers as stored, a new one first
 * @return array carrier, tracking_number, tracking_url
 */
function pg_sms_order_shipped_fields($ship_to_id, $numbers)
{
    $method = pg_shipment_methods(array($ship_to_id))[(int) $ship_to_id] ?? '';
    $default = pg_shipping_default_carrier();
    $numbers = array_values(array_map('strtolower', array_map('strval', (array) $numbers)));
    $first = null;
    $first_place = null;
    $listed = array();

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipment_returned.php');

    foreach (pg_shipment_without_returned(pg_shipment_rows($ship_to_id)) as $row) {
        $place = array_search(strtolower((string) $row['number']), $numbers, true);

        if ($place !== false) {
            $view = pg_shipment_view($row, $method, $default);
            $listed[] = $view['number'];

            if (($first_place === null) || ($place < $first_place)) {
                $first = $view;
                $first_place = $place;
            }
        }
    }

    return array(
        'carrier'         => $first ? $first['carrier_name'] : '',
        'tracking_number' => implode(', ', $listed),
        'tracking_url'    => $first ? $first['url'] : '',
    );
}

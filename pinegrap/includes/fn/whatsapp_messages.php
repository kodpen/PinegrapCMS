<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The WhatsApp messages the shop sends on its own, beside the text messages
 * of includes/fn/sms_messages.php: an order received, shipped, delivered,
 * and the back-in-stock notice a customer asked for.
 *
 * WhatsApp takes only approved templates outside a customer's own 24 hours,
 * so each event names one of the account's approved templates
 * (whatsapp_templates) and, for each of its variables, which of the event's
 * values fills it. They are kept in connect_apps under 'whatsapp_messages'
 * (not secret, no schema), apart from the account so forgetting it keeps
 * them. Every event is off until an operator switches it on: each message is
 * paid for. A message is only queued (pg_whatsapp_enqueue()); the e-mail and
 * the text message of the same event go as before, WhatsApp never replaces
 * them.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/whatsapp_offer.php');

// The longest value a header variable and any other variable take; Meta's
// header text is at most 60 characters with its variable filled.
define('PG_WHATSAPP_MESSAGE_HEADER_VALUE', 60);
define('PG_WHATSAPP_MESSAGE_VALUE', 1000);

/**
 * The connect_apps key the events are kept under.
 *
 * @return string
 */
function pg_whatsapp_message_key()
{
    return 'whatsapp_messages';
}

/**
 * The events that send a WhatsApp message, in the order the card lists them.
 * The values each may use are the SMS event's fields of the same name
 * (pg_sms_message_events()).
 *
 * @return array event => kind (whatsapp_outbox.kind), label, fields, shop
 *               (optional: only offered while the shop is on)
 */
function pg_whatsapp_message_events()
{
    return array(
        'order_received' => array(
            'kind'   => 'order',
            'shop'   => true,
            'label'  => lang('Order received'),
            'fields' => array('store', 'name', 'order_number', 'total'),
        ),
        'order_shipped' => array(
            'kind'   => 'shipping',
            'shop'   => true,
            'label'  => lang('Order shipped'),
            'fields' => array('store', 'name', 'order_number', 'carrier', 'tracking_number', 'tracking_url'),
        ),
        'order_delivered' => array(
            'kind'   => 'shipping',
            'shop'   => true,
            'label'  => lang('Order delivered'),
            'fields' => array('store', 'name', 'order_number'),
        ),
        'stock_back' => array(
            'kind'   => 'stock',
            'shop'   => true,
            'label'  => lang('Product back in stock'),
            'fields' => array('store', 'product', 'url'),
        ),
        // A walk-in queue number's notices (walk_in_queue_tickets.php):
        // service messages, so only a utility template is sent, and stale
        // within two hours.
        'queue_taken' => array(
            'kind'    => 'queue',
            'label'   => lang('Queue: number taken'),
            'fields'  => array('store', 'place', 'number', 'link'),
            'service' => true,
        ),
        'queue_ahead' => array(
            'kind'    => 'queue',
            'label'   => lang('Queue: almost your turn'),
            'fields'  => array('store', 'place', 'number', 'ahead', 'link'),
            'service' => true,
        ),
        'queue_called' => array(
            'kind'    => 'queue',
            'label'   => lang('Queue: called'),
            'fields'  => array('store', 'place', 'number', 'desk'),
            'service' => true,
        ),
        // A volunteer programme's call for a short shift and the day-before
        // reminder (volunteer_messages.php): service messages, sent only to
        // a volunteer who chose WhatsApp.
        'volunteer_call' => array(
            'kind'    => 'volunteer',
            'label'   => lang('Volunteers: a shift needs you'),
            'fields'  => array('store', 'name', 'programme', 'shift', 'page'),
            'service' => true,
        ),
        'volunteer_reminder' => array(
            'kind'    => 'volunteer',
            'label'   => lang('Volunteers: your shift is tomorrow'),
            'fields'  => array('store', 'name', 'programme', 'shift', 'page'),
            'service' => true,
        ),
    );
}

/**
 * Whether the card offers an event: an order, shipping or stock event only
 * while the shop is on.
 *
 * @param array     $definition pg_whatsapp_message_events() row
 * @param bool|null $shop_on    null reads the site's switch
 * @return bool
 */
function pg_whatsapp_message_event_shown($definition, $shop_on = null)
{
    return empty($definition['shop']) || !pg_shop_off($shop_on);
}

/**
 * The mark an event the card does not offer leaves in the form: a save keeps
 * its settings as stored. The settings themselves are not carried, because a
 * template Meta no longer approves would be refused in a field nobody sees.
 *
 * @param string $event
 * @return string
 */
function pg_whatsapp_message_event_hidden_fields($event)
{
    return '<input type="hidden" name="' . h('wa_msg_' . $event . '_kept') . '" value="1"/>';
}

/**
 * What each value is, as the card's lists name it.
 *
 * @return array field => label
 */
function pg_whatsapp_message_field_labels()
{
    return array(
        'store'           => lang('Store name'),
        'name'            => lang('Customer\'s first name'),
        'order_number'    => lang('Order number'),
        'total'           => lang('Order total'),
        'carrier'         => lang('Carrier'),
        'tracking_number' => lang('Tracking number'),
        'tracking_url'    => lang('Tracking link'),
        'product'         => lang('Product name'),
        'url'             => lang('Product link'),
        'place'           => lang('Queue place'),
        'number'          => lang('Queue number'),
        'ahead'           => lang('People ahead'),
        'desk'            => (lang(array('string' => 'Desk (of a queue)', 'if_known' => true)) ?? lang('Desk')),
        'link'            => lang('Link to the number\'s page'),
        'programme'       => lang('Volunteer programme'),
        'shift'           => lang('Shift day and time'),
        'page'            => lang('Link to the volunteer\'s page'),
    );
}

/**
 * The stored switches and templates, every event present.
 *
 * @param array|null $options connect_apps options of 'whatsapp_messages'
 * @return array event => on (bool), template ('name|language', '' for none),
 *               vars (slot key => field)
 */
function pg_whatsapp_message_normalize($options)
{
    $stored = (is_array($options) && isset($options['events']) && is_array($options['events'])) ? $options['events'] : array();
    $events = array();

    foreach (array_keys(pg_whatsapp_message_events()) as $event) {
        $row = (isset($stored[$event]) && is_array($stored[$event])) ? $stored[$event] : array();
        $vars = array();

        if (isset($row['vars']) && is_array($row['vars'])) {
            foreach ($row['vars'] as $slot => $field) {
                if (is_string($slot) && is_string($field) && ($field !== '')) {
                    $vars[$slot] = $field;
                }
            }
        }

        $template = (isset($row['template']) && is_string($row['template'])) ? $row['template'] : '';

        $events[$event] = array(
            'on'       => !empty($row['on']) && ($template !== ''),
            'template' => $template,
            'vars'     => $vars,
        );
    }

    return $events;
}

/**
 * The site's switches and templates.
 *
 * @return array pg_whatsapp_message_normalize()
 */
function pg_whatsapp_message_settings()
{
    $app = (function_exists('pg_connect_schema_ready') && pg_connect_schema_ready()) ? pg_connect_app(pg_whatsapp_message_key()) : null;

    return pg_whatsapp_message_normalize(is_array($app) ? $app['options'] : null);
}

/**
 * A template's key as the card and the settings keep it.
 *
 * @param string $name
 * @param string $language
 * @return string
 */
function pg_whatsapp_message_template_key($name, $language)
{
    return (string) $name . '|' . (string) $language;
}

/**
 * The variables of a template's text in the order they are sent: positional
 * ones by number, named ones as they first appear.
 *
 * @param string $text
 * @return string[]
 */
function pg_whatsapp_message_text_variables($text)
{
    preg_match_all('/\{\{\s*([a-z0-9_]+)\s*\}\}/', (string) $text, $matches);

    $names = array_values(array_unique($matches[1]));

    if ($names && (count(array_filter($names, 'ctype_digit')) === count($names))) {
        sort($names, SORT_NUMERIC);
    }

    return $names;
}

/**
 * The variables a template needs filled, and why it cannot be sent by an
 * event when it cannot (pure). A media or location header and Meta's other
 * interactive buttons need more than a text value. The template's offer
 * code (includes/fn/whatsapp_offer.php) fills its body variable and a
 * copy-code button when the message is queued: those are no sender's
 * choice, so they are left out of the slots; a copy-code button without an
 * offer cannot be filled.
 *
 * @param array $components the template's components as Meta reads them
 * @param mixed $offer      the template's offer column (JSON or array)
 * @return array slots (key, part: header|body|button, name, index (a
 *               button's position)), unsupported ('' or the reason)
 */
function pg_whatsapp_message_slots($components, $offer = '')
{
    $read = pg_whatsapp_message_slots_all($components, $offer);
    $read['slots'] = array_values(array_filter($read['slots'], function ($slot) {
        return empty($slot['offer']);
    }));

    return $read;
}

/**
 * Every place of a template a send fills, in order, the offer code's places
 * marked offer (part body or copy_code). Pure.
 *
 * @param array $components
 * @param mixed $offer the template's offer column
 * @return array slots, unsupported
 */
function pg_whatsapp_message_slots_all($components, $offer = '')
{
    $slots = array();
    $unsupported = '';
    $offer = pg_whatsapp_offer_read($offer);

    foreach ((is_array($components) ? $components : array()) as $component) {
        if (!is_array($component) || !isset($component['type']) || !is_string($component['type'])) {
            continue;
        }

        $type = strtoupper($component['type']);

        if ($type === 'HEADER') {
            $format = isset($component['format']) ? strtoupper((string) $component['format']) : 'TEXT';

            if ($format !== 'TEXT') {
                $unsupported = lang('Its header is an image, a video, a document or a location.');
                continue;
            }

            foreach (pg_whatsapp_message_text_variables(isset($component['text']) ? $component['text'] : '') as $name) {
                $slots[] = array('key' => 'header:' . $name, 'part' => 'header', 'name' => $name, 'index' => 0);
            }
        } elseif ($type === 'BODY') {
            foreach (pg_whatsapp_message_text_variables(isset($component['text']) ? $component['text'] : '') as $name) {
                $slots[] = array('key' => 'body:' . $name, 'part' => 'body', 'name' => $name, 'index' => 0,
                    'offer' => ($offer['mode'] !== '') && ($offer['variable'] === (string) $name));
            }
        } elseif (($type === 'BUTTONS') && isset($component['buttons']) && is_array($component['buttons'])) {
            foreach (array_values($component['buttons']) as $index => $button) {
                $kind = (is_array($button) && isset($button['type'])) ? strtoupper((string) $button['type']) : '';

                if ($kind === 'URL') {
                    foreach (pg_whatsapp_message_text_variables(isset($button['url']) ? $button['url'] : '') as $name) {
                        $slots[] = array('key' => 'button:' . $index, 'part' => 'button', 'name' => $name, 'index' => $index);
                    }
                } elseif (($kind === 'COPY_CODE') && ($offer['mode'] !== '')) {
                    $slots[] = array('key' => 'button:' . $index, 'part' => 'copy_code', 'name' => 'code', 'index' => $index, 'offer' => true);
                } elseif ($kind === 'COPY_CODE') {
                    $unsupported = lang('It has a copy-code button but no offer code is set on the template.');
                } elseif (!in_array($kind, array('QUICK_REPLY', 'PHONE_NUMBER'), true)) {
                    $unsupported = lang('It has a button that needs more than a text value.');
                }
            }
        }
    }

    return array('slots' => $slots, 'unsupported' => $unsupported);
}

/**
 * What each body variable stands for, as the template designer named it.
 * The samples column ({"body": [{"label": …}, …]}) holds the names in the
 * order the variables first stand in the body text, not by number, so the
 * n-th name belongs to the n-th variable of that text ("Order {{2}} is ready
 * for {{1}}": the first name is {{2}}'s). Without components the names are
 * taken as {{1}}, {{2}} … in turn.
 *
 * @param string $samples    the samples column
 * @param array  $components the template's components as Meta reads them
 * @return array 'body:<variable>' => label; empty for a template made at Meta
 */
function pg_whatsapp_message_slot_names($samples, $components = array())
{
    $decoded = json_decode((string) $samples, true);
    $names = array();

    if (!is_array($decoded) || !isset($decoded['body']) || !is_array($decoded['body'])) {
        return $names;
    }

    $variables = null;

    foreach ((is_array($components) ? $components : array()) as $component) {
        if (is_array($component) && isset($component['type']) && is_string($component['type']) && (strtoupper($component['type']) === 'BODY')) {
            preg_match_all('/\{\{\s*([a-z0-9_]+)\s*\}\}/', isset($component['text']) ? (string) $component['text'] : '', $matches);
            $variables = array_values(array_unique($matches[1]));
            break;
        }
    }

    foreach (array_values($decoded['body']) as $index => $item) {
        if ($variables === null) {
            $variable = (string) ($index + 1);
        } elseif (isset($variables[$index])) {
            $variable = (string) $variables[$index];
        } else {
            break;
        }

        if (is_array($item) && isset($item['label']) && is_scalar($item['label']) && (trim((string) $item['label']) !== '')) {
            $names['body:' . $variable] = trim((string) $item['label']);
        }
    }

    return $names;
}

/**
 * A slot as a chip naming what it stands for, and where it sits: the
 * designer's name for a body variable, "Value 2" for one without.
 *
 * @param array $slot   pg_whatsapp_message_slots() slot
 * @param array $labels pg_whatsapp_message_slot_names()
 * @return string HTML
 */
function pg_whatsapp_message_slot_chip($slot, $labels)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/var_chips.php');

    $name = isset($labels[$slot['key']]) ? $labels[$slot['key']] : lang(array('string' => 'Value {var:1}', 'vars' => array($slot['name'])));

    if ($slot['part'] === 'header') {
        $where = lang('in the header');
    } elseif ($slot['part'] === 'button') {
        $where = lang(array('string' => 'in the link of button {var:1}', 'vars' => array((int) $slot['index'] + 1)));
    } else {
        $where = lang('in the message');
    }

    return pg_var_chip_html($name) . ' <span class="pg-text-meta">' . h($where) . '</span>';
}

/**
 * One value as a parameter takes it: one line, no tab, never empty (Meta
 * refuses an empty parameter, so a missing carrier's name is a dash), and a
 * button's value percent-encoded, as the end of a link.
 *
 * @param mixed  $value
 * @param string $part header, body or button
 * @return string
 */
function pg_whatsapp_message_value($value, $part)
{
    $value = is_scalar($value) ? trim((string) preg_replace('/\s+/u', ' ', (string) $value)) : '';
    $value = mb_substr($value, 0, ($part === 'header') ? PG_WHATSAPP_MESSAGE_HEADER_VALUE : PG_WHATSAPP_MESSAGE_VALUE, 'UTF-8');

    if ($value === '') {
        return '-';
    }

    return ($part === 'button') ? rawurlencode($value) : $value;
}

/**
 * The components a send carries, from a template, the event's choice of
 * value per variable and the values (pure).
 *
 * @param array  $template row of whatsapp_templates: status, parameter_format,
 *                         components (decoded)
 * @param array  $vars     slot key => field
 * @param array  $values   field => value
 * @return array ok, components, error
 */
function pg_whatsapp_message_components($template, $vars, $values)
{
    $fail = function ($error) {
        return array('ok' => false, 'components' => array(), 'error' => $error);
    };

    if (!is_array($template) || !isset($template['status']) || (strtoupper((string) $template['status']) !== 'APPROVED')) {
        return $fail(lang('The template is not approved on WhatsApp.'));
    }

    $read = pg_whatsapp_message_slots_all(isset($template['components']) ? $template['components'] : array(), isset($template['offer']) ? $template['offer'] : '');

    if ($read['unsupported'] !== '') {
        return $fail($read['unsupported']);
    }

    $named = isset($template['parameter_format']) && (strtoupper((string) $template['parameter_format']) === 'NAMED');
    $header = array();
    $body = array();
    $buttons = array();

    foreach ($read['slots'] as $slot) {
        // The offer code's places: filled by the queue (pg_whatsapp_enqueue()).
        if (!empty($slot['offer'])) {
            if ($slot['part'] === 'copy_code') {
                $buttons[$slot['index']] = array('sub_type' => 'COPY_CODE', 'parameter' => array('type' => 'coupon_code', 'coupon_code' => PG_WHATSAPP_OFFER_PLACEHOLDER));
            } else {
                $parameter = array('type' => 'text');

                if ($named) {
                    $parameter['parameter_name'] = $slot['name'];
                }

                $parameter['text'] = PG_WHATSAPP_OFFER_PLACEHOLDER;
                $body[] = $parameter;
            }

            continue;
        }

        if (!isset($vars[$slot['key']]) || !is_string($vars[$slot['key']]) || ($vars[$slot['key']] === '')) {
            return $fail(lang(array('string' => 'Nothing is chosen to fill {var:1}.', 'vars' => array('{{' . $slot['name'] . '}}'))));
        }

        $field = $vars[$slot['key']];
        $parameter = array('type' => 'text');

        if ($named && ($slot['part'] !== 'button')) {
            $parameter['parameter_name'] = $slot['name'];
        }

        $parameter['text'] = pg_whatsapp_message_value(isset($values[$field]) ? $values[$field] : '', $slot['part']);

        if ($slot['part'] === 'header') {
            $header[] = $parameter;
        } elseif ($slot['part'] === 'body') {
            $body[] = $parameter;
        } else {
            $buttons[$slot['index']] = array('sub_type' => 'url', 'parameter' => $parameter);
        }
    }

    $components = array();

    if ($header) {
        $components[] = array('type' => 'header', 'parameters' => $header);
    }

    if ($body) {
        $components[] = array('type' => 'body', 'parameters' => $body);
    }

    ksort($buttons);

    foreach ($buttons as $index => $button) {
        $components[] = array('type' => 'button', 'sub_type' => $button['sub_type'], 'index' => (string) $index, 'parameters' => array($button['parameter']));
    }

    return array('ok' => true, 'components' => $components, 'error' => '');
}

/**
 * The templates the card offers: approved, and fillable from an event's
 * values (pg_whatsapp_message_slots()).
 *
 * @param array $rows whatsapp_templates rows: name, language, category,
 *                    status, parameter_format, components (JSON or decoded)
 * @return array 'name|language' => name, language, category, slots
 */
function pg_whatsapp_message_offered($rows)
{
    $offered = array();

    foreach ((is_array($rows) ? $rows : array()) as $row) {
        if (!is_array($row) || !isset($row['status']) || (strtoupper((string) $row['status']) !== 'APPROVED')) {
            continue;
        }

        $components = isset($row['components']) ? $row['components'] : array();
        $components = is_string($components) ? json_decode($components, true) : $components;
        $read = pg_whatsapp_message_slots($components, isset($row['offer']) ? $row['offer'] : '');

        if ($read['unsupported'] !== '') {
            continue;
        }

        $offered[pg_whatsapp_message_template_key($row['name'], $row['language'])] = array(
            'name'     => (string) $row['name'],
            'language' => (string) $row['language'],
            'category' => strtoupper((string) $row['category']),
            'slots'    => $read['slots'],
            'labels'   => pg_whatsapp_message_slot_names(isset($row['samples']) ? $row['samples'] : '', $components),
        );
    }

    return $offered;
}

/**
 * The name of one variable's list: short, a form field's name, the same for
 * the same template and position.
 *
 * @param string $prefix   the choice's field prefix, such as wa_msg_order_received
 * @param string $template 'name|language'
 * @param int    $position the slot's place in the template
 * @return string
 */
function pg_whatsapp_choice_var_name($prefix, $template, $position)
{
    return $prefix . '_' . substr(md5((string) $template), 0, 8) . '_' . (int) $position;
}

/**
 * The name of one event's variable list on the WhatsApp Messages card.
 *
 * @param string $event
 * @param string $template 'name|language'
 * @param int    $position
 * @return string
 */
function pg_whatsapp_message_var_name($event, $template, $position)
{
    return pg_whatsapp_choice_var_name('wa_msg_' . $event, $template, $position);
}

/**
 * One posted choice of a switch, a template and a value per variable (pure),
 * the shape an order event and a form's message share. A template no longer
 * offered (no longer approved) is kept while the switch is off, so a
 * template Meta paused does not lose the choices made for it.
 *
 * @param array  $post
 * @param string $prefix  field prefix: <prefix>_on, <prefix>_template, the
 *                        variable lists of pg_whatsapp_choice_var_name()
 * @param array  $before  on, template, vars as stored
 * @param array  $offered pg_whatsapp_message_offered()
 * @param array  $choices the values a variable may take: value => label
 * @return array row (on, template, vars), marks (field => sentence)
 */
function pg_whatsapp_choice_decide($post, $prefix, $before, $offered, $choices)
{
    $on = !empty($post[$prefix . '_on']);
    $template = (isset($post[$prefix . '_template']) && is_string($post[$prefix . '_template'])) ? trim($post[$prefix . '_template']) : '';
    $marks = array();
    $vars = array();

    if ($template === '') {
        if ($on) {
            $marks[$prefix . '_template'] = lang('Choose a template to switch this message on.');
        }

        return array('row' => array('on' => false, 'template' => '', 'vars' => array()), 'marks' => $marks);
    }

    if (!isset($offered[$template])) {
        if ($on) {
            $marks[$prefix . '_template'] = lang('This template is not approved on WhatsApp, or it has a part an order\'s values cannot fill.');
        }

        $kept = (isset($before['template']) && ($template === $before['template']) && isset($before['vars'])) ? $before['vars'] : array();

        return array('row' => array('on' => false, 'template' => $template, 'vars' => $kept), 'marks' => $marks);
    }

    foreach ($offered[$template]['slots'] as $position => $slot) {
        $name = pg_whatsapp_choice_var_name($prefix, $template, $position);
        $value = (isset($post[$name]) && is_string($post[$name])) ? $post[$name] : '';

        if (($value !== '') && !isset($choices[$value])) {
            $marks[$name] = lang('This value is not one of the message\'s values.');
            continue;
        }

        if ($value === '') {
            if ($on) {
                $marks[$name] = lang(array('string' => 'Choose what fills {var:1}.', 'vars' => array(h('{{' . $slot['name'] . '}}'))));
            }

            continue;
        }

        $vars[$slot['key']] = $value;
    }

    return array('row' => array('on' => $on, 'template' => $template, 'vars' => $vars), 'marks' => $marks);
}

/**
 * What a post of the WhatsApp Messages card asks for; no database.
 *
 * @param array $post
 * @param array $before  pg_whatsapp_message_settings()
 * @param array $offered pg_whatsapp_message_offered()
 * @return array|null events, changed, marks (field => sentence); null when
 *                    the post has no such card
 */
function pg_whatsapp_message_settings_decide($post, $before, $offered)
{
    if (empty($post['wa_msg_card'])) {
        return null;
    }

    $labels = pg_whatsapp_message_field_labels();
    $events = array();
    $marks = array();

    foreach (pg_whatsapp_message_events() as $event => $definition) {
        if (!empty($post['wa_msg_' . $event . '_kept'])) {
            $events[$event] = $before[$event];
            continue;
        }

        $choices = array_intersect_key($labels, array_flip($definition['fields']));
        $decided = pg_whatsapp_choice_decide($post, 'wa_msg_' . $event, $before[$event], $offered, $choices);
        $events[$event] = $decided['row'];
        $marks += $decided['marks'];
    }

    return array(
        'events'  => $events,
        'changed' => ($events !== $before),
        'marks'   => $marks,
    );
}

/**
 * The account's templates the card offers.
 *
 * @return array pg_whatsapp_message_offered()
 */
function pg_whatsapp_message_templates()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/whatsapp.php');

    if (!pg_whatsapp_templates_ready()) {
        return array();
    }

    return pg_whatsapp_message_offered((array) db_items(
        "SELECT name, language, category, status, parameter_format, components, samples, offer
        FROM whatsapp_templates
        WHERE status = 'APPROVED'
        ORDER BY name, language"));
}

/**
 * Checks the WhatsApp Messages card before the Communication settings are
 * written: a refused choice is marked, so nothing of the category is.
 *
 * @param array    $post
 * @param liveform $liveform
 * @return array|null what pg_whatsapp_message_settings_save() writes
 */
function pg_whatsapp_message_settings_check($post, $liveform)
{
    if (empty($post['wa_msg_card'])) {
        return null;
    }

    $decision = pg_whatsapp_message_settings_decide($post, pg_whatsapp_message_settings(), pg_whatsapp_message_templates());

    foreach ($decision['marks'] as $field => $sentence) {
        $liveform->mark_error($field, $sentence);
    }

    if ($decision['changed'] && !$decision['marks'] && !pg_connect_schema_ready()) {
        $liveform->mark_error('wa_msg_order_received_on', lang('The database has not been upgraded yet. Run the software update first.'));
    }

    return $decision;
}

/**
 * Writes the switches and templates, only when they changed.
 *
 * @param array|null $decision pg_whatsapp_message_settings_check()
 * @param int        $user_id
 */
function pg_whatsapp_message_settings_save($decision, $user_id)
{
    if (!is_array($decision) || !$decision['changed'] || $decision['marks'] || !pg_connect_schema_ready()) {
        return;
    }

    $options = e(json_encode(array('events' => $decision['events']), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

    db("INSERT INTO connect_apps
        SET
            provider = '" . e(pg_whatsapp_message_key()) . "',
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
 * One event on the card: its switch, its template and, per template, what
 * fills each variable. Only the chosen template's list shows; the card's
 * script shows another when the template is changed.
 *
 * @param string $event
 * @param array  $definition pg_whatsapp_message_events() row
 * @param array  $stored     pg_whatsapp_message_settings() row
 * @param array  $offered    pg_whatsapp_message_offered()
 * @return string
 */
function pg_whatsapp_message_event_html($event, $definition, $stored, $offered)
{
    $name = 'wa_msg_' . $event . '_';
    $choices = array_intersect_key(pg_whatsapp_message_field_labels(), array_flip($definition['fields']));

    // Columns of the card's own row, so the settings layout puts each label
    // beside its list.
    return '
                                        <div class="col-12">
                                            <h6 class="fw-bold mb-0">' . h($definition['label']) . '</h6>
                                        </div>
                                        <div class="col-12" id="' . h($name) . 'on_cell">
                                            <div class="d-flex align-items-center gap-5">
                                                <input type="checkbox" class="pg-switch" name="' . h($name) . 'on" id="' . h($name) . 'on" data-pg-feedback-in="' . h($name) . 'on_cell" value="1"' . ($stored['on'] ? ' checked="checked"' : '') . '/>
                                                <label class="pg-text-2" for="' . h($name) . 'on">' . lang('Send this message') . '</label>
                                            </div>
                                        </div>' . pg_whatsapp_choice_html('wa_msg_' . $event, $stored, $offered, $choices, 'col-12');
}

/**
 * A choice's template list and, per offered template, one list per variable
 * of the values that may fill it. Only the chosen template's lists show; the
 * script (pg_whatsapp_message_settings_script()) shows another template's
 * lists when the template is changed.
 *
 * @param string $prefix  field prefix (pg_whatsapp_choice_decide())
 * @param array  $stored  on, template, vars
 * @param array  $offered pg_whatsapp_message_offered()
 * @param array  $choices value => label
 * @param string $column  the columns' class
 * @return string
 */
function pg_whatsapp_choice_html($prefix, $stored, $offered, $choices, $column)
{
    $options = '<option value="">' . h(lang('Choose a template')) . '</option>';

    // A template chosen before and no longer offered stays listed, named as
    // such, so a save while the switch is off keeps it.
    if (($stored['template'] !== '') && !isset($offered[$stored['template']])) {
        $options .= '<option value="' . h($stored['template']) . '" selected="selected">' . h(str_replace('|', ' · ', $stored['template']) . ' (' . lang('not approved') . ')') . '</option>';
    }

    $blocks = '';

    foreach ($offered as $key => $template) {
        $category = function_exists('pg_whatsapp_template_category_label') ? pg_whatsapp_template_category_label($template['category']) : $template['category'];
        $options .= '<option value="' . h($key) . '"' . (($key === $stored['template']) ? ' selected="selected"' : '') . '>' . h($template['name'] . ' · ' . $template['language'] . ' · ' . $category) . '</option>';

        $hidden = ($key === $stored['template']) ? '' : ' d-none';
        $marks = ' data-pg-wa-for="' . h($prefix) . '" data-pg-wa-vars="' . h($key) . '"';

        foreach ($template['slots'] as $position => $slot) {
            $field_name = pg_whatsapp_choice_var_name($prefix, $key, $position);
            $chosen = (($key === $stored['template']) && isset($stored['vars'][$slot['key']])) ? (string) $stored['vars'][$slot['key']] : '';
            $list = '<option value="">' . h(lang('Choose a value')) . '</option>';

            foreach ($choices as $value => $label) {
                $list .= '<option value="' . h($value) . '"' . (((string) $value === $chosen) ? ' selected="selected"' : '') . '>' . h($label) . '</option>';
            }

            $blocks .= '
                                        <div class="' . h($column) . $hidden . '"' . $marks . '>
                                            <label class="form-label" for="' . h($field_name) . '">' . pg_whatsapp_message_slot_chip($slot, isset($template['labels']) ? $template['labels'] : array()) . '</label>
                                            <select name="' . h($field_name) . '" id="' . h($field_name) . '" class="form-control">' . $list . '</select>
                                        </div>';
        }

        if ($template['slots'] === array()) {
            $blocks .= '
                                        <div class="col-12 form-text' . $hidden . '"' . $marks . '>' . lang('This template has no variables.') . '</div>';
        }
    }

    return '
                                        <div class="' . h($column) . '">
                                            <label class="form-label" for="' . h($prefix) . '_template">' . lang('Template') . '</label>
                                            <select name="' . h($prefix) . '_template" id="' . h($prefix) . '_template" class="form-control" data-pg-wa-template="' . h($prefix) . '">' . $options . '</select>
                                        </div>' . $blocks;
}

/**
 * The WhatsApp Messages card's fields.
 *
 * @return string
 */
function pg_whatsapp_message_settings_fields()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/whatsapp.php');

    $settings = pg_whatsapp_message_settings();
    $offered = pg_whatsapp_message_templates();

    $html = '
                                        <input type="hidden" name="wa_msg_card" value="1"/>
                                        <div class="col-12 form-text">' . lang('Sent to the order\'s billing phone number, or for a product back in stock to the number the customer gave, with one of your approved WhatsApp templates. Choose a utility template: a marketing one goes only to a number with marketing consent. The e-mail and the SMS of the same moment are still sent; switch the SMS off if WhatsApp is to take its place.') . '</div>';

    if (!pg_whatsapp_ready()) {
        $html .= '
                                        <div class="col-12"><div class="alert theme-warning mb-0">' . lang('WhatsApp is not set up: no message is sent until the WhatsApp account above is saved and switched on.') . '</div></div>';
    }

    if (!$offered) {
        $html .= '
                                        <div class="col-12"><div class="alert theme-info mb-0">' . lang('No approved template can be chosen yet. Templates are read from Meta every six hours and after WhatsApp is saved in Connections; one with an image, video or document header or a copy-code button cannot be used here.') . '</div></div>';
    }

    foreach (pg_whatsapp_message_events() as $event => $definition) {
        if (!pg_whatsapp_message_event_shown($definition)) {
            $html .= '
                                        ' . pg_whatsapp_message_event_hidden_fields($event);
            continue;
        }

        $html .= pg_whatsapp_message_event_html($event, $definition, $settings[$event], $offered);
    }

    return $html;
}

/**
 * Shows the chosen template's variable lists. Bound once on the document:
 * the pane's markup is replaced on every visit.
 *
 * @return string
 */
function pg_whatsapp_message_settings_script()
{
    return '
    <script>
        (function () {
            if (window.pgWhatsappMessagesBound) {
                return;
            }

            window.pgWhatsappMessagesBound = true;

            document.addEventListener("change", function (event) {
                var select = event.target.closest("[data-pg-wa-template]");
                var form = select ? select.form : null;

                if (!form) {
                    return;
                }

                form.querySelectorAll("[data-pg-wa-for=\"" + select.getAttribute("data-pg-wa-template") + "\"]").forEach(function (vars) {
                    vars.classList.toggle("d-none", vars.getAttribute("data-pg-wa-vars") !== select.value);
                });
            });
        })();
    </script>';
}

/**
 * Queues one event's WhatsApp message. Quiet: an event switched off,
 * WhatsApp not set up, a template no longer approved or a number WhatsApp
 * cannot take sends nothing and stops nothing.
 *
 * @param string $event  pg_whatsapp_message_events()
 * @param string $to     the phone number, with its country code where the
 *                       caller knows the customer's country
 * @param array  $values field => value; store is added when missing
 * @param string $reference
 * @return bool whether a message is queued (or already was)
 */
function pg_whatsapp_message_queue($event, $to, $values, $reference)
{
    // The names are for the Site Log here; the template carries the customer's words.
    $definitions = pg_staff_lang('pg_whatsapp_message_events');

    if (!isset($definitions[$event]) || (trim((string) $to) === '')) {
        return false;
    }

    $settings = pg_whatsapp_message_settings();

    if (!$settings[$event]['on']) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/whatsapp.php');

    if (!pg_whatsapp_ready()) {
        return false;
    }

    list($name, $language) = array_pad(explode('|', $settings[$event]['template'], 2), 2, '');
    $template = pg_whatsapp_template_find($name, $language);
    $values += array('store' => defined('ORGANIZATION_NAME') ? ORGANIZATION_NAME : '');
    $filled = pg_staff_lang(function () use ($template, $settings, $event, $values) {
        return pg_whatsapp_message_components($template, $settings[$event]['vars'], $values);
    });

    // A service message never goes with a marketing template, whose consent
    // it does not ask for.
    if ($filled['ok'] && !empty($definitions[$event]['service']) && (strtoupper((string) $template['category']) === 'MARKETING')) {
        $filled = array('ok' => false, 'error' => pg_log_lang(array('string' => 'A service message needs a utility template.')));
    }

    if (!$filled['ok']) {
        if (function_exists('log_activity')) {
            log_activity(pg_log_lang(array(
                'string' => 'WhatsApp message "{var:1}" was not queued: {var:2}',
                'vars'   => array($definitions[$event]['label'], $filled['error']),
            )));
        }

        return false;
    }

    // News of an order or of stock is no use days late: a queue held up that
    // long (the general job stopped) drops it instead.
    $queued = pg_whatsapp_enqueue($to, array(
        'id'         => (int) $template['id'],
        'name'       => $template['name'],
        'language'   => $template['language'],
        'category'   => $template['category'],
        'components' => $filled['components'],
    ), array(
        'kind'       => $definitions[$event]['kind'],
        'reference'  => $reference,
        'expires_at' => time() + (empty($definitions[$event]['service']) ? 2 * 86400 : 7200),
    ));

    return $queued['ok'];
}

/**
 * Why the site sends no WhatsApp message of some events, whoever it is for:
 * what pg_whatsapp_message_queue() refuses before it looks at the number.
 *
 * @param array  $events      pg_whatsapp_message_events() keys; one that can
 *                            go is enough
 * @param string $no_template the sentence for no event on with a template
 *                            that can be sent
 * @return string '' when it does
 */
function pg_whatsapp_messages_refusal(array $events, $no_template)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/whatsapp.php');

    if (function_exists('pg_demo') && pg_demo()) {
        return lang('No WhatsApp message is sent from a demonstration site.');
    }

    if (!pg_whatsapp_queue_ready() || !pg_whatsapp_ready()) {
        return lang('WhatsApp is not set up.');
    }

    $settings = pg_whatsapp_message_settings();
    $definitions = pg_whatsapp_message_events();

    foreach ($events as $event) {
        if (!$settings[$event]['on']) {
            continue;
        }

        list($name, $language) = array_pad(explode('|', $settings[$event]['template'], 2), 2, '');
        $template = pg_whatsapp_template_find($name, $language);

        if (pg_whatsapp_message_components($template, $settings[$event]['vars'], array())['ok']
            && (empty($definitions[$event]['service']) || (strtoupper((string) $template['category']) !== 'MARKETING'))) {
            return '';
        }
    }

    return (string) $no_template;
}

/**
 * An order was placed: called by submit_order() beside the text message.
 *
 * @param int $order_id
 * @return bool
 */
function pg_whatsapp_order_received($order_id)
{
    if (!pg_whatsapp_message_settings()['order_received']['on']) {
        return false;
    }

    $order = pg_sms_message_order($order_id);

    return $order && pg_whatsapp_message_queue('order_received', $order['phone'], $order['fields'], 'order:' . (int) $order_id . ':received');
}

/**
 * An address of an order gained its tracking numbers: called by
 * update_order() where the text message is, under the same rule.
 *
 * @param int      $order_id
 * @param int      $ship_to_id
 * @param string[] $numbers
 * @return bool
 */
function pg_whatsapp_order_shipped($order_id, $ship_to_id, $numbers)
{
    if (!pg_whatsapp_message_settings()['order_shipped']['on']) {
        return false;
    }

    $order = pg_sms_message_order($order_id, $ship_to_id, $numbers);

    return $order && pg_whatsapp_message_queue('order_shipped', $order['phone'], $order['fields'], 'order:' . (int) $order_id . ':shipped:' . (int) $ship_to_id);
}

/**
 * An address's goods arrived: called by pg_shipment_delivered() beside the
 * text message.
 *
 * @param int $order_id
 * @param int $ship_to_id
 * @return bool
 */
function pg_whatsapp_order_delivered($order_id, $ship_to_id)
{
    if (!pg_whatsapp_message_settings()['order_delivered']['on']) {
        return false;
    }

    $order = pg_sms_message_order($order_id);

    return $order && pg_whatsapp_message_queue('order_delivered', $order['phone'], $order['fields'], 'order:' . (int) $order_id . ':delivered:' . (int) $ship_to_id);
}

/**
 * Whether the back-in-stock event is switched on and WhatsApp set up, for the request form's
 * number field (pg_stock_notify_phone_asked()).
 *
 * @return bool
 */
function pg_whatsapp_stock_back_on()
{
    if (!pg_whatsapp_message_settings()['stock_back']['on']) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/whatsapp.php');

    return pg_whatsapp_ready();
}

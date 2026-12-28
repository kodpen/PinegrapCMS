<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the contact values an assistant is not told where others read
 * its answer: e-mail address, telephone, postal address, identity and tax
 * numbers, bank account. The one list of the fields that hold them, and what
 * leaves them out of a tool's reply. Loaded where a reply is made.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** What a reading without its contact values says of them (ws_contact_values_read()). */
define('WS_CONTACT_VALUES_OUTSIDE', 'Somebody outside the team reads this answer: no e-mail address, telephone number, postal address, identity or tax number and no bank account is given here. Write none, not even one you read elsewhere.');

/**
 * What it says besides, where something was taken out. It names no kind and
 * no length, and speaks of "…" alone: a field not given may be an empty one.
 */
define('WS_CONTACT_VALUES_LEFT_OUT', 'Where "…" stands in it the site left a value out: it was written there, and the person did write it where the words are theirs. Say that it is there and not given here, never that it was not written, and do not ask for it again here.');

/**
 * The fields that hold a contact value, by the kind of record: the kinds of
 * change by their catalogue's keys, the kinds only read by the names
 * read_record gives. A kind that gains such a field is added here
 * (tests/workspace_contact_values_test.php looks for one that is not).
 *
 * @return array[] kind => field names
 */
function ws_contact_value_fields()
{
    $organization = array('organization_address_1', 'organization_address_2', 'organization_city', 'organization_state', 'organization_zip_code', 'organization_country', 'organization_phone');

    return array(
        'contact'              => array('email', 'phone', 'business_phone', 'business_fax', 'address_1', 'address_2', 'city', 'state', 'zip', 'country',
            'home_address_1', 'home_address_2', 'home_city', 'home_state', 'home_zip', 'home_country', 'home_phone', 'home_fax', 'tax_number', 'tax_office'),
        'erp_account'          => array('email', 'phone', 'address', 'district', 'city', 'state', 'postcode', 'country_code', 'tax_number', 'tax_office', 'invoice_email'),
        'user'                 => array('email'),
        'booking'              => array('email', 'phone'),
        'verified_address'     => array('address_1', 'address_2', 'city', 'state_id', 'zip_code'),
        'shipping_method'      => array('carrier_tax_number'),
        'product'              => array('order_receipt_bcc_email_address', 'email_bcc'),
        'form_new'             => array('notify_email'),
        'campaign'             => array('from_email', 'reply_to', 'email_address'),
        'campaign_new'         => array('email_address'),
        'setting'              => $organization,
        // Where an issued invoice is mailed (change_erp_invoice.php).
        'erp_invoice'          => array('to'),
        'subscription'         => array('customer_email', 'delivery_address'),
        'subscription_address' => array('label', 'line_1', 'line_2', 'city', 'state', 'zip', 'country'),
        // Where the mail of a submission's reply goes (change_form_reply.php).
        'form'                 => array('reply_to'),
        // The names the Site API's rows give (contact_values_reads.php).
        'reading'              => array('email', 'recipient_email', 'contact_email', 'invoice_email', 'from_email', 'mail', 'phone', 'address', 'billing_address', 'delivery_addresses', 'ship_to', 'address_1', 'address_2',
            'city', 'state_id', 'state_code', 'country_code', 'zip_code', 'tax_number', 'tax_office', 'account_tax_number', 'supplier_tax_number', 'carrier_tax_number',
            'vat_id', 'vat_request_id', 'iban', 'account_number', 'swift_code', 'bank_name', 'statement_url'),
    );
}

/**
 * Whether a field of a kind of record is on the list. Pure.
 *
 * @param string $type
 * @param string $name
 * @return bool
 */
function ws_contact_value_listed($type, $name)
{
    return in_array((string) $name, ws_contact_value_fields()[(string) $type] ?? array(), true);
}

/**
 * Whether a name people gave a field, a form's or a table's, speaks of a
 * contact value. Pure.
 *
 * @param string $name
 * @return bool
 */
function ws_contact_value_called($name)
{
    // A capital dotted I is lowered to an i and a combining dot.
    $name = str_replace("\u{0307}", '', mb_strtolower(str_replace('_', ' ', (string) $name)));

    return (bool) preg_match('/(?<!\p{L})(?:e[ \-]?mail|mail|e[ \-]?posta|posta|correo|courriel|(?:tele)?phone|tel(?:efon|éfono|éphone)?|mobile?|móvil|cell|gsm|cep|fax|faks|whatsapp|address|adres|dirección|street|straße|sokak|cadde|city|town|state|country|şehir|ilçe|ülke|ort|ville|ciudad|zip|post ?code|plz|iban|bic|swift|bank|account n|hesap|konto|tax|vat|vergi|steuer|ust|vkn|tckn|tc|kimlik|identity|id (?:card|number)|passport|pasaport|reisepass|ssn)/u', $name);
}

/**
 * What an e-mail address, a bank account and a telephone or identity number
 * look like inside a text. Pure.
 *
 * @param string   $text
 * @param callable $found given each, returns what stands in its place
 * @param bool     $mail_only
 * @return string
 */
function ws_contact_values_replace($text, $found, $mail_only = false)
{
    $mail = '[^\s@<>"\',;:()]+@[^\s@<>"\',;:()]+\.[^\s@<>"\',;:().]{2,}';
    $bank = '(?<![A-Za-z0-9])[A-Z]{2}\d{2}(?: ?[A-Z0-9]){11,30}(?![A-Za-z0-9])';
    $number = '(?<![\p{L}\d.,:\/#+\-])(?:\+|\()?\d(?:[ ().\-\/]{0,2}\d){6,}(?![\p{L}\d])';

    return (string) preg_replace_callback('/' . $mail . ($mail_only ? '' : '|' . $bank . '|' . $number) . '/u', function ($part) use ($found) {
        $one = $part[0];

        // A date, with or without its time, and a short plain number stay.
        if (preg_match('/^[+(\d][\d ().\-\/]*$/', $one)
            && (preg_match('/^(?:\d{4}([.\-\/])\d{1,2}\1\d{1,2}|\d{1,2}([.\-\/])\d{1,2}\2\d{4})(?!\d)/', $one)
                || (!preg_match('/^(?:\+|\(|0)/', $one) && (strlen(preg_replace('/\D/', '', $one)) < 10)))) {
            return $one;
        }

        return $found($one);
    }, (string) $text);
}

/**
 * Whether a text holds one (ws_contact_values_replace()). Pure.
 *
 * @param mixed $text
 * @param bool  $mail_only
 * @return bool
 */
function ws_contact_value_in($text, $mail_only = false)
{
    $in = false;
    ws_contact_values_replace(is_scalar($text) ? (string) $text : '', function ($one) use (&$in) {
        $in = true;

        return $one;
    }, $mail_only);

    return $in;
}

/**
 * Whether what a card writes in a field is a contact value: a listed field,
 * a contact who has no name and is called by an address or a number, and a
 * value that is an e-mail address and nothing else. Pure.
 *
 * @param string $type
 * @param string $name the field's key
 * @param array  $values as shown
 * @return bool
 */
function ws_contact_value_told($type, $name, $values)
{
    if (ws_contact_value_listed($type, $name)) {
        return true;
    }

    foreach ($values as $value) {
        $value = is_scalar($value) ? trim((string) $value) : '';

        if ((in_array((string) $name, array('contact', 'contact_id'), true) && ws_contact_value_in($value))
            || (ws_contact_value_in($value, true) && !preg_match('/\s/', $value))) {
            return true;
        }
    }

    return false;
}

/**
 * The answers of a submission that are contact values: by the form's field
 * (its type, the contact field it fills, its name and label), by the shape
 * of the answer where the field does not say.
 *
 * @param int     $form_id
 * @param array[] $sets    name => answer, the stored ones and the new ones
 * @return string[] names
 */
function ws_contact_answers($form_id, $sets)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_record_title.php');
    $fields = ws_change_form_known($form_id)['fields'];
    $names = array();

    foreach ($sets as $answers) {
        foreach ((array) $answers as $name => $answer) {
            if (!empty($fields[$name]['contact']) || ws_contact_value_called($name) || ws_contact_value_in(is_scalar($answer) ? $answer : (string) json_encode($answer, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))) {
                $names[(string) $name] = (string) $name;
            }
        }
    }

    return array_values($names);
}

/* ---------------------------------------------------------------------------
   A reading, where somebody outside the team reads the answer
   ------------------------------------------------------------------------ */

/**
 * What a reading tool gave, as the request may hear it: with a guest among
 * the readers of its answer the contact values are left out, and the answer
 * leads to the person's own talk. A card that lost its values before it came
 * here says so with the key values_left_out, which goes no further.
 *
 * @param array  $row    ws_ai_requests row
 * @param string $name   the tool
 * @param mixed  $result
 * @return mixed
 */
function ws_contact_values_read($row, $name, $result)
{
    $records = in_array($name, array('search_records', 'read_record'), true);
    $left_out = false;

    if (($name === 'read_card') && is_array($result)) {
        $left_out = !empty($result['values_left_out']);
        unset($result['values_left_out']);
    }

    if (!is_array($result) || isset($result['error']) || (!$records && !in_array($name, array('read_module', 'read_site', 'read_posts', 'list_mail', 'read_mail_conversation', 'read_talk', 'read_card'), true)) || !ws_contact_values_guest($row)) {
        return $result;
    }

    if (!$records) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/contact_values_reads.php');
    }

    $out = $records ? ws_contact_values_out($result) : ws_contact_values_reading($name, $result);

    // The asker's own past goes by its look, so the note comes with all of it.
    if (($out !== $result) || in_array($name, array('read_talk', 'read_card'), true)) {
        $says = ws_ai_answer_own_talk_says($row);
        // An empty mailbox differs by its note alone.
        $left_out = $left_out || (($out !== $result) && (($out['mails'] ?? null) !== array()));
        $out['note'] = trim((is_string($out['note'] ?? null) ? $out['note'] : '') . ' ' . WS_CONTACT_VALUES_OUTSIDE
            . ($left_out ? ' ' . WS_CONTACT_VALUES_LEFT_OUT : '')
            . (($says !== '') ? ' End the answer with this sentence, put into the language of the request when that is another one: "' . $says . '"' : ''));
    }

    return $out;
}

/**
 * A refusal, as the request may hear it: where others read its answer, an
 * ellipsis stands for a contact value the refused call did not write itself.
 *
 * @param array  $row  ws_ai_requests row
 * @param string $text
 * @param mixed  $sent what the refused call wrote
 * @return string
 */
function ws_contact_values_refusal($row, $text, $sent)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_fields.php');

    if (((int) ($row['id'] ?? 0) === 0) || !ws_contact_value_in($text) || !ws_change_told_to_others($row)) {
        return (string) $text;
    }

    // Written another way it is the same value: letters and digits alone.
    $plain = function ($value) {
        return mb_strtolower((string) preg_replace('/[^\p{L}\d@.]|(?<=\d)\.(?=\d)/u', '', $value));
    };
    $own = array();
    $values = array($sent);
    array_walk_recursive($values, function ($value) use (&$own, $plain) {
        ws_contact_values_replace(is_scalar($value) ? (string) $value : '', function ($one) use (&$own, $plain) {
            $own[$plain($one)] = true;

            return $one;
        });
    });

    return ws_contact_values_replace($text, function ($one) use ($own, $plain) {
        return isset($own[$plain($one)]) ? $one : '…';
    });
}

/**
 * What a proposing tool answered, its refusal and its note read through
 * ws_contact_values_refusal(). A new record's note holds what it still needs.
 *
 * @param array  $row  ws_ai_requests row
 * @param string $name the tool
 * @param mixed  $told
 * @param mixed  $args of the call
 * @return mixed
 */
function ws_contact_values_refused($row, $name, $told, $args)
{
    foreach ((is_array($told) && (strpos((string) $name, 'propose_') === 0)) ? array('error', 'note') : array() as $key) {
        if (is_string($told[$key] ?? null)) {
            $told[$key] = ws_contact_values_refusal($row, $told[$key], $args);
        }
    }

    return $told;
}

/**
 * Whether somebody outside the team reads the answer of a request. A row of
 * id 0 is no stored request: nothing is written for it.
 *
 * @param array $row
 * @return bool
 */
function ws_contact_values_guest($row)
{
    if ((int) ($row['id'] ?? 0) === 0) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/answer_readers.php');

    return !empty(ws_ai_answer_place($row)['outsider']);
}

/**
 * A reading without its contact values: the listed fields of each record it
 * holds, the answers of a submission, the cells of a table's row, and what
 * stands in a record's name and the line about it.
 *
 * @param array  $told
 * @param string $type of the record around it, '' for a list
 * @param int    $id
 * @return array
 */
function ws_contact_values_out($told, $type = '', $id = 0)
{
    if (preg_match('/^<#([a-z_]+):([0-9]+)>$/', is_string($told['tag'] ?? null) ? $told['tag'] : '', $tag)) {
        // An account's tag is named apart from its kind of change.
        $type = ($tag[1] === 'user_account') ? 'user' : $tag[1];
        $id = (int) $tag[2];
    } elseif (isset($told['type']) && is_string($told['type']) && (isset(ws_contact_value_fields()[$told['type']]) || ($told['type'] === 'table_row'))) {
        $type = $told['type'];
        $id = (int) ($told['id'] ?? 0);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_fields.php');
    // Kinds that are about a person: their free words are looked through too.
    $person = in_array($type, array('contact', 'erp_account', 'user', 'booking', 'form', 'table_row', 'subscription'), true);
    $mails = $person || in_array($type, array('order', 'return', 'comment'), true);

    foreach ($told as $key => $value) {
        if (ws_contact_value_listed($type, ws_change_field_key($type, (string) $key))) {
            unset($told[$key]);
        } elseif (($key === 'answers') && ($type === 'form') && is_array($value)) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_record_title.php');
            $told[$key] = array_diff_key($value, array_flip(ws_contact_answers(ws_change_form_id_of(array('record_id' => $id), array()), array($value))));
        } elseif (($key === 'cells') && is_array($value)) {
            $told[$key] = ws_contact_values_out(array_filter($value, function ($name) {
                return !ws_contact_value_called($name);
            }, ARRAY_FILTER_USE_KEY), 'table_row', $id);
        } elseif (is_array($value)) {
            $told[$key] = ws_contact_values_out($value, $type, $id);
        } elseif (is_string($value) && !in_array($key, array('tag', 'type', 'note', 'matched'), true) && ($mails || in_array($key, array('name', 'about'), true))) {
            $told[$key] = ws_contact_values_replace($value, function () {
                return '…';
            }, !$person && !in_array($key, array('name', 'about'), true));
        }
    }

    return $told;
}

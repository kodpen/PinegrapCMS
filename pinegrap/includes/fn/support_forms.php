<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A custom form that opens a support request: once submitted, the record
 * becomes a conversation of a chosen Workspace support box, made through
 * the box's own intake (ws_mail_ingest()) from a mail built out of the
 * record, so its routes, rules, notices and automatic answer follow as for
 * a mail. The automatic answer's subject carries [#T<id>], so the customer's
 * reply threads back into the same conversation.
 *
 * Kept in connect_apps under 'support_forms' (not secret, no schema), one
 * entry per form page: the switch, the box, the field holding the
 * customer's address and an optional subject field. Opened when the form's
 * e-mails go (pg_cf_form_mails_send()), so a form that owes a fee opens it
 * once the record is paid.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The bytes of the uploaded files a request carries, together: base64 makes
// them a third larger, and the intake reads no mail over 25 MB
// (pg_mail_parse()). A file past it is named in the request's text only.
define('PG_SUPPORT_FORM_FILES_MAX', 15 * 1024 * 1024);

/**
 * The connect_apps key the forms' choices are kept under.
 *
 * @return string
 */
function pg_support_form_key()
{
    return 'support_forms';
}

/**
 * One form's stored choice, every key present (pure).
 *
 * @param array|null $options connect_apps options of 'support_forms'
 * @param int        $page_id
 * @return array on, box_id, email_field, subject_field (form field ids, 0 for none)
 */
function pg_support_form_normalize($options, $page_id)
{
    $forms = (is_array($options) && isset($options['forms']) && is_array($options['forms'])) ? $options['forms'] : array();
    $row = (isset($forms[(string) (int) $page_id]) && is_array($forms[(string) (int) $page_id])) ? $forms[(string) (int) $page_id] : array();
    $box_id = isset($row['box_id']) ? max(0, (int) $row['box_id']) : 0;
    $email_field = isset($row['email_field']) ? max(0, (int) $row['email_field']) : 0;

    return array(
        'on'            => !empty($row['on']) && ($box_id > 0) && ($email_field > 0),
        'box_id'        => $box_id,
        'email_field'   => $email_field,
        'subject_field' => isset($row['subject_field']) ? max(0, (int) $row['subject_field']) : 0,
    );
}

/**
 * The stored choices of every form.
 *
 * @return array|null connect_apps options of 'support_forms'
 */
function pg_support_form_options()
{
    $app = (function_exists('pg_connect_schema_ready') && pg_connect_schema_ready()) ? pg_connect_app(pg_support_form_key()) : null;

    return (is_array($app) && is_array($app['options'])) ? $app['options'] : null;
}

/**
 * The form's fields: neither an information block nor a file upload.
 *
 * @param int $page_id
 * @return array rows: id, label, name, type, contact_field
 */
function pg_support_form_fields($page_id)
{
    return (array) db_items(
        "SELECT id, label, name, type, contact_field
        FROM form_fields
        WHERE (page_id = '" . (int) $page_id . "') AND (form_type = 'custom') AND (type NOT IN ('information', 'file upload'))
        ORDER BY sort_order, id");
}

/**
 * A field as the lists name it: its label without markup or its colon, else
 * its name (pure).
 *
 * @param array $field
 * @return string
 */
function pg_support_form_field_label($field)
{
    $label = rtrim(trim(strip_tags((string) ($field['label'] ?? ''))), " :\t");

    return ($label !== '') ? $label : (string) ($field['name'] ?? '');
}

/**
 * The fields that may hold the customer's address (pure): e-mail address
 * fields and the field tied to the contact's address, that one first.
 *
 * @param array $fields pg_support_form_fields()
 * @return array field id => label
 */
function pg_support_form_email_choices($fields)
{
    $first = array();
    $rest = array();

    foreach ((array) $fields as $field) {
        if ((string) $field['contact_field'] === 'email_address') {
            $first[(int) $field['id']] = pg_support_form_field_label($field);
        } elseif ((string) $field['type'] === 'email address') {
            $rest[(int) $field['id']] = pg_support_form_field_label($field);
        }
    }

    return $first + $rest;
}

/**
 * The fields that may give the request its subject (pure): a short answer,
 * a text box or a single choice.
 *
 * @param array $fields pg_support_form_fields()
 * @return array field id => label
 */
function pg_support_form_subject_choices($fields)
{
    $choices = array();

    foreach ((array) $fields as $field) {
        if (in_array((string) $field['type'], array('text box', 'pick list', 'radio button'), true)) {
            $choices[(int) $field['id']] = pg_support_form_field_label($field);
        }
    }

    return $choices;
}

/**
 * Whether a mailbox can take a form's requests (pure): switched on, answered
 * by e-mail and a support box, which keeps state, holder and the automatic
 * answer (ws_mail_box_is_support(): a box saved before the switch is one).
 *
 * @param array $box ws_mail_boxes row
 * @return bool
 */
function pg_support_form_box_offered($box)
{
    if (empty($box['enabled']) || in_array((string) ($box['transport'] ?? ''), array('whatsapp', 'sms'), true)) {
        return false;
    }

    $settings = json_decode((string) ($box['settings'] ?? ''), true);

    return !is_array($settings) || !array_key_exists('support', $settings) || !empty($settings['support']);
}

/**
 * A box as the list names it (pure).
 *
 * @param array $box ws_mail_boxes row
 * @return string
 */
function pg_support_form_box_label($box)
{
    $name = trim((string) ($box['name'] ?? ''));
    $address = trim((string) ($box['address'] ?? ''));

    return ($name !== '') ? $name . ' (' . $address . ')' : $address;
}

/**
 * Whether the Workspace's mail tables are there to take a request.
 *
 * @return bool
 */
function pg_support_form_ready()
{
    if (!is_file(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php')) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

    return ws_ready() && function_exists('ws_mail_ingest') && pg_schema_has('ws_mail_boxes', 'id');
}

/**
 * The boxes a form may open requests in.
 *
 * @return array box id => label
 */
function pg_support_form_boxes()
{
    if (!pg_support_form_ready()) {
        return array();
    }

    $boxes = array();

    foreach ((array) db_items("SELECT id, name, address, transport, settings, enabled FROM ws_mail_boxes ORDER BY name, id") as $box) {
        if (pg_support_form_box_offered($box)) {
            $boxes[(int) $box['id']] = pg_support_form_box_label($box);
        }
    }

    return $boxes;
}

/**
 * What a post of a form's support section asks for (pure).
 *
 * @param array $post
 * @param array $before pg_support_form_normalize()
 * @param array $boxes  pg_support_form_boxes()
 * @param array $fields pg_support_form_fields()
 * @return array|null row, changed, marks (field => sentence); null when the
 *                    post has no such section
 */
function pg_support_form_settings_decide($post, $before, $boxes, $fields)
{
    if (empty($post['support_form_card'])) {
        return null;
    }

    $number = function ($name) use ($post) {
        return (isset($post[$name]) && is_scalar($post[$name])) ? max(0, (int) $post[$name]) : 0;
    };
    $on = !empty($post['support_form_on']);
    $box_id = $number('support_form_box');
    $email_field = $number('support_form_email_field');
    $subject_field = $number('support_form_subject_field');
    $marks = array();

    if (($box_id > 0) && !isset($boxes[$box_id])) {
        $marks['support_form_box'] = lang('This mailbox is not a support box that is switched on.');
        $box_id = 0;
    } elseif ($on && ($box_id === 0)) {
        $marks['support_form_box'] = lang('Choose the support box the requests go to.');
    }

    if (($email_field > 0) && !isset(pg_support_form_email_choices($fields)[$email_field])) {
        $marks['support_form_email_field'] = lang('This field is not an e-mail address field of this form.');
        $email_field = 0;
    } elseif ($on && ($email_field === 0)) {
        $marks['support_form_email_field'] = lang('Choose the field that holds the customer\'s e-mail address.');
    }

    if (($subject_field > 0) && !isset(pg_support_form_subject_choices($fields)[$subject_field])) {
        $marks['support_form_subject_field'] = lang('This field cannot give the request its subject.');
        $subject_field = 0;
    }

    $row = array(
        'on'            => $on && ($box_id > 0) && ($email_field > 0),
        'box_id'        => $box_id,
        'email_field'   => $email_field,
        'subject_field' => $subject_field,
    );

    return array(
        'row'     => $row,
        'changed' => ($row !== $before),
        'marks'   => $marks,
    );
}

/**
 * Checks a form's support section before the page is saved: called beside
 * pg_page_form_number_errors() where a custom form page is saved.
 *
 * @param string $page_type
 * @param int    $page_id
 * @param array  $post
 * @return array field => sentence
 */
function pg_support_form_errors($page_type, $page_id, $post)
{
    if (($page_type !== 'custom form') || ((int) $page_id <= 0) || empty($post['support_form_card'])) {
        return array();
    }

    $decision = pg_support_form_settings_decide($post, pg_support_form_normalize(pg_support_form_options(), $page_id), pg_support_form_boxes(), pg_support_form_fields($page_id));

    return $decision['marks'];
}

/**
 * Writes a form's choice, only when it changed and was not refused.
 *
 * @param int   $page_id
 * @param array $post
 * @param int   $user_id
 */
function pg_support_form_save($page_id, $post, $user_id)
{
    $page_id = (int) $page_id;

    if (($page_id <= 0) || empty($post['support_form_card']) || !function_exists('pg_connect_schema_ready') || !pg_connect_schema_ready()) {
        return;
    }

    $options = pg_support_form_options();
    $decision = pg_support_form_settings_decide($post, pg_support_form_normalize($options, $page_id), pg_support_form_boxes(), pg_support_form_fields($page_id));

    if (!$decision['changed'] || $decision['marks']) {
        return;
    }

    $forms = (is_array($options) && isset($options['forms']) && is_array($options['forms'])) ? $options['forms'] : array();
    $forms[(string) $page_id] = $decision['row'];

    db("INSERT INTO connect_apps
        SET
            provider = '" . e(pg_support_form_key()) . "',
            options = '" . e(json_encode(array('forms' => $forms), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . "',
            enabled = 1,
            updated_user_id = '" . (int) $user_id . "',
            updated_timestamp = UNIX_TIMESTAMP()
        ON DUPLICATE KEY UPDATE
            options = VALUES(options),
            updated_user_id = VALUES(updated_user_id),
            updated_timestamp = VALUES(updated_timestamp)");
}

/**
 * The support section of a custom form's settings, after the sender's
 * WhatsApp message. Drawn once the form has fields and the Workspace's
 * mail is there.
 *
 * @param int $page_id
 * @return string
 */
function pg_support_form_section_html($page_id)
{
    $page_id = (int) $page_id;
    $fields = ($page_id > 0) ? pg_support_form_fields($page_id) : array();

    if (!$fields || !pg_support_form_ready()) {
        return '';
    }

    $stored = pg_support_form_redraw_choice(pg_support_form_normalize(pg_support_form_options(), $page_id), pg_support_form_redraw());
    $boxes = pg_support_form_boxes();
    $options = function ($choices, $chosen, $empty) {
        $html = '<option value="">' . h($empty) . '</option>';

        foreach ($choices as $id => $label) {
            $html .= '<option value="' . (int) $id . '"' . (((int) $id === (int) $chosen) ? ' selected="selected"' : '') . '>' . h($label) . '</option>';
        }

        return $html;
    };
    $column = 'col-12 md:col-6 lg:col-4 my-3';
    $note = '';

    if (!$boxes) {
        $note = '
                    <div class="col-12 my-1"><div class="alert theme-info mb-0">' . h(lang('No support box can be chosen yet: add a mailbox with the Support box switch on in Site Settings, E-mail, Mailboxes.')) . '</div></div>';
    }

    return '
            <div class="col-12 my-3" id="support_form_row">
                <input type="hidden" name="support_form_card" value="1"/>
                <div class="form-field">
                    <div class="switch"><input value="1"' . ($stored['on'] ? ' checked="checked"' : '') . ' id="support_form_on" name="support_form_on" class="collapse-switcher" type="checkbox" role="switch" data-bs-target="#show_or_hide_support_form" /></div>
                    <label class="" for="support_form_on" id="support_form_label">' . h(lang('Support Request')) . '</label>
                </div>
                <div class="collapse border rounded p-5 mt-3 mb-3" id="show_or_hide_support_form" role="group" aria-labelledby="support_form_label">
                    <div class="row">
                        <div class="col-12 form-text my-1">' . h(lang('Each submission opens a request in the support box, which answers the customer by e-mail; their reply joins the same request.')) . '</div>' . $note . '
                        <div class="' . $column . '">
                            <label class="form-label" for="support_form_box">' . h(lang('Support Box')) . '</label>
                            <select name="support_form_box" id="support_form_box" class="form-control">' . $options($boxes, $stored['box_id'], lang('Choose a mailbox')) . '</select>
                        </div>
                        <div class="' . $column . '">
                            <label class="form-label" for="support_form_email_field">' . h(lang('E-mail Address Field')) . '</label>
                            <select name="support_form_email_field" id="support_form_email_field" class="form-control">' . $options(pg_support_form_email_choices($fields), $stored['email_field'], lang('Choose a field')) . '</select>
                        </div>
                        <div class="' . $column . '">
                            <label class="form-label" for="support_form_subject_field">' . h(lang('Subject Field')) . '</label>
                            <select name="support_form_subject_field" id="support_form_subject_field" class="form-control">' . $options(pg_support_form_subject_choices($fields), $stored['subject_field'], lang('The form\'s name')) . '</select>
                        </div>
                    </div>
                </div>
            </div>';
}

/**
 * The fields the section posts when nobody touches it (pure): a stored
 * mailbox or field its list no longer offers is not chosen there.
 *
 * @param array $stored pg_support_form_normalize()
 * @param array $boxes  pg_support_form_boxes()
 * @param array $fields pg_support_form_fields()
 * @return array field name => value
 */
function pg_support_form_drawn_fields($stored, $boxes, $fields)
{
    $chosen = function ($choices, $id) {
        return isset($choices[$id]) ? (string) $id : '';
    };

    return array(
        'support_form_on'            => $stored['on'] ? '1' : '0',
        'support_form_box'           => $chosen($boxes, $stored['box_id']),
        'support_form_email_field'   => $chosen(pg_support_form_email_choices($fields), $stored['email_field']),
        'support_form_subject_field' => $chosen(pg_support_form_subject_choices($fields), $stored['subject_field']),
    );
}

/**
 * pg_support_form_drawn_fields() of a form as it is stored now.
 *
 * @param int $page_id
 * @return array|null null where the section is not drawn
 */
function pg_support_form_opened($page_id)
{
    $fields = ((int) $page_id > 0) ? pg_support_form_fields($page_id) : array();

    return ($fields && pg_support_form_ready()) ? pg_support_form_drawn_fields(pg_support_form_normalize(pg_support_form_options(), $page_id), pg_support_form_boxes(), $fields) : null;
}

/**
 * The fields a refused save of Edit Page stored (pg_page_form_posted()),
 * kept for pg_support_form_section_html(): $posted sets them, the call
 * answers them.
 *
 * @param array|null $posted
 * @return array
 */
function pg_support_form_redraw($posted = null)
{
    static $kept = array();

    if ($posted !== null) {
        $kept = is_array($posted) ? $posted : array();
    }

    return $kept;
}

/**
 * The choice the section draws (pure): the stored one, or what a refused
 * save posted, so the switch and the lists come back as typed and not as
 * stored. An unticked switch is not posted, so it reads as off.
 *
 * @param array $stored pg_support_form_normalize()
 * @param array $posted pg_support_form_redraw()
 * @return array on, box_id, email_field, subject_field
 */
function pg_support_form_redraw_choice($stored, $posted)
{
    if (!is_array($posted) || empty($posted['support_form_card'])) {
        return $stored;
    }

    return array(
        'on'            => !empty($posted['support_form_on']),
        'box_id'        => max(0, (int) ($posted['support_form_box'] ?? 0)),
        'email_field'   => max(0, (int) ($posted['support_form_email_field'] ?? 0)),
        'subject_field' => max(0, (int) ($posted['support_form_subject_field'] ?? 0)),
    );
}

/**
 * A typed subject without conversation tags ("[#T123]", pure). The intake
 * threads a tagged mail into the conversation the tag names when its
 * customer has the sender's address, and a form's address is typed, not
 * vouched for: a tag kept would put the text into someone else's request.
 *
 * @param string $subject
 * @return string
 */
function pg_support_form_subject_untagged($subject)
{
    // A space in its place, so "[#T[#T1]2]" cannot leave a tag behind.
    return (string) preg_replace('/\[#T[0-9]+\]/', ' ', (string) $subject);
}

/**
 * The request's subject (pure): the subject field's answer without
 * conversation tags, else the form's name and the record's reference code;
 * at most 255 characters.
 *
 * @param string $answer
 * @param string $form_name
 * @param string $reference_code
 * @return string
 */
function pg_support_form_subject($answer, $form_name, $reference_code)
{
    $subject = trim(preg_replace('/\s+/u', ' ', pg_support_form_subject_untagged($answer)));

    if ($subject === '') {
        $subject = trim(trim((string) $form_name) . ' ' . trim((string) $reference_code));
    }

    return mb_substr($subject, 0, 255);
}

/**
 * The answers as a person reads them (pure): a field that points at a
 * record, a product or a page stores its code or id, which says nothing to
 * the team or to the customer, so each is named by its label; several in
 * one answer stay in their order. One that names nothing stays as stored.
 *
 * @param array    $rows     form_data rows: form_field_id, data
 * @param array    $kinds    pg_coll_field_kinds() of the form
 * @param callable $label_of (kind, code) => label or null
 *                           (pg_sw_feed_reference_label())
 * @return array
 */
function pg_support_form_rows_labelled(array $rows, array $kinds, $label_of)
{
    foreach ($rows as $key => $row) {
        $kind = $kinds[(int) $row['form_field_id']] ?? null;

        if (!$kind || !in_array($kind['kind'], array('reference', 'product', 'page'), true)) {
            continue;
        }

        $labels = array();

        foreach (explode(',', (string) $row['data']) as $code) {
            $code = trim($code);

            if ($code !== '') {
                $label = trim((string) call_user_func($label_of, $kind, $code));
                $labels[] = ($label !== '') ? $label : $code;
            }
        }

        $rows[$key]['data'] = implode(', ', $labels);
    }

    return $rows;
}

/**
 * The request's text (pure): one line per answered field, a field answered
 * on several lines below its label, a check box group's answers joined,
 * then the record's reference code.
 *
 * @param array  $rows           form_data rows: form_field_id, data
 * @param array  $labels         field id => label
 * @param string $reference_code
 * @param string $reference_label
 * @return string
 */
function pg_support_form_body($rows, $labels, $reference_code, $reference_label)
{
    $answers = array();

    foreach ((array) $rows as $row) {
        $id = (int) $row['form_field_id'];
        $data = trim(str_replace("\r\n", "\n", (string) $row['data']));

        if (($data === '') || !isset($labels[$id])) {
            continue;
        }

        $answers[$id] = isset($answers[$id]) ? $answers[$id] . ', ' . $data : $data;
    }

    $lines = array();

    foreach ($answers as $id => $data) {
        $lines[] = $labels[$id] . ':' . ((strpos($data, "\n") !== false) ? "\n" : ' ') . $data;
    }

    $lines[] = '';
    $lines[] = $reference_label . ': ' . $reference_code;

    return implode("\n", $lines);
}

/**
 * The fields whose answers the request's text lists (pure): every field
 * but an information block and an office use only field, which the
 * sender's own copy of the form's mail leaves out too
 * (pg_cf_email_body_fallback()); the request is the customer's and shown to
 * them on My Account. A file upload field lists its file's name.
 *
 * @param array $fields form_fields rows: id, label, name, type, office_use_only
 * @return array field id => label
 */
function pg_support_form_body_labels($fields)
{
    $labels = array();

    foreach ((array) $fields as $field) {
        if (((string) $field['type'] === 'information') || !empty($field['office_use_only'])) {
            continue;
        }

        $labels[(int) $field['id']] = pg_support_form_field_label($field);
    }

    return $labels;
}

/**
 * The request's address (pure): the chosen field's answer, else, left
 * empty by a signed-in visitor, their account's address, which the form's
 * own copy to the sender goes to as well (pg_cf_record_submitter_address()).
 *
 * @param string $answer     the address field's answer
 * @param string $user_email the record's user's address, '' for a guest
 * @return string lower case; not checked to be an address
 */
function pg_support_form_address($answer, $user_email)
{
    $answer = trim((string) $answer);

    return mb_strtolower(($answer !== '') ? $answer : trim((string) $user_email));
}

/**
 * The uploaded files a request carries (pure): in the form's order while
 * their bytes together stay within $max.
 *
 * @param array $files rows with size (bytes)
 * @param int   $max
 * @return array the rows taken, keys kept
 */
function pg_support_form_files_taken($files, $max)
{
    $taken = array();
    $total = 0;

    foreach ((array) $files as $key => $file) {
        $size = max(0, (int) ($file['size'] ?? 0));

        if ($total + $size > (int) $max) {
            continue;
        }

        $total += $size;
        $taken[$key] = $file;
    }

    return $taken;
}

/**
 * The mail a request is taken in as (pure): plain text in UTF-8, the
 * customer as its sender, a Message-ID of its own so a second run for the
 * same record is refused as a duplicate. No header marks it automatic;
 * no_answer asks for no automatic answer (ws_mail_auto_reply_allowed()).
 *
 * @param array $mail from_email, from_name, to, subject, text, message_id
 *                    (without brackets), date (unix time), attachments
 *                    (optional rows: name, type, content), sent as a
 *                    multipart mail the intake keeps as the card's files
 * @return string
 */
function pg_support_form_mail_raw($mail)
{
    $line = function ($value) {
        return trim(preg_replace('/[\r\n\t]+/', ' ', (string) $value));
    };
    $word = function ($value) use ($line) {
        $value = $line($value);

        return preg_match('/[^\x20-\x7e]/', $value) ? '=?UTF-8?B?' . base64_encode($value) . '?=' : $value;
    };
    $from_email = $line($mail['from_email'] ?? '');
    $from_name = $line($mail['from_name'] ?? '');
    $from = ($from_name !== '')
        ? (preg_match('/[^\x20-\x7e]/', $from_name) ? $word($from_name) : '"' . addcslashes($from_name, '"\\') . '"') . ' <' . $from_email . '>'
        : $from_email;

    $headers = array(
        'From: ' . $from,
        'To: ' . $line($mail['to'] ?? ''),
        'Subject: ' . $word($mail['subject'] ?? ''),
        'Date: ' . date('r', (int) ($mail['date'] ?? time())),
        'Message-ID: <' . $line($mail['message_id'] ?? '') . '>',
        'MIME-Version: 1.0',
    );

    if (!empty($mail['no_answer'])) {
        $headers[] = 'X-Auto-Response-Suppress: All';
    }

    $text = chunk_split(base64_encode(str_replace("\r\n", "\n", (string) ($mail['text'] ?? ''))), 76, "\r\n");
    $files = isset($mail['attachments']) ? array_values((array) $mail['attachments']) : array();

    if (!$files) {
        $headers[] = 'Content-Type: text/plain; charset=UTF-8';
        $headers[] = 'Content-Transfer-Encoding: base64';

        return implode("\r\n", $headers) . "\r\n\r\n" . $text;
    }

    $boundary = 'pg-form-' . md5((string) ($mail['message_id'] ?? '') . count($files));
    $headers[] = 'Content-Type: multipart/mixed; boundary="' . $boundary . '"';
    $body = '--' . $boundary . "\r\n"
        . "Content-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . $text;

    foreach ($files as $file) {
        // The name as RFC 2231 gives it, so a Turkish letter or a quote in it
        // survives; no line break can reach the header.
        $name = $line(str_replace(array('/', '\\'), '_', (string) ($file['name'] ?? '')));
        $name = ($name !== '') ? $name : 'file';
        $type = $line($file['type'] ?? '');
        $type = preg_match('#^[a-z0-9.+-]+/[a-z0-9.+-]+$#i', $type) ? strtolower($type) : 'application/octet-stream';

        $body .= '--' . $boundary . "\r\n"
            . 'Content-Type: ' . $type . "\r\n"
            . "Content-Disposition: attachment; filename*=UTF-8''" . rawurlencode($name) . "\r\n"
            . "Content-Transfer-Encoding: base64\r\n\r\n"
            . chunk_split(base64_encode((string) ($file['content'] ?? '')), 76, "\r\n");
    }

    return implode("\r\n", $headers) . "\r\n\r\n" . $body . '--' . $boundary . "--\r\n";
}

/**
 * Who a request is tied to (pure): the signed-in user who sent the form and
 * the record's contact, each only when its address is the request's, so an
 * address typed for someone else reaches no one's account.
 *
 * @param string $address       the request's address
 * @param int    $user_id       the record's user
 * @param string $user_email    that user's address
 * @param int    $contact_id    the record's contact
 * @param string $contact_email that contact's address
 * @return array contact_id, user_id
 */
function pg_support_form_tie($address, $user_id, $user_email, $contact_id, $contact_email)
{
    $address = mb_strtolower(trim((string) $address));
    $same = function ($other) use ($address) {
        return ($address !== '') && ($address === mb_strtolower(trim((string) $other)));
    };

    return array(
        'contact_id' => (((int) $contact_id > 0) && $same($contact_email)) ? (int) $contact_id : 0,
        'user_id'    => (((int) $user_id > 0) && $same($user_email)) ? (int) $user_id : 0,
    );
}

/**
 * Opens a submitted form's support request. Quiet: a form switched off, a
 * box gone, switched off or no longer a support box, or an address that is
 * not one opens nothing and stops nothing; a request the intake refuses
 * writes an activity-log line.
 *
 * @param int $page_id
 * @param int $form_id the record (forms.id)
 * @param bool $address_held the sender's address is over its limit for the
 *                     day: the request gets no automatic answer, from the box
 *                     or from a flow
 * @return int the conversation's id, 0 when none was opened
 */
function pg_support_form_request($page_id, $form_id, $address_held = false)
{
    $page_id = (int) $page_id;
    $form_id = (int) $form_id;
    $stored = pg_support_form_normalize(pg_support_form_options(), $page_id);

    if (!$stored['on'] || ($form_id <= 0) || !pg_support_form_ready()) {
        return 0;
    }

    $box = ws_mail_box($stored['box_id']);
    $record = db_item("SELECT id, user_id, contact_id, reference_code FROM forms WHERE id = '" . $form_id . "' AND page_id = '" . $page_id . "'");

    if (!$box || !pg_support_form_box_offered($box) || !$record) {
        return 0;
    }

    $rows = pg_support_form_rows_labelled(
        (array) db_items("SELECT form_field_id, data FROM form_data WHERE form_id = '" . $form_id . "' ORDER BY id"),
        pg_coll_field_kinds($page_id),
        'pg_sw_feed_reference_label');
    $answer = function ($field_id) use ($rows) {
        foreach ($rows as $row) {
            if (((int) $row['form_field_id'] === (int) $field_id) && (trim((string) $row['data']) !== '')) {
                return trim((string) $row['data']);
            }
        }

        return '';
    };
    $user = ((int) $record['user_id'] > 0) ? db_item("SELECT user_email FROM user WHERE user_id = '" . (int) $record['user_id'] . "'") : null;
    $address = pg_support_form_address($answer($stored['email_field']), (string) ($user['user_email'] ?? ''));

    if (!validate_email_address($address)) {
        return 0;
    }

    $fields = pg_support_form_fields($page_id);
    $labels = pg_support_form_body_labels(db_items(
        "SELECT id, label, name, type, office_use_only
        FROM form_fields
        WHERE (page_id = '" . $page_id . "') AND (form_type = 'custom')
        ORDER BY sort_order, id"));
    $name = '';

    // An uploaded file goes along as the mail's attachment, which the
    // intake keeps under the card as a file of the channel; the text names
    // it, also when it is too large to go.
    $files = (array) db_items(
        "SELECT form_data.form_field_id, files.id, files.name, files.type
        FROM form_data
        INNER JOIN files ON files.id = form_data.file_id
        INNER JOIN form_fields ON form_fields.id = form_data.form_field_id
        WHERE (form_data.form_id = '" . $form_id . "') AND (form_data.file_id > 0) AND (form_fields.type = 'file upload')
        ORDER BY form_data.id");

    $file_names = array();

    foreach ($files as $key => $file) {
        $file_names[(int) $file['form_field_id']] = (string) $file['name'];
        $path = function_exists('pg_file_present_path') ? pg_file_present_path($file) : FILE_DIRECTORY_PATH . '/' . $file['name'];
        $files[$key]['path'] = $path;
        $files[$key]['size'] = (($path !== '') && is_file($path)) ? (int) filesize($path) : -1;

        if ($files[$key]['size'] < 0) {
            unset($files[$key]);
        }
    }

    // A file upload field's row holds no text: its line names the file, in
    // the form's order.
    foreach ($rows as $key => $row) {
        if ((trim((string) $row['data']) === '') && isset($file_names[(int) $row['form_field_id']])) {
            $rows[$key]['data'] = $file_names[(int) $row['form_field_id']];
        }
    }

    $attachments = array();

    foreach (pg_support_form_files_taken($files, PG_SUPPORT_FORM_FILES_MAX) as $file) {
        $content = @file_get_contents($file['path']);

        if ($content !== false) {
            $attachments[] = array('name' => (string) $file['name'], 'type' => function_exists('mime_content_type') ? (string) @mime_content_type($file['path']) : '', 'content' => $content);
        }
    }

    foreach ($fields as $field) {
        if (($name === '') && ((string) $field['contact_field'] === 'first_name')) {
            $name = $answer($field['id']);
        }
    }

    foreach ($fields as $field) {
        if (((string) $field['contact_field'] === 'last_name') && ($answer($field['id']) !== '')) {
            $name = trim($name . ' ' . $answer($field['id']));
        }
    }

    $contact = ((int) $record['contact_id'] > 0) ? db_item("SELECT email_address FROM contacts WHERE id = '" . (int) $record['contact_id'] . "'") : null;
    $form_name = (string) db_value("SELECT form_name FROM custom_form_pages WHERE page_id = '" . $page_id . "'");
    $reference_code = (string) $record['reference_code'];

    $raw = pg_support_form_mail_raw(array(
        'from_email' => $address,
        'from_name'  => $name,
        'to'         => (string) $box['address'],
        'subject'    => pg_support_form_subject($stored['subject_field'] ? $answer($stored['subject_field']) : '', $form_name, $reference_code),
        'text'       => pg_support_form_body($rows, $labels, $reference_code, lang('Reference Code')),
        'message_id' => 'pg-form-' . $form_id . '@' . pg_mail_hostname(),
        'date'       => time(),
        'attachments' => $attachments,
        'no_answer'  => (bool) $address_held,
    ));

    try {
        $result = ws_mail_ingest($raw, $box, array(
            'tie' => pg_support_form_tie($address, (int) $record['user_id'], (string) ($user['user_email'] ?? ''), (int) $record['contact_id'], (string) ($contact['email_address'] ?? '')),
            // The request's list label leads back to the record.
            'source' => 'form',
            'source_id' => $form_id,
            'address_held' => (bool) $address_held,
        ));
    } catch (Throwable $error) {
        $result = array('status' => 'refused', 'reason' => 'error', 'conversation_id' => 0);
    }

    if (!in_array($result['status'], array('stored', 'duplicate'), true)) {
        log_activity(pg_log_lang(array('string' => 'submitted form ({var:1}) opened no support request: {var:2}', 'vars' => array($reference_code, trim($result['status'] . ' ' . $result['reason'])))));

        return 0;
    }

    return (int) ($result['conversation_id'] ?? 0);
}

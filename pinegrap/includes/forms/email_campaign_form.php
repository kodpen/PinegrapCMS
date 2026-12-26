<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The e-mail campaign form parts shared by the create and the edit screens
 * (add_email_campaign.php, edit_email_campaign.php): the screen layout (form
 * column, sticky status column, sticky save bar), the message card with its
 * Subject and Format rows, the sender card, and the delivery schedule and
 * CAN-SPAM purpose cards of the status column. A read-only flag prints the
 * stored values as text, for a completed campaign. The screens keep what differs: the
 * format choice and body, the recipients, the status and progress boxes,
 * every query, the INSERT/UPDATE and the redirect.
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
 * One card of the campaign form, straight in its column (the form column's
 * or the status column's), so it takes the look's card.
 *
 * @param string $title  Translated, escaped card title
 * @param string $body   Markup inside the card body's row
 * @return string
 */
function pg_email_campaign_card($title, $body)
{
    return
        '<div class="card mb-7">
            <h2 class="card-header bg-reset border-0 pg-title-section">
                ' . $title . '
            </h2>
            <div class="card-body pt-0">
                <div class="row">
                    ' . $body . '
                </div>
            </div>
        </div>';
}

/**
 * The screen row: the form column with the cards the operator fills, the
 * status column (written after it, so on a narrow screen the form comes
 * first) with a sticky box of what is read, and the sticky save bar.
 *
 * @param string $form     Cards of the form column
 * @param string $side     Cards of the status column; '' leaves it out
 * @param string $buttons  Buttons of the save bar; '' leaves it out
 *                         (a completed campaign is only read)
 * @return string
 */
function pg_email_campaign_layout($form, $side, $buttons)
{
    $html =
        '<div class="row">
            <div class="col-12 ' . (($side !== '') ? 'lg:col-8 2xl:col-9 ' : '') . 'order-1">
                ' . $form . '
            </div>';

    if ($side !== '') {
        $html .= '
            <div class="col-12 lg:col-4 2xl:col-3 order-2">
                <div class="position-sticky" style="top:3.3rem;">
                    ' . $side . '
                </div>
            </div>';
    }

    if ($buttons !== '') {
        $html .= '
            <div class="col-12 order-3 position-sticky" style="bottom:0; z-index:3;">
                <nav class="buttons navigation text-center mb-7" aria-label="' . h(lang('data edit buttons')) . '">
                    <div class="container">
                        <div class="btn-group flex-wrap justify-content-center">
                            ' . $buttons . '
                        </div>
                    </div>
                </nav>
            </div>';
    }

    return $html . '
        </div>';
}

/**
 * The Subject row: an input, or the stored subject as text.
 *
 * @param string $subject
 * @param bool   $readonly
 * @return string
 */
function pg_email_campaign_subject_row($subject, $readonly = false)
{
    if ($readonly) {
        $field = '<p>' . h($subject) . '</p>';
    } else {
        $field = '<input value="' . h($subject) . '" type="text" name="subject" placeholder="' . lang('Subject') . '" maxlength="255" id="subject" class="form-control" required />';
    }

    // A read-only value has no field, so its heading is no label.
    $heading = $readonly
        ? '<div class="form-label">' . lang('Subject') . '</div>'
        : '<label for="subject" class="form-label">' . lang('Subject') . '</label>';

    return
        '<div class="col-12 my-3">
            ' . $heading . '
            ' . $field . '
        </div>';
}

/**
 * The Format row. Create passes its format radios with the body rows they
 * open; edit passes the stored format's name with $fixed, as a format
 * cannot change after creation.
 *
 * @param string $content  Choice markup, or the translated format name
 * @param bool   $fixed
 * @return string
 */
function pg_email_campaign_format_row($content, $fixed = false)
{
    if ($fixed) {
        return
            '<div class="col-12 my-3">
                <div class="form-label">' . lang('Format') . '</div>
                <p>' . $content . '</p>
            </div>';
    }

    return
        '<div class="col-12 my-1">
            <fieldset>
                <legend class="form-label fs-md">' . lang('Format') . '</legend>
                ' . $content . '
            </fieldset>
        </div>';
}

/**
 * The 'E-Mail Message' card: Subject, Format and what the screen adds
 * after them (edit's body).
 *
 * @param string $subject_row  pg_email_campaign_subject_row()
 * @param string $format_row   pg_email_campaign_format_row()
 * @param string $extra        Rows printed after Format
 * @return string
 */
function pg_email_campaign_message_card($subject_row, $format_row, $extra = '')
{
    return pg_email_campaign_card(lang('E-Mail Message'), $subject_row . $format_row . $extra);
}

/**
 * The 'Sender' card: from name, from address, reply-to address.
 *
 * @param array $values    from_name, from_email_address, reply_email_address
 * @param bool  $readonly
 * @return string
 */
function pg_email_campaign_from_card($values, $readonly = false)
{
    $values += array(
        'from_name' => '',
        'from_email_address' => '',
        'reply_email_address' => '',
    );

    $fields = array();

    foreach (array('from_name', 'from_email_address', 'reply_email_address') as $name) {
        if ($readonly) {
            $fields[$name] = '<p>' . h($values[$name]) . '</p>';
        } elseif ($name == 'from_name') {
            $fields[$name] = '<input value="' . h($values[$name]) . '" type="text" class="pg-input" id="from_name" name="from_name" maxlength="100" />';
        } else {
            $fields[$name] = '<input value="' . h($values[$name]) . '" type="text" class="pg-input" id="' . $name . '" name="' . $name . '" maxlength="100"' . (($name == 'from_email_address') ? ' required' : '') . ' inputmode="email" data-inputmask-alias="email"/>';
        }
    }

    // A read-only value has no field, so its heading is no label.
    $label = function ($for, $text) use ($readonly) {
        return $readonly
            ? '<div class="form-label">' . $text . '</div>'
            : '<label class="form-label pg-field-label" for="' . $for . '">' . $text . '</label>';
    };

    return pg_email_campaign_card(
        lang('Sender'),
        '<div class="col-12 my-3">
            ' . $label('from_name', lang('From Name')) . '
            ' . $fields['from_name'] . '
        </div>
        <div class="col-12 md:col-6 my-3">
            ' . $label('from_email_address', lang('From E-mail Address')) . '
            ' . $fields['from_email_address'] . '
        </div>
        <div class="col-12 md:col-6 my-3">
            ' . $label('reply_email_address', lang('Reply to E-mail Address')) . '
            ' . $fields['reply_email_address'] . '
        </div>');
}

/**
 * A value row (Design examples › Value rows): an icon tile, the row's name
 * and what it holds in one line, for a value that is read, not changed.
 *
 * @param string $tone  icon tile tone (pg-tone-<tone>)
 * @param string $icon  Bootstrap icon class
 * @param string $name  translated name, escaped here
 * @param string $line  the value as HTML, already escaped
 * @return string
 */
function pg_email_campaign_value_row($tone, $icon, $name, $line)
{
    return '<div class="pg-value-row">'
        . '<span class="pg-icon-tile pg-tone-' . h($tone) . '" aria-hidden="true"><i class="bi ' . h($icon) . '"></i></span>'
        . '<span class="pg-value-row-text"><span class="pg-value-row-name">' . h($name) . '</span><span class="pg-value-row-line text-break">' . $line . '</span></span>'
        . '</div>';
}

/**
 * The 'When to send' card with the start time, printed only when the
 * e-mail campaign job runs on the server (else a campaign is sent by hand).
 *
 * @param string    $start_time  Stored 'Y-m-d H:i:s' value, '' for none
 * @param bool      $readonly
 * @param bool|null $enabled     null asks email_campaign_job_enabled()
 * @param string|null $typed     text the field shows as it was typed (a
 *                               refused send time), instead of $start_time
 * @param bool      $waits       New Campaign: says the time waits for Status
 *                               "Scheduled", the name it has while the job is
 *                               on (a new campaign is stored paused)
 * @return string
 */
function pg_email_campaign_schedule_card($start_time, $readonly = false, $enabled = null, $typed = null, $waits = false)
{
    if ($enabled === null) {
        $enabled = email_campaign_job_enabled();
    }

    if (!$enabled) {
        return '';
    }

    // No send time: the zero date, or 1000-01-01, the column's default and
    // the "no time" the API and the flows store (as the campaigns list reads
    // it, pg_messages_campaign_start_time()).
    if ((strpos((string) $start_time, '0000-00-00') === 0) || (strpos((string) $start_time, '1000-01-01') === 0)) {
        $start_time = '';
    }

    if ($readonly) {
        if ($start_time == '') {
            $field = '<p>' . lang('Immediately') . '</p>';
        } else {
            $field = '<p>' . prepare_form_data_for_output($start_time, 'date and time') . '</p>';
        }
    } else {
        $value = is_string($typed) ? h($typed) : prepare_form_data_for_output($start_time, 'date and time');
        $help = lang('Leave blank to send as soon as possible.');

        if ($waits) {
            $help .= ' ' . lang('Nothing goes out before Status is set to Scheduled on the next screen.');
        }

        $field =
            '<input value="' . $value . '" type="text" maxlength="19" class="pg-input" id="start_time" name="start_time" data-pg-datetime aria-describedby="start_time_help" />
            <div class="pg-field-help" id="start_time_help">' . $help . '</div>
            ' . get_date_time_picker_format() . pg_fields_script();
    }

    return pg_email_campaign_card(
        lang('When to send'),
        '<div class="col-12 my-3">
            ' . ($readonly ? '<div class="form-label">' . lang('Date and time to send') . '</div>' : '<label class="form-label pg-field-label" for="start_time">' . lang('Date and time to send') . '</label>') . '
            ' . $field . '
        </div>');
}

/**
 * A posted send time checked: '' (blank) is as soon as possible, a date and
 * time is the column value; anything else is an error, as storing it put the
 * zero date in the column, which the campaign job reads as due at once.
 *
 * @param mixed $text  the posted start_time
 * @return array  value (column value, '' for none), error ('' when right)
 */
function pg_email_campaign_start_time($text)
{
    $text = is_string($text) ? trim($text) : '';

    if ($text === '') {
        return array('value' => '', 'error' => '');
    }

    if (!validate_date_and_time($text)) {
        return array('value' => '', 'error' => lang('The send time is not a date and time. Pick it with the calendar or leave it blank.'));
    }

    return array('value' => (string) prepare_form_data_for_input($text, 'date and time'), 'error' => '');
}

/**
 * The 'What kind of message is it?' card, the purpose as defined by the
 * CAN-SPAM Act: commercial or transactional choice cards, or the stored
 * purpose as text.
 *
 * @param string $purpose   'commercial'; anything else checks transactional
 * @param bool   $readonly
 * @return string
 */
function pg_email_campaign_purpose_card($purpose, $readonly = false)
{
    $choices = pg_email_campaign_purpose_choices();

    if ($readonly) {
        $choice = $choices[($purpose == 'commercial') ? 'commercial' : 'transactional'];
        $field = '<div class="form-label">' . lang('Purpose') . '</div>
            <p>' . h($choice['title']) . ' <span class="pg-text-meta">(' . h($choice['law']) . ')</span></p>';
    } else {
        // The look's choice cards (Design examples › Choice cards): a card
        // a purpose, named by what the message is, with who gets it in one
        // line and the law's word as the card's note. The radios keep their
        // name, values and ids.
        $cards = '';

        foreach ($choices as $value => $choice) {
            $checked = (($value == 'commercial') === ($purpose == 'commercial')) ? ' checked="checked"' : '';

            $cards .=
                '<div class="form-field form-field-card">
                    <input class="radio" type="radio" name="purpose" id="purpose_' . $value . '" value="' . $value . '"' . $checked . ' aria-describedby="purpose_' . $value . '_help">
                    <label class="pg-start-head" for="purpose_' . $value . '"><span class="pg-icon-tile pg-tone-' . $choice['tone'] . '" aria-hidden="true"><i class="bi ' . $choice['icon'] . '"></i></span><strong>' . h($choice['title']) . '</strong><span class="pg-start-mark" aria-hidden="true"><i class="bi bi-check"></i></span></label>
                    <div class="form-text" id="purpose_' . $value . '_help">' . h($choice['line']) . '<span class="d-block pg-start-note">' . h($choice['law']) . '</span></div>
                </div>';
        }

        $field =
            '<fieldset>
            <legend class="visually-hidden">' . lang('Purpose') . '</legend>
            <div class="pg-start pg-start-choice pg-campaign-purpose">
                ' . $cards . '
            </div>
            <div class="pg-field-help">' . lang('Use transactional only for real transaction and relationship notices (service outage, terms change, delivery schedule); promotional text is sent as commercial.') . '</div>
            </fieldset>';
    }

    return pg_email_campaign_card(
        lang('What kind of message is it?'),
        '<div class="col-12 my-3">
            ' . $field . '
        </div>');
}

/**
 * The two purposes in plain words: what the message is, who in the chosen
 * groups gets it, and the law's word (CAN-SPAM) the list and reports use.
 *
 * @return array value => title, line, law, icon, tone
 */
function pg_email_campaign_purpose_choices()
{
    return array(
        'commercial' => array(
            'title' => lang('Offers and news'),
            'line'  => lang('Only contacts who agreed to receive e-mail get it.'),
            'law'   => lang('Commercial'),
            'icon'  => 'bi-megaphone',
            'tone'  => 'violet',
        ),
        'transactional' => array(
            'title' => lang('A notice about an order or account'),
            'line'  => lang('Every contact in the chosen groups gets it, agreed or not.'),
            'law'   => lang('Transactional'),
            'icon'  => 'bi-receipt',
            'tone'  => 'blue',
        ),
    );
}

/**
 * The field problems of a posted campaign, keyed by field name: Subject and
 * From E-mail Address are required, the sender, reply-to and BCC addresses
 * must be addresses. Reply-to and BCC may be blank; BCC is checked only when
 * it is posted (automatic campaigns). A value sent as an array counts as not
 * given.
 *
 * @param array $values  subject, from_email_address, reply_email_address,
 *                       bcc_email_address (optional)
 * @return array  field name => translated message; empty when all pass
 */
function pg_email_campaign_field_errors($values)
{
    $text = function ($name) use ($values) {
        return (isset($values[$name]) && is_scalar($values[$name])) ? trim((string) $values[$name]) : '';
    };

    $errors = array();

    if ($text('subject') === '') {
        $errors['subject'] = lang('Enter a subject.');
    }

    if ($text('from_email_address') === '') {
        $errors['from_email_address'] = lang('Enter the sender e-mail address.');
    } elseif (!validate_email_address($text('from_email_address'))) {
        $errors['from_email_address'] = lang('The sender e-mail address is not valid.');
    }

    if (($text('reply_email_address') !== '') && !validate_email_address($text('reply_email_address'))) {
        $errors['reply_email_address'] = lang('The reply-to e-mail address is not valid.');
    }

    if (array_key_exists('bcc_email_address', $values) && ($text('bcc_email_address') !== '') && !validate_email_address($text('bcc_email_address'))) {
        $errors['bcc_email_address'] = lang('The BCC e-mail address is not valid.');
    }

    return $errors;
}

/**
 * Why a campaign's body may not be saved: a plain text one with nothing
 * written mails every recipient a blank message. An HTML body has its own
 * checks.
 *
 * @param string $format plain_text or html
 * @param mixed  $body
 * @return string translated message, '' when it may
 */
function pg_email_campaign_body_error($format, $body)
{
    return (((string) $format === 'plain_text') && (trim((string) $body) === '')) ? lang('Type the e-mail body.') : '';
}

/**
 * A posted text field (from name, body, send_to) as a string: a missing field
 * or one posted as an array (from_name[]=x) is ''.
 *
 * @param array  $post
 * @param string $name
 * @return string
 */
function pg_email_campaign_posted_text($post, $name)
{
    return (isset($post[$name]) && is_string($post[$name])) ? $post[$name] : '';
}

/**
 * A posted status, format or purpose when the form offers it, else null.
 * The status column also holds 'complete', which only sending sets.
 *
 * @param string $kind   status, format or purpose
 * @param mixed  $value
 * @return string|null
 */
function pg_email_campaign_allowed_value($kind, $value)
{
    $allowed = array(
        'status' => array('ready', 'paused', 'cancelled'),
        'format' => array('plain_text', 'html'),
        'purpose' => array('commercial', 'transactional'),
    );

    if (!is_string($value) || !isset($allowed[$kind]) || !in_array($value, $allowed[$kind], true)) {
        return null;
    }

    return $value;
}

/**
 * The refusals of New campaign and Edit Campaign, listed above the form that is drawn again
 * with what was posted; '' when there is none.
 *
 * @param array $errors  Messages (already translated), keyed by field
 * @return string
 */
function pg_email_campaign_refusals_alert($errors)
{
    if (!$errors) {
        return '';
    }

    $items = '';

    foreach ($errors as $message) {
        $items .= '<li>' . h($message) . '</li>';
    }

    return '<div class="alert theme-danger" role="alert"><ul class="mb-0">' . $items . '</ul></div>';
}

/**
 * The fields of Edit Campaign compared with what the form was drawn with; the
 * status has a field of its own (status_was).
 *
 * @return array field => kind (includes/fn/form_opened_values.php)
 */
function pg_email_campaign_form_opened_kinds()
{
    return array('subject' => 'text', 'from_name' => 'text', 'from_email_address' => 'text', 'reply_email_address' => 'text', 'bcc_email_address' => 'text',
        'purpose' => 'text', 'start_time' => 'date', 'body' => 'text', 'html_body' => 'text');
}

/**
 * What the form of a stored campaign holds, only the fields it draws.
 *
 * @param array $campaign  email_campaigns row
 * @param bool  $scheduled the form has a send time (email_campaign_job_enabled())
 * @return array field => value, the send time as it is stored, '' for none
 */
function pg_email_campaign_form_drawn($campaign, $scheduled)
{
    $drawn = array_intersect_key($campaign, array_flip(array('subject', 'from_name', 'from_email_address', 'reply_email_address')));
    $drawn['purpose'] = ($campaign['purpose'] == 'commercial') ? 'commercial' : 'transactional';
    $kind = pg_campaign_content_kind($campaign['format'], $campaign['page_id']);

    if ($campaign['type'] == 'automatic') {
        $drawn['bcc_email_address'] = $campaign['bcc_email_address'];
    }

    if ($scheduled) {
        $drawn['start_time'] = (pg_messages_campaign_start_time($campaign['start_time']) > 0) ? $campaign['start_time'] : '';
    }

    if ($kind === 'text') {
        $drawn['body'] = $campaign['body'];
    } elseif ($kind === 'html') {
        $drawn['html_body'] = pg_campaign_content_without_footer($campaign['body']);
    }

    return $drawn;
}

/**
 * The posted campaign with each field nobody changed on the form holding
 * what is stored now.
 *
 * @param array $post
 * @param array $drawn pg_email_campaign_form_drawn() of the campaign as it is now
 * @return array
 */
function pg_email_campaign_form_keep($post, $drawn)
{
    $compared = $post;
    $time = pg_email_campaign_start_time($post['start_time'] ?? '');

    // A text that is no date and time counts as changed, and is refused.
    $compared['start_time'] = ($time['error'] === '') ? $time['value'] : $post['start_time'];
    $kept = pg_form_opened_keep($compared, $drawn, pg_email_campaign_form_opened_kinds());

    foreach ($kept as $field => $value) {
        if ($value !== ($compared[$field] ?? null)) {
            $post[$field] = (($field === 'start_time') && ($value !== '')) ? prepare_form_data_for_output($value, 'date and time') : $value;
        }
    }

    return $post;
}

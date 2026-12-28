<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The mail-merge fields (^^first_name^^) a campaign fills when it is sent,
 * by its kind: the one list the senders (email_campaign_job.php,
 * send_email_campaign.php), the web version and the warnings read. And the
 * fields of a campaign's text that its kind cannot fill, which every
 * recipient reads as they are written (replace_variables()): where each
 * stands, what is read there, and the field probably meant.
 *
 * Loaded where it is needed (require_once), not by functions.php.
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
 * The names of the fields a kind of campaign fills at its send. A field is
 * added here and given its value in pg_campaign_merge_fields(). An SMS
 * campaign fills none: its text goes to the queue as it is stored
 * (pg_sms_campaign_queue()). Pure.
 *
 * @param string $channel email or sms
 * @param string $type    manual or automatic (email_campaigns.type)
 * @param string $action  what made an automatic campaign
 * @return string[]
 */
function pg_campaign_merge_field_names($channel, $type = 'manual', $action = '')
{
    if ((string) $channel === 'sms') {
        return array();
    }

    $names = array_column(pg_mail_merge_contact_fields(null), 'name');

    if ((string) $type !== 'automatic') {
        return $names;
    }

    $names[] = 'action_date_and_time';

    if ((string) $action === 'calendar_event_reserved') {
        array_push($names, 'calendar_event_date_and_time_range', 'calendar_event_start_date_and_time', 'calendar_event_end_date_and_time');
    } elseif ((string) $action === 'order_abandoned') {
        $names[] = 'order_reference_code';
    }

    return $names;
}

/**
 * The fields of an e-mail campaign for one recipient, with their values.
 *
 * @param array      $campaign type, action, action_item_id,
 *                             calendar_event_recurrence_number,
 *                             created_timestamp, order_reference_code
 * @param array|null $contact  the recipient's contact, null for none
 * @return array replace_variables() fields, name first
 */
function pg_campaign_merge_fields(array $campaign, $contact)
{
    $names = pg_campaign_merge_field_names('email', $campaign['type'] ?? '', $campaign['action'] ?? '');
    $values = array_column(pg_mail_merge_contact_fields($contact), 'data', 'name');
    $types = array('action_date_and_time' => 'date and time', 'calendar_event_start_date_and_time' => 'date and time', 'calendar_event_end_date_and_time' => 'date and time');

    if (in_array('action_date_and_time', $names, true)) {
        $values['action_date_and_time'] = date('Y-m-d H:i:s', (int) ($campaign['created_timestamp'] ?? 0));
    }

    if (in_array('calendar_event_date_and_time_range', $names, true)) {
        $event = pg_calendar_event_reserved($campaign['action_item_id'], $campaign['calendar_event_recurrence_number']);

        foreach (array('date_and_time_range', 'start_date_and_time', 'end_date_and_time') as $part) {
            $values['calendar_event_' . $part] = is_array($event) ? (string) ($event[$part] ?? '') : '';
        }
    }

    $values['order_reference_code'] = (string) ($campaign['order_reference_code'] ?? '');

    return array_map(function ($name) use ($values, $types) {
        return array('name' => $name, 'data' => (string) ($values[$name] ?? ''), 'type' => $types[$name] ?? '');
    }, $names);
}

/**
 * The words of a piece of a campaign as a person reads them: without tags,
 * entities as their letters, on one line. Pure.
 *
 * @param string $text
 * @param bool   $html
 * @return string
 */
function pg_campaign_field_words($text, $html)
{
    $text = $html ? html_entity_decode(strip_tags((string) $text), ENT_QUOTES, 'UTF-8') : (string) $text;

    return trim((string) preg_replace('/\s+/', ' ', str_replace("\xC2\xA0", ' ', $text)));
}

/**
 * The known field a name was probably meant to be, '' for none: another
 * case, a space, hyphen or nothing for the underscore, or one or two
 * letters wrong or changed about. Pure.
 *
 * @param string   $name
 * @param string[] $known pg_campaign_merge_field_names()
 * @return string
 */
function pg_campaign_field_meant($name, array $known)
{
    // A Turkish keyboard's ı and İ are the i of a field's name.
    $plain = function ($text) {
        return (string) preg_replace('/[\s_-]+/', '', mb_strtolower(str_replace(array('ı', 'İ'), 'i', (string) $text), 'UTF-8'));
    };
    $letters = function ($text) {
        return count_chars($text, 1);
    };
    $typed = $plain($name);
    $best = '';
    $least = 3;

    if (($typed === '') || (strlen($typed) > 60)) {
        return '';
    }

    foreach ($known as $field) {
        $right = $plain($field);
        $distance = levenshtein($typed, $right);

        // Two letters changed about are one slip.
        if (($distance === 2) && ($letters($typed) == $letters($right))) {
            $distance = 1;
        }

        // In a short word every other word is two letters away.
        $allowed = (strlen($right) > 6) ? 2 : (($typed[0] === $right[0]) ? 1 : 0);

        if (($distance <= $allowed) && ($distance < $least)) {
            $best = $field;
            $least = $distance;
        }
    }

    return $best;
}

/**
 * The attribute a place of an HTML text stands in: null for the text
 * between tags. Pure.
 *
 * @param string $html
 * @param int    $offset
 * @return array|null name (small letters, '' when it cannot be told), value
 */
function pg_campaign_field_attribute($html, $offset)
{
    $before = substr($html, 0, $offset);
    $open = strrpos($before, '<');
    $close = strrpos($before, '>');

    if (($open === false) || (($close !== false) && ($close > $open)) || !preg_match('/\G<[a-z]/i', $html, $match, 0, $open)) {
        return null;
    }

    $end = strpos($html, '>', $offset);
    $tag = substr($html, $open, (($end === false) ? strlen($html) : $end) - $open);

    preg_match_all('/([a-z][a-z0-9:-]*)\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+))/i', $tag, $attributes, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

    foreach ($attributes as $attribute) {
        $from = $open + $attribute[0][1];

        if (($offset >= $from) && ($offset < $from + strlen($attribute[0][0]))) {
            return array('name' => strtolower($attribute[1][0]), 'value' => (string) end($attribute)[0]);
        }
    }

    return array('name' => '', 'value' => '');
}

/**
 * The fields of one text that are not filled, read as replace_variables()
 * reads them. Each is where it stands (place): the given one, or link,
 * picture (its address) or code (another attribute of a tag). Pure.
 *
 * @param string   $text
 * @param bool     $html
 * @param string[] $known the fields filled
 * @param string   $place subject or text
 * @return array[] field, place, reads, suggestion
 */
function pg_campaign_unfilled_in($text, $html, array $known, $place)
{
    $text = (string) $text;
    $found = array();

    if ((strpos($text, '^^') === false) && (!$html || (stripos($text, '%5E%5E') === false))) {
        return array();
    }

    // Nobody reads a comment or a style sheet.
    $hidden = array();

    if ($html && preg_match_all('#<!--.*?-->|<(style|script)\b.*?</\1>#is', $text, $matches, PREG_OFFSET_CAPTURE)) {
        $hidden = $matches[0];
    }

    // A [[...||...]] part whose first field is not known stays whole.
    $parts = array();

    preg_match_all('/\[\[(.*?\^\^(.*?)\^\^.*?)(\|\|(.*?))?\]\]/si', $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

    foreach ($matches as $match) {
        if (!in_array($match[2][0], $known, true)) {
            $parts[] = array('at' => $match[0][1], 'end' => $match[0][1] + strlen($match[0][0]), 'text' => $match[0][0], 'field_at' => $match[2][1] - 2);
        }
    }

    $words = function ($piece, $field) use ($html, $known) {
        // A field that is filled stands as "…" in what is read.
        foreach (array_diff($known, array($field)) as $name) {
            $piece = preg_replace('/\^\^' . preg_quote($name, '/') . '\^\^(%%.*?%%)?/', '…', $piece);
        }

        return mb_strimwidth(pg_campaign_field_words($piece, $html), 0, 200, '…', 'UTF-8');
    };

    $add = function ($name, $piece, $at) use (&$found, $text, $html, $known, $place, $hidden, $parts, $words) {
        foreach ($hidden as $range) {
            if (($at >= $range[1]) && ($at < $range[1] + strlen($range[0]))) {
                return;
            }
        }

        $field = pg_campaign_field_words($name, $html);
        $entry = array('field' => $field, 'place' => $place, 'reads' => '', 'suggestion' => pg_campaign_field_meant($field, $known));
        $part = null;

        foreach ($parts as $candidate) {
            if (($at >= $candidate['at']) && ($at < $candidate['end'])) {
                $part = $candidate;
            }
        }

        $whole = ($part !== null) ? $words($part['text'], $field) : $words($piece, $field);
        $attribute = $html ? pg_campaign_field_attribute($text, $at) : null;

        if ($attribute !== null) {
            $places = array('href' => 'link', 'src' => 'picture', 'background' => 'picture', 'alt' => $place, 'title' => $place);
            $in = array('place' => $places[$attribute['name']] ?? 'code', 'reads' => ($attribute['value'] !== '') ? $words($attribute['value'], $field) : $whole);
            $found[] = array_merge($entry, $in);

            // The brackets around the tag are read in the text.
            if (($part === null) || ($part['field_at'] !== $at)) {
                return;
            }
        } elseif (!$html && ($place === 'text')) {
            // An address written out in a plain text.
            preg_match('/\S*$/D', substr($text, 0, $at), $before);
            $address = $before[0] . $piece . substr($text, $at + strlen($piece), strcspn($text, " \r\n\t", $at + strlen($piece)));

            if (preg_match('#^\W*(https?://|www\.)#i', $address)) {
                $found[] = array_merge($entry, array('place' => 'link', 'reads' => $words(ltrim($address, '<("\''), $field)));

                return;
            }
        }

        $entry['reads'] = $whole;
        $found[] = $entry;
    };

    // Whether what stands between two ^^ is a field somebody wrote: "^^" is
    // a smile too, and two of them have a sentence between them.
    $is_field = function ($name) use ($html, $known) {
        $plain = pg_campaign_field_words($name, $html);

        if (!preg_match('/[\p{L}\p{N}]/u', $plain) || (strlen($plain) > 100)) {
            return false;
        }

        return (preg_match('/^\s|\s$/', $name) !== 1) || (strpos($plain, ' ') === false) || (pg_campaign_field_meant($plain, $known) !== '');
    };

    preg_match_all('/\^\^(.*?)\^\^(%%(.*?)%%)?/i', $text, $tokens, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
    $starts = array();
    $real = array();
    $taken = array();

    foreach ($tokens as $token) {
        $at = $token[0][1];
        $starts[$at] = true;
        $filled = in_array($token[1][0], $known, true);

        if ($filled || $is_field($token[1][0])) {
            $real[$at] = true;
        }

        if ($filled) {
            $taken[$at + 2 + strlen($token[1][0])] = true;
        }

        if (!$filled && isset($real[$at])) {
            $add($token[1][0], $token[0][0], $at);
        }
    }

    // A ^^ left over earlier on the line takes the opening one of a field,
    // which is then not filled, known or not.
    preg_match_all('/\^\^(?=([\w-]+)\^\^)/u', $text, $left, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

    foreach ($left as $token) {
        $at = $token[0][1];

        // The words between two fields are no field.
        if (!isset($starts[$at]) && !isset($real[$at + 2 + strlen($token[1][0])])) {
            // The ^^ that closes a filled field goes with it.
            $add($token[1][0], (isset($taken[$at]) ? '' : '^^') . $token[1][0] . '^^', $at);
        }
    }

    // A field stored percent-encoded in a tag is no field to the send.
    if ($html) {
        preg_match_all('/%5E%5E([\w%-]{1,100}?)%5E%5E/i', $text, $encoded, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

        foreach ($encoded as $token) {
            if (pg_campaign_field_attribute($text, $token[0][1]) !== null) {
                $add(rawurldecode($token[1][0]), $token[0][0], $token[0][1]);
            }
        }
    }

    return $found;
}

/**
 * Every field of a campaign its kind does not fill, each once for a place
 * and what is read there; the subject's first. Pure.
 *
 * A suggestion that is the field itself: the name is right, but as it is
 * written there (a letter in bold, a ^^ before it) it is not filled.
 *
 * @param string $channel  email or sms
 * @param array  $campaign type, action, subject, body, format (e-mail);
 *                         body (SMS)
 * @return array[] field, place (subject, text, link, picture, code), reads,
 *                 suggestion ('' for none)
 */
function pg_campaign_unfilled_fields($channel, array $campaign)
{
    $known = pg_campaign_merge_field_names($channel, $campaign['type'] ?? 'manual', $campaign['action'] ?? '');
    $html = ((string) $channel !== 'sms') && ((string) ($campaign['format'] ?? '') === 'html');
    $found = array_merge(
        ((string) $channel === 'sms') ? array() : pg_campaign_unfilled_in($campaign['subject'] ?? '', false, $known, 'subject'),
        pg_campaign_unfilled_in($campaign['body'] ?? '', $html, $known, 'text')
    );
    $once = array();

    foreach ($found as $entry) {
        $once[implode("\n", $entry)] = $entry;
    }

    return array_values($once);
}

/**
 * The marks of the unfilled fields a screen has shown, posted back with it:
 * a send waits once for the person to read those not shown yet. Pure.
 *
 * @param array $unfilled pg_campaign_unfilled_fields()
 * @return string
 */
function pg_campaign_unfilled_marks(array $unfilled)
{
    return implode('.', array_map(function ($entry) {
        return substr(sha1($entry['field'] . "\n" . $entry['place'] . "\n" . $entry['reads']), 0, 10);
    }, $unfilled));
}

/**
 * Whether one of the unfilled fields was not shown yet. Pure.
 *
 * @param array $unfilled
 * @param mixed $shown    the marks posted (pg_campaign_unfilled_marks())
 * @return bool
 */
function pg_campaign_unfilled_unread(array $unfilled, $shown)
{
    $marks = array_filter(explode('.', pg_campaign_unfilled_marks($unfilled)), 'strlen');

    return array_diff($marks, explode('.', is_string($shown) ? $shown : '')) !== array();
}

/**
 * The fields as a person writes them: ^^name^^, ^^first_name^^.
 *
 * @param string[] $names
 * @return string
 */
function pg_campaign_fields_written(array $names)
{
    return $names ? '^^' . implode('^^, ^^', $names) . '^^' : '';
}

/**
 * The help under a campaign's text: the fields that work in it. Plain text.
 *
 * @param string $channel
 * @param string $type
 * @param string $action
 * @return string
 */
function pg_campaign_fields_help($channel, $type = 'manual', $action = '')
{
    $names = pg_campaign_merge_field_names($channel, $type, $action);

    if (!$names) {
        return lang('An SMS campaign fills no fields: ^^first_name^^ would reach everybody as it is written.');
    }

    return lang(array('string' => 'Filled for each recipient, in the subject and the text: {var:1}. Any other field is sent as it is written.', 'vars' => array(pg_campaign_fields_written($names))));
}

/**
 * Where a field stands, for a person.
 *
 * @param string $place
 * @return string
 */
function pg_campaign_field_place_name($place)
{
    $names = array('subject' => lang('Subject'), 'link' => lang('Link'), 'picture' => lang('Picture'), 'code' => lang('HTML'));

    return $names[$place] ?? lang('Text');
}

/**
 * The warning above a campaign that is not sent yet: each field that is not
 * filled, where it stands, what is read there and the field probably meant.
 * '' when there is none. It stops nothing by itself.
 *
 * @param array  $unfilled pg_campaign_unfilled_fields()
 * @param string $help     pg_campaign_fields_help() of the campaign's kind
 * @param string $lead     a first sentence, '' for the plain warning
 * @return string HTML
 */
function pg_campaign_unfilled_alert(array $unfilled, $help, $lead = '')
{
    if (!$unfilled) {
        return '';
    }

    $most = 20;
    $rows = '';

    foreach (array_slice($unfilled, 0, $most) as $entry) {
        $meant = '';

        if ($entry['suggestion'] === $entry['field']) {
            $meant = lang('The field is right, but it is not filled as it is written there: type it again, with no other ^^ before it and no formatting inside it.');
        } elseif ($entry['suggestion'] !== '') {
            $meant = lang(array('string' => 'Did you mean {var:1}?', 'vars' => array('^^' . $entry['suggestion'] . '^^')));
        }

        $read = in_array($entry['place'], array('link', 'picture', 'code'), true) ? lang('Its address reads:') : lang('Recipients read:');
        $read = ($entry['place'] === 'code') ? lang('Goes out as:') : $read;

        $rows .= '<li class="mb-2 text-break"><strong dir="ltr">^^' . h($entry['field']) . '^^</strong> · ' . h(pg_campaign_field_place_name($entry['place']))
            . '<br>' . h($read) . ' <span dir="ltr">' . h($entry['reads']) . '</span>'
            . (($meant !== '') ? '<br>' . h($meant) : '') . '</li>';
    }

    if (count($unfilled) > $most) {
        $rows .= '<li>' . h(lang(array('string' => 'and {var:1} more', 'vars' => array(count($unfilled) - $most)))) . '</li>';
    }

    return '<div class="alert theme-warning pg-campaign-unfilled" role="' . (($lead !== '') ? 'alert' : 'status') . '"><div class="w-100">'
        . (($lead !== '') ? '<p class="fw-bold">' . h($lead) . '</p>' : '')
        . '<p>' . h(lang('These fields cannot be filled in this campaign, so every recipient gets them as they are written:')) . '</p>'
        . '<ul>' . $rows . '</ul>'
        . '<p class="mb-0">' . h($help) . '</p></div></div>';
}

/**
 * The hidden field that carries what the screen has shown.
 *
 * @param array $unfilled
 * @return string HTML
 */
function pg_campaign_unfilled_field(array $unfilled)
{
    return '<input type="hidden" name="unfilled_shown" value="' . h(pg_campaign_unfilled_marks($unfilled)) . '">';
}

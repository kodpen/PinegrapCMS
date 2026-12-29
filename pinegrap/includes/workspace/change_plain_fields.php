<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Which text fields of a record take HTML and which plain text, for the
 * changes an assistant proposes. A plain field is printed escaped, so a tag
 * written into one is read by the visitor as code: the proposal is refused
 * with what the field takes, and nothing is taken out of it silently. A
 * lone "<" ("a < b", "Size <M>") and a written-out "&lt;" are text.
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
 * The text fields of the kinds that have both sorts, or plain ones a page
 * prints: rich as their screens open the rich text editor on them. A
 * submission's answers go by their form's fields. Pure.
 *
 * @return array kind => plain, rich (field keys)
 */
function ws_plain_fields_of()
{
    $product = array(
        'plain' => array('name', 'title', 'short_description', 'meta_description', 'meta_keywords', 'keywords', 'brand'),
        'rich'  => array('full_description', 'details', 'out_of_stock_message', 'order_receipt_message'),
    );
    $group = array(
        'plain' => array('name', 'title', 'short_description', 'meta_description', 'meta_keywords', 'keywords', 'brand'),
        'rich'  => array('full_description', 'details'),
    );
    $page = array('plain' => array('title', 'meta_description', 'meta_keywords'), 'rich' => array());

    return array(
        'product'        => $product,
        'product_new'    => $product,
        'product_group'  => $group,
        'variant_set'    => $group,
        'calendar_event' => array('plain' => array('name', 'short_description', 'location'), 'rich' => array()),
        'page'           => $page,
    );
}

/**
 * What a text field of a kind holds: html (its screen opens an editor, or it
 * is code), tags (a text of the Workspace, which draws the reference tags in
 * it) or plain. A new kind's text is plain until it is named here. Pure.
 *
 * @param string $type
 * @param string $name
 * @return string html | tags | plain
 */
function ws_plain_field_sort($type, $name)
{
    // A page's words and the texts of a translation keep the markup inside
    // them; the message of a reply is refused with a tag by its own check.
    if (in_array((string) $type, array('page_text', 'translation', 'record_translation'), true)) {
        return 'html';
    }

    if (((string) $type === 'form') && in_array((string) $name, array('message', 'subject'), true)) {
        return 'tags';
    }

    $html = array(
        'product'       => array('gift_card_email_body'),
        'campaign'      => array('body'),
        'ad'            => array('content', 'caption'),
        'common_region' => array('content'),
        'file'          => array('content'),
    );

    if (in_array((string) $name, array_merge(ws_plain_fields_of()[(string) $type]['rich'] ?? array(), $html[(string) $type] ?? array()), true)) {
        return 'html';
    }

    return in_array((string) $type, ws_plain_field_tag_kinds(), true) ? 'tags' : 'plain';
}

/**
 * The kinds whose texts are the Workspace's own. Pure.
 *
 * @return string[]
 */
function ws_plain_field_tag_kinds()
{
    return array(
        'task', 'task_note', 'task_note_edit', 'task_file', 'task_copy', 'task_item', 'task_time', 'task_repeat', 'task_handover',
        'note', 'note_copy', 'note_word', 'note_group', 'note_keep', 'channel', 'channel_note', 'channel_message', 'channel_file',
        'message_file', 'message_task', 'memory', 'memory_record', 'approval', 'plan_item', 'own_plan', 'own_status', 'own_quiet_hours',
        'board_column', 'board_statuses', 'board_field', 'board_import', 'table_row', 'mail_reply', 'mail_state',
    );
}

/**
 * A plain text on one line, as it is stored: nothing in it is markup. What a
 * message would read as a tag goes, since a decision holds the value in its
 * text and must mention nobody. Unescaped: h() where it is printed. Pure.
 *
 * @param mixed $value
 * @return string
 */
function ws_plain_field_line($value)
{
    return trim((string) preg_replace('/\s+/u', ' ', ws_change_name_text((string) $value)));
}

/**
 * An answer whose sort is not known on one line: its words where it holds
 * HTML, else as it is stored. Pure.
 *
 * @param mixed $value
 * @return string
 */
function ws_plain_field_words($value)
{
    return (count(ws_plain_field_tags($value)) > 0) ? ws_change_plain_text($value) : ws_plain_field_line($value);
}

/**
 * A text without its reference tags: "<#contact:515>" as the record's name,
 * as a message reads it (ws_plain_text()), its number where the asker may
 * not see it or the text says the name already.
 *
 * @param array  $viewer who asked, within the scopes of who proposes
 * @param string $text
 * @param bool   $html   the text is HTML
 * @return string
 */
function ws_plain_field_untagged($viewer, $text, $html = false)
{
    if (!preg_match('/<[@#][a-z_]+:[0-9]{1,10}>/', (string) $text)) {
        return (string) $text;
    }

    $text = ws_tokens_normalise((string) $text);
    $refs = ws_refs_resolve($viewer, ws_tokens($text));
    $rest = (string) preg_replace('/<[@#][a-z_]+:[0-9]{1,10}>/', '', $text);

    return (string) preg_replace_callback('/<[@#]([a-z_]+):([0-9]{1,10})>/', function ($found) use ($viewer, $refs, $rest, $html) {
        $ref = $refs[$found[1] . ':' . (int) $found[2]] ?? null;
        $name = (is_array($ref) && !empty($ref['known']) && empty($ref['gone'])) ? ws_plain_text($viewer, $found[0], $refs) : '';
        $name = (($name === '') || (mb_stripos($rest, $name) !== false)) ? '#' . (int) $found[2] : $name;

        return $html ? h($name) : $name;
    }, $text);
}

/**
 * Whether a field's text holds reference tags a card draws by name: a text
 * of the Workspace's own that is no name of the record and no checklist item.
 *
 * @param string $type
 * @param string $name
 * @param array  $field ws_change_field()
 * @return bool
 */
function ws_plain_field_draws_tags($type, $name, $field)
{
    return in_array($field[0], array('text', 'long'), true) && (ws_plain_field_sort($type, $name) === 'tags') && !ws_change_is_item($type, $name)
        && (ws_change_name_value(ws_change_types()[$type] ?? array(), $field, '') === null);
}

/**
 * Such a text with its tags as the names its reader sees, as a message reads
 * them: a tag beside its record's name goes, a record they may not open or
 * that is gone is its kind or "Deleted record". The names are escaped, as the
 * card reads the words out of markup (ws_change_text_pair()).
 *
 * @param mixed $text
 * @param array $refs ws_refs_resolve() of the card's reader
 * @return mixed
 */
function ws_plain_field_named($text, $refs)
{
    if (!is_string($text)) {
        return $text;
    }

    $text = ws_loose_tags_read($text, function () use ($refs) {
        return ws_loose_tag_labels($refs);
    }, true);

    return (string) preg_replace_callback('/<[@#](' . ws_token_types_pattern() . '):([0-9]{1,10})>/', function ($found) use ($refs) {
        $ref = $refs[$found[1] . ':' . (int) $found[2]] ?? array();

        return h((string) ($ref['plain'] ?? ($ref['label'] ?? '')));
    }, $text);
}

/**
 * The value of a field as a change keeps it: its texts without reference
 * tags, where the field does not draw them; a tag written loosely as the tag
 * it stands for (ws_loose_tags_read()), so that the record it names is read.
 *
 * @param array  $viewer
 * @param string $type
 * @param string $name
 * @param array  $field  ws_change_field()
 * @param mixed  $value  as it was sent
 * @param array  $rich   answer name => true for rich text
 * @return mixed
 */
function ws_plain_field_worded($viewer, $type, $name, $field, $value, $rich = array())
{
    $sort = ws_plain_field_sort($type, $name);

    if ($sort === 'tags') {
        return (is_string($value) && ($field[0] === 'long')) ? ws_loose_tags_read($value) : $value;
    }

    if (in_array($field[0], array('text', 'long'), true)) {
        return is_string($value) ? ws_plain_field_untagged($viewer, ($sort === 'html') ? $value : ws_loose_tags_read($value), $sort === 'html') : $value;
    }

    if (($field[0] === 'answers') && is_array($value)) {
        foreach ($value as $key => $answer) {
            $value[$key] = is_string($answer) ? ws_plain_field_untagged($viewer, $answer, !empty($rich[(string) $key])) : $answer;
        }
    }

    if (($field[0] === 'erp_lines') && is_array($value)) {
        foreach ($value as $key => $line) {
            if (is_array($line) && is_string($line['description'] ?? null)) {
                $value[$key]['description'] = ws_plain_field_untagged($viewer, $line['description']);
            }
        }
    }

    return $value;
}

/**
 * ws_plain_field_worded() of every field a change sets.
 *
 * @param array      $asker
 * @param string     $type
 * @param array|null $record  ws_change_record()
 * @param array      $fields  key => value
 * @param array      $allowed ws_change_fields_for()
 * @return array fields
 */
function ws_plain_fields_worded($asker, $type, $record, $fields, $allowed)
{
    if (!preg_match('/[@#][a-z_]+:[0-9]/', (string) json_encode($fields, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR))) {
        return $fields;
    }

    $reader = ws_plain_field_reader($asker);
    $rich = in_array((string) $type, array('form', 'record_new'), true) ? ws_plain_field_answers($record, array(array('name' => 'form_id', 'to' => (int) ($fields['form_id'] ?? ($fields['form'] ?? 0))))) : array();

    foreach (array_intersect_key($fields, $allowed) as $name => $value) {
        $fields[$name] = ws_plain_field_worded($reader, $type, (string) $name, $allowed[$name], $value, $rich);
    }

    return $fields;
}

/**
 * The person a proposal's texts are read for, within what the assistant or
 * the application that proposes may read: a record it does not read is told
 * by its kind and number, or its name would come back to it on the card.
 *
 * @param array $asker
 * @return array
 */
function ws_plain_field_reader($asker)
{
    $scopes = ws_change_reader_scopes();

    if ($scopes !== null) {
        return ws_viewer_scoped($asker, $scopes);
    }

    return (function_exists('ws_model_running') && ws_model_running()) ? ws_viewer_of_app($asker, (array) ws_ai_app()) : $asker;
}

/**
 * The HTML tags a text holds, as they are written: an element with its
 * closing tag, one with an attribute, a line break or a picture. A word in
 * angle brackets that closes nothing is text. Pure.
 *
 * @param mixed $text
 * @return string[]
 */
function ws_plain_field_tags($text)
{
    $names = 'a|abbr|b|blockquote|br|code|div|em|font|h[1-6]|hr|i|iframe|img|li|ol|p|pre|s|small|span|strong|sub|sup|table|tbody|td|th|thead|tr|u|ul|video';
    $value = '(?:"[^"]*"|\'[^\']*\'|[^\s"\'<>]+)';

    if (!is_scalar($text) || !preg_match_all('~<(' . $names . ')((?:\s+[a-z][\w:-]*\s*=\s*' . $value . ')*)\s*/?>~i', (string) $text, $found, PREG_SET_ORDER)) {
        return array();
    }

    $tags = array();

    foreach ($found as $tag) {
        $name = strtolower($tag[1]);

        if (($tag[2] !== '') || in_array($name, array('br', 'hr'), true) || (stripos((string) $text, '</' . $name . '>') !== false)) {
            $tags[] = $tag[0];
        }
    }

    return $tags;
}

/**
 * The first tag a change writes into a plain text that the text does not
 * hold already, '' for none: one that is there stays the record's own
 * while another part of the text is changed. Pure.
 *
 * @param mixed $from
 * @param mixed $to
 * @return string
 */
function ws_plain_field_added($from, $to)
{
    $held = ws_plain_field_tags($from);

    foreach (ws_plain_field_tags($to) as $tag) {
        $at = array_search($tag, $held, true);

        if ($at === false) {
            return $tag;
        }

        unset($held[$at]);
    }

    return '';
}

/**
 * Whether an answer is rich text: its field uses the editor, or it was
 * stored as HTML and is printed as such. Pure.
 *
 * @param array  $field     type, wysiwyg
 * @param string $data_type form_data.type
 * @return bool
 */
function ws_plain_field_answer_rich($field, $data_type = '')
{
    return ((string) $data_type === 'html') || (((string) ($field['type'] ?? '') === 'text area') && ((int) ($field['wysiwyg'] ?? 0) === 1));
}

/**
 * The answers of a form that take plain text, for a change of one of its
 * submissions or a new one.
 *
 * @param array|null $record ws_change_record() of the submission
 * @param array[]    $list   the change's fields: name, from, to
 * @return array field name => true for rich text
 */
function ws_plain_field_answers($record, $list)
{
    $rich = array();

    if (is_array($record) && isset($record['__answer_kinds'])) {
        foreach ($record['__answer_kinds'] as $name => $kind) {
            $rich[(string) $name] = !empty($kind['rich']);
        }

        return $rich;
    }

    $to = array_column((array) $list, 'to', 'name');
    $page_id = (int) ($to['form_id'] ?? ($to['form'] ?? 0));

    foreach (($page_id > 0) ? (array) db_items("SELECT name, type, wysiwyg FROM form_fields WHERE page_id = '" . $page_id . "' AND name <> '' ORDER BY sort_order, id") : array() as $field) {
        $rich += array((string) $field['name'] => ws_plain_field_answer_rich($field));
    }

    return $rich;
}

/**
 * Why a proposal cannot be kept for the HTML it writes into a plain text
 * field, or ''.
 *
 * @param string     $type   ws_change_types() key
 * @param array|null $record ws_change_record()
 * @param array[]    $list   the change's fields: name, from, to
 * @return string
 */
function ws_plain_fields_refusal($type, $record, $list)
{
    $plain = ws_plain_fields_of()[(string) $type]['plain'] ?? array();

    foreach ((array) $list as $item) {
        $name = (string) ($item['name'] ?? '');

        if (($name === 'answers') && is_array($item['to'] ?? null) && in_array((string) $type, array('form', 'record_new'), true)) {
            $rich = ws_plain_field_answers($record, $list);

            foreach ($item['to'] as $answer_name => $answer) {
                $tag = (($rich[(string) $answer_name] ?? null) === false) ? ws_plain_field_added($item['from'][$answer_name] ?? '', $answer) : '';

                if ($tag !== '') {
                    return ws_plain_field_refused((string) $answer_name, $tag);
                }
            }
        } elseif (in_array($name, $plain, true)) {
            $tag = ws_plain_field_added($item['from'] ?? '', $item['to'] ?? '');

            if ($tag !== '') {
                require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_fields.php');

                return ws_plain_field_refused(ws_change_field_called($type, $name), $tag);
            }
        }
    }

    return '';
}

/**
 * ws_plain_fields_refusal() of the values of one record among many.
 *
 * @param string     $type
 * @param array|null $record
 * @param array      $values field => value
 * @return string
 */
function ws_plain_fields_values_refusal($type, $record, $values)
{
    $list = array();

    foreach ((array) $values as $name => $value) {
        $field = is_array($record) ? ws_change_field(ws_change_types()[$type] ?? array(), $name) : null;
        $list[] = array('name' => $name, 'from' => ($field === null) ? null : ws_change_current_value($field, $record), 'to' => $value);
    }

    return ws_plain_fields_refusal($type, $record, $list);
}

/**
 * An assistant's rich text answer as it is kept: without scripts and event
 * attributes. One without a tag is stored as text and stays as written.
 *
 * @param string $answer
 * @return string
 */
function ws_plain_field_rich_kept($answer)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_rich_answer.php');

    if (!pg_form_answer_is_rich($answer, '', true) && (count(ws_plain_field_tags($answer)) === 0)) {
        return (string) $answer;
    }

    return trim((string) pg_sanitize_rich_text($answer, 'editor'));
}

/**
 * The sentence of a refusal. Pure but for lang().
 *
 * @param string $name
 * @param string $tag
 * @return string
 */
function ws_plain_field_refused($name, $tag)
{
    $tag = (mb_strlen($tag) > 60) ? mb_substr($tag, 0, 60) . '…' : $tag;

    return lang(array('string' => '{var:1} takes plain text, not HTML such as {var:2}: visitors would read the tags as code. Write it without tags; a link can only be its bare address.', 'vars' => array($name, $tag)));
}

/**
 * What the text fields of a record that is read take, for a model: each
 * answer of a submission, else the fields that take HTML. Pure.
 *
 * @param string     $type   ws_change_types() key
 * @param array|null $record ws_change_record()
 * @return array text_fields, or nothing
 */
function ws_plain_fields_told($type, $record)
{
    $html = 'simple HTML';
    $text = 'plain text, no HTML tags';

    if (((string) $type === 'form') && !empty($record['__answer_kinds'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/answer_fields.php');

        return array('text_fields' => array_map(function ($kind) use ($html, $text) {
            if (!empty($kind['points'])) {
                return 'the name or the code of one record it points at';
            }

            return ws_answer_date_form($kind['type'] ?? '') ?: (!empty($kind['options']) ? (empty($kind['several']) ? 'one of: ' : 'any of these, one a line: ') . ws_answer_options_said($kind['options']) : (empty($kind['rich']) ? $text : $html));
        }, $record['__answer_kinds']));
    }

    $kinds = ws_plain_fields_of()[(string) $type] ?? null;

    if ($kinds === null) {
        return array();
    }

    return array('text_fields' => array_fill_keys($kinds['rich'], $html) + array('all others' => $text));
}

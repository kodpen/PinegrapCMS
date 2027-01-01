<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The fields of a proposed change as an assistant is told them: by the label
 * the record's edit screen gives them, the one string of ws_change_types()
 * the card and the decision write too. A field whose key reads as the name
 * of another field has a name of its own here, a field the kind of record
 * does not have is refused with the nearest ones, and a proposal is answered
 * with what its card writes, so the words of an answer repeat the card.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// Fields a proposal is answered with, and the characters of a value.
define('WS_CHANGE_TOLD_FIELDS', 40);
define('WS_CHANGE_TOLD_VALUE', 200);

/**
 * The fields an assistant knows by another name than their key, as the key
 * reads as a field the record does not have: a product has no short
 * description, its short_description is the Product Name. Pure.
 *
 * @return array kind => key => name
 */
function ws_change_fields_renamed()
{
    $product = array('short_description' => 'product_name');

    return array('product' => $product, 'product_new' => $product);
}

/**
 * What an assistant calls a field. Pure.
 *
 * @param string $type
 * @param string $key
 * @return string
 */
function ws_change_field_called($type, $key)
{
    return ws_change_fields_renamed()[(string) $type][(string) $key] ?? (string) $key;
}

/**
 * The key of a field given by the name an assistant knows it by. Pure.
 *
 * @param string $type
 * @param string $name
 * @return string the name itself where it is no other name
 */
function ws_change_field_key($type, $name)
{
    $key = array_search((string) $name, ws_change_fields_renamed()[(string) $type] ?? array(), true);

    return ($key === false) ? (string) $name : (string) $key;
}

/**
 * A list of fields by their keys, from the names an assistant gave them.
 * A field given both ways keeps the value under its own name. Pure.
 *
 * @param string $type
 * @param mixed  $fields name => value
 * @return mixed
 */
function ws_change_fields_keyed($type, $fields)
{
    if (!is_array($fields) || !isset(ws_change_fields_renamed()[(string) $type])) {
        return $fields;
    }

    $out = array();

    foreach ($fields as $name => $value) {
        $key = ws_change_field_key($type, $name);

        if (($key !== (string) $name) || !array_key_exists($key, $out)) {
            $out[$key] = $value;
        }
    }

    return $out;
}

/**
 * A record's fields under the names an assistant knows them by, with the
 * "_shown" beside them. Pure.
 *
 * @param string $type
 * @param mixed  $fields key => value
 * @return mixed
 */
function ws_change_fields_named($type, $fields)
{
    if (!is_array($fields) || !isset(ws_change_fields_renamed()[(string) $type])) {
        return $fields;
    }

    $out = array();

    foreach ($fields as $key => $value) {
        $out[ws_change_field_called($type, $key)] = $value;
    }

    return $out;
}

/**
 * A bulk change with its fields by their keys: the field, the one that must
 * be empty, and those of its rows. Pure.
 *
 * @param mixed $bulk type, field, only_empty, fields, rows, …
 * @return mixed
 */
function ws_change_bulk_keyed($bulk)
{
    $type = is_array($bulk) ? (string) ($bulk['type'] ?? '') : '';

    if (!isset(ws_change_fields_renamed()[$type])) {
        return $bulk;
    }

    foreach (array('field', 'only_empty') as $part) {
        if (is_string($bulk[$part] ?? null) && ($bulk[$part] !== '')) {
            $bulk[$part] = implode(',', array_map(function ($name) use ($type) {
                return ws_change_field_key($type, trim($name));
            }, explode(',', $bulk[$part])));
        }
    }

    if (isset($bulk['fields'])) {
        $bulk['fields'] = ws_change_fields_keyed($type, $bulk['fields']);
    }

    foreach (is_array($bulk['rows'] ?? null) ? $bulk['rows'] : array() as $index => $row) {
        $bulk['rows'][$index] = ws_change_fields_keyed($type, $row);
    }

    return $bulk;
}

/**
 * What a field is for, where its name alone is easily taken for another
 * field of the record. Told to assistants only. Pure.
 *
 * @param string $type
 * @return array key => half a sentence
 */
function ws_change_fields_meant($type)
{
    $product = array(
        'name'              => 'the shop\'s own code, not what customers call it',
        'short_description' => 'the name customers see, never a sentence',
        'full_description'  => 'the main text of the product page',
        'details'           => 'a second text of the product page, such as sizes or care',
        'title'             => 'for the browser tab and search results, not the product\'s name',
        'meta_description'  => 'the text search results show',
        'compare_at_price'  => 'the "was" price beside the price',
    );
    $meant = array(
        'product'        => $product,
        'product_new'    => $product,
        'product_group'  => array(
            'name'              => 'the name of the group',
            'short_description' => 'shown under the name in catalog lists',
            'full_description'  => 'the text of the group\'s catalog page',
            'title'             => 'for the browser tab and search results, not the group\'s name',
        ),
        'variant_set'    => array(
            'name'              => 'the name of the group',
            'short_description' => 'what the catalog shows for the set',
            'title'             => 'for the browser tab and search results, not the set\'s name',
        ),
        'page'           => array(
            'title'   => 'for the browser tab and search results, not the name of the page',
            'address' => 'the page\'s address',
        ),
        'contact'        => array(
            'title'   => 'the person\'s job, not a salutation',
            'phone'   => 'the first number to call',
            'address_1' => 'the address at work, the main one',
        ),
        'offer'          => array('description' => 'the words customers read in the cart and on the receipt'),
        'order'          => array(
            'notes'      => 'what the buyer wrote',
            'staff_note' => 'read by the staff only',
        ),
        'calendar_event' => array('short_description' => 'a sentence under the event\'s name'),
    );

    return $meant[(string) $type] ?? array();
}

/**
 * A field as the instructions of an assistant name it: its name, the label
 * of the edit screen, and what it is for where that is easily mistaken.
 *
 * @param string $type
 * @param string $key
 * @param array  $field ws_change_field()
 * @param string $shape what a value of it looks like, with a space before it
 * @return string
 */
function ws_change_field_told($type, $key, $field, $shape = '')
{
    $meant = ws_change_fields_meant($type)[$key] ?? '';

    return ws_change_field_called($type, $key) . $shape . ' = "' . (string) ($field[2] ?? '') . '"' . (($meant !== '') ? ' [' . $meant . ']' : '');
}

/**
 * The letters and digits of a name as words, in small letters. Pure.
 *
 * @param string $text
 * @return string[]
 */
function ws_change_field_words($text)
{
    return preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower(strtr((string) $text, array('İ' => 'i', 'I' => 'i', 'ı' => 'i'))), -1, PREG_SPLIT_NO_EMPTY);
}

/**
 * The fields whose name or label is nearest to what was asked for, the
 * nearest first. Pure.
 *
 * @param string $type
 * @param array  $fields ws_change_fields_for()
 * @param string $asked
 * @param int    $most
 * @return string[] keys
 */
function ws_change_fields_near($type, $fields, $asked, $most = 4)
{
    $words = ws_change_field_words($asked);
    $text = implode(' ', $words);
    $scores = array();
    $shares = array();

    foreach ($fields as $key => $field) {
        $best = 0;

        foreach (array($key, ws_change_field_called($type, $key), $field[2] ?? '') as $name) {
            $of = ws_change_field_words($name);
            similar_text($text, implode(' ', $of), $alike);
            $same = count(array_intersect($words, $of));
            $best = max($best, $alike + 40 * $same);

            if ($same > 0) {
                $shares[$key] = true;
            }
        }

        $scores[$key] = $best;
    }

    // One that shares a word with what was asked leaves out those that only
    // look like it.
    $scores = $shares ? array_intersect_key($scores, $shares) : $scores;

    // The order of the list decides between two as near.
    $order = array_flip(array_keys($scores));
    uksort($scores, function ($a, $b) use ($scores, $order) {
        return ($scores[$b] <=> $scores[$a]) ?: ($order[$a] <=> $order[$b]);
    });

    return array_map('strval', array_slice(array_keys($scores), 0, $most));
}

/**
 * Why a field is not taken, with the nearest ones and what to do.
 *
 * @param string $type
 * @param string $action
 * @param string $asked
 * @return string
 */
function ws_change_field_unknown($type, $action, $asked)
{
    $kind = ws_change_types()[$type];
    $fields = ws_change_fields_for($kind, $action);
    $near = array();

    foreach (ws_change_fields_near($type, $fields, $asked) as $key) {
        $near[] = ws_change_field_told($type, $key, $fields[$key]);
    }

    return lang(array(
        'string' => 'This kind of record ({var:1}) has no field {var:2}. The nearest are: {var:3}. Where none of them is what was asked for, ask the person which one they mean, and never write the value into another field.',
        'vars'   => array((string) $kind['label'], (string) $asked, implode(', ', $near)),
    ));
}

/**
 * Why a change an assistant sends cannot name its fields so, '' when it can:
 * a key that reads as a field the record does not have is refused, and the
 * field it stands for named. The steps of a chain are asked one by one and
 * named as its other refusals name them ("chain[1]: ..."). An application's
 * own key may still send it, as GET /products gives it.
 *
 * @param mixed $changes objects of {type, action, fields, bulk} or {chain}
 * @return string
 */
function ws_change_fields_misread($changes)
{
    foreach (ws_proposal_changes_flat($changes) as $at => $change) {
        $type = (is_array($change) && is_scalar($change['type'] ?? '')) ? (string) ($change['type'] ?? '') : '';
        $renamed = ws_change_fields_renamed()[$type] ?? array();

        if (empty($renamed) || !isset(ws_change_types()[$type])) {
            continue;
        }

        $bulk = is_array($change['bulk'] ?? null) ? $change['bulk'] : array();
        $names = array();

        foreach (array_merge(array($change['fields'] ?? null, $bulk['fields'] ?? null), is_array($bulk['rows'] ?? null) ? array_values($bulk['rows']) : array()) as $fields) {
            $names = array_merge($names, is_array($fields) ? array_keys($fields) : array());
        }

        foreach (array('field', 'only_empty') as $part) {
            $names = array_merge($names, is_string($bulk[$part] ?? null) ? array_map('trim', explode(',', $bulk[$part])) : array());
        }

        foreach ($names as $name) {
            if (isset($renamed[$name])) {
                return $at . ': ' . ws_change_field_unknown($type, (($change['action'] ?? '') === 'create') ? 'create' : 'update', (string) $name);
            }
        }
    }

    return '';
}

/**
 * What the card of a change writes, field by field, for the assistant that
 * proposed it. A change that mails somebody tells first where the mail goes,
 * kept with its item (seen.to): the record may show another address.
 *
 * @param string $type
 * @param string $action
 * @param array  $list      name, from, to (ws_changes_input())
 * @param int    $record_id
 * @param bool   $others others read the answer (ws_change_told_to_others())
 * @return array[] field, label, from (an update's), to; neither for a contact
 *                 value others would read
 */
function ws_change_card_told($type, $action, $list, $record_id = 0, $others = false)
{
    $kind = ws_change_types()[$type] ?? null;
    $out = array();

    if (!$kind || ($action === 'bulk') || ($action === 'delete')) {
        return $out;
    }

    // A payment by the rows of its card (change_erp_payment.php).
    if ((($type === 'erp_invoice') && ($action === 'payment')) || (($type === 'order') && ws_order_document_is_receipt($action, $list))) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_erp_payment.php');

        return array_map(function ($row) {
            return array('field' => $row['name'], 'label' => $row['label'], 'to' => $row['to']);
        }, ws_erp_payment_told($list));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_record_title.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_difference.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/contact_values.php');
    $form_id = ws_change_is_submission($type) ? ws_change_form_id_of(array('record_id' => $record_id), array_column((array) $list, 'to', 'name')) : 0;

    foreach (array_slice(array_values((array) $list), 0, WS_CHANGE_TOLD_FIELDS) as $item) {
        $name = (string) ($item['name'] ?? '');
        $field = ws_change_field($kind, $name);

        if ($field === null) {
            continue;
        }

        if ((string) ($item['seen']['to'] ?? '') !== '') {
            $out[] = array('field' => 'reply_to', 'label' => lang('To')) + ($others ? array() : array('to' => (string) $item['seen']['to']));
        }

        // A submission's answers by their labels, as its card's rows.
        if (ws_change_is_submission($type) && ($field[0] === 'answers')) {
            $held = array();

            foreach ($others ? ws_contact_answers($form_id, array($item['from'] ?? array(), $item['to'] ?? array())) : array() as $contact) {
                $held[] = ws_change_answer_label(ws_change_form_known($form_id)['fields'][$contact]['label'] ?? '', $contact);
            }

            foreach (ws_change_answer_rows((string) $action, $item, $form_id, WS_CHANGE_TOLD_VALUE) as $answer) {
                if (in_array($answer['label'], $held, true)) {
                    $out[] = array('field' => $name, 'label' => $answer['label']);
                    continue;
                }

                $out[] = array('field' => $name, 'label' => $answer['label']) + (($action === 'update') ? array('from' => $answer['from']) : array()) + array('to' => $answer['to']);
            }

            continue;
        }

        $row = array('field' => ws_change_field_called($type, $name), 'label' => (string) $field[2]);

        // A step on a record its chain has yet to make knows no old value.
        $had = ($action === 'update') && ws_change_field_held($field) && isset($item['from']);
        $shown = ws_change_pair_show($type, $field, $item, WS_CHANGE_TOLD_VALUE, (int) $record_id, $had);

        if ($had) {
            $row['from'] = $shown['from'];
        }

        if (in_array($type, array('mail_reply', 'mail_state'), true)) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_mail_card.php');
            $shown['to'] = ws_change_mail_told($type, $item, $shown['to'], $others);
        }

        $row['to'] = empty($item['new'])
            ? $shown['to']
            : 'new:' . implode(', new:', (array) $item['new']);

        if ($others && ((($type === 'mail_reply') && ($row['to'] === '')) || ws_contact_value_told($type, $name, array($row['from'] ?? '', $row['to'])))) {
            unset($row['from'], $row['to']);
        }

        $out[] = $row;
    }

    // What was converted, as the card's last row says it.
    if (array_filter(array_column((array) $list, 'named'))) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_currency.php');

        foreach (ws_change_currency_rows($list) as $row) {
            $out[] = array('field' => 'currency', 'label' => $row['label'], 'to' => $row['to']);
        }
    }

    return $out;
}

/**
 * The fields of a new record that is not whole yet as a card's list: the
 * values that are of their field's kind. Pure but for the catalogue.
 *
 * @param string $type
 * @param array  $fields key => value
 * @return array[] name, from, to
 */
function ws_change_fields_typed($type, $fields)
{
    $out = array();

    foreach ((array) $fields as $name => $value) {
        $field = ws_change_field(ws_change_types()[$type], (string) $name);
        $to = $field ? ws_change_value($field, $value) : null;

        if ($to !== null) {
            $out[] = array('name' => (string) $name, 'from' => null, 'to' => $to);
        }
    }

    return $out;
}

/**
 * What the card of a change to many records writes: the labels of its
 * fields and its first records.
 *
 * @param array $bulk   as proposed
 * @param array $spec   ws_bulk_input()
 * @param array $sample ws_bulk_input()
 * @param bool  $others others read the answer (ws_change_told_to_others())
 * @param int   $matched how many records the card reaches
 * @return array card (fields, first, more: how many past the first,
 *               writes_over: how many write over a filled field), words;
 *               empty where the card names no field
 */
function ws_change_bulk_told($bulk, $spec, $sample, $others = false, $matched = 0)
{
    $type = (string) ($bulk['type'] ?? '');
    $kind = ws_change_types()[$type] ?? array('fields' => array());
    $spec = (array) $spec;
    $names = (array) (($spec['fields'] ?? array()) ?: array($spec['field'] ?? ''));

    foreach (array_slice((array) ($spec['rows'] ?? array()), 0, 3) as $row) {
        $names = array_merge($names, is_array($row) ? array_keys($row) : array());
    }

    $fields = array();

    foreach (array_unique(array_filter(array_map('strval', array_filter($names, 'is_scalar')), 'strlen')) as $name) {
        $field = ws_change_field($kind, $name);

        if ($field) {
            $fields[] = array('field' => ws_change_field_called($type, $name), 'label' => (string) $field[2]);
        }
    }

    if (empty($fields)) {
        return array();
    }

    $rows = array();

    $held = false;
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/contact_values.php');

    foreach (array_slice(array_values((array) $sample), 0, 3) as $row) {
        $told = array('name' => (string) ($row['label'] ?? ''), 'from' => (string) ($row['from'] ?? ''), 'to' => (string) ($row['to'] ?? ''));

        if ($others && ws_contact_value_told($type, (string) ($spec['field'] ?? ''), array($told['from'], $told['to']))) {
            unset($told['from'], $told['to']);
            $held = true;
        }

        // A record without a name is called by its address or number.
        if ($others && ws_contact_value_in($told['name'], !in_array($type, array('contact', 'erp_account', 'user', 'booking'), true))) {
            $told['name'] = '#' . (int) ($row['id'] ?? 0);
            $held = true;
        }

        $rows[] = $told;
    }

    // Those past the first are counted, so that no other name stands for them.
    $more = (int) $matched - count($rows);
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bulk_compare.php');
    $over = (int) ($spec['over'] ?? ws_bulk_over_count($sample));

    return array('card' => array('fields' => $fields, 'first' => $rows) + (($more > 0) ? array('more' => $more) : array()) + (($over > 0) ? array('writes_over' => $over) : array()), 'words' => ws_change_card_told_note(array(), $held));
}

/**
 * The records a checked bulk change holds: those of a card of rows by step
 * (bulk_work_told.php), of any other the count and the first names.
 *
 * @param array $row    ws_changes_input() row
 * @param bool  $others
 * @return array many; empty where the change tells nothing
 */
function ws_change_card_many_told($row, $others = false)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bulk_work_told.php');
    $state = (array) ($row['snapshot'] ?? array());
    $checked = array('spec' => (array) $row['fields'], 'sample' => (array) ($state['sample'] ?? array()), 'matched' => (int) ($state['matched'] ?? 0));

    if (ws_bulk_work_is($checked['spec']) && !empty($checked['spec']['rows'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bulk_compare.php');
        $over = ws_bulk_over_count($checked['sample']);

        return array('many' => array_diff_key(ws_bulk_work_told($checked, $others), array('ok' => 1, 'note' => 1)) + (($over > 0) ? array('writes_over' => $over) : array()));
    }

    $told = ws_change_bulk_told(array('type' => $row['type']), $checked['spec'], $checked['sample'], $others, $checked['matched']);

    return $told ? array('many' => array('records' => ws_bulk_work_told_count('', $checked['matched'])) + $told['card']) : array();
}

/**
 * The same for the checked changes of an answer or a proposal, one entry a
 * change.
 *
 * @param array[] $rows ws_changes_input() rows
 * @param bool    $by_us told to Pinegrap AI; an application reads the address
 *                       a mail goes to masked, as its reply to a submission
 * @param bool    $others others read the answer (ws_change_told_to_others())
 * @return array[] type, action, id, fields; on, a chain's step on a record
 *                 an earlier step makes; many, what a bulk card holds
 */
function ws_change_cards_fields_told($rows, $by_us = false, $others = false)
{
    $out = array();

    foreach ((array) $rows as $row) {
        $told = ws_change_card_told((string) $row['type'], (string) $row['action'], $row['fields'], (int) $row['record_id'], $others);

        foreach ($by_us ? array() : $told as $at => $field) {
            if (($field['field'] === 'reply_to') && isset($field['to'])) {
                $told[$at]['to'] = pg_comments_mask_email($field['to']);
            }
        }

        $out[] = array(
            'type'   => (string) $row['type'],
            'action' => (string) $row['action'],
            'id'     => (int) $row['record_id'],
            'fields' => $told,
        ) + (((string) $row['action'] === 'bulk') ? ws_change_card_many_told($row, $others) : array())
            + ((((int) $row['record_id'] === 0) && !empty($row['chain']['on'])) ? array('on' => 'step:' . (int) $row['chain']['on']) : array());
    }

    return $out;
}

/**
 * A row of a card as it is told in a later turn or read back: the field by
 * its label, as the card names it, and so are the fields a rule for many
 * records names.
 *
 * @param string $type
 * @param string $name
 * @param string $text the value
 * @return string
 */
function ws_change_card_row_told($type, $name, $text)
{
    $kind = ws_change_types()[(string) $type] ?? array('fields' => array());
    $label = function ($key) use ($kind) {
        return (string) (ws_change_field($kind, $key)[2] ?? $key);
    };

    if (in_array((string) $name, array('field', 'only_empty'), true) && (ws_change_field($kind, (string) $name) === null)) {
        $text = implode(', ', array_map($label, array_map('trim', explode(',', $text))));
    }

    return $label((string) $name) . ': ' . $text;
}

/**
 * Whether others than the person who asked read the answer of a request: its
 * tools name the fields a change writes and leave the contact values to the
 * card, which draws them for who may see them (contact_values.php).
 *
 * @param array $row ws_ai_requests row
 * @return bool
 */
function ws_change_told_to_others($row)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/answer_readers.php');

    return !ws_ai_answer_place($row)['alone'];
}

/**
 * The fields a card's rows name, a chain's steps after one another; only
 * those told with a value, or only those without one, when asked so. Pure.
 *
 * @param array[]   $card
 * @param bool|null $valued
 * @return string[]
 */
function ws_change_card_told_names($card, $valued = null)
{
    $names = array();

    foreach ((array) $card as $row) {
        foreach ($row['fields'] ?? array($row) as $field) {
            if (($valued === null) || ($valued === isset($field['to']))) {
                $names[] = (string) ($field['field'] ?? '');
            }
        }
    }

    return $names;
}

/**
 * What an assistant is told beside the fields of a card. A field told
 * without its value is a contact value others would read.
 *
 * @param array[] $card ws_change_card_told() or ws_change_cards_fields_told()
 * @param bool    $held a value is left out where $card does not show it
 * @return string
 */
function ws_change_card_told_note($card = array(), $held = false)
{
    $without = ws_change_card_told_names($card, false);
    $says = '';

    if (in_array('reply_to', ws_change_card_told_names($card, true), true)) {
        $says = ' The mail goes to the address under ' . lang('To') . ': name that one and no other address, even where the record shows another.';
    } elseif (in_array('reply_to', $without, true)) {
        $says = ' Say that the mail goes to the person who wrote and that the card shows it under ' . lang('To') . '.';
    }

    if (in_array('currency', ws_change_card_told_names($card, true), true)) {
        $says .= ' The person named an amount in another currency: say the amount they named, the rate and the amount of the card, and that it is converted.';
    }

    if ($held || $without) {
        $says .= ' Others read this answer too: of a field given here without its value say only that it changes, the card shows the value to who may see it. Write no address, telephone number, identity or tax number and no account, even where you read one.';
    }

    return 'card is what the card writes: in your answer name each field by its label and give these values, no other name and no other field.' . $says;
}

<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - who reads the values of a proposed change (changes.php) and
 * what its record is called: on the card, for the reader it is drawn for,
 * and in the decision, which every member of the channel reads. A channel, a
 * note or a file is named only to somebody who may see it; to the others it
 * stays a number.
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
 * Loads change_open.php, whether every reader of a channel could open a
 * change's record: read by the functions that ask it and not with the
 * module, which most requests load without telling a change.
 */
function ws_change_open_load()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_open.php');
}

/**
 * The kinds whose record is, or will be, kept in a folder: a page or a file
 * in its own, a submitted form in that of its form's page, a folder in the
 * one above it.
 *
 * @param string $type
 * @return bool
 */
function ws_change_in_folder($type)
{
    return in_array((string) $type, array('form', 'record_new', 'page_new', 'form_new', 'file', 'folder'), true);
}

/**
 * Does an applied proposal's decision leave a kind's values out? A contact's
 * and a booking's are a customer's personal data (name, e-mail address,
 * phones), a current account's its tax number, phone and credit limit, a
 * person's own plan's what only they read, and the decision is read by every member of the channel, also
 * those without the right to see them; ws_quick_create_save() names a
 * contact by its tag alone as well. Pure.
 *
 * @param string $type a kind of ws_change_types()
 * @return bool
 */
function ws_change_decision_private($type)
{
    return in_array((string) $type, array('contact', 'booking', 'erp_account', 'own_plan'), true);
}

/**
 * The fields a private kind's decision still names: none tells anything
 * about the customer. Pure.
 *
 * @param string $type
 * @return string[]
 */
function ws_change_decision_open($type)
{
    return ((string) $type === 'booking') ? array('status', 'staff_id', 'start_at', 'notify') : array();
}

/**
 * The fields a decision leaves out of a kind it lists: a new campaign's one
 * more address is a person's, and its contact groups are open to the people
 * who reach them, while the whole channel reads the decision. A task note's
 * and a time entry's words open to whoever sees their task, and a decision
 * is never deleted. A board's names and values stay with the people who read
 * the board, an import's with its channel (ws_ai_bk_left_out()).
 *
 * @param string $type
 * @param bool   $named ws_change_decision_named()
 * @return string[]
 */
function ws_change_decision_left_out($type, $named = true)
{
    $left_out = array(
        'campaign'       => array('contact_group_ids', 'excluded_contact_group_ids', 'email_address'),
        // The recipient an order was sent to; the parcels are the order's.
        // The staff's note goes unnamed where a customer may read along.
        'order'          => $named ? array('address_id') : array('address_id', 'staff_note'),
        'task_note_edit' => array('text'),
        'task_time'      => array('note'),
        // What the customer wrote about their return.
        'return'         => array('customer_note'),
        // What a duty's rhythm costs follows from the rhythm.
        'keeper_rhythm'  => array('cost'),
    );

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');

    return $left_out[(string) $type] ?? (function_exists('ws_ai_bk_left_out') ? ws_ai_bk_left_out($type, $named) : array());
}

/**
 * The fields a decision names without their value, before or after: a
 * person's address or number is not told to a channel, that it was changed
 * is, and so are the answers of a submitted form
 * (ws_change_decision_label()). A campaign's sender is on the campaign for
 * whoever reads it and is said. The person's own talk with an assistant keeps
 * the values. Pure.
 *
 * @param string $type
 * @return string[]
 */
function ws_change_decision_unsaid($type)
{
    $unsaid = array(
        'user'             => array('email'),
        'product'          => array('order_receipt_bcc_email_address', 'email_bcc'),
        'form'             => array('answers', 'files', 'message'),
        // An event is open by one of its calendars, not by each of them.
        'calendar_event'   => array('calendar_ids'),
        'form_new'         => array('notify_email'),
        // A carrier may be a person, whose tax number is their identity number.
        'shipping_method'  => array('carrier_tax_number'),
        'verified_address' => array('company', 'address_1', 'address_2', 'city', 'state_id', 'zip_code'),
        // The bytes of a file's picture: a line of its own names what was put.
        'file'             => array('picture'),
    );

    return array_merge($unsaid[(string) $type] ?? array(), ws_change_decision_off_site($type));
}

/**
 * The fields of a page, a form or a file that no visitor reads on the site,
 * though its record is on it: named without their value as well. Pure.
 *
 * @param string $type
 * @return string[]
 */
function ws_change_decision_off_site($type)
{
    $off = array(
        'page'         => array('search_keywords', 'comments_publish', 'folder_id', 'style', 'mobile_style'),
        'page_new'     => array('folder', 'template', 'form', 'publish'),
        'page_restore' => array('revision'),
        'page_times'   => array('publish_at', 'unpublish_at'),
        'review_date'  => array('review_on'),
        'file'         => array('description', 'folder_id', 'canvas'),
    );

    return $off[(string) $type] ?? array();
}

/**
 * The kinds a decision tells by the record alone when one is made or deleted:
 * a submitted form is its sender's answers, a verified address an address
 * whole. A deleted one goes by its kind and number, as does one without a
 * tag at any time. Pure.
 *
 * @param string $type
 * @return bool
 */
function ws_change_decision_record_alone($type)
{
    return in_array((string) $type, array('form', 'record_new', 'verified_address'), true);
}

/**
 * Whether what is said of a change may hold the name its record goes by.
 * Pure.
 *
 * @param string $type
 * @param bool   $named ws_change_decision_named()
 * @param bool   $own   the person's own talk (ws_ai_pk_own_talk())
 * @return bool
 */
function ws_change_decision_name_said($type, $named, $own = false)
{
    return $named && ($own || !ws_change_decision_record_alone($type));
}

/**
 * What a channel is told of one field of a change: its value, its label
 * alone, or nothing. Every text a channel reads of a change asks here - the
 * decision of a proposal, of a save in the record drawer and of a scheduled
 * action, the summary of a bulk change and what a flow's change box asks for
 * - so none of them holds more than each reader could open on the record
 * itself. Pure.
 *
 * @param string $type
 * @param string $name
 * @param string $action create, update, delete, add, remove, ship, ...
 * @param bool   $named  ws_change_decision_named()
 * @param bool   $own    the person's own talk (ws_ai_pk_own_talk())
 * @return string value | label | ''
 */
function ws_change_decision_says($type, $name, $action, $named = true, $own = false)
{
    $name = (string) $name;
    $action = (string) $action;

    if ((ws_change_decision_private($type) && !in_array($name, ws_change_decision_open($type), true))
        || in_array($name, ws_change_decision_left_out($type, $named), true)) {
        return '';
    }

    if (!$named) {
        return ($action === 'update') ? 'label' : '';
    }

    if ($own) {
        return 'value';
    }

    if (in_array($action, array('create', 'delete'), true) && ws_change_decision_record_alone($type)) {
        return '';
    }

    // A record's translated texts are its answers in another language.
    if (((string) $type === 'record_translation') || in_array($name, ws_change_decision_unsaid($type), true)) {
        // Nothing of a deleted record changed.
        return ($action === 'delete') ? '' : 'label';
    }

    return 'value';
}

/**
 * How a field said without its value is named: by its label; the answers of
 * a submitted form by the fields whose answer changes, the ones not named
 * counted (ws_change_answer_labels()).
 *
 * @param array      $field  ws_change_field()
 * @param mixed      $to     the new value
 * @param array|null $record ws_change_record() before the change
 * @return array label, count (how many answers, where none is named; else 0)
 */
function ws_change_decision_label($field, $to, $record)
{
    if ((string) $field[0] !== 'answers') {
        return array('label' => (string) $field[2], 'count' => 0);
    }

    $changed = ws_change_answer_labels($to, $record);

    if (empty($changed['labels'])) {
        return array('label' => (string) $field[2], 'count' => $changed['more']);
    }

    $label = implode(', ', $changed['labels']);

    return array(
        'label' => ($changed['more'] > 0) ? lang(array('string' => '{var:1}, and {var:2} more', 'vars' => array($label, $changed['more']))) : $label,
        'count' => 0,
    );
}

/**
 * The line of a decision for a field said without its value.
 *
 * @param array      $field
 * @param mixed      $to
 * @param array|null $record
 * @return string
 */
function ws_change_decision_label_line($field, $to, $record)
{
    $label = ws_change_decision_label($field, $to, $record);

    return ($label['count'] > 0)
        ? $label['label'] . ': ' . lang(array('string' => '{var:1} changed', 'vars' => $label['count']))
        : lang(array('string' => '{var:1}: changed', 'vars' => $label['label']));
}

/**
 * The fields of a submitted form a change gives another answer, by their
 * label, else their name. A field staff keep to themselves, a signature, a
 * file and one the form does not know are counted and not named, and so are
 * the ones past the tenth. Pure.
 *
 * @param array      $to     field name => answer
 * @param array|null $record ws_change_record(): __answers, __answer_kinds
 * @return array labels, more
 */
function ws_change_answer_labels($to, $record)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_record_title.php');
    $labels = array();
    $more = 0;

    foreach ((array) $to as $name => $answer) {
        if (is_scalar($answer) && isset($record['__answers'][$name]) && ((string) $record['__answers'][$name] === (string) $answer)) {
            continue;
        }

        $kind = $record['__answer_kinds'][$name] ?? null;

        if (!is_array($kind) || !empty($kind['staff']) || in_array((string) ($kind['type'] ?? ''), array('signature', 'file upload'), true) || (count($labels) >= 10)) {
            $more++;
            continue;
        }

        $labels[] = ws_change_answer_label($kind['label'] ?? '', $name);
    }

    return array('labels' => $labels, 'more' => $more);
}

/**
 * A change that is asked for, in the words of the decision that will follow
 * it (ws_scheduled_change_said()): the record by the same name, a value where
 * the decision gives it, the field alone where it names one without its value
 * or leaves it out. Plain text: a tag goes by its number.
 *
 * @param array      $types     ws_change_types()
 * @param string     $type
 * @param string     $action    update | delete
 * @param array      $values    field => new value
 * @param array|null $record    the record as it is now
 * @param int        $record_id
 * @param string     $label     ws_assist_up_record_label()
 * @param bool       $named     ws_change_decision_named()
 * @param bool       $own       the person's own talk (ws_ai_pk_own_talk())
 * @return array name, text
 */
function ws_change_asked_said($types, $type, $action, $values, $record, $record_id, $label = '', $named = true, $own = false)
{
    $kind = $types[$type];
    $name = ws_change_said_name($kind, $type, $action, array(), $record, $record_id, $label, $named, $own);
    $name = (strpos($name, '<#') === 0) ? $kind['label'] . ' #' . (int) $record_id : $name;

    if ((string) $action === 'delete') {
        return array('name' => $name, 'text' => lang(array('string' => 'Delete {var:1}', 'vars' => $name)));
    }

    $parts = array();

    foreach ((array) $values as $field_name => $value) {
        $field = ws_change_field($kind, (string) $field_name);

        if ($field === null) {
            continue;
        }

        if (ws_change_decision_says($type, $field_name, $action, $named, $own) === 'value') {
            $parts[] = $field[2] . ' → “' . ws_scheduled_value_label($type, $field_name, $value) . '”';
            continue;
        }

        $told = ws_change_decision_label($field, $value, $record);
        $parts[] = $told['label'] . (($told['count'] > 0) ? ' (' . $told['count'] . ')' : '');
    }

    return array('name' => $name, 'text' => lang(array('string' => 'Change {var:1}: {var:2}', 'vars' => array($name, implode(', ', $parts)))));
}

/**
 * Which fields a change says it changed where its record goes by kind and
 * number only (ws_change_decision_named()): their labels, no value. Pure, but
 * for lang().
 *
 * @param array   $kind   the kind (ws_change_types())
 * @param string  $type
 * @param array[] $fields name, from, to
 * @return string[]
 */
function ws_change_decision_changed($kind, $type, $fields)
{
    $out = array();

    foreach ((array) $fields as $item) {
        $name = (string) ($item['name'] ?? '');
        $field = ws_change_field($kind, $name);

        if (($field === null) || (ws_change_decision_says($type, $name, 'update', false) === '')) {
            continue;
        }

        $out[] = $field[2];
    }

    return $out;
}

/**
 * Whether a bulk change's summary keeps its values and its search words: not
 * for a private kind, nor where the decision names its records by kind and
 * number only, nor for a field a decision gives no value of. Pure.
 *
 * @param string   $type
 * @param string[] $names the fields it changes
 * @param bool     $named ws_change_decision_named() of its records
 * @return bool
 */
function ws_change_bulk_values_said($type, $names = array(), $named = false)
{
    if (ws_change_decision_private($type) || !$named) {
        return false;
    }

    foreach ((array) $names as $name) {
        if (((string) $name !== '') && (ws_change_decision_says($type, $name, 'update') !== 'value')) {
            return false;
        }
    }

    return true;
}

/**
 * Whether a field's new value is shown to each reader as they may see it: a
 * new campaign's contact groups and the one a product's buyers join
 * (ws_ai_cn_groups_show()), an event's calendars
 * (ws_change_calendars_of()). Pure.
 *
 * @param string $type
 * @param string $name
 * @return bool
 */
function ws_change_reader_field($type, $name)
{
    // An ERP account's contact and whose prices it uses (ws_change_ea_entry()).
    if (((string) $type === 'erp_account') && in_array((string) $name, array('contact_id', 'price_account_id'), true)) {
        return true;
    }

    if (((string) $type === 'product') && ((string) $name === 'contact_group_id')) {
        return true;
    }

    if (((string) $type === 'calendar_event') && ((string) $name === 'calendar_ids')) {
        return true;
    }

    return ((string) $type === 'campaign') && in_array((string) $name, array('contact_group_ids', 'excluded_contact_group_ids'), true);
}

/**
 * Those fields of a card drawn for one reader, for another place that draws
 * the same change for them (assist_diff.php). Pure.
 *
 * @param string  $type
 * @param array[] $items the card's fields (ws_changes_map())
 * @return string[] name => new value
 */
function ws_change_reader_shown($type, $items)
{
    $out = array();

    foreach ((array) $items as $item) {
        if (ws_change_reader_field($type, (string) ($item['name'] ?? ''))) {
            $out[(string) $item['name']] = (string) $item['to'];
        }
    }

    return $out;
}

/**
 * The kinds without a right whose card is read by whoever may open the record
 * the change is on (ws_change_reader_record()).
 *
 * @return string[]
 */
function ws_change_record_gated()
{
    return array('note', 'note_keep', 'note_group', 'table_row', 'flow_state', 'keeper_rhythm', 'message_file', 'message_mark', 'message_task', 'task_restore',
        'short_link', 'glossary_term', 'booking_room', 'booking_needs');
}

/**
 * The kinds without a right whose card is read by whoever reaches the place
 * the change is made in (ws_change_place_reached()): an e-mail conversation,
 * a channel, a task, the folder of a page, a file or a folder, a menu, the
 * team's plan, the 404 log, Content review, the translations.
 *
 * @return string[]
 */
function ws_change_place_gated()
{
    return array(
        'mail_reply', 'channel', 'channel_file', 'channel_note', 'channel_message', 'memory', 'note_word',
        'task', 'task_note', 'task_file', 'task_copy', 'task_item', 'task_repeat', 'task_handover', 'task_timer', 'approval',
        'page', 'page_text', 'page_publish', 'page_new', 'form_new', 'file', 'translation', 'comment', 'plan_item', 'folder', 'menu_item',
        'redirect', 'review_date', 'translation_update',
    );
}

/**
 * The kinds with a right that is narrowed for the user role to some of its
 * records, which their card asks as well: a submitted form by the folder of
 * its form, an event by its calendars, a record's review date by the folder
 * and the person, a contact and a contact group by the groups given to the
 * person, a campaign by who made it. Pure.
 *
 * @return string[]
 */
function ws_change_right_narrowed()
{
    return array('form', 'record_new', 'record_translation', 'record_review_date', 'calendar_event', 'calendar', 'event_location',
        'contact', 'contact_group', 'group_members', 'campaign');
}

/**
 * The heading of a card that does not show its values and whose record is not
 * shown by its tag: what is done to a record of the kind, in plain words.
 * A name is one of the values. Pure.
 *
 * @param string $label  the kind's label
 * @param string $action create, update, delete, ...
 * @param string $status ws_ai_changes.status
 * @param bool   $binned a deletion goes to the Recycle Bin (ws_change_binned())
 * @return string
 */
function ws_change_kind_said($label, $action, $status, $binned = false)
{
    $done = in_array((string) $status, array('applied', 'undone'), true);

    if ((string) $action === 'create') {
        $words = $done ? '{var:1} was added' : '{var:1} to be added';
    } elseif (((string) $action === 'delete') && $binned) {
        $words = $done ? '{var:1} was moved to the Recycle Bin' : '{var:1} to be moved to the Recycle Bin';
    } elseif ((string) $action === 'delete') {
        $words = $done ? '{var:1} was deleted' : '{var:1} to be deleted';
    } else {
        $words = $done ? '{var:1} was changed' : '{var:1} to be changed';
    }

    return lang(array('string' => $words, 'vars' => (string) $label));
}

/**
 * The kinds whose cards ask many records in one query for a reader below the
 * managers (ws_change_rows_reached()). Pure.
 *
 * @return string[]
 */
function ws_change_asked_together()
{
    return array('redirect', 'review_date', 'record_review_date', 'record_translation', 'translation_update',
        'calendar_event', 'calendar', 'contact', 'contact_group', 'group_members', 'campaign');
}

/**
 * Whether a reader reaches the place a change of ws_change_place_gated() or
 * ws_change_right_narrowed() is made in: its record, else the place its
 * fields name. A new task that names no channel, a record that is gone and a
 * field that names nothing are reached by nobody here; the person who asked
 * is let in before.
 *
 * @param array  $viewer
 * @param string $type
 * @param array  $row    ws_ai_changes
 * @return bool
 */
function ws_change_place_reached($viewer, $type, $row)
{
    ws_change_open_load();
    $id = (int) $row['record_id'];
    $ids = ($id > 0) ? array($id) : array();
    $values = array_column((array) json_decode((string) ($row['fields'] ?? ''), true), 'to', 'name');
    $named = function ($name) use ($values) {
        $value = $values[$name] ?? 0;
        $value = is_array($value) ? reset($value) : $value;

        return is_scalar($value) ? (int) $value : 0;
    };
    $channel = function ($channel_id) use ($viewer) {
        $channel = ($channel_id > 0) ? ws_channel($channel_id) : null;

        return is_array($channel) && ws_can_read_channel($viewer, $channel);
    };
    $task = function ($task_id) use ($viewer) {
        $task = ($task_id > 0) ? ws_task($task_id) : null;
        $task = (!$task && ($task_id > 0) && ws_task_bin_ready()) ? ws_task_binned($task_id) : $task;

        return is_array($task) && ws_can_see_task($viewer, $task);
    };

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');

    switch ((string) $type) {
        case 'mail_reply':
            return ($named('conversation_id') > 0) && ws_ai_mk_sees($viewer, $named('conversation_id'));

        case 'channel':
            return $channel($id);

        case 'channel_file':
        case 'channel_note':
        case 'channel_message':
        case 'memory':
        case 'note_word':
            return $channel($named('channel_id'));

        case 'task':
            return ($id > 0) ? $task($id) : $channel($named('channel_id'));

        // Their record is the note, the task or the copy they made.
        case 'task_note':
        case 'task_file':
        case 'task_copy':
        case 'approval':
            return $task($named('task_id'));

        case 'task_item':
        case 'task_repeat':
        case 'task_handover':
        case 'task_timer':
            return $task($id);

        case 'page':
        case 'page_text':
        case 'page_publish':
        case 'translation':
            return ($id > 0) && ws_change_allowed($viewer, 'page', $id);

        // Made, by the gate of the page or the file; before it, by the folder
        // it will lie in.
        case 'page_new':
        case 'form_new':
            return ($id > 0) ? ws_change_allowed($viewer, 'page', $id) : ws_change_folder_reached($viewer, $type, $row);

        case 'file':
            return ($id > 0) ? ws_change_allowed($viewer, 'file', $id) : ws_change_folder_reached($viewer, $type, $row);

        case 'folder':
            return ($id > 0) ? ws_change_reader_record($viewer, $type, $id) !== null : ws_change_folder_reached($viewer, $type, $row);

        case 'menu_item':
            return ($id > 0) ? ws_change_reader_record($viewer, $type, $id) !== null : ws_ai_content_menu_access($viewer, $named('menu_id'));

        case 'comment':
            return ($id > 0) && ws_change_allowed($viewer, 'comment', $id);

        // As the decision asks each reader of the channel. A new one of these
        // is in nobody's calendars or contact groups yet.
        case 'redirect':
        case 'review_date':
        case 'record_review_date':
        case 'record_translation':
        case 'translation_update':
        case 'calendar':
        case 'event_location':
        case 'contact':
        case 'contact_group':
        case 'group_members':
        case 'campaign':
            return isset($row['reached']) ? $row['reached'] : ws_change_people_open(array($viewer), $type, $ids);

        // A new one by the calendars it will stand in.
        case 'calendar_event':
            foreach ($ids ? array() : (array) ($values['calendar_ids'] ?? array()) as $calendar_id) {
                if (is_scalar($calendar_id) && ws_change_calendar_access($viewer, (int) $calendar_id)) {
                    return true;
                }
            }

            return isset($row['reached']) ? $row['reached'] : ws_change_people_open(array($viewer), $type, $ids);

        // A submitted form has a folder, its form's, before it is made too.
        case 'form':
        case 'record_new':
            return ws_change_folder_reached($viewer, $type, $row);

        // Every member of the team sees every item, as on the calendar.
        case 'plan_item':
            return !empty($viewer['member']);
    }

    return false;
}

/**
 * The kinds without a right whose card is read by whoever reads the channel
 * it stands in. A kind without a right that stands in none of these lists,
 * nor has a gate of its own in ws_change_sees(), is read by the person who
 * asked alone.
 *
 * @return string[]
 */
function ws_change_channel_read()
{
    return array('note_copy', 'setting', 'maintenance_page', 'own_status', 'own_quiet_hours');
}

/**
 * Whether a reader reads a change's values for having asked for it: while
 * its record is not made yet there is none to ask about; after that the
 * record's right decides, at each read, whatever the reader's role. Pure.
 *
 * @param array $viewer
 * @param array $row    ws_ai_changes
 * @return bool
 */
function ws_change_asker_reads($viewer, $row)
{
    return ((int) ($row['requested_by'] ?? 0) === (int) $viewer['id']) && ((int) ($row['record_id'] ?? 0) <= 0);
}

/**
 * Whether what a deleted record held stays on its change's card for this
 * reader: where a right alone opens it, a narrowed one and the redirects to
 * the managers; not where the card asks the record, which is gone then. Pure.
 *
 * @param array  $viewer
 * @param string $type
 * @param string $right the kind's right (ws_change_types())
 * @return bool
 */
function ws_change_deleted_kept($viewer, $type, $right)
{
    if (in_array((string) $type, array_merge(array('redirect'), ws_change_right_narrowed()), true)) {
        return (int) ($viewer['role'] ?? 9) < 3;
    }

    return ((string) $right !== '') || ((string) $type === 'plan_item');
}

/**
 * Whether a person reads what a stored change proposes, for the places that
 * tell it without its card: the card's rule, of a change of many for every
 * record it is on, of a flow draft for the flow it is about. What is not a
 * kind of record keeps its own rule.
 *
 * @param array $viewer
 * @param array $row    ws_ai_changes
 * @return bool
 */
function ws_change_values_read($viewer, $row)
{
    $type = (string) ($row['record_type'] ?? '');
    $kind = ws_change_types()[$type] ?? null;

    if ($type === 'flow') {
        return ws_flow_draft_sees($viewer, $row, json_decode((string) ($row['snapshot'] ?? ''), true));
    }

    if ($kind === null) {
        return true;
    }

    if ((string) ($row['action'] ?? '') !== 'bulk') {
        return ws_change_sees($viewer, $type, $kind['right'], $row);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');
    $spec = json_decode((string) ($row['fields'] ?? ''), true);

    if (ws_ai_mk_is($spec)) {
        $sample = (array) (json_decode((string) ($row['snapshot'] ?? ''), true)['sample'] ?? array());

        return count(ws_ai_mk_sample_for($viewer, $sample)) === count($sample);
    }

    if (ws_bulk_work_is($spec)) {
        foreach ((array) ($spec['rows'] ?? array()) as $one) {
            if (!ws_change_sees($viewer, $type, $kind['right'], ws_bulk_work_single($row, $spec, $one))) {
                return false;
            }
        }

        return true;
    }

    return ws_change_sees_many($viewer, $type, $kind['right'], $row);
}

/**
 * Whether a person holds the right a kind of record is read by; a kind that
 * has none is read record by record. What the work card hides a change's
 * values by, and what a flow's check names a decider by. Pure.
 *
 * @param array  $viewer
 * @param string $right the kind's right (ws_change_types())
 * @return bool
 */
function ws_change_right_held($viewer, $right)
{
    return ((string) $right === '') || !empty($viewer[$right]);
}

/**
 * Whether a reader sees a proposed change's values: they hold the kind's
 * right, or, for a kind that has none, may open the record the change is on
 * or reach the place it is made in; the person who asked too, once there is a
 * record (ws_change_asker_reads()).
 * A record not made yet is seen by the person who asked and by whoever
 * reaches the place it will lie in, as the record itself once made; a booking
 * by whoever reaches every booking, a table row by whoever reaches its table.
 *
 * @param array  $viewer
 * @param string $type
 * @param string $right the kind's right (ws_change_types())
 * @param array  $row   ws_ai_changes
 * @return bool
 */
function ws_change_sees($viewer, $type, $right, $row)
{
    if (!ws_change_right_held($viewer, $right)) {
        return false;
    }

    // A person's own plan: the person it was drafted for, nobody else, and
    // once made while they may see it.
    if ((string) $type === 'own_plan') {
        return ((int) ($viewer['id'] ?? 0) > 0) && ((int) ($row['requested_by'] ?? 0) === (int) $viewer['id'])
            && (ws_change_asker_reads($viewer, $row) || (ws_change_reader_record($viewer, $type, (int) $row['record_id']) !== null));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');

    // A record of the memory: whoever reads that memory.
    if ((string) $type === 'memory_record') {
        return ws_memory_record_sees($viewer, $row);
    }

    // An e-mail conversation: whoever reads the channel it is kept in.
    if ((string) $type === 'mail_state') {
        return ws_ai_mk_sees($viewer, (int) $row['record_id']);
    }

    $asker = ws_change_asker_reads($viewer, $row);

    if ((string) $type === 'booking') {
        return ((int) $row['record_id'] > 0)
            ? ws_change_allowed($viewer, 'booking', (int) $row['record_id'])
            : ($asker || (ws_ai_agenda_booking_scope($viewer) === null));
    }

    // A task's note, a time entry; a board's columns and fields.
    if (in_array((string) $type, array('task_note_edit', 'task_time'), true)) {
        return ws_ai_tk_sees($viewer, (string) $type, $row);
    }

    if (isset(ws_ai_bk_scopes()[(string) $type])) {
        return ws_ai_bk_sees($viewer, (string) $type, $row);
    }

    if (in_array((string) $type, ws_change_right_narrowed(), true)) {
        return $asker || ws_change_place_reached($viewer, $type, $row);
    }

    if (((string) $right !== '') || $asker || in_array((string) $type, ws_change_channel_read(), true)) {
        return true;
    }

    if (in_array((string) $type, ws_change_place_gated(), true)) {
        return ws_change_place_reached($viewer, $type, $row);
    }

    // A kind that is closed has no record's right to ask.
    if (!in_array((string) $type, ws_change_record_gated(), true)) {
        return (int) $row['requested_by'] === (int) $viewer['id'];
    }

    if ((int) $row['record_id'] > 0) {
        return ws_change_reader_record($viewer, $type, (int) $row['record_id']) !== null;
    }

    if ((string) $type === 'table_row') {
        $values = array_column((array) json_decode((string) ($row['fields'] ?? ''), true), 'to', 'name');
        $table_id = (int) ($values['table_id'] ?? 0);

        return ($table_id > 0) && (ws_wtable_access($viewer, ws_wtable($table_id)) !== '');
    }

    return in_array((string) $type, array('short_link', 'glossary_term', 'booking_room'), true) && ws_change_allowed($viewer, $type, 0);
}

/**
 * Whether a reader sees the values, the search words and the names on the card
 * of a change of many: they hold the kind's right and, for pages, files and
 * the kinds of ws_change_right_narrowed(), open every record it is on. E-mail
 * conversations, tasks and plan items are kept to the rows a reader sees
 * instead (ws_changes_map()). The person who asked reads new records and a
 * closed kind as well.
 *
 * @param array  $viewer
 * @param string $type
 * @param string $right the kind's right (ws_change_types())
 * @param array  $row   ws_ai_changes
 * @return bool
 */
function ws_change_sees_many($viewer, $type, $right, $row)
{
    if (!ws_change_right_held($viewer, $right)) {
        return false;
    }

    $asker = ((int) $row['requested_by'] === (int) $viewer['id']);

    if ($asker && ((string) (json_decode((string) $row['fields'], true)['action'] ?? '') === 'create')) {
        return true;
    }

    if (!in_array((string) $type, array_merge(array('page', 'file'), ws_change_right_narrowed()), true)) {
        return $asker || ((string) $right !== '');
    }

    ws_change_open_load();

    // Whoever opens every record of the kind is asked for none.
    if (ws_change_people_open(array($viewer), $type, array())) {
        return true;
    }

    $ids = ws_bulk_reached($row);

    return $ids && ws_change_people_open(array($viewer), $type, $ids);
}

/**
 * How a decision names its record: by its tag, else by its name and kind,
 * else by its kind and number. A private kind without a tag goes by $label,
 * which holds nothing of the customer. Pure.
 *
 * @param array  $kind      the kind (ws_change_types())
 * @param string $type
 * @param string $name      the record's name, '' for none
 * @param int    $record_id
 * @param string $label     what the record is called where its kind has no
 *                          name (ws_assist_up_record_label())
 * @return string
 */
function ws_change_decision_name($kind, $type, $name, $record_id, $label = '')
{
    // A deleted task has no tag until it is back.
    $tag = ((string) $kind['tag'] !== '') ? (string) $kind['tag'] : (string) ($kind['done_tag'] ?? '');

    if ($tag !== '') {
        return '<#' . $tag . ':' . (int) $record_id . '>';
    }

    $name = (ws_change_decision_private($type) || ((string) $name === '')) ? (string) $label : (string) $name;

    if ($name !== '') {
        return '“' . $name . '” (' . $kind['label'] . ')';
    }

    return ws_change_decision_unnamed($kind, $type, $record_id);
}

/**
 * How a record is called where its name is not told: by its kind and number,
 * one kept in a channel (ws_change_decision_kind_alone()) by its kind. Pure.
 *
 * @param array  $kind the kind (ws_change_types())
 * @param string $type
 * @param int    $record_id
 * @return string
 */
function ws_change_decision_unnamed($kind, $type, $record_id)
{
    $numbered = ((int) $record_id > 0) && ws_change_decision_numbered($type) && !ws_change_decision_kind_alone($type);

    return $kind['label'] . ($numbered ? ' #' . (int) $record_id : '');
}

/**
 * The kinds kept in a channel and told by their kind alone outside it, with
 * no number either: a memory, a note, a Word file and a file of a channel.
 * Pure.
 *
 * @return string[]
 */
function ws_change_decision_kinds_alone()
{
    return array('memory', 'channel_note', 'note_word', 'channel_file', 'channel_message');
}

/**
 * Whether a kind is one of ws_change_decision_kinds_alone(). Pure.
 *
 * @param string $type
 * @return bool
 */
function ws_change_decision_kind_alone($type)
{
    return in_array((string) $type, ws_change_decision_kinds_alone(), true);
}

/**
 * Where a decision names a record of a kind and gives its values: every kind
 * the proposals know stands in one of these lists, and one in none of them
 * is told as if in 'own'. Pure.
 *
 * A record is named, and its values given, in a channel where every reader
 * could open it (ws_change_readers_open()), and in the person's own talk;
 * ws_change_decision_private(), _left_out() and _unsaid() hold fields back
 * there too.
 *
 * named  every visitor of the site reads it
 * site   where it is on the site for every visitor
 * team   every member of the team opens it; not where a guest reads along
 * open   where every reader holds the kind's right and reaches the record
 * shared in the channel it is kept in, and anywhere among the team while
 *        that channel is open to the team
 * place  in the channel it is kept in alone (ws_change_places()); like
 *        shared, not where a guest reads along
 * own    in the person's own talk alone: some people only may open it
 *
 * @return array named, site, team, open, shared, place, own => string[]
 */
function ws_change_decision_kinds()
{
    return array(
        'named'  => array('setting', 'maintenance_page'),
        'site'   => array(
            'page', 'page_new', 'page_text', 'page_publish', 'page_restore', 'page_times', 'review_date', 'form_new', 'file', 'comment', 'translation',
        ),
        'team'   => array('plan_item', 'own_status'),
        'open'   => array(
            // The shop.
            'product', 'product_new', 'product_group', 'product_attribute', 'variant_set', 'stock', 'offer', 'order', 'return',
            'gift_card', 'commission', 'cart_quote', 'subscription', 'referral_source', 'currency', 'exchange_rates', 'tax_zone', 'country', 'state',
            'shipping_method', 'shipping_zone', 'arrival_date', 'ship_date_adjustment', 'verified_address',
            // People, customers and accounts.
            'contact', 'contact_group', 'group_members', 'campaign', 'user', 'erp_account', 'erp_quote', 'erp_invoice', 'erp_make',
            // Calendars and bookings.
            'calendar', 'calendar_day', 'calendar_event', 'event_location', 'booking', 'booking_room', 'booking_needs',
            // The site's content, on its own screens.
            'bundle_publish', 'common_region', 'ad', 'ad_region', 'auto_dialog', 'menu_item', 'short_link', 'redirect', 'folder',
            'form', 'record_new', 'record_translation', 'record_review_date', 'glossary_term', 'translation_update',
        ),
        'shared' => array(
            'channel', 'board_column', 'board_field', 'board_statuses', 'board_import',
            'task', 'task_note', 'task_note_edit', 'task_file', 'task_copy', 'task_item', 'task_repeat', 'task_restore', 'task_handover',
            'task_time', 'task_timer',
        ),
        'place'  => array(
            'channel_file', 'channel_note', 'channel_message', 'memory', 'note_word',
            'mail_reply', 'mail_state', 'message_file', 'message_mark', 'message_task', 'approval',
        ),
        'own'    => array('note', 'note_keep', 'note_copy', 'note_group', 'table_row', 'flow_state', 'keeper_rhythm', 'own_plan', 'own_quiet_hours', 'memory_record'),
    );
}

/**
 * The list of ws_change_decision_kinds() a kind stands in. Pure.
 *
 * @param string $type
 * @return string a key of ws_change_decision_kinds(), '' for a kind in none
 */
function ws_change_decision_told($type)
{
    foreach (ws_change_decision_kinds() as $told => $kinds) {
        if (in_array((string) $type, $kinds, true)) {
            return $told;
        }
    }

    return '';
}

/**
 * Whether a kind's record is one only some people open, so that a card says
 * its name to its reader by their own rights (ws_change_reader_name()). Pure.
 *
 * @param string $type
 * @return bool
 */
function ws_change_decision_kept($type)
{
    return in_array(ws_change_decision_told($type), array('', 'place', 'own'), true);
}

/**
 * Whether the number of a kind's record names it to a person: not that of an
 * e-mail conversation, nor of the one maintenance page, nor of a person's own status, quiet hours and plan.
 * Pure.
 *
 * @param string $type
 * @return bool
 */
function ws_change_decision_numbered($type)
{
    return !in_array((string) $type, array('mail_reply', 'mail_state', 'maintenance_page'), true) && !in_array((string) $type, ws_ai_pk_own_kinds(), true);
}

/**
 * Whether the number of the record stands beside a decision where decisions
 * are listed: that of an e-mail conversation, and of what is told by its kind
 * alone (ws_change_decision_kind_alone()), only in the channel it is kept in
 * and in a person's talk with an assistant.
 *
 * @param string $type
 * @param int    $record_id
 * @param int    $channel_id where the decision is posted
 * @param array  $values     field => new value, which name a new record's channel
 * @return bool
 */
function ws_change_decision_number_told($type, $record_id, $channel_id, $values = array())
{
    if (ws_change_decision_kind_alone($type)) {
        ws_change_open_load();

        return in_array((int) $channel_id, ws_change_places($type, null, array('values' => $values)), true)
            || ws_channel_is_assistant_talk(ws_channel((int) $channel_id));
    }

    if (!in_array((string) $type, array('mail_reply', 'mail_state'), true)) {
        return true;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');
    $kept = ws_ai_mk_channel((int) $record_id);

    return ($kept && ((int) $kept['id'] === (int) $channel_id)) || ws_channel_is_assistant_talk(ws_channel((int) $channel_id));
}

/**
 * What is said where "was added" would be wrong: of an answer to an e-mail,
 * that it was drafted or sent; of a day, that it was closed. '' for any
 * other kind. Pure but for lang().
 *
 * @param string $type
 * @param array  $values field => new value
 * @param string $lines  the values told, '' where none is
 * @return string
 */
function ws_change_decision_answer($type, $values, $lines)
{
    if ((string) $type === 'calendar_day') {
        return trim(lang(array('string' => 'The day was closed on Claude\'s proposal. {var:1}', 'vars' => $lines)));
    }

    if ((string) $type !== 'mail_reply') {
        return '';
    }

    return trim(!empty($values['send'])
        ? lang(array('string' => 'An e-mail answer was sent on Claude\'s proposal. {var:1}', 'vars' => $lines))
        : lang(array('string' => 'An e-mail answer was drafted on Claude\'s proposal. {var:1}', 'vars' => $lines)));
}

/**
 * Whether a decision may name a record by the name it holds and give its
 * values: in the person's own talk, and where every reader of the channel
 * could open the record (ws_change_readers_open()), since they all read the
 * decision.
 *
 * @param array      $viewer  the person who applies the change
 * @param string     $type
 * @param array|null $record  the record before the change; for a new one the
 *                            change's values
 * @param array|null $channel where the decision is posted
 * @param array      $change  action, id, values, ids (ws_change_readers_open())
 * @return bool
 */
function ws_change_decision_named($viewer, $type, $record, $channel, $change = array())
{
    ws_change_open_load();

    return ws_ai_pk_own_talk($channel, (int) $viewer['id']) || ws_change_readers_open($type, $record, $channel, $change);
}

/**
 * The name of a record once a change is made: the one the change gives it,
 * else, where $named, the one it held. Pure.
 *
 * @param array      $kind   the kind (ws_change_types())
 * @param string     $type
 * @param array      $values field => new value
 * @param array|null $record the record before the change
 * @param bool       $named  ws_change_decision_named()
 * @return string
 */
function ws_change_name_after($kind, $type, $values, $record, $named)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');

    // A board's names stay with the people who read it.
    if (!$named && function_exists('ws_ai_bk_scopes') && isset(ws_ai_bk_scopes()[(string) $type])) {
        return '';
    }

    $row = $named ? (array) $record : array();

    foreach ((array) $values as $name => $value) {
        $column = (string) (ws_change_field($kind, (string) $name)[3] ?? '');

        if (is_scalar($value)) {
            $row[($column !== '') ? $column : (string) $name] = $value;
        }
    }

    return ws_change_record_name($type, $row, $kind);
}

/**
 * How a scheduled action and a flow's change box name the record of a change,
 * as a decision does: by its tag, else its name, else its kind and number; a
 * deleted one, whose tag cannot stand in any more, by its name and number, or
 * by its number alone where the name is not told. Pure.
 *
 * @param array      $kind      the kind (ws_change_types())
 * @param string     $type
 * @param string     $action    update | delete
 * @param array      $values    field => new value, a name among them being one
 *                              it is told by
 * @param array|null $record    the record before the change
 * @param int        $record_id
 * @param string     $label     ws_assist_up_record_label()
 * @param bool       $named     ws_change_decision_named()
 * @param bool       $own       the person's own talk (ws_ai_pk_own_talk())
 * @return string
 */
function ws_change_said_name($kind, $type, $action, $values, $record, $record_id, $label, $named, $own = false)
{
    $told = ws_change_decision_name_said($type, $named, $own);
    $label = $told ? $label : '';

    if ((string) $action === 'delete') {
        $numbered = ws_change_decision_unnamed($kind, $type, $record_id);
        $name = ($told && !ws_change_decision_private($type)) ? ws_change_record_name($type, (array) $record, $kind) : '';

        return ($name !== '') ? '“' . $name . '” (' . $numbered . ')' : $numbered;
    }

    return ws_change_decision_name($kind, $type, $told ? ws_change_name_after($kind, $type, $values, $record, true) : '', $record_id, $label);
}

/**
 * How the message of an undo names its record, as the decision of the change
 * does: a record put back by ws_change_decision_name(), one taken away, whose
 * tag cannot stand in any more, by its name and number. Without $named, and
 * for a private kind taken away, by its kind and number alone. Pure, but for
 * a setting's heading.
 *
 * @param array      $kind      the kind (ws_change_types())
 * @param string     $type
 * @param string     $action    of the way back: update | delete
 * @param array      $values    field => the value put back
 * @param array|null $record    the record before the undo
 * @param int        $record_id
 * @param string     $label     ws_assist_up_record_label()
 * @param bool       $named     ws_change_decision_named()
 * @return string
 */
function ws_change_undo_name($kind, $type, $action, $values, $record, $record_id, $label, $named)
{
    if ((string) $type === 'setting') {
        return ws_change_setting_heading(array_keys((array) $values));
    }

    $named = ws_change_decision_name_said($type, $named);
    // What a record without a name is called may hold its words.
    $label = $named ? $label : '';

    if ((string) $action !== 'delete') {
        return ws_change_decision_name($kind, $type, $named ? ws_change_name_after($kind, $type, $values, $record, true) : '', $record_id, $label);
    }

    $name = ($named && !ws_change_decision_private($type)) ? ws_change_record_name($type, (array) $record, $kind) : '';
    $tag = ws_change_decision_unnamed($kind, $type, $record_id);

    return ($name !== '') ? '“' . $name . '” (' . $tag . ')' : $tag;
}

/**
 * What a field that holds a record's number points at: a channel, a file, a
 * contact, a page, a menu, a folder, a note or a group of notes; '' for any
 * other field. Pure.
 *
 * @param string $type
 * @param string $name
 * @return string a kind of ws_change_point_tagged(), message | menu |
 *                menu_item | folder | note | note_group | ''
 */
function ws_change_points_to($type, $name)
{
    $points = array(
        'channel_file' => array('channel_id' => 'channel', 'file_id' => 'file'),
        'task_file'    => array('file_id' => 'file'),
        'memory'       => array('channel_id' => 'channel'),
        'note_keep'    => array('group_id' => 'note_group', 'channel_id' => 'channel', 'share_channel_id' => 'channel'),
        'note_copy'    => array('note_id' => 'note'),
        'channel_note' => array('channel_id' => 'channel'),
        'channel_message' => array('channel_id' => 'channel', 'message_id' => 'message'),
        'note_word'    => array('channel_id' => 'channel', 'note_id' => 'note'),
        'board_column' => array('channel_id' => 'channel'),
        'board_field'  => array('channel_id' => 'channel'),
        'board_import' => array('file_id' => 'file'),
        'plan_item'    => array('contact_id' => 'contact'),
        'form'         => array('contact_id' => 'contact'),
        'menu_item'    => array('menu_id' => 'menu', 'parent_id' => 'menu_item', 'page_id' => 'page'),
        'short_link'   => array('page_id' => 'page', 'product_group_id' => 'product_group', 'product_id' => 'product', 'file_id' => 'file'),
        'folder'       => array('parent_id' => 'folder'),
        'redirect'     => array('page' => 'page'),
    );

    return $points[(string) $type][(string) $name] ?? '';
}

/**
 * The kinds a field points at that have a tag each reader resolves by their
 * own rights. Pure.
 *
 * @return string[]
 */
function ws_change_point_tagged()
{
    return array('channel', 'file', 'contact', 'message', 'page', 'product', 'product_group');
}

/**
 * The tag a change's field stands for in a message, '' where the record it
 * points at has none. Pure.
 *
 * @param string $type
 * @param string $name
 * @param mixed  $value
 * @return string
 */
function ws_change_point_tag($type, $name, $value)
{
    $point = ws_change_points_to($type, $name);

    return (in_array($point, ws_change_point_tagged(), true) && is_scalar($value) && ((int) $value > 0)) ? '<#' . $point . ':' . (int) $value . '>' : '';
}

/**
 * The record a field points at as the card shows it to this reader: null
 * when they may not see it or it is gone, so its number stands.
 *
 * @param array  $viewer
 * @param string $point ws_change_points_to()
 * @param int    $id
 * @param array  $refs  ws_refs_resolve() with the card's tags
 * @return array|null to (words), html ('' when the words alone are shown)
 */
function ws_change_point_show($viewer, $point, $id, $refs)
{
    if (in_array($point, ws_change_point_tagged(), true)) {
        $ref = $refs[$point . ':' . (int) $id] ?? null;

        return (is_array($ref) && !empty($ref['known']))
            ? array('to' => (string) $ref['label'], 'html' => ws_render_inline('<#' . $point . ':' . (int) $id . '>', $refs))
            : null;
    }

    // A menu and its items as the menu screens open them, a folder as the
    // file manager does.
    if (($point === 'menu') || ($point === 'menu_item')) {
        $row = db_item(($point === 'menu')
            ? "SELECT id AS menu_id, name FROM menus WHERE id = '" . (int) $id . "'"
            : "SELECT menu_id, name FROM menu_items WHERE id = '" . (int) $id . "'");

        return (is_array($row) && ws_ai_content_menu_access($viewer, (int) $row['menu_id'])) ? array('to' => (string) $row['name'], 'html' => '') : null;
    }

    if ($point === 'folder') {
        $name = db_value("SELECT folder_name FROM folder WHERE folder_id = '" . (int) $id . "'");

        return (((string) $name !== '') && pg_folder_edit_access((int) $id, (int) $viewer['id'], (int) $viewer['role']))
            ? array('to' => pg_row_own_name((string) $name, (int) $id), 'html' => '') : null;
    }

    if ($point === 'note') {
        $note = ws_note_for($viewer, (int) $id, 'view');

        return $note ? array('to' => ws_note_lock_name($viewer, $note), 'html' => '') : null;
    }

    if (($point === 'note_group') && ((int) $id <= 0)) {
        return array('to' => lang('No group'), 'html' => '');
    }

    $group = ($point === 'note_group') ? ws_note_group_reached($viewer, (int) $id) : null;

    return $group ? array('to' => (string) $group['name'], 'html' => '') : null;
}

/**
 * The fields of a kind that name a contact by its number, but for an ERP
 * account's. Pure.
 *
 * @param string $type
 * @return string[]
 */
function ws_change_contact_fields($type)
{
    $fields = array(
        'plan_item'     => array('contact_id'),
        'form'          => array('contact_id', 'contact'),
        'cart_quote'    => array('contact_id'),
        'group_members' => array('add', 'remove'),
    );

    return $fields[(string) $type] ?? array();
}

/**
 * Of the contacts a change was proposed with, those whose number is still
 * the same person's: it was not given again since the proposal, or since the
 * press that applied it.
 *
 * @param array $change ws_ai_changes row
 * @param mixed $ids    a contact number, or several
 * @return int[]
 */
function ws_change_contacts_meant($change, $ids)
{
    $day = (int) ($change['created_at'] ?? 0);

    if (in_array((string) ($change['status'] ?? ''), array('applied', 'undone'), true)) {
        $day = max($day, (int) ($change['decided_at'] ?? 0));
    }

    return array_values(array_filter(array_map('intval', array_filter((array) $ids, 'is_scalar')), function ($id) use ($day) {
        return ($id > 0) && pg_contact_since_holds($id, $day);
    }));
}

/**
 * Whether a field of a change names a contact whose number was given again
 * since: what was proposed is of somebody else.
 *
 * @param array  $change ws_ai_changes row
 * @param string $name
 * @param mixed  $value  what the change writes
 * @return bool
 */
function ws_change_contact_moved($change, $name, $value)
{
    if (!in_array((string) $name, ws_change_contact_fields($change['record_type']), true)) {
        return false;
    }

    $ids = array_filter(array_map('intval', array_filter((array) $value, 'is_scalar')), function ($id) {
        return $id > 0;
    });

    return count(ws_change_contacts_meant($change, $ids)) < count($ids);
}

/**
 * Whether the contact a record holds is today's holder of the number: asked
 * with the day the record was made. One that is gone tells no day.
 *
 * @param array|null $record
 * @param int        $id
 * @return bool
 */
function ws_change_contact_of_day($record, $id)
{
    return pg_contact_since_holds((int) $id, (int) ($record['created_at'] ?? 0));
}

/**
 * Whether a change is of a contact whose number is somebody else's by now:
 * the contact it was proposed on is gone.
 *
 * @param array $change ws_ai_changes row
 * @return bool
 */
function ws_change_contact_gone($change)
{
    return ((string) $change['record_type'] === 'contact') && ((int) $change['record_id'] > 0)
        && !ws_change_contacts_meant($change, (int) $change['record_id']);
}

/**
 * The name of the record without a tag an update was proposed on, for a
 * reader who may open it; '' for anybody else and for a kind not named here.
 *
 * @param array  $viewer
 * @param string $type
 * @param int    $id
 * @return string
 */
function ws_change_reader_name($viewer, $type, $id)
{
    $id = (int) $id;

    if (in_array((string) $type, array('task_note_edit', 'task_time', 'task_restore'), true)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');

        return ws_ai_tk_name($viewer, (string) $type, $id);
    }

    // By its service and time, never by its customer.
    if ((string) $type === 'booking') {
        return ws_change_allowed($viewer, 'booking', $id) ? ws_ai_agenda_booking_label($id) : '';
    }

    if ((string) $type === 'erp_make') {
        return ws_change_allowed($viewer, 'erp_make', $id) ? ws_change_record_name('erp_make', array('id' => $id)) : '';
    }

    // A comment by its words, an address not found by its path.
    if (in_array((string) $type, array('comment', 'redirect'), true)) {
        $name = ws_change_allowed($viewer, $type, $id) ? ws_assist_up_record_label($type, $id) : '';

        return ($name === '/') ? '' : $name;
    }

    $record = ws_change_reader_record($viewer, $type, $id);

    if ($record === null) {
        return '';
    }

    return in_array((string) $type, array('note', 'note_keep'), true)
        ? ws_note_lock_name($viewer, $record)
        : ws_change_record_name($type, $record);
}

/**
 * The record without a tag a change is made on, for a reader who may open it;
 * null for anybody else, for a record that is gone and for a kind not named
 * here. It names the record (ws_change_reader_name()) and opens the card's
 * values (ws_change_sees()).
 *
 * @param array  $viewer
 * @param string $type
 * @param int    $id
 * @return array|null
 */
function ws_change_reader_record($viewer, $type, $id)
{
    $id = (int) $id;
    $record = null;

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');

    switch ((string) $type) {
        case 'note':
        case 'note_keep':
            $record = ws_note_for($viewer, $id, 'view');
            break;

        case 'note_group':
            $record = ws_note_group_reached($viewer, $id);
            break;

        case 'message_file':
        case 'message_mark':
        case 'message_task':
            $message = ws_message($id);
            $channel = (is_array($message) && ((int) $message['deleted_at'] === 0)) ? ws_channel((int) $message['channel_id']) : null;
            $record = ($channel && ws_can_read_channel($viewer, $channel)) ? $message : null;
            break;

        case 'flow_state':
            $record = ws_flow_for($viewer, $id, 'view');
            break;

        // What the keeper does is an administrator's to read.
        case 'keeper_rhythm':
            $record = ws_site_keeper_may($viewer) ? ws_change_record($type, $id) : null;
            break;

        case 'mail_state':
            $record = ws_ai_mk_sees($viewer, $id) ? ws_change_record($type, $id) : null;
            break;

        case 'memory':
            $record = ws_change_record($type, $id);
            $record = (is_array($record) && ws_can_read_channel($viewer, ws_channel((int) $record['channel_id']))) ? $record : null;
            break;

        case 'own_plan':
            $record = ws_personal_plan((int) ($viewer['id'] ?? 0), $id);
            break;

        case 'table_row':
            $record = ws_change_record($type, $id);
            $record = (is_array($record) && (ws_wtable_access($viewer, ws_wtable((int) $record['table_id'])) !== '')) ? $record : null;
            break;

        case 'task_restore':
            $record = (ws_ai_tk_name($viewer, 'task_restore', $id) !== '') ? array('id' => $id) : null;
            break;

        case 'board_column':
        case 'board_field':
            $record = ws_change_record($type, $id);
            $record = (is_array($record) && ws_can_read_channel($viewer, ws_channel((int) $record['channel_id']))) ? $record : null;
            break;

        case 'plan_item':
            $record = ws_change_record($type, $id);
            $record = (is_array($record) && ws_can_edit_event($viewer, $record)) ? $record : null;
            break;

        case 'menu_item':
        case 'short_link':
        case 'folder':
        case 'calendar':
        case 'campaign':
        case 'contact_group':
        case 'event_location':
        case 'glossary_term':
        case 'booking_room':
        case 'booking_needs':
        case 'group_members':
        case 'bundle_publish':
        case 'ad':
        case 'ad_region':
        case 'auto_dialog':
        case 'common_region':
            $record = ws_change_allowed($viewer, $type, $id) ? ws_change_record($type, $id) : null;
            break;
    }

    return is_array($record) ? $record : null;
}

/**
 * The cards of ws_changes_map(), with what every visitor reads on the site
 * told to a reader who may not open the record (ws_change_site_cards()). The
 * rule is loaded only where a card keeps something from its reader.
 *
 * @param array[] $rows ws_ai_changes
 * @param array   $out  the cards by message or request
 * @return array
 */
function ws_change_cards_told($rows, $out)
{
    if (!array_intersect(array_column($rows, 'record_type'), array('product', 'calendar_event'))) {
        return $out;
    }

    foreach ($out as $cards) {
        if (in_array(true, array_column($cards, 'hidden'), true)) {
            ws_change_open_load();

            return ws_change_site_cards($rows, $out);
        }
    }

    return $out;
}

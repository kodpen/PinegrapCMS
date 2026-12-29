<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Page Design Studio's "New post" window (the Pages window's "Content"
 * tab): a new record of a collection whose record page is a page of the
 * open design, made from its Title and the required fields the record page
 * prints nowhere, then written on its page with "Edit content here".
 *
 * The record is made through the Add Submitted Form screen's own writer
 * (pg_submitted_form_create_check(), pg_submitted_form_create()) and saved
 * for later, as that screen's "Save for Later" does: not complete, so it is
 * in no list, feed or sitemap until it is published. Its first revision
 * names the designer as the source. Only who may edit the collection's
 * records on their own screen may make one (pg_rec_edit_may()); where
 * content changes wait for approval, the record is added on its own screen.
 *
 * The rules are pure or run on small readers (pg_rec_new_io()), so they can
 * be run without a database.
 *
 * Memory: docs/memory/designer/record-write-new-post.md
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The live form the window's values are checked in.
const PG_REC_NEW_LIVEFORM = 'pg_record_new_window';

// The longest Title or address the window takes, in characters.
const PG_REC_NEW_TITLE_MAX = 255;

/**
 * The control a field is asked with in the window, '' when the window does
 * not ask it: the in-place controls (pg_rec_edit_control()) but a picture,
 * and 'choice' for a pick list of one answer or radio buttons. A picture, a
 * file, a reference, check boxes and the rest are filled afterwards. Pure.
 *
 * @param array  $field  form_fields row: type, wysiwyg, multiple
 * @param string $kind   pg_coll_field_kinds() kind, '' for none
 * @return string
 */
function pg_rec_new_control($field, $kind = '')
{
    $type = (string) ($field['type'] ?? '');

    if (($kind === '') && (($type === 'radio button') || (($type === 'pick list') && empty($field['multiple'])))) {
        return 'choice';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/record_edit.php');

    $control = pg_rec_edit_control($field, $kind);

    // Only the controls the window draws: a kind the in-place controls gain
    // later stays to be filled beside the page.
    return in_array($control, array('text', 'rich', 'number', 'date'), true) ? $control : '';
}

/**
 * The fields the window asks, in the form's order: the first Title field
 * always, and every other required field the record page has no spot for.
 * An office use only field counts: the person may edit the form's records.
 * A required field without a spot that the window cannot ask is answered
 * in `later`, so the window names it. Pure.
 *
 * @param array $fields  rows: id, required, rss_field, control
 * @param array $spots   ids of the fields the record page prints
 * @return array asked (rows), later (rows), title (the Title field's id, 0 for none)
 */
function pg_rec_new_asked($fields, $spots)
{
    $spot = array();

    foreach ((array) $spots as $id) {
        if (is_scalar($id) && ((int) $id > 0)) {
            $spot[(int) $id] = true;
        }
    }

    $title = 0;

    foreach ((array) $fields as $field) {
        if ((($field['rss_field'] ?? '') === 'title') && (($field['control'] ?? '') !== '')) {
            $title = (int) $field['id'];
            break;
        }
    }

    $asked = array();
    $later = array();

    foreach ((array) $fields as $field) {
        $id = (int) $field['id'];

        if ($id === $title) {
            $asked[] = $field;
            continue;
        }

        if (empty($field['required']) || isset($spot[$id])) {
            continue;
        }

        if (($field['control'] ?? '') === '') {
            $later[] = $field;
        } else {
            $asked[] = $field;
        }
    }

    return array('asked' => $asked, 'later' => $later, 'title' => $title);
}

/**
 * The window's values as the writer takes them: each asked field's value
 * as a string, trimmed for a line of text, a number as the item screen
 * stores it, a formatted text's lines as
 * paragraphs (the window asks plain text), anything sent for a field not
 * asked left out. Pure.
 *
 * @param array $asked   pg_rec_new_asked()['asked']
 * @param mixed $values  field id => value, as sent
 * @return array field id => string
 */
function pg_rec_new_values($asked, $values)
{
    $values = is_array($values) ? $values : array();
    $out = array();

    foreach ($asked as $field) {
        $id = (int) $field['id'];
        $value = $values[$id] ?? ($values[(string) $id] ?? '');
        $value = is_scalar($value) ? str_replace("\r\n", "\n", (string) $value) : '';

        if ($field['control'] === 'rich') {
            $out[$id] = pg_rec_new_paragraphs($value);
        } elseif ($field['control'] === 'number') {
            // Stored as the item's screen stores it ('12,5' as '12.5'), so
            // it sorts and filters as the number; the writer's own check
            // refuses what is no number.
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_import.php');
            $number = pg_submitted_form_import_number($value);
            $out[$id] = ($number === null) ? $value : $number;
        } else {
            $out[$id] = (($field['control'] === 'text') && (($field['type'] ?? '') !== 'text area')) ? trim($value) : $value;
        }
    }

    return $out;
}

/**
 * The asked numbers that can be read two ways as they were typed
 * (pg_submitted_form_number_ways()): pg_rec_new_values() writes them with a
 * point, where '41,034' and '41.034' are one. Pure with $comma given.
 *
 * @param array     $asked  pg_rec_new_asked()['asked']
 * @param mixed     $values field id => value, as sent
 * @param bool|null $comma  whether the page's decimal mark is a comma
 * @return array field id => plain-text message
 */
function pg_rec_new_number_refusals($asked, $values, $comma = null)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_import.php');

    $values = is_array($values) ? $values : array();
    $out = array();

    foreach ($asked as $field) {
        $value = $values[(int) $field['id']] ?? '';

        if (($field['control'] !== 'number') || !is_scalar($value)) {
            continue;
        }

        $label = ((string) ($field['label'] ?? '') !== '') ? (string) $field['label'] : (string) ($field['name'] ?? '');
        $message = pg_submitted_form_number_ways_message($label, (string) $value, $comma);

        if ($message !== '') {
            $out[(int) $field['id']] = $message;
        }
    }

    return $out;
}

/**
 * Plain text typed in the window as formatted text: each block between
 * empty lines one paragraph, a single line break kept, every character
 * escaped. Pure.
 *
 * @param string $text
 * @return string
 */
function pg_rec_new_paragraphs($text)
{
    $out = '';

    foreach (preg_split('~\n\s*\n~', trim((string) $text)) as $block) {
        if (trim($block) !== '') {
            $out .= '<p>' . nl2br(h(trim($block)), false) . '</p>';
        }
    }

    return $out;
}

/**
 * Why the window's values cannot make a record, by field id ('address' for
 * the typed address), '' messages left out; empty when they can: the Title
 * empty, an asked required field empty, a value over its length, a choice
 * outside its options, a Title or address too long. The writer's own checks
 * (dates, e-mail, the address in use) come after these. Pure.
 *
 * @param array  $asked    pg_rec_new_asked()['asked'], each with options for a choice
 * @param array  $values   pg_rec_new_values()
 * @param int    $title    the Title field's id
 * @param string $address  the address typed, '' for the one the Title gives
 * @return array field id or 'address' => plain-text message
 */
function pg_rec_new_refusals($asked, $values, $title, $address)
{
    $out = array();

    foreach ($asked as $field) {
        $id = (int) $field['id'];
        $value = (string) ($values[$id] ?? '');
        $label = (string) ($field['label'] ?? '') !== '' ? (string) $field['label'] : (string) ($field['name'] ?? '');

        if (($id === (int) $title) && (trim(strip_tags($value)) === '')) {
            $out[$id] = lang('Write a title first.');
            continue;
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/record_edit.php');

        $refusal = pg_rec_edit_value_refusal(array('label' => $label) + $field, $value);

        if ($refusal !== '') {
            $out[$id] = html_entity_decode(strip_tags($refusal), ENT_QUOTES, 'UTF-8');
            continue;
        }

        if (($id === (int) $title) && (pg_rec_new_length($value) > PG_REC_NEW_TITLE_MAX)) {
            $out[$id] = lang(array('string' => '{var:1} can be at most {var:2} characters long.', 'vars' => array($label, (string) PG_REC_NEW_TITLE_MAX)));
            continue;
        }

        if (($field['control'] === 'choice') && ($value !== '') && !in_array($value, array_map('strval', (array) ($field['options'] ?? array())), true)) {
            $out[$id] = lang(array('string' => 'Choose one of the options of {var:1}.', 'vars' => $label));
        }
    }

    if (pg_rec_new_length($address) > PG_REC_NEW_TITLE_MAX) {
        $out['address'] = lang(array('string' => '{var:1} can be at most {var:2} characters long.', 'vars' => array(lang('Address'), (string) PG_REC_NEW_TITLE_MAX)));
    }

    return $out;
}

/**
 * A text's length in characters. Pure.
 *
 * @param string $text
 * @return int
 */
function pg_rec_new_length($text)
{
    return function_exists('mb_strlen') ? mb_strlen((string) $text, 'UTF-8') : strlen((string) $text);
}

/**
 * The address name a new record gets, as its writer gives it
 * (update_submitted_form_address_name()): from a typed address when the
 * form has a slug field, else from the Title. Pure.
 *
 * @param string $title
 * @param string $typed  the address typed, '' for none
 * @param bool   $slug   the form has a slug field
 * @return string
 */
function pg_rec_new_address_name($title, $typed, $slug)
{
    return create_address_name(pg_rec_new_address_text($title, $typed, $slug));
}

/**
 * The text that address name is made from. Pure.
 *
 * @param string $title
 * @param string $typed
 * @param bool   $slug
 * @return string
 */
function pg_rec_new_address_text($title, $typed, $slug)
{
    $typed = trim((string) $typed);

    return ($slug && ($typed !== '')) ? $typed : strip_tags((string) $title);
}

/**
 * The Title value an address is made from: the first one filled of the
 * fields visitors may read (pg_coll_address_field()), '' when there is none.
 * Pure.
 *
 * @param array $fields  rows: id, rss_field, office_use_only
 * @param array $values  field id => value
 * @return string
 */
function pg_rec_new_address_title($fields, $values)
{
    $rows = array();

    foreach ((array) $fields as $field) {
        $rows[] = array(
            'data' => $values[(int) $field['id']] ?? '',
            'rss' => $field['rss_field'] ?? '',
            'office_use_only' => $field['office_use_only'] ?? '');
    }

    return pg_coll_address_source($rows);
}

/**
 * Whether another record of the form holds that address
 * (pg_record_address_taken()), asked through the io's `taken`.
 *
 * @param string $text  pg_rec_new_address_text()
 * @param int    $form
 * @param array  $io
 * @return bool
 */
function pg_rec_new_address_taken($text, $form, $io)
{
    return pg_record_address_taken($text, $form, '', function ($name) use ($form, $io) {
        return $io['taken']((int) $form, $name);
    });
}

/**
 * The form the window makes a record of, when the person may: a collection
 * outside the Recycle Bin, its fields with their controls, its slug field
 * and whether addresses name records. Answers a status: ok, missing (not a
 * collection), denied, approval (content changes wait for approval).
 *
 * @param array $user  validate_user()
 * @param int   $form  the form's page id
 * @param array $io    pg_rec_new_io()
 * @return array status, message, form (row), fields (rows with control and options)
 */
function pg_rec_new_form($user, $form, $io)
{
    $row = $io['form']((int) $form);

    if (!$row) {
        return array('status' => 'missing', 'message' => lang('This collection could not be found.'));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/record_edit.php');

    if (!pg_rec_edit_may($user, ((int) ($user['role'] ?? 3) <= 2) || $io['folder_edit']((int) $row['folder_id'], (int) $row['page_id']))) {
        return array('status' => 'denied', 'message' => lang('Access denied.'));
    }

    if (pg_rec_edit_waits($user, $io['approval']())) {
        return array('status' => 'approval', 'message' => lang('Content changes wait for approval on this site, so a record is added on its own screen.'));
    }

    return array('status' => 'ok', 'message' => '', 'form' => $row, 'fields' => $io['fields']((int) $form));
}

/**
 * The window's read: the form's name, its fields with their controls and
 * starting values (the record page's spots are found in the designer), the
 * slug field, and the start of a record's address.
 *
 * @param array $user
 * @param array $req  form, page (the record page, for the address's start)
 * @param array $io   pg_rec_new_io()
 * @return array status, message, form (form_page_id, name, pretty, slug, base), fields
 */
function pg_rec_new_read($user, $req, $io)
{
    $form = (int) ($req['form'] ?? 0);
    $got = pg_rec_new_form($user, $form, $io);

    if ($got['status'] !== 'ok') {
        return $got;
    }

    $fields = array();

    foreach ($got['fields'] as $field) {
        $fields[] = array(
            'id' => (int) $field['id'],
            'name' => (string) $field['name'],
            'label' => (string) $field['label'],
            'control' => (string) $field['control'],
            'edit' => (string) ($field['edit'] ?? ''),
            'required' => !empty($field['required']),
            'rss' => (string) $field['rss_field'],
            'multiline' => (($field['type'] ?? '') === 'text area') && ($field['control'] === 'text'),
            'options' => array_values((array) ($field['options'] ?? array())),
            'labels' => pg_rec_new_labels($field),
            'value' => (string) ($field['start'] ?? ''),
        );
    }

    $row = $got['form'];

    return array(
        'status' => 'ok',
        'message' => '',
        'form' => array(
            'form_page_id' => (int) $form,
            'name' => (string) $row['form_name'],
            'pretty' => !empty($row['pretty']),
            'slug' => (int) $row['slug'],
            'base' => (string) $io['base']((int) ($req['page'] ?? 0)),
        ),
        'fields' => $fields,
    );
}

/**
 * A choice's option labels in the order of its values, the value where an
 * option has no label, as Add Submitted Form shows them. Pure.
 *
 * @param array $field  options (values), labels (option labels, same order)
 * @return array
 */
function pg_rec_new_labels($field)
{
    $labels = array_values((array) ($field['labels'] ?? array()));
    $out = array();

    foreach (array_values((array) ($field['options'] ?? array())) as $i => $value) {
        $label = isset($labels[$i]) ? (string) $labels[$i] : '';
        $out[] = ($label !== '') ? $label : (string) $value;
    }

    return $out;
}

/**
 * The address a Title or a typed address gives, and whether another record
 * of the form holds it.
 *
 * @param array $user
 * @param array $req  form, title, address
 * @param array $io
 * @return array status, address, taken
 */
function pg_rec_new_address($user, $req, $io)
{
    $got = pg_rec_new_form($user, (int) ($req['form'] ?? 0), $io);

    if ($got['status'] !== 'ok') {
        return array('status' => $got['status'], 'message' => $got['message']);
    }

    // The window sends the Title it asks.
    $set = pg_rec_new_asked($got['fields'], array());
    $title = pg_rec_new_address_title($got['fields'], array($set['title'] => pg_rec_new_scalar($req['title'] ?? '')));
    $text = pg_rec_new_address_text($title, pg_rec_new_scalar($req['address'] ?? ''), (int) $got['form']['slug'] > 0);

    return array('status' => 'ok', 'address' => create_address_name($text), 'taken' => pg_rec_new_address_taken($text, (int) $req['form'], $io));
}

/**
 * A sent value as a string, '' for anything else. Pure.
 *
 * @param mixed $value
 * @return string
 */
function pg_rec_new_scalar($value)
{
    return is_scalar($value) ? (string) $value : '';
}

/**
 * Makes the record: the window's checks, the writer's checks, then the
 * record written not complete with the designer as its first revision's
 * source. Nothing is written on a refusal.
 *
 * @param array $user
 * @param array $req  form, values (field id => value), address, spots (field ids)
 * @param array $io   pg_rec_new_io()
 * @return array status (created, invalid, missing, denied, approval, failed),
 *               message, errors (field_id, message), record (id, title, address_name, reference_code)
 */
function pg_rec_new_create($user, $req, $io)
{
    $form = (int) ($req['form'] ?? 0);
    $got = pg_rec_new_form($user, $form, $io);

    if ($got['status'] !== 'ok') {
        return array('status' => $got['status'], 'message' => $got['message']);
    }

    $set = pg_rec_new_asked($got['fields'], is_array($req['spots'] ?? null) ? $req['spots'] : array());
    $values = pg_rec_new_values($set['asked'], $req['values'] ?? array());
    $slug = (int) $got['form']['slug'];
    $address = ($slug > 0) ? trim(pg_rec_new_scalar($req['address'] ?? '')) : '';
    $errors = pg_rec_new_refusals($set['asked'], $values, $set['title'], $address)
        + pg_rec_new_number_refusals($set['asked'], $req['values'] ?? array());

    if (!$errors && !empty($got['form']['pretty'])) {
        if (pg_rec_new_address_taken(pg_rec_new_address_text(pg_rec_new_address_title($got['fields'], $values), $address, $slug > 0), $form, $io)) {
            $errors[($address !== '') ? 'address' : $set['title']] = lang('Another record has this address. Change the title or the address.');
        }
    }

    if ($slug > 0 && $address !== '') {
        $values[$slug] = $address;
    }

    if (!$errors) {
        $errors = $io['check']($form, $got['fields'], $values);
    }

    if ($errors) {
        $list = array();

        foreach ($errors as $id => $message) {
            $list[] = array('field_id' => is_int($id) ? $id : (string) $id, 'message' => (string) $message);
        }

        return array('status' => 'invalid', 'message' => $list[0]['message'], 'errors' => $list);
    }

    $record = $io['create']($got['form'], $got['fields'], $values, false, 'designer');

    if (!$record) {
        return array('status' => 'failed', 'message' => lang('The record could not be made. Please try again.'));
    }

    $record['title'] = trim(strip_tags((string) ($values[$set['title']] ?? '')));

    return array('status' => 'created', 'message' => '', 'record' => $record);
}

/**
 * The readers and writers pg_rec_new_*() run on, from the database.
 *
 * @param array $user
 * @return array form, fields, folder_edit, approval, taken, base, check, create
 */
function pg_rec_new_io($user)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/designer_access.php');

    return array(
        'form' => 'pg_rec_new_form_row',
        'fields' => 'pg_rec_new_fields',
        'folder_edit' => function ($folder_id, $page_id) {
            return pg_page_edit_access((int) $page_id, (int) $folder_id) === true;
        },
        'approval' => function () {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/content_proposals.php');

            return pg_content_proposals_on();
        },
        'taken' => function ($form, $name) {
            return (int) db_value("SELECT COUNT(*) FROM forms WHERE page_id = '" . (int) $form . "' AND address_name = '" . e($name) . "'") > 0;
        },
        // The record page's address with a slash, '' for a page the person
        // may not see.
        'base' => function ($page_id) use ($user) {
            $page = ($page_id > 0) ? db_item("SELECT page_id, page_name, page_folder FROM page WHERE page_id = '" . (int) $page_id . "' LIMIT 1") : null;

            if (!$page || (pg_designer_page_access($page, $user) === 'hidden')) {
                return '';
            }

            return PATH . encode_url_path((string) $page['page_name']) . '/';
        },
        'check' => 'pg_rec_new_check',
        'create' => function ($form, $fields, $values, $complete, $source) use ($user) {
            return pg_rec_new_write($user, $form, $fields, $values, $complete, $source);
        },
    );
}

/**
 * A collection's form row: name, folder, whether addresses name its
 * records, its slug field's id and the start of a record's address on the
 * page that shows it. Null for anything else or a form in the Recycle Bin.
 *
 * @param int $form
 * @return array|null
 */
function pg_rec_new_form_row($form)
{
    $form = (int) $form;

    if (($form <= 0) || !pg_coll_ready()) {
        return null;
    }

    $row = db_item(
        "SELECT custom_form_pages.page_id, custom_form_pages.form_name, page.page_folder AS folder_id
        FROM custom_form_pages
        INNER JOIN page ON page.page_id = custom_form_pages.page_id
        WHERE custom_form_pages.page_id = '" . $form . "' AND custom_form_pages.collection = '1'
        LIMIT 1");

    if (!$row || pg_folder_binned((int) $row['folder_id'])) {
        return null;
    }

    $slug = 0;

    foreach (pg_coll_field_kinds($form) as $id => $kind) {
        if ($kind['kind'] === 'slug') {
            $slug = (int) $id;
            break;
        }
    }

    $row['pretty'] = check_if_pretty_urls_are_enabled($form) == true;
    $row['slug'] = $slug;

    return $row;
}

/**
 * A form's fields that hold an answer, in form order, each with the
 * window's control, a choice's option values and its starting value (the
 * default value or default option, as Add Submitted Form starts it).
 *
 * @param int $form
 * @return array
 */
function pg_rec_new_fields($form)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/forms/submitted_form_form.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/record_edit.php');

    $form = (int) $form;
    $kinds = pg_coll_field_kinds($form);
    $folder_name = (string) db_value(
        "SELECT folder.folder_name FROM page INNER JOIN folder ON folder.folder_id = page.page_folder
        WHERE page.page_id = '" . $form . "' LIMIT 1");
    $fields = array();

    foreach (pg_cf_asked_fields((array) db_items(
        "SELECT id, name, label, type, wysiwyg, multiple, required, maxlength, rss_field, office_use_only,
            contact_field, upload_folder_id, default_value, use_folder_name_for_default_value"
            . (pg_schema_has('form_fields', 'rules') ? ', rules' : '') . "
        FROM form_fields
        WHERE page_id = '" . $form . "' AND type != 'information'
        ORDER BY sort_order ASC, id ASC"), $form) as $field
    ) {
        $field['kind'] = $kinds[(int) $field['id']]['kind'] ?? '';
        $field['control'] = pg_rec_new_control($field, $field['kind']);
        // The in-place control, which the record page's spots are found by
        // (PGRecordEditSpots).
        $field['edit'] = pg_rec_edit_control($field, $kinds[(int) $field['id']]['kind'] ?? '');
        $field['options'] = array();
        $field['labels'] = array();
        $field['start'] = pg_submitted_form_start_value($field, $folder_name);

        if ($field['control'] === 'choice') {
            foreach ((array) db_items(
                "SELECT value, label, default_selected FROM form_field_options
                WHERE form_field_id = '" . (int) $field['id'] . "' ORDER BY sort_order") as $option
            ) {
                $field['options'][] = (string) $option['value'];
                $field['labels'][] = (string) $option['label'];

                if (!empty($option['default_selected']) && ($field['start'] === '')) {
                    $field['start'] = (string) $option['value'];
                }
            }
        }

        $fields[] = $field;
    }

    return $fields;
}

/**
 * The writer's own checks of Add Submitted Form on the values, for a record
 * saved for later (dates, e-mail, a Title whose address another record
 * holds, a collection field's kind).
 *
 * @param int   $form
 * @param array $fields  pg_rec_new_fields()
 * @param array $values  field id => value
 * @param array $files   field id => array(name, file_id), a file of the site
 *                       for an upload field
 * @return array field id => plain-text message
 */
function pg_rec_new_check($form, $fields, $values, $files = array())
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_writes.php');

    $liveform = pg_rec_new_liveform($fields, $values);

    // pg_rec_new_values() has read the numbers already.
    foreach ($fields as $i => $field) {
        $fields[$i]['number_read'] = true;
    }

    pg_submitted_form_create_check($liveform, $fields, $form, false, true, check_if_pretty_urls_are_enabled($form) == true, $files);

    $errors = array();

    foreach ($liveform->field_error_texts() as $id => $text) {
        $errors[(int) $id] = ($text !== '') ? html_entity_decode(strip_tags((string) $text), ENT_QUOTES, 'UTF-8') : lang('Please check this field.');
    }

    unset($_SESSION['software']['liveforms'][PG_REC_NEW_LIVEFORM]);

    return $errors;
}

/**
 * A fresh live form holding every field's value as the record will start:
 * a value from the window, else the field's starting value.
 *
 * @param array $fields
 * @param array $values
 * @return liveform
 */
function pg_rec_new_liveform($fields, $values)
{
    unset($_SESSION['software']['liveforms'][PG_REC_NEW_LIVEFORM]);

    $liveform = new liveform(PG_REC_NEW_LIVEFORM);

    foreach ($fields as $field) {
        $id = (int) $field['id'];

        if ($field['type'] !== 'file upload') {
            $liveform->assign_field_value($id, array_key_exists($id, $values) ? $values[$id] : (string) ($field['start'] ?? ''));
        }
    }

    return $liveform;
}

/**
 * Writes the record through Add Submitted Form's writer, not complete,
 * then records it as its first revision with the source named, and the
 * activity log line.
 *
 * @param array  $user
 * @param array  $form      pg_rec_new_form_row()
 * @param array  $fields    pg_rec_new_fields()
 * @param array  $values    field id => value
 * @param bool   $complete  false: saved for later, not live
 * @param string $source    the revision's source
 * @param array  $files     field id => array(name, file_id)
 * @return array|false id, reference_code, address_name
 */
function pg_rec_new_write($user, $form, $fields, $values, $complete, $source, $files = array())
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_writes.php');

    $page_id = (int) $form['page_id'];
    $liveform = pg_rec_new_liveform($fields, $values);
    $created = pg_submitted_form_create($liveform, $fields, $page_id, $complete, (int) $user['id'], true, !empty($form['pretty']), $files, false);

    unset($_SESSION['software']['liveforms'][PG_REC_NEW_LIVEFORM]);

    if ($created === false) {
        return false;
    }

    $id = (int) $created['id'];
    $state = pg_record_revision_snapshot($id);

    if ($state !== null) {
        pg_record_revision_insert($state, pg_record_revision_source($source), (int) $user['id'], time(), true);
    }

    log_activity(lang(array(
        'string' => 'submitted form (form name: {var:1}, reference code: {var:2}) was created in the Page Design Studio',
        'vars' => array((string) $form['form_name'], (string) $created['reference_code']),
    )), (string) ($user['username'] ?? ''));

    return array(
        'id' => $id,
        'reference_code' => (string) $created['reference_code'],
        'address_name' => (string) db_value("SELECT address_name FROM forms WHERE id = '" . $id . "' LIMIT 1"),
    );
}

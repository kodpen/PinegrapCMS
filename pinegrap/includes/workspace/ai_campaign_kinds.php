<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the e-mail campaigns, contact groups and event locations an
 * assistant proposes beside the kinds of changes.php: a campaign held,
 * released, cancelled, corrected or deleted; a contact group made, changed
 * or deleted while empty; an event location made, renamed or deleted. They
 * are kinds of ws_change_types() (joined through ws_ai_content_kinds()).
 * Pinegrap AI proposes one with propose_change only while its application
 * holds the kind's permissions (ws_ai_store_scope_refusal()), and finds the
 * ids with search_records (record_ai_site.php), which marks them read;
 * Claude and an application propose with workspace.changes.propose. The
 * person who asked applies it with their own rights, as the campaign, the
 * contact group and the event location screens and the Site API's routes
 * (/campaigns, /contact-groups, /calendars/locations) write it.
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
 * The permissions of the application each kind is read and written under:
 * the scopes of the Site API's campaigns, contact groups and event location
 * routes. Pure.
 *
 * @return array kind => read, write
 */
function ws_ai_campaign_scopes()
{
    return array(
        'campaign'       => array('read' => 'campaigns:read', 'write' => 'campaigns:write'),
        'contact_group'  => array('read' => 'contact_groups:read', 'write' => 'contact_groups:write'),
        'event_location' => array('read' => 'calendars:read', 'write' => 'calendars:write'),
    );
}

/**
 * What the campaign guide says of status ready: who sends the campaign. With
 * the e-mail campaign job off a person has to press the button.
 *
 * @param bool $job_on email_campaign_job_enabled()
 * @return string
 */
function ws_ai_campaign_status_guide($job_on)
{
    return $job_on
        ? 'status ready lets the e-mail job send it (a send)'
        : 'status ready only makes it ready to be sent: this site does not send campaigns by itself, so tell the person to press Send Campaign on Edit Campaign';
}

/**
 * The kinds this file adds to ws_change_types(). A campaign reaches every
 * address it holds once it is ready, so every field of it is tier 3 and
 * ask_always keeps a channel agent of any tier from having one applied at
 * once: a send is asked every time. A delete is tier 3 for every kind
 * (ws_change_tier()).
 *
 * @return array kind => as ws_change_types() holds one
 */
function ws_ai_campaign_kinds()
{
    $scopes = ws_ai_campaign_scopes();
    $fields = array(
        'status'     => array('enum', array('ready', 'paused', 'cancelled'), lang('Status'), 'status'),
        'subject'    => array('text', 255, lang('Subject'), 'subject', 'whole'),
        'body'       => array('long', 200000, lang('Body'), 'body'),
        'from_name'  => array('text', 100, lang('From Name'), 'from_name', 'whole'),
        'from_email' => array('text', 100, lang('From E-mail Address'), 'from_email_address', 'whole'),
        'reply_to'   => array('text', 100, lang('Reply to E-mail Address'), 'reply_email_address', 'whole'),
        'send_at'    => array('datetime', 0, lang('Date and time to send'), 'start_time'),
        'purpose'    => array('enum', array('commercial', 'transactional'), lang('Purpose'), 'purpose'),
    );

    $new = ws_ai_cn_campaign_kind();

    $kinds = array(
        'campaign' => array(
            'label'      => lang('E-mail Campaign'),
            'area'       => 'contacts', 'hint' => 'newsletter',
            'right'      => 'emails',
            'tag'        => '',
            'scope'      => $scopes['campaign']['read'],
            'table'      => 'email_campaigns',
            'actions'    => array('create', 'update', 'delete'),
            'required'   => array('subject'),
            'names'      => array('subject'),
            'fields'     => $fields,
            'create'     => $new['create'],
            'tier3'      => array_keys($fields),
            'ask_always' => true,
            'guide'      => ws_ai_campaign_status_guide(email_campaign_job_enabled()) . ', paused holds it, cancelled stops it; a sent (complete) campaign is not changed. body only of a plain-text campaign. send_at in the site\'s time zone. delete removes it with its queued recipients. ' . $new['guide'],
        ),
        'contact_group' => array(
            'label'    => lang('Contact Group'),
            'area'     => 'contacts',
            'right'    => 'contacts',
            'tag'      => '',
            'scope'    => $scopes['contact_group']['read'],
            'table'    => 'contact_groups',
            'actions'  => array('create', 'update', 'delete'),
            'required' => array('name'),
            'names'    => array('name'),
            'fields'   => array(
                'name'               => array('text', 100, lang('Contact Group Name'), 'name', 'whole'),
                'description'        => array('long', 255, lang('Description'), 'description'),
                'email_subscription' => array('bool', 0, lang('Enable E-mail Subscription'), 'email_subscription'),
                'subscription_type'  => array('enum', array('open', 'closed'), lang('Subscription Type'), 'email_subscription_type'),
            ),
            'guide'    => 'A name unique among contact groups, whatever its case. email_subscription lets campaigns go to it; subscription_type open offers it to every contact on the e-mail preferences page, closed only to its members. A new one is made from the manager role up and starts empty; delete removes only an empty one. Its members are changed with type group_members',
        ),
    );

    if (!defined('CALENDARS') || (CALENDARS === true)) {
        $kinds['event_location'] = array(
            'label'    => lang('Event Location'),
            'area'     => 'calendar',
            'right'    => 'calendars',
            'tag'      => '',
            'scope'    => $scopes['event_location']['read'],
            'table'    => 'calendar_event_locations',
            'actions'  => array('create', 'update', 'delete'),
            'required' => array('name'),
            'names'    => array('name'),
            'fields'   => array(
                'name' => array('text', 100, lang(array('string' => '{var:1} Name', 'vars' => lang('Event Location'))), 'name', 'whole'),
            ),
            'guide'    => 'A room the events of every calendar may book. Its name is unique among event locations. delete removes it from the events that booked it; the events stay',
        );
    }

    return $kinds;
}

/* ---------------------------------------------------------------------------
   Pure parts
   --------------------------------------------------------------------------- */

/**
 * Whether a campaign may take this change, as the campaign screen and
 * POST /campaigns/{id} allow it: never a sent one, a subject not empty, the
 * body of a plain-text one only and never blank, addresses that are addresses (empty for
 * none, as on the screen). A delete is refused nothing but a missing
 * campaign. Pure but for lang().
 *
 * @param string $action
 * @param array  $record the campaign's row: status, format
 * @param array  $values
 * @return string why not, or ''
 */
function ws_ai_campaign_refusal($action, $record, $values)
{
    if ($action === 'delete') {
        return '';
    }

    if ((string) ($record['status'] ?? '') === 'complete') {
        return lang('This campaign has been sent, so it can no longer be changed.');
    }

    if (array_key_exists('subject', (array) $values) && (trim((string) $values['subject']) === '')) {
        return lang(array('string' => '{var:1} is required.', 'vars' => array(lang('Subject'))));
    }

    if (array_key_exists('body', (array) $values) && ((string) ($record['format'] ?? '') !== 'plain_text')) {
        return lang('An HTML campaign sends the page as it was when the campaign was made, so its message cannot be changed.');
    }

    if (array_key_exists('body', (array) $values)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/forms/email_campaign_form.php');

        $body_error = pg_email_campaign_body_error((string) ($record['format'] ?? ''), $values['body']);

        if ($body_error !== '') {
            return $body_error;
        }
    }

    foreach (array('from_email', 'reply_to') as $key) {
        $address = trim((string) ($values[$key] ?? ''));

        // The campaign screen's and the Site API's test, not PHP's filter,
        // which takes an address at an IP or with a one-letter ending.
        if (($address !== '') && !validate_email_address($address)) {
            return lang('That is not an e-mail address.');
        }
    }

    return '';
}

/**
 * Whether a contact group may take this change, as the contact group
 * screens and /contact-groups allow it: a name on a new or renamed one, not
 * another group's; a new one only from the manager role up; a delete only of
 * one that holds no contact a hand put in. Pure but for lang().
 *
 * @param string    $action
 * @param array     $values
 * @param int       $role    the asker's role
 * @param bool|null $taken   another group has the name; null when unknown
 * @param int|null  $holding the members holding a delete back; null when unknown
 * @return string why not, or ''
 */
function ws_ai_campaign_group_refusal($action, $values, $role, $taken = false, $holding = 0)
{
    if ($action === 'delete') {
        if ($holding === null) {
            return lang('The contact group could not be read.');
        }

        if ((int) $holding === 1) {
            return lang('This contact group holds 1 contact. Take it out first on the contact screen.');
        }

        return ((int) $holding > 0)
            ? lang(array('string' => 'This contact group holds {var:1} contacts. Take them out first on the contact screen.', 'vars' => array((int) $holding)))
            : '';
    }

    if (($action === 'create') && ((int) $role >= 3)) {
        return lang('Contact groups are created from the manager role up, as on the contact group screens. This account works inside the groups given to it.');
    }

    if (array_key_exists('name', (array) $values) && (trim((string) $values['name']) === '')) {
        return lang('Name is required.');
    }

    if ($taken === null) {
        return lang('The contact group could not be read.');
    }

    return $taken ? lang('The name that you entered is already in use, so please enter a different name.') : '';
}

/**
 * Whether an event location may take this change: a name on a new or
 * renamed one, not another location's. A delete is refused nothing. Pure
 * but for lang().
 *
 * @param string    $action
 * @param array     $values
 * @param bool|null $taken another location has the name; null when unknown
 * @return string why not, or ''
 */
function ws_ai_campaign_location_refusal($action, $values, $taken = false)
{
    if ($action === 'delete') {
        return '';
    }

    if (array_key_exists('name', (array) $values) && (trim((string) $values['name']) === '')) {
        return lang('Name is required.');
    }

    if ($taken === null) {
        return lang('The event location could not be read.');
    }

    return $taken ? lang('The name that you entered is already in use, so please enter a different name.') : '';
}

/**
 * The columns a campaign change writes, from the change's values: the
 * kind's field => column map, a cleared send_at being the column's default
 * the e-mail job reads as "now". Pure.
 *
 * @param array $values
 * @return array column => value
 */
function ws_ai_campaign_columns($values)
{
    $set = array();

    foreach (ws_ai_campaign_kinds()['campaign']['fields'] as $key => $field) {
        if (array_key_exists($key, (array) $values)) {
            $set[$field[3]] = trim((string) $values[$key]);
        }
    }

    if (isset($set['start_time']) && ($set['start_time'] === '')) {
        $set['start_time'] = '1000-01-01 00:00:00';
    }

    return $set;
}

/* ---------------------------------------------------------------------------
   Rights and checks
   --------------------------------------------------------------------------- */

/**
 * ws_change_allowed() for this file's kinds (the kind's right is asked
 * before): null for another kind. A campaign: all of them from the manager
 * role up, below that the ones the person made; a contact group: all from
 * the manager role up, below that the ones given to the person, and a new
 * one only from the manager role; an event location: roles 0 to 2, as its
 * screens.
 *
 * @param array  $viewer
 * @param string $type
 * @param int    $record_id
 * @return bool|null
 */
function ws_ai_campaign_allowed($viewer, $type, $record_id = 0)
{
    $role = (int) ($viewer['role'] ?? 9);

    switch ($type) {
        case 'campaign':
            if (($role < 3) || ((int) $record_id <= 0)) {
                return true;
            }

            return (int) db_value("SELECT created_user_id FROM email_campaigns WHERE id = '" . (int) $record_id . "'") === (int) $viewer['id'];

        case 'contact_group':
            if ($role < 3) {
                return true;
            }

            return ((int) $record_id > 0) && (bool) db_value("SELECT contact_group_id FROM users_contact_groups_xref
                WHERE contact_group_id = '" . (int) $record_id . "' AND user_id = '" . (int) $viewer['id'] . "' LIMIT 1");

        case 'event_location':
            return $role <= 2;
    }

    return null;
}

/**
 * Whether another contact group has the name, whatever its case (the
 * column compares without regard to case). null when the query failed.
 *
 * @param string $name
 * @param int    $except_id
 * @return bool|null
 */
function ws_ai_campaign_group_name_taken($name, $except_id = 0)
{
    $result = db_q("SELECT id FROM contact_groups WHERE name = ? AND id <> ? LIMIT 1", array(trim((string) $name), (int) $except_id));

    return $result ? (mysqli_num_rows($result) > 0) : null;
}

/**
 * The contacts holding a group's delete back: in a group filled by rules
 * the members its rules put in go with it, as on the group's screen.
 *
 * @param int $id
 * @return int|null
 */
function ws_ai_campaign_group_holding($id)
{
    $by_rule = function_exists('pg_audience_group_is_dynamic') && pg_audience_group_is_dynamic((int) $id);
    $count = db_value("SELECT COUNT(DISTINCT contacts.id) FROM contacts_contact_groups_xref
        INNER JOIN contacts ON contacts.id = contacts_contact_groups_xref.contact_id
        WHERE contacts_contact_groups_xref.contact_group_id = '" . (int) $id . "'" . ($by_rule ? " AND contacts_contact_groups_xref.source <> 'rule'" : ''));

    return ($count === false) ? null : (int) $count;
}

/**
 * The helpers this file's writers share with the screens and the Site API.
 */
function ws_ai_campaign_load()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/contacts.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_writes.php');
}

/**
 * ws_change_check() for this file's kinds: asked when the change is
 * proposed and again by each writer before it writes.
 *
 * @param array      $viewer
 * @param string     $type
 * @param string     $action
 * @param array|null $record
 * @param array      $values
 * @return string why not, or ''
 */
function ws_ai_campaign_check($viewer, $type, $action, $record, $values)
{
    $values = (array) $values;
    ws_ai_campaign_load();

    if (($action !== 'create') && !is_array($record)) {
        return lang('Record not found.');
    }

    $id = is_array($record) ? (int) $record['id'] : 0;

    if (ws_ai_campaign_allowed($viewer, $type, $id) === false) {
        return lang('Access denied.');
    }

    if (($type === 'campaign') && ($action === 'create')) {
        return ws_ai_cn_campaign_read($viewer, $values)['error'];
    }

    if ($type === 'campaign') {
        return ws_ai_campaign_refusal($action, (array) $record, $values);
    }

    $renames = ($action !== 'delete') && array_key_exists('name', $values) && (trim((string) $values['name']) !== '');

    if ($type === 'contact_group') {
        return ws_ai_campaign_group_refusal($action, $values, (int) ($viewer['role'] ?? 9),
            $renames ? ws_ai_campaign_group_name_taken($values['name'], $id) : false,
            ($action === 'delete') ? ws_ai_campaign_group_holding($id) : 0);
    }

    if ($type === 'event_location') {
        return ws_ai_campaign_location_refusal($action, $values,
            $renames ? pg_calendar_location_name_taken(trim((string) $values['name']), $id) : false);
    }

    return '';
}

/* ---------------------------------------------------------------------------
   Writers
   --------------------------------------------------------------------------- */

/**
 * A campaign made (ws_ai_cn_campaign_write()), held, released, cancelled or
 * corrected, or deleted with its queued recipients, as the campaign screens
 * and /campaigns do it. A sent campaign is never written: the UPDATE skips
 * one that completed meanwhile.
 *
 * @param array      $viewer
 * @param string     $action
 * @param array|null $record
 * @param array      $values
 * @return array ok, error, id
 */
function ws_change_write_campaign($viewer, $action, $record, $values)
{
    if ($action === 'create') {
        return ws_ai_cn_campaign_write($viewer, $values);
    }

    $id = is_array($record) ? (int) $record['id'] : 0;
    $refusal = ws_ai_campaign_check($viewer, 'campaign', $action, $record, $values);

    if ($refusal !== '') {
        return array('ok' => false, 'error' => $refusal, 'id' => $id);
    }

    if ($action === 'delete') {
        foreach (array('email_campaigns' => 'id', 'contact_groups_email_campaigns_xref' => 'email_campaign_id', 'email_recipients' => 'email_campaign_id') as $table => $column) {
            if (!db_q("DELETE FROM " . $table . " WHERE " . $column . " = ?", array($id))) {
                return array('ok' => false, 'error' => lang('The campaign could not be deleted.'), 'id' => $id);
            }
        }

        ws_change_log(lang(array('string' => 'Campaign (subject: {var:1}) was deleted in the Workspace.', 'vars' => array((string) $record['subject']))));

        return array('ok' => true, 'error' => '', 'id' => $id);
    }

    $set = ws_ai_campaign_columns($values);

    if (empty($set)) {
        return array('ok' => false, 'error' => lang('No writable field was sent.'), 'id' => $id);
    }

    // Made ready again with a start time more than a day old it goes now, as
    // on the campaign screen: the job would hold it again.
    if (isset($set['status']) && ((string) ($record['type'] ?? '') === 'manual')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/campaign_hold.php');

        $kept = (string) ($set['start_time'] ?? ($record['start_time'] ?? ''));
        $released = pg_email_campaign_released_start($kept, (string) $record['status'], $set['status'], time());

        if ($released !== $kept) {
            $set['start_time'] = $released;
        }
    }

    $columns = array();
    $params = array();

    foreach ($set as $column => $value) {
        $columns[] = $column . ' = ?';
        $params[] = $value;
    }

    $params[] = (int) $viewer['id'];
    $params[] = $id;

    if (!db_q("UPDATE email_campaigns SET " . implode(', ', $columns) . ", last_modified_user_id = ?, last_modified_timestamp = UNIX_TIMESTAMP()
        WHERE id = ? AND status <> 'complete'", $params) || ((int) mysqli_affected_rows(db::$con) < 1)) {
        return array('ok' => false, 'error' => lang('The campaign was changed meanwhile. Check it and save again.'), 'id' => $id);
    }

    if (isset($set['status']) && ($set['status'] !== 'paused')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_campaign_right.php');
        pg_email_campaign_held_clear($id);
    }

    ws_change_log(lang(array('string' => 'Campaign (subject: {var:1}) was modified in the Workspace.', 'vars' => array((string) ($set['subject'] ?? $record['subject'])))));

    return array('ok' => true, 'error' => '', 'id' => $id);
}

/**
 * A contact group made, changed, or deleted while empty, as the contact
 * group screens and /contact-groups do it: what is not sent keeps the value
 * it has, and a delete takes the group's links, choices and references
 * with it (pg_contact_group_delete()).
 *
 * @param array      $viewer
 * @param string     $action
 * @param array|null $record
 * @param array      $values
 * @return array ok, error, id
 */
function ws_change_write_contact_group($viewer, $action, $record, $values)
{
    $id = is_array($record) ? (int) $record['id'] : 0;
    $refusal = ws_ai_campaign_check($viewer, 'contact_group', $action, $record, $values);

    if ($refusal !== '') {
        return array('ok' => false, 'error' => $refusal, 'id' => $id);
    }

    if ($action === 'delete') {
        if (!pg_contact_group_delete($id)) {
            return array('ok' => false, 'error' => lang('The contact group could not be deleted.'), 'id' => $id);
        }

        ws_change_log(lang(array('string' => 'Contact group ({var:1}) was deleted in the Workspace.', 'vars' => array((string) $record['name']))));

        return array('ok' => true, 'error' => '', 'id' => $id);
    }

    $row = is_array($record) ? $record : array();
    $data = array(
        'name'                    => trim((string) ($values['name'] ?? ($row['name'] ?? ''))),
        'description'             => (string) ($values['description'] ?? ($row['description'] ?? '')),
        'email_subscription'      => !empty($values['email_subscription'] ?? ($row['email_subscription'] ?? 0)) ? 1 : 0,
        'email_subscription_type' => ((string) ($values['subscription_type'] ?? ($row['email_subscription_type'] ?? 'open')) === 'closed') ? 'closed' : 'open',
    );
    $user_id = (int) $viewer['id'];

    if ($action === 'create') {
        $done = db_q("INSERT INTO contact_groups (name, description, email_subscription, email_subscription_type,
                created_user_id, created_timestamp, last_modified_user_id, last_modified_timestamp)
            VALUES (?, ?, ?, ?, ?, UNIX_TIMESTAMP(), ?, UNIX_TIMESTAMP())",
            array($data['name'], $data['description'], $data['email_subscription'], $data['email_subscription_type'], $user_id, $user_id));
        $id = $done ? (int) mysqli_insert_id(db::$con) : 0;
    } else {
        $done = db_q("UPDATE contact_groups SET name = ?, description = ?, email_subscription = ?, email_subscription_type = ?,
                last_modified_user_id = ?, last_modified_timestamp = UNIX_TIMESTAMP()
            WHERE id = ?", array($data['name'], $data['description'], $data['email_subscription'], $data['email_subscription_type'], $user_id, $id));
    }

    if (!$done || ($id <= 0)) {
        return array('ok' => false, 'error' => lang('The contact group could not be saved.'), 'id' => $id);
    }

    // Translate on save: a mailing list's name and description go to the
    // engine.
    if (function_exists('pg_tr_owner_auto_saved')) {
        pg_tr_owner_auto_saved('contact_group', $id, $user_id);
    }

    ws_change_log(($action === 'create')
        ? lang(array('string' => 'Contact group ({var:1}) was created in the Workspace.', 'vars' => array($data['name'])))
        : lang(array('string' => 'Contact group ({var:1}) was modified in the Workspace.', 'vars' => array($data['name']))));

    return array('ok' => true, 'error' => '', 'id' => $id);
}

/**
 * An event location made, renamed or deleted, as its screens and
 * /calendars/locations do it. The calendar pages show its name, so the
 * stored pages are made old.
 *
 * @param array      $viewer
 * @param string     $action
 * @param array|null $record
 * @param array      $values
 * @return array ok, error, id
 */
function ws_change_write_event_location($viewer, $action, $record, $values)
{
    $id = is_array($record) ? (int) $record['id'] : 0;
    $refusal = ws_ai_campaign_check($viewer, 'event_location', $action, $record, $values);

    if ($refusal !== '') {
        return array('ok' => false, 'error' => $refusal, 'id' => $id);
    }

    if ($action === 'delete') {
        if (!pg_calendar_location_delete($id)) {
            return array('ok' => false, 'error' => lang('The event location could not be deleted.'), 'id' => $id);
        }

        ws_change_log(lang(array('string' => 'Event location ({var:1}) was deleted in the Workspace.', 'vars' => array((string) $record['name']))));
    } else {
        $name = trim((string) ($values['name'] ?? ($record['name'] ?? '')));
        $id = pg_calendar_location_save($id, $name, (int) $viewer['id']);

        if ($id <= 0) {
            return array('ok' => false, 'error' => lang('The event location could not be saved.'), 'id' => 0);
        }

        ws_change_log(($action === 'create')
            ? lang(array('string' => 'Event location ({var:1}) was created in the Workspace.', 'vars' => array($name)))
            : lang(array('string' => 'Event location ({var:1}) was modified in the Workspace.', 'vars' => array($name))));
    }

    if (function_exists('pg_page_cache_mark_dirty')) {
        pg_page_cache_mark_dirty();
    }

    return array('ok' => true, 'error' => '', 'id' => $id);
}

/* ---------------------------------------------------------------------------
   Reading: search_records and read_record (record_ai_site.php)
   --------------------------------------------------------------------------- */

/**
 * The kinds search_records reads of this file. A campaign is read by
 * record_ai_site.php itself. Pure.
 *
 * @return array kind => label, scope
 */
function ws_ai_campaign_read_kinds()
{
    $kinds = array('contact_group' => array('label' => 'Contact groups', 'scope' => 'contact_groups:read'));

    if (!defined('CALENDARS') || (CALENDARS === true)) {
        $kinds['event_location'] = array('label' => 'Event locations', 'scope' => 'calendars:read');
    }

    return $kinds;
}

/**
 * Whether the person may read a kind of this file: contact groups with the
 * contacts right, event locations with the calendars right from roles 0 to
 * 2. Pure.
 *
 * @param array  $viewer
 * @param string $kind
 * @return bool
 */
function ws_ai_campaign_read_right($viewer, $kind)
{
    if ($kind === 'contact_group') {
        return !empty($viewer['contacts']);
    }

    return !empty($viewer['calendars']) && ((int) ($viewer['role'] ?? 9) <= 2);
}

/**
 * Rows of a kind by a number (the id) or a word of the name, newest first.
 * Marking them read is the caller's (ws_ai_content_rows()).
 *
 * @param array  $viewer
 * @param string $kind
 * @param string $try
 * @param int    $id   one row by id
 * @param int    $max
 * @return array[]
 */
function ws_ai_campaign_rows($viewer, $kind, $try, $id, $max)
{
    $try = trim((string) $try);
    $like = e(escape_like($try));
    $where = ($id > 0) ? "t.id = '" . (int) $id . "'" : (ctype_digit($try) ? "t.id = '" . (int) $try . "'"
        : (($try !== '') ? "t.name LIKE '%" . $like . "%'" : '1 = 1'));

    if ($kind === 'event_location') {
        return (array) db_items("SELECT t.id, t.name, (SELECT COUNT(*) FROM calendar_events_calendar_event_locations_xref x WHERE x.calendar_event_location_id = t.id) AS events" . ws_ai_changed_sql('calendar_event_locations', 't') . "
            FROM calendar_event_locations t WHERE " . $where . " ORDER BY t.id DESC LIMIT " . (int) $max);
    }

    if ((int) ($viewer['role'] ?? 9) >= 3) {
        $where .= " AND t.id IN (SELECT contact_group_id FROM users_contact_groups_xref WHERE user_id = '" . (int) $viewer['id'] . "')";
    }

    $rows = (array) db_items("SELECT t.id, t.name, t.description, t.email_subscription, t.email_subscription_type AS subscription_type,
            (SELECT COUNT(DISTINCT x.contact_id) FROM contacts_contact_groups_xref x INNER JOIN contacts c ON c.id = x.contact_id WHERE x.contact_group_id = t.id) AS members" . ws_ai_changed_sql('contact_groups', 't') . "
        FROM contact_groups t WHERE " . $where . " ORDER BY t.id DESC LIMIT " . (int) $max);

    foreach ($rows as $i => $row) {
        $rows[$i]['email_subscription'] = ((int) $row['email_subscription'] === 1);
    }

    return $rows;
}

// A new campaign, made with its recipients.
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_campaign_new.php');

<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The people who ticked a lone "send me news" box on a designed form and were
 * never subscribed. A check box alone in its field was taken for a group
 * until pg_cf_lone_box_value() read it, so the tick stayed in the submission
 * and never reached the contact. They are found by reading the stored
 * submissions; staff choose whom to subscribe (ticked_consents.php).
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

// Stored answers read by one step of the list, and people drawn at a time.
const PG_LONE_BOX_WINDOW = 5000;
const PG_LONE_BOX_PAGE = 200;

/**
 * The lone e-mail boxes of the designed forms whose submissions the viewer
 * may open and whose contacts they may change: a check box field bound to
 * opt_in with at most one option. A designed form posts every check box as a
 * list (multiple), a classic one does not, so its lone box was never lost.
 *
 * @param array $user validate_user()
 * @return array field id => id, label, page_id, form_name, group_id (the
 *               contact group the form asks a confirmation for, 0 for none)
 */
function pg_lone_box_fields(array $user)
{
    if (!pg_consent_log_ready() || !pg_audit_ready() || !pg_contact_unasked_ready() || !validate_contacts_access($user, true)) {
        return array();
    }

    $fields = array();

    // Read before the folder rule, which walks every folder.
    foreach ((array) db_items(
        "SELECT form_fields.id, form_fields.label, form_fields.page_id, custom_form_pages.form_name,
            " . (pg_fs_ready() ? "IF(custom_form_pages.double_opt_in = 1, contact_groups.id, 0)" : '0') . " AS group_id
        FROM form_fields
        LEFT JOIN custom_form_pages ON custom_form_pages.page_id = form_fields.page_id
        LEFT JOIN contact_groups ON contact_groups.id = custom_form_pages.contact_group_id
        WHERE
            (form_fields.type = 'check box')
            AND (form_fields.contact_field = 'opt_in')
            AND (form_fields.multiple = 1)
            AND (form_fields.office_use_only = 0)
            AND ((SELECT COUNT(*) FROM form_field_options WHERE form_field_options.form_field_id = form_fields.id) <= 1)") as $row) {
        $fields[(int) $row['id']] = array('id' => (int) $row['id'], 'page_id' => (int) $row['page_id'], 'group_id' => (int) $row['group_id']) + $row;
    }

    if (!$fields || ((int) $user['role'] < 3)) {
        return $fields;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list.php');

    $access = pg_submitted_form_list_access($user);
    $pages = array();
    $result = db_q("SELECT page.page_id FROM page WHERE (page.page_id IN (" . implode(',', array_column($fields, 'page_id')) . "))"
        . (($access['sql'] !== '') ? ' AND ' . $access['sql'] : ''), $access['params']);

    while ($result && ($row = mysqli_fetch_assoc($result))) {
        $pages[(int) $row['page_id']] = true;
    }

    return array_filter($fields, function ($field) use ($pages) {
        return isset($pages[$field['page_id']]);
    });
}

/**
 * The stored ticks of these fields, each with its submission and contact. A
 * contact that is subscribed is left out here, which is nearly every one, as
 * is one outside the contact groups of a viewer of the role User.
 *
 * @param array  $user
 * @param array  $fields pg_lone_box_fields()
 * @param string $where  further condition over form_data, forms and contacts
 * @return array[] rows, the oldest answer first
 */
function pg_lone_box_ticks(array $user, array $fields, $where)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/submission_customer.php');

    $groups = ((int) $user['role'] < 3) ? array() : (array) db_values("SELECT contact_group_id FROM users_contact_groups_xref WHERE user_id = '" . (int) $user['id'] . "'");
    $rows = db_items(
        "SELECT form_data.id, form_data.form_id, form_data.form_field_id, form_data.data,
            forms.contact_id, forms.submitted_timestamp AS at, INET_NTOA(forms.ip_address) AS ip,
            contacts.id AS held, contacts.email_address, contacts.first_name, contacts.last_name,
            sender.user_email AS sender_email, sender_contact.email_address AS sender_contact_email,
            " . pg_submission_typed_sql() . " AS typed
        FROM form_data
        INNER JOIN forms ON forms.id = form_data.form_id
        LEFT JOIN contacts ON contacts.id = forms.contact_id" . pg_contact_since_sql('forms', null) . "
        LEFT JOIN user sender ON (forms.user_id > 0) AND (sender.user_id = forms.user_id)
        LEFT JOIN contacts sender_contact ON sender_contact.id = sender.user_contact
        WHERE
            (form_data.form_field_id IN (" . implode(',', array_keys($fields)) . "))
            AND (form_data.data NOT IN ('', '0'))
            AND (forms.complete = 1)
            AND (forms.contact_id > 0)
            AND ((contacts.id IS NULL) OR (contacts.opt_in = 0))
            AND " . $where . pg_panel_search_scope_sql('contact_group', $user['role'], 'forms.contact_id', $groups) . "
        ORDER BY form_data.id");

    return is_array($rows) ? $rows : array();
}

/**
 * What stands against a tick by itself, '' for nothing: the contact is gone
 * or has another address than the form gave it (moved), or the box was not
 * ticked by that person (other): staff typed the submission in, or a member
 * filled the form in for somebody else. Pure.
 *
 * @param array  $row   a pg_lone_box_ticks() row
 * @param string $typed the address the submission wrote to its contact, ''
 *                      for a form that asks none
 * @return string
 */
function pg_lone_box_tick_refusal(array $row, $typed)
{
    $now = pg_privacy_normalize_email($row['email_address'] ?? '');

    if (((int) $row['held'] === 0) || ($now === '')) {
        return 'moved';
    }

    if ((int) $row['typed'] || pg_cf_email_is_someone_else($typed, array($row['sender_email'], $row['sender_contact_email']))) {
        return 'other';
    }

    return ((trim((string) $typed) !== '') && (pg_privacy_normalize_email($typed) !== $now)) ? 'moved' : '';
}

/**
 * Whether a person goes on the list. The newest tick is the one that counts,
 * and any later answer wins over it. A no whose day nobody knows may be the
 * later one, so it wins too. Pure.
 *
 * @param array $facts ticks: rows with form_id, at, refusal; subscribed: a
 *                     contact of the address is; done: the newest submission
 *                     staff have dealt with for them; answer: the last
 *                     consent_log row, or null; no: a contact of the address
 *                     holds a no; blocked: no mail goes to the address
 * @return array why ('' on the list; done: nothing to say of them; else a
 *               pg_lone_box_reasons() key), tick (the row that counts)
 */
function pg_lone_box_decide(array $facts)
{
    $tick = null;
    $refusal = 'moved';

    foreach ($facts['ticks'] as $row) {
        if ($row['refusal'] !== '') {
            $refusal = $row['refusal'];
        } elseif (($tick === null) || ((int) $row['at'] > (int) $tick['at'])
            || (((int) $row['at'] === (int) $tick['at']) && ((int) $row['form_id'] > (int) $tick['form_id']))) {
            $tick = $row;
        }
    }

    if ($facts['subscribed'] || (($tick !== null) && ((int) $facts['done'] >= (int) $tick['form_id']))) {
        return array('why' => 'done', 'tick' => $tick);
    }

    if ($tick === null) {
        return array('why' => $refusal, 'tick' => null);
    }

    $answer = $facts['answer'];
    $refused = is_array($answer) && ($answer['status'] === 'refused');

    if (is_array($answer) && ((int) $answer['created_at'] >= (int) $tick['at'])) {
        return array('why' => $refused ? 'refused' : 'answered', 'tick' => $tick);
    }

    if (!empty($facts['iys_no']) || ($facts['no'] && !$refused)) {
        return array('why' => 'refused', 'tick' => $tick);
    }

    return array('why' => $facts['blocked'] ? 'blocked' : '', 'tick' => $tick);
}

/**
 * The people behind some ticks, one for each address, with all their ticks.
 *
 * @param array   $user
 * @param array   $fields pg_lone_box_fields()
 * @param array[] $rows   pg_lone_box_ticks()
 * @param int     $after  a person whose first tick stands at or before this
 *                        answer belongs to an earlier step of the list
 * @param bool    $aside  the people taken off the list instead, who would be
 *                        on it otherwise
 * @return array people (list of email, name, contact_id, form_id, at, ip,
 *               field, group_id), left (reason => number)
 */
function pg_lone_box_people(array $user, array $fields, array $rows, $after = 0, $aside = false)
{
    $found = array('people' => array(), 'left' => array());
    $addresses = array_values(array_unique(array_filter(array_map('pg_privacy_normalize_email', array_column($rows, 'email_address')), 'strlen')));

    if ($addresses) {
        // Every other tick of these addresses, whichever contact holds it.
        $rows = array_column($rows, null, 'id') + array_column(
            pg_lone_box_ticks($user, $fields, '(' . pg_email_addresses_sql('contacts.email_address', $addresses) . ')'), null, 'id');
    } else {
        $rows = array_column($rows, null, 'id');
    }

    if (!$rows) {
        return $found;
    }

    ksort($rows);
    $typed = array();
    $form_ids = implode(',', array_unique(array_map('intval', array_column($rows, 'form_id'))));

    foreach ((array) db_items(
        "SELECT form_data.form_id, form_data.data
        FROM form_data
        INNER JOIN form_fields ON form_fields.id = form_data.form_field_id
        WHERE (form_data.form_id IN (" . $form_ids . ")) AND (form_fields.contact_field = 'email_address')
        ORDER BY form_fields.sort_order, form_fields.id") as $row) {
        $typed[(int) $row['form_id']] = (string) $row['data'];
    }

    // A field with several stored answers in one submission had several
    // boxes when it was sent: that is a group, not a lone box.
    $answers = array();
    $people = array();

    foreach ($rows as $row) {
        $answers[$row['form_id'] . ':' . $row['form_field_id']][] = $row['data'];
    }

    foreach ($rows as $id => $row) {
        $value = pg_cf_lone_box_value($answers[$row['form_id'] . ':' . $row['form_field_id']], 1);

        if (is_array($value) || (pg_cf_opt_in_answer(array('type' => 'check box', 'contact_field' => 'opt_in'), $value) !== '1')) {
            continue;
        }

        $address = pg_privacy_normalize_email($row['email_address'] ?? '');
        $key = ($address !== '') ? $address : 'form:' . (int) $row['form_id'];
        $people[$key] = $people[$key] ?? array('first' => (int) $id, 'address' => $address, 'ticks' => array());
        $people[$key]['ticks'][] = array('refusal' => pg_lone_box_tick_refusal($row, $typed[(int) $row['form_id']] ?? '')) + $row;
    }

    $people = array_filter($people, function ($person) use ($after) {
        return $person['first'] > (int) $after;
    });

    if (!$people) {
        return $found;
    }

    $said = pg_lone_box_said(array_values(array_filter(array_column($people, 'address'), 'strlen')));
    $done = pg_lone_box_done(array_unique(array_map('intval', array_merge(...array_map(function ($person) { return array_column($person['ticks'], 'form_id'); }, array_values($people))))));

    foreach ($people as $person) {
        // The newest submission of theirs staff have dealt with.
        $dealt = max(array_merge(array(0), array_intersect(array_map('intval', array_column($person['ticks'], 'form_id')), array_keys($done))));

        if ($aside && (($done[$dealt] ?? '') !== 'set_aside')) {
            continue;
        }

        $verdict = pg_lone_box_decide(array('ticks' => $person['ticks'], 'done' => $aside ? 0 : $dealt)
            + ($said[$person['address']] ?? array('subscribed' => false, 'answer' => null, 'no' => false, 'iys_no' => false, 'blocked' => false)));

        if ($verdict['why'] === 'done') {
            continue;
        }

        if ($verdict['why'] !== '') {
            $found['left'][$verdict['why']] = ($found['left'][$verdict['why']] ?? 0) + 1;
            continue;
        }

        $tick = $verdict['tick'];
        $found['people'][] = array(
            'email'      => trim((string) $tick['email_address']),
            'name'       => trim($tick['first_name'] . ' ' . $tick['last_name']),
            'contact_id' => (int) $tick['held'],
            'form_id'    => (int) $tick['form_id'],
            'at'         => (int) $tick['at'],
            'ip'         => ((string) $tick['ip'] === '0.0.0.0') ? '' : (string) $tick['ip'],
            'field'      => $fields[(int) $tick['form_field_id']],
            'group_id'   => $fields[(int) $tick['form_field_id']]['group_id'],
        );
    }

    return $found;
}

/**
 * What the site knows of the answers of some addresses beside the forms: the
 * contacts that hold them, the consent log by the address and by those
 * contacts, and the addresses no mail goes to.
 *
 * @param string[] $addresses pg_privacy_normalize_email()
 * @return array address => subscribed, no, iys_no, answer, blocked
 */
function pg_lone_box_said(array $addresses)
{
    $said = array();
    $of_contact = array();

    foreach ($addresses as $address) {
        $said[$address] = array('subscribed' => false, 'no' => false, 'iys_no' => false, 'answer' => null, 'blocked' => false);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/person_marks.php');
    $of_token = pg_person_marks_of($addresses);

    if (!$said) {
        return $said;
    }

    foreach ((array) db_items(
        "SELECT id, email_address, opt_in, opt_in_unasked" . (pg_schema_has('contacts', 'iys_email_status') ? ', iys_email_status' : '') . "
        FROM contacts
        WHERE " . pg_email_addresses_sql('email_address', $addresses)) as $contact) {
        $address = pg_privacy_normalize_email($contact['email_address']);

        if (isset($said[$address])) {
            $of_contact[(int) $contact['id']] = $address;
            $said[$address]['subscribed'] = $said[$address]['subscribed'] || ((int) $contact['opt_in'] === 1);
            $said[$address]['no'] = $said[$address]['no'] || pg_contact_refused($contact);
            $said[$address]['iys_no'] = $said[$address]['iys_no'] || (($contact['iys_email_status'] ?? '') === 'refused');
        }
    }

    $rows = array();

    // Two statements, each by its own index.
    foreach (array('person_token' => array_keys($of_token), 'contact_id' => array_keys($of_contact)) as $column => $values) {
        foreach ($values ? (array) db_items(
            "SELECT id, created_at, person_token, contact_id, channel, purpose, status, source
            FROM consent_log
            WHERE
                (" . $column . " IN ('" . implode("', '", $values) . "'))
                AND (channel = 'email')
                AND (purpose = 'marketing')
                AND (status IN ('granted', 'refused'))"
            . (($column === 'contact_id') ? pg_contact_since_sql('consent_log', $values, '', "status = 'refused'") : '')) : array() as $row) {
            foreach (array($of_token[$row['person_token']] ?? '', $of_contact[(int) $row['contact_id']] ?? '') as $address) {
                if ($address !== '') {
                    $rows[$address][(int) $row['id']] = $row;
                }
            }
        }
    }

    foreach ($rows as $address => $own) {
        $said[$address]['answer'] = pg_consent_log_current($own)['email:marketing'] ?? null;
    }

    $blocked = pg_mail_bounce_blocked_among(array_filter(array_map('pg_mail_bounce_address', array_keys($said)), 'strlen'));

    foreach ($said as $address => $facts) {
        $said[$address]['blocked'] = isset($blocked[pg_mail_bounce_address($address)]);
    }

    return $said;
}

/**
 * Reads the list on from an answer, step by step, until enough people are
 * found, the answers are through or the time is up.
 *
 * @param array $user
 * @param array $fields  pg_lone_box_fields()
 * @param int   $after   the last answer read before (form_data.id), 0 at first
 * @param int   $want    how many people are enough
 * @param float $seconds
 * @return array people, left (as pg_lone_box_people()), next (the answer to
 *               go on from, 0 when all were read)
 */
function pg_lone_box_read(array $user, array $fields, $after = 0, $want = PG_LONE_BOX_PAGE, $seconds = 4.0)
{
    $read = array('people' => array(), 'left' => array(), 'next' => 0);
    $until = microtime(true) + (float) $seconds;

    while ($fields) {
        $step = db_item("SELECT COUNT(*) AS answers, MAX(id) AS last FROM (SELECT id FROM form_data WHERE (form_field_id IN (" . implode(',', array_keys($fields)) . ")) AND (id > '" . (int) $after . "') ORDER BY id LIMIT " . PG_LONE_BOX_WINDOW . ") step");
        $answers = is_array($step) ? (int) $step['answers'] : 0;

        if ($answers === 0) {
            break;
        }

        $last = (int) $step['last'];
        $found = pg_lone_box_people($user, $fields, pg_lone_box_ticks($user, $fields, "(form_data.id > '" . (int) $after . "') AND (form_data.id <= '" . $last . "')"), $after);
        $read['people'] = array_merge($read['people'], $found['people']);

        foreach ($found['left'] as $why => $number) {
            $read['left'][$why] = ($read['left'][$why] ?? 0) + $number;
        }

        if ($answers < PG_LONE_BOX_WINDOW) {
            break;
        }

        $after = $last;

        if ((count($read['people']) >= (int) $want) || (microtime(true) >= $until)) {
            $read['next'] = $after;
            break;
        }
    }

    return $read;
}

/**
 * Whether Submitted Forms names the list. A site with no such box is
 * answered by one read of its form fields. Elsewhere one short step is read a
 * visit until somebody is found or the answers are through, and the answer is
 * kept in the session for ten minutes.
 *
 * @param array $user
 * @return bool
 */
function pg_lone_box_waiting(array $user)
{
    $fields = pg_lone_box_fields($user);

    if (!$fields) {
        return false;
    }

    $kept = $_SESSION['software']['lone_box_people'] ?? array();
    $of = (int) $user['id'] . ':' . implode(',', array_keys($fields));

    if (!is_array($kept) || (($kept['of'] ?? '') !== $of) || ((int) ($kept['until'] ?? 0) < time())) {
        $kept = array('of' => $of, 'until' => time() + 600, 'next' => 0, 'through' => false, 'found' => false);
    }

    if (!$kept['through']) {
        $read = pg_lone_box_read($user, $fields, $kept['next'], 1, 0.1);
        $kept['found'] = (bool) $read['people'];
        $kept['next'] = $read['next'];
        $kept['through'] = $kept['found'] || ($read['next'] === 0);
        $_SESSION['software']['lone_box_people'] = $kept;
    }

    return $kept['found'];
}

/**
 * Which of these submissions staff have dealt with, by the last thing they
 * did: the person was subscribed, asked by mail or set aside; one put back
 * counts as not dealt with. The Audit Trail's line says who did it and when,
 * and is not cleared by its age (pg_audit_retention_delete_query()).
 *
 * @param int[] $form_ids
 * @return array form id => subscribe, ask_by_mail or set_aside
 */
function pg_lone_box_done(array $form_ids)
{
    $done = array();

    foreach ($form_ids ? (array) db_items(
        "SELECT entity_id, action FROM audit_log
        WHERE (entity_type = 'ticked_consent') AND (entity_id IN (" . implode(',', array_map('intval', $form_ids)) . "))
        ORDER BY id") : array() as $row) {
        $done[(int) $row['entity_id']] = (string) $row['action'];
    }

    return array_diff($done, array('put_back'));
}

/**
 * The people staff took off the list who could still be put back, the last
 * ones first in the trail.
 *
 * @param array $user
 * @param array $fields pg_lone_box_fields()
 * @return array[] pg_lone_box_people() people
 */
function pg_lone_box_aside(array $user, array $fields)
{
    $form_ids = $fields ? array_map('intval', (array) db_values(
        "SELECT DISTINCT entity_id FROM audit_log WHERE (entity_type = 'ticked_consent') AND (action = 'set_aside') ORDER BY entity_id DESC LIMIT 1000")) : array();

    return $form_ids
        ? pg_lone_box_people($user, $fields, pg_lone_box_ticks($user, $fields, '(forms.id IN (' . implode(',', $form_ids) . '))'), 0, true)['people']
        : array();
}

/**
 * Takes an erased person's lines out of the trail: they are found by the
 * submissions erased and by the consent lines of the person's tokens, and
 * the proof they were half of is no longer needed. A step of the erasure: one
 * that fails leaves it to be finished.
 *
 * @param array $scope pg_privacy_erase_scope(), work
 * @return void
 */
function pg_lone_box_forget(array $scope)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_erase_state.php');

    pg_privacy_erase_guard($scope['work'] ?? pg_privacy_erase_work(), 'consent_log', function () use ($scope) {
        _pg_lone_box_forget($scope);
    });
}

/**
 * The statements of pg_lone_box_forget().
 *
 * @param array $scope
 */
function _pg_lone_box_forget(array $scope)
{
    $form_ids = array_map('intval', (array) ($scope['form_ids'] ?? array()));
    $tokens = array_filter((array) ($scope['tokens'] ?? array()), 'pg_privacy_is_person_token');

    foreach ($tokens ? (array) db_values("SELECT source FROM consent_log WHERE (person_token IN ('" . implode("', '", $tokens) . "')) AND (source LIKE 'form:%')") : array() as $source) {
        $form_ids[] = pg_consent_log_submission($source);
    }

    foreach (array_chunk(array_unique(array_filter($form_ids)), 500) as $chunk) {
        db("DELETE FROM audit_log WHERE (entity_type = 'ticked_consent') AND (entity_id IN (" . implode(',', $chunk) . "))");
    }
}

/**
 * The two days of consent lines read back from a submission, in words, for
 * the person's own copy of their data: the day of the tick, and the day staff
 * recorded it. Who recorded it is not said.
 *
 * @param array[] $rows consent_log rows
 * @return array[] the rows, those with a submission carrying 'days'
 */
function pg_lone_box_days(array $rows)
{
    $forms = array_filter(array_map(function ($row) { return pg_consent_log_submission($row['source'] ?? ''); }, $rows));
    $recorded = array();

    foreach ($forms ? (array) db_items("SELECT entity_id, MAX(created_at) AS at FROM audit_log WHERE (entity_type = 'ticked_consent') AND (action = 'subscribe') AND (entity_id IN (" . implode(',', array_unique($forms)) . ")) GROUP BY entity_id") : array() as $row) {
        $recorded[(int) $row['entity_id']] = (int) $row['at'];
    }

    foreach ($forms as $key => $form_id) {
        $ticked = _pg_privacy_export_time((int) $rows[$key]['created_at']);
        $rows[$key]['days'] = isset($recorded[$form_id])
            ? lang(array('string' => 'Ticked on {var:1}, recorded on {var:2}', 'vars' => array($ticked, _pg_privacy_export_time($recorded[$form_id]))))
            : lang(array('string' => 'Ticked on {var:1}', 'vars' => array($ticked)));
    }

    return $rows;
}

/**
 * Keeps what staff did about a person's tick: who and today are the line's
 * own. No address, so an erasure has only the line itself to take away.
 *
 * @param string $action     subscribe, ask_by_mail, set_aside or put_back
 * @param array  $person     a pg_lone_box_people() person
 * @param int    $consent_id the consent_log row written, 0 for none
 * @return bool
 */
function pg_lone_box_keep($action, array $person, $consent_id = 0)
{
    return pg_audit($action, 'ticked_consent', $person['form_id'], array(), array(
        'form_id'    => $person['form_id'],
        'contact_id' => $person['contact_id'],
        'channel'    => 'email',
        'ticked_at'  => $person['at'],
        'consent_id' => (int) $consent_id,
    ));
}

/**
 * The consent_log event of a tick staff subscribed somebody by: the answer is
 * the person's own, given with that submission on its day. Pure.
 *
 * @param array $person
 * @return array for pg_consent_log_record()
 */
function pg_lone_box_event(array $person)
{
    return array(
        'channel'    => 'email',
        'purpose'    => 'marketing',
        'status'     => 'granted',
        'source'     => 'form:' . (int) $person['form_id'],
        'email'      => $person['email'],
        'contact_id' => (int) $person['contact_id'],
        'created_at' => (int) $person['at'],
        'ip'         => $person['ip'],
        'user_agent' => '',
    );
}

/**
 * Subscribes a person: every contact of the address, as the Contacts list's
 * own switch does. The proof is written first, so nobody is subscribed
 * without it.
 *
 * @param array $person
 * @return bool
 */
function pg_lone_box_subscribe(array $person)
{
    $consent_id = pg_consent_log_record(pg_lone_box_event($person));

    if ($consent_id <= 0) {
        return false;
    }

    $before = pg_audit_fetch_by('contacts', 'email_address', $person['email']);

    if (db_q("UPDATE contacts SET opt_in = '1'" . pg_contact_answered_sql() . ", timestamp = UNIX_TIMESTAMP() WHERE " . pg_email_address_sql('email_address', $person['email'])) === false) {
        return false;
    }

    pg_audit_record_many('update', 'contacts', $before);
    pg_lone_box_keep('subscribe', $person, $consent_id);

    return true;
}

/**
 * Sends the form's own confirmation e-mail, in the person's language. Whoever
 * had one within the day gets no second; the link they have still works.
 *
 * @param array $person
 * @return string asked, today or failed
 */
function pg_lone_box_ask(array $person)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/outside_mail_language.php');

    $today = !pg_fs_resend_allowed(pg_fs_last_pending($person['email'], $person['group_id']), time());
    $url = pg_tr_hold_language(pg_outside_mail_language(array('contact_id' => $person['contact_id'], 'email' => $person['email'])), function () use ($person) {
        return pg_fs_hold_submission($person['form_id'], $person['contact_id'], $person['group_id'], true);
    });

    // No request kept within the day means that no mail went out either.
    if (($url === '') || pg_fs_resend_allowed(pg_fs_last_pending($person['email'], $person['group_id']), time())) {
        return 'failed';
    }

    pg_lone_box_keep('ask_by_mail', $person);

    return $today ? 'today' : 'asked';
}

/**
 * What staff's press does with the people they chose. Everybody is read
 * again: who refused, was subscribed or was dealt with since the list was
 * drawn is passed over.
 *
 * @param array $user
 * @param int[] $form_ids the submissions chosen on the list
 * @param string $press   subscribe; aside: off the list without subscribing;
 *                        back: on it again
 * @return array subscribed, asked, today, aside, back, failed, passed => number
 */
function pg_lone_box_press(array $user, array $form_ids, $press)
{
    $result = array('subscribed' => 0, 'asked' => 0, 'today' => 0, 'aside' => 0, 'back' => 0, 'failed' => 0, 'passed' => 0);
    $form_ids = array_values(array_unique(array_filter(array_map('intval', $form_ids))));
    $fields = pg_lone_box_fields($user);
    $met = 0;

    foreach ($fields ? array_chunk($form_ids, 200) : array() as $chunk) {
        $found = pg_lone_box_people($user, $fields, pg_lone_box_ticks($user, $fields, '(forms.id IN (' . implode(',', $chunk) . '))'), 0, $press === 'back');

        foreach ($found['people'] as $person) {
            $met++;

            if ($press !== 'subscribe') {
                $result[pg_lone_box_keep(($press === 'back') ? 'put_back' : 'set_aside', $person) ? $press : 'failed']++;
            } elseif ($person['group_id'] > 0) {
                $result[pg_lone_box_ask($person)]++;
            } else {
                $result[pg_lone_box_subscribe($person) ? 'subscribed' : 'failed']++;
            }
        }
    }

    $result['passed'] = max(0, count($form_ids) - $met);
    unset($_SESSION['software']['lone_box_people']);

    return $result;
}

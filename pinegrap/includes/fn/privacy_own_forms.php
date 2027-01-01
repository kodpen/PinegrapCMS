<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Whose a form submission is that names an account, no contact and no visitor
 * address (forms.user_id, contact_id = 0, ip_address = 0). The address is
 * stored as an IPv4 number, so a submission sent over IPv6 has none, and
 * neither has a record entered in the panel or imported, whose account is the
 * member of staff. The account decides: one that never had a right to a
 * form's records cannot enter one in the panel, so the record is its own. One
 * that is or was staff is not decided for: its records are counted and named
 * for the person who erases or exports. The erasure, the export, the choice
 * between people who share an address and the form submissions rule ask here.
 *
 * A submission for somebody else gets a contact of its own, but for one saved
 * for later and one whose address had used up its day: there the first name
 * answered tells that it is not the account's own (pg_privacy_forms_for_another()).
 *
 * A submission of no contact and no account carries only an address: it is the
 * person's when the form's own field for the sender's address holds it
 * (pg_privacy_address_only_forms()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// Loaded by includes/fn/privacy.php where it is needed.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * Whether an account's values hold a right to form records, the rule of
 * validate_forms_access(): a role above User, or the forms right. A value that
 * is not there says nothing. Pure.
 *
 * @param array $values user_role, user_manage_forms
 * @return bool
 */
function pg_privacy_forms_right(array $values)
{
    $role = $values['user_role'] ?? null;

    // Some releases wrote 1 or true for yes.
    return (is_scalar($role) && ((string) $role !== '') && ((int) $role < 3))
        || in_array(strtolower(trim((string) (is_scalar($values['user_manage_forms'] ?? null) ? $values['user_manage_forms'] : ''))), array('yes', '1', 'true'), true);
}

/**
 * Whether one side of an audit trail line about an account shows such a
 * right. A side too long to keep names its fields only: one that names these
 * counts as a right, since what they held is not known. Pure.
 *
 * @param mixed $json before_json or after_json
 * @return bool
 */
function pg_privacy_forms_right_in_trail($json)
{
    $values = is_string($json) ? json_decode($json, true) : null;

    if (!is_array($values)) {
        return false;
    }

    if (!empty($values['truncated']) && is_array($values['fields'] ?? null)) {
        return (bool) array_intersect(array('user_role', 'user_manage_forms'), $values['fields']);
    }

    return pg_privacy_forms_right($values);
}

/**
 * Of some accounts, those that cannot have entered a record in the panel: an
 * account that is there, has no right to form records today and had none as
 * far as the audit trail and the records themselves tell. The trail starts
 * with 2026.11.0 and may be trimmed, so an account that last changed somebody
 * else's record without being its form editor counts as staff too.
 *
 * @param int[] $user_ids
 * @param bool  $look_in_records false leaves the records out: that reads the
 *                               whole forms table, too much for each row of a
 *                               nightly pass
 * @return int[]
 */
function pg_privacy_member_accounts(array $user_ids, $look_in_records = true)
{
    $in = _pg_privacy_export_in('user_id', _pg_privacy_export_ids($user_ids));

    if ($in === '') {
        return array();
    }

    $members = array();

    foreach ((array) db_items("SELECT user_id, user_role, user_manage_forms FROM user WHERE " . $in) as $row) {
        if (((string) $row['user_role'] !== '') && !pg_privacy_forms_right($row)) {
            $members[(int) $row['user_id']] = true;
        }
    }

    if ($members && pg_audit_ready()) {
        foreach ((array) db_items("SELECT entity_id, before_json, after_json FROM audit_log WHERE (entity_type = 'user') AND " . _pg_privacy_export_in('entity_id', array_keys($members))) as $row) {
            if (pg_privacy_forms_right_in_trail($row['before_json']) || pg_privacy_forms_right_in_trail($row['after_json'])) {
                unset($members[(int) $row['entity_id']]);
            }
        }
    }

    if ($members && $look_in_records) {
        foreach ((array) db_values("SELECT DISTINCT last_modified_user_id FROM forms WHERE " . _pg_privacy_export_in('last_modified_user_id', array_keys($members)) . " AND (user_id <> last_modified_user_id) AND (form_editor_user_id <> last_modified_user_id)") as $user_id) {
            unset($members[(int) $user_id]);
        }
    }

    return _pg_privacy_export_ids(array_keys($members));
}

/**
 * The condition that an account sent a submission from the site for nobody
 * else: no contact of somebody else on it, and either a visitor address or an
 * account that cannot have entered it in the panel. Pure.
 *
 * @param int[]  $user_ids   the person's accounts
 * @param int[]  $member_ids of them, pg_privacy_member_accounts()
 * @param string $alias      the table's alias with its dot, '' for none
 * @return string  '' when there is no account
 */
function pg_privacy_own_forms_sql(array $user_ids, array $member_ids, $alias = '')
{
    $by_user = _pg_privacy_export_in($alias . 'user_id', $user_ids);

    if ($by_user === '') {
        return '';
    }

    $member = _pg_privacy_export_in($alias . 'user_id', array_values(array_intersect($member_ids, $user_ids)));
    $address = "(" . $alias . "ip_address <> 0)";

    return "(" . $by_user . " AND (" . $alias . "contact_id = 0) AND " . (($member !== '') ? "(" . $address . " OR " . $member . ")" : $address) . ")";
}

/**
 * The account a submission belongs to by itself, as pg_privacy_own_forms_sql()
 * decides. Pure.
 *
 * @param array $row        a forms row: user_id, contact_id, ip_address
 * @param int[] $member_ids pg_privacy_member_accounts()
 * @return int 0 for none
 */
function pg_privacy_own_form_user_id(array $row, array $member_ids)
{
    $user_id = (int) ($row['user_id'] ?? 0);

    return (((int) ($row['contact_id'] ?? 0) === 0) && (((int) ($row['ip_address'] ?? 0) !== 0) || in_array($user_id, $member_ids, true))) ? $user_id : 0;
}

/**
 * Whether a submission names another person than the one whose account sent
 * it, by the first names, as the form asks when it is sent
 * (pg_cf_first_name_is_someone_else()). Pure.
 *
 * @param mixed $answered the first name the form files with the contact
 * @param mixed $own      the first name of the account's contact
 * @return bool
 */
function pg_privacy_form_names_another($answered, $own)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_of_person.php');

    return is_scalar($answered) && is_scalar($own) && pg_person_told_apart($answered, $own);
}

/**
 * Of some forms rows, those an account sent or saved for somebody else that
 * have no contact saying so.
 *
 * @param array[] $rows id, user_id, contact_id
 * @return int[]
 */
function pg_privacy_forms_for_another(array $rows)
{
    $accounts = array();

    foreach ($rows as $row) {
        if (((int) $row['contact_id'] === 0) && ((int) $row['user_id'] > 0)) {
            $accounts[(int) $row['id']] = (int) $row['user_id'];
        }
    }

    if (!$accounts) {
        return array();
    }

    $names = array_column((array) db_items("SELECT user.user_id, contacts.first_name FROM user INNER JOIN contacts ON contacts.id = user.user_contact WHERE " . _pg_privacy_export_in('user.user_id', _pg_privacy_export_ids($accounts))), 'first_name', 'user_id');
    $another = array();

    foreach ($names ? array_chunk(array_keys($accounts), 500) : array() as $chunk) {
        foreach ((array) db_items("SELECT d.form_id, d.data FROM form_data AS d INNER JOIN form_fields AS f ON f.id = d.form_field_id WHERE " . _pg_privacy_export_in('d.form_id', $chunk) . " AND (f.contact_field = 'first_name') ORDER BY d.id") as $answer) {
            if (pg_privacy_form_names_another($answer['data'], $names[$accounts[(int) $answer['form_id']]] ?? null)) {
                $another[] = (int) $answer['form_id'];
            }
        }
    }

    return _pg_privacy_export_ids($another);
}

/**
 * The accounts of some forms rows that only pg_privacy_member_accounts() can
 * decide. Pure.
 *
 * @param array[] $rows user_id, contact_id, ip_address
 * @return int[]
 */
function pg_privacy_own_forms_asked(array $rows)
{
    $ids = array();

    foreach ($rows as $row) {
        if (((int) $row['contact_id'] === 0) && ((int) $row['ip_address'] === 0) && ((int) $row['user_id'] > 0)) {
            $ids[(int) $row['user_id']] = true;
        }
    }

    return array_keys($ids);
}

/**
 * The address a submission's own fields give for its sender, by the rule of
 * get_submitter_email_address(): the field filed with the contact's address,
 * else the only e-mail field the form has. An account is a sender of its own,
 * so a plain e-mail field of its record names nobody. Pure.
 *
 * @param array[] $answers     every answer of such fields, in order:
 *                             contact_field, type, data
 * @param bool    $has_account the record names an account that is still there
 * @return string  as pg_privacy_normalize_email() writes it, '' for none
 */
function pg_privacy_form_sender(array $answers, $has_account)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/application_repeats.php');

    $contact = array();
    $fields = array();

    foreach ($answers as $answer) {
        if (((string) $answer['contact_field'] === 'email_address') && (trim((string) $answer['data']) !== '')) {
            $contact[] = $answer['data'];
        }

        if ((string) $answer['type'] === 'email address') {
            $fields[] = $answer['data'];
        }
    }

    return pg_privacy_normalize_email(pg_application_submitter_address($contact, '', $has_account ? array() : $fields));
}

/**
 * The submissions that carry only a person's address: the form's own field
 * for the sender holds it, and no contact and no account that is still there
 * is behind the record. With a shared address they follow the tick for such
 * records (pg_privacy_row_is_meant()) and are counted when left out
 * (pg_privacy_address_left()). Not among them: a record of the person's own
 * account that pg_privacy_unsure_forms() names, and a row another record
 * lists, whose sender is that record's.
 *
 * Found by the index on form_data.data, then by record.
 *
 * @param string[]   $emails
 * @param int[]      $user_ids the person's accounts
 * @param array|null $meant    pg_privacy_whose(); null takes them all
 * @return int[]
 */
function pg_privacy_address_only_forms(array $emails, array $user_ids, $meant)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_people.php');

    $by_address = _pg_privacy_export_in('d.data', $emails);

    if ($by_address === '') {
        return array();
    }

    $of_fields = "((ff.contact_field = 'email_address') OR (ff.type = 'email address'))";
    $form_ids = _pg_privacy_export_ids((array) db_values("SELECT DISTINCT d.form_id FROM form_data AS d INNER JOIN form_fields AS ff ON ff.id = d.form_field_id WHERE (d.form_id > 0) AND " . $by_address . " AND " . $of_fields));
    $senders = array();

    foreach (array_chunk($form_ids, 500) as $chunk) {
        $forms = array_column((array) db_items("SELECT id, page_id, reference_code, user_id, contact_id, ip_address FROM forms WHERE " . _pg_privacy_export_in('id', $chunk)), null, 'id');

        // One the account sent for somebody else is not the account's.
        foreach (pg_privacy_forms_for_another($forms) as $id) {
            $forms[$id]['user_id'] = 0;
        }

        $contacts = _pg_privacy_people_live('contacts', 'id', array_column($forms, 'contact_id'));
        $users = _pg_privacy_people_live('user', 'user_id', array_column($forms, 'user_id'));
        $answers = array();

        foreach ((array) db_items("SELECT d.form_id, d.data, ff.contact_field, ff.type FROM form_data AS d INNER JOIN form_fields AS ff ON ff.id = d.form_field_id WHERE " . _pg_privacy_export_in('d.form_id', $chunk) . " AND " . $of_fields . " ORDER BY d.form_id, d.id") as $answer) {
            $answers[(int) $answer['form_id']][] = $answer;
        }

        foreach ($forms as $id => $form) {
            $sender = pg_privacy_form_sender($answers[(int) $id] ?? array(), in_array((int) $form['user_id'], $users, true));

            if (
                in_array($sender, $emails, true)
                && !in_array((int) $form['contact_id'], $contacts, true)
                && !(((int) $form['contact_id'] === 0) && in_array((int) $form['user_id'], $user_ids, true))
            ) {
                $senders[(int) $id] = array('sender' => $sender, 'users' => $users) + $form;
            }
        }
    }

    $senders = array_diff_key($senders, _pg_privacy_listed_rows($senders));
    $rows = array();

    foreach (_pg_privacy_form_rows(array_keys($senders)) as $row) {
        $row['value'] = $senders[(int) $row['id']]['sender'];

        // Sent by an account that is still there: that account's.
        if (!in_array((int) $row['user_id'], $senders[(int) $row['id']]['users'], true)) {
            $rows[] = $row;
        }
    }

    return is_array($meant) ? _pg_privacy_address_ids('forms', $rows, $meant) : _pg_privacy_export_column($rows, 'id');
}

/**
 * Of some records, those a Record rows field of another record lists.
 *
 * @param array[] $forms  forms rows by id: page_id, reference_code
 * @return array  id => true
 */
function _pg_privacy_listed_rows(array $forms)
{
    $codes = array();
    $listed = array();

    foreach ($forms as $id => $form) {
        $codes[(int) $form['page_id']][(string) $form['reference_code']] = (int) $id;
    }

    $parents = ($codes && pg_coll_ready())
        ? _pg_privacy_export_ids((array) db_values("SELECT DISTINCT reference_page_id FROM form_fields WHERE (collection_kind = 'rows') AND " . _pg_privacy_export_in('reference_page_id', array_keys($codes))))
        : array();

    foreach ($parents as $page_id) {
        foreach (array_chunk(array_map('strval', array_keys($codes[$page_id])), 100) as $chunk) {
            foreach (pg_coll_rows_taken($chunk, (array) db_values(pg_coll_rows_held_sql($chunk, $page_id, 0, 0))) as $code) {
                $listed[$codes[$page_id][$code]] = true;
            }
        }
    }

    return $listed;
}

/**
 * The submissions under a person's accounts that are not decided for: no
 * contact, no visitor address, and an account that is or was staff.
 *
 * @param array $scope pg_privacy_erase_scope(): user_ids, member_ids, form_ids
 * @return array[] user_id, username, rows, oldest (Unix time), one an account
 */
function pg_privacy_unsure_forms(array $scope)
{
    $where = _pg_privacy_export_in('forms.user_id', array_values(array_diff($scope['user_ids'], $scope['member_ids'])));

    if ($where === '') {
        return array();
    }

    $taken = _pg_privacy_export_in('forms.id', array_merge($scope['form_ids'], $scope['shared_row_ids'] ?? array()));

    return (array) db_items("SELECT forms.user_id, user.user_username AS username, COUNT(*) AS `rows`, MIN(forms.submitted_timestamp) AS oldest
        FROM forms
        INNER JOIN user ON user.user_id = forms.user_id
        WHERE " . $where . " AND (forms.contact_id = 0) AND (forms.ip_address = 0)" . (($taken !== '') ? " AND NOT (" . $taken . ")" : '') . "
        GROUP BY forms.user_id, user.user_username
        ORDER BY forms.user_id");
}

/**
 * What the screens and the export's files say of those submissions, a
 * sentence group an account, plain text. Pure but for lang().
 *
 * @param array[] $unsure pg_privacy_unsure_forms()
 * @param string  $for    erase (the preview), erased or export
 * @return string[]
 */
function pg_privacy_unsure_forms_texts(array $unsure, $for)
{
    $ends = array(
        'erase'  => lang('They are not erased. Look at them first and delete the person\'s own by hand: after the erasure nothing leads from the person to them.'),
        'erased' => lang('They were not erased.'),
        'export' => lang('They are not in the export.'),
    );
    $texts = array();

    foreach ($unsure as $account) {
        $texts[] = lang(array(
            'string' => 'Submissions under the account {var:1} with no contact and no visitor address: {var:2}. The account is or was one of staff, so the site cannot tell the ones this person sent from the ones they entered in the panel for others.',
            'vars'   => array((string) $account['username'], pg_format_number((int) $account['rows'], 0)),
        )) . ' ' . $ends[$for];
    }

    return $texts;
}

/**
 * Where such an account's submissions are looked at: the list searched for its
 * user name over every date, its other filters cleared. The list has no filter
 * for a missing contact or address, so it shows all that name the account.
 * Pure.
 *
 * @param array $account an entry of pg_privacy_unsure_forms()
 * @param int   $now
 * @return string a URL relative to the panel's directory
 */
function pg_privacy_unsure_forms_url(array $account, $now)
{
    return 'view_submitted_forms.php?' . http_build_query(array(
        'query'            => (string) $account['username'],
        'custom_form'      => '[All]',
        'unread'           => '0',
        'payment'          => 'any',
        'answered'         => 'any',
        'recent'           => '0',
        'sender'           => 'any',
        'advanced_filters' => 'false',
        'start_month'      => date('m', (int) $account['oldest']),
        'start_day'        => date('d', (int) $account['oldest']),
        'start_year'       => date('Y', (int) $account['oldest']),
        'stop_month'       => date('m', (int) $now),
        'stop_day'         => date('d', (int) $now),
        'stop_year'        => date('Y', (int) $now),
    ), '', '&');
}

/**
 * Those texts as markup, each with the way to the submissions while the
 * account is still there. Pure but for lang().
 *
 * @param array[] $unsure
 * @param string  $for    see pg_privacy_unsure_forms_texts()
 * @param int     $now
 * @return string '' for none
 */
function pg_privacy_unsure_forms_html(array $unsure, $for, $now)
{
    $html = '';

    foreach (pg_privacy_unsure_forms_texts($unsure, $for) as $index => $text) {
        $html .= '<p class="pg-text-2 mb-3' . (($index > 0) ? ' mt-5' : '') . '">' . h($text) . '</p>'
            . (($for === 'erased') ? '' : '<a class="pg-button pg-button-quiet pg-button-sm" href="' . h(pg_privacy_unsure_forms_url($unsure[$index], $now)) . '"><i class="bi bi-list-ul" aria-hidden="true"></i>'
                . h(lang(array('string' => 'Submissions that name {var:1}', 'vars' => array((string) $unsure[$index]['username'])))) . '</a>');
    }

    return $html;
}

/**
 * The same as a card of the erasure and export screens.
 *
 * @param array[] $unsure
 * @param string  $for
 * @param int     $now
 * @return string '' for none
 */
function pg_privacy_unsure_forms_card(array $unsure, $for, $now)
{
    return !$unsure ? '' : '
            <div class="card overflow-hidden mb-12">
                <div class="card-header bg-reset border-0 pg-title-section d-flex justify-content-between align-items-center">
                    <span>' . h(lang('Submissions to look at yourself')) . '</span>
                </div>
                <div class="card-body">' . pg_privacy_unsure_forms_html($unsure, $for, $now) . '</div>
            </div>';
}

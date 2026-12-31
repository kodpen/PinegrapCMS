<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// Several entries of one person in an application programme: which entries
// share an e-mail address, an account or a contact, the mark that names and
// opens them on the Applications and Decisions tabs, and the addresses the send
// drawer would write both an acceptance and a refusal to. It tells who else
// an applicant is, so no reviewer's or juror's page may load it. Loaded with
// require_once by application_decisions.php.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/application_programs.php');

// How many other entries a mark lists, and how many addresses the send
// drawer lists; the rest is a number.
define('PG_APPLICATION_REPEATS_SHOWN', 10);

/**
 * An e-mail address in the form two entries are compared by: lower case, no
 * white space. '' when it is no address, so a word typed in its place joins
 * nobody. Pure.
 *
 * @param mixed $email
 * @return string
 */
function pg_application_repeat_address($email)
{
    $email = preg_replace('/[\s\p{Z}\p{Cf}]+/u', '', (string) $email);

    if (($email === null) || ($email === '')) {
        return '';
    }

    $email = mb_strtolower($email, 'UTF-8');

    return validate_email_address($email) ? $email : '';
}

/**
 * A submission's address by the rule of get_submitter_email_address(): the
 * first answer of a field connected to the contact's e-mail address, else
 * the account's address, else the only e-mail field's answer. Pure.
 *
 * @param array $contact_answers answers of the connected fields, in order
 * @param mixed $account_email
 * @param array $field_answers   answers of every e-mail field
 * @return string
 */
function pg_application_submitter_address(array $contact_answers, $account_email, array $field_answers)
{
    if (!empty($contact_answers[0])) {
        return (string) $contact_answers[0];
    }

    if (!empty($account_email)) {
        return (string) $account_email;
    }

    return (count($field_answers) === 1) ? (string) $field_answers[0] : '';
}

/**
 * One entry as pg_application_repeat_rows() gives it. Pure.
 *
 * @param array $row             the entry with its submission's account; contact_earlier
 *                               when its contact number was somebody else's then
 * @param array $contact_answers answers of the fields connected to the contact's e-mail address
 * @param array $field_answers   answers of every e-mail field
 * @return array
 */
function pg_application_repeat_row(array $row, array $contact_answers, array $field_answers)
{
    $staff = ($row['user_role'] !== null) && (((int) $row['user_role'] < 3) || ($row['user_manage_forms'] === 'yes'));
    $contact_id = (int) $row['contact_id'];
    $typed = $staff && ($contact_id !== (int) $row['user_contact']);

    // An earlier holder of the contact number: nothing of today's holder, and
    // for an entry staff typed in nothing of staff either.
    if (!empty($row['contact_earlier'])) {
        $row['contact_email'] = '';
        $row['user_email'] = $typed ? '' : $row['user_email'];
        $contact_id = 0;
    }

    // Typed in by staff for a customer: the customer's address, not staff's.
    $customer_email = $typed ? (string) ($row['contact_email'] ?? '') : '';

    return array(
        'id' => (int) $row['id'],
        'form_id' => (int) $row['form_id'],
        'reference_code' => (string) $row['reference_code'],
        'decision' => (int) $row['decision'],
        'mailed_at' => (int) $row['mailed_at'],
        'email' => pg_application_submitter_address($contact_answers, $customer_email ?: $row['user_email'], $field_answers),
        'address' => pg_application_repeat_address(pg_application_submitter_address($contact_answers, $customer_email ?: ($staff ? '' : $row['user_email']), $field_answers)),
        'user_id' => ($staff || ($row['user_role'] === null)) ? 0 : (int) $row['user_id'],
        'contact_id' => ($staff && ($contact_id === (int) $row['user_contact'])) ? 0 : $contact_id,
    );
}

/**
 * Every entry of a programme with what tells its submitter, read in one
 * query. 'email' is where the entry's e-mail goes. 'address', 'user_id' and
 * 'contact_id' are what entries are compared by: a staff account and its own
 * contact count for nothing there, since a submission typed in or imported
 * keeps the account of the person who did it.
 *
 * @param array $program decoded
 * @return array list of array('id', 'form_id', 'reference_code', 'decision', 'mailed_at', 'email', 'address', 'user_id', 'contact_id'), by id
 */
function pg_application_repeat_rows(array $program)
{
    $rows = array();
    $entry = null;
    $result = db_q("SELECT application_entries.id, application_entries.form_id, application_entries.decision, application_entries.mailed_at,
            forms.reference_code, forms.user_id, contacts.id AS contact_id,
            user.user_email, user.user_role, user.user_manage_forms, user.user_contact, contacts.email_address AS contact_email,
            form_fields.contact_field, form_fields.type AS field_type, form_data.id AS answer_id, form_data.data AS answer,
            NOT ((1 = 1)" . pg_contact_since_sql('forms', null) . ") AS contact_earlier
        FROM application_entries
        INNER JOIN forms ON forms.id = application_entries.form_id
        LEFT JOIN user ON user.user_id = forms.user_id
        LEFT JOIN contacts ON (contacts.id = forms.contact_id) AND (forms.contact_id > 0)" . pg_contact_since_sql('forms', null) . "
        LEFT JOIN form_fields ON (form_fields.page_id = forms.page_id) AND ((form_fields.contact_field = 'email_address') OR (form_fields.type = 'email address'))
        LEFT JOIN form_data ON (form_data.form_id = forms.id) AND (form_data.form_field_id = form_fields.id)
        WHERE application_entries.program_id = ? AND " . pg_application_entry_counts_sql() . "
        ORDER BY application_entries.id, form_data.id", array((int) $program['id']));

    // The rows come entry by entry, so only one entry's answers are held.
    while ($result && ($row = mysqli_fetch_assoc($result))) {
        if (($entry === null) || ($entry['row']['id'] !== $row['id'])) {
            if ($entry !== null) {
                $rows[] = pg_application_repeat_row($entry['row'], $entry['contact'], $entry['fields']);
            }

            $entry = array('row' => $row, 'contact' => array(), 'fields' => array());
        }

        if ($row['answer_id'] === null) {
            continue;
        }

        if ($row['contact_field'] === 'email_address') {
            $entry['contact'][] = $row['answer'];
        }

        if ($row['field_type'] === 'email address') {
            $entry['fields'][] = $row['answer'];
        }
    }

    if ($entry !== null) {
        $rows[] = pg_application_repeat_row($entry['row'], $entry['contact'], $entry['fields']);
    }

    return $rows;
}

/**
 * The given entries and every entry sharing an address, an account or a
 * contact with one of them: enough for pg_application_repeats() to answer
 * for the given ones as it would from all rows. Pure.
 *
 * @param array $rows pg_application_repeat_rows()
 * @param array $ids  entry ids, those of the page drawn
 * @return array a list of rows, in the same order
 */
function pg_application_repeat_rows_near(array $rows, array $ids)
{
    $ids = array_flip($ids);
    $shared = array('address' => array(), 'user_id' => array(), 'contact_id' => array());

    foreach ($rows as $row) {
        if (isset($ids[$row['id']])) {
            foreach ($shared as $name => $values) {
                if ($row[$name]) {
                    $shared[$name][$row[$name]] = true;
                }
            }
        }
    }

    return array_values(array_filter($rows, function ($row) use ($ids, $shared) {
        return isset($ids[$row['id']]) || isset($shared['address'][$row['address']]) || isset($shared['user_id'][$row['user_id']]) || isset($shared['contact_id'][$row['contact_id']]);
    }));
}

/**
 * The entries that share an address, an account or a contact with another
 * entry, each with those others. An entry's others are the ones it shares
 * with itself, not the others of those. The numbers come from the size of
 * each group and of the overlaps, so thousands of entries with one shared
 * address cost no comparison of each with each. Pure.
 *
 * @param array $rows pg_application_repeat_rows()
 * @return array entry id => array('count', 'states' decision => number, 'by' 'address', 'account', 'contact' or 'mixed', 'others' the first rows)
 */
function pg_application_repeats(array $rows)
{
    $names = array(1 => 'address', 2 => 'user_id', 4 => 'contact_id');
    $keys_of = function ($row) use ($names) {
        $keys = array();

        // Bits of the mask: which of the three the group's entries share.
        for ($mask = 1; $mask < 8; $mask++) {
            $values = array();

            foreach ($names as $bit => $name) {
                if ($mask & $bit) {
                    if (!$row[$name]) {
                        continue 2;
                    }

                    $values[] = $row[$name];
                }
            }

            $keys[$mask] = $mask . '|' . implode('|', $values);
        }

        return $keys;
    };
    $states = array();
    $first = array();

    foreach ($rows as $row) {
        foreach ($keys_of($row) as $mask => $key) {
            $states[$key][$row['decision']] = ($states[$key][$row['decision']] ?? 0) + 1;

            // One more than is shown, as the entry itself may be among them.
            if (isset($names[$mask]) && (count($first[$key] ?? array()) <= PG_APPLICATION_REPEATS_SHOWN)) {
                $first[$key][$row['id']] = $row;
            }
        }
    }

    $repeats = array();

    foreach ($rows as $row) {
        $found = array();
        $others = array();
        $sizes = array();

        foreach ($keys_of($row) as $mask => $key) {
            $sign = in_array($mask, array(3, 5, 6), true) ? -1 : 1;

            foreach ($states[$key] as $decision => $number) {
                $found[$decision] = ($found[$decision] ?? 0) + $sign * $number;
            }

            if (isset($names[$mask])) {
                $others += $first[$key];
                $sizes[$mask] = array_sum($states[$key]) - 1;
            }
        }

        if (!$found) {
            continue;
        }

        $found[$row['decision']]--;
        $found = array_filter($found);
        $count = array_sum($found);

        if ($count < 1) {
            continue;
        }

        unset($others[$row['id']]);
        ksort($others);
        ksort($found);
        $by = array_search($count, $sizes, true);
        $repeats[$row['id']] = array(
            'count' => $count,
            'states' => $found,
            'by' => ($by === false) ? 'mixed' : array(1 => 'address', 2 => 'account', 4 => 'contact')[$by],
            'others' => array_slice(array_values($others), 0, PG_APPLICATION_REPEATS_SHOWN),
        );
    }

    return $repeats;
}

/**
 * The words and the tone of a decision code on the mark.
 *
 * @param int $decision
 * @return array array(label, tone class)
 */
function pg_application_repeat_state($decision)
{
    switch ((int) $decision) {
        case 1:
            return array(lang('Accepted'), 'pg-tone-teal');
        case 2:
            return array(lang('Rejected'), 'pg-tone-gray');
        case 3:
            return array(lang('Waitlisted'), 'pg-tone-amber');
        case 4:
            return array(lang('Declined the place'), 'pg-tone-gray');
    }

    return array(lang('Waiting'), 'pg-tone-gray');
}

/**
 * An entry's code as the programme's screen shows it.
 *
 * @param array $row
 * @return string
 */
function pg_application_repeat_code(array $row)
{
    return ($row['reference_code'] !== '') ? $row['reference_code'] : '#' . (int) $row['form_id'];
}

/**
 * The mark under an entry's code: how many other entries its submitter has
 * and their states, opening the list of them. It names what is shared and
 * calls it no mistake, as a school or an office may share one address. ''
 * for an entry with no other.
 *
 * @param array|null $repeat one of pg_application_repeats()
 * @return string
 */
function pg_application_repeat_html($repeat)
{
    if (!$repeat) {
        return '';
    }

    $vars = array($repeat['count']);

    switch ($repeat['by']) {
        case 'address':
            $label = lang(array('string' => 'Same address: {var:1} more', 'vars' => $vars));
            $title = lang('Other applications with the same address');
            break;
        case 'account':
            $label = lang(array('string' => 'Same account: {var:1} more', 'vars' => $vars));
            $title = lang('Other applications with the same account');
            break;
        case 'contact':
            $label = lang(array('string' => 'Same contact: {var:1} more', 'vars' => $vars));
            $title = lang('Other applications with the same contact');
            break;
        default:
            $label = lang(array('string' => 'Same applicant details: {var:1} more', 'vars' => $vars));
            $title = lang('Other applications with the same address, account or contact');
    }

    $summary = array();

    foreach ($repeat['states'] as $decision => $number) {
        $summary[] = pg_application_repeat_state($decision)[0] . ': ' . $number;
    }

    $items = '';

    foreach ($repeat['others'] as $other) {
        list($word, $tone) = pg_application_repeat_state($other['decision']);
        $items .= '<li><a class="menu-item d-flex align-items-center gap-3" href="edit_submitted_form.php?id=' . (int) $other['form_id'] . '">'
            . '<span class="flex-grow-1">' . h(pg_application_repeat_code($other)) . '</span><span class="pg-pill ' . $tone . '">' . h($word) . '</span></a></li>';
    }

    $left = $repeat['count'] - count($repeat['others']);

    return '<div class="mt-1"><span class="pg-menu-wrap"><button type="button" class="pg-button pg-button-quiet pg-button-sm text-nowrap" data-bs-toggle="menu" data-bs-container="body" aria-expanded="false">'
        . '<i class="bi bi-files" aria-hidden="true"></i>' . h($label) . '</button>'
        . '<ul class="menu"><li><h6 class="menu-header">' . h($title) . '</h6></li>' . $items
        . (($left > 0) ? '<li class="pg-text-meta px-4 py-2">' . h(lang(array('string' => 'and {var:1} more', 'vars' => array($left)))) . '</li>' : '')
        . '</ul></span><div class="pg-text-meta">' . h(implode(' · ', $summary)) . '</div></div>';
}

/**
 * The addresses that would have both an acceptance and a refusal once the
 * given entries' e-mails go: an e-mail already sent counts, but at least one
 * of the address must go now. Pure.
 *
 * @param array $rows  pg_application_repeat_rows()
 * @param array $going ids of the entries whose e-mail goes
 * @return array address => list of its accepted and rejected rows
 */
function pg_application_mail_conflicts(array $rows, array $going)
{
    $going = array_flip($going);
    $addresses = array();

    foreach ($rows as $row) {
        $goes = isset($going[$row['id']]);

        if (!in_array($row['decision'], array(1, 2), true) || (!$goes && ($row['mailed_at'] < 1))) {
            continue;
        }

        // Where the e-mail goes, a staff member's own address included.
        $address = pg_application_repeat_address($row['email']);

        if ($address === '') {
            continue;
        }

        $addresses[$address]['rows'][] = $row;
        $addresses[$address]['decisions'][$row['decision']] = true;
        $addresses[$address]['goes'] = $goes || !empty($addresses[$address]['goes']);
    }

    $conflicts = array();

    foreach ($addresses as $address => $found) {
        if ($found['goes'] && (count($found['decisions']) === 2)) {
            $conflicts[$address] = $found['rows'];
        }
    }

    return $conflicts;
}

/**
 * The send drawer's notice of those addresses, with their entries; '' when
 * there is none. It stops nothing.
 *
 * @param array $rows     pg_application_repeat_rows()
 * @param array $sendable pg_application_mail_sendable_rows()
 * @return string
 */
function pg_application_mail_conflict_html(array $rows, array $sendable)
{
    $conflicts = pg_application_mail_conflicts($rows, array_map('intval', array_column($sendable, 'id')));

    if (!$conflicts) {
        return '';
    }

    $lines = '';

    foreach (array_slice($conflicts, 0, PG_APPLICATION_REPEATS_SHOWN, true) as $address => $found) {
        $links = array();

        foreach (array_slice($found, 0, PG_APPLICATION_REPEATS_SHOWN) as $row) {
            $links[] = '<a href="edit_submitted_form.php?id=' . (int) $row['form_id'] . '">' . h(pg_application_repeat_code($row)) . '</a> '
                . h(pg_application_repeat_state($row['decision'])[0]) . (($row['mailed_at'] > 0) ? ' (' . h(lang('E-mail sent')) . ')' : '');
        }

        $left = count($found) - count($links);
        $lines .= '<li class="text-break">' . h($address) . ': ' . implode(', ', $links)
            . (($left > 0) ? ' ' . h(lang(array('string' => 'and {var:1} more', 'vars' => array($left)))) : '') . '</li>';
    }

    $left = count($conflicts) - PG_APPLICATION_REPEATS_SHOWN;

    return '<div class="alert theme-warning small py-3 mb-6"><div><strong>'
        . h(lang(array('string' => 'Addresses that get both an acceptance and a refusal: {var:1}', 'vars' => array(count($conflicts))))) . '</strong>'
        . '<ul class="mb-2 ps-5">' . $lines . (($left > 0) ? '<li>' . h(lang(array('string' => 'and {var:1} more', 'vars' => array($left)))) . '</li>' : '') . '</ul>'
        . h(lang('An address may be shared by several people. You can still send the e-mails.')) . '</div></div>';
}

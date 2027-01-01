<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Personal data: everything the site keeps about one person, in one pack.
 *
 * A person is looked up by an e-mail address, a user or a contact, and taken
 * together with the records the site itself ties to them: the contact a user
 * names (user.user_contact), the users that name a contact, and the
 * addresses of all of them. Nothing further is followed, so a shared company
 * address does not pull in a second person through a record of theirs.
 *
 * The pack is read section by section (pg_privacy_export_sections()), each a
 * list of rows as they are stored, with secrets masked by the audit trail's
 * rule (pg_audit_secret_key()), stored IP numbers written as addresses and
 * bearer codes (gift card codes, push endpoints) cut to what identifies them.
 * ERP documents and Workspace channels are listed by reference only; a
 * support request comes with its mails in and out, never the team's notes.
 * privacy_export.php hands it out as JSON, the full record, or as a PDF
 * summary to send to the person; every download is an audit_log line.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_line_title.php');

/**
 * The sections of a pack, in the order they are written, with their names.
 *
 * @return array  key => label
 */
function pg_privacy_export_sections()
{
    return array(
        'user'               => lang('User account'),
        'sessions'           => lang('Sign-in sessions'),
        'two_step'           => lang('Two-step verification'),
        'identities'         => lang('Connected sign-in accounts'),
        'passkeys'           => lang('Passkeys'),
        'email_confirmations' => lang('Requests waiting for the link of their e-mail'),
        'push_subscriptions' => lang('Device notifications'),
        'site_push'          => lang('Site notifications'),
        'contact'            => lang('Contact'),
        'contact_groups'     => lang('Contact groups'),
        'tax_exemptions'     => lang('Tax exemption certificates'),
        'address_book'       => lang('Address book'),
        'orders'             => lang('Orders'),
        'order_items'        => lang('Order items'),
        'ship_tos'           => lang('Shipping addresses'),
        'order_documents'    => lang('Accepted documents'),
        'returns'            => lang('Returns'),
        'withdrawals'        => lang('Withdrawal statements'),
        'refunds'            => lang('Refunds'),
        'order_proofs'       => lang('Proofs of order lines'),
        'gift_cards'         => lang('Gift cards'),
        'subscriptions'      => lang('Subscriptions'),
        'private_access'     => lang('Private Content Access'),
        'event_tickets'      => lang('Event tickets'),
        'cart_quotes'        => lang('Cart quotes'),
        'form_submissions'   => lang('Form submissions'),
        'signatures'         => lang('Signatures'),
        'applications'       => (lang(array('string' => 'Applications (to a programme)', 'if_known' => true)) ?? lang('Applications')),
        'comments'           => lang('Comments and reviews'),
        'comment_likes'      => lang('Comment likes'),
        'record_likes'       => lang('Record likes'),
        'fediverse'          => lang('Fediverse follow, likes and boosts'),
        'prototype_reviews'  => lang('Prototype approvals'),
        'watchers'           => lang('Watched items'),
        'wishlist'           => lang('Favourites'),
        'stock_notify'       => lang('Back-in-stock requests'),
        'customer_rhythm'    => lang('Order rhythm'),
        'bookings'           => lang('Appointment bookings'),
        'feedback'           => lang('Satisfaction surveys'),
        'volunteers'         => lang('Volunteering'),
        'volunteer_documents' => lang('Volunteer documents'),
        'volunteer_hours'    => lang('Volunteer shifts and hours'),
        'queue'              => lang('Queue numbers'),
        'courses'            => lang('Course progress'),
        'journey_visits'     => lang('Visits tied to the contact'),
        'journey'            => lang('Journey'),
        'interest_score'     => lang('Interest score'),
        'journey_browsers'   => lang('Browsers tied to the contact'),
        'campaigns'          => lang('E-mail campaigns'),
        'consents'           => lang('Consents'),
        'ad_conversions'     => lang('Ad service events'),
        'mail'               => lang('E-mail messages'),
        'mail_bounces'       => lang('E-mail bounces and complaints'),
        'sms'                => lang('Text messages'),
        'whatsapp'           => lang('WhatsApp messages'),
        'whatsapp_received'  => lang('WhatsApp messages received'),
        'chats'              => lang('Site chat'),
        'support_requests'   => lang('Support requests'),
        'conversations'      => lang('E-mail, SMS and WhatsApp conversations'),
        'erp_accounts'       => lang('Current accounts'),
        'erp_documents'      => lang('Accounting documents'),
        'document_mails'     => lang('E-mails sent with accounting documents'),
        'workspace'          => lang('Workspace'),
        'privacy_requests'   => lang('Privacy requests'),
    );
}

/**
 * The statement reading a person's subscriptions: by their accounts or by
 * their orders, named columns without the stored card's reference. Pure.
 *
 * @param int[] $user_ids
 * @param int[] $order_ids
 * @return string  '' when there is nothing to look for
 */
function pg_privacy_export_subscriptions_sql(array $user_ids, array $order_ids)
{
    $where = _pg_privacy_export_any(array(
        _pg_privacy_export_in('user_id', array_map('intval', $user_ids)),
        _pg_privacy_export_in('order_id', array_map('intval', $order_ids)),
    ));

    if ($where === '') {
        return '';
    }

    return "SELECT id, user_id, product_id, order_id, order_item_id, driver, status, period, amount, currency,
            next_charge_at, retry_count, card_last4, created_at, updated_at, cancelled_at, ended_at"
            . (pg_schema_has('subscriptions', 'address_book_id') ? ', address_book_id' : '')
            . (pg_schema_has('subscriptions', 'line_answers') ? ', quantity, line_answers' : '') . "
        FROM subscriptions WHERE " . $where . " ORDER BY id";
}

/**
 * The statement reading the private folders a person's accounts may open.
 * Pure.
 *
 * @param int[] $user_ids
 * @return string  '' when there is no account
 */
function pg_privacy_export_access_sql(array $user_ids)
{
    $where = _pg_privacy_export_in('aclfolder_user', array_map('intval', $user_ids));

    return ($where === '') ? '' : "SELECT aclfolder.aclfolder_user AS user_id, aclfolder.aclfolder_folder AS folder_id, folder.folder_name,
            aclfolder.aclfolder_rights AS access, aclfolder.expiration_date AS last_day
        FROM aclfolder INNER JOIN folder ON folder.folder_id = aclfolder.aclfolder_folder
        WHERE " . $where . " AND (aclfolder.aclfolder_rights > 0) ORDER BY folder.folder_name, aclfolder.aclfolder_folder, aclfolder.aclfolder_user";
}

/**
 * Those rows as the file writes them: the right in a word, and an empty last
 * day for access that does not end. Pure.
 *
 * @param array $rows
 * @return array
 */
function pg_privacy_export_access_rows(array $rows)
{
    $rights = array(1 => 'view', 2 => 'edit');

    foreach ($rows as $index => $row) {
        $rows[$index]['access'] = $rights[(int) $row['access']] ?? (string) $row['access'];
        $rows[$index]['last_day'] = (strncmp((string) $row['last_day'], '0000', 4) === 0) ? '' : (string) $row['last_day'];
    }

    return $rows;
}

/**
 * The most rows one section holds. A section that has more is cut there and
 * marked truncated, so one very large customer cannot exhaust the request.
 *
 * @return int
 */
function pg_privacy_export_row_limit()
{
    return 5000;
}

/**
 * The person as asked for: the address in its one form and the ids, each
 * list without duplicates. Anything that is not an address or an id is
 * dropped. A Fediverse account address (fediverse) finds the comments that
 * account sent from Mastodon and the like (comments.remote_actor); it is
 * tied to no user or contact, so it finds nothing else.
 *
 * @param array $input  any of email, user_id, contact_id, fediverse
 * @return array  emails, user_ids, contact_ids, actors
 */
function pg_privacy_export_seed(array $input)
{
    $email = pg_privacy_normalize_email(isset($input['email']) ? $input['email'] : '');
    $actor = pg_privacy_normalize_actor(isset($input['fediverse']) ? $input['fediverse'] : '');

    return array(
        'emails'      => ($email !== '') ? array($email) : array(),
        'user_ids'    => _pg_privacy_export_ids(array(isset($input['user_id']) ? $input['user_id'] : 0)),
        'contact_ids' => _pg_privacy_export_ids(array(isset($input['contact_id']) ? $input['contact_id'] : 0)),
        'actors'      => ($actor !== '') ? array($actor) : array(),
    );
}

/**
 * A Fediverse account address as comments.remote_actor holds it: an http or
 * https address without its fragment, at most 255 characters, its host
 * lower-case as the stored rows have it. Pure.
 *
 * @param mixed $value
 * @return string '' when it is not one
 */
function pg_privacy_normalize_actor($value)
{
    $value = is_string($value) ? trim($value) : '';
    $value = preg_replace('/#.*$/s', '', $value);

    if (
        ($value === '')
        || (strlen($value) > 255)
        || !preg_match('~^https?://[^/\s?#@]+(?:[/?][^\s]*)?$~i', $value)
    ) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/activitypub.php');

    return pg_ap_address($value);
}

/**
 * A person with the users and contacts found for them added: their ids, the
 * contact each user names and the address each record holds. Addresses keep
 * the order they were met in (the one asked for first); ids are sorted.
 *
 * @param array   $person    emails, user_ids, contact_ids
 * @param array[] $users     user rows
 * @param array[] $contacts  contacts rows
 * @return array  emails, user_ids, contact_ids
 */
function pg_privacy_export_merge(array $person, array $users, array $contacts)
{
    $emails = isset($person['emails']) ? (array) $person['emails'] : array();
    $user_ids = isset($person['user_ids']) ? (array) $person['user_ids'] : array();
    $contact_ids = isset($person['contact_ids']) ? (array) $person['contact_ids'] : array();

    foreach ($users as $row) {
        if (!is_array($row)) {
            continue;
        }

        $user_ids[] = isset($row['user_id']) ? $row['user_id'] : 0;
        $contact_ids[] = isset($row['user_contact']) ? $row['user_contact'] : 0;
        $emails[] = isset($row['user_email']) ? $row['user_email'] : '';
    }

    foreach ($contacts as $row) {
        if (!is_array($row)) {
            continue;
        }

        $contact_ids[] = isset($row['id']) ? $row['id'] : 0;
        $emails[] = isset($row['email_address']) ? $row['email_address'] : '';
    }

    $unique = array();

    foreach ($emails as $email) {
        $email = pg_privacy_normalize_email($email);

        if (($email !== '') && !in_array($email, $unique, true)) {
            $unique[] = $email;
        }
    }

    return array(
        'emails'      => $unique,
        'user_ids'    => _pg_privacy_export_ids($user_ids),
        'contact_ids' => _pg_privacy_export_ids($contact_ids),
        'actors'      => isset($person['actors']) ? array_values(array_unique((array) $person['actors'])) : array(),
    );
}

/**
 * Whether a person has anything to look them up by.
 *
 * @param array $person
 * @return bool
 */
function pg_privacy_export_is_empty(array $person)
{
    return empty($person['emails']) && empty($person['user_ids']) && empty($person['contact_ids']) && empty($person['actors']);
}

/**
 * Whether an operator may export a person who has these user accounts. The
 * rule of the sessions screen and of signing in as a user: an administrator
 * may export anyone, everyone else only themselves and users of a strictly
 * lower role (Designer 1 is above Manager 2).
 *
 * @param int     $operator_role
 * @param int     $operator_id
 * @param array[] $users  user rows (user_id, user_role)
 * @return bool
 */
function pg_privacy_export_allowed($operator_role, $operator_id, array $users)
{
    $operator_role = (int) $operator_role;

    if ($operator_role === 0) {
        return true;
    }

    foreach ($users as $row) {
        if (!is_array($row) || ((int) ($row['user_id'] ?? 0) === (int) $operator_id)) {
            continue;
        }

        if ((int) ($row['user_role'] ?? 3) <= $operator_role) {
            return false;
        }
    }

    return true;
}

/**
 * A row as it goes into the pack: secrets masked by name ('***', an empty
 * value left empty), the columns named in $mask masked the same way, the
 * columns in $drop left out, and an IP number (ip_address kept as
 * INET_ATON) written as an address. Nested lists are cleaned the same way.
 *
 * @param array    $row
 * @param string[] $mask
 * @param string[] $drop
 * @return array
 */
function pg_privacy_export_clean(array $row, array $mask = array(), array $drop = array())
{
    $clean = array();

    foreach ($row as $key => $value) {
        $name = (string) $key;

        if (in_array($name, $drop, true)) {
            continue;
        }

        if (is_array($value)) {
            $clean[$key] = pg_privacy_export_clean($value, $mask, $drop);
            continue;
        }

        if (!is_int($key) && (pg_audit_secret_key($name) || in_array($name, $mask, true))) {
            $clean[$key] = (($value === null) || ($value === '')) ? $value : '***';
            continue;
        }

        if (($name === 'ip_address') && (is_int($value) || (is_string($value) && ctype_digit($value)))) {
            $number = (int) $value;
            $clean[$key] = (($number > 0) && ($number <= 4294967295)) ? long2ip($number) : '';
            continue;
        }

        $clean[$key] = $value;
    }

    return $clean;
}

/**
 * A bearer code cut to its last four characters, enough to tell it apart.
 *
 * @param mixed $code
 * @return string
 */
function pg_privacy_export_code_hint($code)
{
    $code = trim((string) $code);

    if ($code === '') {
        return '';
    }

    return '…' . ((strlen($code) > 4) ? substr($code, -4) : '');
}

/**
 * The pack: what it is, when and where it was made, who it is about, and
 * every section with its rows (all of them listed, empty ones too, so the
 * reader sees what was looked at).
 *
 * @param array $person     emails, user_ids, contact_ids
 * @param array $collected  section key => rows, truncated; and unsure_forms
 *                          (pg_privacy_unsure_forms()), named in the pack
 *                          beside its sections when there are any
 * @param array $meta       time, site, prepared_by
 * @return array
 */
function pg_privacy_export_document(array $person, array $collected, array $meta)
{
    $sections = array();

    foreach (pg_privacy_export_sections() as $key => $label) {
        $part = (isset($collected[$key]) && is_array($collected[$key])) ? $collected[$key] : array();
        $rows = array();

        foreach ((isset($part['rows']) && is_array($part['rows'])) ? $part['rows'] : array() as $row) {
            if (is_array($row)) {
                $row = pg_privacy_export_clean($row);

                // The unit of the order's stored amounts, its lines', returns'
                // and refunds' too: currency_code beside them may only be the
                // currency the visitor was shown prices in.
                if ($key === 'orders') {
                    $row['currency'] = _pg_privacy_export_order_currency($row, defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : '');
                }

                $rows[] = $row;
            }
        }

        $sections[$key] = array(
            'label'     => (string) $label,
            'count'     => count($rows),
            'truncated' => !empty($part['truncated']),
            'rows'      => $rows,
        );
    }

    $unsure = array();

    if (!empty($collected['unsure_forms'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_own_forms.php');

        foreach (pg_privacy_unsure_forms_texts($collected['unsure_forms'], 'export') as $index => $note) {
            $unsure[] = $collected['unsure_forms'][$index] + array('note' => $note);
        }
    }

    $time = isset($meta['time']) ? (int) $meta['time'] : time();
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_own_notes.php');
    $own_notes = pg_privacy_own_notes_line(isset($sections['workspace']['rows']) ? $sections['workspace']['rows'] : array());
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_export_mail.php');
    $closed = pg_privacy_export_conversations_line($sections);
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_own_memory.php');
    $own_memory = pg_privacy_own_memory_line($sections['workspace']['rows'] ?? array());
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_own_talks.php');
    $own_talks = pg_privacy_own_talks_line($sections['workspace']['rows'] ?? array());

    return array(
        'format'       => 'pinegrap-personal-data',
        'version'      => 1,
        'generated_at' => gmdate('Y-m-d\TH:i:s\Z', $time),
        'site'         => isset($meta['site']) ? (string) $meta['site'] : '',
        'prepared_by'  => isset($meta['prepared_by']) ? (string) $meta['prepared_by'] : '',
        'person'       => array(
            'emails'      => array_values(isset($person['emails']) ? (array) $person['emails'] : array()),
            'user_ids'    => _pg_privacy_export_ids(isset($person['user_ids']) ? (array) $person['user_ids'] : array()),
            'contact_ids' => _pg_privacy_export_ids(isset($person['contact_ids']) ? (array) $person['contact_ids'] : array()),
            'actors'      => array_values(isset($person['actors']) ? (array) $person['actors'] : array()),
        ),
        'sections'     => $sections,
    ) + ($unsure ? array('unsure_forms' => $unsure) : array())
        + (($own_notes !== '') ? array('own_notes' => $own_notes) : array())
        + (($own_memory !== '') ? array('own_memory' => $own_memory) : array())
        + (($own_talks !== '') ? array('own_talks' => $own_talks) : array())
        + (($closed !== '') ? array('closed_conversations' => $closed) : array());
}

/**
 * How many rows each section of a pack holds.
 *
 * @param array $document
 * @return array  key => count
 */
function pg_privacy_export_counts(array $document)
{
    $counts = array();

    foreach ((isset($document['sections']) && is_array($document['sections'])) ? $document['sections'] : array() as $key => $section) {
        $counts[$key] = isset($section['count']) ? (int) $section['count'] : 0;
    }

    return $counts;
}

/**
 * The pack as the JSON file: readable, UTF-8 as it is, an invalid byte
 * replaced rather than the whole file lost.
 *
 * @param array $document
 * @return string
 */
function pg_privacy_export_json(array $document)
{
    $flags = JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR;

    if (defined('JSON_INVALID_UTF8_SUBSTITUTE')) {
        $flags |= JSON_INVALID_UTF8_SUBSTITUTE; // phpcs:ignore PHPCompatibility.Constants.NewConstants.json_invalid_utf8_substituteFound -- guarded by defined() above
    }

    $json = json_encode($document, $flags);

    return is_string($json) ? $json . "\n" : "{}\n";
}

/**
 * The download's file name: ASCII only, after the person's first address
 * (or the first id when there is none) and the day it was made.
 *
 * @param array    $person
 * @param string   $extension  json | pdf
 * @param int|null $time
 * @return string
 */
function pg_privacy_export_filename(array $person, $extension, $time = null)
{
    $who = '';

    if (!empty($person['emails'])) {
        $who = (string) reset($person['emails']);
    } elseif (!empty($person['user_ids'])) {
        $who = 'user-' . (int) reset($person['user_ids']);
    } elseif (!empty($person['contact_ids'])) {
        $who = 'contact-' . (int) reset($person['contact_ids']);
    } elseif (!empty($person['actors'])) {
        $who = 'fediverse';
    }

    $who = strtolower(pg_address_to_ascii($who));
    $who = trim((string) preg_replace('/[^a-z0-9]+/', '-', $who), '-');
    $who = substr($who, 0, 60);
    $extension = preg_replace('/[^a-z0-9]/', '', strtolower((string) $extension));

    return 'personal-data' . (($who !== '') ? '-' . rtrim($who, '-') : '') . '-' . date('Y-m-d', ($time === null) ? time() : (int) $time) . '.' . $extension;
}

/**
 * The audit line of one download: the address it was made for as the label,
 * and in the after side the format, the person token (so the line can be
 * found by it once the address is gone), the ids and the sections that held
 * rows, and the Fediverse accounts it was found by. The key is "person", not
 * "person_token": a name ending in "token" is masked by the trail.
 *
 * @param array  $document
 * @param string $format  json | pdf
 * @return array  label, after
 */
function pg_privacy_export_audit_entry(array $document, $format)
{
    $person = isset($document['person']) ? $document['person'] : array();
    $emails = isset($person['emails']) ? (array) $person['emails'] : array();
    $user_ids = isset($person['user_ids']) ? (array) $person['user_ids'] : array();
    $contact_ids = isset($person['contact_ids']) ? (array) $person['contact_ids'] : array();
    $actors = isset($person['actors']) ? array_values((array) $person['actors']) : array();

    // A person found by a Fediverse account alone has no address or id:
    // the account names them.
    $label = $emails ? (string) reset($emails) : ($user_ids ? '#' . (int) reset($user_ids) : ($contact_ids ? '#' . (int) reset($contact_ids) : ($actors ? (string) reset($actors) : '')));

    $sections = array();

    foreach (pg_privacy_export_counts($document) as $key => $count) {
        if ($count > 0) {
            $sections[$key] = $count;
        }
    }

    return array(
        'label' => $label,
        'after' => array(
            'format'      => (string) $format,
            'person'      => $emails ? pg_privacy_person_token(reset($emails)) : '',
            'user_ids'    => implode(',', array_map('intval', $user_ids)),
            'contact_ids' => implode(',', array_map('intval', $contact_ids)),
            'actors'      => implode(' ', array_map('strval', $actors)),
            'sections'    => $sections,
        ),
    );
}

/**
 * Write the audit line of one download.
 *
 * @param array  $document
 * @param string $format
 * @return bool  whether a line was written
 */
function pg_privacy_export_log(array $document, $format)
{
    $entry = pg_privacy_export_audit_entry($document, $format);

    return pg_audit('export', 'person', 0, array(), $entry['after'], $entry['label']);
}

/**
 * The summary as HTML for the PDF: who the pack is about, how many records
 * each section holds, and the parts a person reads first (contact details,
 * accounts, addresses, orders, current consents, form submissions,
 * accounting documents). The full record is the JSON file.
 *
 * @param array $document  see pg_privacy_export_document()
 * @return string
 */
function pg_privacy_export_summary_html(array $document)
{
    $sections = isset($document['sections']) ? $document['sections'] : array();
    $rows_of = function ($key) use ($sections) {
        return (isset($sections[$key]['rows']) && is_array($sections[$key]['rows'])) ? $sections[$key]['rows'] : array();
    };

    $person = isset($document['person']) ? $document['person'] : array();

    // Names the person is known by, from the records themselves.
    $names = array();

    foreach ($rows_of('contact') as $row) {
        $names[] = trim(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? ''));
    }

    foreach ($rows_of('orders') as $row) {
        $names[] = trim(($row['billing_first_name'] ?? '') . ' ' . ($row['billing_last_name'] ?? ''));
    }

    $names = array_values(array_unique(array_filter($names, 'strlen')));

    $html = '<!DOCTYPE html><html' . pg_pdf_rtl_mirror_attr(lang(array('info' => ''))) . '><head><meta charset="utf-8"><title>' . h(lang('Personal data summary')) . '</title><style>'
        . '@page{margin:18mm 16mm}'
        . 'body{font-family:"DejaVu Sans",sans-serif;font-size:9pt;color:#222}'
        . 'h1{font-size:15pt;margin:0 0 4pt}'
        . 'h2{font-size:11pt;margin:14pt 0 4pt;border-bottom:1px solid #999;padding-bottom:2pt}'
        . 'p{margin:0 0 4pt}'
        . '.muted{color:#666}'
        . 'table{width:100%;border-collapse:collapse;margin:0 0 6pt}'
        . 'th,td{border:1px solid #ccc;padding:3pt 4pt;text-align:left;vertical-align:top}'
        . 'th{background:#f0f0f0}'
        . '.num{text-align:right;white-space:nowrap}'
        . '</style></head><body>';

    $html .= '<h1>' . h(lang('Personal data summary')) . '</h1>';
    $html .= '<p class="muted">' . h(lang(array(
        'string' => 'Prepared on {var:1} by {var:2} for {var:3}.',
        'vars'   => array(
            _pg_privacy_export_time(strtotime((string) ($document['generated_at'] ?? '')) ?: 0),
            (string) ($document['prepared_by'] ?? ''),
            (string) ($document['site'] ?? ''),
        ),
    ))) . '</p>';

    $html .= '<h2>' . h(lang('Who this is about')) . '</h2><table>';
    $html .= _pg_privacy_export_summary_line(lang('Name'), implode(', ', $names));
    $html .= _pg_privacy_export_summary_line(lang('E-mail Address'), implode(', ', isset($person['emails']) ? (array) $person['emails'] : array()));

    if (!empty($person['actors'])) {
        $html .= _pg_privacy_export_summary_line(lang('Fediverse account'), implode(', ', (array) $person['actors']));
    }

    $accounts = array();

    foreach ($rows_of('user') as $row) {
        $accounts[] = ($row['user_username'] ?? '') . ' (' . pg_user_role_name($row['user_role'] ?? 3) . ')';
    }

    $html .= _pg_privacy_export_summary_line(lang('User account'), implode(', ', $accounts));
    $html .= '</table>';

    // What the site keeps, section by section.
    $html .= '<h2>' . h(lang('What the site keeps')) . '</h2><table><tr><th>' . h(lang('Section')) . '</th><th class="num">' . h(lang('Records')) . '</th></tr>';

    foreach ($sections as $section) {
        $count = (int) ($section['count'] ?? 0);
        $html .= '<tr><td>' . h((string) ($section['label'] ?? '')) . '</td><td class="num">' . $count . (!empty($section['truncated']) ? ' +' : '') . '</td></tr>';
    }

    $html .= '</table>';

    foreach (isset($document['unsure_forms']) ? $document['unsure_forms'] : array() as $unsure) {
        $html .= '<p>' . h((string) $unsure['note']) . '</p>';
    }

    foreach (array('own_notes', 'own_memory', 'own_talks', 'closed_conversations') as $line) {
        if (!empty($document[$line])) {
            $html .= '<p class="muted">' . h((string) $document[$line]) . '</p>';
        }
    }

    if (array_filter($sections, function ($section) {
        return !empty($section['truncated']);
    })) {
        $html .= '<p class="muted">' . h(lang(array(
            'string' => 'A count marked + is cut at {var:1} records; the JSON file is cut at the same place.',
            'vars'   => array(pg_privacy_export_row_limit()),
        ))) . '</p>';
    }

    // Contact details.
    foreach ($rows_of('contact') as $row) {
        $html .= '<h2>' . h(lang('Contact')) . ' #' . (int) ($row['id'] ?? 0) . '</h2><table>';
        $html .= _pg_privacy_export_summary_line(lang('Name'), trim(($row['salutation'] ?? '') . ' ' . ($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? '')));
        $html .= _pg_privacy_export_summary_line(lang('Company'), (string) ($row['company'] ?? ''));
        $html .= _pg_privacy_export_summary_line(lang('E-mail Address'), (string) ($row['email_address'] ?? ''));
        $html .= _pg_privacy_export_summary_line(lang('Phone'), implode(', ', array_filter(array((string) ($row['mobile_phone'] ?? ''), (string) ($row['home_phone'] ?? ''), (string) ($row['business_phone'] ?? '')), 'strlen')));
        $html .= _pg_privacy_export_summary_line(lang('Home address'), _pg_privacy_export_address($row, 'home_'));
        $html .= _pg_privacy_export_summary_line(lang('Business address'), _pg_privacy_export_address($row, 'business_'));
        $html .= '</table>';
    }

    // Address book.
    $book = $rows_of('address_book');

    if ($book) {
        $html .= '<h2>' . h(lang('Address book')) . '</h2><table><tr><th>' . h(lang('Name')) . '</th><th>' . h(lang('Address')) . '</th><th>' . h(lang('Phone')) . '</th></tr>';

        foreach ($book as $row) {
            $html .= '<tr><td>' . h(trim(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? ''))) . '</td><td>' . h(_pg_privacy_export_address($row, '')) . '</td><td>' . h((string) ($row['phone_number'] ?? '')) . '</td></tr>';
        }

        $html .= '</table>';
    }

    // Orders.
    $orders = $rows_of('orders');

    if ($orders) {
        $statuses = array(
            'incomplete' => lang('Incomplete'),
            'complete'   => lang('Complete'),
            'exported'   => lang('Exported'),
            'cancelled'  => lang('Cancelled'),
            'canceled'   => lang('Cancelled'),
        );

        $html .= '<h2>' . h(lang('Orders')) . '</h2><table><tr><th>' . h(lang('Order Number')) . '</th><th>' . h(lang('Date')) . '</th><th>' . h(lang('Status')) . '</th><th class="num">' . h(lang('Total')) . '</th></tr>';

        foreach ($orders as $row) {
            $status = (string) ($row['status'] ?? '');
            $number = (string) ($row['order_number'] ?? '');

            $html .= '<tr><td>' . h(($number !== '' && $number !== '0') ? $number : '#' . (int) ($row['id'] ?? 0)) . '</td>'
                . '<td>' . h(_pg_privacy_export_time((int) ($row['order_date'] ?? 0))) . '</td>'
                . '<td>' . h(isset($statuses[$status]) ? $statuses[$status] : $status) . '</td>'
                . '<td class="num">' . h(_pg_privacy_export_money($row['total'] ?? 0, _pg_privacy_export_order_currency($row, defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : ''))) . '</td></tr>';
        }

        $html .= '</table>';
    }

    // The current answer of each consent.
    $consents = pg_consent_log_current($rows_of('consents'));

    if ($consents) {
        $html .= '<h2>' . h(lang('Consents')) . '</h2><table><tr><th>' . h(lang('Consent')) . '</th><th>' . h(lang('Answer')) . '</th><th>' . h(lang('Date')) . '</th><th>' . h(lang('Source')) . '</th></tr>';

        foreach ($consents as $key => $row) {
            $html .= '<tr><td>' . h((string) $key) . '</td>'
                . '<td>' . h(_pg_privacy_export_consent_answer((string) ($row['status'] ?? ''))) . '</td>'
                . '<td>' . h($row['days'] ?? _pg_privacy_export_time((int) ($row['created_at'] ?? 0))) . '</td>'
                . '<td>' . h((string) ($row['source'] ?? '')) . '</td></tr>';
        }

        $html .= '</table>';
    }

    // Form submissions.
    $forms = $rows_of('form_submissions');

    if ($forms) {
        $html .= '<h2>' . h(lang('Form submissions')) . '</h2><table><tr><th>' . h(lang('Form')) . '</th><th>' . h(lang('Date')) . '</th><th>' . h(lang('Reference')) . '</th></tr>';

        foreach ($forms as $row) {
            $html .= '<tr><td>' . h((string) ($row['form_name'] ?? '')) . '</td><td>' . h(_pg_privacy_export_time((int) ($row['submitted_timestamp'] ?? 0))) . '</td><td>' . h((string) ($row['reference_code'] ?? '')) . '</td></tr>';
        }

        $html .= '</table>';
    }

    $html .= pg_privacy_export_wtable_form_html($rows_of('workspace'));

    // The person's own privacy requests: what was asked and how it ended.
    // Their text and the answer are in the JSON file.
    $privacy_requests = $rows_of('privacy_requests');

    if ($privacy_requests) {
        if (!function_exists('pg_privacy_request_labels')) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_requests.php');
        }

        $request_labels = pg_privacy_request_labels();
        $request_word = function ($group, $value) use ($request_labels) {
            return isset($request_labels[$group][$value]) ? $request_labels[$group][$value] : $value;
        };

        $html .= '<h2>' . h(lang('Privacy requests')) . '</h2><table><tr><th>' . h(lang('Kind')) . '</th><th>' . h(lang('Received on')) . '</th><th>' . h(lang('Status')) . '</th><th>' . h(lang('Result')) . '</th></tr>';

        foreach ($privacy_requests as $row) {
            $html .= '<tr><td>' . h($request_word('kinds', (string) ($row['kind'] ?? ''))) . '</td>'
                . '<td>' . h(_pg_privacy_export_time((int) ($row['received_at'] ?? 0))) . '</td>'
                . '<td>' . h($request_word('statuses', (string) ($row['status'] ?? ''))) . '</td>'
                . '<td>' . h($request_word('results', (string) ($row['result'] ?? ''))) . '</td></tr>';
        }

        $html .= '</table>';
    }

    // Accounting documents, by reference.
    $documents = $rows_of('erp_documents');

    if ($documents) {
        $kinds = array(
            'invoice' => lang('Invoice'), 'quote' => lang('Sales quote'), 'waybill' => lang('Delivery Note'),
            'collection' => lang('Receipt'), 'payment' => lang('Payment'), 'cancel' => lang('Cancellation'),
            'cheque' => lang('Cheque'), 'note' => lang('Promissory note'),
        );

        $html .= '<h2>' . h(lang('Accounting documents')) . '</h2><table><tr><th>' . h(lang('Type')) . '</th><th>' . h(lang('Document number')) . '</th><th>' . h(lang('Date')) . '</th><th class="num">' . h(lang('Total')) . '</th></tr>';

        foreach ($documents as $row) {
            $kind = (string) ($row['document'] ?? '');
            $kind = (($kind === 'collection') && ((int) ($row['held_deposit'] ?? 0) === 1)) ? lang('Held deposit') : ($kinds[$kind] ?? $kind);

            $html .= '<tr><td>' . h($kind) . '</td>'
                . '<td>' . h((string) ($row['full_number'] ?? '')) . '</td>'
                . '<td>' . h((string) ($row['issue_date'] ?? '')) . '</td>'
                . '<td class="num">' . (isset($row['grand_total']) ? h(_pg_privacy_export_money($row['grand_total'], (string) ($row['currency'] ?? ''))) : '') . '</td></tr>';
        }

        $html .= '</table>';
    }

    $html .= '<p class="muted" style="margin-top:12pt">' . h(lang('This summary lists what the site keeps about the person. The complete record is the JSON file prepared with it.')) . '</p>';

    return $html . '</body></html>';
}

/**
 * The summary as PDF bytes, rendered as the ERP renders its documents:
 * remote fetching and embedded PHP off, rooted at the software directory,
 * font caches under data/cache (see erp_invoice_pdf()). An emoji is left out
 * (pg_pdf_drawable_text()): the PDF would show empty boxes in its place.
 *
 * @param string       $html
 * @param string|array $paper a dompdf paper name, or array(0, 0, width, height) in points
 * @return string|false  false when the library is not installed
 */
function pg_privacy_export_pdf($html, $paper = 'A4')
{
    $autoload = PG_FUNCTIONS_DIR . '/includes/dompdf/autoload.inc.php';

    if (!is_file($autoload)) {
        return false;
    }

    // The vendored autoloader checks the same include gate as the API entry.
    if (!defined('PG_API_ENTRY')) {
        define('PG_API_ENTRY', true);
    }

    require_once($autoload);

    if (!class_exists('\Dompdf\Dompdf')) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/pdf_options.php');

    $dompdf = new \Dompdf\Dompdf(pg_pdf_options($html, $hold));
    pg_pdf_rtl_prepare($dompdf, $html);
    $dompdf->loadHtml(pg_pdf_drawable_text($html), 'UTF-8');
    $dompdf->setPaper($paper, 'portrait');
    $dompdf->render();

    return $dompdf->output();
}

/**
 * Find a person: the users and contacts named or found by address, and the
 * records tied to them (a user's contact, the users of those contacts).
 *
 * @param array $input  any of email, user_id, contact_id, and who is meant
 *                      when several people share the address: people (ticked
 *                      keys), address_only, number_only, former_only
 * @return array  person (emails, user_ids, contact_ids), users and contacts
 *                (rows keyed by id); with a shared address also people,
 *                choose and meant (pg_privacy_people_narrow()); with a shared
 *                number also number (pg_privacy_people_with_numbers()); with
 *                records of a contact deleted before also old
 *                (pg_privacy_old_records()), those of a merged one among them
 *                (pg_privacy_merged_rows()); merged_found, whether a merge led
 *                to records; with an address or number they had before also
 *                former (pg_privacy_former_sort())
 */
function pg_privacy_export_find(array $input)
{
    $person = pg_privacy_export_seed($input);
    $found = array('person' => $person, 'users' => array(), 'contacts' => array());

    if (pg_privacy_export_is_empty($person)) {
        return $found;
    }

    $users = _pg_privacy_export_users(_pg_privacy_export_any(array(
        _pg_privacy_export_in('user_id', $person['user_ids']),
        _pg_privacy_export_in('user_email', $person['emails']),
        _pg_privacy_export_in('user_contact', $person['contact_ids']),
    )));

    $person = pg_privacy_export_merge($person, $users, array());

    $contacts = array();
    $where = _pg_privacy_export_any(array(
        _pg_privacy_export_in('id', $person['contact_ids']),
        _pg_privacy_export_in('email_address', $person['emails']),
    ));

    if ($where !== '') {
        foreach (db_items("SELECT * FROM contacts WHERE " . $where . " ORDER BY id LIMIT 500") as $row) {
            $contacts[(int) $row['id']] = $row;
        }
    }

    $person = pg_privacy_export_merge($person, array(), $contacts);

    // The users of contacts found by address.
    $users += _pg_privacy_export_users(_pg_privacy_export_in('user_contact', $person['contact_ids']));
    ksort($users);

    $found = array(
        'person'   => pg_privacy_export_merge($person, $users, array()),
        'users'    => $users,
        'contacts' => $contacts,
    );

    // Everybody who has one of the addresses, also when the person was opened
    // by id: with different names among them, or once an erasure has found
    // the address shared, staff tick who is meant. A shared phone number is
    // asked about by itself.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_people.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_numbers.php');
    // The contacts that had the address and were deleted before: their names
    // count with the others', their records are found by their old numbers.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_old_numbers.php');
    // So are those of a contact it was merged into, which may carry another
    // name.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_merged.php');
    pg_privacy_address_left(null, array(), true);
    pg_privacy_address_left_by(null, true);
    $merges = pg_privacy_merged_add($found);
    $found = array_intersect_key($merges, $found) + array('merged_found' => $merges['merged_found']);
    $contacts = $found['contacts'] + array_column(array_filter(array_column($merges['merged'], 'row')), null, 'id');
    $users = $found['users'];
    // The addresses they had before somebody changed them: one that another
    // person has today is a shared one.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_former.php');
    $trail = pg_privacy_former_trail($found, $merges['lines']);
    $had = pg_privacy_former_had($found, $merges['lines'], $trail);
    $given = $had['emails'] ? pg_privacy_former_given($had['emails'], $found) : array();
    $found['person']['emails'] = array_merge($found['person']['emails'], array_map('strval', array_keys($given)));
    $where = _pg_privacy_export_in('email_address', $found['person']['emails']);

    foreach (($where !== '') ? (array) db_items("SELECT * FROM contacts WHERE " . $where . " ORDER BY id LIMIT 500") : array() as $row) {
        $contacts[(int) $row['id']] = $row;
    }

    // A number they have now may have been somebody else's before.
    $live = array_intersect($found['person']['contact_ids'], array_keys($contacts));
    $held = pg_privacy_held_numbers($found['person']['contact_ids'], $live);
    $plain = array_diff($found['person']['contact_ids'], $live, array_keys($held));
    $lines = array_values(array_filter($merges['lines'], function ($line) use ($plain) {
        return !in_array($line['contact_id'], $plain, true);
    }));
    // So does a name on a record of the address that no contact and no account
    // holds: whoever had the address before may have left it.
    $names = pg_privacy_merged_names(pg_privacy_address_names($found['person']['emails']), $merges['merged']);
    $named = array_values($contacts);
    // And a record of the address tied to somebody with another address now.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_tied_records.php');
    $signs = pg_privacy_address_signs($found['person']['emails'], array('contact_ids' => array_map('intval', array_keys($contacts)), 'user_ids' => array_map('intval', array_keys($users)))
        + pg_privacy_whose(array('contacts' => $contacts) + array_diff_key($found, array('meant' => 1))));

    foreach ($signs as $name => $sign) {
        $names[$name] = array('name' => $names[$name]['name'] ?? $sign['name'], 'emails' => array_values(array_unique(array_merge($names[$name]['emails'] ?? array(), $sign['emails']))), 'counts' => true, 'tied' => true);
    }

    foreach ($names as $one) {
        $named[] = array('first_name' => $one['counts'] ? $one['name'] : '');
    }

    $kept = pg_privacy_merged_kept(pg_privacy_old_kept($lines, $named, pg_privacy_address_kept($found['person']['emails'])), $merges['merged']);
    $kept = pg_privacy_former_kept($kept, $given);
    $with_former = function (array $found) use ($input, $names, $merges, $trail) {
        $ticked = !empty($input['former_only']);

        return pg_privacy_former_with_numbers(pg_privacy_people_with_numbers(pg_privacy_former_add($found, $merges['lines'], $trail, $ticked), $input, $names), $merges['lines'], $trail, $ticked);
    };

    if (($kept === null) && !$signs && !pg_privacy_people_shared($named)) {
        return $with_former(pg_privacy_old_add($found, $lines, $held));
    }

    $users += _pg_privacy_export_users(_pg_privacy_export_any(array(
        _pg_privacy_export_in('user_contact', array_keys($contacts)),
        _pg_privacy_export_in('user_email', $found['person']['emails']),
    )));

    $seed = pg_privacy_export_seed($input);
    $led = array('merged_found' => $found['merged_found']);
    $found = pg_privacy_people_narrow(array('person' => $found['person'], 'users' => $users, 'contacts' => $contacts, 'merged' => $merges['merged']), $seed, $input, $kept, $names) + $led;
    $found = pg_privacy_merged_emails($found, $merges['merged_emails']);
    $found = pg_privacy_former_shared($found, $given, $merges['lines'], $trail, array('contacts' => $contacts, 'users' => $users, 'names' => $names));
    $found = pg_privacy_merged_rows(pg_privacy_old_add($found, $lines, $held), $merges['merged'], $held);

    return $with_former($found);
}

/**
 * The query of the order lines, as they are stored. A line whose access waits
 * for its order's payment has a mark in access_from, not a day: null is
 * written for it. The second column of that name replaces the first in the row.
 *
 * @param string $where  condition on order_items
 * @param bool   $access the column access_from is there
 * @return string
 */
function _pg_privacy_export_order_items_sql($where, $access)
{
    return "SELECT order_items.*"
        . ($access ? ", CASE WHEN " . pg_order_paid_access_waits_sql() . " THEN NULL ELSE order_items.access_from END AS access_from" : '') . "
        FROM order_items WHERE " . $where . " ORDER BY order_id, id";
}

/**
 * Read every section of a person's pack.
 *
 * @param array  $found        see pg_privacy_export_find()
 * @param int    $operator_id  who runs the export, 0 for none
 * @param string $sent_to      see pg_privacy_export_build()
 * @return array  section key => rows, truncated
 */
function pg_privacy_export_collect(array $found, $operator_id = 0, $sent_to = '')
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_erase_state.php');

    $person = $found['person'];
    $users = array_values($found['users']);
    $contacts = array_values($found['contacts']);
    $user_ids = $person['user_ids'];
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_old_numbers.php');
    $contact_ids = pg_privacy_scope_plain_contacts(array('contact_ids' => $person['contact_ids']) + pg_privacy_old_scope($found));
    $emails = $person['emails'];
    $limit = pg_privacy_export_row_limit();
    // Who is meant: a record found by an address, a number or a key of one
    // goes through it.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_people.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_tied_records.php');
    $meant = pg_privacy_whose($found);
    // The rows tied to the person's contacts, or to the number of one that
    // was deleted before.
    $old = $found['old']['rows'] ?? array();
    $by_contact = function ($table, $alias = '') use ($contact_ids, $old) {
        return pg_privacy_contact_rows_where($table, $contact_ids, $old, $alias);
    };
    $needs_contact = function ($table) use ($by_contact) {
        return ($by_contact($table) !== '') ? array(1) : array();
    };

    $sections = array(
        'user'    => array('rows' => $users, 'truncated' => false),
        'contact' => array('rows' => $contacts, 'truncated' => false),
    );

    // Sign-in.
    if (pg_schema_has('auth_tokens', 'user_id')) {
        $sections['sessions'] = _pg_privacy_export_select("SELECT * FROM auth_tokens WHERE " . _pg_privacy_export_in('user_id', $user_ids) . " ORDER BY created_at DESC", $user_ids);
    }

    if (pg_schema_has('user_mfa', 'user_id')) {
        $sections['two_step'] = _pg_privacy_export_select("SELECT * FROM user_mfa WHERE " . _pg_privacy_export_in('user_id', $user_ids) . " ORDER BY user_id", $user_ids);

        if ($sections['two_step']['rows'] && pg_schema_has('user_mfa_recovery', 'used_at')) {
            $codes = array();

            foreach (db_items("SELECT user_id, SUM(used_at = 0) AS unused, SUM(used_at > 0) AS used FROM user_mfa_recovery WHERE " . _pg_privacy_export_in('user_id', $user_ids) . " GROUP BY user_id") as $row) {
                $codes[(int) $row['user_id']] = $row;
            }

            foreach ($sections['two_step']['rows'] as $index => $row) {
                $code = isset($codes[(int) $row['user_id']]) ? $codes[(int) $row['user_id']] : array('unused' => 0, 'used' => 0);
                $sections['two_step']['rows'][$index]['recovery_codes_unused'] = (int) $code['unused'];
                $sections['two_step']['rows'][$index]['recovery_codes_used'] = (int) $code['used'];
            }
        }
    }

    if (pg_schema_has('user_identities', 'user_id')) {
        $sections['identities'] = _pg_privacy_export_select("SELECT * FROM user_identities WHERE " . _pg_privacy_export_in('user_id', $user_ids) . " ORDER BY id", $user_ids);
    }

    // What the person named each passkey and when it was used; the credential
    // itself (its id, public key, user handle, counter) is the site's key
    // material, not the person's data, and is not read.
    if (pg_schema_has('user_passkeys', 'user_id')) {
        $sections['passkeys'] = _pg_privacy_export_select("SELECT id, user_id, name, aaguid, transports, backup_eligible, backup_state, created_at, last_used_at FROM user_passkeys WHERE " . _pg_privacy_export_in('user_id', $user_ids) . " ORDER BY id", $user_ids);
    }

    if (pg_schema_has('push_subscriptions', 'user_id')) {
        $sections['push_subscriptions'] = _pg_privacy_export_select("SELECT * FROM push_subscriptions WHERE " . _pg_privacy_export_in('user_id', $user_ids) . " ORDER BY id", $user_ids, array('endpoint', 'p256dh', 'auth'), array('endpoint_hash'));
    }

    // The site's news by browser notification, signed in (includes/fn/site_push.php).
    if (pg_schema_has('site_push_subscription', 'user_id')) {
        $sections['site_push'] = _pg_privacy_export_select("SELECT id, user_id, service, language, created_at, last_seen_at FROM site_push_subscription WHERE " . _pg_privacy_export_in('user_id', $user_ids) . " ORDER BY id", $user_ids);
    }

    // Contact groups, with the opt-in of each.
    $sections['contact_groups'] = _pg_privacy_export_select(
        "SELECT x.contact_id, x.contact_group_id, g.name AS contact_group_name, o.opt_in
        FROM contacts_contact_groups_xref AS x
        LEFT JOIN contact_groups AS g ON g.id = x.contact_group_id
        LEFT JOIN opt_in AS o ON (o.contact_id = x.contact_id) AND (o.contact_group_id = x.contact_group_id)
        WHERE " . _pg_privacy_export_in('x.contact_id', $person['contact_ids']) . "
        ORDER BY x.contact_id, x.contact_group_id",
        $person['contact_ids']
    );

    if (pg_schema_has('contact_tax_exemptions', 'contact_id')) {
        $sections['tax_exemptions'] = _pg_privacy_export_select("SELECT id, contact_id, country, state, certificate_number, valid_until, note, created_at FROM contact_tax_exemptions WHERE " . $by_contact('contact_tax_exemptions') . " ORDER BY contact_id, id", $needs_contact('contact_tax_exemptions'));
    }

    $sections['address_book'] = _pg_privacy_export_select("SELECT * FROM address_book WHERE " . _pg_privacy_export_in('user', $user_ids) . " ORDER BY id", $user_ids);

    // Orders, carts and the lines saved for later included, and what hangs off them.
    $order_where = pg_privacy_export_orders_where($user_ids, $contact_ids, $emails, pg_schema_has('orders', 'type'), $meant);
    $order_where = _pg_privacy_export_any(array($order_where, _pg_privacy_export_in('id', $old['orders'] ?? array())));

    $sections['orders'] = _pg_privacy_export_select("SELECT * FROM orders WHERE " . $order_where . " ORDER BY id", ($order_where !== '') ? array(1) : array());
    $order_ids = _pg_privacy_export_column($sections['orders']['rows'], 'id');

    if ($order_ids) {
        // A product form's answers belong to the order line they were given
        // for; one about a product inside a bundle names that product.
        $answers = array();
        $part = pg_schema_has('form_data', 'part_product_id') ? ', part_product_id' : '';

        foreach (db_items("SELECT order_id, order_item_id, ship_to_id, quantity_number, form_field_id, name, data, type, file_id" . $part . " FROM form_data WHERE " . _pg_privacy_export_in('order_id', $order_ids) . " ORDER BY order_id, id LIMIT " . ($limit * 20)) as $row) {
            if (empty($row['part_product_id'])) {
                unset($row['part_product_id']);
            }

            $answers[(int) $row['order_id']][] = $row;
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/base_move_in_flight.php');

        foreach ($sections['orders']['rows'] as $index => $row) {
            // The acceptance as the person gave it, without the store's own
            // note of the exchange rate.
            if (isset($row['legal_acceptance'])) {
                $sections['orders']['rows'][$index]['legal_acceptance'] = pg_base_move_sealed_strip($row['legal_acceptance']);
            }

            if (isset($answers[(int) $row['id']])) {
                $sections['orders']['rows'][$index]['form_answers'] = $answers[(int) $row['id']];
            }
        }
    }

    $sections['order_items'] = _pg_privacy_export_select(_pg_privacy_export_order_items_sql(_pg_privacy_export_in('order_id', $order_ids), pg_schema_has('order_items', 'access_from')), $order_ids);

    // What a gift card line says: who it is from, its message and where it
    // goes, also before a card is issued from it.
    if ($sections['order_items']['rows'] && pg_schema_has('order_item_gift_cards', 'order_id')) {
        $gifts = array();

        foreach (db_items("SELECT id, order_item_id, quantity_number, from_name, recipient_email_address, message, delivery_date FROM order_item_gift_cards WHERE " . _pg_privacy_export_in('order_id', $order_ids) . " ORDER BY order_item_id, quantity_number, id LIMIT " . ($limit * 20)) as $row) {
            $gifts[(int) $row['order_item_id']][] = $row;
        }

        foreach ($sections['order_items']['rows'] as $index => $row) {
            if (isset($gifts[(int) $row['id']])) {
                $sections['order_items']['rows'][$index]['gift_cards'] = $gifts[(int) $row['id']];
            }
        }
    }

    $sections['ship_tos'] = _pg_privacy_export_select("SELECT * FROM ship_tos WHERE " . _pg_privacy_export_in('order_id', $order_ids) . " ORDER BY order_id, id", $order_ids);

    if (pg_schema_has('order_documents', 'order_id')) {
        $sections['order_documents'] = _pg_privacy_export_select("SELECT * FROM order_documents WHERE " . _pg_privacy_export_in('order_id', $order_ids) . " ORDER BY order_id, id", $order_ids);
    }

    if (pg_schema_has('order_returns', 'order_id')) {
        $sections['returns'] = _pg_privacy_export_select("SELECT * FROM order_returns WHERE " . _pg_privacy_export_in('order_id', $order_ids) . " ORDER BY id", $order_ids);
        $return_ids = _pg_privacy_export_column($sections['returns']['rows'], 'id');

        if ($return_ids && pg_schema_has('order_return_items', 'return_id')) {
            $lines = array();
            $parts = array();

            // What came back of each set and what the person kept of it.
            if (pg_schema_has('order_return_item_parts')) {
                foreach ((array) db_items("SELECT order_return_item_parts.* FROM order_return_item_parts INNER JOIN order_return_items ON order_return_items.id = order_return_item_parts.return_item_id WHERE " . _pg_privacy_export_in('order_return_items.return_id', $return_ids) . " ORDER BY order_return_item_parts.id") as $row) {
                    $parts[(int) $row['return_item_id']][] = $row;
                }
            }

            // Beside the numbers, what the person wrote on the pieces that
            // came back (includes/fn/return_pieces.php).
            foreach (pg_return_pieces_lines((array) db_items("SELECT * FROM order_return_items WHERE " . _pg_privacy_export_in('return_id', $return_ids) . " ORDER BY id")) as $row) {
                $row['piece_answers'] = pg_return_pieces_told($row);

                if (isset($parts[(int) $row['id']])) {
                    $row['parts'] = $parts[(int) $row['id']];
                }

                unset($row['forms'], $row['texts'], $row['pieces_held']);
                $lines[(int) $row['return_id']][] = $row;
            }

            foreach ($sections['returns']['rows'] as $index => $row) {
                $sections['returns']['rows'][$index]['items'] = isset($lines[(int) $row['id']]) ? $lines[(int) $row['id']] : array();
            }
        }
    }

    // The statements of withdrawal from the person's orders, and those the
    // person made for somebody else's, as the erasure finds them.
    if (pg_schema_has('order_withdrawals') && pg_schema_has('order_withdrawal_items')) {
        $withdrawal_where = _pg_privacy_export_any(array(
            _pg_privacy_export_in('order_id', $order_ids),
            _pg_privacy_export_in('user_id', $user_ids),
            pg_privacy_address_where('order_withdrawals', 'email', $emails, $meant),
        ));
        $sections['withdrawals'] = _pg_privacy_export_select("SELECT * FROM order_withdrawals WHERE " . $withdrawal_where . " ORDER BY id", ($withdrawal_where !== '') ? array(1) : array());
        $statement_ids = _pg_privacy_export_column($sections['withdrawals']['rows'], 'id');
        $stated = array();

        foreach ($statement_ids ? (array) db_items("SELECT withdrawal_id, order_item_id, quantity FROM order_withdrawal_items WHERE " . _pg_privacy_export_in('withdrawal_id', $statement_ids) . " ORDER BY id") : array() as $row) {
            $stated[(int) $row['withdrawal_id']][] = array('order_item_id' => $row['order_item_id'], 'quantity' => $row['quantity']);
        }

        foreach ($sections['withdrawals']['rows'] as $index => $row) {
            $sections['withdrawals']['rows'][$index]['items'] = $stated[(int) $row['id']] ?? array();
        }
    }

    if (pg_schema_has('order_refunds', 'order_id')) {
        $sections['refunds'] = _pg_privacy_export_select("SELECT * FROM order_refunds WHERE " . _pg_privacy_export_in('order_id', $order_ids) . " ORDER BY id", $order_ids);
    }

    // The refunds asked of the payment services, without the staff and the
    // refund's own name at the service.
    if (pg_schema_has('order_refund_attempts', 'order_id')) {
        $sections['refund_attempts'] = _pg_privacy_export_select("SELECT id, order_id, return_id, order_refund_id, created_at, settled_at, amount, payment_service, status, reference, message, source, details FROM order_refund_attempts WHERE " . _pg_privacy_export_in('order_id', $order_ids) . " ORDER BY id", $order_ids);
    }

    // The proofs of the orders' lines, without the staff who sent or approved
    // one: their names are not the person's data.
    if (pg_schema_has('order_item_proofs', 'answer_name')) {
        $sections['order_proofs'] = _pg_privacy_export_select("SELECT id, order_id, order_item_id, version, status, file_id, note, sent_at, IF(answered_at = 0, '', IF(answered_by > 0, 'staff', 'buyer')) AS answered_by, IF(answered_by > 0, '', answer_name) AS answer_name, answer_note, answered_at, reminders, reminded_at FROM order_item_proofs WHERE " . _pg_privacy_export_in('order_id', $order_ids) . " ORDER BY order_id, order_item_id, version", $order_ids);
    }

    // Gift cards bought in the person's orders or sent to them, and their
    // store credit; the code is a bearer secret, so only its end is written.
    $gift_parts = array(
        _pg_privacy_export_in('order_id', $order_ids),
        pg_privacy_address_where('gift_cards', 'recipient_email_address', $emails, $meant),
    );

    if (function_exists('pg_credit_ready') && pg_credit_ready()) {
        $gift_parts[] = _pg_privacy_export_in('user_id', $user_ids);
    }

    $gift_where = _pg_privacy_export_any($gift_parts);

    $sections['gift_cards'] = _pg_privacy_export_select("SELECT * FROM gift_cards WHERE " . $gift_where . " ORDER BY id", ($gift_where !== '') ? array(1) : array());

    foreach ($sections['gift_cards']['rows'] as $index => $row) {
        $sections['gift_cards']['rows'][$index]['code'] = pg_privacy_export_code_hint($row['code'] ?? '');
    }

    // Subscriptions the store charges, by account or by order; the stored
    // card's reference is a payment service secret and is not read.
    $subscriptions_sql = pg_schema_has('subscriptions', 'card_last4') ? pg_privacy_export_subscriptions_sql($user_ids, $order_ids) : '';

    if ($subscriptions_sql !== '') {
        $sections['subscriptions'] = _pg_privacy_export_select($subscriptions_sql, array(1));
    }

    // The private folders their accounts may open, bought or given by staff.
    $sections['private_access'] = _pg_privacy_export_select(pg_privacy_export_access_sql($user_ids), $user_ids);
    $sections['private_access']['rows'] = pg_privacy_export_access_rows($sections['private_access']['rows']);

    // Event tickets of the person's orders: what each is for, its state and
    // check-in time. The code opens the door, so neither it nor its salt or
    // hash is read (pg_event_tickets_export_row()).
    if ($order_ids && function_exists('pg_event_tickets_ready') && pg_event_tickets_ready()) {
        $sections['event_tickets'] = _pg_privacy_export_select(
            "SELECT t.id, t.order_id, t.unit, t.calendar_event_id, t.recurrence_number, t.state, t.used_at,
                o.order_number, COALESCE(NULLIF(TRIM(" . pg_order_line_title_sql('oi', 'p') . "), ''), p.name) AS product_name
            FROM event_tickets AS t
            LEFT JOIN orders AS o ON o.id = t.order_id
            LEFT JOIN order_items AS oi ON oi.id = t.order_item_id
            LEFT JOIN products AS p ON p.id = t.product_id
            WHERE " . _pg_privacy_export_in('t.order_id', $order_ids) . "
            ORDER BY t.order_id, t.id",
            $order_ids
        );

        $events = array();
        $event_of = function ($event_id, $number) use (&$events) {
            $key = (int) $event_id . ':' . (int) $number;

            if (!isset($events[$key])) {
                $event = function_exists('get_calendar_event') ? get_calendar_event((int) $event_id, (int) $number) : false;
                $events[$key] = is_array($event) ? $event : array();
            }

            return $events[$key];
        };

        // A series ticket's entries, one per date it was checked in on.
        $check_ins = array();

        foreach (pg_event_ticket_checkins(array_column($sections['event_tickets']['rows'], 'id')) as $entry) {
            $check_ins[(int) $entry['ticket_id']][] = array(
                'event_date' => (string) ($event_of($entry['calendar_event_id'] ?? 0, $entry['recurrence_number'])['start_date_and_time'] ?? ''),
                'checked_at' => (int) $entry['checked_at'],
            );
        }

        foreach ($sections['event_tickets']['rows'] as $index => $row) {
            $event = ((int) $row['calendar_event_id'] > 0) ? $event_of($row['calendar_event_id'], $row['recurrence_number']) : array();

            $sections['event_tickets']['rows'][$index] = pg_event_tickets_export_row($row, $event, $check_ins[(int) $row['id']] ?? array());
        }
    }

    // Cart quotes made for the person, with their products; the link's token
    // is not kept, and its hint opens nothing.
    if (pg_cart_quotes_ready()) {
        $sections['cart_quotes'] = _pg_privacy_export_select("SELECT id, contact_id, valid_until, status, order_id, created_at, updated_at FROM cart_quotes WHERE " . $by_contact('cart_quotes') . " ORDER BY id", $needs_contact('cart_quotes'));
        $quote_ids = _pg_privacy_export_column($sections['cart_quotes']['rows'], 'id');

        if ($quote_ids) {
            $quote_lines = array();

            foreach (db_items("SELECT i.cart_quote_id, i.product_id, COALESCE(NULLIF(TRIM(p.short_description), ''), p.name) AS short_description, i.quantity FROM cart_quote_items AS i LEFT JOIN products AS p ON p.id = i.product_id WHERE " . _pg_privacy_export_in('i.cart_quote_id', $quote_ids) . " ORDER BY i.cart_quote_id, i.id") as $row) {
                $quote_lines[(int) $row['cart_quote_id']][] = $row;
            }

            foreach ($sections['cart_quotes']['rows'] as $index => $row) {
                $sections['cart_quotes']['rows'][$index]['items'] = isset($quote_lines[(int) $row['id']]) ? $quote_lines[(int) $row['id']] : array();
            }
        }
    }

    // Form submissions: the ones the erasure's scope finds, with every row
    // they list, as is all it finds by more than an id or an address.
    $erase_scope = pg_privacy_erase_scope($found, true);
    $form_ids = $erase_scope['form_ids'];

    $form_where = pg_privacy_export_forms_where($user_ids, $contact_ids, $form_ids, 'f.', $erase_scope['member_ids']);
    // What the account sent for somebody else is given only when they are meant.
    $another = _pg_privacy_export_in('f.id', array_values(array_diff($erase_scope['another_form_ids'], $form_ids)));
    $form_where .= (($form_where !== '') && ($another !== '')) ? ' AND NOT (' . $another . ')' : '';
    $sections['unsure_forms'] = pg_privacy_unsure_forms($erase_scope);

    $sections['form_submissions'] = _pg_privacy_export_select(
        "SELECT f.*, p.form_name
        FROM forms AS f
        LEFT JOIN custom_form_pages AS p ON p.page_id = f.page_id
        WHERE " . $form_where . "
        ORDER BY f.id",
        ($form_where !== '') ? array(1) : array()
    );

    $submission_ids = _pg_privacy_export_column($sections['form_submissions']['rows'], 'id');

    if ($submission_ids) {
        $fields = array();

        foreach (db_items("SELECT form_id, form_field_id, name, data, type, file_id FROM form_data WHERE " . _pg_privacy_export_in('form_id', $submission_ids) . " ORDER BY form_id, id LIMIT " . ($limit * 20)) as $row) {
            $fields[(int) $row['form_id']][] = $row;
        }

        foreach ($sections['form_submissions']['rows'] as $index => $row) {
            $sections['form_submissions']['rows'][$index]['fields'] = isset($fields[(int) $row['id']]) ? $fields[(int) $row['id']] : array();
        }
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_order_places.php');
    $sections['form_submissions'] = pg_privacy_export_join(array($sections['form_submissions'], pg_privacy_export_named_in($erase_scope['cell_ids']), pg_privacy_places_pack($found['order_places'] ?? array())));

    // Signatures given in a form, each with how it was given
    // (pg_privacy_export_signature_row()).
    if (pg_schema_has('form_signatures', 'user_id')) {
        $signature_where = _pg_privacy_export_any(array(
            _pg_privacy_export_in('user_id', $user_ids),
            _pg_privacy_export_in('form_id', $submission_ids),
        ));

        $sections['signatures'] = _pg_privacy_export_select("SELECT * FROM form_signatures WHERE " . $signature_where . " ORDER BY id", ($signature_where !== '') ? array(1) : array(), array(), array('stamp_token'));
        $sections['signatures']['rows'] = array_map('pg_privacy_export_signature_row', $sections['signatures']['rows']);
    }

    // Applications of the person's submissions (application review): the
    // entry's state, decision, combined score and each submitted review's
    // criterion scores. Never a reviewer or their notes (owner, poll 200):
    // the reviewers' table is not read, and a review's notes are dropped
    // by pg_application_export_review().
    if ($submission_ids && pg_schema_has('application_entries', 'form_id')) {
        $sections['applications'] = _pg_privacy_export_select(
            "SELECT e.id, e.form_id, p.name AS programme, e.category, e.round, e.eligible, e.shortlisted, e.decision, e.decided_at, e.score_raw, e.score_adjusted FROM application_entries AS e LEFT JOIN application_programs AS p ON p.id = e.program_id WHERE " . _pg_privacy_export_in('e.form_id', $submission_ids) . " ORDER BY e.id",
            $submission_ids
        );

        $entry_ids = _pg_privacy_export_column($sections['applications']['rows'], 'id');
        $given = array();

        if ($entry_ids && pg_schema_has('application_reviews', 'entry_id')) {
            foreach (db_items("SELECT entry_id, round, scores, total FROM application_reviews WHERE (status = 2) AND " . _pg_privacy_export_in('entry_id', $entry_ids) . " ORDER BY entry_id, round, id") as $row) {
                $given[(int) $row['entry_id']][] = pg_application_export_review($row);
            }
        }

        foreach ($sections['applications']['rows'] as $index => $row) {
            $sections['applications']['rows'][$index]['score_raw'] = pg_application_export_score($row['score_raw']);
            $sections['applications']['rows'][$index]['score_adjusted'] = pg_application_export_score($row['score_adjusted']);
            $sections['applications']['rows'][$index]['reviews'] = isset($given[(int) $row['id']]) ? $given[(int) $row['id']] : array();
        }
    }

    // The account's own comments, and those an account on the Fediverse sent
    // (once comments has remote_actor, 2026.11.0).
    $actors = (isset($person['actors']) && pg_schema_has('comments', 'remote_actor')) ? (array) $person['actors'] : array();
    $comment_where = _pg_privacy_export_any(array(
        _pg_privacy_export_in('created_user_id', $user_ids),
        _pg_privacy_export_in('remote_actor', $actors),
    ));

    $sections['comments'] = _pg_privacy_export_select("SELECT * FROM comments WHERE " . $comment_where . " ORDER BY id", ($comment_where !== '') ? array(1) : array());

    // A Fediverse account's follower row and its likes and boosts (once the
    // 2026.11.0 tables are there): an account may follow or react without
    // ever commenting, and the erasure removes both.
    $fediverse = pg_privacy_export_fediverse_sql(isset($person['actors']) ? (array) $person['actors'] : array());
    $fediverse_parts = array();

    if (($fediverse['followers'] !== '') && pg_schema_has('ap_followers', 'actor_id')) {
        $fediverse_parts[] = _pg_privacy_export_select($fediverse['followers'], array(1));
    }

    if (($fediverse['reactions'] !== '') && pg_schema_has('ap_reactions', 'actor_id')) {
        $fediverse_parts[] = _pg_privacy_export_select($fediverse['reactions'], array(1));
    }

    $sections['fediverse'] = pg_privacy_export_join($fediverse_parts);

    // The comments the person liked, with the page each sits on and when.
    if (pg_comment_likes_ready()) {
        $sections['comment_likes'] = _pg_privacy_export_select(
            "SELECT comment_likes.comment_id, comment_likes.user_id, comments.page_id, page.page_name, comment_likes.created_timestamp
            FROM comment_likes
            LEFT JOIN comments ON comments.id = comment_likes.comment_id
            LEFT JOIN page ON page.page_id = comments.page_id
            WHERE " . _pg_privacy_export_in('comment_likes.user_id', $user_ids) . "
            ORDER BY comment_likes.created_timestamp, comment_likes.comment_id",
            $user_ids
        );
    }

    // The records the person liked, with the form each belongs to and when.
    if (pg_record_likes_ready()) {
        $sections['record_likes'] = _pg_privacy_export_select(
            "SELECT record_likes.form_id, forms.reference_code, forms.page_id, page.page_name, record_likes.user_id, record_likes.created_timestamp
            FROM record_likes
            LEFT JOIN forms ON forms.id = record_likes.form_id
            LEFT JOIN page ON page.page_id = forms.page_id
            WHERE " . _pg_privacy_export_in('record_likes.user_id', $user_ids) . "
            ORDER BY record_likes.created_timestamp, record_likes.form_id",
            $user_ids
        );
    }

    // The prototype links naming the person as their approver, one row per
    // verdict given on them (or one for a link without any), with the
    // design's name. The link's token, hint and password are left out, and
    // so are the node fingerprints, which hold no personal data.
    $approver_where = pg_proto_approval_ready() ? pg_privacy_address_where('prototype_links', 'approver_email', $emails, $meant, 'l.') : '';

    if ($approver_where !== '') {
        $sections['prototype_reviews'] = _pg_privacy_export_select(
            "SELECT l.id AS link_id, s.style_name AS design, l.approver_name, l.approver_email, l.answer_by, l.created_at AS link_created_at, l.expires_at,
                v.page_id, v.verdict, v.author_name, v.note, v.fingerprint, v.created_at
            FROM prototype_links AS l
            LEFT JOIN prototype_verdicts AS v ON v.link_id = l.id
            LEFT JOIN style AS s ON s.style_id = l.style_id
            WHERE " . $approver_where . "
            ORDER BY l.id, v.id",
            array(1)
        );
    }

    // A sign-up, a new address or a form's record that waits for the link of
    // its e-mail, without the links.
    if (pg_schema_has('email_confirmations')) {
        $waiting_where = _pg_privacy_export_any(array(
            _pg_privacy_export_in('user_id', $user_ids),
            pg_privacy_address_where('email_confirmations', 'email', $emails, $meant),
        ));

        $sections['email_confirmations'] = _pg_privacy_export_select("SELECT id, kind, user_id, email, data, created_at, expires_at FROM email_confirmations WHERE " . $waiting_where . " ORDER BY id", ($waiting_where !== '') ? array(1) : array());
    }

    $watch_where = _pg_privacy_export_any(array(
        _pg_privacy_export_in('user_id', $user_ids),
        pg_privacy_address_where('watchers', 'email_address', $emails, $meant),
    ));

    $sections['watchers'] = _pg_privacy_export_select("SELECT * FROM watchers WHERE " . $watch_where . " ORDER BY id", ($watch_where !== '') ? array(1) : array());

    // Favourites, with the product's SKU and name. A visitor's list before
    // signing in is kept under a cookie key that names nobody; it joins the
    // account at sign-in (pg_wishlist_merge()) and is found from then on.
    if (pg_wishlist_ready()) {
        $sections['wishlist'] = _pg_privacy_export_select(
            "SELECT wishlist_items.id, wishlist_items.user_id, wishlist_items.product_id, products.name AS product_sku, products.short_description AS product_name, wishlist_items.added_at
            FROM wishlist_items
            LEFT JOIN products ON products.id = wishlist_items.product_id
            WHERE " . _pg_privacy_export_in('wishlist_items.user_id', $user_ids) . "
            ORDER BY wishlist_items.id",
            $user_ids
        );
    }

    // Requests to be told when a product is back in stock, by the address
    // typed or the account, with the product's SKU and name; an event's
    // waiting list request with the event's name and its date's start.
    if (pg_stock_notify_ready()) {
        $notify_where = _pg_privacy_export_any(array(
            _pg_privacy_export_in('stock_notify.user_id', $user_ids),
            pg_privacy_address_where('stock_notify', 'email_address', $emails, $meant, 'stock_notify.'),
        ));
        $notify_events = pg_stock_notify_event_ready();

        $sections['stock_notify'] = _pg_privacy_export_select(
            "SELECT stock_notify.*, products.name AS product_sku, products.short_description AS product_name"
            . ($notify_events ? ", calendar_events.name AS event_name" : '') . "
            FROM stock_notify
            LEFT JOIN products ON (stock_notify.product_id > 0) AND (products.id = stock_notify.product_id)"
            . ($notify_events ? "
            LEFT JOIN calendar_events ON (stock_notify.calendar_event_id > 0) AND (calendar_events.id = stock_notify.calendar_event_id)" : '') . "
            WHERE " . $notify_where . "
            ORDER BY stock_notify.id",
            ($notify_where !== '') ? array(1) : array()
        );

        if ($notify_events) {
            $sections['stock_notify']['rows'] = pg_stock_notify_export_event_dates($sections['stock_notify']['rows'], 'pg_stock_notify_event_start');
        }
    }

    // The person's order rhythm worked out by the nightly pass, by the
    // Customers Report's key of their addresses or by their contact.
    if (pg_schema_has('customer_rhythm', 'customer_key')) {
        // A rhythm is worked out over every order of an address: with a
        // shared one it is several people's.
        $rhythm_shared = !$meant['address_only'];
        $rhythm_keys = pg_privacy_customer_keys($rhythm_shared ? $meant['own'] : $emails, $person['contact_ids']);
        $rhythm_where = _pg_privacy_export_any(array(
            !empty($meant['one']) ? pg_privacy_address_where('customer_rhythm', 'customer_key', $rhythm_keys, $meant) : _pg_privacy_export_in('customer_key', $rhythm_keys),
            $rhythm_shared ? '' : $by_contact('customer_rhythm'),
        ));

        $sections['customer_rhythm'] = _pg_privacy_export_select("SELECT * FROM customer_rhythm WHERE " . $rhythm_where . " ORDER BY id", ($rhythm_where !== '') ? array(1) : array());
    }

    // Appointment bookings, by the account or the address given when
    // booking, with the service's name. The manage link's hash is left out.
    // One the account made for somebody else is that one's.
    if (pg_booking_ready()) {
        $by_account = _pg_privacy_export_in('bookings.user_id', $user_ids);

        if (($by_account !== '') && $erase_scope['other_booking_ids']) {
            $by_account = '(' . $by_account . ' AND NOT (' . _pg_privacy_export_in('bookings.id', $erase_scope['other_booking_ids']) . '))';
        }

        $booking_where = _pg_privacy_export_any(array(
            $by_account,
            pg_privacy_address_where('bookings', 'email', $emails, $meant, 'bookings.'),
            _pg_privacy_export_in('bookings.id', $erase_scope['booking_ids']),
        ));

        $sections['bookings'] = _pg_privacy_export_select(
            "SELECT bookings.*, booking_services.name AS service_name
            FROM bookings
            LEFT JOIN booking_services ON booking_services.id = bookings.service_id
            WHERE " . $booking_where . "
            ORDER BY bookings.id",
            ($booking_where !== '') ? array(1) : array(),
            array(),
            array('manage_token', 'slot_at', 'hold_until', 'lane')
        );

        // The rooms and devices a booking took, by the names its customer is
        // told; one kept from customers is not named.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_resources.php');
        $sections['bookings']['rows'] = pg_booking_rows_with_resources($sections['bookings']['rows']);
    }

    // The person's own mobile numbers, as the erasure takes them: not an
    // address book's or a shipment's, which may be a recipient's, whose
    // messages are theirs. A shared one goes by its own tick.
    $phones = pg_privacy_export_phones(array_merge($contacts, isset($sections['orders']) ? $sections['orders']['rows'] : array()));

    $number_meant = pg_privacy_number_meant($found, $phones);

    // Satisfaction survey answers, by the contact or by the hash of an
    // address or number the survey went to, with the survey's name. The
    // link's hash, the person hash and the staff following it up are left
    // out; a score is given only once answered (pg_feedback_export_row()).
    if (pg_schema_has('feedback_responses', 'person_hash')) {
        $feedback_where = _pg_privacy_export_any(array(
            $by_contact('feedback_responses', 'r.'),
            pg_privacy_feedback_where($emails, $phones, $meant, $number_meant, 'r.'),
        ));

        $sections['feedback'] = _pg_privacy_export_select(
            "SELECT r.id, s.name AS survey, s.kind, r.recipient, r.record_type, r.record_id, r.channel, r.status, r.sent_at, r.answered_at, r.score, r.band, r.comment, r.answers, r.stopped, r.outcome, r.created_at FROM feedback_responses AS r LEFT JOIN feedback_surveys AS s ON s.id = r.survey_id WHERE " . $feedback_where . " ORDER BY r.id",
            ($feedback_where !== '') ? array(1) : array()
        );
        $sections['feedback']['rows'] = array_map('pg_feedback_export_row', $sections['feedback']['rows']);
    }

    // Volunteering, by the person's contacts: each profile with its
    // programme's name, the documents (never the file, the signed link's
    // hash or who saw them) and every shift and hours row with the shift's
    // place and times.
    if (pg_schema_has('volunteers', 'contact_id')) {
        $volunteer_ids = $needs_contact('volunteers') ? _pg_privacy_export_ids(db_values("SELECT id FROM volunteers WHERE " . $by_contact('volunteers'))) : array();
        $volunteer_where = _pg_privacy_export_in('v.id', $volunteer_ids);
        $needs = ($volunteer_where !== '') ? array(1) : array();

        $sections['volunteers'] = _pg_privacy_export_select(
            "SELECT v.id, p.name AS programme, v.state, v.skills, v.hours, v.calls, v.call_channel, v.applied_at, v.approved_at, v.left_at FROM volunteers AS v LEFT JOIN volunteer_programmes AS p ON p.id = v.programme_id WHERE " . $volunteer_where . " ORDER BY v.id",
            $needs
        );
        $sections['volunteer_documents'] = _pg_privacy_export_select(
            "SELECT d.id, p.name AS programme, d.kind, d.number, d.valid_until, d.created_at FROM volunteer_documents AS d INNER JOIN volunteers AS v ON v.id = d.volunteer_id LEFT JOIN volunteer_programmes AS p ON p.id = v.programme_id WHERE " . $volunteer_where . " ORDER BY d.id",
            $needs
        );
        $sections['volunteer_hours'] = _pg_privacy_export_select(
            "SELECT s.id, p.name AS programme, sh.place, sh.start_time, sh.end_time, s.role, s.state, s.outcome, s.check_in, s.check_out, s.worked_on, s.minutes, s.note, s.approved_at, s.cancelled_at, s.created_at FROM volunteer_signups AS s INNER JOIN volunteers AS v ON v.id = s.volunteer_id LEFT JOIN volunteer_programmes AS p ON p.id = s.programme_id LEFT JOIN volunteer_shifts AS sh ON sh.id = s.shift_id WHERE " . $volunteer_where . " ORDER BY s.id",
            $needs
        );
    }

    // Walk-in queue numbers, by the contact or by the address or number given
    // when taking one, with the place's name and the number as shown. The
    // link's hash and the staff columns are left out.
    if (pg_waiting_ready()) {
        $queue_where = _pg_privacy_export_any(array(
            $by_contact('waiting_tickets', 't.'),
            pg_privacy_address_where('waiting_tickets', 'email', $emails, $meant, 't.'),
            pg_privacy_address_where('waiting_tickets', 'phone', $phones, $number_meant, 't.'),
        ));

        $sections['queue'] = _pg_privacy_export_select(
            "SELECT t.id, p.name AS place, t.service, t.letter, t.number, t.state, t.source, t.priority, t.party_size, t.booking_id, t.joined_at, t.on_way_at, t.called_at, t.done_at, t.name, t.phone, t.email, t.contact_id, t.cleared_at FROM waiting_tickets AS t LEFT JOIN waiting_places AS p ON p.id = t.place_id WHERE " . $queue_where . " ORDER BY t.id",
            ($queue_where !== '') ? array(1) : array()
        );
    }

    // Course progress: each lesson done, the first open of a course given by
    // hand and the completion (kind 1, 2, 3), with the course's name.
    if (pg_course_ready()) {
        $sections['courses'] = _pg_privacy_export_select(
            "SELECT course_progress.user_id, course_progress.course_id, course.name AS course_name, course_progress.lesson_id, course_progress.kind, course_progress.created_at
            FROM course_progress
            LEFT JOIN course ON course.id = course_progress.course_id
            WHERE " . _pg_privacy_export_in('course_progress.user_id', $user_ids) . "
            ORDER BY course_progress.course_id, course_progress.created_at",
            $user_ids
        );
    }

    // The visitor journey (lead_journey_store.php): the visits tied to the
    // contact with their pages, the journey's own rows, the score and the
    // browsers tied to it.
    if (function_exists('pg_lead_ready') && pg_lead_ready()) {
        $sections['journey_visits'] = _pg_privacy_export_select(
            "SELECT id, contact_id, started_at, channel, campaign, referrer_host, landing_page, pages FROM lead_visits WHERE " . $by_contact('lead_visits') . " ORDER BY started_at",
            $needs_contact('lead_visits')
        );
        $sections['journey'] = _pg_privacy_export_select(
            "SELECT id, contact_id, kind, at, ref_id, detail FROM contact_journey WHERE " . $by_contact('contact_journey') . " ORDER BY at",
            $needs_contact('contact_journey')
        );
        $sections['interest_score'] = _pg_privacy_export_select(
            "SELECT contact_id, interest, fit, reasons, topics, hot, hot_at, returned_at, last_visit_at, scored_at FROM contact_scores WHERE " . $by_contact('contact_scores'),
            $needs_contact('contact_scores')
        );
        // The browsers whose marketing yes ties them to the contact: when
        // the yes was given, when tied, last seen. The key's hash names the
        // cookie, not the person, and is left out.
        $sections['journey_browsers'] = _pg_privacy_export_select(
            "SELECT id, contact_id, consent_at, tied_at, last_seen_at, created_at FROM lead_browsers WHERE " . $by_contact('lead_browsers') . " ORDER BY id",
            $needs_contact('lead_browsers')
        );
    }

    $campaign_where = _pg_privacy_export_any(array(
        $by_contact('email_recipients', 'r.'),
        pg_privacy_address_where('email_recipients', 'email_address', $emails, $meant, 'r.'),
    ));

    $sections['campaigns'] = _pg_privacy_export_select(
        "SELECT r.*, c.subject AS campaign_subject, c.start_time AS campaign_start_time
        FROM email_recipients AS r
        LEFT JOIN email_campaigns AS c ON c.id = r.email_campaign_id
        WHERE " . $campaign_where . "
        ORDER BY r.id",
        ($campaign_where !== '') ? array(1) : array(),
        array(),
        array('claim_token')
    );

    // Consents: by token, user or contact; the token itself is a pseudonym
    // of the address and says nothing to the person.
    if (pg_consent_log_ready()) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/person_marks.php');
        $tokens = pg_person_marks($emails);

        $consent_where = _pg_privacy_export_any(array(
            pg_privacy_address_where('consent_log', 'person_token', $tokens, array('own' => pg_person_marks($meant['own'])) + $meant),
            _pg_privacy_export_in('user_id', $user_ids),
            $by_contact('consent_log'),
        ));

        $sections['consents'] = _pg_privacy_export_select("SELECT * FROM consent_log WHERE " . $consent_where . " ORDER BY created_at DESC, id DESC", ($consent_where !== '') ? array(1) : array(), array(), array('person_token'));
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/lone_box_people.php');
        $sections['consents']['rows'] = pg_lone_box_days($sections['consents']['rows']);
    }

    // The ad services' events of the person's orders, with the ids kept for
    // them until each was sent, and their Lead and sign-up rows, which have
    // no order.
    if (pg_schema_has('ad_conversion_events', 'order_id')) {
        $conversion_where = _pg_privacy_export_any(array(
            _pg_privacy_export_in('order_id', $order_ids),
            _pg_privacy_export_in('id', $erase_scope['ad_conversion_ids']),
        ));

        $sections['ad_conversions'] = _pg_privacy_export_select("SELECT * FROM ad_conversion_events WHERE " . $conversion_where . " ORDER BY id", ($conversion_where !== '') ? array(1) : array());
    }

    // Messages sent to the person, without what the message itself carried.
    if (pg_schema_has('mail_outbox', 'recipient')) {
        $mail_where = pg_privacy_address_where('mail_outbox', 'recipient', $emails, $meant);
        $sections['mail'] = _pg_privacy_export_select("SELECT id, created_at, send_after, status, attempts, sent_at, mail_type, recipient, subject FROM mail_outbox WHERE " . $mail_where . " ORDER BY id", ($mail_where !== '') ? array(1) : array());
    }

    // The bounce record of the person's addresses: whether mail to them is
    // stopped and why (includes/fn/mail_bounces.php).
    if (pg_schema_has('mail_bounces', 'suppressed')) {
        $bounce_where = pg_privacy_address_where('mail_bounces', 'address', pg_mail_bounce_spellings_of($emails), array('own' => pg_mail_bounce_spellings_of($meant['own'])) + $meant);
        $sections['mail_bounces'] = _pg_privacy_export_select("SELECT id, address, kind, source, soft_count, first_at, last_at, message_id, campaign_id, suppressed, cleared_at FROM mail_bounces WHERE " . $bounce_where . " ORDER BY id", ($bounce_where !== '') ? array(1) : array());
    }

    if (pg_schema_has('sms_outbox', 'recipient')) {
        $sms_where = _pg_privacy_export_any(array(pg_privacy_address_where('sms_outbox', 'recipient', $phones, $number_meant), _pg_privacy_export_in('id', $erase_scope['booking_sms_ids'])));
        $sections['sms'] = _pg_privacy_export_select("SELECT id, created_at, send_after, status, attempts, sent_at, kind, recipient, body, reference FROM sms_outbox WHERE " . $sms_where . " ORDER BY id", ($sms_where !== '') ? array(1) : array());
    }

    // WhatsApp messages sent to the person and those they sent, by number or
    // contact, as the erasure finds them. A sent message's payload is not
    // read: it can carry an offer's key code, and the template's name says
    // what was sent.
    if (pg_schema_has('whatsapp_outbox', 'recipient')) {
        $whatsapp_where = _pg_privacy_export_any(array(pg_privacy_address_where('whatsapp_outbox', 'recipient', $phones, $number_meant), $by_contact('whatsapp_outbox')));
        $sections['whatsapp'] = _pg_privacy_export_select("SELECT id, created_at, send_after, status, attempts, sent_at, kind, recipient, reference, contact_id, template_name, template_language, category, delivery, delivered_at, read_at FROM whatsapp_outbox WHERE " . $whatsapp_where . " ORDER BY id", ($whatsapp_where !== '') ? array(1) : array());
    }

    if (pg_schema_has('whatsapp_inbox', 'from_number')) {
        $whatsapp_where = _pg_privacy_export_any(array(pg_privacy_address_where('whatsapp_inbox', 'from_number', $phones, $number_meant), $by_contact('whatsapp_inbox')));
        $sections['whatsapp_received'] = _pg_privacy_export_select("SELECT id, wamid, received_at, from_number, profile_name, contact_id, type, body, media_mime FROM whatsapp_inbox WHERE " . $whatsapp_where . " ORDER BY id", ($whatsapp_where !== '') ? array(1) : array());
    }

    // Conversations a visitor had through the site's chat, with their messages.
    if (pg_schema_has('chat_conversations', 'party_email')) {
        $chat_where = _pg_privacy_export_any(array(
            pg_privacy_address_where('chat_conversations', 'party_email', $emails, $meant),
            ($user_ids ? "((channel = 'site') AND " . _pg_privacy_export_in('initiator_user_id', $user_ids) . ")" : ''),
        ));

        $sections['chats'] = _pg_privacy_export_select("SELECT * FROM chat_conversations WHERE (channel = 'site') AND " . $chat_where . " ORDER BY id", ($chat_where !== '') ? array(1) : array());
        $conversation_ids = _pg_privacy_export_column($sections['chats']['rows'], 'id');

        if ($conversation_ids && pg_schema_has('chat_messages', 'conversation_id')) {
            $messages = array();

            foreach (db_items("SELECT id, conversation_id, sender_kind, sender_user_id, body, attachment_file_id, attachment_kind, attachment_name, created_at FROM chat_messages WHERE " . _pg_privacy_export_in('conversation_id', $conversation_ids) . " ORDER BY conversation_id, id LIMIT " . ($limit * 20)) as $row) {
                $messages[(int) $row['conversation_id']][] = $row;
            }

            foreach ($sections['chats']['rows'] as $index => $row) {
                $sections['chats']['rows'][$index]['messages'] = isset($messages[(int) $row['id']]) ? $messages[(int) $row['id']] : array();
            }
        }
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_export_mail.php');

    // The person's conversations of every mailbox the Workspace reads, with
    // the messages in and out: a support box's are support requests. The
    // team's notes under one are channel messages and are never read here.
    if (pg_schema_has('ws_mail_conversations', 'customer_email') && pg_schema_has('ws_mail_boxes', 'settings')) {
        $sections = array_merge($sections, pg_privacy_export_conversations($user_ids, $contact_ids, $emails, $phones, $limit, $operator_id, $meant, $number_meant, $old));
    }

    // The messages of those mailboxes that other sections repeat.
    $sections = pg_privacy_export_mailbox_sections($sections, $operator_id);

    // ERP: the person's current accounts, and their documents by reference.
    if (pg_schema_has('erp_accounts', 'contact_id')) {
        // An order may be billed to the account of somebody else: that one,
        // and its documents, stay out and are told as a number. The erasure
        // takes the same accounts.
        $account_ids = $erase_scope['account_ids'];
        $sections['accounts_left'] = count($erase_scope['left_account_ids']);
        $sections['erp_accounts'] = _pg_privacy_export_select("SELECT * FROM erp_accounts WHERE " . _pg_privacy_export_in('id', $account_ids) . " ORDER BY id", $account_ids);

        $documents = array();

        foreach (
            array(
                'invoice' => array('erp_invoices', 'id, direction, doc_type, invoice_type, full_number, issue_date, due_date, currency, grand_total, paid_total, status, order_id, edoc_kind, edoc_status, gib_number'),
                'quote'   => array('erp_quotes', 'id, full_number, issue_date, valid_until, currency, grand_total, status'),
                'waybill' => array('erp_waybills', 'id, full_number, issue_date, ship_date, status, order_id'),
            ) as $kind => $source
        ) {
            if (!pg_schema_has($source[0], 'account_id')) {
                continue;
            }

            $documents[$kind] = _pg_privacy_export_select("SELECT '" . $kind . "' AS document, " . $source[1] . " FROM " . $source[0] . " WHERE " . _pg_privacy_export_in('account_id', $account_ids) . " ORDER BY issue_date, id", $account_ids);
        }

        if (!empty($documents['invoice']['rows'])) {
            require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
            $documents['invoice']['rows'] = pg_privacy_export_shared_invoices($documents['invoice']['rows'], erp_invoices_orders($documents['invoice']['rows']), $order_ids);
        }

        // The money taken from them and given back, a deposit held for them
        // too, and their cheques.
        foreach (pg_privacy_export_money_sql(_pg_privacy_export_in('account_id', $account_ids), pg_schema_has('erp_account_transactions', 'held_deposit')) as $kind => $sql) {
            if (pg_schema_has(($kind === 'cheque') ? 'erp_cheques' : 'erp_cash_transactions', 'account_id')) {
                $documents[] = _pg_privacy_export_select($sql, $account_ids);
            }
        }

        $sections['erp_documents'] = pg_privacy_export_join($documents);
    }

    // The e-mails an accounting document went out in. The staff member who
    // sent one and the mail server's error are not the person's data.
    if (pg_schema_has('erp_document_mails', 'to_address')) {
        $own = array();

        foreach (_pg_privacy_erase_document_mail_rows($erase_scope) as $row) {
            $own[$row['id']] = $row['own'];
        }

        $mail_ids = array_keys($own);
        $sections['document_mails'] = _pg_privacy_export_select("SELECT id, doc_type, doc_id, mode, status, to_address, subject, message, attachments, created_at, sent_at FROM erp_document_mails WHERE " . _pg_privacy_export_in('id', $mail_ids) . " ORDER BY id", $mail_ids);

        foreach ($sections['document_mails']['rows'] as $index => $row) {
            $sections['document_mails']['rows'][$index] = pg_privacy_export_document_mail($row, $own[(int) $row['id']], $emails);
        }
    }

    // Workspace: the channels kept about the person (by reference), the
    // approvals they were asked for by e-mail, the workflow table cells
    // naming them, the visits paid them and the whole-team plans made for
    // them.
    $workspace = array();

    if (pg_schema_has('ws_channels', 'contact_id')) {
        $workspace[] = _pg_privacy_export_select("SELECT 'channel' AS record, id, name, kind, created_at, last_message_at, archived_at FROM ws_channels WHERE " . $by_contact('ws_channels') . " ORDER BY id", $needs_contact('ws_channels'));
    }

    if (pg_schema_has('ws_approval_guests', 'email')) {
        $guest_where = pg_privacy_address_where('ws_approval_guests', 'email', $emails, $meant);
        $workspace[] = _pg_privacy_export_select("SELECT 'approval' AS record, id, approval_id, name, email, sent_at, expires_at, decision, note, decided_at, decided_ip, decided_agent FROM ws_approval_guests WHERE " . $guest_where . " ORDER BY id", ($guest_where !== '') ? array(1) : array());
    }

    if (pg_schema_has('ws_events', 'contact_id')) {
        $workspace[] = _pg_privacy_export_select(pg_privacy_export_visits_sql($contact_ids, $old), $needs_contact('ws_events'));
    }

    // Workflow table rows with a cell naming the person or their records,
    // those in the tables' bins and in binned tables too: the site still
    // holds them, and deleted_at says when they were deleted.
    if (pg_schema_has('ws_wtables', 'name')) {
        $wtable_scope = array(
            'user_ids'    => $user_ids,
            'contact_ids' => array_merge($contact_ids, $found['old']['numbers'] ?? array()),
            'account_ids' => isset($sections['erp_accounts']) ? _pg_privacy_export_column($sections['erp_accounts']['rows'], 'id') : array(),
        );
        $read = pg_privacy_wtable_rows($wtable_scope, $limit);

        if (!$read['truncated'] && (!$limit || (count($read['rows']) < $limit))) {
            $binned = pg_privacy_wtable_rows($wtable_scope, $limit ? ($limit - count($read['rows'])) : 0, array(), 'bin');
            $read['rows'] = array_merge($read['rows'], $binned['rows']);
            $read['columns'] = $read['columns'] + $binned['columns'];
            $read['truncated'] = $binned['truncated'];
        }

        $tables = array();
        $table_ids = _pg_privacy_export_column($read['rows'], 'table_id');
        $deleted = pg_schema_has('ws_wtables', 'deleted_at') ? ', deleted_at' : '';

        if ($table_ids) {
            foreach (db_items("SELECT id, name" . $deleted . " FROM ws_wtables WHERE " . _pg_privacy_export_in('id', $table_ids)) as $table) {
                $tables[(int) $table['id']] = $table;
            }
        }

        $table_rows = array();

        foreach ($read['rows'] as $row) {
            $table = isset($tables[$row['table_id']]) ? $tables[$row['table_id']] : array();
            $table_rows[] = pg_privacy_export_wtable_row($row, isset($table['name']) ? (string) $table['name'] : '', $read['columns'][$row['table_id']],
                isset($table['deleted_at']) ? (int) $table['deleted_at'] : 0);
        }

        $workspace[] = array('rows' => $table_rows, 'truncated' => $read['truncated']);
        // How many rows link to the person's submissions, by table: those a
        // flow added go with the submission, the others stay.
        $workspace[] = array('rows' => pg_privacy_export_wtable_form_rows(pg_privacy_wtable_form_scope($submission_ids)['wtable_form_rows']), 'truncated' => false);
    }

    // A person's own plans naming the person's contacts, only those shared
    // with the whole team (includes/workspace/personal_plan_contact.php).
    if (is_file(PG_FUNCTIONS_DIR . '/includes/workspace/personal_plan_contact.php')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/personal_plans.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/personal_plan_steps.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/personal_plan_contact.php');

        $workspace[] = ws_personal_plans_export($contact_ids, $limit, $old);
    }

    // The hourly rates kept for the person, the record they are for by number.
    if (pg_schema_has('ws_time_rates')) {
        $workspace[] = _pg_privacy_export_select("SELECT 'hourly_rate' AS record, id, rate, currency, erp_account_id, channel_id, updated_at FROM ws_time_rates WHERE user_id > 0 AND " . _pg_privacy_export_in('user_id', $user_ids) . " ORDER BY id", $user_ids);
    }

    // What the person allowed an assistant for good, and where.
    if (pg_schema_has('ws_standing_leaves')) {
        $workspace[] = _pg_privacy_export_select("SELECT 'standing_permission' AS record, id, channel_id, assistant, kind, given_at FROM ws_standing_leaves WHERE given_by > 0 AND " . _pg_privacy_export_in('given_by', $user_ids) . " ORDER BY id", $user_ids);
    }

    // The notes that go with the person's account.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_own_notes.php');
    $workspace[] = pg_privacy_own_notes_export($user_ids, $limit);

    // Their own assistant memory, whole in the file they take themselves.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_own_memory.php');
    $workspace[] = pg_privacy_own_memory_export($user_ids, pg_privacy_own_memory_readers($users, $sent_to));

    // So are their conversations with the assistants.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_own_talks.php');
    $workspace[] = pg_privacy_own_talks_export($user_ids, pg_privacy_own_memory_readers($users, $sent_to));

    $sections['workspace'] = pg_privacy_export_join($workspace);

    // The person's own privacy requests, found as the erasure finds them.
    // An unproven row (its address never confirmed) is not read: it may
    // have been sent by someone else in the person's name.
    if (pg_schema_has('privacy_requests', 'received_at')) {
        $request_sql = pg_privacy_export_requests_sql($user_ids, $contact_ids, $emails, $meant, pg_privacy_erase_held_requests(), $old);
        $sections['privacy_requests'] = _pg_privacy_export_select($request_sql, ($request_sql !== '') ? array(1) : array());
    }

    $files = array();

    foreach (array_chunk(pg_privacy_export_file_ids($sections), 500) as $chunk) {
        $files += (array) db_items("SELECT id, name, description, size, attachment FROM files WHERE " . _pg_privacy_export_in('id', $chunk), 'id');
    }

    return pg_privacy_export_name_files($sections, $files);
}

/**
 * The columns by which a row of the pack names a file (files.id).
 *
 * @return string[]
 */
function _pg_privacy_export_file_columns()
{
    return array('file_id', 'attachment_file_id');
}

/**
 * The files the rows of a pack name, at any depth (an order's answers, a
 * submission's fields, a chat's messages), each once. Pure.
 *
 * @param array $rows
 * @return int[] ascending
 */
function pg_privacy_export_file_ids(array $rows)
{
    $ids = array();

    foreach ($rows as $key => $value) {
        if (is_array($value)) {
            $ids = array_merge($ids, pg_privacy_export_file_ids($value));
        } elseif (in_array($key, _pg_privacy_export_file_columns(), true)) {
            $ids[] = $value;
        }
    }

    return _pg_privacy_export_ids($ids);
}

/**
 * The rows of a pack with each file they name as "file": its name on the
 * site, the text kept with an upload (a product form's keeps the name the
 * customer gave it) and its size. The number alone tells neither the person
 * nor the staff who send the files along which file is meant. A file that is
 * gone gets nothing; a library file's text is the staff's and is left out.
 * Pure.
 *
 * @param array   $rows
 * @param array[] $files files.id => name, description, size, attachment
 * @return array
 */
function pg_privacy_export_name_files(array $rows, array $files)
{
    foreach ($rows as $key => $value) {
        if (is_array($value)) {
            $rows[$key] = pg_privacy_export_name_files($value, $files);
        } elseif (in_array($key, _pg_privacy_export_file_columns(), true) && isset($files[(int) $value])) {
            $file = $files[(int) $value];
            $rows['file'] = array(
                'name'        => (string) $file['name'],
                'description' => ((int) $file['attachment'] === 1) ? (string) $file['description'] : '',
                'size'        => (int) $file['size'],
            );
        }
    }

    return $rows;
}

/**
 * An accounting document's e-mail as the export gives it. On a document of
 * the person's own account every address is kept; on another account's only
 * the person's, the other recipients being somebody else. Pure.
 *
 * @param array    $row     to_address: addresses, comma separated
 * @param bool     $own     the document is of the person's account
 * @param string[] $emails  the person's addresses, normalised
 * @return array
 */
function pg_privacy_export_document_mail(array $row, $own, array $emails)
{
    if ($own) {
        return $row;
    }

    $kept = array();

    foreach (explode(',', (string) $row['to_address']) as $address) {
        if (in_array(pg_privacy_normalize_email($address), $emails, true)) {
            $kept[] = trim($address);
        }
    }

    $row['to_address'] = implode(', ', $kept);

    return $row;
}

/**
 * The condition finding a person's orders: by contact or billing address,
 * and by account unless it is a counter sale, which keeps the cashier in
 * user_id and its buyer in contact_id. The erasure takes the same orders
 * (pg_privacy_erase_scope()). Pure.
 *
 * @param int[]    $user_ids
 * @param int[]    $contact_ids
 * @param string[] $emails
 * @param bool     $has_type  whether orders.type exists
 * @param array|null $meant   pg_privacy_whose(); the orders are then read, so
 *                            it is no longer pure
 * @return string  '' when there is nothing to look for
 */
function pg_privacy_export_orders_where(array $user_ids, array $contact_ids, array $emails, $has_type, $meant = null)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_people.php');

    $by_user = _pg_privacy_export_in('user_id', $user_ids);

    if (($by_user !== '') && $has_type) {
        $by_user = "(" . $by_user . " AND (type <> 'local'))";
    }

    return _pg_privacy_export_any(array(
        $by_user,
        _pg_privacy_export_in('contact_id', $contact_ids),
        is_array($meant) ? pg_privacy_address_where('orders', 'billing_email_address', $emails, $meant) : _pg_privacy_export_in('billing_email_address', $emails),
    ));
}

/**
 * A signature given in a form, as the export writes it: the record with how it
 * was given (method: 'drawn' or 'typed') and the name of a typed one
 * (typed_name, '' for a drawing). The strokes column holds a typed name too, but
 * its pen strokes and the timestamp token are large and are kept to prove the
 * picture, not to read, so both columns stay out. A record without strokes was
 * drawn: a typed name is always recorded. Pure.
 *
 * @param array $row a form_signatures row
 * @return array
 */
function pg_privacy_export_signature_row(array $row)
{
    $name = pg_signature_typed_name($row['strokes'] ?? '');

    $row = pg_privacy_export_clean($row, array(), array('strokes', 'stamp_token'));
    $row['method'] = ($name !== '') ? 'typed' : 'drawn';
    $row['typed_name'] = $name;

    return $row;
}

/**
 * The condition finding a person's form submissions: by contact, by the
 * submissions given, and by account only when it sent them from the site for
 * nobody else (pg_privacy_own_forms_sql()). The erasure asks it too. Pure.
 *
 * @param int[]  $user_ids
 * @param int[]  $contact_ids
 * @param int[]  $form_ids
 * @param string $alias  the table's alias with its dot, '' for none
 * @param int[]  $member_ids of the accounts, pg_privacy_member_accounts()
 * @return string  '' when there is nothing to look for
 */
function pg_privacy_export_forms_where(array $user_ids, array $contact_ids, array $form_ids, $alias = '', array $member_ids = array())
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_own_forms.php');

    return _pg_privacy_export_any(array(
        pg_privacy_own_forms_sql($user_ids, $member_ids, $alias),
        _pg_privacy_export_in($alias . 'contact_id', $contact_ids),
        _pg_privacy_export_in($alias . 'id', $form_ids),
    ));
}

/**
 * The submissions that are not the person's and name their address in a
 * field, which the erasure empties: that field alone, with the form and the
 * day.
 *
 * @param int[] $cell_ids pg_privacy_erase_scope()
 * @return array  rows, truncated
 */
function pg_privacy_export_named_in(array $cell_ids)
{
    $limit = pg_privacy_export_row_limit();
    $cells = !$cell_ids ? array() : (array) db_items("SELECT d.form_id, f.page_id, p.form_name, f.submitted_timestamp, d.form_field_id, d.name, d.data, d.type
        FROM form_data AS d
        INNER JOIN forms AS f ON f.id = d.form_id
        LEFT JOIN custom_form_pages AS p ON p.page_id = f.page_id
        WHERE " . _pg_privacy_export_in('d.id', $cell_ids) . "
        ORDER BY d.form_id, d.id
        LIMIT " . ($limit + 1));

    return array('rows' => pg_privacy_export_named_rows(array_slice($cells, 0, $limit)), 'truncated' => count($cells) > $limit);
}

/**
 * Those fields as rows of the submissions section, one a record. Pure but for
 * lang().
 *
 * @param array[] $cells
 * @return array[]  id, page_id, form_name, submitted_timestamp, note, fields
 */
function pg_privacy_export_named_rows(array $cells)
{
    $rows = array();

    foreach ($cells as $cell) {
        $id = (int) $cell['form_id'];

        if (!isset($rows[$id])) {
            $rows[$id] = array(
                'id'                  => $id,
                'page_id'             => (int) $cell['page_id'],
                'form_name'           => (string) $cell['form_name'],
                'submitted_timestamp' => (int) $cell['submitted_timestamp'],
                'note'                => lang('This submission is not this person\'s: only the field that holds their address is given.'),
                'fields'              => array(),
            );
        }

        $rows[$id]['fields'][] = array_intersect_key($cell, array('form_field_id' => 1, 'name' => 1, 'data' => 1, 'type' => 1));
    }

    return array_values($rows);
}

/**
 * The query of the person's privacy requests: by address, contact or user,
 * proven rows only, oldest first. Staff's own columns (who handles it, who
 * typed it in, the reminders) are not read. Pure.
 *
 * @param int[]    $user_ids
 * @param int[]    $contact_ids
 * @param string[] $emails
 * @param array|null $meant  pg_privacy_whose()
 * @param int[]    $held  requests left out: kept for their answer alone
 * @param array    $old   rows of pg_privacy_old_records()
 * @return string  a SELECT without LIMIT, '' when the person has nothing to find them by
 */
function pg_privacy_export_requests_sql(array $user_ids, array $contact_ids, array $emails, $meant = null, array $held = array(), array $old = array())
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_people.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_old_numbers.php');

    $where = _pg_privacy_export_any(array(
        is_array($meant) ? pg_privacy_address_where('privacy_requests', 'email', $emails, $meant) : _pg_privacy_export_in('email', $emails),
        // A request is tied to a contact by its address alone.
        (is_array($meant) && empty($meant['one'])) ? '' : pg_privacy_contact_rows_where('privacy_requests', $contact_ids, $old),
        _pg_privacy_export_in('user_id', _pg_privacy_export_ids($user_ids)),
    ));

    if ($where === '') {
        return '';
    }

    return "SELECT id, kind, source, status, result, name, email, contact_id, user_id, message, answer, received_at, due_at, closed_at"
        . " FROM privacy_requests WHERE (status <> 'unproven') AND (received_at > 0) AND " . $where . ($held ? " AND NOT " . _pg_privacy_export_in('id', $held) : '') . " ORDER BY received_at, id";
}

/**
 * The reads of a Fediverse account's follower row and its reactions, each
 * row marked by kind: follow for the follower row, like or announce (a
 * boost) for a reaction. The follower row's inboxes are left out: they are
 * the remote server's delivery addresses, not the person's data. Pure.
 *
 * @param string[] $actors  the accounts' actor addresses
 * @return array  followers, reactions: a SELECT without LIMIT each, '' when there is no actor
 */
function pg_privacy_export_fediverse_sql(array $actors)
{
    $where = _pg_privacy_export_in('actor_id', array_values(array_filter(array_map('strval', $actors), 'strlen')));

    if ($where === '') {
        return array('followers' => '', 'reactions' => '');
    }

    return array(
        'followers' => "SELECT id, 'follow' AS kind, actor_id, name, avatar, followed_at FROM ap_followers WHERE " . $where . " ORDER BY id",
        'reactions' => "SELECT id, kind, actor_id, object_id, activity_id, created_at FROM ap_reactions WHERE " . $where . " ORDER BY id",
    );
}

/**
 * The invoices of several orders with the person's own orders on them under
 * order_ids: such an invoice names no order in order_id, and its other orders
 * may be somebody else's. Every other row stays as it is. Pure.
 *
 * @param array[] $rows   erp_invoices rows (id, order_id)
 * @param array   $orders invoice id => every order it stands for
 * @param int[]   $own    the person's orders
 * @return array[]
 */
function pg_privacy_export_shared_invoices(array $rows, array $orders, array $own)
{
    $own = array_map('intval', $own);

    foreach ($rows as $index => $row) {
        $stands = $orders[(int) $row['id']] ?? array();

        if (((int) $row['order_id'] === 0) && $stands) {
            $rows[$index]['order_ids'] = array_values(array_intersect($stands, $own));
        }
    }

    return $rows;
}

/**
 * A section read in parts (one read per table), joined in the order given
 * and cut at pg_privacy_export_row_limit() like a section read at once:
 * each part may hold the limit itself, so the parts together could hold
 * several times it. Pure.
 *
 * @param array[] $parts  each rows, truncated
 * @return array  rows, truncated
 */
function pg_privacy_export_join(array $parts)
{
    $limit = pg_privacy_export_row_limit();
    $rows = array();
    $truncated = false;

    foreach ($parts as $part) {
        $truncated = $truncated || !empty($part['truncated']);

        foreach ((isset($part['rows']) && is_array($part['rows'])) ? $part['rows'] : array() as $row) {
            if (count($rows) >= $limit) {
                return array('rows' => $rows, 'truncated' => true);
            }

            $rows[] = $row;
        }
    }

    return array('rows' => $rows, 'truncated' => $truncated);
}

/**
 * A workflow table row as the pack gives it: the cells that name the person
 * under their column names (a deleted column's under its id), and the table
 * it is in. The row's other cells are the table owner's and are left out.
 * deleted_at is when the row, or the table it is in, went to the bin; 0 for
 * neither. Pure.
 *
 * @param array  $row               see pg_privacy_wtable_rows()
 * @param string $table             the table's name
 * @param array  $columns           column id => name, type
 * @param int    $table_deleted_at  when the table went to the bin, 0 if not
 * @return array
 */
function pg_privacy_export_wtable_row(array $row, $table, array $columns, $table_deleted_at = 0)
{
    $cells = array();

    foreach ($row['hits'] as $id) {
        $id = (string) $id;
        $cells[isset($columns[$id]['name']) ? (string) $columns[$id]['name'] : $id] = $row['cells'][$id];
    }

    return array(
        'record'     => 'table_row',
        'id'         => (int) (isset($row['row_id']) ? $row['row_id'] : $row['id']),
        'table_id'   => (int) $row['table_id'],
        'table'      => (string) $table,
        'cells'      => $cells,
        'created_at' => (int) $row['created_at'],
        'updated_at' => (int) $row['updated_at'],
        'deleted_at' => max((int) (isset($row['deleted_at']) ? $row['deleted_at'] : 0), (int) $table_deleted_at),
    );
}

/**
 * The mobile numbers in a person's records, in the form the SMS queue keeps
 * them (pg_sms_number()).
 *
 * @param array[] $rows  contacts, address book, order and shipping rows
 * @return string[]
 */
function pg_privacy_export_phones(array $rows)
{
    $phones = array();

    foreach ($rows as $row) {
        if (!is_array($row)) {
            continue;
        }

        // An order's or a shipment's own country, else the contact's.
        $countries = array_merge(array((string) ($row['billing_country'] ?? ($row['country'] ?? ''))), pg_sms_contact_countries($row));

        foreach (array('mobile_phone', 'home_phone', 'business_phone', 'phone_number', 'billing_phone_number') as $column) {
            $number = isset($row[$column]) ? pg_sms_number($row[$column], $countries) : '';

            if (($number !== '') && !in_array($number, $phones, true)) {
                $phones[] = $number;
            }
        }
    }

    return $phones;
}

/**
 * The accounts the role rule is checked over: the person's own, and those
 * whose address is one of the person's without being tied to them (a
 * contact opened by id that has an administrator's address). The pack reads
 * every address found, so their orders, mail and requests would be in it.
 * They are checked, not exported, as the erasure checks them.
 *
 * @param array $found  pg_privacy_export_find()
 * @return array  user rows keyed by id
 */
function pg_privacy_export_check_users(array $found)
{
    $users = $found['users'];

    if (!empty($found['person']['emails'])) {
        $users += _pg_privacy_export_users(_pg_privacy_export_in('user_email', $found['person']['emails']));
    }

    return $users;
}

/**
 * Find a person and read their pack, unless the operator may not export
 * them.
 *
 * @param array $input     any of email, user_id, contact_id; order_places
 *                         (pg_privacy_place_ticked())
 * @param array $operator  role, id
 * @param array $meta      site, prepared_by (time is now), sent_to (the
 *                         address the person gets the file at, for one no
 *                         staff reads)
 * @return array  status (empty | refused | choose | places | not_found |
 *                unticked | ok), found, document, left (records left out as
 *                they name nobody), accounts_left (ERP accounts left out,
 *                pg_privacy_person_accounts()), places (pg_privacy_places());
 *                choose: several people share the address and nobody is
 *                ticked; places: a tick is none of these; unticked:
 *                nothing but places, none of them ticked
 */
function pg_privacy_export_build(array $input, array $operator, array $meta)
{
    $found = pg_privacy_export_find($input);

    if (pg_privacy_export_is_empty($found['person'])) {
        return array('status' => 'empty', 'found' => $found, 'document' => null);
    }

    if (!pg_privacy_export_allowed($operator['role'] ?? 3, $operator['id'] ?? 0, pg_privacy_export_check_users($found))) {
        return array('status' => 'refused', 'found' => $found, 'document' => null);
    }

    if (!empty($found['choose'])) {
        return array('status' => 'choose', 'found' => $found, 'document' => null);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_order_places.php');
    list('found' => $found, 'places' => $places) = pg_privacy_places_found($found, (array) ($input['order_places'] ?? array()));

    if ($places['refused']) {
        return array('status' => 'places', 'found' => $found, 'document' => null, 'places' => $places);
    }

    $meta['time'] = time();
    $collected = pg_privacy_export_collect($found, (int) ($operator['id'] ?? 0), (string) ($meta['sent_to'] ?? ''));
    $document = pg_privacy_export_document($found['person'], $collected, $meta);

    return array(
        'status'   => array_sum(pg_privacy_export_counts($document)) ? 'ok' : ($places['rows'] ? 'unticked' : 'not_found'),
        'found'    => $found,
        'document' => $document,
        'left'     => pg_privacy_address_left(),
        'accounts_left' => (int) ($collected['accounts_left'] ?? 0),
        'places'   => $places,
    );
}

/**
 * Ids as a sorted list of positive integers without duplicates.
 *
 * @param array $ids
 * @return int[]
 */
function _pg_privacy_export_ids(array $ids)
{
    $clean = array();

    foreach ($ids as $id) {
        if (is_int($id) || (is_string($id) && ctype_digit($id))) {
            $id = (int) $id;

            if ($id > 0) {
                $clean[$id] = $id;
            }
        }
    }

    sort($clean);

    return array_values($clean);
}

/**
 * The values of one column of some rows, as ids.
 *
 * @param array[] $rows
 * @param string  $column
 * @return int[]
 */
function _pg_privacy_export_column(array $rows, $column)
{
    $ids = array();

    foreach ($rows as $row) {
        if (is_array($row) && isset($row[$column])) {
            $ids[] = $row[$column];
        }
    }

    return _pg_privacy_export_ids($ids);
}

/**
 * "column IN (…)" for some ids or texts; '' when there is none. Ids are
 * written as integers, texts escaped and quoted, e-mail addresses compared
 * exactly and in every spelling (pg_email_addresses_sql()).
 *
 * @param string $column  a trusted column name, optionally with its alias
 * @param array  $values
 * @return string
 */
function _pg_privacy_export_in($column, array $values)
{
    $list = array();
    $addresses = array();

    foreach ($values as $value) {
        if (is_string($value) && (preg_match('/^[^\s@]+@[^\s@]+$/D', $value) === 1)) {
            $addresses[] = $value;
            continue;
        }

        $list[] = is_int($value) ? (string) $value : "'" . e((string) $value) . "'";
    }

    if (!$list && !$addresses) {
        return '';
    }

    $column = implode('.', array_map(function ($part) {
        return '`' . str_replace('`', '', $part) . '`';
    }, explode('.', (string) $column)));

    $plain = $column . ' IN (' . implode(', ', array_unique($list)) . ')';

    if (!$addresses) {
        return $plain;
    }

    // mail_bounces.address compares exactly, and an old row of it may hold a
    // capital letter that is not Latin.
    $exact = ($column === '`address`') ? pg_mail_bounce_address_sql($addresses, $column) : pg_email_addresses_sql($column, $addresses);

    return $list ? '(' . $plain . ' OR ' . $exact . ')' : $exact;
}

/**
 * Conditions joined with OR, the empty ones left out; '' when none remains.
 *
 * @param string[] $conditions
 * @return string
 */
function _pg_privacy_export_any(array $conditions)
{
    $conditions = array_values(array_filter($conditions, 'strlen'));

    return $conditions ? '(' . implode(' OR ', $conditions) . ')' : '';
}

/**
 * The users matching a condition, keyed by id.
 *
 * @param string $where
 * @return array  id => row
 */
function _pg_privacy_export_users($where)
{
    $users = array();

    if ($where === '') {
        return $users;
    }

    foreach (db_items("SELECT * FROM user WHERE " . $where . " ORDER BY user_id LIMIT 100") as $row) {
        $users[(int) $row['user_id']] = $row;
    }

    return $users;
}

/**
 * The statement reading the visits of the Work Calendar paid to a person,
 * the rows an erasure counts. The note is the team's own and is not read.
 * Pure.
 *
 * @param int[] $contact_ids
 * @param array $old  rows of pg_privacy_old_records()
 * @return string  '' when there is nothing to look for
 */
function pg_privacy_export_visits_sql(array $contact_ids, array $old = array())
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_old_numbers.php');

    $where = pg_privacy_contact_rows_where('ws_events', $contact_ids, $old);

    return ($where === '') ? '' : "SELECT 'customer_visit' AS record, id, title, starts_at, ends_at, all_day, created_at FROM ws_events WHERE " . $where . " ORDER BY starts_at, id";
}

/**
 * What reads the money the books hold for the person: the receipts and
 * payments of their current accounts and their cheques, with the column names
 * of the other accounting documents. The description is left out as theirs is.
 * Pure.
 *
 * @param string $accounts  the condition on account_id; '' reads nothing
 * @param bool   $deposits  whether the ledger marks a deposit to be given back
 * @return array  'receipt' and 'cheque' => a SELECT without LIMIT
 */
function pg_privacy_export_money_sql($accounts, $deposits)
{
    if ((string) $accounts === '') {
        return array();
    }

    $held = $deposits
        ? "COALESCE((SELECT l.held_deposit FROM erp_account_transactions l WHERE l.doc_type = c.doc_type AND l.doc_id = c.id LIMIT 1), 0)"
        : "0";

    return array(
        'receipt' => "SELECT c.doc_type AS document, c.id, c.full_number, c.doc_date AS issue_date, c.direction, c.payment_method, c.currency, c.amount AS grand_total, c.order_id, "
            . $held . " AS held_deposit FROM erp_cash_transactions c WHERE " . $accounts . " ORDER BY c.doc_date, c.id",
        'cheque' => "SELECT kind AS document, id, serial_no AS full_number, doc_date AS issue_date, due_date, direction, currency, amount AS grand_total, status
            FROM erp_cheques WHERE " . $accounts . " ORDER BY doc_date, id",
    );
}

/**
 * The rows of one section, at most pg_privacy_export_row_limit() of them.
 * Nothing is read when the person has nothing the query looks for ($needs
 * empty): a condition left out would otherwise match every row.
 *
 * @param string   $sql    a SELECT without LIMIT
 * @param array    $needs  the list the condition is built from
 * @param string[] $mask   columns to mask besides the secrets
 * @param string[] $drop   columns to leave out
 * @return array  rows, truncated
 */
function _pg_privacy_export_select($sql, array $needs, array $mask = array(), array $drop = array())
{
    if (!$needs) {
        return array('rows' => array(), 'truncated' => false);
    }

    $limit = pg_privacy_export_row_limit();
    $rows = array();

    foreach (db_items($sql . " LIMIT " . ($limit + 1)) as $row) {
        $rows[] = pg_privacy_export_clean($row, $mask, $drop);
    }

    $truncated = count($rows) > $limit;

    return array('rows' => $truncated ? array_slice($rows, 0, $limit) : $rows, 'truncated' => $truncated);
}

/**
 * A time as the summary writes it.
 *
 * @param int $time
 * @return string
 */
function _pg_privacy_export_time($time)
{
    return ((int) $time > 0) ? date('Y-m-d H:i', (int) $time) : '';
}

/**
 * The answer of a consent row in words. A pending row (a double opt-in mail
 * not answered yet) is neither given nor refused.
 *
 * @param string $status
 * @return string
 */
function _pg_privacy_export_consent_answer($status)
{
    if ($status === 'granted') {
        return lang('Given');
    }

    return ($status === 'pending') ? lang('Waiting for confirmation') : lang('Refused');
}

/**
 * The currency an order's stored amounts are in: the one it was charged in
 * (pg_order_amount_currency()), else the store's base currency.
 * orders.currency_code is only the currency the visitor was shown prices in,
 * except on a marketplace order, where it is the unit of the stored amounts:
 * it names them on an older one without a charged currency.
 *
 * @param array  $row  orders row
 * @param string $base base currency code
 * @return string
 */
function _pg_privacy_export_order_currency($row, $base)
{
    $charged = pg_order_amount_currency($row, '');

    if ($charged !== '') {
        return $charged;
    }

    $code = (string) ($row['currency_code'] ?? '');

    if ((($row['type'] ?? '') === 'marketplace') && ($code !== '')) {
        return $code;
    }

    return (string) $base;
}

/**
 * An amount kept in hundredths, with its currency code: without decimals in
 * a currency that has none, unless the stored amount has a fraction.
 *
 * @param mixed  $amount
 * @param string $currency
 * @return string
 */
function _pg_privacy_export_money($amount, $currency)
{
    $amount = round((float) $amount);

    return trim(pg_format_number($amount / 100, pg_money_decimals($amount / 100, $currency)) . ' ' . $currency);
}

/**
 * One address of a row on one line, from its columns with a prefix
 * (home_, business_, or none for the address book).
 *
 * @param array  $row
 * @param string $prefix
 * @return string
 */
function _pg_privacy_export_address(array $row, $prefix)
{
    $parts = array();

    foreach (array('address_1', 'address_2', 'zip_code', 'city', 'state', 'country') as $column) {
        $value = isset($row[$prefix . $column]) ? trim((string) $row[$prefix . $column]) : '';

        if ($value !== '') {
            $parts[] = $value;
        }
    }

    return implode(', ', $parts);
}

/**
 * A two-column row of the summary.
 *
 * @param string $label
 * @param string $value
 * @return string
 */
function _pg_privacy_export_summary_line($label, $value)
{
    return '<tr><th style="width:30%">' . h((string) $label) . '</th><td>' . h((string) $value) . '</td></tr>';
}

<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The records of one person: the contact (the address book), the users (a
 * login) and the current accounts (the ERP's ledger). They are three tables,
 * tied through the contact: a user names its contact (user.user_contact), a
 * current account too (erp_accounts.contact_id, the side the ledger trusts).
 *
 * pg_person_records() is the one read of them for a screen: started from any
 * of the three, it answers every record tied to it and leaves in each row
 * only what the viewer may see. pg_person_rows() is the same read before the
 * viewer is asked, for code that goes on reading by the ids; its rows are
 * never shown or sent.
 *
 * pg_person_records_card_html() draws them as the "Connected records" card of
 * Edit Contact and Edit User; the ERP's account draws the same rows
 * (includes/erp/connected_records.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_account.php');

/**
 * How many tied users and current accounts are read. One of each is the rule
 * of the forms; older data may hold more. Past these the card says that some
 * are left out.
 */
define('PG_PERSON_USERS_MAX', 20);
define('PG_PERSON_ACCOUNTS_MAX', 20);

/**
 * The words for the kinds of record a person has.
 *
 * @return array type => label
 */
function pg_person_kind_labels()
{
    return array('contact' => lang('Contact'), 'user_account' => lang('User'), 'erp_account' => lang('Current account'));
}

/**
 * The rights pg_person_records() asks, from the signed-in user's row. The
 * Workspace's reader (ws_viewer()) carries the same keys and is passed as it
 * is.
 *
 * @param array $user validate_user() row, or the stored one
 * @return array id, role, contacts, users, erp
 */
function pg_person_viewer($user)
{
    $role = (int) ($user['role'] ?? 3);
    $staff = ($role < 3);

    // A raw user row stores 'yes' and 'no': the word 'no' is not a right.
    $yes = function ($value) {
        return in_array($value, array(true, 1, '1', 'yes'), true);
    };

    return array(
        'id'       => (int) ($user['id'] ?? 0),
        'role'     => $role,
        'contacts' => $staff || $yes($user['manage_contacts'] ?? false),
        'users'    => $staff,
        'erp'      => defined('ERP_ENABLED') && ERP_ENABLED && ($staff || $yes($user['manage_erp'] ?? false)),
    );
}

/**
 * The contact a record stands for: the contact itself, the one a user names,
 * the one a current account names. 0 when there is none, and for an account
 * while the ERP is off. The contact may have been deleted since.
 *
 * @param string $type contact, user_account or erp_account
 * @param int    $id
 * @return int
 */
function pg_person_contact_id($type, $id)
{
    $id = (int) $id;

    if ($id <= 0) {
        return 0;
    }

    switch ($type) {
        case 'contact':
            return $id;

        case 'user_account':
            return (int) db_value("SELECT user_contact FROM user WHERE user_id = '" . $id . "'");

        case 'erp_account':
            return (defined('ERP_ENABLED') && ERP_ENABLED) ? pg_contact_of_account($id) : 0;
    }

    return 0;
}

/**
 * Every record of a person as it is stored, whoever asks: the contact, the
 * users and current accounts that name it (active accounts first) and the
 * record it was started from, which is there even when it names no contact.
 * For code that reads on by the ids; a screen takes pg_person_records().
 *
 * @param string $type contact, user_account or erp_account
 * @param int    $id
 * @return array|null contact_id (0 for none; kept when the contact is gone),
 *                    contact (row or null), users (rows), accounts (rows),
 *                    more_users and more_accounts (true when some were left
 *                    out); null when there is no such record
 */
function pg_person_rows($type, $id)
{
    $id = (int) $id;
    $erp = defined('ERP_ENABLED') && ERP_ENABLED;

    if (($id <= 0) || !isset(pg_person_kind_labels()[$type]) || (($type === 'erp_account') && !$erp)) {
        return null;
    }

    $user_sql = "SELECT user_id, user_username, user_email, user_role, user_contact FROM user";
    $account_sql = "SELECT id, contact_id, kind, title, balance, status FROM erp_accounts";
    $own = null;
    $contact_id = $id;

    if ($type === 'user_account') {
        $own = db_item($user_sql . " WHERE user_id = '" . $id . "'");
        $contact_id = (int) ($own['user_contact'] ?? 0);
    } elseif ($type === 'erp_account') {
        $own = db_item($account_sql . " WHERE id = '" . $id . "'");
        $contact_id = is_array($own) ? pg_contact_of_account($id) : 0;
    }

    if (($type !== 'contact') && !is_array($own)) {
        return null;
    }

    $contact = null;
    $users = array();
    $accounts = array();

    if ($contact_id > 0) {
        $contact = db_item("SELECT id, first_name, last_name, company, email_address, business_country, member_id, file_id, image FROM contacts WHERE id = '" . $contact_id . "'");

        if (!is_array($contact)) {
            if ($type === 'contact') {
                return null;
            }

            $contact = null;
        }

        $users = (array) db_items($user_sql . " WHERE user_contact = '" . $contact_id . "' ORDER BY user_id LIMIT " . (PG_PERSON_USERS_MAX + 2));

        $account_ids = $erp ? pg_contact_account_all($contact_id) : array();

        if ($account_ids) {
            $accounts = (array) db_items($account_sql . " WHERE id IN (" . implode(',', $account_ids) . ") ORDER BY status = 'active' DESC, id LIMIT " . (PG_PERSON_ACCOUNTS_MAX + 2));
        }
    }

    list($users, $more_users) = pg_person_rows_kept($users, 'user_id', PG_PERSON_USERS_MAX, ($type === 'user_account') ? $own : null);
    list($accounts, $more_accounts) = pg_person_rows_kept($accounts, 'id', PG_PERSON_ACCOUNTS_MAX, ($type === 'erp_account') ? $own : null);

    return array('contact_id' => max(0, $contact_id), 'contact' => $contact, 'users' => $users, 'accounts' => $accounts,
        'more_users' => $more_users, 'more_accounts' => $more_accounts);
}

/**
 * The first rows of those read, with the record the read was started from
 * among them wherever it stands. Pure.
 *
 * @param array      $read up to two rows more than $max: one tells that some
 *                         are left out, the other is there in case that one
 *                         is $own
 * @param string     $key  the id column
 * @param int        $max
 * @param array|null $own  the row the read was started from
 * @return array array(rows, whether some were left out)
 */
function pg_person_rows_kept($read, $key, $max, $own)
{
    $kept = array_slice($read, 0, $max);

    if (is_array($own) && !in_array((int) $own[$key], array_map('intval', array_column($kept, $key)), true)) {
        array_unshift($kept, $own);
    }

    return array($kept, count($read) > count($kept));
}

/**
 * The records of a person as one viewer may see them, started from any of
 * them. A record the viewer may not see is a row with its kind and nothing
 * else: no id, no name, no address (pg_person_records_build()).
 *
 * @param string     $type   contact, user_account or erp_account
 * @param int        $id
 * @param array      $viewer pg_person_viewer() or ws_viewer()
 * @param array|null $rows   pg_person_rows() of the same record when the
 *                           caller has read them already; null reads them
 * @return array|null see pg_person_records_build(); null when there is no
 *                    such record
 */
function pg_person_records($type, $id, $viewer, $rows = null)
{
    if (!is_array($rows)) {
        $rows = pg_person_rows($type, $id);
    }

    if (!is_array($rows)) {
        return null;
    }

    return pg_person_records_build($type, $id, $rows, $viewer, is_array($rows['contact']) && pg_person_contact_open($viewer, $rows['contact']['id']));
}

/**
 * May the viewer open this contact: the rule of pg_can_open_contact(), asked
 * of the viewer's rights and not of whoever is signed in. The contacts right
 * first, then, for the user role, a contact group given to the person.
 *
 * @param array $viewer
 * @param int   $contact_id
 * @return bool
 */
function pg_person_contact_open($viewer, $contact_id)
{
    if (empty($viewer['contacts'])) {
        return false;
    }

    if ((int) ($viewer['role'] ?? 3) < 3) {
        return true;
    }

    return (int) db_value("SELECT COUNT(*) FROM contacts WHERE id = '" . (int) $contact_id . "' AND "
        . pg_contact_owner_sql((int) ($viewer['id'] ?? 0), 'contacts.id')) > 0;
}

/**
 * The stored rows of a person narrowed to one viewer. Pure.
 *
 * Whose right each row asks: the contact $contact_open, a user the users
 * right, a current account the ERP right. A row seen may still have no url:
 * edit_user.php opens only a lower role than the viewer's.
 *
 * With 'direct_names' set in the viewer, the record tied directly to the one
 * it was started from (a contact's user, a user's contact) keeps its name
 * when the viewer may not see it: the name and no more, with no id, e-mail or
 * address. Edit Contact and Edit User set it; the Workspace does not.
 *
 * With 'linked_contact' set in the viewer, a contact read from its current
 * account follows that word for a viewer with the ERP right who may not open
 * it: 'all' gives everything but the id and the address of its screen, and
 * its users keep their name; 'names' gives the name and the company. Only the
 * ERP's own screens set it (erp_contact_search_scope()); every other caller
 * gets the kind.
 *
 * @param string $type
 * @param int    $id
 * @param array  $rows         pg_person_rows()
 * @param array  $viewer       role, users, erp, direct_names,
 *                             linked_contact
 * @param bool   $contact_open pg_person_contact_open() of the contact
 * @return array contact (row or null when there is none), users (rows),
 *               accounts (rows). A row: type, kind, own (the record it was
 *               started from), known. Seen also: id, name, url ('' when its
 *               screen would refuse), and for a contact company, email,
 *               member_id, file_id, image (pg_person_contact_photo()); for
 *               a user email, role; for an account account_kind, status,
 *               balance (minor units, positive when the account owes).
 *               more_users and more_accounts: some were left out
 */
function pg_person_records_build($type, $id, $rows, $viewer, $contact_open)
{
    $kinds = pg_person_kind_labels();
    $base = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/';

    $row = function ($row_type, $row_id, $seen) use ($type, $id, $kinds) {
        $out = array(
            'type'  => $row_type,
            'kind'  => $kinds[$row_type],
            'own'   => ($row_type === $type) && ((int) $row_id === (int) $id),
            'known' => ($seen !== null),
        );

        if ($seen === null) {
            return $out;
        }

        // A record with nothing to call it by goes by its kind and number.
        if (trim((string) $seen['name']) === '') {
            $seen['name'] = $kinds[$row_type] . ' #' . (int) $row_id;
        }

        return $out + $seen;
    };

    $out = array('contact' => null, 'users' => array(), 'accounts' => array(),
        'more_users' => !empty($rows['more_users']), 'more_accounts' => !empty($rows['more_accounts']) && !empty($viewer['erp']));
    $linked = (($type === 'erp_account') && !empty($viewer['erp'])) ? (string) ($viewer['linked_contact'] ?? '') : '';

    if (is_array($rows['contact'])) {
        $contact = $rows['contact'];
        $seen = null;

        if ($contact_open || ($linked === 'all')) {
            $seen = array(
                'id'      => $contact_open ? (int) $contact['id'] : 0,
                'name'    => pg_contact_heading_name($contact),
                'url'     => $contact_open ? $base . 'edit_contact.php?id=' . (int) $contact['id'] : '',
                'company' => trim((string) $contact['company']),
                'email'   => trim((string) $contact['email_address']),
                'member_id' => trim((string) ($contact['member_id'] ?? '')),
                'file_id' => (int) ($contact['file_id'] ?? 0),
                'image'   => (string) ($contact['image'] ?? ''),
            );
        } elseif (($linked === 'names') || (($type === 'user_account') && !empty($viewer['direct_names']))) {
            // The heading name ends in the e-mail address, which is no name.
            $name = pg_contact_heading_name(array_merge($contact, array('email_address' => '')));
            $seen = array(
                'id'      => 0,
                'name'    => ($name !== '') ? $name : $kinds['contact'],
                'url'     => '',
                'company' => ($linked === 'names') ? trim((string) $contact['company']) : '',
                'email'   => '',
            );
        }

        $out['contact'] = $row('contact', $contact['id'], $seen);
    }

    foreach ($rows['users'] as $user) {
        $seen = null;

        if (!empty($viewer['users'])) {
            $seen = array(
                'id'    => (int) $user['user_id'],
                'name'  => (string) $user['user_username'],
                'url'   => pg_can_open_user(array('role' => $viewer['role'] ?? 3), $user['user_role']) ? $base . 'edit_user.php?id=' . (int) $user['user_id'] : '',
                'email' => (string) $user['user_email'],
                'role'  => (int) $user['user_role'],
            );
        } elseif ((($type === 'contact') && !empty($viewer['direct_names'])) || ($linked === 'all')) {
            $name = trim((string) $user['user_username']);
            $seen = array('id' => 0, 'name' => ($name !== '') ? $name : $kinds['user_account'], 'url' => '');
        }

        $out['users'][] = $row('user_account', $user['user_id'], $seen);
    }

    foreach ($rows['accounts'] as $account) {
        $out['accounts'][] = $row('erp_account', $account['id'], empty($viewer['erp']) ? null : array(
            'id'           => (int) $account['id'],
            'name'         => (string) $account['title'],
            'url'          => $base . 'edit_erp_account.php?id=' . (int) $account['id'],
            'account_kind' => (string) $account['kind'],
            'status'       => (string) $account['status'],
            'balance'      => (int) $account['balance'],
        ));
    }

    return $out;
}

/**
 * The address of a contact row's picture: its file with the change stamp,
 * else the address stored with the contact. '' when there is none, when the
 * file was deleted, or when the row names no picture.
 *
 * @param array|null $contact the contact row of pg_person_records()
 * @return string
 */
function pg_person_contact_photo($contact)
{
    $file_id = (int) ($contact['file_id'] ?? 0);

    return ($file_id !== 0) ? pg_contact_picture_address($file_id) : pg_contact_image_address($contact['image'] ?? '');
}

/**
 * May the person open a current account for a contact that has none: the ERP
 * right, and not its read-only form.
 *
 * @param array $user validate_user() row
 * @return bool
 */
function pg_person_may_open_account($user)
{
    return pg_person_viewer($user)['erp'] && (((int) ($user['role'] ?? 3) < 3) || empty($user['manage_erp_readonly']));
}

/**
 * The ledger line of a contact: each current account the viewer may see, with
 * its balance and who owes whom, or the way to open one filled in from the
 * contact. '' when the contact is gone or the viewer may do neither. Started
 * from an account, the contact's other accounts alone.
 *
 * A balance alone tells no account from another: with several of them, or
 * beside the open one, each goes by its title instead of "Ledger account". A passive one says so.
 *
 * @param array $records  pg_person_records()
 * @param bool  $may_open pg_person_may_open_account()
 * @return string
 */
function pg_person_ledger_html($records, $may_open)
{
    $contact_id = (int) ($records['contact']['id'] ?? 0);
    $from_account = in_array(true, array_column($records['accounts'], 'own'), true);

    if (($contact_id <= 0) && !$from_account) {
        return '';
    }

    if (!$records['accounts']) {
        return $may_open
            ? '<a class="pg-button pg-button-ghost pg-button-sm" href="add_erp_account.php?contact_id=' . $contact_id . '"><i class="bi bi-journal-plus" aria-hidden="true"></i>' . h(lang('Open an Account')) . '</a>'
            : '';
    }

    $named = $from_account || (count($records['accounts']) > 1);
    $balances = array();

    foreach ($records['accounts'] as $account) {
        if ($account['known'] && empty($account['own'])) {
            $balances[(int) $account['id']] = (int) $account['balance'];
        }
    }

    $more = !empty($records['more_accounts']) ? pg_person_more_html() : '';

    if (!$balances) {
        return $more;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');

    $deposits = erp_held_deposit_beside($balances);
    $html = '';

    foreach ($records['accounts'] as $account) {
        if (!$account['known'] || !empty($account['own'])) {
            continue;
        }

        $balance = $account['balance'];
        $side = ($balance > 0) ? lang('owes you') : (($balance < 0) ? lang('you owe') : '');
        $tone = ($balance > 0) ? ' class="fg-success"' : (($balance < 0) ? ' class="fg-danger"' : '');

        $html .= '<a class="pg-button pg-button-ghost pg-button-sm h-auto max-w-100 py-2 lh-sm" href="' . h($account['url']) . '"><i class="bi bi-journal-text" aria-hidden="true"></i><span class="text-wrap text-break text-start">' . h($named ? $account['name'] : lang('Ledger account')) . ': <b' . $tone . '>' . h(erp_money_out(abs($balance))) . '</b>'
            . (($side !== '') ? ' ' . h($side) : '')
            . (($account['status'] === 'passive') ? ' <span class="badge theme-secondary">' . h(lang('Passive')) . '</span>' : '') . '</span></a>'
            . (isset($deposits[(int) $account['id']]) ? '<div class="small fg-secondary">' . h($deposits[(int) $account['id']]) . '</div>' : '');
    }

    return $html . $more;
}

/**
 * The line under a list of users or accounts that does not hold them all.
 *
 * @return string
 */
function pg_person_more_html()
{
    return '<div class="small fg-secondary">' . h(lang('Only the first of them are listed.')) . '</div>';
}

/**
 * Contacts and users as the rows of a card: picture or a person icon, the
 * name, the kind and what is known of a contact. A record whose screen would
 * refuse the reader is its name without a link.
 *
 * @param array $people  contact and user rows of pg_person_records()
 * @param array $options send_to (where the contact's screen returns to),
 *                       contact_lines (more lines of plain text on a contact)
 * @return string
 */
function pg_person_rows_html($people, $options = array())
{
    $html = '';

    foreach ($people as $person) {
        $name = $person['known'] ? $person['name'] : $person['kind'];
        $url = pg_person_row_url($person, $options);
        $lines = ($name !== $person['kind']) ? array($person['kind']) : array();
        $photo = '';

        if ($person['type'] === 'contact') {
            $photo = pg_person_contact_photo($person);
            $lines = array_merge($lines, $options['contact_lines'] ?? array());

            // A contact without a name goes by its e-mail address.
            if (!in_array($person['email'] ?? '', array('', $name), true)) {
                $lines[] = $person['email'];
            }

            if (($person['member_id'] ?? '') !== '') {
                $lines[] = MEMBER_ID_LABEL . ': ' . $person['member_id'];
            }
        }

        $inner = (($photo !== '')
                ? '<img class="pg-contact-pic" src="' . h($photo) . '" alt="" />'
                : '<span class="pg-contact-pic d-inline-flex align-items-center justify-content-center bg-subtle-secondary fg-secondary fs-xl" aria-hidden="true"><i class="bi bi-person"></i></span>')
            . '<span class="pg-contact-who text-break"><b>' . h($name) . '</b>' . implode('', array_map(function ($line) {
                return '<span>' . h($line) . '</span>';
            }, $lines)) . '</span>';

        $html .= ($url !== '')
            ? '<a class="pg-contact-card pg-link-body-emphasis text-decoration-none" href="' . h($url) . '">' . $inner . '<i class="bi bi-chevron-right ms-auto fg-secondary" aria-hidden="true"></i></a>'
            : '<div class="pg-contact-card">' . $inner . '</div>';
    }

    return $html;
}

/**
 * The address a row opens, '' when its screen would refuse. A contact's
 * screen is told where to return to.
 *
 * @param array $person
 * @param array $options send_to
 * @return string
 */
function pg_person_row_url($person, $options = array())
{
    $url = $person['url'] ?? '';

    return (($url !== '') && ($person['type'] === 'contact') && (($options['send_to'] ?? '') !== ''))
        ? $url . '&send_to=' . urlencode($options['send_to'])
        : $url;
}

/**
 * The "Connected records" card around a body.
 *
 * @param string $class   the card's margin
 * @param string $body    HTML
 * @param string $actions HTML at the end of the head
 * @return string
 */
function pg_person_card_shell_html($class, $body, $actions = '')
{
    return '<div class="card pg-card ' . h($class) . '">
            <div class="card-header bg-reset border-0 pg-title-section d-flex flex-wrap justify-content-between align-items-center gap-2">
                <span role="heading" aria-level="2">' . h(lang('Connected records')) . '</span>'
                . (($actions !== '') ? '
                ' . $actions : '') . '
            </div>
            <div class="card-body d-flex flex-column gap-3">' . $body . '</div>
        </div>';
}

/**
 * The "Connected records" card of Edit Contact and Edit User: the user of the
 * contact, or the contact of the user, and the ledger line.
 *
 * @param array $records pg_person_records()
 * @param array $options class (the card's margin), missing (the body when no
 *                       record is tied), below (HTML under it), send_to (where the contact's screen
 *                       returns to), open_account (pg_person_may_open_account())
 * @return string
 */
function pg_person_records_card_html($records, $options = array())
{
    $contact = $records['contact'];
    $people = !empty($contact['own']) ? $records['users'] : array_filter(array($contact));
    $body = pg_person_rows_html($people, $options) . ((!empty($contact['own']) && !empty($records['more_users'])) ? pg_person_more_html() : '');
    $contact_url = (empty($contact['own']) && $contact) ? pg_person_row_url($contact, $options) : '';
    $ledger = pg_person_ledger_html($records, !empty($options['open_account']));

    return pg_person_card_shell_html($options['class'] ?? 'mb-5',
        (($body !== '') ? $body : ($options['missing'] ?? '')) . ($options['below'] ?? '')
            . (($ledger !== '') ? '
                <div class="d-flex flex-column align-items-start gap-1">' . $ledger . '</div>' : ''),
        ($contact_url !== '') ? '<a class="pg-button pg-button-ghost pg-button-sm" href="' . h($contact_url) . '">' . h(lang('Open contact')) . '</a>' : '');
}

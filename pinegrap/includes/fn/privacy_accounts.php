<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Which ERP accounts are the person's own when their data is copied or
 * erased: an order of theirs may be billed to the account of somebody else.
 * Both read pg_privacy_person_accounts(), through pg_privacy_erase_scope().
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
 * Whether an ERP account a person's records lead to is their own: a
 * company's never is; the contact it is linked to decides; without one its
 * name has to agree together with its address, phone number or postal
 * address. Pure.
 *
 * @param array $account      id, is_person, contact_id
 * @param int[] $live         contacts that still exist
 * @param int[] $contact_ids  the person's contacts
 * @param int[] $alike        accounts that agree (pg_privacy_accounts_alike())
 * @return bool
 */
function pg_privacy_account_is_own(array $account, array $live, array $contact_ids, array $alike)
{
    if (empty($account['is_person'])) {
        return false;
    }

    return in_array((int) $account['contact_id'], $live, true)
        ? in_array((int) $account['contact_id'], $contact_ids, true)
        : in_array((int) $account['id'], $alike, true);
}

/**
 * The accounts that carry the person's name together with their e-mail
 * address, phone number or full postal address. None of them is enough
 * alone. The measure is the one of other people's orders
 * (pg_privacy_gift_matches()). Pure but for the shop's countries.
 *
 * @param array[]  $accounts  erp_accounts rows
 * @param string[] $names     the person's
 * @param string[] $emails    the person's
 * @param array    $values    pg_privacy_gift_values()
 * @param string   $site      the shop's country
 * @return int[]
 */
function pg_privacy_accounts_alike(array $accounts, array $names, array $emails, array $values, $site)
{
    $rows = array();
    $alike = array();

    foreach ($accounts as $account) {
        $rows[(int) $account['id']] = array(
            'ship_to_name' => $account['title'],
            'phone_number' => $account['phone'],
            'address_1'    => $account['address'],
            'district'     => $account['district'],
            'city'         => $account['city'],
            'state'        => $account['state'] ?? '',
            'zip_code'     => $account['postcode'],
            'country'      => $account['country_code'],
            'email'        => mb_strtolower(trim((string) $account['email']), 'UTF-8'),
        );
    }

    $emails = pg_email_spellings($emails);

    foreach (pg_privacy_gift_named($rows, $names) as $id => $row) {
        if (in_array($row['email'], $emails, true)) {
            $alike[] = $id;
        }
    }

    return array_values(array_unique(array_merge($alike, array_keys(pg_privacy_gift_matches($rows, $names, $values, $site)))));
}

/**
 * The ERP accounts a person's contacts, orders and addresses lead to: their
 * own, and those left out. Never the shared walk-in account of counter
 * sales: its documents are every walk-in customer's.
 *
 * @param array $found  pg_privacy_export_find()
 * @param array $scope  meant, contact_ids, user_ids, emails, order_ids and
 *                      audit_ids of pg_privacy_erase_scope()
 * @return array  own, left: ids
 */
function pg_privacy_person_accounts(array $found, array $scope)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_people.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_old_numbers.php');

    $contact_ids = _pg_privacy_export_ids($scope['contact_ids']);
    $ids = _pg_privacy_export_column(array_values($found['contacts']), 'erp_account_id');

    if ($scope['order_ids'] && pg_schema_has('orders', 'erp_account_id')) {
        $ids = array_merge($ids, (array) db_values("SELECT DISTINCT erp_account_id FROM orders WHERE " . _pg_privacy_export_in('id', $scope['order_ids'])));
    }

    // Of an address several people share, those that name one who is not
    // meant are nobody's question here: they are neither theirs nor counted.
    $where = _pg_privacy_export_any(array(
        _pg_privacy_export_in('id', _pg_privacy_export_ids($ids)),
        pg_privacy_scope_contact_rows('erp_accounts', $scope),
        pg_privacy_address_where('erp_accounts', 'email', $scope['emails'], $scope['meant']),
    ));
    $out = array('own' => array(), 'left' => array());

    if ($where === '') {
        return $out;
    }

    $walkin = defined('ERP_WALKIN_ACCOUNT_ID') ? (int) ERP_WALKIN_ACCOUNT_ID : 0;
    $accounts = (array) db_items("SELECT * FROM erp_accounts WHERE (id <> '" . $walkin . "') AND " . $where . " ORDER BY id");

    $cards = array_column(array_values($found['contacts']), 'erp_account_id', 'id');

    // One an earlier holder of the number left is linked to no contact; one
    // the person's contact names is theirs whatever its day.
    foreach ($accounts as $index => $account) {
        if ((int) ($cards[(int) $account['contact_id']] ?? 0) === (int) $account['id']) {
            continue;
        }

        $accounts[$index]['contact_id'] = pg_privacy_held_contact('erp_accounts', $account, pg_privacy_held_meant(array(), $found));
    }

    $live = _pg_privacy_people_live('contacts', 'id', array_column($accounts, 'contact_id'));
    $loose = array_filter($accounts, function ($account) use ($live) {
        return !empty($account['is_person']) && !in_array((int) $account['contact_id'], $live, true);
    });
    $alike = $loose ? pg_privacy_accounts_loose($loose, $found, $scope) : array();

    foreach ($accounts as $account) {
        $own = pg_privacy_account_is_own($account, $live, $contact_ids, $alike);
        $out[$own ? 'own' : 'left'][] = (int) $account['id'];
    }

    return $out;
}

/**
 * Of the accounts linked to no contact, those that are the person's by what
 * they say (pg_privacy_accounts_alike()). One that the contact of somebody
 * else still names (contacts.erp_account_id, the copy of the link) is not.
 * The orders that only their account placed are not asked: such a bill may
 * be somebody else's.
 *
 * @param array[] $accounts  erp_accounts rows
 * @param array   $found     pg_privacy_export_find()
 * @param array   $scope     see pg_privacy_person_accounts()
 * @return int[]
 */
function pg_privacy_accounts_loose(array $accounts, array $found, array $scope)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_copied_texts.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_gift_recipients.php');

    $contact_ids = _pg_privacy_export_ids($scope['contact_ids']);
    $others = array();

    foreach ((array) db_items("SELECT id, erp_account_id FROM contacts WHERE " . _pg_privacy_export_in('erp_account_id', _pg_privacy_export_ids(array_column($accounts, 'id')))) as $contact) {
        if (!in_array((int) $contact['id'], $contact_ids, true)) {
            $others[] = (int) $contact['erp_account_id'];
        }
    }

    $named = $scope['order_ids'] ? pg_privacy_erase_named_orders_where($scope) : '';
    $scope['order_ids'] = ($named !== '')
        ? _pg_privacy_export_ids((array) db_values("SELECT id FROM orders WHERE " . _pg_privacy_export_in('id', $scope['order_ids']) . " AND " . $named)) : array();

    // The names ticked say more than the bills of a person without a contact.
    $names = $scope['meant']['names'] ?? array();
    $bills = $names ? array('order_ids' => array()) : array();
    $scope['names'] = pg_privacy_names_kept(array_merge($names, pg_privacy_person_names($found, $bills + $scope)));

    $site = pg_sms_site_country();

    return array_values(array_diff(pg_privacy_accounts_alike($accounts, $scope['names'], $scope['emails'], pg_privacy_gift_person($scope, $found, $site), $site), $others));
}

/**
 * The notice of a screen that found nothing to copy or erase: the accounts
 * left out where there are some, as they may be the person's. Pure but for
 * lang().
 *
 * @param int $count  accounts left out
 * @param int $old    records of a deleted contact's number left out
 * @return string  markup
 */
function pg_privacy_accounts_none_html($count, $old = 0)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_old_numbers.php');
    $left = trim(pg_privacy_accounts_left_text($count) . ' ' . pg_privacy_old_left_text($old));

    return ($left !== '')
        ? '<div class="alert theme-warning">' . h(lang('Nothing was found that is surely this person\'s.') . ' ' . $left) . '</div>'
        : '<div class="alert theme-info">' . h(lang('The site keeps nothing for this person.')) . '</div>';
}

/**
 * The sentence for the accounts left out; '' for none. Pure but for lang().
 *
 * @param int $count
 * @return string
 */
function pg_privacy_accounts_left_text($count)
{
    if ((int) $count <= 0) {
        return '';
    }

    return (((int) $count === 1)
        ? lang('1 current account found with this person is left out: it is a company\'s, somebody else\'s, or cannot be told to be theirs.')
        : lang(array('string' => '{var:1} current accounts found with this person are left out: they are a company\'s, somebody else\'s, or cannot be told to be theirs.', 'vars' => array(pg_format_number((int) $count, 0)))))
        . ' ' . lang('If a private person\'s account is theirs, link it to their contact and look again.');
}

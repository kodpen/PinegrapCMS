<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what a proposed change of an ERP account (kind erp_account of
 * ws_change_types()) does beside the account's own fields: the contact it
 * stands for, its discount rate and the account whose prices it uses.
 *
 * Each is written by the function its ERP screen uses
 * (erp_account_link_contact(), erp_account_discount_save(),
 * erp_account_price_pointer_save()), with erp_account_save() in one database
 * transaction, so an account that cannot be finished is not left half made.
 * What the four refuse is asked before the first write, when the change is
 * proposed and again right before it is written.
 *
 * What a new account takes from its contact's card is not kept in the change:
 * a stored change is read whole by an assistant, a second opinion and other
 * places, and an e-mail address, a telephone, an address and a tax number are
 * only for a reader the ERP shows the contact's card to
 * (erp_contact_search_scope()). The change keeps which fields are filled
 * (`card`) and a fingerprint of their values (`card_mark`); the values are
 * read from the contact again for the card and at the press, where a contact
 * changed since is refused: what the card showed is what is written.
 *
 * Loaded by the lines of changes.php that meet the kind.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The key what the contact's card fills travels under to the writer. */
define('WS_CHANGE_EA_CARD', 'contact_card');

/**
 * The fields written by a function of their own, in the order they are
 * written. Pure.
 *
 * @return string[]
 */
function ws_change_ea_fields()
{
    return array('contact_id', 'price_account_id', 'discount_rate');
}

/**
 * The account fields a contact's card can fill, beside the name. Pure.
 *
 * @return string[]
 */
function ws_change_ea_card_names()
{
    return array('email', 'phone', 'address', 'district', 'city', 'state', 'postcode', 'country_code', 'tax_number', 'tax_office');
}

/**
 * The ERP's own functions, loaded where the module is on.
 *
 * @return bool
 */
function ws_change_ea_load()
{
    if (!defined('ERP_ENABLED') || !ERP_ENABLED) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');

    return true;
}

/**
 * How much of a contact the ERP shows a person of the Workspace:
 * erp_contact_search_scope(), which reads an account's rights by the names
 * of the user row, where a viewer (ws_viewer()) holds them by its own.
 *
 * @param array|null $viewer
 * @param int        $contact_id
 * @return string all, names or none
 */
function ws_change_ea_scope($viewer, $contact_id)
{
    if (!is_array($viewer) || !isset($viewer['id'], $viewer['role'])) {
        return 'none';
    }

    return erp_contact_search_scope(array(
        'id'                  => (int) $viewer['id'],
        'role'                => (int) $viewer['role'],
        'manage_erp'          => !empty($viewer['erp']),
        'manage_erp_readonly' => !empty($viewer['erp_readonly']),
        'manage_contacts'     => !empty($viewer['contacts']),
    ), (int) $contact_id);
}

/**
 * The one id a proposed list holds: 0 for none, which unlinks the contact or
 * leaves the account its own prices. Pure.
 *
 * @param mixed $value
 * @return int -1 for more than one
 */
function ws_change_ea_one($value)
{
    $ids = array_values((array) $value);

    return (count($ids) > 1) ? -1 : (int) ($ids[0] ?? 0);
}

/**
 * A new account's fields completed from its contact: the name, and whether it
 * is a person, for whoever may choose the contact; the rest of the card only
 * for a person the ERP shows it to. What the proposal says itself stays.
 *
 * @param array|null $asker the person the change is proposed to
 * @param array[]    $list  name, from, to
 * @return array error ('' when fine), list
 */
function ws_change_ea_fill($asker, $list)
{
    $values = array_column($list, 'to', 'name');
    $contact_id = ws_change_ea_one($values['contact_id'] ?? array());

    if ($contact_id <= 0) {
        // Nothing named, or more than one, which the check refuses.
        return array('error' => '', 'list' => $list);
    }

    if (!ws_change_ea_load()) {
        return array('error' => lang('The ERP module is off.'), 'list' => $list);
    }

    $scope = ws_change_ea_scope($asker, $contact_id);
    $contact = in_array($scope, array('all', 'names'), true) ? erp_account_data_from_contact($contact_id) : null;

    if ($contact === null) {
        return array('error' => lang('The contact could not be found.'), 'list' => $list);
    }

    // The contact of an account needs no second one, whatever else the
    // proposal lacks.
    $taken = ws_change_ea_contact_refusal('create', 0, $contact_id);

    if ($taken !== '') {
        return array('error' => $taken, 'list' => $list);
    }

    if (trim((string) ($values['title'] ?? '')) === '') {
        // A contact with neither a name nor a company gives "#5".
        if ($contact['title'] === '#' . $contact_id) {
            return array('error' => lang('This contact has no name and no company. Give the account a name (title).'), 'list' => $list);
        }

        array_unshift($list, array('name' => 'title', 'from' => null, 'to' => mb_substr((string) $contact['title'], 0, 255)));
    }

    if (!array_key_exists('is_person', $values)) {
        $list[] = array('name' => 'is_person', 'from' => null, 'to' => (bool) $contact['is_person']);
    }

    if ($scope === 'all') {
        $card = ws_change_ea_card($values, $contact_id)['card'];
        $mark = ws_change_ea_mark($contact_id, $card);

        foreach ($list as $index => $item) {
            if (($item['name'] === 'contact_id') && ($mark !== '')) {
                $list[$index]['card'] = array_keys($card);
                $list[$index]['card_mark'] = $mark;
            }
        }
    }

    return array('error' => '', 'list' => $list);
}

/**
 * What the contact's card fills of a new account, as the account screen fills
 * its form (erp_account_data_filled_from_contact()).
 *
 * @param array $values     the change's own values
 * @param int   $contact_id
 * @return array card (field => value), left (why something was not filled in)
 */
function ws_change_ea_card($values, $contact_id)
{
    $data = array();

    foreach (ws_change_ea_card_names() as $name) {
        $data[$name] = trim((string) ($values[$name] ?? ''));
    }

    if ($data['country_code'] === '') {
        $data['country_code'] = erp_default_country_code();
    }

    $left = '';
    $filled = erp_account_data_filled_from_contact($data, $contact_id, $left);
    $card = array();

    foreach (ws_change_ea_card_names() as $name) {
        $value = trim((string) ($filled[$name] ?? ''));

        if (($value !== '') && ($value !== $data[$name])) {
            $card[$name] = $value;
        }
    }

    return array('card' => $card, 'left' => (string) $left);
}

/**
 * The fingerprint of what a contact's card fills, under the site's key, so
 * the stored one tells nobody a telephone or a tax number by trying them.
 * With no key nothing can be compared at the press, and nothing is filled.
 *
 * @param int         $contact_id
 * @param array       $card field => value
 * @param string|null $key  ENCRYPTION_KEY when null
 * @return string '' for nothing filled, or without a key
 */
function ws_change_ea_mark($contact_id, $card, $key = null)
{
    $key = (string) (($key === null) ? (defined('ENCRYPTION_KEY') ? ENCRYPTION_KEY : '') : $key);

    return (empty($card) || ($key === ''))
        ? ''
        : hash_hmac('sha256', 'erp_account_card:' . (int) $contact_id . ':' . json_encode($card, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR), $key);
}

/**
 * What the stored contact of a change fills now.
 *
 * @param array $item   the stored contact_id field
 * @param array $values the change's own values
 * @return array|null field => value; null when it is not what was proposed
 */
function ws_change_ea_card_now($item, $values)
{
    $contact_id = ws_change_ea_one($item['to'] ?? array());
    $card = ($contact_id > 0) ? ws_change_ea_card($values, $contact_id)['card'] : array();
    $mark = ws_change_ea_mark($contact_id, $card);

    return (($mark !== '') && hash_equals((string) ($item['card_mark'] ?? ''), $mark)) ? $card : null;
}

/**
 * Why the contact cannot be the account's.
 *
 * @param string $action
 * @param int    $account_id 0 for a new one
 * @param int    $contact_id
 * @return string '' when it can
 */
function ws_change_ea_contact_refusal($action, $account_id, $contact_id)
{
    if ((int) db_value("SELECT COUNT(*) FROM contacts WHERE id = '" . (int) $contact_id . "'") === 0) {
        return lang('The contact could not be found.');
    }

    // Whoever proposes or applies this kind reads every account
    // (ws_change_allowed()), so the account may be named.
    $other = erp_account_contact_other($contact_id, $account_id);

    if (!is_array($other) || empty($other)) {
        return '';
    }

    return ($action === 'create')
        ? lang(array('string' => 'This contact already has the account #{var:1} ({var:2}). Propose a change of that account instead.', 'vars' => array((int) $other['id'], (string) $other['title'])))
        : lang(array('string' => 'This contact is already linked to the account "{var:1}". Unlink it there first.', 'vars' => (string) $other['title']));
}

/**
 * Why a change of an account cannot be written: what its contact, its
 * discount and its price list refuse, and, where one of them is named or the
 * account is new, its address and tax number too, so nothing is refused after
 * the first write.
 *
 * @param array|null $viewer the person who proposes or applies it
 * @param string     $action
 * @param array|null $record the account, null for a new one
 * @param array      $values name => value
 * @return string '' when it can be written
 */
function ws_change_ea_refusal($viewer, $action, $record, $values)
{
    $given = array_intersect(ws_change_ea_fields(), array_keys((array) $values));

    if (!in_array($action, array('create', 'update'), true)
        || (empty($given) && ($action !== 'create') && !array_key_exists('country_code', (array) $values))) {
        return '';
    }

    if (!ws_change_ea_load()) {
        return lang('The ERP module is off.');
    }

    // Only the change's own country: one its contact's card fills in is the
    // card's, read as the account screen reads it.
    $refusal = erp_account_country_refusal((string) ($values['country_code'] ?? ''), is_array($record) ? (string) ($record['country_code'] ?? '') : '');

    if ($refusal !== '') {
        return $refusal;
    }

    if (empty($given) && ($action !== 'create')) {
        return '';
    }

    $id = is_array($record) ? (int) $record['id'] : 0;
    $values += (array) ($values[WS_CHANGE_EA_CARD] ?? array());

    if (in_array('contact_id', $given, true)) {
        $contact_id = ws_change_ea_one($values['contact_id']);

        if ($contact_id < 0) {
            return lang('contact_id is one contact.');
        }

        if (($contact_id > 0) && !in_array(ws_change_ea_scope($viewer, $contact_id), array('all', 'names'), true)) {
            return lang('The contact could not be found.');
        }

        $refusal = ($contact_id > 0) ? ws_change_ea_contact_refusal($action, $id, $contact_id) : '';

        if ($refusal !== '') {
            return $refusal;
        }
    }

    if (in_array('price_account_id', $given, true)) {
        $target = ws_change_ea_one($values['price_account_id']);

        if ($target < 0) {
            return lang('price_account_id is one current account.');
        }

        if (!erp_shared_prices_ready()) {
            return lang('Shared prices are not available until the site is updated.');
        }

        $refusal = erp_account_price_pointer_check($id, $target);

        if ($refusal !== '') {
            return $refusal;
        }
    }

    if (in_array('discount_rate', $given, true)) {
        if (!erp_price_lists_ready()) {
            return lang('Account prices come with the software update; run the update to use them.');
        }

        if (erp_account_discount_rate_parse($values['discount_rate']) === null) {
            return lang(array('string' => 'Enter a discount from 0 to 100, such as {var:1}.', 'vars' => array(pg_format_number(12.5, 1))));
        }
    }

    if (erp_account_address_too_long((string) ($values['address'] ?? ''))) {
        return lang(array('string' => 'The address can be at most {var:1} characters long.', 'vars' => array(erp_account_address_max())));
    }

    if (trim((string) ($values['tax_number'] ?? '')) === '') {
        return '';
    }

    $tax = erp_tax_number_check((string) $values['tax_number'], (string) ($values['country_code'] ?? ($record['country_code'] ?? erp_default_country_code())));

    if ($tax['error'] !== '') {
        return $tax['error'];
    }

    $taken = ($tax['value'] !== '') ? erp_account_by_tax_number($tax['value'], $id, true) : null;

    return (is_array($taken) && !empty($taken))
        ? lang(array('string' => 'An account with this tax number already exists (#{var:1}).', 'vars' => (int) $taken['id']))
        : '';
}

/**
 * The values of a proposal as the person who applies it writes them: with
 * what the contact's card filled, which only a person the ERP shows that card
 * to may put into an account.
 *
 * @param array   $viewer
 * @param array[] $fields the stored fields
 * @param array   $values name => value
 * @return array error ('' when fine), values
 */
function ws_change_ea_press($viewer, $fields, $values)
{
    foreach ($fields as $item) {
        if ((($item['name'] ?? '') !== 'contact_id') || empty($item['card'])) {
            continue;
        }

        if (!ws_change_ea_load() || (ws_change_ea_scope($viewer, ws_change_ea_one($item['to'])) !== 'all')) {
            return array('error' => lang('You may not read this contact\'s card any more, and the account is filled in from it. Ask for the account again.'), 'values' => $values);
        }

        $card = ws_change_ea_card_now($item, $values);

        if ($card === null) {
            return array('error' => lang('What the contact\'s card fills has changed since this was proposed. Ask for the account again.'), 'values' => $values);
        }

        $values[WS_CHANGE_EA_CARD] = $card;
    }

    return array('error' => '', 'values' => $values);
}

/**
 * The values split for the writer: the account's own fields, the card's
 * under them, and the ones written by a function of their own. Pure.
 *
 * @param array $values name => value
 * @return array own (name => value), links (name => value)
 */
function ws_change_ea_split($values)
{
    $links = array_intersect_key($values, array_flip(ws_change_ea_fields()));
    $own = array_diff_key($values, $links, array(WS_CHANGE_EA_CARD => 1));

    return array('own' => $own + (array) ($values[WS_CHANGE_EA_CARD] ?? array()), 'links' => $links);
}

/**
 * Saves the account and, in the same transaction, its contact, whose prices
 * it uses and its discount, in the order its screens write them. Refused or
 * failed at any of them, nothing of it stays.
 *
 * @param array $data  for erp_account_save()
 * @param array $links ws_change_ea_split()
 * @return array success, id, error, as erp_account_save() gives them
 */
function ws_change_ea_save($data, $links)
{
    // The account's fields alone: one write.
    if (empty($links)) {
        return erp_account_save($data);
    }

    $undo = function ($error) {
        erp_tx_rollback();

        return array('success' => false, 'id' => 0, 'error' => ((string) $error !== '') ? (string) $error : lang('The account could not be saved.'));
    };

    if (!erp_tx_begin()) {
        return array('success' => false, 'id' => 0, 'error' => erp_tx_error());
    }

    $id = (int) ($data['id'] ?? 0);
    $new = ($id === 0);
    $linked = array_key_exists('contact_id', $links);
    $contact_id = $linked ? ws_change_ea_one($links['contact_id']) : 0;

    if ($contact_id > 0) {
        // Held until the end, so two proposals applied at the same moment do
        // not both give the contact an account: the second waits here and
        // reads what the first wrote.
        erp_query("SELECT id FROM contacts WHERE id = '" . $contact_id . "' FOR UPDATE");
        $other = erp_account_contact_other($contact_id, $id);

        if (is_array($other) && !empty($other)) {
            $refusal = ws_change_ea_contact_refusal($new ? 'create' : 'update', $id, $contact_id);

            return $undo(($refusal !== '') ? $refusal : lang('This contact was given another account a moment ago.'));
        }
    }

    // An account that is there is linked first, as its screen does.
    if ($linked && !$new) {
        $done = ws_change_ea_link($id, $contact_id);

        if (empty($done['success'])) {
            return $undo($done['error']);
        }
    }

    if ($linked && $new) {
        $data['contact_id'] = $contact_id;
    }

    $saved = erp_account_save($data);

    if (empty($saved['success'])) {
        return $undo($saved['error'] ?? '');
    }

    $id = (int) ($saved['id'] ?? $id);

    if ($new && ($contact_id > 0)) {
        $done = ws_change_ea_link($id, $contact_id);

        if (empty($done['success'])) {
            return $undo($done['error']);
        }
    }

    if (array_key_exists('price_account_id', $links)) {
        $done = erp_account_price_pointer_save($id, ws_change_ea_one($links['price_account_id']));

        if (empty($done['success'])) {
            return $undo($done['error']);
        }
    }

    if (array_key_exists('discount_rate', $links)) {
        $done = erp_account_discount_save($id, (string) $links['discount_rate']);

        if (empty($done['success'])) {
            return $undo($done['error']);
        }
    }

    if (!erp_tx_commit()) {
        return $undo(erp_db_error());
    }

    return array('success' => true, 'error' => '', 'id' => $id) + $saved;
}

/**
 * The contact's link, both sides of it: erp_account_link_contact() answers
 * for the account's side alone, and a contact that does not point back would
 * keep the half of a link.
 *
 * @param int $account_id
 * @param int $contact_id 0 to unlink
 * @return array success, error
 */
function ws_change_ea_link($account_id, $contact_id)
{
    $done = erp_account_link_contact($account_id, $contact_id);

    if (empty($done['success']) || ($contact_id <= 0)) {
        return $done;
    }

    return ((int) db_value("SELECT erp_account_id FROM contacts WHERE id = '" . (int) $contact_id . "'") === (int) $account_id)
        ? $done
        : array('success' => false, 'error' => lang('The contact could not be linked to the account.'));
}

/**
 * A discount rate as the card shows it, null for another field.
 *
 * @param string $type
 * @param string $name
 * @param mixed  $value
 * @return string|null
 */
function ws_change_ea_show($type, $name, $value)
{
    if (((string) $type !== 'erp_account') || ((string) $name !== 'discount_rate') || !is_numeric($value)) {
        return null;
    }

    $decimals = strlen(rtrim(substr(strrchr(number_format((float) $value, 3, '.', ''), '.'), 1), '0'));

    return lang(array('string' => '{var:1}%', 'vars' => array(pg_format_number((float) $value, $decimals))));
}

/**
 * The contact or the account a row of the card names, for one reader: an
 * account by its number and name, a contact by its name where the ERP shows
 * it to them, else by its number, as is a number that was an earlier holder's
 * on the day of the account or, for the new one, of the proposal. A link only
 * where the reader may open the contact.
 *
 * @param array  $viewer
 * @param string $name   contact_id or price_account_id
 * @param array  $item   the stored {name, from, to}
 * @param array  $entry  the row (ws_changes_map())
 * @param array  $refs   ws_refs_resolve()
 * @param array  $row    the change: record_id, created_at
 * @return array the row
 */
function ws_change_ea_entry($viewer, $name, $item, $entry, $refs, $row)
{
    $erp = ws_change_ea_load();

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_account.php');

    $holds = function ($id, $stored) use ($row) {
        return $stored ? pg_contact_account_had((int) $row['record_id'], $id) : pg_contact_since_holds($id, (int) $row['created_at']);
    };

    $named = function ($ids, $stored) use ($viewer, $name, $erp, $holds) {
        $ids = array_filter(array_map('intval', (array) $ids));

        if (empty($ids)) {
            return ($name === 'price_account_id') ? lang('Its own prices') : lang('(empty)');
        }

        return implode(', ', array_map(function ($id) use ($viewer, $name, $erp, $holds, $stored) {
            $title = '';

            if ($erp && ($name === 'price_account_id')) {
                $title = trim((string) db_value("SELECT title FROM erp_accounts WHERE id = '" . $id . "'"));

                return '#' . $id . (($title !== '') ? ' ' . $title : '');
            }

            if ($erp && in_array(ws_change_ea_scope($viewer, $id), array('all', 'names'), true) && $holds($id, $stored)) {
                $contact = erp_account_data_from_contact($id);
                $title = is_array($contact) ? trim((string) $contact['title']) : '';
            }

            return ($title !== '') ? $title : '#' . $id;
        }, $ids));
    };

    $entry['to'] = $named($item['to'] ?? array(), false);
    $entry['from'] = ($entry['from'] !== '') ? $named($item['from'] ?? array(), true) : '';

    foreach ((array) ($item['to'] ?? array()) as $id) {
        if (($name === 'contact_id') && (((string) ($refs['contact:' . (int) $id]['url'] ?? '') === '') || !$holds((int) $id, false))) {
            $entry['html'] = '';
        }
    }

    if (empty($item['to'])) {
        $entry['html'] = '';
    }

    return $entry;
}

/**
 * The rows of what a new account takes from its contact's card: each value
 * for a reader the ERP shows the card to while the change waits, the names of
 * the fields alone for another, for an application without the contacts scope
 * and once the card says something else.
 *
 * @param array   $viewer
 * @param array[] $fields the stored fields
 * @return array[] rows of the card
 */
function ws_change_ea_card_rows($viewer, $fields)
{
    $labels = ws_change_types()['erp_account']['fields'];
    $rows = array();

    foreach ($fields as $item) {
        if ((($item['name'] ?? '') !== 'contact_id') || empty($item['card'])) {
            continue;
        }

        $reads = ws_change_ea_load() && (ws_change_ea_scope($viewer, ws_change_ea_one($item['to'])) === 'all')
            && ws_change_kind_read('contact', $viewer['record_scopes'] ?? null) && ws_change_kind_read('contact', ws_change_reader_scopes());
        $card = $reads ? ws_change_ea_card_now($item, array_column($fields, 'to', 'name')) : null;
        $names = array();

        foreach (array_intersect(ws_change_ea_card_names(), (array) $item['card']) as $name) {
            $names[] = $labels[$name][2];

            if ($card !== null) {
                $rows[] = array('name' => 'card_' . $name, 'label' => $labels[$name][2], 'from' => '', 'to' => ws_change_show('erp_account', $name, $card[$name] ?? ''), 'html' => '');
            }
        }

        if (($card === null) && $names) {
            $rows[] = array('name' => 'card', 'label' => lang('Taken from the contact\'s card'), 'from' => '', 'to' => implode(', ', $names), 'html' => '');
        }
    }

    return $rows;
}

/**
 * What the card of a waiting change says beside its values: that the price
 * list it sets has no effect, and what the contact's card could not fill.
 *
 * @param array   $viewer
 * @param string  $action
 * @param int     $account_id 0 for a new one
 * @param array[] $fields     the stored fields
 * @return string
 */
function ws_change_ea_warning($viewer, $action, $account_id, $fields)
{
    $values = array_column((array) $fields, 'to', 'name');

    if (!array_intersect(ws_change_ea_fields(), array_keys($values)) || !ws_change_ea_load()) {
        return '';
    }

    $said = array();
    $record = ((int) $account_id > 0) ? db_item("SELECT * FROM erp_accounts WHERE id = '" . (int) $account_id . "'") : array();
    $record = is_array($record) ? $record : array();
    $was = (int) ($record['price_account_id'] ?? 0);
    $pointer = array_key_exists('price_account_id', $values) ? ws_change_ea_one($values['price_account_id']) : $was;
    $rate = (float) ($values['discount_rate'] ?? ($record['discount_rate'] ?? 0));
    // Its own prices or discount stop counting under another account's, and
    // neither counts on a supplier's account.
    $sets = (array_key_exists('discount_rate', $values) && ($rate > 0)) || (array_key_exists('price_account_id', $values) && ($pointer > 0));
    $kind = (string) ($values['kind'] ?? ($record['kind'] ?? 'customer'));
    $holds = ($rate > 0) || (((int) $account_id > 0) && (erp_account_price_count((int) $account_id) > 0));

    if ($sets && (($kind === 'supplier') || $holds)) {
        $said[] = erp_account_price_list_refusal(array(
            // A new account has no number yet, and any but the other one's
            // reads as an account that uses another's prices.
            'id'               => ((int) $account_id > 0) ? (int) $account_id : $pointer + 1,
            'kind'             => $kind,
            'price_account_id' => $pointer,
        ));
    }

    $contact_id = ($action === 'create') ? ws_change_ea_one($values['contact_id'] ?? array()) : 0;

    if (($contact_id > 0) && (ws_change_ea_scope($viewer, $contact_id) === 'all') && ws_change_kind_read('contact', ws_change_reader_scopes())) {
        $said[] = ws_change_ea_card($values, $contact_id)['left'];
    }

    return implode(' ', array_filter($said));
}

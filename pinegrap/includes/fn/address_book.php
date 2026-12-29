<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The one writer of a member's address book: the website's form
 * (update_address_book.php), its Remove question (remove_recipient.php) and
 * the storefront API check and save an address here.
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
 * Checks the values of an address on a liveform and marks what is refused.
 *
 * @param object     $liveform
 * @param array|null $controls     the fields the caller gave; null for a form
 *                                 with every field. Only these are required
 * @param int        $user_id      the account the address book belongs to
 * @param int        $id           the entry being changed, 0 for a new one
 * @param int        $address_type 1 when the form asks for the address type
 * @return bool nothing was refused
 */
function pg_address_book_check($liveform, $controls, $user_id, $id, $address_type)
{
    pg_widget_load('account');

    // The salutation is one of the pick list's values or none.
    pg_liveform_salutation_values($liveform, array('salutation'));

    $liveform->validate_required_field('ship_to_name', lang(array('string' => '{var:1} is required.', 'vars' => array(lang('Ship to Name')))));

    $country = (string) $liveform->get_field_value('country');

    foreach (array(
        'first_name' => lang('First Name is required.'),
        'last_name'  => lang('Last Name is required.'),
        'address_1'  => lang('Address 1 is required.'),
        'city'       => pg_address_required_error('city', $country),
        'country'    => lang('Country is required.')) as $field => $message) {
        if (pg_sw_posted_control($controls, $field)) {
            $liveform->validate_required_field($field, $message);
        }
    }

    if ($country !== '') {
        // A country with states in this system asks for one.
        if (pg_sw_posted_control($controls, 'state') && db_value(
            "SELECT states.id FROM states
            LEFT JOIN countries ON countries.id = states.country_id
            WHERE countries.code = '" . e($country) . "'
            LIMIT 1")) {
            $liveform->validate_required_field('state', pg_address_required_error('state', $country));
        }

        if (pg_sw_posted_control($controls, 'zip_code') && db_value(
            "SELECT zip_code_required FROM countries WHERE code = '" . e($country) . "'")) {
            $liveform->validate_required_field('zip_code', pg_address_required_error('zip', $country));
        }
    }

    // A text longer than its column would lose its end in the database. After
    // the required fields: a required check takes back the error of a field
    // that holds a value.
    pg_address_liveform_lengths($liveform);

    if ($address_type == 1) {
        $liveform->validate_required_field('address_type', lang(array('string' => '{var:1} is required.', 'vars' => array(lang('Address Type')))));
    }

    // Two entries of one book never share a ship to name.
    $result = db_q("SELECT id FROM address_book WHERE (user = ?) AND (id != ?) AND (ship_to_name = ?)", array(
        (string) $user_id,
        (string) (int) $id,
        (string) $liveform->get_field_value('ship_to_name'))) or output_error('Query failed.');

    if (mysqli_num_rows($result) > 0) {
        $liveform->mark_error('ship_to_name', lang('That ship to name is already in use. Please enter a different ship to name.'));
        $liveform->assign_field_value('ship_to_name', '');
    }

    return !$liveform->check_form_errors();
}

/**
 * Saves an address pg_address_book_check() accepted. A new one gets every
 * column; a change writes the ship to name and the fields the caller gave.
 *
 * @param object     $liveform
 * @param array|null $controls     as pg_address_book_check()
 * @param int        $user_id
 * @param int        $id           0 for a new entry
 * @param int        $address_type 1 when the form asks for the address type
 * @return int the entry's id, 0 when it could not be saved
 */
function pg_address_book_save($liveform, $controls, $user_id, $id, $address_type)
{
    pg_widget_load('account');
    $id = (int) $id;
    $values = array();

    foreach (array('salutation', 'first_name', 'last_name', 'company', 'address_1', 'address_2',
        'city', 'state', 'zip_code', 'country', 'phone_number') as $column) {
        if (($id === 0) || pg_sw_posted_control($controls, $column)) {
            $values[$column] = (string) $liveform->get_field_value($column);
        }
    }

    if (($id === 0) || ($address_type == 1)) {
        $values['address_type'] = (string) $liveform->get_field_value('address_type');
    }

    $values['ship_to_name'] = (string) $liveform->get_field_value('ship_to_name');
    $columns = array_keys($values);

    if ($id > 0) {
        $result = db_q("UPDATE address_book SET " . implode(' = ?, ', $columns) . " = ? WHERE id = ? AND user = ?",
            array_merge(array_values($values), array((string) $id, (string) $user_id)));

        return $result ? $id : 0;
    }

    $result = db_q("INSERT INTO address_book (" . implode(', ', $columns) . ", user) VALUES (" . str_repeat('?, ', count($columns)) . "?)",
        array_merge(array_values($values), array((string) $user_id)));

    return $result ? (int) mysqli_insert_id(db::$con) : 0;
}

/**
 * Removes an entry of the account's address book. A subscription delivered
 * there goes back to its first order's address by itself
 * (pg_subscription_address_of()).
 *
 * @param int $id
 * @param int $user_id
 * @return bool
 */
function pg_address_book_delete($id, $user_id)
{
    return (bool) db_q("DELETE FROM address_book WHERE id = ? AND user = ?", array((string) (int) $id, (string) (int) $user_id));
}

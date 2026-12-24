<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Who a contact is: the fields of which one has to be filled, and what a
 * contact with none of them is refused with. The contact screens and the
 * contact list's cells (includes/forms/contact_form.php,
 * includes/fn/contact_list_edit.php) and a contact made in the Workspace
 * (ws_change_types(), includes/workspace/changes.php) ask it.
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

/**
 * The contacts columns that say who a contact is: one of them filled is
 * enough. Pure.
 *
 * @return string[]
 */
function pg_contact_identity_fields()
{
    return array(
        'first_name', 'last_name', 'nickname', 'company', 'email_address',
        'business_phone', 'home_phone', 'mobile_phone',
    );
}

/**
 * What a contact with none of pg_contact_identity_fields() is refused with.
 *
 * @return string
 */
function pg_contact_identity_message()
{
    return lang('Enter a name, a company, an e-mail address or a phone number.');
}

<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The campaign profile form, shared by the create and the edit screens
 * (add_email_campaign_profile.php, edit_email_campaign_profile.php): the
 * five field cards, the validation of a posted profile and the column
 * values it is saved with. The screens keep what differs: the edit screen
 * loads the record, checks the owner, fills the fields and offers delete;
 * the create screen prefills the plain text footer.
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
 * The actions that need commerce access (ECOMMERCE and USER_MANAGE_ECOMMERCE).
 *
 * @return array
 */
function pg_email_campaign_profile_commerce_actions()
{
    return array(
        'order_abandoned',
        'order_completed',
        'order_review_request',
        'order_shipped',
        'order_delivered',
        'product_ordered',
        'subscription_renewed',
        'subscription_failed',
        'subscription_cancelled',
        'subscription_price_changed',
        'subscription_updated',
    );
}

/**
 * The booking actions (includes/fn/booking_messages.php): tied to no record
 * and offered once the booking tables are in place, whatever the commerce
 * access.
 *
 * @return array
 */
function pg_email_campaign_profile_booking_actions()
{
    return array('booking_confirmed', 'booking_reminder', 'booking_rescheduled', 'booking_cancelled');
}

/**
 * The store credit actions (includes/fn/store_credit_mails.php): tied to no
 * record, they need commerce access like the order actions and are offered
 * once the upgrade has added them (pg_credit_mail_ready()).
 *
 * @return array
 */
function pg_email_campaign_profile_credit_actions()
{
    return array('credit_issued', 'credit_expiring');
}

/**
 * The actions of bought folder access (includes/fn/access_ending_mails.php):
 * tied to no record, they need commerce access like the order actions. Their
 * length is counted back from the last day of the access.
 *
 * @return array
 */
function pg_email_campaign_profile_access_actions()
{
    return array('access_ending');
}

/**
 * Whether an action needs commerce access: the order, product and
 * subscription actions, the store credit actions and those of bought access.
 * Pure.
 *
 * @param string $action
 * @return bool
 */
function pg_email_campaign_profile_action_needs_commerce($action)
{
    return in_array($action, pg_email_campaign_profile_commerce_actions(), true)
        || in_array($action, pg_email_campaign_profile_credit_actions(), true)
        || in_array($action, pg_email_campaign_profile_access_actions(), true);
}

/**
 * The contact group actions: one mail per contact put into the group the
 * profile names (pg_contact_group_joined_heard()), whatever the commerce
 * access. Offered once the upgrade has added the value to both action
 * columns (pg_email_campaign_profile_group_action_ready()).
 *
 * @return array
 */
function pg_email_campaign_profile_group_actions()
{
    return array('contact_group_joined');
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_campaign_schedule.php');

/**
 * Every action a campaign profile may have: the one list the form, the
 * import and the API check. The columns are plain text and store what they
 * are given, so a new action is added here and needs no migration step. Pure.
 *
 * @return string[]
 */
function pg_email_campaign_profile_actions()
{
    return array_merge(
        array('calendar_event_reserved', 'custom_form_submitted', 'email_campaign_sent'),
        pg_email_campaign_profile_commerce_actions(),
        pg_email_campaign_profile_booking_actions(),
        pg_email_campaign_profile_group_actions(),
        pg_email_campaign_profile_credit_actions(),
        pg_email_campaign_profile_access_actions()
    );
}

/**
 * Whether email_campaigns.action takes contact_group_joined: a list
 * (2026.11.0 before 11.0.170) that does not name it stores the action as '',
 * plain text takes it. Read once per request.
 *
 * @return bool
 */
function pg_email_campaign_profile_group_action_ready()
{
    static $ready = null;

    if ($ready === null) {
        $column = db_item("SHOW COLUMNS FROM email_campaigns WHERE Field = 'action'");
        $ready = is_array($column) && (preg_match("/^varchar\\(|'contact_group_joined'/i", (string) ($column['Type'] ?? '')) === 1);
    }

    return $ready;
}

/**
 * The contact groups the group picker offers: every group for a manager and
 * above, the groups given to the account for the user role; a group filled
 * by rules is named with its kind. The stored group stays listed.
 *
 * @param array $user      The signed-in user (validate_user())
 * @param int   $keep_id   The stored group
 * @return array  label => id, after the placeholder
 */
function pg_email_campaign_profile_group_options($user, $keep_id = 0)
{
    $kind = (function_exists('pg_audience_ready') && pg_audience_ready()) ? 'contact_groups.kind' : "''";

    if ((int) $user['role'] < 3) {
        $groups = db_items("SELECT contact_groups.id, contact_groups.name, " . $kind . " AS kind FROM contact_groups ORDER BY contact_groups.name");
    } else {
        $groups = db_items(
            "SELECT contact_groups.id, contact_groups.name, " . $kind . " AS kind
            FROM contact_groups
            LEFT JOIN users_contact_groups_xref ON (users_contact_groups_xref.contact_group_id = contact_groups.id) AND (users_contact_groups_xref.user_id = '" . (int) $user['id'] . "')
            WHERE (users_contact_groups_xref.user_id IS NOT NULL) OR (contact_groups.id = '" . (int) $keep_id . "')
            ORDER BY contact_groups.name");
    }

    $options = array('-' . lang(array('string' => 'Select {var:1}', 'vars' => array(lang('Contact Group')))) . '-' => '');

    foreach ((array) $groups as $group) {
        $label = pg_email_campaign_profile_group_label($group['name'], $group['kind']);

        // Two groups of one name stay two options.
        while (isset($options[$label])) {
            $label .= ' ';
        }

        $options[$label] = (string) $group['id'];
    }

    return $options;
}

/**
 * A contact group's label in the group picker, escaped: liveform prints a
 * select option's label as it is, so a name such as "Kids <5" broke the
 * option and markup in a name reached the page. Pure.
 *
 * @param string $name
 * @param string $kind  'dynamic' for a group filled by rules
 * @return string  HTML
 */
function pg_email_campaign_profile_group_label($name, $kind)
{
    $label = h((string) $name);

    if ((string) $kind === 'dynamic') {
        $label = lang(array('string' => '{var:1} (filled by rules)', 'vars' => array($label)));
    }

    return $label;
}

/**
 * The mail-merge fields the subscription actions fill in, as the form lists
 * them (pg_subscription_mail_fields(), the card reason only the mail of a failed
 * charge fills in, then the three of pg_subscription_price_mail_fields() only
 * the price change mail does).
 *
 * @return array field name => what it holds
 */
function pg_email_campaign_profile_subscription_fields()
{
    return array(
        'subscription_product' => lang('the subscribed product'),
        'subscription_quantity' => lang('how many of the product each delivery holds'),
        'subscription_amount' => lang('the amount of each charge'),
        'subscription_next_date' => lang('the date of the next charge'),
        'subscription_card_url' => lang('a link where the customer updates the card (failed charges)'),
        'subscription_card_reason' => lang('why the card has to be saved again, when the payment service does not have it any more (failed charges); a text that leaves it out gets it at its end'),
        'subscription_confirm_url' => lang('a link where the customer confirms the charge, only when the bank asks for it; empty for any other failed charge, so use it inside [[...||...]], where the text after || is then printed'),
        'order_number' => lang('the number of the renewal order (renewed)'),
        'subscription_new_amount' => lang('the new amount of each charge (price change)'),
        'subscription_new_date' => lang('the date the new amount takes effect (price change)'),
        'subscription_change_reason' => lang('why the amount or the next charge changes, when there is a reason to say; a text that leaves it out gets it at its end'),
    );
}

/**
 * The form field that holds the record an action is tied to; the profile
 * stores it in action_item_id.
 *
 * @param string $action
 * @return string  The field name, '' when the action is tied to no record
 */
function pg_email_campaign_profile_action_item_field($action)
{
    switch ($action) {
        case 'calendar_event_reserved':
            return 'calendar_event_id';

        case 'custom_form_submitted':
            return 'custom_form_page_id';

        case 'email_campaign_sent':
            return 'email_campaign_profile_id';

        case 'product_ordered':
            return 'product_id';

        case 'contact_group_joined':
            return 'contact_group_id';
    }

    return '';
}

/**
 * The mail-merge fields the order shipped and order delivered actions fill
 * in, as the form lists them (the order number, pg_shipment_merge_fields(),
 * and pg_stock_pickup_mail_fields() on the shipped one).
 *
 * @return array field name => what it holds
 */
function pg_email_campaign_profile_shipment_fields()
{
    return array(
        'order_number' => lang('the order number'),
        'tracking_numbers' => lang('the tracking numbers of the parcels the e-mail is about'),
        'carrier_name' => lang('the name of the carrier'),
        'tracking_url' => lang('a link where the customer follows the parcel'),
        'recipient_names' => lang('the names of the people the parcels go to, when the order goes to more than one address; empty when it goes to one'),
        'still_to_come' => lang('the pieces of the order that have not been sent yet, a pre-order with its day; empty when all of it was sent'),
        'pickup_place' => lang('where the customer collects the order (Order Shipped)'),
    );
}

/**
 * Which of the action-dependent rows the form opens with: the item picker
 * of the action, and the before/after + base pickers (calendar event
 * reserved), the fixed "before the last day" label (bought access) or the
 * fixed "after action" label (every other action, and no action yet).
 *
 * @param string $action
 * @return array  'calendar_event_id', 'custom_form_page_id',
 *                'email_campaign_profile_id', 'product_id',
 *                'contact_group_id', 'calendar_schedule', 'standard_schedule',
 *                'access_schedule' and the rows of an action's fields => 'show' or ''
 */
function pg_email_campaign_profile_action_rows($action)
{
    $rows = array(
        'calendar_event_id' => '',
        'custom_form_page_id' => '',
        'email_campaign_profile_id' => '',
        'product_id' => '',
        'contact_group_id' => '',
        'calendar_schedule' => '',
        'standard_schedule' => 'show',
        'access_schedule' => '',
        'subscription_fields' => '',
        'shipment_fields' => '',
        'booking_fields' => '',
        'credit_fields' => '',
        'access_fields' => '',
    );

    if (strpos((string) $action, 'subscription_') === 0) {
        $rows['subscription_fields'] = 'show';
    }

    if (in_array((string) $action, array('order_shipped', 'order_delivered'), true)) {
        $rows['shipment_fields'] = 'show';
    }

    if (in_array((string) $action, pg_email_campaign_profile_booking_actions(), true)) {
        $rows['booking_fields'] = 'show';
    }

    if (in_array((string) $action, pg_email_campaign_profile_credit_actions(), true)) {
        $rows['credit_fields'] = 'show';
    }

    if (in_array((string) $action, pg_email_campaign_profile_access_actions(), true)) {
        $rows['access_fields'] = 'show';
        $rows['access_schedule'] = 'show';
        $rows['standard_schedule'] = '';
    }

    $item_field = pg_email_campaign_profile_action_item_field($action);

    if ($item_field != '') {
        $rows[$item_field] = 'show';
    }

    if ($action == 'calendar_event_reserved') {
        $rows['calendar_schedule'] = 'show';
        $rows['standard_schedule'] = '';
    }

    return $rows;
}

/**
 * The action_item_id, schedule_period and schedule_base a profile is saved
 * with. Only a calendar event reservation takes its period and base from
 * the form; every other action is sent after the action.
 *
 * @param string $action
 * @param array  $fields  Form field name => posted value (the item fields
 *                        of the actions, schedule_period, schedule_base)
 * @return array  'action_item_id', 'schedule_period', 'schedule_base'
 */
function pg_email_campaign_profile_action_values($action, $fields)
{
    $values = array(
        'action_item_id' => '',
        'schedule_period' => '',
        'schedule_base' => '',
    );

    $item_field = pg_email_campaign_profile_action_item_field($action);

    if ($item_field != '') {
        $values['action_item_id'] = isset($fields[$item_field]) ? (string) $fields[$item_field] : '';
    } elseif (in_array($action, pg_email_campaign_profile_commerce_actions(), true) || in_array($action, pg_email_campaign_profile_booking_actions(), true) || in_array($action, pg_email_campaign_profile_credit_actions(), true) || in_array($action, pg_email_campaign_profile_access_actions(), true)) {
        $values['action_item_id'] = '0';
    } else {
        return $values;
    }

    if ($action == 'calendar_event_reserved') {
        $values['schedule_period'] = isset($fields['schedule_period']) ? (string) $fields['schedule_period'] : '';
        $values['schedule_base'] = isset($fields['schedule_base']) ? (string) $fields['schedule_base'] : '';
    } else {
        $values['schedule_period'] = 'after';
        $values['schedule_base'] = 'action';
    }

    return $values;
}

/**
 * The schedule time as stored. 00:00:00 means "send at any time", so a
 * chosen midnight (12:00 AM, or 00:00 with the 24-hour clock) is stored as
 * 00:01:00.
 *
 * @param string $time  As typed, e.g. "9:30 AM", "00:00", or ''
 * @return string
 */
function pg_email_campaign_profile_schedule_time($time)
{
    $time = trim((string) $time);

    // An empty time also converts to 00:00, and means "any time".
    if ($time === '') {
        return prepare_form_data_for_input($time, 'time');
    }

    $stored = (string) prepare_form_data_for_input($time, 'time');

    if (($stored === '00:00') || ($stored === '00:00:00')) {
        return '00:01:00';
    }

    return $stored;
}

/**
 * Whether a schedule length is a whole number of days or hours: digits
 * only, at most 9 (the column is int unsigned). Empty is allowed and
 * stored as 0.
 *
 * @param mixed $length
 * @return bool
 */
function pg_email_campaign_profile_schedule_length_valid($length)
{
    if (!is_scalar($length)) {
        return false;
    }

    $length = trim((string) $length);

    return ($length === '') || (preg_match('/^\d{1,9}$/', $length) === 1);
}

/**
 * The problem with a campaign profile's stored values as a whole, checked
 * with the same rules as the create and edit form, without the access
 * checks (pg_email_campaign_profile_access_problem()). Used by the import,
 * where every column comes from a file cell.
 *
 * @param array $values    Column name => value: name, enabled, action,
 *                         action_item_id, format, page_id, from_email_address,
 *                         reply_email_address, bcc_email_address,
 *                         schedule_time, schedule_length, schedule_unit,
 *                         schedule_period, schedule_base, purpose
 * @param bool  $commerce  Whether the user may pick a commerce action
 * @return string  The reason the values cannot be saved, '' when they can
 */
function pg_email_campaign_profile_values_problem($values, $commerce)
{
    $value = function ($name) use ($values) {
        return (isset($values[$name]) && is_scalar($values[$name])) ? trim((string) $values[$name]) : '';
    };

    // Import rows and API values carry raw column names, so the message
    // names the column in quotes instead of reading it as a field label.
    $invalid = function ($column) {
        return lang(array('string' => 'The "{var:1}" column has an invalid value.', 'vars' => $column));
    };

    $name = $value('name');

    if ($name === '') {
        return lang(array('string' => '{var:1} is required', 'vars' => lang('Name')));
    }

    // The name column is varchar(100); a longer name would be cut and no
    // longer match the row on the next import.
    if (mb_strlen($name) > 100) {
        return lang('The name is longer than 100 characters.');
    }

    if (!in_array($value('enabled'), array('0', '1'), true)) {
        return $invalid('enabled');
    }

    $action = $value('action');

    if (!in_array($action, pg_email_campaign_profile_actions(), true)) {
        return $invalid('action');
    }

    if (!$commerce && pg_email_campaign_profile_action_needs_commerce($action)) {
        return lang('Sorry, you do not have access to that action.');
    }

    if (
        (pg_email_campaign_profile_action_item_field($action) !== '')
        && !preg_match('/^[1-9]\d{0,9}$/', $value('action_item_id'))
    ) {
        return $invalid('action_item_id');
    }

    if (!in_array($value('format'), array('plain_text', 'html'), true)) {
        return $invalid('format');
    }

    if (($value('format') === 'html') && !preg_match('/^[1-9]\d{0,9}$/', $value('page_id'))) {
        return lang(array('string' => '{var:1} is required', 'vars' => lang('Page')));
    }

    if (!validate_email_address($value('from_email_address'))) {
        return $invalid('from_email_address');
    }

    foreach (array('reply_email_address', 'bcc_email_address') as $column) {
        if (($value($column) !== '') && !validate_email_address($value($column))) {
            return $invalid($column);
        }
    }

    if (($value('schedule_time') !== '') && !validate_time($value('schedule_time'))) {
        return $invalid('schedule_time');
    }

    if (!pg_email_campaign_profile_schedule_length_valid($value('schedule_length'))) {
        return lang('Please enter a valid number of days or hours.');
    }

    if (!in_array($value('schedule_unit'), array('days', 'hours'), true)) {
        return $invalid('schedule_unit');
    }

    // Only a calendar event reservation takes its period and base from the
    // row (pg_email_campaign_profile_action_values()).
    if ($action === 'calendar_event_reserved') {
        if (!in_array($value('schedule_period'), array('before', 'after'), true)) {
            return $invalid('schedule_period');
        }

        if (!isset(pg_email_campaign_profile_schedule_bases()[$value('schedule_base')])) {
            return $invalid('schedule_base');
        }

        $period_problem = pg_email_campaign_profile_period_problem($value('schedule_period'), $value('schedule_base'));

        if ($period_problem !== '') {
            return $period_problem;
        }
    }

    if (!in_array($value('purpose'), array('commercial', 'transactional'), true)) {
        return $invalid('purpose');
    }

    return '';
}

/**
 * The problems with a profile's text columns, field name => message: the
 * subject and the from name the form requires, and every text column within
 * its column length (name, from name and the addresses varchar(100), subject
 * varchar(255)), counted in characters as the utf8mb4 columns count them. A
 * longer value would be cut on the save without a word. Used by the form
 * (pg_email_campaign_profile_form_validate()) and by the import beside
 * pg_email_campaign_profile_values_problem().
 *
 * @param array $values  Column name => value; a missing column reads as ''
 * @return array  Field name => message, empty when the text columns can be saved
 */
function pg_email_campaign_profile_text_problems($values)
{
    $problems = array();
    $value = function ($name) use ($values) {
        return (isset($values[$name]) && is_scalar($values[$name])) ? trim((string) $values[$name]) : '';
    };

    foreach (array('subject' => lang('Subject'), 'from_name' => lang('From Name')) as $field => $label) {
        if ($value($field) === '') {
            $problems[$field] = lang(array('string' => '{var:1} is required', 'vars' => $label));
        }
    }

    $limits = array(
        'name' => array(lang('Name'), 100),
        'subject' => array(lang('Subject'), 255),
        'from_name' => array(lang('From Name'), 100),
        'from_email_address' => array(lang('From E-mail Address'), 100),
        'reply_email_address' => array(lang('Reply to E-mail Address'), 100),
        'bcc_email_address' => array(lang('BCC E-mail Address'), 100),
    );

    foreach ($limits as $field => $limit) {
        if (!isset($problems[$field]) && (mb_strlen($value($field)) > $limit[1])) {
            $problems[$field] = lang(array('string' => '{var:1} can be at most {var:2} characters long.', 'vars' => array($limit[0], $limit[1])));
        }
    }

    return $problems;
}

/**
 * The cells of an import row left out of the write because the profiles
 * export blanks them for the other format: an HTML profile's body and a
 * plain text profile's page. Written as they are, an unchanged export read
 * back wiped the stored body, so a profile turned back to plain text had no
 * text. A filled cell is written.
 *
 * @param string $format  The profile's format once the row is written
 * @param array  $write   Column name => the row's cell
 * @return array  The column names to leave out
 */
function pg_email_campaign_profile_import_blanked_cells($format, $write)
{
    $column = ($format === 'html') ? 'body' : (($format === 'plain_text') ? 'page_id' : '');

    if (($column === '') || !isset($write[$column]) || (trim((string) $write[$column]) !== '')) {
        return array();
    }

    return array($column);
}

/**
 * Whether an import row leaves the stored profile as it is, so it is neither
 * written nor stamped as modified: a number is compared as a number, the
 * time as the column stores it, a text without the difference of line break
 * a spreadsheet makes. Pure.
 *
 * @param array $write   Column name => the value to write
 * @param array $stored  The stored profile's row
 * @return bool
 */
function pg_email_campaign_profile_import_unchanged($write, $stored)
{
    foreach ($write as $column => $value) {
        if (!array_key_exists($column, $stored)) {
            return false;
        }

        $value = (string) $value;
        $current = (string) $stored[$column];

        if (in_array($column, array('enabled', 'action_item_id', 'page_id', 'schedule_length'), true)) {
            $same = ((int) $value === (int) $current);
        } elseif ($column === 'schedule_time') {
            $same = (substr(($value === '') ? '00:00:00' : $value . ':00', 0, 8) === substr(($current === '') ? '00:00:00' : $current, 0, 8));
        } else {
            $same = (trim(str_replace("\r\n", "\n", $value)) === trim(str_replace("\r\n", "\n", $current)));
        }

        if (!$same) {
            return false;
        }
    }

    return true;
}

/**
 * Which stored profile an import row writes over, from the profiles whose
 * name matches the row's (the column's collation, read with LIMIT 2). A
 * name two stored profiles share is refused, as is a profile an earlier row
 * of the same file already wrote: it would be written over again and counted
 * twice. Pure.
 *
 * @param array $matches  The matching rows, each with 'id'
 * @param array $written  Profile id => the file line that wrote it
 * @return array  'profile' => the row to update or null, 'reason' => '' or
 *                why the row is not written
 */
function pg_email_campaign_profile_import_match($matches, $written)
{
    $matches = array_values((array) $matches);

    if (count($matches) > 1) {
        return array('profile' => null, 'reason' => lang('Two or more campaign profiles have this name; rename one of them first.'));
    }

    if (!$matches) {
        return array('profile' => null, 'reason' => '');
    }

    $id = (int) $matches[0]['id'];

    if (isset($written[$id])) {
        return array('profile' => null, 'reason' => lang(array('string' => 'The same name is on line {var:1}; only that row was used.', 'vars' => array($written[$id]))));
    }

    return array('profile' => $matches[0], 'reason' => '');
}

/**
 * The access problem with a profile's trigger item and body page, checked
 * as the form checks them, each item first looked up: the calendar event,
 * the custom form (a custom form page, edit access), the product, the
 * followed profile (a basic user's own only) and the HTML body page (view
 * access).
 *
 * @param array $values  As for pg_email_campaign_profile_values_problem(),
 *                       already valid there
 * @return string  The reason, '' when the user may pick them
 */
function pg_email_campaign_profile_access_problem($values)
{
    $item_id = (int) ($values['action_item_id'] ?? 0);

    switch ($values['action'] ?? '') {
        // The item must exist: from the manager role up the access checks
        // pass any id, and a profile on a missing item never sends.
        case 'calendar_event_reserved':
            if ((int) db_value("SELECT COUNT(*) FROM calendar_events WHERE id = '" . $item_id . "'") < 1) {
                return lang('The calendar event does not exist.');
            }

            if (!validate_calendar_event_access($item_id)) {
                return lang('Sorry, you do not have access to that calendar event.');
            }

            break;

        case 'custom_form_submitted':
            $page = db_item("SELECT page_folder, page_type FROM page WHERE page_id = '" . $item_id . "'");

            if (!$page || ((string) $page['page_type'] !== 'custom form')) {
                return lang('The custom form does not exist.');
            }

            if (!$page['page_folder'] || !pg_page_edit_access($item_id, $page['page_folder'])) {
                return lang('Sorry, you do not have access to that custom form.');
            }

            break;

        case 'product_ordered':
            if ((int) db_value("SELECT COUNT(*) FROM products WHERE id = '" . $item_id . "'") < 1) {
                return lang('The product does not exist.');
            }

            break;

        case 'email_campaign_sent':
            if (
                (USER_ROLE == 3)
                && (USER_ID != db_value("SELECT created_user_id FROM email_campaign_profiles WHERE id = '" . $item_id . "'"))
            ) {
                return lang('Sorry, you do not have access to that campaign profile.');
            }

            break;

        case 'contact_group_joined':
            if ((int) db_value("SELECT COUNT(*) FROM contact_groups WHERE id = '" . $item_id . "'") < 1) {
                return lang('The contact group does not exist.');
            }

            if (!validate_contact_group_access(array('role' => USER_ROLE, 'id' => USER_ID), $item_id)) {
                return lang('Sorry, you do not have access to that contact group.');
            }

            break;
    }

    if (($values['format'] ?? '') === 'html') {
        $folder = db_value("SELECT page_folder FROM page WHERE page_id = '" . (int) ($values['page_id'] ?? 0) . "'");

        if (!$folder || !pg_page_view_access((int) ($values['page_id'] ?? 0), $folder)) {
            return lang('You are not authorized to select that page. Please select a different page.');
        }
    }

    return '';
}

/**
 * Which profile each "campaign sent" profile follows, read from every
 * profile whatever the user may see, so a ring through a profile the user
 * cannot see is still found.
 *
 * @return array profile id => the id of the profile it follows
 */
function pg_email_campaign_profile_follow_map()
{
    $follows = array();

    foreach (db_items("SELECT id, action_item_id FROM email_campaign_profiles WHERE action = 'email_campaign_sent'") as $profile) {
        $follows[(int) $profile['id']] = (int) $profile['action_item_id'];
    }

    return $follows;
}

/**
 * How many profiles follow this profile directly: their "campaign sent"
 * trigger is this profile, so they send nothing once it is deleted.
 *
 * @param int   $profile_id
 * @param array $follows     pg_email_campaign_profile_follow_map()
 * @return int
 */
function pg_email_campaign_profile_follower_count($profile_id, $follows)
{
    $profile_id = (int) $profile_id;

    if (!$profile_id) {
        return 0;
    }

    $count = 0;

    foreach ($follows as $followed_id) {
        if ((int) $followed_id == $profile_id) {
            $count++;
        }
    }

    return $count;
}

/**
 * The Delete confirmation of the edit screen, naming how many profiles
 * follow the profile and stop sending with it.
 *
 * @param int $follower_count  pg_email_campaign_profile_follower_count()
 * @return string  Plain text
 */
function pg_email_campaign_profile_delete_confirmation($follower_count)
{
    $follower_count = (int) $follower_count;

    if ($follower_count == 1) {
        return lang('WARNING: This campaign profile will be permanently deleted. 1 campaign profile follows it and will send nothing until it is given another trigger.');
    }

    if ($follower_count > 1) {
        return lang(array('string' => 'WARNING: This campaign profile will be permanently deleted. {var:1} campaign profiles follow it and will send nothing until they are given another trigger.', 'vars' => array($follower_count)));
    }

    return lang('WARNING: This campaign profile will be permanently deleted.');
}

/**
 * The row of the item a profile's action is tied to (calendar event,
 * custom form page, followed profile or product), null when the action has
 * no item, none is stored or the row is gone.
 *
 * @param string $action
 * @param int    $action_item_id
 * @return array|null
 */
function pg_email_campaign_profile_action_item_row($action, $action_item_id)
{
    $action_item_id = (int) $action_item_id;

    if (!$action_item_id) {
        return null;
    }

    switch ($action) {
        case 'calendar_event_reserved':
            $row = db_item("SELECT name FROM calendar_events WHERE id = '" . $action_item_id . "'");
            break;

        case 'custom_form_submitted':
            $row = db_item("SELECT page_name, page_folder FROM page WHERE page_id = '" . $action_item_id . "'");

            // A form page in the Recycle Bin is listed under its former name.
            if (is_array($row)) {
                $row['binned'] = in_array((int) $row['page_folder'], pg_recycle_bin_folder_ids(), true);
            }

            break;

        case 'email_campaign_sent':
            $row = db_item("SELECT name FROM email_campaign_profiles WHERE id = '" . $action_item_id . "'");
            break;

        case 'product_ordered':
            $row = db_item("SELECT name, short_description FROM products WHERE id = '" . $action_item_id . "'");
            break;

        case 'contact_group_joined':
            $row = db_item("SELECT name FROM contact_groups WHERE id = '" . $action_item_id . "'");
            break;

        default:
            return null;
    }

    return is_array($row) ? $row : null;
}

/**
 * Whether the profile's action names an item whose row is gone: the
 * profile can never fire until another item is picked.
 *
 * @param string     $action
 * @param int        $action_item_id
 * @param array|null $row  pg_email_campaign_profile_action_item_row()
 * @return bool
 */
function pg_email_campaign_profile_action_item_gone($action, $action_item_id, $row)
{
    return (pg_email_campaign_profile_action_item_field($action) != '')
        && ((int) $action_item_id > 0)
        && !is_array($row);
}

/**
 * The label of the item a profile's action is tied to, as the list and the
 * CSV export show it, or "(deleted)" when its row is gone.
 *
 * @param string     $action
 * @param int        $action_item_id
 * @param array|null $row  pg_email_campaign_profile_action_item_row()
 * @return string  Plain text, not escaped
 */
function pg_email_campaign_profile_action_item_label($action, $action_item_id, $row)
{
    if (pg_email_campaign_profile_action_item_gone($action, $action_item_id, $row)) {
        return lang('(deleted)');
    }

    if (!is_array($row)) {
        return '';
    }

    switch ($action) {
        case 'calendar_event_reserved':
        case 'email_campaign_sent':
        case 'contact_group_joined':
            return (string) ($row['name'] ?? '');

        case 'custom_form_submitted':
            return pg_page_record_label($action_item_id, $row, !empty($row['binned']));

        case 'product_ordered':
            $name = (string) ($row['name'] ?? '');
            $short_description = (string) ($row['short_description'] ?? '');
            $label = $name;

            if (($short_description != '') && ($short_description != $name)) {
                $label .= (($label != '') ? ' - ' : '') . $short_description;
            }

            return $label;
    }

    return '';
}

/**
 * The profile plus every profile that follows it, directly or further down
 * the chain: none of them may be its trigger, or the campaigns run in a ring
 * that never ends.
 *
 * @param int   $profile_id  The profile being edited, 0 for a new one
 * @param array $follows     pg_email_campaign_profile_follow_map()
 * @return int[]  Sorted ids, empty for a new profile
 */
function pg_email_campaign_profile_downstream($profile_id, $follows)
{
    $profile_id = (int) $profile_id;

    if (!$profile_id) {
        return array();
    }

    $followers = array();

    foreach ($follows as $id => $followed_id) {
        $followers[(int) $followed_id][] = (int) $id;
    }

    $visited = array($profile_id => true);
    $queue = array($profile_id);

    while ($queue) {
        $id = array_shift($queue);

        foreach ($followers[$id] ?? array() as $follower_id) {
            if (!isset($visited[$follower_id])) {
                $visited[$follower_id] = true;
                $queue[] = $follower_id;
            }
        }
    }

    $ids = array_keys($visited);
    sort($ids);

    return $ids;
}

/**
 * The profiles the "campaign sent" picker leaves out: the edited profile and
 * those downstream of it (a ring), and every profile a flow was made of,
 * which the save refuses to follow. Pure.
 *
 * @param int   $profile_id The profile being edited, 0 for a new one
 * @param array $follows    pg_email_campaign_profile_follow_map()
 * @param array $converted  pg_profile_flow_converted(), keyed by profile id
 * @return int[]  Sorted ids
 */
function pg_email_campaign_profile_follow_picker_left_out($profile_id, $follows, $converted)
{
    $ids = pg_email_campaign_profile_downstream($profile_id, $follows);

    foreach (array_keys((array) $converted) as $id) {
        $ids[] = (int) $id;
    }

    $ids = array_values(array_unique($ids));
    sort($ids);

    return $ids;
}

/**
 * Whether following $pick would close a ring: walks up from the pick along
 * what each profile follows until it meets the edited profile, a profile
 * that follows nothing, or one already visited (a ring elsewhere).
 *
 * @param int        $profile_id  The profile being edited, 0 for a new one
 * @param int|string $pick        The profile picked as the trigger
 * @param array      $follows     pg_email_campaign_profile_follow_map()
 * @return bool
 */
function pg_email_campaign_profile_closes_ring($profile_id, $pick, $follows)
{
    $profile_id = (int) $profile_id;
    $id = (int) $pick;
    $visited = array();

    while ($profile_id && $id && !isset($visited[$id])) {
        if ($id == $profile_id) {
            return true;
        }

        $visited[$id] = true;
        $id = (int) ($follows[$id] ?? 0);
    }

    return false;
}

/**
 * Why a "campaign sent" trigger cannot be saved, on the form and the import:
 * the followed profile must exist, must not have become a flow and must not
 * close a ring (pg_email_campaign_profile_closes_ring()).
 *
 * @param int        $profile_id   The profile written, 0 for a new one
 * @param int|string $pick         The profile it is to follow
 * @param array      $follows      pg_email_campaign_profile_follow_map()
 * @param array      $profile_ids  Every profile id, as keys
 * @param int[]      $converted    The profiles a flow was made of
 *                                 (pg_profile_flow_converted()), as keys
 * @return string  Plain text reason, '' when the trigger may be saved
 */
function pg_email_campaign_profile_follow_problem($profile_id, $pick, $follows, $profile_ids, $converted = array())
{
    $pick = (is_scalar($pick) && preg_match('/^\s*\d+\s*$/', (string) $pick)) ? (int) $pick : 0;

    if (!$pick || !isset($profile_ids[$pick])) {
        return lang('The campaign profile it is to follow does not exist.');
    }

    if (isset($converted[$pick])) {
        return lang('The profile it is to follow became a flow; add the e-mail to the flow instead.');
    }

    if (pg_email_campaign_profile_closes_ring($profile_id, $pick, $follows)) {
        return lang('A campaign profile cannot follow itself or a profile that follows it.');
    }

    return '';
}

/**
 * The calendar event picker's options with the stored event kept: an event
 * whose reservations were turned off is added, marked, so the picker shows
 * what is saved. Pure.
 *
 * @param array      $options  get_calendar_event_options(), each 'label', 'value'
 * @param int        $keep_id  The stored event, 0 for none
 * @param array|null $row      Its 'name' and 'short_description', null when
 *                             the row is gone or not the user's to see
 * @return array
 */
function pg_email_campaign_profile_calendar_options($options, $keep_id, $row)
{
    $keep_id = (int) $keep_id;

    if (($keep_id < 1) || !is_array($row)) {
        return $options;
    }

    foreach ($options as $option) {
        if ((string) ($option['value'] ?? '') === (string) $keep_id) {
            return $options;
        }
    }

    $name = (string) ($row['name'] ?? '');
    $short_description = (string) ($row['short_description'] ?? '');
    $label = h($name);

    if (($short_description !== '') && ($short_description !== $name)) {
        $label .= ' - ' . h($short_description);
    }

    $options[] = array(
        'label' => $label . ' (' . h(lang('reservations off')) . ')',
        'value' => (string) $keep_id,
    );

    return $options;
}

/**
 * The line under the subject that says where its translations are, on a shop
 * with a website in more than one language. Only whom the Translations screen
 * admits gets the link.
 *
 * @param array $user the signed-in user
 * @return string HTML, '' when there is nothing to translate into
 */
function pg_email_campaign_profile_words_note($user)
{
    if (!defined('ECOMMERCE') || !ECOMMERCE || !pg_tr_served_languages()) {
        return '';
    }

    $link = ((int) $user['role'] <= 2)
        ? ' <a href="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/translations.php?group=mails">' . h(lang('Open the Translations screen')) . '</a>' : '';

    return '
                                    <div class="form-text" id="subject_words_note">' . h(lang('An e-mail about an order goes out in the language the customer ordered in: the subject and the plain text are translated on the Translations screen, under Automatic e-mails.')) . $link . '</div>';
}

/**
 * The form column (four field cards) and the sticky status column (status
 * and purpose) of the form; the screen wraps them in a row with its save bar.
 *
 * @param liveform $liveform
 * @param array    $user        The signed-in user (validate_user())
 * @param int      $product_id  The stored product, kept in the product
 *                              picker even when it is no longer offered
 *                              (0 on the create screen)
 * @param array    $keep_pages  The stored 'email_campaign_profile_id',
 *                              kept in its picker even when it closes a ring,
 *                              and 'action_item_gone', the stored action when
 *                              its stored item has no row any more, so its
 *                              picker says why it is empty, and 'page_gone',
 *                              true when the stored body page has no row any
 *                              more, and 'action', the stored action, kept
 *                              while the shop is switched off (empty on the
 *                              create screen)
 * @param int      $profile_id  The profile being edited, 0 for a new one; it
 *                              and the profiles downstream of it are left out
 *                              of the "campaign sent" picker, as are the
 *                              profiles a flow was made of
 * @return string  HTML
 */
function pg_email_campaign_profile_form_cards($liveform, $user, $product_id = 0, $keep_pages = array(), $profile_id = 0)
{
    $rows = pg_email_campaign_profile_action_rows($liveform->get_field_value('action'));
    $words_note = pg_email_campaign_profile_words_note($user);

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/campaign_profile_switch.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/picker.php');

    $exclude_ids = pg_email_campaign_profile_follow_picker_left_out($profile_id, pg_email_campaign_profile_follow_map(), pg_profile_flow_converted());

    // The stored trigger item was deleted: its picker falls back to the
    // placeholder, so say why above it.
    $gone_notices = array(
        'calendar_event_id' => '',
        'custom_form_page_id' => '',
        'email_campaign_profile_id' => '',
        'product_id' => '',
        'contact_group_id' => '',
    );

    $gone_field = pg_email_campaign_profile_action_item_field($keep_pages['action_item_gone'] ?? '');

    if ($gone_field != '') {
        $gone_notices[$gone_field] = '<div class="form-text fg-danger mb-1">' . h(lang('The item this profile was set to follow has been deleted, so the profile sends nothing until another one is picked.')) . '</div>';
    }

    // The stored body page was deleted: the Page picker falls back to the
    // placeholder, so say why above it.
    $page_gone_notice = !empty($keep_pages['page_gone'])
        ? '<div class="form-text fg-danger mb-1">' . h(lang('The page this profile was set to send has been deleted, so the profile sends nothing until another page is picked.')) . '</div>'
        : '';

    // The stored calendar event stays in its picker after its reservations
    // were turned off; get_calendar_event_options() lists only events taking
    // reservations, so the picker fell back to its placeholder.
    $calendar_keep_id = ($liveform->get_field_value('action') == 'calendar_event_reserved') ? (int) $liveform->get_field_value('calendar_event_id') : 0;
    $calendar_keep_row = null;

    if (($calendar_keep_id > 0) && validate_calendar_event_access($calendar_keep_id)) {
        $calendar_keep_row = db_item("SELECT name, short_description FROM calendar_events WHERE id = '" . $calendar_keep_id . "'");
    }

    $output_body_preview_iframe_source = '';

    // With the HTML format and a body page chosen, the preview shows that page.
    if (
        ($liveform->get_field_value('format') == 'html')
        && ($liveform->get_field_value('page_id') != '')
    ) {
        $page_name = get_page_name($liveform->get_field_value('page_id'));

        if ($page_name != '') {
            $output_body_preview_iframe_source = OUTPUT_PATH . h(encode_url_path($page_name)) . '?edit=no&amp;email=true';
        }
    }

    // A pick loads the chosen page's address, built as the source above from
    // the name the field shows; clearing it blanks the preview.
    $page_preview_change = "var f = document.getElementById('body_preview_iframe'); f.src = (this.value !== '') ? f.getAttribute('data-base') + encodeURIComponent(document.getElementById('page_id').value) + '?edit=no&email=true' : 'about:blank';";

    $action_options = array(
        '-' . lang(array('string'=>'Select {var:1}','vars'=>array(lang('Action')) )) . '-' => '',
        lang('Auto Campaign Sent') => 'email_campaign_sent',
        lang('Calendar Event Reserved') => 'calendar_event_reserved',
        lang('Custom Form Submitted') => 'custom_form_submitted');

    $output_product_id_row = '';
    $output_contact_group_id_row = '';
    $output_subscription_fields_row = '';
    $output_shipment_fields_row = '';

    // A mail to each contact put into a group, once the upgrade has added the
    // action, or when the profile already has it.
    if (in_array($liveform->get_field_value('action'), pg_email_campaign_profile_group_actions(), true) || pg_email_campaign_profile_group_action_ready()) {
        $action_options[lang('Joined a Contact Group')] = 'contact_group_joined';

        $output_contact_group_id_row =
            '<div class="col-12 md:col-6 my-3 collapse ' . $rows['contact_group_id'] . '" id="contact_group_id_row">
                <label for="contact_group_id" class="form-label">' . lang('Contact Group') . '<span class="pg-required-marker fg-danger ms-1" aria-hidden="true">*</span></label>
                ' . $gone_notices['contact_group_id'] . '
                ' . $liveform->output_field(array('type'=>'select', 'name'=>'contact_group_id', 'id'=>'contact_group_id', 'class'=>'form-control', 'required'=>($rows['contact_group_id'] == 'show' ? 'required' : ''), 'options'=>pg_email_campaign_profile_group_options($user, (int) $liveform->get_field_value('contact_group_id')) )) . '
                <div class="form-text">' . h(lang('One e-mail to each contact put into the group: by hand, by a form, by an order or by the group\'s rules.')) . '</div>
            </div>';
    }
    $output_booking_fields_row = '';
    $output_credit_fields_row = '';
    $output_access_fields_row = '';

    // The booking actions, once the booking tables are in place, or when the
    // profile already has one.
    if ((function_exists('pg_booking_ready') && pg_booking_ready()) || in_array($liveform->get_field_value('action'), pg_email_campaign_profile_booking_actions(), true)) {
        $action_options[lang('Booking Confirmed')] = 'booking_confirmed';
        $action_options[lang('Booking Reminder')] = 'booking_reminder';
        $action_options[lang('Booking Rescheduled')] = 'booking_rescheduled';
        $action_options[lang('Booking Cancelled')] = 'booking_cancelled';

        $output_booking_fields = '';

        foreach (pg_booking_mail_field_meanings() as $name => $meaning) {
            $output_booking_fields .= '<li><code>^^' . h($name) . '^^</code> ' . h($meaning) . '</li>';
        }

        $output_booking_fields_row =
            '<div class="col-12 my-3 collapse ' . $rows['booking_fields'] . '" id="booking_fields_row">
                <div class="form-text">' . h(lang('The subject and the body can use these fields; the e-mail carries the booking as a calendar file (.ics).')) . '</div>
                <ul class="form-text mb-0">' . $output_booking_fields . '</ul>
            </div>';
    }

    // If commerce is enabled and the user has access to commerce,
    // then add commerce actions and product id row. With the shop switched
    // off only the action the profile already has is left, marked.
    if (
        (USER_MANAGE_ECOMMERCE == true)
        && (!pg_shop_off() || pg_email_campaign_profile_action_needs_commerce((string) ($keep_pages['action'] ?? '')))
    ) {
        $commerce_options = array();
        $commerce_options[lang('Order Abandoned')] = 'order_abandoned';
        $commerce_options[lang('Order Completed')] = 'order_completed';
        $commerce_options[lang('Order Review Request')] = 'order_review_request';
        $commerce_options[lang('Order Delivered')] = 'order_delivered';
        $commerce_options[lang('Order Shipped')] = 'order_shipped';
        $commerce_options[lang('Product Ordered')] = 'product_ordered';
        $commerce_options[lang('Subscription Renewed')] = 'subscription_renewed';
        $commerce_options[lang('Subscription Payment Failed')] = 'subscription_failed';
        $commerce_options[lang('Subscription Cancelled')] = 'subscription_cancelled';
        $commerce_options[lang('Subscription Price Changed')] = 'subscription_price_changed';
        $commerce_options[lang('Subscription Changed')] = 'subscription_updated';

        $output_subscription_fields = '';

        foreach (pg_email_campaign_profile_subscription_fields() as $name => $meaning) {
            $output_subscription_fields .= '<li><code>^^' . h($name) . '^^</code> ' . h($meaning) . '</li>';
        }

        // Store credit, once the upgrade has added the actions, or when the
        // profile already has one.
        if (pg_credit_mail_ready() || in_array($liveform->get_field_value('action'), pg_email_campaign_profile_credit_actions(), true)) {
            $commerce_options[lang('Store Credit Issued')] = 'credit_issued';
            $commerce_options[lang('Store Credit Expiring')] = 'credit_expiring';

            $output_credit_fields = '';

            foreach (pg_credit_mail_field_meanings() as $name => $meaning) {
                $output_credit_fields .= '<li><code>^^' . h($name) . '^^</code> ' . h($meaning) . '</li>';
            }

            $output_credit_fields_row =
                '<div class="col-12 my-3 collapse ' . $rows['credit_fields'] . '" id="credit_fields_row">
                    <div class="form-text">' . h(lang(array('string' => 'The subject and the body can use these fields; the expiring e-mail goes {var:1} days before a card ends, once.', 'vars' => array(PG_CREDIT_EXPIRING_DAYS)))) . '</div>
                    <ul class="form-text mb-0">' . $output_credit_fields . '</ul>
                </div>';
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/access_ending_mails.php');

        $commerce_options[lang('Access Ends Soon')] = 'access_ending';

        $output_access_fields = '';

        foreach (pg_access_ending_field_meanings() as $name => $meaning) {
            $output_access_fields .= '<li><code>^^' . h($name) . '^^</code> ' . h($meaning) . '</li>';
        }

        $output_access_fields_row =
            '<div class="col-12 my-3 collapse ' . $rows['access_fields'] . '" id="access_fields_row">
                <div class="form-text">' . h(lang('One e-mail to each customer whose access to a folder, bought for a number of days, is about to end; when they buy it again, one more before the new last day. A customer whose subscription renews the access gets none.')) . '</div>
                <div class="form-text">' . h(lang('Choose Transactional, so that every buyer gets it. A text with an offer in it must be marked Commercial.')) . '</div>
                <div class="form-text">' . h(lang('The subject and the body can use these fields:')) . '</div>
                <ul class="form-text mb-0">' . $output_access_fields . '</ul>
                <div class="form-text">' . h(lang('A sentence in double square brackets is left out when its field is empty:')) . ' <code>[[' . h(lang('Buy it again:')) . ' ^^access_buy_url^^]]</code></div>
            </div>';

        $action_options += pg_shop_choices(
            $commerce_options,
            array_merge(pg_email_campaign_profile_commerce_actions(), pg_email_campaign_profile_credit_actions(), pg_email_campaign_profile_access_actions()),
            (string) ($keep_pages['action'] ?? '')
        );

        $output_subscription_fields_row =
            '<div class="col-12 my-3 collapse ' . $rows['subscription_fields'] . '" id="subscription_fields_row">
                <div class="form-text">' . h(lang('The subject and the body can use these fields:')) . '</div>
                <ul class="form-text mb-0">' . $output_subscription_fields . '</ul>
            </div>';

        $output_shipment_fields = '';

        foreach (pg_email_campaign_profile_shipment_fields() as $name => $meaning) {
            $output_shipment_fields .= '<li><code dir="ltr">^^' . h($name) . '^^</code> ' . h($meaning) . '</li>';
        }

        $output_shipment_fields_row =
            '<div class="col-12 my-3 collapse ' . $rows['shipment_fields'] . '" id="shipment_fields_row">
                <div class="form-text">' . h(lang('The subject and the body can use these fields:')) . '</div>
                <ul class="form-text mb-0">' . $output_shipment_fields . '</ul>
                <div class="form-text">' . h(lang('A sentence in double square brackets is left out when its field is empty:')) . ' <code dir="ltr">[[' . h(lang(array('string' => 'For: {var:1}', 'vars' => array('^^recipient_names^^')))) . ']]</code></div>
            </div>';

        $output_product_id_row =
            '<div class="col-12 md:col-6 my-3 collapse ' . $rows['product_id'] . '" id="product_id_row">
                <label for="product_id" class="form-label">' . lang('Product') . '<span class="pg-required-marker fg-danger ms-1" aria-hidden="true">*</span></label>
                ' . $gone_notices['product_id'] . '
                ' . pg_picker_product_field('product_id', $liveform->get_field_value('product_id'), $product_id, array('required' => ($rows['product_id'] == 'show'), 'invalid' => $liveform->check_field_error('product_id'))) . '
            </div>';
    }

    // The form column and the status column of the edit screen layout
    // (product_builder.php): the trigger, the message, its sender and its
    // schedule are filled in on the left; whether the profile runs and the
    // purpose the law reads it by sit in a sticky column on the right. Below
    // lg the status column follows the form in source order.
    return '
                <div class="col-12 lg:col-8 2xl:col-9 order-1">
                    <div class="card mb-7">
                        <h2 class="card-header bg-reset border-0 pg-title-section">
                            ' . lang('Name and trigger') . '
                        </h2>
                        <div class="card-body pt-0">
                            <div class="row">
                                <div class="col-12 my-3">
                                    <label for="name" class="form-label">' . lang('Name') . '</label>
                                    ' . $liveform->output_field(array('type'=>'text', 'name'=>'name', 'id'=>'name', 'size'=>'60', 'maxlength'=>'100', 'placeholder'=>lang('Campaign Profile Name'), 'class'=>'form-control', 'required'=>'required')) . '
                                </div>
                                <div class="col-12 md:col-6 my-3">
                                    <label for="action" class="form-label">' . lang('Action') . '</label>
                                    ' . $liveform->output_field(array('type'=>'select', 'name'=>'action', 'id'=>'action', 'class'=>'form-control', 'options'=>$action_options, 'onchange'=>'change_email_campaign_profile_action()', 'required'=>'required')) . '
                                </div>
                                <div class="col-12 md:col-6 my-3 collapse ' . $rows['calendar_event_id'] . '" id="calendar_event_id_row">
                                    <label for="calendar_event_id" class="form-label">' . lang('Calendar Event') . '<span class="pg-required-marker fg-danger ms-1" aria-hidden="true">*</span></label>
                                    ' . $gone_notices['calendar_event_id'] . '
                                    ' . $liveform->output_field(array('type'=>'select', 'name'=>'calendar_event_id', 'id'=>'calendar_event_id', 'class'=>'form-control', 'required'=>($rows['calendar_event_id'] == 'show' ? 'required' : ''), 'options'=>pg_email_campaign_profile_calendar_options(get_calendar_event_options(array('reservations' => true)), $calendar_keep_id, $calendar_keep_row) )) . '
                                </div>
                                <div class="col-12 md:col-6 my-3 collapse ' . $rows['custom_form_page_id'] . '" id="custom_form_page_id_row">
                                    <label for="custom_form_page_id" class="form-label">' . lang('Custom Form') . '<span class="pg-required-marker fg-danger ms-1" aria-hidden="true">*</span></label>
                                    ' . $gone_notices['custom_form_page_id'] . '
                                    ' . pg_picker_field('page_form', 'custom_form_page_id', $liveform->get_field_value('custom_form_page_id'), array('invalid' => $liveform->check_field_error('custom_form_page_id'))) . pg_picker_script() . '
                                </div>
                                <div class="col-12 md:col-6 my-3 collapse ' . $rows['email_campaign_profile_id'] . '" id="email_campaign_profile_id_row">
                                    <label for="email_campaign_profile_id" class="form-label">' . lang('Campaign Profile for Campaign that was sent') . '<span class="pg-required-marker fg-danger ms-1" aria-hidden="true">*</span></label>
                                    ' . $gone_notices['email_campaign_profile_id'] . '
                                    ' . $liveform->output_field(array('type'=>'select', 'name'=>'email_campaign_profile_id', 'id'=>'email_campaign_profile_id', 'class'=>'form-control', 'required'=>($rows['email_campaign_profile_id'] == 'show' ? 'required' : ''), 'options'=>get_email_campaign_profile_options($exclude_ids, $keep_pages['email_campaign_profile_id'] ?? 0) )) . '
                                </div>
                                ' . $output_product_id_row . '
                                ' . $output_contact_group_id_row . '
                                ' . $output_subscription_fields_row . '
                                ' . $output_shipment_fields_row . '
                                ' . $output_booking_fields_row . '
                                ' . $output_credit_fields_row . '
                                ' . $output_access_fields_row . '
                            </div>
                        </div>
                    </div>
                    <div class="card mb-7">
                        <h2 class="card-header bg-reset border-0 pg-title-section">
                            ' . lang('E-Mail Message') . '
                        </h2>
                        <div class="card-body pt-0">
                            <div class="row">
                                <div class="col-12 my-3">
                                    <label for="subject" class="form-label">' . lang('Subject') . '</label>
                                    ' . $liveform->output_field(array('type'=>'text', 'name'=>'subject', 'id'=>'subject', 'placeholder'=>lang('Subject'), 'maxlength'=>'255', 'class'=>'form-control', 'required'=>'required') + (($words_note === '') ? array() : array('aria-describedby'=>'subject_words_note'))) . $words_note . '
                                </div>
                                <div class="col-12 my-1">
                                    <fieldset>
                                    <legend class="form-label fs-md">' . lang('Format') . '</legend>
                                    <div class="form-field  d-inline-grid me-5">
                                        ' . $liveform->output_field(array('type'=>'radio', 'id'=>'format_plain_text', 'name'=>'format', 'value'=>'plain_text', 'checked'=>'checked', 'class'=>'radio collapse-switcher', 'data-bs-target' => '#email_format_plain_text_row')) . '
                                        <label for="format_plain_text">' . lang('Plain Text') . '</label>
                                    </div>
                                    <div class="form-field  d-inline-grid me-5">
                                        ' . $liveform->output_field(array('type'=>'radio', 'id'=>'format_html', 'name'=>'format', 'value'=>'html', 'class'=>'radio collapse-switcher', 'data-bs-target' => '#email_format_html_row')) . '
                                        <label for="format_html">' . lang('HTML') . '</label>
                                    </div>
                                    </fieldset>
                                    <div class="collapse popover fade bs-popover-bottom p-0 mb-3 w-100" id="email_format_plain_text_row">
                                        <div class="popover-arrow" style="position: absolute; left: 0px; transform: translate(18px, 0px);"></div>
                                        <div class="popover-body">
                                            <div class="row">
                                                <div class="col-12 my-1">
                                                  <label for="email_body" class="form-label">' . lang('Body') . '</label>
                                                  ' . $liveform->output_field(array('type'=>'textarea', 'name'=>'body', 'id'=>'email_body', 'rows'=>'10', 'class'=>'form-control', 'placeholder'=>lang('Type E-mail body here') )) . '
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="collapse popover fade bs-popover-bottom p-0 mb-3 w-100"  id="email_format_html_row">
                                        <div class="popover-arrow" style="position: absolute; left: 0px; transform: translate(111px, 0px);"></div>
                                        <div class="popover-body">
                                            <div class="row">
                                                <div class="col-12 pg-field-span-6 my-1">
                                                    <label class="form-label" for="page_id">' . lang('Page') . '<span class="pg-required-marker fg-danger ms-1" aria-hidden="true">*</span></label>
                                                    ' . $page_gone_notice . '
                                                    ' . pg_picker_field('page_view', 'page_id', $liveform->get_field_value('page_id'), array('invalid' => $liveform->check_field_error('page_id'), 'value_attributes' => array('class' => 'collapse-if-selected', 'data-bs-target' => '#body_preview_row', 'onchange' => $page_preview_change))) . pg_picker_script() . '
                                                </div>
                                                <div class="collapse popover fade bs-popover-bottom p-0 mb-3 w-100" id="body_preview_row">
                                                    <div class="popover-arrow" style="position: absolute; left: 0px; transform: translate(59px, 0px);"></div>
                                                    <div class="popover-body">
                                                        <div class="row">
                                                            <div class="col-12 my-1">
                                                                <div style="margin-bottom: 1em">' . lang('Body Preview') . '</div>
                                                                <iframe id="body_preview_iframe" title="' . h(lang('Body Preview')) . '" src="' . $output_body_preview_iframe_source . '" data-base="' . h(OUTPUT_PATH) . '" style="min-width:250px;width: 100%;max-width:100%;min-height:300px; height: 500px;resize: both;overflow: auto;"></iframe>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="card mb-7">
                        <h2 class="card-header bg-reset border-0 pg-title-section">
                            ' . lang('E-Mail Message From') . '
                        </h2>
                        <div class="card-body pt-0">
                            <div class="row">
                                <div class="col-12 my-3">
                                    <label class="form-label" for="from_name">' . lang('From Name') . '</label>
                                    ' . $liveform->output_field(array('type'=>'text','value'=>ORGANIZATION_NAME, 'name'=>'from_name', 'id'=>'from_name', 'class'=>'form-control', 'maxlength'=>'100', 'required'=>'required')) . '
                                </div>
                                <div class="col-12 md:col-6 my-3">
                                    <label class="form-label" for="from_email_address">' . lang('From E-mail Address') . '</label>
                                    ' . $liveform->output_field(array('type'=>'text','value'=>$user['email_address'], 'name'=>'from_email_address', 'id'=>'from_email_address', 'class'=>'form-control', 'maxlength'=>'100', 'required'=>'required', 'inputmode'=>'email', 'data-inputmask-alias'=>'email')) . '
                                </div>
                                <div class="col-12 md:col-6 my-3">
                                    <label class="form-label" for="reply_email_address">' . lang('Reply to E-mail Address') . '</label>
                                    ' . $liveform->output_field(array('type'=>'text','value'=>$user['email_address'], 'name'=>'reply_email_address', 'id'=>'reply_email_address', 'class'=>'form-control', 'maxlength'=>'100', 'inputmode'=>'email', 'data-inputmask-alias'=>'email')) . '
                                </div>
                                <div class="col-12 md:col-6 my-3">
                                    <label class="form-label" for="bcc_email_address">' . lang('BCC E-mail Address') . '</label>
                                    ' . $liveform->output_field(array('type'=>'text','value'=>'', 'name'=>'bcc_email_address', 'id'=>'bcc_email_address', 'class'=>'form-control', 'maxlength'=>'100', 'inputmode'=>'email', 'data-inputmask-alias'=>'email')) . '
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="card mb-7">
                        <h2 class="card-header bg-reset border-0 pg-title-section">
                            ' . lang('E-Mail Message Delivery Schedule') . '
                        </h2>
                        <div class="card-body pt-0">
                            <div class="row">
                                <div class="col-12 my-3">
                                    <div class="form-label">' . lang('Send e-mail') . '</div>
                                    <!-- The before/after and base pickers of a calendar event
                                         reservation stand on their own, so on a narrow screen
                                         they wrap below the length, each as wide as its
                                         words: start and end differ only in the last ones.
                                         The length and the unit keep their width; the words
                                         after them take a second line instead. -->
                                    <div class="d-flex flex-wrap gap-3">
                                        <div class="input-group flex-nowrap w-auto">
                                            ' . $liveform->output_field(array('type'=>'text', 'name'=>'schedule_length', 'aria-label'=>lang('Send e-mail'), 'class'=>'form-control w-auto flex-shrink-0 text-end', 'value'=>'1', 'size'=>'3', 'maxlength'=>'9', 'min'=>'0', 'inputmode'=>'numeric', 'data-inputmask-alias'=>'integer', 'data-inputmask-allowminus'=>'false', 'data-inputmask-placeholder'=>'1' )) . '
                                            ' . $liveform->output_field(array('type'=>'select', 'name'=>'schedule_unit', 'aria-label'=>lang('Day(s)/Hour(s)'), 'class'=>'form-control w-auto flex-shrink-0', 'options'=>array(lang('day(s)') => 'days', lang('hour(s)') => 'hours'))) . '
                                            <span class="collapse input-group-text text-wrap text-start ' . $rows['standard_schedule'] . '" id="standard_schedule_period_and_base">' . lang('after action') . '</span>
                                            <span class="collapse input-group-text text-wrap text-start ' . $rows['access_schedule'] . '" id="access_schedule_period_and_base">' . lang('before the last day') . '</span>
                                        </div>
                                        ' . $liveform->output_field(array('type'=>'select', 'style'=>'max-width: 100%', 'class'=>'form-control w-auto collapse ' . $rows['calendar_schedule'], 'name'=>'schedule_period', 'aria-label'=>lang('Before/After'), 'id'=>'schedule_period', 'options'=>array('-' . lang(array('string'=>'Select {var:1}','vars'=>array(lang('Before/After')))) . '-' => '', lang('before') => 'before', lang('after') => 'after'))) . '
                                        ' . $liveform->output_field(array('type'=>'select', 'style'=>'max-width: 100%', 'class'=>'form-control w-auto collapse ' . $rows['calendar_schedule'], 'name'=>'schedule_base', 'aria-label'=>lang('Counted from'), 'id'=>'schedule_base', 'options'=>array('-' . lang(array('string'=>'Select {var:1}','vars'=>array(lang('Start')))) . '-' => '') + array_flip(pg_email_campaign_profile_schedule_bases()))) . '
                                    </div>
                                    <div class="form-text collapse ' . $rows['calendar_schedule'] . '" id="schedule_base_help">' . lang('Counted from the end, an all-day event ends with its last day, each date of a series ends at its own time, and an event without an end counts from its start. Only “after” goes with the end.') . '</div>
                                </div>
                                <div class="col-12 pg-field-span-3 my-3">
                                    <label class="form-label" for="schedule_time">' . lang('Send at a specific time') . '</label>
                                    ' . $liveform->output_field(array('type'=>'text', 'name'=>'schedule_time', 'id'=>'schedule_time', 'class'=>'form-control', 'maxlength'=>'8', 'data-pg-time' => '')) . '
                                    <div class="form-text">' . ((pg_time_format_code() === 'H:i') ? lang('HH:mm, leave blank to send at any time.') : lang('h:mm AM/PM, leave blank to send at any time.')) . '</div>
                                    ' . get_time_picker_format() . pg_fields_script() . '
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-12 lg:col-4 2xl:col-3 order-2">
                    <!-- 3.3rem: the fixed control panel header covers the top of the window. -->
                    <div class="position-sticky" style="top:3.3rem;">
                        <div class="card mb-7">
                            <h2 class="card-header bg-reset border-0 pg-title-section">
                                ' . lang('Status') . '
                            </h2>
                            <div class="card-body pt-0">
                                <div class="form-field">
                                    <div class="switch">' . $liveform->output_field(array('type'=>'checkbox', 'id'=>'enabled', 'name'=>'enabled', 'value'=>'1', 'checked'=>'checked', 'class'=>'no-bs')) . '</div>
                                    <label for="enabled">' . lang('Enabled') . '</label>
                                </div>
                            </div>
                        </div>
                        <div class="card mb-7">
                            <h2 class="card-header bg-reset border-0 pg-title-section">
                                ' . lang('Purpose') . '
                            </h2>
                            <div class="card-body pt-0">
                                <p class="form-text mt-0 mb-3">' . lang('as defined by the CAN-SPAM Act') . '</p>
                                <fieldset>
                                <legend class="visually-hidden">' . lang('Purpose') . '</legend>
                                <div class="form-field mb-3">
                                    ' . $liveform->output_field(array(
                                        'type' => 'radio',
                                        'id' => 'purpose_commercial',
                                        'name' => 'purpose',
                                        'value' => 'commercial',
                                        'checked' => 'checked',
                                        'class' => 'radio')) . '
                                    <label class="" for="purpose_commercial">' . lang('Commercial') . '<span class="d-block form-text mt-0">' . lang('send email to opted-in contacts only. Example: \'We have an offer for you\'') . '</span></label>
                                </div>
                                <div class="form-field">
                                    ' . $liveform->output_field(array(
                                        'type' => 'radio',
                                        'id' => 'purpose_transactional',
                                        'name' => 'purpose',
                                        'value' => 'transactional',
                                        'class' => 'radio')) . '
                                    <label class="" for="purpose_transactional">' . lang('Transactional') . '<span class="d-block form-text mt-0">' . lang('send email, regardless of opt-in. Example: \'Your order has been shipped\'') . '</span></label>
                                </div>
                                </fieldset>
                            </div>
                        </div>
                    </div>
                </div>';
}

/**
 * Validates the posted profile and marks every error on the liveform.
 *
 * @param liveform  $liveform
 * @param int       $profile_id     The profile being edited, 0 for a new one
 *                                  (its own name is no duplicate)
 * @param string    $stored_action  The stored profile's action, kept while the
 *                                  shop is switched off; '' for a new one
 * @param bool|null $shop_on        null reads the site's switch
 * @return void
 */
function pg_email_campaign_profile_form_validate($liveform, $profile_id = 0, $stored_action = '', $shop_on = null)
{
    $liveform->validate_required_field('name', lang(array('string'=>'{var:1} is required','vars'=>lang('Name'))));

    // If there is not already an error for the name field, and that name is already in use, then output error.
    if ($liveform->check_field_error('name') == false) {
        $name_query = "SELECT COUNT(*) FROM email_campaign_profiles WHERE name = '" . escape($liveform->get_field_value('name')) . "'";

        if ($profile_id) {
            $name_query .= " AND id != '" . (int) $profile_id . "'";
        }

        if (db_value($name_query) != 0) {
            $liveform->mark_error('name', lang('The name that you entered is already in use, so please enter a different name.'));
        }
    }

    // If a commerce action (store credit included) was selected, and the user
    // is not allowed to select one, then clear value in order to generate an
    // error, as the import and the API refuse it. With the shop switched off
    // the action the profile already has stays.
    if (
        pg_email_campaign_profile_action_needs_commerce($liveform->get('action'))
        and (
            !USER_MANAGE_ECOMMERCE
            or pg_shop_choice_refused($liveform->get('action'), array($liveform->get('action')), $stored_action, $shop_on)
        )
    ) {
        $liveform->set('action', '');
    }

    // An action outside the list is refused as no action: the column would
    // store it and nothing would ever start the profile.
    if (!in_array($liveform->get('action'), pg_email_campaign_profile_actions(), true)) {
        $liveform->set('action', '');
    }

    // Before the upgrade adds the group action to the action columns it
    // would be stored as '', so it is refused as no action.
    if (
        in_array($liveform->get('action'), pg_email_campaign_profile_group_actions(), true)
        && !pg_email_campaign_profile_group_action_ready()
    ) {
        $liveform->set('action', '');
    }

    $liveform->validate_required_field('action', lang(array('string'=>'{var:1} is required','vars'=>lang('Action'))));

    // If there is not already an error for the action field, then validate sub-fields for it.
    if ($liveform->check_field_error('action') == false) {
        switch ($liveform->get_field_value('action')) {
            case 'calendar_event_reserved':
                $liveform->validate_required_field('calendar_event_id', lang(array('string'=>'{var:1} is required','vars'=>lang('Calendar Event'))));

                // If there is not already an error for the calendar event field and the user does not have access to selected calendar event, then add error.
                if (
                    ($liveform->check_field_error('calendar_event_id') == false)
                    && (validate_calendar_event_access($liveform->get_field_value('calendar_event_id')) == false)
                ) {
                    log_activity(lang('access denied for user to set calendar event for a campaign profile, because user does not have access to calendar event'), $_SESSION['sessionusername']);
                    $liveform->mark_error('calendar_event_id', lang('Sorry, you do not have access to that calendar event.'));
                }

                break;

            case 'custom_form_submitted':
                $liveform->validate_required_field('custom_form_page_id', lang(array('string'=>'{var:1} is required','vars'=>lang('Custom Form'))));

                // If there is not already an error for the custom form field and the user does not have edit access to the custom form, then add error.
                if (
                    ($liveform->check_field_error('custom_form_page_id') == false)
                    && !pg_page_edit_access($liveform->get_field_value('custom_form_page_id'), db_value("SELECT page_folder FROM page WHERE page_id = '" . escape($liveform->get_field_value('custom_form_page_id')) . "'"))
                ) {
                    log_activity(lang('access denied for user to set custom form for a campaign profile, because user does not have edit access to custom form page'), $_SESSION['sessionusername']);
                    $liveform->mark_error('custom_form_page_id', lang('Sorry, you do not have access to that custom form.'));
                }

                break;

            case 'email_campaign_sent':
                $liveform->validate_required_field('email_campaign_profile_id', lang(array('string'=>'{var:1} is required','vars'=>lang('Campaign Profile'))));

                // If there is not already an error for the campaign profile field and the user does not have edit access to the campaign profile, then add error.
                if (
                    ($liveform->check_field_error('email_campaign_profile_id') == false)
                    && (USER_ROLE == 3)
                    && (USER_ID != db_value("SELECT created_user_id FROM email_campaign_profiles WHERE id = '" . escape($liveform->get_field_value('email_campaign_profile_id')) . "'"))
                ) {
                    log_activity(lang('access denied for user to set campaign profile action for a campaign profile, because user does not have access to campaign profile'), $_SESSION['sessionusername']);
                    $liveform->mark_error('email_campaign_profile_id', lang('Sorry, you do not have access to that campaign profile.'));
                }

                // Each profile has one action, so a profile that follows itself or a
                // profile downstream of it has nothing that ever starts it, and
                // queued campaigns of it would send again after every run. A
                // profile a flow was made of makes no more campaigns: one set to
                // follow it would join its chain and open the flow instead.
                if ($liveform->check_field_error('email_campaign_profile_id') == false) {
                    require_once(PG_FUNCTIONS_DIR . '/includes/fn/campaign_profile_switch.php');

                    $follow_problem = pg_email_campaign_profile_follow_problem($profile_id, $liveform->get_field_value('email_campaign_profile_id'), pg_email_campaign_profile_follow_map(),
                        array_flip(array_map('intval', db_values("SELECT id FROM email_campaign_profiles"))), pg_profile_flow_converted());

                    if ($follow_problem !== '') {
                        $liveform->mark_error('email_campaign_profile_id', $follow_problem);
                    }
                }

                break;

            case 'contact_group_joined':
                $liveform->validate_required_field('contact_group_id', lang(array('string'=>'{var:1} is required','vars'=>lang('Contact Group'))));

                if (
                    ($liveform->check_field_error('contact_group_id') == false)
                    && !validate_contact_group_access(array('role' => USER_ROLE, 'id' => USER_ID), $liveform->get_field_value('contact_group_id'))
                ) {
                    $liveform->mark_error('contact_group_id', lang('Sorry, you do not have access to that contact group.'));
                }

                break;

            case 'product_ordered':
                $liveform->validate_required_field('product_id', lang(array('string'=>'{var:1} is required','vars'=>lang('Product'))));

                // We don't have to check commerce access to product
                // because we already did that above for the action.

                break;
        }
    }

    $liveform->validate_required_field('subject', lang(array('string'=>'{var:1} is required','vars'=>lang('Subject'))));
    $liveform->validate_required_field('format', lang(array('string'=>'{var:1} is required','vars'=>lang('Format'))));

    // If there is not already an error for the format field and HTML format was selected, then validate page id field.
    if (
        ($liveform->check_field_error('format') == false)
        && ($liveform->get_field_value('format') == 'html')
    ) {
        $liveform->validate_required_field('page_id', lang(array('string'=>'{var:1} is required','vars'=>lang('Page'))));

        // If there is not already an error for the page id field
        // and the user does not have view access to the selected page,
        // then log activity and add error.
        if (
            ($liveform->check_field_error('page_id') == false)
            && (pg_page_view_access($liveform->get_field_value('page_id'), db_value("SELECT page_folder FROM page WHERE page_id = '" . escape($liveform->get_field_value('page_id')) . "'")) == false)
        ) {
            log_activity(lang('access denied for user to set page for a campaign profile, because user does not have view access to the page'), $_SESSION['sessionusername']);
            $liveform->mark_error('page_id', lang('You are not authorized to select that page. Please select a different page.'));
        }
    }

    // If a bcc e-mail address was entered and it is not valid, then add error.
    if (
        ($liveform->get_field_value('bcc_email_address') != '')
        && (validate_email_address($liveform->get_field_value('bcc_email_address')) == false)
    ) {
        $liveform->mark_error('bcc_email_address', lang(array('string'=>'Please enter a valid {var:1}.','vars'=>lang('bcc e-mail address'))) );
    }

    $liveform->validate_required_field('from_name', lang(array('string'=>'{var:1} is required','vars'=>lang('From Name'))));
    $liveform->validate_required_field('from_email_address', lang(array('string'=>'Please enter a valid {var:1}.','vars'=>lang('e-mail address'))));

    // If there is not already an error for the from email address field and the from e-mail address is not valid, then add error.
    if (
        ($liveform->check_field_error('from_email_address') == false)
        && (validate_email_address($liveform->get_field_value('from_email_address')) == false)
    ) {
        $liveform->mark_error('from_email_address', lang(array('string'=>'Please enter a valid {var:1}.','vars'=>lang('e-mail address'))));
    }

    // If a reply e-mail address was entered and it is not valid, then add error.
    if (
        ($liveform->get_field_value('reply_email_address') != '')
        && (validate_email_address($liveform->get_field_value('reply_email_address')) == false)
    ) {
        $liveform->mark_error('reply_email_address', lang(array('string'=>'Please enter a valid {var:1}.','vars'=>lang('reply to e-mail address'))));
    }

    // If a schedule time was entered and it is not valid, then add error.
    if (
        ($liveform->get_field_value('schedule_time') != '')
        && (validate_time($liveform->get_field_value('schedule_time')) == false)
    ) {
        $liveform->mark_error('schedule_time', lang(array('string'=>'Please enter a valid {var:1}.','vars'=>lang('time'))));
    }

    // The length column is int unsigned: a minus sign, a decimal point or a
    // decimal comma would be cut or rounded without a word.
    if (!pg_email_campaign_profile_schedule_length_valid($liveform->get_field_value('schedule_length'))) {
        $liveform->mark_error('schedule_length', lang('Please enter a valid number of days or hours.'));
    }

    $liveform->validate_required_field('schedule_unit', lang(array('string'=>'{var:1} is required','vars'=>lang('Day(s)/Hour(s)'))));

    // The text columns within their column length, so no value is cut on the
    // save; a field that already has an error keeps that one.
    $text_values = array();

    foreach (array('name', 'subject', 'from_name', 'from_email_address', 'reply_email_address', 'bcc_email_address') as $field) {
        $text_values[$field] = $liveform->get_field_value($field);
    }

    foreach (pg_email_campaign_profile_text_problems($text_values) as $field => $message) {
        if ($liveform->check_field_error($field) == false) {
            $liveform->mark_error($field, $message);
        }
    }

    // If calendar event reserved action was selected, then validate fields for that.
    if ($liveform->get_field_value('action') == 'calendar_event_reserved') {
        // The column is plain text and would keep an unknown base.
        if (!isset(pg_email_campaign_profile_schedule_bases()[(string) $liveform->get('schedule_base')])) {
            $liveform->set('schedule_base', '');
        }

        $liveform->validate_required_field('schedule_period', lang(array('string'=>'{var:1} is required','vars'=>lang('Before/After'))));
        $liveform->validate_required_field('schedule_base', lang(array('string'=>'{var:1} is required','vars'=>lang('Counted from'))));

        // "Before" goes only with the event's start.
        $period_problem = pg_email_campaign_profile_period_problem($liveform->get_field_value('schedule_period'), $liveform->get_field_value('schedule_base'));

        if (
            ($liveform->check_field_error('schedule_period') == false)
            && ($liveform->check_field_error('schedule_base') == false)
            && ($period_problem !== '')
        ) {
            $liveform->mark_error('schedule_period', $period_problem);
            $liveform->mark_error('schedule_base', '');
        }
    }

    $liveform->validate_required_field('purpose', lang(array('string'=>'{var:1} is required','vars'=>lang('Purpose'))));
}

/**
 * The column values a validated form is saved with, in table order.
 *
 * @param liveform $liveform
 * @return array  Column name => string value
 */
function pg_email_campaign_profile_form_columns($liveform)
{
    // A value posted as an array is saved as '' rather than "Array".
    $field = function ($name) use ($liveform) {
        $value = $liveform->get_field_value($name);
        return is_scalar($value) ? (string) $value : '';
    };

    $action = $field('action');

    $action_values = pg_email_campaign_profile_action_values($action, array(
        'calendar_event_id' => $field('calendar_event_id'),
        'custom_form_page_id' => $field('custom_form_page_id'),
        'email_campaign_profile_id' => $field('email_campaign_profile_id'),
        'product_id' => $field('product_id'),
        'contact_group_id' => $field('contact_group_id'),
        'schedule_period' => $field('schedule_period'),
        'schedule_base' => $field('schedule_base'),
    ));

    return array(
        'name' => $field('name'),
        'enabled' => $field('enabled'),
        'action' => $action,
        'action_item_id' => $action_values['action_item_id'],
        'subject' => $field('subject'),
        'format' => $field('format'),
        'body' => $field('body'),
        'page_id' => $field('page_id'),
        'from_name' => $field('from_name'),
        'from_email_address' => $field('from_email_address'),
        'reply_email_address' => $field('reply_email_address'),
        'bcc_email_address' => $field('bcc_email_address'),
        'schedule_time' => (string) pg_email_campaign_profile_schedule_time($field('schedule_time')),
        'schedule_length' => $field('schedule_length'),
        'schedule_unit' => $field('schedule_unit'),
        'schedule_period' => $action_values['schedule_period'],
        'schedule_base' => $action_values['schedule_base'],
        'purpose' => $field('purpose'),
    );
}

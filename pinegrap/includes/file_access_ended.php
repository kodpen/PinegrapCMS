<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a file tells the signed-in account whose own access or membership
 * ended, or that ordered the folder and waits for it to open: the sentence a
 * page of the same folder says, with the day and the way to the order.
 *
 * Loaded by get_file_ended_message() of get_file.php, and only for a request
 * it is about to refuse. get_file.php never loads functions.php and cannot
 * load includes/fn/core.php or includes/fn/forms.php, which would declare its
 * own db(), log_activity() and others a second time. The pages' messages live
 * in the modules loaded here; the functions of core.php and forms.php
 * they call are carried below. tests/file_access_ended_test.php builds the
 * messages with nothing else loaded, so a function they start to call shows
 * there.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/file_sign_in.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/membership.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_access_account.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_locations.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_web.php');
// A product's name passes pg_tr_data_text(). A file's address names no
// language, so it stays as the shop wrote it.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/translate.php');

// The orders of an account with a contact are asked from the day the contact's
// number is its own (pg_contact_since_sql()), which reads these three.
foreach (array('audit' => 'pg_audit_ready', 'privacy' => 'pg_privacy_normalize_email', 'contact_number_since' => 'pg_contact_since_sql') as $pg_module => $pg_function) {
    if (!function_exists($pg_function)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/' . $pg_module . '.php');
    }
}

unset($pg_module, $pg_function);

// The condition of ecommerce.php, which is too large to load for it.
// tests/file_access_ended_test.php holds the two to the same text.
if (!function_exists('pg_order_item_active_sql')) {
    function pg_order_item_active_sql($table = 'order_items')
    {
        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', (string) $table) !== 1) {
            $table = 'order_items';
        }
        if (!pg_schema_has('order_items', 'saved_for_later')) {
            return '';
        }
        return " AND (" . $table . ".saved_for_later = 0)";
    }
}

if (!function_exists('h')) {
    function h($content)
    {
        return ($content === null) ? '' : htmlspecialchars($content, ENT_QUOTES | ENT_HTML401, 'UTF-8');
    }
}

// The first column of each row. get_file.php has no such reader.
if (!function_exists('db_values')) {
    function db_values($query)
    {
        return array_map('current', db_items($query));
    }
}

// The messages pass a stored day: anything else is no date.
if (!function_exists('pg_date_input_iso')) {
    function pg_date_input_iso($text)
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $text) ? (string) $text : '';
    }
}

// Only the plain date the messages ask for, in the site's date format.
if (!function_exists('prepare_form_data_for_output')) {
    function prepare_form_data_for_output($data, $type, $prepare_for_html = true, $date_format = '')
    {
        if ((string) $data === '') {
            return '';
        }

        list($year, $month, $day) = array_map('intval', explode('-', (string) $data));

        return (DATE_FORMAT == 'month_day')
            ? $month . '/' . $day . '/' . sprintf('%04d', $year)
            : $day . '/' . $month . '/' . sprintf('%04d', $year);
    }
}

/**
 * The site's date format and shop switch, as init.php defines them from the
 * config row.
 *
 * @param array|null $config
 * @return void
 */
function pg_file_access_site($config)
{
    if (!defined('DATE_FORMAT')) {
        define('DATE_FORMAT', (string) ($config['date_format'] ?? ''));
    }

    if (!defined('ECOMMERCE')) {
        define('ECOMMERCE', !empty($config['ecommerce']));
    }
}

/**
 * The modules pg_order_access_ordered() and pg_membership_again() find loaded
 * behind a page.
 *
 * @return void
 */
function pg_file_access_ordered_modules()
{
    foreach (array('order_access_sale', 'bundles', 'preorder', 'store_credit_points', 'returns', 'subscriptions', 'subscription_skip') as $module) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php');
    }
}

/**
 * What the signed-in account reads on a file of a private folder its access
 * to which has ended.
 *
 * @param int        $folder_id the file's folder
 * @param array|null $config    the site's config row
 * @return string HTML
 */
function pg_file_access_ended_message($folder_id, $config)
{
    pg_file_access_site($config);
    pg_file_access_ordered_modules();

    return pg_order_access_ended_told($folder_id, USER_ID);
}

/**
 * What the signed-in account reads on a file of a private folder it never
 * had access to: what it has ordered already and when that opens, else the
 * product on sale that opens the folder.
 *
 * @param int        $folder_id the file's folder
 * @param array|null $config    the site's config row
 * @return string HTML, '' when there is none
 */
function pg_file_access_sale_message($folder_id, $config)
{
    pg_file_access_site($config);
    pg_file_access_ordered_modules();

    $ordered = pg_order_access_ordered($folder_id, USER_ID);

    if ($ordered !== array()) {
        return pg_order_access_ordered_html($ordered);
    }

    $sales = pg_order_access_sales($folder_id);

    return ($sales === array()) ? '' : h(lang('You need access to open this file.')) . ' ' . pg_order_access_sales_html($sales);
}

/**
 * What the signed-in account reads on a members' file once its membership
 * has ended.
 *
 * @param array|null $config the site's config row
 * @return string HTML
 */
function pg_file_membership_ended_message($config)
{
    pg_file_access_site($config);
    pg_file_access_ordered_modules();

    return pg_membership_page_ended_message(
        USER_EXPIRATION_DATE,
        pg_membership_account_page_url(),
        ...pg_membership_again(USER_ID));
}

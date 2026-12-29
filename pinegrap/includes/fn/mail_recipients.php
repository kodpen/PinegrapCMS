<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Where a person types an address the site's own e-mails go to: the settings
 * and the records with a recipient or a hidden copy. A company that changes
 * its e-mail address is told which of them still hold the old one
 * (includes/fn/company_renamed.php), and deleting an account says which of
 * them its address still stands in. Loaded where it is needed.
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
 * The settings that hold recipients, with the label of their field.
 *
 * @return array config column => label
 */
function pg_mail_recipient_settings()
{
    return array(
        'ecommerce_email_address'                         => lang('Commerce e-mail address'),
        'affiliate_email_address'                         => lang('Affiliate programme e-mail address'),
        'registration_email_address'                      => lang('Registration e-mail address'),
        'membership_email_address'                        => lang('Membership e-mail address'),
        'ecommerce_reward_program_email_bcc_email_address' => lang('Reward program'),
        'ops_alert_recipients'                            => lang('Alert recipients'),
        'erp_overdue_notify_recipients'                   => lang('Overdue reminders'),
        'erp_accountant_email'                            => lang('Accountant\'s e-mail'),
    );
}

/**
 * The records that hold recipients: tables, condition, columns and label.
 * What is in the Recycle Bin is left out.
 *
 * @return array of array(tables, condition, columns, label, whether
 *               pg_company_renamed_places() reads the same table for its
 *               texts already)
 */
function pg_mail_recipient_places()
{
    $page_live = '1' . pg_pages_bin_sql(pg_recycle_bin_folder_ids(), false);
    $product_live = '1' . pg_catalog_bin_live_sql('products');

    return array(
        array('page', $page_live, array('comments_administrator_email_to_email_address'), lang('Pages'), true),
        array('custom_form_pages INNER JOIN page ON custom_form_pages.page_id = page.page_id', $page_live,
            array('administrator_email_to_email_address', 'administrator_email_bcc_email_address'), lang('Custom Forms'), true),
        array('form_field_options INNER JOIN page ON form_field_options.page_id = page.page_id', $page_live,
            array('form_field_options.email_address'), lang('Choices of form fields'), false),
        array('products', $product_live, array('order_receipt_bcc_email_address'), lang('Order Receipt BCC'), false),
        array('products', $product_live, array('email_bcc'), lang('E-mail Page BCC'), false),
        array('email_campaign_profiles', '1', array('reply_email_address', 'bcc_email_address'), lang('Campaign Profiles'), true),
    );
}

/**
 * The addresses of a list that a typed recipient field names, whole: commas,
 * semicolons and spaces part them. Pure.
 *
 * @param string   $typed
 * @param string[] $addresses lower case
 * @return string[]
 */
function pg_mail_recipients_named($typed, $addresses)
{
    $parts = preg_split('/[\s,;<>]+/', mb_strtolower((string) $typed), -1, PREG_SPLIT_NO_EMPTY);

    return array_values(array_intersect($addresses, is_array($parts) ? $parts : array()));
}

/**
 * Where some addresses still stand as recipients. Each place is read once,
 * however many addresses are asked.
 *
 * @param string[] $addresses
 * @return array address => array(label => rows, or 0 for a setting)
 */
function pg_mail_recipients_left($addresses)
{
    $wanted = array_values(array_unique(array_filter(array_map(function ($address) {
        return mb_strtolower(trim((string) $address));
    }, (array) $addresses))));
    $left = array();

    if (!$wanted) {
        return $left;
    }

    $config = db_item('SELECT * FROM config LIMIT 1');

    foreach (array('email_address' => lang('Support E-mail Address')) + pg_mail_recipient_settings() as $column => $label) {
        foreach (pg_mail_recipients_named(is_array($config) ? ($config[$column] ?? '') : '', $wanted) as $address) {
            $left[$address][$label] = 0;
        }
    }

    // The address of Settings › Bookings › Contact for bookings.
    foreach (pg_mail_recipients_named(pg_booking_contact_settings()['email'], $wanted) as $address) {
        $left[$address][lang('Contact for bookings')] = 0;
    }

    foreach (pg_mail_recipient_places() as list($tables, $live, $columns, $label)) {
        $typed = "CONCAT_WS(' ', " . implode(', ', $columns) . ')';

        foreach ((array) db_items('SELECT ' . $typed . ' AS typed, COUNT(*) AS found FROM ' . $tables . ' WHERE (' . $live . ') AND (' . $typed . " LIKE '%@%') GROUP BY typed") as $row) {
            foreach (pg_mail_recipients_named($row['typed'], $wanted) as $address) {
                $left[$address][$label] = ($left[$address][$label] ?? 0) + (int) $row['found'];
            }
        }
    }

    return $left;
}

/**
 * What the screen says, a sentence an address. Plain text; pure but for
 * lang().
 *
 * @param array $left pg_mail_recipients_left()
 * @return string[]
 */
function pg_mail_recipients_left_lines($left)
{
    $lines = array();

    foreach ($left as $address => $places) {
        $parts = array();

        foreach ($places as $label => $found) {
            $parts[] = $label . (($found > 0) ? ' (' . pg_format_number($found, 0) . ')' : '');
        }

        $lines[] = lang(array('string' => '"{var:1}" is still a recipient of the site\'s e-mails in: {var:2}. Change it where it should stop.', 'vars' => array($address, implode(', ', $parts))));
    }

    return $lines;
}

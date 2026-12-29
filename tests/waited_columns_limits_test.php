<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the text limits that follow the columns 11.0.460 widens: the
 * limit of the last release until the site's column is wide, then the new
 * one; and for the free space the upgrade screen asks for with them.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs $code in a process of its own, where the live columns are $types.
function waited_limits_run(array $types, $code)
{
    $core = file_get_contents(dirname(__DIR__) . '/pinegrap/includes/fn/core.php');
    pg_assert_true(preg_match('/^function pg_schema_text_length\(.*?^\}/ms', $core, $helper) === 1, 'the helper is in core.php');

    $script = tempnam(sys_get_temp_dir(), 'pgw');
    file_put_contents($script, '<?php
define("PG_FUNCTIONS_DIR", ' . var_export(dirname(__DIR__) . '/pinegrap', true) . ');
function lang($text) { return is_array($text) ? str_replace(array("{var:1}", "{var:2}"), array_pad((array) $text["vars"], 2, ""), $text["string"]) : $text; }
function pg_schema_column_type($table, $column) { $types = ' . var_export($types, true) . '; return $types[$table . "." . $column] ?? ""; }
' . $helper[0] . '
' . $code);
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script) . ' 2>&1', $output, $status);
    unlink($script);

    pg_assert_same(0, $status, implode("\n", $output));

    return json_decode(implode("\n", $output), true);
}

function waited_limits_wide()
{
    return array(
        'contacts.company' => 'varchar(255)',
        'contacts.business_zip_code' => 'varchar(50)',
        'contacts.tax_number' => 'varchar(32)',
        'orders.tax_number' => 'varchar(32)',
        'form_field_options.label' => 'varchar(1000)',
        'form_field_options.value' => 'varchar(1000)',
        'form_field_options.email_address' => 'varchar(255)',
        'verified_shipping_addresses.address_1' => 'varchar(255)',
        'verified_shipping_addresses.address_2' => 'varchar(255)',
    );
}

function test_waited_columns_limits_widths()
{
    $code = 'require PG_FUNCTIONS_DIR . "/includes/fn/address_lengths.php";
        echo json_encode(array(pg_contact_company_length(), pg_contact_postcode_length(), pg_tax_number_length(), pg_verified_address_line_length(),
            pg_schema_text_length("contacts", "company", 50, 255)));';

    pg_assert_same(array(50, 10, 20, 50, 50), waited_limits_run(array(), $code), 'unread columns');
    pg_assert_same(array(50, 10, 20, 50, 50), waited_limits_run(array('contacts.company' => 'varchar(50)', 'contacts.business_zip_code' => 'varchar(10)'), $code), 'the last release');
    pg_assert_same(array(255, 50, 32, 255, 255), waited_limits_run(waited_limits_wide(), $code), 'after the step');

    $half = waited_limits_wide();
    $half['orders.tax_number'] = 'varchar(20)';
    $half['contacts.company'] = 'text';
    pg_assert_same(array(255, 50, 20, 255, 255), waited_limits_run($half, $code), 'a number has to fit both tables; a text column holds it all');
}

function test_waited_columns_limits_contact()
{
    $contacts = file_get_contents(dirname(__DIR__) . '/pinegrap/includes/fn/contacts.php');
    $checkout = file_get_contents(dirname(__DIR__) . '/pinegrap/includes/fn/checkout_contact.php');
    pg_assert_true(preg_match('/^function pg_checkout_tax_number\(.*?^\}/ms', $contacts, $tax) === 1);
    pg_assert_true(preg_match('/^function pg_checkout_contact_postcode\(.*?^\}/ms', $checkout, $postcode) === 1);

    $code = 'require PG_FUNCTIONS_DIR . "/includes/fn/address_lengths.php"; ' . $tax[0] . $postcode[0] . '
        echo json_encode(array(pg_checkout_tax_number("ABCDEFGHIJ0123456789ABCDEFGHIJ0123456789", "US"), pg_checkout_contact_postcode("AB12 3CD EFGH", "GB")));';

    pg_assert_same(array('ABCDEFGHIJ0123456789ABCDEFGHIJ01', 'AB12 3CD EFGH'), waited_limits_run(waited_limits_wide(), $code));
    pg_assert_same('ABCDEFGHIJ0123456789', waited_limits_run(array(), $code)[0]);
}

function test_waited_columns_limits_choice()
{
    $custom = file_get_contents(dirname(__DIR__) . '/pinegrap/includes/fn/custom_form.php');
    pg_assert_true(preg_match('/^function pg_cf_choice_lengths\(.*?^\}/ms', $custom, $lengths) === 1);
    pg_assert_true(preg_match('/^function pg_cf_option_list\(.*?^\}/ms', $custom, $list) === 1);
    $form = file_get_contents(dirname(__DIR__) . '/pinegrap/includes/forms/field_form.php');
    pg_assert_true(preg_match('/^function pg_field_form_long_choice\(.*?^\}/ms', $form, $long) === 1);

    $code = 'function pg_name_too_long($name, $length) { return mb_strlen($name) > $length; } ' . $lengths[0] . $list[0] . $long[0] . '
        $choice = array("label" => str_repeat("a", 900), "value" => "v", "email_address" => str_repeat("b", 200));
        echo json_encode(array(mb_strlen(pg_cf_option_list(array($choice))[0]["label"]), pg_field_form_long_choice(array($choice)) === ""));';

    pg_assert_same(array(900, true), waited_limits_run(waited_limits_wide(), $code));
    pg_assert_same(array(255, false), waited_limits_run(array(), $code));
}

function test_waited_columns_limits_free_space()
{
    $runner = file_get_contents(dirname(__DIR__) . '/pinegrap/includes/migrations/runner.php');
    pg_assert_true(preg_match('/^function install_free_space_needed\(.*?^\}/ms', $runner, $needed) === 1);
    pg_assert_true(preg_match('/^function install_free_space_check\(.*?^\}/ms', $runner, $check) === 1);

    $code = 'function install_size_label($bytes) { return round($bytes / 1048576) . " MB"; } ' . $needed[0] . $check[0] . '
        $out = array();
        foreach (array(array(0, 400 * 1048576), array(1000 * 1048576, 3000 * 1048576), array(1000 * 1048576, 3350 * 1048576), array(0, false)) as $case) {
            $line = install_free_space_check($case[0], $case[1]);
            $out[] = array($line["state"], $line["value"], $line["detail"] !== "");
        }
        echo json_encode($out);';

    pg_assert_same(array(
        array('ok', '350 MB needed · 400 MB free', false),
        array('warning', '3350 MB needed · 3000 MB free', true),
        array('ok', '3350 MB needed · 3350 MB free', false),
        array('info', '350 MB needed', true),
    ), waited_limits_run(array(), $code));
}

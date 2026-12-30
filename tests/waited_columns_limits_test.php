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
        'orders.billing_company' => 'varchar(255)',
        'target_options.value' => 'varchar(1000)',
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

    $company = 'function pg_address_labels($country) { return array("city" => "City", "state" => "State"); }
        require PG_FUNCTIONS_DIR . "/includes/fn/address_lengths.php";
        echo json_encode(array(pg_order_company_length(), pg_address_text_field("billing_company")[0], pg_address_text_field("shipping_company")[0]));';
    pg_assert_same(array(50, 50, 50), waited_limits_run(array(), $company));
    pg_assert_same(array(255, 255, 50), waited_limits_run(waited_limits_wide(), $company), 'an order holds a contact\'s company, a recipient keeps 50');
    pg_assert_same(array(50, 50, 50), waited_limits_run(array('orders.billing_company' => 'varchar(50)') + waited_limits_wide(), $company), 'the order is still narrow');
    pg_assert_same(array(50, 50, 50), waited_limits_run(array('contacts.company' => 'varchar(50)') + waited_limits_wide(), $company), 'the contact is still narrow');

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
    pg_assert_same(array(255, false), waited_limits_run(array('target_options.value' => 'varchar(255)') + waited_limits_wide(), $code),
        'a choice that shows other fields is copied into target_options');
}

// The free space functions of the runner, with a size a table answers.
function waited_limits_free_space_run($cases)
{
    $runner = file_get_contents(dirname(__DIR__) . '/pinegrap/includes/migrations/runner.php');
    $code = 'function install_size_label($bytes) { return round($bytes / 1048576) . " MB"; }
        function install_table_exists($table) { global $sizes; return array_key_exists($table, $sizes); }
        function install_table_size($table) { global $sizes; return isset($sizes[$table]) ? $sizes[$table] : array(); } ';

    foreach (array('install_free_space_factor', 'install_free_space_needed', 'install_free_space_tables', 'install_free_space_check') as $name) {
        pg_assert_true(preg_match('/^function ' . $name . '\(.*?^\}/ms', $runner, $found) === 1, $name);
        $code .= $found[0] . "\n";
    }

    return waited_limits_run(array(), $code . '
        $out = array();
        foreach (json_decode(' . var_export(json_encode($cases), true) . ', true) as $case) {
            $sizes = array();
            foreach ($case[0] as $table => $size) {
                $sizes[$table] = ($size === null) ? null : array("rows" => 1, "bytes" => $size[0] * 1048576, "engine" => $size[1]);
            }
            $line = install_free_space_check(install_free_space_tables(), ($case[1] === false) ? false : $case[1] * 1048576);
            $out[] = array($line["state"], $line["value"], $line["detail"]);
        }
        echo json_encode($out);');
}

function test_waited_columns_limits_free_space_sum()
{
    $innodb = array('orders' => array(100, 'InnoDB'), 'order_items' => array(50, 'InnoDB'), 'contacts' => array(20, 'InnoDB'));
    $cases = array(
        'InnoDB, three times'            => array($innodb, 9000, '300 MB needed'),
        'MyISAM, six times'              => array(array('orders' => array(100, 'MyISAM')) + $innodb, 9000, '600 MB needed'),
        'another engine is copied too'   => array(array('orders' => array(100, 'Aria')) + $innodb, 9000, '600 MB needed'),
        'the largest need, not size'     => array(array('order_items' => array(60, 'MyISAM')) + $innodb, 9000, '360 MB needed'),
        'contacts may be the largest'    => array(array('contacts' => array(500, 'InnoDB')) + $innodb, 9000, '1500 MB needed'),
        'visits may be the largest'      => array(array('visitors' => array(600, 'InnoDB')) + $innodb, 9000, '1800 MB needed'),
        'a table that is not there'      => array(array('orders' => array(100, 'InnoDB')), 9000, '300 MB needed'),
        'empty tables need nothing'      => array(array('orders' => array(0, 'InnoDB')), 9000, '0 MB needed'),
    );
    $lines = waited_limits_free_space_run(array_values($cases));

    foreach (array_keys($cases) as $place => $name) {
        pg_assert_same($cases[$name][2] . ' · 9000 MB free', $lines[$place][1], $name);
        pg_assert_same('ok', $lines[$place][0], $name);
    }
}

function test_waited_columns_limits_free_space_line()
{
    $tables = array('orders' => array(100, 'MyISAM'), 'order_items' => array(10, 'InnoDB'), 'contacts' => array(10, 'InnoDB'));
    $lines = waited_limits_free_space_run(array(
        array($tables, 599),
        array($tables, 600),
        array($tables, false),
        array(array('order_items' => null) + $tables, 599),
        array(array('contacts' => array(0, '')) + $tables, false),
    ));

    pg_assert_same(array('warning', 'ok', 'info', 'info', 'info'), array_column($lines, 0), 'too little is a warning, never an error');
    pg_assert_same('600 MB needed', $lines[2][1], 'the free space is not told');
    pg_assert_contains('may stand still', $lines[0][2], 'what follows when the room runs out');
    pg_assert_contains('Database Engine screen', $lines[0][2], 'a table left behind is moved later');
    pg_assert_false(strpos($lines[1][2], 'stand still') !== false, 'room enough: no warning');

    foreach ($lines as $line) {
        pg_assert_contains('on the same disk', $line[2], 'the sum is for one disk');
    }

    foreach (array(3, 4) as $place) {
        pg_assert_false(strpos($lines[$place][1], 'needed') !== false, 'a size that cannot be read: no figure');
        pg_assert_contains('six times', $lines[$place][2], 'the rule in words');
        pg_assert_false(strpos($lines[$place][2], '350') !== false, 'the files have taken their room already');
    }
}

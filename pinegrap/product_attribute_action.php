<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

/**
 * JSON endpoint for creating product attributes and options without leaving the
 * screen you are on.
 *
 * The v2 product screen asks the operator to tick the options a product comes
 * in. When the option they need does not exist yet, sending them to
 * add_product_attribute.php throws away a half-filled product form. This
 * endpoint exists so the same work can happen in a modal.
 *
 * Validation deliberately mirrors add_product_attribute.php exactly: same
 * uniqueness rule on the name, same "at least one option" requirement. Two
 * screens creating the same row with different rules is how a table ends up
 * with records one screen refuses to display.
 *
 * Everything here answers in JSON, including failures — the callers are fetch()
 * calls, and an HTML error page arriving where JSON is expected surfaces to the
 * operator as "nothing happened".
 */

include('init.php');
include_once('product_builder.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/product_attribute_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_attribute_kinds_write.php');


/**
 * Send a JSON response and stop.
 *
 * @param array $data
 * @return void
 */
function pg_paa_respond($data)
{
    // The buffer may already hold a warning or notice from the bootstrap; a
    // stray byte before "{" makes the response unparseable at the other end.
    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');

    print encode_json($data);
    exit();
}


/**
 * Send an error and stop.
 *
 * @param string $message already translated, shown to the operator as-is
 * @return void
 */
function pg_paa_error($message)
{
    pg_paa_respond(array('error' => $message));
}


$user = validate_user();

// Same rule as validate_ecommerce_access(), but answering in JSON. Calling the
// shared helper would emit an HTML error page into a JSON response.
if (!($user['role'] < 3 || $user['manage_ecommerce'] == TRUE)) {
    log_activity(lang('access denied to commerce'), $_SESSION['sessionusername']);
    pg_paa_error(lang('Access denied'));
}

// State changes only. A GET that creates rows is reachable from an <img> tag.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    pg_paa_error(lang('Access denied'));
}

// Same check validate_token_field() makes, minus the HTML output.
$posted_token = isset($_POST['token']) ? $_POST['token'] : '';

if (($_SESSION['software']['token'] == '') || ($posted_token !== $_SESSION['software']['token'])) {
    // The code tells the screen to renew its token and send this once more.
    pg_paa_respond(array(
        'error' => lang('Sorry, we could not accept your request because it appears that your session expired or you logged out.'),
        'code'  => 'token',
    ));
}

$action = isset($_POST['action']) ? $_POST['action'] : '';


/**
 * Send the error of a text longer than its column, if there is one.
 *
 * @param string $name
 * @param string $label
 * @param array  $options  Options, each with a label
 * @return void
 */
function pg_paa_check_lengths($name, $label, $options)
{
    $long = pg_product_attribute_form_long_text($name, $label, $options);

    if ($long === 'name') {
        pg_paa_error(lang(array('string' => '{var:1} can be at most {var:2} characters long.', 'vars' => array(lang('Name'), 100))));
    }

    if ($long === 'label') {
        pg_paa_error(lang(array('string' => '{var:1} can be at most {var:2} characters long.', 'vars' => array(lang('Label'), 255))));
    }

    if ($long === 'option') {
        pg_paa_error(lang(array('string' => 'An option can be at most {var:1} characters long.', 'vars' => array(255))));
    }
}


/**
 * Next sort order for an attribute's options.
 *
 * @param int $attribute_id
 * @return int
 */
function pg_paa_next_sort_order($attribute_id)
{
    $max = db_value(
        "SELECT MAX(sort_order)
        FROM product_attribute_options
        WHERE product_attribute_id = '" . (int) $attribute_id . "'");

    return ((int) $max) + 1;
}


/**
 * Insert one option row.
 *
 * @param int    $attribute_id
 * @param string $label
 * @param bool   $no_value
 * @param int    $sort_order
 * @return array id + label, in the shape the browser expects
 */
function pg_paa_insert_option($attribute_id, $label, $no_value, $sort_order)
{
    db(
        "INSERT INTO product_attribute_options (
            product_attribute_id,
            label,
            no_value,
            sort_order)
        VALUES (
            '" . (int) $attribute_id . "',
            '" . e($label) . "',
            '" . ($no_value ? '1' : '') . "',
            '" . (int) $sort_order . "')");

    $option_id = (int) mysqli_insert_id(db::$con);
    pg_product_attribute_option_fields_write($option_id, array('label' => $label), pg_product_attribute_setting($attribute_id)['kind']);

    return array(
        'id'    => $option_id,
        'label' => $label,
    );
}


switch ($action) {

    /* ------------------------------------------------ create an attribute */

    case 'create_attribute':

        $name  = pg_product_attribute_form_posted_text($_POST['name'] ?? '');
        $label = pg_product_attribute_form_posted_text($_POST['label'] ?? '');

        if ($name === '') {
            pg_paa_error(lang(array('string' => '{var:1} is required', 'vars' => array(lang('Name')))));
        }

        // Checked before the name is looked up: a name cut to its column
        // could match an existing one only after the save.
        pg_paa_check_lengths($name, $label, array());

        if (db_value("SELECT COUNT(*) FROM product_attributes WHERE name = '" . e($name) . "'") != 0) {
            pg_paa_error(lang('Sorry, the name that you entered is already in use, so please enter a different name.'));
        }

        // Options arrive as parallel arrays from the modal's repeatable rows.
        // Blank rows are dropped rather than rejected: the editor starts with
        // two empty rows and filling only one of them is normal.
        $posted_labels   = (isset($_POST['option_label']) && is_array($_POST['option_label'])) ? $_POST['option_label'] : array();
        $posted_no_value = (isset($_POST['option_no_value']) && is_array($_POST['option_no_value'])) ? $_POST['option_no_value'] : array();

        $options = array();

        foreach ($posted_labels as $index => $option_label) {

            $option_label = pg_product_attribute_form_posted_text($option_label);

            if ($option_label === '') {
                continue;
            }

            $options[] = array(
                'label'    => $option_label,
                'no_value' => !empty($posted_no_value[$index]),
            );
        }

        if (!$options) {
            pg_paa_error(lang('Please add an option.'));
        }

        pg_paa_check_lengths($name, $label, $options);

        // Same rule as the attribute screens and the card's inline add: two
        // options with one label (case ignored) cannot be told apart. The
        // message is shown with .text(), so the label goes in unescaped.
        $duplicate = pg_product_attribute_form_duplicate_label($options);

        if ($duplicate !== '') {
            pg_paa_error(lang(array('string' => 'The option {var:1} is entered more than once.', 'vars' => array($duplicate))));
        }

        db(
            "INSERT INTO product_attributes (
                name,
                label,
                created_user_id,
                created_timestamp,
                last_modified_user_id,
                last_modified_timestamp)
            VALUES (
                '" . e($name) . "',
                '" . e($label) . "',
                '" . (defined('USER_ID') ? USER_ID : 0) . "',
                UNIX_TIMESTAMP(),
                '" . (defined('USER_ID') ? USER_ID : 0) . "',
                UNIX_TIMESTAMP())");

        $attribute_id = (int) mysqli_insert_id(db::$con);

        $output_options = array();
        $sort_order     = 0;

        foreach ($options as $option) {
            $sort_order++;
            $output_options[] = pg_paa_insert_option($attribute_id, $option['label'], $option['no_value'], $sort_order);
        }

        pg_audit_attribute_record('create', $attribute_id);

        log_activity(
            lang(array('string' => 'product attribute ({var:1}) was created', 'vars' => array($name))),
            $_SESSION['sessionusername']);

        // The card comes back rendered rather than as data the browser has to
        // rebuild. A JavaScript copy of pg_pb_render_attribute_card() would be
        // a second definition of the same markup, and the two drift the first
        // time one of them is touched.
        //
        // Every option is ticked: the operator typed exactly these options
        // while describing this product. Untick is one click, and the summary
        // line states the consequence out loud.
        $selected_ids = array();

        foreach ($output_options as $output_option) {
            $selected_ids[] = (int) $output_option['id'];
        }

        pg_paa_respond(array(
            'id'      => $attribute_id,
            'name'    => $name,
            'label'   => $label,
            'options' => $output_options,
            'html'    => pg_pb_render_attribute_card(
                array('id' => $attribute_id, 'name' => $name, 'label' => $label, 'options' => $output_options),
                $selected_ids,
                0),
        ));

        break;

    /* --------------------------------------------------- create an option */

    case 'create_option':

        $attribute_id = (isset($_POST['attribute_id']) && is_scalar($_POST['attribute_id'])) ? (int) $_POST['attribute_id'] : 0;
        $label        = pg_product_attribute_form_posted_text($_POST['label'] ?? '');

        if ($label === '') {
            pg_paa_error(lang(array('string' => '{var:1} is required', 'vars' => array(lang('Label')))));
        }

        // A longer label would be cut on save and could then equal one the
        // attribute already has.
        pg_paa_check_lengths('', '', array(array('label' => $label)));

        $attribute_name = db_value("SELECT name FROM product_attributes WHERE id = '" . $attribute_id . "'");

        if ($attribute_name === NULL) {
            pg_paa_error(lang('Page not found.'));
        }

        // Two options with the same label on one attribute cannot be told apart
        // in the variant picker, and produce two combinations that look
        // identical in the matrix.
        $duplicate = db_value(
            "SELECT COUNT(*)
            FROM product_attribute_options
            WHERE product_attribute_id = '" . $attribute_id . "'
                AND label = '" . e($label) . "'");

        // The kind may ask something of the options: numbers alone, or only
        // one. Read and written under the lock of a change of the kind, which
        // ends with the request.
        if (pg_product_attribute_several_ready() && !pg_product_attribute_several_lock()) {
            pg_paa_error(lang('Another change to the attributes of the shop is being saved. Please try again in a moment.'));
        }

        pg_product_attribute_settings(true);
        $kind = pg_product_attribute_setting($attribute_id);

        // A number typed is one of the attribute's or a new one: both screens
        // tick what comes back.
        if ($kind['kind'] === PG_ATTRIBUTE_KIND_NUMBER) {
            $numbers = (array) db_items("SELECT id, label, amount FROM product_attribute_options WHERE product_attribute_id = '" . $attribute_id . "' ORDER BY sort_order, id");
            $found_id = pg_product_attribute_number_option($label, $numbers);

            if ($found_id > 0) {
                pg_paa_respond(array('id' => $found_id, 'label' => (string) array_column($numbers, 'label', 'id')[$found_id], 'found' => true));
            }
        }

        // The collation tells I from ı, so "KIRMIZI" passed beside "Kırmızı";
        // the attribute screens' fold is applied as well.
        $existing_labels = array();
        $kind_options = array();

        foreach (db_items("SELECT label, no_value FROM product_attribute_options WHERE product_attribute_id = '" . $attribute_id . "'") as $existing_option) {
            $existing_labels[] = (string) $existing_option['label'];
            $kind_options[] = $existing_option + array('touched' => false);
        }

        if (($duplicate != 0) || pg_product_attribute_form_label_taken($label, $existing_labels)) {
            pg_paa_error(lang('Sorry, the name that you entered is already in use, so please enter a different name.'));
        }

        // The message is shown with .text().
        $kind_options[] = array('label' => $label, 'no_value' => !empty($_POST['no_value']), 'touched' => true);
        $kind_refusal = pg_product_attribute_options_refusal($kind['kind'], $kind_options, false);

        if ($kind_refusal !== '') {
            pg_paa_error($kind_refusal);
        }

        $audit_before = pg_audit_attribute($attribute_id);
        $option = pg_paa_insert_option(
            $attribute_id,
            $label,
            !empty($_POST['no_value']),
            pg_paa_next_sort_order($attribute_id));

        db(
            "UPDATE product_attributes
            SET
                last_modified_user_id = '" . (defined('USER_ID') ? USER_ID : 0) . "',
                last_modified_timestamp = UNIX_TIMESTAMP()
            WHERE id = '" . $attribute_id . "'");
        pg_audit_attribute_record('update', $attribute_id, $audit_before);

        log_activity(
            lang(array(
                'string' => 'product attribute ({var:1}) was updated',
                'vars'   => array($attribute_name))),
            $_SESSION['sessionusername']);

        // Rendered by the same function that drew the chips already on screen,
        // and ticked — the operator added this option in order to use it.
        $option['html'] = pg_pb_render_option_chip($option, TRUE, $kind);
        $option['text'] = pg_product_attribute_value_text($kind, $option['label']);

        pg_paa_respond($option);

        break;

    default:
        pg_paa_error(lang('Page not found.'));
}

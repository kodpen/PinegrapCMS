<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The product attribute form, shared by the create and the edit screens
 * (add_product_attribute.php, edit_product_attribute.php): the main
 * information and options cards, the options list the cards start with,
 * and the checks of a posted name and options. The screens keep what
 * differs: the edit screen loads the record and its options, deletes, and
 * updates, adds and removes options on save.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_attribute_kinds_write.php');

/**
 * The options the options card starts with: the posted or stored JSON
 * list, or two empty options when there is none. The list is decoded and
 * encoded again with only id, label, no value and, where given, the colors,
 * the picture and the value of its meaning, and with <, >, &, ' and
 * " written as \u escapes, so a posted label that holds </script> cannot
 * close the script it is printed in.
 *
 * @param string $options  JSON list of options
 * @return string  JavaScript array literal
 */
function pg_product_attribute_form_output_options($options)
{
    $decoded = json_decode((string) $options, true);
    $output = array();

    if (is_array($decoded)) {
        foreach ($decoded as $option) {
            if (!is_array($option)) {
                continue;
            }

            $output[] = array(
                'id' => isset($option['id']) && is_scalar($option['id']) ? (string) $option['id'] : '',
                'label' => isset($option['label']) && is_scalar($option['label']) ? (string) $option['label'] : '',
                'no_value' => !empty($option['no_value']) ? '1' : '',
            ) + array_map('strval', array_filter(array_intersect_key($option, array('color' => true, 'color2' => true, 'image_name' => true, 'meaning_value' => true)), 'is_scalar'));
        }
    }

    if (!$output) {
        return '[{label: ""},{label: ""}]';
    }

    return json_encode($output, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
}

/**
 * The posted options ready to save: labels trimmed, rows without a label
 * dropped (the form starts with two empty rows and filling only one is
 * normal), the id an integer (0 for a new option), no value '1' or ''. Of
 * the colors, the picture and the value of its meaning only those the named columns ask for are kept,
 * as they were typed: a row whose kind shows no such field changes none.
 *
 * @param mixed    $options  Decoded options list
 * @param string[] $columns  color, color2, image_name, meaning_value
 * @return array
 */
function pg_product_attribute_form_clean_options($options, $columns = array())
{
    $clean = array();

    if (!is_array($options)) {
        return $clean;
    }

    foreach ($options as $option) {
        if (!is_array($option)) {
            continue;
        }

        $label = isset($option['label']) && is_scalar($option['label']) ? trim((string) $option['label']) : '';

        if ($label === '') {
            continue;
        }

        $clean[] = array(
            'id' => isset($option['id']) && is_scalar($option['id']) ? (int) $option['id'] : 0,
            'label' => $label,
            'no_value' => !empty($option['no_value']) ? '1' : '',
        ) + array_map(function ($value) {
            return is_scalar($value) ? trim((string) $value) : '';
        }, array_intersect_key($option, array_flip($columns)));
    }

    return $clean;
}

/**
 * The posted options with what changed elsewhere since the form was opened:
 * a row nobody touched is the option as it is stored now, or goes with one
 * that was deleted, and an option added meanwhile is put at the end instead
 * of being taken off the products that have it. An option the person took
 * out of the list stays out. Pure.
 *
 * @param mixed      $posted JSON list of options
 * @param mixed      $was    JSON list of the options the form opened with; a
 *                           form without it is taken as posted
 * @param array      $stored the options as they are now
 * @return mixed JSON list, or $posted
 */
function pg_product_attribute_form_options_kept($posted, $was, array $stored)
{
    $options = is_string($posted) ? json_decode($posted, true) : null;
    $was = is_string($was) ? json_decode($was, true) : null;

    if (!is_array($options) || !is_array($was)) {
        return $posted;
    }

    // Compared by the parts the form sends; the picture and the colors only
    // where the kind of the attribute shows them.
    $same = function ($option, $before) {
        foreach (array_intersect_key($option, $before) as $part => $value) {
            if (!is_scalar($value) || (($part === 'no_value') ? (empty($value) !== empty($before[$part])) : (trim((string) $value) !== trim((string) $before[$part])))) {
                return false;
            }
        }

        return true;
    };
    $was = array_column($was, null, 'id');
    $stored = array_column($stored, null, 'id');
    $kept = array();

    foreach ($options as $option) {
        $id = (is_array($option) && is_scalar($option['id'] ?? null)) ? (int) $option['id'] : 0;

        if (!isset($was[$id]) || !$same($option, $was[$id])) {
            $kept[] = $option;
        } elseif (isset($stored[$id])) {
            $kept[] = $stored[$id];
        }
    }

    return json_encode(array_merge($kept, array_values(array_diff_key($stored, $was))), JSON_UNESCAPED_UNICODE);
}

/**
 * The first label given to a second option, compared without case: two
 * options with one label cannot be told apart in the variant picker.
 *
 * @param array $options  Cleaned options
 * @return string  The repeated label, '' when every label differs
 */
function pg_product_attribute_form_duplicate_label($options)
{
    $seen = array();

    foreach ($options as $option) {
        $label = (string) $option['label'];
        $keys = pg_product_attribute_form_label_keys($label);

        foreach ($keys as $key) {
            if (isset($seen[$key])) {
                return $label;
            }
        }

        foreach ($keys as $key) {
            $seen[$key] = true;
        }
    }

    return '';
}

/**
 * Length of a text in characters (UTF-8), as the varchar columns count it.
 *
 * @param string $text
 * @return int
 */
function pg_product_attribute_form_length($text)
{
    $text = (string) $text;

    return function_exists('mb_strlen') ? mb_strlen($text, 'UTF-8') : (int) preg_match_all('/./su', $text);
}

/**
 * The first option label longer than the label column holds; a longer one
 * would be cut on save without an error, and two labels that differ only
 * after the limit would be stored identical.
 *
 * @param array $options  Cleaned options
 * @param int   $max      Longest label allowed, in characters
 * @return string  The too long label, '' when every label fits
 */
function pg_product_attribute_form_long_label($options, $max = 255)
{
    foreach ($options as $option) {
        $label = (string) $option['label'];

        if (pg_product_attribute_form_length($label) > $max) {
            return $label;
        }
    }

    return '';
}

/**
 * A posted text, trimmed; a list or nothing reads as ''. trim() of a list
 * throws a TypeError on PHP 8.
 *
 * @param mixed $value
 * @return string
 */
function pg_product_attribute_form_posted_text($value)
{
    return is_scalar($value) ? trim((string) $value) : '';
}

/**
 * The first text longer than its column holds (name varchar(100), label and
 * option label varchar(255)): a longer one would be cut on save without an
 * error, and a name cut to an existing one would pass the name check.
 *
 * @param string $name
 * @param string $label
 * @param array  $options  Options, each with a label
 * @return string  'name', 'label', 'option', or '' when every text fits
 */
function pg_product_attribute_form_long_text($name, $label, $options)
{
    if (pg_product_attribute_form_length($name) > 100) {
        return 'name';
    }

    if (pg_product_attribute_form_length($label) > 255) {
        return 'label';
    }

    return (pg_product_attribute_form_long_label($options) !== '') ? 'option' : '';
}

/**
 * Whether a new option label reads as one an attribute already has
 * (pg_product_attribute_form_label_keys()).
 *
 * @param string $label     The new label
 * @param array  $existing  The attribute's labels
 * @return bool
 */
function pg_product_attribute_form_label_taken($label, $existing)
{
    $seen = array();

    foreach ($existing as $other) {
        foreach (pg_product_attribute_form_label_keys((string) $other) as $key) {
            $seen[$key] = true;
        }
    }

    foreach (pg_product_attribute_form_label_keys((string) $label) as $key) {
        if (isset($seen[$key])) {
            return true;
        }
    }

    return false;
}

/**
 * A label lowercased the two ways its capitals can be meant: English (I is
 * i) and Turkish (I is ı), so "KIRMIZI" meets "Kırmızı" and "IVORY" meets
 * "ivory", while "Kirmizi" and "Kırmızı" stay two words. mb_strtolower()
 * turns the dotted capital İ into i plus a combining dot, so it is mapped
 * to a plain i first.
 *
 * @param string $label
 * @return array  One or two keys
 */
function pg_product_attribute_form_label_keys($label)
{
    $lower = function ($text) {
        return function_exists('mb_strtolower') ? mb_strtolower($text, 'UTF-8') : strtolower($text);
    };

    $label = str_replace('İ', 'i', (string) $label);

    return array_values(array_unique(array($lower($label), $lower(str_replace('I', 'ı', $label)))));
}

/**
 * Whether the switch "A product can have several of these" is drawn on: as
 * posted when the form is drawn again after a refused save, else as stored.
 *
 * @param liveform $liveform
 * @param bool     $stored
 * @return bool
 */
function pg_product_attribute_form_several_on($liveform, $stored)
{
    return $liveform->field_in_session('several_shown')
        ? ((string) $liveform->get_field_value('several') === '1')
        : (bool) $stored;
}

/**
 * The mark the posted form asks for, null when it asks for none: the switch
 * was not drawn, or stands as it was drawn. So a form open since before
 * another person changed the mark does not change it back.
 *
 * @param liveform $liveform
 * @return bool|null
 */
function pg_product_attribute_form_several_posted($liveform)
{
    if (!$liveform->field_in_session('several_shown')) {
        return null;
    }

    $on = ((string) $liveform->get_field_value('several') === '1');

    return ($on === ((string) $liveform->get_field_value('several_shown') === '1')) ? null : $on;
}

/**
 * What giving the mark takes off the shop's pages, said before the save: the
 * variant sets whose products are told apart without the attribute lose its
 * selector. '' when there is none.
 *
 * @param string[] $losing the sets' names
 * @return string
 */
function pg_product_attribute_form_several_losing($losing)
{
    return $losing
        ? '
                                            <div class="pg-field-help">' . h(lang('Turned on, the selector of this attribute leaves the product pages of these variant sets, whose products are told apart without it:') . ' ' . pg_product_attribute_several_names($losing)) . '</div>'
        : '';
}

/**
 * The switch of the Name and label card, '' on a site whose database has no
 * such mark.
 *
 * @param liveform $liveform
 * @param bool     $stored the mark as stored
 * @param string[] $losing the variant sets that lose the attribute's selector
 *                         once it is marked
 * @return string
 */
function pg_product_attribute_form_several($liveform, $stored, $losing = array())
{
    if (!pg_product_attribute_several_ready()) {
        return '';
    }

    // What the switch stood at when the form was first drawn.
    $shown = $liveform->field_in_session('several_shown') ? ((string) $liveform->get_field_value('several_shown') === '1') : (bool) $stored;

    return '
                                        <div class="col-12">
                                            <input type="hidden" name="several_shown" value="' . ($shown ? '1' : '0') . '">
                                            <div class="d-flex align-items-center gap-3">
                                                <input type="checkbox" class="pg-switch" id="several" name="several" value="1" aria-describedby="several_hint"' . ($liveform->check_field_error('several') ? ' aria-invalid="true"' : '') . (pg_product_attribute_form_several_on($liveform, $stored) ? ' checked' : '') . '>
                                                <label class="pg-text-2" for="several">' . h(lang('A product can have several of these')) . '</label>
                                            </div>
                                            <div class="pg-field-help" id="several_hint">' . h(lang('For a quality of the product, such as the models a part fits or the materials it is made of. Shoppers do not choose by it on the product page. Leave it off for a choice such as size or color.')) . '</div>' . pg_product_attribute_form_several_losing($losing) . '
                                        </div>';
}

/**
 * What Save asks when options that products have were removed: only a
 * shopper's choice takes the products out of reach of their set's page.
 *
 * @param string $role the attribute's use as stored
 * @return string {count} stands for the number of products
 */
function pg_product_attribute_form_removed_text($role)
{
    return ($role === PG_ATTRIBUTE_ROLE_CHOICE)
        ? lang(array('string' => 'WARNING: The options you removed are on {var:1} product(s). They lose the option but stay on sale, and can no longer be chosen on the page of their variant set. Turn off the ones you no longer sell.', 'vars' => array('{count}')))
        : lang(array('string' => 'WARNING: The options you removed are on {var:1} product(s). They lose the option and stay on sale.', 'vars' => array('{count}')));
}

/**
 * The form column (Name and label card, Options card
 * with the option list script) and the status column: a sticky Summary of
 * the option count and, on the edit screen, how many products and product
 * groups use the attribute.
 *
 * @param liveform $liveform
 * @param array|null $usage  list of (products, product groups) on edit, null on create
 * @param array $option_products  option id => products that have it, for the
 *                                question Save asks when such an option was removed
 * @param bool $several  the mark "A product can have several of these" as stored
 * @param string[] $losing the variant sets that lose the selector with the mark
 * @param int $id  the edited attribute, 0 on create
 * @return string
 */
function pg_product_attribute_form_cards($liveform, $usage = null, $option_products = array(), $several = false, $losing = array(), $id = 0)
{
    // The screens' part of this file; the API reads the rest of it alone.
    require_once(PG_FUNCTIONS_DIR . '/includes/forms/product_attribute_kind_cards.php');

    $output_role = '';
    $output_kind = '';
    $output_site = '';
    $output_parts = '';
    $output_script = '';
    $output_no_thanks = '';
    $output_meaning = '';

    // A site without the columns has the mark's switch alone.
    if (pg_product_attribute_kinds_ready()) {
        $stored = pg_product_attribute_setting($id);
        $now = pg_product_attribute_form_settings($liveform, $stored);
        $pictured = ($stored['role'] === PG_ATTRIBUTE_ROLE_VIEW)
            ? pg_product_attribute_change_refusal($id, $stored, array('role' => PG_ATTRIBUTE_ROLE_CHOICE, 'several' => true) + $stored) : '';
        $output_role = pg_product_attribute_form_role($liveform, $now, $stored, $losing, $pictured);
        $output_kind = pg_product_attribute_form_kind($liveform, $now);
        $output_site = pg_product_attribute_form_site($liveform, $now);
        $output_no_thanks = pg_product_attribute_form_only(array_values(array_diff(pg_product_attribute_roles(), array(PG_ATTRIBUTE_ROLE_VIEW))), null, $now);
        $output_parts = pg_product_attribute_form_row_parts();
        $output_meaning = pg_product_attribute_form_meaning_lines();
        $output_script = '
                                            kinds: ' . json_encode(pg_product_attribute_form_script((array) json_decode((string) $liveform->get_field_value('options'), true), pg_product_attribute_form_pictured(($stored['role'] === PG_ATTRIBUTE_ROLE_VIEW) ? $id : 0)), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) . ',';
    } else {
        $output_role = pg_product_attribute_form_several($liveform, $several, $losing);
    }

    $output_options = pg_product_attribute_form_output_options($liveform->get_field_value('options'));
    $option_count = count(pg_product_attribute_form_clean_options(json_decode((string) $liveform->get_field_value('options'), true)));

    $output_usage = '';

    if (is_array($usage)) {
        $output_usage = '
                                            <div class="d-flex justify-content-between py-2 border-top">
                                                <dt class="fw-normal">' . lang('Products') . '</dt>
                                                <dd class="mb-0 fw-bold">' . (int) $usage[0] . '</dd>
                                            </div>
                                            <div class="d-flex justify-content-between py-2 border-top">
                                                <dt class="fw-normal">' . lang('Product Groups') . '</dt>
                                                <dd class="mb-0 fw-bold">' . (int) $usage[1] . '</dd>
                                            </div>';
    }

    return '
                        <div class="col-12 lg:col-8 2xl:col-9 order-1">
                            <div class="card mb-7">
                                <h2 class="card-header bg-reset border-0 pg-title-section">
                                    ' . lang('Name and label') . '
                                </h2>
                                <div class="card-body pt-0">
                                    <div class="row g-5">
                                        <div class="col-12">
                                            <label for="name" class="form-label pg-field-label">' . lang('Name') . '</label>
                                            ' . $liveform->output_field(array(
                                                'type' => 'text',
                                                'name' => 'name',
                                                'id' => 'name',
                                                'placeholder'=>lang('Attribute Name'),
                                                'class'=>'pg-input',
                                                'aria-describedby' => 'name_hint',
                                                'maxlength' => '100',
                                                'required' => 'required')) . '
                                            <div class="pg-field-help" id="name_hint">' . h(lang('Shown in the panel only.')) . '</div>
                                        </div>
                                        <div class="col-12">
                                            <label for="label" class="form-label pg-field-label">' . lang('Label') . '</label>
                                            ' . $liveform->output_field(array(
                                                'type' => 'text',
                                                'name' => 'label',
                                                'id' => 'label',
                                                'placeholder'=>lang('Attribute Label'),
                                                'class'=>'pg-input',
                                                'aria-describedby' => 'label_hint',
                                                'maxlength' => '255')) . '
                                            <div class="pg-field-help" id="label_hint">' . h(lang('Shown to the customer on the product page. Left empty, the name is shown.')) . '</div>
                                        </div>' . $output_role . '
                                    </div>
                                </div>
                            </div>' . $output_kind . '
                            <div class="card mb-7" data-pg-records-own>
                                <h2 class="card-header bg-reset border-0 pg-title-section">
                                    ' . lang('Attribute Options') . '
                                </h2>
                                <div class="card-body pt-0">
                                    <div class="options">
                                        <div class="option_list d-flex flex-column gap-3" role="list" aria-label="' . h(lang('Attribute Options')) . '"></div>
                                        <div class="pg-field-help"' . $output_no_thanks . '>' . h(lang('Turn on \'No Thanks\' Option for the choice that means none of the others, such as "No gift wrap". The shop offers it when a product of the group has no option of this attribute.')) . '</div>' . pg_product_attribute_form_error($liveform, 'options') . '
                                        <button type="button" class="add_option pg-button pg-button-quiet mt-5"><i class="bi bi-plus-lg" aria-hidden="true"></i>' . h(lang('Add Option')) . '</button>' . $output_meaning . '
                                    </div>' . $output_parts . '
                                    <script>
                                        init_product_attribute_options({
                                            options: ' . $output_options . ',
                                            products: ' . json_encode((object) $option_products) . ',' . $output_script . '
                                            labels:{
                                                "\'No Thanks\' Option":"' . lang('\'No Thanks\' Option') . '",
                                                "Option":"' . lang('Option') . '",
                                                "Move Up":"' . lang('Move Up') . '",
                                                "Move Down":"' . lang('Move Down') . '",
                                                "Remove":"' . lang('Remove') . '",
                                                "Removed": ' . json_encode(pg_product_attribute_form_removed_text(pg_product_attribute_setting($id)['role']), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) . '
                                            }
                                        });
                                    </script>
                                </div>
                            </div>' . $output_site . '
                        </div>
                        <div class="col-12 lg:col-4 2xl:col-3 order-2">
                            <!-- 3.3rem: the fixed control panel header covers the top of the window. -->
                            <div class="position-sticky" style="top:3.3rem;">
                                <div class="card mb-7">
                                    <h2 class="card-header bg-reset border-0 pg-title-section">
                                        ' . lang('Summary') . '
                                    </h2>
                                    <div class="card-body pt-0">
                                        <dl class="mb-0">
                                            <div class="d-flex justify-content-between py-2">
                                                <dt class="fw-normal">' . lang('Options') . '</dt>
                                                <dd class="mb-0 fw-bold" id="product_attribute_summary_options">' . $option_count . '</dd>
                                            </div>' . $output_usage . '
                                        </dl>
                                    </div>
                                </div>
                            </div>
                        </div>';
}

/**
 * The screen row: the columns (pg_product_attribute_form_cards()) and the
 * sticky save bar with the given buttons.
 *
 * @param string $cards   pg_product_attribute_form_cards()
 * @param string $buttons The buttons inside the bar's group
 * @return string
 */
function pg_product_attribute_form_layout($cards, $buttons)
{
    return '
                    <div class="row">' . $cards . '
                        <div class="col-12 order-3 position-sticky" style="bottom:0; z-index:3;">
                            <nav class="buttons navigation text-center mb-7" aria-label="' . h(lang('data edit buttons')) . '">
                                <div class="container">
                                    <div class="btn-group flex-wrap justify-content-center">' . $buttons . '
                                    </div>
                                </div>
                            </nav>
                        </div>
                    </div>';
}

/**
 * The options a save of the form leaves, each with whether it is new or
 * changed, as pg_product_attribute_options_refusal() takes them. Pure.
 *
 * @param array $options pg_product_attribute_form_clean_options()
 * @param array $stored  the attribute's options now (id, label, no_value)
 * @return array $options, each with touched
 */
function pg_product_attribute_form_final_options($options, $stored)
{
    $stored = array_column((array) $stored, null, 'id');

    return array_map(function ($option) use ($stored) {
        return $option + array('touched' => pg_product_attribute_option_touched($stored[(int) $option['id']] ?? null, $option));
    }, (array) $options);
}

/**
 * Checks the posted name is free, the name, label and option labels fit
 * their columns, at least one option has a label, no label is given twice
 * and the mark can change as asked; errors are marked on the form. The required check stays in the
 * screens, which word it differently.
 *
 * @param liveform $liveform
 * @param string|null $id  Edited attribute's id, null on create
 * @return array  The posted options, cleaned (pg_product_attribute_form_clean_options())
 */
function pg_product_attribute_form_check($liveform, $id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/forms/product_attribute_kind_cards.php');

    // The columns are varchar(100) and varchar(255): a longer text would be
    // cut on save without an error, and a name cut to an existing one would
    // pass the uniqueness check below.
    if (($liveform->check_field_error('name') == false) && (pg_product_attribute_form_length($liveform->get_field_value('name')) > 100)) {
        $liveform->mark_error('name', lang(array('string' => '{var:1} can be at most {var:2} characters long.', 'vars' => array(lang('Name'), 100))));
    }

    if (pg_product_attribute_form_length($liveform->get_field_value('label')) > 255) {
        $liveform->mark_error('label', lang(array('string' => '{var:1} can be at most {var:2} characters long.', 'vars' => array(lang('Label'), 255))));
    }

    if ($liveform->check_field_error('name') == false) {
        $query = "SELECT COUNT(*) AS count FROM product_attributes WHERE (name = ?)";
        $values = array((string) $liveform->get_field_value('name'));

        if ($id !== null) {
            $query .= " AND (id != ?)";
            $values[] = (string) $id;
        }

        $result = db_q($query, $values) or output_error('Query failed.');
        $row = mysqli_fetch_assoc($result);

        if ((int) $row['count'] != 0) {
            $liveform->mark_error('name', lang('Sorry, the name that you entered is already in use, so please enter a different name.'));
        }
    }

    // What the save would make of the attribute and why it cannot: the use,
    // the mark, the kind and what it asks of the options.
    $sent = pg_product_attribute_form_settings_posted($liveform);
    $before = pg_product_attribute_setting((int) $id);
    $columns = pg_product_attribute_kinds_ready() ? (pg_product_attribute_form_kind_fields()[$sent['kind'] ?? $before['kind']] ?? array()) : array();
    $meaning = $sent['meaning'] ?? $before['meaning'];
    $allowed = pg_product_attribute_meaning_value_ready() ? pg_product_attribute_meaning_allowed($meaning) : array();
    $options = pg_product_attribute_form_clean_options(json_decode((string) $liveform->get_field_value('options'), true), $allowed ? array_merge($columns, array('meaning_value')) : $columns);
    $stored = ($id === null) ? array() : db_items("SELECT id, label, no_value" . ($columns ? ", image_name" : "") . " FROM product_attribute_options WHERE product_attribute_id = '" . (int) $id . "'");
    $refusal = '';

    foreach ($options as $index => $option) {
        // One of the meaning the attribute had is none of the new one's.
        if (isset($option['meaning_value']) && !in_array($option['meaning_value'], $allowed, true)) {
            $options[$index]['meaning_value'] = '';
        }

        foreach (array_intersect_key($option, array('color' => true, 'color2' => true)) as $column => $typed) {
            $options[$index][$column] = pg_product_attribute_color($typed);

            if (($options[$index][$column] === null) && ($refusal === '')) {
                require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_attribute_write.php');
                $refusal = pg_product_attribute_options_problem_text(array('kind' => 'color', 'index' => $index, 'label' => $option['label']), false);
            }
        }
    }

    if (($refusal === '') && in_array('image_name', $columns, true)) {
        $refusal = pg_product_attribute_form_pictures_refusal($options, $stored, array('id' => USER_ID, 'role' => USER_ROLE));
    }

    if ($refusal !== '') {
        $liveform->mark_error('options', h($refusal));
    }

    $problem = pg_product_attribute_settings_plan((int) $id, $before, $sent, pg_product_attribute_form_final_options($options, $stored))['problem'];

    if ($problem !== null) {
        $liveform->mark_error(pg_product_attribute_form_problem_field($problem, $sent, $before), h($problem['text']));
    }

    if (count($options) == 0) {
        $liveform->mark_error('options', lang('Please add an option.'));
    } else {
        $duplicate = pg_product_attribute_form_duplicate_label($options);

        if ($duplicate !== '') {
            $liveform->mark_error('options', lang(array('string' => 'The option {var:1} is entered more than once.', 'vars' => array(h($duplicate)))));
        }

        if (pg_product_attribute_form_long_label($options) !== '') {
            $liveform->mark_error('options', lang(array('string' => 'An option can be at most {var:1} characters long.', 'vars' => array(255))));
        }
    }

    return $options;
}

/**
 * How many products have each option of an attribute, options nobody has left
 * out: removing one takes it off them.
 *
 * @param int $attribute_id
 * @return array option id => products
 */
function pg_product_attribute_form_option_products($attribute_id)
{
    $products = array();

    foreach (db_items("SELECT option_id, COUNT(DISTINCT product_id) AS products FROM products_attributes_xref WHERE attribute_id = '" . (int) $attribute_id . "' GROUP BY option_id") as $row) {
        $products[(int) $row['option_id']] = (int) $row['products'];
    }

    return $products;
}

/**
 * How many products and product groups use an attribute; a delete removes
 * the attribute and its options from all of them.
 *
 * @param int $attribute_id
 * @return array list of (products, product groups)
 */
function pg_product_attribute_form_delete_counts($attribute_id)
{
    $first = function ($result) {
        $row = $result ? mysqli_fetch_row($result) : null;

        return $row ? (int) $row[0] : 0;
    };
    $attribute_id = (int) $attribute_id;

    return array(
        $first(db_q("SELECT COUNT(DISTINCT product_id) FROM products_attributes_xref WHERE attribute_id = ?", array($attribute_id))),
        $first(db_q("SELECT COUNT(DISTINCT product_group_id) FROM product_groups_attributes_xref WHERE attribute_id = ?", array($attribute_id))),
    );
}

/**
 * The Delete confirmation of Edit Product Attribute as lang() arguments.
 *
 * @param int $products
 * @param int $groups
 * @return array list of lang() arguments, one per sentence
 */
function pg_product_attribute_form_delete_confirm($products, $groups)
{
    $products = (int) $products;
    $groups = (int) $groups;

    if ($products > 0 && $groups > 0) {
        return array(array(
            'string' => 'WARNING: This product attribute and its options will be permanently deleted and removed from {var:1} product{suffix:1} and {var:2} product group{suffix:2}.',
            'vars' => array($products, $groups),
            'suffix' => array($products == 1 ? '' : 's', $groups == 1 ? '' : 's'),
        ));
    }

    if ($products > 0) {
        return array(array(
            'string' => 'WARNING: This product attribute and its options will be permanently deleted and removed from {var:1} product{suffix:1}.',
            'vars' => array($products),
            'suffix' => array($products == 1 ? '' : 's'),
        ));
    }

    if ($groups > 0) {
        return array(array(
            'string' => 'WARNING: This product attribute and its options will be permanently deleted and removed from {var:1} product group{suffix:1}.',
            'vars' => array($groups),
            'suffix' => array($groups == 1 ? '' : 's'),
        ));
    }

    return array(array('string' => 'WARNING: This {var:1} will be permanently deleted.', 'vars' => array(lang('product attribute'))));
}

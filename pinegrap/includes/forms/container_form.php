<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The container form, shared by the create and the edit screens
 * (add_container.php, edit_container.php): the options card, its Summary
 * script and the check of a posted container. The screens keep
 * what differs: the edit screen loads the record, fills the fields, posts
 * its id and offers delete; each writes its own row.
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
 * The form column (Options card: name and cost; Package card: the
 * dimensions and the weight in the site's units) and the
 * sticky status column (Status card: the Enabled switch; Summary card: the dimensions,
 * weight and cost in the shown units, filled and kept current by
 * pg_container_form_script(), then $status_rows), in the edit screen
 * layout of product_builder.php. Below lg the status column follows the
 * form in source order. The figures are typed in kilograms and
 * centimetres or pounds and inches (pg_site_metric_units()); the save
 * stores pounds and inches (pg_container_figure()).
 *
 * @param liveform  $liveform
 * @param string    $status_rows  More Summary rows (pg_container_form_status_row()), e.g. Last Modified on edit
 * @param bool|null $metric       The site's Units choice; null reads it
 * @return string  HTML
 */
function pg_container_form_cards($liveform, $status_rows = '', $metric = null)
{
    if ($metric === null) {
        $metric = pg_site_metric_units();
    }

    // The boxes take the site's units. They are text boxes: a number box
    // drops the comma of "12,5" in a browser of another language and posts
    // 125. pg_container_form_validate() holds the bounds.
    $unit_size = h(pg_measure_unit_label('length', $metric));
    $unit_weight = h(pg_measure_unit_label('weight', $metric));

    return '
                        <div class="col-12 lg:col-8 2xl:col-9 order-1">
                            <div class="card mb-7">
                                <h2 class="card-header bg-reset border-0 pg-title-section">
                                    ' . lang('Options') . '
                                </h2>
                                <div class="card-body pt-0">
                                    <div class="row">
                                        <div class="col-12 my-3">
                                            <label for="name" class="form-label">' . lang('Name') . '</label>
                                            <input type="text" name="name" id="name" maxlength="100" required value="' . h($liveform->get_field_value('name')) . '" class="form-control' . ($liveform->check_field_error('name') ? ' is-invalid' : '') . '" />
                                        </div>
                                        <div class="col-12 pg-field-span-3 my-3">
                                            <label for="cost" class="form-label">' . lang('Cost') . '</label>
                                            <label class="form-control form-adorn">
                                                <span class="form-adorn-text" aria-hidden="true">' . BASE_CURRENCY_SYMBOL . '</span>
                                                <input type="text" inputmode="decimal" autocomplete="off" id="cost" name="cost" value="' . h($liveform->get_field_value('cost')) . '" class="form-ghost' . ($liveform->check_field_error('cost') ? ' is-invalid' : '') . '" />
                                            </label>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="card mb-7">
                                <h2 class="card-header bg-reset border-0 pg-title-section">
                                    ' . lang('Package') . '
                                </h2>
                                <div class="card-body pt-0">
                                    <div class="row">
                                        <fieldset class="col-12 mt-3 mb-0">
                                            <legend class="form-label fs-md">' . lang('Dimensions') . '</legend>
                                            <div id="container_dimensions" class="row g-3">
                                                <div class="col-12 md:col-4">
                                                    <label for="length" class="form-label">' . lang('Length') . '<span class="pg-required-marker fg-danger ms-1" aria-hidden="true">*</span></label>
                                                    <label class="form-control form-adorn form-adorn-end">
                                                        <span class="form-adorn-text" aria-hidden="true">' . $unit_size . '</span>
                                                        <input type="text" inputmode="decimal" autocomplete="off" id="length" name="length" required value="' . h($liveform->get_field_value('length')) . '" class="form-ghost' . ($liveform->check_field_error('length') ? ' is-invalid' : '') . '" />
                                                    </label>
                                                </div>
                                                <div class="col-12 md:col-4">
                                                    <label for="width" class="form-label">' . lang('Width') . '<span class="pg-required-marker fg-danger ms-1" aria-hidden="true">*</span></label>
                                                    <label class="form-control form-adorn form-adorn-end">
                                                        <span class="form-adorn-text" aria-hidden="true">' . $unit_size . '</span>
                                                        <input type="text" inputmode="decimal" autocomplete="off" id="width" name="width" required value="' . h($liveform->get_field_value('width')) . '" class="form-ghost' . ($liveform->check_field_error('width') ? ' is-invalid' : '') . '" />
                                                    </label>
                                                </div>
                                                <div class="col-12 md:col-4">
                                                    <label for="height" class="form-label">' . lang('Height') . '<span class="pg-required-marker fg-danger ms-1" aria-hidden="true">*</span></label>
                                                    <label class="form-control form-adorn form-adorn-end">
                                                        <span class="form-adorn-text" aria-hidden="true">' . $unit_size . '</span>
                                                        <input type="text" inputmode="decimal" autocomplete="off" id="height" name="height" required value="' . h($liveform->get_field_value('height')) . '" class="form-ghost' . ($liveform->check_field_error('height') ? ' is-invalid' : '') . '" />
                                                    </label>
                                                </div>
                                            </div>
                                        </fieldset>
                                        <div class="col-12 pg-field-span-3 my-3">
                                            <label for="weight" class="form-label">' . lang('Weight') . '</label>
                                            <label class="form-control form-adorn form-adorn-end">
                                                <span class="form-adorn-text" aria-hidden="true">' . $unit_weight . '</span>
                                                <input type="text" inputmode="decimal" autocomplete="off" id="weight" name="weight" value="' . h($liveform->get_field_value('weight')) . '" class="form-ghost' . ($liveform->check_field_error('weight') ? ' is-invalid' : '') . '" />
                                            </label>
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
                                            <div class="switch"><input type="checkbox" name="enabled" id="enabled" value="1" class=""' . ($liveform->get_field_value('enabled') ? ' checked' : '') . ' /></div>
                                            <label for="enabled" class="">' . lang('Enabled') . '</label>
                                        </div>
                                    </div>
                                </div>
                                <div class="card mb-7">
                                    <h2 class="card-header bg-reset border-0 pg-title-section">
                                        ' . lang('Summary') . '
                                    </h2>
                                    <div class="card-body pt-0">
                                        <dl class="mb-0">
                                            <div class="d-flex justify-content-between gap-3 py-2 border-bottom">
                                                <dt class="fw-normal">' . lang('Dimensions') . '</dt>
                                                <dd class="mb-0 fw-bold text-end text-break" id="container_summary_dimensions" data-unit="' . $unit_size . '"></dd>
                                            </div>
                                            <div class="d-flex justify-content-between gap-3 py-2 border-bottom">
                                                <dt class="fw-normal">' . lang('Weight') . '</dt>
                                                <dd class="mb-0 fw-bold text-end text-break" id="container_summary_weight" data-unit="' . $unit_weight . '"></dd>
                                            </div>
                                            <div class="d-flex justify-content-between gap-3 py-2">
                                                <dt class="fw-normal">' . lang('Cost') . '</dt>
                                                <dd class="mb-0 fw-bold text-end text-break" id="container_summary_cost" data-symbol="' . h(html_entity_decode(BASE_CURRENCY_SYMBOL, ENT_QUOTES | ENT_HTML5, 'UTF-8')) . '" data-sign="' . h(pg_money_sign_pattern()) . '"></dd>
                                            </div>
                                            ' . $status_rows . '
                                        </dl>
                                    </div>
                                </div>
                            </div>
                        </div>
';
}

/**
 * One more Summary row of the status column. The rows before it carry
 * the dividing line, so a row starts with a top border.
 *
 * @param string $label  Plain text
 * @param string $value  HTML
 * @return string  HTML
 */
function pg_container_form_status_row($label, $value)
{
    return '
                                            <div class="d-flex justify-content-between gap-3 py-2 border-top">
                                                <dt class="fw-normal">' . h($label) . '</dt>
                                                <dd class="mb-0 fw-bold text-end text-break">' . $value . '</dd>
                                            </div>';
}

/**
 * The screen row: the columns (pg_container_form_cards()) and the sticky
 * save bar with the given buttons.
 *
 * @param string $cards    pg_container_form_cards()
 * @param string $buttons  The buttons inside the bar's group
 * @return string  HTML
 */
function pg_container_form_layout($cards, $buttons)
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
 * The script that fills the Summary of pg_container_form_cards() and
 * keeps it current; printed after the form.
 *
 * @return string  HTML
 */
function pg_container_form_script()
{
    return '
                    <script>
                    $(function() {
                        // The Summary shows the figures in the site units and
                        // follows every box.
                        function summary() {
                            var $dims = $("#container_summary_dimensions");
                            var figures = $.map(["length", "width", "height"], function(id) { return $.trim($("#" + id).val()); });
                            $dims.text($.grep(figures, function(f) { return f === ""; }).length ? "" : figures.join(" × ") + " " + $dims.attr("data-unit"));
                            var $weight = $("#container_summary_weight");
                            var weight = $.trim($("#weight").val());
                            $weight.text(weight === "" ? "" : weight + " " + $weight.attr("data-unit"));
                            var $cost = $("#container_summary_cost");
                            var cost = $.trim($("#cost").val());
                            $cost.text(cost === "" ? "" : pgMoneyPlaced($cost.attr("data-sign"), cost, $cost.attr("data-symbol")));
                        }
                        $("#length, #width, #height, #weight, #cost").on("input", summary);
                        summary();
                    });
                    </script>
';
}

/**
 * Check a posted container: name, length, width and height are required,
 * the name fits its column and is not used by another container, the
 * dimensions are greater than zero, and every figure fits its column (the
 * site runs a non-strict sql_mode, which would store a negative or
 * non-numeric figure as 0 and an oversized one as the column's limit). A
 * blank weight or cost is allowed. A metric figure is checked as it will
 * be stored, and a too large one is named in the units it was typed in.
 * Errors are marked on the liveform.
 *
 * @param liveform        $liveform
 * @param int             $container_id The container being edited, 0 for a new one
 * @param bool|array|null $metric       Figures typed in kilograms and centimetres
 *                                      (pg_container_typed_metric())
 * @return void
 */
function pg_container_form_validate($liveform, $container_id = 0, $metric = null)
{
    $liveform->validate_required_field('name', lang('Name is required.'));
    $liveform->validate_required_field('length', lang('Length is required.'));
    $liveform->validate_required_field('width', lang('Width is required.'));
    $liveform->validate_required_field('height', lang('Height is required.'));

    if (($liveform->check_field_error('name') == false) && (mb_strlen((string) $liveform->get_field_value('name'), 'UTF-8') > 100)) {
        $liveform->mark_error('name', lang('Sorry, the name must not be longer than 100 characters.'));
    }

    if ($liveform->check_field_error('name') == false) {
        $result = db_q("SELECT COUNT(*) AS count FROM containers WHERE (name = ?) AND (id != ?)", array((string) $liveform->get_field_value('name'), (string) $container_id));
        $row = $result ? mysqli_fetch_assoc($result) : null;

        if ($row && ($row['count'] != 0)) {
            $liveform->mark_error('name', lang('Sorry, the name that you entered is already in use, so please enter a different name.'));
        }
    }

    // The site's Units choice was changed while the screen was open: the form
    // comes back in the new units, the boxes nobody changed with their stored
    // figure and the typed ones as typed, to be looked at and saved again.
    if ($metric === null) {
        $post = pg_container_measures_posted($liveform);

        if (pg_measure_units_changed($post, pg_site_metric_units())) {
            foreach (array('length', 'width', 'height', 'weight') as $field) {
                if (!pg_measure_posted_unchanged($post + array($field . '_was' => '0'), $field)) {
                    $liveform->mark_error($field);
                } elseif (isset($post[$field . '_was'])) {
                    $liveform->assign_field_value($field, pg_container_box_value($post[$field . '_was'], $field, pg_site_metric_units()));
                }
            }

            $liveform->assign_field_value('measures_metric_was', pg_site_metric_units() ? '1' : '0');
            $liveform->mark_error('measures_metric_was', lang('The site\'s units of measure were changed while this screen was open, so nothing was saved. Check the marked figures: they are read in the units now shown beside them.'));

            return;
        }
    }

    // The largest figure as the box takes it, with its unit.
    $top = function ($field) use ($metric) {
        $typed_metric = pg_container_typed_metric($metric, $field);

        return pg_container_format_measure(pg_container_measure_max($field, $typed_metric)) . ' ' . pg_measure_unit_label($field, $typed_metric);
    };

    $checks = array(
        'length' => array(true, pg_container_dimension_max(), lang('Sorry, the length must be greater than zero.'), lang(array('string' => 'Sorry, the length must not be greater than {var:1}.', 'vars' => array($top('length'))))),
        'width' => array(true, pg_container_dimension_max(), lang('Sorry, the width must be greater than zero.'), lang(array('string' => 'Sorry, the width must not be greater than {var:1}.', 'vars' => array($top('width'))))),
        'height' => array(true, pg_container_dimension_max(), lang('Sorry, the height must be greater than zero.'), lang(array('string' => 'Sorry, the height must not be greater than {var:1}.', 'vars' => array($top('height'))))),
        'weight' => array(false, pg_container_dimension_max(), lang('Sorry, the weight must be a number of zero or more.'), lang(array('string' => 'Sorry, the weight must not be greater than {var:1}.', 'vars' => array($top('weight'))))),
        'cost' => array(false, pg_container_cost_max(), lang('Sorry, the cost must be an amount of zero or more.'), lang(array('string' => 'Sorry, the cost must not be greater than {var:1}.', 'vars' => array(pg_format_money(pg_container_cost_max(), BASE_CURRENCY_SYMBOL))))));

    foreach ($checks as $field => $check) {
        if ($liveform->check_field_error($field)) {
            continue;
        }

        // A figure left as it opened is not written
        // (pg_container_form_figures()), so there is nothing to check.
        if (($field !== 'cost') && pg_container_measure_unchanged($liveform, $field)) {
            continue;
        }

        $value = $liveform->get_field_value($field);

        // A blank weight or cost is stored as 0, "none".
        if (!$check[0] && is_scalar($value) && (trim((string) $value) === '')) {
            continue;
        }

        // A metric figure that reads as a number is checked as stored:
        // above zero and within the column once in inches or pounds.
        if (($field !== 'cost') && pg_container_typed_metric($metric, $field)
            && (pg_container_number_check($value, INF, false) === '')) {
            $value = pg_container_figure($value, $field, true);
        }

        $problem = ($field === 'cost') ? pg_container_cost_problem($value) : pg_container_number_check($value, $check[1], $check[0]);

        if ($problem === 'number') {
            $liveform->mark_error($field, $check[2]);
        } elseif ($problem === 'max') {
            $liveform->mark_error($field, $check[3]);
        }
    }

    // A new cost with a fraction its currency does not keep.
    if (!$liveform->check_field_error('cost') && (pg_currency_written_decimals(pg_shop_currency_code()) !== 2)) {
        $refusal = pg_money_fraction_refusal(
            lang('Cost'),
            (int) round(pg_parse_amount($liveform->get_field_value('cost')) * 100),
            pg_shop_currency_code(),
            $container_id ? db_value("SELECT cost FROM containers WHERE id = '" . (int) $container_id . "'") : null,
            $liveform->get_field_value('cost')
        );

        if ($refusal !== '') {
            $liveform->mark_error('cost', h($refusal));
        }
    }
}

/**
 * The largest length, width, height or weight: decimal(12,4) unsigned.
 *
 * @return float
 */
function pg_container_dimension_max()
{
    return 99999999.9999;
}

/**
 * The largest length, width, height or weight a box takes in the units it
 * is typed in: the column's top, converted and cut (never rounded up) to
 * four places, so the top typed in centimetres or kilograms still fits.
 *
 * @param string $field   'weight', 'length', 'width' or 'height'
 * @param bool   $metric
 * @return float
 */
function pg_container_measure_max($field, $metric)
{
    if (!$metric) {
        return pg_container_dimension_max();
    }

    $factor = ($field === 'weight') ? 0.45359237 : 2.54;

    return floor(pg_container_dimension_max() * $factor * 10000) / 10000;
}

/**
 * Whether a field's figure is typed in kilograms or centimetres: null reads
 * the site's Units choice, a bool holds for every field, a list names the
 * fields that are (the list's quick edit converts only the changed one).
 *
 * @param bool|array|null $metric
 * @param string          $field
 * @return bool
 */
function pg_container_typed_metric($metric, $field)
{
    if ($metric === null) {
        return pg_site_metric_units();
    }

    if (is_array($metric)) {
        return in_array($field, $metric, true);
    }

    return (bool) $metric;
}

/**
 * The largest cost: containers.cost is int(10) unsigned in cents.
 *
 * @return float
 */
function pg_container_cost_max()
{
    return 42949672.95;
}

/**
 * Whether a posted figure fits its column: '' when it does, 'number' when it
 * is not a number, is negative or (for a dimension) not above zero at the
 * column's four places, 'max' when it is above $max. A decimal comma is read
 * like a point.
 *
 * @param mixed $value
 * @param float $max
 * @param bool  $positive True when zero is refused too
 * @return string
 */
function pg_container_number_check($value, $max, $positive)
{
    if (!is_scalar($value)) {
        return 'number';
    }

    $text = trim((string) $value);

    if ((strpos($text, ',') !== false) && (strpos($text, '.') === false) && (substr_count($text, ',') === 1)) {
        $text = str_replace(',', '.', $text);
    }

    if (!is_numeric($text)) {
        return 'number';
    }

    $number = round((float) $text, 4);

    if (($number < 0) || ($positive && ($number <= 0))) {
        return 'number';
    }

    if ($number > round((float) $max, 4)) {
        return 'max';
    }

    return '';
}

/**
 * Whether a posted cost fits containers.cost, read as the save reads it
 * (pg_parse_amount()): '' when it does, 'number' when it is not an amount
 * or is negative, 'max' when it is above pg_container_cost_max(). Either
 * separator style is taken, thousands included ("1.250,00", "1,250.00").
 *
 * @param mixed $value
 * @return string
 */
function pg_container_cost_problem($value)
{
    return pg_container_number_check(is_scalar($value) ? pg_normalize_amount($value) : $value, pg_container_cost_max(), false);
}

/**
 * Whether a posted length, width or height is a number greater than zero.
 * The columns are unsigned decimals and the site runs a non-strict sql_mode,
 * so a negative or non-numeric value would be stored as 0. A "== 0" test let
 * those through on PHP 8, where "abc" == 0 and "-5" == 0 are both false.
 *
 * @param mixed $value
 * @return bool
 */
function pg_container_dimension_positive($value)
{
    return pg_container_number_check($value, INF, true) === '';
}

/**
 * A stored length, width or weight for a list: the panel's separators, up to
 * the column's four places, trailing zeros dropped (9.5000 is 9.5, 12.0000
 * is 12).
 *
 * @param mixed $value
 * @return string
 */
function pg_container_format_measure($value)
{
    $s = pg_number_separators();
    $text = pg_format_number($value, 4);

    if (strpos($text, $s['decimal']) !== false) {
        $text = rtrim(rtrim($text, '0'), $s['decimal']);
    }

    return $text;
}

/**
 * A checked length, width, height or weight as the figure to store: a
 * decimal comma read as a point, rounded to the column's four places, blank
 * as 0. A metric figure is converted to inches or pounds with the product
 * screen's conversion (pg_pb_measure_from_input()).
 *
 * @param mixed  $value
 * @param string $field   'weight', 'length', 'width' or 'height'
 * @param bool   $metric  The figure is in kilograms or centimetres
 * @return string
 */
function pg_container_figure($value, $field = 'length', $metric = false)
{
    $text = is_scalar($value) ? trim((string) $value) : '';

    if ((strpos($text, ',') !== false) && (strpos($text, '.') === false)) {
        $text = str_replace(',', '.', $text);
    }

    if (!is_numeric($text)) {
        return '0';
    }

    $number = $metric ? pg_pb_measure_from_input($text, $field, true) : round((float) $text, 4);

    return number_format($number, 4, '.', '');
}

/**
 * A container's stored size or weight as its box opens: in the site's
 * units, without extra zeros and with the panel's decimal mark; a zero
 * weight is left blank.
 *
 * @param mixed  $stored
 * @param string $field   'weight', 'length', 'width' or 'height'
 * @param bool   $metric
 * @return string
 */
function pg_container_box_value($stored, $field, $metric)
{
    if (($field === 'weight') && !((float) $stored > 0)) {
        return '';
    }

    return str_replace('.', pg_number_separators()['decimal'], pg_pb_measure_for_screen((float) $stored, $field, $metric));
}

/**
 * The sizes and the weight on the container screen with what their boxes
 * opened with, as pg_measure_posted_unchanged() reads them; a new container
 * has no opened figures.
 *
 * @param liveform $liveform
 * @return array
 */
function pg_container_measures_posted($liveform)
{
    $post = array();

    foreach (array('length', 'width', 'height', 'weight') as $field) {
        $post[$field] = $liveform->get_field_value($field);

        if ((string) $liveform->get_field_value($field . '_was') !== '') {
            $post[$field . '_was'] = $liveform->get_field_value($field . '_was');
        }
    }

    $post['measures_metric_was'] = $liveform->get_field_value('measures_metric_was');

    return $post;
}

/**
 * Whether a size or the weight on the container screen was left as its box
 * opened (pg_measure_posted_unchanged()); false on a form that carries no
 * opened figures: a new container, the list's quick edit.
 *
 * @param liveform $liveform
 * @param string   $field   'weight', 'length', 'width' or 'height'
 * @return bool
 */
function pg_container_measure_unchanged($liveform, $field)
{
    return pg_measure_posted_unchanged(pg_container_measures_posted($liveform), $field);
}

/**
 * The sizes and the weight a save writes, column => figure to store. One
 * left as it opened is not among them: it keeps what is stored.
 *
 * @param liveform        $liveform
 * @param bool|array|null $metric  pg_container_typed_metric()
 * @return array
 */
function pg_container_form_figures($liveform, $metric = null)
{
    $figures = array();

    foreach (array('length', 'width', 'height', 'weight') as $field) {
        if (!pg_container_measure_unchanged($liveform, $field)) {
            $figures[$field] = pg_container_figure($liveform->get_field_value($field), $field, pg_container_typed_metric($metric, $field));
        }
    }

    return $figures;
}

/**
 * Write a checked container (pg_container_form_validate()) over the stored
 * one: the changed figures at the columns' four places, the cost in minor
 * units, and who changed it when. Used by the edit screen and the list's quick
 * edit (includes/fn/container_list_edit.php).
 *
 * @param liveform        $liveform
 * @param int             $container_id
 * @param int             $user_id
 * @param bool|array|null $metric  Figures typed in kilograms and centimetres
 *                                 (pg_container_typed_metric())
 * @return bool    whether the query ran
 */
function pg_container_form_save($liveform, $container_id, $user_id, $metric = null)
{
    $cost = (int) round(pg_parse_amount($liveform->get_field_value('cost')) * 100);
    $figures = pg_container_form_figures($liveform, $metric);
    $figure_columns = '';

    foreach (array_keys($figures) as $column) {
        $figure_columns .= $column . " = ?,
            ";
    }

    return (bool) db_q(
        "UPDATE containers
        SET
            name = ?,
            enabled = ?,
            " . $figure_columns . "cost = ?,
            last_modified_user_id = ?,
            last_modified_timestamp = UNIX_TIMESTAMP()
        WHERE id = ?",
        array_merge(array(
            (string) $liveform->get_field_value('name'),
            $liveform->get_field_value('enabled') ? '1' : '0',
        ), array_values($figures), array(
            (string) $cost,
            (string) (int) $user_id,
            (string) (int) $container_id,
        )));
}

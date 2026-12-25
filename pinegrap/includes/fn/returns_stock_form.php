<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The fields that ask where the goods of a return went, on the return's
 * screen (view_return.php) and, in their short form, on the form that records
 * a counter sale's return (add_return.php). What they post is read by
 * pg_return_stock_posted() and pg_return_stock_short().
 *
 * Loaded by its callers.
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
 * A select's options. Pure.
 *
 * @param array  $options value => label (plain text)
 * @param string $chosen
 * @return string HTML
 */
function pg_return_stock_options(array $options, $chosen)
{
    $html = '';

    foreach ($options as $value => $label) {
        $html .= '<option value="' . h((string) $value) . '"' . (((string) $value === (string) $chosen) ? ' selected' : '') . '>' . h($label) . '</option>';
    }

    return $html;
}

/**
 * The fields of a return's lines. Lines that are not asked are left out, or
 * say why in a sentence; '' when there is nothing to ask or say.
 *
 * @param array    $lines     pg_return_stock_lines()
 * @param array    $locations pg_stock_locations(), array() without locations
 * @param callable $value     function ($field, $default): what to show, the
 *                            typed text after a refusal
 * @return string HTML
 */
function pg_return_stock_fields_html(array $lines, array $locations, callable $value)
{
    $html = '';
    $asked = false;

    foreach ($lines as $id => $line) {
        if ($line['state'] === 'none') {
            continue;
        }

        $head = '
                            <div class="fw-semibold text-break">' . h($line['name']) . ' <span class="fg-secondary fw-normal">· ' . h(lang(array('string' => '{var:1} returned', 'vars' => array($line['quantity'])))) . '</span></div>';

        if ($line['state'] !== 'ask') {
            $html .= '
                        <div class="border-top py-5">' . $head . '
                            <div class="form-text">' . h(pg_return_stock_state_text($line)) . '</div>
                        </div>';
            continue;
        }

        $asked = true;
        $said = ($line['fit_quantity'] !== null);
        $boxes = '';
        $units = 0;

        foreach ($line['parts'] as $product_id => $part) {
            if (!$part['asks']) {
                $boxes .= $line['bundle'] ? '
                                <div class="col-12 small fg-secondary text-break">' . h($part['name']) . ': ' . h(($part['why'] === 'gone') ? lang('The product was deleted, so it has no stock.') : (($part['why'] === 'recycled') ? lang('The product is in the Recycle Bin, so its stock stays as it is.') : lang('The stock of this product is not tracked.'))) . '</div>' : '';
                continue;
            }

            $units += $part['units'];
            $name = $line['bundle'] ? 'part_' . $id . '_' . $product_id : 'fit_' . $id;
            $label = $line['bundle']
                ? lang(array('string' => '{var:1}: fit for sale, of {var:2}', 'vars' => array($part['name'], $part['units'])))
                : lang(array('string' => 'Fit for sale, of {var:1}', 'vars' => array($part['units'])));
            $boxes .= '
                                <div class="col-12 md:col-4">
                                    <label for="' . $name . '" class="form-label text-break">' . h($label) . '</label>
                                    <input type="number" class="form-control" name="' . $name . '" id="' . $name . '" value="' . h($value($name, $said ? (string) array_sum($part['fit']) : '')) . '" min="0" max="' . $part['units'] . '" step="1" inputmode="numeric" autocomplete="off" data-pg-fit>
                                </div>';
        }

        $places = pg_return_stock_places($locations, true, $line['fit_location_id']);
        $closed = pg_return_stock_places($locations, false, $line['unfit_location_id']);

        if ($places) {
            $boxes .= '
                                <div class="col-12 md:col-6">
                                    <label for="fit_into_' . $id . '" class="form-label">' . h(lang('They go into')) . '</label>
                                    <select class="form-control" name="fit_into_' . $id . '" id="fit_into_' . $id . '" data-pg-fit-into>' . pg_return_stock_options(array('' => lang('Not into stock')) + $places, $value('fit_into_' . $id, $line['fit_location_id'] ? (string) $line['fit_location_id'] : '')) . '</select>
                                </div>';
        }

        $html .= '
                        <div class="border-top py-5" data-pg-return-line="' . $units . '">' . $head . '
                            <div class="row g-5 mt-0 align-items-end">' . $boxes . '
                            </div>
                            <div class="row g-5 mt-0 align-items-end" data-pg-unfit>
                                ' . ($closed ? '<div class="col-12 md:col-4">
                                    <label for="unfit_into_' . $id . '" class="form-label">' . h(lang('Not fit for sale')) . ' <span data-pg-unfit-count></span></label>
                                    <select class="form-control" name="unfit_into_' . $id . '" id="unfit_into_' . $id . '">' . pg_return_stock_options(array('' => lang('Nowhere, thrown away')) + $closed, $value('unfit_into_' . $id, $line['unfit_location_id'] ? (string) $line['unfit_location_id'] : '')) . '</select>
                                </div>' : '') . '
                                <div class="col-12 md:col-6">
                                    <label for="unfit_reason_' . $id . '" class="form-label">' . h(lang('Why they are not fit')) . ' <span class="fg-secondary fw-normal">(' . h(lang('optional')) . ')</span></label>
                                    <input type="text" class="form-control" name="unfit_reason_' . $id . '" id="unfit_reason_' . $id . '" value="' . h($value('unfit_reason_' . $id, $line['reason'])) . '" maxlength="' . PG_STOCK_NOTE_LENGTH . '" autocomplete="off">
                                </div>
                            </div>
                        </div>';
    }

    if (!$asked) {
        return $html;
    }

    return '
                        <div class="form-text mt-0 mb-5">' . h($locations
            ? lang('How many units can be sold again, and where they go. Leave a box empty to change no stock. The others can be kept at a location closed to sale.')
            : lang('How many units can be sold again: they are added to the stock. Leave a box empty to change no stock.')) . '</div>' . $html
        . pg_return_stock_script($locations ? pg_stock_default_location() : 0);
}

/**
 * Shows the fields of the units not fit only while there are some, and
 * offers the default location with the first figure typed.
 *
 * @param int $default_id
 * @return string HTML
 */
function pg_return_stock_script($default_id)
{
    return '
                        <script>
                            (function () {
                                document.querySelectorAll("[data-pg-return-line]").forEach(function (line) {
                                    var boxes = line.querySelectorAll("[data-pg-fit]");
                                    var into = line.querySelector("[data-pg-fit-into]");
                                    var unfit = line.querySelector("[data-pg-unfit]");
                                    var count = line.querySelector("[data-pg-unfit-count]");

                                    var draw = function (typed) {
                                        var said = false;
                                        var fit = 0;

                                        boxes.forEach(function (box) {
                                            said = said || (box.value !== "");
                                            fit += Math.max(0, parseInt(box.value, 10) || 0);
                                        });

                                        var left = Number(line.getAttribute("data-pg-return-line")) - fit;

                                        unfit.hidden = !said || (left <= 0);

                                        if (count) {
                                            count.textContent = (left > 0) ? "(" + left + ")" : "";
                                        }

                                        if (typed && into && (fit > 0) && (into.value === "") && into.querySelector("option[value=\"' . (int) $default_id . '\"]")) {
                                            into.value = "' . (int) $default_id . '";
                                        }
                                    };

                                    boxes.forEach(function (box) {
                                        box.addEventListener("input", function () {
                                            draw(true);
                                        });
                                    });

                                    draw(false);
                                });
                            })();
                        </script>';
}

/**
 * The card of a received return: where each line's units stand, and the
 * fields that say it or put it right, folded.
 *
 * @param array    $lines     pg_return_stock_lines()
 * @param array    $locations
 * @param callable $value
 * @param string   $form_keys the hidden fields every form of the screen posts
 * @param bool     $open      unfold the fields (after a refusal)
 * @return string HTML, '' when no line has anything to say
 */
function pg_return_stock_card_html(array $lines, array $locations, callable $value, $form_keys, $open)
{
    $fields = pg_return_stock_fields_html($lines, $locations, $value);

    if ($fields === '') {
        return '';
    }

    $stands = '';
    $asks = false;
    $said = false;

    foreach ($lines as $line) {
        $asks = $asks || ($line['state'] === 'ask');
        $text = pg_return_stock_line_text($line);

        if ($text !== '') {
            $said = true;
            $stands .= '
                        <li class="mb-3 text-break"><span class="fw-semibold">' . h($line['name']) . '</span><div class="small fg-secondary">' . h($text) . '</div></li>';
        }
    }

    return '
            <div class="card mb-7" id="goods_in_stock">
                <div class="card-header bg-reset border-0 pg-title-section d-flex justify-content-between align-items-center">
                    <span>' . h(lang('Goods in Stock')) . '</span>
                </div>
                <div class="card-body">
                    ' . ($said ? '<ul class="list-unstyled mb-5">' . $stands . '
                    </ul>' : '<p class="small fg-secondary">' . h(lang('Nobody has said where these goods went, so they changed no stock.')) . '</p>') . '
                    ' . ($asks ? '<details' . ($open ? ' open' : '') . '>
                        <summary class="mb-5">' . h($said ? lang('Put it right') : lang('Say where they went')) . '</summary>
                        <form method="post" action="view_return.php">
                            ' . $form_keys . '
                            <input type="hidden" name="stock_seen" value="' . h(pg_return_stock_seen($lines)) . '" autocomplete="off">' . $fields . '
                            <button type="submit" name="action" value="stock" class="pg-button pg-button-fill"><i class="bi bi-box-seam me-1" aria-hidden="true"></i>' . h(lang('Save the Stock')) . '</button>
                        </form>
                    </details>' : ($said ? '' : $fields)) . '
                </div>
            </div>';
}

/**
 * The short form for a counter sale: the card under the items to return.
 *
 * @param array    $lines     pg_return_stock_lines() of the lines with
 *                            something left
 * @param array    $locations
 * @param callable $value
 * @return string HTML, '' when no line's stock is asked for
 */
function pg_return_stock_short_html(array $lines, array $locations, callable $value)
{
    $boxes = '';

    foreach ($lines as $id => $line) {
        if ($line['state'] !== 'ask') {
            continue;
        }

        $boxes .= '
                            <div class="col-12 md:col-6">
                                <label for="fit_' . $id . '" class="form-label text-break">' . h(lang(array('string' => '{var:1}: fit for sale', 'vars' => array($line['name'])))) . '</label>
                                <input type="number" class="form-control" name="fit_' . $id . '" id="fit_' . $id . '" value="' . h($value('fit_' . $id, '')) . '" min="0" max="' . $line['quantity'] . '" step="1" inputmode="numeric" autocomplete="off" placeholder="' . h(lang('All of them')) . '">
                            </div>';
    }

    if ($boxes === '') {
        return '';
    }

    $places = $locations ? pg_return_stock_places($locations, true) : array('stock' => lang('Into the stock'));
    $closed = pg_return_stock_places($locations, false);
    $open = ($value('fit_into', '') !== '') || ($value('unfit_into', '') !== '');

    foreach ($lines as $id => $line) {
        $open = $open || ($value('fit_' . $id, '') !== '');
    }

    return '
                <div class="card mb-7">
                    <div class="card-header bg-reset border-0 pg-title-section d-flex justify-content-between align-items-center">
                        <span>' . h(lang('Goods in Stock')) . '</span>
                    </div>
                    <div class="card-body">
                        <div class="pg-field-span-6">
                            <label for="fit_into" class="form-label">' . h(lang('The units fit for sale go into')) . '</label>
                            <select class="form-control" name="fit_into" id="fit_into">' . pg_return_stock_options(array('' => lang('Not into stock')) + $places, $value('fit_into', '')) . '</select>
                        </div>
                        <details class="mt-5"' . ($open ? ' open' : '') . '>
                            <summary class="mb-5">' . h(lang('Some are not fit for sale')) . '</summary>
                            <div class="row g-5 align-items-end">' . $boxes . '
                            </div>
                            <div class="row g-5 mt-0 align-items-end">
                                ' . ($closed ? '<div class="col-12 md:col-6">
                                    <label for="unfit_into" class="form-label">' . h(lang('The others go into')) . '</label>
                                    <select class="form-control" name="unfit_into" id="unfit_into">' . pg_return_stock_options(array('' => lang('Nowhere, thrown away')) + $closed, $value('unfit_into', '')) . '</select>
                                </div>' : '') . '
                                <div class="col-12 md:col-6">
                                    <label for="unfit_reason" class="form-label">' . h(lang('Why they are not fit')) . ' <span class="fg-secondary fw-normal">(' . h(lang('optional')) . ')</span></label>
                                    <input type="text" class="form-control" name="unfit_reason" id="unfit_reason" value="' . h($value('unfit_reason', '')) . '" maxlength="' . PG_STOCK_NOTE_LENGTH . '" autocomplete="off">
                                </div>
                            </div>
                        </details>
                    </div>
                </div>';
}

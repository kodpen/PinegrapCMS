<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The tax zone form, shared by the create and the edit screens
 * (add_tax_zone.php, edit_tax_zone.php): the form column (options,
 * countries and states cards), the sticky status column with the Summary,
 * the sticky save bar, the country and state lists with the zone's own picks
 * selected, the posted values and the blank name check of a refused save,
 * and the writing of the posted country and state links. The screens keep
 * what differs: the edit screen loads the zone, posts its id, offers delete
 * and clears the old links first; each writes its own row.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The No country mark is the shipping zone form's (pg_zone_no_country_mark()).
require_once(PG_FUNCTIONS_DIR . '/includes/forms/zone_form.php');

/**
 * The options of a multiple select in the order given, the chosen ones
 * selected.
 *
 * @param array $items        Rows with 'id' and 'label' (plain text)
 * @param array $selected_ids The ids to select
 * @return string  HTML
 */
function pg_tax_zone_form_option_list($items, $selected_ids)
{
    $selected_ids = array_map('strval', $selected_ids);
    $output = '';

    foreach ($items as $item) {
        $selected = in_array((string) $item['id'], $selected_ids, true) ? ' selected="selected"' : '';
        $output .= '<option value="' . h($item['id']) . '"' . $selected . '>' . h($item['label']) . '</option>';
    }

    return $output;
}

/**
 * The country or state ids of a posted multiple select: the non-empty
 * values as text. Anything but a list of values gives none.
 *
 * @param mixed $posted
 * @return array
 */
function pg_tax_zone_form_link_ids($posted)
{
    $ids = array();

    if (!is_array($posted)) {
        return $ids;
    }

    foreach ($posted as $id) {
        if (is_scalar($id) && $id) {
            $ids[] = (string) $id;
        }
    }

    return $ids;
}

/**
 * The posted form as the screens redraw it: the name trimmed, the rate as
 * typed (parse_tax_rate() reads it on the write) and the chosen country and
 * state ids. A missing or non-scalar value is empty.
 *
 * @param array $post The posted form ($_POST)
 * @return array  'name', 'tax_rate', 'allowed_countries', 'allowed_states'
 */
function pg_tax_zone_form_post_values($post)
{
    $values = array();

    foreach (array('name', 'tax_rate') as $key) {
        $values[$key] = (isset($post[$key]) && is_scalar($post[$key])) ? (string) $post[$key] : '';
    }

    $values['name'] = trim($values['name']);
    $values['allowed_countries'] = pg_tax_zone_form_link_ids($post['allowed_countries'] ?? null);
    $values['allowed_states'] = pg_tax_zone_form_link_ids($post['allowed_states'] ?? null);

    return $values;
}

/**
 * The sentence that says a tax zone with no country taxes no address: the
 * tax lookup finds an address's zones through their countries
 * (get_tax_rate_for_address()), so states alone tax nobody. It warns
 * only; the zone is saved.
 *
 * @return string
 */
function pg_tax_zone_form_no_country_text()
{
    return lang('No country is chosen: this zone taxes no address.');
}

/**
 * The notice a save leaves for All Tax Zones when the zone was saved with
 * no country, else ''. States do not count.
 *
 * @param array $country_ids the posted Countries
 * @return string
 */
function pg_tax_zone_form_no_country_notice($country_ids)
{
    foreach ((array) $country_ids as $id) {
        if (is_scalar($id) && ((int) $id > 0)) {
            return '';
        }
    }

    return pg_tax_zone_form_no_country_text();
}

/**
 * The message for a blank tax zone name, or '': a zone with no name is an
 * empty row in All Tax Zones.
 *
 * @param string $name
 * @return string
 */
function pg_tax_zone_form_name_error($name)
{
    return (trim((string) $name) === '') ? lang('Enter a name.') : '';
}

/**
 * The state items of the form from rows in state name order with 'id',
 * 'name', 'country_name' and 'country_code' (null for a state without a
 * country): "Country: State" with the country named in the panel's
 * language (pg_geo_country_label()), ordered by that name, the given state
 * order kept within each country.
 *
 * @param array $rows
 * @return array  Rows with 'id', 'country' and 'label' (plain text)
 */
function pg_tax_zone_form_state_items($rows)
{
    $states = array();

    foreach ($rows as $row) {
        $country_label = isset($row['country_name']) ? pg_geo_country_label($row['country_name'], (string) ($row['country_code'] ?? '')) : '';
        $states[] = array('id' => $row['id'], 'country' => $country_label, 'label' => $country_label . ': ' . $row['name']);
    }

    return pg_geo_sort_by_label($states, 'country');
}

/**
 * The country and state options of the form, a tax zone's own links
 * selected, or the given ids when a refused post is drawn again.
 *
 * @param int        $tax_zone_id The zone being edited, 0 for a new one
 * @param array|null $selected    'allowed_countries' and 'allowed_states'
 *                                ids to select instead of the zone's links
 * @return array  'countries' and 'states' (HTML)
 */
function pg_tax_zone_form_choices($tax_zone_id = 0, $selected = null)
{
    $countries = array();
    $states = array();
    $zone_country_ids = array();
    $zone_state_ids = array();

    foreach (db_items("SELECT id, name, code FROM countries") as $row) {
        $countries[] = array('id' => $row['id'], 'label' => pg_geo_country_label($row['name'], $row['code']));
    }

    // Named and ordered in the panel's language (pg_geo_country_label()).
    $countries = pg_geo_sort_by_label($countries);

    $states = pg_tax_zone_form_state_items(db_items(
        "SELECT states.id, states.name, countries.name AS country_name, countries.code AS country_code
        FROM states
        LEFT JOIN countries ON countries.id = states.country_id
        ORDER BY states.name"));

    if ($selected !== null) {
        $zone_country_ids = (array) ($selected['allowed_countries'] ?? array());
        $zone_state_ids = (array) ($selected['allowed_states'] ?? array());
    } elseif ($tax_zone_id > 0) {
        $result = db_q("SELECT country_id FROM tax_zones_countries_xref WHERE tax_zone_id = ?", array((int) $tax_zone_id)) or output_error('Query failed.');

        while ($row = mysqli_fetch_assoc($result)) {
            $zone_country_ids[] = $row['country_id'];
        }

        $result = db_q("SELECT state_id FROM tax_zones_states_xref WHERE tax_zone_id = ?", array((int) $tax_zone_id)) or output_error('Query failed.');

        while ($row = mysqli_fetch_assoc($result)) {
            $zone_state_ids[] = $row['state_id'];
        }
    }

    return array(
        'countries' => pg_tax_zone_form_option_list($countries, $zone_country_ids),
        'states' => pg_tax_zone_form_option_list($states, $zone_state_ids),
    );
}

/**
 * The form column (Options, Countries and States cards) and the sticky
 * status column (a Summary of the name, the rate and the number of
 * countries and states as they are picked, then the screen's own rows: the
 * last change on edit); the screens wrap it in pg_tax_zone_form_layout().
 *
 * @param array|null $values          'name', 'tax_rate' (as stored, or as
 *                                    typed on a refused post); null on create
 * @param string     $country_options pg_tax_zone_form_choices()['countries']
 * @param string     $state_options   pg_tax_zone_form_choices()['states']
 * @param array      $errors          Field => message; 'name' is printed under the name field
 * @param string     $status_rows     More Summary rows (pg_tax_zone_form_status_row()), HTML
 * @return string  HTML
 */
function pg_tax_zone_form_cards($values, $country_options, $state_options, $errors = array(), $status_rows = '')
{
    $name = ($values === null) ? '' : (string) ($values['name'] ?? '');

    // 8.250 as stored reads as 8.25 and "8,25" as typed as 8.25; zero stays
    // 0, not an empty box; an unreadable rate leaves the box empty.
    $tax_rate = ($values === null) ? NULL : parse_tax_rate($values['tax_rate'] ?? '');
    $tax_rate_text = ($tax_rate === NULL) ? '' : format_tax_rate($tax_rate);
    $tax_rate_attribute = ($tax_rate === NULL) ? '' : ' value="' . h($tax_rate_text) . '"';

    $name_error = isset($errors['name']) ? (string) $errors['name'] : '';
    $name_class = ($name_error !== '') ? ' is-invalid' : '';
    $name_aria = ($name_error !== '') ? ' aria-invalid="true" aria-describedby="name-error"' : '';
    $name_feedback = ($name_error !== '') ? '
                                            <div id="name-error" class="invalid-feedback d-block">' . h($name_error) . '</div>' : '';

    $country_count = substr_count($country_options, ' selected="selected"');

    $summary = pg_tax_zone_form_status_row(lang('Name'), '<span id="tax_zone_summary_name">' . h($name) . '</span>', false)
        . pg_tax_zone_form_status_row(lang('Tax Rate'), '<span id="tax_zone_summary_rate" data-template="' . h(lang('{var:1}%')) . '" data-decimal="' . h(pg_number_separators()['decimal']) . '">' . h(pg_tax_zone_form_rate_label($tax_rate_text)) . '</span>', false)
        . pg_tax_zone_form_status_row(lang('Countries'), '<span id="tax_zone_summary_countries">' . $country_count . '</span>', false)
        . pg_tax_zone_form_status_row(lang('States'), '<span id="tax_zone_summary_states">' . substr_count($state_options, ' selected="selected"') . '</span>', $status_rows === '')
        . $status_rows;

    return '
                        <div class="col-12 lg:col-8 2xl:col-9 order-1">
                            <div class="card mb-7">
                                <h2 class="card-header bg-reset border-0 pg-title-section">
                                    ' . lang('Options') . '
                                </h2>
                                <div class="card-body pt-0">
                                    <div class="row">
                                        <div class="col-12 my-3">
                                            <label for="name" class="form-label">' . lang('Tax Zone Name') . '</label>
                                            <input type="text" name="name" id="name" maxlength="50" value="' . h($name) . '" placeholder="' . h(lang('Tax Zone Name')) . '" class="form-control' . $name_class . '" required' . $name_aria . ' />' . $name_feedback . '
                                        </div>
                                        <div class="col-12 pg-field-span-3 my-3">
                                            <label for="tax_rate" class="form-label">' . lang('Tax Rate') . ' (%)</label>
                                            <input type="number" min="0" max="100" step="0.001" name="tax_rate" id="tax_rate" required' . $tax_rate_attribute . ' class="form-control" />
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="card mb-7">
                                <h2 class="card-header bg-reset border-0 pg-title-section">
                                    ' . lang('Tax Zone Countries') . '
                                </h2>
                                <div class="card-body pt-0">
                                    <label for="allowed_countries" class="form-label">' . lang('Countries') . '</label>
                                    <select data-pg-combobox class="form-control w-100" data-placeholder="' . lang('Click to select country(s)') . '" id="allowed_countries" name="allowed_countries[]" multiple="multiple" aria-describedby="tax_zone_member_warning">' . $country_options . '</select>
                                    ' . pg_zone_no_country_mark('tax_zone_member_warning', pg_tax_zone_form_no_country_text(), $country_count > 0) . '
                                </div>
                            </div>
                            <div class="card mb-7">
                                <h2 class="card-header bg-reset border-0 pg-title-section">
                                    ' . lang('Tax Zone States or Provinces') . '
                                </h2>
                                <div class="card-body pt-0">
                                    <label for="allowed_states" class="form-label">' . lang('States') . '</label>
                                    <select data-pg-combobox class="form-control w-100" data-placeholder="' . lang('Click to select state(s)') . '" id="allowed_states" name="allowed_states[]" multiple="multiple">' . $state_options . '</select>' . pg_fields_script() . '
                                </div>
                            </div>
                        </div>
                        <div class="col-12 lg:col-4 2xl:col-3 order-2">
                            <!-- 3.3rem: the fixed control panel header covers the top of the window. -->
                            <div class="position-sticky" style="top:3.3rem;">
                                <div class="card mb-7">
                                    <h2 class="card-header bg-reset border-0 pg-title-section">
                                        ' . lang('Summary') . '
                                    </h2>
                                    <div class="card-body pt-0">
                                        <dl class="mb-0">' . $summary . '
                                        </dl>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <script>
                            // The Summary follows the fields as they change; jQuery hears a
                            // pick of the combobox whatever engine draws it.
                            (function () {
                                function follow(id, summary_id, read) {
                                    var field = document.getElementById(id);
                                    var summary = document.getElementById(summary_id);
                                    var update = function () { summary.textContent = read(field); };
                                    field.addEventListener("input", update);
                                    jQuery(field).on("change", update);
                                }
                                var value = function (field) { return field.value; };
                                // The rate as the tax zone list writes it: the panel
                                // decimal separator and the sign where the language puts it;
                                // an empty box leaves the row empty.
                                var rate = function (field) {
                                    var summary = document.getElementById("tax_zone_summary_rate");
                                    if (field.value === "") return "";
                                    return summary.getAttribute("data-template").replace("{var:1}", field.value.replace(".", summary.getAttribute("data-decimal")));
                                };
                                var count = function (field) { return String(field.selectedOptions.length); };
                                follow("name", "tax_zone_summary_name", value);
                                follow("tax_rate", "tax_zone_summary_rate", rate);
                                follow("allowed_countries", "tax_zone_summary_countries", count);
                                // The No country mark shows while no country is chosen.
                                jQuery("#allowed_countries").on("change", function () {
                                    document.getElementById("tax_zone_member_warning").classList.toggle("d-none", this.selectedOptions.length > 0);
                                });
                                follow("allowed_states", "tax_zone_summary_states", count);
                            })();
                        </script>';
}

/**
 * The tax rate for the Summary, written the way the tax zone list writes it:
 * the decimals the rate has, the panel's separators and the sign on the side
 * the language puts it (TR "%8,25"). An empty rate is ''.
 *
 * @param string $tax_rate_text format_tax_rate() output, or ''
 * @return string plain text
 */
function pg_tax_zone_form_rate_label($tax_rate_text)
{
    $tax_rate_text = (string) $tax_rate_text;

    if ($tax_rate_text === '') {
        return '';
    }

    $decimals = (strpos($tax_rate_text, '.') === false) ? 0 : strlen($tax_rate_text) - strpos($tax_rate_text, '.') - 1;

    return lang(array('string' => '{var:1}%', 'vars' => array(pg_format_number($tax_rate_text, $decimals))));
}

/**
 * One Summary row of the status column: a label and its value.
 *
 * @param string $label  The label, plain text
 * @param string $value  The value, already HTML
 * @param bool   $last   False draws the line under the row
 * @return string
 */
function pg_tax_zone_form_status_row($label, $value, $last = true)
{
    return '
                                            <div class="d-flex justify-content-between gap-3 py-2' . ($last ? '' : ' border-bottom') . '">
                                                <dt class="fw-normal">' . h($label) . '</dt>
                                                <dd class="mb-0 fw-bold text-end text-break">' . $value . '</dd>
                                            </div>';
}

/**
 * The screen row: the columns (pg_tax_zone_form_cards()) and the sticky
 * save bar with the given buttons.
 *
 * @param string $cards    pg_tax_zone_form_cards()
 * @param string $buttons  The buttons inside the bar's group
 * @return string
 */
function pg_tax_zone_form_layout($cards, $buttons)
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

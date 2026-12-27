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
 * The posted form as the screens redraw it: the name trimmed, the taxes as
 * typed (pg_zone_taxes_typed() reads them) and the chosen country and state
 * ids. A missing or non-scalar value is empty.
 *
 * @param array $post The posted form ($_POST)
 * @return array  'name', 'taxes', 'allowed_countries', 'allowed_states'
 */
function pg_tax_zone_form_post_values($post)
{
    $values = array('name' => (isset($post['name']) && is_scalar($post['name'])) ? trim((string) $post['name']) : '');
    $values['taxes'] = pg_tax_zone_form_post_taxes($post['tax_names'] ?? null, $post['tax_rates'] ?? null);
    $values['allowed_countries'] = pg_tax_zone_form_link_ids($post['allowed_countries'] ?? null);
    $values['allowed_states'] = pg_tax_zone_form_link_ids($post['allowed_states'] ?? null);

    return $values;
}

/**
 * The posted rows of the Taxes part, as typed: a row left wholly blank beside
 * another is dropped, and there is always one. Pure.
 *
 * @param mixed $names tax_names[]
 * @param mixed $rates tax_rates[]
 * @return array of ['name' => string, 'rate' => string]
 */
function pg_tax_zone_form_post_taxes($names, $rates)
{
    $names = is_array($names) ? array_values($names) : array();
    $rates = is_array($rates) ? array_values($rates) : array();
    $rows = array();

    for ($i = 0; $i < max(count($names), count($rates)); $i++) {
        $name = is_scalar($names[$i] ?? null) ? trim((string) $names[$i]) : '';
        $rate = is_scalar($rates[$i] ?? null) ? trim((string) $rates[$i]) : '';

        if (($name !== '') || ($rate !== '')) {
            $rows[] = array('name' => $name, 'rate' => $rate);
        }
    }

    return $rows ? $rows : array(array('name' => '', 'rate' => ''));
}

/**
 * A rate as its box shows it: 8.250 as stored reads as 8.25 in the panel's
 * separator; zero stays 0, not an empty box; what cannot be read stays as it
 * was typed.
 *
 * @param mixed $rate
 * @return string
 */
function pg_tax_zone_form_rate_text($rate)
{
    $rate = (string) $rate;

    return (pg_tax_rate_problem($rate) === '') ? str_replace('.', pg_number_separators()['decimal'], format_tax_rate(parse_tax_rate($rate))) : $rate;
}

/**
 * A stored tax zone as Edit Tax Zone posts it, field => value; a zone
 * without named taxes is one row with no name.
 *
 * @param int $tax_zone_id
 * @return array name, tax_names, tax_rates, allowed_countries, allowed_states
 */
function pg_tax_zone_form_now($tax_zone_id)
{
    $id = (int) $tax_zone_id;
    $zone = (array) db_item("SELECT name, tax_rate FROM tax_zones WHERE id = '" . $id . "'");
    $taxes = pg_zone_taxes($id);
    $taxes = $taxes ? $taxes : array(array('name' => '', 'rate' => $zone['tax_rate']));

    return array(
        'name' => (string) $zone['name'],
        'tax_names' => array_column($taxes, 'name'),
        'tax_rates' => array_map('pg_tax_zone_form_rate_text', array_column($taxes, 'rate')),
        'allowed_countries' => (array) db_values("SELECT country_id FROM tax_zones_countries_xref WHERE tax_zone_id = '" . $id . "'"),
        'allowed_states' => (array) db_values("SELECT state_id FROM tax_zones_states_xref WHERE tax_zone_id = '" . $id . "'"),
    );
}

/**
 * A row of the Taxes part: the name, the rate and the remove button. The
 * column heads stand over the list, so each box carries its own name.
 *
 * @param array $tax     'name', 'rate' (as stored, or as typed on a refused post)
 * @param int   $number  the row's place, 1 the first; 0 is the row "Add tax" copies
 * @param bool  $several more rows than this one: the name is needed and the row can go
 * @param array $errors  'name' and 'rate' => message
 * @return string HTML
 */
function pg_tax_zone_form_tax_row($tax, $number, $several, $errors = array())
{
    $rate = pg_tax_zone_form_rate_text($tax['rate']);

    $box = function ($field) use ($errors, $number) {
        $message = (string) ($errors[$field] ?? '');
        $id = 'tax_' . $field . '_' . $number . '_error';

        return ($message === '') ? array('class' => '', 'aria' => '', 'text' => '') : array(
            'class' => ' is-invalid',
            'aria'  => ' aria-invalid="true" aria-describedby="' . $id . '"',
            'text'  => '
                                                <div id="' . $id . '" class="invalid-feedback d-block">' . h($message) . '</div>',
        );
    };
    $name_box = $box('name');
    $rate_box = $box('rate');

    return '
                                        <div class="row g-3 mb-3 align-items-start" data-pg-tax-row>
                                            <div class="col">
                                                <input type="text" name="tax_names[]" maxlength="50" value="' . h($tax['name']) . '" aria-label="' . h(lang('Name')) . '" class="form-control' . $name_box['class'] . '"' . ($several ? ' required' : '') . $name_box['aria'] . ' />' . $name_box['text'] . '
                                            </div>
                                            <div class="col-4">
                                                <input ' . pg_tax_rate_box_attributes() . ' name="tax_rates[]" required' . (($rate === '') ? '' : ' value="' . h($rate) . '"') . ' aria-label="' . h(lang('Rate')) . ' (%)" class="form-control' . $rate_box['class'] . '"' . $rate_box['aria'] . ' />' . $rate_box['text'] . '
                                            </div>
                                            <div class="col-auto">
                                                <button type="button" class="pg-icon-button' . ($several ? '' : ' invisible') . '" data-pg-tax-remove aria-label="' . h(lang('Remove')) . '" title="' . h(lang('Remove')) . '"><i class="bi bi-trash" aria-hidden="true"></i></button>
                                            </div>
                                        </div>';
}

/**
 * The Taxes card: a row for each tax, "Add tax" and what they come to. One row
 * with an empty name is a zone with one tax that has no name.
 *
 * @param array  $rows       of ['name', 'rate'], at least one
 * @param array  $errors     pg_zone_taxes_typed()['errors']
 * @param string $total_text pg_tax_zone_form_rate_label() of their sum
 * @return string HTML
 */
function pg_tax_zone_form_taxes_card($rows, $errors, $total_text)
{
    $messages = array();

    foreach ((array) $errors as $error) {
        $messages[(int) $error['row']][$error['field']] = $error['message'];
    }

    $output_rows = '';

    foreach (array_values($rows) as $key => $row) {
        $output_rows .= pg_tax_zone_form_tax_row($row, $key + 1, count($rows) > 1, $messages[$key] ?? array());
    }

    return '
                            <div class="card mb-7">
                                <h2 class="card-header bg-reset border-0 pg-title-section">
                                    ' . lang('Taxes') . '
                                </h2>
                                <div class="card-body pt-0">
                                    <div class="row g-3 mb-2" aria-hidden="true">
                                        <div class="col form-label mb-0">' . lang('Name') . '</div>
                                        <div class="col-4 form-label mb-0">' . lang('Rate') . ' (%)</div>
                                        <div class="col-auto"><span class="pg-icon-button invisible" style="height:0;"></span></div>
                                    </div>
                                    <div id="tax_zone_taxes">' . $output_rows . '
                                    </div>
                                    <template id="tax_zone_tax_row">' . pg_tax_zone_form_tax_row(array('name' => '', 'rate' => ''), 0, true) . '
                                    </template>
                                    <button type="button" id="tax_zone_add_tax" class="pg-button pg-button-quiet pg-button-sm"><i class="bi bi-plus-lg" aria-hidden="true"></i>' . h(lang('Add tax')) . '</button>
                                    <p class="mt-5 mb-1">' . lang('Total rate') . ': <strong id="tax_zone_total" aria-live="polite">' . h($total_text) . '</strong></p>
                                    <div class="form-text">' . h(lang('One tax needs no name. Where two or more are charged together, give each its name and its rate.')) . '</div>
                                </div>
                            </div>';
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
    $zone_country_ids = array();
    $zone_state_ids = array();

    // Named and ordered as the shipping zone form, the overlap box and All
    // Tax Zones name them: in the panel's language, a state as "Country:
    // State", two rows of one name told apart (pg_zone_form_labels()).
    $labels = pg_zone_form_labels(
        (array) db_items("SELECT id, name, code FROM countries"),
        (array) db_items("SELECT id, name, code, country_id FROM states ORDER BY name"));
    $countries = $labels['countries'];
    $states = $labels['states'];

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
 * The help line under States (owner, poll 29): a zone with none of a
 * country's states covers the whole country.
 *
 * @return string plain text
 */
function pg_tax_zone_form_states_help()
{
    return pg_zone_form_states_help();
}

/**
 * The places a tax zone covers on each level (pg_zone_address_zones()): the
 * countries it lists with none of their states, and the states it names
 * whose country it lists. A state without its country covers nothing.
 * Pure.
 *
 * @param array $country_ids   the zone's countries
 * @param array $state_ids     the zone's states
 * @param array $state_country state id => its country's id
 * @return array 'countries' and 'states', int ids
 */
function pg_tax_zone_form_levels(array $country_ids, array $state_ids, array $state_country)
{
    $country_ids = array_values(array_unique(array_map('intval', $country_ids)));
    $named = array();
    $countries_with_states = array();

    foreach (array_unique(array_map('intval', $state_ids)) as $state_id) {
        $country_id = (int) ($state_country[$state_id] ?? 0);

        if (($country_id > 0) && in_array($country_id, $country_ids, true)) {
            $named[] = $state_id;
            $countries_with_states[$country_id] = true;
        }
    }

    $whole = array();

    foreach ($country_ids as $country_id) {
        if (($country_id > 0) && !isset($countries_with_states[$country_id])) {
            $whole[] = $country_id;
        }
    }

    return array('countries' => $whole, 'states' => $named);
}

/**
 * The countries and states another tax zone covers on the same level as
 * this zone: for each, the other zone and which of the two is charged, the
 * older (lower id; a zone not yet saved is the newest). Pure.
 *
 * @param int     $tax_zone_id   this zone, 0 before it is saved
 * @param array   $country_ids   this zone's countries
 * @param array   $state_ids     this zone's states
 * @param array[] $others        the other zones: id, name, countries, states
 * @param array   $state_country state id => its country's id
 * @return array[] kind ('country' or 'state'), place_id, zone_id,
 *                 zone_name, other_charged (bool), in this zone's order
 */
function pg_tax_zone_form_overlaps($tax_zone_id, array $country_ids, array $state_ids, array $others, array $state_country)
{
    $tax_zone_id = (int) $tax_zone_id;
    $own = pg_tax_zone_form_levels($country_ids, $state_ids, $state_country);
    $overlaps = array();

    usort($others, function ($a, $b) {
        return (int) $a['id'] - (int) $b['id'];
    });

    foreach (array('countries' => 'country', 'states' => 'state') as $level => $kind) {
        foreach ($own[$level] as $place_id) {
            foreach ($others as $other) {
                if ((int) $other['id'] === $tax_zone_id) {
                    continue;
                }

                $their = pg_tax_zone_form_levels((array) ($other['countries'] ?? array()), (array) ($other['states'] ?? array()), $state_country);

                if (in_array($place_id, $their[$level], true)) {
                    $overlaps[] = array(
                        'kind'          => $kind,
                        'place_id'      => $place_id,
                        'zone_id'       => (int) $other['id'],
                        'zone_name'     => (string) $other['name'],
                        'other_charged' => ($tax_zone_id < 1) || ((int) $other['id'] < $tax_zone_id),
                    );
                }
            }
        }
    }

    return $overlaps;
}

/**
 * The sentence of a pg_tax_zone_form_overlaps() row.
 *
 * @param array  $overlap
 * @param string $place the country's or the state's name, plain text
 * @return string plain text
 */
function pg_tax_zone_form_overlap_text(array $overlap, $place)
{
    return lang(array(
        'string' => $overlap['other_charged']
            ? '{var:1} is covered by the tax zone {var:2} too: {var:2} is charged there, as the older zone.'
            : '{var:1} is covered by the tax zone {var:2} too: this zone is charged there, as the older zone.',
        'vars'   => array((string) $place, (string) $overlap['zone_name']),
    ));
}

/**
 * The overlap sentences of a tax zone (pg_tax_zone_form_overlaps()), read
 * from every tax zone's links, the places named as the pickers name them
 * (pg_zone_form_labels()).
 *
 * @param int   $tax_zone_id
 * @param array $country_ids the zone's countries
 * @param array $state_ids   the zone's states
 * @return string[] plain text
 */
function pg_tax_zone_form_overlap_notices($tax_zone_id, $country_ids, $state_ids)
{
    $countries = (array) db_items("SELECT id, name, code FROM countries");
    $states = (array) db_items("SELECT id, name, code, country_id FROM states ORDER BY name");
    $state_country = array_map('intval', array_column($states, 'country_id', 'id'));
    $others = array();

    foreach ((array) db_items("SELECT id, name FROM tax_zones WHERE id <> " . (int) $tax_zone_id) as $row) {
        $others[(int) $row['id']] = array('id' => (int) $row['id'], 'name' => (string) $row['name'], 'countries' => array(), 'states' => array());
    }

    if (!$others) {
        return array();
    }

    foreach ((array) db_items("SELECT tax_zone_id, country_id FROM tax_zones_countries_xref") as $row) {
        if (isset($others[(int) $row['tax_zone_id']])) {
            $others[(int) $row['tax_zone_id']]['countries'][] = (int) $row['country_id'];
        }
    }

    foreach ((array) db_items("SELECT tax_zone_id, state_id FROM tax_zones_states_xref") as $row) {
        if (isset($others[(int) $row['tax_zone_id']])) {
            $others[(int) $row['tax_zone_id']]['states'][] = (int) $row['state_id'];
        }
    }

    $overlaps = pg_tax_zone_form_overlaps($tax_zone_id, pg_tax_zone_form_link_ids($country_ids), pg_tax_zone_form_link_ids($state_ids), array_values($others), $state_country);

    if (!$overlaps) {
        return array();
    }

    $labels = pg_zone_form_labels($countries, $states);
    $names = array(
        'country' => array_column($labels['countries'], 'label', 'id'),
        'state'   => array_column($labels['states'], 'label', 'id'),
    );
    $lines = array();

    foreach ($overlaps as $overlap) {
        $lines[] = pg_tax_zone_form_overlap_text($overlap, (string) ($names[$overlap['kind']][$overlap['place_id']] ?? ''));
    }

    return $lines;
}

/**
 * The warnings a save leaves for All Tax Zones, once, each after the zone's
 * name: no country chosen (pg_tax_zone_form_no_country_notice()), and each
 * place another tax zone covers on the same level.
 *
 * @param liveform $liveform    the list's liveform (view_tax_zones)
 * @param int      $tax_zone_id the saved zone
 * @param array    $values      pg_tax_zone_form_post_values()
 * @return void
 */
function pg_tax_zone_form_saved_warnings($liveform, $tax_zone_id, array $values)
{
    $warnings = array(pg_tax_zone_form_no_country_notice($values['allowed_countries'] ?? array()));

    foreach (pg_tax_zone_form_overlap_notices($tax_zone_id, $values['allowed_countries'] ?? array(), $values['allowed_states'] ?? array()) as $line) {
        $warnings[] = $line;
    }

    foreach ($warnings as $warning) {
        if ($warning !== '') {
            $liveform->add_warning(h($values['name']) . ': ' . h($warning));
        }
    }
}

/**
 * The overlap notice on Edit Tax Zone: a warning box above the form, '' for
 * none. It warns and never refuses.
 *
 * @param string[] $lines pg_tax_zone_form_overlap_notices()
 * @return string HTML
 */
function pg_tax_zone_form_overlap_box(array $lines)
{
    if (!$lines) {
        return '';
    }

    $content = '<p class="alert-heading description fw-bold mb-2">' . liveform::alert_icon('bi-exclamation-circle-fill', true) . h(lang('Another tax zone covers the same places')) . ':</p>';

    foreach ($lines as $line) {
        $content .= '<p class="warning">' . h($line) . '</p>';
    }

    return liveform::alert_box('tax_zone_overlap', 'warning', $content, true);
}

/**
 * The form column (Options, Countries and States cards) and the sticky
 * status column (a Summary of the name, the rate and the number of
 * countries and states as they are picked, then the screen's own rows: the
 * last change on edit); the screens wrap it in pg_tax_zone_form_layout().
 *
 * @param array|null $values          'name', 'taxes' (as stored, or as typed
 *                                    on a refused post), 'tax_rate' where the
 *                                    zone has no named taxes; null on create
 * @param string     $country_options pg_tax_zone_form_choices()['countries']
 * @param string     $state_options   pg_tax_zone_form_choices()['states']
 * @param array      $errors          'name' => message, 'taxes' => pg_zone_taxes_typed()['errors']
 * @param string     $status_rows     More Summary rows (pg_tax_zone_form_status_row()), HTML
 * @return string  HTML
 */
function pg_tax_zone_form_cards($values, $country_options, $state_options, $errors = array(), $status_rows = '', $states_hint = '')
{
    $name = ($values === null) ? '' : (string) ($values['name'] ?? '');

    $taxes = !empty($values['taxes']) ? array_values($values['taxes']) : array(array('name' => '', 'rate' => (string) ($values['tax_rate'] ?? '')));

    // No total while no rate can be read.
    $rates = array_filter(array_column($taxes, 'rate'), function ($rate) {
        return (trim((string) $rate) !== '') && (pg_tax_rate_problem($rate) === '');
    });
    $total_text = $rates ? pg_tax_zone_form_rate_label(format_tax_rate(pg_zone_taxes_rate(array_map(function ($rate) {
        return array('rate' => parse_tax_rate($rate));
    }, $rates)))) : '';

    $name_error = isset($errors['name']) ? (string) $errors['name'] : '';
    $name_class = ($name_error !== '') ? ' is-invalid' : '';
    $name_aria = ($name_error !== '') ? ' aria-invalid="true" aria-describedby="name-error"' : '';
    $name_feedback = ($name_error !== '') ? '
                                            <div id="name-error" class="invalid-feedback d-block">' . h($name_error) . '</div>' : '';

    $country_count = substr_count($country_options, ' selected="selected"');

    $summary = pg_tax_zone_form_status_row(lang('Name'), '<span id="tax_zone_summary_name">' . h($name) . '</span>', false)
        . pg_tax_zone_form_status_row(lang('Tax Rate'), '<span id="tax_zone_summary_rate" data-template="' . h(lang('{var:1}%')) . '" data-decimal="' . h(pg_number_separators()['decimal']) . '">' . h($total_text) . '</span>', false)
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
                                    </div>
                                </div>
                            </div>' . pg_tax_zone_form_taxes_card($taxes, $errors['taxes'] ?? array(), $total_text) . '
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
                                    <select data-pg-combobox class="form-control w-100" data-placeholder="' . lang('Click to select state(s)') . '" id="allowed_states" name="allowed_states[]" multiple="multiple" aria-describedby="allowed_states_help">' . $state_options . '</select>' . pg_fields_script() . '
                                    <div class="form-text" id="allowed_states_help">' . h(pg_tax_zone_form_states_help()) . '</div>' . $states_hint . '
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
                                // What the taxes come to, as the tax zone list writes it: the
                                // panel decimal separator and the sign where the language puts
                                // it; empty while no rate can be read. Counted in thousandths,
                                // so 5 and 9.975 are 14.975.
                                var taxes = document.getElementById("tax_zone_taxes");
                                var total = function () {
                                    var summary = document.getElementById("tax_zone_summary_rate");
                                    var units = 0;
                                    var read = false;
                                    taxes.querySelectorAll("[name=\'tax_rates[]\']").forEach(function (field) {
                                        var typed = field.value.trim().replace(",", ".");
                                        if ((typed === "") || !(Number(typed) >= 0)) return;
                                        units += Math.round(Number(typed) * 1000);
                                        read = true;
                                    });
                                    var text = read ? summary.getAttribute("data-template").replace("{var:1}", String(units / 1000).replace(".", summary.getAttribute("data-decimal"))) : "";
                                    summary.textContent = text;
                                    document.getElementById("tax_zone_total").textContent = text;
                                };
                                // One row alone needs no name and cannot go.
                                var settle = function () {
                                    var rows = taxes.querySelectorAll("[data-pg-tax-row]");
                                    rows.forEach(function (row) {
                                        row.querySelector("[name=\'tax_names[]\']").required = rows.length > 1;
                                        row.querySelector("[data-pg-tax-remove]").classList.toggle("invisible", rows.length < 2);
                                    });
                                    total();
                                };
                                taxes.addEventListener("input", total);
                                document.getElementById("tax_zone_add_tax").addEventListener("click", function () {
                                    taxes.appendChild(document.getElementById("tax_zone_tax_row").content.cloneNode(true));
                                    settle();
                                    taxes.lastElementChild.querySelector("input").focus();
                                });
                                taxes.addEventListener("click", function (event) {
                                    var button = event.target.closest("[data-pg-tax-remove]");
                                    if (!button) return;
                                    var row = button.closest("[data-pg-tax-row]");
                                    var next = row.nextElementSibling || row.previousElementSibling;
                                    if (!next) return;
                                    next.querySelector("input").focus();
                                    row.remove();
                                    settle();
                                });
                                var count = function (field) { return String(field.selectedOptions.length); };
                                follow("name", "tax_zone_summary_name", value);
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

<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The parts of the product attribute form (product_attribute_form.php) that
 * say what the attribute is: what it is for, its meaning, its kind, what an
 * option's row holds for the kind, how a way to look at the product is
 * offered, and how the options look on the site. Every value, word and check
 * is the model's (product_attribute_kinds.php, …_write.php); drawn only on a
 * site that has its columns.
 *
 * A part that belongs to some uses or kinds names them in data-pg-attr-roles
 * and data-pg-attr-kinds; the form's script shows and hides by these alone
 * and the server reads only what belongs to the use and kind posted.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_attribute_sample.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/picker.php');

/* ------------------------------------------------------------------ *
 * What the form was drawn with, and what it asks for
 * ------------------------------------------------------------------ */

/**
 * The columns of an option each kind shows a field for.
 *
 * @return array kind => columns
 */
function pg_product_attribute_form_kind_fields()
{
    return array(
        PG_ATTRIBUTE_KIND_COLOR => array('color', 'color2'),
        PG_ATTRIBUTE_KIND_SWATCH => array('image_name'),
    );
}

/**
 * The settings the form was first drawn with, null where it drew none (a
 * site without the columns).
 *
 * @param liveform $liveform
 * @return array|null pg_product_attribute_settings_of()
 */
function pg_product_attribute_form_shown($liveform)
{
    $shown = $liveform->field_in_session('kinds_shown') ? json_decode((string) $liveform->get_field_value('kinds_shown'), true) : null;

    return is_array($shown) ? pg_product_attribute_settings_of($shown) : null;
}

/**
 * The settings as the posted form has them. A list that offers a view is one
 * switch and one choice on the form and one column in the database.
 *
 * @param liveform $liveform
 * @param array    $shown pg_product_attribute_form_shown()
 * @return array the keys of pg_product_attribute_settings_of()
 */
function pg_product_attribute_form_now($liveform, $shown)
{
    $now = array();

    foreach (array('role', 'kind', 'meaning', 'unit', 'view_list') as $field) {
        $posted = $liveform->field_in_session($field) ? $liveform->get_field_value($field) : null;
        $now[$field] = is_scalar($posted) ? (string) $posted : $shown[$field];
    }

    if ((string) $liveform->get_field_value('view_in_lists') !== '1') {
        $now['view_list'] = PG_ATTRIBUTE_VIEW_OFF;
    }

    $now['view_product'] = ((string) $liveform->get_field_value('view_product') === '1');
    $now['several'] = ((string) $liveform->get_field_value('several') === '1');

    return $now;
}

/**
 * The settings a posted form asks to change: those that stand differently
 * from how the form was drawn, so a form left open does not put back what
 * another person changed. What belongs to another use or kind than the one
 * posted was not on the screen and is not read.
 *
 * @param liveform $liveform
 * @return array fields for pg_product_attribute_settings_save()
 */
function pg_product_attribute_form_settings_posted($liveform)
{
    $shown = pg_product_attribute_form_shown($liveform);

    if ($shown === null) {
        $several = pg_product_attribute_form_several_posted($liveform);

        return ($several === null) ? array() : array('several' => $several);
    }

    $now = pg_product_attribute_form_now($liveform, $shown);

    if ($now['role'] !== PG_ATTRIBUTE_ROLE_VIEW) {
        unset($now['view_list'], $now['view_product']);
    }

    if ($now['role'] !== PG_ATTRIBUTE_ROLE_QUALITY) {
        unset($now['several']);
    }

    if ($now['kind'] !== PG_ATTRIBUTE_KIND_NUMBER) {
        unset($now['unit']);
    }

    $sent = array_filter($now, function ($value, $field) use ($shown) {
        return $value !== $shown[$field];
    }, ARRAY_FILTER_USE_BOTH);

    // The mark sent alone would make a quality a choice again.
    return isset($sent['several']) ? array('role' => $now['role']) + $sent : $sent;
}

/**
 * The field a refusal belongs to on this form. The mark goes with its use,
 * so a refusal of the mark names the use.
 *
 * @param array $problem pg_product_attribute_settings_plan()'s
 * @param array $sent    pg_product_attribute_form_settings_posted()
 * @param array $before  the settings now
 * @return string
 */
function pg_product_attribute_form_problem_field($problem, $sent, $before)
{
    return (($problem['field'] === 'role') && isset($sent['several']) && (($sent['role'] ?? $before['role']) === $before['role'])) ? 'several' : $problem['field'];
}

/**
 * Why a picture newly chosen for an option cannot be used, '' when it can:
 * it is a picture this person may pick, as the picker lists them. A picture
 * that stays is not asked again, whoever chose it.
 *
 * @param array $options cleaned options
 * @param array $stored  the attribute's options now (id, image_name)
 * @param array $user    validate_user()
 * @return string plain text
 */
function pg_product_attribute_form_pictures_refusal($options, $stored, $user)
{
    $before = array_column((array) $stored, 'image_name', 'id');
    $names = array();

    foreach ($options as $option) {
        $name = (string) ($option['image_name'] ?? '');

        if (($name !== '') && ($name !== (string) ($before[$option['id']] ?? ''))) {
            $names[] = $name;
        }
    }

    $found = $names ? (array) db_values("SELECT name FROM files WHERE name IN ('" . implode("', '", array_map('e', $names)) . "') AND " . pg_picker_where_for(pg_picker_kinds()['image'], $user)) : array();

    foreach (array_diff($names, $found) as $name) {
        return lang(array('string' => '{var:1} is not a picture of the file manager you may use.', 'vars' => $name));
    }

    return '';
}

/* ------------------------------------------------------------------ *
 * The parts
 * ------------------------------------------------------------------ */

/**
 * A refused field's sentence, for under the field.
 *
 * @param liveform $liveform
 * @param string   $field
 * @return string HTML, '' when it was not refused
 */
function pg_product_attribute_form_error($liveform, $field)
{
    $text = $liveform->check_field_error($field) ? (string) ($liveform->field_error_texts()[$field] ?? '') : '';

    return ($text === '') ? '' : '
                                        <div class="pg-field-help pg-field-error" id="' . h($field) . '_error">' . h($text) . '</div>';
}

/**
 * The attributes that keep a part to some uses or kinds.
 *
 * @param string[]|null $roles null for every use
 * @param string[]|null $kinds null for every kind
 * @param array         $now   the form's settings: another use or kind hides it
 * @return string
 */
function pg_product_attribute_form_only($roles, $kinds, $now)
{
    return (($roles === null) ? '' : ' data-pg-attr-roles="' . h(implode(' ', $roles)) . '"')
        . (($kinds === null) ? '' : ' data-pg-attr-kinds="' . h(implode(' ', $kinds)) . '"')
        . (((($roles !== null) && !in_array($now['role'], $roles, true)) || (($kinds !== null) && !in_array($now['kind'], $kinds, true))) ? ' hidden' : '');
}

/**
 * One choice card.
 *
 * @param string $name
 * @param string $value
 * @param bool   $checked
 * @param string $title plain text
 * @param string $body  HTML under the title
 * @param string $only  pg_product_attribute_form_only()
 * @return string
 */
function pg_product_attribute_form_card($name, $value, $checked, $title, $body, $only = '')
{
    $id = $name . '_' . $value;

    return '
                                                <div class="form-field form-field-card"' . $only . '>
                                                    <input class="radio" type="radio" name="' . h($name) . '" value="' . h($value) . '" id="' . h($id) . '" aria-describedby="' . h($id) . '_help"' . ($checked ? ' checked' : '') . '>
                                                    <label class="pg-start-head" for="' . h($id) . '"><strong>' . h($title) . '</strong><span class="pg-start-mark" aria-hidden="true"><i class="bi bi-check"></i></span></label>
                                                    <div class="form-text" id="' . h($id) . '_help">' . $body . '</div>
                                                </div>';
}

/**
 * The settings the cards draw: as posted when the form comes back after a
 * refusal, else as stored.
 *
 * @param liveform $liveform
 * @param array    $stored pg_product_attribute_settings_of()
 * @return array
 */
function pg_product_attribute_form_settings($liveform, $stored)
{
    $shown = pg_product_attribute_form_shown($liveform);

    return ($shown === null) ? $stored : pg_product_attribute_form_now($liveform, $shown);
}

/**
 * "What for" with the switch of a quality and the pictures of a view, and
 * "Meaning", for the Name and label card.
 *
 * @param liveform $liveform
 * @param array    $now     pg_product_attribute_form_settings()
 * @param array    $stored  as stored
 * @param string[] $losing  the variant sets that lose the selector once
 *                          shoppers do not choose by the attribute
 * @param string   $pictured why the use may not leave a view: products hold
 *                          pictures by it; '' when it may
 * @return string
 */
function pg_product_attribute_form_role($liveform, $now, $stored, $losing, $pictured)
{
    $words = pg_product_attribute_words();
    $others = array_values(array_diff(pg_product_attribute_roles(), array(PG_ATTRIBUTE_ROLE_VIEW)));
    $sentences = array(
        PG_ATTRIBUTE_ROLE_CHOICE => lang('Such as size or color. The choice decides the product.'),
        PG_ATTRIBUTE_ROLE_QUALITY => lang('Such as its material or the models a part fits.'),
        PG_ATTRIBUTE_ROLE_VIEW => lang('Such as lit and unlit, or on a model. It changes the picture, not the product.'),
    );
    $cards = '';
    $meanings = '';

    foreach (pg_product_attribute_roles() as $role) {
        $cards .= pg_product_attribute_form_card('role', $role, $now['role'] === $role, $words[$role], h($sentences[$role]));
    }

    foreach (pg_product_attribute_meanings() as $meaning) {
        $meanings .= '<option value="' . h($meaning) . '"' . (($now['meaning'] === $meaning) ? ' selected' : '') . '>' . h(($meaning === '') ? lang('None') : $words[$meaning]) . '</option>';
    }

    $shown = pg_product_attribute_form_shown($liveform);
    $error = pg_product_attribute_form_error($liveform, 'role');

    // The refusal of leaving the view and the button that clears the way
    // stand together, so the sentence is not said twice.
    if ($pictured !== '') {
        $error = (strpos($error, h($pictured)) !== false) ? '' : $error;
    }

    return '
                                        <div class="col-12">
                                            <input type="hidden" name="kinds_shown" value="' . h(json_encode(($shown === null) ? $stored : $shown)) . '">
                                            <fieldset' . ($liveform->check_field_error('role') ? ' aria-describedby="role_error"' : '') . '>
                                                <legend class="pg-field-label">' . h(lang('What for')) . '</legend>
                                                <div class="pg-start pg-start-choice pg-start-three">' . $cards . '
                                                </div>
                                            </fieldset>' . $error . (($pictured === '') ? '' : '
                                            <div' . pg_product_attribute_form_only($others, null, $now) . '>
                                                <div class="pg-field-help pg-field-error"' . (($error === '') ? ' id="role_error"' : '') . '>' . h($pictured) . '</div>
                                                <button type="submit" name="submit_take_pictures" value="1" formnovalidate class="pg-button pg-button-danger mt-3" data-confirm-content="' . h(lang('The pictures of this attribute are taken off every product that has one, and what you changed here stays unsaved. The products and the picture files stay. This cannot be undone.')) . '">' . h(lang('Take its pictures off the products')) . '</button>
                                            </div>') . (!$losing ? '' : '
                                            <div class="pg-field-help"' . pg_product_attribute_form_only(array_values(array_diff(pg_product_attribute_roles(), array(PG_ATTRIBUTE_ROLE_CHOICE))), null, $now) . '>' . h(lang('Saved like this, the selector of this attribute leaves the product pages of these variant sets, whose products are told apart without it:') . ' ' . pg_product_attribute_several_names($losing)) . '</div>') . '
                                        </div>
                                        <div class="col-12"' . pg_product_attribute_form_only(array(PG_ATTRIBUTE_ROLE_QUALITY), null, $now) . '>
                                            <div class="d-flex align-items-center gap-3">
                                                <input type="checkbox" class="pg-switch" id="several" name="several" value="1" aria-describedby="several_hint"' . ($liveform->check_field_error('several') ? ' aria-invalid="true"' : '') . ($now['several'] ? ' checked' : '') . '>
                                                <label class="pg-text-2" for="several">' . h(lang('A product can have several of these')) . '</label>
                                            </div>
                                            <div class="pg-field-help" id="several_hint">' . h(lang('Turned off, a product has one of the options.')) . '</div>' . pg_product_attribute_form_error($liveform, 'several') . '
                                        </div>
                                        <div class="col-12">
                                            <label for="meaning" class="pg-field-label">' . h(lang('Meaning')) . '</label>
                                            <select class="pg-input" id="meaning" name="meaning" aria-describedby="meaning_hint"' . ($liveform->check_field_error('meaning') ? ' aria-invalid="true"' : '') . '>' . $meanings . '</select>
                                            <div class="pg-field-help" id="meaning_hint">' . h(lang('Tells search engines and sales channels what the options are.')) . '</div>' . pg_product_attribute_form_error($liveform, 'meaning') . '
                                        </div>';
}

/**
 * The card "Kind": the kinds with a sample each, and the unit of a number.
 *
 * @param liveform $liveform
 * @param array    $now
 * @return string
 */
function pg_product_attribute_form_kind($liveform, $now)
{
    $words = pg_product_attribute_words();
    $sample = function ($kind, $options) {
        return pg_product_attribute_samples($kind, $options, 'cm');
    };
    $labels = function ($labels) {
        return array_map(function ($label) {
            return array('label' => $label);
        }, $labels);
    };
    $samples = array(
        PG_ATTRIBUTE_KIND_TEXT => $sample(PG_ATTRIBUTE_KIND_TEXT, $labels(array('S', 'M', 'L'))),
        PG_ATTRIBUTE_KIND_COLOR => $sample(PG_ATTRIBUTE_KIND_COLOR, array(array('color' => 'D32F2F'), array('color' => '1565C0'), array('color' => 'FFFFFF', 'color2' => '212121'))),
        PG_ATTRIBUTE_KIND_SWATCH => '<i class="bi bi-image" aria-hidden="true"></i>',
        PG_ATTRIBUTE_KIND_BUTTON => $sample(PG_ATTRIBUTE_KIND_BUTTON, $labels(array('S', 'M', 'L'))),
        PG_ATTRIBUTE_KIND_NUMBER => $sample(PG_ATTRIBUTE_KIND_NUMBER, $labels(array('60', '80'))),
        PG_ATTRIBUTE_KIND_YESNO => '<i class="bi bi-check2-square" aria-hidden="true"></i>',
    );
    $cards = '';

    foreach (pg_product_attribute_kinds() as $kind) {
        $roles = array_values(array_filter(pg_product_attribute_roles(), function ($role) use ($kind) {
            return in_array($kind, pg_product_attribute_role_kinds($role), true);
        }));
        $chosen = ($now['kind'] === $kind);
        $cards .= pg_product_attribute_form_card('kind', $kind, $chosen, $words[$kind], $samples[$kind], $chosen
            ? ' data-pg-attr-roles="' . h(implode(' ', $roles)) . '"'
            : pg_product_attribute_form_only($roles, null, $now));
    }

    return '
                            <div class="card mb-7">
                                <h2 class="card-header bg-reset border-0 pg-title-section">
                                    ' . h(lang('Kind')) . '
                                </h2>
                                <div class="card-body pt-0">
                                    <fieldset aria-describedby="kind_hint' . ($liveform->check_field_error('kind') ? ' kind_error' : '') . '">
                                        <legend class="visually-hidden">' . h(lang('Kind')) . '</legend>
                                        <div class="pg-start pg-start-choice pg-start-three pg-start-pairs">' . $cards . '
                                        </div>
                                    </fieldset>
                                    <div class="pg-field-help" id="kind_hint">' . h(lang('How the options are drawn on the site.')) . '</div>' . pg_product_attribute_form_error($liveform, 'kind') . '
                                    <div class="mt-5"' . pg_product_attribute_form_only(null, array(PG_ATTRIBUTE_KIND_NUMBER), $now) . '>
                                        <label for="unit" class="pg-field-label">' . h(lang('Unit')) . '</label>
                                        <input type="text" class="pg-input" id="unit" name="unit" maxlength="16" value="' . h($now['unit']) . '" placeholder="cm" aria-describedby="unit_hint"' . ($liveform->check_field_error('unit') ? ' aria-invalid="true"' : '') . '>
                                        <div class="pg-field-help" id="unit_hint">' . h(lang('Written after the number, such as cm, kg or W. The options are numbers alone.')) . '</div>' . pg_product_attribute_form_error($liveform, 'unit') . '
                                    </div>
                                </div>
                            </div>';
}

/**
 * The picture field of an option's row: the panel's picker field, showing
 * the chosen picture as it stands (in the Recycle Bin, gone, in a folder this
 * person cannot open).
 *
 * @param string|int $row   what tells the row's ids apart
 * @param string     $value the picture's file name
 * @param array|null $item  the picker's answer for it
 * @return string
 */
function pg_product_attribute_form_picture($row, $value = '', $item = null)
{
    return pg_picker_field_markup('image', 'option_image', $value, pg_picker_field_view(pg_picker_kinds()['image'], $value, $item), array(
        'id' => 'option_image_' . $row,
        'title' => lang('Choose a picture'),
        'placeholder' => lang('Choose a picture'),
        'asks_note' => lang('This picture is not open to everyone: visitors cannot see it.'),
    ));
}

/**
 * The picture fields of the options that have a picture, their files read
 * together.
 *
 * @param array $options the options the form starts with
 * @return array picture's name => HTML with __row__ in its ids
 */
function pg_product_attribute_form_pictures($options)
{
    $names = array_values(array_unique(array_filter(array_map('strval', array_column($options, 'image_name')), 'strlen')));

    if (!$names) {
        return array();
    }

    $items = pg_picker_resolve_answer(array('kind' => 'image', 'values' => $names), array('id' => USER_ID, 'role' => USER_ROLE))['items'];
    $fields = array();

    foreach ($names as $index => $name) {
        $fields[$name] = pg_product_attribute_form_picture('__row__', $name, $items[$index] ?? null);
    }

    return $fields;
}

/**
 * What an option's row holds beside its label, as a template the form's
 * script copies into each row (__row__ is the row's number).
 *
 * @return string
 */
function pg_product_attribute_form_row_parts()
{
    $kinds = array_fill_keys(pg_product_attribute_kinds(), '');

    foreach (pg_product_attribute_form_kind_fields() as $kind => $fields) {
        $kinds[$kind] = ' data-pg-attr-kinds="' . h($kind) . '"';
    }

    return '<template id="product_attribute_row_parts">'
        . '<div class="option_colors d-flex flex-wrap align-items-center gap-3"' . $kinds[PG_ATTRIBUTE_KIND_COLOR] . '>'
        . pg_product_attribute_color_field('option_color', lang('Color'), '', 'option_color')
        . '<button type="button" class="pg-button pg-button-quiet pg-button-sm option_second_add"><i class="bi bi-plus-lg" aria-hidden="true"></i>' . h(lang('Second color')) . '</button>'
        . '<span class="option_second d-inline-flex align-items-center gap-2" hidden>'
        . pg_product_attribute_color_field('option_color2', lang('Second color'), '', 'option_color2')
        . '<button type="button" class="pg-icon-button pg-icon-button-sm option_second_remove" aria-label="' . h(lang('Remove the second color')) . '" title="' . h(lang('Remove the second color')) . '"><i class="bi bi-x-lg" aria-hidden="true"></i></button>'
        . '</span></div>'
        . '<div class="option_picture" style="flex:1 1 16rem; min-width:0;"' . $kinds[PG_ATTRIBUTE_KIND_SWATCH] . '>' . pg_product_attribute_form_picture('__row__') . '</div>'
        . (pg_product_attribute_meaning_value_ready() ? '<select class="option_meaning pg-input w-auto" style="flex:0 1 13rem; min-width:0;" aria-label="' . h(lang('Sent to Google as')) . '" hidden></select>' : '')
        . '<span class="option_pictured pg-text-meta" data-pg-attr-roles="' . h(PG_ATTRIBUTE_ROLE_VIEW) . '"></span>'
        . '<span class="option_first pg-pill pg-tone-teal" data-pg-attr-roles="' . h(PG_ATTRIBUTE_ROLE_VIEW) . '">' . h(lang('Shown first')) . '</span>'
        . '</template>';
}

/**
 * The lines under the options of an attribute whose meaning takes fixed
 * values alone: what the row's list is for, and the options tied to none,
 * which the script names while they are typed.
 *
 * @return string
 */
function pg_product_attribute_form_meaning_lines()
{
    return !pg_product_attribute_meaning_value_ready() ? '' : '
                                        <div id="option_meaning_help" class="pg-field-help" hidden>' . h(lang('Google takes only fixed values here. Choose which of them each option is; what it is called in your shop stays as it is.')) . '</div>
                                        <div id="option_meaning_open" class="pg-field-help" hidden>' . h(lang('No value chosen yet, so these are not sent to Google:')) . ' <strong></strong></div>
                                        <button type="button" id="option_meaning_fill" class="pg-button pg-button-quiet pg-button-sm mt-3" hidden>' . h(lang('Fill in the known words')) . '</button>';
}

/**
 * The fixed values of each meaning for the script: the choices of a row's
 * list in their order, and the words that fill in a new option's.
 *
 * @return array meaning => choices (each value, text), words (word => value)
 */
function pg_product_attribute_form_meanings()
{
    $texts = pg_product_attribute_meaning_value_words();
    $meanings = array();

    foreach (pg_product_attribute_meaning_value_ready() ? pg_product_attribute_meaning_values() : array() as $meaning => $values) {
        $words = array_combine($values, $values);

        foreach (pg_product_attribute_meaning_words()[$meaning] as $value => $list) {
            $words += array_fill_keys($list, $value);
        }

        $meanings[$meaning] = array(
            'choices' => array_map(function ($value) use ($texts) {
                return array('value' => $value, 'text' => $texts[$value]);
            }, pg_product_attribute_meaning_allowed($meaning)),
            // Google's own words: what an option without a value goes out as.
            'own'     => $values,
            'words'   => $words,
        );
    }

    return $meanings;
}

/**
 * How many products have a picture for each option of a view, in words.
 *
 * @param int $attribute_id 0 for a new one
 * @return array option id => plain text, '' for an option without any
 */
function pg_product_attribute_form_pictured($attribute_id)
{
    $texts = array('' => lang('No product has a picture yet'));
    $products = ($attribute_id > 0) ? pg_product_attribute_pictured_products($attribute_id) : 0;

    if ($products > 0) {
        $texts[''] = lang(array('string' => '{var:1} of {var:2} products have a picture', 'vars' => array(0, $products)));

        foreach (db_items("SELECT products_attributes_xref.option_id, COUNT(DISTINCT products.id) AS products
            FROM products_attributes_xref
            INNER JOIN products ON products.id = products_attributes_xref.product_id
            WHERE (products_attributes_xref.attribute_id = '" . (int) $attribute_id . "') AND (products_attributes_xref.image_name <> '')
            GROUP BY products_attributes_xref.option_id") as $row) {
            $texts[(int) $row['option_id']] = lang(array('string' => '{var:1} of {var:2} products have a picture', 'vars' => array((int) $row['products'], $products)));
        }
    }

    return $texts;
}

/**
 * The cards after the options: where a view is offered, and the options as
 * the site draws them, filled by the script while they are typed.
 *
 * @param liveform $liveform
 * @param array    $now
 * @return string
 */
function pg_product_attribute_form_site($liveform, $now)
{
    $words = pg_product_attribute_words();
    $in_lists = ($now['view_list'] !== PG_ATTRIBUTE_VIEW_OFF);
    $ways = '';

    foreach (array_diff(pg_product_attribute_view_lists(), array(PG_ATTRIBUTE_VIEW_OFF)) as $way) {
        $ways .= '<option value="' . h($way) . '"' . (($now['view_list'] === $way) ? ' selected' : '') . '>' . h($words[$way]) . '</option>';
    }

    $switch = function ($name, $label, $on) {
        return '
                                    <div class="d-flex align-items-center gap-3 mb-4">
                                        <input type="checkbox" class="pg-switch" id="' . $name . '" name="' . $name . '" value="1"' . ($on ? ' checked' : '') . '>
                                        <label class="pg-text-2" for="' . $name . '">' . h($label) . '</label>
                                    </div>';
    };

    return '
                            <div class="card mb-7"' . pg_product_attribute_form_only(array(PG_ATTRIBUTE_ROLE_VIEW), null, $now) . '>
                                <h2 class="card-header bg-reset border-0 pg-title-section">
                                    ' . h(lang('On the site')) . '
                                </h2>
                                <div class="card-body pt-0">' . $switch('view_in_lists', lang('Show in product lists'), $in_lists) . '
                                    <div class="mb-5" id="view_list_row"' . ($in_lists ? '' : ' hidden') . '>
                                        <label for="view_list" class="pg-field-label">' . h(lang('In lists')) . '</label>
                                        <select class="pg-input" id="view_list" name="view_list">' . $ways . '</select>' . pg_product_attribute_form_error($liveform, 'view_list') . '
                                    </div>' . $switch('view_product', lang('Show on the product page'), $now['view_product']) . '
                                </div>
                            </div>
                            <div class="card mb-7">
                                <h2 class="card-header bg-reset border-0 pg-title-section">
                                    ' . h(lang('On the site it looks like this')) . '
                                </h2>
                                <div class="card-body pt-0"><div id="product_attribute_sample" class="d-flex flex-wrap align-items-center gap-3"></div></div>
                            </div>';
}

/**
 * What the form's script is told of the kinds. No value is written in the
 * script itself.
 *
 * @param array $options  the options the form starts with
 * @param array $pictured pg_product_attribute_form_pictured()
 * @return array
 */
function pg_product_attribute_form_script($options, $pictured)
{
    $drawn = array();

    foreach (pg_product_attribute_kinds() as $kind) {
        $drawn[$kind] = array(
            // What an option without its color or picture is drawn as.
            'bare'   => pg_product_attribute_option_drawn($kind, array()),
            'fields' => pg_product_attribute_form_kind_fields()[$kind] ?? array(),
            'thing'  => pg_product_attribute_sample_drawn($kind),
            'number' => ($kind === PG_ATTRIBUTE_KIND_NUMBER),
        );
    }

    return array(
        'drawn'           => $drawn,
        'no_value_roles'  => implode(' ', array_diff(pg_product_attribute_roles(), array(PG_ATTRIBUTE_ROLE_VIEW))),
        'pictures'        => (object) pg_product_attribute_form_pictures($options),
        'pictured'        => (object) $pictured,
        'meanings'        => (object) pg_product_attribute_form_meanings(),
        'not_chosen'      => lang('Not chosen'),
    );
}

<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the record kinds a workflow table's record link column takes:
 * the kinds the site has, the check of the kinds a column is given, and the
 * tick boxes of the column form. Loaded where a record link column is made,
 * changed or drawn, never with every request.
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
 * The record kinds a column of this site can take: every kind of record a
 * tag points at (ws_record_kinds()) whose feature is on, whoever asks. A
 * task, a plan item and a channel are no record: no cell picks one.
 *
 * @return string[] keys, in the order of the kinds everywhere
 */
function ws_wtable_site_kinds()
{
    return array_values(array_filter(ws_record_type_keys(), 'ws_record_module_on'));
}

/**
 * The kinds of record as this person may tag them, without those whose
 * feature is off: what the column form offers and a cell's picker searches.
 *
 * @param array|null $viewer null for the labels of every kind, whoever may see them
 * @return array ws_ref_types()
 */
function ws_wtable_kind_types($viewer)
{
    if ($viewer === null) {
        return ws_ref_types(array_fill_keys(array('calendars', 'contacts', 'ecommerce', 'erp', 'erp_cash', 'forms', 'users'), true));
    }

    return array_intersect_key(ws_ref_types($viewer), array_flip(ws_wtable_site_kinds()));
}

/**
 * The kinds a column names that the site has no records of: a name that is
 * no record kind, or a kind whose feature is off. Pure.
 *
 * @param array    $options the column's options
 * @param string[] $known   ws_wtable_site_kinds()
 * @return string[]
 */
function ws_wtable_kinds_missing($options, $known)
{
    $named = array_filter((array) ($options['kinds'] ?? array()), 'is_string');

    return array_values(array_diff($named, $known));
}

/**
 * Why a record link column cannot take the kinds it is given, null when it
 * can: a name that is no kind of the site. A name the column has already may
 * stay, so an older column keeps its other changes. Every way a column is
 * made or changed asks this (ws_wtable_column_input_check()). Pure.
 *
 * @param array      $options the options given
 * @param array|null $old     the column as it is, null for a new one
 * @param string[]   $known   ws_wtable_site_kinds()
 * @return array|null a store refusal with unknown (the names) and kinds (those there are)
 */
function ws_wtable_kinds_refusal($options, $old, $known)
{
    $given = $options['kinds'] ?? array();
    $shaped = is_array($given) && (count($given) <= ws_wtable_limits()['link_kinds'])
        && (count(array_filter($given, 'is_string')) === count($given));
    $kept = (array) ($old['options']['kinds'] ?? array());
    $unknown = $shaped ? array_values(array_diff($given, $known, array_filter($kept, 'is_string'))) : array();

    if ($shaped && empty($unknown)) {
        return null;
    }

    return ws_wtable_refusal('kinds_invalid', 'options') + array('unknown' => $unknown, 'kinds' => array_values($known));
}

/**
 * What a kinds_invalid refusal adds to its sentence: the names that are no
 * record kind, and those there are. '' for any other refusal. Pure but for
 * lang().
 *
 * @param array $result ws_wtable_kinds_refusal()
 * @param array $types  ws_wtable_kind_types(null), to name the kinds by their labels; empty for the keys the API takes
 * @return string
 */
function ws_wtable_kinds_refusal_text($result, $types = array())
{
    if (empty($result['kinds'])) {
        return '';
    }

    $names = array();

    foreach ((array) $result['kinds'] as $kind) {
        $names[] = (string) ($types[$kind]['label'] ?? $kind);
    }

    $unknown = array_map(function ($name) {
        return mb_substr($name, 0, 40);
    }, (array) ($result['unknown'] ?? array()));

    return (empty($unknown) ? '' : lang(array('string' => 'Not a record kind of this site: {var:1}.', 'vars' => implode(', ', $unknown))) . ' ')
        . lang(array('string' => 'The record kinds are: {var:1}.', 'vars' => implode(', ', $names)));
}

/**
 * The kinds the column form lists: those the site has that this person may
 * pick a record of, by their labels, then those the column has beside them,
 * which stay ticked until they are taken away: a kind the person may not see
 * by its label, a name the site has no records of as it is stored. Pure.
 *
 * @param array|null $column the column, null for a new one
 * @param array      $types  ws_wtable_kind_types() of the reader
 * @param array      $labels ws_wtable_kind_types(null)
 * @param string[]   $known  ws_wtable_site_kinds()
 * @return array list of key, label, chosen, missing
 */
function ws_wtable_kinds_choices($column, $types, $labels, $known)
{
    $chosen = array_values(array_filter((array) ($column['options']['kinds'] ?? array()), 'is_string'));
    $out = array();

    foreach (ws_wtable_pick_kinds(array('type' => 'link', 'options' => array()), $types) as $kind) {
        $out[$kind['key']] = $kind + array('chosen' => in_array($kind['key'], $chosen, true), 'missing' => false);
    }

    foreach ($chosen as $key) {
        $out[$key] = $out[$key] ?? array('key' => $key, 'label' => (string) ($labels[$key]['label'] ?? $key), 'chosen' => true, 'missing' => !in_array($key, $known, true));
    }

    return array_values($out);
}

/**
 * The record kinds of the column form: a tick box for each kind, and what is
 * wrong with a column that names a kind the site has no records of.
 *
 * @param array|null $column the column, null for a new one
 * @param array      $viewer
 * @param string     $prefix of the fields' ids
 * @return string HTML
 */
function ws_wtable_kinds_field($column, $viewer, $prefix)
{
    $boxes = '';
    $missing = array();

    foreach (ws_wtable_kinds_choices($column, ws_wtable_kind_types($viewer), ws_wtable_kind_types(null), ws_wtable_site_kinds()) as $kind) {
        $id = $prefix . '_kind_' . $kind['key'];
        $boxes .= '<div class="col"><div class="form-field"><input class="check" type="checkbox" name="options[kind_' . h($kind['key']) . ']" id="' . h($id) . '" value="1"' . ($kind['chosen'] ? ' checked' : '') . '>'
            . '<label class="small" for="' . h($id) . '">' . h($kind['label']) . '</label></div></div>';

        if ($kind['missing']) {
            $missing[] = $kind['label'];
        }
    }

    return '<div class="mb-3" role="group" aria-labelledby="' . $prefix . '_kinds" aria-describedby="' . $prefix . '_kinds_help"><div class="pg-field-label" id="' . $prefix . '_kinds">' . h(lang('Record kinds')) . '</div>'
        . (empty($missing) ? '' : '<div class="alert theme-warning small py-3">' . h(lang(array('string' => 'The site has no records of this kind: {var:1}. Untick it and choose the kinds the column takes.', 'vars' => implode(', ', $missing)))) . '</div>')
        . '<div class="row row-cols-2 g-3">' . $boxes . '</div>'
        . '<div class="pg-field-help" id="' . $prefix . '_kinds_help">' . h(lang('With none ticked, the column takes a record of any kind.')) . '</div></div>';
}

/**
 * The kinds ticked in the column form, those the column had first and in
 * their order: a cell's picker opens on the first. Pure.
 *
 * @param array      $form the form's options
 * @param array|null $old  the column as it is, null for a new one
 * @return string[]
 */
function ws_wtable_kinds_from_form($form, $old = null)
{
    $kinds = array();

    foreach ((array) $form as $name => $value) {
        if ((strpos((string) $name, 'kind_') === 0) && ($value === '1')) {
            $kinds[] = substr((string) $name, 5);
        }
    }

    $had = array_filter((array) ($old['options']['kinds'] ?? array()), 'is_string');

    return array_values(array_unique(array_merge(array_intersect($had, $kinds), $kinds)));
}

/**
 * What stands under a record link field: how a record is typed by hand, with
 * a kind the column takes, or why the column takes none. Pure but for lang().
 *
 * @param array    $options the column's options
 * @param string[] $known   ws_wtable_site_kinds()
 * @return string
 */
function ws_wtable_kinds_hint($options, $known)
{
    $kinds = array_filter((array) ($options['kinds'] ?? array()), 'is_string');
    $there = array_values(array_intersect($kinds, $known));

    if (!empty($kinds) && empty($there)) {
        return lang(array('string' => 'The site has no records of the kind this column takes ({var:1}). Choose its record kinds again in Columns.', 'vars' => implode(', ', $kinds)));
    }

    return ws_wtable_link_hint(array('kinds' => $there));
}

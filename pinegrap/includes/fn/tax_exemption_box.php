<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a checkout page says around the tax-exempt box (tax_exemption.php):
 * where the customer's certificates hold, which one ran out, and, where the
 * box is not offered, that a certificate can be sent to the shop. The lines
 * are placed into the page after it is drawn, so a site's own layout and a
 * designed form show them without being changed.
 *
 * Loaded by the four checkout pages alone.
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
 * The certificates that ran out and that no other one stands in for: one a
 * place, the last of several. Pure.
 *
 * @param array  $rows country, state, valid_until
 * @param string $day  Y-m-d
 * @return array rows
 */
function pg_tax_exemptions_ended(array $rows, $day)
{
    $live = array();
    $ended = array();

    foreach ($rows as $row) {
        if (pg_tax_exemption_holds(array('country' => '') + $row, '', '', $day)) {
            $live[] = $row;
        }
    }

    foreach ($rows as $row) {
        $country = strtoupper(trim((string) $row['country']));
        $state = ($country === '') ? '' : strtoupper(trim((string) $row['state']));
        $key = $country . '/' . $state;

        // A zero date is no day to name.
        if (($row['valid_until'] === null) || ((string) $row['valid_until'] >= (string) $day) || ((string) $row['valid_until'] < '1000')
            || pg_tax_exemptions_hold($live, $country, $state, $day)) {
            continue;
        }

        if (!isset($ended[$key]) || ((string) $ended[$key]['valid_until'] < (string) $row['valid_until'])) {
            $ended[$key] = $row;
        }
    }

    return array_values($ended);
}

/**
 * The place of a certificate as the customer reads it: "Texas, United
 * States", "Germany", '' for everywhere.
 *
 * @param array $row country, state
 * @return string plain text
 */
function pg_tax_exempt_box_place_name($row)
{
    $country = trim((string) $row['country']);
    $state = trim((string) $row['state']);

    if ($country === '') {
        return '';
    }

    if ($state !== '') {
        $name = (string) db_value("SELECT states.name FROM states
            INNER JOIN countries ON countries.id = states.country_id
            WHERE (countries.code = '" . e($country) . "') AND (states.code = '" . e($state) . "') LIMIT 1");
        $state = (($name !== '') ? $name : $state) . ', ';
    }

    return $state . pg_geo_country_label_site($country);
}

/**
 * The lines a checkout page shows with the box, or in its place.
 *
 * @param array|null $open pg_checkout_exempt_open()
 * @return string[] plain text
 */
function pg_tax_exempt_box_lines($open)
{
    if ($open === null) {
        return array();
    }

    $exemption = $open['exemption'];
    $lines = array();

    if ($exemption['live'] && !pg_tax_exemptions_hold($exemption['live'], '', '', $exemption['day'])) {
        $places = array_unique(array_map('pg_tax_exempt_box_place_name', $exemption['live']));
        $lines[] = lang(array('string' => 'Your tax exemption certificate holds in: {var:1}. Items that go elsewhere are taxed.', 'vars' => array(implode('; ', $places))));
    }

    foreach (pg_tax_exemptions_ended($exemption['rows'], $exemption['day']) as $row) {
        $place = pg_tax_exempt_box_place_name($row);
        $date = pg_preorder_date_text($row['valid_until']);
        $lines[] = ($place === '')
            ? lang(array('string' => 'Your tax exemption certificate ran out on {var:1}.', 'vars' => array($date)))
            : lang(array('string' => 'Your tax exemption certificate for {var:1} ran out on {var:2}.', 'vars' => array($place, $date)));
    }

    if (!$open['shown']) {
        $lines[] = lang('To buy without tax, send your tax exemption certificate to the shop.');
    }

    return $lines;
}

/**
 * pg_tax_exempt_box_lines() as the page prints them. Pure.
 *
 * @param string[] $lines plain text
 * @return string HTML, '' for none
 */
function pg_tax_exempt_box_html(array $lines)
{
    return $lines
        ? '<div class="form-text small mb-3" data-pg-tax-exempt-note>' . implode('<br>', array_map('h', $lines)) . '</div>'
        : '';
}

/**
 * Whether a drawn page has the tax-exempt box. Pure.
 *
 * @param string $html
 * @return bool
 */
function pg_tax_exempt_box_in($html)
{
    return preg_match('/<input\b[^>]*\bname=(["\'])tax_exempt\1/i', (string) $html) === 1;
}

/**
 * Puts the lines into a drawn checkout page: after the box and its label, or
 * where the page has none, before the first button after the billing fields
 * that sends the form; the gift card's Apply button belongs to its field. A page without billing fields stays as it is. Pure.
 *
 * @param string $html  the page
 * @param string $lines pg_tax_exempt_box_html()
 * @return string
 */
function pg_tax_exempt_box_place($html, $lines)
{
    $html = (string) $html;

    if ($lines === '') {
        return $html;
    }

    if (preg_match('/<input\b[^>]*\bname=(["\'])tax_exempt\1[^>]*>/i', $html, $box, PREG_OFFSET_CAPTURE) === 1) {
        $after = $box[0][1] + strlen($box[0][0]);

        // The label around the box, or the one right after it.
        if (preg_match('/\G(?:(?!<(?:input|select|textarea|button|form)\b).)*?<\/label>/is', $html, $label, 0, $after) === 1) {
            $after += strlen($label[0]);
        }

        return substr($html, 0, $after) . $lines . substr($html, $after);
    }

    if ((preg_match('/\bname=(["\'])billing_first_name\1/i', $html, $billing, PREG_OFFSET_CAPTURE) === 1)
        && (preg_match('/<(?:button|input)\b(?![^>]*\bname=["\']submit_apply_)[^>]*\btype=(["\'])submit\1[^>]*>/i', $html, $button, PREG_OFFSET_CAPTURE, $billing[0][1]) === 1)) {
        $before = $button[0][1];

        return substr($html, 0, $before) . $lines . substr($html, $before);
    }

    return $html;
}

/**
 * Finishes a classic checkout page: its lines are placed, and the order
 * learns whether the layout has the box.
 *
 * @param string     $html
 * @param array|null $open     pg_checkout_exempt_open()
 * @param int        $order_id
 * @return string
 */
function pg_tax_exempt_box_finish($html, $open, $order_id)
{
    if ($open === null) {
        return $html;
    }

    if ($open['shown']) {
        pg_checkout_exempt_drawn($order_id, pg_tax_exempt_box_in($html));
    }

    return pg_tax_exempt_box_place($html, pg_tax_exempt_box_html(pg_tax_exempt_box_lines($open)));
}

/**
 * The box of a designed checkout form: its row, the part that holds the box
 * and its label, gets the lines after it, or gives way to them where the box
 * is not offered. Pure.
 *
 * @param array  $tree
 * @param bool   $shown the box is offered
 * @param string $lines pg_tax_exempt_box_html()
 * @return bool whether the tree has the box
 */
function pg_tax_exempt_box_tree(&$tree, $shown, $lines)
{
    if (!is_array($tree) || empty($tree['children']) || !is_array($tree['children'])) {
        return false;
    }

    foreach (array_keys($tree['children']) as $index) {
        if (!is_array($tree['children'][$index])) {
            continue;
        }

        if (!pg_tax_exempt_box_tree_row($tree['children'][$index])) {
            if (pg_tax_exempt_box_tree($tree['children'][$index], $shown, $lines)) {
                return true;
            }

            continue;
        }

        $row = array($tree['children'][$index]);

        // A box whose label stands beside it, not around it or in its row.
        $next = $tree['children'][$index + 1] ?? null;

        if (!$shown && is_array($next) && (pg_tax_exempt_box_tree_tag($next) === 'label') && !pg_tax_exempt_box_tree_controls($next)) {
            $row[] = $next;
        }

        $note = ($lines === '') ? array() : array(array(
            'type' => 'content',
            'props' => array('contentType' => 'custom_html', 'html' => $lines),
            'children' => array(),
        ));
        array_splice($tree['children'], $index, count($row), array_merge($shown ? $row : array(), $note));

        return true;
    }

    return false;
}

/**
 * The names of the form controls a part of a designed form holds. Pure.
 *
 * @param array $node
 * @return string[]
 */
function pg_tax_exempt_box_tree_controls($node)
{
    $names = array();

    if (in_array(pg_tax_exempt_box_tree_tag($node), array('input', 'select', 'textarea', 'button'), true)) {
        $attrs = array_column((array) ($node['props']['_attrs'] ?? array()), 'value', 'name');
        $names[] = (string) ($node['props']['_bindings']['eo_field'] ?? ($attrs['name'] ?? ''));
    }

    foreach ((array) ($node['children'] ?? array()) as $child) {
        if (is_array($child)) {
            $names = array_merge($names, pg_tax_exempt_box_tree_controls($child));
        }
    }

    return $names;
}

/** A designed node's HTML tag, '' for a part that is no plain element. Pure. */
function pg_tax_exempt_box_tree_tag($node)
{
    return (($node['type'] ?? '') === 'semantic') ? strtolower((string) ($node['props']['tag'] ?? '')) : '';
}

/**
 * Whether a node is the box's row: it holds this control alone, and the
 * control is its own child or stands in a label that is. Pure.
 *
 * @param array $node
 * @return bool
 */
function pg_tax_exempt_box_tree_row($node)
{
    if (pg_tax_exempt_box_tree_controls($node) !== array('tax_exempt')) {
        return false;
    }

    if (in_array(pg_tax_exempt_box_tree_tag($node), array('input', 'label'), true)) {
        return true;
    }

    foreach ((array) ($node['children'] ?? array()) as $child) {
        if (is_array($child) && (in_array(pg_tax_exempt_box_tree_tag($child), array('input', 'label'), true)) && pg_tax_exempt_box_tree_controls($child)) {
            return true;
        }
    }

    return false;
}

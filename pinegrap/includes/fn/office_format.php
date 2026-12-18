<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The format of selected cells of an Excel workbook changed on the server,
 * in the file itself (the file window and a channel's preview send such
 * changes in a save's ordered list, through pg_office_xlsx_save()): bold, italic,
 * underline, strikethrough, font size, text colour, fill, borders (none, all
 * sides, outline, bottom), horizontal alignment, wrap text and the number
 * format (general, number, money, percent, date).
 *
 * A cell's style is never changed in place, as other cells share it: each
 * style the range uses gets a new cell format with the asked changes, built
 * from a copy of its own (its border, its protection, its other alignment
 * kept), and the new fonts, fills and number formats it needs are added
 * after the existing ones. An existing entry that is already what is needed
 * is used instead of a copy. The cells of the range point to their new
 * style; a cell or a row the range covers and the sheet does not hold is
 * made with no value. Values and formula results stay as they are. A
 * range grows to every merged cell it touches, as Excel's selection does.
 *
 * Refused with its reason, the file staying as it was: a signed file, a
 * password to change it, a protected sheet that does not allow formatting,
 * a workbook without a styles part or with one too large to read whole.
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
 * The first number a workbook's own number formats take; below it are
 * Excel's built-in formats.
 */
define('PG_OFFICE_FORMAT_FIRST_CUSTOM', 164);

/**
 * The font sizes, in points, the format entry takes.
 */
define('PG_OFFICE_FORMAT_SIZE_MIN', 8);
define('PG_OFFICE_FORMAT_SIZE_MAX', 72);

/* ---------------------------------------------------------------------------
   The request
   --------------------------------------------------------------------------- */

/**
 * A format change from the save's list, checked and made plain, or null
 * when the entry is not one.
 *
 * The entry: {op: format, sheet, name, range: "B2:D5", set: {...}}, where
 * set holds one or more of bold, italic, underline, strike and wrap (true
 * or false), size (whole points, 8 to 72), border (none, all, outline,
 * bottom), color and fill ("RRGGBB" or "#RRGGBB"; "" takes it off), align
 * ("", left, center, right) and number (general, number, money, percent,
 * date; money with an optional symbol).
 *
 * @param mixed $change
 * @return array|null sheet, name, range (pg_office_xlsx_range()), set (colours as AARRGGBB)
 */
function pg_office_format_request($change)
{
    if (!is_array($change) || !isset($change['op'], $change['sheet'], $change['range'], $change['set']) || ($change['op'] !== 'format')
        || !is_scalar($change['sheet']) || !preg_match('/^\d{1,5}$/', (string) $change['sheet'])
        || !is_string($change['range']) || !is_array($change['set'])) {
        return null;
    }

    $range = pg_office_xlsx_range(strtoupper($change['range']));

    if (($range === null) || ($range[3] >= PG_OFFICE_MAX_COLUMNS) || ($range[2] > 1048576)) {
        return null;
    }

    $set = array();

    foreach ($change['set'] as $key => $value) {
        switch ($key) {
            case 'bold':
            case 'italic':
            case 'underline':
            case 'strike':
            case 'wrap':
                if (!is_bool($value)) {
                    return null;
                }

                $set[$key] = $value;
                break;
            case 'color':
            case 'fill':
                if (!is_string($value) || !preg_match('/^(?:#?([0-9A-Fa-f]{6}))?$/', $value, $match)) {
                    return null;
                }

                $set[$key] = isset($match[1]) ? 'FF' . strtoupper($match[1]) : '';
                break;
            case 'align':
                if (!in_array($value, array('', 'left', 'center', 'right'), true)) {
                    return null;
                }

                $set[$key] = $value;
                break;
            case 'number':
                if (!in_array($value, array('general', 'number', 'money', 'percent', 'date'), true)) {
                    return null;
                }

                $set[$key] = $value;
                break;
            case 'size':
                if (!is_int($value) || ($value < PG_OFFICE_FORMAT_SIZE_MIN) || ($value > PG_OFFICE_FORMAT_SIZE_MAX)) {
                    return null;
                }

                $set[$key] = $value;
                break;
            case 'border':
                if (!in_array($value, array('none', 'all', 'outline', 'bottom'), true)) {
                    return null;
                }

                $set[$key] = $value;
                break;
            case 'symbol':
                if (!is_string($value) || (mb_strlen($value, 'UTF-8') > 8) || !mb_check_encoding($value, 'UTF-8')) {
                    return null;
                }

                $set[$key] = $value;
                break;
            default:
                return null;
        }
    }

    unset($set['symbol']);

    if (empty($set)) {
        return null;
    }

    if (($set['number'] ?? '') === 'money') {
        $set['symbol'] = isset($change['set']['symbol']) ? $change['set']['symbol'] : pg_order_log_currency_symbol();
    }

    return array('sheet' => (int) $change['sheet'], 'name' => isset($change['name']) && is_string($change['name']) ? $change['name'] : null, 'range' => $range, 'set' => $set);
}

/**
 * The number format code of "money": two decimals with thousands, the
 * currency symbol after the amount, quoted so that its letters are not
 * taken for format characters.
 *
 * @param string $symbol
 * @return string
 */
function pg_office_format_money_code($symbol)
{
    $symbol = trim(preg_replace('/["\\\\\x00-\x1F]/u', '', (string) $symbol));

    return ($symbol === '') ? '#,##0.00' : '#,##0.00\ "' . $symbol . '"';
}

/**
 * The words of the workbook format bar's controls for the entry's own
 * parts (pg_office_format_request()): underline, strikethrough, the size,
 * the borders and wrap text, and the formula words of the grid (the panel's
 * language, why a text is refused). The preview's script gets them with the rest
 * of its words (pg_office_view_strings()).
 *
 * @return array
 */
function pg_office_format_view_strings()
{
    $separators = function_exists('pg_number_separators') ? pg_number_separators() : array('decimal' => '.', 'thousands' => ',');

    return array(
        'format_underline'    => lang('Underline (Ctrl+U)'),
        'format_strike'       => lang('Strikethrough'),
        'format_size'         => lang('Font size'),
        'format_size_default' => lang('Default'),
        'format_borders'      => lang('Borders'),
        'border_none'         => lang('No borders'),
        'border_all'          => lang('All borders'),
        'border_outline'      => lang('Outside borders'),
        'border_bottom'       => lang('Bottom border'),
        'format_wrap'         => lang('Wrap text'),
        // A change refused because the list waiting would pass what one
        // save takes, which would refuse every change of it.
        'list_full'           => lang('Not changed: too many changes are waiting for one save. Save them first, then go on.'),
        // A number format chosen over text it does not show, {1} the count.
        'format_text_number'  => lang('{1} of the selected cells hold text that is not a number: this format shows on numbers.'),
        'format_text_date'    => lang('{1} of the selected cells hold text that is not a date: this format shows on dates.'),
        // How the grid writes a number in its format before the save, as
        // pg_office_xlsx_shown_number() after it: the site's separators and
        // the money symbol the save writes.
        'number_decimal'      => $separators['decimal'],
        'number_thousands'    => $separators['thousands'],
        'money_symbol'        => function_exists('pg_order_log_currency_symbol') ? (string) pg_order_log_currency_symbol() : '',
        // Simple formulas typed into the grid (assets/js/pg_office_formula.js):
        // the panel's language for the function names, and why a text
        // starting with "=" is refused, {1} the function names.
        'formula_language'    => (string) lang(array('info' => true)),
        'formula_refused'     => lang('Not a formula worked out here. Allowed: numbers, cells of this sheet (A1, A1:B9), + - * /, brackets and {1}.'),
        // The status line's hint ({1} and {2} two example formulas), the
        // format bar's "Functions" list and its groups, and the functions of
        // the registry (pg_office_formula_functions()) in the panel's language.
        'formula_hint'            => lang('For a formula start with =: {1}, {2}. Cells are read by their addresses.'),
        'formula_functions'       => lang('Functions'),
        'formula_group_count'     => lang('Adding and counting'),
        'formula_group_condition' => lang('Condition'),
        'formula_group_number'    => lang('Rounding and arithmetic'),
        'formula_list'            => pg_office_formula_view_functions((string) lang(array('info' => true))),
    );
}

/**
 * The sides of one cell a border asked of a range sets: side => true for a
 * thin line, false for none; a side left out keeps what the cell has.
 * "all" lines every side of every cell, "none" takes every side off,
 * "outline" lines the range's outer edges, "bottom" the bottom edge of its
 * last row.
 *
 * @param string $border none, all, outline or bottom
 * @param array  $range  pg_office_xlsx_range(): top, left, bottom, right
 * @param int    $row    the cell's row number
 * @param int    $column the cell's 0-based column
 * @return array
 */
function pg_office_format_border_sides($border, $range, $row, $column)
{
    if (($border === 'all') || ($border === 'none')) {
        return array_fill_keys(array('left', 'right', 'top', 'bottom'), $border === 'all');
    }

    $sides = array();

    if ($border === 'outline') {
        if ($column === $range[1]) {
            $sides['left'] = true;
        }

        if ($column === $range[3]) {
            $sides['right'] = true;
        }

        if ($row === $range[0]) {
            $sides['top'] = true;
        }
    }

    if ((($border === 'outline') || ($border === 'bottom')) && ($row === $range[2])) {
        $sides['bottom'] = true;
    }

    return $sides;
}

/* ---------------------------------------------------------------------------
   The styles part
   --------------------------------------------------------------------------- */

/**
 * The direct child elements of a node with this local name.
 *
 * @param DOMNode $node
 * @param string  $local
 * @return DOMElement[]
 */
function pg_office_format_children($node, $local)
{
    $out = array();

    foreach ($node->childNodes as $child) {
        if (($child->nodeType === XML_ELEMENT_NODE) && ($child->localName === $local)) {
            $out[] = $child;
        }
    }

    return $out;
}

/**
 * An element as it is compared with another: its name, its attributes in
 * name order and its child elements, whatever the prefixes and spacing.
 *
 * @param DOMElement $element
 * @return string
 */
function pg_office_format_key($element)
{
    $attributes = array();

    foreach ($element->attributes as $attribute) {
        $attributes[$attribute->namespaceURI . '|' . $attribute->localName] = $attribute->value;
    }

    ksort($attributes);
    $key = $element->namespaceURI . '|' . $element->localName . json_encode($attributes);

    foreach ($element->childNodes as $child) {
        if ($child->nodeType === XML_ELEMENT_NODE) {
            $key .= '(' . pg_office_format_key($child) . ')';
        }
    }

    return $key;
}

/**
 * Whether a font's b, i, strike or u element is on: on unless its val says
 * 0, false or (for an underline) none.
 *
 * @param DOMElement $node
 * @return bool
 */
function pg_office_format_font_on($node)
{
    return !in_array(strtolower((string) $node->getAttribute('val')), array('0', 'false', 'none'), true);
}

/**
 * Puts a font's part in the place Excel writes it: bold, italic,
 * strikethrough, underline, size, colour, then the name and the rest. Parts
 * of other names keep their places.
 *
 * @param DOMElement $font
 * @param DOMElement $new
 */
function pg_office_format_font_insert($font, $new)
{
    $order = array('b', 'i', 'strike', 'condense', 'extend', 'outline', 'shadow', 'u', 'vertAlign', 'sz', 'color', 'name', 'family', 'charset', 'scheme');
    $at = array_search($new->localName, $order, true);

    foreach ($font->childNodes as $child) {
        if (($child->nodeType === XML_ELEMENT_NODE) && (array_search($child->localName, $order, true) > $at)) {
            $font->insertBefore($new, $child);

            return;
        }
    }

    $font->appendChild($new);
}

/**
 * Sets the sides of a border: side => true for a thin line (a side drawn
 * already keeps its own line and colour), false for none. Each side is
 * written where it stands, or in the schema's order when the border lacks
 * it; its diagonal and other parts stay.
 *
 * @param DOMElement $border
 * @param array      $sides   left, right, top, bottom => bool
 * @param callable   $element function (local name): DOMElement
 */
function pg_office_format_border_set($border, $sides, $element)
{
    $order = array('left', 'start', 'right', 'end', 'top', 'bottom', 'diagonal', 'vertical', 'horizontal');
    $names = array('left' => array('left', 'start'), 'right' => array('right', 'end'), 'top' => array('top'), 'bottom' => array('bottom'));

    foreach ($sides as $side => $on) {
        $old = null;

        foreach ($names[$side] as $local) {
            $found = pg_office_format_children($border, $local);

            if (!empty($found)) {
                $old = $found[0];
                break;
            }
        }

        $style = ($old === null) ? '' : (string) $old->getAttribute('style');

        if ($on && ($style !== '') && ($style !== 'none')) {
            continue;
        }

        $new = $element(($old === null) ? $side : $old->localName);

        if ($on) {
            $new->setAttribute('style', 'thin');
            $color = $element('color');
            $color->setAttribute('indexed', '64');
            $new->appendChild($color);
        }

        if ($old !== null) {
            $border->replaceChild($new, $old);
            continue;
        }

        $at = array_search($side, $order, true);
        $before = null;

        foreach ($border->childNodes as $child) {
            if (($child->nodeType === XML_ELEMENT_NODE) && (array_search($child->localName, $order, true) > $at)) {
                $before = $child;
                break;
            }
        }

        if ($before !== null) {
            $border->insertBefore($new, $before);
        } else {
            $border->appendChild($new);
        }
    }
}

/**
 * The style writer of one styles part, loaded as $document: restyle(style
 * number, set) gives the number of the style that is that style with the
 * set's changes, adding what it needs, or null when the part has no such
 * style or lacks a list it needs. Answers are remembered within the save.
 *
 * @param DOMDocument $document
 * @return array restyle (callable)
 */
function pg_office_format_styles($document)
{
    $root = $document->documentElement;
    $namespace = $root->namespaceURI;
    $prefix = ($root->prefix !== '') ? $root->prefix . ':' : '';
    $remembered = array();

    $element = function ($local) use ($document, $namespace, $prefix) {
        return ($namespace !== null) ? $document->createElementNS($namespace, $prefix . $local) : $document->createElement($local);
    };

    // The schema's order of the lists a styles part holds.
    $order = array('numFmts', 'fonts', 'fills', 'borders', 'cellStyleXfs', 'cellXfs', 'cellStyles', 'dxfs', 'tableStyles', 'colors', 'extLst');

    $list = function ($local, $create) use ($root, $element, $order) {
        $found = pg_office_format_children($root, $local);

        if (!empty($found) || !$create) {
            return empty($found) ? null : $found[0];
        }

        $new = $element($local);
        $after = array_slice($order, array_search($local, $order, true) + 1);

        foreach ($root->childNodes as $child) {
            if (($child->nodeType === XML_ELEMENT_NODE) && in_array($child->localName, $after, true)) {
                $root->insertBefore($new, $child);

                return $new;
            }
        }

        $root->appendChild($new);

        return $new;
    };

    // The place of an entry equal to $entry in the list from place $from
    // on, or its own place after the others when there is none.
    $place = function ($parent, $local, $entry, $from = 0) {
        $key = pg_office_format_key($entry);
        $entries = pg_office_format_children($parent, $local);

        foreach ($entries as $index => $existing) {
            if (($index >= $from) && (pg_office_format_key($existing) === $key)) {
                return $index;
            }
        }

        $parent->appendChild($entry);
        $parent->setAttribute('count', (string) (count($entries) + 1));

        return count($entries);
    };

    $set_id = function ($xf, $attribute, $apply, $value) {
        if ((int) $xf->getAttribute($attribute) === (int) $value) {
            return;
        }

        $xf->setAttribute($attribute, (string) $value);
        $xf->setAttribute($apply, '1');
    };

    $restyle = function ($style, $set) use ($document, $element, $list, $place, $set_id, &$remembered) {
        $style = (int) $style;
        $memo = $style . '|' . json_encode($set);

        if (array_key_exists($memo, $remembered)) {
            return $remembered[$memo];
        }

        $remembered[$memo] = null;
        $cell_xfs = $list('cellXfs', false);
        $xfs = ($cell_xfs === null) ? array() : pg_office_format_children($cell_xfs, 'xf');

        if (!isset($xfs[$style])) {
            return null;
        }

        $xf = $xfs[$style]->cloneNode(true);

        if (array_intersect_key($set, array('bold' => 1, 'italic' => 1, 'underline' => 1, 'strike' => 1, 'size' => 1, 'color' => 1))) {
            $fonts = $list('fonts', false);

            if ($fonts === null) {
                return null;
            }

            $existing = pg_office_format_children($fonts, 'font');
            $id = (int) $xf->getAttribute('fontId');
            $font = isset($existing[$id]) ? $existing[$id]->cloneNode(true) : $element('font');

            foreach (array('bold' => 'b', 'italic' => 'i', 'strike' => 'strike', 'underline' => 'u', 'size' => 'sz', 'color' => 'color') as $key => $local) {
                if (!isset($set[$key])) {
                    continue;
                }

                $old = pg_office_format_children($font, $local);

                // What the font has already stays as it is written: a
                // double underline is still underlined, 11 is 11.0.
                if (!empty($old) && (($local === 'sz') ? ((float) $old[0]->getAttribute('val') === (float) $set[$key]) : (($set[$key] === true) && pg_office_format_font_on($old[0])))) {
                    continue;
                }

                foreach ($old as $node) {
                    $font->removeChild($node);
                }

                if (($set[$key] === false) || ($set[$key] === '')) {
                    continue;
                }

                $new = $element($local);

                if ($local === 'color') {
                    $new->setAttribute('rgb', $set[$key]);
                } elseif ($local === 'sz') {
                    $new->setAttribute('val', (string) $set[$key]);
                }

                pg_office_format_font_insert($font, $new);
            }

            $set_id($xf, 'fontId', 'applyFont', $place($fonts, 'font', $font));
        }

        if (isset($set['fill'])) {
            $fills = $list('fills', false);

            if ($fills === null) {
                return null;
            }

            $fill = $element('fill');
            $pattern = $element('patternFill');
            $fill->appendChild($pattern);

            if ($set['fill'] === '') {
                $pattern->setAttribute('patternType', 'none');
            } else {
                $pattern->setAttribute('patternType', 'solid');
                $color = $element('fgColor');
                $color->setAttribute('rgb', $set['fill']);
                $pattern->appendChild($color);
                $back = $element('bgColor');
                $back->setAttribute('indexed', '64');
                $pattern->appendChild($back);
            }

            $from = 0;

            // Excel draws fill 0 as none and fill 1 as the gray125 pattern,
            // whatever the list holds there: a colour goes from the third
            // place on, the two reserved fills written first when the list
            // lacks them.
            if ($set['fill'] !== '') {
                $from = 2;

                foreach (array('none', 'gray125') as $at => $type) {
                    if (count(pg_office_format_children($fills, 'fill')) === $at) {
                        $reserved = $element('fill');
                        $reserved_pattern = $element('patternFill');
                        $reserved_pattern->setAttribute('patternType', $type);
                        $reserved->appendChild($reserved_pattern);
                        $fills->appendChild($reserved);
                        $fills->setAttribute('count', (string) ($at + 1));
                    }
                }
            }

            $set_id($xf, 'fillId', 'applyFill', $place($fills, 'fill', $fill, $from));
        }

        if (isset($set['sides'])) {
            $borders = $list('borders', false);

            if ($borders === null) {
                return null;
            }

            $existing = pg_office_format_children($borders, 'border');
            $id = (int) $xf->getAttribute('borderId');
            $border = isset($existing[$id]) ? $existing[$id]->cloneNode(true) : $element('border');
            pg_office_format_border_set($border, $set['sides'], $element);
            $set_id($xf, 'borderId', 'applyBorder', $place($borders, 'border', $border));
        }

        if (isset($set['align']) || isset($set['wrap'])) {
            $alignments = pg_office_format_children($xf, 'alignment');
            $alignment = empty($alignments) ? null : $alignments[0];
            $changes = array();

            if (isset($set['align']) && ((($alignment === null) ? '' : (string) $alignment->getAttribute('horizontal')) !== $set['align'])) {
                $changes['horizontal'] = $set['align'];
            }

            if (isset($set['wrap'])) {
                $was = ($alignment !== null) && in_array(strtolower((string) $alignment->getAttribute('wrapText')), array('1', 'true'), true);

                if ($was !== $set['wrap']) {
                    $changes['wrapText'] = $set['wrap'] ? '1' : '';
                }
            }

            if (!empty($changes)) {
                if ($alignment === null) {
                    $alignment = $element('alignment');
                    $xf->insertBefore($alignment, $xf->firstChild);
                }

                foreach ($changes as $attribute => $value) {
                    if ($value === '') {
                        $alignment->removeAttribute($attribute);
                    } else {
                        $alignment->setAttribute($attribute, $value);
                    }
                }

                if ($alignment->attributes->length === 0) {
                    $xf->removeChild($alignment);
                }

                $xf->setAttribute('applyAlignment', '1');
            }
        }

        if (isset($set['number'])) {
            $builtin = array('general' => 0, 'number' => 4, 'percent' => 10, 'date' => 14);
            $id = isset($builtin[$set['number']]) ? $builtin[$set['number']] : null;

            if ($id === null) {
                $code = pg_office_format_money_code(isset($set['symbol']) ? $set['symbol'] : '');
                $formats = $list('numFmts', true);
                $next = PG_OFFICE_FORMAT_FIRST_CUSTOM;

                foreach (pg_office_format_children($formats, 'numFmt') as $format) {
                    if ((string) $format->getAttribute('formatCode') === $code) {
                        $id = (int) $format->getAttribute('numFmtId');
                        break;
                    }

                    $next = max($next, (int) $format->getAttribute('numFmtId') + 1);
                }

                if ($id === null) {
                    $format = $element('numFmt');
                    $format->setAttribute('numFmtId', (string) $next);
                    $format->setAttribute('formatCode', $code);
                    $formats->appendChild($format);
                    $formats->setAttribute('count', (string) count(pg_office_format_children($formats, 'numFmt')));
                    $id = $next;
                }
            }

            $set_id($xf, 'numFmtId', 'applyNumberFormat', $id);
        }

        $remembered[$memo] = $place($cell_xfs, 'xf', $xf);

        return $remembered[$memo];
    };

    return array('restyle' => $restyle);
}

/* ---------------------------------------------------------------------------
   The sheet
   --------------------------------------------------------------------------- */

/**
 * Points the cells of a range to their new styles, in a sheet given as
 * text. Rows of the range are rewritten one by one; a row or cell the range
 * covers and the sheet lacks is made, with no value, when its new style is
 * not the default one. Everything outside the range is copied byte for byte.
 *
 * @param string   $xml     the sheet part
 * @param array    $range   pg_office_xlsx_range()
 * @param callable $restyle function (int old style, int row, int 0-based
 *                          column): int new style, or null
 * @param callable|null $convert function (DOMElement cell, int row, int
 *                          0-based column): the number a cell of the file
 *                          takes in place of its text, or null to keep it
 *                          (pg_office_xlsx_format_value())
 * @return array ok, xml, error (unusual, layout, xml, large, styles)
 */
function pg_office_xlsx_format_sheet($xml, $range, $restyle, $convert = null)
{
    $fail = function ($error) {
        return array('ok' => false, 'xml' => '', 'error' => $error);
    };

    $xml = (string) $xml;

    if ((strpos($xml, '<!--') !== false) || (strpos($xml, '<![CDATA[') !== false) || (stripos($xml, '<!DOCTYPE') !== false) || !pg_office_xlsx_utf8_part(substr($xml, 0, 200))
        || !preg_match('/<([A-Za-z_][\w.\-]*:)?worksheet(?=[\s>])([^>]*)>/', $xml, $root)) {
        return $fail('unusual');
    }

    $prefix = $root[1];
    $quoted = preg_quote($prefix, '/');
    preg_match_all('/\sxmlns(?::[A-Za-z_][\w.\-]*)?\s*=\s*(?:"[^"]*"|\'[^\']*\')/', $root[2], $declarations);
    $declarations = implode('', $declarations[0]);
    $column_styles = pg_office_xlsx_column_styles($xml, $prefix);

    if (!preg_match('/<' . $quoted . 'sheetData(?=[\s>\/])[^>]*>/', $xml, $data, PREG_OFFSET_CAPTURE)) {
        return $fail('unusual');
    }

    $closed = (substr($data[0][0], -2) === '/>');
    $data_start = $data[0][1];
    $position = $data_start + strlen($data[0][0]);
    $data_end = $closed ? $position : strpos($xml, '</' . $prefix . 'sheetData>', $position);

    if ($data_end === false) {
        return $fail('unusual');
    }

    // The new cells of a row the sheet lacks.
    $new_row = function ($number) use ($range, $restyle, $column_styles, $prefix) {
        $cells = '';

        for ($column = $range[1]; $column <= $range[3]; $column++) {
            $style = $restyle(isset($column_styles[$column]) ? (int) $column_styles[$column] : 0, $number, $column);

            if ($style === null) {
                return null;
            }

            if ($style !== 0) {
                $cells .= '<' . $prefix . 'c r="' . pg_office_xlsx_column_name($column) . $number . '" s="' . $style . '"/>';
            }
        }

        return ($cells === '') ? '' : '<' . $prefix . 'row r="' . $number . '">' . $cells . '</' . $prefix . 'row>';
    };

    $out = '';
    $copied = 0;
    $next = $range[0];
    $close = '</' . $prefix . 'row>';
    $pattern = '/<' . $quoted . 'row(?=[\s>\/])[^>]*>/';

    // The missing rows before $until, written at $at.
    $fill = function ($until, $at) use (&$next, &$out, &$copied, $xml, $new_row, $range) {
        $made = '';

        for (; ($next < $until) && ($next <= $range[2]); $next++) {
            $row = $new_row($next);

            if ($row === null) {
                return false;
            }

            $made .= $row;
        }

        if ($made !== '') {
            $out .= substr($xml, $copied, $at - $copied) . $made;
            $copied = $at;
        }

        return true;
    };

    while (!$closed && ($next <= $range[2]) && preg_match($pattern, $xml, $tag, PREG_OFFSET_CAPTURE, $position) && ($tag[0][1] < $data_end)) {
        $start = $tag[0][1];

        if (!preg_match('/\sr\s*=\s*["\'](\d+)["\']/', $tag[0][0], $number)) {
            return $fail('layout');
        }

        if (substr($tag[0][0], -2) === '/>') {
            $finish = $start + strlen($tag[0][0]);
        } else {
            $end = strpos($xml, $close, $start + strlen($tag[0][0]));

            if (($end === false) || ($end > $data_end)) {
                return $fail('unusual');
            }

            $finish = $end + strlen($close);
        }

        $row_number = (int) $number[1];
        $position = $finish;

        if ($row_number < $next) {
            continue;
        }

        if (!$fill($row_number, $start)) {
            return $fail('styles');
        }

        if ($row_number > $range[2]) {
            break;
        }

        $patched = pg_office_xlsx_format_row(substr($xml, $start, $finish - $start), $row_number, $range, $restyle, $declarations, $prefix, $column_styles, $convert);

        if (!$patched['ok']) {
            return $fail($patched['error']);
        }

        $out .= substr($xml, $copied, $start - $copied) . $patched['xml'];
        $copied = $finish;
        $next = $row_number + 1;
    }

    if ($closed) {
        $made = '';

        for (; $next <= $range[2]; $next++) {
            $row = $new_row($next);

            if ($row === null) {
                return $fail('styles');
            }

            $made .= $row;
        }

        if ($made === '') {
            return array('ok' => true, 'xml' => $xml, 'error' => '');
        }

        $open = substr($data[0][0], 0, -2) . '>';

        return array('ok' => true, 'xml' => substr($xml, 0, $data_start) . $open . $made . '</' . $prefix . 'sheetData>' . substr($xml, $position), 'error' => '');
    }

    if (!$fill($range[2] + 1, $data_end)) {
        return $fail('styles');
    }

    return array('ok' => true, 'xml' => $out . substr($xml, $copied), 'error' => '');
}

/**
 * Points the cells of one row inside the range to their new styles, making
 * the cells it lacks.
 *
 * @param string   $row_xml
 * @param int      $number
 * @param array    $range
 * @param callable $restyle
 * @param string   $declarations the sheet root's namespace declarations
 * @param string   $prefix
 * @param array    $column_styles
 * @param callable|null $convert  pg_office_xlsx_format_sheet()
 * @return array ok, xml, error
 */
function pg_office_xlsx_format_row($row_xml, $number, $range, $restyle, $declarations, $prefix, $column_styles, $convert = null)
{
    $fail = function ($error) {
        return array('ok' => false, 'xml' => '', 'error' => $error);
    };

    if (strlen((string) $row_xml) > PG_OFFICE_MAX_DOM) {
        return $fail('large');
    }

    $document = new DOMDocument('1.0', 'UTF-8');
    $previous = libxml_use_internal_errors(true);
    $loaded = $document->loadXML('<?xml version="1.0" encoding="UTF-8"?><pg-row ' . $declarations . '>' . $row_xml . '</pg-row>', LIBXML_NONET);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);
    $row = $loaded ? pg_office_xlsx_child($document->documentElement, 'row') : null;

    if ($row === null) {
        return $fail('xml');
    }

    $cells = array();

    foreach ($row->childNodes as $child) {
        if (($child->nodeType !== XML_ELEMENT_NODE) || ($child->localName !== 'c')) {
            continue;
        }

        $position = pg_office_xlsx_cell($child->getAttribute('r'));

        if (($position === null) || ($position[0] !== (int) $number)) {
            return $fail('layout');
        }

        $cells[$position[1]] = $child;
    }

    $added = array();

    for ($column = $range[1]; $column <= $range[3]; $column++) {
        $cell = isset($cells[$column]) ? $cells[$column] : null;
        $old = ($cell !== null) ? (int) $cell->getAttribute('s') : (int) pg_office_xlsx_new_cell_style($row, $column, $column_styles);
        $style = $restyle($old, (int) $number, $column);

        if ($style === null) {
            return $fail('styles');
        }

        if ($cell === null) {
            if ($style === 0) {
                continue;
            }

            $cell = $document->createElement($prefix . 'c');
            $cell->setAttribute('r', pg_office_xlsx_column_name($column) . $number);
            $later = null;

            foreach ($cells as $other_column => $other) {
                if ($other_column > $column) {
                    $later = $other;
                    break;
                }
            }

            if ($later !== null) {
                $row->insertBefore($cell, $later);
            } else {
                pg_office_xlsx_append($row, $cell);
            }

            $cells[$column] = $cell;
            ksort($cells);
            $added[] = $column;
        }

        if ($style === 0) {
            $cell->removeAttribute('s');
        } else {
            $cell->setAttribute('s', (string) $style);
        }

        // Text that reads as what the new format shows becomes it.
        $value = ($convert !== null) ? $convert($cell, (int) $number, $column) : null;

        if ($value !== null) {
            pg_office_xlsx_clear_cell($cell);
            $node = $document->createElement($prefix . 'v');
            $node->appendChild($document->createTextNode($value));
            pg_office_xlsx_append($cell, $node);
        }
    }

    if (!empty($added) && $row->hasAttribute('spans')) {
        if (preg_match('/^(\d+):(\d+)$/', (string) $row->getAttribute('spans'), $span)) {
            $row->setAttribute('spans', min((int) $span[1], min($added) + 1) . ':' . max((int) $span[2], max($added) + 1));
        } else {
            $row->removeAttribute('spans');
        }
    }

    return array('ok' => true, 'xml' => $document->saveXML($row), 'error' => '');
}

/**
 * Whether a sheet's protection keeps its cells from being formatted: a
 * protected sheet does unless its protection says formatCells="0".
 *
 * @param string $xml the sheet part
 * @return bool
 */
function pg_office_format_protected($xml)
{
    if (!preg_match('/<(?:[A-Za-z_][\w.\-]*:)?sheetProtection(?=[\s>\/])([^>]*)>/', (string) $xml, $tag)) {
        return false;
    }

    $attribute = function ($name) use ($tag) {
        return preg_match('/\s' . $name . '\s*=\s*["\']([^"\']*)["\']/', $tag[1], $match) ? strtolower($match[1]) : null;
    };

    return in_array($attribute('sheet'), array('1', 'true'), true) && !in_array($attribute('formatCells'), array('0', 'false'), true);
}

/**
 * A format range grown to cover every merged area it touches, wholly, and
 * grown again while the grown range touches another one. In Excel a part
 * of a merged cell cannot be selected: a selection grows to the merge and
 * a format is written to all its cells. Excel also draws a merge's right
 * and bottom edges from its edge cells, so an outline written to a
 * merge's first cell alone shows only the left and top.
 *
 * The cell limit of a save counts the grown range; a merge that cannot be
 * covered inside it refuses the whole format (many), as a half-framed
 * merge is never written. A sheet whose merges cannot all be read refuses
 * it too (large when it holds more than are read, sheet when its XML
 * breaks off).
 *
 * @param string $xml   the sheet part
 * @param array  $range pg_office_xlsx_range(): top, left, bottom, right
 * @return array range (the grown range), error ('' or many, large, sheet)
 */
function pg_office_format_merge_range($xml, $range)
{
    $range = array_values($range);
    $merges = array();
    $reader = new XMLReader();
    $previous = libxml_use_internal_errors(true);
    $opened = ($xml !== '') && @$reader->XML($xml, null, LIBXML_NONET);
    $crowded = false;

    if ($opened) {
        $more = $reader->read();

        while ($more) {
            if ($reader->nodeType !== XMLReader::ELEMENT) {
                $more = $reader->read();
                continue;
            }

            // The cells hold no merges: skipped whole.
            if ($reader->localName === 'sheetData') {
                $more = $reader->next();
                continue;
            }

            if ($reader->localName === 'mergeCell') {
                $merge = pg_office_xlsx_range((string) $reader->getAttribute('ref'));

                if ($merge !== null) {
                    if (count($merges) >= PG_OFFICE_EDIT_MAX_RANGES) {
                        $crowded = true;
                        break;
                    }

                    $merges[] = $merge;
                }
            }

            $more = $reader->read();
        }

        $reader->close();
    }

    $broken = !$opened || (count(libxml_get_errors()) > 0);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);

    if ($crowded) {
        return array('range' => $range, 'error' => 'large');
    }

    if ($broken) {
        return array('range' => $range, 'error' => 'sheet');
    }

    // Each pass takes in the merges the range touches; a merge taken in or
    // lying inside the range is not looked at again.
    do {
        $grown = false;

        foreach ($merges as $key => $merge) {
            if (($merge[0] > $range[2]) || ($merge[2] < $range[0]) || ($merge[1] > $range[3]) || ($merge[3] < $range[1])) {
                continue;
            }

            unset($merges[$key]);
            $wider = array(min($range[0], $merge[0]), min($range[1], $merge[1]), max($range[2], $merge[2]), max($range[3], $merge[3]));

            if ($wider !== $range) {
                $range = $wider;
                $grown = true;

                if ((($range[2] - $range[0] + 1) * ($range[3] - $range[1] + 1)) > PG_OFFICE_EDIT_MAX_CHANGES) {
                    return array('range' => $range, 'error' => 'many');
                }
            }
        }
    } while ($grown);

    return array('range' => $range, 'error' => '');
}

/* ---------------------------------------------------------------------------
   The save
   --------------------------------------------------------------------------- */

/**
 * The two parts a format change writes: the sheet and the styles part.
 *
 * @param ZipArchive $zip
 * @param array      $format pg_office_format_request()
 * @param callable   $fail
 * @param callable   $spool
 * @return array ok, parts, changed; or a refusal
 */
function pg_office_xlsx_format_parts($zip, $format, $fail, $spool)
{
    if (pg_office_signed($zip)) {
        return $fail('signed');
    }

    $sheets = pg_office_xlsx_sheets($zip, $refused);

    if ($refused !== '') {
        return array('ok' => false, 'code' => 'read', 'error' => pg_office_refusal_error($refused), 'size' => 0, 'version' => '', 'changed' => 0);
    }

    if (pg_office_xlsx_write_reserved((string) pg_zip_entry_contents($zip, pg_sheet_xlsx_workbook($zip)['part'], PG_OFFICE_MAX_DOM, $unread))) {
        return $fail('password');
    }

    $index = $format['sheet'];

    if (!isset($sheets[$index]) || (($format['name'] !== null) && ($format['name'] !== $sheets[$index]['name']))) {
        return $fail('changed');
    }

    $sheet = $sheets[$index];

    if ($sheet['type'] !== 'worksheet') {
        return $fail('sheet', '', $sheet['name']);
    }

    $styles_part = pg_sheet_xlsx_part($zip, 'styles', 'xl/styles.xml');
    $stat = ($styles_part === '') ? false : $zip->statName($styles_part);

    if ($stat === false) {
        return $fail('format_styles', '', $sheet['name']);
    }

    if ((int) $stat['size'] > PG_OFFICE_MAX_DOM) {
        return $fail('format_large', '', $sheet['name']);
    }

    $stat = $zip->statName($sheet['part']);

    if (($stat === false) || ((int) $stat['size'] > PG_OFFICE_EDIT_MAX_PART)) {
        return $fail('large', '', $sheet['name']);
    }

    $xml = (string) pg_zip_entry_contents($zip, $sheet['part'], PG_OFFICE_EDIT_MAX_PART, $unread);

    if (pg_office_format_protected($xml)) {
        return $fail('format_protected', '', $sheet['name']);
    }

    // The range covers every merge it touches; all of the format, the
    // outline's edges included, is written to the grown range.
    $merged = pg_office_format_merge_range($xml, $format['range']);

    if ($merged['error'] !== '') {
        return $fail($merged['error'], '', $sheet['name']);
    }

    $format['range'] = $merged['range'];

    $styles_xml = (string) pg_zip_entry_contents($zip, $styles_part, PG_OFFICE_MAX_DOM, $unread);
    $document = new DOMDocument();
    $previous = libxml_use_internal_errors(true);
    $loaded = ($styles_xml !== '') && (stripos($styles_xml, '<!DOCTYPE') === false) && $document->loadXML($styles_xml, LIBXML_NONET);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);

    if (!$loaded || ($document->documentElement->localName !== 'styleSheet')) {
        return $fail('format_styles', '', $sheet['name']);
    }

    $writer = pg_office_format_styles($document);
    $set = $format['set'];
    $range = $format['range'];
    $converter = pg_office_xlsx_format_converter($zip, $sheet['part'], $xml, isset($set['number']) ? $set['number'] : '');
    $patched = pg_office_xlsx_format_sheet($xml, $range, function ($style, $row = 0, $column = 0) use ($writer, $set, $range) {
        // A border is asked of the range: each cell gets the sides of it
        // that are its own (outline and bottom only on the range's edges).
        if (isset($set['border'])) {
            $sides = pg_office_format_border_sides($set['border'], $range, $row, $column);
            unset($set['border']);

            if (!empty($sides)) {
                $set['sides'] = $sides;
            }
        }

        return empty($set) ? (int) $style : $writer['restyle']($style, $set);
    }, $converter['convert']);

    unset($xml);

    if (!$patched['ok']) {
        if ($patched['error'] === 'styles') {
            return $fail('format_styles', '', $sheet['name']);
        }

        return $fail(($patched['error'] === 'large') ? 'large' : 'sheet', '', $sheet['name']);
    }

    $styles_xml = $document->saveXML();
    $converted = $converter['count']() > 0;

    // A value changed: the sheet's simple formulas are worked out again and
    // the other formulas lose their results, as after a typed cell.
    if ($converted) {
        $worked = pg_office_xlsx_work_formulas($patched['xml'], $converter['strings']);

        if ($worked['ok']) {
            $patched['xml'] = $worked['xml'];
        }

        unset($worked);
    }

    if (!pg_office_xml_well_formed($patched['xml']) || !pg_office_xml_well_formed($styles_xml)) {
        return $fail('sheet', '', $sheet['name']);
    }

    $parts = array();

    foreach (array($sheet['part'] => $patched['xml'], $styles_part => $styles_xml) as $name => $part) {
        $file = $spool($part);

        if ($file === null) {
            return $fail('save');
        }

        $parts[$name] = $file;
    }

    $changed = ($range[2] - $range[0] + 1) * ($range[3] - $range[1] + 1);

    if ($converted) {
        $workbook = (string) pg_zip_entry_contents($zip, pg_sheet_xlsx_workbook($zip)['part'], PG_OFFICE_MAX_DOM, $unread);

        return pg_office_xlsx_recalc_parts($zip, $sheets, $parts, $workbook, $fail, $spool, $changed);
    }

    return array('ok' => true, 'parts' => $parts, 'changed' => $changed);
}

/**
 * What turns the text cells of a range into numbers when the range is
 * given a number format: under number, money or percent the text that
 * reads as a number (pg_office_xlsx_parse_number()), under date the text
 * that reads as a date (pg_office_xlsx_parse_date()), as a value typed
 * there is stored. General and the other parts of a format change no
 * cell's kind. Cells a spreadsheet keeps in step with something else (the
 * hidden cells of a merge, an array formula's, a table's header and totals,
 * a pivot table) keep their text, and so does every cell of a sheet whose
 * layout is not read here.
 *
 * @param ZipArchive $zip
 * @param string     $part   the sheet's part name
 * @param string     $xml    the sheet part
 * @param string     $number the format's number kind ('' for none)
 * @return array convert (callable|null, pg_office_xlsx_format_sheet()),
 *               count (callable: cells turned so far), strings (callable:
 *               the shared strings, read once)
 */
function pg_office_xlsx_format_converter($zip, $part, $xml, $number)
{
    $count = 0;
    $strings_read = false;
    $strings_list = null;
    $strings = function () use ($zip, &$strings_read, &$strings_list) {
        if (!$strings_read) {
            $strings_read = true;
            $list = pg_office_xlsx_strings((string) $zip->filename, pg_sheet_xlsx_part($zip, 'sharedstrings', 'xl/sharedStrings.xml'));
            $strings_list = is_array($list) ? $list : null;
        }

        return $strings_list;
    };
    $out = array('convert' => null, 'count' => function () use (&$count) {
        return $count;
    }, 'strings' => $strings);
    $kind = in_array($number, array('number', 'money', 'percent'), true) ? 'number' : (($number === 'date') ? 'date' : '');
    $reader = new XMLReader();

    if (($kind === '') || ($xml === '') || !@$reader->XML($xml, null, LIBXML_NONET)) {
        return $out;
    }

    $scan = pg_office_xlsx_scan($reader, 0, array());
    $reader->close();
    $bound = pg_office_xlsx_bound_ranges($zip, $part, $bound_refused);

    if (!$scan['addressed'] || $scan['unusual'] || $scan['crowded'] || ($bound === null)) {
        return $out;
    }

    $workbook = (string) pg_zip_entry_contents($zip, pg_sheet_xlsx_workbook($zip)['part'], PG_OFFICE_MAX_DOM, $unread);
    $date1904 = pg_office_xlsx_date1904($workbook);
    $out['convert'] = function ($cell, $row, $column) use ($kind, $strings, $date1904, $scan, $bound, &$count) {
        if (pg_office_xlsx_range_lock($row, $column, $scan, $bound) !== '') {
            return null;
        }

        $value = pg_office_xlsx_format_value($cell, $kind, $strings, $date1904);

        if ($value !== null) {
            $count++;
        }

        return $value;
    };

    return $out;
}

/**
 * The number a text cell of the file takes under a number format, or null
 * when it keeps its text: only a cell holding text (shared or inline, not
 * a formula's result or a linked value) whose text reads as a number, or
 * as a date under a date format.
 *
 * @param DOMElement $cell
 * @param string     $kind     number or date
 * @param callable   $strings  function (): the shared strings, or null
 * @param bool       $date1904
 * @return string|null
 */
function pg_office_xlsx_format_value($cell, $kind, $strings, $date1904)
{
    $type = (string) $cell->getAttribute('t');

    if (!in_array($type, array('s', 'inlineStr'), true) || (pg_office_xlsx_child($cell, 'f') !== null) || ((string) $cell->getAttribute('vm') !== '')) {
        return null;
    }

    if ($type === 's') {
        $index = pg_office_xlsx_child($cell, 'v');
        $list = ($index === null) ? null : $strings();
        $index = ($index === null) ? '' : trim($index->textContent);

        if (!is_array($list) || !ctype_digit($index) || !isset($list[(int) $index])) {
            return null;
        }

        $text = (string) $list[(int) $index];
    } else {
        $inline = pg_office_xlsx_child($cell, 'is');

        if ($inline === null) {
            return null;
        }

        // The text's own runs, without the phonetic guide (rPh).
        $text = '';

        foreach ($inline->childNodes as $part) {
            if (($part->nodeType !== XML_ELEMENT_NODE) || !in_array($part->localName, array('t', 'r'), true)) {
                continue;
            }

            $node = ($part->localName === 't') ? $part : pg_office_xlsx_child($part, 't');
            $text .= ($node === null) ? '' : $node->textContent;
        }
    }

    return ($kind === 'date') ? pg_office_xlsx_parse_date($text, $date1904) : pg_office_xlsx_parse_number($text);
}

/**
 * The message for a refused format change.
 *
 * @param string $code
 * @param string $sheet
 * @return string
 */
function pg_office_format_message($code, $sheet)
{
    switch ($code) {
        case 'format_protected':
            return lang(array('string' => 'Sheet {var:1} is protected and does not allow formatting cells.', 'vars' => array($sheet)));
        case 'format_styles':
            return lang('The styles of this workbook could not be read, so its cells are not formatted here.');
        case 'format_large':
            return lang('The styles of this workbook are too large to change here.');
    }

    return lang('The file could not be saved.');
}

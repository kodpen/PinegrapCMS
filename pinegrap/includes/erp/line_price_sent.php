<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - the unit price of a line another program sends.
 *
 * The API and a proposed change give a line's price twice: unit_price, whole
 * hundredths, and unit_price_exact, the price itself as a decimal text. Here
 * is the one reading of the two, and what a line that comes back with
 * unit_price alone does to a price finer than a hundredth. The price model is
 * includes/erp/money.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/money.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/source_line.php');

/**
 * The price a sent line names, or why it is refused. A line names it with
 * unit_price, with unit_price_exact, or with both for the same price. An
 * account's price is sent the same way, as price and price_exact. Pure.
 *
 * @param array  $line  The line as sent
 * @param string $where What stands before the field in a refusal ("lines[0]")
 * @param string $name  The rounded price's field; the exact one adds _exact
 * @return array  error ('' when taken), field (the field refused), price (the
 *                exact price), alone (the rounded price came without the exact one)
 */
function erp_line_price_sent($line, $where, $name = 'unit_price')
{
    $name_exact = $name . '_exact';
    $given = function ($key) use ($line) {
        return isset($line[$key]) && ($line[$key] !== '');
    };
    $fail = function ($key, $message, $vars = array()) use ($where) {
        return array(
            'error' => lang(array('string' => $message, 'vars' => array_merge(array($where . '.' . $key), $vars))),
            'field' => $where . '.' . $key,
            'price' => '0',
            'alone' => false,
        );
    };

    if (!$given($name) && !$given($name_exact)) {
        return $fail($name, '{var:1} is required.');
    }

    // Whole hundredths, never a decimal: 19.99 sent where 1999 was meant is a
    // price a hundred times too small.
    $price = $line[$name] ?? '';

    if ($given($name) && (is_bool($price) || !is_numeric($price) || (strpbrk((string) $price, '.,eE') !== false))) {
        return $fail($name, '{var:1} must be a whole number of minor units, with no decimal separator.');
    }

    if (!$given($name_exact)) {
        return array('error' => '', 'field' => '', 'price' => erp_price_from_units((int) $price, 2), 'alone' => true);
    }

    $exact = erp_price_decimal($line[$name_exact]);

    if ($exact === null) {
        $text = is_scalar($line[$name_exact]) ? trim((string) $line[$name_exact]) : '';

        if (is_bool($line[$name_exact]) || (preg_match('/^-?[0-9]+\.[0-9]+$/D', $text) !== 1)) {
            return $fail($name_exact, '{var:1} must be a price written with a point, such as 0.085.');
        }

        return array(
            'error' => erp_price_decimals_refusal($where . '.' . $name_exact, $text, '', $name === 'unit_price', ERP_PRICE_DECIMALS),
            'field' => $where . '.' . $name_exact,
            'price' => '0',
            'alone' => false,
        );
    }

    $rounded = (string) erp_price_pair($exact)['price'];

    if ($given($name) && ($rounded !== (string) (int) $price)) {
        return $fail($name_exact, '{var:1} does not agree with {var:5}: {var:2} is {var:3} there, not {var:4}. Send one of the two, or both for the same price.', array($exact, $rounded, (string) (int) $price, $name));
    }

    return array('error' => '', 'field' => '', 'price' => $exact, 'alone' => false);
}

/**
 * An exact price as the keys a document's line keeps: unit_price, and
 * unit_price_fine only where the price is finer than a hundredth. Pure.
 *
 * @param string $price
 * @return array
 */
function erp_line_price_keys($price)
{
    $pair = erp_price_pair($price);

    return array('unit_price' => $pair['price']) + (((string) $pair['fine'] === '0') ? array() : array('unit_price_fine' => $pair['fine']));
}

/**
 * Whether the database can keep a line's price: a price finer than a
 * hundredth waits for the column the site's update adds, on a quote too,
 * since its lines become an invoice's.
 *
 * @param array $line unit_price, unit_price_fine
 * @return bool
 */
function erp_line_price_storable($line)
{
    return empty(erp_price_fine_of($line, 'unit_price')) || erp_invoice_lines_have_fine_price();
}

/**
 * The stored lines each sent line may stand for. A line that names a line's
 * key (source_line) stands for that one; any other for those with its product
 * and description. A line found by neither had its description changed: it
 * stands for a line of its product, or without a product for the line in its
 * place, that no other sent line stands for. Pure.
 *
 * @param array $lines  The sent lines, 0 …
 * @param array $stored The document's lines, 0 …
 * @return array  sent index => stored indexes, empty for a new line
 */
function erp_line_price_matches($lines, $stored)
{
    $read = function ($line) {
        return array(
            'key' => strtolower((string) erp_source_line_read((string) ($line['source_line'] ?? ''))['key']),
            'product' => (int) ($line['product_id'] ?? 0),
            'text' => mb_substr(trim((string) ($line['description'] ?? '')), 0, 255),
        );
    };

    $sent = array_map($read, $lines);
    $kept = array_map($read, $stored);
    $found = array();
    $asked = array_fill_keys(array_keys($kept), 0);
    $alike = $asked;

    foreach ($sent as $index => $line) {
        $found[$index] = ($line['key'] === '') ? array() : array_keys(array_filter($kept, function ($row) use ($line) {
            return $row['key'] === $line['key'];
        }));

        if (empty($found[$index]) && ($line['text'] !== '')) {
            $found[$index] = array_keys(array_filter($kept, function ($row) use ($line) {
                return ($row['product'] === $line['product']) && ($row['text'] === $line['text']);
            }));
        }

        foreach ($found[$index] as $at) {
            $asked[$at]++;
            $alike[$at] = max($alike[$at], count($found[$index]));
        }
    }

    // Free: no sent line stands for it, or fewer than there are such lines.
    $free = array_filter(array_keys($kept), function ($at) use ($asked, $alike) {
        return ($asked[$at] === 0) || ($asked[$at] < $alike[$at]);
    });

    foreach ($sent as $index => $line) {
        if (!empty($found[$index])) {
            continue;
        }

        $found[$index] = array_values(array_filter($free, function ($at) use ($kept, $line, $index) {
            return ($kept[$at]['product'] === $line['product']) && (($line['product'] > 0) || ($at === $index));
        }));
    }

    return $found;
}

/**
 * Sent lines with the exact price kept where unit_price came alone and says
 * the rounded price the document's line already gives; any other unit_price
 * is a new price in hundredths. So lines read from the API and sent back with
 * unit_price alone cost what they cost.
 *
 * Where a line may stand for several of the document's lines whose exact
 * prices differ and round to the same hundredth, its quantity decides, then
 * its place among them when as many are sent as there are. If neither does,
 * nothing is guessed: 'unclear' names the line. Pure.
 *
 * @param array $lines  Each: unit_price, unit_price_fine, price_alone (taken
 *                      out here), product_id, description, quantity, source_line
 * @param array $stored The document's lines, empty for a new one
 * @return array  lines, unclear (the index of a line that has to send
 *                unit_price_exact, -1 for none)
 */
function erp_line_prices_keep($lines, $stored)
{
    $lines = array_values((array) $lines);
    $stored = array_values((array) $stored);
    $alone = array();

    foreach ($lines as $index => $line) {
        if (!empty($line['price_alone'])) {
            $alone[$index] = true;
        }

        unset($lines[$index]['price_alone']);
    }

    $fine = array_filter($stored, function ($row) {
        return !empty(erp_price_fine_of($row, 'unit_price'));
    });

    if (empty($alone) || empty($fine)) {
        return array('lines' => $lines, 'unclear' => -1);
    }

    $exact = array();
    $quantity = array();

    foreach ($stored as $at => $row) {
        $exact[$at] = erp_price_exact($row, 'unit_price');
        $quantity[$at] = erp_quantity_round((float) ($row['quantity'] ?? 0));
    }

    // Of the lines it may stand for, those that read the same unit_price.
    $may = array();
    $groups = array();

    foreach (erp_line_price_matches($lines, $stored) as $index => $found) {
        $may[$index] = array_values(array_filter($found, function ($at) use ($stored, $lines, $index) {
            return (int) $stored[$at]['unit_price'] === (int) $lines[$index]['unit_price'];
        }));

        if (!empty($may[$index])) {
            $groups[implode(' ', $may[$index])][] = $index;
        }
    }

    foreach ($groups as $members) {
        $rows = $may[$members[0]];
        $chosen = array();
        $left = $rows;
        $take = function ($index, $at) use (&$chosen, &$left) {
            $chosen[$index] = $at;
            $left = array_values(array_diff($left, array($at)));
        };
        $prices = function ($of) use ($exact) {
            return count(array_unique(array_intersect_key($exact, array_flip($of))));
        };

        if ($prices($rows) === 1) {
            foreach ($members as $index) {
                $chosen[$index] = $rows[0];
            }
        } else {
            foreach ($members as $index) {
                $own = erp_price_exact($lines[$index], 'unit_price');
                $count = erp_quantity_round((float) ($lines[$index]['quantity'] ?? 0));
                $same = array_values(array_filter($rows, function ($at) use ($alone, $index, $exact, $own, $quantity, $count) {
                    return isset($alone[$index]) ? ($quantity[$at] === $count) : ($exact[$at] === $own);
                }));

                if (!empty($same) && ($prices($same) === 1)) {
                    $open = array_values(array_intersect($same, $left));
                    $take($index, $open[0] ?? $same[0]);
                }
            }

            foreach ($members as $index) {
                if (isset($chosen[$index]) || !isset($alone[$index])) {
                    continue;
                }

                if ((count($members) !== count($rows)) || empty($left)) {
                    return array('lines' => $lines, 'unclear' => $index);
                }

                $take($index, $left[0]);
            }
        }

        foreach ($chosen as $index => $at) {
            if (isset($alone[$index])) {
                $lines[$index] = erp_line_price_keys($exact[$at]) + $lines[$index];
            }
        }
    }

    return array('lines' => $lines, 'unclear' => -1);
}

/**
 * What a line erp_line_prices_keep() found unclear is refused with.
 *
 * @param string $field The line's unit_price as the refusal names it
 * @return string
 */
function erp_line_price_unclear_refusal($field)
{
    return lang(array('string' => '{var:1}: the document has several lines like this one whose exact prices differ. Send unit_price_exact.', 'vars' => $field));
}

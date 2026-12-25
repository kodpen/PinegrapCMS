<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A postal address and a full name in the order of their country. Every
 * screen, mail and print that writes an address asks pg_address_rows() (or
 * pg_address_lines(), pg_address_html()), and one that writes a full name
 * pg_person_name(): none keeps an order of its own. The countries of another
 * order stand in includes/geo/address_order.php; every other country keeps
 * the software's own writing, named in pg_address_own_writing().
 *
 * What another system reads by field (a carrier, a marketplace, an
 * e-document, an export, the API) is not written here.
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
 * The shipped data: addresses, family_first_scripts, family_first_countries.
 *
 * @return array
 */
function pg_address_order_data()
{
    static $data = null;

    if ($data === null) {
        $data = require(PG_FUNCTIONS_DIR . '/includes/geo/address_order.php');
    }

    return $data;
}

/**
 * The ISO code of a country kept as a code or, on an older order, as a name.
 *
 * @param mixed $country
 * @return string '' for none, the text itself when no country is known by it
 */
function pg_address_country_code($country)
{
    static $codes = array();

    $country = is_scalar($country) ? trim((string) $country) : '';

    if ($country === '') {
        return '';
    }

    if (!isset($codes[$country])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/sales_map.php');
        $codes[$country] = pg_sales_map_canonical_country($country, $country);
    }

    return $codes[$country];
}

/**
 * The format of a country's addresses (includes/geo/address_order.php), ''
 * when its order is the software's own. A country with two takes the one for
 * its own letters as soon as the address holds one of them. Pure.
 *
 * @param string $code ISO code
 * @param string $text the address's street, district, town and state
 * @return string
 */
function pg_address_format($code, $text)
{
    $format = pg_address_order_data()['addresses'][$code] ?? '';

    if (!is_array($format)) {
        return $format;
    }

    return pg_address_has_script($text, $format[0]) ? $format[1] : $format[2];
}

/**
 * Whether a writer with a text of its own, an accounting paper or a mail's
 * footer, takes the lines of the address's country instead: the country has
 * an order of its own. Never the United States, whose order those texts have
 * always followed.
 *
 * @param array $address address_1, address_2, district, city, state, country
 * @return bool
 */
function pg_address_order_differs(array $address)
{
    $text = '';

    foreach (array('address_1', 'address_2', 'district', 'city', 'state') as $name) {
        $text .= ' ' . (is_scalar($address[$name] ?? null) ? $address[$name] : '');
    }

    $code = pg_address_country_code($address['country'] ?? '');

    return ($code !== 'US') && (pg_address_format($code, $text) !== '');
}

/**
 * Whether a text holds a letter of one of these scripts. Pure.
 *
 * @param string $text
 * @param string $scripts PCRE script names joined by "|"
 * @return bool
 */
function pg_address_has_script($text, $scripts)
{
    return (bool) preg_match('/[\p{' . str_replace('|', '}\p{', $scripts) . '}]/u', (string) $text);
}

/**
 * The software's own writings, for a country whose order they are. A letter
 * is a field (N person, O company, A street, D district, C town, S state, Z
 * postcode, K country); a list is what stands on one line, its first entry
 * the text between.
 *
 * @param string $writing document: the customer's documents and the widgets, a
 *                        state that repeats the town left out; plain: the
 *                        same with the state; receipt: the classic pages and
 *                        the print views; slip: the packing slip;
 *                        panel: the address block; parts: each part by
 *                        itself; print: the printed order's billing address;
 *                        recipient and line: a recipient on the classic order
 *                        pages, the name above and all on one line; contact:
 *                        the contacts list
 * @return array
 */
function pg_address_own_writing($writing)
{
    $writings = array(
        'document'  => array('N', 'O', 'A', array(' ', 'Z', 'D', 'C', 'S'), 'K'),
        'plain'     => array('N', 'O', 'A', array(' ', 'Z', 'D', 'C', 'S'), 'K'),
        'receipt'   => array('N', 'O', 'A', 'D', array(' ', array(', ', 'C', 'S'), 'Z'), 'K'),
        'slip'      => array('N', 'O', 'A', array(' ', array(', ', 'D', 'C', 'S'), 'Z'), 'K'),
        'panel'     => array(array(' · ', 'N', 'O'), 'A', array(', ', 'D', 'C', array(' ', 'S', 'Z'), 'K')),
        'parts'     => array('N', 'O', 'A', 'D', 'C', 'S', 'Z', 'K'),
        'print'     => array('N', 'O', 'A', array(' / ', 'C', 'S'), 'Z', 'K'),
        'recipient' => array('N', array(', ', 'O', 'A', 'C', 'S', 'Z', 'K')),
        'line'      => array(array(', ', 'N', 'O', 'A', 'C', 'S', array(' ', 'Z', 'K'))),
        'contact'   => array(array(' ', array(', ', array(' ', 'A', 'D', 'C'), 'S'), 'Z', 'K')),
    );

    return $writings[$writing];
}

/**
 * The lines of an address in the order of its country, plain text. A part
 * nobody filled in leaves no line, comma or space; the country's name is the
 * last line. The state is printed as it is given, as a code or a name, but
 * for pg_state_in_script(); the
 * document writing leaves out one that repeats the town, and a district that
 * repeats it is left out everywhere.
 *
 * @param array  $address name (or first_name, last_name, salutation, suffix),
 *                        company, address_1, address_2, district, city,
 *                        state, zip_code, country (a code or a name),
 *                        country_label (the country as it is printed, when
 *                        that is not country itself)
 * @param string $writing pg_address_own_writing()
 * @return array rows of text, parts (field letter => its text in the line)
 */
function pg_address_rows(array $address, $writing = 'document')
{
    $part = function ($name) use ($address) {
        return is_scalar($address[$name] ?? null) ? trim((string) $address[$name]) : '';
    };
    $fields = array(
        'N' => isset($address['name']) ? $part('name')
            : pg_person_name($part('first_name'), $part('last_name'), $part('country'), $part('salutation'), $part('suffix')),
        'O' => $part('company'),
        'A' => array_values(array_filter(array($part('address_1'), $part('address_2')), 'strlen')),
        'D' => pg_order_view_district($part('district'), $part('city')),
        'C' => $part('city'),
        'S' => (($writing === 'document') && pg_order_view_same_place($part('state'), $part('city'))) ? '' : $part('state'),
        'Z' => $part('zip_code'),
        'K' => isset($address['country_label']) ? $part('country_label') : $part('country'),
    );
    $code = pg_address_country_code($part('country'));
    $rest = implode(' ', $fields['A']) . ' ' . $fields['D'] . ' ' . $fields['C'];
    $own = pg_address_order_data()['addresses'][$code] ?? '';

    // A state picked from the list is kept in the country's own letters, also
    // in an address a buyer from abroad typed in Latin ones.
    if (is_array($own)) {
        $fields['S'] = pg_state_in_script($code, $fields['S'], $rest, $own[0]);
    }

    $format = pg_address_format($code, $rest . ' ' . $fields['S']);

    if ($format !== '') {
        return pg_address_format_rows($format . '%n%K', $fields);
    }

    $rows = array();

    foreach (pg_address_own_writing($writing) as $line) {
        if ($line === 'A') {
            foreach ($fields['A'] as $street) {
                $rows[] = array('text' => $street, 'parts' => array('A' => $street));
            }

            continue;
        }

        $parts = array();
        $text = pg_address_join($line, $fields, $parts);

        if ($text !== '') {
            $rows[] = array('text' => $text, 'parts' => $parts);
        }
    }

    return $rows;
}

/**
 * One entry of a writing as text. Pure.
 *
 * @param array|string $line   pg_address_own_writing()
 * @param array        $fields letter => text, A a list of lines
 * @param array        $parts  the filled fields, letter => text
 * @param string       $between between two street lines
 * @return string
 */
function pg_address_join($line, array $fields, array &$parts, $between = ' ')
{
    if (!is_array($line)) {
        $text = is_array($fields[$line]) ? implode($between, $fields[$line]) : $fields[$line];

        if ($text !== '') {
            $parts[$line] = $text;
        }

        return $text;
    }

    $texts = array();

    foreach (array_slice($line, 1) as $entry) {
        $texts[] = pg_address_join($entry, $fields, $parts, $line[0]);
    }

    return implode($line[0], array_filter($texts, 'strlen'));
}

/**
 * The lines of a country's format. The text before a field is printed only
 * between two filled ones; a sign that opens a line ("〒") goes with the
 * field after it. Fields set side by side with nothing between them stay so
 * only in Chinese and Japanese letters. Pure.
 *
 * @param string $format %N … as in includes/geo/address_order.php, %K country
 * @param array  $fields letter => text, A a list of lines
 * @return array pg_address_rows()
 */
function pg_address_format_rows($format, array $fields)
{
    $rows = array();

    foreach (explode('%n', $format) as $line) {
        $pieces = preg_split('/%([A-Z])/', $line, -1, PREG_SPLIT_DELIM_CAPTURE);
        $row = array('text' => '', 'parts' => array());

        for ($i = 1; $i < count($pieces); $i += 2) {
            $letter = $pieces[$i];

            // A district nobody gave takes the text after it along, so the
            // town keeps the one before; any other field the text before it.
            if (($letter === 'D') && ($fields['D'] === '') && isset($pieces[$i + 2])) {
                $pieces[$i + 1] = $pieces[$i - 1];
            }

            foreach ((array) $fields[$letter] as $n => $value) {
                if ($value === '') {
                    continue;
                }

                if ($n > 0) {
                    // The second street line.
                    $rows[] = $row;
                    $row = array('text' => '', 'parts' => array());
                }

                $between = $pieces[$i - 1];

                if ($row['text'] === '') {
                    $between = (($i === 1) && ($n === 0)) ? $between : '';
                } elseif (($between === '') && !preg_match('/[\p{Han}\p{Hiragana}\p{Katakana}]\n[\p{Han}\p{Hiragana}\p{Katakana}]/u', $row['text'] . "\n" . $value)) {
                    $between = ' ';
                }

                $row['text'] .= $between . $value;
                $row['parts'][$letter] = $value;
            }
        }

        $rows[] = $row;
    }

    return array_values(array_filter($rows, function ($row) {
        return $row['text'] !== '';
    }));
}

/**
 * pg_address_rows() as a list of plain texts.
 *
 * @param array  $address pg_address_rows()
 * @param string $writing pg_address_own_writing()
 * @return string[]
 */
function pg_address_lines(array $address, $writing = 'document')
{
    return array_column(pg_address_rows($address, $writing), 'text');
}

/**
 * pg_address_rows() as HTML: each line escaped, one with right-to-left
 * letters set apart.
 *
 * @param array  $address pg_address_rows()
 * @param string $writing pg_address_own_writing()
 * @param string $between the markup between two lines
 * @return string
 */
function pg_address_html(array $address, $writing = 'document', $between = '<br />')
{
    return implode($between, array_map('pg_rtl_isolate', array_map('h', pg_address_lines($address, $writing))));
}

/**
 * The address columns of a row under their own names, for pg_address_rows():
 * the billing address of an order ("billing_"), a contact's business or home
 * address. Pure.
 *
 * @param array  $row
 * @param string $prefix
 * @return array
 */
function pg_address_of(array $row, $prefix)
{
    $address = array();

    foreach (array('salutation', 'first_name', 'last_name', 'suffix', 'company', 'address_1', 'address_2', 'district', 'city', 'state', 'zip_code', 'country') as $name) {
        $address[$name] = $row[$prefix . $name] ?? '';
    }

    return $address;
}

/**
 * Whether a person's family name stands first. The letters decide where they
 * say the language (Chinese, Japanese, Korean ...), in every country; a name
 * in the letters many languages share follows its country: Hungarian and
 * Vietnamese names do, a Japanese name in Latin letters ("Taro Yamada") does
 * not. As Unicode CLDR orders person names. Pure but for the site's country.
 *
 * @param string $name    the first and the last name
 * @param mixed  $country the person's country, a code or a name; '' for the site's
 * @return bool
 */
function pg_person_family_first($name, $country = '')
{
    $data = pg_address_order_data();

    if (pg_address_has_script($name, $data['family_first_scripts'])) {
        return true;
    }

    $code = pg_address_country_code($country);

    if (($code === '') && defined('ORGANIZATION_COUNTRY')) {
        $code = pg_address_country_code(ORGANIZATION_COUNTRY);
    }

    return isset($data['family_first_countries'][$code])
        && pg_address_has_script($name, $data['family_first_countries'][$code]);
}

/**
 * A person's full name in the order of their country, plain text.
 *
 * @param mixed $first_name
 * @param mixed $last_name
 * @param mixed $country    the country of the address or the contact the name
 *                          stands on; '' for the site's
 * @param mixed $salutation before the name
 * @param mixed $suffix     after it
 * @return string
 */
function pg_person_name($first_name, $last_name, $country = '', $salutation = '', $suffix = '')
{
    $text = function ($value) {
        return is_scalar($value) ? trim((string) $value) : '';
    };
    $first = $text($first_name);
    $last = $text($last_name);
    $names = (($first !== '') && ($last !== '') && pg_person_family_first($first . ' ' . $last, $country)) ? array($last, $first) : array($first, $last);

    return implode(' ', array_filter(array_merge(array($text($salutation)), $names, array($text($suffix))), 'strlen'));
}

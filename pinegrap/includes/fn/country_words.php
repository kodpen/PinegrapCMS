<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The words that follow the store's country: what its sales tax is called,
 * what its invoice is titled, the order of an address's place line, and the
 * sample telephone number of a design template.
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
 * The English name of a country's sales tax where it is not VAT, '' for
 * every other country and an unknown one. Canada charges GST, HST, PST or
 * QST by province, so its one name is the plain word. Pure.
 *
 * @param string $country ISO code
 * @return string
 */
function pg_country_tax_name($country)
{
    $names = array(
        'US' => 'Sales tax',
        'CA' => 'Tax',
        'AU' => 'GST',
        'IN' => 'GST',
        'NZ' => 'GST',
        'SG' => 'GST',
        'JP' => 'Consumption tax',
    );
    $country = strtoupper(trim((string) $country));

    return isset($names[$country]) ? $names[$country] : '';
}

/**
 * pg_country_tax_name() through lang(), in $language or the one lang()
 * speaks now.
 *
 * @param string $country  ISO code
 * @param string $language '' for the current one
 * @return string '' where the tax is VAT
 */
function pg_country_tax_name_text($country, $language = '')
{
    $of = ($language !== '') ? array('language' => (string) $language) : array();

    switch (pg_country_tax_name($country)) {
        case 'Sales tax':
            return lang(array('string' => 'Sales tax') + $of);
        case 'Tax':
            return lang(array('string' => 'Tax') + $of);
        case 'GST':
            return 'GST';
        case 'Consumption tax':
            return lang(array('string' => 'Consumption tax') + $of);
    }

    return '';
}

/**
 * The store's word for its tax on a page the visitor sees: the name given in
 * the accounting settings, else its country's, else VAT.
 *
 * @return string
 */
function pg_store_tax_word()
{
    $name = pg_schema_has('config', 'erp_tax_name')
        ? trim((string) db_value("SELECT erp_tax_name FROM config LIMIT 1"))
        : '';

    if ($name === '') {
        $name = pg_country_tax_name_text(pg_address_default_country());
    }

    return ($name !== '') ? $name : lang('VAT');
}

/**
 * The title of an invoice where the seller's country asks for one of its
 * own: "Tax invoice" and, for goods given back, "Adjustment note" or "Credit
 * note". '' keeps the usual title: another country, a document without tax,
 * or a seller without a tax number, who may not issue one. Pure but for
 * lang().
 *
 * @param string $country  the seller's ISO code
 * @param string $doc_type invoice | return
 * @param int    $tax      the document's tax, minor units
 * @param string $number   the seller's tax number
 * @return string
 */
function pg_country_invoice_title($country, $doc_type, $tax, $number)
{
    $country = strtoupper(trim((string) $country));

    if (!in_array($country, array('AU', 'IN', 'SG', 'ZA'), true) || ((int) $tax === 0) || (trim((string) $number) === '')) {
        return '';
    }

    if ($doc_type === 'invoice') {
        return lang('TAX INVOICE');
    }

    if ($doc_type === 'return') {
        return ($country === 'AU') ? lang('ADJUSTMENT NOTE') : lang('CREDIT NOTE');
    }

    return '';
}

/**
 * Where a country writes the postcode after the city: 'state' for "Austin,
 * TX 78701", 'city' for "London SW1A 1AA", '' for the postcode first ("34710
 * Kadıköy İstanbul", "10115 Berlin"). Pure.
 *
 * @param string $country ISO code
 * @return string
 */
function pg_country_place_order($country)
{
    $country = strtoupper(trim((string) $country));

    if (in_array($country, array('US', 'CA', 'AU', 'IN'), true)) {
        return 'state';
    }

    return in_array($country, array('GB', 'IE', 'NZ', 'SG'), true) ? 'city' : '';
}

/**
 * The place line of an address with its postcode where the country writes
 * it. Empty parts are left out. Pure.
 *
 * @param string $zip
 * @param string $district
 * @param string $city
 * @param string $state
 * @param string $country ISO code; '' for the postcode first
 * @return string
 */
function pg_country_place_line($zip, $district, $city, $state, $country)
{
    $join = function ($parts, $glue) {
        return implode($glue, array_filter(array_map('trim', array_map('strval', $parts)), 'strlen'));
    };

    switch (pg_country_place_order($country)) {
        case 'state':
            return $join(array($join(array($district, $city), ', '), $join(array($state, $zip), ' ')), ', ');
        case 'city':
            return $join(array($district, $city, $state, $zip), ' ');
    }

    return $join(array($zip, $district, $city, $state), ' ');
}

/**
 * A shipped design template in the words of the store's country: the tax row
 * says $tax_word in place of VAT, and the sample telephone numbers, written
 * with Turkey's +90, take the country's calling code. Only a whole text or
 * link of its own is changed, never a word inside a sentence. Pure.
 *
 * @param mixed  $node     the template, or a part of it
 * @param string $vat      the word the template was read with (lang('VAT'))
 * @param string $tax_word the store's word
 * @param string $code     calling code, digits; '' keeps the numbers
 * @return mixed
 */
function pg_design_template_country_words($node, $vat, $tax_word, $code)
{
    if (is_array($node)) {
        foreach ($node as $key => $value) {
            if (is_array($value) || is_string($value)) {
                $node[$key] = (is_string($value) && !in_array($key, array('text', 'href', 'value', 'placeholder'), true) && !is_int($key))
                    ? $value
                    : pg_design_template_country_words($value, $vat, $tax_word, $code);
            }
        }

        return $node;
    }

    if (!is_string($node)) {
        return $node;
    }

    if ($node === $vat) {
        return $tax_word;
    }

    if (($code !== '') && ($code !== '90')) {
        if (preg_match('/^\+90(( \d+)+)\z/', $node, $match)) {
            return '+' . $code . $match[1];
        }

        if (preg_match('/^tel:\+90(\d+)\z/', $node, $match)) {
            return 'tel:+' . $code . $match[1];
        }
    }

    return $node;
}

/**
 * pg_design_template_country_words() for this store. A store that has not
 * chosen a country, or has no database yet, keeps the template as it was read.
 *
 * @param array $tpl
 * @return array
 */
function pg_design_template_for_store($tpl)
{
    // The installer reads a template before it has a database to ask.
    if (!is_array($tpl) || !class_exists('db', false) || empty(db::$con)) {
        return $tpl;
    }

    $country = strtoupper(pg_address_default_country());

    if ($country === '') {
        return $tpl;
    }

    $codes = pg_ad_conversion_calling_codes();
    $code = isset($codes[$country]) ? explode('/', $codes[$country], 2)[0] : '';
    $vat = lang('VAT');
    $word = pg_store_tax_word();

    if (($word === $vat) && (($code === '') || ($code === '90'))) {
        return $tpl;
    }

    return pg_design_template_country_words($tpl, $vat, $word, $code);
}

/**
 * A widget layout the editor built without knowing the store, as the
 * installer hands it in: a text that is VAT, or "Tax (VAT)", becomes the
 * store's word, and the tax office box goes with its label where no order
 * asks it. Pure.
 *
 * @param mixed  $node       the layout, or a part of it
 * @param array  $vat_texts  the texts to change
 * @param string $tax_word   '' to leave them
 * @param bool   $tax_office false to take the box out
 * @return mixed
 */
function pg_design_starter_country_words($node, array $vat_texts, $tax_word, $tax_office)
{
    if (!is_array($node)) {
        return $node;
    }

    if (($tax_word !== '') && isset($node['props']['text']) && in_array($node['props']['text'], $vat_texts, true)) {
        $node['props']['text'] = $tax_word;
    }

    if (isset($node['children']) && is_array($node['children'])) {
        $children = array();

        foreach ($node['children'] as $child) {
            if ($tax_office || !pg_design_starter_is_tax_office($child)) {
                $children[] = pg_design_starter_country_words($child, $vat_texts, $tax_word, $tax_office);
            }
        }

        $node['children'] = $children;
    } elseif (!isset($node['type'])) {
        foreach ($node as $key => $child) {
            $node[$key] = pg_design_starter_country_words($child, $vat_texts, $tax_word, $tax_office);
        }
    }

    return $node;
}

/**
 * Whether a node is the column that holds the tax office's box and nothing
 * else to fill in. Pure.
 *
 * @param mixed $node
 * @return bool
 */
function pg_design_starter_is_tax_office($node)
{
    if (!is_array($node) || empty($node['children']) || !is_array($node['children'])) {
        return false;
    }

    $found = false;

    foreach ($node['children'] as $child) {
        $props = (isset($child['props']) && is_array($child['props'])) ? $child['props'] : array();
        $name = isset($props['_bindings']['eo_field']) ? (string) $props['_bindings']['eo_field'] : '';

        foreach ((isset($props['_attrs']) && is_array($props['_attrs'])) ? $props['_attrs'] : array() as $attr) {
            if (isset($attr['name'], $attr['value']) && ($attr['name'] === 'name') && ($name === '')) {
                $name = (string) $attr['value'];
            }
        }

        if (($name === 'tax_office') && empty($child['children'])) {
            $found = true;
        } elseif (($name !== '') || !empty($child['children'])) {
            return false;
        }
    }

    return $found;
}

/**
 * pg_design_starter_country_words() for this store.
 *
 * @param array $tree
 * @return array
 */
function pg_design_starter_for_store($tree)
{
    $words = pg_country_words_editor_config();

    return pg_design_starter_country_words($tree, array('VAT', 'Tax (VAT)', lang('VAT'), lang('Tax (VAT)')), $words['vat'] ? '' : $words['tax'], $words['tax_office']);
}

/**
 * The same words for the visual editor's starters (regionData.country_words).
 *
 * @return array tax: the store's word, vat: whether that word is VAT,
 *               tax_office: whether an order asks the buyer's tax office
 */
function pg_country_words_editor_config()
{
    $word = pg_store_tax_word();

    return array('tax' => $word, 'vat' => ($word === lang('VAT')), 'tax_office' => pg_vat_tax_boxes_offered(pg_address_default_country()));
}

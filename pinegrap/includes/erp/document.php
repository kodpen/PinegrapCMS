<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - the printed invoice.
 *
 * An invoice on screen and an invoice in the customer's hand are the same
 * document, so both are built from the same rows and the same money helpers.
 * The printed form is an HTML template with mustache-style placeholders that
 * the operator may edit in the panel; it is rendered to a PDF with the
 * vendored dompdf library. Nothing in here evaluates template code - the
 * renderer only substitutes and repeats.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/print_paper.php');

// What a rendered value's opening brace is written as until the template is
// done (erp_template_render()): a control character no template or value
// keeps.
if (!defined('ERP_TEMPLATE_BRACE_MASK')) {
    define('ERP_TEMPLATE_BRACE_MASK', "\x01");
}

/**
 * Render a mustache-style template against an array of data.
 *
 * Supported syntax:
 *   {{name}}            value, HTML-escaped
 *   {{{name}}}          value, raw
 *   {{#name}}...{{/name}}  a list of rows repeats the block once per row, with
 *                       the row merged over the surrounding scope; a scalar or
 *                       an associative array renders the block once when truthy
 *   {{^name}}...{{/name}}  renders the block when the value is empty or false
 *   seller.title        dotted names walk into nested arrays
 *
 * Sections nest as long as the inner and outer blocks use different names.
 * Unknown names render as an empty string. The implementation is a pair of
 * regular expressions applied recursively; no template code is executed.
 *
 * @param string $template
 * @param array  $data
 * @return string
 */
function erp_template_render($template, $data)
{
    // Values go into the page with their braces masked, and the masks are
    // undone once every pass has run: a section's output is scanned again by
    // the enclosing passes, which read a value typed as {{{account.title}}}
    // (an address from a checkout, say) as a placeholder and printed that
    // field unescaped.
    $html = str_replace(ERP_TEMPLATE_BRACE_MASK, '{', erp_template_render_pass($template, $data));
    $mirror = pg_pdf_rtl_mirror_attr($data['language'] ?? '');

    // A template the shop wrote itself keeps the places its author gave.
    if (($mirror !== '') && erp_template_is_built_in($template)) {
        $html = preg_replace('/<html\b/i', '$0' . $mirror, $html, 1);
    }

    return $html;
}

/**
 * Whether a template is one of those shipped with the software, word for word.
 *
 * @param string $template
 * @return bool
 */
function erp_template_is_built_in($template)
{
    foreach ((array) glob(PG_FUNCTIONS_DIR . '/includes/erp/templates/*.html') as $file) {
        if (trim((string) $template) === trim((string) file_get_contents($file))) {
            return true;
        }
    }

    return false;
}

/**
 * One pass of erp_template_render(): values come out with their opening
 * braces masked (ERP_TEMPLATE_BRACE_MASK), so no later pass reads them.
 *
 * @param string $template
 * @param array  $data
 * @return string
 */
function erp_template_render_pass($template, $data)
{
    $data = is_array($data) ? $data : array();

    // Sections first, so the repeated block is rendered against each row before
    // the plain placeholders of the enclosing scope are filled in.
    $template = preg_replace_callback(
        '/\{\{([#^])\s*([A-Za-z0-9_.]+)\s*\}\}(.*?)\{\{\/\s*\2\s*\}\}/s',
        function ($match) use ($data) {
            $inverted = ($match[1] === '^');
            $value = erp_template_lookup($data, $match[2]);
            $block = $match[3];

            if ($inverted) {
                return erp_template_truthy($value) ? '' : erp_template_render_pass($block, $data);
            }

            if (!erp_template_truthy($value)) {
                return '';
            }

            if (is_array($value) && erp_template_is_list($value)) {
                $output = '';
                foreach ($value as $row) {
                    $scope = is_array($row) ? array_merge($data, $row) : $data;
                    $output .= erp_template_render_pass($block, $scope);
                }
                return $output;
            }

            // A truthy scalar or an associative array: the block is shown once.
            // An associative array also becomes the inner scope, so {{title}}
            // inside {{#seller}} reads seller.title.
            $scope = is_array($value) ? array_merge($data, $value) : $data;
            return erp_template_render_pass($block, $scope);
        },
        $template
    );

    // Raw placeholders before escaped ones: {{{x}}} also matches the {{x}}
    // pattern, so the triple form has to be consumed first.
    $template = preg_replace_callback(
        '/\{\{\{\s*([A-Za-z0-9_.]+)\s*\}\}\}/',
        function ($match) use ($data) {
            return erp_template_mask(erp_template_scalar(erp_template_lookup($data, $match[1])));
        },
        $template
    );

    return preg_replace_callback(
        '/\{\{\s*([A-Za-z0-9_.]+)\s*\}\}/',
        function ($match) use ($data) {
            return erp_template_mask(h(erp_template_scalar(erp_template_lookup($data, $match[1]))));
        },
        $template
    );
}

/**
 * A value with its opening braces masked, for erp_template_render() to undo
 * once every pass has run. A mask character the value carries itself is
 * dropped, so the value cannot bring a brace of its own back.
 *
 * @param string $value
 * @return string
 */
function erp_template_mask($value)
{
    return str_replace('{', ERP_TEMPLATE_BRACE_MASK, str_replace(ERP_TEMPLATE_BRACE_MASK, '', (string) $value));
}

/**
 * Walk a dotted name into nested arrays. Returns null when any step is missing.
 */
function erp_template_lookup($data, $name)
{
    $value = $data;

    foreach (explode('.', $name) as $part) {
        if (!is_array($value) || !array_key_exists($part, $value)) {
            return null;
        }
        $value = $value[$part];
    }

    return $value;
}

/**
 * Whether a section should render: false, null, '', '0', 0 and [] do not.
 */
function erp_template_truthy($value)
{
    if (is_array($value)) {
        return !empty($value);
    }

    return !($value === null || $value === false || $value === '' || $value === '0' || $value === 0);
}

/**
 * A list is an array whose keys are 0..n-1 - the shape the rows come in.
 */
function erp_template_is_list($value)
{
    return array_keys($value) === range(0, count($value) - 1);
}

/**
 * A value as it goes into the page: arrays print nothing, booleans print 1 or
 * nothing, everything else is cast to string.
 */
function erp_template_scalar($value)
{
    if ($value === null || is_array($value)) {
        return '';
    }

    if (is_bool($value)) {
        return $value ? '1' : '';
    }

    return (string) $value;
}

/**
 * A DATE column for the page: an unset date prints nothing rather than a
 * formatted zero. While a language is held for an outsider the day is
 * written that language's way, with the month as a word where that is
 * another order than the site's (pg_paper_date()).
 *
 * @param string $value
 * @param string $type  'date' or 'date and time'
 * @return string
 */
function erp_document_date($value, $type = 'date')
{
    $value = (string) $value;

    if ($value === '' || $value === '0000-00-00' || strpos($value, '0000-00-00') === 0) {
        return '';
    }

    if (pg_tr_held_language() !== '') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/paper_date.php');
        $worded = pg_paper_date($value, $type);

        if ($worded !== '') {
            return $worded;
        }

        return (string) prepare_form_data_for_output($value, $type, false, pg_sw_default_date_format($type));
    }

    return (string) prepare_form_data_for_output($value, $type, false);
}

/**
 * The seller's logo, both as an address and as an inline data URI.
 *
 * The PDF renderer runs with remote fetching switched off, so the image has to
 * travel inside the document; the data URI is what the default template uses.
 * The setting holds either a file name from the Files screen or a full URL.
 *
 * @param string|null $setting  A logo kept from earlier; null reads the setting
 * @return array ['url' => string, 'data_uri' => string]
 */
function erp_document_logo($setting = null)
{
    $logo = array('url' => '', 'data_uri' => '');
    $setting = trim((string) (($setting !== null) ? $setting : (defined('ORGANIZATION_LOGO') ? ORGANIZATION_LOGO : '')));

    if ($setting === '') {
        return $logo;
    }

    if (function_exists('pg_resolve_config_image')) {
        $resolved = pg_resolve_config_image($setting);
        if (is_array($resolved) && !empty($resolved['url'])) {
            $logo['url'] = (string) $resolved['url'];
        }
    }

    if (preg_match('#^https?://#i', $setting)) {
        return $logo;
    }

    // The logo may have been moved to the object store: a copy is read.
    $path = defined('FILE_DIRECTORY_PATH') ? pg_file_reader_path(basename($setting)) : PG_FUNCTIONS_DIR . '/data/files/' . basename($setting);
    $types = array('png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif', 'svg' => 'image/svg+xml', 'webp' => 'image/webp');
    $extension = mb_strtolower(pathinfo($path, PATHINFO_EXTENSION));

    if (isset($types[$extension]) && is_file($path) && is_readable($path)) {
        // The PDF renderer does not read a photo's EXIF turn: a logo taken
        // with a phone goes in already upright.
        $contents = pg_image_upright_bytes($path);

        if ($contents === '') {
            $contents = @file_get_contents($path);
        }

        if ($contents !== false && $contents !== '') {
            $logo['data_uri'] = 'data:' . $types[$extension] . ';base64,' . base64_encode($contents);
        }
    }

    return $logo;
}

/**
 * The company a document was issued by, when its details changed since: what
 * a document drawn again names.
 *
 * @param int $issued  When the document was issued
 * @return array|null  Part of the template's seller; null when it is today's
 */
function erp_document_seller_kept($issued)
{
    if (pg_config_text('company_history') === '') {
        return null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/company_renamed.php');

    $company = pg_company_kept_at($issued);

    if ($company === null) {
        return null;
    }

    $logo = erp_document_logo($company['logo']);
    $seller = array('title' => $company['name'], 'vkn' => $company['tax_number'], 'logo_url' => trim($logo['url']), 'logo_data_uri' => trim($logo['data_uri'])) + $company;
    unset($seller['name'], $seller['tax_number'], $seller['logo']);

    return $seller;
}

/**
 * The company as a document names it. Every constant is guarded: a document
 * must still render on an installation that has not filled in its
 * organization settings.
 *
 * @param array|null $kept  what it was when the document was issued
 *                          (erp_document_seller_kept()), null for today's
 * @return array  The template's seller
 */
function erp_document_seller($kept = null)
{
    $constant = function ($name) {
        return defined($name) ? trim((string) constant($name)) : '';
    };

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/organization_address.php');
    $logo = erp_document_logo();

    $seller = (array) $kept + array(
        'title' => $constant('ORGANIZATION_NAME'),
        'address_1' => $constant('ORGANIZATION_ADDRESS_1'),
        'address_2' => $constant('ORGANIZATION_ADDRESS_2'),
        'city' => $constant('ORGANIZATION_CITY'),
        'state' => $constant('ORGANIZATION_STATE'),
        'zip_code' => $constant('ORGANIZATION_ZIP_CODE'),
        'country' => $constant('ORGANIZATION_COUNTRY'),
        'vkn' => $constant('ERP_SELLER_VKN'),
        'tax_office' => $constant('ERP_SELLER_TAX_OFFICE'),
        'web_address' => $constant('ERP_WEB_ADDRESS'),
        'email' => $constant('ECOMMERCE_EMAIL_ADDRESS'),
        'phone' => pg_organization_phone(),
        'logo_url' => $logo['url'],
        'logo_data_uri' => $logo['data_uri'],
    );

    $seller['phone'] = pg_organization_phone_unbroken($seller['phone']);
    $seller['locality'] = erp_seller_locality($seller);
    $seller['address_lines'] = erp_template_text_rows(erp_seller_lines($seller));

    return $seller;
}

/**
 * The seller an issued sales invoice was drawn with, when the company's
 * details changed since. The moment is the movement the issue posted on the
 * account, or the end of the invoice's own day where that is later: an
 * invoice moved to today is today's document.
 *
 * @param array $invoice  An erp_invoices row
 * @return array|null  Part of the template's seller; null when it is today's
 */
function erp_invoice_seller_kept($invoice)
{
    if (((string) $invoice['direction'] !== 'sales') || ((string) $invoice['status'] === 'draft')) {
        return null;
    }

    if (pg_config_text('company_history') === '') {
        return null;
    }

    $issued = (int) db_value("SELECT created_at FROM erp_account_transactions
        WHERE doc_type IN ('invoice', 'return') AND kind IN ('invoice', 'return') AND doc_id = '" . (int) $invoice['id'] . "' ORDER BY id LIMIT 1");

    if (($issued > 0) && ((string) $invoice['issue_date'] > date('Y-m-d', $issued))) {
        $issued = (int) strtotime($invoice['issue_date'] . ' 23:59:59');
    }

    return erp_document_seller_kept($issued);
}

/**
 * The captions the printed invoice carries, in the document's language.
 *
 * The template holds no words of its own: every heading, column title and
 * footer caption is read from here as {{label.name}}, so the built-in
 * document follows the software language and a translation change reaches
 * it without an edit. The two captions that name the base currency are
 * resolved here because a template placeholder cannot take an argument. The
 * same array feeds the placeholder reference on the settings screen.
 *
 * @return array  name => translated caption
 */
function erp_invoice_document_labels()
{
    $base_currency = erp_base_currency();

    return array(
        'invoice_no' => lang('Invoice No'),
        'invoice_date' => lang('Invoice Date'),
        'due_date' => lang('Due Date'),
        'returned_invoice' => lang('Returned Invoice'),
        'order_no' => lang('Order No'),
        'po_no' => lang('PO Number'),
        'place_of_supply' => lang('Place of Supply'),
        'hs_code' => lang('HS Code'),
        'waybill_no' => lang('Delivery Note No'),
        'order' => lang('Order'),
        'currency' => lang('Currency'),
        'exchange_rate' => lang(array('string' => 'Exchange Rate ({var:1})', 'vars' => array($base_currency))),
        'exchange_rate_date' => lang('Exchange Rate Date'),
        // The seller's number is named by the store's country, the buyer's by
        // theirs (set per document, where the account is known).
        'tax_id' => erp_tax_id_label(),
        'account_tax_id' => erp_tax_id_label(),
        'tax_office' => lang('Tax Office'),
        'bill_to' => lang('BILL TO'),
        'description' => lang('Description'),
        'product_code' => lang('Product ID / SKU'),
        'quantity' => lang('Quantity'),
        'unit_price' => lang('Unit Price'),
        'discount' => lang('Discount'),
        'taxable_amount' => lang('Taxable Amount'),
        'vat' => erp_tax_label('tax'),
        'vat_amount' => erp_tax_label('amount'),
        'total' => lang('Total'),
        'no_lines' => lang('This document has no lines.'),
        'subtotal' => lang('Subtotal'),
        // Above and below the lines grouped at the end (erp_on_behalf_paper()).
        'on_behalf' => lang('Paid on the customer\'s behalf'),
        'shipping' => lang('Shipping'),
        'surcharge' => lang('Surcharge'),
        'vat_total' => erp_tax_label('calculated'),
        'grand_total' => lang('Grand Total'),
        'grand_total_base' => lang(array('string' => 'Grand Total ({var:1} equivalent)', 'vars' => array($base_currency))),
        'tax_inclusive' => lang('Total including taxes'),
        'withholding' => lang('VAT withholding'),
        'amount_payable' => lang('Amount payable'),
        'gift_card' => lang('Settled by gift card'),
        'internet_sale' => lang('INTERNET SALE DETAILS'),
        'sale_address' => lang('Address the sale was made at'),
        'payment_method' => lang('Payment Method'),
        'payment_date' => lang('Payment Date'),
        'carrier' => lang('Carrier'),
        'carrier_tax_id' => lang('Tax ID'),
        'shipment_date' => lang('Shipment Date'),
        'note' => lang('Note'),
        'generated_at' => lang('Generated at'),
        'signed_by' => lang('Signed by'),
        // The ribbon a cancelled document carries (invoice.is_cancelled).
        'cancelled' => lang('CANCELLED'),
    );
}

/**
 * Whether a document prints its exchange rate, the day of the rate and its
 * total in the home currency: one in another currency whose rate is known.
 * A quote may be saved before any rate is recorded; it printed a rate of 0
 * and a total of 0. Pure.
 *
 * @param string $currency  The document's currency
 * @param mixed  $rate      Its stored rate, 0 when none is known
 * @param string $base      The store currency
 * @return bool
 */
function erp_document_rate_shown($currency, $rate, $base)
{
    return ((string) $currency !== (string) $base) && ((float) $rate > 0);
}

/**
 * The code (products.name, the panel's Product ID / SKU) of the products a
 * document's lines are made from, read as it is today: a line keeps the
 * product, not its code. A product deleted since has none.
 *
 * @param array $rows  Lines with product_id
 * @return array  product_id => code
 */
function erp_line_product_codes($rows)
{
    $ids = array();

    foreach ((array) $rows as $row) {
        if ((int) ($row['product_id'] ?? 0) > 0) {
            $ids[(int) $row['product_id']] = true;
        }
    }

    $codes = array();

    foreach ((count($ids) > 0) ? (array) db_items("SELECT id, name FROM products WHERE id IN (" . implode(', ', array_keys($ids)) . ")") : array() as $product) {
        $codes[(int) $product['id']] = (string) $product['name'];
    }

    return $codes;
}

/**
 * The code a line shows under its description, '' when the description
 * already says it: a product without a name is described by its code, and a
 * code may be typed into the text. A code of digits alone counts only as the
 * whole description, since a number in a name is a size or a count. Pure.
 *
 * @param mixed $code         products.name
 * @param mixed $description  The line's description
 * @return string
 */
function erp_line_code_shown($code, $description)
{
    $code = trim((string) $code);
    $description = trim((string) $description);

    if (($code === '') || (mb_strtolower($code, 'UTF-8') === mb_strtolower($description, 'UTF-8'))) {
        return '';
    }

    if (!ctype_digit($code) && (preg_match('/(?<![\p{L}\p{N}])' . preg_quote($code, '/') . '(?![\p{L}\p{N}])/u', $description) === 1)) {
        return '';
    }

    return $code;
}

/**
 * The code under a line's description on a screen, '' for none. A code is
 * read left to right in a right-to-left language too.
 *
 * @param mixed  $code
 * @param mixed  $description
 * @param string $class  Classes of the small line
 * @return string  HTML
 */
function erp_line_code_html($code, $description, $class = 'small fg-secondary text-break')
{
    $code = erp_line_code_shown($code, $description);

    return ($code === '') ? '' : '<div class="' . h($class) . '" title="' . h(lang('Product ID / SKU')) . '"><span dir="ltr">' . h($code) . '</span></div>';
}

/**
 * Whether a document prints the account as it stands instead of the copy
 * kept on the invoice. A draft does: issuing it copies the account anew, so
 * its own copy, taken at the last save, may name an address the issued
 * invoice will not. A draft whose account is gone has only the copy. Pure.
 *
 * @param array $invoice  status, account_title (the copy), live_title
 * @return bool
 */
function erp_invoice_reads_live_account($invoice)
{
    if (trim((string) ($invoice['account_title'] ?? '')) === '') {
        return true;
    }

    return ((string) ($invoice['status'] ?? '') === 'draft') && (trim((string) ($invoice['live_title'] ?? '')) !== '');
}

/**
 * Everything the printed invoice says, as one nested array for the template.
 *
 * The figures are formatted here with the same helpers the invoice screen
 * uses, so the document and the screen cannot disagree on a rounding. The
 * captions travel with the data under `label`, and `language` is the site
 * language code for the html lang attribute.
 *
 * A document that is not an invoice row - a quote (includes/erp/quotes.php)
 * - passes its own row and lines as $source, shaped like an erp_invoices row
 * with the live_* account columns and erp_invoice_items rows, and may name
 * its own title and captions, and the signature it carries (signature:
 * image_data_uri, signer_name, signed_at; a signed quote). An invoice
 * carries none, and the template's signature block prints nothing.
 *
 * @param int        $invoice_id
 * @param array|null $source  ['invoice' => row, 'items' => rows, 'title' => string, 'label' => array, 'signature' => array]
 * @return array|false  false when the invoice does not exist
 */
function erp_invoice_document_data($invoice_id, $source = null)
{
    $invoice_id = (int) $invoice_id;

    $invoice = is_array($source) ? (array) $source['invoice'] : (($invoice_id > 0)
        ? db_item("SELECT i.*,
                a.title AS live_title, a.is_person AS live_is_person,
                a.tax_number AS live_tax_number, a.tax_office AS live_tax_office,
                a.address AS live_address, a.district AS live_district,
                a.city AS live_city, a.country_code AS live_country_code,
                " . (waf_table_has_column('erp_accounts', 'state') ? 'a.state AS live_state,' : '') . "
                a.postcode AS live_postcode, a.email AS live_email, a.phone AS live_phone
            FROM erp_invoices i
            LEFT JOIN erp_accounts a ON i.account_id = a.id
            WHERE i.id = '" . $invoice_id . "' LIMIT 1")
        : null);

    if (!is_array($invoice)) {
        return false;
    }

    // An invoice drawn again after the company changed its details (a
    // cancelled one, one whose kept copy is gone) names the seller it was
    // issued by.
    $seller = erp_document_seller(is_array($source) ? null : erp_invoice_seller_kept($invoice));

    // The counterparty is the copy taken when the document was issued. An
    // invoice written before the copy existed reads the live card instead,
    // and so does a draft (erp_invoice_reads_live_account()).
    // Since 4.64 the copy carries the district and the postcode of its own,
    // which is what these templates print on their second address line; a
    // copy from before that upgrade has them empty and prints as it did.
    if (!erp_invoice_reads_live_account($invoice)) {
        $account = array(
            'title' => (string) $invoice['account_title'],
            'is_person' => ((int) $invoice['live_is_person'] === 1),
            'tax_number' => (string) $invoice['account_tax_number'],
            'tax_office' => (string) $invoice['account_tax_office'],
            'address' => (string) $invoice['account_address'],
            'district' => (string) ($invoice['account_district'] ?? ''),
            'city' => (string) $invoice['account_city'],
            'state' => (string) ($invoice['account_state'] ?? ''),
            'country' => (string) $invoice['account_country_code'],
            'postcode' => (string) ($invoice['account_postcode'] ?? ''),
            'email' => pg_privacy_shown_address($invoice['account_email']),
            'phone' => (string) $invoice['live_phone'],
        );
    } else {
        $account = array(
            'title' => (string) $invoice['live_title'],
            'is_person' => ((int) $invoice['live_is_person'] === 1),
            'tax_number' => (string) $invoice['live_tax_number'],
            'tax_office' => (string) $invoice['live_tax_office'],
            'address' => (string) $invoice['live_address'],
            'district' => (string) $invoice['live_district'],
            'city' => (string) $invoice['live_city'],
            'state' => (string) ($invoice['live_state'] ?? ''),
            'country' => (string) $invoice['live_country_code'],
            'postcode' => (string) $invoice['live_postcode'],
            'email' => pg_privacy_shown_address($invoice['live_email']),
            'phone' => (string) $invoice['live_phone'],
        );
    }

    $account['locality'] = erp_address_locality($account, $account['country']);
    $account['address_lines'] = erp_template_text_rows(erp_address_lines($account, $account['country']));

    // A seller in India names the state the goods go to and each line's HS code.
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/india_papers.php');
    $in_india = !is_array($source) && erp_seller_in_india();

    $doc_type = (string) $invoice['doc_type'];
    $is_return = ($doc_type === 'return');

    $titles = array(
        'invoice' => lang('INVOICE'),
        'return' => lang('RETURN INVOICE'),
        'proforma' => lang('PROFORMA INVOICE'),
    );

    // A seller's country may ask for a title of its own ("Tax invoice").
    if ((string) $invoice['direction'] !== 'purchase') {
        $country_title = pg_country_invoice_title(erp_account_country(''), $doc_type, (int) $invoice['tax_total'], (string) $seller['vkn']);

        if ($country_title !== '') {
            $titles[$doc_type] = $country_title;
        }

        // In India the title follows why the goods were sold without tax.
        $goods_title = $in_india ? (erp_india_invoice_titles(array($invoice_id))[$invoice_id] ?? '') : '';

        if ($goods_title !== '') {
            $titles[$doc_type] = ($goods_title === 'bill') ? lang('BILL OF SUPPLY') : lang('INVOICE-CUM-BILL OF SUPPLY');
        }
    }

    $against_number = '';
    if ($is_return && ((int) $invoice['parent_invoice_id'] > 0)) {
        $against_number = (string) db_value("SELECT full_number FROM erp_invoices WHERE id = '" . (int) $invoice['parent_invoice_id'] . "'");
    }

    $orders = is_array($source) ? array() : erp_invoice_orders_named($invoice);
    $several = (count($orders) > 1);

    // As they were issued. A typed invoice names its note in its Notes.
    $waybills = (!is_array($source) && ($doc_type === 'invoice') && $orders && ((string) $invoice['direction'] !== 'purchase')
        && function_exists('erp_waybills_for_invoice')) ? array_map('strval', array_column(erp_waybills_for_invoice($invoice_id), 'full_number')) : array();

    // The payment method is stored as a code. The label map lives with the
    // order bridge where the codes are written; when it is not there the code
    // itself is printed rather than nothing.
    $payment_method = (string) $invoice['payment_method'];
    $payment_method_label = $payment_method;
    if ($payment_method !== '' && function_exists('erp_payment_method_labels')) {
        $labels = erp_payment_method_labels();
        if (is_array($labels) && isset($labels[$payment_method])) {
            $payment_method_label = (string) $labels[$payment_method];
        }
    }

    // A document in another currency states its rate, the day it was fixed
    // and the base-currency total; a base-currency document shows none of it.
    $currency = strtoupper(trim((string) $invoice['currency']));
    $is_foreign = erp_document_rate_shown($currency, $invoice['exchange_rate'], erp_base_currency());

    $money = function ($kurus) use ($currency) {
        return erp_money_out_currency((int) $kurus, $currency);
    };

    $document = array(
        'id' => (int) $invoice['id'],
        'full_number' => (string) $invoice['full_number'],
        'issue_date' => erp_document_date($invoice['issue_date']),
        'due_date' => erp_document_date($invoice['due_date']),
        'doc_type' => $doc_type,
        'is_return' => $is_return,
        'title' => (is_array($source) && isset($source['title'])) ? (string) $source['title'] : ($titles[$doc_type] ?? $titles['invoice']),
        'status' => (string) $invoice['status'],
        'status_label' => erp_invoice_status_label((string) $invoice['status']),
        'is_cancelled' => ((string) $invoice['status'] === 'cancelled'),
        // The numbers of all its orders; has_orders is set where they are several.
        'order_number' => erp_invoice_orders_text($orders),
        'has_orders' => $several,
        // An order's invoice names the delivery notes its goods went with.
        'has_waybills' => ($waybills !== array()),
        'waybills' => erp_template_text_rows($waybills),
        // The buyer's own number for the purchase, by which its books find the invoice.
        'po_number' => implode(', ', array_unique(array_filter(array_column($orders, 'po_number'), 'strlen'))),
        // Empty but for a seller in India.
        'place_of_supply' => $in_india ? erp_india_place_of_supply($invoice, $account, $seller) : '',
        'against_number' => $against_number,
        'currency' => $currency,
        'is_foreign' => $is_foreign,
        'base_currency' => erp_base_currency(),
        'exchange_rate' => $is_foreign ? erp_fx_rate_text((float) $invoice['exchange_rate']) : '',
        'exchange_rate_date' => $is_foreign ? erp_document_date($invoice['exchange_rate_date']) : '',
        'grand_total_base' => $is_foreign ? erp_money_out((int) $invoice['grand_total_base']) : '',
        // The internet-sale box is what a Turkish e-Arşiv invoice has to
        // carry; a store outside Turkey that sells online prints none.
        'is_internet_sale' => ((int) $invoice['is_internet_sale'] === 1) && erp_turkish_features(),
        'payment_method' => $payment_method,
        'payment_method_label' => $payment_method_label,
        'payment_date' => erp_document_date($invoice['payment_date']),
        'shipment_date' => erp_document_date($invoice['shipment_date']),
        'carrier_title' => (string) $invoice['carrier_title'],
        'carrier_vkn' => (string) $invoice['carrier_vkn'],
        'web_address' => (string) $invoice['web_address'],
        'notes' => (string) ($invoice['notes'] ?? ''),
        'is_purchase' => ((string) $invoice['direction'] === 'purchase'),
        'supplier_invoice_no' => (string) ($invoice['supplier_invoice_no'] ?? ''),
        'supplier_invoice_date' => erp_document_date($invoice['supplier_invoice_date'] ?? ''),
    );

    $rows = is_array($source) ? (array) ($source['items'] ?? array()) : (array) db_items("SELECT * FROM erp_invoice_items
        WHERE invoice_id = '" . $invoice_id . "' ORDER BY line_no ASC, id ASC");

    $lines = array();
    $codes = erp_line_product_codes($rows);
    $tax2_name = (erp_tax2_name() !== '') ? erp_tax2_name() : lang('Second tax');

    foreach ($rows as $row) {
        $discount = (int) $row['discount_amount'];
        $base = (int) $row['line_total'] - $discount;
        $tax = (int) $row['tax_total'];
        // A line's tax_total holds both taxes when it carries a second one;
        // the rate column names both rates.
        $tax2_rate = (float) ($row['tax2_rate'] ?? 0);
        $tax_rate_text = erp_percent_text($row['tax_rate']) . (($tax2_rate > 0) ? (' + ' . erp_percent_text($tax2_rate)) : '');

        $withholding_code = trim((string) ($row['withholding_code'] ?? ''));

        $lines[] = array(
            'no' => (int) $row['line_no'],
            'description' => (string) $row['description'],
            // Empty when the line has no product or its description says it.
            'product_code' => erp_line_code_shown($codes[(int) ($row['product_id'] ?? 0)] ?? '', $row['description']),
            'hs_code' => ($in_india && ((string) $invoice['direction'] !== 'purchase')) ? trim((string) ($row['gtip'] ?? '')) : '',
            'withholding' => ($withholding_code !== '')
                ? lang(array('string' => 'VAT withholding {var:1}: {var:2}', 'vars' => array(
                    erp_withholding_label($withholding_code, (float) $row['withholding_rate'], false),
                    $money((int) ($row['withholding_amount'] ?? 0)))))
                : '',
            'quantity' => erp_quantity_text($row['quantity']),
            'unit' => (string) $row['unit_code'],
            // The unit as a person reads it ("kilogram" for KGM); a code the
            // list does not know is printed as it is.
            'unit_name' => function_exists('erp_waybill_unit_label') ? erp_waybill_unit_label((string) $row['unit_code']) : (string) $row['unit_code'],
            'unit_price' => erp_price_out(erp_price_exact($row, 'unit_price'), $currency),
            'discount' => ($discount > 0) ? $money($discount) : '',
            'has_discount' => ($discount > 0),
            'base' => $money($base),
            'tax_rate' => $tax_rate_text,
            'tax' => $money($tax),
            'tax2_rate' => ($tax2_rate > 0) ? erp_percent_text($tax2_rate) : '',
            'tax2' => ($tax2_rate > 0) ? $money((int) ($row['tax2_amount'] ?? 0)) : '',
            'total' => $money($base + $tax),
        ) + ($several ? array('order_id' => erp_invoice_line_order($invoice, $row)) : array());
    }

    // Lines paid on the customer's behalf are printed together at the end,
    // with a subtotal.
    $on_behalf = array();

    if (array_filter(array_column($rows, 'on_behalf'))) {
        require_once(PG_FUNCTIONS_DIR . '/includes/erp/on_behalf_paper.php');

        $grouped = erp_on_behalf_paper($lines, $rows, $money);
        $lines = $grouped['lines'];
        $on_behalf = $grouped['group'];
    }

    if ($several) {
        $lines = erp_invoice_lines_headed($lines, $orders);
    }

    // The taxes by name, where the document keeps names: a row each, and the
    // whole tax under them unless one name carries it all.
    $tax_rows = array();

    if (!is_array($source)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/erp/document_taxes.php');

        $tax_rows = erp_document_tax_rows($invoice);
    }

    $totals = array(
        'taxes' => array_map(function ($row) use ($money) {
            return array('tax_label' => $row['label'], 'tax_amount' => $money($row['amount']));
        }, (count($tax_rows) > 1) ? array_slice($tax_rows, 0, -1) : $tax_rows),
        'has_one_tax' => (count($tax_rows) === 1),
        'subtotal' => $money((int) $invoice['subtotal']),
        'discount_total' => $money((int) $invoice['discount_total']),
        'shipping_total' => $money((int) $invoice['shipping_total']),
        'surcharge_total' => $money((int) $invoice['surcharge_total']),
        'gift_card_total' => $money((int) $invoice['gift_card_total']),
        // The first tax alone; a second one, where the document carries it,
        // has its own line (tax2_total) and both are in tax_total.
        'tax_total' => $money((int) $invoice['tax_total'] - (int) ($invoice['tax2_total'] ?? 0)),
        'tax2_total' => $money((int) ($invoice['tax2_total'] ?? 0)),
        'has_tax2' => ((int) ($invoice['tax2_total'] ?? 0) !== 0),
        // With withholding the grand total is what the buyer pays the
        // seller; the document also shows the total before it comes off.
        'withholding_total' => $money((int) ($invoice['withholding_total'] ?? 0)),
        'tax_inclusive' => $money((int) $invoice['grand_total'] + (int) ($invoice['withholding_total'] ?? 0)),
        'has_withholding' => ((int) ($invoice['withholding_total'] ?? 0) !== 0),
        'grand_total' => $money((int) $invoice['grand_total']),
        'grand_total_base' => $is_foreign ? erp_money_out((int) $invoice['grand_total_base']) : '',
        'has_discount' => ((int) $invoice['discount_total'] !== 0),
        'has_shipping' => ((int) $invoice['shipping_total'] !== 0),
        'has_surcharge' => ((int) $invoice['surcharge_total'] !== 0),
        'has_gift_card' => ((int) $invoice['gift_card_total'] !== 0),
    );

    $data = array(
        'seller' => $seller,
        'account' => $account,
        'invoice' => $document,
        'lines' => $lines,
        'on_behalf' => $on_behalf,
        'lines_size' => erp_document_lines_size(array_merge($lines, array($on_behalf))),
        'totals' => $totals,
        'signature' => is_array($source) ? (array) ($source['signature'] ?? array()) : array(),
        // A line's tax amount holds both taxes on a document that carries
        // the second one, and its column is named for both.
        'label' => array_merge(erp_invoice_document_labels(), array(
            'account_tax_id' => erp_tax_id_label((string) ($account['country'] ?? '')),
            'tax2' => $tax2_name,
            'vat' => erp_line_tax_label('tax', $totals['has_tax2']),
            'vat_amount' => erp_line_tax_label('amount', $totals['has_tax2']),
        ), is_array($source) ? (array) ($source['label'] ?? array()) : array()),
        'language' => (string) lang(array('info' => '')),
        'paper' => erp_paper_size(),
        'generated_at' => erp_document_date(date('Y-m-d H:i:s'), 'date and time'),
    );

    return (!is_array($source) && erp_no_tax_charged($invoice)) ? erp_document_data_without_tax($data) : $data;
}

/**
 * The built-in invoice template, as shipped.
 */
function erp_invoice_default_template()
{
    $path = PG_FUNCTIONS_DIR . '/includes/erp/templates/invoice_default.html';
    $contents = is_file($path) ? @file_get_contents($path) : false;

    return ($contents === false) ? '' : $contents;
}

/**
 * The invoice a template preview is drawn on when none is named: the newest
 * issued sales invoice. A purchase invoice, a return, a proforma, a draft
 * (no number) or a cancelled one would preview the sales template on a
 * document it is not printed for.
 */
function erp_invoice_template_sample_query()
{
    return "SELECT id FROM erp_invoices
        WHERE direction = 'sales' AND doc_type = 'invoice' AND status NOT IN ('draft', 'cancelled')
        ORDER BY id DESC LIMIT 1";
}

/**
 * The template the invoices are printed from: the one saved in the panel when
 * there is one, otherwise the built-in file.
 */
function erp_invoice_template()
{
    $saved = db_value("SELECT erp_invoice_template FROM config LIMIT 1");

    if (is_string($saved) && trim($saved) !== '') {
        return $saved;
    }

    return erp_invoice_default_template();
}

/**
 * The invoice as a complete HTML document, in the language of its order or
 * its account (erp_mail_invoice_lang()).
 *
 * @param int         $invoice_id
 * @param string|null $template  a template to try instead of the saved one
 * @return string|false  false when the invoice does not exist
 */
function erp_invoice_html($invoice_id, $template = null)
{
    $invoice = erp_mail_invoice($invoice_id);

    if ($invoice === null) {
        return false;
    }

    return erp_mail_invoice_lang($invoice, function () use ($invoice_id, $template) {
        $data = erp_invoice_document_data($invoice_id);

        if ($data === false) {
            return false;
        }

        return erp_invoice_html_render(is_string($template) ? $template : erp_invoice_template(), $data);
    });
}

/**
 * The template filled in with the document's data. A cancelled invoice is
 * never handed out unmarked: a template that does not print label.cancelled
 * itself (one saved before the ribbon existed) gets the ribbon put in at the
 * top of the page.
 *
 * @param string $template
 * @param array  $data  erp_invoice_document_data()
 * @return string
 */
function erp_invoice_html_render($template, $data)
{
    $html = erp_template_render((string) $template, $data);

    if (!empty($data['invoice']['is_cancelled']) && (strpos((string) $template, 'label.cancelled') === false)) {
        $html = erp_document_ribbon_add($html, (string) ($data['label']['cancelled'] ?? 'CANCELLED'));
    }

    return $html;
}

/**
 * A ribbon across the top of the first page, right after the opening body
 * tag (in front of everything when the document has none). Styled inline,
 * so it needs nothing from the template's own stylesheet.
 *
 * @param string $html
 * @param string $text  The words on it, escaped here
 * @return string
 */
function erp_document_ribbon_add($html, $text)
{
    $html = (string) $html;
    $ribbon = '<div class="pg-cancelled-ribbon" style="border:2px solid #b00020;color:#b00020;text-align:center;'
        . 'font-weight:bold;font-size:16pt;letter-spacing:4px;padding:4px 0;margin:0 0 10px 0;">' . h((string) $text) . '</div>';

    if (preg_match('/<body\b[^>]*>/i', $html, $match, PREG_OFFSET_CAPTURE)) {
        $position = $match[0][1] + strlen($match[0][0]);
        return substr($html, 0, $position) . $ribbon . substr($html, $position);
    }

    return $ribbon . $html;
}

/**
 * The paper a document is laid out on (pg_paper_size()): the one of the
 * store's country. The built-in templates take it through {{paper}} in their @page rule; a template may still name its own size.
 *
 * @return string  A4 | letter
 */
function erp_paper_size()
{
    return pg_paper_size(erp_account_country(''));
}

/**
 * How small the lines of a document are printed. An amount never wraps, so
 * five columns of millions take the description's room and then run past the
 * margin of the paper. The widest amount of each column is added up. Pure.
 *
 * @param array $lines  The document's lines, their amounts as printed
 * @return string  A class of the built-in templates: '', 'small' or 'smaller'
 */
function erp_document_lines_size(array $lines)
{
    $letters = 0;

    foreach (array('unit_price', 'discount', 'base', 'tax', 'total') as $column) {
        $widest = 0;

        foreach ($lines as $line) {
            $widest = max($widest, mb_strlen((string) ($line[$column] ?? '')));
        }

        $letters += $widest;
    }

    if ($letters > 78) {
        return 'smaller';
    }

    return ($letters > 54) ? 'small' : '';
}

/**
 * Turn the rendered document into PDF bytes with the vendored dompdf.
 *
 * Remote fetching and embedded PHP are off and the renderer is rooted at the
 * software directory, so a template can only reach what the document itself
 * carries. dompdf writes font-metric caches and temporary files as it goes; it
 * would put them beside its own fonts by default, which sit inside the tree
 * the file-integrity check covers, so they are pointed at data/cache instead.
 *
 * @param string $html
 * @return string|false  false when the library is not installed
 */
function erp_invoice_pdf($html)
{
    $autoload = PG_FUNCTIONS_DIR . '/includes/dompdf/autoload.inc.php';

    if (!is_file($autoload)) {
        return false;
    }

    // The vendored autoloader checks the same include gate as the API entry.
    if (!defined('PG_API_ENTRY')) {
        define('PG_API_ENTRY', true);
    }

    require_once($autoload);

    if (!class_exists('\Dompdf\Dompdf')) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/pdf_options.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/pdf_long_table.php');

    $html = erp_invoice_pdf_prepare_html((string) $html);

    // Its rows are given to a page as it needs them; a table that does not
    // take it is drawn a second time, laid out whole at each page.
    foreach (array(true, false) as $by_page) {
        $hold = null;
        $dompdf = new \Dompdf\Dompdf(pg_pdf_options($html, $hold));
        pg_pdf_rtl_prepare($dompdf, $html);
        $rows = $by_page ? pg_pdf_long_table_prepare($dompdf) : null;
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper(erp_paper_size(), 'portrait');
        $dompdf->render();

        if (($rows === null) || !pg_pdf_long_table_failed($rows)) {
            break;
        }
    }

    return $dompdf->output();
}

/**
 * Make the document safe for dompdf's second parse.
 *
 * dompdf parses the HTML once with html5-php and then again with libxml, and
 * libxml reads HTML as ISO-8859-1 until it meets the charset declaration; once
 * it has decoded a non-ASCII byte it no longer switches. A comment or a title
 * written in Turkish above <meta charset> therefore turns every accented
 * character of the whole document into two wrong ones. Comments never reach the
 * page, so they are dropped, and the one charset declaration is put first in
 * <head>, ahead of anything an edited template may carry there.
 * An emoji is left out: the PDF would show empty boxes in its place. So would
 * it for a currency sign its font lacks: the currency's code is written there.
 *
 * @param string $html
 * @return string
 */
function erp_invoice_pdf_prepare_html($html)
{
    $html = preg_replace('/<!--.*?-->/s', '', pg_pdf_drawable_text($html));

    if (class_exists('db', false) && isset(db::$con) && db::$con) {
        $html = pg_pdf_currency_signs($html, (array) db_items("SELECT code, symbol FROM currencies"));
    }

    $html = preg_replace('/<meta\s[^>]*charset[^>]*>/i', '', $html);

    if (preg_match('/<head\b[^>]*>/i', $html, $match, PREG_OFFSET_CAPTURE)) {
        $position = $match[0][1] + strlen($match[0][0]);
        return substr($html, 0, $position) . '<meta charset="utf-8">' . substr($html, $position);
    }

    return '<meta charset="utf-8">' . $html;
}

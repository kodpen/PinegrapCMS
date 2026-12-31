<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - settings
 *
 * Behind its own right: the shape of the printed invoice is not an everyday
 * choice. For role < 3 it is the document template editor; the seller, the
 * accounting rules, the late payment fee and the e-Fatura threshold are in
 * Site Settings > Accounting. A role 3 user with the ERP settings right has
 * no Site Settings and edits those cards here too.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
$user = validate_user();
if (!validate_erp_access($user, 'settings')) {
    exit();
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/auto_receipts.php');
include_once('liveform.class.php');
$liveform = new liveform('erp_settings');

$self_url = PATH . SOFTWARE_DIRECTORY . '/erp_settings.php';

$documents = erp_settings_documents();

// A document sent as an array (?doc[]=x) counts as not given: it ended in an
// error page.
$doc = isset($_REQUEST['doc']) && is_string($_REQUEST['doc']) && isset($documents[$_REQUEST['doc']]) ? (string) $_REQUEST['doc'] : 'invoice';
$document = $documents[$doc];
$default_template = $document['default'];
$doc_url = $self_url . (($doc === 'invoice') ? '' : '?doc=' . $doc);

// Every field of the three forms is one value. One posted as an array counts
// as not given: (string) read it as "Array" and saved that as the template.
pg_request_single_values(array('rules', 'vat_net_withholding', 'vat_exemption_code', 'fiscal_year', 'erp_fiscal_year_day', 'erp_fiscal_year_month', 'late_fee', 'late_fee_rate', 'late_fee_tax_rate', 'remainder', 'erp_remainder_limit', 'efatura_threshold', 'erp_efatura_web_threshold', 'erp_efatura_general_threshold', 'stock_plan', 'stock_plan_safety_days', 'stock_plan_cover_days', 'stock_plan_dead_days', 'reset', 'template'));

// The Site Settings dialog and screens are for role < 3. For them the
// seller, the accounting rules, the late payment fee and the e-Fatura
// thresholds live only in Site Settings > Accounting, and this screen is the
// document template editor. A role 3 user with the ERP settings right has no
// Site Settings, so the cards stay here for them.
$can_site_settings = ((int) $user['role'] < 3);

// For a role 3 user the accounting rules, the late payment fee and the
// e-Fatura thresholds have a form each on this screen, saved the way the
// Accounting pane of Site Settings saves them (includes/erp/settings_cards.php).
$card_forms = array(
    'rules' => array('#erp_rules', lang('The accounting rules were saved.')),
    'fiscal_year' => array('#erp_fiscal_year', lang('The start of the fiscal year was saved.')),
    'late_fee' => array('#erp_late_fee', lang('The late payment fee terms were saved.')),
    'remainder' => array('#erp_remainder', lang('The limit for small remainders was saved.')),
    'efatura_threshold' => array('#erp_efatura_threshold', lang('The e-Fatura thresholds were saved.')),
    'stock_plan' => array('#erp_stock_plan', lang('The Stock Planning settings were saved.')),
    'auto_receipts' => array('#erp_auto_receipts_card', lang('The automatic receipt settings were saved.')),
);

pg_request_single_values(array('auto_receipts'));

foreach ($card_forms as $card => $card_form) {

    // Answered here whatever happens, so the post never reaches the template
    // form below, which would read its missing template as "reset".
    if ($_POST && ((string) ($_POST[$card] ?? '') === '1')) {

        validate_token_field();

        // A form left open from before the cards moved is not saved here:
        // the pane is the one place that writes them for this user.
        if ($can_site_settings) {
            $liveform->add_notice(lang('These settings are kept in the accounting settings now; nothing was saved here.'));
            go($self_url);
        }

        $saved = ($card === 'auto_receipts') ? erp_auto_receipts_save($_POST) : erp_settings_cards_save($_POST, array($card));

        if (!$saved['success']) {
            $liveform->mark_error($saved['field'], h($saved['error']));
        } else {
            $liveform->add_notice($card_form[1]);
        }

        go($self_url . $card_form[0]);
    }
}

if ($_POST) {

    validate_token_field();

    // Line endings are normalised so a template pasted from Windows compares
    // equal to the built-in file. A template that matches the built-in one, or
    // that is empty, is stored as NULL: "use the built-in" is the absence of a
    // saved template, so a later upgrade of the file reaches that installation.
    $template = isset($_POST['reset']) ? '' : str_replace("\r\n", "\n", (string) ($_POST['template'] ?? ''));

    // The stored value before this save: NULL means the built-in template.
    $stored_template = db_value("SELECT " . $document['column'] . " FROM config LIMIT 1");

    if (trim($template) === '' || $template === str_replace("\r\n", "\n", $default_template)) {
        db("UPDATE config SET " . $document['column'] . " = NULL");
        $liveform->add_notice(isset($_POST['reset'])
            ? lang(array('string' => 'The built-in template is back in use for: {var:1}.', 'vars' => $document['label']))
            : lang(array('string' => 'The template has been saved: {var:1}.', 'vars' => $document['label'])));

        // Only Reset to Default is logged as a reset. A Save that leaves the
        // built-in template in use changed something only when it replaced a
        // saved template.
        if (isset($_POST['reset'])) {
            log_activity($document['log_reset'], $_SESSION['sessionusername']);
        } elseif ($stored_template !== null && $stored_template !== '') {
            log_activity($document['log_changed'], $_SESSION['sessionusername']);
        }
    } else {
        db("UPDATE config SET " . $document['column'] . " = '" . escape($template) . "'");
        $liveform->add_notice(lang(array('string' => 'The template has been saved: {var:1}.', 'vars' => $document['label'])));
        log_activity($document['log_changed'], $_SESSION['sessionusername']);
    }

    go($doc_url);
}

/**
 * The names a template may use, read off a real document's data: every
 * nested key as a dotted path, with the value that document carries as its
 * description. A list shows its block and the names inside it. A sample says
 * more than a hand-written note would, and it cannot go stale.
 *
 * @param array  $data
 * @param string $prefix
 * @return array  name => description
 */
function erp_settings_placeholders_from_data($data, $prefix = '')
{
    $out = array();

    foreach ((array) $data as $key => $value) {
        $name = ($prefix === '') ? (string) $key : $prefix . '.' . $key;

        if (is_array($value)) {
            $is_list = (array_keys($value) === range(0, count($value) - 1));

            if ($is_list) {
                $out[$name] = lang(array('string' => 'A list; repeat a block with {{#{var:1}}} ... {{/{var:1}}}', 'vars' => $name));

                if (!empty($value) && is_array($value[0])) {
                    foreach (erp_settings_placeholders_from_data($value[0], '') as $inner => $description) {
                        $out[$name . ' › ' . $inner] = $description;
                    }
                }
            } else {
                $out = $out + erp_settings_placeholders_from_data($value, $name);
            }

            continue;
        }

        if (is_bool($value)) {
            $out[$name] = $value ? lang('True') : lang('Empty');
        } else {
            $text = trim(preg_replace('/\s+/', ' ', strip_tags((string) $value)));
            $out[$name] = ($text === '') ? lang('Empty') : mb_substr($text, 0, 60);
        }
    }

    return $out;
}

// Where the seller's details are kept, named as plain text on the role 3
// user's Seller Information card: that user has no Site Settings to link to.
$organization_place = lang('Site Settings') . ' &rsaquo; ' . lang('General') . ' &rsaquo; ' . lang('Organization');
$settings_place = lang('Site Settings') . ' &rsaquo; ' . lang('Accounting') . ' &rsaquo; ' . lang('Documents');
$edoc_place = lang('Site Settings') . ' &rsaquo; ' . lang('Accounting') . ' &rsaquo; ' . lang('E-Invoice');

// The names a template may use, grouped the way the data is nested. Kept next
// to the editor because a placeholder nobody can find is a placeholder nobody
// uses.
$placeholders = array(
    lang('Seller') => array(
        'seller.title' => lang('Organization Name'),
        'seller.address_1' => lang('Address') . ' 1',
        'seller.address_2' => lang('Address') . ' 2',
        'seller.city' => lang('City'),
        'seller.state' => lang('State'),
        'seller.zip_code' => lang('Zip Code'),
        'seller.country' => lang('Country'),
        'seller.locality' => lang('Place line in the country\'s order: postcode, city, state, country'),
        'seller.address_lines' => lang('The whole address in the country\'s order, a list of lines; print each one with {{text}}'),
        'seller.vkn' => (erp_account_country('') === 'TR') ? lang('Seller VKN / TCKN') : lang('Seller tax number'),
        'seller.tax_office' => lang('Seller Tax Office'),
        'seller.web_address' => lang('Address the sale was made at'),
        'seller.email' => lang('Email'),
        'seller.phone' => lang('Organization Phone'),
        'seller.logo_url' => lang('Logo address'),
        'seller.logo_data_uri' => lang('Logo embedded in the document, for the img src'),
    ),
    lang('Account') => array(
        'account.title' => lang('Title'),
        'account.is_person' => lang('True for an individual, empty for a company'),
        'account.tax_number' => erp_tax_id_label(),
        'account.tax_office' => lang('Tax Office'),
        'account.address' => lang('Address'),
        'account.district' => lang('District'),
        'account.city' => lang('City'),
        'account.state' => lang('State / Province'),
        'account.country' => lang('Country'),
        'account.postcode' => lang('Postcode'),
        'account.locality' => lang('Place line in the country\'s order: postcode, city, state, country'),
        'account.address_lines' => lang('The whole address in the country\'s order, a list of lines; print each one with {{text}}'),
        'account.email' => lang('Email'),
        'account.phone' => lang('Phone'),
    ),
    lang('Invoice') => array(
        'invoice.full_number' => lang('Document Number'),
        'invoice.title' => lang('Document title: invoice, return invoice or proforma'),
        'invoice.issue_date' => lang('Date'),
        'invoice.due_date' => lang('Due Date'),
        'invoice.is_return' => lang('True for a return invoice'),
        'invoice.status_label' => lang('Status'),
        'invoice.order_number' => lang('Order Number'),
        'invoice.has_orders' => lang('True for an invoice of several orders; invoice.order_number then holds all their numbers'),
        'invoice.against_number' => lang('Against Invoice'),
        'invoice.currency' => lang('Currency'),
        'invoice.is_foreign' => lang('True when the document is not in the base currency'),
        'invoice.base_currency' => lang('Base currency code'),
        'invoice.exchange_rate' => lang('Exchange rate, empty for a base-currency document'),
        'invoice.exchange_rate_date' => lang('Exchange rate date'),
        'invoice.grand_total_base' => lang('Total in the base currency, empty for a base-currency document'),
        'invoice.is_internet_sale' => lang('True when the sale was made over the internet'),
        'invoice.payment_method_label' => lang('Payment Method'),
        'invoice.payment_date' => lang('Payment Date'),
        'invoice.shipment_date' => lang('Shipment Date'),
        'invoice.carrier_title' => lang('Carrier'),
        'invoice.carrier_vkn' => (erp_account_country('') === 'TR') ? lang('Carrier VKN') : lang('Carrier tax number'),
        'invoice.web_address' => lang('Address the sale was made at'),
        'invoice.notes' => lang('Notes'),
        'invoice.is_purchase' => lang('True for a purchase invoice'),
        'invoice.supplier_invoice_no' => lang('Supplier Invoice Number'),
        'invoice.supplier_invoice_date' => lang('Supplier Invoice Date'),
        'invoice.place_of_supply' => lang('Place of supply, for a seller in India'),
        'invoice.no_tax_charged' => lang('True for an invoice of a shop that charges no tax; the tax placeholders are then empty'),
    ),
    lang('Lines') => array(
        'lines' => lang('The lines of the document; repeat a block with {{#lines}} ... {{/lines}}'),
        'no' => lang('Line number'),
        'description' => lang('Description'),
        'product_code' => lang('Product ID / SKU'),
        'hs_code' => lang('HS code, for a seller in India'),
        'quantity' => lang('Quantity'),
        'unit' => lang('Unit code'),
        'unit_name' => lang('Unit name, as in kilogram'),
        'unit_price' => lang('Unit price'),
        'discount' => lang('Discount'),
        'has_discount' => lang('True when the line carries a discount'),
        'base' => lang('Taxable Amount'),
        'tax_rate' => lang('Rate'),
        'tax' => erp_tax_label('tax'),
        'total' => lang('Total'),
        'is_on_behalf' => lang('True for a line paid on the customer\'s behalf; these lines come last'),
        'on_behalf_first' => lang('True on the first line paid on the customer\'s behalf; print their heading above it'),
        'on_behalf_last' => lang('True on the last line paid on the customer\'s behalf; print their subtotal below it'),
        'keep_next' => lang('True where the page must not end after the line'),
        'order_heading' => lang('Number and day of the order, on the first line of each order of an invoice of several orders; print it above the line'),
    ),
    lang('Paid on the customer\'s behalf') => array(
        'on_behalf' => lang('Set when the document has lines paid on the customer\'s behalf, empty otherwise; show a block with {{#on_behalf}} ... {{/on_behalf}}'),
        'on_behalf.count' => lang('Number of these lines'),
        'on_behalf.base' => lang('Subtotal of these lines before tax, already inside the totals'),
        'on_behalf.tax' => lang('Tax of these lines, already inside the totals'),
        'on_behalf.total' => lang('Total of these lines with their tax, already inside the totals'),
    ),
    lang('Totals') => array(
        'totals.subtotal' => lang('Subtotal'),
        'totals.discount_total' => lang('Discount'),
        'totals.shipping_total' => lang('Shipping'),
        'totals.surcharge_total' => lang('Surcharge'),
        'totals.gift_card_total' => lang('Settled by gift card'),
        'totals.tax_total' => erp_tax_label('tax'),
        'totals.grand_total' => lang('Total'),
        'totals.grand_total_base' => lang('Total in the base currency, empty for a base-currency document'),
        'totals.has_discount' => lang('True when there is a discount'),
        'totals.has_shipping' => lang('True when shipping was charged'),
        'totals.has_surcharge' => lang('True when a surcharge was added'),
        'totals.has_gift_card' => lang('True when a gift card was used'),
        'generated_at' => lang('The moment the document was generated'),
        'language' => lang('The language code of the site, for the html lang attribute'),
        'paper' => lang('Paper size for the @page rule: letter in the US, Canada and much of Latin America, A4 elsewhere'),
    ),
    lang('Signature') => array(
        'signature' => lang('Set on a quote the customer signed, empty otherwise; show a block with {{#signature}} ... {{/signature}}'),
        'signature.image_data_uri' => lang('The signature embedded in the document, for the img src'),
        'signature.signer_name' => lang('Name of the person signing'),
        'signature.signed_at' => lang('The moment it was signed'),
    ),
);

// The captions the built-in template prints, in the site language. They are
// listed by what they print, since the caption is its own description.
$placeholders[lang('Labels')] = array();
foreach (erp_invoice_document_labels() as $name => $caption) {
    $placeholders[lang('Labels')]['label.' . $name] = $caption;
}

// The other two documents describe themselves from the latest one on file;
// with none yet, the built-in labels are all there is to list.
if ($doc === 'waybill') {
    $sample_id = (int) db_value("SELECT id FROM erp_waybills WHERE status <> 'draft' ORDER BY id DESC LIMIT 1");
    $sample = ($sample_id > 0) ? erp_waybill_document_data($sample_id) : false;
    $placeholders = array(
        lang('Delivery Note') => is_array($sample)
            ? erp_settings_placeholders_from_data($sample)
            : array('waybill.full_number' => lang('Issue a delivery note first; its fields will be listed here with their values.')),
    );
} elseif ($doc === 'reconciliation') {
    $sample_account = (int) db_value("SELECT account_id FROM erp_account_transactions ORDER BY id DESC LIMIT 1");
    $sample = ($sample_account > 0) ? erp_reconciliation_data($sample_account, erp_reconciliation_options(array())) : false;
    $placeholders = array(
        lang('Reconciliation Letter') => is_array($sample)
            ? erp_settings_placeholders_from_data($sample)
            : array('account.title' => lang('Record a movement on an account first; the letter fields will be listed here with their values.')),
    );
}

$output_placeholders = '';

foreach ($placeholders as $group => $names) {
    $output_placeholders .= '
                                <div class="col-12 md:col-6 xl:col-4 mb-5">
                                    <div class="pg-group-label mb-3">' . h($group) . '</div>
                                    <dl class="row small mb-0">';

    foreach ($names as $name => $description) {
        $output_placeholders .= '
                                        <dt class="col-12 font-monospace fw-normal text-break">{{' . h($name) . '}}</dt>
                                        <dd class="col-12 fg-secondary mb-3">' . h($description) . '</dd>';
    }

    $output_placeholders .= '
                                    </dl>
                                </div>';
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/organization_address.php');
$output_cards = '';
$output_seller = '';
$output_seller_title = '';
$output_fiscal_year = '';
$output_late_fee = '';
$output_remainder = '';
$output_efatura_threshold = '';
$output_stock_plan = '';
$stock_plan_fields = $can_site_settings ? '' : erp_settings_stock_plan_fields();

if ($stock_plan_fields !== '') {
    $output_stock_plan = '
            <form action="erp_settings.php" method="post" id="erp_stock_plan" class="card my-7">
                ' . get_token_field() . '
                <input type="hidden" name="stock_plan" value="1">
                <h2 class="card-header bg-reset border-0 pg-title-section">' . lang('Stock Planning') . '</h2>
                <div class="card-body">
                    ' . $stock_plan_fields . '
                    <div class="mt-5"><button type="submit" class="pg-button pg-button-fill"><i class="bi bi-check2" aria-hidden="true"></i>' . lang('Save') . '</button></div>
                </div>
            </form>';
}

$output_auto_receipts = $can_site_settings ? '' : erp_auto_receipts_card();

if (!$can_site_settings && erp_fiscal_year_ready()) {
    $output_fiscal_year = '
            <form action="erp_settings.php" method="post" id="erp_fiscal_year" class="card my-7">
                ' . get_token_field() . '
                <input type="hidden" name="fiscal_year" value="1">
                <h2 class="card-header bg-reset border-0 pg-title-section">' . lang('Fiscal year') . '</h2>
                <div class="card-body">
                    ' . erp_settings_fiscal_year_fields() . '
                    <div class="mt-5"><button type="submit" class="pg-button pg-button-fill"><i class="bi bi-check2" aria-hidden="true"></i>' . lang('Save') . '</button></div>
                </div>
            </form>';
}

if (!$can_site_settings && erp_late_fee_ready()) {
    $output_late_fee = '
            <form action="erp_settings.php" method="post" id="erp_late_fee" class="card my-7">
                ' . get_token_field() . '
                <input type="hidden" name="late_fee" value="1">
                <h2 class="card-header bg-reset border-0 pg-title-section">' . lang('Late payment fee') . '</h2>
                <div class="card-body">
                    ' . erp_settings_late_fee_fields() . '
                    <div class="mt-5"><button type="submit" class="pg-button pg-button-fill"><i class="bi bi-check2" aria-hidden="true"></i>' . lang('Save') . '</button></div>
                </div>
            </form>';
}

if (!$can_site_settings && erp_remainder_ready()) {
    $output_remainder = '
            <form action="erp_settings.php" method="post" id="erp_remainder" class="card my-7">
                ' . get_token_field() . '
                <input type="hidden" name="remainder" value="1">
                <h2 class="card-header bg-reset border-0 pg-title-section">' . lang('Small remainders') . '</h2>
                <div class="card-body">
                    ' . erp_settings_remainder_fields() . '
                    <div class="mt-5"><button type="submit" class="pg-button pg-button-fill"><i class="bi bi-check2" aria-hidden="true"></i>' . lang('Save') . '</button></div>
                </div>
            </form>';
}

if (!$can_site_settings && erp_settings_efatura_threshold_shown()) {
    $output_efatura_threshold = '
            <form action="erp_settings.php" method="post" id="erp_efatura_threshold" class="card my-7">
                ' . get_token_field() . '
                <input type="hidden" name="efatura_threshold" value="1">
                <h2 class="card-header bg-reset border-0 pg-title-section">' . lang('e-Fatura threshold') . '</h2>
                <div class="card-body">
                    ' . erp_settings_efatura_threshold_fields() . '
                    <div class="mt-5"><button type="submit" class="pg-button pg-button-fill"><i class="bi bi-check2" aria-hidden="true"></i>' . lang('Save') . '</button></div>
                </div>
            </form>';
}

if ($can_site_settings) {

    // One line instead of the cards: they are edited in the Accounting pane.
    // It is read in the status column.
    $output_seller_title = lang('Accounting');
    $output_seller = erp_settings_phone_html(pg_organization_phone(), 'screen') . '
                        <p class="small mb-0">' . lang('The seller, the accounting rules, the late payment fee and the e-Fatura threshold are in the accounting settings.') . '
                            <a href="' . h(pg_settings_link('accounting')) . '">' . lang('Site Settings') . ' &rsaquo; ' . lang('Accounting') . '</a></p>';
} else {
    // Read in the status column: where the seller printed on the documents
    // is set. Only the rules card stays in the form column.
    $output_seller_title = lang('Seller Information');
    $output_seller = '
                        <p class="small mb-3">' . lang('The seller title, address, logo, tax number and tax office printed on the invoice are on the Organization card.') . '
                            ' . $organization_place . '</p>' . erp_settings_phone_html(pg_organization_phone(), 'screen_only') . '
                        <p class="small mb-3">' . lang('The address the sale was made at is on the Documents row of the accounting settings.') . '
                            ' . $settings_place . '</p>
                        <p class="small mb-0">' . lang('The e-document provider (Paraşüt, Logo İşbaşı) is picked on the E-Invoice card of the accounting settings; its credentials are on its page of Connections.') . '
                            ' . $edoc_place . '</p>';

    $output_cards = '
            <form action="erp_settings.php" method="post" id="erp_rules" class="card my-7">
                ' . get_token_field() . '
                <input type="hidden" name="rules" value="1">
                <h2 class="card-header bg-reset border-0 pg-title-section">' . lang('Accounting rules') . '</h2>
                <div class="card-body">
                    <p class="fg-secondary">' . lang('Choices your accountant settles for the store; until then the ERP works as it always has.') . '</p>
                    ' . erp_settings_rules_fields() . '
                    ' . (erp_settings_rules_editable() ? '<div class="mt-5"><button type="submit" class="pg-button pg-button-fill"><i class="bi bi-check2" aria-hidden="true"></i>' . lang('Save') . '</button></div>' : '') . '
                </div>
            </form>';
}

// The cards' "How does this work?" drawers: each card keeps one line, the
// whole text stands here (includes/erp/settings_cards.php). Only a role-3
// user sees the cards; the others edit them in the Accounting pane.
$output_guides = '';

if (!$can_site_settings) {
    foreach (erp_settings_cards_guide() as $guide_card => $guide_entries) {
        $guide_face = pg_accounting_fold_face($guide_card);
        $output_guides .= pg_accounting_guide_drawer($guide_card, (string) ($guide_face['name'] ?? ''), pg_accounting_guide_body($guide_entries));
    }

    if ($output_auto_receipts !== '') {
        $output_guides .= pg_accounting_guide_drawer('auto-receipts', lang('Automatic receipts'), pg_accounting_guide_body(erp_auto_receipts_guide()));
    }
}

// Read in the status column: each document, whether it prints a saved
// template or the built-in one, the one being edited marked.
$output_document_states = '';
foreach ($documents as $key => $item) {
    $saved = (str_replace("\r\n", "\n", (string) $item['current']) !== str_replace("\r\n", "\n", (string) $item['default']));
    $output_document_states .= '
                            <li class="list-group-item d-flex flex-wrap align-items-center justify-content-between gap-3' . (($key === $doc) ? ' fw-bold" aria-current="page' : '') . '">
                                <a href="' . h($self_url . (($key === 'invoice') ? '' : '?doc=' . $key)) . '">' . h($item['label']) . '</a>
                                <span class="pg-pill' . ($saved ? ' pg-tone-blue' : '') . '">' . ($saved ? lang('Saved template') : lang('Built-in template')) . '</span>
                            </li>';
}

$output_document_pills = '';
foreach ($documents as $key => $item) {
    $output_document_pills .= '
                            <li class="nav-item"><a class="nav-link py-1 px-3' . (($key === $doc) ? ' active" aria-current="page' : '') . '" href="' . h($self_url . (($key === 'invoice') ? '' : '?doc=' . $key)) . '">' . h($item['label']) . '</a></li>';
}

// The template's actions. On Document Templates the template is the whole
// screen, so they form the screen toolbar under the heading and reach the
// form through form="erp_template". On ERP Settings the template card is one
// of several cards, each with its own Save, so they stay inside that card.
$template_toolbar = $can_site_settings;
$template_secondary = $template_toolbar ? 'pg-button pg-button-ghost' : 'pg-button pg-button-quiet';
$template_buttons = array(
    'primary' => '<button type="submit" form="erp_template" name="submit" value="Save" class="pg-button pg-button-fill"><i class="bi bi-check2" aria-hidden="true"></i><span class="pg-btn-label">' . lang('Save') . '</span></button>',
    'secondary' => array(
        '<button type="submit" form="erp_template" class="' . $template_secondary . '" formaction="' . h($document['preview']) . '" formmethod="post" formtarget="_blank"><i class="bi bi-eye" aria-hidden="true"></i>' . lang('Preview') . '</button>',
        '<button type="button" class="' . $template_secondary . '" data-bs-toggle="collapse" data-bs-target="#placeholder_reference" aria-expanded="false" aria-controls="placeholder_reference"><i class="bi bi-braces" aria-hidden="true"></i>' . lang('Placeholder Reference') . '</button>',
        '<button type="submit" form="erp_template" name="reset" value="1" class="' . $template_secondary . '" onclick="return confirm(' . h(json_encode(lang('The saved template will be replaced by the built-in one. Continue?'))) . ');"><i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i>' . lang('Reset to Default') . '</button>',
    ),
);

$output_screen_toolbar = $template_toolbar ? pg_screen_toolbar($template_buttons) : '';
$output_card_buttons = $template_toolbar ? '' : '
                        <div class="d-flex flex-wrap gap-3 mb-5">' . $template_buttons['primary'] . implode('', $template_buttons['secondary']) . '</div>';

// Form column and sticky status column, but no save bar column: each card
// is its own form with its own Save, and the template's Save sits in the
// screen toolbar (role < 3) or in its card.
echo pg_page_shell(array(
    'title'               => $can_site_settings ? lang('Document Templates') : lang('ERP Settings'),
    'extra classes'       => 'erp erp_settings pg-measure-edit',
    'icon'                => 'erp',
    'heading'             => $can_site_settings ? lang('Document Templates') : lang('ERP Settings'),
    'heading_description' => $can_site_settings
        ? lang('How the printed invoice, delivery note and reconciliation letter look.')
        : lang('Where the seller is named, the accounting rules, the late payment fee and how the printed documents look.'),
    'cancel'              => false,
)) . '
<main id="content" class="container-fluid">
    ' . $output_screen_toolbar . '
    ' . $liveform->output_errors() . '
    ' . $liveform->get_warnings() . '
    ' . $liveform->output_notices() . '
    ' . erp_pdf_letters_settings_notice() . '
    <div class="row">
        <div class="col-12 lg:col-8 2xl:col-9 order-1">
' . $output_cards . '
' . $output_fiscal_year . '
' . $output_late_fee . '
' . $output_remainder . '
' . $output_efatura_threshold . '
' . $output_stock_plan . '

' . $output_auto_receipts . '

            <form name="form" id="erp_template" action="erp_settings.php" method="post" class="card my-7">
                ' . get_token_field() . '
                <input type="hidden" name="doc" value="' . h($doc) . '">
                <div class="card-header bg-reset border-0 d-flex flex-wrap align-items-center justify-content-between gap-3">
                    <span class="pg-title-section mb-0">' . h($document['label']) . '</span>
                    <ul class="nav nav-pills nav-sm mb-0">' . $output_document_pills . '
                    </ul>
                </div>
                <div class="card-body">' . $output_card_buttons . '

                    <div class="collapse mb-5" id="placeholder_reference">
                        <div class="border rounded-4 p-5">
                            <p class="pg-text-2">' . lang('Write a name in double braces to print it: {{seller.title}}. Triple braces print it without escaping. A block between {{#name}} and {{/name}} is shown when the value is set, and repeated for every line when the value is a list; a block between {{^name}} and {{/name}} is shown when it is empty.') . '</p>
                            <div class="row">' . $output_placeholders . '
                            </div>
                        </div>
                    </div>

                    <textarea class="form-control font-monospace" name="template" id="template" rows="28" spellcheck="false" aria-label="' . h($document['label']) . '">' . h($document['current']) . '</textarea>
                    <div class="form-text">' . lang('The HTML the PDF document is rendered from. Saving it unchanged, or empty, keeps the built-in template.') . '</div>
                </div>
            </form>
        </div>
        <div class="col-12 lg:col-4 2xl:col-3 order-2">
            <div class="position-sticky" style="top:3.3rem;">
                <div class="card my-7">
                    <h2 class="card-header bg-reset border-0 pg-title-section">' . h(lang('Document Templates')) . '</h2>
                    <div class="card-body pt-0">
                        <ul class="list-group small mb-0">' . $output_document_states . '
                        </ul>
                    </div>
                </div>
                <div class="card my-7">
                    <h2 class="card-header bg-reset border-0 pg-title-section">' . h($output_seller_title) . '</h2>
                    <div class="card-body pt-0">' . $output_seller . '
                    </div>
                </div>
            </div>
        </div>
    </div>
</main>' . $output_guides . output_footer();

$liveform->remove_form();

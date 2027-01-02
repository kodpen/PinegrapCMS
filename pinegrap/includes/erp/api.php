<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - what the module adds to the external API.
 *
 * This file is the module's whole contact surface with the API: the routes,
 * the events, the objects and the permissions live here, in the module's own
 * folder, so that adding an ERP endpoint never means editing
 * includes/api/schema.php, scopes.php, openapi.php or outbound/webhooks.php.
 * The API merges the four functions below into its own lists (see
 * includes/api/modules.php) and only while ERP_ENABLED is on: a switched-off
 * module has no endpoints, no events and no permission to hand out.
 *
 * The handlers and the presenters are in api_resources.php next to this file,
 * the ones that write invoices and quotes in api_documents.php, the ones that
 * write delivery notes, stock counts and minimums in api_stock.php, the makes'
 * in api_makes.php, transfers and cheques in api_cash.php, the profit, cash flow, cash forecast, late
 * payment fee and dashboard figures (and the fee's invoice draft) in
 * api_reports.php, the purchase orders' in api_purchase_orders.php and the
 * sales quote templates' in api_quote_templates.php; this one stays a table,
 * the way schema.php is a table.
 *
 * Two permissions, mirroring the panel: 'erp' is the ledger - accounts,
 * invoices, delivery notes, expenses, quotes, stock and the reports - and
 * 'erp_cash' is the money - receipts, payments, the tills and the cheques and
 * notes - because in the panel the till is a separate right and an
 * application must not hold more than its owner could delegate. An
 * expense is recorded with the first; paying it, or cancelling one that was
 * paid, moves a till and needs the second as well.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL') && !defined('PG_INIT_LOADED')) {
    exit;
}

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The module's own helpers: the API entry does not load them for us.
require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/api_resources.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/api_account_prices.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/api_documents.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/api_stock.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/api_stock_plan.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/api_makes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/api_cash.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/api_allocations.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/api_reports.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/api_order_profit.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/api_purchase_orders.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/api_quote_templates.php');

/**
 * The permission rows on the Application Access screen.
 *
 * @return array
 */
function erp_scope_groups()
{
    return array(
        'erp' => array(
            'label' => lang('ERP'),
            'description' => lang('Accounts, invoices, delivery notes and expenses'),
            'icon' => 'bi-journal-text',
            'read' => 'erp:read',
            'write' => 'erp:write',
        ),
        'erp_cash' => array(
            'label' => lang('ERP cash'),
            'description' => lang('Receipts, payments and the tills'),
            'icon' => 'bi-cash-coin',
            'read' => 'erp_cash:read',
            'write' => 'erp_cash:write',
        ),
    );
}

/**
 * Which of the module's scopes an application owner may delegate.
 *
 * The API caps every application at what its owner holds today
 * (api_owner_scopes()); this answers for the module's own scopes, from the
 * owner row the API loaded. The till is a separate right in the panel, so a
 * key cannot hold the cash scopes unless its owner does. Called by the API
 * once it consults modules for the ceiling; until then it is simply not
 * called.
 *
 * @param array $owner  role, manage_erp, manage_erp_cash, manage_erp_readonly
 * @return array  Scope strings
 */
function erp_owner_scopes($owner)
{
    $role = (int) ($owner['role'] ?? 9);
    $scopes = array();

    if (($role < 3) || !empty($owner['manage_erp'])) {
        // The read-only right (the accountant's) delegates reading only.
        $writes = ($role < 3) || empty($owner['manage_erp_readonly']);

        $scopes[] = 'erp:read';

        if ($writes) {
            $scopes[] = 'erp:write';
        }

        if (($role < 3) || !empty($owner['manage_erp_cash'])) {
            $scopes[] = 'erp_cash:read';

            if ($writes) {
                $scopes[] = 'erp_cash:write';
            }
        }
    }

    return $scopes;
}

/**
 * The events an application may subscribe to. Queued from the module's own
 * functions through erp_event() (includes/erp/events.php), so every screen
 * and every endpoint that does the thing announces it.
 *
 * @return array
 */
function erp_webhook_events()
{
    return array(
        'erp.account.created' => 'An ERP account (customer or supplier card) was opened',
        'erp.invoice.created' => 'An ERP invoice or return invoice was issued',
        'erp.invoice.paid' => 'An ERP invoice was paid in full',
        'erp.invoice.cancelled' => 'An ERP invoice was cancelled',
        'erp.invoice.edoc_changed' => 'An ERP invoice\'s e-document status changed (sent to the provider, accepted or rejected by GİB)',
        'erp.invoice.overdue' => 'An ERP sales invoice was listed as overdue for the first time by the overdue reminders (only while they are switched on). Also carries days_overdue',
        'erp.edoc.received' => 'An incoming e-document was read from the e-document provider for the first time and kept in the inbox. Carries id (the inbox row), gib_number, gib_uuid, invoice_type, profile, issue_date, supplier_title, supplier_tax_number, currency, tax_base and total',
        'erp.invoice.note_changed' => 'An issued ERP invoice\'s internal note was changed; the document kept at issue is not printed again. Also carries notes',
        'erp.receipt.created' => 'A receipt or a payment was recorded in the ERP',
        'erp.receipt.cancelled' => 'A receipt or a payment was cancelled in the ERP',
        'erp.waybill.created' => 'An ERP delivery note was issued',
        'erp.waybill.cancelled' => 'An ERP delivery note was cancelled',
        'erp.expense.created' => 'An ERP expense was recorded (from a screen, the API or a repeating expense)',
        'erp.expense.paid' => 'An ERP expense was paid from a till or bank account',
        'erp.expense.cancelled' => 'An ERP expense was cancelled',
        'erp.quote.created' => 'An ERP sales quote was written and took its number',
        'erp.quote.changed' => 'An open ERP sales quote was changed: its customer, dates, lines, prices or total. Also carries previous_grand_total and previous_currency',
        'erp.quote.accepted' => 'An ERP sales quote was marked accepted by the customer',
        'erp.quote.rejected' => 'An ERP sales quote was rejected: declined by the customer through its guest link, or marked so by staff. Also carries answered_by (customer or staff) and note',
        'erp.quote.change_requested' => 'A customer asked for a change of an ERP sales quote through its guest link; the quote stays open. Also carries note',
        'erp.quote.cancelled' => 'An ERP sales quote was cancelled',
        'erp.quote.reopened' => 'An ERP sales quote was opened again (editable, running from today if it had expired)',
        'erp.quote.invoiced' => 'An ERP sales quote was turned into an invoice draft at the prices quoted',
        'erp.quote.signed' => 'An ERP sales quote was signed by the customer on the screen (an ordinary electronic signature); it is accepted from then on. Also carries signer_name and signed_at',
        'erp.quote_template.saved' => 'An ERP sales quote template was saved, new or written over one of the same name. Carries id, name and scope (personal or site)',
        'erp.quote_template.deleted' => 'An ERP sales quote template was deleted. Carries id, name and scope (personal or site)',
        'erp.stock_count.applied' => 'An ERP stock count was applied: the store\'s stock of the products on it was set to what was counted, keeping what orders hold and what was sold or received after each product was counted. Carries line_count and changed (the products whose stock moved)',
        'erp.make.created' => 'A make was saved in the ERP: goods used up and goods made from them, with the stock and the costs moved at once. Carries used and made, each product with quantity and cost_total',
        'erp.make.cancelled' => 'A make was undone in the ERP: every movement was turned round at its own cost. Also carries cancel_reason and cancelled_at',
        'erp.purchase_order.created' => 'An ERP purchase order to a supplier was written and took its number',
        'erp.purchase_order.changed' => 'An ERP purchase order was changed: its supplier, dates, lines, prices or total, or the expected day alone once part of the goods has come in',
        'erp.purchase_order.sent' => 'An ERP purchase order went to the supplier (e-mailed, or marked sent by hand); only the first time',
        'erp.purchase_order.received' => 'Everything on an ERP purchase order came in: the purchase invoices made from it carry every line in full',
        'erp.purchase_order.cancelled' => 'An ERP purchase order was cancelled',
        'erp.purchase_order.reopened' => 'A cancelled ERP purchase order was opened again; status is what its purchase invoices give it',
        'erp.purchase_order.invoiced' => 'A purchase invoice draft was made from an ERP purchase order for what has not come yet; repeatable, one draft per delivery',
    );
}

/**
 * The read scope of each event's data (api_webhook_event_scopes()): a
 * receipt or a payment is read under the cash scope, as GET /erp/receipts is;
 * the rest under erp:read. A new event is added here by hand: a test refuses
 * one without its line.
 *
 * @return array  event => scope
 */
function erp_webhook_event_scopes()
{
    return array(
        'erp.account.created'            => 'erp:read',
        'erp.invoice.created'            => 'erp:read',
        'erp.invoice.paid'               => 'erp:read',
        'erp.invoice.cancelled'          => 'erp:read',
        'erp.invoice.edoc_changed'       => 'erp:read',
        'erp.invoice.overdue'            => 'erp:read',
        'erp.edoc.received'              => 'erp:read',
        'erp.invoice.note_changed'       => 'erp:read',
        'erp.receipt.created'            => 'erp_cash:read',
        'erp.receipt.cancelled'          => 'erp_cash:read',
        'erp.waybill.created'            => 'erp:read',
        'erp.waybill.cancelled'          => 'erp:read',
        'erp.expense.created'            => 'erp:read',
        'erp.expense.paid'               => 'erp:read',
        'erp.expense.cancelled'          => 'erp:read',
        'erp.quote.created'              => 'erp:read',
        'erp.quote.changed'              => 'erp:read',
        'erp.quote.accepted'             => 'erp:read',
        'erp.quote.rejected'             => 'erp:read',
        'erp.quote.change_requested'     => 'erp:read',
        'erp.quote.cancelled'            => 'erp:read',
        'erp.quote.reopened'             => 'erp:read',
        'erp.quote.invoiced'             => 'erp:read',
        'erp.quote.signed'               => 'erp:read',
        'erp.quote_template.saved'       => 'erp:read',
        'erp.quote_template.deleted'     => 'erp:read',
        'erp.stock_count.applied'        => 'erp:read',
        'erp.make.created'               => 'erp:read',
        'erp.make.cancelled'             => 'erp:read',
        'erp.purchase_order.created'     => 'erp:read',
        'erp.purchase_order.changed'     => 'erp:read',
        'erp.purchase_order.sent'        => 'erp:read',
        'erp.purchase_order.received'    => 'erp:read',
        'erp.purchase_order.cancelled'   => 'erp:read',
        'erp.purchase_order.reopened'    => 'erp:read',
        'erp.purchase_order.invoiced'    => 'erp:read',
    );
}

/**
 * The objects the endpoints answer with, and the function that declares each
 * one's fields (beside the presenter that builds the same shape).
 *
 * @return array
 */
function erp_openapi_objects()
{
    return array(
        'ErpAccount' => 'erp_api_account_schema',
        'ErpAccountPrice' => 'erp_api_account_price_schema',
        'ErpAccountTransaction' => 'erp_api_account_transaction_schema',
        'ErpInvoice' => 'erp_api_invoice_schema',
        'ErpInvoiceEdocument' => 'erp_api_edocument_schema',
        'ErpInvoiceRecurrence' => 'erp_api_invoice_recurrence_schema',
        'ErpReceipt' => 'erp_api_receipt_schema',
        'ErpAllocation' => 'erp_api_allocation_schema',
        'ErpCashAccount' => 'erp_api_cash_account_schema',
        'ErpWaybill' => 'erp_api_waybill_schema',
        'ErpDocument' => 'erp_api_document_schema',
        'ErpReconciliationLetter' => 'erp_api_reconciliation_schema',
        'ErpExpense' => 'erp_api_expense_schema',
        'ErpExpenseCategory' => 'erp_api_expense_category_schema',
        'ErpQuote' => 'erp_api_quote_schema',
        'ErpQuoteSignature' => 'erp_api_quote_signature_schema',
        'ErpQuoteCustomerAnswer' => 'erp_api_quote_customer_answer_schema',
        'ErpQuoteTemplate' => 'erp_api_quote_template_schema',
        'ErpPurchaseOrder' => 'erp_api_purchase_order_schema',
        'ErpCheque' => 'erp_api_cheque_schema',
        'ErpStockLevel' => 'erp_api_stock_level_schema',
        'ErpStockMove' => 'erp_api_stock_move_schema',
        'ErpStockCount' => 'erp_api_stock_count_schema',
        'ErpStockCountItem' => 'erp_api_stock_count_item_schema',
        'ErpMake' => 'erp_api_make_schema',
        'ErpMakeProduct' => 'erp_api_make_product_schema',
        'ErpStockPlanRow' => 'erp_api_stock_plan_schema',
        'ErpAgingReport' => 'erp_api_aging_report_schema',
        'ErpVatReport' => 'erp_api_vat_report_schema',
        'ErpCashTransfer' => 'erp_api_cash_transfer_schema',
        'ErpProfitReport' => 'erp_api_profit_report_schema',
        'ErpOrderProfit' => 'erp_api_order_profit_schema',
        'ErpProfitability' => 'erp_api_profitability_schema',
        'ErpCashflowReport' => 'erp_api_cashflow_report_schema',
        'ErpCashForecast' => 'erp_api_cash_forecast_schema',
        'ErpLateFee' => 'erp_api_late_fee_schema',
        'ErpDashboard' => 'erp_api_dashboard_schema',
        'ErpDashboardCash' => 'erp_api_dashboard_cash_schema',
    );
}

/**
 * The route rows, written the way includes/api/schema.php writes its own.
 *
 * Money is a whole number of minor units (kurus) everywhere, dates that name a
 * day are YYYY-MM-DD strings, moments are ISO-8601 UTC - the same conventions
 * as the rest of the API.
 *
 * @return array
 */
function erp_api_routes()
{
    $paging = array(
        array('name' => 'limit', 'in' => 'query', 'type' => 'int', 'min' => 1, 'max' => 250, 'default' => 50, 'description' => 'Rows per page.'),
        array('name' => 'cursor', 'in' => 'query', 'type' => 'string', 'max_length' => 200, 'description' => 'next_cursor from the previous page.'),
        array('name' => 'include_count', 'in' => 'query', 'type' => 'bool', 'description' => 'Also count every matching row. Costs an extra query, so it is off by default.'),
    );

    // The lines of a typed invoice or a quote. The ERP works the figures out
    // (erp_manual_lines_build()); a client sends what was sold and reads the
    // tax, the discounts and the totals back from the answer.
    $lines = array('name' => 'lines', 'in' => 'body', 'type' => 'list', 'max_items' => 200, 'of' => array(
        'product_id' => 'integer',
        'description' => 'string',
        'quantity' => 'number',
        'unit' => 'string',
        'unit_price' => 'integer',
        'unit_price_exact' => 'string',
        'discount_rate' => 'number',
        'tax_rate' => 'number',
        'tax2_rate' => 'number',
        'withholding_code' => 'string',
        'withholding_rate' => 'number',
        'on_behalf' => 'boolean',
    ), 'description' => 'The lines, in order. The price is required, before tax and discount: unit_price in whole minor units of the document currency, unit_price_exact the price itself as text, at most four decimals ("0.085"), or both for the same price. unit_price alone, equal to the one the line already gives, keeps the line\'s exact price; any other value is a new price. quantity is a decimal number written with a point (1.5), 1 when left out, and is priced at the four decimal places it is stored with (1.33335 is 1.3334). discount_rate, tax_rate, tax2_rate and withholding_rate are percentages (20 for 20%). product_id ties the line to a product, whose name and tax rate fill description and tax_rate when they are left out; without a product both are required. unit is the UN/ECE unit code, C62 (piece) when left out. withholding_code is the VAT withholding code (601 and the like); a code on the list carries its own share, withholding_rate is read only for one that is not. tax2_rate only where the store names a second tax. on_behalf: a fee, a duty or a charge the store pays for its customer and passes on without earning on it. A sales line so marked carries no tax, and any rate sent with it is taken off and named in warnings; a purchase line keeps the tax its supplier charged, which never counts as deductible. Left out, a line already on the document keeps its mark and a new one takes its product\'s. Totals cannot be sent: the answer carries them.');

    // How a line sent back is matched to the document's, for its exact price
    // (erp_line_prices_keep()).
    $line_prices = 'A line gives unit_price, 9, and unit_price_exact, 0.085: lines read and sent back with either cost the same. To make a line of 0.085 cost 0.09 send unit_price_exact 0.09. A line sent with unit_price alone is matched to the document\'s by the purchase order line it names, else by its product and description, wherever it stands in the list. One whose description changed is matched by its product or, without a product, by its place; any other is a new line. Of several such lines at different exact prices, the quantity tells them apart, then their order when as many are sent as there are; where neither does, the call answers 422 and asks for unit_price_exact.';

    // The same lines, tied to a purchase order's lines: an invoice draft made
    // from an order names the order line each of its lines delivers, and an
    // order names its own lines, so a line sent back stays the same line.
    $draft_lines = $lines;
    $draft_lines['of']['purchase_order_line'] = 'string';
    $draft_lines['of']['purchase_order_replacement'] = 'boolean';
    $draft_lines['description'] .= ' On a purchase draft made from a purchase order (purchase_order_id), purchase_order_line is the key of the order line the line delivers, as the draft gives it: send it back with each line, or the order no longer counts that line as coming in. purchase_order_replacement true says that another product than the order line\'s (another variant is another product) came as its replacement and counts for it; left out or false, a line with another product does not count and the order goes on waiting.';

    $order_lines = $lines;
    $order_lines['of']['key'] = 'string';
    $order_lines['description'] .= ' key is the line\'s own key, as the order gives it (lines[].key): send it back with each line that stays, so the purchase invoices and drafts made from the order keep counting against it. A line without one is a new line and is given a key.';

    return array(

        /* ----- Accounts ---------------------------------------------------- */

        array(
            'id' => 'erp.accounts.list',
            'method' => 'GET',
            'path' => '/erp/accounts',
            'scope' => 'erp:read',
            'handler' => 'erp_api_accounts_list',
            'returns' => array('list' => 'ErpAccount'),
            'summary' => 'List ERP accounts',
            'description' => 'Customer and supplier cards with their live balance. balance is in the store currency, positive when the account owes the store (a receivable) and negative when the store owes it. Pass tax_number or contact_id to find one card before creating another; pass updated_since to fetch only what changed.',
            'details' => 'email is the address the account is written to. contact_email is the one its linked customer has now, null without a customer and for a key that may not read that customer (customers:read). The two are not kept equal: to take the customer\'s over, send it as email in the account\'s update. A change of the customer\'s address does not move updated_at. statement_url is the account\'s statement as a PDF, in the account\'s language: a panel address that opens for a signed-in person who may read accounts, not with an API key. Add &from= and &to= (YYYY-MM-DD) to it for a period.',
            'params' => array_merge(array(
                array('name' => 'search', 'in' => 'query', 'type' => 'string', 'max_length' => 190, 'description' => 'Matches the title, the tax number or the e-mail address.'),
                array('name' => 'kind', 'in' => 'query', 'type' => 'enum', 'values' => array('customer', 'supplier', 'both'), 'description' => 'customer and supplier each include cards marked both.'),
                array('name' => 'status', 'in' => 'query', 'type' => 'enum', 'values' => array('active', 'passive')),
                array('name' => 'tax_number', 'in' => 'query', 'type' => 'string', 'max_length' => 32, 'description' => 'Exact match on the tax or identity number.'),
                array('name' => 'contact_id', 'in' => 'query', 'type' => 'int', 'min' => 1, 'description' => 'The card linked to this customer (contacts record).'),
                array('name' => 'with_balance', 'in' => 'query', 'type' => 'bool', 'description' => 'Only cards whose balance is not zero.'),
                array('name' => 'updated_since', 'in' => 'query', 'type' => 'datetime', 'description' => 'Only cards changed at or after this moment.'),
            ), $paging),
        ),

        array(
            'id' => 'erp.accounts.get',
            'method' => 'GET',
            'path' => '/erp/accounts/{id}',
            'scope' => 'erp:read',
            'handler' => 'erp_api_accounts_get',
            'returns' => 'ErpAccount',
            'summary' => 'One ERP account',
            'details' => 'contact_email is the address of the linked customer, null without one and for a key that may not read that customer (customers:read). statement_url is the account\'s statement as a PDF, in the account\'s language: a panel address that opens for a signed-in person who may read accounts, not with an API key. Add &from= and &to= (YYYY-MM-DD) to it for a period.',
            'params' => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
            ),
        ),

        array(
            'id' => 'erp.accounts.transactions',
            'method' => 'GET',
            'path' => '/erp/accounts/{id}/transactions',
            'scope' => 'erp:read',
            'handler' => 'erp_api_accounts_transactions',
            'returns' => array('list' => 'ErpAccountTransaction'),
            'summary' => 'An account statement',
            'description' => 'The ledger rows of one account, oldest first: opening balance, invoices, returns, receipts, payments, adjustments and exchange differences. direction is debit when the account came to owe more and credit when it paid or was credited; amount is in the row currency and amount_base in the store currency. The running balance is the caller\'s sum, so a page can be resumed with the cursor.',
            'details' => 'held_deposit marks a deposit that is to be given back, and closes_deposit the row that gives one back or cancels it: name them apart from what is owed, as the account\'s statement does. What is still held is held_deposits of GET /erp/accounts/{id}.',
            'params' => array_merge(array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
                array('name' => 'from', 'in' => 'query', 'type' => 'datetime', 'description' => 'Rows dated on or after this day.'),
                array('name' => 'to', 'in' => 'query', 'type' => 'datetime', 'description' => 'Rows dated on or before this day.'),
                array('name' => 'kind', 'in' => 'query', 'type' => 'enum', 'values' => array('opening', 'invoice', 'return', 'collection', 'payment', 'adjustment', 'writeoff', 'fx_diff')),
            ), $paging),
        ),

        array(
            'id' => 'erp.accounts.prices.list',
            'method' => 'GET',
            'path' => '/erp/accounts/{id}/prices',
            'scope' => 'erp:read',
            'handler' => 'erp_api_account_prices_list',
            'returns' => array('list' => 'ErpAccountPrice'),
            'summary' => 'An account\'s own prices',
            'description' => 'The products an account buys at a price or a discount of its own, by product id. price (rounded) and price_exact ("0.085"), null for none, win over discount_rate; net_price is what the shop charges. All are in minor units of the store currency, never the account\'s, and on the same tax basis as the catalogue price. Other products are sold at the account\'s discount_rate off (GET /erp/accounts/{id}). While that account has a price_account_id, these rows are kept but not used: read the other account\'s.',
            'params' => array_merge(array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
                array('name' => 'product_id', 'in' => 'query', 'type' => 'int', 'min' => 1, 'description' => 'Only this product\'s row, if it has one.'),
            ), $paging),
        ),

        array(
            'id' => 'erp.accounts.prices.set',
            'method' => 'POST',
            'path' => '/erp/accounts/{id}/prices',
            'scope' => 'erp:write',
            'handler' => 'erp_api_account_prices_set',
            'dry_run' => true,
            'returns' => array('changed' => 'integer', 'prices' => 'ErpAccountPrice[]'),
            'summary' => 'Set an account\'s own prices',
            'description' => 'Puts products on the account\'s price list or changes their terms, all of them or none; products not named stay as they are. An item is the product\'s whole terms: a price or discount left out is cleared. Refused with 422: a supplier-only account, one that uses another account\'s prices, a product that is gone or in the Recycle Bin. changed counts the products whose terms moved; prices is each product named, as it stands now.',
            'params' => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
                array('name' => 'prices', 'in' => 'body', 'type' => 'list', 'max_items' => 500, 'required' => true, 'of' => array(
                    'product_id' => 'integer',
                    'price' => 'integer',
                    'price_exact' => 'string',
                    'discount_rate' => 'number',
                ), 'description' => 'One or more of {product_id, price, price_exact, discount_rate}; each product once, with a price, a discount or both (the price wins). price is in minor units of the store currency, 1 to 2147483647, price_exact the price itself as text, at most four decimals ("0.085"), or both for the same price. price alone, equal to the one the account already has, keeps its exact price; any other value is a new price. discount_rate is a percentage off the list price, up to 100, kept to three decimal places.'),
            ),
        ),

        array(
            'id' => 'erp.accounts.prices.remove',
            'method' => 'POST',
            'path' => '/erp/accounts/{id}/prices/remove',
            'scope' => 'erp:write',
            'handler' => 'erp_api_account_prices_remove',
            'dry_run' => true,
            'returns' => array('removed' => 'integer', 'not_listed' => 'integer[]'),
            'summary' => 'Take products off an account\'s prices',
            'description' => 'Takes the products named off the account\'s price list, all of them or none; it then buys them at its discount_rate off the list price. The products themselves are not touched. not_listed names those that had no row, so a repeated call is safe. A supplier-only account and one that uses another account\'s prices are refused with 422.',
            'params' => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
                array('name' => 'product_ids', 'in' => 'body', 'type' => 'list', 'of' => 'integer', 'max_items' => 500, 'required' => true, 'description' => 'The products to take off.'),
            ),
        ),

        array(
            'id' => 'erp.accounts.create',
            'method' => 'POST',
            'path' => '/erp/accounts',
            'scope' => 'erp:write',
            'handler' => 'erp_api_accounts_create',
            'dry_run' => true,
            'returns' => 'ErpAccount',
            'status' => 201,
            'summary' => 'Open an ERP account',
            'description' => 'Opens one customer or supplier card. A tax_number already on an active card is refused with 422 and the existing id in the message: look first with GET /erp/accounts?tax_number= so one company is not opened twice. A customer (contact_id) already tied to another card is refused. opening_balance posts the opening entry in the same call (positive: the account owes the store); an opening_date in a locked period, or without a recorded exchange rate for a card in another currency, is refused before the card is opened. A dry run makes every check and opens nothing.',
            'details' => 'An integration that syncs an accounting system looks the company up by tax_number before opening it. Send an Idempotency-Key so a retried call does not open two cards.',
            'params' => array(
                array('name' => 'title', 'in' => 'body', 'type' => 'string', 'max_length' => 255, 'required' => true, 'description' => 'The name on the card: the person or the company.'),
                array('name' => 'kind', 'in' => 'body', 'type' => 'enum', 'values' => array('customer', 'supplier', 'both'), 'description' => 'customer unless said otherwise.'),
                array('name' => 'is_person', 'in' => 'body', 'type' => 'bool', 'description' => 'A person (identity number) rather than a company (tax number). On by default.'),
                array('name' => 'tax_number', 'in' => 'body', 'type' => 'string', 'max_length' => 32, 'description' => 'Tax or identity number. Turkish accounts: VKN (10 digits) or TCKN (11 digits) with valid check digits; other countries: letters, digits, spaces, dots, dashes and slashes, as written.'),
                array('name' => 'tax_office', 'in' => 'body', 'type' => 'string', 'max_length' => 100),
                array('name' => 'email', 'in' => 'body', 'type' => 'string', 'max_length' => 255),
                array('name' => 'phone', 'in' => 'body', 'type' => 'string', 'max_length' => 50),
                array('name' => 'address', 'in' => 'body', 'type' => 'string', 'max_length' => 255),
                array('name' => 'district', 'in' => 'body', 'type' => 'string', 'max_length' => 100),
                array('name' => 'city', 'in' => 'body', 'type' => 'string', 'max_length' => 100),
                array('name' => 'state', 'in' => 'body', 'type' => 'string', 'max_length' => 100, 'description' => 'State or province, for addresses that have one. Not kept in Turkey, where the province is the city: sent for a Turkish address, it fills an empty city.'),
                array('name' => 'country_code', 'in' => 'body', 'type' => 'string', 'max_length' => 2, 'description' => 'ISO 3166-1 alpha-2. The store\'s own country when left out.'),
                array('name' => 'postcode', 'in' => 'body', 'type' => 'string', 'max_length' => 20),
                array('name' => 'currency', 'in' => 'body', 'type' => 'string', 'max_length' => 3, 'description' => 'The currency the card is kept in. The store currency when left out; another one only when the ERP has foreign currency switched on.'),
                array('name' => 'contact_id', 'in' => 'body', 'type' => 'int', 'min' => 1, 'description' => 'The customer record (see /customers) this card belongs to.'),
                array('name' => 'payment_days', 'in' => 'body', 'type' => 'int', 'min' => 0, 'max' => 3650, 'description' => 'Days from an invoice date to its due date. 0 leaves it to the store default.'),
                array('name' => 'notes', 'in' => 'body', 'type' => 'string', 'max_length' => 2000),
                array('name' => 'credit_limit', 'in' => 'body', 'type' => 'money', 'min' => 0, 'description' => 'The most the account may owe, in minor units of the store currency. 0 or left out is no limit.'),
                array('name' => 'discount_rate', 'in' => 'body', 'type' => 'decimal', 'min' => 0, 'max' => 100, 'description' => 'The account\'s discount, as a percentage, on every product without a price or a discount agreed for it. Sales only.'),
                array('name' => 'invoice_email', 'in' => 'body', 'type' => 'string', 'max_length' => 255, 'description' => 'Where invoices are e-mailed when that is not the main address. Quotes, purchase orders and reconciliation letters go there only when the account has no main address.'),
                array('name' => 'language', 'in' => 'body', 'type' => 'string', 'max_length' => 16, 'description' => 'The language quotes, invoices without an order, purchase orders, payment reminders and reconciliation letters are written in, as one of the language codes the site is served in (its own included), such as en or pt-BR. Any other code is refused. Empty or left out is the site\'s own language.'),
                array('name' => 'opening_balance', 'in' => 'body', 'type' => 'money', 'description' => 'Minor units, in the card currency. Positive: the account owes the store. Negative: the store owes the account.'),
                array('name' => 'opening_date', 'in' => 'body', 'type' => 'datetime', 'description' => 'The day the opening balance is dated. Today when left out.'),
            ),
        ),

        array(
            'id' => 'erp.accounts.update',
            'method' => 'POST',
            'also_accepts' => array('PATCH'),
            'path' => '/erp/accounts/{id}',
            'scope' => 'erp:write',
            'handler' => 'erp_api_accounts_update',
            'dry_run' => true,
            'returns' => 'ErpAccount',
            'summary' => 'Change an ERP account',
            'description' => 'Changes only the fields sent; the rest of the card stays as it is. The currency cannot be changed: a card with movements keeps the currency they were written in. contact_id null or 0 unties the customer record; a customer already tied to another card is refused. A price_account_id refusal (one hop only) is a 422 on that field. opening_balance and opening_date correct the opening entry. A dry run makes every check and its detail names the fields that would change.',
            'details' => 'The opening entry can be corrected while no money covers any of it and its old and its new day are outside the locked period; the refusal names the receipts to free first. An opening balance entered in lines takes opening_date alone, for all its lines together: refused while a line is dated after the new day, money on a line is dated before it, or the card is in another currency and has money on a line. price_account_id makes the account buy at another account\'s prices; payment terms and credit limit stay its own, with the panel\'s one-hop checks. PATCH is accepted beside POST.',
            'params' => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
                array('name' => 'title', 'in' => 'body', 'type' => 'string', 'max_length' => 255),
                array('name' => 'kind', 'in' => 'body', 'type' => 'enum', 'values' => array('customer', 'supplier', 'both')),
                array('name' => 'is_person', 'in' => 'body', 'type' => 'bool'),
                array('name' => 'tax_number', 'in' => 'body', 'type' => 'string', 'max_length' => 32, 'description' => 'Tax or identity number, checked by the rules of the account\'s country (see create). Empty clears it.'),
                array('name' => 'tax_office', 'in' => 'body', 'type' => 'string', 'max_length' => 100),
                array('name' => 'email', 'in' => 'body', 'type' => 'string', 'max_length' => 255),
                array('name' => 'phone', 'in' => 'body', 'type' => 'string', 'max_length' => 50),
                array('name' => 'address', 'in' => 'body', 'type' => 'string', 'max_length' => 255),
                array('name' => 'district', 'in' => 'body', 'type' => 'string', 'max_length' => 100),
                array('name' => 'city', 'in' => 'body', 'type' => 'string', 'max_length' => 100),
                array('name' => 'state', 'in' => 'body', 'type' => 'string', 'max_length' => 100, 'description' => 'State or province, for addresses that have one. Not kept in Turkey, where the province is the city: sent for a Turkish address, it fills an empty city.'),
                array('name' => 'country_code', 'in' => 'body', 'type' => 'string', 'max_length' => 2),
                array('name' => 'postcode', 'in' => 'body', 'type' => 'string', 'max_length' => 20),
                array('name' => 'contact_id', 'in' => 'body', 'type' => 'int', 'min' => 0, 'nullable' => true, 'description' => 'The customer record this card belongs to; null or 0 unties it.'),
                array('name' => 'payment_days', 'in' => 'body', 'type' => 'int', 'min' => 0, 'max' => 3650),
                array('name' => 'status', 'in' => 'body', 'type' => 'enum', 'values' => array('active', 'passive'), 'description' => 'A passive card is kept with its history but offered nowhere new.'),
                array('name' => 'notes', 'in' => 'body', 'type' => 'string', 'max_length' => 2000),
                array('name' => 'credit_limit', 'in' => 'body', 'type' => 'money', 'min' => 0, 'description' => 'The most the account may owe, in minor units of the store currency. 0 is no limit.'),
                array('name' => 'invoice_email', 'in' => 'body', 'type' => 'string', 'max_length' => 255, 'description' => 'Where invoices are e-mailed when that is not the main address. Quotes, purchase orders and reconciliation letters go there only when the account has no main address. Empty clears it.'),
                array('name' => 'language', 'in' => 'body', 'type' => 'string', 'max_length' => 16, 'description' => 'The language quotes, invoices without an order, purchase orders, payment reminders and reconciliation letters are written in, as one of the language codes the site is served in (its own included), such as en or pt-BR. Any other code is refused. Empty goes back to the site\'s own language.'),
                array('name' => 'price_account_id', 'in' => 'body', 'type' => 'int', 'min' => 0, 'nullable' => true, 'description' => 'Uses the prices of: the account whose agreed prices and account discount this account buys at instead of its own; null or 0 uses its own. One hop only: refused when the chosen account uses another account\'s prices itself, or while other accounts use this account\'s prices.'),
                array('name' => 'discount_rate', 'in' => 'body', 'type' => 'decimal', 'min' => 0, 'max' => 100, 'description' => 'The account\'s discount, as a percentage, on every product without a price or a discount agreed for it; 0 for none. Sales only.'),
                array('name' => 'opening_balance', 'in' => 'body', 'type' => 'money', 'description' => 'The corrected opening balance, in minor units of the card currency. Positive: the account owes the store. Negative: the store owes the account. 0 when nothing was owed. An account without an opening entry is refused.'),
                array('name' => 'opening_date', 'in' => 'body', 'type' => 'datetime', 'description' => 'The day the opening entry, or every line of an opening balance entered in lines, is dated instead of its own.'),
            ),
        ),

        array(
            'id' => 'erp.accounts.reconciliation',
            'method' => 'GET',
            'path' => '/erp/accounts/{id}/reconciliation',
            'scope' => 'erp:read',
            'handler' => 'erp_api_accounts_reconciliation',
            'returns' => 'ErpReconciliationLetter',
            'summary' => 'A reconciliation letter as a PDF',
            'description' => 'The account reconciliation letter (cari mutabakat mektubu) the panel produces: the balance as of a day, the movements of the period, the agree / disagree boxes. Nothing is written or sent; the letter is the ledger\'s reading on that day, base64 encoded in the answer for an integration that mails or files it. The panel\'s own screen can e-mail it directly. warnings names the parts whose letters (Japanese, Thai) the PDF shows as empty boxes.',
            'details' => 'While a deposit that is to be given back is held, the letter asks for each sum by itself, with boxes of its own: owed, what is owed without the deposits, and each of held_deposits in its own currency (direction collection for money of the account, payment for money left with it). Never add them together; balance is the ledger\'s, with the deposits in it, and only explains. Without a deposit owed is balance. owed and balance are in the store currency, positive when the account owes the store; owed_fc and balance_fc count the movements in currency, the account\'s own.',
            'params' => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
                array('name' => 'as_of', 'in' => 'query', 'type' => 'datetime', 'description' => 'The day the balance is stated for. Today when left out; a future day is not a statement and falls back to today.'),
                array('name' => 'from', 'in' => 'query', 'type' => 'datetime', 'description' => 'The first day of the movements listed. The first day of the fiscal year as_of is in when left out.'),
                array('name' => 'reply_days', 'in' => 'query', 'type' => 'int', 'min' => 0, 'max' => 90, 'description' => 'Days the counterparty is given to object. 0 leaves the deadline sentence out. 7 when left out.'),
            ),
        ),

        array(
            'id' => 'erp.accounts.late_fee',
            'method' => 'GET',
            'path' => '/erp/accounts/{id}/late-fee',
            'scope' => 'erp:read',
            'handler' => 'erp_api_accounts_late_fee',
            'returns' => 'ErpLateFee',
            'summary' => 'The late payment fee an account has run up',
            'description' => 'The monthly rate from Site Settings › Accounting, applied day by day to what the account owed past each sales invoice\'s due date. A day an issued fee invoice has already charged is not counted again (from moves to the day after charged_through). rate 0 means late fees are off and total is 0. uncharged_total is what earlier days no fee charged would add: send uncharged_from as from. draft_invoice_id names a fee draft not issued yet. Amounts in the store currency.',
            'details' => 'A month is 30 days. Payments and returns lower the fee from the day they came; an invoice paid late counts up to the day it was paid. Once from has moved past charged_through it can fall after to, with nothing to charge. Fee invoices earn no fee themselves. Without a from the days of past years are not in total: uncharged_from, uncharged_to and uncharged_total name the days before from that no fee ever charged and what they would add, null, null and 0 when nothing is left out. uncharged_from is the day after charged_through, or the oldest due date that earned a fee when none was ever charged. unallocated is the money the account holds on the last day that is matched to no document, one entry per currency in that currency\'s minor units. It is set against the invoice due first, in the same currency, from the day it came in; unallocated_off is what that took off total, in the store currency. own_debt is what the store itself owes the account on purchase invoices due by the last day, by currency; after the money it covers the rest from the day each was due until it was paid or cancelled, and own_debt_off is what that took off.',
            'params' => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
                array('name' => 'from', 'in' => 'query', 'type' => 'datetime', 'description' => 'The first day of the period. The first day of the fiscal year as_of is in when left out.'),
                array('name' => 'as_of', 'in' => 'query', 'type' => 'datetime', 'description' => 'The last day counted, today at the latest. Today when left out.'),
            ),
        ),

        array(
            'id' => 'erp.accounts.late_fee_invoice',
            'method' => 'POST',
            'path' => '/erp/accounts/{id}/late-fee-invoice',
            'scope' => 'erp:write',
            'handler' => 'erp_api_accounts_late_fee_invoice',
            'dry_run' => true,
            'returns' => 'ErpInvoice',
            'status' => array(201, 200),
            'summary' => 'Write an account\'s late payment fee on an invoice draft',
            'description' => 'What the panel\'s late payment fee invoice button does: the fee GET /erp/accounts/{id}/late-fee gives for the same from and as_of goes on a one-line sales invoice draft dated today. The draft takes no number and charges nothing: check it, then POST /erp/invoices/{id}/issue. When a fee draft of the account is already waiting, nothing is written and that draft is answered with 200. Refused with 422 while late fees are off or with nothing to charge. The answer is the draft.',
            'details' => 'Money on the account matched to no invoice lowers the fee, as in the GET. The draft is in the store currency, at the fee tax rate set under Site Settings › Accounting (the account\'s own rate when none is set), with the period on the line and each invoice\'s days and fee in the notes. Once it is issued, the account\'s next fee starts the day after the period (late_fee_through), so no day is charged twice, and uncharged days before the period can no longer be charged: read uncharged_from first and send it as from to take them in. Deleting the draft charges nothing. A new draft answers 201.',
            'params' => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
                array('name' => 'from', 'in' => 'body', 'type' => 'datetime', 'description' => 'The first day of the period. The first day of the fiscal year as_of is in when left out; uncharged_from takes in the days before it.'),
                array('name' => 'as_of', 'in' => 'body', 'type' => 'datetime', 'description' => 'The last day charged, today at the latest. Today when left out.'),
            ),
        ),

        /* ----- Invoices ---------------------------------------------------- */

        array(
            'id' => 'erp.invoices.list',
            'method' => 'GET',
            'path' => '/erp/invoices',
            'scope' => 'erp:read',
            'handler' => 'erp_api_invoices_list',
            'returns' => array('list' => 'ErpInvoice'),
            'summary' => 'List ERP invoices',
            'description' => 'Issued invoices, return invoices and purchase invoices with their lines and totals. Drafts are left out unless status=draft is asked for: a draft has no number yet and may still be thrown away. Cursor paged by the moment the record last changed, so updated_since plus the cursor is how an accounting integration keeps itself in step: a payment that closes an invoice changes it, and it shows up again.',
            'details' => 'order_ids lists every store order the invoice stands for, one or several, and is empty when it was written without an order. order_id is the order of an invoice of one order; it is 0, and order_number null, on an invoice of several orders, so read order_ids. order_number (null unless the key also holds orders:read), parent_invoice_number, quote_number and purchase_order_number are the numbers people see; the ids are only for calls.',
            'params' => array_merge(array(
                array('name' => 'account_id', 'in' => 'query', 'type' => 'int', 'min' => 1),
                array('name' => 'order_id', 'in' => 'query', 'type' => 'int', 'min' => 1, 'description' => 'The store order the invoice was written from. An invoice of several orders is found by each of them.'),
                array('name' => 'purchase_order_id', 'in' => 'query', 'type' => 'int', 'min' => 1, 'description' => 'The purchase order the purchase invoice was made from. Its drafts too when status=draft is asked for.'),
                array('name' => 'number', 'in' => 'query', 'type' => 'string', 'max_length' => 32, 'description' => 'Exact match on the full document number, PGF2026000000012 for example.'),
                array('name' => 'direction', 'in' => 'query', 'type' => 'enum', 'values' => array('sales', 'purchase')),
                array('name' => 'doc_type', 'in' => 'query', 'type' => 'enum', 'values' => array('invoice', 'return')),
                array('name' => 'status', 'in' => 'query', 'type' => 'enum', 'values' => array('draft', 'issued', 'partially_paid', 'paid', 'cancelled'), 'description' => 'issued means open and unpaid; draft lists the drafts, which no other filter shows.'),
                array('name' => 'open', 'in' => 'query', 'type' => 'bool', 'description' => 'Only invoices still carrying an open amount (issued or partially paid).'),
                array('name' => 'issued_from', 'in' => 'query', 'type' => 'datetime', 'description' => 'Issue date on or after this day.'),
                array('name' => 'issued_to', 'in' => 'query', 'type' => 'datetime', 'description' => 'Issue date on or before this day.'),
                array('name' => 'updated_since', 'in' => 'query', 'type' => 'datetime', 'description' => 'Only invoices changed at or after this moment.'),
                array('name' => 'sort', 'in' => 'query', 'type' => 'enum', 'values' => array('oldest', 'newest'), 'default' => 'oldest', 'description' => 'oldest (the default) walks the last change oldest first; newest walks it newest first. The next page keeps the sort its cursor was made under; a cursor of the other sort is 400 invalid_cursor.'),
            ), $paging),
        ),

        array(
            'id' => 'erp.invoices.get',
            'method' => 'GET',
            'path' => '/erp/invoices/{id}',
            'scope' => 'erp:read',
            'handler' => 'erp_api_invoices_get',
            'returns' => 'ErpInvoice',
            'summary' => 'One ERP invoice',
            'description' => 'An issued invoice, a return, or a draft (status draft, no number yet).',
            'details' => 'order_ids lists every store order the invoice stands for; order_id is 0 on an invoice of several orders. totals.over_allocated is money of its receipts that a return left on the invoice, more than it asks for; 0 once it was paid back or freed. It is freed on the invoice or the receipt in the panel, and can then go to another invoice.',
            'params' => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
            ),
        ),

        array(
            'id' => 'erp.invoices.document',
            'method' => 'GET',
            'path' => '/erp/invoices/{id}/document',
            'scope' => 'erp:read',
            'handler' => 'erp_api_invoices_document',
            'returns' => 'ErpDocument',
            'summary' => 'The invoice as a PDF',
            'description' => 'The printed document, the same file the panel downloads, base64 encoded inside the JSON answer. For an integration that mails the invoice to the customer or files it in a document store. It is the copy kept when the invoice was issued; a cancelled invoice prints with its cancellation mark. A draft has no document until it is issued and answers 404, and so does a purchase invoice: its document is the supplier\'s. warnings names the parts whose letters (Japanese, Thai) the PDF shows as empty boxes.',
            'params' => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
            ),
        ),

        array(
            'id' => 'erp.invoices.create',
            'method' => 'POST',
            'path' => '/erp/invoices',
            'scope' => 'erp:write',
            'handler' => 'erp_api_invoices_create',
            'dry_run' => true,
            'returns' => 'ErpInvoice',
            'status' => 201,
            'summary' => 'Write an invoice draft',
            'description' => 'Saves a sales or purchase invoice as a draft, the way the panel\'s invoice form does: no number is taken, nothing is posted to the account, stock and the books are untouched until POST /erp/invoices/{id}/issue. The ERP works out every line\'s discount, tax and withholding and the totals; they come back in the answer. A draft in another currency may be saved without a rate: the rate recorded for its date is used, or the one of the day it is issued. Send an Idempotency-Key so a retried call does not write two drafts.',
            'details' => 'A line gives unit_price, 9, and unit_price_exact, 0.085. On a new document unit_price alone is the whole price, so copy a line from another document with its unit_price_exact.',
            'params' => array(
                array('name' => 'direction', 'in' => 'body', 'type' => 'enum', 'values' => array('sales', 'purchase'), 'description' => 'sales when left out. A purchase is a supplier\'s bill typed in.'),
                array('name' => 'account_id', 'in' => 'body', 'type' => 'int', 'min' => 1, 'required' => true, 'description' => 'The customer or supplier card, see /erp/accounts.'),
                array('name' => 'issue_date', 'in' => 'body', 'type' => 'datetime', 'description' => 'The invoice date. Today when left out.'),
                array('name' => 'due_date', 'in' => 'body', 'type' => 'datetime', 'description' => 'When it is due. Worked out from the account\'s payment days when left out.'),
                array('name' => 'currency', 'in' => 'body', 'type' => 'string', 'max_length' => 3, 'description' => 'The store currency when left out; another one only when the ERP has foreign currency switched on.'),
                array('name' => 'exchange_rate', 'in' => 'body', 'type' => 'decimal', 'min' => 0, 'description' => 'Store currency per one unit of currency. The rate recorded for the issue date when left out.'),
                array('name' => 'supplier_invoice_no', 'in' => 'body', 'type' => 'string', 'max_length' => 32, 'description' => 'A purchase only: the number on the supplier\'s bill.'),
                array('name' => 'supplier_invoice_date', 'in' => 'body', 'type' => 'datetime', 'description' => 'A purchase only: the date on the supplier\'s bill.'),
                array('name' => 'notes', 'in' => 'body', 'type' => 'string', 'max_length' => 5000, 'description' => 'Printed on the document.'),
                array_merge($lines, array('required' => true)),
            ),
        ),

        array(
            'id' => 'erp.invoices.update',
            'method' => 'POST',
            'also_accepts' => array('PATCH'),
            'path' => '/erp/invoices/{id}',
            'scope' => 'erp:write',
            'handler' => 'erp_api_invoices_update',
            'dry_run' => true,
            'returns' => 'ErpInvoice',
            'summary' => 'Change an invoice draft',
            'description' => 'Changes only the fields sent; lines, when sent, replace every line of the draft. Only a draft can be changed: an issued invoice answers 409 invoice_not_draft and is corrected with a return. The totals are worked out again from the lines. PATCH is accepted beside POST.',
            'details' => $line_prices,
            'params' => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
                array('name' => 'direction', 'in' => 'body', 'type' => 'enum', 'values' => array('sales', 'purchase')),
                array('name' => 'account_id', 'in' => 'body', 'type' => 'int', 'min' => 1),
                array('name' => 'issue_date', 'in' => 'body', 'type' => 'datetime'),
                array('name' => 'due_date', 'in' => 'body', 'type' => 'datetime', 'nullable' => true, 'description' => 'An empty string works it out again from the account\'s payment days.'),
                array('name' => 'currency', 'in' => 'body', 'type' => 'string', 'max_length' => 3),
                array('name' => 'exchange_rate', 'in' => 'body', 'type' => 'decimal', 'min' => 0, 'description' => 'Store currency per one unit of currency. 0 takes the rate recorded for the issue date.'),
                array('name' => 'supplier_invoice_no', 'in' => 'body', 'type' => 'string', 'max_length' => 32),
                array('name' => 'supplier_invoice_date', 'in' => 'body', 'type' => 'datetime', 'nullable' => true),
                array('name' => 'notes', 'in' => 'body', 'type' => 'string', 'max_length' => 5000),
                $draft_lines,
            ),
        ),

        array(
            'id' => 'erp.invoices.delete',
            'method' => 'DELETE',
            'path' => '/erp/invoices/{id}',
            'scope' => 'erp:write',
            'handler' => 'erp_api_invoices_delete',
            'dry_run' => true,
            'returns' => array('id' => 'integer', 'deleted' => 'boolean'),
            'summary' => 'Delete an invoice draft',
            'description' => 'Deletes a draft outright: it never had a number or a movement, so nothing is reversed. An issued invoice answers 409 invoice_not_draft; it is cancelled with POST /erp/invoices/{id}/cancel instead.',
            'params' => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
            ),
        ),

        array(
            'id' => 'erp.invoices.delete_post',
            'method' => 'POST',
            'path' => '/erp/invoices/{id}/delete',
            'scope' => 'erp:write',
            'handler' => 'erp_api_invoices_delete',
            'dry_run' => true,
            'returns' => array('id' => 'integer', 'deleted' => 'boolean'),
            'summary' => 'Delete an invoice draft, addressed as a POST',
            'description' => 'The same deletion as DELETE /erp/invoices/{id}, for clients and servers that cannot send DELETE.',
            'params' => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
            ),
        ),

        array(
            'id' => 'erp.invoices.issue',
            'method' => 'POST',
            'path' => '/erp/invoices/{id}/issue',
            'scope' => 'erp:write',
            'handler' => 'erp_api_invoices_issue',
            'dry_run' => true,
            'returns' => 'ErpInvoice',
            'summary' => 'Issue an invoice draft',
            'description' => 'Issues the draft: it takes the next number of the series, is posted to the account, moves stock and cannot be edited afterwards; a mistake is put right with a return or a cancellation. The figures are worked out again from the stored lines. Refused with 422 period_locked (date in a locked period) or credit_limit (past an enforced limit), with 409 zero_price (lines at 0, named) or invoice_not_draft. A foreign-currency draft without a rate takes its date\'s recorded rate. Try it with a dry run first.',
            'details' => 'What the store does on its own once an invoice is issued (e-mailing it to the customer, where that is switched on) happens as it does from the panel; sending it to the e-document provider is a call of its own, POST /erp/invoices/{id}/edocument. warnings names the lines in a unit of measure (240 m²) that moved a stock counted in pieces.',
            'params' => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
                array('name' => 'confirm_zero_price', 'in' => 'body', 'type' => 'bool', 'description' => 'true once the person confirmed that the lines which come to 0 before any discount are meant to be free, after a 409 zero_price, whose message names them.'),
            ),
        ),

        array(
            'id' => 'erp.invoices.cancel',
            'method' => 'POST',
            'path' => '/erp/invoices/{id}/cancel',
            'scope' => 'erp:write',
            'handler' => 'erp_api_invoices_cancel',
            'dry_run' => true,
            'returns' => 'ErpInvoice',
            'summary' => 'Cancel an issued invoice',
            'description' => 'Cancels an issued invoice or return for good: its movement on the account is reversed with an entry dated today, the stock goes back and the number stays used. Refused with 409 invoice_has_payments while money is allocated to it, 409 invoice_has_returns while a return stands against it, 409 invoice_at_provider once the e-document provider has it, and 422 period_locked when its date is locked. A draft answers 409 invoice_is_draft: delete it instead.',
            'details' => 'It cannot be undone. An invoice the e-document provider has is taken back from the panel\'s invoice screen, or corrected with a return. warnings names the lines in a unit of measure (240 m²) that moved a stock counted in pieces.',
            'params' => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
            ),
        ),

        array(
            'id' => 'erp.invoices.close_remainder',
            'method' => 'POST',
            'path' => '/erp/invoices/{id}/close-remainder',
            'scope' => 'erp_cash:write',
            'moves_money' => true,
            'handler' => 'erp_api_invoices_close_remainder',
            'dry_run' => true,
            'returns' => 'ErpInvoice',
            'summary' => 'Close the small remainder of an invoice',
            'description' => 'Gives up what is still open on an issued invoice, up to the largest remainder set in the accounting settings: one entry on the account dated today, allocated to the invoice, which then reads as paid. No till moves; the invoice and its tax do not change. 422 validation_failed when nothing is open, no limit is set or the amount is above it; 422 period_locked while today is locked. The owner must hold the ERP cash right.',
            'details' => 'It counts as given up in profit and loss, or as income on a purchase invoice. An invoice in another currency is compared at its own rate. A dry run answers with the amount that would be given up. It is taken back with reopen-remainder.',
            'params' => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
            ),
        ),

        array(
            'id' => 'erp.invoices.reopen_remainder',
            'method' => 'POST',
            'path' => '/erp/invoices/{id}/reopen-remainder',
            'scope' => 'erp_cash:write',
            'moves_money' => true,
            'handler' => 'erp_api_invoices_reopen_remainder',
            'dry_run' => true,
            'returns' => 'ErpInvoice',
            'summary' => 'Take a closed remainder of an invoice back',
            'description' => 'Turns the entry of a closed remainder round with an opposite one dated today and takes its allocation off, so the invoice is open again by that amount. Refused with 422 validation_failed when no closed remainder stands on the invoice, and with 422 period_locked when it was closed in a period that is locked now. The application owner must hold the ERP cash right.',
            'params' => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
            ),
        ),

        array(
            'id' => 'erp.invoices.free_over_allocated',
            'method' => 'POST',
            'path' => '/erp/invoices/{id}/free-over-allocated',
            'scope' => 'erp_cash:write',
            'handler' => 'erp_api_invoices_free_over_allocated',
            'dry_run' => true,
            'returns' => 'ErpAllocation',
            'summary' => 'Free the money a return left on an invoice',
            'description' => 'After a return an invoice can hold more money than it still asks for: its over_allocated. This lowers the allocations by it, so the money is unallocated on its receipts again. No till moves and no money is paid back. amount must be what can be freed now, or 422 validation_failed names that figure. An allocation dated in the locked period stays as it was filed; what comes off it is dated the first open day. The answer shows what is open on each receipt and on the invoice. The owner must hold the ERP cash right.',
            'params' => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
                array('name' => 'amount', 'in' => 'body', 'type' => 'money', 'min' => 1, 'required' => true, 'description' => 'Minor units of the invoice currency: over_allocated of the invoice, or of the receipt\'s settlement with receipt_id.'),
                array('name' => 'receipt_id', 'in' => 'body', 'type' => 'int', 'min' => 1, 'description' => 'Free only this receipt\'s part.'),
            ),
        ),

        array(
            'id' => 'erp.invoices.return',
            'method' => 'POST',
            'path' => '/erp/invoices/{id}/returns',
            'scope' => 'erp:write',
            'moves_money_path' => true,
            'handler' => 'erp_api_invoices_return',
            'dry_run' => true,
            'returns' => 'ErpInvoice',
            'status' => 201,
            'summary' => 'Raise a return against an invoice',
            'description' => 'Issues a return invoice (its own number, in the return series) for the lines and quantities given: the account is credited for a sale or debited for a purchase, and the goods go back to stock. Only undone by cancelling the return. Name each line by its id on the invoice (lines[].line_id) with its quantity, or send all true. A draft answers 409 invoice_is_draft, a cancelled invoice 409 invoice_cancelled; 422 period_locked for a locked date. Paying an order whose gift cards wait is closed to a sign-in connection (403 moves_money_closed).',
            'details' => 'The goods go back to stock the way the invoice moved them. A full return copies the invoice\'s figures to the kurus. Never more than was sold and not yet returned. The answer is the return. warnings names the lines in a unit of measure (240 m²) that moved a stock counted in pieces.',
            'params' => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
                array('name' => 'lines', 'in' => 'body', 'type' => 'list', 'max_items' => 200, 'of' => array('line_id' => 'integer', 'quantity' => 'number'), 'description' => 'Objects of {line_id, quantity}: the invoice line and how much of it comes back, as a decimal number. Lines left out do not come back, except a line below zero (a credit, from a product priced below zero): left out, it comes back with the goods in proportion and is in the answer. A quantity sent for it is kept. A return that would give back more than is left of the invoice, or less than nothing, answers 422 validation_failed.'),
                array('name' => 'all', 'in' => 'body', 'type' => 'bool', 'description' => 'true returns everything still returnable; lines is then left out.'),
                array('name' => 'issue_date', 'in' => 'body', 'type' => 'datetime', 'description' => 'The date of the return. Today when left out.'),
            ),
        ),

        array(
            'id' => 'erp.invoices.email',
            'method' => 'POST',
            'path' => '/erp/invoices/{id}/email',
            'scope' => 'erp:write',
            'handler' => 'erp_api_invoices_email',
            'dry_run' => true,
            'returns' => array('invoice_id' => 'integer', 'to' => 'string[]', 'official' => 'boolean', 'attachments' => 'string[]'),
            'summary' => 'E-mail an invoice',
            'description' => 'Sends an issued sales invoice or return to the customer with its PDF attached - the official copy once GİB has accepted the e-document - from the store\'s address, and records it with the invoice the way the panel does. Its list of hours goes along. An e-mail cannot be called back: try it with X-Dry-Run first; detail.attachments names the files. A draft, a cancelled document or a purchase invoice answers 409 invoice_not_sendable. A send the mail server refuses answers 503 and is recorded as failed.',
            'details' => 'attachments holds the file names as the recipient sees them: the invoice\'s own file and, when one goes with it, the list of hours; the rehearsal names those that would go, the answer of a send those that went. A list of hours that cannot be read answers 503 in both. warnings names the parts whose letters (Japanese, Thai) the PDF shows as empty boxes.',
            'params' => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
                array('name' => 'to', 'in' => 'body', 'type' => 'string', 'max_length' => 500, 'description' => 'Addresses, separated by commas. The account\'s invoice address, or its main address, when left out.'),
                array('name' => 'subject', 'in' => 'body', 'type' => 'string', 'max_length' => 255, 'description' => 'The store\'s default subject when left out.'),
                array('name' => 'message', 'in' => 'body', 'type' => 'string', 'max_length' => 5000, 'description' => 'The covering text. The store\'s default text when left out.'),
            ),
        ),

        array(
            'id' => 'erp.invoices.edocument.get',
            'method' => 'GET',
            'path' => '/erp/invoices/{id}/edocument',
            'scope' => 'erp:read',
            'handler' => 'erp_api_invoices_edocument_get',
            'file' => 'erp/api_edocument.php',
            'returns' => 'ErpInvoiceEdocument',
            'summary' => 'Read the state of an invoice\'s e-document',
            'description' => 'Where the e-invoice or e-archive document of an invoice stands, as the store last heard it (the provider is not asked: use refresh for that), its GİB number and ETTN, and whether it can be sent, handed to GİB or refreshed now. send_refusal is the code a send would be refused with and send_refusal_message says why.',
            'details' => 'status: none, queued, sending, created (a draft at the provider, not a legal document yet), sent, accepted, rejected, cancelled or error. message is the provider\'s last answer. is_test true: the provider is in its test environment.',
            'params' => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
            ),
        ),

        array(
            'id' => 'erp.invoices.edocument.send',
            'method' => 'POST',
            'path' => '/erp/invoices/{id}/edocument',
            'scope' => 'erp:write',
            'handler' => 'erp_api_invoices_edocument_send',
            'file' => 'erp/api_edocument.php',
            'dry_run' => true,
            'returns' => 'ErpInvoiceEdocument',
            'summary' => 'Send an invoice as an e-document',
            'description' => 'Sends an issued sales invoice to the store\'s e-document provider, as Send on the invoice screen, and on to GİB unless the store looks its drafts over first: status created is then a draft, which hand_over true hands to GİB. A document GİB has cannot be called back: dry run first. 409 edocument_already_sent, edocument_held, edocument_not_sendable, edocument_incomplete, edocument_date_refused, edocument_refused, edocument_not_handed_over (the draft stays), or edocument_unclear: the provider did not say; read the state, never just send again.',
            'details' => 'edocument_held: the provider keeps a draft or a record of it, so no second one is made (hand_over, or refresh). edocument_incomplete names the empty fields. edocument_date_refused: a later dated document has gone, the date is moved on the invoice screen. edocument_refused carries the provider\'s words. After edocument_unclear a document with an external_id is asked after with refresh; without one, a person looks at the provider. A dry run makes the same checks, asks no provider, and says in detail.reaches_gib whether the call would go as far as GİB.',
            'params' => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
                array('name' => 'hand_over', 'in' => 'body', 'type' => 'bool', 'description' => 'true hands the draft the provider keeps (status created) to GİB, as Hand to GİB on the invoice screen. Nothing new is made there.'),
                array('name' => 'confirm_unclear', 'in' => 'body', 'type' => 'bool', 'description' => 'true once a person looked at the provider and the document of a 409 edocument_unclear is not there. With hand_over: once it is known to be still a draft there. Left out, a send or a hand-over after an unanswered one is refused; a dry run refuses it the same way.'),
            ),
        ),

        array(
            'id' => 'erp.invoices.edocument.refresh',
            'method' => 'POST',
            'path' => '/erp/invoices/{id}/edocument/refresh',
            'scope' => 'erp:write',
            'moves_money_path' => true,
            'handler' => 'erp_api_invoices_edocument_refresh',
            'file' => 'erp/api_edocument.php',
            'dry_run' => true,
            'returns' => 'ErpInvoiceEdocument',
            'summary' => 'Ask the provider after an e-document',
            'description' => 'Asks the e-document provider where a sent invoice stands, as Ask After the Status on the invoice screen, and keeps the answer: status, GİB number and ETTN. A record the provider no longer holds frees the invoice to be sent again. 409 edocument_not_sent when the provider was never given one, 503 service_unavailable when it does not answer (what the store knows stays as it was). Paying an order whose gift cards wait is closed to a sign-in connection (403 moves_money_closed).',
            'details' => 'An invoice of several orders whose document Paraşüt issued a few minor units lower than its total has that difference closed when the answer is that it was issued. This can make the invoice paid, and its orders with it.',
            'params' => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
            ),
        ),

        array(
            'id' => 'erp.orders.invoice',
            'method' => 'POST',
            'path' => '/erp/orders/{order_id}/invoice',
            'scope' => 'erp:write',
            'moves_money_path' => true,
            'handler' => 'erp_api_orders_invoice',
            'dry_run' => true,
            'returns' => 'ErpInvoice',
            'status' => 201,
            'summary' => 'Issue the invoice of a store order',
            'description' => 'Issues the sales invoice of a complete order, dated today, the way the order screen does: the lines, shipping and fees as the customer was charged, posted to the customer\'s account (opened from the order when the customer has none). It takes a number and cannot be edited afterwards. An order has one invoice: one already invoiced answers 409 order_already_invoiced. Refused with 422 period_locked when today is in a locked period. Paying an order whose gift cards wait is closed to a sign-in connection (403 moves_money_closed).',
            'details' => 'An order the store marked as invoiced outside Pinegrap answers 409 order_invoiced_outside: its order screen issues the invoice, after asking. An order placed before the day the books start is invoiced as any other. An order\'s invoice is never stopped by a credit limit.',
            'params' => array(
                array('name' => 'order_id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
            ),
        ),

        /* ----- Repeating invoices ------------------------------------------ */

        array(
            'id' => 'erp.invoice_recurrences.list',
            'method' => 'GET',
            'path' => '/erp/invoice-recurrences',
            'scope' => 'erp:read',
            'handler' => 'erp_api_invoice_recurrences_list',
            'returns' => array('list' => 'ErpInvoiceRecurrence'),
            'summary' => 'List repeating invoices',
            'description' => 'Sales invoices set to be written again every month, three months, six months or year: from which invoice, the next date, whether each one is left as a draft or issued straight away, and the last one written. grand_total is what the next invoice comes to at today\'s tax rates (the source invoice\'s total once stopped). last_error says why the last date could not be written, when it could not, that a line kept its stored tax rate because its product is gone, or what a line in a unit of measure took from the stock. Cursor paged by id.',
            'params' => array_merge(array(
                array('name' => 'status', 'in' => 'query', 'type' => 'enum', 'values' => array('active', 'stopped')),
                array('name' => 'account_id', 'in' => 'query', 'type' => 'int', 'min' => 1),
            ), $paging),
        ),

        array(
            'id' => 'erp.invoices.recurrence',
            'method' => 'POST',
            'path' => '/erp/invoices/{id}/recurrence',
            'scope' => 'erp:write',
            'handler' => 'erp_api_invoices_recurrence',
            'dry_run' => true,
            'returns' => 'ErpInvoiceRecurrence',
            'status' => 201,
            'summary' => 'Repeat an issued invoice',
            'description' => 'Writes the same invoice again on a schedule, with the lines and prices it has now; a line at its product\'s tax rate takes the rate the product has on each day: as a draft to check, or issued straight away (then whatever the store does after an invoice is issued happens too). Only an issued sales invoice typed in the ERP repeats; an order\'s invoice does not. An invoice that already repeats answers 409 invoice_already_repeats: stop it first.',
            'params' => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
                array('name' => 'every_months', 'in' => 'body', 'type' => 'int', 'min' => 1, 'max' => 12, 'required' => true, 'description' => '1, 3, 6 or 12.'),
                array('name' => 'first_date', 'in' => 'body', 'type' => 'datetime', 'required' => true, 'description' => 'The date of the first new invoice, after this one\'s date. Later ones fall on the same day of the month.'),
                array('name' => 'end_date', 'in' => 'body', 'type' => 'datetime', 'description' => 'The last date it may write one. Runs until stopped when left out.'),
                array('name' => 'mode', 'in' => 'body', 'type' => 'enum', 'values' => array('draft', 'issue'), 'description' => 'draft when left out.'),
                array('name' => 'confirm_zero_price', 'in' => 'body', 'type' => 'bool', 'description' => 'With mode issue: true once the person confirmed that the lines which come to 0 before any discount are meant to be free, after a 409 zero_price, whose message names them.'),
            ),
        ),

        array(
            'id' => 'erp.invoice_recurrences.stop',
            'method' => 'POST',
            'path' => '/erp/invoice-recurrences/{id}/stop',
            'scope' => 'erp:write',
            'handler' => 'erp_api_invoice_recurrences_stop',
            'dry_run' => true,
            'returns' => 'ErpInvoiceRecurrence',
            'summary' => 'Stop a repeating invoice',
            'description' => 'No more invoices are written from it; the ones it wrote stay. A stopped one answers 409 recurrence_stopped and is not started again: repeat the invoice anew.',
            'params' => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
            ),
        ),

        /* ----- Receipts and payments --------------------------------------- */

        array(
            'id' => 'erp.receipts.list',
            'method' => 'GET',
            'path' => '/erp/receipts',
            'scope' => 'erp_cash:read',
            'handler' => 'erp_api_receipts_list',
            'returns' => array('list' => 'ErpReceipt'),
            'summary' => 'List receipts and payments',
            'description' => 'Money taken in from customers (direction collection) and paid out to suppliers (direction payment), each with the till it moved through and the invoices it was allocated to. A cancelled receipt stays in the list with cancelled true; the reversal that cancelled it is a till movement of its own and is not a receipt. held_deposit marks money that is to be given back: deposit_left is what is still held, unallocated is 0, and /allocate refuses it. Cursor paged by id, oldest first.',
            'details' => 'gives_back_receipt_id is the deposit a payment gives back, gives_back_receipt_number the number people see. In settlements, opening_line_id is above 0 and invoice_id 0 where the money is on a line of the account\'s opening balance; invoice_number is then the old document\'s number.',
            'params' => array_merge(array(
                array('name' => 'account_id', 'in' => 'query', 'type' => 'int', 'min' => 1),
                array('name' => 'cash_account_id', 'in' => 'query', 'type' => 'int', 'min' => 1, 'description' => 'The till or bank account, see /erp/cash-accounts.'),
                array('name' => 'number', 'in' => 'query', 'type' => 'string', 'max_length' => 32, 'description' => 'Exact match on the number of the receipt or payment, PGFR2026000000012 for example. One recorded before receipts were numbered has none.'),
                array('name' => 'direction', 'in' => 'query', 'type' => 'enum', 'values' => array('collection', 'payment')),
                array('name' => 'payment_method', 'in' => 'query', 'type' => 'enum', 'values' => array('cash', 'transfer', 'card', 'cheque', 'other')),
                array('name' => 'from', 'in' => 'query', 'type' => 'datetime', 'description' => 'Dated on or after this day.'),
                array('name' => 'to', 'in' => 'query', 'type' => 'datetime', 'description' => 'Dated on or before this day.'),
                array('name' => 'created_since', 'in' => 'query', 'type' => 'datetime', 'description' => 'Only receipts recorded at or after this moment.'),
            ), $paging),
        ),

        array(
            'id' => 'erp.receipts.get',
            'method' => 'GET',
            'path' => '/erp/receipts/{id}',
            'scope' => 'erp_cash:read',
            'handler' => 'erp_api_receipts_get',
            'returns' => 'ErpReceipt',
            'summary' => 'One receipt or payment',
            'params' => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
            ),
        ),

        array(
            'id' => 'erp.receipts.document',
            'method' => 'GET',
            'path' => '/erp/receipts/{id}/document',
            'scope' => 'erp_cash:read',
            'handler' => 'erp_api_receipts_document',
            'returns' => 'ErpDocument',
            'summary' => 'The paper of a receipt or a payment as a PDF',
            'description' => 'The same paper the receipt screen prints and e-mails, base64 encoded inside the JSON answer: a receipt for money taken in, a payment voucher for money paid out, with the documents the money was set against and what is left to pay on each. It is drawn from the books at every call and says as of which day, so it changes when the allocations do. The movement that sends a bounced cheque back pays nobody and answers 404. warnings names the parts whose letters (Japanese, Thai) the PDF shows as empty boxes.',
            'details' => 'A cancelled receipt keeps its paper, which says that it was cancelled and on which day. The paper of a bounced cheque says that the cheque was returned unpaid. A deposit to be given back says how much of it is still held.',
            'params' => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
            ),
        ),

        array(
            'id' => 'erp.receipts.email',
            'method' => 'POST',
            'path' => '/erp/receipts/{id}/email',
            'scope' => 'erp_cash:write',
            'handler' => 'erp_api_receipts_email',
            'dry_run' => true,
            'returns' => array('receipt_id' => 'integer', 'to' => 'string[]'),
            'summary' => 'E-mail the paper of a receipt or a payment',
            'description' => 'Sends the paper to the customer or the supplier as a PDF, from the store\'s address, and records it with the receipt the way the panel does. No till moves. A cancelled receipt answers 409 receipt_not_sendable. An e-mail cannot be called back: try it with X-Dry-Run first, whose detail names the addresses. A send the mail server refuses answers 503 and is recorded as failed. The application owner must hold the ERP cash right. warnings names the parts whose letters (Japanese, Thai) the PDF shows as empty boxes.',
            'details' => 'The movement that sends a bounced cheque back has no paper and answers 404; the one it undoes is sent, and says that the cheque was returned unpaid. Send an Idempotency-Key so a retried call does not write to the customer twice.',
            'params' => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
                array('name' => 'to', 'in' => 'body', 'type' => 'string', 'max_length' => 500, 'description' => 'Addresses, separated by commas. The account\'s main address, or its invoice address when it has no other, when left out.'),
                array('name' => 'subject', 'in' => 'body', 'type' => 'string', 'max_length' => 255, 'description' => 'The store\'s default subject when left out.'),
                array('name' => 'message', 'in' => 'body', 'type' => 'string', 'max_length' => 5000, 'description' => 'The covering text. A line that says the money was received or paid when left out.'),
            ),
        ),

        array(
            'id' => 'erp.receipts.create',
            'method' => 'POST',
            'path' => '/erp/receipts',
            'scope' => 'erp_cash:write',
            'moves_money' => true,
            'handler' => 'erp_api_receipts_create',
            'dry_run' => true,
            'returns' => 'ErpReceipt',
            'status' => 201,
            'summary' => 'Record a receipt or a payment',
            'description' => 'Writes the money into a till and onto the account in one transaction, the way the receipt screen does. invoice_id closes that invoice with this money: never more than it is short of is allocated, the rest stays on the account; the invoice must belong to the account, be open, and for a collection be a sales invoice. The application owner must hold the ERP cash right. A dry run makes every check, the period lock and what the invoice still owes included, and writes nothing.',
            'details' => 'Cash that is the open amount of a sales invoice rounded to the smallest coin of its currency closes the invoice in full; cash_rounding of the answer is the difference. A bank feed or a marketplace settlement report can post what arrived. Send an Idempotency-Key: a bank line posted twice is a balance nobody can reconcile.',
            'params' => array(
                array('name' => 'account_id', 'in' => 'body', 'type' => 'int', 'min' => 1, 'required' => true),
                array('name' => 'cash_account_id', 'in' => 'body', 'type' => 'int', 'min' => 1, 'required' => true, 'description' => 'The till or bank account the money moved through.'),
                array('name' => 'amount', 'in' => 'body', 'type' => 'money', 'min' => 1, 'required' => true, 'description' => 'Minor units, greater than zero, in the till currency.'),
                array('name' => 'direction', 'in' => 'body', 'type' => 'enum', 'values' => array('collection', 'payment'), 'description' => 'collection takes money in from a customer; payment pays a supplier. collection when left out.'),
                array('name' => 'date', 'in' => 'body', 'type' => 'datetime', 'description' => 'The day of the movement. Today when left out.'),
                array('name' => 'payment_method', 'in' => 'body', 'type' => 'enum', 'values' => array('cash', 'transfer', 'card', 'cheque', 'other'), 'description' => 'transfer when left out.'),
                array('name' => 'description', 'in' => 'body', 'type' => 'string', 'max_length' => 255, 'description' => 'What the bank line or the report said. Shows on the statement.'),
                array('name' => 'invoice_id', 'in' => 'body', 'type' => 'int', 'min' => 1, 'description' => 'The invoice to close with this money.'),
                array('name' => 'held_deposit', 'in' => 'body', 'type' => 'bool', 'description' => 'true for a deposit that is to be given back: it covers no invoice, so invoice_id is refused with it. It is given back or set against an invoice in the panel.'),
                array('name' => 'currency', 'in' => 'body', 'type' => 'string', 'max_length' => 3, 'description' => 'The till currency, with exchange_rate against the store currency. With foreign currency switched off only the currency of the invoice named by invoice_id is taken; left out, the money is in that currency.'),
                array('name' => 'exchange_rate', 'in' => 'body', 'type' => 'decimal', 'min' => 0, 'description' => 'Store currency per one unit of currency. Required when currency is not the store currency; with foreign currency switched off the rate of the invoice is used when left out.'),
            ),
        ),

        array(
            'id' => 'erp.receipts.cancel',
            'method' => 'POST',
            'path' => '/erp/receipts/{id}/cancel',
            'scope' => 'erp_cash:write',
            'moves_money' => true,
            'handler' => 'erp_api_receipts_cancel',
            'dry_run' => true,
            'returns' => 'ErpReceipt',
            'summary' => 'Cancel a receipt or a payment',
            'description' => 'Reverses the movement rather than deleting it: the till and the account each get the opposite entry dated today, and every invoice the receipt had closed is open again by that amount. A receipt already cancelled is refused. A cheque or note movement answers 409 receipt_belongs_to_cheque: it changes only by the cheque\'s steps. A dry run makes every check and its detail lists the invoices that would open again.',
            'details' => 'The receipt then answers with cancelled true. The cheque movements meant are the one that took it in or gave it, and the one that passed it on or sent it back. The reason is kept on the reversal, the way the panel asks for it.',
            'params' => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
                array('name' => 'reason', 'in' => 'body', 'type' => 'string', 'max_length' => 200, 'required' => true, 'description' => 'Why it is cancelled: a bank line posted twice, the wrong account.'),
            ),
        ),

        array(
            'id' => 'erp.receipts.allocate',
            'method' => 'POST',
            'path' => '/erp/receipts/{id}/allocate',
            'scope' => 'erp_cash:write',
            'moves_money_path' => true,
            'handler' => 'erp_api_receipts_allocate',
            'dry_run' => true,
            'returns' => 'ErpAllocation',
            'summary' => 'Put a recorded receipt on invoices',
            'description' => 'Says which open invoices a receipt or payment already recorded pays: its unallocated money is put on each invoice listed, all of them or none. No till moves. An invoice must be issued, open, of the same account and in the receipt\'s currency, a sales invoice for a collection and a purchase invoice for a payment; no amount may pass what the invoice is short of or the receipt has left. The owner must hold the ERP cash right. Paying an order whose gift cards wait is closed to a sign-in connection (403 moves_money_closed).',
            'details' => 'An amount comes on top of what the receipt already holds on that invoice. A cancelled receipt and one of a bounced cheque are refused. Use it for one payment over several invoices, or for money that came before its invoice. The answer shows what stays open on the receipt and each invoice. A refusal names the line, as in allocations[1].amount.',
            'params' => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
                array('name' => 'allocations', 'in' => 'body', 'type' => 'list', 'max_items' => ERP_API_ALLOCATIONS_MAX, 'required' => true, 'of' => array(
                    'invoice_id' => 'integer',
                    'amount' => 'integer',
                ), 'description' => 'One or more of {invoice_id, amount}, amount in minor units of the receipt currency; each invoice once.'),
            ),
        ),

        array(
            'id' => 'erp.receipts.unallocate',
            'method' => 'POST',
            'path' => '/erp/receipts/{id}/unallocate',
            'scope' => 'erp_cash:write',
            'handler' => 'erp_api_receipts_unallocate',
            'dry_run' => true,
            'returns' => 'ErpAllocation',
            'summary' => 'Take a receipt off an invoice',
            'description' => 'Removes the receipt\'s allocation to one invoice: the money is unallocated on the receipt again and the invoice is open by that amount. The receipt itself stays and no till moves. orders_waiting lists the store orders that wait for their payment again because of it. 422 validation_failed when the receipt is not on that invoice or the invoice is cancelled. An allocation dated in the locked period stays as it was filed and is taken back on the first open day. The owner must hold the ERP cash right.',
            'params' => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
                array('name' => 'invoice_id', 'in' => 'body', 'type' => 'int', 'min' => 1, 'required' => true, 'description' => 'The invoice to take the receipt off, from its settlements.'),
            ),
        ),

        /* ----- Tills ------------------------------------------------------- */

        array(
            'id' => 'erp.cash_accounts.list',
            'method' => 'GET',
            'path' => '/erp/cash-accounts',
            'scope' => 'erp_cash:read',
            'handler' => 'erp_api_cash_accounts_list',
            'returns' => array('list' => 'ErpCashAccount'),
            'summary' => 'List tills and bank accounts',
            'description' => 'Where money is kept, with the live balance of each. An integration reads this once to learn the cash_account_id it posts receipts to. A bank account has an iban or, in a country without the IBAN, an account_number: the other one is empty. routing_code is the bank\'s local code as written and routing_code_label what the store\'s country calls it (routing number, BSB, IFSC, sort code), swift_code its BIC.',
            'params' => array(
                array('name' => 'active', 'in' => 'query', 'type' => 'bool', 'description' => 'Limit to active or inactive tills. Both when left out.'),
            ),
        ),

        array(
            'id' => 'erp.cash_transfers.create',
            'method' => 'POST',
            'path' => '/erp/cash-transfers',
            'scope' => 'erp_cash:write',
            'moves_money' => true,
            'handler' => 'erp_api_cash_transfers_create',
            'dry_run' => true,
            'returns' => 'ErpCashTransfer',
            'status' => 201,
            'summary' => 'Move money between two tills',
            'description' => 'Records a transfer the way the Cash and Bank screen does: the amount leaves one till and arrives in the other on the same day, and no account changes. Both tills must be active. Two tills in two currencies need amount_received too; what the rate did between them is exchange_difference, in the store currency. The day cannot be in a locked period. The application owner must hold the ERP cash right. A transfer is not cancelled: a wrong one is put right with a transfer the other way, the two amounts swapped.',
            'details' => 'Examples: cash taken to the bank, a card settlement moved to the current account. Send an Idempotency-Key so a retried request does not move the money twice.',
            'params' => array(
                array('name' => 'from_cash_account_id', 'in' => 'body', 'type' => 'int', 'min' => 1, 'required' => true, 'description' => 'The till the money leaves.'),
                array('name' => 'to_cash_account_id', 'in' => 'body', 'type' => 'int', 'min' => 1, 'required' => true, 'description' => 'The till the money arrives in.'),
                array('name' => 'amount', 'in' => 'body', 'type' => 'money', 'min' => 1, 'required' => true, 'description' => 'Minor units that left, greater than zero, in the From till\'s currency.'),
                array('name' => 'amount_received', 'in' => 'body', 'type' => 'money', 'min' => 1, 'description' => 'Minor units that arrived, in the To till\'s currency. Required when the two tills are in different currencies; in one currency leave it out or send the same amount.'),
                array('name' => 'date', 'in' => 'body', 'type' => 'datetime', 'description' => 'The day of the transfer. Today when left out.'),
                array('name' => 'description', 'in' => 'body', 'type' => 'string', 'max_length' => 255, 'description' => 'Shows on both tills\' movements.'),
                array('name' => 'exchange_rate', 'in' => 'body', 'type' => 'decimal', 'min' => 0, 'description' => 'Store currency per one unit of the tills\' currency, used only in one foreign currency when no rate is recorded for the day.'),
            ),
        ),

        /* ----- Delivery notes ---------------------------------------------- */

        array(
            'id' => 'erp.waybills.list',
            'method' => 'GET',
            'path' => '/erp/waybills',
            'scope' => 'erp:read',
            'handler' => 'erp_api_waybills_list',
            'returns' => array('list' => 'ErpWaybill'),
            'summary' => 'List delivery notes',
            'description' => 'Internal delivery notes (sevk irsaliyesi) with their lines, the order and the invoice they belong to. Cursor paged by the moment the record last changed.',
            'params' => array_merge(array(
                array('name' => 'account_id', 'in' => 'query', 'type' => 'int', 'min' => 1),
                array('name' => 'order_id', 'in' => 'query', 'type' => 'int', 'min' => 1),
                array('name' => 'invoice_id', 'in' => 'query', 'type' => 'int', 'min' => 1),
                array('name' => 'status', 'in' => 'query', 'type' => 'enum', 'values' => array('issued', 'cancelled')),
                array('name' => 'shipped_from', 'in' => 'query', 'type' => 'datetime', 'description' => 'Ship date on or after this day.'),
                array('name' => 'shipped_to', 'in' => 'query', 'type' => 'datetime', 'description' => 'Ship date on or before this day.'),
                array('name' => 'updated_since', 'in' => 'query', 'type' => 'datetime'),
            ), $paging),
        ),

        array(
            'id' => 'erp.waybills.get',
            'method' => 'GET',
            'path' => '/erp/waybills/{id}',
            'scope' => 'erp:read',
            'handler' => 'erp_api_waybills_get',
            'returns' => 'ErpWaybill',
            'summary' => 'One delivery note',
            'params' => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
            ),
        ),

        array(
            'id' => 'erp.waybills.document',
            'method' => 'GET',
            'path' => '/erp/waybills/{id}/document',
            'scope' => 'erp:read',
            'handler' => 'erp_api_waybills_document',
            'returns' => 'ErpDocument',
            'summary' => 'The delivery note as a PDF',
            'description' => 'The printed note, the same file the panel downloads, base64 encoded inside the JSON answer. A cancelled note prints with its cancellation mark. warnings names the parts whose letters (Japanese, Thai) the PDF shows as empty boxes.',
            'params' => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
            ),
        ),

        array(
            'id' => 'erp.waybills.create',
            'method' => 'POST',
            'path' => '/erp/waybills',
            'scope' => 'erp:write',
            'handler' => 'erp_api_waybills_create',
            'dry_run' => true,
            'returns' => 'ErpWaybill',
            'status' => 201,
            'summary' => 'Write a delivery note',
            'description' => 'Writes a delivery note with the next number of its series; it carries goods, no money. One of three: invoice_id (an issued sales invoice), order_id (an order), or account_id with lines typed by hand; lines sent replace what the invoice or order gives. An empty recipient is the account at its card\'s address. One note per typed invoice, or per part sent to an order\'s address (ship_to_id). Nothing left: 409 order_already_shipped or invoice_already_shipped. A draft, cancelled or purchase invoice answers 409 invoice_not_shippable. Try it with a dry run first.',
            'details' => 'invoice_id brings its account, lines, carrier and shipment date; an invoice written from an order ships as that order\'s note, with the invoice attached. An invoice that stands for several orders answers 422 on order_id: send the order whose goods leave. order_id brings its customer\'s account (opened from the customer record when there is none), the items that go to the address and are on no note of it yet, that address and the carrier and ship date the order screen recorded for it. When some units are recorded as sent and others are not, the note lists those that were sent; when nothing is, all that are still to go. lines may list fewer; more than is left, or a product that was not ordered for the address, answers 422 on lines with the figures. The notes of an address together never list more than was ordered less what was refunded before it was sent. Where nothing is left, the 409 names the notes that hold the units. Goods whose proof the buyer has not approved yet are left off; 409 proof_not_approved, in a dry run too, when they are all that is left or lines names them: write the note once the proof is approved, or once the units were shipped all the same with a reason. Units that are not in the shop yet, on pre-order or on back order, are left off the same way: 409 goods_not_in_shop when they are all that is left or lines names them, and the rest goes on another note once it has come; a counter sale takes its one note when all of it is there. A cancelled note gives its units back; a return of delivered goods does not. An address whose units are not known (an order older than 90 days with nothing recorded as sent) and a counter sale take one note. An order that goes to several addresses answers 422 ship_to_required without ship_to_id. An item without an address is then on no note. A donation is on no note at all: an order or an invoice of nothing but donations answers 409 no_goods, as does an address whose goods were all refunded before they were sent. An order none of whose items has an address (a counter sale, a store without shipping) takes one note with all its items, at the account\'s address. A note answers the ship_to_id it is for, 0 when it is bound to no address: typed by hand, for an invoice without an order, for an order without an address, or written for a whole order before notes were per address - a whole order\'s note answers 409 for every address until it is cancelled. Announced as erp.waybill.created.',
            'params' => array(
                array('name' => 'invoice_id', 'in' => 'body', 'type' => 'int', 'min' => 1, 'description' => 'The issued sales invoice the goods were sold on.'),
                array('name' => 'order_id', 'in' => 'body', 'type' => 'int', 'min' => 1, 'description' => 'The order whose goods go out.'),
                array('name' => 'ship_to_id', 'in' => 'body', 'type' => 'int', 'min' => 1, 'description' => 'Which shipping address, from the shipments block of GET /orders/{id}; with order_id, or with the invoice of an order. Optional while the order\'s goods go to one address; required when they go to several.'),
                array('name' => 'account_id', 'in' => 'body', 'type' => 'int', 'min' => 1, 'description' => 'The account the goods go to, for a note typed without an invoice or an order; lines are then required. Not sent with invoice_id or order_id, which bring their own.'),
                array('name' => 'issue_date', 'in' => 'body', 'type' => 'datetime', 'description' => 'The note\'s date. Today when left out.'),
                array('name' => 'ship_date', 'in' => 'body', 'type' => 'datetime', 'description' => 'The day the goods leave. The note\'s date when left out, or what the order or invoice recorded.'),
                array('name' => 'ship_time', 'in' => 'body', 'type' => 'string', 'max_length' => 5, 'description' => 'The hour the goods leave, HH:MM.'),
                array('name' => 'carrier_title', 'in' => 'body', 'type' => 'string', 'max_length' => 255),
                array('name' => 'carrier_tax_number', 'in' => 'body', 'type' => 'string', 'max_length' => 32, 'description' => 'For a Turkish store a VKN or TCKN (10 or 11 digits).'),
                array('name' => 'plate', 'in' => 'body', 'type' => 'string', 'max_length' => 20),
                array('name' => 'driver_name', 'in' => 'body', 'type' => 'string', 'max_length' => 100),
                array('name' => 'driver_id_number', 'in' => 'body', 'type' => 'string', 'max_length' => 32, 'description' => 'Printed on the note; never sent back by the API. For a Turkish store an 11-digit TCKN.'),
                array('name' => 'ship_to_title', 'in' => 'body', 'type' => 'string', 'max_length' => 255),
                array('name' => 'ship_to_address', 'in' => 'body', 'type' => 'string', 'max_length' => 255),
                array('name' => 'ship_to_district', 'in' => 'body', 'type' => 'string', 'max_length' => 100),
                array('name' => 'ship_to_city', 'in' => 'body', 'type' => 'string', 'max_length' => 100),
                array('name' => 'ship_to_state', 'in' => 'body', 'type' => 'string', 'max_length' => 100, 'description' => 'Not kept in Turkey, where the province is the city.'),
                array('name' => 'ship_to_country', 'in' => 'body', 'type' => 'string', 'max_length' => 2, 'description' => 'ISO 3166-1 alpha-2. The store\'s own country when left out.'),
                array('name' => 'notes', 'in' => 'body', 'type' => 'string', 'max_length' => 5000),
                array('name' => 'lines', 'in' => 'body', 'type' => 'list', 'max_items' => 200, 'of' => array(
                    'product_id' => 'integer',
                    'description' => 'string',
                    'quantity' => 'number',
                    'unit' => 'string',
                ), 'description' => 'The goods, in order. quantity is a decimal number written with a point (1.5), 1 when left out. product_id ties the line to a product, whose name fills description when it is left out; without a product description is required. unit is the UN/ECE unit code, C62 (piece) when left out; for an order, a line in a unit of weight or measure (KGM, LTR) takes all that is left of its product.'),
            ),
        ),

        array(
            'id' => 'erp.waybills.cancel',
            'method' => 'POST',
            'path' => '/erp/waybills/{id}/cancel',
            'scope' => 'erp:write',
            'handler' => 'erp_api_waybills_cancel',
            'dry_run' => true,
            'returns' => 'ErpWaybill',
            'summary' => 'Cancel a delivery note',
            'description' => 'Cancels the note for good: it keeps its number, prints with its cancellation mark, and its order or invoice can be shipped on a new note. It cannot be undone. A note that has been invoiced answers 409 waybill_invoiced (the invoice is what to cancel or return), one already cancelled 409 waybill_cancelled. Announced as erp.waybill.cancelled.',
            'params' => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
            ),
        ),

        array(
            'id' => 'erp.waybills.invoice',
            'method' => 'POST',
            'path' => '/erp/waybills/{id}/invoice',
            'scope' => 'erp:write',
            'moves_money_path' => true,
            'handler' => 'erp_api_waybills_invoice',
            'dry_run' => true,
            'returns' => 'ErpInvoice',
            'status' => array(201, 200),
            'summary' => 'Invoice a delivery note',
            'description' => 'Bills the goods on the note. A note written for an order is billed the way the order is: the order\'s invoice is issued dated today (refused for the reasons POST /erp/orders/{order_id}/invoice gives, 422 period_locked among them), or the note is tied to the order\'s existing invoice (200). A note typed by hand becomes an invoice draft: finish the prices, then POST /erp/invoices/{id}/issue. 409 waybill_invoiced or waybill_cancelled. Paying an order whose gift cards wait is closed to a sign-in connection (403 moves_money_closed). The answer is the invoice.',
            'details' => 'Issuing the order\'s invoice takes a number. The draft of a hand-typed note carries its lines and the catalogue prices where a product is known. A new invoice answers 201.',
            'params' => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
            ),
        ),

        /* ----- Expenses ---------------------------------------------------- */

        array(
            'id' => 'erp.expense_categories.list',
            'method' => 'GET',
            'path' => '/erp/expense-categories',
            'scope' => 'erp:read',
            'handler' => 'erp_api_expense_categories_list',
            'returns' => array('list' => 'ErpExpenseCategory'),
            'summary' => 'List expense categories',
            'description' => 'The categories an expense is filed under (rent, fuel, software and the like), in the order the panel offers them. An integration reads this once to learn the category_id it records expenses with; a category that is not active is kept for the expenses already in it and offered for no new one.',
            'params' => array(
                array('name' => 'active', 'in' => 'query', 'type' => 'bool', 'description' => 'Limit to active or inactive categories. Both when left out.'),
            ),
        ),

        array(
            'id' => 'erp.expenses.list',
            'method' => 'GET',
            'path' => '/erp/expenses',
            'scope' => 'erp:read',
            'handler' => 'erp_api_expenses_list',
            'returns' => array('list' => 'ErpExpense'),
            'summary' => 'List expenses',
            'description' => 'Receipts for rent, fuel, subscriptions and the like: the costs that are not purchase invoices from an account. Each carries its figures in its own currency and in the store currency, whether its VAT is taken back, how it was paid and whether a picture or PDF of the receipt is kept. A cancelled expense stays in the list with status cancelled. Cursor paged by the moment the record last changed, so updated_since plus the cursor keeps an accounting integration in step: paying or cancelling an expense changes it.',
            'params' => array_merge(array(
                array('name' => 'category_id', 'in' => 'query', 'type' => 'int', 'min' => 1),
                array('name' => 'status', 'in' => 'query', 'type' => 'enum', 'values' => array('unpaid', 'paid', 'cancelled'), 'description' => 'unpaid means recorded and left to pay later.'),
                array('name' => 'search', 'in' => 'query', 'type' => 'string', 'max_length' => 190, 'description' => 'Matches the supplier, its tax number, the receipt number or the description.'),
                array('name' => 'from', 'in' => 'query', 'type' => 'datetime', 'description' => 'Expense date on or after this day.'),
                array('name' => 'to', 'in' => 'query', 'type' => 'datetime', 'description' => 'Expense date on or before this day.'),
                array('name' => 'updated_since', 'in' => 'query', 'type' => 'datetime', 'description' => 'Only expenses changed at or after this moment.'),
            ), $paging),
        ),

        array(
            'id' => 'erp.expenses.get',
            'method' => 'GET',
            'path' => '/erp/expenses/{id}',
            'scope' => 'erp:read',
            'handler' => 'erp_api_expenses_get',
            'returns' => 'ErpExpense',
            'summary' => 'One expense',
            'params' => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
            ),
        ),

        array(
            'id' => 'erp.expenses.receipt',
            'method' => 'GET',
            'path' => '/erp/expenses/{id}/receipt',
            'scope' => 'erp:read',
            'handler' => 'erp_api_expenses_receipt',
            'returns' => 'ErpDocument',
            'summary' => 'The receipt file of an expense',
            'description' => 'The picture (JPG, PNG, GIF, WEBP) or PDF kept with the expense, base64 encoded inside the JSON answer; content_type says which. When the receipt was replaced this is the file in use; the earlier one stays in the panel. 404 when no file is kept.',
            'params' => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
            ),
        ),

        array(
            'id' => 'erp.expenses.create',
            'method' => 'POST',
            'path' => '/erp/expenses',
            'scope' => 'erp:write',
            'moves_money_path' => true,
            'handler' => 'erp_api_expenses_create',
            'dry_run' => true,
            'returns' => 'ErpExpense',
            'status' => 201,
            'summary' => 'Record an expense',
            'description' => 'Records one expense the way the panel\'s form does. amount is the receipt\'s total, VAT included unless includes_tax is false; tax_amount, when sent, wins over the VAT worked out from tax_rate. The date cannot be after today or in a locked period. cash_account_id records it as paid from that till in the same call (erp_cash:write scope, the owner\'s ERP cash right, a till in the expense\'s currency); otherwise it is left to pay, with due_date. Paying on the spot is closed to an app connected by sign-in over MCP (403 moves_money_closed). A dry run makes every check.',
            'details' => 'receipt_base64 at most 10 MB, checked before writing. tax_amount wins provided the rate could give it. A dry run checks the payment of one paid on the spot and the receipt file too, and its detail gives the figures it would write. Send an Idempotency-Key: a receipt posted twice is a cost counted twice. With on_behalf the amounts and the VAT stay as the receipt prints them, and tax_deductible is stored as false whatever was sent; 503 service_unavailable before the database update that adds the field.',
            'params' => array(
                array('name' => 'date', 'in' => 'body', 'type' => 'datetime', 'required' => true, 'description' => 'The day on the receipt. Not after today.'),
                array('name' => 'category_id', 'in' => 'body', 'type' => 'int', 'min' => 1, 'required' => true, 'description' => 'An active category, see /erp/expense-categories.'),
                array('name' => 'amount', 'in' => 'body', 'type' => 'money', 'min' => 1, 'required' => true, 'description' => 'Minor units, greater than zero, in the expense currency. The total with VAT unless includes_tax is false.'),
                array('name' => 'includes_tax', 'in' => 'body', 'type' => 'bool', 'description' => 'Whether amount includes the VAT. On by default: a receipt prints its total.'),
                array('name' => 'tax_rate', 'in' => 'body', 'type' => 'decimal', 'min' => 0, 'max' => 99.999, 'description' => 'VAT rate in percent, 20 for 20%. 0 when left out.'),
                array('name' => 'tax_amount', 'in' => 'body', 'type' => 'money', 'min' => 0, 'description' => 'The VAT as printed on the receipt, in minor units. Worked out from the rate when left out.'),
                array('name' => 'tax_only', 'in' => 'body', 'type' => 'bool', 'description' => 'The whole amount is VAT paid at customs, on a paper with no goods: net 0, tax_rate above 0, includes_tax not read. Not for customs duty, nor for VAT declared on the return (postponed accounting, reverse charge). Off by default.'),
                array('name' => 'tax_deductible', 'in' => 'body', 'type' => 'bool', 'description' => 'Whether the store takes the VAT back. When left out, the category decides (on unless the category is marked otherwise); off makes the VAT part of the cost and keeps it out of the deductible VAT the accountant gets.'),
                array('name' => 'on_behalf', 'in' => 'body', 'type' => 'bool', 'description' => 'Paid on the customer\'s behalf: a fee, a duty or a charge the store passes on without earning on it. Left out, the category decides. Its VAT is never deductible.'),
                array('name' => 'supplier', 'in' => 'body', 'type' => 'string', 'max_length' => 255, 'description' => 'Who the receipt is from.'),
                array('name' => 'supplier_tax_number', 'in' => 'body', 'type' => 'string', 'max_length' => 32, 'description' => 'The supplier\'s tax or identity number, checked like an account\'s.'),
                array('name' => 'document_no', 'in' => 'body', 'type' => 'string', 'max_length' => 64, 'description' => 'The receipt or document number.'),
                array('name' => 'description', 'in' => 'body', 'type' => 'string', 'max_length' => 255),
                array('name' => 'due_date', 'in' => 'body', 'type' => 'datetime', 'description' => 'For an expense left to pay: the day it is due.'),
                array('name' => 'currency', 'in' => 'body', 'type' => 'string', 'max_length' => 3, 'description' => 'Only with foreign currency switched on: the receipt currency, with exchange_rate against the store currency. The store currency when left out.'),
                array('name' => 'exchange_rate', 'in' => 'body', 'type' => 'decimal', 'min' => 0, 'description' => 'Store currency per one unit of currency. Required when currency is not the store currency.'),
                array('name' => 'cash_account_id', 'in' => 'body', 'type' => 'int', 'min' => 1, 'description' => 'Pay it now, from this till or bank account.'),
                array('name' => 'payment_method', 'in' => 'body', 'type' => 'enum', 'values' => array('cash', 'transfer', 'card', 'cheque', 'other'), 'description' => 'With cash_account_id. cash when left out.'),
                array('name' => 'paid_date', 'in' => 'body', 'type' => 'datetime', 'description' => 'With cash_account_id: the day it was paid, not before the expense date and not after today. The expense date when left out.'),
                array('name' => 'receipt_base64', 'in' => 'body', 'type' => 'string', 'description' => 'A picture (JPG, PNG, GIF, WEBP) or PDF of the receipt, base64 encoded. The type is read from the bytes.'),
            ),
        ),

        array(
            'id' => 'erp.expenses.update',
            'method' => 'POST',
            'also_accepts' => array('PATCH'),
            'path' => '/erp/expenses/{id}',
            'scope' => 'erp:write',
            'handler' => 'erp_api_expenses_update',
            'dry_run' => true,
            'returns' => 'ErpExpense',
            'summary' => 'Change an expense',
            'description' => 'Changes only the fields sent. A paid expense keeps its date and its figures - they are what left the till - so on one only category_id, supplier, supplier_tax_number, document_no, description, tax_deductible and on_behalf can change; sending the others is refused. A cancelled expense, or one dated in a locked period, is not changed. Sending amount alone keeps includes_tax on and works the VAT out again from the rate. A dry run makes every check and its detail names the fields that would change. PATCH is accepted beside POST.',
            'params' => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
                array('name' => 'date', 'in' => 'body', 'type' => 'datetime'),
                array('name' => 'category_id', 'in' => 'body', 'type' => 'int', 'min' => 1),
                array('name' => 'amount', 'in' => 'body', 'type' => 'money', 'min' => 1, 'description' => 'Minor units, greater than zero.'),
                array('name' => 'includes_tax', 'in' => 'body', 'type' => 'bool'),
                array('name' => 'tax_rate', 'in' => 'body', 'type' => 'decimal', 'min' => 0, 'max' => 99.999),
                array('name' => 'tax_amount', 'in' => 'body', 'type' => 'money', 'min' => 0, 'nullable' => true, 'description' => 'null or an empty value works it out again from the rate.'),
                array('name' => 'tax_only', 'in' => 'body', 'type' => 'bool', 'description' => 'true makes the whole amount VAT paid at customs, false splits the total by the rate again. Kept as it is when left out; refused on one that repeats.'),
                array('name' => 'tax_deductible', 'in' => 'body', 'type' => 'bool'),
                array('name' => 'on_behalf', 'in' => 'body', 'type' => 'bool', 'description' => 'While it is on, tax_deductible is false whatever was sent; switched off, tax_deductible stays false until it is sent.'),
                array('name' => 'supplier', 'in' => 'body', 'type' => 'string', 'max_length' => 255),
                array('name' => 'supplier_tax_number', 'in' => 'body', 'type' => 'string', 'max_length' => 32),
                array('name' => 'document_no', 'in' => 'body', 'type' => 'string', 'max_length' => 64),
                array('name' => 'description', 'in' => 'body', 'type' => 'string', 'max_length' => 255),
                array('name' => 'due_date', 'in' => 'body', 'type' => 'datetime', 'nullable' => true, 'description' => 'null or an empty value clears it.'),
                array('name' => 'exchange_rate', 'in' => 'body', 'type' => 'decimal', 'min' => 0),
            ),
        ),

        array(
            'id' => 'erp.expenses.pay',
            'method' => 'POST',
            'path' => '/erp/expenses/{id}/pay',
            'scope' => 'erp_cash:write',
            'moves_money' => true,
            'handler' => 'erp_api_expenses_pay',
            'dry_run' => true,
            'returns' => 'ErpExpense',
            'summary' => 'Pay an expense',
            'description' => 'Pays an expense that was left to pay: the money leaves the till in the same transaction that marks the expense paid, the way the expense screen does it. The till must be kept in the expense\'s currency; the day cannot be before the expense, after today or in a locked period. The application owner must hold the ERP cash right. An expense that is not waiting to be paid is refused. A dry run makes every check, the period lock and the till included, and pays nothing.',
            'params' => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
                array('name' => 'cash_account_id', 'in' => 'body', 'type' => 'int', 'min' => 1, 'required' => true, 'description' => 'The till or bank account it is paid from.'),
                array('name' => 'payment_method', 'in' => 'body', 'type' => 'enum', 'values' => array('cash', 'transfer', 'card', 'cheque', 'other'), 'description' => 'cash when left out.'),
                array('name' => 'date', 'in' => 'body', 'type' => 'datetime', 'description' => 'The day it was paid. Today when left out.'),
            ),
        ),

        array(
            'id' => 'erp.expenses.cancel',
            'method' => 'POST',
            'path' => '/erp/expenses/{id}/cancel',
            'scope' => 'erp:write',
            'moves_money_path' => true,
            'handler' => 'erp_api_expenses_cancel',
            'dry_run' => true,
            'returns' => 'ErpExpense',
            'summary' => 'Cancel an expense',
            'description' => 'Cancels rather than deletes: the expense stays with status cancelled and counts for nothing. A paid one gets its money back into the till with a movement dated today, which also needs the erp_cash:write scope and the owner\'s ERP cash right. Cancelling a paid one is closed to an app connected by sign-in over MCP (403 moves_money_closed): the person does it in the site\'s panel. Neither the expense nor its payment may be in a locked period. An expense already cancelled is refused. A dry run makes every check and its detail names the till a paid one would go back to.',
            'params' => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
                array('name' => 'reason', 'in' => 'body', 'type' => 'string', 'max_length' => 255, 'required' => true, 'description' => 'Why it is cancelled: recorded twice, the wrong amount, returned.'),
            ),
        ),

        array(
            'id' => 'erp.expenses.receipt_put',
            'method' => 'POST',
            'path' => '/erp/expenses/{id}/receipt',
            'scope' => 'erp:write',
            'handler' => 'erp_api_expenses_receipt_put',
            'dry_run' => true,
            'returns' => 'ErpExpense',
            'summary' => 'Keep the receipt file of an expense',
            'description' => 'Keeps a picture or PDF of the receipt with an expense, at most 10 MB; the type is read from the bytes. An expense that already has one answers 409 expense_has_receipt unless replace is true. Replacing keeps the earlier file with the expense, listed as replaced in the panel, and is refused for a cancelled expense or one dated in a locked period: that one has gone to the accountant with the file it had. A dry run checks the file and whether it may be kept or replaced, and keeps nothing.',
            'params' => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
                array('name' => 'content_base64', 'in' => 'body', 'type' => 'string', 'required' => true, 'description' => 'The file itself, base64 encoded.'),
                array('name' => 'replace', 'in' => 'body', 'type' => 'bool', 'description' => 'Take this file in place of the one kept. Off by default.'),
            ),
        ),

        /* ----- Quotes ------------------------------------------------------ */

        array(
            'id' => 'erp.quotes.list',
            'method' => 'GET',
            'path' => '/erp/quotes',
            'scope' => 'erp:read',
            'handler' => 'erp_api_quotes_list',
            'returns' => array('list' => 'ErpQuote'),
            'summary' => 'List quotes',
            'description' => 'Priced offers to customers, with their lines and totals. A quote moves no money, no stock and no tax; once the customer says yes it becomes an invoice draft, and invoice_id then names it. status is what is stored; state is what the quote is today: an open quote past valid_until is expired, and an invoiced one whose draft was deleted reads as accepted again. The status filter works on state. signature says who signed on the screen and when, and whether the quote changed since; null while unsigned. Cursor paged by the moment the record last changed.',
            'details' => 'customer_answer is what the customer last answered through the guest link beside signing: kind decline or change, with the note they wrote; waiting is false once anything else happened to the quote. Null for none.',
            'params' => array_merge(array(
                array('name' => 'status', 'in' => 'query', 'type' => 'enum', 'values' => array('open', 'expired', 'accepted', 'rejected', 'invoiced', 'cancelled'), 'description' => 'The state as the panel shows it: open means still running, expired means open but past valid_until.'),
                array('name' => 'account_id', 'in' => 'query', 'type' => 'int', 'min' => 1),
                array('name' => 'number', 'in' => 'query', 'type' => 'string', 'max_length' => 32, 'description' => 'Exact match on the full quote number.'),
                array('name' => 'issued_from', 'in' => 'query', 'type' => 'datetime', 'description' => 'Quote date on or after this day.'),
                array('name' => 'issued_to', 'in' => 'query', 'type' => 'datetime', 'description' => 'Quote date on or before this day.'),
                array('name' => 'updated_since', 'in' => 'query', 'type' => 'datetime', 'description' => 'Only quotes changed at or after this moment.'),
                array('name' => 'signed', 'in' => 'query', 'type' => 'bool', 'description' => 'Limit to quotes the customer signed (true) or has not signed (false).'),
                array('name' => 'sort', 'in' => 'query', 'type' => 'enum', 'values' => array('oldest', 'newest'), 'default' => 'oldest', 'description' => 'oldest (the default) walks the last change oldest first; newest walks it newest first. The next page keeps the sort its cursor was made under; a cursor of the other sort is 400 invalid_cursor.'),
            ), $paging),
        ),

        array(
            'id' => 'erp.quotes.get',
            'method' => 'GET',
            'path' => '/erp/quotes/{id}',
            'scope' => 'erp:read',
            'handler' => 'erp_api_quotes_get',
            'returns' => 'ErpQuote',
            'summary' => 'One quote',
            'params' => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
            ),
        ),

        array(
            'id' => 'erp.quotes.document',
            'method' => 'GET',
            'path' => '/erp/quotes/{id}/document',
            'scope' => 'erp:read',
            'handler' => 'erp_api_quotes_document',
            'returns' => 'ErpDocument',
            'summary' => 'The quote as a PDF',
            'description' => 'The printed quote in the store\'s invoice template, the same file the panel downloads and e-mails, base64 encoded inside the JSON answer. A signed quote carries its signature block. warnings names the parts whose letters (Japanese, Thai) the PDF shows as empty boxes.',
            'params' => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
            ),
        ),

        array(
            'id' => 'erp.quotes.create',
            'method' => 'POST',
            'path' => '/erp/quotes',
            'scope' => 'erp:write',
            'handler' => 'erp_api_quotes_create',
            'dry_run' => true,
            'returns' => 'ErpQuote',
            'status' => 201,
            'summary' => 'Write a quote',
            'description' => 'Writes a priced offer to a customer, the way the panel\'s quote form does: it takes the next number of the quote series and is open until valid_until. A quote moves no money, no stock and no tax. The ERP works out every line\'s discount, tax and withholding and the totals; they come back in the answer. Announced as erp.quote.created. Send an Idempotency-Key so a retried call does not write two quotes.',
            'details' => 'A line gives unit_price, 9, and unit_price_exact, 0.085. On a new document unit_price alone is the whole price, so copy a line from another document with its unit_price_exact.',
            'params' => array(
                array('name' => 'account_id', 'in' => 'body', 'type' => 'int', 'min' => 1, 'required' => true, 'description' => 'The customer card, see /erp/accounts.'),
                array('name' => 'issue_date', 'in' => 'body', 'type' => 'datetime', 'description' => 'The quote date. Today when left out.'),
                array('name' => 'valid_until', 'in' => 'body', 'type' => 'datetime', 'description' => 'The last day the offer stands. 30 days after the quote date when left out.'),
                array('name' => 'currency', 'in' => 'body', 'type' => 'string', 'max_length' => 3, 'description' => 'The store currency when left out; another one only when the ERP has foreign currency switched on.'),
                array('name' => 'exchange_rate', 'in' => 'body', 'type' => 'decimal', 'min' => 0, 'description' => 'Store currency per one unit of currency. The rate recorded for the quote date when left out.'),
                array('name' => 'notes', 'in' => 'body', 'type' => 'string', 'max_length' => 5000, 'description' => 'Printed on the quote.'),
                array_merge($lines, array('required' => true)),
            ),
        ),

        array(
            'id' => 'erp.quotes.update',
            'method' => 'POST',
            'also_accepts' => array('PATCH'),
            'path' => '/erp/quotes/{id}',
            'scope' => 'erp:write',
            'handler' => 'erp_api_quotes_update',
            'dry_run' => true,
            'returns' => 'ErpQuote',
            'summary' => 'Change an open quote',
            'description' => 'Changes only the fields sent; lines, when sent, replace every line. The number stays. Only an open quote can be changed, an expired one included: any other answers 409 quote_not_open - open it again with POST /erp/quotes/{id}/status first, or write a new one. A signed quote that is changed reads as changed since signing. PATCH is accepted beside POST.',
            'details' => $line_prices,
            'params' => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
                array('name' => 'account_id', 'in' => 'body', 'type' => 'int', 'min' => 1),
                array('name' => 'issue_date', 'in' => 'body', 'type' => 'datetime'),
                array('name' => 'valid_until', 'in' => 'body', 'type' => 'datetime', 'nullable' => true, 'description' => 'An empty string sets it to 30 days after the quote date again.'),
                array('name' => 'currency', 'in' => 'body', 'type' => 'string', 'max_length' => 3),
                array('name' => 'exchange_rate', 'in' => 'body', 'type' => 'decimal', 'min' => 0, 'description' => 'Store currency per one unit of currency. 0 takes the rate recorded for the quote date.'),
                array('name' => 'notes', 'in' => 'body', 'type' => 'string', 'max_length' => 5000),
                $lines,
            ),
        ),

        array(
            'id' => 'erp.quotes.status',
            'method' => 'POST',
            'path' => '/erp/quotes/{id}/status',
            'scope' => 'erp:write',
            'handler' => 'erp_api_quotes_status',
            'dry_run' => true,
            'returns' => 'ErpQuote',
            'summary' => 'Mark a quote accepted, rejected, cancelled or open again',
            'description' => 'What the customer said, the way the panel\'s buttons record it. accepted is taken from an open or expired quote; rejected and cancelled from an open, expired or accepted one; open takes back any of them, and a quote opened again past its date runs for 30 days from today. An invoiced quote is not moved: the invoice is where it goes on from there. A move the quote\'s state does not allow answers 409 quote_status_not_allowed. Announced as erp.quote.accepted, erp.quote.rejected, erp.quote.cancelled or erp.quote.reopened.',
            'params' => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
                array('name' => 'status', 'in' => 'body', 'type' => 'enum', 'values' => array('open', 'accepted', 'rejected', 'cancelled'), 'required' => true),
            ),
        ),

        array(
            'id' => 'erp.quotes.invoice',
            'method' => 'POST',
            'path' => '/erp/quotes/{id}/invoice',
            'scope' => 'erp:write',
            'handler' => 'erp_api_quotes_invoice',
            'dry_run' => true,
            'returns' => 'ErpInvoice',
            'status' => 201,
            'summary' => 'Turn a quote into an invoice draft',
            'description' => 'Writes an invoice draft dated today at the prices quoted, with the quote\'s number in its notes, and marks the quote invoiced. The draft takes no number: check it, then POST /erp/invoices/{id}/issue. Taken from an open, expired or accepted quote; one already invoiced, rejected or cancelled answers 409 quote_not_invoiceable. Announced as erp.quote.invoiced. The answer is the draft.',
            'details' => 'The body takes no lines: a quote line the draft refuses answers 422 on id, its message naming the line. A quote in another currency leaves the rate to the day the draft is issued when none is recorded for today. Deleting the draft makes the quote accepted again.',
            'params' => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
            ),
        ),

        array(
            'id' => 'erp.quotes.email',
            'method' => 'POST',
            'path' => '/erp/quotes/{id}/email',
            'scope' => 'erp:write',
            'handler' => 'erp_api_quotes_email',
            'dry_run' => true,
            'returns' => array('quote_id' => 'integer', 'to' => 'string[]'),
            'summary' => 'E-mail a quote',
            'description' => 'Sends the quote to the customer with its PDF attached, from the store\'s address, and records it with the quote the way the panel does. A rejected or cancelled quote answers 409 quote_not_sendable. An e-mail cannot be called back: try it with X-Dry-Run first. A send the mail server refuses answers 503 and is recorded as failed. warnings names the parts whose letters (Japanese, Thai) the PDF shows as empty boxes.',
            'params' => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
                array('name' => 'to', 'in' => 'body', 'type' => 'string', 'max_length' => 500, 'description' => 'Addresses, separated by commas. The account\'s main address, or its invoice address when it has no other, when left out.'),
                array('name' => 'subject', 'in' => 'body', 'type' => 'string', 'max_length' => 255, 'description' => 'The store\'s default subject when left out.'),
                array('name' => 'message', 'in' => 'body', 'type' => 'string', 'max_length' => 5000, 'description' => 'The covering text. A sentence naming the valid-until date when left out.'),
            ),
        ),

        /* ----- Quote templates --------------------------------------------- */

        array(
            'id' => 'erp.quote_templates.list',
            'method' => 'GET',
            'path' => '/erp/quote-templates',
            'scope' => 'erp:read',
            'handler' => 'erp_api_quote_templates_list',
            'returns' => array('list' => 'ErpQuoteTemplate'),
            'summary' => 'List sales quote templates',
            'description' => 'The site templates and the owner\'s own personal ones, personal first, by name. A template keeps quote lines and the currency their prices are in (currency, empty when it names none), never an account, dates or notes. A personal template is seen and changed by its owner alone; a site template is seen by everyone with the ERP right and changed by anyone who may write quotes. To fill a quote, read a template and send its lines to POST /erp/quotes. One page holds them all.',
            'params' => array(),
        ),

        array(
            'id' => 'erp.quote_templates.get',
            'method' => 'GET',
            'path' => '/erp/quote-templates/{id}',
            'scope' => 'erp:read',
            'handler' => 'erp_api_quote_templates_get',
            'returns' => 'ErpQuoteTemplate',
            'summary' => 'One sales quote template',
            'description' => 'A template the owner sees; another user\'s personal template answers 404. Its lines go to POST /erp/quotes as they are.',
            'params' => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
            ),
        ),

        array(
            'id' => 'erp.quote_templates.save',
            'method' => 'POST',
            'path' => '/erp/quote-templates',
            'scope' => 'erp:write',
            'handler' => 'erp_api_quote_templates_save',
            'dry_run' => true,
            'returns' => 'ErpQuoteTemplate',
            'status' => array(201, 200),
            'summary' => 'Save a sales quote template',
            'description' => 'Keeps quote lines under a name, the way the quote screen\'s "Save as template" does. A template keeps its lines and the currency their prices are in, never an account, dates or notes; empty lines are dropped. A template of the same name in the same scope (the owner\'s own for personal) is written over and answers 200; a new one answers 201. personal is seen and changed by the owner alone; site is seen by everyone with the ERP right and changed by anyone who may write quotes.',
            'details' => 'Announced as erp.quote_template.saved. ' . $line_prices,
            'params' => array(
                array('name' => 'name', 'in' => 'body', 'type' => 'string', 'max_length' => 100, 'required' => true, 'description' => 'Matched to an existing template ignoring letter case (Turkish İ/I/ı/i) and extra spaces; other letters count (ş is not s). When it writes over one, the answer and the event carry that template\'s stored name.'),
                array('name' => 'scope', 'in' => 'body', 'type' => 'enum', 'values' => array('personal', 'site'), 'required' => true, 'description' => 'personal: only the owner sees it. site: everyone with the ERP right.'),
                array('name' => 'currency', 'in' => 'body', 'type' => 'string', 'max_length' => 3, 'description' => 'The currency the unit prices are in, a code the store has. The quote screen fills the prices only into a quote of this currency and leaves them empty in another one. Left out, the template names none: its prices fill as they are and a quote outside the store currency asks for them to be checked.'),
                array_merge($lines, array('required' => true, 'description' => 'The lines, in order, as POST /erp/quotes takes them. unit_price and unit_price_exact are in the quote currency, before tax and discount, 0 when both are left out; a template written over keeps the exact price of its lines as a quote does. Nothing is worked out or priced until the lines are sent to a quote; at least one line with a product or a description is required.')),
            ),
        ),

        array(
            'id' => 'erp.quote_templates.delete',
            'method' => 'DELETE',
            'path' => '/erp/quote-templates/{id}',
            'scope' => 'erp:write',
            'handler' => 'erp_api_quote_templates_delete',
            'dry_run' => true,
            'returns' => array('id' => 'integer', 'deleted' => 'boolean'),
            'summary' => 'Delete a sales quote template',
            'description' => 'A personal template is deleted by its owner alone, a site template by anyone who may write quotes. A template the owner does not see answers 404. Quotes filled from it keep their lines. Announced as erp.quote_template.deleted.',
            'params' => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
            ),
        ),

        array(
            'id' => 'erp.quote_templates.delete_post',
            'method' => 'POST',
            'path' => '/erp/quote-templates/{id}/delete',
            'scope' => 'erp:write',
            'handler' => 'erp_api_quote_templates_delete',
            'dry_run' => true,
            'returns' => array('id' => 'integer', 'deleted' => 'boolean'),
            'summary' => 'Delete a sales quote template, addressed as a POST',
            'description' => 'The same deletion as DELETE /erp/quote-templates/{id}, for clients and servers that cannot send DELETE.',
            'params' => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
            ),
        ),

        /* ----- Purchase orders --------------------------------------------- */

        array(
            'id' => 'erp.purchase_orders.list',
            'method' => 'GET',
            'path' => '/erp/purchase-orders',
            'scope' => 'erp:read',
            'handler' => 'erp_api_purchase_orders_list',
            'returns' => array('list' => 'ErpPurchaseOrder'),
            'summary' => 'List purchase orders',
            'description' => 'What the store ordered from its suppliers, with lines, totals and what has come against each line. A purchase order moves no money, stock or tax: the purchase invoices made from it do. status: open (not sent), sent, partial (some goods came), received (all) or cancelled, read from the issued purchase invoices made from it. Per line: received_quantity, drafted_quantity (on drafts), outstanding_quantity. late: goods still awaited past expected_date. Cursor paged by last change.',
            'details' => 'A cancelled invoice counts for nothing and a draft counts once it is issued. An order changes when a purchase invoice is issued or cancelled against it, or a draft is made from it.',
            'params' => array_merge(array(
                array('name' => 'status', 'in' => 'query', 'type' => 'enum', 'values' => array('open', 'sent', 'partial', 'received', 'cancelled', 'waiting'), 'description' => 'waiting is open, sent and partial together: the orders whose goods have not all come.'),
                array('name' => 'late', 'in' => 'query', 'type' => 'bool', 'description' => 'Only the orders still waiting for goods past expected_date (true), or all the others (false).'),
                array('name' => 'account_id', 'in' => 'query', 'type' => 'int', 'min' => 1, 'description' => 'The supplier card.'),
                array('name' => 'number', 'in' => 'query', 'type' => 'string', 'max_length' => 32, 'description' => 'Exact match on the full purchase order number.'),
                array('name' => 'issued_from', 'in' => 'query', 'type' => 'datetime', 'description' => 'Order date on or after this day.'),
                array('name' => 'issued_to', 'in' => 'query', 'type' => 'datetime', 'description' => 'Order date on or before this day.'),
                array('name' => 'updated_since', 'in' => 'query', 'type' => 'datetime', 'description' => 'Only orders changed at or after this moment.'),
            ), $paging),
        ),

        array(
            'id' => 'erp.purchase_orders.get',
            'method' => 'GET',
            'path' => '/erp/purchase-orders/{id}',
            'scope' => 'erp:read',
            'handler' => 'erp_api_purchase_orders_get',
            'returns' => 'ErpPurchaseOrder',
            'summary' => 'One purchase order',
            'description' => 'The order with what has come against each line, and the purchase invoices and drafts made from it (invoices).',
            'params' => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
            ),
        ),

        array(
            'id' => 'erp.purchase_orders.document',
            'method' => 'GET',
            'path' => '/erp/purchase-orders/{id}/document',
            'scope' => 'erp:read',
            'handler' => 'erp_api_purchase_orders_document',
            'returns' => 'ErpDocument',
            'summary' => 'The purchase order as a PDF',
            'description' => 'The printed order in the store\'s purchase order template, the same file the panel downloads and e-mails, base64 encoded inside the JSON answer. warnings names the parts whose letters (Japanese, Thai) the PDF shows as empty boxes.',
            'params' => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
            ),
        ),

        array(
            'id' => 'erp.purchase_orders.create',
            'method' => 'POST',
            'path' => '/erp/purchase-orders',
            'scope' => 'erp:write',
            'handler' => 'erp_api_purchase_orders_create',
            'dry_run' => true,
            'returns' => 'ErpPurchaseOrder',
            'status' => 201,
            'summary' => 'Write a purchase order',
            'description' => 'Writes an order to a supplier, the way the panel\'s purchase order form does: it takes the next number of the purchase order series and is open until it is sent. A purchase order moves no money, no stock and no tax. The ERP works out every line\'s discount, tax and withholding and the totals; they come back in the answer, and every line is given a key of its own (lines[].key). Announced as erp.purchase_order.created. Send an Idempotency-Key so a retried call does not write two orders.',
            'details' => 'A line gives unit_price, 9, and unit_price_exact, 0.085. On a new document unit_price alone is the whole price, so copy a line from another document with its unit_price_exact.',
            'params' => array(
                array('name' => 'account_id', 'in' => 'body', 'type' => 'int', 'min' => 1, 'required' => true, 'description' => 'The supplier card, see /erp/accounts.'),
                array('name' => 'issue_date', 'in' => 'body', 'type' => 'datetime', 'description' => 'The order date. Today when left out.'),
                array('name' => 'expected_date', 'in' => 'body', 'type' => 'datetime', 'description' => 'The day the goods are expected. None when left out.'),
                array('name' => 'currency', 'in' => 'body', 'type' => 'string', 'max_length' => 3, 'description' => 'The store currency when left out; another one only when the ERP has foreign currency switched on.'),
                array('name' => 'exchange_rate', 'in' => 'body', 'type' => 'decimal', 'min' => 0, 'description' => 'Store currency per one unit of currency. The rate recorded for the order date when left out.'),
                array('name' => 'notes', 'in' => 'body', 'type' => 'string', 'max_length' => 5000, 'description' => 'Printed on the order.'),
                array_merge($lines, array('required' => true)),
            ),
        ),

        array(
            'id' => 'erp.purchase_orders.update',
            'method' => 'POST',
            'also_accepts' => array('PATCH'),
            'path' => '/erp/purchase-orders/{id}',
            'scope' => 'erp:write',
            'handler' => 'erp_api_purchase_orders_update',
            'dry_run' => true,
            'returns' => 'ErpPurchaseOrder',
            'summary' => 'Change a purchase order',
            'description' => 'Changes only the fields sent; lines, when sent, replace every line: send each line that stays with its key. The number stays. An open or sent order takes every change. Once part of the goods has come in, only expected_date can be changed, sent on its own; any other field then, and any change of an order received in full or cancelled, answers 409 purchase_order_not_editable. PATCH is accepted beside POST. Announced as erp.purchase_order.changed.',
            'details' => $line_prices,
            'params' => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
                array('name' => 'account_id', 'in' => 'body', 'type' => 'int', 'min' => 1),
                array('name' => 'issue_date', 'in' => 'body', 'type' => 'datetime'),
                array('name' => 'expected_date', 'in' => 'body', 'type' => 'datetime', 'nullable' => true, 'description' => 'An empty string clears it.'),
                array('name' => 'currency', 'in' => 'body', 'type' => 'string', 'max_length' => 3),
                array('name' => 'exchange_rate', 'in' => 'body', 'type' => 'decimal', 'min' => 0, 'description' => 'Store currency per one unit of currency. 0 takes the rate recorded for the order date.'),
                array('name' => 'notes', 'in' => 'body', 'type' => 'string', 'max_length' => 5000),
                $order_lines,
            ),
        ),

        array(
            'id' => 'erp.purchase_orders.status',
            'method' => 'POST',
            'path' => '/erp/purchase-orders/{id}/status',
            'scope' => 'erp:write',
            'handler' => 'erp_api_purchase_orders_status',
            'dry_run' => true,
            'returns' => 'ErpPurchaseOrder',
            'summary' => 'Mark a purchase order sent, cancelled or open again',
            'description' => 'sent records that the order went to the supplier by phone or on paper (the first time is kept; not from a cancelled order). cancelled is taken from any order but one received in full; it keeps its number and lines, and what came stays on its purchase invoices. open takes back a cancelled order to the status its purchase invoices give it. A move not allowed answers 409 purchase_order_status_not_allowed.',
            'details' => 'POST /erp/purchase-orders/{id}/email marks an order sent by itself. Announced as erp.purchase_order.sent (the first time only), erp.purchase_order.cancelled or erp.purchase_order.reopened.',
            'params' => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
                array('name' => 'status', 'in' => 'body', 'type' => 'enum', 'values' => array('sent', 'cancelled', 'open'), 'required' => true),
            ),
        ),

        array(
            'id' => 'erp.purchase_orders.invoice',
            'method' => 'POST',
            'path' => '/erp/purchase-orders/{id}/invoice',
            'scope' => 'erp:write',
            'handler' => 'erp_api_purchase_orders_invoice',
            'dry_run' => true,
            'returns' => 'ErpInvoice',
            'status' => 201,
            'summary' => 'Make a purchase invoice draft from a purchase order',
            'description' => 'Writes a purchase invoice draft for what has not come and is not on a draft yet, at the order\'s prices; each line keeps lines[].purchase_order_line. One draft per delivery. Match it to the supplier\'s bill with POST /erp/invoices/{id} (number, date, quantities that came), then POST /erp/invoices/{id}/issue: stock and cost move then. 409 purchase_order_not_invoiceable when cancelled, received in full or every line already invoiced or drafted. The answer is the draft.',
            'details' => 'The draft takes today\'s date, the supplier\'s payment term and the order\'s number in its notes; the order turns partial or received once it is issued. In another currency the rate recorded for today is used, or the one of the day the draft is issued. Deleting the draft gives its quantities back to the order. Announced as erp.purchase_order.invoiced.',
            'params' => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
            ),
        ),

        array(
            'id' => 'erp.purchase_orders.email',
            'method' => 'POST',
            'path' => '/erp/purchase-orders/{id}/email',
            'scope' => 'erp:write',
            'handler' => 'erp_api_purchase_orders_email',
            'dry_run' => true,
            'returns' => array('purchase_order_id' => 'integer', 'to' => 'string[]'),
            'summary' => 'E-mail a purchase order',
            'description' => 'Sends the order to the supplier with its PDF attached, from the store\'s address, records it with the order the way the panel does and marks the order sent. A cancelled order answers 409 purchase_order_not_sendable. An e-mail cannot be called back: try it with X-Dry-Run first. A send the mail server refuses answers 503 and is recorded as failed. warnings names the parts whose letters (Japanese, Thai) the PDF shows as empty boxes.',
            'params' => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
                array('name' => 'to', 'in' => 'body', 'type' => 'string', 'max_length' => 500, 'description' => 'Addresses, separated by commas. The account\'s main address, or its invoice address when it has no other, when left out.'),
                array('name' => 'subject', 'in' => 'body', 'type' => 'string', 'max_length' => 255, 'description' => 'The store\'s default subject when left out.'),
                array('name' => 'message', 'in' => 'body', 'type' => 'string', 'max_length' => 5000, 'description' => 'The covering text. A request to confirm the order, with the expected date, when left out.'),
            ),
        ),

        /* ----- Cheques and notes ------------------------------------------- */

        array(
            'id' => 'erp.cheques.list',
            'method' => 'GET',
            'path' => '/erp/cheques',
            'scope' => 'erp_cash:read',
            'handler' => 'erp_api_cheques_list',
            'returns' => array('list' => 'ErpCheque'),
            'summary' => 'List cheques and promissory notes',
            'description' => 'Cheques and notes taken from customers (direction received) and given to suppliers (direction given), with where each one is now: in the portfolio, at the bank, collected, passed on, bounced, given or paid. The money of every step is a till movement of its own; open_cash_id is the receipt or payment that recorded the cheque, close_cash_id the movement that closed it. Cursor paged by the moment the record last changed.',
            'params' => array_merge(array(
                array('name' => 'direction', 'in' => 'query', 'type' => 'enum', 'values' => array('received', 'given')),
                array('name' => 'kind', 'in' => 'query', 'type' => 'enum', 'values' => array('cheque', 'note')),
                array('name' => 'status', 'in' => 'query', 'type' => 'enum', 'values' => array('open', 'portfolio', 'deposited', 'collected', 'endorsed', 'bounced', 'given', 'paid'), 'description' => 'open means still waiting: in the portfolio, at the bank, or given and not yet paid.'),
                array('name' => 'account_id', 'in' => 'query', 'type' => 'int', 'min' => 1),
                array('name' => 'due_from', 'in' => 'query', 'type' => 'datetime', 'description' => 'Due on or after this day.'),
                array('name' => 'due_to', 'in' => 'query', 'type' => 'datetime', 'description' => 'Due on or before this day.'),
                array('name' => 'updated_since', 'in' => 'query', 'type' => 'datetime', 'description' => 'Only cheques and notes changed at or after this moment.'),
            ), $paging),
        ),

        array(
            'id' => 'erp.cheques.get',
            'method' => 'GET',
            'path' => '/erp/cheques/{id}',
            'scope' => 'erp_cash:read',
            'handler' => 'erp_api_cheques_get',
            'returns' => 'ErpCheque',
            'summary' => 'One cheque or promissory note',
            'params' => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
            ),
        ),

        array(
            'id' => 'erp.cheques.create',
            'method' => 'POST',
            'path' => '/erp/cheques',
            'scope' => 'erp_cash:write',
            'moves_money' => true,
            'handler' => 'erp_api_cheques_create',
            'dry_run' => true,
            'returns' => 'ErpCheque',
            'status' => 201,
            'summary' => 'Record a cheque or a promissory note',
            'description' => 'Records one the way the cheques screen does. A received one is a collection from the account into its portfolio till, lowering the customer\'s debt the day it is taken (status portfolio). A given one is a payment to the account out of the till for given cheques (status given) until the bank pays it. The amount is in the till\'s currency. The day cannot be in a locked period. The application owner must hold the ERP cash right. Move it on with POST /erp/cheques/{id}/step.',
            'details' => 'The amount is taken at the rate of the day. Send an Idempotency-Key: a cheque recorded twice is a debt taken off twice.',
            'params' => array(
                array('name' => 'direction', 'in' => 'body', 'type' => 'enum', 'values' => array('received', 'given'), 'required' => true, 'description' => 'received from a customer, or given to a supplier.'),
                array('name' => 'kind', 'in' => 'body', 'type' => 'enum', 'values' => array('cheque', 'note'), 'description' => 'cheque or promissory note. cheque when left out.'),
                array('name' => 'account_id', 'in' => 'body', 'type' => 'int', 'min' => 1, 'required' => true, 'description' => 'The customer it came from, or the supplier it was given to.'),
                array('name' => 'cash_account_id', 'in' => 'body', 'type' => 'int', 'min' => 1, 'required' => true, 'description' => 'The till it is kept in: the portfolio for a received one, the till for given cheques for a given one.'),
                array('name' => 'amount', 'in' => 'body', 'type' => 'money', 'min' => 1, 'required' => true, 'description' => 'Minor units, greater than zero, in the till\'s currency.'),
                array('name' => 'due_date', 'in' => 'body', 'type' => 'datetime', 'required' => true, 'description' => 'The day it falls due.'),
                array('name' => 'date', 'in' => 'body', 'type' => 'datetime', 'description' => 'The day it was taken or given. Today when left out.'),
                array('name' => 'serial_no', 'in' => 'body', 'type' => 'string', 'max_length' => 40),
                array('name' => 'bank_name', 'in' => 'body', 'type' => 'string', 'max_length' => 100),
                array('name' => 'branch', 'in' => 'body', 'type' => 'string', 'max_length' => 100),
                array('name' => 'drawer', 'in' => 'body', 'type' => 'string', 'max_length' => 150, 'description' => 'Who wrote it, when that is not the account.'),
                array('name' => 'notes', 'in' => 'body', 'type' => 'string', 'max_length' => 255),
            ),
        ),

        array(
            'id' => 'erp.cheques.step',
            'method' => 'POST',
            'path' => '/erp/cheques/{id}/step',
            'scope' => 'erp_cash:write',
            'moves_money' => true,
            'handler' => 'erp_api_cheques_step',
            'dry_run' => true,
            'returns' => 'ErpCheque',
            'summary' => 'Take the next step of a cheque or note',
            'description' => 'The steps of the cheque screen, each dated on its own day; none can be taken back. step says what each does and from which status. cash_account_id is the bank account for deposit, collect and pay (the one it was handed to when left out). A step the cheque cannot take from where it is answers 409 cheque_step_not_allowed. The day cannot be in a locked period. The application owner must hold the ERP cash right.',
            'params' => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
                array('name' => 'step', 'in' => 'body', 'type' => 'enum', 'values' => array('deposit', 'collect', 'endorse', 'bounce', 'pay'), 'required' => true, 'description' => 'deposit: a received one goes to the bank for collection, no money moves (portfolio to deposited). collect: the bank collected it, the amount moves from the portfolio to the bank account (portfolio or deposited to collected). endorse: a received one passed on to the supplier account_id, a payment out of the portfolio (portfolio to endorsed). bounce: a received one sent back to the customer, who owes it again (portfolio or deposited to bounced). pay: the bank paid a given one, from the bank account to the till for given cheques (given to paid).'),
                array('name' => 'date', 'in' => 'body', 'type' => 'datetime', 'description' => 'The day of the step. Today when left out.'),
                array('name' => 'cash_account_id', 'in' => 'body', 'type' => 'int', 'min' => 1, 'description' => 'deposit, collect and pay only: the bank account. Not the till the cheque is kept in.'),
                array('name' => 'account_id', 'in' => 'body', 'type' => 'int', 'min' => 1, 'description' => 'endorse only, and required for it: the active account it is passed on to, not the one it came from.'),
                array('name' => 'reason', 'in' => 'body', 'type' => 'string', 'max_length' => 150, 'description' => 'Not for deposit. Added to the cheque\'s notes, and for endorse and bounce to the movement\'s description.'),
            ),
        ),

        /* ----- Stock ------------------------------------------------------- */

        array(
            'id' => 'erp.stock.levels',
            'method' => 'GET',
            'path' => '/erp/stock/levels',
            'scope' => 'erp:read',
            'handler' => 'erp_api_stock_levels',
            'returns' => array('list' => 'ErpStockLevel'),
            'summary' => 'Stock levels against their minimum',
            'description' => 'The products that track stock, outside the catalogue\'s Recycle Bin, with the count the store sells from and the minimum set for each in the ERP. low is true when the product is on sale, a minimum is set and the count is at or below it, as on the panel\'s minimum stock screen. A product off sale is listed with enabled false and is never low. A product without a minimum has minimum 0 and is never low. Cursor paged by product id.',
            'details' => 'closed_quantity is the units at stock locations closed to sale: they are in neither quantity nor low.',
            'params' => array_merge(array(
                array('name' => 'low', 'in' => 'query', 'type' => 'bool', 'description' => 'Only products on sale at or below their minimum.'),
                array('name' => 'search', 'in' => 'query', 'type' => 'string', 'max_length' => 190, 'description' => 'Matches the product code, its name, the MPN, the GTIN or a barcode, whole or word by word; the dashes, slashes and blanks of a code do not matter.'),
            ), $paging),
        ),

        array(
            'id' => 'erp.stock_plan.list',
            'method' => 'GET',
            'path' => '/erp/stock-plan',
            'scope' => 'erp:read',
            'handler' => 'erp_api_stock_plan_list',
            'returns' => array('list' => 'ErpStockPlanRow'),
            'summary' => 'Stock plan: when each product runs out and what to order',
            'description' => 'The plan worked out every night for each product that tracks stock (not bundles): units_per_day, season, supplier and lead_days; days_left, runout_date and order_by_date from the night\'s stock; quantity to order to cover lead, safety and cover days less stock and open purchase orders. state: runs_out, order_now, soon (order within 14 days), fine or no_history. dead marks unsold stock, dead_value its worth at the exact average cost, in minor units. Read only. Cursor paged by product id.',
            'details' => 'units_per_day is what it sold a day over its last 56 days in stock, goods used in makes included; season last year\'s change for the coming weeks (1 when too little was sold); supplier the account of its latest purchase invoice or order; lead_days the days that supplier takes (lead_source: measured from its last orders, typed on its account card, or none). order_by_date is the run-out day less the lead time and the safety days. runs_out: it runs out before goods can come; no_history: too little sold to plan, the minimum stock applies. dead is true when it is in stock and was neither sold nor used in a make for the dead-stock days (last_sale_date is the later of the two); dead_value is null when no cost is known. closed_quantity is the units at stock locations closed to sale, which the plan leaves out. Nothing is ordered from here.',
            'params' => array_merge(array(
                array('name' => 'state', 'in' => 'query', 'type' => 'enum', 'values' => array('runs_out', 'order_now', 'soon', 'fine', 'no_history')),
                array('name' => 'supplier_id', 'in' => 'query', 'type' => 'int', 'min' => 1, 'description' => 'Only the products this account supplies.'),
                array('name' => 'product_id', 'in' => 'query', 'type' => 'int', 'min' => 1),
            ), $paging),
        ),

        array(
            'id' => 'erp.stock.minimums',
            'method' => 'POST',
            'path' => '/erp/stock/minimums',
            'scope' => 'erp:write',
            'handler' => 'erp_api_stock_minimums_save',
            'dry_run' => true,
            'returns' => array('changed' => 'integer', 'levels' => 'ErpStockLevel[]'),
            'summary' => 'Set minimum stock',
            'description' => 'Sets the minimum of each product named, the way the panel\'s minimum stock screen does: a whole number of pieces, 0 for none. A product on sale at or below its minimum is in the ERP\'s low stock notice and reorder list. Only products that track stock take a minimum. Read them with GET /erp/stock/levels. changed counts the products whose minimum moved; levels is each product named, as it stands now.',
            'params' => array(
                array('name' => 'minimums', 'in' => 'body', 'type' => 'list', 'max_items' => 500, 'required' => true, 'of' => array(
                    'product_id' => 'integer',
                    'minimum' => 'integer',
                ), 'description' => 'One or more of {product_id, minimum}; each product once.'),
            ),
        ),

        array(
            'id' => 'erp.stock.moves',
            'method' => 'GET',
            'path' => '/erp/stock/moves',
            'scope' => 'erp:read',
            'handler' => 'erp_api_stock_moves',
            'returns' => array('list' => 'ErpStockMove'),
            'summary' => 'Stock movements from documents',
            'description' => 'What purchase invoices, typed sales invoices, their returns and cancellations, and makes did to stock and cost: one row per document line. kind make_out is goods a make used, make_in goods it made, make_undo either turned back; make_id names the make. unit_cost, unit_cost_exact (the cost itself, as text) and cost_total are in the store currency. Stock counts do not appear here; see /erp/stock-counts. Cursor paged by id, oldest first.',
            'details' => 'unit_cost_exact and cost_total both 0 on a sale or its return: no cost was known. A sales invoice written from an order carries a movement for its cost only, with stock_effect none: the order already took the goods out. unit_cost is rounded to whole minor units. A screw at 0.0085 has unit_cost 1 and unit_cost_exact 0.0085, one at 0.004 has unit_cost 0 and a cost that is known: work with unit_cost_exact. It has up to six decimals, since a cost can be a quotient. cost_total is an amount, in whole minor units.',
            'params' => array_merge(array(
                array('name' => 'product_id', 'in' => 'query', 'type' => 'int', 'min' => 1),
                array('name' => 'invoice_id', 'in' => 'query', 'type' => 'int', 'min' => 1),
                array('name' => 'kind', 'in' => 'query', 'type' => 'enum', 'values' => array('purchase', 'sale', 'purchase_return', 'sales_return', 'cancel', 'make_out', 'make_in', 'make_undo')),
                array('name' => 'from', 'in' => 'query', 'type' => 'datetime', 'description' => 'Document date on or after this day.'),
                array('name' => 'to', 'in' => 'query', 'type' => 'datetime', 'description' => 'Document date on or before this day.'),
            ), $paging),
        ),

        array(
            'id' => 'erp.stock_counts.list',
            'method' => 'GET',
            'path' => '/erp/stock-counts',
            'scope' => 'erp:read',
            'handler' => 'erp_api_stock_counts_list',
            'returns' => array('list' => 'ErpStockCount'),
            'summary' => 'List stock counts',
            'description' => 'The shelf counts taken in the ERP: open while counting, applied once the store\'s stock was set from what was counted, or cancelled. items is null in the list, which carries line_count; read one count for its lines. Cursor paged by the moment the record last changed.',
            'params' => array_merge(array(
                array('name' => 'status', 'in' => 'query', 'type' => 'enum', 'values' => array('open', 'applied', 'cancelled')),
                array('name' => 'updated_since', 'in' => 'query', 'type' => 'datetime', 'description' => 'Only counts changed at or after this moment.'),
            ), $paging),
        ),

        array(
            'id' => 'erp.stock_counts.get',
            'method' => 'GET',
            'path' => '/erp/stock-counts/{id}',
            'scope' => 'erp:read',
            'handler' => 'erp_api_stock_counts_get',
            'returns' => 'ErpStockCount',
            'summary' => 'One stock count with its lines',
            'description' => 'The count and every product on it. stock_before is what the store had when the count was applied, difference the change the apply made and difference_value its value at today\'s average cost, in minor units of currency; all null until the count is applied. On an open count kept_for_orders is how many pieces orders hold, which applying keeps for them. stock_now is the product\'s stock today.',
            'details' => 'difference is counted less stock_before only when nothing was held by orders, sold or received around the count: applying keeps those pieces. It is null for a product that no longer tracks stock or became a bundle, when no record of its change was kept. difference_value is null when the product has no known cost. kept_for_orders is null once the count is applied or cancelled, and for a product whose stock at the count was not kept. A product deleted since keeps its line, at the end, with sku, name and stock_now null; applying leaves it out.',
            'params' => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
            ),
        ),

        array(
            'id' => 'erp.stock_counts.create',
            'method' => 'POST',
            'path' => '/erp/stock-counts',
            'scope' => 'erp:write',
            'handler' => 'erp_api_stock_counts_create',
            'dry_run' => true,
            'returns' => 'ErpStockCount',
            'status' => 201,
            'summary' => 'Start a stock count',
            'description' => 'Opens an empty count. Nothing changes in the store until the count is applied: add what is on the shelves with POST /erp/stock-counts/{id}/items, then POST /erp/stock-counts/{id}/apply.',
            'params' => array(
                array('name' => 'title', 'in' => 'body', 'type' => 'string', 'max_length' => 100, 'description' => '"Count of" and today\'s date when left out.'),
            ),
        ),

        array(
            'id' => 'erp.stock_counts.items',
            'method' => 'POST',
            'path' => '/erp/stock-counts/{id}/items',
            'scope' => 'erp:write',
            'handler' => 'erp_api_stock_counts_items',
            'dry_run' => true,
            'returns' => 'ErpStockCount',
            'summary' => 'Count products on an open count',
            'description' => 'What was found on the shelves, as the panel\'s scanner records it, applied in order and all together or not at all. Each item names its product by product_id or code (a barcode or the product code): add (default) adds quantity, 1 when left out, like one scan; set makes quantity the count; remove takes it off. Only products that track stock. Stock changes only when the count is applied. A count applied or cancelled answers 409 stock_count_not_open. The answer is the whole count.',
            'params' => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
                array('name' => 'items', 'in' => 'body', 'type' => 'list', 'max_items' => 500, 'required' => true, 'of' => array(
                    'product_id' => 'integer',
                    'code' => 'string',
                    'quantity' => 'integer',
                    'mode' => 'string',
                ), 'description' => 'One or more of {product_id or code, quantity, mode}. mode is add, set or remove. quantity is a whole number of pieces: from 1 to add, from 0 to set; it is not read for remove.'),
            ),
        ),

        array(
            'id' => 'erp.stock_counts.apply',
            'method' => 'POST',
            'path' => '/erp/stock-counts/{id}/apply',
            'scope' => 'erp:write',
            'handler' => 'erp_api_stock_counts_apply',
            'dry_run' => true,
            'returns' => 'ErpStockCount',
            'summary' => 'Apply a stock count',
            'description' => 'Sets the store\'s stock of the products on the count to what was counted, keeping what orders hold and what was sold or received after each was counted; other products are left as they are. It cannot be undone: stock_before keeps what each product had, and the count can no longer change. A product left at 0 goes out of stock. A rehearsal with X-Dry-Run tells how many products would change. A count with nothing on it answers 409 stock_count_empty, one already applied or cancelled 409 stock_count_not_open. Announced as erp.stock_count.applied.',
            'params' => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
            ),
        ),

        array(
            'id' => 'erp.stock_counts.cancel',
            'method' => 'POST',
            'path' => '/erp/stock-counts/{id}/cancel',
            'scope' => 'erp:write',
            'handler' => 'erp_api_stock_counts_cancel',
            'dry_run' => true,
            'returns' => 'ErpStockCount',
            'summary' => 'Cancel a stock count',
            'description' => 'Leaves an open count without applying it: no stock changes, and the count can no longer change. A count already applied or cancelled answers 409 stock_count_not_open.',
            'params' => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
            ),
        ),

        array(
            'id' => 'erp.makes.list',
            'method' => 'GET',
            'path' => '/erp/makes',
            'scope' => 'erp:read',
            'handler' => 'erp_api_makes_list',
            'returns' => array('list' => 'ErpMake'),
            'summary' => 'List makes',
            'description' => 'The makes kept in the ERP: goods used up and the goods made from them, each with its products and costs in the store currency. status done, or cancelled once undone. Cursor paged by id.',
            'params' => array_merge(array(
                array('name' => 'status', 'in' => 'query', 'type' => 'enum', 'values' => array('done', 'cancelled')),
                array('name' => 'product_id', 'in' => 'query', 'type' => 'int', 'min' => 1, 'description' => 'Only makes that used or made this product.'),
                array('name' => 'from', 'in' => 'query', 'type' => 'datetime', 'description' => 'Dated on or after this day.'),
                array('name' => 'to', 'in' => 'query', 'type' => 'datetime', 'description' => 'Dated on or before this day.'),
                array('name' => 'sort', 'in' => 'query', 'type' => 'enum', 'values' => array('oldest', 'newest'), 'default' => 'oldest', 'description' => 'By when they were written: the first (the default) or the last first.'),
            ), $paging),
        ),

        array(
            'id' => 'erp.makes.get',
            'method' => 'GET',
            'path' => '/erp/makes/{id}',
            'scope' => 'erp:read',
            'handler' => 'erp_api_makes_get',
            'returns' => 'ErpMake',
            'summary' => 'One make',
            'description' => 'A make with what was used and what was made: quantity, unit_cost_exact (text) and cost_total of each product, in the store currency.',
            'params' => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
            ),
        ),

        array(
            'id' => 'erp.makes.create',
            'method' => 'POST',
            'path' => '/erp/makes',
            'scope' => 'erp:write',
            'handler' => 'erp_api_makes_create',
            'dry_run' => true,
            'returns' => 'ErpMake',
            'status' => 201,
            'summary' => 'Save a make',
            'description' => 'Takes the goods used out of stock and puts the goods made in, at once; what was used gives the made goods their cost. Rehearse with X-Dry-Run first: it tells cost_total, how it is shared and the products used that have no cost (uncosted). Refused with 422 validation_failed for more than is in stock, a bundle or a product named twice, 422 period_locked for a locked date, 409 make_busy while another make is being saved: try again.',
            'details' => 'A product that tracks stock is used and made in whole units; others also in parts. Both sides together take up to 200 products. share_by weight needs a weight on every product made; left out, the cost is shared by quantity times weight when all of them have one, else by quantity. A product without a cost counts as 0. When the ERP is set not to change the stock from documents, the costs change and the counts do not. Announced as erp.make.created.',
            'params' => array(
                array('name' => 'used', 'in' => 'body', 'type' => 'list', 'max_items' => 200, 'required' => true, 'of' => array('product_id' => 'integer', 'quantity' => 'number'), 'description' => 'The goods used up: {product_id, quantity}, each product once.'),
                array('name' => 'made', 'in' => 'body', 'type' => 'list', 'max_items' => 200, 'required' => true, 'of' => array('product_id' => 'integer', 'quantity' => 'number'), 'description' => 'The goods made: {product_id, quantity}, none of them also used.'),
                array('name' => 'make_date', 'in' => 'body', 'type' => 'datetime', 'description' => 'The day it was made, not after today. Today when left out.'),
                array('name' => 'share_by', 'in' => 'body', 'type' => 'enum', 'values' => array('weight', 'quantity'), 'description' => 'How the cost is shared among the goods made.'),
                array('name' => 'note', 'in' => 'body', 'type' => 'string', 'max_length' => 255),
            ),
        ),

        array(
            'id' => 'erp.makes.cancel',
            'method' => 'POST',
            'path' => '/erp/makes/{id}/cancel',
            'scope' => 'erp:write',
            'handler' => 'erp_api_makes_cancel',
            'dry_run' => true,
            'returns' => 'ErpMake',
            'summary' => 'Undo a make',
            'description' => 'Puts the goods used back and takes the goods made out again, each at its own cost, for good: a make is not edited, it is undone and saved anew. What was sold since keeps the cost it took, and a count stops at 0. Refused with 409 make_cancelled when it is already undone, 422 period_locked when its date is locked, 409 make_busy while another make is being saved: try again. Announced as erp.make.cancelled.',
            'params' => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
                array('name' => 'reason', 'in' => 'body', 'type' => 'string', 'max_length' => 255, 'required' => true, 'description' => 'Why it is undone; kept with the make.'),
            ),
        ),

        /* ----- Reports ----------------------------------------------------- */

        array(
            'id' => 'erp.reports.aging',
            'method' => 'GET',
            'path' => '/erp/reports/aging',
            'scope' => 'erp:read',
            'handler' => 'erp_api_reports_aging',
            'returns' => 'ErpAgingReport',
            'summary' => 'Receivables or payables by age',
            'description' => 'The open invoices as they stood on as_of, added up by how far past their due date they were: not yet due, 1-30, 31-60, 61-90 and over 90 days. Only the payments and returns dated on or before as_of are taken off, so a month end asked for later gives that month end\'s position. Amounts are in the store currency at the booked rates, the figures the account balances are made of; accounts are listed largest claim first. The same figures as the panel\'s aging report.',
            'details' => 'unallocated is the money on the account on that day that is matched to no document yet, a credit from a return or an opening balance included; it is not taken off total. An opening balance entered in lines is aged by the due date of each line, beside the invoices. openings is what is still owed of opening balances in one amount, which have no due date and so are in no other figure here: what is owed in all is total plus openings, with openings_by_account beside accounts. own_debt is what the store owes the account on purchase invoices due by that day, less what it paid ahead: while it and unallocated cover what is overdue no reminder goes out. It is not taken off total either, and is 0 on the purchase side. unexplained is what the account owes beyond its open invoices and opening balance, such as money given back to a customer whose payment was taken back later: it has no due date, so it is in no bucket and not in total, and is 0 on the purchase side.',
            'params' => array(
                array('name' => 'direction', 'in' => 'query', 'type' => 'enum', 'values' => array('sales', 'purchase'), 'default' => 'sales', 'description' => 'sales for what customers owe, purchase for what the store owes suppliers.'),
                array('name' => 'as_of', 'in' => 'query', 'type' => 'datetime', 'description' => 'The day the position is taken on. Today when left out.'),
                array('name' => 'account_id', 'in' => 'query', 'type' => 'int', 'min' => 1, 'description' => 'One account only.'),
            ),
        ),

        array(
            'id' => 'erp.reports.vat',
            'method' => 'GET',
            'path' => '/erp/reports/vat',
            'scope' => 'erp:read',
            'handler' => 'erp_api_reports_vat',
            'returns' => 'ErpVatReport',
            'summary' => 'The VAT report of a period',
            'description' => 'The tax of a period\'s sales less sales returns (calculated), of purchases less returns to suppliers plus the deductible tax on expenses (deductible), and the difference: the panel\'s tax report figures. By document kind, rate, withholding code and month, in the store currency; drafts and cancelled documents count for nothing (cancelled counts them). Name a month, or from and to; the current month when neither is sent; at most two years.',
            'details' => 'The same figures as the accountant\'s pack. A rates line with at_import true is the VAT of the expenses that are all tax (tax_only), paid at customs; its net is 0. The tax of purchase lines paid on the customer\'s behalf (on_behalf) is not deductible: it is in no rates line and in neither vat nor tax2, but in on_behalf_tax of its kind, so net, vat, tax2 and on_behalf_tax less withholding make the total. on_behalf lists every line and expense paid on the customer\'s behalf by kind and rate, sales included: they are in no rates line, and in net and total of their kind; a marked sales line that carries a tax stays in rates, as that tax is declared. tax_names holds the sales side, returns taken off, by the name each invoice keeps for its taxes (GST, QST), with one line whose name and rate are null for tax without a name; its tax adds up to calculated and tax2_calculated, and it is empty when no tax of the period has a name.',
            'params' => array(
                array('name' => 'month', 'in' => 'query', 'type' => 'string', 'max_length' => 7, 'description' => 'YYYY-MM.'),
                array('name' => 'from', 'in' => 'query', 'type' => 'datetime', 'description' => 'The first day of the period, with to.'),
                array('name' => 'to', 'in' => 'query', 'type' => 'datetime', 'description' => 'The last day of the period, with from.'),
            ),
        ),

        array(
            'id' => 'erp.reports.profit',
            'method' => 'GET',
            'path' => '/erp/reports/profit',
            'scope' => 'erp:read',
            'handler' => 'erp_api_reports_profit',
            'returns' => 'ErpProfitReport',
            'summary' => 'Profit and loss of a period',
            'description' => 'The panel\'s profit report: sales (issued sales invoices less returns issued in the period), cost of goods (from the stock moves; a line with no move at an estimate, in cogs_estimated), goods_lost, goods_sent_again, purchase invoice costs without a product, expenses, exchange_difference (realised, a loss below 0), and what is left, by month, product and account. In the store currency without VAT. Margins are percentages, null without revenue. Name a month, or from and to; the current month when neither is sent; at most two years.',
            'details' => 'Rows are listed highest profit first. Not the accountant\'s books. goods_lost is goods gone without a sale, at today\'s average cost, returned goods without one at a supplier feed\'s buy price, below 0 when more was found than lost. goods_lost_parts splits it: units of returns not fit for sale (returns), less returns_in_cogs, whose cost no return invoice has taken back and cogs still holds; units refunded without coming back (without_goods), less without_goods_in_cogs the same way; the differences of applied stock counts; shelves counted at a short pick. goods_sent_again is what orders made at no price (the goods of another order sent again) cost, in the month the goods left the stock, less units back for sale; goods whose stock is not tracked count by the order\'s lines and date; it counts whatever orders says, until such an order is invoiced and cogs holds it. goods_sent_again_orders names them. gross and net are after goods_lost and goods_sent_again; product and account rows leave both out. estimated_lines are costed at today\'s average cost, or with none at a supplier feed\'s buy price of today (supplier_cost_lines, goods lost and sent again with them); uncosted_lines are lines of goods with no cost known, their profit overstated; zero_cost_lines are lines of services and digital products (neither shipped nor stock tracked) without a cost, counted as costing 0. on_behalf is what was paid on the customer\'s behalf, in none of the other figures: invoiced, paid_on with its tax, and still_to_pay_on, below 0 when more was paid than invoiced.',
            'params' => array(
                array('name' => 'month', 'in' => 'query', 'type' => 'string', 'max_length' => 7, 'description' => 'YYYY-MM.'),
                array('name' => 'from', 'in' => 'query', 'type' => 'datetime', 'description' => 'The first day of the period, with to.'),
                array('name' => 'to', 'in' => 'query', 'type' => 'datetime', 'description' => 'The last day of the period, with from.'),
                array('name' => 'orders', 'in' => 'query', 'type' => 'bool', 'description' => 'Also count the completed orders no invoice has been raised for yet, by their order date, the goods at today\'s average cost; those placed before the day the books start are left out and counted in before_books_count. Off when left out.'),
                array('name' => 'limit', 'in' => 'query', 'type' => 'int', 'min' => 1, 'max' => 500, 'default' => 50, 'description' => 'How many product, account and goods_sent_again_orders rows to list; products_count, accounts_count and goods_sent_again_orders_count say how many there are.'),
                array('name' => 'sort', 'in' => 'query', 'type' => 'enum', 'values' => array('profit', 'revenue', 'quantity'), 'default' => 'profit', 'description' => 'What products is ranked by, over all of them, before limit cuts it.'),
            ),
        ),

        array(
            'id' => 'erp.orders.profit',
            'method' => 'GET',
            'path' => '/erp/orders/{id}/profit',
            'scope' => 'erp:read',
            'handler' => 'erp_api_orders_profit',
            'returns' => 'ErpOrderProfit',
            'summary' => 'An order\'s costs and net profit',
            'description' => 'What the order screen\'s Profit card shows: revenue without tax less refunds, each cost kind (product, payment fee, marketplace deductions, shipping, other), net profit and margin (null without revenue), with the cost rows and their source. state: final, estimate or incomplete (no product cost known). Worked out by the general job after the order is finished: until then, and for an order that is no finished sale (cancelled, still open), computed is false and figures null; stale true means it is being redone. Minor units of the store currency.',
            'details' => 'order_number is the number people see, null unless the key also holds orders:read. Cost sources: invoice, average cost, bundle, the payment service, the marketplace, the carrier label, a supplier feed\'s buy price (source supplier, for a line with no average cost), a typed rate, an estimate. estimate means a rate, an estimate or a supplier feed\'s buy price is in it. Margin is a percentage.',
            'params' => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
            ),
        ),

        array(
            'id' => 'erp.profitability',
            'method' => 'GET',
            'path' => '/erp/profitability',
            'scope' => 'erp:read',
            'handler' => 'erp_api_profitability',
            'returns' => 'ErpProfitability',
            'summary' => 'Profit by product and channel over a period',
            'description' => 'Accounting > Profitability: the orders\' own profit in a period, before its expenses (/erp/reports/profit has them), split over their lines, by channel (web, or marketplace:<account id>) and by product and channel, most profitable first: units, revenue without tax, costs by kind, net profit, margin. uncomputed counts finished orders not worked out yet. Each product row carries its break-even and target-margin price from the last 90 days. Name a month, or from and to; the current month when neither is sent; at most two years.',
            'details' => 'The break-even price is the lowest unit price without tax that makes no loss, read from the last 90 days\' figures whatever the period; the target price reaches the target margin when one is set; null when it sold nothing in those days or no price can reach it. Prices are never changed from it.',
            'params' => array(
                array('name' => 'month', 'in' => 'query', 'type' => 'string', 'max_length' => 7, 'description' => 'YYYY-MM.'),
                array('name' => 'from', 'in' => 'query', 'type' => 'datetime', 'description' => 'The first day of the period, with to.'),
                array('name' => 'to', 'in' => 'query', 'type' => 'datetime', 'description' => 'The last day of the period, with from.'),
                array('name' => 'channel', 'in' => 'query', 'type' => 'string', 'max_length' => 48, 'description' => 'web, or marketplace:<account id>. Every channel when left out.'),
                array('name' => 'product_id', 'in' => 'query', 'type' => 'int', 'min' => 1, 'description' => 'One product only. Every product when left out.'),
                array('name' => 'limit', 'in' => 'query', 'type' => 'int', 'min' => 1, 'max' => 1000, 'default' => 50, 'description' => 'How many product rows to list; products_count says how many there are.'),
            ),
        ),

        array(
            'id' => 'erp.reports.cashflow',
            'method' => 'GET',
            'path' => '/erp/reports/cashflow',
            'scope' => 'erp_cash:read',
            'handler' => 'erp_api_reports_cashflow',
            'returns' => 'ErpCashflowReport',
            'summary' => 'Money in and out of the tills over a period',
            'description' => 'The panel\'s cash flow report: what came in and went out of the tills, in the store currency, by day, week or month with the running position, then till by till and by payment method. Across all tills a transfer between two own tills is left out; for one till it counts. A till in another currency is counted at its booked base value without its opening balance (foreign_tills). The period ends today at the latest, at most 1100 days; this month so far by default. The application owner must hold the ERP cash right.',
            'params' => array(
                array('name' => 'from', 'in' => 'query', 'type' => 'datetime', 'description' => 'The first day. The first of the end date\'s month when left out.'),
                array('name' => 'to', 'in' => 'query', 'type' => 'datetime', 'description' => 'The last day, today at the latest. Today when left out.'),
                array('name' => 'group', 'in' => 'query', 'type' => 'enum', 'values' => array('day', 'week', 'month'), 'description' => 'The row size. Picked from the length of the period when left out: days up to two months, weeks up to about a year, months beyond.'),
                array('name' => 'cash_account_id', 'in' => 'query', 'type' => 'int', 'min' => 1, 'description' => 'One till only. All tills when left out.'),
            ),
        ),

        array(
            'id' => 'erp.reports.cash_forecast',
            'method' => 'GET',
            'path' => '/erp/reports/cash-forecast',
            'scope' => 'erp_cash:read',
            'handler' => 'erp_api_reports_cash_forecast',
            'returns' => 'ErpCashForecast',
            'summary' => 'Money expected in and out over the next 30, 60 or 90 days',
            'description' => 'The panel\'s cash forecast, read from what is open today: open sales and purchase invoices on their due dates, next repeating invoices and expenses, unpaid expenses, cheques and notes received and given. columns: past due, then thirty days each; position is the expected balance after each, from the store-currency tills\' cash less cheque_tills. kinds splits by source per column; items lists the movements by date (source, source_id), up to limit. Store currency; nothing is written. The owner must hold the ERP cash right.',
            'details' => 'Drafts and cancelled documents are left out. Past due is counted as if settled today. A repeating invoice falls on the due date the account\'s term gives it. The cheque tills\' cheques are counted on their own dates instead of in cash. A till in another currency is not counted (foreign_tills); a repeating document in another currency with no exchange rate recorded for today is left out (unpriced).',
            'params' => array(
                array('name' => 'horizon', 'in' => 'query', 'type' => 'enum', 'values' => array('30', '60', '90'), 'default' => '90', 'description' => 'How many days ahead.'),
                array('name' => 'limit', 'in' => 'query', 'type' => 'int', 'min' => 1, 'max' => 500, 'default' => 100, 'description' => 'How many items to list; items_count says how many there are.'),
            ),
        ),

        /* ----- Dashboard --------------------------------------------------- */

        array(
            'id' => 'erp.dashboard',
            'method' => 'GET',
            'path' => '/erp/dashboard',
            'scope' => 'erp:read',
            'handler' => 'erp_api_dashboard',
            'returns' => 'ErpDashboard',
            'summary' => 'The figures of the ERP dashboard',
            'description' => 'What the module\'s first screen shows: what customers owe and the store owes, late and due within seven days, by age, with the accounts owing the oldest money; this month\'s net sales, profit and expenses; expenses to pay; products at or below minimum stock; accounts over their credit limit; open quotes; purchase orders waiting. cash (tills and today\'s money in and out) is filled only when the key holds erp_cash:read and its owner the ERP cash right, else null. Store currency.',
            'details' => 'Meant for a morning summary or an assistant\'s question. total counts open invoices; openings is what is still owed of openings_count accounts\' opening balances, in no other figure of that side: name both when asked what is owed.',
            'params' => array(
                array('name' => 'top', 'in' => 'query', 'type' => 'int', 'min' => 1, 'max' => 50, 'default' => 5, 'description' => 'How many overdue accounts to list on each side.'),
                array('name' => 'orders', 'in' => 'query', 'type' => 'bool', 'description' => 'Count this month\'s completed orders without an invoice in the month\'s figures, as the profit report does. Off when left out.'),
            ),
        ),

    );
}

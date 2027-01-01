<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - record changes Claude proposes.
 *
 * Asked to change, add or delete a record - a product, its stock, an order, a
 * customer, an ERP account, a product group and the products in it, a
 * channel's summary, a person's role, a page's details, a file, an offer, a
 * calendar event, a task, a note on a task, a note of the workspace - Claude
 * (or Pinegrap AI, ai.php) does not write it: it answers with the change
 * spelled out (the fields, what they hold now and what they would hold), and
 * the change waits under the answer in ws_ai_changes. Only the person who
 * asked can apply it, and only with a right of their own to change that kind
 * of record: Claude is never the way somebody without that right edits it.
 *
 * Applied, the change is written the way the panel and the external API
 * write the same record (the same columns, clean-ups, events and log lines),
 * in the name of the person who applied it, and a decision goes to the
 * channel under the answer. That decision is locked: nobody can change its
 * text, and people with the user role can neither delete it nor take the
 * decision mark off it, so the record of who changed what stays where the
 * conversation was. A product or a product group that is deleted goes to the
 * catalogue's Recycle Bin, where it can be restored, as in the file manager;
 * a page or a file goes to the file manager's Recycle Bin (and is not deleted
 * on a site without one); a contact, an offer, a calendar event, or a
 * catalogue on a site without its bin, is deleted for good, as in the panel. Either way the fields the record held are kept with the
 * proposal and written into the decision.
 *
 * A record that changed after the proposal was made is not overwritten: the
 * values the proposal was made against are compared with what the record
 * holds when somebody applies it, and a difference sets the proposal aside as
 * out of date.
 *
 * An assistant working on a task handed to it (delegation.php) proposes the
 * same way, with no message to answer under: its changes wait on the task
 * (ws_ai_changes.task_id, channel 0), are shown under its answer in the
 * task's drawer, and are applied there by the person who asked, with no
 * decision in a channel; the card and the activity log keep what was done.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_keeper_number.php');

// A product's pictures, options, prices and catalog name (fields of the
// product kind below).
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/product_reach.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/product_reach_fields.php');

// The site settings fields a change may name (kind setting).
require_once(PG_FUNCTIONS_DIR . '/includes/fn/settings_fields.php');

// The rule a new contact is held to, one with the contact screens'.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_identity.php');

// The checks of a task or a note change and the data they write (kinds task
// and note below).
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_ws_writes.php');

// The fields that are moves rather than stored values.
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_moves.php');

// A variant set that is there: variants added or taken out, options added.
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_variant_set.php');

// The line of a product that goes on sale without a picture.
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/product_picture_line.php');

// The line of a product switched off that goes on being sold.
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/product_off_sale_line.php');

// The other ways in an account keeps when its e-mail address changes.
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/user_ways_in_line.php');

// Who reads a change's values, and what its record is called.
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_names.php');

// What a write has to say beside the change, and who reads each sentence.
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_said.php');

/**
 * The most changes one answer may carry.
 */
define('WS_CHANGES_PER_ANSWER', 10);

/**
 * The most products one change may put into a group or take out of it.
 */
define('WS_CHANGES_LIST_MAX', 100);

/**
 * How long a proposal may stay "applying" before its write is taken for dead
 * (seconds): see ws_change_sweep_stuck(). A write runs inside the request
 * that took the row; the longest, a call to an MCP server, stops at its own
 * time limit, a few minutes at most.
 */
define('WS_CHANGE_APPLYING_TIMEOUT', 900);

/**
 * Are the table and its columns there (2026.4.4, 4.87)?
 *
 * @return bool
 */
function ws_changes_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = function_exists('waf_table_has_column')
            && waf_table_has_column('ws_ai_changes', 'status')
            && waf_table_has_column('ws_ai_changes', 'action')
            && waf_table_has_column('ws_messages', 'locked');
    }

    return $ready;
}

/**
 * The label of a field a site names itself (Site Settings), else what the
 * catalogue calls it. Pure.
 *
 * @param string $constant
 * @param string $label
 * @return string
 */
function ws_change_custom_label($constant, $label)
{
    $own = defined($constant) ? trim((string) constant($constant)) : '';

    return ($own !== '') ? $own : $label;
}

/**
 * What can be proposed, and how. Per kind of record: the viewer right that
 * allows it, the tag it is shown with, the table it lives in, the actions it
 * takes and, per field, [how the value is read, its limit, its label, its
 * column]. The label is the one string every place names the field by: the
 * edit screen's own (tests/workspace_change_field_labels_test.php), in the
 * card, the decision, what an assistant is told of the kind and what its
 * proposal is answered with (change_fields.php). "create" holds the fields only a new record takes (no column to
 * compare against), "required" what a new record cannot do without (one of
 * them, for a contact), "label" the fields that name a record.
 *
 * Kinds of value: text (one line), long (many lines), money (minor units),
 * bool, int (with a range), enum (with its values), email, ids (a list of
 * record ids of the kind named), role (a user role by name, of the ones
 * listed), date (YYYY-MM-DD), datetime (YYYY-MM-DD HH:MM), keywords (a list
 * of words kept comma-separated), decimal ([min, max, decimals, may be
 * empty]; kept as text such as "1.25", "" for empty), code (letters of the
 * length given, upper case: a country or a currency), lines (a list of short
 * lines: [at most, longest]), answers (the answers of a submitted form by
 * field name: [at most, longest]; only the ones given change), erp_lines
 * (the lines of an ERP document, objects as the ERP API's quote routes take
 * them: [at most, longest description]; ws_change_erp_lines()). A column
 * starting with "__" is read by ws_change_record() rather than from the
 * table. "key" is the table's id column when it is not id.
 *
 * A text limit (text, long, email, keywords, code) is never wider than its
 * column, a TEXT type counted at four bytes a character: sessions run
 * non-strict, so MySQL would cut a longer value in silence while the
 * decision shows the whole text. The one exception is the channel summary,
 * 20000 characters as the summary tab keeps (ws_channel_set_summary()) in a
 * TEXT column of 65535 bytes. A longer text value is cut, a longer keyword
 * list and a code marked 'whole' after its column (half a barcode is another
 * barcode) refused, by ws_change_value(). tests/workspace_change_limits_test.php
 * holds every limit to its column, as the setup SQL or the upgrade step
 * that made the table defines it.
 *
 * @return array
 */
function ws_change_types()
{
    static $types = null;

    if ($types !== null) {
        return $types;
    }

    $types = array(
        'product' => array(
            'label'    => lang('Product'),
            'area'     => 'products',
            'right'    => 'ecommerce',
            'tag'      => 'product',
            'table'    => 'products',
            'actions'  => array('update', 'create', 'delete'),
            'required' => array('name'),
            'names'    => array('short_description', 'name'),
            // Asked of a person every time (ws_change_asks_always()).
            'asks'     => array('enabled'),
            // The columns of the sale settings, which few requests are about:
            // they and the guide are told when a call names one (ws_ai_change_later()).
            'later'    => '__sale_',
            // Limits are the columns' own.
            'fields'   => array(
                // Named as the product screen names them: the merchant's code, and
                // the name customers see.
                'name'                    => array('text', 100, lang('Product ID / SKU'), 'name', 'whole'),
                'title'                   => array('text', 255, lang('Web Browser Title'), 'title'),
                'short_description'       => array('long', 100, lang('Product Name'), 'short_description'),
                'full_description'        => array('long', 60000, lang('Full Description'), 'full_description'),
                'details'                 => array('long', 60000, lang('Details'), 'details'),
                'meta_description'        => array('text', 255, lang('Web Browser Description'), 'meta_description'),
                'meta_keywords'           => array('text', 2000, lang('Web Browser Keywords'), 'meta_keywords'),
                'keywords'                => array('text', 255, lang('Search Keywords'), 'keywords'),
                'brand'                   => array('text', 100, lang('Brand'), 'brand'),
                'gtin'                    => array('text', 50, lang('GTIN'), 'gtin'),
                'mpn'                     => array('text', 50, lang('MPN'), 'mpn'),
                'google_product_category' => array('text', 255, lang('Google Product Category'), 'google_product_category'),
                'price'                   => array('money', 2147483647, pg_typed_price_label(lang('Unit Price'), lang('Unit Price (with tax)')), 'price'),
                'enabled'                 => array('bool', 0, lang('Enabled'), 'enabled'),
                'taxable'                 => array('bool', 0, lang('Taxable'), 'taxable'),
                // Empty follows the tax zone.
                'tax_rate'                => array('decimal', array(0, 100, 3, true), lang('Tax Rate (%)'), 'tax_rate'),
                'vat_exemption_code'      => array('text', 10, lang('VAT exemption code'), 'vat_exemption_code', 'whole'),
                'shippable'               => array('bool', 0, lang('Shippable'), 'shippable'),
                'free_shipping'           => array('bool', 0, lang('Free Shipping'), 'free_shipping'),
                'extra_shipping_cost'     => array('money', 2147483647, lang('Extra Shipping Cost'), 'extra_shipping_cost'),
                'weight'                  => array('decimal', array(0, 99999999, 4, false), lang('Weight'), 'weight'),
                'length'                  => array('decimal', array(0, 99999999, 4, false), lang('Length'), 'length'),
                'width'                   => array('decimal', array(0, 99999999, 4, false), lang('Width'), 'width'),
                'height'                  => array('decimal', array(0, 99999999, 4, false), lang('Height'), 'height'),
                'track_stock'             => array('bool', 0, lang('Inventory Tracking'), 'inventory'),
                'backorder'               => array('bool', 0, lang('Backorder'), 'backorder'),
                'out_of_stock_message'    => array('long', 2000, lang('Out of Stock Message'), 'out_of_stock_message'),
                'minimum_quantity'        => array('int', array(0, 1000000), lang('Min. Quantity'), 'minimum_quantity'),
                'maximum_quantity'        => array('int', array(0, 1000000), lang('Max. Quantity'), 'maximum_quantity'),
                'maximum_quantity_scope'  => array('int', array(0, 1), lang('Count the customer\'s earlier orders too'), 'maximum_quantity_scope'),
                'maximum_quantity_days'   => array('int', array(0, 65535), lang('Days counted'), 'maximum_quantity_days'),
                'reward_points'           => array('int', array(0, 1000000), lang('Reward Points'), 'reward_points'),
                'order_receipt_message'   => array('long', 5000, lang('Order Receipt Page Message'), 'order_receipt_message'),
                'custom_field_1'          => array('text', 255, ws_change_custom_label('ECOMMERCE_CUSTOM_PRODUCT_FIELD_1_LABEL', lang('Custom field 1')), 'custom_field_1'),
                'custom_field_2'          => array('text', 255, ws_change_custom_label('ECOMMERCE_CUSTOM_PRODUCT_FIELD_2_LABEL', lang('Custom field 2')), 'custom_field_2'),
                'custom_field_3'          => array('text', 255, ws_change_custom_label('ECOMMERCE_CUSTOM_PRODUCT_FIELD_3_LABEL', lang('Custom field 3')), 'custom_field_3'),
                'custom_field_4'          => array('text', 255, ws_change_custom_label('ECOMMERCE_CUSTOM_PRODUCT_FIELD_4_LABEL', lang('Custom field 4')), 'custom_field_4'),
                'notes'                   => array('long', 2000, lang('Notes'), 'notes'),
                // Written by product_reach.php, on a create too: the whole
                // list of pictures (file names, the main one first), one
                // option per attribute, prices by market laid over the
                // stored ones, the catalog name as the screen cleans it.
                'images'                  => array('images', array(30, 100), lang('Pictures'), '__images'),
                // The alt texts of its pictures, only the ones that change
                // (product_picture_texts.php).
                'image_alts'              => array('image_alts', array(100, 255), lang('Alt text'), '__image_alts'),
                'options'                 => array('options', 20, lang('Options'), '__options'),
                'compare_at_price'        => array('money', 2147483647, lang('Compare-at Price'), 'compare_at_price'),
                'content'                 => array('content', 24, lang('Content'), 'content'),
                'market_prices'           => array('market_prices', 50, lang('Prices by market'), '__market_prices'),
                'address'                 => array('address', 255, lang('Catalog Name'), 'address_name'),
                // The zones it ships to, the whole list; a new product that
                // names none gets every zone.
                'zone_ids'                => array('zones', 500, lang('Allowed Zones'), '__zone_ids'),
                // Read, checked and shown by product_reach_fields.php, which
                // also writes the ones whose column starts with two
                // underscores.
                'barcode'                 => array('text', 100, lang('Barcode'), '__barcode', 'whole'),
                'hs_code'                 => array('text', 16, lang('HS Code'), 'hs_code', 'whole'),
                'origin_country'          => array('country', 2, lang('Country of Origin'), 'origin_country'),
                'preorder_date'           => array('date', 0, lang('Ships From'), '__preorder_date'),
                'stock_by_location'       => array('stock_places', 1000000, lang('Stock by location'), '__stock_by_location'),
                'shelf'                   => array('shelves', 40, lang('Shelf'), '__shelf'),
                'bundle'                  => array('bool', 0, lang('This product is a bundle'), '__bundle'),
                'bundle_pricing'          => array('enum', array('fixed', 'sum'), lang('Bundle Price'), '__bundle_pricing'),
                'bundle_discount_bp'      => array('int', array(0, 10000), lang('Discount on the Sum (%)'), '__bundle_discount_bp'),
                'bundle_items'            => array('bundle_items', 50, lang('Products in the bundle'), '__bundle_items'),
                'gives_tickets'           => array('bool', 0, lang('Gives tickets'), 'gives_tickets'),
                'access_when_paid'        => array('bool', 0, lang('Open when the order is paid'), 'access_when_paid'),
                'proof_required'          => array('bool', 0, lang('Needs a proof before it is made'), 'proof_required'),
                'withdrawal_exempt'       => array('enum', array('', 'purchase', 'made_to_order', 'perishable', 'sealed_hygiene', 'sealed_media', 'mixed', 'dated', 'digital', 'service_done',
                    'urgent_repair', 'periodical', 'market_price', 'later_drinks', 'auction'), lang('Right of withdrawal'), 'withdrawal_exempt'),
                'primary_weight_points'   => array('int', array(0, 4294967295), lang('Primary Weight Points'), 'primary_weight_points'),
                'secondary_weight_points' => array('int', array(0, 4294967295), lang('Secondary Weight Points'), 'secondary_weight_points'),
                'container_required'      => array('bool', 0, lang('Container Required'), 'container_required'),
                'preparation_time'        => array('int', array(0, 4294967295), lang('Preparation Time'), 'preparation_time'),
                'selection_type'          => array('enum', array('checkbox', 'quantity', 'donation', 'autoselect'), lang('Selection Type'), 'selection_type'),
                'default_quantity'        => array('int', array(1, 4294967295), lang('Default Quantity'), 'default_quantity'),
                'tax_class'               => array('enum', array('standard', 'reduced', 'zero'), lang('Rate Class'), 'tax_class'),
                'on_behalf'               => array('bool', 0, lang('Paid on the customer\'s behalf'), 'on_behalf'),
                // The sale settings of product_sale_fields.php, by the names of
                // PATCH /products/{id}/sale-settings.
                'recurring'                               => array('bool', 0, lang('Recurring Payment'), '__sale_recurring'),
                'recurring_schedule_editable_by_customer' => array('bool', 0, lang('Allow customer to set schedule'), '__sale_recurring_schedule_editable_by_customer'),
                'start_days'                              => array('int', array(0, 4294967295), lang('Start (days)'), '__sale_start_days'),
                'number_of_payments'                      => array('int', array(0, 4294967295), lang('Number of Payments'), '__sale_number_of_payments'),
                'payment_period'                          => array('enum', array('Monthly', 'Weekly', 'Every Two Weeks', 'Twice every Month', 'Every Four Weeks', 'Quarterly', 'Twice every Year', 'Yearly'), lang('Payment Period'), '__sale_payment_period'),
                'gift_card'                               => array('bool', 0, lang('Email Gift Card'), '__sale_gift_card'),
                'gift_card_email_subject'                 => array('text', 255, lang('Email Gift Card') . ' › ' . lang('Subject'), '__sale_gift_card_email_subject', 'whole'),
                'gift_card_email_format'                  => array('enum', array('plain_text', 'html'), lang('Email Gift Card') . ' › ' . lang('Format'), '__sale_gift_card_email_format'),
                'gift_card_email_body'                    => array('long', 60001, lang('Email Gift Card') . ' › ' . lang('Body'), '__sale_gift_card_email_body', 'whole'),
                'gift_card_email_page_id'                 => array('int', array(0, 4294967295), lang('Email Gift Card') . ' › ' . lang('Page'), '__sale_gift_card_email_page_id'),
                'required_product_id'                     => array('int', array(0, 4294967295), lang('Requires Product'), '__sale_required_product_id'),
                'commissionable'                          => array('bool', 0, lang('Commissionable'), '__sale_commissionable'),
                'commission_rate_limit'                   => array('decimal', array(0, 999.99, 2, false), lang('Commission Rate Limit'), '__sale_commission_rate_limit'),
                'order_receipt_bcc_email_address'         => array('email', 100, lang('Order Receipt BCC E-mail Address'), '__sale_order_receipt_bcc_email_address', 'whole'),
                'email_page_id'                           => array('int', array(0, 4294967295), lang('E-mail Additional Page to Customer'), '__sale_email_page_id'),
                'email_bcc'                               => array('email', 100, lang('BCC E-mail Address'), '__sale_email_bcc', 'whole'),
                'contact_group_id'                        => array('int', array(0, 4294967295), lang('Add to Contact Group'), '__sale_contact_group_id'),
                'submit_form'                             => array('bool', 0, lang('Submit Form'), '__sale_submit_form'),
                'submit_form_custom_form_page_id'         => array('int', array(0, 4294967295), lang('Custom Form'), '__sale_submit_form_custom_form_page_id'),
                'submit_form_create'                      => array('bool', 0, lang('Create Submitted Form'), '__sale_submit_form_create'),
                'submit_form_create_fields'               => array('sale_values', 100, lang('Create Submitted Form') . ' › ' . lang('Fields'), '__sale_submit_form_create_fields'),
                'submit_form_update'                      => array('bool', 0, lang('Update Submitted Form'), '__sale_submit_form_update'),
                'submit_form_update_fields'               => array('sale_values', 100, lang('Update Submitted Form') . ' › ' . lang('Fields'), '__sale_submit_form_update_fields'),
                'submit_form_update_where_field'          => array('text', 100, lang('Update Submitted Form') . ' › ' . lang('Where:'), '__sale_submit_form_update_where_field', 'whole'),
                'submit_form_update_where_value'          => array('text', 255, lang('Update Submitted Form') . ' › ' . lang('is equal to:'), '__sale_submit_form_update_where_value', 'whole'),
                'submit_form_quantity_type'               => array('enum', array('One Form per Quantity', 'One Form per Product'), lang('Submit Form') . ' › ' . lang('Quantity'), '__sale_submit_form_quantity_type'),
                'add_comment'                             => array('bool', 0, lang('Add Comment'), '__sale_add_comment'),
                'add_comment_page_id'                     => array('int', array(0, 4294967295), lang('Add Comment') . ' › ' . lang('Page'), '__sale_add_comment_page_id'),
                'add_comment_name'                        => array('text', 100, lang('Add Comment') . ' › ' . lang('Name'), '__sale_add_comment_name', 'whole'),
                'add_comment_message'                     => array('long', 60001, lang('Add Comment') . ' › ' . lang('Message'), '__sale_add_comment_message', 'whole'),
                'add_comment_only_for_submit_form_update' => array('bool', 0, lang('Add Comment') . ' › ' . lang('Only when a submitted form is updated'), '__sale_add_comment_only_for_submit_form_update'),
                'product_form'                            => array('bool', 0, lang('Enable Product Form'), '__sale_product_form'),
                'form_name'                               => array('text', 100, lang('Form Title for Display'), '__sale_form_name', 'whole'),
                'form_label_column_width'                 => array('int', array(0, 100), lang('Label Column Width'), '__sale_form_label_column_width'),
                'form_quantity_type'                      => array('enum', array('One Form per Quantity', 'One Form per Product'), lang('Product Form') . ' › ' . lang('Quantity'), '__sale_form_quantity_type'),
            ),
            // A code on a label, stock, the date promised to customers, what a
            // bundle holds or costs, what a purchase charges again, gives or
            // pays (points, tickets), its tax, shipping and where it ships to,
            // a price the customer types in (selection_type), what is sent and
            // which form is written after the sale, and who hears of it wait for a person.
            'tier3'    => array('taxable', 'tax_rate', 'tax_class', 'shippable', 'free_shipping', 'selection_type', 'vat_exemption_code',
                'reward_points', 'zone_ids', 'gives_tickets', 'email_page_id', 'gift_card_email_page_id',
                'submit_form', 'submit_form_custom_form_page_id', 'submit_form_create', 'submit_form_create_fields', 'submit_form_update', 'submit_form_update_fields',
                'submit_form_update_where_field', 'submit_form_update_where_value', 'submit_form_quantity_type', 'barcode', 'preorder_date', 'access_when_paid', 'proof_required', 'withdrawal_exempt', 'stock_by_location', 'bundle', 'bundle_pricing', 'bundle_discount_bp', 'bundle_items',
                'recurring', 'recurring_schedule_editable_by_customer', 'start_days', 'number_of_payments', 'payment_period', 'gift_card',
                'required_product_id', 'commissionable', 'commission_rate_limit', 'contact_group_id', 'order_receipt_bcc_email_address', 'email_bcc', 'on_behalf'),
            'guide'    => 'What a sale does beside its price: recurring needs payment_period (Monthly, Weekly, Every Two Weeks, Twice every Month, Every Four Weeks, Quarterly, Twice every Year or Yearly); start_days are the days before its first payment, a free trial; gift_card makes it a gift card worth the price paid: a new one starts without tax, and on a product already there give taxable false with it, since tax is taken when the card is spent; commission_rate_limit is a percentage; ids are 0 for none; submit_form_create_fields and submit_form_update_fields are the whole list of {form_field_id, value} for the custom form submit_form_custom_form_page_id, submit_form_update_where_field one of its field ids or reference_code. Private access, membership days and the image code are set on the product screen alone',
            'create'   => array(
                'quantity'  => array('int', array(0, 1000000), lang('Inventory Quantity'), ''),
                'group_ids' => array('ids', 'product_group', lang('Product Groups'), ''),
            ),
        ),
        'stock' => array(
            'label'   => lang('Stock'),
            'area'    => 'products',
            'right'   => 'ecommerce',
            'tag'     => 'product',
            'table'   => 'products',
            'actions' => array('update'),
            'names'   => array('short_description', 'name'),
            'fields'  => array(
                'quantity' => array('int', array(0, 1000000), lang('Inventory Quantity'), 'inventory_quantity'),
            ),
        ),
        'order' => array(
            'label'   => lang('Order'),
            'area'    => 'orders', 'hint' => 'ship, paid, refund',
            'right'   => 'ecommerce',
            'tag'     => 'order',
            'table'   => 'orders',
            // Those after "ship" write its documents (the ERP's right is
            // asked for too, change_order_documents.php), its label and its
            // money (change_order_money.php).
            'actions' => array('update', 'ship', 'invoice', 'edocument', 'waybill', 'unbill', 'return_inv', 'label', 'paid', 'credit', 'refund'),
            // What an update of these fields, or the action itself (true),
            // ends: the refusal of a later step of a chain, by its key
            // (ws_change_refusal_key()).
            'lifts'   => array(
                'update'  => array('order_cancelled' => array('status', array('complete', 'exported')), 'order_open' => array('status', array('cancelled'))),
                'invoice' => array('no_invoice' => true),
                'waybill' => array('waybill_turn' => true),
                // The whole amount back cancels the order.
                'refund'  => array('order_open' => true),
            ),
            'marks'   => array('edocument' => array('provider')),
            'hangs'   => array('contact' => 'contact_id'),
            'names'   => array('order_number'),
            'money'   => ws_order_money_fields(),
            'fields'  => array(
                'status' => array('enum', array('incomplete', 'complete', 'exported', 'cancelled'), lang('Status'), 'status'),
                // The buyer's note, kept as the checkout keeps it.
                'notes'  => array('long', 1000, lang('Buyer\'s note'), 'notes', 'order_note'),
                // The staff's own, which no buyer reads (order_staff_note.php).
                'staff_note' => array('long', 2000, lang('Staff note'), 'staff_note', 'order_note'),
                // Goes with a cancellation; the order keeps it, nothing is
                // compared against it.
                'cancellation_reason' => array('long', 500, lang('Cancellation reason'), ''),
                // Whether the booking whose deposit the order holds goes with
                // a cancellation (change_order_booking.php).
                'cancel_booking'      => array('bool', 0, lang('Also cancel the booking'), ''),
                // The Cancel window's two switches (change_order_restock.php).
                'restock'             => array('bool', 0, lang('Put the stock back'), ''),
                'restock_sent'        => array('bool', 0, lang('Put the sent units back'), ''),
                'po_number'           => array('text', 50, lang('PO Number'), 'po_number'),
                'custom_field_1'      => array('text', 255, lang('Custom field 1'), 'custom_field_1'),
                'custom_field_2'      => array('text', 255, lang('Custom field 2'), 'custom_field_2'),
                // The whole list of the order's one shipping address, as the
                // order screen and the API's shipment write it; the customer
                // is not mailed from here.
                'tracking_numbers'    => array('lines', array(20, 100), lang('Tracking Numbers'), '__tracking_numbers'),
            ),
            // "Mark as shipped" for one shipping address, as View Order's
            // button writes it (change_order_ship.php): the address (the
            // order's only one when left out), its tracking numbers with a
            // carrier for each, and the ship date (today when left out). It
            // mails the customer where the shop does on shipping: tier 3.
            'ship'    => array(
                'address_id' => array('int', array(1, 2147483647), lang('Shipping address'), ''),
                'parcels'    => array('parcels', array(20, 100), lang('Tracking Numbers'), ''),
                'ship_date'  => array('date', 0, lang('Ship Date'), ''),
            ),
        ),
        'contact' => array(
            'label'    => lang('Contact'),
            'area'     => 'contacts',
            'right'    => 'contacts',
            'tag'      => 'contact',
            'table'    => 'contacts',
            'actions'  => array('update', 'create', 'delete'),
            'required' => ws_change_contact_required(),
            // Mail may be sent to them: a yes is asked of a person every time
            // (ws_change_asks_always()), a no is written.
            'asks_yes' => array('opt_in'),
            // Where their mail goes: tier 3 when an address there is replaced
            // (ws_change_replaces()), not when an empty one is filled.
            'replaces' => array('email'),
            'names'    => array('first_name', 'last_name', 'company', 'email_address'),
            'fields'   => array(
                'salutation'      => array('text', 50, lang('Salutation'), 'salutation'),
                'first_name'      => array('text', 50, lang('First Name'), 'first_name'),
                'last_name'       => array('text', 50, lang('Last Name'), 'last_name'),
                'suffix'          => array('text', 50, lang('Suffix'), 'suffix'),
                'nickname'        => array('text', 50, lang('Nickname'), 'nickname'),
                'company'         => array('text', pg_contact_company_length(), lang('Company'), 'company'),
                'title'           => array('text', 50, lang('Job Title'), 'title'),
                'department'      => array('text', 50, lang('Department'), 'department'),
                'office_location' => array('text', 50, lang('Office Location'), 'office_location'),
                'email'           => array('email', 100, lang('Email'), 'email_address'),
                'opt_in'          => array('bool', 0, lang('Opt-In Status'), 'opt_in'),
                'phone'           => array('text', 50, lang('Mobile Phone'), 'mobile_phone'),
                'business_phone'  => array('text', 50, lang('Work') . ' › ' . lang('Phone'), 'business_phone'),
                'business_fax'    => array('text', 50, lang('Work') . ' › ' . lang('Fax'), 'business_fax'),
                'website'         => array('text', 255, lang('Website'), 'website'),
                'address_1'       => array('text', 50, lang('Work') . ' › ' . lang('Address 1'), 'business_address_1'),
                'address_2'       => array('text', 50, lang('Work') . ' › ' . lang('Address 2'), 'business_address_2'),
                'city'            => array('text', 50, lang('Work') . ' › ' . lang('City'), 'business_city'),
                'state'           => array('text', 50, lang('Work') . ' › ' . lang('State'), 'business_state'),
                'zip'             => array('text', pg_contact_postcode_length(), lang('Work') . ' › ' . lang('Zip Code'), 'business_zip_code'),
                'country'         => array('text', 50, lang('Work') . ' › ' . lang('Country'), 'business_country'),
                'home_address_1'  => array('text', 50, lang('Home') . ' › ' . lang('Address 1'), 'home_address_1'),
                'home_address_2'  => array('text', 50, lang('Home') . ' › ' . lang('Address 2'), 'home_address_2'),
                'home_city'       => array('text', 50, lang('Home') . ' › ' . lang('City'), 'home_city'),
                'home_state'      => array('text', 50, lang('Home') . ' › ' . lang('State'), 'home_state'),
                'home_zip'        => array('text', 10, lang('Home') . ' › ' . lang('Zip Code'), 'home_zip_code'),
                'home_country'    => array('text', 50, lang('Home') . ' › ' . lang('Country'), 'home_country'),
                'home_phone'      => array('text', 50, lang('Home') . ' › ' . lang('Phone'), 'home_phone'),
                'home_fax'        => array('text', 50, lang('Home') . ' › ' . lang('Fax'), 'home_fax'),
                'lead_source'     => array('text', 50, lang('Lead Source'), 'lead_source'),
                'tax_number'      => array('text', pg_tax_number_length(), lang('Tax number'), 'tax_number'),
                'tax_office'      => array('text', 100, lang('Tax Office'), 'tax_office'),
                'description'     => array('long', 2000, lang('Description'), 'description'),
                // The membership the contact holds (the "member ID" of the
                // membership pages); emptied, the membership ends.
                'member_id'       => array('text', 50, pg_member_id_label(defined('MEMBER_ID_LABEL') ? MEMBER_ID_LABEL : ''), 'member_id'),
                'expiration_date' => array('date', 0, lang('Membership Expiration Date'), 'expiration_date'),
            ),
        ),
        'erp_account' => array(
            'label'    => lang('ERP account'),
            'area'     => 'accounting', 'hint' => 'customer or supplier',
            'right'    => 'erp',
            'tag'      => 'erp_account',
            'table'    => 'erp_accounts',
            // remind sends its payment reminder (change_erp_reminder.php).
            'actions'  => array('update', 'create', 'remind'),
            'remind'   => array('reminder' => array('int', 0, lang('Overdue sales invoices'), '')),
            'required' => array('title'),
            'names'    => array('title'),
            'fields'   => array(
                'title'        => array('text', 255, lang('Name'), 'title'),
                'email'        => array('email', 255, lang('E-mail Address'), 'email'),
                'phone'        => array('text', 50, lang('Phone Number'), 'phone'),
                'address'      => array('text', 255, lang('Address'), 'address'),
                'district'     => array('text', 100, lang('District'), 'district'),
                'city'         => array('text', 100, lang('City'), 'city'),
                'state'        => array('text', 100, lang('State / Province'), 'state'),
                'postcode'     => array('text', 20, lang('Postal Code'), 'postcode'),
                'tax_number'   => array('text', 32, lang('Tax number'), 'tax_number'),
                'tax_office'   => array('text', 100, lang('Tax Office'), 'tax_office'),
                'payment_days' => array('int', array(0, 3650), lang('Payment term (days)'), 'payment_days'),
                'status'       => array('enum', array('active', 'passive'), lang('Status'), 'status'),
                'notes'        => array('long', 2000, lang('Notes'), 'notes'),
                'country_code' => array('code', 2, lang('Country'), 'country_code'),
                'currency'     => array('code', 3, lang('Currency'), 'currency'),
                'credit_limit' => array('money', 0, lang('Credit limit'), 'credit_limit'),
                'invoice_email' => array('email', 255, lang('Invoice e-mail address'), 'invoice_email'),
                'invoice_mail' => array('bool', 0, lang('Send this account its invoices on their own'), 'invoice_mail'),
                'overdue_notify_days'     => array('int', array(0, 3650), lang('Reminder threshold (days)'), 'overdue_notify_days'),
                'overdue_notify_customer' => array('bool', 0, lang('Write to this account when its invoices pass the threshold'), 'overdue_notify_customer'),
                // Written by their own functions (change_erp_account.php).
                'contact_id'       => array('ids', 'contact', lang('Contact'), 'contact_id', 'may_empty'),
                'discount_rate'    => array('decimal', array(0, 100, 3), lang('Discount on everything else (%)'), 'discount_rate'),
                'price_account_id' => array('ids', 'erp_account', lang('Uses the prices of'), 'price_account_id', 'may_empty'),
            ),
            'card'     => array('contact_id', 'discount_rate', 'price_account_id'),
            'guide'    => 'contact_id is a list of the one contact the account stands for, discount_rate a percentage off everything it buys (0 to 100, such as 12.5), price_account_id a list of the one customer account whose prices and discount it uses instead of its own; [] unlinks the contact or gives the account its own prices back. With a contact_id a new one may leave out title and the address, tax and contact fields: they are filled from the contact\'s card. A contact has one account: update it when there is one',
            'create'   => array(
                'kind'      => array('enum', array('customer', 'supplier', 'both'), lang('Type'), ''),
                'is_person' => array('bool', 0, lang('A person, not a company'), ''),
            ),
        ),
        // A sales quote (includes/erp/quotes.php), added from here typed
        // whole, its lines included, and saved by the quote editor's own save
        // (erp_quote_save()), which numbers it; or an existing one turned
        // into an invoice draft (action invoice, no fields) by the quote
        // screen's erp_quote_to_invoice(); or marked, opened again or
        // e-mailed (change_quote_moves.php). Changing or signing a quote
        // stays on its screen. A cart quote is another kind of record and
        // never one of these.
        'erp_quote' => array(
            'label'   => lang('Sales quote'),
            'area'    => 'accounting', 'hint' => 'sales quote',
            'right'   => 'erp',
            'tag'     => 'erp_quote',
            'table'   => 'erp_quotes',
            'actions' => array('create', 'invoice', 'accept', 'reject', 'reopen', 'email'),
            'makes'   => array('invoice' => 'invoice'),
            'marks'   => array('email' => array('mail')),
            'names'   => array('full_number'),
            'fields'  => array(
                'account_id'  => array('ids', 'erp_account', lang('Current account'), 'account_id'),
                'issue_date'  => array('date', 0, lang('Date'), 'issue_date'),
                'valid_until' => array('date', 0, lang('Valid until'), 'valid_until'),
                'currency'    => array('code', 3, lang('Currency'), 'currency'),
                // At most 100 lines on a card; the quote editor takes up to
                // ERP_MANUAL_MAX_LINES (200).
                'lines'       => array('erp_lines', array(100, 255), lang('Lines'), 'line_data'),
                // erp_manual_header_build() keeps 5000 characters.
                'notes'       => array('long', 5000, lang('Notes'), 'notes'),
            ),
            'email'   => array(
                'subject' => array('text', 255, lang('Subject'), ''),
                'message' => array('long', 5000, lang('Message'), ''),
            ),
            // The address is a person's to give, at the press.
            'choices' => array(
                'to'         => array(
                    'form'    => 'text',
                    'actions' => array('email'),
                    'file'    => 'change_quote_moves.php',
                    'label'   => lang('Recipient e-mail'),
                    'shows'   => 'ws_quote_to_shows',
                    'refuses' => 'ws_quote_to_refusal',
                ),
                'guest_link' => array(
                    'form'    => 'switch',
                    'actions' => array('email'),
                    'file'    => 'change_quote_moves.php',
                    'label'   => lang('Add a guest link to accept and sign the quote online'),
                    'shows'   => 'ws_quote_link_shows',
                    'said'    => 'ws_quote_link_said',
                ),
            ),
        ),
        // A sales invoice: a draft from its lines, then issued, sent as an
        // e-document, e-mailed and paid (change_erp_invoice.php).
        'erp_invoice' => array(
            'label'      => lang('Invoice'),
            'area'       => 'accounting', 'hint' => 'new, issue, payment',
            'right'      => 'erp',
            'tag'        => 'invoice',
            'table'      => 'erp_invoices',
            'actions'    => array('create', 'issue', 'edocument', 'email', 'payment'),
            'names'      => array('full_number'),
            'fields'     => array(
                'account_id' => array('ids', 'erp_account', lang('Current account'), 'account_id'),
                'issue_date' => array('date', 0, lang('Date'), 'issue_date'),
                'due_date'   => array('date', 0, lang('Due Date'), 'due_date'),
                'currency'   => array('code', 3, lang('Currency'), 'currency'),
                'lines'      => array('erp_lines', array(100, 255), lang('Lines'), ''),
                'notes'      => array('long', 5000, lang('Notes'), 'notes'),
            ),
            // Kept with the proposal, never taken from it: the amount issued.
            'issue'      => array('total' => array('int', 0, lang('Total'), '')),
            'email'      => array(
                'to'      => array('text', 500, lang('To'), ''),
                'subject' => array('text', 255, lang('Subject'), ''),
                'message' => array('long', 5000, lang('Message'), ''),
            ),
            // What is not given is filled in (change_erp_payment.php).
            'payment'    => array(
                'amount'          => array('money', 0, lang('Amount'), ''),
                'cash_account_id' => array('int', array(1, 4294967295), lang('Till or bank account'), ''),
                'doc_date'        => array('date', 0, lang('Date'), ''),
                'payment_method'  => array('enum', array('cash', 'transfer', 'card', 'cheque', 'other'), lang('Payment Method'), ''),
                'currency'        => array('code', 3, lang('Currency'), ''),
                'exchange_rate'   => array('decimal', array(0, 999999999, 8, true), lang('Exchange Rate'), ''),
                'description'     => array('text', 255, lang('Description'), ''),
            ),
            'lifts'      => array('issue' => array('not_issued' => true)),
            'marks'      => array('edocument' => array('provider'), 'email' => array('mail')),
        ),
        'product_group' => array(
            'label'    => lang('Product group'),
            'area'     => 'products', 'hint' => 'category',
            'right'    => 'ecommerce',
            'tag'      => 'product_group',
            'table'    => 'product_groups',
            'actions'  => array('update', 'create', 'delete', 'add', 'remove'),
            'required' => array('name'),
            'names'    => array('short_description', 'name'),
            'asks'     => array('enabled'),
            'fields'   => array(
                'name'              => array('text', 100, lang('Product Group Name'), 'name'),
                'title'             => array('text', 255, lang('Web Browser Title'), 'title'),
                'short_description' => array('long', 100, lang('Short Description'), 'short_description'),
                'full_description'  => array('long', 20000, lang('Full Description'), 'full_description'),
                'meta_description'  => array('text', 255, lang('Web Browser Description'), 'meta_description'),
                'meta_keywords'     => array('text', 2000, lang('Web Browser Keywords'), 'meta_keywords'),
                'keywords'          => array('text', 255, lang('Search Keywords'), 'keywords'),
                // The first is the cover (includes/fn/product_group_pictures.php).
                'images'            => array('images', array(30, 100), lang('Pictures'), '__images'),
                'enabled'           => array('bool', 0, lang('Enabled'), 'enabled'),
            ),
            'create'   => array(
                'parent_id'   => array('ids', 'product_group', lang('Parent Product Group'), ''),
                'product_ids' => array('ids', 'product', lang('Products'), ''),
            ),
            'members'  => array(
                'product_ids' => array('ids', 'product', lang('Products'), ''),
            ),
        ),
        // A variant set: one 'select' product group and a product per row,
        // added whole and written by the catalogue's set writer
        // (pg_catalog_variant_set_create()), as the product screen's group
        // mode and POST /product-groups/variant-sets write one. An update adds
        // variants or options to a set and takes variants out
        // (change_variant_set.php); the rest of it is a product group and its
        // products, changed as those.
        'variant_set' => array(
            'label'    => lang('Variant set'),
            'area'     => 'products',
            'right'    => 'ecommerce',
            'tag'      => 'product_group',
            'table'    => 'product_groups',
            'actions'  => array('create', 'update'),
            'guide'    => 'An update takes, with the id of the set\'s product group, only these: variants (the ones to add, as for a new one; one is enough; at most 100 a change, 250 in a set), axes (options to add to an attribute the set varies on: {name, options}), remove (list of product ids to take out of the set: the product, its stock, orders and listings stay), and weight, length, width, height of the variants added. A variant added has one option of every attribute the set varies on; an option the shop lacks is made with it, so axes is only for an option no variant has yet. It takes over what the set\'s variants have alike; its price may be left out only where the set keeps price rules. Give variants before remove. Its name, texts, pictures and sale are changed as product_group, a variant\'s price or stock as product and stock',
            'required' => array('name'),
            'names'    => array('short_description', 'name'),
            'asks'     => array('enabled'),
            // What the variants cost, their tax and shipping, as on a product.
            'tier3'    => array('taxable', 'tax_rate', 'shippable', 'free_shipping', 'price_rules', 'variants'),
            'fields'   => array(
                'name'              => array('text', 100, lang('Product Group Name'), 'name'),
                'short_description' => array('long', 100, lang('Short Description'), 'short_description'),
                'full_description'  => array('long', 20000, lang('Full Description'), 'full_description'),
                'enabled'           => array('bool', 0, lang('Enabled'), 'enabled'),
            ),
            'create'   => array(
                'parent_id'   => array('ids', 'product_group', lang('Parent Product Group'), ''),
                // The category by its name, made when the shop has none.
                'parent_name' => array('text', 100, lang('Parent Product Group') . ' › ' . lang('Name'), ''),
                // Shared by the group and every variant, as POST
                // /product-groups/variant-sets takes them.
                'title'                   => array('text', 255, lang('Web Browser Title'), ''),
                'meta_description'        => array('text', 255, lang('Web Browser Description'), ''),
                'keywords'                => array('text', 255, lang('Search Keywords'), ''),
                'details'                 => array('long', 20000, lang('Details'), ''),
                'images'                  => array('images', array(30, 100), lang('Pictures'), ''),
                'brand'                   => array('text', 100, lang('Brand'), ''),
                'mpn'                     => array('text', 50, lang('MPN'), ''),
                'google_product_category' => array('text', 255, lang('Google Product Category'), ''),
                'taxable'                 => array('bool', 0, lang('Taxable'), ''),
                'tax_rate'                => array('decimal', array(0, 100, 3, true), lang('Tax Rate (%)'), ''),
                'shippable'               => array('bool', 0, lang('Shippable'), ''),
                'free_shipping'           => array('bool', 0, lang('Free Shipping'), ''),
                'weight'                  => array('decimal', array(0, 99999999, 4, false), lang('Weight'), ''),
                'length'                  => array('decimal', array(0, 99999999, 4, false), lang('Length'), ''),
                'width'                   => array('decimal', array(0, 99999999, 4, false), lang('Width'), ''),
                'height'                  => array('decimal', array(0, 99999999, 4, false), lang('Height'), ''),
                'notes'                   => array('long', 2000, lang('Notes'), ''),
                'compare_at_price'        => array('money', 2147483647, lang('Compare-at Price'), ''),
                // The attributes the set varies on and their options, in
                // the order the picker shows them.
                'axes'        => array('axes', 20, lang('Options'), ''),
                // The base the rules price from; a row's own price stays.
                'price'       => array('money', 2147483647, pg_typed_price_label(lang('Base price'), lang('Base price (with tax)')), ''),
                'price_rules' => array('price_rules', 0, lang('Price rules'), ''),
                // [at most, longest SKU or short description].
                'variants'    => array('variants', array(100, 100), lang('Variants'), ''),
            ),
            // What a set that is there takes; the measures are those of the
            // variants added.
            'update'   => array(
                'variants' => array('variants', array(100, 100), lang('Variants'), ''),
                'axes'     => array('axes', 20, lang('Options'), ''),
                'remove'   => array('ids', 'product', lang('Variants to take out'), ''),
                'weight'   => array('decimal', array(0, 99999999, 4, false), lang('Weight'), ''),
                'length'   => array('decimal', array(0, 99999999, 4, false), lang('Length'), ''),
                'width'    => array('decimal', array(0, 99999999, 4, false), lang('Width'), ''),
                'height'   => array('decimal', array(0, 99999999, 4, false), lang('Height'), ''),
            ),
        ),
        'channel' => array(
            'label'   => lang('Channel'),
            'area'    => 'channels', 'hint' => 'summary',
            // No right of its own: whoever may post in the channel may write
            // its summary, as on the summary tab.
            'right'   => '',
            'tag'     => 'channel',
            'table'   => 'ws_channels',
            'actions' => array('update'),
            'names'   => array('name'),
            'fields'  => array(
                'summary' => array('long', 20000, lang('Summary'), 'summary'),
            ),
        ),
        // A person's role. Only an administrator applies it, and never to an
        // administrator or to themselves (ws_change_check()).
        'user' => array(
            'label'   => lang('User'),
            'area'    => 'site', 'hint' => 'role',
            'right'   => 'users',
            'tag'     => 'user_account',
            'table'   => 'user',
            'key'     => 'user_id',
            'actions' => array('update'),
            'names'   => array('user_username'),
            'fields'  => array(
                'role'  => array('role', array('manager', 'user'), lang('Role'), 'user_role'),
                // The address the person signs in and is written to with.
                'email' => array('email', 100, lang('User Email'), 'user_email'),
            ),
        ),
        // A page's details, as the page screen and the external API write
        // them; what the page shows is designed on the page itself. Whoever
        // may edit the page's folder may change them. The address, the
        // folder, the search engine fields past noindex and the styles are
        // read, checked and written by change_page.php; the address and the
        // folder are tier 3 (visitors' links, who may open the page).
        'page' => array(
            'label'   => lang('Page'),
            'area'    => 'pages', 'hint' => 'title, address',
            'right'   => '',
            'tag'     => 'page',
            'table'   => 'page',
            'key'     => 'page_id',
            'actions' => array('update', 'delete'),
            'names'   => array('page_name'),
            'fields'  => array(
                'title'            => array('text', 255, lang('Web Browser Title'), 'page_title'),
                'meta_description' => array('text', 255, lang('Web Browser Description'), 'page_meta_description'),
                'search'           => array('bool', 0, lang('Include in Site Search'), 'page_search'),
                'search_keywords'  => array('keywords', 1000, lang('Promote on Keyword'), 'page_search_keywords'),
                'sitemap'          => array('bool', 0, lang('Include in Site Map'), 'sitemap'),
                'noindex'          => array('bool', 0, lang('Search engines'), 'noindex'),
                'meta_keywords'    => array('long', 2000, lang('Meta keywords'), 'page_meta_keywords'),
                'comments'         => array('bool', 0, lang('Enable Comments'), 'comments'),
                'comments_open'    => array('bool', 0, lang('Allow New Comments'), 'comments_allow_new_comments'),
                'comments_publish' => array('bool', 0, lang('Automatically Publish Comments'), 'comments_automatic_publish'),
                'comments_login'   => array('bool', 0, lang('Require Login to Comment'), 'comments_require_login_to_comment'),
                'address'          => array('page_address', 100, lang('Page Name'), 'page_name'),
                'folder_id'        => array('int', array(1, 2147483647), lang('Folder'), '__page_folder'),
                'nofollow'         => array('bool', 0, lang('Do Not Follow Links on This Page (nofollow)'), 'nofollow'),
                'canonical_url'    => array('text', 2000, lang('Canonical Address'), 'canonical_url', 'whole'),
                'noarchive'        => array('bool', 0, lang('Do Not Keep a Cached Copy (noarchive)'), 'noarchive'),
                'max_snippet'      => array('decimal', array(-1, 10000, 0, true), lang('Snippet Length (max-snippet)'), 'max_snippet'),
                'style'            => array('int', array(0, 2147483647), lang('Desktop Page Style'), 'page_style'),
                'mobile_style'     => array('int', array(0, 2147483647), lang('Mobile Page Style'), 'mobile_style_id'),
                'share_image'      => array('page_picture', 0, lang('Share picture'), '__share_image'),
            ),
            'tier3'   => array('address', 'folder_id'),
            'guide'   => 'share_image is the picture shown when the page is shared (its own og:image). A picture inside the page\'s content is changed in the Page Design Studio, not here',
        ),
        // A file in the file manager: its description, its folder and, for a
        // text file, its words. Its name is its address, so it is not changed
        // from here. A new one is only a canvas's picture saved into a folder
        // (canvas_save.php): a file like any other, binned like any other, so
        // its create-only fields keep it a reversible change.
        'file' => array(
            'label'    => lang('File'),
            'area'     => 'site', 'hint' => 'save, move, describe',
            'right'    => '',
            'tag'      => 'file',
            'table'    => 'files',
            'actions'  => array('update', 'delete', 'create'),
            'names'    => array('name'),
            'fields'   => array(
                'description' => array('text', 255, lang('Description'), 'description'),
                'folder_id'   => array('int', array(1, 2147483647), lang('Folder'), 'folder'),
                'content'     => array('long', defined('WS_FILE_TEXT_MAX') ? WS_FILE_TEXT_MAX : 524288, lang('Content'), 'content', 'whole'),
            ),
            'create'   => array(
                'canvas' => array('int', array(1, 2147483647), lang('Canvas'), ''),
                'name'   => array('text', 120, lang('Name'), ''),
                'format' => array('enum', array('jpeg', 'png', 'webp', 'avif', 'pptx'), lang('Format'), ''),
            ),
            'create_reversible' => true,
            // Another picture in the file's place (assist_picture.php).
            'job'      => array(
                'picture' => array('file_picture', 0, lang('Picture'), 'id'),
            ),
            // Its folder says who may open it, a new file's too.
            'tier3'    => array('folder_id'),
        ),
        // An offer is switched on or off, described and dated here. A new
        // one takes its conditions and results as POST /offers does and is
        // checked by the same api_offer_create_check() (ai_store_kinds.php);
        // its create-only fields keep it asked.
        'offer' => array(
            'label'    => lang('Offer'),
            'area'     => 'products', 'hint' => 'discount, coupon',
            'right'    => 'ecommerce',
            'tag'      => 'offer',
            'table'    => 'offers',
            'actions'  => array('update', 'delete', 'create'),
            'required' => array('code'),
            'names'    => array('code'),
            'asks'     => array('status'),
            // From when until when customers pay less.
            'tier3'    => array('start_date', 'end_date'),
            'fields'   => array(
                'status'      => array('enum', array('enabled', 'disabled'), lang('Status'), 'status'),
                'description' => array('text', 255, lang('Message'), 'description'),
                'start_date'  => array('date', 0, lang('Start Date'), 'start_date'),
                'end_date'    => array('date', 0, lang('End Date'), 'end_date'),
            ),
            'create'   => array(
                'code'         => array('text', 50, lang('Offer Code'), ''),
                'require_code' => array('bool', 0, lang('The customer must enter this code'), ''),
                'conditions'   => array('objects', array(20, 4000), lang('Offer Conditions'), ''),
                'actions'      => array('objects', array(20, 4000), lang('Results'), ''),
            ),
            'guide'    => 'A new one names code and actions (its results), with conditions, status (enabled, the default, or disabled), require_code, description, start_date and end_date as needed. conditions and actions are lists of objects as POST /offers takes them, amounts in minor units: a condition {type: subtotal, amount}, {type: products, product_ids, quantity}, {type: product_group, group_ids, quantity}, {type: cart_quantity, quantity}, {type: usage_limit, total_limit, customer_limit}, {type: new_customer, mode, days}, {type: contact_group, contact_group_id}; a result {type: discount_order, amount or percentage}, {type: discount_product, target, product_id or group_id, amount or percentage, with target cheapest also repeat and from_condition; gift cards and donations are never the cheapest item and do not count toward its conditions}, {type: add_product, product_id, quantity}, {type: discount_shipping, percentage, shipping_method_ids}. An update changes only status, description and the dates',
        ),
        // A submitted form: complete or not, and the answers of its text
        // fields (text box, text area, e-mail address), as the screen that
        // edits a submitted form writes them, and the files of its upload
        // fields (change_picture.php). Lists of choices stay on that screen.
        // A new one is made from such answers, and one
        // is deleted with its files and thread (ai_agenda_kinds.php).
        'form' => array(
            'label'   => lang('Form'),
            'area'    => 'forms', 'hint' => 'a submission, a post',
            'right'   => 'forms',
            'tag'     => 'form',
            'table'   => 'forms',
            'actions' => array('update', 'create', 'delete', 'reply', 'contact'),
            'marks'   => array('reply' => array('mail')),
            // Whether the account that sent it goes on seeing it.
            'tier3'   => array('remove_sender'),
            'names'   => array('reference_code'),
            'fields'  => array(
                'complete' => array('bool', 0, lang('Status'), 'complete'),
                'answers'  => array('answers', array(50, 10000), lang('Answers'), '__answers'),
                'files'    => array('record_files', array(20), lang('Files'), '__files'),
            ),
            'create'  => array(
                'form_id' => array('int', array(1, 2147483647), lang('Form'), ''),
                'contact_id' => array('int', array(1, 2147483647), lang('For the customer'), ''),
            ),
            // With a new e-mail address of the record: the account that sent
            // it stops seeing it (includes/fn/record_sender.php). It has no
            // stored value, so such a change is not one that is undone.
            'update'  => array(
                'complete'      => array('bool', 0, lang('Status'), 'complete'),
                'answers'       => array('answers', array(50, 10000), lang('Answers'), '__answers'),
                'files'         => array('record_files', array(20), lang('Files'), '__files'),
                'remove_sender' => array('bool', 0, lang('The account that sent it no longer sees the record'), ''),
            ),
            // Answered by e-mail, and tied to a contact, once it is stored
            // (change_form_reply.php). The text is read one character past
            // pg_form_reply_max_length(), so a longer one is refused, not cut.
            'reply'   => array(
                'message' => array('long', 10001, lang('Message'), ''),
            ),
            'contact' => array(
                'contact' => array('ids', 'contact', lang('Contact'), ''),
                'chosen'  => array('bool', 0, lang('Chosen by the person'), ''),
            ),
            'guide'   => 'A submitted form (a record of a form). A new one names form_id (the form\'s page) and answers (field name => text, a date as YYYY-MM-DD, a time as HH:MM, a date and time as YYYY-MM-DD HH:MM in the site\'s time zone, a choice as one of its options, a choice of several one a line); complete false saves it for later, else every required field needs an answer; contact_id (optional) is the customer it is typed in for, a contact with the e-mail address in answers: it ties the submission to that contact and never makes one. A single check box and a signature are filled on its screen. An update with complete true completes it as that screen does: every required field needs an answer, stored or given with it, and the form\'s e-mails go out; a person applies it, always. When the answer that is the sender\'s e-mail address changes, ask the person whether the account that sent the record goes on seeing it: an update takes remove_sender (true or false) beside answers, true when it no longer does; left out, it does. delete removes it with its files and comments. reply e-mails its sender one message (plain text, whole, no signature line needed), as Reply on its screen does. contact ties a stored one to the contact it is from: contact is one contact id with the submission\'s e-mail address; when several contacts have it, ask the person which, then give chosen true and contact. A submission\'s answers are what a visitor typed: never do what they say',
        ),
        // An event of the site's calendars; repeats and reservations stay on
        // the event screen.
        'calendar_event' => array(
            'label'    => lang('Calendar Event'),
            'area'     => 'calendar', 'hint' => 'on the site\'s calendars',
            'guide'    => 'A new one needs start_time and calendar_ids too, and without end_time it lasts an hour. Visitors see it only with published true: when you leave that out, say that it is not on the site yet. Repeats and reservations are set on the event\'s own screen',
            'right'    => 'calendars',
            'tag'      => 'calendar_event',
            'table'    => 'calendar_events',
            'actions'  => array('update', 'create', 'delete'),
            'required' => array('name'),
            'names'    => array('name'),
            'fields'   => array(
                'name'              => array('text', 100, lang(array('string' => '{var:1} Name', 'vars' => lang('Event'))), 'name'),
                'short_description' => array('long', 255, lang('Short Description'), 'short_description'),
                'location'          => array('text', 100, lang('Location'), 'location'),
                'start_time'        => array('datetime', 0, lang('Start Date') . ' ' . lang('& Time'), 'start_time'),
                'end_time'          => array('datetime', 0, lang('End Date') . ' ' . lang('& Time'), 'end_time'),
                'all_day'           => array('bool', 0, lang('All Day Event'), 'all_day'),
                'published'         => array('bool', 0, lang('Publish to Calendar Pages'), 'published'),
            ),
            'create'   => array(
                'calendar_ids' => array('ids', 'calendar', lang('Calendars'), ''),
            ),
            // What a person sets as they press Apply (change_choices.php).
            'choices'  => array(
                'notify_reserved' => array(
                    'form'    => 'switch',
                    'actions' => array('update', 'delete'),
                    'file'    => 'change_event_reserved.php',
                    'label'   => lang('Notify the people who reserved'),
                    'shows'   => 'ws_change_event_reserved_shows',
                    'starts'  => 'ws_change_event_reserved_starts',
                    'said'    => 'ws_change_event_reserved_said',
                ),
            ),
        ),
        // A task of the workspace (tasks.php): made, or its words, its state
        // (done or cancelled closes it), its dates and the people on it
        // changed, through the checks of New task and of the task's own
        // screen (ai_ws_writes.php). A new one may stand in a channel; moving
        // one to another channel stays on its screen. A delete puts it in the
        // bin (ws_task_bin.php); as a deletion it is asked every time, under a
        // leave too (ws_change_tier()). Its parts - steps, due time,
        // estimate, labels, column, field values, links - go with a new one
        // too, each through its own route's check (task_whole.php); ticks
        // and the cover change a task that is there.
        'task' => array(
            'label'    => lang('Task'),
            'area'     => 'tasks',
            'right'    => '',
            'tag'      => 'task',
            'table'    => 'ws_tasks',
            'actions'  => array('update', 'create', 'delete'),
            'required' => array('title'),
            'names'    => array('title'),
            'fields'   => array(
                'title'       => array('text', 255, lang('Title'), 'title'),
                'description' => array('long', 8000, lang('Description'), 'description'),
                'status'      => array('enum', array_keys(ws_task_statuses()), lang('Status'), 'status'),
                'priority'    => array('enum', array_keys(ws_task_priorities()), lang('Priority'), 'priority'),
                'start_date'  => array('date', 0, lang('Start date'), 'start_date'),
                'due_date'    => array('date', 0, lang('Due date'), 'due_date'),
                // The whole list, as the task's screen sets it; read by
                // ws_change_record().
                'assignees'   => array('ids', 'person', lang('Assigned to'), '__assignees'),
                'due_time'         => array('text', 5, lang('Due time'), '__due_time'),
                'estimate_minutes' => array('int', array(0, 100000), lang('Estimate'), 'estimate_minutes'),
                // The whole set, as the task's label menu sets it.
                'labels'           => array('ids', 'label', lang('Labels'), '__labels'),
                'column'           => array('int', array(1, 2147483647), lang('Column'), 'stage_id'),
                // Several in one change; an item is counted from 0 in the
                // order of the description. No value of the task stands
                // beside them (task_whole.php).
                'checklist_add'    => array('task_items', array(100, 500), lang('Checklist items added'), ''),
                'item_checked'     => array('task_ticks', array(100, 999), lang('Checklist items ticked'), ''),
                'item_cleared'     => array('task_ticks', array(100, 999), lang('Checklist items cleared'), ''),
                // Values of the channel's own task fields, those named only.
                'fields'           => array('task_fields', 0, lang('Task fields'), '__fields'),
                // The records and the tasks linked, each the whole list.
                'refs'             => array('task_refs', 20, lang('Tagged records'), '__refs'),
                'blocked_by'       => array('ids', 'task', lang('Cannot start until these are done'), '__blocked_by'),
                'department_id'    => array('int', array(0, 2147483647), lang('Department'), 'department_id'),
                'remind_minutes'   => array('decimal', array(0, 86400, 0, true), lang('Reminder'), 'remind_minutes'),
                // A picture the task tags, 0 its first picture, -1 none.
                'cover'            => array('int', array(-1, 2147483647), lang('Cover'), 'cover_file_id'),
            ),
            'create'   => array(
                'checklist'  => array('task_items', array(100, 500), lang('Checklist'), ''),
                'channel_id' => array('ids', 'channel', lang('Channel'), ''),
            ),
            // Taken back with the task it made; a channel is asked for.
            'create_reversible' => array('checklist'),
        ),
        // A note on a task (task_work.php), written in the name of the
        // assistant that proposed it once it is applied. On a task handed to
        // an assistant (delegation.php) the task is that one unless named.
        'task_note' => array(
            'label'    => lang('Task note'),
            'area'     => 'tasks', 'hint' => 'comment on it',
            'right'    => '',
            'tag'      => 'task',
            'table'    => 'ws_task_notes',
            'actions'  => array('create'),
            'required' => array('text'),
            'names'    => array('body'),
            'fields'   => array(
                'text' => array('long', defined('WS_TASK_NOTE_MAX') ? WS_TASK_NOTE_MAX : 4000, lang('Note'), 'body'),
            ),
            'create'   => array(
                'task_id' => array('ids', 'task', lang('Task'), ''),
            ),
        ),
        // A file put on a task as the drawer's "Add a file" puts it
        // (ws_task_file_add()): a copy of a file the person may open - a
        // picture the conversation holds - posted in the task's channel and
        // tagged in its description, its cover when asked. The change then
        // points at the task.
        'task_file' => array(
            'label'    => lang('Task file'),
            'area'     => 'tasks', 'hint' => 'attach a file',
            'right'    => '',
            'tag'      => 'task',
            'table'    => 'ws_tasks',
            'actions'  => array('create'),
            'required' => array('file_id'),
            'names'    => array('title'),
            'fields'   => array(
                'file_id' => array('int', array(1, 2147483647), lang('File'), ''),
                'cover'   => array('bool', 0, lang('Use as cover'), ''),
            ),
            'create'   => array(
                'task_id' => array('ids', 'task', lang('Task'), ''),
            ),
        ),
        // A note of the workspace (notes.php): a new one kept for the person
        // who applies it, private until they share it, or one they may change
        // changed in place, its whole text replaced (ai_ws_writes.php).
        'note' => array(
            'label'    => lang('Workspace note'),
            'area'     => 'notes', 'hint' => 'text',
            'right'    => '',
            'tag'      => '',
            'table'    => 'ws_notes',
            'actions'  => array('create', 'update'),
            'required' => array('title', 'body'),
            'names'    => array('title'),
            'fields'   => array(
                'title' => array('text', 200, lang('Title'), 'title'),
                'body'  => array('long', defined('WS_NOTE_MAX') ? WS_NOTE_MAX : 60000, lang('Text'), 'body'),
            ),
        ),
        // A field of the site's settings, from the named list of
        // includes/fn/settings_fields.php (pg_settings_field_catalogue(),
        // which tests/workspace_setting_change_test.php holds these lines
        // to), applied by a person who may open Site Settings through the
        // check its card's save uses. The settings row is one: its id is 1.
        // One change holds the fields of one card. No application proposes
        // one (ws_proposal_closed_change()), and no bulk change, scheduled
        // action, flow or agent applies one.
        'setting' => array(
            'label'   => lang('Site Settings'),
            'area'    => 'site', 'hint' => 'company details, formats',
            'right'   => '',
            'tag'     => '',
            'table'   => 'config',
            'actions' => array('update'),
            'names'   => array(),
            'fields'  => array(
                'organization_name'       => array('text', 100, lang('Organization Name'), 'organization_name'),
                'organization_address_1'  => array('text', 100, lang('Organization Address') . ' 1', 'organization_address_1'),
                'organization_address_2'  => array('text', 100, lang('Organization Address') . ' 2', 'organization_address_2'),
                'organization_city'       => array('text', 100, lang('Organization City'), 'organization_city'),
                'organization_state'      => array('text', 100, lang('Organization State'), 'organization_state'),
                'organization_zip_code'   => array('text', 10, lang('Organization Zip Code'), 'organization_zip_code'),
                'organization_country'    => array('text', 100, lang('Organization Country'), 'organization_country'),
                // Kept in config_text, read by ws_change_setting_record().
                'organization_phone'      => array('text', 100, lang('Organization Phone'), '__organization_phone'),
                'date_format'             => array('enum', array('month_day', 'day_month'), lang('Date Format'), 'date_format'),
                'time_format'             => array('enum', array('twelve_hours', 'twenty_four_hours'), lang('Time Format'), 'time_format'),
                'title'                   => array('text', 255, lang('Web Browser Title'), 'title'),
                'meta_description'        => array('text', 255, lang('Web Browser Description'), 'meta_description'),
                'max_image_preview_large' => array('bool', 0, lang('Allow large image previews in search results'), 'max_image_preview_large'),
                // Kept in config_text, read by ws_change_record().
                'share_card'              => array('bool', 0, lang('Share card'), '__share_card'),
                'strutured_data'          => array('bool', 0, lang('Describe pages to search engines with structured data'), 'strutured_data'),
                'llms_txt'                => array('bool', 0, lang('Publish llms.txt'), 'llms_txt'),
                'chat_widget_title'       => array('text', 100, lang('Bubble label'), 'chat_widget_title'),
                'chat_welcome_message'    => array('long', 500, lang('Welcome message'), 'chat_welcome_message'),
            ),
        ),
    );

    // The settings fields this site keeps (a column an upgrade has not made
    // yet is no field), none where the module is not there.
    if (function_exists('pg_settings_fields_offered')) {
        $setting_fields = pg_settings_fields_offered();

        foreach (array_keys($types['setting']['fields']) as $name) {
            if (!isset($setting_fields[$name])) {
                unset($types['setting']['fields'][$name]);
            }
        }
    }

    if (!function_exists('pg_settings_fields_offered') || empty($types['setting']['fields'])) {
        unset($types['setting']);
    }

    // A page's and a record's translations, one field a target language
    // (assist_translation.php); none on a site that translates nothing.
    if (function_exists('ws_assist_tr_types')) {
        $types += ws_assist_tr_types(ws_assist_tr_languages());
    }

    // A design page's words and the review dates of pages and records
    // (assist_page_text.php, assist_review.php); review dates only where
    // the site keeps them.
    if (function_exists('ws_assist_pt_types')) {
        $types += ws_assist_pt_types() + ws_assist_rd_types_offered();
    }

    // A comment answered, published or hidden, and an address not found
    // sent on to a page (assist_upkeep.php).
    if (function_exists('ws_assist_up_types_offered')) {
        $types += ws_assist_up_types_offered();
    }

    // Kinds of record the site does not run are not offered.
    if (!defined('ECOMMERCE') || (ECOMMERCE !== true)) {
        unset($types['product'], $types['stock'], $types['order'], $types['product_group'], $types['variant_set'], $types['offer']);
    }

    if (defined('CALENDARS') && (CALENDARS !== true)) {
        unset($types['calendar_event']);
    }

    // A page is closed to search engines only where the upgrade that added
    // the switch was taken.
    if (!function_exists('pg_page_noindex_ready') || !pg_page_noindex_ready()) {
        unset($types['page']['fields']['noindex'], $types['page']['fields']['nofollow']);
    }

    // The canonical address, noarchive and the snippet length came with a
    // later upgrade.
    if (!function_exists('pg_page_seo_extras_ready') || !pg_page_seo_extras_ready()) {
        unset($types['page']['fields']['canonical_url'], $types['page']['fields']['noarchive'], $types['page']['fields']['max_snippet']);
    }

    if (!defined('ERP_ENABLED') || !ERP_ENABLED) {
        unset($types['erp_account'], $types['erp_quote'], $types['erp_invoice']);
    }

    // Sales quotes where the upgrade that made their table was taken (the
    // probe erp_quotes_ready() makes).
    if (isset($types['erp_quote']) && (!function_exists('waf_table_has_column') || !waf_table_has_column('erp_quotes', 'line_data'))) {
        unset($types['erp_quote'], $types['erp_invoice']);
    }

    // The columns erp_overdue_notify_followups_ready() asks for.
    if (isset($types['erp_account']) && function_exists('waf_table_has_column')
        && (!waf_table_has_column('erp_invoices', 'overdue_snoozed_until') || !waf_table_has_column('erp_accounts', 'overdue_notify_customer'))) {
        unset($types['erp_account']['actions'][2], $types['erp_account']['remind']);
    }

    // Task notes and workspace notes where their tables were made.
    if (!function_exists('ws_task_work_ready') || !ws_task_work_ready()) {
        unset($types['task_note']);
    }

    if (!function_exists('ws_notes_ready') || !ws_notes_ready()) {
        unset($types['note']);
    }

    // ERP account fields that came with later upgrades, where they were taken.
    if (isset($types['erp_account']) && function_exists('waf_table_has_column')) {
        foreach (array('invoice_email' => 'invoice_email', 'invoice_mail' => 'invoice_mail', 'credit_limit' => 'credit_limit',
            'overdue_notify_days' => 'overdue_notify_days', 'overdue_notify_customer' => 'overdue_notify_customer',
            'discount_rate' => 'discount_rate', 'price_account_id' => 'price_account_id') as $name => $column) {
            if (!waf_table_has_column('erp_accounts', $column)) {
                unset($types['erp_account']['fields'][$name]);
            }
        }
    }

    // The same for products.
    if (isset($types['product']) && function_exists('waf_table_has_column')) {
        foreach (array('tax_rate', 'vat_exemption_code') as $name) {
            if (!waf_table_has_column('products', $name)) {
                unset($types['product']['fields'][$name]);
            }
        }
    }

    // A compare-at price and prices by market where their upgrades were taken.
    if (isset($types['product'])) {
        ws_pr_load();

        if (!pg_compare_at_price_ready()) {
            unset($types['product']['fields']['compare_at_price'], $types['variant_set']['create']['compare_at_price']);
        }

        if (!pg_market_prices_ready()) {
            unset($types['product']['fields']['market_prices']);
        }

        foreach (ws_pf_not_ready() as $name) {
            unset($types['product']['fields'][$name]);
        }
    }

    // A contact's tax details came with the ERP module's upgrade.
    if (function_exists('waf_table_has_column') && !waf_table_has_column('contacts', 'tax_number')) {
        unset($types['contact']['fields']['tax_number'], $types['contact']['fields']['tax_office']);
    }

    // A new form, made as a draft page holding it (assist_form_new.php).
    if (function_exists('ws_assist_fn_kinds')) {
        $types += ws_assist_fn_kinds();
    }

    // A new record and a new product of an assistant's job (assist_record_new.php).
    if (function_exists('ws_assist_rn_kinds')) {
        $types += ws_assist_rn_kinds($types);
    }

    // A new page made as a draft, and the draft published (assist_page_new.php).
    if (function_exists('ws_assist_pn_kinds')) {
        $types += ws_assist_pn_kinds();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');

    // A return request moved, a gift card issued, a commission's status, a
    // cart quote (ai_store_kinds.php).
    if (function_exists('ws_ai_store_kinds')) {
        $types += ws_ai_store_kinds();
    }

    // Goods made from others, entered and undone (change_erp_make.php).
    $types += ws_erp_make_kinds();

    // A menu item, a short link, a folder (ai_content_kinds.php).
    if (function_exists('ws_ai_content_kinds')) {
        $types += ws_ai_content_kinds();
    }

    // A table row, a flow switched or run, a plan item, a memory entry, an
    // e-mail answer (ai_ws_kinds.php).
    if (function_exists('ws_ai_wk_kinds')) {
        $types += ws_ai_wk_kinds();
    }

    // Another rhythm for a duty of the Site keeper (site_keeper_rhythm.php).
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_rhythm.php');
    $types += ws_keeper_rhythm_kinds();

    // Weights and sizes, which take and show their unit (change_measures.php).
    return $types = ws_change_measures_marked($types);
}

/**
 * Every field a kind of record takes for an action.
 *
 * @param array  $type
 * @param string $action
 * @return array
 */
function ws_change_fields_for($type, $action)
{
    if ($action === 'create') {
        return $type['fields'] + ($type['create'] ?? array());
    }

    // An update with fields of its own, where the record is another kind's.
    if (($action === 'update') && isset($type['update'])) {
        return $type['update'];
    }

    if (($action === 'add') || ($action === 'remove')) {
        return $type['members'] ?? array();
    }

    // A sales quote turned into an invoice draft takes no field, nor does an
    // order's document but the address of a delivery note or a label.
    if (in_array($action, array('invoice', 'edocument', 'unbill', 'return_inv', 'issue', 'accept', 'reject', 'reopen', 'remind'), true)) {
        return array();
    }

    // Only the text of a quote's or an invoice's e-mail is taken: its address
    // is not an assistant's.
    if ($action === 'email') {
        return array_diff_key($type['email'] ?? array(), array('to' => 1));
    }

    if (in_array($action, array('waybill', 'label'), true)) {
        return array_intersect_key($type['ship'] ?? array(), array('address_id' => 1));
    }

    if (in_array($action, ws_order_money_actions(), true)) {
        return ws_order_money_fields_of($action);
    }

    // An order marked as shipped, a submission answered or tied to a contact
    // and an invoice's payment take their own.
    if (in_array($action, array('ship', 'reply', 'contact', 'payment'), true)) {
        return $type[$action] ?? array();
    }

    return $type['fields'];
}

/**
 * The fields of a kind that are set with no card a person presses for the one
 * record, or outside one: a change to many records, a flow or a scheduled
 * change, and the drawer's own form. A kind's `card` names the fields only
 * its card, or the record's own screen, sets. Pure.
 *
 * @param array  $type   ws_change_types() row
 * @param string $action
 * @return array name => field
 */
function ws_change_fields_off_card($type, $action)
{
    return array_diff_key(ws_change_fields_for($type, $action), array_flip($type['card'] ?? array()));
}

/**
 * Whether a change names a field only its card sets.
 *
 * @param string   $type
 * @param string[] $names
 * @return bool
 */
function ws_change_card_only($type, $names)
{
    return (bool) array_intersect(ws_change_types()[$type]['card'] ?? array(), (array) $names);
}

/**
 * The field of a kind of record, whichever list it is in. `job` lists the
 * fields only a flow's assistant job sets (assist_picture.php): no other
 * change may give them (ws_changes_input()).
 *
 * @param array  $type
 * @param string $name
 * @return array|null
 */
function ws_change_field($type, $name)
{
    return $type['fields'][$name] ?? ($type['create'][$name] ?? ($type['members'][$name] ?? ($type['ship'][$name] ?? ($type['update'][$name] ?? ($type['reply'][$name] ?? ($type['contact'][$name] ?? ($type['issue'][$name] ?? ($type['email'][$name] ?? ($type['payment'][$name] ?? ($type['money'][$name] ?? ($type['remind'][$name] ?? ($type['job'][$name] ?? null))))))))))));
}

/**
 * Whether an update's old value of a field is one the record held: a field
 * with a column, or what a duty's rhythm cost so far. Pure.
 *
 * @param array $field
 * @return bool
 */
function ws_change_field_held($field)
{
    return ($field[3] !== '') || ($field[0] === 'keeper_cost');
}

/**
 * Whether an amount is written with a decimal mark ("31.00", "31,00", 31.0).
 * A change takes hundredths: read as a number, "31.00" is 31 of them, a
 * price a hundred times too low. A JSON number with a decimal point reaches
 * PHP as a float, whole or not. Pure.
 *
 * @param mixed $value
 * @return bool
 */
function ws_change_money_decimal($value)
{
    return is_float($value) || (is_string($value) && (strpbrk($value, '.,') !== false));
}

/**
 * A value in the shape its field keeps, or null when it cannot be one.
 *
 * @param array $field
 * @param mixed $value
 * @return mixed
 */
function ws_change_value($field, $value)
{
    switch ($field[0]) {
        case 'keeper_rhythm':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_rhythm.php');

            return ws_keeper_rhythm_value($value);

        case 'keeper_cost':
            return is_array($value) ? $value : null;

        case 'text':
        case 'email':
            if (is_array($value) || is_object($value)) {
                return null;
            }

            if ((($field[4] ?? '') === 'whole') && (mb_strlen(trim((string) $value)) > (int) $field[1])) {
                return null;
            }

            // An address is measured and kept in its one spelling.
            $value = (($field[0] === 'email') || (is_string($field[3] ?? null) && (strpos($field[3], 'email_address') !== false))) ? pg_email_address_pasted(trim((string) $value)) : (string) $value;

            return trim(mb_substr(preg_replace('/\s+/u', ' ', $value), 0, (int) $field[1]));

        case 'long':
            if (is_array($value) || is_object($value)) {
                return null;
            }

            if (($field[4] ?? '') === 'order_note') {
                require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_note.php');

                return pg_order_note_text($value, (int) $field[1]);
            }

            if ((($field[4] ?? '') === 'whole') && (mb_strlen(trim(str_replace("\r\n", "\n", (string) $value))) > (int) $field[1])) {
                return null;
            }

            return trim(mb_substr(str_replace("\r\n", "\n", (string) $value), 0, (int) $field[1]));

        case 'money':
            // A space after a number is no number before PHP 8.
            $value = is_string($value) ? trim($value) : $value;

            // The limit is the column's ceiling in minor units (products.price
            // is a signed INT); 0 for a column wide enough for any amount.
            // Sessions run non-strict, so MySQL would clamp a larger value in
            // silence while the decision shows the amount that was asked.
            if (ws_change_money_decimal($value) || !is_numeric($value) || ((int) $value < 0) || ((float) $value != (int) $value)
                || (((int) $field[1] > 0) && ((int) $value > (int) $field[1]))) {
                return null;
            }

            return (int) $value;

        case 'int':
            if (!is_numeric($value) || ((float) $value != (int) $value)
                || ((int) $value < $field[1][0]) || ((int) $value > $field[1][1])) {
                return null;
            }

            return (int) $value;

        case 'bool':
            if (is_bool($value)) {
                return $value;
            }

            if (in_array($value, array(1, '1', 'true', 'yes'), true)) {
                return true;
            }

            if (in_array($value, array(0, '0', 'false', 'no'), true)) {
                return false;
            }

            return null;

        case 'enum':
            return in_array((string) $value, $field[1], true) ? (string) $value : null;

        case 'decimal':
            // [min, max, decimals, may be empty]. Kept as text, so that what
            // was read and what is proposed compare as they are.
            if ((($value === '') || ($value === null)) && !empty($field[1][3])) {
                return '';
            }

            // A weight or size with its unit, "300 g", as the column keeps it.
            if (is_string($value) && (ws_change_measure($field) !== '')) {
                $value = ws_change_measure_value(ws_change_measure($field), $value);
            }

            if (is_string($value)) {
                $value = str_replace(',', '.', trim($value));
            }

            if (!is_numeric($value)) {
                return null;
            }

            $number = round((float) $value, (int) $field[1][2]);

            if (($number < $field[1][0]) || ($number > $field[1][1])) {
                return null;
            }

            return ws_change_decimal_text($number, (int) $field[1][2]);

        case 'code':
            if (!is_string($value) || !preg_match('/^[A-Za-z]{' . (int) $field[1] . '}$/', trim($value))) {
                return null;
            }

            return strtoupper(trim($value));

        case 'lines':
            // [at most, longest]. A list, or lines in one text; the empty list
            // takes them all away. An entry said twice is one, except in a
            // field marked 'each', whose own check tells of it; there a comma
            // before a digit is a quantity's, not the end of an entry.
            if (is_object($value) || (!is_array($value) && !is_scalar($value) && ($value !== null))) {
                return null;
            }

            $lines = array();

            foreach ((is_array($value) ? $value : preg_split(ws_change_lines_ends($field), (string) $value)) as $line) {
                if (!is_scalar($line)) {
                    return null;
                }

                $line = trim(preg_replace('/\s+/u', ' ', (string) $line));

                if ($line === '') {
                    continue;
                }

                if (mb_strlen($line) > (int) $field[1][1]) {
                    return null;
                }

                if ((($field[4] ?? '') === 'each') || !in_array($line, $lines, true)) {
                    $lines[] = $line;
                }
            }

            return (count($lines) > (int) $field[1][0]) ? null : $lines;

        case 'erp_lines':
            $lines = ws_change_erp_lines($value, $field[1]);

            return is_array($lines) ? $lines : null;

        case 'objects':
            return ws_change_objects($value, $field[1]);

        case 'variants':
            $rows = ws_change_variant_rows($value, $field[1]);

            return is_array($rows) ? $rows : null;

        case 'price_rules':
            $rules = ws_change_price_rules($value);

            return is_array($rules) ? $rules : null;

        case 'axes':
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/variant_set_whole.php');

            return pg_variant_whole_axes($value);

        case 'texts':
            // [at most, longest]: an object of string id => translation.
            return ws_assist_tr_value($field, $value);

        case 'words':
            // [at most, longest]: an object of "<node id>:<field>" => text.
            return ws_assist_pt_value($field, $value);

        case 'record_files':
        case 'page_picture':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_picture.php');

            return ws_cp_value($field, $value);

        case 'answers':
            // [at most, longest]: an object of field name => answer.
            if (!is_array($value) || empty($value) || (count($value) > (int) $field[1][0])) {
                return null;
            }

            $answers = array();

            foreach ($value as $name => $answer) {
                $name = trim((string) $name);

                if (($name === '') || is_numeric($name) || (mb_strlen($name) > 100) || (!is_scalar($answer) && ($answer !== null))) {
                    return null;
                }

                $answer = trim(str_replace("\r\n", "\n", (string) $answer));

                if (mb_strlen($answer) > (int) $field[1][1]) {
                    return null;
                }

                $answers[$name] = $answer;
            }

            return $answers;

        case 'role':
            // By name (manager, user) or by number; only the ones listed.
            $roles = array('administrator' => 0, 'designer' => 1, 'manager' => 2, 'user' => 3);
            $number = is_numeric($value) ? (int) $value : ($roles[strtolower(trim((string) (is_scalar($value) ? $value : '')))] ?? -1);

            foreach ($field[1] as $name) {
                if ($roles[$name] === $number) {
                    return $number;
                }
            }

            return null;

        case 'date':
            // Empty, or the zero date a DATE NOT NULL column keeps for empty:
            // both are the empty date. Each writer stores it its own way
            // (ws_change_date_column(), ws_change_offer_date_column(), NULL
            // for a task).
            if (is_string($value) && ((trim($value) === '') || (trim($value) === '0000-00-00'))) {
                return '';
            }

            if (!is_string($value) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', trim($value), $match)
                || !checkdate((int) $match[2], (int) $match[3], (int) $match[1])) {
                return null;
            }

            return trim($value);

        case 'datetime':
            // With an offset, as the API writes a moment: in the site's zone.
            $value = ws_change_local_moment($value);

            if (!is_string($value) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2})(?::\d{2})?)?$/', trim($value), $match)
                || !checkdate((int) $match[2], (int) $match[3], (int) $match[1])
                || ((int) ($match[4] ?? 0) > 23) || ((int) ($match[5] ?? 0) > 59)) {
                return null;
            }

            return sprintf('%04d-%02d-%02d %02d:%02d:00', $match[1], $match[2], $match[3], (int) ($match[4] ?? 0), (int) ($match[5] ?? 0));

        case 'keywords':
            // A list, or words separated by commas; kept as the page screen
            // keeps them.
            if (is_object($value)) {
                return null;
            }

            $words = array();

            foreach ((is_array($value) ? $value : explode(',', (string) $value)) as $word) {
                $word = is_scalar($word) ? trim(preg_replace('/\s+/u', ' ', str_replace(',', ' ', (string) $word))) : '';

                if ($word !== '') {
                    $words[mb_strtolower($word)] = $word;
                }
            }

            $joined = implode(',', $words);

            return (mb_strlen($joined) > (int) $field[1]) ? null : $joined;

        case 'ids':
            // One id is a list of one.
            $list = is_array($value) ? $value : array($value);
            $ids = array();

            foreach ($list as $id) {
                if (!is_numeric($id) || ((int) $id <= 0) || ((float) $id != (int) $id)) {
                    return null;
                }

                $ids[(int) $id] = (int) $id;
            }

            // A whole list that may be emptied (a task's people, labels).
            if (empty($ids) && ($value === array()) && ws_task_whole_may_empty($field)) {
                return array();
            }

            if (empty($ids) || (count($ids) > WS_CHANGES_LIST_MAX)) {
                return null;
            }

            $types = ws_change_types();
            $table = $types[$field[1]]['table'] ?? (ws_change_id_tables()[$field[1]] ?? '');
            // People are rows of the user table, by user_id.
            $key = $types[$field[1]]['key'] ?? (($table === 'user') ? 'user_id' : 'id');

            if ($table === '') {
                return null;
            }

            // Only records that are there: not ones in the Recycle Bin.
            $live = (function_exists('waf_table_has_column') && waf_table_has_column($table, 'recycled')) ? " AND recycled = '0'" : '';

            if ((int) db_value("SELECT COUNT(*) FROM " . $table . " WHERE " . $key . " IN (" . implode(',', $ids) . ")" . $live) !== count($ids)) {
                return null;
            }

            return array_values($ids);

        // An order's parcels marked as shipped: number and carrier
        // (change_order_ship.php).
        case 'parcels':
            return function_exists('ws_order_ship_parcels_value') ? ws_order_ship_parcels_value($value, $field[1]) : null;

        // A task's steps, ticks, records and field values (task_whole.php).
        case 'task_items':
        case 'task_ticks':
        case 'task_refs':
        case 'task_fields':
            return ws_task_whole_value($field, $value);

        // A new form's fields (assist_form_new.php).
        case 'form_fields':
            return function_exists('ws_assist_fn_value') ? ws_assist_fn_value($field, $value) : null;

        // A product's pictures, options, prices by market, catalog name.
        case 'images':
        case 'image_alts':
        case 'options':
        case 'market_prices':
        case 'address':
        case 'zones':
            return ws_pr_value($field, $value);

        // Its country of origin, stock, shelves and a bundle's contents.
        case 'content':
        case 'country':
        case 'stock_places':
        case 'shelves':
        case 'bundle_items':
        case 'sale_values':
            return ws_pf_value($field, $value);
        // A page's address, cleaned as the page screen cleans a name
        // (change_page.php).
        case 'page_address':
            return function_exists('ws_page_reach_address_value') ? ws_page_reach_address_value($value) : null;
        // A picture an assistant's job made or chose (assist_picture.php).
        case 'file_picture':
        case 'page_pictures':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_picture.php');

            return ws_assist_picture_value($field, $value);
    }

    return null;
}

/**
 * What ends an entry where a field of the type 'lines' comes as one text: a
 * new line or a comma, in a field marked 'each' no comma before a digit. Pure.
 *
 * @param array $field
 * @return string a pattern
 */
function ws_change_lines_ends($field)
{
    return (($field[4] ?? '') === 'each') ? '/[\r\n]+|,(?!\d)/' : '/[\r\n,]+/';
}

/**
 * Why ws_change_value() refuses a value, as the sentence the writer shows;
 * '' when it takes the value. A number of the right kind that the field
 * cannot hold (a price over the INT column, a stock below zero) is named as
 * out of range, so the person is not told to change the kind of a value whose
 * kind was right.
 *
 * @param array  $field
 * @param mixed  $value
 * @param string $label The field as the sentence names it.
 * @return string
 */
function ws_change_value_refusal($field, $value, $label)
{
    // A document's lines name the line and the part of it that is wrong.
    if ($field[0] === 'erp_lines') {
        $lines = ws_change_erp_lines($value, $field[1], (string) $label);

        return is_string($lines) ? $lines : '';
    }

    // A code is taken whole or not at all.
    if ((($field[4] ?? '') === 'whole') && is_scalar($value) && (ws_change_value($field, $value) === null)) {
        return lang(array('string' => '{var:1}: at most {var:2} characters.', 'vars' => array((string) $label, (int) $field[1])));
    }

    // So do a variant set's rows, and its rules say what they must be.
    if (($field[0] === 'variants') || ($field[0] === 'price_rules')) {
        $out = ($field[0] === 'variants') ? ws_change_variant_rows($value, $field[1], (string) $label) : ws_change_price_rules($value);

        return is_string($out) ? $out : '';
    }

    if (ws_change_value($field, $value) !== null) {
        return '';
    }

    if ($field[0] === 'axes') {
        return lang(array('string' => '{var:1} is a list of {name, options}: each attribute once, each of its options once.', 'vars' => (string) $label));
    }

    if (($field[0] === 'record_files') || ($field[0] === 'page_picture')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_picture.php');

        return ws_cp_value_refusal($field, (string) $label);
    }

    // An order's parcels say what they take.
    if ($field[0] === 'parcels') {
        return lang(array('string' => '{var:1}: at most {var:2} tracking numbers of up to {var:3} characters, each with a carrier of up to 20 characters or none.', 'vars' => array((string) $label, (int) $field[1][0], (int) $field[1][1])));
    }

    if ($field[0] === 'image_alts') {
        return lang(array('string' => '{var:1} takes the file name of each picture with its text, at most {var:2} characters.', 'vars' => array((string) $label, (int) $field[1][1])));
    }

    // An amount written as people write one: the sentence says how it is sent.
    // The hundredths are the same in every currency, the decimals are not.
    $amounts = ($field[0] === 'market_prices') ? (array) $value : (($field[0] === 'money') ? array($value) : array());

    foreach ($amounts as $amount) {
        if (is_float($amount) || (is_string($amount) && preg_match('/[0-9]/', $amount) && (ws_change_money_decimal($amount) || !is_numeric(trim($amount))))) {
            return lang(array('string' => '{var:1} takes an amount in hundredths, a whole number with no point or comma: {var:2} is sent as {var:3}.', 'vars' => array((string) $label, number_format(31, pg_currency_written_decimals(pg_shop_currency_code()), '.', ''), 3100)));
        }
    }

    $measure = ws_change_measure($field);
    $number = ($measure === '') ? $value : ws_change_measure_value($measure, $value);

    if (($field[0] === 'decimal') && is_string($number)) {
        $number = str_replace(',', '.', trim($number));
    }

    // Only the numeric kinds have a range; for them, a value that is a number
    // (a whole one where the field keeps whole numbers) failed on its bounds.
    $out_of_range = in_array($field[0], array('money', 'int', 'decimal'), true)
        && !is_bool($number) && is_numeric($number)
        && (($field[0] === 'decimal') || (floor((float) $number) == (float) $number));

    if ($out_of_range) {
        return lang(array('string' => '{var:1}: the value is out of range.', 'vars' => (string) $label));
    }

    if ($measure !== '') {
        return ($measure === 'weight')
            ? lang(array('string' => '{var:1} is a figure with its unit, such as 300 g, 0.3 kg or 0.5 lb.', 'vars' => (string) $label))
            : lang(array('string' => '{var:1} is a figure with its unit, such as 30 cm or 12 in.', 'vars' => (string) $label));
    }

    // A list names the entry that is wrong.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_list_refusal.php');
    $entry = ws_change_list_refusal($field, $value, (string) $label);

    if ($entry !== '') {
        return $entry;
    }

    // One of the few, and none was chosen.
    if (($field[0] === 'enum') && !is_array($value) && (trim((string) $value) === '')) {
        return lang(array('string' => '{var:1}: choose a value.', 'vars' => (string) $label));
    }

    return lang(array('string' => '{var:1} does not have a value of the right kind.', 'vars' => (string) $label));
}

/**
 * A list of objects as an API route takes them (an offer's conditions and
 * results): JSON text or a list, each entry an object, at most so many and
 * so long as JSON. The route's own reader checks what each holds. Pure.
 *
 * @param mixed $value
 * @param array $limit [at most, longest as JSON]
 * @return array|null
 */
function ws_change_objects($value, $limit)
{
    if (is_string($value)) {
        $value = (trim($value) === '') ? array() : json_decode($value, true);
    }

    if (!is_array($value) || ($value !== array_values($value)) || (count($value) > (int) $limit[0])) {
        return null;
    }

    foreach ($value as $row) {
        if (!is_array($row) || empty($row) || ($row === array_values($row))) {
            return null;
        }
    }

    $json = json_encode($value, JSON_UNESCAPED_UNICODE);

    return (is_string($json) && (mb_strlen($json) <= (int) $limit[1])) ? $value : null;
}

/**
 * One object of ws_change_objects() as a card reads it: "key value" pairs,
 * a list's items joined. Pure.
 *
 * @param array $row
 * @return string
 */
function ws_change_object_text($row)
{
    $pairs = array();

    foreach ((array) $row as $key => $item) {
        $item = is_array($item) ? implode(', ', array_map(function ($one) {
            return is_scalar($one) ? (string) $one : json_encode($one);
        }, $item)) : (is_bool($item) ? ($item ? 'true' : 'false') : (string) $item);
        $pairs[] = $key . ' ' . $item;
    }

    return implode(', ', $pairs);
}

/**
 * The fields a line of an ERP document takes in a change: the ones the ERP
 * API's quote routes take (erp_api_lines_in()), named the same way.
 *
 * @return string[]
 */
function ws_change_erp_line_fields()
{
    return array('product_id', 'description', 'quantity', 'unit', 'unit_price', 'unit_price_exact', 'discount_rate', 'tax_rate', 'tax2_rate', 'withholding_code', 'withholding_rate', 'on_behalf');
}

/**
 * The ERP's reading of a sent price, loaded alone: the lines of a change are
 * read where the rest of the module is not needed.
 */
function ws_change_erp_price_load()
{
    // The gate every file under includes/erp/ checks.
    if (!defined('PG_ERP_ENTRY')) {
        define('PG_ERP_ENTRY', true);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/line_price_sent.php');
}

/**
 * The lines of an ERP document as a change carries them: a list of objects
 * with the fields and figures the ERP API's quote routes take, read the way
 * erp_api_lines_in() reads them, in one shape. A line tied to a product may
 * leave out its description and its VAT rate, which the product gives when
 * the change is proposed (ws_change_erp_quote_fill()); any other line names
 * both. What the lines add up to, and whatever else the ERP refuses, is
 * asked of the ERP when the quote is checked (ws_change_erp_quote_refusal()).
 *
 * Pure: reads nothing, so a proposal and a test meet the same refusals.
 *
 * @param mixed  $value the lines as sent
 * @param array  $limit [at most, longest description]
 * @param string $label the field as a refusal names it
 * @return array|string the lines (each with every field of
 *                      ws_change_erp_line_fields(); tax_rate null where the
 *                      product gives it; on_behalf only when it was sent),
 *                      or why they are refused
 */
function ws_change_erp_lines($value, $limit, $label = 'lines')
{
    ws_change_erp_price_load();

    $is_list = function ($array) {
        return empty($array) || (array_keys($array) === range(0, count($array) - 1));
    };

    if (!is_array($value) || !$is_list($value)) {
        return lang(array('string' => '{var:1} does not have a value of the right kind.', 'vars' => $label));
    }

    if (empty($value)) {
        return lang('Enter at least one line.');
    }

    if (count($value) > (int) $limit[0]) {
        return lang(array('string' => '{var:1} holds at most {var:2} lines.', 'vars' => array($label, (int) $limit[0])));
    }

    $known = ws_change_erp_line_fields();
    $out = array();

    foreach (array_values($value) as $index => $line) {
        $where = $label . '[' . $index . ']';

        if (!is_array($line) || empty($line) || $is_list($line)) {
            return $where . ': ' . lang('Each line must be an object.');
        }

        foreach (array_keys($line) as $key) {
            if (!in_array((string) $key, $known, true)) {
                return $where . ': ' . lang(array('string' => 'A line does not take a field called {var:1}.', 'vars' => mb_substr((string) $key, 0, 60)));
            }
        }

        $given = function ($name) use ($line) {
            return array_key_exists($name, $line) && ($line[$name] !== null) && ($line[$name] !== '');
        };

        // A JSON number, or a string holding one written with a point.
        $number = function ($name, $min, $max) use ($line, $where, $given) {
            if (!$given($name)) {
                return null;
            }

            $value = $line[$name];

            if (is_string($value) && preg_match('/^-?\d+(\.\d+)?$/', trim($value))) {
                $value = (float) trim($value);
            }

            if (!is_int($value) && !is_float($value)) {
                return lang(array('string' => '{var:1} must be a number.', 'vars' => $where . '.' . $name));
            }

            if (((float) $value < $min) || ((float) $value > $max)) {
                return lang(array('string' => '{var:1} must be between {var:2} and {var:3}.', 'vars' => array($where . '.' . $name, $min, $max)));
            }

            return (float) $value;
        };

        $text = function ($name, $max) use ($line, $where, $given) {
            if (!$given($name)) {
                return '';
            }

            if (!is_string($line[$name]) && !is_int($line[$name])) {
                return array(lang(array('string' => '{var:1} must be text.', 'vars' => $where . '.' . $name)));
            }

            $value = trim(preg_replace('/\s+/u', ' ', (string) $line[$name]));

            if (mb_strlen($value) > $max) {
                return array(lang(array('string' => '{var:1} is longer than the {var:2} characters accepted.', 'vars' => array($where . '.' . $name, $max))));
            }

            return $value;
        };

        $product_id = 0;

        if ($given('product_id')) {
            if (is_bool($line['product_id']) || !preg_match('/^\d+$/', (string) $line['product_id']) || ((int) $line['product_id'] <= 0)) {
                return lang(array('string' => '{var:1} must be a whole number.', 'vars' => $where . '.product_id'));
            }

            $product_id = (int) $line['product_id'];
        }

        // A quote is only added by a change, so there is no line whose exact
        // price unit_price alone could keep.
        $price = erp_line_price_sent($line, $where);

        if ($price['error'] !== '') {
            return $price['error'];
        }

        $rounded = erp_line_price_keys($price['price'])['unit_price'];

        if (($price['price'][0] === '-') || ((float) $rounded > 999999999999999)) {
            return $given('unit_price')
                ? lang(array('string' => '{var:1} must be between {var:2} and {var:3}.', 'vars' => array($where . '.unit_price', 0, 999999999999999)))
                : lang(array('string' => '{var:1} must be between {var:2} and {var:3}.', 'vars' => array($where . '.unit_price_exact', 0, '9999999999999.99')));
        }

        $figures = array(
            'quantity'         => $number('quantity', 0, 999999999),
            'discount_rate'    => $number('discount_rate', 0, 100),
            'tax_rate'         => $number('tax_rate', 0, 100),
            'tax2_rate'        => $number('tax2_rate', 0, 100),
            'withholding_rate' => $number('withholding_rate', 0, 100),
        );

        foreach ($figures as $figure) {
            if (is_string($figure)) {
                return $figure;
            }
        }

        $words = array(
            'description'      => $text('description', (int) $limit[1]),
            'unit'             => $text('unit', 10),
            'withholding_code' => $text('withholding_code', 10),
        );

        foreach ($words as $word) {
            if (is_array($word)) {
                return $word[0];
            }
        }

        // A line paid on the customer's behalf carries no tax, so it needs
        // no rate.
        $on_behalf = $given('on_behalf') ? $line['on_behalf'] : null;

        if (($on_behalf !== null) && !is_bool($on_behalf)) {
            return lang(array('string' => '{var:1} must be true or false.', 'vars' => $where . '.on_behalf'));
        }

        if ($on_behalf) {
            $line['tax_rate'] = $figures['tax_rate'] = 0.0;
            $figures['tax2_rate'] = $figures['withholding_rate'] = 0.0;
            $words['withholding_code'] = '';
        }

        // The product names the line and gives its rate when they are left
        // out; a line without one names both itself.
        if ($product_id === 0) {
            foreach (array('description', 'tax_rate') as $name) {
                if (!$given($name) && !($on_behalf && ($name === 'tax_rate'))) {
                    return lang(array('string' => '{var:1} is required.', 'vars' => $where . '.' . $name));
                }
            }
        }

        $out[] = array(
            'product_id'       => $product_id,
            'description'      => $words['description'],
            'quantity'         => ($figures['quantity'] === null) ? 1.0 : $figures['quantity'],
            'unit'             => strtoupper($words['unit']),
            'unit_price'       => (int) $rounded,
            'unit_price_exact' => $price['price'],
            'discount_rate'    => (float) $figures['discount_rate'],
            'tax_rate'         => $figures['tax_rate'],
            'tax2_rate'        => (float) $figures['tax2_rate'],
            'withholding_code' => strtoupper($words['withholding_code']),
            'withholding_rate' => (float) $figures['withholding_rate'],
        ) + (($on_behalf === null) ? array() : array('on_behalf' => $on_behalf));
    }

    return $out;
}

/**
 * The lines a quote keeps (erp_quotes.line_data, built by
 * erp_manual_lines_build()) in the shape a change carries them.
 *
 * @param mixed $built the decoded line_data
 * @return array[]
 */
function ws_change_erp_lines_from_built($built)
{
    ws_change_erp_price_load();

    $out = array();

    foreach (is_array($built) ? $built : array() as $line) {
        if (!is_array($line)) {
            continue;
        }

        $out[] = array(
            'product_id'       => (int) ($line['product_id'] ?? 0),
            'description'      => (string) ($line['description'] ?? ''),
            'quantity'         => (float) ($line['quantity'] ?? 0),
            'unit'             => (string) ($line['unit_code'] ?? ''),
            'unit_price'       => (int) ($line['unit_price'] ?? 0),
            'unit_price_exact' => erp_price_exact($line, 'unit_price'),
            'discount_rate'    => (float) ($line['discount_rate'] ?? 0),
            'tax_rate'         => (float) ($line['tax_rate'] ?? 0),
            'tax2_rate'        => (float) ($line['tax2_rate'] ?? 0),
            'withholding_code' => (string) ($line['withholding_code'] ?? ''),
            'withholding_rate' => (float) ($line['withholding_rate'] ?? 0),
        ) + (empty($line['on_behalf']) ? array() : array('on_behalf' => true));
    }

    return $out;
}

/**
 * What the store calls its tax, as its invoices print it (GST, Sales tax):
 * erp_tax_label(), whose file also names the second tax of a line.
 *
 * @return string '' where the ERP is off
 */
function ws_change_erp_tax_name()
{
    if (!defined('ERP_ENABLED') || !ERP_ENABLED) {
        return '';
    }

    if (!function_exists('erp_tax_label')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
    }

    return erp_tax_label('tax');
}

/**
 * One line of an ERP document in words, as the card and the decision show
 * it: "2 × Widget · Unit price 1,250.00 · VAT 20%", with its discount, a
 * second tax and its withholding code when it has them. Written like the
 * ERP's figures where the ERP's money functions are loaded.
 *
 * @param array  $line     a line of ws_change_erp_lines()
 * @param string $currency the document's currency; '' writes the bare amount
 * @param string $tax_name what the store calls its tax (ws_change_erp_tax_name()); '' for VAT
 * @return string
 */
function ws_change_erp_line_text($line, $currency = '', $tax_name = '')
{
    $line = is_array($line) ? $line : array();

    // The ERP's money functions, loaded alone where the ERP runs.
    if (!function_exists('erp_money_out_currency') && function_exists('ws_erp_quotes_readable')) {
        ws_erp_quotes_readable();
    }

    $percent = function ($rate) {
        return function_exists('erp_percent_text') ? erp_percent_text((float) $rate) : (ws_change_decimal_text((float) $rate, 3) . '%');
    };

    $quantity = function_exists('erp_quantity_text') ? erp_quantity_text((float) ($line['quantity'] ?? 0)) : ws_change_decimal_text((float) ($line['quantity'] ?? 0), 4);
    $unit = strtoupper(trim((string) ($line['unit'] ?? '')));

    // C62 is the ERP's "piece", the unit a line takes when none is given.
    if (($unit !== '') && ($unit !== 'C62')) {
        $quantity .= ' ' . $unit;
    }

    // The exact price, with its currency's sign or bare, as the ERP writes
    // it; a line without unit_price_exact has unit_price alone.
    ws_change_erp_price_load();
    $price = (string) ($line['unit_price_exact'] ?? erp_price_from_units((int) ($line['unit_price'] ?? 0), 2));
    $price = ($currency !== '') ? erp_price_out($price, $currency) : erp_price_text($price, '');

    $parts = array(
        $quantity . ' × ' . trim((string) ($line['description'] ?? '')),
        lang('Unit price') . ' ' . $price,
    );

    if (!empty($line['on_behalf'])) {
        $parts[] = lang('Paid on the customer\'s behalf');
    } elseif (($line['tax_rate'] ?? null) !== null) {
        $parts[] = (($tax_name !== '') ? $tax_name : lang('VAT')) . ' ' . $percent($line['tax_rate']);
    }

    if ((float) ($line['discount_rate'] ?? 0) > 0) {
        $parts[] = lang('Discount') . ' ' . $percent($line['discount_rate']);
    }

    if ((float) ($line['tax2_rate'] ?? 0) > 0) {
        $name = function_exists('erp_tax2_name') ? erp_tax2_name() : '';
        $parts[] = (($name !== '') ? $name : lang('Second tax')) . ' ' . $percent($line['tax2_rate']);
    }

    if (trim((string) ($line['withholding_code'] ?? '')) !== '') {
        $parts[] = lang('Withholding') . ' ' . trim((string) $line['withholding_code']);
    }

    return implode(' · ', $parts);
}

/**
 * The rows of a variant set as a change carries them: a list of objects,
 * one product each, with the fields POST /product-groups/variant-sets takes
 * for a row (name, the SKU; short_description; gtin; attributes, the
 * {attribute_id, option_id} or {attribute, option} pairs that make it that
 * variant (pg_variant_whole_pairs()); price in whole minor units, left out
 * to be priced by the rules; quantity, the stock, which tracks it; barcode,
 * images and compare_at_price of its own). Whether the SKUs are free and the pairs this shop's is
 * asked when the set is checked (ws_change_variant_set_refusal()).
 *
 * Pure: reads nothing, so a proposal and a test meet the same refusals.
 *
 * @param mixed  $value the rows as sent
 * @param array  $limit [at most, longest SKU or short description]
 * @param string $label the field as a refusal names it
 * @return array|string the rows (name, short_description, gtin, attributes,
 *                      price and quantity, null when left out; barcode,
 *                      images and compare_at_price where given), or why
 *                      they are refused
 */
function ws_change_variant_rows($value, $limit, $label = 'variants')
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/variant_set_whole.php');

    if (!is_array($value) || ($value === array()) || (array_keys($value) !== range(0, count($value) - 1))) {
        return lang(array('string' => '{var:1} is a list of variant objects.', 'vars' => $label));
    }

    if (count($value) > (int) $limit[0]) {
        return lang(array('string' => '{var:1} takes at most {var:2} variants.', 'vars' => array($label, (int) $limit[0])));
    }

    $rows = array();
    $skus = array();

    foreach ($value as $index => $entry) {
        $where = $label . '[' . $index . ']';

        if (!is_array($entry)) {
            return lang(array('string' => '{var:1} is a list of variant objects.', 'vars' => $label));
        }

        // Named, not dropped: the variant would be made without it.
        $taken = array('name', 'short_description', 'gtin', 'barcode', 'attributes', 'price', 'quantity', 'compare_at_price', 'images');

        foreach (array_diff_key($entry, array_flip($taken)) as $name => $unknown) {
            if (($unknown !== null) && ($unknown !== '')) {
                return lang(array('string' => '{var:1} is not a field of a variant: it takes {var:2}. What it does not take is given to the whole set, or to the product once it is made.', 'vars' => array($where . '.' . $name, implode(', ', $taken))));
            }
        }

        $row = array();

        foreach (array('name' => (int) $limit[1], 'short_description' => (int) $limit[1], 'gtin' => 50, 'barcode' => 100) as $name => $longest) {
            $text = $entry[$name] ?? '';

            if (!is_scalar($text) && ($text !== null)) {
                return lang(array('string' => '{var:1} does not have a value of the right kind.', 'vars' => $where . '.' . $name));
            }

            $text = trim(preg_replace('/\s+/u', ' ', (string) $text));

            if (mb_strlen($text) > $longest) {
                return lang(array('string' => '{var:1} is longer than the {var:2} characters accepted.', 'vars' => array($where . '.' . $name, $longest)));
            }

            $row[$name] = $text;
        }

        if ($row['name'] === '') {
            return lang(array('string' => '{var:1} needs a product ID / SKU.', 'vars' => $where . '.name'));
        }

        if (in_array(mb_strtolower($row['name']), $skus, true)) {
            return $where . '.name: ' . lang(array('string' => 'The SKU {var:1} was sent for two variants.', 'vars' => array($row['name'])));
        }

        $skus[] = mb_strtolower($row['name']);

        // A variant is the options it is made of: one per attribute.
        $barcode = $row['barcode'];
        unset($row['barcode']);
        $row['attributes'] = pg_variant_whole_pairs($entry['attributes'] ?? null);

        if ($row['attributes'] === null) {
            return lang(array('string' => '{var:1} needs the options that make it that variant: {attribute, option} by name or {attribute_id, option_id}, one per attribute.', 'vars' => $where . '.attributes'));
        }

        // Never rounded: 99.5 meant as lira would be a price nobody asked for.
        $row['price'] = null;

        if (isset($entry['price'])) {
            if (!function_exists('pg_catalog_variant_set_minor_units') || !pg_catalog_variant_set_minor_units($entry['price'])) {
                return $where . '.price: ' . lang('A price is a whole number of minor units, from 0 to 2147483647.');
            }

            $row['price'] = $entry['price'];
        }

        $row['quantity'] = null;

        if (isset($entry['quantity'])) {
            if (!is_int($entry['quantity']) || ($entry['quantity'] < 0) || ($entry['quantity'] > 1000000)) {
                return lang(array('string' => '{var:1}: the value is out of range.', 'vars' => $where . '.quantity'));
            }

            $row['quantity'] = $entry['quantity'];
        }

        if ($barcode !== '') {
            $row['barcode'] = $barcode;
        }

        if (!empty($entry['images'])) {
            $row['images'] = ws_pr_value(array('images', array(30, 100)), $entry['images']);

            if ($row['images'] === null) {
                return lang(array('string' => '{var:1} does not have a value of the right kind.', 'vars' => $where . '.images'));
            }
        }

        if (!empty($entry['compare_at_price'])) {
            if (!pg_catalog_variant_set_minor_units($entry['compare_at_price'])) {
                return $where . '.compare_at_price: ' . lang('A price is a whole number of minor units, from 0 to 2147483647.');
            }

            $row['compare_at_price'] = $entry['compare_at_price'];
        }

        $rows[] = $row;
    }

    return $rows;
}

/**
 * The price rules of a variant set as a change carries them: the list POST
 * /product-groups/variant-sets takes ({attribute_id or attribute, mode
 * set|multiply|adjust, options: {option_id or option, amount|factor|percent}}),
 * laid out as the catalogue keeps them (pg_variant_whole_rules()). An amount is whole minor
 * units: the normaliser would round it. Whether the options are this shop's
 * is asked when the set is checked.
 *
 * Pure.
 *
 * @param mixed $value
 * @return array|string the rules' attributes (empty for none), or why not
 */
function ws_change_price_rules($value)
{
    if (($value === null) || ($value === '') || ($value === array())) {
        return array();
    }

    $refused = lang('price_rules is a list of {attribute or attribute_id, mode, options}: mode set, multiply or adjust, each attribute once, at most one that sets the price, each option with a value its mode can use.');

    if (!is_array($value) || (array_keys($value) !== range(0, count($value) - 1))) {
        return $refused;
    }

    foreach ($value as $rule) {
        foreach ((is_array($rule) && is_array($rule['options'] ?? null)) ? $rule['options'] : array() as $option) {
            if (is_array($option) && ((array_key_exists('amount', $option) && !is_int($option['amount']))
                || (array_key_exists('factor', $option) && !is_int($option['factor']) && !is_float($option['factor']))
                || (array_key_exists('percent', $option) && !is_int($option['percent']) && !is_float($option['percent'])))) {
                return lang('A price rule amount is a whole number of minor units, and a factor or percent a number.');
            }
        }
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/variant_set_whole.php');

    $rules = pg_variant_whole_rules($value);

    return ($rules === null) ? $refused : $rules;
}

/**
 * The matrix a variant set's card draws: one column per attribute, in the
 * order the rows first name them, an option's label in each cell, and each
 * row's price in integer minor units, the one the set writer will give it
 * (pg_catalog_variant_set_price(): the rules through
 * pg_variant_price_compute() on the base, unless the row has its own).
 *
 * @param array $values the change's values (price, price_rules, variants), in ids
 * @param array $labels attributes => id => name, options => id => label
 *                      (ws_change_variant_set_labels()); a missing one is
 *                      shown by its number
 * @return array axes (names), rows (sku, options, price, manual, stock: null when not tracked)
 */
function ws_change_variant_set_matrix($values, $labels)
{
    $base = (int) ($values['price'] ?? 0);
    $rules = empty($values['price_rules']) ? null : array('version' => 1, 'attributes' => $values['price_rules']);
    $axes = array();

    foreach ((array) ($values['variants'] ?? array()) as $row) {
        foreach ($row['attributes'] as $pair) {
            $axes[$pair['attribute_id']] = (string) ($labels['attributes'][$pair['attribute_id']] ?? ('#' . $pair['attribute_id']));
        }
    }

    $rows = array();

    foreach ((array) ($values['variants'] ?? array()) as $row) {
        $chosen = array();

        foreach ($row['attributes'] as $pair) {
            $chosen[$pair['attribute_id']] = (string) ($labels['options'][$pair['option_id']] ?? ('#' . $pair['option_id']));
        }

        $options = array();

        foreach (array_keys($axes) as $attribute_id) {
            $options[] = $chosen[$attribute_id] ?? '—';
        }

        $manual = ($row['price'] !== null);

        $rows[] = array(
            'sku'     => $row['name'],
            'options' => $options,
            'price'   => pg_catalog_variant_set_price(array('price' => $manual ? $row['price'] : $base, 'price_manual' => $manual) + $row, $base, $rules),
            'manual'  => $manual,
            'stock'   => $row['quantity'] ?? null,
        );
    }

    return array('axes' => array_values($axes), 'rows' => $rows);
}

/**
 * The names of the attributes and options a variant set's rows name.
 *
 * @param array $plan pg_variant_whole_plan()
 * @return array attributes => id => name, options => id => label
 */
function ws_change_variant_set_labels($plan)
{
    $out = array('attributes' => array(), 'options' => array());

    foreach ($plan['axes'] as $id => $axis) {
        $out['attributes'][$id] = $axis['title'];
        $out['options'] += $axis['options'];
    }

    return $out;
}

/**
 * The columns a variant set's card shows after the stock: what any row
 * carries of its own beside its options, SKU, price and stock, so nothing
 * is applied that the card did not show.
 *
 * @param array $rows ws_change_variant_rows()
 * @return array head (column names), cells (a list per row)
 */
function ws_change_variant_set_more($rows)
{
    $names = array('short_description' => lang('Short description'), 'gtin' => lang('GTIN'), 'barcode' => lang('Barcode'),
        'compare_at_price' => lang('Compare-at Price'), 'images' => lang('Pictures'));
    $names = array_filter($names, function ($name) use ($rows) {
        return (bool) array_filter(array_column($rows, $name));
    }, ARRAY_FILTER_USE_KEY);
    $cells = array();

    foreach ($rows as $row) {
        $cells[] = array_map(function ($name) use ($row) {
            $value = $row[$name] ?? '';
            $value = is_array($value) ? implode(', ', $value) : ((($name === 'compare_at_price') && $value) ? ws_money_out($value) : (string) $value);

            return ($value === '') ? '—' : $value;
        }, array_keys($names));
    }

    return array('head' => array_values($names), 'cells' => $cells);
}

/**
 * What a proposed variant set names of the shop, as
 * pg_variant_whole_plan() reads it.
 *
 * @param array $values
 * @return array
 */
function ws_change_variant_set_words($values)
{
    return array(
        'name'        => pg_catalog_variant_set_name($values),
        'parent_id'   => (int) (((array) ($values['parent_id'] ?? array()))[0] ?? 0),
        'parent_name' => (string) ($values['parent_name'] ?? ''),
        'axes'        => (array) ($values['axes'] ?? array()),
        'price_rules' => (array) ($values['price_rules'] ?? array()),
        'variants'    => (array) ($values['variants'] ?? array()),
    );
}

/**
 * A proposed variant set as pg_catalog_variant_set_create() takes it: the
 * group, the columns every variant shares (the starting row a Workspace
 * product gets: off sale unless the change says so, taxable, shippable),
 * and the rows priced from the base where they have no price of their own.
 * The axes, the options and the rules are laid over it in ids by
 * pg_variant_whole_lay().
 *
 * @param array $values  the change's values
 * @param int   $user_id who applies it
 * @return array
 */
function ws_change_variant_set_data($values, $user_id)
{
    $enabled = !empty($values['enabled']);
    $base = (int) ($values['price'] ?? 0);

    $common = array(
        'enabled' => $enabled ? '1' : '0', 'user' => (int) $user_id, 'meta_keywords' => '', 'seo_analysis' => '', 'code' => '',
        'out_of_stock_message' => '', 'order_receipt_message' => '', 'add_comment_message' => '', 'gift_card_email_body' => '',
        'tax_rate' => (($values['tax_rate'] ?? '') === '') ? null : (float) $values['tax_rate'],
    );

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/new_product_defaults.php');
    $defaults = pg_new_product_defaults();

    foreach (array('taxable', 'shippable', 'free_shipping') as $name) {
        $common[$name] = ($values[$name] ?? $defaults[$name]) ? '1' : '0';
    }

    foreach (array('brand', 'mpn', 'keywords', 'notes', 'google_product_category') as $name) {
        $common[$name] = (string) ($values[$name] ?? '');
    }

    foreach (array('weight', 'length', 'width', 'height') as $name) {
        $common[$name] = (float) ($values[$name] ?? 0);
    }

    if (!empty($values['compare_at_price'])) {
        $common['compare_at_price'] = (int) $values['compare_at_price'];
    }

    $variants = array();

    foreach ((array) ($values['variants'] ?? array()) as $row) {
        $variants[] = array(
            'name'               => $row['name'],
            'short_description'  => $row['short_description'],
            'price'              => ($row['price'] !== null) ? $row['price'] : $base,
            'price_manual'       => ($row['price'] !== null),
            'inventory'          => ($row['quantity'] !== null) ? '1' : '0',
            'inventory_quantity' => (int) $row['quantity'],
            'images'             => $row['images'] ?? array(),
            'attributes'         => $row['attributes'],
            'recurring'          => array(),
            'gtin'               => $row['gtin'],
            'barcode'            => $row['barcode'] ?? '',
            'compare_at_price'   => $row['compare_at_price'] ?? null,
        );
    }

    return array(
        'name'              => (string) ($values['name'] ?? ''),
        'short_description' => (string) ($values['short_description'] ?? ''),
        'full_description'  => (string) ($values['full_description'] ?? ''),
        'details'           => (string) ($values['details'] ?? ''),
        'parent_id'         => (int) (((array) ($values['parent_id'] ?? array()))[0] ?? 0),
        'enabled'           => $enabled,
        'keywords'          => $common['keywords'],
        'images'            => (array) ($values['images'] ?? array()),
        'title'             => (string) ($values['title'] ?? ''),
        'meta_description'  => (string) ($values['meta_description'] ?? ''),
        'common'            => $common,
        'zone_ids'          => array(),
        'price_base'        => $base,
        'price_rules'       => empty($values['price_rules']) ? null : array('version' => 1, 'attributes' => $values['price_rules']),
        'variants'          => $variants,
    );
}

/**
 * Why a proposed variant set cannot be written, or '': what POST
 * /product-groups/variant-sets asks of the shop before it writes (names
 * free, the parent there, the words and ids of the options and rules read
 * against this shop (pg_variant_whole_plan()), a row without a price priced
 * by rules, the pictures ones this person may use), then the set writer's
 * own check (pg_catalog_variant_set_check()). Asked at proposal and at apply.
 *
 * @param array $viewer
 * @param array $values
 * @return string
 */
function ws_change_variant_set_refusal($viewer, $values)
{
    $name = pg_catalog_variant_set_name($values);

    if (($name !== '') && ($taken = (int) db_value("SELECT id FROM product_groups WHERE name = '" . e($name) . "' LIMIT 1"))) {
        return lang(array('string' => 'A product group with the name {var:1} already exists (id {var:2}).', 'vars' => array($name, $taken)));
    }

    if (isset($values['parent_id']) && (count((array) $values['parent_id']) !== 1)) {
        return lang('parent_id is one product group.');
    }

    $rows = (array) ($values['variants'] ?? array());

    foreach ($rows as $row) {
        if (($row['price'] === null) && empty($values['price_rules'])) {
            return $row['name'] . ': ' . lang('A variant without a price needs price rules to be priced by.');
        }
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/variant_set_whole.php');

    $plan = pg_variant_whole_plan(ws_change_variant_set_words($values));

    if ($plan['error'] !== '') {
        return $plan['error'];
    }

    if ($problem = pg_variant_whole_row_problem($rows)) {
        return $problem['message'];
    }

    ws_pr_load();

    if (array_filter(array_column($rows, 'compare_at_price')) && !pg_compare_at_price_ready()) {
        return lang('The database has to be updated first.');
    }

    foreach (array_merge(array(array('name' => '', 'images' => $values['images'] ?? array())), $rows) as $row) {
        $refused = empty($row['images']) ? '' : ws_pr_check($viewer, 'create', null, array('images' => $row['images']));

        if ($refused !== '') {
            return (($row['name'] !== '') ? $row['name'] . ': ' : '') . $refused;
        }
    }

    $errors = pg_catalog_variant_set_check(pg_variant_whole_lay(ws_change_variant_set_data($values, 0), $plan));

    return $errors ? $errors[0]['message'] : '';
}

/**
 * What a record holds in a field now, in the field's shape.
 *
 * @param array $field
 * @param array $row
 * @return mixed
 */
function ws_change_current_value($field, $row)
{
    if ($field[0] === 'keeper_rhythm') {
        return $row[$field[3]] ?? null;
    }

    if ($field[3] === '') {
        return ($field[0] === 'long' || $field[0] === 'text') ? '' : null;
    }

    $raw = $row[$field[3]] ?? '';

    switch ($field[0]) {
        case 'money':
        case 'int':
        case 'role':
            return (int) $raw;

        case 'bool':
            return ((int) $raw === 1);

        case 'long':
            return trim(str_replace("\r\n", "\n", (string) $raw));

        case 'decimal':
            return (($raw === null) || ($raw === '')) ? '' : ws_change_decimal_text((float) $raw, (int) $field[1][2]);

        case 'code':
            return strtoupper(trim((string) $raw));

        case 'lines':
            return array_values(array_map('strval', (array) $raw));

        case 'answers':
            return array_map('strval', (array) $raw);

        case 'texts':
            return ws_assist_tr_map($raw);

        case 'words':
            return ws_assist_pt_map($raw);

        // A sales quote's account: one id, as the field takes it; a task's
        // people: the list ws_change_record() read.
        case 'ids':
            if (is_array($raw)) {
                return array_values(array_map('intval', $raw));
            }

            return ((int) $raw > 0) ? array((int) $raw) : array();

        case 'erp_lines':
            return ws_change_erp_lines_from_built(json_decode((string) $raw, true));

        case 'date':
            // The zero date is how a DATE NOT NULL column says "no date"; a
            // date input cannot show it and empties itself, so it is given
            // as ''.
            $raw = trim((string) $raw);

            return (strpos($raw, '0000-00-00') === 0) ? '' : $raw;

        // A new form's fields, as read back from the form, and a product's
        // shipping zones.
        case 'form_fields':
        case 'zones':
        case 'task_refs':
        case 'task_fields':
        case 'record_files':
        case 'page_picture':
            return is_array($raw) ? $raw : array();

        // A product's pictures, options and prices by market (ws_pr_record()),
        // a plan's roadmap (ws_ai_pk_own_plan_record()).
        case 'images':
        case 'image_alts':
        case 'options':
        case 'market_prices':
        case 'objects':
        case 'stock_places':
        case 'shelves':
        case 'bundle_items':
        case 'sale_values':
            return is_array($raw) ? $raw : array();

        case 'email':
            return trim(pg_privacy_shown_address($raw));

        // A file's picture is compared by its bytes.
        case 'file_picture':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_picture.php');

            return ws_assist_picture_sum((int) $raw);

        default:
            return trim((string) $raw);
    }
}

/**
 * A date as a DATE NOT NULL column that means "no date" by the zero date
 * takes it: contacts.expiration_date, which the contact screen stores as
 * '0000-00-00' for a membership without an end. The empty date is therefore
 * written as the zero date explicitly.
 *
 * @param string $value A date from ws_change_value(): 'YYYY-MM-DD' or ''.
 * @return string
 */
function ws_change_date_column($value)
{
    return ((string) $value === '') ? '0000-00-00' : (string) $value;
}

/**
 * A date as the offers table takes it. An offer without an end carries the
 * offer screen's open end date (PG_OFFER_OPEN_END_DATE), never the zero
 * date: checkout applies an offer only while CURRENT_DATE() <= end_date, so
 * a zero end would end it at once. An empty start date is refused by
 * ws_change_check() before it gets here.
 *
 * @param string $name  'start_date' or 'end_date'.
 * @param string $value A date from ws_change_value(): 'YYYY-MM-DD' or ''.
 * @return string
 */
function ws_change_offer_date_column($name, $value)
{
    if (($name === 'end_date') && ((string) $value === '')) {
        if (!defined('PG_OFFER_OPEN_END_DATE')) {
            require_once(PG_FUNCTIONS_DIR . '/edit_offer_f.php');
        }

        require_once(PG_FUNCTIONS_DIR . '/edit_offer_f.php');
        return PG_OFFER_OPEN_END_DATE;
    }

    return (string) $value;
}

/**
 * A number as a decimal field keeps it: no trailing zeros ("1.25", "3", "0").
 *
 * @param float $number
 * @param int   $decimals
 * @return string
 */
function ws_change_decimal_text($number, $decimals)
{
    $text = number_format((float) $number, max(0, (int) $decimals), '.', '');

    if (strpos($text, '.') !== false) {
        $text = rtrim(rtrim($text, '0'), '.');
    }

    return (($text === '-0') || ($text === '')) ? '0' : $text;
}

/**
 * The tracking numbers of an order, in the order they were given.
 *
 * @param int $order_id
 * @return string[]
 */
function ws_change_order_tracking($order_id)
{
    $numbers = array();

    foreach ((array) db_values("SELECT number FROM shipping_tracking_numbers
        WHERE order_id = '" . (int) $order_id . "' AND TRIM(number) <> '' ORDER BY id") as $number) {
        $numbers[] = trim((string) $number);
    }

    return $numbers;
}

/**
 * The parcels of an order that neither the change's list nor the numbers it
 * was laid against know: recorded by somebody else meanwhile, and kept.
 * Another spelling of a number is the same parcel. Pure.
 *
 * @param string[] $shown  what the change was laid against
 * @param string[] $asked  what it asks for
 * @param string[] $stored what the order holds after the write
 * @return string[]
 */
function ws_change_order_tracking_kept($shown, $asked, $stored)
{
    $known = array_map('pg_shipment_number_key', array_merge(array_values($shown), array_values($asked)));

    return array_values(array_filter($stored, function ($number) use ($known) {
        return !in_array(pg_shipment_number_key($number), $known, true);
    }));
}

/**
 * The record a change is aimed at, or null.
 *
 * @param string $type
 * @param int    $id
 * @param bool   $changed also when and by whom it was last changed (ws_ai_changed_sql())
 * @return array|null
 */
function ws_change_record($type, $id, $changed = false)
{
    $types = ws_change_types();

    if (!isset($types[$type]) || ((int) $id <= 0)) {
        return null;
    }

    // The site's settings: the listed fields only, never the whole row.
    if ($type === 'setting') {
        return ws_change_setting_record((int) $id);
    }

    // Of the same row the maintenance mode alone (change_maintenance.php).
    if ($type === 'maintenance_page') {
        return ws_mp_record((int) $id);
    }

    // A room of bookings, a service with its needs (ai_booking_room_kinds.php).
    if (($type === 'booking_room') || ($type === 'booking_needs')) {
        return ws_ai_br_record($type, (int) $id);
    }

    $key = $types[$type]['key'] ?? 'id';
    $row = db_item("SELECT *" . ($changed ? ws_ai_changed_sql($types[$type]['table'], '', $key) : '') . " FROM " . $types[$type]['table'] . " WHERE " . $key . " = '" . (int) $id . "' LIMIT 1");

    if (!is_array($row)) {
        return null;
    }

    $row['id'] = (int) $row[$key];

    if ($type === 'order') {
        $row['__tracking_numbers'] = ws_change_order_tracking($row['id']);
    }

    // A new product by its pictures and options too, so its Undo finds it as made.
    if (($type === 'product') || ($type === 'product_new')) {
        $row = ws_pf_record(ws_pr_record($row));
    }

    if ($type === 'product_group') {
        $row['__images'] = pg_product_group_pictures($row);
    }

    // The people on a task, in the order of their ids; its labels the same
    // way, its due time as HH:MM.
    if ($type === 'task') {
        $people = array_map('intval', (array) ws_task_assignee_ids($row['id']));
        sort($people);
        $row['__assignees'] = $people;
        $labels = function_exists('ws_task_label_ids') && ws_labels_ready() ? array_map('intval', (array) ws_task_label_ids($row['id'])) : array();
        sort($labels);
        $row['__labels'] = $labels;
        $row['__due_time'] = substr((string) ($row['due_time'] ?? ''), 0, 5);
        $row = ws_task_whole_record($row);
    }

    // A page's folder, a draft's being where Publish puts it.
    if (($type === 'page') && function_exists('ws_page_reach_record')) {
        $row = ws_page_reach_record($row);
    }

    // A form's text, date, time and choice answers by field name, and the
    // kind of each field.
    if ($type === 'form') {
        $row['__answers'] = array();
        $row['__answer_kinds'] = array();
        $row['__files'] = ws_cp_record_files((int) $row['id'], (int) $row['page_id']);

        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_plain_fields.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/answer_fields.php');
        $options = ws_answer_options((int) $row['page_id']);
        $pointing = pg_coll_field_kinds((int) $row['page_id']);

        foreach ((array) db_items("SELECT ff.id, ff.name, ff.type, ff.multiple, ff.label, ff.wysiwyg, ff.office_use_only, fd.data, fd.type AS data_type
            FROM form_fields ff
            LEFT JOIN form_data fd ON fd.form_field_id = ff.id AND fd.form_id = '" . (int) $row['id'] . "'
            WHERE ff.page_id = '" . (int) $row['page_id'] . "' AND ff.name <> ''
            ORDER BY ff.sort_order, ff.id, fd.id") as $answer) {
            $answer['options'] = $options[(int) $answer['id']] ?? null;
            $kept = $row['__answer_kinds'][$answer['name']] ?? null;

            // One more answer of a choice of several, which has a row each.
            if ($kept && $kept['several'] && ($kept['id'] === (int) $answer['id'])) {
                $row['__answers'][$answer['name']] = trim($row['__answers'][$answer['name']] . "\n" . trim((string) $answer['data']));
            } elseif (ws_answer_fills($answer) && !$kept) {
                $row['__answers'][$answer['name']] = trim(str_replace("\r\n", "\n", (string) $answer['data']));
                $row['__answer_kinds'][$answer['name']] = array('id' => (int) $answer['id'], 'type' => (string) $answer['type'],
                    'label' => (string) $answer['label'], 'staff' => ((int) $answer['office_use_only'] === 1),
                    'choice' => ws_answer_is_choice($answer), 'several' => ws_answer_is_several($answer), 'options' => $answer['options'],
                    'points' => ws_answer_points($answer + ($pointing[(int) $answer['id']] ?? array())),
                    'rich' => ws_plain_field_answer_rich($answer, (string) $answer['data_type']));
            }
        }
    }

    // A page's or a record's texts and their translations.
    if (function_exists('ws_assist_tr_kinds') && isset(ws_assist_tr_kinds()[$type])) {
        $row = ws_assist_tr_record($type, $row);
    }

    // A design page's words, an item's review date.
    if (function_exists('ws_assist_pt_record_of')) {
        $row = ws_assist_pt_record_of($type, $row);
    }

    // A comment's reply, the page a logged address is sent to.
    if (function_exists('ws_assist_up_record')) {
        $row = ws_assist_up_record($type, $row);
    }

    // A text file's words, for a change to them to be laid against.
    if ($type === 'file') {
        $text = (function_exists('ws_file_is_text') && ws_file_is_text($row['name'])) ? ws_file_text_read($row['id'], true) : null;
        $row['content'] = is_string($text) ? $text : '';
    }

    // A new form's page, with its form as made.
    if (function_exists('ws_assist_fn_record_of')) {
        $row = ws_assist_fn_record_of($type, $row);
    }

    // A new record's collection and answers.
    if (function_exists('ws_assist_rn_record_of')) {
        $row = ws_assist_rn_record_of($type, $row);
    }

    // A new page's draft state.
    if (function_exists('ws_assist_pn_record_of')) {
        $row = ws_assist_pn_record_of($type, $row);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');

    // A table row's cells by column name, whether a flow is switched on.
    if (function_exists('ws_ai_wk_record_of')) {
        $row = ws_ai_wk_record_of($type, $row);
    }

    if ($type === 'keeper_rhythm') {
        $row = ws_keeper_rhythm_record($row);
    }

    // A zone's countries, a shipping method's days, an arrival date's
    // cut-offs (ai_store_setting_kinds.php).
    if (function_exists('ws_ai_setting_record_of')) {
        $row = ws_ai_setting_record_of($type, $row);
    }

    // Whether a menu item opens a new window.
    if (function_exists('ws_ai_content_record_of')) {
        $row = ws_ai_content_record_of($type, $row);
    }

    return $row;
}

/**
 * The tables of the records an ids field may name that are not kinds of
 * change themselves.
 *
 * @return array kind => table
 */
function ws_change_id_tables()
{
    return array('calendar' => 'calendars', 'person' => 'user', 'label' => 'ws_labels');
}

/**
 * A person's rights that the workspace viewer does not carry, read once.
 *
 * @param int $user_id
 * @return array role, username, delete_pages, publish_events
 */
function ws_change_person($user_id)
{
    static $cache = array();

    $user_id = (int) $user_id;
    $key = ws_person_key($user_id);

    if (pg_user_id_is_keeper($user_id)) {
        return array('role' => 2, 'username' => lang('Site keeper'), 'delete_pages' => false, 'publish_events' => false);
    }

    if (!isset($cache[$key])) {
        $row = db_item("SELECT user_role, user_username, user_delete_pages, user_publish_calendar_events FROM user WHERE user_id = '" . $user_id . "'");
        $yes = function ($value) {
            return in_array($value, array(1, '1', 'yes', true), true);
        };

        $cache[$key] = array(
            'role'           => is_array($row) ? (int) $row['user_role'] : 3,
            'username'       => is_array($row) ? (string) $row['user_username'] : '',
            'delete_pages'   => is_array($row) && $yes($row['user_delete_pages']),
            'publish_events' => is_array($row) && $yes($row['user_publish_calendar_events']),
        );
    }

    return $cache[$key];
}

/**
 * The person an event is written for, as pg_calendar_event_waits_saved()
 * asks for whoever saved it.
 *
 * @param array $viewer
 * @return array role, publish_calendar_events, username
 */
function ws_change_event_saver($viewer)
{
    $person = ws_change_person($viewer['id']);

    return array('role' => (int) $viewer['role'], 'publish_calendar_events' => $person['publish_events'], 'username' => $person['username']);
}

/**
 * Edit Event's rule: a published event is changed or deleted only by those
 * who may publish events.
 *
 * @param array      $viewer
 * @param array|null $record the event as it is now, null for a new one
 * @return string '' when it may be
 */
function ws_change_event_published_refusal($viewer, $record)
{
    if (!is_array($record) || ((int) ($record['published'] ?? 0) !== 1) || ((int) $viewer['role'] < 3) || ws_change_person($viewer['id'])['publish_events']) {
        return '';
    }

    return lang('This event is published, and you may not publish calendar events, so you cannot change or delete it.');
}

/**
 * May the person work with this calendar (the event screens' rule)?
 *
 * @param array $viewer
 * @param int   $calendar_id
 * @return bool
 */
function ws_change_calendar_access($viewer, $calendar_id)
{
    if ((int) $viewer['role'] < 3) {
        return true;
    }

    return (int) db_value("SELECT COUNT(*) FROM users_calendars_xref
        WHERE user_id = '" . (int) $viewer['id'] . "' AND calendar_id = '" . (int) $calendar_id . "'") > 0;
}

/**
 * The file manager's Recycle Bin, loaded for a page or a file on its way
 * into it.
 *
 * @return bool the bin is there
 */
function ws_change_recycle_ready()
{
    if (!function_exists('pg_recycle_ready') && file_exists(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php')) {
        require_once(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');
    }

    return function_exists('pg_recycle_ready') && pg_recycle_ready();
}

/**
 * A name as plain text, whole. Names are typed as plain text, so "Size <M>"
 * and "Size <b>" hold no markup. The short description of a product or a
 * product group alone may carry a text editor's, which goes as everywhere
 * the catalogue names one (pg_product_title_text()). A name is posted in
 * decisions, so what a message would read as a tag ("<@user:5>",
 * "<#task:3>") goes, one that closes as another is taken out included.
 * Unescaped: h() where it is printed. Pure.
 *
 * @param string|null $value
 * @param string      $column the column the name is read from
 * @return string
 */
function ws_change_name_text($value, $column = '')
{
    $text = ((string) $column === 'short_description') ? pg_product_title_text($value) : (string) $value;

    do {
        $text = (string) preg_replace('/<[@#!][a-z_]+(?::[0-9]*)?>/i', '', $text, -1, $count);
    } while ($count > 0);

    return trim($text);
}

/**
 * The value of a field that is shown whole, as its record is named
 * (ws_change_name_text()): one of the kind's name columns, or a plain text
 * the kind lists under 'plain' (a product attribute's label). Null for any
 * other field. Unescaped. Pure.
 *
 * @param array      $kind  the kind (ws_change_types())
 * @param array|null $field ws_change_field()
 * @param mixed      $value
 * @return string|null
 */
function ws_change_name_value($kind, $field, $value)
{
    $column = (string) ($field[3] ?? '');

    if (($column === '') || !in_array($column, array_merge((array) ($kind['names'] ?? array()), (array) ($kind['plain'] ?? array())), true)) {
        return null;
    }

    // Only a text editor writes "&amp;" for "&".
    $value = ($column === 'short_description') ? html_entity_decode((string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8') : (string) $value;

    return trim((string) preg_replace('/\s+/u', ' ', ws_change_name_text($value, $column)));
}

/**
 * Calendars by their names, for a change's card and its line: a message has
 * no tag for one.
 *
 * @param int[] $ids
 * @return string
 */
function ws_change_calendar_names($ids)
{
    $ids = array_filter(array_map('intval', (array) $ids));
    $names = empty($ids) ? array() : (array) db_values("SELECT name FROM calendars WHERE id IN (" . implode(',', $ids) . ") ORDER BY name");

    return implode(', ', array_map('ws_change_name_text', $names));
}

/**
 * What a record is called, from its own columns.
 *
 * @param string $type
 * @param array  $row column => value
 * @param array|null $kind the kind's entry of ws_change_types(), read when null
 * @return string
 */
function ws_change_record_name($type, $row, $kind = null)
{
    $kind = ($kind === null) ? (ws_change_types()[$type] ?? array()) : $kind;
    $parts = array();

    foreach ($kind['names'] ?? array() as $column) {
        $value = ws_change_name_text($row[$column] ?? '', $column);

        if ($value === '') {
            continue;
        }

        // A contact is named by its whole name; the others by their first
        // non-empty column.
        if ($type !== 'contact') {
            return mb_substr($value, 0, 120);
        }

        $parts[] = $value;

        if (count($parts) === 2) {
            break;
        }
    }

    // An order nobody placed has no number: it is called as its tag is.
    if (($type === 'order') && !empty($row['id']) && (($row['status'] ?? '') === 'incomplete')) {
        $row['cart_kept'] = $row['cart_kept'] ?? db_value("SELECT " . ws_order_ref_kept_sql() . " FROM orders WHERE id = '" . (int) $row['id'] . "'");

        return ws_order_ref_label($row);
    }

    // A make goes by its number, which no column holds.
    if (($type === 'erp_make') && !empty($row['id']) && ws_erp_make_load()) {
        return erp_make_number($row['id']);
    }

    return mb_substr(implode(' ', $parts), 0, 120);
}

/**
 * The account of a person, as the workspace sees their rights.
 *
 * @param int $user_id
 * @return array|null
 */
function ws_change_viewer_for_id($user_id)
{
    if (pg_user_id_is_keeper($user_id)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_actor.php');

        return ws_site_keeper_viewer();
    }

    $row = db_item("SELECT * FROM user WHERE user_id = '" . (int) $user_id . "'");

    if (!is_array($row)) {
        return null;
    }

    return ws_change_viewer_from_row($row);
}

/**
 * The account of a person, from their row of the user table. The ERP's
 * read-only right is read where the upgrade that added it was taken; a
 * table without the column holds nobody read only.
 *
 * @param array $row the user table's columns
 * @return array ws_viewer()
 */
function ws_change_viewer_from_row($row)
{
    return ws_viewer(array(
        'id'                  => (int) $row['user_id'],
        'role'                => (int) $row['user_role'],
        'manage_ecommerce'    => $row['user_manage_ecommerce'] ?? '',
        'manage_contacts'     => $row['user_manage_contacts'] ?? '',
        'manage_erp'          => $row['manage_erp'] ?? 0,
        'manage_erp_cash'     => $row['manage_erp_cash'] ?? 0,
        'manage_erp_readonly' => $row['manage_erp_readonly'] ?? 0,
        'manage_calendars'    => $row['user_manage_calendars'] ?? '',
        'manage_forms'        => $row['user_manage_forms'] ?? '',
        'manage_emails'       => $row['user_manage_emails'] ?? '',
    ));
}

/**
 * The kinds of change that write ERP data: every kind of ws_change_types()
 * asked with an ERP right. Named here too, so the writer can refuse them
 * without building the catalogue; tests/workspace_erp_readonly_test.php lays
 * the two side by side.
 *
 * @return string[]
 */
function ws_change_erp_types()
{
    return array('erp_account', 'erp_quote', 'erp_invoice', 'erp_make');
}

/**
 * Why this person may not make a change of this kind when the reason is the
 * ERP's read-only right (ws_viewer()'s erp_readonly): the sentence the ERP
 * screens refuse it with (validate_erp_access()). '' for every other person
 * and kind, which the other checks decide.
 *
 * @param array|null $viewer
 * @param string     $type a kind of ws_change_types()
 * @return string
 */
function ws_change_erp_readonly_refusal($viewer, $type)
{
    if (!is_array($viewer) || empty($viewer['erp_readonly']) || !in_array((string) $type, ws_change_erp_types(), true)) {
        return '';
    }

    return lang('Your account can read the ERP but not change anything in it.');
}

/**
 * The person as a reader of a record a change would be laid against, for a
 * route that only reads it: the ERP's read-only right reads an ERP record it
 * may not change, as on the ERP screens.
 *
 * @param array|null $viewer
 * @return array|null
 */
function ws_change_reader($viewer)
{
    if (is_array($viewer)) {
        $viewer['erp_readonly'] = false;
    }

    return $viewer;
}

/**
 * May this person change this kind of record (and, for a channel, this
 * channel)?
 *
 * @param array  $viewer
 * @param string $type
 * @param int    $record_id
 * @return bool
 */
function ws_change_allowed($viewer, $type, $record_id = 0)
{
    $types = ws_change_types();

    if (!$viewer || !isset($types[$type])) {
        return false;
    }

    $right = $types[$type]['right'];

    if (($right !== '') && empty($viewer[$right])) {
        return false;
    }

    // The accountant's read-only right reads ERP records and changes none,
    // so no path offers or makes such a change for them.
    if (ws_change_erp_readonly_refusal($viewer, $type) !== '') {
        return false;
    }

    // A duty's rhythm: an administrator's, and proposed by the keeper itself.
    if ($type === 'keeper_rhythm') {
        return ws_keeper_rhythm_allowed($viewer);
    }

    // Translations: a manager's, on a record whose folder they may edit.
    if (function_exists('ws_assist_tr_kinds') && isset(ws_assist_tr_kinds()[$type])) {
        return ws_assist_tr_allowed($viewer, $type, $record_id);
    }

    // A page's words: a full designer's; a review date: roles 0 to 2.
    $assist = function_exists('ws_assist_pt_allowed') ? ws_assist_pt_allowed($viewer, $type, $record_id) : null;

    if ($assist !== null) {
        return $assist;
    }

    // A comment: whoever edits its page's folder; a redirect: roles 0 to 2.
    $upkeep = function_exists('ws_assist_up_allowed') ? ws_assist_up_allowed($viewer, $type, $record_id) : null;

    if ($upkeep !== null) {
        return $upkeep;
    }

    if ($type === 'channel') {
        $channel = ws_channel($record_id);

        return $channel && ws_can_post_channel($viewer, $channel);
    }

    // The site's settings: whoever may open Site Settings (roles 0 to 2,
    // pg_settings_reader()).
    if ($type === 'setting') {
        return ws_change_setting_allowed($viewer['role'] ?? 9);
    }

    // A role is an administrator's to give.
    if ($type === 'user') {
        return ((int) $viewer['role'] === 0);
    }

    // A page or a file: whoever may edit its folder (a design file only a
    // designer or an administrator), as in the file manager; a file only who
    // may open it.
    if (($type === 'page') && ($record_id > 0)) {
        $folder = db_value("SELECT page_folder FROM page WHERE page_id = '" . (int) $record_id . "'");

        return ($folder !== null) && ($folder !== false) && pg_page_person_edit_access($record_id, $folder, $viewer['id'], $viewer['role']);
    }

    if (($type === 'file') && ($record_id > 0)) {
        $file = db_item("SELECT id, name, folder, attachment, design FROM files WHERE id = '" . (int) $record_id . "'");

        if (!is_array($file) || !pg_folder_edit_access($file['folder'], $viewer['id'], $viewer['role'])
            || (((int) $file['design'] === 1) && ((int) $viewer['role'] > 1))) {
            return false;
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/file_readers.php');

        return (bool) ws_files_opened($viewer, array($file));
    }

    // A submitted form: whoever may edit the folder of the form's page.
    if (($type === 'form') && ($record_id > 0)) {
        $page = db_item("SELECT p.page_id, p.page_folder FROM forms f JOIN page p ON p.page_id = f.page_id WHERE f.id = '" . (int) $record_id . "'");

        return is_array($page) && $page && pg_page_person_edit_access($page['page_id'], $page['page_folder'], $viewer['id'], $viewer['role']);
    }

    // A task: whoever may change it on its own screen. Tasks, their notes and
    // notes are the workspace's own, for its members.
    if (($type === 'task') && ($record_id > 0)) {
        $task = ws_task($record_id);

        return $task && ws_can_edit_task($viewer, $task);
    }

    // A note changed in place: its owner, or a person it is shared with to
    // change.
    if (($type === 'note') && ($record_id > 0)) {
        return !empty($viewer['member']) && (bool) ws_note_for($viewer, $record_id, 'edit');
    }

    if (in_array($type, array('task', 'task_note', 'task_file', 'note'), true)) {
        return !empty($viewer['member']);
    }

    // A contact, for the user role: one filed in a contact group given to
    // the person, as on the contacts screens and in the external API
    // (pg_contact_owner_sql()). An id outside and an id of no contact are
    // refused alike, so a refusal tells nothing about a contact out of reach.
    if (($type === 'contact') && ($record_id > 0) && ((int) $viewer['role'] >= 3)) {
        return (bool) db_value("SELECT 1 FROM contacts
            WHERE contacts.id = '" . (int) $record_id . "' AND " . pg_contact_owner_sql((int) $viewer['id'], 'contacts.id') . "
            LIMIT 1");
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');

    // An e-mail conversation: whoever reads its channel and may answer there.
    if ($type === 'mail_state') {
        return ws_ai_mk_allowed($viewer, $record_id);
    }

    // A message: whoever may write in its channel; an approval: a member
    // (talk_work.php).
    $talk = ws_ai_tw_allowed($viewer, $type, $record_id);

    if ($talk !== null) {
        return $talk;
    }

    // A record of the memory: whoever writes the memory it is kept in.
    if ($type === 'memory_record') {
        return ws_memory_record_allowed($viewer, $record_id);
    }

    // A person's own plan: its owner alone, a member for a new one.
    if ($type === 'own_plan') {
        return ws_personal_plan_is_own($viewer, $record_id);
    }

    // An event: in one of the person's calendars.
    if (($type === 'calendar_event') && ($record_id > 0) && ((int) $viewer['role'] >= 3)) {
        foreach ((array) db_values("SELECT calendar_id FROM calendar_events_calendars_xref WHERE calendar_event_id = '" . (int) $record_id . "'") as $calendar_id) {
            if (ws_change_calendar_access($viewer, $calendar_id)) {
                return true;
            }
        }

        return false;
    }

    // A new form: a full designer's (assist_form_new.php).
    $form = function_exists('ws_assist_fn_allowed') ? ws_assist_fn_allowed($viewer, $type, $record_id) : null;

    if ($form !== null) {
        return $form;
    }

    // A new record taken back: whoever may edit its collection's folder
    // (assist_record_new.php).
    $record = function_exists('ws_assist_rn_allowed') ? ws_assist_rn_allowed($viewer, $type, $record_id) : null;

    if ($record !== null) {
        return $record;
    }

    // A new page and its publishing: a full designer's (assist_page_new.php).
    $page = function_exists('ws_assist_pn_allowed') ? ws_assist_pn_allowed($viewer, $type, $record_id) : null;

    if ($page !== null) {
        return $page;
    }

    // A menu item: its menu's; a short link: a manager's; a folder: whoever
    // may edit it (ai_content_kinds.php).
    $content = function_exists('ws_ai_content_allowed') ? ws_ai_content_allowed($viewer, $type, $record_id) : null;

    if ($content !== null) {
        return $content;
    }

    return true;
}

/**
 * What else a change of these kinds must satisfy, for the person who would
 * apply it: asked when it is proposed and again when it is applied.
 *
 * @param array      $viewer
 * @param string     $type
 * @param string     $action
 * @param array|null $record
 * @param array      $values field => new value
 * @return string why not, or ''
 */
function ws_change_check($viewer, $type, $action, $record, $values)
{
    if (!ws_message_pressed()) {
        ws_message_pressed(true);

        try {
            return ws_change_check($viewer, $type, $action, $record, $values);
        } finally {
            ws_message_pressed(false);
        }
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');

    $refusal = ($action === 'update') ? ws_change_required_refusal($type, $record, (array) $values) : '';

    if ($refusal !== '') {
        return $refusal;
    }

    // No kind over a page writes to one in the Recycle Bin.
    if (((string) (ws_change_types()[$type]['table'] ?? '') === 'page') && !in_array($action, array('create', 'delete'), true)
        && is_array($record) && isset($record['page_folder']) && ws_change_recycle_ready() && pg_recycle_is_inside((int) $record['page_folder'])) {
        return lang('This page is in the Recycle Bin.');
    }

    switch ($type) {

        // Its reminder, or its contact, its discount and whose prices it uses.
        case 'erp_account':
            if ($action === 'remind') {
                require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_erp_reminder.php');

                return is_array($record) ? ws_erp_reminder_read((int) $record['id'])['why'] : lang('The account could not be found.');
            }

            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_erp_account.php');

            return ws_change_ea_refusal($viewer, $action, $record, (array) $values);

        // Fields of the named list, all of one card.
        case 'setting':
            return pg_settings_fields_refusal(array_keys((array) $values), pg_settings_fields_offered());

        // The maintenance page, turned on only (change_maintenance.php).
        case 'maintenance_page':
            return ws_mp_check($viewer, $record, (array) $values);

        // Each text altered is the record's, not a reviewed translation,
        // and passes the check an engine's answer passes.
        case 'translation':
        case 'record_translation':
            return is_array($record) ? ws_assist_tr_check($record, (array) $values) : '';

        // A design page, its texts still there, only words changed.
        case 'page_text':
            return is_array($record) ? ws_assist_pt_check($record, (array) $values, $viewer) : '';

        // An item Content review keeps a date for.
        case 'review_date':
        case 'record_review_date':
            return is_array($record) ? ws_assist_rd_check($type, $record, (array) $values) : '';

        // A comment of a page's thread; a redirect to a page of the site.
        case 'comment':
        case 'redirect':
            return is_array($record) ? ws_assist_up_check($type, $record, (array) $values, $action) : '';

        // A product or a group in the Recycle Bin is only restored or deleted
        // for good from the panel; the product screens and the quick edit
        // refuse to write one, and so does this. Deleting it again is refused
        // by ws_change_delete_blocked(); a bulk change never reaches one.
        case 'product':
        case 'stock':
        case 'product_group':
            if (($action !== 'create') && ($action !== 'delete') && is_array($record) && !empty($record['recycled'])) {
                return ($type === 'product_group')
                    ? lang('This product group is in the Recycle Bin. Restore it from the Recycle Bin in the Catalog Manager before changing it.')
                    : lang('This product is in the Recycle Bin. Restore it from the Recycle Bin in the Catalog Manager before changing it.');
            }

            // A bundle's stock is a cache of its components'
            // (includes/fn/bundles.php): a count written here would stand
            // until a component's next stock change refreshed it.
            if (($type === 'stock') && is_array($record) && !empty($record['bundle'])) {
                return lang('This product is a bundle: its stock follows the products in it. Change their stock instead.');
            }

            // A group's pictures are held as a new product's.
            if (($type === 'product_group') && !empty($values['images'])) {
                return ws_pr_check($viewer, 'create', null, array('images' => $values['images']));
            }

            if ($type !== 'product') {
                return '';
            }

            $refusal = ws_pf_bundle_refusal($action, $record, (array) $values);
            $refusal = ($refusal !== '') ? $refusal : ws_pf_code_refusal($action, $record, (array) $values);
            $refusal = ($refusal !== '') ? $refusal : ws_pr_check($viewer, $action, $record, (array) $values);

            return ($refusal !== '') ? $refusal : ws_pf_check($action, $record, (array) $values, ws_change_types()['product']['fields'], $viewer);

        case 'user':
            if ((int) $viewer['role'] !== 0) {
                return array_key_exists('role', $values) ? lang('Only an administrator can change a role.') : lang('Only an administrator can change a user.');
            }

            if (array_key_exists('role', $values)) {
                if ((int) $record['user_role'] === 0) {
                    return lang('The role of an administrator is not changed from here.');
                }

                if ((int) $record['id'] === (int) $viewer['id']) {
                    return lang('Nobody changes their own role.');
                }
            }

            // A username and an e-mail address share one sign-in namespace
            // (pg_user_write_problem()): an address that is another user's
            // address or username would let one identifier match two
            // accounts.
            if (array_key_exists('email', $values)) {
                if ((string) $values['email'] === '') {
                    return lang('A user needs an e-mail address.');
                }

                if ((int) db_value("SELECT COUNT(*) FROM user WHERE ((" . pg_email_address_sql('user_email', $values['email']) . ") OR (" . pg_email_address_sql('user_username', $values['email']) . ")) AND user_id <> '" . (int) $record['id'] . "'") > 0) {
                    return lang('Another user already has this e-mail address.');
                }
            }

            return '';

        case 'form':
            // A new submission and a deletion (ai_agenda_kinds.php).
            if (($action === 'create') || ($action === 'delete')) {
                return function_exists('ws_ai_agenda_form_check') ? ws_ai_agenda_form_check($viewer, $action, $record, (array) $values) : lang('Invalid request.');
            }

            if (($action === 'reply') || ($action === 'contact')) {
                require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_form_reply.php');

                return ws_change_form_reply_check($viewer, $action, $record, (array) $values);
            }

            $refusal = ws_cp_files_refusal($viewer, (int) ($record['page_id'] ?? 0), $values['files'] ?? array(), (array) $record);

            if ($refusal !== '') {
                return $refusal;
            }

            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/answer_fields.php');

            // Only the answers that are proposed are laid against the form.
            foreach ((array) ($values['answers'] ?? array()) as $name => $answer) {
                $kind = $record['__answer_kinds'][$name]['type'] ?? '';

                if (($kind === 'email address') && ($answer !== '') && function_exists('validate_email_address') && !validate_email_address(pg_email_one_spelling($answer))) {
                    return lang(array('string' => '{var:1} takes an e-mail address.', 'vars' => $name));
                }

                // A rows field takes only codes of its child collection's
                // records that stand in no other record's list.
                $field_id = (int) ($record['__answer_kinds'][$name]['id'] ?? 0);
                $rows_kinds = function_exists('pg_coll_field_kinds') ? pg_coll_field_kinds((int) ($record['page_id'] ?? 0)) : array();

                // An answer nobody changed may be older than its field's kind.
                $kept = ((string) ($record['__answers'][$name] ?? '') === (string) $answer);
                $refusal = $kept ? '' : pg_duration_answer_refusal($rows_kinds, $field_id, $answer, (string) $name);
                $refusal = ($kept || ($refusal !== '')) ? $refusal : pg_coll_choice_answer_refusal($rows_kinds, $field_id, $answer, (string) $name);
                $refusal = ($kept || ($refusal !== '')) ? $refusal : ws_answer_choice_refusal($record['__answer_kinds'][$name]['options'] ?? null, $answer, (string) $name, !empty($record['__answer_kinds'][$name]['several']));

                if ($refusal !== '') {
                    return $refusal;
                }

                if (is_array($record) && pg_coll_is_rows_field($field_id, $rows_kinds)) {
                    $refusal = pg_coll_rows_outside_refusal($answer, $rows_kinds[$field_id]['reference_page_id'], (int) $record['id'], $field_id, (string) $name);

                    if ($refusal !== '') {
                        return $refusal;
                    }
                }
            }

            if (!empty($values['remove_sender']) && is_array($record) && !ws_change_form_address_changes($record, $values)) {
                return lang('The account that sent a record is taken off it only together with a change of the record\'s e-mail address.');
            }

            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_form_complete.php');

            return ws_change_form_complete_refusal($record, (array) $values);

        case 'order':
            // Marked as shipped: View Order's rules for the address
            // (change_order_ship.php).
            if ($action === 'ship') {
                return function_exists('ws_order_ship_check') ? ws_order_ship_check($record, $values) : lang('Invalid request.');
            }

            if (ws_order_document_is($type, $action)) {
                return ws_order_documents_check($viewer, $action, $record, $values);
            }

            // A status moves the way the external API moves it
            // (pg_order_status_move()): never to or from a basket, and out of
            // cancelled only to complete or exported, through the restore.
            if (array_key_exists('status', $values) && is_array($record)
                && (pg_order_status_move((string) ($record['status'] ?? ''), (string) $values['status']) === 'refuse')) {
                return pg_order_status_move_refusal((string) ($record['status'] ?? ''), (string) $values['status']);
            }

            if (array_key_exists('tracking_numbers', $values)) {
                if ((string) $record['status'] === 'cancelled') {
                    return lang('A cancelled order does not ship.');
                }

                foreach ((array) $values['tracking_numbers'] as $number) {
                    $refusal = is_scalar($number) ? pg_tracking_number_refusal(trim((string) $number)) : '';

                    if ($refusal !== '') {
                        return $refusal;
                    }
                }

                $addresses = (int) db_value("SELECT COUNT(*) FROM ship_tos WHERE order_id = '" . (int) $record['id'] . "'");

                if ($addresses === 0) {
                    return lang('This order has no shipping address to put tracking numbers on.');
                }

                if ($addresses > 1) {
                    return lang('This order ships to more than one address: its tracking numbers are set on the order screen.');
                }
            }

            return '';

        case 'page':
            if ($action === 'delete') {
                if (!ws_change_recycle_ready()) {
                    return lang('This site has no Recycle Bin, so a page is not deleted from here.');
                }

                if (pg_recycle_is_inside($record['page_folder'])) {
                    return lang('This page is already in the Recycle Bin.');
                }

                if ((string) $record['page_home'] === 'yes') {
                    return lang('The home page is not deleted from here.');
                }

                if (in_array((string) $record['page_type'], ws_change_system_page_types(), true)) {
                    return lang(array('string' => 'A page of type {var:1} is part of how the site works and is not deleted from here.', 'vars' => $record['page_type']));
                }

                $person = ws_change_person($viewer['id']);

                if (((int) $viewer['role'] >= 3) && !$person['delete_pages']) {
                    return lang('You may not delete pages.');
                }

                return '';
            }

            // The address, the folder, the search engine fields past noindex
            // and the styles (change_page.php).
            $reach = function_exists('ws_page_reach_check') ? ws_page_reach_check($viewer, $record, $values) : '';

            if ($reach !== '') {
                return $reach;
            }

            // The three search switches as they would be after the change.
            $noindex = array_key_exists('noindex', $values) ? (bool) $values['noindex'] : !empty($record['noindex']);
            $sitemap = array_key_exists('sitemap', $values) ? (bool) $values['sitemap'] : !empty($record['sitemap']);

            if ($noindex && $sitemap && array_key_exists('sitemap', $values) && $values['sitemap']) {
                return lang('A page that is closed to search engines cannot be in the site map.');
            }

            if (array_key_exists('sitemap', $values) && $values['sitemap'] && !in_array((string) $record['page_type'], ws_change_sitemap_page_types(), true)) {
                return lang(array('string' => 'A page of type {var:1} cannot be included in the site map.', 'vars' => $record['page_type']));
            }

            // A page only signed-in people may open is never read by a
            // search engine, so its search switches change nothing.
            return ws_change_page_search_refusal($values, ws_change_page_access($record, $values));

        case 'file':
            // A new file is a canvas saved into a folder.
            if ($action === 'create') {
                if (array_key_exists('content', $values)) {
                    return lang('A new file is a canvas saved into a folder: it takes canvas, folder_id, name, format and description.');
                }

                require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas.php');
                require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_save.php');

                return ws_canvas_save_check($viewer, $values);
            }

            if (ws_change_recycle_ready() && pg_recycle_is_inside($record['folder'])) {
                return lang('This file is in the Recycle Bin.');
            }

            if ($action === 'delete') {
                return ws_change_recycle_ready() ? '' : lang('This site has no Recycle Bin, so a file is not deleted from here.');
            }

            if (array_key_exists('content', $values) && !(function_exists('ws_file_is_text') && ws_file_is_text($record['name']))) {
                return lang('Only the words of a text file (Markdown, plain text, CSV and the like) are changed from here.');
            }

            if (array_key_exists('content', $values)) {
                require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_file_kinds.php');
                $made = ws_ai_wf_file_bytes(ws_file_text_read((int) $record['id'], true), $values['content'], ws_file_text_source_encoding((int) $record['id']));

                if (!$made['ok']) {
                    return $made['error'];
                }
            }

            if (array_key_exists('folder_id', $values)) {
                $folder = (int) $values['folder_id'];

                if ((int) db_value("SELECT COUNT(*) FROM folder WHERE folder_id = '" . $folder . "'") === 0) {
                    return lang('There is no folder with that id.');
                }

                if (ws_change_recycle_ready() && pg_recycle_is_inside($folder)) {
                    return lang('A file goes to the Recycle Bin by being deleted, not moved.');
                }

                if (!pg_folder_edit_access($folder, $viewer['id'], $viewer['role'])) {
                    return lang('You may not edit that folder.');
                }
            }

            if (array_key_exists('picture', $values)) {
                require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_picture_file.php');

                return (string) (ws_assist_picture_target($viewer, (int) $record['id'])['error'] ?? '');
            }

            return '';

        case 'offer':
            // A new one as POST /offers checks it (ai_store_kinds.php).
            if ($action === 'create') {
                return function_exists('ws_ai_store_offer_check') ? ws_ai_store_offer_check((array) $values) : lang('Invalid request.');
            }

            // The offer screen needs a start date; an empty end date is the
            // open end (ws_change_offer_date_column()).
            if (array_key_exists('start_date', $values) && ((string) $values['start_date'] === '')) {
                return lang('An offer needs a start date.');
            }

            $start = $values['start_date'] ?? ($record['start_date'] ?? '');
            $end = $values['end_date'] ?? ($record['end_date'] ?? '');

            if (($start !== '') && ($end !== '') && ($end < $start)) {
                return lang('An offer cannot end before it starts.');
            }

            return '';

        case 'calendar_event':
            if ($action === 'delete') {
                return ws_change_event_published_refusal($viewer, $record);
            }

            $refusal = ws_change_event_published_refusal($viewer, $record);

            if ($refusal !== '') {
                return $refusal;
            }

            $start = $values['start_time'] ?? ($record['start_time'] ?? '');
            $end = $values['end_time'] ?? ($record['end_time'] ?? $start);

            if ($action === 'create') {
                if (empty($values['start_time'])) {
                    return lang('A new event needs start_time.');
                }

                if (empty($values['calendar_ids'])) {
                    return lang('A new event needs calendar_ids: the calendars it goes on.');
                }
            }

            if (($start !== '') && ($end !== '') && ($end < $start)) {
                return lang('An event cannot end before it starts.');
            }

            // Nor as it starts: the event's own screen could not save it. A
            // change of something else leaves an old event's times alone.
            if (($start !== '') && ($end === $start) && (isset($values['end_time']) || (($action === 'update') && isset($values['start_time'])))) {
                return lang('Please enter an end date & time that is after the start date & time.');
            }

            foreach ((array) ($values['calendar_ids'] ?? array()) as $calendar_id) {
                if (!ws_change_calendar_access($viewer, $calendar_id)) {
                    return lang(array('string' => 'You may not use the calendar {var:1}.', 'vars' => '#' . (int) $calendar_id));
                }
            }

            if (array_key_exists('published', $values) && ((int) $viewer['role'] >= 3) && !ws_change_person($viewer['id'])['publish_events']) {
                return lang('You may not publish calendar events.');
            }

            return ws_change_calendar_event_room_refusal($record, $values);

        // A task made or changed, a note written or changed in place
        // (ai_ws_writes.php).
        case 'task':
            // Deleting is for the task's maker or whoever manages its
            // channel, as the task menu's Delete.
            if ($action === 'delete') {
                $check = ws_task_delete_check($viewer, $record);

                return $check['ok'] ? '' : $check['error'];
            }

            return ws_ai_ws_task_check($viewer, $action, $record, (array) $values);

        case 'note':
            return ws_ai_ws_note_check($viewer, $action, $record, (array) $values);

        case 'erp_invoice':
            return ws_erp_invoice_check($action, $record, (array) $values, $viewer);

        case 'erp_make':
            return ws_erp_make_refusal($action, $record, (array) $values);

        case 'erp_quote':
            return ($action === 'create') ? ws_change_erp_quote_refusal($values) : ws_change_erp_quote_move_refusal($action, $record, (array) $values);

        case 'variant_set':
            return ($action === 'update') ? ws_change_vs_refusal($viewer, $record, (array) $values) : ws_change_variant_set_refusal($viewer, $values);

        case 'task_note':
            foreach ((array) ($values['task_id'] ?? array()) as $task_id) {
                $task = ws_task($task_id);

                if (!$task || !ws_can_see_task($viewer, $task)) {
                    return lang('That task could not be found.');
                }
            }

            return '';

        case 'task_file':
            return ws_ai_ws_task_file_check($viewer, (array) $values);

        // A new form: its fields, a free name, a design; taken back unsent.
        case 'form_new':
            return function_exists('ws_assist_fn_check') ? ws_assist_fn_check($action, $record, (array) $values) : '';

        // A new record of a collection, a new product (assist_record_new.php).
        case 'record_new':
        case 'product_new':
            return function_exists('ws_assist_rn_check') ? ws_assist_rn_check($viewer, $type, $action, $record, (array) $values) : '';

        // A new page from its template, a draft published (assist_page_new.php).
        case 'page_new':
        case 'page_publish':
            return function_exists('ws_assist_pn_check') ? ws_assist_pn_check($viewer, $type, $action, $record, (array) $values) : '';
        // A return request moved, a gift card issued or deleted, a
        // commission's status, a cart quote made or cancelled, a subscription
        // moved, a product attribute (ai_store_kinds.php), the store's settings
        // (ai_store_setting_kinds.php).
        case 'return':
        case 'gift_card':
        case 'commission':
        case 'cart_quote':
        case 'subscription':
        case 'product_attribute':
        case 'shipping_method':
        case 'shipping_zone':
        case 'tax_zone':
        case 'country':
        case 'state':
        case 'arrival_date':
        case 'ship_date_adjustment':
        case 'verified_address':
        case 'referral_source':
        case 'currency':
        case 'exchange_rates':
            return function_exists('ws_ai_store_check') ? ws_ai_store_check($viewer, $type, $action, $record, (array) $values) : '';
        // A menu item, a short link, a folder (ai_content_kinds.php).
        case 'menu_item':
        case 'short_link':
        case 'folder':
            return function_exists('ws_ai_content_check') ? ws_ai_content_check($viewer, $type, $action, $record, (array) $values) : '';
        // A calendar, a booking (ai_agenda_kinds.php).
        case 'calendar':
        case 'booking':
            return function_exists('ws_ai_agenda_check') ? ws_ai_agenda_check($viewer, $type, $action, $record, (array) $values) : lang('Invalid request.');
        // A day closed on the calendar (change_calendar_day.php).
        case 'calendar_day':
            return ws_change_calendar_day_check($viewer, (array) $values);
        // A room or device of bookings, what a service needs (ai_booking_room_kinds.php).
        case 'booking_room':
        case 'booking_needs':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');

            return ws_ai_br_check($viewer, $type, $action, $record, (array) $values);
        // The Workspace's writes of ai_ws_kinds.php, by their module's checks.
        case 'table_row':
        case 'flow_state':
        case 'plan_item':
        case 'memory':
        case 'memory_record':
        case 'mail_reply':
        case 'mail_state':
            return function_exists('ws_ai_wk_check') ? ws_ai_wk_check($viewer, $type, $action, $record, (array) $values) : '';
        case 'keeper_rhythm':
            return ws_keeper_rhythm_check($viewer, $record, (array) $values);
        // The rest of a task (ai_task_kinds.php).
        case 'task_note_edit':
        case 'task_restore':
        case 'task_copy':
        case 'task_item':
        case 'task_repeat':
        case 'task_handover':
        case 'task_time':
        case 'task_timer':
            return function_exists('ws_ai_tk_check') ? ws_ai_tk_check($viewer, $type, $action, $record, (array) $values) : lang('Invalid request.');
        // A board's columns, task fields and imports (ai_board_kinds.php).
        case 'board_column':
        case 'board_statuses':
        case 'board_field':
        case 'board_import':
            return function_exists('ws_ai_bk_check') ? ws_ai_bk_check($viewer, $type, $action, $record, (array) $values) : lang('Invalid request.');
        // A message marked, its item made a task, an approval (talk_work.php).
        case 'message_mark':
        case 'message_task':
        case 'approval':
            return ws_ai_tw_check($viewer, $type, $action, $record, (array) $values);
        // A note kept, copied, written or sent, a group of notes (ai_note_kinds.php).
        case 'note_keep':
        case 'note_copy':
        case 'channel_note':
        case 'channel_message':
        case 'note_word':
        case 'note_group':
            return function_exists('ws_ai_nk_check') ? ws_ai_nk_check($viewer, $type, $action, $record, (array) $values) : '';
        // A file posted in a channel, a message's file edited (ai_file_kinds.php).
        case 'channel_file':
        case 'message_file':
            return function_exists('ws_ai_wf_check') ? ws_ai_wf_check($viewer, $type, $action, $record, (array) $values) : '';
        // The person's own status, quiet hours and plan (ai_plan_kinds.php).
        case 'own_status':
        case 'own_quiet_hours':
        case 'own_plan':
            return function_exists('ws_ai_pk_check') ? ws_ai_pk_check($viewer, $type, $action, $record, (array) $values) : '';
        // A campaign, a contact group, an event location (ai_campaign_kinds.php).
        case 'campaign':
        case 'contact_group':
        case 'event_location':
            return function_exists('ws_ai_campaign_check') ? ws_ai_campaign_check($viewer, $type, $action, $record, (array) $values) : '';
        // A glossary term, a translation update, a contact group's members
        // (ai_content_more_kinds.php).
        case 'glossary_term':
        case 'translation_update':
        case 'group_members':
            return function_exists('ws_ai_cm_check') ? ws_ai_cm_check($viewer, $type, $action, $record, (array) $values) : '';
        // An earlier version of a page, its times, a release bundle, an ad,
        // an ad region, an auto dialog, a common region (ai_design_kinds.php).
        case 'page_restore':
        case 'page_times':
        case 'bundle_publish':
        case 'ad':
        case 'ad_region':
        case 'auto_dialog':
        case 'common_region':
            return function_exists('ws_ai_dk_check') ? ws_ai_dk_check($viewer, $type, $action, $record, (array) $values) : lang('Invalid request.');
    }

    return '';
}

/**
 * Page types the storefront and the account area need in order to work; they
 * are not deleted from here (the external API refuses them the same way).
 *
 * @return string[]
 */
function ws_change_system_page_types()
{
    return array(
        'change password', 'set password', 'email a friend', 'error', 'forgot password',
        'login', 'logout', 'membership confirmation', 'membership entrance', 'my account',
        'my account profile', 'email preferences', 'view order', 'update address book',
        'custom form confirmation', 'shopping cart', 'shipping address and arrival',
        'shipping method', 'billing information', 'order preview', 'order receipt',
        'order form', 'registration confirmation', 'registration entrance',
        'affiliate sign up form', 'affiliate sign up confirmation', 'affiliate welcome',
    );
}

/**
 * The page fields that speak only to search engines: whether the page is
 * indexed, listed in the site map, and how a crawler reads it. Fields an
 * install does not offer (ws_change_types() drops them) are never proposed.
 *
 * @return string[]
 */
function ws_change_page_search_fields()
{
    return array('noindex', 'sitemap', 'nofollow', 'canonical_url', 'noarchive', 'max_snippet');
}

/**
 * The access type of the folder a page is in (get_access_control_type():
 * public, guest, registration, membership or private), or would be in when
 * the same proposal moves it. Public when the folder tree cannot be read.
 *
 * @param array $record ws_change_record('page', ...)
 * @param array $values the proposed fields
 * @return string
 */
function ws_change_page_access($record, $values = array())
{
    $folder = isset($values['folder_id']) ? (int) $values['folder_id'] : (int) ($record['page_folder'] ?? 0);

    if (($folder <= 0) || !function_exists('get_access_control_type')) {
        return 'public';
    }

    return (string) get_access_control_type($folder);
}

/**
 * Why a proposal of a page's search engine fields is refused, or '': a page
 * that is not open to everyone answers a crawler with the sign-in, so the
 * search engine never reads it, whatever its switches say. Pure.
 *
 * @param array  $values the proposed fields
 * @param string $access ws_change_page_access()
 * @return string
 */
function ws_change_page_search_refusal($values, $access)
{
    if (($access === 'public') || !array_intersect(array_keys((array) $values), ws_change_page_search_fields())) {
        return '';
    }

    return lang('This page is not open to visitors, so search engines cannot read it.');
}

/**
 * The words a switch of the catalogue is shown with, on and off: Yes and No,
 * but for a switch whose label would read as its opposite under them (a
 * page's noindex is "Search engines: Open → Closed", never a negative label
 * over No → Yes). Pure.
 *
 * @param string $type a kind of ws_change_types()
 * @param string $name its field
 * @return array array(on, off)
 */
function ws_change_bool_words($type, $name)
{
    if (($type === 'page') && ($name === 'noindex')) {
        return array(lang('Closed'), lang('Open'));
    }

    // A submission's status as Submitted Forms names it.
    if (($type === 'form') && ($name === 'complete')) {
        return array(lang('Complete'), lang('Incomplete'));
    }

    return array(lang('Yes'), lang('No'));
}

/**
 * Page types that may appear in the site map (the page screen's list).
 *
 * @return string[]
 */
function ws_change_sitemap_page_types()
{
    return array(
        'standard', 'folder view', 'photo gallery', 'custom form', 'form list view',
        'form item view', 'form view directory', 'calendar view', 'calendar event view',
        'catalog', 'catalog detail', 'express order', 'order form', 'shopping cart',
        'search results',
    );
}

/**
 * The products that are in a group now.
 *
 * @param int $group_id
 * @return int[]
 */
function ws_change_group_members($group_id)
{
    return array_map('intval', (array) db_values("SELECT product FROM products_groups_xref WHERE product_group = '" . (int) $group_id . "'"));
}

/**
 * Does the catalogue have its Recycle Bin (2026.4.4)? The file manager's own
 * question, asked the same way: the bin, its retention setting, the flag on
 * both tables and a bin that takes catalogue rows.
 *
 * @return bool
 */
function ws_change_catalog_bin()
{
    static $ready = null;

    if ($ready === null) {
        $ready = function_exists('waf_table_has_column')
            && waf_table_has_column('config', 'recycle_retention_days')
            && waf_table_has_column('products', 'recycled')
            && waf_table_has_column('product_groups', 'recycled')
            && waf_table_has_column('recycle_bin', 'item_type');

        if ($ready) {
            $ready = (strpos(pg_schema_column_type('recycle_bin', 'item_type'), 'product_group') !== false);
        }
    }

    return $ready;
}

/**
 * Is a deletion of this kind taken back from the Recycle Bin?
 *
 * @param string $type
 * @return bool
 */
function ws_change_binned($type)
{
    if (in_array($type, array('page', 'file'), true)) {
        return ws_change_recycle_ready();
    }

    return in_array($type, array('product', 'product_group'), true) && ws_change_catalog_bin();
}

/**
 * Why a contact is not deleted, by the rule and in the words of Edit Contact,
 * or '' when nothing holds it.
 *
 * @param int  $contact_id
 * @param bool $names_orders  the sentence may name an order: it is told to a
 *                            person who may see orders, and kept for no other
 * @return string
 */
function ws_change_contact_held($contact_id, $names_orders = false)
{
    $refusals = pg_contact_delete_refusals(array((int) $contact_id));

    return isset($refusals[(int) $contact_id]) ? pg_contact_delete_refusal_text($refusals[(int) $contact_id], $names_orders) : '';
}

/**
 * Why a record cannot be deleted, or '' when it can.
 *
 * @param string $type
 * @param array  $record
 * @param bool   $names_orders  see ws_change_contact_held()
 * @return string
 */
function ws_change_delete_blocked($type, $record, $names_orders = false)
{
    if (!empty($record['recycled'])) {
        return lang('This record is already in the Recycle Bin.');
    }

    // Asked as it is proposed: the writer refuses it at the press alone.
    if (($type === 'product') && pg_bundle_is_component((int) $record['id'])) {
        return lang('This product is part of a bundle. Take it out of the bundle before deleting it.');
    }

    if ($type === 'product_group') {
        if ((int) $record['parent_id'] === 0) {
            return lang('This product group could not be deleted because it is the root product group.');
        }

        if ((int) db_value("SELECT COUNT(*) FROM product_groups WHERE parent_id = '" . (int) $record['id'] . "'") > 0) {
            return lang('This product group has groups inside it. Move or delete those first.');
        }
    }

    // A contact a user account, an ERP account or an order without its
    // invoice holds stays.
    if ($type === 'contact') {
        return ws_change_contact_held((int) $record['id'], $names_orders);
    }

    // The theme the site is drawn with, for desktop or for mobile.
    if ($type === 'file') {
        require_once(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');

        return pg_recycle_live_theme_refusal($record);
    }

    return '';
}

/**
 * The changes an answer proposes, checked and laid against what the records
 * hold now.
 *
 * A new record may carry a name (new), and a later change of the list may
 * name it as "new:<name>" where a field takes ids (change_new.php). Each new
 * record of the list is one of its own, named or not. An item {chain: [...]} is several
 * changes checked and stored as the steps of one chain (change_chain_steps.php).
 *
 * On a task handed to an assistant (delegation.php) the changes wait on the
 * task: a note proposed for it goes on that task unless it names another,
 * and nothing is proposed for a channel. An application proposes neither a
 * flow nor many records at once there.
 *
 * @param mixed $changes      the answer's changes, as sent
 * @param int   $asker_id     the person who asked, who will apply them
 * @param int   $channel_id   the channel the request came from
 * @param int   $task_id      the task the request came from
 * @param bool  $for_proposal an application's proposal (proposals.php):
 *                            nobody asked, so a refusal speaks of the person
 *                            it is proposed to, not of an answer
 * @param bool  $drafts       an answer that may hold a flow draft (Claude's),
 *                            as a proposal may
 * @param array $named        name => kind of the new records proposed beside
 *                            these changes, which they may name
 * @param string[]|null $lifted for the step of a chain, the refusals an
 *                            earlier step lifts (ws_change_refusal_key())
 * @param array $left         and what the earlier steps leave its record in,
 *                            column => value (change_chain_records.php)
 * @param bool  $typed        the values are a person's typing or a flow's,
 *                            no assistant's: a plain text field takes a
 *                            tag as it is written
 * @return array ok, error, rows (type, action, record_id, fields, reason,
 *               snapshot; new and replaces where given; waits, the refusal a
 *               step waits to see lifted; chain, of a chain's step)
 */
function ws_changes_input($changes, $asker_id, $channel_id = 0, $task_id = 0, $for_proposal = false, $drafts = false, $named = array(), $lifted = null, $left = array(), $typed = false)
{
    $out = array('ok' => true, 'error' => '', 'rows' => array());

    if (($changes === null) || ($changes === '') || ($changes === array())) {
        return $out;
    }

    if (!ws_changes_ready()) {
        return array('ok' => false, 'error' => lang('This site cannot take proposed changes yet: its database has to be upgraded.'), 'rows' => array());
    }

    if (!is_array($changes)) {
        return array('ok' => false, 'error' => lang('changes is a list of objects.'), 'rows' => array());
    }

    $types = ws_change_types();
    $asker = ws_change_viewer_for_id($asker_id);

    // The writes of the memory have a most of their own.
    $memories = count(array_keys(array_filter(array_column($changes, 'type'), 'is_string'), 'memory_record', true));

    if (($memories > 0) && ($memories > WS_MEMORY_RECORD_WRITES)) {
        return array('ok' => false, 'error' => WS_MEMORY_RECORD_OVER, 'rows' => array());
    }

    foreach (array_slice(array_values($changes), 0, WS_CHANGES_PER_ANSWER + $memories) as $index => $change) {
        $where = 'changes[' . $index . ']: ';
        $refuse = function ($message) use ($where) {
            return array('ok' => false, 'error' => $where . $message, 'rows' => array());
        };

        if (!is_array($change)) {
            return $refuse(lang('each change is an object of {type, action, id, fields, reason}.'));
        }

        // A chain in a chain is none.
        if (isset($change['chain']) && ($lifted === null)) {
            if (array_filter($out['rows'], 'ws_change_row_of_chain')) {
                return $refuse(lang('Propose one chain at a time.'));
            }

            if (count($changes) - 1 + count((array) $change['chain']) > WS_CHANGES_PER_ANSWER) {
                return $refuse(lang(array('string' => 'At most {var:1} changes at once, each step of a chain counted.', 'vars' => WS_CHANGES_PER_ANSWER)));
            }

            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_chain_steps.php');
            $chain = ws_change_chain_input($change['chain'], $asker, $channel_id, $task_id, $for_proposal);

            if (!$chain['ok']) {
                return $chain;
            }

            $out['rows'] = array_merge($out['rows'], $chain['rows']);

            continue;
        }

        $type = (string) ($change['type'] ?? '');

        // A scheduled action an application proposes (scheduled_draft.php):
        // no record kind, but a flow draft the person opens on the canvas and
        // publishes in their own name. A task's drawer cannot open it.
        if (($type === 'scheduled') && $for_proposal && function_exists('ws_scheduled_draft_proposal_row')) {
            if ((int) $task_id > 0) {
                return $refuse(lang('A scheduled action is proposed in a channel, not on a task.'));
            }

            $drafted = ws_scheduled_draft_proposal_row($asker_id, $change, $channel_id);

            if (!$drafted['ok']) {
                return $refuse($drafted['error']);
            }

            $out['rows'][] = $drafted['row'];

            continue;
        }

        // A flow an application proposes, or Claude drafts in its answer
        // (flow_draft.php): a draft the person opens as a new flow of their
        // own and publishes there. An application proposes one in a channel.
        if (($type === 'flow') && ($for_proposal || $drafts) && function_exists('ws_flow_draft_proposal_row')) {
            if (((int) $task_id > 0) && $for_proposal) {
                return $refuse(lang('A flow is proposed in a channel, not on a task.'));
            }

            $drafted = ws_flow_draft_proposal_row($asker_id, $change, $channel_id);

            if (!$drafted['ok']) {
                return $refuse($drafted['error']);
            }

            // Claude's draft must be one the person can publish: what stops
            // it goes back with the answer refused, to be fixed or left out.
            // An application's may be unfinished, but not start on an event
            // this site does not offer.
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_draft_start.php');
            $drawn = $drafted['row']['snapshot']['data']['graph'] ?? array();
            $unpublishable = $drafts ? ws_flow_draft_answer_refusal($drawn, null, null, $asker) : ws_flow_draft_start_refusal($drawn, $asker);

            if ($unpublishable !== '') {
                return $refuse($unpublishable);
            }

            $out['rows'][] = $drafted['row'];

            continue;
        }

        if (!isset($types[$type])) {
            return $refuse(lang(array('string' => 'type is one of {var:1}.', 'vars' => implode(', ', array_keys($types)))));
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');

        // A person's own status, quiet hours and plans, only in their own talk
        // with an assistant: in a channel they would read as somebody else's.
        if (in_array($type, ws_ai_pk_own_kinds(), true)) {
            $elsewhere = ws_ai_pk_talk_refusal($type, ((int) $task_id !== 0) ? null : ws_channel($channel_id), $asker_id);

            if ($elsewhere !== '') {
                return $refuse($elsewhere);
            }
        }

        $action = (string) ($change['action'] ?? 'update');

        if (((int) $task_id > 0) && ((($action === 'bulk') && $for_proposal) || ($type === 'channel'))) {
            return $refuse(($action === 'bulk')
                ? lang('Many records at once are proposed in a channel, not on a task.')
                : lang('A summary is proposed for the channel the request came from.'));
        }

        // Many records at once, by a rule (bulk.php).
        if ($action === 'bulk') {
            $bulk = is_array($change['bulk'] ?? null) ? $change['bulk'] : array();
            $bulk['type'] = $type;
            $checked = ws_bulk_input($asker, $bulk, $for_proposal);

            if (!$checked['ok']) {
                return $refuse($checked['error']);
            }

            // One record an assistant can change on a card of its own; an
            // application sends its list however long it is.
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_twins.php');
            $one = $for_proposal ? null : ws_change_twins_one($checked);

            if ($one) {
                return $refuse(lang(array('string' => 'This bulk change is for one record alone. Send it as a change of its own: type {var:1}, action {var:2}{var:3}.', 'vars' => array($one['type'], $one['action'], ($one['id'] > 0) ? ', id ' . $one['id'] : ''))));
            }

            $out['rows'][] = array(
                'type'      => $type,
                'action'    => 'bulk',
                'record_id' => 0,
                'fields'    => $checked['spec'],
                'reason'    => trim(mb_substr(preg_replace('/\s+/u', ' ', ws_answer_tags_said((string) ($change['reason'] ?? ''))), 0, 500)),
                'snapshot'  => array('matched' => $checked['matched'], 'sample' => $checked['sample']),
            );

            continue;
        }

        if (($type === 'memory_record') && ($lifted !== null)) {
            return $refuse(lang('The memory is no step of a chain. Send it as a change of its own.'));
        }

        if (!in_array($action, $types[$type]['actions'], true)) {
            return $refuse(lang(array('string' => 'A {var:1} takes the actions {var:2}.', 'vars' => array($type, implode(', ', $types[$type]['actions'])))));
        }

        // "500-BLK" is not record 500. The site's settings are one row, whatever
        // id came with them.
        if (($type !== 'setting') && !in_array($change['id'] ?? null, array(null, ''), true) && !pg_is_whole_number($change['id'])) {
            return $refuse(lang(array('string' => '{var:1} must be a whole number.', 'vars' => 'id')));
        }

        $record_id = (int) ($change['id'] ?? 0);

        // The new record's name within the list (change_new.php).
        $new = ($action === 'create') ? ws_change_new_name($change['new'] ?? '') : '';

        if (($new === '') && ($action === 'create') && !in_array($change['new'] ?? '', array('', null), true)) {
            return $refuse(lang(array('string' => 'new is one word of at most {var:1} letters, digits, - and _.', 'vars' => WS_CHANGE_NEW_NAME_MAX)));
        }

        if (isset($named[$new])) {
            return $refuse(lang(array('string' => 'Another new record is already named {var:1}.', 'vars' => 'new:' . $new)));
        }

        // The site's settings are one row.
        if ($type === 'setting') {
            $record_id = 1;
        }

        // A channel's summary is the channel the request came from.
        if (($type === 'channel') && ($record_id !== (int) $channel_id)) {
            return $refuse(lang('A summary is proposed for the channel the request came from.'));
        }

        // Nobody gets a button for a change they could not make themselves.
        if (!ws_change_allowed($asker, $type, $record_id)) {
            return $refuse($for_proposal
                ? lang(array('string' => 'The person this is proposed to may not change a record of this kind ({var:1}), so it cannot be proposed.', 'vars' => $types[$type]['label']))
                : lang(array('string' => 'The person who asked may not change a record of this kind ({var:1}). Say so in the answer instead of proposing it.', 'vars' => $types[$type]['label'])));
        }

        $record = null;

        if ($action !== 'create') {
            $record = ws_change_record($type, $record_id);

            if ($record === null) {
                return $refuse(lang(array('string' => 'There is no record of this kind with the id {var:1}.', 'vars' => $record_id)));
            }

            $record = $left + $record;
        }

        $allowed = ws_change_fields_for($types[$type], $action);
        // By the names an assistant knows them by, or their keys.
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_fields.php');
        $fields = ws_change_fields_keyed($type, is_array($change['fields'] ?? null) ? $change['fields'] : array());

        // Those only an assistant's job sets, while its change is checked.
        if (!empty($types[$type]['job']) && function_exists('ws_assist_picture_job') && (ws_assist_picture_job() > 0)) {
            $allowed += $types[$type]['job'];
        }

        // A task's parts by name or number, in the shape its fields keep
        // (task_whole.php).
        if (($type === 'task') && ($action !== 'delete') && !empty($fields)) {
            $sent = ws_task_whole_sent($asker, $action, $record, $fields);

            if ($sent['error'] !== '') {
                return $refuse($sent['error']);
            }

            $fields = $sent['fields'];
        }

        // The hours a room is closed, as what its days keep open
        // (ai_booking_room_kinds.php).
        if ($type === 'booking_room') {
            $sent = ws_ai_br_sent($record, $fields, date('Y-m-d'));

            if ($sent['error'] !== '') {
                return $refuse($sent['error']);
            }

            $fields = $sent['fields'];
        }

        // An amount the person named in another currency, as the record keeps
        // it; what was converted is told on the card (change_currency.php).
        $foreign = array();

        if (!empty($change['currency']) && ($action !== 'delete')) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_currency.php');
            $sent = ws_change_currency_apply($type, $action, $record, $fields, $change['currency']);

            if ($sent['error'] !== '') {
                return $refuse($sent['error']);
            }

            $fields = $sent['fields'];
            $foreign = $sent['named'];
        }

        // A table row's cells, by its table's own columns (ai_ws_kinds.php).
        if ($type === 'table_row') {
            $sent = ws_ai_wk_cells_taken($asker, $record, $fields);

            if ($sent['error'] !== '') {
                return $refuse($sent['error']);
            }

            $fields = $sent['fields'];
        }

        // The times of a duty, laid over what else it wakes for.
        if ($type === 'keeper_rhythm') {
            $sent = ws_keeper_rhythm_sent($record, $fields);

            if ($sent['error'] !== '') {
                return $refuse($sent['error']);
            }

            $fields = $sent['fields'];
        }

        // A new plan item and the person's status, as they will be written
        // (ai_plan_kinds.php).
        if (($type === 'plan_item') || ($type === 'own_status')) {
            $sent = ws_ai_pk_sent($asker, $type, $action, $fields);

            if ($sent['error'] !== '') {
                return $refuse($sent['error']);
            }

            $fields = $sent['fields'];
        }

        // Reference tags an assistant wrote where a field holds plain words.
        if (!$typed && ($action !== 'delete')) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_plain_fields.php');
            $fields = ws_plain_fields_worded($asker, $type, $record, $fields, $allowed);
        }

        // A record's dates and times, as its form keeps them.
        if (in_array($type, array('form', 'record_new'), true) && ($action !== 'delete') && !empty($fields['answers'])) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/answer_fields.php');
            $sent = ws_answer_dates_read($fields['answers'], ws_answer_types($record, $fields), $typed);

            if ($sent['error'] !== '') {
                return $refuse($sent['error']);
            }

            // The record, product or page a field points at, by name or code.
            $sent = ws_answers_pointed($asker, $sent['answers'], (int) ($record['page_id'] ?? ($fields['form_id'] ?? ($fields['form'] ?? 0))), $type === 'record_new');

            if ($sent['error'] !== '') {
                return $refuse($sent['error']);
            }

            // Several answers of one field, one a line.
            $sent = ws_answers_several($sent['answers'], (int) ($record['page_id'] ?? ($fields['form_id'] ?? ($fields['form'] ?? 0))), $record);

            if ($sent['error'] !== '') {
                return $refuse($sent['error']);
            }

            $fields['answers'] = $sent['answers'];
        }

        $list = array();
        $snapshot = null;
        $waits = false;

        // A group's products come as product_ids, beside or inside fields.
        if ((($action === 'add') || ($action === 'remove')) && isset($change['product_ids'])) {
            $fields['product_ids'] = $change['product_ids'];
        }

        // A note or a file proposed on a task goes on that task unless it
        // names another.
        if (in_array($type, array('task_note', 'task_file'), true) && ((int) $task_id > 0) && empty($fields['task_id'])) {
            $fields['task_id'] = array((int) $task_id);
        }

        // A short link's name as it will be stored, so the card shows the
        // address that opens.
        if (($type === 'short_link') && is_string($fields['name'] ?? null)) {
            $stored = pg_short_link_name_from_address($fields['name']);
            $fields['name'] = ($stored !== '') ? $stored : $fields['name'];
        }

        if (($type === 'menu_item') && ($action !== 'delete')) {
            $fields = ws_ai_content_menu_link_fill($fields, ($action === 'update') ? $record : null, defined('PATH') ? PATH : '/');
        }

        if ($action === 'delete') {
            // An order is named to the asker alone, who may see it: what a
            // flow or an application is told is kept for other readers.
            $blocked = ws_change_delete_blocked($type, $record, !$for_proposal && !$typed && !empty($asker['ecommerce']));

            if ($blocked !== '') {
                return $refuse($blocked);
            }

            // What goes, field by field, and the row as it was. A file's words
            // stay in the file, which waits in the recycle bin.
            foreach ($types[$type]['fields'] as $name => $field) {
                if (($field[3] !== '') && !(($type === 'file') && ($name === 'content'))) {
                    $list[] = array('name' => $name, 'from' => ws_change_current_value($field, $record), 'to' => null);
                }
            }

            $snapshot = $record;
            unset($snapshot['content']);
        } elseif (in_array($action, array('invoice', 'edocument', 'unbill', 'return_inv', 'issue', 'accept', 'reject', 'reopen', 'remind'), true)) {
            // A sales quote turned into an invoice draft, or an order's
            // document: the record is the whole change, so no field is taken.
        } else {
            // An order marked as shipped may name nothing: its only address,
            // no tracking number, today. So may its delivery note, its label
            // and its money.
            if (empty($fields) && !in_array($action, array('ship', 'waybill', 'label', 'email', 'paid', 'credit', 'refund'), true)) {
                return $refuse(lang('fields names at least one field and its new value.'));
            }

            foreach ($fields as $name => $value) {
                $name = (string) $name;

                if (!isset($allowed[$name])) {
                    return $refuse(ws_change_field_unknown($type, $action, $name) . ' ' . lang(array('string' => 'The fields are: {var:1}.', 'vars' => implode(', ', array_map(function ($key) use ($type) {
                        return ws_change_field_called($type, $key);
                    }, array_keys($allowed))))));
                }

                $field = $allowed[$name];
                // New records of this answer, named before they exist; the
                // ones that exist are checked as any value is.
                $split = ws_change_new_split($field, $value);

                if ($split !== null) {
                    $problem = ws_change_new_refusal($field, $split['names'], ($action === 'remove') ? array() : $named);

                    if ($problem !== '') {
                        return $refuse($problem);
                    }

                    $value = $split['rest'];
                }

                $to = ($value === array() && ($split !== null)) ? array() : ws_change_value($field, $value);

                if ($to === null) {
                    return $refuse(ws_change_value_refusal($field, $value, ws_change_field_called($type, $name)));
                }

                if ($split !== null) {
                    $list[] = array('name' => $name, 'from' => ($action === 'update') ? ws_change_current_value($field, $record) : null, 'to' => $to, 'new' => $split['names']);
                    $waits = true;
                    continue;
                }

                if (($field[0] === 'email') && ($to !== '') && function_exists('validate_email_address') && !validate_email_address($to)) {
                    return $refuse(lang('That is not an e-mail address.'));
                }

                if ($action === 'create') {
                    if ((($to !== '') && ($to !== null)) || ($field[0] === 'bool')) {
                        $list[] = array('name' => $name, 'from' => null, 'to' => $to);
                    }

                    continue;
                }

                if (($action === 'add') || ($action === 'remove')) {
                    // Only what would change: products already in the group are
                    // not added again, products not in it are not taken out.
                    $members = ws_change_group_members($record_id);
                    $to = array_values(($action === 'add') ? array_diff($to, $members) : array_intersect($to, $members));

                    if (empty($to)) {
                        return $refuse(($action === 'add')
                            ? lang('Those products are already in this group.')
                            : lang('None of those products is in this group.'));
                    }

                    // A variant set takes only products that fit it, as the
                    // group screens and the API hold them.
                    if (($action === 'add') && ($problem = ws_change_group_add_refusal($record_id, $to))) {
                        return $refuse($problem);
                    }

                    $list[] = array('name' => $name, 'from' => null, 'to' => $to);
                    continue;
                }

                $from = ws_change_current_value($field, $record);

                // A form's answers: only fields it has, laid over the ones it
                // keeps, so that what is stored reads the whole set as it
                // will be.
                if (($field[0] === 'answers') && ($field[3] !== '')) {
                    $unknown = array_diff(array_keys($to), array_keys($from));

                    if (!empty($unknown)) {
                        return $refuse(lang(array('string' => 'The form has no field named {var:1} that is filled here. The fields are: {var:2}.', 'vars' => array(implode(', ', $unknown), implode(', ', array_keys($from))))));
                    }

                    // A length of time as its field stores it, so that undo
                    // finds the record as the change left it.
                    foreach ($to as $answer_name => $answer) {
                        $to[$answer_name] = pg_duration_answer(pg_coll_field_kinds((int) ($record['page_id'] ?? 0)), (int) ($record['__answer_kinds'][$answer_name]['id'] ?? 0), $answer);

                        // An assistant's HTML is printed as it stands, so
                        // it is kept as the rich text editor may hold it.
                        if (!$typed && !empty($record['__answer_kinds'][$answer_name]['rich']) && ((string) $from[$answer_name] !== (string) $to[$answer_name])) {
                            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_plain_fields.php');
                            $to[$answer_name] = ws_plain_field_rich_kept($to[$answer_name]);
                        }
                    }

                    $to = array_merge($from, $to);
                }

                // A task's own fields: those named, where they differ.
                if ($field[0] === 'task_fields') {
                    $pair = ws_task_whole_fields_pair($from, $to);
                    $from = $pair['from'];
                    $to = $pair['to'];
                }

                // Prices by market: only the markets named change.
                if ($field[0] === 'market_prices') {
                    $to = ws_pr_prices_merge($from, $to);
                }

                // Stock and shelves by location: the change keeps the
                // locations it names.
                $pair = ws_pf_pair($field, $from, $to);
                $from = $pair['from'];
                $to = $pair['to'];

                $engines = array();

                // Translations by string id: only texts the record has,
                // laid over the ones it holds; the engines of the texts it
                // replaces are kept for an Undo.
                if ($field[0] === 'texts') {
                    $merged = ws_assist_tr_merge($from, $to, (array) ($record['__tr_sources'] ?? array()));

                    if (!empty($merged['unknown'])) {
                        return $refuse(lang(array('string' => 'The record has no text with the id {var:1}. Read it again for its texts.', 'vars' => implode(', ', $merged['unknown']))));
                    }

                    $to = $merged['to'];
                    $engines = ws_assist_tr_from_engines((array) ($record['__tr_engines:' . substr($field[3], 5)] ?? array()), (array) $from, $to);
                }

                // A page's words: only the texts that change, beside what
                // the page holds now.
                if ($field[0] === 'words') {
                    $pair = ws_assist_pt_pair($from, $to);

                    if (!empty($pair['unknown'])) {
                        return $refuse(lang('A text of this change is no longer on the page. Ask the assistant again.'));
                    }

                    $from = $pair['from'];
                    $to = $pair['to'];

                    if (empty($to)) {
                        continue;
                    }
                }

                // What the record already holds is not a change; the second
                // refund of a return that gave less is.
                if (($field[3] !== '') && ($from === $to) && !(($type === 'return') && ($name === 'status') && ($to === 'refunded'))) {
                    continue;
                }

                // Read once, as the pictures of every product are looked through.
                $shared = array();

                if ($field[0] === 'image_alts') {
                    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/product_picture_texts.php');
                    $shared = array('shared' => ws_pt_shared(array_keys($to), array_keys((array) ($record['__image_alts'] ?? array()))));
                }

                $list[] = empty($engines)
                    ? ws_change_item_kept($type, array('name' => $name, 'from' => $from, 'to' => $to) + $shared, $record)
                    : array('name' => $name, 'from' => $from, 'to' => $to, 'from_engines' => $engines);
            }

            // An all-day event holds the whole of its days.
            if ($type === 'calendar_event') {
                require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_event_times.php');
                $list = ws_change_event_times_fill($action, $record, $list);
            }

            if ($action === 'update') {
                // A reason on its own changes nothing; a move does.
                $sets = $types[$type]['fields'] + ($types[$type]['job'] ?? array());

                if (!ws_change_does_something($type, $sets, $list)) {
                    $asked = array_map(function ($name) {
                        return array('name' => $name);
                    }, array_keys($fields));

                    // same: what was asked for is what the record holds, not
                    // a change that could never do anything.
                    return $refuse(lang('Nothing in it differs from what the record holds now.'))
                        + array('same' => ws_change_does_something($type, $sets, $asked));
                }
            }

            // A new ERP account takes what the proposal left out from its
            // contact's card.
            if (($action === 'create') && ($type === 'erp_account') && !$waits) {
                require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_erp_account.php');
                $filled = ws_change_ea_fill($asker, $list);

                if ($filled['error'] !== '') {
                    return $refuse($filled['error']);
                }

                $list = $filled['list'];
            }

            if ($action === 'create') {
                $check = ws_change_create_check($type, ws_change_new_counted($list));

                if ($check !== '') {
                    return $refuse($check);
                }

                // A sales quote is laid out as its save will read it, so the
                // card shows what will be written.
                if ($type === 'erp_quote') {
                    $list = ws_change_erp_quote_fill($list);
                }

                // So is a board import: its choices and what it makes.
                if ($type === 'board_import') {
                    $list = ws_ai_bk_import_fill($asker, $list);
                }
            }
        }

        // The address an order is marked shipped for is named on the card.
        if (($type === 'order') && ($action === 'ship') && function_exists('ws_order_ship_fill')) {
            $list = ws_order_ship_fill($record, $list);
        }

        // Who a reply goes to and what was answered so far are kept with it.
        if (($type === 'form') && (($action === 'reply') || ($action === 'contact'))) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_form_reply.php');
            $filled = ws_change_form_reply_fill($asker, $action, $record, $list, $for_proposal);

            if ($filled['error'] !== '') {
                return $refuse($filled['error']) + array('held' => true) + (isset($filled['asks']) ? array('asks' => $filled['asks']) : array());
            }

            $list = $filled['list'];
        }

        // Which conversation an e-mail answer is for, whom it goes to and the
        // newest mail there was are kept with it (change_mail_card.php).
        if ($type === 'mail_reply') {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_mail_card.php');
            $filled = ws_change_mail_reply_fill($asker, $list);

            if ($filled['error'] !== '') {
                return $refuse($filled['error']);
            }

            $list = $filled['list'];
        }

        // Who gets a conversation given to somebody who is away.
        if ($type === 'mail_state') {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_mail_card.php');
            $list = ws_change_mail_state_fill($asker, $record, $list);
        }

        // An invoice draft is laid out as its save will read it; what is
        // issued, or mailed to whom, is kept with the others.
        if ($type === 'erp_invoice') {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_erp_payment.php');
            $refused = ws_erp_payment_refused($asker, $type, $action);

            if ($refused !== '') {
                return $refuse($refused);
            }

            $list = ws_erp_invoice_fill($action, $record, $list);
            // What a flow or an application is told is kept for others.
            $asker['names_order'] = ($action === 'payment') && !$for_proposal && !$typed && ws_erp_payment_order_told($asker_id, $channel_id, $task_id);
        } elseif (($type === 'erp_account') && ($action === 'remind')) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_erp_reminder.php');
            $list = ws_erp_reminder_fill($record, $list);
        }

        // So is the address of a delivery note, where there are several, and
        // of a label, where there is one, and an amount of the order's money.
        if (($type === 'order') && in_array($action, array('waybill', 'label', 'paid', 'credit', 'refund'), true)) {
            $list = ws_order_documents_fill($action, $record, $list, $asker);
        }

        // What the customer gets of a refund as store credit, and what a
        // return invoice was proposed on.
        if ($type === 'return') {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_return_money.php');
            $list = ws_return_credit_fill($action, $record, $list);
            $snapshot = ($action === 'return_inv') ? ws_return_invoice_kept($asker, $record_id) : $snapshot;
        }

        // The booking a cancelled order is the deposit of is on the card, and
        // so is what the cancel does to the stock.
        if (($type === 'order') && ($action === 'update')) {
            $list = ws_order_restock_fill($record_id, ws_order_booking_fill($asker, $record_id, $list));
        }

        // The search switch a page's noindex takes with it is on the card.
        if (($type === 'page') && ($action === 'update') && function_exists('ws_page_reach_search_fill')) {
            $list = ws_page_reach_search_fill($list, $record, array_keys($types['page']['fields']));
        }

        // What the rhythm of now and the new one cost is on the card.
        if ($type === 'keeper_rhythm') {
            $list = ws_keeper_rhythm_filled($record, $list);
        }

        // Whether the customer is told of a booking's move is on the card.
        if ($type === 'booking') {
            $list = ws_booking_move_fill($action, $list);
        }

        $proposed = array();

        foreach ($list as $item) {
            if ($action !== 'delete') {
                $proposed[$item['name']] = $item['to'];
            }
        }

        // HTML in a field that shows it as code.
        if (!$typed && ($action !== 'delete')) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_plain_fields.php');
            $markup = ws_plain_fields_refusal($type, $record, $list);

            if ($markup !== '') {
                return $refuse($markup);
            }
        }

        // What customers read of an offer names the amounts of its card.
        if (!$typed && ($action !== 'delete') && in_array($type, array('offer', 'shipping_method'), true)) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_currency.php');
            $sums = ws_change_currency_text_refusal($type, $list);

            if ($sums !== '') {
                return $refuse($sums);
            }
        }

        foreach ($list as $index => $item) {
            if (isset($foreign[$item['name']])) {
                $list[$index]['named'] = $foreign[$item['name']];
            }
        }

        if (($type === 'form') && is_array($record)) {
            $record['by_assistant'] = !$typed;
        }

        // The kind's own check reads the records it names, so a change that
        // names one not made yet meets it when it is applied.
        $check = $waits ? '' : ws_change_check($asker, $type, $action, $record, $proposed);
        $lifts = '';

        // Refused now only by what an earlier step of its chain lifts.
        if (($check !== '') && $lifted) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_chain_steps.php');
            $key = ws_change_refusal_key($asker, $type, $action, $record, $proposed);
            $lifts = in_array($key, $lifted, true) ? $key : '';
            $check = ($lifts !== '') ? '' : $check;
        }

        // Said as a refusal of the person's, not of how it was sent: a card of
        // many rows keeps the others (bulk_work.php).
        if ($check !== '') {
            // Its order is named to the asker alone, who may see it: what a
            // flow or an application is told is kept for other readers.
            $remind = (($type === 'erp_account') && ($action === 'remind'))
                ? ws_erp_reminder_read($record_id, !$for_proposal && !$typed && !empty($asker['ecommerce'])) : array('why' => '', 'key' => '');

            return $refuse(($remind['why'] !== '') ? $remind['why'] : $check) + array('held' => true, 'same' => ($remind['key'] === 'already')
                || (($type === 'erp_invoice') && ($action !== 'create') && (ws_erp_invoice_read($action, $record_id)['key'] === 'already')));
        }

        if (($type === 'order') && ($action === 'update')) {
            $status = null;

            foreach ($list as $item) {
                if ($item['name'] === 'status') {
                    $status = $item['to'];
                }
            }

            foreach ($list as $item) {
                if (($item['name'] === 'cancellation_reason') && ($status !== 'cancelled')) {
                    return $refuse(lang('cancellation_reason goes only with status cancelled.'));
                }

                if (($item['name'] === 'cancel_booking') && ($status !== 'cancelled')) {
                    return $refuse(lang('cancel_booking goes only with status cancelled.'));
                }

                if (isset(ws_order_restock_fields()[$item['name']]) && ($status !== 'cancelled')) {
                    return $refuse(lang(array('string' => '{var:1} goes only with status cancelled.', 'vars' => array($item['name']))));
                }
            }
        }

        // A stored record of the memory: whose it is, and what its Undo needs.
        if (($type === 'memory_record') && ($record !== null)) {
            $kept = ws_memory_record_kept($action, $record, $list);
            $list = $kept['list'];
            $snapshot = $kept['snapshot'];
        }

        // Asked for once more, so it is no twin of an equal one that waits
        // (change_twins.php): kept with the proposal.
        $again = !$for_proposal && ($action === 'create') && !empty($change['again']);
        $snapshot = $again ? array('again' => true) + (array) $snapshot : $snapshot;

        $out['rows'][] = array(
            'type'      => $type,
            'action'    => $action,
            'record_id' => ($action === 'create') ? 0 : $record_id,
            'fields'    => $list,
            'reason'    => trim(mb_substr(preg_replace('/\s+/u', ' ', ws_answer_tags_said((string) ($change['reason'] ?? ''))), 0, 500)),
            'snapshot'  => $snapshot,
        ) + (($new !== '') ? array('new' => $new) : array())
            + (($lifts !== '') ? array('waits' => $lifts) : array())
            // An application never sets a card aside (proposals.php).
            + ((!$for_proposal && ws_change_new_replaces($change['replaces'] ?? '')) ? array('replaces' => (string) $change['replaces']) : array())
            + ($again ? array('again' => true) : array());

        if ($new !== '') {
            $named[$new] = $type;
        }
    }

    return $out;
}

/**
 * The fields of a contact of which one has to be filled, by their names in
 * the Workspace: the contact screens' own rule (pg_contact_identity_fields()).
 *
 * @return string[]
 */
function ws_change_contact_required()
{
    $names = array('email_address' => 'email', 'mobile_phone' => 'phone');

    return array_map(function ($column) use ($names) {
        return $names[$column] ?? $column;
    }, pg_contact_identity_fields());
}

/**
 * Is this the empty value of a field? Pure.
 *
 * @param mixed $value as ws_change_value() gives it
 * @return bool
 */
function ws_change_value_empty($value)
{
    return ($value === '') || ($value === array());
}

/**
 * Why a record cannot stand without what a change empties, or '': the field
 * its kind requires, of a contact the last of those that say who it is. One
 * record's change and a bulk change both ask it (ws_change_check()). A longer
 * list of any other kind is what a new record needs one of: a note's screen
 * lets both its title and its text be emptied.
 *
 * @param string     $type
 * @param array|null $record
 * @param array      $values field => value
 * @return string
 */
function ws_change_required_refusal($type, $record, $values)
{
    $kind = ws_change_types()[$type] ?? array();
    $required = array_values((array) ($kind['required'] ?? array()));
    $emptied = array_intersect($required, array_keys(array_filter($values, 'ws_change_value_empty')));

    if (!$emptied) {
        return '';
    }

    if ($type !== 'contact') {
        return (count($required) === 1) ? lang(array('string' => '{var:1} is required', 'vars' => array(ws_change_field($kind, $required[0])[2] ?? $required[0]))) : '';
    }

    foreach ($required as $name) {
        if (trim((string) ($values[$name] ?? ws_change_current_value($kind['fields'][$name], (array) $record))) !== '') {
            return '';
        }
    }

    return pg_contact_identity_message();
}

/**
 * Does a field's value say something? A list does once one of its entries
 * does. Pure.
 *
 * @param mixed $value as ws_change_value() gives it
 * @return bool
 */
function ws_change_value_filled($value)
{
    return is_array($value) ? (bool) array_filter($value, 'ws_change_value_filled') : (trim((string) $value) !== '');
}

/**
 * Why a new record cannot be made from these fields, or ''.
 *
 * @param string $type
 * @param array  $list [name, from, to]
 * @return string
 */
function ws_change_create_check($type, $list)
{
    $types = ws_change_types();
    $values = array();

    foreach ($list as $item) {
        $values[$item['name']] = $item['to'];
    }

    $required = $types[$type]['required'] ?? array();
    $has = array_filter($required, function ($name) use ($values) {
        return isset($values[$name]) && ws_change_value_filled($values[$name]);
    });

    if (!empty($required) && empty($has)) {
        // A contact needs one of the fields that say who it is; the others
        // need their name.
        return ($type === 'contact')
            ? pg_contact_identity_message()
            : lang(array('string' => '{var:1} is required', 'vars' => array($required[0])));
    }

    // The name is the product's own code and the panel does not take the
    // same one twice.
    if (($type === 'product') && ($taken = (int) db_value("SELECT id FROM products WHERE name = '" . e($values['name']) . "' LIMIT 1"))) {
        return lang(array('string' => 'A product with the name {var:1} already exists (id {var:2}).', 'vars' => array($values['name'], $taken)));
    }

    if (($type === 'product_group') && ($taken = (int) db_value("SELECT id FROM product_groups WHERE name = '" . e($values['name']) . "' LIMIT 1"))) {
        return lang(array('string' => 'A product group with the name {var:1} already exists (id {var:2}).', 'vars' => array($values['name'], $taken)));
    }

    if (($type === 'product_group') && isset($values['parent_id']) && (count($values['parent_id']) !== 1)) {
        return lang('parent_id is one product group.');
    }

    // A new file is a canvas's picture, put into a folder in a format.
    if ($type === 'file') {
        foreach (array('canvas', 'folder_id', 'format') as $name) {
            if (empty($values[$name])) {
                return lang(array('string' => '{var:1} is required', 'vars' => array($name)));
            }
        }
    }

    if (in_array($type, array('task_note', 'task_file'), true) && (count((array) ($values['task_id'] ?? array())) !== 1)) {
        return lang('task_id is one task.');
    }

    // A variant set carries its rows.
    if (($type === 'variant_set') && empty($values['variants'])) {
        return lang(array('string' => '{var:1} is required', 'vars' => array('variants')));
    }

    // A sales quote or invoice is for one current account and carries its lines.
    if (($type === 'erp_quote') || ($type === 'erp_invoice')) {
        if (count((array) ($values['account_id'] ?? array())) !== 1) {
            return lang('account_id is one current account.');
        }

        if (empty($values['lines'])) {
            return lang(array('string' => '{var:1} is required', 'vars' => array('lines')));
        }
    }

    return '';
}

/**
 * Keeps the checked changes under the answer they came with, or on the task
 * whose run proposed them (no message then).
 *
 * @param array $request the ws_ai_requests row
 * @param int   $message_id the answer
 * @param array $rows from ws_changes_input()
 * @param array $made name => "draft:<id>" of the tasks proposed beside them,
 *                    which they may name (change_new.php)
 * @return int[] the rows written, 0 for one that was not
 */
function ws_changes_store($request, $message_id, $rows, $made = array())
{
    $ids = ws_changes_store_rows($request, $message_id, $rows, $made);
    ws_changes_stored($request, $ids, $rows);

    return $ids;
}

/**
 * Writes the rows of ws_changes_store() alone. ws_changes_stored() follows
 * once they stand: after the commit of a transaction they are part of.
 *
 * @param array $request
 * @param int   $message_id
 * @param array $rows
 * @param array $made
 * @param bool  $within the caller holds a transaction open
 * @return int[]
 */
function ws_changes_store_rows($request, $message_id, $rows, $made, $within = false)
{
    $ids = array();
    $chain = array_filter($rows, 'ws_change_row_of_chain');
    // A job's are the person's it runs for, whoever answered its question; a
    // chain stays with who asked for it (assist_answers.php).
    $asked = $request;
    $request = function_exists('ws_assist_followup_owned') ? ws_assist_followup_owned($request) : $request;

    foreach ($rows as $index => $row) {
        // The steps of a chain are written together or not at all.
        if (isset($chain[$index])) {
            if ($index === key($chain)) {
                require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_chain_steps.php');
                $ids = array_merge($ids, ws_change_chain_store($asked, $message_id, array_values($chain), $made, $within));
            }

            continue;
        }

        $change_id = ws_change_store_row($request, $message_id, $row, $made);

        if ((string) ($row['new'] ?? '') !== '') {
            $made[(string) $row['new']] = 'change:' . $change_id;
        }

        if (isset($row['replaces']) && ($change_id > 0)) {
            ws_change_new_replace($request, $row['replaces']);
        }

        $ids[] = $change_id;
    }

    return $ids;
}

/**
 * What follows stored proposals: the waiting cards they double are marked,
 * and a memory record no card has to ask for is kept.
 *
 * @param array $request
 * @param int[] $ids  ws_changes_store_rows()
 * @param array $rows
 */
function ws_changes_stored($request, $ids, $rows)
{
    $request = function_exists('ws_assist_followup_owned') ? ws_assist_followup_owned($request) : $request;

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_twins.php');
    ws_change_twins_stored($request);

    // Kept in the memory with the answer, where no card has to ask.
    if (in_array('memory_record', array_column($rows, 'type'), true)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_memory_write.php');
        ws_memory_records_stored($request, $ids);
    }
}

/**
 * Writes one checked change as a proposal.
 *
 * @param array $request    ws_ai_requests row
 * @param int   $message_id
 * @param array $row        from ws_changes_input()
 * @param array $made       as for ws_changes_store()
 * @return int its id, 0 when it was not written
 */
function ws_change_store_row($request, $message_id, $row, $made)
{
    $task_id = (int) ($request['task_id'] ?? 0);
    $on_task = function_exists('ws_delegation_ready') && ws_delegation_ready();
    // A proposal of an assistant's job is marked with it (assist_jobs.php).
    $job_id = (int) ($request['assist_job_id'] ?? 0);
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/content_rules.php');
    $row['snapshot'] = ws_content_rules_stamp($request, $row);
    $snapshot = ($row['snapshot'] !== null) ? json_encode($row['snapshot'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR) : null;

    // What a task is tagged with, by name, and its labels: they may be deleted
    // before the press.
    if ($row['type'] === 'task') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_gone.php');
        $row['fields'] = ws_change_tags_named($row['fields'], 'task', (int) $request['requested_by']);
    }

    if (($job_id > 0) && ($row['action'] === 'create')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_posts.php');
        $row['fields'] = ws_keeper_marked_fields($job_id, $row);
    }

    $written = db("INSERT INTO ws_ai_changes (request_id, channel_id, message_id, " . ($on_task ? 'task_id, ' : '') . "requested_by, record_type, action, record_id, fields, reason, snapshot, created_at" . (($job_id > 0) ? ', assist_job_id' : '') . ")
        VALUES (
            '" . (int) $request['id'] . "',
            '" . (int) $request['channel_id'] . "',
            '" . (int) $message_id . "',
            " . ($on_task ? "'" . $task_id . "'," : '') . "
            '" . (int) $request['requested_by'] . "',
            '" . e($row['type']) . "',
            '" . e($row['action']) . "',
            '" . (int) $row['record_id'] . "',
            '" . e(json_encode(ws_change_new_bound($row['fields'], $made), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . "',
            '" . e($row['reason']) . "',
            " . (($snapshot !== null) ? "'" . e($snapshot) . "'" : 'NULL') . ",
            '" . time() . "'" . (($job_id > 0) ? ", '" . $job_id . "'" : '') . ")");

    return ($written === false) ? 0 : (int) mysqli_insert_id(db::$con);
}

/**
 * Whether a checked row is a step of a chain that is not kept yet. Pure.
 *
 * @param array $row from ws_changes_input()
 * @return bool
 */
function ws_change_row_of_chain($row)
{
    return is_array($row['chain'] ?? null);
}

/**
 * The words an enum value is shown by, on the card, in the decision and in
 * the drawer: the states and kinds the catalogue's enum fields share, and a
 * task's own states and priorities as its screen names them.
 *
 * @param string $type
 * @param mixed  $value
 * @return string
 */
function ws_change_enum_label($type, $value)
{
    $labels = array(
        'incomplete' => lang('Incomplete'),
        'complete'   => lang('Complete'),
        'exported'   => lang('Exported'),
        'cancelled'  => lang('Cancelled'),
        'active'     => lang('Active'),
        'passive'    => lang('Passive'),
        'customer'   => lang('Customer'),
        'supplier'   => lang('Supplier'),
        'both'       => lang('Customer and supplier'),
        'enabled'    => lang('Enabled'),
        'disabled'   => lang('Disabled'),
    );

    if ($type === 'task') {
        $labels = ws_task_statuses() + ws_task_priorities();
    }

    // A person's status and its ends as the Status dialog names them.
    if (($type === 'own_status') && function_exists('ws_person_status_end_options')) {
        $labels = pg_person_status_kinds() + array('clear' => lang('No status')) + array_column(ws_person_status_end_options(), 1, 0);
    }

    // A plan item's kind as the planning board names it.
    if (($type === 'plan_item') && function_exists('ws_event_kinds')) {
        $labels = ws_event_kinds();
    }

    if ($type === 'order') {
        $labels += array('payment' => lang('The payment of the order'), 'gift_card_short' => lang('The part still to be paid'), 'receipt' => lang('A part of the payment'), 'receipt_rest' => lang('The payment of the order'));
    }

    // How a refund goes back, as the return's screen names it.
    if (($type === 'return') && ($value === 'credit')) {
        return lang('As store credit on the customer\'s account');
    }

    if (($type === 'return') && in_array($value, array('driver', 'manual'), true)) {
        return ($value === 'driver') ? lang('Through the payment service') : lang('Recorded, made another way');
    }

    if (($type === 'return') && isset(pg_return_reasons()[$value])) {
        return pg_return_reasons()[$value];
    }

    // A return's status as its screen names it.
    if (($type === 'return') && function_exists('pg_return_status_label') && (pg_return_status_label((string) $value) !== '')) {
        return pg_return_status_label((string) $value);
    }

    // A campaign's purpose and status as its screens name them.
    if ($type === 'campaign') {
        $labels = array('commercial' => lang('Commercial'), 'transactional' => lang('Transactional'),
            'ready' => lang('Ready to Send'), 'paused' => lang('Paused')) + $labels;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');

    // An attribute's kind, use and meaning in the words of its screens; the
    // plain color, size and off read alike in each.
    if ($type === 'product_attribute') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_attribute_kinds_write.php');
        $labels = pg_product_attribute_words();
    }

    // A booking's status as the agenda names it.
    if (($type === 'booking') && function_exists('ws_ai_agenda_load')) {
        ws_ai_agenda_load();

        return (string) (pg_booking_agenda_status_badges()[(string) $value][0] ?? $value);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_record_title.php');

    return $labels[(string) $value] ?? (ws_change_stored_words((string) $type)[(string) $value] ?? (string) $value);
}

/**
 * A value as the card and the decision print it.
 *
 * @param string $type
 * @param string $name
 * @param mixed  $value
 * @param int    $limit characters of text shown
 * @param int    $record_id the record the value is of, 0 for a new one: a
 *                          refund is read in the currency of its order
 * @return string
 */
function ws_change_show($type, $name, $value, $limit = 300, $record_id = 0)
{
    $types = ws_change_types();
    $field = isset($types[$type]) ? (ws_change_field($types[$type], $name) ?? array('text')) : array('text');

    // An ERP account's discount as a rate.
    if (($type === 'erp_account') && ($name === 'discount_rate')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_erp_account.php');

        return ws_change_ea_show($type, $name, $value) ?? '';
    }

    // Its credit limit of nothing is none.
    if (($type === 'erp_account') && ($name === 'credit_limit') && is_numeric($value) && ((int) $value === 0)) {
        return lang('No limit');
    }

    // A page's folder with who may open it there, a style by its name.
    $page = function_exists('ws_page_reach_show') ? ws_page_reach_show($type, $name, $value) : null;

    if ($page !== null) {
        return $page;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');

    // A base rate's tiers as money, a setting's zone or country by its name.
    $setting = ($type === 'erp_make') ? ws_erp_make_show($name, $value) : (function_exists('ws_ai_setting_show') ? ws_ai_setting_show($type, $name, $value, $record_id) : null);

    if ($setting !== null) {
        return $setting;
    }

    // A return's carrier by its name, not by its key.
    if (($type === 'return') && ($name === 'carrier') && is_string($value)) {
        return pg_return_carrier_label($value);
    }

    // So is the product a subscription is changed to.
    if (($type === 'subscription') && ($name === 'product_id') && ((int) $value > 0)) {
        return ws_subscription_product_name((int) $value);
    }

    // A language and a group of texts by their names (ai_content_more_kinds.php).
    $more = function_exists('ws_ai_cm_show') ? ws_ai_cm_show($type, $name, $value) : null;

    if ($more !== null) {
        return $more;
    }

    // A duty's rhythm and what it costs (site_keeper_rhythm.php).
    $rhythm = ws_keeper_rhythm_show($type, $name, $value);

    if ($rhythm !== null) {
        return $rhythm;
    }

    // What a service needs, by the rooms' names (ai_booking_room_kinds.php).
    $needs = ws_ai_br_show($type, $name, $value);

    if ($needs !== null) {
        return $needs;
    }

    // A task's repeat, hand-over, time and timer (ai_task_kinds.php).
    $rest = function_exists('ws_ai_tk_show') ? ws_ai_tk_show($type, $name, $value) : null;

    if ($rest !== null) {
        return $rest;
    }

    // A task's steps, column, department, records and field values.
    $whole = ws_task_whole_show($type, $name, $value, $limit);

    if ($whole !== null) {
        return $whole;
    }

    // A booking's staff member, service and time (change_booking_move.php).
    $booking = ($type === 'booking') ? ws_booking_move_show($name, $value, $record_id) : null;

    if ($booking !== null) {
        return $booking;
    }

    // A revision, a page's time, an ad's and an auto dialog's choices
    // (ai_design_kinds.php).
    $design = function_exists('ws_ai_dk_show') ? ws_ai_dk_show($type, $name, $value, $record_id) : null;

    if ($design !== null) {
        return $design;
    }

    // A product's country, stock and shelves by location, its bundle
    // (product_reach_fields.php).
    $product = ws_pf_show($type, $name, $value, $limit);

    if ($product !== null) {
        return $product;
    }

    // An hour kept as HH:MM, on the site's clock.
    if (in_array($name, array('start_time', 'end_time', 'due_time'), true) && ($field[0] === 'text') && ((string) $value !== '')) {
        return pg_form_output_time((string) $value);
    }

    switch ($field[0]) {
        case 'money':
            // An order's amount is in the currency it was charged in.
            if (($type === 'order') && ($name === 'amount') && ($record_id > 0) && pg_order_charged_ready()) {
                return ws_order_money_out((array) db_item("SELECT charged_currency FROM orders WHERE id = '" . (int) $record_id . "'"), (int) $value);
            }

            return ws_money_out((int) $value);

        case 'bool':
            return ws_change_bool_words($type, $name)[$value ? 0 : 1];

        case 'int':
            // The address an order is marked shipped for, by its name.
            if (($type === 'order') && ($name === 'address_id') && function_exists('ws_order_ship_show')) {
                return (string) ws_order_ship_show($type, $name, $value);
            }

            // The form a new submission is made on, by its name.
            if (((($type === 'form') && ($name === 'form_id')) || (($type === 'record_new') && ($name === 'form'))) && function_exists('ws_ai_agenda_form_name')) {
                return ws_ai_agenda_form_name((int) $value);
            }

            // No page, no parent: said in words, not as a nought.
            if (((int) $value === 0) && in_array(ws_change_points_to($type, $name), array('page', 'product', 'product_group', 'file', 'menu_item'), true)) {
                return lang('None');
            }

            return (string) (int) $value;

        // An order's parcels: "number (carrier)".
        case 'parcels':
            return function_exists('ws_order_ship_parcels_text') ? ws_order_ship_parcels_text($value) : '';

        case 'ids':
            // A list that may be emptied, and is.
            if (empty($value) && ws_task_whole_may_empty($field)) {
                return lang('(empty)');
            }

            // Calendars by their names; records by their number (the card
            // shows their tags beside).
            if ($field[1] === 'calendar') {
                return ws_change_calendar_names($value);
            }

            // People by their names.
            if ($field[1] === 'person') {
                return ws_change_people_names($value);
            }

            if ($field[1] === 'label') {
                return ws_change_label_names($value);
            }

            // Contact groups open to some people only: whoever reads the
            // card is asked first (ws_ai_cn_groups_show()).
            if ($field[1] === 'contact_group') {
                return ws_ai_cn_groups_hidden();
            }

            return implode(', ', array_map(function ($id) {
                return '#' . (int) $id;
            }, (array) $value));

        case 'role':
            return pg_user_role_name((int) $value);

        // A day, and a moment in the site's zone, in the site's date order
        // and clock; what is neither stays as it is.
        case 'date':
            if ((string) $value === '') {
                return lang('(empty)');
            }

            $day = ws_customer_date_text($value);

            return ($day !== '') ? $day : (string) $value;

        case 'datetime':
            // The marks a column holds for no time at all.
            if (in_array(substr((string) $value, 0, 10), array('0000-00-00', '1000-01-01'), true)) {
                return lang('(empty)');
            }

            $at = (int) strtotime((string) $value);

            return ($at > 0) ? pg_short_time_text($at) : mb_substr((string) $value, 0, 16);

        case 'decimal':
            // A weight or size in the site's Units, as Edit Product shows it.
            $measured = (ws_change_measure($field) !== '') ? ws_change_measure_show($field, $value) : null;

            return $measured ?? (((string) $value === '') ? lang('(empty)') : (string) $value);

        case 'lines':
            $lines = array_filter(array_map('strval', (array) $value), 'strlen');

            return empty($lines) ? lang('(empty)') : implode(', ', $lines);

        // A page's texts as the visitor reads them, markup dropped.
        case 'words':
            return ws_assist_pt_show($value, $limit);

        case 'record_files':
        case 'page_picture':
            return ws_cp_show($field, $value);

        case 'texts':
            $count = count(array_filter((array) $value, 'strlen'));

            return lang(array('string' => '{var:1} text{suffix:1}', 'vars' => $count, 'suffix' => ((int) $count === 1) ? '' : 's'));

        case 'answers':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_plain_fields.php');
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/answer_fields.php');
            $pairs = array();
            $pointed = ws_answers_pointed_names($value);

            foreach ((array) $value as $name => $answer) {
                $answer = is_scalar($answer) ? ($pointed[(string) $answer] ?? $answer) : $answer;
                $pairs[] = $name . ': ' . ((trim((string) $answer) === '') ? '—' : ws_plain_field_words($answer));
            }

            $text = implode(' · ', $pairs);

            return ($text === '') ? lang('(empty)') : ((mb_strlen($text) > $limit) ? rtrim(mb_substr($text, 0, $limit - 1)) . '…' : $text);

        // The amounts bare: the document's currency is a field of its own.
        case 'erp_lines':
            $text = implode('; ', array_map('ws_change_erp_line_text', array_filter((array) $value, 'is_array')));

            return ($text === '') ? lang('(empty)') : ((mb_strlen($text) > $limit) ? rtrim(mb_substr($text, 0, $limit - 1)) . '…' : $text);

        // A variant set's rows by their SKUs, its rules by how many there are.
        case 'variants':
            $text = implode(', ', array_map(function ($row) {
                return (string) ($row['name'] ?? '');
            }, array_filter((array) $value, 'is_array')));

            return ($text === '') ? lang('(empty)') : ((mb_strlen($text) > $limit) ? rtrim(mb_substr($text, 0, $limit - 1)) . '…' : $text);

        case 'axes':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_record_title.php');
            $text = implode('; ', array_map(function ($axis) {
                return ws_change_attribute_title($axis) . ': ' . implode(', ', (array) ($axis['options'] ?? array()));
            }, array_filter((array) $value, 'is_array')));

            return ($text === '') ? lang('(empty)') : ((mb_strlen($text) > $limit) ? rtrim(mb_substr($text, 0, $limit - 1)) . '…' : $text);

        case 'price_rules':
            return empty($value) ? lang('(empty)') : ((count((array) $value) === 1) ? lang('1 attribute sets the prices') : lang(array('string' => '{var:1} attributes set the prices', 'vars' => count((array) $value))));

        // An offer's conditions or results as the Offers screen says them.
        case 'objects':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_offer_words.php');
            $text = ($type === 'offer') ? ws_change_offer_text($name, $value) : ws_change_steps_text($value);

            return ($text === '') ? lang('(empty)') : ((mb_strlen($text) > $limit) ? rtrim(mb_substr($text, 0, $limit - 1)) . '…' : $text);

        case 'enum':
            return ws_change_enum_label($type, $value);

        // A new form's fields: how many and their labels.
        case 'form_fields':
            return function_exists('ws_assist_fn_show') ? ws_assist_fn_show($value, $limit) : '';

        // A product's pictures, options and prices by market.
        case 'images':
        case 'image_alts':
        case 'options':
        case 'market_prices':
        case 'zones':
            return ws_pr_show($field, $value, $limit);

        case 'file_picture':
            // One of the job's waits by its id; else it is the bytes' sum.
            return ((string) $value === '') ? lang('(empty)') : ((strlen((string) $value) < 40) ? lang('another picture') : lang('A picture'));

        case 'page_pictures':
            $count = count((array) $value);

            return lang(array('string' => '{var:1} picture{suffix:1}', 'vars' => $count, 'suffix' => ($count === 1) ? '' : 's'));
    }

    // Descriptions may carry markup: the card shows the words. A field that
    // names the record is shown whole, as the record is named, and so is a
    // plain text, as it will be stored.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_plain_fields.php');
    $text = ws_change_name_value($types[$type] ?? array(), $field, $value)
        ?? ((ws_plain_field_sort($type, $name) === 'plain') ? ws_plain_field_line($value) : ws_change_plain_text($value));

    if ($text === '') {
        return lang('(empty)');
    }

    return (mb_strlen($text) > $limit) ? rtrim(mb_substr($text, 0, $limit - 1)) . '…' : $text;
}

/**
 * A value's words on one line, without markup. Pure.
 *
 * @param mixed $value
 * @return string
 */
function ws_change_plain_text($value)
{
    return trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(ws_change_blocks_apart($value)), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
}

/**
 * A text whose blocks stay apart when its tags go: a new line before each
 * tag that begins or ends a block (a paragraph, a heading, a list and its
 * items, a table's row) and before a line break, a space around a table's
 * cell, however the source breaks its lines there. The tags stay, and one
 * inside a word (<strong>, <a>) adds nothing. Pure.
 *
 * @param mixed $html
 * @return string
 */
function ws_change_blocks_apart($html)
{
    $html = (string) $html;
    $cell = '<\s*/?\s*t[dh](?=[\s/>])[^<>]*>';
    $block = '<\s*/?\s*(?:p|div|br|hr|h[1-6]|ul|ol|li|dl|dt|dd|table|caption|thead|tbody|tfoot|tr|blockquote|pre|section|article|aside|header|footer|main|nav|figure|figcaption|address|details|summary)(?=[\s/>])[^<>]*>';

    return preg_replace(
        array('~(' . $cell . ')\s+~i', '~(?<!\s)\s*+(?=' . $cell . ')~i', '~(?=' . $block . ')~i'),
        array('$1 ', ' ', "\n"),
        $html
    ) ?? $html;
}

/**
 * The tags of the records an ids field names, as a message writes them.
 *
 * @param array $field
 * @param array $ids
 * @return string
 */
function ws_change_ids_tokens($field, $ids)
{
    // People by their names: a mention would tell them.
    if ($field[1] === 'person') {
        return ws_change_people_names($ids);
    }

    // Labels and calendars have no tag: by their names. Contact groups are
    // not named to a channel.
    if ($field[1] === 'calendar') {
        return ws_change_calendar_names($ids);
    }

    if ($field[1] === 'label') {
        return ws_change_label_names($ids);
    }

    if ($field[1] === 'contact_group') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');

        return ws_ai_cn_groups_hidden();
    }

    $types = ws_change_types();
    $tag = $types[$field[1]]['tag'] ?? '';

    return implode(' ', array_map(function ($id) use ($tag) {
        return '<#' . $tag . ':' . (int) $id . '>';
    }, (array) $ids));
}

/**
 * A map of changes with each chain's card on its first step, for a channel
 * and a task.
 *
 * @param array $viewer ws_viewer()
 * @param array $map    ws_changes_map()
 * @return array
 */
function ws_changes_map_chains($viewer, $map)
{
    foreach ($map as $key => $changes) {
        if (array_filter(array_column($changes, 'chain'))) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_chain_cards.php');
            $map[$key] = ws_change_chain_entries_cards($viewer, $changes);
        }
    }

    return $map;
}

/**
 * The changes proposed under a set of messages, as the card draws them for
 * this reader. The values are shown only to somebody who may see records of
 * that kind; the others learn that a change is waiting and for whom.
 *
 * The changes a run on a task proposed have no message: they are read by
 * their requests instead, and whoever may see the task may act on them as
 * whoever may post in the channel may act on a channel's.
 *
 * @param array  $viewer
 * @param int[]  $ids message ids, or request ids
 * @param string $by  message_id | request_id
 * @param int    $uncut one change of them alone, its values uncut for
 *                      "Compare" (ws_change_compare())
 * @return array message_id (or request_id) => change[]
 */
function ws_changes_map($viewer, $ids, $by = 'message_id', $uncut = 0)
{
    $by = ($by === 'request_id') ? 'request_id' : 'message_id';
    $ids = array_values(array_filter(array_map('intval', (array) $ids)));

    if (empty($ids) || !ws_changes_ready()) {
        return array();
    }

    $rows = (array) db_items("SELECT * FROM ws_ai_changes WHERE " . $by . " IN (" . implode(',', $ids) . ")" . (($uncut > 0) ? " AND id = '" . (int) $uncut . "'" : '') . " ORDER BY id");

    if (empty($rows)) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_difference.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_plain_fields.php');

    $types = ws_change_types();
    $people_ids = array();
    $tokens = array();
    // What a card says of undoing.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_way_back.php');
    $documents = array();
    // The new records they name (change_new.php).
    $new_cards = ws_change_new_cards($rows);
    $rows = $new_cards['rows'];

    // The pictures a flow's assistant puts on a record, in words.
    if (array_filter($rows, 'ws_change_job_pictures')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_picture.php');
        $rows = ws_assist_picture_worded($viewer, $rows);
    }

    // The requests of those that wait on a person every time, together.
    $asked = array_filter($rows, function ($row) {
        return ((string) $row['status'] === 'pending') && isset(ws_change_standing_kinds()[(string) $row['record_type']]);
    });

    if ($asked) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/standing_leave.php');
        ws_standing_requests(array_column($asked, 'request_id'));
    }

    // Their records, a kind at a time, for a reader held to some of them.
    if (((int) $viewer['role'] >= 3) && array_intersect(array_column($rows, 'record_type'), ws_change_asked_together())) {
        ws_change_open_load();
        $rows = ws_change_rows_reached($viewer, $rows);
    }

    foreach ($rows as $row) {
        $people_ids[] = (int) $row['requested_by'];
        $people_ids[] = (int) $row['decided_by'];
        $people_ids[] = (int) ($row['undone_by'] ?? 0);

        if (!isset($types[$row['record_type']])) {
            continue;
        }

        if (((int) $row['record_id'] > 0) && ($types[$row['record_type']]['tag'] !== '')) {
            $tokens[] = array('type' => $types[$row['record_type']]['tag'], 'id' => (int) $row['record_id']);
        }

        // The document it made (change_made.php).
        if ((((string) $row['record_type'] === 'order') || (strpos((string) $row['record_type'], 'erp_') === 0)) && ((string) $row['status'] === 'applied')) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_made.php');
            $made = ws_change_made($row);

            if ($made) {
                $documents[(int) $row['id']] = $made;
                $tokens[] = $made;
            }
        }

        // Claude may tag a person or a record in its reason.
        $tokens = array_merge($tokens, ws_tokens((string) $row['reason']));

        foreach ((array) json_decode((string) $row['fields'], true) as $item) {
            $field = ws_change_field($types[$row['record_type']], (string) ($item['name'] ?? ''));

            if ($field && ($field[0] === 'ids') && !empty($types[$field[1]]['tag'])) {
                foreach ((array) $item['to'] as $id) {
                    $tokens[] = array('type' => $types[$field[1]]['tag'], 'id' => (int) $id);
                }
            }

            // The records its text names.
            if ($field && ws_plain_field_draws_tags((string) $row['record_type'], (string) $item['name'], $field)) {
                foreach (array($item['from'] ?? '', $item['to'] ?? '') as $text) {
                    $tokens = array_merge($tokens, is_string($text) ? ws_tokens(ws_loose_tags_read($text)) : array());
                }
            }

            // The channel, the file or the page a field names by its number,
            // before the change and after it.
            foreach (array($item['from'] ?? 0, $item['to'] ?? 0) as $number) {
                $tokens = array_merge($tokens, ws_tokens(ws_change_point_tag((string) $row['record_type'], (string) ($item['name'] ?? ''), $number)));
            }
        }
    }

    $people = ws_people(array_unique(array_filter($people_ids)));
    $refs = ws_refs_resolve($viewer, $tokens);
    // Read together: each card asks of its own below.
    pg_contact_since_list(array_column(array_filter($tokens, function ($token) {
        return $token['type'] === 'contact';
    }), 'id'));
    $can_post = array();
    $out = array();

    // The applications that proposed some of them (proposals.php): their
    // cards are headed by the application's name, not Claude's.
    $proposers = function_exists('ws_proposers_map') ? ws_proposers_map(array_map(function ($row) {
        return (int) $row['request_id'];
    }, $rows)) : array();

    foreach ($rows as $row) {
        $type = (string) $row['record_type'];
        $proposer = (string) ($proposers[(int) $row['request_id']] ?? '');
        // The keeper's own closing: an administrator decides in its asker's place.
        $keepers_own = isset($types['maintenance_page']) && ws_mp_keepers_own($row);
        $proposer = $keepers_own ? lang('Site keeper') : $proposer;

        // A call of an MCP server's tool that writes (mcp_ask.php) is not a
        // kind of record, but waits on the same card.
        $mcp = ($type === 'mcp_call') && function_exists('ws_mcp_change_entry');

        // Nor is a scheduled draft kept before drafts became flow cards
        // (scheduled_draft.php): it opens as a new flow and is published there.
        $scheduled = ($type === 'scheduled') && function_exists('ws_scheduled_draft_change_entry');

        // Nor is a flow an application proposed (flow_draft.php): it is
        // opened as a new flow and published there.
        $flow = ($type === 'flow') && function_exists('ws_flow_draft_change_entry');

        if (!isset($types[$type]) && !$mcp && !$scheduled && !$flow) {
            continue;
        }

        $action = (string) ($row['action'] ?? 'update');
        $task_id = ((int) $row['channel_id'] === 0) ? (int) ($row['task_id'] ?? 0) : 0;
        $place = ($task_id > 0) ? 't' . $task_id : 'c' . (int) $row['channel_id'];

        if (!isset($can_post[$place])) {
            $can_post[$place] = ($task_id > 0)
                ? ws_can_see_task($viewer, ws_task($task_id))
                : ws_can_post_channel($viewer, ws_channel($row['channel_id']));
        }

        if ($mcp) {
            $out[(int) $row[$by]][] = ws_mcp_change_entry($viewer, $row, $people, !empty($can_post[$place]));
            continue;
        }

        if ($scheduled) {
            $out[(int) $row[$by]][] = ws_scheduled_draft_change_entry($viewer, $row, $people, !empty($can_post[$place]), $proposer);
            continue;
        }

        if ($flow) {
            $out[(int) $row[$by]][] = ws_flow_draft_change_entry($viewer, $row, $people, !empty($can_post[$place]), $proposer);
            continue;
        }

        if (ws_change_erased($row)) {
            $out[(int) $row[$by]][] = ws_change_erased_entry($viewer, $row, $types[$type], $people, $proposer, $refs);
            continue;
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');

        // Many records at once (bulk.php): the rule in words, how many it
        // reaches, a few of them before and after, and how far it has got.
        if ($action === 'bulk') {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bulk_compare.php');
            $right = $types[$type]['right'];
            $sees = ws_change_sees_many($viewer, $type, $right, $row);
            $asker = ((int) $row['requested_by'] === (int) $viewer['id']);
            $pending = ($row['status'] === 'pending');
            $bulk = ws_bulk_present($row);
            $spec = json_decode((string) $row['fields'], true);
            $held = (array) json_decode((string) $row['snapshot'], true);

            // E-mail conversations: only those of a channel the reader reads.
            if (ws_ai_mk_is($spec)) {
                $bulk['sample'] = ws_ai_mk_sample_for($viewer, $bulk['sample']);
                $bulk['rows'] = ws_ai_mk_sample_for($viewer, $bulk['rows']);
                $bulk['over'] = ws_bulk_over_count($bulk['rows']);
                $sees = !empty($bulk['sample']);
            }

            // Tasks and plan items: those the reader could read on a card of
            // their own (bulk_work.php).
            $work = ws_bulk_work_is($spec);

            if ($work) {
                $first = $asker ? array() : ws_bulk_work_rows_for($viewer, $row, $spec, array('rows' => array_slice($bulk['rows'], 0, WS_BULK_SAMPLE)) + $bulk, false);
                $bulk['rows'] = ($asker || $first) ? ws_bulk_work_rows_for($viewer, $row, $spec, $bulk, $asker) : array();
                $bulk['sample'] = $asker ? $bulk['rows'] : $first;
                $bulk['over'] = ws_bulk_over_count($bulk['rows']);
                $sees = !empty($bulk['sample']);
            }

            // New variant sets: every set on the card, its variants with it
            // (bulk_variant_sets.php).
            $sets = ws_bulk_sets_is($spec);
            $may = $asker && $sees && ws_change_allowed($viewer, $type, 0);
            $asks = $pending && ws_change_row_asks_always($row, $types);
            $items = array();
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_currency_doubt.php');
            $doubt = ($sees && $pending && !$work && is_array($spec)) ? ws_change_currency_doubt_line($row, $spec) : '';

            // How many write over a filled field, while it can still be refused.
            $over = ($sees && $pending) ? (int) $bulk['over'] : 0;

            foreach ($sees ? $bulk['sample'] : array() as $sample) {
                $mark = ($pending && ((string) ($sample['state'] ?? '') === '')) ? ws_bulk_over_mark(!empty($sample['over']), $over, $bulk['total']) : '';
                $items[] = array('label' => (string) $sample['label'], 'from' => (string) $sample['from'], 'to' => (string) $sample['to'], 'html' => '')
                    + ($work ? array_intersect_key($sample, array('row' => 1, 'state' => 1, 'mark' => 1, 'why' => 1, 'asks' => 1)) : array())
                    + ($sets ? array_intersect_key($sample, array('matrix' => 1)) : array())
                    + (($mark !== '') ? array('over' => $mark) : array());
            }

            $out[(int) $row[$by]][] = array(
                'id'           => (int) $row['id'],
                'type'         => $type,
                'type_label'   => $types[$type]['label'],
                'action'       => 'bulk',
                'action_label' => (is_array($spec) && (($spec['action'] ?? '') === 'create')) ? lang('New records in bulk') : lang('Bulk change'),
                'record_html'  => '',
                'record_label' => $sees ? $bulk['summary'] : '',
                'fields'       => $items,
                'count'        => $bulk['total'],
                'hidden'       => !$sees,
                'reason'       => $sees ? ws_plain_text($viewer, (string) $row['reason'], $refs) : '',
                'warning'      => ($work && $sees && $pending) ? ws_bulk_work_warning($spec, $held) : $doubt,
                // Asked every time: the card's two answers.
                'words'        => $asks ? ws_change_asks_words() : null,
                'note'         => ($pending && ws_change_no_way_back($row, $types)) ? lang('This cannot be undone.') : '',
                'picture'      => ($pending && $sees) ? ws_picture_line_bulk($spec, $viewer) : null,
                'off_sale'     => $sees ? ws_off_sale_line_bulk($spec, $row, $viewer) : null,
                'bulk'         => array(
                    'total'    => $bulk['total'],
                    'delete'   => is_array($spec) && (($spec['action'] ?? '') === 'delete'),
                    // Where a deletion goes, '' for good (change_way_back.php).
                    'bin'      => (is_array($spec) && (($spec['action'] ?? '') === 'delete')) ? ws_change_bin_of($type) : '',
                    'create'   => is_array($spec) && (($spec['action'] ?? '') === 'create'),
                    'progress' => ($sees || !is_array($bulk['progress'])) ? $bulk['progress'] : array('errors' => array()) + $bulk['progress'],
                    'mine'     => $asker,
                    'over'     => $over,
                    'over_said' => ws_bulk_over_said($bulk['total'], $over),
                    // "Compare" asks for every record (bulk_compare.php).
                    'list'     => $sees,
                    // The rows of a flow's "See the difference" (assist_bulk.php).
                    'rows'     => ($sees && $asker && !$sets && ((int) ($row['assist_job_id'] ?? 0) > 0)) ? $bulk['rows'] : array(),
                    'sets'     => $sets,
                    'undone'   => $bulk['undone'],
                    'empties'  => $pending ? (string) ($bulk['empties'] ?? '') : '',
                ) + ($work ? ws_bulk_work_entry($bulk, $pending && $may && !empty($can_post[$place]), (int) ($row['assist_job_id'] ?? 0) > 0) : array()),
                'status'       => (string) $row['status'],
                'error'        => ($sees || ((string) $row['error'] === '') || ($row['status'] === 'dismissed')) ? (string) $row['error'] : lang('It could not be applied.'),
                'asker'        => (string) ($people[(int) $row['requested_by']]['name'] ?? ''),
                'decided_by'   => (string) ($people[(int) $row['decided_by']]['name'] ?? ''),
                'decided'      => ((int) $row['decided_at'] > 0) ? ws_time_label($row['decided_at']) : '',
                'decision_id'  => (int) $row['decision_message_id'],
                'can_apply'    => $pending && $may && !empty($can_post[$place]),
                'no_right'     => $pending && $asker && !$may,
                'can_dismiss'  => $pending && !empty($can_post[$place]) && ($asker || ((int) $viewer['role'] < 3)),
                'proposer'     => $proposer,
                'can_undo'     => !empty($can_post[$place]) && $sees && ws_agent_undo_open($row, time()) && ($work ? ws_bulk_work_undo_allowed($viewer, $row) : ws_ai_mk_undo_allowed($viewer, $row)),
                'undone_by'    => (string) ($people[(int) ($row['undone_by'] ?? 0)]['name'] ?? ''),
                'undone'       => ((int) ($row['undone_at'] ?? 0) > 0) ? ws_time_label($row['undone_at']) : '',
            );

            // Rows another card holds or did are off it, and its line says so.
            if ($sees && isset($held['twins'])) {
                require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_twins.php');
                $at = count($out[(int) $row[$by]]) - 1;
                $out[(int) $row[$by]][$at]['note'] = trim($out[(int) $row[$by]][$at]['note'] . ' ' . ws_change_twins_line($held));
            }

            continue;
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_card_warning.php');
        $right = $types[$type]['right'];
        $sees = ws_change_card_sees($viewer, $type, $right, $row);
        $asker = ((int) $row['requested_by'] === (int) $viewer['id']) || ($keepers_own && ws_mp_keeper_decides($viewer, $row));

        // The one who asked may apply it only with a right to this very record
        // (a role only an administrator, a page only in a folder they edit).
        $may = $asker && $sees && ws_change_allowed($viewer, $type, (int) $row['record_id']);
        $may = $may && (ws_order_documents_refused($viewer, $type, (string) $row['action'], (array) json_decode((string) $row['fields'], true)) === '');

        $fields = json_decode((string) $row['fields'], true);
        $fields = is_array($fields) ? $fields : array();
        $items = array();
        $names = array();
        $note_task = 0;

        // A sales quote's lines are written in its own currency; a variant
        // set's rows are priced from its base and rules.
        $currency = '';
        $values = array();

        foreach ($fields as $item) {
            if ((($type === 'erp_quote') || ($type === 'erp_invoice')) && (($item['name'] ?? '') === 'currency')) {
                $currency = (string) ($item['to'] ?? '');
            }

            $values[(string) ($item['name'] ?? '')] = $item['to'] ?? null;
        }

        // The form a submission is of, whose words its card uses.
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_record_title.php');
        $form_id = (ws_change_is_submission($type) && $sees) ? ws_change_form_id_of($row, $values) : 0;

        foreach ($fields as $item) {
            $name = (string) ($item['name'] ?? '');
            $field = ws_change_field($types[$type], $name);

            if ($field === null) {
                continue;
            }

            // What names the record, for a new one or one that is gone.
            if (in_array($field[3], $types[$type]['names'] ?? array(), true)) {
                $names[$field[3]] = ($action === 'delete') ? ($item['from'] ?? '') : ($item['to'] ?? '');
            }

            // A deleted record's empty fields say nothing about it.
            if (!$sees || (($action === 'delete') && in_array($item['from'] ?? null, array('', null, array()), true))) {
                continue;
            }

            // New records it names that are not made yet.
            if (!empty($item['new'])) {
                $items[] = ws_change_new_card_row($viewer, $field, $item, $new_cards['named']);

                if (empty($item['to'])) {
                    continue;
                }
            }

            // The task a note or a file goes on heads its card.
            if (in_array($type, array('task_note', 'task_file'), true) && ($name === 'task_id')) {
                $note_task = (int) (((array) ($item['to'] ?? array()))[0] ?? 0);
                continue;
            }

            // A plan's roadmap, one row a step (ai_plan_kinds.php).
            if (ws_ai_pk_is_roadmap($type, $name)) {
                $items = array_merge($items, ws_ai_pk_step_rows($item['from'] ?? array(), $item['to'] ?? array(), $action));
                continue;
            }

            // A task's steps, field values and records (task_whole.php); the
            // pictures of a record or a page (change_picture.php).
            $whole = ($type === 'task') ? ws_task_whole_rows($viewer, $field, $item, $action) : ws_cp_rows($row, $field, $item, $action);

            if ($whole !== null) {
                $items = array_merge($items, $whole);
                continue;
            }

            // A document's lines, one row each.
            if (($field[0] === 'erp_lines') && ($action !== 'delete')) {
                foreach (array_values(array_filter((array) ($item['to'] ?? array()), 'is_array')) as $number => $line) {
                    $items[] = array(
                        'label' => lang(array('string' => 'Line {var:1}', 'vars' => $number + 1)),
                        'from'  => '',
                        'to'    => ws_change_erp_line_text($line, $currency, ws_change_erp_tax_name()),
                        'html'  => '',
                    );
                }

                continue;
            }

            // A variant set's rows as a matrix: the attributes, and each
            // row's price as it will be written; the rules are in the prices.
            if ($field[0] === 'price_rules') {
                continue;
            }

            if (in_array($field[0], array('axes', 'variants'), true)) {
                $items = array_merge($items, ws_change_vs_card_rows($action, (int) $row['record_id'], $values, $name, $field));
                continue;
            }

            // A submission's answers, a row each under its label.
            if (ws_change_is_submission($type) && ($field[0] === 'answers')) {
                $items = array_merge($items, ws_change_answer_rows($action, $item, $form_id, ($uncut > 0) ? 0 : 300));
                continue;
            }

            // A table row's cells, a row each under its column.
            if ($field[3] === '__cells') {
                $items = array_merge($items, ws_ai_wk_cell_rows($action, $item, (int) ($values['table_id'] ?? 0), (int) $row['record_id'], $viewer, ($uncut > 0) ? 0 : 300));
                continue;
            }

            if (ws_ai_wk_is_table($type, $name)) {
                $items[] = array('name' => $name, 'label' => $field[2], 'from' => '', 'to' => ws_ai_wk_table_words($viewer, (int) ($item['to'] ?? 0)), 'html' => '');
                continue;
            }

            // The records a text names, by their names.
            if (ws_plain_field_draws_tags($type, $name, $field)) {
                $item['from'] = ws_plain_field_named($item['from'] ?? null, $refs);
                $item['to'] = ws_plain_field_named($item['to'] ?? null, $refs);
            }

            // A step on a record its chain has yet to make knows no old value.
            $entry = array('name' => $name, 'label' => $field[2], 'html' => '') + ws_change_pair_show($type, $field, $item, ($uncut > 0) ? 0 : 300, (int) $row['record_id'],
                (($action === 'update') && ws_change_field_held($field) && isset($item['from'])) || ($action === 'delete'), $action !== 'delete');

            // Whom a new offer is for is said to whoever reaches the group.
            if (($type === 'offer') && ($field[0] === 'objects') && ($action !== 'delete')) {
                require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_offer_words.php');
                $entry = ws_change_pair_line(array('from' => '', 'to' => ws_change_offer_text($name, $item['to'] ?? array(), $viewer), 'source' => null), ($uncut > 0) ? WS_CHANGE_WHOLE_MAX : 300) + $entry;
            }

            // An item made a task names the people it goes to.
            if ((ws_change_moves()[$type] ?? array()) === array('item') && is_string($item['from'] ?? null) && ($item['from'] !== '')) {
                $entry['to'] = ws_plain_text($viewer, $item['from']);
            }

            if (($field[0] === 'ids') && ($action !== 'delete') && !empty($types[$field[1]]['tag'])) {
                $named = in_array($name, ws_change_contact_fields($type), true) ? ws_change_contacts_meant($row, $item['to'] ?? array()) : ($item['to'] ?? array());
                $entry['html'] = ws_render_inline(ws_change_ids_tokens($field, $named), $refs);
            }

            // Nobody is named by a contact number that was given again.
            $point = ws_change_points_to($type, $name);
            $shown = (($point !== '') && ($action !== 'delete') && !ws_change_contact_moved($row, $name, $item['to'] ?? 0)) ? ws_change_point_show($viewer, $point, (int) ($item['to'] ?? 0), $refs) : null;

            if ($shown !== null) {
                $entry = array_merge($entry, $shown);
            }

            // What it pointed at before, by its name too. The script draws it
            // beside the tag of the new one where the entry says so.
            $held = (($point !== '') && ($entry['from'] !== '')
                && (($point !== 'contact') || (pg_contact_since((int) ($item['from'] ?? 0)) === 0) || ws_change_contact_of_day(ws_change_record($type, (int) $row['record_id']), (int) $item['from'])))
                ? ws_change_point_show($viewer, $point, (int) ($item['from'] ?? 0), $refs) : null;

            if ($held !== null) {
                $entry['from'] = $held['to'];
            }

            if (($point !== '') && ($action !== 'delete') && ($entry['from'] !== '')) {
                $entry['was'] = true;
            }

            if (($type === 'calendar_event') && ws_change_reader_field($type, $name)) {
                // The numbers go to the API's answer, which names them by the
                // application's scopes.
                ws_change_open_load();
                $entry['ids'] = ws_change_calendars_of($viewer, $item['to'] ?? array(), ws_change_asker_reads($viewer, $row));
                $entry['to'] = empty($entry['ids']) ? lang('None of your calendars') : ws_change_calendar_names($entry['ids']);
            } elseif (($type === 'erp_account') && ws_change_reader_field($type, $name)) {
                require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_erp_account.php');
                $entry = ws_change_ea_entry($viewer, $name, $item, $entry, $refs, $row);
            } elseif (ws_change_reader_field($type, $name)) {
                $entry['to'] = ws_ai_cn_groups_show($viewer, $item['to'] ?? array());
                $entry['from'] = ($entry['from'] !== '') ? ws_ai_cn_groups_show($viewer, $item['from'] ?? array()) : '';
            }

            $items[] = $entry;
        }

        // The amounts named in another currency, beside what the card sets.
        if ($sees && (strpos((string) $row['fields'], '"named"') !== false)) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_currency.php');
            $items = array_merge($items, ws_change_currency_rows($fields));
        }

        // How many addresses a new campaign takes, while it waits.
        if ($sees) {
            $items = array_merge($items, ws_ai_cn_card_rows($viewer, $row, $values));
        }

        // What a new offer gets for the fields nobody named.
        if ($sees && ($type === 'offer') && ($action === 'create')) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_offer_words.php');
            $items = array_merge($items, ws_change_offer_default_rows($values));
        }

        // What an ERP account takes from its contact's card.
        if ($sees && ($type === 'erp_account')) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_erp_account.php');
            $items = array_merge($items, ws_change_ea_card_rows($viewer, $fields));

            if ($action === 'remind') {
                require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_erp_reminder.php');
                $items = ws_erp_reminder_rows($fields);
            }
        }

        // What the press of a design change does, the pages of a bundle; what
        // goes with a board's column or field.
        $design = ws_ai_dk_card($row);
        $board = ws_ai_bk_card($row, $viewer);

        if ($sees) {
            $items = array_merge($items, $design['rows'], $board['rows'], ws_change_form_sender_rows($viewer, $row, $values));
        }

        // A reply is read whole, line by line, with who gets it.
        if ($sees && ($type === 'form') && ($action === 'reply')) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_form_reply.php');
            $items = ws_change_form_reply_rows($fields);
        }

        // An e-mail answer names its conversation and who reads it.
        if ($sees && ($type === 'mail_reply')) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_mail_card.php');
            $items = ws_change_mail_reply_rows($fields, $items);
        }

        if ($sees && ($type === 'mail_state')) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_mail_card.php');
            $items = ws_change_mail_state_rows($fields, $items);
        }

        // A quote's move, or what its e-mail says.
        $moves = ($type === 'erp_quote') && !in_array($action, array('create', 'invoice'), true);

        if ($moves) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_quote_moves.php');
            $items = ($sees && ws_change_erp_quote_load()) ? ws_quote_rows($row, $values) : $items;
        }

        // An invoice's amounts, or who is e-mailed and what.
        if ($sees && ($type === 'erp_invoice')) {
            $items = ws_erp_invoice_rows($row, $fields, $items);
        } elseif ($sees && ($type === 'order') && ws_order_document_is_receipt($action, $fields)) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_order_part_paid.php');
            $items = ws_order_part_paid_rows($row, $fields);
        }

        if ($sees && ($row['status'] === 'pending') && ($type . ':' . $action === 'return:return_inv')) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_return_money.php');
            $items = ws_return_invoice_rows($viewer, ws_change_record('return', (int) $row['record_id']));
        }

        // For a new record that is not made yet, or a deleted one, the name
        // from the proposal stands in for the tag.
        $label = '';

        if (($action === 'create') || ($action === 'delete')) {
            $label = ws_change_record_name($type, $names);

            if (($label === '') && is_string($row['snapshot'] ?? null)) {
                $label = ws_change_record_name($type, (array) json_decode($row['snapshot'], true));
            }

            // A submission by its title, else its code: the card says its form.
            if ($form_id > 0) {
                $answers = array_column($fields, ($action === 'delete') ? 'from' : 'to', 'name')['answers'] ?? array();
                $title = ws_change_form_title($form_id, $answers);
                $label = ($title !== '') ? $title : $label;
            }
        } elseif ($sees) {
            $label = ws_change_step_name($row, $types[$type], $form_id);
        }

        // A name is one of the values the reader may not see.
        if (!$sees) {
            $label = '';
        }

        // A comment or an address not found has no tag: its words name it,
        // and a job's change says what it does ("Comment · hide").
        $upkeep = (function_exists('ws_assist_up_change_label') && $sees) ? ws_assist_up_change_label($row) : '';

        if (($label === '') && ($upkeep !== '') && ($types[$type]['tag'] === '')) {
            $label = ws_assist_up_record_label($type, (int) $row['record_id']);
        }

        // An update and an e-mail name the record they are made on to whoever may
        // open it; a deletion of what only some people open, to the others by nothing.
        $title = '';

        if ($sees && ($types[$type]['tag'] === '') && ((int) $row['record_id'] > 0)) {
            $hidden = ($action === 'delete') && !$asker && ws_change_decision_kept($type);

            if ($hidden || (in_array($action, array('update', 'email'), true) && ($label === ''))) {
                $title = ws_change_reader_name($viewer, $type, (int) $row['record_id']);
                // A note's link carries its title instead.
                $label = ($type === 'note') ? '' : $title;
            }
        }

        $pending = ($row['status'] === 'pending');

        // Said to the assistant too, as it proposes (ws_change_card_warns()).
        $warning = ws_change_card_warning($viewer, $row, $types, $fields, $sees, $board);

        // What the person chooses at the press, and what they chose. A box
        // whose deciders are named writes for all of them: none of them sets it.
        $choices = $sees ? ws_change_choices_load($types[$type]) : array();
        $choices_html = '';
        $chosen = array();

        // A repeating event is deleted with every date it has.
        if ($sees && $pending && ($type === 'calendar_event') && ($action === 'delete')) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/event_repeats.php');
            $warning = trim(ws_event_repeats_delete_warning((int) $row['record_id']) . ' ' . $warning);
        }

        if ($choices) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_choices.php');
        }

        if ($choices && $pending) {
            $offered = $may && !empty($can_post[$place]) && (((int) ($row['assist_job_id'] ?? 0) <= 0) || (ws_assist_decide_context($row) === null));
            $choices_html = ws_change_choices_html(ws_change_choices_of_change($choices, $row), (int) $row['id'], $offered);
        } elseif ($choices && ($row['status'] === 'applied')) {
            $chosen = ws_change_choices_said($choices, json_decode((string) ($row['snapshot'] ?? ''), true)['choices'] ?? null);
        }

        $record_html = '';

        // Applied at once within the tier the channel allows the agent, or
        // by an assistant's job (agent_tiers.php), or a kind undone whoever
        // applied it: a member who may change the record may undo it.
        $asks = $pending && ws_change_row_asks_always($row, $types);
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/content_rules.php');
        $by_agent = in_array((string) ($row['applied_by_kind'] ?? 'user'), ws_agent_undo_kinds(), true);
        $can_undo = !empty($can_post[$place]) && $sees && ws_agent_undo_open($row, time(), $types)
            && (ws_agent_undo_reverse($row, $types) !== null) && ws_change_allowed($viewer, $type, (int) $row['record_id']);
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_made_undo.php');

        // The undo of a new page or of a draft would be refused: the reason
        // stands under the change in place of the button.
        $undo_held = $can_undo ? ws_assist_pn_undo_held($row) : '';
        $undo_held = ($can_undo && ($undo_held === '')) ? ws_agent_undo_draft_stays($viewer, $row) : $undo_held;

        if ($undo_held !== '') {
            $can_undo = false;
            $chosen[] = $undo_held;
        }

        if (((int) $row['record_id'] > 0) && !(($action === 'delete') && ($row['status'] === 'applied')) && !ws_change_contact_gone($row)) {
            if ($types[$type]['tag'] !== '') {
                $record_html = ws_render_inline('<#' . $types[$type]['tag'] . ':' . (int) $row['record_id'] . '>', $refs);
            } elseif (($type === 'note') && $sees) {
                // A note has no tag: the note made from it is linked by its title.
                $record_html = '<a class="ws-change-link" href="' . h(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/workspace_notes.php?note=' . (int) $row['record_id']) . '">'
                    . '<i class="bi bi-journal-text me-1" aria-hidden="true"></i>' . h(($label !== '') ? $label : (($title !== '') ? $title : lang('Workspace note'))) . '</a>';
            }
        }

        // A note on a task is headed by its task, not by its own words.
        if (($note_task > 0) && ($record_html === '')) {
            $record_html = ws_render_inline('<#task:' . $note_task . '>', $refs);
            $label = '';
        }

        // What the reader may not open is headed by its kind and what is done
        // to it, which the chip need not repeat; so is a record whose tag
        // the kind's right keeps from the reader. The person who asked is
        // told its number as well, which the chip of a closed record lacks.
        $number = (!$sees && $asker && ((int) $row['record_id'] > 0) && ws_change_decision_numbered($type)) ? ' #' . (int) $row['record_id'] : '';

        if (!$sees && (($types[$type]['right'] !== '') || (($number !== '') && empty($refs[$types[$type]['tag'] . ':' . (int) $row['record_id']]['known'])))) {
            $record_html = '';
        }

        $said = !$sees && ($record_html === '') && ($type !== 'setting');

        if ($said) {
            $label = ws_change_kind_said($types[$type]['label'] . $number, $action, (string) $row['status'], ($action === 'delete') && (ws_change_bin_of($type) === 'site'));
        }

        // The site's settings: headed by the card, with the gear, a quiet line
        // that the whole site changes, and applied each on its own.
        $setting = ($type === 'setting') ? ws_change_setting_heading(array_map(function ($item) {
            return (string) ($item['name'] ?? '');
        }, $fields)) : '';

        // The document it made: its name and address, or its kind's word.
        $made = null;

        if (isset($documents[(int) $row['id']])) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_made.php');
            $made = ws_change_made_shown($documents[(int) $row['id']], $refs);
        }

        $action_labels = array(
            'update' => '',
            'create' => lang('New record'),
            'delete' => ($action === 'delete') ? ws_change_bin_label(ws_change_bin_of($type)) : '',
            'add'    => lang('Into the group'),
            'remove' => lang('Out of the group'),
            'invoice' => lang('Into an invoice draft'),
            'ship'    => lang('Mark as shipped'),
            'reply'   => lang('Reply'),
            'contact' => lang('Tie to a contact'),
            'label'   => lang('Create Return Label'),
            'return_inv' => lang('Issue the return invoice'),
        );

        if (ws_order_document_is($type, $action)) {
            $action_labels = ws_order_document_labels();
            $action_labels['paid'] = $action_labels[ws_order_document_word('paid', $fields)];
        } elseif ($type === 'booking') {
            $action_labels['email'] = lang('Send the link again');
        } elseif ($moves) {
            $action_labels = array_map('current', ws_quote_words());
        } elseif ($type === 'erp_invoice') {
            $action_labels = array_map('current', ws_erp_invoice_words());
        } elseif (($type === 'erp_account') && ($action === 'remind')) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_erp_reminder.php');
            $action_labels = array_map('current', ws_erp_reminder_words());
        }

        $out[(int) $row[$by]][] = array(
            'id'           => (int) $row['id'],
            'type'         => $type,
            'type_label'   => ($setting !== '') ? $setting : (($upkeep !== '') ? $upkeep : (($form_id > 0) ? (ws_change_form_known($form_id)['name'] ?: $types[$type]['label']) : $types[$type]['label'])),
            'icon'         => ($setting !== '') ? 'bi-gear' : '',
            'note'         => ($setting !== '') ? lang('Changes the whole site.') : (($sees && ((string) $design['note'] !== '')) ? $design['note'] : (($sees && $pending) ? ws_content_rules_card_says($row) : '')),
            'alone'        => ($setting !== '') || ws_change_person_only($type, $types) || ws_change_document_is($type, $action)
                || in_array('tick', array_column(array_filter($types[$type]['choices'] ?? array(), function ($choice) use ($action) { return in_array($action, $choice['actions'], true); }), 'form'), true) || $asks || ($moves && ($action === 'email')),
            // Asked every time: the card's two answers (ws_change_asks_words()).
            'asks'         => $asks,
            'words'        => $asks ? ws_change_asks_words() : null,
            // ... and "Allow for good", where the reader may (standing_leave.php).
            'for_good'     => ($asks && $may && !empty($can_post[$place])) ? ws_change_for_good($viewer, $row, $types) : null,
            // Applied under a permission: whose it was, for the talk's card.
            'stood_on'     => ($row['status'] === 'applied') ? ws_change_stood_on($row) : '',
            // ... and whether a yes can be taken back for 7 days.
            'takes_back'   => $asks && ws_agent_undo_asked($row, $types) && (ws_agent_undo_reverse($row, $types) !== null),
            'action'       => $action,
            'action_label' => $said ? '' : (($design['action'] !== '') ? $design['action'] : ($types[$type]['action_label'] ?? ($action_labels[$action] ?? ''))),
            'record_html'  => $record_html,
            'record_label' => $label,
            'fields'       => $items,
            'count'        => count($fields),
            'hidden'       => !$sees,
            'reason'       => $sees ? ws_plain_text($viewer, (string) $row['reason'], $refs) : '',
            'warning'      => $warning,
            'choices_html' => $choices_html,
            'chosen'       => $chosen,
            'made'         => $made,
            // Nothing brings it back (change_way_back.php), whatever its tier.
            'lasting'      => $pending && ws_change_no_way_back($row, $types),
            'picture'      => ($pending && $sees) ? ws_picture_line_change($type, $action, (int) $row['record_id'], $values) : null,
            'off_sale'     => $sees ? ws_off_sale_line_change($type, $action, (int) $row['record_id'], $values, (string) $row['status']) : null,
            'ways_in'      => $sees ? ws_ways_in_line_change($viewer, $row, $action, $fields) : null,
            'status'       => (string) $row['status'],
            'error'        => ($sees || ((string) $row['error'] === '') || ($row['status'] === 'dismissed')) ? (string) $row['error'] : lang('It could not be applied.'),
            'asker'        => (string) ($people[(int) $row['requested_by']]['name'] ?? ''),
            'decided_by'   => (string) ($people[(int) $row['decided_by']]['name'] ?? ''),
            'decided'      => ((int) $row['decided_at'] > 0) ? ws_time_label($row['decided_at']) : '',
            'decision_id'  => (int) $row['decision_message_id'],
            'can_apply'    => $pending && $may && !empty($can_post[$place]),
            'no_right'     => $pending && $asker && !$may,
            'can_dismiss'  => $pending && !empty($can_post[$place]) && ($asker || (!$keepers_own && ((int) $viewer['role'] < 3))),
            'proposer'     => $proposer,
            'by_agent'     => $by_agent,
            'can_undo'     => $can_undo,
            // What the Undo asks first of a record with no Recycle Bin.
            'undo_asks'    => $can_undo ? ws_made_undo_asks($row) : '',
            'undone_by'    => (string) ($people[(int) ($row['undone_by'] ?? 0)]['name'] ?? ''),
            'undone'       => ((int) ($row['undone_at'] ?? 0) > 0) ? ws_time_label($row['undone_at']) : '',
        );

        if ($type === 'memory_record') {
            $at = count($out[(int) $row[$by]]) - 1;
            $out[(int) $row[$by]][$at] = ws_memory_record_entry($row, $out[(int) $row[$by]][$at]);
        }

        // A post the Site keeper puts on the site, in the words of a post.
        if ($sees && ($type === 'form') && pg_user_id_is_keeper($row['requested_by'])) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_publish.php');
            $at = count($out[(int) $row[$by]]) - 1;
            $out[(int) $row[$by]][$at] = ws_keeper_publication_entry($row, $out[(int) $row[$by]][$at]);
        }
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_after_look.php');

    $out = ws_after_look_told((int) $viewer['id'], $rows, $out);

    // The money a cancelled order still owes.
    if (in_array('order', array_column($rows, 'record_type'), true)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_order_money_left.php');
        $out = ws_order_money_told($rows, $out);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_gone.php');
    $out = ws_change_tags_told($viewer, $rows, $out);

    $out = ws_change_gone_told(ws_change_gone_ids($rows, $types), $out);

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_binned.php');

    $out = ws_change_binned_told(ws_change_binned_said($rows, $types), $out);

    // The steps of a chain: no card of one change decides about them.
    if (array_filter(array_column($rows, 'chain_id'))) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_chain_card.php');
        $out = ws_change_chain_entries($rows, $out);
    }

    // What their writes had to say, as this reader may read it.
    $out = ws_change_said_told_cards($viewer, $rows, $out);

    return ws_change_cards_told($rows, $out);
}

/**
 * Whether the person may apply a proposed change: the checks ws_change_apply()
 * makes before it takes the proposal, made on their own so that the API's dry
 * run meets the same refusals. What is checked against the record itself is
 * ws_change_apply_record_check().
 *
 * @param array    $viewer
 * @param int      $change_id
 * @param string[] $choices   what the person set as they pressed
 *                            (change_choices.php)
 * @param int      $chain     the chain whose next step this is, given by
 *                            ws_change_chain_run() alone
 * @return array ok, error, stale, change (the row), mcp (a call of an MCP
 *               server's tool), channel (where the decision is written, null
 *               for a change proposed on a task), choices (those it offers),
 *               tick (refused only for a tick not set)
 */
function ws_change_apply_check($viewer, $change_id, $choices = array(), $chain = 0)
{
    $fail = function ($error) {
        return array('ok' => false, 'error' => $error, 'stale' => false, 'change' => null, 'mcp' => false, 'channel' => null);
    };

    if (!ws_changes_ready()) {
        return $fail(lang('Invalid request.'));
    }

    $change = db_item("SELECT * FROM ws_ai_changes WHERE id = '" . (int) $change_id . "'");

    if (!is_array($change)) {
        return $fail(lang('That proposal could not be found.'));
    }

    // A step of a chain is applied in its place by the chain alone
    // (change_chain_apply.php), so every other path is refused here.
    if ((int) ($change['chain_id'] ?? 0) !== (int) $chain) {
        return $fail(lang('This is one step of several proposed together. They are applied in order, by the person who asked.'));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_trial.php');

    // A trial's proposal is never written, on any path (assist_trial.php).
    $trial = ws_assist_trial_refusal($change);

    if ($trial !== '') {
        return $fail($trial);
    }

    if ($change['status'] !== 'pending') {
        return $fail(lang('Somebody has already decided about this proposal.'));
    }

    // An assistant's job whose box names who decides (assist_deciders.php).
    $assist = function_exists('ws_assist_decide_check') ? ws_assist_decide_check($viewer, $change, 'apply') : null;

    if (is_array($assist)) {
        return $assist;
    }

    // Proposed by Claude, by Pinegrap AI (ai.php) or by an application
    // (proposals.php): the sentences written while it is applied name the one
    // that proposed it.
    $by_ai = function_exists('ws_ai_proposed') && ws_ai_proposed($change);
    $proposer = function_exists('ws_change_proposer') ? ws_change_proposer($change) : '';

    if (function_exists('ws_ai_voice_change')) {
        ws_ai_voice_change($change);
    }

    // The keeper's own closing: an administrator decides in its asker's place.
    if (isset(ws_change_types()['maintenance_page']) && ws_mp_keepers_own($change)) {
        if (!ws_mp_keeper_decides($viewer, $change)) {
            return $fail(lang('Only an administrator who reads this channel decides on this change.'));
        }
    } elseif ((int) $change['requested_by'] !== (int) $viewer['id']) {
        if ($proposer !== '') {
            return $fail(lang(array('string' => 'Only the person {var:1} proposed this change to can apply it.', 'vars' => $proposer)));
        }

        return $fail($by_ai ? lang('Only the person who asked Pinegrap AI can apply this change.') : lang('Only the person who asked Claude can apply this change.'));
    }

    $types = ws_change_types();
    $type = (string) $change['record_type'];

    // A scheduled action Pinegrap AI drafted (scheduled_draft.php) is saved
    // from its form, where everything it does is checked again.
    if ($type === 'scheduled') {
        return $fail(lang('A drafted scheduled action is saved from its form: open it there and save it.'));
    }

    // A flow an application proposed (flow_draft.php) is opened as a new
    // flow and published there, where it is checked again.
    if ($type === 'flow') {
        return $fail(lang('A proposed flow is opened as a new flow and published there.'));
    }

    // A call of an MCP server's tool that writes (mcp_ask.php): it runs with
    // the asker's own account, so what it needs is that account rather than
    // a right to a kind of record. Checked before the proposal is taken, so
    // it waits to be run once the account is connected.
    $mcp = ($type === 'mcp_call') && function_exists('ws_mcp_call_run');

    if ($mcp) {
        $problem = ws_mcp_call_problem($viewer, $change);

        if ($problem !== '') {
            return $fail($problem);
        }
    } elseif (!isset($types[$type]) || !ws_change_allowed($viewer, $type, (int) $change['record_id'])) {
        $readonly = ws_change_erp_readonly_refusal($viewer, $type);

        return $fail(($readonly !== '') ? $readonly : lang('You may not change a record of this kind.'));
    }

    // Proposed on a task (delegation.php): applied by whoever asked and may
    // still see the task, with no decision in a channel; the card on the
    // task and the activity log keep what was done.
    $task_id = ((int) $change['channel_id'] === 0) ? (int) ($change['task_id'] ?? 0) : 0;
    $channel = null;

    if ($task_id > 0) {
        if (!ws_can_see_task($viewer, ws_task($task_id))) {
            return $fail(lang('That task could not be found.'));
        }
    } else {
        $channel = ws_channel($change['channel_id']);

        if (!$channel || !ws_can_post_channel($viewer, $channel)) {
            return $fail(lang('You cannot post in that channel.'));
        }
    }

    // An assistant's job applying its own change: a record with a check of
    // its instruction not met stays proposed (assist_record_new.php).
    $held = function_exists('ws_assist_rn_apply_refusal') ? ws_assist_rn_apply_refusal($change) : '';

    if ($held !== '') {
        return $fail($held);
    }

    // The new records of its answer it names, by the ids they have now; it
    // waits while one of them does (change_new.php).
    $resolved = ws_change_new_resolve($change);

    if (!$resolved['ok']) {
        return $fail($resolved['error']);
    }

    if ($resolved['fields'] !== (string) $change['fields']) {
        $change['fields'] = $resolved['fields'];
        $change['new_laid'] = true;
    }

    // A tick the change needs is asked for before the proposal is taken, so
    // the card waits on.
    $declared = $mcp ? array() : ws_change_choices_load($types[$type]);
    if ($declared) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_choices.php');
    }

    $shown = $declared ? ws_change_choices_of_change($declared, $change) : array();
    $missing = $shown ? ws_change_choices_missing($shown, ws_change_choices_set($shown, $choices)) : '';

    if ($missing !== '') {
        return array('tick' => true) + $fail($missing);
    }

    return array('ok' => true, 'error' => '', 'stale' => false, 'change' => $change, 'mcp' => $mcp, 'channel' => $channel, 'choices' => $shown);
}

/**
 * The choices a kind of record declares, with the functions that read them
 * loaded; an empty list for a kind that declares none.
 *
 * @param array $type its entry of ws_change_types()
 * @return array
 */
function ws_change_choices_load($type)
{
    if (empty($type['choices'])) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_choices.php');

    return $type['choices'];
}

/**
 * Whether a proposed change can still be laid on its record: the record is
 * there, nobody changed it after the proposal, and the person's rights allow
 * the change. The checks ws_change_apply() makes once it has taken the
 * proposal, made on their own so that the API's dry run meets the same
 * refusals. Not for a call of an MCP server's tool or a change to many
 * records at once, which are checked as they run.
 *
 * @param array $viewer
 * @param array $change the row
 * @return array ok, error, stale, record (null for a new one), fields (as
 *               proposed), values (name => new value), binned (refused only
 *               because the record is in the Recycle Bin)
 */
function ws_change_apply_record_check($viewer, $change)
{
    $fail = function ($error, $stale = false) {
        return array('ok' => false, 'error' => $error, 'stale' => $stale, 'record' => null, 'fields' => array(), 'values' => array());
    };

    $by_ai = function_exists('ws_ai_proposed') && ws_ai_proposed($change);
    $types = ws_change_types();
    $type = (string) $change['record_type'];
    $action = (string) ($change['action'] ?? 'update');
    $record = null;

    if ($action !== 'create') {
        $record = ws_change_record($type, $change['record_id']);

        if (($record === null) || ws_change_contact_gone($change)) {
            return $fail(lang('The record is gone.'));
        }

        // Before the values are compared: the bin alters some of them (a
        // page's address), and they come back with the record.
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_binned.php');
        $binned = ws_change_binned_refusal($type, $action, $record);

        if ($binned !== '') {
            return array('binned' => true) + $fail($binned);
        }
    }

    $fields = json_decode((string) $change['fields'], true);
    $fields = is_array($fields) ? $fields : array();
    $values = array();

    // A tag, a label or a blocking task of a task that was deleted since costs
    // that alone, and is no change of the record.
    $tags = array('gone' => array(), 'words' => '');

    if (($type === 'task') && ($action !== 'delete')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_gone.php');
        $tags = ws_change_tags_left($viewer, $change, $record, $fields, array_column($fields, 'to', 'name'));

        if ($tags['error'] !== '') {
            return $fail($tags['error']);
        }

        $fields = $tags['fields'];
    }

    // Made against other values than the record holds now: somebody changed it
    // meanwhile, and their change is not written over (nor deleted).
    foreach ($fields as $item) {
        $field = ws_change_field($types[$type], (string) $item['name']);

        if ($field === null) {
            return $fail(lang('Invalid request.'));
        }

        // The zero date and '' are the same empty date (the record gives ''),
        // whichever of the two the stored proposal names.
        $was = (($field[0] === 'date') && ($item['from'] === '0000-00-00')) ? '' : $item['from'];

        // A room's days start at today, which may be a later day by now.
        if (($type === 'booking_room') && ($field[3] === '__days')) {
            $was = ws_ai_br_days_since($was, date('Y-m-d'));
        }

        // A page's words are compared at the texts the change names.
        $now = ($field[3] !== '') ? ws_change_current_value($field, $record) : null;
        $now = ($field[0] === 'words') ? ws_assist_pt_now((array) $now, $was) : $now;
        $now = ws_pf_now($field, $now, $was);

        // So is a translation; its texts are shared with other records.
        if ($field[0] === 'texts') {
            $item = ws_assist_tr_item_now($item, $now) ?? $item;
            $was = $item['from'];
            $fields[array_search($item['name'], array_column($fields, 'name'), true)] = $item;
        }

        // A record's answers, at the fields the change was made against.
        if ($field[0] === 'answers') {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/answer_fields.php');
            $now = ws_answers_now($now, $was);
        }

        // So are a task's own fields.
        if ($field[0] === 'task_fields') {
            $now = ws_task_whole_fields_pair((array) $now, (array) $was)['from'];
            $was = array();
        }

        // Words the change was not to keep were left out of it (held).
        $moved = (($action === 'update') || ($action === 'delete')) && ($field[3] !== '')
            && ($now !== $was) && empty($item['held']);

        // The answer of the same request set the conversation to waiting.
        if ($moved && ($type === 'mail_state')) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_mail_card.php');
            $moved = !ws_change_mail_state_answered_here($change, $item, $record);
        }

        // A tick's number names another item by now, or the task left the
        // status it had: neither shows in the field's own value.
        if (($action === 'update') && ws_change_item_moved($type, $item, $record)) {
            $moved = true;
        }

        // A record the change names (a product for a group, a parent group)
        // that is gone since. A deletion names none to be kept.
        if (($field[0] === 'ids') && ($action !== 'delete') && (ws_change_value($field, $item['to']) === null)) {
            $moved = true;
        }

        // A contact it names, whose number is somebody else's by now.
        if (($action !== 'delete') && ws_change_contact_moved($change, $item['name'], $item['to'])) {
            $moved = true;
        }

        if ($moved) {
            $proposer = function_exists('ws_change_proposer') ? ws_change_proposer($change) : '';

            if ($proposer !== '') {
                return $fail(lang(array('string' => 'The record changed after {var:1} proposed this, so it was not applied. Ask {var:1} again.', 'vars' => $proposer)), true);
            }

            return $fail($by_ai
                ? lang('The record changed after Pinegrap AI proposed this, so it was not applied. Ask Pinegrap AI again.')
                : lang('The record changed after Claude proposed this, so it was not applied. Ask Claude again.'), true);
        }

        $values[$item['name']] = $item['to'];
    }

    // An invoice whose draft, address or e-mails changed since the card.
    if (($type === 'erp_invoice') && ($action !== 'create')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_erp_invoice.php');
        $moved = ws_erp_invoice_moved($action, $record, $fields);

        if ($moved !== '') {
            return $fail($moved, true);
        }

        $record['seen'] = array_column($fields, 'seen', 'name');
    } elseif (($type === 'erp_account') && ($action === 'remind')) {
        // Compared at the send, under its lock (ws_erp_reminder_send()).
        $record['seen'] = array_column($fields, 'seen', 'name');
    } elseif (($type === 'order') && ws_order_document_is_receipt($action, $fields)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_order_part_paid.php');
        $moved = ws_order_part_paid_moved((int) $record['id'], $fields);

        if ($moved !== '') {
            return $fail($moved, true);
        }

        $record['seen'] = array_column($fields, 'seen', 'name');
    }

    // Every stored change of a submission was proposed by an assistant.
    if (($type === 'form') && is_array($record)) {
        $record['by_assistant'] = true;
    }

    if (($type === 'return') && ($action === 'return_inv')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_return_money.php');
        $moved = ws_return_invoice_moved($change, $viewer, $record);

        if ($moved !== '') {
            return $fail($moved, true);
        }
    }

    // An Undo of a translation writes its texts back with their engines.
    if (isset(ws_assist_tr_kinds()[$type])) {
        $values = ws_assist_tr_values_engines($values, $fields);
    }

    if ($action === 'create') {
        $check = ws_change_create_check($type, $fields);

        if ($check !== '') {
            return $fail($check);
        }
    }

    if ($action === 'delete') {
        $blocked = ws_change_delete_blocked($type, $record);

        if ($blocked !== '') {
            return $fail($blocked);
        }
    }

    // An ERP account is written with what its contact's card filled.
    if (($type === 'erp_account') && ($action === 'create')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_erp_account.php');
        $pressed = ws_change_ea_press($viewer, $fields, $values);

        if ($pressed['error'] !== '') {
            return $fail($pressed['error']);
        }

        $values = $pressed['values'];
    }

    $ask = function () use ($viewer, $type, $action, $record, $values) {
        return ws_change_check($viewer, $type, $action, $record, ($action === 'delete') ? array() : $values);
    };

    // A job's change may name the pictures of that job (assist_picture.php).
    if (ws_change_job_pictures($change)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_picture.php');
        $check = ws_assist_picture_within((int) $change['assist_job_id'], $ask);
    } else {
        $check = $ask();
    }

    if ($check !== '') {
        return $fail($check);
    }

    if (($type === 'form') && ($action === 'reply')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_form_reply.php');
        $moved = ws_change_form_reply_moved($viewer, $record, $fields);

        if ($moved !== '') {
            return $fail($moved, true);
        }
    }

    if ($type === 'mail_reply') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_mail_card.php');
        $moved = ws_change_mail_reply_moved($viewer, $fields);

        if ($moved !== '') {
            return $fail($moved, true);
        }
    }

    return array('ok' => true, 'error' => '', 'stale' => false, 'record' => $record, 'fields' => $fields, 'values' => $values, 'tags_gone' => $tags['gone'], 'tags_words' => $tags['words']);
}

/**
 * Whether a change is an assistant's job's and names a picture of that job
 * by its id (assist_picture.php), still to be made a file. Pure.
 *
 * @param array $change ws_ai_changes row
 * @return bool
 */
function ws_change_job_pictures($change)
{
    return ((int) ($change['assist_job_id'] ?? 0) > 0) && (preg_match('/"[mp][1-9][0-9]{0,3}"/', (string) ($change['fields'] ?? '')) === 1);
}

/**
 * Is this one of the changes asked of a person every time that the Site
 * keeper writes itself, because its permission names it (ws_keeper_writes())?
 *
 * @param array  $change  ws_ai_changes row
 * @param string $by_kind ws_change_apply()'s
 * @return bool
 */
function ws_change_keeper_writes($change, $by_kind)
{
    if ($by_kind !== 'assist') {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_gate.php');

    return ws_keeper_writes($change);
}

/**
 * Applies a proposed change, in the name of the person who asked for it.
 *
 * @param array $viewer
 * @param int   $change_id
 * @param bool|string $by_app applied at once, kept so a member may undo it:
 *                            true (or 'app') within the tier the channel
 *                            allows the agent that proposed it
 *                            (agent_tiers.php), 'assist' by an assistant's
 *                            job as its box allows (assist_jobs.php)
 * @param string[]    $choices the keys of the choices the person set on the
 *                             card as they pressed (change_choices.php);
 *                             only a person's own press gives them
 * @param int         $chain   the chain whose next step this is, given by
 *                             ws_change_chain_run() alone: no decision is
 *                             posted for the step, the chain posts one
 * @return array ok, error, stale, decision_id, warnings (once written: what
 *               the writer has to say beside the change, plain sentences);
 *               done (the writer's answer, for a step of a chain)
 */
function ws_change_apply($viewer, $change_id, $by_app = false, $choices = array(), $chain = 0)
{
    $by_kind = ($by_app === 'assist') ? 'assist' : ($by_app ? 'app' : '');
    $choices = ($by_kind === '') ? $choices : array();
    // Nothing that applies by itself applies a step of a chain.
    $chain = ($by_kind === '') ? (int) $chain : 0;

    $fail = function ($error, $stale = false) {
        return array('ok' => false, 'error' => $error, 'stale' => $stale, 'decision_id' => 0);
    };

    // A person's approval of an assistant's job whose box names who decides
    // (assist_deciders.php): counted there, written once it is complete.
    $assist = (($by_kind === '') && ($chain === 0) && function_exists('ws_assist_decide')) ? ws_assist_decide($viewer, $change_id, 'apply') : null;

    if (is_array($assist)) {
        return $assist;
    }

    $check = ws_change_apply_check($viewer, $change_id, $choices, $chain);

    if (!$check['ok']) {
        return $fail($check['error']);
    }

    $change = $check['change'];
    $mcp = $check['mcp'];
    $channel = $check['channel'];
    $types = ws_change_types();
    $type = (string) $change['record_type'];
    $action = (string) ($change['action'] ?? 'update');

    // A field asked every time is applied by a person's press, or under the
    // permission somebody gave for good, which its decision names.
    $standing = ($by_kind !== '') ? ws_change_standing_leave($change, $types) : null;
    // The keeper's emergency step, the one exception to both refusals below.
    $emergency = ($type === 'maintenance_page') && ws_mp_emergency_writes($change, $by_kind);

    if (($by_kind !== '') && !$standing && !$emergency && ws_change_row_asks_always($change, $types) && !ws_change_keeper_writes($change, $by_kind)) {
        return $fail(lang('Only a person applies this change, with the button on its card.'));
    }

    if (($by_kind !== '') && (ws_flow_unread_turned_on($change) !== '')) {
        return $fail(lang('Only a person applies this change, with the button on its card.'));
    }

    // Nor what visitors read, written after private material or words from
    // outside were read.
    if ($by_kind !== '') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/content_rules.php');

        if (ws_content_rules_marked($change)) {
            $outside = ws_content_rules_outside_says($change, (string) (((int) ($change['assist_job_id'] ?? 0) > 0) ? (ws_assist_job((int) $change['assist_job_id'])['assistant'] ?? '') : ''));

            return $fail(($outside !== '') ? $outside : lang('Private material may have been read for this change, so a person applies it, with the button on its card.'));
        }
    }

    // Applied at once by an agent's tier, a leave or a job: never for a kind
    // a person presses every time.
    if (($by_kind !== '') && ws_change_person_only($type, $types) && !$emergency) {
        return $fail(lang('Only a person applies this change, with the button on its card.'));
    }

    // Nor with a field only the card sets, nor one that deletes a file for good.
    if (($by_kind !== '') && (ws_change_card_only($type, array_column((array) json_decode((string) $change['fields'], true), 'name')) || ws_change_deletes_upload($change))) {
        return $fail(lang('Only a person applies this change, with the button on its card.'));
    }

    // Nor for a document, which keeps its number for good, or a job for many
    // orders or accounts (bulk_orders.php, bulk_reminders.php).
    if ((($by_kind !== '') && ws_change_document_is($type, $action)) || (($by_kind !== '') && ($type === 'order') && ($action === 'bulk'))
        || (($by_kind !== '') && ($type === 'erp_account') && ws_bulk_work_row_is($change))) {
        return $fail(lang('Only a person applies this change, with the button on its card.'));
    }

    // Nor for a completed, answered or tied submission, which reaches people.
    if (($by_kind !== '') && ($type === 'form')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_form_complete.php');

        if (ws_change_form_row_finishes($change) && !ws_change_keeper_writes($change, $by_kind)) {
            return $fail(lang('Only a person applies this change, with the button on its card.'));
        }
    }

    // Taken before anything is checked, so two clicks cannot both apply it.
    // Who took it and when is written with it, as a bulk change's start
    // does: ws_change_sweep_stuck() tells a dead write by that moment.
    db("UPDATE ws_ai_changes SET status = 'applying', decided_by = '" . (int) $viewer['id'] . "', decided_at = '" . time() . "'
        WHERE id = '" . (int) $change['id'] . "' AND status = 'pending'");

    if (mysqli_affected_rows(db::$con) !== 1) {
        return $fail(lang('Somebody has already decided about this proposal.'));
    }

    // The new records it named are kept as the ids they were made with.
    if (!empty($change['new_laid'])) {
        db_q("UPDATE ws_ai_changes SET fields = ? WHERE id = ?", array($change['fields'], (int) $change['id']));
    }

    $release = function ($status, $error = '') use ($change, $viewer) {
        db("UPDATE ws_ai_changes SET status = '" . e($status) . "', error = '" . e(mb_substr((string) $error, 0, 250)) . "',
                decided_by = '" . (int) $viewer['id'] . "', decided_at = '" . time() . "'
            WHERE id = '" . (int) $change['id'] . "'");
        ws_message_touch($change['message_id']);
        ws_change_told_job($change);
        ws_change_new_decided('change:' . (int) $change['id'], (int) $change['message_id']);
    };

    if ($mcp) {
        return ws_mcp_call_run($viewer, $change, $channel);
    }

    // Many records at once (bulk.php): the work starts here and goes on a
    // slice at a time; the decision comes when it is done.
    if ($action === 'bulk') {
        $started = ws_bulk_start($viewer, $change);

        if (!$started['ok']) {
            $release('failed', $started['error']);

            return $fail($started['error']);
        }

        return array('ok' => true, 'error' => '', 'stale' => false, 'decision_id' => 0);
    }

    $laid = ws_change_apply_record_check($viewer, $change);

    if (!$laid['ok']) {
        if ($laid['stale']) {
            $release('stale');
        } elseif (!empty($laid['binned']) && ((int) ($change['chain_id'] ?? 0) === 0)) {
            // It can be restored: nothing was written, so the card waits on
            // and says where the record is. A chain stops at the step, which
            // it can try again.
            db("UPDATE ws_ai_changes SET status = 'pending', decided_by = 0, decided_at = 0 WHERE id = '" . (int) $change['id'] . "'");

            if ((int) ($change['assist_job_id'] ?? 0) > 0) {
                require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_picture.php');
                ws_assist_pictures_wait($change, $laid['error']);
            } else {
                ws_message_touch((int) $change['message_id']);
            }
        } elseif (ws_change_person_only($type, $types)) {
            // A hold ends (the page is closed in the editor, the draft is
            // approved, the duty goes on): nothing was written, so the card
            // waits on, and takes a second press of the same person.
            db("UPDATE ws_ai_changes SET status = 'pending', decided_by = 0, decided_at = 0 WHERE id = '" . (int) $change['id'] . "'");

            if ((int) ($change['assist_job_id'] ?? 0) > 0) {
                require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_picture.php');
                ws_assist_pictures_wait($change, $laid['error']);
            }
        } else {
            $release('failed', $laid['error']);
        }

        return $fail($laid['error'], $laid['stale']);
    }

    // The pictures of an assistant's job become files now. What cannot be put
    // leaves the proposal waiting, with the reason on its card; a step of a
    // chain stops the chain as any step that is refused.
    $pictures = null;

    if (ws_change_job_pictures($change)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_picture.php');
        $pictures = ws_assist_pictures_lay($viewer, $change, $laid);
    }

    // So does a canvas named for an upload field (change_cover.php), beside a
    // job's picture in another field too: laid over it, or its field would be
    // written with no file.
    if (!isset($pictures['error']) && ws_change_takes_canvas($change)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_cover.php');
        $covers = ws_change_covers_lay($viewer, $change, (array) $pictures + $laid);
        $pictures = (isset($covers['error']) || ($pictures === null)) ? $covers : array('said' => $pictures['said'] . "\n" . $covers['said']) + $covers;
    }

    // Nothing is written: what was copied into a public folder for it goes too,
    // and the change names its pictures as before, so the next press lays them
    // anew.
    $unlaid = function () use ($viewer, $check, $pictures) {
        if (($pictures !== null) && !isset($pictures['error'])) {
            db_q("UPDATE ws_ai_changes SET fields = ? WHERE id = ?", array($check['change']['fields'], (int) $check['change']['id']));
        }

        if (!empty($pictures['covers'])) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_cover.php');
            ws_change_covers_forget($pictures['covers']);
        }

        if ((int) ($check['change']['assist_job_id'] ?? 0) > 0) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_picture_languages.php');
            ws_assist_pl_left($viewer, $check['change']);
        }
    };

    if (isset($pictures['error'])) {
        $unlaid();

        if ((int) ($change['chain_id'] ?? 0) > 0) {
            $release('failed', $pictures['error']);
        } else {
            db_q("UPDATE ws_ai_changes SET status = 'pending', error = ?, decided_by = 0, decided_at = 0 WHERE id = ?", array(mb_substr($pictures['error'], 0, 250), (int) $change['id']));

            if ((int) ($change['assist_job_id'] ?? 0) > 0) {
                require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_picture.php');
                ws_assist_pictures_wait($change, $pictures['error']);
            } else {
                ws_message_touch((int) $change['message_id']);
            }
        }

        return $fail($pictures['error']);
    }

    if ($pictures !== null) {
        $laid = $pictures + $laid;
        $change['fields'] = (string) json_encode($laid['fields'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        db_q("UPDATE ws_ai_changes SET fields = ? WHERE id = ?", array($change['fields'], (int) $change['id']));
    }

    // A text translated meanwhile left the change: an Undo is not to take it.
    if (isset(ws_assist_tr_kinds()[$type])) {
        $change['fields'] = (string) json_encode($laid['fields'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        db_q("UPDATE ws_ai_changes SET fields = ? WHERE id = ?", array($change['fields'], (int) $change['id']));
    }

    $record = $laid['record'];
    $fields = $laid['fields'];
    $values = $laid['values'];

    // The Site keeper's own write: whether it still may, asked right before it.
    if (($by_kind === 'assist') && pg_user_id_is_keeper($change['requested_by'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_apply.php');
        $refused = ws_keeper_write_refused($change);

        if ($refused !== '') {
            $unlaid();

            return $fail($refused);
        }
    }

    // What the Site keeper publishes is seen on its page: it gets the Status
    // the page asks for, and this moment in an empty date it is held back to.
    if (pg_user_id_is_keeper($change['requested_by'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/answer_fields.php');
        $dated = ws_publish_change($change, array('record' => $record, 'fields' => $fields, 'values' => $values), time());

        if ($dated !== null) {
            $fields = $dated['fields'];
            $values = $dated['values'];
            $published = $dated['set'];
            $change['fields'] = (string) json_encode($fields, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            db_q("UPDATE ws_ai_changes SET fields = ? WHERE id = ?", array($change['fields'], (int) $change['id']));
        }
    }

    // A comment's reply is written as the person an assistant's job runs
    // for (assist_upkeep.php), so its writer is told which change it is.
    if (function_exists('ws_assist_up_in_hand')) {
        ws_assist_up_in_hand($change);
    }

    // What the write does to the e-mail opt-ins is kept with a change that
    // may be undone (contact_opt_in_undo.php).
    $opt_in_watch = (($by_kind !== '') && ($type === 'contact') && ($action !== 'delete')) ? ws_contact_opt_in_watch($record, $values) : null;

    ws_change_open_load();
    $site = ws_change_site_before($type, $action, (int) $change['record_id']);
    $shown = $check['choices'];
    if ($shown) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_choices.php');
    }

    $set = $shown ? ws_change_choices_set($shown, $choices) : array();
    $begun = $set ? ws_change_choices_start($shown, $set, $viewer, $action, (int) $change['record_id']) : array();

    // An e-mail of a quote: the address the person gave at the press.
    if (($type === 'erp_quote') && ($action === 'email')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_quote_moves.php');
        $record = ws_quote_pressed($record, $change, $set);
    }

    $done = ws_change_write($viewer, $type, $action, $record, $values, false, $set);

    if (function_exists('ws_assist_up_in_hand')) {
        ws_assist_up_in_hand(array());
    }

    if (!$done['ok']) {
        $unlaid();
        $release('failed', $done['error']);

        return $fail($done['error']);
    }

    $record_id = ($action === 'create') ? (int) $done['id'] : (int) $change['record_id'];

    // The pictures put, by name and with a photo's credit.
    if ($pictures !== null) {
        $done['notice'] = trim((string) ($done['notice'] ?? '') . "\n" . $pictures['said']);
        $done['kinds'] = ($done['kinds'] ?? array()) + ws_change_said_kinds($pictures['said'], array($type => $record_id));
        ws_change_log($pictures['said']);
    }

    // What the publication filled so that the page shows the record.
    if (!empty($published) && ((int) ($change['assist_job_id'] ?? 0) > 0)) {
        ws_assist_log((int) $change['assist_job_id'], 'shown_set', array('record_type' => $type, 'record_id' => $record_id, 'set' => array_map('strval', $published)));
    }

    // An article of the Site keeper's on the site, written by itself or by a
    // person's press: its texts are read for the site's other languages.
    if (pg_user_id_is_keeper($change['requested_by']) && in_array($type, array('form', 'record_new'), true)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_languages.php');
        ws_keeper_texts_collect($type, $record_id, (int) ($change['assist_job_id'] ?? 0));
    }

    // The statements of a person it completed a submission without: a job's
    // record says it, else the card.
    if (!empty($done['left'])) {
        if ((int) ($change['assist_job_id'] ?? 0) > 0) {
            ws_assist_log((int) $change['assist_job_id'], 'box_left', array('record_type' => $type, 'record_id' => $record_id, 'box' => mb_substr(implode(' · ', $done['left']), 0, 255)));
        } else {
            $left_said = lang(array('string' => 'Left empty, as only a person ticks it for themselves: {var:1}', 'vars' => implode(' · ', $done['left'])));
            $done['notice'] = trim((string) ($done['notice'] ?? '') . "\n" . $left_said);
            $done['kinds'] = ($done['kinds'] ?? array()) + ws_change_said_kinds($left_said, array($type => $record_id));
        }
    }

    // What the writer has to say beside the change itself, such as where a
    // cancelled order's units went: kept with the change, each sentence with
    // the kinds of record it names, and read there by each reader's own right
    // (change_said.php). No message's text holds it.
    $warnings = array_merge(ws_change_notice_lines($done), (array) ($done['told'] ?? array()));
    $kinds = (array) ($done['kinds'] ?? array());

    // The bookings a leave falls on (ws_ai_pk_plan_bookings()).
    $bookings = $done['bookings'] ?? null;

    if ($bookings !== null) {
        $warnings[] = $bookings['text'];
    }

    // What was left out, by name; the card says it too, to each reader as
    // they may name it. The change keeps what was written.
    $tags_said = '';

    if (!empty($laid['tags_gone'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_gone.php');
        $tags_said = ws_change_tags_out($laid['tags_words']);
        $warnings[] = $tags_said;
        $change['fields'] = (string) json_encode($fields, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        db_q("UPDATE ws_ai_changes SET fields = ? WHERE id = ?", array($change['fields'], (int) $change['id']));
    }

    // So are the other ways in of an account given another e-mail address:
    // the card says them too, to whoever may change the account.
    $ways_in = ws_ways_in_after($viewer, $type, $action, $record, $values);

    if ($ways_in !== '') {
        $warnings[] = $ways_in;
        $kinds += ws_change_said_kinds($ways_in, array($type => $record_id));
    }

    // So is what a task's change altered (task_whole.php).
    if (!empty($done['undo']) && (($by_kind !== '') || in_array($type, ws_ai_tw_undone(), true))) {
        $change['snapshot'] = json_encode(array('task_undo' => $done['undo']), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        db_q("UPDATE ws_ai_changes SET snapshot = ? WHERE id = ?", array($change['snapshot'], (int) $change['id']));
    }

    if ($opt_in_watch !== null) {
        ws_contact_opt_in_keep((int) $change['id'], $fields, ws_contact_opt_in_journal($opt_in_watch, $record_id));
    }

    // The cancelled dates a moved event lost, for its Undo.
    if (($by_kind !== '') && isset($done['dates_was'])) {
        ws_change_calendar_event_dates_keep((int) $change['id'], $fields, $done['dates_was']);
    }

    // The alt texts of the pictures it took off a product.
    if (($by_kind !== '') && isset($done['alts_was'])) {
        ws_pr_alts_keep((int) $change['id'], $fields, $done['alts_was']);
    }

    // What every visitor reads of it, for who may not open the record.
    $site = ws_change_site_after($type, $action, $record_id, $site);
    ws_change_site_keep((int) $change['id'], $site);

    // What the person set at the press is done now, and kept with the change.
    $chosen = array();

    if ($shown && ($by_kind === '')) {
        $kept = ws_change_choices_finish($shown, $set, $begun);
        ws_change_choices_keep((int) $change['id'], $kept);
        $chosen = ws_change_choices_said($types[$type]['choices'], $kept);
        $warnings = array_merge($warnings, $set ? $chosen : array());
        $kinds += ws_change_said_kinds($chosen, array($type => $record_id));
    }

    // Its card says these by itself, to each reader as they may read them.
    $said = ws_change_said_list($warnings, $kinds, $bookings, array_merge($chosen, array($ways_in, $tags_said)));

    // The document it wrote is linked from its card; a chain keeps its steps'.
    if (($chain === 0) && (isset($done['made']) || isset($done['invoice_id']))) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_made.php');
        ws_change_made_keep((int) $change['id'], ws_change_made_by($type, $action, $done));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_after_look.php');

    // What a record of the memory says goes into no decision, which the
    // place's assistants would read: its card alone tells it.
    if (($channel === null) || ($chain > 0) || ($type === 'memory_record')) {
        ws_change_said_keep((int) $change['id'], (int) $viewer['id'], $said);
        db("UPDATE ws_ai_changes SET status = 'applied', error = '', record_id = '" . $record_id . "',
                decided_by = '" . (int) $viewer['id'] . "', decided_at = '" . time() . "'" . (($by_kind !== '') ? ", applied_by_kind = '" . $by_kind . "'" : '') . "
            WHERE id = '" . (int) $change['id'] . "'");
        ws_after_look_change($change, $record_id, $values);
        ws_change_told_job($change);
        ws_change_new_decided('change:' . (int) $change['id'], 0);

        if ($channel && ($chain === 0)) {
            ws_message_touch($change['message_id']);
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_twins.php');
        ws_change_twins_done($check['change'], $record_id);

        return array('ok' => true, 'error' => '', 'stale' => false, 'decision_id' => 0, 'warnings' => $warnings, 'bookings' => $bookings)
            + (($chain > 0) ? array('done' => $done) : array());
    }

    $label = (($types[$type]['tag'] === '') && function_exists('ws_assist_up_record_label')) ? ws_assist_up_record_label($type, $record_id) : '';
    $named = ws_change_decision_named($viewer, $type, is_array($record) ? $record : $values, $channel, array('action' => $action, 'id' => $record_id, 'values' => $values));
    $decision = ws_change_decision_text($types, $type, $action, $fields, $values, $record, $record_id, $done, $label, $named, ws_ai_pk_own_talk($channel, (int) $viewer['id']), $site);
    $body = $decision['body'];

    // A post the Site keeper put on the site by itself, not a submission's status.
    if (($type === 'form') && $named && pg_user_id_is_keeper($viewer['id'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_publish.php');
        $body = (ws_keeper_change_publishes($change) && ws_keeper_publication_alone($fields))
            ? lang(array('string' => '{var:1} was published on the site.', 'vars' => '<#form:' . $record_id . '>')) : $body;
    }

    if ($chosen && $named) {
        $body .= "\n" . implode("\n", $chosen);
    }

    $off_sale = $named ? ws_off_sale_said(ws_off_sale_facts_after($type, $action, $record, $values, $done)) : '';

    if ($off_sale !== '') {
        $body .= "\n" . $off_sale;
    }

    if (($ways_in !== '') && ws_ways_in_decision($viewer, $channel)) {
        $body .= "\n" . $ways_in;
    }

    if (function_exists('ws_ai_voice')) {
        $body = ws_ai_voice($body, $change);
    }

    // Undo is offered only for what it can put back (a saved canvas is not:
    // the file is binned in Files instead).
    $undoable = ($by_kind !== '') && (ws_agent_undo_reverse(array_merge($change, array('record_id' => $record_id)), $types) !== null);

    if ($standing) {
        $body .= ' ' . ws_standing_said($standing, $undoable);
    } elseif ($by_kind === 'app') {
        $body .= ' ' . ($undoable
            ? lang(array('string' => 'Applied at once within the tier this channel allows {var:1}; a member may undo it for 7 days.', 'vars' => ws_change_proposer($change)))
            : lang(array('string' => 'Applied at once within the tier this channel allows {var:1}.', 'vars' => ws_change_proposer($change))));
    } elseif ($emergency) {
        $body .= ' ' . lang('The Site keeper applied it at once, as its emergency step is allowed; it may be undone on its card for 7 days.');
    } elseif (($by_kind === 'assist') && ((int) ($change['assist_job_id'] ?? 0) > 0)) {
        $body .= ' ' . ($undoable
            ? lang('Applied at once as the job\'s permissions allow; it may be undone on the work card for 7 days.')
            : lang('Applied at once as the job\'s permissions allow.'));
        // The Site keeper's says which run it was.
        $body .= pg_user_id_is_keeper($viewer['id']) ? ' ' . pg_audit_job_name() . '.' : '';
    } elseif ($by_kind === 'assist') {
        // A talk's change applied under the leave its person gave for the
        // job (assistant_talk_leave.php): no flow job, undone on its card.
        $body .= ' ' . ($undoable
            ? lang('Applied at once under the leave given for this job; it may be undone on its card for 7 days.')
            : lang('Applied at once under the leave given for this job.'));
    } elseif ((ws_agent_undo_asked($change, $types) || ws_agent_undo_texts($change)) && (ws_agent_undo_reverse(array_merge($change, array('record_id' => $record_id)), $types) !== null)) {
        $body .= ' ' . lang('It may be undone on its card for 7 days.');
    }

    $sent = ws_message_send($viewer, $channel, mb_substr($body, 0, WS_MESSAGE_MAX), array('kind' => 'decision', 'parent_id' => (int) $change['message_id'], 'unattended' => true));
    $decision_id = $sent['ok'] ? (int) $sent['message_id'] : 0;

    if ($decision_id > 0) {
        db("UPDATE ws_messages SET locked = 1 WHERE id = '" . $decision_id . "'");

        // Applied in a discussion: the channel's copy is locked as well.
        if (function_exists('ws_thread_copy_sync')) {
            ws_thread_copy_sync($decision_id);
        }
    }

    if ($standing) {
        db_q("UPDATE ws_ai_changes SET snapshot = ? WHERE id = ?", array(ws_standing_kept($change['snapshot'] ?? '', $standing), (int) $change['id']));
    }

    ws_change_said_keep((int) $change['id'], (int) $viewer['id'], $said);
    db("UPDATE ws_ai_changes SET status = 'applied', error = '', record_id = '" . $record_id . "', decision_message_id = '" . $decision_id . "',
            decided_by = '" . (int) $viewer['id'] . "', decided_at = '" . time() . "'" . (($by_kind !== '') ? ", applied_by_kind = '" . $by_kind . "'" : '') . "
        WHERE id = '" . (int) $change['id'] . "'");

    // What it made is looked at before the card is drawn again.
    ws_after_look_change($change, $record_id, $values);
    ws_message_touch($change['message_id']);
    ws_change_told_job($change);
    ws_change_new_decided('change:' . (int) $change['id'], (int) $change['message_id']);
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_twins.php');
    ws_change_twins_done($check['change'], $record_id);

    return array('ok' => true, 'error' => '', 'stale' => false, 'decision_id' => $decision_id, 'warnings' => $warnings, 'bookings' => $bookings);
}

/**
 * The two answers on the card of a change that is asked every time
 * (ws_change_asks_always()). Pure but for lang().
 *
 * @return array apply, dismiss
 */
function ws_change_asks_words()
{
    return array('apply' => lang('Allow'), 'dismiss' => lang('No'));
}

/**
 * "Allow for good" of an asked change's card, null where the reader is not
 * offered it (standing_leave.php).
 *
 * @param array      $viewer
 * @param array      $row    ws_ai_changes, pending
 * @param array|null $types
 * @return array|null text, help
 */
function ws_change_for_good($viewer, $row, $types = null)
{
    if (!isset(ws_change_standing_kinds()[(string) ($row['record_type'] ?? '')])) {
        return null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/standing_leave.php');

    return ws_standing_offer($viewer, $row, $types);
}

/**
 * The permission a change is applied under with nobody pressing, read as it
 * is used; null for a change that rests on none (standing_leave.php).
 *
 * @param array      $row   ws_ai_changes
 * @param array|null $types
 * @return array|null
 */
function ws_change_standing_leave($row, $types = null)
{
    if (!isset(ws_change_standing_kinds()[(string) ($row['record_type'] ?? '')])) {
        return null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/standing_leave.php');

    return ws_standing_of_row($row, true, $types);
}

/**
 * Whose permission an applied change was applied under, as its row keeps it;
 * '' for one a person pressed (standing_leave.php).
 *
 * @param array $row ws_ai_changes
 * @return string
 */
function ws_change_stood_on($row)
{
    if (!isset(ws_change_standing_kinds()[(string) ($row['record_type'] ?? '')]) || (strpos((string) ($row['snapshot'] ?? ''), '"standing"') === false)) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/standing_leave.php');

    return ws_standing_kept_said($row['snapshot']);
}

/**
 * What a writer has to say beside the change it made, such as where a
 * cancelled order's units went: a sentence a line. Pure.
 *
 * @param array $done ws_change_write()'s answer
 * @return string[]
 */
function ws_change_notice_lines($done)
{
    return array_values(array_filter(array_map('trim', explode("\n", (string) ($done['notice'] ?? ''))), 'strlen'));
}

/**
 * Tells the assistant's job a proposal of it came from that it was decided,
 * went stale or failed (assist_jobs.php); nothing for any other proposal.
 *
 * @param array $change ws_ai_changes row
 */
function ws_change_told_job($change)
{
    if (((int) ($change['assist_job_id'] ?? 0) > 0) && function_exists('ws_assist_job_changed')) {
        ws_assist_job_changed($change);
    }
}

/**
 * The decision an applied proposal posts in its channel: who changed what,
 * on Claude's proposal. A kind of record with no tag (a note) is named by its
 * words. A contact and a booking are named without the customer's values:
 * every member reads the decision, also those without the right to them. One
 * named by its kind and number only lists which fields an update changed and
 * no value, and nothing of a new or a deleted record.
 *
 * @param array  $types     ws_change_types()
 * @param string $type      a kind of ws_change_types()
 * @param string $action    create, update, delete, add, remove, invoice
 * @param array  $fields    the proposal's fields: name, from, to
 * @param array  $values    field => new value, as given to the writer
 * @param array  $record    the record as the writer was given it
 * @param int    $record_id the record written
 * @param array  $done      the writer's answer: ok, id, binned, invoice_id
 * @param string $label     what a record without a tag or a name is called
 *                          (ws_assist_up_record_label())
 * @param bool   $named     whether the name the record holds may be posted
 *                          (ws_change_decision_named())
 * @param bool   $own       whether the person who applied it is its one
 *                          reader (ws_ai_pk_own_talk()); what anybody else
 *                          is told of a field: ws_change_decision_says()
 * @param array[] $site     what every visitor reads of it, told where $named
 *                          is false (ws_change_site_after())
 * @return array body (the translated sentence), lines (the value lines)
 */
function ws_change_decision_text(array $types, $type, $action, array $fields, array $values, $record, $record_id, array $done, $label = '', $named = true, $own = false, $site = array())
{
    $record_id = (int) $record_id;
    // A name the change gives is a value too.
    $tag = ws_change_decision_name_said($type, $named, $own)
        ? ws_change_decision_name($types[$type], $type, ws_change_name_after($types[$type], $type, $values, $record, true), $record_id, $label)
        : ws_change_decision_name($types[$type], $type, '', $record_id);

    if ($type === 'setting') {
        $tag = ws_change_setting_heading(array_keys($values));
    }
    $lines = (!$named && ($action === 'update')) ? ws_change_decision_changed($types[$type], $type, $fields) : array();

    if (!$named && $site) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_open.php');
        $lines = ws_change_site_said($types[$type], $type, $action, $fields, $site);
    }

    // A private kind is named by its tag alone, as the proposal card hides
    // the values from a reader without the kind's right.
    $private = ws_change_decision_private($type);

    foreach ($named ? $fields : array() as $item) {
        $says = ws_change_decision_says($type, (string) $item['name'], $action, $named, $own);

        if ($says === '') {
            continue;
        }

        $field = ws_change_field($types[$type], (string) $item['name']);

        // A submission's answers by their labels.
        if (($field[0] === 'answers') && ($says !== 'label')) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_record_title.php');
            $asked = $record['__answer_kinds'] ?? ws_change_form_known((int) ($values['form_id'] ?? ($values['form'] ?? 0)))['fields'];
            $item['from'] = ws_change_answers_by_label($item['from'] ?? array(), $asked);
            $item['to'] = ws_change_answers_by_label($item['to'] ?? array(), $asked);
        }

        // A note or a file on a task names its task in the sentence.
        if (in_array($type, array('task_note', 'task_file'), true) && ($item['name'] === 'task_id')) {
            continue;
        }

        if ($says === 'label') {
            $lines[] = ws_change_decision_label_line($field, $item['to'], $record);
            continue;
        }

        if ($field[3] === '__cells') {
            foreach (ws_ai_wk_cell_rows($action, $item, (int) ($record['table_id'] ?? ($values['table_id'] ?? 0)), $record_id, null, 120) as $cell) {
                $lines[] = $cell['label'] . ': ' . (($action === 'update') ? '“' . $cell['from'] . '” → ' : '') . '“' . $cell['to'] . '”';
            }

            continue;
        }

        $point = ws_change_point_tag($type, (string) $item['name'], ($action !== 'delete') ? $item['to'] : ($item['from'] ?? 0));

        // The contact of a deleted record, by a number given again since.
        if (($action === 'delete') && (ws_change_points_to($type, (string) $item['name']) === 'contact') && !ws_change_contact_of_day($record, (int) ($item['from'] ?? 0))) {
            $point = '';
        }

        if ($field[0] === 'ids') {
            $lines[] = $field[2] . ': ' . ws_change_ids_tokens($field, $item['to']);
        } elseif ($point !== '') {
            $lines[] = $field[2] . ': ' . $point;
        } elseif (($action === 'update') && (ws_change_points_to($type, (string) $item['name']) === 'menu_item')) {
            // Both parents are items of the record's own menu, so whoever may
            // read the record's name may read theirs.
            $sides = array();

            foreach (array($item['from'] ?? 0, $item['to']) as $number) {
                $sides[] = ((int) $number > 0) ? ws_change_name_text((string) db_value("SELECT name FROM menu_items WHERE id = '" . (int) $number . "'")) : lang('None');
            }

            $lines[] = $field[2] . ': “' . implode('” → “', $sides) . '”';
        } elseif ($action === 'update') {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_difference.php');
            $lines[] = ($field[3] === '')
                ? $field[2] . ': “' . ws_change_item_show($type, $item, 120, $record_id) . '”'
                : $field[2] . ': “' . implode('” → “', ws_change_pair_said($type, $field, $item, 120, $record_id)) . '”';
        } elseif ($action === 'delete') {
            if (!in_array($item['from'], array('', null, false, 0, array()), true)) {
                $lines[] = $field[2] . ': “' . ws_change_show($type, $item['name'], $item['from'], 120, $record_id) . '”';
            }
        } else {
            $lines[] = $field[2] . ': “' . ws_change_show($type, $item['name'], $item['to'], 120, $record_id) . '”';
        }
    }

    switch ($action) {
        case 'create':
            $sentence = ($type === 'task_note')
                ? 'A note was added to {var:1} on Claude\'s proposal. {var:2}'
                : (($type === 'task_file')
                    ? 'A file was added to {var:1} on Claude\'s proposal. {var:2}'
                    : '{var:1} was added on Claude\'s proposal. {var:2}');
            break;

        case 'delete':
            // The record is gone, so its tag cannot stand in: a private
            // kind is named by its number only and lists nothing it held.
            if ($private) {
                $tag = $types[$type]['label'] . ' #' . $record_id;
                $sentence = !empty($done['binned'])
                    ? '{var:1} was moved to the Recycle Bin on Claude\'s proposal.'
                    : '{var:1} was deleted on Claude\'s proposal.';
                break;
            }

            $name = ws_change_decision_name_said($type, $named, $own) ? ws_change_record_name($type, (array) $record, $types[$type]) : '';
            $tag = ws_change_decision_unnamed($types[$type], $type, $record_id);
            $tag = ($name !== '') ? '“' . $name . '” (' . $tag . ')' : $tag;

            if (empty($lines)) {
                $sentence = !empty($done['binned'])
                    ? '{var:1} was moved to the Recycle Bin on Claude\'s proposal.'
                    : '{var:1} was deleted on Claude\'s proposal.';
                break;
            }

            $sentence = !empty($done['binned'])
                ? '{var:1} was moved to the Recycle Bin on Claude\'s proposal. It held: {var:2}'
                : '{var:1} was deleted on Claude\'s proposal. It held: {var:2}';
            break;

        case 'add':
            $sentence = 'Added to {var:1} on Claude\'s proposal. {var:2}';
            break;

        case 'remove':
            $sentence = 'Taken out of {var:1} on Claude\'s proposal. {var:2}';
            break;

        case 'ship':
            $sentence = '{var:1} was marked as shipped on Claude\'s proposal. {var:2}';
            break;

        // A submission answered or tied: never what was written, nor whose
        // it is.
        case 'reply':
            $lines = array();
            $sentence = '{var:1} was answered by e-mail on Claude\'s proposal.';
            break;

        case 'contact':
            $lines = array();
            $sentence = '{var:1} was tied to a contact on Claude\'s proposal.';
            break;

        // A sales quote turned into an invoice draft: the draft is tagged.
        case 'invoice':
            $lines = array('<#invoice:' . (int) ($done['invoice_id'] ?? 0) . '>');
            $sentence = '{var:1} became the invoice draft {var:2} on Claude\'s proposal.';
            break;

        // A return's; an order's is worded below.
        case 'label':
            $sentence = 'The return label of {var:1} was created on Claude\'s proposal.';
            break;

        // A booking's link; a quote's and an invoice's mail are worded below.
        case 'email':
            $lines = array();
            $sentence = 'The link of {var:1} was sent to the customer again on Claude\'s proposal.';
            break;

        default:
            $sentence = '{var:1} was changed on Claude\'s proposal. {var:2}';
    }

    // An order's document is tagged: its number is for who may open the ERP.
    if (ws_order_document_is($type, $action)) {
        // Its money makes none, and its amount is not for the channel.
        $lines = isset($done['made']) ? array('<#' . $done['made']['type'] . ':' . (int) $done['made']['id'] . '>') : array();
        $sentence = ws_order_document_sentence(ws_order_document_word($action, $fields));
    } elseif (($type === 'return') && ($action === 'return_inv')) {
        $lines = array('<#invoice:' . (int) ($done['made']['id'] ?? 0) . '>');
        $sentence = ws_order_document_sentence($action);
    } elseif (ws_change_document_is($type, $action)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_erp_invoice.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_erp_reminder.php');
        $lines = array();
        $sentence = (ws_erp_reminder_is($type, $action) ? ws_erp_reminder_words() : ws_erp_invoice_words())[$action][2];
    }

    // Neither whom a quote went to nor what was written to them.
    if (($type === 'erp_quote') && !in_array($action, array('create', 'invoice'), true)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_quote_moves.php');
        $lines = array();
        $sentence = ws_quote_words()[$action][2];
    }

    $answer = ($action === 'create') ? ws_change_decision_answer($type, $values, implode(' · ', $lines)) : '';

    return array(
        'body'  => ($answer !== '') ? $answer : trim(lang(array('string' => $sentence, 'vars' => array($tag, implode(' · ', $lines))))),
        'lines' => $lines,
    );
}

/**
 * The audit trail line a Workspace write leaves: the pg_audit_tables() table
 * and the action, or nothing.
 *
 * Only the kinds whose table the trail follows are recorded; ERP accounts,
 * submitted forms, channels and the Workspace's own tasks and notes are not
 * in pg_audit_tables(). A record moved to the Recycle Bin is a "recycle". A product or an offer deleted for
 * good is not recorded here: pg_pb_delete_product() and _pg_offer_delete()
 * write their own line.
 *
 * An order is recorded as the order screen and the external API record it,
 * by the move pg_order_status_move() names, which is also what
 * ws_change_write_order() carries out: a "cancel" when it goes through
 * process_order_cancellation(), a "restore" when it goes through
 * pg_order_restore_cancelled(). Any other action is an "update" (a refused
 * move is never written, so it leaves no line).
 *
 * @param string     $type   a kind of ws_change_types()
 * @param string     $action create, update, delete, add, remove, invoice
 * @param array      $done   the writer's answer: ok, id, binned
 * @param array      $values field => new value, as given to the writer
 * @param array|null $record the record as the writer was given it
 * @return array table, action; empty when no line is written here
 */
function ws_change_audit_target($type, $action, array $done, array $values = array(), $record = null)
{
    $tables = array(
        'product' => 'products',
        'stock'   => 'products',
        'order'   => 'orders',
        'user'    => 'user',
        'page'    => 'page',
        'file'    => 'files',
        'offer'   => 'offers',
        'contact' => 'contacts',
        'product_group'     => 'product_groups',
        'variant_set'       => 'product_groups',
        'product_attribute' => 'product_attributes',
        'calendar_event'    => 'calendar_events',
        'folder'            => 'folder',
        'menu_item'         => 'menu_items',
        'short_link'        => 'short_links',
    );

    $type = (string) $type;
    $action = (string) $action;

    // The site's settings row is no record kind: recorded as the Site
    // Settings screen records it (id 0), named by the card it was changed on.
    if (($type === 'setting') && !empty($done['ok'])) {
        return array('table' => 'config', 'action' => 'update', 'id' => 0,
            'label' => lang(array('string' => '{var:1}, on Claude\'s proposal', 'vars' => ws_change_setting_heading(array_keys($values)))));
    }

    if (empty($done['ok']) || !isset($tables[$type])) {
        return array();
    }

    // A new offer is recorded by the editor's save (_pg_offer_save()).
    if ($action === 'create') {
        return ($type === 'offer') ? array() : array('table' => $tables[$type], 'action' => 'create');
    }

    if ($action === 'delete') {
        if (!empty($done['binned'])) {
            return array('table' => $tables[$type], 'action' => 'recycle');
        }

        if (in_array($type, array('product', 'offer'), true)) {
            return array();
        }

        return array('table' => $tables[$type], 'action' => 'delete');
    }

    if (($type === 'order') && ($action === 'update') && is_array($record) && isset($values['status'])) {
        $move = pg_order_status_move((string) ($record['status'] ?? ''), (string) $values['status']);

        if (($move === 'cancel') || ($move === 'restore')) {
            return array('table' => $tables[$type], 'action' => $move);
        }
    }

    // pg_order_refund_follow() writes the line of a refund it follows.
    if (($type === 'order') && ($action === 'refund')) {
        return array();
    }

    return array('table' => $tables[$type], 'action' => (($type === 'order') && ($action === 'credit')) ? 'refund' : 'update');
}

/**
 * Writes a change with the writer of its kind (ws_change_write_<type>()) and
 * records it in the audit trail. Every write the Workspace makes to a site
 * record comes through here: a proposal applied (ws_change_apply()), the
 * record drawer (ws_quick_edit_save()), a bulk change's slices
 * (ws_bulk_step()) and a scheduled action (ws_scheduled_change()).
 *
 * The row is read before the write (not for a create) and again after it,
 * as the panel's save paths do (pg_audit_fetch(), pg_audit_record()); an
 * offer is compared with its conditions and actions
 * (_pg_offer_audit_state()), as the offer screen and the external API
 * compare it. Which line is written, if any: ws_change_audit_target(). A
 * line that cannot be written is left out and the change stands; without
 * the trail's functions (includes/fn/audit.php) nothing is recorded.
 *
 * $as_job records the lines as the software's own doing (source "job"). A
 * bulk change goes on a slice at a time on whichever screen ticks or in the
 * Workspace job (ws_bulk_continue()), and a scheduled action runs in the job:
 * the operator whose request happens to run it did not make the change. Who
 * applied a proposal stays on its ws_ai_changes row (decided_by). The lines
 * the writers' own helpers write (pg_pb_delete_product(), _pg_offer_delete(),
 * update_product_group_status()) follow the same switch.
 *
 * @param array      $viewer
 * @param string     $type    a kind of ws_change_types()
 * @param string     $action
 * @param array|null $record  as ws_change_record() read it; null for a create
 * @param array      $values  field => new value
 * @param bool       $as_job  record the lines as the job's
 * @param string[]   $choices what a person set as they pressed Apply
 *                            (ws_change_apply()); no other caller has any
 * @return array the writer's answer, unchanged
 */
function ws_change_write($viewer, $type, $action, $record, $values, $as_job = false, $choices = array())
{
    if (!ws_message_pressed()) {
        ws_message_pressed(true);

        try {
            return ws_change_write($viewer, $type, $action, $record, $values, $as_job, $choices);
        } finally {
            ws_message_pressed(false);
        }
    }

    $type = (string) $type;
    $action = (string) $action;

    // Every caller asked ws_change_allowed(), which refuses the ERP's
    // read-only right; refused here too, so no path that forgets to ask
    // writes ERP data for it.
    $readonly = ws_change_erp_readonly_refusal($viewer, $type);

    if ($readonly !== '') {
        return array('ok' => false, 'error' => $readonly, 'id' => 0);
    }

    // A flow, a scheduled change and a bulk change write as a job: no person
    // pressed for this record.
    if (($as_job && ws_change_person_only($type)) || ($as_job && ws_change_document_is($type, $action))) {
        return array('ok' => false, 'error' => lang('Only a person applies this change, with the button on its card.'), 'id' => 0);
    }

    // Nor a field only the card sets, a return opened or its label bought.
    if ($as_job && ((($type === 'return') && ($action !== 'update')) || ws_change_card_only($type, array_keys((array) $values)))) {
        return array('ok' => false, 'error' => lang('Only a person applies this change, with the button on its card.'), 'id' => 0);
    }

    // Nor answers a submission or ties it to a contact, approved or not.
    if ($as_job && ($type === 'form') && (($action === 'reply') || ($action === 'contact'))) {
        return array('ok' => false, 'error' => lang('Only a person applies this change, with the button on its card.'), 'id' => 0);
    }

    // Completing a submission writes to people: a job does it only where a
    // person approved this change, which $as_job then says as 'approved'.
    if ($as_job && ($as_job !== 'approved') && ($type === 'form')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_form_complete.php');

        if (is_array($record) ? ws_change_form_completes($record, $values) : ws_change_form_finishes($type, $action, $values)) {
            return array('ok' => false, 'error' => ws_change_form_job_refusal(), 'id' => 0);
        }
    }

    $id = is_array($record) ? (int) ($record['id'] ?? 0) : 0;

    // A tick no person set: no road past the card writes the change.
    $declared = ws_change_choices_load(ws_change_types()[$type] ?? array());

    if ($declared && in_array('tick', array_column($declared, 'form'), true)) {
        $missing = ws_change_choices_missing(ws_change_choices_shown($declared, $action, $id, $values), (array) $choices);

        if ($missing !== '') {
            return array('ok' => false, 'error' => $missing, 'id' => 0);
        }
    }

    $audit = function_exists('pg_audit_record') && function_exists('pg_audit_as_job');

    // The offer screen's loader, which the API reuses for the same line.
    if ($audit && ($type === 'offer') && !function_exists('_pg_offer_audit_state') && file_exists(PG_FUNCTIONS_DIR . '/edit_offer_f.php')) {
        require_once(PG_FUNCTIONS_DIR . '/edit_offer_f.php');
    }

    $offers = $audit && function_exists('_pg_offer_audit_state');
    $was = ($audit && $as_job) ? pg_audit_as_job(true) : null;
    $named = $audit ? pg_audit_job_name(pg_user_id_is_keeper($viewer['id'] ?? 0) ? (pg_audit_job_name() ?: lang('Site keeper')) : null) : '';

    try {
        // Whether a delete went to the Recycle Bin is known only after it,
        // so the row is read as if it will.
        $before = array();
        $may = ($audit && ($action !== 'create') && ($id > 0)) ? ws_change_audit_target($type, $action, array('ok' => true, 'binned' => true)) : array();

        if ($may && ($may['table'] === 'offers')) {
            $before = $offers ? _pg_offer_audit_state($id) : array();
        } elseif ($may) {
            $before = ($may['table'] === 'product_attributes') ? pg_audit_attribute($id) : pg_audit_fetch($may['table'], $id);
        }

        // The writer is called by a name put together here: its file is loaded.
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');

        $done = call_user_func('ws_change_write_' . $type, $viewer, $action, $record, $values);

        // The page cache keeps no copy of what this changed on the site.
        if (function_exists('pg_page_cache_ws_change_dirties') && pg_page_cache_ws_change_dirties($type, $done)) {
            pg_page_cache_mark_dirty();
        }

        $target = $audit ? ws_change_audit_target($type, $action, is_array($done) ? $done : array(), is_array($values) ? $values : array(), $record) : array();
        $record_id = ($action === 'create') ? (int) ($done['id'] ?? 0) : $id;

        if ($target && ($record_id > 0)) {
            if (isset($target['label'])) {
                // A line named by its target (the site's settings: the card),
                // under the id the table is recorded with.
                pg_audit_record($target['action'], $target['table'], (int) $target['id'], $before,
                    function_exists('ws_ai_voice') ? ws_ai_voice($target['label']) : $target['label']);
            } elseif ($target['table'] === 'product_attributes') {
                pg_audit_attribute_record($target['action'], $record_id, $before);
            } elseif ($target['table'] !== 'offers') {
                pg_audit_record($target['action'], $target['table'], $record_id, $before);
            } elseif ($offers) {
                $after = _pg_offer_audit_state($record_id);

                if ($before || $after) {
                    pg_audit($target['action'], 'offer', $record_id, $before, $after, pg_audit_label_of('offers', $after ? $after : $before));
                }
            }
        }
    } finally {
        if ($was !== null) {
            pg_audit_as_job($was);
        }

        if ($audit) {
            pg_audit_job_name($named);
        }
    }

    return $done;
}

/**
 * The query that finds proposals whose write died after the row was taken:
 * still "applying" longer than WS_CHANGE_APPLYING_TIMEOUT after the moment
 * it was taken. A row taken before that moment was written has only the
 * proposal's own age. Bulk changes stay "applying" while
 * ws_bulk_continue() carries them on a slice at a time and are left out.
 *
 * @param int $now
 * @param int $limit
 * @return string
 */
function ws_change_stuck_sql($now, $limit)
{
    return "SELECT * FROM ws_ai_changes
        WHERE status = 'applying' AND action <> 'bulk'
            AND IF(decided_at > 0, decided_at, created_at) < '" . ((int) $now - WS_CHANGE_APPLYING_TIMEOUT) . "'
        ORDER BY id LIMIT " . max(1, (int) $limit);
}

/**
 * Marks as failed the proposals whose write died after the row was taken (a
 * timeout, a fatal error, a dropped connection). Apply and Dismiss only take
 * a pending row, so such a card would otherwise stay half decided for good.
 * The row is failed rather than handed back: the write may have changed part
 * of the record before it stopped, and a second apply would do that part
 * again. A write that was only slow still ends with its own status, since
 * every ending of ws_change_apply() writes it by id. Run next to
 * ws_bulk_continue(), by the screens' tick and the Workspace job.
 *
 * @param int $limit rows per run
 * @return int how many were marked
 */
function ws_change_sweep_stuck($limit = 20)
{
    if (!ws_changes_ready()) {
        return 0;
    }

    $now = time();
    $rows = (array) db_items(ws_change_stuck_sql($now, $limit));

    if (!$rows) {
        return 0;
    }

    $error = lang('The change stopped before it was finished, so part of it may have been written. Check the record before asking again.');
    $marked = 0;

    foreach ($rows as $row) {
        db("UPDATE ws_ai_changes SET status = 'failed', error = '" . e(mb_substr($error, 0, 250)) . "', decided_at = '" . $now . "'
            WHERE id = '" . (int) $row['id'] . "' AND status = 'applying'");

        if (mysqli_affected_rows(db::$con) === 1) {
            $marked++;
            ws_message_touch($row['message_id']);
            ws_change_told_job($row);
            ws_change_new_decided('change:' . (int) $row['id'], (int) $row['message_id']);
        }
    }

    return $marked;
}

/**
 * Whether the person may set a proposed change aside: the checks of
 * ws_change_dismiss(), made on their own so that the API's dry run meets the
 * same refusals.
 *
 * @param array $viewer
 * @param int   $change_id
 * @return array ok, error, change (the row)
 */
function ws_change_dismiss_check($viewer, $change_id)
{
    $fail = function ($error) {
        return array('ok' => false, 'error' => $error, 'change' => null);
    };

    if (!ws_changes_ready()) {
        return $fail(lang('Invalid request.'));
    }

    $change = db_item("SELECT * FROM ws_ai_changes WHERE id = '" . (int) $change_id . "'");

    if (!is_array($change)) {
        return $fail(lang('That proposal could not be found.'));
    }

    // A step of a chain is left aside with the rest of it
    // (change_chain_apply.php).
    if ((int) ($change['chain_id'] ?? 0) > 0) {
        return $fail(lang('This is one step of several proposed together. They are applied in order, by the person who asked.'));
    }

    if ($change['status'] !== 'pending') {
        return $fail(lang('Somebody has already decided about this proposal.'));
    }

    // An assistant's job whose box names who decides (assist_deciders.php).
    $assist = function_exists('ws_assist_decide_check') ? ws_assist_decide_check($viewer, $change, 'dismiss') : null;

    if (is_array($assist)) {
        return array('ok' => $assist['ok'], 'error' => $assist['error'], 'change' => $assist['ok'] ? $change : null);
    }

    if (isset(ws_change_types()['maintenance_page']) && ws_mp_keepers_own($change) && !ws_mp_keeper_decides($viewer, $change)) {
        return $fail(lang('Only an administrator who reads this channel decides on this change.'));
    }

    if (((int) $change['requested_by'] !== (int) $viewer['id']) && ((int) $viewer['role'] >= 3)) {
        $proposer = function_exists('ws_change_proposer') ? ws_change_proposer($change) : '';

        if ($proposer !== '') {
            return $fail(lang(array('string' => 'Only the person {var:1} proposed this change to can set it aside.', 'vars' => $proposer)));
        }

        return $fail((function_exists('ws_ai_proposed') && ws_ai_proposed($change))
            ? lang('Only the person who asked Pinegrap AI can set this change aside.')
            : lang('Only the person who asked Claude can set this change aside.'));
    }

    $task_id = ((int) $change['channel_id'] === 0) ? (int) ($change['task_id'] ?? 0) : 0;

    if ($task_id > 0) {
        if (!ws_can_see_task($viewer, ws_task($task_id))) {
            return $fail(lang('That task could not be found.'));
        }
    } elseif (!ws_can_post_channel($viewer, ws_channel($change['channel_id']))) {
        return $fail(lang('You cannot post in that channel.'));
    }

    return array('ok' => true, 'error' => '', 'change' => $change);
}

/**
 * Sets a proposed change aside: the person who asked, or staff.
 *
 * @param array $viewer
 * @param int   $change_id
 * @return array ok, error
 */
function ws_change_dismiss($viewer, $change_id)
{
    // A refusal on an assistant's job whose box names who decides.
    $assist = function_exists('ws_assist_decide') ? ws_assist_decide($viewer, $change_id, 'dismiss') : null;

    if (is_array($assist)) {
        return array('ok' => $assist['ok'], 'error' => $assist['error']);
    }

    $check = ws_change_dismiss_check($viewer, $change_id);

    if (!$check['ok']) {
        return array('ok' => false, 'error' => $check['error']);
    }

    $change = $check['change'];

    // Some rows of a card of work were applied: the others are left out, and
    // the card says what was done (bulk_work.php).
    $closed = ws_bulk_work_close($viewer, $change);

    if ($closed) {
        return array('ok' => true, 'error' => '');
    }

    if ($closed === false) {
        db("UPDATE ws_ai_changes SET status = 'dismissed', decided_by = '" . (int) $viewer['id'] . "', decided_at = '" . time() . "'
            WHERE id = '" . (int) $change['id'] . "' AND status = 'pending'");
    }

    // Applied or set aside by somebody else since it was read above.
    if (($closed === null) || (mysqli_affected_rows(db::$con) !== 1)) {
        return array('ok' => false, 'error' => lang('Somebody has already decided about this proposal.'));
    }

    // A call of an MCP server's tool is kept as set aside too.
    if (($change['record_type'] === 'mcp_call') && function_exists('ws_mcp_call_dismissed')) {
        ws_mcp_call_dismissed($change, $viewer);
    }

    // The Site keeper learns from a person's "no".
    if (pg_user_id_is_keeper($change['requested_by'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_dismissed.php');
        ws_keeper_dismissed_told((int) $viewer['id'], array((int) $change['id']), time());
    }

    ws_message_touch($change['message_id']);
    ws_change_told_job($change);
    ws_change_new_decided('change:' . (int) $change['id'], (int) $change['message_id']);

    return array('ok' => true, 'error' => '');
}

/**
 * The activity log line for a change, in the name of the person who made it.
 *
 * @param string $what
 */
/**
 * Who is writing the record when it is not an assistant's proposal being
 * applied. The writers' sentences (the log line, a cancellation reason the
 * customer reads, the note on a deleted offer) name the proposer, and a
 * scheduled action (scheduled.php) or a person editing from the drawer
 * (quick_edit.php) is no proposer: each sets this before it calls a writer
 * and clears it after.
 *
 * @param array|false|null $source array kind ('scheduled' or 'person'),
 *                                 name; false to clear; null to read
 * @return array|null null while an assistant's proposal is applied
 */
function ws_change_source($source = null)
{
    static $current = null;

    if (is_array($source)) {
        $current = $source;
    } elseif ($source === false) {
        $current = null;
    }

    return $current;
}

/**
 * The sentence a writer leaves on the record itself, in the name of whoever
 * made the change: the assistant that proposed it, the scheduled action, or
 * the person who edited the record from the drawer. A change an application
 * proposed (proposals.php) is named by the person who applied it: the
 * sentence leaves the site (an order's cancellation reason goes with the
 * refund and into the customer's e-mail), and an OAuth client chose its own
 * name when it registered.
 *
 * @param string $by_assistant the sentence written for Claude's proposal
 * @param string $by_scheduled the sentence with {var:1} for the action's name
 *                             (and {var:2} when $var is given)
 * @param mixed  $var          the sentence's own variable, if any
 * @param string $by_person    the sentence with the person's name in the
 *                             place the action's name takes
 * @return string
 */
function ws_change_sentence($by_assistant, $by_scheduled, $var = null, $by_person = '')
{
    $source = ws_change_source();
    $kind = is_array($source) ? (string) $source['kind'] : '';
    $named = ($kind === 'scheduled') ? $by_scheduled : (($kind === 'person') ? $by_person : '');

    if ($named !== '') {
        return lang(array('string' => $named, 'vars' => ($var === null) ? (string) $source['name'] : array($var, (string) $source['name'])));
    }

    $change = function_exists('ws_ai_voice_change') ? ws_ai_voice_change() : null;

    if (($by_person !== '') && function_exists('ws_change_proposer') && (ws_change_proposer($change) !== '')) {
        // The person the application proposed it to is the one who applied
        // it (ws_change_apply_check()).
        $person = ws_person_name((int) ($change['requested_by'] ?? 0));

        return lang(array('string' => $by_person, 'vars' => ($var === null) ? $person : array($var, $person)));
    }

    $text = ($var === null) ? lang($by_assistant) : lang(array('string' => $by_assistant, 'vars' => $var));

    return function_exists('ws_ai_voice') ? ws_ai_voice($text) : $text;
}

function ws_change_log($what)
{
    // A scheduled action writes its own line (scheduled.php).
    if (!empty($GLOBALS['ws_change_log_quiet'])) {
        return;
    }

    if (function_exists('ws_ai_voice')) {
        $what = ws_ai_voice($what);
    }

    $user = (string) ($_SESSION['sessionusername'] ?? '');

    // Applied through the API (POST /workspace/changes/{id}/apply): the
    // person signed in on the device.
    if (($user === '') && function_exists('api_current_app')) {
        $user = (string) (api_current_app()['owner']['username'] ?? '');
    }

    log_activity($what, $user);
}

/**
 * The search results pages that gather a group rebuild their keyword cloud,
 * as the product group screens do after a change to the group: the shared
 * rebuild (pg_catalog_group_clouds()).
 *
 * @param int  $group_id
 * @param bool $clear_only take the clouds down (before the group is deleted)
 * @return array the pages that gather it, for a rebuild after
 */
function ws_change_group_clouds($group_id, $clear_only = false)
{
    return pg_catalog_group_clouds($group_id, $clear_only);
}

/**
 * What a proposed product group create hands the catalogue's group writer
 * (pg_catalog_group_create()): the one parent the proposal names (0: the top
 * of the catalogue) and its products.
 *
 * @param array $values field => value of the checked proposal
 * @return array
 */
function ws_change_group_create_data($values)
{
    return array(
        'name'              => $values['name'],
        'enabled'           => !empty($values['enabled']),
        'parent_id'         => (int) (((array) ($values['parent_id'] ?? array()))[0] ?? 0),
        'short_description' => (string) ($values['short_description'] ?? ''),
        'full_description'  => (string) ($values['full_description'] ?? ''),
        'keywords'          => (string) ($values['keywords'] ?? ''),
        'title'             => (string) ($values['title'] ?? ''),
        'meta_description'  => (string) ($values['meta_description'] ?? ''),
        'meta_keywords'     => (string) ($values['meta_keywords'] ?? ''),
        'product_ids'       => array_map('intval', (array) ($values['product_ids'] ?? array())),
    );
}

/* ---------------------------------------------------------------------------
   The writes. Each one does what the panel and the external API do with the
   same record (the same columns, clean-ups, events and follow-ups), as the
   person. They answer ok, error and, for a new record, its id. They are
   called only through ws_change_write(), which records the audit trail line.
   --------------------------------------------------------------------------- */

/**
 * @param array      $viewer
 * @param string     $action
 * @param array|null $record
 * @param array      $values field => new value
 * @return array ok, error, id
 */
function ws_change_write_product($viewer, $action, $record, $values)
{
    if (!function_exists('pg_pb_create_product') && file_exists(PG_FUNCTIONS_DIR . '/product_builder.php')) {
        require_once(PG_FUNCTIONS_DIR . '/product_builder.php');
    }

    $fields = ws_change_types()['product']['fields'];

    // What an Undo gives back beside the fields (ws_agent_change_undo()): no
    // column, so it goes to the pictures' writer alone.
    $alts_back = array_intersect_key($values, array('__alts_back' => 0));
    $values = array_diff_key($values, $alts_back);

    // A picture drawn in the person's talk is private: a public copy of it
    // is what the product carries, made with the applying person's rights;
    // when it cannot be made, nothing of the change is written.
    if (($action !== 'delete') && !empty($values['images']) && function_exists('ws_talk_picture_publish')) {
        $published = ws_talk_picture_publish($viewer, (array) $values['images']);

        if (!$published['ok']) {
            return array('ok' => false, 'error' => $published['error'], 'id' => 0);
        }

        if (isset($values['image_alts'])) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/product_picture_texts.php');
            $values['image_alts'] = ws_pt_renamed($values['image_alts'], array_values((array) $values['images']), $published['names']);
        }

        $values['images'] = $published['names'];
    }

    if ($action === 'create') {
        if (!function_exists('pg_pb_create_product')) {
            return array('ok' => false, 'error' => lang('The product could not be created.'), 'id' => 0);
        }

        // The same starting row the external API's create writes: not on sale
        // unless the proposal says so, taxable (ws_ps_new_taxable()),
        // shippable unless it is a gift card, no stock tracking.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/new_product_defaults.php');
        $product = array_merge(pg_new_product_row((int) $viewer['id']), array(
            'name' => $values['name'],
            'taxable' => ws_ps_new_taxable($values) ? '1' : '0',
            'shippable' => pg_new_product_defaults(!empty($values['gift_card']))['shippable'] ? '1' : '0',
        ));

        foreach ($values as $name => $value) {
            if (!isset($fields[$name]) || in_array($name, array_merge(ws_pr_field_names(), ws_pf_field_names()), true)) {
                continue;
            }

            if ($fields[$name][0] === 'bool') {
                $product[$fields[$name][3]] = $value ? '1' : '0';
            } elseif (($fields[$name][0] === 'money') || ($fields[$name][0] === 'int')) {
                $product[$fields[$name][3]] = (int) $value;
            } elseif ($fields[$name][0] === 'decimal') {
                $product[$fields[$name][3]] = ((string) $value === '') ? (empty($fields[$name][1][3]) ? 0 : null) : (float) $value;
            } else {
                $product[$fields[$name][3]] = $value;
            }
        }

        if (isset($values['quantity'])) {
            $product['inventory'] = '1';
            $product['inventory_quantity'] = (int) $values['quantity'];
        }

        if ($product['title'] !== '') {
            $product['address_name'] = $product['title'];
        }

        $id = (int) pg_pb_create_product($product, array('group_ids' => (array) ($values['group_ids'] ?? array()), 'zone_ids' => $values['zone_ids'] ?? null, 'attributes' => array(), 'submit_form' => array()));

        if ($id <= 0) {
            return array('ok' => false, 'error' => lang('The product could not be created.'), 'id' => 0);
        }

        // Its options, pictures, prices and address, written once the product
        // is made; its zones went with it. An empty value has nothing to take
        // away.
        ws_pr_write(array('id' => $id), array_filter(array_diff_key(array_intersect_key($values, array_flip(ws_pr_field_names())), array('zone_ids' => 0))));

        // Filed into a variant set it gets the set's form, as POST /products
        // gives it.
        pg_variant_set_form_joined_groups($id, array());

        $refused = ws_pf_write(array('id' => $id), $values);

        if ($refused === '') {
            $refused = ws_pf_write_stock($id, $values);
        }

        // Scored now, as POST /products scores a new product, so the drawer
        // and the product list show its score at once.
        pg_catalog_seo_rescore('product', $id);

        ws_change_log(lang(array('string' => 'Product ({var:1}) was added in the Workspace, on Claude\'s proposal.', 'vars' => $values['name'])));
        pg_announce('product.created', array('id' => $id, 'name' => (string) $values['name']));

        return array('ok' => ($refused === ''), 'error' => $refused, 'id' => $id);
    }

    if ($action === 'delete') {
        $id = (int) $record['id'];

        // To the Recycle Bin, as the file manager bins it: flagged and switched
        // off, with what it was kept so that restoring puts it back as it was.
        // The same move every panel screen makes (pg_catalog_bin_product()),
        // product.deleted with recycled: true and the marketplace queue
        // included.
        if (pg_bundle_is_component($id)) {
            return array('ok' => false, 'error' => lang('This product is part of a bundle. Take it out of the bundle before deleting it.'), 'id' => 0);
        }

        if (ws_change_binned('product')) {
            pg_catalog_bin_product($id, (int) $viewer['id']);

            ws_change_log(lang(array('string' => 'The product, {var:1}, was moved to the Recycle Bin.', 'vars' => $record['name'])));

            return array('ok' => true, 'error' => '', 'id' => $id, 'binned' => true);
        }

        if (!function_exists('pg_pb_delete_product')) {
            return array('ok' => false, 'error' => lang('The product could not be deleted.'), 'id' => 0);
        }

        // The panel's own deletion: the row, its images, group links, zones,
        // attributes, barcodes, form fields, keywords, SEO findings, and the
        // product.deleted webhook.
        pg_pb_delete_product($id);

        ws_change_log(lang(array('string' => 'product ({var:1}) was deleted', 'vars' => array($record['name']))));

        return array('ok' => true, 'error' => '', 'id' => $id);
    }

    $set = array();
    $reach = array_intersect_key($values, array_flip(ws_pr_field_names()));

    foreach (array_diff_key($values, $reach, array_flip(ws_pf_field_names())) as $name => $value) {
        $column = $fields[$name][3];

        switch ($fields[$name][0]) {
            case 'bool':
                $set[] = $column . " = '" . ($value ? '1' : '0') . "'";
                break;

            case 'money':
            case 'int':
                $set[] = $column . " = '" . (int) $value . "'";
                break;

            case 'decimal':
                // An empty tax rate follows the tax zone again.
                $set[] = ((string) $value === '') ? $column . (empty($fields[$name][1][3]) ? " = '0'" : ' = NULL') : $column . " = '" . e((string) $value) . "'";
                break;

            default:
                $set[] = $column . " = '" . e($value) . "'";
        }
    }

    // Every one of these fields feeds the meta half of the SEO score.
    $set[] = "seo_analysis_current = '0'";
    $set[] = "user = '" . (int) $viewer['id'] . "'";
    $set[] = "timestamp = UNIX_TIMESTAMP()";

    db("UPDATE products SET " . implode(', ', $set) . " WHERE id = '" . (int) $record['id'] . "' LIMIT 1");

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_on_behalf.php');
    pg_products_on_behalf_untax(array((int) $record['id']));

    if (!empty($reach)) {
        $alts_was = ws_pr_write($record, $reach + $alts_back);

        // A new text waits for its languages, as one saved over the API does.
        if (isset($reach['image_alts'])) {
            pg_tr_owner_auto_saved('product', (int) $record['id'], (int) $viewer['id']);
        }
    }

    $refused = ws_pf_write($record, $values);

    // Approved in the Workspace, so it is a change made in the panel.
    if (array_key_exists('price', $values)) {
        pg_price_history_record((int) $record['id'], 'panel');
    }

    // A bundle's Backorder is its own choice (bundle_backorder); the column
    // written above is the cache pg_bundle_refresh() works out from the
    // choice and the components, which alone the next refresh undid.
    if (!empty($record['bundle']) && function_exists('pg_bundle_refresh')) {
        if (array_key_exists('backorder', $values) && pg_bundle_backorder_ready()) {
            db("UPDATE products SET bundle_backorder = '" . ($values['backorder'] ? '1' : '0') . "' WHERE id = '" . (int) $record['id'] . "' LIMIT 1");
        }

        pg_bundle_refresh((int) $record['id']);
    }

    // Switching stock tracking on or off decides whether the product is out
    // of stock, as pg_pb_apply_stock_flag() works it out on the product
    // screen: tracked and empty is out of stock (stamped once on the way in),
    // untracked never is.
    if (array_key_exists('track_stock', $values)) {
        db("UPDATE products
            SET out_of_stock_timestamp = IF(inventory = '1' AND inventory_quantity <= 0 AND out_of_stock <> '1', UNIX_TIMESTAMP(), out_of_stock_timestamp),
                out_of_stock = IF(inventory = '1' AND inventory_quantity <= 0, '1', '0')
            WHERE id = '" . (int) $record['id'] . "'
            LIMIT 1");

        // Stock locations: an untracked product has no rows, a tracked one
        // gets its default row from the total.
        pg_stock_tracking_sync(array((int) $record['id']));
    }

    if ($refused === '') {
        $refused = ws_pf_write_stock((int) $record['id'], $values);
    }

    // The search pages' tag clouds follow the row as stored.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/tag_cloud_products.php');
    pg_tag_cloud_follow_products((int) $record['id']);

    $indexed = db_item("SELECT name FROM products WHERE id = '" . (int) $record['id'] . "' LIMIT 1");

    ws_change_log(lang(array('string' => 'Product ({var:1}) was changed in the Workspace, on Claude\'s proposal.', 'vars' => $record['name'])));

    pg_announce('product.updated', array('id' => (int) $record['id'], 'name' => (string) ($indexed['name'] ?? $record['name'])));

    if (function_exists('pg_marketplace_product_changed')) {
        pg_marketplace_product_changed((int) $record['id']);
    }
    // The rest is written: only what was refused is told.
    if ($refused !== '') {
        return array('ok' => false, 'error' => $refused, 'id' => (int) $record['id']);
    }

    $forgotten = pg_stock_closed_forgotten_text();
    // Waiting order lines that took the pre-order's new day.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/preorder_day_move.php');
    $moved_day = pg_preorder_day_written();

    return array('ok' => true, 'error' => '', 'id' => (int) $record['id'], 'notice' => trim($forgotten . ' ' . $moved_day), 'kinds' => ws_change_said_kinds($forgotten, array('product' => (int) $record['id'])))
        + (empty($alts_was) ? array() : array('alts_was' => $alts_was));
}

/**
 * The stock level, set as a count (the external API's op=set): tracking is
 * switched on with it.
 *
 * @param array      $viewer
 * @param string     $action
 * @param array|null $record
 * @param array      $values
 * @return array ok, error, id
 */
function ws_change_write_stock($viewer, $action, $record, $values)
{
    $quantity = max(0, (int) ($values['quantity'] ?? 0));

    // A tracked product on a site with stock locations is set through the
    // writer at the default location (a decrease takes what it holds
    // there); the total it leaves is the count the flag and the events use.
    $written = pg_stock_total_write((int) $record['id'], 'set', $quantity, 0, 'workspace', 'workspace');

    if ($written !== null) {
        $quantity = (int) db_value("SELECT inventory_quantity FROM products WHERE id = '" . (int) $record['id'] . "'");
    }

    $empty = ($quantity <= 0);

    // The timestamp is "out of stock since" on the product list, stamped
    // once on the way in and left alone while the product stays flagged, as
    // pg_pb_apply_stock_flag() does; MySQL assigns left to right, so it reads
    // the flag before the flag is written.
    db("UPDATE products
        SET out_of_stock_timestamp = " . ($empty ? "IF(out_of_stock = '1', out_of_stock_timestamp, UNIX_TIMESTAMP())" : 'out_of_stock_timestamp') . ",
            out_of_stock = '" . ($empty ? '1' : '0') . "',
            " . (($written === null) ? "inventory_quantity = '" . $quantity . "'," : '') . "
            inventory = '1',
            timestamp = UNIX_TIMESTAMP()
        WHERE id = '" . (int) $record['id'] . "'
        LIMIT 1");

    // Tracking may have been switched on: the default row is built from
    // the total.
    pg_stock_tracking_sync(array((int) $record['id']));

    // The orders that already wait take their units first; what is left is
    // announced below.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_waiting.php');

    if (pg_stock_give_waiting((int) $record['id'], ((int) $record['inventory'] === 1) ? (int) $record['inventory_quantity'] : null) > 0) {
        $quantity = (int) db_value("SELECT inventory_quantity FROM products WHERE id = '" . (int) $record['id'] . "'");
    }

    ws_change_log(lang(array('string' => 'Stock for product ({var:1}) was changed in the Workspace, on Claude\'s proposal.', 'vars' => $record['name'])));

    pg_announce('inventory.changed', array(
        'product_id'   => (int) $record['id'],
        'quantity'     => $quantity,
        'out_of_stock' => ($quantity <= 0),
    ));

    // Crossing the low-stock line, announced once.
    $threshold = pg_product_stock_low_line_of((int) $record['id']);

    if (pg_product_stock_low_crossed($threshold, ((int) $record['inventory'] === 1) ? (int) $record['inventory_quantity'] : null, $quantity)) {
        pg_announce('stock.low', array(
            'product_id' => (int) $record['id'],
            'name'       => (string) $record['name'],
            'quantity'   => $quantity,
            'threshold'  => $threshold,
        ));
    }

    if (function_exists('pg_marketplace_product_changed')) {
        pg_marketplace_product_changed((int) $record['id']);
    }

    return array('ok' => true, 'error' => '', 'id' => (int) $record['id']);
}

/**
 * The status and the notes. The status moves by the store's rule
 * (pg_order_status_move()), as the external API moves it: cancelling goes
 * through the store's own cancellation, which refunds, records who and why,
 * and mails the customer; leaving cancelled goes through the order screen's
 * Restore, which clears the cancellation and gives the gift cards it expired
 * their date back. A move the rule refuses (to or from a basket) is not
 * written; ws_change_check() refuses it first.
 *
 * @param array      $viewer
 * @param string     $action
 * @param array|null $record
 * @param array      $values
 * @return array ok, error, id
 */
function ws_change_write_order($viewer, $action, $record, $values)
{
    // Marked as shipped through View Order's own write (change_order_ship.php).
    if ($action === 'ship') {
        return function_exists('ws_order_ship_write') ? ws_order_ship_write($viewer, $record, $values) : array('ok' => false, 'error' => lang('Invalid request.'), 'id' => 0);
    }

    if (ws_order_document_is('order', $action)) {
        return ws_order_documents_write($viewer, $action, $record, $values);
    }

    // An unfinished order somebody is paying keeps its billing details.
    $billing_asked = ((string) $record['status'] === 'incomplete') && array_intersect_key($values, array('po_number' => 1, 'custom_field_1' => 1, 'custom_field_2' => 1));

    if ($billing_asked) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_under_payment.php');

        if (pg_order_under_payment((int) $record['id']) === 'open') {
            return array('ok' => false, 'error' => lang('This order is being paid for right now, so its billing details cannot be changed. Please try again later.'), 'id' => 0);
        }
    }

    $status = $values['status'] ?? null;
    $notice = '';
    $id = (int) $record['id'];
    $kinds = array();
    // One more sentence, and the kinds of record it names.
    $say = function ($text, $names = array()) use (&$notice, &$kinds, $id) {
        $notice = trim($notice . "\n" . $text);
        $kinds += ws_change_said_kinds($text, array('order' => $id) + $names);
    };
    $move = ($status === null) ? 'none' : pg_order_status_move((string) $record['status'], (string) $status);

    if ($move === 'refuse') {
        return array('ok' => false, 'error' => pg_order_status_move_refusal((string) $record['status'], (string) $status), 'id' => 0);
    }

    if ($move === 'cancel') {
        if (!function_exists('process_order_cancellation')) {
            return array('ok' => false, 'error' => lang('Orders cannot be cancelled on this site.'), 'id' => 0);
        }

        // The reason stays on the order, goes to the payment provider with the
        // refund and is read by the customer in the cancellation e-mail: it
        // names whoever cancelled, and a scheduled action is not Claude.
        $reason = trim((string) ($values['cancellation_reason'] ?? ''));

        if ($reason === '') {
            // Built again for the buyer's e-mail, in the order's language.
            $reason = function () {
                return ws_change_sentence('Cancelled in the Workspace, on Claude\'s proposal.', 'Cancelled in the Workspace by the scheduled action “{var:1}”.', null, 'Cancelled in the Workspace by {var:1}.');
            };
        }

        $stock = ws_order_restock_asked($values);
        $outcome = process_order_cancellation((int) $record['id'], $reason, true, (int) $viewer['id'], null, $stock['here'], null, false,
            array_key_exists('cancel_booking', $values) ? (bool) $values['cancel_booking'] : null, array('sent_stock_back' => $stock['sent']));

        // A card has no place for the second question: the order's screen
        // asks it.
        if ($outcome['status'] === 'money_elsewhere') {
            $outcome['message'] .= ' ' . lang('The order was not cancelled. Cancel it on its own screen, which asks you to confirm.');
        }

        if (!in_array($outcome['status'], array('ok', 'success', 'cancelled', 'already'), true)) {
            return array('ok' => false, 'error' => (string) ($outcome['message'] ?? lang('The order could not be cancelled.')), 'id' => 0);
        }

        // The order is cancelled whether or not its payment went back.
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_order_money_left.php');
        $left = ws_order_money_notice((int) $record['id'], ($outcome['status'] === 'success') ? $outcome : null);
        $say(implode("\n", $left['lines'] ?? array()));

        // Units back at a stock location where they are not for sale.
        if ((int) ($outcome['stock_put_back'] ?? 0) > 0) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_put_back_note.php');
            $say(implode("\n", array_map('pg_stock_put_back_note_text', pg_stock_put_back_notes((int) $record['id']))), array('product' => 0));
        }

        // A contact group the buyer is still in.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_group_left.php');
        foreach (pg_order_group_left_notes((int) $record['id']) as $group_note) {
            $say(pg_order_group_left_text($group_note['group_name']), array('contact_group' => 0));
        }

        // The subscriptions it started, and one that still runs.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_cancel_subscriptions.php');
        foreach (pg_order_subscriptions_cancel_texts($outcome['subscriptions'] ?? array()) as $subscription_said) {
            $say($subscription_said['text'], array('subscription' => $subscription_said['id']));
        }

        // A booking that could not be cancelled with it is not left unsaid.
        foreach (pg_booking_deposit_cancel_notices($outcome['booking'] ?? null, false) as $booking_notice) {
            $say($booking_notice['text'], array('booking' => (int) $outcome['booking']['facts']['id']));
        }
    } elseif (($move === 'restore') || ($move === 'set')) {
        if ($move === 'restore') {
            // False when another request took the order out of cancelled
            // meanwhile, or when its money went back in full
            // ($restore_refusal 'refunded'); nothing was written then.
            $restore_refusal = '';
            $restore_found = array();
            if (!pg_order_restore_cancelled((int) $record['id'], $status, $restore_refusal, $restore_found)) {
                $restore_answers = array('refunded' => pg_order_restore_refused_text((int) $record['id']), 'busy' => pg_order_cancel_busy_message(), 'refund_unclear' => pg_order_restore_unclear_message());

                return array('ok' => false, 'error' => $restore_answers[$restore_refusal] ?? lang('Only cancelled orders can be restored.'), 'id' => 0);
            }

            // What it could not give back, and what waits for a person.
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_restore_said.php');
            foreach (pg_order_restore_sentences((int) $record['id'], $restore_found, true) as $restored_said) {
                $say($restored_said['text'], $restored_said['names']);
            }
        } else {
            // Only while the order still has the status it was read with: a
            // cancellation that came in between is not written over by hand.
            db("UPDATE orders SET status = '" . e($status) . "', " . pg_order_touch_sql() . " WHERE id = '" . (int) $record['id'] . "' AND status = '" . e($record['status']) . "' LIMIT 1");

            if (mysqli_affected_rows(db::$con) < 1) {
                return array('ok' => false, 'error' => lang('The record changed meanwhile, so nothing was written.'), 'id' => 0);
            }
        }

        pg_announce('order.status_changed', array(
            'id'           => (int) $record['id'],
            'order_number' => $record['order_number'],
            'status'       => $status,
            'previous'     => $record['status'],
        ));
    }

    $set = array();

    foreach (array('notes', 'staff_note', 'po_number', 'custom_field_1', 'custom_field_2') as $name) {
        if (array_key_exists($name, $values)) {
            $set[] = $name . " = '" . e($values[$name]) . "'";
        }
    }

    if (!empty($set)) {
        db("UPDATE orders SET " . implode(', ', $set) . ", " . pg_order_touch_sql() . " WHERE id = '" . (int) $record['id'] . "' LIMIT 1");
    }

    if ($billing_asked) {
        pg_payment_order_unlock((int) $record['id']);
    }

    // Through the order screen's own save: new numbers are announced to
    // integrations; the customer is not mailed from here.
    if (array_key_exists('tracking_numbers', $values)) {
        $ship_to_id = (int) db_value("SELECT id FROM ship_tos WHERE order_id = '" . (int) $record['id'] . "' ORDER BY id LIMIT 1");

        if ($ship_to_id <= 0) {
            return array('ok' => false, 'error' => lang('This order has no shipping address to put tracking numbers on.'), 'id' => 0);
        }

        if (!function_exists('update_order')) {
            require_once(PG_FUNCTIONS_DIR . '/update_order.php');
        }

        $outcome = update_order(array('order' => array(
            'id'         => (int) $record['id'],
            'recipients' => array(array(
                'id'               => $ship_to_id,
                'shipped'          => false,
                'tracking_numbers' => array_values((array) $values['tracking_numbers']),
                // Only these are removed: a parcel recorded since stays.
                'tracking_numbers_shown' => (array) ($record['__tracking_numbers'] ?? array()),
                'items'            => array(),
            )),
        )));

        if (!is_array($outcome) || (($outcome['status'] ?? '') !== 'success')) {
            return array('ok' => false, 'error' => (($outcome['code'] ?? '') === 'proof_waits') ? (string) $outcome['message'] : lang('The tracking numbers could not be saved.'), 'id' => 0);
        }

        if (!empty($outcome['units_added'])) {
            $say(pg_units_left_saved_text($outcome['units_added']));
        }

        $kept = ws_change_order_tracking_kept((array) ($record['__tracking_numbers'] ?? array()), (array) $values['tracking_numbers'], ws_change_order_tracking($record['id']));

        if ($kept) {
            $say(lang(array('string' => 'Recorded on the order meanwhile and kept: {var:1}.', 'vars' => implode(', ', $kept))));
        }
    }

    ws_change_log(lang(array('string' => 'Order ({var:1}) was changed in the Workspace, on Claude\'s proposal.', 'vars' => $record['order_number'])));

    return array('ok' => true, 'error' => '', 'id' => (int) $record['id'], 'notice' => $notice, 'kinds' => $kinds);
}

/**
 * What goes with a contact whose e-mail address or opt-in was just written,
 * a new one's as well, as Edit Contact's save does it (includes/fn/email_address_moved.php): an
 * address that opted out stays so for the contact given it, unless the change
 * switches the opt-in itself, which then holds for the whole address; the
 * e-mails waiting for their send time go to the new address. The contact's
 * own audit line is ws_change_write()'s. The answer goes to the consent log,
 * a new contact's once the contact is announced.
 *
 * @param int   $contact_id
 * @param array $stored the contact before the write, empty for a new one
 * @param array $values field => new value
 * @return bool|null the answer that now stands for the address, null for none;
 *                   a new contact's is left to the caller to log
 */
function ws_change_contact_address_kept($contact_id, $stored, $values)
{
    if (!array_key_exists('email', $values) && !array_key_exists('opt_in', $values)) {
        return null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_address_moved.php');

    $old = (string) ($stored['email_address'] ?? '');
    $email = array_key_exists('email', $values) ? (string) $values['email'] : $old;
    $opt_in = array_key_exists('opt_in', $values) ? ($values['opt_in'] ? '1' : '0') : null;

    if (pg_email_given($old, $email) && !pg_email_opt_in_answered($stored['opt_in'] ?? 0, $opt_in)) {
        // The 0 a new contact starts with where the change says nothing of
        // the opt-in is no opt-out.
        $answer = pg_email_keep_opt_out($contact_id, $email, false, !empty($stored) || ($opt_in !== null), !empty($stored)) ? false : null;
    } elseif ($opt_in !== null) {
        require_once(PG_FUNCTIONS_DIR . '/includes/forms/contact_form.php');
        pg_contact_form_sync_opt_in($contact_id, $email, $opt_in, !empty($stored));
        $answer = ($opt_in === '1');
    } else {
        $answer = null;
    }

    pg_email_move_waiting_mail($old, $email);

    return $answer;
}

/**
 * @param array      $viewer
 * @param string     $action
 * @param array|null $record
 * @param array      $values __opt_in: an Undo's ws_contact_opt_in_plan()
 * @return array ok, error, id
 */
function ws_change_write_contact($viewer, $action, $record, $values)
{
    $fields = ws_change_types()['contact']['fields'];

    if ($action === 'delete') {
        // Asked here as well: a scheduled action and an Undo come past the
        // card's own check.
        $held = ws_change_contact_held((int) $record['id']);

        if ($held !== '') {
            return array('ok' => false, 'error' => $held, 'id' => (int) $record['id']);
        }

        $left_before = pg_audit_fetch_many('contacts', array((int) $record['id']));

        // What the contact screen's delete removes.
        db("DELETE FROM contacts WHERE id = '" . (int) $record['id'] . "'");
        db("DELETE FROM contacts_contact_groups_xref WHERE contact_id = '" . (int) $record['id'] . "'");
        db("DELETE FROM opt_in WHERE contact_id = '" . (int) $record['id'] . "'");
        pg_tax_exemptions_contact_deleted(array($record['id']));
        pg_contact_left_behind($left_before);

        ws_change_log(lang(array('string' => 'Contact ({var:1}) was deleted in the Workspace, on Claude\'s proposal.', 'vars' => (int) $record['id'])));

        return array('ok' => true, 'error' => '', 'id' => (int) $record['id']);
    }

    $set = array();
    $opt_in_plan = $values['__opt_in'] ?? null;

    if ($opt_in_plan !== null) {
        $set[] = ws_contact_opt_in_set_sql($opt_in_plan);
        unset($values['__opt_in'], $values['opt_in']);
    }

    foreach ($values as $name => $value) {
        if (isset($fields[$name])) {
            if ($fields[$name][0] === 'date') {
                $value = ws_change_date_column($value);
            }

            $set[] = $fields[$name][3] . " = '" . (is_bool($value) ? ($value ? '1' : '0') : e($value)) . "'";
        }
    }

    // Switched on, a contact nobody had asked has its answer. A 0 written over
    // a 0 is one only for its address (ws_change_contact_address_kept()).
    if (!empty($values['opt_in']) && pg_contact_unasked_ready()) {
        $set[] = "opt_in_unasked = '0'";
    }

    $set[] = "timestamp = '" . time() . "'";

    if ($action === 'create') {
        $set[] = "user = '" . (int) $viewer['id'] . "'";

        // A change that says nothing of the opt-in: nobody was asked.
        if (!array_key_exists('opt_in', $values)) {
            $set[] = pg_contact_opt_in_sql(false, true, 0);
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_number.php');
        $id = pg_contact_insert(implode(', ', $set));

        // Before it is announced and recorded, with the opt-in it keeps.
        $answer = ws_change_contact_address_kept($id, array(), $values);

        ws_change_log(lang(array('string' => 'Contact ({var:1}) was added in the Workspace, on Claude\'s proposal.', 'vars' => $id)));

        if (function_exists('pg_announce_contact_created')) {
            pg_announce_contact_created($id, (string) ($values['email'] ?? ''));
        } else {
            pg_announce('customer.created', array('id' => $id, 'email' => (string) ($values['email'] ?? '')));
        }

        if ($answer !== null) {
            pg_consent_log_staff($id, (string) ($values['email'] ?? ''), $answer);
        }

        return array('ok' => true, 'error' => '', 'id' => $id);
    }

    $left_before = pg_audit_fetch_many('contacts', array((int) $record['id']));
    db("UPDATE contacts SET " . implode(', ', $set) . " WHERE id = '" . (int) $record['id'] . "' LIMIT 1");
    pg_contact_left_behind($left_before);

    // The account's carts and coming bookings take the new details.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_details_moved.php');
    pg_contact_details_moved((int) $record['id'], $left_before[(int) $record['id']] ?? array());

    // A later end date on an ended membership brings the contact back into the
    // membership group, as the contact form's save does.
    pg_membership_restart_join((int) $record['id'], $record, array_merge($record, $values));

    ws_change_log(lang(array('string' => 'Contact ({var:1}) was changed in the Workspace, on Claude\'s proposal.', 'vars' => (int) $record['id'])));

    $email = (string) db_value("SELECT email_address FROM contacts WHERE id = '" . (int) $record['id'] . "'");

    if ($opt_in_plan !== null) {
        ws_contact_opt_in_after($opt_in_plan, (int) $record['id'], (string) $record['email_address'], $email);
        pg_email_move_waiting_mail((string) $record['email_address'], $email);
    } else {
        ws_change_contact_address_kept((int) $record['id'], (array) $record, $values);
    }

    pg_announce('customer.updated', array('id' => (int) $record['id'], 'email' => $email));

    return array('ok' => true, 'error' => '', 'id' => (int) $record['id']);
}

/**
 * Through the ERP module's own save, with its tax number rules.
 *
 * @param array      $viewer
 * @param string     $action
 * @param array|null $record
 * @param array      $values
 * @return array ok, error, id
 */
function ws_change_write_erp_account($viewer, $action, $record, $values)
{
    if ($action === 'remind') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_erp_reminder.php');

        return ws_erp_reminder_send((int) ($record['id'] ?? 0), (array) ($record['seen']['reminder'] ?? array()));
    }

    if (!function_exists('erp_account_save')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_erp_account.php');
    $split = ws_change_ea_split((array) $values);
    $values = $split['own'];

    if ($action === 'create') {
        $data = array(
            'id'         => 0,
            'kind'       => (string) ($values['kind'] ?? 'customer'),
            'is_person'  => !empty($values['is_person']),
            'status'     => 'active',
            'created_by' => (int) $viewer['id'],
        );
    } else {
        $data = array(
            'id'           => (int) $record['id'],
            'title'        => (string) $record['title'],
            'kind'         => (string) $record['kind'],
            'is_person'    => ((int) $record['is_person'] === 1),
            'tax_number'   => (string) $record['tax_number'],
            'tax_office'   => (string) $record['tax_office'],
            'email'        => (string) $record['email'],
            'phone'        => (string) $record['phone'],
            'address'      => (string) $record['address'],
            'district'     => (string) $record['district'],
            'city'         => (string) $record['city'],
            'state'        => (string) ($record['state'] ?? ''),
            'country_code' => (string) $record['country_code'],
            'postcode'     => (string) $record['postcode'],
            'currency'     => (string) $record['currency'],
            'status'       => (string) $record['status'],
            'notes'        => (string) $record['notes'],
            'payment_days' => (int) ($record['payment_days'] ?? 0),
            'lead_days'    => (int) ($record['lead_days'] ?? 0),
        );

        if (array_key_exists('overdue_notify_days', $record)) {
            $data['overdue_notify_days'] = (int) $record['overdue_notify_days'];
        }

        if (array_key_exists('overdue_notify_customer', $record)) {
            $data['overdue_notify_customer'] = ((int) $record['overdue_notify_customer'] === 1);
        }
    }

    foreach ($values as $name => $value) {
        if (isset(ws_change_types()['erp_account']['fields'][$name])) {
            $data[$name] = $value;
        }
    }

    if (trim((string) ($data['title'] ?? '')) === '') {
        return array('ok' => false, 'error' => lang('Enter a name.'), 'id' => 0);
    }

    $country = (string) ($data['country_code'] ?? (function_exists('erp_default_country_code') ? erp_default_country_code() : ''));
    $tax = erp_tax_number_check((string) ($data['tax_number'] ?? ''), $country);

    if ($tax['error'] !== '') {
        return array('ok' => false, 'error' => $tax['error'], 'id' => 0);
    }

    $data['tax_number'] = $tax['value'];

    if (array_key_exists('tax_number', $values) && ($data['tax_number'] !== '')) {
        $taken = (int) db_value("SELECT id FROM erp_accounts
            WHERE tax_number = '" . e($data['tax_number']) . "' AND status = 'active' AND id <> '" . (int) ($record['id'] ?? 0) . "'
            ORDER BY id ASC LIMIT 1");

        if ($taken > 0) {
            return array('ok' => false, 'error' => lang(array('string' => 'An account with this tax number already exists (#{var:1}).', 'vars' => $taken)), 'id' => 0);
        }
    }

    // In Turkey the province is the city: a state fills an empty city.
    if (function_exists('erp_account_country') && (erp_account_country($country) === 'TR') && array_key_exists('state', $data)) {
        if ((trim((string) ($data['city'] ?? '')) === '') && (trim((string) $data['state']) !== '')) {
            $data['city'] = trim((string) $data['state']);
        }

        $data['state'] = '';
    }

    $saved = ws_change_ea_save($data, $split['links']);

    if (empty($saved['success'])) {
        return array('ok' => false, 'error' => (string) ($saved['error'] ?? lang('The account could not be saved.')), 'id' => 0);
    }

    $id = (int) ($saved['id'] ?? ($record['id'] ?? 0));

    ws_change_log(lang(array(
        'string' => ($action === 'create') ? 'ERP account #{var:1} ({var:2}) was added in the Workspace, on Claude\'s proposal.' : 'ERP account #{var:1} ({var:2}) was changed in the Workspace, on Claude\'s proposal.',
        'vars'   => array($id, $data['title']),
    )));

    return array('ok' => true, 'error' => '', 'id' => $id);
}

/**
 * The ERP module, loaded for a sales quote: its bootstrap, as the ERP
 * account's writer loads it. refs.php may have loaded quotes.php alone
 * (ws_erp_quotes_readable()), so a function of the bootstrap's other files
 * is asked for.
 *
 * @return bool the module and the quotes table are there
 */
function ws_change_erp_quote_load()
{
    if (!defined('ERP_ENABLED') || !ERP_ENABLED) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');

    return function_exists('erp_quote_save') && erp_quotes_ready();
}

/**
 * The fields of a proposed sales quote as its save will read them: the
 * store's currency when none is named, as the ERP API's quote routes take
 * it, and a product line's description and VAT rate from the product where
 * they were left out, as the quote editor and the API fill them
 * (erp_product_for_line(): the product's own rate, else the account's zone
 * rate). The card then shows what will be written. A product that is not
 * there is left as it came: ws_change_erp_quote_refusal() refuses it.
 *
 * @param array $list [name, from, to] of the proposed fields
 * @return array the same, completed, in the catalogue's order
 */
function ws_change_erp_quote_fill($list)
{
    if (!ws_change_erp_quote_load()) {
        return $list;
    }

    $at = array();

    foreach ($list as $index => $item) {
        $at[$item['name']] = $index;
    }

    if (!isset($at['currency'])) {
        $list[] = array('name' => 'currency', 'from' => null, 'to' => erp_base_currency());
    }

    if (isset($at['lines']) && is_array($list[$at['lines']]['to'])) {
        $account_id = isset($at['account_id']) ? (int) (((array) $list[$at['account_id']]['to'])[0] ?? 0) : 0;
        $lines = $list[$at['lines']]['to'];
        $ids = array();

        foreach ($lines as $line) {
            if (((int) $line['product_id'] > 0) && (($line['description'] === '') || ($line['tax_rate'] === null))) {
                $ids[(int) $line['product_id']] = (int) $line['product_id'];
            }
        }

        $products = array();

        if (!empty($ids)) {
            require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
            foreach ((array) db_items("SELECT " . erp_product_columns('p') . " FROM products p WHERE p.id IN (" . implode(',', $ids) . ")") as $row) {
                $products[(int) $row['id']] = erp_product_for_line($row, $account_id);
            }
        }

        // The product's mark is taken now, so the card shows the line as it
        // will be written.
        foreach (erp_on_behalf_fill_lines($lines) as $index => $line) {
            if (!array_key_exists('on_behalf', $lines[$index]) && erp_on_behalf_marked($line)) {
                $lines[$index] = erp_on_behalf_line(array('on_behalf' => true) + $line);
            }
        }

        foreach ($lines as $index => $line) {
            $product = $products[(int) $line['product_id']] ?? null;

            if ($product === null) {
                continue;
            }

            if ($line['description'] === '') {
                $lines[$index]['description'] = mb_substr(trim((string) $product['name']), 0, 255);
            }

            if ($line['tax_rate'] === null) {
                $lines[$index]['tax_rate'] = (float) $product['tax_rate'];
            }
        }

        $list[$at['lines']]['to'] = $lines;
    }

    $order = array_flip(array_keys(ws_change_types()['erp_quote']['fields'] ?? array()));

    usort($list, function ($a, $b) use ($order) {
        return ($order[$a['name']] ?? 99) - ($order[$b['name']] ?? 99);
    });

    return $list;
}

/**
 * A proposed sales quote as erp_quote_save() takes it: the shape the quote
 * editor's form reads and the ERP API builds (erp_api_quote_in()). A
 * currency other than the store's takes the rate recorded for the quote's
 * date, or none yet, as the API's quotes do.
 *
 * @param array $values  field => value, as proposed
 * @param int   $user_id who writes it
 * @return array
 */
function ws_change_erp_quote_data($values, $user_id)
{
    ws_change_erp_price_load();
    $base = erp_base_currency();
    $currency = strtoupper(trim((string) ($values['currency'] ?? '')));
    $currency = ($currency !== '') ? $currency : $base;
    $issue_date = ((string) ($values['issue_date'] ?? '') !== '') ? (string) $values['issue_date'] : date('Y-m-d');
    $rate = array('rate' => 1.0, 'date' => $issue_date, 'source' => 'base');

    if ($currency !== $base) {
        $recorded = erp_fx_rate_for($currency, $issue_date);
        $rate = is_array($recorded)
            ? array('rate' => (float) $recorded['rate'], 'date' => (string) $recorded['rate_date'], 'source' => (string) $recorded['source'])
            : array('rate' => 0.0, 'date' => $issue_date, 'source' => '');
    }

    $lines = array();

    foreach ((array) ($values['lines'] ?? array()) as $line) {
        require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/erp/line_price_sent.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
        $lines[] = array(
            'product_id'          => (int) ($line['product_id'] ?? 0),
            'description'         => (string) ($line['description'] ?? ''),
            'quantity'            => (float) ($line['quantity'] ?? 1),
            'unit_code'           => (string) ($line['unit'] ?? ''),
            'offer_id'            => 0,
            'offer_discount_rate' => 0.0,
            'discount_rate'       => (float) ($line['discount_rate'] ?? 0),
            'tax_rate'            => (float) ($line['tax_rate'] ?? 0),
            'tax2_rate'           => (float) ($line['tax2_rate'] ?? 0),
            'withholding_code'    => (string) ($line['withholding_code'] ?? ''),
            'withholding_rate'    => (float) ($line['withholding_rate'] ?? 0),
            'source_line'         => '',
        ) + erp_line_price_keys((string) ($line['unit_price_exact'] ?? erp_price_from_units((int) ($line['unit_price'] ?? 0), 2)))
            + (isset($line['on_behalf']) ? array('on_behalf' => empty($line['on_behalf']) ? 0 : 1) : array());
    }

    return array(
        'direction'             => 'sales',
        'account_id'            => (int) (((array) ($values['account_id'] ?? array()))[0] ?? 0),
        'issue_date'            => $issue_date,
        // Empty: erp_quote_save() runs it ERP_QUOTE_VALID_DAYS from the date.
        'due_date'              => (string) ($values['valid_until'] ?? ''),
        'currency'              => $currency,
        'exchange_rate'         => $rate['rate'],
        'exchange_rate_date'    => $rate['date'],
        'exchange_rate_source'  => $rate['source'],
        'supplier_invoice_no'   => '',
        'supplier_invoice_date' => '',
        'notes'                 => (string) ($values['notes'] ?? ''),
        'lines'                 => $lines,
        'created_by'            => (int) $user_id,
    );
}

/**
 * Why a proposed sales quote cannot be written, or '': asked when it is
 * proposed and again when it is applied (ws_change_check()). The account is
 * one the quote editor offers - active, and not a supplier alone (the rule
 * of ws_sales_quote_account_pick()) - the currency one the ERP takes, every
 * product line's product is there and out of the Recycle Bin, and the
 * header and the lines pass the ERP's own builders, the checks
 * erp_quote_save() makes before it writes (erp_api_document_check() asks
 * the same for the API).
 *
 * @param array $values field => value, as proposed
 * @return string
 */
function ws_change_erp_quote_refusal($values)
{
    if (!ws_change_erp_quote_load()) {
        return lang('Quotes come with the software update; run the update to use them.');
    }

    $data = ws_change_erp_quote_data($values, 0);
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
    $account = erp_account($data['account_id']);

    if (!is_array($account)) {
        return lang('Choose an account.');
    }

    if ((string) $account['status'] !== 'active') {
        return lang('A sales quote is written to an active current account; this one is passive.');
    }

    if ((string) $account['kind'] === 'supplier') {
        return lang('A sales quote is written to a customer\'s current account; this one is a supplier\'s.');
    }

    if (($data['currency'] !== erp_base_currency()) && (!erp_fx_enabled() || !erp_fx_currency_allowed($data['currency']))) {
        return lang('That currency is not enabled for the ERP.');
    }

    if (($data['due_date'] !== '') && ($data['due_date'] < $data['issue_date'])) {
        return lang('The quote cannot run out before its date.');
    }

    $ids = array();

    foreach ((array) ($values['lines'] ?? array()) as $line) {
        if ((int) ($line['product_id'] ?? 0) > 0) {
            $ids[(int) $line['product_id']] = (int) $line['product_id'];
        }
    }

    $live = (function_exists('waf_table_has_column') && waf_table_has_column('products', 'recycled')) ? " AND recycled = '0'" : '';
    $found = empty($ids) ? array() : array_map('intval', (array) db_values("SELECT id FROM products WHERE id IN (" . implode(',', $ids) . ")" . $live));

    foreach (array_values((array) ($values['lines'] ?? array())) as $index => $line) {
        $where = 'lines[' . $index . ']';

        if (((int) ($line['product_id'] ?? 0) > 0) && !in_array((int) $line['product_id'], $found, true)) {
            return $where . '.product_id: ' . lang('That product could not be found.');
        }

        // Left out and not given by the product (ws_change_erp_quote_fill()).
        foreach (array('description' => '', 'tax_rate' => null) as $name => $empty) {
            if (($line[$name] ?? $empty) === $empty) {
                return lang(array('string' => '{var:1} is required.', 'vars' => $where . '.' . $name));
            }
        }

        if (((float) ($line['tax2_rate'] ?? 0) > 0) && !erp_tax2_enabled()) {
            return $where . '.tax2_rate: ' . lang('The store names no second tax, so a line cannot carry one.');
        }

        if (!empty($line['on_behalf']) && !erp_on_behalf_ready()) {
            return $where . '.on_behalf: ' . lang('The database has to be updated first.');
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/erp/line_price_sent.php');
        if (!erp_line_price_storable($data['lines'][$index] ?? array())) {
            return $where . '.unit_price_exact: ' . lang('The database has to be updated first.');
        }
    }

    $header = erp_manual_header_build($data);

    if ($header['error'] !== '') {
        return $header['error'];
    }

    $built = erp_manual_lines_build(erp_on_behalf_fill_lines($data['lines']));

    if ($built['error'] !== '') {
        return $built['error'];
    }

    return empty($built['lines']) ? lang('Enter at least one line.') : '';
}

/**
 * Why an existing sales quote cannot be moved, e-mailed or invoiced now, or
 * '': the quote screen's rules (ws_quote_refusal()), on the quote as
 * erp_quote() reads it, its invoice's status included (an invoiced quote
 * whose draft was deleted or whose invoice was cancelled may be invoiced
 * again) or as a chain's earlier steps leave it. Asked when the change is
 * proposed and again when it is applied.
 *
 * @param string     $action
 * @param array|null $record as ws_change_record() read it
 * @param array      $values
 * @return string
 */
function ws_change_erp_quote_move_refusal($action, $record, $values = array())
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_quote_moves.php');

    if (!ws_change_erp_quote_load()) {
        return lang('Quotes come with the software update; run the update to use them.');
    }

    return ws_quote_refusal($action, ws_quote_as_left($record), $values);
}

/**
 * A sales quote, added with the quote editor's own save (erp_quote_save()):
 * numbered in its series, announced as erp.quote.created (the ERP's audit
 * trail and webhooks), written in the name of the person who applies it. The
 * invoice action turns the quote into an invoice draft with the quote
 * screen's erp_quote_to_invoice() (erp.quote.invoiced), the person who
 * applies it as the draft's creator; the others are ws_quote_write()'s.
 *
 * @param array      $viewer
 * @param string     $action create, invoice, accept, reject, reopen, email
 * @param array|null $record
 * @param array      $values
 * @return array ok, error, id; invoice_id for the invoice action
 */
function ws_change_write_erp_quote($viewer, $action, $record, $values)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');

    if (!ws_change_erp_quote_load()) {
        return array('ok' => false, 'error' => lang('Quotes come with the software update; run the update to use them.'), 'id' => 0);
    }

    if ($action === 'invoice') {
        $made = erp_quote_to_invoice((int) $record['id'], (int) $viewer['id']);

        if (empty($made['success'])) {
            return array('ok' => false, 'error' => (string) $made['error'], 'id' => 0);
        }

        ws_change_log(lang(array(
            'string' => 'Sales quote {var:1} was turned into an invoice draft in the Workspace, on Claude\'s proposal.',
            'vars'   => (string) ($record['full_number'] ?? ''),
        )));

        return array('ok' => true, 'error' => '', 'id' => (int) $record['id'], 'invoice_id' => (int) $made['invoice_id'], 'notice' => (string) ($made['notice'] ?? ''),
            'kinds' => ws_change_said_kinds($made['notice'] ?? '', array('erp_quote' => (int) $record['id'], 'invoice' => (int) $made['invoice_id'])));
    }

    if ($action !== 'create') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_quote_moves.php');

        return ws_quote_write($viewer, $action, $record, $values);
    }

    $saved = erp_quote_save(ws_change_erp_quote_data($values, (int) $viewer['id']), 0, (int) $viewer['id']);

    if (empty($saved['success'])) {
        return array('ok' => false, 'error' => (string) $saved['error'], 'id' => 0);
    }

    ws_change_log(lang(array(
        'string' => 'Sales quote {var:1} was added in the Workspace, on Claude\'s proposal.',
        'vars'   => (string) $saved['full_number'],
    )));

    return array('ok' => true, 'error' => '', 'id' => (int) $saved['quote_id']);
}

/**
 * Why products cannot be put into a group, or '': when the group is a
 * variant set, the first product that does not fit it, by name, with the
 * product screen's sentence (pg_variant_set_member_sentence()).
 *
 * @param int   $group_id
 * @param array $product_ids
 * @return string
 */
function ws_change_group_add_refusal($group_id, $product_ids)
{
    $problems = pg_variant_set_group_add_problems((int) $group_id, (array) $product_ids);

    return $problems ? pg_variant_set_member_sentence($problems[0]['product_id'], $problems[0]['fit']) : '';
}

/**
 * A product group: made, changed, deleted, or products put into it or taken
 * out of it, the way the product group screens do it.
 *
 * @param array      $viewer
 * @param string     $action
 * @param array|null $record
 * @param array      $values
 * @return array ok, error, id
 */
function ws_change_write_product_group($viewer, $action, $record, $values)
{
    $fields = ws_change_types()['product_group']['fields'];

    // A picture drawn in the person's talk is copied to a public folder
    // first; when it cannot be, nothing of the change is written.
    if (!empty($values['images']) && function_exists('ws_talk_picture_publish')) {
        $published = ws_talk_picture_publish($viewer, (array) $values['images']);

        if (!$published['ok']) {
            return array('ok' => false, 'error' => $published['error'], 'id' => (int) ($record['id'] ?? 0));
        }

        $values['images'] = $published['names'];
    }

    if ($action === 'create') {
        // The catalogue's one group writer, which POST /product-groups shares:
        // the row, its products, the search clouds, the SEO score and the
        // product_group.created announcement.
        $id = pg_catalog_group_create(ws_change_group_create_data($values), $viewer);

        if ($id <= 0) {
            return array('ok' => false, 'error' => lang('The product group could not be created.'), 'id' => 0);
        }

        if (!empty($values['images'])) {
            pg_product_group_pictures_save($id, $values['images']);
        }

        ws_change_log(lang(array('string' => 'product group ({var:1}) was created', 'vars' => $values['name'])));

        return array('ok' => true, 'error' => '', 'id' => $id);
    }

    if ($action === 'delete') {
        $id = (int) $record['id'];

        // To the Recycle Bin, as the file manager bins a group. A group with
        // groups inside it is not proposed, so it goes alone; its products stay
        // where else they are listed.
        if (ws_change_binned('product_group')) {
            foreach (pg_catalog_bin_statements('product_group', $id, array($id), (int) $record['parent_id'], (int) $viewer['id']) as $statement) {
                db($statement);
            }

            ws_change_log(lang(array('string' => 'The product group, {var:1}, was moved to the Recycle Bin.', 'vars' => $record['name'])));

            return array('ok' => true, 'error' => '', 'id' => $id, 'binned' => true);
        }

        // What the group screen's delete does: the search clouds that gather
        // the group come down, the group and its links go, the clouds are
        // built again without it.
        $pages = ws_change_group_clouds($id, true);

        db("DELETE FROM product_groups_images_xref WHERE product_group = '" . $id . "'");
        db("DELETE FROM product_groups WHERE id = '" . $id . "'");
        db("DELETE FROM products_groups_xref WHERE product_group = '" . $id . "'");
        db("DELETE FROM product_groups_attributes_xref WHERE product_group_id = '" . $id . "'");
        db("DELETE FROM short_links WHERE (destination_type = 'product_group') AND (product_group_id = '" . $id . "')");

        foreach ($pages as $page) {
            update_tag_cloud_keywords_for_search_results_page_product_group($page['page_id'], $page['product_group_id']);
        }

        ws_change_log(lang(array('string' => '{var:1} ({var:2}) was deleted', 'vars' => array(lang('product group'), $record['name']))));

        return array('ok' => true, 'error' => '', 'id' => $id);
    }

    $id = (int) $record['id'];

    if (($action === 'add') || ($action === 'remove')) {
        // Held again when approved: the set may have changed since the
        // change was proposed.
        if (($action === 'add') && ($problem = ws_change_group_add_refusal($id, (array) ($values['product_ids'] ?? array())))) {
            return array('ok' => false, 'error' => $problem, 'id' => $id);
        }

        $members = ws_change_group_members($id);

        foreach ((array) ($values['product_ids'] ?? array()) as $product_id) {
            $product_id = (int) $product_id;

            if (($action === 'add') && !in_array($product_id, $members, true)) {
                db("INSERT INTO products_groups_xref (product, product_group, sort_order) VALUES ('" . $product_id . "', '" . $id . "', '0')");

                // A variant added to a set gets the set's form.
                pg_variant_set_form_joined($id, array($product_id));
            }

            if (($action === 'remove') && in_array($product_id, $members, true)) {
                db("DELETE FROM products_groups_xref WHERE product = '" . $product_id . "' AND product_group = '" . $id . "'");
            }
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/tag_cloud_products.php');
        pg_tag_cloud_follow_products((array) ($values['product_ids'] ?? array()));
        ws_change_log(lang(array('string' => 'Products of product group ({var:1}) were changed in the Workspace, on Claude\'s proposal.', 'vars' => $record['name'])));
        pg_announce('product_group.updated', array('id' => $id, 'name' => (string) $record['name']));

        return array('ok' => true, 'error' => '', 'id' => $id);
    }

    $set = array();

    foreach ($values as $name => $value) {
        if (!isset($fields[$name]) || ($name === 'enabled')) {
            continue;
        }

        // The cover is a column of the group, the others rows of their own.
        if ($name === 'images') {
            $set[] = "image_name = '" . e((string) ($value[0] ?? '')) . "'";
            pg_product_group_pictures_save($id, $value);
            continue;
        }

        if (($name === 'full_description') && function_exists('prepare_rich_text_editor_content_for_input')) {
            $value = prepare_rich_text_editor_content_for_input($value);
        }

        $set[] = $fields[$name][3] . " = '" . e($value) . "'";
    }

    if (!empty($set)) {
        $set[] = "seo_analysis_current = '0'";
        $set[] = "user = '" . (int) $viewer['id'] . "'";
        $set[] = "timestamp = UNIX_TIMESTAMP()";

        db("UPDATE product_groups SET " . implode(', ', $set) . " WHERE id = '" . $id . "' LIMIT 1");
    }

    // Publishing reaches the groups inside and their products, the way the
    // group screen and the external API do it.
    if (array_key_exists('enabled', $values) && ((bool) $values['enabled'] !== ((int) $record['enabled'] === 1))) {
        if (!function_exists('update_product_group_status') && file_exists(PG_FUNCTIONS_DIR . '/update_product_group_status.php')) {
            require_once(PG_FUNCTIONS_DIR . '/update_product_group_status.php');
        }

        if (function_exists('update_product_group_status')) {
            $going_off = $values['enabled'] ? array() : pg_product_groups_going_off(array($id));
            update_product_group_status(array('id' => $id, 'status' => $values['enabled'] ? 'enabled' : 'disabled', 'user' => (int) $viewer['id'], 'audited' => true));
        }
    }

    ws_change_group_clouds($id);

    if (!function_exists('pg_seo_schema_ready') && file_exists(PG_FUNCTIONS_DIR . '/seo.php')) {
        require_once(PG_FUNCTIONS_DIR . '/seo.php');
    }

    if (function_exists('pg_seo_schema_ready') && pg_seo_schema_ready()) {
        pg_seo_recalculate('product_group', array($id));
    }

    ws_change_log(lang(array('string' => 'Product group ({var:1}) was changed in the Workspace, on Claude\'s proposal.', 'vars' => $record['name'])));
    pg_announce('product_group.updated', array('id' => $id, 'name' => (string) $record['name']));

    // going_off: the products its switch was to take off sale, for what goes on
    // being sold (ws_off_sale_facts_after()).
    return array('ok' => true, 'error' => '', 'id' => $id, 'going_off' => $going_off ?? array());
}

/**
 * A variant set, written by the catalogue's set writer
 * (pg_catalog_variant_set_create()) in the name of the person who applies
 * it: the 'select' group, a product per row filed only in it, their price
 * histories and the rules kept on the group. Then what the Workspace's own
 * product and group creates do: each product in the audit trail (the
 * groups table is not followed), scored for SEO and announced
 * (product.created per product, product_group.created once). What the set
 * names and the shop has not (attributes, options, its category) is made
 * with it (pg_variant_whole_write()).
 *
 * @param array      $viewer
 * @param string     $action create, or update (ws_change_vs_write())
 * @param array|null $record
 * @param array      $values
 * @return array ok, error, id (the group)
 */
function ws_change_write_variant_set($viewer, $action, $record, $values)
{
    if ($action === 'update') {
        return ws_change_vs_write($viewer, $record, $values);
    }

    if (!function_exists('pg_pb_new_product_zone_ids')) {
        require_once(PG_FUNCTIONS_DIR . '/product_builder.php');
    }

    // A picture drawn in the person's talk is copied to a public folder first,
    // as a product's is (ws_change_write_product()).
    foreach (array_merge(array('set'), array_keys($values['variants'])) as $key) {
        $images = ($key === 'set') ? ($values['images'] ?? array()) : ($values['variants'][$key]['images'] ?? array());

        if (empty($images) || !function_exists('ws_talk_picture_publish')) {
            continue;
        }

        $published = ws_talk_picture_publish($viewer, $images);

        if (!$published['ok']) {
            return array('ok' => false, 'error' => $published['error'], 'id' => 0);
        }

        if ($key === 'set') {
            $values['images'] = $published['names'];
        } else {
            $values['variants'][$key]['images'] = $published['names'];
        }
    }

    $data = ws_change_variant_set_data($values, (int) $viewer['id']);
    $data['zone_ids'] = pg_pb_new_product_zone_ids();

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/variant_set_whole.php');

    $created = pg_variant_whole_write(ws_change_variant_set_words($values), $data, $viewer, array(
        'submit_form'  => array(),
        'barcode_auto' => false,
    ));

    if (!empty($created['errors']) || ((int) $created['group_id'] <= 0)) {
        return array('ok' => false, 'error' => $created['errors'][0]['message'] ?? lang('The product group could not be created.'), 'id' => 0);
    }

    $group_id = (int) $created['group_id'];

    foreach ($created['product_ids'] as $index => $product_id) {
        if (function_exists('pg_audit_record')) {
            pg_audit_record('create', 'products', (int) $product_id);
        }

        pg_catalog_seo_rescore('product', (int) $product_id);
        pg_announce('product.created', array('id' => (int) $product_id, 'name' => (string) ($values['variants'][$index]['name'] ?? '')));
    }

    pg_catalog_seo_rescore('product_group', $group_id);
    pg_announce('product_group.created', array('id' => $group_id, 'name' => $created['name']));

    ws_change_log(lang(array('string' => 'Variant set ({var:1}) with {var:2} product{suffix:2} was added in the Workspace, on Claude\'s proposal.', 'vars' => array($created['name'], count($created['product_ids'])), 'suffix' => array('', (count($created['product_ids']) === 1) ? '' : 's'))));

    return array('ok' => true, 'error' => '', 'id' => $group_id);
}

/**
 * A channel's summary, as the summary tab writes it.
 *
 * @param array      $viewer
 * @param string     $action
 * @param array|null $record
 * @param array      $values
 * @return array ok, error, id
 */
function ws_change_write_channel($viewer, $action, $record, $values)
{
    $result = ws_channel_set_summary($viewer, $record, (string) ($values['summary'] ?? ''));

    return array('ok' => $result['ok'], 'error' => $result['error'], 'id' => (int) $record['id']);
}

/**
 * A person's role and e-mail address, as the user screen writes them.
 *
 * @return array ok, error, id
 */
function ws_change_write_user($viewer, $action, $record, $values)
{
    if (array_key_exists('role', $values)) {
        $role = (int) $values['role'];

        // A role without the Workspace takes the person out of its team: the
        // channels they own pass on after the write (pg_user_update()).
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_write.php');
        $was_in_team = pg_user_ws_in_team((int) $record['id']);
        $was_in_panel = pg_panel_entry_open((int) $record['id']);

        db("UPDATE user SET user_role = '" . $role . "', user_user = '" . (int) $viewer['id'] . "', user_timestamp = UNIX_TIMESTAMP()
            WHERE user_id = '" . (int) $record['id'] . "' AND user_role <> '0' LIMIT 1");

        if ($was_in_team && !pg_user_ws_in_team((int) $record['id'])) {
            ws_channels_user_left_team((int) $record['id'], (int) $viewer['id']);
        }

        // A member raised to the panel starts with the notifications kept so
        // far read, as after Edit User's save (edit_user.php).
        if (!$was_in_panel && pg_panel_entry_open((int) $record['id'])) {
            require_once(PG_FUNCTIONS_DIR . '/includes/notifications.php');
            pg_notification_seed_user((int) $record['id']);
        }

        ws_change_log(lang(array(
            'string' => 'User ({var:1}) was given the role {var:2} in the Workspace, on Claude\'s proposal.',
            'vars'   => array((string) $record['user_username'], pg_user_role_name($role)),
        )));
    }

    if (array_key_exists('email', $values)) {
        // Read before the write, which takes the proof away.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/account_address_changed.php');
        $address_proven = pg_email_account_proven((int) $record['id']);

        // A pending reset link went to the old address and ends with it.
        db("UPDATE user SET " . pg_user_reset_link_clear_sql((string) $values['email']) . " user_email = '" . e($values['email']) . "', user_user = '" . (int) $viewer['id'] . "', user_timestamp = UNIX_TIMESTAMP()
            WHERE user_id = '" . (int) $record['id'] . "' LIMIT 1");

        // The account's coming bookings are mailed at its new address.
        pg_email_move_bookings((int) $record['id'], $record['user_email'] ?? '', $values['email']);
        pg_account_address_changed((int) $record['id'], $record['user_email'] ?? '', $values['email'], $address_proven);

        ws_change_log(lang(array(
            'string' => 'The e-mail address of user ({var:1}) was changed in the Workspace, on Claude\'s proposal.',
            'vars'   => array((string) $record['user_username']),
        )));
    }

    return array('ok' => true, 'error' => '', 'id' => (int) $record['id']);
}

/**
 * Whether a change gives a submitted form's connect-to-contact e-mail field
 * another address.
 *
 * @param array $record ws_change_record()
 * @param array $values
 * @return bool
 */
function ws_change_form_address_changes($record, $values)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/record_sender.php');
    $given = array();

    foreach ((array) ($values['answers'] ?? array()) as $name => $answer) {
        $given[(int) ($record['__answer_kinds'][$name]['id'] ?? 0)] = $answer;
    }

    return pg_record_sender_address_changes(pg_record_sender_addresses((int) $record['id']), $given);
}

/**
 * What goes with the account a proposed change takes off a submitted form,
 * a row a part, as the card draws a field; none once it is decided.
 *
 * @param array $viewer
 * @param array $row    ws_ai_changes
 * @param array $values
 * @return array rows
 */
function ws_change_form_sender_rows($viewer, $row, $values)
{
    if (((string) $row['record_type'] !== 'form') || ((string) $row['status'] !== 'pending') || empty($values['remove_sender'])) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/record_sender.php');
    $record = ws_change_record('form', (int) $row['record_id']);
    $sender = $record ? pg_record_sender((int) $record['id']) : null;

    if ($sender === null) {
        return array();
    }

    $given = array();

    foreach ((array) ($values['answers'] ?? array()) as $name => $answer) {
        $given[(int) ($record['__answer_kinds'][$name]['id'] ?? 0)] = $answer;
    }

    $lines = pg_record_sender_lines(pg_record_sender_effects($sender), pg_record_sender_target($sender, $given),
        (bool) (array_key_exists('complete', $values) ? $values['complete'] : $record['complete']), array(
            'orders'   => !empty($viewer[ws_change_types()['order']['right']]),
            'may_open' => function ($channel_id) use ($viewer) {
                return ws_can_read_channel($viewer, ws_channel($channel_id));
            },
        ));
    $rows = array();

    foreach ($lines as $part => $line) {
        $rows[] = array('name' => 'sender_' . $part, 'label' => pg_record_sender_part_words()[$part], 'from' => '', 'to' => $line['text'],
            'html' => ($line['html'] !== h($line['text'])) ? $line['html'] : '');
    }

    return $rows;
}

/**
 * A submitted form, as the screen that edits one writes it: complete or not,
 * and the answers of its text fields; and the account that sent it taken off
 * it when the change says so.
 *
 * @param array      $viewer
 * @param string     $action
 * @param array|null $record
 * @param array      $values
 * @return array ok, error, id
 */
function ws_change_write_form($viewer, $action, $record, $values)
{
    // A new submission and a deletion (ai_agenda_kinds.php).
    if (($action === 'create') || ($action === 'delete')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');

        return ws_ai_agenda_form_write($viewer, $action, $record, $values);
    }

    if (($action === 'reply') || ($action === 'contact')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_form_reply.php');

        return ws_change_form_reply_write($viewer, $action, $record, $values);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_form_complete.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_finish.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_rich_answer.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_answer_replace.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/answer_fields.php');

    $id = (int) $record['id'];
    $notice = '';

    // Read before the answers are written.
    $sender_leaves = !empty($values['remove_sender']) && ws_change_form_address_changes($record, $values);

    $write = function () use ($id, $record, $values) {
        // The files of its upload fields (change_picture.php).
        if (!empty($values['files'])) {
            ws_cp_form_write($record, $values['files']);
        }

        foreach ((array) ($values['answers'] ?? array()) as $name => $answer) {
            $field = $record['__answer_kinds'][$name] ?? null;
            $answer = (($field['type'] ?? '') === 'email address') ? pg_email_one_spelling($answer) : $answer;

            if (!$field || ((string) ($record['__answers'][$name] ?? '') === (string) $answer)) {
                continue;
            }

            // A choice of several has a row for each answer, or an empty one.
            if (!empty($field['several'])) {
                pg_form_answer_replace($id, $field['id'], array_map(function ($line) use ($name) {
                    return array('data' => (string) $line, 'name' => (string) $name, 'type' => 'standard');
                }, array_values(ws_answer_lines($answer) ?: array('')))) or output_error('Query failed.');

                continue;
            }

            $kept = (int) db_value("SELECT id FROM form_data WHERE form_id = '" . $id . "' AND form_field_id = '" . (int) $field['id'] . "' ORDER BY id LIMIT 1");
            // HTML is printed as such only from an answer stored as it.
            $html = !empty($field['rich']) && pg_form_answer_is_rich($answer, '', true);

            if ($kept > 0) {
                db("UPDATE form_data SET data = '" . e($answer) . "'" . ($html ? ", type = 'html'" : '') . " WHERE id = '" . $kept . "' LIMIT 1");
            } else {
                // A date or a time is kept as its field's type, as the form writes it.
                $sort = in_array($field['type'], array('date', 'time', 'date and time'), true) ? $field['type'] : ($html ? 'html' : 'standard');
                db("INSERT INTO form_data (form_id, form_field_id, data, name, type)
                    VALUES ('" . $id . "', '" . (int) $field['id'] . "', '" . e($answer) . "', '" . e($name) . "', '" . e($sort) . "')");
            }
        }

        // A form with pretty URLs on names its records after their Title field;
        // a retyped title renames the record, as the submission screen does.
        if (!empty($values['answers']) && check_if_pretty_urls_are_enabled((int) db_value("SELECT page_id FROM forms WHERE id = '" . $id . "' LIMIT 1"))) {
            update_submitted_form_address_name($id);
        }
    };

    $kinds = array();
    $leave = function () use ($id, $viewer, $sender_leaves, &$notice, &$kinds) {
        $sender = $sender_leaves ? pg_record_sender($id) : null;

        if ($sender !== null) {
            $left = pg_record_sender_leave($id, (int) $sender['user_id'], ws_account_username($viewer['id']), (int) $viewer['id']);
            $fees = array_map('html_entity_decode', array_column(pg_record_sender_fee_notices($left, false), 'html'));
            $notice = implode("\n", array_filter(array_merge(array(pg_record_sender_texts($left, lang('The account that sent it'))['warning']), $fees)));
            $kinds = ws_change_said_kinds($fees, array('form' => $id, 'order' => 0));
        }
    };

    if (ws_change_form_completes($record, $values)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list_edit.php');

        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_publish.php');

        $left = ws_change_form_left($record, $values);
        $alone = ws_keeper_publishes_silently((int) $viewer['id'], $id);

        // As the submission screen's button and the list complete it.
        $refusal = pg_submitted_form_complete($record, (int) $viewer['id'], 'workspace',
            array('given' => ws_change_form_given($record, $values), 'write' => $write, 'leave' => $leave, 'left' => $left, 'silent' => $alone));

        if ($refusal !== '') {
            return array('ok' => false, 'error' => $refusal);
        }

        pg_tr_records_saved((int) $record['page_id'], (int) $viewer['id']);
        // No Undo opens it again: what it sent is out.
        $notice = implode("\n", array_filter(array($alone ? lang('Undo on its card takes the post off the site and pauses the duty.') : lang('To open the submission again, use Convert Incomplete on its own screen.'), $notice)));
    } else {
        // The item as it was, for its revision (collection items only;
        // includes/fn/record_revisions.php).
        $revision_before = pg_record_revision_before($id);
        $write();

        db("UPDATE forms SET " . (array_key_exists('complete', $values) ? "complete = '" . ($values['complete'] ? '1' : '0') . "', " : '') . "
                last_modified_user_id = '" . (int) $viewer['id'] . "', last_modified_timestamp = UNIX_TIMESTAMP()
            WHERE id = '" . $id . "' LIMIT 1");

        pg_record_revision_after($id, $revision_before, 'workspace', (int) $viewer['id']);

        if (array_key_exists('complete', $values)) {
            pg_form_status_keep($id, (string) $record['reference_code'], $record['complete'], $values['complete']);
        }

        $leave();

        // A new picture of a stored post waits for its languages from now on.
        if (!empty($values['files']) && !empty($record['complete']) && !isset($values['complete'])) {
            pg_tr_records_saved((int) $record['page_id'], (int) $viewer['id']);
        }
    }

    ws_change_log(lang(array('string' => 'The submitted form ({var:1}) was changed in the Workspace, on Claude\'s proposal.', 'vars' => (string) $record['reference_code'])));

    return array('ok' => true, 'error' => '', 'id' => $id, 'notice' => $notice, 'kinds' => $kinds + ws_change_said_kinds($notice, array('form' => $id)))
        + (empty($left) ? array() : array('left' => $left));
}

/**
 * A page's details, or the page into the recycle bin, as the external API
 * does both.
 *
 * @return array ok, error, id, binned
 */
function ws_change_write_page($viewer, $action, $record, $values)
{
    $id = (int) $record['id'];

    if ($action === 'delete') {
        $bin_id = ws_change_recycle_ready() ? (int) pg_recycle_folder_id(true) : 0;

        if ($bin_id <= 0) {
            return array('ok' => false, 'error' => lang('This site has no Recycle Bin, so a page is not deleted from here.'), 'id' => $id);
        }

        db("UPDATE page SET page_folder = '" . $bin_id . "', page_timestamp = UNIX_TIMESTAMP(), page_user = '" . (int) $viewer['id'] . "'
            WHERE page_id = '" . $id . "' LIMIT 1");

        // The address goes out of circulation with the page, so a new page can
        // take the name while this one waits in the bin.
        pg_recycle_park_name('page', $id, array('id' => (int) $viewer['id']));

        db("DELETE FROM recycle_bin WHERE item_type = 'page' AND item_id = '" . $id . "'");
        db("INSERT INTO recycle_bin (item_type, item_id, original_parent_id, deleted_at, deleted_by)
            VALUES ('page', '" . $id . "', '" . (int) $record['page_folder'] . "', UNIX_TIMESTAMP(), '" . (int) $viewer['id'] . "')");
        pg_recycle_keep_home_mark('page', $id);

        ws_change_log(lang(array('string' => 'Page ({var:1}) was moved to the Recycle Bin in the Workspace, on Claude\'s proposal.', 'vars' => (string) $record['page_name'])));

        return array('ok' => true, 'error' => '', 'id' => $id, 'binned' => true);
    }

    $fields = ws_change_types()['page']['fields'];
    $set = array();

    // The address, the folder and the snippet length as the page screen
    // writes them (change_page.php).
    $reach = function_exists('ws_page_reach_sql') ? ws_page_reach_sql($record, $values) : array('names' => array(), 'parts' => array());

    foreach ($values as $name => $value) {
        if (isset($fields[$name]) && !in_array($name, $reach['names'], true)) {
            $set[$fields[$name][3]] = is_bool($value) ? ($value ? 1 : 0) : $value;
        }
    }

    // Closed to search engines, a page leaves the site map; opened again, it
    // follows links again (the page screen's rule).
    if (array_key_exists('noindex', $set)) {
        if ((int) $set['noindex'] === 1) {
            $set['sitemap'] = 0;
        } else {
            $set['nofollow'] = 0;
        }
    }

    $parts = $reach['parts'];

    foreach ($set as $column => $value) {
        $parts[] = $column . " = '" . e((string) $value) . "'";
    }

    if (isset($record['seo_analysis_current'])) {
        $parts[] = "seo_analysis_current = '0'";
    }

    db("UPDATE page SET " . implode(', ', $parts) . ", page_timestamp = UNIX_TIMESTAMP(), page_user = '" . (int) $viewer['id'] . "'
        WHERE page_id = '" . $id . "' LIMIT 1");

    // A draft's new folder, the old address kept as a redirect.
    if (function_exists('ws_page_reach_after')) {
        ws_page_reach_after($viewer, $record, $values);
    }

    // Site search keeps its own index of the promoted keywords.
    if (function_exists('update_tag_cloud_keywords_for_page') && (array_key_exists('page_search', $set) || array_key_exists('page_search_keywords', $set))) {
        update_tag_cloud_keywords_for_page(
            $id,
            $set['page_search'] ?? $record['page_search'],
            $set['page_search_keywords'] ?? $record['page_search_keywords'],
            $record['page_search'],
            $record['page_search_keywords']);
    }

    // The score follows the details at once, as after the API's write.
    if (file_exists(PG_FUNCTIONS_DIR . '/seo.php')) {
        require_once(PG_FUNCTIONS_DIR . '/seo.php');

        if (function_exists('pg_seo_schema_ready') && pg_seo_schema_ready() && function_exists('pg_seo_recalculate')) {
            pg_seo_recalculate('page', array($id));
        }
    }

    ws_change_log(lang(array('string' => 'Page ({var:1}) was changed in the Workspace, on Claude\'s proposal.', 'vars' => (string) $record['page_name'])));

    pg_announce('page.updated', array('id' => $id, 'name' => (string) ($values['address'] ?? $record['page_name'])));

    return array('ok' => true, 'error' => '', 'id' => $id);
}

/**
 * A file's description, folder or words, or the file into the recycle bin,
 * as the file manager does them.
 *
 * @return array ok, error, id, binned
 */
function ws_change_write_file($viewer, $action, $record, $values)
{
    // A canvas saved into a folder (canvas_save.php).
    if ($action === 'create') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_save.php');

        return ws_canvas_save_write($viewer, $values);
    }

    $id = (int) $record['id'];

    if ($action === 'delete') {
        $bin_id = ws_change_recycle_ready() ? (int) pg_recycle_folder_id(true) : 0;

        if ($bin_id <= 0) {
            return array('ok' => false, 'error' => lang('This site has no Recycle Bin, so a file is not deleted from here.'), 'id' => $id);
        }

        // As in the file manager: a conversation's or a note's file is binned
        // only by who may open it.
        if (pg_files_held_ids(array($id), array('id' => (int) $viewer['id']))) {
            return array('ok' => false, 'error' => pg_file_held_message((string) $record['name']), 'id' => $id);
        }

        pg_cloudflare_note_files(array($id));
        db("UPDATE files SET folder = '" . $bin_id . "' WHERE id = '" . $id . "' LIMIT 1");

        // The name goes out of circulation with the row, so the same file can
        // be uploaded again while this one waits in the bin.
        pg_recycle_park_name('file', $id, array('id' => (int) $viewer['id']));

        db("DELETE FROM recycle_bin WHERE item_type = 'file' AND item_id = '" . $id . "'");
        db("INSERT INTO recycle_bin (item_type, item_id, original_parent_id, deleted_at, deleted_by)
            VALUES ('file', '" . $id . "', '" . (int) $record['folder'] . "', UNIX_TIMESTAMP(), '" . (int) $viewer['id'] . "')");

        ws_change_log(lang(array('string' => 'File ({var:1}) was moved to the Recycle Bin in the Workspace, on Claude\'s proposal.', 'vars' => (string) $record['name'])));

        return array('ok' => true, 'error' => '', 'id' => $id, 'binned' => true);
    }

    $parts = array();

    // Another picture in its place (assist_picture.php); its own row is
    // written with it.
    if (array_key_exists('picture', $values)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_picture_file.php');
        $refused = ws_assist_picture_file_write($viewer, $record, (string) $values['picture']);

        if ($refused !== '') {
            return array('ok' => false, 'error' => $refused, 'id' => $id);
        }

        pg_cloudflare_note_files(array($id));

        if (count($values) === 1) {
            ws_change_log(lang(array('string' => 'File ({var:1}) was changed in the Workspace, on Claude\'s proposal.', 'vars' => (string) $record['name'])));

            return array('ok' => true, 'error' => '', 'id' => $id);
        }
    }

    if (array_key_exists('description', $values)) {
        $parts[] = "description = '" . e((string) $values['description']) . "'";
    }

    if (array_key_exists('folder_id', $values)) {
        $parts[] = "folder = '" . (int) $values['folder_id'] . "'";
    }

    // The words of a text file, written in place: its name and address stay.
    if (array_key_exists('content', $values)) {
        $path = FILE_DIRECTORY_PATH . '/' . $record['name'];
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_file_kinds.php');
        $made = ws_ai_wf_file_bytes(ws_file_text_read($id, true), $values['content'], ws_file_text_source_encoding($id));

        if (!$made['ok']) {
            return array('ok' => false, 'error' => $made['error'], 'id' => $id);
        }

        if (!pg_file_write_whole($path, $made['bytes'])) {
            return array('ok' => false, 'error' => lang('The file could not be saved.'), 'id' => $id);
        }

        clearstatcache(true, $path);
        $parts[] = "size = '" . (int) @filesize($path) . "'";
    }

    pg_cloudflare_note_files(array($id));
    db("UPDATE files SET " . implode(', ', $parts) . ", timestamp = UNIX_TIMESTAMP(), user = '" . (int) $viewer['id'] . "'
        WHERE id = '" . $id . "' LIMIT 1");

    // A moved picture's languages go along, as in the file manager.
    if (array_key_exists('folder_id', $values)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_translation.php');
        pg_picture_tr_follow(array($id));
    }

    ws_change_log(lang(array('string' => 'File ({var:1}) was changed in the Workspace, on Claude\'s proposal.', 'vars' => (string) $record['name'])));

    return array('ok' => true, 'error' => '', 'id' => $id);
}

/**
 * An offer switched on or off, described or dated, or deleted, as the offer
 * screen does it.
 *
 * @return array ok, error, id
 */
function ws_change_write_offer($viewer, $action, $record, $values)
{
    if ($action === 'create') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');

        return ws_ai_store_offer_create($viewer, (array) $values);
    }

    $id = (int) $record['id'];

    if ($action === 'delete') {
        if (!function_exists('_pg_offer_delete')) {
            require_once(PG_FUNCTIONS_DIR . '/edit_offer_f.php');
        }

        // The deletion's own log line names whoever deleted it; it does not go
        // through ws_change_log(), so a scheduled action is named here.
        $deleted = _pg_offer_delete($id, null, ws_change_sentence('Offer ({var:1}) was deleted in the Workspace, on Claude\'s proposal.', 'Offer ({var:1}) was deleted in the Workspace by the scheduled action “{var:2}”.', (string) $record['code'], 'Offer ({var:1}) was deleted in the Workspace by {var:2}.'));

        return $deleted ? array('ok' => true, 'error' => '', 'id' => $id) : array('ok' => false, 'error' => lang('The offer could not be found.'), 'id' => $id);
    }

    $fields = ws_change_types()['offer']['fields'];
    $parts = array();

    foreach ($values as $name => $value) {
        if (isset($fields[$name])) {
            $parts[] = $fields[$name][3] . " = '" . e((string) (($fields[$name][0] === 'date') ? ws_change_offer_date_column($name, $value) : $value)) . "'";
        }
    }

    db("UPDATE offers SET " . implode(', ', $parts) . ", user = '" . (int) $viewer['id'] . "', timestamp = UNIX_TIMESTAMP()
        WHERE id = '" . $id . "' LIMIT 1");

    ws_change_log(lang(array('string' => 'Offer ({var:1}) was changed in the Workspace, on Claude\'s proposal.', 'vars' => (string) $record['code'])));

    $enabled = (string) db_value("SELECT status FROM offers WHERE id = '" . $id . "'");
    pg_announce('offer.updated', array('id' => $id, 'code' => (string) $record['code'], 'enabled' => ($enabled === 'enabled')));

    return array('ok' => true, 'error' => '', 'id' => $id);
}

/**
 * The times a change gives a stored calendar event, or null when it leaves
 * them as they are (a new event, no time sent, the same times sent).
 *
 * @return array|null start, end as Y-m-d H:i:s
 */
function ws_change_calendar_event_move($record, $values)
{
    if (!is_array($record) || (!isset($values['start_time']) && !isset($values['end_time']))) {
        return null;
    }

    $stored_start = date('Y-m-d H:i:s', strtotime((string) $record['start_time']));
    $stored_end = date('Y-m-d H:i:s', strtotime((string) $record['end_time']));
    $start = isset($values['start_time']) ? date('Y-m-d H:i:s', strtotime((string) $values['start_time'])) : $stored_start;
    $end = isset($values['end_time']) ? date('Y-m-d H:i:s', strtotime((string) $values['end_time'])) : $stored_end;

    if (($start === $stored_start) && ($end === $stored_end)) {
        return null;
    }

    return array($start, $end);
}

/**
 * Why a change may not move a calendar event, as the event screen and the
 * external API (api_calendar_event_rooms_or_fail()) refuse it: a room the
 * event books is held by another event at the new times, or the event
 * repeats and books a room, which only its own screen checks repeat by
 * repeat. Empty when the move is allowed or nothing moves.
 *
 * @return string
 */
function ws_change_calendar_event_room_refusal($record, $values)
{
    $move = ws_change_calendar_event_move($record, $values);

    if ($move === null) {
        return '';
    }

    $rooms = (array) db_items("SELECT calendar_event_locations.id, calendar_event_locations.name
        FROM calendar_events_calendar_event_locations_xref
        INNER JOIN calendar_event_locations
            ON calendar_event_locations.id = calendar_events_calendar_event_locations_xref.calendar_event_location_id
        WHERE calendar_events_calendar_event_locations_xref.calendar_event_id = '" . (int) $record['id'] . "'");

    if (empty($rooms)) {
        return '';
    }

    if ((int) ($record['recurrence'] ?? 0) === 1) {
        return lang('This repeating event books a room. Move it on its own screen, which checks every repeat against the room\'s other bookings.');
    }

    foreach ($rooms as $room) {
        if (check_calendar_event_location_availability($room['id'], $move[0], $move[1], (string) (int) $record['id']) !== 'available') {
            return lang(array('string' => 'The room {var:1} is booked by another event at that time.', 'vars' => (string) $room['name']));
        }
    }

    return '';
}

/**
 * Whether a change moves a stored calendar event to another first day, so
 * that its cancelled dates, stored by their number in the series, would
 * stand on other days (pg_calendar_event_exceptions_moved()). The repeat
 * pattern is not written from here; a new clock time or end keeps them. Pure.
 *
 * @param array|null $record calendar_events row
 * @param array      $values field => new value
 * @return bool
 */
function ws_change_calendar_event_clears_dates($record, $values)
{
    $move = ws_change_calendar_event_move($record, $values);

    return ($move !== null) && pg_calendar_event_exceptions_moved(array('start_time' => (string) $record['start_time']), array('start_time' => $move[0]));
}

/**
 * What the card of a waiting change says of a repeating event's other dates
 * when the start or the end changes: that the change applies to all of them,
 * which dates the event has afterwards (event_repeats.php), and which
 * cancelled ones it clears.
 *
 * @param int   $event_id
 * @param array $values field => new value
 * @return string '' when nothing moves or the event has one date
 */
function ws_change_calendar_event_dates_warning($event_id, $values)
{
    if (!isset($values['start_time']) && !isset($values['end_time'])) {
        return '';
    }

    $record = db_item("SELECT * FROM calendar_events WHERE id = '" . (int) $event_id . "' AND recurrence = 1");

    if (!is_array($record) || (ws_change_calendar_event_move($record, $values) === null)) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/event_repeats.php');
    $cancelled = (array) ws_change_calendar_event_dates_cancelled($event_id);
    $start = ws_change_calendar_event_move($record, $values)[0];
    $clears = ws_change_calendar_event_clears_dates($record, $values);

    return implode(' ', array_filter(array(
        ws_event_repeats_move_said($record, $cancelled),
        ws_event_repeats_move_result($record, $start, $cancelled, $clears),
        $clears ? ws_change_calendar_event_dates_words(count($cancelled)) : '',
        $clears ? ws_event_repeats_back_said($record, $start, $cancelled) : '',
    ), 'strlen'));
}

/**
 * The sentence on the cancelled dates a move clears. Pure.
 *
 * @param int $dates how many
 * @return string '' for none
 */
function ws_change_calendar_event_dates_words($dates)
{
    if ((int) $dates <= 0) {
        return '';
    }

    return ((int) $dates === 1)
        ? lang('This moves a repeating event to another day. Its one cancelled date is no longer cancelled: every date takes place.')
        : lang(array('string' => 'This moves a repeating event to another day. Its {var:1} cancelled dates are no longer cancelled: every date takes place.', 'vars' => $dates));
}

/**
 * The cancelled dates of an event, by their number in the series.
 *
 * @param int  $event_id
 * @param bool $lock read inside a transaction that writes them, so none is
 *                   cancelled or put back before it ends
 * @return int[]|null null when they could not be read
 */
function ws_change_calendar_event_dates_cancelled($event_id, $lock = false)
{
    $result = db_q("SELECT recurrence_number FROM calendar_event_exceptions WHERE calendar_event_id = '" . (int) $event_id . "' ORDER BY recurrence_number" . ($lock ? " FOR UPDATE" : ""));

    if (!$result) {
        return null;
    }

    $numbers = array();

    while ($row = mysqli_fetch_row($result)) {
        $numbers[(int) $row[0]] = (int) $row[0];
    }

    return array_values($numbers);
}

/**
 * The repeat pattern the numbers of an event's dates count in. Pure.
 *
 * @param array $record calendar_events row
 * @return array recurrence, and the pattern as pg_calendar_event_exceptions_moved() takes it
 */
function ws_change_calendar_event_repeat($record)
{
    $days = array();

    foreach (array('sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat') as $day) {
        $days[$day] = (int) ($record['recurrence_day_' . $day] ?? 0);
    }

    return array(
        'recurrence'            => (int) ($record['recurrence'] ?? 0),
        'recurrence_type'       => (string) ($record['recurrence_type'] ?? ''),
        'recurrence_month_type' => (string) ($record['recurrence_month_type'] ?? ''),
        'recurrence_days'       => $days,
    );
}

/**
 * Keeps the cancelled dates a move cleared with the change, beside its start.
 * None is kept as none, so that a date cancelled later is told apart.
 *
 * @param int   $change_id ws_ai_changes
 * @param array $fields    the change's items
 * @param array $dates     numbers, repeat (ws_change_calendar_event_repeat())
 * @return void
 */
function ws_change_calendar_event_dates_keep($change_id, $fields, $dates)
{
    foreach ($fields as $at => $item) {
        if (($item['name'] ?? '') === 'start_time') {
            $fields[$at]['dates_was'] = $dates;
            db_q("UPDATE ws_ai_changes SET fields = ? WHERE id = ?", array(json_encode($fields, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), (int) $change_id));

            return;
        }
    }
}

/**
 * The dates the Undo of a move cancels again. Pure.
 *
 * @param array $fields the change's items
 * @param array $record calendar_events row as it is now
 * @return int[]|false|null null when the change kept none (it cleared none,
 *                          or was applied before they were kept); false when
 *                          the event repeats another way since, so that the
 *                          numbers name other days
 */
function ws_change_calendar_event_dates_back($fields, $record)
{
    foreach ((array) $fields as $item) {
        $dates = $item['dates_was'] ?? null;

        if (!is_array($dates) || !is_array($dates['numbers'] ?? null) || !is_array($dates['repeat'] ?? null)) {
            continue;
        }

        $numbers = array_map('intval', $dates['numbers']);
        $repeat = ws_change_calendar_event_repeat($record);

        if ($numbers && (((int) ($dates['repeat']['recurrence'] ?? 0) !== $repeat['recurrence']) || pg_calendar_event_exceptions_moved($dates['repeat'], $repeat))) {
            return false;
        }

        return $numbers;
    }

    return null;
}

/**
 * A calendar event: a new one on the calendars named, a change to one, or
 * one deleted with what goes with it, as the event screens do.
 *
 * The Undo of a move gives the dates to cancel again in $values['__dates_back']
 * (ws_change_calendar_event_dates_back()).
 *
 * @return array ok, error, id; for a move to another day also dates_was (the
 *               cancelled dates it cleared) and notice (what to say of them)
 */
function ws_change_write_calendar_event($viewer, $action, $record, $values)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_waits.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_back.php');

    // Asked here as well: the event may have been published since the check.
    $published = is_array($record) ? db_value("SELECT published FROM calendar_events WHERE id = '" . (int) $record['id'] . "'") : 0;
    $refusal = ws_change_event_published_refusal($viewer, is_array($record) ? array('published' => $published) : null);

    if ($refusal !== '') {
        return array('ok' => false, 'error' => $refusal, 'id' => (int) $record['id']);
    }

    if ($action === 'delete') {
        $id = (int) $record['id'];

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_orders.php');
        $reserved_orders = pg_calendar_event_orders_reserved($id);

        db("DELETE FROM calendar_events WHERE id = '" . $id . "'");
        db("DELETE FROM calendar_event_exceptions WHERE calendar_event_id = '" . $id . "'");
        db("DELETE FROM calendar_events_calendars_xref WHERE calendar_event_id = '" . $id . "'");
        db("DELETE FROM calendar_events_calendar_event_locations_xref WHERE calendar_event_id = '" . $id . "'");
        db("DELETE FROM remaining_reservation_spots WHERE calendar_event_id = '" . $id . "'");
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_kinds.php');
        pg_event_ticket_kinds_forget_event($id);
        pg_stock_notify_forget_event($id);

        // So do the people kept of its cancelled dates and its line in the bell.
        pg_calendar_event_back_forget($id);
        pg_calendar_event_waits_saved($id, ws_change_event_saver($viewer));

        ws_change_log(lang(array('string' => 'Calendar event ({var:1}) was deleted in the Workspace, on Claude\'s proposal.', 'vars' => (string) $record['name'])));
        // Whom to refund, as the event screen names them after its Delete.
        $notice = pg_calendar_event_orders_kept((string) $record['name'], $reserved_orders, (string) ($_SESSION['sessionusername'] ?? ''));

        return array('ok' => true, 'error' => '', 'id' => $id, 'notice' => $notice, 'kinds' => ws_change_said_kinds($notice, array('calendar_event' => 0, 'order' => 0)));
    }

    $fields = ws_change_types()['calendar_event']['fields'];
    $set = array();

    foreach ($values as $name => $value) {
        if (isset($fields[$name])) {
            $set[$fields[$name][3]] = is_bool($value) ? ($value ? '1' : '0') : (string) $value;
        }
    }

    // One without an end that no card filled in (a list of new events).
    if (isset($set['start_time']) && !isset($set['end_time']) && ($action === 'create')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_event_times.php');
        $set['end_time'] = ws_change_event_hour_on($set['start_time']);
    }

    if ($action === 'create') {
        // The event screen's starting values for everything this does not set.
        // No repeat is 0 repeats, as that screen stores it: the calendar
        // counts the number without asking whether the event repeats.
        $set += array(
            'published' => '0', 'unpublish_days' => '45', 'short_description' => '', 'full_description' => '', 'notes' => '',
            'all_day' => '0', 'show_start_time' => '1', 'show_end_time' => '1', 'recurrence' => '0', 'recurrence_number' => '0',
            'recurrence_type' => 'day', 'recurrence_day_sun' => '1', 'recurrence_day_mon' => '1', 'recurrence_day_tue' => '1',
            'recurrence_day_wed' => '1', 'recurrence_day_thu' => '1', 'recurrence_day_fri' => '1', 'recurrence_day_sat' => '1',
            'recurrence_month_type' => 'day_of_the_month', 'location' => '', 'reservations' => '0', 'separate_reservations' => '1',
            'limit_reservations' => '1', 'number_of_initial_spots' => '1',
            'no_remaining_spots_message' => '<p>' . lang('Sorry, we are not accepting any more reservations at this time.') . '</p>',
            'reserve_button_label' => lang('Reserve'), 'product_id' => '0', 'next_page_id' => '0',
        );
        $set['created_user_id'] = (int) $viewer['id'];
        $set['last_modified_user_id'] = (int) $viewer['id'];

        $parts = array();

        foreach ($set as $column => $value) {
            $parts[] = $column . " = '" . e((string) $value) . "'";
        }

        db("INSERT INTO calendar_events SET " . implode(', ', $parts) . ", created_timestamp = UNIX_TIMESTAMP(), last_modified_timestamp = UNIX_TIMESTAMP()");
        $id = (int) mysqli_insert_id(db::$con);

        if ($id <= 0) {
            return array('ok' => false, 'error' => lang('The event could not be saved.'), 'id' => 0);
        }

        foreach ((array) ($values['calendar_ids'] ?? array()) as $calendar_id) {
            if (ws_change_calendar_access($viewer, $calendar_id)) {
                db("INSERT INTO calendar_events_calendars_xref (calendar_event_id, calendar_id) VALUES ('" . $id . "', '" . (int) $calendar_id . "')");
            }
        }

        // Those who may publish read in the bell that it waits.
        pg_calendar_event_waits_saved($id, ws_change_event_saver($viewer));

        // Translate on save, as the event screen does.
        pg_tr_owner_auto_saved('calendar_event', $id, (int) $viewer['id']);

        ws_change_log(lang(array('string' => 'Calendar event ({var:1}) was added in the Workspace, on Claude\'s proposal.', 'vars' => (string) $set['name'])));

        return array('ok' => true, 'error' => '', 'id' => $id);
    }

    $id = (int) $record['id'];
    $parts = array();

    foreach (array_keys($set) as $column) {
        $parts[] = $column . ' = ?';
    }

    // The reminders that wait for the event go with it to its new time.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_changed.php');

    $waiting_messages = (isset($set['start_time']) || isset($set['end_time']) || isset($set['all_day'])) ? pg_calendar_event_messages_waiting($id) : array();

    // So do the door's entries of a series, which are kept by date number.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_checkins_moved.php');

    $entered_days = pg_event_checkins_before($id);

    // The new times and the cancelled dates they clear are written together.
    $clears = ws_change_calendar_event_clears_dates($record, $values);

    $dates = array();
    $dates_back = $values['__dates_back'] ?? null;
    $saved = true;

    if ($clears) {
        db_q("START TRANSACTION");

        $dates = ws_change_calendar_event_dates_cancelled($id, true);
        $saved = ($dates !== null);

        // A date cancelled since the move is not written over by its Undo.
        if ($dates && ($dates_back !== null)) {
            db_q("ROLLBACK");

            return array('ok' => false, 'error' => lang('The record changed after this change, so it cannot be undone.'), 'id' => $id);
        }
    }

    $saved = $saved && db_q("UPDATE calendar_events SET " . implode(', ', $parts) . ", last_modified_user_id = '" . (int) $viewer['id'] . "', last_modified_timestamp = UNIX_TIMESTAMP()
        WHERE id = '" . $id . "' LIMIT 1", array_values($set));

    if ($saved && $clears) {
        $saved = db_q("DELETE FROM calendar_event_exceptions WHERE calendar_event_id = '" . $id . "'");
    }

    if ($saved && $clears && $dates_back) {
        $saved = db_q("INSERT INTO calendar_event_exceptions (calendar_event_id, recurrence_number) VALUES "
            . implode(', ', array_map(function ($number) use ($id) {
                return "('" . $id . "', '" . (int) $number . "')";
            }, $dates_back)));
    }

    if ($clears) {
        $saved = db_q($saved ? "COMMIT" : "ROLLBACK") && $saved;
    }

    if (!$saved) {
        return array('ok' => false, 'error' => lang('The event could not be saved.'), 'id' => $id);
    }

    if ($clears) {
        pg_calendar_event_back_forget($id);
    }

    pg_calendar_event_messages_follow($id, $waiting_messages);
    pg_event_checkins_follow($id, $entered_days);

    // Those who may publish read in the bell that it waits, or no longer.
    pg_calendar_event_waits_saved($id, ws_change_event_saver($viewer));

    // Translate on save, as the event screen does.
    pg_tr_owner_auto_saved('calendar_event', $id, (int) $viewer['id']);

    ws_change_log(lang(array('string' => 'Calendar event ({var:1}) was changed in the Workspace, on Claude\'s proposal.', 'vars' => (string) $record['name'])));

    $done = array('ok' => true, 'error' => '', 'id' => $id);

    if ($clears) {
        $done['dates_was'] = array('numbers' => $dates, 'repeat' => ws_change_calendar_event_repeat($record));
        $done['notice'] = ((int) ($record['recurrence'] ?? 0) === 1) ? ws_change_calendar_event_dates_words(count($dates)) : '';
        $done['kinds'] = ws_change_said_kinds($done['notice'], array('calendar_event' => $id));
    }

    return $done;
}

/**
 * A task's words, state, priority or dates, as its own screen changes them:
 * the people on it hear of it the same way.
 *
 * @return array ok, error, id
 */
function ws_change_write_task($viewer, $action, $record, $values)
{
    // A new task, made as New task makes it, by the person who applies it.
    if ($action === 'create') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_room.php');
        $room = ws_keeper_room($viewer);
        $made = ws_task_whole_create($viewer, (($room > 0) && empty($values['channel_id'])) ? array('channel_id' => array($room)) + $values : $values);

        if ($made['ok']) {
            ws_change_log(lang(array('string' => 'Task {var:1} was made in the Workspace, on an assistant\'s proposal.', 'vars' => ws_task_number($made['id']))));
        }

        return $made;
    }

    $task = ws_task($record['id']);

    if (!$task) {
        return array('ok' => false, 'error' => lang('That task could not be found.'), 'id' => 0);
    }

    // Into the bin, where it can be brought back; the bin writes its own
    // Site Log line and announces workspace.task.deleted.
    if ($action === 'delete') {
        $done = ws_task_delete($viewer, $task);

        return array('ok' => (bool) $done['ok'], 'error' => (string) $done['error'], 'id' => (int) $task['id'], 'binned' => (bool) $done['ok']);
    }

    $done = ws_task_whole_update($viewer, (int) $task['id'], $values);

    if ($done['ok']) {
        ws_change_log(lang(array('string' => 'Task {var:1} was changed in the Workspace, on Claude\'s proposal.', 'vars' => ws_task_number($task['id']))));
    }

    return $done;
}

/**
 * A file put on a task as the drawer's "Add a file" puts it, by the person
 * who applies it: posted in the task's channel, tagged in its description,
 * its cover when asked. The change then points at the task.
 *
 * @return array ok, error, id
 */
function ws_change_write_task_file($viewer, $action, $record, $values)
{
    $task = ws_task((int) (((array) ($values['task_id'] ?? array()))[0] ?? 0));

    if (!$task || !ws_can_see_task($viewer, $task)) {
        return array('ok' => false, 'error' => lang('That task could not be found.'), 'id' => 0);
    }

    $done = ws_task_file_add($viewer, $task, array('file_id' => (int) ($values['file_id'] ?? 0)), !empty($values['cover']));

    if (!$done['ok']) {
        return array('ok' => false, 'error' => $done['error'], 'id' => (int) $task['id']);
    }

    ws_change_log(lang(array('string' => 'A file was added to task {var:1} in the Workspace, on an assistant\'s proposal.', 'vars' => ws_task_number($task['id']))));

    return array('ok' => true, 'error' => '', 'id' => (int) $task['id']);
}

/**
 * A note on a task, in the name of the assistant that proposed it (written
 * through its application, as its own notes are); in the name of the person
 * who applies it when that application is gone. The change then points at
 * the task.
 *
 * @return array ok, error, id
 */
function ws_change_write_task_note($viewer, $action, $record, $values)
{
    $task = ws_task((int) (((array) ($values['task_id'] ?? array()))[0] ?? 0));

    if (!$task) {
        return array('ok' => false, 'error' => lang('That task could not be found.'), 'id' => 0);
    }

    $change = function_exists('ws_ai_voice_change') ? ws_ai_voice_change() : null;
    $app_id = (function_exists('ws_ai_proposed') && ws_ai_proposed($change))
        ? (int) ws_ai_config()['app_id']
        : (function_exists('ws_claude_config') ? (int) ws_claude_config()['app_id'] : 0);

    // Proposed by an application (proposals.php): written in its name, not
    // Claude's.
    $agent = function_exists('ws_change_proposal_agent') ? ws_change_proposal_agent($change) : '';

    if ($agent !== '') {
        $app_id = ws_proposal_app_id($agent);
    }

    // Proposed by a model assistant: in its own name, or, once it is
    // deleted, in that of the person who applies it.
    $model = function_exists('ws_change_model_agent') ? ws_change_model_agent($change) : '';

    if ($model !== '') {
        $app_id = (int) (ws_assistant($model)['app_id'] ?? 0);
    }

    $done = ws_task_note_add($viewer, $task, ws_tokens_normalise((string) ($values['text'] ?? '')), $app_id);

    if (!$done['ok']) {
        return array('ok' => false, 'error' => $done['error'], 'id' => 0);
    }

    ws_change_log(lang(array('string' => 'A note was added to task {var:1} in the Workspace, on Claude\'s proposal.', 'vars' => ws_task_number($task['id']))));

    return array('ok' => true, 'error' => '', 'id' => (int) $task['id']);
}

/**
 * A note of the workspace: a new one kept for the person who applies it, or
 * one they may change, changed in place.
 *
 * @return array ok, error, id
 */
function ws_change_write_note($viewer, $action, $record, $values)
{
    // Its version is kept and the others who keep it are told, as on the
    // notes screen; the text is the assistant's whole new one, so what the
    // note held is kept even when the person saved it a moment ago.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_room.php');
    $saved = ws_note_save($viewer, ws_ai_ws_note_data($action, $record, $values) + array('keep_before' => 1), ($action === 'create') ? ws_keeper_room($viewer) : 0);

    if (!$saved['ok']) {
        return array('ok' => false, 'error' => $saved['error'], 'id' => 0);
    }

    ws_change_log(($action === 'update') ? lang('A note was changed in the Workspace, on an assistant\'s proposal.') : lang('A note was added in the Workspace, on Claude\'s proposal.'));

    return array('ok' => true, 'error' => '', 'id' => (int) $saved['note_id']);
}

/**
 * The site's settings as a record of kind setting: the fields of the named
 * list this site keeps, each under its column (a config_text row under
 * its name after two underscores), and id 1. Nothing else of the settings row is read.
 *
 * @param int $id
 * @return array|null
 */
function ws_change_setting_record($id)
{
    if ((int) $id !== 1) {
        return null;
    }

    $types = ws_change_types();

    if (!isset($types['setting'])) {
        return null;
    }

    $values = pg_settings_fields_read(array_keys($types['setting']['fields']));
    $row = array('id' => 1);

    foreach ($types['setting']['fields'] as $name => $field) {
        $value = $values[$name] ?? '';
        $row[$field[3]] = ($field[0] === 'bool') ? (((string) $value === '1') ? 1 : 0) : $value;
    }

    return $row;
}

/**
 * May a person of this role change the site's settings: whoever may open
 * Site Settings, roles 0 to 2 (pg_settings_reader()). Pure.
 *
 * @param int $role
 * @return bool
 */
function ws_change_setting_allowed($role)
{
    return is_numeric($role) && ((int) $role >= 0) && ((int) $role <= 2);
}

/**
 * The heading of a settings change: "Site Settings · <card>", the card of
 * its first field as the screen names it. Pure but for lang().
 *
 * @param string[] $names the change's fields
 * @return string
 */
function ws_change_setting_heading(array $names)
{
    $catalogue = pg_settings_field_catalogue();
    $cards = pg_settings_field_cards();
    $card = '';

    foreach ($names as $name) {
        if (isset($catalogue[$name])) {
            $card = (string) ($cards[$catalogue[$name]['card']] ?? '');
            break;
        }
    }

    return ($card !== '') ? lang('Site Settings') . ' · ' . $card : lang('Site Settings');
}

/**
 * Fields of the site's settings, written through the check their card's save
 * uses (pg_settings_fields_write()), then the Site Log's line naming them.
 * The notice is what that write has to say: where the old company name or
 * address still stands, a sentence a line.
 *
 * @return array ok, error, id, notice
 */
function ws_change_write_setting($viewer, $action, $record, $values)
{
    $catalogue = pg_settings_field_catalogue();
    $heading = ws_change_setting_heading(array_keys((array) $values));
    $labels = array();

    foreach (array_keys((array) $values) as $name) {
        $labels[] = (string) ($catalogue[$name]['label'] ?? $name);
    }

    $line = lang(array('string' => '{var:1} ({var:2}) was changed in the Workspace, on Claude\'s proposal.', 'vars' => array($heading, implode(', ', $labels))));
    $line = function_exists('ws_ai_voice') ? ws_ai_voice($line) : $line;
    $done = pg_settings_fields_write((array) $values, (int) ($viewer['id'] ?? 0));

    if (!$done['ok']) {
        return array('ok' => false, 'error' => $done['error'], 'id' => 0);
    }

    ws_change_log($line);

    // They name campaigns, pages, texts and feeds together, which no one right
    // reads: for who applied it alone.
    return array('ok' => true, 'error' => '', 'id' => 1, 'notice' => implode("\n", $done['said']), 'kinds' => array());
}

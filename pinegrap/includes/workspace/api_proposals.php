<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the external API's side of the record changes an application
 * proposes (proposals.php): one route in a channel and its twin on a task,
 * for every kind of record the Workspace changes.
 *
 * An AI app connected over MCP, or an integration with a key, proposes; the
 * person the connection or the key acts for applies the change on its card,
 * with their own rights. Applying and setting aside are no MCP tools
 * (workspace.changes.apply, workspace.changes.dismiss), and over REST a
 * change an application proposed is decided only from the person's own team
 * devices session (ws_api_proposal_decision_gate()), so an application never
 * applies what it proposed, nor what another application did.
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

/**
 * The changes part of a body, as an assistant's answer and a proposal take
 * it: the kinds, actions and fields of ws_change_types(), which
 * ws_changes_input() checks them against. A new kind there (a sales quote, a
 * set of product variants, many new records at once) is described here once
 * and reaches every route that takes changes. The names of the kinds are not
 * written here: {kinds} is put in from ws_change_types() when the text is
 * read (api_param_said()), as the routes are declared on every request,
 * before the owner is known.
 *
 * @param string $applier who applies a change: the person who asked, or
 *                        the person the key or the connection acts for
 * @param bool   $required
 * @param bool   $scheduled an application's proposal in a channel, which
 *                          also takes a flow (and the older scheduled action)
 *                          as a draft
 * @param bool   $brief     the short description a tool carries; the whole
 *                          text then goes to the route's details
 *                          (ws_api_changes_details())
 * @return array the parameter row
 */
function ws_api_changes_param($applier, $required = false, $scheduled = false, $brief = false)
{
    $param = array(
        'name'        => 'changes',
        'in'          => 'body',
        'type'        => 'list',
        'of'          => array('type' => 'string', 'action' => 'string', 'id' => 'integer', 'fields' => 'object', 'product_ids' => 'integer[]', 'bulk' => 'object', 'currency' => 'string', 'reason' => 'string', 'new' => 'string'),
        'max_items'   => WS_CHANGES_PER_ANSWER,
        'kinds'       => 'ws_api_change_kinds_answer_text',
        'description' => 'Proposed record changes, as objects of {type, action, id, fields, product_ids, bulk, reason}. action bulk changes many records of one kind at once (product, stock, product_group, page, file, contact, offer, calendar_event, erp_account, task or plan_item) by the rule in bulk: {action (update, delete, or create with rows: a list of at most ' . (defined('WS_BULK_CREATE_MAX') ? WS_BULK_CREATE_MAX : 200) . ' objects of the fields a new product takes, one per new product, type product, each needing a name no product has and none twice, and each taking placeholder: true in place of images for a plain tile with its name, drawn by the site; more go through the product import; or, with type variant_set, which is made in bulk only and not changed in bulk, rows of at most ' . (defined('WS_BULK_SETS_MAX') ? WS_BULK_SETS_MAX : 20) . ' objects of the fields a new variant_set takes, no name, SKU or barcode twice among them), scope (all, group with group_id for products, search with a word of the name, ids with a list), only_empty (a text field the records must have empty), field, operation (set with value; percent with value such as 50 or -10; add with value, money in minor units; generate with instruction, the text Pinegrap AI writes for each record, up to three text fields in field separated by commas; values with values, an object of id => new value; pictures, type product only, with rows: a list of at most ' . (defined('WS_BULK_PICTURES_MAX') ? WS_BULK_PICTURES_MAX : 100) . ' objects {id or sku, images}, one per product, the file names of pictures on the site, and value add, after the ones the product has, or replace; picture_texts, the same with {id or sku, image_alts} and no value), round (whole, for money)}. Scope all reaches every record of the kind and search every one that holds the word, of a contact also in its company or e-mail address: the ids of one page of a list are never all that match. An empty value, with set or in values, empties the field, and is refused where the record needs it; delete in bulk only where an administrator allowed it under Site Settings › Accounts and sign-in › Deleting many at once. The card shows how many records it reaches; ' . $applier . ' applies it. type: {kinds}. action: update (the default), create (no id), delete (no fields; a product, a group, a page or a file goes to the Recycle Bin), add or remove (product_group only: product_ids, a list of product ids put into the group or taken out of it), invoice (of an erp_quote: id is the quote, no fields; an open, expired or accepted sales quote becomes an invoice draft dated today at the prices quoted when it is applied, an invoiced, rejected or cancelled one is refused), ship (order only: one shipping address marked as shipped, every line in full, as the order screen\'s Mark as shipped does, with the fields address_id (the order\'s only one when left out), parcels (a list of {number, carrier}; carrier a key such as aras or ups, a name, or left out) and ship_date (YYYY-MM-DD, not after today; today when left out); only an order not cancelled or incomplete with no tracking number yet; the customer gets the shipping e-mail where the shop sends one), reply (form only: e-mails the submission\'s sender the field message, plain text, as Reply on its screen does) or contact (form only: ties a stored submission to the contact it is from; contact is one contact id with the submission\'s e-mail address, and chosen true says a person picked it where several have it). An order\'s documents are actions too, which take no field and the right to the ERP as well: invoice, edocument (sends the invoice to the e-document provider), waybill (a paper delivery note, address_id where it ships to several), unbill (cancels the invoice of a cancelled order), return_inv (returns what is left of a cancelled or fully refunded order\'s invoice); no e-Delivery Note is sent. label buys the shipping label of one address (address_id where the order ships to several: ask the person which) with the store\'s right alone; the service may charge for it. paid (records the payment the order waits for) and credit (gives what a cancelled order owes as store credit) take no field and the store\'s right alone: the site puts the amount on the card, and each mails the customer by itself. paid with an amount (minor units) below what is open records that part as a receipt on the order\'s issued invoice, and the order goes on waiting: it takes cash_account_id (ask the person which) and what else a payment of erp_invoice takes, and the rights to the ERP and to cash and bank too. refund sends money back through the payment service of an order not cancelled, with the store\'s right alone: amount (minor units) for a part, no field for all that is left, which cancels the order too; it mails the customer by itself. With status cancelled an order also takes restock (the units not sent go back to stock; true when left out) and restock_sent (the sent ones; false when left out). A person applies ship, reply, contact and an order\'s documents, always. fields: an object of field => new value. product: name, title, product_name, full_description, details, meta_description, meta_keywords, keywords, brand, gtin, mpn, google_product_category, price (minor units, as GET /products gives it), enabled, taxable, tax_rate (a number such as 20, or "" to follow the tax zone), vat_exemption_code, shippable, free_shipping, extra_shipping_cost (minor units), weight, length, width, height (numbers), track_stock, backorder, out_of_stock_message, minimum_quantity, maximum_quantity, maximum_quantity_scope (0 one order, 1 earlier orders of the customer too), maximum_quantity_days (earlier orders of that many days; 0 all), reward_points, order_receipt_message, custom_field_1 to custom_field_4, notes, images (the whole list of file names, the main picture first; files already on the site, nothing is fetched from another), image_alts (an object of a picture\'s file name => its alt text, at most 255 characters, only the ones to change; "" takes it off), zone_ids (the whole list of shipping zone ids; an empty list ships nowhere, and a new product without it ships to every zone), and on a product already made options (the whole list of {attribute_id, option_id}, one per attribute), compare_at_price (minor units, the "was" price; 0 takes it off), market_prices (an object of market id => minor units, only the markets to change; null takes one off) and address (the last part of its page\'s address, which no other product or product group has); name is the Product ID / SKU, the shop\'s own code, and product_name the Product Name, which customers see. A product has no short description: asked for one, ask the person which field is meant (short_description is another name of product_name, taken from an application\'s own key and refused from a connection). Name each field to the person by its label, as the answer and a dry run give it. stock: quantity (the new count). order: status (incomplete, complete, exported, cancelled), notes, cancellation_reason (with cancelled only), po_number, custom_field_1, custom_field_2, tracking_numbers (the whole list for an order that ships to one address; the customer is not e-mailed). contact: salutation, first_name, last_name, suffix, nickname, company, title, department, office_location, email, opt_in, phone (mobile), business_phone, business_fax, website, address_1, address_2, city, state, zip, country (the business address), home_address_1, home_address_2, home_city, home_state, home_zip, home_country, home_phone, home_fax, lead_source, tax_number, tax_office, description, member_id, expiration_date (YYYY-MM-DD). erp_account: title, email, phone, address, district, city, state, postcode, country_code (two letters), currency (three letters), tax_number, tax_office, payment_days, credit_limit (minor units), invoice_email, invoice_mail, overdue_notify_days, overdue_notify_customer, status (active, passive), notes. erp_quote (a sales quote, create, or invoice with no fields; never a cart quote): account_id (a list of one current account, active and not a supplier alone), issue_date (YYYY-MM-DD; today when left out), valid_until (YYYY-MM-DD; 30 days after issue_date when left out), currency (three letters; the store\'s when left out), notes, lines (a list of objects as POST /erp/quotes takes them: product_id, description, quantity, unit, unit_price in minor units, discount_rate, tax_rate, tax2_rate, withholding_code, withholding_rate, on_behalf (true: paid on the customer\'s behalf and passed on, without tax); a line with a product_id takes the product\'s name, VAT rate and on_behalf where they are left out, any other line needs description and tax_rate); it needs account_id and lines, is numbered when applied and is written by the quote editor\'s own save. erp_invoice (a sales invoice): create writes a draft with the fields of erp_quote, due_date in place of valid_until; issue (no fields) gives the draft its number, edocument (no fields) sends it to the e-document provider, email mails it to the account\'s own address with subject and message, both optional; a person applies these three, always, and none can be taken back. product_group: name, title, short_description, full_description, meta_description, meta_keywords, keywords, enabled, images (the whole list of file names, the cover first). variant_set (a product group shown as one item with a variant picker, and a product per row filed only in it, as POST /product-groups/variant-sets makes one): name, short_description (the group\'s name when given), full_description, details, title, meta_description, keywords, enabled, parent_id (a list of one group; the top of the catalogue when left out) or parent_name (the category by name, made when the shop has none so called), images (a list of file names), brand, mpn, google_product_category, taxable, tax_rate, shippable, free_shipping, weight, length, width, height, notes, compare_at_price (minor units), axes (optional: a list of {name, options}, the attributes it varies on and their options in the picker\'s order), price (the base, minor units), price_rules (a list of {attribute or attribute_id, mode set, multiply or adjust, options: a list of {option or option_id, amount in whole minor units, or factor, or percent}}, at most one attribute that sets the price), variants (at least two, the whole list: objects of name, the SKU, short_description, gtin, attributes, a list of {attribute, option} by name or {attribute_id, option_id} as GET /product-attributes gives them, one per attribute, price in minor units, left out to be priced by price_rules from price, quantity, the stock, which tracks it, barcode, and compare_at_price and images of its own); it needs name and variants, every SKU unused; an attribute, option or category the shop has not is made with the set and shown on the card as new, one it has is never made twice; the card shows each variant\'s options, price and stock; on a set that is there, action update with id, its product group, takes only variants (the ones to add, one is enough), axes (options to add to an attribute the set varies on), remove (a list of product ids to take out of the set; the products stay) and weight, length, width, height of the variants added, as POST /product-groups/variant-sets/{id} does. channel: summary; id is the channel the changes are proposed in. user: role (manager or user; never for an administrator, never for oneself), email; applied by an administrator only. page: title, meta_description, meta_keywords, search, search_keywords (a list or comma-separated words), sitemap, noindex, comments, comments_open, comments_publish, comments_login. form (a submitted form): complete, answers (an object of field name => new answer, for its text fields; only the ones given change). file: description, folder_id, content (the words of a text file only); a new file is a canvas saved into a folder: canvas (the id of the message that carries it, its picture drawn), folder_id, format (jpeg, png, webp or avif, as the server writes them, or pptx: a presentation, a slide per scene), name (the canvas\'s when left out; the extension is the format\'s) and description. offer: status (enabled, disabled), description, start_date, end_date (YYYY-MM-DD). calendar_event: name, short_description, location, start_time, end_time (YYYY-MM-DD HH:MM), all_day, published; a new one also takes calendar_ids (a list) and needs name, start_time and calendar_ids. task (update only, by whoever may change the task): title, description, status (todo, doing, waiting, done, cancelled), priority (low, normal, high, urgent), start_date, due_date (YYYY-MM-DD). task_note (create only): text, and task_id (a list of one task; proposed on a task, that task when left out); it is written in the name of the assistant or the application that proposed it. note (create only): title, body; a note of the Workspace, kept for the person who applies it. A new product also takes quantity and group_ids (a list), a new ERP account kind (customer, supplier, both) and is_person, a new product group parent_id (a group id; the top of the catalogue when left out) and product_ids. A new product needs name, a new product group name, a new ERP account title, a new contact one of first_name, last_name, company, email. A new product or product group is not on sale / published unless enabled is true. reason: why, in one line in the person\'s language, for whoever presses Apply: no inner id, no minor units.',
    );

    // The parts of a product that product_reach_fields.php reads.
    $param['description'] .= ' A new product takes options, compare_at_price, market_prices and address as well, and one filed into a variant set with group_ids needs one option of each attribute the set varies on. A product, a new one too, also takes barcode (only added, never taken off), content (what one of it contains, an amount and its unit such as 250 g, 0.75 l or 6 piece; "" for none), hs_code, origin_country (2-letter code), preorder_date (the day it ships from; "" ends the pre-order), stock_by_location (an object of stock location id => units), shelf (an object of stock location id => shelf address, or one address), bundle, bundle_items (the whole list of {product_id, quantity}), bundle_pricing (fixed, sum), bundle_discount_bp (100 is 1%), gives_tickets, access_when_paid, proof_required, withdrawal_exempt (why the buyer has no right of withdrawal; "" is that they have it, but for the selection_type donation, which has none unless this is purchase), primary_weight_points, secondary_weight_points, container_required, preparation_time (days), selection_type (checkbox, quantity, donation, autoselect), default_quantity, tax_class (standard, reduced, zero), and the sale settings as PATCH /products/{id}/sale-settings takes them (an id 0 is none): recurring, recurring_schedule_editable_by_customer, start_days, number_of_payments, payment_period, gift_card, gift_card_email_subject, gift_card_email_format, gift_card_email_body, gift_card_email_page_id, required_product_id, commissionable, commission_rate_limit, order_receipt_bcc_email_address, email_page_id, email_bcc, contact_group_id, submit_form, submit_form_custom_form_page_id, submit_form_create, submit_form_create_fields, submit_form_update, submit_form_update_where_field, submit_form_update_where_value, submit_form_update_fields, submit_form_quantity_type, add_comment, add_comment_page_id, add_comment_name, add_comment_message, add_comment_only_for_submit_form_update, product_form, form_name, form_label_column_width, form_quantity_type.';

    $param['description'] .= ' A product also takes on_behalf: true for a fee or duty the store pays for its customer and passes on without earning on it; the product is then set to no tax and stays so while the mark is on.';

    // An ERP account's contact, discount and prices (change_erp_account.php).
    $param['description'] .= ' An erp_account also takes contact_id (a list of the one contact it stands for; needs the contacts:read scope), discount_rate (a percentage from 0 to 100, such as 12.5) and price_account_id (a list of the one account whose prices and discount it uses instead of its own); an empty list unlinks the contact or gives the account its own prices back. A new one may name contact_id in place of title: what is left out is filled from the contact\'s card. A contact has one account, so update that one when there is one. Its action remind (id, no fields) e-mails the account a payment reminder of all its overdue sales invoices, one a day; the site names the invoices and the sums, and a person applies it, always.';

    // An amount named in another currency (change_currency.php).
    $param['description'] .= ' currency (inside bulk too): the code of the currency its amounts are given in when that is not the shop\'s own; the site converts them at its rate and the card says both. Money of a document or a market with a currency of its own is not converted and answers 422.';

    // Several new records of one list, and a change that belongs to one of
    // them (change_new.php).
    $param['description'] .= ' Each create of the list is a new record of its own. new: a name for it within this list (one word, such as a), so that a later change of the list may name it as "new:a" in a field that takes record ids (task_note with task_id "new:a", product_ids ["new:a"]); such a change waits until that record is made, and closes when it is not.';

    // A task whole in one change (task_whole.php).
    $param['description'] .= ' A task takes everything its screen holds in one change. A new one also: checklist (its steps, a list of texts), channel_id. New or changed: assignees, labels and blocked_by (each the whole list of ids; labels also by name, blocked_by also new:<name>), column (a column of its channel\'s board by id or name), due_time (HH:MM on the site\'s clock), estimate_minutes (minutes, or "1.5 h"), fields (its channel\'s own task fields: an object of id or name => value, a choice also by its label), refs (the whole list of records, as {type, id} or tags), department_id (id or name), remind_minutes. On a task that is there, several at once and together with description: checklist_add (texts), item_checked and item_cleared (items by their number, counted from 0, or their words; words two items share and a number that is gone are refused, naming the items; a new description keeps the "- [ ]" lines of the items that stay), cover. A part refused refuses the whole change.';

    // Work given out, or changed, as one card (bulk_work.php).
    $param['description'] .= ' A week\'s plan or a team\'s work is one bulk change, never one change a task: type task or plan_item, bulk {action create, rows: at most ' . (defined('WS_BULK_CREATE_MAX') ? WS_BULK_CREATE_MAX : 200) . ' objects of the fields a new one takes, each with its own title, people and day}. A task that names nobody is the person\'s own; assignees [] leaves it to nobody. Many tasks are changed with bulk {action update, filter: {person (a user id, or none), channel_id, department_id, status (open when left out, closed, all or a status), from and to (due dates), label, column, priority, search}, or scope ids with ids; operation set with field and value or with fields (an object of field => value), values (an object of id => value, or of id => {field: value}), or hand_over with value, the user ids that take the tasks of from (the filter\'s person when left out), whoever else is on them staying}. Plan items take ids or values. A row the person may not give is named on the card with its reason and the rest stay; the card is applied together or row by row, and undone together. Many orders are one card as well: {type: order, action: update, operation: run, value: one or more of invoice, waybill, label, ship with commas between, ids or filter: {status, from, to, paid}, values: {order id: {address_id, parcels, ship_date}}}; a row for each order and step, applied by a person only and not undone. So is a payment reminder to many accounts: {type: erp_account, action: update, operation: run, value: remind, scope: all (each with an overdue sales invoice) or ids}.';

    // An answer in the person's talk corrects a card of an earlier one; an
    // application never sets a card aside.
    if (!$scheduled && !$brief) {
        $param['of']['replaces'] = 'string';
        $param['of']['again'] = 'boolean';
        $param['description'] .= ' replaces: in an answer in the person\'s own talk, the handle of a waiting card of an earlier answer that this corrects (c12, t5); that card is set aside, and the changes that named it close with it. One job is one card: a new record, or the fields of a record, that a waiting card of an earlier answer to the same person holds takes that card\'s place by itself as the answer is stored (the older card closes as Replaced; a bulk card loses only the rows held here and closes with its last), so never write that it still waits or has to be removed, and one record is never sent as a bulk change (422). again: true for a new record the person asked for once more, equal to one that waits: both cards stay.';
    }

    // A flow runs in the name of whoever publishes it, so an application
    // proposes it as a draft card the person opens as a flow of their own
    // (flow_draft.php). A scheduled action is still taken from clients that
    // send one (scheduled_draft.php); its card opens as a flow as well.
    if ($scheduled) {
        $param['of']['data'] = 'object';
        $param['description'] .= ' A flow is proposed as {type: flow, action: draft, data, reason}: data is the flow as POST /workspace/flows takes it (name, nodes, edges, notes, frames, leave, variables, layout; or template, a key of GET /workspace/flow-templates, with answers; and channel_id, its home, else this channel when it is public or private). It is checked as POST /workspace/flows checks it, for the person, and a flow they could not keep refuses the call with 422 naming changes[i]; problems that stop publishing are not refused, the card tells them. Nothing is created: the card opens it as a new draft flow of the person\'s own on the Flows canvas, to build on and publish in their own session. It is never applied. The older {type: scheduled, action: draft, data, reason} is still taken, for clients that send it: data is a scheduled action (name, rules, action, follow, and channel_id), checked as its form checked it, and its card opens it as a new draft flow the same way.';
    }

    if ($brief) {
        $param['description'] = 'reason: why. type: {kinds}. action: update (default), create (no id), delete (no fields), add or remove (product_group: product_ids), invoice, accept, reject, reopen, email (erp_quote: id), ship (order: id; address_id, parcels: {number, carrier}[], ship_date) or bulk. fields: field => new value; money in minor units, dates YYYY-MM-DD. A dry run lists what a kind takes (422). Say labels (see cards). product name: SKU, product_name: name; task_note takes text and task_id ([id]); channel takes summary (id: this channel); task takes checklist (new), checklist_add, item_checked, item_cleared as lists; labels, column, fields by name. bulk (a team\'s week is one): {action update, delete or create (rows: product, task, plan_item, at most ' . (defined('WS_BULK_CREATE_MAX') ? WS_BULK_CREATE_MAX : 200) . '; variant_set: ' . (defined('WS_BULK_SETS_MAX') ? WS_BULK_SETS_MAX : 20) . '), scope (all, group: group_id, search, ids), only_empty, field, operation (set, percent, add: value; generate: instruction; values: id => value; hand_over: from, value), filter (task: person, channel_id, from, to), round (whole)}. new names a create; ids take new:<name>.'
            // The channel route's own description says who applies.
            . ($scheduled ? '' : ' ' . ucfirst($applier) . ' applies each change.');
        // An application proposes: the kinds it may never propose are not named.
        $param['kinds'] = 'ws_api_change_kinds_text';

        if ($scheduled) {
            $param['description'] .= ' A flow is proposed as {type: flow, action: draft, data, reason}: data is the flow as POST /workspace/flows takes it (or template with answers; channel_id), checked alike; the card opens it as a new draft flow of the person\'s own, never applied.';
        }
    }

    // The unit of a product's weight and sizes (change_measures.php).
    $param['description'] .= $brief
        ? ' weight: "300 g"; length, width, height: "30 cm".'
        : ' weight, length, width and height take the figure with its unit, such as "300 g", "0.5 lb", "30 cm" or "12 in"; a bare number is pounds for weight, inches for the sizes.';

    // Where a flow draft's data is read without being named here.
    if (!$scheduled) {
        $param['more_fields'] = true;
    }

    if ($required) {
        $param['required'] = true;
    }

    return $param;
}

/**
 * The chain part of a body that takes changes: several of them that belong
 * together, applied one after another by the person (change_chain_steps.php).
 *
 * @param bool $brief the short description a tool carries
 * @return array the parameter row
 */
function ws_api_chain_param($brief = true)
{
    return array(
        'name'        => 'chain',
        'in'          => 'body',
        'type'        => 'list',
        'more_fields' => true,
        'max_items'   => 8,
        'description' => '2 to 8 changes to one record and what hangs on it, applied in order as one card. step:1, in an id field or as id: the record step 1 makes.'
            . ($brief ? '' : ' ' . ws_api_chain_details()),
    );
}

/**
 * What a chain is, for the details of the routes that take one.
 *
 * @return string
 */
function ws_api_chain_details()
{
    return 'chain: changes that belong together, each an object as in changes, in the order they are applied. All are kept as one card or none is (422 naming chain[i]). The steps are about one record: made on it, naming it in an id field or by its tag in their words, or made on what it names. '
        . 'A step may be proposed while only an earlier step\'s outcome stands in its way (an order restored, then shipped), and step:N names the record an earlier step makes, in a field that takes record ids or as the step\'s own id. '
        . 'Not taken as a step: action bulk, a deletion for good, a kind only a person proposes. The person who asked applies the steps one after another; no leave, tier, flow or application applies one. One chain a call; its steps count among the ' . WS_CHANGES_PER_ANSWER . ' changes.';
}

/**
 * The changes of a body, its chain after them as one entry.
 *
 * @param array $params
 * @return mixed as sent when there is no chain
 */
function ws_api_proposal_sent($params)
{
    $changes = $params['changes'] ?? array();

    return empty($params['chain']) ? $changes : array_merge((array) $changes, array(array('chain' => $params['chain'])));
}

/**
 * The kinds of record an application may propose a change to on this site,
 * for {kinds} of the proposal routes: those ws_proposal_closed_change()
 * refuses are left out. What depends on the person is a 422 of the call.
 *
 * @param array|null $types ws_change_types() when null
 * @return string
 */
function ws_api_change_kinds_text($types = null)
{
    $types = is_array($types) ? $types : ws_change_types();

    // No space after the comma: with every kind it is a tenth of the tool.
    return implode(',', array_filter(array_keys($types), function ($type) use ($types) {
        return ws_proposal_closed_change(array(array('type' => $type)), $types) < 0;
    }));
}

/**
 * The kinds an assistant's answer takes on this site, for {kinds} of
 * Claude's answer route.
 *
 * @return string
 */
function ws_api_change_kinds_answer_text()
{
    return implode(', ', array_keys(ws_change_types()));
}

/**
 * The whole description of the changes parameter, for the details of a
 * route whose tool carries the brief one.
 *
 * @param string $applier   as ws_api_changes_param()
 * @param bool   $scheduled as ws_api_changes_param()
 * @return string
 */
function ws_api_changes_details($applier, $scheduled = false)
{
    $param = ws_api_changes_param($applier, false, $scheduled);

    // The list itself stands once, in the parameter's own description, and a
    // user account is a kind no application proposes.
    return ws_api_chain_details() . ' changes: ' . str_replace(array('{kinds}', ' user: role (manager or user; never for an administrator, never for oneself), email; applied by an administrator only.'), array('one of the kinds the changes parameter names', ''), $param['description']);
}

/**
 * The route rows. One proposal route for every kind of record: a kind added
 * to ws_change_types() later (erp_quote, variant_set, a bulk create) is
 * proposed here too, with no route of its own.
 *
 * @return array
 */
function ws_proposal_api_routes()
{
    $what = 'Nothing is written to a record here: this only proposes, the person applies, and the application never applies or sets aside a change itself (that is done on the card, or from the person\'s own team devices session: POST /workspace/changes/{id}/apply and /dismiss answer 403 to an application key and to every OAuth connection for a change an application proposed). Each change is checked as its card will be: the person must be allowed to change that kind of record and that record, the fields are laid against what the record holds now (the card shows from and to), and a change that alters nothing or cannot be made refuses the call with 422 naming changes[i] and why, so the call can be sent again with that change fixed or left out; nothing is kept from a refused call. The application must also hold the scope the kind of record is read with elsewhere in the API (orders:read for an order, products:read for a product or its stock, customers:read for a contact...), or the answer is 403 insufficient_scope. A record named in a value (the customer of a visit) asks no scope of its own: the answer names it where the application holds the scope that reads such a record, else gives its kind and number. A user account (type user) is read by no API scope, so no application proposes a change to one: 403 forbidden naming changes[i]. Every kind of record the Workspace changes is taken here; kinds added later (sales quotes, product variants, many new records at once) join this same endpoint. At most ' . WS_CHANGES_PER_ANSWER . ' changes in a call and ' . WS_PROPOSALS_PER_HOUR . ' proposals an hour for one person from one application (429 rate_limited; Retry-After and the message say in how many seconds a place frees). The answer\'s url is the panel address where the card stands. Proposed with an application key or through an OAuth connection (agent app:<application id> or oauth:<client id>, as GET /workspace/changes lists them); a team devices session changes the record itself and is refused with 403, as are the applications Claude and Pinegrap AI work through, which propose in their answers. Each change answers with status pending until the person applies it (applied), sets it aside (dismissed), or the record changes first (stale).';

    $checks = 'Checked as its card will be: 422 naming changes[i], nothing kept. Needs the kind\'s read scope (403 insufficient_scope). At most ' . WS_CHANGES_PER_ANSWER . ' changes a call, ' . WS_PROPOSALS_PER_HOUR . ' an hour (429).';

    return array(

        array(
            'id'          => 'workspace.changes.propose',
            'method'      => 'POST',
            'path'        => '/workspace/channels/{id}/changes',
            'scope'       => 'workspace:write',
            'handler'     => 'ws_api_changes_propose',
            'dry_run'     => true,
            'returns'     => 'WorkspaceProposal',
            'status'      => 201,
            'summary'     => 'Propose record changes in a channel',
            'description' => 'Proposes record changes or a flow instead of writing them: the text goes into a channel (or discussion) the owner may post in, mentioning the person the key acts for; each waits on a card for them. An agent key\'s changes within its tier apply at once. ' . $checks,
            'details'     => 'How an AI app or an integration proposes a change to a site record (a product, its stock, an order, a customer, a page, a task...), or a flow, instead of writing it: it writes text into a channel the owner may post in, as the application, with the person the key or the connection acts for mentioned (they are told), and each change waits under it on a card for that person to apply or set aside, with their own rights. An application key registered as an agent of the channel whose tier there covers every change of the call (a channel manager sets it: 2 a reversible change, 3 also an irreversible one) has them applied at once instead, in that person\'s name: the answer gives them as applied, and a member may undo such a change for 7 days while the record still holds it (status undone). ' . $what . ' id may also be a discussion\'s the owner is in. ' . ws_api_changes_details('the person the key or the connection acts for', true),
            'params'      => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
                array('name' => 'text', 'in' => 'body', 'type' => 'string', 'max_length' => 3900, 'required' => true, 'description' => 'What and why. Tags like <#order:1045> are kept.'),
                ws_api_changes_param('the person the key or the connection acts for', false, true, true),
                ws_api_chain_param(),
            ),
        ),

        array(
            'id'          => 'workspace.tasks.changes.propose',
            'method'      => 'POST',
            'path'        => '/workspace/tasks/{id}/changes',
            'scope'       => 'workspace:write',
            'handler'     => 'ws_api_task_changes_propose',
            'dry_run'     => true,
            'returns'     => 'WorkspaceProposal',
            'status'      => 201,
            'summary'     => 'Propose record changes on a task',
            'description' => 'Task twin of POST /workspace/channels/{id}/changes: the text and cards wait in the task\'s drawer for the person the key acts for (told on the bell). A task_note without task_id goes on this task; bulk, a channel summary, a flow or a scheduled action are refused (422). 409 assistant_busy (Retry-After) while an assistant works on it. Needs tasks:read too. ' . $checks,
            'details'     => 'The task twin of POST /workspace/channels/{id}/changes: the text and the cards wait in the task\'s drawer, under the assistants\' runs on it, for the person the key or the connection acts for, who is told on the bell. A task_note with no task_id goes on this task; many records at once (bulk), a channel\'s summary, a flow and a scheduled action (type flow or scheduled, 422 here) are proposed in a channel, not on a task. While an assistant works on the task the answer is 409 assistant_busy (Retry-After): propose when its run has ended, or in a channel. Needs tasks:read as well, to see the task. ' . $what . ' ' . ws_api_changes_details('the person the key or the connection acts for'),
            'params'      => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
                array('name' => 'text', 'in' => 'body', 'type' => 'string', 'max_length' => 3900, 'required' => true, 'description' => 'What is proposed and why. Tags such as <#order:1045> or <@user:12> are kept as tags.'),
                ws_api_changes_param('the person the key or the connection acts for', false, false, true),
                ws_api_chain_param(),
            ),
        ),

    );
}

/**
 * Does an assistant's application propose in a channel with its own key?
 * Only when every assistant it writes for is an app agent of the registry
 * (key agent:<id>, agent_shown.php), so ws_agent_apply_within_tier() can
 * apply what its tier allows. Claude, Pinegrap AI and a model agent answer
 * their requests instead. Pure.
 *
 * @param array[] $assistants ws_assistants()
 * @param int     $app_id     the caller's application
 * @param bool    $is_claude  ws_api_is_claude()
 * @return bool
 */
function ws_api_agent_key_proposes($assistants, $app_id, $is_claude)
{
    if ($is_claude || ((int) $app_id <= 0)) {
        return false;
    }

    $found = false;

    foreach ((array) $assistants as $key => $assistant) {
        if ((int) ($assistant['app_id'] ?? 0) !== (int) $app_id) {
            continue;
        }

        if (strpos((string) ($assistant['key'] ?? $key), 'agent:') !== 0) {
            return false;
        }

        $found = true;
    }

    return $found;
}

/**
 * The agent the caller proposes under, or a 403: only an application key or
 * an OAuth connection proposes. A person on their own device changes the
 * record themselves; an assistant's application proposes in its answer to
 * the request it works on, where the person who asked applies it. An app
 * agent's own key proposes in a channel, where its tier is read.
 *
 * @param bool $in_channel the channel's changes route
 * @return string ws_proposal_agent_key()
 */
function ws_api_proposal_agent($in_channel = false)
{
    if (ws_api_is_assistant() && !($in_channel && ws_api_agent_key_proposes(ws_assistants(), ws_api_app_id(), ws_api_is_claude()))) {
        api_fail(403, 'forbidden', lang('An assistant proposes changes in its answer to the request it works on.'));
    }

    $agent = ws_proposal_caller_key(function_exists('api_current_device') ? api_current_device() : null, ws_api_app_id());

    if ($agent === '') {
        api_fail(403, 'forbidden', lang('Changes are proposed by an application, with its key or through an OAuth connection; signed in on your own device, change the record yourself.'));
    }

    return $agent;
}

/**
 * The kinds of record the changes name, checked before any record is looked
 * up, so a refusal says nothing about the record: a kind no application
 * proposes (ws_proposal_closed_change()), then the read scope of each.
 *
 * @param mixed $changes as sent
 */
function ws_api_proposal_scopes($changes)
{
    $types = ws_change_types();

    foreach (ws_proposal_changes_flat($changes) as $closed => $change) {
        if (ws_proposal_closed_change(array($change), $types) < 0) {
            continue;
        }

        $closed_type = is_array($change) ? (string) ($change['type'] ?? '') : '';

        if ($closed_type === 'own_plan') {
            api_fail(403, 'forbidden', $closed . ': ' . lang('A person\'s own plans are changed only in their own talk with Pinegrap AI.'));
        }

        if ($closed_type === 'memory_record') {
            api_fail(403, 'forbidden', $closed . ': ' . lang('An application writes the memory with the memory\'s own routes.'));
        }

        if (in_array($closed_type, array('own_status', 'own_quiet_hours'), true)) {
            api_fail(403, 'forbidden', $closed . ': ' . lang('Your status and quiet hours are changed only from your own talk with the assistant.'));
        }

        api_fail(403, 'forbidden', $closed . ': ' . (in_array($closed_type, array('setting', 'maintenance_page'), true)
            ? lang('The site\'s settings have no door for an application, so an application cannot propose a change to them.')
            : lang('No API scope reads user accounts, so an application cannot propose a change to one.')));
    }

    foreach (ws_proposal_scopes($changes, $types) as $scope) {
        api_require_scope($scope);
    }
}

/**
 * The 429 for an application that made all the proposals it may for this
 * person in the last hour.
 *
 * @param string $agent
 * @param array  $viewer
 */
function ws_api_proposal_limit($agent, $viewer)
{
    if (ws_proposal_limited($agent, (int) $viewer['id'])) {
        $wait = ws_proposal_retry_after($agent, (int) $viewer['id']);

        ws_api_proposal_limit_fail($wait, ws_proposal_limit_text($wait));
    }
}

/**
 * The 429 of the hourly limit, also when it was reached by calls sent at the
 * same moment or another proposal for the person was being written
 * (ws_proposal_store()). Retry-After is when a place frees, not the whole
 * hour.
 *
 * @param int    $retry_after seconds
 * @param string $message
 */
function ws_api_proposal_limit_fail($retry_after, $message)
{
    api_extra_headers('Retry-After', (string) max(1, (int) $retry_after));
    api_fail(429, 'rate_limited', $message);
}

/**
 * A proposal that could not be written, as the API answers it.
 *
 * @param array $result ws_proposal_store()
 */
function ws_api_proposal_store_failed($result)
{
    if (!empty($result['limited'])) {
        ws_api_proposal_limit_fail((int) ($result['retry_after'] ?? 3600), (string) $result['error']);
    }

    api_fail_validation($result['error'], 'text');
}

/**
 * The rates a proposed sales quote was sent with on lines paid on the
 * customer's behalf, which its card shows without tax. Pure.
 *
 * @param mixed $changes as sent
 * @param array $rows    ws_changes_input() rows, one for each change
 * @return string[]
 */
function ws_api_proposal_dropped_rates($changes, $rows)
{
    $notes = array();
    $changes = ws_proposal_changes_flat($changes);
    $names = array_keys($changes);

    foreach (array_values($rows) as $index => $row) {
        $at = $names[$index] ?? 'changes[' . $index . ']';
        $typed = $changes[$at]['fields']['lines'] ?? null;

        if (!in_array($row['type'], array('erp_quote', 'erp_invoice'), true) || !is_array($typed) || !function_exists('erp_on_behalf_dropped')) {
            continue;
        }

        foreach ($row['fields'] as $field) {
            if ($field['name'] === 'lines') {
                $notes = array_merge($notes, erp_on_behalf_dropped(array_values($typed), $field['to'], 'sales', $at . '.fields.'));
            }
        }
    }

    return $notes;
}

/**
 * The checked changes, or a 422 naming the one that cannot be proposed.
 *
 * @param mixed $changes    as sent
 * @param array $viewer     the person who applies them
 * @param int   $channel_id
 * @param int   $task_id
 * @param string $agent      who proposes (ws_proposal_caller_key())
 * @return array[] ws_changes_input() rows, at least one
 */
function ws_api_proposal_rows($changes, $viewer, $channel_id, $task_id, $agent = '')
{
    // A connection is an assistant: it names a field as it was told it.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_fields.php');
    $misread = ((ws_proposal_agent_parse($agent)['kind'] ?? '') === 'oauth') ? ws_change_fields_misread($changes) : '';

    if ($misread !== '') {
        api_fail_validation($misread, (strpos($misread, 'chain') === 0) ? 'chain' : 'changes');
    }

    $checked = ws_changes_input($changes, (int) $viewer['id'], (int) $channel_id, (int) $task_id, true);

    if (!$checked['ok']) {
        api_fail_validation($checked['error'], (strpos($checked['error'], 'chain') === 0) ? 'chain' : 'changes');
    }

    if (empty($checked['rows'])) {
        api_fail_validation(lang('changes names at least one change.'), 'changes');
    }

    // Told in the answer and in a rehearsal's, so that the application can
    // tell the person.
    $goes_on = ws_off_sale_proposed_text($checked['rows'], $viewer);
    api_answer_warnings(($goes_on !== '') ? array($goes_on) : array());
    api_answer_warnings(ws_api_proposal_dropped_rates($changes, $checked['rows']));

    return $checked['rows'];
}

function ws_api_changes_propose($params)
{
    $viewer = ws_api_viewer();
    $agent = ws_api_proposal_agent(true);
    $channel = ws_api_channel_or_404($viewer, $params['id']);

    if (!ws_can_post_channel($viewer, $channel)) {
        api_fail(403, 'forbidden', lang('You cannot post in that channel.'));
    }

    if (!ws_proposals_ready()) {
        api_fail(503, 'service_unavailable', lang('The database has to be updated first.'));
    }

    ws_api_proposal_scopes(ws_api_proposal_sent($params));

    // The person who applies the cards is told, whatever the text says.
    $text = trim((string) $params['text']);
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/answer_mention.php');
    $text = ws_answer_mentioned($text, (int) $viewer['id']);

    $app_id = ws_api_writer_app_id();

    // The checks ws_message_send() makes, made first so that a dry run meets
    // the same refusals.
    $checked = ws_message_send_check($viewer, $channel, $text, array('app_id' => $app_id));

    if (!$checked['ok']) {
        api_fail_validation($checked['error'], 'text');
    }

    $rows = ws_api_proposal_rows(ws_api_proposal_sent($params), $viewer, $channel['id'], 0, $agent);

    ws_api_proposal_limit($agent, $viewer);

    api_dry_run_stop('proposed', 'workspace_proposal', array(
        'channel_id' => (int) $channel['id'],
        'agent'      => $agent,
        'changes'    => count($rows),
        'cards'      => ws_change_cards_fields_told($rows),
    ));

    $result = ws_proposal_store($viewer, $agent, array('channel' => $channel), $text, $rows, $app_id);

    if (!$result['ok']) {
        ws_api_proposal_store_failed($result);
    }

    ws_api_log(lang(array('string' => '{var:1} change(s) proposed in #{var:2}', 'vars' => array(count($rows), $channel['name']))));

    // An agent the channel allows a tier has the changes within it applied
    // at once (agent_tiers.php); the answer then gives them as applied.
    ws_agent_apply_within_tier($viewer, (int) $result['request_id'], $agent, $channel);

    api_ok(ws_api_proposal_present($viewer, ws_api_proposal_or_404($result['request_id'])), 201);
}

function ws_api_task_changes_propose($params)
{
    $viewer = ws_api_viewer();
    $agent = ws_api_proposal_agent();

    // The route asks workspace:write; seeing the task is the tasks scope's.
    api_require_scope('tasks:read');

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_resources.php');

    $task = ws_api_task_or_404($viewer, $params['id']);

    if (!ws_proposals_ready(true)) {
        api_fail(503, 'service_unavailable', lang('The database has to be updated first.'));
    }

    ws_api_proposal_scopes(ws_api_proposal_sent($params));

    // The checks a note on the task meets (ws_task_note_add()): who may
    // write on it, and the words.
    $checked = ws_task_note_add_check($viewer, $task, (string) $params['text']);

    if (!$checked['ok']) {
        api_fail_validation($checked['error'], 'text');
    }

    $rows = ws_api_proposal_rows(ws_api_proposal_sent($params), $viewer, 0, $task['id'], $agent);

    // A run under way on the task ends after this row would be written, and
    // the bell at its end (task_assistant in notify.php) names the task's
    // newest answered row: it would name the proposal instead of the run.
    // The proposal waits until the run ends, as a second run does
    // (ws_task_delegation_run_check()).
    if (ws_task_delegation_open_run($task['id'])) {
        api_extra_headers('Retry-After', '60');
        api_fail(409, 'assistant_busy', lang('An assistant is working on this task. Propose the changes when its run has ended, or in a channel.'));
    }

    ws_api_proposal_limit($agent, $viewer);

    api_dry_run_stop('proposed', 'workspace_proposal', array(
        'task_id' => (int) $task['id'],
        'agent'   => $agent,
        'changes' => count($rows),
        'cards'   => ws_change_cards_fields_told($rows),
    ));

    $result = ws_proposal_store($viewer, $agent, array('task' => $task), $checked['body'], $rows, ws_api_writer_app_id());

    if (!$result['ok']) {
        ws_api_proposal_store_failed($result);
    }

    ws_api_log(lang(array('string' => '{var:1} change(s) proposed on task {var:2}', 'vars' => array(count($rows), ws_task_number($task['id'])))));

    api_ok(ws_api_proposal_present($viewer, ws_api_proposal_or_404($result['request_id'])), 201);
}

/**
 * A proposal's request row, or a 404.
 *
 * @param int $id
 * @return array
 */
function ws_api_proposal_or_404($id)
{
    $row = db_item("SELECT * FROM ws_ai_requests WHERE id = '" . (int) $id . "' AND " . ws_proposal_where());

    if (!is_array($row)) {
        api_fail_not_found(lang('Proposal'));
    }

    return $row;
}

/**
 * The panel address where a proposal's card stands: the message in its
 * channel or discussion, or the task's drawer. The application gives it to
 * the person, who applies the card there with their own rights.
 *
 * @param int $channel_id 0 for a proposal on a task
 * @param int $message_id
 * @param int $task_id
 * @return string
 */
function ws_api_proposal_url($channel_id, $message_id, $task_id)
{
    $base = ((defined('URL_SCHEME') && defined('HOSTNAME_SETTING')) ? URL_SCHEME . HOSTNAME_SETTING : '')
        . ((defined('PATH') && defined('SOFTWARE_DIRECTORY')) ? PATH . SOFTWARE_DIRECTORY : '') . '/';

    if ($channel_id > 0) {
        return $base . 'workspace.php?channel=' . $channel_id . (($message_id > 0) ? '&message=' . $message_id : '');
    }

    return $base . 'workspace_tasks.php' . (($task_id > 0) ? '?task=' . $task_id : '');
}

/**
 * A proposal as the API shows it: where it was made, who proposed it, who
 * applies it, and its changes as GET /workspace/changes lists them, in the
 * order they were sent.
 *
 * @param array $viewer
 * @param array $row ws_ai_requests
 * @return array
 */
function ws_api_proposal_present($viewer, $row)
{
    $task_id = ((int) $row['channel_id'] === 0) ? (int) ($row['task_id'] ?? 0) : 0;

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_resources.php');

    $changes = array_reverse(ws_api_changes_rows(array("c.request_id = '" . (int) $row['id'] . "'"), WS_CHANGES_PER_ANSWER));

    return array(
        'request_id'   => (int) $row['id'],
        'agent'        => (string) $row['agent'],
        'proposed_by'  => ws_proposal_name((string) $row['agent']),
        'channel_id'   => ((int) $row['channel_id'] > 0) ? (int) $row['channel_id'] : null,
        'task_id'      => ($task_id > 0) ? $task_id : null,
        'message_id'   => ((int) $row['reply_message_id'] > 0) ? (int) $row['reply_message_id'] : null,
        'requested_by' => ws_api_person_ref($row['requested_by']),
        'changes'      => ws_api_changes_present($viewer, $changes),
        'url'          => ws_api_proposal_url((int) $row['channel_id'], (int) $row['reply_message_id'], $task_id),
        'created_at'   => api_time($row['created_at']),
    );
}

// What ws_api_proposal_present() returns.
function ws_api_proposal_schema()
{
    return array(
        'request_id'   => 'integer',
        'agent'        => 'string',
        'proposed_by'  => 'string',
        'channel_id'   => 'integer?',
        'task_id'      => 'integer?',
        'message_id'   => 'integer?',
        'requested_by' => 'WorkspacePerson?',
        'changes'      => 'WorkspaceChange[]',
        'url'          => 'string',
        'created_at'   => 'datetime?',
        // api_answer_warnings(), noted by ws_api_proposal_rows().
        'warnings'     => 'string[]',
    );
}

---
name: only-required-fields-hunt
description: Bug hunt of records saved with only their required fields (#18528): names shown for a product with only its SKU, an offer without a message, an order without a name; what was left
module: widgets_catalog
---

## What does a product with only its Product ID / SKU show as its name?
- Its SKU. `edit_product.php` insists on `products.name` only, so `short_description`, the name the store shows, can be empty. `pg_product_store_name($short_description, $name)` gives the name to show: catalog, classic product page, site search results, cart, order lines, wishlist, order form, page title, gallery alternative text, analytics purchase event, personal data export.
- On the classic product page (`get_catalog_detail.php`) the option script gets the products' own `short_description`: a picked variant without one keeps the group's name as the heading.
- Where both stand side by side ("SKU - Product name") use `pg_product_pair_name($name, $short_description)`; it leaves the dash out when one is missing. Symptom fixed: "ONLYNAME - " in the checkout's refusal, Edit Featured & New Items and the New cart quote product box.

## What names an offer, an order or a person without a name?
- An offer without a message: its code, `pg_offer_public_label()`, now also in the cart's claim box, the order preview and the "is valid, but" notice.
- An order in the Delivery Notes order list: billing company, billing name, contact company, contact name, e-mail address, else the number alone (`erp_order_picker_label()` in `includes/erp/order_flow.php`, which the ERP bootstrap does not load: the screen requires it).
- An order or form in a flow's e-mail (`{{customer}}`): the e-mail address (`ws_events_person_name()`).
- A volunteer without a first name: "Hello," (`pg_volunteer_greeting()`) in every volunteer e-mail; in a programme's own text `pg_volunteer_message()` drops the space before `{name}` too.
- A contact without an e-mail address has no Send Email link.

## What read clean?
- Seen: guest list and detail pages of blog, event, gallery, team, library and product templates with bare records; panel lists and edit screens; View Orders, View Order, the printed order and order reports of an order without a billing name.
- By code: ERP e-mails (an account's title is required), booking calendar files, product feeds, privacy and support e-mails, returns, reorder, marketplace settings.

## What was left?
- Files held by other PRs, as `bug` issues: #18530 Order View widget, #18534 product pickers, sold out notices and plain text receipt, #18535 New Invoice order list, #18536 template rows with a label and no value.
- Not looked at: the receipt e-mail in a mail reader, a booking of a service without a person.

---
name: cart-quote-screen-layout
description: The new cart quote screen (add_cart_quote.php) on the product_builder pattern: which card holds what, the Summary that follows the boxes, the boxes' searches, a contact found by its linked ERP account
---

## How is the screen laid out?
- The product_builder pattern (`edit-screen-wide-layout.md`, B11): the form column holds a Customer card (the contact box) and a Products and quantities card (a caption row "Product" / "Quantity", then 10 product boxes, each with its quantity beside it at every width, #15070); the sticky status column holds Validity (Valid until, a `data-pg-date` field) and a Summary; Cancel and "Save and make the link" sit in the sticky save bar.
- There is no edit screen: a quote is changed only by Cancel or New link on `view_cart_quotes.php`, so the markup stays in the screen, not in `includes/forms/`.

## What does the Summary show?
- The chosen customer (or "Not chosen"), how many product boxes hold a product, their total quantity and the last day (or "No end"). PHP draws it from the liveform values, so it is right after a refusal; a script on the form (`jQuery(form).on('change input')`, which also hears a pick of the date picker and of a combobox) keeps it up to date. `add_cart_quote_summary_row()` draws one row.

## Where do the boxes search?
- Both are `data-pg-combobox` with the screen's own JSON search: `?request=contacts` (name, company, e-mail, phone however it is written) and `?request=products` (enabled, no donations), 20 hits, 403 without the e-commerce right.

## Is a firm found there by the title of an account linked to a contact?
- Yes, with accounting on: by what Create Order finds it by, the title, e-mail address or phone of an active customer account and the tax number of the contact or of any linked account (`local_sale_account_or_sql()`, `commerce/counter-sale-who-owes.md`), inside the rule of the contact groups (`pg_cart_quote_contact_scope_sql()`). Before, only the contact's own card was asked, so a contact with no company was not found by the firm's name.
- One row for one contact, ending with "Ledger account: <title>" (`local_sale_contact_account_text()`, shared with Create Order), left out when the title is the contact's name or company. With several accounts the lowest id is named, the one Create Order bills to.
- The chosen contact keeps that text in the box and the Summary when the screen is drawn again. An account with no contact is not offered: a quote is made for a contact.

Related: docs/memory/commerce/cart-quotes.md

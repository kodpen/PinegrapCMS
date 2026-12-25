---
name: product-sale-settings-for-both
description: A product's sale settings (recurring payment, gift card, product form, Submit Form, order e-mails, contact group, required product, commission) for the Site API, Claude and Pinegrap AI
module: product_parts
---

## Which sale settings of a product can the API and the assistants write?
- 35 settings: the recurring payment and its schedule, Email Gift Card with its e-mail, the product form's settings, Submit Form with its field values, Add Comment, the two BCC addresses, the page sent after the order, the contact group, the required product, the commission switch with its rate limit.
- `GET` and `PATCH /products/{id}/sale-settings` (Claude over MCP too), not `products_create` / `products_update`, whose tools are at their 4,096 bytes: a new product is created first, then this route is called.
- The `product` kind of `ws_change_types()` takes all of them, for a new product and the bulk rows too.

## Who checks them?
- One reader for card and route: `api_product_sale_read()` in `includes/api/product_sale_settings.php`; the card's side is `ws_ps_*` in `includes/workspace/product_sale_fields.php`. It refuses what Edit Product refuses, and what the shop's settings hide (gift cards off, no affiliate program).
- A value the product already has always passes, so what GET gave can be sent back whole.
- The API also refuses a recurring payment and a gift card on a product that is part of a bundle; Edit Product still saves both.

## How are the values given and shown?
- An id 0 is none, since null means refused in `ws_change_value()`. A label column width of 0 is stored as '' : the site draws a stored '0' as a column of no width.
- The card shows names (form, contact group, required product), and "(empty)" for a rate or a number of payments without a limit, as the screen leaves them blank. The old contact group is named only to a reader who reaches it.
- `commission_rate_limit` is a percentage, not an amount.

## Which ones wait for a person?
- Tier 3: the recurring payment's settings, the gift card switch, the required product, the contact group, the commission switch and rate, and the rest of the kind's `tier3` list. The others go back with Undo.

## Which ones are left out, and why?
- `grant_private_access`, `private_folder`, `private_days`, `membership_renewal` and `send_to_page`: they give access to what others may not see, or belong to it.
- `access_when_paid` ("Open when the order is paid") is written: by `/products`, and by a proposal, where it waits for a person. It gives no access, it only says when the access opens.
- `code`, the image code block: raw code.
- The fields for a PayPal Payments Pro profile that is disabled, and the Sage group: they belong to one gateway.
- `ws_ps_left_out()` lists the columns; the test reads this file for each of them.

Related: docs/memory/workspace/product-change-all-fields.md, docs/memory/api/api-product-fields.md

---
name: product-sale-settings-for-both
description: A product's sale settings (recurring payment, gift card, product form, Submit Form, order e-mails, contact group, required product, commission) for the Site API, Claude and Pinegrap AI
---

## Which sale settings of a product can the API and the assistants write?
- The recurring payment and its schedule, Email Gift Card with its e-mail, the product form's settings, Submit Form with its field values, the two BCC addresses, the page sent after the order, the customer's start page, the contact group, the required product, and the commission switch with its rate limit.
- `POST` and `PATCH /products` (Claude over MCP too) and the `product` kind of `ws_change_types()` take them; card and route ask one reader, which refuses what Edit Product refuses.

## Which ones are left out, and why?
- Private access and the membership days: they give access to what others may not see. The image code block: raw code.
- "Open when the order is paid" (`products.access_when_paid`) belongs to private access and is not taken here.

Related: docs/memory/workspace/product-change-all-fields.md, docs/memory/api/api-product-fields.md

---
name: order-receipt-empty-subject
description: An order receipt's e-mail subject left empty: what the row keeps, which words the customer gets and in which language, how a built-in text stored earlier is read
module: order_completion, widgets_cart
---

## What does the row keep when the shop wrote no subject?
- `''` in `order_receipt_email_subject`. Drawing a page with the Express Order widget copies the widget's subject as it is and writes no built-in text.
- Before, every view wrote `lang('Order Receipt #')` in the visitor's language into the row, so a customer's receipt could carry the language of the last visitor (#19778).

## Which subject does the customer get?
- The built-in one, worded where the mail is built, in the order's language.
- A stored subject that is the built-in text in any of the software's languages is read as empty; no migration step cleans such rows. A subject the shop typed stays exactly as it is and goes through the site translation.

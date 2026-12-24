---
name: order-receipt-empty-subject
description: An order receipt's e-mail subject left empty: what the row keeps, which words the customer gets and in which language, how a built-in text stored earlier is read (#19778)
module: order_completion, widgets_cart
---

## What does the row keep when the shop wrote no subject?
- `''` in `order_receipt_email_subject`. Drawing a page with the Express Order widget copies the widget's subject as it is (`pg_eo_receipt_settings()`) and writes no built-in text. The Order Preview widget has no subject setting and never wrote one.
- Before #19889 every view wrote `lang('Order Receipt #')` in the visitor's language into the row, so a customer's receipt could carry the language of the last visitor. An Order Preview page's empty subject sent the order number alone.

## Which subject does the customer get?
- `pg_order_receipt_subject()` (`order_completion.php`) answers where the mail is built: the site's translation of the subject, else the shop's own text, else the built-in one in the order's language. On a page in the site's own language that is the site's source language, never the panel's.
- Every receipt goes through `pg_order_complete_receipt()`: the checkout, a payment service's message, a subscription renewal, a form fee. A new reader of the column asks the same function.
- The site translation is offered the built-in subject in the site's source language (`pg_tr_receipt_segments()`), so a site language the software has no texts for can have it translated.

## What about a built-in text that is already stored?
- A stored subject equal to the built-in text in any of the software's languages (`pg_lang_wordings()`) is read as empty. No migration step cleans such rows; a row of the widget is emptied by the next view.
- Any other subject is the shop's own and is kept to the letter, the space before the order number too. That holds for the design template's `Gift Receipt #` and for the text a new classic page's form proposes, where it differs from the built-in one.

## Which other text does a page view still store in the visitor's language?
- The cart and special offer labels of `express_order_pages`, once, when the row is added (`pg_express_order_page_row_add()`, #19900): an empty label means "none" on a classic page, so the same change does not fit there.

Tests: `tests/order_receipt_subject_test.php`. Related: [[checkout-page-settings-row]], docs/memory/core/translation-plain-text-mails.md

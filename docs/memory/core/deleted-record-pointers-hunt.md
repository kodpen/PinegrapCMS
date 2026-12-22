---
name: deleted-record-pointers-hunt
description: Bug hunt of records that point to one deleted or in the Recycle Bin (2026-12-22): start page, next pages, blank e-mails fixed; what read clean, what was left as issues
module: checkout_next_page, order_completion
---

## What was fixed?
- A start page (`user.user_home`) in the bin sent its user to a 410 at every sign-in. `pg_live_page_name($page_id)` is '' for none, deleted or binned; sign-in, set password, reset and new account e-mails, My Account and Folder View use it.
- Next pages in the bin (product page, order form, event reservation, e-mail a friend, affiliate sign-up, retrieve and reorder). After an add to cart a missing one goes to the cart, else the express order page (`pg_cart_next_page_path()`); none set stays the home page.
- `get_page_content()` of a deleted page is an empty string, so its e-mail went out blank. `pg_order_mail_page_exists()` logs it: the order receipt falls back to the plain-text receipt, a gift card to plain text with its code (`pg_order_gift_card_email_line()`), the product, reward and recurring payment e-mails are not sent. A page in the bin still draws and is still sent.

## What read clean?
- Zones, countries, states, tax zones, currencies, markets, shipping methods, attributes, calendars and contact groups: the delete takes the links along or refuses, and an empty list there gives nothing, never everything.
- Offers: a deleted shipping method, product group or gift product gives no discount.
- Form list view filters, Data table filters, flow conditions on a deleted column or field fail closed. Menu items skip a gone page. The catalog page answers 404 for a deleted group.
- Folder selects of Site Settings and Edit Field keep and mark a gone folder. A till with movements is refused; the walk-in account is read only while it exists. Experiments draw the live page when a draft is gone.
- The membership warning job and campaign profiles skip a deleted page and say so.

## What was left?
- An offer whose required products were all deleted is given to every cart: the delete empties `offer_rules_products_xref`, and `validate_offer()` reads an empty list as "no product required"; Edit Offer then saves it without the condition (issue #17969, tested patch in it; both files were held).
- An upload folder in the Recycle Bin still takes files, which the purge deletes: `pg_default_upload_folder()` (chat, product pictures, API) and a form's upload field (issue #17970).
- The next page of the cart, the order and the up-sell button (issue #17971).
- A PayPal recurring profile whose product was deleted: its access and membership rules went with the product, so nothing is taken back when it ends (read in the code).
- A booking deposit or form fee whose product was deleted is charged on an order line without a name (read in the code).
- The user menu's My Start Page still links to a page in the bin (`output.php`, held).

## What was not tried?
- E-mail designs, ERP accounts beyond the refusal, Workspace projects and labels, saved list views, Site API lists: read or searched only in part. Restores were checked in the code: nothing above rewrites a stored id, so each works again.

Tests: `tests/live_page_name_test.php`, `order_receipt_page_deleted_test.php`, `gift_card_email_page_deleted_test.php`, `mail_page_deleted_test.php`.

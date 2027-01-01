---
name: contact-delete-refusals
description: A contact a user account or an ERP account holds, or whose finished order has no invoice yet, is not deleted: contact screens, Workspace, API, erasure, retention rule (#5267, #22804)
module: contacts
---

## Which contacts are not deleted?
- One a `user` row holds (`user.user_contact`: the account's own contact) and one an `erp_accounts` row is linked to (`contact_id`, behind `pg_schema_has('erp_accounts')`). Deleting either leaves the holder pointing at nothing: the sign-in SMS code, the membership views and the ERP chain (`user_contact → contacts.id → erp_accounts.contact_id`) break. Same rule as the merge, which always keeps a contact a user holds (`contact-holders.md`, `survivor`).
- One with a finished order that waits for its invoice, while accounting is on (#22804). Without the contact nobody can invoice the order (`erp_order_has_buyer_sql()`), and it left "Orders without an Invoice" without a word.
- Architect (2026-12-28): the deletion is refused while a finished order of the contact has no invoice; the sentence names the order and says what frees it. Every door that deletes or erases a contact asks.
- Architect decision (#5267, option A): refuse, never delete with a warning; the account is deleted (or the contact merged into another) first.

## Where is the rule?
- `pg_contact_delete_refusals(array $ids)` in `includes/fn/contacts.php` (pure part `pg_contact_delete_refusal_list()`): contact id => `reason` (`account`, else `erp`, else `order`) and `holder` (username or ERP title; an order has `orders` and `count` instead).
- The orders come from `pg_contact_orders_to_invoice(array $ids)`: one grouped query with the list's own `erp_order_to_invoice_sql('waiting')` (`erp/erp-books-start-date.md`), so an order before the books start, marked outside, sent again, cancelled or invoiced holds nobody; none while accounting is off. 10,000 ids took 65 ms on a sandbox. Ask it once for a whole selection, never per contact.
- An order holds its contact also when it names an ERP account itself.
- An order that becomes a sale after the deletion: `order-contact-gone.md`.

## Who reads the order's number?
- Who may see orders: `pg_contact_orders_may_name($user)` in the panel, the scope `orders:read` in the API, the asker of a Workspace proposal. `pg_contact_delete_refusal_text()` and `pg_contact_delete_refused_notice()` name no order unless told so; the first three (ten in the notice) are named, the rest counted.

## Which doors ask?
- `edit_contact.php`: an error screen (409). `edit_contacts.php` (Modify Contacts › delete) and `view_contacts.php` (Delete All Contacts): the refused are skipped, a warning counts them, the rest are deleted.
- A Workspace change, when proposed and when written (`workspace/workspace-shared-rules-on-write.md`).
- `api_customers_delete()`: 409 `customer_has_account`, `customer_has_erp_account`, `customer_has_order_to_invoice`.
- `pg_privacy_erase()`: status `invoice`, orders only, before anything is written or mailed; Erase Personal Data and the request's Answer tab say what to do first. An erasure that has begun is finished.
- The retention rule for passive contacts skips the person (`invoice`), the one for orders the order (#24197; before, it could never be invoiced). Submitted Forms, Delete Selected counts it under "an order".
- A merge is not refused: the orders move to the contact that stays.

## Tests?
- `tests/contact_delete_refusals_test.php`: the pure list, the sentences, and that each door asks before its DELETE.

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
- `pg_contact_delete_refusals(array $ids)` in `includes/fn/contacts.php` (pure part `pg_contact_delete_refusal_list($ids, $user_rows, $erp_rows)`): contact id => `reason` (`account` first, else `erp`) and `holder` (username or ERP title). `pg_contact_delete_refusal_text()` gives the sentence, `pg_contact_delete_refused_notice()` the bulk notice.
- `edit_contact.php`: a refused Delete is an error screen (409) naming the account. `edit_contacts.php` (Modify Contacts › delete) and `view_contacts.php` (mass delete of the view): refused contacts are skipped (left out of the Audit Trail too) and a warning counts them and names up to ten holders; the rest are deleted.
- A Workspace change asks it when proposed and when written (`workspace/workspace-shared-rules-on-write.md`).
- `api_customers_delete()` asks the same function: 409 `customer_has_account`, else `customer_has_erp_account`.

## Tests?
- `tests/contact_delete_refusals_test.php`: the pure list and that the three screens and the API ask it before their DELETE.

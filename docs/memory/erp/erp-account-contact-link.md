---
name: erp-account-contact-link
description: ERP account to contact/user link: contact_id is the truth, mirror column, link function, account form card, prefilled add screen, an account opened from an order, bulk opening.
---

## Which side is the truth of the account-contact link? (no schema change)
- `erp_accounts.contact_id` is the truth; `contacts.erp_account_id` is a mirror. Read from the account side (`erp_connected_records()`); write both sides together with `erp_account_link_contact()`.
- One contact → one account; a contact linked to another account is rejected; the old contact's mirror is cleared.
- User chain: `user.user_contact → contacts.id → erp_accounts.contact_id`. `edit_user.php` has no ERP button; it is reached from the contact screen.
- `erp_account_save()` writes `contact_id` only when the key exists: see erp-account-save-partial-writes.

## How does the account form handle the link?
- `erp_account_form_cards($liveform, $with_opening, $currency_locked, $connected)`: the fourth parameter is `erp_connected_records()` for the "Connected records" card (`erp_account_form_contact_card()`); the fifth is the account row (for the e-invoice state line).
- Search `get_erp_contacts.php?q=` (details of a contact the viewer may open, else its name: `ui/erp-contact-search-rights.md`); `data-erp-own-account` in the result greys out contacts linked to another account.
- In `edit_erp_account.php` the link is attempted BEFORE saving; a rejection stays on the `contact_id` field and nothing is written.
- A picked contact deleted while the form was open is refused and the form goes back to the stored contact, or to none (`erp_account_form_let_gone_contact_go()`, both screens). Its number used to stay in the hidden field under "No contact is linked to this account." with no Unlink, and every later save was refused.
- `add_erp_account.php?contact_id=N` opens pre-filled via `erp_account_data_from_contact()` (the name alone when the viewer may not open the contact, the rest filled on save: `ui/erp-contact-search-rights.md`; the bridge `erp_account_for_contact()` uses the same read); with `&order_id=M` (an order of that contact) the billing block fills the gaps too, as the order's invoice would; if the contact already has an account it redirects there.

## How is an account opened from an order?
- A sale staff make to a contact without an account may go to the account of its tax number: [[erp-firm-second-person]].
- Pass the order: `erp_account_for_contact($contact_id, $created_by, $order)`. An account the contact already has is returned untouched: a later number on the card is not copied; the order's automatic invoice is held instead (erp-order-tax-number-difference.md).
- A new one starts from the card (`erp_account_data_from_contact()`); `erp_account_data_with_order()` fills only what the card leaves empty from the order's billing block: the name only when the card would give "#<contact id>", the address as a whole (street, city/district/state via `erp_address_from_checkout()`, postcode, country), e-mail, phone. A customer who did not update the card at checkout still gets a named, addressed account.
- `erp_account_data_for_contact($contact_id, $order)` is those two reads, unsaved; the order card holds a first order to the provider's fields with it (erp-order-documents-flow.md).
- A Turkish VKN registered at GİB then replaces the name (erp-taxpayer-lookup.md).

## How are accounts opened in bulk?
- `erp_accounts.php` `erp_action=sync_contacts` → `erp_accounts_sync_contacts()` (confirmed POST): contacts with N orders but no account.
- The candidate query uses `INNER JOIN contacts`: `orders.contact_id` can point at a deleted contact; if the count and the number opened disagree, that is the reason. `skipped` = exists but nameless card; `long_address` = the names whose address is too long (erp-account-whole-address.md).

## What if the linked contact was deleted?
- Deleting a contact leaves `erp_accounts.contact_id` behind. `erp_accounts.php` asks once per page (`SELECT id FROM contacts WHERE id IN (…)`) and treats a gone contact as none: the "—" mark, sorted as unlinked, no link to edit_contact.php's "Record not found.". The card and the drawer get null from `erp_connected_records()`.

Related: docs/memory/erp/erp-account-contact-address.md, erp-account-save-partial-writes.md

---
name: personal-data-erasure
description: privacy_erase.php (#1706): erasing one person after a dry run; what is deleted, what stays with personal fields replaced, the checks, the audit line
---

## What is it?
- `privacy_erase.php` (manager+, Contacts menu, contact screen): one person erased, found like the export (`pg_privacy_export_find()`): dry run, then a tick. Engine `pg_privacy_erase()` (`privacy_erase_state.php`).

## Where is the field list?
- `pg_privacy_erase_tables()`, one entry per table (`table` names it when the key differs) in run order: `find` (column => scope list, OR), `action` (`delete` | `anonymise`), `fields`. `{name}` becomes `lang('Deleted customer')`, `{token}` the person token of its address; an empty comment name shows as "Anonymous".
- What the person is found by runs last (the `last` mark), `privacy-erasure-can-be-finished.md`.

## Whose records are taken (`pg_privacy_erase_scope()`)?
- Orders by contact or billing address, by account only when not a counter sale (`type = 'local'` keeps the cashier in `user_id`).
- ERP accounts with `is_person = 1`: the contacts', those of the person's orders, those naming the contact or address; never `ERP_WALKIN_ACCOUNT_ID`. Company accounts stay with their invoices.
- Form submissions by contact, or sent from the site by their account (`submission-sent-over-ipv6.md`). One with only the address: the tick ([[personal-data-request-one-person]]). Another record's field with the address loses that value (`form_data_cells`).
- SMS by the person's own numbers (contacts, billing), not address book or shipments.
- Data table cells naming the person: `pg_privacy_wtable_rows()`; exported as `workspace` `table_row`, emptied on erasure (`ws_wtable_cells`), row kept (`workspace/workflow-tables.md`).

## What stays, what goes?
- Kept, personal fields replaced: bookings (`commerce/booking-retention.md`), orders (notes, legal_acceptance NULL), ship_tos (district too), order_documents (IP, agent), order_returns, gift_cards (names, message), ERP accounts, their invoices (issued too), quotes, waybills, comments, consent_log (id-only: token first), ws_approval_guests, cart_quotes, audit_log. Reasons: `workflow/decisions-made-product.md`.
- A submission others answered on a public page stays, its texts replaced: `erased-member-topic-stays.md`.
- An automatic e-mail's text goes.
- Deleted: a typed Fediverse address's comments (`api/api-fediverse.md`), uploads (row, disk), form_data, form_signatures, form_old_address, forms, `record_revisions`, watchers, wishlist, stock_notify, campaign recipients, mail and SMS queue, `mail_bounces`, site chats, address_book, push, passkeys, identities, two-step, auth_tokens (API devices too), opt_in, group memberships, contacts, user (as `pg_user_delete()`), pictures.
- Import files: `record-import-erasure.md`.
- Flow runs: cancelled, emptied (`contact-holders-flow-runs.md`).
- Subscriptions end, card forgotten: `data/personal-data-hunt.md`. Repeating invoices stop.

## Who may erase whom?
- The export's rule (`pg_privacy_export_allowed()`), also applied to users whose `user_email` is one of the person's addresses; checked, not erased. Nobody erases themselves (status `self`).
- An open request holds it (`request`: `privacy-request-holds-erasure.md`), and an order without invoice (`invoice`: `contact-delete-refusals.md`).

## What does the audit trail keep?
- One line: `pg_audit('erase', 'person', 0, [], after, '')`, `after` = token (more: `others`), ids, counts, no address or name.
- Refusals kept: `staff-answer-consent-rows.md`.
- Earlier lines of the person (user, order, return by id; export by address; contact: `core/audit-trail-contacts.md`): `pg_privacy_erase_audit_row()` replaces the field list's columns in before/after and clears a user's or export's label. Actor, time, action stay

## Not reached?
- Paraşüt's copies, customer channels, `visitors`; Data tables others open (`account-own-workspace-rows.md`).
- Copied texts: `privacy-copied-texts.md`.

Related: [[erasure-open-books]], [[personal-data-export]], [[consent-log-and-audit-trail]], [[audit-trail-writers]]

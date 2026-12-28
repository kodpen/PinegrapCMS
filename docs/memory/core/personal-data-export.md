---
name: personal-data-export
description: privacy_export.php (PR #938): one person's data as JSON and a PDF summary, how the person is found, what each section reads and masks, the role rule, the audit line
module: privacy_export
---

## What is it?
- `privacy_export.php` (manager+, Contacts menu, "Export personal data" on the contact screen): all the site keeps about one person for a KVKK/GDPR request. JSON file = the full record; PDF summary (dompdf, as `erp_invoice_pdf()`) = the version sent to the person. Helpers: `includes/fn/privacy_export.php`; tests `tests/privacy_export_test.php`.
- The address is POSTed (with the CSRF token), never in the URL; the contact and user links pass only ids (`?contact_id=`, `?user_id=`). Refused without `audit_log` (`pg_audit_ready()`).

## How is the person found?
- `pg_privacy_export_find()`: users by id, address or `user_contact`; contacts by id or address (also the users' contacts); then the users of those contacts. One step only. Never another person's records: [[personal-data-request-one-person]]. All addresses found are used for orders, forms, gift cards, watchers, mail and chat; `pg_privacy_export_merge()` is the pure part.

## What do the sections read?
- `pg_privacy_export_sections()` pins the section keys and their order (the file's format, tested). Every section is written, empty ones too; each holds at most 5000 rows (`truncated` when cut); one read in parts is cut by `pg_privacy_export_join()` (#4589).
- Orders include carts; a line saved for later is an `order_items` row of the cart (`saved_for_later`), not the wishlist. A product form's answers sit in the order row as `form_answers`; a submission's fields as `fields`. The erasure's list; one of others gives the field with the address ([[personal-data-request-one-person]]).
- Comments also by a Fediverse address; its follows and likes in `fediverse` (`api/api-fediverse.md`).
- Favourites (`wishlist`, after `watchers`): the account's `wishlist_items` with SKU and name; a visitor's list (a cookie hash) only once joined to the account (`commerce/wishlist.md`).
- Back-in-stock requests (`stock_notify`, after `wishlist`): by account or address, with SKU and name.
- Bookings (`bookings`): `commerce/booking-retention.md`.
- Tickets (`event_tickets`), no code, `commerce/event-tickets-api.md`.
- Subscriptions, no `card_ref`: `data/personal-data-hunt.md`.
- Bounces (`mail_bounces`, after `mail`): by the person's addresses.
- SMS and WhatsApp: `personal-data-export-messages.md`.
- Passkeys (`passkeys`, after `identities`, PR #1384): name, aaguid, transports, backup flags, dates; never the credential (tested).
- Privacy requests (`privacy_requests`, last): `personal-data-export-privacy-requests.md`.
- A person's own assistant memory: `person-assistant-memory-privacy.md`.
- ERP documents by reference (number, date, totals, status), with the receipts, payments and cheques of the person's accounts and `held_deposit` (1: a deposit held for them); no description (#22951).
- References only: Workspace customer channels, customer visits (no note). Not read, by the owner's decision (#2434): site log, `audit_log`, `visitors`; nor Workspace guest rooms (a guest has only a name).

## What is masked?
- Every row is cleaned by `pg_privacy_export_clean()` when the pack is built (and by its collector): secret names by `pg_audit_secret_key()` (`***`, empty stays empty), plus per section: push endpoint/keys masked, signature strokes and timestamp token dropped, `claim_token` and `person_token` dropped, mail `properties` not read. Gift card codes keep their last four (`pg_privacy_export_code_hint()`). `ip_address` stored as INET_ATON becomes the address.

## Who may export whom?
- The sessions screen's rule, checked over the person's accounts and those holding their addresses: `personal-data-export-role.md`.

## What does the audit trail keep?
- Each download: `pg_audit('export', 'person', 0, [], after, label)`; label = first address, after = format, `person` (the person token, not masked), user and contact ids, Fediverse `actors`, counts of non-empty sections. The preview writes nothing.

Related: [[consent-log-and-audit-trail]], [[audit-trail-writers]], [[dompdf-embedding]], [[personal-data-export-privacy-requests]]

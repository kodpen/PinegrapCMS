---
name: personal-data-export-messages
description: The personal data export's text and WhatsApp sections (sms, whatsapp, whatsapp_received): found by the person's own numbers and contacts, what each reads, the payload left out
module: privacy_export
---

## Which numbers find a person's messages?
- The person's own mobile numbers: their contacts' and their orders' billing number, in `pg_sms_number()` form, as the erasure takes them (`pg_privacy_erase_scope()` in `includes/fn/privacy.php`).
- Never an address book's or a shipment's number: it may be a gift recipient's, and the messages sent to it are that person's. Until the bug hunt of 2026-12-05 the export read both and handed over a recipient's shipping texts.
- The feedback and queue sections take the same numbers.

## What do the WhatsApp sections hold?
- `whatsapp` ("WhatsApp messages", after `sms`): `whatsapp_outbox` rows by number (`recipient`) or contact: id, times, status, attempts, kind, recipient, reference, contact_id, template name, language and category, delivery, delivered and read times.
- The `payload` is not read: it can carry an offer's key code (`key_code_id`); the template's name says what was sent.
- `whatsapp_received` ("WhatsApp messages received"): `whatsapp_inbox` rows by `from_number` or contact: id, received_at, from_number, profile_name, contact_id, type, body, media_mime. One of a mailbox the maker cannot open comes without name and text (`personal-data-export-support-requests.md`).
- Both follow the erasure's finds for the same tables. Test: `tests/privacy_export_test.php` (`test_privacy_export_whatsapp_messages`, `test_privacy_export_messages_by_own_numbers`).

## Why were they added?
- Bug hunt of 2026-12-05: the erasure deleted a person's WhatsApp messages, but the export, which promises everything the site keeps, had no section for them.

Related: docs/memory/core/personal-data-export.md, docs/memory/core/personal-data-erasure.md, docs/memory/platform/whatsapp-overview.md

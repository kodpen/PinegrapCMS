---
name: privacy-engine-hunt
description: Second bug hunt of the Privacy centre (2026-12-22, #17679): the engine behind export, erasure and retention rules; eight faults fixed, what read clean, what was left as issues
module: privacy
---

## What was the area?
- `includes/fn/privacy.php`, `privacy_export.php`, `privacy_retention.php`, `privacy_requests.php`, `privacy_request_link.php`, `privacy_request_form.php`, `includes/api/resources/privacy.php`, and the live schema's columns against the erase list. Tests: `tests/privacy_engine_hunt_test.php`.

## What did it fix?
- Export: a cashier's pack held every counter sale they rang up and every record they entered in the panel, so other customers' data. `pg_privacy_export_orders_where()` and `pg_privacy_export_forms_where()` take what the erasure takes; never `ERP_WALKIN_ACCOUNT_ID`.
- Form submissions rule: it deleted every file an answer named, a library picture too. Rule and erasure now ask `pg_privacy_erase_form_file_ids()` (`designer/record-file-ownership.md`).
- Passive contacts rule: a guest who booked, chatted, wrote by WhatsApp or mail or answered a survey was erased days later. Those tables are in `pg_privacy_rule_activity_checks()`.
- An erased account kept its connected accounts, Workspace memberships, own plans, saved replies, command answers and highlights. `_pg_privacy_erase_apply_user()` does what `pg_user_delete()` does; a test compares the two, so a new line in one needs the other. The channel's line carries "Deleted customer" (`$name` of `ws_channels_user_deleted()`).
- The person's picture stayed on the site: `pg_privacy_erase_picture_file_ids()` takes the uploads kept as a contact's picture and the account's `profile-<id>-…` photos, replaced ones too. A library picture stays.
- `order_item_gift_cards` (sender, message, recipient of a gift card line) was neither erased nor exported; it is an entry now, and the export gives it under the order item as `gift_cards`.
- `erp_document_mails` kept the address and the greeting text. Entry by `document_mail_ids`: every address of the person's own documents, only theirs on a company's (`pg_privacy_erase_document_mail()`). No retention rule reaches it.
- The answer kept after "Erase and send" greeted the person by name: `pg_privacy_request_answer_kept()` replaces names and addresses, in the sibling requests too. The e-mail goes as written. Answers kept before this stay as they are.

## What read clean?
- The proof link, the download link and its hold, the sibling erasures, the sweep and the reminders, the role and self checks, the consent log's trim, the rules' bounds, yes and cursor, the marketplace rules, the API's three routes (no address in a step, 503 before the table).
- Screens at 1,440 and 390 px, light and dark: the three views, a dry run, an open and a closed request, the erase and export screens.

## What was left?
- Issues: #17732 (the Records column on a phone), #17733 (the export lacks document e-mails and Lead rows), #17734 (an erased name in the ERP audit trail, a decision).

Related: docs/memory/core/privacy-centre-hunt.md, docs/memory/data/personal-data-hunt.md, docs/memory/core/personal-data-erasure.md, docs/memory/core/personal-data-export.md

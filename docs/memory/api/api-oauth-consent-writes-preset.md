---
name: api-oauth-consent-writes-preset
description: OAuth consent screen preset "Change records too": All and the record writes, which writes it leaves to the person and why, the list and the warning on the screen
---

## Which preset ticks the record writes too?
- "Change records too" (key `writes`, #24319), beside All: what All ticks and every write of `api_scope_groups()` (`pg_oauth_consent_record_writes()`), so a write added later enters by itself. The screen still opens with All.
- Owner (2027-01-01), poll 709, message 14649: added to the decision of 2026-10-24 (`api-oauth-consent-presets.md`), which stays. Why: a person who wanted to give full access ticked the boxes one by one and missed some.
- While it is chosen and a record write is ticked, a warning before Allow says that the application changes records without an approval card; under another preset the line on ticking a write by hand stands there.

## Which writes does it leave to the person?
- Architect (2027-01-01), message 14689: a row with `'no_preset'` in its group, whose value is the reason in one sentence.
- Architect (2027-01-01), passed on by the coordinator: a write that brings a read All leaves out stays out too, by itself (`read`, or `brings` when the read is a row of its own), and enters when All gets that read: `gift_cards:write`, `key_codes:write`, `account:write`, `memory:write`. Its sentence is `read_note`.
- `customers:addresses` (only reads), `forms:reply` and `workspace:mail_send` (send in the person's name), `campaigns:sms` (costs money), `users:write` (gives authority, not a record), `privacy:write` (opens erasure requests), `workspace:screen` (reads the open screen), and `records:delete_permanently`. `webhooks:manage` is never given by sign-in.
- The screen lists every box this preset left unticked, by name with its reason, each a link to its box (`pg_oauth_consent_left_out()`): only boxes on the screen, the reads All leaves out in one line.

## Where is it tested?
- `tests/oauth_consent_presets_test.php`: every write without a mark or a tied read is in it, the left-out ones are not, and no read comes with it that All does not give.

Related: docs/memory/api/api-oauth-consent-presets.md, docs/memory/api/api-permanent-delete-permission.md, docs/memory/api/api-oauth-consent-not-held.md

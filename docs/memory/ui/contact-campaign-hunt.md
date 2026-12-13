---
name: contact-campaign-hunt
description: Bug hunt of Create/Edit Contact, the user rights rows on a phone and Create/Edit Campaign (PR #15301): what was fixed, what read clean, what was left
---

## What was fixed (PR #15301)?
- Contact groups search (`assets/js/pg_contact_groups.js`): "ist" did not find "İstanbul…", "ışık" not "Işıklar…". The cell's name is `mb_strtolower()`ed by PHP (İ → i + U+0307); both sides now go through `window.pgFoldTR` (`window.pgContactGroupMatches()`, `tests/contact_groups_search_test.php`, run in Node).
- Edit Campaign: a refused save draws the form again with what was posted (`email-campaign-create-refusals.md`).
- Edit Campaign: the stored body kind is headed "Format", so a plain-text campaign no longer reads "Body" twice.
- Sender card, extra recipient, Status, BCC and send time: `pg-input`, `pg-field-label`, `pg-field-help` instead of `form-control` / `form-text` (help lines were larger than the screen's).
- Send-time card: `1000-01-01 00:00:00` (the column's default, the API's and flows' "no time") reads as none: it showed "1/1/1000 12:00 AM", or that date as text on a completed campaign.

## What read clean?
- Create/Edit Contact at 1440 and 390, light and dark: 44 groups, a 100-character group name, a rule group, Turkish names; a refused save keeps the groups, the opt-in and the folds holding a value open; every fold opens and closes. No PHP notice or script error.
- Edit User rights rows and the "What this account can do" line (all rows on and off, role change); a rights drawer at 390.
- Create Campaign recipients at 390 (stacked groups, long name); Edit Campaign manual, automatic and completed; a good save, a refused test address.

## What was left?
- In a rights drawer a sub-folder's wrapped name starts under its tick box, not under its indent (the indent is non-breaking spaces in the label); CSS in `backend.src.css`.
- Edit Campaign's progress reads "100% (0 of 0 subscribers)" for a campaign with no recipient yet.
- An automatic campaign with no recipient row shows an empty "To" value row.

Related: docs/memory/ui/contact-ease-round.md, docs/memory/ui/campaign-ease-second-round.md, docs/memory/ui/user-rights-ease-round.md

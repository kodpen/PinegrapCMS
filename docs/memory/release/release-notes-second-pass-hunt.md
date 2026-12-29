---
name: release-notes-second-pass-hunt
description: Bug hunt, second pass, of what the 2026.11.0 release notes and the panel's own words promise (#23308): features without a line, renamed places in texts, passkeys walked in a browser
---

## What did this hunt ask?
- Do the open version's lines in `pinegrap/changelog.txt` hold, the ones written after the first pass (`release-notes-true-hunt.md`) most of all, and do the panel's own words name screens, buttons and menu places that exist today, in English and Turkish?
- Run on a new site (Turkish panel) and one updated from 2026.4.10 (English panel), both with the ERP, at 1440 and 390 px.

## What was wrong in the lines?
- The first pass's corrections were all written. Nine lines were overtaken since, and 79 merged features had no line: the PR named one, but it never reached the file, or (four PRs) named none. Old and new sentences stand in the body of #23308 under "Release notes to correct".
- How to find a missing line again: list the merged PRs whose body has a `[NEW]` line under "Changelog" and look for its subject in the file.
- On both sites Courses, Tickets, Ads, Visitor notifications, Maps, Clicks and scrolling, Content approval, Mobile view and Page cache are off until switched on; a line about one says so.

## What was fixed?
- The order terms window of an old order form told the buyer "This text can be customized by the operator" with a designer path (`_eo_default_terms_html()`).
- Texts that led nowhere: the E-Invoice card called a commerce setting; a menu "Commerce" for currencies, zones and the return period; Repair Software under "Settings, Jobs" after an update that owes steps; Connections, Mailboxes and "E-mails screen"; Bookings, Images, SMS messages, Trusted proxies; the designer's "Show submissions" switch.
- Turkish texts that named the Contacts menu, "Make a task of it" and "Near me" by words the screen does not show.
- "workflow table" in the panel's own words, now "Data table". The API and the webhooks keep their word (`workspace/workflow-tables-data-list.md`).
- Pinned by `tests/panel_place_names_test.php`: the new text in its file, its Turkish by the screen's label, no old name in any source.

## What was walked and held?
- Passkeys in Chromium with a virtual authenticator, on `localhost`: added with the password and the e-mailed code, ten recovery codes shown, asked as the second step, then signed in with the passkey alone after its switch.
- Walked by others since the first pass, not repeated: calls with fake devices (`workspace/calls-marks.md`), the base currency move (`commerce/base-currency-changed-hunt.md`), double opt-in from the link in the mail (`core/newsletter-hunt.md`), rolling files back (`platform/update-backup-rollback.md`).
- The late names typed into the panel's search in both languages: Data tables, Page Design Studio, Assistant, Mailboxes, Connections, Repair Software. Incoming e-mail has a line only with a mailbox, like its menu entry.

## What was left?
- 84 of 200 English and 55 of 201 Turkish names of the main menu find nothing in the panel's search ("All Currencies"; "Currencies" does): issue #23327.
- What needs an outside account: card payments, carriers, marketplaces, Google, Xero, Paraşüt, SMS, Pinegrap AI, Claude.

Related: docs/memory/release/release-notes-true-hunt.md, docs/memory/release/upgrade-changelog-rules.md, docs/memory/workspace/workspace-settings-place-names.md

---
name: panel-ease-rounds
description: Plan (owner 2026-12-11): rounds that make the panel's heavy record forms and long-winded settings easier to use, one screen a worker, nothing saved changing; steps ER1-ER12
priority: 6
---

## What is asked?
- Owner (2026-12-11, `workflow/decisions-made-product-209.md`): a few rounds that improve what is there, not new features: settings made easier, confusing fields made simple, the important places of the interface made better.

## What was measured? (development site, 2026-12-11, 115 panel screens)
- Fields drawn on one screen: Edit Featured & New Items 274, Create Page 233 (222 of them hidden under System Options, for 40 page types), Create Product Group 117 (101 in "Products to Include"), Create Product 115, Create Contact 88, Create Shipping Method 63, Create Campaign 27.
- Create Product: one card "Main Informations" holds 41 fields, "Advanced Settings" 37 (membership days, private access, the gift card e-mail, receipt messages), and "RSS Feed" holds Brand, GTIN, MPN and the barcode.
- Create Contact: nine cards named "New Contact's …", 49 group boxes in one card. Create User: the heading "User Rights" four times; Edit User 18 cards.
- Help texts over 180 characters: Site Settings › Accounting 15 (the longest 382), Marketplaces 5.
- Not measured: how often each screen is opened; the order below is by weight and by what a shop meets first.

## What does every round do?
- Use first: on a sandbox, as a person who meets the screen for the first time, with the job the step names, at 1440 and 390 px, light and dark, by keyboard. What stopped the job is written down before anything is changed.
- Then lay the screen out by `ui/screen-composition-rules.md`, with parts from the Design examples screen: fields grouped by what the person came to do (tabs of the segmented control, or groups under a group label); what few people change folded under "Advanced"; one line of help a field, more behind "How does this work?"; a card named by what it holds, in plain words.
- The wide layout stays: form column, sticky status column, floating save bar (`ui/edit-screen-wide-layout.md`, `ui/look-edit-screens.md`).
- Create and edit change together: most share a file under `includes/forms/`.

## What does a round never do?
- Remove a field, rename a posted name, change a default, a right, a save check or the API. A test pins it: the set of field names the form posts is the same before and after.
- A field that looks dead, doubled or wrong is a line in the PR body for the architect (`workflow/architect-asking.md`), never removed in the round.
- More than about 1,000 product lines: the round fixes the worst part and lists the rest as left.

## What does a round leave?
- Its PR body: what stopped the job, how the screen is laid out now in ten lines, the Screen check, what is left. A memory file `ui/<screen>-ease-round.md` with the same.
- Changed words go through `php tools/tr_add.php`; a key other screens share is not reworded (`core/panel-shared-keys.md`): the screen gets its own.

## Where are the steps?
- `panel-ease-rounds-steps.md`.

Related: docs/memory/workflow/decisions-made-product-209.md, docs/memory/ui/screen-composition-rules.md, docs/memory/workflow/screen-step-opens-screen.md

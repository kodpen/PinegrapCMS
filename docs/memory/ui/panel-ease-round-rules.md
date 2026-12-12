---
name: panel-ease-round-rules
description: Ease round rules: a panel screen made easier with nothing saved changing; used first for a job, cards named by content, lists searched, long help in a drawer, posted names pinned
---

## What is an ease round?
- One screen, one worker, one PR: the screen is made easier to use and nothing it saves changes. Improving what is there comes before new features: the owner's decision of 2026-12-11 (`workflow/decisions-made-product-209.md`).
- Eleven screens had one in 2026-12 (#15022, #15030-#15033, #15035, #15037-#15039, #15041, #15042); each has its note `ui/<screen>-ease-round.md`. A second round (ES1-ES12, #15186-#15250) took what they left, written in the same notes.

## How does a round start?
- Use first: on a sandbox, as a person meeting the screen for the first time, with one named job ("add a T-shirt in three sizes and find where its barcode goes"), at 1440 and 390 px, light and dark, by keyboard. What stopped the job is written down, with its pixel depth or count, before anything is changed.

## How is the screen laid out?
- By `screen-composition-rules.md` with parts from the Design examples screen: fields grouped by what the person came to do, the first card holding what the job needs first (name and price before descriptions and stock).
- A card is named by what it holds in plain words: never "Main Informations", "Advanced Settings", "System Options" or "New Contact's …". "Advanced" holds only what few people change.
- What is rarely filled folds (`pg_settings_fold_row()`, `pg_sub_fold()`) with a state line; a fold holding a value or a refused box opens by itself, so a stored value is never hidden.
- One line of help a field, at most about 130 characters; the whole old text stays behind "How does this work?" (a drawer or `<details>`), never deleted.
- A long list of tick boxes (products, groups) gets a search box with no `name`, an All / Chosen segmented control with live counts, the chosen first; search only hides rows, every box stays in the form and is posted.
- Of many kinds (40 page types) only the chosen kind's options are shown, with one line saying what that kind is.
- A field moved or hidden in one mode leaves a line where it was, saying where it went, with a link (the barcode with variants on Create Product).
- A summary line says in words what the choices add up to (the rights' "What this account can do" line), written by the script on every change.
- The wide layout stays: form column, sticky status column, floating save bar (`edit-screen-wide-layout.md`). Create and edit change together through their shared `includes/forms/` file.

## What does a round never do?
- Remove a field, rename a posted name or value, change a default, a right, a save check or the API, add a table or a column, or build a new feature. A test `tests/<screen>_…_test.php` pins the set of names the form posts, the same before and after.
- Reword a key other screens share (`core/panel-shared-keys.md`): the screen gets a key of its own, added with `tools/tr_add.php`.
- Remove a field that looks dead, doubled or wrong: it is a line for the architect in the PR body and the screen's note.
- Grow past about 1,000 product lines: the worst part is fixed, the rest listed as left.
- Change a kept screen's own file (`look-kept-screens.md`) before the owner has seen its picture (`workflow/decisions-made-product-211.md`).

## What did the rounds leave out?
- Switch labels (16 px) and help lines (14 px) above look A's text sizes: panel-wide, the look's matter. New features: a starting-point sheet for a new page, a "free over" row for shipping rate bands. Marketplaces' Pricing tab and work cards.

## What does a round leave?
- Its PR body: what stopped the job, the layout now in about ten lines, the Screen check, what is left.
- A note `ui/<screen>-ease-round.md` with the same, and the screen's other memory files corrected to the new card names.

Related: docs/memory/ui/screen-composition-rules.md, docs/memory/ui/edit-screen-wide-layout.md, docs/memory/workflow/screen-step-opens-screen.md

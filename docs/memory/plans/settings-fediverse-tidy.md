---
name: settings-fediverse-tidy
description: Plan: Site Settings › Fediverse as folded rows (account, what is published, followers and blocks, deliveries), the three tables as capped lists, steps SF1 to SF3
priority: 6
---

## What is asked?
- Owner (2026-11-21): every old settings screen made modern. Fediverse is four open cards with three tables one under another. Drawn closed: `ui/settings-last-panes-drawing.md`, board A; opened it is put together from parts the look has, as written here.

## What is there today? (`includes/settings/fediverse.php`, 240 lines, read 2026-11-28)
- `pgset-fediverse`: the switch "Let the site be followed from the Fediverse" (an old `div.switch`), Handle, Account type, Profile name, Profile summary, Avatar, the button "Look me up" (`ap_lookup`).
- `pgset-fediverse-publish`: "Records of these forms" and "Pages in these folders" as multi-selects (`ap_forms[]`, `ap_folders[]`).
- `pgset-fediverse-followers`: the followers table (Name, Address, Since); "Blocked accounts and servers" with "Lift" (`ap_block_remove`); the block form with a danger button (`ap_block_add`, a confirm).
- `pgset-fediverse-deliveries`: a table (Activity, Server, Status, Attempts, Queued) with "Try again" (`ap_retry`); states Waiting, Sent, Failed.
- Before the 2026.11.0 upgrade has run, the first card holds one note and the others are not drawn.

## What must it never do?
- Change a field's or a button's name, id or value, a settings key, `fediverse.save.php` or what a save writes; one Save a pane; card ids, anchors, search words stay.
- Change what is published, what a block removes or how a delivery is retried (`ui/fediverse-settings.md`, `platform/activitypub-moderation.md`, `platform/activitypub-outbox.md`); the block keeps its confirm.
- Draw rows before the upgrade: the pane then shows the note alone, as today.

## Which rows, and what does each say closed?
- Fediverse account: the address `@handle@host` with the pill "On"; "Off: the site has no Fediverse address".
- What is published: "Records of 2 forms · pages of 1 folder"; "Nothing is published yet" (attention while the account is on).
- Followers and blocks: "128 followers · 2 blocked"; "No followers yet".
- Deliveries: "3 waiting · 1 could not be delivered" with the rose pill "1 failed" and attention; "Everything was delivered"; "Nothing has been sent yet".

## How are the rows drawn open?
- Account: the switch as a `pg-switch` row with its help line; then "Profile" as a group (Handle with the host as a fixed end, Account type as `pg-seg`, Profile name, Profile summary, Avatar); "Look me up" a quiet button at the end.
- What is published: the two multi-selects, one under the other, each with its help line.
- Followers and blocks: followers as list rows (the name, the address and "since" on the second line), five rows then "Show all N" in the drawer `pgset-fediverse-followers-all` (`ui/settings-assistants-long-lists.md`). "Blocked accounts and servers" under a group label: list rows with the pill "Account" or "Server" and "Lift"; the block form in one line under it, its button danger and small.
- Deliveries: list rows (the activity and the server; attempts and the time on the second line), the pill Waiting grey, Sent teal, Failed rose, "Try again" on a failed one; failed ones first, five rows then "Show all N" (`pgset-fediverse-deliveries-all`).
- At 390 px no table is left: every list stacks.

## Which steps? (one at a time; tests red first)
- SF1 (M) The fold: rows, lines and pills as pure functions in `includes/fn/fediverse_settings_fold.php` with its test; the account and "What is published" opened.
- SF2 (M) after SF1: the three lists, their cut (one pure function, tested) and the two drawers.
- SF3 (S) after SF2: close-out. `ui/settings-fediverse.md`, the survey's lines corrected, this file deleted.

Related: docs/memory/ui/settings-fold-rows.md, docs/memory/ui/settings-last-panes-drawing.md, docs/memory/ui/settings-assistants-long-lists.md

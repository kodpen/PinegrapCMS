---
name: bug-hunt-areas-workspace-mail-settings
description: The bug hunt of the Workspace mailboxes card and blocked senders (mail_settings.php, mail_blocks.php), 2026-12-05, #13574: four faults fixed in a box's save and state pill; what read clean
---

## What was the area?
- `includes/workspace/mail_settings.php` (Site Settings › E-mail › Mailboxes: a box's drawer, its save, Test connection, the .eml upload, the state pill) and `includes/workspace/mail_blocks.php` (Block sender, Blocked senders, the Blocked view, Move to the inbox), with `includes/settings/mailboxes.save.php` and the `ws_mail_block` / `ws_mail_unblock` actions. Add a mailbox's sheet (`mail_add.php`) was read only where it posts into the save.

## What did it fix? (#13574, tests/workspace_mail_settings_hunt_test.php)
- A Gmail box moved to "Sign in with: An app password" kept its connected account, which the hidden select still posted; the typed password was dropped. `google_way` now wins.
- Microsoft, or Gmail on its account way, saved with no account marked the hidden user name field. Now Connected account.
- A box signed in with a connected account saved with "The mailbox's sending server" (the default) got smtp.gmail.com and no password, so every answer failed. With no server typed it now answers through the account; a typed one is refused on Send through.
- A changed Mail service kept the old service's servers and checking server, folded under Advanced (a Gmail box made Yandex still read imap.gmail.com). A value that is another named service's own now gives way.
- A read that left a mail over 25 MB in the server drew the rose Error pill and opened the row for a look; the fetch counts it a success. Now Reading, the line naming it.

## What read clean?
- Blocks: the address and domain values, subdomains held by a domain block, box and every-box scope, the right checks (answer in the box; every box needs the Workspace settings right), the block store and its duplicate, the 30-day sweep beside the .eml sweep, Move to the inbox (row out first, put back when the ingest takes nothing, old .eml removed), Allow again, a removed box's blocks.
- Save: the kept password asked again for a new server or user, routes and support fields kept on a plain box, Remove and Turn off behind the settings right, phone boxes left to their own card, the .eml upload's answer for every ingest outcome, the notices' escaping (settings pane strips tags and decodes).

## What was left?
- "Last e-mail" on the card counts sent and blocked mail too (`ws_mail_settings_boxes()`); not changed, the word may mean either.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workspace/mail-box-drawer.md, docs/memory/ui/look-settings-mailboxes.md

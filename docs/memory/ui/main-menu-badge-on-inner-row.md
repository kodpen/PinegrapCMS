---
name: main-menu-badge-on-inner-row
description: A main menu row's count is always repeated on the entry of its panel that opens what is counted; how each counted row does it, and the Communication fix
module: output
---

## What is the rule?
- A count on a main menu row (red pill or quiet count) is always repeated, same number and same hover, on the entry of the row's panel that leads to what is counted. A count seen only on the outside leaves the person nothing to open.
- A row with no panel (one screen: Incoming e-mail pinned, Chat, Automation flows) carries it on itself; that is enough.
- A new count adds its entry in the same PR; the table of rows is `main-menu-counts.md`.

## How does each counted row keep it?
- Forms (5): the Unread entry. Orders (10): To ship. Products (11): Out of stock (quiet). ERP (22): Overdue. Workspace (23): the list's rows and tool cells carry the parts of the sum (`workspace/workspace-notice-places.md`).
- Communication (9): the Incoming e-mail entry, through the `$counts` argument of `pg_messages_menu_entries()` (`includes/fn/messages_area.php`): a tab key with `count` and `title` gets `pg_menu_count_badge()` and the `pg-menu-has-badge` class.

## What was wrong before?
- Communication showed its unread e-mail count, but its panel (Incoming e-mail, Campaigns, Automatic sends, Templates, Sends, Surveys, Channels, New campaign) had no entry carrying it. Fixed in the PR "Main menu: a badge's count shown on its inner row" (2026-12-17); the rows above were checked and already kept the rule.

## Is the panel drawn anywhere else?
- No. `output_menu()` draws one panel per row from `data-bs-content` (`pg_menu_panel()`); the expanded menu, the mini rail's flyout and the phone drawer all show that markup, and `backend.src.js` moves it without rebuilding the entries. The dashboard has no menu of its own.

Related: docs/memory/ui/main-menu-counts.md, docs/memory/ui/messages-area-mail-tab.md, docs/memory/ui/main-menu-mail-row.md

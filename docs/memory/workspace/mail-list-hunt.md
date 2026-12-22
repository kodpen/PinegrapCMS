---
name: mail-list-hunt
description: Bug hunt of the Incoming e-mail list, its counts, search, filters, Load more and reading pane (2026-12-22, PR #17764): eight faults fixed, what read clean, what was left
---

## Which area was read?
- `includes/workspace/mail_list.php`, `mail_reads.php`, `mail_pane.php`, `mail_status.php` whole; `messages_mail.php`, the list and pane parts of `frame.php`, the screen part of `workspace_mail.js`, the panel actions behind them.
- On a sandbox: 5 mailboxes (support, private, archived channel, a mailbox's own room, WhatsApp), 3,000 conversations, 7,500 mails; an administrator, a member of the room, a member of the private channel, a team member in none of them.

## What was fixed?
- First answer overdue said "No e-mail conversation matches." while late conversations stood behind 250 newer unanswered ones: the query read the newest candidates and kept the late among them. `ws_mail_list_overdue_sql()` asks each box's target in the query (`mail-list.md`).
- Removing the last mailbox a person read, or moving it to another channel, closed the tab although its conversations stay; those of a mailbox's own room opened nowhere (`ws_mail_list_visible()`).
- A WhatsApp or SMS conversation in the pane was headed "(no subject)" and offered only a disabled Reply by e-mail (`mail-phone-pane.md`).
- The main menu kept the old unread number after a mail was read or Mark all as read: the script looked for a tile no page draws (`ui/messages-area-mail-tab.md`).
- Load more pressed again before its answer (a held Enter) added the page twice; an answer that came after the list was drawn anew added a page past a gap.
- The Mailbox select and the search did nothing in Blocked e-mail and Drafts (`mail-blocks.md`, `mail-drafts.md`).
- Held by offered members who had left the team, and after the refusal the select went on showing the person who was refused (`mail-holder-disabled.md`).
- A row showed the words of its highest mail id: an older answer read from the Sent folder, or the automatic answer, in place of what the customer wrote; the pane put that older answer last. `ws_mail_list_newest_id()` takes the mail the row's time is of, `ws_mail_pane_order()` puts a Sent-folder mail before the incoming ones its Date is older than; the API keeps the order of ids.

## What read clean?
- Who sees which conversation in the list, the filters, the pane, Load more and the search; a refused `?conversation=`; the plain box's rules.
- The unread rule, the floor and the marks; the menu's count against the list; an archived channel (read, no Reply); a removed mailbox (read, Reply says why).
- The search over I/ı/İ, accents, an address, a phone number, words that are not UTF-8; the cursor when mail arrives between two pages; the 24 hours arithmetic over a clock change (`ws_time_label()` compares days, the targets are seconds).
- 1440 and 390 px, light and dark: no sideways scroll, no script error.

## What was left, and why?
- Issues opened: #17772 (on a phone the views and filters lie out of sight), #17773 (Reply by SMS with the Workspace off), #17771 (the menu number after Check e-mail), #17774 (an empty list after Remind me later).
- A plain box that is removed: its conversations then count by their stored status, so answered ones leave Incoming. Nothing keeps that it was plain.
- After a status change the list is drawn from its first page, as `mail-screen-pane.md` says.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workspace/mail-list.md, docs/memory/workspace/mail-screen-pane.md

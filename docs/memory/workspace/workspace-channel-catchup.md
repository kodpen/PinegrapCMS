---
name: workspace-channel-catchup
description: Over a channel's conversation: the catch-up line (a quiet pill that never scrolls, #13399), Go to new messages, the pinned line, one row on a phone
---

## What does a channel show above the conversation?
- `catchupNode()` (workspace.js) draws one line when `briefing.catchup` is set: "While you were away" (or "Waiting for you" when only tasks are late) with the counts as words (`a new message` / `{var:1} new messages`, mentions, overdue tasks), Go to where you were mentioned (`jumpTo(go, true)`) or Go to new messages (to the "New" line, #11269, `workspace-channel-new-line.md`), Overdue tasks (the Tasks tab), Sum up what I missed (`ws_brief_recap`, the summary under the line) and close.
- Closed, it stays closed in that channel for the day (`ws-brief-closed:<channel>:<date>` in localStorage, the old card's key).

## How does the line look? (#13399)
- A quiet pill in the rounder scope (`.ws-catchup.pg-round`, `--pg-quiet`, `--pg-radius-round`; `--pg-radius-card` while the summary is open), no line and no violet, a gray clock. Close is `pg-icon-button` with `bi-x-lg`; an action is as high as the look's icon button.
- The line never scrolls; only `.ws-catchup-recap` does (40vh).
- Under 768 px the buttons keep their icons only (the rounder scope's 40 px circles) and the lead word goes; no minimum size and no negative margin, so nothing is taller than the row. Before, Close was 44.8 px in a 40 px line with `overflow-y: auto` and the line scrolled by 2 px (owner 2026-12-05, `workflow/decisions-made-workspace-57.md`). `test_workspace_channel_catchup_is_a_quiet_pill_that_never_scrolls`.

## How do the catch-up line and the pinned message stand?
- `drawCenter()` puts both in `.ws-strip`: one above the other; on a phone, when both are there, one row (`:has()`), the catch-up line first and the pin as a button that opens it; the whole strip hides while the keyboard is up.
- Under the pin, the open items line (OI1 #9783): only what is still open (polls and agent questions taking answers, the running check-in, approval requests waiting), the reader's own first and marked, the first item with Go and a list behind a count when there are several; no item, no line. `GET /workspace/channels/{id}` gives the same list as `open_items` (OI2 #9827). Details: `channel-open-items-line.md`.
- `drawPinBar()`: one line, the pin icon, who wrote it and its text (`.ws-pin-words`), a click opens it in the conversation (`jumpTo()`); who pinned it is the tooltip, the read receipt and close follow.

## Where does the line come from?
- `ws_channel_catchup()` (`includes/workspace/briefing.php`), called at the end of `ws_channel_briefing()`: null when no message came, nobody mentioned the reader and no task is late; `go` is the first unread mention, else the first unread message. `tests/workspace_channel_catchup_test.php`.
- Every member's unread count, a new member's too (#13639, `workflow/bug-hunt-areas-workspace-briefing.md`); a non-member has none.
- "Unread" counts from `ws_channel_members.last_read_id`, moved by `ws_channel_mark_read()` (`includes/workspace/channels.php`) and the clear in `eras.php` with `GREATEST(last_read_id, <bare int>)`. A quoted id made MySQL 8 compare as text ('9' > '157'): once ids gained a digit the mark, the counts and this line never moved (#3938, `tests/workspace_read_mark_test.php`).
- `ws_channel_briefing()` still builds the greeting, its lines and advice as data; the channel no longer draws them (the greeting stays on the overview and in the morning mail).

## Why?
- Owner (2026-10-31, `workflow/decisions-made-workspace-5.md`): the drawn design; the card took a third of a phone's screen.
- Owner (2026-11-15, agent channel message 5143): open polls, agent questions, check-ins and approval requests scrolled out of sight were missed, so the strip names them; his look at the line: poll 52, "Evet, böyle çıksın" (`workflow/decisions-made-workspace-34.md`). Only open items, the reader's own first and a list behind a count are the architect's readings (5157), not his words.

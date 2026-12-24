---
name: workspace-channel-catchup
description: What came while the reader was away: the catch-up chip's part of the channel bar (counts, Sum up what I missed, Go to new messages, Overdue tasks, Done) and where its data comes from
---

## Where does a channel show what came while the reader was away?
- On the catch-up chip of the channel bar and in its part of the panel (`barCatchup()`, `workspace-channel-bar.md`): "While you were away" (or "Waiting for you" when only tasks are late), the counts as words (`a new message` / `{var:1} new messages`, mentions, overdue tasks), Sum up what I missed (`ws_brief_recap`, the summary scrolls under the buttons, 40vh), Go to where you were mentioned (`jumpTo(go, true)`) or Go to new messages (to the "New" line, #11269, `workspace-channel-new-line.md`).
- Also Overdue tasks (the Tasks tab) and Done.
- When the channel opens with news a pill says it over the conversation: `workspace-channel-news-pill.md`.
- Once used it goes, and it comes back with a newer message: `workspace-channel-catchup-dismiss.md` (#14196).
- The open items: `channel-open-items-line.md`; `GET /workspace/channels/{id}` gives them as `open_items` (OI2 #9827).

## Where does the line come from?
- `ws_channel_catchup()` (`includes/workspace/briefing.php`), called at the end of `ws_channel_briefing()`: null when no message came, nobody mentioned the reader and no task is late; `go` is the first unread mention, else the first unread message; it also sends every unread mention id and the newest message it stands for. `tests/workspace_channel_catchup_test.php`.
- Every member's unread count, a new member's too (#13639); a non-member has none.
- "Unread" counts from `ws_channel_members.last_read_id`, moved by `ws_channel_mark_read()` (`includes/workspace/channels.php`) and the clear in `eras.php` with `GREATEST(last_read_id, <bare int>)`. A quoted id made MySQL 8 compare as text ('9' > '157') and the mark never moved (#3938, `tests/workspace_read_mark_test.php`).
- `ws_channel_briefing()` still builds the greeting and its advice as data; the channel no longer draws them (they stay on the overview and in the morning mail).

## Why?
- Owner (2026-10-31, `workflow/decisions-made-workspace-5.md`): the drawn design; the card took a third of a phone's screen.
- Owner (2026-11-15, agent channel message 5143): open polls, agent questions, check-ins and approval requests scrolled out of sight were missed, so the strip names them; his look at the line: poll 52, "Evet, böyle çıksın" (`workflow/decisions-made-workspace-34.md`). The reader's own first and the list behind a count are the architect's readings (5157).

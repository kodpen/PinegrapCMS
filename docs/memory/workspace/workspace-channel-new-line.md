---
name: workspace-channel-new-line
description: The channel's "New" line (#11269, board C1): where it stands (newLineAt()), the read mark it is drawn by, Go to new messages scrolling to it
---

## What is the "New" line?
- A rose hairline with "New · N messages" ("New · 1 message") at its middle, over the first message someone else wrote after the reader's last visit (board C1 of `workspace-interface-drawing/screens.html` (removed once built; in git at `592ad1f18a`), `.ws-new-line` in `backend.src.css`). Built in #11269.
- Drawn by `drawMessages()` in `assets/js/workspace.js`, under the message's day chip; the message under it starts a run of its own (its name and avatar show).

## Where does it stand?
- `newLineAt(messages, mark, upto, complete, total)` (pure, `tests/workspace_new_line_test.php`): the first loaded message with `mark < id <= upto` that is not deleted, not the reader's own (`mine`) and not a system line; N counts such messages. Null when the mark is 0, nothing is new, or the loaded messages begin after the mark while older ones exist (`complete` is `!hasMore`).
- `mark` is `read_mark` of `ws_channel_open` (`includes/workspace/actions.php`): `ws_channel_members.last_read_id` read before the open marks the channel read; 0 for a non-member and for an earlier version (era). `upto` is the open's `newest_id`: messages that arrive during the visit are not counted. While the loaded messages end before `upto` (`workspace-channel-window.md`), N is `total`, the server's `new_count` (`ws_channel_new_since()` in briefing.php, the catch-up line's number too).
- Both are kept as `readMark` / `readMarkUpto` for the visit: a jump to a message in the same channel (`jumpTo()` reopens it after the server moved the mark) keeps them; opening another channel, or the same one without a message, takes the new ones, so the line is gone once the channel is left. Nothing is written.

## What does "Go to new messages" do?
- The catch-up part's button and the news pill's words (`catchupGo()`, `workspace-channel-bar.md`, `workspace-channel-news-pill.md`) scroll to the drawn "New" line; when the line is not on the screen (over 50 new messages), they jump to the first unread message as before. "Go to where you were mentioned" is unchanged.

## Why?
- Owner (2026-11-22, `workflow/decisions-made-workspace-48.md`): nothing marked where a channel's unread messages began.

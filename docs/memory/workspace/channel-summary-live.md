---
name: channel-summary-live
description: The Summary tab takes a summary changed while the screen is open (proposal, Edit summary, API) without a reload; the dot follows; an open edit box is kept (#17189)
---

## How does an open screen learn that the summary changed?
- `ws_sync` carries no summary. Every way of changing it (Edit summary's `ws_channel_summary`, an applied proposal through `changes.php`, `POST /workspace/channels/{id}/summary`) goes through `ws_channel_set_summary()`, which writes the system line "{actor} changed the channel's summary." in a channel that takes state lines (`channel-state-lines.md`).
- In the sync handler of `assets/js/workspace.js`, the pure `summaryLookDue(messages, counts, known)` answers true for a new, not deleted system line, or when the Summary tab's mark in the half-minute `tab_counts` turned on or off (a template's summary, a channel with no state lines). Then `refreshSummary()` reads `ws_channel_get` once.

## What does the screen take from the channel read again?
- The pure `summaryTake(channel, fresh)`: only when the text differs, it copies `summary`, `summary_html`, `summary_labels`, `summary_updated` into the channel object the screen holds and sets `tab_counts.summary`; nothing else of the channel. The tab's dot is drawn again (`drawTabMarks()`).
- The Summary tab is drawn again only when it is in front and its Edit summary box (`.ws-summary-field`) is not open: unsaved words are never drawn over; Cancel shows the new text. Saving then writes the editor's text (last save wins).
- Messages, Board and the rest are not redrawn; opening Summary later draws the taken text.

## Why?
- Symptom (#17189): the owner applied Pinegrap AI's "Channel · Summary" proposal; the line arrived but the Summary tab kept the empty state until a reload, though `GET /workspace/channels/{id}` answered the text.
- `ws_sync`'s answer is built in `includes/workspace/actions.php`; the client reads the channel again on a system line instead of adding a field to every sync.

## What checks it?
- `tests/workspace_channel_summary_live_test.php` (both pure parts under Node, and the wiring).

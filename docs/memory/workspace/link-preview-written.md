---
name: link-preview-written
description: Which message gets a link preview for which address (link_preview_written.php): a message an assistant or a flow wrote only for an address of the site, one a person listed or one the run opened
---

## Which message gets a card for which address?
- Architect (2026-12-28): a message an assistant the site runs or a flow wrote gets one for an address of the site, one a person listed, or one the run opened. A person's message, and one an application or agent outside the site writes with its key, as before: any public address.
- The same address: scheme, host, port, path and query equal, as `ws_assist_outside_address()` writes them (`ws_link_preview_known()`). A listed host with another path or query gets none. A listed http address may be read over https.
- A row without the right ends as `none`, with no `read_at`, and is not read again. The message and its link stay as written; a person can press it.

## How is the writer known? (`ws_link_preview_unattended()`)
- `asked_place` `unattended` or `unattended:<flow>`: a flow, a scheduled action, a press on a card. It holds whoever the message is written as.
- Else the sender is an application: Pinegrap AI's or a model assistant's (`ws_agents.kind` `model`).

## What is listed, what is opened? (`ws_link_preview_sources()`)
- Listed: every address in the published version of the flow or of the job's flow (the box's own list of web addresses is in it), in the person's own scheduled actions, and in the person's message the assistant answers (that message gets the same card itself, a text they pasted or forwarded too).
- Coordinator (2026-12-28): an address that came in through a placeholder (a form's field, an assistant's answer) is listed by nobody. So boxes and actions are read as stored: `…?q={{…}}` keeps its braces and equals no filled address. `config` of a job is what the run filled, and is not asked.
- Opened: the `source_read` lines of the job's log that were not refused; for a flow's message, of the flow's jobs of the day before. The log names an address without its scheme, so only https is taken for one. A web search opens nothing.
- An assistant's post in another channel than it was asked in, and the digest, have neither: only the site's own addresses get a card.

## Where is it asked?
- In one place, `ws_link_preview_run()`, right before the read: a row from before the update and an edited message meet it too. When the message is sent its request is not joined to it yet (`reply_message_id`), so the row is written as waiting for every message.
- Who draws or loads something else from a message's words by itself asks `ws_link_preview_written_may()` too. Looked for 2026-12-28 by reading: none; `ws_render_body()` makes a picture only of a file of this site, and that in a note alone.

Tests: `tests/workspace_link_preview_written_test.php`.
Related: docs/memory/workspace/workspace-link-preview-read.md, docs/memory/workspace/workspace-link-preview.md

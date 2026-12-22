---
name: task-from-message
description: "Make a task of it" on a channel message: how New task's title and description are filled, the tags' names, somebody else's message read back from what is drawn (fromDrawn()), raw only to the author
---

## What does New task open with?
- Title: `plain(message.html)` (workspace.js): one line, cut at 90 characters, a record's card by its name alone (no status, no details).
- Description: `taskWords(message)` gives `description` and `description_labels`, so a tag is a chip with its name.
- Before #17800 only `raw` was passed: an order read `#<#order:576>`, and somebody else's message left the description empty.

## Whose text is it?
- The person's own message: `raw` (the stored text) and `labels`, as the edit box uses them.
- Anybody else's (a person, an application, a guest, a mail): `raw` and `labels` are sent to the author only, since they were made for the edit box (`ws_message_payload()`, messages.php). The words are read back from `message.html`, which this reader already has; no field was added.
- A tag stays a tag, never a frozen name, so each reader of the task sees what their rights allow (`tags-neutral-in-shared-texts.md`). A record this reader may not see keeps the muted words they see ("Private channel").

## How is a drawn message read back?
- `written(html)` (workspace.js) drops what nobody wrote: a form's card, a mail card's quiet lines, a record card's status and details. `plain()` starts from it too.
- `PGWsEditor.fromDrawn(html)` (workspace_editor.js) parses it in a detached document; `drawnNode()` turns each `data-ws-ref` chip into its tag and collects the names; `pasteMarkup()`, the paste walk, writes lists, checklists, tables, code, links and marks as stored text.
- Only a chip is a tag: words that spell one (`<@user:7>` in a mail) lose their brackets, so an outside text mentions nobody.
- Not carried: a code block's language; a calculation comes as a table of its results.

## How does a checklist's or a table's card name its tags?
- The card in a writing box keeps its text as markup. Its summary and its window take the names from `tagNames`, filled by `tagWords()` with every name a box on the page was given. Before, both showed `<@user:7>`.

## Tests?
- `tests/workspace_task_from_message_test.php` (Node): both kinds of message, texts drawn by `ws_render_body()` and read back, words that are no tag, the card's summary.

Related: docs/memory/workspace/workspace-task-new-form.md, docs/memory/workspace/workspace-channel-messages.md, docs/memory/workspace/workspace-tag-card.md

---
name: assistant-conversations-list
description: The list Conversations in every place that shows a person's talk with an assistant: a clean New conversation, the rows, reading an earlier one, Rename, whose it is, keys and phone, what it costs
---

## What is it?
- New conversation leaves an empty talk; the ones before stand in the list "Conversations" (owner, 2026-12-26, `plans/assistant-conversations.md`), which takes the talk's body in the same window, never a modal.
- One script draws it, `assets/js/pg_assistant_conversations.js`, in the bundles `pg_assistant` and `style_designer_ai`: the panel's column (the Workspace's too), the Artifact Canvas's tab and the Studio's Assistant tab. Its look is `backend_assistant_conversations.src.css`; the Studio gives the look's colours its `--sd-*` values (`style_designer.css`). The dashboard's card opens the column.
- The search field and Pin: `assistant-conversations-search.md`. "Save as note" (ACH2), Continue (ACH3) and Delete (ACH4) are not drawn. The row's "…" menu (`menuOf()`) takes their entries.

## Where is it opened?
- The clock before More in the column's head, More's first entry, `/history`. On the canvas, whose head is not the talk's, the clock ends the Context row; in the Studio too (`.sd-ai-top`).
- `pgAssistantConversations.attach()`; the talk calls `detach()` before it draws again, so another assistant's talk leaves no list behind.

## What does the list show?
- The conversations of now with the badge "Now", that of the talk behind the list first (a click goes back to it; another assistant's opens to read), then Pinned, Today, Yesterday, Last 7 days and months, by the day of the last line. 30 a page, "Show earlier"; the focus goes on to the first new row.
- A row: the assistant's picture with its name, the conversation's name, place · lines · time (today) or day. Every word and heading is the server's (`ws_conversation_shown()`).
- An empty conversation has no row: New conversation with nothing written makes none.

## How is one read?
- `assistant_conversation` with its key: 30 lines over all its parts, "Show earlier", "Back to now" in the writing box's place. Nothing to press: `ws_conversation_line()` hands the script none of it. A proposal is title, rows and state ("Not applied" while undecided); a document folds open; a file and a voice message (with what it says) are links. A new kind of thing under an answer is added to `ws_conversation_line()`.
- As its person may see it today: records through the talk's own drawing, a file an answer made only from a talk folder of their own or where they may open it now (`ws_conversation_files_seen()`), else "File" with no address.
- In the Studio every link opens a tab of its own: the page being edited stays.

## What is a name?
- Rename in place: Enter or leaving the field saves, Escape does not, emptied the first words name it again. One line, 80 characters, kept as written and drawn as text. An unchanged field saves nothing: the shown words may hold a record's name.

## Who can read it?
- Its person, signed in to the panel. An administrator, an application's key, the Site API and MCP get "This conversation is not there any more.", the same words as for one that is gone; a test holds that no other file calls the readers.

## Keys and phone?
- Escape and the arrow go one step back: lines, list, talk (in the search field Escape empties it first); the focus returns to the row, then to the button. It never shuts the window the talk stands in.
- With a phone's keyboard open the name field is scrolled into sight (visual viewport).

## What does it cost?
- Sandbox, 1,003 conversations (2026-12-26): a page about 8 ms over an empty panel request, the 20th as the first, 8 KB; reading 30 lines about 30 ms, 10 KB. Nothing is asked before the list is opened.

Tests: `tests/assistant_conversations_test.php`. Related: docs/memory/ui/assistant-conversations-search.md, docs/memory/workspace/assistant-conversations-readers.md, docs/memory/ui/assistant-new-conversation-windows.md, docs/memory/designer/assistant-page-conversation.md

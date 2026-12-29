---
name: workspace-note-typed-asks
description: A hand-typed @ai, /ai, @claude, /claude or @handle in a note asks the assistant when its line ends with Enter: the one rule of screen and server, what asks nobody, why a line is asked once
---

## When does a line of a note ask an assistant?
- When Enter ends it and it holds a picked tag, or a name typed by hand: `@ai`, `/ai`, `@claude`, `/claude` (a slash name only at the line's start), or the `@handle` of a model assistant that can be asked in a note.
- Symptom (#23014): only a picked tag was sent. A typed `@ai` was saved and asked nobody, with no word about it; the server would have taken it.

## Which rule reads the typed names?
- Server: `ws_note_asking_text($text, $rows)` (`notes.php`) gives what of the line may ask, and `ws_claude_asked()`, `ws_ai_asked()` and `ws_note_model_asked()` read that. A handle becomes its tag through `ws_mentions_typed()`, the channel's rule.
- Screen: `PGWsNoteAsk.asks()` (`assets/js/workspace_note_ask.js`), its twin. `tests/workspace_note_ask_test.php` runs one table of lines through both.

## What asks nobody?
- An e-mail address, a name inside a longer word, a quoted line (`>`), a code span, a line of a code block, a web address or a link's address. A picked tag asks wherever it stands.
- An MCP server's alias: a note does not offer one.

## Why is a line asked once?
- The screen sends only the line Enter has just ended (`field.rich.markupBefore()`, its last line). Opening, saving or a change from elsewhere sends nothing, so an old note with typed names in it does not ask them all.
- The server answers the same line of the same note with the request it has, whoever wrote it, until that request failed or was cancelled.
- When the ended line asks nobody, the note's lines with a picked tag are sent, as before: one left with the mouse is asked at the next Enter.

## What does a site or a person without an assistant see?
- The server's sentence as a toast: how to set it up, or that assistants are switched off for the account. The same as for a picked tag.

## Do bold names and other fields ask?
- A name right after a formatting mark (`**@ai …**`) asks nobody, in a channel too: the rule wants the line's start, a space or `(` before it.
- A message, a discussion and a task's note are read on the server when they are saved, typed names included; only My Notes chooses on the screen what is sent.

## Why does the empty note's help line wrap?
- `.ws-rich.is-empty::before` is one line with "…", made for a message box. The note's words are longer, so `.ws-rich.ws-nb-text.is-empty::before` lets them wrap (`backend.src.css`).

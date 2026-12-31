---
name: picture-texts-in-place
description: Plan (owner 2026-12-30): a picture's texts are translated in the Artifact Canvas's Languages list, a language's row opened with source and translation side by side; steps PLT1-PLT4
---

## What did the owner decide?
- Owner (2026-12-30, poll 13371 in the agent channel): "Diller listesinde, yerinde". Asked where a picture's texts are translated, he chose the Languages list itself, over a link from the list to the Translations screen and over leaving it as it is.
- What he met: an agent that updated a blog post in the browser put pictures with words into it, saved, opened the page in the other language and wrote 24 texts on another screen. The list said "{n} of {m} texts translated" and gave no place to write them.
- The poll promised him a drawing: `plans/picture-texts-in-place/drawing.html`, five frames, with `drawing-dark.jpg` and `drawing-light.jpg` beside it. It is the model of the screen; no step waits for it (`workflow/screen-described-in-plan.md`).
- The server's part: `picture-texts-in-place-server.md`. The screen in words: `picture-texts-in-place-screen.md`.

## What holds for every step?
- No table, no column, no new permission, no second store. A text written here is the `translations` row the Translations screen writes, through the same checks and the same hooks (`core/picture-text-translation-store.md`).
- The Pictures group of the Translations screen stays as it is (`core/picture-text-translation-group.md`), and so does "Edit the words in Translations" in the language view's menu.
- The list shows the last saved version, as today: a text layer not saved yet is not listed.
- No engine is called from the list. Machine translation stays with "Translate on save" and the Translations screen.
- A right-to-left language's row gets no "Texts": no picture is drawn for it (`core/picture-text-overview.md`).
- New words get their Turkish and the German, Spanish and French packs in the same PR.
- A screen step opens the box on a sandbox, light and dark, at 1280 and 390 px, once with the keyboard alone, and fixes what it meets there.

## Who may write?
- Who may open the Translations screen (a manager and above: the test `words_url` makes today in `pg_picture_tr_languages_answer()`), with the file's edit right the list already asks (`pg_picture_tr_source_file()`).
- Anybody else who may open the list reads the texts with their boxes closed. The server refuses their save with 403 whatever the screen shows.

## Which steps? (claim as `[plan:picture-texts-in-place] PLT<n> — <topic>`)
The plan's holder marks lines `free`; a line without the word waits. They follow each other.

- PLT1 (M) `free` The server: the one function of the hand save, the three fields and `may_write`, the action `picture_language_texts`. Tests first. No screen.

- PLT2 (M) `free` after PLT1: the row's line of buttons, "Texts", the open row, the save, the draw after it, the keys. Screen check in the PR body.

- PLT3 (S) after PLT2, on the owner's word: an animation's list (its texts in the order of its scenes, `core/picture-text-animation-language.md`), a picture of 60 texts (the list scrolls, the open row's head stays in sight), and the walk of the whole road on a sandbox: a canvas of five texts on a page, two languages, the texts written here, both pictures drawn, the page opened in both.

- PLT4 (S) after PLT3, by the architect: `core/picture-text-translation-draw.md` written anew for the list, a line in `core/picture-text-overview.md`, the panel steps of the agent guide's recipe for a picture with translated words, the drawing and this plan's files deleted.

## What is left out?
- Machine translation from the list, a glossary's hint, the Translations screen's marks (suspicious, who reviewed): they stay on that screen.
- A translation for a text layer that is not saved yet.
- A canvas in a Workspace channel: it keeps no texts (`core/picture-text-translation-store.md`).

Related: docs/memory/core/picture-text-translation-draw.md, docs/memory/core/picture-text-overview.md

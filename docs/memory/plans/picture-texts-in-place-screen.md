---
name: picture-texts-in-place-screen
description: Plan picture-texts-in-place, PLT2: the Languages list's "Texts" button and the open row in words: buttons, source beside translation, "Same", the save, keys, a phone
---

## Where do the parts come from?
- The Artifact Canvas has its own stylesheet (`assets/css/pg_image_editor.src.css`, every rule under `.pgie`) and no panel class: the parts are the editor's own. Buttons `.pgie-btn` and `.pgie-primary`, notes `.pgie-note`, rows `.pgie-langrow`, the state pill `.pgie-langstate`, a box on the field tokens (`--pgie-field`, `--pgie-line`), the missing edge `--pgie-amber`.
- The model: `plans/picture-texts-in-place/drawing.html`; the frame numbers below are its frames.

## How does a closed row read? (frame 1)
- The buttons stand on a line of their own under the name and the note, right aligned: "Texts", "Draw", "Correct by hand". Beside the note there is no room for a third button: the name is cut and the note breaks into five lines.
- "Texts" (`aria-expanded`, `aria-controls`) opens the row; with a text missing it is the row's main button. One row is open at a time.

## How does the open row read? (frame 2)
- A head line: "{source language} (source)" and the language's name. Then a line a text, in the store's order.
- Left the source text, selectable, with the layer's name under it in small letters ("Sticker" for a sticker's label). Right a box that grows with its text.
- An empty box has the amber edge, the placeholder "Not translated" and a "Same" button (title "Keep the source word") that writes the source into the box: a brand name is one press.
- Under the texts one line: "A text that also stands on a page is one text: its translation changes there too." Then "Cancel" and "Save texts", the main button, disabled until a box differs from what was drawn.

## What do the keys and a leave do?
- Tab from box to box, Ctrl+Enter saves (Cmd on a Mac), Escape closes the row.
- Closing the row, opening another, closing the box or the editor with a changed box asks once: "Leave the texts without saving?"

## What does a save do? (frame 3)
- It sends the changed boxes alone. The row then reads the answer's count and state.
- A refused text keeps its box open with the message under it (`role="alert"`) while the others are saved. A text changed elsewhere shows the newer words in its box and says so.
- When no text is left missing, a language with a row (`queued`) is drawn at once, as after a Save of the picture (`core/picture-text-auto-panel.md`); one without a row waits for "Draw", as today.
- The foot's status line says what was done: "{language}: {n} texts saved, picture drawn."

## What do other readers and a phone see? (frames 4, 5)
- Without the role: the boxes disabled, no "Same", no Save, the line "Translations are written by a manager of the site.", "Close".
- On a phone: the source over its box, no head line, buttons 44 px high.

## What else does the step carry?
- The pure parts (which boxes changed, the answer put into the list, the buttons' states) are `M.` functions with a Node test, as the list's others.
- The PR body names the reworded changelog line: picture texts are written in the Languages list.

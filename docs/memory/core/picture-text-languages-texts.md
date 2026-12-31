---
name: picture-text-languages-texts
description: A picture's texts written in the Artifact Canvas's Languages list (#23751): "Texts" and the open row, "Same", what a save sends and shows, the draw after it, the keys, the question on leaving
module: image_editor
---

## Where are a picture's texts translated in the Artifact Canvas?
- In the Languages list: "Texts" on a language's row opens the source texts and their translations side by side, in place (`workflow/decisions-made-product-475.md`). One row is open at a time; a right-to-left row has none.
- Part `langtexts` (`assets/js/pg_image_editor_langtexts.js`, labels `pg_image_editor_strings_langtexts()`) over the list of `pg_image_editor_artboard.js`; the counting is pure in the model (`M.languageTextBoxes()`, `languageTextsChanged()`, `languageTextsTaken()`, `languageTextsSaid()`).
- "Texts" is the row's main (filled) button while a text is not translated and the person may write.

## What does an open row show?
- One box a string: two layers with the same words are one box, both layer names under the source ("Button label, Text 6"). The column head is the source language's name, `source_name` of the action `picture_languages`.
- An empty box: an amber edge, "Not translated" and "Same", which takes the source word (a brand name).
- The list's notes are hidden then.
- Without `may_write` the boxes are closed, with "Translations are written by a manager of the site." and Close alone.

## In which order does an animation's row show its texts?
- In the order the save stored them (`translation_uses.position`): scene after scene as played, each scene's bottom layer first; words met again in a later scene stay at their first place (`pg_picture_tr_anim_words()`, `picture-text-animation-language.md`).
- The name under a source starts with its scene ("Scene 2, Text 1"), a named layer's too; words of two scenes name the first. One scene: the name alone.

## What stays in sight in a long list?
- The head: the two columns' names and the help link (`position: sticky`, #23801); on a phone the language's name and the link. A text reached by Tab or by a save's answer stops below it (`scroll-margin-top`).
- The help link opens `translated-pictures#texts-in-place` in a new tab (`ui/image-editor-help.md`).

## What does "Save texts" do?
- It sends the changed boxes alone, each with `drawn`, the wording it was opened with, empty included (`picture-text-translation-hand.md`). Ctrl+Enter or Cmd+Enter saves too.
- All taken: the row closes and the line under the list counts them ("{language}: {n} texts saved.").
- A refused text keeps its box with the check's sentence under it; one changed elsewhere shows the newer words. The row then stays open on the first of them, the others are saved.
- A whole refusal (409, 403) or a lost connection is said over the buttons, in our words; what was typed stays in the boxes.

## When is the picture drawn after it?
- At once, when a page waits for this language's still and every text is translated now ("…saved, picture drawn."). An animation's copy takes minutes with the window open, so it waits for "Draw".
- The answer's `hash` names the document its row is of. When a colleague saved the picture meanwhile it differs from the list's: the list is read again before the draw (#23842).

## What asks before typed words are lost?
- "Leave the texts without saving?" with Keep editing (focused) and "Close without saving": on Cancel, Escape, Close, another row's "Texts", "Correct by hand", and the editor's own close. Unchanged, Escape closes the row, a second one the list.
- The question is the front box (`confirmBox`) while the list waits under it `inert`, so Tab and Escape are the question's; a list that comes meanwhile is drawn after the answer.

## Where is it tested?
- `tests/picture_language_texts_screen_test.php` (Node: the pure functions); `picture_language_texts_test.php` (the action and `source_name`). Sandbox walks: `designer/picture-text-languages-hunt.md`.

Related: docs/memory/core/picture-text-languages-fresh.md, docs/memory/core/picture-text-translation-draw.md, docs/memory/core/picture-text-translation-hand.md

---
name: image-editor-languages-failed-read
description: The Artifact Canvas's Languages button when the list of languages could not be read at opening: it stays there, its press reads again and says a failure; a picture with no words has none (#23672)
---

## When does the Languages button show?
- When the list (action `picture_languages`) came with words and languages, and also when it could not be read: no answer, an error page or a refusal. A failed read does not say that the picture has no words.
- A list that came with no words or no target language hides it, at opening and after a press alike.
- Rule: `languagesButton()` in `assets/js/pg_image_editor_artboard.js`, called by `openFile()`, `openLanguages()` and after a Save that leaves the canvas open (#23842: a new canvas or a first text had no button until opened again; a copy, an SVG and a presentation read nothing).

## What was the symptom?
- The connection was lost for a moment while a translated canvas opened: no Languages button and no word of the failure until the picture was opened again (#23672).

## What does its press do after a failed read?
- Every press reads the list again. A failure is said in the box: "The languages could not be loaded."; the button stays for the next press.
- If the picture turns out to have no words the box says "This picture has no words to translate." and the button goes; on Close the focus goes to the stage, not to the hidden button.

## What if the editor was opened on one language?
- The queue's Look by hand row opens the language's view once the list is there (`lvAsked()`). A press of Languages before that drops the wish: otherwise the view would open under the box the press had just opened.

Tests: `failed_read_told_test.php`.

Related: docs/memory/core/picture-text-translation-draw.md, docs/memory/core/picture-text-fit-view.md, docs/memory/workspace/read-not-tried-hunt.md

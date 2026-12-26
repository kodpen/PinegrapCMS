---
name: designer-shortcut-letter
description: Page Design Studio shortcuts with Shift, Caps Lock and non-Latin keyboards: _sdKeyLetter() reads the key, _sdCtrlShortcut() runs the Ctrl shortcuts for the canvas and the editor alike
---

## Which key was pressed?
- `_sdKeyLetter(e)` in `style_designer.src.js` answers it for every letter shortcut of the Studio (canvas, editor, Overview rows, Prototype view, Sketch): the letter in lower case, '' for no letter. No handler compares `e.key` with a letter itself; a test fails one that does.
- The browser gives "Z" with Shift or with Caps Lock. Whether Shift is held is `e.shiftKey`, never the letter's case: Caps Lock with Ctrl+Z undoes, Shift with Ctrl+Z redoes.
- `PGProtoHotspots.backKey(e, letter)` and `markKey(e, letter)` (another file) take the letter from the editor.

## What about other keyboards?
- The letter is the one the keyboard types: on a Turkish F keyboard Ctrl+Z is where its Z is. A Latin letter beyond a-z (ş, ü, ç) is no shortcut; read by its place, Ctrl+Ü of a Turkish F keyboard (the G key) would leave the Studio.
- A keyboard that types no Latin letter (Cyrillic, Greek, Arabic) is read by the key's place on a US keyboard (`e.code`), as browsers do for their own shortcuts.
- Ctrl+Alt is AltGr, which types a character: only Ctrl+Alt+P (Preview) is a shortcut with Alt.

## Where is a Ctrl shortcut added?
- Its name in `_sdCtrlKey(e)`, what it runs in `_sdCtrlShortcut(e)`. The canvas (`_sdShortcutKeydown()`) and the editor around it (`initKeyboard()`) both call it: a key in the canvas frame never reaches the editor's document.
- A key typed into a field or into a text being written on the canvas is the browser's (`_sdKeyTyped()`); so is one with nothing to act on. Ctrl+S alone works there too (`designer-save-shortcut.md`).
- Ctrl+F: the Overview's tree search with the focus or the pointer there, the code editor's own bar in the code editor, the Prototype view's search in that view, otherwise Find & Replace. It listens on the window, after those on the document.

## What did it fix? (#21186, PR #21193)
- Ctrl+Shift+Z did not redo on Windows and Linux; with Caps Lock Ctrl+Z, Y, C, V, D and M did nothing.
- On the canvas, which has the focus after every click on the page, Ctrl+D, Ctrl+F and Ctrl+Alt+P did nothing.
- O (Outline, in the View menu) and Ctrl+, (Open Settings, in the command palette) were shown but had no handler anywhere.

## Which keys work in one place only?
- The Overview's row keys (arrows, Alt with an arrow, Ctrl+X) need a focused row, B the Prototype view with Sketch on.
- Ctrl+J and Ctrl+U in the Assistant's own box: `ctrlLetter()` in `designer_ai.js` takes the letter from the editor (`aiBridge().keyLetter`).

Test: `tests/designer_shortcut_letter_test.php` (both handlers under Node).

Related: docs/memory/ui/ctrl-shortcut-altgr.md, docs/memory/designer/designer-keyboard-focus.md

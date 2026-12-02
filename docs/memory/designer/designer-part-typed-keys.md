---
name: designer-part-typed-keys
description: Keys typed while a designer part that opens a window with a text field still loads: _sdPartCallTyped() keeps them for the field, no canvas shortcut runs (#12809, Find and Replace)
---

## What went wrong?
- Issue #12809: the Find and Replace window is the part `findreplace`, loaded on its first use. Until it ran nothing had the focus to take typing, so letters typed right after the canvas bar's "Find & Replace (Ctrl+F)" button went to the editor's and the canvas's key handlers: lost, and a letter that is a shortcut ran.

## What happens now?
- `openFindReplaceModal()` calls `_sdPartCallTyped('findreplace', 'open', [], '#sd-fr-find')` (section "Parts on demand" of `style_designer.src.js`). A loaded part is called at once, as `_sdPartCall()`.
- While the part loads, a capture keydown and keyup listener sits on the editor's window and the canvas's (`canvasDoc.defaultView`). `_sdTypeAheadKey(e)` sorts each key: a modifier on its own passes; a character is kept (AltGr's Ctrl+Alt and a Mac's Option count as typing); Backspace takes the last one back; Escape cancels; every other key and every Ctrl or Cmd shortcut is dropped. Caught keys are stopped (`preventDefault`, `stopImmediatePropagation`), and their keyup with them.
- Once the part's method has run, the listeners go, the field gets the focus and the kept characters at its end, with an `input` event, so the window counts as if typed. After Escape the part's `close()` runs instead. A failed load removes the listeners and shows the usual toast.

## Where else does it fit?
- Any part whose method opens a window with a text field from a key or a button: call it through `_sdPartCallTyped(name, method, args, '<field selector>')`, the part needs a `close()` for Escape. Only Find and Replace uses it now.
- Listeners registered earlier on `window` in the capture phase still run first (the Alt measure of the part `guides`, open menus' Escape); none acts on a plain character.

## What checks it?
- `tests/designer_parts_test.php`: the key kinds, and a run of the loader where the keys reach no handler, land in the field and Escape closes the window.

Related: docs/memory/designer/designer-parts-on-demand.md, docs/memory/designer/designer-find-replace-scopes.md

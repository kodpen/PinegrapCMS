---
name: console-quiet-on-load
description: What keeps the browser console quiet when a panel screen loads: no designer load log, no CKEditor clipboard-image warning, the built-in AI probe stops after the first refusal (#13082)
---

## Which console lines were removed and why?
- `style_designer.src.js` logged "[SD] style_designer.js v2026.04.30 loaded" on every designer load, with a version nobody kept up. Gone; a load needs no line.
- Every CKEditor instance warned `clipboard-image-handling-disabled`: with an image upload address (`_pg_wysiwyg_file_properties()`, `includes/fn/editor.php`) the uploadimage plugin takes pasted pictures over and switches `clipboard_handleImages` off itself, warning as it does. The config now sets `clipboard_handleImages: false` next to the upload address, so nothing changes but the warning (`tests/editor_file_properties_test.php`).

## Why did Workspace and the designer log "The service is unable to create new session."?
- Chrome prints it itself when the on-device model service is broken and `LanguageModel.availability()` is asked; the rejection is caught, the line is not. `pg_ai_write.js` asked up to three times per load (site language with English, site language, English) to plan "Write with AI" on the browser's model.
- Now the first rejected or timed-out `availability()` marks the service down (`markServiceDown()`): the plan stops there, and `sessionStorage` key `pgAiWriteServiceDown` keeps later pages of the tab from asking again. "unavailable" as an answer is not a refusal and does not mark it.
- Not verified in a browser with a broken model service: no sandbox Chrome has one.

Related: docs/memory/ui/ai-write-browser.md

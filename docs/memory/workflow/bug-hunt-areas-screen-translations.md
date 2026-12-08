---
name: bug-hunt-areas-screen-translations
description: Screen bug hunt of the Translations screen (2026-12-08, #14328): seven look and behaviour faults fixed against the redraw's sheet, what read clean, the states opened on a sandbox
---

## Which area was hunted?
- `screen-translations` of `bug-hunt-areas-11.md`: the Translations screen, `translations.php` and `translations_action.php` (with its script `assets/js/translations.js`), held against `ui/translations-screen-drawing.md`. `includes/workspace/assist_translation.php` was another hunt's. The code was hunted before (`bug-hunt-areas-translations-screen.md`), without a browser.

## What did #14328 fix?
- Every heading and paragraph of a design showed as code with an "HTML" pill: they are stored inline whether or not they hold a tag. Now only a text with a tag or an entity (`pg_tr_screen_shows_markup()`, `ui/translations-screen-row.md`).
- In Turkish at 1440 and 1024 px "Change" fell under the automation line's sentence ("By hand", an engine not ready), at the left, and "Scan for new texts" went to a second head line: the toolbar spacer is 220 px for a search box. The phone kept every pill (`ui/translations-screen-narrow.md`).
- An empty 3rem band stood above the tables of Activity and Glossary: the panel's `.table` margin, taken back only inside `.card`, not `.pg-card`.
- A refused glossary save (a term already there, no translation) showed its notice but never reopened the dialog with what was typed: `pgUI.dialog.show()` ran before Bootstrap 6's deferred module (`ui/translations-screen-glossary.md`).
- The page or group chosen in the rail kept "0/9" after a save (`ui/translations-screen-scope-count.md`).
- The empty box of a right-to-left language read its placeholder right to left, the full stop at its front; and the Arabic name stood apart at the right of the language menu (`ui/translations-screen-text-language.md`).

## What was read clean?
- The endpoint's gates and actions (`translations_action.php`), the glossary save, duplicate check and delete with its confirm, the CSV export link and import form, the view a form posts back to.
- On the screen: the scan, a save, an emptied box, a refused save of an inline text (its reason under the box), the review eye, the selection bar and its "More" on a phone, the language menu with "Not served", "More", the dialogs Automation, Clear translations, Import CSV, the Activity filter, table and drawer, the glossary search.

## What was opened on a sandbox?
- `translations.php` for English (by hand), German (browser engine, not served) and Arabic (Pinegrap AI not ready, right to left), with three design pages seeded (a 90-character name, an inline text, a long text): all texts, a page, Activity, Glossary; 1,440, 1,024 and 390 px, light and dark; never scanned, empty glossary, no update. No PHP notice, no console error, no sideways scroll of the page.

## What was left?
- On a phone the glossary table scrolls sideways and its term column breaks a word inside ("Hedi-ye"); not drawn for the phone.
- Activity's page number past the last page shows "No update has been run for this language yet." (only by a typed address).

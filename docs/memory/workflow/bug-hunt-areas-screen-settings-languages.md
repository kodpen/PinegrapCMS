---
name: bug-hunt-areas-screen-settings-languages
description: Screen hunt of Site Settings › Languages (2026-12-08, PR #14343): the rows and a language's drawer against boards A and B; three faults fixed, what read clean
---

## Which area was it?
- `screen-settings-languages` of `bug-hunt-areas-11.md`: `includes/settings/languages.php`, `languages.save.php`, `includes/fn/languages_settings_fold.php`, held against `ui/settings-last-panes-drawing.md` boards A and B (#12322, #12341, #12376, #12423).
- Opened on the sandbox (`settings_languages.php` and the Site Settings dialog) at 1440 and 390 px, light and dark: no target language, eight targets with "Show all 8", one not served, a 58-character name, Arabic and Chinese names, Remove then Save, Undo, a refused prefix, a refused add, the source set to a target.

## What was fixed? (PR #14343)
- French's prefix set to "de" refused the save on German, whose prefix nobody touched, and opened German's drawer. The settle now takes the languages keeping their saved prefix first (`platform/language-address-prefix.md`). Test `test_translate_prefix_kept_prefix_settles_first`.
- The closed row read "Türkçe · ayrıca İngilizce, İspanyolca, Fransızca ve 5 kişi daha" (5 more people): the shared key counts people in Turkish. Own keys for languages and engines; four names are shown whole. Test `test_settings_languages_fold_names`.
- A prefix changed to the name of a page ("news") was saved, and the page answered with the French home page. Now refused on the row, listing the names. Test `test_translate_prefix_changed`.

## What was left as an issue?
- Commerce › Markets' "Countries" column uses the same shared key: "ve 2 kişi daha". Outside the area; written in the PR body for the coordinator to open.

## What read clean?
- Remove, Undo and the confirm before the save; a past row marked for removal comes into view; "Show all" opens a language's drawer over it in both modes; an add refused by a page named like the code; an invalid prefix shape reopens its drawer with the browser's message; redirect and engines rows; no PHP notice and no script error.
- A testing trap: Playwright's `selectOption()` and `fill()` are not gestures, so the autofill guard (`pgSettingsFill`) puts the old value back and the save adds nothing. Use focus and key presses.

Related: docs/memory/workflow/bug-hunt-areas-11.md, docs/memory/ui/settings-languages.md, docs/memory/platform/language-address-prefix.md

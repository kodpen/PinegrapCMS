---
name: explorer-tour-texts
description: File and Catalog Manager tour steps name the control they ring by its printed label and never an earlier screen; the More button is named; the New menu in Title Case; keys stay .4 on rewording
---

## How do the File and Catalog Manager tour steps point at a control?
- By the label the screen prints, position only as an extra (`view_folders.php`, `$explorer_tour`): "the File Manager / Catalog Manager panel of the main menu (on the left)", "Search, this box", "the Filters button" (never "beside it": below 768px it sits on another line than the search box; "Clear filters" names the filter line), "Grid view and List view", "the status bar under the listing" (which says how many items are selected), "More actions (the three dots)", "More, the three dots at the end of the toolbar".
- The item-menu step names every way in: right-click, the Menu key or Shift+F10 ([[explorer-keyboard]]), a long press on touch. Never "anything in the middle of the screen", "the sliders", "the two buttons on the right", "the bar along the bottom" or "this menu": the bubble is read aloud (`role=dialog` plus a `role=status` line), and those name nothing to look for. Same rule as [[notice-button-names]].
- `#explorer_more_button` (the `more` step's target) carries `title` and `aria-label` `lang('More')` ("Daha fazla"); it was an unnamed icon-only menu toggle (#3476).

## Which number of days does the Recycle Bin step say?
- The site's own: `pg_recycle_days_applied()` of `config.recycle_retention_days`, the number the bin's cleanup uses; a stored 0 reads as 30 there, so the step says 30. It said a fixed 30 before.

## What does a step say about the screen's past?
- Nothing: the tour describes this screen to someone who may never have seen an earlier one. The tree step said "Clicking one opens it now, where the old screen only expanded it" (Turkish "eski ekran yalnızca dalı açıyordu"); it now says "Clicking one opens it, and its arrow shows or hides the folders (groups) inside it" (#12594). `test_folder_tour_texts_describe_this_screen_only` refuses "old screen", "now, where", "no longer", "used to".

## How are the New menu's entries written?
- In Title Case, like the rest of the toolbar's New menu: New Folder, New File, New Spreadsheet, New Document, New Image, New Presentation, New Page, New Page (Legacy) ("Yeni Tablo", "Yeni Belge", "Yeni Görsel"; list: `ui/explorer-new-menu.md`), named in the New button's tour step; the right-click New submenu's `new_image` too.
- The sentence-case keys "New spreadsheet", "New document" and "New image" stay for the default file names (`office_new.php`, `image_editor.php`) and the Workspace (#12594).

## When does the tour key change?
- Only when a step is added or removed (`explorer_files.5` / `explorer_catalog.4`, pinned by `tests/explorer_side_test.php`); rewording a step keeps the key, as `shell.6` did (#3450).
- `tests/folder_tour_texts_test.php` pins the wording, that each quoted label is still printed, the More button's name and that every `tourAnchor()` target id is in the markup.

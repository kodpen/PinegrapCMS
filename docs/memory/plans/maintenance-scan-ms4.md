---
name: maintenance-scan-ms4
description: Plan maintenance-scan, step MS4 in detail: Clean Up shows its list and deletes inside the Tools row and the Problems line, clean_up.php becomes a redirect, what stays of the tool
priority: 6
---

## Why?
- Owner (2026-12-13): "dosya temizliği için clean_up sayfasına gidiyor ya onu da gitmek yerine yerinde temizleme yapalım, listeyide yerinde göstersin" (`workflow/decisions-made-product-228.md`).

## What is built?
- The Clean Up line of the Tools row opens in place: its button "Show the list" loads the list under the line; "Hide the list" folds it. Nothing leaves the dialog.
- The Problems line "N retired release files" opens the same list by the same markup function; one list, two doors.
- Opened: a small heading "To be deleted", the items one a row (`pg_clean_up_list_row()`, which escapes the name), the summary sentence (`pg_clean_up_summary()`: folders, files, and the expired `iyzipay_3ds_state` rows only with e-commerce on), "cannot be undone", and the danger button "Delete N items".
- Two `api.php` actions, manager and above, with the token: `clean_up_list` (reads, answers the rows and the summary) and `clean_up_run` (deletes).

## What does the delete do?
- Each path through `pg_clean_up_delete_path()`, counted only when it is gone; a path still there is named in a warning under the list, not counted and not logged as deleted. The result sentence comes from `pg_clean_up_count_text()`; an emptied list says "Nothing to clean up".
- The danger button asks first with the count, as today (`data-confirm-content`).
- `$temp_keep` (`pg_clean_up_temp_keep()`) is kept as it is; nothing new is swept.
- Afterwards the Tools row's closed line, the Problems row and the head are drawn again.

## What happens to `clean_up.php`?
- The file stays at the root and sends the person to the Tools row of the section (`pg_settings_link()` to the row's anchor), so the old widget's line, the settings search entry and stored links still arrive. It is not added to `pg_clean_up_file_list()`.
- Its `liveform('system_tools')` return and its product_builder layout go with the screen. The search entry of the settings dialog names the row.

## What must not be skipped?
- The list is loaded on the click, not with the pane: the walk of the software folder can be long and the pane must open at once. While it loads the line says "Reading the files"; a failed read says so and offers "Try again".
- A long list scrolls inside its box (at most about ten rows high) and its head line says the count; the dialog does not grow past its foot (`ui/dialog-tall-content.md`).
- A name that holds markup is shown as text. Plant a file whose name holds markup on the sandbox and show it listed as text in "Screen check".
- `tests/clean_up_list_test.php` and `pg_clean_up_file_list()` are untouched: this step changes where the tool is drawn, not what it deletes.
- A person below manager sees the line with no button, as today.
- In the Problems row the line's fix kind is `asks`: its box comes unticked, and "Fix the selected" runs the same delete once ticked.

## Tests?
- The pure parts already have theirs. New: the action's answer shape for an empty list, a list, a path that stays.
- Sandbox: plant two retired files and one that cannot be deleted; open, delete, read the warning; "Screen check" at 1440 and 390 px, light and dark; then open `clean_up.php` and land on the row.

## Done when?
- No panel link opens a Clean Up screen any more (`grep -rn "clean_up.php" --include=*.php --include=*.js .` shows only the redirect file, the list and tests), and `platform/clean-up-tool-file-list.md`'s "How is the screen laid out?" is rewritten in this PR.

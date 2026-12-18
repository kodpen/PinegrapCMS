---
name: data-site-access-tab-save
description: What a save of a Data table's Share window says (#16121): a toast under the window's title, the window kept open, a refusal's alert on the Site access tab, the foot after either
---

## Where is a save said?
- In the window, as the Site Settings dialog says its save (`ui/settings-modal-save-place.md`): the panel's toast (`pgToast()` with `host`) in a `.pg-sm-saved` place just under the drawer's title, never over the foot's Save; 5 s.
- The save's way back adds `said=<key>` to the address: `site_saved` ("The site access was saved."), `shared` ("The table was shared."), `share_removed` ("The share was taken back."). `ws_wtable_screen_said_html()` (`wtable_screen_bar.php`) draws the place with the sentence; an unknown key draws nothing.
- The screen's script shows the toast once the drawer the hash opened is shown, and takes `said` off the address, so a reload says nothing.
- The head's notice is still given (its state reads "Saved"), but the window covers it.
- Before #16121 the sentence went to the screen's head only; the window, opened again on its tab, hid it, and the human tester took the save for not working.

## What does the foot show after a save or a refusal?
- The tab is drawn again from what is stored, so Save is shut and "Unsaved changes" gone (`data-site-access-cols.md`). After a refusal what was typed is not kept: the form shows the stored rules under the alert.
- A save is a page load, not a close of the drawer: the question "Close without saving?" is not asked.

## Why does the window stay open?
- It opens again on the tab the save came from, as the Site Settings dialog keeps its place after a save (`workflow/decisions-made-panel-9.md`). The tester had asked for it to close; the issue kept it open.

## How is a refusal said?
- `site_invalid`: `site_problem=<key>`, its sentence (`pg_data_site_problem_text()`) in an alert at the tab's top.
- Any other refusal (a stale revision: `revision_missing`): `site_refused=<code>`, worded by `ws_wtable_screen_error_text()` in the same alert (#16121; before, only the hidden head said it).
- No toast after a refusal.

## What pins it?
- `tests/workspace_wtable_screen_bar_test.php` (`test_ws_wtable_screen_said_html`: the sentences, the three ways back, the script's toast and the address cleaned).

Related: docs/memory/workspace/data-site-access-tab.md, docs/memory/ui/settings-modal-save-place.md

---
name: site-button-box-without-storage
description: The page editing box over a site page (get_page.php) where the browser refuses sessionStorage: the arrow holds its answer for the open page (#18045); how unguarded storage uses are searched
---

## What does the arrow do where storage is refused?
- `toggle_control_buttons()` reads and writes through `control_buttons_storage(key, value)`, which holds a given value in `control_buttons_kept` for the open page; it wins over an older kept choice that a full storage could not replace. The next page opens the box again, because nothing could be kept.
- The helper has one `try` for the read and one for the write: a blocked storage throws on reading `window.sessionStorage` itself, a full one on `setItem()` only.
- Symptom (#18045): an uncaught error stopped the rest of the script, so `aria-expanded` was never set, the arrow did nothing and the box stayed light on a dark page.
- The script sits in a single-quoted PHP string: an apostrophe in one of its comments ends the string, and every site page fails with a parse error.

## Where else was storage unguarded?
- Search of 2026-12-22 over `pinegrap/`, inline scripts in PHP included: besides this box only the panel's colour scheme (`output.php`, `backend.src.js`; #18059) and the instalment choice in `frontend.src.js` (#18039, `commerce/installment-boxes-custom-layout.md`), both guarded since. Every other use has its `try`; in some it opens ten lines or more above the use, so a grep of the line alone names them wrongly.

## How is it tried?
- `tests/site_button_box_storage_test.php` runs the script under Node with storage blocked, full and working.
- In a browser: sign in first, then an init script whose `localStorage` and `sessionStorage` getters throw; a browser that blocks all cookies cannot sign in.

Related: docs/memory/ui/site-button-box.md

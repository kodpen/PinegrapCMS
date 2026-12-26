---
name: settings-modal-navigation
description: Settings modal vs rest of panel: no settings breadcrumbs/back button, pgSettingsGo, the leaving bar, one dialog after another, return URL, notice handoff.
---

## Why do screens have no breadcrumb or back button pointing at settings?
- A breadcrumb is a location claim ("you are here, above is X, click to leave"). Settings is a box opened over the screen, so such a crumb goes nowhere: it opens a dialog over the current page and reads like a broken link.
- Removed from `settings_<cat>.php`, site log, sessions, app access, marketplaces, configuration and find-replace screens. Only the real parent remains (sessions narrowed to one account: "Tüm Oturumlar"). On those screens the `.pg-breadcrumb` strip is not printed at all; the only door to settings is the header gear, present on every screen.
- The back button is gone too: an arrow looks like "up" but there is no up; pressing it opens a dialog over the page you are already on.
- A settings list keeps no arrow either: All Referral Sources lost its arrow to the Dashboard, like All Currencies (`back-arrow-targets.md`).

## How does a non-link control navigate without being swallowed?
- Call `pgSettingsGo(url)`. The header back button is a `<button>` with `onclick`; the delegated listener never sees it. `pg_page_shell`'s `cancel['url']` therefore goes through it; a screen writing `window.location` by hand via `cancel['onclick']` bypasses the dialog.
- A link the dialog answers cancels its click, so `pg_preloader_markup()`'s leaving bar never starts: it follows real navigations only (`loading-curtain.md`). `pgSettingsModal.asked(a)` is the one list of the addresses the dialog claims.
- A dialog does its own link handoff: the panel search's settings line asks `pgSettingsModal.asked()` and opens the settings once the search window has closed (`choose()` in `pg_panel_search.js`), so one dialog gives way to the other instead of opening while the first is still closing.

## How does a tool that ends on another screen return to settings?
- Use `pg_settings_return_url()`. There is no settings screen to return to; the address becomes `welcome.php#settings/<pane>/<card>` and the dialog opens itself on arrival. Users: `cloudflare`, `software_update`, `view_parasut_inbox`. Clear Cache and Clean Up are started from `system_tools.php` and return there with `liveform('system_tools')`, which that screen prints (#5872: they landed on the dashboard under the unrelated General pane).

## How do sentences left by such a tool reach the dialog?
- Those tools write `add_notice()` / `mark_error()` on `liveform('settings')` and redirect; no screen is left to read them. The endpoint takes them over in the GET branch with `get_notices()` + `get_errors()`, drops the form with `remove_form()`, and the dialog shows them on the first pane.
- Exactly once: removing before takeover destroys the sentence; taking over without removing brings it back on every open.

## What does the address say while the dialog is open?
- `#settings/<pane>`: `paint()` calls `locate()` with `history.replaceState` (no entry, no `hashchange`); a `#settings/<pane>/<card>` of the same pane stays. `open()` keeps the page's own fragment once (`address`); `fromHash()` marks a fragment that opened the dialog as its own (`address = ''`). The `hidden` handler's `unlocate()` gives the page its fragment back. Before #5027 a closed dialog came back on Back and reload. Test: `tests/settings_dialog_shell_test.php`.

## What if a field moved to another category?
- Its id gets a row in `pg_settings_legacy_anchors()`: `#settings/<old>/<field>` then opens the new category on that field (`open()` in `backend.src.js`, #21025). A card's own id (`pgset-`, `pgsub-`, `ws-`) is left to the category named: a row there may still lead on. A link to a field scrolls to its label, not the box.

## Where is the search in the dialog?
- In `settings-modal-search.md`.

Related: docs/memory/ui/settings-modal-entry-points.md

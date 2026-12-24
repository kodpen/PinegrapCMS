---
name: panel-drawer-settings-drawers
description: Settings, accounts and tools drawers (settings pages, API, privacy, user panels, ERP, surveys, translations, folders, reports) on the floating default: faults fixed, what stays
---

## Which drawers are these?
- A Site Settings card's drawer on its `settings_<key>.php` page (`pg_settings_drawer()` in `includes/settings/drawer.php`, `.pg-set-drawer`) and the accounting fold's "How does this work?" (`includes/fn/accounting_settings_fold.php`).
- API applications: "New Application" (`includes/api/app_new_view.php`); an application itself opens in a dialog (`api/application-access-window.md`). Privacy Centre › Requests: Add a request and a request (`includes/fn/privacy_requests.php`).
- A user's permission panels, "Sign-in and Sessions" and "Recent Activity" (`includes/user_permissions.php`, `edit_user.php`, `.pg-perm-panel`). The ERP's account drawer (`includes/erp/drawer.php`).
- Add survey (`messages_surveys.php`), a translation job (`translations.php`), the folder explorer's six (`view_folders.php`), the reports' Report settings, an earlier design (`includes/fn/legacy_earlier_designs.php`), the launch card's summary (`assets/js/pg_dash_cards_launch.js`).

## What was wrong on the floating default?
- Feet with `border-top p-5` (API ×2, privacy, translation job, survey, earlier design): 16 px all round. The classes are gone; the default draws the line and 14 20.
- Heads with `pb-1` or `p-5 pb-1` and the survey's body `p-5`: off the 16 12 6 20 head and the 10 20 14 body. Gone.
- A line under a head with no tabs: the settings page drawer, the accounting fold's, the ERP's. Gone; a settings drawer with tabs keeps the line under its band.
- Tabs under a head: the API application's sat in `px-5 pt-3` (16 px, no line), the privacy request's in `px-5 pt-3 pb-3 border-bottom`. Both use `.pg-sm-drawer-bar` now, the settings drawers' band: 12 20 with the line under it. Its phone padding (14 px) is for the in-dialog panel only (`.pg-sm-drawer .pg-sm-drawer-bar`), so a page drawer's band, and the application's dialog, keep the body's 20.
- `.pg-perm-panel` drew its own head line, a 16/600 title and a 12 16 foot, and its width `min(32rem, 100vw - 2rem)` left 24 px on a phone's left. Now `--pg-drawer-width: 32rem`, capped by Bootstrap; head, title and foot are the default.
- The ERP drawer's "Open in full" was `btn btn-sm btn-outline`; now `pg-button pg-button-quiet pg-button-sm`.
- Add survey, an earlier design and the launch summary open as a sheet from the bottom on a phone with no height: Bootstrap's 30vh left the survey's body 45 px, one row of its choices. They set `--pg-drawer-height: 88vh`, as a privacy request does.

## What was checked and stays?
- Board D: no fill in a head or foot, no fixed save bar, nothing sized `100vh` inside a drawer. The folder explorer's drawers and the reports' Report settings already matched.
- The Site Settings dialog's own drawer (`.pg-sm-drawer`, a panel of the dialog, no `.drawer`) keeps its look: it is not a Bootstrap drawer and does not float.
- The API application's tabs scroll sideways on a phone (`.pg-list-seg`).

## Which card fault was met beside them?
- Site Settings › Updates and maintenance › Problem report, and every card folded in a settings row: the row drops the card's side padding, so its `.row` pulled half a gutter (12 px) past the card. `.pg-set-fold-body > .pg-set-card` stands `.75rem` out and its header and body keep `.75rem` in (`backend.src.css`, the fold rules): the fields stay where they were and the row ends inside the card.

Related: docs/memory/ui/panel-drawer-default.md, docs/memory/ui/panel-drawer-store-drawers.md

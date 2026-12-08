---
name: bug-hunt-areas-app-access
description: The bug hunt of a connected app's access (Application Access permissions, owner rights, states), 2026-12-08, #14548: two faults fixed, what read clean, what was left and why
---

## What was the area?
- What a key, a team devices app or an OAuth app is given: `includes/api/app_access.php`, `app_permissions_view.php`, `assets/js/api_app_access.js`, the save and the list in `api_settings.php`, the caps in `includes/api/scopes.php` and `auth.php`.

## What was fixed?
- A key whose owner is disabled or deleted showed "Active" in the list, the drawer and the Summary while every call was refused (401 / 403 `owner_unavailable`). Now "Owner unavailable" (`api_app_state()`, `api/application-access-row-state.md`).
- The line under the "Automation platform" starting point named a module's row by its key: "Erp (Read)", and the Workspace row as untranslated "Workspace". `api_settings_group_text()` was called without the group; `api_app_start_names()` names each row as the picker does ("ERP (Read)").

## What read clean?
- The cap on every call: granted ∩ `api_owner_scopes()` after write→read, never stored, so a demoted owner narrows the key at once; a disabled owner's key answers 401 (`auth.php`).
- The save: only scope values a row offers are stored (`api_scopes_normalise()`); locked rows refused before any branch; delete revokes devices, webhooks, commands.
- The picker's bulk rule, money count and their JS twins; the search; the starting points never tick a money row; the OAuth served row and "Not in use".

## What was left, and why?
- A permission the owner lacks still shows as a chip: left out by the architect (2026-11-20, `api/application-access-overview.md`).
- Saving a key while a module is off drops that module's scopes from the row: `api_scopes_normalise()` keeps only offered scopes by design ("a key must not hold a permission for a module the site is not running", `scopes.php`).
- `paintImplied()` in `api_settings.php` looks for the Read label beside its radio, which now sits inside the label, so Read is never marked as implied by Write; the `.implied` style targets the old `.api-seg` buttons. A look change, not a fault a user is harmed by.
- A Manager may switch off or remove an OAuth client and sign out a device of a higher-ranked person: the row lock reads the application's owner only. A rule question, not taken up.

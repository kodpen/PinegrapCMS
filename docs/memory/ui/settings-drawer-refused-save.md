---
name: settings-drawer-refused-save
description: A refused save from a Site Settings drawer keeps the drawer and what was chosen, and says why inside the drawer, in the dialog and on a settings page alike (#23722)
---

## What happens when a save made from a settings drawer is refused?
- The drawer stays open, what was typed and chosen stays (secrets too, the server never writes them back), and the reason stands inside the drawer, in the dialog (`pgSettingsModal`) and on a settings page (`settings_<key>.php`) alike.
- A sentence of a field drawn in the drawer stands under that field, which takes the focus. Every other one (no field, a field in the pane, a hidden tab or a picker's hidden input) stands at the top of the drawer's body: `pgSettingsUnsaid()` picks them, `pgSettingsDrawerSays()` draws them in the `alert theme-danger` box, `role="alert"`, scrolled to.
- The same box says a server error, no connection, an ended session and a send the form keeper held back. The next save clears it. The dialog's own notice behind the drawer stays.
- Before (#23722): the reason lay partly behind the drawer in the dialog; on a page the drawer was shut by the reload and the secrets typed in it were lost.
- Architect's rule; the general one for every drawer is `drawer-refusal-shown-inside.md`.

## How does a settings page save from a drawer?
- A submit of `#pg_settings_page_form` with a drawer open is taken over by a `submit` listener on window (`backend.src.js`, after `pgSettingsRestore()`): it posts to `settings_pane.php?pane=<category>&page=<page key>` (the form's `data-pgsave`). With no drawer open the browser posts as before.
- Stored: the answer is `{status: success, go: <address>}` and the browser goes there; notices and warnings wait in the form in the session, as after the page's redirect. `pg_settings_page_of()` lets `page` name only a page of the saved category.
- Refused: `pgSettingsRestore()` with `values: null` marks the fields and puts the rest in the drawer.
- It stands on window so that the question before a removal and the autofill guard have run, and before the double-press guard and the form keeper, which leave a cancelled submit alone. `pgFormKeeper.refused(form)` keeps the work unsaved, `leaving(form)` lets the page go without a question.

## Which drawers does it cover?
- All of `pg_settings_drawer()` (`includes/settings/drawer.php`) whose fields join the settings form. A new one needs nothing.
- Own road: Application Access's edit drawer (`api_settings.php`, a posted page), the ban release form (`#pgset_waf_release`, posts to `view_waf_log.php`), the mail file test (`#pgset-ws-mail-eml-form`).

## How is it tried on a sandbox?
- Type with the keyboard: a value set by script counts as a password manager's fill and is put back on save. One browser session at a time: parallel saves share the settings form in the session.

Tests: `tests/settings_drawer_refused_save_test.php`, `tests/settings_page_refused_save_test.php`.

Related: docs/memory/ui/drawer-refusal-shown-inside.md, docs/memory/ui/settings-drawer-card-form.md, docs/memory/ui/form-keeper.md

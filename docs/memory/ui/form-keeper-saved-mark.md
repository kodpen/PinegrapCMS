---
name: form-keeper-saved-mark
description: Why Application Access asked "Leave site?" after a new key (#19709): which error box means a refused save, the data-pg-form-saved mark, where a secret is shown once
---

## Why did Application Access ask before leaving after a new key?
- The form keeper marks a changed form when it is sent; on the next page an error box means the save was refused and what was typed in that form is still unsaved (`form-keeper-refused-form.md`). The screen keeps an empty, hidden `.alert.theme-danger` for a later fault (`#d_hook_form_error`), and that box counted, so every save of the screen looked refused. The "I have copied the secret" tick was never the cause: it has no name, so the keeper does not count it.
- Since #19709 a box counts only with text in it and outside `.d-none` / `[hidden]` (`tellsError()`, `errors()` in `assets/js/pg_form_keeper.js`). Other screens with such a box (campaign send, Add Design File, product screen, two-step verification) get the same.

## A page reports a fault, but the form was stored. What then?
- Print `data-pg-form-saved` on the part that shows the result: no form is marked as refused then. The sheet with an application's new key carries it (`includes/api/app_new_view.php`), as "Agent in a channel" can make the application and refuse only the agent.

## Where is a secret shown once, and does leaving ask?
- Application Access: a new application, a new secret, a webhook's signing secret: no.
- Claude's key in the Site Settings dialog: no; its tick has no name and the dialog compares named fields only (`settings-modal-dirty-tracking.md`).
- Two-step recovery codes (`mfa.php`): no; the form has no field.
- An app agent's Push token is typed by a person and never shown, so it is a change of the form like any other.

## How is it tried on a sandbox?
- On the address the installer wrote (port 8000): a redirect to it from another port changes the origin and `sessionStorage`, which holds the mark, is empty there, so nothing asks and the fault hides.

Tests: `tests/form_keeper_test.php`.

Related: docs/memory/ui/form-keeper.md, docs/memory/ui/form-keeper-refused-form.md, docs/memory/api/application-access-keys.md

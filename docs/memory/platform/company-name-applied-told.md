---
name: company-name-applied-told
description: Who is told where the old company name or address still stands when an applied proposal, the Site API or an assistant changed it, and which firm name a reprinted certificate carries.
module: company_renamed
---

## Who is told where the old name or address still stands after a proposal is applied?

- Everybody who reads the channel: the decision message ends with the lines the General screen shows after a save (which stored texts followed, which settings and places still say the old one).
- Who applies a change on a task, which leaves no decision message: the window "The change was applied." lists them in the task's drawer (`decide()` in `workspace_task_delegate.js`). A cancelled order's or an event's notice is said there too.
- The program that applied it: `warnings` of `POST /workspace/changes/{id}/apply` (`WorkspaceChangeApplied`), always a list, empty when there is nothing to say. A dry run, dismiss and undo have no such field.
- All of them come from `pg_company_renamed()`, handed on by `pg_settings_fields_write()` (`said`), `ws_change_write_setting()` (`notice`) and `ws_change_apply()` (`warnings`). It used to be dropped, so the old name stayed in a footer or a contract and nobody was told.

## May a channel's members read those lines?

- Yes: they name settings and kinds of places with a number ("Pages (3)"), never a record. A line that names a record must not go into the decision message, which every member reads now and later.

## Which details can a proposal change?

- The organization's name and address. The tax number and the e-mail address are changed on the General screen, which has its own notice. That notice quotes the old number and names no kind of number, so it reads right for a VAT number too.

## Which firm name does a certificate printed again carry?

- The name in force on its day, read from `company_history` by `pg_company_name_at()` (`company-renamed-hunt.md`). A certificate of March printed in June used to name a firm that did not exist in March.
- Course certificate: the stored moment of completion. Volunteer certificate: the end of the period's last day in the site's time zone, so a period that spans the change names the later firm, and one that ends today or later names today's.
- The check page says the same name as the paper: the code carries the day and no name, and both ask the same function.
- A day before the history begins, or a site with no history, prints today's name: the older one is not known.
- The logo and the signature stay today's: only texts are kept in the history. This is known and no fault.

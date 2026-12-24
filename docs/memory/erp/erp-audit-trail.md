---
name: erp-audit-trail
description: ERP audit trail (erp_audit_log, 4.90): its three writers, the calling-file rule, why it is never deleted, what a line carries, who may read it.
---

## What writes `erp_audit_log`? (`includes/erp/audit.php`, 2026.4.4 step 4.90)
- Three things. Every event the module announces: `erp_event()` → `erp_audit_event()`, with the record's number and amount at that moment and the payload in `detail`. And every `log_activity()` line an ERP screen, the ERP API or an ERP job writes: `erp_audit_log_line()`, called from `log_activity()` (`includes/fn/forms.php`), event `log`. And `ws_task_time_audit()`: channel hours put on a draft or freed (`workspace/hours-draft-customer-text-and-tie.md`).
- The log hook decides by the file that called `log_activity()` (`erp_audit_is_erp_file()`): a file under `includes/erp/`, or one whose name has `erp_` (`erp_*.php`, `add_erp_*.php`…). ERP work logged from another file (e.g. `includes/local_sale.php`) never reaches the trail: move the line into an ERP file, or announce the work with an event.

## Why is it never deleted?
- The site log is emptied after six months, too soon for a tax audit. Nothing deletes from this table, and a backup keeps its rows (docs/memory/data/backup-rowless-tables.md).
- Writing never stops the action it records: a line that cannot be written is left out without an error. An event line rides on the document's connection, so a document that rolls back leaves no line.

## What does a line carry?
- `request_id`, shared by every line of one request (the screen shows one action as one entry; the core `audit_log` takes the same id inside the ERP), `source` (`panel`, `api`, `job`), user id and name (`erp_audit_actor()`: through the API the application's owner and the application's name), ip, `event`, `object_type`, `object_id`, `label`, `amount`, `currency`.
- A web request with nobody signed in (an accountant's link download, a guest signing a quote) is written `source = 'panel'`, user 0, empty name: only `pg_cron_is_background_run()` makes a `job` line. `erp_audit_actor_kind()` reads a row as job / api / link / panel; the screen and the CSV show "Without a login (link or outside service)" and the user filter has `@link`. Before, link lines showed as "Scheduled job" (#5734). Older link lines stay `job`.
- Description, record name and user cells carry `text-break`, so one long word does not widen the table (#5739).
- `object_type` is the event name's second part. `edoc` (Incoming e-invoices, links `erp_inbox_document.php`) and `quote_template` (Quote templates, no screen: an empty URL prefix, no link) have their rows too; before, the CSV's Record column read the bare key. A new type needs its label and amount in `erp_audit_event()`, a row in `erp_audit_object_types()` (filter label and link) and its sentence in `erp_audit_event_text()`.

## What does an erasure change?
- Only the name and the e-mail address in the lines of the person's current account; no row goes. Rules, limits and what is left: `erp-audit-erased-person.md` (#17734), `erp-audit-erased-address-titles.md` (the address, earlier titles and why a title only the screen gave is not found).

## How is the date filter read?
- `erp_audit_day_bounds()` turns Start and End dates into the site's local midnights in PHP (`mktime`). MySQL's `UNIX_TIMESTAMP('Y-m-d')` was used before; the connection's `time_zone` is today's offset (`init.php`), so across a daylight saving change the range was an hour off.

## Who may read it?
- `erp_audit.php`: role below 3, the ERP settings right, or the read-only accountant (`USER_ERP_READONLY`); others are refused and logged. `?type=&id=` follows one record; the invoice, quote and purchase order screens link there.
- The filter form sends `id_type` with the id, and `erp_audit_filters()` drops the id once Record names another kind (`erp-audit-trail-hunt.md`).
- Filters and a CSV export (`erp_audit_csv()`); its user, action, number-or-name and detail cells pass `pg_csv_formula_guard()`, the date, ids and amount do not (`core/csv-exports.md`).

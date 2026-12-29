---
name: every-form-sent-hunt
description: How a program sends every form of the panel (unchanged, one field at a time, empty, twice, a deleted id) and holds the rows against it; what the walk mended and did not reach
---

## What does this walk answer?
- Whether a screen saved without a change leaves its record as it was, whether each field stores and shows what was put in it, whether each setting is read, and whether a refused form tells why and writes no half record. The POST half of the walk that opens every screen by GET (#23487).

## What did it cover? (#23507, 2026-12-29, PHP 8.6)
- 2,970 pages opened, 574 distinct forms, about 50 kinds of record.
- Sent unchanged: 234 forms and about 1,000 records. One field at a time: 68 forms, about 3,700 posts. Empty, a field missing, a value as a list, twice, a gone id: 232 forms, 2,632 posts.

## How is it repeated?
- Three sandboxes, each with its own copy of the tree, port and database, each walked by one program.
- MariaDB with `binlog_format=ROW` and `binlog_row_image=FULL`: `mysqlbinlog -v` between two positions names every row and column a post wrote, `--flashback` puts them back. An enum shows as its index there, not as a changed value.
- The `sql_errlog` plugin lists failed queries, `data/temp/php_errors.log` the PHP warnings; read what each post added to both.
- A form is sent as a browser sends it: ticked boxes only, the chosen option, the pressed button, the fields scripts fill. A difference is looked at in a real browser before it is called a fault.

## What did it mend?
- Edit Field dropped a pick list's nameless blank choice, so the shop preselected the first size (`ui/field-form-checks.md`).
- An ad region with a blank Interval could not be saved again (`designer/ad-region-interval-default.md`).
- A field sent as a list gave a 500 page or saved "Array" (`core/request-lists-record-forms.md`); eight screens are left in #23514.
- A field left out logged "Undefined array key" on the form field, menu, menu item, product group, page and form item view screens, and Modify Selected Files with nothing chosen.
- `membership_entrance.php` and `registration_entrance.php` answered a post that is neither of their forms with a blank page.
- #23513: the "powered by Google Translate" switch is saved and read nowhere.

## What looked like a fault and is none?
- Fields that read a default when emptied (texts, the refresh time of the dashboard, image sizes), a told refusal of a zero or a blank price, the filters of the order report, `barcode_label_width` (kept from before, no control).

## What was not reached?
- Forms that reach an outside service, the software update, backup, import, site wipe and lockdown, the Site keeper; about 45 forms with no save button a program could name.
- Records the sandbox had none of: a product attribute with options, theme and design files, booking services, staff and bookings, a course, a feedback survey, an application program.

Related: [[panel-smoke-check]], [[bug-hunt]], [[request-lists-record-forms]]

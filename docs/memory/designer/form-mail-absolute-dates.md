---
name: form-mail-absolute-dates
description: Which date an e-mail prints for ^^field^^%%relative%%: the absolute date and time in the site's zone; only a page being drawn prints "2 minutes ago"
module: forms
---

## Which date does an e-mail print for `^^field^^%%relative%%`?
- The absolute one: a date and time field as `23.12.2026 14:10`, a date field as `23.12.2026` (`pg_sw_default_date_format()`, the shape a widget's date takes without a format), in the site's zone.
- The day's shape comes from the language, the time from the site's Time Format (`pg_time_format_code()`); a page or an e-mail in another language keeps that language's day and 24 hours. Before, the language file gave the clock as well: an English site with the 24-hour clock read "4:05 PM", a Turkish one with the 12-hour clock "16:05".
- Why: the text is fixed at sending, so "A moment ago" stayed wrong for good once the message was read later, and the HTML tooltip followed the time zone of the signed-in sender, not the site's (#18667).
- A format that names the zone (`T`, `e`) is written in the site's zone in mail, in the signed-in reader's on a page: the sender's zone made an answer of 14:30 "06:30 EST" in the administrator's e-mail.
- Any other `%%format%%` is written as the design gives it, in mail and on the page. Its month and day names are in the page's language on a page, for a member with a time zone of their own too, and in the language held while a customer's e-mail is written; elsewhere they are English (`pg_form_date_written()`, docs/memory/commerce/order-campaign-mails-language.md).

## How does `prepare_form_data_for_output()` know an e-mail is being built?
- `pg_form_relative_dates_ok()` (`includes/fn/forms.php`) reads `pg_sw_render_context()['email']`, which `get_page_content()` sets for a whole render: `false` is a page, `true` the body of an HTML e-mail. The designer's preview sets `false` too.
- Nothing is being drawn while a subject, a plain text body or a campaign is filled in (`get_variable_submitted_form_data_for_content()`, `replace_variables()`), so the context has no `email` key: that counts as mail.
- So relative time is written only while a page is drawn. New code that prints `relative` outside `get_page_content()` has to set the context, else it gets the absolute date.

## Which e-mails does it cover?
- The submitter's and the administrator's e-mail of a form, HTML and plain text, subject and body; the comment, order, product page and campaign e-mails that fill in the same variables.
- The Comments widget's own date has the same rule in its own function: docs/memory/designer/comments-widget-email.md.

Test: `tests/form_mail_dates_test.php`.

Related: docs/memory/designer/custom-form-mails.md, docs/memory/ui/form-item-view-variables.md

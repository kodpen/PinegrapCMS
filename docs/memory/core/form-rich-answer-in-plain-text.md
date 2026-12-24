---
name: form-rich-answer-in-plain-text
description: How a form's rich text answer reads where only plain text fits: e-mail, subject line, a flow's value, the orders CSV, ShipWorks notes, WhatsApp, a Workspace request; which outputs keep the HTML
module: form_rich_answer
---

## How does a rich text answer read in a form's plain text e-mail? (PR #19817)
- As text, with each link's whole address behind its words: `See our page (https://example.com/contact-us)`. Symptom fixed: the mail printed `<p>See <a href="{path}contact-us">our page</a></p>`, and a flow's value `our page ({path}contact-us)` (#19676).
- One helper, `pg_form_rich_answer_text()` (`includes/fn/form_rich_answer.php`), takes the road of `mail-rich-text-in-plain-text.md`. `get_variable_submitted_form_data_for_content()` uses it when `$prepare_for_html` is false (bodies, subjects, an application's decision mail), `ws_flow_form_answer_text()` for a flow's box that reads a submission.
- `ws_events_form_values()` (`workspace/watch.php`) too: `{{form_fields}}` of a scheduled action and the card of a tagged submission printed the tags.
- An HTML e-mail keeps the markup.

## And in the orders CSV and the ShipWorks feed? (#19826)
- As text too: the custom billing and shipping fields (`pg_order_export_answers()`), a product form's rows (`pg_product_form_pieces_csv()`), so also the Excel file and the zip, and the notes of `shipworks.php` (shipping form; product form by `pg_recipient_line_notes()`, which dropped the link's address before).
- Symptom fixed: a cell or a note read `<p>See <a href="{path}contact-us">our page</a></p>`. No import reads these back.
- The text is made before `csv_cell()`: `<p>=1+1</p>` becomes `=1+1` and gets the formula guard.

## And in a form's WhatsApp message and the Workspace request it opens? (#19826)
- As text: `pg_whatsapp_form_message()` and `pg_support_form_request()` read the answers with `pg_form_answers_as_text()`; both sent the tags.

## How does a new place read an answer as text?
- `pg_form_answer_text_sql()` in the SELECT (over the joined `form_fields`), `pg_form_answer_text($row)` on each row; or `pg_form_answers_as_text($form_id)` for a whole submission. A file's name goes over it.

## And in a subject line?
- `email()` puts the subject through `pg_mail_subject_line()` (`fn/mail.php`): a line break, with the blanks around it, is one space, so a subject starts no new header. Symptom fixed: an answer of several lines read `first lineSecond line`, as PHPMailer takes the break out alone.

## Which answer counts as rich?
- `pg_form_answer_is_rich()`: one stored with `form_data.type = 'html'`, also after the field's editor was switched off; or an answer of a field with the editor on that holds a closing tag or `<br>`, whatever its type (older API writes stored `standard`).
- Anything else is text a person typed: `<b>` or `2 <3` stays as typed.
- A flow reads no stored type: there the field's editor switch decides.

## Which other texts carry a form's rich answer?
- A submission read through the API gives HTML with `{path}` filled in: an application wants the markup. The `form.submitted` webhook, SMS and the bell carry no answers.
- The Submitted Forms CSV keeps the stored HTML with `{path}`: Import Submitted Forms writes a rich field's cell back as HTML.
- The order's `answers` in the API (a line's, a shipment's) give the stored markup, `{path}` included (`api/api-order-shipment-answers.md`). A person's data export holds the stored row with its type.
- Already words without tags, a link's address left out: the quote under a reply's mail (`pg_form_reply_answer_text()`), Responses' summary, a juror's view of an entry.

Tests: `tests/form_rich_answer_test.php`.

Related: docs/memory/core/mail-rich-text-in-plain-text.md, docs/memory/designer/custom-form-rich-text.md

---
name: form-rich-answer-in-plain-text
description: How a form's rich text answer reads in a plain text e-mail, a subject line and a flow's value (tags gone, links with the site's whole address), and which other plain texts carry one
module: form_rich_answer
---

## How does a rich text answer read in a form's plain text e-mail? (PR #19817)
- As text, with each link's whole address behind its words: `See our page (https://example.com/contact-us)`. Symptom fixed: the mail printed `<p>See <a href="{path}contact-us">our page</a></p>`, and a flow's value `our page ({path}contact-us)` (#19676).
- One helper, `pg_form_rich_answer_text()` (`includes/fn/form_rich_answer.php`), takes the road of `mail-rich-text-in-plain-text.md`. `get_variable_submitted_form_data_for_content()` uses it when `$prepare_for_html` is false (bodies, subjects, an application's decision mail), `ws_flow_form_answer_text()` for a flow's box that reads a submission.
- `ws_events_form_values()` (`workspace/watch.php`) too: `{{form_fields}}` of a scheduled action and the card of a tagged submission printed the tags.
- An HTML e-mail keeps the markup.

## And in a subject line?
- `email()` puts the subject through `pg_mail_subject_line()` (`fn/mail.php`): a line break, with the blanks around it, is one space, so a subject starts no new header. Symptom fixed: an answer of several lines read `first lineSecond line`, as PHPMailer takes the break out alone.

## Which answer counts as rich?
- `pg_form_answer_is_rich()`: one stored with `form_data.type = 'html'`, also after the field's editor was switched off; or an answer of a field with the editor on that holds a closing tag or `<br>`, whatever its type (older API writes stored `standard`).
- Anything else is text a person typed: `<b>` or `2 <3` stays as typed.
- A flow reads no stored type: there the field's editor switch decides.

## Which other texts carry a form's rich answer?
- A submission read through the API gives HTML with `{path}` filled in: an application wants the markup. The `form.submitted` webhook, SMS and the bell carry no answers.
- The Submitted Forms CSV keeps the stored HTML with `{path}`: Import Submitted Forms writes a rich field's cell back as HTML.
- The orders CSV and the ShipWorks note (`shipworks.php`) print an order form's rich answer as stored.

Tests: `tests/form_rich_answer_test.php`.

Related: docs/memory/core/mail-rich-text-in-plain-text.md, docs/memory/designer/custom-form-rich-text.md

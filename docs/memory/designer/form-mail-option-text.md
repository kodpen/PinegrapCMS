---
name: form-mail-option-text
description: The e-mails of a form made in the designer print a choice's text ("Istanbul"), not its stored value ("34"); a classic form prints the stored value as before, and what stays the value everywhere
module: form_mail_options
---

## What does a form's e-mail print for a chosen option?
- A form made in the designer: the option's text, in the e-mail's language (the sender's copy in theirs, the administrator's in the site's). Subject, plain-text body, HTML body and the list an empty body becomes follow the one rule.
- A classic form (`page_type` 'custom form', one with its own layout file too) and a form whose page is gone: the stored value, byte for byte what they printed before.
- The line is `pg_page_has_designer_form()` (`includes/fn/forms.php`), asked of the submission's page, not of the page the e-mail is drawn on, and once a page in a request. A classic form converted to the designer changes over with it, its old submissions too.
- Symptom it answers: "City: 34" in the e-mail of a form whose visitor chose "Istanbul".

## Which function?
- `includes/fn/form_mail_options.php`, loaded by a form's e-mails alone. `pg_form_mail_option_texts($page_id)` reads a form's options (none for a classic form), `pg_form_mail_option_text()` gives the text of one or several answers, null when they print as stored. `pg_form_mail_option_places()` tells, for each `^^name^^` of a text, whether it stands where a reader reads it.
- Callers: `get_variable_submitted_form_data_for_content()` (every subject and plain-text body), the record view of an e-mail page (`_render_system_widget_form_item_view()`, its lists of a field's answers, the page's own elements bound to the record) and the classic item view page (`get_form_item_view()`) while an e-mail is drawn.

## What stays the stored value?
- An answer that is no option (an "Other" text, an option deleted since) prints as stored; an option whose text and value are the same prints as before. An answer given for a renamed option takes the text of today's option.
- `[[…||…]]`, a condition of the design and `^^name^^%%Yes|No%%` read the stored value.
- A variable inside an address (`https://…?city=^^city^^`, an `href`, `^^team^^@example.com`) and in any other attribute.
- Stored rows, exports, the API, webhooks, flows, WhatsApp messages and the pages of the site.

## What is left out?
- A record's field printed inside the row of a list in the same record view prints the stored value; so do the records a list view shows on an e-mail page.
- A split list prints the text only where the answer is one part.
- The numbers of a rating or a scale stay numbers.

## Who drew the line at designer forms?
- Owner (2026-12-26): the text for forms made in the designer only, so that the e-mails a running site's classic forms send, and what reads them, do not change.

Tested by `tests/form_mail_options_test.php`. Related: docs/memory/designer/custom-form-mails.md, docs/memory/designer/form-option-renamed.md

---
name: form-reply-mail-quote
description: What the e-mail of a reply to a form submission carries under the typed text: the visitor's text area answers and the reference code, in which language, cut where, and what is never added
module: form_reply
---

## What does the reply e-mail carry besides the typed text?
- In order (#18717): the text as typed, a separator line, "Your message" with the answers of the form's text area fields in form order, "Reference code" last. The subject stays `Re: <form name>`. Before it the mail held the typed text alone, and a person who had asked days ago could not tell what "Yes, on Friday" answered.
- One answer has no label; several each stand under their field's label. A form without a text area, or one left blank, gives the reference code line alone.
- `pg_form_reply_quote_for()` reads, `pg_form_reply_quote()` (pure) builds, `pg_form_reply_mail_body()` puts it under the text. The card and the API send through `pg_form_reply_send()`, so both mails are the same.

## What is never in it?
- Any other field type: phone, address, e-mail, file, check box, hidden. A text area marked "Hide This Field from Submitter" (`office_use_only`) is left out too: the visitor never saw it and staff write their own notes there.
- The quote is not kept: the `comments` row, the Reply card and the 10,000 character limit know the typed text only.

## How is the text made?
- Plain text: a label's tags and entities are resolved, line ends are kept. A plain box's answer stays as typed, "<" included; a rich text answer (`form_data.type` `html`) becomes its words, a line for each block (`pg_form_reply_answer_text()`).
- The visitor's message is cut at 2,000 characters in all, labels included, the last one "…" (`pg_form_reply_quote_max_length()`). The reference code is never cut.

## In which language are the two words?
- The site's source language (`pg_tr_source_language()` held with `pg_tr_hold_language()`, as the back in stock notice does), never the panel language of whoever replies.
- The form's confirmation e-mail reads in the language of the request that sent the form. `forms` keeps no language, so at reply time it is not known: a visitor who wrote on a translated page gets the two words in the source language. Following them there needs a column.

Related: docs/memory/data/form-reply-rules.md, docs/memory/ui/submitted-form-reply-card.md, docs/memory/api/api-form-reply.md

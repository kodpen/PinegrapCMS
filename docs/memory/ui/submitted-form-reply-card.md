---
name: submitted-form-reply-card
description: Edit Submitted Form's "Reply" card: who sees it, its three states, the plain text e-mail at once, the row written after the mailer took it, a refusal kept in the box
module: form_reply
---

## Where is the card and who sees it?
- On Edit Submitted Form (`edit_submitted_form.php`), right after Summary, for whoever manages the submission (`$submitted_forms_manager`, the screen's gate). Drawn by `pg_form_reply_card()` in `includes/fn/form_reply.php`; the box and "Send reply" post the separate form `pg_form_reply` through their `form` attribute, as the card sits inside the screen's form. Save stays the screen's filled button; "Send reply" is quiet.

## What are its states?
- No address (`get_submitter_email_address()` gives nothing valid): "This submission has no e-mail address.", no box.
- A conversation on the site (`pg_form_reply_conversation_url()`): the custom form's Confirmation Type is a page that exists, is not in the Recycle Bin, has comments on and shows the record (page type `form item view` or a Form Item View widget). The card says so and offers "Open conversation" (that page with `?r=<reference code>`, a new tab) instead of the box. A post there is refused too.
- Otherwise "To" with the address, the box "Message" (10,000 characters at most, `pg_form_reply_max_length()`) and "Send reply". Under every state the sent replies, newest first: who (the account's username, else the name stored on the row when the account was deleted, else "Unknown"; #12439), when, the text escaped with its line breaks.

## What does "Send reply" do?
- `pg_form_reply_send()`: `email()` at once, never the queue; plain text, subject `Re: <form name>` (the reference code without a name, `pg_form_reply_subject()`), From `EMAIL_ADDRESS` with the organization name, Reply-To the account e-mail of the person who answers; with a support request, the request's mailbox and tag (`data/form-answer-both-places.md`).
- Under the text the mail quotes the visitor's message and the reference code (`data/form-reply-mail-quote.md`); the card shows the typed text alone. Only when the mailer took it is the comments row written (`pg_form_reply_write()`).
- The checks before the mail are `pg_form_reply_check()`, shared with the API's reply route (`api/api-form-reply.md`), which answers with the same words.
- Two people on one submission (#18663): the card posts back the newest reply it showed (`reply_seen`); a colleague's reply sent since (`pg_form_reply_newer()`) holds the first press back, names who answered and shows their text, and the next press sends. Before it both mails went out, one against the other. The API's route has no such check.
- A form that opened a support request (`workspace/support-form-request.md`): the card first shows "Support Request" with its number and state (linked for whoever may read its channel) and "Last answer" (`pg_form_reply_request()`).
- The card posts back when the request was last answered from itself (`request_seen`; a card reply's copy does not count); one sent from there since (`pg_form_reply_request_newer()`) holds the first press back once. Before it the submission did not name the request and the customer could be answered from both.
- A refusal (empty or too long text, no address, a conversation, the mailer's error) comes back with the text still in the box and the reason under it and at the top. A row that cannot be written after a sent mail says so.
- The screen's fields keep the record's values after the reply comes back, sent or refused: `$prefill` is `liveform::prefill()`, false only after the screen's own Save (`add_fields_to_session()`). Before #12439 any notice or error in the session (a reply, an offline payment, an application note) emptied every field, and a Save after it wrote or refused the empty values.
- A demonstration site sends nothing but `email()` answers true, so the reply is kept.

Related: docs/memory/data/form-reply-rules.md, docs/memory/data/form-reply-helpers.md, docs/memory/ui/submitted-forms-answered-filter.md
